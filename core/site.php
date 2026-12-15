<?php
declare(strict_types=1);
/**
 * PAINEL Master — Site público da empresa (sem login)
 * Resolve por ?s=slug ou pelo domínio público configurado (Host).
 * Não configurado/não publicado: página curta "site em preparação".
 * Orçamento do formulário grava pelo Painel (POST aqui mesmo, sem
 * JS também funciona). Contrato: docs/SITE-BACKEND.md.
 * A versão exibida vem da constante (fonte única: version.txt).
 */
require_once __DIR__ . '/lib.php';

header('Content-Type: text/html; charset=utf-8');
header('X-Painel-Master-Version: ' . PAINEL_MASTER_VERSION);
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

$cfgPainel = loadConfig();
$db = $cfgPainel ? connectDb($cfgPainel) : null;
if (!$db) {
    http_response_code(503);
    echo siteRenderPreparacao();
    exit;
}
ensureSiteSchema($db);

$slug = (string)($_GET['s'] ?? $_GET['slug'] ?? '');
$host = (string)($_SERVER['HTTP_HOST'] ?? '');
$linha = siteResolverPublico($db, $slug, '', $slug !== '' ? '' : $host);
$dados = siteDadosPublicos($db, $linha);
if ($dados === null) {
    // Slug/domínio desconhecido = 404; conhecido mas não publicado
    // = 200 "em preparação" (o dono pode já ter divulgado o link).
    http_response_code($linha ? 200 : 404);
    header('Cache-Control: no-store');
    $nome = $linha ? (string)(siteConfigDaLinha($linha)['nome_empresa'] ?? '') : '';
    echo siteRenderPreparacao($nome);
    exit;
}

// Política de privacidade padrão (?privacidade=1, link do rodapé
// quando a loja não configurou endereço próprio). Não conta visita.
if (($_GET['privacidade'] ?? '') === '1') {
    header('Cache-Control: public, max-age=60');
    echo siteRenderPrivacidade($dados);
    exit;
}

// Orçamento enviado pelo formulário da própria página.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $upload = siteAnexosDeUpload($_FILES);
    if (isset($upload['erro'])) {
        $status = 422;
        $respOrc = ['message' => $upload['erro']];
    } else {
        [$status, $respOrc] = siteOrcamentoReceber($db, $linha, $_POST,
            'site', $upload['anexos']);
    }
    $ok = $status < 400;
    $destino = (string)($_SERVER['REQUEST_URI'] ?? 'site.php');
    $destino = strtok($destino, '#');
    // Tira orcamento= anterior p/ não acumular na URL.
    $destino = (string)preg_replace('/([?&])orcamento=[^&]*&?/', '$1', $destino);
    $destino = rtrim($destino, '?&');
    $sep = str_contains($destino, '?') ? '&' : '?';
    $avisoPost = $ok
        ? 'ok' . (!empty($respOrc['protocolo']) ? ':' . (int)$respOrc['protocolo'] : '')
        : 'erro:' . mb_substr(trim((string)($respOrc['message']
            ?? 'Não deu pra enviar. Confere nome e telefone, ou chama no WhatsApp.')), 0, 180);
    header('Location: ' . $destino . $sep . 'orcamento='
        . rawurlencode($avisoPost) . '#orcamento', true, 303);
    exit;
}

// Visita agregada 1x por sessão/dia (cookie, sem IP/UA gravados).
$dia = date('Y-m-d');
$cookie = 'pm_site_visita_' . substr(hash('sha256', (string)$dados['slug']), 0, 12);
if (($_COOKIE[$cookie] ?? '') !== $dia) {
    try {
        siteRegistrarVisita($db, (int)$linha['installation_id']);
    } catch (Throwable $e) {
        // Contador é acessório: nunca derruba o site.
    }
    if (!headers_sent()) {
        setcookie($cookie, $dia, [
            'expires' => strtotime('tomorrow'),
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        ]);
    }
}

header('Cache-Control: public, max-age=60');
$avisoBruto = (string)($_GET['orcamento'] ?? '');
$aviso = preg_match('/^(ok(:\d+)?|erro(:.{1,180})?)$/su', $avisoBruto)
    ? $avisoBruto : '';
echo siteRenderPublico($dados, $aviso);
