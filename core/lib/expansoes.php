<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: expansoes
 * Expansões do Painel (módulos target=painel: telas, instalação, config).
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */


/* ---------------------------------------------------------------------
 * Módulos de expansão do Painel ("target": "painel")
 * ------------------------------------------------------------------- */

/**
 * Destino do módulo: 'painel' (expansão do Painel) ou 'base' (padrão,
 * módulos atuais). Aceita linha de ext_modules (manifest_json), linha
 * de join (mod_manifest) ou o manifesto decodificado. Canônico:
 * "target": "painel"; alias aceito: "targetArea": "painel".
 */
function moduleTarget(array $rowOrManifest): string {
    $manifest = $rowOrManifest;
    if (isset($rowOrManifest['manifest_json'])) {
        $manifest = json_decode((string)$rowOrManifest['manifest_json'], true) ?: [];
    } elseif (isset($rowOrManifest['mod_manifest'])) {
        $manifest = json_decode((string)$rowOrManifest['mod_manifest'], true) ?: [];
    }
    $slug = strtolower(trim((string)($rowOrManifest['slug'] ?? $manifest['slug'] ?? '')));
    // PM Store é expansão do Painel; slug antigo da base também não
    // instala mais em base (só desinstalar o legado).
    if (in_array($slug, ['painel-pm-store', 'mapos-pm-store'], true)) return 'painel';
    $target = strtolower(trim((string)($manifest['target'] ?? $manifest['targetArea'] ?? 'base')));
    return $target === 'painel' ? 'painel' : 'base';
}

function moduleTargetIsPainel(array $rowOrManifest): bool {
    return moduleTarget($rowOrManifest) === 'painel';
}

function ensurePainelExpansionSchema(LocalDbAdapter $db): void {
    frenteCExecDdl($db, [
        "CREATE TABLE IF NOT EXISTS ext_painel_expansions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            module_id INTEGER NOT NULL UNIQUE,
            slug TEXT NOT NULL UNIQUE,
            installed_version TEXT NOT NULL DEFAULT '',
            status TEXT NOT NULL DEFAULT 'active',
            screens_json TEXT NOT NULL DEFAULT '[]',
            scopes_json TEXT NOT NULL DEFAULT '[]',
            last_backup TEXT NULL,
            installed_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS ext_painel_expansion_config (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            slug TEXT NOT NULL,
            config_key TEXT NOT NULL,
            config_value TEXT NULL,
            updated_by TEXT NOT NULL DEFAULT '',
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(slug, config_key)
        )",
    ], [
        "CREATE TABLE IF NOT EXISTS ext_painel_expansions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            module_id INT NOT NULL, slug VARCHAR(120) NOT NULL,
            installed_version VARCHAR(40) NOT NULL DEFAULT '',
            status VARCHAR(16) NOT NULL DEFAULT 'active',
            screens_json TEXT NOT NULL, scopes_json TEXT NOT NULL,
            last_backup VARCHAR(255) NULL,
            installed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id), UNIQUE KEY uq_expansion_module (module_id),
            UNIQUE KEY uq_expansion_slug (slug)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS ext_painel_expansion_config (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            slug VARCHAR(120) NOT NULL, config_key VARCHAR(120) NOT NULL,
            config_value TEXT NULL, updated_by VARCHAR(180) NOT NULL DEFAULT '',
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id), UNIQUE KEY uq_expansion_config (slug, config_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ]);
}

/** Escopos da API de conexão que uma expansão pode declarar. */
function painelExpansionAllowedScopes(): array {
    return ['read:status', 'read:installations', 'read:modules', 'read:billing', 'read:credits', 'write:credits'];
}

/**
 * Telas declaradas no manifesto (painelScreens). Sem declaração, usa
 * screens/main.html se existir no pacote. Arquivo sempre .html seguro.
 */
function painelExpansionScreens(array $manifest): array {
    $screens = [];
    foreach ((array)($manifest['painelScreens'] ?? []) as $s) {
        if (!is_array($s)) continue;
        $file = ltrim(str_replace('\\', '/', (string)($s['file'] ?? '')), '/');
        if ($file === '' || str_contains($file, '..') || !str_ends_with(strtolower($file), '.html')) continue;
        $id = preg_replace('/[^a-z0-9-]/', '-', strtolower((string)($s['id'] ?? pathinfo($file, PATHINFO_FILENAME))));
        $screens[] = [
            'id' => trim((string)$id, '-') ?: 'main',
            'title' => trim((string)($s['title'] ?? 'Tela')) ?: 'Tela',
            'icon' => trim((string)($s['icon'] ?? 'bx-extension')),
            'file' => $file,
        ];
    }
    if (empty($screens)) {
        $screens[] = ['id' => 'main', 'title' => 'Principal', 'icon' => 'bx-extension', 'file' => 'screens/main.html'];
    }
    return $screens;
}

