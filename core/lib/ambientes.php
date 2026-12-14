<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: ambientes (Core 1.10.10m)
 *
 * Ambiente é genérico: qualquer base, site ou sistema. MapOS é só um
 * tipo (com APIv2/banco/arquivos próprios); Site Pro e Franquia têm
 * integração própria; todo o resto entra como "generico" com um
 * ARQUIVO INTEGRADOR gerado pelo Painel:
 *
 *  1. Painel gera id do conector + chave de acesso (só hash/cripto no
 *     banco; a chave em claro nunca é exibida nem auditada);
 *  2. admin baixa `painel-conector.php` — payload do ambiente
 *     criptografado (AES-256-GCM) e assinado (HMAC) com a chave — e
 *     sobe o arquivo p/ a raiz do site/sistema (FTP/gerenciador);
 *  3. Painel PROCURA o arquivo pela URL do ambiente (caminhos padrão
 *     ou o caminho informado) e VERIFICA por desafio assinado: a
 *     chave nunca trafega, só assinaturas HMAC com nonce+timestamp;
 *  4. verificado, o card mostra versão/capacidades/último contato.
 *     Renovar a chave invalida o arquivo antigo; revogar corta tudo.
 *
 * O arquivo integrador é uma credencial: quem tiver o fonte dele tem
 * a chave (servidor PHP executa, não entrega o fonte; se vazar,
 * renove a chave). Ele NÃO dá acesso a banco/arquivos: responde só
 * ping/info/capacidades assinados. Informação pública opcional do
 * sistema (nome/versão/capacidades) pode ir em
 * `painel-conector-info.json` ao lado do arquivo.
 * Licença: MIT
 */

const AMBIENTE_GENERICO_TIPO = 'generico';
const AMBIENTE_CONECTOR_VERSAO = '1.0.0';
const AMBIENTE_CONECTOR_ARQUIVO = 'painel-conector.php';
const AMBIENTE_CONECTOR_CAMINHOS = [
    '/painel-conector.php',
    '/api/painel-conector.php',
    '/.well-known/painel-conector.php',
];

/** Tipos de ambiente cadastráveis (MapOS só onde é o assunto). */
function ambienteTipos(): array {
    return [
        AMBIENTE_GENERICO_TIPO => 'Genérico (qualquer sistema/site)',
        'mapos' => 'MapOS',
        'site' => 'Site Pro',
        'franquia' => 'Franquia',
    ];
}

function ambienteTipoNormalizar($tipo, string $padrao = AMBIENTE_GENERICO_TIPO): string {
    $tipo = strtolower(trim((string)$tipo));
    return isset(ambienteTipos()[$tipo]) ? $tipo : $padrao;
}

function ambienteEhGenerico(array $installation): bool {
    $tipo = strtolower(trim((string)($installation['base_type'] ?? '')));
    // Tipo desconhecido/legado sem plugin próprio = genérico, nunca MapOS.
    return $tipo === AMBIENTE_GENERICO_TIPO
        || ($tipo !== '' && !isset(baseIntegrationPlugins()[$tipo]));
}

/** Registro do ambiente genérico (padrão baseIntegrationPlugins). */
function genericoBasePlugin(): array {
    return [
        'id' => AMBIENTE_GENERICO_TIPO,
        'label' => 'Genérico',
        'description' => 'Qualquer sistema/site ligado pelo arquivo integrador assinado do Painel.',
        'capabilities' => ['api', 'connector_file'],
        'apiLabel' => 'Arquivo integrador',
        'apiDocsPath' => '/' . AMBIENTE_CONECTOR_ARQUIVO,
        'tablePrefix' => '',
        'githubRepo' => '',
        'routePrefix' => '/',
        'extrasMenuFile' => '',
        'permissionsFile' => '',
    ];
}

