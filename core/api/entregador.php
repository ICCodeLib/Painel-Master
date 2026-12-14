<?php
/**
 * PAINEL Master — API pública do APK do entregador (1.8.5m).
 * O app chama index.php?api=entregador&route=<rota>&base=<installation_id>
 * (contrato: docs/APP-ENTREGADOR.md). Sem chave de módulo: a
 * autenticação é o token do entregador (Authorization: Bearer),
 * conferido dentro de moduleApiEntregas (rotas entregas/app/*).
 * Aqui só valida a base/módulo ativo e despacha internamente com o
 * ctx da instalação. Erro sempre curto, em pt-BR, JSON.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib.php';

header('Cache-Control: no-store');
header('X-API-Version: ' . PAINEL_MASTER_VERSION);

function entregadorJson(array $dados, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function entregadorErro(string $mensagem, int $status, array $extra = []): void
{
    entregadorJson(array_merge(
        ['ok' => false, 'erro' => $mensagem], $extra), $status);
}

$route = trim((string)($_GET['route'] ?? ''), '/');

// Download do APK: público. Sem base, sai genérico (instalar antes
// de configurar); com ?base=<id> (link da tela de Entregadores),
// sai já identificado com a loja: par no APK Signing Block com
// {painel_url, base_id, empresa_nome, desenvolvedor} — só
// identificação pública, nenhum segredo, assinatura v2 intacta.
// O APK mora no pacote do módulo Entregas instalado no catálogo
// (storage/modules/mapos-entregas.zip), como os .exe nos módulos
// deles — o Painel só serve o arquivo do módulo, não guarda cópia.
if ($route === 'baixar_apk') {
    $zipPath = dirname(__DIR__) . '/storage/modules/mapos-entregas.zip';
    $zip = is_file($zipPath) ? new ZipArchive() : null;
    if (!$zip || $zip->open($zipPath) !== true) {
        entregadorErro('Instale o módulo Entregas no Painel para baixar o app.', 404);
    }
    $conteudo = $zip->getFromName('files/assets/instalador/Painel-Entregador.apk');
    // Versão que manda é a do manifesto do módulo no pacote
    // (APK = mesma numeração); metadado do build só confirma.
    $metaApk = json_decode((string)$zip->getFromName(
        'files/assets/instalador/Painel-Entregador.json'), true);
    $manifestoApk = json_decode((string)$zip->getFromName(
        'mapos-module.json'), true);
    $zip->close();
    $infoApk = entregasApkAtualizacaoMontar(
        is_array($metaApk) ? $metaApk : null,
        is_array($manifestoApk) ? (string)($manifestoApk['version'] ?? '') : '');
    if ($conteudo === false || $conteudo === '') {
        entregadorErro('Atualize o módulo Entregas para baixar o app.', 404);
    }
    $personalizado = false;
    $baseApk = (int)($_GET['base'] ?? 0);
    if ($baseApk > 0) {
        $cfgApk = loadConfig();
        $dbApk = $cfgApk ? connectDb($cfgApk) : null;
        if (!$dbApk) {
            entregadorErro('Painel sem acesso ao banco agora. Tente de novo.', 503);
        }
        ensurePainelSchema($dbApk);
        $st = $dbApk->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
        $st->bind_param('i', $baseApk);
        $st->execute();
        $instApk = $st->get_result()->fetch_assoc();
        $st->close();
        if (!$instApk) {
            entregadorErro('Base não encontrada. Confira o link de download.', 404);
        }
        $painelUrl = trim((string)getSetting($dbApk, 'public_base_url', ''));
        if ($painelUrl === '' && !empty($_SERVER['HTTP_HOST'])) {
            $painelUrl = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
                    ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST']
                . rtrim(dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/');
        }
        $painelUrl = rtrim((string)preg_replace('/[?#].*$/', '', $painelUrl), '/');
        while (preg_match('#/index\.php$#i', $painelUrl)) {
            $painelUrl = rtrim((string)preg_replace('#/index\.php$#i', '', $painelUrl), '/');
        }
        $empresaNome = '';
        try {
            $configApk = entregasConfig($dbApk, $instApk,
                ['module_slug' => 'mapos-entregas']);
            $empresaNome = trim((string)($configApk['app_marca_nome'] ?? ''));
        } catch (Throwable $e) { /* marca é acessório */ }
        if ($empresaNome === '') $empresaNome = trim((string)($instApk['name'] ?? ''));
        $novo = entregasApkPersonalizar($conteudo, [
            'painel_url' => $painelUrl, 'base_id' => $baseApk,
            'empresa_nome' => $empresaNome,
            'desenvolvedor' => ENTREGAS_DESENVOLVEDOR]);
        if ($novo !== null) {
            $conteudo = $novo;
            $personalizado = true;
        }
    }
    header('Content-Type: application/vnd.android.package-archive');
    header('Content-Disposition: attachment; filename="Painel-Entregador.apk"');
    header('Content-Length: ' . strlen($conteudo));
    header('X-SHA256: ' . hash('sha256', $conteudo));
    header('X-Apk-Personalizado: ' . ($personalizado ? '1' : '0'));
    header('X-Apk-Version: ' . $infoApk['apk_versao']);
    header('X-Apk-Version-Code: ' . $infoApk['apk_version_code']);
    echo $conteudo;
    exit;
}

