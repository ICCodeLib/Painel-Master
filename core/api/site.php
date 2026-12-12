<?php
/**
 * PAINEL Master — API pública do Site (sem login)
 * P/ o site hospedado em outro domínio/servidor consumir a config
 * publicada e enviar orçamento, sem expor dado interno nem chave
 * de módulo. Também pelo index.php?api=site (hospedagem que não
 * serve /api/). Contrato: docs/SITE-BACKEND.md.
 *   GET  ?route=dados&slug=loja        (ou &chave=pm-site-...)
 *   GET  ?route=midia&arquivo=site-7-<hash>.jpg  (imagem importada)
 *   GET  ?route=padrao&tipo=mecanico  (imagem padrão do tipo)
 *   POST ?route=orcamento  {slug|chave, nome, telefone, servico,
 *                           mensagem, website(honeypot)}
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
    $padrao = siteImagemPadraoParaServir((string)($_GET['tipo'] ?? ''));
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
    [$status, $payload] = siteOrcamentoReceber($db, $linha, $body, 'api');
    if ($status >= 400) {
        siteApiJson(false, $payload, $status);
    }
    siteApiJson(true, $payload, $status);
}

siteApiJson(false, ['code' => 'NOT_FOUND', 'message' => 'Rota não encontrada.'], 404);