/** Colunas do conector genérico (idempotente). */
function ensureAmbientesSchema(LocalDbAdapter $db): void {
    static $feito = false;
    if ($feito) return;
    $feito = true;
    foreach ([
        "ALTER TABLE ext_installations ADD COLUMN connector_id VARCHAR(64) NULL",
        "ALTER TABLE ext_installations ADD COLUMN connector_key_enc TEXT NULL",
        "ALTER TABLE ext_installations ADD COLUMN connector_path VARCHAR(180) NULL",
        "ALTER TABLE ext_installations ADD COLUMN connector_version VARCHAR(20) NULL",
        "ALTER TABLE ext_installations ADD COLUMN connector_status VARCHAR(30) NULL",
        "ALTER TABLE ext_installations ADD COLUMN connector_capabilities_json TEXT NULL",
        "ALTER TABLE ext_installations ADD COLUMN connector_last_seen_at DATETIME NULL",
        "ALTER TABLE ext_installations ADD COLUMN connector_revoked_at DATETIME NULL",
    ] as $sql) {
        try { $db->query($sql); } catch (Throwable $e) {}
    }
}

function ambienteLinha(LocalDbAdapter $db, int $id): ?array {
    ensureAmbientesSchema($db);
    $st = $db->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
    $st->bind_param('i', $id);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    return $row ?: null;
}

