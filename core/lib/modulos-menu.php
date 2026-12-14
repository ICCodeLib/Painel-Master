<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: modulos-menu
 * Menu Extras da base: rótulos, itens/subitens, permissões de módulo na base.
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */


/**
 * Nome de exibição padronizado (regra do Edgar): Primeira Letra
 * Maiúscula de Cada Palavra, sem "_" e nunca slug/rota crua como nome
 * (tv_corporativa -> "TV Corporativa", mapos-pagar-depois ->
 * "MapOS Pagar Depois", relatorios_avancado -> "Relatorios
 * Avancado"). Siglas e nomes próprios já corretos são preservados
 * (PDV, TV, OS, API, APIv2, NF-e, NFS-e, NFC-e, MapOS, Pix,
 * InfinitePay...), assim como palavra toda em maiúsculas
 * (sigla) ou com maiúscula interna (nome próprio). É o helper único:
 * cards, menu Extras, títulos, relatórios, modal de importação,
 * console e central de configurações passam por aqui (via
 * moduleDisplayName/moduleMenuLabel ou direto). $fallbackSlug só é
 * usado quando $raw vem vazio (manifesto sem name).
 */
function formatModuleDisplayName(string $raw, string $fallbackSlug = ''): string {
    // Sufixo legado "(Extras MapOS)" (e variantes) nunca aparece no
    // nome exibido — configuracoes, cards, menu, relatorios (Edgar).
    $raw = trim((string)preg_replace('/\s*\(?\bExtras\s+(do\s+)?MapOS\b\)?\s*/iu', ' ', $raw));
    $texto = trim($raw);
    if ($texto === '') $texto = trim($fallbackSlug);
    if ($texto === '') return 'Módulo';
    // Nome conhecido inteiro (antes de quebrar slug com hífen).
    $inteiros = [
        'nf-e' => 'NF-e', 'nfs-e' => 'NFS-e', 'nfc-e' => 'NFC-e',
        'mapos' => 'MapOS', 'apiv2' => 'APIv2', 'pdv' => 'PDV', 'tv' => 'TV',
    ];
    $chaveInteiro = mb_strtolower($texto);
    if (isset($inteiros[$chaveInteiro])) return $inteiros[$chaveInteiro];
    // Slug/rota crua (sem espaços, só minúsculas/dígitos/-/_): vira
    // palavras. Prefixo técnico pm_/pm- de rota não é nome.
    if (!preg_match('/\s/u', $texto) && preg_match('/^[a-z0-9][a-z0-9_-]*$/', $texto)
        && (str_contains($texto, '_') || str_contains($texto, '-'))) {
        $texto = preg_replace('/^pm[_-]/', '', $texto) ?? $texto;
        $texto = str_replace(['_', '-'], ' ', $texto);
    } else {
        // "_" nunca aparece em nome exibido, mesmo com espaços.
        $texto = str_replace('_', ' ', $texto);
    }
    $conhecidas = [
        'mapos' => 'MapOS', 'pdv' => 'PDV', 'tv' => 'TV', 'os' => 'OS',
        'api' => 'API', 'apiv2' => 'APIv2', 'nf-e' => 'NF-e',
        'nfs-e' => 'NFS-e', 'nfc-e' => 'NFC-e', 'nfe' => 'NF-e',
        'pix' => 'Pix', 'whatsapp' => 'WhatsApp',
        'infinitepay' => 'InfinitePay', 'infinitetap' => 'InfiniteTap',
        'pagbank' => 'PagBank', 'pagseguro' => 'PagSeguro',
        'mercadolivre' => 'Mercado Livre', 'multiempresas' => 'Multi-Empresas',
        'pagar.me' => 'Pagar.me', 'google' => 'Google',
        'cpf' => 'CPF', 'cnpj' => 'CNPJ', 'imei' => 'IMEI', 'qr' => 'QR',
        'url' => 'URL', 'css' => 'CSS', 'js' => 'JS', 'html' => 'HTML',
        'php' => 'PHP', 'sql' => 'SQL', 'zip' => 'ZIP', 'pdf' => 'PDF',
        'xml' => 'XML', 'csv' => 'CSV', 'rh' => 'RH', 'ti' => 'TI',
    ];
    $palavra = static function (string $w) use ($conhecidas): string {
        if ($w === '') return $w;
        // Preserva pontuação das bordas: (Extras), Pedidos, "nome"
        if (!preg_match('/^([\(\[\{"\'«]*)(.*?)([\)\]\}"\'»,;:!?\.]*)$/u', $w, $m)) return $w;
        [, $pre, $core, $pos] = $m;
        if ($core === '') return $w;
        $lower = mb_strtolower($core);
        if (isset($conhecidas[$lower])) return $pre . $conhecidas[$lower] . $pos;
        // Sigla toda em maiúsculas ou nome próprio com maiúscula
        // interna já estão corretos: não mexer.
        if (preg_match('/\p{Lu}/u', $core)
            && (mb_strtoupper($core) === $core || preg_match('/.\p{Lu}/u', $core))) {
            return $w;
        }
        // Hífen dentro da palavra: cada parte capitalizada
        // (Multi-Empresas, E-Commerce); NF-e já saiu no mapa acima.
        if (str_contains($core, '-')) {
            $partes = array_map(static function (string $parte): string {
                if ($parte === '' || preg_match('/^[0-9]/', $parte)) return $parte;
                return mb_strtoupper(mb_substr($parte, 0, 1)) . mb_substr($parte, 1);
            }, explode('-', $core));
            return $pre . implode('-', $partes) . $pos;
        }
        if (preg_match('/^[0-9]/', $core) || preg_match('/^v[0-9]/', $core)) return $w; // 3.0, v5 já ok
        return $pre . mb_strtoupper(mb_substr($core, 0, 1)) . mb_substr($core, 1) . $pos;
    };
    $partes = preg_split('/(\s+)/u', trim($texto), -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
    $out = '';
    $primeiraPalavra = true;
    foreach ($partes as $parte) {
        if (preg_match('/^\s+$/u', $parte)) {
            $out .= ' ';
            continue;
        }
        // Preposição/artigo no meio do nome fica minúsculo:
        // "Config. do Painel", "Pedidos e Trocas" (nunca "Do"/"E").
        $minusculas = ['de', 'do', 'da', 'dos', 'das', 'e', 'em', 'no', 'na',
            'nos', 'nas', 'ao', 'aos', 'à', 'às', 'com', 'para', 'por'];
        if (!$primeiraPalavra && in_array(mb_strtolower($parte), $minusculas, true)) {
            $out .= mb_strtolower($parte);
        } else {
            $out .= $palavra($parte);
        }
        $primeiraPalavra = false;
    }
    $out = trim(preg_replace('/\s+/u', ' ', $out) ?? $out);
    return $out !== '' ? $out : 'Módulo';
}

/**
 * Nome de exibição do módulo: o personalizado (display_name, definido
 * pelo admin do Painel ao renomear) ou o original do manifesto (name),
 * sempre padronizado por formatModuleDisplayName(). Aceita linha de
 * ext_modules (name/display_name) e linhas de join
 * (mod_name/mod_display_name). Slug/manifesto nunca mudam ao renomear
 * e slug cru nunca é exibido como nome.
 */
function moduleDisplayName(array $row): string {
    $slug = (string)($row['slug'] ?? $row['mod_slug'] ?? '');
    $custom = trim((string)($row['display_name'] ?? $row['mod_display_name'] ?? ''));
    if ($custom !== '') return formatModuleDisplayName($custom, $slug);
    return formatModuleDisplayName((string)($row['name'] ?? $row['mod_name'] ?? ''), $slug);
}

/**
 * Rótulo do item no menu Extras da base: nome personalizado (se
 * houver) ou extraMenu.label do manifesto, padronizado. Sem label,
 * cai para o nome de exibição do módulo — nunca slug/rota crua.
 */
function moduleMenuLabel(array $row, array $manifest): string {
    $custom = trim((string)($row['display_name'] ?? $row['mod_display_name'] ?? ''));
    if ($custom !== '') return formatModuleDisplayName($custom, (string)($row['slug'] ?? ''));
    $extraMenu = is_array($manifest['extraMenu'] ?? null) ? $manifest['extraMenu'] : [];
    $label = trim((string)($extraMenu['label'] ?? ''));
    if ($label !== '') return formatModuleDisplayName($label, (string)($row['slug'] ?? ''));
    return moduleDisplayName($row);
}

/**
 * Itens ADICIONAIS do menu Extras declarados no manifesto
 * (extraMenu.items[], PDV v1.2.0): cada item tem label/route/icon/
 * permission próprios — ex.: caixa ("PDV / Frente de Caixa",
 * pmPdvCaixa) e administração ("Administração de PDVs", pmPdvAdmin)
 * como itens distintos, cada um escondido pela sua permissão.
 * Marcador no menu: MAPOS_EXTRA_ITEM:<slug>--<key>. O item principal
 * continua sendo extraMenu.label/route/icon/permission (marcador
 * <slug>). Guia: docs/GUIA-NOVOS-MODULOS.md.
 */
function moduleMenuAdditionalItems(array $manifest): array {
    $extraMenu = is_array($manifest['extraMenu'] ?? null) ? $manifest['extraMenu'] : [];
    $raw = is_array($extraMenu['items'] ?? null) ? $extraMenu['items'] : [];
    $out = []; $seen = [];
    foreach ($raw as $item) {
        if (!is_array($item)) continue;
        $route = trim((string)($item['route'] ?? ''));
        $label = trim((string)($item['label'] ?? ''));
        if ($route === '' || $label === '') continue;
        $key = preg_replace('/[^a-z0-9-]/', '-', strtolower(trim((string)($item['key'] ?? ''))));
        if ($key === '' || $key === '-') {
            $key = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($route)), '-');
        }
        if ($key === '' || isset($seen[$key])) continue;
        $seen[$key] = true;
        $permission = trim((string)($item['permission'] ?? ''));
        $out[] = [
            'key' => $key, 'label' => $label, 'route' => $route,
            'icon' => (string)($item['icon'] ?? ($extraMenu['icon'] ?? 'package')),
            // cSistema (admin da base) também é permissão válida de
            // tela — ex.: Financeiro do Faturamento, só admin; sem
            // aceitar aqui o item nascia visível p/ todo logado.
            'permission' => preg_match('/^(?:pm[A-Z][A-Za-z0-9]{1,60}|cSistema)$/', $permission) ? $permission : '',
            'openInNewWindow' => !empty($item['openInNewWindow']),
        ];
    }
    return $out;
}

