<?php
/**
 * PAINEL Master — API pública do Site (sem login)
 * P/ o site hospedado em outro domínio/servidor consumir a config
 * publicada e enviar orçamento, sem expor dado interno nem chave
 * de módulo. Também pelo index.php?api=site (hospedagem que não
 * serve /api/). Contrato: docs/SITE-BACKEND.md.
 *   GET  ?route=dados&slug=loja        (ou &chave=pm-site-...)
 *   GET  ?route=midia&arquivo=site-7-<hash>.jpg  (imagem importada)
 *   GET  ?route=padrao&tipo=mecanico&img=hero|sobre|galeria-N|destaque-N
 *        (imagem padrão do tipo, uma por seção)
 *   POST ?route=orcamento  {slug|chave, nome, telefone, servico,
 *                           mensagem, website(honeypot),
 *                           anexo{nome,base64}|anexos[] (opcional)}
 *                           ou multipart com anexo[] (arquivo)
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Painel-Master-Version: ' . PAINEL_MASTER_VERSION);
// Público de propósito: site em outro domínio consome daqui.
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function siteApiJson(bool $ok, array $payload, int $status = 200): void {
    http_response_code($status);
    echo json_encode([
        'ok' => $ok,
        'apiVersion' => PAINEL_MASTER_VERSION,
        'timestamp' => gmdate('c'),
        $ok ? 'data' : 'error' => $payload,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$route = trim((string)($_GET['route'] ?? 'dados'), '/');

// Imagem padrão do tipo de empresa (embutida no Core, pública,
// sem banco): hero/galeria quando a empresa não pôs foto própria.
if ($route === 'padrao') {
    $padrao = siteImagemPadraoParaServir((string)($_GET['tipo'] ?? ''),
        (string)($_GET['img'] ?? 'hero'));
    if ($padrao === null) {
        siteApiJson(false, ['code' => 'NOT_FOUND',
            'message' => 'Imagem padrão não encontrada.'], 404);
    }
    header('Content-Type: ' . $padrao['mime']);
    header('Content-Length: ' . filesize($padrao['caminho']));
    header('Cache-Control: public, max-age=31536000, immutable');
    header('X-Content-Type-Options: nosniff');
    readfile($padrao['caminho']);
    exit;
}

$cfg = loadConfig();
if (!$cfg) {
    siteApiJson(false, ['code' => 'NOT_INSTALLED',
        'message' => 'Painel Master ainda não instalado.'], 503);
}
$db = connectDb($cfg);
if (!$db) {
    siteApiJson(false, ['code' => 'DB_ERROR',
        'message' => 'Falha ao conectar no banco do Painel.'], 500);
}
ensureSiteSchema($db);

$rawBody = (string)file_get_contents('php://input');
$body = $rawBody !== '' ? (json_decode($rawBody, true) ?: []) : [];
if (!is_array($body)) $body = [];
if (!$body && $_POST) $body = $_POST;

// Imagem importada da biblioteca do Site (arquivo conhecido no
// banco; nome com hash do conteúdo, cache longo).
if ($route === 'midia') {
    $midia = siteMidiaParaServir($db, (string)($_GET['arquivo'] ?? ''));
    if ($midia === null) {
        siteApiJson(false, ['code' => 'NOT_FOUND',
            'message' => 'Imagem não encontrada.'], 404);
    }
    $mime = (string)($midia['mime'] ?? '');
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
        $mime = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
            'gif' => 'image/gif', 'webp' => 'image/webp']
            [strtolower(pathinfo((string)$midia['arquivo'], PATHINFO_EXTENSION))]
            ?? 'application/octet-stream';
    }
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($midia['caminho']));
    header('Cache-Control: public, max-age=31536000, immutable');
    header('X-Content-Type-Options: nosniff');
    readfile($midia['caminho']);
    exit;
}


// Pagamento do carrinho: site autenticado pelo token do vínculo
// (X-Painel-Token). O Painel cria a cobrança no gateway configurado
// na base vinculada; cartão só no checkout hospedado, nada de cartão
// passa/grava aqui. Contrato: docs/PAGAMENTOS-SITE.md.
if ($route === 'pagamento_criar' || $route === 'pagamento_status') {
    header('Cache-Control: no-store');
    $tokenSite = trim((string)($_SERVER['HTTP_X_PAINEL_TOKEN'] ?? ''));
    if ($tokenSite === '') {
        $auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '');
        if (str_starts_with($auth, 'Bearer ')) $tokenSite = trim(substr($auth, 7));
    }
    $siteInst = siteBasePorToken($db, $cfg, $tokenSite);
    if (!$siteInst) {
        siteApiJson(false, ['code' => 'TOKEN_INVALIDO',
            'message' => 'Token do site não confere.'], 401);
    }
    $maposId = (int)($siteInst['linked_installation_id'] ?? 0);
    if ($maposId <= 0) {
        siteApiJson(false, ['code' => 'SEM_VINCULO',
            'message' => 'Site sem base vinculada no Painel.'], 409);
    }
    if ($route === 'pagamento_status') {
        $chave = trim((string)($_GET['chave_idempotencia']
            ?? $body['chave_idempotencia'] ?? ''));
        $pag = $chave !== '' ? pagamentosObterPagamento($db, $maposId, $chave) : null;
        if (!$pag) {
            siteApiJson(false, ['code' => 'NAO_ENCONTRADO',
                'message' => 'Pagamento não encontrado.'], 404);
        }
        // Confirma no provedor (reserva do webhook) e, se pago,
        // garante pedido/lançamento/status no site sem duplicar.
        $consulta = pagamentosConsultar($db, $cfg, $maposId, (int)$pag['id']);
        if (!empty($consulta['pagamento'])) $pag = $consulta['pagamento'];
        if (($pag['status'] ?? '') === 'pago') {
            siteBasePagamentoConfirmado($db, $cfg, $pag);
        }
        siteApiJson(true, ['pagamento' => $pag]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        siteApiJson(false, ['code' => 'METHOD_NOT_ALLOWED',
            'message' => 'Use POST nesta rota.'], 405);
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = (string)($_SERVER['HTTP_HOST'] ?? '');
    $webhook = $host !== '' ? $scheme . '://' . $host
        . '/index.php?api=modulos&route=integracoes/pagamentos/webhook&instalacao='
        . $maposId : '';
    $dados = $body;
    $dados['origem'] = 'site';
    $dados['origem_id'] = (string)(int)$siteInst['id'];
    $dados['referencia'] = (string)($body['numero'] ?? $body['referencia'] ?? '');
    if (empty($dados['webhook_url']) && $webhook !== '') $dados['webhook_url'] = $webhook;
    $r = pagamentosCriarCobranca($db, $cfg, $maposId, $dados);
    if (empty($r['ok'])) {
        siteApiJson(false, ['code' => 'PAGAMENTO_RECUSADO',
            'message' => (string)($r['erro'] ?? 'Não consegui criar a cobrança.')], 422);
    }
    siteApiJson(true, ['pagamento' => $r['pagamento'],
        'reaproveitado' => !empty($r['reaproveitado'])], 201);
}

$slug = (string)($_GET['slug'] ?? $body['slug'] ?? '');
$chave = (string)($_GET['chave'] ?? $body['chave'] ?? '');
$linha = siteResolverPublico($db, $slug, $chave);

if ($route === 'dados') {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        siteApiJson(false, ['code' => 'METHOD_NOT_ALLOWED',
            'message' => 'Use GET nesta rota.'], 405);
    }
    $dados = siteDadosPublicos($db, $linha);
    if ($dados === null) {
        header('Cache-Control: no-store');
        siteApiJson(false, ['code' => 'SITE_NAO_PUBLICADO',
            'message' => 'Site em preparação.'], 404);
    }
    header('Cache-Control: public, max-age=60');
    siteApiJson(true, $dados);
}

if ($route === 'orcamento') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        siteApiJson(false, ['code' => 'METHOD_NOT_ALLOWED',
            'message' => 'Use POST nesta rota.'], 405);
    }
    header('Cache-Control: no-store');
    $upload = siteAnexosDeUpload($_FILES);
    $base64 = isset($upload['erro']) ? $upload : siteAnexosDeBase64($body);
    $arquivos = array_merge($upload['anexos'] ?? [], $base64['anexos'] ?? []);
    $erroAnexo = $upload['erro'] ?? $base64['erro'] ?? null;
    if ($erroAnexo !== null) {
        siteApiJson(false, ['code' => 'ANEXO_INVALIDO',
            'message' => $erroAnexo], 422);
    }
    [$status, $payload] = siteOrcamentoReceber($db, $linha, $body, 'api',
        $arquivos);
    if ($status >= 400) {
        siteApiJson(false, $payload, $status);
    }
    siteApiJson(true, $payload, $status);
}

siteApiJson(false, ['code' => 'NOT_FOUND', 'message' => 'Rota não encontrada.'], 404);
