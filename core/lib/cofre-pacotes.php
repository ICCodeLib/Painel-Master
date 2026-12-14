<?php
declare(strict_types=1);
/**
 * Cofre de pacotes (1.10.6m): guarda o ZIP da última versão de cada
 * módulo importado/comprado/atualizado no Painel, com histórico curto
 * p/ reinstalar, restaurar e baixar sem depender de fora.
 * Arquivos em storage/package-vault/<slug>/ (deny), registro em
 * ext_package_vault. O ZIP "vivo" continua em storage/modules/<slug>.zip.
 */

function cofrePacotesDir(?string $dir = null): string {
    return $dir ?: dirname(__DIR__) . '/storage/package-vault';
}
function cofrePacotesSlug(string $slug): string {
    return preg_replace('/[^a-z0-9-]/', '-', strtolower(trim($slug))) ?: 'modulo';
}
function cofrePacotesGarantirTabela(LocalDbAdapter $db): void {
    static $feito = false;
    if ($feito) return;
    $feito = true;
    $sql = $db->driver === 'sqlite'
        ? "CREATE TABLE IF NOT EXISTS ext_package_vault (
            id INTEGER PRIMARY KEY AUTOINCREMENT, slug TEXT NOT NULL, name TEXT NOT NULL DEFAULT '',
            version TEXT NOT NULL DEFAULT '', file_name TEXT NOT NULL, sha256 TEXT NOT NULL,
            size_bytes INTEGER NOT NULL DEFAULT 0, origin TEXT NOT NULL DEFAULT 'importacao',
            is_latest INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL, created_by TEXT NOT NULL DEFAULT '')"
        : "CREATE TABLE IF NOT EXISTS ext_package_vault (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT, slug VARCHAR(120) NOT NULL, name VARCHAR(190) NOT NULL DEFAULT '',
            version VARCHAR(40) NOT NULL DEFAULT '', file_name VARCHAR(255) NOT NULL, sha256 CHAR(64) NOT NULL,
            size_bytes BIGINT NOT NULL DEFAULT 0, origin VARCHAR(40) NOT NULL DEFAULT 'importacao',
            is_latest TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME NOT NULL, created_by VARCHAR(190) NOT NULL DEFAULT '',
            PRIMARY KEY (id), KEY idx_vault_slug (slug, is_latest)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    try { $db->query($sql); } catch (Throwable $e) {}
}
function cofrePacotesRetencao(LocalDbAdapter $db): int {
    $n = (int)getSetting($db, 'package_vault_keep', '3');
    return max(1, min(20, $n ?: 3));
}
/** Guarda cópia do ZIP; mesma versão+hash só atualiza origem/data. */
function cofrePacotesGuardar(LocalDbAdapter $db, string $slug, string $name, string $version, string $zipPath, string $origin = 'importacao', string $actor = '', ?string $dir = null): array {
    $slug = cofrePacotesSlug($slug);
    if (!is_file($zipPath)) return ['ok' => false, 'erro' => 'ZIP não encontrado p/ guardar no cofre.'];
    $sha = (string)hash_file('sha256', $zipPath);
    $size = (int)filesize($zipPath);
    $base = cofrePacotesDir($dir);
    $slugDir = $base . '/' . $slug;
    if (!is_dir($slugDir)) @mkdir($slugDir, 0750, true);
    foreach ([$base, $slugDir] as $d) {
        if (!is_file($d . '/.htaccess')) @file_put_contents($d . '/.htaccess', "Require all denied\nDeny from all\n");
        if (!is_file($d . '/index.php')) @file_put_contents($d . '/index.php', "<?php http_response_code(403);\n");
    }
    $fileName = $slug . '-v' . preg_replace('/[^0-9A-Za-z.\-]/', '-', $version ?: '0') . '-' . substr($sha, 0, 12) . '.zip';
    $dest = $slugDir . '/' . $fileName;
    if (!is_file($dest) || hash_file('sha256', $dest) !== $sha) {
        $tmp = $dest . '.tmp' . getmypid();
        if (!@copy($zipPath, $tmp) || !@rename($tmp, $dest)) return ['ok' => false, 'erro' => 'Não consegui gravar o ZIP no cofre (permissão de storage/).'];
    }
    cofrePacotesGarantirTabela($db);
    $now = date('Y-m-d H:i:s');
    $exist = coreDbOne($db, 'SELECT id FROM ext_package_vault WHERE slug = ? AND sha256 = ? LIMIT 1', 'ss', [$slug, $sha]);
    coreDbExec($db, 'UPDATE ext_package_vault SET is_latest = 0 WHERE slug = ?', 's', [$slug]);
    if ($exist) {
        coreDbExec($db, 'UPDATE ext_package_vault SET name = ?, version = ?, file_name = ?, size_bytes = ?, origin = ?, is_latest = 1, created_at = ?, created_by = ? WHERE id = ?',
            'sssisssi', [$name, $version, $fileName, $size, $origin, $now, $actor, (int)$exist['id']]);
        $id = (int)$exist['id'];
    } else {
        coreDbExec($db, 'INSERT INTO ext_package_vault (slug, name, version, file_name, sha256, size_bytes, origin, is_latest, created_at, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?)',
            'sssssisss', [$slug, $name, $version, $fileName, $sha, $size, $origin, $now, $actor]);
        $id = (int)(coreDbOne($db, 'SELECT MAX(id) AS id FROM ext_package_vault')['id'] ?? 0);
    }
    cofrePacotesAplicarRetencao($db, $slug, $dir);
    return ['ok' => true, 'id' => $id, 'slug' => $slug, 'version' => $version, 'sha256' => $sha, 'size_bytes' => $size, 'file_name' => $fileName];
}
/** Mantém as N versões mais novas por módulo; nunca apaga a última. */
function cofrePacotesAplicarRetencao(LocalDbAdapter $db, ?string $slug = null, ?string $dir = null): int {
    cofrePacotesGarantirTabela($db);
    $keep = cofrePacotesRetencao($db);
    $slugs = $slug ? [cofrePacotesSlug($slug)]
        : array_column(coreDbAll($db, 'SELECT DISTINCT slug FROM ext_package_vault'), 'slug');
    $apagados = 0;
    foreach ($slugs as $s) {
        $rows = coreDbAll($db, 'SELECT id, file_name, is_latest FROM ext_package_vault WHERE slug = ? ORDER BY id DESC', 's', [$s]);
        foreach (array_slice($rows, $keep) as $r) {
            if (!empty($r['is_latest'])) continue;
            @unlink(cofrePacotesDir($dir) . '/' . $s . '/' . basename((string)$r['file_name']));
            coreDbExec($db, 'DELETE FROM ext_package_vault WHERE id = ?', 'i', [(int)$r['id']]);
            $apagados++;
        }
    }
    return $apagados;
}
/** Lista agrupada: última versão + histórico por módulo. */
function cofrePacotesListar(LocalDbAdapter $db, ?string $dir = null): array {
    cofrePacotesGarantirTabela($db);
    $rows = coreDbAll($db, 'SELECT * FROM ext_package_vault ORDER BY slug ASC, id DESC');
    $out = [];
    foreach ($rows as $r) {
        $r['path'] = cofrePacotesDir($dir) . '/' . $r['slug'] . '/' . basename((string)$r['file_name']);
        $r['existe'] = is_file($r['path']);
        $out[(string)$r['slug']][] = $r;
    }
    return $out;
}
function cofrePacotesLinha(LocalDbAdapter $db, int $id): ?array {
    cofrePacotesGarantirTabela($db);
    return coreDbOne($db, 'SELECT * FROM ext_package_vault WHERE id = ? LIMIT 1', 'i', [$id]);
}
/** Conferência: arquivo existe, SHA bate, ZIP abre e manifesto é do módulo/versão. */
function cofrePacotesConferir(LocalDbAdapter $db, int $id, ?string $dir = null): array {
    $r = cofrePacotesLinha($db, $id);
    if (!$r) return ['ok' => false, 'erro' => 'Pacote não encontrado no cofre.'];
    $path = cofrePacotesDir($dir) . '/' . $r['slug'] . '/' . basename((string)$r['file_name']);
    if (!is_file($path)) return ['ok' => false, 'erro' => 'Arquivo sumiu do servidor. Reimporte o módulo.'];
    if (hash_file('sha256', $path) !== (string)$r['sha256']) return ['ok' => false, 'erro' => 'Arquivo foi alterado (hash não bate).'];
    if (!class_exists('ZipArchive')) return ['ok' => true, 'aviso' => 'Hash ok; ZipArchive ausente p/ abrir o pacote.'];
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) return ['ok' => false, 'erro' => 'ZIP não abre.'];
    $manifesto = null;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $n = (string)$zip->getNameIndex($i);
        if (basename($n) === 'mapos-module.json' || basename($n) === 'base.json') { $manifesto = json_decode((string)$zip->getFromIndex($i), true); break; }
    }
    $zip->close();
    if (is_array($manifesto)) {
        $mslug = cofrePacotesSlug((string)($manifesto['slug'] ?? ''));
        if ($mslug !== '' && $mslug !== (string)$r['slug']) return ['ok' => false, 'erro' => 'Manifesto é de outro módulo/base (' . $mslug . ').'];
        $mver = ltrim((string)($manifesto['version'] ?? $manifesto['versao'] ?? ''), 'vV');
        if ($mver !== '' && $mver !== (string)$r['version']) return ['ok' => false, 'erro' => 'Versão do manifesto (' . $mver . ') difere da guardada (' . $r['version'] . ').'];
    }
    return ['ok' => true, 'slug' => $r['slug'], 'version' => $r['version']];
}
/**
 * Restaura p/ o catálogo vivo (storage/modules/<slug>.zip + ext_modules).
 * Não instala nas bases: depois é Instalar/Associar na tela de Módulos.
 */