/**
 * Rótulo reservado da central de configurações do Core: nenhum módulo
 * cria item/grupo "Configurações" (ou "Config. do Painel") no menu
 * Extras — o único ponto de entrada é Extras → Config. do Painel, e
 * tela administrativa de módulo entra como subitem/aba DENTRO dela
 * (centralActions/configSchema), nunca como grupo novo ao lado dela.
 * (Regra do Edgar, 2026-12-11: grupo "Configurações" do Gerenciador
 * de Impressões duplicava a central e o subitem cortava no celular.)
 */
function extrasMenuReservedConfigLabel(string $label): bool {
    $norm = mb_strtolower(trim($label));
    $norm = strtr($norm, ['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','é'=>'e','ê'=>'e',
        'í'=>'i','ó'=>'o','ô'=>'o','õ'=>'o','ú'=>'u','ç'=>'c']);
    $norm = trim((string)preg_replace('/[^a-z0-9]+/', ' ', $norm));
    return in_array($norm, ['configuracoes', 'config do painel',
        'configuracoes do painel', 'configuracoes painel'], true);
}

/**
 * Remove do menu Extras blocos legados com rótulo reservado da central
 * implantados por módulo (grupo "Configurações" + subitens + fecho do
 * grupo, ou item solto duplicado), com backup prévio do menu.php.
 * O item da própria central (slug painel-configuracoes) nunca sai.
 * Chamado ao (re)instalar a central — ou seja, a cada deploy/
 * atualização/reativação de módulo — para base já instalada não ficar
 * com o duplicado nem com grupo quebrado (cabeçalho sem fecho).
 * Retorna ['removed' => [slugs], 'warning' => string].
 */
function removeReservedConfigMenuDuplicates(string $rootReal, string $backupBase): array {
    $menuRel = 'application/views/tema/menu.php';
    $menuReal = realpath($rootReal . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR
        . 'views' . DIRECTORY_SEPARATOR . 'tema' . DIRECTORY_SEPARATOR . 'menu.php');
    if (!$menuReal || !str_starts_with($menuReal, $rootReal . DIRECTORY_SEPARATOR) || !is_file($menuReal)) {
        return ['removed' => [], 'warning' => ''];
    }
    $content = (string)file_get_contents($menuReal);
    if (!preg_match_all('/<!-- MAPOS_EXTRA_ITEM:([a-z0-9-]+):START -->(.*?)<!-- MAPOS_EXTRA_ITEM:\1:END -->\s*/s',
            $content, $blocks, PREG_SET_ORDER)) {
        return ['removed' => [], 'warning' => ''];
    }
    $bases = [];
    foreach ($blocks as $block) {
        $slugBloco = (string)$block[1];
        if ($slugBloco === PAINEL_CONFIG_CENTRAL_SLUG
                || str_starts_with($slugBloco, PAINEL_CONFIG_CENTRAL_SLUG . '--')) {
            continue;
        }
        // Rótulo exibido do bloco (item, cabeçalho de grupo ou legado).
        if (!preg_match('#<span class="(?:v5-rotulo[^"]*|title)">([^<]*)</span>#', (string)$block[2], $lm)) {
            continue;
        }
        $rotulo = html_entity_decode(trim((string)$lm[1]), ENT_QUOTES, 'UTF-8');
        if (extrasMenuReservedConfigLabel($rotulo)) {
            $bases[explode('--', $slugBloco)[0]] = true;
        }
    }
    if ($bases === []) return ['removed' => [], 'warning' => ''];
    if (!is_writable($menuReal)) {
        return ['removed' => [], 'warning' => 'Menu Extras duplicado ("Configurações" de módulo) continua em '
            . $menuRel . ': sem permissão de escrita (ajuste chmod 644/664).'];
    }
    $bkpDest = $backupBase . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'views'
        . DIRECTORY_SEPARATOR . 'tema' . DIRECTORY_SEPARATOR . 'menu.php';
    if (!is_dir(dirname($bkpDest))) @mkdir(dirname($bkpDest), 0750, true);
    @copy($menuReal, $bkpDest);
    $cleaned = $content;
    foreach (array_keys($bases) as $base) {
        // Grupo inteiro do módulo: cabeçalho, subitens e fecho
        // (<slug>, <slug>--<key>, <slug>--grupo-fim) — remover só o
        // cabeçalho deixaria subitem órfão e </details> quebrado.
        $cleaned = (string)preg_replace(
            '/\n?<!-- MAPOS_EXTRA_ITEM:' . preg_quote($base, '/') . '(?:--[a-z0-9-]+)?:START -->.*?<!-- MAPOS_EXTRA_ITEM:'
            . preg_quote($base, '/') . '(?:--[a-z0-9-]+)?:END -->\n?/s', '', $cleaned);
    }
    $isV5 = str_contains($cleaned, 'v5-sidebar') || str_contains($cleaned, 'v5-grupo');
    $cleaned = extrasMenuRebuildShell($cleaned, $isV5, true);
    if ($cleaned === $content || !safeWriteFile($menuReal, $cleaned)) {
        return ['removed' => [], 'warning' => 'Falha ao remover o menu Extras duplicado ("Configurações" de módulo) de ' . $menuRel . '.'];
    }
    if (function_exists('opcache_invalidate')) @opcache_invalidate($menuReal, true);
    return ['removed' => array_keys($bases), 'warning' => ''];
}

