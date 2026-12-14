<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: core
 * Núcleo: sessão/CSRF, banco local (LocalDb*), config, schema, settings, servidor, tokens, auditoria, HTTP/JSON.
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */


function startSecureSession(): void {
    sendSecurityHeaders();
    if (session_status() === PHP_SESSION_NONE) {
        @ini_set('session.use_strict_mode', '1');
        @ini_set('session.use_only_cookies', '1');
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? null) == 443)
            || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
        if (!headers_sent()) {
            @session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'httponly' => true,
                'secure' => $isHttps,
                'samesite' => 'Lax',
            ]);
        }
        if (!@session_start()) {
            $fallbackDir = dirname(__DIR__) . '/storage/sessions';
            if (!is_dir($fallbackDir)) {
                @mkdir($fallbackDir, 0755, true);
            }
            if (is_dir($fallbackDir) && is_writable($fallbackDir)) {
                @session_save_path($fallbackDir);
                @session_start();
            }
        }
    }
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

function verifyCsrf(): void {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals((string)($_SESSION['csrf_token'] ?? ''), $token)) {
        http_response_code(403);
        exit('Token CSRF inválido. Recarregue a página e tente novamente.');
    }
}

class LocalDbResult {
    private array $rows;
    private int $index = 0;

    public function __construct(array $rows) {
        $this->rows = $rows;
    }

    public function fetch_assoc(): ?array {
        if ($this->index >= count($this->rows)) return null;
        return $this->rows[$this->index++];
    }

    public function fetch_all(int $mode = 1): array {
        return $this->rows;
    }
}

class LocalDbStmt {
    private PDOStatement $stmt;
    private array $params = [];

    public function __construct(PDOStatement $stmt) {
        $this->stmt = $stmt;
    }

    public function bind_param(string $types, &...$vars): bool {
        $this->params = [];
        foreach ($vars as $v) {
            $this->params[] = $v;
        }
        return true;
    }

    public function execute(): bool {
        return $this->stmt->execute($this->params);
    }

    public function get_result(): LocalDbResult {
        $rows = $this->stmt->columnCount() > 0 ? $this->stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        return new LocalDbResult($rows);
    }

    public function close(): bool {
        $this->stmt->closeCursor();
        return true;
    }
}

class LocalDbAdapter {
    public ?mysqli $mysqli = null;
    public ?PDO $pdo = null;
    public string $driver = 'sqlite';
    public int $insert_id = 0;

    public function __construct(array $cfg) {
        $driver = (string)($cfg['db_driver'] ?? 'mysqli');
        if ($driver === 'sqlite') {
            if (!extension_loaded('pdo_sqlite')) {
                throw new RuntimeException('A extensão PHP pdo_sqlite não está ativa neste servidor. Ative pdo_sqlite no cPanel/PHP ou configure o modo MySQLi.');
            }
            $this->driver = 'sqlite';
            $dbFile = (string)($cfg['sqlite_path'] ?? (dirname(__DIR__) . '/storage/database/painel_master.sqlite'));
            $dir = dirname($dbFile);
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            $this->pdo = new PDO('sqlite:' . $dbFile);
            $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->pdo->exec('PRAGMA foreign_keys = ON;');
            // WAL pode falhar em alguns sistemas de arquivos NFS compartilhados; ignora silenciosamente nesse caso
            try { $this->pdo->exec('PRAGMA journal_mode = WAL;'); } catch (Throwable $e) {}
            try { $this->pdo->exec('PRAGMA busy_timeout = 5000;'); } catch (Throwable $e) {}
        } else {
            if (!extension_loaded('mysqli')) {
                throw new RuntimeException('A extensão PHP mysqli não está ativa neste servidor.');
            }
            $this->driver = 'mysqli';
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
            $conn = new mysqli(
                (string)($cfg['db_host'] ?? '127.0.0.1'),
                (string)($cfg['db_user'] ?? ''),
                (string)($cfg['db_pass'] ?? ''),
                (string)($cfg['db_name'] ?? ''),
                (int)($cfg['db_port'] ?? 3306)
            );
            $conn->set_charset('utf8mb4');
            $this->mysqli = $conn;
        }
    }

    private function translateSql(string $sql): string {
        if ($this->driver !== 'sqlite') return $sql;
        $s = str_ireplace('NOW()', 'CURRENT_TIMESTAMP', $sql);
        $s = preg_replace('/INSERT\s+IGNORE\s+INTO/i', 'INSERT OR IGNORE INTO', $s);
        $s = preg_replace(
            '/ON\s+DUPLICATE\s+KEY\s+UPDATE\s+setting_value\s*=\s*VALUES\(setting_value\)/i',
            'ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value',
            $s
        );
        $s = preg_replace(
            '/ON\s+DUPLICATE\s+KEY\s+UPDATE\s+name\s*=\s*VALUES\(name\)[^;]*/i',
            'ON CONFLICT(slug) DO UPDATE SET name = excluded.name, description = excluded.description, version = excluded.version, manifest_json = excluded.manifest_json, readme_md = excluded.readme_md, updated_at = CURRENT_TIMESTAMP',
            $s
        );
        $s = preg_replace(
            '/ON\s+DUPLICATE\s+KEY\s+UPDATE\s+installed_version\s*=\s*VALUES\(installed_version\)[^;]*/i',
            "ON CONFLICT(module_id, installation_id) DO UPDATE SET installed_version = excluded.installed_version, status = 'active', last_backup_uid = excluded.last_backup_uid, updated_at = CURRENT_TIMESTAMP",
            $s
        );
        $s = preg_replace(
            '/ON\s+DUPLICATE\s+KEY\s+UPDATE\s+client_name\s*=\s*VALUES\(client_name\)[^;]*/i',
            'ON CONFLICT(installation_id) DO UPDATE SET client_name = excluded.client_name, plan_name = excluded.plan_name, monthly_price_cents = excluded.monthly_price_cents, due_day = excluded.due_day, updated_at = CURRENT_TIMESTAMP',
            $s
        );
        $s = preg_replace('/ON\s+DUPLICATE\s+KEY\s+UPDATE\s+([^;]+)/i', 'ON CONFLICT DO NOTHING', $s);
        return (string)$s;
    }

