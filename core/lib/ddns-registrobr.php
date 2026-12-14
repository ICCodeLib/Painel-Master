<?php
declare(strict_types=1);

/**
 * PAINEL Master — DDNS Pro: compra/gestão de domínio .br (Registro.br)
 *
 * Limite honesto (pesquisa na documentação oficial do Registro.br):
 * NÃO existe API REST pública de revenda p/ registrar domínio .br.
 * O caminho oficial é o protocolo EPP (TCP+TLS, porta 700), restrito
 * a provedor homologado: contrato com o NIC.br, homologação técnica
 * no ambiente de testes (beta.registro.br), certificado TLS próprio
 * emitido pelo NIC.br, IPs de conexão liberados e depósito inicial
 * (mínimo de 100 operações; create/renew custam R$ 36,00/ano na
 * tabela oficial consultada). Sem essa credencial de provedor,
 * NADA registra de verdade aqui: a consulta de disponibilidade usa
 * o RDAP público (indicativa) e o pedido fica aguardando — a tela
 * diz isso em texto curto, sem fingir registro.
 *
 * Fluxo self-service (1.10.2): o cliente pesquisa sozinho (nome
 * livre → sugestões .br), valida dados/preço e compra pelo DDNS ou
 * pela PM Store — NÃO precisa ter Pro antes: ao confirmar o
 * pagamento do domínio, o DDNS libera os recursos Pro (licença
 * 'ddns-pro' emitida e ativada neste servidor pelo período
 * comprado). Pagamento é confirmado pelo admin (sem gateway,
 * mesmo padrão da PM Store); registro/renovação/transferência/DNS
 * via EPP quando a credencial é válida.
 *
 * Segredos: senha EPP, certificado TLS (+senha) e authInfo ficam
 * cifrados com a app_key (encryptTokenCfg, contexto próprio), só
 * admin grava, e NUNCA voltam p/ tela, log ou auditoria (resumo só
 * diz "configurado/não configurado"). Documento do titular também
 * cifrado; na tela, só mascarado.
 *
 * Transportes injetáveis ($opcoes['transporte_epp'] /
 * ['transporte_rdap']) p/ prova com mock em tests/ddns-registrobr.php
 * — sem rede e sem credencial real nos testes.
 * Licença: MIT (o Core; o módulo DDNS Pro declara a dele)
 */

/** Recurso Pro que libera comprar/gerir domínio no DDNS. */
const DDNS_PRO_RECURSO = 'ddns-pro';
/** Slug do módulo DDNS (expansão do Painel). */
const DDNS_MODULO_SLUG = 'painel-ddns';
/** Produto opcional na PM Store cujo preço manda no domínio/ano. */
const DDNS_DOMINIO_PRODUTO_SLUG = 'painel-ddns-dominio';
/** Custo oficial de referência create/renew (R$ 36,00/ano). */
const DDNS_REGISTROBR_CUSTO_ANO_CENTS = 3600;

function ensureDdnsDominioSchema(LocalDbAdapter $db): void
{
    frenteCExecDdl($db, [
        "CREATE TABLE IF NOT EXISTS ext_ddns_dominios (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            dominio TEXT NOT NULL UNIQUE,
            titular_nome TEXT NOT NULL DEFAULT '',
            titular_documento_enc TEXT NOT NULL DEFAULT '',
            titular_email TEXT NOT NULL DEFAULT '',
            titular_nascimento TEXT NOT NULL DEFAULT '',
            anos INTEGER NOT NULL DEFAULT 1,
            preco_cents INTEGER NOT NULL DEFAULT 0,
            custo_cents INTEGER NOT NULL DEFAULT 0,
            status TEXT NOT NULL DEFAULT 'aguardando_pagamento',
            ticket TEXT NOT NULL DEFAULT '',
            expira_em TEXT NULL,
            ns_json TEXT NOT NULL DEFAULT '[]',
            authinfo_enc TEXT NOT NULL DEFAULT '',
            auto_renovar INTEGER NOT NULL DEFAULT 0,
            licenca_id INTEGER NULL,
            compra_pmstore_id INTEGER NULL,
            ultimo_erro TEXT NOT NULL DEFAULT '',
            criado_por TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS ext_ddns_dominio_eventos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            dominio_id INTEGER NOT NULL,
            tipo TEXT NOT NULL DEFAULT '',
            status TEXT NOT NULL DEFAULT '',
            mensagem TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE INDEX IF NOT EXISTS idx_ddns_dom_ev ON ext_ddns_dominio_eventos(dominio_id, id)",
    ], [
        "CREATE TABLE IF NOT EXISTS ext_ddns_dominios (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            dominio VARCHAR(190) NOT NULL,
            titular_nome VARCHAR(180) NOT NULL DEFAULT '',
            titular_documento_enc TEXT NOT NULL,
            titular_email VARCHAR(180) NOT NULL DEFAULT '',
            titular_nascimento VARCHAR(10) NOT NULL DEFAULT '',
            anos INT NOT NULL DEFAULT 1,
            preco_cents INT NOT NULL DEFAULT 0,
            custo_cents INT NOT NULL DEFAULT 0,
            status VARCHAR(32) NOT NULL DEFAULT 'aguardando_pagamento',
            ticket VARCHAR(60) NOT NULL DEFAULT '',
            expira_em DATETIME NULL,
            ns_json TEXT NOT NULL,
            authinfo_enc TEXT NOT NULL,
            auto_renovar TINYINT(1) NOT NULL DEFAULT 0,
            licenca_id INT UNSIGNED NULL,
            compra_pmstore_id INT UNSIGNED NULL,
            ultimo_erro VARCHAR(255) NOT NULL DEFAULT '',
            criado_por VARCHAR(180) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id), UNIQUE KEY uq_ddns_dominio_br (dominio)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS ext_ddns_dominio_eventos (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            dominio_id INT NOT NULL,
            tipo VARCHAR(32) NOT NULL DEFAULT '',
            status VARCHAR(32) NOT NULL DEFAULT '',
            mensagem VARCHAR(255) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id), KEY idx_ddns_dom_ev (dominio_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ]);
}

/* =====================================================================
 * Utilidades / validação
 * ===================================================================== */

function ddnsActorAdmin(array $actor, array $opcoes = []): bool
{
    if (isset($opcoes['is_admin'])) return !empty($opcoes['is_admin']);
    return in_array(strtolower(trim((string)($actor['role'] ?? ''))),
        ['admin', 'super_admin', 'superadmin'], true);
}

function ddnsDominioBrNormalizar(string $entrada): string
{
    $d = strtolower(trim($entrada));
    $d = (string)preg_replace('#^https?://#', '', $d);
    $d = rtrim(explode('/', $d)[0], '.');
    return $d;
}

