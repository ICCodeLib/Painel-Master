<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: base-restauracao
 * Restauração de fábrica da base e arquivos originais via GitHub.
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */


/** Restauração de arquivo original da base via GitHub (genérica por plugin). */
function fetchBaseOriginalFileFromGitHub(array $installationRow, string $version, string $relPath): array {
    $plugin = basePluginForInstallation($installationRow);
    if (!in_array('github_restore', $plugin['capabilities'], true)) {
        return ['ok' => false, 'error' => 'A base ' . $plugin['label'] . ' não oferece restauração via GitHub.'];
    }
    return fetchOfficialMaposFileFromGitHubPhp((string)$plugin['githubRepo'], $version, $relPath);
}

function restoreBaseOriginalFileFromGitHub(array $installationRow, string $version, string $relPath): array {
    $plugin = basePluginForInstallation($installationRow);
    if (!in_array('github_restore', $plugin['capabilities'], true)) {
        return ['ok' => false, 'error' => 'A base ' . $plugin['label'] . ' não oferece restauração via GitHub.'];
    }
    return restoreOfficialMaposFileFromGitHubPhp($installationRow, (string)$plugin['githubRepo'], $version, $relPath);
}

/**
 * Restauração em lote "modo de fábrica" dos arquivos da base alterados
 * pelos módulos (contrato: docs/RESTAURACAO-FABRICA.md).
 *
 * O Painel (Core) só mexe em arquivo da base que ele mesmo conhece:
 * alvos de patch declarados nos manifestos dos módulos implantados,
 * arquivos implantados dos ZIPs salvos (files/), arquivos da central
 * de configurações do Core e arquivos com marcadores do Painel
 * (MAPOS_MODULE:/MAPOS_EXTRA_ITEM:/MAPOS_EXTRAS_MENU, inclusive
 * órfãos de módulo já fora do catálogo). Arquivo nativo volta ao
 * original da tag exata da versão da base no GitHub; sem rede/tag,
 * remove só os trechos marcados. Arquivo só de módulo (sem original)
 * é removido, sempre com backup prévio de tudo.
 *
 * NUNCA toca: .env, banco de dados, uploads/anexos, cache (inclusive
 * pm_<slug>_painel.json e flags .disabled), backups, logs, vendor e
 * arquivos de dados do usuário. Catálogo, configurações e tabelas
 * app_ dos módulos são preservados; as implantações são marcadas
 * inativas/desconectadas e as chaves revogadas — para voltar, basta
 * reimplantar pelo Painel.
 */
function baseFactoryCleanRel(string $rel): string {
    $rel = ltrim(str_replace('\\', '/', trim($rel)), '/');
    $parts = [];
    foreach (explode('/', $rel) as $part) {
        if ($part === '' || $part === '.') continue;
        if ($part === '..') return '';
        $parts[] = $part;
    }
    return implode('/', $parts);
}

/** Motivo de proteção (arquivo intocável) ou null se pode ser tratado. */
function baseFactoryProtectedReason(string $rel): ?string {
    $rel = baseFactoryCleanRel($rel);
    if ($rel === '') return 'caminho inválido';
    $lower = strtolower($rel);
    $base = basename($lower);
    if ($base === '.env' || str_starts_with($base, '.env.')) {
        return 'arquivo de ambiente/credenciais (.env) — nunca tocado';
    }
    if (in_array($lower, [
        'application/config/database.php',
        'application/config/config.php',
        'config.php',
    ], true)) {
        return 'configuração/credenciais da base — nunca tocado';
    }
    foreach ([
        'uploads/' => 'uploads/anexos do usuário — nunca tocado',
        'application/uploads/' => 'uploads/anexos do usuário — nunca tocado',
        'application/cache/' => 'cache de dados da base — nunca tocado',
        'application/backups/' => 'backups da base — nunca tocado',
        'application/logs/' => 'logs da base — nunca tocado',
        'application/vendor/' => 'dependências (vendor) — nunca tocado',
        'vendor/' => 'dependências (vendor) — nunca tocado',
        'storage/' => 'dados/arquivos do usuário (storage) — nunca tocado',
        'install/' => 'instalador da base — nunca tocado',
    ] as $prefix => $reason) {
        if (str_starts_with($lower, $prefix)) return $reason;
    }
    if (preg_match('/\.(sqlite3?|db|sql|dump)$/i', $lower)) {
        return 'arquivo de banco de dados — nunca tocado';
    }
    return null;
}