    public function prepare(string $sql) {
        if ($this->driver === 'mysqli') {
            return $this->mysqli->prepare($sql);
        }
        return new LocalDbStmt($this->pdo->prepare($this->translateSql($sql)));
    }

    public function query(string $sql) {
        if ($this->driver === 'mysqli') {
            return $this->mysqli->query($sql);
        }
        $translated = $this->translateSql($sql);
        $stmt = $this->pdo->query($translated);
        $rows = ($stmt && $stmt->columnCount() > 0) ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        return new LocalDbResult($rows);
    }

    public function execSchema(string $sql): void {
        if ($this->driver === 'mysqli') {
            if (!$this->mysqli->multi_query($sql)) {
                throw new RuntimeException('Falha ao criar tabelas MySQLi.');
            }
            while ($this->mysqli->more_results() && $this->mysqli->next_result()) {}
        } else {
            $this->pdo->exec($sql);
        }
    }

    public function lastInsertId(): int {
        if ($this->driver === 'mysqli') {
            return (int)$this->mysqli->insert_id;
        }
        return (int)$this->pdo->lastInsertId();
    }
}

/**
 * Chave(s) da aplicação (1.6.25m, endurecimento):
 * - NUNCA derivar de caminho/constante (fallback previsível antigo foi
 *   removido): sem app_key, gera forte (random_bytes) e persiste em
 *   config.php na 1ª execução; se não der p/ persistir, erro claro.
 * - Se a app_key gravada FOR o fallback previsível antigo, ela vira
 *   chave legada do anel (só decifra o que já existe) e uma forte nova
 *   vira a atual; a recifra das credenciais acontece em
 *   appKeyRotateCredentials() — nenhum dado cifrado se perde.
 * - Anel: cfg['app_keys'] = [kid => chave, ...] (atual primeiro);
 *   cfg['app_key'] continua sendo a atual p/ compatibilidade.
 */
function appKeyKid(string $key): string {
    return substr(hash('sha256', 'pm-kid|' . $key), 0, 10);
}

/** Anel de chaves [kid => chave], atual primeiro. */
function appKeyRing(array $cfg): array {
    $ring = [];
    $atual = trim((string)($cfg['app_key'] ?? ''));
    if ($atual !== '') $ring[appKeyKid($atual)] = $atual;
    foreach ((array)($cfg['app_keys'] ?? []) as $kid => $key) {
        $key = trim((string)$key);
        if ($key === '') continue;
        $ring[is_string($kid) && $kid !== '' ? $kid : appKeyKid($key)] = $key;
    }
    return $ring;
}

function appKeyFallbackPrevisivel(): string {
    return hash('sha256', dirname(__DIR__) . '|painel-master-fallback-key');
}

/** Persiste app_key/app_keys em config.php (preserva o resto). */
function appKeyPersist(array $cfg): bool {
    $path = dirname(__DIR__) . '/config.php';
    if (!is_file($path) || !is_writable($path)) return false;
    $export = "<?php\nreturn " . var_export($cfg, true) . ";\n";
    $ok = function_exists('safeWriteFile')
        ? safeWriteFile($path, $export)
        : @file_put_contents($path, $export, LOCK_EX) !== false;
    if ($ok) @chmod($path, 0640);
    return $ok;
}

function normalizePainelConfig(array $cfg): array {
    if (empty($cfg['db_driver'])) {
        $cfg['db_driver'] = !empty($cfg['db_name']) ? 'mysqli' : 'sqlite';
    }
    if (empty($cfg['sqlite_path'])) {
        $cfg['sqlite_path'] = dirname(__DIR__) . '/storage/database/painel_master.sqlite';
    }
    $atual = trim((string)($cfg['app_key'] ?? ''));
    $previsivel = appKeyFallbackPrevisivel();
    if ($atual === '' || hash_equals($previsivel, $atual)) {
        static $gerada = null;
        static $geradaPara = null;
        if ($gerada === null || $geradaPara !== $atual) {
            $nova = bin2hex(random_bytes(32));
            $anel = [appKeyKid($nova) => $nova];
            // Chave previsível antiga (e anel já gravado) só decifram.
            if ($atual !== '') $anel[appKeyKid($atual)] = $atual;
            foreach ((array)($cfg['app_keys'] ?? []) as $kid => $key) {
                $key = trim((string)$key);
                if ($key !== '' && $key !== $nova) {
                    $anel[is_string($kid) && $kid !== '' ? $kid : appKeyKid($key)] = $key;
                }
            }
            $cfg['app_key'] = $nova;
            $cfg['app_keys'] = $anel;
            $configPath = dirname(__DIR__) . '/config.php';
            if (is_file($configPath)) {
                if (!appKeyPersist($cfg)) {
                    throw new RuntimeException(
                        'Painel Master sem app_key forte e sem permissão p/ gravar '
                        . 'config.php: gere uma chave (64 hex) e informe app_key '
                        . 'em config.php, ou libere a escrita do arquivo. '
                        . 'Nenhuma chave previsível é usada.');
                }
                error_log('[Painel Master][app_key] chave forte gerada e persistida'
                    . ($atual !== '' ? ' (a anterior previsível virou legada só p/ decifrar)' : '') . '.');
            }
            // Sem config.php ainda (instalação): o setup grava a dele;
            // esta vale só p/ a requisição atual.
            $gerada = [$nova, $anel];
            $geradaPara = $atual;
        }
        $cfg['app_key'] = $gerada[0];
        $cfg['app_keys'] = $gerada[1];
    }
    return $cfg;
}

