<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: central-tecnica
 * Central Técnica: editor de arquivos do módulo, workbench de API, consultas ao banco do Painel.
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */


function validateFileSyntaxPhp(string $relPath, string $content): array {
    $ext = strtolower(pathinfo($relPath, PATHINFO_EXTENSION));
    if ($ext === 'json') {
        json_decode($content, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return ['ok' => false, 'error' => 'JSON inválido: ' . json_last_error_msg()];
        }
        return ['ok' => true, 'error' => ''];
    }
    if ($ext === 'php') {
        if (trim($content) === '') {
            return ['ok' => false, 'error' => 'Arquivo PHP vazio não permitido.'];
        }
        if (function_exists('token_get_all')) {
            try {
                $tokens = @token_get_all($content);
                $braces = 0;
                $parens = 0;
                $brackets = 0;
                foreach ($tokens as $tok) {
                    if (is_string($tok)) {
                        if ($tok === '{') $braces++;
                        elseif ($tok === '}') $braces--;
                        elseif ($tok === '(') $parens++;
                        elseif ($tok === ')') $parens--;
                        elseif ($tok === '[') $brackets++;
                        elseif ($tok === ']') $brackets--;
                    }
                }
                if ($braces !== 0 || $parens !== 0 || $brackets !== 0) {
                    return ['ok' => false, 'error' => 'Sintaxe PHP com delimitadores desbalanceados ({ }, ( ) ou [ ]).'];
                }
            } catch (Throwable $e) {
                return ['ok' => false, 'error' => 'Erro ao validar tokens PHP: ' . $e->getMessage()];
            }
        }
    }
    return ['ok' => true, 'error' => ''];
}

function ensureModuleEditorWorkspacePhp(string $slug): array {
    $safeSlug = preg_replace('/[^a-z0-9_-]/i', '', $slug);
    $workDir = dirname(__DIR__) . '/storage/modules/' . $safeSlug . '_workspace';
    $origDir = dirname(__DIR__) . '/storage/modules/' . $safeSlug . '_originals';
    $zipPath = dirname(__DIR__) . '/storage/modules/' . $safeSlug . '.zip';
    if (!is_dir($workDir)) @mkdir($workDir, 0750, true);
    if (!is_dir($origDir)) @mkdir($origDir, 0750, true);

    if (is_file($zipPath) && class_exists('ZipArchive')) {
        $existingFiles = listModuleWorkspaceFilesPhp($safeSlug);
        if (empty($existingFiles)) {
            $zip = new ZipArchive();
            if ($zip->open($zipPath) === true) {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $entry = str_replace('\\', '/', (string)$zip->getNameIndex($i));
                    if (str_ends_with($entry, '/') || str_contains($entry, '..')) continue;
                    $parts = explode('/', $entry);
                    if (count($parts) > 1 && ($parts[0] === $safeSlug || str_starts_with($parts[0], $safeSlug . '-'))) {
                        array_shift($parts);
                    }
                    $rel = ltrim(implode('/', $parts), '/');
                    if ($rel === '' || str_contains($rel, '..')) continue;
                    $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
                    if (!in_array($ext, ['php', 'json', 'sql', 'js', 'css', 'md', 'txt', 'html'], true)) continue;
                    $stream = $zip->getFromIndex($i);
                    if ($stream === false) continue;
                    $wTarget = $workDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                    $oTarget = $origDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                    if (!is_dir(dirname($wTarget))) @mkdir(dirname($wTarget), 0750, true);
                    if (!is_dir(dirname($oTarget))) @mkdir(dirname($oTarget), 0750, true);
                    if (!is_file($wTarget)) safeWriteFile($wTarget, $stream);
                    if (!is_file($oTarget)) safeWriteFile($oTarget, $stream);
                }
                $zip->close();
            }
        }
    }
    return ['workDir' => $workDir, 'origDir' => $origDir];
}