/** Domínio registrável .br: nome.br ou nome.categoria.br (sem subdomínio). */
function ddnsDominioBrValido(string $dominio): bool
{
    $dominio = ddnsDominioBrNormalizar($dominio);
    if (!str_ends_with($dominio, '.br') || strlen($dominio) > 190) return false;
    $partes = explode('.', $dominio);
    if (count($partes) < 2 || count($partes) > 3) return false;
    foreach ($partes as $p) {
        if (!preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/', $p)) return false;
    }
    // Nome (1º rótulo) com pelo menos 2 caracteres, regra do .br.
    return strlen($partes[0]) >= 2;
}

function ddnsDocumentoDigitos(string $doc): string
{
    return (string)preg_replace('/\D/', '', $doc);
}

/** CPF ou CNPJ com dígito verificador (titular do domínio). */
function ddnsDocumentoValido(string $doc): bool
{
    $d = ddnsDocumentoDigitos($doc);
    if (strlen($d) === 14) return licencaCnpjValido($d);
    if (strlen($d) !== 11 || preg_match('/^(\d)\1{10}$/', $d)) return false;
    foreach ([9, 10] as $pos) {
        $soma = 0;
        for ($i = 0; $i < $pos; $i++) $soma += (int)$d[$i] * ($pos + 1 - $i);
        $dig = ($soma * 10) % 11;
        if ($dig === 10) $dig = 0;
        if ((int)$d[$pos] !== $dig) return false;
    }
    return true;
}

function ddnsDocumentoFormatar(string $doc): string
{
    $d = ddnsDocumentoDigitos($doc);
    if (strlen($d) === 14) return licencaCnpjFormatar($d);
    if (strlen($d) === 11) {
        return substr($d, 0, 3) . '.' . substr($d, 3, 3) . '.'
            . substr($d, 6, 3) . '-' . substr($d, 9, 2);
    }
    return $doc;
}

function ddnsDocumentoMascarado(string $doc): string
{
    $d = ddnsDocumentoDigitos($doc);
    if (strlen($d) < 5) return '•••';
    return '•••.•••.' . substr($d, -5, 3) . '-' . substr($d, -2);
}

function ddnsErroCurto(string $msg): string
{
    $msg = trim((string)preg_replace('/\s+/', ' ', $msg));
    return mb_substr($msg, 0, 255);
}

function ddnsDominioAuditar(LocalDbAdapter $db, string $nivel, string $acao,
                            string $mensagem, array $actor, array $meta = []): void
{
    try {
        recordAudit($db, $nivel, 'ddns', $acao, ddnsErroCurto($mensagem),
            ['id' => (int)($actor['id'] ?? 0),
             'name' => trim((string)($actor['name'] ?? '')) ?: 'DDNS',
             'email' => trim((string)($actor['email'] ?? '')),
             'role' => trim((string)($actor['role'] ?? '')) ?: 'admin'],
            $meta);
    } catch (Throwable $e) {
        // Auditoria indisponível não trava o fluxo.
    }
}

function ddnsDominioEvento(LocalDbAdapter $db, int $dominioId, string $tipo,
                           string $status, string $mensagem): void
{
    try {
        frenteCDbExec($db,
            'INSERT INTO ext_ddns_dominio_eventos (dominio_id, tipo, status, mensagem)
             VALUES (?, ?, ?, ?)', 'isss',
            [$dominioId, substr($tipo, 0, 32), substr($status, 0, 32),
             ddnsErroCurto($mensagem)]);
    } catch (Throwable $e) {
    }
}

/* =====================================================================
 * Licença Pro (vínculo DDNS Pro)
 * ===================================================================== */

/**
 * Estado do DDNS Pro neste servidor: libera com recurso 'ddns-pro'
 * ou 'painel-pro' ativo, ou com o módulo painel-ddns licenciado
 * (manifesto Pro) e ativado aqui. Módulo MIT/ausente NÃO libera
 * sozinho — comprar domínio é recurso Pro.
 */
function ddnsProEstado(LocalDbAdapter $db, array $opcoes = []): array
{
    foreach ([DDNS_PRO_RECURSO, LICENCA_PRO_SLUG] as $recurso) {
        try {
            $estado = licencaRecursoEstado($db, $recurso, $opcoes);
        } catch (Throwable $e) {
            $estado = ['ok' => false];
        }
        if (!empty($estado['ok'])) {
            return ['ok' => true, 'codigo' => 'ativo', 'recurso' => $recurso,
                'mensagem' => '',
                'licenca_id' => isset($estado['ativacao']['licenca_id'])
                    ? (int)$estado['ativacao']['licenca_id'] : null];
        }
    }
    try {
        $modulo = licencaModuloCatalogo($db, DDNS_MODULO_SLUG);
        if (licencaModuloEhLicenciado($modulo)) {
            $estado = licencaModuloEstado($db, DDNS_MODULO_SLUG, $opcoes);
            if (!empty($estado['ok'])) {
                return ['ok' => true, 'codigo' => 'ativo',
                    'recurso' => DDNS_MODULO_SLUG, 'mensagem' => '',
                    'licenca_id' => isset($estado['ativacao']['licenca_id'])
                        ? (int)$estado['ativacao']['licenca_id'] : null];
            }
            return ['ok' => false, 'codigo' => (string)($estado['codigo'] ?? 'sem_licenca'),
                'recurso' => DDNS_MODULO_SLUG,
                'mensagem' => ddnsErroCurto((string)($estado['mensagem'] ?? ''))
                    ?: 'DDNS Pro sem licença ativa neste servidor.',
                'licenca_id' => null];
        }
    } catch (Throwable $e) {
    }
    // Domínio comprado aqui (pago/registrado) também libera o Pro:
    // é a concessão da compra, mesmo se a licença não pôde nascer.
    try {
        ensureDdnsDominioSchema($db);
        $dom = frenteCDbOne($db,
            "SELECT id, licenca_id FROM ext_ddns_dominios
             WHERE status IN ('pago', 'registrado', 'pendente_dns',
                 'pendente_doc', 'transferencia_pendente')
               AND (expira_em IS NULL OR expira_em > CURRENT_TIMESTAMP)
             ORDER BY id DESC LIMIT 1");
        if ($dom !== null) {
            return ['ok' => true, 'codigo' => 'ativo_dominio',
                'recurso' => DDNS_PRO_RECURSO, 'mensagem' => '',
                'licenca_id' => $dom['licenca_id'] !== null
                    ? (int)$dom['licenca_id'] : null,
                'dominio_id' => (int)$dom['id']];
        }
    } catch (Throwable $e) {
    }
    return ['ok' => false, 'codigo' => 'sem_licenca_pro',
        'recurso' => DDNS_PRO_RECURSO,
        'mensagem' => 'Recursos Pro do DDNS liberam ao comprar um '
            . 'domínio .br aqui ou na PM Store (ou com licença Pro).',
        'licenca_id' => null];
}

function ddnsProExigir(LocalDbAdapter $db, array $opcoes = []): ?array
{
    $estado = ddnsProEstado($db, $opcoes);
    return $estado['ok'] ? null
        : ['ok' => false, 'codigo' => $estado['codigo'],
           'erro' => $estado['mensagem'], 'pro' => $estado];
}

/* =====================================================================
 * Preço configurável (admin / PM Store)
 * ===================================================================== */

/**
 * Preço de venda por ano (centavos). Precedência: produto
 * 'painel-ddns-dominio' na PM Store (preço > 0, editável pelo admin
 * lá) → configuração do admin nesta tela → 0 (não vende ainda).
 */
function ddnsDominioPrecoAnoCents(LocalDbAdapter $db): int
{
    try {
        $produto = pmstoreProdutoRow($db, DDNS_DOMINIO_PRODUTO_SLUG);
        if ($produto !== null && (int)($produto['preco_cents'] ?? 0) > 0
                && (int)($produto['publicado'] ?? 1) === 1) {
            return (int)$produto['preco_cents'];
        }
    } catch (Throwable $e) {
    }
    return max(0, (int)getSetting($db, 'ddns_dominio_preco_ano_cents', '0'));
}

/** Admin: salva o preço/ano e espelha no produto da PM Store se existir. */
function ddnsDominioSalvarPreco(LocalDbAdapter $db, int $precoCents,
                               array $actor, array $opcoes = []): array
{
    if (!ddnsActorAdmin($actor, $opcoes)) {
        return ['ok' => false, 'erro' => 'Apenas administradores.'];
    }
    $precoCents = max(0, min(100000000, $precoCents));
    setSetting($db, 'ddns_dominio_preco_ano_cents', (string)$precoCents);
    try {
        ddnsDominioGarantirProdutoPmstore($db, $precoCents);
    } catch (Throwable $e) {
    }
    ddnsDominioAuditar($db, 'INFO', 'ddns.dominio_preco',
        'Preço do domínio .br salvo: ' . formatBRL($precoCents) . '/ano.',
        $actor, ['preco_cents' => $precoCents]);
    return ['ok' => true, 'preco_cents' => $precoCents,
        'mensagem' => $precoCents > 0
            ? 'Preço salvo: ' . formatBRL($precoCents) . ' por ano.'
            : 'Preço zerado: venda de domínio desligada até definir um preço.'];
}

/* =====================================================================
 * Credenciais do provedor EPP (cifradas, só admin)
 * ===================================================================== */

function ddnsRegistroBrConfigInterna(LocalDbAdapter $db): array
{
    $enc = '';
    try {
        $enc = getSetting($db, 'ddns_registrobr_config_enc', '');
    } catch (Throwable $e) {
    }
    $json = $enc !== '' ? decryptTokenCfg($enc, painelCfgAtual() ?? [],
        'ddns-registrobr') : '';
    $cfg = $json !== '' ? json_decode($json, true) : null;
    $cfg = is_array($cfg) ? $cfg : [];
    return [
        'ambiente' => ($cfg['ambiente'] ?? 'producao') === 'teste'
            ? 'teste' : 'producao',
        'usuario' => trim((string)($cfg['usuario'] ?? '')),
        'senha' => (string)($cfg['senha'] ?? ''),
        'cert_pem' => (string)($cfg['cert_pem'] ?? ''),
        'cert_senha' => (string)($cfg['cert_senha'] ?? ''),
        'ns' => array_values(array_filter(array_map(
            static fn($n): string => ddnsDominioBrNormalizar((string)$n),
            (array)($cfg['ns'] ?? [])))),
        'contato_admin' => trim((string)($cfg['contato_admin'] ?? '')),
        'contato_tech' => trim((string)($cfg['contato_tech'] ?? '')),
        'contato_billing' => trim((string)($cfg['contato_billing'] ?? '')),
    ];
}

/** Resumo p/ tela: NUNCA inclui senha/certificado. */
function ddnsRegistroBrConfigResumo(LocalDbAdapter $db): array
{
    $cfg = ddnsRegistroBrConfigInterna($db);
    $completa = $cfg['usuario'] !== '' && $cfg['senha'] !== ''
        && $cfg['cert_pem'] !== '' && count($cfg['ns']) >= 2;
    return [
        'ambiente' => $cfg['ambiente'],
        'host' => $cfg['ambiente'] === 'teste'
            ? 'beta.registro.br:700' : 'epp.registro.br:700',
        'usuario_configurado' => $cfg['usuario'] !== '',
        'senha_configurada' => $cfg['senha'] !== '',
        'certificado_configurado' => $cfg['cert_pem'] !== '',
        'ns' => $cfg['ns'],
        'contatos_configurados' => $cfg['contato_admin'] !== ''
            || $cfg['contato_tech'] !== '' || $cfg['contato_billing'] !== '',
        'completa' => $completa,
        'mensagem' => $completa
            ? 'Credencial de provedor EPP configurada ('
                . ($cfg['ambiente'] === 'teste' ? 'ambiente de testes' : 'produção') . ').'
            : 'Sem credencial completa de provedor EPP do Registro.br: '
                . 'consulta é indicativa e nenhum domínio é registrado de verdade.',
    ];
}

/**
 * Admin grava a credencial. Campo de segredo vazio mantém o atual;
 * 'remover' apaga tudo. Retorna só o resumo (sem segredo).
 */
function ddnsRegistroBrConfigSalvar(LocalDbAdapter $db, array $dados,
                                    array $actor, array $opcoes = []): array
{
    if (!ddnsActorAdmin($actor, $opcoes)) {
        return ['ok' => false, 'erro' => 'Apenas administradores.'];
    }
    if (!empty($dados['remover'])) {
        setSetting($db, 'ddns_registrobr_config_enc', '');
        ddnsDominioAuditar($db, 'WARN', 'ddns.registrobr_credencial',
            'Credencial EPP do Registro.br removida.', $actor);
        return ['ok' => true, 'resumo' => ddnsRegistroBrConfigResumo($db),
            'mensagem' => 'Credencial removida.'];
    }
    $atual = ddnsRegistroBrConfigInterna($db);
    $ns = [];
    foreach (preg_split('/[\s,;]+/', (string)($dados['ns'] ?? '')) ?: [] as $n) {
        $n = ddnsDominioBrNormalizar($n);
        if ($n !== '' && ddnsDominioValido($n)) $ns[] = $n;
    }
    if (isset($dados['ns']) && trim((string)$dados['ns']) !== ''
            && count($ns) < 2) {
        return ['ok' => false,
            'erro' => 'Informe pelo menos 2 servidores DNS (NS) válidos. '
                . 'O Registro.br exige 2 NS respondendo pelo domínio.'];
    }
    $cfg = [
        'ambiente' => ($dados['ambiente'] ?? $atual['ambiente']) === 'teste'
            ? 'teste' : 'producao',
        'usuario' => mb_substr(trim((string)($dados['usuario'] ?? '')) !== ''
            ? trim((string)$dados['usuario']) : $atual['usuario'], 0, 60),
        'senha' => (string)($dados['senha'] ?? '') !== ''
            ? (string)$dados['senha'] : $atual['senha'],
        'cert_pem' => trim((string)($dados['cert_pem'] ?? '')) !== ''
            ? trim((string)$dados['cert_pem']) : $atual['cert_pem'],
        'cert_senha' => (string)($dados['cert_senha'] ?? '') !== ''
            ? (string)$dados['cert_senha'] : $atual['cert_senha'],
        'ns' => $ns !== [] ? array_slice(array_unique($ns), 0, 6) : $atual['ns'],
        'contato_admin' => mb_substr(trim((string)($dados['contato_admin'] ?? '')) !== ''
            ? trim((string)$dados['contato_admin']) : $atual['contato_admin'], 0, 60),
        'contato_tech' => mb_substr(trim((string)($dados['contato_tech'] ?? '')) !== ''
            ? trim((string)$dados['contato_tech']) : $atual['contato_tech'], 0, 60),
        'contato_billing' => mb_substr(trim((string)($dados['contato_billing'] ?? '')) !== ''
            ? trim((string)$dados['contato_billing']) : $atual['contato_billing'], 0, 60),
    ];
    if ($cfg['cert_pem'] !== ''
            && !str_contains($cfg['cert_pem'], 'BEGIN CERTIFICATE')) {
        return ['ok' => false,
            'erro' => 'Certificado inválido: cole o PEM do provedor '
                . '(certificado + chave) emitido pelo NIC.br.'];
    }
    $enc = encryptTokenCfg((string)json_encode($cfg, JSON_UNESCAPED_SLASHES),
        painelCfgAtual() ?? [], 'ddns-registrobr');
    setSetting($db, 'ddns_registrobr_config_enc', $enc);
    $resumo = ddnsRegistroBrConfigResumo($db);
    ddnsDominioAuditar($db, 'INFO', 'ddns.registrobr_credencial',
        'Credencial EPP do Registro.br salva (' . $cfg['ambiente'] . ', '
        . ($resumo['completa'] ? 'completa' : 'incompleta') . ').',
        $actor, ['ambiente' => $cfg['ambiente'],
                 'completa' => $resumo['completa']]);
    return ['ok' => true, 'resumo' => $resumo,
        'mensagem' => 'Credencial salva cifrada. ' . $resumo['mensagem']];
}

/* =====================================================================
 * Cliente EPP (XML + transporte TLS / mock)
 * ===================================================================== */

function ddnsEppEsc(string $valor): string
{
    return htmlspecialchars($valor, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function ddnsEppEnvelope(string $comando, string $extensao = ''): string
{
    $clTrid = 'PM-' . bin2hex(random_bytes(6));
    return '<?xml version="1.0" encoding="ISO-8859-1" standalone="no"?>'
        . '<epp xmlns="urn:ietf:params:xml:ns:epp-1.0" '
        . 'xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
        . '<command>' . $comando
        . ($extensao !== '' ? '<extension>' . $extensao . '</extension>' : '')
        . '<clTRID>' . $clTrid . '</clTRID></command></epp>';
}

function ddnsEppXmlLogin(string $usuario, string $senha): string
{
    return ddnsEppEnvelope('<login><clID>' . ddnsEppEsc($usuario) . '</clID>'
        . '<pw>' . ddnsEppEsc($senha) . '</pw>'
        . '<options><version>1.0</version><lang>pt</lang></options>'
        . '<svcs>'
        . '<objURI>urn:ietf:params:xml:ns:domain-1.0</objURI>'
        . '<objURI>urn:ietf:params:xml:ns:contact-1.0</objURI>'
        . '<svcExtension>'
        . '<extURI>urn:ietf:params:xml:ns:brdomain-1.0</extURI>'
        . '<extURI>urn:ietf:params:xml:ns:brorg-1.0</extURI>'
        . '</svcExtension></svcs></login>');
}

function ddnsEppXmlCheck(string $dominio): string
{
    return ddnsEppEnvelope('<check><domain:check '
        . 'xmlns:domain="urn:ietf:params:xml:ns:domain-1.0">'
        . '<domain:name>' . ddnsEppEsc($dominio) . '</domain:name>'
        . '</domain:check></check>');
}

function ddnsEppNsXml(array $ns): string
{
    $xml = '<domain:ns>';
    foreach ($ns as $host) {
        $xml .= '<domain:hostAttr><domain:hostName>' . ddnsEppEsc($host)
            . '</domain:hostName></domain:hostAttr>';
    }
    return $xml . '</domain:ns>';
}

function ddnsEppXmlCreate(string $dominio, int $anos, array $ns,
                          string $organizacao, array $contatos,
                          string $authInfo, bool $autoRenovar): string
{
    $contatoXml = '';
    foreach (['admin', 'tech', 'billing'] as $tipo) {
        if (!empty($contatos[$tipo])) {
            $contatoXml .= '<domain:contact type="' . $tipo . '">'
                . ddnsEppEsc((string)$contatos[$tipo]) . '</domain:contact>';
        }
    }
    return ddnsEppEnvelope(
        '<create><domain:create xmlns:domain="urn:ietf:params:xml:ns:domain-1.0">'
        . '<domain:name>' . ddnsEppEsc($dominio) . '</domain:name>'
        . '<domain:period unit="y">' . max(1, min(10, $anos)) . '</domain:period>'
        . ddnsEppNsXml($ns) . $contatoXml
        . '<domain:authInfo><domain:pw>' . ddnsEppEsc($authInfo)
        . '</domain:pw></domain:authInfo></domain:create></create>',
        '<brdomain:create xmlns:brdomain="urn:ietf:params:xml:ns:brdomain-1.0">'
        . '<brdomain:organization>' . ddnsEppEsc($organizacao)
        . '</brdomain:organization>'
        . '<brdomain:autoRenew active="' . ($autoRenovar ? '1' : '0') . '"/>'
        . '</brdomain:create>');
}

function ddnsEppXmlRenew(string $dominio, string $expiraData, int $anos): string
{
    return ddnsEppEnvelope('<renew><domain:renew '
        . 'xmlns:domain="urn:ietf:params:xml:ns:domain-1.0">'
        . '<domain:name>' . ddnsEppEsc($dominio) . '</domain:name>'
        . '<domain:curExpDate>' . ddnsEppEsc(substr($expiraData, 0, 10))
        . '</domain:curExpDate>'
        . '<domain:period unit="y">' . max(1, min(10, $anos)) . '</domain:period>'
        . '</domain:renew></renew>');
}

function ddnsEppXmlTransfer(string $dominio, string $authInfo): string
{
    return ddnsEppEnvelope('<transfer op="request"><domain:transfer '
        . 'xmlns:domain="urn:ietf:params:xml:ns:domain-1.0">'
        . '<domain:name>' . ddnsEppEsc($dominio) . '</domain:name>'
        . '<domain:authInfo><domain:pw>' . ddnsEppEsc($authInfo)
        . '</domain:pw></domain:authInfo></domain:transfer></transfer>');
}

function ddnsEppXmlInfo(string $dominio): string
{
    return ddnsEppEnvelope('<info><domain:info '
        . 'xmlns:domain="urn:ietf:params:xml:ns:domain-1.0">'
        . '<domain:name hosts="all">' . ddnsEppEsc($dominio) . '</domain:name>'
        . '</domain:info></info>');
}

function ddnsEppXmlUpdateNs(string $dominio, array $adicionar, array $remover): string
{
    $add = $adicionar !== [] ? '<domain:add>' . ddnsEppNsXml($adicionar)
        . '</domain:add>' : '';
    $rem = $remover !== [] ? '<domain:rem>' . ddnsEppNsXml($remover)
        . '</domain:rem>' : '';
    return ddnsEppEnvelope('<update><domain:update '
        . 'xmlns:domain="urn:ietf:params:xml:ns:domain-1.0">'
        . '<domain:name>' . ddnsEppEsc($dominio) . '</domain:name>'
        . $add . $rem . '</domain:update></update>');
}

/** Parse tolerante da resposta EPP (sem expor o XML bruto). */
function ddnsEppParse(string $xml): array
{
    $res = ['codigo' => 0, 'mensagem' => '', 'disponivel' => null,
        'ticket' => '', 'expira_em' => '', 'ns' => [], 'pendente' => '',
        'status' => []];
    if (preg_match('/<result code="(\d+)">\s*<msg[^>]*>(.*?)<\/msg>/s', $xml, $m)) {
        $res['codigo'] = (int)$m[1];
        $res['mensagem'] = ddnsErroCurto(html_entity_decode(
            strip_tags($m[2]), ENT_QUOTES, 'UTF-8'));
    }
    if (preg_match('/<domain:name avail="([01])"/', $xml, $m)) {
        $res['disponivel'] = $m[1] === '1';
    }
    if (preg_match('/<brdomain:ticketNumber>(\d+)<\/brdomain:ticketNumber>/', $xml, $m)) {
        $res['ticket'] = $m[1];
    }
    if (preg_match('/<domain:exDate>([^<]+)<\/domain:exDate>/', $xml, $m)) {
        $res['expira_em'] = trim($m[1]);
    }
    if (preg_match_all('/<domain:hostName>([^<]+)<\/domain:hostName>/', $xml, $m)) {
        $res['ns'] = array_values(array_unique(array_map(
            static fn($n): string => strtolower(trim((string)$n)), $m[1])));
    }
    if (preg_match_all('/<domain:status s="([^"]+)"/', $xml, $m)) {
        $res['status'] = $m[1];
    }
    if (str_contains($xml, '<brdomain:dns')) $res['pendente'] = 'dns';
    elseif (str_contains($xml, '<brdomain:doc')) $res['pendente'] = 'doc';
    elseif (str_contains($xml, '<brdomain:releaseProc')) $res['pendente'] = 'liberacao';
    $res['ok'] = in_array($res['codigo'], [1000, 1001], true);
    return $res;
}

/**
 * Executa login + comandos numa sessão EPP. Transporte mock:
 * callable(string $xml): string (resposta por comando, login incluso).
 * Real: TLS p/ epp/beta.registro.br:700 com certificado do provedor
 * (AC privada do NIC.br: sem verificação pública de cadeia, com
 * nome do host conferido) e framing EPP de 4 bytes.
 */
function ddnsEppExecutar(array $cfg, array $comandos, $transporte = null): array
{
    $login = ddnsEppXmlLogin((string)$cfg['usuario'], (string)$cfg['senha']);
    if (is_callable($transporte)) {
        $respostas = [];
        $loginRes = ddnsEppParse((string)$transporte($login));
        if (!$loginRes['ok']) {
            return ['ok' => false, 'codigo' => 'login',
                'erro' => 'Registro.br recusou o login EPP. Confira usuário, '
                    . 'senha, certificado e IP liberado.',
                'respostas' => []];
        }
        foreach ($comandos as $xml) {
            $respostas[] = ddnsEppParse((string)$transporte($xml));
        }
        return ['ok' => true, 'respostas' => $respostas];
    }

    $host = ($cfg['ambiente'] ?? 'producao') === 'teste'
        ? 'beta.registro.br' : 'epp.registro.br';
    $certArquivo = null;
    $ctx = ['ssl' => ['verify_peer' => false, 'verify_peer_name' => true,
        'peer_name' => $host, 'SNI_enabled' => true]];
    if (!empty($cfg['cert_pem'])) {
        $certArquivo = tempnam(sys_get_temp_dir(), 'pm-epp-');
        if ($certArquivo !== false) {
            @chmod($certArquivo, 0600);
            file_put_contents($certArquivo, (string)$cfg['cert_pem']);
            $ctx['ssl']['local_cert'] = $certArquivo;
            if (!empty($cfg['cert_senha'])) {
                $ctx['ssl']['passphrase'] = (string)$cfg['cert_senha'];
            }
        }
    }
    $errno = 0; $errstr = '';
    $sock = @stream_socket_client('ssl://' . $host . ':700', $errno, $errstr,
        15, STREAM_CLIENT_CONNECT, stream_context_create($ctx));
    if ($certArquivo) @unlink($certArquivo);
    if ($sock === false) {
        return ['ok' => false, 'codigo' => 'conexao',
            'erro' => 'Não conectou no EPP do Registro.br (' . $host
                . ':700). Confira certificado, IP liberado e saída TLS.',
            'respostas' => []];
    }
    stream_set_timeout($sock, 20);
    $ler = static function () use ($sock): string {
        $cab = '';
        while (strlen($cab) < 4 && !feof($sock)) {
            $parte = fread($sock, 4 - strlen($cab));
            if ($parte === false || $parte === '') break;
            $cab .= $parte;
        }
        if (strlen($cab) < 4) return '';
        $tam = unpack('N', $cab)[1] - 4;
        if ($tam <= 0 || $tam > 1048576) return '';
        $corpo = '';
        while (strlen($corpo) < $tam && !feof($sock)) {
            $parte = fread($sock, $tam - strlen($corpo));
            if ($parte === false || $parte === '') break;
            $corpo .= $parte;
        }
        return $corpo;
    };
    $enviar = static function (string $xml) use ($sock, $ler): string {
        // Registro.br aceita só ISO-8859-1 no EPP.
        $bytes = mb_convert_encoding($xml, 'ISO-8859-1', 'UTF-8');
        fwrite($sock, pack('N', strlen($bytes) + 4) . $bytes);
        return $ler();
    };
    try {
        $ler(); // greeting
        $loginRes = ddnsEppParse($enviar($login));
        if (!$loginRes['ok']) {
            return ['ok' => false, 'codigo' => 'login',
                'erro' => 'Registro.br recusou o login EPP. Confira usuário, '
                    . 'senha, certificado e IP liberado.',
                'respostas' => []];
        }
        $respostas = [];
        foreach ($comandos as $xml) {
            $respostas[] = ddnsEppParse($enviar($xml));
        }
        $enviar(ddnsEppEnvelope('<logout/>'));
        return ['ok' => true, 'respostas' => $respostas];
    } finally {
        fclose($sock);
    }
}

/** Roda 1 comando EPP com a credencial salva; erro curto se incompleta. */
function ddnsEppComando(LocalDbAdapter $db, string $xml, array $opcoes = []): array
{
    $resumo = ddnsRegistroBrConfigResumo($db);
    if (!$resumo['completa'] && !is_callable($opcoes['transporte_epp'] ?? null)) {
        return ['ok' => false, 'codigo' => 'sem_credencial',
            'erro' => 'Sem credencial de provedor EPP do Registro.br. '
                . 'Nada foi registrado de verdade; configure a credencial '
                . '(homologação + certificado do NIC.br) e tente de novo.'];
    }
    $cfg = ddnsRegistroBrConfigInterna($db);
    if (is_callable($opcoes['transporte_epp'] ?? null)
            && ($cfg['usuario'] === '' || $cfg['senha'] === '')) {
        // Mock de teste: credencial fictícia só p/ montar o login.
        $cfg['usuario'] = $cfg['usuario'] ?: 'mock';
        $cfg['senha'] = $cfg['senha'] ?: 'mock';
    }
    $sessao = ddnsEppExecutar($cfg, [$xml], $opcoes['transporte_epp'] ?? null);
    if (!$sessao['ok']) return $sessao;
    $res = $sessao['respostas'][0] ?? ['ok' => false, 'codigo' => 0,
        'mensagem' => ''];
    if (!$res['ok']) {
        return ['ok' => false, 'codigo' => 'epp_' . (int)$res['codigo'],
            'erro' => ddnsErroCurto('Registro.br: '
                . ($res['mensagem'] !== '' ? $res['mensagem']
                    : 'operação recusada (código ' . (int)$res['codigo'] . ').')),
            'epp' => $res];
    }
    return ['ok' => true, 'epp' => $res];
}

/* =====================================================================
 * Consulta de disponibilidade (EPP ou RDAP público)
 * ===================================================================== */

function ddnsRdapConsultar(string $dominio, $transporte = null): array
{
    $url = 'https://rdap.registro.br/domain/' . rawurlencode($dominio);
    if (is_callable($transporte)) {
        [$http, $corpo] = array_pad((array)$transporte($url), 2, '');
        $http = (int)$http;
    } else {
        $http = 0; $corpo = '';
        $ctx = stream_context_create(['http' => ['timeout' => 8,
            'ignore_errors' => true,
            'header' => "Accept: application/rdap+json\r\n"]]);
        $resposta = @file_get_contents($url, false, $ctx);
        foreach (($http_response_header ?? []) as $linha) {
            if (preg_match('#^HTTP/\S+ (\d+)#', $linha, $m)) $http = (int)$m[1];
        }
        $corpo = is_string($resposta) ? $resposta : '';
    }
    if ($http === 404) {
        return ['ok' => true, 'disponivel' => true, 'fonte' => 'rdap',
            'mensagem' => 'Parece livre no RDAP público (indicativo: '
                . 'nome reservado/em liberação só o EPP confirma).'];
    }
    if ($http === 200) {
        $dados = json_decode((string)$corpo, true);
        $temStatus = is_array($dados) && !empty($dados['status']);
        return ['ok' => true, 'disponivel' => false, 'fonte' => 'rdap',
            'mensagem' => $temStatus
                ? 'Já registrado (RDAP público).'
                : 'Indisponível no momento (pode estar em processo de liberação).'];
    }
    return ['ok' => false, 'disponivel' => null, 'fonte' => 'rdap',
        'mensagem' => 'Não deu p/ consultar agora. Tente de novo em instantes.'];
}

/**
 * Disponibilidade + preço. Com credencial EPP completa (ou mock),
 * domain:check manda; sem ela, RDAP público indicativo.
 */
function ddnsDominioConsultar(LocalDbAdapter $db, string $dominio,
                              array $opcoes = []): array
{
    $dominio = ddnsDominioBrNormalizar($dominio);
    $preco = ddnsDominioPrecoAnoCents($db);
    $base = ['dominio' => $dominio, 'preco_ano_cents' => $preco,
        'custo_ano_cents' => DDNS_REGISTROBR_CUSTO_ANO_CENTS,
        'pro' => ddnsProEstado($db, $opcoes),
        'credencial' => ddnsRegistroBrConfigResumo($db)];
    if (!ddnsDominioBrValido($dominio)) {
        return array_merge($base, ['ok' => false, 'disponivel' => null,
            'fonte' => '', 'erro' => 'Domínio inválido. Use algo como '
                . 'sualoja.com.br (só .br, sem subdomínio).']);
    }
    if ($base['credencial']['completa']
            || is_callable($opcoes['transporte_epp'] ?? null)) {
        $res = ddnsEppComando($db, ddnsEppXmlCheck($dominio), $opcoes);
        if ($res['ok']) {
            $livre = $res['epp']['disponivel'] === true;
            return array_merge($base, ['ok' => true, 'disponivel' => $livre,
                'fonte' => 'epp',
                'mensagem' => $livre ? 'Disponível p/ registro (EPP).'
                    : 'Indisponível p/ registro (EPP).']);
        }
        if (($res['codigo'] ?? '') !== 'sem_credencial') {
            return array_merge($base, ['ok' => false, 'disponivel' => null,
                'fonte' => 'epp', 'erro' => $res['erro']]);
        }
    }
    $rdap = ddnsRdapConsultar($dominio, $opcoes['transporte_rdap'] ?? null);
    return array_merge($base, ['ok' => $rdap['ok'],
        'disponivel' => $rdap['disponivel'], 'fonte' => 'rdap',
        'mensagem' => $rdap['mensagem'],
        'erro' => $rdap['ok'] ? '' : $rdap['mensagem']]);
}

/* =====================================================================
 * Pedido de compra + operações
 * ===================================================================== */

function ddnsDominioRow(LocalDbAdapter $db, int $id): ?array
{
    ensureDdnsDominioSchema($db);
    return frenteCDbOne($db, 'SELECT * FROM ext_ddns_dominios WHERE id = ?',
        'i', [$id]);
}

/** Linha p/ tela: documento mascarado, sem authInfo/segredo. */
function ddnsDominioPedidoPublico(LocalDbAdapter $db, array $row): array
{
    $doc = decryptTokenCfg((string)($row['titular_documento_enc'] ?? ''),
        painelCfgAtual() ?? [], 'ddns-dominio-doc');
    return [
        'id' => (int)$row['id'], 'dominio' => (string)$row['dominio'],
        'titular_nome' => (string)$row['titular_nome'],
        'titular_documento' => ddnsDocumentoMascarado($doc),
        'titular_email' => (string)$row['titular_email'],
        'anos' => (int)$row['anos'],
        'preco_cents' => (int)$row['preco_cents'],
        'custo_cents' => (int)$row['custo_cents'],
        'status' => (string)$row['status'],
        'ticket' => (string)$row['ticket'],
        'expira_em' => (string)($row['expira_em'] ?? ''),
        'ns' => json_decode((string)($row['ns_json'] ?? '[]'), true) ?: [],
        'auto_renovar' => !empty($row['auto_renovar']),
        'licenca_id' => $row['licenca_id'] !== null ? (int)$row['licenca_id'] : null,
        'compra_pmstore_id' => $row['compra_pmstore_id'] !== null
            ? (int)$row['compra_pmstore_id'] : null,
        'ultimo_erro' => (string)$row['ultimo_erro'],
        'created_at' => (string)$row['created_at'],
    ];
}

function ddnsDominiosListar(LocalDbAdapter $db, int $limite = 100): array
{
    ensureDdnsDominioSchema($db);
    $rows = frenteCDbAll($db,
        'SELECT * FROM ext_ddns_dominios ORDER BY id DESC LIMIT ?', 'i',
        [max(1, min(500, $limite))]);
    return array_map(static fn(array $r): array =>
        ddnsDominioPedidoPublico($db, $r), $rows);
}

function ddnsDominioEventos(LocalDbAdapter $db, int $id, int $limite = 20): array
{
    ensureDdnsDominioSchema($db);
    return frenteCDbAll($db,
        'SELECT tipo, status, mensagem, created_at
         FROM ext_ddns_dominio_eventos WHERE dominio_id = ?
         ORDER BY id DESC LIMIT ?', 'ii', [$id, max(1, min(100, $limite))]);
}

function ddnsDominioAtualizarStatus(LocalDbAdapter $db, int $id, string $status,
                                    string $erro = '', array $extra = []): void
{
    $sets = ['status = ?', 'ultimo_erro = ?'];
    $tipos = 'ss';
    $params = [$status, ddnsErroCurto($erro)];
    foreach (['ticket' => 's', 'expira_em' => 's', 'ns_json' => 's'] as $col => $t) {
        if (array_key_exists($col, $extra)) {
            $sets[] = $col . ' = ?';
            $tipos .= $t;
            $params[] = $extra[$col];
        }
    }
    $params[] = $id;
    frenteCDbExec($db, 'UPDATE ext_ddns_dominios SET ' . implode(', ', $sets)
        . ', updated_at = CURRENT_TIMESTAMP WHERE id = ?', $tipos . 'i', $params);
}

/**
 * Pedido de compra self-service (SEM Pro prévio: comprar é o que
 * libera o Pro). Exige só preço configurado e titular válido.
 * Nasce aguardando_pagamento; pagamento confirmado pelo admin
 * (sem gateway) libera o Pro e habilita o registro.
 * Pedido ativo do mesmo domínio é reaproveitado.
 */
function ddnsDominioPedidoCriar(LocalDbAdapter $db, array $dados,
                                array $actor, array $opcoes = []): array
{
    ensureDdnsDominioSchema($db);
    $dominio = ddnsDominioBrNormalizar((string)($dados['dominio'] ?? ''));
    if (!ddnsDominioBrValido($dominio)) {
        return ['ok' => false, 'erro' => 'Domínio inválido. Use algo como '
            . 'sualoja.com.br (só .br, sem subdomínio).'];
    }
    $nome = mb_substr(trim((string)($dados['titular_nome'] ?? '')), 0, 180);
    $email = mb_substr(trim((string)($dados['titular_email'] ?? '')), 0, 180);
    $doc = ddnsDocumentoDigitos((string)($dados['titular_documento'] ?? ''));
    if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false,
            'erro' => 'Informe nome e e-mail válidos do titular.'];
    }
    if (!ddnsDocumentoValido($doc)) {
        return ['ok' => false,
            'erro' => 'CPF/CNPJ do titular inválido. Confira os dígitos.'];
    }
    $nascimento = trim((string)($dados['titular_nascimento'] ?? ''));
    if (strlen($doc) === 11 && $nascimento !== ''
            && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $nascimento)) {
        return ['ok' => false,
            'erro' => 'Data de nascimento do titular inválida (AAAA-MM-DD).'];
    }
    $anos = max(1, min(10, (int)($dados['anos'] ?? 1)));
    if (str_ends_with($dominio, '.nom.br') && $anos < 3) $anos = 3;
    $precoAno = ddnsDominioPrecoAnoCents($db);
    if ($precoAno <= 0) {
        return ['ok' => false, 'codigo' => 'sem_preco',
            'erro' => 'Preço do domínio ainda não configurado pelo '
                . 'administrador (DDNS → Domínio .br ou PM Store).'];
    }
    $existente = frenteCDbOne($db,
        'SELECT * FROM ext_ddns_dominios WHERE dominio = ?', 's', [$dominio]);
    if ($existente !== null
            && !in_array((string)$existente['status'],
                ['cancelado', 'erro'], true)) {
        return ['ok' => true, 'ja_existia' => true,
            'pedido' => ddnsDominioPedidoPublico($db, $existente),
            'mensagem' => 'Já existe pedido/domínio p/ ' . $dominio . '.'];
    }
    $pro = ddnsProEstado($db, $opcoes);
    $autoRenovar = !empty($dados['auto_renovar']) ? 1 : 0;
    $compraId = null;
    try {
        $compra = pmstoreCompraDoModulo($db, DDNS_MODULO_SLUG);
        if ($compra !== null) $compraId = (int)$compra['id'];
    } catch (Throwable $e) {
    }
    $preco = $precoAno * $anos;
    $custo = DDNS_REGISTROBR_CUSTO_ANO_CENTS * $anos;
    $docEnc = encryptTokenCfg($doc, painelCfgAtual() ?? [], 'ddns-dominio-doc');
    if ($existente !== null) {
        frenteCDbExec($db,
            "UPDATE ext_ddns_dominios SET titular_nome = ?,
                titular_documento_enc = ?, titular_email = ?,
                titular_nascimento = ?, anos = ?, preco_cents = ?,
                custo_cents = ?, status = 'aguardando_pagamento',
                ultimo_erro = '', licenca_id = ?, compra_pmstore_id = ?,
                updated_at = CURRENT_TIMESTAMP WHERE id = ?",
            'ssssiiiisii',
            [$nome, $docEnc, $email, $nascimento, $anos, $preco, $custo,
             $pro['licenca_id'], $compraId, (int)$existente['id']]);
        $id = (int)$existente['id'];
    } else {
        frenteCDbExec($db,
            'INSERT INTO ext_ddns_dominios (dominio, titular_nome,
                titular_documento_enc, titular_email, titular_nascimento,
                anos, preco_cents, custo_cents, status, licenca_id,
                compra_pmstore_id, criado_por)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            'sssssiiisiis',
            [$dominio, $nome, $docEnc, $email, $nascimento, $anos, $preco,
             $custo, 'aguardando_pagamento', $pro['licenca_id'], $compraId,
             mb_substr((string)($actor['name'] ?? ''), 0, 180)]);
        $id = $db->lastInsertId();
    }
    frenteCDbExec($db,
        'UPDATE ext_ddns_dominios SET auto_renovar = ? WHERE id = ?',
        'ii', [$autoRenovar, $id]);
    ddnsDominioEvento($db, $id, 'pedido', 'aguardando_pagamento',
        'Pedido criado: ' . $dominio . ' por ' . $anos . ' ano(s), '
        . formatBRL($preco) . '.');
    ddnsDominioAuditar($db, 'INFO', 'ddns.dominio_pedido',
        'Pedido de domínio ' . $dominio . ' (' . $anos . ' ano(s), '
        . formatBRL($preco) . ') aguardando pagamento.', $actor,
        ['dominio' => $dominio, 'preco_cents' => $preco]);
    return ['ok' => true, 'ja_existia' => false,
        'pedido' => ddnsDominioPedidoPublico($db, ddnsDominioRow($db, $id) ?? []),
        'mensagem' => 'Pedido criado p/ ' . $dominio . ' (' . formatBRL($preco)
            . '). Ao confirmar o pagamento, os recursos Pro do DDNS '
            . 'liberam neste Painel e o registro é feito com a '
            . 'credencial EPP válida.'];
}

/** Admin confirma o pagamento do pedido (manual, sem gateway). */
function ddnsDominioConfirmarPagamento(LocalDbAdapter $db, int $id,
                                       array $actor, array $opcoes = []): array
{
    if (!ddnsActorAdmin($actor, $opcoes)) {
        return ['ok' => false, 'erro' => 'Apenas administradores.'];
    }
    $row = ddnsDominioRow($db, $id);
    if ($row === null) return ['ok' => false, 'erro' => 'Pedido não encontrado.'];
    if ((string)$row['status'] === 'aguardando_pagamento') {
        ddnsDominioAtualizarStatus($db, $id, 'pago');
        ddnsDominioEvento($db, $id, 'pagamento', 'pago',
            'Pagamento confirmado pelo administrador.');
        ddnsDominioAuditar($db, 'SUCCESS', 'ddns.dominio_pagamento',
            'Pagamento do domínio ' . $row['dominio'] . ' confirmado.',
            $actor, ['dominio' => (string)$row['dominio']]);
        $row = ddnsDominioRow($db, $id) ?? $row;
    }
    // Comprar o domínio libera os recursos Pro do DDNS.
    $pro = ddnsDominioLiberarPro($db, $row, $actor, $opcoes);
    $row = ddnsDominioRow($db, $id) ?? $row;
    return ['ok' => true, 'pedido' => ddnsDominioPedidoPublico($db, $row),
        'pro' => $pro,
        'mensagem' => 'Pagamento confirmado e recursos Pro do DDNS '
            . 'liberados. Já pode registrar.'];
}

/** Registro via EPP (exige pago + credencial válida; libera Pro). */
function ddnsDominioRegistrar(LocalDbAdapter $db, int $id, array $actor,
                              array $opcoes = []): array
{
    $row = ddnsDominioRow($db, $id);
    if ($row === null) return ['ok' => false, 'erro' => 'Pedido não encontrado.'];
    if ((string)$row['status'] === 'registrado') {
        return ['ok' => true, 'ja_existia' => true,
            'pedido' => ddnsDominioPedidoPublico($db, $row),
            'mensagem' => 'Domínio já registrado.'];
    }
    if (!in_array((string)$row['status'],
            ['pago', 'erro', 'pendente_dns', 'pendente_doc'], true)) {
        return ['ok' => false, 'codigo' => 'nao_pago',
            'erro' => 'Confirme o pagamento antes de registrar.'];
    }
    if (!ddnsRegistroBrConfigResumo($db)['completa']
            && !is_callable($opcoes['transporte_epp'] ?? null)) {
        $erro = 'Sem credencial de provedor EPP do Registro.br. '
            . 'Nada foi registrado de verdade; configure a credencial '
            . '(homologação + certificado do NIC.br) e tente de novo.';
        ddnsDominioAtualizarStatus($db, $id, 'pago', $erro);
        ddnsDominioEvento($db, $id, 'registro', 'erro', $erro);
        return ['ok' => false, 'codigo' => 'sem_credencial', 'erro' => $erro,
            'pedido' => ddnsDominioPedidoPublico($db, $row)];
    }
    $cfg = ddnsRegistroBrConfigInterna($db);
    $ns = array_values(array_filter(array_map(
        static fn($n): string => ddnsDominioBrNormalizar((string)$n),
        (array)($opcoes['ns'] ?? $cfg['ns']))));
    if (count($ns) < 2) {
        $erro = 'Configure pelo menos 2 servidores DNS (NS) na credencial '
            . 'EPP. O Registro.br exige 2 NS respondendo pelo domínio.';
        ddnsDominioAtualizarStatus($db, $id, (string)$row['status'], $erro);
        return ['ok' => false, 'codigo' => 'sem_ns', 'erro' => $erro];
    }
    $doc = decryptTokenCfg((string)$row['titular_documento_enc'],
        painelCfgAtual() ?? [], 'ddns-dominio-doc');
    $organizacao = ddnsDocumentoFormatar($doc);
    if (strlen($doc) === 11 && (string)$row['titular_nascimento'] !== '') {
        $organizacao .= ' ' . (string)$row['titular_nascimento'];
    }
    $authInfo = decryptTokenCfg((string)($row['authinfo_enc'] ?? ''),
        painelCfgAtual() ?? [], 'ddns-dominio-auth');
    if ($authInfo === '') {
        $authInfo = bin2hex(random_bytes(9));
        frenteCDbExec($db,
            'UPDATE ext_ddns_dominios SET authinfo_enc = ? WHERE id = ?',
            'si', [encryptTokenCfg($authInfo, painelCfgAtual() ?? [],
                'ddns-dominio-auth'), $id]);
    }
    $xml = ddnsEppXmlCreate((string)$row['dominio'], (int)$row['anos'], $ns,
        $organizacao,
        ['admin' => $cfg['contato_admin'], 'tech' => $cfg['contato_tech'],
         'billing' => $cfg['contato_billing']],
        $authInfo, !empty($row['auto_renovar']));
    $res = ddnsEppComando($db, $xml, $opcoes);
    if (!$res['ok']) {
        // Sem credencial/recusa: pedido continua pago e retomável.
        ddnsDominioAtualizarStatus($db, $id,
            ($res['codigo'] ?? '') === 'sem_credencial'
                ? 'pago' : 'erro', (string)$res['erro']);
        ddnsDominioEvento($db, $id, 'registro', 'erro', (string)$res['erro']);
        ddnsDominioAuditar($db, 'WARN', 'ddns.dominio_registro',
            'Registro de ' . $row['dominio'] . ' não feito: '
            . $res['erro'], $actor, ['dominio' => (string)$row['dominio']]);
        return ['ok' => false, 'codigo' => $res['codigo'] ?? 'erro',
            'erro' => $res['erro'],
            'pedido' => ddnsDominioPedidoPublico($db, ddnsDominioRow($db, $id) ?? $row)];
    }
    $epp = $res['epp'];
    $status = $epp['pendente'] === 'dns' ? 'pendente_dns'
        : ($epp['pendente'] !== '' ? 'pendente_doc' : 'registrado');
    $expira = $epp['expira_em'] !== '' ? $epp['expira_em']
        : date('Y-m-d H:i:s', strtotime('+' . (int)$row['anos'] . ' years'));
    ddnsDominioAtualizarStatus($db, $id, $status, '', [
        'ticket' => (string)$epp['ticket'], 'expira_em' => $expira,
        'ns_json' => (string)json_encode($ns)]);
    $msg = $status === 'registrado'
        ? 'Domínio registrado: ' . $row['dominio'] . '.'
        : 'Registro aceito com pendência (' . $epp['pendente'] . '): '
            . $row['dominio'] . '. Ticket ' . $epp['ticket'] . '.';
    ddnsDominioEvento($db, $id, 'registro', $status, $msg);
    ddnsDominioAuditar($db, 'SUCCESS', 'ddns.dominio_registro', $msg,
        $actor, ['dominio' => (string)$row['dominio'],
                 'ticket' => (string)$epp['ticket']]);
    // Liga o domínio ao DDNS: lugar pronto p/ o roteador apontar.
    try {
        ensureDdnsSchema($db);
        $existe = frenteCDbOne($db,
            'SELECT id FROM ext_ddns_hosts WHERE dominio = ?', 's',
            [(string)$row['dominio']]);
        if ($existe === null && $status === 'registrado') {
            ddnsSalvar($db, 0, (string)$row['titular_nome'],
                (string)$row['dominio'], 60, true, false);
        }
    } catch (Throwable $e) {
    }
    ddnsDominioLiberarPro($db, ddnsDominioRow($db, $id) ?? $row,
        $actor, $opcoes);
    return ['ok' => true, 'mensagem' => $msg,
        'pedido' => ddnsDominioPedidoPublico($db, ddnsDominioRow($db, $id) ?? $row)];
}

/** Renovação via EPP (Pro ou domínio comprado aqui + credencial). */
function ddnsDominioRenovar(LocalDbAdapter $db, int $id, int $anos,
                            array $actor, array $opcoes = []): array
{
    $row = ddnsDominioRow($db, $id);
    if ($row === null) return ['ok' => false, 'erro' => 'Domínio não encontrado.'];
    if ($falha = ddnsDominioPodeGerir($db, $row, $opcoes)) return $falha;
    $anos = max(1, min(10, $anos ?: 1));
    $expira = substr((string)($row['expira_em'] ?? ''), 0, 10);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $expira)) {
        return ['ok' => false, 'codigo' => 'sem_vencimento',
            'erro' => 'Vencimento desconhecido. Use Atualizar status antes.'];
    }
    $res = ddnsEppComando($db,
        ddnsEppXmlRenew((string)$row['dominio'], $expira, $anos), $opcoes);
    if (!$res['ok']) {
        ddnsDominioAtualizarStatus($db, $id, (string)$row['status'],
            (string)$res['erro']);
        ddnsDominioEvento($db, $id, 'renovacao', 'erro', (string)$res['erro']);
        return ['ok' => false, 'codigo' => $res['codigo'] ?? 'erro',
            'erro' => $res['erro']];
    }
    $novoExpira = $res['epp']['expira_em'] !== '' ? $res['epp']['expira_em']
        : date('Y-m-d H:i:s', strtotime($expira . ' +' . $anos . ' years'));
    ddnsDominioAtualizarStatus($db, $id, 'registrado', '',
        ['expira_em' => $novoExpira]);
    $msg = 'Domínio renovado por ' . $anos . ' ano(s): ' . $row['dominio']
        . ' (vence ' . substr($novoExpira, 0, 10) . ').';
    ddnsDominioEvento($db, $id, 'renovacao', 'registrado', $msg);
    ddnsDominioAuditar($db, 'SUCCESS', 'ddns.dominio_renovacao', $msg,
        $actor, ['dominio' => (string)$row['dominio']]);
    return ['ok' => true, 'mensagem' => $msg,
        'pedido' => ddnsDominioPedidoPublico($db, ddnsDominioRow($db, $id) ?? $row)];
}

