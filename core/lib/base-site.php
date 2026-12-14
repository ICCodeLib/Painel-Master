<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: base-site (Core 1.10.14m)
 *
 * Site Pro como MÓDULO BASE importável pelo botão único: o ZIP do
 * site (instalação limpa por FTP, arquivos 644/pastas 755) traz
 * `base.json` na raiz (tipo "base") e a API `api/painel.php`
 * (token X-Painel-Token). Importar esse ZIP no Painel:
 *
 *  1. reconhece a base pelo manifesto (sem exigir mapos-module.json
 *     nem lib.php do Core — era o erro "não reconhecido");
 *  2. guarda o pacote no cofre + storage/bases/<slug>.zip;
 *  3. registra/atualiza a base em ext_installations
 *     (base_type='site', base_slug, manifesto, versão);
 *  4. vincula à base MapOS (automático se houver uma só; editável
 *     em Ambientes) — é o vínculo que faz empresa/pedidos fluírem
 *     pelo Core, nunca direto site↔MapOS;
 *  5. gera o token no Painel (criptografado; o site guarda a cópia
 *     em config/config.php) e renova empurrando o novo com o atual
 *     (ação token_atualizar do site >= 1.1.2);
 *  6. se a base já tem URL+token e o pacote é mais novo, faz backup
 *     de dados e atualização remota (ação atualizar do site, que
 *     preserva storage/ e config/config.php e tem rollback).
 *
 * Sincronização pelo Core: empresa do emitente da base vinculada
 * -> empresa_atualizar; pedidos pendentes do site -> Pedidos da
 * base vinculada deduplicando pela chave_idempotencia (uuid do
 * app_pedidos + ext_site_sync) -> pedidos_confirmar.
 *
 * Pro: o recurso é 'site-pro'. Quem já tem a licença Painel Pro
 * recebe os recursos Pro novos sem nova licença (ver
 * licencaRecursoEstado) e importar/registrar a base nunca trava
 * por licença — sem Pro ativo, só avisa.
 * Licença: MIT
 */

const SITE_BASE_TYPE = 'site';
const SITE_PRO_RECURSO = 'site-pro';

/** Registro do Site Pro como módulo base (padrão baseIntegrationPlugins). */
function siteBasePlugin(): array {
    return [
        'id' => SITE_BASE_TYPE,
        'label' => 'Site Pro',
        'description' => 'Site público como módulo base: pedidos, clientes, artes e empresa sincronizados pelo Core com a base vinculada.',
        'capabilities' => ['api', 'files', 'screens'],
        'apiLabel' => 'API do site (api/painel.php)',
        'apiDocsPath' => '/api/painel.php?acao=ping',
        'tablePrefix' => 'ext_site_',
        'githubRepo' => '',
        'routePrefix' => '/',
        'extrasMenuFile' => '',
        'permissionsFile' => '',
    ];
}

function siteBaseEhSite(array $installation): bool {
    return strtolower(trim((string)($installation['base_type'] ?? ''))) === SITE_BASE_TYPE;
}

/** Tabelas/colunas da base Site (idempotente; erro = já existe). */
function ensureSiteBaseSchema(LocalDbAdapter $db): void {
    static $feito = false;
    if ($feito) return;
    $feito = true;
    foreach ([
        "ALTER TABLE ext_installations ADD COLUMN base_slug VARCHAR(120) NULL",
        "ALTER TABLE ext_installations ADD COLUMN linked_installation_id INT NULL",
        "ALTER TABLE ext_installations ADD COLUMN base_manifest_json TEXT NULL",
    ] as $sql) {
        try { $db->query($sql); } catch (Throwable $e) {}
    }
    $sql = $db->driver === 'sqlite'
        ? "CREATE TABLE IF NOT EXISTS ext_site_sync (
            id INTEGER PRIMARY KEY AUTOINCREMENT, site_installation_id INTEGER NOT NULL,
            chave_idempotencia TEXT NOT NULL UNIQUE, numero TEXT NOT NULL DEFAULT '',
            mapos_installation_id INTEGER NULL, mapos_pedido_id INTEGER NULL,
            mapos_cliente_id INTEGER NULL, status TEXT NOT NULL DEFAULT 'sincronizado',
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)"
        : "CREATE TABLE IF NOT EXISTS ext_site_sync (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT, site_installation_id INT NOT NULL,
            chave_idempotencia VARCHAR(80) NOT NULL, numero VARCHAR(40) NOT NULL DEFAULT '',
            mapos_installation_id INT NULL, mapos_pedido_id INT NULL,
            mapos_cliente_id INT NULL, status VARCHAR(30) NOT NULL DEFAULT 'sincronizado',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id), UNIQUE KEY uq_site_sync_chave (chave_idempotencia))
            ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    try { $db->query($sql); } catch (Throwable $e) {}
}

/**
 * Normaliza/valida o manifesto base.json. Retorna
 * ['ok'=>true,'slug','nome','versao','api_path','recurso_pro',
 *  'min_panel_version','capacidades','manifest'] ou ['ok'=>false,'erro'].
 */
function siteBaseManifestNormalizar($manifest): array {
    if (!is_array($manifest)) {
        return ['ok' => false, 'erro' => 'base.json inválido (não é JSON).'];
    }
    $tipo = strtolower(trim((string)($manifest['tipo'] ?? $manifest['type'] ?? '')));
    if ($tipo !== 'base') {
        return ['ok' => false, 'erro' => 'base.json sem tipo "base".'];
    }
    $slug = trim((string)preg_replace('/[^a-z0-9-]+/', '-',
        strtolower((string)($manifest['slug'] ?? ''))), '-');
    $versao = ltrim(trim((string)($manifest['versao'] ?? $manifest['version'] ?? '')), 'vV');
    if ($slug === '' || !preg_match('/^\d+\.\d+\.\d+$/', $versao)) {
        return ['ok' => false, 'erro' => 'base.json sem slug/versão válidos.'];
    }
    $nome = trim((string)($manifest['nome'] ?? $manifest['name'] ?? ''));
    if ($nome === '') $nome = formatModuleDisplayName('', $slug);
    $apiPath = trim((string)($manifest['endpoints']['api_painel'] ?? 'api/painel.php'));
    $apiPath = '/' . ltrim(str_replace('\\', '/', $apiPath), '/');
    if (!preg_match('#^[A-Za-z0-9/_.\-]+$#', $apiPath) || str_contains($apiPath, '..')) {
        $apiPath = '/api/painel.php';
    }
    $recurso = strtolower(trim((string)($manifest['recurso_pro']
        ?? $manifest['pro_recurso'] ?? '')));
    if ($recurso === '' && !empty($manifest['pro'])) $recurso = SITE_PRO_RECURSO;
    $minPanel = trim((string)($manifest['minPanelVersion']
        ?? $manifest['min_panel_version'] ?? ''));
    return [
        'ok' => true, 'slug' => $slug, 'nome' => $nome, 'versao' => $versao,
        'api_path' => $apiPath, 'recurso_pro' => $recurso,
        'min_panel_version' => preg_match('/^\d+\.\d+\.\d+$/', $minPanel) ? $minPanel : '',
        'capacidades' => array_values(array_filter(array_map('strval',
            (array)($manifest['capacidades'] ?? $manifest['capabilities'] ?? [])))),
        'aliases' => array_values(array_filter(array_map(
            static fn($a) => trim((string)preg_replace('/[^a-z0-9-]+/', '-',
                strtolower((string)$a)), '-'),
            (array)($manifest['aliases'] ?? $manifest['slug_anterior'] ?? [])))),
        'manifest' => $manifest,
    ];
}

/**
 * Lê o manifesto de módulo base de dentro do ZIP (só o marcador,
 * sem extrair): base.json na raiz ou numa pasta única, com a API
 * do site presente no pacote. Null se não for ZIP de base.
 */
function siteBaseInfoFromZip(string $zipPath): ?array {
    if (!class_exists('ZipArchive') || !is_file($zipPath)) return null;
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) return null;
    $candidatos = [];
    $arquivos = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $nome = str_replace('\\', '/', (string)$zip->getNameIndex($i));
        if (str_ends_with($nome, '/') || str_contains($nome, '__MACOSX/')) continue;
        $arquivos[strtolower($nome)] = true;
        if (strtolower(basename($nome)) === 'base.json'
            && substr_count(trim($nome, '/'), '/') <= 1) {
            $candidatos[] = ['index' => $i, 'path' => $nome];
        }
    }
    usort($candidatos, static fn($a, $b) => strlen($a['path']) <=> strlen($b['path']));
    $info = null;
    foreach ($candidatos as $cand) {
        $raw = (string)$zip->getFromIndex($cand['index']);
        $manifest = json_decode(sanitizeJsonBomAndCommas($raw), true);
        $norm = siteBaseManifestNormalizar($manifest);
        if (empty($norm['ok'])) continue;
        $prefix = str_contains($cand['path'], '/')
            ? substr($cand['path'], 0, strrpos($cand['path'], '/') + 1) : '';
        // Pacote de site de verdade: API do Painel ou página inicial
        // junto do manifesto (base.json solto não vira base).
        $apiRel = strtolower($prefix . ltrim($norm['api_path'], '/'));
        if (!isset($arquivos[$apiRel])
            && !isset($arquivos[strtolower($prefix . 'index.html')])
            && !isset($arquivos[strtolower($prefix . 'index.php')])) {
            continue;
        }
        $info = $norm + ['prefix' => $prefix];
        break;
    }
    $zip->close();
    return $info;
}

/** Versão do catálogo de bases site (último pacote importado do slug). */
function siteBaseCatalogo(LocalDbAdapter $db, string $slug): ?array {
    $raw = getSetting($db, 'site_base_catalog_' . $slug, '');
    $dados = $raw !== '' ? json_decode($raw, true) : null;
    return is_array($dados) && !empty($dados['versao']) ? $dados : null;
}

function siteBaseLinha(LocalDbAdapter $db, int $id): ?array {
    ensureSiteBaseSchema($db);
    return coreDbOne($db, 'SELECT * FROM ext_installations WHERE id = ? LIMIT 1', 'i', [$id]);
}

