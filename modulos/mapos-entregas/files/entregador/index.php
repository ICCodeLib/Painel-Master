<?php
/**
 * App do Entregador v1.0.1 — endereço limpo /entregador.
 * Autor: Edgar Meireles · MIT.
 *
 * Pasta física na raiz da base (padrão TV /tv): /entregador abre
 * mesmo sem rewrite; o .htaccess ao lado manda /entregador/ajax_*
 * e /entregador/manifest.webmanifest p/ cá. Daqui é o roteamento
 * normal da base: controller público Entregador_app, sem login da
 * base — a autenticação é do entregador, validada no Painel.
 */
$scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/entregador/index.php'));
$dir = rtrim(dirname($scriptName), '/');          // /entregador ou /subpasta/entregador
$baseDir = rtrim(dirname($dir), '/');            // '' ou /subpasta
$path = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/entregador'), PHP_URL_PATH) ?: '/entregador');
$suffix = '';
if ($dir !== '' && strpos($path, $dir) === 0) {
    $suffix = substr($path, strlen($dir));
}
$suffix = preg_replace('#^/index\.php(?=/|$)#', '', (string)$suffix);
$segments = array_values(array_filter(explode('/', (string)$suffix), static function ($s) {
    return $s !== '' && preg_match('/^[A-Za-z0-9_.-]+$/', $s);
}));
$route = 'entregador_app' . ($segments ? '/' . implode('/', $segments) : '');
$query = (string)($_SERVER['QUERY_STRING'] ?? '');
$_SERVER['REQUEST_URI'] = $baseDir . '/index.php/' . $route . ($query !== '' ? '?' . $query : '');
$_SERVER['SCRIPT_NAME'] = $baseDir . '/index.php';
$_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'];
$_SERVER['SCRIPT_FILENAME'] = dirname(__DIR__) . '/index.php';
unset($_SERVER['PATH_INFO'], $_SERVER['ORIG_PATH_INFO']);
chdir(dirname(__DIR__));
require dirname(__DIR__) . '/index.php';