/**
 * Transferência de provedor via EPP (authInfo do titular). No .br
 * quem escolhe o provedor é o titular; se o Registro.br recusar,
 * o erro curto diz o motivo e nada muda aqui.
 */
function ddnsDominioTransferir(LocalDbAdapter $db, int $id, string $authInfo,
                               array $actor, array $opcoes = []): array
{
    $row = ddnsDominioRow($db, $id);
    if ($row === null) return ['ok' => false, 'erro' => 'Domínio não encontrado.'];
    if ($falha = ddnsDominioPodeGerir($db, $row, $opcoes)) return $falha;
    if (trim($authInfo) === '') {
        return ['ok' => false,
            'erro' => 'Informe o código de transferência (authInfo) do titular.'];
    }
    $res = ddnsEppComando($db,
        ddnsEppXmlTransfer((string)$row['dominio'], trim($authInfo)), $opcoes);
    if (!$res['ok']) {
        ddnsDominioAtualizarStatus($db, $id, (string)$row['status'],
            (string)$res['erro']);
        ddnsDominioEvento($db, $id, 'transferencia', 'erro',
            (string)$res['erro']);
        return ['ok' => false, 'codigo' => $res['codigo'] ?? 'erro',
            'erro' => $res['erro']];
    }
    ddnsDominioAtualizarStatus($db, $id, 'transferencia_pendente');
    $msg = 'Transferência solicitada: ' . $row['dominio']
        . '. Aguardando o Registro.br/titular.';
    ddnsDominioEvento($db, $id, 'transferencia', 'transferencia_pendente', $msg);
    ddnsDominioAuditar($db, 'INFO', 'ddns.dominio_transferencia', $msg,
        $actor, ['dominio' => (string)$row['dominio']]);
    return ['ok' => true, 'mensagem' => $msg,
        'pedido' => ddnsDominioPedidoPublico($db, ddnsDominioRow($db, $id) ?? $row)];
}

