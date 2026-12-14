<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: modulos-deploy
 * Deploy de módulos nas bases: chaves de instalação, conexões, atualização automática, dispatch interno da API de módulos.
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */


/* =====================================================================
 * API de módulos (trânsito de dados via Painel)
 *
 * Regra de arquitetura: módulos nunca falam direto com o MapOS. A tela do
 * módulo chama api/modulos.php com a chave da instalação; o Painel valida
 * a chave, confere o estado do deployment (conectado/desconectado) e faz
 * a chamada à APIv2 do MapOS com a credencial guardada na instalação.
 * ===================================================================== */

/**
 * Controle de versão (1.8.15m): só é atualização pendente quando a
 * versão do catálogo é MAIOR que a instalada na base. Mesma versão
 * reimportada não é pendência, e base com versão maior que o catálogo
 * também não (nunca oferecer "atualizar" para trás). O sufixo
 * "-parcial" do registro de deploy conta como a própria versão.
 */
function moduleCatalogVersionIsNewer(string $catalogVersion, string $installedVersion): bool {
    $catalog = ltrim(trim($catalogVersion), 'vV');
    $installed = ltrim(trim($installedVersion), 'vV');
    $installed = (string)preg_replace('/-parcial$/i', '', $installed);
    if ($catalog === '') return false;
    if ($installed === '') return true;
    // Módulos Pro renumerados (Edgar): linha Pro 1.1.0 sucede a 3.2.x.
    if (preg_match('/^1\.[0-9]+\.[0-9]+$/', $catalog) && preg_match('/^3\.2\.[0-9]+$/', $installed)) return true;
    if (preg_match('/^3\.2\.[0-9]+$/', $catalog) && preg_match('/^1\.[0-9]+\.[0-9]+$/', $installed)) return false;
    return version_compare($catalog, $installed, '>');
}

