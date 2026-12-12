<?php
declare(strict_types=1);
/**
 * Testes da ponte módulo->Painel endurecida (geração 1.0.1).
 * Sem framework, só CLI, banco SQLite temporário:
 *   php tests/seguranca-ponte.php
 * Cobre: HMAC válido/inválido/expirado/replay, legado aceito e
 * registrado (+corte hmac_required), gate de slug, erro sem URL p/
 * não-admin, helper único (controllers delegam), app_key v1->v2 e
 * rotação, SSL padrão ligado, deny do cache e URL http recusada.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('403 Forbidden');
}

$root = dirname(__DIR__);
require_once $root . '/lib.php';

$falhas = [];
function ok(bool $cond, string $label): void {
    global $falhas;
    echo ($cond ? '  OK   ' : '  FALHA') . ' ' . $label . "\n";
    if (!$cond) $falhas[] = $label;
}

// ---- Banco temporário ----
$tmp = sys_get_temp_dir() . '/pm-ponte-' . bin2hex(random_bytes(4));
mkdir($tmp, 0750, true);
$db = new LocalDbAdapter(['db_driver' => 'sqlite', 'sqlite_path' => $tmp . '/painel.sqlite']);
$db->execSchema(
    "CREATE TABLE ext_installations (id INTEGER PRIMARY KEY, name TEXT, url TEXT,
        status TEXT DEFAULT 'Ativa', api_token_enc TEXT, mapos_login_email TEXT,
        mapos_login_pass_enc TEXT, mapos_root_path TEXT,
        tls_inseguro INTEGER DEFAULT 0, hmac_required INTEGER DEFAULT 0);
     CREATE TABLE ext_modules (id INTEGER PRIMARY KEY, slug TEXT, name TEXT,
        version TEXT, console_json TEXT);
     CREATE TABLE ext_module_deployments (id INTEGER PRIMARY KEY, module_id INTEGER,
        installation_id INTEGER, installed_version TEXT, status TEXT,
        connection_status TEXT);
     CREATE TABLE ext_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT);"
);
$db->query("INSERT INTO ext_installations (id, name, url) VALUES (1, 'Base Teste', 'https://base.exemplo')");
$db->query("INSERT INTO ext_modules (id, slug, name, version) VALUES (1, 'mapos-pedidos-trocas', 'Pedidos', '3.0.8')");
$db->query("INSERT INTO ext_module_deployments (id, module_id, installation_id, installed_version, status, connection_status)
            VALUES (1, 1, 1, '3.0.8', 'active', 'connected')");
ensureModuleApiSchema($db);

$plain = issueModuleInstallationKey($db, 1, 'mapos-pedidos-trocas');
$keyRow = $db->query('SELECT id, key_hmac FROM ext_module_keys WHERE active = 1')->fetch_assoc();
$keyId = (int)$keyRow['id'];
ok(!empty($keyRow['key_hmac']), 'emissão grava verificador key_hmac');
ok(hash_equals(moduleKeyHmacVerifier($plain), (string)$keyRow['key_hmac']),
    'verificador é o HMAC derivado da module_key');

function assinar(string $plain, string $route, array $query, string $body,
    int $uid, int $admin, int $ts, string $nonce): string {
    $canonica = moduleHmacCanonica('POST', $route, $query, hash('sha256', $body),
        $uid, $admin, $ts, $nonce);
    return hash_hmac('sha256', $canonica, moduleKeyHmacVerifier($plain));
}
$agora = time();
$body = json_encode(['usuario_id' => 7, 'usuario_admin' => false, 'x' => 1]);
$reqBase = ['method' => 'POST', 'route' => 'pedidos/criar', 'query' => [],
    'body_hash' => hash('sha256', $body), 'usuario_id' => 7,
    'usuario_admin' => false, 'key_id' => $keyId, 'now' => $agora];

// HMAC válido
$req = $reqBase + ['timestamp' => $agora, 'nonce' => 'n1',
    'signature' => assinar($plain, 'pedidos/criar', [], $body, 7, 0, $agora, 'n1')];
[$ctx, $erro] = authenticateModuleRequest($db, $req);
ok($ctx && ($ctx['auth_mode'] ?? '') === 'hmac', 'HMAC válido autentica (auth_mode=hmac)');

// Replay do mesmo nonce
[$ctx2, $erro2] = authenticateModuleRequest($db, $req);
ok(!$ctx2 && $erro2 === 'REPLAY', 'replay do nonce é recusado');

// Assinatura inválida (corpo adulterado)
$req = $reqBase + ['timestamp' => $agora, 'nonce' => 'n2',
    'signature' => assinar($plain, 'pedidos/criar', [], $body . 'x', 7, 0, $agora, 'n2')];
[$ctx3, $erro3] = authenticateModuleRequest($db, $req);
ok(!$ctx3 && $erro3 === 'UNAUTHORIZED', 'assinatura inválida é recusada');

// Expirado -> CLOCK_SKEW com server_time
$tsVelho = $agora - 3600;
$req = $reqBase + ['timestamp' => $tsVelho, 'nonce' => 'n3',
    'signature' => assinar($plain, 'pedidos/criar', [], $body, 7, 0, $tsVelho, 'n3')];
[$ctx4, $erro4, $extra4] = authenticateModuleRequest($db, $req);
ok(!$ctx4 && $erro4 === 'CLOCK_SKEW' && (int)($extra4['server_time'] ?? 0) === $agora,
    'timestamp expirado devolve CLOCK_SKEW + server_time');

// Legado aceito e registrado
[$ctx5, $erro5] = authenticateModuleRequest($db, ['plain_key' => $plain, 'now' => $agora]);
ok($ctx5 && ($ctx5['auth_mode'] ?? '') === 'legado', 'legado (chave em texto puro) aceito na transição');
$modo = $db->query('SELECT last_auth_mode FROM ext_module_keys WHERE id = ' . $keyId)->fetch_assoc();
ok(($modo['last_auth_mode'] ?? '') === 'legado', 'legado registrado em last_auth_mode');
$console = $db->query('SELECT console_json FROM ext_modules WHERE id = 1')->fetch_assoc();
ok(str_contains((string)($console['console_json'] ?? ''), 'legado'),
    'legado avisado no console do módulo');

// Corte: hmac_required recusa legado, assinado segue
$db->query('UPDATE ext_installations SET hmac_required = 1 WHERE id = 1');
[$ctx6, $erro6] = authenticateModuleRequest($db, ['plain_key' => $plain, 'now' => $agora]);
ok(!$ctx6 && $erro6 === 'HMAC_REQUIRED', 'hmac_required recusa legado (corte documentado)');
$req = $reqBase + ['timestamp' => $agora, 'nonce' => 'n4',
    'signature' => assinar($plain, 'pedidos/criar', [], $body, 7, 0, $agora, 'n4')];
[$ctx7] = authenticateModuleRequest($db, $req);
ok((bool)$ctx7, 'assinado segue aceito com hmac_required');
$db->query('UPDATE ext_installations SET hmac_required = 0 WHERE id = 1');

// Gate de slug
ok(moduleRouteSlugGate('equipamentos/listar', 'mapos-pdv') !== null,
    'gate: PDV não chama equipamentos/*');
ok(moduleRouteSlugGate('equipamentos/listar', 'mapos-equipamentos') === null,
    'gate: dono da rota passa');
ok(moduleRouteSlugGate('pdv/estado', 'mapos-bancada') !== null,
    'gate: Bancada não chama pdv/*');
ok(moduleRouteSlugGate('pedidos/criar', 'mapos-bancada') === null,
    'gate: Bancada cria pedido (fluxo legítimo)');
ok(moduleRouteSlugGate('bancada/anexo', 'mapos-pedidos-trocas') !== null,
    'gate: Pedidos não chama bancada/anexo');
ok(moduleRouteSlugGate('mapos/clientes', 'painel-configuracoes') !== null,
    'gate: central não lê mapos/*');
ok(moduleRouteSlugGate('mapos/clientes', 'mapos-bancada') === null,
    'gate: módulo nosso lê mapos/*');
ok(moduleRouteSlugGate('transferir/exportar', 'mapos-relatorios') !== null,
    'gate: Relatórios não chama transferir/*');

// ---- Helper único ----
$helperFile = $tmp . '/pm_painel_helper.php';
file_put_contents($helperFile, pmPainelHelperSource());
require_once $helperFile;
ok(function_exists('pm_painel_chamar'), 'helper do Core carrega isolado');

// Erro sem URL p/ não-admin; detalhe p/ admin (URL inalcançável local)
$cfgHelper = ['painel_url' => 'http://127.0.0.1:9', 'module_key' => 'pmk_teste', 'key_id' => 0];
$r = pm_painel_chamar($cfgHelper, 'ping', 'GET', null, [],
    ['usuario_id' => 7, 'usuario_nome' => 'Op', 'usuario_admin' => false],
    ['slug' => 'mapos-pedidos-trocas', 'timeout' => 2]);
ok(!$r['ok'] && !str_contains((string)$r['error'], '127.0.0.1'),
    'erro de comunicação sem URL p/ não-admin');
$r = pm_painel_chamar($cfgHelper, 'ping', 'GET', null, [],
    ['usuario_id' => 1, 'usuario_nome' => 'Admin', 'usuario_admin' => true],
    ['slug' => 'mapos-pedidos-trocas', 'timeout' => 2]);
ok(!$r['ok'] && str_contains((string)$r['error'], '127.0.0.1'),
    'detalhe com URL só p/ admin');

// painel_url http pública recusada antes de enviar a chave
$r = pm_painel_chamar(['painel_url' => 'http://painel.exemplo.com', 'module_key' => 'pmk_x'],
    'ping', 'GET', null, [], ['usuario_id' => 1, 'usuario_admin' => true],
    ['slug' => 'mapos-pedidos-trocas', 'timeout' => 2]);
ok(!$r['ok'] && ($r['code'] ?? '') === 'PAINEL_URL_INSEGURA',
    'helper recusa painel_url http fora de localhost');
[$okUrl] = painelUrlSegura('http://painel.exemplo.com');
ok(!$okUrl, 'Core recusa painel_url http fora de localhost no deploy');
[$okUrl] = painelUrlSegura('https://painel.exemplo.com');
ok($okUrl, 'Core aceita painel_url https');
[$okUrl] = painelUrlSegura('http://127.0.0.1:8082');
ok($okUrl, 'Core aceita http em localhost (teste)');

// Controllers delegam (sem curl próprio) — quando o repo de módulos existe
$modRoot = dirname($root) . '/painel-master-todos-modulos-v2.0.1/repositorios-github';
if (is_dir($modRoot)) {
    $controllers = [
        'mapos-bancada/files/application/controllers/Bancada.php',
        'mapos-compras/files/application/controllers/Compras.php',
        'mapos-entregas/files/application/controllers/Entregas.php',
        'mapos-entregas/files/application/controllers/Entregador_app.php',
        'mapos-equipamentos/files/application/controllers/Equipamentos.php',
        'mapos-etiquetas/files/application/controllers/Etiquetas.php',
        'mapos-faturamento/files/application/controllers/Faturamento.php',
        'mapos-importar-exportar/files/application/controllers/Importar_exportar.php',
        'mapos-inventario-auditoria/files/application/controllers/Inventario.php',
        'mapos-pagar-depois/files/application/controllers/Pagar_depois.php',
        'mapos-pdv/files/application/controllers/Pdv.php',
        'mapos-pdv/files/application/controllers/Pdv_caixa.php',
        'mapos-pedidos-trocas/files/application/controllers/Pedidos.php',
        'mapos-relatorios/files/application/controllers/Relatorios_avancado.php',
        'mapos-tv-corporativa/files/application/controllers/Tv_corporativa.php',
        'mapos-tv-corporativa/files/application/controllers/Tv_exibir.php',
    ];
    foreach ($controllers as $rel) {
        $src = (string)@file_get_contents($modRoot . '/' . $rel);
        ok($src !== '' && str_contains($src, 'pm_painel_helper.php')
            && !str_contains($src, 'curl_init'),
            'controller delega ao helper: ' . basename($rel));
    }
} else {
    echo "  AVISO repo de módulos não encontrado; delegação não conferida\n";
}

// ---- app_key: v1 -> v2, anel e rotação ----
$chaveAntiga = bin2hex(random_bytes(32));
// Formato v1 (base64 puro) cifrado "à mão" como o código antigo
$iv = random_bytes(12); $tag = '';
$cipher = openssl_encrypt('segredo-da-base', 'aes-256-gcm',
    hash('sha256', $chaveAntiga, true), OPENSSL_RAW_DATA, $iv, $tag);
$v1 = base64_encode($iv . $tag . $cipher);
$chaveNova = bin2hex(random_bytes(32));
$cfgApp = ['app_key' => $chaveNova,
    'app_keys' => [appKeyKid($chaveNova) => $chaveNova, appKeyKid($chaveAntiga) => $chaveAntiga]];
ok(decryptTokenCfg($v1, $cfgApp) === 'segredo-da-base',
    'decrypt aceita v1 legado com chave do anel');
$v2 = encryptTokenCfg('segredo-da-base', $cfgApp);
ok(str_starts_with($v2, 'v2.' . appKeyKid($chaveNova) . '.'),
    'encrypt grava v2 com kid atual');
ok(decryptTokenCfg($v2, $cfgApp) === 'segredo-da-base', 'decrypt v2 confere');
ok(decryptToken($v2, $chaveAntiga) === '',
    'v2 não decifra com chave errada (AAD/kid)');
ok(decryptToken($v1, $chaveAntiga) === 'segredo-da-base',
    'decryptToken(string) segue lendo v1');

// Rotação/recifra das credenciais da base (idempotente)
$st = $db->prepare('UPDATE ext_installations SET api_token_enc = ?, mapos_login_pass_enc = ? WHERE id = 1');
$st->bind_param('ss', $v1, $v1);
$st->execute(); $st->close();
$res = appKeyRotateCredentials($db, $cfgApp);
ok($res['recifradas'] === 2, 'rotação recifra as 2 credenciais p/ v2');
$row = $db->query('SELECT api_token_enc FROM ext_installations WHERE id = 1')->fetch_assoc();
ok(str_starts_with((string)$row['api_token_enc'], 'v2.')
    && decryptTokenCfg((string)$row['api_token_enc'], $cfgApp) === 'segredo-da-base',
    'credencial recifrada decifra igual (sem perda)');
$res2 = appKeyRotateCredentials($db, $cfgApp);
ok($res2['recifradas'] === 0, 'rotação é idempotente (2ª vez não mexe)');

// Token mobile verifica com qualquer kid do anel
$tok = signMobileTokenCfg(['id' => 3, 'email' => 'a@b.c', 'role' => 'admin'],
    ['app_key' => $chaveAntiga]);
$payload = verifyMobileTokenCfg($tok, $cfgApp);
ok(($payload['uid'] ?? 0) === 3, 'token mobile de kid antigo verifica no anel');
// Formato antigo do token (payload.sig) também
$payloadOld = rtrim(strtr(base64_encode(json_encode(['uid' => 9, 'exp' => time() + 60])), '+/', '-_'), '=');
$tokOld = $payloadOld . '.' . hash_hmac('sha256', $payloadOld, $chaveAntiga);
ok((verifyMobileTokenCfg($tokOld, $cfgApp)['uid'] ?? 0) === 9,
    'token mobile formato antigo verifica no anel');

// Fallback previsível morto: normalize gera forte (sem config.php no
// caminho de teste, vale p/ a requisição) e nunca o derivado do caminho
$cfgNorm = normalizePainelConfig(['db_driver' => 'sqlite']);
ok($cfgNorm['app_key'] !== appKeyFallbackPrevisivel()
    && strlen((string)$cfgNorm['app_key']) >= 64,
    'sem app_key: gera forte, nunca o fallback previsível');
$cfgNorm2 = normalizePainelConfig(['db_driver' => 'sqlite',
    'app_key' => appKeyFallbackPrevisivel()]);
ok($cfgNorm2['app_key'] !== appKeyFallbackPrevisivel()
    && in_array(appKeyFallbackPrevisivel(), array_values((array)$cfgNorm2['app_keys']), true),
    'app_key previsível gravada vira legada do anel + forte nova');

// ---- SSL padrão ligado ----
$opts = pmCurlTlsOpts(false);
ok($opts[CURLOPT_SSL_VERIFYPEER] === true && $opts[CURLOPT_SSL_VERIFYHOST] === 2,
    'TLS padrão: VERIFYPEER=true + VERIFYHOST=2');
$opts = pmCurlTlsOpts(true);
ok($opts[CURLOPT_SSL_VERIFYPEER] === false && $opts[CURLOPT_SSL_VERIFYHOST] === 0,
    'TLS inseguro só na exceção da instalação');
ok(pmErroCertificado(60, 'SSL certificate problem') !== '',
    'erro de certificado é nomeado');
$libSrc = '';
foreach (glob($root . '/lib/*.php') ?: [] as $f) $libSrc .= (string)file_get_contents($f);
ok(!str_contains($libSrc, 'CURLOPT_SSL_VERIFYPEER => false'),
    'nenhum VERIFYPEER=false no Core (lib/)');
$apiSrc = (string)file_get_contents($root . '/api/modulos.php');
ok(!str_contains($apiSrc, "Access-Control-Allow-Origin: *"),
    'CORS da API de módulos sem *');

// ---- Deny do cache + helper no deploy (pasta falsa da base) ----
$baseFake = $tmp . '/base';
mkdir($baseFake . '/application/cache', 0750, true);
mkdir($baseFake . '/application/helpers', 0750, true);
file_put_contents($baseFake . '/application/cache/.htaccess', "deny da base\n");
$res = installPmPainelHelper(['mapos_root_path' => $baseFake]);
ok(is_file($baseFake . '/application/helpers/pm_painel_helper.php'),
    'deploy instala pm_painel_helper.php na base');
ok(file_get_contents($baseFake . '/application/cache/.htaccess') === "deny da base\n",
    'deny existente da base não é sobrescrito');
ok(is_file($baseFake . '/application/cache/index.html'),
    'deny index.html criado no cache das chaves');

echo $falhas ? "\nFALHAS: " . count($falhas) . "\n" : "\nTudo certo.\n";
exit($falhas ? 1 : 0);