/**
 * Registra item principal + adicionais no menu Extras, removendo
 * antes adicionais que saíram do manifesto (atualização não deixa
 * item órfão). Retorna ['ok','file','warning','labels'=>[]].
 */
function registerModuleExtrasMenuItems(string $rootReal, string $slug, string $mainLabel,
                                       string $mainRoute, string $mainIcon, string $backupBase,
                                       array $manifest): array {
    // Rótulo reservado da central: módulo não cria grupo/item
    // "Configurações" no Extras (duplicaria Extras → Config. do
    // Painel). Remove o que uma versão anterior implantou (grupo +
    // subitens + fecho) e avisa; a tela do módulo continua acessível
    // como subitem/aba dentro da central (centralActions).
    $extraMenuDeclarado = is_array($manifest['extraMenu'] ?? null) ? $manifest['extraMenu'] : [];
    if (extrasMenuReservedConfigLabel($mainLabel)
            || extrasMenuReservedConfigLabel((string)($extraMenuDeclarado['label'] ?? ''))) {
        $rem = removeMaposExtrasMenuItemDetailed($rootReal, $slug, $backupBase);
        return ['ok' => $rem['ok'], 'file' => $rem['removed']
                ? 'application/views/tema/menu.php (Menu Extras: grupo duplicado removido)' : '',
            'warning' => 'Módulo declarou grupo/item "Configurações" no menu Extras; não criado'
                . ($rem['removed'] ? ' e o bloco antigo foi removido' : '')
                . ' — configurações têm um único ponto de entrada (Extras → Config. do Painel),'
                . ' com a tela do módulo como subitem/aba dentro dele.'
                . ($rem['warning'] !== '' ? ' ' . $rem['warning'] : ''),
            'labels' => [], 'reservedLabel' => true];
    }
    removeMaposExtrasMenuSubitems($rootReal, $slug, $backupBase);
    $extraMenuMain = is_array($manifest['extraMenu'] ?? null) ? $manifest['extraMenu'] : [];
    $items = moduleMenuAdditionalItems($manifest);
    // Menu consistente (regra do Edgar, 1.6.25m, revisa a 1.6.19m):
    // módulo de UMA tela só = UM item direto no Extras, sem submenu
    // nem subitem de mesmo nome (acabou Compras > Compras); módulo
    // com VÁRIAS telas = submenu (details/summary nativo, fechado,
    // abrindo na tela atual), um subitem por tela, sem duplicado de
    // rota nem de nome (tela principal com o nome do grupo usa
    // extraMenu.principalLabel, ex.: Faturamento > Faturar em Lote).
    // Telas = tela principal (extraMenu.label/route) + items[], sem
    // duplicar rota: quando items[] já traz a rota principal (PDV:
    // Frente de Caixa > Retaguarda + PDV), ela entra uma vez só, na
    // ordem declarada. Item com rótulo reservado ("Configurações")
    // não entra: config de módulo é subitem dentro do item
    // Configurações do Extras. Reaplicar limpa o bloco antigo
    // (grupo/subitens) com backup, então base já instalada migra
    // sozinha no deploy. extraMenu.submenu é aceito e ignorado.
    $telas = [];
    $rotasVistas = [];
    $principalLabel = trim((string)($extraMenuMain['principalLabel'] ?? ''));
    $principal = [
        'key' => 'principal',
        'label' => $principalLabel !== '' ? $principalLabel : $mainLabel,
        'route' => $mainRoute,
        'icon' => $mainIcon, 'permission' => moduleMenuPermissionCode($manifest),
        'openInNewWindow' => !empty($extraMenuMain['openInNewWindow']),
    ];
    // Rota principal já declarada em items[] (PDV): vale a tela
    // declarada (rótulo/permissão dela — "Retaguarda"), não o
    // rótulo do grupo repetido como subitem.
    $rotaPrincipal = trim(strtolower($mainRoute), '/');
    foreach ($items as $itemDeclarado) {
        if (trim(strtolower((string)$itemDeclarado['route']), '/') === $rotaPrincipal) {
            $principal = null;
            break;
        }
    }
    foreach (array_merge($principal ? [$principal] : [], $items) as $tela) {
        $rotaNorm = trim(strtolower((string)$tela['route']), '/');
        if ($rotaNorm === '' || isset($rotasVistas[$rotaNorm])) continue;
        if ($tela['key'] !== 'principal'
                && extrasMenuReservedConfigLabel((string)$tela['label'])) continue;
        $rotasVistas[$rotaNorm] = true;
        $telas[] = $tela;
    }
    // Uma tela só: item direto (sem grupo/subitem). O bloco antigo
    // (grupo + --principal + --grupo-fim) já saiu acima em
    // removeMaposExtrasMenuSubitems e o item principal é regravado
    // aqui — reaplicação migra a base sem duplicado, com backup.
    if (count($telas) === 1) {
        $tela = $telas[0];
        $res = registerMaposExtrasMenuItem($rootReal, $slug, $mainLabel, $tela['route'],
            $tela['icon'] !== '' ? $tela['icon'] : $mainIcon, $backupBase,
            $tela['permission'], !empty($tela['openInNewWindow']),
            ['routes' => [$tela['route']]]);
        $res['labels'] = [$mainLabel];
        return $res;
    }
    if ($telas === []) {
        $rem = removeMaposExtrasMenuItemDetailed($rootReal, $slug, $backupBase);
        return ['ok' => $rem['ok'], 'file' => '', 'warning' => $rem['warning'], 'labels' => []];
    }
    // Subitem nunca repete o nome do grupo: sem principalLabel
    // declarado, a tela principal homônima vira "Principal".
    foreach ($telas as &$telaRef) {
        if (mb_strtolower(trim((string)$telaRef['label'])) === mb_strtolower(trim($mainLabel))) {
            $telaRef['label'] = 'Principal';
        }
    }
    unset($telaRef);
    // Dois subitens com o mesmo nome também não: o repetido ganha o
    // último segmento da rota como qualificador.
    $rotulosVistos = [];
    foreach ($telas as &$telaRef2) {
        $chaveRotulo = mb_strtolower(trim((string)$telaRef2['label']));
        if (isset($rotulosVistos[$chaveRotulo])) {
            $segmento = trim((string)substr(strrchr('/' . trim((string)$telaRef2['route'], '/'), '/'), 1));
            $telaRef2['label'] .= ' — ' . formatModuleDisplayName($segmento);
        }
        $rotulosVistos[mb_strtolower(trim((string)$telaRef2['label']))] = true;
    }
    unset($telaRef2);
    // Grupo só aparece p/ quem tem alguma permissão das telas (ou
    // admin/cSistema); tela sem permissão declarada = grupo p/ todo
    // logado. Cada subitem some pela permissão dele.
    $perms = array_values(array_unique(array_filter(array_column($telas, 'permission'))));
    if (count($perms) < count($telas)) $perms = [];
    $rotas = array_column($telas, 'route');
    $res = registerMaposExtrasMenuItem($rootReal, $slug, $mainLabel, $mainRoute, $mainIcon,
        $backupBase, '', false,
        ['groupHeader' => true, 'permissions' => $perms, 'routes' => $rotas]);
    $labels = [$mainLabel];
    foreach ($telas as $tela) {
        $sub = registerMaposExtrasMenuItem($rootReal, $slug . '--' . $tela['key'],
            $tela['label'], $tela['route'], $tela['icon'], $backupBase, $tela['permission'],
            !empty($tela['openInNewWindow']), ['subitem' => true]);
        if (!empty($sub['ok'])) $labels[] = $tela['label'];
        elseif (($sub['warning'] ?? '') !== '') {
            $res['warning'] = trim(($res['warning'] ?? '') . ' ' . $sub['warning']);
        }
    }
    registerMaposExtrasMenuItem($rootReal, $slug . '--grupo-fim', '', '', $mainIcon,
        $backupBase, '', false, ['groupClose' => true, 'permissions' => $perms]);
    $res['labels'] = array_values(array_unique($labels));
    return $res;
}