/** Última config carregada (p/ rotação oportunista no schema). */
function painelCfgAtual(?array $novo = null): ?array {
    static $cfg = null;
    if ($novo !== null) $cfg = $novo;
    return $cfg;
}

function loadConfig(): ?array {
    $path = dirname(__DIR__) . '/config.php';
    if (!is_file($path)) return null;
    $cfg = require $path;
    if (!is_array($cfg)) return null;
    $cfg = normalizePainelConfig($cfg);
    painelCfgAtual($cfg);
    return $cfg;
}

function getDb(array $cfg): LocalDbAdapter {
    return new LocalDbAdapter(normalizePainelConfig($cfg));
}

function connectDb(array $cfg): ?LocalDbAdapter {
    try {
        return new LocalDbAdapter(normalizePainelConfig($cfg));
    } catch (Throwable $e) {
        return null;
    }
}

function ensurePainelSchema(LocalDbAdapter $db): void {
    // Cria tabelas novas se estiver atualizando de versão antiga
    $schemaPath = dirname(__DIR__) . ($db->driver === 'sqlite' ? '/sql/schema_sqlite.sql' : '/sql/schema.sql');
    if (is_file($schemaPath)) {
        $schemaSql = (string)@file_get_contents($schemaPath);
        if (trim($schemaSql) !== '') {
            try {
                $db->execSchema($schemaSql);
            } catch (Throwable $e) {
                // Ignora caso todas as tabelas já existam
            }
        }
    }
    // Auto-migração silenciosa de colunas adicionadas desde a v1.0.0
    $alters = [
        "ALTER TABLE ext_users ADD COLUMN theme_preference VARCHAR(20) NOT NULL DEFAULT 'dark'",
        "ALTER TABLE ext_users ADD COLUMN last_login_at DATETIME NULL",
        "ALTER TABLE ext_installations ADD COLUMN base_type VARCHAR(40) NOT NULL DEFAULT 'mapos'",
        "ALTER TABLE ext_installations ADD COLUMN api_docs_path VARCHAR(120) NOT NULL DEFAULT '/api/docs/openapi.json'",
        "ALTER TABLE ext_installations ADD COLUMN mapos_login_email VARCHAR(180) NULL",
        "ALTER TABLE ext_installations ADD COLUMN mapos_login_pass_enc TEXT NULL",
        "ALTER TABLE ext_installations ADD COLUMN last_test_status VARCHAR(20) NOT NULL DEFAULT 'untested'",
        "ALTER TABLE ext_installations ADD COLUMN last_test_message TEXT NULL",
        "ALTER TABLE ext_modules ADD COLUMN connection_status VARCHAR(40) NOT NULL DEFAULT 'disconnected'",
        "ALTER TABLE ext_modules ADD COLUMN compatibility_note TEXT NULL",
        "ALTER TABLE ext_modules ADD COLUMN console_json TEXT NULL",
        // Nome de exibição personalizado (renomear módulo): só no Painel,
        // sem alterar slug/manifesto; NULL/vazio = nome original.
        "ALTER TABLE ext_modules ADD COLUMN display_name VARCHAR(120) NULL",
        "ALTER TABLE ext_module_deployments ADD COLUMN connection_status VARCHAR(40) NOT NULL DEFAULT 'connected'",
        "ALTER TABLE ext_module_deployments ADD COLUMN compatibility_note TEXT NULL",
        "ALTER TABLE ext_backups ADD COLUMN summary_json TEXT NULL",
        // 1.6.25m: TLS inseguro só por exceção auditada da instalação
        // (certificado autoassinado/expirado da base) e corte do
        // legado sem assinatura HMAC quando o admin ligar.
        "ALTER TABLE ext_installations ADD COLUMN tls_inseguro TINYINT(1) NOT NULL DEFAULT 0",
        "ALTER TABLE ext_installations ADD COLUMN hmac_required TINYINT(1) NOT NULL DEFAULT 0",
    ];
    foreach ($alters as $sql) {
        try {
            $db->query($sql);
        } catch (Throwable $e) {
            // Coluna já existe
        }
    }
    try {
        // Essenciais do Core: 2FA, sessões, recuperação de senha.
        if (function_exists('painelCoreEssenciaisSchema')) painelCoreEssenciaisSchema($db);
    } catch (Throwable $e) {
    }
    try {
        ensureModuleApiSchema($db);
    } catch (Throwable $e) {
        // Tabela de chaves de modulo e criada sob demanda tambem
    }
    try {
        ensureModuleConfigSchema($db);
    } catch (Throwable $e) {
        // Tabelas da central de configuracoes tambem sob demanda
    }
    try {
        ensureModuleSecuritySchema($db);
    } catch (Throwable $e) {
    }
    try {
        // Telemetria anônima (1.6.24m): tabela do receptor; vazia e
        // sem uso enquanto o módulo privado não estiver ativo.
        ensureTelemetrySchema($db);
    } catch (Throwable $e) {
    }
    try {
        // Frente C: faturamento de módulos, expansões do Painel e API
        // de conexão (também criadas sob demanda nas próprias funções).
        ensureBillingSchema($db);
        ensureCreditSchema($db);
        ensurePainelExpansionSchema($db);
        ensureConnectionApiSchema($db);
    } catch (Throwable $e) {
    }
    try {
        // Base Site Pro (1.10.7m): colunas de vínculo/manifesto +
        // dedupe da sincronização de pedidos (sob demanda também).
        if (function_exists('ensureSiteBaseSchema')) ensureSiteBaseSchema($db);
    } catch (Throwable $e) {
    }
    try {
        // Ambientes genéricos + arquivo integrador (1.10.10m).
        if (function_exists('ensureAmbientesSchema')) ensureAmbientesSchema($db);
    } catch (Throwable $e) {
    }
    try {
        // Ambientes genéricos + arquivo integrador (1.10.10m).
        if (function_exists('ensureAmbientesSchema')) ensureAmbientesSchema($db);
    } catch (Throwable $e) {
    }
    try {
        // Site (1.7.2m): config/orçamentos/visitas do site público
        // (também criadas sob demanda nas próprias funções).
        if (function_exists('ensureSiteSchema')) ensureSiteSchema($db);
    } catch (Throwable $e) {
    }
    try {
        // Integrações Externas: estado/pareamento/OAuth (sob demanda
        // também nas próprias funções).
        if (function_exists('ensureIntegracoesExternasSchema')) ensureIntegracoesExternasSchema($db);
    } catch (Throwable $e) {
    }
    try {
        // 1.6.25m: recifra credenciais das bases p/ o formato v2/kid
        // atual (idempotente; só roda quando o kid muda).
        $cfgAtual = painelCfgAtual();
        if ($cfgAtual) appKeyRotateCredentials($db, $cfgAtual);
    } catch (Throwable $e) {
        error_log('[Painel Master][app_key] recifra adiada: ' . $e->getMessage());
    }
}