/** Troca os NS (DNS) do domínio via EPP domain:update. */
function ddnsDominioDnsAtualizar(LocalDbAdapter $db, int $id, array $nsNovos,
                                 array $actor, array $opcoes = []): array
{
    $row = ddnsDominioRow($db, $id);
    if ($row === null) return ['ok' => false, 'erro' => 'Domínio não encontrado.'];
    if ($falha = ddnsDominioPodeGerir($db, $row, $opcoes)) return $falha;
    $novos = [];
    foreach ($nsNovos as $n) {
        $n = ddnsDominioBrNormalizar((string)$n);
        if ($n !== '' && ddnsDominioValido($n)) $novos[] = $n;
    }
    $novos = array_slice(array_unique($novos), 0, 6);
    if (count($novos) < 2) {
        return ['ok' => false,
            'erro' => 'Informe pelo menos 2 servidores DNS (NS) válidos.'];
    }
    $atuais = json_decode((string)($row['ns_json'] ?? '[]'), true) ?: [];
    $adicionar = array_values(array_diff($novos, $atuais));
    $remover = array_values(array_diff($atuais, $novos));
    if ($adicionar === [] && $remover === []) {
        return ['ok' => true, 'mensagem' => 'DNS já está assim.',
            'pedido' => ddnsDominioPedidoPublico($db, $row)];
    }
    $res = ddnsEppComando($db, ddnsEppXmlUpdateNs(
        (string)$row['dominio'], $adicionar, $remover), $opcoes);
    if (!$res['ok']) {
        ddnsDominioAtualizarStatus($db, $id, (string)$row['status'],
            (string)$res['erro']);
        ddnsDominioEvento($db, $id, 'dns', 'erro', (string)$res['erro']);
        return ['ok' => false, 'codigo' => $res['codigo'] ?? 'erro',
            'erro' => $res['erro']];
    }
    ddnsDominioAtualizarStatus($db, $id, (string)$row['status'], '',
        ['ns_json' => (string)json_encode($novos)]);
    $msg = 'DNS atualizado: ' . $row['dominio'] . ' → '
        . implode(', ', $novos) . '.';
    ddnsDominioEvento($db, $id, 'dns', (string)$row['status'], $msg);
    ddnsDominioAuditar($db, 'SUCCESS', 'ddns.dominio_dns', $msg,
        $actor, ['dominio' => (string)$row['dominio']]);
    return ['ok' => true, 'mensagem' => $msg,
        'pedido' => ddnsDominioPedidoPublico($db, ddnsDominioRow($db, $id) ?? $row)];
}