/**
 * Reaplica só o item do menu Extras nas bases onde o módulo está ativo,
 * com o nome de exibição atual (personalizado ou original ao restaurar),
 * com backup do menu.php como nos demais patches. Módulo sem item de
 * menu ("extraMenu": false) ou sem rota não é tocado. Retorna avisos.
 */
function reapplyModuleExtrasMenuLabel(LocalDbAdapter $db, array $moduleRow): array {
    $warnings = [];
    $manifest = json_decode((string)($moduleRow['manifest_json'] ?? '{}'), true) ?: [];
    if (moduleDeclaresNoExtrasMenu($manifest)) return $warnings;
    $extraMenu = is_array($manifest['extraMenu'] ?? null) ? $manifest['extraMenu'] : [];
    $route = trim((string)($extraMenu['route'] ?? ($manifest['maposRoute'] ?? '')));
    if ($route === '') return $warnings;
    $slug = preg_replace('/[^a-z0-9-]/', '-', strtolower((string)($moduleRow['slug'] ?? 'modulo')));
    // Personalizado vale no menu; sem personalizado, o label do
    // manifesto — sempre padronizado (sem "_" nem slug cru).
    $label = moduleMenuLabel($moduleRow, $manifest);
    $icon = (string)($extraMenu['icon'] ?? 'package');
    $st = $db->prepare("SELECT i.name AS inst_name, i.mapos_root_path FROM ext_module_deployments d
        JOIN ext_installations i ON i.id = d.installation_id
        WHERE d.module_id = ? AND d.status = 'active'");
    $moduleId = (int)($moduleRow['id'] ?? 0);
    $st->bind_param('i', $moduleId);
    $st->execute();
    $deps = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    foreach ($deps as $dep) {
        $rootReal = resolveEffectiveMaposRoot((string)($dep['mapos_root_path'] ?? ''));
        if (!$rootReal || !is_dir($rootReal)) {
            $warnings[] = $dep['inst_name'] . ': pasta da base não encontrada; menu Extras mantém o nome anterior até reimplantar.';
            continue;
        }
        $backupBase = $rootReal . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'backups'
            . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . $slug . '_rename_' . date('Ymd_His');
        $res = registerModuleExtrasMenuItems($rootReal, $slug, $label, $route, $icon, $backupBase, $manifest);
        if (empty($res['ok']) && ($res['warning'] ?? '') !== '') {
            $warnings[] = $dep['inst_name'] . ': ' . $res['warning'];
        }
    }
    return $warnings;
}

/**
 * Ícone do item Extras: o manifesto declara extraMenu.icon com nome
 * Lucide (padrão da base v5, sprite assets/vendor/lucide) ou legado
 * Boxicons (bx-*), traduzido aqui. Nome fora do sprite da base cai
 * para um ícone seguro — icon() da base lança exceção p/ nome novo.
 */
function extrasMenuLucideIcon(string $icon): string {
    $icon = strtolower(trim($icon));
    $map = [
        'bx-wrench' => 'wrench', 'bx-plug' => 'key-round', 'bx-devices' => 'monitor',
        'bx-book-open' => 'file-text', 'bx-receipt' => 'receipt', 'bx-calendar-check' => 'users',
        'bx-transfer' => 'refresh-cw', 'bx-shopping-bag' => 'shopping-basket',
        'bx-check-shield' => 'shield-check', 'bx-credit-card-front' => 'id-card',
        'bx-credit-card' => 'circle-dollar-sign', 'bx-qr-scan' => 'percent',
        'bx-wallet' => 'banknote', 'bx-store' => 'package', 'bx-cart-alt' => 'shopping-cart',
        'bx-globe' => 'settings', 'bx-cog' => 'settings', 'bx-cube' => 'package',
        'bx-extension' => 'package', 'bx-time' => 'history', 'bx-cloud' => 'refresh-cw',
    ];
    if (isset($map[$icon])) return $map[$icon];
    $icon = preg_replace('/[^a-z0-9-]/', '', $icon) ?: 'package';
    return $icon;
}

/**
 * Seção "Extras" do menu da base (regra do Edgar): título de seção
 * "Extras" (só isso — créditos ficam nos rodapés/central) com os
 * módulos abaixo, sempre visíveis. Sem botão que esconde/mostra
 * (sem <details>/<summary>/onclick). Segue o padrão visual nativo
 * v5 de tema/menu.php: div.v5-grupo + p.v5-rotulo (uppercase via
 * CSS) + ul de itens no mesmo formato dos itens nativos (h-10,
 * ícone Lucide size-5, rótulo truncado). Sem permissão o item não
 * aparece (guarda de cada item) e a seção some se ficar vazia: os
 * itens são capturados em buffer e o título só é emitido se sobrar
 * item visível.
 */
function extrasMenuShell(string $itemsHtml, bool $isV5): string {
    $marker = '<!-- MAPOS_EXTRAS_MENU_ITEMS -->';
    $captura = "<?php ob_start(); ?>\n" . $itemsHtml . $marker . "\n"
        . "<?php \$__pmExtrasItens = (string)ob_get_clean();"
        . " if (trim(strip_tags((string)preg_replace('/<!--.*?-->/s', '', \$__pmExtrasItens))) !== '') { ?>\n";
    if ($isV5) {
        return "<!-- MAPOS_EXTRAS_MENU:START -->\n" . $captura
            . "<div class=\"v5-grupo mt-4.5\">\n"
            . "  <p class=\"v5-rotulo px-2.5 pb-1.5 text-[0.6875rem] leading-[1.8] font-semibold tracking-[0.4px] text-muted uppercase\">Extras</p>\n"
            . "  <ul class=\"flex flex-col gap-0.5\">\n"
            . "<?= \$__pmExtrasItens ?>"
            . "  </ul>\n"
            . "</div>\n"
            . "<?php } ?>\n"
            . "<!-- MAPOS_EXTRAS_MENU:END -->\n";
    }
    // Menu legado (sem tema v5): título como item de seção, itens
    // abaixo sempre visíveis, sem toggle. Sem atributo de estilo inline (a CSP
    // da base bloqueia): classes próprias + <style> com nonce da CSP
    // quando a base o expõe; !important nas propriedades críticas
    // porque o reset da base v6 (:where(.v5-shell) *{margin/padding/
    // border:0!important}) derruba CSS normal (guia item 77).
    $legadoCss = "<style nonce=\"<?= function_exists('segurancaNonceAtual') ? htmlspecialchars(segurancaNonceAtual(), ENT_QUOTES, 'UTF-8') : '' ?>\">"
        . ".pm-extras-titulo{margin:10px 0 0!important;padding:6px 10px 2px!important;font-size:11px!important;font-weight:600!important;letter-spacing:.4px!important;text-transform:uppercase!important;opacity:.65!important;list-style:none!important}"
        . ".pm-extras-grupo-cab{margin:6px 0 2px!important;padding:6px 10px!important;font-size:13px!important;font-weight:700!important;list-style:none!important}"
        . ".pm-extras-item{margin:2px 0!important;padding:0!important;list-style:none!important}"
        . ".pm-extras-subitem{padding-left:22px!important}"
        . ".pm-extras-link{display:flex!important;align-items:center!important;gap:8px!important;padding:6px 10px!important;border-radius:6px!important;font-size:13px!important}"
        . "</style>\n";
    return "<!-- MAPOS_EXTRAS_MENU:START -->\n" . $captura . $legadoCss
        . "<li class=\"pm-extras-titulo\">Extras</li>\n"
        . "<?= \$__pmExtrasItens ?>"
        . "<?php } ?>\n"
        . "<!-- MAPOS_EXTRAS_MENU:END -->\n";
}

/** Blocos de item já implantados dentro de um trecho do menu. */
function extrasMenuItemBlocks(string $trecho): array {
    if (!preg_match_all('/<!-- MAPOS_EXTRA_ITEM:[a-z0-9-]+:START -->.*?<!-- MAPOS_EXTRA_ITEM:[a-z0-9-]+:END -->\s*/s', $trecho, $m)) {
        return [];
    }
    return array_map(static function (string $bloco): string {
        // Item antigo (subitem recolhível) vira item nativo da seção.
        $bloco = str_replace(
            'relative flex min-h-9 items-center gap-3 rounded-md px-2.5 py-1.5 text-sm text-muted transition-colors hover:bg-surface-subtle hover:text-text',
            'relative flex h-10 items-center gap-3 rounded-md px-2.5 text-[0.9375rem] font-medium text-muted transition-colors hover:bg-surface-subtle hover:text-text focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-ring',
            $bloco);
        // Item legado já implantado com atributo de estilo inline (bloqueado pela CSP da
        // base) vira classe pm-extras-* do <style nonce> do shell.
        $bloco = str_replace(
            ['<li style="margin:2px 0;">',
             '<li style="margin:6px 0 2px;padding:6px 10px;font-size:13px;font-weight:700;">',
             'class="tip-bottom"'],
            ['<li class="pm-extras-item">', '<li class="pm-extras-grupo-cab">',
             'class="tip-bottom pm-extras-link"'],
            $bloco);
        $bloco = (string)preg_replace(
            '#(class="tip-bottom pm-extras-link"[^>]*?) style="[^"]*"#', '$1', $bloco);
        // Rótulo já implantado também é padronizado na migração
        // (sem "_" nem slug cru), sem precisar reimplantar o módulo.
        $bloco = (string)preg_replace_callback(
            '#(<span class="(?:v5-rotulo truncate|title)">)([^<]*)(</span>)#',
            static fn(array $mm): string => $mm[1]
                . htmlspecialchars(formatModuleDisplayName(html_entity_decode($mm[2], ENT_QUOTES, 'UTF-8')), ENT_QUOTES, 'UTF-8')
                . $mm[3],
            $bloco);
        return rtrim($bloco) . "\n";
    }, $m[0]);
}

/**
 * Migração idempotente do bloco Extras já implantado: regrava a
 * seção no formato título+itens sempre visíveis preservando os
 * itens (ordem, guardas de permissão, ícones), removendo o bloco
 * antigo recolhível ("EXTRAS · PAINEL MASTER" + <details>). Sem
 * itens e sem $keepEmpty, a seção inteira sai do menu. Quem chama
 * já fez o backup do menu.php antes de gravar.
 */
function extrasMenuRebuildShell(string $content, bool $isV5, bool $keepEmpty): string {
    $pattern = '/<!-- MAPOS_EXTRAS_MENU:START -->.*?<!-- MAPOS_EXTRAS_MENU:END -->\n?/s';
    if (!preg_match($pattern, $content, $m)) return $content;
    $items = extrasMenuItemBlocks($m[0]);
    if ($items === [] && !$keepEmpty) {
        return (string)preg_replace($pattern, '', $content, 1);
    }
    $shell = extrasMenuShell(implode('', $items), $isV5);
    return (string)preg_replace_callback($pattern, static fn(): string => $shell, $content, 1);
}

function registerMaposExtrasMenuItem(string $rootReal, string $slug, string $label, string $route, string $icon, string $backupBase, string $permissionCode = '', bool $openInNewWindow = false, array $options = []): array {
    // openInNewWindow (extraMenu.openInNewWindow / items[].openInNewWindow):
    // tela isolada fora da base abre em nova janela/app (ex.: caixa do
    // PDV), nunca embutida no layout do MapOS.
    $menuRel = 'application/views/tema/menu.php';
    $menuReal = realpath($rootReal . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'tema' . DIRECTORY_SEPARATOR . 'menu.php');
    if (!$menuReal || !str_starts_with($menuReal, $rootReal . DIRECTORY_SEPARATOR) || !is_file($menuReal)) {
        return ['ok' => false, 'file' => '', 'warning' => 'Menu do MapOS não encontrado em ' . $menuRel];
    }
    if (!is_writable($menuReal)) {
        return ['ok' => false, 'file' => '', 'warning' => 'Sem permissão de escrita em ' . $menuRel . ' (ajuste chmod 644/664).'];
    }

    $bkpDest = $backupBase . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'tema' . DIRECTORY_SEPARATOR . 'menu.php';
    if (!is_dir(dirname($bkpDest))) {
        @mkdir(dirname($bkpDest), 0750, true);
    }
    @copy($menuReal, $bkpDest);

    $content = (string)file_get_contents($menuReal);
    $isV5 = str_contains($content, 'v5-sidebar') || str_contains($content, 'v5-grupo');
    $itemsMarker = '<!-- MAPOS_EXTRAS_MENU_ITEMS -->';

    // 1. Seção "Extras": título + módulos abaixo sempre visíveis
    // (sem collapse). Menu já implantado no formato antigo
    // ("EXTRAS · PAINEL MASTER" + <details>) é migrado aqui,
    // preservando os itens; backup já foi copiado acima.
    if (str_contains($content, '<!-- MAPOS_EXTRAS_MENU:START -->')) {
        $content = extrasMenuRebuildShell($content, $isV5, true);
    } elseif (str_contains($content, $itemsMarker)) {
        // Marcador órfão sem seção: recolhe os itens existentes e
        // regrava a seção completa no lugar do marcador.
        $items = extrasMenuItemBlocks($content);
        $content = (string)preg_replace('/<!-- MAPOS_EXTRA_ITEM:[a-z0-9-]+:START -->.*?<!-- MAPOS_EXTRA_ITEM:[a-z0-9-]+:END -->\s*/s', '', $content);
        $content = str_replace($itemsMarker, rtrim(extrasMenuShell(implode('', $items), $isV5)), $content);
    } else {
        $extrasShell = extrasMenuShell('', $isV5);
        if ($isV5) {
            $content = str_contains($content, '</nav>')
                ? (string)preg_replace('/<\/nav>/', $extrasShell . '</nav>', $content, 1)
                : $content . "\n" . $extrasShell;
        } else {
            $lastUl = strrpos($content, '</ul>');
            $content = $lastUl !== false
                ? substr($content, 0, $lastUl) . $extrasShell . substr($content, $lastUl)
                : $content . "\n" . $extrasShell;
        }
    }

    // 2. Insere/atualiza o item do módulo dentro de Extras (idempotente + fail-safe)
    $itemStart = '<!-- MAPOS_EXTRA_ITEM:' . $slug . ':START -->';
    $itemEnd = '<!-- MAPOS_EXTRA_ITEM:' . $slug . ':END -->';
    $cleanPattern = '/' . preg_quote($itemStart, '/') . '.*?' . preg_quote($itemEnd, '/') . '\s*/s';
    $content = (string)preg_replace($cleanPattern, '', $content);

    $route = preg_replace('#^/?(?:index\.php/|indexphp/)#i', '', trim($route));
    // Rota pode trazer query de deep-link (Configurações:
    // painel_configuracoes?modulo=<slug> / ?aba=permissoes): só
    // pares chave=valor seguros, nunca URL absoluta nem fragmento.
    $safeQuery = '';
    if (str_contains((string)$route, '?')) {
        [$route, $queryBruta] = explode('?', (string)$route, 2);
        $pares = [];
        foreach (explode('&', $queryBruta) as $par) {
            if (preg_match('/^[a-zA-Z][a-zA-Z0-9_]*=[a-zA-Z0-9_\-.]+$/', $par)) $pares[] = $par;
        }
        if ($pares) $safeQuery = '?' . implode('&', $pares);
    }
    $safeRoute = ltrim(preg_replace('/[^a-zA-Z0-9_\/-]/', '', (string)$route), '/');
    // Rótulo exibido sempre padronizado (Title Case, sem "_"/slug cru).
    $safeLabel = htmlspecialchars(formatModuleDisplayName($label, $slug), ENT_QUOTES, 'UTF-8');
    $safeIcon = preg_replace('/[^a-zA-Z0-9_-]/', '', $icon) ?: 'bx-cube';
    $lucideIcon = extrasMenuLucideIcon($icon);
    // Ícone só entra se existir no sprite DESTA base (icon() lança
    // exceção para nome desconhecido); senão item sem ícone.
    $spriteFile = $rootReal . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'vendor'
        . DIRECTORY_SEPARATOR . 'lucide' . DIRECTORY_SEPARATOR . 'icones.json';
    $spriteIcons = is_file($spriteFile) ? (json_decode((string)@file_get_contents($spriteFile), true) ?: []) : [];
    if ($spriteIcons !== [] && !in_array($lucideIcon, $spriteIcons, true)) {
        $lucideIcon = in_array('package', $spriteIcons, true) ? 'package' : '';
    }
    $safePermission = preg_match('/^[A-Za-z][A-Za-z0-9_]{1,60}$/', $permissionCode) ? $permissionCode : '';
    // Grupo (submenu): visível p/ quem tem QUALQUER permissão dos subitens.
    $safePermissions = [];
    foreach ((array)($options['permissions'] ?? []) as $perm) {
        if (preg_match('/^[A-Za-z][A-Za-z0-9_]{1,60}$/', (string)$perm)) $safePermissions[] = (string)$perm;
    }
    if ($safePermissions !== []) $safePermission = $safePermissions[0];

    // Guarda do item: módulo desativado some; com código de permissão
    // declarado, quem não tem a permissão (nem é admin: id/grupo 1 ou
    // cSistema) também não vê o item. Falha na checagem = item visível
    // (a rota continua barrada pelo permissions_map; menu não tranca).
    $guardVar = '$__pmMenuOk_' . preg_replace('/[^a-zA-Z0-9_]/', '_', $slug);
    // Item adicional (<slug>--<key>) some junto com o módulo: a guarda
    // de desativação é sempre pelo slug base.
    $slugBase = explode('--', $slug)[0];
    $guardOpen = "<?php " . $guardVar . " = !defined('APPPATH') || !is_file(APPPATH . 'cache/mapos_module_" . $slugBase . ".disabled');";
    if ($safePermission !== '') {
        $guardOpen .= " if (" . $guardVar . ") { try { \$__pmCi = function_exists('get_instance') ? get_instance() : null;"
            . " if (\$__pmCi && isset(\$__pmCi->session)) { \$__pmGrp = (int)\$__pmCi->session->userdata('permissao');"
            . " \$__pmUsr = (int)\$__pmCi->session->userdata('id_admin');"
            . " if (\$__pmUsr !== 1 && \$__pmGrp !== 1) { if (!isset(\$__pmCi->permission)) \$__pmCi->load->library('permission');"
            . " " . $guardVar . " = " . implode(' || ', array_map(
                static fn(string $perm): string => "\$__pmCi->permission->checkPermission(\$__pmGrp, '" . $perm . "')",
                $safePermissions !== [] ? $safePermissions : [$safePermission]))
            . " || \$__pmCi->permission->checkPermission(\$__pmGrp, 'cSistema'); } } } catch (\Throwable \$__pmMenuErr) {} }";
    }
    // Tela atual (padrão nativo da base): o submenu do módulo nasce
    // fechado e abre só quando a rota atual é uma das telas dele;
    // o subitem atual ganha aria-current. Sem JS, sem inline (CSP).
    $atualVar = '$__pmAtual_' . preg_replace('/[^a-zA-Z0-9_]/', '_', $slug);
    $rotasAtuais = [];
    foreach ((array)($options['routes'] ?? (!empty($options['subitem']) ? [$safeRoute] : [])) as $rotaAtual) {
        $rotaAtual = trim(preg_replace('#^/?(?:index\.php/|indexphp/)#i', '',
            preg_replace('/[^a-zA-Z0-9_\/-]/', '', (string)$rotaAtual)), '/');
        if ($rotaAtual !== '') $rotasAtuais[] = preg_quote($rotaAtual, '#');
    }
    $guardOpen .= ' ' . $atualVar . ' = ' . ($rotasAtuais !== []
        ? "(bool)preg_match('#(^|/)(" . implode('|', $rotasAtuais) . ")(/|$)#',"
            . " trim((string)parse_url((string)(\$_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/'))"
            // Deep-link com query (Configurações ?modulo=/?aba=): só o
            // subitem da query atual é o atual, não todos da rota.
            . ($safeQuery !== ''
                ? " && str_contains((string)(\$_SERVER['REQUEST_URI'] ?? ''), '"
                    . substr($safeQuery, 1) . "');"
                : ';')
        : 'false;');
    $guardOpen .= " if (" . $guardVar . ") { ?>";
    $guardClose = "<?php } ?>";
    $urlExpr = "<?= function_exists('site_url') ? site_url('" . $safeRoute . "') : base_url('index.php/" . $safeRoute . "') ?>"
        . ($safeQuery !== '' ? htmlspecialchars($safeQuery, ENT_QUOTES, 'UTF-8') : '');
    $targetAttr = $openInNewWindow ? ' target="_blank" rel="noopener"' : '';

    if (!empty($options['groupClose'])) {
        // Fecha o grupo aberto pelo cabeçalho (mesma guarda dele).
        $itemHtml = $itemStart . "\n" . $guardOpen . "\n"
            . ($isV5 ? "</ul></div></details></li>\n" : '')
            . $guardClose . "\n" . $itemEnd . "\n";
    } elseif (!empty($options['groupHeader'])) {
        // Cabeçalho do submenu no padrão nativo (details/summary):
        // fechado, abre na tela atual do módulo (como os grupos
        // nativos Relatórios/Configurações) — com todos os módulos
        // em submenu, aberto por padrão dobraria o Extras no celular.
        $iconHtml = $lucideIcon !== ''
            ? "<?= function_exists('icon') && function_exists('iconesDisponiveis') && in_array('" . $lucideIcon . "', iconesDisponiveis(), true) ? icon('" . $lucideIcon . "', ['class' => 'size-5']) : '' ?>"
            : '';
        $chevron = "<?= function_exists('icon') && function_exists('iconesDisponiveis') && in_array('chevron-down', iconesDisponiveis(), true) ? icon('chevron-down', ['class' => 'v5-rotulo size-4 transition-transform group-open/grupo:rotate-180']) : '' ?>";
        $itemHtml = $itemStart . "\n" . $guardOpen . "\n" . ($isV5
            ? "<li><details class=\"group/grupo\"<?= " . $atualVar . " ? ' open' : '' ?>><summary class=\"relative flex h-10 items-center gap-3 rounded-md px-2.5 text-[0.9375rem] font-medium text-muted transition-colors hover:bg-surface-subtle hover:text-text focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-ring cursor-pointer list-none [&::-webkit-details-marker]:hidden\" title=\"" . $safeLabel . "\"<?= " . $atualVar . " ? ' data-atual' : '' ?>>" . $iconHtml . "<span class=\"v5-rotulo flex-1 truncate\">" . $safeLabel . "</span>" . $chevron . "</summary><div class=\"v5-subitens\"><ul class=\"mt-0.5 flex flex-col gap-0.5\">\n"
            : "<li class=\"pm-extras-grupo-cab\"><i class=\"bx " . $safeIcon . "\"></i> <span class=\"title\">" . $safeLabel . "</span></li>\n")
            . $guardClose . "\n" . $itemEnd . "\n";
    } elseif ($isV5) {
        $iconHtml = $lucideIcon !== ''
            ? "<?= function_exists('icon') && function_exists('iconesDisponiveis') && in_array('" . $lucideIcon . "', iconesDisponiveis(), true) ? icon('" . $lucideIcon . "', ['class' => 'size-5']) : '' ?>"
            : '';
        $itemHtml = $itemStart . "\n" . $guardOpen . "\n"
            . "<li><a href=\"" . $urlExpr . "\"" . $targetAttr . " class=\"" . (!empty($options['subitem'])
                ? 'relative flex min-h-9 items-center rounded-md py-1.5 pr-2.5 pl-10.5 text-sm text-muted transition-colors hover:bg-surface-subtle hover:text-text focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-ring aria-[current=page]:bg-primary-tint aria-[current=page]:font-semibold aria-[current=page]:text-text'
                : 'relative flex h-10 items-center gap-3 rounded-md px-2.5 text-[0.9375rem] font-medium text-muted transition-colors hover:bg-surface-subtle hover:text-text focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-ring') . "\""
            . "<?= " . $atualVar . " ? ' aria-current=\"page\"' : '' ?>" . ">"
            . (!empty($options['subitem']) ? '' : $iconHtml) . "<span class=\"v5-rotulo truncate\">" . $safeLabel . "</span></a></li>\n"
            . $guardClose . "\n" . $itemEnd . "\n";
    } else {
        // Menu legado (sem v5): cabeçalho do módulo + telas recuadas
        // abaixo dele, sempre visíveis (sem details quebrado).
        $itemHtml = $itemStart . "\n" . $guardOpen . "\n"
            . "<li class=\"pm-extras-item" . (!empty($options['subitem']) ? ' pm-extras-subitem' : '')
            . "\"><a href=\"" . $urlExpr . "\"" . $targetAttr . " class=\"tip-bottom pm-extras-link\" title=\"" . $safeLabel . "\""
            . "<?= " . $atualVar . " ? ' aria-current=\"page\"' : '' ?>"
            . "><i class=\"bx " . $safeIcon . "\"></i><span class=\"title\">" . $safeLabel . "</span></a></li>\n"
            . $guardClose . "\n" . $itemEnd . "\n";
    }

    $content = str_replace($itemsMarker, $itemHtml . $itemsMarker, $content);
    if (safeWriteFile($menuReal, $content)) {
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($menuReal, true);
        }
        return ['ok' => true, 'file' => $menuRel . ' (Menu Extras)', 'warning' => ''];
    }
    return ['ok' => false, 'file' => '', 'warning' => 'Falha ao atualizar ' . $menuRel];
}