function siteBasePorSlug(LocalDbAdapter $db, string $slug): ?array {
    ensureSiteBaseSchema($db);
    return coreDbOne($db,
        "SELECT * FROM ext_installations WHERE base_type = 'site' AND base_slug = ?
         ORDER BY id ASC LIMIT 1", 's', [$slug]);
}

/** Bases MapOS que podem ser vinculadas a um site. */
function siteBaseBasesVinculaveis(LocalDbAdapter $db): array {
    return coreDbAll($db,
        "SELECT id, name, url FROM ext_installations
         WHERE COALESCE(base_type, 'mapos') = 'mapos' ORDER BY id ASC");
}

function siteBaseToken(array $installation, array $cfg): string {
    return decryptTokenCfg((string)($installation['api_token_enc'] ?? ''), $cfg);
}

/**
 * Volta segura depois de testar/conectar: só telas do próprio Painel
 * (Módulos no card da base, Ambientes ou editar o site). Qualquer
 * outra coisa cai em Ambientes — nunca redireciona p/ fora.
 */
function siteBaseVoltarSeguro(string $voltar, int $id): string {
    $voltar = trim($voltar);
    if (preg_match('#^index\.php\?page=modules\#base(Info)?-' . $id . '$#', $voltar)) {
        return $voltar;
    }
    if (preg_match('#^index\.php\?page=installations(&edit=' . $id . ')?(\#instDetail-' . $id . ')?$#', $voltar)) {
        return $voltar;
    }
    return 'index.php?page=installations&edit=' . $id;
}

/**
 * Pasta do site neste mesmo servidor, se der p/ gravar o token direto
 * no config dele (sem copiar/colar nem FTP). Só aceita: caminho
 * informado pelo admin, ou pasta vizinha do Painel/document root com
 * base.json do MESMO slug + config/config.php com painel_token.
 * $painelRoot injetável p/ teste. Null = não achou/não é daqui.
 */
function siteBasePastaLocal(array $inst, ?string $painelRoot = null): ?string {
    $slug = strtolower(trim((string)($inst['base_slug'] ?? '')));
    $confere = static function (string $dir, bool $exigeSlug) use ($slug): bool {
        $config = rtrim($dir, '/') . '/config/config.php';
        if (!is_file($config)) return false;
        $conteudo = (string)@file_get_contents($config);
        if (!str_contains($conteudo, 'painel_token')) return false;
        if (!$exigeSlug) return true;
        $baseJson = rtrim($dir, '/') . '/base.json';
        if ($slug === '' || !is_file($baseJson)) return false;
        $manifest = json_decode((string)@file_get_contents($baseJson), true);
        if (!is_array($manifest)) return false;
        $slugs = [strtolower(trim((string)($manifest['slug'] ?? '')))];
        foreach ((array)($manifest['aliases'] ?? $manifest['slug_anterior'] ?? []) as $alias) {
            $slugs[] = strtolower(trim((string)$alias));
        }
        return in_array($slug, $slugs, true);
    };
    $informado = trim((string)($inst['mapos_root_path'] ?? ''));
    if ($informado !== '' && is_dir($informado) && $confere($informado, false)) {
        return rtrim($informado, '/');
    }
    $painelRoot = rtrim($painelRoot ?: dirname(__DIR__), '/');
    $candidatos = [];
    $urlPath = trim((string)parse_url((string)($inst['url'] ?? ''), PHP_URL_PATH), '/');
    if ($urlPath !== '') {
        $candidatos[] = dirname($painelRoot) . '/' . $urlPath;
        $ultimo = basename($urlPath);
        if ($ultimo !== $urlPath) $candidatos[] = dirname($painelRoot) . '/' . $ultimo;
        $docRoot = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
        if ($docRoot !== '') $candidatos[] = $docRoot . '/' . $urlPath;
    }
    foreach (array_unique($candidatos) as $dir) {
        if (is_dir($dir) && $confere($dir, true)) return $dir;
    }
    // Mesmo servidor/conta: procura nas pastas vizinhas do Painel e
    // do document root (ex.: Painel em /app, site em /fd) conferindo
    // slug do base.json — ninguém precisa informar caminho nem token.
    $raizes = [dirname($painelRoot), $painelRoot];
    $docRoot = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
    if ($docRoot !== '') { $raizes[] = $docRoot; $raizes[] = dirname($docRoot); }
    foreach (array_unique($raizes) as $raiz) {
        if (!is_dir($raiz) || !is_readable($raiz)) continue;
        $itens = @scandir($raiz) ?: [];
        $vistos = 0;
        foreach ($itens as $item) {
            if ($item === '.' || $item === '..' || str_starts_with($item, '.')) continue;
            if (++$vistos > 300) break;
            $dir = $raiz . '/' . $item;
            if (is_dir($dir) && $confere($dir, true)) return $dir;
        }
    }
    return null;
}

/**
 * Grava o token direto no config/config.php do site quando ele está
 * neste servidor (backup ao lado, troca só a linha painel_token).
 * Sem pasta local, devolve ok=false e o fluxo é copiar da caixa.
 */
function siteBaseGravarTokenLocal(array $inst, array $cfg,
                                  ?string $painelRoot = null): array {
    $token = siteBaseToken($inst, $cfg);
    if ($token === '') return ['ok' => false, 'erro' => 'Sem token gerado ainda.'];
    $dir = siteBasePastaLocal($inst, $painelRoot);
    if ($dir === null) {
        return ['ok' => false, 'local' => false,
            'erro' => 'Site fora deste servidor: o pareamento vai pelo arquivo integrador, no mesmo modal.'];
    }
    $config = $dir . '/config/config.php';
    $conteudo = (string)@file_get_contents($config);
    if (preg_match("/'painel_token'\s*=>\s*'([^']*)'/", $conteudo, $m)
        && hash_equals((string)$m[1], $token)) {
        return ['ok' => true, 'local' => true, 'ja_estava' => true,
            'mensagem' => 'Token já estava gravado no site.'];
    }
    $novo = preg_replace("/('painel_token'\s*=>\s*)'(?:[^'\\\\]|\\\\.)*'/",
        '${1}\'' . $token . '\'', $conteudo, 1, $trocas);
    if (!$trocas || $novo === null || $novo === $conteudo) {
        return ['ok' => false, 'local' => true,
            'erro' => 'Não achei a linha painel_token no config do site; nada foi alterado.'];
    }
    $backup = $config . '.bak-painel-' . date('YmdHis');
    if (!@copy($config, $backup)) {
        return ['ok' => false, 'local' => true,
            'erro' => 'Sem permissão p/ backup do config do site; nada foi alterado.'];
    }
    $tmp = $config . '.tmp-' . bin2hex(random_bytes(4));
    $perms = @fileperms($config);
    if (@file_put_contents($tmp, $novo) === false || !@rename($tmp, $config)) {
        @unlink($tmp);
        return ['ok' => false, 'local' => true,
            'erro' => 'Sem permissão p/ gravar no site; use o arquivo integrador no mesmo modal.'];
    }
    if ($perms) @chmod($config, $perms & 0777);
    return ['ok' => true, 'local' => true,
        'mensagem' => 'Token gravado direto no site (mesmo servidor), com backup do config.'];
}

/** Gera o token se ainda não houver (invisível p/ o usuário). */
function siteBaseTokenGarantir(LocalDbAdapter $db, array $cfg, int $id): array {
    $inst = siteBaseLinha($db, $id);
    if (!$inst || !siteBaseEhSite($inst)) return ['ok' => false, 'erro' => 'Base site não encontrada.'];
    if (siteBaseToken($inst, $cfg) === '') {
        coreDbExec($db, 'UPDATE ext_installations SET api_token_enc = ? WHERE id = ?',
            'si', [encryptTokenCfg('pm-site-' . bin2hex(random_bytes(24)), $cfg), $id]);
        $inst = siteBaseLinha($db, $id);
    }
    return ['ok' => true, 'inst' => $inst];
}

/**
 * Pareamento automático, sem copiar token nem editar arquivo:
 * 1) mesmo servidor/conta: acha a pasta do site e grava sozinho;
 * 2) outro servidor: arquivo integrador já subido grava pelo
 *    comando assinado (o Painel procura pela URL);
 * 3) se nada disso, devolve precisa_integrador p/ o modal oferecer
 *    baixar o arquivo — tudo resolvido no mesmo modal.
 */
function siteBaseParearAutomatico(LocalDbAdapter $db, array $cfg, int $id,
                                  ?callable $transporte = null,
                                  ?callable $transporteConector = null,
                                  ?string $painelRoot = null): array {
    $gar = siteBaseTokenGarantir($db, $cfg, $id);
    if (empty($gar['ok'])) return $gar;
    $inst = $gar['inst'];
    if (trim((string)($inst['url'] ?? '')) === '') {
        return ['ok' => false, 'erro' => 'Informe o endereço do site neste modal.'];
    }
    $gravou = siteBaseGravarTokenLocal($inst, $cfg, $painelRoot);
    $teste = siteBaseTestar($db, $cfg, $id, $transporte);
    if (!empty($teste['ok'])) {
        return ['ok' => true, 'via' => !empty($gravou['ok']) ? 'mesmo_servidor' : 'ja_pareado',
            'mensagem' => !empty($gravou['ok']) && empty($gravou['ja_estava'])
                ? 'Site pareado automaticamente (mesmo servidor).'
                : 'Site já estava pareado com este Painel.'];
    }
    if (function_exists('ambienteConectorVerificar')) {
        ensureAmbientesSchema($db);
        $inst = siteBaseLinha($db, $id);
        if (!empty($inst['connector_key_enc'])) {
            $via = ambienteConectorVerificar($db, $cfg, $id, $transporteConector, 'site_parear');
            if (!empty($via['ok'])) {
                $teste = siteBaseTestar($db, $cfg, $id, $transporte);
                if (!empty($teste['ok'])) {
                    return ['ok' => true, 'via' => 'arquivo_integrador',
                        'mensagem' => 'Site pareado pelo arquivo integrador.'];
                }
            }
        }
    }
    return ['ok' => false, 'precisa_integrador' => true,
        'erro' => 'Não achei o site neste servidor. Baixe o arquivo integrador '
            . 'neste modal, suba p/ a pasta do site (sem editar nada) e clique '
            . 'em Conectar tudo de novo.'];
}

/**
 * Modal único de conexão do site: endereço, MapOS, módulos,
 * produtos e resultado — tudo ali, token invisível.
 */
function siteBaseConectarModalHtml(LocalDbAdapter $db, array $cfg, array $inst,
                                   string $csrf, string $voltar): string {
    $id = (int)$inst['id'];
    $voltar = siteBaseVoltarSeguro($voltar, $id);
    $estado = siteBaseEstadoConexao($db, $cfg, $id);
    $vinculaveis = siteBaseBasesVinculaveis($db);
    $h = static fn($v): string => h((string)$v);
    $html = '<div class="modal fade" id="pmConectarSite-' . $id . '" tabindex="-1" '
        . 'aria-labelledby="pmConectarSiteTitulo-' . $id . '" aria-hidden="true">'
        . '<div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">'
        . '<form method="post" class="pm-site-connect-form" data-pm-site-connect="' . $id . '">'
        . '<input type="hidden" name="csrf_token" value="' . $h($csrf) . '" />'
        . '<input type="hidden" name="installation_id" value="' . $id . '" />'
        . '<input type="hidden" name="voltar" value="' . $h($voltar) . '" />'
        . '<input type="hidden" name="name" value="' . $h($inst['name'] ?? '') . '" />'
        . '<div class="modal-header"><h2 class="modal-title h5" id="pmConectarSiteTitulo-' . $id . '">'
        . 'Conectar site ao MapOS</h2>'
        . '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button></div>'
        . '<div class="modal-body">'
        . '<p class="small text-secondary">O Painel faz tudo sozinho: pareia o site, '
        . 'instala os módulos que faltam no MapOS, importa os produtos e sincroniza. '
        . 'Sem copiar token e sem editar arquivo.</p>'
        . '<div class="small mb-3">'
        . ($estado['url'] ? '✅ endereço' : '⬜ endereço') . ' · '
        . ($estado['site_respondeu'] ? '✅ site pareado' : '⬜ pareamento automático') . ' · '
        . ($estado['vinculo_id'] > 0 ? '✅ MapOS vinculado' : '⬜ MapOS') . ' · '
        . 'módulos <strong>' . count($estado['modulos_instalados']) . '/'
        . count($estado['modulos_escolhidos']) . '</strong> · produtos '
        . '<strong>' . (int)$estado['produtos_mapeados'] . '</strong></div>'
        . '<label class="form-label small fw-semibold">Endereço do site</label>'
        . '<input class="form-control form-control-sm font-mono mb-3" name="url" required '
        . 'placeholder="https://clientes.exemplo.com.br/fd" value="' . $h($inst['url'] ?? '') . '" />'
        . '<label class="form-label small fw-semibold">Qual MapOS este site usa?</label>'
        . '<select class="form-select form-select-sm mb-3" name="linked_installation_id">'
        . '<option value="0">Automático' . (count($vinculaveis) === 1
            ? ' (' . $h($vinculaveis[0]['name']) . ')' : ' (se houver um só)') . '</option>';
    foreach ($vinculaveis as $cand) {
        $html .= '<option value="' . (int)$cand['id'] . '"'
            . ((int)($inst['linked_installation_id'] ?? 0) === (int)$cand['id'] ? ' selected' : '')
            . '>' . $h($cand['name']) . ' · ' . $h($cand['url']) . '</option>';
    }
    $html .= '</select>'
        . '<label class="form-label small fw-semibold">Módulos do MapOS que este site usa</label>'
        . '<div class="row g-1 mb-2">';
    foreach (siteBaseModulosDoSite($inst) as $slug => $info) {
        $html .= '<div class="col-md-6"><div class="form-check">'
            . '<input class="form-check-input" type="checkbox" name="modulos_site[]" value="'
            . $h($slug) . '" id="pmModSiteModal-' . $id . '-' . $h($slug) . '"'
            . (in_array($slug, $estado['modulos_escolhidos'], true) ? ' checked' : '') . ' />'
            . '<label class="form-check-label small" for="pmModSiteModal-' . $id . '-' . $h($slug) . '">'
            . '<strong>' . $h($info[0]) . '</strong> — ' . $h($info[1])
            . (in_array($slug, $estado['modulos_instalados'], true) ? ' ✅' : '') . '</label>'
            . '</div></div>';
    }
    $html .= '</div>'
        . '<div class="form-check mb-3"><input class="form-check-input" type="checkbox" '
        . 'name="importar_produtos_site" value="1" id="pmImportarProdutosModal-' . $id . '" checked />'
        . '<label class="form-check-label small" for="pmImportarProdutosModal-' . $id . '">'
        . '<strong>Importar os produtos do site p/ este MapOS</strong> (sem duplicar pelo SKU)</label></div>'
        . '<div class="pm-site-connect-result" aria-live="polite"></div>'
        . '<details class="small mt-2"><summary class="text-secondary">Site em outro servidor?</summary>'
        . '<div class="border rounded p-2 mt-2">Baixe o arquivo integrador, suba p/ a pasta do site '
        . '(sem editar nada) e clique em Conectar tudo de novo — o Painel acha o arquivo pelo endereço.'
        . '<div class="mt-2"><button type="submit" class="btn btn-outline-secondary btn-sm" '
        . 'name="action" value="connector_download" formnovalidate>Baixar arquivo integrador</button></div>'
        . '</div></details>'
        . '</div><div class="modal-footer">'
        . '<button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Fechar</button>'
        . '<button type="submit" class="btn btn-success btn-sm" name="action" value="site_base_conectar">'
        . '<i class="bx bx-plug me-1"></i>Conectar tudo</button>'
        . '</div></form></div></div></div>';
    return $html;
}

/** Botão que abre o modal único (token nunca aparece na tela). */
function siteBaseConectarBotaoHtml(array $inst, string $rotulo = 'Conectar site'): string {
    return '<button type="button" class="btn btn-success btn-sm text-nowrap" '
        . 'data-bs-toggle="modal" data-bs-target="#pmConectarSite-' . (int)$inst['id'] . '">'
        . '<i class="bx bx-plug me-1"></i>' . h($rotulo) . '</button>';
}

/**
 * Chamada à API do site. $transporte injetável p/ teste:
 * fn(string $metodo, string $url, array $headers, ?string $corpo,
 *    ?string $arquivoMultipart): array{status:int,data:mixed,erro:string}
 */
function siteBaseHttp(array $installation, array $cfg, string $acao,
                      string $metodo = 'GET', ?array $body = null,
                      ?string $arquivoZip = null, ?callable $transporte = null): array {
    $base = rtrim(trim((string)($installation['url'] ?? '')), '/');
    if ($base === '' || !preg_match('#^https?://#i', $base)) {
        return ['ok' => false, 'status' => 0, 'data' => null,
            'erro' => 'Informe a URL do site em Ambientes p/ conectar.'];
    }
    $manifest = json_decode((string)($installation['base_manifest_json'] ?? ''), true) ?: [];
    $apiPath = '/api/painel.php';
    if (is_array($manifest)) {
        $norm = siteBaseManifestNormalizar($manifest);
        if (!empty($norm['ok'])) $apiPath = $norm['api_path'];
    }
    $url = $base . $apiPath . '?acao=' . rawurlencode($acao);
    $token = siteBaseToken($installation, $cfg);
    $headers = ['Accept: application/json',
        'User-Agent: PAINEL-Master/' . PAINEL_MASTER_VERSION];
    if ($token !== '') $headers[] = 'X-Painel-Token: ' . $token;
    $corpo = null;
    if ($body !== null) {
        $corpo = (string)json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $headers[] = 'Content-Type: application/json';
    }
    if ($transporte !== null) {
        $r = $transporte($metodo, $url, $headers, $corpo, $arquivoZip);
        $status = (int)($r['status'] ?? 0);
        return ['ok' => $status >= 200 && $status < 300
                && (($r['data']['ok'] ?? true) !== false),
            'status' => $status, 'data' => $r['data'] ?? null,
            'erro' => (string)($r['erro'] ?? '')];
    }
    $timeout = $acao === 'atualizar' ? 120 : 20;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_CUSTOMREQUEST => $metodo,
            CURLOPT_HTTPHEADER => $headers] + pmCurlTlsOpts(instalacaoTlsInseguro($installation));
        if ($arquivoZip !== null) {
            $opts[CURLOPT_POSTFIELDS] = ['pacote' => new CURLFile(
                $arquivoZip, 'application/zip', basename($arquivoZip))];
        } elseif ($corpo !== null) {
            $opts[CURLOPT_POSTFIELDS] = $corpo;
        }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $erro = curl_error($ch);
        if ($raw === false || $erro !== '') {
            $cert = pmErroCertificado((int)curl_errno($ch), $erro);
            return ['ok' => false, 'status' => $status, 'data' => null,
                'erro' => $cert !== '' ? $cert : 'Site não respondeu (' . $erro . ').'];
        }
    } else {
        if ($arquivoZip !== null) {
            return ['ok' => false, 'status' => 0, 'data' => null,
                'erro' => 'Atualização remota precisa da extensão cURL no PHP do Painel.'];
        }
        $ctx = stream_context_create(array_merge(
            ['http' => ['method' => $metodo, 'timeout' => $timeout,
                'ignore_errors' => true, 'header' => implode("\r\n", $headers),
                'content' => $corpo ?? '']],
            pmStreamTlsOpts(instalacaoTlsInseguro($installation))));
        $raw = @file_get_contents($url, false, $ctx);
        $status = 0;
        foreach (($http_response_header ?? []) as $linha) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $linha, $m)) $status = (int)$m[1];
        }
        if ($raw === false) {
            return ['ok' => false, 'status' => $status, 'data' => null,
                'erro' => 'Site não respondeu. Confira a URL em Ambientes.'];
        }
    }
    $data = json_decode((string)$raw, true);
    $ok = $status >= 200 && $status < 300 && is_array($data) && ($data['ok'] ?? true) !== false;
    $erro = '';
    if (!$ok) {
        $erro = is_array($data) && trim((string)($data['mensagem'] ?? '')) !== ''
            ? (string)$data['mensagem']
            : 'Site respondeu HTTP ' . ($status ?: 'sem resposta') . '.';
        if ($status === 401) $erro = 'Site ainda não pareado com este Painel. Abra Conectar site e clique em Conectar tudo.';
        if ($status === 503) $erro = 'Site ainda não pareado com este Painel. Abra Conectar site e clique em Conectar tudo.';
    }
    return ['ok' => $ok, 'status' => $status, 'data' => $data, 'erro' => $erro];
}

