<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: api-conexao
 * API de conexão somente leitura (chaves escopadas, rate-limit, handler).
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */


/* ---------------------------------------------------------------------
 * API de conexão do Painel (chave escopada, somente leitura)
 * ------------------------------------------------------------------- */

function ensureConnectionApiSchema(LocalDbAdapter $db): void {
    frenteCExecDdl($db, [
        "CREATE TABLE IF NOT EXISTS ext_connection_keys (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            label TEXT NOT NULL DEFAULT '',
            key_prefix TEXT NOT NULL DEFAULT '',
            key_hash TEXT NOT NULL UNIQUE,
            scopes_json TEXT NOT NULL DEFAULT '[]',
            active INTEGER NOT NULL DEFAULT 1,
            expires_at TEXT NULL,
            last_used_at TEXT NULL,
            last_used_ip TEXT NULL,
            use_count INTEGER NOT NULL DEFAULT 0,
            created_by TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            revoked_at TEXT NULL
        )",
        "CREATE TABLE IF NOT EXISTS ext_connection_key_usage (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            key_id INTEGER NOT NULL,
            route TEXT NOT NULL DEFAULT '',
            method TEXT NOT NULL DEFAULT 'GET',
            status_code INTEGER NOT NULL DEFAULT 200,
            ip TEXT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE INDEX IF NOT EXISTS idx_conn_usage_key ON ext_connection_key_usage(key_id, created_at)",
    ], [
        "CREATE TABLE IF NOT EXISTS ext_connection_keys (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            label VARCHAR(180) NOT NULL DEFAULT '',
            key_prefix VARCHAR(24) NOT NULL DEFAULT '',
            key_hash VARCHAR(64) NOT NULL,
            scopes_json TEXT NOT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            expires_at DATETIME NULL, last_used_at DATETIME NULL,
            last_used_ip VARCHAR(64) NULL, use_count BIGINT NOT NULL DEFAULT 0,
            created_by VARCHAR(180) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            revoked_at DATETIME NULL,
            PRIMARY KEY (id), UNIQUE KEY uq_conn_key_hash (key_hash)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS ext_connection_key_usage (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            key_id INT NOT NULL, route VARCHAR(190) NOT NULL DEFAULT '',
            method VARCHAR(10) NOT NULL DEFAULT 'GET',
            status_code INT NOT NULL DEFAULT 200, ip VARCHAR(64) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id), KEY idx_conn_usage_key (key_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ]);
}

/** Escopos disponíveis na API de conexão (somente leitura). */
function connectionApiScopes(): array {
    return [
        'read:status' => 'Status/saúde do Painel (versões, contagens, avisos)',
        'read:installations' => 'Instalações/bases (sem credencial, sem caminho no servidor)',
        'read:modules' => 'Módulos do catálogo, implantados, versões e estado',
        'read:billing' => 'Faturamento de módulos (preços, faturas, relatórios)',
        'read:credits' => 'Créditos (saldos, extrato, relatórios de consumo/recargas)',
        'write:credits' => 'Creditar saldo (gateway/webhook, idempotente por external_key)',
    ];
}

/** Cria chave; retorna a chave pura UMA vez (banco guarda só o hash). */
function connectionKeyCreate(LocalDbAdapter $db, string $label, array $scopes, int $expiresDays, array $actor): array {
    ensureConnectionApiSchema($db);
    $scopes = array_values(array_intersect(array_map('strval', $scopes), array_keys(connectionApiScopes())));
    if (empty($scopes)) return ['ok' => false, 'error' => 'Selecione ao menos um escopo.'];
    $plain = 'pmc_' . bin2hex(random_bytes(24));
    $expiresAt = $expiresDays > 0 ? date('Y-m-d H:i:s', time() + $expiresDays * 86400) : null;
    frenteCDbExec($db,
        'INSERT INTO ext_connection_keys (label, key_prefix, key_hash, scopes_json, expires_at, created_by) VALUES (?, ?, ?, ?, ?, ?)',
        'ssssss', [trim($label) ?: 'Chave de conexão', substr($plain, 0, 12), hash('sha256', $plain),
            json_encode($scopes), $expiresAt, (string)($actor['name'] ?? '')]);
    $keyId = $db->lastInsertId();
    recordAudit($db, 'SUCCESS', 'seguranca', 'connection.key.create',
        'Chave da API de conexão criada ("' . (trim($label) ?: 'sem rótulo') . '", escopos: '
        . implode(', ', $scopes) . ($expiresAt ? ', expira ' . $expiresAt : ', sem expiração') . ').', $actor);
    return ['ok' => true, 'key' => $plain, 'keyId' => $keyId, 'scopes' => $scopes, 'expiresAt' => $expiresAt];
}

