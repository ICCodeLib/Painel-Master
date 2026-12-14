<?php
/**
 * PAINEL Master — receptor público da telemetria anônima (1.6.24m)
 *
 * POST index.php?api=telemetria&route=ping
 * JSON: {install_id, panel_version, modules:[{slug,version}],
 *        server_os, server_kind, php_version, sent_at}
 *
 * Só grava se o módulo privado `mapos-uso-painel-privado` estiver
 * instalado/ativo nesta instalação do Painel; sem ele, 403 e nada é
 * gravado. Nunca grava IP nem user-agent. Contrato completo e
 * explicação pública da coleta: docs/TELEMETRIA.md.
 *
 * Licença: MIT
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once dirname(__DIR__) . '/lib.php';

$route = trim((string)($_GET['route'] ?? ''), '/');
if ($route !== 'ping') {
    http_response_code(404);
    echo json_encode(['ok' => false, 'code' => 'NOT_FOUND',
        'message' => 'Rota de telemetria não encontrada.']);
    exit;
}

$cfg = loadConfig();
if (!$cfg) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'code' => 'NOT_INSTALLED',
        'message' => 'Painel Master ainda não instalado.']);
    exit;
}
$db = connectDb($cfg);
if (!$db) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'code' => 'DB_ERROR',
        'message' => 'Falha ao conectar no banco do Painel.']);
    exit;
}
ensurePainelSchema($db);

$rawBody = (string)file_get_contents('php://input');
[$status, $payload] = telemetryHandlePing(
    $db,
    (string)($_SERVER['REQUEST_METHOD'] ?? 'GET'),
    $rawBody,
    (string)($_SERVER['CONTENT_TYPE'] ?? '')
);
http_response_code($status);
echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