function siteBaseGravarTeste(LocalDbAdapter $db, int $id, bool $ok, string $msg): void {
    coreDbExec($db,
        'UPDATE ext_installations SET last_tested_at = CURRENT_TIMESTAMP,
         last_test_status = ?, last_test_message = ? WHERE id = ?',
        'ssi', [$ok ? 'ok' : 'error', mb_substr($msg, 0, 500), $id]);
}

/** Teste de conexão (ping): versão, fila e saúde da base site. */
function siteBaseTestar(LocalDbAdapter $db, array $cfg, int $id,
                        ?callable $transporte = null): array {
    $inst = siteBaseLinha($db, $id);
    if (!$inst || !siteBaseEhSite($inst)) {
        return ['ok' => false, 'erro' => 'Base site não encontrada.'];
    }
    $r = siteBaseHttp($inst, $cfg, 'ping', 'GET', null, null, $transporte);
    // Ping público (descoberta) responde sem token: só vale como
    // conexão se autenticou de verdade.
    if ($r['ok'] && ($r['data']['autenticado'] ?? true) === false) {
        $r = ['ok' => false, 'status' => 401, 'data' => $r['data'],
            'erro' => 'Site no ar, ainda sem pareamento. Abra Conectar site e clique em Conectar tudo.'];
    }
    if (!$r['ok']) {
        siteBaseGravarTeste($db, $id, false, $r['erro']);
        return ['ok' => false, 'erro' => $r['erro'], 'status' => $r['status']];
    }
    $versao = trim((string)($r['data']['versao'] ?? ''));
    if ($versao !== '') {
        coreDbExec($db, 'UPDATE ext_installations SET mapos_version = ? WHERE id = ?',
            'si', [$versao, $id]);
    }
    $pendentes = (int)($r['data']['fila']['pedidos_pendentes']
        ?? $r['data']['fila']['pendentes'] ?? 0);
    $msg = 'Site no ar (v' . ($versao ?: $inst['mapos_version']) . ')'
        . ($pendentes > 0 ? ' · ' . $pendentes . ' pedido(s) aguardando sincronização' : '')
        . '.';
    siteBaseGravarTeste($db, $id, true, $msg);
    return ['ok' => true, 'mensagem' => $msg, 'versao' => $versao, 'data' => $r['data']];
}

/** Empresa da base vinculada (emitente) -> cópia local do site. */
function siteBaseSincronizarEmpresa(LocalDbAdapter $db, array $cfg, int $id,
                                    ?callable $transporte = null): array {
    $inst = siteBaseLinha($db, $id);
    if (!$inst || !siteBaseEhSite($inst)) return ['ok' => false, 'erro' => 'Base site não encontrada.'];
    $vinculoId = (int)($inst['linked_installation_id'] ?? 0);
    if ($vinculoId <= 0) {
        return ['ok' => false, 'erro' => 'Vincule o site a uma base em Ambientes p/ sincronizar a empresa.'];
    }
    $empresa = pmEmpresaBase($db, $vinculoId);
    $payload = array_filter([
        'nome' => $empresa['nome'] ?? '',
        'endereco' => trim((string)($empresa['rua'] ?? '')),
        'numero' => $empresa['numero'] ?? '',
        'bairro' => $empresa['bairro'] ?? '',
        'cidade' => $empresa['cidade'] ?? '',
        'uf' => $empresa['uf'] ?? '',
        'cep' => $empresa['cep'] ?? '',
        'telefone' => $empresa['telefone'] ?? '',
        'whatsapp' => preg_replace('/\D/', '', (string)($empresa['whatsapp'] ?? '')),
        'email' => $empresa['email'] ?? '',
        'documento' => $empresa['documento'] ?? '',
    ], static fn($v) => trim((string)$v) !== '');
    if (empty($payload['nome'])) {
        return ['ok' => false, 'erro' => 'Base vinculada sem dados da empresa p/ enviar.'];
    }
    // WhatsApp do site exige DDI+DDD; sem isso, manda só o telefone.
    $zap = (string)($payload['whatsapp'] ?? '');
    if ($zap !== '' && (strlen($zap) < 12 || strlen($zap) > 13)) unset($payload['whatsapp']);
    $r = siteBaseHttp($inst, $cfg, 'empresa_atualizar', 'POST', $payload, null, $transporte);
    return $r['ok']
        ? ['ok' => true, 'mensagem' => 'Dados da empresa sincronizados com o site.']
        : ['ok' => false, 'erro' => $r['erro']];
}