/**
 * Remove os trechos marcados do Painel de um conteúdo (snippets de
 * módulo, itens do menu Extras e a seção Extras inteira).
 * Retorna [conteúdo, nº de trechos removidos].
 */
function baseFactoryStripModuleSnippets(string $content): array {
    $removed = 0;
    $patterns = [
        // Seção Extras inteira (com os itens dentro).
        '/[ \t]*<!-- MAPOS_EXTRAS_MENU:START -->.*?<!-- MAPOS_EXTRAS_MENU:END -->[ \t]*\r?\n?/s',
        // Itens soltos do menu Extras (órfãos fora da seção).
        '/[ \t]*<!-- MAPOS_EXTRA_ITEM:[a-z0-9-]+:START -->.*?<!-- MAPOS_EXTRA_ITEM:[a-z0-9-]+:END -->[ \t]*\r?\n?/s',
        // Snippets de patch de qualquer módulo (inclusive php_config,
        // cujos marcadores vão em comentário de linha "//").
        '/^[ \t]*(?:\/\/[ \t]*)?<!-- MAPOS_MODULE:[a-z0-9-]+:START -->.*?<!-- MAPOS_MODULE:[a-z0-9-]+:END -->[ \t]*\r?\n?/ms',
    ];
    foreach ($patterns as $pattern) {
        $content = (string)preg_replace_callback($pattern, static function () use (&$removed): string {
            $removed++;
            return '';
        }, $content);
    }
    // Marcador órfão do menu (sem seção) e linhas só com marcador.
    $content = str_replace('<!-- MAPOS_EXTRAS_MENU_ITEMS -->', '', $content);
    return [$content, $removed];
}

/** Arquivos implantados conhecidos do ZIP salvo do módulo (files/). */
function baseFactoryModuleZipFiles(string $slug): array {
    $safeSlug = preg_replace('/[^a-z0-9-]/', '-', strtolower($slug));
    $zipPath = dirname(__DIR__) . '/storage/modules/' . $safeSlug . '.zip';
    if (!is_file($zipPath) || !class_exists('ZipArchive')) return [];
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) return [];
    $files = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entry = str_replace('\\', '/', (string)$zip->getNameIndex($i));
        if (str_ends_with($entry, '/') || str_contains($entry, '..')) continue;
        $pos = strpos($entry, 'files/');
        if ($pos === false) continue;
        $rel = baseFactoryCleanRel(substr($entry, $pos + 6));
        if ($rel !== '') $files[] = $rel;
    }
    $zip->close();
    return array_values(array_unique($files));
}

/**
 * Varredura de marcadores do Painel nas pastas de código da base
 * (pega snippet órfão de módulo que já saiu do catálogo/implantação).
 * Retorna [rel => [slugs...], nº de arquivos varridos].
 */