/**
 * Módulo declarou explicitamente que NÃO entra no menu Extras da base?
 * Contrato do manifesto: "extraMenu": false (opt-out explícito).
 * Ausência de extraMenu NÃO é opt-out: módulo legado só com maposRoute
 * continua ganhando item (comportamento histórico do deploy) e o
 * manifesto sintético da central de configurações (só codePatches)
 * não pode apagar o próprio item. Objeto extraMenu = item normal.
 */
function moduleDeclaresNoExtrasMenu(array $manifest): bool {
    return array_key_exists('extraMenu', $manifest) && $manifest['extraMenu'] === false;
}

/**
 * Remove o item do módulo do menu Extras, se existir. Com $backupBase,
 * copia menu.php para o backup do deploy antes de gravar (mesmo padrão
 * de registerMaposExtrasMenuItem e dos demais patches).
 * Retorna ['ok' => bool, 'removed' => bool, 'warning' => string]:
 * item ausente (ou menu.php ausente) é ok sem remoção; item presente
 * mas sem permissão/falha de escrita é warning (deploy amarelo).
 */
function removeMaposExtrasMenuItemDetailed(string $rootReal, string $slug, ?string $backupBase = null): array {
    $menuRel = 'application/views/tema/menu.php';
    $menuReal = realpath($rootReal . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'tema' . DIRECTORY_SEPARATOR . 'menu.php');
    if (!$menuReal || !str_starts_with($menuReal, $rootReal . DIRECTORY_SEPARATOR) || !is_file($menuReal)) {
        return ['ok' => true, 'removed' => false, 'warning' => ''];
    }
    $content = (string)file_get_contents($menuReal);
    $itemStart = '<!-- MAPOS_EXTRA_ITEM:' . $slug . ':START -->';
    if (!str_contains($content, $itemStart)
        && !str_contains($content, '<!-- MAPOS_EXTRA_ITEM:' . $slug . '--')) {
        return ['ok' => true, 'removed' => false, 'warning' => ''];
    }
    if (!is_writable($menuReal)) {
        return ['ok' => false, 'removed' => false, 'warning' => 'Item antigo do módulo continua no menu Extras: sem permissão de escrita em ' . $menuRel . ' (ajuste chmod 644/664).'];
    }
    if ($backupBase !== null && $backupBase !== '') {
        $bkpDest = $backupBase . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'tema' . DIRECTORY_SEPARATOR . 'menu.php';
        if (!is_dir(dirname($bkpDest))) {
            @mkdir(dirname($bkpDest), 0750, true);
        }
        @copy($menuReal, $bkpDest);
    }
    // Remove o item principal E os adicionais (<slug>--<key>).
    $cleaned = (string)preg_replace(
        '/\n?<!-- MAPOS_EXTRA_ITEM:' . preg_quote($slug, '/') . '(?:--[a-z0-9-]+)?:START -->.*?<!-- MAPOS_EXTRA_ITEM:'
        . preg_quote($slug, '/') . '(?:--[a-z0-9-]+)?:END -->\n?/s', '', $content);
    // Migra a seção p/ título+itens sempre visíveis; se era o último
    // item, a seção Extras sai inteira do menu (backup já feito).
    $isV5 = str_contains($cleaned, 'v5-sidebar') || str_contains($cleaned, 'v5-grupo');
    $cleaned = extrasMenuRebuildShell($cleaned, $isV5, false);
    if ($cleaned === $content || !safeWriteFile($menuReal, $cleaned)) {
        return ['ok' => false, 'removed' => false, 'warning' => 'Falha ao remover o item antigo do módulo de ' . $menuRel . ' (menu Extras).'];
    }
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($menuReal, true);
    }
    return ['ok' => true, 'removed' => true, 'warning' => ''];
}