/** Cliente do pedido do site na base vinculada (APIv2; banco direto de reserva). */
function siteBaseResolverCliente(LocalDbAdapter $db, array $cfg, array $vinculada,
                                 array $cliente): array {
    $nome = mb_substr(trim((string)($cliente['nome'] ?? '')), 0, 255);
    if ($nome === '') return ['ok' => false, 'erro' => 'Pedido do site sem nome do cliente.'];
    $email = trim((string)($cliente['email'] ?? ''));
    $zap = preg_replace('/\D/', '', (string)($cliente['whatsapp'] ?? $cliente['telefone'] ?? ''));
    $doc = preg_replace('/\D/', '', (string)($cliente['documento'] ?? ''));
    foreach (array_filter([$doc, $email, $zap]) as $busca) {
        $r = maposApiRequest($db, $cfg, $vinculada, 'GET',
            'clientes?por_pagina=20&busca=' . urlencode((string)$busca));
        $lista = $r['data']['data'] ?? $r['data']['clientes'] ?? [];
        foreach ((array)$lista as $c) {
            if (!is_array($c) || empty($c['id'])) continue;
            $cDoc = preg_replace('/\D/', '', (string)($c['documento'] ?? ''));
            $cEmail = strtolower(trim((string)($c['email'] ?? '')));
            $cTel = preg_replace('/\D/', '', (string)($c['celular'] ?? $c['telefone'] ?? ''));
            if (($doc !== '' && $cDoc === $doc)
                || ($email !== '' && $cEmail === strtolower($email))
                || ($zap !== '' && $cTel !== '' && str_ends_with($zap, substr($cTel, -8)))) {
                return ['ok' => true, 'id' => (int)$c['id'], 'existente' => true];
            }
        }
    }
    $cadastro = ['nome' => $nome];
    if ($doc !== '') $cadastro['documento'] = $doc;
    if ($email !== '') $cadastro['email'] = mb_substr($email, 0, 100);
    if ($zap !== '') $cadastro['celular'] = mb_substr($zap, 0, 20);
    $end = is_array($cliente['endereco'] ?? null) ? $cliente['endereco'] : [];
    $endereco = [];
    foreach (['cep' => 'cep', 'rua' => 'rua', 'numero' => 'numero',
              'bairro' => 'bairro', 'cidade' => 'cidade', 'uf' => 'estado'] as $de => $para) {
        $v = trim((string)($end[$de] ?? $cliente[$de] ?? ''));
        if ($v !== '') $endereco[$para] = mb_substr($v, 0, 70);
    }
    if ($endereco) $cadastro['endereco'] = $endereco;
    $r = maposApiRequest($db, $cfg, $vinculada, 'POST', 'clientes', $cadastro);
    $id = (int)($r['data']['data']['id'] ?? 0);
    if ($r['ok'] && $id > 0) return ['ok' => true, 'id' => $id, 'existente' => false];
    // Reserva: cadastro direto pelo Core (colunas conferidas).
    $conn = baseDbConnection($vinculada);
    if ($conn && function_exists('equipColunas')) {
        try {
            $cols = equipColunas($conn, 'clientes');
            $mapa = ['nomeCliente' => $nome, 'email' => $email,
                'celular' => $zap, 'telefone' => $zap, 'documento' => $doc];
            $nomes = []; $vals = []; $tipos = '';
            foreach ($mapa as $col => $val) {
                if ($val !== '' && isset($cols[strtolower($col)])) {
                    $nomes[] = $cols[strtolower($col)]; $vals[] = $val; $tipos .= 's';
                }
            }
            if ($nomes) {
                $st = $conn->prepare('INSERT INTO clientes (' . implode(',', $nomes)
                    . ') VALUES (' . implode(',', array_fill(0, count($nomes), '?')) . ')');
                $st->bind_param($tipos, ...$vals);
                $st->execute();
                $novoId = (int)$conn->insert_id;
                $st->close();
                if ($novoId > 0) return ['ok' => true, 'id' => $novoId, 'existente' => false];
            }
        } catch (Throwable $e) {
        } finally {
            $conn->close();
        }
    }
    return ['ok' => false,
        'erro' => 'Não consegui cadastrar o cliente "' . $nome . '" na base vinculada (HTTP '
            . (int)$r['status'] . '). Pedido continua na fila do site.'];
}

/**
 * Puxa pedidos pendentes do site e cria nos Pedidos da base
 * vinculada, sem duplicar (chave_idempotencia = uuid). Confirma
 * no site só o que entrou. Retorna contadores + avisos curtos.
 */
function siteBaseSincronizarPedidos(LocalDbAdapter $db, array $cfg, int $id,
                                    ?callable $transporte = null): array {
    ensureSiteBaseSchema($db);
    $inst = siteBaseLinha($db, $id);
    if (!$inst || !siteBaseEhSite($inst)) return ['ok' => false, 'erro' => 'Base site não encontrada.'];
    $vinculoId = (int)($inst['linked_installation_id'] ?? 0);
    $vinculada = $vinculoId > 0 ? siteBaseLinha($db, $vinculoId) : null;
    if (!$vinculada) {
        return ['ok' => false, 'erro' => 'Vincule o site a uma base em Ambientes p/ receber os pedidos.'];
    }
    $r = siteBaseHttp($inst, $cfg, 'pedidos&status_sync=pendente&por_pagina=100',
        'GET', null, null, $transporte);
    if (!$r['ok']) return ['ok' => false, 'erro' => $r['erro']];
    $pedidos = (array)($r['data']['pedidos'] ?? []);
    if ($pedidos === []) {
        return ['ok' => true, 'criados' => 0, 'ja_existiam' => 0,
            'mensagem' => 'Nenhum pedido aguardando no site.'];
    }
    $conn = baseDbConnection($vinculada);
    if (!$conn) {
        return ['ok' => false, 'erro' => 'Banco da base vinculada inacessível pelo Painel; pedidos seguem na fila do site.'];
    }
    $criados = 0; $jaExistiam = 0; $avisos = []; $confirmar = [];
    try {
        ensurePedidosBancadaSchema($conn, 'app_');
        foreach ($pedidos as $ped) {
            if (!is_array($ped)) continue;
            $chave = trim((string)($ped['chave_idempotencia'] ?? ''));
            $numero = mb_substr(trim((string)($ped['numero'] ?? '')), 0, 32);
            if ($chave === '' || $numero === '') {
                $avisos[] = 'Pedido sem chave/número ignorado.';
                continue;
            }
            $sync = coreDbOne($db,
                'SELECT mapos_pedido_id FROM ext_site_sync WHERE chave_idempotencia = ? LIMIT 1',
                's', [$chave]);
            $existenteId = (int)($sync['mapos_pedido_id'] ?? 0);
            if ($existenteId <= 0) {
                $st = $conn->prepare('SELECT id FROM app_pedidos WHERE uuid = ? LIMIT 1');
                $st->bind_param('s', $chave); $st->execute();
                $row = $st->get_result()->fetch_assoc(); $st->close();
                $existenteId = (int)($row['id'] ?? 0);
            }
            if ($existenteId > 0) {
                $jaExistiam++;
                $confirmar[] = $chave;
                if (!$sync) {
                    coreDbExec($db,
                        'INSERT INTO ext_site_sync (site_installation_id, chave_idempotencia,
                         numero, mapos_installation_id, mapos_pedido_id) VALUES (?, ?, ?, ?, ?)',
                        'issii', [$id, $chave, $numero, $vinculoId, $existenteId]);
                }
                continue;
            }
            $cliente = is_array($ped['cliente'] ?? null) ? $ped['cliente'] : [];
            $cli = siteBaseResolverCliente($db, $cfg, $vinculada, $cliente);
            if (empty($cli['ok'])) {
                $avisos[] = $numero . ': ' . (string)$cli['erro'];
                continue;
            }
            $itens = array_values(array_filter((array)($ped['itens'] ?? []), 'is_array'));
            $bruto = 0.0;
            foreach ($itens as $it) {
                $bruto += max(0, (float)($it['quantidade'] ?? 1))
                    * max(0, (float)($it['preco_unitario'] ?? 0));
            }
            $desconto = max(0, (float)($ped['desconto'] ?? 0));
            $total = max(0, (float)($ped['total'] ?? ($bruto - $desconto)));
            if ($bruto <= 0) $bruto = $total + $desconto;
            $entrega = is_array($ped['entrega'] ?? null) ? $ped['entrega'] : [];
            $obs = 'Pedido do site ' . $numero
                . ' (' . ((string)($entrega['tipo'] ?? 'retirada')) . ')'
                . (trim((string)($ped['observacoes'] ?? '')) !== ''
                    ? "\n" . trim((string)$ped['observacoes']) : '');
            $clienteId = (int)$cli['id'];
            $st = $conn->prepare(
                "INSERT INTO app_pedidos (codigo, tipo, status, clientes_id, origem_tipo,
                 valor_bruto, valor_abatido, valor_liquido, valor_desconto, observacoes, uuid)
                 VALUES (?, 'cliente', 'Aberto', ?, 'site', ?, 0, ?, ?, ?, ?)");
            $st->bind_param('sidddss', $numero, $clienteId, $bruto, $total,
                $desconto, $obs, $chave);
            $st->execute();
            $pedidoId = (int)$conn->insert_id;
            $st->close();
            if ($pedidoId <= 0) {
                $avisos[] = $numero . ': não entrou nos Pedidos da base.';
                continue;
            }
            $stI = $conn->prepare(
                "INSERT INTO app_pedidos_itens (pedido_id, categoria_item, descricao,
                 quantidade, preco_custo, preco_unitario, subtotal)
                 VALUES (?, 'produto', ?, ?, 0, ?, ?)");
            foreach ($itens as $it) {
                $desc = mb_substr(trim((string)($it['nome'] ?? $it['descricao'] ?? 'Item do site')), 0, 180);
                $variantes = is_array($it['variantes'] ?? null) ? $it['variantes'] : [];
                if ($variantes) {
                    $desc = mb_substr($desc . ' (' . implode(', ', array_map(
                        static fn($v) => is_array($v)
                            ? (string)($v['opcao'] ?? $v['nome'] ?? '') : (string)$v,
                        $variantes)) . ')', 0, 180);
                }
                $qtd = max(0.01, (float)($it['quantidade'] ?? 1));
                $preco = max(0, (float)($it['preco_unitario'] ?? 0));
                $sub = round($qtd * $preco, 2);
                $stI->bind_param('isddd', $pedidoId, $desc, $qtd, $preco, $sub);
                $stI->execute();
            }
            $stI->close();
            coreDbExec($db,
                'INSERT INTO ext_site_sync (site_installation_id, chave_idempotencia,
                 numero, mapos_installation_id, mapos_pedido_id, mapos_cliente_id)
                 VALUES (?, ?, ?, ?, ?, ?)',
                'issiii', [$id, $chave, $numero, $vinculoId, $pedidoId, $clienteId]);
            $criados++;
            $confirmar[] = $chave;
        }
    } finally {
        $conn->close();
    }
    if ($confirmar) {
        $conf = siteBaseHttp($inst, $cfg, 'pedidos_confirmar', 'POST',
            ['pedidos' => $confirmar], null, $transporte);
        if (!$conf['ok']) {
            $avisos[] = 'Pedidos entraram, mas a confirmação no site falhou; '
                . 'na próxima sincronização eles não duplicam.';
        }
    }
    $msg = $criados . ' pedido(s) do site entraram nos Pedidos da base'
        . ($jaExistiam ? ' · ' . $jaExistiam . ' já existia(m), sem duplicar' : '') . '.';
    return ['ok' => $avisos === [], 'criados' => $criados,
        'ja_existiam' => $jaExistiam, 'avisos' => $avisos, 'mensagem' => $msg];
}