function getSetting(LocalDbAdapter $db, string $key, string $default = ''): string {
    // Cache por requisição (1.8.5m): telas como Módulos liam a mesma
    // configuração dezenas de vezes (uma consulta por módulo/card).
    $cacheKey = spl_object_id($db) . '|' . $key;
    if (isset($GLOBALS['pm_settings_cache']) && array_key_exists($cacheKey, $GLOBALS['pm_settings_cache'])) {
        return $GLOBALS['pm_settings_cache'][$cacheKey] ?? $default;
    }
    $stmt = $db->prepare('SELECT setting_value FROM ext_settings WHERE setting_key = ? LIMIT 1');
    $stmt->bind_param('s', $key);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $value = $row ? (string)$row['setting_value'] : null;
    $GLOBALS['pm_settings_cache'][$cacheKey] = $value;
    return $value ?? $default;
}

function setSetting(LocalDbAdapter $db, string $key, string $value): void {
    if ($db->driver === 'sqlite') {
        $stmt = $db->prepare('INSERT INTO ext_settings (setting_key, setting_value) VALUES (?, ?) ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value');
    } else {
        $stmt = $db->prepare('INSERT INTO ext_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    }
    $stmt->bind_param('ss', $key, $value);
    $stmt->execute();
    $stmt->close();
    $GLOBALS['pm_settings_cache'][spl_object_id($db) . '|' . $key] = $value;
}

/**
 * ID único desta instalação do Painel (1.7.3m): gerado uma vez,
 * guardado nas configurações e estável entre atualizações. Serve
 * p/ suporte e p/ identificar o Painel nas rotas do app Windows e
 * na telemetria (só com consentimento) — é um UUID aleatório, sem
 * dado da empresa. Só muda com ação explícita de admin (auditada).
 */
function painelNovoUuid(): string {
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

function painelIdUnico(LocalDbAdapter $db): string {
    try {
        $id = strtolower(trim(getSetting($db, 'painel_id_unico', '')));
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id)) {
            return $id;
        }
        $id = painelNovoUuid();
        setSetting($db, 'painel_id_unico', $id);
        return $id;
    } catch (Throwable $e) {
        return '';
    }
}

/** Regenera o ID (só admin, com auditoria sem expor o ID inteiro). */
function painelIdRegenerar(LocalDbAdapter $db, array $actor): string {
    $id = painelNovoUuid();
    setSetting($db, 'painel_id_unico', $id);
    recordAudit($db, 'WARN', 'sistema', 'painel.id_regenerado',
        'ID único do Painel regenerado pelo administrador (novo ID começa com '
        . substr($id, 0, 8) . ').', $actor);
    return $id;
}

/**
 * Versão REAL instalada do Painel (1.8.1m): após atualizar o Core, o
 * OPcache pode servir a constante antiga por um tempo e a pendência
 * guardada na sessão dizia "requer v1.7.7 (atual: v1.7.5)" mesmo com
 * Painel novo. version.txt é lido na hora (sem cache) e vale a maior
 * entre ele e a constante — compatibilidade nunca usa versão velha.
 */
function painelVersaoInstalada(): string {
    $best = PAINEL_MASTER_VERSION;
    $vFile = dirname(__DIR__) . '/version.txt';
    clearstatcache(true, $vFile);
    if (is_file($vFile)) {
        $fv = trim((string)@file_get_contents($vFile));
        if (preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/', $fv) && version_compare($fv, $best, '>')) {
            $best = $fv;
        }
    }
    return $best;
}

function getPainelDisplayVersion(LocalDbAdapter $db): string {
    $candidates = [painelVersaoInstalada()];
    $dbVer = '';
    try {
        $dbVer = trim(getSetting($db, 'current_version', ''));
        if (preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/', $dbVer)) {
            $candidates[] = $dbVer;
        }
    } catch (Throwable $e) {}
    usort($candidates, static fn(string $a, string $b): int => version_compare($b, $a));
    $best = $candidates[0] ?? PAINEL_MASTER_VERSION;
    if ($dbVer === '' || version_compare($best, $dbVer, '>')) {
        try {
            setSetting($db, 'current_version', $best);
        } catch (Throwable $e) {}
    }
    return $best;
}

function formatBytesHuman(float $bytes): string {
    if ($bytes <= 0) return '0 B';
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $pow = min((int)floor(log($bytes, 1024)), count($units) - 1);
    return round($bytes / (1024 ** $pow), 2) . ' ' . $units[$pow];
}

function collectServerInfo(array $cfg, string $tablePrefix): array {
    $diskTotal = @disk_total_space(dirname(__DIR__)) ?: 0;
    $diskFree = @disk_free_space(dirname(__DIR__)) ?: 0;
    $diskUsed = max(0, $diskTotal - $diskFree);
    $exts = ['curl', 'zip', 'pdo_sqlite', 'sqlite3', 'mysqli', 'openssl', 'mbstring', 'json'];
    $loadedExts = [];
    foreach ($exts as $ext) {
        if (extension_loaded($ext)) $loadedExts[] = $ext;
    }
    return [
        'hostname' => (string)(@gethostname() ?: ($_SERVER['SERVER_NAME'] ?? 'servidor')),
        'os' => PHP_OS_FAMILY . ' (' . php_uname('s') . ' ' . php_uname('r') . ')',
        'php_version' => PHP_VERSION,
        'server_software' => (string)($_SERVER['SERVER_SOFTWARE'] ?? PHP_SAPI),
        'server_ip' => (string)($_SERVER['SERVER_ADDR'] ?? '127.0.0.1'),
        'document_root' => (string)($_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__)),
        'memory_limit' => (string)ini_get('memory_limit'),
        'memory_usage' => formatBytesHuman((float)memory_get_usage(true)),
        'upload_max' => (string)ini_get('upload_max_filesize') . ' / POST ' . (string)ini_get('post_max_size'),
        'max_execution' => (string)ini_get('max_execution_time') . 's',
        'disk_free' => formatBytesHuman((float)$diskFree),
        'disk_used' => formatBytesHuman((float)$diskUsed),
        'disk_total' => formatBytesHuman((float)$diskTotal),
        'disk_percent' => $diskTotal > 0 ? round(($diskUsed / $diskTotal) * 100, 1) : 0,
        'db_driver' => strtoupper((string)($cfg['db_driver'] ?? 'sqlite')),
        'table_prefix' => $tablePrefix,
        'storage_writable' => is_writable(dirname(__DIR__) . '/storage'),
        'extensions' => $loadedExts,
        'server_time' => date('d/m/Y H:i:s T'),
    ];
}