function connectionKeyRevoke(LocalDbAdapter $db, int $keyId, array $actor): array {
    ensureConnectionApiSchema($db);
    $row = frenteCDbOne($db, 'SELECT label FROM ext_connection_keys WHERE id = ? AND active = 1 LIMIT 1', 'i', [$keyId]);
    if (!$row) return ['ok' => false, 'error' => 'Chave não encontrada ou já revogada.'];
    frenteCDbExec($db,
        'UPDATE ext_connection_keys SET active = 0, revoked_at = CURRENT_TIMESTAMP WHERE id = ?', 'i', [$keyId]);
    recordAudit($db, 'WARN', 'seguranca', 'connection.key.revoke',
        'Chave da API de conexão revogada ("' . $row['label'] . '", #' . $keyId . ').', $actor);
    return ['ok' => true];
}

/** Lista chaves sem hash (tela do Painel). */
function connectionKeyList(LocalDbAdapter $db): array {
    ensureConnectionApiSchema($db);
    return frenteCDbAll($db,
        'SELECT id, label, key_prefix, scopes_json, active, expires_at, last_used_at, last_used_ip,
                use_count, created_by, created_at, revoked_at
         FROM ext_connection_keys ORDER BY id DESC');
}

/**
 * Autentica a chave pura. Retorna [row|null, errorCode|null]:
 * UNAUTHORIZED (inválida/revogada) ou KEY_EXPIRED.
 */
function connectionApiAuthenticate(LocalDbAdapter $db, string $plainKey): array {
    ensureConnectionApiSchema($db);
    if ($plainKey === '') return [null, 'UNAUTHORIZED'];
    $row = frenteCDbOne($db,
        'SELECT * FROM ext_connection_keys WHERE key_hash = ? LIMIT 1', 's', [hash('sha256', $plainKey)]);
    if (!$row || empty($row['active'])) return [null, 'UNAUTHORIZED'];
    if (!empty($row['expires_at']) && strtotime((string)$row['expires_at']) < time()) {
        return [null, 'KEY_EXPIRED'];
    }
    $row['scopes'] = json_decode((string)$row['scopes_json'], true) ?: [];
    return [$row, null];
}

/** Rate-limit simples: N requisições por minuto por chave. */
function connectionApiRateLimitOk(LocalDbAdapter $db, int $keyId, int $perMinute = 120): bool {
    ensureConnectionApiSchema($db);
    $since = date('Y-m-d H:i:s', time() - 60);
    $row = frenteCDbOne($db,
        'SELECT COUNT(*) AS c FROM ext_connection_key_usage WHERE key_id = ? AND created_at >= ?',
        'is', [$keyId, $since]);
    return (int)($row['c'] ?? 0) < $perMinute;
}

function connectionApiLogUsage(LocalDbAdapter $db, int $keyId, string $route, string $method, int $statusCode, string $ip): void {
    try {
        ensureConnectionApiSchema($db);
        frenteCDbExec($db,
            'INSERT INTO ext_connection_key_usage (key_id, route, method, status_code, ip) VALUES (?, ?, ?, ?, ?)',
            'issis', [$keyId, $route, $method, $statusCode, $ip]);
        frenteCDbExec($db,
            'UPDATE ext_connection_keys SET last_used_at = CURRENT_TIMESTAMP, last_used_ip = ?, use_count = use_count + 1 WHERE id = ?',
            'si', [$ip, $keyId]);
    } catch (Throwable $e) { /* auditoria de uso nunca derruba a rota */ }
}

function connectionApiError(string $code, string $message, int $status): array {
    return [$status, ['ok' => false, 'error' => [
        'code' => $code, 'message' => $message,
        'treatment' => integrationErrorTreatment($code),
    ]]];
}

/**
 * Núcleo da API de conexão (somente leitura). $auth:
 *  ['type' => 'key', 'key' => linha da chave com scopes]
 *  ['type' => 'expansion', 'slug' => ..., 'scopes' => [...]]
 * Retorna [httpStatus, payload]. Nunca expõe credencial de base.
 */
function connectionApiHandle(LocalDbAdapter $db, string $route, string $method, array $query, ?array $auth, array $body = []): array {
    $route = trim($route, '/');
    if ($route === '' || $route === 'health') {
        return [200, ['ok' => true, 'data' => [
            'service' => 'PAINEL Master — API de conexão',
            'panelVersion' => PAINEL_MASTER_VERSION,
            'routes' => ['status', 'installations', 'installations/{id}', 'modules', 'modules/{slug}',
                'expansions', 'billing/prices', 'billing/invoices', 'billing/invoices/{id}',
                'billing/reports', 'credits/balances', 'credits/statement', 'credits/reports',
                'POST credits/credit', 'errors/{code}', 'me'],
        ]]];
    }
    // Única escrita: creditar saldo (gateway), escopo write:credits.
    $isCreditWrite = strtoupper($method) === 'POST' && $route === 'credits/credit';
    if (strtoupper($method) !== 'GET' && !$isCreditWrite) {
        return connectionApiError('METHOD_NOT_ALLOWED', 'API de conexão é somente leitura (GET), exceto POST credits/credit com escopo write:credits.', 405);
    }
    if (!$auth) {
        return connectionApiError('UNAUTHORIZED', 'Informe a chave em X-API-Key ou Authorization: Bearer.', 401);
    }
    $scopes = (array)($auth['scopes'] ?? []);
    $needScope = static function (string $scope) use ($scopes): ?array {
        return in_array($scope, $scopes, true) ? null
            : connectionApiError('SCOPE_DENIED', 'Escopo necessário: ' . $scope . '.', 403);
    };
    $billingGuard = static function () use ($db): ?array {
        return financialControlEnabled($db) ? null
            : connectionApiError('FINANCIAL_DISABLED', 'Controle financeiro desativado em Administração; faturamento indisponível.', 403);
    };

    if ($route === 'me') {
        return [200, ['ok' => true, 'data' => [
            'authType' => (string)($auth['type'] ?? 'key'),
            'label' => (string)($auth['label'] ?? ($auth['slug'] ?? '')),
            'scopes' => $scopes,
        ]]];
    }
    if ($route === 'status') {
        if ($err = $needScope('read:status')) return $err;
        $counts = [
            'installations' => (int)(frenteCDbOne($db, 'SELECT COUNT(*) AS c FROM ext_installations')['c'] ?? 0),
            'modules' => (int)(frenteCDbOne($db, 'SELECT COUNT(*) AS c FROM ext_modules')['c'] ?? 0),
            'deploymentsActive' => (int)(frenteCDbOne($db, "SELECT COUNT(*) AS c FROM ext_module_deployments WHERE status = 'active'")['c'] ?? 0),
        ];
        $warning = billingOverdueWarning($db);
        return [200, ['ok' => true, 'data' => [
            'panelVersion' => PAINEL_MASTER_VERSION,
            'phpVersion' => PHP_VERSION,
            'financialControlEnabled' => financialControlEnabled($db),
            'counts' => $counts,
            'billingOverdueWarning' => $warning,
            'creditLowBalanceWarning' => creditLowBalanceWarning($db),
            'capabilities' => array_keys(getPainelCapabilities()),
        ]]];
    }
    if ($route === 'installations' || preg_match('#^installations/(\d+)$#', $route, $m)) {
        if ($err = $needScope('read:installations')) return $err;
        $sql = 'SELECT id, name, url, base_type, mapos_version, environment, status,
                       last_test_status, last_tested_at, responsible
                FROM ext_installations';
        $rows = isset($m[1])
            ? frenteCDbAll($db, $sql . ' WHERE id = ? LIMIT 1', 'i', [(int)$m[1]])
            : frenteCDbAll($db, $sql . ' ORDER BY id ASC');
        if (isset($m[1]) && empty($rows)) return connectionApiError('NOT_FOUND', 'Instalação não encontrada.', 404);
        return [200, ['ok' => true, 'data' => isset($m[1]) ? ['installation' => $rows[0]] : ['installations' => $rows]]];
    }
    if ($route === 'modules' || preg_match('#^modules/([a-z0-9-]+)$#', $route, $m)) {
        if ($err = $needScope('read:modules')) return $err;
        $sql = 'SELECT id, slug, name, display_name, description, category, version, status, manifest_json FROM ext_modules';
        $rows = isset($m[1])
            ? frenteCDbAll($db, $sql . ' WHERE slug = ? LIMIT 1', 's', [$m[1]])
            : frenteCDbAll($db, $sql . ' ORDER BY name ASC');
        if (isset($m[1]) && empty($rows)) return connectionApiError('NOT_FOUND', 'Módulo não encontrado.', 404);
        $modules = [];
        foreach ($rows as $row) {
            $manifest = json_decode((string)$row['manifest_json'], true) ?: [];
            $deployments = frenteCDbAll($db,
                'SELECT d.installation_id, i.name AS installation_name, d.installed_version, d.status, d.connection_status
                 FROM ext_module_deployments d JOIN ext_installations i ON i.id = d.installation_id
                 WHERE d.module_id = ? ORDER BY d.installation_id ASC', 'i', [(int)$row['id']]);
            $modules[] = [
                'slug' => (string)$row['slug'],
                'name' => moduleDisplayName($row),
                'description' => (string)$row['description'],
                'category' => (string)$row['category'],
                'version' => (string)$row['version'],
                'status' => (string)$row['status'],
                'target' => moduleTarget($manifest),
                'tier' => resolvePhpModuleTier($row),
                'requiresModules' => array_values((array)($manifest['requiresModules'] ?? [])),
                'deployments' => $deployments,
            ];
        }
        return [200, ['ok' => true, 'data' => isset($m[1]) ? ['module' => $modules[0]] : ['modules' => $modules]]];
    }
    if ($route === 'expansions') {
        if ($err = $needScope('read:modules')) return $err;
        ensurePainelExpansionSchema($db);
        $rows = frenteCDbAll($db,
            'SELECT e.slug, e.installed_version, e.status, e.screens_json, e.scopes_json, m.name, m.display_name, m.version
             FROM ext_painel_expansions e JOIN ext_modules m ON m.id = e.module_id ORDER BY m.name ASC');
        $expansions = array_map(static fn(array $r): array => [
            'slug' => (string)$r['slug'], 'name' => moduleDisplayName($r),
            'version' => (string)$r['version'], 'installedVersion' => (string)$r['installed_version'],
            'status' => (string)$r['status'],
            'screens' => json_decode((string)$r['screens_json'], true) ?: [],
            'scopes' => json_decode((string)$r['scopes_json'], true) ?: [],
        ], $rows);
        return [200, ['ok' => true, 'data' => ['expansions' => $expansions]]];
    }
    if ($route === 'expansion/config') {
        // Só a própria expansão (ponte da tela) lê suas configurações.
        if (($auth['type'] ?? '') !== 'expansion' || empty($auth['slug'])) {
            return connectionApiError('SCOPE_DENIED', 'Rota exclusiva da tela da expansão.', 403);
        }
        $mod = frenteCDbOne($db, 'SELECT * FROM ext_modules WHERE slug = ? LIMIT 1', 's', [(string)$auth['slug']]);
        if (!$mod) return connectionApiError('NOT_FOUND', 'Expansão não encontrada.', 404);
        $cfg = painelExpansionConfigEffective($db, $mod);
        return [200, ['ok' => true, 'data' => ['config' => $cfg['values']]]];
    }
    if (str_starts_with($route, 'billing/')) {
        if ($err = $needScope('read:billing')) return $err;
        if ($err = $billingGuard()) return $err;
        if ($route === 'billing/prices') {
            $prices = frenteCDbAll($db,
                'SELECT p.module_slug, p.installation_id, i.name AS installation_name, p.price_cents,
                        p.period_type, p.active, p.notes, p.updated_at
                 FROM ext_module_prices p LEFT JOIN ext_installations i ON i.id = p.installation_id
                 ORDER BY p.module_slug ASC, p.installation_id ASC');
            return [200, ['ok' => true, 'data' => ['prices' => $prices]]];
        }
        if ($route === 'billing/invoices' || preg_match('#^billing/invoices/(\d+)$#', $route, $m)) {
            $filters = ['limit' => (int)($query['limit'] ?? 100)];
            if (!empty($query['status'])) $filters['status'] = (string)$query['status'];
            if (!empty($query['installation_id'])) $filters['installation_id'] = (int)$query['installation_id'];
            if (!empty($query['period'])) $filters['reference_period'] = (string)$query['period'];
            $invoices = billingListInvoices($db, $filters);
            if (isset($m[1])) {
                foreach ($invoices as $inv) {
                    if ((int)$inv['id'] === (int)$m[1]) {
                        return [200, ['ok' => true, 'data' => ['invoice' => $inv]]];
                    }
                }
                // Fora do limite/filtro: busca direto.
                $one = billingListInvoices($db, ['limit' => 500]);
                foreach ($one as $inv) {
                    if ((int)$inv['id'] === (int)$m[1]) return [200, ['ok' => true, 'data' => ['invoice' => $inv]]];
                }
                return connectionApiError('NOT_FOUND', 'Fatura não encontrada.', 404);
            }
            return [200, ['ok' => true, 'data' => ['invoices' => $invoices]]];
        }
        if ($route === 'billing/reports') {
            $report = billingReports($db, (string)($query['from'] ?? ''), (string)($query['to'] ?? ''));
            return [200, ['ok' => true, 'data' => ['report' => $report, 'registry' => billingReportRegistry()]]];
        }
    }
    if (str_starts_with($route, 'credits/')) {
        if ($err = $billingGuard()) return $err;
        if ($route === 'credits/credit') {
            if ($err = $needScope('write:credits')) return $err;
            $externalKey = trim((string)($body['external_key'] ?? ''));
            if ($externalKey === '') {
                return connectionApiError('VALIDATION', 'Informe external_key (idempotência do pagamento no gateway).', 422);
            }
            $actor = ['name' => 'API de conexão (' . (string)($auth['label'] ?? $auth['slug'] ?? 'chave') . ')',
                      'email' => '', 'role' => 'api'];
            $res = creditAdd($db, (int)($body['installation_id'] ?? 0), (int)($body['amount_cents'] ?? 0),
                trim((string)($body['reason'] ?? 'Crédito via gateway/API')), $actor,
                (string)($body['source'] ?? 'gateway'), $externalKey);
            if (empty($res['ok'])) return connectionApiError('VALIDATION', (string)($res['error'] ?? 'Crédito recusado.'), 422);
            return [200, ['ok' => true, 'data' => [
                'duplicate' => !empty($res['duplicate']), 'ledgerId' => (int)$res['ledgerId'],
                'balanceCents' => (int)$res['balanceCents'],
            ]]];
        }
        if ($err = $needScope('read:credits')) return $err;
        if ($route === 'credits/balances') {
            $report = creditReports($db);
            return [200, ['ok' => true, 'data' => ['balances' => $report['balances'],
                'lowBalanceLimitCents' => $report['lowBalanceLimitCents']]]];
        }
        if ($route === 'credits/statement') {
            $instId = !empty($query['installation_id']) ? (int)$query['installation_id'] : null;
            return [200, ['ok' => true, 'data' => ['statement' => creditStatement($db, $instId, (int)($query['limit'] ?? 100))]]];
        }
        if ($route === 'credits/reports') {
            return [200, ['ok' => true, 'data' => [
                'report' => creditReports($db, (string)($query['from'] ?? ''), (string)($query['to'] ?? '')),
                'registry' => array_values(array_filter(billingReportRegistry(),
                    static fn(array $r): bool => str_starts_with((string)$r['id'], 'creditos-'))),
            ]]];
        }
    }
    if (preg_match('#^errors/([A-Z_]+)$#', $route, $m)) {
        return [200, ['ok' => true, 'data' => ['code' => $m[1], 'treatment' => integrationErrorTreatment($m[1])]]];
    }
    return connectionApiError('NOT_FOUND', 'Rota não encontrada na API de conexão: ' . $route, 404);
}
