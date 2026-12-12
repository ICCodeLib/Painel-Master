<?php
/**
 * PAINEL Master — endpoint DDNS (expansão do Painel).
 * TP-Link ER605 (Custom DDNS): monte a URL com [USERNAME] = domínio,
 * [PASSWORD] = chave do lugar, [DOMAIN] = domínio, [IP] = IP.
 *   https://seu-painel/index.php?api=ddns&username=[USERNAME]&password=[PASSWORD]&domain=[DOMAIN]&ip=[IP]
 * (index.php roteia api=ddns p/ cá: hospedagem pode não servir /api/;
 * chamar api/ddns.php direto segue valendo onde a pasta é servida.)
 * Genérico: ?api=ddns&host=loja.exemplo.com.br&key=CHAVE&ip=1.2.3.4 (ip opcional).
 * Resposta curta: good/nochg/badauth/nohost. Chave nunca vai p/ log.
 * Consulta do arquivo do subdomínio (só IP/status do lugar, chave de
 * leitura própria): ?api=ddns&consultar=1&dominio=loja.exemplo.com.br&leitura=CHAVE
 * responde JSON {ok, ip, porta, caminho, esquema} ou {ok:false, erro}.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib.php';

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
header('X-API-Version: ' . PAINEL_MASTER_VERSION);

$cfg = loadConfig();
if (!$cfg) {
    http_response_code(503);
    echo 'notinstalled';
    exit;
}
$db = connectDb($cfg);
if (!$db) {
    http_response_code(500);
    echo 'dberror';
    exit;
}
$params = array_merge($_GET, $_POST);
if (!empty($params['consultar'])) {
    [$status, $dados] = ddnsConsulta($db,
        (string)($params['dominio'] ?? $params['domain'] ?? $params['host'] ?? ''),
        (string)($params['leitura'] ?? ''));
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
// Basic Auth também serve (alguns roteadores mandam assim).
if (empty($params['password']) && !empty($_SERVER['PHP_AUTH_PW'])) {
    $params['password'] = (string)$_SERVER['PHP_AUTH_PW'];
    if (empty($params['username']) && !empty($_SERVER['PHP_AUTH_USER'])) {
        $params['username'] = (string)$_SERVER['PHP_AUTH_USER'];
    }
}
[$status, $texto] = ddnsAtualizar($db, $params, (string)($_SERVER['REMOTE_ADDR'] ?? ''));
http_response_code($status);
echo $texto;