function baseFactoryScanMarkers(string $rootReal): array {
    $found = [];
    $scanned = 0;
    foreach (['application/views', 'application/config', 'application/controllers',
              'application/core', 'application/helpers', 'application/libraries'] as $dirRel) {
        $dir = $rootReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $dirRel);
        if (!is_dir($dir)) continue;
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $info) {
            if (!$info->isFile() || $info->isLink()) continue;
            if (strtolower($info->getExtension()) !== 'php') continue;
            if ($info->getSize() > 2 * 1024 * 1024) continue;
            $full = $info->getPathname();
            $rel = baseFactoryCleanRel(substr($full, strlen($rootReal)));
            if ($rel === '' || baseFactoryProtectedReason($rel) !== null) continue;
            $scanned++;
            $content = (string)@file_get_contents($full);
            if (!str_contains($content, 'MAPOS_MODULE:')
                && !str_contains($content, 'MAPOS_EXTRA_ITEM:')
                && !str_contains($content, 'MAPOS_EXTRAS_MENU')) {
                continue;
            }
            $slugs = [];
            if (preg_match_all('/MAPOS_(?:MODULE|EXTRA_ITEM):([a-z0-9-]+)(?::|--)/', $content, $m)) {
                $slugs = array_values(array_unique($m[1]));
            }
            if (str_contains($content, 'MAPOS_EXTRAS_MENU')) $slugs[] = '(menu Extras)';
            $found[$rel] = array_values(array_unique($slugs));
        }
    }
    return [$found, $scanned];
}

/** Raiz da base válida para o modo de fábrica (sem fallback perigoso). */
function baseFactoryRoot(array $installationRow): ?string {
    $saved = trim((string)($installationRow['mapos_root_path'] ?? ''));
    if ($saved === '') return null;
    $rootReal = @realpath($saved);
    if (!$rootReal || !is_dir($rootReal . DIRECTORY_SEPARATOR . 'application')) return null;
    $painelReal = @realpath(dirname(__DIR__));
    if ($painelReal && ($rootReal === $painelReal
        || str_starts_with($rootReal, $painelReal . DIRECTORY_SEPARATOR))) {
        return null;
    }
    return $rootReal;
}

/**
 * Plano do modo de fábrica (somente leitura): lista o que será
 * restaurado/removido/ignorado, comparando com o original da tag
 * exata da versão da base quando $compareOriginal.
 */