/* =====================================================================
 * PERMISSÕES POR MÓDULO (manifesto "permissions")
 * Contrato: docs/PERMISSOES-MODULOS.md. Resumo:
 * - Cada módulo declara [{code,label,description,defaultProfiles,seedFrom?}]
 *   (perfis: admin|caixa|tecnico|vendedor|todos) e usa os códigos no
 *   patch php_config do permissions_map.php, sempre como
 *   ['pmCodigo','cSistema'] (admin da base nunca fica trancado fora).
 * - No deploy, o Painel concede os códigos aos grupos da base que
 *   casam com os perfis padrão (só ADICIONA; nunca remove). Código
 *   novo de ação pode declarar seedFrom: grupo que JÁ tinha esse
 *   código antes do deploy ganha o novo (uso atual não tranca só
 *   porque o grupo é personalizado e não casa com perfil padrão;
 *   grupo novo/sem o código de origem segue só os perfis padrão,
 *   então ação sensível nova continua restrita). Ajuste
 *   fino depois é do admin em Extras → Configurações do Painel
 *   (seção Permissões), que grava na tabela permissoes da base via
 *   Painel (rota permissoes/central).
 * - Item do menu Extras some para quem não tem o código principal
 *   (extraMenu.permission ou o primeiro código declarado).
 * ===================================================================== */