/** Atualiza status/vencimento/NS: EPP info, ou RDAP sem credencial. */
function ddnsDominioSincronizar(LocalDbAdapter $db, int $id, array $actor,
                                array $opcoes = []): array
{
    $row = ddnsDominioRow($db, $id);
    if ($row === null) return ['ok' => false, 'erro' => 'Domínio não encontrado.'];
    $resumo = ddnsRegistroBrConfigResumo($db);
    if ($resumo['completa']
            || is_callable($opcoes['transporte_epp'] ?? null)) {
        $res = ddnsEppComando($db,
            ddnsEppXmlInfo((string)$row['dominio']), $opcoes);
        if (!$res['ok']) {
            return ['ok' => false, 'codigo' => $res['codigo'] ?? 'erro',
                'erro' => $res['erro']];
        }
        $epp = $res['epp'];
        $extra = [];
        if ($epp['expira_em'] !== '') $extra['expira_em'] = $epp['expira_em'];
        if ($epp['ns'] !== []) $extra['ns_json'] = (string)json_encode($epp['ns']);
        $status = in_array('pendingCreate', $epp['status'], true)
            ? (string)$row['status'] : 'registrado';
        ddnsDominioAtualizarStatus($db, $id, $status, '', $extra);
        ddnsDominioEvento($db, $id, 'status', $status,
            'Status atualizado via EPP.');
        return ['ok' => true, 'mensagem' => 'Status atualizado via EPP.',
            'pedido' => ddnsDominioPedidoPublico($db, ddnsDominioRow($db, $id) ?? $row)];
    }
    $rdap = ddnsRdapConsultar((string)$row['dominio'],
        $opcoes['transporte_rdap'] ?? null);
    return ['ok' => $rdap['ok'], 'mensagem' => $rdap['mensagem'],
        'erro' => $rdap['ok'] ? '' : $rdap['mensagem'],
        'pedido' => ddnsDominioPedidoPublico($db, $row)];
}