function baseFactoryRestorePlan(LocalDbAdapter $db, array $installationRow, bool $compareOriginal = true): array {
    $plugin = basePluginForInstallation($installationRow);
    if (!in_array('github_restore', $plugin['capabilities'], true)) {
        return ['ok' => false, 'error' => 'A base ' . $plugin['label'] . ' não oferece restauração de originais.'];
    }
    $rootReal = baseFactoryRoot($installationRow);
    if (!$rootReal) {
        return ['ok' => false, 'error' => 'Pasta da base não encontrada ou inválida no caminho salvo desta instalação. Confira o caminho em Ambientes antes do modo de fábrica.'];
    }
    $version = ltrim(trim((string)($installationRow['mapos_version'] ?? '')), 'vV');
    $instId = (int)($installationRow['id'] ?? 0);

    $deployments = [];
    try {
        $st = $db->prepare(
            'SELECT d.id AS deployment_id, d.status, d.connection_status, d.installed_version,
                    m.id AS module_id, m.slug, m.name, m.display_name, m.manifest_json
             FROM ext_module_deployments d JOIN ext_modules m ON m.id = d.module_id
             WHERE d.installation_id = ? ORDER BY m.slug ASC'
        );
        $st->bind_param('i', $instId);
        $st->execute();
        $deployments = $st->get_result()->fetch_all(MYSQLI_ASSOC);
        $st->close();
    } catch (Throwable $e) {
        $deployments = [];
    }

    $items = [];
    $add = static function (string $rel, string $kind, string $origin, string $reason) use (&$items, $rootReal): void {
        $rel = baseFactoryCleanRel($rel);
        if ($rel === '') return;
        $full = $rootReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        if (!is_file($full)) return;
        if (!isset($items[$rel])) {
            $items[$rel] = [
                'rel' => $rel, 'kind' => $kind, 'origins' => [], 'reasons' => [],
                'fromZip' => false, 'fromPatch' => false,
            ];
        }
        // Arquivo nativo conhecido vence "arquivo de módulo": restaurar
        // o original, nunca apagar um arquivo da base.
        if ($kind === 'restore') $items[$rel]['kind'] = 'restore';
        if (!in_array($origin, $items[$rel]['origins'], true)) $items[$rel]['origins'][] = $origin;
        if (!in_array($reason, $items[$rel]['reasons'], true)) $items[$rel]['reasons'][] = $reason;
    };

    $modules = [];
    foreach ($deployments as $dep) {
        if (moduleTargetIsPainel($dep)) continue;
        $slug = preg_replace('/[^a-z0-9-]/', '-', strtolower((string)$dep['slug']));
        $modules[] = [
            'module_id' => (int)$dep['module_id'], 'slug' => $slug,
            'name' => moduleDisplayName($dep), 'status' => (string)$dep['status'],
            'installed_version' => (string)$dep['installed_version'],
        ];
        $manifest = json_decode((string)($dep['manifest_json'] ?? '{}'), true) ?: [];
        foreach ((array)($manifest['codePatches'] ?? []) as $patch) {
            $targets = [(string)($patch['targetFile'] ?? '')];
            foreach ((array)($patch['fallbackFiles'] ?? []) as $fb) $targets[] = (string)$fb;
            foreach ($targets as $target) {
                $rel = baseFactoryCleanRel($target);
                if ($rel === '') continue;
                $add($rel, 'restore', $slug, 'alvo de patch declarado no manifesto');
                if (isset($items[$rel])) $items[$rel]['fromPatch'] = true;
            }
        }
        foreach (baseFactoryModuleZipFiles($slug) as $rel) {
            $add($rel, 'remove', $slug, 'arquivo implantado do pacote do módulo (files/ do ZIP salvo)');
            if (isset($items[$rel])) $items[$rel]['fromZip'] = true;
        }
    }

    // Central de configurações do Core (arquivos próprios + menu/rotas).
    $centralSlug = defined('PAINEL_CONFIG_CENTRAL_SLUG') ? PAINEL_CONFIG_CENTRAL_SLUG : 'painel-configuracoes';
    foreach ([
        'application/controllers/Painel_configuracoes.php',
        'application/views/painel_configuracoes/index.php',
        'assets/js/pm_painel_configuracoes.js',
        'assets/js/pm_ajuda.js',
        'assets/css/pm_ajuda.css',
        'assets/js/pm_tutorial.js',
        'assets/css/pm_tutorial.css',
    ] as $rel) {
        $add($rel, 'remove', 'Painel Master (Core)', 'arquivo da central de configurações/ajuda do Core');
        if (isset($items[$rel])) $items[$rel]['fromZip'] = true;
    }

    // Marcadores (inclusive órfãos) + menu Extras/permissões conhecidos.
    [$markerFiles, $scanned] = baseFactoryScanMarkers($rootReal);
    foreach ($markerFiles as $rel => $slugs) {
        $add($rel, 'restore', implode(', ', $slugs) ?: 'Painel Master',
            'contém trecho marcado do Painel (snippet/menu)');
        if (isset($items[$rel])) $items[$rel]['fromPatch'] = true;
    }
    $menuRel = (string)($plugin['extrasMenuFile'] ?? 'application/views/tema/menu.php');
    $menuFull = $rootReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $menuRel);
    if (is_file($menuFull) && str_contains((string)@file_get_contents($menuFull), 'MAPOS_EXTRAS')) {
        $add($menuRel, 'restore', 'Painel Master (Core)', 'menu Extras dos módulos');
        if (isset($items[$menuRel])) $items[$menuRel]['fromPatch'] = true;
    }

    // Estado atual + comparação com o original da tag exata.
    $exactRefs = $version !== '' ? ['v' . $version, $version] : [];
    foreach ($items as $rel => &$item) {
        $full = $rootReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        $item['size'] = (int)@filesize($full);
        $item['sha256'] = (string)@hash_file('sha256', $full);
        $item['isLink'] = is_link($full);
        $content = $item['size'] <= 2 * 1024 * 1024 ? (string)@file_get_contents($full) : '';
        $item['hasMarkers'] = str_contains($content, 'MAPOS_MODULE:')
            || str_contains($content, 'MAPOS_EXTRA_ITEM:')
            || str_contains($content, 'MAPOS_EXTRAS_MENU');
        $item['protected'] = baseFactoryProtectedReason($rel);
        $item['originalStatus'] = 'nao_comparado';
        $item['originalRef'] = '';
        $item['originalDetail'] = '';
        if ($item['kind'] === 'restore' && $compareOriginal && $item['protected'] === null && !$item['isLink']) {
            $fetched = fetchBaseOriginalFileFromGitHub($installationRow, $version, $rel);
            if (!empty($fetched['ok']) && in_array((string)$fetched['resolvedRef'], $exactRefs, true)) {
                $item['originalRef'] = (string)$fetched['resolvedRef'];
                $item['originalStatus'] = hash_equals((string)$fetched['sha256'], $item['sha256'])
                    ? 'identico' : 'diferente';
            } elseif (!empty($fetched['ok'])) {
                // Caiu para master/main: NÃO usar arquivo de outra versão.
                $item['originalStatus'] = 'tag_nao_encontrada';
                $item['originalDetail'] = 'tag v' . $version . ' não encontrada (só há outra referência); arquivo de outra versão não é usado';
            } else {
                $item['originalStatus'] = 'sem_original_ou_sem_rede';
                $item['originalDetail'] = (string)($fetched['error'] ?? '');
            }
        }
        // Decisão final do plano.
        if ($item['protected'] !== null) {
            $item['action'] = 'ignore';
            $item['method'] = '';
            $item['detail'] = 'Protegido: ' . $item['protected'] . '.';
        } elseif ($item['isLink']) {
            $item['action'] = 'ignore';
            $item['method'] = '';
            $item['detail'] = 'Link simbólico — não tocado por segurança.';
        } elseif ($item['kind'] === 'remove') {
            $item['action'] = 'remove';
            $item['method'] = 'remover_com_backup';
            $item['detail'] = 'Arquivo só do módulo/Core, sem original na base: será removido (com backup).';
        } elseif ($item['originalStatus'] === 'identico') {
            $item['action'] = 'ignore';
            $item['method'] = '';
            $item['detail'] = 'Já está igual ao original da tag ' . $item['originalRef'] . '.';
        } elseif ($item['originalStatus'] === 'diferente') {
            $item['action'] = 'restore';
            $item['method'] = 'original_github';
            $item['detail'] = 'Difere do original da tag ' . $item['originalRef']
                . ': será substituído pelo original (edições manuais neste arquivo saem; ficam no backup).';
        } elseif ($item['hasMarkers']) {
            $item['action'] = 'restore';
            $item['method'] = $compareOriginal ? 'remover_trechos' : 'original_github_ou_trechos';
            $item['detail'] = $compareOriginal
                ? 'Sem original utilizável da tag: serão removidos só os trechos marcados do Painel, preservando o restante do arquivo.'
                : 'Será restaurado do original da tag; sem rede/tag, remove só os trechos marcados.';
        } elseif (!empty($item['fromZip'])) {
            $item['action'] = 'remove';
            $item['method'] = 'remover_com_backup';
            $item['detail'] = 'Sem original na tag e arquivo implantado conhecido do módulo: será removido (com backup).';
        } elseif (!$compareOriginal && !empty($item['fromPatch'])) {
            $item['action'] = 'restore';
            $item['method'] = 'original_github';
            $item['detail'] = 'Alvo de patch conhecido: será restaurado do original da tag (sem comparação prévia).';
        } else {
            $item['action'] = 'ignore';
            $item['method'] = '';
            $item['detail'] = 'Sem original utilizável da tag e sem trecho marcado: não é seguro afirmar que é alteração de módulo — mantido.';
        }
    }
    unset($item);

    $list = array_values($items);
    usort($list, static fn(array $a, array $b): int => strcmp($a['rel'], $b['rel']));
    $counts = ['restore' => 0, 'remove' => 0, 'ignore' => 0];
    foreach ($list as $item) $counts[$item['action']]++;

    return [
        'ok' => true, 'root' => $rootReal, 'version' => $version,
        'tag' => $version !== '' ? 'v' . $version : '',
        'compared' => $compareOriginal, 'scannedFiles' => $scanned,
        'modules' => $modules, 'items' => $list, 'counts' => $counts,
        'centralSlug' => $centralSlug,
    ];
}