/** Normaliza o campo "permissions" do manifesto. */
function modulePermissionsNormalize(array $manifest): array {
    $raw = is_array($manifest['permissions'] ?? null) ? $manifest['permissions'] : [];
    $out = [];
    $seen = [];
    foreach ($raw as $item) {
        if (!is_array($item)) continue;
        $code = trim((string)($item['code'] ?? ''));
        if (!preg_match('/^pm[A-Z][A-Za-z0-9]{1,60}$/', $code) || isset($seen[$code])) continue;
        $seen[$code] = true;
        $profiles = [];
        foreach ((array)($item['defaultProfiles'] ?? ['admin']) as $profile) {
            $profile = strtolower(trim((string)$profile));
            if (in_array($profile, ['admin', 'caixa', 'tecnico', 'vendedor', 'todos'], true)) {
                $profiles[] = $profile;
            }
        }
        if (!in_array('admin', $profiles, true)) $profiles[] = 'admin';
        $seedFrom = trim((string)($item['seedFrom'] ?? ''));
        if (!preg_match('/^pm[A-Z][A-Za-z0-9]{1,60}$/', $seedFrom) || $seedFrom === $code) {
            $seedFrom = '';
        }
        $out[] = [
            'code' => $code,
            'label' => trim((string)($item['label'] ?? $code)) ?: $code,
            'description' => trim((string)($item['description'] ?? '')),
            'defaultProfiles' => array_values(array_unique($profiles)),
            'seedFrom' => $seedFrom,
        ];
    }
    return $out;
}