/* =====================================================================
 * Self-service 1.10.2: pesquisar, validar, comprar (DDNS e PM
 * Store), configurar e liberar o Pro pela compra do domínio.
 * ===================================================================== */

/** Pode gerir este domínio? Pro ativo OU domínio pago/registrado aqui. */
function ddnsDominioPodeGerir(LocalDbAdapter $db, array $row,
                             array $opcoes = []): ?array
{
    if (ddnsProEstado($db, $opcoes)['ok']) return null;
    if (in_array((string)($row['status'] ?? ''),
            ['pago', 'registrado', 'pendente_dns', 'pendente_doc',
             'transferencia_pendente'], true)) {
        return null;
    }
    return ['ok' => false, 'codigo' => 'sem_licenca_pro',
        'erro' => 'Gerir domínio libera ao comprar o domínio aqui '
            . 'ou na PM Store (ou com licença Pro).'];
}

/**
 * Libera os recursos Pro do DDNS pela compra do domínio: emite e
 * ativa neste servidor uma licença 'ddns-pro' pelo período
 * comprado (anos × 365 dias), vinculada ao pedido. Idempotente:
 * Pro já ativo só vincula a licença ao pedido. Se a licença não
 * puder nascer, o domínio pago/registrado já libera via
 * ddnsProEstado() — a compra nunca fica sem o Pro prometido.
 */