/** Sincronização completa: empresa + pedidos (avisos, sem travar). */
function siteBaseSincronizar(LocalDbAdapter $db, array $cfg, int $id,
                             ?callable $transporte = null): array {
    $avisos = [];
    $emp = siteBaseSincronizarEmpresa($db, $cfg, $id, $transporte);
    if (empty($emp['ok'])) $avisos[] = (string)$emp['erro'];
    $ped = siteBaseSincronizarPedidos($db, $cfg, $id, $transporte);
    if (empty($ped['ok']) && !empty($ped['erro'])) $avisos[] = (string)$ped['erro'];
    foreach ((array)($ped['avisos'] ?? []) as $a) $avisos[] = (string)$a;
    return ['ok' => $avisos === [], 'avisos' => $avisos,
        'mensagem' => trim(($emp['mensagem'] ?? '') . ' ' . ($ped['mensagem'] ?? ''))];
}

/**
 * Atualização remota: backup de dados + enviar o ZIP guardado.
 * O site valida versão maior, preserva storage/config e tem rollback.
 */
function siteBaseAtualizarRemoto(LocalDbAdapter $db, array $cfg, int $id,
                                 ?string $zipPath = null,
                                 ?callable $transporte = null): array {
    $inst = siteBaseLinha($db, $id);
    if (!$inst || !siteBaseEhSite($inst)) return ['ok' => false, 'erro' => 'Base site não encontrada.'];
    $zipPath = $zipPath ?: dirname(__DIR__) . '/storage/bases/'
        . preg_replace('/[^a-z0-9-]/', '-', strtolower((string)($inst['base_slug'] ?? ''))) . '.zip';
    if (!is_file($zipPath)) {
        return ['ok' => false, 'erro' => 'Pacote do site não guardado no Painel. Importe o ZIP de novo.'];
    }
    $info = siteBaseInfoFromZip($zipPath);
    if (!$info) return ['ok' => false, 'erro' => 'Pacote guardado não é ZIP de base site.'];
    $ping = siteBaseHttp($inst, $cfg, 'ping', 'GET', null, null, $transporte);
    if ($ping['ok'] && ($ping['data']['autenticado'] ?? true) === false) {
        return ['ok' => false, 'erro' => 'Token do site não confere; atualização remota não enviada.'];
    }
    if (!$ping['ok']) return ['ok' => false, 'erro' => $ping['erro']];
    $atual = trim((string)($ping['data']['versao'] ?? $inst['mapos_version']));
    if (version_compare($info['versao'], $atual, '<=')) {
        coreDbExec($db, 'UPDATE ext_installations SET mapos_version = ? WHERE id = ?',
            'si', [$atual, $id]);
        return ['ok' => true, 'ja_atualizado' => true,
            'mensagem' => 'Site já está na v' . $atual . '; nada a atualizar.'];
    }
    $bkp = siteBaseHttp($inst, $cfg, 'backup', 'POST', [], null, $transporte);
    $avisos = [];
    if (!$bkp['ok']) $avisos[] = 'Backup de dados antes da atualização falhou: ' . $bkp['erro'];
    $r = siteBaseHttp($inst, $cfg, 'atualizar', 'POST', null, $zipPath, $transporte);
    if (!$r['ok']) {
        siteBaseGravarTeste($db, $id, false, 'Atualização remota falhou: ' . $r['erro']);
        return ['ok' => false, 'erro' => 'Atualização do site falhou: ' . $r['erro'],
            'avisos' => $avisos];
    }
    $nova = trim((string)($r['data']['versao'] ?? $info['versao']));
    coreDbExec($db, 'UPDATE ext_installations SET mapos_version = ? WHERE id = ?',
        'si', [$nova, $id]);
    $msg = 'Site atualizado remotamente p/ v' . $nova
        . (!empty($r['data']['backup']) ? ' (backup ' . $r['data']['backup'] . ')' : '') . '.';
    siteBaseGravarTeste($db, $id, true, $msg);
    return ['ok' => true, 'mensagem' => $msg, 'versao' => $nova, 'avisos' => $avisos];
}

/** Renova o token: gera no Painel e empurra com o atual (site >= 1.1.2). */
function siteBaseRenovarToken(LocalDbAdapter $db, array $cfg, int $id,
                              ?callable $transporte = null): array {
    $inst = siteBaseLinha($db, $id);
    if (!$inst || !siteBaseEhSite($inst)) return ['ok' => false, 'erro' => 'Base site não encontrada.'];
    $novo = 'pm-site-' . bin2hex(random_bytes(24));
    if (trim((string)($inst['url'] ?? '')) !== '' && siteBaseToken($inst, $cfg) !== '') {
        $r = siteBaseHttp($inst, $cfg, 'token_atualizar', 'POST',
            ['novo_token' => $novo], null, $transporte);
        if (!$r['ok']) {
            return ['ok' => false, 'erro' => 'Site não aceitou o token novo: ' . $r['erro']
                . ' Token atual mantido.'];
        }
    }
    coreDbExec($db, 'UPDATE ext_installations SET api_token_enc = ? WHERE id = ?',
        'si', [encryptTokenCfg($novo, $cfg), $id]);
    return ['ok' => true,
        'mensagem' => 'Token renovado pelo Painel. O site já guarda a cópia nova; '
            . 'o antigo não vale mais.'];
}

/**
 * Importa o ZIP de uma base site: catálogo/cofre, registro da base,
 * vínculo, token gerenciado e, quando já conectada, atualização
 * remota + sincronização. Nunca trava por licença Pro.
 */
function siteBaseRegistrarImportacao(LocalDbAdapter $db, array $cfg, string $zipPath,
                                     string $origName, array $currentUser,
                                     ?callable $transporte = null): array {
    ensureSiteBaseSchema($db);
    $info = siteBaseInfoFromZip($zipPath);
    if (!$info) {
        return ['ok' => false,
            'erro' => 'Não reconhecido como base site: faltou base.json (tipo "base") com a API do site no ZIP.'];
    }
    if ($info['min_panel_version'] !== ''
        && version_compare(PAINEL_MASTER_VERSION, $info['min_panel_version'], '<')) {
        return ['ok' => false, 'erro' => '"' . $info['nome'] . '" exige Painel v'
            . $info['min_panel_version'] . ' ou superior (atual: v'
            . PAINEL_MASTER_VERSION . '). Atualize o Painel primeiro.'];
    }
    $catalogo = siteBaseCatalogo($db, $info['slug']);
    if ($catalogo && version_compare($info['versao'], (string)$catalogo['versao'], '<')) {
        return ['ok' => false, 'erro' => 'Importação bloqueada: "' . $info['nome']
            . '" v' . $info['versao'] . ' é mais antiga que a v' . $catalogo['versao']
            . ' já no catálogo. Nada foi alterado.'];
    }
    $avisos = [];
    $recurso = $info['recurso_pro'] !== '' ? $info['recurso_pro'] : SITE_PRO_RECURSO;
    $proAtivo = function_exists('licencaRecursoProValido')
        && licencaRecursoProValido($db, $recurso);
    if (!$proAtivo) {
        $avisos[] = 'Recurso Pro "' . $recurso . '" sem licença ativa neste servidor; '
            . 'a base foi registrada mesmo assim (quem tem Painel Pro recebe os recursos novos).';
    }
    // Pacote vivo da base + cofre (última versão p/ atualizar/baixar).
    $basesDir = dirname(__DIR__) . '/storage/bases';
    if (!is_dir($basesDir)) @mkdir($basesDir, 0750, true);
    foreach ([$basesDir] as $d) {
        if (!is_file($d . '/.htaccess')) @file_put_contents($d . '/.htaccess', "Require all denied\nDeny from all\n");
        if (!is_file($d . '/index.php')) @file_put_contents($d . '/index.php', "<?php http_response_code(403);\n");
    }
    $zipVivo = $basesDir . '/' . $info['slug'] . '.zip';
    if (!@copy($zipPath, $zipVivo)) {
        return ['ok' => false, 'erro' => 'Não consegui guardar o pacote do site (permissão de storage/).'];
    }
    try {
        cofrePacotesGuardar($db, $info['slug'], $info['nome'], $info['versao'],
            $zipPath, 'importacao-base', (string)($currentUser['name'] ?? ''));
    } catch (Throwable $e) {
        $avisos[] = 'Cofre não guardou o pacote: ' . $e->getMessage();
    }
    setSetting($db, 'site_base_catalog_' . $info['slug'], (string)json_encode([
        'versao' => $info['versao'], 'nome' => $info['nome'],
        'recurso_pro' => $recurso, 'importado_em' => date('c'),
    ], JSON_UNESCAPED_UNICODE));

    $existente = siteBasePorSlug($db, $info['slug']);
    if (!$existente) {
        foreach ((array)($info['aliases'] ?? []) as $alias) {
            $existente = siteBasePorSlug($db, (string)$alias);
            if ($existente) break;
        }
    }
    $manifestJson = (string)json_encode($info['manifest'],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $tokenGerado = false;
    if ($existente) {
        $id = (int)$existente['id'];
        coreDbExec($db,
            'UPDATE ext_installations SET name = ?, base_slug = ?,
             base_manifest_json = ?, api_docs_path = ? WHERE id = ?',
            'ssssi', [$info['nome'], $info['slug'], $manifestJson,
             $info['api_path'] . '?acao=ping', $id]);
        if (trim((string)($existente['api_token_enc'] ?? '')) === '') {
            coreDbExec($db, 'UPDATE ext_installations SET api_token_enc = ? WHERE id = ?',
                'si', [encryptTokenCfg('pm-site-' . bin2hex(random_bytes(24)), $cfg), $id]);
            $tokenGerado = true;
        }
    } else {
        $vinculaveis = siteBaseBasesVinculaveis($db);
        $vinculoId = count($vinculaveis) === 1 ? (int)$vinculaveis[0]['id'] : null;
        coreDbExec($db,
            "INSERT INTO ext_installations (name, url, mapos_version, responsible,
             environment, status, base_type, base_slug, linked_installation_id,
             base_manifest_json, api_docs_path, api_token_enc, notes)
             VALUES (?, '', ?, ?, 'Producao', 'Aguardando URL', 'site', ?, ?, ?, ?, ?, ?)",
            'ssssissss',
            [$info['nome'], $info['versao'], (string)($currentUser['name'] ?? ''),
             $info['slug'], $vinculoId, $manifestJson,
             $info['api_path'] . '?acao=ping',
             encryptTokenCfg('pm-site-' . bin2hex(random_bytes(24)), $cfg),
             'Base site importada de ' . $origName]);
        $id = (int)(coreDbOne($db,
            "SELECT MAX(id) AS id FROM ext_installations WHERE base_type = 'site' AND base_slug = ?",
            's', [$info['slug']])['id'] ?? 0);
        $tokenGerado = true;
        if ($vinculoId === null) {
            $avisos[] = count($vinculaveis) === 0
                ? 'Cadastre a base MapOS e vincule em Ambientes p/ empresa/pedidos fluírem.'
                : 'Vincule o site à base certa em Ambientes (há mais de uma).';
        }
    }
    $inst = siteBaseLinha($db, $id);
    $conectada = $inst && trim((string)$inst['url']) !== ''
        && siteBaseToken($inst, $cfg) !== '';
    $atualizacao = null;
    if ($conectada) {
        $atualizacao = siteBaseAtualizarRemoto($db, $cfg, $id, $zipVivo, $transporte);
        if (empty($atualizacao['ok'])) {
            $avisos[] = (string)($atualizacao['erro'] ?? 'Atualização remota falhou.');
        }
        foreach ((array)($atualizacao['avisos'] ?? []) as $a) $avisos[] = (string)$a;
        if (!empty($atualizacao['ok'])) {
            $sync = siteBaseSincronizar($db, $cfg, $id, $transporte);
            foreach ((array)$sync['avisos'] as $a) $avisos[] = (string)$a;
        }
    } else {
        $avisos[] = 'Abra Conectar site no card: o Painel pareia sozinho, sem copiar token nem editar arquivo.';
    }
    recordAudit($db, $avisos ? 'WARN' : 'SUCCESS', 'ambiente', 'site_base.import',
        'Base site "' . $info['nome'] . '" v' . $info['versao']
        . ' importada (' . $origName . '); registro #' . $id
        . ($tokenGerado ? '; token gerado pelo Painel' : '')
        . ($atualizacao && !empty($atualizacao['ok'])
            ? '; ' . (string)$atualizacao['mensagem'] : '')
        . ($avisos ? ' Avisos: ' . implode(' ', $avisos) : ''),
        $currentUser);
    return ['ok' => true, 'base' => true, 'installationId' => $id,
        'slug' => $info['slug'], 'name' => $info['nome'],
        'version' => $info['versao'], 'avisos' => $avisos,
        'token_gerado' => $tokenGerado, 'pro_ativo' => $proAtivo,
        'atualizacao' => $atualizacao,
        'zipBytes' => (int)@filesize($zipPath)];
}