/**
 * Executa o modo de fábrica: só admin, confirmação forte (digitar
 * FABRICA), backup prévio de tudo (aborta se o backup falhar),
 * relatório arquivo a arquivo e auditoria completa.
 */
function baseFactoryRestoreExecute(LocalDbAdapter $db, array $installationRow, array $actor, string $confirmWord, bool $compareOriginal = true): array {
    $actor = array_merge(['name' => 'Sistema', 'email' => '', 'role' => ''], $actor);
    $instName = (string)($installationRow['name'] ?? 'base');
    $audit = static function (string $level, string $action, string $message, array $meta = []) use ($db, $actor): void {
        try {
            recordAudit($db, $level, 'seguranca', $action, $message, $actor, $meta);
        } catch (Throwable $e) {
        }
    };
    if (!isAdminRole((string)$actor['role'])) {
        $audit('WARN', 'base.factory_restore_denied',
            'Modo de fábrica recusado em ' . $instName . ': apenas administradores do Painel.');
        return ['ok' => false, 'error' => 'Apenas administradores do Painel podem executar o modo de fábrica.', 'items' => []];
    }
    if (strtoupper(trim($confirmWord)) !== 'FABRICA') {
        $audit('WARN', 'base.factory_restore_denied',
            'Modo de fábrica recusado em ' . $instName . ': palavra de confirmação incorreta.');
        return ['ok' => false, 'error' => 'Confirmação incorreta: digite FABRICA para executar. Nada foi alterado.', 'items' => []];
    }

    $plan = baseFactoryRestorePlan($db, $installationRow, $compareOriginal);
    if (empty($plan['ok'])) {
        $audit('WARN', 'base.factory_restore_denied',
            'Modo de fábrica não executado em ' . $instName . ': ' . (string)($plan['error'] ?? 'plano inválido'));
        return ['ok' => false, 'error' => (string)($plan['error'] ?? 'Plano inválido.'), 'items' => []];
    }
    $rootReal = (string)$plan['root'];
    $version = (string)$plan['version'];
    $exactRefs = $version !== '' ? ['v' . $version, $version] : [];

    // Backup prévio de TUDO que será alterado/removido. Se qualquer
    // cópia falhar, aborta antes de tocar em qualquer arquivo.
    $stamp = date('Ymd_His') . '_' . bin2hex(random_bytes(3));
    $backupRelBase = 'application/backups/painel-modo-fabrica/' . $stamp;
    $backupBase = $rootReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $backupRelBase);
    $toChange = array_values(array_filter($plan['items'], static fn(array $i): bool => $i['action'] !== 'ignore'));
    foreach ($toChange as $item) {
        $src = $rootReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $item['rel']);
        $dst = $backupBase . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $item['rel']);
        if (!is_dir(dirname($dst))) @mkdir(dirname($dst), 0750, true);
        if (!@copy($src, $dst) || (string)@hash_file('sha256', $dst) !== $item['sha256']) {
            $audit('ERROR', 'base.factory_restore_failed',
                'Modo de fábrica abortado em ' . $instName . ': backup prévio falhou em ' . $item['rel'] . '; nenhum arquivo foi alterado.');
            return ['ok' => false, 'error' => 'Backup prévio falhou em ' . $item['rel'] . '; nenhum arquivo foi alterado.',
                'backupRel' => $backupRelBase, 'items' => []];
        }
    }
    if (!is_dir($backupBase)) @mkdir($backupBase, 0750, true);
    @file_put_contents($backupBase . DIRECTORY_SEPARATOR . 'manifest.json', json_encode([
        'base' => $instName, 'versao_base' => $version, 'tag' => $plan['tag'],
        'executado_em' => date('c'), 'ator' => $actor['name'] . ' <' . $actor['email'] . '>',
        'modulos' => $plan['modules'],
        'arquivos' => array_map(static fn(array $i): array => [
            'arquivo' => $i['rel'], 'acao' => $i['action'], 'metodo' => $i['method'],
            'origens' => $i['origins'], 'sha256_antes' => $i['sha256'],
        ], $plan['items']),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

    $results = [];
    $counts = ['restaurado' => 0, 'removido' => 0, 'falhou' => 0, 'ignorado' => 0];
    foreach ($plan['items'] as $item) {
        $rel = (string)$item['rel'];
        $full = $rootReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        $backupFile = $backupBase . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        $status = 'ignorado';
        $detail = (string)$item['detail'];
        if ($item['action'] === 'remove') {
            // Revalida a proteção no ato (plano pode ter envelhecido).
            if (baseFactoryProtectedReason($rel) !== null || is_link($full)) {
                $status = 'ignorado';
                $detail = 'Protegido no ato da execução — mantido.';
            } elseif (@unlink($full) && !is_file($full)) {
                $status = 'removido';
                $detail = 'Removido (backup em ' . $backupRelBase . '/' . $rel . ').';
            } else {
                $status = 'falhou';
                $detail = 'Sem permissão para remover (backup prévio mantido).';
            }
        } elseif ($item['action'] === 'restore') {
            $done = false;
            $failDetail = '';
            if ($item['method'] !== 'remover_trechos') {
                $fetched = fetchBaseOriginalFileFromGitHub($installationRow, $version, $rel);
                if (!empty($fetched['ok']) && in_array((string)$fetched['resolvedRef'], $exactRefs, true)) {
                    $syntax = validateFileSyntaxPhp($rel, (string)$fetched['content']);
                    $parseOk = true;
                    if (str_ends_with(strtolower($rel), '.php') && function_exists('token_get_all') && defined('TOKEN_PARSE')) {
                        try {
                            token_get_all((string)$fetched['content'], TOKEN_PARSE);
                        } catch (Throwable $e) {
                            $parseOk = false;
                            $failDetail = 'Original da tag com sintaxe PHP inválida: ' . $e->getMessage();
                        }
                    }
                    if ($parseOk && !empty($syntax['ok'])) {
                        if (safeWriteFile($full, (string)$fetched['content'])
                            && hash_equals((string)$fetched['sha256'], (string)@hash_file('sha256', $full))) {
                            $done = true;
                            $detail = 'Restaurado do original da tag ' . $fetched['resolvedRef']
                                . ' (backup em ' . $backupRelBase . '/' . $rel . ').';
                        } else {
                            $failDetail = 'Falha ao gravar o original (permissão de escrita).';
                            if (is_file($backupFile)) @copy($backupFile, $full);
                        }
                    } elseif ($failDetail === '') {
                        $failDetail = 'Original da tag reprovado na validação: ' . (string)$syntax['error'];
                    }
                } else {
                    $failDetail = 'Original da tag v' . $version . ' indisponível (sem rede ou tag ausente).';
                }
            }
            if (!$done && !empty($item['hasMarkers'])) {
                // Fallback seguro: remove só os trechos marcados.
                $current = (string)@file_get_contents($full);
                [$stripped, $strippedCount] = baseFactoryStripModuleSnippets($current);
                if ($strippedCount > 0 && $stripped !== $current) {
                    $parseOk = true;
                    if (str_ends_with(strtolower($rel), '.php') && function_exists('token_get_all') && defined('TOKEN_PARSE')) {
                        try {
                            token_get_all($stripped, TOKEN_PARSE);
                        } catch (Throwable $e) {
                            $parseOk = false;
                            $failDetail = 'Remover os trechos geraria PHP inválido: ' . $e->getMessage() . '; arquivo mantido.';
                        }
                    }
                    if ($parseOk && safeWriteFile($full, $stripped)) {
                        $done = true;
                        $detail = 'Trechos marcados do Painel removidos (' . $strippedCount
                            . '), restante do arquivo preservado (backup em ' . $backupRelBase . '/' . $rel . ').';
                    } elseif ($parseOk) {
                        $failDetail = 'Falha ao gravar o arquivo sem os trechos (permissão de escrita).';
                        if (is_file($backupFile)) @copy($backupFile, $full);
                    }
                }
            }
            $status = $done ? 'restaurado' : 'falhou';
            if (!$done) $detail = $failDetail !== '' ? $failDetail : 'Não foi possível restaurar.';
            if ($done && function_exists('opcache_invalidate')) @opcache_invalidate($full, true);
        }
        $counts[$status]++;
        $results[] = [
            'rel' => $rel, 'action' => $item['action'], 'status' => $status,
            'origins' => $item['origins'], 'detail' => $detail,
        ];
    }

    // Estado no Painel reflete a realidade: implantações inativas e
    // desconectadas, chaves revogadas. Catálogo, configurações e
    // tabelas app_ ficam intactos para reimplantar quando quiser.
    $note = 'Arquivos restaurados ao modo de fábrica em ' . date('d/m/Y H:i')
        . ' (backup ' . $backupRelBase . '). Catálogo e configurações preservados; reimplante pelo Painel para voltar.';
    if ($counts['falhou'] > 0) {
        $note .= ' Atenção: ' . $counts['falhou'] . ' arquivo(s) falharam — veja o relatório/auditoria.';
    }
    try {
        $sd = $db->prepare(
            "UPDATE ext_module_deployments SET status = 'inactive', connection_status = 'disconnected',
             compatibility_note = ? WHERE installation_id = ?"
        );
        $sd->bind_param('si', $note, $installationRow['id']);
        $sd->execute();
        $sd->close();
    } catch (Throwable $e) {
    }
    foreach ($plan['modules'] as $mod) {
        try {
            revokeModuleInstallationKeys($db, (int)$installationRow['id'], (string)$mod['slug']);
        } catch (Throwable $e) {
        }
        appendPhpModuleConsole($db, (int)$mod['module_id'],
            $counts['falhou'] > 0 ? 'WARN' : 'OK', 'modo_fabrica',
            'Modo de fábrica em ' . $instName . ': arquivos restaurados/removidos com backup '
            . $backupRelBase . '; implantação marcada inativa (catálogo e configurações preservados).',
            $instName);
    }
    try {
        revokeModuleInstallationKeys($db, (int)$installationRow['id'], (string)$plan['centralSlug']);
    } catch (Throwable $e) {
    }

    $ok = $counts['falhou'] === 0;
    $audit($ok ? 'SUCCESS' : 'WARN', 'base.factory_restore',
        'Modo de fábrica em ' . $instName . ' (tag ' . ($plan['tag'] ?: 'sem versão') . '): '
        . $counts['restaurado'] . ' restaurado(s), ' . $counts['removido'] . ' removido(s), '
        . $counts['falhou'] . ' falha(s), ' . $counts['ignorado'] . ' ignorado(s). Backup: '
        . $backupRelBase . '. Implantações marcadas inativas; catálogo/configurações/tabelas preservados.',
        ['backup' => $backupRelBase, 'counts' => $counts, 'items' => $results,
         'modules' => array_column($plan['modules'], 'slug')]);

    return [
        'ok' => $ok, 'backupRel' => $backupRelBase, 'counts' => $counts,
        'items' => $results, 'modules' => $plan['modules'], 'tag' => $plan['tag'],
        'guidance' => 'Os módulos desta base ficaram inativos no Painel (catálogo, configurações e tabelas preservados). '
            . 'Para voltar, reimplante cada módulo pelo Painel (Instalar / Associar ou Reativar), que reaplica arquivos e patches com backup. '
            . 'O backup de tudo que saiu está em ' . $backupRelBase . ' dentro da base.',
    ];
}