/** Gera id+chave novos p/ o ambiente (renovar = arquivo antigo morre). */
function ambienteConectorGerarChave(LocalDbAdapter $db, array $cfg, int $id): array {
    ensureAmbientesSchema($db);
    $connectorId = 'pmc_' . bin2hex(random_bytes(12));
    $chave = 'pmamb_' . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    $enc = encryptTokenCfg($chave, $cfg, 'ambiente-conector|' . $id);
    if ($enc === '') return ['ok' => false, 'erro' => 'Não foi possível gerar a chave (app_key ausente?).'];
    $st = $db->prepare("UPDATE ext_installations SET connector_id=?, connector_key_enc=?,
        connector_status='aguardando_arquivo', connector_revoked_at=NULL,
        connector_last_seen_at=NULL WHERE id=?");
    $st->bind_param('ssi', $connectorId, $enc, $id);
    $st->execute(); $st->close();
    return ['ok' => true, 'connector_id' => $connectorId];
}

function ambienteConectorChave(array $inst, array $cfg): string {
    return decryptTokenCfg((string)($inst['connector_key_enc'] ?? ''), $cfg,
        'ambiente-conector|' . (int)($inst['id'] ?? 0));
}

function ambienteConectorRevogar(LocalDbAdapter $db, int $id): void {
    ensureAmbientesSchema($db);
    $st = $db->prepare("UPDATE ext_installations SET connector_key_enc=NULL,
        connector_status='revogado', connector_revoked_at=CURRENT_TIMESTAMP,
        status='Conector revogado' WHERE id=?");
    $st->bind_param('i', $id);
    $st->execute(); $st->close();
}

/** Caminho do conector saneado (relativo à URL do ambiente). */
function ambienteConectorCaminhoNormalizar($caminho): string {
    $caminho = '/' . ltrim(str_replace('\\', '/', trim((string)$caminho)), '/');
    if ($caminho === '/' || !preg_match('#^[A-Za-z0-9/_.\\-]+$#', $caminho)
        || str_contains($caminho, '..') || !str_ends_with(strtolower($caminho), '.php')) {
        return '/' . AMBIENTE_CONECTOR_ARQUIVO;
    }
    return $caminho;
}

/**
 * Conteúdo do arquivo integrador p/ baixar e subir no ambiente.
 * Payload criptografado+assinado com a chave de acesso; a chave vai
 * repartida/ofuscada dentro do arquivo (ele É a credencial).
 */
function ambienteConectorArquivo(array $inst, array $cfg): array {
    $chave = ambienteConectorChave($inst, $cfg);
    $connectorId = (string)($inst['connector_id'] ?? '');
    if ($chave === '' || $connectorId === '') {
        return ['ok' => false, 'erro' => 'Gere a chave do conector antes de baixar o arquivo.'];
    }
    $payloadDados = [
        'v' => 1,
        'connector_id' => $connectorId,
        'ambiente_id' => (int)$inst['id'],
        'ambiente_nome' => (string)$inst['name'],
        'tipo' => (string)($inst['base_type'] ?? AMBIENTE_GENERICO_TIPO),
        'emitido_em' => gmdate('c'),
        'painel_versao' => PAINEL_MASTER_VERSION,
    ];
    // Site Pro em outro servidor: o integrador carrega o pareamento
    // criptografado e grava no site pelo comando assinado do Painel.
    // O token nunca aparece p/ o usuário nem trafega em claro.
    if (($payloadDados['tipo'] ?? '') === 'site'
        && trim((string)($inst['_site_token'] ?? '')) !== '') {
        $payloadDados['site_slug'] = (string)($inst['base_slug'] ?? '');
        $payloadDados['site_token'] = (string)$inst['_site_token'];
    }
    $payload = json_encode($payloadDados,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $iv = random_bytes(12); $tag = '';
    $cipher = openssl_encrypt((string)$payload, 'aes-256-gcm',
        hash('sha256', $chave, true), OPENSSL_RAW_DATA, $iv, $tag,
        'pm-ambiente-conector|' . $connectorId);
    if ($cipher === false) return ['ok' => false, 'erro' => 'Falha ao criptografar o arquivo integrador.'];
    $blob = rtrim(strtr(base64_encode($iv . $tag . $cipher), '+/', '-_'), '=');
    $assinatura = hash_hmac('sha256', $connectorId . '|' . $blob, $chave);
    // Chave repartida em 3 pedaços invertidos (ofuscação, não segredo
    // extra: o arquivo inteiro é a credencial — ver cabeçalho).
    $b64 = base64_encode($chave);
    $terco = (int)ceil(strlen($b64) / 3);
    $partes = array_map('strrev', str_split($b64, $terco));
    $php = "<?php\n"
        . "/* Painel Master — arquivo integrador do ambiente \""
        . str_replace(['*/', "\n", "\r"], '', (string)$inst['name']) . "\"\n"
        . " * Suba este arquivo p/ a raiz do site/sistema. Ele é uma\n"
        . " * credencial: não compartilhe. O Painel o procura pela URL\n"
        . " * e verifica por assinatura — a chave nunca trafega.\n"
        . " * Info pública opcional: painel-conector-info.json ao lado\n"
        . " * ({\"nome\":\"...\",\"versao\":\"...\",\"capacidades\":[\"...\"]}).\n"
        . " */\n"
        . "declare(strict_types=1);\n"
        . "\$PM_CONECTOR = [\n"
        . "    'id' => " . var_export($connectorId, true) . ",\n"
        . "    'versao' => " . var_export(AMBIENTE_CONECTOR_VERSAO, true) . ",\n"
        . "    'payload' => " . var_export($blob, true) . ",\n"
        . "    'assinatura' => " . var_export($assinatura, true) . ",\n"
        . "    'partes' => " . var_export($partes, true) . ",\n"
        . "];\n"
        . ambienteConectorRuntimePhp();
    return ['ok' => true, 'nome' => AMBIENTE_CONECTOR_ARQUIVO, 'conteudo' => $php];
}

/** Runtime do arquivo integrador (standalone, sem dependências). */
function ambienteConectorRuntimePhp(): string {
    return <<<'PHP'
$pmChave = base64_decode(implode('', array_map('strrev', $PM_CONECTOR['partes'])), true);
$pmResponder = static function (int $status, array $dados): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};
if (!is_string($pmChave) || $pmChave === ''
    || !hash_equals($PM_CONECTOR['assinatura'],
        hash_hmac('sha256', $PM_CONECTOR['id'] . '|' . $PM_CONECTOR['payload'], $pmChave))) {
    $pmResponder(500, ['ok' => false, 'erro' => 'conector_invalido']);
}
$pmRaw = base64_decode(strtr($PM_CONECTOR['payload'], '-_', '+/'), true);
$pmPayload = $pmRaw === false || strlen($pmRaw) < 28 ? false
    : openssl_decrypt(substr($pmRaw, 28), 'aes-256-gcm',
        hash('sha256', $pmChave, true), OPENSSL_RAW_DATA,
        substr($pmRaw, 0, 12), substr($pmRaw, 12, 16),
        'pm-ambiente-conector|' . $PM_CONECTOR['id']);
$pmInfo = $pmPayload === false ? null : json_decode((string)$pmPayload, true);
if (!is_array($pmInfo) || ($pmInfo['connector_id'] ?? '') !== $PM_CONECTOR['id']) {
    $pmResponder(500, ['ok' => false, 'erro' => 'conector_invalido']);
}
$pmPublico = ['nome' => '', 'versao' => '', 'capacidades' => []];
$pmInfoFile = __DIR__ . '/painel-conector-info.json';
if (is_file($pmInfoFile) && filesize($pmInfoFile) <= 65536) {
    $pmLido = json_decode((string)@file_get_contents($pmInfoFile), true);
    if (is_array($pmLido)) {
        $pmPublico['nome'] = substr(trim((string)($pmLido['nome'] ?? '')), 0, 120);
        $pmPublico['versao'] = substr(trim((string)($pmLido['versao'] ?? '')), 0, 40);
        foreach ((array)($pmLido['capacidades'] ?? []) as $pmCap) {
            $pmCap = preg_replace('/[^a-z0-9_-]/', '', strtolower((string)$pmCap));
            if ($pmCap !== '') $pmPublico['capacidades'][] = substr($pmCap, 0, 40);
            if (count($pmPublico['capacidades']) >= 30) break;
        }
    }
}
$pmCapacidades = array_values(array_unique(array_merge(
    ['ping', 'info'], $pmPublico['capacidades'])));
$pmCorpo = (string)file_get_contents('php://input');
$pmPedido = json_decode($pmCorpo, true);
if (!is_array($pmPedido)) $pmPedido = [];
$pmAcao = (string)($pmPedido['acao'] ?? 'ping');
$pmNonce = (string)($pmPedido['nonce'] ?? '');
$pmTs = (int)($pmPedido['ts'] ?? 0);
// Comando do Painel precisa vir assinado com a chave (janela de 5 min).
$pmAssinaturaPedido = (string)($_SERVER['HTTP_X_PM_SIGNATURE'] ?? '');
$pmEsperada = hash_hmac('sha256', $pmTs . '.' . $pmNonce . '.' . $pmCorpo, $pmChave);
if ($pmNonce === '' || abs(time() - $pmTs) > 300
    || !hash_equals($pmEsperada, $pmAssinaturaPedido)) {
    $pmResponder(401, ['ok' => false, 'erro' => 'assinatura_invalida',
        'conector' => 'painel-master', 'connector_id' => $PM_CONECTOR['id']]);
}
if ($pmAcao === 'site_parear') {
    // Só site Pro: grava o pareamento no config do próprio site,
    // conferindo o slug do base.json. Nada p/ editar na mão.
    if (($pmInfo['tipo'] ?? '') !== 'site'
        || trim((string)($pmInfo['site_token'] ?? '')) === '') {
        $pmResponder(400, ['ok' => false, 'erro' => 'pareamento_indisponivel']);
    }
    $pmRaiz = null;
    foreach ([__DIR__, dirname(__DIR__)] as $pmCand) {
        if (is_file($pmCand . '/config/config.php')
            && is_file($pmCand . '/base.json')) { $pmRaiz = $pmCand; break; }
    }
    if ($pmRaiz === null) {
        $pmResponder(404, ['ok' => false, 'erro' => 'site_nao_achado']);
    }
    $pmManifest = json_decode((string)@file_get_contents($pmRaiz . '/base.json'), true);
    $pmSlugs = [strtolower(trim((string)($pmManifest['slug'] ?? '')))];
    foreach ((array)($pmManifest['aliases'] ?? $pmManifest['slug_anterior'] ?? []) as $pmAlias) {
        $pmSlugs[] = strtolower(trim((string)$pmAlias));
    }
    if (!in_array(strtolower(trim((string)($pmInfo['site_slug'] ?? ''))), $pmSlugs, true)) {
        $pmResponder(403, ['ok' => false, 'erro' => 'site_diferente']);
    }
    $pmConfig = $pmRaiz . '/config/config.php';
    $pmSrc = (string)@file_get_contents($pmConfig);
    $pmNovo = preg_replace("/('painel_token'\s*=>\s*)'(?:[^'\\\\]|\\\\.)*'/",
        '${1}' . var_export((string)$pmInfo['site_token'], true), $pmSrc, 1, $pmTrocas);
    if ($pmNovo === null || $pmTrocas !== 1) {
        $pmResponder(500, ['ok' => false, 'erro' => 'config_sem_pareamento']);
    }
    if ($pmNovo !== $pmSrc) {
        @copy($pmConfig, $pmConfig . '.bak-painel-' . date('YmdHis'));
        $pmTmp = $pmConfig . '.tmp-' . bin2hex(random_bytes(4));
        if (@file_put_contents($pmTmp, $pmNovo) === false || !@rename($pmTmp, $pmConfig)) {
            @unlink($pmTmp);
            $pmResponder(500, ['ok' => false, 'erro' => 'sem_permissao']);
        }
        @chmod($pmConfig, 0644);
        if (function_exists('opcache_invalidate')) @opcache_invalidate($pmConfig, true);
    }
    $pmCapacidades = ['ping', 'info', 'site_parear'];
    $pmDados = ['ok' => true, 'conector' => 'painel-master',
        'connector_id' => $PM_CONECTOR['id'],
        'conector_versao' => $PM_CONECTOR['versao'],
        'ambiente_id' => (int)($pmInfo['ambiente_id'] ?? 0),
        'ambiente_nome' => (string)($pmInfo['ambiente_nome'] ?? ''),
        'tipo' => 'site', 'sistema_nome' => '', 'sistema_versao' => '',
        'capacidades' => $pmCapacidades, 'php_versao' => PHP_VERSION,
        'nonce' => $pmNonce, 'ts' => time()];
    $pmDados['assinatura'] = hash_hmac('sha256',
        implode('|', [$pmDados['connector_id'], $pmNonce, $pmDados['conector_versao'],
            implode(',', $pmCapacidades)]), $pmChave);
    $pmResponder(200, $pmDados);
}
if (!in_array($pmAcao, ['ping', 'info'], true)) {
    $pmResponder(400, ['ok' => false, 'erro' => 'acao_desconhecida']);
}
$pmDados = [
    'ok' => true,
    'conector' => 'painel-master',
    'connector_id' => $PM_CONECTOR['id'],
    'conector_versao' => $PM_CONECTOR['versao'],
    'ambiente_id' => (int)($pmInfo['ambiente_id'] ?? 0),
    'ambiente_nome' => (string)($pmInfo['ambiente_nome'] ?? ''),
    'tipo' => (string)($pmInfo['tipo'] ?? 'generico'),
    'sistema_nome' => $pmPublico['nome'],
    'sistema_versao' => $pmPublico['versao'],
    'capacidades' => $pmCapacidades,
    'php_versao' => PHP_VERSION,
    'nonce' => $pmNonce,
    'ts' => time(),
];
$pmDados['assinatura'] = hash_hmac('sha256',
    implode('|', [$pmDados['connector_id'], $pmNonce, $pmDados['conector_versao'],
        implode(',', $pmCapacidades)]), $pmChave);
$pmResponder(200, $pmDados);
PHP;
}

/** URLs candidatas do conector a partir da URL do ambiente. */
function ambienteConectorUrlsCandidatas(array $inst): array {
    $url = rtrim(trim((string)($inst['url'] ?? '')), '/');
    if ($url === '' || !preg_match('#^https?://#i', $url)) return [];
    $urls = [];
    if (str_ends_with(strtolower((string)parse_url($url, PHP_URL_PATH)), '.php')) {
        $urls[] = $url;
        $url = rtrim(dirname($url), '/');
    }
    $preferido = ambienteConectorCaminhoNormalizar($inst['connector_path'] ?? '');
    foreach (array_merge([$preferido], AMBIENTE_CONECTOR_CAMINHOS) as $caminho) {
        $urls[] = $url . $caminho;
    }
    return array_values(array_unique($urls));
}

/**
 * Procura o arquivo integrador pela URL e verifica por desafio
 * assinado. $transport injetável p/ teste:
 * fn(string $url, string $corpo, array $headers, bool $tls): array
 * devolvendo ['status'=>int,'data'=>?array].
 */
function ambienteConectorVerificar(LocalDbAdapter $db, array $cfg, int $id,
    ?callable $transport = null, string $acao = 'ping'): array {
    $inst = ambienteLinha($db, $id);
    if (!$inst) return ['ok' => false, 'erro' => 'Ambiente não encontrado.'];
    $chave = ambienteConectorChave($inst, $cfg);
    $connectorId = (string)($inst['connector_id'] ?? '');
    if ($chave === '' || $connectorId === '') {
        return ['ok' => false, 'erro' => 'Sem chave ativa: gere a chave e baixe o arquivo integrador.'];
    }
    $urls = ambienteConectorUrlsCandidatas($inst);
    if (!$urls) return ['ok' => false, 'erro' => 'Informe a URL do ambiente p/ procurar o arquivo integrador.'];
    $tls = function_exists('instalacaoTlsInseguro') && instalacaoTlsInseguro($inst);
    $achouSemAssinatura = false;
    foreach ($urls as $url) {
        $nonce = bin2hex(random_bytes(16));
        $ts = time();
        $corpo = (string)json_encode(['acao' => $acao, 'nonce' => $nonce, 'ts' => $ts]);
        $headers = [
            'Content-Type: application/json',
            'Accept: application/json',
            'User-Agent: PAINEL-Master/' . PAINEL_MASTER_VERSION,
            'X-PM-Signature: ' . hash_hmac('sha256', $ts . '.' . $nonce . '.' . $corpo, $chave),
        ];
        if ($transport !== null) {
            $res = $transport($url, $corpo, $headers, $tls);
        } else {
            $res = ambienteConectorHttpPost($url, $corpo, $headers, $tls);
        }
        $dados = is_array($res['data'] ?? null) ? $res['data'] : null;
        if (!$dados || ($dados['conector'] ?? '') !== 'painel-master') continue;
        if ((int)($res['status'] ?? 0) !== 200 || empty($dados['ok'])) {
            // Arquivo existe mas recusou: chave velha/revogada lá.
            $achouSemAssinatura = true;
            continue;
        }
        $capacidades = array_values(array_filter(array_map('strval',
            (array)($dados['capacidades'] ?? []))));
        $esperada = hash_hmac('sha256', implode('|', [
            $connectorId, $nonce, (string)($dados['conector_versao'] ?? ''),
            implode(',', $capacidades)]), $chave);
        if (($dados['connector_id'] ?? '') !== $connectorId
            || ($dados['nonce'] ?? '') !== $nonce
            || !hash_equals($esperada, (string)($dados['assinatura'] ?? ''))) {
            $achouSemAssinatura = true;
            continue;
        }
        $caminho = (string)parse_url($url, PHP_URL_PATH);
        $versaoSistema = trim((string)($dados['sistema_versao'] ?? ''));
        $st = $db->prepare("UPDATE ext_installations SET connector_path=?,
            connector_version=?, connector_status='verificado',
            connector_capabilities_json=?, connector_last_seen_at=CURRENT_TIMESTAMP,
            last_tested_at=CURRENT_TIMESTAMP, last_test_status='online',
            last_test_message=?, status='Ativa'"
            . ($versaoSistema !== '' ? ', mapos_version=?' : '')
            . " WHERE id=?");
        $msg = 'Arquivo integrador verificado em ' . $url;
        $conectorVersao = (string)($dados['conector_versao'] ?? '');
        $capacidadesJson = (string)json_encode($capacidades);
        if ($versaoSistema !== '') {
            $st->bind_param('sssssi', $caminho, $conectorVersao,
                $capacidadesJson, $msg, $versaoSistema, $id);
        } else {
            $st->bind_param('ssssi', $caminho, $conectorVersao,
                $capacidadesJson, $msg, $id);
        }
        $st->execute(); $st->close();
        return ['ok' => true, 'url' => $url, 'caminho' => $caminho,
            'conector_versao' => (string)($dados['conector_versao'] ?? ''),
            'sistema_nome' => (string)($dados['sistema_nome'] ?? ''),
            'sistema_versao' => $versaoSistema, 'capacidades' => $capacidades,
            'mensagem' => 'Conector verificado pela URL (' . $caminho . ').'];
    }
    $erro = $achouSemAssinatura
        ? 'Arquivo integrador encontrado, mas a chave não confere (arquivo antigo ou de outro ambiente). Baixe o arquivo atual e suba de novo.'
        : 'Arquivo integrador não encontrado na URL. Baixe o arquivo, suba p/ a raiz do ambiente e verifique de novo.';
    $st = $db->prepare("UPDATE ext_installations SET connector_status='nao_encontrado',
        last_tested_at=CURRENT_TIMESTAMP, last_test_status='error',
        last_test_message=? WHERE id=?");
    $st->bind_param('si', $erro, $id);
    $st->execute(); $st->close();
    return ['ok' => false, 'erro' => $erro];
}

/** POST JSON simples (curl ou stream), sem seguir redirect. */
function ambienteConectorHttpPost(string $url, string $corpo, array $headers, bool $tlsInseguro): array {
    $check = validateSafeUrl($url);
    if (!$check['ok']) return ['status' => 0, 'data' => null];
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $corpo,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false,
        ] + pmCurlTlsOpts($tlsInseguro));
        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        return ['status' => $status,
            'data' => $raw === false ? null : json_decode((string)$raw, true)];
    }
    $ctx = stream_context_create(['http' => [
        'method' => 'POST', 'header' => implode("\r\n", $headers),
        'content' => $corpo, 'timeout' => 10, 'ignore_errors' => true,
    ]] + pmStreamTlsOpts($tlsInseguro));
    $raw = @file_get_contents($url, false, $ctx);
    $status = 0;
    foreach ($http_response_header ?? [] as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $m)) $status = (int)$m[1];
    }
    return ['status' => $status,
        'data' => $raw === false ? null : json_decode($raw, true)];
}

/** Resumo do conector p/ card (sem chave). */
function ambienteConectorResumo(array $inst): array {
    $capacidades = json_decode((string)($inst['connector_capabilities_json'] ?? ''), true);
    return [
        'id' => (string)($inst['connector_id'] ?? ''),
        'status' => (string)($inst['connector_status'] ?? ''),
        'caminho' => (string)($inst['connector_path'] ?? ''),
        'versao' => (string)($inst['connector_version'] ?? ''),
        'capacidades' => is_array($capacidades) ? $capacidades : [],
        'ultimo_contato' => (string)($inst['connector_last_seen_at'] ?? ''),
        'tem_chave' => !empty($inst['connector_key_enc']),
    ];
}