/**
 * Formato cifrado v2 (1.6.25m): "v2.<kid>.<base64url(iv|tag|cipher)>",
 * AES-256-GCM com AAD "pm1|v2|<kid>|<contexto>". O formato antigo
 * (v1: base64 puro, sem versão/AAD) continua decifrando com qualquer
 * chave do anel — dado existente nunca se perde na troca de formato.
 */
function encryptToken(string $plain, string $appKey, string $contexto = ''): string {
    if ($plain === '' || $appKey === '') return '';
    $kid = appKeyKid($appKey);
    $key = hash('sha256', $appKey, true);
    $iv = random_bytes(12);
    $tag = '';
    $aad = 'pm1|v2|' . $kid . '|' . $contexto;
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $aad);
    if ($cipher === false) return '';
    return 'v2.' . $kid . '.'
        . rtrim(strtr(base64_encode($iv . $tag . $cipher), '+/', '-_'), '=');
}

function decryptToken(?string $encoded, string $appKey, string $contexto = ''): string {
    if (!$encoded || $appKey === '') return '';
    return decryptTokenRing($encoded, [appKeyKid($appKey) => $appKey], $contexto);
}

/** Decifra v2 (kid do anel) ou v1 legado (tenta o anel inteiro). */
function decryptTokenRing(?string $encoded, array $ring, string $contexto = ''): string {
    if (!$encoded || !$ring) return '';
    if (str_starts_with($encoded, 'v2.')) {
        $partes = explode('.', $encoded, 3);
        if (count($partes) !== 3) return '';
        [, $kid, $b64] = $partes;
        $raw = base64_decode(strtr($b64, '-_', '+/'), true);
        if ($raw === false || strlen($raw) < 28) return '';
        // Kid conhecido: só aquela chave. Kid desconhecido: tenta o
        // anel (AAD usa o kid gravado, então troca de kid não passa).
        $candidatas = isset($ring[$kid]) ? [$kid => $ring[$kid]] : $ring;
        foreach ($candidatas as $key) {
            $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm',
                hash('sha256', (string)$key, true), OPENSSL_RAW_DATA,
                substr($raw, 0, 12), substr($raw, 12, 16),
                'pm1|v2|' . $kid . '|' . $contexto);
            if ($plain !== false) return $plain;
        }
        return '';
    }
    $raw = base64_decode($encoded, true);
    if ($raw === false || strlen($raw) < 28) return '';
    foreach ($ring as $key) {
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm',
            hash('sha256', (string)$key, true), OPENSSL_RAW_DATA,
            substr($raw, 0, 12), substr($raw, 12, 16));
        if ($plain !== false) return $plain;
    }
    return '';
}

/** Cifra com a chave atual do anel da config. */
function encryptTokenCfg(string $plain, array $cfg, string $contexto = ''): string {
    return encryptToken($plain, (string)($cfg['app_key'] ?? ''), $contexto);
}

/** Decifra com qualquer chave do anel da config (v1 e v2). */
function decryptTokenCfg(?string $encoded, array $cfg, string $contexto = ''): string {
    return decryptTokenRing($encoded, appKeyRing($cfg), $contexto);
}

/** O valor já está em v2 com o kid atual? (recifra pula) */
function tokenJaAtual(?string $encoded, array $cfg): bool {
    if (!$encoded) return true;
    $atual = (string)($cfg['app_key'] ?? '');
    return $atual !== '' && str_starts_with($encoded, 'v2.' . appKeyKid($atual) . '.');
}

