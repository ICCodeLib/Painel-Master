<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: modulos-instalacao
 * Importação/instalação de módulos e do Core: ZIP, jobs em segundo plano, patches, backup, compatibilidade, guarda de versão.
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */


function parseGitHubOwnerRepo(string $url): ?array {
    $parts = parse_url(trim($url));
    if (!$parts || empty($parts['host'])) return null;
    $host = strtolower($parts['host']);
    if ($host !== 'github.com' && $host !== 'www.github.com') return null;
    $segs = array_values(array_filter(explode('/', trim((string)($parts['path'] ?? ''), '/'))));
    if (count($segs) < 2) return null;
    $owner = $segs[0];
    $repo = preg_replace('/\.git$/i', '', $segs[1]);
    if (!preg_match('/^[a-zA-Z0-9._-]+$/', $owner) || !preg_match('/^[a-zA-Z0-9._-]+$/', $repo)) {
        return null;
    }
    return ['owner' => $owner, 'repo' => $repo];
}

function createAutomaticBackupZip(
    LocalDbAdapter $db,
    array $cfg,
    string $label,
    string $scope,
    string $triggerType,
    ?array $moduleRow,
    ?array $installationRow,
    array $actor
): array {
    $backupDir = dirname(__DIR__) . '/storage/backups';
    if (!is_dir($backupDir)) {
        mkdir($backupDir, 0750, true);
    }

    $uid = 'bkp_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4));
    $fileName = $uid . '.zip';
    $zipPath = $backupDir . '/' . $fileName;

    $summary = ['modulos' => $moduleRow ? 1 : 0];
    $payload = [
        'backup_uid' => $uid,
        'painel_version' => PAINEL_MASTER_VERSION,
        'label' => $label,
        'scope' => $scope,
        'trigger_type' => $triggerType,
        'created_at' => date('c'),
        'created_by' => $actor['email'],
    ];

    if ($moduleRow) {
        $payload['module'] = $moduleRow;
    }

    $originalFilesBackedUp = [];
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Não foi possível criar arquivo de backup .zip em storage/backups/.');
    }

    if ($moduleRow && $installationRow && !empty($installationRow['mapos_root_path'])) {
        $manifest = json_decode($moduleRow['manifest_json'] ?? '{}', true) ?: [];
        $rootReal = realpath($installationRow['mapos_root_path']);
        if ($rootReal && !empty($manifest['codePatches']) && is_array($manifest['codePatches'])) {
            foreach ($manifest['codePatches'] as $patch) {
                $rel = ltrim(str_replace('..', '', (string)($patch['targetFile'] ?? '')), '/');
                if ($rel === '') continue;
                $candidate = realpath($rootReal . '/' . $rel);
                if ($candidate && str_starts_with($candidate, $rootReal . DIRECTORY_SEPARATOR) && is_file($candidate)) {
                    $zip->addFile($candidate, 'original_mapos_files/' . $rel);
                    $originalFilesBackedUp[] = $rel;
                }
            }
        }
    }
    $payload['original_files_backed_up'] = $originalFilesBackedUp;

    if (($scope === 'full' || $scope === 'mapos_apiv2') && $installationRow) {
        $token = decryptTokenCfg($installationRow['api_token_enc'] ?? '', $cfg);
        $baseUrl = rtrim($installationRow['url'], '/');
        $endpoints = ['clientes', 'os', 'produtos', 'servicos', 'lancamentos'];
        $apiData = [];
        foreach ($endpoints as $ep) {
            $res = httpJsonRequest($baseUrl . '/api/v2/' . $ep, $token, 8);
            $rows = [];
            if ($res['ok'] && is_array($res['data'])) {
                $rows = $res['data']['data'] ?? ($res['data']['result'] ?? (array_is_list($res['data']) ? $res['data'] : []));
            }
            $apiData[$ep] = $rows;
            $summary[$ep] = count($rows);
        }
        $payload['mapos_apiv2'] = $apiData;
    }

    $jsonPayload = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $checksum = hash('sha256', $jsonPayload);

    $zip->addFromString('snapshot-data.json', $jsonPayload);
    $zip->addFromString('CHECKSUM.sha256', $checksum . "  snapshot-data.json\n");
    $zip->close();

    $sizeBytes = (int)filesize($zipPath);
    $summaryJson = json_encode($summary, JSON_UNESCAPED_UNICODE);
    $modSlug = $moduleRow['slug'] ?? null;
    $instId = isset($installationRow['id']) ? (int)$installationRow['id'] : null;

    $stmt = $db->prepare(
        'INSERT INTO ext_backups (backup_uid, label, scope, trigger_type, module_slug, installation_id, file_name, size_bytes, checksum_sha256, summary_json, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param(
        'sssssisisss',
        $uid,
        $label,
        $scope,
        $triggerType,
        $modSlug,
        $instId,
        $fileName,
        $sizeBytes,
        $checksum,
        $summaryJson,
        $actor['email']
    );
    $stmt->execute();
    $stmt->close();

    recordAudit($db, 'SUCCESS', 'backup', 'backup.' . $triggerType, 'Backup "' . $label . '" concluído (SHA-256 ' . substr($checksum, 0, 12) . ').', $actor, [
        'backup_uid' => $uid,
        'scope' => $scope,
        'summary' => $summary,
        'original_files' => $originalFilesBackedUp,
    ]);

    return [
        'backup_uid' => $uid,
        'file_name' => $fileName,
        'size_bytes' => $sizeBytes,
        'checksum_sha256' => $checksum,
        'summary' => $summary,
    ];
}