/** Código que guarda o item do menu Extras ('' = item p/ todo logado). */
function moduleMenuPermissionCode(array $manifest): string {
    $extraMenu = is_array($manifest['extraMenu'] ?? null) ? $manifest['extraMenu'] : [];
    $code = trim((string)($extraMenu['permission'] ?? ''));
    if (preg_match('/^(?:pm[A-Z][A-Za-z0-9]{1,60}|cSistema)$/', $code)) return $code;
    $permissions = modulePermissionsNormalize($manifest);
    return $permissions[0]['code'] ?? '';
}

/** Grupo ganha o código no deploy? Perfil padrão ou herança (seedFrom)
 * de código que ele JÁ tinha antes do deploy ($permsAntes). */
function modulePermissionSeedMatches(array $permission, array $profiles, array $permsAntes): bool {
    $defaults = (array)($permission['defaultProfiles'] ?? []);
    if (in_array('todos', $defaults, true) || array_intersect($defaults, $profiles) !== []) {
        return true;
    }
    $seedFrom = (string)($permission['seedFrom'] ?? '');
    return $seedFrom !== '' && (string)($permsAntes[$seedFrom] ?? '') === '1';
}

/** Perfis de um grupo da base a partir do nome + permissões nativas. */
function baseGroupProfiles(int $groupId, string $groupName, array $perms): array {
    $has = fn(string $code): bool => !empty($perms[$code]) && (string)$perms[$code] === '1';
    $name = mb_strtolower($groupName);
    $profiles = [];
    if ($groupId === 1 || $has('cSistema') || str_contains($name, 'administrador')) {
        $profiles[] = 'admin';
    }
    if (preg_match('/caixa|pdv|balc[aã]o/', $name) || ($has('vVenda') && $has('aVenda') && !$has('eOs'))) {
        $profiles[] = 'caixa';
    }
    if (preg_match('/t[eé]cnico|bancada/', $name) || ($has('vOs') && $has('eOs') && !$has('aVenda'))) {
        $profiles[] = 'tecnico';
    }
    if (preg_match('/vendedor|vendas/', $name) || ($has('vVenda') && $has('aVenda'))) {
        $profiles[] = 'vendedor';
    }
    return $profiles;
}

/** Grupos da base com permissões decodificadas. [] se inacessível. */
function basePermissionGroups($conn): array {
    $groups = [];
    $res = @$conn->query('SELECT idPermissao, nome, permissoes, situacao FROM permissoes ORDER BY idPermissao');
    if (!$res) return [];
    while ($row = $res->fetch_assoc()) {
        $perms = @unserialize((string)($row['permissoes'] ?? ''), ['allowed_classes' => false]);
        $groups[] = [
            'id' => (int)$row['idPermissao'],
            'nome' => (string)$row['nome'],
            'situacao' => (int)($row['situacao'] ?? 1),
            'permissoes' => is_array($perms) ? $perms : [],
        ];
    }
    $res->free();
    return $groups;
}

/**
 * Concede (só adiciona) os códigos do módulo aos grupos que casam com
 * os perfis padrão. Retorna ['info'=>[], 'warnings'=>[]]. Sem acesso
 * ao banco da base vira aviso: as rotas já aceitam cSistema, então o
 * admin continua entrando e pode conceder na central depois.
 */
function grantModulePermissionsOnBase(string $rootReal, array $manifest): array {
    $permissions = modulePermissionsNormalize($manifest);
    if ($permissions === []) return ['info' => [], 'warnings' => []];
    // baseDbConnection: mysqli ou PDO (Painel sem mysqli também concede).
    $conn = baseDbConnection(['mapos_root_path' => $rootReal]);
    if (!$conn) {
        return ['info' => [], 'warnings' => ['Permissões do módulo não concedidas automaticamente (banco da base inacessível a partir do Painel); admin (cSistema) continua com acesso e pode conceder em Extras → Config. do Painel → Permissões dos módulos.']];
    }
    $info = [];
    $warnings = [];
    try {
        foreach (basePermissionGroups($conn) as $group) {
            if ($group['situacao'] !== 1) continue;
            $profiles = baseGroupProfiles($group['id'], $group['nome'], $group['permissoes']);
            $perms = $group['permissoes'];
            // Foto de ANTES do deploy p/ seedFrom: código concedido
            // agora pelo perfil não vira origem de herança no mesmo
            // deploy (senão vendedor novo ganharia aprovar/excluir).
            $permsAntes = $group['permissoes'];
            $added = [];
            foreach ($permissions as $permission) {
                $matches = modulePermissionSeedMatches($permission, $profiles, $permsAntes);
                if ($matches && (string)($perms[$permission['code']] ?? '') !== '1') {
                    $perms[$permission['code']] = '1';
                    $added[] = $permission['code'];
                }
            }
            if ($added === []) continue;
            $st = $conn->prepare('UPDATE permissoes SET permissoes = ? WHERE idPermissao = ?');
            $serialized = serialize($perms);
            $st->bind_param('si', $serialized, $group['id']);
            if ($st->execute()) {
                $info[] = 'Permissões concedidas ao grupo "' . $group['nome'] . '": ' . implode(', ', $added) . '.';
            } else {
                $warnings[] = 'Falha ao conceder permissões ao grupo "' . $group['nome'] . '" da base.';
            }
            $st->close();
        }
    } catch (Throwable $e) {
        $warnings[] = 'Permissões do módulo: ' . $e->getMessage();
    } finally {
        $conn->close();
    }
    return ['info' => $info, 'warnings' => $warnings];
}

/**
 * Remove só os itens ADICIONAIS (<slug>--<key>) do menu Extras —
 * usado antes de registrar os itens atuais do manifesto, para
 * atualização que retira um item não deixar órfão no menu.
 */
function removeMaposExtrasMenuSubitems(string $rootReal, string $slug, ?string $backupBase = null): bool {
    $menuReal = realpath($rootReal . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'views'
        . DIRECTORY_SEPARATOR . 'tema' . DIRECTORY_SEPARATOR . 'menu.php');
    if (!$menuReal || !str_starts_with($menuReal, $rootReal . DIRECTORY_SEPARATOR) || !is_file($menuReal)) {
        return false;
    }
    $content = (string)file_get_contents($menuReal);
    if (!str_contains($content, '<!-- MAPOS_EXTRA_ITEM:' . $slug . '--')) return false;
    if (!is_writable($menuReal)) return false;
    if ($backupBase !== null && $backupBase !== '') {
        $bkpDest = $backupBase . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'views'
            . DIRECTORY_SEPARATOR . 'tema' . DIRECTORY_SEPARATOR . 'menu.php';
        if (!is_dir(dirname($bkpDest))) @mkdir(dirname($bkpDest), 0750, true);
        @copy($menuReal, $bkpDest);
    }
    $cleaned = (string)preg_replace(
        '/\n?<!-- MAPOS_EXTRA_ITEM:' . preg_quote($slug, '/') . '--[a-z0-9-]+:START -->.*?<!-- MAPOS_EXTRA_ITEM:'
        . preg_quote($slug, '/') . '--[a-z0-9-]+:END -->\n?/s', '', $content);
    if ($cleaned === $content || !safeWriteFile($menuReal, $cleaned)) return false;
    if (function_exists('opcache_invalidate')) @opcache_invalidate($menuReal, true);
    return true;
}

function removeMaposExtrasMenuItem(string $rootReal, string $slug): bool {
    return removeMaposExtrasMenuItemDetailed($rootReal, $slug)['removed'];
}
