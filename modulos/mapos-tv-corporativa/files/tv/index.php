<?php
/**
 * TV Corporativa v2.1.5 — endereço limpo /tv (sem index.php na URL).
 * Autor: Edgar Meireles · MIT.
 *
 * Pasta física na raiz da base: /tv abre mesmo sem rewrite no
 * servidor (DirectoryIndex) e sem depender de index_page. O
 * .htaccess ao lado manda /tv/<codigo> e /tv/ajax_* para cá
 * (mod_rewrite); sem ele, /tv/index.php/<...> também funciona
 * (PATH_INFO). Daqui em diante é o roteamento normal da base:
 * controller público Tv (herda Tv_exibir), sem login da base —
 * a autenticação continua sendo do dispositivo, no Painel.
 * Nenhuma rota existente da base é alterada.
 */
$scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/tv/index.php'));
$tvDir = rtrim(dirname($scriptName), '/');            // /tv ou /subpasta/tv
$baseDir = rtrim(dirname($tvDir), '/');               // '' ou /subpasta
$path = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/tv'), PHP_URL_PATH) ?: '/tv');
$suffix = '';
if ($tvDir !== '' && strpos($path, $tvDir) === 0) {
    $suffix = substr($path, strlen($tvDir));          // '', '/', '/<codigo>', '/index.php/ajax_x'
}
$suffix = preg_replace('#^/index\.php(?=/|$)#', '', (string)$suffix);
$segments = array_values(array_filter(explode('/', (string)$suffix), static function ($s) {
    return $s !== '' && preg_match('/^[A-Za-z0-9_-]+$/', $s);
}));
$route = 'tv' . ($segments ? '/' . implode('/', $segments) : '');
$query = (string)($_SERVER['QUERY_STRING'] ?? '');
$_SERVER['REQUEST_URI'] = $baseDir . '/index.php/' . $route . ($query !== '' ? '?' . $query : '');
$_SERVER['SCRIPT_NAME'] = $baseDir . '/index.php';
$_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'];
$_SERVER['SCRIPT_FILENAME'] = dirname(__DIR__) . '/index.php';
unset($_SERVER['PATH_INFO'], $_SERVER['ORIG_PATH_INFO']);
chdir(dirname(__DIR__));
require dirname(__DIR__) . '/index.php';