/**
 * Rotação/recifra idempotente das credenciais das bases
 * (api_token_enc + mapos_login_pass_enc) p/ v2/kid atual. Roda uma
 * vez por kid (setting de controle); linha que não decifra com o
 * anel fica como está e é contada — nunca apagada.
 */
function appKeyRotateCredentials(LocalDbAdapter $db, array $cfg): array {
    $res = ['recifradas' => 0, 'ja_atual' => 0, 'nao_decifrou' => 0];
    $atual = (string)($cfg['app_key'] ?? '');
    if ($atual === '') return $res;
    $kid = appKeyKid($atual);
    try {
        if (getSetting($db, 'app_key_recifra_kid', '') === $kid) return $res;
    } catch (Throwable $e) {
        return $res; // sem ext_settings ainda: tenta na próxima
    }
    $rows = $db->query(
        'SELECT id, api_token_enc, mapos_login_pass_enc FROM ext_installations'
    )->fetch_all(MYSQLI_ASSOC);
    foreach ($rows as $row) {
        $upd = [];
        foreach (['api_token_enc', 'mapos_login_pass_enc'] as $col) {
            $enc = (string)($row[$col] ?? '');
            if ($enc === '') continue;
            if (tokenJaAtual($enc, $cfg)) { $res['ja_atual']++; continue; }
            $plain = decryptTokenCfg($enc, $cfg);
            if ($plain === '') { $res['nao_decifrou']++; continue; }
            $upd[$col] = encryptTokenCfg($plain, $cfg);
        }
        if ($upd) {
            $sets = implode(', ', array_map(fn($c) => $c . ' = ?', array_keys($upd)));
            $st = $db->prepare('UPDATE ext_installations SET ' . $sets . ' WHERE id = ?');
            $params = array_values($upd);
            $params[] = (int)$row['id'];
            $st->bind_param(str_repeat('s', count($upd)) . 'i', ...$params);
            $st->execute();
            $st->close();
            $res['recifradas'] += count($upd);
        }
    }
    if ($res['nao_decifrou'] === 0) {
        setSetting($db, 'app_key_recifra_kid', $kid);
    } else {
        error_log('[Painel Master][app_key] ' . $res['nao_decifrou']
            . ' credencial(is) não decifram com o anel atual; mantidas como estão.');
    }
    return $res;
}

/**
 * Token mobile (API v1): assina com kid no payload e verifica com
 * QUALQUER chave do anel (rotação não derruba sessão). Formato novo
 * "v2.<kid>.<payload>.<sig>"; o antigo "<payload>.<sig>" segue
 * verificando com qualquer chave do anel.
 */
function signMobileTokenCfg(array $user, array $cfg): string {
    $atual = (string)($cfg['app_key'] ?? '');
    $payload = rtrim(strtr(base64_encode((string)json_encode([
        'uid' => (int)($user['id'] ?? 0),
        'email' => (string)($user['email'] ?? ''),
        'role' => (string)($user['role'] ?? ''),
        'exp' => time() + 43200,
    ])), '+/', '-_'), '=');
    $kid = appKeyKid($atual);
    $sig = hash_hmac('sha256', 'v2|' . $kid . '|' . $payload, $atual);
    return 'v2.' . $kid . '.' . $payload . '.' . $sig;
}

/** Payload do token mobile se a assinatura conferir com o anel. */
function verifyMobileTokenCfg(string $token, array $cfg): ?array {
    $ring = appKeyRing($cfg);
    if (str_starts_with($token, 'v2.')) {
        $partes = explode('.', $token);
        if (count($partes) !== 4) return null;
        [, $kid, $payload, $sig] = $partes;
        $candidatas = isset($ring[$kid]) ? [$ring[$kid]] : array_values($ring);
        foreach ($candidatas as $key) {
            if (hash_equals(hash_hmac('sha256', 'v2|' . $kid . '|' . $payload, (string)$key), $sig)) {
                $data = json_decode((string)base64_decode(strtr($payload, '-_', '+/')), true);
                return is_array($data) ? $data : null;
            }
        }
        return null;
    }
    $partes = explode('.', $token);
    if (count($partes) !== 2) return null;
    foreach ($ring as $key) {
        if (hash_equals(hash_hmac('sha256', $partes[0], (string)$key), $partes[1])) {
            $data = json_decode((string)base64_decode(strtr($partes[0], '-_', '+/')), true);
            return is_array($data) ? $data : null;
        }
    }
    return null;
}

function recordAudit(
    LocalDbAdapter $db,
    string $level,
    string $category,
    string $action,
    string $message,
    array $actor,
    array $meta = []
): void {
    $stmt = $db->prepare(
        'INSERT INTO ext_audit_logs (level, category, action, message, actor_name, actor_email, actor_role, metadata_json)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $metaJson = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $stmt->bind_param(
        'ssssssss',
        $level,
        $category,
        $action,
        $message,
        $actor['name'],
        $actor['email'],
        $actor['role'],
        $metaJson
    );
    $stmt->execute();
    $stmt->close();
}

