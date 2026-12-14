<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: base-mapos
 * Integração com a base MapOS: API/token, prefixo de tabelas, plugin de integração, banco da base (PmBase*), config do módulo na base.
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */


function buildMaposModuleUrl(string $instUrl, string $route): string {
    $base = rtrim(trim($instUrl), '/');
    $cleanRoute = ltrim(trim($route), '/');
    $cleanRoute = preg_replace('#^index\.php/#i', '', $cleanRoute) ?? $cleanRoute;
    $cleanRoute = ltrim($cleanRoute, '/');
    if ($base === '' || $cleanRoute === '') {
        return '';
    }
    return $base . '/index.php/' . $cleanRoute;
}

function captureMaposApiToken(string $baseUrl, string $email, string $password, bool $tlsInseguro = false): array {
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'token' => '', 'endpoint' => '', 'message' => 'Extensão cURL não disponível no servidor PHP.'];
    }
    $cleanBase = rtrim(trim($baseUrl), '/');
    $cleanBase = preg_replace('#/index.php$#i', '', $cleanBase) ?: $cleanBase;
    if ($cleanBase === '' || !preg_match('#^https?://#i', $cleanBase)) {
        return ['ok' => false, 'token' => '', 'endpoint' => '', 'message' => 'URL base do MapOS inválida.'];
    }
    if (trim($email) === '' || $password === '') {
        return ['ok' => false, 'token' => '', 'endpoint' => '', 'message' => 'Informe o e-mail e a senha do usuário MapOS para capturar o token.'];
    }

    $candidates = [
        $cleanBase . '/index.php/api/v1/login',
        $cleanBase . '/api/v1/login',
        $cleanBase . '/index.php/api/v2/auth/login',
        $cleanBase . '/api/v2/auth/login',
    ];
    $lastError = 'A API REST do MapOS não retornou token.';
    $sawDisabled = false;

    foreach ($candidates as $ep) {
        foreach (['json', 'form'] as $mode) {
            $ch = curl_init($ep);
            $headers = ['Accept: application/json', 'User-Agent: PAINEL-Master/' . PAINEL_MASTER_VERSION];
            if ($mode === 'json') {
                $payload = json_encode(['email' => trim($email), 'password' => $password]);
                $headers[] = 'Content-Type: application/json';
            } else {
                $payload = http_build_query(['email' => trim($email), 'password' => $password]);
                $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            }
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_TIMEOUT => 15,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_FOLLOWLOCATION => true,
            ] + pmCurlTlsOpts($tlsInseguro));
            $raw = (string)curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);

            if ($err !== '') {
                $cert = pmErroCertificado((int)curl_errno($ch), $err);
                $lastError = $cert !== '' ? $cert : 'Falha de rede em ' . $ep . ': ' . $err;
                if ($cert !== '') break 2;
                continue;
            }
            $json = json_decode($raw, true);
            if (is_array($json)) {
                $tok = (string)(
                    $json['result']['access_token']
                    ?? $json['result']['token']
                    ?? $json['access_token']
                    ?? $json['token']
                    ?? $json['data']['access_token']
                    ?? $json['data']['token']
                    ?? $json['jwt']
                    ?? ''
                );
                if ($tok !== '' && strlen($tok) >= 16) {
                    return [
                        'ok' => true,
                        'token' => $tok,
                        'endpoint' => $ep,
                        'message' => 'Token JWT capturado automaticamente via ' . $ep . ' (HTTP ' . $code . ').',
                    ];
                }
                $msg = (string)($json['message'] ?? $json['error'] ?? '');
                if ($msg !== '') {
                    $lastError = $ep . ' (HTTP ' . $code . '): ' . $msg;
                    if (stripos($msg, 'API') !== false && (stripos($msg, 'desativ') !== false || stripos($msg, 'disabled') !== false)) {
                        $sawDisabled = true;
                    }
                }
            } elseif ($code === 403 || $code === 404) {
                $lastError = $ep . ' retornou HTTP ' . $code . '.';
            }
        }
    }

    if ($sawDisabled) {
        $lastError .= ' Verifique no arquivo .env do MapOS se API_ENABLED=true e API_JWT_KEY estão preenchidos.';
    } else {
        $lastError .= ' Verifique se API_ENABLED=true no .env do MapOS e se o e-mail/senha estão corretos.';
    }
    return ['ok' => false, 'token' => '', 'endpoint' => '', 'message' => $lastError];
}