/** Escopos declarados (apiScopes), filtrados para os permitidos. */
function painelExpansionScopes(array $manifest): array {
    $declared = array_map('strval', (array)($manifest['apiScopes'] ?? []));
    return array_values(array_intersect($declared, painelExpansionAllowedScopes()));
}

/** Papel mínimo do Painel para abrir a expansão (padrão: admin). */
function painelExpansionMinRole(array $manifest): string {
    $role = strtolower(trim((string)($manifest['permissions']['panelRole'] ?? 'admin')));
    return in_array($role, ['admin', 'auditor'], true) ? $role : 'admin';
}

function painelExpansionDir(string $slug): string {
    $safe = preg_replace('/[^a-z0-9-]/', '-', strtolower($slug));
    return dirname(__DIR__) . '/storage/modules/' . $safe;
}

/** Extensões declarativas aceitas numa expansão (nunca código do servidor). */
function painelExpansionAllowedExtensions(): array {
    return ['html', 'htm', 'js', 'css', 'json', 'md', 'txt', 'svg', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'ico', 'woff', 'woff2'];
}

/**
 * Instala/atualiza a expansão a partir do ZIP já guardado no catálogo
 * (storage/modules/<slug>.zip, gravado pela importação única): extrai
 * só arquivos declarativos para storage/modules/<slug>/, com backup da
 * pasta anterior em storage/modules/.backups/. PHP e demais executáveis
 * do pacote são ignorados com aviso — nunca executados.
 */