/** Base site pelo token X-Painel-Token (comparação em tempo constante). */
function siteBasePorToken(LocalDbAdapter $db, array $cfg, string $token): ?array {
    if (trim($token) === '') return null;
    ensureSiteBaseSchema($db);
    foreach (coreDbAll($db,
        "SELECT * FROM ext_installations WHERE base_type = 'site'") as $inst) {
        $gravado = siteBaseToken($inst, $cfg);
        if ($gravado !== '' && hash_equals($gravado, trim($token))) return $inst;
    }
    return null;
}

/** Empurra o status do pagamento p/ o site atualizar o pedido. */
function siteBaseEmpurrarPagamento(LocalDbAdapter $db, array $cfg, int $siteId,
                                   array $pagamento, ?callable $transporte = null): array {
    $inst = siteBaseLinha($db, $siteId);
    if (!$inst || !siteBaseEhSite($inst)) return ['ok' => false, 'erro' => 'Base site não encontrada.'];
    $r = siteBaseHttp($inst, $cfg, 'pagamento_status', 'POST', [
        'chave_idempotencia' => (string)($pagamento['chave_idempotencia'] ?? ''),
        'numero' => (string)($pagamento['referencia'] ?? ''),
        'pagamento_id' => (int)($pagamento['id'] ?? 0),
        'txid' => (string)($pagamento['provedor_id'] ?? ''),
        'status' => (string)($pagamento['status'] ?? 'pendente'),
        'pago_em' => $pagamento['pago_em'] ?? null,
        'valor_centavos' => (int)($pagamento['valor_centavos'] ?? 0),
        'forma' => (string)($pagamento['metodo'] ?? ''),
        'provedor' => (string)($pagamento['provedor'] ?? ''),
    ], null, $transporte);
    return $r['ok'] ? ['ok' => true]
        : ['ok' => false, 'erro' => $r['erro']];
}

/**
 * Pagamento confirmado -> pedido nos Pedidos + lançamento pago no
 * financeiro da base vinculada, idempotente, e status p/ o site.
 * Fila offline: se a base/site não responder, o pagamento fica pago
 * no Painel e a próxima sincronização retoma sem duplicar
 * (ext_site_sync + faturado_em + marcador no lançamento).
 */