function maposAuthenticatedFetch(
    array $instRow,
    string $route,
    string $email,
    string $password,
    int $panelUserId,
    bool $forceRelogin = false,
    string $method = 'GET',
    array $postFields = []
): array {
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'status' => 0, 'error' => 'A extensão cURL do PHP não está ativa neste servidor.'];
    }
    $instUrl = rtrim(trim((string)($instRow['url'] ?? '')), '/');
    if ($instUrl === '' || !preg_match('#^https?://#i', $instUrl)) {
        return ['ok' => false, 'status' => 0, 'error' => 'URL do ambiente MapOS inválida ou não configurada.'];
    }
    $targetUrl = buildMaposModuleUrl($instUrl, $route);
    if ($targetUrl === '') {
        return ['ok' => false, 'status' => 0, 'error' => 'Este módulo não possui rota de tela no MapOS.'];
    }

    $sessDir = dirname(__DIR__) . '/storage/sessions';
    if (!is_dir($sessDir)) {
        @mkdir($sessDir, 0750, true);
    }
    $cookieFile = $sessDir . '/mapos_inst_' . (int)($instRow['id'] ?? 0) . '_u' . $panelUserId . '.cookie';
    if ($forceRelogin && is_file($cookieFile)) {
        @unlink($cookieFile);
    }

    $tlsInseguro = instalacaoTlsInseguro($instRow);
    if ($tlsInseguro) {
        error_log('[Painel Master][tls] exceção TLS inseguro ativa na instalação '
            . (int)($instRow['id'] ?? 0) . ' (fetch autenticado).');
    }
    $execCurl = static function (string $url, string $httpMethod = 'GET', array $fields = [], string $referer = '') use ($cookieFile, $tlsInseguro): array {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 8,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_COOKIEJAR => $cookieFile,
            CURLOPT_COOKIEFILE => $cookieFile,
            CURLOPT_USERAGENT => 'PAINEL-Master/' . PAINEL_MASTER_VERSION,
            CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml,application/json;q=0.9,*/*;q=0.8'],
        ] + pmCurlTlsOpts($tlsInseguro);
        if ($referer !== '') {
            $opts[CURLOPT_REFERER] = $referer;
        }
        if (strtoupper($httpMethod) === 'POST') {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = http_build_query($fields);
        }
        curl_setopt_array($ch, $opts);
        $body = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $finalUrl = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        $contentType = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        return [
            'ok' => $body !== false && $err === '',
            'body' => is_string($body) ? $body : '',
            'error' => $err,
            'status' => $code,
            'finalUrl' => $finalUrl,
            'contentType' => $contentType,
        ];
    };

    $looksLikeLogin = static function (array $res): bool {
        $u = strtolower((string)($res['finalUrl'] ?? ''));
        $b = (string)($res['body'] ?? '');
        if (preg_match('#/(login|mapos/login)(/|$|\?)#i', $u)) {
            return true;
        }
        if (stripos($b, 'verificarLogin') !== false && stripos($b, 'name="senha"') !== false) {
            return true;
        }
        return false;
    };

    // 1. Tenta abrir diretamente (reaproveita sessão se já estiver logado)
    $first = !$forceRelogin && is_file($cookieFile) ? $execCurl($targetUrl, $method, $postFields, $instUrl . '/') : null;
    if ($first && $first['ok'] && $first['status'] >= 200 && $first['status'] < 400 && !$looksLikeLogin($first)) {
        return $first;
    }

    if (trim($email) === '' || $password === '') {
        return ['ok' => false, 'status' => 401, 'needsAuth' => true, 'error' => 'Informe o usuário (e-mail) e senha do MapOS para visualizar a tela autenticada.'];
    }

    // 2. Abre página de login do MapOS para capturar cookie inicial e token CSRF (se ativo)
    $loginPageUrl = $instUrl . '/index.php/login';
    $loginGet = $execCurl($loginPageUrl, 'GET', [], $instUrl . '/');
    if (!$loginGet['ok'] || $loginGet['status'] >= 400) {
        $loginPageUrl = $instUrl . '/index.php/mapos/login';
        $loginGet = $execCurl($loginPageUrl, 'GET', [], $instUrl . '/');
    }
    if (!$loginGet['ok']) {
        return ['ok' => false, 'status' => $loginGet['status'], 'error' => 'Não foi possível alcançar o MapOS (' . $loginPageUrl . '): ' . $loginGet['error']];
    }

    $loginFields = ['email' => trim($email), 'senha' => $password];
    if (preg_match_all('/<input[^>]+type=["\']hidden["\'][^>]*>/i', $loginGet['body'], $hiddenMatches)) {
        foreach ($hiddenMatches[0] as $tag) {
            if (preg_match('/name=["\']([^"\']+)["\']/i', $tag, $nm) && preg_match('/value=["\']([^"\']*)["\']/i', $tag, $vl)) {
                $loginFields[$nm[1]] = html_entity_decode($vl[1], ENT_QUOTES, 'UTF-8');
            }
        }
    }

    $loginAction = $instUrl . '/index.php/login/verificarLogin';
    if (preg_match('/<form[^>]+action=["\']([^"\']*verificarLogin[^"\']*)["\']/i', $loginGet['body'], $am)) {
        $rawAct = html_entity_decode($am[1], ENT_QUOTES, 'UTF-8');
        if (preg_match('#^https?://#i', $rawAct)) {
            $loginAction = $rawAct;
        } elseif (str_starts_with($rawAct, '/')) {
            $parsed = parse_url($instUrl);
            $origin = ($parsed['scheme'] ?? 'https') . '://' . ($parsed['host'] ?? '') . (!empty($parsed['port']) ? ':' . $parsed['port'] : '');
            $loginAction = $origin . $rawAct;
        } else {
            $loginAction = $instUrl . '/' . ltrim($rawAct, '/');
        }
    }

    $loginPost = $execCurl($loginAction, 'POST', $loginFields, $loginGet['finalUrl'] ?: $loginPageUrl);
    if (!$loginPost['ok']) {
        return ['ok' => false, 'status' => $loginPost['status'], 'error' => 'Falha ao enviar login ao MapOS: ' . $loginPost['error']];
    }

    // 3. Requisita a tela do módulo já autenticado
    $pageRes = $execCurl($targetUrl, $method, $postFields, $instUrl . '/');
    if (!$pageRes['ok']) {
        return ['ok' => false, 'status' => $pageRes['status'], 'error' => 'Falha ao carregar tela do módulo: ' . $pageRes['error']];
    }
    if ($looksLikeLogin($pageRes)) {
        return ['ok' => false, 'status' => 401, 'needsAuth' => true, 'error' => 'O MapOS recusou o login informado. Confira o e-mail e a senha do usuário no MapOS.'];
    }
    return $pageRes;
}

function sanitizeMaposTablePrefix(string $raw): string {
    $clean = preg_replace('/[^a-z0-9_]/', '', strtolower(trim($raw)));
    if ($clean === '' || !preg_match('/^[a-z]/', $clean)) {
        return 'app_';
    }
    if (!str_ends_with($clean, '_')) {
        $clean .= '_';
    }
    if (strlen($clean) > 16) {
        $clean = substr($clean, 0, 15) . '_';
    }
    return $clean;
}

function getMaposTablePrefix(LocalDbAdapter $db): string {
    try {
        $val = getSetting($db, 'mapos_table_prefix', 'app_');
        return sanitizeMaposTablePrefix($val);
    } catch (Throwable $e) {
        return 'app_';
    }
}

function writeMaposTablePrefixConfig(string $rootReal, string $prefix): bool {
    $safePrefix = sanitizeMaposTablePrefix($prefix);
    $cfgDir = $rootReal . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'config';
    if (!is_dir($cfgDir) || !is_writable($cfgDir)) {
        return false;
    }
    $dest = $cfgDir . DIRECTORY_SEPARATOR . 'pm_table_prefix.php';
    $php = "<?php\ndefined('BASEPATH') or exit('No direct script access allowed');\nreturn ['prefix' => '" . $safePrefix . "'];\n";
    $ok = safeWriteFile($dest, $php);
    if ($ok && function_exists('opcache_invalidate')) {
        @opcache_invalidate($dest, true);
    }
    return $ok;
}

function rewriteSqlTablePrefix(string $sql, string $prefix): string {
    $safe = sanitizeMaposTablePrefix($prefix);
    if ($safe === 'app_') {
        return preg_replace('/`mod_([a-z0-9_]+)`/i', '`app_$1`', $sql) ?? $sql;
    }
    return preg_replace('/`(?:app_|mod_)([a-z0-9_]+)`/i', '`' . $safe . '$1`', $sql) ?? $sql;
}

function listMaposDbTablesWithPrefix(string $rootReal, string $prefix): array {
    $envPath = is_file($rootReal . '/.env') ? $rootReal . '/.env' : ($rootReal . '/application/.env');
    $env = parseDotEnvFile($envPath);
    $cfgPhp = parseMaposConfigPhpFiles($rootReal);
    $dbHost = ($env['DB_HOSTNAME'] ?? $env['DB_HOST'] ?? '') ?: ($cfgPhp['db_host'] ?: '127.0.0.1');
    $dbName = ($env['DB_DATABASE'] ?? $env['DB_NAME'] ?? '') ?: $cfgPhp['db_name'];
    $dbUser = ($env['DB_USERNAME'] ?? $env['DB_USER'] ?? '') ?: $cfgPhp['db_user'];
    $dbPass = ($env['DB_PASSWORD'] ?? $env['DB_PASS'] ?? '') ?: $cfgPhp['db_pass'];
    $dbPort = (int)(($env['DB_PORT'] ?? '') ?: ($cfgPhp['db_port'] ?: '3306'));
    if ($dbName === '' || $dbUser === '') return [];
    $found = [];
    try {
        mysqli_report(MYSQLI_REPORT_OFF);
        $conn = @new mysqli($dbHost, $dbUser, $dbPass, $dbName, $dbPort > 0 ? $dbPort : 3306);
        if (!$conn->connect_errno) {
            $res = @$conn->query('SHOW TABLES');
            if ($res) {
                while ($row = $res->fetch_row()) {
                    $t = (string)($row[0] ?? '');
                    if ($t !== '' && str_starts_with(strtolower($t), strtolower($prefix))) {
                        $found[] = $t;
                    }
                }
                $res->free();
            }
            $conn->close();
        }
    } catch (Throwable $e) {}
    return $found;
}

function parseMaposConfigPhpFiles(string $dir): array {
    $res = [
        'db_host' => '',
        'db_user' => '',
        'db_pass' => '',
        'db_name' => '',
        'db_port' => '3306',
        'base_url' => '',
        'app_version' => '',
        'config_found' => false,
    ];
    $dbFiles = [
        $dir . '/application/config/database.php',
        $dir . '/config/database.php',
    ];
    foreach ($dbFiles as $dbFile) {
        if (is_file($dbFile) && is_readable($dbFile)) {
            $php = (string)@file_get_contents($dbFile);
            if (preg_match("/['\"]hostname['\"]\s*=>\s*['\"]([^'\"]*)['\"]/", $php, $m)) $res['db_host'] = $m[1];
            if (preg_match("/['\"]username['\"]\s*=>\s*['\"]([^'\"]*)['\"]/", $php, $m)) $res['db_user'] = $m[1];
            if (preg_match("/['\"]password['\"]\s*=>\s*['\"]([^'\"]*)['\"]/", $php, $m)) $res['db_pass'] = $m[1];
            if (preg_match("/['\"]database['\"]\s*=>\s*['\"]([^'\"]*)['\"]/", $php, $m)) $res['db_name'] = $m[1];
            if (preg_match("/['\"]port['\"]\s*=>\s*['\"]?(\d+)['\"]?/", $php, $m)) $res['db_port'] = $m[1];
            if ($res['db_name'] !== '' || $res['db_user'] !== '') {
                $res['config_found'] = true;
                break;
            }
        }
    }
    $cfgFile = $dir . '/application/config/config.php';
    if (is_file($cfgFile) && is_readable($cfgFile)) {
        $php = (string)@file_get_contents($cfgFile);
        if (preg_match("/\$config\[['\"]base_url['\"]\]\s*=\s*['\"]([^'\"]+)['\"]/", $php, $m)) {
            $res['base_url'] = $m[1];
        }
        if (preg_match("/\$config\[['\"]app_version['\"]\]\s*=\s*['\"]([^'\"]+)['\"]/", $php, $m)) {
            $res['app_version'] = $m[1];
        }
    }
    return $res;
}

function isMaposDirectory(string $dir): bool {
    return is_file($dir . '/application/config/config.php')
        || is_file($dir . '/application/config/database.php')
        || (is_file($dir . '/.env') && is_dir($dir . '/application'));
}

function isMaposVersionCompatiblePhp(string $current, string $minVer, string $maxVer): bool {
    $cleanMin = str_ireplace('x', '0', $minVer ?: '0.0.0');
    $cleanMax = str_ireplace('x', '99', $maxVer ?: '99.99.99');
    return compareSemverPhp($current, $cleanMin) >= 0 && compareSemverPhp($current, $cleanMax) <= 0;
}

/**
 * Fail-safe: verifica compatibilidade dos módulos ativos contra a versão atual do MapOS.
 * Se o MapOS for atualizado e impedir o uso do módulo, NUNCA gera erro — apenas desativa silenciosamente.
 */
function guardModulesOnMaposUpdate(LocalDbAdapter $db, array $actor): array {
    $autoDisabled = 0;
    $connected = 0;
    try {
        $instRows = $db->query('SELECT * FROM ext_installations')->fetch_all(MYSQLI_ASSOC);
        $instById = [];
        foreach ($instRows as $ir) {
            $liveVer = (string)($ir['mapos_version'] ?? '6.0.0');
            if (!empty($ir['mapos_root_path']) && is_dir((string)$ir['mapos_root_path'])) {
                $parsed = parseMaposConfigPhpFiles((string)$ir['mapos_root_path']);
                if ($parsed['app_version'] !== '' && $parsed['app_version'] !== $liveVer) {
                    $liveVer = $parsed['app_version'];
                    $idInt = (int)$ir['id'];
                    $uInst = $db->prepare('UPDATE ext_installations SET mapos_version = ? WHERE id = ?');
                    $uInst->bind_param('si', $liveVer, $idInt);
                    $uInst->execute();
                    $uInst->close();
                }
            }
            $ir['mapos_version'] = $liveVer;
            $instById[(int)$ir['id']] = $ir;
        }

        $deps = $db->query('SELECT d.*, m.slug, m.name AS mod_name, m.manifest_json FROM ext_module_deployments d JOIN ext_modules m ON m.id = d.module_id')->fetch_all(MYSQLI_ASSOC);
        foreach ($deps as $d) {
            $depId = (int)$d['id'];
            $modId = (int)$d['module_id'];
            $inst = $instById[(int)$d['installation_id']] ?? null;
            $manifest = json_decode((string)($d['manifest_json'] ?? '{}'), true) ?: [];
            $minV = (string)($manifest['minMaposVersion'] ?? '4.0.0');
            $maxV = (string)($manifest['maxMaposVersion'] ?? '6.99.99');

            if (!$inst) {
                $st = $db->prepare("UPDATE ext_module_deployments SET connection_status = 'disconnected', compatibility_note = ? WHERE id = ?");
                $note = 'Instalação MapOS não localizada.';
                $st->bind_param('si', $note, $depId);
                $st->execute();
                $st->close();
                continue;
            }

            if ($d['status'] !== 'active') {
                continue;
            }

            $curVer = (string)$inst['mapos_version'];
            if (!isMaposVersionCompatiblePhp($curVer, $minV, $maxV)) {
                $note = 'Desativado automaticamente sem erro: MapOS atualizado para v' . $curVer . ' (módulo suporta ' . $minV . '–' . $maxV . ').';
                $st = $db->prepare("UPDATE ext_module_deployments SET status = 'disabled', connection_status = 'auto_disabled_incompatible', compatibility_note = ? WHERE id = ?");
                $st->bind_param('si', $note, $depId);
                $st->execute();
                $st->close();

                $sm = $db->prepare("UPDATE ext_modules SET status = 'disabled', connection_status = 'auto_disabled_incompatible', compatibility_note = ? WHERE id = ?");
                $sm->bind_param('si', $note, $modId);
                $sm->execute();
                $sm->close();

                // Cria flag .disabled no cache do MapOS para desativar hooks sem gerar erro PHP
                if (!empty($inst['mapos_root_path']) && is_dir((string)$inst['mapos_root_path'] . '/application/cache')) {
                    $safeSlug = preg_replace('/[^a-zA-Z0-9._-]/', '-', (string)$d['slug']);
                    @file_put_contents(rtrim((string)$inst['mapos_root_path'], '/') . '/application/cache/mapos_module_' . $safeSlug . '.disabled', date('c') . ' ' . $note);
                }

                recordAudit($db, 'WARN', 'modulo', 'module.auto_disabled_mapos_update', 'Módulo "' . formatModuleDisplayName((string)$d['mod_name'], (string)($d['slug'] ?? '')) . '" desativado silenciosamente após atualização do MapOS (' . $curVer . ').', $actor);
                $autoDisabled++;
            } else {
                $note = 'Conectado ao MapOS v' . $curVer;
                $st = $db->prepare("UPDATE ext_module_deployments SET connection_status = 'connected', compatibility_note = ? WHERE id = ?");
                $st->bind_param('si', $note, $depId);
                $st->execute();
                $st->close();

                $sm = $db->prepare("UPDATE ext_modules SET connection_status = 'connected', compatibility_note = ? WHERE id = ?");
                $sm->bind_param('si', $note, $modId);
                $sm->execute();
                $sm->close();
                $connected++;
            }
        }
    } catch (Throwable $e) {
        // Silencioso por design: nunca derruba o painel nem o MapOS
    }
    return ['connected' => $connected, 'auto_disabled' => $autoDisabled];
}

/**
 * Escaneia a raiz onde o PAINEL Master foi extraído, um diretório acima e pastas irmãs/subsequentes
 * para localizar automaticamente múltiplas instalações do MapOS e ler credenciais de .env ou application/config/database.php.
 */
function scanMaposInstallationsOnFtp(string $baseScanDir): array {
    $found = [];
    $seen = [];

    $inspectDir = function (string $candidate, string $relation) use (&$found, &$seen): void {
        $real = realpath($candidate);
        if (!$real || !is_dir($real) || isset($seen[$real])) return;
        if (!isMaposDirectory($real)) return;
        $seen[$real] = true;

        $envPath = is_file($real . '/.env') ? $real . '/.env' : ($real . '/application/.env');
        $env = parseDotEnvFile($envPath);
        $cfgPhp = parseMaposConfigPhpFiles($real);
        $folderName = basename($real);

        $dbHost = ($env['DB_HOSTNAME'] ?? $env['DB_HOST'] ?? '') ?: ($cfgPhp['db_host'] ?: '127.0.0.1');
        $dbName = ($env['DB_DATABASE'] ?? $env['DB_NAME'] ?? '') ?: $cfgPhp['db_name'];
        $dbUser = ($env['DB_USERNAME'] ?? $env['DB_USER'] ?? '') ?: $cfgPhp['db_user'];
        $dbPass = ($env['DB_PASSWORD'] ?? $env['DB_PASS'] ?? '') ?: $cfgPhp['db_pass'];
        $dbPort = ($env['DB_PORT'] ?? '') ?: ($cfgPhp['db_port'] ?: '3306');
        $configSource = !empty($env) && ($env['DB_DATABASE'] ?? $env['DB_NAME'] ?? '') !== ''
            ? '.env'
            : ($cfgPhp['config_found'] ? 'application/config/database.php' : 'manual');

        $inferredUrl = ($env['APP_BASEURL'] ?? '') ?: $cfgPhp['base_url'];
        if ($inferredUrl === '') {
            $segments = array_values(array_filter(explode('/', str_replace('\\', '/', $real))));
            $domainIdx = -1;
            foreach ($segments as $idx => $seg) {
                if (preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/i', $seg) && !preg_match('/\.(php|html|zip|sql)$/i', $seg)) {
                    $domainIdx = $idx;
                }
            }
            if ($domainIdx >= 0) {
                $hostPart = $segments[$domainIdx];
                $rest = array_slice($segments, $domainIdx + 1);
                // Remove common webroot folders like public_html/www/htdocs if present right after domain
                if (!empty($rest) && in_array(strtolower($rest[0]), ['public_html', 'www', 'htdocs', 'httpdocs'], true)) {
                    array_shift($rest);
                }
                $subPath = empty($rest) ? '/' : ('/' . implode('/', $rest));
                $inferredUrl = 'https://' . $hostPart . $subPath;
            } else {
                $currentHost = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
                $inferredUrl = 'https://' . $currentHost . '/' . $folderName;
            }
        }

        $found[] = [
            'name' => 'MapOS — ' . $folderName,
            'path' => $real,
            'relation' => $relation,
            'url' => $inferredUrl,
            'mapos_version' => $cfgPhp['app_version'] ?: '6.0.0',
            'db_host' => $dbHost,
            'db_name' => $dbName,
            'db_user' => $dbUser,
            'db_pass' => $dbPass,
            'db_port' => $dbPort,
            'config_source' => $configSource,
            'env_found' => !empty($env),
        ];
    };

    $parent1 = dirname(dirname(__DIR__));
    $inspectDir($parent1, 'Raiz pai imediata (../)');

    $scanRoot = realpath($baseScanDir) ?: realpath(dirname(dirname(__DIR__), 2)) ?: $parent1;
    $inspectDir($scanRoot, 'Diretório base');

    if ($scanRoot && is_dir($scanRoot) && is_readable($scanRoot)) {
        $level1 = @scandir($scanRoot) ?: [];
        foreach ($level1 as $entry) {
            if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) continue;
            $sub1 = $scanRoot . DIRECTORY_SEPARATOR . $entry;
            if (!is_dir($sub1)) continue;
            $inspectDir($sub1, 'Pasta no diretório base (' . $entry . ')');

            $level2 = @scandir($sub1) ?: [];
            foreach ($level2 as $entry2) {
                if ($entry2 === '.' || $entry2 === '..' || str_starts_with($entry2, '.')) continue;
                $sub2 = $sub1 . DIRECTORY_SEPARATOR . $entry2;
                if (is_dir($sub2)) {
                    $inspectDir($sub2, 'Subpasta posterior (' . $entry . '/' . $entry2 . ')');
                }
            }
        }
    }

    return $found;
}