/** Filtro da auditoria central: módulo/área, usuário, período, nível, busca. */
function auditoriaFiltro(array $get): array {
    $f = [
        'categoria' => trim((string)($get['categoria'] ?? '')),
        'usuario' => trim((string)($get['usuario'] ?? '')),
        'nivel' => trim((string)($get['nivel'] ?? '')),
        'de' => trim((string)($get['de'] ?? '')),
        'ate' => trim((string)($get['ate'] ?? '')),
        'busca' => trim((string)($get['busca'] ?? '')),
    ];
    foreach (['de', 'ate'] as $k) {
        if ($f[$k] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f[$k])) $f[$k] = '';
    }
    $where = []; $params = []; $types = '';
    if ($f['categoria'] !== '') { $where[] = '(category = ? OR action LIKE ?)'; $params[] = $f['categoria']; $params[] = $f['categoria'] . '.%'; $types .= 'ss'; }
    if ($f['usuario'] !== '') { $where[] = '(actor_name LIKE ? OR actor_email LIKE ?)'; $params[] = '%' . $f['usuario'] . '%'; $params[] = '%' . $f['usuario'] . '%'; $types .= 'ss'; }
    if ($f['nivel'] !== '') { $where[] = 'level = ?'; $params[] = $f['nivel']; $types .= 's'; }
    if ($f['de'] !== '') { $where[] = 'created_at >= ?'; $params[] = $f['de'] . ' 00:00:00'; $types .= 's'; }
    if ($f['ate'] !== '') { $where[] = 'created_at <= ?'; $params[] = $f['ate'] . ' 23:59:59'; $types .= 's'; }
    if ($f['busca'] !== '') { $where[] = '(message LIKE ? OR action LIKE ?)'; $params[] = '%' . $f['busca'] . '%'; $params[] = '%' . $f['busca'] . '%'; $types .= 'ss'; }
    return [$f, $where ? ' WHERE ' . implode(' AND ', $where) : '', $types, $params];
}

function validateSafeUrl(string $url): array {
    $parts = parse_url(trim($url));
    if (!$parts || empty($parts['scheme']) || empty($parts['host'])) {
        return ['ok' => false, 'error' => 'URL inválida. Use https:// ou http://'];
    }
    $scheme = strtolower($parts['scheme']);
    if ($scheme !== 'https' && $scheme !== 'http') {
        return ['ok' => false, 'error' => 'Apenas HTTP e HTTPS são permitidos.'];
    }
    $host = strtolower($parts['host']);
    if ($host === 'metadata.google.internal' || $host === '169.254.169.254') {
        return ['ok' => false, 'error' => 'Endereço de metadados bloqueado por segurança.'];
    }
    $resolvedIps = @gethostbynamel($host);
    if (is_array($resolvedIps)) {
        foreach ($resolvedIps as $ip) {
            if (str_starts_with($ip, '169.254.')) {
                return ['ok' => false, 'error' => 'Endereço link-local/metadados bloqueado por segurança.'];
            }
        }
    }
    return ['ok' => true, 'url' => rtrim(trim($url), '/')];
}

/**
 * TLS Painel→base (1.6.25m): verificar certificado é o padrão em
 * TODA chamada; só a exceção auditada da instalação
 * (ext_installations.tls_inseguro=1, p/ certificado autoassinado/
 * expirado) desliga — e mesmo assim registrada em log.
 */
function pmCurlTlsOpts(bool $tlsInseguro = false): array {
    return [
        CURLOPT_SSL_VERIFYPEER => !$tlsInseguro,
        CURLOPT_SSL_VERIFYHOST => $tlsInseguro ? 0 : 2,
    ];
}

function pmStreamTlsOpts(bool $tlsInseguro = false): array {
    return ['ssl' => [
        'verify_peer' => !$tlsInseguro,
        'verify_peer_name' => !$tlsInseguro,
        'allow_self_signed' => $tlsInseguro,
    ]];
}

/** Erro cURL é de certificado? Nomeia p/ o admin agir. */
function pmErroCertificado(int $errno, string $erro): string {
    if (in_array($errno, [35, 51, 58, 59, 60, 77, 83, 90, 91], true)
        || preg_match('/certificate|ssl|tls/i', $erro)) {
        return 'Certificado TLS da base não confiável/expirado (' . trim($erro)
            . '). Corrija o certificado HTTPS da base ou, em último caso, '
            . 'ative a exceção TLS inseguro da instalação no Painel (auditada).';
    }
    return '';
}

/** Instalação com exceção TLS ligada? (flag auditada) */
function instalacaoTlsInseguro(array $installation): bool {
    return !empty($installation['tls_inseguro']);
}

/**
 * URL pública do Painel aceitável p/ gravar na base: https sempre;
 * http só em localhost/127.0.0.1/::1 (teste local). Retorna
 * [ok, urlNormalizada, erro].
 */
function painelUrlSegura(string $url): array {
    $url = trim($url);
    $url = (string)preg_replace('/[?#].*$/', '', $url);
    while (preg_match('#/index\.php$#i', $url)) {
        $url = (string)preg_replace('#/index\.php$#i', '', $url);
    }
    $url = rtrim($url, '/');
    $parts = parse_url($url);
    if (!$parts || empty($parts['scheme']) || empty($parts['host'])) {
        return [false, $url, 'URL pública do Painel inválida.'];
    }
    $scheme = strtolower((string)$parts['scheme']);
    $host = strtolower(trim((string)$parts['host'], '[]'));
    $local = in_array($host, ['localhost', '127.0.0.1', '::1'], true)
        || str_ends_with($host, '.local');
    if ($scheme === 'http' && !$local) {
        return [false, $url,
            'URL pública do Painel em http recusada (a chave do módulo '
            . 'viajaria sem criptografia). Configure a URL https do Painel '
            . 'e reimplante o módulo.'];
    }
    if ($scheme !== 'https' && $scheme !== 'http') {
        return [false, $url, 'URL pública do Painel deve ser https.'];
    }
    return [true, $url, ''];
}