function siteBasePagamentoConfirmado(LocalDbAdapter $db, array $cfg, array $pagamento,
                                     ?callable $transporte = null): array {
    $avisos = [];
    if (($pagamento['status'] ?? '') !== 'pago') {
        return ['ok' => true, 'avisos' => []];
    }
    $chave = trim((string)($pagamento['chave_idempotencia'] ?? ''));
    $siteId = (int)($pagamento['origem_id'] ?? 0);
    if ($chave === '' || $siteId <= 0) return ['ok' => true, 'avisos' => []];
    // Garante o pedido nos Pedidos (puxa a fila do site).
    $sync = siteBaseSincronizarPedidos($db, $cfg, $siteId, $transporte);
    foreach ((array)($sync['avisos'] ?? []) as $a) $avisos[] = (string)$a;
    if (empty($sync['ok']) && !empty($sync['erro'])) $avisos[] = (string)$sync['erro'];
    $vinculo = coreDbOne($db,
        'SELECT * FROM ext_site_sync WHERE chave_idempotencia = ? LIMIT 1', 's', [$chave]);
    $pedidoId = (int)($vinculo['mapos_pedido_id'] ?? 0);
    $maposId = (int)($vinculo['mapos_installation_id'] ?? 0);
    $clienteId = (int)($vinculo['mapos_cliente_id'] ?? 0);
    if ($pedidoId > 0 && $maposId > 0) {
        $vinculada = siteBaseLinha($db, $maposId);
        $conn = $vinculada ? baseDbConnection($vinculada) : null;
        if ($conn) {
            try {
                ensurePedidosBancadaSchema($conn, 'app_');
                $st = $conn->prepare('SELECT id, codigo, valor_liquido, faturado_em, clientes_id
                    FROM app_pedidos WHERE id = ? LIMIT 1');
                $st->bind_param('i', $pedidoId); $st->execute();
                $ped = $st->get_result()->fetch_assoc(); $st->close();
                if ($ped && empty($ped['faturado_em'])) {
                    $formas = ['pix' => 'Pix', 'cartao' => 'Cartão de Crédito',
                        'boleto' => 'Boleto', 'link' => 'Pix'];
                    $forma = $formas[(string)($pagamento['metodo'] ?? '')] ?? 'Pix';
                    $valor = number_format(((int)$pagamento['valor_centavos']) / 100, 2, '.', '');
                    $payload = ['tipo' => 'receita',
                        'descricao' => 'Pedido do site ' . (string)$ped['codigo'] . ' · ' . $forma,
                        'cliente_fornecedor' => 'Cliente do site',
                        'valor' => $valor,
                        'data_vencimento' => date('Y-m-d'),
                        'forma_pagamento' => $forma,
                        'pago' => true, 'data_pagamento' => date('Y-m-d'),
                        'observacoes' => '[Painel Master · Pagamento do site] pedido '
                            . (string)$ped['codigo'] . ' · ' . $chave];
                    $cid = $clienteId ?: (int)($ped['clientes_id'] ?? 0);
                    if ($cid > 0) $payload['cliente_id'] = $cid;
                    $r = maposApiRequest($db, $cfg, $vinculada, 'POST', 'lancamentos', $payload);
                    $criado = $r['data']['data'][0] ?? null;
                    if ($r['ok'] && is_array($criado) && !empty($criado['id'])) {
                        $st2 = $conn->prepare(
                            "UPDATE app_pedidos SET faturado_em = NOW(), status = 'Faturado'
                             WHERE id = ? AND faturado_em IS NULL");
                        $st2->bind_param('i', $pedidoId); $st2->execute(); $st2->close();
                    } else {
                        $avisos[] = 'Pagamento confirmado, lançamento ainda não gerado na base (HTTP '
                            . (int)$r['status'] . '); retoma na próxima sincronização.';
                    }
                }
            } finally { $conn->close(); }
        } else {
            $avisos[] = 'Base vinculada inacessível; lançamento retoma na próxima sincronização.';
        }
    } else {
        $avisos[] = 'Pedido ainda na fila do site; pagamento vinculado retoma na sincronização.';
    }
    $push = siteBaseEmpurrarPagamento($db, $cfg, $siteId, $pagamento, $transporte);
    if (empty($push['ok'])) {
        $avisos[] = 'Site ainda não recebeu o status pago: ' . (string)$push['erro'];
    }
    return ['ok' => $avisos === [], 'avisos' => $avisos];
}

/* =====================================================================
 * Importar catálogo do site p/ o MapOS vinculado (1.10.12m)
 * Ao vincular (Conectar ao MapOS), oferecer importar os produtos do
 * site (variantes, preços, peso, categoria e SKU) p/ o MapOS
 * escolhido, sem duplicar: dedupe pelo SKU (codigo_barras do MapOS)
 * + tabela de mapeamento site<->MapOS no Painel, devolvida ao site
 * (acao=produtos_mapeamento_atualizar) p/ as sincronizações seguintes
 * saberem qual produto do MapOS é qual produto do site.
 * ===================================================================== */

/** SKU estável do produto do site (sem SKU, o id vira o SKU). */
function siteBaseProdutoSku(array $p): string {
    $sku = trim((string)($p['sku'] ?? $p['codigo'] ?? $p['codigo_barras'] ?? ''));
    if ($sku === '') $sku = strtoupper(trim((string)($p['id'] ?? '')));
    return mb_substr($sku, 0, 70);
}

/** Normaliza 1 produto do catálogo do site p/ importar no MapOS. */
function siteBaseProdutoNormalizar(array $p): ?array {
    $siteId = trim((string)($p['id'] ?? $p['sku'] ?? ''));
    $nome = mb_substr(trim((string)($p['nome'] ?? $p['descricao'] ?? '')), 0, 80);
    if ($siteId === '' || $nome === '') return null;
    $preco = max(0, (float)($p['preco'] ?? $p['preco_venda'] ?? 0));
    $variantes = array_values(array_filter((array)($p['variantes'] ?? []), 'is_array'));
    $extras = [];
    foreach ($variantes as $v) {
        foreach ((array)($v['opcoes'] ?? []) as $op) {
            if (is_array($op) && isset($op['extra'])) $extras[] = (float)$op['extra'];
        }
    }
    return [
        'site_produto_id' => mb_substr($siteId, 0, 120),
        'sku' => siteBaseProdutoSku($p),
        'nome' => $nome,
        'descricao' => mb_substr(trim((string)($p['descricao'] ?? '')), 0, 2000),
        'categoria' => mb_substr(trim((string)($p['categoria'] ?? $p['grupo'] ?? '')), 0, 120),
        'preco' => round($preco, 2),
        'preco_custo' => round(max(0, (float)($p['preco_custo'] ?? $p['custo'] ?? 0)), 2),
        'estoque' => max(0, (int)($p['estoque'] ?? 0)),
        'unidade' => mb_substr(trim((string)($p['unidade'] ?? 'UN')) ?: 'UN', 0, 10),
        'peso_kg' => round(max(0, (float)($p['peso_kg'] ?? $p['peso'] ?? 0)), 3),
        'variantes' => $variantes,
        'preco_min' => round($preco + ($extras ? min(0, min($extras)) : 0), 2),
        'preco_max' => round($preco + ($extras ? max(0, max($extras)) : 0), 2),
    ];
}

function ensureSiteProdutosMapSchema(LocalDbAdapter $db): void {
    ensureSiteBaseSchema($db);
    $sql = $db->driver === 'sqlite'
        ? "CREATE TABLE IF NOT EXISTS ext_site_produtos_map (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            site_installation_id INTEGER NOT NULL,
            mapos_installation_id INTEGER NOT NULL,
            site_produto_id TEXT NOT NULL, sku TEXT NOT NULL DEFAULT '',
            mapos_produto_id INTEGER NOT NULL, dados_json TEXT NOT NULL DEFAULT '{}',
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(site_installation_id, mapos_installation_id, site_produto_id))"
        : "CREATE TABLE IF NOT EXISTS ext_site_produtos_map (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            site_installation_id INT NOT NULL, mapos_installation_id INT NOT NULL,
            site_produto_id VARCHAR(120) NOT NULL, sku VARCHAR(70) NOT NULL DEFAULT '',
            mapos_produto_id INT NOT NULL, dados_json TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_site_prod (site_installation_id, mapos_installation_id, site_produto_id),
            KEY idx_site_prod_sku (sku)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    try { $db->query($sql); } catch (Throwable $e) {}
}

/** Mapeamento guardado site<->MapOS (p/ sincronizações seguintes). */
function siteBaseProdutosMapeamento(LocalDbAdapter $db, int $siteId, int $maposId): array {
    ensureSiteProdutosMapSchema($db);
    $rows = coreDbAll($db,
        'SELECT site_produto_id, sku, mapos_produto_id, dados_json
         FROM ext_site_produtos_map
         WHERE site_installation_id = ? AND mapos_installation_id = ?
         ORDER BY site_produto_id', 'ii', [$siteId, $maposId]);
    return array_map(static fn(array $r): array => [
        'site_produto_id' => (string)$r['site_produto_id'],
        'sku' => (string)$r['sku'],
        'mapos_produto_id' => (int)$r['mapos_produto_id'],
        'dados' => json_decode((string)$r['dados_json'], true) ?: [],
    ], $rows);
}

/** Categoria/peso/variantes no cadastro estendido, se a base tiver. */
function siteBaseProdutoExtGravar(array $vinculada, int $produtoId, array $prod): void {
    $conn = baseDbConnection($vinculada);
    if (!$conn) return;
    try {
        $tabela = null;
        foreach (['app_precos_produto_ext', 'precos_produto_ext'] as $cand) {
            $res = $conn->query("SHOW TABLES LIKE '" . $cand . "'");
            if ($res && $res->num_rows > 0) { $tabela = $cand; break; }
        }
        if (!$tabela) return;
        $obs = 'Site: SKU ' . $prod['sku']
            . ($prod['peso_kg'] > 0 ? ' · peso ' . $prod['peso_kg'] . ' kg' : '')
            . ($prod['variantes'] ? ' · variantes: ' . implode('; ', array_map(
                static fn(array $v): string => (string)($v['label'] ?? $v['id'] ?? '')
                    . ' (' . implode(', ', array_map(
                        static fn($op): string => is_array($op)
                            ? (string)($op['label'] ?? $op['valor'] ?? '') : (string)$op,
                        (array)($v['opcoes'] ?? []))) . ')',
                $prod['variantes'])) : '');
        $st = $conn->prepare("INSERT INTO `{$tabela}` (produtos_id, categoria, observacoes)
            VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE
            categoria = IF(VALUES(categoria) <> '', VALUES(categoria), categoria),
            observacoes = VALUES(observacoes)");
        $cat = $prod['categoria'];
        $obs = mb_substr($obs, 0, 2000);
        $st->bind_param('iss', $produtoId, $cat, $obs);
        $st->execute();
        $st->close();
    } catch (Throwable $e) {
    } finally {
        $conn->close();
    }
}

/**
 * Importa o catálogo do site p/ o MapOS vinculado. Dedupe pelo SKU
 * (codigo_barras) e pelo mapeamento já guardado; repetir atualiza o
 * preço e não duplica nem mexe no estoque de quem já existe.
 * $apiFn injetável p/ teste: (metodo, caminho, corpo) => resposta
 * no formato de maposApiRequest.
 */
function siteBaseImportarProdutos(LocalDbAdapter $db, array $cfg, int $id,
                                  ?callable $transporte = null,
                                  ?callable $apiFn = null): array {
    ensureSiteProdutosMapSchema($db);
    $inst = siteBaseLinha($db, $id);
    if (!$inst || !siteBaseEhSite($inst)) return ['ok' => false, 'erro' => 'Base site não encontrada.'];
    $vinculoId = (int)($inst['linked_installation_id'] ?? 0);
    $vinculada = $vinculoId > 0 ? siteBaseLinha($db, $vinculoId) : null;
    if (!$vinculada) {
        return ['ok' => false, 'erro' => 'Vincule o site a um MapOS primeiro p/ importar os produtos.'];
    }
    $r = siteBaseHttp($inst, $cfg, 'produtos', 'GET', null, null, $transporte);
    if (!$r['ok']) return ['ok' => false, 'erro' => 'Site não devolveu o catálogo: ' . (string)$r['erro']];
    $catalogo = (array)($r['data']['catalogo'] ?? $r['data']);
    $lista = (array)($catalogo['produtos'] ?? $r['data']['produtos'] ?? []);
    if ($lista === []) return ['ok' => false, 'erro' => 'Catálogo do site vazio; nada p/ importar.'];
    $api = $apiFn ?: static fn(string $m, string $p, ?array $b = null): array =>
        maposApiRequest($db, $cfg, $vinculada, $m, $p, $b);
    $criados = 0; $atualizados = 0; $avisos = []; $mapeamento = [];
    foreach ($lista as $item) {
        if (!is_array($item)) continue;
        $prod = siteBaseProdutoNormalizar($item);
        if (!$prod) { $avisos[] = 'Produto do site sem id/nome ignorado.'; continue; }
        $maposProdutoId = 0;
        $guardado = coreDbOne($db,
            'SELECT mapos_produto_id FROM ext_site_produtos_map
             WHERE site_installation_id = ? AND mapos_installation_id = ?
               AND site_produto_id = ? LIMIT 1',
            'iis', [$id, $vinculoId, $prod['site_produto_id']]);
        if ($guardado) $maposProdutoId = (int)$guardado['mapos_produto_id'];
        if ($maposProdutoId <= 0 && $prod['sku'] !== '') {
            $busca = $api('GET', 'produtos?por_pagina=20&busca=' . urlencode($prod['sku']));
            foreach ((array)($busca['data']['data'] ?? $busca['data']['produtos'] ?? []) as $cand) {
                if (is_array($cand) && !empty($cand['id'])
                    && strcasecmp(trim((string)($cand['codigo_barras'] ?? '')), $prod['sku']) === 0) {
                    $maposProdutoId = (int)$cand['id'];
                    break;
                }
            }
        }
        if ($maposProdutoId > 0) {
            $upd = $api('PATCH', 'produtos/' . $maposProdutoId, [
                'descricao' => $prod['nome'],
                'preco_venda' => number_format($prod['preco'], 2, '.', ''),
                'codigo_barras' => $prod['sku'],
            ]);
            if (empty($upd['ok'])) {
                $avisos[] = $prod['nome'] . ': já existe no MapOS (#' . $maposProdutoId
                    . '), mas atualizar o preço falhou (HTTP ' . (int)($upd['status'] ?? 0) . ').';
            } else {
                $atualizados++;
            }
        } else {
            $novo = $api('POST', 'produtos', [
                'descricao' => $prod['nome'], 'unidade' => $prod['unidade'],
                'preco_compra' => number_format($prod['preco_custo'], 2, '.', ''),
                'preco_venda' => number_format($prod['preco'], 2, '.', ''),
                'estoque' => $prod['estoque'], 'codigo_barras' => $prod['sku'],
                'entrada' => true, 'saida' => true,
            ]);
            $maposProdutoId = (int)($novo['data']['data']['id'] ?? $novo['data']['id'] ?? 0);
            if (empty($novo['ok']) || $maposProdutoId <= 0) {
                $avisos[] = $prod['nome'] . ': MapOS recusou o cadastro (HTTP '
                    . (int)($novo['status'] ?? 0) . ').';
                continue;
            }
            $criados++;
        }
        siteBaseProdutoExtGravar($vinculada, $maposProdutoId, $prod);
        $dados = $prod;
        unset($dados['variantes']);
        $dados['variantes'] = $prod['variantes'];
        $upsert = $db->driver === 'sqlite'
            ? 'INSERT INTO ext_site_produtos_map
               (site_installation_id, mapos_installation_id, site_produto_id, sku,
                mapos_produto_id, dados_json) VALUES (?, ?, ?, ?, ?, ?)
               ON CONFLICT(site_installation_id, mapos_installation_id, site_produto_id)
               DO UPDATE SET sku = excluded.sku,
                 mapos_produto_id = excluded.mapos_produto_id,
                 dados_json = excluded.dados_json, updated_at = CURRENT_TIMESTAMP'
            : 'INSERT INTO ext_site_produtos_map
               (site_installation_id, mapos_installation_id, site_produto_id, sku,
                mapos_produto_id, dados_json) VALUES (?, ?, ?, ?, ?, ?)
               ON DUPLICATE KEY UPDATE sku = VALUES(sku),
                 mapos_produto_id = VALUES(mapos_produto_id),
                 dados_json = VALUES(dados_json)';
        coreDbExec($db, $upsert, 'iissis',
            [$id, $vinculoId, $prod['site_produto_id'], $prod['sku'],
                $maposProdutoId, (string)json_encode($dados, JSON_UNESCAPED_UNICODE)]);
        $mapeamento[] = ['site_produto_id' => $prod['site_produto_id'],
            'sku' => $prod['sku'], 'mapos_produto_id' => $maposProdutoId,
            'nome' => $prod['nome'], 'categoria' => $prod['categoria'],
            'preco' => $prod['preco'], 'peso_kg' => $prod['peso_kg']];
    }
    // Devolve o mapeamento ao site p/ sincronizações seguintes.
    if ($mapeamento) {
        $push = siteBaseHttp($inst, $cfg, 'produtos_mapeamento_atualizar', 'POST', [
            'mapos_id' => $vinculoId, 'mapos_nome' => (string)$vinculada['name'],
            'mapeamento' => $mapeamento,
        ], null, $transporte);
        if (empty($push['ok']) && (int)($push['status'] ?? 0) !== 404) {
            $avisos[] = 'Mapeamento guardado no Painel, mas o site não confirmou o recebimento.';
        } elseif ((int)($push['status'] ?? 0) === 404) {
            $avisos[] = 'Site ainda não guarda o mapeamento (versão antiga); ele fica no Painel.';
        }
    }
    $msg = 'Catálogo do site no MapOS: ' . $criados . ' produto(s) criado(s), '
        . $atualizados . ' já existia(m) pelo SKU (preço atualizado, sem duplicar).';
    return ['ok' => $avisos === [], 'criados' => $criados,
        'atualizados' => $atualizados, 'avisos' => $avisos,
        'mapeamento' => $mapeamento, 'mensagem' => $msg];
}

/* =====================================================================
 * Conectar site ao MapOS em poucos cliques (1.10.10m)
 * Um botão: escolhe o MapOS (automático se houver um só), marca os
 * módulos que o site usa (já vêm marcados), instala no MapOS os que
 * faltarem e estiverem no catálogo, grava o vínculo no site e faz a
 * primeira sincronização. Repetir não duplica nada.
 * ===================================================================== */

/** Módulos do MapOS que o site usa (slug => [rótulo, p/ quê, padrão]). */
function siteBaseModulosDoSite(?array $inst = null): array {
    $modulos = [
        'mapos-pedidos-trocas' => ['Pedidos & Trocas', 'pedido do site cai aqui, com arte anexada', true],
        'mapos-site' => ['Site', 'orçamentos e vitrine ligados à base', true],
        'mapos-orcamentos' => ['Orçamentos', 'orçamento do site vira OS/venda/pedido', true],
        'mapos-integracoes-externas' => ['Integrações Externas', 'pagamento do carrinho (Pix/cartão/boleto/link)', true],
        'mapos-tv-corporativa' => ['TV Corporativa', 'campanhas promocionais aparecem no site', true],
        'mapos-faturamento' => ['Financeiro', 'pagamento do site entra no financeiro', true],
        'mapos-pagar-depois' => ['Crediário do Cliente', 'pagar depois / saldo do cliente', true],
        'mapos-entregas' => ['Entregas', 'entrega/retirada do pedido do site', false],
        'mapos-precos-estoque' => ['Preços e Estoque', 'tabelas de preço e estoque no site', false],
    ];
    // Manifesto do site pode declarar os módulos que usa: eles entram
    // marcados (sem apagar os conhecidos).
    $manifest = $inst ? (json_decode((string)($inst['base_manifest_json'] ?? ''), true) ?: []) : [];
    foreach ((array)($manifest['modulos_usados'] ?? $manifest['modulos_mapos'] ?? []) as $slug) {
        $slug = trim((string)preg_replace('/[^a-z0-9-]/', '-', strtolower((string)$slug)), '-');
        if ($slug === '') continue;
        if (isset($modulos[$slug])) $modulos[$slug][2] = true;
        else $modulos[$slug] = [formatModuleDisplayName('', $slug), 'declarado pelo site', true];
    }
    return $modulos;
}

/** Módulos escolhidos p/ este site (salvo; vazio = padrão marcado). */
function siteBaseModulosEscolhidos(LocalDbAdapter $db, array $inst): array {
    $salvo = json_decode(getSetting($db, 'site_modulos_' . (int)$inst['id'], ''), true);
    if (is_array($salvo)) {
        return array_values(array_filter(array_map('strval', $salvo)));
    }
    $padrao = [];
    foreach (siteBaseModulosDoSite($inst) as $slug => $info) {
        if (!empty($info[2])) $padrao[] = $slug;
    }
    return $padrao;
}

/** Estado da conexão site→MapOS p/ checklist de poucos cliques. */
function siteBaseEstadoConexao(LocalDbAdapter $db, array $cfg, int $id): array {
    $inst = siteBaseLinha($db, $id);
    if (!$inst) return ['ok' => false];
    $vinculoId = (int)($inst['linked_installation_id'] ?? 0);
    $escolhidos = siteBaseModulosEscolhidos($db, $inst);
    $instalados = [];
    if ($vinculoId > 0 && $escolhidos) {
        $marks = implode(',', array_fill(0, count($escolhidos), '?'));
        $rows = coreDbAll($db,
            "SELECT m.slug FROM ext_module_deployments d
             JOIN ext_modules m ON m.id = d.module_id
             WHERE d.installation_id = ? AND d.status = 'active'
               AND m.slug IN ($marks)",
            'i' . str_repeat('s', count($escolhidos)),
            array_merge([$vinculoId], $escolhidos));
        $instalados = array_map(static fn(array $r): string => (string)$r['slug'], $rows);
    }
    $catalogo = [];
    if ($escolhidos) {
        $marks = implode(',', array_fill(0, count($escolhidos), '?'));
        foreach (coreDbAll($db, "SELECT slug FROM ext_modules WHERE slug IN ($marks)",
            str_repeat('s', count($escolhidos)), $escolhidos) as $r) {
            $catalogo[] = (string)$r['slug'];
        }
    }
    return [
        'ok' => true,
        'url' => trim((string)($inst['url'] ?? '')) !== '',
        'token' => siteBaseToken($inst, $cfg) !== '',
        'vinculo_id' => $vinculoId,
        'modulos_escolhidos' => $escolhidos,
        'modulos_instalados' => $instalados,
        'modulos_no_catalogo' => $catalogo,
        'modulos_faltando' => array_values(array_diff($escolhidos, $instalados)),
        'site_respondeu' => in_array((string)($inst['last_test_status'] ?? ''), ['ok', 'online'], true),
        'produtos_mapeados' => $vinculoId > 0
            ? count(siteBaseProdutosMapeamento($db, $id, $vinculoId)) : 0,
    ];
}

/**
 * Conecta tudo num clique: vínculo + módulos no MapOS + vínculo no
 * site + teste + primeira sincronização. $deployFn/$transporte
 * injetáveis p/ teste.
 */
function siteBaseConectar(LocalDbAdapter $db, array $cfg, int $id, int $maposId,
                          array $slugs, array $currentUser, string $painelUrl = '',
                          ?callable $transporte = null, ?callable $deployFn = null,
                          ?array $opcoes = null): array {
    $inst = siteBaseLinha($db, $id);
    if (!$inst || !siteBaseEhSite($inst)) return ['ok' => false, 'erro' => 'Base site não encontrada.'];
    $vinculaveis = siteBaseBasesVinculaveis($db);
    if ($maposId <= 0 && count($vinculaveis) === 1) $maposId = (int)$vinculaveis[0]['id'];
    $mapos = null;
    foreach ($vinculaveis as $cand) {
        if ((int)$cand['id'] === $maposId) $mapos = $cand;
    }
    if (!$mapos) {
        return ['ok' => false, 'erro' => $vinculaveis
            ? 'Escolha qual MapOS vincular a este site.'
            : 'Cadastre um MapOS em Ambientes primeiro.'];
    }
    $conhecidos = siteBaseModulosDoSite($inst);
    $slugs = array_values(array_filter(array_unique(array_map('strval', $slugs)),
        static fn(string $s): bool => isset($conhecidos[$s])));
    setSetting($db, 'site_modulos_' . $id, (string)json_encode($slugs));
    coreDbExec($db, 'UPDATE ext_installations SET linked_installation_id = ? WHERE id = ?',
        'ii', [$maposId, $id]);

    $passos = ['Site vinculado ao MapOS "' . $mapos['name'] . '".'];
    $avisos = [];
    // Instala no MapOS os módulos escolhidos que faltam (dependência
    // antes: Site antes de Orçamentos, pela ordem da lista conhecida).
    $maposLinha = siteBaseLinha($db, $maposId) ?: $mapos;
    $estado = siteBaseEstadoConexao($db, $cfg, $id);
    foreach (array_keys($conhecidos) as $slug) {
        if (!in_array($slug, $slugs, true)) continue;
        $rotulo = $conhecidos[$slug][0];
        if (in_array($slug, $estado['modulos_instalados'], true)) {
            $passos[] = $rotulo . ': já instalado no MapOS.';
            continue;
        }
        $mod = coreDbOne($db, 'SELECT * FROM ext_modules WHERE slug = ? LIMIT 1', 's', [$slug]);
        if (!$mod) {
            $avisos[] = $rotulo . ': não está no catálogo do Painel — importe o ZIP dele em Módulos e clique em Conectar de novo.';
            continue;
        }
        $res = $deployFn !== null
            ? $deployFn($mod, $maposLinha)
            : deployModuleToInstallation($db, $cfg, $mod, $maposLinha, $currentUser, $painelUrl);
        if (!empty($res['ok']) || empty($res['blocked'])) {
            $passos[] = $rotulo . ': instalado no MapOS.';
        } else {
            $avisos[] = $rotulo . ': ' . implode(' ', (array)($res['warnings'] ?? ['não instalou.']));
        }
        foreach ((array)($res['warnings'] ?? []) as $w) {
            if (empty($res['blocked'])) $avisos[] = $rotulo . ': ' . $w;
        }
    }
    // Pareamento automático e invisível: mesmo servidor grava
    // sozinho; outro servidor, arquivo integrador pela URL.
    $pareou = siteBaseParearAutomatico($db, $cfg, $id, $transporte,
        $opcoes['transporte_conector'] ?? null, $opcoes['painel_root'] ?? null);
    $inst = siteBaseLinha($db, $id);
    if (!empty($pareou['ok'])) {
        $passos[] = (string)$pareou['mensagem'];
    } else {
        $avisos[] = (string)($pareou['erro'] ?? 'Não deu p/ parear o site agora.');
        return ['ok' => false, 'passos' => $passos, 'avisos' => $avisos,
            'precisa_integrador' => !empty($pareou['precisa_integrador']),
            'mensagem' => implode(' ', $passos)];
    }
    $vinculo = siteBaseHttp($inst, $cfg, 'vinculo_atualizar', 'POST', [
        'mapos_id' => $maposId, 'mapos_nome' => (string)$mapos['name'],
        'mapos_url' => (string)$mapos['url'], 'modulos' => $slugs,
    ], null, $transporte);
    if (!empty($vinculo['ok'])) $passos[] = 'Vínculo gravado no site.';
    elseif ((int)($vinculo['status'] ?? 0) !== 404) {
        $avisos[] = 'Site não gravou o vínculo: ' . (string)$vinculo['erro'];
    }
    $teste = siteBaseTestar($db, $cfg, $id, $transporte);
    if (!empty($teste['ok'])) $passos[] = (string)$teste['mensagem'];
    else $avisos[] = (string)($teste['erro'] ?? 'Site não respondeu ao teste.');
    if (!empty($teste['ok']) && !empty($opcoes['importar_produtos'])) {
        $imp = siteBaseImportarProdutos($db, $cfg, $id, $transporte,
            $opcoes['apiFn'] ?? null);
        if (trim((string)($imp['mensagem'] ?? '')) !== '') $passos[] = (string)$imp['mensagem'];
        if (!empty($imp['erro'])) $avisos[] = (string)$imp['erro'];
        foreach ((array)($imp['avisos'] ?? []) as $a) $avisos[] = (string)$a;
    }
    if (!empty($teste['ok'])) {
        $sync = siteBaseSincronizar($db, $cfg, $id, $transporte);
        if (trim((string)($sync['mensagem'] ?? '')) !== '') $passos[] = (string)$sync['mensagem'];
        foreach ((array)($sync['avisos'] ?? []) as $a) $avisos[] = (string)$a;
    }
    return ['ok' => $avisos === [], 'passos' => $passos, 'avisos' => $avisos,
        'mensagem' => implode(' ', $passos)];
}