function ensureModuleApiSchema(LocalDbAdapter $db): void {
    // Uma vez por requisição (1.8.5m): DDL repetido a cada chamada.
    static $done = [];
    $doneKey = spl_object_id($db);
    if (!empty($done[$doneKey])) return;
    $done[$doneKey] = true;
    if ($db->driver === 'sqlite') {
        $db->query("CREATE TABLE IF NOT EXISTS ext_module_keys (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            installation_id INTEGER NOT NULL,
            module_slug TEXT NOT NULL,
            key_hash TEXT NOT NULL UNIQUE,
            key_hmac TEXT NULL,
            last_auth_mode TEXT NULL,
            last_auth_at TEXT NULL,
            active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            revoked_at TEXT NULL,
            last_used_at TEXT NULL
        )");
        $db->query("CREATE TABLE IF NOT EXISTS ext_module_nonces (
            key_id INTEGER NOT NULL,
            nonce TEXT NOT NULL,
            created_epoch INTEGER NOT NULL,
            PRIMARY KEY (key_id, nonce)
        )");
    } else {
        $db->query("CREATE TABLE IF NOT EXISTS ext_module_keys (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            installation_id INT NOT NULL,
            module_slug VARCHAR(120) NOT NULL,
            key_hash VARCHAR(64) NOT NULL UNIQUE,
            key_hmac VARCHAR(64) NULL,
            last_auth_mode VARCHAR(10) NULL,
            last_auth_at DATETIME NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            revoked_at DATETIME NULL,
            last_used_at DATETIME NULL,
            PRIMARY KEY (id),
            KEY idx_module_keys_installation (installation_id, module_slug)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $db->query("CREATE TABLE IF NOT EXISTS ext_module_nonces (
            key_id INT UNSIGNED NOT NULL,
            nonce VARCHAR(64) NOT NULL,
            created_epoch BIGINT NOT NULL,
            PRIMARY KEY (key_id, nonce),
            KEY idx_module_nonces_epoch (created_epoch)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    // 1.6.25m: colunas HMAC em instalações já existentes.
    foreach ([
        "ALTER TABLE ext_module_keys ADD COLUMN key_hmac VARCHAR(64) NULL",
        "ALTER TABLE ext_module_keys ADD COLUMN last_auth_mode VARCHAR(10) NULL",
        "ALTER TABLE ext_module_keys ADD COLUMN last_auth_at DATETIME NULL",
        "ALTER TABLE ext_installations ADD COLUMN tls_inseguro TINYINT(1) NOT NULL DEFAULT 0",
        "ALTER TABLE ext_installations ADD COLUMN hmac_required TINYINT(1) NOT NULL DEFAULT 0",
    ] as $sql) {
        try { $db->query($sql); } catch (Throwable $e) { /* já existe */ }
    }
}

/** Verificador HMAC guardado no Core (derivado da module_key). */
function moduleKeyHmacVerifier(string $plainKey): string {
    return hash_hmac('sha256', 'pm-hmac-v1', $plainKey);
}

/**
 * Emite uma nova chave de módulo para uma instalação, revogando as
 * anteriores do mesmo módulo. Retorna a chave em texto puro uma única
 * vez; no banco ficam o hash SHA-256 (legado) e o verificador HMAC
 * derivado (assinatura v1 — a chave não precisa viajar de novo).
 */
function issueModuleInstallationKey(LocalDbAdapter $db, int $installationId, string $moduleSlug): string {
    ensureModuleApiSchema($db);
    $st = $db->prepare('UPDATE ext_module_keys SET active = 0, revoked_at = CURRENT_TIMESTAMP WHERE installation_id = ? AND module_slug = ? AND active = 1');
    $st->bind_param('is', $installationId, $moduleSlug);
    $st->execute();
    $st->close();

    $plain = 'pmk_' . bin2hex(random_bytes(24));
    $hash = hash('sha256', $plain);
    $verifier = moduleKeyHmacVerifier($plain);
    $st = $db->prepare('INSERT INTO ext_module_keys (installation_id, module_slug, key_hash, key_hmac) VALUES (?, ?, ?, ?)');
    $st->bind_param('isss', $installationId, $moduleSlug, $hash, $verifier);
    $st->execute();
    $st->close();
    return $plain;
}

function revokeModuleInstallationKeys(LocalDbAdapter $db, int $installationId, string $moduleSlug): void {
    ensureModuleApiSchema($db);
    $st = $db->prepare('UPDATE ext_module_keys SET active = 0, revoked_at = CURRENT_TIMESTAMP WHERE installation_id = ? AND module_slug = ? AND active = 1');
    $st->bind_param('is', $installationId, $moduleSlug);
    $st->execute();
    $st->close();
}

/** Linha de contexto da chave (instalação/módulo/deployment). */
function moduleKeyContextRow(LocalDbAdapter $db, string $where, string $types, array $params): ?array {
    $st = $db->prepare(
        'SELECT k.id AS key_id, k.installation_id, k.module_slug, k.key_hmac,
                k.last_auth_mode,
                i.name AS installation_name, i.url AS installation_url, i.status AS installation_status,
                i.api_token_enc, i.mapos_login_email, i.mapos_login_pass_enc, i.mapos_root_path, i.url,
                i.tls_inseguro, i.hmac_required, i.last_test_status, i.last_tested_at,
                m.id AS module_id, m.name AS module_name, m.version AS module_version,
                d.id AS deployment_id, d.installed_version, d.status AS deployment_status,
                d.connection_status AS deployment_connection
         FROM ext_module_keys k
         JOIN ext_installations i ON i.id = k.installation_id
         LEFT JOIN ext_modules m ON m.slug = k.module_slug
         LEFT JOIN ext_module_deployments d ON d.module_id = m.id AND d.installation_id = k.installation_id
         WHERE ' . $where . ' AND k.active = 1
         LIMIT 1'
    );
    $st->bind_param($types, ...$params);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    return $row ?: null;
}

/** Registra modo de autenticação (hmac|legado); legado avisa no console 1x. */
function moduleKeyRecordAuthMode(LocalDbAdapter $db, array $ctx, string $mode): void {
    try {
        $st = $db->prepare('UPDATE ext_module_keys SET last_used_at = CURRENT_TIMESTAMP, last_auth_mode = ?, last_auth_at = CURRENT_TIMESTAMP WHERE id = ?');
        $keyId = (int)$ctx['key_id'];
        $st->bind_param('si', $mode, $keyId);
        $st->execute();
        $st->close();
        // Prova de vida (1.8.5m): módulo da base falando com o Painel
        // = base online, mesmo se o último teste manual falhou dias
        // atrás. Atualiza o estado (no máximo 1x/hora por base p/
        // não gravar a cada chamada) e o alerta some sozinho.
        $testStatus = (string)($ctx['last_test_status'] ?? '');
        $testedAt = strtotime((string)($ctx['last_tested_at'] ?? '')) ?: 0;
        if (!in_array($testStatus, ['ok', 'online'], true) || $testedAt < time() - 3600) {
            $up = $db->prepare("UPDATE ext_installations SET last_test_status = 'ok',
                last_test_message = 'Base respondendo (uso recente de módulo)',
                last_tested_at = CURRENT_TIMESTAMP WHERE id = ?");
            $instId = (int)$ctx['installation_id'];
            $up->bind_param('i', $instId);
            $up->execute();
            $up->close();
        }
        if ($mode === 'legado'
            && (string)($ctx['last_auth_mode'] ?? '') !== 'legado'
            && !empty($ctx['module_id'])
            && function_exists('appendPhpModuleConsole')) {
            appendPhpModuleConsole($db, (int)$ctx['module_id'], 'WARN', 'autenticacao',
                'Chamada sem assinatura HMAC (legado) em ' . (string)($ctx['installation_name'] ?? '')
                . ': atualize/reimplante o módulo pelo Painel para assinar (1.6.25m).',
                (string)($ctx['installation_name'] ?? ''));
        }
    } catch (Throwable $e) { /* registro nunca derruba a chamada */ }
}

/**
 * Autentica a chave do módulo e devolve instalação, módulo e deployment.
 * Retorna null para chave inválida/revogada. (Legado; a API usa
 * authenticateModuleRequest, que também aceita assinatura HMAC.)
 */
function authenticateModuleKey(LocalDbAdapter $db, string $plainKey): ?array {
    if ($plainKey === '') return null;
    ensureModuleApiSchema($db);
    $row = moduleKeyContextRow($db, 'k.key_hash = ?', 's', [hash('sha256', $plainKey)]);
    if (!$row) return null;
    moduleKeyRecordAuthMode($db, $row, 'legado');
    $row['auth_mode'] = 'legado';
    return $row;
}

/** Query canônica da assinatura (mesma regra do helper na base). */
function moduleHmacQueryCanonica(array $query): string {
    unset($query['api'], $query['route'], $query['_route'], $query['_module_key']);
    ksort($query, SORT_STRING);
    $pares = [];
    foreach ($query as $k => $v) {
        if ($v === null) continue;
        if (is_bool($v)) $v = $v ? '1' : '0';
        elseif (is_array($v)) $v = (string)json_encode($v, JSON_UNESCAPED_UNICODE);
        $pares[] = rawurlencode((string)$k) . '=' . rawurlencode((string)$v);
    }
    return implode('&', $pares);
}

function moduleHmacCanonica(string $method, string $route, array $query,
    string $bodyHash, int $usuarioId, int $usuarioAdmin, int $ts, string $nonce): string {
    return implode('|', ['v1', strtoupper($method), trim($route, '/'),
        moduleHmacQueryCanonica($query), $bodyHash,
        (string)$usuarioId, (string)$usuarioAdmin, (string)$ts, $nonce]);
}

/** Hash canônico do multipart (campos + arquivo), igual ao helper. */
function moduleHmacMultipartHash(array $fields, string $arquivoHash): string {
    $limpos = [];
    foreach ($fields as $k => $v) {
        if (is_scalar($v) || $v === null) $limpos[(string)$k] = (string)$v;
    }
    ksort($limpos, SORT_STRING);
    return hash('sha256', 'multipart|' . moduleHmacQueryCanonica($limpos) . '|' . $arquivoHash);
}

/**
 * Autenticação da API de módulos (1.6.25m):
 * - Assinada (X-PM-Key-Id/Timestamp/Nonce/Signature): janela de
 *   300 s, nonce único anti-replay (ext_module_nonces c/ limpeza),
 *   hash_equals; a chave NÃO viaja. Relógio fora da janela devolve
 *   CLOCK_SKEW + server_time p/ o helper corrigir o offset 1 vez.
 * - Legada (X-Module-Key/Bearer/_module_key): aceita na transição,
 *   registrada como auth_mode=legado (console/ping mostram); com
 *   ext_installations.hmac_required=1, legado é recusado (corte).
 * Chave antiga ganha verificador no próximo deploy/reemissão — e
 * também na 1ª chamada legada (backfill a partir da chave apresentada).
 * Retorna [ctx|null, codigoErro|null, extra].
 */
function authenticateModuleRequest(LocalDbAdapter $db, array $req): array {
    ensureModuleApiSchema($db);
    $now = (int)($req['now'] ?? time());
    $signature = trim((string)($req['signature'] ?? ''));
    if ($signature !== '') {
        $keyId = (int)($req['key_id'] ?? 0);
        $ts = (int)($req['timestamp'] ?? 0);
        $nonce = trim((string)($req['nonce'] ?? ''));
        if ($keyId <= 0 || $ts <= 0 || $nonce === '' || strlen($nonce) > 64) {
            return [null, 'UNAUTHORIZED', ['message' => 'Assinatura incompleta.']];
        }
        $ctx = moduleKeyContextRow($db, 'k.id = ?', 'i', [$keyId]);
        if (!$ctx) {
            return [null, 'UNAUTHORIZED', ['message' => 'Chave de módulo inválida ou revogada.']];
        }
        if (empty($ctx['key_hmac'])) {
            return [null, 'HMAC_SEM_VERIFICADOR',
                ['message' => 'Chave antiga sem verificador HMAC: reimplante o módulo pelo Painel.']];
        }
        if (abs($now - $ts) > 300) {
            return [null, 'CLOCK_SKEW', [
                'message' => 'Relógio da base fora da janela de assinatura.',
                'server_time' => $now,
            ]];
        }
        $canonica = moduleHmacCanonica(
            (string)($req['method'] ?? 'GET'), (string)($req['route'] ?? ''),
            (array)($req['query'] ?? []), (string)($req['body_hash'] ?? hash('sha256', '')),
            (int)($req['usuario_id'] ?? 0), !empty($req['usuario_admin']) ? 1 : 0,
            $ts, $nonce);
        $esperada = hash_hmac('sha256', $canonica, (string)$ctx['key_hmac']);
        if (!hash_equals($esperada, strtolower($signature))) {
            return [null, 'UNAUTHORIZED', ['message' => 'Assinatura do módulo inválida.']];
        }
        // Anti-replay: nonce único por chave; limpeza dos vencidos.
        try {
            $limite = $now - 600;
            $st = $db->prepare('DELETE FROM ext_module_nonces WHERE created_epoch < ?');
            $st->bind_param('i', $limite);
            $st->execute();
            $st->close();
            $st = $db->prepare('INSERT INTO ext_module_nonces (key_id, nonce, created_epoch) VALUES (?, ?, ?)');
            $st->bind_param('isi', $keyId, $nonce, $now);
            $st->execute();
            $st->close();
        } catch (Throwable $e) {
            return [null, 'REPLAY', ['message' => 'Chamada repetida recusada (nonce já usado).']];
        }
        moduleKeyRecordAuthMode($db, $ctx, 'hmac');
        $ctx['auth_mode'] = 'hmac';
        return [$ctx, null, []];
    }

    $plainKey = trim((string)($req['plain_key'] ?? ''));
    if ($plainKey === '') {
        return [null, 'UNAUTHORIZED', ['message' => 'Chave de módulo inválida ou revogada.']];
    }
    $ctx = moduleKeyContextRow($db, 'k.key_hash = ?', 's', [hash('sha256', $plainKey)]);
    if (!$ctx) {
        return [null, 'UNAUTHORIZED', ['message' => 'Chave de módulo inválida ou revogada.']];
    }
    if (!empty($ctx['hmac_required'])) {
        return [null, 'HMAC_REQUIRED',
            ['message' => 'Esta instalação exige assinatura HMAC: atualize/reimplante o módulo pelo Painel.']];
    }
    if (empty($ctx['key_hmac'])) {
        // Backfill: chave existente ganha verificador já na transição.
        try {
            $st = $db->prepare('UPDATE ext_module_keys SET key_hmac = ? WHERE id = ?');
            $verifier = moduleKeyHmacVerifier($plainKey);
            $keyId = (int)$ctx['key_id'];
            $st->bind_param('si', $verifier, $keyId);
            $st->execute();
            $st->close();
        } catch (Throwable $e) { /* próximo deploy reemite */ }
    }
    moduleKeyRecordAuthMode($db, $ctx, 'legado');
    $ctx['auth_mode'] = 'legado';
    return [$ctx, null, []];
}

/**
 * Gate de slug por família de rota (1.6.25m): chave de um módulo não
 * chama rota de outro. Compartilhadas explícitas (termômetro do
 * crediário, impressora padrão, TV p/ PDV, comunicação, mapos/*
 * leitura p/ módulos nossos). Slug vazio = despacho interno da
 * central (ctx montado pelo Core, sem chave) — não é gate de rede.
 * Retorna [403, payload] ou null se liberado/desconhecido (404 depois).
 */
function moduleRouteSlugGate(string $route, string $slug): ?array {
    if ($slug === '') return null;
    // Bancada cria pedido a partir da OS (fluxo legítimo conhecido).
    if ($route === 'pedidos/criar' && $slug === 'mapos-bancada') return null;
    // Tela de pedido alerta o entregador (mesma fila das Entregas);
    // permissão é reconferida no backend de Entregas.
    if ($slug === 'mapos-pedidos-trocas' && in_array($route,
        ['entregas/alerta_enviar', 'entregas/alertas',
         'entregas/entregadores'], true)) {
        return null;
    }
    // Orçamentos (tela + botão na OS + Funções extras) usa só as
    // rotas de orçamento do Site e as de funções extras.
    if ($slug === 'mapos-orcamentos' && (in_array($route, [
        'site/orcamentos', 'site/orcamentos/exportar',
        'site/orcamentos_resumo', 'site/orcamento_criar',
        'site/orcamento_status', 'site/orcamento_converter'], true)
        || str_starts_with($route, 'funcoes/'))) {
        return null;
    }
    $familias = [
        'entregas/' => ['mapos-entregas', 'mapos-entregas-delivery', 'mapos-delivery'],
        'etiquetas/' => ['mapos-etiquetas'],
        'compras/' => ['mapos-compras'],
        'faturamento/' => ['mapos-faturamento'],
        'inventario/' => ['mapos-inventario-auditoria'],
        'pdv/' => ['mapos-pdv'],
        'equipamentos/' => ['mapos-equipamentos'],
        'transferir/' => ['mapos-importar-exportar'],
        'relatorios/' => ['mapos-relatorios'],
        'pedidos/' => ['mapos-pedidos-trocas'],
        'trocas/' => ['mapos-pedidos-trocas'],
        'cadastros/' => ['mapos-pedidos-trocas', 'mapos-bancada', 'mapos-pdv'],
        'bancada/' => ['mapos-bancada'],
        'tutorial/' => ['mapos-tutorial'],
        'site/' => ['mapos-site', 'mapos-orcamentos'],
        'integracoes/' => ['mapos-integracoes-externas'],
        'funcoes/' => ['mapos-orcamentos'],
        'cliente/' => ['mapos-pagar-depois'],
        'multifiliais/' => ['mapos-multifiliais'],
        'precos_estoque/' => ['mapos-precos-estoque'],
        'franquia/' => ['mapos-franquia'],
        'rh/' => ['mapos-rh'],
        'contratos/' => ['mapos-contratos'],
        'midia/' => ['mapos-tv-corporativa', 'mapos-pdv', 'mapos-etiquetas', 'mapos-entregas'],
    ];
    $permitidos = null;
    foreach ($familias as $prefixo => $slugs) {
        if (str_starts_with($route, $prefixo)) { $permitidos = $slugs; break; }
    }
    if ($permitidos === null) {
        if (str_starts_with($route, 'impressoes/')) {
            $permitidos = in_array($route,
                ['impressoes/padrao', 'impressoes/botoes', 'impressoes/log/registrar'], true)
                ? null /* compartilhada c/ todos os módulos nossos */
                : ['mapos-etiquetas'];
        } elseif (str_starts_with($route, 'crediario/')) {
            if ($route === 'crediario/cliente'
                && function_exists('crediarioSlugsComTermometro')
                && in_array($slug, crediarioSlugsComTermometro(), true)) {
                return null;
            }
            if ($route === 'crediario/faturamento' && $slug === 'mapos-pedidos-trocas') {
                return null;
            }
            $permitidos = ['mapos-pagar-depois'];
        } elseif (str_starts_with($route, 'tv/')) {
            $permitidos = in_array($route, ['tv/terminal', 'tv/exibicao', 'tv/clima'], true)
                ? ['mapos-tv-corporativa', 'mapos-pdv']
                : ['mapos-tv-corporativa'];
        } elseif (str_starts_with($route, 'comunicacao/')) {
            $permitidos = ['mapos-pdv', 'mapos-tv-corporativa'];
        } elseif (str_starts_with($route, 'mapos/')) {
            // Leitura nativa via APIv2: só módulos nossos implantados
            // (deployment ativo é conferido antes); central não lê.
            if ($slug === (defined('PAINEL_CONFIG_CENTRAL_SLUG')
                ? PAINEL_CONFIG_CENTRAL_SLUG : 'painel-configuracoes')) {
                $permitidos = [];
            } else {
                return null;
            }
        } else {
            return null; // ping/config/telemetria têm gate próprio
        }
    }
    if ($permitidos !== null && !in_array($slug, $permitidos, true)) {
        return [403, ['code' => 'FORBIDDEN',
            'message' => 'Rota ' . $route . ' não pertence ao módulo ' . $slug . '.']];
    }
    return null;
}

/**
 * Reconferência de usuário/admin no banco da base (1.6.25m): a flag
 * usuario_admin do corpo não basta nas rotas sensíveis. Se o banco da
 * base responde e o usuário não é admin ativo (id 1, grupo 1 ou
 * cSistema), a flag é rebaixada no corpo/query e o handler decide
 * (403 onde admin é exigido). Banco inacessível: mantém e registra —
 * os handlers de negócio já falham 502 sem banco; config/central não
 * pode travar por caminho da base ainda não configurado.
 * Retorna [body, query, rebaixou].
 */
function moduleReconferirUsuarioAdmin(LocalDbAdapter $db, array $ctx,
    array $body, array $query): array {
    $adminBruto = $body['usuario_admin'] ?? $query['usuario_admin'] ?? null;
    $claimAdmin = ($adminBruto === true || $adminBruto === 1 || $adminBruto === '1');
    if (!$claimAdmin) return [$body, $query, false];
    $usuarioId = (int)($body['usuario_id'] ?? $query['usuario_id'] ?? 0);
    if ($usuarioId <= 0) return [$body, $query, false];
    try {
        $st = $db->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
        $instId = (int)($ctx['installation_id'] ?? 0);
        $st->bind_param('i', $instId);
        $st->execute();
        $inst = $st->get_result()->fetch_assoc() ?: [];
        $st->close();
        $conn = $inst ? baseDbConnection($inst) : null;
        if (!$conn) {
            error_log('[Painel Master][auth] usuario_admin sem reconferência (banco da base inacessível) instalacao='
                . $instId . ' usuario=' . $usuarioId);
            return [$body, $query, false];
        }
        $adminReal = false;
        try {
            $row = function_exists('baseUsuarioPorId')
                ? baseUsuarioPorId($conn, $usuarioId) : null;
            if ($row) {
                $adminReal = function_exists('baseUsuarioEhAdmin')
                    ? baseUsuarioEhAdmin($conn, $row)
                    : (int)$row['idUsuarios'] === 1;
            }
        } finally {
            $conn->close();
        }
        if ($adminReal) return [$body, $query, false];
        if (array_key_exists('usuario_admin', $body)) $body['usuario_admin'] = false;
        if (array_key_exists('usuario_admin', $query)) $query['usuario_admin'] = 0;
        error_log('[Painel Master][auth] usuario_admin rebaixado (não é admin na base) instalacao='
            . $instId . ' usuario=' . $usuarioId . ' slug=' . (string)($ctx['module_slug'] ?? ''));
        return [$body, $query, true];
    } catch (Throwable $e) {
        error_log('[Painel Master][auth] reconferência falhou: ' . $e->getMessage());
        return [$body, $query, false];
    }
}

/**
 * Conexões possíveis de um ambiente/base com o Core e quais estão
 * ativas, para as flags do card da base. Não expõe segredos: só estados.
 */
function baseModuleConnections(array $installation, array $deploymentsForInstallation = [], int $activeModuleKeys = 0): array {
    if (function_exists('ambienteEhGenerico') && ambienteEhGenerico($installation)) {
        $resumo = ambienteConectorResumo($installation);
        $verificado = $resumo['status'] === 'verificado';
        return [
            ['id' => 'conector', 'label' => 'Arquivo integrador',
             'description' => 'Arquivo assinado na URL do ambiente, verificado pelo Painel sem a chave trafegar',
             'active' => $verificado,
             'detail' => $verificado
                 ? 'verificado em ' . ($resumo['caminho'] ?: '/painel-conector.php')
                     . ($resumo['ultimo_contato'] !== '' ? ' · último contato ' . $resumo['ultimo_contato'] : '')
                 : ($resumo['tem_chave'] ? 'baixe o arquivo, suba na raiz e verifique pela URL' : 'gere a chave em Ambientes'),
             'confirmed' => $verificado],
            ['id' => 'capacidades', 'label' => 'Capacidades',
             'description' => 'O que o sistema informou pelo conector (painel-conector-info.json)',
             'active' => $resumo['capacidades'] !== [],
             'detail' => $resumo['capacidades'] !== []
                 ? implode(', ', $resumo['capacidades']) : 'aguardando verificação',
             'confirmed' => $verificado],
        ];
    }
    if (function_exists('siteBaseEhSite') && siteBaseEhSite($installation)) {
        $hasToken = !empty($installation['api_token_enc']);
        $hasUrl = trim((string)($installation['url'] ?? '')) !== '';
        $vinculada = (int)($installation['linked_installation_id'] ?? 0) > 0;
        $lastTestOk = in_array((string)($installation['last_test_status'] ?? ''), ['ok', 'online'], true);
        return [
            ['id' => 'api', 'label' => 'API do site',
             'description' => 'Pedidos, clientes, artes e empresa transitando pelo Core',
             'active' => $hasUrl && $hasToken,
             'detail' => !$hasUrl ? 'informe a URL do site'
                 : ($hasToken ? 'token gerenciado pelo Painel' : 'sem token'),
             'confirmed' => $lastTestOk],
            ['id' => 'vinculo', 'label' => 'Vínculo com a base',
             'description' => 'Empresa e pedidos fluem pelo Core p/ a base vinculada',
             'active' => $vinculada,
             'detail' => $vinculada ? 'vinculado' : 'vincule em Ambientes',
             'confirmed' => $vinculada],
            ['id' => 'atualizacao', 'label' => 'Atualização remota',
             'description' => 'Nova versão do site aplicada pelo Painel, com backup',
             'active' => $hasUrl && $hasToken,
             'detail' => $hasUrl && $hasToken ? 'pronta (importe o ZIP novo)' : 'aguardando URL/token',
             'confirmed' => $lastTestOk],
        ];
    }
    $root = trim((string)($installation['mapos_root_path'] ?? ''));
    $rootOk = $root !== '' && is_dir($root);
    $dbConfigFound = false;
    if ($rootOk) {
        $parsed = parseMaposConfigPhpFiles($root);
        $dbConfigFound = !empty($parsed['config_found']);
        $envFile = is_file($root . '/.env') ? $root . '/.env' : $root . '/application/.env';
        if (!$dbConfigFound && is_file($envFile)) {
            $env = parseDotEnvFile($envFile);
            $dbConfigFound = !empty($env['DB_DATABASE']) || !empty($env['DB_NAME']) || !empty($env['DB_USERNAME']) || !empty($env['DB_USER']);
        }
    }
    $hasToken = !empty($installation['api_token_enc']);
    $hasLogin = !empty($installation['mapos_login_email']) && !empty($installation['mapos_login_pass_enc']);
    $lastTestOk = in_array((string)($installation['last_test_status'] ?? ''), ['ok', 'online'], true);
    $connectedModules = 0;
    foreach ($deploymentsForInstallation as $d) {
        if (($d['connection_status'] ?? '') === 'connected') $connectedModules++;
    }
    return [
        [
            'id' => 'api',
            'label' => 'APIv2',
            'description' => 'Dados nativos da base (clientes, produtos, OS, vendas) transitando pelo Core',
            'active' => $hasToken || $hasLogin,
            'detail' => $hasToken ? 'token configurado' : ($hasLogin ? 'login salvo, token renovável pelo Core' : 'sem credencial salva'),
            'confirmed' => $lastTestOk,
        ],
        [
            'id' => 'banco',
            'label' => 'Banco de dados',
            'description' => 'Tabelas próprias dos módulos (prefixo app_) e leitura controlada, somente pelo Core',
            'active' => $dbConfigFound,
            'detail' => $dbConfigFound ? 'configuração do banco localizada na base' : 'configuração do banco não localizada (informe o caminho da base)',
            'confirmed' => $dbConfigFound,
        ],
        [
            'id' => 'arquivos',
            'label' => 'Arquivos',
            'description' => 'Instalação, atualização, patches e backup de arquivos da base, somente pelo Core',
            'active' => $rootOk,
            'detail' => $rootOk ? 'pasta da base acessível ao Core' : 'pasta da base não acessível (informe o caminho FTP)',
            'confirmed' => $rootOk,
        ],
        [
            'id' => 'telas',
            'label' => 'Telas / login',
            'description' => 'Visualização das telas dos módulos dentro da base pelo Core',
            'active' => $hasLogin,
            'detail' => $hasLogin ? 'login da base salvo (criptografado)' : 'login da base não salvo',
            'confirmed' => $hasLogin,
        ],
        [
            'id' => 'chaves',
            'label' => 'Chaves de módulo',
            'description' => 'Chaves emitidas pelo Core para os módulos chamarem a API de módulos',
            'active' => $activeModuleKeys > 0,
            'detail' => $activeModuleKeys > 0 ? $activeModuleKeys . ' chave(s) ativa(s)' : 'nenhuma chave ativa',
            'confirmed' => $activeModuleKeys > 0,
        ],
        [
            'id' => 'modulos',
            'label' => 'Módulos conectados',
            'description' => 'Módulos implantados e conectados nesta base',
            'active' => $connectedModules > 0,
            'detail' => $connectedModules . ' conectado(s) de ' . count($deploymentsForInstallation) . ' implantado(s)',
            'confirmed' => $connectedModules > 0,
        ],
    ];
}

/**
 * Tratativa padronizada de erros de integração, para módulo e módulo
 * base: o que aconteceu, gravidade, se pode tentar de novo e a ação
 * recomendada. Usada nas respostas da API de módulos e nos cards.
 */
function integrationErrorTreatment(string $code): array {
    $catalog = [
        'UNAUTHORIZED' => [
            'severity' => 'erro',
            'retryable' => false,
            'message' => 'Chave de módulo inválida, revogada ou ausente.',
            'action' => 'Emita uma nova chave do módulo no Core e atualize a instalação do módulo; não tente de novo com a mesma chave.',
        ],
        'MODULE_DISCONNECTED' => [
            'severity' => 'aviso',
            'retryable' => false,
            'message' => 'Módulo não implantado, desativado ou desconectado nesta base.',
            'action' => 'Confira no card do módulo o estado da integração e reconecte/implante pelo Core antes de usar.',
        ],
        'MODULE_INCOMPATIBLE' => [
            'severity' => 'aviso',
            'retryable' => false,
            'message' => 'Versão do módulo incompatível com a versão atual do módulo base.',
            'action' => 'Atualize o módulo pelo Core (com backup) ou reverta a base; o módulo fica desativado sem gerar erro na base.',
        ],
        'MAPOS_API_ERROR' => [
            'severity' => 'erro',
            'retryable' => true,
            'message' => 'A API do módulo base respondeu com erro.',
            'action' => 'Verifique o status retornado pela base; erros 5xx podem ser tentados novamente, erros 4xx exigem corrigir os dados enviados.',
        ],
        'BASE_UNREACHABLE' => [
            'severity' => 'erro',
            'retryable' => true,
            'message' => 'Módulo base inacessível a partir do Core (rede, URL ou servidor fora do ar).',
            'action' => 'Confira a URL da base no card e se o servidor está no ar; tente novamente após a base voltar.',
        ],
        'TOKEN_EXPIRED' => [
            'severity' => 'aviso',
            'retryable' => true,
            'message' => 'Token da API da base expirado.',
            'action' => 'O Core renova automaticamente se o login da base estiver salvo; se não estiver, salve o login no card da base.',
        ],
        'BASE_CREDENTIALS_MISSING' => [
            'severity' => 'erro',
            'retryable' => false,
            'message' => 'Sem credencial da base salva no Core para autenticar na API.',
            'action' => 'Informe o login/token da base na aba Ambientes; a credencial fica criptografada no Core.',
        ],
        'VALIDATION' => [
            'severity' => 'aviso',
            'retryable' => false,
            'message' => 'Dados recusados pela validação do módulo base.',
            'action' => 'Corrija os campos indicados no erro da base e envie novamente; nada foi gravado.',
        ],
        'DATABASE_UNAVAILABLE' => [
            'severity' => 'erro',
            'retryable' => true,
            'message' => 'Banco de dados da base inacessível ou configuração não localizada.',
            'action' => 'Confira o caminho da base e a configuração do banco; operações de dados próprios ficam pendentes até o banco voltar.',
        ],
        'FILES_NOT_WRITABLE' => [
            'severity' => 'erro',
            'retryable' => false,
            'message' => 'Core sem acesso de escrita aos arquivos da base.',
            'action' => 'Ajuste permissões/caminho FTP da base; nenhuma instalação ou patch é aplicado sem backup prévio.',
        ],
        'BACKUP_FAILED' => [
            'severity' => 'erro',
            'retryable' => true,
            'message' => 'Backup prévio não concluído; a operação foi interrompida por segurança.',
            'action' => 'Verifique espaço e permissão da pasta de backups do Core e repita a operação.',
        ],
        'CONFLICT' => [
            'severity' => 'aviso',
            'retryable' => false,
            'message' => 'Conflito de estado na base (ex.: documento já faturado ou registro já aplicado).',
            'action' => 'Confira o estado atual no módulo base antes de repetir; operações já aplicadas não são duplicadas.',
        ],
        'NOT_FOUND' => [
            'severity' => 'aviso',
            'retryable' => false,
            'message' => 'Rota ou registro não encontrado.',
            'action' => 'Confira a rota/identificador; se for módulo novo, confirme se ele foi importado e implantado pelo Core.',
        ],
        'METHOD_NOT_ALLOWED' => [
            'severity' => 'aviso',
            'retryable' => false,
            'message' => 'Método HTTP não permitido nesta rota.',
            'action' => 'Use o método documentado da rota da API de módulos.',
        ],
        'FORBIDDEN' => [
            'severity' => 'aviso',
            'retryable' => false,
            'message' => 'Rota não pertence a este módulo ou exige administrador da base.',
            'action' => 'Use a chave do módulo dono da rota; para ação de admin, entre com usuário administrador da base.',
        ],
        'CLOCK_SKEW' => [
            'severity' => 'aviso',
            'retryable' => true,
            'message' => 'Relógio da base fora da janela de assinatura HMAC (300 s).',
            'action' => 'O helper corrige o offset uma vez com o server_time; se persistir, acerte o relógio/NTP do servidor da base.',
        ],
        'REPLAY' => [
            'severity' => 'erro',
            'retryable' => false,
            'message' => 'Chamada assinada repetida recusada (nonce já usado).',
            'action' => 'Não repita a mesma chamada assinada; gere uma nova pelo módulo.',
        ],
        'HMAC_REQUIRED' => [
            'severity' => 'aviso',
            'retryable' => false,
            'message' => 'Instalação exige assinatura HMAC e a chamada veio legada (chave em texto puro).',
            'action' => 'Atualize/reimplante o módulo pelo Painel Master para ele assinar as chamadas.',
        ],
        'HMAC_SEM_VERIFICADOR' => [
            'severity' => 'aviso',
            'retryable' => false,
            'message' => 'Chave antiga sem verificador HMAC no Core.',
            'action' => 'Reimplante o módulo pelo Painel Master para reemitir a chave com verificador.',
        ],
        'TLS_CERTIFICADO' => [
            'severity' => 'erro',
            'retryable' => false,
            'message' => 'Certificado TLS da base não confiável ou expirado.',
            'action' => 'Corrija o certificado HTTPS da base ou ative a exceção TLS inseguro da instalação (auditada) no Painel.',
        ],
        // Frente C: API de conexão / faturamento
        'SCOPE_DENIED' => [
            'severity' => 'aviso',
            'retryable' => false,
            'message' => 'A chave não tem o escopo necessário para esta rota.',
            'action' => 'Crie uma chave com o escopo indicado no erro (Administração → API de conexão) ou use outra chave.',
        ],
        'KEY_EXPIRED' => [
            'severity' => 'aviso',
            'retryable' => false,
            'message' => 'Chave da API de conexão expirada.',
            'action' => 'Crie uma nova chave no Painel e atualize o cliente; a antiga não volta a funcionar.',
        ],
        'RATE_LIMITED' => [
            'severity' => 'aviso',
            'retryable' => true,
            'message' => 'Limite de requisições da chave atingido.',
            'action' => 'Aguarde um minuto e tente de novo; reduza a frequência de chamadas do cliente.',
        ],
        'FINANCIAL_DISABLED' => [
            'severity' => 'aviso',
            'retryable' => false,
            'message' => 'Controle financeiro desativado no Painel.',
            'action' => 'Ative o controle financeiro em Administração para consultar o faturamento; nada é cobrado enquanto estiver desligado.',
        ],
    ];
    return $catalog[$code] ?? [
        'severity' => 'erro',
        'retryable' => true,
        'message' => 'Erro de integração não catalogado (' . $code . ').',
        'action' => 'Consulte a auditoria do Core e o console do módulo; se persistir, registre o código do erro na documentação do módulo.',
    ];
}

/**
 * Ao atualizar um modulo, verifica compatibilidade com cada modulo base
 * associado e, sendo compativel, ja aplica a atualizacao na base
 * (backup previo + patches + versao instalada atualizada).
 */
function autoUpdateModuleDeployments(LocalDbAdapter $db, array $cfg, ?string $slug, array $currentUser, ?array $onlyInstallationIds = null): array {
    $summary = ['updated' => 0, 'skipped' => 0, 'warnings' => [], 'details' => []];
    $sql = "SELECT m.*, d.id AS dep_id, d.installation_id, d.installed_version, d.status AS dep_status
            FROM ext_modules m
            JOIN ext_module_deployments d ON d.module_id = m.id AND d.status = 'active'";
    if ($slug !== null && $slug !== '') {
        $st = $db->prepare($sql . ' WHERE m.slug = ?');
        $st->bind_param('s', $slug);
    } else {
        $st = $db->prepare($sql . ' WHERE d.installed_version <> m.version');
    }
    $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    foreach ($rows as $mod) {
        $moduleId = (int)$mod['id'];
        $instId = (int)$mod['installation_id'];
        $si = $db->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
        $si->bind_param('i', $instId);
        $si->execute();
        $inst = $si->get_result()->fetch_assoc();
        $si->close();
        if (!$inst) continue;
        if ($onlyInstallationIds !== null && !in_array($instId, $onlyInstallationIds, true)) continue;
        $baseLabel = basePluginLabel($inst) . ' — ' . $inst['name'];
        if (!moduleCatalogVersionIsNewer((string)$mod['version'], (string)$mod['installed_version'])
            && version_compare(ltrim(trim((string)$mod['version']), 'vV'), (string)preg_replace('/-parcial$/i', '', ltrim(trim((string)$mod['installed_version']), 'vV')), '<')) {
            // Base com versão maior que o catálogo: nunca "atualizar"
            // para trás (1.8.15m).
            $summary['details'][] = $baseLabel . ': base já está na v' . $mod['installed_version'] . ', acima do catálogo v' . $mod['version'] . ' (nada a atualizar)';
            continue;
        }
        if ((string)$mod['installed_version'] === (string)$mod['version']) {
            // Mesma versão mas arquivo divergente na base: reimplanta.
            $rootReal = resolveEffectiveMaposRoot((string)($inst['mapos_root_path'] ?? ''));
            $vNow = $rootReal ? verifyModuleFilesOnBase((string)$mod['slug'], $rootReal) : ['ok' => false, 'total' => 0, 'divergentes' => [], 'ausentes' => []];
            if ($vNow['total'] > 0 && $vNow['ok']) {
                // Módulo igual não pula a central: Core novo atualiza
                // os arquivos embutidos da base mesmo assim (1.8.0m).
                $centralRes = installPainelConfigCentral($db, $inst);
                foreach ((array)($centralRes['warnings'] ?? []) as $cw) {
                    $summary['warnings'][] = $baseLabel . ' (' . $cw . ')';
                }
                $summary['details'][] = $baseLabel . ': já está na v' . $mod['version'] . ' (arquivos conferem; central sincronizada)';
                continue;
            }
            if ($vNow['total'] === 0) {
                // TV v2.0.3: raiz da base não localizada/pacote sem
                // arquivos NUNCA vira "arquivos conferem" silencioso —
                // era assim que layout velho passava despercebido.
                $summary['warnings'][] = $baseLabel . ': NÃO foi possível conferir os arquivos na base (raiz não localizada ou pacote sem arquivos) — layout pode estar velho; confira o caminho da base e reimplante pelo modal.';
                appendPhpModuleConsole($db, $moduleId, 'WARN', 'verificacao', 'Não foi possível conferir arquivos em ' . $baseLabel . ' (raiz da base não localizada/pacote sem arquivos); reimplantando para garantir.', (string)$inst['name']);
            }
            appendPhpModuleConsole($db, $moduleId, 'WARN', 'verificacao', 'Arquivos na base divergem do pacote v' . $mod['version'] . ' em ' . $baseLabel . ' (' . implode(', ', array_slice(array_merge($vNow['divergentes'], $vNow['ausentes']), 0, 6)) . '); reimplantando.', (string)$inst['name']);
        }
        // Compatibilidade: Core, PHP, recursos e plugin da base.
        $compat = evaluatePhpModuleCompatibility($mod);
        $plugin = basePluginForInstallation($inst);
        $pluginOk = in_array('files', $plugin['capabilities'] ?? [], true);
        if (($compat['status'] ?? '') === 'incompatible' || !$pluginOk) {
            $reason = !$pluginOk
                ? 'plugin da base sem capacidade de arquivos'
                : implode('; ', array_map(fn($c) => $c['detail'], array_filter($compat['checks'] ?? [], fn($c) => empty($c['ok']))));
            $summary['skipped']++;
            $summary['warnings'][] = $baseLabel . ': atualização NÃO aplicada (incompatível: ' . $reason . ')';
            appendPhpModuleConsole($db, $moduleId, 'WARN', 'atualizacao', 'Compatibilidade reprovada para ' . $baseLabel . ': ' . $reason, (string)$inst['name']);
            continue;
        }
        appendPhpModuleConsole($db, $moduleId, 'INFO', 'atualizacao', 'Compatibilidade aprovada com ' . $baseLabel . ' (v' . $mod['installed_version'] . ' -> v' . $mod['version'] . '). Aplicando atualização...', (string)$inst['name']);
        $bkpUid = 'bkp_' . date('YmdHis');
        try {
            $bkp = createAutomaticBackupZip($db, $cfg, 'Atualização ' . moduleDisplayName($mod) . ' v' . $mod['version'] . ' -> ' . $inst['name'], 'full', 'pre_update', $mod, $inst, $currentUser);
            $bkpUid = (string)($bkp['backup_uid'] ?? $bkpUid);
        } catch (Throwable $e) {
            $summary['warnings'][] = $baseLabel . ': aviso no backup (' . $e->getMessage() . ')';
        }
        $patchRes = applyModuleCodePatchesOnDisk($mod, $inst, getMaposTablePrefix($db));
        if (empty($patchRes['ok']) && empty($patchRes['patched'])) {
            $summary['skipped']++;
            foreach ((array)($patchRes['warnings'] ?? []) as $pw) {
                $summary['warnings'][] = $baseLabel . ' (' . $pw . ')';
                appendPhpModuleConsole($db, $moduleId, 'WARN', 'atualizacao', (string)$pw, (string)$inst['name']);
            }
            continue;
        }
        $cfgResUpd = writeModulePainelConfig($db, $inst, (string)$mod['slug']);
        if (empty($cfgResUpd['ok'])) {
            $summary['warnings'][] = $baseLabel . ' (' . (string)($cfgResUpd['warning'] ?? 'configuração do Painel não gravada') . ')';
            appendPhpModuleConsole($db, $moduleId, 'WARN', 'atualizacao', (string)($cfgResUpd['warning'] ?? 'Configuração do Painel não gravada na base.'), (string)$inst['name']);
        }
        // Central de configurações (Core) acompanha toda atualização.
        $centralRes = installPainelConfigCentral($db, $inst);
        foreach ((array)($centralRes['warnings'] ?? []) as $cw) {
            $summary['warnings'][] = $baseLabel . ' (' . $cw . ')';
            appendPhpModuleConsole($db, $moduleId, 'WARN', 'atualizacao', (string)$cw, (string)$inst['name']);
        }
        foreach ((array)($patchRes['warnings'] ?? []) as $pw) {
            $summary['warnings'][] = $baseLabel . ' (' . $pw . ')';
            appendPhpModuleConsole($db, $moduleId, 'WARN', 'atualizacao', (string)$pw, (string)$inst['name']);
        }
        $verifyOk = empty($patchRes['verify']) || ($patchRes['verify']['total'] ?? 0) === 0 || !empty($patchRes['verify']['ok']);
        $connStatus = (!empty($patchRes['ok']) && $verifyOk && !empty($cfgResUpd['ok'])) ? 'connected' : 'disconnected';
        // Versão instalada só avança com arquivo conferindo (senão o modal
        // some e o layout velho fica para sempre sem alerta).
        $newInstalled = $verifyOk ? (string)$mod['version'] : (string)$mod['installed_version'];
        $note = $verifyOk
            ? 'Atualizado para v' . $mod['version'] . ' após importação; arquivos conferem com o pacote (fingerprint ' . (string)($patchRes['verify']['fingerprint'] ?? '—') . ').'
            : 'Atualização NÃO confirmada: arquivo(s) na base divergem do pacote v' . $mod['version'] . '; versão instalada mantida em v' . $mod['installed_version'] . ' para o modal oferecer de novo.';
        $sd = $db->prepare('UPDATE ext_module_deployments SET installed_version = ?, connection_status = ?, compatibility_note = ?, last_backup_uid = ? WHERE id = ?');
        $sd->bind_param('ssssi', $newInstalled, $connStatus, $note, $bkpUid, $mod['dep_id']);
        $sd->execute();
        $sd->close();
        if ($verifyOk) {
            $summary['updated']++;
            $summary['details'][] = $baseLabel . ': atualizado para v' . $mod['version'] . ' (arquivos verificados por SHA-256)';
            appendPhpModuleConsole($db, $moduleId, 'OK', 'verificacao', 'Deploy verificado em ' . $baseLabel . ': v' . $mod['version'] . ', ' . (int)($patchRes['verify']['total'] ?? 0) . ' arquivo(s) conferem com o pacote (fingerprint ' . (string)($patchRes['verify']['fingerprint'] ?? '—') . ', backup ' . $bkpUid . ').', (string)$inst['name']);
        } else {
            $summary['skipped']++;
            $summary['warnings'][] = $baseLabel . ': atualização não confirmada (arquivos divergem do pacote); tente de novo pelo modal.';
            appendPhpModuleConsole($db, $moduleId, 'WARN', 'verificacao', 'Deploy NÃO confirmado em ' . $baseLabel . ': arquivos divergem do pacote v' . $mod['version'] . '.', (string)$inst['name']);
        }
    }
    return $summary;
}

/**
 * Desativar: oculta tudo do modulo dentro da base (menu Extras, snippets e
 * permissoes removidos), mantendo arquivos e tabelas para reativar depois.
 * A chave do modulo deixa de funcionar (deployment inativo).
 */
function deactivateModuleOnBase(LocalDbAdapter $db, array $moduleRow, array $installationRow): array {
    $res = removeModuleCodePatchesOnDisk($moduleRow, $installationRow);
    removeModulePainelConfig($installationRow, (string)$moduleRow['slug']);
    revokeModuleInstallationKeys($db, (int)$installationRow['id'], (string)$moduleRow['slug']);
    $sd = $db->prepare("UPDATE ext_module_deployments SET status = 'inactive', connection_status = 'disconnected', compatibility_note = 'Desativado pelo Painel: oculto na base (menu, telas e integrações removidos).' WHERE module_id = ? AND installation_id = ?");
    $sd->bind_param('ii', $moduleRow['id'], $installationRow['id']);
    $sd->execute();
    $sd->close();
    return $res;
}

function reactivateModuleOnBase(LocalDbAdapter $db, array $moduleRow, array $installationRow): array {
    // Cota de uso: reativar consome/confere como instalar (desativar
    // não liberou; se a cota foi liberada, precisa de saldo).
    if (function_exists('pmstoreCotaPodeInstalar')) {
        $cotaCheck = pmstoreCotaPodeInstalar($db, (string)$moduleRow['slug'],
            (int)$installationRow['id']);
        if (empty($cotaCheck['ok'])) {
            return ['ok' => false, 'blocked' => true, 'patched' => [],
                'warnings' => [(string)($cotaCheck['erro'] ?? 'Sem cota de uso.')]];
        }
    }
    $res = applyModuleCodePatchesOnDisk($moduleRow, $installationRow, getMaposTablePrefix($db));
    $cfgResRe = writeModulePainelConfig($db, $installationRow, (string)$moduleRow['slug']);
    if (empty($cfgResRe['ok'])) $res['warnings'][] = (string)($cfgResRe['warning'] ?? 'Configuração do Painel não gravada na base.');
    // Central de configurações (Core) acompanha toda reativação.
    $centralRes = installPainelConfigCentral($db, $installationRow);
    $res['patched'] = array_merge((array)($res['patched'] ?? []), (array)($centralRes['patched'] ?? []));
    $res['warnings'] = array_merge((array)($res['warnings'] ?? []), (array)($centralRes['warnings'] ?? []));
    $sd = $db->prepare("UPDATE ext_module_deployments SET status = 'active', connection_status = ?, installed_version = ?, compatibility_note = 'Reativado pelo Painel.' WHERE module_id = ? AND installation_id = ?");
    $conn = (!empty($res['ok']) && !empty($cfgResRe['ok'])) ? 'connected' : 'disconnected';
    $sd->bind_param('ssii', $conn, $moduleRow['version'], $moduleRow['id'], $installationRow['id']);
    $sd->execute();
    $sd->close();
    if (function_exists('pmstoreCotaConsumir')) {
        pmstoreCotaConsumir($db, (string)$moduleRow['slug'],
            (int)$installationRow['id']);
    }
    return $res;
}

/** Colisões com arquivo nativo para uma linha do modal pós-importação. */
function pendingRowNativeCollisions(array $row): array {
    $rootReal = resolveEffectiveMaposRoot((string)($row['inst_root_path'] ?? ''));
    if (!$rootReal || !is_dir($rootReal)) return [];
    return moduleNativeFileCollisions((string)($row['slug'] ?? ''), $rootReal);
}

function pendingModuleBaseUpdates(LocalDbAdapter $db, ?string $slug): array {
    $sql = "SELECT m.id AS module_id, m.slug, m.name AS mod_name, m.display_name AS mod_display_name, m.version, m.manifest_json, m.readme_md,
                   d.installation_id, d.installed_version, i.name AS inst_name, i.base_type, i.mapos_root_path AS inst_root_path
            FROM ext_modules m
            JOIN ext_module_deployments d ON d.module_id = m.id AND d.status = 'active'
            JOIN ext_installations i ON i.id = d.installation_id
            WHERE 1=1";
    if ($slug !== null && $slug !== '') {
        $st = $db->prepare($sql . ' AND m.slug = ?');
        $st->bind_param('s', $slug);
    } else {
        $st = $db->prepare($sql);
    }
    $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    // Expansão do Painel não vai para base: fora do modal pós-importação.
    $rows = array_values(array_filter($rows, static fn(array $r): bool => !moduleTargetIsPainel($r)));
    // Controle de versão (1.8.15m, Edgar): pendente só quando o
    // catálogo é maior que o instalado na base. Mesma versão
    // reimportada (mesmo com arquivo divergente/raiz não localizada)
    // não volta ao modal como atualização; a reimplantação de mesma
    // versão acontece na própria importação (autoUpdate).
    $rows = array_values(array_filter($rows, static fn(array $r): bool =>
        moduleCatalogVersionIsNewer((string)$r['version'], (string)$r['installed_version'])));
    foreach ($rows as &$r) {
        $compat = evaluatePhpModuleCompatibility($r);
        $r['compatible'] = ($compat['status'] ?? '') !== 'incompatible';
        $r['compat_detail'] = implode('; ', array_map(fn($c) => $c['detail'], array_filter($compat['checks'] ?? [], fn($c) => empty($c['ok']))));
        $coll = pendingRowNativeCollisions($r);
        if (!empty($coll)) {
            $r['compatible'] = false;
            $r['compat_detail'] = trim($r['compat_detail'] . '; colisão com arquivo nativo da base: ' . implode(', ', $coll) . ' (renomeie controller/rota do módulo)', '; ');
        }
        unset($r['readme_md'], $r['inst_root_path']);
        $r['security'] = moduleSecuritySlim(moduleSecurityForDisplay($db, (string)$r['slug'], (string)$r['version'], (string)$r['installed_version']));
        $r['kind'] = 'update';
        $r['requires'] = moduleRequiredSlugs(['manifest_json' => $r['manifest_json']]);
        unset($r['manifest_json']);
    }
    return $rows;
}

/**
 * Reavalia pendências guardadas (sessão/fila) contra a versão REAL do
 * Painel e o catálogo atual (1.8.1m): pendência criada antes de
 * atualizar o Core não fica "Incompatível" para sempre — ao abrir o
 * modal/aplicar, compatibilidade, detalhe, segurança e versões são
 * recalculados; item que já não é pendente sai da lista.
 */
function refreshPendingBaseUpdates(LocalDbAdapter $db, array $rows): array {
    if (empty($rows)) return $rows;
    try {
        $fresh = pendingModuleBaseActions($db, null);
    } catch (Throwable $e) {
        return $rows;
    }
    $byKey = [];
    foreach ($fresh as $r) {
        $byKey[($r['slug'] ?? '') . '#' . ($r['installation_id'] ?? '') . '#' . ($r['kind'] ?? 'update')] = $r;
    }
    // Mesmas chaves/ordem da lista guardada: os índices que o modal
    // enviou continuam apontando p/ o mesmo item.
    $out = [];
    foreach ($rows as $i => $row) {
        $key = ($row['slug'] ?? '') . '#' . ($row['installation_id'] ?? '') . '#' . ($row['kind'] ?? 'update');
        if (isset($byKey[$key])) $out[$i] = $byKey[$key];
    }
    return $out;
}

/**
 * Instala (deploy) um modulo numa base: backup preventivo, patches de
 * arquivos/menu/permissoes, config+chave do Painel e registro do
 * deployment. Mesmo caminho do botao "Instalar / Associar modulo" e do
 * modal pos-importacao. Retorna [ok, blocked, warnings[], patched[]].
 */
function deployModuleToInstallation(LocalDbAdapter $db, array $cfg, array $mod, array $inst, array $currentUser, string $painelUrl = ''): array {
    $moduleId = (int)$mod['id'];
    $instId = (int)$inst['id'];
    $warnings = [];
    $missingDeps = missingModuleDependenciesOnBase($db, $mod, $instId);
    if (!empty($missingDeps)) {
        $names = implode(', ', array_map(fn($d) => '"' . $d['name'] . '"' . ($d['inCatalog'] ? ' (instale/associe antes nesta base)' : ' (não está no catálogo; importe o módulo primeiro)'), $missingDeps));
        appendPhpModuleConsole($db, $moduleId, 'WARN', 'vinculo', 'Instalação bloqueada em ' . $inst['name'] . ': depende de ' . $names . '.', (string)$inst['name']);
        return ['ok' => false, 'blocked' => true, 'warnings' => [$inst['name'] . ': instalação bloqueada, depende de ' . $names], 'patched' => []];
    }
    $ss = $db->prepare('SELECT status FROM ext_subscriptions WHERE installation_id = ? LIMIT 1');
    $ss->bind_param('i', $instId);
    $ss->execute();
    $sub = $ss->get_result()->fetch_assoc();
    $ss->close();
    if (financialControlEnabled($db) && ($sub['status'] ?? '') === 'suspenso') {
        appendPhpModuleConsole($db, $moduleId, 'WARN', 'instalar', 'Bloqueado por suspensão financeira.', (string)$inst['name']);
        return ['ok' => false, 'blocked' => true, 'warnings' => [$inst['name'] . ': bloqueado por suspensão financeira'], 'patched' => []];
    }
    // Cota de uso PM Store: 1 cota = módulo em 1 MapOS/base. Base
    // nova sem cota disponível não instala; já instalada não consome
    // de novo (atualizar/reimplantar é livre).
    if (function_exists('pmstoreCotaPodeInstalar')) {
        $cotaCheck = pmstoreCotaPodeInstalar($db, (string)$mod['slug'], $instId);
        if (empty($cotaCheck['ok'])) {
            appendPhpModuleConsole($db, $moduleId, 'WARN', 'cota', (string)($cotaCheck['erro'] ?? 'Sem cota de uso.'), (string)$inst['name']);
            return ['ok' => false, 'blocked' => true, 'codigo' => 'sem_cota',
                'warnings' => [$inst['name'] . ': ' . (string)($cotaCheck['erro'] ?? 'sem cota de uso na PM Store')],
                'patched' => []];
        }
    }
    $bkpUid = 'bkp_' . date('YmdHis');
    try {
        $bkp = createAutomaticBackupZip($db, $cfg, 'Instalação ' . moduleDisplayName($mod) . ' v' . $mod['version'] . ' -> ' . $inst['name'], 'full', 'pre_update', $mod, $inst, $currentUser);
        $bkpUid = (string)($bkp['backup_uid'] ?? $bkpUid);
        appendPhpModuleConsole($db, $moduleId, 'INFO', 'backup', 'Backup preventivo criado (' . $bkpUid . ').', (string)$inst['name']);
    } catch (Throwable $bkpErr) {
        $warnings[] = 'Aviso no backup: ' . $bkpErr->getMessage();
    }
    $patchRes = applyModuleCodePatchesOnDisk($mod, $inst, getMaposTablePrefix($db));
    if (empty($patchRes['ok']) && empty($patchRes['patched'])) {
        // Bloqueio total (ex.: colisao com arquivo nativo): nao grava
        // config/chave nem registra deployment ativo de algo nao implantado.
        foreach ((array)($patchRes['warnings'] ?? []) as $pw) {
            $warnings[] = $inst['name'] . ' (' . $pw . ')';
            appendPhpModuleConsole($db, $moduleId, 'WARN', 'instalar', (string)$pw, (string)$inst['name']);
        }
        return ['ok' => false, 'blocked' => true, 'warnings' => $warnings, 'patched' => []];
    }
    $cfgRes = writeModulePainelConfig($db, $inst, (string)$mod['slug'], $painelUrl);
    if (!empty($cfgRes['warning'])) $warnings[] = $inst['name'] . ' (' . $cfgRes['warning'] . ')';
    // Central de configurações (Core) acompanha todo deploy.
    $centralRes = installPainelConfigCentral($db, $inst, $painelUrl);
    foreach ((array)($centralRes['warnings'] ?? []) as $cw) $warnings[] = $inst['name'] . ' (' . $cw . ')';
    $patched = [];
    foreach ((array)($patchRes['patched'] ?? []) as $pf) $patched[] = $inst['name'] . ': ' . $pf;
    foreach ((array)($centralRes['patched'] ?? []) as $pf) $patched[] = $inst['name'] . ': ' . $pf;
    if (!empty($patchRes['patched'])) {
        appendPhpModuleConsole($db, $moduleId, 'OK', 'arquivos', 'Integrado: ' . implode(', ', $patchRes['patched']), (string)$inst['name']);
    }
    foreach ((array)($patchRes['info'] ?? []) as $pi) {
        appendPhpModuleConsole($db, $moduleId, 'INFO', 'info', (string)$pi, (string)$inst['name']);
    }
    foreach ((array)($patchRes['warnings'] ?? []) as $pw) {
        $warnings[] = $inst['name'] . ' (' . $pw . ')';
        appendPhpModuleConsole($db, $moduleId, 'WARN', 'aviso', (string)$pw, (string)$inst['name']);
    }
    $verifyOk = empty($patchRes['verify']) || ($patchRes['verify']['total'] ?? 0) === 0 || !empty($patchRes['verify']['ok']);
    if (!$verifyOk) {
        $warnings[] = $inst['name'] . ': implantação não confirmada — arquivo(s) na base divergem do pacote; o modal vai oferecer a atualização de novo.';
        appendPhpModuleConsole($db, $moduleId, 'WARN', 'verificacao', 'Deploy NÃO confirmado em ' . $inst['name'] . ': ' . implode(', ', array_slice(array_merge($patchRes['verify']['divergentes'] ?? [], $patchRes['verify']['ausentes'] ?? []), 0, 6)) . '.', (string)$inst['name']);
    } else {
        appendPhpModuleConsole($db, $moduleId, 'OK', 'verificacao', 'Deploy verificado em ' . $inst['name'] . ': v' . $mod['version'] . ', ' . (int)($patchRes['verify']['total'] ?? 0) . ' arquivo(s) conferem com o pacote (fingerprint ' . (string)($patchRes['verify']['fingerprint'] ?? '—') . ').', (string)$inst['name']);
    }
    $connStatus = (!empty($patchRes['ok']) && $verifyOk && !empty($cfgRes['ok'])) ? 'connected' : 'disconnected';
    $compatNote = empty($cfgRes['ok'])
        ? 'Arquivos implantados, mas a configuração de acesso ao Painel (URL/chave) não foi gravada na base: o módulo não consegue falar com o Painel. ' . (string)($cfgRes['warning'] ?? '')
        : (!$verifyOk
        ? 'Implantação não confirmada: arquivos divergem do pacote v' . $mod['version'] . ' (ver console).'
        : (!empty($patchRes['patched'])
        ? 'Integrado: ' . implode(', ', array_slice($patchRes['patched'], 0, 5))
        : (!empty($patchRes['warnings']) ? implode(' | ', $patchRes['warnings']) : 'Conectado via PAINEL Master')));
    if ($db->driver === 'sqlite') {
        $sd = $db->prepare(
            "INSERT INTO ext_module_deployments (module_id, installation_id, installed_version, status, connection_status, compatibility_note, last_backup_uid)
             VALUES (?, ?, ?, 'active', ?, ?, ?)
             ON CONFLICT(module_id, installation_id) DO UPDATE SET installed_version=excluded.installed_version, status='active', connection_status=excluded.connection_status, compatibility_note=excluded.compatibility_note, last_backup_uid=excluded.last_backup_uid, updated_at=CURRENT_TIMESTAMP"
        );
    } else {
        $sd = $db->prepare(
            "INSERT INTO ext_module_deployments (module_id, installation_id, installed_version, status, connection_status, compatibility_note, last_backup_uid)
             VALUES (?, ?, ?, 'active', ?, ?, ?)
             ON DUPLICATE KEY UPDATE installed_version=VALUES(installed_version), status='active', connection_status=VALUES(connection_status), compatibility_note=VALUES(compatibility_note), last_backup_uid=VALUES(last_backup_uid)"
        );
    }
    $recordedVersion = $verifyOk ? (string)$mod['version'] : (string)$mod['version'] . '-parcial';
    $sd->bind_param('iissss', $moduleId, $instId, $recordedVersion, $connStatus, $compatNote, $bkpUid);
    $sd->execute();
    $sd->close();
    $um = $db->prepare("UPDATE ext_modules SET status = 'installed', connection_status = 'connected' WHERE id = ?");
    $um->bind_param('i', $moduleId);
    $um->execute();
    $um->close();
    // Instalou: consome 1 cota p/ esta base (idempotente).
    if (function_exists('pmstoreCotaConsumir')) {
        $cotaUso = pmstoreCotaConsumir($db, (string)$mod['slug'], $instId, $currentUser);
        if (empty($cotaUso['ok'])) {
            $warnings[] = $inst['name'] . ': ' . (string)($cotaUso['erro'] ?? 'cota de uso não consumida');
        } elseif (empty($cotaUso['ja_usava']) && !empty($cotaUso['cotas_resumo'])) {
            appendPhpModuleConsole($db, $moduleId, 'INFO', 'cota',
                '1 cota de uso consumida nesta base ('
                . (int)$cotaUso['cotas_resumo']['disponiveis'] . ' disponível(is)).',
                (string)$inst['name']);
        }
    }
    return ['ok' => $verifyOk, 'blocked' => false, 'warnings' => $warnings, 'patched' => $patched, 'verify' => $patchRes['verify'] ?? null];
}

/**
 * Acoes pendentes nas bases para o modal pos-importacao: atualizar onde
 * ja esta implantado (versao antiga) E instalar onde ainda nao esta
 * implantado (modulo novo importado nao fica so no catalogo sem oferta).
 * Com $slug, limita ao modulo recem-importado; sem slug, todos.
 * Linhas: kind=install|update, compatible, compat_detail (inclui
 * dependencia ausente, salvo se a dependencia tambem estiver pendente
 * de instalacao na mesma base — nesse caso instala na ordem certa).
 */
function pendingModuleBaseActions(LocalDbAdapter $db, ?string $slug): array {
    $rows = pendingModuleBaseUpdates($db, $slug);
    $sql = "SELECT m.id AS module_id, m.slug, m.name AS mod_name, m.display_name AS mod_display_name, m.version, m.manifest_json, m.readme_md,
                   i.id AS installation_id, i.name AS inst_name, i.base_type, i.mapos_root_path AS inst_root_path
            FROM ext_modules m
            CROSS JOIN ext_installations i
            WHERE NOT EXISTS (
                SELECT 1 FROM ext_module_deployments d
                WHERE d.module_id = m.id AND d.installation_id = i.id AND d.status = 'active'
            )";
    if ($slug !== null && $slug !== '') {
        $st = $db->prepare($sql . ' AND m.slug = ?');
        $st->bind_param('s', $slug);
    } else {
        $st = $db->prepare($sql);
    }
    $st->execute();
    $installs = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    // Expansão do Painel não vai para base: fora do modal pós-importação.
    $installs = array_values(array_filter($installs, static fn(array $r): bool => !moduleTargetIsPainel($r)));
    // Base sem nenhum módulo instalado (1.8.24m): o modal marca/filtra
    // essas bases de uma vez. Deployment em qualquer módulo conta.
    $depCountByInst = [];
    foreach ($db->query('SELECT installation_id, COUNT(*) AS c FROM ext_module_deployments GROUP BY installation_id')->fetch_all(MYSQLI_ASSOC) as $dc) {
        $depCountByInst[(int)$dc['installation_id']] = (int)$dc['c'];
    }
    foreach ($rows as &$r) $r['base_empty'] = empty($depCountByInst[(int)$r['installation_id']]);
    unset($r);
    foreach ($installs as &$r) $r['base_empty'] = empty($depCountByInst[(int)$r['installation_id']]);
    unset($r);
    // Dependencias tambem pendentes na mesma base satisfazem o vinculo
    // quando aplicadas juntas (ordem de aplicacao: dependencia primeiro).
    $pendingInstallKeys = [];
    foreach ($installs as $r) $pendingInstallKeys[$r['slug'] . '#' . $r['installation_id']] = true;
    foreach ($rows as $r) $pendingInstallKeys[$r['slug'] . '#' . $r['installation_id']] = true;
    foreach ($installs as &$r) {
        $compat = evaluatePhpModuleCompatibility($r);
        $details = array_map(fn($c) => $c['detail'], array_filter($compat['checks'] ?? [], fn($c) => empty($c['ok'])));
        $blocking = ($compat['status'] ?? '') === 'incompatible';
        $plugin = basePluginForInstallation(['base_type' => $r['base_type']]);
        if (!in_array('files', $plugin['capabilities'] ?? [], true)) {
            $details[] = 'plugin da base sem capacidade de arquivos';
            $blocking = true;
        }
        $missing = missingModuleDependenciesOnBase($db, ['manifest_json' => $r['manifest_json']], (int)$r['installation_id']);
        foreach ($missing as $dep) {
            if (empty($pendingInstallKeys[$dep['slug'] . '#' . $r['installation_id']])) {
                $details[] = 'depende de "' . $dep['name'] . '"' . ($dep['inCatalog'] ? ' (instale antes nesta base)' : ' (importe o módulo primeiro)');
                $blocking = true;
            }
        }
        $coll = pendingRowNativeCollisions($r);
        if (!empty($coll)) {
            $details[] = 'colisão com arquivo nativo da base: ' . implode(', ', $coll) . ' (renomeie controller/rota do módulo)';
            $blocking = true;
        }
        $r['compatible'] = !$blocking;
        unset($r['readme_md'], $r['inst_root_path']);
        $r['compat_detail'] = implode('; ', $details);
        $r['installed_version'] = '';
        $r['security'] = moduleSecuritySlim(moduleSecurityForDisplay($db, (string)$r['slug'], (string)$r['version'], ''));
        $r['kind'] = 'install';
        $r['requires'] = moduleRequiredSlugs(['manifest_json' => $r['manifest_json']]);
        unset($r['manifest_json']);
    }
    unset($r);
    $all = array_merge($rows, $installs);
    // Bases onde o modulo JA esta instalado (atualizar) no topo do
    // modal; instalacoes novas depois. Dentro de cada grupo, por base
    // e dependencia antes do dependente (ordem de aplicacao).
    usort($all, function ($a, $b) {
        $ka = (($a['kind'] ?? 'update') === 'update') ? 0 : 1;
        $kb = (($b['kind'] ?? 'update') === 'update') ? 0 : 1;
        if ($ka !== $kb) return $ka <=> $kb;
        if ((int)$a['installation_id'] !== (int)$b['installation_id']) {
            return (int)$a['installation_id'] <=> (int)$b['installation_id'];
        }
        $d = count($a['requires'] ?? []) <=> count($b['requires'] ?? []);
        return $d !== 0 ? $d : strcmp((string)$a['slug'], (string)$b['slug']);
    });
    return $all;
}

/** Fonte do helper único módulo->Painel (distribuído no deploy). */
function pmPainelHelperSource(): string {
    return <<<'PM_HELPER_SRC'
<?php
/**
 * pm_painel_helper.php — ponte ÚNICA módulo -> Painel Master (Core).
 *
 * Distribuído pelo Core a cada deploy/atualização/reativação de módulo
 * (application/helpers/pm_painel_helper.php, com backup prévio e
 * checagem de sintaxe, igual à central de configurações). NÃO editar
 * na base: a próxima implantação sobrescreve. Controller de módulo só
 * delega p/ pm_painel_chamar() mantendo a assinatura painel() dele.
 *
 * Segurança (geração 1.6.25m):
 * - Assinatura HMAC v1 quando a config tem key_id: headers
 *   X-PM-Key-Id/Timestamp/Nonce/Signature e a chave NÃO viaja.
 *   Canônica: v1|método|rota|query ordenada|sha256(corpo)|
 *   usuario_id|usuario_admin|ts|nonce. Chave de assinatura derivada
 *   da module_key (o Core guarda só o verificador derivado).
 * - Sem key_id (config antiga): legado com X-Module-Key, que o Core
 *   registra como auth_mode=legado até o próximo deploy reemitir.
 * - usuario_id/usuario_nome/usuario_admin vêm da SESSÃO da base e
 *   vencem qualquer valor do corpo (corpo não forja usuário).
 * - Erro de comunicação sem URL p/ não-admin (detalhe só admin/log);
 *   painel_url http fora de localhost é recusada antes de enviar.
 * - TLS sempre verificado (peer + host).
 * Licença: MIT
 */

if (!function_exists('pm_painel_cfg')) {

/** Config gravada pelo Core no deploy (application/cache/pm_<slug>_painel.json). */
function pm_painel_cfg(string $slug): ?array
{
    if (!defined('APPPATH')) return null;
    $file = APPPATH . 'cache/pm_' . preg_replace('/[^a-z0-9-]/', '-', strtolower($slug)) . '_painel.json';
    if (!is_file($file)) return null;
    $cfg = json_decode((string)file_get_contents($file), true);
    return is_array($cfg) && $cfg ? $cfg : null;
}

function pm_painel_url_base(array $cfg): string
{
    $url = trim((string)($cfg['painel_url'] ?? ''));
    $url = (string)preg_replace('/[?#].*$/', '', $url);
    while (preg_match('#/index\.php$#i', $url)) {
        $url = (string)preg_replace('#/index\.php$#i', '', $url);
    }
    return rtrim($url, '/');
}

/** [ok, erro] — https sempre; http só localhost (teste local). */
function pm_painel_url_segura(string $url): array
{
    $parts = parse_url($url);
    if (!$parts || empty($parts['scheme']) || empty($parts['host'])) {
        return [false, 'URL do Painel inválida na configuração do módulo.'];
    }
    $scheme = strtolower((string)$parts['scheme']);
    $host = strtolower(trim((string)$parts['host'], '[]'));
    $local = in_array($host, ['localhost', '127.0.0.1', '::1'], true)
        || substr($host, -6) === '.local';
    if ($scheme === 'http' && !$local) {
        return [false, 'URL do Painel em http recusada (chave sem criptografia). '
            . 'Configure a URL https do Painel e reimplante o módulo.'];
    }
    if ($scheme !== 'https' && $scheme !== 'http') {
        return [false, 'URL do Painel deve ser https.'];
    }
    return [true, ''];
}

/** Query canônica p/ assinatura: ordenada, sem api/route/chave. */
function pm_painel_query_canonica(array $query): string
{
    unset($query['api'], $query['route'], $query['_route'], $query['_module_key']);
    ksort($query, SORT_STRING);
    $pares = [];
    foreach ($query as $k => $v) {
        if ($v === null) continue;
        if (is_bool($v)) $v = $v ? '1' : '0';
        elseif (is_array($v)) $v = (string)json_encode($v, JSON_UNESCAPED_UNICODE);
        $pares[] = rawurlencode((string)$k) . '=' . rawurlencode((string)$v);
    }
    return implode('&', $pares);
}

/** usuario_id/admin finais (corpo vence query; sessão já mesclada). */
function pm_painel_usuario_canonico(?array $body, array $query): array
{
    $id = (int)($body['usuario_id'] ?? $query['usuario_id'] ?? 0);
    $adminBruto = $body['usuario_admin'] ?? $query['usuario_admin'] ?? false;
    $admin = ($adminBruto === true || $adminBruto === 1 || $adminBruto === '1') ? 1 : 0;
    return [$id, $admin];
}

function pm_painel_canonica(string $method, string $route, array $query,
    string $bodyHash, int $usuarioId, int $usuarioAdmin, int $ts, string $nonce): string
{
    return implode('|', ['v1', strtoupper($method), trim($route, '/'),
        pm_painel_query_canonica($query), $bodyHash,
        (string)$usuarioId, (string)$usuarioAdmin, (string)$ts, $nonce]);
}

/** Headers HMAC v1 (chave derivada; a module_key não viaja). */
function pm_painel_headers_assinatura(array $cfg, string $method, string $route,
    array $query, string $bodyHash, int $usuarioId, int $usuarioAdmin, int $offset = 0): array
{
    $ts = time() + $offset;
    $nonce = bin2hex(random_bytes(16));
    $canonica = pm_painel_canonica($method, $route, $query, $bodyHash,
        $usuarioId, $usuarioAdmin, $ts, $nonce);
    $derivada = hash_hmac('sha256', 'pm-hmac-v1', (string)$cfg['module_key']);
    return [
        'X-PM-Key-Id: ' . (int)$cfg['key_id'],
        'X-PM-Timestamp: ' . $ts,
        'X-PM-Nonce: ' . $nonce,
        'X-PM-Signature: ' . hash_hmac('sha256', $canonica, $derivada),
    ];
}

/** Hash canônico do multipart: campos ordenados + sha256 do arquivo. */
function pm_painel_multipart_hash(array $fields, string $arquivoCaminho): string
{
    $limpos = [];
    foreach ($fields as $k => $v) {
        if (is_scalar($v) || $v === null) $limpos[(string)$k] = (string)$v;
    }
    ksort($limpos, SORT_STRING);
    $arquivoHash = ($arquivoCaminho !== '' && is_file($arquivoCaminho))
        ? (string)hash_file('sha256', $arquivoCaminho) : '';
    return hash('sha256', 'multipart|' . pm_painel_query_canonica($limpos) . '|' . $arquivoHash);
}

/** Corpo plano (escalares) pode ir no transporte form de reserva (PDV). */
function pm_painel_corpo_plano(?array $body): bool
{
    if ($body === null) return true;
    foreach ($body as $v) if (!is_scalar($v) && $v !== null) return false;
    return true;
}

/** Resposta é do Painel de verdade (JSON da API), não de WAF/erro HTML? */
function pm_painel_resposta_valida(array $r): bool
{
    return !empty($r['json_valido']) && isset($r['json']['apiVersion']);
}

/** Variantes da URL do Painel p/ auto-correção (PDV; só o próprio site). */
function pm_painel_url_variantes(array $cfg, string $slugEsperado = ''): array
{
    $atual = pm_painel_url_base($cfg);
    $candidatas = [$atual];
    $p = parse_url($atual);
    $host = strtolower((string)($p['host'] ?? ''));
    $path = rtrim((string)($p['path'] ?? ''), '/');
    $porta = isset($p['port']) ? ':' . $p['port'] : '';
    if ($host !== '') {
        $hosts = [$host, str_starts_with($host, 'www.') ? substr($host, 4) : 'www.' . $host];
        $hostBase = strtolower((string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
        if ($hostBase !== '') $hosts[] = $hostBase;
        $paths = array_unique([$path, $path . '/app', '/app', '']);
        // https sempre; http só localhost (1.6.25m: chave não viaja
        // sem criptografia p/ host público, nem em variante).
        $esquemas = ['https'];
        $local = in_array($host, ['localhost', '127.0.0.1', '::1'], true)
            || substr($host, -6) === '.local';
        if ($local && strtolower((string)($p['scheme'] ?? '')) === 'http') $esquemas[] = 'http';
        foreach ($esquemas as $esquema) {
            foreach (array_unique($hosts) as $h) {
                foreach ($paths as $caminho) {
                    $candidatas[] = $esquema . '://' . $h . $porta . $caminho;
                }
            }
        }
    }
    $saida = [];
    foreach ($candidatas as $c) {
        $c = rtrim(trim($c), '/');
        if ($c !== '' && !in_array($c, $saida, true)) $saida[] = $c;
    }
    return $saida;
}

/** Regrava painel_url corrigida (mesma chave) com chmod 0640. */
function pm_painel_url_persistir(string $slug, array $cfg, string $urlBase): void
{
    if (!defined('APPPATH') || $slug === '') return;
    $file = APPPATH . 'cache/pm_' . preg_replace('/[^a-z0-9-]/', '-', strtolower($slug)) . '_painel.json';
    if (!is_writable($file) && !is_writable(dirname($file))) return;
    $cfg['painel_url'] = $urlBase;
    $cfg['updated_at'] = date('c');
    @file_put_contents($file, json_encode($cfg, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
    @chmod($file, 0640);
}

/**
 * Uma chamada crua. Devolve diagnóstico sem chave/senha:
 * http/json/url/curl_errno/curl_erro/redirecionamentos/content_type/
 * json_valido/location_host/transporte/url_base (+headers/body se binário).
 */
function pm_painel_chamar_uma(array $cfg, string $urlBase, string $route, string $method,
    ?array $body, array $query, int $timeout, array $opts = []): array
{
    $transporte = (string)($opts['transporte'] ?? 'json');
    $comChave = $opts['com_chave'] ?? true;
    $url = $urlBase . '/index.php?api=modulos&route=' . $route;
    if ($query) $url .= '&' . http_build_query($query);

    $payload = null;
    $bodyHash = hash('sha256', '');
    $multipart = $opts['multipart'] ?? null;
    if (is_array($multipart)) {
        $fields = (array)($multipart['fields'] ?? []);
        $payload = $fields;
        $payload['arquivo'] = new CURLFile(
            (string)$multipart['arquivo_caminho'],
            (string)($multipart['arquivo_tipo'] ?? (mime_content_type((string)$multipart['arquivo_caminho']) ?: 'application/octet-stream')),
            (string)($multipart['arquivo_nome'] ?? 'anexo'));
        $bodyHash = pm_painel_multipart_hash($fields, (string)$multipart['arquivo_caminho']);
    } elseif ($body !== null) {
        if ($transporte === 'form') {
            // Reserva PDV: WAF que bloqueia POST JSON/header da chave.
            // Corpo urlencoded com a chave no campo _module_key
            // (server-side, https, nunca no navegador/log) — legado
            // registrado pelo Core; assinatura não vai neste modo.
            $form = $body;
            $form['_module_key'] = (string)($cfg['module_key'] ?? '');
            $form['_route'] = $route;
            $payload = http_build_query($form);
        } else {
            $payload = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        }
        $bodyHash = hash('sha256', (string)$payload);
    } elseif ($transporte === 'form' && strtoupper($method) === 'POST') {
        $payload = http_build_query(['_module_key' => (string)($cfg['module_key'] ?? ''),
            '_route' => $route]);
        $bodyHash = hash('sha256', (string)$payload);
    }

    $assinado = $comChave && $transporte !== 'form'
        && !empty($cfg['key_id']) && !empty($cfg['module_key']);
    [$usuarioId, $usuarioAdmin] = pm_painel_usuario_canonico(
        is_array($multipart) ? (array)($multipart['fields'] ?? []) : $body, $query);

    $resultado = ['http' => 0, 'json' => [], 'url' => $url, 'curl_errno' => 0,
        'curl_erro' => '', 'redirecionamentos' => 0, 'content_type' => '',
        'json_valido' => false, 'location_host' => '', 'transporte' => $transporte,
        'url_base' => $urlBase, 'assinado' => $assinado, 'headers' => [], 'body' => ''];

    $tentativas = !empty($opts['retry_conexao']) ? 2 : 1;
    for ($tentativa = 0; $tentativa < $tentativas; $tentativa++) {
        $atual = $url;
        $hostOriginal = strtolower((string)(parse_url($url, PHP_URL_HOST) ?? ''));
        for ($salto = 0; $salto <= 3; $salto++) {
            $location = '';
            $headersResposta = [];
            $headers = ['Accept: application/json', 'Accept-Language: pt-BR'];
            if ($comChave && !$assinado && $transporte !== 'form') {
                // Legado: chave nos dois headers (proxy que remove o
                // customizado ainda deixa o Bearer).
                $headers[] = 'X-Module-Key: ' . (string)($cfg['module_key'] ?? '');
                $headers[] = 'Authorization: Bearer ' . (string)($cfg['module_key'] ?? '');
            }
            if ($assinado) {
                // Nonce novo a cada tentativa/salto (anti-replay).
                $headers = array_merge($headers, pm_painel_headers_assinatura(
                    $cfg, $method, $route, $query, $bodyHash,
                    $usuarioId, $usuarioAdmin, (int)($opts['clock_offset'] ?? 0)));
            }
            if ($payload !== null && !is_array($payload)) {
                $headers[] = 'Content-Type: ' . ($transporte === 'form'
                    ? 'application/x-www-form-urlencoded; charset=UTF-8'
                    : 'application/json');
            }
            $ch = curl_init($atual);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => min(8, max(1, $timeout)),
                CURLOPT_CUSTOMREQUEST => strtoupper($method),
                CURLOPT_USERAGENT => (string)($opts['user_agent'] ?? 'PainelMaster-Modulo'),
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HEADERFUNCTION => function ($ch, $linha) use (&$location, &$headersResposta) {
                    $headersResposta[] = trim($linha);
                    if (stripos($linha, 'Location:') === 0) $location = trim(substr($linha, 9));
                    return strlen($linha);
                },
            ]);
            $raw = curl_exec($ch);
            $resultado['http'] = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $resultado['content_type'] = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            $resultado['curl_errno'] = $raw === false ? (int)curl_errno($ch) : 0;
            $resultado['curl_erro'] = $raw === false ? (string)curl_error($ch) : '';
            $resultado['url'] = $atual;
            $resultado['headers'] = $headersResposta;
            if ($raw === false) break;
            if (!empty($opts['seguir_redirect_mesmo_host'])
                && $resultado['http'] >= 300 && $resultado['http'] < 400 && $location !== '') {
                $destino = $location;
                if (str_starts_with($destino, '/')) {
                    $p = parse_url($atual);
                    $destino = ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? '')
                        . (isset($p['port']) ? ':' . $p['port'] : '') . $destino;
                }
                $hostDestino = strtolower((string)(parse_url($destino, PHP_URL_HOST) ?? ''));
                $resultado['location_host'] = $hostDestino;
                if ($hostDestino !== '' && $hostDestino === $hostOriginal && $salto < 3) {
                    $atual = $destino;
                    $resultado['redirecionamentos']++;
                    continue;
                }
                $resultado['json'] = [];
                return $resultado;
            }
            $resultado['body'] = (string)$raw;
            if (!empty($opts['binario'])) {
                $resultado['json_valido'] = false;
                return $resultado;
            }
            $texto = ltrim((string)$raw, "\xEF\xBB\xBF \t\r\n");
            $json = json_decode($texto, true);
            if (!is_array($json)) {
                $ini = strpos($texto, '{'); $fim = strrpos($texto, '}');
                if ($ini !== false && $fim !== false && $fim > $ini) {
                    $json = json_decode(substr($texto, $ini, $fim - $ini + 1), true);
                }
            }
            $resultado['json'] = is_array($json) ? $json : [];
            $resultado['json_valido'] = is_array($json);
            // Relógio da base fora da janela: corrige o offset uma
            // vez com o server_time do Core e repete (nonce novo).
            if (($resultado['json']['error']['code'] ?? '') === 'CLOCK_SKEW'
                && empty($opts['_clock_corrigido'])
                && isset($resultado['json']['error']['server_time'])) {
                $opts['_clock_corrigido'] = true;
                $opts['clock_offset'] = (int)$resultado['json']['error']['server_time'] - time();
                return pm_painel_chamar_uma($cfg, $urlBase, $route, $method,
                    $body, $query, $timeout, $opts);
            }
            return $resultado;
        }
        if (!in_array($resultado['curl_errno'], [6, 7, 56], true)) break;
        usleep(300000);
    }
    return $resultado;
}

/**
 * Chamada completa com auto-recuperação opcional (PDV):
 * JSON assinado/legado -> reserva form -> variantes de URL do
 * próprio site provadas com ping autenticado do slug esperado.
 */
function pm_painel_chamar_com_recuperacao(array $cfg, string $route, string $method,
    ?array $body, array $query, int $timeout, array $opts): array
{
    $urlBase = pm_painel_url_base($cfg);
    $r = pm_painel_chamar_uma($cfg, $urlBase, $route, $method, $body, $query, $timeout, $opts);
    if (empty($opts['recuperacao'])) return $r;
    $codigo = (string)($r['json']['error']['code'] ?? '');
    $precisaReserva = !pm_painel_resposta_valida($r) || $codigo === 'UNAUTHORIZED';
    if (!$precisaReserva) return $r;
    if (pm_painel_corpo_plano($body) && !isset($opts['multipart'])) {
        $rForm = pm_painel_chamar_uma($cfg, $urlBase, $route, $method, $body, $query,
            $timeout, array_merge($opts, ['transporte' => 'form']));
        if (pm_painel_resposta_valida($rForm)) return $rForm;
        if ((int)$rForm['http'] > 0) $r = $rForm;
    }
    $codigo = (string)($r['json']['error']['code'] ?? '');
    if (pm_painel_resposta_valida($r) && $codigo !== 'NOT_FOUND') return $r;
    $slugEsperado = (string)($opts['slug'] ?? '');
    foreach (pm_painel_url_variantes($cfg) as $variante) {
        if ($variante === $urlBase) continue;
        [$segura] = pm_painel_url_segura($variante);
        if (!$segura) continue;
        $ping = pm_painel_chamar_uma($cfg, $variante, 'ping', 'GET', null, [], 8, $opts);
        if (!pm_painel_resposta_valida($ping) || empty($ping['json']['ok'])
            || (string)($ping['json']['data']['module']['slug'] ?? '') !== $slugEsperado) {
            if (pm_painel_corpo_plano($body)) {
                $ping = pm_painel_chamar_uma($cfg, $variante, 'ping', 'POST', [], [], 8,
                    array_merge($opts, ['transporte' => 'form']));
            }
            if (!pm_painel_resposta_valida($ping) || empty($ping['json']['ok'])
                || (string)($ping['json']['data']['module']['slug'] ?? '') !== $slugEsperado) continue;
        }
        $transporte = (string)($ping['transporte'] ?? 'json');
        $rNovo = $route === 'ping' ? $ping
            : pm_painel_chamar_uma($cfg, $variante, $route, $method, $body, $query,
                $timeout, array_merge($opts, ['transporte' => $transporte]));
        if (pm_painel_resposta_valida($rNovo)) {
            pm_painel_url_persistir($slugEsperado, $cfg, $variante);
            $rNovo['url_corrigida'] = $variante;
            return $rNovo;
        }
    }
    return $r;
}

/** Causa provável + ação (PDV), sem chave/senha. */
function pm_painel_causa_provavel(array $r, string $codigo): string
{
    if (($r['curl_errno'] ?? 0) > 0) {
        return match ((int)$r['curl_errno']) {
            6 => 'a base não resolve o endereço do Painel (DNS). Confira a URL pública do Painel e o DNS do servidor',
            7 => 'conexão recusada ao Painel (servidor/porta fora do ar ou firewall). Confira se o Painel está no ar neste endereço',
            28 => 'o Painel demorou demais para responder (timeout). Tente de novo; se repetir, confira a hospedagem do Painel',
            35, 60 => 'falha de SSL ao falar com o Painel (certificado). Confira o certificado HTTPS do endereço do Painel',
            default => 'falha de rede entre a base e o Painel (cURL ' . (int)$r['curl_errno'] . '). Confira a conexão do servidor da base',
        };
    }
    if (($r['http'] ?? 0) >= 300 && ($r['http'] ?? 0) < 400) {
        return 'a URL do Painel gravada nesta base redireciona para outro endereço'
            . (($r['location_host'] ?? '') !== '' ? ' (' . $r['location_host'] . ')' : '')
            . ' e o caixa não segue para outro host (para não vazar a chave). Corrija a URL pública do Painel (https e host finais) e reimplante o módulo pelo Painel';
    }
    return match ($codigo) {
        'UNAUTHORIZED' => 'a chave do módulo gravada nesta base é inválida ou foi revogada. Reimplante/atualize o módulo pelo Painel Master para regravar a chave',
        'MODULE_DISCONNECTED', 'MODULE_INCOMPATIBLE' => 'o módulo está desconectado/desativado (ou incompatível) nesta instalação no Painel. Ative/reimplante o módulo no Painel Master',
        'NOT_FOUND' => 'a rota não foi encontrada neste endereço: a URL do Painel gravada pode estar errada (falta o caminho, ex.: /app) ou o Core está antigo. Confira a URL pública, atualize o Core e reimplante o módulo',
        'BASE_DB_UNREACHABLE' => 'o Painel não conseguiu acessar o banco desta base. Confira o caminho/credenciais da base em Ambientes no Painel',
        'DB_ERROR', 'NOT_INSTALLED' => 'o Painel respondeu que está sem instalação/banco. Conclua a instalação do Painel e tente de novo',
        'METHOD_NOT_ALLOWED' => 'algo no caminho (proxy/redirecionamento da hospedagem) trocou o método da chamada. Confira a URL pública do Painel (https, sem redirecionamento)',
        default => !empty($r['json_valido'])
            ? 'o Painel respondeu um erro inesperado. Atualize Core e módulo para a mesma geração, reimplante o módulo e, se persistir, confira o log do Painel'
            : 'a resposta não veio em JSON (página de erro/bloqueio da hospedagem, WAF ou erro PHP no Painel). Confira o log do Painel e se a hospedagem bloqueia chamadas do servidor da base',
    };
}

/** Mensagem curta p/ operador: causa detalhada vai p/ o log. */
function pm_painel_mensagem_indisponivel(array $r, string $codigo,
    string $prefixo = 'Não foi possível entrar agora'): string
{
    $diag = [];
    if (($r['http'] ?? 0) > 0) $diag[] = 'HTTP ' . (int)$r['http'];
    if (($r['curl_errno'] ?? 0) > 0) $diag[] = 'cURL ' . (int)$r['curl_errno'];
    $diag[] = $codigo !== '' ? $codigo : 'sem_codigo';
    $detalhe = trim((string)($r['json']['error']['diagnostico'] ?? ''));
    if ($detalhe !== '') $diag[] = preg_replace('/[^a-z0-9_]/', '', $detalhe);
    return $prefixo . '. Tente de novo; se repetir, avise o administrador. ('
        . implode(' · ', $diag) . ')';
}

/**
 * Entrada dos controllers. $usuario = sessão da base
 * (usuario_id/nome/admin) ou [] p/ rotas sem usuário da base
 * (app do entregador, TV pública, login do caixa).
 * Retorna ok/data/status/error/code/apiVersion (+chamada, +headers/body).
 */
function pm_painel_chamar(?array $cfg, string $route, string $method = 'GET',
    ?array $body = null, array $query = [], array $usuario = [], array $opts = []): array
{
    $detalheAdmin = !empty($opts['detalhe_admin'])
        || !empty($usuario['usuario_admin']);
    $semConfig = (string)($opts['mensagem_sem_config']
        ?? 'Módulo sem configuração do Painel. Reimplante pelo Painel Master e confira a URL pública do Painel.');
    if (!$cfg || empty($cfg['painel_url'])
        || (($opts['com_chave'] ?? true) && empty($cfg['module_key']))) {
        return ['ok' => false, 'status' => 0, 'code' => 'SEM_CONFIGURACAO',
            'error' => $detalheAdmin ? $semConfig
                : 'Serviço indisponível agora. Tente de novo; se repetir, avise o administrador.'];
    }
    // Rota pode vir com query embutida (PDV: 'pdv/estado&usuario_id=..').
    if (str_contains($route, '&')) {
        [$route, $qs] = explode('&', $route, 2);
        $extra = [];
        parse_str($qs, $extra);
        $query = array_merge($extra, $query);
    }
    $route = trim($route, '/');

    // Sessão vence: corpo/query nunca forjam usuário.
    if ($body !== null) {
        unset($body['usuario_id'], $body['usuario_nome'], $body['usuario_admin']);
        if ($usuario) $body = array_merge($body, $usuario);
    }
    // GET (sem corpo) leva o usuário da sessão na query por padrão:
    // sem isso o backend recebia usuario_id=0 e negava até o admin
    // (bug Faturamento/Financeiro 1.8.0m). Opt-out explícito só p/
    // rota pública/sem usuário.
    $usuarioNaQuery = $opts['usuario_na_query']
        ?? (strtoupper($method) === 'GET' || $body === null);
    if (!empty($usuarioNaQuery)) {
        unset($query['usuario_id'], $query['usuario_nome'], $query['usuario_admin']);
        if ($usuario) $query = array_merge($query, $usuario);
    }
    if (isset($opts['multipart']['fields']) && $usuario) {
        $opts['multipart']['fields'] = array_merge(
            (array)$opts['multipart']['fields'], $usuario);
    }

    $urlBase = pm_painel_url_base($cfg);
    [$segura, $erroUrl] = pm_painel_url_segura($urlBase);
    if (!$segura && empty($opts['recuperacao'])) {
        error_log('[Painel Master][helper] ' . $erroUrl . ' rota=' . $route);
        return ['ok' => false, 'status' => 0, 'code' => 'PAINEL_URL_INSEGURA',
            'error' => $detalheAdmin ? $erroUrl
                : 'Serviço indisponível agora. Tente de novo; se repetir, avise o administrador.'];
    }
    // Com recuperação (PDV), URL http gravada tenta a variante https
    // do mesmo host antes de desistir — chave nunca vai em http.

    $timeout = (int)($opts['timeout'] ?? 60);
    $chamada = pm_painel_chamar_com_recuperacao($cfg, $route, $method,
        $body, $query, $timeout, $opts);
    $status = (int)$chamada['http'];
    $json = (array)$chamada['json'];
    $apiVersion = !empty($json['apiVersion']) ? (string)$json['apiVersion'] : null;

    if (!empty($opts['binario'])) {
        $okBin = $chamada['curl_errno'] === 0 && $status >= 200 && $status < 300;
        return ['ok' => $okBin, 'status' => $status,
            'error' => $okBin ? '' : 'Arquivo indisponível agora.',
            'code' => '', 'apiVersion' => $apiVersion,
            'headers' => $chamada['headers'], 'body' => $chamada['body'],
            'chamada' => $chamada];
    }
    if ($chamada['curl_errno'] > 0 || empty($chamada['json_valido'])) {
        $detalhe = 'Painel inacessível a partir da base: '
            . ($chamada['curl_erro'] !== '' ? $chamada['curl_erro'] : 'resposta não-JSON HTTP ' . $status)
            . ' (' . $chamada['url'] . ')';
        error_log('[Painel Master][helper] ' . $detalhe);
        return ['ok' => false, 'status' => $status,
            'code' => (string)($json['error']['code'] ?? ''),
            'error' => $detalheAdmin ? $detalhe
                : 'Painel inacessível agora. Confira a internet e tente de novo.',
            'apiVersion' => $apiVersion, 'chamada' => $chamada,
            'data' => $json['data'] ?? null];
    }
    if (empty($json['ok'])) {
        $erro = is_array($json['error'] ?? null) ? $json['error'] : [];
        $msg = (string)($erro['message'] ?? '');
        if ($msg === '') {
            $msg = $detalheAdmin
                ? 'Painel respondeu HTTP ' . $status . ' em ' . $chamada['url']
                : 'Não foi possível concluir agora. Tente de novo. (HTTP ' . $status . ')';
        } elseif (!$detalheAdmin) {
            // Mensagem do Core pode citar URL interna: não-admin não vê.
            $msg = (string)preg_replace('#https?://\S+#', '[endereço interno]', $msg);
        }
        if (is_array($erro['erros'] ?? null) && $erro['erros']) {
            $msg .= ' ' . implode(' ', array_map('strval', $erro['erros']));
        }
        return ['ok' => false, 'status' => $status,
            'code' => (string)($erro['code'] ?? ''), 'error' => $msg,
            'apiVersion' => $apiVersion, 'chamada' => $chamada,
            'data' => $json['data'] ?? null, 'erro_detalhe' => $erro];
    }
    return ['ok' => true, 'status' => $status, 'error' => '', 'code' => '',
        'data' => $json['data'] ?? [], 'apiVersion' => $apiVersion,
        'chamada' => $chamada];
}

}
PM_HELPER_SRC;
}

/**
 * Instala/atualiza na base o helper único + deny em application/cache
 * (1.6.25m), mesmo padrão da central: backup prévio, sintaxe conferida,
 * atualizado a cada deploy. O deny (.htaccess + index.html) só é criado
 * se ainda não existir — nunca sobrescreve o da base. A config JSON da
 * chave fica 0640 (writeModulePainelConfig).
 * Retorna ['patched' => [...], 'warnings' => [...]].
 */
function installPmPainelHelper(array $installation): array {
    $patched = [];
    $warnings = [];
    $rootReal = resolveEffectiveMaposRoot(trim((string)($installation['mapos_root_path'] ?? '')));
    if (!$rootReal || !is_dir($rootReal)) {
        return ['patched' => [], 'warnings' => ['Helper do Painel: pasta da base não encontrada.']];
    }
    $source = pmPainelHelperSource();
    if (function_exists('token_get_all') && defined('TOKEN_PARSE')) {
        try {
            token_get_all($source, TOKEN_PARSE);
        } catch (Throwable $e) {
            return ['patched' => [], 'warnings' => ['Helper do Painel com sintaxe inválida (' . $e->getMessage() . '); não instalado.']];
        }
    }
    $backupBase = $rootReal . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR
        . 'backups' . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR
        . 'pm-painel-helper_' . date('Ymd_His');
    $rel = 'application/helpers/pm_painel_helper.php';
    $dest = $rootReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    if (is_file($dest) && (string)@file_get_contents($dest) === $source) {
        $patched[] = $rel . ' (helper, já atual)';
    } else {
        if (!is_dir(dirname($dest))) @mkdir(dirname($dest), 0755, true);
        if (is_file($dest)) {
            $bkp = $backupBase . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
            if (!is_dir(dirname($bkp))) @mkdir(dirname($bkp), 0750, true);
            @copy($dest, $bkp);
        }
        if (safeWriteFile($dest, $source)) {
            if (function_exists('opcache_invalidate')) @opcache_invalidate($dest, true);
            $patched[] = $rel . ' (helper)';
        } else {
            $warnings[] = 'Helper do Painel: falha ao gravar ' . $rel . ' (permissão de escrita).';
        }
    }
    // Deny na pasta das configs com chave, sem sobrescrever o da base.
    $cacheDir = $rootReal . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'cache';
    if (!is_dir($cacheDir)) @mkdir($cacheDir, 0750, true);
    $deny = [
        '.htaccess' => "Require all denied\n<IfModule !mod_authz_core.c>\n  Order deny,allow\n  Deny from all\n</IfModule>\n",
        'index.html' => "<!DOCTYPE html><html><head><title>403 Forbidden</title></head><body><p>Directory access is forbidden.</p></body></html>\n",
    ];
    foreach ($deny as $nome => $conteudo) {
        $alvo = $cacheDir . DIRECTORY_SEPARATOR . $nome;
        if (is_file($alvo)) continue; // deny da base: não mexe
        if (safeWriteFile($alvo, $conteudo)) {
            $patched[] = 'application/cache/' . $nome . ' (deny das chaves)';
        } else {
            $warnings[] = 'Helper do Painel: falha ao criar application/cache/' . $nome . ' (deny).';
        }
    }
    return ['patched' => $patched, 'warnings' => $warnings];
}

/**
 * App do entregador sem 404 (2026-12-12): a pasta física é
 * /entregador, mas o controller do app é Entregador_app. Sem
 * rewrite na pasta (mod_rewrite desligado, AllowOverride
 * restrito, nginx/LiteSpeed sem .htaccess) ou com a pasta não
 * gravada, /entregador e /entregador/ajax_* caíam no roteador da
 * base procurando um controller "Entregador" inexistente = 404
 * da base (a TV não sofre: controller Tv = pasta /tv). No deploy
 * do Entregas o Core garante, com backup prévio: o controller
 * curto Entregador (herda Entregador_app; idêntico ao do pacote
 * novo) e os arquivos da pasta entregador/ que faltarem. Arquivo
 * existente da pasta nunca é sobrescrito (a conferência SHA-256
 * do pacote continua valendo); Entregador.php de outro dono não
 * é tocado, só avisado. Só p/ o slug do Entregas.
 * Retorna ['patched' => [...], 'warnings' => [...]].
 */
function installEntregadorAppNaBase(array $installation): array {
    $patched = [];
    $warnings = [];
    $rootReal = resolveEffectiveMaposRoot(trim((string)($installation['mapos_root_path'] ?? '')));
    if (!$rootReal || !is_dir($rootReal)) {
        return ['patched' => [], 'warnings' => ['App do entregador: pasta da base não encontrada p/ garantir /entregador.']];
    }
    $shim = <<<'PM_ENTREGADOR_SHIM'
<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Controller PÚBLICO: Entregador — rota curta do app do entregador.
 * Autor: Edgar Meireles · MIT.
 *
 * A pasta física é /entregador, mas o controller do app é
 * Entregador_app. Sem rewrite na pasta (mod_rewrite desligado,
 * AllowOverride restrito, nginx/LiteSpeed sem .htaccess ou pasta
 * não gravada no deploy), /entregador e /entregador/ajax_* caem no
 * roteador da base procurando um controller "Entregador" — que não
 * existia, e a resposta era o 404 da base. Este atalho (mesmo
 * padrão do Tv da TV Corporativa) herda tudo do Entregador_app:
 * /entregador, /entregador/ajax_* e /index.php/entregador/ajax_*
 * funcionam com ou sem rewrite e com ou sem a pasta física.
 * Fora do permissions_map: a autenticação é do entregador,
 * validada no Painel (rotas entregas/app/*).
 */
require_once APPPATH . 'controllers/Entregador_app.php';

class Entregador extends Entregador_app
{
}
PM_ENTREGADOR_SHIM;
    $shim .= "\n";
    $pastaIndex = <<<'PM_ENTREGADOR_INDEX'
<?php
/**
 * App do Entregador — endereço limpo /entregador.
 * Autor: Edgar Meireles · MIT.
 *
 * Pasta física na raiz da base (padrão TV /tv): /entregador abre
 * mesmo sem rewrite; o .htaccess ao lado manda /entregador/ajax_*
 * e /entregador/manifest.webmanifest p/ cá. Daqui é o roteamento
 * normal da base: controller público Entregador_app, sem login da
 * base — a autenticação é do entregador, validada no Painel.
 */
$scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/entregador/index.php'));
$dir = rtrim(dirname($scriptName), '/');          // /entregador ou /subpasta/entregador
$baseDir = rtrim(dirname($dir), '/');            // '' ou /subpasta
$path = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/entregador'), PHP_URL_PATH) ?: '/entregador');
$suffix = '';
if ($dir !== '' && strpos($path, $dir) === 0) {
    $suffix = substr($path, strlen($dir));
}
$suffix = preg_replace('#^/index\.php(?=/|$)#', '', (string)$suffix);
$segments = array_values(array_filter(explode('/', (string)$suffix), static function ($s) {
    return $s !== '' && preg_match('/^[A-Za-z0-9_.-]+$/', $s);
}));
$route = 'entregador_app' . ($segments ? '/' . implode('/', $segments) : '');
$query = (string)($_SERVER['QUERY_STRING'] ?? '');
$_SERVER['REQUEST_URI'] = $baseDir . '/index.php/' . $route . ($query !== '' ? '?' . $query : '');
$_SERVER['SCRIPT_NAME'] = $baseDir . '/index.php';
$_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'];
$_SERVER['SCRIPT_FILENAME'] = dirname(__DIR__) . '/index.php';
unset($_SERVER['PATH_INFO'], $_SERVER['ORIG_PATH_INFO']);
chdir(dirname(__DIR__));
require dirname(__DIR__) . '/index.php';
PM_ENTREGADOR_INDEX;
    $pastaIndex .= "\n";
    $arquivos = [
        // rel => [conteúdo, sóSeFaltar]
        'application/controllers/Entregador.php' => [$shim, false],
        'entregador/index.php' => [$pastaIndex, true],
        'entregador/.htaccess' => ["# App do Entregador: /entregador/ajax_* sem index.php na URL.\n"
            . "# Só vale dentro desta pasta; nenhuma rota da base é afetada.\n"
            . "<IfModule mod_rewrite.c>\nRewriteEngine On\n"
            . "RewriteCond %{REQUEST_FILENAME} !-f\n"
            . "RewriteCond %{REQUEST_FILENAME} !-d\n"
            . "RewriteRule ^(.*)$ index.php/$1 [L,QSA]\n</IfModule>\n", true],
        'entregador/manifest.webmanifest' => [json_encode([
            'name' => 'Entregador', 'short_name' => 'Entregador',
            'description' => 'Fila de entregas, rota, valores e perfil do entregador.',
            'lang' => 'pt-BR', 'start_url' => './', 'scope' => './',
            'display' => 'standalone', 'orientation' => 'portrait',
            'background_color' => '#0f172a', 'theme_color' => '#0f172a',
            'icons' => [
                ['src' => '../assets/img/favicon.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '../assets/img/favicon.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n", true],
        'entregador/sw.js' => ["/* Service worker do app do entregador: só a casca, nunca dados logados. */\n"
            . "var CACHE = 'pm-entregador-v1';\nvar CASCA = ['./'];\n"
            . "self.addEventListener('install', function (ev) {\n"
            . "  ev.waitUntil(caches.open(CACHE).then(function (c) { return c.addAll(CASCA); })\n"
            . "    .then(function () { return self.skipWaiting(); }));\n});\n"
            . "self.addEventListener('activate', function (ev) {\n"
            . "  ev.waitUntil(caches.keys().then(function (chaves) {\n"
            . "    return Promise.all(chaves.filter(function (k) { return k !== CACHE; })\n"
            . "      .map(function (k) { return caches.delete(k); }));\n"
            . "  }).then(function () { return self.clients.claim(); }));\n});\n"
            . "self.addEventListener('fetch', function (ev) {\n"
            . "  if (ev.request.method !== 'GET') return;\n"
            . "  ev.respondWith(fetch(ev.request).catch(function () {\n"
            . "    return caches.match('./');\n  }));\n});\n", true],
    ];
    $backupBase = $rootReal . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR
        . 'backups' . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR
        . 'pm-entregador-app_' . date('Ymd_His');
    foreach ($arquivos as $rel => [$conteudo, $soSeFaltar]) {
        $dest = $rootReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        if (is_file($dest)) {
            $atual = (string)@file_get_contents($dest);
            if ($atual === $conteudo || $soSeFaltar) continue;
            // Controller curto divergente: só regrava se for nosso
            // (marcador do app); arquivo de outro dono não se toca.
            if (!str_contains($atual, 'Entregador_app') && !str_contains($atual, 'Painel Master')) {
                $warnings[] = 'App do entregador: já existe ' . $rel . ' de outro dono na base; não sobrescrito — /entregador pode dar 404 até resolver o conflito.';
                continue;
            }
        }
        if (!is_dir(dirname($dest))) @mkdir(dirname($dest), 0755, true);
        if (is_file($dest)) {
            $bkp = $backupBase . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
            if (!is_dir(dirname($bkp))) @mkdir(dirname($bkp), 0750, true);
            @copy($dest, $bkp);
        }
        if (safeWriteFile($dest, $conteudo)) {
            if (function_exists('opcache_invalidate')) @opcache_invalidate($dest, true);
            $patched[] = $rel . ' (app do entregador)';
        } else {
            $warnings[] = 'App do entregador: falha ao gravar ' . $rel . ' (permissão de escrita); /entregador pode dar 404.';
        }
    }
    return ['patched' => $patched, 'warnings' => $warnings];
}

function moduleApiDispatchInterno(LocalDbAdapter $db, array $cfg, array $ctx, string $route, string $method, array $body, array $query): ?array {
    // Modulo licenciado (sem MIT): sem licenca valida neste servidor,
    // o backend nao responde. MIT nunca trava aqui.
    $slugLicenca = (string)($ctx['slug'] ?? $ctx['module_slug'] ?? '');
    if ($slugLicenca !== '' && function_exists('licencaModuloValida')
        && !licencaModuloValida($db, $slugLicenca)) {
        $estadoLicenca = licencaModuloEstado($db, $slugLicenca);
        return ['ok' => false, 'status' => 403,
            'error' => $estadoLicenca['mensagem'] ?? 'Modulo aguardando ativacao da licenca.',
            'codigo' => $estadoLicenca['codigo'] ?? 'licenca_invalida'];
    }
    // Cota de uso PM Store: backend só responde p/ base com cota
    // (1 cota = 1 MapOS/base). Sem base identificada, não trava.
    $instCota = (int)($ctx['installation_id'] ?? 0);
    if ($slugLicenca !== '' && $instCota > 0
            && function_exists('pmstoreCotaPodeInstalar')) {
        $cotaCheck = pmstoreCotaPodeInstalar($db, $slugLicenca, $instCota);
        if (empty($cotaCheck['ok'])
                || (!empty($cotaCheck['precisa_cota']) && empty($cotaCheck['ja_usa']))) {
            return ['ok' => false, 'status' => 403,
                'error' => (string)($cotaCheck['erro']
                    ?? 'Sem cota de uso p/ esta base. Compre cotas na PM Store.'),
                'codigo' => 'sem_cota'];
        }
        // Deployment ativo já conferido acima; uso legado registrado
        // na conferência. Uso comprado é consumido na instalação.
    }
    return moduleApiEntregas($db, $cfg, $ctx, $route, $method, $body, $query)
        ?? moduleApiEtiquetas($db, $cfg, $ctx, $route, $method, $body, $query)
        ?? moduleApiCompras($db, $cfg, $ctx, $route, $method, $body, $query)
        ?? moduleApiFaturamento($db, $cfg, $ctx, $route, $method, $body, $query)
        ?? moduleApiInventario($db, $cfg, $ctx, $route, $method, $body, $query)
        ?? moduleApiPdv($db, $cfg, $ctx, $route, $method, $body, $query)
        ?? moduleApiEquipamentos($db, $cfg, $ctx, $route, $method, $body, $query)
        ?? moduleApiTransferir($db, $cfg, $ctx, $route, $method, $body, $query)
        ?? moduleApiRelatorios($db, $cfg, $ctx, $route, $method, $body, $query)
        ?? moduleApiCrediario($db, $cfg, $ctx, $route, $method, $body, $query)
        ?? moduleApiClientePagamentos($db, $cfg, $ctx, $route, $method, $body, $query)
        ?? moduleApiTv($db, $cfg, $ctx, $route, $method, $body, $query)
        ?? moduleApiComunicacao($db, $cfg, $ctx, $route, $method, $body, $query)
        ?? moduleApiTutorial($db, $cfg, $ctx, $route, $method, $body, $query)
        ?? moduleApiFuncoesExtras($db, $cfg, $ctx, $route, $method, $body, $query)
        ?? moduleApiIntegracoesExternas($db, $cfg, $ctx, $route, $method, $body, $query)
        ?? moduleApiMultifiliais($db, $cfg, $ctx, $route, $method, $body, $query)
    ?? moduleApiPrecosEstoque($db, $cfg, $ctx, $route, $method, $body, $query)
    ?? moduleApiFranquia($db, $cfg, $ctx, $route, $method, $body, $query)
    ?? moduleApiRh($db, $cfg, $ctx, $route, $method, $body, $query)
    ?? moduleApiContratos($db, $cfg, $ctx, $route, $method, $body, $query)
    ?? moduleApiPedidosBancada($db, $cfg, $ctx, $route, $method, $body, $query);
}