/**
 * Plugins de integração de módulos base.
 *
 * O Core não é "o painel do MapOS": ele gerencia módulos base, e cada
 * base entra por um plugin de integração que declara como manipular
 * arquivos, banco, API, telas/login e restauração de originais.
 * MapOS, Site Pro, Franquia e o genérico (arquivo integrador); outra base entra
 * registrando um novo plugin aqui, sem refazer o Core.
 */
function baseIntegrationPlugins(): array {
    return [
        'mapos' => [
            'id' => 'mapos',
            'label' => 'MapOS',
            'description' => 'Sistema de ordens de serviço (CodeIgniter/PHP).',
            'capabilities' => ['api', 'database', 'files', 'screens', 'module_keys', 'github_restore'],
            'apiLabel' => 'APIv2',
            'apiDocsPath' => '/api/docs/openapi.json',
            'tablePrefix' => 'app_',
            'githubRepo' => 'https://github.com/RamonSilva20/mapos',
            'routePrefix' => '/index.php/',
            'extrasMenuFile' => 'application/views/tema/menu.php',
            'permissionsFile' => 'application/config/permissions_map.php',
        ],
        'franquia' => franquiaBasePlugin(),
        'generico' => genericoBasePlugin(),
        'site' => siteBasePlugin(),
        // Outra base registra-se aqui com as mesmas capacidades;
        // o Core e os cards já são genéricos.
    ];
}