// Rota do app -> rota interna entregas/app/* (reaproveita o backend).
$rotas = [
    'config' => ['GET'], 'cadastro' => ['POST'],
    'documentos' => ['GET', 'POST'], 'login' => ['POST'],
    'logout' => ['POST'], 'recuperar' => ['POST'],
    'status' => ['POST'], 'fila' => ['GET'], 'oferta' => ['GET'],
    'clima' => ['GET'],
    'recusar' => ['POST'], 'aceitar' => ['POST'], 'iniciar' => ['POST'],
    'evento' => ['POST'], 'concluir' => ['POST'],
    'valores' => ['GET'], 'ganhos' => ['GET'], 'historico' => ['GET'],
    'mensagens' => ['GET', 'POST'], 'ocorrencia' => ['POST'],
    'posicao' => ['POST'], 'perfil' => ['GET', 'POST'],
    'pix' => ['POST'], 'excluir_conta' => ['POST'],
    'rota_sugerida' => ['GET', 'POST'], 'rota_aceitar' => ['POST'],
    'troco_confirmar' => ['POST'], 'criar' => ['POST'],
    'alertas' => ['GET'], 'avisos' => ['GET'],
    'alerta_responder' => ['POST'],
    'vale' => ['GET', 'POST'], 'vale_aceitar' => ['POST'],
    'vale_recusar' => ['POST'],
];
if (!isset($rotas[$route])) {
    entregadorErro('Rota não conhecida. Atualize o app.', 404);
}
$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
if (!in_array($method, $rotas[$route], true)) {
    entregadorErro('Use ' . implode(' ou ', $rotas[$route]) . ' nesta rota.', 405);
}

$baseId = (int)($_GET['base'] ?? $_POST['base'] ?? 0);
if ($baseId <= 0) {
    entregadorErro('Informe a base (empresa) no app.', 422);
}

$cfg = loadConfig();
if (!$cfg) {
    entregadorErro('Painel ainda não instalado.', 503);
}
$db = connectDb($cfg);
if (!$db) {
    entregadorErro('Painel sem acesso ao banco agora. Tente de novo.', 500);
}
ensurePainelSchema($db);

$st = $db->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
$st->bind_param('i', $baseId);
$st->execute();
$inst = $st->get_result()->fetch_assoc();
$st->close();
if (!$inst) {
    entregadorErro('Base não encontrada. Confira o código da empresa no app.', 404);
}

// Entregas precisa estar ativo na base (mesmo gate da API de módulos).
$st = $db->prepare("SELECT d.id FROM ext_module_deployments d
    JOIN ext_modules m ON m.id = d.module_id
    WHERE d.installation_id = ? AND d.status = 'active'
      AND m.slug IN ('mapos-entregas','mapos-entregas-delivery','mapos-delivery')
    LIMIT 1");
$st->bind_param('i', $baseId);
$st->execute();
$deployment = $st->get_result()->fetch_assoc();
$st->close();
if (!$deployment) {
    entregadorErro('Entregas não está ativo nesta base. Fale com a central.', 403);
}

// Inadimplência SaaS bloqueia como na API de módulos (config segue
// p/ o app mostrar a marca e a versão mínima).
if ($route !== 'config') {
    $estadoInad = inadimplenciaEstado($db, $baseId, 'mapos-entregas');
    if (!empty($estadoInad['bloqueado'])) {
        $payloadBloqueio = inadimplenciaPayload($estadoInad);
        entregadorErro((string)$payloadBloqueio['message'], 402,
            ['code' => 'BLOQUEIO_INADIMPLENCIA']);
    }
}

$rawBody = (string)file_get_contents('php://input');
$body = $rawBody !== '' ? json_decode($rawBody, true) : null;
if (!is_array($body)) {
    $body = $_POST;
}
$query = $_GET;
unset($query['api'], $query['route'], $query['base'],
    $body['base'], $body['usuario_id'], $body['usuario_nome'],
    $body['usuario_admin'], $query['usuario_id'], $query['usuario_nome'],
    $query['usuario_admin']);

// Token do entregador: Bearer (preferido) ou campo token (legado).
$auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '');
$token = stripos($auth, 'Bearer ') === 0 ? trim(substr($auth, 7)) : '';
if ($token !== '') {
    $body['token'] = $token;
    $query['token'] = $token;
}

$ctx = [
    'installation_id' => $baseId,
    'installation_name' => (string)($inst['name'] ?? ''),
    'module_slug' => 'mapos-entregas',
    'deployment_id' => (int)$deployment['id'],
];
$handled = moduleApiEntregas($db, $cfg, $ctx, 'entregas/app/' . $route,
    $method, $body, $query);
if ($handled === null) {
    entregadorErro('Rota não conhecida. Atualize o app.', 404);
}
[$status, $payload] = $handled;
if ($status >= 400) {
    $mensagem = (string)($payload['message'] ?? 'Não foi possível concluir. Tente de novo.');
    unset($payload['message']);
    entregadorErro($mensagem, $status, $payload);
}
entregadorJson(array_merge(['ok' => true], $payload), $status);
