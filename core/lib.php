<?php
declare(strict_types=1);

/**
 * PAINEL Master v1.10.15 — Núcleo PHP 8.2 ou superior + SQLite Local / MySQLi
 * Gestor de Sistemas & Módulos, Central Técnica (API, Banco, Editor de Arquivos), Restauração GitHub MapOS e Área Gerencial.
 * Licença: MIT
 */

// Versão única (sprint 1.7.0m): version.txt é a fonte da versão do produto e
// esta constante é o carimbo dela no código — as duas andam juntas e
// tests/run.php FALHA se divergirem (idem cabeçalhos, api/v1, site.php).
// A constante continua literal de propósito: a guarda de versão lê a
// versão do ZIP por regex neste arquivo (identifyImportPackage/
// applyCoreUpdateZip, inclusive em instalações antigas que recebem o
// pacote novo) além do version.txt; derivar do arquivo quebraria essa
// leitura. Quem sobe a geração troca version.txt + esta linha juntas.
const PAINEL_MASTER_VERSION = '1.0.2';
// PHP mínimo (1.6.25m): 8.2, provado rodando (lint + suíte + smoke em
// PHP 8.2.32; 8.1.34 também passou, mas o piso fica no 8.2, linha mais
// comum em hospedagem compartilhada). O código não usa recurso 8.2+
// (piso sintático 8.0; array_is_list é 8.1 e tem polyfill abaixo).
// Baixar o piso do Painel NÃO libera base antiga: os módulos rodam
// dentro da base, e o MapOS v6 exige PHP alto por conta própria.
const PAINEL_MIN_PHP_VERSION = '8.2.0';

// Em PHP anterior ao mínimo, para com mensagem clara em vez de HTTP 500.
if (version_compare(PHP_VERSION, PAINEL_MIN_PHP_VERSION, '<')) {
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    echo '<!doctype html><html lang="pt-BR"><meta charset="utf-8"><title>Painel Master — PHP incompatível</title>'
        . '<style>body{font-family:system-ui,sans-serif;padding:32px}</style><body>'
        . '<h1>Painel Master requer PHP ' . PAINEL_MIN_PHP_VERSION . ' ou superior</h1>'
        . '<p>Este servidor está em PHP ' . htmlspecialchars(PHP_VERSION, ENT_QUOTES, 'UTF-8') . '. '
        . 'Selecione PHP ' . PAINEL_MIN_PHP_VERSION . '+ no cPanel para o domínio do Painel e recarregue. '
        . 'A base (MapOS v6) pode exigir PHP mais alto por conta própria.</p>'
        . '</body></html>';
    exit;
}
if (!defined('MYSQLI_ASSOC')) {
    define('MYSQLI_ASSOC', 1);
}