function painelExpansionInstall(LocalDbAdapter $db, array $moduleRow, array $actor): array {
    ensurePainelExpansionSchema($db);
    $slug = preg_replace('/[^a-z0-9-]/', '-', strtolower((string)($moduleRow['slug'] ?? '')));
    $manifest = json_decode((string)($moduleRow['manifest_json'] ?? '{}'), true) ?: [];
    if (!moduleTargetIsPainel($manifest)) {
        return ['ok' => false, 'error' => 'Módulo não é expansão do Painel ("target": "painel" ausente).'];
    }
    $zipPath = dirname(__DIR__) . '/storage/modules/' . $slug . '.zip';
    if (!is_file($zipPath) || !class_exists('ZipArchive')) {
        return ['ok' => false, 'error' => 'Pacote da expansão não encontrado em storage/modules/. Reimporte o .zip.'];
    }
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) {
        return ['ok' => false, 'error' => 'Pacote da expansão inválido ou corrompido.'];
    }
    // Prefixo comum (pasta raiz do pacote, onde está o manifesto).
    $prefix = '';
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = str_replace('\\', '/', (string)$zip->getNameIndex($i));
        if (str_ends_with(strtolower($name), 'mapos-module.json')) {
            $dir = trim(dirname($name), '.');
            $prefix = ($dir === '' || $dir === '.') ? '' : $dir . '/';
            break;
        }
    }
    $destDir = painelExpansionDir($slug);
    $backupRel = null;
    if (is_dir($destDir)) {
        $backupDir = dirname(__DIR__) . '/storage/modules/.backups';
        if (!is_dir($backupDir)) @mkdir($backupDir, 0750, true);
        $backupRel = '.backups/' . $slug . '_' . date('Ymd_His');
        @rename($destDir, dirname(__DIR__) . '/storage/modules/' . $backupRel);
    }
    if (!is_dir($destDir)) @mkdir($destDir, 0750, true);
    $written = 0;
    $skipped = [];
    $allowed = painelExpansionAllowedExtensions();
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = str_replace('\\', '/', (string)$zip->getNameIndex($i));
        if (str_ends_with($name, '/') || str_contains($name, '..')) continue;
        if ($prefix !== '' && !str_starts_with($name, $prefix)) continue;
        $rel = ltrim($prefix !== '' ? substr($name, strlen($prefix)) : $name, '/');
        if ($rel === '' || str_starts_with($rel, '__MACOSX/')) continue;
        $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed, true) && !in_array(strtoupper(basename($rel)), ['LICENSE', 'CHANGELOG'], true)) {
            $skipped[] = $rel;
            continue;
        }
        $content = $zip->getFromIndex($i);
        if ($content === false) continue;
        $dest = $destDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        if (!is_dir(dirname($dest))) @mkdir(dirname($dest), 0750, true);
        if (@file_put_contents($dest, $content, LOCK_EX) !== false) $written++;
    }
    $zip->close();
    // Guarda anti-execução/listagem dentro da pasta da expansão.
    @file_put_contents($destDir . '/index.php', "<?php http_response_code(403); exit('Acesso direto negado.');\n");
    @file_put_contents($destDir . '/.pm-version', (string)($moduleRow['version'] ?? ''));
    $screens = painelExpansionScreens($manifest);
    $scopes = painelExpansionScopes($manifest);
    $existing = frenteCDbOne($db, 'SELECT id FROM ext_painel_expansions WHERE slug = ? LIMIT 1', 's', [$slug]);
    if ($existing) {
        frenteCDbExec($db,
            "UPDATE ext_painel_expansions SET module_id = ?, installed_version = ?, status = 'active',
             screens_json = ?, scopes_json = ?, last_backup = ?, updated_at = CURRENT_TIMESTAMP WHERE slug = ?",
            'isssss', [(int)$moduleRow['id'], (string)$moduleRow['version'],
                json_encode($screens, JSON_UNESCAPED_UNICODE), json_encode($scopes), $backupRel, $slug]);
    } else {
        frenteCDbExec($db,
            'INSERT INTO ext_painel_expansions (module_id, slug, installed_version, status, screens_json, scopes_json, last_backup)
             VALUES (?, ?, ?, \'active\', ?, ?, ?)',
            'isssss', [(int)$moduleRow['id'], $slug, (string)$moduleRow['version'],
                json_encode($screens, JSON_UNESCAPED_UNICODE), json_encode($scopes), $backupRel]);
    }
    $warnings = [];
    if (!empty($skipped)) {
        $warnings[] = count($skipped) . ' arquivo(s) não declarativo(s) ignorado(s) (expansão não executa código do servidor): '
            . implode(', ', array_slice($skipped, 0, 5));
    }
    $hasScreen = false;
    foreach ($screens as $s) {
        if (is_file($destDir . '/' . $s['file'])) { $hasScreen = true; break; }
    }
    if (!$hasScreen) $warnings[] = 'Nenhuma tela declarada encontrada no pacote (esperado screens/main.html ou painelScreens).';
    appendPhpModuleConsole($db, (int)$moduleRow['id'], empty($warnings) ? 'OK' : 'WARN', 'expansao',
        'Expansão do Painel instalada/atualizada (v' . $moduleRow['version'] . ', ' . $written . ' arquivo(s)'
        . ($backupRel ? ', backup em storage/modules/' . $backupRel : '') . ').'
        . (!empty($warnings) ? ' Avisos: ' . implode('; ', $warnings) : ''));
    recordAudit($db, empty($warnings) ? 'SUCCESS' : 'WARN', 'modulo', 'expansion.install',
        'Expansão do Painel "' . moduleDisplayName($moduleRow) . '" v' . $moduleRow['version'] . ' instalada (' . $written . ' arquivo(s)).', $actor);
    return ['ok' => true, 'written' => $written, 'warnings' => $warnings, 'backup' => $backupRel];
}

/** Garante extração na versão do catálogo (cobre pacote com vários módulos). */
function painelExpansionEnsureInstalled(LocalDbAdapter $db, array $moduleRow, array $actor): array {
    ensurePainelExpansionSchema($db);
    $slug = preg_replace('/[^a-z0-9-]/', '-', strtolower((string)($moduleRow['slug'] ?? '')));
    $row = frenteCDbOne($db, 'SELECT * FROM ext_painel_expansions WHERE slug = ? LIMIT 1', 's', [$slug]);
    $versionFile = painelExpansionDir($slug) . '/.pm-version';
    $onDisk = is_file($versionFile) ? trim((string)@file_get_contents($versionFile)) : '';
    if ($row && $row['status'] === 'active' && $onDisk === (string)$moduleRow['version']) {
        return ['ok' => true, 'written' => 0, 'warnings' => []];
    }
    return painelExpansionInstall($db, $moduleRow, $actor);
}

/**
 * Desinstala a expansão: backup (pasta + ZIP movidos para .backups/),
 * remove estado/configurações e, se pedido, o catálogo. Nunca toca em
 * base alguma (expansão não grava na base).
 */