function ddnsDominioLiberarPro(LocalDbAdapter $db, array $row,
                              array $actor, array $opcoes = []): array
{
    $estado = ddnsProEstado($db, $opcoes);
    if (!empty($estado['ok'])) {
        if (!empty($estado['licenca_id'])
                && empty($row['licenca_id'])) {
            try {
                frenteCDbExec($db,
                    'UPDATE ext_ddns_dominios SET licenca_id = ?
                     WHERE id = ?', 'ii',
                    [(int)$estado['licenca_id'], (int)$row['id']]);
            } catch (Throwable $e) {
            }
        }
        return ['ok' => true, 'ja_ativo' => true,
            'licenca_id' => $estado['licenca_id'] ?? null,
            'mensagem' => 'Recursos Pro do DDNS já ativos.'];
    }
    try {
        $doc = decryptTokenCfg((string)($row['titular_documento_enc'] ?? ''),
            painelCfgAtual() ?? [], 'ddns-dominio-doc');
        $anos = max(1, min(10, (int)($row['anos'] ?? 1)));
        $lic = licencaEmitir($db, [
            'modulo_slug' => DDNS_MODULO_SLUG, 'modulo_nome' => 'DDNS',
            'cliente_nome' => (string)($row['titular_nome'] ?? 'Cliente'),
            'cliente_contato' => (string)($row['titular_email'] ?? ''),
            // Licença só aceita CNPJ de titular; CPF fica no pedido.
            'titular_documento' => strlen($doc) === 14 ? $doc : '',
            'recursos' => [DDNS_PRO_RECURSO], 'tipo' => 'prazo',
            'dias' => $anos * 365,
            'observacao' => 'Pro liberado pela compra do domínio '
                . (string)($row['dominio'] ?? ''),
        ], $actor);
        if (empty($lic['ok'])) {
            return ['ok' => true, 'ja_ativo' => false, 'licenca_id' => null,
                'mensagem' => 'Pro liberado pelo domínio comprado.'];
        }
        $ativ = licencaAtivar($db, (string)$lic['chave'], $actor,
            array_merge($opcoes, ['aceitar_contrato' => true,
                'slug' => DDNS_MODULO_SLUG]));
        $licId = (int)($lic['licenca']['id'] ?? 0);
        if ($licId > 0) {
            frenteCDbExec($db,
                'UPDATE ext_ddns_dominios SET licenca_id = ? WHERE id = ?',
                'ii', [$licId, (int)$row['id']]);
        }
        ddnsDominioEvento($db, (int)$row['id'], 'pro', 'ativo',
            'Recursos Pro do DDNS liberados pela compra do domínio.');
        ddnsDominioAuditar($db, 'SUCCESS', 'ddns.pro_liberado',
            'DDNS Pro liberado pela compra de '
            . (string)($row['dominio'] ?? '') . ' (' . $anos . ' ano(s)).',
            $actor, ['dominio' => (string)($row['dominio'] ?? '')]);
        return ['ok' => true, 'ja_ativo' => false,
            'licenca_id' => $licId ?: null,
            'ativada' => !empty($ativ['ok']),
            'mensagem' => 'Recursos Pro do DDNS liberados por '
                . $anos . ' ano(s).'];
    } catch (Throwable $e) {
        return ['ok' => true, 'ja_ativo' => false, 'licenca_id' => null,
            'mensagem' => 'Pro liberado pelo domínio comprado.'];
    }
}

/** Sugestões .br a partir de nome livre ou domínio digitado. */
function ddnsDominioSugestoes(string $termo): array
{
    $t = ddnsDominioBrNormalizar($termo);
    if (ddnsDominioBrValido($t)) {
        $nome = explode('.', $t)[0];
        $lista = [$t];
    } else {
        $nome = (string)preg_replace('/[^a-z0-9-]/', '-',
            strtolower(trim($termo)));
        $nome = trim((string)preg_replace('/-+/', '-', $nome), '-');
        $lista = [];
    }
    if (strlen($nome) < 2) return $lista;
    foreach (['com.br', 'br', 'net.br', 'org.br', 'emp.br'] as $cat) {
        $d = $nome . '.' . $cat;
        if (ddnsDominioBrValido($d) && !in_array($d, $lista, true)) {
            $lista[] = $d;
        }
    }
    return array_slice($lista, 0, 5);
}

/**
 * Pesquisa self-service: nome livre → sugestões com
 * disponibilidade e preço de cada uma (EPP ou RDAP indicativo).
 * Não exige Pro: comprar é o que libera o Pro.
 */
function ddnsDominioPesquisar(LocalDbAdapter $db, string $termo,
                             array $opcoes = []): array
{
    $sugestoes = ddnsDominioSugestoes($termo);
    if ($sugestoes === []) {
        return ['ok' => false,
            'erro' => 'Digite um nome com pelo menos 2 letras '
                . '(ex.: sualoja ou sualoja.com.br).',
            'resultados' => []];
    }
    $resultados = [];
    foreach ($sugestoes as $dominio) {
        $c = ddnsDominioConsultar($db, $dominio, $opcoes);
        $resultados[] = [
            'dominio' => $dominio,
            'disponivel' => $c['disponivel'] ?? null,
            'fonte' => (string)($c['fonte'] ?? ''),
            'preco_ano_cents' => (int)($c['preco_ano_cents'] ?? 0),
            'mensagem' => (string)($c['mensagem'] ?? $c['erro'] ?? ''),
            'comprar_libera_pro' => true,
        ];
    }
    return ['ok' => true, 'termo' => trim($termo),
        'preco_ano_cents' => ddnsDominioPrecoAnoCents($db),
        'pro' => ddnsProEstado($db, $opcoes),
        'credencial' => ddnsRegistroBrConfigResumo($db),
        'resultados' => $resultados,
        'mensagem' => 'Comprar o domínio libera os recursos Pro '
            . 'do DDNS neste Painel.'];
}