function basePluginForInstallation(array $installationRow): array {
    $plugins = baseIntegrationPlugins();
    $type = strtolower(trim((string)($installationRow['base_type'] ?? 'mapos')));
    return $plugins[$type] ?? $plugins['generico'];
}

function basePluginLabel(array $installationRow): string {
    return (string)basePluginForInstallation($installationRow)['label'];
}

/**
 * Chama a APIv2 do MapOS de uma instalação usando a credencial guardada
 * no Painel. Se o token estiver ausente/expirado (401), faz login com o
 * e-mail/senha do MapOS salvos na instalação, guarda o novo token
 * criptografado e repete a chamada uma vez.
 */
function maposApiRequest(LocalDbAdapter $db, array $cfg, array $installation, string $method, string $path, ?array $body = null): array {
    $base = rtrim((string)($installation['installation_url'] ?? $installation['url'] ?? ''), '/');
    $base = preg_replace('#/index\.php$#i', '', $base) ?: $base;
    if ($base === '') {
        return ['ok' => false, 'status' => 0, 'error' => 'Instalação sem URL do MapOS.', 'data' => null];
    }
    $url = $base . '/index.php/api/v2/' . ltrim($path, '/');
    $token = decryptTokenCfg((string)($installation['api_token_enc'] ?? ''), $cfg);
    $tlsInseguro = instalacaoTlsInseguro($installation);
    $res = httpJsonRequestMethod($method, $url, $body, $token, 15, $tlsInseguro);
    if ($res['ok'] || $res['status'] !== 401) {
        return $res;
    }
    $email = trim((string)($installation['mapos_login_email'] ?? ''));
    $pass = decryptTokenCfg((string)($installation['mapos_login_pass_enc'] ?? ''), $cfg);
    if ($email === '' || $pass === '') {
        return ['ok' => false, 'status' => 401, 'error' => 'Token da API expirado e sem credenciais do MapOS salvas na instalação para renovar.', 'data' => $res['data']];
    }
    $login = httpJsonRequestMethod('POST', $base . '/index.php/api/v2/auth/login', [
        'email' => $email,
        'senha' => $pass,
        'dispositivo' => 'PAINEL Master',
    ], '', 15, $tlsInseguro);
    $newToken = (string)($login['data']['data']['access_token'] ?? $login['data']['access_token'] ?? '');
    if (!$login['ok'] || $newToken === '') {
        return ['ok' => false, 'status' => $login['status'], 'error' => 'Falha ao renovar o token da API do MapOS.', 'data' => $login['data']];
    }
    $instId = (int)($installation['installation_id'] ?? $installation['id'] ?? 0);
    if ($instId > 0) {
        $enc = encryptTokenCfg($newToken, $cfg);
        $st = $db->prepare('UPDATE ext_installations SET api_token_enc = ? WHERE id = ?');
        $st->bind_param('si', $enc, $instId);
        $st->execute();
        $st->close();
    }
    return httpJsonRequestMethod($method, $url, $body, $newToken, 15, $tlsInseguro);
}