function listModuleWorkspaceFilesPhp(string $slug): array {
    $safeSlug = preg_replace('/[^a-z0-9_-]/i', '', $slug);
    $workDir = dirname(__DIR__) . '/storage/modules/' . $safeSlug . '_workspace';
    $origDir = dirname(__DIR__) . '/storage/modules/' . $safeSlug . '_originals';
    if (!is_dir($workDir)) return [];
    $result = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($workDir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $fileInfo) {
        if (!$fileInfo->isFile()) continue;
        $full = $fileInfo->getPathname();
        $rel = ltrim(str_replace('\\', '/', substr($full, strlen($workDir))), '/');
        if ($rel === '' || str_contains($rel, '..')) continue;
        $origPath = $origDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        $curHash = (string)@hash_file('sha256', $full);
        $origHash = is_file($origPath) ? (string)@hash_file('sha256', $origPath) : '';
        $result[] = [
            'path' => $rel,
            'size' => (int)$fileInfo->getSize(),
            'sha256' => $curHash,
            'modified' => ($origHash !== '' && $origHash !== $curHash),
            'has_original' => is_file($origPath),
        ];
    }
    usort($result, function ($a, $b) {
        return strcmp($a['path'], $b['path']);
    });
    return $result;
}

function readModuleWorkspaceFilePhp(string $slug, string $relPath): ?array {
    $safeSlug = preg_replace('/[^a-z0-9_-]/i', '', $slug);
    $cleanRel = ltrim(str_replace(['..', '\\'], ['', '/'], $relPath), '/');
    if ($cleanRel === '') return null;
    $workDir = realpath(dirname(__DIR__) . '/storage/modules/' . $safeSlug . '_workspace');
    if (!$workDir) return null;
    $full = realpath($workDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cleanRel));
    if (!$full || !str_starts_with($full, $workDir . DIRECTORY_SEPARATOR) || !is_file($full)) return null;
    $origPath = dirname(__DIR__) . '/storage/modules/' . $safeSlug . '_originals/' . str_replace('/', DIRECTORY_SEPARATOR, $cleanRel);
    $content = (string)@file_get_contents($full);
    return [
        'path' => $cleanRel,
        'content' => $content,
        'sha256' => hash('sha256', $content),
        'has_original' => is_file($origPath),
        'modified' => is_file($origPath) && hash_file('sha256', $origPath) !== hash('sha256', $content),
    ];
}

function saveModuleWorkspaceFilePhp(string $slug, string $relPath, string $content): array {
    $safeSlug = preg_replace('/[^a-z0-9_-]/i', '', $slug);
    $cleanRel = ltrim(str_replace(['..', '\\'], ['', '/'], $relPath), '/');
    if ($cleanRel === '') return ['ok' => false, 'error' => 'Caminho de arquivo inválido.'];
    $syntax = validateFileSyntaxPhp($cleanRel, $content);
    if (!$syntax['ok']) return $syntax;
    $dirs = ensureModuleEditorWorkspacePhp($safeSlug);
    $target = $dirs['workDir'] . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cleanRel);
    if (!is_dir(dirname($target))) @mkdir(dirname($target), 0750, true);
    if (!safeWriteFile($target, $content)) {
        return ['ok' => false, 'error' => 'Sem permissão para gravar ' . $cleanRel];
    }
    return ['ok' => true, 'sha256' => hash('sha256', $content)];
}

function restoreModuleWorkspaceOriginalPhp(string $slug, string $relPath): array {
    $safeSlug = preg_replace('/[^a-z0-9_-]/i', '', $slug);
    $cleanRel = ltrim(str_replace(['..', '\\'], ['', '/'], $relPath), '/');
    $origPath = dirname(__DIR__) . '/storage/modules/' . $safeSlug . '_originals/' . str_replace('/', DIRECTORY_SEPARATOR, $cleanRel);
    $workPath = dirname(__DIR__) . '/storage/modules/' . $safeSlug . '_workspace/' . str_replace('/', DIRECTORY_SEPARATOR, $cleanRel);
    if (!is_file($origPath)) {
        return ['ok' => false, 'error' => 'Arquivo original base não encontrado para ' . $cleanRel];
    }
    $raw = (string)@file_get_contents($origPath);
    if (!is_dir(dirname($workPath))) @mkdir(dirname($workPath), 0750, true);
    if (!safeWriteFile($workPath, $raw)) {
        return ['ok' => false, 'error' => 'Falha ao restaurar ' . $cleanRel];
    }
    return ['ok' => true, 'sha256' => hash('sha256', $raw)];
}

