<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: configuracoes
 * Configurações centrais de módulos (schema, central na base, permissões, ajuda, controller/view/JS gerados).
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */



/* =====================================================================
 * Central de configurações de módulos (Core)
 *
 * Configurações dos módulos dentro de Extras -> "Configurações do
 * Painel" na base, no padrão das Configurações do sistema do MapOS
 * (título, navegação por módulo/seção, cards de campos com título e
 * ajuda, salvar por seção). O contrato completo está em
 * docs/CONFIGURACOES-MODULOS.md. Resumo:
 *
 * - Cada módulo declara `configSchema` no manifesto
 *   (key/label/type/defaultValue/options/section/help).
 * - Os valores vivem no banco do Painel (ext_module_config_values),
 *   por instalação + módulo, com auditoria
 *   (ext_module_config_audit). Decisão: o Painel é o dono do dado
 *   (regra "dados só pelo Painel"); a base só recebe a tela e, nas
 *   chaves legadas conhecidas, a sincronização para onde o módulo já
 *   lê hoje (app_pdv_config, app_equipamentos_config e
 *   application/cache/pm_relogio_clima.json), para a central ser o
 *   lugar principal sem quebrar as telas atuais.
 * - A tela central é do Core: controller/view embutidos abaixo como
 *   strings e (re)instalados a cada deploy/atualização/reativação de
 *   qualquer módulo, com chave própria (slug core
 *   'painel-configuracoes', sem module/deployment no catálogo).
 * - Remoção/desativação de um módulo NÃO remove a central: ela
 *   permanece enquanto houver módulo na base (e mesmo sem nenhum,
 *   mostra a lista vazia); desinstalar módulo continua revogando só
 *   a chave dele. A central só sai se o Core deixar de implantá-la.
 * ===================================================================== */

const PAINEL_CONFIG_CENTRAL_SLUG = 'painel-configuracoes';