function httpJsonRequest(string $url, string $bearerToken = '', int $timeout = 10, bool $tlsInseguro = false): array {
    $check = validateSafeUrl($url);
    if (!$check['ok']) {
        return ['ok' => false, 'status' => 0, 'error' => $check['error'], 'data' => null];
    }

    $headers = [
        'Accept: application/json',
        'User-Agent: PAINEL-Master/' . PAINEL_MASTER_VERSION,
    ];
    if ($bearerToken !== '') {
        $authHeader = str_starts_with($bearerToken, 'Bearer ') ? $bearerToken : 'Bearer ' . $bearerToken;
        $headers[] = 'Authorization: ' . $authHeader;
    }

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
        ] + pmCurlTlsOpts($tlsInseguro));
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        if ($body === false) {
            $cert = pmErroCertificado((int)curl_errno($ch), $err);
            return ['ok' => false, 'status' => $status,
                'error' => $cert !== '' ? $cert : ($err ?: 'Falha de conexão HTTP'),
                'code' => $cert !== '' ? 'TLS_CERTIFICADO' : null, 'data' => null];
        }
        return [
            'ok' => $status >= 200 && $status < 300,
            'status' => $status,
            'error' => $status >= 200 && $status < 300 ? null : ('HTTP ' . $status),
            'data' => json_decode($body, true),
            'raw' => substr($body, 0, 2000),
        ];
    }

    $ctx = stream_context_create([
        'http' => [
            'method' => 'GET',
            'header' => implode("\r\n", $headers),
            'timeout' => $timeout,
            'ignore_errors' => true,
        ],
    ] + pmStreamTlsOpts($tlsInseguro));
    $body = @file_get_contents($url, false, $ctx);
    if ($body === false) {
        return ['ok' => false, 'status' => 0, 'error' => 'Não foi possível conectar ao endpoint informado.', 'data' => null];
    }
    return ['ok' => true, 'status' => 200, 'error' => null, 'data' => json_decode($body, true), 'raw' => substr($body, 0, 2000)];
}

function parseDotEnvFile(string $path): array {
    if (!is_file($path) || !is_readable($path)) return [];
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    $env = [];
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        $v = trim($v);
        // Parse como o phpdotenv da base (v1.6.44): valor entre
        // aspas mantém o conteúdo (senha com #/espaço/aspas nas
        // bordas); trim($v, " \"'") antigo comia caracteres da
        // própria senha e a conexão com o banco da base falhava
        // (502 BASE_DB_UNREACHABLE no login do caixa) mesmo com a
        // base no ar. Sem aspas, comentário # só após espaço.
        if (strlen($v) >= 2 && $v[0] === '"' && str_ends_with($v, '"')) {
            $v = stripcslashes(substr($v, 1, -1));
        } elseif (strlen($v) >= 2 && $v[0] === "'" && str_ends_with($v, "'")) {
            $v = substr($v, 1, -1);
        } else {
            $v = trim((string)preg_replace('/\s+#.*$/', '', $v));
        }
        $env[trim($k)] = $v;
    }
    return $env;
}

function compareSemverPhp(string $a, string $b): int {
    $pa = array_map('intval', array_pad(explode('.', ltrim($a, 'vV')), 3, '0'));
    $pb = array_map('intval', array_pad(explode('.', ltrim($b, 'vV')), 3, '0'));
    for ($i = 0; $i < 3; $i++) {
        if ($pa[$i] !== $pb[$i]) return $pa[$i] > $pb[$i] ? 1 : -1;
    }
    return 0;
}

/** Controle financeiro SaaS ligado? (desligável em Administração) */
function financialControlEnabled(LocalDbAdapter $db): bool {
    return getSetting($db, 'financial_control_enabled', '1') !== '0';
}

function isAdminRole(string $role): bool {
    return $role === 'super_admin' || $role === 'admin';
}

/** Requisição HTTP JSON genérica (método, corpo e bearer). */
function httpJsonRequestMethod(string $method, string $url, ?array $body = null, string $bearerToken = '', int $timeout = 15, bool $tlsInseguro = false): array {
    $check = validateSafeUrl($url);
    if (!$check['ok']) {
        return ['ok' => false, 'status' => 0, 'error' => $check['error'], 'data' => null];
    }
    $headers = ['Accept: application/json', 'User-Agent: PAINEL-Master/' . PAINEL_MASTER_VERSION];
    if ($bearerToken !== '') {
        $headers[] = 'Authorization: Bearer ' . $bearerToken;
    }
    $payload = null;
    if ($body !== null) {
        $payload = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $headers[] = 'Content-Type: application/json';
    }
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
        ] + pmCurlTlsOpts($tlsInseguro));
        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        }
        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        if ($raw === false) {
            $cert = pmErroCertificado((int)curl_errno($ch), $err);
            return ['ok' => false, 'status' => $status,
                'error' => $cert !== '' ? $cert : ($err ?: 'Falha de conexão HTTP'),
                'code' => $cert !== '' ? 'TLS_CERTIFICADO' : null, 'data' => null];
        }
        return [
            'ok' => $status >= 200 && $status < 300,
            'status' => $status,
            'error' => $status >= 200 && $status < 300 ? null : ('HTTP ' . $status),
            'data' => json_decode((string)$raw, true),
        ];
    }
    $ctx = stream_context_create(['http' => [
        'method' => strtoupper($method),
        'header' => implode("\r\n", $headers),
        'content' => $payload ?? '',
        'timeout' => $timeout,
        'ignore_errors' => true,
    ]] + pmStreamTlsOpts($tlsInseguro));
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw === false) {
        return ['ok' => false, 'status' => 0, 'error' => 'Não foi possível conectar ao endpoint informado.', 'data' => null];
    }
    $status = 0;
    foreach ($http_response_header ?? [] as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $mm)) $status = (int)$mm[1];
    }
    return [
        'ok' => $status >= 200 && $status < 300,
        'status' => $status,
        'error' => $status >= 200 && $status < 300 ? null : ('HTTP ' . $status),
        'data' => json_decode($raw, true),
    ];
}
