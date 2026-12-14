<?php
/**
 * PAINEL Master — API do app Windows de atualização (1.7.3m).
 * O app chama index.php?api=atualizador&route=config|baixar|atualizar_painel
 * com Authorization: Bearer <token do local>. Token criado pelo admin
 * em Administração; aqui só o hash é conferido. Erro sempre curto.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib.php';

header('Cache-Control: no-store');
header('X-API-Version: ' . PAINEL_MASTER_VERSION);

function atualizadorJson(array $dados, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$cfg = loadConfig();
if (!$cfg) {
    atualizadorJson(['ok' => false, 'erro' => 'Painel ainda não instalado.'], 503);
}
$db = connectDb($cfg);
if (!$db) {
    atualizadorJson(['ok' => false, 'erro' => 'Painel sem acesso ao banco agora. Tente de novo.'], 500);
}

$auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '');
$token = stripos($auth, 'Bearer ') === 0 ? trim(substr($auth, 7)) : trim((string)($_GET['token'] ?? ''));
$versaoApp = substr(trim((string)($_SERVER['HTTP_X_APP_VERSION'] ?? '')), 0, 40);
$local = atualizadorAutenticar($db, $token, $versaoApp);
if (!$local) {
    atualizadorJson(['ok' => false, 'erro' => 'Token não reconhecido. Confira o token nas configurações do app ou peça um novo no Painel.'], 401);
}

$route = (string)($_GET['route'] ?? 'config');

if ($route === 'config' || $route === 'verificar') {
    atualizadorJson(atualizadorConfig($db, $local));
}

if ($route === 'baixar') {
    $pacote = atualizadorBaixarPacote((string)($_GET['id'] ?? ''));
    if (!$pacote) {
        atualizadorJson(['ok' => false, 'erro' => 'Pacote não encontrado. Toque em Verificar e tente de novo.'], 404);
    }
    [$arquivo, $bin] = $pacote;
    recordAudit($db, 'INFO', 'atualizador', 'atualizador.baixar',
        'App do local "' . (string)$local['nome'] . '" baixou ' . $arquivo, ['name' => 'Atualizador', 'email' => '', 'role' => 'app']);
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $arquivo . '"');
    header('Content-Length: ' . strlen($bin));
    header('X-SHA256: ' . hash('sha256', $bin));
    echo $bin;
    exit;
}

if ($route === 'atualizar_painel') {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        atualizadorJson(['ok' => false, 'erro' => 'Use o botão Atualizar do app.'], 405);
    }
    $repo = trim(getSetting($db, 'github_update_repo', ''));
    if ($repo === '') {
        atualizadorJson(['ok' => false, 'erro' => 'Atualização pelo GitHub não está configurada no Painel. Configure em Sistema ou importe por ZIP.']);
    }
    $res = githubUpdateApply($db, $cfg, $repo, ['name' => 'Atualizador (' . (string)$local['nome'] . ')', 'email' => '', 'role' => 'admin']);
    recordAudit($db, !empty($res['ok']) ? 'SUCCESS' : 'WARN', 'atualizador', 'atualizador.painel',
        'App do local "' . (string)$local['nome'] . '" pediu atualização do Painel: ' . (string)($res['resumo'] ?? ''),
        ['name' => 'Atualizador', 'email' => '', 'role' => 'app']);
    atualizadorJson([
        'ok' => !empty($res['ok']),
        'resumo' => (string)($res['resumo'] ?? ''),
        'itens' => array_values((array)($res['itens'] ?? [])),
        'painel' => ['versao' => PAINEL_MASTER_VERSION],
    ]);
}

atualizadorJson(['ok' => false, 'erro' => 'Rota não conhecida. Atualize o app.'], 404);