/** Tabelas da central no banco do Painel (SQLite e MySQL). */
function ensureModuleConfigSchema(LocalDbAdapter $db): void {
    if ($db->driver === 'sqlite') {
        $db->query("CREATE TABLE IF NOT EXISTS ext_module_config_values (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            installation_id INTEGER NOT NULL,
            module_slug TEXT NOT NULL,
            config_key TEXT NOT NULL,
            value_json TEXT NULL,
            updated_by TEXT NULL,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(installation_id, module_slug, config_key)
        )");
        $db->query("CREATE TABLE IF NOT EXISTS ext_module_config_audit (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            installation_id INTEGER NOT NULL,
            module_slug TEXT NOT NULL,
            config_key TEXT NOT NULL,
            old_value_json TEXT NULL,
            new_value_json TEXT NULL,
            usuario_id INTEGER NULL,
            usuario_nome TEXT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )");
    } else {
        $db->query("CREATE TABLE IF NOT EXISTS ext_module_config_values (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            installation_id INT NOT NULL,
            module_slug VARCHAR(120) NOT NULL,
            config_key VARCHAR(120) NOT NULL,
            value_json TEXT NULL,
            updated_by VARCHAR(180) NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_module_config_value (installation_id, module_slug, config_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $db->query("CREATE TABLE IF NOT EXISTS ext_module_config_audit (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            installation_id INT NOT NULL,
            module_slug VARCHAR(120) NOT NULL,
            config_key VARCHAR(120) NOT NULL,
            old_value_json TEXT NULL,
            new_value_json TEXT NULL,
            usuario_id INT NULL,
            usuario_nome VARCHAR(180) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_module_config_audit (installation_id, module_slug, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
}

/**
 * Normaliza o configSchema do manifesto. Aceita as grafias do contrato
 * (key/label/type/defaultValue/options/section/help) e aliases
 * defensivos (default/padrao, ajuda/description, options como mapa ou
 * lista de escalares). Campo sem key válida ou com type desconhecido
 * é descartado (nunca quebra a central por manifesto torto).
 */
function moduleConfigSchemaNormalize(array $manifest): array {
    $raw = is_array($manifest['configSchema'] ?? null) ? $manifest['configSchema'] : [];
    $fields = [];
    $seen = [];
    foreach ($raw as $item) {
        if (!is_array($item)) continue;
        $key = trim((string)($item['key'] ?? ''));
        if ($key === '' || !preg_match('/^[A-Za-z][A-Za-z0-9_.-]{0,119}$/', $key) || isset($seen[$key])) continue;
        // Tema não é configuração de módulo (Edgar, 2026-12-10): a tela
        // segue explicitamente a escolha da base (--mapos-*). Campo
        // themeMode declarado por versão antiga some da central e o
        // valor salvo é ignorado (forçado 'auto' em
        // moduleConfigEffective). Exceções: PDV (configurações
        // próprias da tela isolada) mantém o campo; TV não declara
        // themeMode — o que é exibido nela é escolha do usuário.
        if ($key === 'themeMode'
                && trim((string)($manifest['slug'] ?? '')) !== 'mapos-pdv') continue;
        $type = strtolower(trim((string)($item['type'] ?? 'text')));
        // Segredo (chave de API etc.): cifrado ao salvar, mascarado
        // em toda leitura/tela, auditoria sem o valor. 'password' é
        // alias aceito do manifesto.
        if ($type === 'password') $type = 'secret';
        if (!in_array($type, ['text', 'number', 'boolean', 'select', 'textarea', 'secret'], true)) continue;
        $seen[$key] = true;
        $options = [];
        $rawOptions = $item['options'] ?? ($item['opcoes'] ?? []);
        if (is_array($rawOptions)) {
            foreach ($rawOptions as $optKey => $opt) {
                if (is_array($opt)) {
                    if (!array_key_exists('value', $opt)) continue;
                    $options[] = ['value' => $opt['value'], 'label' => (string)($opt['label'] ?? $opt['value'])];
                } elseif (is_scalar($opt)) {
                    // Mapa valor=>rótulo ou lista simples de valores.
                    $options[] = is_string($optKey)
                        ? ['value' => $optKey, 'label' => (string)$opt]
                        : ['value' => $opt, 'label' => (string)$opt];
                }
            }
        }
        $field = [
            'key' => $key,
            'label' => trim((string)($item['label'] ?? $key)) ?: $key,
            'type' => $type,
            'section' => trim((string)($item['section'] ?? ($item['secao'] ?? ''))) ?: 'Geral',
            'help' => trim((string)($item['help'] ?? ($item['ajuda'] ?? ($item['description'] ?? '')))),
            'defaultValue' => $item['defaultValue'] ?? ($item['default'] ?? ($item['padrao'] ?? null)),
            'options' => $options,
            'secret' => $type === 'secret',
        ];
        foreach (['min', 'max', 'step'] as $numKey) {
            if (isset($item[$numKey]) && is_numeric($item[$numKey])) {
                $field[$numKey] = $item[$numKey] + 0;
            }
        }
        // Select com opções dinâmicas da base (ex.: dispositivo/grupo
        // da TV de chamada): optionsFrom no mesmo contrato das ações
        // da central; valuePattern valida o valor combinado ao salvar
        // (a lista viva é resolvida na leitura da central).
        $of = is_array($item['optionsFrom'] ?? null) ? $item['optionsFrom'] : null;
        if ($type === 'select' && $of
                && moduleCentralRotaValida(trim((string)($of['fonte'] ?? ''), '/'))) {
            $field['optionsFrom'] = [
                'fonte' => trim((string)$of['fonte'], '/'),
                'lista' => trim((string)($of['lista'] ?? '')),
                'valueField' => trim((string)($of['valueField'] ?? 'id')),
                'labelTemplate' => trim((string)($of['labelTemplate'] ?? '{nome}')),
            ];
            $pattern = trim((string)($item['valuePattern'] ?? ''));
            if ($pattern !== '' && strlen($pattern) <= 200
                    && @preg_match('/^(?:' . $pattern . ')$/', '') !== false) {
                $field['valuePattern'] = $pattern;
            }
        }
        $fields[] = $field;
    }
    return $fields;
}

/** Rota da base declarada em ação/prévia da central: caminho simples, sem URL. */
function moduleCentralRotaValida(string $rota): bool {
    $rota = trim($rota, '/');
    return $rota !== '' && strlen($rota) <= 160
        && (bool)preg_match('#^[A-Za-z0-9_\-/]+$#', $rota)
        && !str_contains($rota, '..');
}

/** Template "{campo}" com valores escalares do item (bool vira ativo/inativo). */
function moduleCentralTemplate(string $template, array $item): string {
    return (string)preg_replace_callback('/\{([A-Za-z0-9_]+)\}/', function ($m) use ($item) {
        $v = $item[$m[1]] ?? '';
        if (is_bool($v)) return $v ? 'ativo' : 'inativo';
        return is_scalar($v) ? (string)$v : '';
    }, $template);
}

/**
 * Ações da central declaradas no manifesto (`centralActions`): o que
 * não é campo de configuração (baixar instalador, gerar token, criar
 * caixa/terminal) mora na central junto das configurações, sem tela
 * paralela no módulo. Contrato: docs/CONFIGURACOES-MODULOS.md.
 * Cada ação: {id,label,section,description?,route,method GET|POST,
 * params?,fields?,items?,confirm?,primary?,csrfTokenRoute?}.
 * `items` lista registros dinâmicos: {fonte (rota GET da API do
 * módulo), lista (chave da lista), labelTemplate, params {param:campo},
 * emptyLabel?} — um botão/form por item. `fields` é formulário simples
 * {name,label,type text|number|password|select|checkbox,required?,placeholder?,
 * options?,optionsFrom {fonte,lista,valueField,labelTemplate}}.
 * Rota/método inválidos descartam a ação (manifesto torto não quebra
 * a central). A rota é da base e continua protegida pela permissão
 * do módulo no permissions_map; a central só renderiza o atalho/form.
 */
function moduleCentralActionsNormalize(array $manifest): array {
    $raw = is_array($manifest['centralActions'] ?? null) ? $manifest['centralActions'] : [];
    $actions = [];
    $seen = [];
    foreach ($raw as $item) {
        if (!is_array($item)) continue;
        $id = trim((string)($item['id'] ?? ''));
        $label = trim((string)($item['label'] ?? ''));
        $route = trim((string)($item['route'] ?? ''), '/');
        $method = strtoupper(trim((string)($item['method'] ?? 'GET')));
        if ($id === '' || isset($seen[$id]) || $label === ''
            || !moduleCentralRotaValida($route)
            || !in_array($method, ['GET', 'POST'], true)) continue;
        // Senha de operador/credencial é dado ADMINISTRATIVO do
        // módulo (ex.: senha do PDV na Retaguarda/Frente de Caixa),
        // não configuração: ação da central que define/remove senha
        // (campo password ou rota/id de senha) nunca é renderizada
        // na central, mesmo se manifesto antigo ainda a declarar.
        $temCampoSenha = false;
        foreach ((array)($item['fields'] ?? []) as $fSenha) {
            if (is_array($fSenha)
                && strtolower(trim((string)($fSenha['type'] ?? ''))) === 'password') {
                $temCampoSenha = true;
                break;
            }
        }
        if ($temCampoSenha || preg_match('/senha|password/i', $id . ' ' . $route)) {
            continue;
        }
        $seen[$id] = true;
        $params = [];
        foreach ((array)($item['params'] ?? []) as $k => $v) {
            if (is_string($k) && preg_match('/^[A-Za-z][A-Za-z0-9_]{0,60}$/', $k) && is_scalar($v)) {
                $params[$k] = $v;
            }
        }
        $fields = [];
        foreach ((array)($item['fields'] ?? []) as $f) {
            if (!is_array($f)) continue;
            $name = trim((string)($f['name'] ?? ''));
            $type = strtolower(trim((string)($f['type'] ?? 'text')));
            if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,60}$/', $name)
                || !in_array($type, ['text', 'number', 'password', 'select', 'checkbox'], true)) continue;
            $field = [
                'name' => $name,
                'label' => trim((string)($f['label'] ?? $name)) ?: $name,
                'type' => $type,
                'required' => !empty($f['required']),
                'placeholder' => trim((string)($f['placeholder'] ?? '')),
                'checked' => !empty($f['checked']),
                'options' => [],
            ];
            foreach ((array)($f['options'] ?? []) as $opt) {
                if (is_array($opt) && array_key_exists('value', $opt) && is_scalar($opt['value'])) {
                    $field['options'][] = ['value' => $opt['value'],
                        'label' => (string)($opt['label'] ?? $opt['value'])];
                }
            }
            $of = is_array($f['optionsFrom'] ?? null) ? $f['optionsFrom'] : null;
            if ($of && moduleCentralRotaValida(trim((string)($of['fonte'] ?? ''), '/'))) {
                $field['optionsFrom'] = [
                    'fonte' => trim((string)$of['fonte'], '/'),
                    'lista' => trim((string)($of['lista'] ?? '')),
                    'valueField' => trim((string)($of['valueField'] ?? 'id')),
                    'labelTemplate' => trim((string)($of['labelTemplate'] ?? '{nome}')),
                ];
            }
            $fields[] = $field;
        }
        $items = null;
        $rawItems = is_array($item['items'] ?? null) ? $item['items'] : null;
        if ($rawItems && moduleCentralRotaValida(trim((string)($rawItems['fonte'] ?? ''), '/'))) {
            $itemParams = [];
            foreach ((array)($rawItems['params'] ?? []) as $k => $v) {
                if (is_string($k) && preg_match('/^[A-Za-z][A-Za-z0-9_]{0,60}$/', $k)
                    && is_string($v) && preg_match('/^[A-Za-z][A-Za-z0-9_]{0,60}$/', $v)) {
                    $itemParams[$k] = $v;
                }
            }
            $items = [
                'fonte' => trim((string)$rawItems['fonte'], '/'),
                'lista' => trim((string)($rawItems['lista'] ?? '')),
                'labelTemplate' => trim((string)($rawItems['labelTemplate'] ?? '{nome}')),
                'params' => $itemParams,
                'emptyLabel' => trim((string)($rawItems['emptyLabel'] ?? '')),
            ];
        }
        $tokenRoute = trim((string)($item['csrfTokenRoute'] ?? ''), '/');
        $actions[] = [
            'id' => $id,
            'label' => mb_substr($label, 0, 120),
            'section' => trim((string)($item['section'] ?? ($item['secao'] ?? ''))) ?: 'Geral',
            'description' => mb_substr(trim((string)($item['description'] ?? '')), 0, 600),
            'route' => $route,
            'method' => $method,
            'params' => $params,
            'fields' => $fields,
            'items' => $items,
            'confirm' => mb_substr(trim((string)($item['confirm'] ?? '')), 0, 300),
            'primary' => !empty($item['primary']),
            'sectionFirst' => !empty($item['sectionFirst']),
            'csrfTokenRoute' => moduleCentralRotaValida($tokenRoute) ? $tokenRoute : '',
        ];
    }
    return $actions;
}

/**
 * Resolve itens/opções dinâmicos das ações da central chamando a
 * rota-fonte declarada no backend do próprio módulo (despacho
 * interno, ctx do módulo, usuario_admin=1 porque a central é só
 * admin). Fonte que falha vira aviso na ação, nunca derruba a
 * central. Nenhum token/segredo volta: só rótulo + params declarados.
 */
function moduleCentralActionsResolver(LocalDbAdapter $db, array $cfg, array $installation, array $moduleRow): array {
    $manifest = json_decode((string)($moduleRow['manifest_json'] ?? '{}'), true);
    $actions = moduleCentralActionsNormalize(is_array($manifest) ? $manifest : []);
    if (!$actions) return [];
    $ctx = [
        'installation_id' => (int)($installation['id'] ?? 0),
        'module_slug' => (string)($moduleRow['slug'] ?? ''),
    ];
    $cacheFontes = [];
    $buscarLista = function (string $fonte, string $lista) use ($db, $cfg, $ctx, &$cacheFontes): array {
        $chave = $fonte . '|' . $lista;
        if (isset($cacheFontes[$chave])) return $cacheFontes[$chave];
        $res = moduleApiDispatchInterno($db, $cfg, $ctx, $fonte, 'GET', [],
            ['usuario_admin' => 1]);
        if ($res === null || (int)$res[0] >= 400) {
            $msg = is_array($res[1] ?? null) ? (string)($res[1]['message'] ?? '') : '';
            return $cacheFontes[$chave] = ['erro' => $msg !== '' ? $msg
                : 'Fonte de itens indisponível (' . $fonte . ').', 'itens' => []];
        }
        $payload = is_array($res[1] ?? null) ? $res[1] : [];
        $itens = $lista !== '' ? ($payload[$lista] ?? []) : $payload;
        return $cacheFontes[$chave] = ['erro' => '',
            'itens' => is_array($itens) ? array_values(array_filter($itens, 'is_array')) : []];
    };
    foreach ($actions as &$action) {
        $action['itens_resolvidos'] = null;
        $action['aviso'] = '';
        if ($action['items']) {
            $fonte = $buscarLista($action['items']['fonte'], $action['items']['lista']);
            $action['aviso'] = $fonte['erro'];
            $action['itens_resolvidos'] = [];
            foreach ($fonte['itens'] as $row) {
                $params = [];
                foreach ($action['items']['params'] as $param => $campo) {
                    $v = $row[$campo] ?? '';
                    $params[$param] = is_scalar($v) ? $v : '';
                }
                $action['itens_resolvidos'][] = [
                    'rotulo' => moduleCentralTemplate($action['items']['labelTemplate'], $row),
                    'params' => $params,
                ];
            }
        }
        foreach ($action['fields'] as &$field) {
            if (!empty($field['optionsFrom'])) {
                $of = $field['optionsFrom'];
                $fonte = $buscarLista($of['fonte'], $of['lista']);
                if ($fonte['erro'] !== '' && $action['aviso'] === '') {
                    $action['aviso'] = $fonte['erro'];
                }
                foreach ($fonte['itens'] as $row) {
                    $v = $row[$of['valueField']] ?? '';
                    if (!is_scalar($v)) continue;
                    $field['options'][] = ['value' => $v,
                        'label' => moduleCentralTemplate($of['labelTemplate'], $row)];
                }
                unset($field['optionsFrom']);
            }
        }
        unset($field);
    }
    unset($action);
    return $actions;
}

/**
 * Resolve as opções dinâmicas (optionsFrom) dos campos select do
 * configSchema chamando a rota-fonte do backend do próprio módulo
 * (despacho interno, sem chave no navegador). Fonte que falha mantém
 * as opções estáticas e avisa na ajuda do campo — nunca derruba a
 * central. Valor atual fora da lista (dispositivo/grupo inativo ou
 * removido) continua visível como opção, para não trocar sozinho.
 */
function moduleConfigSchemaResolverOpcoes(LocalDbAdapter $db, array $cfg,
        array $installation, array $moduleRow, array $schema, array $values): array {
    $ctx = [
        'installation_id' => (int)($installation['id'] ?? 0),
        'module_slug' => (string)($moduleRow['slug'] ?? ''),
    ];
    $cache = [];
    foreach ($schema as &$field) {
        if (empty($field['optionsFrom'])) continue;
        $of = $field['optionsFrom'];
        $chave = $of['fonte'] . '|' . $of['lista'];
        if (!isset($cache[$chave])) {
            $res = moduleApiDispatchInterno($db, $cfg, $ctx, $of['fonte'], 'GET', [],
                ['usuario_admin' => 1]);
            if ($res === null || (int)$res[0] >= 400) {
                $msg = is_array($res[1] ?? null) ? (string)($res[1]['message'] ?? '') : '';
                $cache[$chave] = ['erro' => $msg !== '' ? $msg
                    : 'Lista indisponível agora (' . $of['fonte'] . ').', 'itens' => []];
            } else {
                $payload = is_array($res[1] ?? null) ? $res[1] : [];
                $itens = $of['lista'] !== '' ? ($payload[$of['lista']] ?? []) : $payload;
                $cache[$chave] = ['erro' => '',
                    'itens' => is_array($itens) ? array_values(array_filter($itens, 'is_array')) : []];
            }
        }
        $fonte = $cache[$chave];
        if ($fonte['erro'] !== '') {
            $field['help'] = trim((string)($field['help'] ?? '')
                . ' Atenção: ' . $fonte['erro']);
        } else {
            $opcoes = [];
            $vistos = [];
            foreach ($fonte['itens'] as $row) {
                $v = $row[$of['valueField']] ?? '';
                if (!is_scalar($v) || isset($vistos[(string)$v])) continue;
                $vistos[(string)$v] = true;
                $opcoes[] = ['value' => $v,
                    'label' => moduleCentralTemplate($of['labelTemplate'], $row)];
            }
            if ($opcoes) $field['options'] = $opcoes;
        }
        $atual = $values[$field['key']] ?? null;
        if (is_scalar($atual) && (string)$atual !== ''
                && !in_array((string)$atual,
                    array_map(fn($o) => (string)($o['value'] ?? ''), $field['options']), true)) {
            $field['options'][] = ['value' => $atual,
                'label' => 'Atual: ' . (string)$atual . ' (inativo ou removido — escolha outro)'];
        }
        unset($field['optionsFrom']);
    }
    unset($field);
    return $schema;
}

/**
 * Prévias ao vivo da central declaradas no manifesto
 * (`centralPreview`: objeto ou lista de {section,label,description?,
 * assetJs,assetCss?,containerId,rootId?,rootClass?,data?}). A central
 * renderiza o contêiner e carrega o asset do módulo (já implantado na
 * base, versionado pela versão do módulo); o JS do módulo lê os
 * campos cfg[...] da seção e desenha a prévia com o MESMO
 * renderizador da tela real (ex.: bobina do comprovante do PDV).
 * `data` vira data-* no contêiner raiz; chave começando com "url-"
 * recebe site_url() do valor (rota da base). Sem JS, a prévia some e
 * os campos continuam salvando normalmente.
 */
function moduleCentralPreviewNormalize(array $manifest): array {
    $raw = $manifest['centralPreview'] ?? null;
    if (is_array($raw) && isset($raw['section'])) $raw = [$raw];
    if (!is_array($raw)) return [];
    $previews = [];
    foreach ($raw as $item) {
        if (!is_array($item)) continue;
        $section = trim((string)($item['section'] ?? ($item['secao'] ?? '')));
        $assetJs = trim((string)($item['assetJs'] ?? ''), '/');
        $containerId = trim((string)($item['containerId'] ?? ''));
        if ($section === '' || !preg_match('#^assets/js/[A-Za-z0-9_\-/]+\.js$#', $assetJs)
            || !preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,80}$/', $containerId)) continue;
        $assetCss = trim((string)($item['assetCss'] ?? ''), '/');
        if ($assetCss !== '' && !preg_match('#^assets/css/[A-Za-z0-9_\-/]+\.css$#', $assetCss)) {
            $assetCss = '';
        }
        $rootId = trim((string)($item['rootId'] ?? ''));
        $data = [];
        foreach ((array)($item['data'] ?? []) as $k => $v) {
            if (is_string($k) && preg_match('/^[a-z][a-z0-9-]{0,60}$/', $k) && is_scalar($v)) {
                $data[$k] = (string)$v;
            }
        }
        $previews[] = [
            'section' => $section,
            'label' => mb_substr(trim((string)($item['label'] ?? 'Prévia ao vivo')) ?: 'Prévia ao vivo', 0, 120),
            'description' => mb_substr(trim((string)($item['description'] ?? '')), 0, 600),
            'assetJs' => $assetJs,
            'assetCss' => $assetCss,
            'containerId' => $containerId,
            'rootId' => preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,80}$/', $rootId) ? $rootId : '',
            'rootClass' => preg_match('/^[A-Za-z0-9_ -]{0,120}$/', trim((string)($item['rootClass'] ?? '')))
                ? trim((string)$item['rootClass']) : '',
            'data' => $data,
        ];
    }
    return $previews;
}

/** Schema declarado por um módulo do catálogo (linha de ext_modules). */
function moduleConfigSchemaForModuleRow(array $moduleRow): array {
    $manifest = json_decode((string)($moduleRow['manifest_json'] ?? '{}'), true);
    $manifest = is_array($manifest) ? $manifest : [];
    // Slug da linha do catálogo é o autoritativo (exceção do PDV no
    // themeMode, ver moduleConfigSchemaNormalize).
    if (!empty($moduleRow['slug'])) $manifest['slug'] = (string)$moduleRow['slug'];
    return moduleConfigSchemaNormalize($manifest);
}

/**
 * Valida/converte um valor contra o campo do schema.
 * Retorna [ok, valorConvertido, mensagemDeErro].
 */
function moduleConfigCoerceValue(array $field, $value): array {
    $label = (string)($field['label'] ?? $field['key'] ?? 'Campo');
    switch ((string)($field['type'] ?? 'text')) {
        case 'boolean':
            if (is_bool($value)) return [true, $value, ''];
            if (is_int($value) && ($value === 0 || $value === 1)) return [true, $value === 1, ''];
            if (is_string($value)) {
                $v = strtolower(trim($value));
                if (in_array($v, ['1', 'true', 'sim', 'on', 'yes'], true)) return [true, true, ''];
                if (in_array($v, ['0', 'false', 'nao', 'não', 'off', 'no', ''], true)) return [true, false, ''];
            }
            return [false, null, $label . ': use ligado/desligado.'];
        case 'number':
            if (is_string($value)) $value = str_replace(',', '.', trim($value));
            if (!is_numeric($value)) return [false, null, $label . ': informe um número.'];
            $num = $value + 0;
            if (isset($field['min']) && $num < $field['min']) {
                return [false, null, $label . ': mínimo ' . $field['min'] . '.'];
            }
            if (isset($field['max']) && $num > $field['max']) {
                return [false, null, $label . ': máximo ' . $field['max'] . '.'];
            }
            return [true, $num, ''];
        case 'select':
            foreach ((array)($field['options'] ?? []) as $opt) {
                if ((string)($opt['value'] ?? '') === (string)$value) {
                    return [true, $opt['value'], ''];
                }
            }
            // Opções dinâmicas (optionsFrom): a lista viva vem da base
            // na leitura; ao salvar vale o formato declarado. O
            // backend que consome valida existência/ativo e cai para
            // o padrão com aviso se o destino sumiu.
            if (!empty($field['optionsFrom']) && is_scalar($value)
                    && !empty($field['valuePattern'])
                    && preg_match('/^(?:' . $field['valuePattern'] . ')$/',
                        trim((string)$value))) {
                return [true, trim((string)$value), ''];
            }
            return [false, null, $label . ': escolha uma das opções da lista.'];
        case 'secret':
        case 'textarea':
        case 'text':
        default:
            if ($value === null) $value = '';
            if (!is_scalar($value)) return [false, null, $label . ': texto inválido.'];
            $text = trim((string)$value);
            $limit = ($field['type'] ?? '') === 'textarea' ? 10000
                : (($field['type'] ?? '') === 'secret' ? 500 : 2000);
            if (mb_strlen($text) > $limit) {
                return [false, null, $label . ': texto muito longo (máx. ' . $limit . ' caracteres).'];
            }
            return [true, $text, ''];
    }
}

/** Valor padrão do campo já convertido (null se o padrão for inválido). */
function moduleConfigDefaultValue(array $field) {
    // Segredo nunca tem padrão do manifesto (chave não mora no código).
    if (($field['type'] ?? '') === 'secret') return '';
    if (($field['defaultValue'] ?? null) === null) {
        return match ((string)($field['type'] ?? 'text')) {
            'boolean' => false,
            'number' => 0,
            default => '',
        };
    }
    [$ok, $value] = moduleConfigCoerceValue($field, $field['defaultValue']);
    return $ok ? $value : $field['defaultValue'];
}

/**
 * Mapa de sincronização legada: slug => [chave da central => destino].
 * destino 'tabela:<nome sem prefixo>:<chave legada>' ou 'arquivo_relogio'.
 * Inclui aliases camelCase já declarados em manifestos atuais
 * (garantiaMesesPadrao/exigirImeiCelular) apontando para a mesma
 * chave legada das grafias snake_case do contrato.
 */
function moduleConfigLegacyMap(): array {
    $pdv = [];
    foreach (['exigir_cliente', 'desconto_max_pct', 'sangria_exige_admin',
              'movimentacao_exige_autenticacao_admin',
              'comprovante_largura_mm', 'comprovante_cabecalho',
              'comprovante_rodape', 'fiado_prazo_dias',
              // Layout do comprovante (PDV v1.6.6).
              'comprovante_empresa_nome', 'comprovante_empresa_documento',
              'comprovante_empresa_endereco', 'comprovante_empresa_telefone',
              'comprovante_empresa_logo_url', 'comprovante_titulo',
              'comprovante_fonte', 'comprovante_vias',
              'comprovante_mostrar_cliente', 'comprovante_mostrar_operador',
              'comprovante_mostrar_caixa', 'comprovante_mostrar_data',
              'comprovante_mostrar_numero', 'comprovante_mostrar_codigo_item',
              'comprovante_mostrar_descontos', 'comprovante_mostrar_pagamentos',
              'comprovante_mostrar_troco', 'comprovante_mostrar_qr',
              'comprovante_mostrar_chave_pix', 'comprovante_chave_pix',
              // Aparência/protetor do PDV + TV Corporativa (tv/*).
              'fundo_tipo', 'fundo_cor', 'fundo_cor2', 'fundo_imagem_url',
              'protetor_ativo', 'protetor_minutos', 'protetor_tipo',
              'protetor_midia_url', 'protetor_relogio',
              'protetor_nome_empresa', 'protetor_nao_com_venda',
              'tv_corporativa_ativa',
              // PDV offline (v1.1.0).
              'offline_ativo', 'cache_atualizacao_minutos',
              'impressora_padrao', 'impressao_silenciosa', 'impressao_automatica',
              'instalador_iniciar_windows', 'instalador_atalho_area_trabalho',
              'instalador_tela_cheia',
              // Cliente padrão (v1.2.0): sem isto, o id salvo na
              // central nunca chegava ao app_pdv_config do backend.
              'consumidor_final_cliente_id',
              // Tecla de chamada do caixa (PDV v1.5.0).
              'chamada_tecla',
              // Caixa automático + malote (1.8.6m).
              'caixa_numero_padrao', 'caixa_nome_padrao',
              'malote_obrigatorio'] as $k) {
        $pdv[$k] = 'tabela:pdv_config:' . $k;
    }
    return [
        'mapos-pdv' => $pdv + ['caixaNomePadrao' => 'tabela:pdv_config:caixa_nome_padrao'],
        'mapos-equipamentos' => [
            'garantia_meses' => 'tabela:equipamentos_config:garantia_meses',
            'garantiaMesesPadrao' => 'tabela:equipamentos_config:garantia_meses',
            'exigir_imei_celular' => 'tabela:equipamentos_config:exigir_imei_celular',
            'exigirImeiCelular' => 'tabela:equipamentos_config:exigir_imei_celular',
        ],
        'mapos-topbar-relogio' => [
            'showSeconds' => 'arquivo_relogio',
            'showDate' => 'arquivo_relogio',
            'showWeather' => 'arquivo_relogio',
            'timezone' => 'arquivo_relogio',
            'weatherRefreshMinutes' => 'arquivo_relogio',
            'syncServerTime' => 'arquivo_relogio',
        ],
    ];
}

/**
 * Valores legados atuais das chaves conhecidas (só as que existem de
 * fato no destino). Na leitura da central eles têm preferência sobre
 * o valor salvo no Painel: é a migração transparente — o que a tela
 * antiga do módulo gravou aparece na central sem ninguém recadastrar,
 * e salvar na central escreve nos dois lugares.
 */
function moduleConfigLegacyValues(LocalDbAdapter $db, array $installation, string $slug): array {
    $map = moduleConfigLegacyMap()[$slug] ?? [];
    if (!$map) return [];
    $values = [];
    try {
        if (in_array('arquivo_relogio', $map, true)) {
            $rootReal = resolveEffectiveMaposRoot(trim((string)($installation['mapos_root_path'] ?? '')));
            $file = $rootReal ? $rootReal . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR
                . 'cache' . DIRECTORY_SEPARATOR . 'pm_relogio_clima.json' : '';
            if ($file !== '' && is_file($file)) {
                $parsed = json_decode((string)@file_get_contents($file), true);
                if (is_array($parsed)) {
                    foreach ($map as $centralKey => $dest) {
                        if ($dest === 'arquivo_relogio' && array_key_exists($centralKey, $parsed)) {
                            $values[$centralKey] = $parsed[$centralKey];
                        }
                    }
                }
            }
        }
        $tables = [];
        foreach ($map as $centralKey => $dest) {
            if (str_starts_with($dest, 'tabela:')) {
                [, $table, $legacyKey] = explode(':', $dest, 3);
                // Aliases (snake_case e camelCase) apontam para a mesma
                // chave legada: todas recebem o valor na leitura.
                $tables[$table][$legacyKey][] = $centralKey;
            }
        }
        if ($tables) {
            $conn = baseDbConnection($installation);
            if ($conn) {
                $p = getMaposTablePrefix($db);
                foreach ($tables as $table => $keys) {
                    if (!pdvTabelaExiste($conn, $p . $table)) continue;
                    $explicitoPdv = null;
                    $formasAtivasPdv = null;
                    $permissoesPdv = null;
                    foreach (pdvDbAll($conn, "SELECT chave, valor FROM `{$p}{$table}`") as $row) {
                        $legacyKey = (string)($row['chave'] ?? '');
                        if ($table === 'pdv_config' && $legacyKey === 'consumidor_final_explicito') {
                            $explicitoPdv = json_decode((string)($row['valor'] ?? ''), true) === true;
                        }
                        // Chaves compostas do PDV (v1.6.40): na central
                        // são campos simples forma_*/permissao_*; no
                        // backend, formas_ativas (lista) e permissoes
                        // (objeto). Leitura deriva os campos simples.
                        if ($table === 'pdv_config' && $legacyKey === 'formas_ativas') {
                            $formasAtivasPdv = json_decode((string)($row['valor'] ?? ''), true);
                        }
                        if ($table === 'pdv_config' && $legacyKey === 'permissoes') {
                            $permissoesPdv = json_decode((string)($row['valor'] ?? ''), true);
                        }
                        if (!isset($keys[$legacyKey])) continue;
                        $decoded = json_decode((string)($row['valor'] ?? ''), true);
                        if ($decoded === null && trim((string)($row['valor'] ?? '')) !== 'null') continue;
                        foreach ($keys[$legacyKey] as $centralKey) {
                            $values[$centralKey] = $decoded;
                        }
                    }
                    // Id do genérico automático não é cliente padrão:
                    // a central só vê o id quando ele é explícito.
                    if ($table === 'pdv_config' && $explicitoPdv !== true) {
                        unset($values['consumidor_final_cliente_id']);
                    }
                    if ($table === 'pdv_config' && is_array($formasAtivasPdv)) {
                        foreach (['dinheiro', 'pix', 'cartao_credito', 'cartao_debito', 'fiado'] as $forma) {
                            $values['forma_' . $forma] = in_array($forma, $formasAtivasPdv, true);
                        }
                    }
                    if ($table === 'pdv_config' && is_array($permissoesPdv)) {
                        foreach (['desconto', 'cancelar', 'fechar'] as $acao) {
                            if (isset($permissoesPdv[$acao])) {
                                $values['permissao_' . $acao] =
                                    $permissoesPdv[$acao] === 'admin' ? 'admin' : 'operador';
                            }
                        }
                    }
                }
                $conn->close();
            }
        }
    } catch (Throwable $e) {
        // Legado ilegível não pode derrubar a central: vale o Painel.
        return $values;
    }
    return $values;
}

/**
 * Escreve as chaves legadas conhecidas onde o módulo já lê hoje.
 * Retorna avisos (lista de strings); vazio = sincronizou tudo.
 */
function moduleConfigSyncLegacy(LocalDbAdapter $db, array $installation, string $slug, array $savedValues): array {
    $map = moduleConfigLegacyMap()[$slug] ?? [];
    $todo = array_intersect_key($savedValues, $map);
    // PDV (v1.6.40): forma_*/permissao_* da central viram as chaves
    // compostas formas_ativas/permissoes do backend (mesma gravação
    // da antiga tela de configuração da Retaguarda).
    $pdvCompostas = [];
    if ($slug === 'mapos-pdv') {
        $formas = ['dinheiro', 'pix', 'cartao_credito', 'cartao_debito', 'fiado'];
        $enviadas = array_filter($formas, fn($f) => array_key_exists('forma_' . $f, $savedValues));
        if ($enviadas) {
            $pdvCompostas['formas_ativas'] = array_values(array_filter($formas,
                fn($f) => !empty($savedValues['forma_' . $f])));
        }
        $perms = [];
        foreach (['desconto', 'cancelar', 'fechar'] as $acao) {
            if (array_key_exists('permissao_' . $acao, $savedValues)) {
                $perms[$acao] = $savedValues['permissao_' . $acao] === 'admin' ? 'admin' : 'operador';
            }
        }
        if ($perms) $pdvCompostas['permissoes'] = $perms;
    }
    if (!$todo && !$pdvCompostas) return [];
    $warnings = [];
    try {
        $relogio = [];
        $tables = [];
        foreach ($todo as $centralKey => $value) {
            $dest = $map[$centralKey];
            if ($dest === 'arquivo_relogio') {
                $relogio[$centralKey] = $value;
            } elseif (str_starts_with($dest, 'tabela:')) {
                [, $table, $legacyKey] = explode(':', $dest, 3);
                $tables[$table][$legacyKey] = $value;
            }
        }
        if ($pdvCompostas) {
            $tables['pdv_config'] = array_merge($tables['pdv_config'] ?? [], $pdvCompostas);
        }
        if ($relogio) {
            $rootReal = resolveEffectiveMaposRoot(trim((string)($installation['mapos_root_path'] ?? '')));
            if (!$rootReal) {
                $warnings[] = 'Relógio: pasta da base não acessível para gravar application/cache/pm_relogio_clima.json.';
            } else {
                $file = $rootReal . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR
                    . 'cache' . DIRECTORY_SEPARATOR . 'pm_relogio_clima.json';
                $current = is_file($file) ? (json_decode((string)@file_get_contents($file), true) ?: []) : [];
                // Preserva chaves que o snippet/controller do Relógio já
                // usa e a central não conhece (defaultCity/Lat/Lon etc.).
                $merged = array_merge(is_array($current) ? $current : [], $relogio);
                if (!is_dir(dirname($file))) @mkdir(dirname($file), 0750, true);
                if (!safeWriteFile($file, json_encode($merged, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))) {
                    $warnings[] = 'Relógio: falha ao gravar application/cache/pm_relogio_clima.json na base.';
                }
            }
        }
        if ($tables) {
            $conn = baseDbConnection($installation);
            if (!$conn) {
                $warnings[] = 'Sem conexão com o banco da base para sincronizar as configurações legadas de ' . $slug . '.';
            } else {
                $p = getMaposTablePrefix($db);
                foreach ($tables as $table => $keys) {
                    // Reusa o ensure/salvar que o próprio módulo usa.
                    if ($table === 'pdv_config') {
                        ensurePdvSchema($conn, $p);
                        foreach ($keys as $legacyKey => $value) {
                            if ($legacyKey === 'permissoes' && is_array($value)) {
                                // Mescla com o objeto atual: salvar uma
                                // permissão não apaga as outras.
                                $atual = pdvLerConfig($conn, $p)['permissoes'] ?? [];
                                $value = array_merge(is_array($atual) ? $atual : [], $value);
                            }
                            pdvSalvarConfigChave($conn, $p, $legacyKey, $value);
                            if ($legacyKey === 'consumidor_final_cliente_id') {
                                // Id vindo da central é cliente padrão
                                // EXPLÍCITO (0 = automático); nome é
                                // resolvido depois pela APIv2.
                                $padraoId = (int)$value;
                                pdvSalvarConfigChave($conn, $p, 'consumidor_final_explicito', $padraoId > 0);
                                pdvSalvarConfigChave($conn, $p, 'consumidor_final_cliente_nome', '');
                                if ($padraoId <= 0) {
                                    pdvSalvarConfigChave($conn, $p, 'consumidor_final_cliente_id', null);
                                }
                            }
                        }
                    } elseif ($table === 'equipamentos_config') {
                        ensureEquipamentosSchema($conn, $p);
                        foreach ($keys as $legacyKey => $value) {
                            equipSalvarConfigChave($conn, $p, $legacyKey, $value);
                        }
                    }
                }
                $conn->close();
            }
        }
    } catch (Throwable $e) {
        $warnings[] = 'Sincronização legada de ' . $slug . ' falhou: ' . $e->getMessage();
    }
    return $warnings;
}

/** Valores salvos no Painel para instalação+módulo: [chave => valor]. */
function moduleConfigStoredValues(LocalDbAdapter $db, int $installationId, string $slug): array {
    ensureModuleConfigSchema($db);
    $st = $db->prepare('SELECT config_key, value_json FROM ext_module_config_values WHERE installation_id = ? AND module_slug = ?');
    $st->bind_param('is', $installationId, $slug);
    $st->execute();
    $values = [];
    foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        $values[(string)$row['config_key']] = json_decode((string)($row['value_json'] ?? 'null'), true);
    }
    $st->close();
    return $values;
}

/**
 * Valores efetivos de um módulo numa instalação:
 * padrão do schema <- salvo no Painel <- legado atual (se existir).
 * Retorna [schemaComValor, valoresPorChave].
 */
function moduleConfigEffective(LocalDbAdapter $db, array $installation, array $moduleRow): array {
    $slug = (string)($moduleRow['slug'] ?? '');
    $schema = moduleConfigSchemaForModuleRow($moduleRow);
    $stored = moduleConfigStoredValues($db, (int)($installation['id'] ?? $installation['installation_id'] ?? 0), $slug);
    $legacy = moduleConfigLegacyValues($db, $installation, $slug);
    $values = [];
    foreach ($schema as &$field) {
        $key = $field['key'];
        // Segredo: leitura devolve só a máscara (configurado ou
        // vazio) — o valor cifrado nunca sai daqui p/ tela/API do
        // módulo. Quem precisa do claro usa moduleConfigSecretValue
        // no servidor do Painel.
        if (($field['type'] ?? '') === 'secret') {
            $gravado = $stored[$key] ?? '';
            $value = is_string($gravado) && $gravado !== ''
                ? moduleConfigSecretMask() : '';
            $field['value'] = $value;
            $values[$key] = $value;
            continue;
        }
        $value = moduleConfigDefaultValue($field);
        foreach ([$stored, $legacy] as $source) {
            if (array_key_exists($key, $source)) {
                [$ok, $coerced] = moduleConfigCoerceValue($field, $source[$key]);
                if ($ok) $value = $coerced;
            }
        }
        $field['value'] = $value;
        $values[$key] = $value;
    }
    unset($field);
    // Tema segue a base, sempre (Edgar, 2026-12-10): valor antigo
    // salvo de themeMode (claro/escuro) é ignorado e a tela recebe
    // 'auto' — variáveis --mapos-* da escolha do MapOS. PDV mantém
    // a configuração própria dele.
    if ($slug !== 'mapos-pdv') $values['themeMode'] = 'auto';
    return [$schema, $values];
}


/** Máscara devolvida no lugar de um segredo configurado. */
function moduleConfigSecretMask(): string { return '••••••••'; }

/**
 * Valor claro de um segredo da central — SÓ no servidor do Painel
 * (ex.: chamar a IA). Guardado cifrado com a app_key (contexto
 * config:<slug>:<chave>); valor fora do formato cifrado ou que não
 * decifra volta vazio (nunca trata texto puro gravado como chave).
 */
function moduleConfigSecretValue(LocalDbAdapter $db, array $cfg,
        int $installationId, string $slug, string $key): string {
    try {
        $stored = moduleConfigStoredValues($db, $installationId, $slug);
        $raw = $stored[$key] ?? '';
        if (!is_string($raw) || !str_starts_with($raw, 'v2.')) return '';
        return decryptTokenCfg($raw, $cfg, 'config:' . $slug . ':' . $key);
    } catch (Throwable $e) {
        return '';
    }
}

/** Linha do módulo no catálogo pelo slug (null se não existir). */
function moduleConfigModuleRow(LocalDbAdapter $db, string $slug): ?array {
    $st = $db->prepare('SELECT * FROM ext_modules WHERE slug = ? LIMIT 1');
    $st->bind_param('s', $slug);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    return $row ?: null;
}

/** Instalação (linha completa) a partir do contexto autenticado. */
function moduleConfigInstallationRow(LocalDbAdapter $db, array $ctx): array {
    $st = $db->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
    $instId = (int)($ctx['installation_id'] ?? 0);
    $st->bind_param('i', $instId);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    return $row ?: ['id' => $instId, 'mapos_root_path' => (string)($ctx['mapos_root_path'] ?? '')];
}

/**
 * Permissões por módulo na central (Extras → Config. do Painel
 * → card Permissões dos módulos, matriz única grupo×permissão). GET lista códigos declarados pelos
 * módulos ativos + grupos da base com o que cada um tem; POST salva
 * a matriz inteira numa chamada ({grupos:[{grupo_id, codigos:[...]}]},
 * tela única grupo×permissão; formato antigo {grupo_id, codigos}
 * continua aceito), só códigos pm* conhecidos, preservando as
 * permissões nativas. Grupo admin (id 1 ou cSistema)
 * nunca perde código: o POST força todos, para não trancar o admin.
 * A gravação é na tabela permissoes da base, feita pelo Painel.
 */
function moduleApiPermissoesCentral(LocalDbAdapter $db, array $installation, string $method, array $body): array {
    $instId = (int)($installation['id'] ?? 0);
    $st = $db->prepare(
        "SELECT m.slug, m.name, m.display_name, m.manifest_json FROM ext_module_deployments d
         JOIN ext_modules m ON m.id = d.module_id
         WHERE d.installation_id = ? AND d.status = 'active' ORDER BY m.name ASC"
    );
    $st->bind_param('i', $instId);
    $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    $codigos = [[
        'code' => 'pmPainelConfiguracoes', 'label' => 'Configurações do Painel (central)',
        'description' => 'Central de configurações e permissões dos módulos. Só admin.',
        'module' => 'Painel Master (Core)', 'slug' => PAINEL_CONFIG_CENTRAL_SLUG,
    ]];
    $codigosVistos = ['pmPainelConfiguracoes' => true];
    foreach ($rows as $row) {
        $manifest = json_decode((string)($row['manifest_json'] ?? '{}'), true) ?: [];
        foreach (modulePermissionsNormalize(is_array($manifest) ? $manifest : []) as $permission) {
            // Mesmo código declarado por dois módulos entra uma vez
            // só na matriz (senão a linha duplicava na tela).
            if (isset($codigosVistos[$permission['code']])) continue;
            $codigosVistos[$permission['code']] = true;
            $permission['module'] = moduleDisplayName($row);
            $permission['slug'] = (string)$row['slug'];
            $codigos[] = $permission;
        }
    }
    $conn = baseDbConnection($installation);
    if (!$conn) {
        return [502, ['code' => 'BASE_DB_UNREACHABLE', 'message' => 'Banco da base inacessível a partir do Painel para ler/gravar os grupos de permissão.']];
    }
    try {
        $grupos = [];
        $res = $conn->query('SELECT idPermissao, nome, permissoes, situacao FROM permissoes ORDER BY idPermissao');
        while ($res && ($row = $res->fetch_assoc())) {
            $perms = @unserialize((string)($row['permissoes'] ?? ''), ['allowed_classes' => false]);
            $perms = is_array($perms) ? $perms : [];
            $tem = [];
            foreach ($codigos as $codigo) {
                if ((string)($perms[$codigo['code']] ?? '') === '1') $tem[] = $codigo['code'];
            }
            $grupos[] = [
                'id' => (int)$row['idPermissao'],
                'nome' => (string)$row['nome'],
                'situacao' => (int)($row['situacao'] ?? 1),
                'admin' => (int)$row['idPermissao'] === 1 || (string)($perms['cSistema'] ?? '') === '1',
                'codigos' => $tem,
                '_perms' => $perms,
            ];
        }
        if ($method === 'GET') {
            foreach ($grupos as &$grupo) unset($grupo['_perms']);
            unset($grupo);
            return [200, ['codigos' => $codigos, 'grupos' => $grupos]];
        }
        if ($method !== 'POST') {
            return [405, ['code' => 'METHOD_NOT_ALLOWED', 'message' => 'Use GET ou POST nesta rota.']];
        }
        $isAdmin = ($body['usuario_admin'] ?? null) === true
            || ($body['usuario_admin'] ?? null) === 1
            || ($body['usuario_admin'] ?? null) === '1';
        if (!$isAdmin) {
            return [403, ['code' => 'FORBIDDEN', 'message' => 'Alterar permissões dos módulos exige administrador da base (usuario_admin).']];
        }
        // Lote da matriz (todos os grupos, um Salvar) ou grupo único
        // (formato antigo). Valida TODOS os grupos antes de gravar
        // qualquer um: grupo desconhecido não salva metade da matriz.
        $pedidosPorGrupo = [];
        if (is_array($body['grupos'] ?? null) && $body['grupos'] !== []) {
            foreach ($body['grupos'] as $itemGrupo) {
                if (!is_array($itemGrupo)) continue;
                $gid = (int)($itemGrupo['grupo_id'] ?? 0);
                if ($gid > 0) {
                    $pedidosPorGrupo[$gid] = is_array($itemGrupo['codigos'] ?? null)
                        ? array_map('strval', $itemGrupo['codigos']) : [];
                }
            }
        } elseif ((int)($body['grupo_id'] ?? 0) > 0) {
            $pedidosPorGrupo[(int)$body['grupo_id']] = is_array($body['codigos'] ?? null)
                ? array_map('strval', $body['codigos']) : [];
        }
        if ($pedidosPorGrupo === []) {
            return [422, ['code' => 'VALIDATION', 'message' => 'Nenhum grupo de permissão enviado para salvar.']];
        }
        $conhecidos = array_column($codigos, 'code');
        $gruposPorId = [];
        foreach ($grupos as $grupo) $gruposPorId[$grupo['id']] = $grupo;
        foreach (array_keys($pedidosPorGrupo) as $gid) {
            if (!isset($gruposPorId[$gid])) {
                return [404, ['code' => 'NOT_FOUND', 'message' => 'Grupo de permissão não encontrado na base (id ' . $gid . '); nada foi salvo.']];
            }
        }
        $salvos = [];
        $avisos = [];
        foreach ($pedidosPorGrupo as $grupoId => $pedidos) {
            $alvo = $gruposPorId[$grupoId];
            $perms = $alvo['_perms'];
            foreach ($conhecidos as $code) {
                if ($alvo['admin'] || in_array($code, $pedidos, true)) {
                    $perms[$code] = '1';
                } else {
                    unset($perms[$code]);
                }
            }
            $stUp = $conn->prepare('UPDATE permissoes SET permissoes = ? WHERE idPermissao = ?');
            $serialized = serialize($perms);
            $stUp->bind_param('si', $serialized, $grupoId);
            $ok = $stUp->execute();
            $stUp->close();
            if (!$ok) {
                return [502, ['code' => 'BASE_DB_ERROR', 'message' => 'Falha ao gravar as permissões do grupo "' . $alvo['nome'] . '" na base.']];
            }
            $tem = array_values(array_filter($conhecidos, fn($c) => (string)($perms[$c] ?? '') === '1'));
            $salvos[] = ['grupo_id' => $grupoId, 'grupo' => $alvo['nome'],
                'admin' => $alvo['admin'], 'codigos' => $tem];
            // Aviso só no salvar de um grupo: na matriz em lote a
            // coluna do admin é travada e o aviso amarelaria todo
            // salvar (verde = sucesso sem avisos).
            if ($alvo['admin'] && count($pedidosPorGrupo) === 1) {
                $avisos[] = 'Grupo administrador mantém todas as permissões dos módulos.';
            }
        }
        $primeiro = $salvos[0];
        return [200, ['grupo_id' => $primeiro['grupo_id'], 'grupo' => $primeiro['grupo'],
                      'admin' => $primeiro['admin'], 'codigos' => $primeiro['codigos'],
                      'grupos' => $salvos,
                      'aviso' => $avisos !== [] ? implode(' ', array_unique($avisos)) : null]];
    } finally {
        $conn->close();
    }
}

/**
 * Rotas config* da API de módulos. Retorna [status, payload] ou null
 * se a rota não for de configuração.
 *   GET  config          valores do módulo autenticado
 *   GET  config/central  (chave core) módulos ativos + schema/valores
 *   POST config/central  (chave core + usuario_admin) salva seção
 */
function moduleApiConfig(LocalDbAdapter $db, array $cfg, array $ctx, string $route, string $method, array $body, array $query): ?array {
    if ($route !== 'config' && $route !== 'config/central' && $route !== 'permissoes/central') return null;
    $slug = (string)($ctx['module_slug'] ?? '');
    $isCentral = $slug === PAINEL_CONFIG_CENTRAL_SLUG;
    $installation = moduleConfigInstallationRow($db, $ctx);

    if ($route === 'config') {
        if ($method !== 'GET') {
            return [405, ['code' => 'METHOD_NOT_ALLOWED', 'message' => 'Use GET nesta rota.']];
        }
        if ($isCentral) {
            return [403, ['code' => 'FORBIDDEN', 'message' => 'A chave da central usa config/central; config é a leitura do próprio módulo.']];
        }
        $moduleRow = moduleConfigModuleRow($db, $slug);
        if (!$moduleRow) {
            return [404, ['code' => 'NOT_FOUND', 'message' => 'Módulo não encontrado no catálogo do Painel.']];
        }
        [$schema, $values] = moduleConfigEffective($db, $installation, $moduleRow);
        return [200, [
            'module' => ['slug' => $slug, 'name' => moduleDisplayName($moduleRow),
                         'version' => (string)($moduleRow['version'] ?? '')],
            'schema' => $schema,
            'values' => $values,
            'config' => $values,
            // Relatórios centralizados: o módulo usa ocultar_no_modulo
            // para esconder menu/abas/botões de relatório da tela dele
            // (só com a opção ligada E Relatórios instalado na base).
            'relatorios' => relatoriosCentralizadosEstado($db, $installation, $slug, $values),
            // Ajuda embutida (botão "?") do manifesto do módulo.
            'ajuda' => moduleAjudaNormalizar($moduleRow),
            // Wiki do módulo (manual completo, 1.8.26m).
            'wiki' => function_exists('wikiModuloPayload')
                ? wikiModuloPayload($moduleRow, function_exists('pm_painel_url_base') ? pm_painel_url_base($cfg) : '') : [],
        ]];
    }

    // config/central e permissoes/central: só a chave core da central.
    if (!$isCentral) {
        return [403, ['code' => 'FORBIDDEN', 'message' => $route . ' exige a chave da central de configurações do Painel.']];
    }
    if ($route === 'permissoes/central') {
        return moduleApiPermissoesCentral($db, $installation, $method, $body);
    }

    if ($method === 'GET') {
        $st = $db->prepare(
            "SELECT m.*, d.installed_version, d.status AS deployment_status,
                    d.connection_status AS deployment_connection
             FROM ext_module_deployments d
             JOIN ext_modules m ON m.id = d.module_id
             WHERE d.installation_id = ? AND d.status = 'active'
             ORDER BY m.name ASC"
        );
        $instId = (int)$installation['id'];
        $st->bind_param('i', $instId);
        $st->execute();
        $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
        $st->close();
        $modules = [];
        // Configurações financeiras fora da central (regra do Edgar,
        // 1.6.19m): com o Faturamento ativo na base, a seção
        // Financeiro sai da central e vive na tela própria
        // Extras -> Financeiro (faturamento/financeiro_config),
        // mesmos valores/auditoria. Sem o Faturamento, a central
        // continua mostrando (ninguém fica sem acesso).
        $financeiroForaCentral = false;
        foreach ($rows as $rowFinCheck) {
            if ((string)($rowFinCheck['slug'] ?? '') === 'mapos-faturamento') {
                $financeiroForaCentral = true;
                break;
            }
        }
        foreach ($rows as $row) {
            [$schema, $values] = moduleConfigEffective($db, $installation, $row);
            if ($financeiroForaCentral) {
                $schema = array_values(array_filter($schema,
                    fn($f) => ($f['section'] ?? '') !== 'Financeiro'));
            }
            $schema = moduleConfigSchemaResolverOpcoes($db, $cfg, $installation, $row, $schema, $values);
            $modules[] = [
                'slug' => (string)$row['slug'],
                'name' => moduleDisplayName($row),
                'version' => (string)($row['installed_version'] ?? $row['version'] ?? ''),
                'catalog_version' => (string)($row['version'] ?? ''),
                'status' => (string)($row['deployment_status'] ?? ''),
                'connection_status' => (string)($row['deployment_connection'] ?? ''),
                'has_config' => $schema !== [],
                'ajuda' => moduleAjudaNormalizar($row),
                // Wiki do módulo nas configurações dele (1.8.26m):
                // seção Wiki no grupo do módulo, na central.
                'wiki' => function_exists('wikiModuloPayload')
                    ? wikiModuloPayload($row, function_exists('pm_painel_url_base') ? pm_painel_url_base($cfg) : '') : [],
                // Ações/prévias declaradas no manifesto (instalador,
                // token, cadastro, bobina): a central renderiza na
                // seção declarada; itens dinâmicos resolvidos aqui.
                'acoes_central' => moduleCentralActionsResolver($db, $cfg, $installation, $row),
                'previa_central' => moduleCentralPreviewNormalize(
                    json_decode((string)($row['manifest_json'] ?? '{}'), true) ?: []),
                'schema' => $schema,
                'values' => $values,
                'mensagem' => $schema === [] ? 'sem configurações' : '',
            ];
        }
        return [200, [
            'installation' => ['id' => $instId, 'name' => (string)($installation['name'] ?? '')],
            'modules' => $modules,
        ]];
    }

    if ($method !== 'POST') {
        return [405, ['code' => 'METHOD_NOT_ALLOWED', 'message' => 'Use GET ou POST nesta rota.']];
    }
    // Permissão também no Painel (a tela já barra não-admin): salvar
    // exige admin da base declarado no corpo, como Pedidos/Bancada.
    $isAdmin = ($body['usuario_admin'] ?? null) === true
        || ($body['usuario_admin'] ?? null) === 1
        || ($body['usuario_admin'] ?? null) === '1';
    if (!$isAdmin) {
        return [403, ['code' => 'FORBIDDEN', 'message' => 'Salvar configurações exige administrador da base (usuario_admin).']];
    }
    $targetSlug = trim((string)($body['module_slug'] ?? ($body['slug'] ?? ($body['modulo'] ?? ''))));
    $section = trim((string)($body['section'] ?? ($body['secao'] ?? '')));
    $input = $body['values'] ?? ($body['valores'] ?? null);
    if ($targetSlug === '' || !is_array($input)) {
        return [422, ['code' => 'VALIDATION', 'message' => 'Informe module_slug e values (objeto chave => valor).']];
    }
    $moduleRow = moduleConfigModuleRow($db, $targetSlug);
    if (!$moduleRow) {
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Módulo "' . $targetSlug . '" não encontrado no catálogo.']];
    }
    // Só salva módulo implantado/ativo nesta instalação.
    $st = $db->prepare(
        "SELECT d.id FROM ext_module_deployments d JOIN ext_modules m ON m.id = d.module_id
         WHERE d.installation_id = ? AND m.slug = ? AND d.status = 'active' LIMIT 1"
    );
    $instId = (int)$installation['id'];
    $st->bind_param('is', $instId, $targetSlug);
    $st->execute();
    $deployed = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$deployed) {
        return [409, ['code' => 'MODULE_NOT_DEPLOYED', 'message' => 'Módulo não está instalado/ativo nesta base.']];
    }

    $schema = moduleConfigSchemaForModuleRow($moduleRow);
    $byKey = [];
    foreach ($schema as $field) $byKey[$field['key']] = $field;
    if ($schema === []) {
        return [422, ['code' => 'VALIDATION', 'message' => 'Este módulo não declara configurações (configSchema vazio).']];
    }
    // Valida tudo antes de gravar qualquer chave (salvar é atômico).
    $errors = [];
    $clean = [];
    foreach ($input as $key => $value) {
        $key = (string)$key;
        if (!isset($byKey[$key])) {
            $errors[$key] = 'Chave não declarada no configSchema do módulo.';
            continue;
        }
        if ($section !== '' && $byKey[$key]['section'] !== $section) {
            $errors[$key] = 'Chave pertence a outra seção (' . $byKey[$key]['section'] . ').';
            continue;
        }
        [$ok, $coerced, $error] = moduleConfigCoerceValue($byKey[$key], $value);
        if (!$ok) {
            $errors[$key] = $error;
            continue;
        }
        // Segredo: campo vazio ou a própria máscara = manter o
        // gravado (a tela nunca recebe o valor p/ reenviar).
        // "REMOVER" apaga. Valor novo é cifrado na gravação.
        if (($byKey[$key]['type'] ?? '') === 'secret'
                && ($coerced === '' || $coerced === moduleConfigSecretMask())) {
            continue;
        }
        $clean[$key] = $coerced;
    }
    // PDV: formas de pagamento ativas são booleanos forma_* na
    // central, mas o backend exige ao menos uma ativa — desligar
    // todas é recusado aqui, sem gravar nada.
    if ($targetSlug === 'mapos-pdv' && !$errors) {
        $formas = ['forma_dinheiro', 'forma_pix', 'forma_cartao_credito',
                   'forma_cartao_debito', 'forma_fiado'];
        $enviadas = array_intersect($formas, array_keys($clean));
        if ($enviadas && !array_filter(array_intersect_key($clean, array_flip($formas)))) {
            $errors['forma_dinheiro'] = 'Ative pelo menos uma forma de pagamento.';
        }
    }
    if ($errors) {
        return [422, ['code' => 'VALIDATION', 'message' => 'Confira os campos destacados.', 'erros' => $errors]];
    }
    if ($clean === []) {
        return [422, ['code' => 'VALIDATION', 'message' => 'Nenhum valor enviado para salvar.']];
    }

    [, $oldValues] = moduleConfigEffective($db, $installation, $moduleRow);
    ensureModuleConfigSchema($db);
    $usuarioId = isset($body['usuario_id']) && is_numeric($body['usuario_id']) ? (int)$body['usuario_id'] : null;
    $usuarioNome = trim((string)($body['usuario_nome'] ?? ''));
    $updatedBy = $usuarioNome !== '' ? $usuarioNome : ($usuarioId ? 'usuario #' . $usuarioId : 'admin da base');
    $changed = [];
    foreach ($clean as $key => $value) {
        $ehSegredo = ($byKey[$key]['type'] ?? '') === 'secret';
        if ($ehSegredo && $value === 'REMOVER') $value = '';
        // Segredo grava cifrado (app_key); auditoria/resposta só
        // registram configurado/removido, nunca valor nem cifrado.
        $gravado = $value;
        if ($ehSegredo && $value !== '') {
            $gravado = encryptTokenCfg((string)$value, $cfg,
                'config:' . $targetSlug . ':' . $key);
            if ($gravado === '') {
                return [500, ['code' => 'INTERNAL', 'message' =>
                    'Não foi possível cifrar o segredo (app_key do Painel). Nada foi salvo nesta chave.']];
            }
        }
        $valueJson = json_encode($gravado, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($db->driver === 'sqlite') {
            $st = $db->prepare(
                'INSERT INTO ext_module_config_values (installation_id, module_slug, config_key, value_json, updated_by, updated_at)
                 VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
                 ON CONFLICT(installation_id, module_slug, config_key)
                 DO UPDATE SET value_json = excluded.value_json, updated_by = excluded.updated_by, updated_at = CURRENT_TIMESTAMP'
            );
        } else {
            $st = $db->prepare(
                'INSERT INTO ext_module_config_values (installation_id, module_slug, config_key, value_json, updated_by)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE value_json = VALUES(value_json), updated_by = VALUES(updated_by)'
            );
        }
        $st->bind_param('issss', $instId, $targetSlug, $key, $valueJson, $updatedBy);
        $st->execute();
        $st->close();
        $old = $oldValues[$key] ?? null;
        $mudou = $ehSegredo ? true : $old !== $value;
        if ($mudou) {
            $changed[] = $key;
            $oldJson = $ehSegredo
                ? json_encode($old === moduleConfigSecretMask() ? '[configurado]' : '[vazio]')
                : json_encode($old, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($ehSegredo) {
                $valueJson = json_encode($value === '' ? '[removido]' : '[configurado]');
            }
            $st = $db->prepare(
                'INSERT INTO ext_module_config_audit
                 (installation_id, module_slug, config_key, old_value_json, new_value_json, usuario_id, usuario_nome)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            // usuario_id pode ser null: bind como string vazia vira 0 no
            // MySQL; por isso o tipo 's' com null preservado no SQLite
            // e convertido abaixo para o MySQL.
            $usuarioIdBind = $usuarioId;
            $st->bind_param('issssis', $instId, $targetSlug, $key, $oldJson, $valueJson, $usuarioIdBind, $usuarioNome);
            $st->execute();
            $st->close();
        }
    }
    // Destino da chamada de cliente é o MESMO campo nas configurações
    // do PDV (Comunicação) e da TV (TV de chamada de cliente): salvar
    // num sincroniza o outro, para nunca divergirem.
    if (array_key_exists('chamada_cliente_destino', $clean)
            && in_array($targetSlug, ['mapos-pdv', 'mapos-tv-corporativa'], true)) {
        $outroSlug = $targetSlug === 'mapos-pdv'
            ? 'mapos-tv-corporativa' : 'mapos-pdv';
        try {
            $valorJson = json_encode($clean['chamada_cliente_destino'],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($db->driver === 'sqlite') {
                $st = $db->prepare(
                    'INSERT INTO ext_module_config_values (installation_id, module_slug, config_key, value_json, updated_by, updated_at)
                     VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
                     ON CONFLICT(installation_id, module_slug, config_key)
                     DO UPDATE SET value_json = excluded.value_json, updated_by = excluded.updated_by, updated_at = CURRENT_TIMESTAMP'
                );
            } else {
                $st = $db->prepare(
                    'INSERT INTO ext_module_config_values (installation_id, module_slug, config_key, value_json, updated_by)
                     VALUES (?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE value_json = VALUES(value_json), updated_by = VALUES(updated_by)'
                );
            }
            $chaveSync = 'chamada_cliente_destino';
            $st->bind_param('issss', $instId, $outroSlug, $chaveSync, $valorJson, $updatedBy);
            $st->execute();
            $st->close();
        } catch (Throwable $e) {
            // Sincronização acessória: tvConfig lê os dois lados.
        }
    }
    // Segredo nunca sincroniza p/ legado/base.
    $cleanSemSegredo = array_filter($clean,
        fn($k) => ($byKey[$k]['type'] ?? '') !== 'secret', ARRAY_FILTER_USE_KEY);
    $warnings = moduleConfigSyncLegacy($db, $installation, $targetSlug, $cleanSemSegredo);
    [$schemaNow, $valuesNow] = moduleConfigEffective($db, $installation, $moduleRow);
    $schemaNow = moduleConfigSchemaResolverOpcoes($db, $cfg, $installation, $moduleRow, $schemaNow, $valuesNow);
    return [200, [
        'module' => ['slug' => $targetSlug, 'name' => moduleDisplayName($moduleRow),
                     'version' => (string)($moduleRow['version'] ?? '')],
        'section' => $section,
        'saved' => array_keys($clean),
        'changed' => $changed,
        'schema' => $schemaNow,
        'values' => $valuesNow,
        'avisos' => $warnings,
    ]];
}


/**
 * Ajuda embutida do módulo (botão "?"): conteúdo vem do manifesto
 * (campo `ajuda`: {objetivo, secoes:[{titulo, itens[]}]}), servido
 * pelo Painel nas rotas config/config-central p/ não desatualizar
 * com a tela. Sem `ajuda`, cai p/ descrição + permissões/relatórios
 * declarados. Permissões/relatórios entram sempre da declaração do
 * manifesto (fonte única), se a ajuda não os trouxer.
 */
function moduleAjudaNormalizar(array $moduleRow): array {
    $manifest = json_decode((string)($moduleRow['manifest_json'] ?? '{}'), true) ?: [];
    $ajuda = is_array($manifest['ajuda'] ?? null) ? $manifest['ajuda'] : [];
    $objetivo = mb_substr(trim((string)($ajuda['objetivo']
        ?? $manifest['description'] ?? $moduleRow['description'] ?? '')), 0, 600);
    $secoes = [];
    foreach ((array)($ajuda['secoes'] ?? []) as $secao) {
        if (!is_array($secao)) continue;
        $titulo = mb_substr(trim((string)($secao['titulo'] ?? '')), 0, 80);
        $itens = [];
        foreach ((array)($secao['itens'] ?? []) as $item) {
            $item = mb_substr(trim((string)$item), 0, 300);
            if ($item !== '') $itens[] = $item;
            if (count($itens) >= 12) break;
        }
        if ($titulo !== '' && $itens) $secoes[] = ['titulo' => $titulo, 'itens' => $itens];
        if (count($secoes) >= 8) break;
    }
    $titulos = array_map(fn($x) => mb_strtolower($x['titulo']), $secoes);
    $permissoes = [];
    foreach ((array)($manifest['permissions'] ?? []) as $perm) {
        if (!is_array($perm)) continue;
        $rotulo = trim((string)($perm['label'] ?? $perm['code'] ?? ''));
        if ($rotulo === '') continue;
        $desc = trim((string)($perm['description'] ?? ''));
        $permissoes[] = $rotulo . ($desc !== '' ? ' — ' . $desc : '');
    }
    if ($permissoes && !in_array('permissões', $titulos, true)) {
        $secoes[] = ['titulo' => 'Permissões', 'itens' => array_slice($permissoes, 0, 12)];
    }
    $relatorios = [];
    foreach ((array)($manifest['reports'] ?? []) as $rel) {
        if (!is_array($rel)) continue;
        $titulo = trim((string)($rel['titulo'] ?? ''));
        if ($titulo === '') continue;
        $desc = trim((string)($rel['descricao'] ?? ''));
        $relatorios[] = $titulo . ($desc !== '' ? ' — ' . $desc : '');
    }
    if ($relatorios && !in_array('relatórios', $titulos, true)) {
        $secoes[] = ['titulo' => 'Relatórios', 'itens' => array_slice($relatorios, 0, 12)];
    }
    return ['titulo' => moduleDisplayName($moduleRow),
        'objetivo' => $objetivo, 'secoes' => $secoes];
}

/** CSS comum do botão "?" de ajuda (instalado na base pelo Core).
 * Borda na cor primária do tema da base (cor dos botões) e reforço
 * !important só nas propriedades críticas: o reset da base v6
 * (assets/dist/layout.css: :where(.v5-shell) *{margin/padding/
 * border:0!important} e controles width:auto/background
 * transparente/border-radius:0/appearance:none !important)
 * derruba CSS normal — sem reforço o botão/modal perdem forma
 * (guia item 77). Fonte única: este CSS é instalado como
 * assets/css/pm_ajuda.css E embutido com nonce na central de
 * configurações (reserva idêntica, sem cópia divergente). */
function painelAjudaCssSource(): string {
    return <<<'PM_AJUDA_CSS'
/* Painel Master — ajuda embutida dos módulos (botão "?"), tema da base.
   Bordas na cor primária do tema (cor dos botões); !important só no
   crítico p/ vencer o reset agressivo da base v6 (guia item 77). */
.pm-ajuda-btn{display:inline-flex!important;align-items:center!important;justify-content:center!important;width:26px!important;height:26px!important;flex:0 0 auto!important;padding:0!important;margin:0!important;border-radius:999px!important;border:1px solid var(--mapos-border,#e5e7eb)!important;background:var(--mapos-surface-subtle,#f4f4f5)!important;color:var(--mapos-text,#18181b)!important;font:inherit;font-size:15px!important;font-weight:800!important;line-height:1!important;cursor:pointer!important;vertical-align:middle;appearance:none!important}
.pm-ajuda-btn:hover{filter:brightness(1.06)}
.pm-ajuda-btn:focus-visible{outline:3px solid var(--mapos-ring,#3b82f6);outline-offset:2px}
.pm-ajuda-overlay{position:fixed!important;inset:0!important;z-index:4000;display:flex!important;align-items:center!important;justify-content:center!important;padding:12px!important;margin:0!important;background:rgba(10,10,20,.55)!important}
.pm-ajuda-overlay[hidden]{display:none!important}
.pm-ajuda-modal{width:min(640px,96vw)!important;max-height:92dvh;display:flex!important;flex-direction:column!important;margin:0!important;padding:0!important;border-radius:16px!important;border:1px solid var(--mapos-border,#e5e7eb)!important;background:var(--mapos-surface,#fff)!important;color:var(--mapos-text,#18181b)!important;box-shadow:0 24px 60px rgba(0,0,0,.35);overflow:hidden;font-family:inherit}
.pm-ajuda-cab{display:flex!important;align-items:flex-start!important;gap:10px!important;padding:14px 16px 8px!important;margin:0!important}
.pm-ajuda-cab h2{margin:0!important;padding:0!important;font-size:19px!important;font-weight:700!important;line-height:1.25!important;flex:1 1 auto;min-width:0;overflow-wrap:anywhere}
.pm-ajuda-fechar{flex:0 0 auto!important;width:32px!important;height:32px!important;padding:0!important;margin:0!important;border-radius:999px!important;border:1px solid var(--mapos-border,#e5e7eb)!important;background:transparent!important;color:inherit!important;font-size:16px!important;cursor:pointer!important;appearance:none!important}
.pm-ajuda-objetivo{margin:0!important;padding:0 16px 10px!important;font-size:14px!important;line-height:1.5!important;color:var(--mapos-muted,#52525b)!important}
.pm-ajuda-objetivo[hidden]{display:none!important}
.pm-ajuda-abas{display:flex!important;gap:6px!important;flex-wrap:wrap!important;padding:0 16px 10px!important;margin:0!important}
.pm-ajuda-abas[hidden]{display:none!important}
.pm-ajuda-aba{flex:0 1 auto!important;padding:6px 12px!important;margin:0!important;border-radius:999px!important;border:1px solid var(--mapos-border,#e5e7eb)!important;background:transparent!important;color:inherit!important;font:inherit;font-size:13px!important;font-weight:700!important;cursor:pointer!important;overflow-wrap:anywhere;appearance:none!important}
.pm-ajuda-aba[aria-selected="true"]{background:var(--mapos-primary,#F37338)!important;border-color:var(--mapos-primary,#F37338)!important;color:var(--mapos-on-primary,#fff)!important}
.pm-ajuda-corpo{padding:2px 16px 16px!important;margin:0!important;overflow-y:auto;min-height:0}
.pm-ajuda-corpo ul{margin:0!important;padding:0 0 0 18px!important;list-style:disc!important}
.pm-ajuda-rodape{padding:0 16px 16px!important;margin:0!important}.pm-ajuda-rodape[hidden]{display:none!important}.pm-ajuda-tutorial{padding:9px 16px!important;margin:0!important;border-radius:999px!important;border:1px solid var(--mapos-primary,#F37338)!important;background:var(--mapos-primary,#F37338)!important;color:var(--mapos-on-primary,#fff)!important;font:inherit;font-size:14px!important;font-weight:700!important;cursor:pointer!important;appearance:none!important}
.pm-ajuda-corpo li{margin:0 0 7px!important;padding:0!important;font-size:14px!important;line-height:1.45!important;overflow-wrap:anywhere}
@media (max-width:640px){.pm-ajuda-modal{width:100%!important;max-height:96dvh}.pm-ajuda-cab h2{font-size:17px!important}}
PM_AJUDA_CSS;
}

/** JS comum do botão "?" (modal com abas; sem rolar a página). */
function painelAjudaJsSource(): string {
    return <<<'PM_AJUDA_JS'
/* Painel Master — ajuda embutida dos módulos (botão "?").
   Conteúdo: JSON em data-pm-ajuda-json (manifesto, via Painel).
   Modal compacto com abas por seção, Esc/backdrop fecha e o foco
   volta ao botão. Não rola a página nem trava a tela. */
(function () {
  'use strict';
  if (window.__pmAjuda) return;
  window.__pmAjuda = true;
  var overlay = null, ultimoBotao = null;
  function fechar() {
    if (!overlay) return;
    overlay.hidden = true;
    document.removeEventListener('keydown', aoTeclar, true);
    if (ultimoBotao && ultimoBotao.focus) ultimoBotao.focus();
  }
  function aoTeclar(ev) {
    if (ev.key === 'Escape') { ev.preventDefault(); ev.stopPropagation(); fechar(); }
  }
  function montar() {
    overlay = document.createElement('div');
    overlay.className = 'pm-ajuda-overlay';
    overlay.hidden = true;
    overlay.innerHTML = '<div class="pm-ajuda-modal" role="dialog" aria-modal="true" aria-labelledby="pm-ajuda-titulo">' +
      '<div class="pm-ajuda-cab"><h2 id="pm-ajuda-titulo"></h2>' +
      '<button type="button" class="pm-ajuda-fechar" aria-label="Fechar ajuda">✕</button></div>' +
      '<p class="pm-ajuda-objetivo"></p><div class="pm-ajuda-abas" role="tablist"></div>' +
      '<div class="pm-ajuda-corpo"></div>' +
      '<div class="pm-ajuda-rodape" hidden><button type="button" class="pm-ajuda-tutorial">Ver tutorial desta tela</button></div></div>';
    document.body.appendChild(overlay);
    overlay.addEventListener('click', function (ev) {
      if (ev.target === overlay || ev.target.closest('.pm-ajuda-fechar')) fechar();
      if (ev.target.closest('.pm-ajuda-tutorial')) {
        var tourId = overlay.getAttribute('data-pm-tutorial-tour') || '';
        fechar();
        if (tourId && window.PmTutorial) window.PmTutorial.iniciar(tourId);
      }
    });
  }
  function abrir(dados, botao) {
    if (!overlay) montar();
    ultimoBotao = botao;
    overlay.querySelector('#pm-ajuda-titulo').textContent =
      'Ajuda — ' + (dados.titulo || 'Módulo');
    var objetivo = overlay.querySelector('.pm-ajuda-objetivo');
    objetivo.textContent = dados.objetivo || '';
    objetivo.hidden = !dados.objetivo;
    var abas = overlay.querySelector('.pm-ajuda-abas');
    var corpo = overlay.querySelector('.pm-ajuda-corpo');
    abas.innerHTML = ''; corpo.innerHTML = '';
    var secoes = Array.isArray(dados.secoes) ? dados.secoes : [];
    if (!secoes.length) {
      corpo.textContent = 'Sem ajuda detalhada para este módulo ainda.';
    }
    secoes.forEach(function (secao, i) {
      var aba = document.createElement('button');
      aba.type = 'button'; aba.className = 'pm-ajuda-aba';
      aba.setAttribute('role', 'tab');
      aba.setAttribute('aria-selected', i === 0 ? 'true' : 'false');
      aba.textContent = secao.titulo || 'Ajuda';
      aba.addEventListener('click', function () {
        abas.querySelectorAll('.pm-ajuda-aba').forEach(function (a) {
          a.setAttribute('aria-selected', a === aba ? 'true' : 'false');
        });
        mostrar(secao);
      });
      abas.appendChild(aba);
    });
    function mostrar(secao) {
      corpo.innerHTML = '';
      var ul = document.createElement('ul');
      (secao.itens || []).forEach(function (item) {
        var li = document.createElement('li');
        li.textContent = String(item);
        ul.appendChild(li);
      });
      corpo.appendChild(ul);
    }
    if (secoes.length) mostrar(secoes[0]);
    abas.hidden = secoes.length < 2;
    var raizTour = document.querySelector('[data-pm-tutorial-tela]');
    var tourId = (botao && botao.getAttribute('data-pm-tutorial')) ||
      (raizTour ? raizTour.getAttribute('data-pm-tutorial-tela') : '');
    overlay.setAttribute('data-pm-tutorial-tour', tourId || '');
    overlay.querySelector('.pm-ajuda-rodape').hidden = !(tourId && window.PmTutorial);
    overlay.hidden = false;
    document.addEventListener('keydown', aoTeclar, true);
    var fecharBtn = overlay.querySelector('.pm-ajuda-fechar');
    if (fecharBtn) fecharBtn.focus();
  }
  document.addEventListener('click', function (ev) {
    var botao = ev.target.closest('[data-pm-ajuda]');
    if (!botao) return;
    var dados = {};
    try { dados = JSON.parse(botao.getAttribute('data-pm-ajuda-json') || '{}'); }
    catch (e) { dados = {}; }
    abrir(dados, botao);
  });
})();
PM_AJUDA_JS;
}

/** Controller da central embutido no Core (instalado na base). */
function painelConfigCentralControllerSource(): string {
    return <<<'PM_CENTRAL_CTRL'
<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Controller: Painel_configuracoes — Central de configurações dos
 * módulos do Painel Master (Core, MIT).
 * Menu: Extras -> Config. do Painel (/index.php/painel_configuracoes)
 * (rótulo curto no menu; o título da tela mantém o nome completo)
 *
 * SOMENTE APRESENTAÇÃO: schema e valores vêm do Painel Master
 * (api/modulos.php?route=config/central) com a chave própria da
 * central gravada pelo Painel no deploy
 * (application/cache/pm_painel-configuracoes_painel.json). Nenhum dado
 * é lido/gravado direto na base. Tela só para admin da base
 * (id 1 ou grupo de permissão 1, mesmo critério de Pedidos/Bancada);
 * o Painel também exige usuario_admin ao salvar.
 */
class Painel_configuracoes extends MY_Controller
{
    public $data = [];
    private $painelCfg = null;
    private $painelVersao = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->helper(['url', 'form']);
        $this->data['menuExtras'] = 'painel_configuracoes';
        $file = APPPATH . 'cache/pm_painel-configuracoes_painel.json';
        if (is_file($file)) {
            $this->painelCfg = json_decode((string)file_get_contents($file), true) ?: null;
        }
    }

    private function usuarioAtual(): array
    {
        $id = (int)$this->session->userdata('id_admin');
        $permissao = (int)$this->session->userdata('permissao');
        return [
            'usuario_id' => $id,
            'usuario_nome' => (string)$this->session->userdata('nome_admin'),
            // Admin da base: super admin (id 1) ou grupo de permissão 1.
            'usuario_admin' => $id === 1 || $permissao === 1,
        ];
    }

    /** Chama a API de módulos pelo helper único do Core (assinatura HMAC). */
    private function painel(string $route, string $method = 'GET', ?array $body = null): array
    {
        $helper = APPPATH . 'helpers/pm_painel_helper.php';
        if (!is_file($helper)) {
            return ['ok' => false, 'error' => 'Helper do Painel não implantado nesta base. Reimplante um módulo pelo Painel Master.'];
        }
        require_once $helper;
        $usuario = $this->usuarioAtual();
        $r = pm_painel_chamar($this->painelCfg, $route, $method, $body, [], $usuario, [
            'slug' => 'painel-configuracoes', 'timeout' => 30,
            'detalhe_admin' => !empty($usuario['usuario_admin']),
            'mensagem_sem_config' => 'Central sem configuração do Painel. Reimplante um módulo pelo Painel Master e confira a URL pública do Painel.',
        ]);
        if (!empty($r['apiVersion'])) $this->painelVersao = (string)$r['apiVersion'];
        return $r;
    }

    private function renderPage()
    {
        $this->data['view'] = 'painel_configuracoes/index';
        $this->data['pmInfo'] = [
            'painel_versao' => $this->painelVersao,
            'modulo_versao' => 'central',
            'conectado' => $this->painelVersao !== null,
        ];
        if (method_exists($this, 'layout')) {
            return $this->layout();
        }
        $this->load->view('painel_configuracoes/index', $this->data);
    }

    public function index()
    {
        $usuario = $this->usuarioAtual();
        $this->data['usuario'] = $usuario;
        $this->data['restrito'] = empty($usuario['usuario_admin']);
        $this->data['erroPainel'] = null;
        $this->data['modulos'] = [];
        $this->data['selecionado'] = null;
        $flash = $this->session->flashdata('pm_cfg_msg');
        $this->data['flash'] = is_array($flash) ? $flash : null;

        if ($this->data['restrito']) {
            // Mesmo restrito, o ping confirma a conexão p/ o rodapé.
            $this->painel('ping');
            return $this->renderPage();
        }

        $res = $this->painel('config/central');
        if (!$res['ok']) {
            $this->data['erroPainel'] = $res['error'];
            return $this->renderPage();
        }
        $modulos = is_array($res['data']['modules'] ?? null) ? $res['data']['modules'] : [];
        $this->data['modulos'] = $modulos;
        $slugPedido = trim((string)$this->input->get('modulo'));
        $selecionado = null;
        foreach ($modulos as $modulo) {
            if ($slugPedido !== '' && ($modulo['slug'] ?? '') === $slugPedido) {
                $selecionado = $modulo;
                break;
            }
        }
        if ($selecionado === null) {
            foreach ($modulos as $modulo) {
                if (!empty($modulo['has_config'])) {
                    $selecionado = $modulo;
                    break;
                }
            }
            $selecionado = $selecionado ?? ($modulos[0] ?? null);
        }
        $this->data['selecionado'] = $selecionado;
        // Tela única agrupada por módulo: o pedido (?modulo=/?aba=)
        // só diz qual grupo abre (e p/ onde rolar); tudo é listado.
        $this->data['moduloPedido'] = $selecionado !== null && $slugPedido !== ''
            && ($selecionado['slug'] ?? '') === $slugPedido ? $slugPedido : '';
        $this->data['abaSelecionada'] = trim((string)$this->input->get('aba'));
        // Permissões dos módulos por grupo da base (seção da central).
        $permRes = $this->painel('permissoes/central');
        $this->data['permissoes'] = $permRes['ok'] ? $permRes['data'] : null;
        $this->data['permissoesErro'] = $permRes['ok'] ? null : $permRes['error'];
        return $this->renderPage();
    }

    /** Ajax de verdade? (JS da central; envio comum segue redirect) */
    private function ehAjax(): bool
    {
        return strtolower((string)$this->input->server('HTTP_X_REQUESTED_WITH')) === 'xmlhttprequest'
            || str_contains((string)$this->input->server('HTTP_ACCEPT'), 'application/json');
    }

    /**
     * Resposta de salvar: ajax recebe JSON (ok/tipo/mensagem +
     * csrf_hash renovado — o token da base regenera a cada POST);
     * envio comum (sem JS) mantém flash + redirect. Nunca HTML cru
     * de erro para o JS: o 403 de CSRF é tratado no JS com
     * renovação de token + retentativa (guia itens 58/60).
     */
    private function responderSalvar(string $destino, string $tipo, string $texto)
    {
        if ($this->ehAjax()) {
            return $this->output
                ->set_status_header($tipo === 'erro' ? 422 : 200)
                ->set_content_type('application/json')
                ->set_output(json_encode([
                    'ok' => $tipo !== 'erro',
                    'tipo' => $tipo,
                    'mensagem' => $texto,
                    'redirect' => $destino,
                    'csrf_hash' => $this->security->get_csrf_hash(),
                ], JSON_UNESCAPED_UNICODE));
        }
        $this->session->set_flashdata('pm_cfg_msg', ['tipo' => $tipo, 'texto' => $texto]);
        redirect($destino);
        return null;
    }

    /** Token CSRF atual p/ o JS renovar antes de repetir um POST. */
    public function ajax_estado()
    {
        $usuario = $this->usuarioAtual();
        $ok = !empty($usuario['usuario_admin']);
        return $this->output
            ->set_status_header($ok ? 200 : 403)
            ->set_content_type('application/json')
            ->set_output(json_encode([
                'ok' => $ok,
                'mensagem' => $ok ? '' : 'Acesso restrito: só administrador da base usa a central.',
                'csrf_name' => $this->security->get_csrf_token_name(),
                'csrf_hash' => $this->security->get_csrf_hash(),
            ], JSON_UNESCAPED_UNICODE));
    }

    public function salvar_permissoes()
    {
        $usuario = $this->usuarioAtual();
        $destino = site_url('painel_configuracoes') . '?aba=permissoes';
        if (empty($usuario['usuario_admin'])) {
            return $this->responderSalvar($destino, 'erro',
                'Acesso restrito: só administrador da base altera permissões dos módulos.');
        }
        // Matriz única grupo×permissão: grupos[] + codigos[grupo][]
        // num Salvar só. Formato antigo (grupo_id + codigos[]) segue
        // aceito p/ tela ainda não reimplantada.
        $gruposPost = $this->input->post('grupos');
        $codigosPost = $this->input->post('codigos');
        $lote = [];
        if (is_array($gruposPost)) {
            foreach ($gruposPost as $gid) {
                $gid = (int)$gid;
                if ($gid <= 0) continue;
                $doGrupo = is_array($codigosPost) && is_array($codigosPost[$gid] ?? null)
                    ? array_values(array_map('strval', $codigosPost[$gid])) : [];
                $lote[] = ['grupo_id' => $gid, 'codigos' => $doGrupo];
            }
        }
        if ($lote !== []) {
            $res = $this->painel('permissoes/central', 'POST', ['grupos' => $lote]);
        } else {
            $grupoId = (int)$this->input->post('grupo_id');
            $res = $this->painel('permissoes/central', 'POST', [
                'grupo_id' => $grupoId,
                'codigos' => is_array($codigosPost) ? array_values(array_map('strval', $codigosPost)) : [],
            ]);
        }
        if ($res['ok']) {
            $aviso = trim((string)($res['data']['aviso'] ?? ''));
            $salvos = is_array($res['data']['grupos'] ?? null) ? $res['data']['grupos'] : [];
            $texto = count($salvos) > 1
                ? 'Permissões dos módulos salvas para ' . count($salvos) . ' grupos.'
                : 'Permissões dos módulos do grupo "'
                    . (string)($res['data']['grupo'] ?? ($salvos[0]['grupo'] ?? '')) . '" salvas.';
            return $this->responderSalvar($destino, $aviso !== '' ? 'aviso' : 'sucesso',
                $texto . ($aviso !== '' ? ' ' . $aviso : ''));
        }
        return $this->responderSalvar($destino, 'erro',
            'Não foi possível salvar as permissões: ' . $res['error']);
    }

    public function salvar()
    {
        $usuario = $this->usuarioAtual();
        $slug = trim((string)$this->input->post('modulo'));
        $secaoDestino = trim((string)$this->input->post('secao'));
        $destino = site_url('painel_configuracoes') . ($slug !== ''
            ? '?modulo=' . rawurlencode($slug) . ($secaoDestino !== '' ? '&aba=' . rawurlencode($secaoDestino) : '')
            : '');
        if (empty($usuario['usuario_admin'])) {
            return $this->responderSalvar($destino, 'erro',
                'Acesso restrito: só administrador da base salva configurações dos módulos.');
        }
        $secao = trim((string)$this->input->post('secao'));
        $valores = $this->input->post('cfg');
        if ($slug === '' || !is_array($valores)) {
            return $this->responderSalvar($destino, 'erro',
                'Nada para salvar: módulo ou campos não enviados.');
        }
        $res = $this->painel('config/central', 'POST', [
            'module_slug' => $slug,
            'section' => $secao,
            'values' => $valores,
        ]);
        if ($res['ok']) {
            $avisos = array_filter(array_map('strval', (array)($res['data']['avisos'] ?? [])));
            $nome = (string)($res['data']['module']['name'] ?? 'módulo');
            return $avisos
                ? $this->responderSalvar($destino, 'aviso',
                    'Configurações de ' . $nome . ' salvas no Painel, com avisos: ' . implode(' ', $avisos))
                : $this->responderSalvar($destino, 'sucesso',
                    'Configurações de ' . $nome . ($secao !== '' ? ' (' . $secao . ')' : '') . ' salvas com sucesso.');
        }
        return $this->responderSalvar($destino, 'erro',
            'Não foi possível salvar: ' . $res['error']);
    }
}
PM_CENTRAL_CTRL;
}

/** View da central embutida no Core (instalada na base).
 * O marcador __PM_AJUDA_CSS__ dentro do <style nonce> é trocado pelo
 * MESMO painelAjudaCssSource() instalado como assets/css/pm_ajuda.css:
 * reserva embutida idêntica (botão "?" estilizado mesmo se o CSS
 * externo falhar), sem cópia divergente para manter. */
function painelConfigCentralViewSource(): string {
    $fonte = <<<'PM_CENTRAL_VIEW'
<?php
defined('BASEPATH') or exit('No direct script access allowed');
/**
 * View da central de configurações dos módulos (Core do Painel Master).
 *
 * Tela ÚNICA agrupada por módulo (Edgar, 2026-12-12): em vez de
 * grade de botões p/ entrar módulo por módulo, lista tudo de uma
 * vez — cada módulo é um grupo recolhível (<details>, funciona sem
 * JS), dentro as seções também recolhíveis com campos, ações da
 * central e prévias; Permissões é um grupo recolhível próprio na
 * mesma tela (matriz grupo×permissão, módulos recolhíveis dentro).
 * Busca única no topo filtra módulos/seções/campos/permissões e
 * abre os grupos que casam; Salvar por seção/permissões + "Salvar
 * tudo" fixo (só formulários alterados, fila única do JS).
 * ?modulo=slug / ?aba=permissoes|sobre (menu Extras) abrem a tela
 * já com o grupo certo aberto; sem pedido, abre o primeiro módulo
 * com configurações. Sem JS: details + POST clássico por seção.
 *
 * Base sem a biblioteca de componentes (component() ausente): cai
 * para marcação própria com CSS escopado nas variáveis --mapos-* do
 * tema e as MESMAS métricas da tela nativa, sem JS obrigatório:
 * formulário POST clássico com o CSRF da base nos dois caminhos.
 */
$csrfName = $this->security->get_csrf_token_name();
$csrfHash = $this->security->get_csrf_hash();
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$modulos = is_array($modulos ?? null) ? $modulos : [];
$selecionado = is_array($selecionado ?? null) ? $selecionado : null;
$abaPedido = trim((string)($abaSelecionada ?? ''));
$moduloPedido = trim((string)($moduloPedido ?? ''));
// Grupo que abre ao carregar: o pedido no menu/URL; sem pedido (e
// sem aba especial), o primeiro módulo com configurações.
$slugAberto = $moduloPedido !== '' ? $moduloPedido
    : (in_array($abaPedido, ['permissoes', 'sobre'], true) ? ''
        : (string)($selecionado['slug'] ?? ''));

// Seções/ações/prévias de UM módulo (todos são renderizados).
// Ações e prévias declaradas no manifesto (centralActions/
// centralPreview) aparecem na seção declarada — seção só de ação
// (sem campos) também vira grupo. Instalação/configuração de uso
// único mora aqui, não na tela de uso diário do módulo.
$agruparModulo = function (array $modulo): array {
    $secoes = [];
    foreach ((array)($modulo['schema'] ?? []) as $campo) {
        $secoes[(string)($campo['section'] ?? 'Geral')][] = $campo;
    }
    $acoesPorSecao = [];
    foreach ((array)($modulo['acoes_central'] ?? []) as $acaoCentral) {
        $secaoAcao = (string)($acaoCentral['section'] ?? 'Geral');
        $acoesPorSecao[$secaoAcao][] = $acaoCentral;
        if (!isset($secoes[$secaoAcao])) $secoes[$secaoAcao] = [];
    }
    $previasPorSecao = [];
    foreach ((array)($modulo['previa_central'] ?? []) as $previaCentral) {
        $secaoPrevia = (string)($previaCentral['section'] ?? 'Geral');
        $previasPorSecao[$secaoPrevia][] = $previaCentral;
        if (!isset($secoes[$secaoPrevia])) $secoes[$secaoPrevia] = [];
    }
    // Seção declarada sectionFirst numa centralAction (ex.:
    // Gerenciador de Impressões) é a principal do módulo DENTRO da
    // central: primeiro grupo e o que abre junto com o módulo.
    foreach ((array)($modulo['acoes_central'] ?? []) as $acaoPrimeira) {
        if (!empty($acaoPrimeira['sectionFirst'])) {
            $secaoPrimeira = (string)($acaoPrimeira['section'] ?? 'Geral');
            if (isset($secoes[$secaoPrimeira])) {
                $secoes = [$secaoPrimeira => $secoes[$secaoPrimeira]] + $secoes;
            }
            break;
        }
    }
    // Seção Relatórios sempre por último (antes de Permissões/
    // Sobre), mesmo se o manifesto a declarar no meio — exceto no
    // próprio módulo Relatórios, onde ela é a principal.
    if (isset($secoes['Relatórios'])
            && ($modulo['slug'] ?? '') !== 'mapos-relatorios') {
        $secaoRelatorios = $secoes['Relatórios'];
        unset($secoes['Relatórios']);
        $secoes['Relatórios'] = $secaoRelatorios;
    }
    return [$secoes, $acoesPorSecao, $previasPorSecao];
};

// Interface nativa da base quando disponível (componente_helper é
// autoload na base v6); ícone fora do sprite derrubaria a tela, então
// só passa ícone que a base declara ter.
$usaNativo = function_exists('component') && defined('APPPATH');
if ($usaNativo) {
    foreach (['tabs', 'input', 'switch', 'select', 'textarea', 'button', 'alert', 'checkbox'] as $componente) {
        if (!is_file(APPPATH . 'views/components/' . $componente . '.php')) {
            $usaNativo = false;
            break;
        }
    }
}
$iconesBase = ($usaNativo && function_exists('iconesDisponiveis')) ? iconesDisponiveis() : [];
$icone = fn(string $nome) => in_array($nome, $iconesBase, true) ? $nome : null;
// Caixa no padrão da tela nativa, mas a borda é na cor primária do
// tema (cor dos botões, regra do Edgar) via .pm-card no CSS
// embutido — sem border-border da base competindo.
$caixa = 'rounded-xl border bg-surface p-4 sm:p-6';

$alerta = function (string $tipo, string $texto) use ($usaNativo, $h): string {
    if ($usaNativo) {
        $variante = ['sucesso' => 'success', 'aviso' => 'warning', 'erro' => 'danger'][$tipo] ?? 'warning';
        return (string)component('alert', ['variant' => $variante, 'message' => $texto]);
    }
    return '<div class="pm-msg pm-msg-' . $h($tipo) . '" role="' . ($tipo === 'sucesso' ? 'status' : 'alert') . '">'
        . $h($texto) . '</div>';
};

$botaoSalvar = function (array $attrs = [], bool $primario = true, bool $desabilitado = false) use ($usaNativo, $icone, $h): string {
    if ($usaNativo) {
        return (string)component('button', [
            'label' => 'Salvar',
            'icon' => $icone('save'),
            'variant' => $primario ? 'primary' : 'outline',
            'type' => 'submit',
            'disabled' => $desabilitado,
            'attrs' => array_merge(['data-rotulo-carregando' => 'Salvando…'], $attrs),
        ]);
    }
    $extra = '';
    foreach ($attrs as $nome => $valor) {
        $extra .= ' ' . $h($nome) . '="' . $h($valor) . '"';
    }
    return '<button type="submit" class="pm-btn' . ($primario ? '' : ' pm-btn-outline') . '"'
        . $extra . ($desabilitado ? ' disabled' : '') . '>Salvar</button>';
};

// Busca única (progressiva): o JS externo da central (assets/js/
// pm_painel_configuracoes.js, script-src 'self' da CSP) revela a
// barra e filtra escondendo elementos — nenhum campo sai do
// formulário, salvar continua enviando tudo. Sem JS, nenhuma
// caixa morta aparece (details continua funcionando).
$buscaUnica = function () use ($usaNativo, $h): string {
    if ($usaNativo) {
        $campo = (string)component('input', ['name' => 'pm_busca', 'id' => 'pm-busca',
            'label' => 'Buscar', 'hide_label' => true, 'type' => 'search',
            'placeholder' => 'Buscar módulo, configuração ou permissão…',
            'attrs' => ['data-pm-busca' => 'tudo', 'autocomplete' => 'off']]);
    } else {
        $campo = '<label class="pm-sr" for="pm-busca">Buscar</label>'
            . '<input type="search" class="pm-busca-input" id="pm-busca"'
            . ' data-pm-busca="tudo" placeholder="Buscar módulo, configuração ou permissão…" autocomplete="off">';
    }
    return '<div class="pm-barra-busca" data-pm-busca-wrap hidden>'
        . '<div class="pm-barra-busca-campo" data-pm-tour="cfg-busca">' . $campo . '</div>'
        . '<button type="button" class="pm-btn pm-btn-outline" data-pm-expandir-tudo>Expandir tudo</button>'
        . '<button type="button" class="pm-btn pm-btn-outline" data-pm-recolher-tudo>Recolher tudo</button>'
        . '</div>'
        . '<p class="pm-meta" data-pm-busca-vazio hidden>Nada encontrado para essa busca.</p>';
};

// Ajuda embutida (botão "?"): conteúdo do manifesto via Painel
// (config/central -> ajuda de cada módulo) + ajuda da própria
// central. CSS/JS comuns do Core (pm_ajuda.css/js na base).
$botaoAjuda = function (array $ajuda, string $rotulo) use ($h): string {
    if (empty($ajuda['objetivo']) && empty($ajuda['secoes'])) return '';
    return '<button type="button" class="pm-ajuda-btn" data-pm-ajuda'
        . ' data-pm-ajuda-json="' . $h(json_encode($ajuda, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '"'
        . ' title="' . $h($rotulo) . '" aria-label="' . $h($rotulo) . '">?</button>';
};
$ajudaCentral = [
    'titulo' => 'Configurações do Painel',
    'objetivo' => 'Tudo numa tela só, agrupado por módulo: abra o grupo do módulo, ajuste as seções dele e salve sem ficar entrando e saindo. Permissões de todos os módulos ficam num grupo próprio, na mesma tela. O tema das telas segue a escolha do MapOS.',
    'secoes' => [
        ['titulo' => 'Como usar', 'itens' => [
            'Toque no nome do módulo para abrir ou recolher o grupo dele; dentro, cada seção também abre e recolhe.',
            'A busca no topo filtra módulos, configurações e permissões e abre os grupos que casam. Campo escondido pela busca continua valendo ao salvar.',
            'Salvar grava só aquela seção. Salvar tudo (fixo embaixo) grava de uma vez tudo que você alterou na tela.',
            'O botão ? ao lado do nome do módulo explica para que ele serve (conteúdo do manifesto do módulo).',
            'Instalação e ações de uso único declaradas pelo módulo (ex.: baixar instalador, gerar token, cadastrar caixa/terminal) ficam na seção dele aqui na central — a tela de uso diário do módulo fica enxuta.',
        ]],
        ['titulo' => 'Permissões', 'itens' => [
            'O grupo Permissões dos módulos define, numa matriz única grupo × permissão de todos os módulos, quais grupos da base veem e usam cada módulo (códigos pm*). Um Salvar grava todos os grupos.',
            'Toque no nome de um módulo na matriz para recolher as permissões dele.',
            'Administrador da base nunca fica trancado fora dos módulos.',
            'Sem a permissão, o item some do menu Extras e a rota do módulo nega o acesso.',
        ]],
        ['titulo' => 'Limites', 'itens' => [
            'Só administrador da base vê e altera esta central.',
            'Módulo sem configurações declaradas aparece sem campos (a ajuda dele continua no ?).',
            'Relógio & Previsão do Tempo não tem tela própria: as preferências dele ficam aqui.',
        ]],
    ],
];

// Um campo do configSchema como componente nativo (ou fallback).
$campoHtml = function (array $campo, string $slugModulo = '') use ($usaNativo, $h): string {
    $chave = (string)$campo['key'];
    $tipo = (string)($campo['type'] ?? 'text');
    $valor = $campo['value'] ?? ($campo['defaultValue'] ?? '');
    $rotulo = (string)($campo['label'] ?? $chave);
    $ajuda = !empty($campo['help']) ? (string)$campo['help'] : null;
    // Todos os módulos na mesma tela: id leva o slug do módulo,
    // senão chave igual em dois módulos duplicaria o id.
    $idCampo = 'pm-cfg-' . preg_replace('/[^A-Za-z0-9_-]/', '-', $slugModulo . '-' . $chave);
    $nome = 'cfg[' . $chave . ']';
    // Grade alinhada (padrão MapOS, anti-rolagem): só textarea ocupa
    // a linha toda; switch (sim/não) vai em meia largura — 2 por
    // linha no PC, 1 no celular — senão seção com muitos switches
    // (ex.: Comprovante do PDV) vira rolagem sem fim.
    $largo = $tipo === 'textarea';

    if ($usaNativo) {
        $conteudo = match ($tipo) {
            'boolean' => '<input type="hidden" name="' . $h($nome) . '" value="0">'
                . component('switch', ['name' => $nome, 'id' => $idCampo, 'value' => '1',
                    'label' => $rotulo, 'checked' => !empty($valor), 'help' => null]),
            'select' => (string)component('select', ['name' => $nome, 'id' => $idCampo, 'label' => $rotulo,
                'options' => array_values((array)($campo['options'] ?? [])),
                'selected' => is_scalar($valor) ? (string)$valor : null, 'help' => null]),
            'textarea' => (string)component('textarea', ['name' => $nome, 'id' => $idCampo, 'label' => $rotulo,
                'value' => is_scalar($valor) ? (string)$valor : '', 'rows' => 5, 'help' => null]),
            'secret' => (string)component('input', ['name' => $nome, 'id' => $idCampo, 'label' => $rotulo,
                'type' => 'password', 'value' => '', 'help' => null,
                'attrs' => ['autocomplete' => 'new-password',
                    'placeholder' => $valor !== '' ? 'Configurado — deixe vazio p/ manter' : 'Cole a chave aqui']]),
            'number' => (string)component('input', ['name' => $nome, 'id' => $idCampo, 'label' => $rotulo,
                'type' => 'number', 'value' => is_scalar($valor) ? (string)$valor : '', 'help' => null,
                'attrs' => array_filter([
                    'step' => 'any', 'inputmode' => 'decimal',
                    'min' => isset($campo['min']) ? (string)$campo['min'] : null,
                    'max' => isset($campo['max']) ? (string)$campo['max'] : null,
                ], fn($v) => $v !== null)]),
            default => (string)component('input', ['name' => $nome, 'id' => $idCampo, 'label' => $rotulo,
                'value' => is_scalar($valor) ? (string)$valor : '', 'help' => null]),
        };
        return '<div class="' . ($largo ? 'sm:col-span-2' : '') . '"' . ($ajuda !== null ? ' title="' . $h($ajuda) . '"' : '') . ' data-pm-campo data-pm-busca-texto="'
            . $h($rotulo . ' ' . $chave . ' ' . (string)$ajuda) . '">' . $conteudo . '</div>';
    }

    $html = '<div class="pm-campo' . ($largo ? ' pm-campo-largo' : '') . '"' . ($ajuda !== null ? ' title="' . $h($ajuda) . '"' : '') . ' data-pm-campo data-pm-busca-texto="'
        . $h($rotulo . ' ' . $chave . ' ' . (string)$ajuda) . '">';
    if ($tipo === 'boolean') {
        $html .= '<label class="pm-switch" for="' . $h($idCampo) . '">'
            . '<input type="hidden" name="' . $h($nome) . '" value="0">'
            . '<input type="checkbox" role="switch" id="' . $h($idCampo) . '" name="' . $h($nome) . '" value="1"'
            . (!empty($valor) ? ' checked' : '') . '><span>' . $h($rotulo) . '</span></label>';
    } elseif ($tipo === 'select') {
        $html .= '<label for="' . $h($idCampo) . '">' . $h($rotulo) . '</label>'
            . '<select id="' . $h($idCampo) . '" name="' . $h($nome) . '">';
        foreach ((array)($campo['options'] ?? []) as $opcao) {
            $html .= '<option value="' . $h($opcao['value'] ?? '') . '"'
                . ((string)($opcao['value'] ?? '') === (string)$valor ? ' selected' : '')
                . '>' . $h($opcao['label'] ?? $opcao['value'] ?? '') . '</option>';
        }
        $html .= '</select>';
    } elseif ($tipo === 'textarea') {
        $html .= '<label for="' . $h($idCampo) . '">' . $h($rotulo) . '</label>'
            . '<textarea id="' . $h($idCampo) . '" name="' . $h($nome) . '" rows="5">'
            . $h(is_scalar($valor) ? $valor : '') . '</textarea>';
    } elseif ($tipo === 'secret') {
        // Segredo nunca volta p/ a tela: campo sempre vazio.
        $html .= '<label for="' . $h($idCampo) . '">' . $h($rotulo) . '</label>'
            . '<input type="password" id="' . $h($idCampo) . '" name="' . $h($nome) . '"'
            . ' value="" autocomplete="new-password" placeholder="'
            . ($valor !== '' ? 'Configurado — deixe vazio p/ manter' : 'Cole a chave aqui') . '">';
    } elseif ($tipo === 'number') {
        $html .= '<label for="' . $h($idCampo) . '">' . $h($rotulo) . '</label>'
            . '<input type="number" id="' . $h($idCampo) . '" name="' . $h($nome) . '"'
            . ' value="' . $h(is_scalar($valor) ? $valor : '') . '" step="any" inputmode="decimal"'
            . (isset($campo['min']) ? ' min="' . $h($campo['min']) . '"' : '')
            . (isset($campo['max']) ? ' max="' . $h($campo['max']) . '"' : '') . '>';
    } else {
        $html .= '<label for="' . $h($idCampo) . '">' . $h($rotulo) . '</label>'
            . '<input type="text" id="' . $h($idCampo) . '" name="' . $h($nome) . '"'
            . ' value="' . $h(is_scalar($valor) ? $valor : '') . '">';
    }
    return $html . '</div>';
};
?>
<style nonce="<?= function_exists('segurancaNonceAtual') ? $h(segurancaNonceAtual()) : '' ?>">
/* Fallback escopado (base sem component()) + tabela de permissões e
   rodapé: mesmas métricas da tela nativa de configurações, cores só
   das variáveis --mapos-* do tema da base. */
#pm-config-app{
  --pm-primary:var(--mapos-primary,#F37338);--pm-primary-hover:var(--mapos-primary-hover,#f47e48);
  --pm-on-primary:var(--mapos-on-primary,#1f1633);
  --pm-card:var(--mapos-surface,#ffffff);--pm-subtle:var(--mapos-surface-subtle,#f6f5f9);
  --pm-border:var(--mapos-border,#e5e7eb);--pm-text:var(--mapos-text,#1f1633);
  --pm-muted:var(--mapos-muted,#5b5470);--pm-input-bg:var(--mapos-field,#ffffff);
  --pm-input-border:var(--mapos-input,#8a849c);--pm-ring:var(--mapos-ring,#3B82F6);
  --pm-success-ink:var(--mapos-success-ink,#136234);--pm-success-soft:var(--mapos-success-soft,#c9ecd5);
  --pm-warning-ink:var(--mapos-warning-ink,#8a5207);--pm-warning-soft:var(--mapos-warning-soft,#f6e3bf);
  --pm-danger-ink:var(--mapos-danger-ink,#b31818);--pm-danger-soft:var(--mapos-danger-soft,#f8d2d2);
  font-family:Rubik,-apple-system,system-ui,'Segoe UI',Helvetica,Arial,sans-serif;
  color:var(--pm-text);box-sizing:border-box;
}
#pm-config-app *,#pm-config-app *::before,#pm-config-app *::after{box-sizing:border-box;min-width:0}
#pm-config-app h1,#pm-config-app h2,#pm-config-app p,#pm-config-app a,#pm-config-app label{overflow-wrap:anywhere}
#pm-config-app .pm-titulo{font-family:'Space Grotesk',Rubik,system-ui,sans-serif;font-size:1.875rem;font-weight:500;line-height:1.2;margin:0}
#pm-config-app .pm-sub{color:var(--pm-muted);font-size:.875rem;line-height:1.43;margin:0}
#pm-config-app .pm-msg{border:1px solid;border-radius:.5rem;padding:.875rem 1rem;font-size:.9375rem;line-height:1.5}
#pm-config-app .pm-msg-sucesso{background:var(--pm-success-soft);color:var(--pm-success-ink)}
#pm-config-app .pm-msg-aviso{background:var(--pm-warning-soft);color:var(--pm-warning-ink)}
#pm-config-app .pm-msg-erro{background:var(--pm-danger-soft);color:var(--pm-danger-ink)}
/* Tela única agrupada por módulo: grupos recolhíveis (details),
   sem moldura colorida — borda neutra do tema, nome/meta no
   cabeçalho. Troca de conteúdo (ação que recarrega) esmaece sem
   piscar. */
#pm-config-app{transition:opacity .15s ease}
#pm-config-app.pm-carregando{opacity:.55;pointer-events:none}
#pm-config-app .pm-grupos{display:flex;flex-direction:column;gap:.625rem}
#pm-config-app .pm-grupo{border:1px solid var(--pm-border);border-radius:.75rem;background:var(--pm-card)}
#pm-config-app .pm-grupo-cabecalho{display:flex;flex-wrap:wrap;align-items:center;gap:.25rem .625rem;
  padding:.75rem 1rem;cursor:pointer;list-style:none;line-height:1.3}
#pm-config-app .pm-grupo-cabecalho::-webkit-details-marker{display:none}
#pm-config-app .pm-grupo-cabecalho::before{content:"▸";color:var(--pm-muted);font-size:.875rem;flex:0 0 auto}
#pm-config-app .pm-grupo[open]>.pm-grupo-cabecalho::before{content:"▾"}
#pm-config-app .pm-grupo-cabecalho:hover{background:var(--pm-subtle);border-radius:.75rem}
#pm-config-app .pm-grupo[open]>.pm-grupo-cabecalho{border-bottom:1px solid var(--pm-border);border-radius:.75rem .75rem 0 0}
#pm-config-app .pm-grupo-nome{font-size:1rem;font-weight:600;overflow-wrap:anywhere}
#pm-config-app .pm-grupo-meta{color:var(--pm-muted);font-size:.8125rem;overflow-wrap:anywhere}
#pm-config-app .pm-grupo-corpo{display:flex;flex-direction:column;gap:.625rem;padding:.75rem 1rem 1rem}
#pm-config-app .pm-secao{border:1px solid var(--pm-border);border-radius:.625rem;background:var(--pm-card)}
#pm-config-app .pm-secao-cabecalho{display:flex;flex-wrap:wrap;align-items:center;gap:.25rem .625rem;
  padding:.625rem .875rem;cursor:pointer;list-style:none;font-size:.9375rem;font-weight:600;line-height:1.3}
#pm-config-app .pm-secao-cabecalho::-webkit-details-marker{display:none}
#pm-config-app .pm-secao-cabecalho::before{content:"▸";color:var(--pm-muted);font-size:.8125rem;flex:0 0 auto}
#pm-config-app .pm-secao[open]>.pm-secao-cabecalho::before{content:"▾"}
#pm-config-app .pm-secao-cabecalho:hover{background:var(--pm-subtle);border-radius:.625rem}
#pm-config-app .pm-secao[open]>.pm-secao-cabecalho{border-bottom:1px solid var(--pm-border);border-radius:.625rem .625rem 0 0}
#pm-config-app .pm-secao-corpo{display:flex;flex-direction:column;gap:1rem;padding:.875rem}
#pm-config-app .pm-alterado{color:var(--pm-primary);font-size:.8125rem;font-weight:600}
#pm-config-app .pm-barra-busca{display:flex;flex-wrap:wrap;gap:.5rem;align-items:center}
#pm-config-app .pm-barra-busca-campo{flex:1 1 220px;min-width:0}
#pm-config-app .pm-barra-salvar{display:flex;flex-wrap:wrap;gap:.5rem .75rem;align-items:center;justify-content:flex-end;
  position:sticky;bottom:0;z-index:6;padding:.75rem 0;background:var(--mapos-bg,var(--pm-card));
  border-top:1px solid var(--pm-border)}
#pm-config-app .pm-grupo-cabecalho:focus-visible,#pm-config-app .pm-secao-cabecalho:focus-visible{
  outline:3px solid var(--pm-ring);outline-offset:2px}
#pm-config-app .pm-card{background:var(--pm-card);border:1px solid var(--pm-border);border-radius:.75rem;padding:1rem}
#pm-config-app .pm-h2{font-size:1.25rem;font-weight:600;line-height:1.25;margin:0}
#pm-config-app .pm-meta{color:var(--pm-muted);font-size:.875rem;line-height:1.43;margin:.25rem 0 0}
#pm-config-app .pm-form{display:flex;flex-direction:column;gap:1rem}
#pm-config-app .pm-campos{display:grid;gap:1.25rem 1.5rem;align-items:start}
#pm-config-app .pm-campo{display:flex;flex-direction:column;gap:.375rem}
#pm-config-app .pm-campo label{font-size:1rem;font-weight:500;line-height:1.5}
#pm-config-app .pm-ajuda{color:var(--pm-muted);font-size:.875rem;line-height:1.43;margin:0}
#pm-config-app .pm-campo input[type=text],#pm-config-app .pm-campo input[type=password],#pm-config-app .pm-campo input[type=number],
#pm-config-app .pm-campo select,#pm-config-app .pm-campo textarea{
  width:100%;padding:.5rem .75rem;border:1px solid var(--pm-input-border);border-radius:.25rem;
  background:var(--pm-input-bg);color:var(--pm-text);font:inherit;font-size:1rem;line-height:1.5}
#pm-config-app .pm-campo textarea{resize:vertical}
#pm-config-app .pm-campo input:focus,#pm-config-app .pm-campo select:focus,
#pm-config-app .pm-campo textarea:focus{outline:3px solid var(--pm-ring);outline-offset:0}
#pm-config-app .pm-switch{display:inline-flex;align-items:center;gap:.625rem;cursor:pointer}
#pm-config-app .pm-switch input[type=checkbox]{appearance:none;-webkit-appearance:none;width:2.5rem;height:1.5rem;flex:0 0 auto;
  border-radius:999px;border:0;background:var(--pm-input-border);position:relative;cursor:pointer;margin:0;transition:background .15s ease}
#pm-config-app .pm-switch input[type=checkbox]::after{content:"";position:absolute;top:3px;left:3px;width:18px;height:18px;
  border-radius:50%;background:var(--pm-card);transition:left .15s ease}
#pm-config-app .pm-switch input[type=checkbox]:checked{background:var(--pm-primary)}
#pm-config-app .pm-switch input[type=checkbox]:checked::after{left:19px;background:var(--pm-on-primary)}
#pm-config-app .pm-switch input[type=checkbox]:focus-visible{outline:3px solid var(--pm-ring);outline-offset:2px}
#pm-config-app .pm-acoes{display:flex;justify-content:flex-end;padding:.75rem 0 0}
#pm-config-app .pm-acoes-esquerda{justify-content:flex-start;margin-top:.75rem}
#pm-config-app .pm-sr{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
#pm-config-app .pm-busca-input{width:100%;padding:.5rem .75rem;border:1px solid var(--pm-input-border);
  border-radius:.25rem;background:var(--pm-input-bg);color:var(--pm-text);font:inherit;font-size:1rem}
/* Matriz única grupo×permissão (padrão da tela nativa de permissões):
   tabela fixa em 100%, sem rolagem lateral — colunas de grupo só com
   a caixa de seleção, nome do grupo quebra em linhas. */
#pm-config-app .pm-perm-matriz-wrap{max-width:100%;overflow:hidden;margin-top:.75rem}
#pm-config-app .pm-perm-matriz{width:100%;table-layout:fixed;border-collapse:collapse;font-size:.9375rem}
#pm-config-app .pm-perm-matriz th,#pm-config-app .pm-perm-matriz td{padding:.5rem .375rem;border-bottom:1px solid var(--pm-border);vertical-align:middle}
#pm-config-app .pm-perm-col-rotulo{width:44%;text-align:left;font-size:.8125rem;color:var(--pm-muted);font-weight:500}
#pm-config-app .pm-perm-col-grupo{text-align:center;font-size:.8125rem;font-weight:600;line-height:1.3}
#pm-config-app .pm-perm-grupo-nome{display:block;overflow-wrap:anywhere}
#pm-config-app .pm-perm-grupo-meta{display:block;color:var(--pm-muted);font-size:.75rem;font-weight:400}
#pm-config-app .pm-perm-grupo-acoes{display:flex;flex-wrap:wrap;gap:.25rem;justify-content:center;margin-top:.375rem}
#pm-config-app .pm-perm-mini{border:1px solid var(--pm-border);border-radius:999px;background:var(--pm-card);
  color:var(--pm-text);font:inherit;font-size:.6875rem;font-weight:500;line-height:1.3;padding:.1875rem .5rem;cursor:pointer}
#pm-config-app .pm-perm-mini:hover{background:var(--pm-subtle)}
#pm-config-app .pm-perm-modulo-linha th{text-align:left;background:var(--pm-subtle);font-weight:600;
  font-size:.875rem;padding:.4375rem .625rem;border-bottom:1px solid var(--pm-border)}
#pm-config-app .pm-perm-modulo-btn{display:inline-flex;align-items:center;gap:.375rem;border:0;background:transparent;
  color:var(--pm-text);font:inherit;font-weight:600;padding:0;cursor:pointer;text-align:left}
#pm-config-app .pm-perm-modulo-btn::before{content:"▾";color:var(--pm-muted);font-size:.75rem}
#pm-config-app .pm-perm-modulo-btn[aria-expanded="false"]::before{content:"▸"}
#pm-config-app .pm-perm-rotulo{text-align:left;font-weight:500;line-height:1.35;overflow-wrap:anywhere}
#pm-config-app .pm-perm-celula{text-align:center}
#pm-config-app .pm-perm-check-wrap{display:inline-flex;justify-content:center}
#pm-config-app .pm-perm-checkbox{width:1.25rem;height:1.25rem;accent-color:var(--pm-primary);cursor:pointer}
#pm-config-app .pm-perm-checkbox:disabled{cursor:not-allowed}
@media (max-width:639px){
  #pm-config-app .pm-perm-matriz{font-size:.875rem}
  #pm-config-app .pm-perm-col-rotulo{width:40%}
  #pm-config-app .pm-perm-matriz th,#pm-config-app .pm-perm-matriz td{padding:.4375rem .25rem}
  #pm-config-app .pm-perm-col-grupo{font-size:.75rem}
  #pm-config-app .pm-perm-mini{font-size:.625rem;padding:.25rem .4375rem}
}
#pm-config-app .pm-btn{display:inline-flex;align-items:center;justify-content:center;gap:.5rem;height:2.5rem;padding:0 1rem;
  border:1px solid transparent;border-radius:.375rem;background:var(--pm-primary);color:var(--pm-on-primary);
  font:inherit;font-size:.875rem;font-weight:700;text-transform:uppercase;cursor:pointer;white-space:nowrap}
#pm-config-app .pm-btn:hover{background:var(--pm-primary-hover)}
#pm-config-app .pm-btn-outline{background:transparent;border-color:var(--pm-border);color:var(--pm-text);font-weight:500}
#pm-config-app .pm-btn-outline:hover{background:var(--pm-subtle)}
#pm-config-app .pm-btn:disabled{cursor:not-allowed;opacity:.6}
#pm-config-app .pm-acao-lista{list-style:none;margin:.75rem 0 0;padding:0;display:grid;gap:.5rem}
#pm-config-app .pm-acao-lista li{display:flex;flex-wrap:wrap;gap:.75rem;align-items:center;justify-content:space-between;border:1px solid var(--pm-border);border-radius:.625rem;padding:.625rem .75rem;background:var(--pm-subtle)}
#pm-config-app .pm-acao-lista li>span{min-width:0;overflow-wrap:anywhere}
#pm-config-app .pm-acao-form{display:grid;gap:1rem;margin-top:.75rem}
#pm-config-app .pm-acao-campos{display:grid;gap:1rem}
@media (min-width:640px){#pm-config-app .pm-acao-campos{grid-template-columns:repeat(auto-fit,minmax(min(220px,100%),1fr))}}
#pm-config-app .pm-acao-campo{display:flex;flex-direction:column;gap:.375rem;font-size:.875rem;font-weight:600}
#pm-config-app .pm-acao-campo input,#pm-config-app .pm-acao-campo select{min-height:2.5rem;border:1px solid var(--pm-input-border);border-radius:.5rem;background:var(--pm-input-bg);color:var(--pm-text);padding:.5rem .75rem;font:inherit;font-weight:400;min-width:0}
#pm-config-app .pm-acao-check{flex-direction:row;align-items:center;gap:.5rem}
#pm-config-app .pm-acao-check input{min-height:0;width:1.125rem;height:1.125rem}
#pm-config-app .pm-previa{margin-top:1.25rem;border-top:1px solid var(--pm-border);padding-top:1rem}
#pm-config-app .pm-previa-corpo{margin-top:.75rem;overflow-x:auto}
#pm-config-app .pm-rodape{color:var(--pm-muted);font-size:.8125rem;text-align:center;margin:0}
@media (min-width:640px){
  #pm-config-app .pm-card{padding:1.5rem}
  #pm-config-app .pm-campos{grid-template-columns:1fr 1fr}
  #pm-config-app .pm-campo-largo{grid-column:1/-1}
}
@media (max-width:639px){
  #pm-config-app .pm-grupo-cabecalho{padding:.75rem;min-height:2.75rem}
  #pm-config-app .pm-secao-cabecalho{min-height:2.75rem}
  #pm-config-app .pm-grupo-corpo{padding:.625rem .75rem .75rem}
  #pm-config-app .pm-secao-corpo{padding:.75rem}
  #pm-config-app .pm-btn{height:2.75rem}
  #pm-config-app .pm-campo input[type=text],#pm-config-app .pm-campo input[type=password],#pm-config-app .pm-campo input[type=number],
  #pm-config-app .pm-campo select{min-height:2.75rem}
}
/*__PM_AJUDA_CSS__*/
/* ===== Reforço definitivo contra o reset da base (guia item 77) =====
   Causa raiz: assets/dist/layout.css da base v6 tem reset agressivo
   :where(.v5-shell) *{margin:0!important;padding:0!important;
   border:0 solid!important}, controles (button/input/select/
   textarea) width:auto/background transparente/border-radius:0/
   appearance:none !important e títulos/labels font:inherit!important.
   CSS normal perde e a tela desmonta (campos soltos, sem card).
   Abaixo, !important SÓ nas propriedades críticas, escopado em
   #pm-config-app (especificidade maior que o :where da base):
   layout do wrapper (sem depender das utilitárias da base),
   cards/seções com borda neutra do tema (--pm-border; selecionado
   destaca por fundo/nome, sem moldura colorida) + fundo + padding,
   grade/flex, labels e controles do fallback e das ações.
   Componentes nativos da base (component()) já usam as utilitárias
   !important dela e não são re-estilizados aqui, salvo o contêiner.
   Esconder da busca é por [data-pm-oculto] (display:none!important),
   porque display via CSSOM perderia para estes !important. */
#pm-config-app{display:flex!important;flex-direction:column!important;gap:1rem!important;width:100%!important;max-width:56rem!important;margin:0!important;padding:.5rem 0 2rem!important;box-sizing:border-box!important}
#pm-config-app [data-pm-oculto]{display:none!important}
#pm-config-app .pm-titulo{font-size:1.875rem!important;font-weight:500!important;line-height:1.2!important;margin:0!important;padding:0!important}
#pm-config-app .pm-sub{font-size:.875rem!important;line-height:1.43!important;margin:0!important;padding:0!important}
#pm-config-app .pm-h2{font-size:1.25rem!important;font-weight:600!important;line-height:1.25!important;margin:0!important;padding:0!important}
#pm-config-app .pm-meta{font-size:.875rem!important;line-height:1.43!important;margin:.25rem 0 0!important;padding:0!important}
#pm-config-app .pm-card{display:block!important;border:1px solid var(--pm-border)!important;border-radius:.75rem!important;background:var(--pm-card)!important;color:var(--pm-text)!important;padding:1rem!important;margin:0!important}
@media (min-width:640px){#pm-config-app .pm-card{padding:1.5rem!important}}
#pm-config-app .pm-msg{display:block!important;border:1px solid var(--pm-border)!important;border-radius:.5rem!important;padding:.875rem 1rem!important;margin:0!important;font-size:.9375rem!important;line-height:1.5!important}
#pm-config-app .pm-grupos{display:flex!important;flex-direction:column!important;gap:.625rem!important;margin:0!important;padding:0!important}
#pm-config-app .pm-grupo{display:block!important;border:1px solid var(--pm-border)!important;border-radius:.75rem!important;background:var(--pm-card)!important;color:var(--pm-text)!important;margin:0!important;padding:0!important}
#pm-config-app .pm-grupo-cabecalho{display:flex!important;flex-wrap:wrap!important;align-items:center!important;gap:.25rem .625rem!important;padding:.75rem 1rem!important;margin:0!important;cursor:pointer!important;list-style:none!important;line-height:1.3!important}
#pm-config-app .pm-grupo[open]>.pm-grupo-cabecalho{border-bottom:1px solid var(--pm-border)!important}
#pm-config-app .pm-grupo-nome{font-size:1rem!important;font-weight:600!important;line-height:1.3!important}
#pm-config-app .pm-grupo-meta{font-size:.8125rem!important;line-height:1.3!important;color:var(--pm-muted)!important}
#pm-config-app .pm-grupo-corpo{display:flex!important;flex-direction:column!important;gap:.625rem!important;padding:.75rem 1rem 1rem!important;margin:0!important}
#pm-config-app .pm-secao{display:block!important;border:1px solid var(--pm-border)!important;border-radius:.625rem!important;background:var(--pm-card)!important;margin:0!important;padding:0!important}
#pm-config-app .pm-secao-cabecalho{display:flex!important;flex-wrap:wrap!important;align-items:center!important;gap:.25rem .625rem!important;padding:.625rem .875rem!important;margin:0!important;cursor:pointer!important;list-style:none!important;font-size:.9375rem!important;font-weight:600!important;line-height:1.3!important}
#pm-config-app .pm-secao[open]>.pm-secao-cabecalho{border-bottom:1px solid var(--pm-border)!important}
#pm-config-app .pm-secao-corpo{display:flex!important;flex-direction:column!important;gap:1rem!important;padding:.875rem!important;margin:0!important}
#pm-config-app .pm-alterado{color:var(--pm-primary)!important;font-size:.8125rem!important;font-weight:600!important}
#pm-config-app .pm-barra-busca{display:flex!important;flex-wrap:wrap!important;gap:.5rem!important;align-items:center!important;margin:0!important;padding:0!important}
#pm-config-app .pm-barra-busca-campo{flex:1 1 220px!important;min-width:0!important}
#pm-config-app .pm-barra-salvar{display:flex!important;flex-wrap:wrap!important;gap:.5rem .75rem!important;align-items:center!important;justify-content:flex-end!important;position:sticky!important;bottom:0!important;z-index:6!important;padding:.75rem 0!important;margin:0!important;border-top:1px solid var(--pm-border)!important;background:var(--mapos-bg,var(--pm-card))!important}
#pm-config-app .pm-perm-modulo-btn{display:inline-flex!important;align-items:center!important;gap:.375rem!important;width:auto!important;height:auto!important;min-height:0!important;border:0!important;background:transparent!important;color:var(--pm-text)!important;font:inherit!important;font-weight:600!important;padding:0!important;margin:0!important;appearance:none!important;cursor:pointer!important;text-align:left!important}
#pm-config-app .pm-form{display:flex!important;flex-direction:column!important;gap:1rem!important;margin:0!important;padding:0!important}
#pm-config-app .pm-campos{display:grid!important;gap:1.25rem 1.5rem!important;margin:0!important;padding:0!important;align-items:start!important}
@media (min-width:640px){#pm-config-app .pm-campos{grid-template-columns:1fr 1fr!important}#pm-config-app .pm-campo-largo{grid-column:1/-1!important}}
#pm-config-app .pm-campo{display:flex!important;flex-direction:column!important;gap:.375rem!important;margin:0!important;padding:0!important}
#pm-config-app .pm-campo label,#pm-config-app .pm-acao-campo{display:block!important;font-size:1rem!important;font-weight:500!important;line-height:1.5!important;margin:0!important;padding:0!important;color:var(--pm-text)!important}
#pm-config-app .pm-acao-campo{font-size:.875rem!important;font-weight:600!important}
#pm-config-app .pm-ajuda{font-size:.875rem!important;line-height:1.43!important;margin:0!important;padding:0!important}
#pm-config-app .pm-campo input[type=text],#pm-config-app .pm-campo input[type=password],#pm-config-app .pm-campo input[type=number],#pm-config-app .pm-campo select,#pm-config-app .pm-campo textarea,#pm-config-app .pm-busca-input,#pm-config-app .pm-acao-campo input,#pm-config-app .pm-acao-campo select{display:block!important;width:100%!important;min-height:2.5rem!important;padding:.5rem .75rem!important;margin:0!important;border:1px solid var(--pm-input-border)!important;border-radius:.375rem!important;background:var(--pm-input-bg)!important;color:var(--pm-text)!important;font:inherit!important;font-size:1rem!important;line-height:1.5!important;appearance:auto!important;box-sizing:border-box!important}
#pm-config-app .pm-acao-campo input,#pm-config-app .pm-acao-campo select{font-size:.875rem!important;font-weight:400!important}
#pm-config-app .pm-switch{display:inline-flex!important;align-items:center!important;gap:.625rem!important;cursor:pointer!important;margin:0!important;padding:0!important}
#pm-config-app .pm-switch input[type=checkbox]{appearance:none!important;-webkit-appearance:none!important;width:2.5rem!important;height:1.5rem!important;flex:0 0 auto!important;padding:0!important;margin:0!important;border:0!important;border-radius:999px!important;background:var(--pm-input-border)!important;position:relative!important;cursor:pointer!important}
#pm-config-app .pm-switch input[type=checkbox]:checked{background:var(--pm-primary)!important}
#pm-config-app .pm-btn{display:inline-flex!important;align-items:center!important;justify-content:center!important;gap:.5rem!important;width:auto!important;height:2.5rem!important;padding:0 1rem!important;margin:0!important;border:1px solid var(--pm-primary)!important;border-radius:.375rem!important;background:var(--pm-primary)!important;color:var(--pm-on-primary)!important;font:inherit!important;font-size:.875rem!important;font-weight:700!important;line-height:1.25!important;text-transform:uppercase!important;text-decoration:none!important;cursor:pointer!important;appearance:none!important;white-space:nowrap!important}
#pm-config-app .pm-btn-outline{background:transparent!important;border-color:var(--pm-border)!important;color:var(--pm-text)!important;font-weight:500!important}
#pm-config-app .pm-acoes{display:flex!important;justify-content:flex-end!important;gap:.5rem!important;padding:.75rem 0 0!important;margin:0!important}
#pm-config-app .pm-acoes-esquerda{justify-content:flex-start!important;margin-top:.75rem!important}
#pm-config-app .pm-acao-check input{width:1.25rem!important;height:1.25rem!important;min-height:0!important;flex:0 0 auto!important;padding:0!important;margin:0!important;appearance:auto!important;accent-color:var(--pm-primary)!important}
#pm-config-app .pm-perm-matriz-wrap{display:block!important;max-width:100%!important;overflow:hidden!important;margin:.75rem 0 0!important;padding:0!important}
#pm-config-app .pm-perm-matriz{display:table!important;width:100%!important;table-layout:fixed!important;border-collapse:collapse!important;margin:0!important;padding:0!important;font-size:.9375rem!important}
#pm-config-app .pm-perm-matriz thead{display:table-header-group!important}
#pm-config-app .pm-perm-matriz tbody{display:table-row-group!important}
#pm-config-app .pm-perm-matriz tr{display:table-row!important}
#pm-config-app .pm-perm-matriz th,#pm-config-app .pm-perm-matriz td{display:table-cell!important;padding:.5rem .375rem!important;margin:0!important;border-bottom:1px solid var(--pm-border)!important;vertical-align:middle!important}
#pm-config-app .pm-perm-col-rotulo{width:44%!important;text-align:left!important;font-size:.8125rem!important;color:var(--pm-muted)!important;font-weight:500!important}
#pm-config-app .pm-perm-col-grupo{text-align:center!important;font-size:.8125rem!important;font-weight:600!important;line-height:1.3!important}
#pm-config-app .pm-perm-grupo-nome{display:block!important;overflow-wrap:anywhere!important}
#pm-config-app .pm-perm-grupo-meta{display:block!important;color:var(--pm-muted)!important;font-size:.75rem!important;font-weight:400!important}
#pm-config-app .pm-perm-grupo-acoes{display:flex!important;flex-wrap:wrap!important;gap:.25rem!important;justify-content:center!important;margin:.375rem 0 0!important;padding:0!important}
#pm-config-app .pm-perm-mini{display:inline-flex!important;align-items:center!important;width:auto!important;height:auto!important;min-height:0!important;border:1px solid var(--pm-border)!important;border-radius:999px!important;background:var(--pm-card)!important;color:var(--pm-text)!important;font:inherit!important;font-size:.6875rem!important;font-weight:500!important;line-height:1.3!important;padding:.1875rem .5rem!important;margin:0!important;appearance:none!important;cursor:pointer!important;white-space:normal!important}
#pm-config-app .pm-perm-modulo-linha th{text-align:left!important;background:var(--pm-subtle)!important;font-weight:600!important;font-size:.875rem!important;padding:.4375rem .625rem!important;border-bottom:1px solid var(--pm-border)!important}
#pm-config-app .pm-perm-rotulo{text-align:left!important;font-weight:500!important;line-height:1.35!important;overflow-wrap:anywhere!important}
#pm-config-app .pm-perm-celula{text-align:center!important}
#pm-config-app .pm-perm-check-wrap{display:inline-flex!important;justify-content:center!important}
#pm-config-app .pm-perm-checkbox{width:1.25rem!important;height:1.25rem!important;min-height:0!important;padding:0!important;margin:0!important;appearance:auto!important;accent-color:var(--pm-primary)!important;cursor:pointer!important}
@media (max-width:639px){
  #pm-config-app .pm-perm-matriz{font-size:.875rem!important}
  #pm-config-app .pm-perm-col-rotulo{width:40%!important}
  #pm-config-app .pm-perm-matriz th,#pm-config-app .pm-perm-matriz td{padding:.4375rem .25rem!important}
  #pm-config-app .pm-perm-col-grupo{font-size:.75rem!important}
  #pm-config-app .pm-perm-mini{font-size:.625rem!important;padding:.25rem .4375rem!important}
}
#pm-config-app .pm-acao-lista{display:grid!important;gap:.5rem!important;list-style:none!important;margin:.75rem 0 0!important;padding:0!important}
#pm-config-app .pm-acao-lista li{display:flex!important;flex-wrap:wrap!important;gap:.75rem!important;align-items:center!important;justify-content:space-between!important;border:1px solid var(--pm-border)!important;border-radius:.625rem!important;padding:.625rem .75rem!important;margin:0!important;background:var(--pm-subtle)!important}
#pm-config-app .pm-acao-form{display:grid!important;gap:1rem!important;margin:.75rem 0 0!important;padding:0!important}
#pm-config-app .pm-acao-campos{display:grid!important;gap:1rem!important;margin:0!important;padding:0!important}
@media (min-width:640px){#pm-config-app .pm-acao-campos{grid-template-columns:repeat(auto-fit,minmax(min(220px,100%),1fr))!important}}
#pm-config-app .pm-acao-check{display:flex!important;flex-direction:row!important;align-items:center!important;gap:.5rem!important}
#pm-config-app .pm-wiki-corpo{font-size:.875rem!important;line-height:1.5!important}
#pm-config-app .pm-wiki-resumo{margin:0 0 .5rem!important}
#pm-config-app .pm-wiki-h{font-size:.9375rem!important;font-weight:700!important;margin:1rem 0 .375rem!important}
#pm-config-app .pm-wiki-caso{font-weight:600!important;margin:.625rem 0 .25rem!important}
#pm-config-app .pm-wiki-lista{margin:0 0 .5rem!important;padding:0 0 0 1.25rem!important}
#pm-config-app .pm-wiki-lista li{margin:0 0 .375rem!important;overflow-wrap:anywhere!important}
#pm-config-app .pm-wiki-galeria{display:grid!important;grid-template-columns:repeat(auto-fit,minmax(min(220px,100%),1fr))!important;gap:.75rem!important;margin:.75rem 0!important}
#pm-config-app .pm-wiki-figura{margin:0!important;padding:0!important}
#pm-config-app .pm-wiki-figura img{display:block!important;max-width:100%!important;height:auto!important;border:1px solid var(--pm-border)!important;border-radius:.625rem!important}
#pm-config-app .pm-wiki-figura figcaption{color:var(--pm-muted)!important;font-size:.75rem!important;margin:.375rem 0 0!important}
#pm-config-app .pm-previa{display:block!important;border-top:1px solid var(--pm-border)!important;margin:1.25rem 0 0!important;padding:1rem 0 0!important}
#pm-config-app .pm-rodape{font-size:.8125rem!important;text-align:center!important;margin:0!important;padding:0!important}
#pm-config-app .mt-1{margin-top:.25rem!important}#pm-config-app .mt-4{margin-top:1rem!important}#pm-config-app .mb-4{margin-bottom:1rem!important}
#pm-config-app .pm-meta.mt-4{margin-top:1rem!important}#pm-config-app .pm-meta.mb-4{margin-bottom:1rem!important}
@media (max-width:639px){
  #pm-config-app .pm-grupo-cabecalho{padding:.75rem!important;min-height:2.75rem!important}
  #pm-config-app .pm-secao-cabecalho{min-height:2.75rem!important}
  #pm-config-app .pm-grupo-corpo{padding:.625rem .75rem .75rem!important}
  #pm-config-app .pm-secao-corpo{padding:.75rem!important}
  #pm-config-app .pm-btn{height:2.75rem!important}
  #pm-config-app .pm-campo input[type=text],#pm-config-app .pm-campo input[type=password],#pm-config-app .pm-campo input[type=number],#pm-config-app .pm-campo select{min-height:2.75rem!important}
}
</style>
<?php
$alvoRolagem = $moduloPedido !== '' ? 'pm-mod-' . $moduloPedido
    : ($abaPedido === 'permissoes' ? 'pm-permissoes'
        : ($abaPedido === 'sobre' ? 'pm-sobre' : ''));
?>
<div id="pm-config-app" class="flex max-w-4xl flex-col gap-4 pt-2 pb-8"<?= $alvoRolagem !== '' ? ' data-pm-alvo="' . $h($alvoRolagem) . '"' : '' ?> data-pm-tutorial-tela="configuracoes" data-pm-tutorial-url="<?= $h(site_url('tutorial')) ?>">
  <header>
    <h1 class="pm-titulo font-display text-heading-xl text-text">Configurações do Painel <?= $botaoAjuda($ajudaCentral, 'Ajuda — como funciona a central de configurações') ?></h1>
  </header>

  <?php if (!empty($flash['texto'])): ?>
    <?= $alerta(in_array($flash['tipo'] ?? '', ['sucesso', 'aviso', 'erro'], true) ? $flash['tipo'] : 'aviso', (string)$flash['texto']) ?>
  <?php endif; ?>
  <div data-pm-cfg-mensagem hidden></div>

  <?php if (!empty($restrito)): ?>
    <section class="<?= $h($caixa) ?> pm-card">
      <h2 class="pm-h2 text-heading-sm text-text">Acesso restrito</h2>
      <p class="pm-meta mt-1 text-caption text-muted">Só administrador da base.</p>
    </section>
  <?php elseif (!empty($erroPainel)): ?>
    <?= $alerta('erro', 'Não foi possível falar com o Painel Master: ' . (string)$erroPainel) ?>
  <?php elseif (!$modulos): ?>
    <section class="<?= $h($caixa) ?> pm-card">
      <h2 class="pm-h2 text-heading-sm text-text">Nenhum módulo instalado</h2>
      <p class="pm-meta mt-1 text-caption text-muted">Instale um módulo pelo Painel Master.</p>
    </section>
  <?php else: ?>
    <?= $buscaUnica() ?>
    <div class="pm-grupos" data-pm-tour="cfg-lista">
    <?php foreach ($modulos as $modulo): ?>
      <?php
        [$secoes, $acoesPorSecao, $previasPorSecao] = $agruparModulo($modulo);
        $slugModulo = (string)($modulo['slug'] ?? '');
        $metaModulo = trim((string)($modulo['version'] ?? '')) !== ''
            ? 'v' . (string)$modulo['version'] : '';
        if (!$secoes) {
            $metaModulo = trim($metaModulo . ' · sem configurações', ' ·');
        }
        $moduloAberto = $slugAberto !== '' && $slugAberto === $slugModulo;
        // Seção que abre junto: a pedida (?aba=) ou a primeira.
        $secaoAberta = $moduloAberto
            ? (isset($secoes[$abaPedido]) ? $abaPedido : (array_key_first($secoes) ?? ''))
            : '';
      ?>
      <details class="pm-grupo" id="pm-mod-<?= $h($slugModulo) ?>" data-pm-grupo
               data-pm-modulo-slug="<?= $h($slugModulo) ?>"
               data-pm-busca-texto="<?= $h(($modulo['name'] ?? 'Módulo') . ' ' . $metaModulo) ?>"
               <?= $moduloAberto ? 'open' : '' ?>>
        <summary class="pm-grupo-cabecalho">
          <span class="pm-grupo-nome"><?= $h($modulo['name'] ?? 'Módulo') ?></span>
          <?php if ($metaModulo !== ''): ?><span class="pm-grupo-meta"><?= $h($metaModulo) ?></span><?php endif; ?>
          <span class="pm-alterado" data-pm-alterado hidden>alterado</span>
          <?= $botaoAjuda(is_array($modulo['ajuda'] ?? null) ? $modulo['ajuda'] : [], 'Ajuda — como funciona este módulo') ?>
        </summary>
        <div class="pm-grupo-corpo">
        <?php $pmWikiMod = is_array($modulo['wiki'] ?? null) ? $modulo['wiki'] : []; ?>
        <?php if ($pmWikiMod): ?>
          <details class="pm-secao pm-wiki" data-pm-secao
                   data-pm-busca-texto="<?= $h('Wiki manual ' . ($modulo['name'] ?? '') . ' ' . (string)($pmWikiMod['resumo'] ?? '')) ?>">
            <summary class="pm-secao-cabecalho"><span>📖 Wiki — como funciona</span></summary>
            <div class="pm-secao-corpo pm-wiki-corpo">
              <?php if (!empty($pmWikiMod['resumo'])): ?><p class="pm-wiki-resumo"><?= $h($pmWikiMod['resumo']) ?></p><?php endif; ?>
              <?php if (!empty($pmWikiMod['onde'])): ?><p class="pm-meta"><strong>Onde fica:</strong> <?= $h($pmWikiMod['onde']) ?></p><?php endif; ?>
              <?php $pmWikiImgs = !empty($pmWikiMod['imagens']) && is_array($pmWikiMod['imagens']) ? $pmWikiMod['imagens'] : (!empty($pmWikiMod['imagem_url']) ? [['url' => $pmWikiMod['imagem_url'], 'legenda' => $pmWikiMod['imagem_legenda'] ?? '']] : []); ?>
              <?php if ($pmWikiImgs): ?>
                <div class="pm-wiki-galeria">
                  <?php foreach ($pmWikiImgs as $pmWikiImg): ?>
                    <figure class="pm-wiki-figura">
                      <img src="<?= $h($pmWikiImg['url'] ?? '') ?>" alt="<?= $h($pmWikiImg['legenda'] ?? 'Tela do módulo') ?>" loading="lazy">
                      <figcaption><?= $h($pmWikiImg['legenda'] ?? '') ?> (modo escuro, marcações no que importa)</figcaption>
                    </figure>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
              <?php if (!empty($pmWikiMod['recursos'])): ?>
                <h3 class="pm-wiki-h">Recursos</h3>
                <ul class="pm-wiki-lista">
                  <?php foreach ((array)$pmWikiMod['recursos'] as $pmRec): ?>
                    <li><strong><?= $h($pmRec['titulo'] ?? '') ?>.</strong> <?= $h($pmRec['texto'] ?? '') ?></li>
                  <?php endforeach; ?>
                </ul>
              <?php endif; ?>
              <?php if (!empty($pmWikiMod['casos'])): ?>
                <h3 class="pm-wiki-h">Casos de uso</h3>
                <?php foreach ((array)$pmWikiMod['casos'] as $pmCaso): ?>
                  <p class="pm-wiki-caso"><?= $h($pmCaso['titulo'] ?? '') ?></p>
                  <ol class="pm-wiki-lista">
                    <?php foreach ((array)($pmCaso['passos'] ?? []) as $pmPasso): ?><li><?= $h((string)$pmPasso) ?></li><?php endforeach; ?>
                  </ol>
                <?php endforeach; ?>
              <?php endif; ?>
              <?php if (!empty($pmWikiMod['configuracoes'])): ?>
                <h3 class="pm-wiki-h">Configurações e permissões</h3>
                <ul class="pm-wiki-lista">
                  <?php foreach ((array)$pmWikiMod['configuracoes'] as $pmCfg): ?><li><?= $h((string)$pmCfg) ?></li><?php endforeach; ?>
                </ul>
              <?php endif; ?>
              <?php if (!empty($pmWikiMod['atencao'])): ?>
                <h3 class="pm-wiki-h">Atenção</h3>
                <ul class="pm-wiki-lista">
                  <?php foreach ((array)$pmWikiMod['atencao'] as $pmAt): ?><li><?= $h((string)$pmAt) ?></li><?php endforeach; ?>
                </ul>
              <?php endif; ?>
            </div>
          </details>
        <?php endif; ?>
        <?php if (!$secoes): ?>
          <p class="pm-meta text-caption text-muted">Sem configurações.</p>
        <?php endif; ?>
        <?php foreach ($secoes as $secaoNome => $campos): ?>
          <details class="pm-secao" data-pm-secao
                   data-pm-busca-texto="<?= $h($secaoNome) ?>"
                   <?= $secaoAberta === $secaoNome ? 'open' : '' ?>>
            <summary class="pm-secao-cabecalho">
              <span><?= $h($secaoNome) ?></span>
              <span class="pm-alterado" data-pm-alterado hidden>alterado</span>
            </summary>
            <div class="pm-secao-corpo">
        <?php foreach ((array)($acoesPorSecao[$secaoNome] ?? []) as $acao): ?>
          <div data-pm-acao-bloco data-pm-busca-texto="<?= $h($acao['label'] . ' ' . (string)($acao['description'] ?? '')) ?>">
            <h3 class="pm-h2 text-heading-sm text-text"<?= !empty($acao['description']) ? ' title="' . $h($acao['description']) . '"' : '' ?>><?= $h($acao['label']) ?></h3>
            <?php if (!empty($acao['aviso'])): ?>
              <div class="mt-4"><?= $alerta('aviso', (string)$acao['aviso']) ?></div>
            <?php endif; ?>
            <?php
              $urlAcao = site_url((string)$acao['route']);
              $paramsAcao = is_array($acao['params'] ?? null) ? $acao['params'] : [];
              $tokenUrl = !empty($acao['csrfTokenRoute']) ? site_url((string)$acao['csrfTokenRoute']) : '';
              $confirmAcao = trim((string)($acao['confirm'] ?? ''));
              $classeBotao = 'pm-btn' . (!empty($acao['primary']) ? '' : ' pm-btn-outline');
            ?>
            <?php if (is_array($acao['itens_resolvidos'] ?? null)): ?>
              <?php if (!$acao['itens_resolvidos']): ?>
                <p class="pm-meta mt-1 text-caption text-muted"><?= $h(!empty($acao['items']['emptyLabel']) ? $acao['items']['emptyLabel'] : 'Nenhum item cadastrado ainda.') ?></p>
              <?php else: ?>
                <ul class="pm-acao-lista">
                  <?php foreach ($acao['itens_resolvidos'] as $itemAcao): ?>
                    <?php $paramsItem = array_merge($paramsAcao, (array)($itemAcao['params'] ?? [])); ?>
                    <li><span><?= $h($itemAcao['rotulo'] ?? '') ?></span>
                      <?php if (($acao['method'] ?? 'GET') === 'POST'): ?>
                        <form method="post" action="<?= $h($urlAcao) ?>" data-pm-acao-form data-pm-csrf-name="<?= $h($csrfName) ?>"
                              <?= $tokenUrl !== '' ? 'data-pm-token-url="' . $h($tokenUrl) . '"' : '' ?>
                              <?= $confirmAcao !== '' ? 'data-pm-confirm="' . $h($confirmAcao) . '"' : '' ?>>
                          <input type="hidden" name="<?= $h($csrfName) ?>" value="<?= $h($csrfHash) ?>">
                          <?php foreach ($paramsItem as $pn => $pv): ?>
                            <input type="hidden" name="<?= $h($pn) ?>" value="<?= $h($pv) ?>">
                          <?php endforeach; ?>
                          <button type="submit" class="<?= $h($classeBotao) ?>"><?= $h($acao['label']) ?></button>
                        </form>
                      <?php else: ?>
                        <a class="<?= $h($classeBotao) ?>" href="<?= $h($urlAcao . ($paramsItem ? '?' . http_build_query($paramsItem) : '')) ?>"><?= $h($acao['label']) ?></a>
                      <?php endif; ?>
                    </li>
                  <?php endforeach; ?>
                </ul>
              <?php endif; ?>
            <?php elseif (!empty($acao['fields'])): ?>
              <form method="post" action="<?= $h($urlAcao) ?>" class="pm-acao-form" data-pm-acao-form data-pm-csrf-name="<?= $h($csrfName) ?>"
                    <?= $tokenUrl !== '' ? 'data-pm-token-url="' . $h($tokenUrl) . '"' : '' ?>
                    <?= $confirmAcao !== '' ? 'data-pm-confirm="' . $h($confirmAcao) . '"' : '' ?>>
                <input type="hidden" name="<?= $h($csrfName) ?>" value="<?= $h($csrfHash) ?>">
                <?php foreach ($paramsAcao as $pn => $pv): ?>
                  <input type="hidden" name="<?= $h($pn) ?>" value="<?= $h($pv) ?>">
                <?php endforeach; ?>
                <div class="pm-acao-campos">
                  <?php foreach ($acao['fields'] as $campoAcao): ?>
                    <?php $idAcao = 'pm-acao-' . preg_replace('/[^A-Za-z0-9_-]/', '-', (string)$modulo['slug'] . '-' . (string)$acao['id'] . '-' . (string)$campoAcao['name']); ?>
                    <?php if (($campoAcao['type'] ?? 'text') === 'checkbox'): ?>
                      <label class="pm-acao-campo pm-acao-check" for="<?= $h($idAcao) ?>">
                        <input type="checkbox" id="<?= $h($idAcao) ?>" name="<?= $h($campoAcao['name']) ?>" value="1"
                          <?= !empty($campoAcao['checked']) ? 'checked' : '' ?>>
                        <span><?= $h($campoAcao['label']) ?></span>
                      </label>
                    <?php elseif (($campoAcao['type'] ?? 'text') === 'select'): ?>
                      <label class="pm-acao-campo" for="<?= $h($idAcao) ?>"><?= $h($campoAcao['label']) ?>
                        <select id="<?= $h($idAcao) ?>" name="<?= $h($campoAcao['name']) ?>" <?= !empty($campoAcao['required']) ? 'required' : '' ?>>
                          <?php foreach ((array)($campoAcao['options'] ?? []) as $opcaoAcao): ?>
                            <option value="<?= $h($opcaoAcao['value'] ?? '') ?>"><?= $h($opcaoAcao['label'] ?? $opcaoAcao['value'] ?? '') ?></option>
                          <?php endforeach; ?>
                        </select>
                      </label>
                    <?php else: ?>
                      <label class="pm-acao-campo" for="<?= $h($idAcao) ?>"><?= $h($campoAcao['label']) ?>
                        <?php $tipoAcao = in_array(($campoAcao['type'] ?? 'text'), ['number', 'password'], true) ? $campoAcao['type'] : 'text'; ?>
                        <input type="<?= $h($tipoAcao) ?>"
                          id="<?= $h($idAcao) ?>" name="<?= $h($campoAcao['name']) ?>"
                          placeholder="<?= $h($campoAcao['placeholder'] ?? '') ?>"
                          <?= !empty($campoAcao['required']) ? 'required' : '' ?>
                          autocomplete="<?= $tipoAcao === 'password' ? 'new-password' : 'off' ?>">
                      </label>
                    <?php endif; ?>
                  <?php endforeach; ?>
                </div>
                <div class="pm-acoes"><button type="submit" class="<?= $h($classeBotao) ?>"><?= $h($acao['label']) ?></button></div>
              </form>
            <?php elseif (($acao['method'] ?? 'GET') === 'POST'): ?>
              <form method="post" action="<?= $h($urlAcao) ?>" class="pm-acao-form" data-pm-acao-form data-pm-csrf-name="<?= $h($csrfName) ?>"
                    <?= $tokenUrl !== '' ? 'data-pm-token-url="' . $h($tokenUrl) . '"' : '' ?>
                    <?= $confirmAcao !== '' ? 'data-pm-confirm="' . $h($confirmAcao) . '"' : '' ?>>
                <input type="hidden" name="<?= $h($csrfName) ?>" value="<?= $h($csrfHash) ?>">
                <?php foreach ($paramsAcao as $pn => $pv): ?>
                  <input type="hidden" name="<?= $h($pn) ?>" value="<?= $h($pv) ?>">
                <?php endforeach; ?>
                <div class="pm-acoes"><button type="submit" class="<?= $h($classeBotao) ?>"><?= $h($acao['label']) ?></button></div>
              </form>
            <?php else: ?>
              <div class="pm-acoes pm-acoes-esquerda">
                <a class="<?= $h($classeBotao) ?>" href="<?= $h($urlAcao . ($paramsAcao ? '?' . http_build_query($paramsAcao) : '')) ?>"><?= $h($acao['label']) ?></a>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
            <?php if ($campos): ?>
              <form method="post" action="<?= $h(site_url('painel_configuracoes/salvar')) ?>" novalidate class="pm-form flex flex-col gap-4" data-pm-salvar-form data-pm-rotulo="<?= $h(($modulo['name'] ?? 'Módulo') . ' — ' . $secaoNome) ?>" data-pm-csrf-name="<?= $h($csrfName) ?>" data-pm-token-url="<?= $h(site_url('painel_configuracoes/ajax_estado')) ?>"<?= function_exists('js_module') ? ' ' . js_module('formulario/padrao') : '' ?>>
                <input type="hidden" name="<?= $h($csrfName) ?>" value="<?= $h($csrfHash) ?>">
                <input type="hidden" name="modulo" value="<?= $h($slugModulo) ?>">
                <input type="hidden" name="secao" value="<?= $h($secaoNome) ?>">
                <div class="pm-campos grid gap-5 sm:grid-cols-2">
                  <?php foreach ($campos as $campo): ?>
                    <?= $campoHtml($campo, $slugModulo) ?>
                  <?php endforeach; ?>
                </div>
              <?php foreach ((array)($previasPorSecao[$secaoNome] ?? []) as $previa): ?>
                <div class="pm-previa" data-pm-previa-bloco data-pm-busca-texto="<?= $h($previa['label'] . ' ' . (string)($previa['description'] ?? '')) ?>">
                  <h3 class="pm-h2 text-heading-sm text-text"<?= !empty($previa['description']) ? ' title="' . $h($previa['description']) . '"' : '' ?>><?= $h($previa['label']) ?></h3>
                  <div class="pm-previa-corpo">
                    <div<?= !empty($previa['rootId']) ? ' id="' . $h($previa['rootId']) . '"' : '' ?>
                      <?= !empty($previa['rootClass']) ? 'class="' . $h($previa['rootClass']) . '"' : '' ?>
                      data-csrf-name="<?= $h($csrfName) ?>" data-csrf-hash="<?= $h($csrfHash) ?>"
                      <?php foreach ((array)($previa['data'] ?? []) as $dk => $dv): ?>
                        data-<?= $h($dk) ?>="<?= $h(str_starts_with((string)$dk, 'url-') ? site_url((string)$dv) : $dv) ?>"
                      <?php endforeach; ?>>
                      <div id="<?= $h($previa['containerId']) ?>"></div>
                    </div>
                  </div>
                  <?php if (!empty($previa['assetCss'])): ?>
                    <link rel="stylesheet" href="<?= $h(base_url((string)$previa['assetCss'])) ?>?v=<?= $h($modulo['version'] ?? '1') ?>">
                  <?php endif; ?>
                  <script src="<?= $h(base_url((string)$previa['assetJs'])) ?>?v=<?= $h($modulo['version'] ?? '1') ?>" defer></script>
                </div>
              <?php endforeach; ?>
                <div class="pm-acoes flex justify-end">
                  <?= $botaoSalvar() ?>
                </div>
              </form>
            <?php else: ?>
              <?php foreach ((array)($previasPorSecao[$secaoNome] ?? []) as $previa): ?>
                <div class="pm-previa" data-pm-previa-bloco data-pm-busca-texto="<?= $h($previa['label'] . ' ' . (string)($previa['description'] ?? '')) ?>">
                  <h3 class="pm-h2 text-heading-sm text-text"<?= !empty($previa['description']) ? ' title="' . $h($previa['description']) . '"' : '' ?>><?= $h($previa['label']) ?></h3>
                  <div class="pm-previa-corpo">
                    <div<?= !empty($previa['rootId']) ? ' id="' . $h($previa['rootId']) . '"' : '' ?>
                      <?= !empty($previa['rootClass']) ? 'class="' . $h($previa['rootClass']) . '"' : '' ?>
                      data-csrf-name="<?= $h($csrfName) ?>" data-csrf-hash="<?= $h($csrfHash) ?>"
                      <?php foreach ((array)($previa['data'] ?? []) as $dk => $dv): ?>
                        data-<?= $h($dk) ?>="<?= $h(str_starts_with((string)$dk, 'url-') ? site_url((string)$dv) : $dv) ?>"
                      <?php endforeach; ?>>
                      <div id="<?= $h($previa['containerId']) ?>"></div>
                    </div>
                  </div>
                  <?php if (!empty($previa['assetCss'])): ?>
                    <link rel="stylesheet" href="<?= $h(base_url((string)$previa['assetCss'])) ?>?v=<?= $h($modulo['version'] ?? '1') ?>">
                  <?php endif; ?>
                  <script src="<?= $h(base_url((string)$previa['assetJs'])) ?>?v=<?= $h($modulo['version'] ?? '1') ?>" defer></script>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
            </div>
          </details>
        <?php endforeach; ?>
        </div>
      </details>
    <?php endforeach; ?>
    <details class="pm-grupo" id="pm-permissoes" data-pm-grupo data-pm-grupo-permissoes
             data-pm-busca-texto="Permissões dos módulos por grupo" data-pm-tour="cfg-permissoes"
             <?= $abaPedido === 'permissoes' ? 'open' : '' ?>>
      <summary class="pm-grupo-cabecalho">
        <span class="pm-grupo-nome">Permissões dos módulos</span>
        <span class="pm-grupo-meta">por grupo</span>
        <span class="pm-alterado" data-pm-alterado hidden>alterado</span>
      </summary>
      <div class="pm-grupo-corpo">
      <?php if (!empty($permissoesErro)): ?>
        <div class="mt-4"><?= $alerta('erro', 'Permissões indisponíveis: ' . (string)$permissoesErro) ?></div>
      <?php elseif (!empty($permissoes['grupos'])): ?>
        <?php
          // Matriz compacta grupo×permissão (padrão da tela nativa de
          // permissões da base: tabela de módulos × ações), sem lista
          // sem fim e sem rolagem lateral: linhas = permissões
          // agrupadas por módulo, colunas = grupos, um Salvar só.
          $codigosPorModulo = [];
          foreach (($permissoes['codigos'] ?? []) as $codigo) {
              $chaveModulo = (string)($codigo['slug'] ?? $codigo['module'] ?? '');
              $codigosPorModulo[$chaveModulo]['nome'] = (string)($codigo['module'] ?? 'Módulo');
              $codigosPorModulo[$chaveModulo]['codigos'][] = $codigo;
          }
          $totalCodigos = count((array)($permissoes['codigos'] ?? []));
          $gruposPerm = (array)$permissoes['grupos'];
        ?>
        <form method="post" action="<?= $h(site_url('painel_configuracoes/salvar_permissoes')) ?>"
              id="pm-perm-form" data-pm-salvar-form data-pm-rotulo="Permissões dos módulos" data-pm-csrf-name="<?= $h($csrfName) ?>"
              data-pm-token-url="<?= $h(site_url('painel_configuracoes/ajax_estado')) ?>">
          <input type="hidden" name="<?= $h($csrfName) ?>" value="<?= $h($csrfHash) ?>">
          <?php foreach ($gruposPerm as $grupo): ?>
            <input type="hidden" name="grupos[]" value="<?= (int)$grupo['id'] ?>">
          <?php endforeach; ?>
          <div class="pm-perm-matriz-wrap">
            <table class="pm-perm-matriz">
              <caption class="pm-sr">Permissões de todos os módulos por grupo</caption>
              <thead>
                <tr>
                  <th scope="col" class="pm-perm-col-rotulo">Permissão</th>
                  <?php foreach ($gruposPerm as $grupo): ?>
                    <?php $liberadas = !empty($grupo['admin']) ? $totalCodigos : count((array)($grupo['codigos'] ?? [])); ?>
                    <th scope="col" class="pm-perm-col-grupo">
                      <span class="pm-perm-grupo-nome"><?= $h($grupo['nome']) ?></span>
                      <span class="pm-perm-grupo-meta" data-pm-perm-contador="<?= (int)$grupo['id'] ?>"><?= $liberadas ?> de <?= $totalCodigos ?></span>
                      <?php if (!empty($grupo['admin'])): ?>
                        <span class="pm-perm-grupo-meta">administrador</span>
                      <?php elseif ((int)($grupo['situacao'] ?? 1) !== 1): ?>
                        <span class="pm-perm-grupo-meta">grupo desativado</span>
                      <?php endif; ?>
                      <?php if (empty($grupo['admin'])): ?>
                        <span class="pm-perm-grupo-acoes">
                          <button type="button" class="pm-perm-mini" data-pm-perm-tudo="1" data-pm-perm-grupo-id="<?= (int)$grupo['id'] ?>">Marcar tudo</button>
                          <button type="button" class="pm-perm-mini" data-pm-perm-tudo="0" data-pm-perm-grupo-id="<?= (int)$grupo['id'] ?>">Desmarcar</button>
                        </span>
                      <?php endif; ?>
                    </th>
                  <?php endforeach; ?>
                </tr>
              </thead>
              <tbody>
              <?php foreach ($codigosPorModulo as $moduloPerm): ?>
                <tr class="pm-perm-modulo-linha" data-pm-perm-modulo data-pm-busca-texto="<?= $h($moduloPerm['nome']) ?>">
                  <th scope="rowgroup" colspan="<?= count($gruposPerm) + 1 ?>">
                    <button type="button" class="pm-perm-modulo-btn" data-pm-perm-modulo-btn aria-expanded="true"><?= $h($moduloPerm['nome']) ?></button>
                    <span class="pm-grupo-meta">(<?= count($moduloPerm['codigos']) ?>)</span>
                  </th>
                </tr>
                <?php foreach ($moduloPerm['codigos'] as $codigo): ?>
                  <?php $descricao = trim((string)($codigo['description'] ?? '')); ?>
                  <tr data-pm-perm-item data-pm-busca-texto="<?= $h($codigo['label'] . ' ' . $descricao . ' ' . $moduloPerm['nome']) ?>">
                    <th scope="row" class="pm-perm-rotulo"<?= $descricao !== '' ? ' title="' . $h($descricao) . '"' : '' ?>><?= $h($codigo['label']) ?></th>
                    <?php foreach ($gruposPerm as $grupo): ?>
                      <?php $marcado = !empty($grupo['admin']) || in_array($codigo['code'], (array)($grupo['codigos'] ?? []), true); ?>
                      <td class="pm-perm-celula">
                      <?php if ($usaNativo): ?>
                        <span class="pm-perm-check-wrap" data-pm-perm-check-wrap="<?= (int)$grupo['id'] ?>">
                        <?= component('checkbox', [
                            'name' => 'codigos[' . (int)$grupo['id'] . '][]',
                            'id' => 'pm-perm-' . (int)$grupo['id'] . '-' . preg_replace('/[^A-Za-z0-9_-]/', '-', (string)$codigo['code']),
                            'value' => (string)$codigo['code'],
                            'label' => (string)$codigo['label'] . ' — ' . (string)$grupo['nome'],
                            'checked' => $marcado,
                            'disabled' => !empty($grupo['admin']),
                            'class' => '[&>span:last-child]:sr-only',
                        ]) ?>
                        </span>
                      <?php else: ?>
                        <input type="checkbox" class="pm-perm-checkbox" name="codigos[<?= (int)$grupo['id'] ?>][]"
                          value="<?= $h($codigo['code']) ?>" data-pm-perm-check="<?= (int)$grupo['id'] ?>"
                          aria-label="<?= $h($codigo['label'] . ' — ' . $grupo['nome']) ?>"
                          <?= $marcado ? 'checked' : '' ?><?= !empty($grupo['admin']) ? ' disabled' : '' ?>>
                      <?php endif; ?>
                      </td>
                    <?php endforeach; ?>
                  </tr>
                <?php endforeach; ?>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <p class="pm-meta mt-4 text-caption text-muted" data-pm-perm-vazio hidden>Nenhuma permissão encontrada para essa busca.</p>
          <div class="pm-acoes flex justify-end">
            <?= $botaoSalvar() ?>
          </div>
        </form>
      <?php else: ?>
        <p class="pm-meta mt-1 text-caption text-muted">Nenhum grupo de permissão encontrado nesta base.</p>
      <?php endif; ?>
      </div>
    </details>

    <details class="pm-grupo" id="pm-sobre" data-pm-grupo
             data-pm-busca-texto="Sobre Painel Master GitHub licença MIT"
             <?= $abaPedido === 'sobre' ? 'open' : '' ?>>
      <summary class="pm-grupo-cabecalho">
        <span class="pm-grupo-nome">Sobre — Painel Master</span>
      </summary>
      <div class="pm-grupo-corpo">
        <p class="pm-meta text-caption text-muted">© <?= date('Y') ?> Edgar Meireles · Licença MIT ·
          <a href="https://github.com/ICCodeLib/-Map-OS---Painel-Extra" target="_blank" rel="noopener">GitHub do projeto</a></p>
      </div>
    </details>
    </div>
    <div class="pm-barra-salvar" data-pm-barra-salvar hidden>
      <span class="pm-meta" data-pm-salvar-tudo-meta></span>
      <button type="button" class="pm-btn" data-pm-salvar-tudo disabled>Salvar tudo</button>
    </div>
  <?php endif; ?>

  <?php if (!empty($restrito) || !empty($erroPainel) || !$modulos): ?>
  <section class="<?= $h($caixa) ?> pm-card" id="pm-sobre" aria-label="Sobre o Painel Master">
    <h2 class="pm-h2 text-heading-sm text-text">Sobre — Painel Master</h2>
    <p class="pm-meta mt-1 text-caption text-muted">© <?= date('Y') ?> Edgar Meireles · Licença MIT ·
      <a href="https://github.com/ICCodeLib/-Map-OS---Painel-Extra" target="_blank" rel="noopener">GitHub do projeto</a></p>
  </section>
  <?php endif; ?>
  <p class="pm-rodape">
    <?php if (!empty($pmInfo['conectado'])): ?>
      Integração extra via Painel Master · Painel v<?= $h($pmInfo['painel_versao']) ?> · Central de configurações (Core)
    <?php else: ?>
      Sem conexão com o Painel · Integração extra via Painel Master · Central de configurações (Core)
    <?php endif; ?>
    · © <?= date('Y') ?> Edgar Meireles · <a href="https://github.com/ICCodeLib/-Map-OS---Painel-Extra" target="_blank" rel="noopener">GitHub</a>
  </p>
</div>
<link rel="stylesheet" href="<?= $h(base_url('assets/css/pm_ajuda.css')) ?>?v=<?= $h(defined('APPPATH') && is_file(APPPATH . '../assets/css/pm_ajuda.css') ? (string)filemtime(APPPATH . '../assets/css/pm_ajuda.css') : '1') ?>">
<script src="<?= $h(base_url('assets/js/pm_ajuda.js')) ?>?v=<?= $h(defined('APPPATH') && is_file(APPPATH . '../assets/js/pm_ajuda.js') ? (string)filemtime(APPPATH . '../assets/js/pm_ajuda.js') : '1') ?>" defer></script>
<script src="<?= $h(base_url('assets/js/pm_painel_configuracoes.js')) ?>?v=<?= $h(defined('APPPATH') && is_file(APPPATH . '../assets/js/pm_painel_configuracoes.js') ? (string)filemtime(APPPATH . '../assets/js/pm_painel_configuracoes.js') : '1') ?>" defer></script>
<link rel="stylesheet" href="<?= $h(base_url('assets/css/pm_tutorial.css')) ?>?v=<?= $h(defined('APPPATH') && is_file(APPPATH . '../assets/css/pm_tutorial.css') ? (string)filemtime(APPPATH . '../assets/css/pm_tutorial.css') : '1') ?>">
<script src="<?= $h(base_url('assets/js/pm_tutorial.js')) ?>?v=<?= $h(defined('APPPATH') && is_file(APPPATH . '../assets/js/pm_tutorial.js') ? (string)filemtime(APPPATH . '../assets/js/pm_tutorial.js') : '1') ?>" defer></script>
PM_CENTRAL_VIEW;
    return str_replace('/*__PM_AJUDA_CSS__*/', painelAjudaCssSource(), $fonte);
}

/** JS de busca da central (implantado em assets/js/ da base; CSP script-src 'self'). */
function painelConfigCentralJsSource(): string {
    return <<<'PM_CENTRAL_JS'
/**
 * Busca da central de configurações do Painel Master (Core).
 * Implantado na base em assets/js/pm_painel_configuracoes.js porque a
 * CSP da base é script-src 'self' (script inline é bloqueado).
 * Tela única agrupada por módulo (Edgar, 2026-12-12): busca única
 * filtra módulos/seções/campos/permissões só escondendo elementos
 * e abrindo os grupos que casam — nenhum campo sai do formulário,
 * então salvar continua enviando tudo (campo/permissão escondida
 * pela busca não é removida). Salvar por seção/permissões e
 * "Salvar tudo" (só formulários alterados) pela fila única de
 * POSTs. Sem este JS, as caixas de busca nem aparecem e os grupos
 * <details> + POST clássico continuam funcionando.
 */
(function () {
    'use strict';

    function norm(texto) {
        return String(texto || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    }
    function casa(texto, consulta) {
        return !consulta || norm(texto).indexOf(norm(consulta)) !== -1;
    }
    if (typeof module !== 'undefined' && module.exports) {
        module.exports = { norm: norm, casa: casa };
    }
    if (typeof document === 'undefined') return;

    function mostrar(el, visivel) {
        // Atributo, não display via CSSOM: o CSS de reforço da central
        // usa display !important (reset da base) e venceria o CSSOM.
        if (visivel) { el.removeAttribute('data-pm-oculto'); }
        else { el.setAttribute('data-pm-oculto', '1'); }
    }

    function iniciar() {
        var raiz = document.getElementById('pm-config-app');
        if (!raiz) return;

        // Salvar (seções, permissões e ações da central) sem 403 cru
        // (bug do Edgar; guia itens 58/60): o CSRF da base regenera a
        // cada POST, então token velho (outra aba, outro salvar,
        // ação anterior) caía em 403 HTML. Padrão provado: fila
        // única de POSTs (nunca em paralelo disputando o token),
        // token renovado do cookie e da rota de estado/resposta,
        // parse seguro (nunca r.json() direto), retentativa
        // automática UMA vez em 403 sem JSON e mensagem amigável
        // com diagnóstico. Sem JS, o POST clássico continua valendo.
        // Estado compartilhado entre trocas de conteúdo (a fila de
        // POSTs não pode resetar ao navegar sem recarregar).
        var estado = window.__pmCentralEstado
            || (window.__pmCentralEstado = { fila: Promise.resolve(), navegando: false });
        function enfileirar(fn) {
            estado.fila = estado.fila.then(fn, fn);
            return estado.fila;
        }
        function mensagem(tipo, texto) {
            var caixa = raiz.querySelector('[data-pm-cfg-mensagem]');
            if (!caixa) return;
            caixa.className = 'pm-msg pm-msg-' + tipo;
            caixa.setAttribute('role', tipo === 'sucesso' ? 'status' : 'alert');
            caixa.textContent = texto;
            caixa.hidden = false;
            caixa.scrollIntoView({ block: 'nearest' });
        }
        function tokenDoCookie() {
            var meta = document.querySelector('meta[name="csrf-cookie-name"]');
            var nome = meta ? meta.getAttribute('content') : '';
            if (!nome) return '';
            var partes = String(document.cookie || '').split(';');
            for (var i = 0; i < partes.length; i++) {
                var p = partes[i].trim();
                if (p.indexOf(nome + '=') === 0) {
                    try { return decodeURIComponent(p.slice(nome.length + 1)); }
                    catch (e) { return p.slice(nome.length + 1); }
                }
            }
            return '';
        }
        function aplicarToken(hash) {
            if (!hash) return;
            raiz.querySelectorAll('form[data-pm-csrf-name]').forEach(function (f) {
                var nome = f.getAttribute('data-pm-csrf-name');
                f.querySelectorAll('input[type="hidden"]').forEach(function (i) {
                    if (i.name === nome) i.value = hash;
                });
            });
        }
        function renovarToken(form) {
            aplicarToken(tokenDoCookie());
            var tokenUrl = form.getAttribute('data-pm-token-url');
            if (!tokenUrl) return Promise.resolve();
            return fetch(tokenUrl, { credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
                .then(function (resp) { return resp.text(); })
                .then(function (texto) {
                    var json = null;
                    try { json = JSON.parse(texto); } catch (e) { /* sem JSON: fica o cookie */ }
                    if (json && json.csrf_hash) aplicarToken(json.csrf_hash);
                    else aplicarToken(tokenDoCookie());
                }).catch(function () { aplicarToken(tokenDoCookie()); });
        }
        function postUmaVez(form, manual) {
            aplicarToken(tokenDoCookie());
            var dados = new FormData(form);
            return fetch(form.action, {
                method: 'POST', credentials: 'same-origin', body: dados,
                redirect: manual ? 'manual' : 'follow',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            }).then(function (resp) {
                return resp.text().catch(function () { return ''; }).then(function (texto) {
                    var json = null;
                    try { json = texto ? JSON.parse(texto) : null; } catch (e) { json = null; }
                    if (json && json.csrf_hash) aplicarToken(json.csrf_hash);
                    else aplicarToken(tokenDoCookie());
                    return { status: resp.status, tipo: resp.type, json: json };
                });
            });
        }
        // POST com retentativa: 403 sem JSON = token velho/sessão;
        // renova e repete uma vez. Devolve {status, json} ou null
        // (mensagem amigável já exibida).
        function postComRetentativa(form, manual, rotulo) {
            return postUmaVez(form, manual).then(function (r) {
                if (r.status !== 403 || r.json) return r;
                return renovarToken(form).then(function () {
                    return postUmaVez(form, manual);
                }).then(function (r2) {
                    if (r2.status === 403 && !r2.json) {
                        mensagem('erro', 'Não foi possível ' + rotulo + ': a sessão/token de '
                            + 'segurança expirou e a retentativa também foi recusada (HTTP 403 em '
                            + form.action + '). Recarregue a página, confira se continua logado '
                            + 'como administrador e tente de novo.');
                        return null;
                    }
                    return r2;
                });
            }).catch(function () {
                mensagem('erro', 'Não foi possível ' + rotulo + ': falha de conexão com a base ('
                    + form.action + '). Confira a rede e tente de novo.');
                return null;
            });
        }
        function comBotao(form, fn) {
            var btn = form.querySelector('button[type="submit"]');
            var htmlBtn = btn ? btn.innerHTML : '';
            if (btn) { btn.disabled = true; btn.setAttribute('aria-busy', 'true'); }
            return fn().then(function (r) {
                if (btn) { btn.disabled = false; btn.removeAttribute('aria-busy'); btn.innerHTML = htmlBtn; }
                return r;
            }, function (e) {
                if (btn) { btn.disabled = false; btn.removeAttribute('aria-busy'); btn.innerHTML = htmlBtn; }
                throw e;
            });
        }

        // ---- Alterado (dirty) por formulário ----
        // Fotografia dos valores ao abrir; CSRF fora da conta (ele
        // renova a cada POST e marcaria tudo como alterado).
        function fotografia(form) {
            var partes = [];
            new FormData(form).forEach(function (valor, nome) {
                if (nome !== form.getAttribute('data-pm-csrf-name')) {
                    partes.push(nome + '=' + valor);
                }
            });
            return partes.join('&');
        }
        function formulariosSalvar() {
            return Array.prototype.slice.call(
                raiz.querySelectorAll('form[data-pm-salvar-form]'));
        }
        function formAlterado(form) {
            return form.__pmFotografia !== undefined
                && fotografia(form) !== form.__pmFotografia;
        }
        function atualizarAlterados() {
            var alterados = 0;
            formulariosSalvar().forEach(function (form) {
                var sujo = formAlterado(form);
                if (sujo) alterados++;
                var secao = form.closest('[data-pm-secao]');
                if (secao) {
                    var marcaSecao = secao.querySelector(':scope > summary [data-pm-alterado]');
                    if (marcaSecao) marcaSecao.hidden = !sujo;
                }
            });
            raiz.querySelectorAll('[data-pm-grupo]').forEach(function (grupo) {
                var marca = grupo.querySelector(':scope > summary [data-pm-alterado]');
                if (!marca) return;
                var sujo = false;
                grupo.querySelectorAll('form[data-pm-salvar-form]').forEach(function (f) {
                    if (formAlterado(f)) sujo = true;
                });
                marca.hidden = !sujo;
            });
            var btnTudo = raiz.querySelector('[data-pm-salvar-tudo]');
            var metaTudo = raiz.querySelector('[data-pm-salvar-tudo-meta]');
            if (btnTudo) btnTudo.disabled = alterados === 0;
            if (metaTudo) {
                metaTudo.textContent = alterados === 0 ? ''
                    : alterados === 1 ? '1 parte alterada'
                    : alterados + ' partes alteradas';
            }
            return alterados;
        }
        formulariosSalvar().forEach(function (form) {
            if (form.__pmFotografia === undefined) {
                form.__pmFotografia = fotografia(form);
            }
        });
        if (!raiz.dataset.pmDirtyLigado) {
            raiz.dataset.pmDirtyLigado = '1';
            var aoMexer = function (ev) {
                if (ev.target && ev.target.closest
                        && ev.target.closest('form[data-pm-salvar-form]')) {
                    atualizarAlterados();
                }
            };
            raiz.addEventListener('input', aoMexer);
            raiz.addEventListener('change', aoMexer);
            // Botão "?" dentro do <summary> não abre/fecha o grupo.
            raiz.addEventListener('click', function (ev) {
                if (ev.target.closest && ev.target.closest('summary [data-pm-ajuda]')) {
                    ev.preventDefault();
                }
            });
        }
        atualizarAlterados();

        // Salvar um formulário (seção ou permissões): devolve
        // {ok, tipo, mensagem} sem mostrar nada — quem chama decide
        // (Salvar da seção mostra direto; Salvar tudo resume).
        function salvarForm(form) {
            return comBotao(form, function () {
                return postComRetentativa(form, false, 'salvar');
            }).then(function (r) {
                if (!r) return { ok: false, tipo: 'erro', mensagem: '' };
                if (r.json && r.json.mensagem) {
                    var ok = r.json.tipo !== 'erro' && r.json.ok !== false;
                    if (ok) form.__pmFotografia = fotografia(form);
                    return { ok: ok, tipo: r.json.tipo || (ok ? 'sucesso' : 'erro'),
                        mensagem: r.json.mensagem };
                }
                return { ok: false, tipo: 'erro',
                    mensagem: 'resposta inesperada da base (HTTP ' + r.status
                        + ' em ' + form.action + ')' };
            });
        }
        raiz.querySelectorAll('form[data-pm-salvar-form]').forEach(function (form) {
            if (form.dataset.pmLigado) return;
            form.dataset.pmLigado = '1';
            form.addEventListener('submit', function (ev) {
                ev.preventDefault();
                enfileirar(function () {
                    return salvarForm(form).then(function (r) {
                        if (r.mensagem) mensagem(r.tipo, r.mensagem);
                        atualizarAlterados();
                    });
                });
            });
        });

        // Salvar tudo (fixo embaixo): só os formulários alterados,
        // em sequência pela fila única, mensagem final resumida.
        var barraSalvar = raiz.querySelector('[data-pm-barra-salvar]');
        if (barraSalvar) barraSalvar.hidden = false;
        var btnSalvarTudo = raiz.querySelector('[data-pm-salvar-tudo]');
        if (btnSalvarTudo && !btnSalvarTudo.dataset.pmLigado) {
            btnSalvarTudo.dataset.pmLigado = '1';
            btnSalvarTudo.addEventListener('click', function () {
                var sujos = formulariosSalvar().filter(formAlterado);
                if (!sujos.length) return;
                var rotuloBtn = btnSalvarTudo.textContent;
                btnSalvarTudo.disabled = true;
                btnSalvarTudo.textContent = 'Salvando…';
                enfileirar(function () {
                    var salvos = [];
                    var falhas = [];
                    var cadeia = Promise.resolve();
                    sujos.forEach(function (form) {
                        cadeia = cadeia.then(function () {
                            return salvarForm(form).then(function (r) {
                                var nome = form.getAttribute('data-pm-rotulo') || 'configurações';
                                if (r.ok) salvos.push(nome);
                                else falhas.push(nome + (r.mensagem ? ': ' + r.mensagem : ''));
                                atualizarAlterados();
                            });
                        });
                    });
                    return cadeia.then(function () {
                        btnSalvarTudo.textContent = rotuloBtn;
                        atualizarAlterados();
                        if (!falhas.length) {
                            mensagem('sucesso', 'Salvo: ' + salvos.join('; ') + '.');
                        } else if (salvos.length) {
                            mensagem('aviso', 'Salvo: ' + salvos.join('; ')
                                + '. Não salvou: ' + falhas.join('; ') + '.');
                        } else {
                            mensagem('erro', 'Não foi possível salvar: '
                                + falhas.join('; ') + '.');
                        }
                    });
                });
            });
        }

        // Ações da central (centralActions POST): redirect manual —
        // 3xx/opaqueredirect = sucesso (recarrega p/ mostrar o flash
        // e a lista atualizada); 403 sem JSON renova e repete.
        // Ações GET (baixar instalador) não têm CSRF e seguem normais.
        raiz.querySelectorAll('form[data-pm-acao-form]').forEach(function (form) {
            if (form.dataset.pmLigado) return;
            form.dataset.pmLigado = '1';
            form.addEventListener('submit', function (ev) {
                var confirmar = form.getAttribute('data-pm-confirm');
                if (confirmar && !window.confirm(confirmar)) { ev.preventDefault(); return; }
                if ((form.method || 'get').toLowerCase() !== 'post') return;
                ev.preventDefault();
                enfileirar(function () {
                    return comBotao(form, function () {
                        return renovarToken(form).then(function () {
                            return postComRetentativa(form, true, 'executar a ação');
                        });
                    }).then(function (r) {
                        if (!r) return;
                        if (r.tipo === 'opaqueredirect' || (r.status >= 300 && r.status < 400)) {
                            navegar(window.location.href, false);
                            return;
                        }
                        if (r.json && (r.json.mensagem || r.json.error)) {
                            mensagem(r.json.ok ? 'sucesso' : 'erro',
                                r.json.mensagem || r.json.error);
                            return;
                        }
                        if (r.status >= 200 && r.status < 300) { navegar(window.location.href, false); return; }
                        mensagem('erro', 'Não foi possível executar a ação: resposta inesperada '
                            + 'da base (HTTP ' + r.status + ' em ' + form.action + '). Recarregue '
                            + 'a página e tente de novo.');
                    });
                });
            });
        });
        raiz.querySelectorAll('[data-pm-busca-wrap]').forEach(function (wrap) {
            wrap.hidden = false;
        });

        // Matriz única de permissões: marcar/desmarcar tudo por
        // coluna (grupo), contador "x de y" ao vivo e módulo
        // recolhível pela linha-cabeçalho (some só da vista; as
        // caixas continuam no formulário).
        var permForm = raiz.querySelector('#pm-perm-form');
        function aplicarRecolhidoPerm() {
            raiz.querySelectorAll('[data-pm-perm-modulo]').forEach(function (cabecalho) {
                var fechado = cabecalho.hasAttribute('data-pm-perm-fechado');
                var linha = cabecalho.nextElementSibling;
                while (linha && linha.hasAttribute('data-pm-perm-item')) {
                    mostrar(linha, !fechado);
                    linha = linha.nextElementSibling;
                }
            });
        }
        if (permForm && !permForm.dataset.pmPermLigado) {
            permForm.dataset.pmPermLigado = '1';
            var caixasDoGrupo = function (grupoId) {
                return permForm.querySelectorAll(
                    'input[type="checkbox"][name="codigos[' + grupoId + '][]"]');
            };
            var atualizarContador = function (grupoId) {
                var contador = permForm.querySelector(
                    '[data-pm-perm-contador="' + grupoId + '"]');
                if (!contador) return;
                var caixas = caixasDoGrupo(grupoId);
                var marcadas = 0;
                caixas.forEach(function (c) { if (c.checked) marcadas++; });
                contador.textContent = marcadas + ' de ' + caixas.length;
            };
            permForm.querySelectorAll('[data-pm-perm-tudo]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var grupoId = btn.getAttribute('data-pm-perm-grupo-id');
                    var marcar = btn.getAttribute('data-pm-perm-tudo') === '1';
                    caixasDoGrupo(grupoId).forEach(function (c) {
                        if (!c.disabled) c.checked = marcar;
                    });
                    atualizarContador(grupoId);
                    atualizarAlterados();
                });
            });
            permForm.addEventListener('change', function (ev) {
                var alvo = ev.target;
                if (!alvo || alvo.type !== 'checkbox') return;
                var m = /^codigos\[(\d+)\]\[\]$/.exec(alvo.name || '');
                if (m) atualizarContador(m[1]);
            });
            permForm.querySelectorAll('[data-pm-perm-modulo-btn]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var cabecalho = btn.closest('[data-pm-perm-modulo]');
                    if (!cabecalho) return;
                    var fechar = !cabecalho.hasAttribute('data-pm-perm-fechado');
                    if (fechar) cabecalho.setAttribute('data-pm-perm-fechado', '1');
                    else cabecalho.removeAttribute('data-pm-perm-fechado');
                    btn.setAttribute('aria-expanded', fechar ? 'false' : 'true');
                    // Com busca ativa quem manda é a busca.
                    var busca = raiz.querySelector('[data-pm-busca="tudo"]');
                    if (!busca || !busca.value.trim()) aplicarRecolhidoPerm();
                });
            });
        }

        // Expandir tudo / Recolher tudo (grupos, seções e módulos
        // da matriz de permissões).
        function expandirTudo(abrir) {
            raiz.querySelectorAll('details[data-pm-grupo], details[data-pm-secao]')
                .forEach(function (d) { d.open = abrir; });
            raiz.querySelectorAll('[data-pm-perm-modulo]').forEach(function (cabecalho) {
                if (abrir) cabecalho.removeAttribute('data-pm-perm-fechado');
                else cabecalho.setAttribute('data-pm-perm-fechado', '1');
                var btn = cabecalho.querySelector('[data-pm-perm-modulo-btn]');
                if (btn) btn.setAttribute('aria-expanded', abrir ? 'true' : 'false');
            });
            var busca = raiz.querySelector('[data-pm-busca="tudo"]');
            if (!busca || !busca.value.trim()) aplicarRecolhidoPerm();
        }
        var btnExpandir = raiz.querySelector('[data-pm-expandir-tudo]');
        if (btnExpandir && !btnExpandir.dataset.pmLigado) {
            btnExpandir.dataset.pmLigado = '1';
            btnExpandir.addEventListener('click', function () { expandirTudo(true); });
        }
        var btnRecolher = raiz.querySelector('[data-pm-recolher-tudo]');
        if (btnRecolher && !btnRecolher.dataset.pmLigado) {
            btnRecolher.dataset.pmLigado = '1';
            btnRecolher.addEventListener('click', function () { expandirTudo(false); });
        }

        // Busca única: filtra módulos/seções/campos/ações/prévias/
        // permissões e abre os grupos que casam. Esconder é só
        // vista: campo escondido continua no formulário. Ao limpar,
        // volta o abre/fecha de antes da busca.
        var buscaUnica = raiz.querySelector('[data-pm-busca="tudo"]');
        if (buscaUnica && !buscaUnica.dataset.pmLigado) {
            buscaUnica.dataset.pmLigado = '1';
            var vazioBusca = raiz.querySelector('[data-pm-busca-vazio]');
            var abertoAntes = null;
            buscaUnica.addEventListener('input', function () {
                var q = norm(buscaUnica.value.trim());
                var detalhes = raiz.querySelectorAll(
                    'details[data-pm-grupo], details[data-pm-secao]');
                if (q && abertoAntes === null) {
                    abertoAntes = [];
                    detalhes.forEach(function (d) { abertoAntes.push(d.open); });
                }
                if (!q) {
                    detalhes.forEach(function (d, idx) {
                        mostrar(d, true);
                        if (abertoAntes) d.open = !!abertoAntes[idx];
                    });
                    abertoAntes = null;
                    raiz.querySelectorAll(
                        '[data-pm-campo], [data-pm-acao-bloco], [data-pm-previa-bloco], '
                        + '[data-pm-perm-modulo], [data-pm-perm-item]')
                        .forEach(function (el) { mostrar(el, true); });
                    aplicarRecolhidoPerm();
                    if (vazioBusca) vazioBusca.hidden = true;
                    return;
                }
                var algumVisivel = false;
                // Módulos (e o Sobre, grupo sem seções).
                raiz.querySelectorAll('details[data-pm-grupo]:not([data-pm-grupo-permissoes])')
                    .forEach(function (grupo) {
                        var grupoCasa = casa(grupo.getAttribute('data-pm-busca-texto'), q);
                        var grupoVisivel = grupoCasa;
                        grupo.querySelectorAll('details[data-pm-secao]').forEach(function (secao) {
                            var secaoCasa = grupoCasa
                                || casa(secao.getAttribute('data-pm-busca-texto'), q);
                            var secaoVisivel = secaoCasa;
                            secao.querySelectorAll(
                                '[data-pm-campo], [data-pm-acao-bloco], [data-pm-previa-bloco]')
                                .forEach(function (item) {
                                    var visivel = secaoCasa
                                        || casa(item.getAttribute('data-pm-busca-texto'), q);
                                    mostrar(item, visivel);
                                    if (visivel) secaoVisivel = true;
                                });
                            mostrar(secao, secaoVisivel);
                            if (secaoVisivel) { secao.open = true; grupoVisivel = true; }
                        });
                        mostrar(grupo, grupoVisivel);
                        if (grupoVisivel) { grupo.open = true; algumVisivel = true; }
                    });
                // Permissões: módulo recolhido abre p/ o que casar.
                var grupoPerm = raiz.querySelector('[data-pm-grupo-permissoes]');
                if (grupoPerm) {
                    var permCasa = casa(grupoPerm.getAttribute('data-pm-busca-texto'), q);
                    var permVisivel = permCasa;
                    grupoPerm.querySelectorAll('[data-pm-perm-modulo]').forEach(function (cabecalho) {
                        var moduloCasa = permCasa
                            || casa(cabecalho.getAttribute('data-pm-busca-texto'), q);
                        var moduloVisivel = false;
                        var linha = cabecalho.nextElementSibling;
                        while (linha && linha.hasAttribute('data-pm-perm-item')) {
                            var visivel = moduloCasa
                                || casa(linha.getAttribute('data-pm-busca-texto'), q);
                            mostrar(linha, visivel);
                            if (visivel) moduloVisivel = true;
                            linha = linha.nextElementSibling;
                        }
                        mostrar(cabecalho, moduloVisivel);
                        if (moduloVisivel) permVisivel = true;
                    });
                    mostrar(grupoPerm, permVisivel);
                    if (permVisivel) { grupoPerm.open = true; algumVisivel = true; }
                }
                if (vazioBusca) vazioBusca.hidden = algumVisivel;
            });
        }

        // Pedido do menu (?modulo=/?aba=): rola até o grupo aberto.
        var alvo = raiz.getAttribute('data-pm-alvo');
        if (alvo && !estado.alvoFeito) {
            estado.alvoFeito = true;
            var destino = document.getElementById(alvo);
            if (destino) destino.scrollIntoView({ block: 'start' });
        }

        // Recarregar só o conteúdo da central (após ação POST),
        // mantendo busca e rolagem, sem piscar. Falha de fetch cai
        // para a navegação clássica.
        function navegar(url, empurrar) {
            if (estado.navegando) return Promise.resolve();
            estado.navegando = true;
            var busca = raiz.querySelector('[data-pm-busca="tudo"]');
            var termo = busca ? busca.value : '';
            var rolagem = window.scrollY || 0;
            raiz.setAttribute('aria-busy', 'true');
            raiz.classList.add('pm-carregando');
            return fetch(url, { credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' } })
                .then(function (resp) {
                    if (!resp.ok) throw new Error('HTTP ' + resp.status);
                    return resp.text();
                })
                .then(function (html) {
                    var doc = new DOMParser().parseFromString(html, 'text/html');
                    var novo = doc.getElementById('pm-config-app');
                    if (!novo) throw new Error('sem central na resposta');
                    raiz.innerHTML = novo.innerHTML;
                    if (doc.title) document.title = doc.title;
                    // Scripts de prévia dentro do conteúdo precisam
                    // executar de novo (innerHTML não executa).
                    raiz.querySelectorAll('script[src]').forEach(function (velho) {
                        var script = document.createElement('script');
                        for (var i = 0; i < velho.attributes.length; i++) {
                            script.setAttribute(velho.attributes[i].name, velho.attributes[i].value);
                        }
                        velho.replaceWith(script);
                    });
                    iniciar();
                    var campo = raiz.querySelector('[data-pm-busca="tudo"]');
                    if (campo && termo) {
                        campo.value = termo;
                        campo.dispatchEvent(new Event('input', { bubbles: true }));
                    }
                    window.scrollTo(0, rolagem);
                })
                .catch(function () { window.location.href = url; })
                .then(function () {
                    estado.navegando = false;
                    raiz.removeAttribute('aria-busy');
                    raiz.classList.remove('pm-carregando');
                });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar);
    } else {
        iniciar();
    }
})();
PM_CENTRAL_JS;
}

/**
 * Reaplica o menu Extras de TODOS os módulos ativos da base
 * (regra do Edgar, 1.6.25m: uma tela = item direto; várias telas =
 * submenu, um subitem por tela, sem duplicado — limpa o grupo
 * antigo de módulo de uma tela só, com backup). Roda junto da central —
 * ou seja, a cada deploy/atualização/reativação — para atualizar
 * só o Core já reorganizar o menu de quem não mudou, sem esperar
 * redeploy módulo a módulo. Só módulo cuja versão instalada é a
 * do catálogo (pendente de atualização mantém o menu até atualizar,
 * p/ não apontar p/ tela ainda não implantada). Módulo sem tela
 * ("extraMenu": false — Relógio, Gerenciador de Impressões) não
 * ganha menu: item antigo dele sai. Ordem alfabética pelo nome de
 * exibição. Backup do menu por módulo. Retorna warnings.
 */
function reapplyExtrasModuleSubmenus(LocalDbAdapter $db, array $installation, string $rootReal): array {
    $warnings = [];
    $instId = (int)($installation['id'] ?? $installation['installation_id'] ?? 0);
    if ($instId <= 0) return $warnings;
    try {
        $st = $db->prepare(
            "SELECT m.*, d.installed_version FROM ext_module_deployments d
             JOIN ext_modules m ON m.id = d.module_id
             WHERE d.installation_id = ? AND d.status = 'active'"
        );
        $st->bind_param('i', $instId);
        $st->execute();
        $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
        $st->close();
    } catch (Throwable $e) {
        return $warnings;
    }
    usort($rows, static fn(array $a, array $b): int =>
        strcasecmp(moduleDisplayName($a), moduleDisplayName($b)));
    foreach ($rows as $row) {
        $slug = preg_replace('/[^a-z0-9-]/', '-', strtolower((string)($row['slug'] ?? '')));
        if ($slug === '' || $slug === PAINEL_CONFIG_CENTRAL_SLUG) continue;
        if ((string)($row['installed_version'] ?? '') !== (string)($row['version'] ?? '')) continue;
        $manifest = json_decode((string)($row['manifest_json'] ?? '{}'), true) ?: [];
        if (!is_array($manifest)) $manifest = [];
        $backupBase = $rootReal . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR
            . 'backups' . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR
            . $slug . '_submenu_' . date('Ymd_His');
        if (moduleDeclaresNoExtrasMenu($manifest)) {
            $rem = removeMaposExtrasMenuItemDetailed($rootReal, $slug, $backupBase);
            if (($rem['warning'] ?? '') !== '') $warnings[] = $rem['warning'];
            continue;
        }
        $extraMenu = is_array($manifest['extraMenu'] ?? null) ? $manifest['extraMenu'] : [];
        $route = trim((string)($extraMenu['route'] ?? ($manifest['maposRoute'] ?? '')));
        if ($route === '') continue;
        $label = moduleMenuLabel($row, $manifest);
        if (extrasMenuReservedConfigLabel($label)) continue;
        $res = registerModuleExtrasMenuItems($rootReal, $slug, $label, $route,
            (string)($extraMenu['icon'] ?? 'package'), $backupBase, $manifest);
        if (($res['warning'] ?? '') !== '') {
            $warnings[] = moduleDisplayName($row) . ': ' . $res['warning'];
        }
    }
    return $warnings;
}

/**
 * Subitens do item Configurações no Extras (regra do Edgar,
 * 1.6.25m): UM subitem por módulo com configuração (configSchema
 * ou centralActions — inclui Relógio e Gerenciador de Impressões,
 * que não têm item próprio no Extras) apontando p/ a central já
 * aberta naquele módulo (?modulo=<slug>), mais o ÚNICO lugar de
 * permissões (?aba=permissoes, matriz de todos os módulos, sem
 * repetição por módulo). Configuração de módulo não aparece no
 * submenu do módulo. Ordem alfabética; só quem tem
 * pmPainelConfiguracoes (ou admin/cSistema) vê o grupo.
 * Retorna [['key','label','route','icon'], ...] (Permissões 1º).
 */
function painelConfigMenuSubitems(LocalDbAdapter $db, array $installation): array {
    $subitems = [[
        'key' => 'permissoes', 'label' => 'Permissões',
        'route' => 'painel_configuracoes?aba=permissoes', 'icon' => 'shield-check',
    ]];
    $instId = (int)($installation['id'] ?? $installation['installation_id'] ?? 0);
    if ($instId <= 0) return $subitems;
    try {
        $st = $db->prepare(
            "SELECT m.* FROM ext_module_deployments d
             JOIN ext_modules m ON m.id = d.module_id
             WHERE d.installation_id = ? AND d.status = 'active'"
        );
        $st->bind_param('i', $instId);
        $st->execute();
        $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
        $st->close();
    } catch (Throwable $e) {
        return $subitems;
    }
    $modulos = [];
    foreach ($rows as $row) {
        $slug = preg_replace('/[^a-z0-9-]/', '-', strtolower((string)($row['slug'] ?? '')));
        if ($slug === '' || $slug === PAINEL_CONFIG_CENTRAL_SLUG) continue;
        $manifest = json_decode((string)($row['manifest_json'] ?? '{}'), true) ?: [];
        $temConfig = (is_array($manifest['configSchema'] ?? null) && $manifest['configSchema'] !== [])
            || (is_array($manifest['centralActions'] ?? null) && $manifest['centralActions'] !== []);
        if (!$temConfig) continue;
        $extraMenu = is_array($manifest['extraMenu'] ?? null) ? $manifest['extraMenu'] : [];
        // Rótulo curto no submenu (nome completo corta no celular):
        // sem o sufixo descritivo depois de " — ".
        $rotuloConfig = trim((string)explode(' — ', moduleDisplayName($row))[0]);
        $modulos[] = [
            'key' => $slug,
            'label' => $rotuloConfig !== '' ? $rotuloConfig : moduleDisplayName($row),
            'route' => 'painel_configuracoes?modulo=' . $slug,
            'icon' => (string)($extraMenu['icon'] ?? 'settings'),
        ];
    }
    usort($modulos, static fn(array $a, array $b): int => strcasecmp($a['label'], $b['label']));
    return array_merge($subitems, $modulos);
}

/**
 * (Re)instala a central de configurações numa base: controller + view
 * (com backup prévio do que já existia), item Extras
 * "Config. do Painel" (rótulo curto: o nome completo cortava no
 * menu — "Pai..."; título da tela mantém "Configurações do Painel"),
 * rotas no permissions_map.php via patch
 * php_config (mesmo mecanismo dos módulos, com backup e checagem de
 * sintaxe) e chave própria (slug core 'painel-configuracoes').
 * Chamado a cada deploy/atualização/reativação de módulo; idempotente.
 * Retorna ['patched' => [...], 'warnings' => [...]].
 */
/** Arquivos embutidos da central/comuns do Core implantados na base. */
function painelConfigCentralArquivos(): array {
    return [
        'application/controllers/Painel_configuracoes.php' => painelConfigCentralControllerSource(),
        'application/views/painel_configuracoes/index.php' => painelConfigCentralViewSource(),
        'assets/js/pm_painel_configuracoes.js' => painelConfigCentralJsSource(),
        'assets/js/pm_ajuda.js' => painelAjudaJsSource(),
        'assets/css/pm_ajuda.css' => painelAjudaCssSource(),
        'assets/js/pm_tutorial.js' => painelTutorialJsSource(),
        'assets/css/pm_tutorial.css' => painelTutorialCssSource(),
        'assets/js/pm_relatorios_comum.js' => relatoriosComumJsSource(),
        'assets/css/pm_relatorios_comum.css' => relatoriosComumCssSource(),
        'application/helpers/pm_painel_helper.php' => pmPainelHelperSource(),
    ];
}

/** Arquivos da central divergentes/ausentes na base (central velha presa). */
function painelConfigCentralDivergentes(array $installation): array {
    $rootReal = resolveEffectiveMaposRoot(trim((string)($installation['mapos_root_path'] ?? '')));
    if (!$rootReal || !is_dir($rootReal)) return [];
    $divergentes = [];
    foreach (painelConfigCentralArquivos() as $rel => $content) {
        $dest = $rootReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        if (!is_file($dest) || (string)@file_get_contents($dest) !== $content) {
            $divergentes[] = $rel;
        }
    }
    return $divergentes;
}

/**
 * Atualiza a central já instalada em todas as bases com módulo ativo
 * (ou central presente), sem desinstalar nada: regrava só arquivo
 * divergente, com backup (installPainelConfigCentral). É o que faz
 * subir o Core atualizar a tela da base mesmo sem atualizar módulo.
 */
function sincronizarCentralNasBases(LocalDbAdapter $db, string $painelUrl = ''): array {
    $resumo = ['bases' => 0, 'atualizadas' => 0, 'warnings' => []];
    try {
        $st = $db->prepare("SELECT DISTINCT i.* FROM ext_installations i
            LEFT JOIN ext_module_deployments d
              ON d.installation_id = i.id AND d.status = 'active'
            WHERE d.id IS NOT NULL");
        $st->execute();
        $instalacoes = $st->get_result()->fetch_all(MYSQLI_ASSOC);
        $st->close();
    } catch (Throwable $e) {
        return $resumo;
    }
    foreach ($instalacoes as $inst) {
        $rootReal = resolveEffectiveMaposRoot(trim((string)($inst['mapos_root_path'] ?? '')));
        if (!$rootReal || !is_dir($rootReal)) continue;
        $resumo['bases']++;
        if (painelConfigCentralDivergentes($inst) === []) continue;
        $res = installPainelConfigCentral($db, $inst, $painelUrl);
        $resumo['atualizadas']++;
        foreach ((array)($res['warnings'] ?? []) as $w) {
            $resumo['warnings'][] = (string)($inst['name'] ?? 'base') . ': ' . $w;
        }
    }
    return $resumo;
}

/**
 * Na primeira abertura do Painel depois que o Core sobe, empurra a
 * central nova p/ as bases (a requisição que aplicou o ZIP do Core
 * ainda rodava o código antigo). Marcador evita repetir a cada tela;
 * deploy/atualização de módulo também sincroniza (caminho normal).
 */
function sincronizarCentralSeCoreSubiu(LocalDbAdapter $db): array {
    $vazio = ['bases' => 0, 'atualizadas' => 0, 'warnings' => []];
    try {
        if (getSetting($db, 'central_core_version', '') === PAINEL_MASTER_VERSION) {
            return $vazio;
        }
        $resumo = sincronizarCentralNasBases($db);
        setSetting($db, 'central_core_version', PAINEL_MASTER_VERSION);
        if ($resumo['atualizadas'] > 0 || $resumo['warnings'] !== []) {
            recordAudit($db, $resumo['warnings'] === [] ? 'SUCCESS' : 'WARN', 'sistema',
                'central.sync',
                'Central de configurações sincronizada nas bases após Core v'
                . PAINEL_MASTER_VERSION . ': ' . $resumo['atualizadas'] . '/'
                . $resumo['bases'] . ' base(s) atualizada(s)'
                . ($resumo['warnings'] ? '; avisos: ' . implode(' | ', array_slice($resumo['warnings'], 0, 5)) : '')
                . '.', ['name' => 'Painel Master', 'email' => '', 'role' => 'sistema']);
        }
        return $resumo;
    } catch (Throwable $e) {
        return $vazio;
    }
}

function installPainelConfigCentral(LocalDbAdapter $db, array $installation, string $painelUrl = ''): array {
    $patched = [];
    $warnings = [];
    $rootReal = resolveEffectiveMaposRoot(trim((string)($installation['mapos_root_path'] ?? '')));
    if (!$rootReal || !is_dir($rootReal)) {
        return ['patched' => [], 'warnings' => ['Central de configurações: pasta da base não encontrada para instalar a tela.']];
    }
    $backupBase = $rootReal . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'backups'
        . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . PAINEL_CONFIG_CENTRAL_SLUG . '_' . date('Ymd_His');
    $files = painelConfigCentralArquivos();
    foreach ($files as $rel => $content) {
        // Nunca instala código com sintaxe inválida na base.
        if (str_ends_with($rel, '.php') && function_exists('token_get_all') && defined('TOKEN_PARSE')) {
            try {
                token_get_all($content, TOKEN_PARSE);
            } catch (Throwable $e) {
                $warnings[] = 'Central de configurações: ' . $rel . ' com sintaxe inválida (' . $e->getMessage() . '); não instalado.';
                continue;
            }
        }
        $dest = $rootReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        if (is_file($dest) && (string)@file_get_contents($dest) === $content) {
            $patched[] = $rel . ' (central, já atual)';
            continue;
        }
        if (!is_dir(dirname($dest))) @mkdir(dirname($dest), 0755, true);
        if (is_file($dest)) {
            $bkp = $backupBase . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
            if (!is_dir(dirname($bkp))) @mkdir(dirname($bkp), 0750, true);
            @copy($dest, $bkp);
        }
        if (safeWriteFile($dest, $content)) {
            if (function_exists('opcache_invalidate')) @opcache_invalidate($dest, true);
            $patched[] = $rel . ' (central)';
        } else {
            $warnings[] = 'Central de configurações: falha ao gravar ' . $rel . ' (permissão de escrita).';
        }
    }
    // Base já instalada pode ter grupo/item "Configurações" criado
    // por módulo (duplicado da central): remove o bloco inteiro com
    // backup antes de registrar o item único da central.
    $dupRes = removeReservedConfigMenuDuplicates($rootReal, $backupBase);
    if ($dupRes['removed'] !== []) {
        $patched[] = 'application/views/tema/menu.php (Extras: grupo "Configurações" duplicado removido: '
            . implode(', ', $dupRes['removed']) . ')';
    }
    if ($dupRes['warning'] !== '') {
        $warnings[] = 'Central de configurações: ' . $dupRes['warning'];
    }
    // Menu dos módulos primeiro (item direto/submenu consistente,
    // limpando grupo antigo duplicado com backup); o item
    // Configurações entra por último no Extras.
    $menuFileAntes = $rootReal . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR
        . 'views' . DIRECTORY_SEPARATOR . 'tema' . DIRECTORY_SEPARATOR . 'menu.php';
    $menuAntesReapply = is_file($menuFileAntes) ? (string)@file_get_contents($menuFileAntes) : '';
    foreach (reapplyExtrasModuleSubmenus($db, $installation, $rootReal) as $mw) {
        $warnings[] = 'Menu Extras: ' . $mw;
    }
    if (is_file($menuFileAntes) && (string)@file_get_contents($menuFileAntes) !== $menuAntesReapply) {
        $patched[] = 'application/views/tema/menu.php (Extras: menu consistente por módulo)';
    }
    // Item Configurações (submenu, 1.6.25m): Permissões (único
    // lugar) + um subitem por módulo com configuração. Subitens
    // antigos saem antes (módulo desinstalado não deixa órfão) e o
    // item direto antigo ("Config. do Painel") é regravado como
    // cabeçalho do grupo — sem duplicado, com backup.
    removeMaposExtrasMenuSubitems($rootReal, PAINEL_CONFIG_CENTRAL_SLUG, $backupBase);
    $configSubitems = painelConfigMenuSubitems($db, $installation);
    $menuRes = registerMaposExtrasMenuItem($rootReal, PAINEL_CONFIG_CENTRAL_SLUG,
        'Configurações', 'painel_configuracoes', 'settings', $backupBase, '',
        false, ['groupHeader' => true, 'permissions' => ['pmPainelConfiguracoes'],
            'routes' => ['painel_configuracoes']]);
    foreach ($configSubitems as $subitem) {
        $subRes = registerMaposExtrasMenuItem($rootReal,
            PAINEL_CONFIG_CENTRAL_SLUG . '--' . $subitem['key'],
            $subitem['label'], $subitem['route'], $subitem['icon'], $backupBase,
            'pmPainelConfiguracoes', false, ['subitem' => true]);
        if (empty($subRes['ok']) && ($subRes['warning'] ?? '') !== '') {
            $warnings[] = 'Central de configurações: ' . $subRes['warning'];
        }
    }
    registerMaposExtrasMenuItem($rootReal, PAINEL_CONFIG_CENTRAL_SLUG . '--grupo-fim',
        '', '', 'settings', $backupBase, '', false,
        ['groupClose' => true, 'permissions' => ['pmPainelConfiguracoes']]);
    // Admin da base sempre com o código da central (cSistema também
    // libera na rota; isto mantém o item do menu coerente).
    $permCentral = grantModulePermissionsOnBase($rootReal, ['permissions' => [[
        'code' => 'pmPainelConfiguracoes', 'label' => 'Configurações do Painel (central)',
        'defaultProfiles' => ['admin'],
    ]]]);
    foreach ($permCentral['warnings'] as $pw) $warnings[] = 'Central de configurações: ' . $pw;
    if (!empty($menuRes['ok'])) {
        $patched[] = 'application/views/tema/menu.php (Extras → Configurações + subitens por módulo)';
    } elseif (!empty($menuRes['warning'])) {
        $warnings[] = 'Central de configurações: ' . $menuRes['warning'];
    }
    // Rotas no mapa de permissões pelo mesmo caminho dos módulos
    // (patch php_config com backup + validação de sintaxe).
    $patchRes = applyModuleCodePatchesOnDisk([
        'slug' => PAINEL_CONFIG_CENTRAL_SLUG,
        'manifest_json' => json_encode(['codePatches' => [[
            'id' => 'patch_central_configuracoes_permissao',
            'patchType' => 'php_config',
            'optional' => true,
            'targetFile' => 'application/config/permissions_map.php',
            'anchor' => '$config[\'permissions_map\'] = [',
            'insertedSnippet' => "    'Painel_configuracoes' => ['index' => ['pmPainelConfiguracoes', 'cSistema'], 'salvar' => ['pmPainelConfiguracoes', 'cSistema'], 'salvar_permissoes' => ['pmPainelConfiguracoes', 'cSistema'], 'ajax_estado' => ['pmPainelConfiguracoes', 'cSistema']],",
            'description' => 'Rotas da central de configurações dos módulos (Core).',
        ]]]),
    ], $installation, getMaposTablePrefix($db));
    foreach ((array)($patchRes['patched'] ?? []) as $pf) {
        $patched[] = $pf . ' (central)';
    }
    foreach ((array)($patchRes['warnings'] ?? []) as $pw) {
        $warnings[] = 'Central de configurações: ' . $pw;
    }
    $cfgRes = writeModulePainelConfig($db, $installation, PAINEL_CONFIG_CENTRAL_SLUG, $painelUrl);
    if (!empty($cfgRes['warning'])) {
        $warnings[] = 'Central de configurações: ' . $cfgRes['warning'];
    }
    return ['patched' => $patched, 'warnings' => $warnings];
}