function painelExpansionUninstall(LocalDbAdapter $db, array $moduleRow, bool $removeCatalog, array $actor): array {
    ensurePainelExpansionSchema($db);
    $slug = preg_replace('/[^a-z0-9-]/', '-', strtolower((string)($moduleRow['slug'] ?? '')));
    $backupDir = dirname(__DIR__) . '/storage/modules/.backups';
    if (!is_dir($backupDir)) @mkdir($backupDir, 0750, true);
    $stamp = date('Ymd_His');
    $moved = [];
    $dir = painelExpansionDir($slug);
    if (is_dir($dir) && @rename($dir, $backupDir . '/' . $slug . '_desinstalar_' . $stamp)) {
        $moved[] = '.backups/' . $slug . '_desinstalar_' . $stamp;
    }
    $zipPath = dirname(__DIR__) . '/storage/modules/' . $slug . '.zip';
    if ($removeCatalog && is_file($zipPath) && @rename($zipPath, $backupDir . '/' . $slug . '_desinstalar_' . $stamp . '.zip')) {
        $moved[] = '.backups/' . $slug . '_desinstalar_' . $stamp . '.zip';
    }
    frenteCDbExec($db, 'DELETE FROM ext_painel_expansions WHERE slug = ?', 's', [$slug]);
    frenteCDbExec($db, 'DELETE FROM ext_painel_expansion_config WHERE slug = ?', 's', [$slug]);
    if ($removeCatalog) {
        frenteCDbExec($db, 'DELETE FROM ext_modules WHERE id = ?', 'i', [(int)$moduleRow['id']]);
    }
    recordAudit($db, 'WARN', 'modulo', 'expansion.uninstall',
        'Expansão do Painel "' . moduleDisplayName($moduleRow) . '" desinstalada'
        . ($removeCatalog ? ' e removida do catálogo' : '')
        . ' (backup: ' . ($moved ? implode(', ', $moved) : 'sem arquivos') . ').', $actor);
    return ['ok' => true, 'backup' => $moved];
}

/** Configurações efetivas da expansão (configSchema do manifesto + salvas). */
function painelExpansionConfigEffective(LocalDbAdapter $db, array $moduleRow): array {
    ensurePainelExpansionSchema($db);
    $manifest = json_decode((string)($moduleRow['manifest_json'] ?? '{}'), true) ?: [];
    $schema = function_exists('moduleConfigSchemaNormalize') ? moduleConfigSchemaNormalize($manifest) : [];
    $stored = [];
    foreach (frenteCDbAll($db, 'SELECT config_key, config_value FROM ext_painel_expansion_config WHERE slug = ?', 's', [(string)$moduleRow['slug']]) as $r) {
        $stored[(string)$r['config_key']] = $r['config_value'];
    }
    $values = [];
    foreach ($schema as $field) {
        $key = (string)($field['key'] ?? '');
        if ($key === '') continue;
        $values[$key] = array_key_exists($key, $stored) ? $stored[$key] : ($field['defaultValue'] ?? null);
    }
    return ['schema' => $schema, 'values' => $values];
}

function painelExpansionConfigSave(LocalDbAdapter $db, array $moduleRow, array $posted, array $actor): array {
    ensurePainelExpansionSchema($db);
    $manifest = json_decode((string)($moduleRow['manifest_json'] ?? '{}'), true) ?: [];
    $schema = function_exists('moduleConfigSchemaNormalize') ? moduleConfigSchemaNormalize($manifest) : [];
    $saved = 0;
    foreach ($schema as $field) {
        $key = (string)($field['key'] ?? '');
        if ($key === '' || !array_key_exists($key, $posted)) continue;
        $value = $posted[$key];
        if (($field['type'] ?? '') === 'boolean') $value = !empty($value) ? '1' : '0';
        $value = is_scalar($value) ? (string)$value : json_encode($value, JSON_UNESCAPED_UNICODE);
        $existing = frenteCDbOne($db,
            'SELECT id FROM ext_painel_expansion_config WHERE slug = ? AND config_key = ? LIMIT 1',
            'ss', [(string)$moduleRow['slug'], $key]);
        if ($existing) {
            frenteCDbExec($db,
                'UPDATE ext_painel_expansion_config SET config_value = ?, updated_by = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?',
                'ssi', [$value, (string)($actor['name'] ?? ''), (int)$existing['id']]);
        } else {
            frenteCDbExec($db,
                'INSERT INTO ext_painel_expansion_config (slug, config_key, config_value, updated_by) VALUES (?, ?, ?, ?)',
                'ssss', [(string)$moduleRow['slug'], $key, $value, (string)($actor['name'] ?? '')]);
        }
        $saved++;
    }
    recordAudit($db, 'SUCCESS', 'modulo', 'expansion.config',
        'Configurações da expansão "' . moduleDisplayName($moduleRow) . '" salvas (' . $saved . ' campo(s)).', $actor);
    return ['ok' => true, 'saved' => $saved];
}