function cofrePacotesRestaurar(LocalDbAdapter $db, int $id, string $actor = '', ?string $dir = null, ?string $modulesDir = null): array {
    $check = cofrePacotesConferir($db, $id, $dir);
    if (!$check['ok']) return $check;
    $r = cofrePacotesLinha($db, $id);
    $srcBase = cofrePacotesDir($dir) . '/' . $r['slug'] . '/' . basename((string)$r['file_name']);
    if (function_exists('siteBaseInfoFromZip') && siteBaseInfoFromZip($srcBase) !== null) {
        $basesDir = dirname(__DIR__) . '/storage/bases';
        if (!is_dir($basesDir)) @mkdir($basesDir, 0750, true);
        if (!@copy($srcBase, $basesDir . '/' . $r['slug'] . '.zip')) {
            return ['ok' => false, 'erro' => 'Não consegui restaurar o ZIP da base site.'];
        }
        setSetting($db, 'site_base_catalog_' . $r['slug'], (string)json_encode([
            'versao' => (string)$r['version'], 'nome' => (string)$r['name'],
            'recurso_pro' => 'site-pro', 'importado_em' => date('c')], JSON_UNESCAPED_UNICODE));
        coreDbExec($db, 'UPDATE ext_package_vault SET is_latest = 0 WHERE slug = ?', 's', [(string)$r['slug']]);
        coreDbExec($db, 'UPDATE ext_package_vault SET is_latest = 1 WHERE id = ?', 'i', [$id]);
        return ['ok' => true, 'base' => true, 'slug' => $r['slug'],
            'name' => $r['name'], 'version' => $r['version']];
    }
    $src = cofrePacotesDir($dir) . '/' . $r['slug'] . '/' . basename((string)$r['file_name']);
    $modDir = $modulesDir ?: dirname(__DIR__) . '/storage/modules';
    if (!is_dir($modDir)) @mkdir($modDir, 0750, true);
    $dest = $modDir . '/' . $r['slug'] . '.zip';
    $tmp = $dest . '.tmp' . getmypid();
    if (!@copy($src, $tmp) || !@rename($tmp, $dest)) return ['ok' => false, 'erro' => 'Não consegui restaurar o ZIP p/ o catálogo.'];
    // Atualiza versão/manifesto do catálogo a partir do próprio pacote.
    $manifest = [];
    if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($src) === true) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                if (basename((string)$zip->getNameIndex($i)) === 'mapos-module.json') {
                    $manifest = json_decode((string)$zip->getFromIndex($i), true) ?: [];
                    break;
                }
            }
            $zip->close();
        }
    }
    try {
        if ($manifest) {
            coreDbExec($db, 'UPDATE ext_modules SET version = ?, manifest_json = ? WHERE slug = ?', 'sss',
                [(string)$r['version'], json_encode($manifest, JSON_UNESCAPED_UNICODE), (string)$r['slug']]);
        } else {
            coreDbExec($db, 'UPDATE ext_modules SET version = ? WHERE slug = ?', 'ss', [(string)$r['version'], (string)$r['slug']]);
        }
    } catch (Throwable $e) {}
    coreDbExec($db, 'UPDATE ext_package_vault SET is_latest = 0 WHERE slug = ?', 's', [(string)$r['slug']]);
    coreDbExec($db, 'UPDATE ext_package_vault SET is_latest = 1 WHERE id = ?', 'i', [$id]);
    return ['ok' => true, 'slug' => $r['slug'], 'name' => $r['name'], 'version' => $r['version']];
}
/** Semeia o cofre com o que já está no catálogo (storage/modules/*.zip). */
function cofrePacotesSemearCatalogo(LocalDbAdapter $db, string $actor = '', ?string $dir = null, ?string $modulesDir = null): int {
    cofrePacotesGarantirTabela($db);
    $modDir = $modulesDir ?: dirname(__DIR__) . '/storage/modules';
    $n = 0;
    try { $mods = coreDbAll($db, 'SELECT slug, name, version FROM ext_modules'); } catch (Throwable $e) { $mods = []; }
    foreach ($mods as $m) {
        $zip = $modDir . '/' . cofrePacotesSlug((string)$m['slug']) . '.zip';
        if (!is_file($zip)) continue;
        $sha = (string)hash_file('sha256', $zip);
        if (coreDbOne($db, 'SELECT id FROM ext_package_vault WHERE slug = ? AND sha256 = ? LIMIT 1', 'ss', [(string)$m['slug'], $sha])) continue;
        if (cofrePacotesGuardar($db, (string)$m['slug'], (string)$m['name'], (string)$m['version'], $zip, 'catalogo', $actor, $dir)['ok']) $n++;
    }
    return $n;
}