/* =====================================================================
 * Pedidos & Bancada via Painel (geração 1.4.12m)
 * Dados próprios (app_pedidos*, app_bancada_*) são lidos/gravados pelo
 * Painel no banco da base; dados nativos vão pela APIv2 via Painel.
 * A tela do módulo na base é só apresentação e chama api/modulos.php
 * com a chave da instalação gravada pelo Painel no deploy
 * (application/cache/pm_<slug>_painel.json).
 * ===================================================================== */


/** Resultado mínimo compatível com mysqli_result (fallback PDO). */
class PmBaseResult {
    private array $rows; private int $pos = 0;
    public function __construct(array $rows) { $this->rows = $rows; }
    public function fetch_assoc(): ?array { return $this->rows[$this->pos++] ?? null; }
    public function free(): void {}
}
/** Statement mínimo compatível com mysqli_stmt (fallback PDO). */
class PmBaseStmt {
    private PDOStatement $stmt; private array $params = [];
    public function __construct(PDOStatement $stmt) { $this->stmt = $stmt; }
    public function bind_param(string $types, mixed ...$params): bool { $this->params = $params; return true; }
    public function execute(): bool {
        $params = array_map(fn($v) => $v === null ? null : (is_bool($v) ? (int)$v : $v), $this->params);
        return $this->stmt->execute($params);
    }
    public function get_result(): PmBaseResult {
        try { return new PmBaseResult($this->stmt->fetchAll(PDO::FETCH_ASSOC) ?: []); }
        catch (Throwable $e) { return new PmBaseResult([]); }
    }
    public function close(): bool { return true; }
}
/** Conexão mínima compatível com mysqli via PDO (quando mysqli falta). */
class PmBaseDb {
    private PDO $pdo;
    public function __construct(PDO $pdo) { $this->pdo = $pdo; }
    public function __get(string $name): mixed {
        if ($name === 'insert_id') return (int)$this->pdo->lastInsertId();
        return null;
    }
    public function prepare(string $sql): PmBaseStmt|false {
        try { return new PmBaseStmt($this->pdo->prepare($sql)); }
        catch (Throwable $e) { return false; }
    }
    public function query(string $sql): PmBaseResult|bool {
        try {
            $stmt = $this->pdo->query($sql);
            if ($stmt === false) return false;
            try { return new PmBaseResult($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []); }
            catch (Throwable $e) { return true; }
        } catch (Throwable $e) { return false; }
    }
    public function real_escape_string(string $s): string {
        return str_replace(['\\', "'", '"', "\0"], ['\\\\', "\\'", '\\"', '\\0'], $s);
    }
    public function close(): bool { return true; }
}