function runModuleMigrationsOnMaposDb(string $rootReal, array $migrations, string $tablePrefix = 'app_'): array {
    $safePrefix = sanitizeMaposTablePrefix($tablePrefix);
    writeMaposTablePrefixConfig($rootReal, $safePrefix);
    if (empty($migrations)) {
        return ['ran' => 0, 'warnings' => [], 'tables' => []];
    }
    $envPath = is_file($rootReal . '/.env') ? $rootReal . '/.env' : ($rootReal . '/application/.env');
    $env = parseDotEnvFile($envPath);
    $cfgPhp = parseMaposConfigPhpFiles($rootReal);

    $dbHost = ($env['DB_HOSTNAME'] ?? $env['DB_HOST'] ?? '') ?: ($cfgPhp['db_host'] ?: '127.0.0.1');
    $dbName = ($env['DB_DATABASE'] ?? $env['DB_NAME'] ?? '') ?: $cfgPhp['db_name'];
    $dbUser = ($env['DB_USERNAME'] ?? $env['DB_USER'] ?? '') ?: $cfgPhp['db_user'];
    $dbPass = ($env['DB_PASSWORD'] ?? $env['DB_PASS'] ?? '') ?: $cfgPhp['db_pass'];
    $dbPort = (int)(($env['DB_PORT'] ?? '') ?: ($cfgPhp['db_port'] ?: '3306'));

    if ($dbName === '' || $dbUser === '') {
        return ['ran' => 0, 'warnings' => ['Credenciais do banco MapOS não detectadas em .env ou application/config/database.php; criação de tabelas pendente.'], 'tables' => []];
    }

    $ran = 0;
    $warnings = [];
    $tablesCreated = [];
    try {
        mysqli_report(MYSQLI_REPORT_OFF);
        $conn = @new mysqli($dbHost, $dbUser, $dbPass, $dbName, $dbPort > 0 ? $dbPort : 3306);
        if ($conn->connect_errno) {
            return ['ran' => 0, 'warnings' => ['Falha ao conectar no banco do MapOS (' . $dbName . '): ' . $conn->connect_error], 'tables' => []];
        }
        $conn->set_charset('utf8mb4');
        $existingTables = [];
        if ($resTables = @$conn->query('SHOW TABLES')) {
            while ($tr = $resTables->fetch_row()) {
                $existingTables[strtolower((string)($tr[0] ?? ''))] = true;
            }
            $resTables->free();
        }
        foreach ($migrations as $mig) {
            $rawSql = trim((string)($mig['upSql'] ?? ''));
            if ($rawSql === '') continue;
            $sql = rewriteSqlTablePrefix($rawSql, $safePrefix);
            if (preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`([^`]+)`/i', $sql, $tm)) {
                foreach ($tm[1] as $tblName) {
                    $tablesCreated[] = $tblName;
                    if (isset($existingTables[strtolower($tblName)])) {
                        $warnings[] = 'Tabela "' . $tblName . '" já existia no banco do MapOS (mantida sem sobrescrever). Se pertencer a outro sistema, altere o prefixo em Sistema.';
                    }
                }
            }
            if (@$conn->multi_query($sql)) {
                do {
                    if ($res = $conn->store_result()) {
                        $res->free();
                    }
                } while ($conn->more_results() && $conn->next_result());
                $ran++;
            } else {
                $warnings[] = 'Tabela ' . ($mig['id'] ?? 'sql') . ': ' . $conn->error;
            }
        }
        $conn->close();
    } catch (Throwable $e) {
        $warnings[] = 'Erro ao criar tabelas no MapOS: ' . $e->getMessage();
    }
    return ['ran' => $ran, 'warnings' => $warnings, 'tables' => array_values(array_unique($tablesCreated))];
}

/**
 * Guarda de colisão com arquivo nativo da base (lição do módulo
 * Relatórios: a base já tem controller Relatorios, por isso a rota do
 * módulo é relatorios_avancado). Lista os arquivos do ZIP (files/) em
 * pastas de código da base (controllers/models/libraries/helpers/
 * core/config) cujo destino JÁ existe e NÃO é deste módulo (sem o
 * slug/marcador dele no conteúdo) — implantar sobrescreveria o arquivo
 * nativo (ou de outro módulo) sem bloqueio. Arquivo do próprio módulo
 * (atualização) traz o slug (ex.: pm_<slug>_painel.json) e passa.
 */
function moduleNativeFileCollisions(string $slug, string $rootReal): array {
    $zipPath = dirname(__DIR__) . '/storage/modules/' . $slug . '.zip';
    if (!is_file($zipPath) || !class_exists('ZipArchive')) return [];
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) return [];
    $markers = array_filter([
        strtolower($slug),
        str_replace('-', '_', strtolower($slug)),
        'mapos_module:' . strtolower($slug),
    ]);
    $collisions = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entryName = str_replace('\\', '/', (string)$zip->getNameIndex($i));
        if (str_ends_with($entryName, '/') || str_contains($entryName, '..')) continue;
        $pos = strpos($entryName, 'files/');
        if ($pos === false) continue;
        $relTarget = ltrim(substr($entryName, $pos + 6), '/');
        if (!preg_match('#^application/(controllers|models|libraries|helpers|core|config)/.+\.php$#i', $relTarget)) continue;
        $destFull = $rootReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relTarget);
        if (!is_file($destFull)) continue;
        $existing = strtolower((string)@file_get_contents($destFull));
        $own = false;
        foreach ($markers as $mk) {
            if ($mk !== '' && str_contains($existing, $mk)) { $own = true; break; }
        }
        if (!$own) {
            // Arquivo já implantado por versão anterior do próprio módulo
            // sem o slug no conteúdo (ex.: Pdv_caixa.php): se o arquivo
            // existente e o do pacote se declaram do Painel Master e
            // declaram a mesma classe, é atualização do módulo, não
            // colisão com nativo (nativo não se declara Painel Master).
            $entryContent = strtolower((string)$zip->getFromIndex($i));
            if ((str_contains($existing, 'painel master') || str_contains($existing, 'edgar meireles'))
                && (str_contains($entryContent, 'painel master') || str_contains($entryContent, 'edgar meireles'))) {
                $cls = strtolower(pathinfo($relTarget, PATHINFO_FILENAME));
                if (preg_match('/class\s+' . preg_quote($cls, '/') . '\b/', $existing)
                    && preg_match('/class\s+' . preg_quote($cls, '/') . '\b/', $entryContent)) {
                    $own = true;
                }
            }
        }
        if (!$own) $collisions[] = $relTarget;
    }
    $zip->close();
    return array_values(array_unique($collisions));
}

/** Tamanho do ZIP do módulo no catálogo (bytes; 0 se não houver). */
function modulePackageSizeBytes(string $slug): int {
    $zipPath = dirname(__DIR__) . '/storage/modules/'
        . preg_replace('/[^a-z0-9-]/', '-', strtolower($slug)) . '.zip';
    clearstatcache(true, $zipPath);
    return is_file($zipPath) ? (int)filesize($zipPath) : 0;
}

/** Arquivos do pacote salvo (files/ do ZIP): caminho relativo => SHA-256. */
function modulePackageFileHashes(string $slug): array {
    // Memo por requisição (1.8.5m): a página de Módulos conferia o
    // mesmo pacote várias vezes (pendências + card de cada base),
    // descompactando e hasheando tudo de novo a cada vez.
    static $memo = [];
    $zipPath = dirname(__DIR__) . '/storage/modules/' . $slug . '.zip';
    $memoKey = $slug . '|' . (is_file($zipPath) ? filesize($zipPath) . ':' . filemtime($zipPath) : 'sem-zip');
    if (isset($memo[$memoKey])) return $memo[$memoKey];
    if (!is_file($zipPath) || !class_exists('ZipArchive')) return $memo[$memoKey] = [];
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) return $memo[$memoKey] = [];
    $out = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entryName = str_replace('\\', '/', (string)$zip->getNameIndex($i));
        if (str_ends_with($entryName, '/') || str_contains($entryName, '..')) continue;
        $pos = strpos($entryName, 'files/');
        if ($pos === false) continue;
        $rel = ltrim(substr($entryName, $pos + 6), '/');
        if ($rel === '') continue;
        $stream = $zip->getFromIndex($i);
        if ($stream !== false) $out[$rel] = hash('sha256', $stream);
    }
    $zip->close();
    ksort($out);
    return $memo[$memoKey] = $out;
}

/**
 * Verificação de implantação (lição TV v1.6.6): confere, por SHA-256,
 * se os arquivos do módulo NA BASE são os do pacote do catálogo.
 * Sem isto o card mostrava "instalado vX" (só o banco) mesmo com view/
 * CSS velhos em disco — layout bagunçado sem nenhum alerta.
 * Retorna ok/total/divergentes[]/ausentes[]/fingerprint (hash do pacote).
 */
function verifyModuleFilesOnBase(string $slug, string $rootReal): array {
    // Cache do resultado (1.8.5m): conferir SHA-256 de todos os
    // arquivos de todos os módulos em todas as bases a cada abertura
    // da página de Módulos custava segundos (medido: ~0,5s por base
    // local, 2x por página — pendências + card). O resultado fica
    // guardado e só é refeito se algo mudar: pacote novo (tamanho/
    // data do ZIP), arquivo da base alterado (tamanho/data/inode via
    // stat, sem ler o conteúdo) ou cache com mais de 5 minutos
    // (teto p/ edição manual no mesmo segundo/tamanho).
    static $memo = [];
    $memoKey = $slug . '|' . $rootReal;
    if (isset($memo[$memoKey])) return $memo[$memoKey];

    $zipPath = dirname(__DIR__) . '/storage/modules/' . $slug . '.zip';
    $cacheFile = dirname(__DIR__) . '/storage/modules/.verify-cache/'
        . sha1($memoKey) . '.json';
    $statKey = null;
    if (is_file($zipPath) && class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) === true) {
            $parts = ['zip:' . filesize($zipPath) . ':' . filemtime($zipPath)];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = str_replace('\\', '/', (string)$zip->getNameIndex($i));
                if (str_ends_with($entryName, '/') || str_contains($entryName, '..')) continue;
                $pos = strpos($entryName, 'files/');
                if ($pos === false) continue;
                $rel = ltrim(substr($entryName, $pos + 6), '/');
                if ($rel === '') continue;
                $st = $zip->statIndex($i);
                $dest = $rootReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                clearstatcache(true, $dest);
                $parts[] = $rel . ':' . (int)($st['size'] ?? 0) . ':' . (int)($st['crc'] ?? 0)
                    . ':' . (is_file($dest)
                        ? filesize($dest) . ':' . filemtime($dest) . ':' . filectime($dest) . ':' . fileinode($dest)
                        : 'ausente');
            }
            $zip->close();
            $statKey = hash('sha256', implode("\n", $parts));
        }
    }
    if ($statKey !== null && is_file($cacheFile)) {
        $cached = json_decode((string)@file_get_contents($cacheFile), true);
        if (is_array($cached) && ($cached['key'] ?? '') === $statKey
            && (int)($cached['ts'] ?? 0) > time() - 300
            && isset($cached['result']) && is_array($cached['result'])) {
            return $memo[$memoKey] = $cached['result'];
        }
    }

    $hashes = modulePackageFileHashes($slug);
    $divergentes = []; $ausentes = [];
    foreach ($hashes as $rel => $hash) {
        $dest = $rootReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        if (!is_file($dest)) { $ausentes[] = $rel; continue; }
        if (!hash_equals($hash, (string)@hash_file('sha256', $dest))) $divergentes[] = $rel;
    }
    $fp = '';
    if (!empty($hashes)) {
        $lines = [];
        foreach ($hashes as $rel => $hash) $lines[] = $rel . ' ' . $hash;
        $fp = substr(hash('sha256', implode("\n", $lines)), 0, 12);
    }
    $result = ['ok' => !empty($hashes) && empty($divergentes) && empty($ausentes),
        'total' => count($hashes), 'divergentes' => $divergentes,
        'ausentes' => $ausentes, 'fingerprint' => $fp];
    if ($statKey !== null) {
        $dir = dirname($cacheFile);
        if (!is_dir($dir)) @mkdir($dir, 0750, true);
        if (is_dir($dir)) {
            $tmp = $cacheFile . '.' . getmypid() . '.tmp';
            if (@file_put_contents($tmp, json_encode(
                ['key' => $statKey, 'ts' => time(), 'result' => $result],
                JSON_UNESCAPED_UNICODE)) !== false) {
                @rename($tmp, $cacheFile);
            }
        }
    }
    return $memo[$memoKey] = $result;
}

function extractModuleFilesToMapos(string $slug, string $rootReal, string $backupBase): array {
    $zipPath = dirname(__DIR__) . '/storage/modules/' . $slug . '.zip';
    if (!is_file($zipPath) || !class_exists('ZipArchive')) {
        return ['copied' => [], 'warnings' => []];
    }
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) {
        return ['copied' => [], 'warnings' => ['Não foi possível abrir o ZIP salvo do módulo em storage/modules/.']];
    }
    $copied = [];
    $warnings = [];
    $info = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entryName = str_replace('\\', '/', (string)$zip->getNameIndex($i));
        if (str_ends_with($entryName, '/') || str_contains($entryName, '..')) continue;
        $pos = strpos($entryName, 'files/');
        if ($pos === false) continue;
        $relTarget = ltrim(substr($entryName, $pos + 6), '/');
        if ($relTarget === '' || str_contains($relTarget, '..')) continue;

        $destFull = $rootReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relTarget);
        $destDir = dirname($destFull);
        if (!is_dir($destDir) && !@mkdir($destDir, 0755, true)) {
            $warnings[] = 'Sem permissão para criar pasta ' . dirname($relTarget);
            continue;
        }
        $realDir = realpath($destDir);
        if (!$realDir || (!str_starts_with($realDir, $rootReal) && $realDir !== $rootReal)) {
            continue;
        }
        if (is_file($destFull)) {
            $bkpDest = $backupBase . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relTarget);
            if (!is_dir(dirname($bkpDest))) {
                @mkdir(dirname($bkpDest), 0750, true);
            }
            @copy($destFull, $bkpDest);
        }
        // O PACOTE vence sempre (lição TV v1.6.6): o _workspace do editor
        // era semeado uma vez e nunca atualizado na importação, então um
        // workspace antigo sobrescrevia silenciosamente view/CSS novos a
        // cada deploy — importar/atualizar não mudava nada na base.
        $stream = $zip->getFromIndex($i);
        if ($stream === false) continue;
        $workspaceOverride = dirname(__DIR__) . '/storage/modules/' . $slug . '_workspace/files/' . str_replace('/', DIRECTORY_SEPARATOR, $relTarget);
        if (is_file($workspaceOverride)
            && !hash_equals(hash('sha256', $stream), (string)@hash_file('sha256', $workspaceOverride))) {
            $info[] = 'Workspace do editor divergente ignorado em ' . $relTarget . ' (vale o pacote importado; reabra o editor para ressincronizar).';
        }
        if (safeWriteFile($destFull, $stream)) {
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($destFull, true);
            }
            clearstatcache(true, $destFull);
            if (!hash_equals(hash('sha256', $stream), (string)@hash_file('sha256', $destFull))) {
                $warnings[] = 'Arquivo gravado divergiu do pacote: ' . $relTarget . ' (cache/permissão da hospedagem?).';
                continue;
            }
            $copied[] = $relTarget;
        } else {
            $warnings[] = 'Falha ao gravar ' . $relTarget . ' (verifique permissão de escrita no FTP).';
        }
    }
    $zip->close();
    return ['copied' => $copied, 'warnings' => $warnings, 'info' => $info];
}

function getPainelCapabilities(): array {
    return [
        'table_prefix_config' => 'Prefixo configurável (app_) para tabelas no banco do MapOS',
        'safe_patch_fallback' => 'Integração resiliente de arquivos com fallback automático',
        'auto_backup_restore' => 'Backup automático SHA-256 antes de instalar/atualizar',
        'module_console' => 'Console de retorno dedicado dentro do card do módulo',
        'theme_dark_light' => 'Suporte a CSS/JS externo compatível com tema claro/escuro e CSP',
        'mapos_extras_menu' => 'Registro automático no menu lateral Extras do MapOS',
        'mapos_apiv2_bridge' => 'Integração com MapOS (.env, banco e APIv2)',
        'backup_auto' => 'Backup automático pré-instalação',
        'db_prefix_app' => 'Prefixo app_ para tabelas',
        'patch_resilient' => 'Patches resilientes com fallback',
        // Nomes que os manifestos atuais declaram (requiredCapabilities):
        // sem estas chaves, modulo integro ganhava aviso falso de
        // "recursos nao reconhecidos" (guia, item 34).
        'extras_menu_injector' => 'Registro automático no menu lateral Extras do MapOS',
        'external_assets_csp' => 'CSS/JS do módulo na base compatível com a CSP e o tema claro/escuro',
        'module_dedicated_screen' => 'Tela própria do módulo na base e visualização integrada no Painel',
        'multi_environment' => 'Várias instalações/bases gerenciadas pelo mesmo Core',
        'public_site_router' => 'Implantação de rota pública do módulo na base (controller público via patches)',
        // Frente C
        'painel_expansions' => 'Expansões do Painel ("target": "painel", tela declarativa no Painel, sem arquivo na base)',
        'module_billing' => 'Faturamento de módulos (preço por módulo, fatura discriminada, baixa manual)',
        'module_security_analysis' => 'Análise estática de segurança do pacote na importação (acessos fora da API do Painel, diff entre versões)',
        'connection_api' => 'API de conexão somente-leitura com chave escopada (instalações, módulos, status, faturamento)',
    ];
}

function resolvePhpModuleTier(array $moduleRow): string {
    $manifest = json_decode((string)($moduleRow['manifest_json'] ?? '{}'), true) ?: [];
    if (!empty($manifest['moduleTier']) && in_array($manifest['moduleTier'], ['core', 'integrador', 'extra'], true)) {
        return (string)$manifest['moduleTier'];
    }
    $slug = strtolower((string)($moduleRow['slug'] ?? ''));
    if ($slug === 'mapos-core-apiv2' || str_starts_with($slug, 'mapos-pagamentos-') || $slug === 'mapos-google-calendar-usuarios' || $slug === 'mapos-site-multiempresas') {
        return 'integrador';
    }
    return 'extra';
}

function appendPhpModuleConsole(LocalDbAdapter $db, int $moduleId, string $level, string $action, string $message, string $env = ''): void {
    try {
        $st = $db->prepare('SELECT console_json FROM ext_modules WHERE id = ? LIMIT 1');
        $st->bind_param('i', $moduleId);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $st->close();
        $entries = [];
        if ($row && !empty($row['console_json'])) {
            $decoded = json_decode((string)$row['console_json'], true);
            if (is_array($decoded)) $entries = $decoded;
        }
        $entries[] = [
            'at' => date('c'),
            'level' => $level,
            'action' => $action,
            'environment' => $env,
            'message' => $message,
        ];
        if (count($entries) > 60) {
            $entries = array_slice($entries, -60);
        }
        $json = json_encode($entries, JSON_UNESCAPED_UNICODE);
        $up = $db->prepare('UPDATE ext_modules SET console_json = ? WHERE id = ?');
        $up->bind_param('si', $json, $moduleId);
        $up->execute();
        $up->close();
    } catch (Throwable $e) {
    }
}

function clearPhpModuleConsole(LocalDbAdapter $db, int $moduleId): void {
    try {
        $empty = '[]';
        $up = $db->prepare('UPDATE ext_modules SET console_json = ? WHERE id = ?');
        $up->bind_param('si', $empty, $moduleId);
        $up->execute();
        $up->close();
    } catch (Throwable $e) {
    }
}

/**
 * Compatibilidade de um modulo com o Core.
 *
 * Contrato: recebe a LINHA do modulo (ext_modules) com manifest_json e
 * readme_md. Por robustez tambem aceita o manifesto ja decodificado
 * (array com slug/version/map... sem manifest_json) e um README avulso
 * no 2o argumento — a tela ja chamou assim e o manifesto/README chegavam
 * vazios, gerando avisos falsos ("README.md ausente", "Sem tela
 * propria") em modulo integro (guia, item 34).
 *
 * Retorna status compatible|warning|incompatible (verde/amarelo/
 * vermelho — item 12), 'compatible' booleano (false so em
 * incompatible) e checks com severity ok|warning|error. Aviso so
 * quando realmente faltar: README/tela/recursos sao warning, nunca
 * erro; erro so versao do Core/PHP abaixo do minimo.
 */
function evaluatePhpModuleCompatibility(array $moduleRow, ?string $readmeMd = null): array {
    if (isset($moduleRow['manifest_json'])) {
        $manifest = json_decode((string)$moduleRow['manifest_json'], true) ?: [];
    } else {
        // Manifesto decodificado passado direto (chamada legada da tela).
        $manifest = $moduleRow;
    }
    $readme = $readmeMd ?? (string)($moduleRow['readme_md'] ?? '');
    $caps = getPainelCapabilities();
    $checks = [];
    $hasError = false;
    $hasWarn = false;

    $minPanel = (string)($manifest['minPanelVersion'] ?? ($manifest['compatibility']['panelMin'] ?? '1.0.0'));
    $versaoPainel = painelVersaoInstalada();
    $panelOk = version_compare($versaoPainel, $minPanel, '>=');
    if (!$panelOk) $hasError = true;
    $checks[] = [
        'label' => 'Versão do Módulo Core (PAINEL Master)',
        'ok' => $panelOk,
        'severity' => $panelOk ? 'ok' : 'error',
        'detail' => $panelOk
            ? 'PAINEL Master v' . $versaoPainel . ' atende o mínimo v' . $minPanel
            : 'Requer PAINEL Master v' . $minPanel . ' ou superior (atual: v' . PAINEL_MASTER_VERSION . ')',
    ];

    $minPhp = (string)($manifest['minPhpVersion'] ?? PAINEL_MIN_PHP_VERSION);
    $phpOk = version_compare(PHP_VERSION, $minPhp, '>=');
    if (!$phpOk) $hasError = true;
    $checks[] = [
        'label' => 'Versão do PHP',
        'ok' => $phpOk,
        'severity' => $phpOk ? 'ok' : 'error',
        'detail' => $phpOk
            ? 'PHP ' . PHP_VERSION . ' atende o mínimo ' . $minPhp . ' do módulo'
            : 'Módulo requer PHP ' . $minPhp . ' ou superior (atual: ' . PHP_VERSION . ')',
    ];

    $reqCaps = is_array($manifest['requiredCapabilities'] ?? null) ? $manifest['requiredCapabilities'] : [];
    $missing = [];
    foreach ($reqCaps as $capKey) {
        if (!isset($caps[(string)$capKey])) {
            $missing[] = (string)$capKey;
        }
    }
    $capsOk = empty($missing);
    if (!$capsOk) $hasWarn = true;
    $checks[] = [
        'label' => 'Recursos fornecidos pelo painel',
        'ok' => $capsOk,
        'severity' => $capsOk ? 'ok' : 'warning',
        'detail' => $capsOk
            ? (empty($reqCaps) ? 'Compatibilidade retroativa v1.0 validada.' : count($reqCaps) . ' recurso(s) exigido(s) presentes no Core v' . $versaoPainel . '.')
            : 'Recursos não reconhecidos: ' . implode(', ', $missing),
    ];

    $hasReadme = trim($readme) !== '';
    if (!$hasReadme) $hasWarn = true;
    $checks[] = [
        'label' => 'Documentação (README.md)',
        'ok' => $hasReadme,
        'severity' => $hasReadme ? 'ok' : 'warning',
        'detail' => $hasReadme ? 'Documentação incluída no pacote.' : 'README.md ausente no pacote.',
    ];

    $route = trim((string)($manifest['maposRoute'] ?? (is_array($manifest['extraMenu'] ?? null) ? ($manifest['extraMenu']['route'] ?? '') : '')));
    // Normaliza "/index.php/pedidos" -> "pedidos" (sem duplicar index.php).
    $route = ltrim((string)preg_replace('#^/?index\.php/#i', '', ltrim($route, '/')), '/');
    $noMenu = moduleDeclaresNoExtrasMenu($manifest);
    $isPainelExpansion = moduleTargetIsPainel($manifest);
    $screenOk = $route !== '' || $noMenu || $isPainelExpansion;
    if (!$screenOk) $hasWarn = true;
    $checks[] = [
        'label' => $isPainelExpansion ? 'Tela no Painel (expansão)' : 'Tela e Menu no MapOS',
        'ok' => $screenOk,
        'severity' => $screenOk ? 'ok' : 'warning',
        'detail' => $isPainelExpansion
            ? 'Expansão do Painel ("target": "painel"): tela declarativa em Módulos → Expansões do Painel, sem arquivo na base.'
            : ($noMenu
                ? 'Sem item no menu Extras ("extraMenu": false)' . ($route !== '' ? '; rota /index.php/' . $route . ' mantida (dados/compatibilidade).' : '.')
                : ($route !== '' ? 'Acessível em Extras → /index.php/' . $route : 'Sem tela própria declarada (somente integração interna).')),
    ];

    $status = $hasError ? 'incompatible' : ($hasWarn ? 'warning' : 'compatible');
    return [
        'status' => $status,
        'compatible' => $status !== 'incompatible',
        'checks' => $checks,
    ];
}
function resolveEffectiveMaposRoot(string $savedPath): ?string {
    $candidates = [];
    if (trim($savedPath) !== '') {
        $candidates[] = trim($savedPath);
    }
    $parent = dirname(dirname(__DIR__));
    $candidates[] = $parent;
    if (!empty($_SERVER['DOCUMENT_ROOT'])) {
        $candidates[] = (string)$_SERVER['DOCUMENT_ROOT'];
    }
    foreach ($candidates as $cand) {
        $real = @realpath($cand);
        if ($real && is_dir($real) && is_dir($real . DIRECTORY_SEPARATOR . 'application')) {
            return $real;
        }
    }
    return ($savedPath !== '' && @realpath($savedPath) && is_dir((string)@realpath($savedPath))) ? (string)@realpath($savedPath) : null;
}

function resolveMaposTargetFile(string $rootReal, string $rel, array $fallbacks = []): ?array {
    $tryList = [$rel];
    foreach ($fallbacks as $fb) {
        $cleanFb = ltrim(str_replace(['..', '\\'], ['', '/'], (string)$fb), '/');
        if ($cleanFb !== '' && !in_array($cleanFb, $tryList, true)) {
            $tryList[] = $cleanFb;
        }
    }
    $lower = strtolower($rel);
    if (str_ends_with($lower, 'editaros.php') || str_ends_with($lower, 'visualizaros.php')) {
        foreach (['application/views/os/visualizarOs.php', 'application/views/os/editarOs.php', 'application/views/os/os.php', 'application/views/tema/rodape.php'] as $eq) {
            if (!in_array($eq, $tryList, true)) $tryList[] = $eq;
        }
    } elseif (str_ends_with($lower, 'topo.php')) {
        foreach (['application/views/tema/rodape.php', 'application/views/tema/menu.php'] as $eq) {
            if (!in_array($eq, $tryList, true)) $tryList[] = $eq;
        }
    }

    foreach ($tryList as $candidateRel) {
        $full = $rootReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $candidateRel);
        $real = @realpath($full);
        if ($real && str_starts_with($real, $rootReal . DIRECTORY_SEPARATOR) && is_file($real)) {
            return ['rel' => $candidateRel, 'real' => $real, 'usedFallback' => ($candidateRel !== $rel)];
        }
        // Case-insensitive match inside the target directory
        $dir = dirname($full);
        $base = strtolower(basename($full));
        if (is_dir($dir)) {
            $items = @scandir($dir);
            if (is_array($items)) {
                foreach ($items as $item) {
                    if (strtolower($item) === $base && is_file($dir . DIRECTORY_SEPARATOR . $item)) {
                        $ciReal = @realpath($dir . DIRECTORY_SEPARATOR . $item);
                        if ($ciReal && str_starts_with($ciReal, $rootReal . DIRECTORY_SEPARATOR)) {
                            $resolvedRel = ltrim(str_replace('\\', '/', substr($ciReal, strlen($rootReal))), '/');
                            return ['rel' => $resolvedRel, 'real' => $ciReal, 'usedFallback' => ($resolvedRel !== $rel)];
                        }
                    }
                }
            }
        }
    }
    return null;
}

function sanitizeJsonBomAndCommas(string $raw): string {
    $s = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
    $s = preg_replace('/,\s*([}\]])/', '$1', $s) ?? $s;
    return trim($s);
}

/**
 * Ordem de atualização (regra do Edgar, 1.6.20m): ao atualizar o Painel
 * junto com módulos, o Painel/Core SEMPRE primeiro e os módulos depois,
 * em sequência um a um — nunca módulo antes do Core, independente da
 * ordem dos arquivos no pacote/seleção. Se o Core falhar, módulo
 * compatível com o Core que ficou instalado instala mesmo assim (aviso
 * amarelo); só bloqueia o que exigir Core mais novo (minPanelVersion).
 *
 * Expande pacotes únicos (ZIP com ZIPs dentro, recursivo) numa fila
 * plana e ordena: Core primeiro, depois módulos/pacotes, desconhecidos
 * por último (ordem original mantida dentro de cada grupo). Retorna
 * ['items' => [['path','name','from','type','label']...], 'tmpDir' => ?string];
 * quem chama apaga o tmpDir ao terminar (importCleanupExpanded()).
 */
function importExpandAndOrderUploads(array $uploadFiles): array {
    $items = [];
    $tmpDir = null;
    $expand = static function (string $path, string $name, string $from, int $depth) use (&$expand, &$items, &$tmpDir): void {
        $inner = ($depth < 3) ? importBundleInnerZips($path) : null;
        if ($inner === null) {
            $items[] = ['path' => $path, 'name' => $name, 'from' => $from];
            return;
        }
        if ($tmpDir === null) {
            $tmpDir = dirname(__DIR__) . '/storage/tmp_import_' . bin2hex(random_bytes(4));
            @mkdir($tmpDir, 0750, true);
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            $items[] = ['path' => $path, 'name' => $name, 'from' => $from];
            return;
        }
        foreach ($inner as $iz) {
            $bin = $zip->getFromIndex($iz['index']);
            if ($bin === false) continue;
            $tmpFile = $tmpDir . '/' . bin2hex(random_bytes(3)) . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $iz['name']);
            if (@file_put_contents($tmpFile, $bin) === false) continue;
            $expand($tmpFile, $iz['name'], $from !== '' ? $from : $name, $depth + 1);
        }
        $zip->close();
    };
    foreach ($uploadFiles as $up) {
        $expand((string)$up['path'], (string)$up['name'], '', 0);
    }
    foreach ($items as &$it) {
        $identified = identifyImportPackage((string)$it['path']);
        $it['type'] = (string)($identified['type'] ?? 'unknown');
        $it['label'] = (string)($identified['detail'] ?? '');
    }
    unset($it);
    // Core primeiro; módulos/pacotes depois, um a um; desconhecido no fim.
    $rank = static fn(array $it): int => $it['type'] === 'core' ? 0 : ($it['type'] === 'unknown' ? 2 : 1);
    usort($items, static fn(array $a, array $b): int => $rank($a) <=> $rank($b));
    return ['items' => $items, 'tmpDir' => $tmpDir];
}

/** minPanelVersion declarada no manifesto do ZIP ('' se não houver manifesto). */
function importModuleMinPanelVersion(string $zipPath): string {
    if (!class_exists('ZipArchive') || !is_file($zipPath)) return '';
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) return '';
    $manifestRaw = null;
    $manifestPath = '';
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $rawName = str_replace('\\', '/', (string)$zip->getNameIndex($i));
        $lower = strtolower($rawName);
        if ($lower === 'mapos-module.json' || str_ends_with($lower, '/mapos-module.json')
            || $lower === 'module.json' || str_ends_with($lower, '/module.json')) {
            if ($manifestPath === '' || strlen($rawName) < strlen($manifestPath)) {
                $manifestRaw = (string)$zip->getFromIndex($i);
                $manifestPath = $rawName;
            }
        }
    }
    $zip->close();
    if ($manifestRaw === null) {
        $baseSite = function_exists('siteBaseInfoFromZip')
            ? siteBaseInfoFromZip($zipPath) : null;
        return $baseSite['min_panel_version'] ?? '';
    }
    $manifest = json_decode(sanitizeJsonBomAndCommas($manifestRaw), true);
    if (!is_array($manifest)) return '';
    return trim((string)($manifest['minPanelVersion'] ?? ($manifest['compatibility']['panelMin'] ?? '')));
}

/**
 * Se o Painel não atualizou (ajuste do Edgar, 1.6.20m): módulo compatível
 * com o Core que ficou instalado instala mesmo assim; só bloqueia o que
 * exigir Core mais novo. Retorna a causa do bloqueio ou '' se compatível.
 */
function importModuleBlockedByPanelVersion(string $zipPath): string {
    $minPanel = importModuleMinPanelVersion($zipPath);
    $versaoPainel = painelVersaoInstalada();
    if ($minPanel === '' || version_compare($versaoPainel, $minPanel, '>=')) return '';
    return 'exige Painel v' . $minPanel . ' ou superior (atual: v' . $versaoPainel . ')';
}

/** ZIPs internos de um pacote único (sem manifesto próprio); null se não for pacote. */
function importBundleInnerZips(string $zipPath): ?array {
    if (!class_exists('ZipArchive') || !is_file($zipPath)) return null;
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) return null;
    // ZIP do Painel nunca é pacote, mesmo com .zip interno de build.
    if (importZipCoreInfo($zip) !== null) { $zip->close(); return null; }
    $hasManifest = false;
    $innerZips = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $rawName = str_replace('\\', '/', (string)$zip->getNameIndex($i));
        if (str_ends_with($rawName, '/') || str_starts_with($rawName, '__MACOSX/') || str_contains($rawName, '/__MACOSX/') || str_ends_with($rawName, '.DS_Store')) continue;
        $lower = strtolower($rawName);
        if (str_ends_with($lower, '.zip') && !str_contains($lower, 'repositorios-github/')) {
            $innerZips[] = ['index' => $i, 'name' => basename($rawName)];
        }
        if ($lower === 'mapos-module.json' || str_ends_with($lower, '/mapos-module.json')
            || $lower === 'module.json' || str_ends_with($lower, '/module.json')) {
            $hasManifest = true;
        }
    }
    $zip->close();
    return (!$hasManifest && !empty($innerZips)) ? $innerZips : null;
}

/** Apaga a pasta temporária da expansão de pacote (só a nossa, em storage/). */
function importCleanupExpanded(?string $tmpDir): void {
    if ($tmpDir === null || $tmpDir === '') return;
    $base = realpath(dirname(__DIR__) . '/storage');
    $real = realpath($tmpDir);
    if (!$base || !$real || !str_starts_with($real, $base . DIRECTORY_SEPARATOR)
        || !str_starts_with(basename($real), 'tmp_import_')) return;
    foreach (glob($real . '/*') ?: [] as $f) {
        if (is_file($f)) @unlink($f);
    }
    @rmdir($real);
}

/**
 * Instalação/atualização que NÃO cancela ao perder a conexão ou fechar
 * a tela (regra do Edgar, 1.6.21m).
 *
 * A leva (importação de Core/módulos, pacote único/múltiplo, aplicar
 * nas bases pelo modal e instalar em bases) vira uma FILA PERSISTIDA
 * em storage/install-jobs/<id>/job.json, com os ZIPs copiados para
 * dentro da pasta da leva. A requisição que envia responde na hora
 * (redirect) e o processamento segue desacoplado dela
 * (ignore_user_abort + flush/fastcgi_finish_request quando houver).
 * Sem daemon garantido na hospedagem (cPanel): se o servidor matar o
 * processo no meio, o estado por item já está gravado e a leva RETOMA
 * sozinha no próximo acesso à tela de Módulos (poll de status), sem
 * duplicar o que já instalou (item concluído é pulado; item interrompido
 * no meio é refeito — importação/deploy são idempotentes e a guarda de
 * versão continua valendo). Trava única (flock) impede duas levas
 * simultâneas: leva nova entra na fila e roda depois, em sequência.
 * Ordem preservada: Painel primeiro, módulos em sequência; módulo
 * compatível instala mesmo se o Painel falhar (1.6.20m).
 */
function installJobsDir(): string {
    $dir = dirname(__DIR__) . '/storage/install-jobs';
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    if (is_dir($dir)) {
        if (!is_file($dir . '/.htaccess')) {
            @file_put_contents($dir . '/.htaccess', "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
        }
        if (!is_file($dir . '/index.php')) {
            @file_put_contents($dir . '/index.php', "<?php\nhttp_response_code(403);\nexit('403 Forbidden - Acesso restrito.');\n");
        }
    }
    return $dir;
}

function installJobPath(string $id): string {
    return installJobsDir() . '/' . preg_replace('/[^a-zA-Z0-9_-]/', '', $id) . '/job.json';
}

function installJobSave(array $job): void {
    $path = installJobPath((string)$job['id']);
    if (!is_dir(dirname($path))) @mkdir(dirname($path), 0750, true);
    $job['updated_at'] = date('c');
    $tmp = $path . '.tmp' . getmypid();
    if (@file_put_contents($tmp, json_encode($job, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX) !== false) {
        @rename($tmp, $path);
    }
}

function installJobLoad(string $id): ?array {
    $path = installJobPath($id);
    if (!is_file($path)) return null;
    $job = json_decode((string)@file_get_contents($path), true);
    return is_array($job) && !empty($job['id']) ? $job : null;
}

/** Todas as levas, mais antiga primeiro. */
function installJobsAll(): array {
    $jobs = [];
    foreach (glob(installJobsDir() . '/*/job.json') ?: [] as $f) {
        $job = json_decode((string)@file_get_contents($f), true);
        if (is_array($job) && !empty($job['id'])) $jobs[] = $job;
    }
    usort($jobs, static fn(array $a, array $b): int => strcmp((string)($a['created_at'] ?? ''), (string)($b['created_at'] ?? '')));
    return $jobs;
}

function installJobLatest(): ?array {
    $jobs = installJobsAll();
    return $jobs ? $jobs[count($jobs) - 1] : null;
}

function installJobIncomplete(): ?array {
    foreach (installJobsAll() as $job) {
        if (($job['status'] ?? '') !== 'done') return $job;
    }
    return null;
}

function installJobLog(array &$job, string $level, string $message): void {
    $job['log'][] = ['at' => date('H:i:s'), 'ts' => time(), 'level' => $level, 'message' => $message];
    if (count($job['log']) > 500) $job['log'] = array_slice($job['log'], -500);
    installJobSave($job);
}

/**
 * Histórico completo do Console de Importação (1.8.23m): junta os
 * registros da sessão com o log de TODAS as levas retidas no servidor
 * (antes só a última leva entrava, cortada em 40 — as anteriores
 * sumiam da tela). Retorna do mais antigo p/ o mais recente; a tela
 * inverte (recentes no topo). $clearedJobIds são as levas já limpas
 * pelo botão Limpar. Teto de exibição $limit (mais recentes) p/ a
 * página não pesar; retenção em disco continua installJobsPrune()
 * (10 levas concluídas) + 500 registros por leva/sessão.
 */
function importConsoleHistory(array $sessionEntries, array $jobs, array $clearedJobIds = [], int $limit = 500): array {
    $cleared = array_fill_keys(array_map('strval', $clearedJobIds), true);
    $all = [];
    $seq = 0;
    // Sessão antiga (sem ts) entra como a mais antiga; com ts, ordena
    // no lugar certo entre as levas.
    foreach ($sessionEntries as $e) {
        if (!is_array($e) || !isset($e['message'])) continue;
        $ts = (int)($e['ts'] ?? 0);
        $all[] = ['at' => (string)($e['at'] ?? ''), 'dia' => $ts > 0 ? date('d/m', $ts) : '',
            'level' => (string)($e['level'] ?? 'INFO'), 'message' => (string)$e['message'],
            '_ts' => $ts, '_seq' => $seq++];
    }
    foreach ($jobs as $job) {
        if (!is_array($job) || isset($cleared[(string)($job['id'] ?? '')])) continue;
        // Log antigo sem ts: ancora no início da leva (data certa;
        // a hora exibida continua a gravada em 'at').
        $base = strtotime((string)($job['created_at'] ?? '')) ?: 0;
        foreach ((array)($job['log'] ?? []) as $e) {
            if (!is_array($e) || !isset($e['message'])) continue;
            $ts = (int)($e['ts'] ?? 0);
            $all[] = ['at' => (string)($e['at'] ?? ''), 'dia' => ($ts > 0 || $base > 0) ? date('d/m', $ts > 0 ? $ts : $base) : '',
                'level' => (string)($e['level'] ?? 'INFO'), 'message' => (string)$e['message'],
                '_ts' => $ts > 0 ? $ts : $base, '_seq' => $seq++];
        }
    }
    usort($all, static fn(array $a, array $b): int => ($a['_ts'] <=> $b['_ts']) ?: ($a['_seq'] <=> $b['_seq']));
    if ($limit > 0 && count($all) > $limit) $all = array_slice($all, -$limit);
    foreach ($all as &$e) unset($e['_ts'], $e['_seq']);
    unset($e);
    return $all;
}

/** Progresso [concluídos, total] contando done+error como concluídos. */
function installJobProgress(array $job): array {
    $done = 0;
    foreach ((array)($job['items'] ?? []) as $it) {
        if (in_array((string)($it['status'] ?? ''), ['done', 'error'], true)) $done++;
    }
    return [$done, count((array)($job['items'] ?? []))];
}


/** Passo atual da leva p/ rodapé fixo: importando/instalando/extraindo/validando + arquivos. */
function installJobStep(array &$job, string $step, string $label, string $file = '', int $filesTotal = 0): void {
    $job['step'] = $step; $job['step_label'] = $label;
    if ($file !== '') $job['current_file'] = $file;
    if ($filesTotal > 0) $job['files_total'] = $filesTotal;
    [$done, $total] = installJobProgress($job);
    $job['files_done'] = $done; $job['items_total'] = $total;
    $job['updated_at'] = date('c');
    installJobSave($job);
}
function installJobZipFiles(string $zipPath): int {
    if (!is_file($zipPath) || !class_exists('ZipArchive')) return 0;
    $z = new ZipArchive(); if ($z->open($zipPath) !== true) return 0;
    $n = 0; for ($i=0;$i<$z->numFiles;$i++){ $name=(string)$z->getNameIndex($i); if($name!=='' && !str_ends_with($name,'/')) $n++; }
    $z->close(); return $n;
}

/** Rótulo curto do item em andamento/próximo da leva (andamento na tela). */
function installJobCurrentLabel(array $job): string {
    foreach ((array)($job['items'] ?? []) as $it) {
        if (($it['status'] ?? '') !== 'running') continue;
        $name = trim((string)($it['name'] ?? $it['label'] ?? ''));
        $inst = trim((string)($it['inst_name'] ?? ''));
        if ($name !== '' && $inst !== '') return $name . ' em ' . $inst;
        return $name;
    }
    return '';
}

/**
 * Plano de instalação em várias bases de uma vez (1.8.24m): combina os
 * módulos e as bases marcados (inclusive base sem nenhum módulo),
 * base por base e dependência antes do dependente, pulando o que já
 * está na mesma versão (ou mais novo) na base. Retorna
 * ['items' => itens da fila, 'skipped' => quantos já estavam ok].
 */
function bulkInstallPlan(array $modules, array $bases, array $deployments): array {
    $mods = array_values(array_filter($modules, static fn(array $m): bool => !moduleTargetIsPainel($m)));
    usort($mods, static function (array $a, array $b): int {
        $d = count(moduleRequiredSlugs($a)) <=> count(moduleRequiredSlugs($b));
        return $d !== 0 ? $d : strcmp(moduleDisplayName($a), moduleDisplayName($b));
    });
    $installed = [];
    foreach ($deployments as $d) {
        if (($d['status'] ?? 'active') === 'active') {
            $installed[(int)$d['module_id'] . '#' . (int)$d['installation_id']] = (string)($d['installed_version'] ?? '');
        }
    }
    $items = [];
    $skipped = 0;
    foreach ($bases as $base) {
        foreach ($mods as $mod) {
            $key = (int)$mod['id'] . '#' . (int)$base['id'];
            $current = $installed[$key] ?? null;
            if ($current !== null && !moduleCatalogVersionIsNewer((string)$mod['version'], $current)) {
                $skipped++;
                continue;
            }
            $items[] = [
                'kind' => 'apply',
                'apply_kind' => $current === null ? 'install' : 'update',
                'slug' => (string)$mod['slug'],
                'name' => moduleDisplayName($mod),
                'version' => (string)$mod['version'],
                'installation_id' => (int)$base['id'],
                'inst_name' => (string)$base['name'],
            ];
        }
    }
    return ['items' => $items, 'skipped' => $skipped];
}

/**
 * Cria a leva persistida. Itens de importação trazem 'source' (caminho
 * do ZIP enviado/expandido): o arquivo é COPIADO para a pasta da leva,
 * para a retomada não depender do upload temporário da requisição.
 * Retorna a leva ou null se não deu para persistir (pasta sem escrita).
 */
function installJobCreate(string $kind, array $user, array $items, array $extra = []): ?array {
    $id = date('YmdHis') . '-' . bin2hex(random_bytes(4));
    $dir = installJobsDir() . '/' . $id;
    if (!@mkdir($dir, 0750, true) && !is_dir($dir)) return null;
    foreach ($items as $i => &$it) {
        $it['status'] = 'pending';
        $it['message'] = '';
        if (!empty($it['source'])) {
            $file = 'item' . ($i + 1) . '.zip';
            if (!@copy((string)$it['source'], $dir . '/' . $file)) {
                return null;
            }
            $it['file'] = $file;
            unset($it['source']);
        }
    }
    unset($it);
    $job = array_merge([
        'id' => $id,
        'kind' => $kind,
        'status' => 'queued',
        'created_at' => date('c'),
        'updated_at' => date('c'),
        'started_at' => '',
        'finished_at' => '',
        'user' => [
            'id' => (int)($user['id'] ?? 0),
            'name' => (string)($user['name'] ?? ''),
            'email' => (string)($user['email'] ?? ''),
            'role' => (string)($user['role'] ?? ''),
        ],
        'items' => $items,
        'log' => [],
        'pending_base_updates' => [],
        'pending_delivered' => false,
        'core_failed' => '',
        'has_error' => false,
        'has_warn' => false,
        'summary' => '',
        'result_type' => '',
        'painel_url' => '',
        'return_url' => 'index.php?page=modules#import-area',
    ], $extra);
    installJobSave($job);
    if (!is_file(installJobPath($id))) return null;
    installJobsPrune();
    return $job;
}

/** Mantém as 10 levas concluídas mais recentes; nunca apaga incompleta. */
function installJobsPrune(): void {
    $done = array_values(array_filter(installJobsAll(), static fn(array $j): bool => ($j['status'] ?? '') === 'done'));
    if (count($done) <= 10) return;
    foreach (array_slice($done, 0, count($done) - 10) as $old) {
        $dir = installJobsDir() . '/' . preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$old['id']);
        foreach (glob($dir . '/*') ?: [] as $f) {
            if (is_file($f)) @unlink($f);
        }
        @rmdir($dir);
    }
}

/** Reenfileira itens com erro/interrompidos p/ retomar sem duplicar. */
function installJobRequeue(string $id): ?array {
    $job = installJobLoad($id);
    if (!$job) return null;
    $requeued = 0;
    foreach ($job['items'] as &$it) {
        if (in_array((string)($it['status'] ?? ''), ['error', 'running'], true)) {
            $it['status'] = 'pending';
            $it['message'] = '';
            $requeued++;
        }
    }
    unset($it);
    if ($requeued === 0) return $job;
    $job['status'] = 'queued';
    $job['finished_at'] = '';
    $job['has_error'] = false;
    installJobLog($job, 'INFO', 'Retomando a leva: ' . $requeued . ' item(ns) que faltou(aram); o que já instalou não é duplicado.');
    return $job;
}

function installJobMergePending(array &$job, array $pending): void {
    if (empty($pending)) return;
    $merged = [];
    foreach (array_merge((array)($job['pending_base_updates'] ?? []), $pending) as $pr) {
        $merged[($pr['slug'] ?? '') . '#' . ($pr['installation_id'] ?? '')] = $pr;
    }
    $merged = array_values($merged);
    usort($merged, static function ($a, $b) {
        $ka = (($a['kind'] ?? 'update') === 'update') ? 0 : 1;
        $kb = (($b['kind'] ?? 'update') === 'update') ? 0 : 1;
        if ($ka !== $kb) return $ka <=> $kb;
        if ((int)($a['installation_id'] ?? 0) !== (int)($b['installation_id'] ?? 0)) {
            return (int)($a['installation_id'] ?? 0) <=> (int)($b['installation_id'] ?? 0);
        }
        $d = count($a['requires'] ?? []) <=> count($b['requires'] ?? []);
        return $d !== 0 ? $d : strcmp((string)($a['slug'] ?? ''), (string)($b['slug'] ?? ''));
    });
    $job['pending_base_updates'] = $merged;
    $job['pending_delivered'] = false;
}

/** Processa 1 item de importação (Core/módulo). Retorna [ok, mensagem]. */
function installJobProcessImportItem(LocalDbAdapter $db, array $cfg, array &$job, array $item, int $moduleSeq, int $moduleTotal): array {
    $user = (array)$job['user'];
    $zipFilePath = installJobsDir() . '/' . $job['id'] . '/' . basename((string)($item['file'] ?? ''));
    $origName = (string)($item['name'] ?? basename($zipFilePath));
    $type = (string)($item['type'] ?? 'unknown');
    if (!is_file($zipFilePath)) {
        return [false, $origName . ': arquivo da leva não encontrado no servidor. Importe de novo.'];
    }
    if (($job['core_failed'] ?? '') !== '' && $type !== 'core') {
        $blocked = importModuleBlockedByPanelVersion($zipFilePath);
        if ($blocked !== '') {
            return [false, $origName . ': não instalado — ' . $blocked . '. Atualize o Painel e importe de novo.'];
        }
        installJobLog($job, 'WARN', '"' . $origName . '" é compatível com o Core v' . PAINEL_MASTER_VERSION . ' e segue mesmo sem o Painel atualizar.');
    }
    installJobStep($job, 'validando', 'Validando ' . $origName, $origName, installJobZipFiles($zipFilePath));
    installJobLog($job, 'INFO', ($type === 'core'
        ? 'Atualizando o Painel primeiro: '
        : 'Módulo ' . $moduleSeq . ' de ' . $moduleTotal . ' em sequência: ')
        . '"' . $origName . '" identificado como: ' . (string)($item['label'] ?? '') . '.');
    $guard = checkImportVersionGuard($db, $zipFilePath);
    if (empty($guard['ok'])) {
        if ($type === 'core') $job['core_failed'] = (string)$guard['error'];
        return [false, $origName . ': ' . $guard['error']];
    }
    if (!empty($guard['sameVersion'])) {
        installJobLog($job, 'WARN', '"' . $origName . '" é a mesma versão já instalada (v' . $guard['version'] . '); reimportando por cima.');
    }
    if ($type === 'core') {
        if (($user['role'] ?? '') !== 'super_admin') {
            $job['core_failed'] = 'atualização do Core exige Super Admin.';
            return [false, $origName . ': ' . $job['core_failed']];
        }
        installJobStep($job, 'extraindo', 'Extraindo e instalando o Painel', $origName);
        $upd = applyCoreUpdateZip($db, $cfg, $zipFilePath, $user);
        if (empty($upd['ok'])) {
            $job['core_failed'] = (string)($upd['error'] ?? 'Falha ao atualizar o Core.');
            return [false, $origName . ': ' . $job['core_failed']];
        }
        return [true, 'Painel atualizado primeiro para v' . ($upd['version'] ?? '') . ' (' . $origName . ').'];
    }
    if ($type === 'unknown') {
        return [false, $origName . ': ' . (string)($item['label'] ?? 'pacote não identificado.')];
    }
    if ($type === 'base') {
        installJobStep($job, 'importando', 'Registrando base Site Pro', $origName);
        $resBase = siteBaseRegistrarImportacao($db, $cfg, $zipFilePath, $origName, $user);
        if (empty($resBase['ok'])) {
            return [false, $origName . ': ' . (string)($resBase['erro'] ?? 'Falha ao registrar a base site.')];
        }
        foreach ((array)($resBase['avisos'] ?? []) as $avisoBase) {
            $job['has_warn'] = true;
            installJobLog($job, 'WARN', (string)$avisoBase);
        }
        $txtBase = 'Base Site Pro "' . ($resBase['name'] ?? '') . '" v'
            . ($resBase['version'] ?? '') . ' registrada em Ambientes'
            . (!empty($resBase['atualizacao']['mensagem'])
                ? '; ' . (string)$resBase['atualizacao']['mensagem'] : '')
            . '. Confira URL, vínculo e token em Ambientes.';
        return [true, $txtBase];
    }
    installJobStep($job, 'extraindo', 'Extraindo ' . $origName, $origName);
    $res = importSingleModuleZipToDb($db, $zipFilePath, $origName, $user, $cfg);
    if (empty($res['ok'])) {
        return [false, $origName . ': ' . (string)($res['error'] ?? 'Falha ao importar.')];
    }
    if (!empty($res['bundle']) || !empty($res['pack'])) {
        installJobStep($job, 'importando', 'Importando módulos do pacote', $origName);
        $pending = pendingModuleBaseActions($db, null);
        installJobMergePending($job, $pending);
        $txt = 'Pacote "' . $origName . '" (ZIP de ' . formatBytesHuman((float)@filesize($zipFilePath)) . '): '
            . (!empty($res['coreVersion']) ? 'Painel atualizado primeiro para v' . $res['coreVersion'] . '; ' : '')
            . (int)($res['count'] ?? 0) . ' módulo(s) no catálogo em sequência.';
        if (!empty($res['coreFailed'])) {
            $job['has_warn'] = true;
            installJobLog($job, 'WARN', 'Painel não atualizado (' . (string)($res['coreError'] ?? '') . ') Módulos compatíveis com o Core v' . PAINEL_MASTER_VERSION . ' foram instalados mesmo assim.');
        }
        foreach ((array)($res['errors'] ?? []) as $bundleErr) {
            $job['has_warn'] = true;
            installJobLog($job, 'WARN', (string)$bundleErr);
        }
        if (!empty($pending)) $txt .= ' ' . count($pending) . ' instalação(ões)/atualização(ões) em base(s) aguardando confirmação no modal.';
        foreach ((array)($res['securityWarnings'] ?? []) as $sw) {
            $job['has_warn'] = true;
            installJobLog($job, 'WARN', 'SEGURANÇA: ' . $sw);
        }
        return [true, $txt];
    }
    installJobStep($job, 'importando', 'Importando ' . (string)($res['name'] ?? $origName), $origName);
    $pending = pendingModuleBaseActions($db, (string)($res['slug'] ?? ''));
    installJobMergePending($job, $pending);
    $expRow = frenteCDbOne($db, 'SELECT * FROM ext_modules WHERE slug = ? LIMIT 1', 's', [(string)($res['slug'] ?? '')]);
    if ($expRow && moduleTargetIsPainel($expRow)) {
        $expRes = painelExpansionInstall($db, $expRow, $user);
        $txt = 'Expansão do Painel "' . ($res['name'] ?? '') . '" v' . ($res['version'] ?? '')
            . ' (ZIP de ' . formatBytesHuman((float)($res['zipBytes'] ?? @filesize($zipFilePath))) . ')'
            . (!empty($expRes['ok']) ? ' instalada/atualizada em Módulos → Expansões do Painel.' : ' importada, mas a instalação falhou: ' . (string)($expRes['error'] ?? ''));
        if (!empty($expRes['warnings'])) { $job['has_warn'] = true; $txt .= ' Avisos: ' . implode('; ', (array)$expRes['warnings']); }
        return [!empty($expRes['ok']), $txt];
    }
    $txt = 'Módulo "' . ($res['name'] ?? '') . '" v' . ($res['version'] ?? '') . ' importado (ZIP de ' . formatBytesHuman((float)($res['zipBytes'] ?? @filesize($zipFilePath))) . ').';
    if (!empty($pending)) $txt .= ' Compatibilidade verificada: ' . count($pending) . ' instalação(ões)/atualização(ões) em base(s) aguardando confirmação no modal.';
    $secImp = is_array($res['security'] ?? null) ? $res['security'] : [];
    if (!empty($secImp['newRisks'])) {
        $job['has_warn'] = true;
        $detalhes = implode('; ', array_map(static fn($f) => moduleSecurityCategoryLabel((string)$f['category'])
            . ' (' . moduleSecurityRiskLabel((string)$f['risk']) . '): ' . $f['label']
            . ' [' . $f['file'] . ':' . (int)$f['line'] . ']', array_slice($secImp['newRisks'], 0, 8)));
        installJobLog($job, 'WARN', 'SEGURANÇA: "' . ($res['name'] ?? '') . '" v' . ($res['version'] ?? '')
            . ' abre acesso novo fora da API do Painel que a v' . ($secImp['previousVersion'] ?? '')
            . ' não tinha — ' . $detalhes . '. Confira no modal antes de aplicar nas bases.');
    } elseif (($secImp['previousVersion'] ?? '') === '' && $secImp !== []) {
        $secRank = moduleSecurityRiskRank((string)($secImp['risk'] ?? 'limpo'));
        if ($secRank >= 2) $job['has_warn'] = true;
        installJobLog($job, $secRank >= 2 ? 'WARN' : 'INFO',
            'Segurança de "' . ($res['name'] ?? '') . '" v' . ($res['version'] ?? '') . ': risco '
            . ($secImp['riskLabel'] ?? '') . ' — ' . ($secImp['summary'] ?? ''));
    }
    return [true, $txt];
}

/** Processa 1 item de aplicar/instalar numa base. Retorna [ok, mensagem]. */
function installJobProcessApplyItem(LocalDbAdapter $db, array $cfg, array &$job, array $item, int $seq, int $total): array {
    $user = (array)$job['user'];
    installJobStep($job, 'instalando', 'Instalando ' . (string)($item['name'] ?? $item['slug'] ?? '') . ' em ' . (string)($item['inst_name'] ?? 'base'), (string)($item['name'] ?? ''));
    installJobLog($job, 'INFO', 'Aplicando nas bases em sequência ' . $seq . ' de ' . $total
        . ': "' . (string)($item['name'] ?? $item['slug'] ?? '') . '" v' . (string)($item['version'] ?? '')
        . ' em ' . (string)($item['inst_name'] ?? ('base #' . (int)($item['installation_id'] ?? 0))) . '.');
    if (($item['apply_kind'] ?? 'update') === 'install') {
        $sm = $db->prepare('SELECT * FROM ext_modules WHERE slug = ? LIMIT 1');
        $slug = (string)($item['slug'] ?? '');
        $sm->bind_param('s', $slug); $sm->execute();
        $mod = $sm->get_result()->fetch_assoc(); $sm->close();
        $si = $db->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
        $instIdRow = (int)($item['installation_id'] ?? 0);
        $si->bind_param('i', $instIdRow); $si->execute();
        $inst = $si->get_result()->fetch_assoc(); $si->close();
        if (!$mod || !$inst) return [false, 'Módulo/base não encontrados para instalar.'];
        $dep = deployModuleToInstallation($db, $cfg, $mod, $inst, $user, (string)($job['painel_url'] ?? ''));
        $msgs = [];
        if (!empty($dep['ok'])) {
            $msgs[] = $inst['name'] . ': "' . moduleDisplayName($mod) . '" v' . $mod['version'] . ' instalado.';
            appendPhpModuleConsole($db, (int)$mod['id'], 'OK', 'instalar', 'Instalado pela leva em segundo plano em ' . $inst['name'] . ' (v' . $mod['version'] . ').', (string)$inst['name']);
        }
        if (!empty($dep['warnings'])) {
            $msgs[] = 'Avisos: ' . implode('; ', (array)$dep['warnings']);
            $job['has_warn'] = true;
        }
        if (empty($dep['ok'])) {
            return [false, $inst['name'] . ': "' . moduleDisplayName($mod) . '" não instalado.'
                . (!empty($msgs) ? ' ' . implode(' ', $msgs) : ' Confira o console do módulo.')];
        }
        return [true, implode(' ', $msgs)];
    }
    $auto = autoUpdateModuleDeployments($db, $cfg, (string)($item['slug'] ?? ''), $user, [(int)($item['installation_id'] ?? 0)]);
    $msgs = [];
    if (($auto['updated'] ?? 0) > 0) $msgs[] = implode('; ', (array)$auto['details']);
    if (!empty($auto['warnings'])) {
        $msgs[] = 'Avisos: ' . implode('; ', (array)$auto['warnings']);
        $job['has_warn'] = true;
    }
    if (($auto['skipped'] ?? 0) > 0) $job['has_warn'] = true;
    if (empty($msgs)) {
        // Nada a atualizar (já na versão do catálogo): idempotente, não é erro.
        return [true, '"' . (string)($item['name'] ?? $item['slug'] ?? '') . '" já estava atualizado em '
            . (string)($item['inst_name'] ?? 'base') . '; nada duplicado.'];
    }
    return [true, implode(' ', $msgs)];
}

/**
 * Roda a fila de levas (mais antiga primeiro) sob trava única.
 * Retorna 'done'|'locked'|'empty'. Item concluído é pulado; item que
 * estava 'running' quando o processo morreu volta p/ 'pending' e é
 * refeito sem duplicar (idempotência + guarda de versão).
 */
function installJobsRun(LocalDbAdapter $db, array $cfg): string {
    $lockFh = @fopen(installJobsDir() . '/runner.lock', 'c');
    if (!$lockFh) return 'locked';
    if (!flock($lockFh, LOCK_EX | LOCK_NB)) {
        fclose($lockFh);
        return 'locked';
    }
    try {
        @set_time_limit(0);
        $ran = false;
        while (($job = installJobIncomplete()) !== null) {
            $ran = true;
            [$doneBefore, $totalItems] = installJobProgress($job);
            $resumed = ($job['status'] ?? '') === 'running' || $doneBefore > 0;
            $job['status'] = 'running';
            if (empty($job['started_at'])) $job['started_at'] = date('c');
            foreach ($job['items'] as &$it) {
                if (($it['status'] ?? '') === 'running') $it['status'] = 'pending';
            }
            unset($it);
            installJobSave($job);
            if ($resumed) {
                installJobLog($job, 'INFO', 'Retomando a leva no servidor (' . $doneBefore . ' de ' . $totalItems
                    . ' já concluído(s)); fechar a tela ou perder a conexão não cancela a instalação.');
            }
            $moduleTotal = count(array_filter((array)$job['items'], static fn($q) => ($q['kind'] ?? '') === 'import' && ($q['type'] ?? '') !== 'core'));
            $moduleSeq = 0;
            $applyTotal = count(array_filter((array)$job['items'], static fn($q) => ($q['kind'] ?? '') === 'apply'));
            $applySeq = 0;
            foreach ($job['items'] as $idx => &$item) {
                if (($item['kind'] ?? '') === 'import' && ($item['type'] ?? '') !== 'core') $moduleSeq++;
                if (($item['kind'] ?? '') === 'apply') $applySeq++;
                if (in_array((string)($item['status'] ?? ''), ['done', 'error'], true)) continue;
                $item['status'] = 'running';
                installJobSave($job);
                try {
                    [$ok, $msg] = (($item['kind'] ?? '') === 'apply')
                        ? installJobProcessApplyItem($db, $cfg, $job, $item, $applySeq, $applyTotal)
                        : installJobProcessImportItem($db, $cfg, $job, $item, $moduleSeq, $moduleTotal);
                } catch (Throwable $e) {
                    $ok = false;
                    $msg = (string)($item['name'] ?? 'Item') . ': erro tratado (' . $e->getMessage() . ').';
                    if (($item['type'] ?? '') === 'core') $job['core_failed'] = $e->getMessage();
                }
                $item['status'] = $ok ? 'done' : 'error';
                $item['message'] = $msg;
                if (!$ok) $job['has_error'] = true;
                installJobSave($job);
                installJobLog($job, $ok ? 'OK' : 'ERROR', $msg);
                [$doneNow, $totalNow] = installJobProgress($job);
                installJobLog($job, 'INFO', 'Progresso da leva: ' . $doneNow . ' de ' . $totalNow . ' concluído(s).');
            }
            unset($item);
            if (($job['core_failed'] ?? '') !== '' && $moduleTotal > 0) {
                $job['has_warn'] = true;
                installJobLog($job, 'WARN', 'Painel não atualizado (' . $job['core_failed'] . ') Módulos compatíveis com o Core v' . PAINEL_MASTER_VERSION . ' seguiram em sequência; os que exigem Core mais novo foram bloqueados.');
            }
            $messages = [];
            $doneCount = 0;
            foreach ((array)$job['items'] as $it) {
                if (($it['message'] ?? '') !== '') $messages[] = (string)$it['message'];
                if (($it['status'] ?? '') === 'done') $doneCount++;
            }
            $job['step'] = 'concluido'; $job['step_label'] = 'Concluído';
            $job['status'] = 'done';
            $job['finished_at'] = date('c');
            // Resumo curto (1.7.1m): detalhe item a item fica no log/console.
            $job['summary'] = $doneCount . ' de ' . $totalItems . ' item(ns) concluído(s). Detalhes no console.';
            $job['result_type'] = !empty($job['has_error'])
                ? ($doneCount > 0 ? 'warning' : 'error')
                : (!empty($job['has_warn']) ? 'warning' : 'success');
            installJobSave($job);
            installJobLog($job, $job['result_type'] === 'error' ? 'ERROR' : ($job['result_type'] === 'warning' ? 'WARN' : 'OK'),
                'Leva concluída no servidor: ' . $doneCount . ' de ' . $totalItems . ' item(ns) com sucesso.');
            installJobsPrune();
        }
        return $ran ? 'done' : 'empty';
    } finally {
        flock($lockFh, LOCK_UN);
        fclose($lockFh);
    }
}

function importSingleModuleZipToDb(LocalDbAdapter $db, string $zipFilePath, string $originalName, array $currentUser, ?array $cfg = null): array {
    // Base site dentro de pacote único (ou chamada direta): registra
    // como módulo base, nunca como módulo da base MapOS.
    if ($cfg !== null && function_exists('siteBaseInfoFromZip')
        && siteBaseInfoFromZip($zipFilePath) !== null) {
        $resBase = siteBaseRegistrarImportacao($db, $cfg, $zipFilePath, $originalName, $currentUser);
        if (empty($resBase['ok'])) {
            return ['ok' => false, 'error' => (string)($resBase['erro'] ?? 'Falha ao registrar a base site.')];
        }
        return ['ok' => true, 'base' => true, 'moduleId' => 0,
            'installationId' => (int)$resBase['installationId'],
            'slug' => (string)$resBase['slug'], 'name' => (string)$resBase['name'],
            'version' => (string)$resBase['version'],
            'notes' => (array)($resBase['avisos'] ?? []),
            'zipBytes' => (int)($resBase['zipBytes'] ?? 0)];
    }
    $notes = [];
    if (!is_file($zipFilePath) || filesize($zipFilePath) === 0) {
        return ['ok' => false, 'error' => 'Arquivo .zip vazio ou não encontrado.'];
    }
    $zip = new ZipArchive();
    $openCode = $zip->open($zipFilePath);
    if ($openCode !== true) {
        return ['ok' => false, 'error' => 'Não foi possível abrir o .zip "' . $originalName . '" (código ZipArchive ' . (int)$openCode . '). Verifique se não está corrompido.'];
    }

    $manifestRaw = null;
    $manifestPath = '';
    $readmeRaw = '';
    $innerZips = [];
    $validFiles = 0;

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $rawName = str_replace('\\', '/', (string)$zip->getNameIndex($i));
        if (str_ends_with($rawName, '/') || str_starts_with($rawName, '__MACOSX/') || str_contains($rawName, '/__MACOSX/') || str_ends_with($rawName, '.DS_Store')) {
            continue;
        }
        $validFiles++;
        $lower = strtolower($rawName);
        if (str_ends_with($lower, '.zip') && !str_contains($lower, 'repositorios-github/')) {
            $innerZips[] = ['index' => $i, 'name' => basename($rawName)];
        }
        if ($lower === 'mapos-module.json' || str_ends_with($lower, '/mapos-module.json') || ($manifestRaw === null && ($lower === 'module.json' || str_ends_with($lower, '/module.json')))) {
            if ($manifestPath === '' || strlen($rawName) < strlen($manifestPath)) {
                $manifestRaw = (string)$zip->getFromIndex($i);
                $manifestPath = $rawName;
            }
        }
        if ($lower === 'readme.md' || str_ends_with($lower, '/readme.md')) {
            if ($readmeRaw === '') {
                $readmeRaw = (string)$zip->getFromIndex($i);
            }
        }
    }

    // Pacote único (ZIP com ZIPs dentro): Painel/Core PRIMEIRO e os
    // módulos depois, em sequência um a um (regra do Edgar, 1.6.20m),
    // independente da ordem interna do pacote. Se o Core falhar, os
    // compatíveis com o Core atual seguem; só bloqueia quem exige
    // Core mais novo (minPanelVersion).
    if ($manifestRaw === null && !empty($innerZips) && importZipCoreInfo($zip) === null) {
        $importedMany = [];
        $errorsMany = [];
        $orderMany = [];
        $coreVersion = '';
        $tmpDir = dirname(__DIR__) . '/storage/tmp_bundle_' . bin2hex(random_bytes(4));
        @mkdir($tmpDir, 0750, true);
        $queue = [];
        foreach ($innerZips as $iz) {
            $bin = $zip->getFromIndex($iz['index']);
            if ($bin === false) continue;
            $tmpFile = $tmpDir . '/' . bin2hex(random_bytes(3)) . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $iz['name']);
            if (@file_put_contents($tmpFile, $bin) === false) continue;
            $queue[] = ['path' => $tmpFile, 'name' => $iz['name'],
                'type' => (string)(identifyImportPackage($tmpFile)['type'] ?? 'unknown')];
        }
        $zip->close();
        $rank = static fn(array $it): int => $it['type'] === 'core' ? 0 : ($it['type'] === 'unknown' ? 2 : 1);
        usort($queue, static fn(array $a, array $b): int => $rank($a) <=> $rank($b));
        $coreFailed = '';
        foreach ($queue as $item) {
            $orderMany[] = $item['name'];
            if ($coreFailed !== '' && $item['type'] !== 'core') {
                $blocked = importModuleBlockedByPanelVersion($item['path']);
                if ($blocked !== '') {
                    $errorsMany[] = $item['name'] . ': não instalado — ' . $blocked . '. Atualize o Painel e importe de novo.';
                    @unlink($item['path']);
                    continue;
                }
            }
            $guard = checkImportVersionGuard($db, $item['path']);
            if (empty($guard['ok'])) {
                $errorsMany[] = $item['name'] . ': ' . (string)($guard['error'] ?? 'versão bloqueada.');
                if ($item['type'] === 'core') $coreFailed = (string)($guard['error'] ?? 'versão do Core bloqueada.');
                @unlink($item['path']);
                continue;
            }
            if ($item['type'] === 'core') {
                if (($currentUser['role'] ?? '') !== 'super_admin') {
                    $coreFailed = 'atualização do Core exige Super Admin.';
                    $errorsMany[] = $item['name'] . ': ' . $coreFailed;
                } elseif ($cfg === null) {
                    $coreFailed = 'atualização do Core indisponível neste caminho de importação.';
                    $errorsMany[] = $item['name'] . ': ' . $coreFailed;
                } else {
                    $upd = applyCoreUpdateZip($db, $cfg, $item['path'], $currentUser);
                    if (!empty($upd['ok'])) {
                        $coreVersion = (string)($upd['version'] ?? '');
                    } else {
                        $coreFailed = (string)($upd['error'] ?? 'falha ao atualizar o Core.');
                        $errorsMany[] = $item['name'] . ': ' . $coreFailed;
                    }
                }
                @unlink($item['path']);
                continue;
            }
            $subRes = importSingleModuleZipToDb($db, $item['path'], $item['name'], $currentUser, $cfg);
            @unlink($item['path']);
            if (!empty($subRes['ok'])) {
                if (!empty($subRes['bundle']) && (string)($subRes['coreVersion'] ?? '') !== '') {
                    $coreVersion = (string)$subRes['coreVersion'];
                }
                $importedMany[] = $subRes;
            } else {
                $errorsMany[] = $item['name'] . ': ' . ($subRes['error'] ?? 'erro desconhecido');
                if (!empty($subRes['coreFailed'])) $coreFailed = (string)($subRes['error'] ?? 'falha no Core.');
            }
        }
        @rmdir($tmpDir);
        if ($coreFailed !== '' && empty($importedMany)) {
            return ['ok' => false, 'bundle' => true, 'coreFailed' => true, 'order' => $orderMany,
                'error' => 'Painel não atualizado (' . $coreFailed . ') Nenhum módulo compatível com o Core v' . PAINEL_MASTER_VERSION . ' pôde ser instalado. ' . implode(' | ', $errorsMany)];
        }
        if (empty($importedMany) && $coreVersion === '') {
            return ['ok' => false, 'error' => 'Nenhum módulo válido pôde ser importado do pacote. ' . implode(' | ', $errorsMany)];
        }
        return [
            'ok' => true,
            'bundle' => true,
            'count' => count($importedMany),
            'coreVersion' => $coreVersion,
            'coreFailed' => $coreFailed !== '',
            'coreError' => $coreFailed,
            'order' => $orderMany,
            'firstModuleId' => (int)($importedMany[0]['moduleId'] ?? 0),
            'names' => array_map(fn($x) => (string)($x['name'] ?? ''), $importedMany),
            'errors' => $errorsMany,
            'securityWarnings' => array_values(array_filter(array_map(static function ($x) {
                $sec = $x['security'] ?? [];
                if (!empty($sec['newRisks'])) return '"' . ($x['name'] ?? '') . '" v' . ($x['version'] ?? '') . ': acesso novo fora da API do Painel (ver console do módulo).';
                if (($sec['previousVersion'] ?? '') === '' && moduleSecurityRiskRank((string)($sec['risk'] ?? 'limpo')) >= 3) {
                    return '"' . ($x['name'] ?? '') . '" v' . ($x['version'] ?? '') . ': risco ' . ($sec['riskLabel'] ?? '') . ' — ' . ($sec['summary'] ?? '');
                }
                return '';
            }, $importedMany))),
        ];
    }
    $zip->close();

    if ($validFiles === 0) {
        return ['ok' => false, 'error' => 'O arquivo .zip enviado está vazio.'];
    }

    $manifest = [];
    if ($manifestRaw !== null) {
        $decoded = json_decode(sanitizeJsonBomAndCommas($manifestRaw), true);
        if (is_array($decoded)) {
            $manifest = $decoded;
        } else {
            $notes[] = 'Manifesto JSON continha erro de formatação (' . json_last_error_msg() . ') e foi recuperado automaticamente.';
        }
    } else {
        $notes[] = 'Arquivo mapos-module.json ausente no .zip — manifesto seguro gerado automaticamente.';
    }

    $baseSlug = preg_replace('/-v\d+\.\d+\.\d+(-mit)?$/i', '', preg_replace('/\.zip$/i', '', $originalName));
    $rawSlug = (string)($manifest['slug'] ?? $manifest['name'] ?? $baseSlug);
    $slug = trim((string)preg_replace('/[^a-z0-9-]+/', '-', strtolower($rawSlug)), '-');
    if ($slug === '') $slug = 'modulo-' . time();

    // Tratativa automática de patches legados (editarOs.php / visualizarOs.php)
    if (!empty($manifest['codePatches']) && is_array($manifest['codePatches'])) {
        foreach ($manifest['codePatches'] as &$p) {
            $tf = ltrim(str_replace('\\', '/', (string)($p['targetFile'] ?? '')), '/');
            if (preg_match('/(editarOs|visualizarOs)\.php$/i', $tf)) {
                $p['optional'] = true;
                $fbs = is_array($p['fallbackFiles'] ?? null) ? $p['fallbackFiles'] : [];
                foreach (['application/views/os/visualizarOs.php', 'application/views/os/os.php', 'application/views/tema/rodape.php'] as $fb) {
                    if ($fb !== $tf && !in_array($fb, $fbs, true)) $fbs[] = $fb;
                }
                $p['fallbackFiles'] = $fbs;
                $notes[] = 'Tratativa automática aplicada ao patch "' . $tf . '" (fallback + modo opcional).';
            }
        }
        unset($p);
    }

    // Tratativa automática de tabelas legadas mod_ -> app_
    if (!empty($manifest['dbMigrations']) && is_array($manifest['dbMigrations'])) {
        $normMod = false;
        foreach ($manifest['dbMigrations'] as &$mig) {
            $tn = (string)($mig['tableName'] ?? '');
            if (str_starts_with(strtolower($tn), 'mod_')) {
                $newTn = 'app_' . substr($tn, 4);
                $mig['tableName'] = $newTn;
                $mig['upSql'] = str_replace($tn, $newTn, (string)($mig['upSql'] ?? ''));
                $mig['downSql'] = str_replace($tn, $newTn, (string)($mig['downSql'] ?? ''));
                $normMod = true;
            }
        }
        unset($mig);
        if ($normMod) {
            $notes[] = 'Prefixo legado "mod_" normalizado automaticamente para "app_".';
        }
    }

    $manifest['slug'] = $slug;
    // Nome gravado já padronizado (manifesto sem name cai p/ slug formatado, nunca cru).
    $name = formatModuleDisplayName((string)($manifest['name'] ?? ''), $slug);
    $desc = (string)($manifest['description'] ?? 'Módulo importado via arquivo .zip.');
    $cat = (string)($manifest['category'] ?? 'Customizado');
    $author = is_string($manifest['author'] ?? null) ? (string)$manifest['author'] : 'Comunidade MapOS';
    $license = (string)($manifest['license'] ?? 'MIT');
    $version = ltrim((string)($manifest['version'] ?? '2.0.0'), 'vV');
    $mJson = json_encode($manifest, JSON_UNESCAPED_UNICODE);
    $cJson = '{}';

    // Segurança: análise estática do pacote (sem executar nada) +
    // comparação com a versão anterior no catálogo. Aviso só se abrir
    // brecha nova; atualização só visual não informa nada.
    $security = analyzeModulePackageSecurity($zipFilePath);
    $prevRow = frenteCDbOne($db, 'SELECT version FROM ext_modules WHERE slug = ? LIMIT 1', 's', [$slug]);
    $prevVersion = $prevRow ? (string)$prevRow['version'] : '';
    $prevAnalysis = $prevVersion !== '' ? getModuleSecurityAnalysis($db, $slug, $prevVersion) : null;
    $security['previousVersion'] = $prevVersion;
    $security['isUpdate'] = $prevVersion !== '' && $prevVersion !== $version;
    $security['baselineMissing'] = $prevVersion !== '' && $prevAnalysis === null;
    $security['newRisks'] = moduleSecurityNewRisks($prevAnalysis, $security);
    $security['requiresAck'] = $prevVersion !== ''
        ? (bool)array_filter($security['newRisks'], static fn($f) => moduleSecurityRiskRank((string)$f['risk']) >= 3)
        : moduleSecurityRiskRank((string)$security['risk']) >= 3;

    $modStorageDir = dirname(__DIR__) . '/storage/modules';
    if (!is_dir($modStorageDir)) {
        @mkdir($modStorageDir, 0750, true);
    }
    @copy($zipFilePath, $modStorageDir . '/' . $slug . '.zip');
    // Cofre de pacotes: última versão guardada p/ reinstalar/baixar.
    try { cofrePacotesGuardar($db, $slug, $name, $version, $zipFilePath, 'importacao', (string)($currentUser['name'] ?? '')); } catch (Throwable $e) {}

    $stmt = $db->prepare(
        "INSERT INTO ext_modules (slug, name, description, category, author, license, version, status, manifest_json, config_json, readme_md)
         VALUES (?, ?, ?, ?, ?, ?, ?, 'published', ?, ?, ?)
         ON DUPLICATE KEY UPDATE name=VALUES(name), description=VALUES(description), version=VALUES(version), manifest_json=VALUES(manifest_json), readme_md=VALUES(readme_md)"
    );
    $stmt->bind_param('ssssssssss', $slug, $name, $desc, $cat, $author, $license, $version, $mJson, $cJson, $readmeRaw);
    $stmt->execute();
    $stmt->close();

    $qMod = $db->prepare('SELECT id FROM ext_modules WHERE slug = ? LIMIT 1');
    $qMod->bind_param('s', $slug);
    $qMod->execute();
    $savedRow = $qMod->get_result()->fetch_assoc();
    $qMod->close();
    $modId = (int)($savedRow['id'] ?? 0);

    if ($modId > 0) {
        appendPhpModuleConsole($db, $modId, 'OK', 'importar', 'Módulo "' . $name . '" v' . $version . ' importado de "' . $originalName . '" (' . $validFiles . ' arquivos, ZIP de ' . formatBytesHuman((float)@filesize($zipFilePath)) . ').');
        foreach ($notes as $n) {
            appendPhpModuleConsole($db, $modId, 'INFO', 'tratativa', $n);
        }
        saveModuleSecurityAnalysis($db, $slug, $version, $security);
        if (!empty($security['newRisks'])) {
            $detalhes = implode('; ', array_map(static fn($f) => moduleSecurityCategoryLabel((string)$f['category'])
                . ' (' . moduleSecurityRiskLabel((string)$f['risk']) . '): ' . $f['label']
                . ' [' . $f['file'] . ':' . (int)$f['line'] . ']', array_slice($security['newRisks'], 0, 8)));
            appendPhpModuleConsole($db, $modId, 'WARN', 'seguranca',
                'SEGURANÇA: a v' . $version . ' abre acesso novo fora da API do Painel que a v' . $prevVersion
                . ' não tinha — ' . $detalhes . '. Confira no modal de instalação antes de aplicar nas bases.');
        } elseif ($prevVersion === '' && moduleSecurityRiskRank((string)$security['risk']) >= 3) {
            appendPhpModuleConsole($db, $modId, 'WARN', 'seguranca',
                'SEGURANÇA: risco ' . $security['riskLabel'] . ' na análise estática do pacote — ' . $security['summary']
                . ' Confira os achados no modal de instalação.');
        }
        // Atualização sem brecha nova (ex.: só visual): silêncio, sem aviso.
    }
    recordAudit($db, 'SUCCESS', 'modulo', 'import.zip', 'Módulo "' . $name . '" v' . $version . ' importado (ZIP de ' . formatBytesHuman((float)@filesize($zipFilePath)) . ').', $currentUser);
    return ['ok' => true, 'moduleId' => $modId, 'slug' => $slug, 'name' => $name, 'version' => $version, 'notes' => $notes, 'security' => $security, 'zipBytes' => (int)@filesize($zipFilePath)];
}

function applyModuleCodePatchesOnDisk(array $moduleRow, array $installationRow, string $tablePrefix = 'app_'): array {
    $rootPath = trim((string)($installationRow['mapos_root_path'] ?? ''));
    $rootReal = resolveEffectiveMaposRoot($rootPath);
    if (!$rootReal || !is_dir($rootReal)) {
        return ['ok' => false, 'patched' => [], 'info' => [], 'warnings' => ['Pasta local da instalação MapOS não encontrada em disco: ' . ($rootPath ?: '(vazio)') . '. Edite o caminho em Ambientes.']];
    }

    $slug = preg_replace('/[^a-z0-9-]/', '-', strtolower((string)($moduleRow['slug'] ?? 'modulo')));
    $manifest = json_decode((string)($moduleRow['manifest_json'] ?? '{}'), true) ?: [];
    $patches = is_array($manifest['codePatches'] ?? null) ? $manifest['codePatches'] : [];
    $migrations = is_array($manifest['dbMigrations'] ?? null) ? $manifest['dbMigrations'] : [];

    $disabledFlag = $rootReal . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'mapos_module_' . $slug . '.disabled';
    if (is_file($disabledFlag)) {
        @unlink($disabledFlag);
    }

    $startMarker = '<!-- MAPOS_MODULE:' . $slug . ':START -->';
    $endMarker = '<!-- MAPOS_MODULE:' . $slug . ':END -->';
    $backupBase = $rootReal . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'backups' . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . $slug . '_' . date('Ymd_His');

    $patched = [];
    $info = [];
    $warnings = [];

    // 0. Guarda de colisão: arquivo de código do módulo com o mesmo nome
    // de arquivo nativo da base (ex.: controller Relatorios) bloquearia/
    // sobrescreveria a tela nativa. Bloqueia o deploy inteiro, sem tocar
    // na base; o módulo deve renomear controller/rota (relatorios_avancado).
    $collisions = moduleNativeFileCollisions($slug, $rootReal);
    if (!empty($collisions)) {
        return ['ok' => false, 'patched' => [], 'info' => [], 'warnings' => [
            'Implantação bloqueada: colisão com arquivo(s) nativo(s) da base: ' . implode(', ', $collisions)
            . '. Renomeie o controller/rota do módulo (ex.: relatorios_avancado) e reimporte; nada foi alterado na base.',
        ]];
    }

    // 1. Copia arquivos PHP/CSS/JS/Views do módulo (files/ dentro do ZIP) para dentro do MapOS
    $filesRes = extractModuleFilesToMapos($slug, $rootReal, $backupBase);
    foreach ($filesRes['copied'] as $cf) {
        $patched[] = $cf;
    }
    foreach ($filesRes['warnings'] as $fw) {
        $warnings[] = $fw;
    }
    foreach ((array)($filesRes['info'] ?? []) as $fi) {
        $info[] = $fi;
    }

    // 2. Cria tabelas no banco do MapOS usando o prefixo configurado (padrão: app_)
    $migRes = runModuleMigrationsOnMaposDb($rootReal, $migrations, $tablePrefix);
    if ($migRes['ran'] > 0) {
        $patched[] = 'Banco (' . (!empty($migRes['tables']) ? implode(', ', $migRes['tables']) : $migRes['ran'] . ' tabela(s)') . ')';
    }
    foreach ($migRes['warnings'] as $mw) {
        $warnings[] = $mw;
    }

    // 3. Menu "Extras" do MapOS: "extraMenu": false no manifesto é
    // opt-out explícito — não cria item e remove o item antigo de uma
    // versão anterior nesta base (com backup, como os demais patches).
    // Sem o opt-out, registra automaticamente se o módulo possuir
    // rota/menu (comportamento histórico, inclusive maposRoute sem
    // extraMenu). maposRoute continua valendo como rota de dados/tela
    // mesmo sem item de menu (ex.: Relógio, rota relogio_clima/clima).
    $extraMenu = is_array($manifest['extraMenu'] ?? null) ? $manifest['extraMenu'] : null;
    $maposRoute = trim((string)(($extraMenu['route'] ?? '') ?: ($manifest['maposRoute'] ?? '')));
    if (moduleDeclaresNoExtrasMenu($manifest)) {
        $menuRes = removeMaposExtrasMenuItemDetailed($rootReal, $slug, $backupBase);
        if ($menuRes['removed']) {
            $patched[] = 'application/views/tema/menu.php (Menu Extras: item removido)';
            $info[] = 'Módulo sem item no menu Extras ("extraMenu": false); item antigo removido do menu desta base.';
        } elseif ($menuRes['ok']) {
            $info[] = 'Módulo sem item no menu Extras ("extraMenu": false); nenhum item antigo nesta base.';
        }
        if ($menuRes['warning'] !== '') {
            $warnings[] = $menuRes['warning'];
        }
    } elseif ($maposRoute !== '') {
        // Nome personalizado (renomear no Painel) vale também no menu
        // Extras ao reaplicar/reimplantar; sem ele, label do manifesto.
        $menuLabel = moduleMenuLabel($moduleRow, $manifest);
        $menuIcon = (string)($extraMenu['icon'] ?? 'package');
        $menuRes = registerModuleExtrasMenuItems($rootReal, $slug, $menuLabel, $maposRoute, $menuIcon, $backupBase, $manifest);
        if (!empty($menuRes['reservedLabel'])) {
            if ($menuRes['file'] !== '') $patched[] = $menuRes['file'];
            if (($menuRes['warning'] ?? '') !== '') $warnings[] = $menuRes['warning'];
        } elseif ($menuRes['ok'] && $menuRes['file'] !== '') {
            $patched[] = $menuRes['file'];
            $info[] = 'Menu criado no MapOS: Extras → ' . implode(' + ', $menuRes['labels'] ?? [$menuLabel])
                . ' (/index.php/' . ltrim($maposRoute, '/') . ')';
        } elseif ($menuRes['warning'] !== '') {
            $warnings[] = $menuRes['warning'];
        }
    }

    // 3b. Permissões por módulo: concede os códigos declarados aos
    // grupos da base pelos perfis padrão (só adiciona; ajuste fino na
    // central). Antes dos patches, para a rota já nascer liberada.
    $permRes = grantModulePermissionsOnBase($rootReal, $manifest);
    foreach ($permRes['info'] as $pi) $info[] = $pi;
    foreach ($permRes['warnings'] as $pw) $warnings[] = $pw;

    // 4. Aplica patches de código-fonte com busca resiliente, fallback e guarda fail-safe
    foreach ($patches as $patch) {
        $rel = ltrim(str_replace(['..', '\\'], ['', '/'], (string)($patch['targetFile'] ?? '')), '/');
        if ($rel === '') continue;

        $fallbacks = is_array($patch['fallbackFiles'] ?? null) ? $patch['fallbackFiles'] : [];
        $isOptional = !empty($patch['optional']) || (bool)preg_match('/(editarOs|visualizarOs|os)\.php$/i', $rel) || !empty($patched);

        $resolved = resolveMaposTargetFile($rootReal, $rel, $fallbacks);
        if (!$resolved) {
            if ($isOptional) {
                $info[] = 'Gancho opcional ignorado com segurança ("' . $rel . '" não existe nesta versão do tema MapOS).';
            } else {
                $warnings[] = 'Arquivo alvo não encontrado no MapOS: ' . $rel . ' (verifique o caminho da pasta em Ambientes).';
            }
            continue;
        }
        $targetReal = $resolved['real'];
        $effectiveRel = $resolved['rel'];
        if (!empty($resolved['usedFallback'])) {
            $info[] = 'Fallback aplicado: "' . $rel . '" → "' . $effectiveRel . '".';
        }

        if (!is_writable($targetReal)) {
            $warnings[] = 'Sem permissão de escrita em ' . $effectiveRel . ' (ajuste chmod 644/664 no FTP).';
            continue;
        }

        $bkpDest = $backupBase . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $effectiveRel);
        if (!is_dir(dirname($bkpDest))) {
            @mkdir(dirname($bkpDest), 0750, true);
        }
        @copy($targetReal, $bkpDest);

        $content = (string)file_get_contents($targetReal);
        $rawSnippet = (string)($patch['insertedSnippet'] ?? '');
        if ($rawSnippet === '') continue;

        $innerSnippet = str_replace([$startMarker, $endMarker], '', $rawSnippet);
        $pattern = '/^[ \t]*(?:\/\/[ \t]*)?' . preg_quote($startMarker, '/') . '.*?' . preg_quote($endMarker, '/') . '[ \t]*\r?\n?/ms';
        $content = (string)preg_replace($pattern, '', $content);

        // Patch em arquivo PHP de configuracao (ex.: permissions_map.php do
        // MapOS v6): o trecho entra como codigo PHP puro, com marcadores em
        // comentario de linha. O bloco HTML fail-safe quebraria a sintaxe
        // dentro de um array PHP, por isso ele nao e usado aqui.
        $isPhpConfigPatch = (($patch['patchType'] ?? '') === 'php_config');
        if ($isPhpConfigPatch) {
            // Cura de snippet aninhado (permissions_map): lista de
            // permissões sem fechar o "]" antes da próxima rota
            // ('rota' => ['pmX', 'cSistema', 'outra' => [...]) é PHP
            // válido, mas as rotas seguintes viram chaves DENTRO da
            // anterior — fora do mapa, a base nega a rota e o ajax
            // cai na home HTML 200 ("Resposta inválida do servidor
            // (HTTP 200)"; visto Faturamento/Entregadores 3.2.9 e
            // Compras/Equipamentos/Inventário/PDV). Fecha a lista
            // antes da rota aninhada; 'todas' => [...] é forma
            // legítima e não é tocada. O snippet malformado costuma
            // compensar com um "]" a mais no fim (total balanceado,
            // por isso passava na sintaxe): se após fechar a lista
            // sobrar "]" no balanço, tira um do fim.
            $reparosSnippet = 0;
            for ($volta = 0; $volta < 50; $volta++) {
                $reparado = preg_replace(
                    '/(=>\s*\[(?:\s*\'[^\']*\'\s*,)*\s*\'[^\']*\')'
                    . '(?!\s*,\s*\'todas\'\s*=>)'
                    . '(\s*,\s*\'[A-Za-z0-9_]+\'\s*=>\s*\[)/',
                    '$1]$2', $innerSnippet, 1, $fezReparo);
                if (!$fezReparo || $reparado === null) break;
                $innerSnippet = $reparado;
                $semStrings = (string)preg_replace("/'[^']*'/", "''", $innerSnippet);
                if (substr_count($semStrings, ']') > substr_count($semStrings, '[')) {
                    $innerSnippet = (string)preg_replace('/\](\s*,?\s*)$/', '$1', $innerSnippet, 1);
                }
                $reparosSnippet++;
            }
            if ($reparosSnippet > 0) {
                $info[] = 'Snippet de permissões do módulo tinha rota(s) aninhada(s) '
                    . 'sem fechar a lista anterior; corrigido ao implantar em '
                    . $effectiveRel . ' (' . $reparosSnippet . ' reparo(s)). '
                    . 'Atualize o manifesto do módulo.';
            }
            // Cura de duplicata legada: entrada antiga da mesma chave sem
            // marcadores (deploy antigo/manual) ficaria DEPOIS do bloco
            // novo e, em array PHP, a última chave vence — as rotas novas
            // do módulo seriam negadas (visto com Equipamentos v1.0.3:
            // aba da OS caía para a home). Remove linhas de uma linha só
            // com a(s) mesma(s) chave(s) do snippet; o backup prévio do
            // arquivo já foi feito acima.
            if (preg_match_all("/^\\s*'([^']+)'\\s*=>/m", trim($innerSnippet), $chavesSnippet)) {
                foreach (array_unique($chavesSnippet[1]) as $chaveSnippet) {
                    $antes = $content;
                    $content = (string)preg_replace(
                        "/^[ \\t]*'" . preg_quote($chaveSnippet, '/') . "'\\s*=>.*\\],?[ \\t]*\\r?\\n/m",
                        '', $content);
                    if ($content !== $antes) {
                        $info[] = 'Entrada antiga duplicada de "' . $chaveSnippet
                            . '" removida de ' . $effectiveRel . ' (backup prévio mantido).';
                    }
                }
            }
            $block = '// ' . $startMarker . "\n" . trim($innerSnippet) . "\n" . '// ' . $endMarker;
        } else {
            $guardOpen = "<?php /* Fail-safe PAINEL Master v" . PAINEL_MASTER_VERSION . " */ if (!defined('APPPATH') || !is_file(APPPATH . 'cache/mapos_module_" . $slug . ".disabled')) { try { ?>";
            $guardClose = '<?php } catch (\Throwable $__pmErr) { if (defined(\'APPPATH\')) @file_put_contents(APPPATH . \'cache/mapos_module_' . $slug . '.disabled\', date(\'c\') . \' \' . $__pmErr->getMessage()); } } ?>';
            $block = $startMarker . "\n" . $guardOpen . "\n" . trim($innerSnippet) . "\n" . $guardClose . "\n" . $endMarker;
        }

        $anchor = (string)($patch['anchor'] ?? '');
        // Em patch php_config so a ancora declarada serve: cair para
        // </body> ou anexar no fim do arquivo corromperia a configuracao.
        $candidates = $isPhpConfigPatch
            ? array_values(array_filter([$anchor]))
            : array_values(array_filter([
                $anchor,
                '</body>',
                '<!--close-top-Header-menu-->',
                '</header>',
                '<div id="content">',
            ]));

        $inserted = false;
        foreach ($candidates as $cand) {
            if (str_contains($content, $cand)) {
                if (str_starts_with($cand, '</') || $cand === '<div id="content">') {
                    $content = str_replace($cand, $block . "\n" . $cand, $content);
                } else {
                    $content = str_replace($cand, $cand . "\n" . $block, $content);
                }
                $inserted = true;
                break;
            }
        }
        if (!$inserted) {
            if ($isPhpConfigPatch) {
                $warnings[] = 'Ancora do patch php_config nao encontrada em ' . $effectiveRel . '; patch ignorado sem alterar o arquivo.';
                continue;
            }
            $content .= "\n" . $block . "\n";
        }

        if ($isPhpConfigPatch && function_exists('token_get_all') && defined('TOKEN_PARSE')) {
            try {
                token_get_all($content, TOKEN_PARSE);
            } catch (Throwable $syntaxError) {
                $warnings[] = 'Patch php_config geraria PHP invalido em ' . $effectiveRel . ' (' . $syntaxError->getMessage() . '); arquivo original mantido.';
                continue;
            }
        }

        if (safeWriteFile($targetReal, $content)) {
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($targetReal, true);
            }
            $patched[] = $effectiveRel;
        } else {
            $warnings[] = 'Falha ao gravar arquivo ' . $effectiveRel;
        }
    }

    // Verificação final por hash: arquivo na base tem de ser o do pacote.
    $verify = verifyModuleFilesOnBase($slug, $rootReal);
    if ($verify['total'] > 0 && !$verify['ok']) {
        $bad = array_merge($verify['divergentes'], $verify['ausentes']);
        $warnings[] = 'Verificação de implantação: ' . count($bad) . ' arquivo(s) na base divergem do pacote v'
            . (string)($moduleRow['version'] ?? '') . ' (' . implode(', ', array_slice($bad, 0, 6))
            . (count($bad) > 6 ? ', …' : '') . '). Reimplante/atualize; a versão instalada não avança até conferir.';
    } elseif ($verify['total'] > 0) {
        $info[] = 'Verificação de implantação OK: ' . $verify['total'] . ' arquivo(s) na base conferem com o pacote (SHA-256, fingerprint ' . $verify['fingerprint'] . ').';
    }
    return ['ok' => (count($patched) > 0 || empty($warnings)) && ($verify['total'] === 0 || $verify['ok']),
        'patched' => $patched, 'info' => $info, 'warnings' => $warnings, 'verify' => $verify];
}

function removeModuleCodePatchesOnDisk(array $moduleRow, array $installationRow): array {
    $rootPath = trim((string)($installationRow['mapos_root_path'] ?? ''));
    $rootReal = resolveEffectiveMaposRoot($rootPath);
    if (!$rootReal || !is_dir($rootReal)) {
        return ['removed' => [], 'warnings' => ['Pasta local do MapOS não encontrada.']];
    }

    $slug = preg_replace('/[^a-z0-9-]/', '-', strtolower((string)($moduleRow['slug'] ?? 'modulo')));
    $manifest = json_decode((string)($moduleRow['manifest_json'] ?? '{}'), true) ?: [];
    $patches = is_array($manifest['codePatches'] ?? null) ? $manifest['codePatches'] : [];
    $startMarker = '<!-- MAPOS_MODULE:' . $slug . ':START -->';
    $endMarker = '<!-- MAPOS_MODULE:' . $slug . ':END -->';
    $pattern = '/^[ \t]*(?:\/\/[ \t]*)?' . preg_quote($startMarker, '/') . '.*?' . preg_quote($endMarker, '/') . '[ \t]*\r?\n?/ms';

    $removed = [];
    $warnings = [];

    if (removeMaposExtrasMenuItem($rootReal, $slug)) {
        $removed[] = 'application/views/tema/menu.php (Menu Extras)';
    }

    $filesToClean = ['application/views/tema/rodape.php', 'application/views/tema/topo.php'];
    foreach ($patches as $patch) {
        $rel = ltrim(str_replace(['..', '\\'], ['', '/'], (string)($patch['targetFile'] ?? '')), '/');
        if ($rel !== '' && !in_array($rel, $filesToClean, true)) $filesToClean[] = $rel;
        if (is_array($patch['fallbackFiles'] ?? null)) {
            foreach ($patch['fallbackFiles'] as $fb) {
                $cleanFb = ltrim(str_replace(['..', '\\'], ['', '/'], (string)$fb), '/');
                if ($cleanFb !== '' && !in_array($cleanFb, $filesToClean, true)) $filesToClean[] = $cleanFb;
            }
        }
    }

    foreach ($filesToClean as $rel) {
        $targetReal = @realpath($rootReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel));
        if (!$targetReal || !str_starts_with($targetReal, $rootReal . DIRECTORY_SEPARATOR) || !is_file($targetReal)) continue;
        $content = (string)@file_get_contents($targetReal);
        if (str_contains($content, $startMarker)) {
            if (!is_writable($targetReal)) {
                $warnings[] = 'Sem permissão para limpar ' . $rel;
                continue;
            }
            $cleaned = (string)preg_replace($pattern, '', $content);
            safeWriteFile($targetReal, $cleaned);
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($targetReal, true);
            }
            $removed[] = $rel;
        }
    }

    return ['removed' => $removed, 'warnings' => $warnings];
}

/**
 * Marcador do Core dentro do ZIP (raiz ou pasta única): lib.php com
 * PAINEL_MASTER_VERSION. ZIP interno qualquer (ex.: res.zip de build
 * do app Android dentro do pacote do Painel, 1.8.3m) NÃO transforma
 * o Painel em "pacote de ZIPs" — foi isso que fez o ZIP do Painel
 * ser expandido p/ só o res.zip e recusado como não reconhecido.
 * Retorna ['prefix' => '', 'version' => 'x.y.z'] ou null.
 */
function importZipCoreInfo(ZipArchive $zip): ?array {
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $e = str_replace('\\', '/', (string)$zip->getNameIndex($i));
        if (!preg_match('#^(.*?)(?:^|/)lib\.php$#i', $e, $m)) continue;
        $src = (string)$zip->getFromIndex($i);
        if (!preg_match('/PAINEL_MASTER_VERSION\s*=\s*[^0-9]*([0-9]+\.[0-9]+\.[0-9]+)/', $src, $vm)) continue;
        $dir = trim($m[1], '/');
        return ['prefix' => $dir === '' ? '' : ($dir . '/'), 'version' => $vm[1]];
    }
    return null;
}

/**
 * Identifica o que foi importado pelo botão único de importação:
 * core (atualização do Painel), module (um módulo), pack (pacote de
 * módulos) ou unknown.
 */
function identifyImportPackage(string $zipPath): array {
    if (!class_exists('ZipArchive')) {
        return ['type' => 'unknown', 'detail' => 'Extensão ZipArchive inativa no PHP.'];
    }
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) {
        return ['type' => 'unknown', 'detail' => 'Arquivo .zip inválido ou corrompido.'];
    }
    $manifests = 0;
    $innerZips = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $e = str_replace('\\', '/', (string)$zip->getNameIndex($i));
        $lower = strtolower($e);
        if (str_ends_with($lower, 'mapos-module.json')) $manifests++;
        if (str_ends_with($lower, '.zip')) $innerZips++;
    }
    $core = importZipCoreInfo($zip);
    $zip->close();
    // Core manda mesmo com ZIP interno no pacote (build/artefato).
    if ($core !== null && $manifests === 0) {
        return ['type' => 'core', 'version' => $core['version'], 'detail' => 'Atualização do Módulo Core (Painel Master v' . $core['version'] . ')'];
    }
    // Base site (Site Pro, 1.10.7m): base.json tipo "base" + API do
    // site, sem mapos-module.json/lib.php — antes caía em "não
    // reconhecido". ZIP de instalação limpa (FTP) é o mesmo pacote.
    if ($manifests === 0 && $innerZips === 0
        && function_exists('siteBaseInfoFromZip')) {
        $baseSite = siteBaseInfoFromZip($zipPath);
        if ($baseSite !== null) {
            return ['type' => 'base', 'slug' => $baseSite['slug'],
                'version' => $baseSite['versao'],
                'detail' => 'Módulo base Site Pro: ' . $baseSite['nome']
                    . ' v' . $baseSite['versao']];
        }
    }
    if ($manifests === 1 && $innerZips === 0) {
        return ['type' => 'module', 'detail' => 'Módulo individual'];
    }
    if ($manifests > 1 || $innerZips > 0) {
        return ['type' => 'pack', 'detail' => 'Pacote de módulos (' . max($manifests, $innerZips) . ' itens)'];
    }
    return ['type' => 'unknown', 'detail' => 'Não reconhecido: faltou o mapos-module.json (módulo), o lib.php do Painel (Core) ou o base.json (base Site Pro). Importe o ZIP do Painel, de um módulo, do site ou o pacote de módulos.'];
}

/** Aplica atualização do Core a partir de ZIP, preservando config.php e storage/. */
function applyCoreUpdateZip(LocalDbAdapter $db, array $cfg, string $zipPath, array $currentUser): array {
    if (!class_exists('ZipArchive')) {
        return ['ok' => false, 'error' => 'Extensão ZipArchive inativa no PHP.'];
    }
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) {
        return ['ok' => false, 'error' => 'Arquivo .zip inválido ou corrompido.'];
    }
    $coreInfo = importZipCoreInfo($zip);
    $rootPrefix = $coreInfo['prefix'] ?? null;
    if ($rootPrefix === null) {
        $zip->close();
        return ['ok' => false, 'error' => 'Não é o ZIP do Painel: faltou o lib.php do Core. Importe o ZIP do Painel (painel-master-vX.Y.Zm.zip).'];
    }
    try {
        createAutomaticBackupZip($db, $cfg, 'Backup pré-upgrade do Core (importação unificada)', 'full', 'pre_update', null, null, $currentUser);
    } catch (Throwable $e) {
    }
    $baseReal = realpath(dirname(__DIR__));
    if (!$baseReal || !is_writable($baseReal)) {
        $zip->close();
        return ['ok' => false, 'error' => 'Diretório do Painel sem permissão de escrita pelo PHP.'];
    }
    $updated = 0;
    $failed = [];
    $detected = PAINEL_MASTER_VERSION;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entry = str_replace('\\', '/', (string)$zip->getNameIndex($i));
        if (str_ends_with($entry, '/') || str_contains($entry, '..')) continue;
        if ($rootPrefix !== '' && !str_starts_with($entry, $rootPrefix)) continue;
        $rel = ltrim($rootPrefix !== '' ? substr($entry, strlen($rootPrefix)) : $entry, '/');
        if ($rel === '' || $rel === 'config.php' || str_starts_with($rel, 'storage/')) continue;
        $dest = $baseReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        if (!is_dir(dirname($dest))) @mkdir(dirname($dest), 0750, true);
        $realDir = realpath(dirname($dest));
        if (!$realDir || !str_starts_with($realDir, (string)$baseReal)) continue;
        $stream = $zip->getFromIndex($i);
        if ($stream === false) continue;
        if (@file_put_contents($dest, $stream, LOCK_EX) === false && @file_put_contents($dest, $stream) === false) {
            $failed[] = $rel;
            continue;
        }
        if (str_ends_with(strtolower($dest), '.php') && function_exists('opcache_invalidate')) {
            @opcache_invalidate($dest, true);
        }
        if (strtolower($rel) === 'lib.php' && preg_match('/PAINEL_MASTER_VERSION\s*=\s*[^0-9]*([0-9]+\.[0-9]+\.[0-9]+)/', $stream, $vm)) {
            $detected = $vm[1];
        }
        $updated++;
    }
    $zip->close();
    if ($updated === 0) {
        return ['ok' => false, 'error' => 'Nenhum arquivo pôde ser atualizado (permissões).'];
    }
    clearstatcache(true);
    if (function_exists('opcache_reset')) @opcache_reset();
    setSetting($db, 'current_version', $detected);
    recordAudit($db, empty($failed) ? 'SUCCESS' : 'WARN', 'sistema', 'system.core_update', 'Core atualizado para v' . $detected . ' (' . $updated . ' arquivo(s); config.php e banco preservados).', $currentUser);
    return ['ok' => true, 'version' => $detected, 'updated' => $updated, 'failed' => $failed];
}

/**
 * Desinstala um módulo de um módulo base: backup prévio, remove menu
 * Extras e patches, apaga os arquivos do módulo copiados para a base e,
 * se pedido, remove as tabelas app_ do módulo. Revoga a chave.
 */
function uninstallModuleFromBase(LocalDbAdapter $db, array $moduleRow, array $installationRow, bool $dropTables, string $tablePrefix = 'app_'): array {
    $removed = [];
    $warnings = [];
    $slug = preg_replace('/[^a-z0-9-]/', '-', strtolower((string)($moduleRow['slug'] ?? 'modulo')));
    $manifest = json_decode((string)($moduleRow['manifest_json'] ?? '{}'), true) ?: [];
    $rootReal = resolveEffectiveMaposRoot(trim((string)($installationRow['mapos_root_path'] ?? '')));

    if ($rootReal && is_dir($rootReal)) {
        $backupBase = $rootReal . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'backups' . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . $slug . '_desinstalar_' . date('Ymd_His');
        $rem = removeModuleCodePatchesOnDisk($moduleRow, $installationRow);
        $removed = array_merge($removed, $rem['removed']);
        $warnings = array_merge($warnings, $rem['warnings']);

        // Arquivos do módulo (files/ do ZIP salvo) copiados para a base
        $zipPath = dirname(__DIR__) . '/storage/modules/' . $slug . '.zip';
        if (is_file($zipPath) && class_exists('ZipArchive')) {
            $zip = new ZipArchive();
            if ($zip->open($zipPath) === true) {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $entryName = str_replace('\\', '/', (string)$zip->getNameIndex($i));
                    if (str_ends_with($entryName, '/') || str_contains($entryName, '..')) continue;
                    $pos = strpos($entryName, 'files/');
                    if ($pos === false) continue;
                    $rel = ltrim(substr($entryName, $pos + 6), '/');
                    if ($rel === '' || str_contains($rel, '..')) continue;
                    $full = $rootReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                    $real = @realpath($full);
                    if (!$real || !str_starts_with($real, $rootReal . DIRECTORY_SEPARATOR) || !is_file($real)) continue;
                    $bkp = $backupBase . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                    if (!is_dir(dirname($bkp))) @mkdir(dirname($bkp), 0750, true);
                    @copy($real, $bkp);
                    if (@unlink($real)) {
                        $removed[] = $rel;
                    } else {
                        $warnings[] = 'Sem permissão para apagar ' . $rel;
                    }
                }
                $zip->close();
            }
        }
        // Cache de configuração do módulo, se houver
        foreach (glob($rootReal . '/application/cache/pm_' . str_replace('-', '_', $slug) . '*') ?: [] as $cacheFile) {
            if (is_file($cacheFile) && @unlink($cacheFile)) $removed[] = 'application/cache/' . basename($cacheFile);
        }

        if ($dropTables) {
            $tables = [];
            foreach ((array)($manifest['dbMigrations'] ?? []) as $mig) {
                if (!empty($mig['tableName'])) $tables[] = (string)$mig['tableName'];
                if (preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`([^`]+)`/i', (string)($mig['upSql'] ?? ''), $tm)) {
                    foreach ($tm[1] as $tn) $tables[] = $tn;
                }
            }
            $tables = array_values(array_unique(array_filter($tables, static fn(string $t): bool => str_starts_with($t, 'app_'))));
            if (!empty($tables)) {
                $envPath = is_file($rootReal . '/.env') ? $rootReal . '/.env' : ($rootReal . '/application/.env');
                $env = parseDotEnvFile($envPath);
                $cfgPhp = parseMaposConfigPhpFiles($rootReal);
                $dbHost = ($env['DB_HOSTNAME'] ?? $env['DB_HOST'] ?? '') ?: ($cfgPhp['db_host'] ?: '127.0.0.1');
                $dbName = ($env['DB_DATABASE'] ?? $env['DB_NAME'] ?? '') ?: $cfgPhp['db_name'];
                $dbUser = ($env['DB_USERNAME'] ?? $env['DB_USER'] ?? '') ?: $cfgPhp['db_user'];
                $dbPass = ($env['DB_PASSWORD'] ?? $env['DB_PASS'] ?? '') ?: $cfgPhp['db_pass'];
                $dbPort = (int)(($env['DB_PORT'] ?? '') ?: ($cfgPhp['db_port'] ?: '3306'));
                mysqli_report(MYSQLI_REPORT_OFF);
                $conn = @new mysqli($dbHost, $dbUser, $dbPass, $dbName, $dbPort > 0 ? $dbPort : 3306);
                if ($conn->connect_errno) {
                    $warnings[] = 'Não foi possível remover as tabelas: ' . $conn->connect_error;
                } else {
                    foreach ($tables as $tbl) {
                        if (@$conn->query('DROP TABLE IF EXISTS `' . str_replace('`', '', $tbl) . '`')) {
                            $removed[] = 'Tabela ' . $tbl;
                        } else {
                            $warnings[] = 'Falha ao remover tabela ' . $tbl . ': ' . $conn->error;
                        }
                    }
                    $conn->close();
                }
            }
        }
    } else {
        $warnings[] = 'Pasta da base não encontrada; removido apenas o registro no Core.';
    }

    revokeModuleInstallationKeys($db, (int)($installationRow['id'] ?? 0), $slug);
    removeModulePainelConfig($installationRow, $slug);
    // Desinstalou: libera a cota de uso desta base p/ outra.
    if (function_exists('pmstoreCotaLiberar')
            && (int)($installationRow['id'] ?? 0) > 0) {
        pmstoreCotaLiberar($db, (string)($moduleRow['slug'] ?? $slug),
            (int)$installationRow['id'], 'Desinstalado da base');
    }
    return ['removed' => array_values(array_unique($removed)), 'warnings' => $warnings];
}

