<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: ddns (1.7.0m)
 * DDNS é expansão do Painel, não da base: cada lugar (loja, casa,
 * filial) tem domínio/host próprio, chave própria e IP atual aqui.
 * O roteador chama index.php?api=ddns (hospedagem pode não servir
 * /api/; api/ddns.php segue valendo onde a pasta é servida); a tela
 * fica em ?page=ddns (só admin).
 * Chave do roteador: DEFINIDO — ela FICA no card do lugar (só admin
 * vê/copia; hash p/ conferir + cópia cifrada com app_key), não é
 * "só aparece uma vez". Lugar antigo, sem cópia, precisa trocar a
 * chave uma vez p/ ela passar a aparecer no card. Docs/ajuda dizem
 * o mesmo que a tela.
 * Cada lugar também tem um arquivo index.php p/ a pasta do seu
 * subdomínio: ele consulta o Painel (chave de leitura própria, só
 * hash aqui; baixar de novo troca a chave e revoga o arquivo
 * anterior) e redireciona p/ o IP atual, na porta/caminho do lugar.
 * Licença: MIT
 */

function ensureDdnsSchema(LocalDbAdapter $db): void
{
    frenteCExecDdl($db, [
        "CREATE TABLE IF NOT EXISTS ext_ddns_hosts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            nome TEXT NOT NULL DEFAULT '',
            dominio TEXT NOT NULL UNIQUE,
            chave_hash TEXT NOT NULL DEFAULT '',
            chave_enc TEXT NOT NULL DEFAULT '',
            leitura_hash TEXT NOT NULL DEFAULT '',
            ip_atual TEXT NULL,
            ttl INTEGER NOT NULL DEFAULT 60,
            porta INTEGER NOT NULL DEFAULT 0,
            caminho TEXT NOT NULL DEFAULT '',
            esquema TEXT NOT NULL DEFAULT 'http',
            ativo INTEGER NOT NULL DEFAULT 1,
            ultima_atualizacao TEXT NULL,
            ultimo_status TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "ALTER TABLE ext_ddns_hosts ADD COLUMN chave_enc TEXT NOT NULL DEFAULT ''",
        "ALTER TABLE ext_ddns_hosts ADD COLUMN leitura_hash TEXT NOT NULL DEFAULT ''",
        "ALTER TABLE ext_ddns_hosts ADD COLUMN porta INTEGER NOT NULL DEFAULT 0",
        "ALTER TABLE ext_ddns_hosts ADD COLUMN caminho TEXT NOT NULL DEFAULT ''",
        "ALTER TABLE ext_ddns_hosts ADD COLUMN esquema TEXT NOT NULL DEFAULT 'http'",
        "CREATE TABLE IF NOT EXISTS ext_ddns_historico (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            host_id INTEGER NOT NULL,
            ip TEXT NOT NULL DEFAULT '',
            resultado TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
    ], [
        "CREATE TABLE IF NOT EXISTS ext_ddns_hosts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            nome VARCHAR(120) NOT NULL DEFAULT '',
            dominio VARCHAR(190) NOT NULL,
            chave_hash VARCHAR(128) NOT NULL DEFAULT '',
            chave_enc VARCHAR(255) NOT NULL DEFAULT '',
            leitura_hash VARCHAR(128) NOT NULL DEFAULT '',
            ip_atual VARCHAR(45) NULL,
            ttl INT NOT NULL DEFAULT 60,
            porta INT NOT NULL DEFAULT 0,
            caminho VARCHAR(190) NOT NULL DEFAULT '',
            esquema VARCHAR(5) NOT NULL DEFAULT 'http',
            ativo TINYINT(1) NOT NULL DEFAULT 1,
            ultima_atualizacao DATETIME NULL,
            ultimo_status VARCHAR(60) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id), UNIQUE KEY uq_ddns_dominio (dominio)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "ALTER TABLE ext_ddns_hosts ADD COLUMN chave_enc VARCHAR(255) NOT NULL DEFAULT ''",
        "ALTER TABLE ext_ddns_hosts ADD COLUMN leitura_hash VARCHAR(128) NOT NULL DEFAULT ''",
        "ALTER TABLE ext_ddns_hosts ADD COLUMN porta INT NOT NULL DEFAULT 0",
        "ALTER TABLE ext_ddns_hosts ADD COLUMN caminho VARCHAR(190) NOT NULL DEFAULT ''",
        "ALTER TABLE ext_ddns_hosts ADD COLUMN esquema VARCHAR(5) NOT NULL DEFAULT 'http'",
        "CREATE TABLE IF NOT EXISTS ext_ddns_historico (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            host_id INT NOT NULL,
            ip VARCHAR(45) NOT NULL DEFAULT '',
            resultado VARCHAR(60) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id), KEY idx_ddns_hist (host_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ]);
}