// Polyfills defensivos (str_* são PHP 8.0+ e array_is_list é 8.1+;
// no piso 8.2 são nativas, ficam como rede de segurança)
if (!function_exists('str_starts_with')) {
    function str_starts_with(string $haystack, string $needle): bool {
        return $needle === '' || strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}
if (!function_exists('str_ends_with')) {
    function str_ends_with(string $haystack, string $needle): bool {
        if ($needle === '') return true;
        $len = strlen($needle);
        return $len <= strlen($haystack) && substr($haystack, -$len) === $needle;
    }
}
if (!function_exists('str_contains')) {
    function str_contains(string $haystack, string $needle): bool {
        return $needle === '' || strpos($haystack, $needle) !== false;
    }
}
if (!function_exists('array_is_list')) {
    function array_is_list(array $array): bool {
        $i = 0;
        foreach ($array as $k => $_v) {
            if ($k !== $i++) return false;
        }
        return true;
    }
}

function h($value): string {
    if ($value === null || $value === false) return '';
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function formatBRL($cents): string {
    return 'R$ ' . number_format(((int)$cents) / 100, 2, ',', '.');
}

function safeWriteFile(string $path, string $content): bool {
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $ok = @file_put_contents($path, $content, LOCK_EX);
    if ($ok === false) {
        $ok = @file_put_contents($path, $content);
    }
    return $ok !== false;
}

function logPainelError(string $context, string $message): void {
    $logFile = __DIR__ . '/storage/error.log';
    $line = '[' . date('Y-m-d H:i:s') . '] [' . $context . '] ' . $message . "\n";
    @file_put_contents($logFile, $line, FILE_APPEND);
}

function renderPainelFatalCard(string $title, string $detail, string $hint = ''): void {
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . h($title) . ' — PAINEL Master</title>'
        . '<style>body{margin:0;font-family:system-ui,-apple-system,sans-serif;background:#f3f5f8;color:#1f262d;padding:24px;display:flex;min-height:100vh;align-items:center;justify-content:center}'
        . '.box{max-width:660px;width:100%;background:#fff;border:1.5px solid #1b5e3f;border-radius:12px;padding:24px;box-shadow:0 6px 24px rgba(15,23,42,.06)}'
        . 'h1{margin:0 0 10px;font-size:20px;color:#b91c1c}p{margin:0 0 12px;font-size:14px;line-height:1.5;color:#475569}'
        . 'pre{background:#f8fafc;border:1.5px solid #1b5e3f;border-radius:8px;padding:12px;font-size:12px;overflow:auto;white-space:pre-wrap;color:#0f172a}'
        . '.meta{font-size:12px;color:#64748b;margin-top:12px}</style></head><body><div class="box">'
        . '<h1>' . h($title) . '</h1>'
        . '<pre>' . h($detail) . '</pre>'
        . ($hint !== '' ? '<p>' . h($hint) . '</p>' : '')
        . '<div class="meta">PAINEL Master v' . h(PAINEL_MASTER_VERSION) . ' · PHP ' . h(PHP_VERSION) . ' · Log: <code>storage/error.log</code></div>'
        . '</div></body></html>';
}

function registerPainelErrorHandler(): void {
    @ini_set('display_errors', '0');
    set_exception_handler(static function (Throwable $e): void {
        $msg = get_class($e) . ': ' . $e->getMessage() . ' em ' . basename($e->getFile()) . ':' . $e->getLine();
        logPainelError('EXCEPTION', $msg);
        renderPainelFatalCard(
            'Erro interno ao executar o PAINEL Master',
            $msg,
            'Verifique permissões da pasta storage/ (755), extensões PHP (pdo_sqlite ou mysqli) e o arquivo config.php.'
        );
        exit;
    });
    register_shutdown_function(static function (): void {
        $err = error_get_last();
        if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
            $msg = (string)$err['message'] . ' em ' . basename((string)$err['file']) . ':' . (int)$err['line'];
            logPainelError('FATAL', $msg);
            renderPainelFatalCard(
                'Erro fatal do PHP no PAINEL Master',
                $msg,
                'Confira a versão do PHP (requer PHP ' . PAINEL_MIN_PHP_VERSION . ' ou superior) e o log storage/error.log.'
            );
        }
    });
}

function sendSecurityHeaders(): void {
    if (!headers_sent()) {
        if (function_exists('header_remove')) {
            @header_remove('X-Powered-By');
        }
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        header('Cache-Control: no-store, no-cache, must-revalidate, private');
        header('Pragma: no-cache');
    }
}

// ============================================================================
// Domínios do Core (geração 1.6.25m): o lib.php monolítico foi quebrado
// em lib/<dominio>.php, sem mudança de comportamento — blocos movidos
// inteiros, na ordem original dentro de cada domínio. Este arquivo fica
// só com o bootstrap (versão, checagem de PHP, polyfills, helpers
// mínimos) e o carregamento dos domínios, na ordem de primeira aparição
// de cada um no arquivo original. Mapa completo e prova de equivalência:
// docs/INVENTARIO-LIB-1.6.25M.md, docs/PAINEL-MASTER-V1.6.25M.md e tests/.
// ============================================================================
require_once __DIR__ . '/lib/pwa.php';
require_once __DIR__ . '/lib/core.php';
require_once __DIR__ . '/lib/core-essenciais.php';
require_once __DIR__ . '/lib/modulos-menu.php';
require_once __DIR__ . '/lib/base-mapos.php';
require_once __DIR__ . '/lib/modulos-instalacao.php';
require_once __DIR__ . '/lib/modulos-seguranca.php';
require_once __DIR__ . '/lib/base-restauracao.php';
require_once __DIR__ . '/lib/central-tecnica.php';
require_once __DIR__ . '/lib/modulos-deploy.php';
require_once __DIR__ . '/lib/pedidos-bancada.php';
require_once __DIR__ . '/lib/crediario.php';
require_once __DIR__ . '/lib/cliente-pagamentos.php';
require_once __DIR__ . '/lib/compras.php';
require_once __DIR__ . '/lib/pdv.php';
require_once __DIR__ . '/lib/pdv-api.php';
require_once __DIR__ . '/lib/equipamentos.php';
require_once __DIR__ . '/lib/importar-exportar.php';
require_once __DIR__ . '/lib/relatorios.php';
require_once __DIR__ . '/lib/tv.php';
require_once __DIR__ . '/lib/comunicacao.php';
require_once __DIR__ . '/lib/configuracoes.php';
require_once __DIR__ . '/lib/faturamento.php';
require_once __DIR__ . '/lib/inventario.php';
require_once __DIR__ . '/lib/etiquetas-impressoes.php';
require_once __DIR__ . '/lib/entregas.php';
require_once __DIR__ . '/lib/financeiro-painel.php';
require_once __DIR__ . '/lib/expansoes.php';
require_once __DIR__ . '/lib/api-conexao.php';
require_once __DIR__ . '/lib/diagnostico.php';
require_once __DIR__ . '/lib/telemetria.php';
require_once __DIR__ . '/lib/licencas.php';
require_once __DIR__ . '/lib/pmstore.php';
require_once __DIR__ . '/lib/tutorial.php';
require_once __DIR__ . '/lib/ddns.php';
require_once __DIR__ . '/lib/ddns-registrobr.php';
require_once __DIR__ . '/lib/site.php';
require_once __DIR__ . '/lib/base-site.php';
require_once __DIR__ . '/lib/funcoes-extras.php';
require_once __DIR__ . '/lib/integracoes-externas.php';
require_once __DIR__ . '/lib/pagamentos.php';
require_once __DIR__ . '/lib/atualizador.php';
require_once __DIR__ . '/lib/multifiliais.php';
require_once __DIR__ . '/lib/precos-estoque.php';
require_once __DIR__ . '/lib/franquia.php';
require_once __DIR__ . '/lib/rh.php';
require_once __DIR__ . '/lib/contratos.php';
require_once __DIR__ . '/lib/wiki-conteudo-modulos.php';
require_once __DIR__ . '/lib/wiki.php';
require_once __DIR__ . '/lib/cofre-pacotes.php';
require_once __DIR__ . '/lib/ambientes.php';