/**
 * Vinculo entre modulos: manifesto declara "requiresModules": ["slug", ...].
 * Instalar exige a dependencia ativa na mesma base; desinstalar/desativar
 * uma dependencia e bloqueado enquanto houver dependente ativo nela.
 */
function moduleRequiredSlugs(array $moduleRow): array {
    $manifest = json_decode((string)($moduleRow['manifest_json'] ?? '{}'), true) ?: [];
    $req = $manifest['requiresModules'] ?? [];
    return is_array($req) ? array_values(array_filter(array_map('strval', $req))) : [];
}

function moduleDependentsOnBase(LocalDbAdapter $db, string $slug, int $installationId): array {
    $st = $db->prepare("SELECT m.slug, m.name, m.display_name, m.manifest_json FROM ext_modules m
        JOIN ext_module_deployments d ON d.module_id = m.id AND d.installation_id = ? AND d.status = 'active'");
    $st->bind_param('i', $installationId);
    $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    return array_values(array_filter($rows, fn($r) => in_array($slug, moduleRequiredSlugs($r), true)));
}

function missingModuleDependenciesOnBase(LocalDbAdapter $db, array $moduleRow, int $installationId): array {
    $missing = [];
    foreach (moduleRequiredSlugs($moduleRow) as $reqSlug) {
        $st = $db->prepare("SELECT m.name, m.display_name FROM ext_modules m
            JOIN ext_module_deployments d ON d.module_id = m.id AND d.installation_id = ? AND d.status = 'active'
            WHERE m.slug = ? LIMIT 1");
        $st->bind_param('is', $installationId, $reqSlug);
        $st->execute();
        $found = $st->get_result()->fetch_assoc();
        $st->close();
        if (!$found) {
            $st2 = $db->prepare('SELECT name, display_name FROM ext_modules WHERE slug = ? LIMIT 1');
            $st2->bind_param('s', $reqSlug);
            $st2->execute();
            $cat = $st2->get_result()->fetch_assoc();
            $st2->close();
            $missing[] = ['slug' => $reqSlug, 'name' => $cat ? moduleDisplayName($cat) : formatModuleDisplayName('', $reqSlug), 'inCatalog' => (bool)$cat];
        }
    }
    return $missing;
}

/**
 * Marcador de versao: le SOMENTE o manifesto/version.txt de dentro do zip
 * (sem extrair nem manipular nada) e compara com o catalogo/Core atual.
 * Retorna ['ok'=>bool,'kind'=>core|module|pack,'name'=>,'version'=>,'current'=>,'error'=>]
 */
function checkImportVersionGuard(LocalDbAdapter $db, string $zipPath): array {
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) return ['ok' => false, 'error' => 'Não foi possível abrir o .zip para verificar a versão.'];
    $manifestRaw = null; $versionTxt = null; $manifestCount = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = str_replace('\\', '/', (string)$zip->getNameIndex($i));
        $lower = strtolower($name);
        if (str_ends_with($lower, 'mapos-module.json') || str_ends_with($lower, '/module.json') || $lower === 'module.json') {
            $manifestCount++;
            if ($manifestRaw === null) $manifestRaw = (string)$zip->getFromIndex($i);
        }
        if ($lower === 'version.txt') $versionTxt = trim((string)$zip->getFromIndex($i));
    }
    $zip->close();
    if ($manifestCount > 1) return ['ok' => true, 'kind' => 'pack'];
    if ($manifestRaw === null && function_exists('siteBaseInfoFromZip')) {
        $baseSite = siteBaseInfoFromZip($zipPath);
        if ($baseSite !== null) {
            $catalogo = siteBaseCatalogo($db, $baseSite['slug']);
            $atual = $catalogo['versao'] ?? null;
            if ($atual !== null
                && version_compare($baseSite['versao'], (string)$atual, '<')) {
                return ['ok' => false, 'kind' => 'base', 'name' => $baseSite['nome'],
                    'version' => $baseSite['versao'], 'current' => (string)$atual,
                    'error' => 'Importação bloqueada: "' . $baseSite['nome'] . '" v'
                        . $baseSite['versao'] . ' é mais antiga que a v' . $atual
                        . ' já no catálogo. Nada foi extraído ou alterado.'];
            }
            return ['ok' => true, 'kind' => 'base', 'name' => $baseSite['nome'],
                'version' => $baseSite['versao'], 'current' => $atual,
                'sameVersion' => $atual !== null
                    && version_compare($baseSite['versao'], (string)$atual, '==')];
        }
    }
    if ($manifestRaw !== null) {
        $manifest = json_decode($manifestRaw, true) ?: [];
        $slug = (string)($manifest['slug'] ?? '');
        $version = (string)($manifest['version'] ?? '');
        if ($slug === '' || $version === '') return ['ok' => true, 'kind' => 'module'];
        $st = $db->prepare('SELECT name, version FROM ext_modules WHERE slug = ? LIMIT 1');
        $st->bind_param('s', $slug);
        $st->execute();
        $current = $st->get_result()->fetch_assoc();
        $st->close();
        if ($current && version_compare($version, (string)$current['version'], '<') && !(($manifest['versionLineage'] ?? '') === 'pro' && preg_match('/^1\.[0-9]+\.[0-9]+$/', $version))) {
            $currentName = formatModuleDisplayName((string)$current['name'], $slug);
            return ['ok' => false, 'kind' => 'module', 'name' => $currentName, 'version' => $version, 'current' => (string)$current['version'],
                'error' => 'Importação bloqueada: "' . $currentName . '" v' . $version . ' é mais antiga que a v' . $current['version'] . ' já no catálogo. Nada foi extraído ou alterado.'];
        }
        return ['ok' => true, 'kind' => 'module', 'name' => formatModuleDisplayName((string)($manifest['name'] ?? ''), $slug), 'version' => $version, 'current' => $current['version'] ?? null,
            'sameVersion' => $current && version_compare($version, (string)$current['version'], '==')];
    }
    if ($versionTxt !== null && $versionTxt !== '') {
        if (version_compare($versionTxt, PAINEL_MASTER_VERSION, '<')) {
            return ['ok' => false, 'kind' => 'core', 'version' => $versionTxt, 'current' => PAINEL_MASTER_VERSION,
                'error' => 'Importação bloqueada: Core v' . $versionTxt . ' é mais antigo que o v' . PAINEL_MASTER_VERSION . ' instalado. Nada foi extraído ou alterado.'];
        }
        return ['ok' => true, 'kind' => 'core', 'version' => $versionTxt, 'current' => PAINEL_MASTER_VERSION,
            'sameVersion' => version_compare($versionTxt, PAINEL_MASTER_VERSION, '==')];
    }
    return ['ok' => true, 'kind' => 'unknown'];
}