/** Garante o produto Domínio .br na PM Store (vitrine + preço). */
function ddnsDominioGarantirProdutoPmstore(LocalDbAdapter $db,
                                          ?int $precoCents = null): ?array
{
    ensurePmstoreSchema($db);
    $produto = pmstoreProdutoRow($db, DDNS_DOMINIO_PRODUTO_SLUG);
    $preco = $precoCents ?? ddnsDominioPrecoAnoCents($db);
    if ($produto === null) {
        frenteCDbExec($db,
            "INSERT INTO ext_pmstore_produtos (modulo_slug, produto_tipo,
                nome, descricao, categoria, tipo, preco_cents, periodo,
                dias_licenca, publicado, destaque, tags_json, origem)
             VALUES (?, 'dominio', 'Domínio .br', ?, 'Domínios', ?, ?,
                'anual', 365, 1, 1, ?, 'admin')",
            'sssis', [DDNS_DOMINIO_PRODUTO_SLUG,
                'Pesquise e compre seu domínio .br sem sair do Painel. '
                . 'A compra libera os recursos Pro do DDNS.',
                $preco > 0 ? 'pro' : 'gratis', $preco,
                (string)json_encode(['dominio', 'ddns', 'registro.br'])]);
    } else {
        frenteCDbExec($db,
            "UPDATE ext_pmstore_produtos SET produto_tipo = 'dominio',
                nome = 'Domínio .br', categoria = 'Domínios',
                preco_cents = ?, tipo = ?, periodo = 'anual',
                dias_licenca = 365, publicado = 1, origem = 'admin',
                updated_at = CURRENT_TIMESTAMP WHERE modulo_slug = ?",
            'iss', [$preco, $preco > 0 ? 'pro' : 'gratis',
                DDNS_DOMINIO_PRODUTO_SLUG]);
    }
    return pmstoreProdutoRow($db, DDNS_DOMINIO_PRODUTO_SLUG);
}

/**
 * Comprar domínio (DDNS ou PM Store, mesmo fluxo): cria/reaproveita
 * o pedido, registra a compra na PM Store vinculada (pagamento
 * manual) e devolve o resumo validado p/ o cliente conferir.
 * Opções: origem ('ddns'|'pmstore'), transporte_epp/rdap, cfg.
 */
function ddnsDominioComprar(LocalDbAdapter $db, array $dados,
                           array $actor, array $opcoes = []): array
{
    if (empty($dados['confirmou_dados'])) {
        return ['ok' => false, 'codigo' => 'confirmar_dados',
            'erro' => 'Confira domínio, titular, anos e preço e '
                . 'marque a confirmação para comprar.'];
    }
    $pedido = ddnsDominioPedidoCriar($db, $dados, $actor, $opcoes);
    if (empty($pedido['ok'])) return $pedido;
    $id = (int)$pedido['pedido']['id'];
    $row = ddnsDominioRow($db, $id);
    $compra = null;
    try {
        ddnsDominioGarantirProdutoPmstore($db);
        if (!empty($row['compra_pmstore_id'])) {
            $compra = pmstoreCompraPorId($db,
                (int)$row['compra_pmstore_id']);
        }
        if ($compra === null
                || in_array((string)$compra['status'],
                    ['cancelada', 'revogada'], true)) {
            $res = pmstoreComprarProduto($db,
                DDNS_DOMINIO_PRODUTO_SLUG, $actor, [
                    'idempotency_key' => 'dominio-' . $id . '-'
                        . (string)$row['dominio'],
                    'preco_cents' => (int)$row['preco_cents'],
                    'dias_licenca' => max(1, (int)$row['anos']) * 365,
                    'nome' => 'Domínio ' . (string)$row['dominio'],
                    'cliente_nome' => (string)$row['titular_nome'],
                    'cliente_contato' => (string)$row['titular_email'],
                ]);
            if (!empty($res['ok']) && !empty($res['compra']['id'])) {
                $compra = $res['compra'];
                frenteCDbExec($db,
                    'UPDATE ext_ddns_dominios SET compra_pmstore_id = ?
                     WHERE id = ?', 'ii', [(int)$compra['id'], $id]);
            }
        }
    } catch (Throwable $e) {
        // Pedido vale mesmo se a vitrine falhar; fica registrado.
        ddnsDominioEvento($db, $id, 'pmstore', 'erro',
            'Compra na PM Store não vinculada; pedido mantido.');
    }
    $validacao = ddnsDominioValidarCompra($db, $id, $opcoes);
    return ['ok' => true, 'ja_existia' => !empty($pedido['ja_existia']),
        'pedido' => ddnsDominioPedidoPublico($db,
            ddnsDominioRow($db, $id) ?? $row),
        'compra_pmstore' => $compra === null ? null : [
            'id' => (int)$compra['id'],
            'status' => (string)$compra['status'],
            'preco_cents' => (int)$compra['preco_cents']],
        'validacao' => $validacao,
        'origem' => (string)($opcoes['origem'] ?? 'ddns'),
        'mensagem' => 'Compra registrada p/ ' . (string)$row['dominio']
            . ' (' . formatBRL((int)$row['preco_cents']) . '). '
            . 'Ao confirmar o pagamento, o Pro do DDNS libera e o '
            . 'domínio é registrado.'];
}

/**
 * Valida a compra p/ o cliente conferir sozinho: disponibilidade
 * atual, preço do pedido × preço vigente, titular, pagamento,
 * credencial EPP e se já pode registrar / Pro já liberado.
 */
function ddnsDominioValidarCompra(LocalDbAdapter $db, int $id,
                                 array $opcoes = []): array
{
    $row = ddnsDominioRow($db, $id);
    if ($row === null) {
        return ['ok' => false, 'erro' => 'Pedido não encontrado.'];
    }
    $consulta = ddnsDominioConsultar($db, (string)$row['dominio'],
        $opcoes);
    $doc = decryptTokenCfg((string)$row['titular_documento_enc'],
        painelCfgAtual() ?? [], 'ddns-dominio-doc');
    $precoVigente = ddnsDominioPrecoAnoCents($db)
        * max(1, (int)$row['anos']);
    $pago = in_array((string)$row['status'],
        ['pago', 'registrado', 'pendente_dns', 'pendente_doc'], true);
    $itens = [
        ['rotulo' => 'Domínio', 'ok' => ddnsDominioBrValido(
            (string)$row['dominio']),
         'detalhe' => (string)$row['dominio']],
        ['rotulo' => 'Disponibilidade',
         'ok' => ($consulta['disponivel'] ?? null) === true
            || (string)$row['status'] === 'registrado',
         'detalhe' => (string)($consulta['mensagem']
            ?? $consulta['erro'] ?? '')],
        ['rotulo' => 'Titular',
         'ok' => ddnsDocumentoValido($doc)
            && filter_var((string)$row['titular_email'],
                FILTER_VALIDATE_EMAIL) !== false,
         'detalhe' => (string)$row['titular_nome'] . ' · '
            . ddnsDocumentoMascarado($doc)],
        ['rotulo' => 'Preço', 'ok' => (int)$row['preco_cents'] > 0,
         'detalhe' => formatBRL((int)$row['preco_cents']) . ' por '
            . (int)$row['anos'] . ' ano(s)'
            . ($precoVigente !== (int)$row['preco_cents']
                ? ' (preço vigente hoje: '
                    . formatBRL($precoVigente) . '; vale o do pedido)'
                : '')],
        ['rotulo' => 'Pagamento', 'ok' => $pago,
         'detalhe' => $pago ? 'confirmado'
            : 'aguardando confirmação do administrador'],
        ['rotulo' => 'Registro no Registro.br',
         'ok' => ddnsRegistroBrConfigResumo($db)['completa'],
         'detalhe' => ddnsRegistroBrConfigResumo($db)['mensagem']],
        ['rotulo' => 'Recursos Pro do DDNS',
         'ok' => ddnsProEstado($db, $opcoes)['ok'],
         'detalhe' => ddnsProEstado($db, $opcoes)['ok']
            ? 'liberados neste Painel'
            : 'liberam ao confirmar o pagamento deste domínio'],
    ];
    return ['ok' => true, 'pedido_id' => $id,
        'status' => (string)$row['status'], 'itens' => $itens,
        'pode_registrar' => $pago
            && ddnsRegistroBrConfigResumo($db)['completa'],
        'pro_liberado' => ddnsProEstado($db, $opcoes)['ok']];
}

/**
 * Configurações do domínio pelo próprio DDNS: renovação
 * automática, e-mail do titular e DNS (NS) quando já registrado.
 */
function ddnsDominioConfigurar(LocalDbAdapter $db, int $id, array $dados,
                              array $actor, array $opcoes = []): array
{
    $row = ddnsDominioRow($db, $id);
    if ($row === null) return ['ok' => false, 'erro' => 'Domínio não encontrado.'];
    $email = trim((string)($dados['titular_email']
        ?? $row['titular_email']));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'erro' => 'E-mail do titular inválido.'];
    }
    frenteCDbExec($db,
        'UPDATE ext_ddns_dominios SET titular_email = ?,
            auto_renovar = ?, updated_at = CURRENT_TIMESTAMP
         WHERE id = ?', 'sii',
        [$email, !empty($dados['auto_renovar']) ? 1 : 0, $id]);
    $avisos = [];
    $ns = $dados['ns'] ?? null;
    if (is_string($ns)) {
        $ns = preg_split('/[\s,;]+/', trim($ns)) ?: [];
    }
    if (is_array($ns) && $ns !== []
            && (string)$row['status'] === 'registrado') {
        $dns = ddnsDominioDnsAtualizar($db, $id, $ns, $actor, $opcoes);
        if (empty($dns['ok'])) return $dns;
        $avisos[] = (string)$dns['mensagem'];
    } elseif (is_array($ns) && $ns !== []) {
        $avisos[] = 'DNS troca depois do registro do domínio.';
    }
    ddnsDominioEvento($db, $id, 'config', (string)$row['status'],
        'Configurações do domínio salvas (renovação automática '
        . (!empty($dados['auto_renovar']) ? 'ligada' : 'desligada') . ').');
    return ['ok' => true,
        'pedido' => ddnsDominioPedidoPublico($db,
            ddnsDominioRow($db, $id) ?? $row),
        'avisos' => $avisos,
        'mensagem' => 'Configurações do domínio salvas.'];
}
