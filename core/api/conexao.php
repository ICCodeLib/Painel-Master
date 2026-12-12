<?php
/**
 * PAINEL Master — API de conexão (somente leitura, chave escopada).
 * Licença: MIT · Autor/Criador: Edgar Meireles
 *
 * Entradas equivalentes:
 *   index.php?api=conexao&route=status   (hospedagem que não serve /api/)
 *   api/conexao.php?route=status
 *   api/v1.php?route=conexao/status
 * Autenticação: X-API-Key: pmc_... ou Authorization: Bearer pmc_...
 * Ponte da tela de expansão: sessão do Painel (admin) + X-PM-Expansion.
 * Contrato completo: docs/API-CONEXAO.md
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-API-Key, X-PM-Expansion');
header('X-API-Version: conexao-1');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once dirname(__DIR__) . '/lib.php';

function conexaoJson(int $status, array $payload): void {
    http_response_code($status);
    echo json_encode($payload + ['apiVersion' => 'conexao-1', 'timestamp' => gmdate('c')],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$cfg = loadConfig();
if (!$cfg) {
    [$st, $payload] = connectionApiError('NOT_FOUND', 'Painel ainda não instalado.', 503);
    conexaoJson($st, $payload);
}
$db = connectDb($cfg);
if (!$db) {
    [$st, $payload] = connectionApiError('DATABASE_UNAVAILABLE', 'Falha ao conectar no banco do Painel.', 500);
    conexaoJson($st, $payload);
}
ensurePainelSchema($db);

$route = trim((string)($_GET['route'] ?? 'health'), '/');
if (str_starts_with($route, 'conexao/')) $route = substr($route, 8);
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');

// Chave pura: X-API-Key ou Bearer pmc_...
$plainKey = trim((string)($_SERVER['HTTP_X_API_KEY'] ?? ''));
$authHeader = trim((string)($_SERVER['HTTP_AUTHORIZATION'] ?? ''));
if ($plainKey === '' && str_starts_with($authHeader, 'Bearer ')) {
    $candidate = trim(substr($authHeader, 7));
    if (str_starts_with($candidate, 'pmc_')) $plainKey = $candidate;
}

$auth = null;
$keyRow = null;
if ($plainKey !== '') {
    [$keyRow, $authError] = connectionApiAuthenticate($db, $plainKey);
    if ($authError !== null) {
        $msg = $authError === 'KEY_EXPIRED' ? 'Chave da API de conexão expirada.' : 'Chave inválida ou revogada.';
        [$st, $payload] = connectionApiError($authError, $msg, 401);
        conexaoJson($st, $payload);
    }
    if (!connectionApiRateLimitOk($db, (int)$keyRow['id'])) {
        connectionApiLogUsage($db, (int)$keyRow['id'], $route, $method, 429, $ip);
        [$st, $payload] = connectionApiError('RATE_LIMITED', 'Limite de 120 requisições/minuto da chave atingido.', 429);
        conexaoJson($st, $payload);
    }
    $auth = ['type' => 'key', 'label' => (string)$keyRow['label'], 'scopes' => (array)$keyRow['scopes']];
} elseif (!empty($_SERVER['HTTP_X_PM_EXPANSION'])) {
    // Ponte da tela de expansão: sessão do Painel + escopos do manifesto.
    startSecureSession();
    $sessionUser = $_SESSION['user'] ?? null;
    $slug = preg_replace('/[^a-z0-9-]/', '-', strtolower((string)$_SERVER['HTTP_X_PM_EXPANSION']));
    if (is_array($sessionUser) && isAdminRole((string)($sessionUser['role'] ?? ''))) {
        ensurePainelExpansionSchema($db);
        $exp = frenteCDbOne($db,
            "SELECT e.scopes_json FROM ext_painel_expansions e WHERE e.slug = ? AND e.status = 'active' LIMIT 1",
            's', [$slug]);
        if ($exp) {
            $auth = ['type' => 'expansion', 'slug' => $slug,
                'scopes' => json_decode((string)$exp['scopes_json'], true) ?: []];
        }
    }
}

$body = [];
if ($method === 'POST') {
    $decoded = json_decode((string)file_get_contents('php://input'), true);
    $body = is_array($decoded) ? $decoded : $_POST;
}
[$status, $payload] = connectionApiHandle($db, $route, $method, $_GET, $auth, $body);
if ($keyRow) {
    connectionApiLogUsage($db, (int)$keyRow['id'], $route, $method, $status, $ip);
}
conexaoJson($status, $payload);