/**
 * Atualização por GitHub (1.7.0m): baixa os .zip da última release do
 * repositório configurado e importa na ordem certa — Painel primeiro,
 * módulos depois, um por vez. Módulo que não está instalado é pulado.
 * Versão/compatibilidade passam pela guarda de importação de sempre;
 * backup do Core é feito antes (applyCoreUpdateZip) e o deploy nas
 * bases segue o fluxo normal (fila em segundo plano, não cancela ao
 * fechar a tela). Nada é publicado: só lê a release.
 * Retorna ['ok'=>bool,'resumo'=>string,'itens'=>[...]] com erro curto.
 */
function githubUpdateApply(LocalDbAdapter $db, array $cfg, string $repoUrl, array $currentUser): array
{
    $parsed = parseGitHubOwnerRepo($repoUrl);
    if (!$parsed) {
        return ['ok' => false, 'resumo' => 'Endereço do repositório GitHub inválido.', 'itens' => []];
    }
    $rel = httpJsonRequest('https://api.github.com/repos/' . $parsed['owner'] . '/' . $parsed['repo'] . '/releases/latest', '', 15);
    if (empty($rel['ok']) || !is_array($rel['data'])) {
        return ['ok' => false, 'resumo' => 'Nenhuma release encontrada nesse repositório. Confira o endereço ou importe por ZIP.', 'itens' => []];
    }
    $urls = [];
    foreach ((array)($rel['data']['assets'] ?? []) as $asset) {
        $nome = (string)($asset['name'] ?? '');
        $url = (string)($asset['browser_download_url'] ?? '');
        if (str_ends_with(strtolower($nome), '.zip') && $url !== '') {
            $urls[] = ['name' => $nome, 'url' => $url];
        }
    }
    if (!$urls && !empty($rel['data']['zipball_url'])) {
        $urls[] = ['name' => 'release.zip', 'url' => (string)$rel['data']['zipball_url']];
    }
    if (!$urls) {
        return ['ok' => false, 'resumo' => 'A release não tem arquivo .zip para baixar.', 'itens' => []];
    }
    $instalados = [];
    try {
        foreach ($db->query('SELECT slug FROM ext_modules')->fetch_all(MYSQLI_ASSOC) as $r) {
            $instalados[(string)$r['slug']] = true;
        }
    } catch (Throwable $e) {
    }
    $tmpDir = dirname(__DIR__) . '/storage/tmp_github_' . bin2hex(random_bytes(4));
    @mkdir($tmpDir, 0750, true);
    $baixados = [];
    foreach ($urls as $item) {
        $host = strtolower((string)parse_url($item['url'], PHP_URL_HOST));
        if (!in_array($host, ['github.com', 'api.github.com', 'codeload.github.com', 'objects.githubusercontent.com', 'release-assets.githubusercontent.com'], true)) {
            continue;
        }
        $dest = $tmpDir . '/' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $item['name']);
        $ctx = stream_context_create(array_merge(
            ['http' => ['method' => 'GET', 'timeout' => 120, 'ignore_errors' => true,
                'header' => "User-Agent: PAINEL-Master/" . PAINEL_MASTER_VERSION . "\r\nAccept: application/octet-stream\r\n"]],
            pmStreamTlsOpts(false)
        ));
        $bin = @file_get_contents($item['url'], false, $ctx);
        if ($bin === false || strlen($bin) < 100 || strlen($bin) > 200 * 1024 * 1024
            || @file_put_contents($dest, $bin) === false) {
            $baixados[] = ['name' => $item['name'], 'path' => '', 'type' => 'erro', 'detail' => 'não baixou'];
            continue;
        }
        $info = identifyImportPackage($dest);
        $baixados[] = ['name' => $item['name'], 'path' => $dest,
            'type' => (string)($info['type'] ?? 'unknown'), 'detail' => (string)($info['detail'] ?? '')];
    }
    $rank = static fn(array $it): int => $it['type'] === 'core' ? 0 : ($it['type'] === 'pack' ? 1 : 2);
    usort($baixados, static fn(array $a, array $b): int => $rank($a) <=> $rank($b));
    $itens = [];
    $okCount = 0;
    foreach ($baixados as $item) {
        if ($item['path'] === '' || $item['type'] === 'unknown' || $item['type'] === 'erro') {
            $itens[] = $item['name'] . ': pulado (' . ($item['detail'] ?: 'pacote não reconhecido') . ')';
            continue;
        }
        if ($item['type'] === 'base') {
            $infoBase = siteBaseInfoFromZip($item['path']);
            if (!$infoBase || !siteBasePorSlug($db, $infoBase['slug'])) {
                $itens[] = $item['name'] . ': pulado (base site não registrada; importe o ZIP em Módulos)';
                @unlink($item['path']);
                continue;
            }
        }
        if ($item['type'] === 'module') {
            // Só atualiza módulo já instalado.
            $slug = '';
            $zip = new ZipArchive();
            if ($zip->open($item['path']) === true) {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    if (str_ends_with(strtolower(str_replace('\\', '/', (string)$zip->getNameIndex($i))), 'mapos-module.json')) {
                        $man = json_decode((string)$zip->getFromIndex($i), true) ?: [];
                        $slug = (string)($man['slug'] ?? '');
                        break;
                    }
                }
                $zip->close();
            }
            if ($slug === '' || !isset($instalados[$slug])) {
                $itens[] = $item['name'] . ': pulado (módulo não instalado)';
                @unlink($item['path']);
                continue;
            }
        }
        $guard = checkImportVersionGuard($db, $item['path']);
        if (empty($guard['ok'])) {
            $itens[] = $item['name'] . ': ' . (string)($guard['error'] ?? 'versão não aceita');
            @unlink($item['path']);
            continue;
        }
        if ($item['type'] === 'core') {
            $res = applyCoreUpdateZip($db, $cfg, $item['path'], $currentUser);
            $itens[] = $item['name'] . ': ' . (!empty($res['ok'])
                ? 'Painel atualizado para v' . (string)($res['version'] ?? '')
                : 'falhou — ' . (string)($res['error'] ?? 'erro curto, veja a auditoria'));
            if (!empty($res['ok'])) $okCount++;
        } else {
            $res = importSingleModuleZipToDb($db, $item['path'], $item['name'], $currentUser, $cfg);
            $itens[] = $item['name'] . ': ' . (!empty($res['ok'])
                ? 'importado (confirme nas bases em Módulos)'
                : 'falhou — ' . (string)($res['error'] ?? 'erro curto, veja a auditoria'));
            if (!empty($res['ok'])) $okCount++;
        }
        @unlink($item['path']);
    }
    @rmdir($tmpDir);
    recordAudit($db, $okCount > 0 ? 'SUCCESS' : 'WARN', 'sistema', 'github.update_apply',
        'Atualização GitHub de ' . $repoUrl . ': ' . implode(' | ', $itens), $currentUser);
    return ['ok' => $okCount > 0, 'itens' => $itens,
        'resumo' => $okCount > 0
            ? 'Atualização aplicada: ' . implode(' · ', $itens)
            : 'Nada foi atualizado: ' . implode(' · ', $itens)];
}