function ddnsDominioValido(string $dominio): bool
{
    $dominio = strtolower(trim($dominio));
    return (bool)preg_match('/^(?=.{1,190}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $dominio);
}

function ddnsNovaChave(): string
{
    return bin2hex(random_bytes(18));
}

/**
 * Domínio público do DDNS (ex.: ddns.suaempresa.com.br): o endereço
 * simples que aparece na URL modelo do roteador, no lugar do endereço
 * atual do Painel. Fica em ext_settings, como as outras configs.
 * Retorna [ok, dominioNormalizado, mensagem]. Vazio = sem domínio
 * próprio (volta ao endereço atual do Painel).
 */
function ddnsValidarDominioPublico(string $entrada): array
{
    $dominio = strtolower(trim($entrada));
    if ($dominio === '') {
        return [true, '', ''];
    }
    if (!ddnsDominioValido($dominio)) {
        return [false, '', 'Domínio inválido. Digite só o domínio, sem https:// e sem caminho. Ex.: ddns.suaempresa.com.br'];
    }
    return [true, $dominio, ''];
}

function ddnsDominioPublico(LocalDbAdapter $db): string
{
    [$ok, $dominio] = ddnsValidarDominioPublico(getSetting($db, 'ddns_dominio_publico', ''));
    return $ok ? $dominio : '';
}

/** Salva o domínio público. Retorna [ok, mensagem, dominio]. */
function ddnsSalvarDominioPublico(LocalDbAdapter $db, string $entrada): array
{
    [$ok, $dominio, $msg] = ddnsValidarDominioPublico($entrada);
    if (!$ok) {
        return [false, $msg, ''];
    }
    setSetting($db, 'ddns_dominio_publico', $dominio);
    return [true, $dominio === ''
        ? 'Domínio do DDNS removido. A URL modelo volta ao endereço atual do Painel.'
        : 'Domínio do DDNS salvo: ' . $dominio . '.', $dominio];
}

/**
 * Destino do acesso pelo subdomínio: esquema + IP atual + porta +
 * caminho (ex.: http://1.2.3.4:8080/login). Porta 0 e caminho vazio
 * = só o IP. Retorna [ok, porta, caminho, esquema, mensagem].
 */
function ddnsValidarDestino(int $porta, string $caminho, string $esquema): array
{
    $esquema = strtolower(trim($esquema)) ?: 'http';
    if (!in_array($esquema, ['http', 'https'], true)) {
        return [false, 0, '', 'http', 'Esquema inválido. Use http ou https.'];
    }
    if ($porta < 0 || $porta > 65535) {
        return [false, 0, '', $esquema, 'Porta inválida. Use de 1 a 65535, ou deixe vazio.'];
    }
    $caminho = trim($caminho);
    if ($caminho !== '' && $caminho[0] !== '/') {
        $caminho = '/' . $caminho;
    }
    if ($caminho !== '' && (strlen($caminho) > 190 || str_starts_with($caminho, '//')
        || !preg_match('#^/[A-Za-z0-9/_\-.~%?=&]*$#', $caminho))) {
        return [false, 0, '', $esquema, 'Caminho inválido. Use algo como /login, sem endereço completo.'];
    }
    return [true, $porta, $caminho, $esquema, ''];
}

function ddnsHosts(LocalDbAdapter $db): array
{
    ensureDdnsSchema($db);
    return $db->query('SELECT id, nome, dominio, chave_enc, ip_atual, ttl, porta, caminho, esquema, ativo, ultima_atualizacao, ultimo_status, created_at
        FROM ext_ddns_hosts ORDER BY nome, dominio')->fetch_all(MYSQLI_ASSOC);
}

function ddnsHistorico(LocalDbAdapter $db, int $hostId, int $limite = 10): array
{
    ensureDdnsSchema($db);
    $st = $db->prepare('SELECT ip, resultado, created_at FROM ext_ddns_historico WHERE host_id = ? ORDER BY id DESC LIMIT ?');
    $limite = max(1, min(50, $limite));
    $st->bind_param('ii', $hostId, $limite);
    $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    return $rows;
}

/** Cria/edita lugar. Retorna [ok, mensagem, chaveNova|null]. */
function ddnsSalvar(LocalDbAdapter $db, int $id, string $nome, string $dominio, int $ttl, bool $ativo, bool $trocarChave, int $porta = 0, string $caminho = '', string $esquema = 'http'): array
{
    ensureDdnsSchema($db);
    $dominio = strtolower(trim($dominio));
    if (!ddnsDominioValido($dominio)) {
        return [false, 'Domínio inválido. Use algo como loja.suaempresa.com.br.', null];
    }
    [$destinoOk, $porta, $caminho, $esquema, $destinoMsg] = ddnsValidarDestino($porta, $caminho, $esquema);
    if (!$destinoOk) {
        return [false, $destinoMsg, null];
    }
    $ttl = max(30, min(3600, $ttl ?: 60));
    $nome = mb_substr(trim($nome), 0, 120);
    try {
        if ($id > 0) {
            $st = $db->prepare('UPDATE ext_ddns_hosts SET nome = ?, dominio = ?, ttl = ?, porta = ?, caminho = ?, esquema = ?, ativo = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
            $at = $ativo ? 1 : 0;
            $st->bind_param('ssiissii', $nome, $dominio, $ttl, $porta, $caminho, $esquema, $at, $id);
            $st->execute();
            $st->close();
            $chave = null;
            if ($trocarChave) {
                $chave = ddnsNovaChave();
                $hash = hash('sha256', $chave);
                $enc = encryptTokenCfg($chave, painelCfgAtual() ?? [], 'ddns-chave');
                $st = $db->prepare('UPDATE ext_ddns_hosts SET chave_hash = ?, chave_enc = ? WHERE id = ?');
                $st->bind_param('ssi', $hash, $enc, $id);
                $st->execute();
                $st->close();
            }
            return [true, 'Lugar salvo.', $chave];
        }
        $chave = ddnsNovaChave();
        $hash = hash('sha256', $chave);
        $at = $ativo ? 1 : 0;
        $enc = encryptTokenCfg($chave, painelCfgAtual() ?? [], 'ddns-chave');
        $st = $db->prepare('INSERT INTO ext_ddns_hosts (nome, dominio, chave_hash, chave_enc, ttl, porta, caminho, esquema, ativo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $st->bind_param('ssssiissi', $nome, $dominio, $hash, $enc, $ttl, $porta, $caminho, $esquema, $at);
        $st->execute();
        $st->close();
        return [true, 'Lugar criado. A chave fica no card do lugar, pronta para colar no roteador.', $chave];
    } catch (Throwable $e) {
        return [false, 'Não salvou. Confira se esse domínio já não está cadastrado.', null];
    }
}

function ddnsExcluir(LocalDbAdapter $db, int $id): void
{
    ensureDdnsSchema($db);
    $st = $db->prepare('DELETE FROM ext_ddns_historico WHERE host_id = ?');
    $st->bind_param('i', $id);
    $st->execute();
    $st->close();
    $st = $db->prepare('DELETE FROM ext_ddns_hosts WHERE id = ?');
    $st->bind_param('i', $id);
    $st->execute();
    $st->close();
}

/**
 * Atualização vinda do roteador. Aceita o formato Custom DDNS do
 * TP-Link ER605 (usuário = domínio, senha = chave, domain, ip) e o
 * genérico (host/dominio + key/chave + ip). Sem IP, usa o da chamada.
 * Retorna [http, textoCurto] — texto no padrão que roteador entende
 * (good/nochg/badauth/nohost), sem chave em log nem na resposta.
 */
function ddnsAtualizar(LocalDbAdapter $db, array $params, string $ipChamada): array
{
    ensureDdnsSchema($db);
    $dominio = strtolower(trim((string)($params['domain'] ?? $params['dominio'] ?? $params['host'] ?? $params['hostname'] ?? $params['username'] ?? $params['user'] ?? '')));
    $chave = (string)($params['password'] ?? $params['pass'] ?? $params['key'] ?? $params['chave'] ?? $params['token'] ?? '');
    $ip = trim((string)($params['ip'] ?? $params['myip'] ?? ''));
    if ($ip === '' || str_contains($ip, '[')) {
        $ip = trim($ipChamada);
    }
    if (!ddnsDominioValido($dominio)) {
        return [400, 'nohost'];
    }
    if (!filter_var($ip, FILTER_VALIDATE_IP)) {
        return [400, 'badip'];
    }
    $st = $db->prepare('SELECT * FROM ext_ddns_hosts WHERE dominio = ? LIMIT 1');
    $st->bind_param('s', $dominio);
    $st->execute();
    $host = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$host) {
        return [404, 'nohost'];
    }
    if (empty($host['ativo'])) {
        return [403, 'abuse'];
    }
    if ($chave === '' || !hash_equals((string)$host['chave_hash'], hash('sha256', $chave))) {
        return [401, 'badauth'];
    }
    $mudou = (string)($host['ip_atual'] ?? '') !== $ip;
    $resultado = $mudou ? 'good' : 'nochg';
    $st = $db->prepare('UPDATE ext_ddns_hosts SET ip_atual = ?, ultima_atualizacao = CURRENT_TIMESTAMP, ultimo_status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    $hid = (int)$host['id'];
    $st->bind_param('ssi', $ip, $resultado, $hid);
    $st->execute();
    $st->close();
    $st = $db->prepare('INSERT INTO ext_ddns_historico (host_id, ip, resultado) VALUES (?, ?, ?)');
    $st->bind_param('iss', $hid, $ip, $resultado);
    $st->execute();
    $st->close();
    // Histórico resumido: mantém as últimas 50 por lugar.
    try {
        $db->query('DELETE FROM ext_ddns_historico WHERE host_id = ' . $hid
            . ' AND id NOT IN (SELECT id FROM (SELECT id FROM ext_ddns_historico WHERE host_id = ' . $hid
            . ' ORDER BY id DESC LIMIT 50) t)');
    } catch (Throwable $e) {
    }
    return [200, $resultado . ' ' . $ip];
}

/**
 * URL modelo p/ colar no roteador (sem a chave de verdade).
 * Vai por index.php?api=ddns porque hospedagem pode não servir a
 * pasta api/ (mesmo motivo da API de módulos); api/ddns.php continua
 * funcionando onde a pasta é servida, com os mesmos parâmetros.
 */
function ddnsUrlModelo(string $basePainel, string $dominio, string $dominioPublico = '', string $chave = ''): array
{
    [$okPublico, $publico] = ddnsValidarDominioPublico($dominioPublico);
    // Com domínio próprio configurado, a URL modelo usa ele (https,
    // na raiz); sem ele, o endereço atual do Painel, como antes.
    $base = $okPublico && $publico !== ''
        ? 'https://' . $publico
        : (string)preg_replace('#/index\.php$#', '', rtrim($basePainel, '/'));
    return [
        'tplink' => $base . '/index.php?api=ddns&username=[USERNAME]&password=[PASSWORD]&domain=[DOMAIN]&ip=[IP]',
        'generico' => $base . '/index.php?api=ddns&host=' . $dominio . '&key=' . ($chave !== '' ? urlencode($chave) : 'SUA_CHAVE') . '&ip=[IP]',
        'usuario' => $dominio,
    ];
}

/**
 * Consulta do arquivo do subdomínio: só o IP/status daquele lugar,
 * com a chave de leitura própria dele (nunca a chave do roteador).
 * Retorna [http, dados] p/ responder em JSON.
 */
function ddnsConsulta(LocalDbAdapter $db, string $dominio, string $leitura): array
{
    ensureDdnsSchema($db);
    $dominio = strtolower(trim($dominio));
    if (!ddnsDominioValido($dominio)) {
        return [404, ['ok' => false, 'erro' => 'nao_encontrado']];
    }
    $st = $db->prepare('SELECT * FROM ext_ddns_hosts WHERE dominio = ? LIMIT 1');
    $st->bind_param('s', $dominio);
    $st->execute();
    $host = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$host || $leitura === '' || (string)($host['leitura_hash'] ?? '') === ''
        || !hash_equals((string)$host['leitura_hash'], hash('sha256', $leitura))) {
        return [401, ['ok' => false, 'erro' => 'chave']];
    }
    $nome = (string)($host['nome'] ?: $host['dominio']);
    if (empty($host['ativo']) || empty($host['ip_atual']) || !filter_var((string)$host['ip_atual'], FILTER_VALIDATE_IP)) {
        return [503, ['ok' => false, 'erro' => 'offline', 'nome' => $nome]];
    }
    [, $porta, $caminho, $esquema] = ddnsValidarDestino((int)($host['porta'] ?? 0), (string)($host['caminho'] ?? ''), (string)($host['esquema'] ?? 'http'));
    return [200, [
        'ok' => true,
        'nome' => $nome,
        'dominio' => (string)$host['dominio'],
        'ip' => (string)$host['ip_atual'],
        'porta' => $porta,
        'caminho' => $caminho,
        'esquema' => $esquema,
        'atualizado_em' => (string)($host['ultima_atualizacao'] ?? ''),
    ]];
}

/**
 * Conteúdo do index.php que vai na pasta do subdomínio do lugar.
 * Consulta o Painel e redireciona p/ o IP atual (porta/caminho vêm
 * da consulta, então mudar no Painel não exige baixar de novo).
 * Sem IP/offline/Painel fora do ar: erro curto, sem expor a chave.
 */
function ddnsArquivoConteudo(string $nome, string $dominio, string $consultaUrl): string
{
    $nomePhp = var_export($nome !== '' ? $nome : $dominio, true);
    $dominioPhp = var_export($dominio, true);
    $consultaPhp = var_export($consultaUrl, true);
    return <<<ARQUIVO
<?php
// Acesso a {$nome} ({$dominio}) — arquivo gerado pelo Painel Master.
// Coloque como index.php na pasta deste subdomínio. Ao acessar, ele
// consulta o Painel e abre o IP atual do lugar. Não edite a chave:
// baixar o arquivo de novo no Painel troca a chave e este para.
\$nome = {$nomePhp};
\$consulta = {$consultaPhp};
\$resposta = false;
if (function_exists('curl_init')) {
    \$ch = curl_init(\$consulta);
    curl_setopt_array(\$ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5]);
    \$resposta = curl_exec(\$ch);
}
if (\$resposta === false) {
    \$ctx = stream_context_create(['http' => ['timeout' => 5, 'ignore_errors' => true]]);
    \$resposta = @file_get_contents(\$consulta, false, \$ctx);
}
\$dados = is_string(\$resposta) ? json_decode(\$resposta, true) : null;
if (is_array(\$dados) && !empty(\$dados['ok']) && !empty(\$dados['ip'])
    && filter_var(\$dados['ip'], FILTER_VALIDATE_IP)) {
    \$esquema = (\$dados['esquema'] ?? 'http') === 'https' ? 'https' : 'http';
    \$ip = str_contains(\$dados['ip'], ':') ? '[' . \$dados['ip'] . ']' : \$dados['ip'];
    \$destino = \$esquema . '://' . \$ip
        . (!empty(\$dados['porta']) ? ':' . (int)\$dados['porta'] : '')
        . (string)(\$dados['caminho'] ?? '');
    header('Cache-Control: no-store');
    header('Location: ' . \$destino, true, 302);
    exit;
}
http_response_code(503);
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8">'
    . '<meta name="viewport" content="width=device-width, initial-scale=1">'
    . '<title>' . htmlspecialchars(\$nome, ENT_QUOTES, 'UTF-8') . '</title></head><body>'
    . '<p>' . htmlspecialchars(\$nome, ENT_QUOTES, 'UTF-8')
    . ' está offline no momento. Tente de novo em alguns minutos.</p>'
    . '</body></html>';

ARQUIVO;
}

/**
 * Gera o arquivo do lugar e troca a chave de leitura (o arquivo
 * anterior para de funcionar). Retorna [ok, mensagem, conteudo|null, dominio].
 */
function ddnsGerarArquivo(LocalDbAdapter $db, int $id, string $basePainel, string $dominioPublico = ''): array
{
    ensureDdnsSchema($db);
    $st = $db->prepare('SELECT id, nome, dominio FROM ext_ddns_hosts WHERE id = ? LIMIT 1');
    $st->bind_param('i', $id);
    $st->execute();
    $host = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$host) {
        return [false, 'Lugar não encontrado.', null, ''];
    }
    $leitura = ddnsNovaChave();
    $hash = hash('sha256', $leitura);
    $st = $db->prepare('UPDATE ext_ddns_hosts SET leitura_hash = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
    $st->bind_param('si', $hash, $id);
    $st->execute();
    $st->close();
    [$okPublico, $publico] = ddnsValidarDominioPublico($dominioPublico);
    $base = $okPublico && $publico !== ''
        ? 'https://' . $publico
        : (string)preg_replace('#/index\.php$#', '', rtrim($basePainel, '/'));
    $consulta = $base . '/index.php?api=ddns&consultar=1&dominio=' . urlencode((string)$host['dominio'])
        . '&leitura=' . urlencode($leitura);
    $conteudo = ddnsArquivoConteudo((string)$host['nome'], (string)$host['dominio'], $consulta);
    return [true, 'Arquivo gerado para ' . $host['dominio'] . '.', $conteudo, (string)$host['dominio']];
}

/**
 * Chave do roteador p/ mostrar no card: só admin vê/copia; sem
 * permissão, mascarada. Lugar antigo (sem cópia cifrada) volta
 * vazio: a tela pede p/ trocar a chave uma vez.
 * Retorna ['valor' => string, 'copiavel' => bool].
 */
function ddnsChaveExibicao(array $host, bool $isAdmin): array
{
    if (!$isAdmin) {
        return ['valor' => '••••••••••••', 'copiavel' => false];
    }
    $chave = decryptTokenCfg((string)($host['chave_enc'] ?? ''), painelCfgAtual() ?? [], 'ddns-chave');
    return ['valor' => $chave, 'copiavel' => $chave !== ''];
}

/**
 * Configurações do DDNS (ext_settings): TTL padrão de lugar novo,
 * alerta de lugar sem atualizar há X horas (0 = sem alerta) e
 * destino padrão (esquema/porta/caminho) de lugar novo.
 */
function ddnsConfig(LocalDbAdapter $db): array
{
    $ttl = (int)getSetting($db, 'ddns_ttl_padrao', '60');
    $alerta = (int)getSetting($db, 'ddns_alerta_horas', '24');
    $porta = (int)getSetting($db, 'ddns_porta_padrao', '0');
    $esquema = strtolower(trim((string)getSetting($db, 'ddns_esquema_padrao', 'http')));
    return [
        'ttl_padrao' => max(30, min(3600, $ttl ?: 60)),
        'alerta_horas' => max(0, min(720, $alerta)),
        'porta_padrao' => max(0, min(65535, $porta)),
        'caminho_padrao' => mb_substr(trim((string)getSetting($db, 'ddns_caminho_padrao', '')), 0, 190),
        'esquema_padrao' => in_array($esquema, ['http', 'https'], true) ? $esquema : 'http',
    ];
}

/** Salva as configurações. Retorna [ok, mensagem]. */
function ddnsSalvarConfig(LocalDbAdapter $db, int $ttl, int $alertaHoras,
    int $porta, string $caminho, string $esquema): array
{
    [$destinoOk, $porta, $caminho, $esquema, $msg] =
        ddnsValidarDestino($porta, $caminho, $esquema);
    if (!$destinoOk) {
        return [false, $msg];
    }
    setSetting($db, 'ddns_ttl_padrao', (string)max(30, min(3600, $ttl ?: 60)));
    setSetting($db, 'ddns_alerta_horas', (string)max(0, min(720, $alertaHoras)));
    setSetting($db, 'ddns_porta_padrao', (string)$porta);
    setSetting($db, 'ddns_caminho_padrao', $caminho);
    setSetting($db, 'ddns_esquema_padrao', $esquema);
    return [true, 'Configurações do DDNS salvas. Valem para lugar novo e para o alerta.'];
}

/**
 * Alerta do lugar: ativo e sem atualizar há mais que o limite (ou
 * nunca atualizou, contando da criação). Retorna null sem alerta ou
 * ['horas' => int, 'texto' => string] p/ a tela mostrar.
 */
function ddnsAlerta(array $host, int $alertaHoras, ?int $agora = null): ?array
{
    if ($alertaHoras <= 0 || empty($host['ativo'])) {
        return null;
    }
    $agora = $agora ?? time();
    $ultima = trim((string)($host['ultima_atualizacao'] ?? ''));
    $ref = $ultima !== '' ? strtotime($ultima) : strtotime((string)($host['created_at'] ?? ''));
    if (!$ref) {
        return ['horas' => $alertaHoras,
            'texto' => 'nunca atualizou — confira o roteador deste lugar'];
    }
    $horas = (int)floor(($agora - $ref) / 3600);
    if ($horas < $alertaHoras) {
        return null;
    }
    return ['horas' => $horas, 'texto' => $ultima === ''
        ? 'nunca atualizou (criado há ' . $horas . 'h) — confira o roteador'
        : 'sem atualizar há ' . $horas . 'h — confira o roteador/internet do lugar'];
}