function fetchOfficialMaposFileFromGitHubPhp(string $repoUrl, string $version, string $relPath): array {
    $cleanRel = ltrim(str_replace(['..', '\\'], ['', '/'], trim($relPath)), '/');
    if ($cleanRel === '' || !preg_match('/^[a-zA-Z0-9_\.\/-]+$/', $cleanRel)) {
        return ['ok' => false, 'error' => 'Caminho de arquivo do MapOS inválido.'];
    }
    $parsed = parseGitHubOwnerRepo($repoUrl);
    $owner = $parsed ? $parsed['owner'] : 'RamonSilva20';
    $repo = $parsed ? $parsed['repo'] : 'mapos';
    $cleanVer = ltrim(trim($version), 'vV');
    $refs = [];
    if ($cleanVer !== '') {
        $refs[] = 'v' . $cleanVer;
        $refs[] = $cleanVer;
    }
    $refs[] = 'master';
    $refs[] = 'main';
    $refs = array_values(array_unique($refs));

    foreach ($refs as $ref) {
        $url = 'https://raw.githubusercontent.com/' . rawurlencode($owner) . '/' . rawurlencode($repo) . '/' . rawurlencode($ref) . '/' . $cleanRel;
        $status = 0;
        $body = '';
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT => 12,
                CURLOPT_USERAGENT => 'PAINEL-Master/' . PAINEL_MASTER_VERSION,
            ] + pmCurlTlsOpts(false));
            $res = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($res !== false) $body = (string)$res;
        } else {
            $ctx = stream_context_create(['http' => ['timeout' => 12, 'header' => "User-Agent: PAINEL-Master/" . PAINEL_MASTER_VERSION . "\r\n"]] + pmStreamTlsOpts(false));
            $res = @file_get_contents($url, false, $ctx);
            if ($res !== false) {
                $status = 200;
                $body = (string)$res;
            }
        }
        if ($status >= 200 && $status < 300 && $body !== '') {
            $syntax = validateFileSyntaxPhp($cleanRel, $body);
            return [
                'ok' => true,
                'owner' => $owner,
                'repo' => $repo,
                'resolvedRef' => $ref,
                'sourceUrl' => $url,
                'relPath' => $cleanRel,
                'content' => $body,
                'sha256' => hash('sha256', $body),
                'sizeBytes' => strlen($body),
                'syntaxOk' => $syntax['ok'],
                'syntaxError' => $syntax['error'],
            ];
        }
    }
    return ['ok' => false, 'error' => 'Arquivo "' . $cleanRel . '" não encontrado no GitHub (' . $owner . '/' . $repo . ' · refs testadas: ' . implode(', ', $refs) . ').'];
}

function restoreOfficialMaposFileFromGitHubPhp(array $instRow, string $repoUrl, string $version, string $relPath): array {
    $rootReal = resolveEffectiveMaposRoot((string)($instRow['mapos_root_path'] ?? ''));
    if (!$rootReal) {
        return ['ok' => false, 'error' => 'Pasta local do MapOS não encontrada no servidor para este ambiente.'];
    }
    $fetched = fetchOfficialMaposFileFromGitHubPhp($repoUrl, $version, $relPath);
    if (!$fetched['ok']) return $fetched;
    if (empty($fetched['syntaxOk'])) {
        return ['ok' => false, 'error' => 'Restauração bloqueada por validação de sintaxe: ' . (string)$fetched['syntaxError']];
    }
    $cleanRel = (string)$fetched['relPath'];
    $destPath = $rootReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cleanRel);
    $destDir = dirname($destPath);
    if (!is_dir($destDir)) @mkdir($destDir, 0755, true);
    $realDir = realpath($destDir);
    if (!$realDir || (!str_starts_with($realDir, $rootReal) && $realDir !== $rootReal)) {
        return ['ok' => false, 'error' => 'Destino fora da raiz do MapOS bloqueado por segurança.'];
    }
    $backupRel = '';
    if (is_file($destPath)) {
        $stamp = date('Ymd_His');
        $bkpPath = $rootReal . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'backups' . DIRECTORY_SEPARATOR . 'mapos-core-github-restore' . DIRECTORY_SEPARATOR . $stamp . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cleanRel);
        if (!is_dir(dirname($bkpPath))) @mkdir(dirname($bkpPath), 0750, true);
        if (!@copy($destPath, $bkpPath)) {
            return ['ok' => false, 'error' => 'Não foi possível criar o backup obrigatório antes da restauração.'];
        }
        $backupRel = 'application/backups/mapos-core-github-restore/' . $stamp . '/' . $cleanRel;
    }
    if (!safeWriteFile($destPath, (string)$fetched['content'])) {
        return ['ok' => false, 'error' => 'Sem permissão de escrita para restaurar ' . $cleanRel];
    }
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($destPath, true);
    }
    $fetched['backupRel'] = $backupRel;
    return $fetched;
}