/** Motivo curto da última falha de baseDbConnection (p/ diagnóstico). */
function baseDbUltimoErro(?string $novo = null): string {
    static $erro = '';
    if ($novo !== null) $erro = $novo;
    return $erro;
}

/** Conexão com o banco da base (mysqli, ou PDO como fallback). */
function baseDbConnection(array $installation): mysqli|PmBaseDb|null {
    baseDbUltimoErro('');
    $rootReal = resolveEffectiveMaposRoot(trim((string)($installation['mapos_root_path'] ?? '')));
    if (!$rootReal) { baseDbUltimoErro('caminho_base_nao_encontrado'); return null; }
    $envPath = is_file($rootReal . '/.env') ? $rootReal . '/.env' : ($rootReal . '/application/.env');
    $env = parseDotEnvFile($envPath);
    $cfgPhp = parseMaposConfigPhpFiles($rootReal);
    $host = trim(($env['DB_HOSTNAME'] ?? $env['DB_HOST'] ?? '') ?: ($cfgPhp['db_host'] ?: '127.0.0.1'));
    $name = trim(($env['DB_DATABASE'] ?? $env['DB_NAME'] ?? '') ?: $cfgPhp['db_name']);
    $user = trim(($env['DB_USERNAME'] ?? $env['DB_USER'] ?? '') ?: $cfgPhp['db_user']);
    // Senha "0"/vazia legítima não pode cair p/ o fallback (?: comia).
    $pass = (string)($env['DB_PASSWORD'] ?? $env['DB_PASS'] ?? '');
    if ($pass === '' && !isset($env['DB_PASSWORD']) && !isset($env['DB_PASS'])) $pass = (string)$cfgPhp['db_pass'];
    $port = (int)(($env['DB_PORT'] ?? '') ?: ($cfgPhp['db_port'] ?: '3306'));
    if ($port <= 0) $port = 3306;
    // Host pode vir "localhost:3306" ou caminho de socket (cPanel).
    $socket = '';
    if (str_starts_with($host, '/')) { $socket = $host; $host = 'localhost'; }
    elseif (preg_match('/^(.+):(\d{2,5})$/', $host, $mh)) { $host = $mh[1]; $port = (int)$mh[2]; }
    if ($name === '' || $user === '') { baseDbUltimoErro('env_sem_banco_ou_usuario'); return null; }
    // Variantes do MESMO servidor (v1.6.44): em cPanel, "localhost"
    // (socket) e "127.0.0.1" (TCP) nem sempre aceitam o mesmo
    // usuário; a base conecta de um jeito e o Painel falhava do
    // outro -> 502 no login com a base no ar. Tenta as duas.
    $hosts = [$host];
    if ($host === 'localhost') $hosts[] = '127.0.0.1';
    elseif ($host === '127.0.0.1') $hosts[] = 'localhost';
    $ultimoErro = 'sem_driver_mysql';
    foreach ($hosts as $h) {
        if (extension_loaded('mysqli')) {
            mysqli_report(MYSQLI_REPORT_OFF);
            $conn = @new mysqli($h, $user, $pass, $name, $port, $socket !== '' ? $socket : null);
            if (!$conn->connect_errno) {
                $conn->set_charset('utf8mb4');
                return $conn;
            }
            $ultimoErro = match ((int)$conn->connect_errno) {
                1045 => 'acesso_negado', 1049 => 'banco_nao_existe',
                2002, 2003 => 'host_recusado', 2005 => 'host_nao_resolve',
                default => 'mysqli_' . (int)$conn->connect_errno,
            };
        }
        if (extension_loaded('pdo_mysql')) {
            try {
                $dsn = $socket !== ''
                    ? 'mysql:unix_socket=' . $socket . ';dbname=' . $name . ';charset=utf8mb4'
                    : 'mysql:host=' . $h . ';port=' . $port . ';dbname=' . $name . ';charset=utf8mb4';
                $pdo = new PDO($dsn, $user, $pass,
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
                return new PmBaseDb($pdo);
            } catch (Throwable $e) {
                $msg = $e->getMessage();
                $ultimoErro = str_contains($msg, '1045') ? 'acesso_negado'
                    : (str_contains($msg, '1049') ? 'banco_nao_existe'
                    : (str_contains($msg, '2002') || str_contains($msg, '2003') ? 'host_recusado' : 'pdo_erro'));
            }
        }
        if ($socket !== '') break;
    }
    baseDbUltimoErro($ultimoErro);
    error_log('[Painel Master][base_db] falha motivo=' . $ultimoErro
        . ' host=' . $host . ' porta=' . $port . ' banco=' . $name
        . ' instalacao_id=' . (int)($installation['id'] ?? 0));
    return null;
}

/**
 * Grava na base a configuração de acesso ao Painel (URL + chave nova do
 * módulo). Chamado no deploy/atualização/reativação; a chave antiga é
 * revogada. Sem URL pública configurada, mantém a URL já gravada.
 */
function writeModulePainelConfig(LocalDbAdapter $db, array $installation, string $slug, string $painelUrl = ''): array {
    $rootReal = resolveEffectiveMaposRoot(trim((string)($installation['mapos_root_path'] ?? '')));
    if (!$rootReal) return ['ok' => false, 'warning' => 'Pasta da base não acessível para gravar a configuração do Painel.'];
    $slugSafe = preg_replace('/[^a-z0-9-]/', '-', strtolower($slug));
    $file = $rootReal . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'pm_' . $slugSafe . '_painel.json';
    $existing = is_file($file) ? (json_decode((string)file_get_contents($file), true) ?: []) : [];
    // Fallback final: URL desta requisição (mesma derivação do deploy).
    // Sem isso, reativar módulo após desativar (que apaga este arquivo)
    // regravava painel_url vazio quando public_base_url não está
    // configurada, e a tela do módulo ficava "sem configuração".
    $urlRequisicao = '';
    if (!empty($_SERVER['HTTP_HOST'])) {
        $urlRequisicao = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http')
            . '://' . $_SERVER['HTTP_HOST']
            . rtrim(dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/');
    }
    $url = trim($painelUrl) ?: trim((string)getSetting($db, 'public_base_url', ''))
        ?: trim((string)($existing['painel_url'] ?? '')) ?: $urlRequisicao;
    // Normaliza a URL pública (PDV v1.6.48): URL gravada com
    // /index.php no fim (public_base_url digitada com o arquivo)
    // fazia o módulo chamar /index.php/index.php?api=modulos e o
    // login do caixa caía em "indisponível" (404 sem código).
    $url = (string)preg_replace('/[?#].*$/', '', trim($url));
    while (preg_match('#/index\.php$#i', $url)) $url = (string)preg_replace('#/index\.php$#i', '', $url);
    $url = rtrim($url, '/');
    if ($url === '') {
        // Sem URL não emite chave nova: emitir revogaria a chave que
        // já funciona na base e gravaria configuração inútil.
        return ['ok' => false,
            'warning' => 'URL pública do Painel não configurada: configuração do módulo NÃO regravada (chave anterior preservada). Configure a URL pública do Painel e reimplante o módulo.',
            'url_configurada' => false];
    }
    // 1.6.25m: painel_url http fora de localhost é recusada no deploy
    // (chave não viaja sem criptografia); chave anterior preservada.
    [$urlSegura, $url, $erroUrl] = painelUrlSegura($url);
    if (!$urlSegura) {
        return ['ok' => false,
            'warning' => $erroUrl . ' Configuração do módulo NÃO regravada (chave anterior preservada).',
            'url_configurada' => false];
    }
    // Helper único + deny do cache acompanham toda gravação de config
    // (deploy/atualização/reativação/central passam por aqui).
    $helperRes = installPmPainelHelper($installation);
    $helperWarnings = (array)($helperRes['warnings'] ?? []);
    // App do entregador (2026-12-12): deploy/atualização/reativação
    // do Entregas garante controller curto + pasta /entregador na
    // base — sem isso /entregador/ajax_* dava o 404 da base em
    // hospedagem sem rewrite na pasta. Só este slug; nada mais abre.
    if (in_array(strtolower($slug), ['mapos-entregas', 'mapos-entregas-delivery', 'mapos-delivery'], true)
        && function_exists('installEntregadorAppNaBase')) {
        $appRes = installEntregadorAppNaBase($installation);
        $helperWarnings = array_merge($helperWarnings, (array)($appRes['warnings'] ?? []));
        $helperRes['patched'] = array_merge((array)($helperRes['patched'] ?? []),
            (array)($appRes['patched'] ?? []));
    }
    if (!is_dir(dirname($file))) @mkdir(dirname($file), 0750, true);
    // Chave anterior (p/ restaurar se a gravação falhar: emitir a
    // nova revoga a antiga; arquivo antigo com chave revogada =
    // 401 UNAUTHORIZED em toda chamada do módulo, ex.: login do
    // caixa "indisponível" mesmo com a senha do operador certa).
    $chaveAnteriorId = 0;
    try {
        ensureModuleApiSchema($db);
        $stAnt = $db->prepare('SELECT id FROM ext_module_keys WHERE installation_id = ? AND module_slug = ? AND active = 1 ORDER BY id DESC LIMIT 1');
        $instIdCfg = (int)$installation['id'];
        $stAnt->bind_param('is', $instIdCfg, $slug);
        $stAnt->execute();
        $rowAnt = $stAnt->get_result()->fetch_assoc();
        $chaveAnteriorId = (int)($rowAnt['id'] ?? 0);
        $stAnt->close();
    } catch (Throwable $e) { $chaveAnteriorId = 0; }
    $key = issueModuleInstallationKey($db, (int)$installation['id'], $slug);
    // key_id p/ assinatura HMAC v1 (a chave não viaja nas chamadas).
    $keyIdNovo = 0;
    try {
        $stId = $db->prepare('SELECT id FROM ext_module_keys WHERE installation_id = ? AND module_slug = ? AND active = 1 ORDER BY id DESC LIMIT 1');
        $instIdNovo = (int)$installation['id'];
        $stId->bind_param('is', $instIdNovo, $slug);
        $stId->execute();
        $keyIdNovo = (int)($stId->get_result()->fetch_assoc()['id'] ?? 0);
        $stId->close();
    } catch (Throwable $e) { $keyIdNovo = 0; }
    // base_id/empresa_nome: identificação pública da loja p/ a tela
    // montar o download do APK já identificado (1.8.11m). Não são
    // segredo; a chave continua só server-side.
    $payload = ['painel_url' => $url, 'module_key' => $key, 'key_id' => $keyIdNovo,
        'slug' => $slug, 'base_id' => (int)$installation['id'],
        'empresa_nome' => trim((string)($installation['name'] ?? '')),
        'updated_at' => date('c')];
    $ok = safeWriteFile($file, json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    if ($ok) {
        @chmod($file, 0640);
    } elseif ($chaveAnteriorId > 0) {
        // Gravação falhou: reativa a chave anterior e desativa a
        // nova, p/ a base continuar falando com o Painel.
        try {
            $stRb = $db->prepare('UPDATE ext_module_keys SET active = 0, revoked_at = CURRENT_TIMESTAMP WHERE installation_id = ? AND module_slug = ? AND active = 1 AND id <> ?');
            $stRb->bind_param('isi', $instIdCfg, $slug, $chaveAnteriorId);
            $stRb->execute(); $stRb->close();
            $stRb = $db->prepare('UPDATE ext_module_keys SET active = 1, revoked_at = NULL WHERE id = ?');
            $stRb->bind_param('i', $chaveAnteriorId);
            $stRb->execute(); $stRb->close();
        } catch (Throwable $e) { /* aviso abaixo orienta reimplantar */ }
    }
    $warningFinal = $ok ? implode(' ', $helperWarnings)
        : 'Falha ao gravar configuração do Painel na base (chave anterior preservada quando havia). Confira permissão de escrita em application/cache e reimplante o módulo.';
    return ['ok' => $ok && $helperWarnings === [], 'warning' => $warningFinal,
            'url_configurada' => true,
            'helper_patched' => (array)($helperRes['patched'] ?? [])];
}

function removeModulePainelConfig(array $installation, string $slug): void {
    $rootReal = resolveEffectiveMaposRoot(trim((string)($installation['mapos_root_path'] ?? '')));
    if (!$rootReal) return;
    $slugSafe = preg_replace('/[^a-z0-9-]/', '-', strtolower($slug));
    $file = $rootReal . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'pm_' . $slugSafe . '_painel.json';
    if (is_file($file)) @unlink($file);
}

/** Lock consultivo por registro (conversão/aplicação paralela não duplica). */
function baseDbLock(mysqli|PmBaseDb $conn, string $nome, int $timeoutSeg = 5): bool {
    $nome = mb_substr(preg_replace('/[^A-Za-z0-9_]/', '_', $nome) ?? '', 0, 60);
    $res = @$conn->query("SELECT GET_LOCK('{$nome}', {$timeoutSeg}) AS ok");
    $row = $res ? $res->fetch_assoc() : null;
    return (int)($row['ok'] ?? 0) === 1;
}
function baseDbUnlock(mysqli|PmBaseDb $conn, string $nome): void {
    $nome = mb_substr(preg_replace('/[^A-Za-z0-9_]/', '_', $nome) ?? '', 0, 60);
    @$conn->query("SELECT RELEASE_LOCK('{$nome}')");
}

/** Envia anexo (foto/vídeo da Bancada) para a OS pela APIv2, via Painel. */
function maposApiUploadAnexoOs(LocalDbAdapter $db, array $cfg, array $installation, int $osId, string $filePath, string $fileName): array {
    // Garante token válido (renova se preciso) com uma leitura leve.
    maposApiRequest($db, $cfg, $installation, 'GET', 'os/' . $osId);
    try {
        $st = $db->prepare('SELECT api_token_enc, url, tls_inseguro FROM ext_installations WHERE id = ? LIMIT 1');
    } catch (Throwable $e) {
        $st = $db->prepare('SELECT api_token_enc, url FROM ext_installations WHERE id = ? LIMIT 1');
    }
    $instId = (int)($installation['installation_id'] ?? $installation['id'] ?? 0);
    $st->bind_param('i', $instId);
    $st->execute();
    $row = $st->get_result()->fetch_assoc() ?: [];
    $st->close();
    $token = decryptTokenCfg((string)($row['api_token_enc'] ?? ''), $cfg);
    $base = preg_replace('#/index\.php$#i', '', rtrim((string)($row['url'] ?? $installation['installation_url'] ?? ''), '/'));
    if ($token === '' || $base === '' || !is_file($filePath)) {
        return ['ok' => false, 'status' => 0, 'error' => 'Token/URL da base ou arquivo indisponível.', 'data' => null];
    }
    $ch = curl_init($base . '/index.php/api/v2/os/' . $osId . '/anexos');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 120,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Accept: application/json'],
        CURLOPT_POSTFIELDS => ['arquivo' => new CURLFile($filePath, mime_content_type($filePath) ?: 'application/octet-stream', $fileName)],
    ] + pmCurlTlsOpts(instalacaoTlsInseguro($row)));
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    return ['ok' => $status >= 200 && $status < 300, 'status' => $status,
            'error' => $status >= 200 && $status < 300 ? null : ('HTTP ' . $status),
            'data' => json_decode((string)$raw, true)];
}
