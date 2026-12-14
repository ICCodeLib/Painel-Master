<?php
/**
 * PAINEL Master — Mobile App REST API v1 (PHP 8.2 ou superior + SQLite/MySQLi)
 * Licença: MIT
 *
 * Versão (1.7.0m): `apiVersion` e `X-API-Version` são a versão do
 * PRODUTO (PAINEL_MASTER_VERSION, fonte única em version.txt), igual à
 * API de módulos — não existe número de contrato separado aqui. O
 * contrato é a rota `v1`; a API de conexão tem contrato próprio
 * (`conexao-1`, api/conexao.php) e não muda com a geração do Core.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-API-Key');
header('X-API-Version: ' . PAINEL_MASTER_VERSION);

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function apiJson(bool $ok, array $payload, int $status = 200): void {
    http_response_code($status);
    echo json_encode([
        'ok' => $ok,
        'apiVersion' => PAINEL_MASTER_VERSION,
        'timestamp' => gmdate('c'),
        $ok ? 'data' : 'error' => $payload,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$cfg = loadConfig();
$route = trim((string)($_GET['route'] ?? 'health'), '/');

// API de conexão (chave escopada, somente leitura): api/v1.php?route=conexao/status
// Contrato: docs/API-CONEXAO.md. As rotas mobile abaixo seguem intactas.
if ($route === 'conexao' || str_starts_with($route, 'conexao/')) {
    require __DIR__ . '/conexao.php';
    exit;
}

if ($route === '' || $route === 'health') {
    apiJson(true, [
        'service' => 'PAINEL Master PHP Mobile API v1',
        'installed' => $cfg !== null,
        'paymentGateways' => ['infinitepay', 'cielo', 'stone', 'pagseguro'],
    ]);
}

if (!$cfg) {
    apiJson(false, ['code' => 'NOT_INSTALLED', 'message' => 'Execute o instalador gráfico do PAINEL Master antes de consumir a API.'], 503);
}

$db = connectDb($cfg);
if (!$db) {
    apiJson(false, ['code' => 'DB_ERROR', 'message' => 'Falha ao conectar no banco de dados.'], 500);
}

function verifyMobileBearer(LocalDbAdapter $db, array $cfg): array {
    $auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    if (!str_starts_with($auth, 'Bearer ')) {
        apiJson(false, ['code' => 'UNAUTHORIZED', 'message' => 'Informe Authorization: Bearer <token>.'], 401);
    }
    $data = verifyMobileTokenCfg(trim(substr($auth, 7)), $cfg);
    if (!is_array($data)) {
        apiJson(false, ['code' => 'INVALID_TOKEN', 'message' => 'Token inválido.'], 401);
    }
    if ((int)($data['exp'] ?? 0) < time()) {
        apiJson(false, ['code' => 'EXPIRED_TOKEN', 'message' => 'Sessão expirada.'], 401);
    }
    $uid = (int)($data['uid'] ?? 0);
    $st = $db->prepare('SELECT id, name, email, role, theme_preference FROM ext_users WHERE id = ? AND active = 1 LIMIT 1');
    $st->bind_param('i', $uid);
    $st->execute();
    $u = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$u) {
        apiJson(false, ['code' => 'USER_INACTIVE', 'message' => 'Usuário inativo.'], 401);
    }
    return $u;
}

if ($route === 'auth/login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode((string)file_get_contents('php://input'), true) ?: [];
    $email = strtolower(trim((string)($body['email'] ?? '')));
    $pass = (string)($body['password'] ?? '');
    $st = $db->prepare('SELECT * FROM ext_users WHERE email = ? AND active = 1 LIMIT 1');
    $st->bind_param('s', $email);
    $st->execute();
    $user = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$user || !password_verify($pass, (string)$user['password_hash'])) {
        apiJson(false, ['code' => 'INVALID_CREDENTIALS', 'message' => 'Credenciais inválidas.'], 401);
    }
    apiJson(true, [
        'accessToken' => signMobileTokenCfg($user, $cfg),
        'tokenType' => 'Bearer',
        'expiresInSeconds' => 43200,
        'user' => [
            'id' => (int)$user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'role' => $user['role'],
            'themePreference' => $user['theme_preference'] ?? 'system',
        ],
    ]);
}

$authUser = verifyMobileBearer($db, $cfg);

if ($route === 'dashboard') {
    $instCount = (int)($db->query('SELECT COUNT(*) c FROM ext_installations')->fetch_assoc()['c'] ?? 0);
    $modCount = (int)($db->query('SELECT COUNT(*) c FROM ext_modules')->fetch_assoc()['c'] ?? 0);
    $depCount = (int)($db->query('SELECT COUNT(*) c FROM ext_module_deployments')->fetch_assoc()['c'] ?? 0);
    $mrrRow = $db->query("SELECT COALESCE(SUM(monthly_price_cents),0) mrr FROM ext_subscriptions WHERE status <> 'suspenso'")->fetch_assoc();
    apiJson(true, [
        'user' => $authUser,
        'kpis' => [
            'installationsCount' => $instCount,
            'modulesCount' => $modCount,
            'deploymentsCount' => $depCount,
            'mrrCents' => (int)($mrrRow['mrr'] ?? 0),
        ],
    ]);
}

if ($route === 'installations') {
    $rows = $db->query('SELECT id, name, url, mapos_version, environment, status, mapos_root_path, last_test_status FROM ext_installations ORDER BY id DESC')->fetch_all(MYSQLI_ASSOC);
    apiJson(true, ['installations' => $rows]);
}

if ($route === 'modules') {
    $rows = $db->query('SELECT id, slug, name, description, category, version, status, license FROM ext_modules ORDER BY id DESC')->fetch_all(MYSQLI_ASSOC);
    apiJson(true, ['modules' => $rows]);
}

apiJson(false, ['code' => 'NOT_FOUND', 'message' => 'Rota não encontrada na API Mobile v1.'], 404);