function runMaposApiWorkbenchRequestPhp(array $instRow, string $appKey, string $method, string $path, string $bodyJson = ''): array {
    $baseUrl = rtrim(trim((string)($instRow['url'] ?? '')), '/');
    if ($baseUrl === '') return ['ok' => false, 'error' => 'URL do ambiente MapOS não informada.'];
    $allowedMethods = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];
    $verb = strtoupper(trim($method));
    if (!in_array($verb, $allowedMethods, true)) $verb = 'GET';
    $cleanPath = '/' . ltrim(trim($path), '/');
    $fullUrl = $baseUrl . $cleanPath;
    $check = validateSafeUrl($fullUrl);
    if (!$check['ok']) return ['ok' => false, 'error' => (string)$check['error']];

    $token = decryptToken((string)($instRow['api_token_enc'] ?? ''), $appKey);
    $headers = ['Accept: application/json', 'User-Agent: PAINEL-Master/' . PAINEL_MASTER_VERSION];
    if ($token !== '') $headers[] = 'Authorization: Bearer ' . $token;
    if ($verb !== 'GET' && trim($bodyJson) !== '') $headers[] = 'Content-Type: application/json';

    $t0 = microtime(true);
    $status = 0;
    $raw = '';
    if (function_exists('curl_init')) {
        $ch = curl_init($fullUrl);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_CUSTOMREQUEST => $verb,
            CURLOPT_HTTPHEADER => $headers,
            
        ];
        if ($verb !== 'GET' && trim($bodyJson) !== '') {
            $opts[CURLOPT_POSTFIELDS] = $bodyJson;
        }
        curl_setopt_array($ch, $opts);
        $res = curl_exec($ch);
        $err = curl_error($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($res === false) {
            return ['ok' => false, 'error' => 'Falha cURL: ' . $err, 'url' => $fullUrl];
        }
        $raw = (string)$res;
    } else {
        return ['ok' => false, 'error' => 'Extensão cURL não disponível no PHP para chamadas customizadas.'];
    }
    $latencyMs = (int)round((microtime(true) - $t0) * 1000);
    return [
        'ok' => $status >= 200 && $status < 400,
        'status' => $status,
        'latencyMs' => $latencyMs,
        'method' => $verb,
        'url' => $fullUrl,
        'body' => substr($raw, 0, 8000),
    ];
}

function listPanelDbTablesPhp(LocalDbAdapter $db, string $driver): array {
    $tables = [];
    if ($driver === 'sqlite') {
        $rows = $db->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name ASC")->fetch_all(MYSQLI_ASSOC);
        foreach ($rows as $r) $tables[] = (string)$r['name'];
    } else {
        $rows = $db->query('SHOW TABLES')->fetch_all(MYSQLI_ASSOC);
        foreach ($rows as $r) {
            $vals = array_values($r);
            if (!empty($vals[0])) $tables[] = (string)$vals[0];
        }
    }
    return $tables;
}

function runPanelDbSelectQueryPhp(LocalDbAdapter $db, string $sql): array {
    $trimmed = trim($sql);
    if ($trimmed === '') return ['ok' => false, 'error' => 'Informe uma consulta SQL de leitura (SELECT, SHOW ou PRAGMA).'];
    if (!preg_match('/^(SELECT|SHOW|PRAGMA|DESCRIBE)\b/i', $trimmed)) {
        return ['ok' => false, 'error' => 'Somente consultas de leitura (SELECT, SHOW, PRAGMA, DESCRIBE) são permitidas no console PHP.'];
    }
    if (preg_match('/;\s*(DROP|DELETE|UPDATE|INSERT|ALTER|TRUNCATE|ATTACH|DETACH)\b/i', $trimmed)) {
        return ['ok' => false, 'error' => 'Comandos destrutivos ou múltiplas instruções não são permitidos.'];
    }
    try {
        $res = $db->query($trimmed);
        $rows = $res->fetch_all(MYSQLI_ASSOC);
        $masked = [];
        foreach (array_slice($rows, 0, 100) as $row) {
            $clean = [];
            foreach ($row as $k => $v) {
                $lk = strtolower((string)$k);
                if (str_contains($lk, 'password') || str_contains($lk, 'token') || str_contains($lk, 'secret') || str_contains($lk, 'hash') || str_contains($lk, '_enc')) {
                    $clean[$k] = $v ? '***[oculto]***' : '';
                } else {
                    $clean[$k] = $v;
                }
            }
            $masked[] = $clean;
        }
        return ['ok' => true, 'rows' => $masked, 'count' => count($rows)];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}
