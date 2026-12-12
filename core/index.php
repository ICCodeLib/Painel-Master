<?php
declare(strict_types=1);

/**
 * Painel Core v1.0.1 — Módulo Core (Bootstrap 5.3 + Tema Admin da base · SQLite Local / MySQLi)
 * Licença: MIT
 */

// API de modulos tambem pelo index.php (hospedagens podem nao servir /api/).
if (($_GET['api'] ?? '') === 'modulos') {
    require __DIR__ . '/api/modulos.php';
    exit;
}
// API de conexão também pelo index.php (hospedagens podem não servir /api/).
if (($_GET['api'] ?? '') === 'conexao') {
    require __DIR__ . '/api/conexao.php';
    exit;
}
// Receptor público da telemetria anônima (1.0.1): só grava com o
// módulo privado ativo nesta instalação; ver docs/TELEMETRIA.md.
if (($_GET['api'] ?? '') === 'telemetria') {
    require __DIR__ . '/api/telemetria.php';
    exit;
}
// DDNS também pelo index.php: hospedagem pode não servir /api/ e o
// roteador (TP-Link ER605 Custom DDNS) chama index.php?api=ddns&...
if (($_GET['api'] ?? '') === 'ddns') {
    require __DIR__ . '/api/ddns.php';
    exit;
}
// API pública do Site também pelo index.php (site em outro domínio
// consome dados/orçamento; hospedagem pode não servir /api/).
if (($_GET['api'] ?? '') === 'site') {
    require __DIR__ . '/api/site.php';
    exit;
}
// App Windows de atualização também pelo index.php (api=atualizador).
if (($_GET['api'] ?? '') === 'atualizador') {
    require __DIR__ . '/api/atualizador.php';
    exit;
}
// PWA (manifest/SW/offline) antes de sessão/banco: o navegador busca sem login.
if (isset($_GET['pwa'])) {
    require_once __DIR__ . '/lib.php';
    painelPwaHandleRequest((string)$_GET['pwa']);
    exit;
}
require_once __DIR__ . '/lib.php';
registerPainelErrorHandler();
startSecureSession();

$configPath = __DIR__ . '/config.php';
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$importConsole = is_array($_SESSION['import_console'] ?? null) ? $_SESSION['import_console'] : [];

function redirectWithFlash(string $url, string $type, string $message, string $scope = 'global'): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message, 'scope' => $scope];
    header('Location: ' . $url);
    exit;
}

function appendImportConsole(string $level, string $message): void {
    if (!isset($_SESSION['import_console']) || !is_array($_SESSION['import_console'])) {
        $_SESSION['import_console'] = [];
    }
    $_SESSION['import_console'][] = [
        'at' => date('H:i:s'),
        'level' => $level,
        'message' => $message,
    ];
    if (count($_SESSION['import_console']) > 40) {
        $_SESSION['import_console'] = array_slice($_SESSION['import_console'], -40);
    }
}


/**
 * Leva em segundo plano (1.0.1): responde o redirect na hora e o
 * processamento continua no servidor mesmo se a conexão cair ou a
 * tela fechar. Se a hospedagem matar o processo, a fila persistida
 * retoma no próximo acesso (poll de status em Módulos).
 */
function installJobRespondAndRun(LocalDbAdapter $db, array $cfg, string $url, string $type, string $message, string $scope = 'import'): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message, 'scope' => $scope];
    ignore_user_abort(true);
    session_write_close();
    header('Location: ' . $url);
    header('Content-Length: 0');
    header('Connection: close');
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } else {
        while (ob_get_level() > 0) @ob_end_flush();
        flush();
    }
    try {
        installJobsRun($db, $cfg);
    } catch (Throwable $e) {
        // Estado por item já persistido; próxima abertura retoma.
    }
    exit;
}

function painelPublicUrl(): string {
    if (empty($_SERVER['HTTP_HOST'])) return '';
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http')
        . '://' . $_SERVER['HTTP_HOST']
        . rtrim(dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/');
}

/** Fecha o login (senha e, se houver, 2FA já conferidos). */
function painelLoginConcluir(LocalDbAdapter $db, array $userRow): void {
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => (int)$userRow['id'],
        'name' => $userRow['name'],
        'email' => $userRow['email'],
        'role' => $userRow['role'],
    ];
    unset($_SESSION['pending_2fa']);
    $uId = (int)$userRow['id'];
    $upd = $db->prepare('UPDATE ext_users SET last_login_at = NOW() WHERE id = ?');
    $upd->bind_param('i', $uId);
    $upd->execute();
    $upd->close();
    try { painelSessaoRegistrar($db, $uId, session_id(), authIp(), authUserAgent()); } catch (Throwable $e) {}
    authTentativaRegistrar($db, (string)$userRow['email'], authIp(), true);
    recordAudit($db, 'INFO', 'seguranca', 'auth.login', 'Login realizado por ' . $userRow['name'], $_SESSION['user']);
    // Login abre na tela inicial: modal de instalar/atualizar
    // modulos so aparece ao importar/atualizar ou pelo botao em
    // Modulos, nunca sozinho ao entrar.
    unset($_SESSION['pending_base_updates'], $_SESSION['pending_base_updates_show']);
    header('Location: index.php?page=dashboard');
    exit;
}

function renderScopedFlash(?array $flash, string $scope): string {
    if (!$flash || (string)($flash['scope'] ?? 'global') !== $scope) {
        return '';
    }
    $cls = ($flash['type'] ?? '') === 'error' ? 'alert-danger' : (($flash['type'] ?? '') === 'warning' ? 'alert-warning' : (($flash['type'] ?? '') === 'info' ? 'alert-info' : 'alert-success'));
    return '<div class="alert ' . $cls . ' alert-dismissible fade show small py-2 px-3 mb-3" role="alert">'
        . h((string)($flash['message'] ?? ''))
        . '<button type="button" class="btn-close btn-sm" data-bs-dismiss="alert" aria-label="Fechar"></button></div>';
}

// ============================================================================
// LIMPEZA DO CATÁLOGO: módulos não associados a nenhum módulo base
// Órfão = linha em ext_modules SEM nenhuma implantação
// (ext_module_deployments, ativa ou desativada). Nunca entram na limpeza:
// módulo associado/implantado em qualquer base, expansão do Painel
// ("target":"painel", instalada ou não — ela pertence ao Painel, não a uma
// base), o Core e módulo exigido (requiresModules) por módulo implantado.
// Contrato completo: docs/LIMPEZA-CATALOGO.md
// ============================================================================

/** Linhas de tabela opcional (pode ainda não existir); [] se ausente. */
function catalogOptionalRows(LocalDbAdapter $db, string $sql): array {
    try {
        return $db->query($sql)->fetch_all(MYSQLI_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Classifica o catálogo para a limpeza.
 * Retorna ['orphans' => [...], 'protected' => [...com '_reason'],
 * 'associatedCount' => int]. Só 'orphans' podem ser excluídos.
 */
function catalogOrphanModules(LocalDbAdapter $db): array {
    $modules = $db->query('SELECT * FROM ext_modules ORDER BY name ASC')->fetch_all(MYSQLI_ASSOC);
    $depCount = [];
    foreach ($db->query('SELECT module_id, COUNT(*) AS c FROM ext_module_deployments GROUP BY module_id')->fetch_all(MYSQLI_ASSOC) as $r) {
        $depCount[(int)$r['module_id']] = (int)$r['c'];
    }
    $expansionSlugs = [];
    foreach (catalogOptionalRows($db, 'SELECT slug, status FROM ext_painel_expansions') as $r) {
        $expansionSlugs[strtolower((string)$r['slug'])] = (string)($r['status'] ?? '');
    }
    // Slug exigido por módulo implantado em alguma base: protegido, mesmo
    // que ele próprio ainda não esteja implantado (vínculo, guia item 9).
    $requiredByDeployed = [];
    foreach ($modules as $m) {
        if (($depCount[(int)$m['id']] ?? 0) === 0) continue;
        $manifest = json_decode((string)($m['manifest_json'] ?? '{}'), true) ?: [];
        foreach ((array)($manifest['requiresModules'] ?? []) as $req) {
            $reqSlug = is_array($req) ? (string)($req['slug'] ?? '') : (string)$req;
            if ($reqSlug !== '') $requiredByDeployed[strtolower($reqSlug)][] = moduleDisplayName($m);
        }
    }
    $coreSlugs = ['painel-master', 'painel_master', 'core', 'painel-configuracoes'];
    $orphans = [];
    $protected = [];
    $associatedCount = 0;
    foreach ($modules as $m) {
        if (($depCount[(int)$m['id']] ?? 0) > 0) { $associatedCount++; continue; }
        $slug = strtolower((string)$m['slug']);
        $manifest = json_decode((string)($m['manifest_json'] ?? '{}'), true) ?: [];
        $target = strtolower(trim((string)($manifest['target'] ?? $manifest['targetArea'] ?? 'base')));
        $tier = strtolower(trim((string)($manifest['moduleTier'] ?? '')));
        $reason = '';
        if (in_array($slug, $coreSlugs, true) || $target === 'core' || $tier === 'core') {
            $reason = 'é o Core do Painel';
        } elseif ($target === 'painel' || isset($expansionSlugs[$slug])) {
            $reason = isset($expansionSlugs[$slug])
                ? 'expansão do Painel instalada/em uso'
                : 'expansão do Painel (pertence ao Painel, não a uma base)';
        } elseif (!empty($requiredByDeployed[$slug])) {
            $reason = 'exigido por módulo implantado: ' . implode(', ', array_unique($requiredByDeployed[$slug]));
        }
        if ($reason !== '') {
            $m['_reason'] = $reason;
            $protected[] = $m;
        } else {
            $orphans[] = $m;
        }
    }
    return ['orphans' => $orphans, 'protected' => $protected, 'associatedCount' => $associatedCount];
}

/**
 * Backup prévio de um órfão em storage/modules/.backups/<lote>/:
 * cópia do ZIP do catálogo (se houver), JSON com a linha completa do
 * catálogo + valores de configuração/preços por slug (restauração manual:
 * reimportar o ZIP pela tela de Módulos; o JSON é a referência do que
 * existia). Retorna ['ok'=>bool,'files'=>[...],'warnings'=>[...]].
 * Sem backup gravável, o módulo NÃO é excluído.
 */
function catalogOrphanBackup(LocalDbAdapter $db, array $mod, string $batchDir): array {
    $slug = trim((string)preg_replace('/[^a-z0-9-]/', '-', strtolower((string)$mod['slug'])), '-');
    if ($slug === '') return ['ok' => false, 'files' => [], 'warnings' => ['slug inválido']];
    if (!is_dir($batchDir) && !@mkdir($batchDir, 0750, true)) {
        return ['ok' => false, 'files' => [], 'warnings' => ['sem permissão para criar a pasta de backup']];
    }
    $files = [];
    $warnings = [];
    $version = trim((string)preg_replace('/[^A-Za-z0-9._-]/', '-', (string)($mod['version'] ?? '')), '-.') ?: 'sem-versao';
    $zipSrc = __DIR__ . '/storage/modules/' . $slug . '.zip';
    if (is_file($zipSrc)) {
        $zipDst = $batchDir . '/' . $slug . '-v' . $version . '.zip';
        if (@copy($zipSrc, $zipDst)) {
            $files[] = basename($zipDst);
        } else {
            return ['ok' => false, 'files' => $files, 'warnings' => ['falha ao copiar o ZIP do catálogo para o backup']];
        }
    } else {
        $warnings[] = 'sem ZIP em storage/modules/ (backup só do registro do catálogo)';
    }
    $slugEsc = str_replace("'", "''", (string)$mod['slug']);
    $snapshot = [
        'excluido_em' => date('c'),
        'motivo' => 'Limpeza do catálogo: módulo não associado a nenhum módulo base.',
        'restauracao' => 'Reimporte o .zip deste backup em Módulos → Importar / Atualizar. Este JSON guarda o registro que existia no catálogo.',
        'modulo' => $mod,
        'config_valores' => catalogOptionalRows($db, "SELECT * FROM ext_module_config_values WHERE module_slug = '" . $slugEsc . "'"),
        'precos' => catalogOptionalRows($db, "SELECT * FROM ext_module_prices WHERE module_slug = '" . $slugEsc . "'"),
        'chaves_de_modulo' => count(catalogOptionalRows($db, "SELECT id FROM ext_module_keys WHERE module_slug = '" . $slugEsc . "'")),
    ];
    $jsonName = $slug . '-v' . $version . '.json';
    if (@file_put_contents($batchDir . '/' . $jsonName, json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false) {
        return ['ok' => false, 'files' => $files, 'warnings' => ['falha ao gravar o JSON de backup do catálogo']];
    }
    $files[] = $jsonName;
    return ['ok' => true, 'files' => $files, 'warnings' => $warnings];
}

// ============================================================================
// AUTO-INSTALADOR GRÁFICO (BANCO LOCAL SQLITE, .ENV OU APPLICATION/CONFIG/DATABASE.PHP)
// ============================================================================
if (!is_file($configPath)) {
    $defaultScanRoot = dirname(__DIR__, 2) ?: dirname(__DIR__);
    $detectedList = scanMaposInstallationsOnFtp($defaultScanRoot);
    $firstDetected = $detectedList[0] ?? [];
    $sqliteAvailable = extension_loaded('pdo_sqlite');
    $setupError = null;

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'auto_setup') {
        verifyCsrf();
        $dbDriver = (string)($_POST['db_driver'] ?? ($sqliteAvailable ? 'sqlite' : 'mysqli'));
        if (!in_array($dbDriver, ['sqlite', 'mysqli'], true)) {
            $dbDriver = 'sqlite';
        }
        $dbHost = trim((string)($_POST['db_host'] ?? '127.0.0.1'));
        $dbPort = (int)($_POST['db_port'] ?? 3306);
        $dbName = trim((string)($_POST['db_name'] ?? ''));
        $dbUser = trim((string)($_POST['db_user'] ?? ''));
        $dbPass = (string)($_POST['db_pass'] ?? '');
        $adminName = trim((string)($_POST['admin_name'] ?? 'Administrador Master'));
        $adminEmail = strtolower(trim((string)($_POST['admin_email'] ?? 'admin@painelmaster.local')));
        $envDefaultPass = trim((string)(getenv('PAINEL_DEFAULT_PASSWORD') ?: ''));
        $adminPass = (string)($_POST['admin_pass'] ?? '');
        if ($adminPass === '' && $envDefaultPass !== '') {
            $adminPass = $envDefaultPass;
        }
        $ftpBaseDir = trim((string)($_POST['ftp_base_dir'] ?? $defaultScanRoot));
        $githubRepo = trim((string)($_POST['github_repo'] ?? 'https://github.com/RamonSilva20/mapos'));

        if ($adminEmail === '' || strlen($adminPass) < 6) {
            $setupError = 'Informe e-mail do Super Admin e uma senha inicial (mín. 6 caracteres — editável depois no painel).';
        } elseif ($dbDriver === 'mysqli' && ($dbName === '' || $dbUser === '')) {
            $setupError = 'Para modo MySQLi, preencha nome do banco e usuário (ou selecione Banco Local SQLite Automático).';
        } else {
            try {
                $appKey = bin2hex(random_bytes(32));
                $sqlitePath = __DIR__ . '/storage/database/painel_master.sqlite';
                $cfgData = [
                    'db_driver' => $dbDriver,
                    'sqlite_path' => $sqlitePath,
                    'db_host' => $dbHost,
                    'db_port' => $dbPort,
                    'db_name' => $dbName,
                    'db_user' => $dbUser,
                    'db_pass' => $dbPass,
                    'app_key' => $appKey,
                    'installed_at' => date('c'),
                ];

                $conn = new LocalDbAdapter($cfgData);
                $schemaFile = $dbDriver === 'sqlite' ? '/sql/schema_sqlite.sql' : '/sql/schema.sql';
                $schemaSql = (string)file_get_contents(__DIR__ . $schemaFile);
                $conn->execSchema($schemaSql);

                $configExport = "<?php\nreturn " . var_export($cfgData, true) . ";\n";
                if (!safeWriteFile($configPath, $configExport)) {
                    throw new RuntimeException('Sem permissão de escrita para gravar config.php.');
                }
                @chmod($configPath, 0640);
                if ($dbDriver === 'sqlite' && is_file($sqlitePath)) {
                    @chmod($sqlitePath, 0640);
                }

                $passHash = password_hash($adminPass, PASSWORD_DEFAULT);
                $stmt = $conn->prepare(
                    "INSERT IGNORE INTO ext_users (name, email, password_hash, role, active) VALUES (?, ?, ?, 'super_admin', 1)"
                );
                $stmt->bind_param('sss', $adminName, $adminEmail, $passHash);
                $stmt->execute();
                $stmt->close();

                setSetting($conn, 'ftp_base_dir', $ftpBaseDir);
                setSetting($conn, 'github_update_repo', $githubRepo);
                setSetting($conn, 'github_update_branch', 'main');

                $allFound = scanMaposInstallationsOnFtp($ftpBaseDir);
                foreach ($allFound as $item) {
                    $si = $conn->prepare(
                        "INSERT INTO ext_installations (name, url, mapos_version, responsible, environment, status, mapos_root_path, notes)
                         VALUES (?, ?, ?, ?, 'Producao', 'Ativa', ?, ?)"
                    );
                    $verDetected = (string)($item['mapos_version'] ?: '6.0.0');
                    $note = 'Detectado automaticamente no FTP (' . $item['relation'] . ')';
                    $si->bind_param('ssssss', $item['name'], $item['url'], $verDetected, $adminName, $item['path'], $note);
                    $si->execute();
                    $si->close();
                }

                recordAudit($conn, 'SUCCESS', 'sistema', 'setup.complete', 'PAINEL Master v' . PAINEL_MASTER_VERSION . ' instalado em modo ' . strtoupper($dbDriver) . ' (' . count($allFound) . ' MapOS detectado(s)).', [
                    'name' => $adminName,
                    'email' => $adminEmail,
                    'role' => 'super_admin',
                ]);

                redirectWithFlash('index.php', 'success', 'Banco ' . ($dbDriver === 'sqlite' ? 'Local SQLite' : 'MySQLi') . ' criado com sucesso! Faça login com sua senha (editável a qualquer momento).');
            } catch (Throwable $e) {
                $setupError = 'Erro ao inicializar banco: ' . $e->getMessage();
            }
        }
    }
    ?>
<!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Auto-Instalação — PAINEL Master v<?= h(PAINEL_MASTER_VERSION) ?></title>
  <style>
    :root{--bg:#f3f5f8;--surface:#ffffff;--border:#dfe4ea;--text:#1f262d;--muted:#556270;--accent:#1b5e3f;--accent-hover:#144830;--green:#28b779;--red:#da542e}
    @media(prefers-color-scheme:dark){:root{--bg:#151921;--surface:#1e2430;--border:#2f3848;--text:#e8edf4;--muted:#9aa5b5}}
    *{box-sizing:border-box}
    body{margin:0;font-family:'Open Sans',system-ui,-apple-system,sans-serif;background:var(--bg);color:var(--text);display:flex;min-height:100vh;align-items:center;justify-content:center;padding:18px}
    .card{width:100%;max-width:670px;background:var(--surface);border:1.5px solid var(--accent);border-radius:12px;padding:28px}
    h1{font-weight:700;font-size:24px;margin:0 0 6px;letter-spacing:-.02em}
    p{color:var(--muted);font-size:13.5px;line-height:1.5;margin:0 0 18px}
    .grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}
    label{display:block;font-size:12px;font-weight:600;color:var(--text);margin-bottom:6px}
    input,select{width:100%;padding:10px 12px;border:1px solid var(--border);border-radius:8px;font-size:13px;background:var(--bg);color:var(--text)}
    .btn{margin-top:20px;width:100%;padding:12px;background:var(--accent);color:#fff;border:none;border-radius:8px;font-size:14px;font-weight:600;cursor:pointer}
    .btn:hover{background:var(--accent-hover)}
    .ok{background:rgba(40,183,121,.12);border:1px solid rgba(40,183,121,.35);color:var(--green);padding:12px;border-radius:8px;font-size:12.5px;margin-bottom:16px;word-break:break-word}
    .err{background:rgba(218,84,46,.12);border:1px solid rgba(218,84,46,.35);color:var(--red);padding:12px;border-radius:8px;font-size:12.5px;margin-bottom:16px}
    .mode-box{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:16px}
    .mode-opt{border:1.5px solid var(--accent);border-radius:10px;padding:12px;cursor:pointer;font-size:12.5px}
    .mode-opt input{width:auto;margin-right:6px}
    hr{border:none;border-top:1px solid var(--border);margin:18px 0}
    .mode-desc{color:#575652;font-weight:400}
    .mt-12{margin-top:12px}
    #mysqli_fields{margin-bottom:14px}
    .pm-oculto{display:none}
    @media(max-width:640px){.card{padding:20px}.grid,.mode-box{grid-template-columns:1fr}}
  </style>
</head>
<body>
  <div class="card">
    <h1>PAINEL Master v<?= h(PAINEL_MASTER_VERSION) ?></h1>
    <?php if (count($detectedList) > 0): ?>
      <div class="ok">
        <strong><?= count($detectedList) ?> instalação(ões) de base detectada(s) no servidor FTP:</strong><br />
        <?php foreach ($detectedList as $d): ?>
          · <?= h($d['name']) ?> (<code><?= h($d['path']) ?></code>)<br />
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php if ($setupError): ?><div class="err"><?= h($setupError) ?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
      <input type="hidden" name="action" value="auto_setup" />

      <label>Modo do Banco de Dados</label>
      <div class="mode-box">
        <label class="mode-opt">
          <input type="radio" name="db_driver" value="sqlite" <?= $sqliteAvailable ? 'checked' : '' ?> onchange="document.getElementById('mysqli_fields').style.display='none'" />
          <strong>Banco Local (SQLite)</strong><br />
          <span class="mode-desc"><code>storage/database/painel_master.sqlite</code></span>
        </label>
        <label class="mode-opt">
          <input type="radio" name="db_driver" value="mysqli" <?= !$sqliteAvailable ? 'checked' : '' ?> onchange="document.getElementById('mysqli_fields').style.display='block'" />
          <strong>MySQLi (externo / base)</strong><br />
          <span class="mode-desc">MySQL/MariaDB existente.</span>
        </label>
      </div>

      <div id="mysqli_fields"<?= $sqliteAvailable ? ' class="pm-oculto"' : '' ?>>
        <div class="grid">
          <div><label>Host MySQLi</label><input name="db_host" value="<?= h($firstDetected['db_host'] ?? '127.0.0.1') ?>" /></div>
          <div><label>Porta</label><input name="db_port" type="number" value="<?= h($firstDetected['db_port'] ?? '3306') ?>" /></div>
          <div><label>Banco de Dados</label><input name="db_name" value="<?= h($firstDetected['db_name'] ?? 'mapos') ?>" /></div>
          <div><label>Usuário MySQLi</label><input name="db_user" value="<?= h($firstDetected['db_user'] ?? '') ?>" /></div>
        </div>
        <div class="mt-12"><label>Senha MySQLi</label><input name="db_pass" type="password" /></div>
      </div>

      <div class="grid">
        <div><label>Diretório base de varredura FTP</label><input name="ftp_base_dir" value="<?= h($defaultScanRoot) ?>" /></div>
        <div><label>Repositório GitHub (auto-atualização)</label><input name="github_repo" value="https://github.com/RamonSilva20/mapos" /></div>
      </div>
      <hr />
      <div class="grid">
        <div><label>Nome Super Admin</label><input name="admin_name" required value="Administrador Master" /></div>
        <div><label>E-mail Super Admin</label><input name="admin_email" type="email" required value="admin@painelmaster.local" /></div>
      </div>
      <div class="mt-12">
        <label>Senha inicial Super Admin (mín. 6 caracteres)</label>
        <input name="admin_pass" type="password" minlength="6" required placeholder="Defina a senha inicial de acesso" />
      </div>
      <button class="btn" type="submit">Criar Banco Local e Instalar PAINEL Master v<?= h(PAINEL_MASTER_VERSION) ?></button>
    </form>
  </div>
</body>
</html>
    <?php
    exit;
}

// ============================================================================
// CONEXÃO, LOGIN & ROTAS
// ============================================================================
$cfgRaw = require $configPath;
$cfg = is_array($cfgRaw) ? normalizePainelConfig($cfgRaw) : normalizePainelConfig([]);
try {
    $db = getDb($cfg);
    ensurePainelSchema($db);
} catch (Throwable $bootErr) {
    logPainelError('DB_BOOT', $bootErr->getMessage());
    renderPainelFatalCard(
        'Não foi possível conectar ao banco do PAINEL Master',
        $bootErr->getMessage(),
        'Verifique as credenciais em config.php, se o banco SQLite em storage/database/ tem permissão de escrita (755/644) e se a extensão pdo_sqlite ou mysqli está habilitada no PHP.'
    );
    exit;
}

if (($_GET['action'] ?? '') === 'logout') {
    try {
        if (!empty($_SESSION['user']['id'])) {
            $pmSessoes = painelSessoesDoUsuario($db, (int)$_SESSION['user']['id'], session_id());
            foreach ($pmSessoes as $pmSessao) {
                if (!empty($pmSessao['atual'])) painelSessaoRevogar($db, (int)$pmSessao['id'], (int)$_SESSION['user']['id']);
            }
        }
    } catch (Throwable $e) {}
    session_destroy();
    header('Location: index.php');
    exit;
}

// Recuperar senha / redefinir / 2FA: ações sem login (com CSRF).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'request_password_reset') {
    verifyCsrf();
    $pmBase = trim(getSetting($db, 'public_base_url', '')) ?: painelPublicUrl();
    try {
        senhaResetSolicitar($db, $cfg, (string)($_POST['email'] ?? ''), authIp(), $pmBase);
    } catch (Throwable $e) { /* resposta genérica sempre */ }
    redirectWithFlash('index.php', 'success', 'Se este e-mail tiver conta no Painel, o link de recuperação foi enviado. Ele vale 1 hora. Se não chegar, peça ao Super Admin.');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reset_password') {
    verifyCsrf();
    $pmToken = (string)($_POST['token'] ?? '');
    $pmNova = (string)($_POST['new_password'] ?? '');
    if ($pmNova !== (string)($_POST['confirm_password'] ?? '')) {
        redirectWithFlash('index.php?redefinir=' . urlencode($pmToken), 'error', 'A nova senha não confere na confirmação.');
    }
    $pmRes = senhaResetUsar($db, $pmToken, $pmNova);
    if (!$pmRes['ok']) redirectWithFlash('index.php?redefinir=' . urlencode($pmToken), 'error', $pmRes['erro']);
    redirectWithFlash('index.php', 'success', 'Senha redefinida. Entre com a nova senha.');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login_2fa_cancel') {
    verifyCsrf();
    unset($_SESSION['pending_2fa']);
    header('Location: index.php');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login_2fa') {
    verifyCsrf();
    $pmPendente = $_SESSION['pending_2fa'] ?? null;
    if (!is_array($pmPendente) || (int)($pmPendente['expires'] ?? 0) < time()) {
        unset($_SESSION['pending_2fa']);
        redirectWithFlash('index.php', 'error', 'O código expirou. Entre de novo com e-mail e senha.');
    }
    $pmUserId = (int)$pmPendente['user_id'];
    $stmt = $db->prepare('SELECT id, name, email, role, active FROM ext_users WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $pmUserId);
    $stmt->execute();
    $pmUser = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$pmUser || (int)$pmUser['active'] !== 1) {
        unset($_SESSION['pending_2fa']);
        redirectWithFlash('index.php', 'error', 'Conta indisponível. Fale com o Super Admin.');
    }
    if (totpLoginConferir($db, $cfg, $pmUserId, (string)($_POST['code'] ?? ''))) {
        painelLoginConcluir($db, $pmUser);
    }
    $_SESSION['pending_2fa']['attempts'] = (int)($pmPendente['attempts'] ?? 0) + 1;
    authTentativaRegistrar($db, (string)$pmUser['email'], authIp(), false);
    if ($_SESSION['pending_2fa']['attempts'] >= 5) {
        unset($_SESSION['pending_2fa']);
        recordAudit($db, 'WARN', 'seguranca', 'auth.2fa_failed', '5 códigos 2FA errados seguidos para ' . $pmUser['email'] . '; login cancelado.',
            ['name' => (string)$pmUser['name'], 'email' => (string)$pmUser['email'], 'role' => (string)$pmUser['role']]);
        redirectWithFlash('index.php', 'error', 'Muitos códigos errados. Entre de novo com e-mail e senha.');
    }
    redirectWithFlash('index.php', 'error', 'Código inválido. Confira o app autenticador ou use um código de recuperação.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    verifyCsrf();
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $pass = (string)($_POST['password'] ?? '');
    if (authTentativasBloqueado($db, $email, authIp())) {
        redirectWithFlash('index.php', 'error', 'Muitas tentativas erradas. Aguarde 15 minutos e tente de novo.');
    }
    $stmt = $db->prepare('SELECT id, name, email, password_hash, role, active FROM ext_users WHERE email = ? LIMIT 1');
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $userRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($userRow && (int)$userRow['active'] === 1 && password_verify($pass, $userRow['password_hash'])) {
        if (totpAtivo($db, (int)$userRow['id'])) {
            $_SESSION['pending_2fa'] = ['user_id' => (int)$userRow['id'], 'expires' => time() + 300, 'attempts' => 0];
            header('Location: index.php');
            exit;
        }
        painelLoginConcluir($db, $userRow);
    }
    authTentativaRegistrar($db, $email, authIp(), false);
    redirectWithFlash('index.php', 'error', 'Credenciais inválidas.');
}

$currentUser = $_SESSION['user'] ?? null;
if ($currentUser && function_exists('sincronizarCentralSeCoreSubiu')) {
    // Core subiu: central/helper novos vão p/ as bases na 1ª abertura,
    // sem precisar atualizar/desinstalar módulo (1.0.1).
    sincronizarCentralSeCoreSubiu($db);
}
if (!$currentUser) {
    ?>
<!doctype html>
<html lang="pt-BR" data-bs-theme="light">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Login — PAINEL Master v<?= h(PAINEL_MASTER_VERSION) ?></title>
<?= painelPwaHeadHtml() ?>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
  <link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet" />
  <script>(function(){var p=localStorage.getItem('pm_theme')||'dark';var d=p==='dark'||(p==='system'&&window.matchMedia('(prefers-color-scheme: dark)').matches);document.documentElement.setAttribute('data-bs-theme',d?'dark':'light');})();</script>
  <style>
    body{font-family:'Plus Jakarta Sans',system-ui,-apple-system,sans-serif;min-height:100vh}
    .pm-brand-box{width:40px;height:40px;border-radius:10px;background:#1b5e3f;color:#fff;display:inline-flex;align-items:center;justify-content:center;font-size:20px}
    .btn-primary{background-color:#1b5e3f;border-color:#1b5e3f}
    .btn-primary:hover{background-color:#144830;border-color:#144830}
    .pm-login-card{width:100%;max-width:440px;border-radius:12px;border:1.5px solid #1b5e3f}
    .pm-link-verde{color:#1b5e3f}
    .modal-content{--bs-modal-border-color:#1b5e3f;border:1.5px solid #1b5e3f}
    .modal-header,.modal-footer{border-color:#1b5e3f}
  </style>
</head>
<body class="bg-body-tertiary d-flex align-items-center justify-content-center p-3">
  <div class="card shadow-sm pm-login-card">
    <div class="card-body p-4">
      <div class="d-flex align-items-center gap-3 mb-3">
        <span class="pm-brand-box"><i class="bx bx-layer"></i></span>
        <div>
          <h1 class="h5 fw-bold mb-0">PAINEL Master</h1>
          <div class="small text-secondary font-monospace">v<?= h(PAINEL_MASTER_VERSION) ?></div>
        </div>
      </div>
      <?php if ($flash): ?>
        <div class="alert <?= $flash['type'] === 'error' ? 'alert-danger' : ($flash['type'] === 'warning' ? 'alert-warning' : 'alert-success') ?> py-2 small"><?= h($flash['message']) ?></div>
      <?php endif; ?>
      <?php
        $pmResetToken = trim((string)($_GET['redefinir'] ?? ''));
        $pmResetValido = $pmResetToken !== '' ? senhaResetValidar($db, $pmResetToken) : null;
        $pmPendente2fa = !empty($_SESSION['pending_2fa']) && (int)($_SESSION['pending_2fa']['expires'] ?? 0) >= time();
      ?>
      <?php if ($pmResetToken !== ''): ?>
        <?php if ($pmResetValido): ?>
          <p class="small text-secondary">Escolha a nova senha de <strong><?= h($pmResetValido['email']) ?></strong>.</p>
          <form method="post">
            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
            <input type="hidden" name="action" value="reset_password" />
            <input type="hidden" name="token" value="<?= h($pmResetToken) ?>" />
            <div class="mb-3">
              <label class="form-label small fw-semibold">Nova senha</label>
              <input class="form-control" name="new_password" type="password" minlength="6" required autofocus autocomplete="new-password" />
            </div>
            <div class="mb-3">
              <label class="form-label small fw-semibold">Confirmar nova senha</label>
              <input class="form-control" name="confirm_password" type="password" minlength="6" required autocomplete="new-password" />
            </div>
            <button class="btn btn-primary w-100 fw-semibold py-2" type="submit">Salvar nova senha</button>
          </form>
        <?php else: ?>
          <div class="alert alert-danger py-2 small">Link inválido ou expirado. Peça um novo em "Esqueci minha senha".</div>
          <a class="btn btn-outline-secondary w-100" href="index.php?recuperar=1">Pedir novo link</a>
        <?php endif; ?>
      <?php elseif ($pmPendente2fa): ?>
        <p class="small text-secondary">Digite o código de 6 dígitos do app autenticador, ou um código de recuperação.</p>
        <form method="post">
          <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
          <input type="hidden" name="action" value="login_2fa" />
          <div class="mb-3">
            <label class="form-label small fw-semibold">Código</label>
            <input class="form-control text-center fs-5" name="code" inputmode="numeric" autocomplete="one-time-code" required autofocus placeholder="000000" />
          </div>
          <button class="btn btn-primary w-100 fw-semibold py-2" type="submit">Confirmar e entrar</button>
        </form>
        <form method="post" class="mt-2">
          <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
          <input type="hidden" name="action" value="login_2fa_cancel" />
          <button class="btn btn-link btn-sm w-100 text-decoration-none" type="submit">Cancelar e voltar</button>
        </form>
      <?php elseif (!empty($_GET['recuperar'])): ?>
        <p class="small text-secondary">Informe o e-mail da conta. Enviaremos um link p/ criar nova senha (vale 1 hora).</p>
        <form method="post">
          <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
          <input type="hidden" name="action" value="request_password_reset" />
          <div class="mb-3">
            <label class="form-label small fw-semibold">E-mail</label>
            <input class="form-control" name="email" type="email" required autofocus autocomplete="username" />
          </div>
          <button class="btn btn-primary w-100 fw-semibold py-2" type="submit">Enviar link de recuperação</button>
        </form>
        <div class="text-center mt-2"><a class="small" href="index.php">Voltar p/ o login</a></div>
      <?php else: ?>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
        <input type="hidden" name="action" value="login" />
        <div class="mb-3">
          <label class="form-label small fw-semibold">E-mail</label>
          <input class="form-control" name="email" type="email" required autofocus autocomplete="username" />
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Senha</label>
          <input class="form-control" name="password" type="password" required autocomplete="current-password" />
        </div>
        <button class="btn btn-primary w-100 fw-semibold py-2" type="submit">
          <i class="bx bx-log-in-circle align-middle me-1"></i> Entrar no Painel
        </button>
        <div class="text-center mt-2"><a class="small" href="index.php?recuperar=1">Esqueci minha senha</a></div>
      </form>
      <?php endif; ?>
      <div class="mt-3 pt-3 border-top d-flex justify-content-between align-items-center">
        <span class="small text-secondary">Painel Master v<?= h(PAINEL_MASTER_VERSION) ?> · © <?= date('Y') ?> Edgar Meireles · <a href="https://github.com/ICCodeLib/-Map-OS---Painel-Extra" target="_blank" rel="noopener">GitHub</a></span>
        <button type="button" class="btn btn-link btn-sm text-decoration-none p-0 fw-semibold pm-link-verde" data-bs-toggle="modal" data-bs-target="#pmLoginDocsModal">
          <i class="bx bx-help-circle align-middle me-1"></i>? Ajuda
        </button>
      </div>
    </div>
  </div>

  <div class="modal fade" id="pmLoginDocsModal" tabindex="-1" aria-labelledby="pmLoginDocsLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title fw-bold" id="pmLoginDocsLabel">Ajuda — PAINEL Master v<?= h(PAINEL_MASTER_VERSION) ?></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
        </div>
        <div class="modal-body small">
          <ol class="text-secondary mb-0">
            <li>Entre com sua conta de administrador.</li>
            <li>Em <strong>Ambientes</strong>, cadastre ou detecte a base.</li>
            <li>Em <strong>Módulos</strong>, importe o <code>.zip</code> e confirme nas bases.</li>
          </ol>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-primary btn-sm" data-bs-dismiss="modal">Fechar</button>
        </div>
      </div>
    </div>
  </div>
  <script>
  // Leva em segundo plano (1.0.1): consulta o andamento; a própria
  // consulta retoma a fila no servidor se ela tiver parado. Ao
  // concluir, recarrega uma vez p/ mostrar resultado/modal/cards.
  (function(){
    var banner = document.getElementById('pmInstallJobBanner');
    if (!banner || banner.getAttribute('data-pm-job-status') === 'done') return;
    var done0 = banner.getAttribute('data-pm-job-done');
    function consultar(){
      fetch('index.php?page=install_job_status', {credentials: 'same-origin'})
        .then(function(r){ return r.json(); })
        .then(function(j){
          if (!j || !j.ok) { setTimeout(consultar, 5000); return; }
          if (j.status === 'done' || String(j.done) !== String(done0)) { location.reload(); return; }
          setTimeout(consultar, 4000);
        })
        .catch(function(){ setTimeout(consultar, 6000); });
    }
    setTimeout(consultar, 2500);
  })();
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
    <?php
    exit;
}

// Edição de usuário (1.0.1): a sessão é conferida no banco a cada
// acesso — usuário desativado/excluído perde a sessão na hora e
// nome/e-mail/perfil editados valem sem precisar logar de novo.
try {
    $stSessionUser = $db->prepare('SELECT id, name, email, role, active FROM ext_users WHERE id = ? LIMIT 1');
    $stSessionUser->bind_param('i', $currentUser['id']);
    $stSessionUser->execute();
    $sessionUserRow = $stSessionUser->get_result()->fetch_assoc();
    $stSessionUser->close();
    if (!$sessionUserRow || (int)$sessionUserRow['active'] !== 1) {
        unset($_SESSION['user']);
        redirectWithFlash('index.php', 'error', 'Sua conta foi desativada. Fale com o Super Admin.');
    }
    $currentUser = [
        'id' => (int)$sessionUserRow['id'],
        'name' => $sessionUserRow['name'],
        'email' => $sessionUserRow['email'],
        'role' => $sessionUserRow['role'],
    ];
    $_SESSION['user'] = $currentUser;
} catch (Throwable $e) {
    // Banco indisponível aqui não derruba quem já estava logado.
}
// Sessão encerrada em Minha conta/Usuários (ou senha trocada) cai aqui.
if (!painelSessaoValida($db, (int)$currentUser['id'], session_id(), authIp(), authUserAgent())) {
    unset($_SESSION['user']);
    redirectWithFlash('index.php', 'error', 'Sua sessão foi encerrada. Entre de novo.');
}

$isAdmin = isAdminRole($currentUser['role']);
$isSuperAdmin = $currentUser['role'] === 'super_admin';
$isAuditor = $currentUser['role'] === 'auditor';
$page = (string)($_GET['page'] ?? 'dashboard');
// Página por perfil (menu e URL direta): Administração/Backups/Sistema/
// Financeiro/API só admin; Usuários só Super Admin; Auditoria admin/auditor.
$pmPaginasAdmin = ['admin', 'backups', 'system', 'finance', 'workbench', 'speedtest', 'ddns'];
if (in_array($page, $pmPaginasAdmin, true) && !$isAdmin) {
    redirectWithFlash('index.php?page=dashboard', 'error', 'Seu perfil não acessa esta área.');
}
if ($page === 'users' && !$isSuperAdmin) {
    redirectWithFlash('index.php?page=dashboard', 'error', 'Usuários é área do Super Admin.');
}
if ($page === 'logs' && !$isAdmin && !$isAuditor) {
    redirectWithFlash('index.php?page=dashboard', 'error', 'Seu perfil não acessa a Auditoria.');
}
// Status da leva de instalação/atualização em segundo plano (1.0.1):
// a tela de Módulos consulta de tempos em tempos; se a leva ficou
// incompleta (conexão caiu, tela fechou, hospedagem matou o processo)
// e nenhum processo está rodando, ESTA consulta retoma a fila depois
// de responder — sem duplicar o que já instalou.
if ($page === 'install_job_status') {
    header('Content-Type: application/json; charset=utf-8');
    if (!$isAdmin) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Apenas Administradores.']);
        exit;
    }
    $pmJob = installJobIncomplete() ?? installJobLatest();
    if (!$pmJob) {
        echo json_encode(['ok' => true, 'status' => 'none', 'done' => 0, 'total' => 0]);
        exit;
    }
    [$pmDone, $pmTotal] = installJobProgress($pmJob);
    $pmPayload = json_encode([
        'ok' => true,
        'job_id' => (string)$pmJob['id'],
        'kind' => (string)($pmJob['kind'] ?? ''),
        'status' => (string)($pmJob['status'] ?? ''),
        'done' => $pmDone,
        'total' => $pmTotal,
        'result_type' => (string)($pmJob['result_type'] ?? ''),
        'summary' => (string)($pmJob['summary'] ?? ''),
        'pending_count' => count((array)($pmJob['pending_base_updates'] ?? [])),
        'log' => array_slice((array)($pmJob['log'] ?? []), -40),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    ignore_user_abort(true);
    session_write_close();
    header('Content-Length: ' . strlen((string)$pmPayload));
    header('Connection: close');
    echo $pmPayload;
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } else {
        while (ob_get_level() > 0) @ob_end_flush();
        flush();
    }
    if (($pmJob['status'] ?? '') !== 'done') {
        try { installJobsRun($db, $cfg); } catch (Throwable $e) {}
    }
    exit;
}
// Teste de velocidade (1.0.1): endpoints só-admin. Payload de teste
// descartável, teto de 8 MB por requisição, nada gravado no servidor.
if (in_array($page, ['speed_ping', 'speed_download', 'speed_upload', 'speed_bases', 'speed_save'], true)) {
    header('Cache-Control: no-store, no-cache, must-revalidate');
    if (!$isAdmin) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Apenas Administradores.']);
        exit;
    }
    if ($page === 'speed_ping') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'server_ms' => round((microtime(true) - (float)($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true))) * 1000, 1)]);
        exit;
    }
    if ($page === 'speed_download') {
        $bytes = max(65536, min(SPEED_TEST_MAX_BYTES, (int)($_GET['bytes'] ?? 1048576)));
        header('Content-Type: application/octet-stream');
        header('Content-Encoding: identity');
        header('Content-Length: ' . $bytes);
        $block = random_bytes(65536); // incompressível, gerado em memória
        $sent = 0;
        while ($sent < $bytes && !connection_aborted()) {
            $chunk = substr($block, 0, min(65536, $bytes - $sent));
            echo $chunk;
            $sent += strlen($chunk);
            if (ob_get_level() > 0) @ob_flush();
            flush();
        }
        exit;
    }
    // upload e salvar exigem CSRF (header ou campo)
    $csrf = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? ''));
    if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), $csrf)) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Sessão expirada. Recarregue a página.']);
        exit;
    }
    if ($page === 'speed_upload') {
        $in = fopen('php://input', 'rb');
        $got = 0;
        while ($in && !feof($in) && $got <= SPEED_TEST_MAX_BYTES) {
            $chunk = fread($in, 65536);
            if ($chunk === false || $chunk === '') break;
            $got += strlen($chunk); // descartado, nada gravado
        }
        if ($in) fclose($in);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'bytes' => min($got, SPEED_TEST_MAX_BYTES)]);
        exit;
    }
    if ($page === 'speed_bases') {
        $out = [];
        try {
            $rows = $db->query('SELECT name, url FROM ext_installations ORDER BY id ASC LIMIT 10')->fetch_all(MYSQLI_ASSOC);
            foreach ($rows as $r) {
                $t = speedTestBaseLatency((string)$r['url']);
                $out[] = ['name' => (string)$r['name'], 'ms' => $t['ms'], 'status' => $t['status'], 'error' => $t['error']];
            }
        } catch (Throwable $e) {}
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'bases' => $out], JSON_UNESCAPED_UNICODE);
        exit;
    }
    // speed_save
    $data = json_decode((string)($_POST['result'] ?? ''), true);
    header('Content-Type: application/json; charset=utf-8');
    if (!is_array($data)) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Resultado inválido.']);
        exit;
    }
    $entry = speedTestSave($db, $currentUser, $data);
    echo json_encode(['ok' => true, 'entry' => $entry], JSON_UNESCAPED_UNICODE);
    exit;
}
// Telemetria simples (1.0.1): aviso único de instalação, disparado
// por fetch ao admin abrir o Painel (não trava a tela; timeout curto e
// falha silenciosa no telemetrySendPing). Sem consentimento ou sem
// endpoint configurado, não envia nada.
if ($page === 'telemetry_ping') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $csrf = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? ''));
    if (!$isAdmin || $_SERVER['REQUEST_METHOD'] !== 'POST'
        || !hash_equals((string)($_SESSION['csrf_token'] ?? ''), $csrf)) {
        http_response_code(403);
        echo json_encode(['ok' => false]);
        exit;
    }
    try {
        telemetrySendPing($db, $cfg);
    } catch (Throwable $e) {
        // Silencioso: telemetria nunca atrapalha o uso do Painel.
    }
    echo json_encode(['ok' => true]);
    exit;
}
// Atualizacoes pendentes nas bases: so sao levantadas na tela de
// Modulos (botao "Confirmar nas bases"), nunca no login/dashboard
// nem abrindo modal sozinho. Importar/atualizar marca a abertura.
if ($page === 'modules' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    // Leva concluída em segundo plano: entrega as pendências nas bases
    // uma única vez (modal abre ao reabrir; fechar/dispensar não reabre).
    try {
        $pmDoneJob = installJobLatest();
        if ($pmDoneJob && ($pmDoneJob['status'] ?? '') === 'done'
            && empty($pmDoneJob['pending_delivered'])
            && !empty($pmDoneJob['pending_base_updates'])) {
            // Mescla com pendências já abertas (não perde a leva nova).
            $pmHave = [];
            foreach ((array)($_SESSION['pending_base_updates'] ?? []) as $r) {
                $pmHave[($r['slug'] ?? '') . '@' . ($r['version'] ?? '') . '#' . ($r['installation_id'] ?? '')] = true;
            }
            $_SESSION['pending_base_updates'] = array_values(array_merge(
                (array)($_SESSION['pending_base_updates'] ?? []),
                array_filter(
                    (array)$pmDoneJob['pending_base_updates'],
                    fn($r) => !isset($pmHave[($r['slug'] ?? '') . '@' . ($r['version'] ?? '') . '#' . ($r['installation_id'] ?? '')])
                        && !in_array(($r['slug'] ?? '') . '@' . ($r['version'] ?? '') . '#' . ($r['installation_id'] ?? ''), $_SESSION['dismissed_base_updates'] ?? [], true)
                )
            ));
            if (!empty($_SESSION['pending_base_updates'])) {
                $_SESSION['pending_base_updates_show'] = true;
            }
            $pmDoneJob['pending_delivered'] = true;
            installJobSave($pmDoneJob);
        }
    } catch (Throwable $e) {}
}
if ($page === 'modules' && $_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_SESSION['pending_base_updates'])) {
    // Pendência de antes da atualização do Core é reavaliada sozinha.
    try { $_SESSION['pending_base_updates'] = refreshPendingBaseUpdates($db, (array)$_SESSION['pending_base_updates']); } catch (Throwable $e) {}
}
if ($page === 'modules' && $_SERVER['REQUEST_METHOD'] === 'GET' && empty($_SESSION['pending_base_updates'])) {
    try {
        $pendingNow = array_values(array_filter(
            pendingModuleBaseUpdates($db, null),
            fn($r) => !in_array($r['slug'] . '@' . $r['version'] . '#' . $r['installation_id'], $_SESSION['dismissed_base_updates'] ?? [], true)
        ));
        if (!empty($pendingNow)) $_SESSION['pending_base_updates'] = $pendingNow;
    } catch (Throwable $e) {}
}
$ftpBaseDir = getSetting($db, 'ftp_base_dir', dirname(__DIR__, 2) ?: dirname(__DIR__));
$githubRepo = getSetting($db, 'github_update_repo', 'https://github.com/RamonSilva20/mapos');
$githubBranch = getSetting($db, 'github_update_branch', 'main');
$githubCheckResult = null;
$scannedResults = null;

if (($page === 'download_backup') && !empty($_GET['uid'])) {
    if (!$isAdmin) redirectWithFlash('index.php?page=dashboard', 'error', 'Seu perfil não baixa backups.');
    $uid = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$_GET['uid']);
    $stmt = $db->prepare('SELECT file_name FROM ext_backups WHERE backup_uid = ? LIMIT 1');
    $stmt->bind_param('s', $uid);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($row) {
        $base = realpath(__DIR__ . '/storage/backups');
        $target = $base ? realpath($base . '/' . basename($row['file_name'])) : false;
        if ($target && str_starts_with($target, $base . DIRECTORY_SEPARATOR) && is_file($target)) {
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="' . basename($row['file_name']) . '"');
            readfile($target);
            exit;
        }
    }
    redirectWithFlash('index.php?page=backups', 'error', 'Arquivo de backup não encontrado.');
}

if (($page === 'download_example') && !empty($_GET['file'])) {
    $safeFile = basename((string)$_GET['file']);
    $base = realpath(__DIR__ . '/modulos-exemplo');
    $target = $base ? realpath($base . DIRECTORY_SEPARATOR . $safeFile) : false;
    if ($target && str_starts_with($target, $base . DIRECTORY_SEPARATOR) && is_file($target) && str_ends_with(strtolower($safeFile), '.zip')) {
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $safeFile . '"');
        header('Content-Length: ' . (string)filesize($target));
        readfile($target);
        exit;
    }
    redirectWithFlash('index.php?page=modules', 'error', 'Pacote de módulo não encontrado em modulos-exemplo/.');
}

if ($page === 'export_logs') {
    if (!$isAdmin && !$isAuditor) redirectWithFlash('index.php?page=dashboard', 'error', 'Seu perfil não exporta a Auditoria.');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="painel-master-logs.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['ID', 'Data', 'Nivel', 'Categoria', 'Acao', 'Usuario', 'Email', 'Perfil', 'Mensagem']);
    [, $logWhere, $logTypes, $logParams] = auditoriaFiltro($_GET);
    $stLog = $db->prepare('SELECT id, created_at, level, category, action, actor_name, actor_email, actor_role, message FROM ext_audit_logs' . $logWhere . ' ORDER BY id DESC');
    if ($logTypes !== '') $stLog->bind_param($logTypes, ...$logParams);
    $stLog->execute();
    $res = $stLog->get_result();
    while ($r = $res->fetch_assoc()) {
        fputcsv($out, $r);
    }
    exit;
}

if ($page === 'module_proxy') {
    $modId = (int)($_GET['id'] ?? 0);
    $instId = (int)($_GET['inst'] ?? 0);
    $subPath = trim((string)($_GET['sub'] ?? ''));
    $forceRelogin = !empty($_GET['reauth']);

    $sm = $db->prepare('SELECT * FROM ext_modules WHERE id = ? LIMIT 1');
    $sm->bind_param('i', $modId);
    $sm->execute();
    $modRow = $sm->get_result()->fetch_assoc();
    $sm->close();

    $si = $db->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
    $si->bind_param('i', $instId);
    $si->execute();
    $instRow = $si->get_result()->fetch_assoc();
    $si->close();

    header('Content-Type: text/html; charset=utf-8');
    if (!$modRow || !$instRow) {
        echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><style>body{font-family:system-ui,sans-serif;padding:24px;color:#334155}</style></head><body><h3>Ambiente ou módulo não encontrado</h3><p>Selecione um ambiente e um módulo válidos no painel.</p></body></html>';
        exit;
    }

    $manifest = json_decode((string)($modRow['manifest_json'] ?? '{}'), true) ?: [];
    $baseRoute = trim((string)($manifest['maposRoute'] ?? ($manifest['extraMenu']['route'] ?? '')));
    $effectiveRoute = $subPath !== '' ? $subPath : $baseRoute;
    $email = trim((string)($instRow['mapos_login_email'] ?? ''));
    $pass = !empty($instRow['mapos_login_pass_enc']) ? decryptToken((string)$instRow['mapos_login_pass_enc'], (string)$cfg['app_key']) : '';

    $reqMethod = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $postData = $reqMethod === 'POST' ? $_POST : [];
    $res = maposAuthenticatedFetch($instRow, $effectiveRoute, $email, $pass, (int)$currentUser['id'], $forceRelogin, $reqMethod, $postData);

    if (empty($res['ok']) || (int)($res['status'] ?? 0) >= 400) {
        $errMsg = (string)($res['error'] ?? ('HTTP ' . (int)($res['status'] ?? 500)));
        echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><style>.card{border:1px solid #dfe4ea;border-radius:12px}</style></head><body class="p-4 bg-light"><div class="card border shadow-sm"><div class="card-body"><h5 class="fw-bold text-danger mb-2">Não foi possível abrir a tela autenticada</h5><p class="small text-secondary mb-2">' . h($errMsg) . '</p><p class="small text-muted mb-0">Verifique se o módulo foi instalado neste ambiente e se o e-mail e senha do usuário da base estão corretos no formulário acima.</p></div></div></body></html>';
        exit;
    }

    $html = (string)$res['body'];
    $instBase = rtrim((string)$instRow['url'], '/') . '/';
    $proxyPrefix = 'index.php?page=module_proxy&id=' . $modId . '&inst=' . $instId . '&sub=';
    $instUrlQuoted = preg_quote(rtrim((string)$instRow['url'], '/'), '#');

    // Reescreve links internos da rota do módulo para continuar autenticado dentro do visualizador
    $routeSlug = trim((string)(preg_replace('#^/?index\.php/#i', '', ltrim($baseRoute, '/'))), '/');
    if ($routeSlug !== '') {
        $rq = preg_quote($routeSlug, '#');
        $html = (string)preg_replace_callback(
            '#\b(href|action)=["\']((?:' . $instUrlQuoted . ')?/(?:index\.php/)?(' . $rq . '[^"\']*))["\']#i',
            static function (array $m) use ($proxyPrefix): string {
                return $m[1] . '="' . htmlspecialchars($proxyPrefix . rawurlencode($m[3]), ENT_QUOTES, 'UTF-8') . '"';
            },
            $html
        );
    }

    $baseTag = '<base href="' . htmlspecialchars($instBase, ENT_QUOTES, 'UTF-8') . '" />';
    if (stripos($html, '<head>') !== false) {
        $html = (string)preg_replace('/<head>/i', '<head>' . $baseTag, $html, 1);
    } elseif (stripos($html, '<head ') !== false) {
        $html = (string)preg_replace('/<head([^>]*)>/i', '<head$1>' . $baseTag, $html, 1);
    } else {
        $html = $baseTag . $html;
    }
    echo $html;
    exit;
}

// Arquivo declarativo de expansão do Painel (HTML/JS/CSS), servido só
// para usuário logado; a tela roda em iframe sandboxed no Painel.
if ($page === 'painel_expansion_asset') {
    $expSlug = preg_replace('/[^a-z0-9-]/', '-', strtolower((string)($_GET['slug'] ?? '')));
    $expFile = ltrim(str_replace('\\', '/', (string)($_GET['file'] ?? '')), '/');
    $expBase = realpath(painelExpansionDir($expSlug));
    $expTarget = ($expBase && $expFile !== '' && !str_contains($expFile, '..'))
        ? realpath($expBase . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $expFile)) : false;
    $expExt = strtolower(pathinfo($expFile, PATHINFO_EXTENSION));
    if (!$expTarget || !str_starts_with($expTarget, $expBase . DIRECTORY_SEPARATOR)
        || !is_file($expTarget) || !in_array($expExt, painelExpansionAllowedExtensions(), true)) {
        http_response_code(404);
        exit('Arquivo da expansão não encontrado.');
    }
    $expMime = ['html' => 'text/html; charset=utf-8', 'htm' => 'text/html; charset=utf-8',
        'js' => 'text/javascript; charset=utf-8', 'css' => 'text/css; charset=utf-8',
        'json' => 'application/json; charset=utf-8', 'svg' => 'image/svg+xml',
        'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
        'gif' => 'image/gif', 'webp' => 'image/webp', 'ico' => 'image/x-icon',
        'md' => 'text/plain; charset=utf-8', 'txt' => 'text/plain; charset=utf-8',
        'woff' => 'font/woff', 'woff2' => 'font/woff2'][$expExt] ?? 'application/octet-stream';
    header('Content-Type: ' . $expMime);
    header("Content-Security-Policy: sandbox allow-scripts");
    header('X-Content-Type-Options: nosniff');
    readfile($expTarget);
    exit;
}

// ============================================================================
// AÇÕES POST
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'scan_ftp') {
        if (!$isAdmin) redirectWithFlash('index.php?page=installations', 'error', 'Apenas Administradores.');
        $newDir = trim((string)($_POST['ftp_base_dir'] ?? $ftpBaseDir));
        setSetting($db, 'ftp_base_dir', $newDir);
        $ftpBaseDir = $newDir;
        $scannedResults = scanMaposInstallationsOnFtp($newDir);
        if (!empty($_POST['register_found'])) {
            $added = 0;
            $updated = 0;
            foreach ($scannedResults as $item) {
                $verDetected = (string)($item['mapos_version'] ?: '6.0.0');
                $chk = $db->prepare('SELECT id FROM ext_installations WHERE mapos_root_path = ? LIMIT 1');
                $chk->bind_param('s', $item['path']);
                $chk->execute();
                $exists = $chk->get_result()->fetch_assoc();
                $chk->close();
                if ($exists) {
                    $eid = (int)$exists['id'];
                    $upd = $db->prepare('UPDATE ext_installations SET url = ?, mapos_version = ? WHERE id = ?');
                    $upd->bind_param('ssi', $item['url'], $verDetected, $eid);
                    $upd->execute();
                    $upd->close();
                    $updated++;
                    continue;
                }
                $si = $db->prepare(
                    "INSERT INTO ext_installations (name, url, mapos_version, responsible, environment, status, mapos_root_path, notes)
                     VALUES (?, ?, ?, ?, 'Producao', 'Ativa', ?, ?)"
                );
                $note = 'Detectado no FTP (' . $item['relation'] . ')';
                $si->bind_param('ssssss', $item['name'], $item['url'], $verDetected, $currentUser['name'], $item['path'], $note);
                $si->execute();
                $si->close();
                $added++;
            }
            recordAudit($db, 'SUCCESS', 'ambiente', 'ftp.scan_register', 'Varredura FTP: ' . $added . ' nova(s), ' . $updated . ' atualizada(s).', $currentUser);
            redirectWithFlash('index.php?page=installations', 'success', $added . ' nova(s) cadastrada(s) e ' . $updated . ' atualizada(s) a partir de ' . $newDir);
        }
    }

    if ($action === 'save_installation' || $action === 'create_installation') {
        if (!$isAdmin) redirectWithFlash('index.php?page=installations', 'error', 'Apenas Administradores.');
        $name = trim((string)($_POST['name'] ?? ''));
        $url = trim((string)($_POST['url'] ?? ''));
        $ver = trim((string)($_POST['mapos_version'] ?? '6.0.0')) ?: '6.0.0';
        $rootPath = trim((string)($_POST['mapos_root_path'] ?? ''));
        $tokenPlain = trim((string)($_POST['api_token'] ?? ''));
        $maposEmail = trim((string)($_POST['mapos_login_email'] ?? ''));
        $maposPassPlain = (string)($_POST['mapos_login_password'] ?? '');
        $tlsInseguro = !empty($_POST['tls_inseguro']) ? 1 : 0;
        $autoTokenMsg = '';
        if ($tokenPlain === '' && $maposEmail !== '' && $maposPassPlain !== '' && $url !== '') {
            $cap = captureMaposApiToken($url, $maposEmail, $maposPassPlain, (bool)$tlsInseguro);
            if ($cap['ok']) {
                $tokenPlain = $cap['token'];
                $autoTokenMsg = ' Token da API capturado automaticamente!';
            }
        }
        $tokenEnc = $tokenPlain !== '' ? encryptToken($tokenPlain, (string)$cfg['app_key']) : '';
        $maposPassEnc = $maposPassPlain !== '' ? encryptToken($maposPassPlain, (string)$cfg['app_key']) : '';
        $stmt = $db->prepare(
            "INSERT INTO ext_installations (name, url, mapos_version, responsible, environment, status, api_token_enc, mapos_login_email, mapos_login_pass_enc, mapos_root_path, tls_inseguro)
             VALUES (?, ?, ?, ?, 'Producao', 'Ativa', ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param('ssssssssi', $name, $url, $ver, $currentUser['name'], $tokenEnc, $maposEmail, $maposPassEnc, $rootPath, $tlsInseguro);
        $stmt->execute();
        $stmt->close();
        recordAudit($db, 'SUCCESS', 'ambiente', 'installation.create', 'Ambiente "' . $name . '" cadastrado.' . $autoTokenMsg, $currentUser);
        redirectWithFlash('index.php?page=installations', 'success', 'Instalação cadastrada.' . $autoTokenMsg);
    }

    if ($action === 'update_installation') {
        if (!$isAdmin) redirectWithFlash('index.php?page=installations', 'error', 'Apenas Administradores.');
        $instId = (int)($_POST['installation_id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        $url = trim((string)($_POST['url'] ?? ''));
        $ver = trim((string)($_POST['mapos_version'] ?? '6.0.0')) ?: '6.0.0';
        $apiDocs = trim((string)($_POST['api_docs_path'] ?? '/api/v1')) ?: '/api/v1';
        $rootPath = trim((string)($_POST['mapos_root_path'] ?? ''));
        $tokenPlain = trim((string)($_POST['api_token'] ?? ''));
        $maposEmail = trim((string)($_POST['mapos_login_email'] ?? ''));
        $maposPassPlain = (string)($_POST['mapos_login_password'] ?? '');
        if ($instId <= 0 || $name === '' || $url === '') {
            redirectWithFlash('index.php?page=installations', 'error', 'Informe nome e URL válidos da instalação MapOS.');
        }
        $tlsInseguro = !empty($_POST['tls_inseguro']) ? 1 : 0;
        $stmt = $db->prepare('UPDATE ext_installations SET name=?, url=?, mapos_version=?, api_docs_path=?, mapos_root_path=?, mapos_login_email=?, tls_inseguro=? WHERE id=?');
        $stmt->bind_param('ssssssii', $name, $url, $ver, $apiDocs, $rootPath, $maposEmail, $tlsInseguro, $instId);
        $stmt->execute();
        $stmt->close();
        $autoTokenMsg = '';
        if ($tokenPlain === '' && $maposEmail !== '' && $maposPassPlain !== '') {
            $cap = captureMaposApiToken($url, $maposEmail, $maposPassPlain, (bool)$tlsInseguro);
            if ($cap['ok']) {
                $tokenPlain = $cap['token'];
                $autoTokenMsg = ' Token da API capturado automaticamente!';
            }
        }
        if ($tokenPlain !== '') {
            $enc = encryptToken($tokenPlain, (string)$cfg['app_key']);
            $st2 = $db->prepare('UPDATE ext_installations SET api_token_enc=? WHERE id=?');
            $st2->bind_param('si', $enc, $instId);
            $st2->execute();
            $st2->close();
        }
        if ($maposPassPlain !== '') {
            $pEnc = encryptToken($maposPassPlain, (string)$cfg['app_key']);
            $st3 = $db->prepare('UPDATE ext_installations SET mapos_login_pass_enc=? WHERE id=?');
            $st3->bind_param('si', $pEnc, $instId);
            $st3->execute();
            $st3->close();
        }
        recordAudit($db, 'SUCCESS', 'ambiente', 'installation.update', 'Conexão API/FTP/Login atualizada para "' . $name . '" (' . $url . ').' . ($tlsInseguro ? ' Exceção TLS inseguro LIGADA.' : '') . $autoTokenMsg, $currentUser);
        redirectWithFlash('index.php?page=installations', 'success', 'Conexão e credenciais atualizadas para "' . $name . '".' . $autoTokenMsg);
    }

    if ($action === 'capture_mapos_token') {
        if (!$isAdmin) redirectWithFlash('index.php?page=installations', 'error', 'Apenas Administradores.');
        $instId = (int)($_POST['installation_id'] ?? 0);
        $si = $db->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
        $si->bind_param('i', $instId);
        $si->execute();
        $inst = $si->get_result()->fetch_assoc();
        $si->close();
        if (!$inst) redirectWithFlash('index.php?page=installations', 'error', 'Instalação não encontrada.');

        $email = trim((string)($_POST['mapos_login_email'] ?? $inst['mapos_login_email'] ?? ''));
        $passPlain = (string)($_POST['mapos_login_password'] ?? '');
        if ($passPlain === '' && !empty($inst['mapos_login_pass_enc'])) {
            $passPlain = decryptToken((string)$inst['mapos_login_pass_enc'], (string)$cfg['app_key']);
        }
        $url = trim((string)($_POST['url'] ?? $inst['url'] ?? ''));
        $cap = captureMaposApiToken($url, $email, $passPlain, !empty($_POST['tls_inseguro']) || instalacaoTlsInseguro($inst));
        if (!$cap['ok']) {
            redirectWithFlash('index.php?page=installations&edit_inst=' . $instId, 'error', $cap['message']);
        }
        $encTok = encryptToken($cap['token'], (string)$cfg['app_key']);
        $stTok = $db->prepare("UPDATE ext_installations SET api_token_enc=?, last_test_status='ok', last_test_message=?, last_tested_at=CURRENT_TIMESTAMP WHERE id=?");
        $stTok->bind_param('ssi', $encTok, $cap['message'], $instId);
        $stTok->execute();
        $stTok->close();
        recordAudit($db, 'SUCCESS', 'ambiente', 'installation.capture_token', $cap['message'], $currentUser);
        redirectWithFlash('index.php?page=installations&edit_inst=' . $instId, 'success', $cap['message']);
    }

    if ($action === 'save_mapos_login') {
        $instId = (int)($_POST['installation_id'] ?? 0);
        $modId = (int)($_POST['module_id'] ?? 0);
        $maposEmail = trim((string)($_POST['mapos_login_email'] ?? ''));
        $maposPassPlain = (string)($_POST['mapos_login_password'] ?? '');
        $backUrl = 'index.php?page=module_screen&id=' . $modId . '&inst=' . $instId . '&reauth=1';
        if ($instId <= 0 || $maposEmail === '') {
            redirectWithFlash($backUrl, 'error', 'Informe o e-mail de login do usuário MapOS.');
        }
        if ($maposPassPlain !== '') {
            $pEnc = encryptToken($maposPassPlain, (string)$cfg['app_key']);
            $st = $db->prepare('UPDATE ext_installations SET mapos_login_email=?, mapos_login_pass_enc=? WHERE id=?');
            $st->bind_param('ssi', $maposEmail, $pEnc, $instId);
        } else {
            $st = $db->prepare('UPDATE ext_installations SET mapos_login_email=? WHERE id=?');
            $st->bind_param('si', $maposEmail, $instId);
        }
        $st->execute();
        $st->close();
        recordAudit($db, 'INFO', 'ambiente', 'installation.mapos_login', 'Credenciais de login MapOS atualizadas para visualização integrada (ambiente #' . $instId . ').', $currentUser);
        redirectWithFlash($backUrl, 'success', 'Credenciais do MapOS salvas com criptografia! Carregando tela autenticada...');
    }

    if ($action === 'test_installation_api') {
        if (!$isAdmin) redirectWithFlash('index.php?page=installations', 'error', 'Apenas Administradores.');
        $instId = (int)($_POST['installation_id'] ?? 0);
        $si = $db->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
        $si->bind_param('i', $instId);
        $si->execute();
        $inst = $si->get_result()->fetch_assoc();
        $si->close();
        if (!$inst) redirectWithFlash('index.php?page=installations', 'error', 'Instalação não encontrada.');

        $baseUrl = rtrim((string)$inst['url'], '/');
        $apiPath = '/' . ltrim((string)($inst['api_docs_path'] ?: '/api/docs/openapi.json'), '/');
        $targetUrl = $baseUrl . $apiPath;
        $token = !empty($inst['api_token_enc']) ? decryptToken((string)$inst['api_token_enc'], (string)$cfg['app_key']) : '';
        $headers = ['Accept: application/json', 'User-Agent: PAINEL-Master/' . PAINEL_MASTER_VERSION];
        if ($token !== '') $headers[] = 'Authorization: Bearer ' . $token;

        $ctx = stream_context_create(array_merge(
            ['http' => ['method' => 'GET', 'timeout' => 8, 'ignore_errors' => true, 'header' => implode("\r\n", $headers)]],
            pmStreamTlsOpts(instalacaoTlsInseguro($inst))
        ));
        $body = @file_get_contents($targetUrl, false, $ctx);
        $httpLine = $http_response_header[0] ?? '';
        preg_match('/\s(\d{3})\s/', $httpLine, $hm);
        $code = isset($hm[1]) ? (int)$hm[1] : 0;
        $ok = $code >= 200 && $code < 400;
        $statusStr = $ok ? 'online' : ($code === 401 || $code === 403 ? 'auth_error' : 'error');
        $msg = $ok
            ? 'Conexão API OK (HTTP ' . $code . ') em ' . $targetUrl
            : 'Falha HTTP ' . ($code ?: 'timeout') . ' ao consultar ' . $targetUrl;

        $up = $db->prepare('UPDATE ext_installations SET last_tested_at=NOW(), last_test_status=?, last_test_message=? WHERE id=?');
        $up->bind_param('ssi', $statusStr, $msg, $instId);
        $up->execute();
        $up->close();
        redirectWithFlash('index.php?page=installations', $ok ? 'success' : 'error', $msg);
    }

    if ($action === 'clear_import_console') {
        $_SESSION['import_console'] = [];
        $pmLatestJob = installJobLatest();
        if ($pmLatestJob) $_SESSION['import_console_cleared_job'] = (string)$pmLatestJob['id'];
        header('Location: index.php?page=modules#import-area');
        exit;
    }

    if ($action === 'set_theme') {
        $theme = (string)($_POST['theme'] ?? 'dark');
        if (!in_array($theme, ['dark', 'light', 'system'], true)) $theme = 'dark';
        $st = $db->prepare('UPDATE ext_users SET theme_preference = ? WHERE id = ?');
        $st->bind_param('si', $theme, $currentUser['id']);
        $st->execute();
        $st->close();
        header('Content-Type: application/json');
        echo json_encode(['ok' => true, 'theme' => $theme]);
        exit;
    }

    if ($action === 'import_zip' || $action === 'import_bundled_zip') {
        if (!$isAdmin) {
            appendImportConsole('ERROR', 'Apenas Administradores podem importar módulos.');
            redirectWithFlash('index.php?page=modules#import-area', 'error', 'Apenas Administradores.', 'import');
        }
        // Importacao de um ou varios arquivos de uma vez.
        $uploadFiles = [];
        if ($action === 'import_bundled_zip') {
            $safeName = basename((string)($_POST['bundled_file'] ?? ''));
            $baseEx = realpath(__DIR__ . '/modulos-exemplo');
            $cand = $baseEx ? realpath($baseEx . DIRECTORY_SEPARATOR . $safeName) : false;
            if (!$cand || !str_starts_with($cand, $baseEx . DIRECTORY_SEPARATOR) || !is_file($cand)) {
                appendImportConsole('ERROR', 'Pacote não encontrado em modulos-exemplo/.');
                redirectWithFlash('index.php?page=modules#import-area', 'error', 'Pacote não encontrado.', 'import');
            }
            $uploadFiles[] = ['path' => $cand, 'name' => $safeName];
        } else {
            $f = $_FILES['module_zip'] ?? null;
            if (is_array($f) && is_array($f['name'] ?? null)) {
                foreach ($f['name'] as $i => $name) {
                    if ((int)($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && !empty($f['tmp_name'][$i])) {
                        $uploadFiles[] = ['path' => (string)$f['tmp_name'][$i], 'name' => (string)$name];
                    } elseif ((int)($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                        appendImportConsole('ERROR', 'Falha no upload de "' . (string)$name . '" (limite: ' . (string)ini_get('upload_max_filesize') . ').');
                    }
                }
            } elseif (is_array($f) && (int)($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && !empty($f['tmp_name'])) {
                $uploadFiles[] = ['path' => (string)$f['tmp_name'], 'name' => (string)($f['name'] ?? 'modulo.zip')];
            }
            if (empty($uploadFiles)) {
                appendImportConsole('ERROR', 'Envie ao menos um arquivo .zip válido.');
                redirectWithFlash('index.php?page=modules#import-area', 'error', 'Envie ao menos um arquivo .zip válido.', 'import');
            }
        }
        // Ordem de atualização (regra do Edgar, 1.0.1): Painel/Core
        // sempre primeiro, módulos depois em sequência um a um — pacote
        // único é expandido e a fila reordenada, independente da ordem
        // dos arquivos. Se o Painel falhar, módulo compatível com o
        // Core atual segue (aviso amarelo); só bloqueia quem exige
        // Core mais novo (minPanelVersion).
        $expanded = importExpandAndOrderUploads($uploadFiles);
        $queueItems = $expanded['items'];
        // Leva persistida em segundo plano (1.0.1): fechar a tela ou
        // perder a conexão não cancela; andamento/resultado aparecem
        // ao reabrir Módulos e a fila retoma sem duplicar.
        $jobItems = [];
        foreach ($queueItems as $qItem) {
            $jobItems[] = [
                'kind' => 'import',
                'source' => (string)$qItem['path'],
                'name' => (string)$qItem['name'],
                'type' => (string)$qItem['type'],
                'label' => (string)$qItem['label'],
            ];
        }
        $job = installJobCreate('import', $currentUser, $jobItems, [
            'painel_url' => painelPublicUrl(),
            'return_url' => 'index.php?page=modules#import-area',
        ]);
        importCleanupExpanded($expanded['tmpDir'] ?? null);
        if (!$job) {
            appendImportConsole('ERROR', 'Não foi possível gravar a fila de instalação em storage/install-jobs/ (permissão de escrita). Nada foi instalado.');
            redirectWithFlash('index.php?page=modules#import-area', 'error', 'Sem permissão para gravar a fila de instalação no servidor. Nada foi instalado.', 'import');
        }
        if (count($queueItems) > 1) {
            $ordemTxt = [];
            foreach ($queueItems as $qi => $qItem) {
                $ordemTxt[] = ($qi + 1) . ') ' . ($qItem['type'] === 'core' ? 'Painel/Core' : 'Módulo') . ' "' . $qItem['name'] . '"';
            }
            installJobLog($job, 'INFO', 'Ordem desta leva (Painel primeiro, módulos em sequência): ' . implode(' · ', $ordemTxt) . '.');
        }
        installJobLog($job, 'INFO', 'Leva registrada no servidor com ' . count($jobItems) . ' item(ns). Fechar a tela ou perder a conexão não cancela a instalação.');
        installJobRespondAndRun($db, $cfg, 'index.php?page=modules#import-area', 'info',
            'Instalando em segundo plano. Detalhes no console.', 'import');
    }
    if ($action === 'deploy_multi') {
        if (!$isAdmin) redirectWithFlash('index.php?page=modules', 'error', 'Apenas Administradores.');
        $moduleId = (int)($_POST['module_id'] ?? 0);
        try {
            $instIds = $_POST['installation_ids'] ?? [];
            if (!is_array($instIds) || empty($instIds)) {
                redirectWithFlash('index.php?page=modules&open_console=' . $moduleId . '#mod-' . $moduleId, 'error', 'Selecione ao menos uma instalação MapOS.', 'module_' . $moduleId);
            }
            $sm = $db->prepare('SELECT * FROM ext_modules WHERE id = ? LIMIT 1');
            $sm->bind_param('i', $moduleId);
            $sm->execute();
            $mod = $sm->get_result()->fetch_assoc();
            $sm->close();
            if (!$mod) redirectWithFlash('index.php?page=modules', 'error', 'Módulo não encontrado.');
            $secDeploy = moduleSecurityForDisplay($db, (string)$mod['slug'], (string)$mod['version'], '');
            $secMode = moduleSecurityAckMode($db);
            if (!empty($secDeploy['requiresAck']) && $secMode === 'nunca') {
                // Padrão (1.0.1): nem pergunta a primeira vez — instala
                // direto, só registra no console/auditoria.
                moduleSecurityRecordAck($db, $currentUser, $secMode, [[
                    'name' => moduleDisplayName($mod), 'slug' => (string)$mod['slug'],
                    'version' => (string)$mod['version'], 'risk' => (string)($secDeploy['risk'] ?? 'alto'),
                ]], 'instalar/associar');
                appendPhpModuleConsole($db, $moduleId, 'WARN', 'seguranca', 'Risco alto aceito sem pergunta (configuração: não perguntar); registrado na auditoria.');
            } elseif (!empty($secDeploy['requiresAck']) && empty($_POST['security_ack'])) {
                appendPhpModuleConsole($db, $moduleId, 'WARN', 'seguranca', 'Instalação aguardando ciência do risco alto de segurança (análise estática do pacote).');
                redirectWithFlash('index.php?page=modules#mod-' . $moduleId, 'warning',
                    'Risco alto de segurança em "' . moduleDisplayName($mod) . '": ' . $secDeploy['summary']
                    . ' Abra Instalar / Associar, confira os achados e marque a ciência para instalar. Nada foi instalado.', 'module_' . $moduleId);
            }
            if (!empty($secDeploy['requiresAck']) && $secMode !== 'nunca' && !empty($_POST['security_ack'])) {
                moduleSecurityRecordAck($db, $currentUser, $secMode, [[
                    'name' => moduleDisplayName($mod), 'slug' => (string)$mod['slug'],
                    'version' => (string)$mod['version'], 'risk' => (string)($secDeploy['risk'] ?? 'alto'),
                ]], 'instalar/associar');
            }
            if (moduleTargetIsPainel($mod)) {
                redirectWithFlash('index.php?page=painel_expansion&slug=' . urlencode((string)$mod['slug']), 'warning',
                    'Expansão do Painel não é instalada em base: ela vive no Painel (Módulos → Expansões do Painel).');
            }

            // Leva persistida em segundo plano (1.0.1): fechar a
            // tela/perder a conexão não cancela a instalação.
            $jobItems = [];
            foreach ($instIds as $rawInstId) {
                $instId = (int)$rawInstId;
                $si = $db->prepare('SELECT id, name FROM ext_installations WHERE id = ? LIMIT 1');
                $si->bind_param('i', $instId);
                $si->execute();
                $inst = $si->get_result()->fetch_assoc();
                $si->close();
                if (!$inst) continue;
                $jobItems[] = [
                    'kind' => 'apply',
                    'apply_kind' => 'install',
                    'slug' => (string)$mod['slug'],
                    'name' => moduleDisplayName($mod),
                    'version' => (string)$mod['version'],
                    'installation_id' => $instId,
                    'inst_name' => (string)$inst['name'],
                ];
            }
            if (empty($jobItems)) {
                redirectWithFlash('index.php?page=modules&open_console=' . $moduleId . '#mod-' . $moduleId, 'error', 'Nenhuma base válida selecionada.', 'module_' . $moduleId);
            }
            $job = installJobCreate('apply', $currentUser, $jobItems, [
                'painel_url' => painelPublicUrl(),
                'return_url' => 'index.php?page=modules&open_console=' . $moduleId . '#mod-' . $moduleId,
            ]);
            if (!$job) {
                redirectWithFlash('index.php?page=modules&open_console=' . $moduleId . '#mod-' . $moduleId, 'error', 'Sem permissão para gravar a fila de instalação no servidor. Nada foi instalado.', 'module_' . $moduleId);
            }
            installJobLog($job, 'INFO', 'Instalação de "' . moduleDisplayName($mod) . '" registrada no servidor (' . count($jobItems) . ' base(s)). Fechar a tela ou perder a conexão não cancela.');
            installJobRespondAndRun($db, $cfg, 'index.php?page=modules#import-area', 'info',
                'Instalando em segundo plano. Detalhes no console.', 'import');
        } catch (Throwable $e) {
            if ($moduleId > 0) {
                appendPhpModuleConsole($db, $moduleId, 'ERROR', 'instalar', 'Erro capturado: ' . $e->getMessage());
            }
            redirectWithFlash('index.php?page=modules&open_console=' . $moduleId . '#mod-' . $moduleId, 'error', 'Erro tratado na instalação: ' . $e->getMessage(), 'module_' . $moduleId);
        }
    }


    if ($action === 'apply_base_updates') {
        if (!$isAdmin) redirectWithFlash('index.php?page=modules', 'error', 'Apenas Administradores.');
        $selected = array_map('intval', (array)($_POST['pending_keys'] ?? []));
        // Reavalia contra o Painel real antes de aplicar (1.0.1) e
        // só aplica item compatível na reavaliação.
        $_SESSION['pending_base_updates'] = refreshPendingBaseUpdates($db, (array)($_SESSION['pending_base_updates'] ?? []));
        $pending = $_SESSION['pending_base_updates'] ?? [];
        $selected = array_values(array_filter($selected, static fn(int $i): bool => isset($pending[$i]) && !empty($pending[$i]['compatible'])));
        // Confirmação de risco (1.0.1, regra do Edgar): padrão é NÃO
        // perguntar — nem a primeira vez; instala direto e só registra
        // no console/auditoria. Modo 'leva': uma confirmação cobre
        // todos os itens; 'sempre': confirmação por módulo.
        $secMode = moduleSecurityAckMode($db);
        $secHigh = [];
        foreach ($pending as $i => $row) {
            if (!in_array($i, $selected, true)) continue;
            $secRow = moduleSecurityForDisplay($db, (string)$row['slug'], (string)$row['version'],
                (($row['kind'] ?? 'update') === 'update') ? (string)($row['installed_version'] ?? '') : '');
            if (!empty($secRow['requiresAck'])) {
                $secHigh[$i] = ['name' => moduleDisplayName($row), 'slug' => (string)$row['slug'],
                    'version' => (string)$row['version'], 'risk' => (string)($secRow['risk'] ?? 'alto')];
            }
        }
        if ($secHigh && $secMode === 'leva' && empty($_POST['security_ack'])) {
            $_SESSION['pending_base_updates_show'] = true;
            appendImportConsole('WARN', 'SEGURANÇA: aplicação aguardando a confirmação única da leva (' . count($secHigh) . ' módulo(s) de risco alto).');
            redirectWithFlash('index.php?page=modules#import-area', 'warning',
                'Confirme uma vez no modal para aplicar os ' . count($secHigh) . ' módulo(s) de risco alto desta leva. Nada foi instalado/atualizado.', 'import');
        }
        if ($secHigh && $secMode === 'sempre') {
            $acked = array_map('intval', (array)($_POST['security_ack_items'] ?? []));
            foreach ($secHigh as $i => $item) {
                if (!in_array($i, $acked, true)) {
                    $_SESSION['pending_base_updates_show'] = true;
                    appendImportConsole('WARN', 'SEGURANÇA: aplicação aguardando ciência do risco alto de "' . $item['name'] . '".');
                    redirectWithFlash('index.php?page=modules#import-area', 'warning',
                        'Risco alto de segurança em "' . $item['name'] . '": marque a ciência dele no modal para aplicar. Nada foi instalado/atualizado.', 'import');
                }
            }
        }
        if ($secHigh) {
            moduleSecurityRecordAck($db, $currentUser, $secMode, array_values($secHigh), 'aplicar nas bases');
            if ($secMode === 'nunca') {
                appendImportConsole('WARN', 'SEGURANÇA: ' . count($secHigh) . ' módulo(s) de risco alto aceito(s) sem pergunta (configuração: não perguntar); registrado na auditoria.');
            }
        }
        // Leva persistida em segundo plano (1.0.1), na ordem do
        // modal (dependência antes do dependente), um a um em
        // sequência: fechar a tela/perder a conexão não cancela.
        $jobItems = [];
        foreach ($pending as $i => $row) {
            if (!in_array($i, $selected, true)) continue;
            $jobItems[] = [
                'kind' => 'apply',
                'apply_kind' => (($row['kind'] ?? 'update') === 'install') ? 'install' : 'update',
                'slug' => (string)($row['slug'] ?? ''),
                'name' => moduleDisplayName($row),
                'version' => (string)($row['version'] ?? ''),
                'installation_id' => (int)($row['installation_id'] ?? 0),
                'inst_name' => (string)($row['inst_name'] ?? ''),
            ];
        }
        if (empty($jobItems)) {
            unset($_SESSION['pending_base_updates'], $_SESSION['pending_base_updates_show']);
            appendImportConsole('OK', 'Nenhuma base selecionada; ficou só no catálogo.');
            redirectWithFlash('index.php?page=modules#import-area', 'success', 'Nenhuma base selecionada; ficou só no catálogo.', 'import');
        }
        $job = installJobCreate('apply', $currentUser, $jobItems, [
            'painel_url' => painelPublicUrl(),
            'return_url' => 'index.php?page=modules#import-area',
        ]);
        if (!$job) {
            $_SESSION['pending_base_updates_show'] = true;
            appendImportConsole('ERROR', 'Não foi possível gravar a fila de instalação em storage/install-jobs/ (permissão de escrita). Nada foi aplicado.');
            redirectWithFlash('index.php?page=modules#import-area', 'error', 'Sem permissão para gravar a fila de instalação no servidor. Nada foi aplicado.', 'import');
        }
        unset($_SESSION['pending_base_updates'], $_SESSION['pending_base_updates_show']);
        installJobLog($job, 'INFO', 'Aplicação nas bases registrada no servidor (' . count($jobItems) . ' item(ns) em sequência). Fechar a tela ou perder a conexão não cancela.');
        installJobRespondAndRun($db, $cfg, 'index.php?page=modules#import-area', 'info',
            'Aplicando nas bases. Detalhes no console.', 'import');
    }

    if ($action === 'resume_install_job') {
        if (!$isAdmin) redirectWithFlash('index.php?page=modules', 'error', 'Apenas Administradores.');
        $jobId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_POST['job_id'] ?? ''));
        $job = $jobId !== '' ? installJobRequeue($jobId) : null;
        if (!$job) redirectWithFlash('index.php?page=modules#import-area', 'error', 'Leva não encontrada.', 'import');
        installJobRespondAndRun($db, $cfg, 'index.php?page=modules#import-area', 'info',
            'Retomando. Detalhes no console.', 'import');
    }
    if ($action === 'dismiss_base_updates') {
        $_SESSION['dismissed_base_updates'] = array_map(
            fn($r) => $r['slug'] . '@' . $r['version'] . '#' . $r['installation_id'],
            $_SESSION['pending_base_updates'] ?? []
        );
        unset($_SESSION['pending_base_updates'], $_SESSION['pending_base_updates_show']);
        redirectWithFlash('index.php?page=modules#import-area', 'success', 'Mantido só no catálogo. Nada foi instalado/atualizado nas bases.', 'import');
    }

    if ($action === 'deactivate_module' || $action === 'reactivate_module') {
        if (!$isAdmin) redirectWithFlash('index.php?page=modules', 'error', 'Apenas Administradores.');
        $moduleId = (int)($_POST['module_id'] ?? 0);
        $instId = (int)($_POST['installation_id'] ?? 0);
        $sm = $db->prepare('SELECT * FROM ext_modules WHERE id = ? LIMIT 1');
        $sm->bind_param('i', $moduleId); $sm->execute();
        $mod = $sm->get_result()->fetch_assoc(); $sm->close();
        $si = $db->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
        $si->bind_param('i', $instId); $si->execute();
        $inst = $si->get_result()->fetch_assoc(); $si->close();
        if (!$mod || !$inst) redirectWithFlash('index.php?page=modules', 'error', 'Módulo ou base não encontrados.');
        if ($action === 'deactivate_module') {
            $dependents = moduleDependentsOnBase($db, (string)$mod['slug'], $instId);
            if (!empty($dependents)) {
                redirectWithFlash('index.php?page=modules#mod-' . $moduleId, 'error',
                    'Não é possível desativar "' . moduleDisplayName($mod) . '" em ' . $inst['name'] . ': o(s) módulo(s) ' . implode(', ', array_map(fn($d) => '"' . moduleDisplayName($d) . '"', $dependents)) . ' depende(m) dele. Desative/desinstale o dependente primeiro.',
                    'module_' . $moduleId);
            }
            $res = deactivateModuleOnBase($db, $mod, $inst);
            appendPhpModuleConsole($db, $moduleId, 'WARN', 'desativar', 'Módulo desativado e oculto na base ' . $inst['name'] . ' (menu, snippets e permissões removidos; arquivos e tabelas mantidos).', (string)$inst['name']);
            redirectWithFlash('index.php?page=modules#mod-' . $moduleId, empty($res['warnings']) ? 'success' : 'warning',
                'Módulo "' . moduleDisplayName($mod) . '" desativado na base ' . $inst['name'] . ': tudo oculto (menu, telas e integração). Arquivos e tabelas mantidos para reativar.' . (!empty($res['warnings']) ? ' Avisos: ' . implode('; ', $res['warnings']) : ''),
                'module_' . $moduleId);
        } else {
            $missingDeps = missingModuleDependenciesOnBase($db, $mod, $instId);
            if (!empty($missingDeps)) {
                redirectWithFlash('index.php?page=modules#mod-' . $moduleId, 'error',
                    'Não é possível reativar "' . moduleDisplayName($mod) . '" em ' . $inst['name'] . ': depende de ' . implode(', ', array_map(fn($d) => '"' . $d['name'] . '"', $missingDeps)) . ' ativo nesta base.',
                    'module_' . $moduleId);
            }
            $res = reactivateModuleOnBase($db, $mod, $inst);
            appendPhpModuleConsole($db, $moduleId, 'OK', 'reativar', 'Módulo reativado na base ' . $inst['name'] . '.', (string)$inst['name']);
            redirectWithFlash('index.php?page=modules#mod-' . $moduleId, empty($res['warnings']) ? 'success' : 'warning',
                'Módulo "' . moduleDisplayName($mod) . '" reativado na base ' . $inst['name'] . '.' . (!empty($res['warnings']) ? ' Avisos: ' . implode('; ', $res['warnings']) : ''),
                'module_' . $moduleId);
        }
    }

    if ($action === 'undeploy_module') {
        if (!$isAdmin) redirectWithFlash('index.php?page=modules', 'error', 'Apenas Administradores.');
        try {
            $depId = (int)($_POST['deployment_id'] ?? 0);
            $sd = $db->prepare('SELECT d.*, m.slug, m.name AS mod_name, m.display_name AS mod_display_name, m.manifest_json, i.name AS inst_name, i.mapos_root_path FROM ext_module_deployments d JOIN ext_modules m ON m.id=d.module_id JOIN ext_installations i ON i.id=d.installation_id WHERE d.id = ? LIMIT 1');
            $sd->bind_param('i', $depId);
            $sd->execute();
            $dep = $sd->get_result()->fetch_assoc();
            $sd->close();
            if (!$dep) redirectWithFlash('index.php?page=modules', 'error', 'Instalação não encontrada.');

            $rem = removeModuleCodePatchesOnDisk(
                ['slug' => $dep['slug'], 'manifest_json' => $dep['manifest_json']],
                ['mapos_root_path' => $dep['mapos_root_path']]
            );
            $up = $db->prepare("UPDATE ext_module_deployments SET status = 'disabled', connection_status = 'disconnected', compatibility_note = ? WHERE id = ?");
            $note = 'Removido do MapOS em ' . date('d/m/Y H:i');
            $up->bind_param('si', $note, $depId);
            $up->execute();
            $up->close();
            appendPhpModuleConsole($db, (int)$dep['module_id'], 'INFO', 'remover', 'Removido de ' . $dep['inst_name'] . ' (' . count($rem['removed']) . ' arquivo(s) limpos).', (string)$dep['inst_name']);
            recordAudit($db, 'INFO', 'modulo', 'module.undeploy', 'Módulo "' . moduleDisplayName($dep) . '" removido de ' . $dep['inst_name'] . '.', $currentUser);
            redirectWithFlash('index.php?page=modules&open_console=' . (int)$dep['module_id'] . '#mod-' . (int)$dep['module_id'], 'success', 'Módulo "' . moduleDisplayName($dep) . '" removido de ' . $dep['inst_name'] . '.', 'module_' . (int)$dep['module_id']);
        } catch (Throwable $e) {
            redirectWithFlash('index.php?page=modules', 'error', 'Erro tratado ao remover módulo: ' . $e->getMessage());
        }
    }

    if ($action === 'uninstall_module') {
        if (!$isAdmin) redirectWithFlash('index.php?page=modules', 'error', 'Apenas Administradores.');
        try {
            $moduleId = (int)($_POST['module_id'] ?? 0);
            $depId = (int)($_POST['deployment_id'] ?? 0);
            $dropTables = !empty($_POST['drop_tables']);
            $removeCatalog = !empty($_POST['remove_catalog']);
            $sm = $db->prepare('SELECT * FROM ext_modules WHERE id = ? LIMIT 1');
            $sm->bind_param('i', $moduleId);
            $sm->execute();
            $mod = $sm->get_result()->fetch_assoc();
            $sm->close();
            if (!$mod) redirectWithFlash('index.php?page=modules', 'error', 'Módulo não encontrado.');
            $depsQuery = $depId > 0
                ? 'SELECT d.*, i.name AS inst_name, i.mapos_root_path FROM ext_module_deployments d JOIN ext_installations i ON i.id=d.installation_id WHERE d.id = ? AND d.module_id = ?'
                : 'SELECT d.*, i.name AS inst_name, i.mapos_root_path FROM ext_module_deployments d JOIN ext_installations i ON i.id=d.installation_id WHERE d.module_id = ?';
            $sd = $db->prepare($depsQuery);
            if ($depId > 0) { $sd->bind_param('ii', $depId, $moduleId); } else { $sd->bind_param('i', $moduleId); }
            $sd->execute();
            $deps = $sd->get_result()->fetch_all(MYSQLI_ASSOC);
            $sd->close();
            $allRemoved = [];
            $allWarnings = [];
            foreach ($deps as $dep) {
                $dependents = moduleDependentsOnBase($db, (string)$mod['slug'], (int)$dep['installation_id']);
                if (!empty($dependents)) {
                    $allWarnings[] = $dep['inst_name'] . ': desinstalação bloqueada, ' . implode(', ', array_map(fn($d) => '"' . moduleDisplayName($d) . '"', $dependents)) . ' depende(m) deste módulo nesta base';
                    appendPhpModuleConsole($db, $moduleId, 'WARN', 'vinculo', 'Desinstalação bloqueada em ' . $dep['inst_name'] . ': dependente ativo.', (string)$dep['inst_name']);
                    continue;
                }
                $res = uninstallModuleFromBase($db, $mod, ['id' => (int)$dep['installation_id'], 'mapos_root_path' => $dep['mapos_root_path']], $dropTables, getMaposTablePrefix($db));
                $allRemoved = array_merge($allRemoved, $res['removed']);
                $allWarnings = array_merge($allWarnings, $res['warnings']);
                $del = $db->prepare('DELETE FROM ext_module_deployments WHERE id = ?');
                $del->bind_param('i', $dep['id']);
                $del->execute();
                $del->close();
                appendPhpModuleConsole($db, $moduleId, 'INFO', 'desinstalar', 'Desinstalado de ' . $dep['inst_name'] . ' (' . count($res['removed']) . ' item(ns) removidos' . ($dropTables ? ', tabelas removidas' : ', tabelas mantidas') . ').', (string)$dep['inst_name']);
            }
            if ($removeCatalog) {
                $left = $db->prepare('SELECT COUNT(*) AS c FROM ext_module_deployments WHERE module_id = ?');
                $left->bind_param('i', $moduleId);
                $left->execute();
                $remaining = (int)($left->get_result()->fetch_assoc()['c'] ?? 0);
                $left->close();
                if ($remaining === 0) {
                    $delM = $db->prepare('DELETE FROM ext_modules WHERE id = ?');
                    $delM->bind_param('i', $moduleId);
                    $delM->execute();
                    $delM->close();
                    @unlink(__DIR__ . '/storage/modules/' . preg_replace('/[^a-z0-9-]/', '-', strtolower((string)$mod['slug'])) . '.zip');
                }
            }
            recordAudit($db, empty($allWarnings) ? 'SUCCESS' : 'WARN', 'modulo', 'module.uninstall', 'Módulo "' . moduleDisplayName($mod) . '" desinstalado de ' . count($deps) . ' base(s)' . ($dropTables ? ' com remoção de tabelas' : '') . ($removeCatalog ? ' e removido do catálogo' : '') . '.', $currentUser);
            $msg = 'Módulo "' . moduleDisplayName($mod) . '" desinstalado de ' . count($deps) . ' base(s): ' . count($allRemoved) . ' item(ns) removidos (backup prévio na base).' . (!empty($allWarnings) ? ' Avisos: ' . implode('; ', $allWarnings) : '');
            redirectWithFlash('index.php?page=modules', empty($allWarnings) ? 'success' : 'error', $msg);
        } catch (Throwable $e) {
            redirectWithFlash('index.php?page=modules', 'error', 'Erro tratado ao desinstalar: ' . $e->getMessage());
        }
    }

    if ($action === 'save_module_config') {
        if (!$isAdmin) redirectWithFlash('index.php?page=modules', 'error', 'Apenas Administradores.');
        $moduleId = (int)($_POST['module_id'] ?? 0);
        try {
            $sm = $db->prepare('SELECT * FROM ext_modules WHERE id = ? LIMIT 1');
            $sm->bind_param('i', $moduleId);
            $sm->execute();
            $mod = $sm->get_result()->fetch_assoc();
            $sm->close();
            if (!$mod) redirectWithFlash('index.php?page=modules', 'error', 'Módulo não encontrado.');
            $existingCfg = json_decode((string)($mod['config_json'] ?? '{}'), true);
            if (!is_array($existingCfg)) $existingCfg = [];
            $postedCfg = is_array($_POST['cfg'] ?? null) ? $_POST['cfg'] : [];
            foreach ($postedCfg as $k => $v) {
                $cleanK = preg_replace('/[^a-zA-Z0-9_.-]/', '', (string)$k);
                if ($cleanK === '') continue;
                $existingCfg[$cleanK] = is_string($v) ? trim($v) : $v;
            }
            $json = json_encode($existingCfg, JSON_UNESCAPED_UNICODE);
            $up = $db->prepare('UPDATE ext_modules SET config_json = ? WHERE id = ?');
            $up->bind_param('si', $json, $moduleId);
            $up->execute();
            $up->close();
            appendPhpModuleConsole($db, $moduleId, 'OK', 'config', 'Configurações salvas (' . count($existingCfg) . ' parâmetro(s)).');
            redirectWithFlash('index.php?page=modules&open_console=' . $moduleId . '#mod-' . $moduleId, 'success', 'Configurações do módulo salvas.', 'module_' . $moduleId);
        } catch (Throwable $e) {
            redirectWithFlash('index.php?page=modules#mod-' . $moduleId, 'error', 'Erro ao salvar configurações: ' . $e->getMessage(), 'module_' . $moduleId);
        }
    }

    if ($action === 'clear_module_console') {
        if (!$isAdmin) redirectWithFlash('index.php?page=modules', 'error', 'Apenas Administradores.');
        $moduleId = (int)($_POST['module_id'] ?? 0);
        if ($moduleId > 0) {
            $empty = '[]';
            $up = $db->prepare('UPDATE ext_modules SET console_json = ? WHERE id = ?');
            $up->bind_param('si', $empty, $moduleId);
            $up->execute();
            $up->close();
        }
        redirectWithFlash('index.php?page=modules&open_console=' . $moduleId . '#mod-' . $moduleId, 'success', 'Console do módulo limpo.', 'module_' . $moduleId);
    }

    if ($action === 'rename_module') {
        // Renomear = nome de exibição no Painel (display_name), sem tocar
        // slug/manifesto. Vazio ou igual ao original volta ao nome do
        // manifesto. Só admin; auditoria + console registram a troca e o
        // menu Extras das bases ativas é reaplicado com backup.
        if (!$isAdmin) redirectWithFlash('index.php?page=modules', 'error', 'Apenas Administradores podem renomear módulos.');
        $moduleId = (int)($_POST['module_id'] ?? 0);
        $sm = $db->prepare('SELECT * FROM ext_modules WHERE id = ? LIMIT 1');
        $sm->bind_param('i', $moduleId);
        $sm->execute();
        $mod = $sm->get_result()->fetch_assoc();
        $sm->close();
        if (!$mod) redirectWithFlash('index.php?page=modules', 'error', 'Módulo não encontrado.');
        $newName = trim((string)preg_replace('/\s+/u', ' ', strip_tags((string)($_POST['display_name'] ?? ''))));
        if (mb_strlen($newName) > 120) {
            redirectWithFlash('index.php?page=modules#mod-' . $moduleId, 'error', 'Nome de exibição muito longo (máx. 120 caracteres).', 'module_' . $moduleId);
        }
        $originalName = formatModuleDisplayName((string)$mod['name'], (string)$mod['slug']);
        $oldDisplay = moduleDisplayName($mod);
        $storeName = ($newName === '' || $newName === $originalName) ? null : $newName;
        $up = $db->prepare('UPDATE ext_modules SET display_name = ? WHERE id = ?');
        $up->bind_param('si', $storeName, $moduleId);
        $up->execute();
        $up->close();
        $mod['display_name'] = $storeName;
        $newDisplay = moduleDisplayName($mod);
        $menuWarnings = reapplyModuleExtrasMenuLabel($db, $mod);
        $detail = $storeName === null
            ? 'Nome de exibição restaurado para o original do manifesto: "' . $originalName . '" (antes: "' . $oldDisplay . '").'
            : 'Módulo renomeado para exibição: "' . $oldDisplay . '" → "' . $newDisplay . '" (original do manifesto: "' . $originalName . '"; slug inalterado).';
        appendPhpModuleConsole($db, $moduleId, empty($menuWarnings) ? 'OK' : 'WARN', 'renomear',
            $detail . (empty($menuWarnings) ? ' Menu Extras reaplicado nas bases ativas.' : ' Avisos no menu Extras: ' . implode('; ', $menuWarnings)));
        recordAudit($db, empty($menuWarnings) ? 'SUCCESS' : 'WARN', 'modulo', 'module.rename', $detail, $currentUser);
        redirectWithFlash('index.php?page=modules#mod-' . $moduleId, empty($menuWarnings) ? 'success' : 'warning',
            $detail . (!empty($menuWarnings) ? ' Avisos: ' . implode('; ', $menuWarnings) : ''), 'module_' . $moduleId);
    }

    if ($action === 'delete_orphan_modules') {
        // Limpeza do catálogo (docs/LIMPEZA-CATALOGO.md): exclui TODOS os
        // módulos sem associação a módulo base que foram LISTADOS no modal
        // (ids enviados), com confirmação forte, backup prévio e auditoria.
        // A lista é recalculada aqui: quem ganhou associação/proteção entre
        // abrir o modal e confirmar é pulado com aviso; órfão novo que não
        // estava na lista NÃO é excluído nesta rodada.
        if (!$isAdmin) redirectWithFlash('index.php?page=modules', 'error', 'Apenas Administradores do Painel podem excluir módulos não associados.');
        try {
            if (trim((string)($_POST['confirm_text'] ?? '')) !== 'EXCLUIR' || empty($_POST['confirm_aware'])) {
                redirectWithFlash('index.php?page=modules', 'warning', 'Limpeza cancelada: marque a ciência e digite EXCLUIR para confirmar. Nada foi excluído.');
            }
            $listedIds = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['module_ids'] ?? [])), static fn(int $i): bool => $i > 0)));
            $catalog = catalogOrphanModules($db);
            $orphanById = [];
            foreach ($catalog['orphans'] as $o) $orphanById[(int)$o['id']] = $o;
            $targets = [];
            $skipped = [];
            foreach ($listedIds as $id) {
                if (isset($orphanById[$id])) $targets[] = $orphanById[$id];
                else $skipped[] = '#' . $id . ' (não é mais órfão: ganhou associação/proteção ou já saiu do catálogo)';
            }
            if (empty($targets)) {
                redirectWithFlash('index.php?page=modules', 'success', 'Não há módulos não associados para excluir. Nada foi alterado.'
                    . (!empty($skipped) ? ' Pulados: ' . implode('; ', $skipped) . '.' : ''));
            }
            $stamp = date('Ymd_His');
            $batchRel = 'storage/modules/.backups/catalogo-orfaos-' . $stamp;
            $batchDir = __DIR__ . '/' . $batchRel;
            $deleted = [];
            $warnings = $skipped;
            foreach ($targets as $mod) {
                $label = '"' . moduleDisplayName($mod) . '" (' . $mod['slug'] . ' v' . $mod['version'] . ')';
                $backup = catalogOrphanBackup($db, $mod, $batchDir);
                foreach ($backup['warnings'] as $w) $warnings[] = $label . ': ' . $w;
                if (!$backup['ok']) {
                    $warnings[] = $label . ' NÃO excluído (backup prévio falhou).';
                    continue;
                }
                // Exclusão guardada: só apaga se continuar sem implantação.
                $del = $db->prepare('DELETE FROM ext_modules WHERE id = ? AND NOT EXISTS (SELECT 1 FROM ext_module_deployments WHERE module_id = ext_modules.id)');
                $modId = (int)$mod['id'];
                $del->bind_param('i', $modId);
                $del->execute();
                $del->close();
                $check = $db->prepare('SELECT id FROM ext_modules WHERE id = ? LIMIT 1');
                $check->bind_param('i', $modId);
                $check->execute();
                $stillThere = $check->get_result()->fetch_assoc();
                $check->close();
                if ($stillThere) {
                    $warnings[] = $label . ' NÃO excluído (ganhou associação a uma base).';
                    continue;
                }
                // Resíduos por slug do catálogo (histórico financeiro e de
                // auditoria ficam; chave de módulo órfã não pode sobrar).
                foreach (['ext_module_keys', 'ext_module_config_values', 'ext_module_prices'] as $residueTable) {
                    try {
                        $rd = $db->prepare('DELETE FROM ' . $residueTable . ' WHERE module_slug = ?');
                        $slugVal = (string)$mod['slug'];
                        $rd->bind_param('s', $slugVal);
                        $rd->execute();
                        $rd->close();
                    } catch (Throwable $e) { /* tabela opcional ausente */ }
                }
                // Arquivos do catálogo: ZIP sai (cópia já no backup) e pastas
                // de trabalho vão para o backup do lote.
                $safeSlug = trim((string)preg_replace('/[^a-z0-9-]/', '-', strtolower((string)$mod['slug'])), '-');
                @unlink(__DIR__ . '/storage/modules/' . $safeSlug . '.zip');
                foreach ([$safeSlug . '_workspace', $safeSlug . '_originals'] as $dirName) {
                    $dirPath = __DIR__ . '/storage/modules/' . $dirName;
                    if (is_dir($dirPath) && !@rename($dirPath, $batchDir . '/' . $dirName)) {
                        $warnings[] = $label . ': pasta ' . $dirName . ' não pôde ser movida para o backup.';
                    }
                }
                $deleted[] = ['id' => $modId, 'slug' => (string)$mod['slug'], 'name' => moduleDisplayName($mod),
                    'version' => (string)$mod['version'], 'backup_files' => $backup['files']];
            }
            if (!empty($deleted) && is_dir($batchDir)) {
                @file_put_contents($batchDir . '/_resumo.json', json_encode([
                    'excluido_em' => date('c'),
                    'por' => ['nome' => (string)($currentUser['name'] ?? ''), 'email' => (string)($currentUser['email'] ?? ''), 'papel' => (string)($currentUser['role'] ?? '')],
                    'modulos_excluidos' => $deleted,
                    'avisos' => $warnings,
                    'restauracao' => 'Reimporte cada .zip em Módulos → Importar / Atualizar.',
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }
            $deletedLabel = implode(', ', array_map(static fn(array $d): string => $d['slug'] . ' v' . $d['version'], $deleted));
            recordAudit($db, empty($warnings) ? 'SUCCESS' : 'WARN', 'modulo', 'module.catalog_cleanup',
                'Limpeza do catálogo: ' . count($deleted) . ' módulo(s) não associado(s) a módulo base excluído(s)'
                . ($deletedLabel !== '' ? ' [' . $deletedLabel . ']' : '')
                . ' por ' . (string)($currentUser['name'] ?? '') . ' (' . (string)($currentUser['email'] ?? '') . ') em ' . date('d/m/Y H:i:s')
                . '. Backup em ' . $batchRel . '/.'
                . (!empty($warnings) ? ' Avisos: ' . implode('; ', $warnings) : ''),
                $currentUser,
                ['deleted' => $deleted, 'warnings' => $warnings, 'backup_dir' => $batchRel,
                 'protected_count' => count($catalog['protected']), 'associated_count' => $catalog['associatedCount'],
                 'deleted_at' => date('c')]);
            if (empty($deleted)) {
                redirectWithFlash('index.php?page=modules', 'error', 'Nenhum módulo foi excluído. Avisos: ' . implode('; ', $warnings));
            }
            redirectWithFlash('index.php?page=modules', empty($warnings) ? 'success' : 'warning',
                count($deleted) . ' módulo(s) não associado(s) excluído(s) do catálogo: ' . $deletedLabel
                . '. Backup restaurável em ' . $batchRel . '/ (reimporte o .zip para voltar).'
                . (!empty($warnings) ? ' Avisos: ' . implode('; ', $warnings) : ''));
        } catch (Throwable $e) {
            redirectWithFlash('index.php?page=modules', 'error', 'Erro tratado na limpeza do catálogo: ' . $e->getMessage());
        }
    }

    if ($action === 'save_subscription') {
        if (!$isAdmin) redirectWithFlash('index.php?page=finance', 'error', 'Apenas Administradores.');
        $instId = (int)($_POST['installation_id'] ?? 0);
        $client = trim((string)($_POST['client_name'] ?? ''));
        $plan = (string)($_POST['plan_name'] ?? 'Profissional');
        $priceCents = (int)round(((float)str_replace(',', '.', (string)($_POST['price_reais'] ?? '149'))) * 100);
        $dueDay = max(1, min(28, (int)($_POST['due_day'] ?? 10)));
        $stmt = $db->prepare(
            "INSERT INTO ext_subscriptions (installation_id, client_name, plan_name, monthly_price_cents, due_day, status)
             VALUES (?, ?, ?, ?, ?, 'em_dia')
             ON DUPLICATE KEY UPDATE client_name=VALUES(client_name), plan_name=VALUES(plan_name), monthly_price_cents=VALUES(monthly_price_cents), due_day=VALUES(due_day)"
        );
        $stmt->bind_param('issii', $instId, $client, $plan, $priceCents, $dueDay);
        $stmt->execute();
        $stmt->close();
        recordAudit($db, 'SUCCESS', 'financeiro', 'subscription.save', 'Plano salvo para ' . $client, $currentUser);
        redirectWithFlash('index.php?page=finance', 'success', 'Plano financeiro salvo.');
    }

    if ($action === 'create_invoice') {
        if (!$isAdmin) redirectWithFlash('index.php?page=finance', 'error', 'Apenas Administradores.');
        $subId = (int)($_POST['subscription_id'] ?? 0);
        $ss = $db->prepare('SELECT * FROM ext_subscriptions WHERE id = ? LIMIT 1');
        $ss->bind_param('i', $subId);
        $ss->execute();
        $sub = $ss->get_result()->fetch_assoc();
        $ss->close();
        if ($sub) {
            $ref = date('Y-m');
            $due = date('Y-m-') . str_pad((string)$sub['due_day'], 2, '0', STR_PAD_LEFT);
            $amt = (int)$sub['monthly_price_cents'];
            $instId = (int)$sub['installation_id'];
            $si = $db->prepare("INSERT INTO ext_invoices (subscription_id, installation_id, reference_month, amount_cents, due_date, status, payment_method) VALUES (?, ?, ?, ?, ?, 'aberto', 'PIX')");
            $si->bind_param('iisis', $subId, $instId, $ref, $amt, $due);
            $si->execute();
            $si->close();
            recordAudit($db, 'INFO', 'financeiro', 'invoice.create', 'Fatura ' . $ref . ' gerada para ' . $sub['client_name'], $currentUser);
        }
        redirectWithFlash('index.php?page=finance', 'success', 'Fatura emitida.');
    }

    if ($action === 'pay_invoice') {
        if (!$isAdmin) redirectWithFlash('index.php?page=finance', 'error', 'Apenas Administradores.');
        $invId = (int)($_POST['invoice_id'] ?? 0);
        $si = $db->prepare("UPDATE ext_invoices SET status = 'pago', paid_at = NOW() WHERE id = ?");
        $si->bind_param('i', $invId);
        $si->execute();
        $si->close();
        recordAudit($db, 'SUCCESS', 'financeiro', 'invoice.paid', 'Baixa de pagamento confirmada na fatura #' . $invId, $currentUser);
        redirectWithFlash('index.php?page=finance', 'success', 'Pagamento confirmado.');
    }

    if ($action === 'toggle_sub_status') {
        if (!$isAdmin) redirectWithFlash('index.php?page=finance', 'error', 'Apenas Administradores.');
        $subId = (int)($_POST['subscription_id'] ?? 0);
        $nextStatus = (string)($_POST['next_status'] ?? 'em_dia');
        if (!in_array($nextStatus, ['em_dia', 'pendente', 'atrasado', 'suspenso'], true)) $nextStatus = 'em_dia';
        $st = $db->prepare('UPDATE ext_subscriptions SET status = ? WHERE id = ?');
        $st->bind_param('si', $nextStatus, $subId);
        $st->execute();
        $st->close();
        recordAudit($db, 'WARN', 'financeiro', 'subscription.status', 'Assinatura #' . $subId . ' alterada para ' . $nextStatus, $currentUser);
        redirectWithFlash('index.php?page=finance', 'success', 'Status financeiro atualizado para ' . $nextStatus);
    }

    // ---- Frente C: faturamento de módulos + créditos ----
    if (str_starts_with($action, 'billing_') || str_starts_with($action, 'credit_')) {
        if (!$isAdmin) redirectWithFlash('index.php?page=finance', 'error', 'Apenas Administradores.');
        if (!financialControlEnabled($db)) {
            redirectWithFlash('index.php?page=finance', 'warning', 'Controle financeiro desativado em Administração; nada foi cobrado ou alterado.');
        }
        try {
            if ($action === 'billing_save_price') {
                $cents = billingParseMoneyToCents((string)($_POST['price_reais'] ?? ''));
                if ($cents === null) redirectWithFlash('index.php?page=finance#billing-prices', 'error', 'Valor de preço inválido.');
                $res = billingSavePrice($db, trim((string)($_POST['module_slug'] ?? '')),
                    (int)($_POST['installation_id'] ?? 0), $cents,
                    (string)($_POST['period_type'] ?? 'mensal'), !empty($_POST['active']),
                    trim((string)($_POST['notes'] ?? '')), $currentUser);
                redirectWithFlash('index.php?page=finance#billing-prices', !empty($res['ok']) ? 'success' : 'error',
                    !empty($res['ok']) ? 'Preço salvo.' : (string)($res['error'] ?? 'Falha ao salvar preço.'));
            }
            if ($action === 'billing_delete_price') {
                $res = billingDeletePrice($db, (int)($_POST['price_id'] ?? 0), $currentUser);
                redirectWithFlash('index.php?page=finance#billing-prices', !empty($res['ok']) ? 'success' : 'error',
                    !empty($res['ok']) ? 'Preço removido.' : (string)($res['error'] ?? 'Falha ao remover preço.'));
            }
            if ($action === 'billing_generate_invoice') {
                $res = billingGenerateInvoice($db, (int)($_POST['installation_id'] ?? 0),
                    trim((string)($_POST['reference_period'] ?? date('Y-m'))),
                    trim((string)($_POST['due_date'] ?? '')), $currentUser);
                redirectWithFlash('index.php?page=finance#billing-invoices',
                    !empty($res['ok']) ? (!empty($res['skipped']) ? 'warning' : 'success') : 'error',
                    (string)($res['message'] ?? $res['error'] ?? ''));
            }
            if ($action === 'billing_generate_period') {
                $res = billingGenerateForPeriod($db,
                    trim((string)($_POST['reference_period'] ?? date('Y-m'))), $currentUser);
                redirectWithFlash('index.php?page=finance#billing-invoices',
                    !empty($res['ok']) ? 'success' : 'error',
                    !empty($res['ok'])
                        ? 'Faturas do período: ' . (int)$res['created'] . ' gerada(s) (' . formatBRL((int)$res['totalCents']) . '), '
                            . (int)$res['skipped'] . ' ignorada(s) (já existia ou sem itens). ' . implode(' ', array_slice((array)$res['messages'], 0, 4))
                        : (string)($res['error'] ?? 'Falha ao gerar faturas.'));
            }
            if ($action === 'billing_register_payment') {
                $rawAmount = trim((string)($_POST['amount_reais'] ?? ''));
                $cents = $rawAmount === '' ? 0 : billingParseMoneyToCents($rawAmount);
                if ($cents === null) redirectWithFlash('index.php?page=finance#billing-invoices', 'error', 'Valor de pagamento inválido.');
                $res = billingRegisterPayment($db, (int)($_POST['invoice_id'] ?? 0), (int)$cents,
                    trim((string)($_POST['paid_at'] ?? date('Y-m-d'))),
                    trim((string)($_POST['method'] ?? 'manual')),
                    trim((string)($_POST['notes'] ?? '')), $currentUser);
                redirectWithFlash('index.php?page=finance#billing-invoices', !empty($res['ok']) ? 'success' : 'error',
                    (string)($res['message'] ?? $res['error'] ?? ''));
            }
            if ($action === 'billing_cancel_invoice') {
                $res = billingCancelInvoice($db, (int)($_POST['invoice_id'] ?? 0),
                    trim((string)($_POST['cancel_reason'] ?? '')), $currentUser);
                redirectWithFlash('index.php?page=finance#billing-invoices', !empty($res['ok']) ? 'success' : 'error',
                    (string)($res['message'] ?? $res['error'] ?? ''));
            }
            if ($action === 'credit_add') {
                $cents = billingParseMoneyToCents((string)($_POST['amount_reais'] ?? ''));
                if ($cents === null || $cents <= 0) redirectWithFlash('index.php?page=finance#credits', 'error', 'Valor de créditos inválido.');
                $res = creditAdd($db, (int)($_POST['installation_id'] ?? 0), (int)$cents,
                    trim((string)($_POST['reason'] ?? '')), $currentUser, 'manual');
                redirectWithFlash('index.php?page=finance#credits', !empty($res['ok']) ? 'success' : 'error',
                    (string)($res['message'] ?? $res['error'] ?? ''));
            }
            if ($action === 'credit_adjust') {
                $raw = trim((string)($_POST['amount_reais'] ?? ''));
                $negative = str_starts_with($raw, '-');
                $cents = billingParseMoneyToCents(ltrim($raw, '-+'));
                if ($cents === null || $cents === 0) redirectWithFlash('index.php?page=finance#credits', 'error', 'Valor de ajuste inválido (use - para reduzir).');
                $res = creditAdjust($db, (int)($_POST['installation_id'] ?? 0),
                    $negative ? -(int)$cents : (int)$cents,
                    trim((string)($_POST['reason'] ?? '')), $currentUser);
                redirectWithFlash('index.php?page=finance#credits', !empty($res['ok']) ? 'success' : 'error',
                    (string)($res['message'] ?? $res['error'] ?? ''));
            }
            if ($action === 'credit_reverse') {
                $res = creditReverse($db, (int)($_POST['ledger_id'] ?? 0),
                    trim((string)($_POST['reason'] ?? '')), $currentUser);
                redirectWithFlash('index.php?page=finance#credits', !empty($res['ok']) ? 'success' : 'error',
                    (string)($res['message'] ?? $res['error'] ?? ''));
            }
            if ($action === 'credit_process_day') {
                $res = creditProcessDay($db, trim((string)($_POST['process_date'] ?? date('Y-m-d'))), $currentUser);
                redirectWithFlash('index.php?page=finance#credits', !empty($res['ok']) ? 'success' : 'error',
                    !empty($res['ok'])
                        ? 'Dia ' . $res['date'] . ' processado: ' . (int)$res['debited'] . ' débito(s) de uso ('
                            . formatBRL((int)$res['totalCents']) . '), ' . (int)$res['skipped'] . ' já lançado(s) (idempotência).'
                        : (string)($res['error'] ?? 'Falha ao processar o dia.'));
            }
            if ($action === 'credit_settings') {
                $limit = billingParseMoneyToCents((string)($_POST['low_balance_reais'] ?? '10'));
                if ($limit !== null) setSetting($db, 'credit_low_balance_cents', (string)$limit);
                setSetting($db, 'credit_daily_auto_process', !empty($_POST['daily_auto_process']) ? '1' : '0');
                recordAudit($db, 'INFO', 'financeiro', 'credit.settings',
                    'Configurações de créditos atualizadas (saldo baixo: ' . formatBRL((int)$limit) . ').', $currentUser);
                redirectWithFlash('index.php?page=finance#credits', 'success', 'Configurações de créditos salvas.');
            }
        } catch (Throwable $e) {
            redirectWithFlash('index.php?page=finance', 'error', 'Erro tratado no faturamento/créditos: ' . $e->getMessage());
        }
    }

    // ---- Frente C: chaves da API de conexão ----
    if ($action === 'connection_key_create' || $action === 'connection_key_revoke') {
        if (!$isAdmin) redirectWithFlash('index.php?page=admin', 'error', 'Apenas Administradores.');
        try {
            if ($action === 'connection_key_create') {
                $res = connectionKeyCreate($db, trim((string)($_POST['label'] ?? '')),
                    array_map('strval', (array)($_POST['scopes'] ?? [])),
                    (int)($_POST['expires_days'] ?? 0), $currentUser);
                if (empty($res['ok'])) {
                    redirectWithFlash('index.php?page=admin#connection-api', 'error', (string)($res['error'] ?? 'Falha ao criar chave.'), 'panel_admin');
                }
                // Mostrada uma única vez (sessão, some após exibir).
                $_SESSION['connection_key_once'] = (string)$res['key'];
                redirectWithFlash('index.php?page=admin#connection-api', 'success',
                    'Chave criada. Copie agora: ela não será mostrada de novo.', 'panel_admin');
            }
            $res = connectionKeyRevoke($db, (int)($_POST['key_id'] ?? 0), $currentUser);
            redirectWithFlash('index.php?page=admin#connection-api', !empty($res['ok']) ? 'success' : 'error',
                !empty($res['ok']) ? 'Chave revogada.' : (string)($res['error'] ?? 'Falha ao revogar.'), 'panel_admin');
        } catch (Throwable $e) {
            redirectWithFlash('index.php?page=admin#connection-api', 'error', 'Erro tratado: ' . $e->getMessage(), 'panel_admin');
        }
    }

    // ---- Frente C: expansões do Painel ----
    if ($action === 'painel_expansion_uninstall' || $action === 'painel_expansion_config') {
        if (!$isAdmin) redirectWithFlash('index.php?page=modules', 'error', 'Apenas Administradores.');
        try {
            $moduleId = (int)($_POST['module_id'] ?? 0);
            $sm = $db->prepare('SELECT * FROM ext_modules WHERE id = ? LIMIT 1');
            $sm->bind_param('i', $moduleId); $sm->execute();
            $mod = $sm->get_result()->fetch_assoc(); $sm->close();
            if (!$mod || !moduleTargetIsPainel($mod)) {
                redirectWithFlash('index.php?page=modules', 'error', 'Expansão do Painel não encontrada.');
            }
            if ($action === 'painel_expansion_uninstall') {
                $res = painelExpansionUninstall($db, $mod, !empty($_POST['remove_catalog']), $currentUser);
                redirectWithFlash('index.php?page=modules', 'success',
                    'Expansão "' . moduleDisplayName($mod) . '" desinstalada (backup em storage/modules/'
                    . implode(', ', (array)$res['backup']) . '). Nenhuma base foi tocada.');
            }
            $posted = is_array($_POST['cfg'] ?? null) ? $_POST['cfg'] : [];
            // Checkbox desmarcado não vem no POST: completa booleanos com 0.
            $manifestCfg = json_decode((string)($mod['manifest_json'] ?? '{}'), true) ?: [];
            foreach (moduleConfigSchemaNormalize($manifestCfg) as $field) {
                if (($field['type'] ?? '') === 'boolean' && !array_key_exists((string)$field['key'], $posted)) {
                    $posted[(string)$field['key']] = '0';
                }
            }
            painelExpansionConfigSave($db, $mod, $posted, $currentUser);
            redirectWithFlash('index.php?page=painel_expansion&slug=' . urlencode((string)$mod['slug']),
                'success', 'Configurações da expansão salvas.');
        } catch (Throwable $e) {
            redirectWithFlash('index.php?page=modules', 'error', 'Erro tratado na expansão: ' . $e->getMessage());
        }
    }

    if ($action === 'ddns_save' || $action === 'ddns_delete' || $action === 'ddns_test' || $action === 'ddns_dominio_save' || $action === 'ddns_baixar' || $action === 'ddns_config_save') {
        if (!$isAdmin) redirectWithFlash('index.php?page=ddns', 'error', 'Apenas Administradores.');
        if ($action === 'ddns_dominio_save') {
            [$ddnsDomOk, $ddnsDomMsg, $ddnsDom] = ddnsSalvarDominioPublico($db, (string)($_POST['ddns_dominio_publico'] ?? ''));
            if ($ddnsDomOk) {
                recordAudit($db, 'SUCCESS', 'ddns', 'ddns.dominio_publico', 'Domínio público do DDNS: ' . ($ddnsDom !== '' ? $ddnsDom : '(removido)'), $currentUser);
            }
            redirectWithFlash('index.php?page=ddns', $ddnsDomOk ? 'success' : 'error', $ddnsDomMsg);
        }
        if ($action === 'ddns_config_save') {
            [$ddnsCfgOk, $ddnsCfgMsg] = ddnsSalvarConfig($db,
                (int)($_POST['ddns_ttl_padrao'] ?? 60),
                (int)($_POST['ddns_alerta_horas'] ?? 24),
                (int)($_POST['ddns_porta_padrao'] ?? 0),
                (string)($_POST['ddns_caminho_padrao'] ?? ''),
                (string)($_POST['ddns_esquema_padrao'] ?? 'http'));
            if ($ddnsCfgOk) {
                recordAudit($db, 'SUCCESS', 'ddns', 'ddns.config', 'Configurações do DDNS salvas (TTL/alerta/destino padrão).', $currentUser);
            }
            redirectWithFlash('index.php?page=ddns', $ddnsCfgOk ? 'success' : 'error', $ddnsCfgMsg);
        }
        if ($action === 'ddns_baixar') {
            $ddnsBaseBaixar = getSetting($db, 'public_base_url', '');
            if ($ddnsBaseBaixar === '') {
                $ddnsBaseBaixar = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://')
                    . ($_SERVER['HTTP_HOST'] ?? '') . rtrim(dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/');
            }
            [$ddnsArqOk, $ddnsArqMsg, $ddnsArqConteudo, $ddnsArqDominio] = ddnsGerarArquivo(
                $db, (int)($_POST['ddns_id'] ?? 0), $ddnsBaseBaixar, ddnsDominioPublico($db));
            if (!$ddnsArqOk || $ddnsArqConteudo === null) {
                redirectWithFlash('index.php?page=ddns', 'error', $ddnsArqMsg);
            }
            recordAudit($db, 'INFO', 'ddns', 'ddns.baixar_arquivo', 'Arquivo do subdomínio gerado: ' . $ddnsArqDominio, $currentUser);
            header('Content-Type: application/x-httpd-php; charset=utf-8');
            header('Content-Disposition: attachment; filename="index.php"');
            header('Content-Length: ' . strlen($ddnsArqConteudo));
            header('Cache-Control: no-store');
            echo $ddnsArqConteudo;
            exit;
        }
        if ($action === 'ddns_delete') {
            ddnsExcluir($db, (int)($_POST['ddns_id'] ?? 0));
            recordAudit($db, 'WARN', 'ddns', 'ddns.delete', 'Lugar DDNS excluído.', $currentUser);
            redirectWithFlash('index.php?page=ddns', 'success', 'Lugar excluído.');
        }
        if ($action === 'ddns_test') {
            $hostId = (int)($_POST['ddns_id'] ?? 0);
            $host = null;
            foreach (ddnsHosts($db) as $cand) { if ((int)$cand['id'] === $hostId) { $host = $cand; break; } }
            if (!$host) redirectWithFlash('index.php?page=ddns', 'error', 'Lugar não encontrado.');
            $ipTeste = trim((string)($_POST['ip_teste'] ?? '')) ?: (string)($_SERVER['REMOTE_ADDR'] ?? '');
            if (!filter_var($ipTeste, FILTER_VALIDATE_IP)) {
                redirectWithFlash('index.php?page=ddns', 'error', 'IP de teste inválido.');
            }
            // Teste grava como atualização real, sem precisar da chave.
            $st = $db->prepare('UPDATE ext_ddns_hosts SET ip_atual = ?, ultima_atualizacao = CURRENT_TIMESTAMP, ultimo_status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
            $resTeste = 'teste';
            $st->bind_param('ssi', $ipTeste, $resTeste, $hostId);
            $st->execute();
            $st->close();
            $st = $db->prepare('INSERT INTO ext_ddns_historico (host_id, ip, resultado) VALUES (?, ?, ?)');
            $st->bind_param('iss', $hostId, $ipTeste, $resTeste);
            $st->execute();
            $st->close();
            recordAudit($db, 'INFO', 'ddns', 'ddns.test', 'Teste DDNS em ' . $host['dominio'] . ' com IP ' . $ipTeste, $currentUser);
            redirectWithFlash('index.php?page=ddns', 'success', 'Teste feito: ' . $host['dominio'] . ' agora aponta para ' . $ipTeste . '.');
        }
        [$ddnsOk, $ddnsMsg, $ddnsChave] = ddnsSalvar($db, (int)($_POST['ddns_id'] ?? 0),
            (string)($_POST['nome'] ?? ''), (string)($_POST['dominio'] ?? ''),
            (int)($_POST['ttl'] ?? 60), !empty($_POST['ativo']), !empty($_POST['trocar_chave']),
            (int)($_POST['porta'] ?? 0), (string)($_POST['caminho'] ?? ''), (string)($_POST['esquema'] ?? 'http'));
        if ($ddnsOk) {
            recordAudit($db, 'SUCCESS', 'ddns', 'ddns.save', 'Lugar DDNS salvo: ' . strtolower(trim((string)($_POST['dominio'] ?? ''))), $currentUser);
            if ($ddnsChave) $_SESSION['ddns_chave_nova'] = $ddnsChave;
        }
        redirectWithFlash('index.php?page=ddns', $ddnsOk ? 'success' : 'error', $ddnsMsg);
    }

    if ($action === 'check_github_update') {
        if (!$isAdmin) redirectWithFlash('index.php?page=system#card-github', 'error', 'Apenas Administradores.', 'github');
        $repoUrl = trim((string)($_POST['github_repo'] ?? $githubRepo));
        $branch = trim((string)($_POST['github_branch'] ?? $githubBranch));
        $parsed = parseGitHubOwnerRepo($repoUrl);
        if (!$parsed) redirectWithFlash('index.php?page=system#card-github', 'error', 'URL do repositório GitHub inválida.', 'github');
        setSetting($db, 'github_update_repo', 'https://github.com/' . $parsed['owner'] . '/' . $parsed['repo']);
        setSetting($db, 'github_update_branch', $branch ?: 'main');
        $githubRepo = 'https://github.com/' . $parsed['owner'] . '/' . $parsed['repo'];
        $githubBranch = $branch ?: 'main';

        $rel = httpJsonRequest('https://api.github.com/repos/' . $parsed['owner'] . '/' . $parsed['repo'] . '/releases/latest', '', 10);
        if ($rel['ok'] && is_array($rel['data'])) {
            $githubCheckResult = [
                'ok' => true,
                'remote_version' => ltrim((string)($rel['data']['tag_name'] ?? PAINEL_MASTER_VERSION), 'v'),
                'notes' => (string)($rel['data']['body'] ?? 'Nova release encontrada no GitHub.'),
                'zipball_url' => (string)($rel['data']['zipball_url'] ?? ''),
            ];
        } else {
            $githubCheckResult = [
                'ok' => false,
                'remote_version' => PAINEL_MASTER_VERSION,
                'notes' => 'Nenhuma release publicada encontrada (HTTP ' . $rel['status'] . '). Publique uma tag/release v1.x no GitHub.',
                'zipball_url' => '',
            ];
        }
        setSetting($db, 'github_remote_version', (string)$githubCheckResult['remote_version']);
        setSetting($db, 'github_checked_at', date('c'));
        recordAudit($db, 'INFO', 'sistema', 'github.check', 'Verificação de atualização GitHub em ' . $githubRepo, $currentUser);
    }

    if ($action === 'apply_github_update') {
        if (!$isAdmin) redirectWithFlash('index.php?page=system#card-github', 'error', 'Apenas Administradores.', 'github');
        $repoUrl = trim((string)($_POST['github_repo'] ?? $githubRepo));
        $parsedGh = parseGitHubOwnerRepo($repoUrl);
        if (!$parsedGh) redirectWithFlash('index.php?page=system#card-github', 'error', 'URL do repositório GitHub inválida.', 'github');
        setSetting($db, 'github_update_repo', 'https://github.com/' . $parsedGh['owner'] . '/' . $parsedGh['repo']);
        ignore_user_abort(true);
        $resGh = githubUpdateApply($db, $cfg, 'https://github.com/' . $parsedGh['owner'] . '/' . $parsedGh['repo'], $currentUser);
        redirectWithFlash('index.php?page=modules', $resGh['ok'] ? 'success' : 'error', $resGh['resumo']);
    }

    // ---- Essenciais do Core: backups ----
    if ($action === 'backup_criar') {
        if (!$isAdmin) redirectWithFlash('index.php?page=backups', 'error', 'Apenas Administradores.');
        $pmLabel = trim((string)($_POST['label'] ?? '')) ?: 'Backup manual ' . date('d/m/Y H:i');
        try {
            $pmBkp = painelBackupCriar($db, $cfg, mb_substr($pmLabel, 0, 180), $currentUser, 'manual');
            $pmApagados = painelBackupAplicarRetencao($db, $currentUser);
            redirectWithFlash('index.php?page=backups', 'success',
                'Backup criado: ' . $pmBkp['total_registros'] . ' registros (' . formatBytesHuman((float)$pmBkp['size_bytes']) . ').'
                . ($pmApagados ? ' Retenção apagou ' . count($pmApagados) . ' antigo(s).' : ''));
        } catch (Throwable $e) {
            redirectWithFlash('index.php?page=backups', 'error', 'Falha ao criar backup: ' . $e->getMessage());
        }
    }
    if ($action === 'backup_conferir') {
        if (!$isAdmin) redirectWithFlash('index.php?page=backups', 'error', 'Apenas Administradores.');
        $pmUid = (string)($_POST['backup_uid'] ?? '');
        $pmCheck = painelBackupConferir($db, $cfg, $pmUid);
        $_SESSION['pm_backup_check'] = [$pmUid => $pmCheck];
        recordAudit($db, $pmCheck['ok'] ? 'INFO' : 'WARN', 'backup', 'backup.check',
            'Conferência do backup "' . ($pmCheck['label'] ?? $pmUid) . '": ' . ($pmCheck['ok'] ? 'íntegro' : $pmCheck['erro'])
            . ($pmCheck['restauravel'] ? ', restaurável.' : ', sem banco do Painel (não restaura).'), $currentUser);
        redirectWithFlash('index.php?page=backups', $pmCheck['ok'] ? 'success' : 'error',
            $pmCheck['ok']
                ? 'Backup íntegro' . ($pmCheck['restauravel'] ? ' e restaurável (' . $pmCheck['total_registros'] . ' registros).' : ', mas é snapshot antigo: não restaura por aqui.')
                : 'Backup com problema: ' . $pmCheck['erro']);
    }
    if ($action === 'backup_excluir') {
        if (!$isAdmin) redirectWithFlash('index.php?page=backups', 'error', 'Apenas Administradores.');
        $pmRes = painelBackupExcluir($db, (string)($_POST['backup_uid'] ?? ''), $currentUser);
        redirectWithFlash('index.php?page=backups', $pmRes['ok'] ? 'success' : 'error',
            $pmRes['ok'] ? 'Backup "' . $pmRes['label'] . '" excluído.' : $pmRes['erro']);
    }
    if ($action === 'backup_restaurar') {
        if (!$isSuperAdmin) redirectWithFlash('index.php?page=backups', 'error', 'Restaurar backup é só Super Admin.');
        if (trim((string)($_POST['confirm_word'] ?? '')) !== 'RESTAURAR') {
            redirectWithFlash('index.php?page=backups', 'error', 'Digite RESTAURAR p/ confirmar. Nada foi alterado.');
        }
        $pmSenha = (string)($_POST['password'] ?? '');
        $pmRow = coreDbOne($db, 'SELECT password_hash FROM ext_users WHERE id = ? LIMIT 1', 'i', [(int)$currentUser['id']]);
        if (!$pmRow || !password_verify($pmSenha, (string)$pmRow['password_hash'])) {
            redirectWithFlash('index.php?page=backups', 'error', 'Senha incorreta. Nada foi alterado.');
        }
        $pmRes = painelBackupRestaurar($db, $cfg, (string)($_POST['backup_uid'] ?? ''), $currentUser, null, !empty($_POST['forcar_kid']));
        if (!$pmRes['ok']) redirectWithFlash('index.php?page=backups', 'error', $pmRes['erro']);
        // Banco voltou no tempo: encerra a sessão e entra de novo.
        session_destroy();
        session_start();
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        redirectWithFlash('index.php', 'success',
            'Backup restaurado (' . $pmRes['total_registros'] . ' registros). Entre com a senha da época do backup. '
            . 'P/ desfazer, restaure o pré-restauração ' . $pmRes['pre_restore_uid'] . ' em Backups.');
    }
    if ($action === 'backup_retencao_salvar') {
        if (!$isAdmin) redirectWithFlash('index.php?page=backups', 'error', 'Apenas Administradores.');
        setSetting($db, 'backup_retention_count', (string)max(1, min(200, (int)($_POST['manter'] ?? 20))));
        setSetting($db, 'backup_retention_days', (string)max(0, min(3650, (int)($_POST['dias'] ?? 0))));
        setSetting($db, 'backup_alerta_dias', (string)max(1, min(90, (int)($_POST['alerta_dias'] ?? 7))));
        recordAudit($db, 'INFO', 'backup', 'backup.retention_config', 'Retenção de backups atualizada.', $currentUser);
        redirectWithFlash('index.php?page=backups', 'success', 'Retenção salva.');
    }
    if ($action === 'backup_retencao_aplicar') {
        if (!$isAdmin) redirectWithFlash('index.php?page=backups', 'error', 'Apenas Administradores.');
        $pmApagados = painelBackupAplicarRetencao($db, $currentUser);
        redirectWithFlash('index.php?page=backups', 'success',
            $pmApagados ? 'Retenção aplicada: ' . count($pmApagados) . ' backup(s) antigo(s) apagado(s).'
                        : 'Nada p/ apagar: backups dentro da retenção.');
    }
    if ($action === 'backup_importar') {
        if (!$isSuperAdmin) redirectWithFlash('index.php?page=backups', 'error', 'Importar backup é só Super Admin.');
        $pmFile = $_FILES['backup_zip'] ?? null;
        if (!is_array($pmFile) || (int)($pmFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($pmFile['tmp_name'])) {
            redirectWithFlash('index.php?page=backups', 'error', 'Selecione o .zip do backup p/ importar.');
        }
        $pmRes = painelBackupImportar($db, $cfg, (string)$pmFile['tmp_name'], $currentUser);
        redirectWithFlash('index.php?page=backups', $pmRes['ok'] ? 'success' : 'error',
            $pmRes['ok'] ? 'Backup "' . $pmRes['label'] . '" importado' . ($pmRes['restauravel'] ? ' e restaurável.' : ' (snapshot antigo, não restaura).')
                         : 'Importação recusada: ' . $pmRes['erro']);
    }

    // ---- Essenciais do Core: minha conta (2FA e sessões) ----
    if ($action === 'totp_setup_start' || $action === 'totp_setup_confirm' || $action === 'totp_desativar' || $action === 'totp_codigos_regenerar') {
        $pmSenha = (string)($_POST['password'] ?? '');
        $pmRow = coreDbOne($db, 'SELECT password_hash FROM ext_users WHERE id = ? LIMIT 1', 'i', [(int)$currentUser['id']]);
        if (!$pmRow || !password_verify($pmSenha, (string)$pmRow['password_hash'])) {
            redirectWithFlash('index.php?page=conta#card-2fa', 'error', 'Senha incorreta.', 'conta');
        }
        if ($action === 'totp_setup_start') {
            $_SESSION['pm_totp_setup'] = totpSegredoNovo();
            redirectWithFlash('index.php?page=conta#card-2fa', 'info', 'Cadastre a chave no app autenticador e confirme com o código de 6 dígitos.', 'conta');
        }
        if ($action === 'totp_setup_confirm') {
            $pmSegredo = (string)($_SESSION['pm_totp_setup'] ?? '');
            if ($pmSegredo === '' || totpConferir($pmSegredo, (string)($_POST['code'] ?? '')) === 0) {
                redirectWithFlash('index.php?page=conta#card-2fa', 'error', 'Código não confere. Confira o app (relógio do aparelho) e tente de novo.', 'conta');
            }
            $_SESSION['pm_recovery_codes'] = totpAtivar($db, $cfg, (int)$currentUser['id'], $pmSegredo);
            unset($_SESSION['pm_totp_setup']);
            recordAudit($db, 'SUCCESS', 'seguranca', 'auth.2fa_enabled', '2FA ativado por ' . $currentUser['email'], $currentUser);
            redirectWithFlash('index.php?page=conta#card-2fa', 'success', '2FA ativado. Guarde os códigos de recuperação abaixo, fora do aparelho.', 'conta');
        }
        if ($action === 'totp_desativar') {
            if (!totpLoginConferir($db, $cfg, (int)$currentUser['id'], (string)($_POST['code'] ?? ''))) {
                redirectWithFlash('index.php?page=conta#card-2fa', 'error', 'Código 2FA inválido p/ desativar.', 'conta');
            }
            totpDesativar($db, (int)$currentUser['id']);
            recordAudit($db, 'WARN', 'seguranca', 'auth.2fa_disabled', '2FA desativado por ' . $currentUser['email'], $currentUser);
            redirectWithFlash('index.php?page=conta#card-2fa', 'success', '2FA desativado.', 'conta');
        }
        // totp_codigos_regenerar
        if (!totpAtivo($db, (int)$currentUser['id'])
            || !totpLoginConferir($db, $cfg, (int)$currentUser['id'], (string)($_POST['code'] ?? ''))) {
            redirectWithFlash('index.php?page=conta#card-2fa', 'error', 'Código 2FA inválido p/ gerar códigos novos.', 'conta');
        }
        $_SESSION['pm_recovery_codes'] = totpRecuperacaoGerar($db, (int)$currentUser['id']);
        recordAudit($db, 'INFO', 'seguranca', 'auth.2fa_recovery_regenerated', 'Códigos de recuperação 2FA regenerados por ' . $currentUser['email'], $currentUser);
        redirectWithFlash('index.php?page=conta#card-2fa', 'success', 'Códigos novos gerados; os antigos não valem mais. Guarde os de baixo.', 'conta');
    }
    if ($action === 'sessao_revogar') {
        $pmOk = painelSessaoRevogar($db, (int)($_POST['sessao_id'] ?? 0), (int)$currentUser['id']);
        if ($pmOk) recordAudit($db, 'INFO', 'seguranca', 'auth.session_revoked', 'Sessão encerrada por ' . $currentUser['email'], $currentUser);
        redirectWithFlash('index.php?page=conta#card-sessoes', $pmOk ? 'success' : 'error',
            $pmOk ? 'Sessão encerrada.' : 'Sessão não encontrada.', 'conta');
    }
    if ($action === 'sessoes_revogar_outras') {
        $pmN = painelSessoesRevogarOutras($db, (int)$currentUser['id'], session_id());
        recordAudit($db, 'INFO', 'seguranca', 'auth.sessions_revoked_others',
            $pmN . ' outra(s) sessão(ões) encerrada(s) por ' . $currentUser['email'], $currentUser);
        redirectWithFlash('index.php?page=conta#card-sessoes', 'success',
            $pmN ? $pmN . ' outra(s) sessão(ões) encerrada(s).' : 'Nenhuma outra sessão ativa.', 'conta');
    }

    // ---- Essenciais do Core: Super Admin ajuda usuário ----
    if ($action === 'user_reset_link' || $action === 'user_totp_desativar' || $action === 'user_sessoes_revogar') {
        if (!$isSuperAdmin) redirectWithFlash('index.php?page=users', 'error', 'Apenas Super Admin.');
        $pmTargetId = (int)($_POST['user_id'] ?? 0);
        $pmTarget = coreDbOne($db, 'SELECT id, name, email, role, active FROM ext_users WHERE id = ? LIMIT 1', 'i', [$pmTargetId]);
        if (!$pmTarget) redirectWithFlash('index.php?page=users', 'error', 'Usuário não encontrado.');
        if ($action === 'user_reset_link') {
            $pmToken = senhaResetCriar($db, $pmTargetId, authIp());
            $pmBase = trim(getSetting($db, 'public_base_url', '')) ?: painelPublicUrl();
            $_SESSION['pm_reset_link'] = ['email' => (string)$pmTarget['email'],
                'link' => rtrim($pmBase, '/') . '/index.php?redefinir=' . $pmToken];
            recordAudit($db, 'WARN', 'seguranca', 'auth.password_reset_link_admin',
                'Link de recuperação gerado pelo Super Admin para ' . $pmTarget['email'] . ' (vale 1 hora).', $currentUser);
            redirectWithFlash('index.php?page=users', 'success', 'Link gerado p/ ' . $pmTarget['email'] . ' (vale 1 hora, uso único). Entregue só p/ a pessoa.');
        }
        if ($action === 'user_totp_desativar') {
            totpDesativar($db, $pmTargetId);
            painelSessoesRevogarTodas($db, $pmTargetId);
            recordAudit($db, 'WARN', 'seguranca', 'auth.2fa_disabled_admin',
                '2FA de ' . $pmTarget['email'] . ' desativado pelo Super Admin; sessões encerradas.', $currentUser);
            redirectWithFlash('index.php?page=users', 'success', '2FA de ' . $pmTarget['email'] . ' desativado e sessões encerradas. Peça p/ ativar de novo em Minha conta.');
        }
        $pmN = painelSessoesRevogarTodas($db, $pmTargetId);
        recordAudit($db, 'WARN', 'seguranca', 'auth.sessions_revoked_admin',
            $pmN . ' sessão(ões) de ' . $pmTarget['email'] . ' encerrada(s) pelo Super Admin.', $currentUser);
        redirectWithFlash('index.php?page=users', 'success', $pmN . ' sessão(ões) de ' . $pmTarget['email'] . ' encerrada(s).');
    }

    if ($action === 'create_user') {
        if (!$isSuperAdmin) redirectWithFlash('index.php?page=users', 'error', 'Apenas Super Admin.');
        $uName = trim((string)($_POST['name'] ?? ''));
        $uEmail = strtolower(trim((string)($_POST['email'] ?? '')));
        $uPass = (string)($_POST['password'] ?? '');
        $uRole = (string)($_POST['role'] ?? 'auditor');
        if ($uName && $uEmail && strlen($uPass) >= 6 && in_array($uRole, ['super_admin', 'admin', 'operator', 'auditor'], true)) {
            $hash = password_hash($uPass, PASSWORD_DEFAULT);
            $stmt = $db->prepare('INSERT INTO ext_users (name, email, password_hash, role, active) VALUES (?, ?, ?, ?, 1)');
            $stmt->bind_param('ssss', $uName, $uEmail, $hash, $uRole);
            $stmt->execute();
            $stmt->close();
            recordAudit($db, 'SUCCESS', 'seguranca', 'user.create', 'Usuário ' . $uEmail . ' criado como ' . $uRole, $currentUser);
            redirectWithFlash('index.php?page=users', 'success', 'Usuário criado.');
        }
    }

    if ($action === 'edit_user') {
        if (!$isSuperAdmin) redirectWithFlash('index.php?page=users', 'error', 'Apenas Super Admin pode editar usuários.');
        $targetId = (int)($_POST['user_id'] ?? 0);
        $uName = trim((string)($_POST['name'] ?? ''));
        $uEmail = strtolower(trim((string)($_POST['email'] ?? '')));
        $uRole = (string)($_POST['role'] ?? '');
        $uActive = ((string)($_POST['active'] ?? '1')) === '1' ? 1 : 0;
        $newPass = (string)($_POST['new_password'] ?? '');
        $confPass = (string)($_POST['confirm_password'] ?? '');

        $stTarget = $db->prepare('SELECT id, name, email, role, active FROM ext_users WHERE id = ? LIMIT 1');
        $stTarget->bind_param('i', $targetId);
        $stTarget->execute();
        $target = $stTarget->get_result()->fetch_assoc();
        $stTarget->close();
        if (!$target) redirectWithFlash('index.php?page=users', 'error', 'Usuário não encontrado. Atualize a lista e tente de novo.');
        if ($uName === '' || mb_strlen($uName) > 120) redirectWithFlash('index.php?page=users', 'error', 'Informe o nome do usuário (até 120 caracteres).');
        if (!filter_var($uEmail, FILTER_VALIDATE_EMAIL)) redirectWithFlash('index.php?page=users', 'error', 'E-mail inválido. Confira e tente de novo.');
        if (!in_array($uRole, ['super_admin', 'admin', 'operator', 'auditor'], true)) redirectWithFlash('index.php?page=users', 'error', 'Perfil inválido. Escolha um perfil da lista.');
        if ($newPass !== '' || $confPass !== '') {
            if (strlen($newPass) < 6) redirectWithFlash('index.php?page=users', 'error', 'A nova senha deve ter no mínimo 6 caracteres.');
            if ($newPass !== $confPass) redirectWithFlash('index.php?page=users', 'error', 'A nova senha não confere na confirmação.');
        }
        $stDup = $db->prepare('SELECT id FROM ext_users WHERE LOWER(email) = ? AND id <> ? LIMIT 1');
        $stDup->bind_param('si', $uEmail, $targetId);
        $stDup->execute();
        $dup = $stDup->get_result()->fetch_assoc();
        $stDup->close();
        if ($dup) redirectWithFlash('index.php?page=users', 'error', 'Este e-mail já é de outro usuário. Use um e-mail diferente.');

        $isSelf = $targetId === (int)$currentUser['id'];
        $wasActiveSuper = $target['role'] === 'super_admin' && (int)$target['active'] === 1;
        $staysActiveSuper = $uRole === 'super_admin' && $uActive === 1;
        if ($isSelf && $uActive !== 1) redirectWithFlash('index.php?page=users', 'error', 'Você não pode desativar a própria conta.');
        if ($isSelf && $uRole !== 'super_admin') redirectWithFlash('index.php?page=users', 'error', 'Você não pode rebaixar a própria conta e se trancar fora.');
        if ($wasActiveSuper && !$staysActiveSuper) {
            $rowCount = $db->query("SELECT COUNT(*) AS total FROM ext_users WHERE role = 'super_admin' AND active = 1")->fetch_assoc();
            if ((int)($rowCount['total'] ?? 0) <= 1) {
                redirectWithFlash('index.php?page=users', 'error', 'Este é o último Super Admin ativo. Promova outro usuário antes de rebaixar ou desativar este.');
            }
        }

        $changed = [];
        if ($uName !== (string)$target['name']) $changed[] = 'nome';
        if ($uEmail !== strtolower((string)$target['email'])) $changed[] = 'e-mail';
        if ($uRole !== (string)$target['role']) $changed[] = 'perfil (' . $target['role'] . ' → ' . $uRole . ')';
        if ($uActive !== (int)$target['active']) $changed[] = $uActive === 1 ? 'reativado' : 'desativado';
        if ($newPass !== '') $changed[] = 'senha redefinida';
        if (!$changed) redirectWithFlash('index.php?page=users', 'warning', 'Nenhuma alteração para salvar neste usuário.');

        if ($newPass !== '') {
            $hash = password_hash($newPass, PASSWORD_DEFAULT);
            $stmt = $db->prepare('UPDATE ext_users SET name = ?, email = ?, role = ?, active = ?, password_hash = ? WHERE id = ?');
            $stmt->bind_param('sssisi', $uName, $uEmail, $uRole, $uActive, $hash, $targetId);
        } else {
            $stmt = $db->prepare('UPDATE ext_users SET name = ?, email = ?, role = ?, active = ? WHERE id = ?');
            $stmt->bind_param('sssii', $uName, $uEmail, $uRole, $uActive, $targetId);
        }
        $stmt->execute();
        $stmt->close();
        if ($newPass !== '' || $uActive !== 1) painelSessoesRevogarTodas($db, $targetId);
        recordAudit($db, 'SUCCESS', 'seguranca', 'user.edit', 'Usuário #' . $targetId . ' (' . $uEmail . ') editado: ' . implode(', ', $changed), $currentUser, ['target_user_id' => $targetId, 'changed' => $changed]);
        redirectWithFlash('index.php?page=users', 'success', 'Usuário atualizado: ' . implode(', ', $changed) . '.');
    }

    if ($action === 'change_password') {
        $curPass = (string)($_POST['current_password'] ?? '');
        $newPass = (string)($_POST['new_password'] ?? '');
        $confPass = (string)($_POST['confirm_password'] ?? '');
        if ($newPass !== $confPass || strlen($newPass) < 6) {
            redirectWithFlash('index.php?page=conta#card-senha', 'error', 'A nova senha deve ter no mínimo 6 caracteres e conferir na confirmação.', 'password');
        }
        $uid = (int)$currentUser['id'];
        $st = $db->prepare('SELECT password_hash FROM ext_users WHERE id = ? LIMIT 1');
        $st->bind_param('i', $uid);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $st->close();
        if (!$row || !password_verify($curPass, (string)$row['password_hash'])) {
            redirectWithFlash('index.php?page=conta#card-senha', 'error', 'Senha atual incorreta.', 'password');
        }
        $newHash = password_hash($newPass, PASSWORD_DEFAULT);
        $up = $db->prepare('UPDATE ext_users SET password_hash = ? WHERE id = ?');
        $up->bind_param('si', $newHash, $uid);
        $up->execute();
        $up->close();
        $pmOutras = painelSessoesRevogarOutras($db, $uid, session_id());
        recordAudit($db, 'SUCCESS', 'seguranca', 'auth.password_changed', 'Senha alterada pelo usuário ' . $currentUser['email'], $currentUser);
        redirectWithFlash('index.php?page=conta#card-senha', 'success',
            'Senha atualizada.' . ($pmOutras ? ' ' . $pmOutras . ' outra(s) sessão(ões) encerrada(s).' : ''), 'password');
    }

    if ($action === 'update_db_config') {
        if (!$isSuperAdmin) redirectWithFlash('index.php?page=system#card-db', 'error', 'Apenas Super Admin pode alterar a conexão de banco.', 'db');
        $newDriver = (string)($_POST['db_driver'] ?? $cfg['db_driver'] ?? 'sqlite');
        $newCfg = $cfg;
        $newCfg['db_driver'] = in_array($newDriver, ['sqlite', 'mysqli'], true) ? $newDriver : 'sqlite';
        if ($newCfg['db_driver'] === 'mysqli') {
            $newCfg['db_host'] = trim((string)($_POST['db_host'] ?? $cfg['db_host'] ?? '127.0.0.1'));
            $newCfg['db_port'] = (int)($_POST['db_port'] ?? $cfg['db_port'] ?? 3306);
            $newCfg['db_name'] = trim((string)($_POST['db_name'] ?? $cfg['db_name'] ?? ''));
            $newCfg['db_user'] = trim((string)($_POST['db_user'] ?? $cfg['db_user'] ?? ''));
            $typedPass = (string)($_POST['db_pass'] ?? '');
            if ($typedPass !== '') {
                $newCfg['db_pass'] = $typedPass;
            }
        }
        try {
            $testConn = new LocalDbAdapter($newCfg);
            $schemaFile = $newCfg['db_driver'] === 'sqlite' ? '/sql/schema_sqlite.sql' : '/sql/schema.sql';
            $testConn->execSchema((string)file_get_contents(__DIR__ . $schemaFile));
            $export = "<?php\nreturn " . var_export($newCfg, true) . ";\n";
            if (@file_put_contents($configPath, $export, LOCK_EX) === false) {
                file_put_contents($configPath, $export);
            }
            @chmod($configPath, 0640);
            recordAudit($db, 'SUCCESS', 'sistema', 'db.config_updated', 'Configuração de banco atualizada para ' . strtoupper($newCfg['db_driver']), $currentUser);
            redirectWithFlash('index.php?page=system#card-db', 'success', 'Configuração do banco de dados atualizada com sucesso!', 'db');
        } catch (Throwable $e) {
            redirectWithFlash('index.php?page=system#card-db', 'error', 'Falha ao conectar com as novas credenciais: ' . $e->getMessage(), 'db');
        }
    }

    if ($action === 'import_db_from_mapos') {
        if (!$isSuperAdmin) redirectWithFlash('index.php?page=system#card-db', 'error', 'Apenas Super Admin.', 'db');
        $foundMapos = scanMaposInstallationsOnFtp($ftpBaseDir);
        $first = $foundMapos[0] ?? null;
        if (!$first || empty($first['db_name'])) {
            redirectWithFlash('index.php?page=system#card-db', 'error', 'Nenhum arquivo .env ou application/config/database.php com credenciais MapOS encontrado em ' . $ftpBaseDir, 'db');
        }
        $newCfg = $cfg;
        $newCfg['db_driver'] = 'mysqli';
        $newCfg['db_host'] = (string)$first['db_host'];
        $newCfg['db_port'] = (int)($first['db_port'] ?: 3306);
        $newCfg['db_name'] = (string)$first['db_name'];
        $newCfg['db_user'] = (string)$first['db_user'];
        $newCfg['db_pass'] = (string)$first['db_pass'];
        $newCfg['db_source'] = (string)$first['config_source'];
        try {
            $testConn = new LocalDbAdapter($newCfg);
            $testConn->execSchema((string)file_get_contents(__DIR__ . '/sql/schema.sql'));
            $cfgOut = "<?php\nreturn " . var_export($newCfg, true) . ";\n";
            if (@file_put_contents($configPath, $cfgOut, LOCK_EX) === false) {
                file_put_contents($configPath, $cfgOut);
            }
            @chmod($configPath, 0640);
            recordAudit($db, 'SUCCESS', 'sistema', 'db.imported_mapos_config', 'Banco conectado automaticamente via ' . $first['config_source'] . ' (' . $first['db_name'] . ').', $currentUser);
            redirectWithFlash('index.php?page=system#card-db', 'success', 'Banco conectado automaticamente via ' . $first['config_source'] . ' (' . $first['db_name'] . ')!', 'db');
        } catch (Throwable $e) {
            redirectWithFlash('index.php?page=system#card-db', 'error', 'Credenciais lidas de ' . $first['config_source'] . ', mas conexão falhou: ' . $e->getMessage(), 'db');
        }
    }

    if ($action === 'update_table_prefix') {
        if (!$isAdmin) redirectWithFlash('index.php?page=system#card-prefix', 'error', 'Apenas Administradores podem alterar o prefixo das tabelas.', 'prefix');
        $rawPref = (string)($_POST['mapos_table_prefix'] ?? 'app_');
        $cleanPref = sanitizeMaposTablePrefix($rawPref);
        setSetting($db, 'mapos_table_prefix', $cleanPref);
        $allInst = $db->query('SELECT name, mapos_root_path FROM ext_installations')->fetch_all(MYSQLI_ASSOC);
        $collisions = [];
        foreach ($allInst as $ai) {
            $rp = trim((string)($ai['mapos_root_path'] ?? ''));
            if ($rp !== '' && is_dir($rp)) {
                writeMaposTablePrefixConfig($rp, $cleanPref);
                $existing = listMaposDbTablesWithPrefix($rp, $cleanPref);
                if (!empty($existing)) {
                    $collisions[] = $ai['name'] . ': ' . implode(', ', $existing);
                }
            }
        }
        recordAudit($db, 'SUCCESS', 'sistema', 'system.table_prefix_updated', 'Prefixo de tabelas na base definido para "' . $cleanPref . '".', $currentUser);
        $extraInfo = !empty($collisions)
            ? ' Tabelas encontradas com este prefixo: ' . implode(' | ', $collisions) . '.'
            : ' Nenhuma tabela conflitante encontrada com este prefixo.';
        redirectWithFlash('index.php?page=system#card-prefix', 'success', 'Prefixo atualizado para "' . $cleanPref . '"!' . $extraInfo, 'prefix');
    }

    if ($action === 'check_compatibility') {
        $guardRes = guardModulesOnMaposUpdate($db, $currentUser);
        $msg = 'Verificação concluída sem erros: ' . $guardRes['connected'] . ' conectado(s), ' . $guardRes['auto_disabled'] . ' desativado(s) automaticamente por atualização do MapOS.';
        redirectWithFlash('index.php?page=modules', 'success', $msg);
    }

    if ($action === 'upload_update_zip') {
        if (!$isSuperAdmin) redirectWithFlash('index.php?page=system#card-zip-update', 'error', 'Apenas Super Admin pode atualizar o PAINEL Master.', 'zip_update');
        $upErr = (int)($_FILES['update_zip']['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($upErr !== UPLOAD_ERR_OK || empty($_FILES['update_zip']['tmp_name'])) {
            if ($upErr === UPLOAD_ERR_INI_SIZE || $upErr === UPLOAD_ERR_FORM_SIZE) {
                $errText = 'O arquivo .zip ultrapassou o limite de upload do PHP (' . (string)ini_get('upload_max_filesize') . '). Aumente upload_max_filesize ou extraia via Gerenciador de Arquivos mantendo config.php e storage/.';
            } elseif ($upErr === UPLOAD_ERR_PARTIAL) {
                $errText = 'O upload do .zip foi interrompido antes de concluir. Tente novamente.';
            } else {
                $errText = 'Selecione o arquivo .zip da nova versão (ex: painel-master-v' . PAINEL_MASTER_VERSION . '-ftp.zip).';
            }
            redirectWithFlash('index.php?page=system#card-zip-update', 'error', $errText, 'zip_update');
        }
        if (!class_exists('ZipArchive')) {
            redirectWithFlash('index.php?page=system#card-zip-update', 'error', 'A extensão PHP ZipArchive não está ativa neste servidor. Ative php-zip ou extraia os arquivos mantendo config.php e storage/.', 'zip_update');
        }
        $zip = new ZipArchive();
        $openRes = $zip->open((string)$_FILES['update_zip']['tmp_name']);
        if ($openRes !== true) {
            redirectWithFlash('index.php?page=system#card-zip-update', 'error', 'Arquivo .zip inválido ou corrompido (código ' . (int)$openRes . ').', 'zip_update');
        }
        try {
            // Auto-detecta o prefixo raiz onde estão lib.php / index.php (independente de pasta raiz ou formato antigo/novo)
            $rootPrefix = null;
            $hasMaposModuleManifest = false;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $e = str_replace('\\', '/', (string)$zip->getNameIndex($i));
                if (str_ends_with(strtolower($e), 'mapos-module.json')) {
                    $hasMaposModuleManifest = true;
                }
                if (preg_match('#^(.*?)(?:^|/)lib\.php$#i', $e, $m)) {
                    $dir = trim($m[1], '/');
                    $rootPrefix = $dir === '' ? '' : ($dir . '/');
                    break;
                }
            }
            if ($rootPrefix === null) {
                $zip->close();
                if ($hasMaposModuleManifest) {
                    redirectWithFlash('index.php?page=system#card-zip-update', 'error', 'Este arquivo .zip é um módulo do MapOS. Importe-o na aba Módulos!', 'zip_update');
                }
                redirectWithFlash('index.php?page=system#card-zip-update', 'error', 'O .zip enviado não contém o núcleo do PAINEL Master (lib.php / index.php).', 'zip_update');
            }

            try {
                createAutomaticBackupZip($db, $cfg, 'Backup pré-upgrade navegador PAINEL Master', 'full', 'pre_update', null, null, $currentUser);
            } catch (Throwable $bkpErr) {
                // Não bloqueia upgrade se diretório de backup tiver restrição temporária
            }

            $baseReal = realpath(__DIR__);
            if (!$baseReal || !is_writable($baseReal)) {
                $zip->close();
                redirectWithFlash('index.php?page=system#card-zip-update', 'error', 'O diretório do painel (' . __DIR__ . ') não tem permissão de escrita pelo PHP. Ajuste permissões para 755/775 ou extraia o .zip mantendo config.php e storage/.', 'zip_update');
            }

            $updatedFiles = 0;
            $failedFiles = [];
            $detectedVersion = PAINEL_MASTER_VERSION;
            $protected = ['config.php'];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = str_replace('\\', '/', (string)$zip->getNameIndex($i));
                if (str_ends_with($entry, '/') || str_contains($entry, '..')) continue;
                if ($rootPrefix !== '' && !str_starts_with($entry, $rootPrefix)) continue;
                $rel = $rootPrefix !== '' ? substr($entry, strlen($rootPrefix)) : $entry;
                $rel = ltrim($rel, '/');
                if ($rel === '' || in_array($rel, $protected, true) || str_starts_with($rel, 'storage/')) continue;
                $dest = $baseReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                $destDir = dirname($dest);
                if (!is_dir($destDir)) @mkdir($destDir, 0750, true);
                $realDestDir = realpath($destDir);
                if (!$realDestDir || !str_starts_with($realDestDir, (string)$baseReal)) continue;
                $stream = $zip->getFromIndex($i);
                if ($stream !== false) {
                    $written = @file_put_contents($dest, $stream, LOCK_EX);
                    if ($written === false) {
                        $written = @file_put_contents($dest, $stream);
                    }
                    if ($written === false) {
                        $failedFiles[] = $rel;
                        continue;
                    }
                    if (str_ends_with(strtolower($dest), '.php') && function_exists('opcache_invalidate')) {
                        @opcache_invalidate($dest, true);
                    }
                    if (strtolower($rel) === 'version.txt' && preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/', trim($stream))) {
                        $detectedVersion = trim($stream);
                    }
                    if (strtolower($rel) === 'lib.php' && preg_match('/PAINEL_MASTER_VERSION\s*=\s*[^0-9]*([0-9]+\.[0-9]+\.[0-9]+)/', $stream, $vm)) {
                        $detectedVersion = $vm[1];
                    }
                    $updatedFiles++;
                }
            }
            $zip->close();
            if ($updatedFiles === 0) {
                $reason = !empty($failedFiles) ? ' Falha ao gravar: ' . implode(', ', array_slice($failedFiles, 0, 5)) : '';
                redirectWithFlash('index.php?page=system#card-zip-update', 'error', 'Nenhum arquivo pôde ser atualizado (verifique permissões de pasta).' . $reason, 'zip_update');
            }
            clearstatcache(true);
            if (function_exists('opcache_reset')) {
                @opcache_reset();
            }
            setSetting($db, 'current_version', $detectedVersion);
            $warnSuffix = !empty($failedFiles) ? ' Avisos de permissão em: ' . implode(', ', array_slice($failedFiles, 0, 4)) . '.' : '';
            recordAudit($db, empty($failedFiles) ? 'SUCCESS' : 'WARN', 'sistema', 'system.browser_zip_update', 'Atualização via navegador aplicada para v' . $detectedVersion . ' (' . $updatedFiles . ' arquivo(s) atualizados, OPcache limpo, config.php e banco preservados).' . $warnSuffix, $currentUser);
            redirectWithFlash('index.php?page=system&v=' . urlencode($detectedVersion) . '&ts=' . time() . '#card-zip-update', empty($failedFiles) ? 'success' : 'error', 'PAINEL Master atualizado para v' . $detectedVersion . ' (' . $updatedFiles . ' arquivo(s))! Seu banco e config.php foram preservados.' . $warnSuffix, 'zip_update');
        } catch (Throwable $e) {
            $zip->close();
            redirectWithFlash('index.php?page=system#card-zip-update', 'error', 'Erro durante atualização via ZIP: ' . $e->getMessage(), 'zip_update');
        }
    }

    // ---- Telemetria anônima com consentimento (1.0.1) ----
    if ($action === 'telemetry_consent') {
        if (!$isAdmin) redirectWithFlash('index.php?page=dashboard', 'error', 'Apenas Administradores.');
        $accept = (string)($_POST['consent'] ?? '') === 'accept';
        $returnPage = (string)($_POST['return_page'] ?? 'dashboard');
        if (!preg_match('/^[a-z_]{1,40}$/', $returnPage)) $returnPage = 'dashboard';
        telemetrySetConsent($db, $accept, $currentUser);
        redirectWithFlash('index.php?page=' . $returnPage, $accept ? 'success' : 'info',
            $accept
                ? 'Telemetria anônima ativada. Dá para desligar em Administração.'
                : 'Telemetria anônima recusada. Nada será enviado.');
    }



    if ($action === 'painel_id_regenerar') {
        if (!$isAdmin) redirectWithFlash('index.php?page=admin#atualizador', 'error', 'Apenas Administradores.', 'panel_admin');
        painelIdRegenerar($db, $currentUser);
        redirectWithFlash('index.php?page=admin#atualizador', 'success',
            'ID único do Painel regenerado. O app e a telemetria passam a usar o novo.', 'panel_admin');
    }

    if ($action === 'atualizador_criar_local' || $action === 'atualizador_revogar_local') {
        if (!$isAdmin) redirectWithFlash('index.php?page=admin#atualizador', 'error', 'Apenas Administradores.', 'panel_admin');
        if ($action === 'atualizador_revogar_local') {
            atualizadorRevogarLocal($db, (int)($_POST['local_id'] ?? 0));
            recordAudit($db, 'WARN', 'atualizador', 'atualizador.revogar', 'Token de local do app de atualização revogado.', $currentUser);
            redirectWithFlash('index.php?page=admin#atualizador', 'success', 'Token revogado. O app daquele local não acessa mais.', 'panel_admin');
        }
        [$atLocalId, $atToken] = atualizadorCriarLocal($db, (string)($_POST['local_nome'] ?? ''));
        $_SESSION['atualizador_token_novo'] = $atToken;
        recordAudit($db, 'SUCCESS', 'atualizador', 'atualizador.criar_local',
            'Local do app de atualização criado: ' . trim((string)($_POST['local_nome'] ?? 'Local')), $currentUser);
        redirectWithFlash('index.php?page=admin#atualizador', 'success',
            'Local criado. Copie o token agora: ele só aparece esta vez.', 'panel_admin');
    }

    if ($action === 'telemetry_settings') {
        if (!$isAdmin) redirectWithFlash('index.php?page=admin#telemetria', 'error', 'Apenas Administradores.', 'panel_admin');
        $endpointIn = trim((string)($_POST['telemetry_endpoint'] ?? ''));
        $endpointCheck = telemetryEndpointValido($endpointIn);
        if (!$endpointCheck['ok']) {
            redirectWithFlash('index.php?page=admin#telemetria', 'error', $endpointCheck['error'], 'panel_admin');
        }
        setSetting($db, 'telemetry_endpoint', $endpointCheck['url']);
        $enabled = !empty($_POST['telemetry_enabled']);
        $wasAccepted = telemetryConsent($db) === 'accepted';
        if ($enabled !== $wasAccepted || ($enabled && telemetryInstallId($db) === '')) {
            // Ligar gera ID novo (se não houver); desligar apaga o ID.
            telemetrySetConsent($db, $enabled, $currentUser);
        }
        redirectWithFlash('index.php?page=admin#telemetria', 'success',
            $enabled ? 'Aviso de instalação ligado.' : 'Aviso de instalação desligado.',
            'panel_admin');
    }

    if ($action === 'save_panel_admin_settings') {
        if (!$isAdmin) redirectWithFlash('index.php?page=admin', 'error', 'Apenas Administradores podem alterar as configurações gerenciais do painel.', 'panel_admin');
        $newAppName = trim((string)($_POST['app_name'] ?? 'PAINEL Master'));
        if ($newAppName === '') $newAppName = 'PAINEL Master';
        $newEnvLabel = trim((string)($_POST['environment_label'] ?? 'Produção'));
        $newPublicUrl = trim((string)($_POST['public_base_url'] ?? ''));
        $newFtpBase = trim((string)($_POST['ftp_base_directory'] ?? $ftpBaseDir));
        $newMaposRepo = trim((string)($_POST['default_mapos_github_repo'] ?? 'https://github.com/RamonSilva20/mapos'));
        $newRetention = max(7, min(365, (int)($_POST['audit_retention_days'] ?? 90)));
        $reqBackup = !empty($_POST['require_backup_before_edit']) ? '1' : '0';
        $maintMode = !empty($_POST['maintenance_mode']) ? '1' : '0';
        setSetting($db, 'app_name', $newAppName);
        setSetting($db, 'environment_label', $newEnvLabel);
        setSetting($db, 'public_base_url', $newPublicUrl);
        if ($newFtpBase !== '') setSetting($db, 'ftp_base_directory', $newFtpBase);
        if ($newMaposRepo !== '') setSetting($db, 'default_mapos_github_repo', $newMaposRepo);
        setSetting($db, 'audit_retention_days', (string)$newRetention);
        setSetting($db, 'require_backup_before_edit', $reqBackup);
        setSetting($db, 'maintenance_mode', $maintMode);
        setSetting($db, 'financial_control_enabled', !empty($_POST['financial_control_enabled']) ? '1' : '0');
        $pmMailFrom = trim((string)($_POST['mail_from'] ?? ''));
        setSetting($db, 'mail_from', filter_var($pmMailFrom, FILTER_VALIDATE_EMAIL) ? $pmMailFrom : '');
        setSetting($db, 'ddns_alerta_horas', (string)max(1, min(720, (int)($_POST['ddns_alerta_horas'] ?? 24))));
        setSetting($db, 'billing_block_on_overdue', !empty($_POST['billing_block_on_overdue']) ? '1' : '0');
        setSetting($db, 'billing_block_scope', in_array((string)($_POST['billing_block_scope'] ?? 'empresa'), ['empresa', 'base', 'modulo'], true) ? (string)$_POST['billing_block_scope'] : 'empresa');
        setSetting($db, 'billing_block_modules', trim((string)($_POST['billing_block_modules'] ?? '')));
        setSetting($db, 'billing_block_message', trim((string)($_POST['billing_block_message'] ?? '')) ?: 'Acesso pausado por pendência financeira. Fale com o administrador para regularizar e liberar.');
        setSetting($db, 'billing_contact_company', trim((string)($_POST['billing_contact_company'] ?? '')));
        setSetting($db, 'billing_contact_name', trim((string)($_POST['billing_contact_name'] ?? '')));
        setSetting($db, 'billing_contact_phone', trim((string)($_POST['billing_contact_phone'] ?? '')));
        setSetting($db, 'billing_contact_whatsapp', trim((string)($_POST['billing_contact_whatsapp'] ?? '')));
        setSetting($db, 'billing_warn_days', (string)max(0, min(30, (int)($_POST['billing_warn_days'] ?? 5))));
        $secAckMode = in_array((string)($_POST['security_ack_mode'] ?? 'nunca'), ['nunca', 'leva', 'sempre'], true)
            ? (string)$_POST['security_ack_mode'] : 'nunca';
        setSetting($db, 'security_ack_mode', $secAckMode);
        recordAudit($db, 'SUCCESS', 'sistema', 'panel_admin.settings_updated', 'Configurações gerenciais do painel atualizadas (' . $newAppName . ' · ' . $newEnvLabel . ').', $currentUser);
        redirectWithFlash('index.php?page=admin', 'success', 'Configurações gerenciais do painel salvas com sucesso!', 'panel_admin');
    }

    if ($action === 'wb_api_request') {
        if (!$isAdmin) redirectWithFlash('index.php?page=workbench&tab=api', 'error', 'Permissão insuficiente.', 'wb_api');
        $instId = (int)($_POST['installation_id'] ?? 0);
        $method = (string)($_POST['http_method'] ?? 'GET');
        $endpoint = (string)($_POST['endpoint_path'] ?? '/index.php/api/v1/clientes');
        $bodyJson = (string)($_POST['request_body'] ?? '');
        $st = $db->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
        $st->bind_param('i', $instId);
        $st->execute();
        $instRow = $st->get_result()->fetch_assoc();
        $st->close();
        if (!$instRow) redirectWithFlash('index.php?page=workbench&tab=api', 'error', 'Módulo base (instalação) não encontrado.', 'wb_api');
        $res = runMaposApiWorkbenchRequestPhp($instRow, (string)($cfg['app_key'] ?? ''), $method, $endpoint, $bodyJson);
        $_SESSION['wb_api_result'] = $res;
        recordAudit($db, !empty($res['ok']) ? 'INFO' : 'WARN', 'api', 'workbench.api_request', $method . ' ' . $endpoint . ' em ' . $instRow['name'] . ' -> HTTP ' . (string)($res['status'] ?? 0), $currentUser);
        redirectWithFlash('index.php?page=workbench&tab=api&inst_id=' . $instId, !empty($res['ok']) ? 'success' : 'error', !empty($res['ok']) ? 'Requisição concluída (HTTP ' . $res['status'] . ' · ' . $res['latencyMs'] . 'ms).' : (string)($res['error'] ?? 'HTTP ' . ($res['status'] ?? 0)), 'wb_api');
    }

    if ($action === 'wb_db_query') {
        if (!$isAdmin) redirectWithFlash('index.php?page=workbench&tab=db', 'error', 'Permissão insuficiente.', 'wb_db');
        $sql = (string)($_POST['sql_query'] ?? '');
        $res = runPanelDbSelectQueryPhp($db, $sql);
        $_SESSION['wb_db_result'] = ['sql' => $sql, 'result' => $res];
        redirectWithFlash('index.php?page=workbench&tab=db', !empty($res['ok']) ? 'success' : 'error', !empty($res['ok']) ? 'Consulta executada (' . (int)$res['count'] . ' registro(s)).' : (string)$res['error'], 'wb_db');
    }

    if ($action === 'wb_save_module_file') {
        if (!$isAdmin) redirectWithFlash('index.php?page=workbench&tab=files', 'error', 'Apenas Administradores podem editar arquivos de módulos.', 'wb_files');
        $slug = trim((string)($_POST['module_slug'] ?? ''));
        $relPath = trim((string)($_POST['file_path'] ?? ''));
        $content = (string)($_POST['file_content'] ?? '');
        $saved = saveModuleWorkspaceFilePhp($slug, $relPath, $content);
        if (!$saved['ok']) {
            redirectWithFlash('index.php?page=workbench&tab=files&slug=' . urlencode($slug) . '&file=' . urlencode($relPath), 'error', (string)$saved['error'], 'wb_files');
        }
        recordAudit($db, 'SUCCESS', 'modulo', 'workbench.file_saved', 'Arquivo ' . $relPath . ' do módulo ' . formatModuleDisplayName('', $slug) . ' salvo (SHA-256: ' . substr((string)$saved['sha256'], 0, 12) . ').', $currentUser);
        redirectWithFlash('index.php?page=workbench&tab=files&slug=' . urlencode($slug) . '&file=' . urlencode($relPath), 'success', 'Arquivo salvo com validação de sintaxe e integridade SHA-256!', 'wb_files');
    }

    if ($action === 'wb_restore_module_file') {
        if (!$isAdmin) redirectWithFlash('index.php?page=workbench&tab=files', 'error', 'Apenas Administradores podem restaurar arquivos.', 'wb_files');
        $slug = trim((string)($_POST['module_slug'] ?? ''));
        $relPath = trim((string)($_POST['file_path'] ?? ''));
        $restored = restoreModuleWorkspaceOriginalPhp($slug, $relPath);
        if (!$restored['ok']) {
            redirectWithFlash('index.php?page=workbench&tab=files&slug=' . urlencode($slug) . '&file=' . urlencode($relPath), 'error', (string)$restored['error'], 'wb_files');
        }
        recordAudit($db, 'SUCCESS', 'modulo', 'workbench.file_restored', 'Arquivo ' . $relPath . ' do módulo ' . formatModuleDisplayName('', $slug) . ' restaurado para base original.', $currentUser);
        redirectWithFlash('index.php?page=workbench&tab=files&slug=' . urlencode($slug) . '&file=' . urlencode($relPath), 'success', 'Arquivo restaurado para a versão original base!', 'wb_files');
    }

    if ($action === 'wb_github_preview' || $action === 'wb_github_restore') {
        if (!$isAdmin) redirectWithFlash('index.php?page=workbench&tab=github', 'error', 'Apenas Administradores podem restaurar arquivos do Core MapOS.', 'wb_github');
        $instId = (int)($_POST['installation_id'] ?? 0);
        $repoUrl = trim((string)($_POST['github_repo'] ?? 'https://github.com/RamonSilva20/mapos'));
        $ver = trim((string)($_POST['mapos_version'] ?? ''));
        $relPath = trim((string)($_POST['rel_path'] ?? 'application/views/tema/topo.php'));
        $st = $db->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
        $st->bind_param('i', $instId);
        $st->execute();
        $instRow = $st->get_result()->fetch_assoc();
        $st->close();
        if (!$instRow) redirectWithFlash('index.php?page=workbench&tab=github', 'error', 'Módulo base (instalação) não encontrado.', 'wb_github');
        if ($ver === '') $ver = (string)($instRow['mapos_version'] ?? '');
        if ($action === 'wb_github_preview') {
            $preview = fetchBaseOriginalFileFromGitHub($instRow, $ver, $relPath);
            $_SESSION['wb_github_preview'] = array_merge($preview, ['installation_id' => $instId, 'repo' => $repoUrl, 'version' => $ver]);
            redirectWithFlash('index.php?page=workbench&tab=github&inst_id=' . $instId, !empty($preview['ok']) ? 'success' : 'error', !empty($preview['ok']) ? 'Arquivo oficial carregado da tag ' . $preview['resolvedRef'] . ' (SHA-256: ' . substr((string)$preview['sha256'], 0, 12) . ').' : (string)$preview['error'], 'wb_github');
        } else {
            $restored = restoreBaseOriginalFileFromGitHub($instRow, $ver, $relPath);
            $_SESSION['wb_github_preview'] = array_merge($restored, ['installation_id' => $instId, 'repo' => $repoUrl, 'version' => $ver]);
            if (empty($restored['ok'])) {
                redirectWithFlash('index.php?page=workbench&tab=github&inst_id=' . $instId, 'error', (string)$restored['error'], 'wb_github');
            }
            recordAudit($db, 'SUCCESS', 'seguranca', 'mapos_core.github_restored', 'Arquivo ' . $relPath . ' restaurado da tag ' . $restored['resolvedRef'] . ' em ' . $instRow['name'] . ' (backup: ' . ($restored['backupRel'] ?: 'novo arquivo') . ').', $currentUser);
            redirectWithFlash('index.php?page=workbench&tab=github&inst_id=' . $instId, 'success', 'Arquivo ' . $relPath . ' restaurado do GitHub (' . $restored['resolvedRef'] . ') com backup automático em ' . ($restored['backupRel'] ?: 'n/a') . '!', 'wb_github');
        }
    }

    if ($action === 'wb_factory_restore') {
        $instId = (int)($_POST['installation_id'] ?? 0);
        $st = $db->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
        $st->bind_param('i', $instId);
        $st->execute();
        $instRow = $st->get_result()->fetch_assoc();
        $st->close();
        if (!$instRow) redirectWithFlash('index.php?page=workbench&tab=fabrica', 'error', 'Módulo base (instalação) não encontrado.', 'wb_fabrica');
        // A função do Core recusa não-admin e palavra errada, com
        // auditoria da recusa; aqui só repassa o resultado.
        $factoryRes = baseFactoryRestoreExecute(
            $db, $instRow, $currentUser,
            (string)($_POST['confirm_word'] ?? ''),
            !empty($_POST['compare_original'])
        );
        $_SESSION['wb_factory_result'] = array_merge($factoryRes, ['installation_id' => $instId]);
        if (empty($factoryRes['items']) && empty($factoryRes['ok'])) {
            redirectWithFlash('index.php?page=workbench&tab=fabrica&inst_id=' . $instId . '&analisar=1',
                'error', (string)($factoryRes['error'] ?? 'Modo de fábrica recusado.'), 'wb_fabrica');
        }
        $fc = $factoryRes['counts'] ?? ['restaurado' => 0, 'removido' => 0, 'falhou' => 0, 'ignorado' => 0];
        $factoryMsg = 'Modo de fábrica em ' . $instRow['name'] . ': ' . $fc['restaurado'] . ' restaurado(s), '
            . $fc['removido'] . ' removido(s), ' . $fc['falhou'] . ' falha(s), ' . $fc['ignorado']
            . ' ignorado(s). Backup: ' . ($factoryRes['backupRel'] ?? '—') . '. Veja o relatório arquivo a arquivo abaixo.';
        redirectWithFlash('index.php?page=workbench&tab=fabrica&inst_id=' . $instId,
            !empty($factoryRes['ok']) ? 'success' : 'warning', $factoryMsg, 'wb_fabrica');
    }
}

// Fail-safe silencioso em toda carga do painel: nunca gera erro se o MapOS atualizar
guardModulesOnMaposUpdate($db, $currentUser);

$modules = $db->query('SELECT * FROM ext_modules ORDER BY updated_at DESC')->fetch_all(MYSQLI_ASSOC);
$installations = $db->query('SELECT * FROM ext_installations ORDER BY id DESC')->fetch_all(MYSQLI_ASSOC);
$deployments = $db->query('SELECT d.*, m.name AS mod_name, m.display_name AS mod_display_name, m.slug AS mod_slug, m.manifest_json AS mod_manifest, i.name AS inst_name, i.url AS inst_url, i.mapos_root_path AS inst_root_path, i.mapos_version AS inst_mapos_version, i.last_test_status AS inst_last_test_status, i.last_test_message AS inst_last_test_message, i.last_tested_at AS inst_last_tested_at, CASE WHEN i.api_token_enc IS NOT NULL AND i.api_token_enc <> \'\' THEN 1 ELSE 0 END AS inst_has_api_token, CASE WHEN i.mapos_login_email IS NOT NULL AND i.mapos_login_email <> \'\' THEN 1 ELSE 0 END AS inst_has_mapos_login FROM ext_module_deployments d JOIN ext_modules m ON m.id=d.module_id JOIN ext_installations i ON i.id=d.installation_id ORDER BY d.updated_at DESC')->fetch_all(MYSQLI_ASSOC);
$moduleKeysByPair = [];
try {
    foreach ($db->query('SELECT installation_id, module_slug, active, created_at, last_used_at, last_auth_mode FROM ext_module_keys ORDER BY id DESC')->fetch_all(MYSQLI_ASSOC) as $mk) {
        $pair = (int)$mk['installation_id'] . '|' . (string)$mk['module_slug'];
        if (!isset($moduleKeysByPair[$pair])) $moduleKeysByPair[$pair] = $mk;
    }
} catch (Throwable $e) {
    $moduleKeysByPair = [];
}
$subscriptions = $db->query('SELECT s.*, i.name AS inst_name FROM ext_subscriptions s LEFT JOIN ext_installations i ON i.id=s.installation_id ORDER BY s.id DESC')->fetch_all(MYSQLI_ASSOC);
$invoices = $db->query('SELECT inv.*, s.client_name FROM ext_invoices inv LEFT JOIN ext_subscriptions s ON s.id=inv.subscription_id ORDER BY inv.id DESC LIMIT 50')->fetch_all(MYSQLI_ASSOC);
// Backups: lista paginada com total (nada de cortar calado).
$backupsTotal = (int)($db->query('SELECT COUNT(*) AS c FROM ext_backups')->fetch_assoc()['c'] ?? 0);
$backups = [];
$bkpFiltro = ['q' => trim((string)($_GET['q'] ?? '')), 'gatilho' => trim((string)($_GET['gatilho'] ?? ''))];
$bkpPagina = max(1, (int)($_GET['pg'] ?? 1));
$bkpPorPagina = 20;
$bkpFiltradoTotal = $backupsTotal;
if ($page === 'backups') {
    $bkpWhere = []; $bkpParams = []; $bkpTypes = '';
    if ($bkpFiltro['q'] !== '') { $bkpWhere[] = '(label LIKE ? OR backup_uid LIKE ? OR created_by LIKE ?)'; $bkpParams = array_merge($bkpParams, array_fill(0, 3, '%' . $bkpFiltro['q'] . '%')); $bkpTypes .= 'sss'; }
    if ($bkpFiltro['gatilho'] !== '') { $bkpWhere[] = 'trigger_type = ?'; $bkpParams[] = $bkpFiltro['gatilho']; $bkpTypes .= 's'; }
    $bkpWhereSql = $bkpWhere ? ' WHERE ' . implode(' AND ', $bkpWhere) : '';
    $stBkpTotal = $db->prepare('SELECT COUNT(*) AS c FROM ext_backups' . $bkpWhereSql);
    if ($bkpTypes !== '') $stBkpTotal->bind_param($bkpTypes, ...$bkpParams);
    $stBkpTotal->execute();
    $bkpFiltradoTotal = (int)($stBkpTotal->get_result()->fetch_assoc()['c'] ?? 0);
    $stBkpTotal->close();
    $bkpPagina = min($bkpPagina, max(1, (int)ceil($bkpFiltradoTotal / $bkpPorPagina)));
    $stBkp = $db->prepare('SELECT * FROM ext_backups' . $bkpWhereSql . ' ORDER BY id DESC LIMIT ? OFFSET ?');
    $bkpParams[] = $bkpPorPagina;
    $bkpParams[] = ($bkpPagina - 1) * $bkpPorPagina;
    $stBkp->bind_param($bkpTypes . 'ii', ...$bkpParams);
    $stBkp->execute();
    $backups = $stBkp->get_result()->fetch_all(MYSQLI_ASSOC);
    $stBkp->close();
}
// Auditoria: filtro + paginação com total (antes cortava em 200 calado).
[$logFiltro, $logWhere2, $logTypes2, $logParams2] = auditoriaFiltro($_GET);
$logs = [];
$logTotal = 0;
$logPagina = max(1, (int)($_GET['pg'] ?? 1));
$logPorPaginaReq = (int)($_GET['por'] ?? 50);
$logPorPagina = in_array($logPorPaginaReq, [25, 50, 100], true) ? $logPorPaginaReq : 50;
$logCategorias = [];
if ($page === 'logs') {
    $stLogTotal = $db->prepare('SELECT COUNT(*) AS c FROM ext_audit_logs' . $logWhere2);
    if ($logTypes2 !== '') $stLogTotal->bind_param($logTypes2, ...$logParams2);
    $stLogTotal->execute();
    $logTotal = (int)($stLogTotal->get_result()->fetch_assoc()['c'] ?? 0);
    $stLogTotal->close();
    $logPagina = min($logPagina, max(1, (int)ceil($logTotal / $logPorPagina)));
    $stLogs = $db->prepare('SELECT * FROM ext_audit_logs' . $logWhere2 . ' ORDER BY id DESC LIMIT ? OFFSET ?');
    $logParamsPage = array_merge($logParams2, [$logPorPagina, ($logPagina - 1) * $logPorPagina]);
    $stLogs->bind_param($logTypes2 . 'ii', ...$logParamsPage);
    $stLogs->execute();
    $logs = $stLogs->get_result()->fetch_all(MYSQLI_ASSOC);
    $stLogs->close();
    $logCategorias = $db->query('SELECT DISTINCT category FROM ext_audit_logs ORDER BY category')->fetch_all(MYSQLI_ASSOC);
}
$usersList = $isSuperAdmin
    ? $db->query('SELECT id, name, email, role, active, last_login_at, totp_enabled_at FROM ext_users ORDER BY id ASC')->fetch_all(MYSQLI_ASSOC)
    : [$currentUser];

$painelVer = getPainelDisplayVersion($db);
$maposTablePrefix = getMaposTablePrefix($db);
$panelAppName = getSetting($db, 'app_name', 'PAINEL Master');
$panelEnvLabel = getSetting($db, 'environment_label', 'Produção');
$panelPublicUrl = getSetting($db, 'public_base_url', '');
$panelDefaultMaposRepo = getSetting($db, 'default_mapos_github_repo', 'https://github.com/RamonSilva20/mapos');
$panelRequireBackup = getSetting($db, 'require_backup_before_edit', '1') === '1';
$panelMaintMode = getSetting($db, 'maintenance_mode', '0') === '1';
$panelAuditRetention = (int)getSetting($db, 'audit_retention_days', '90');
$serverInfo = collectServerInfo($cfg, $maposTablePrefix);
$mrrCents = 0;
foreach ($subscriptions as $s) {
    if ($s['status'] !== 'suspenso') $mrrCents += (int)$s['monthly_price_cents'];
}
$pageTitles = [
    'dashboard' => 'Painel',
    'modules' => 'Módulos',
    'module_screen' => 'Visualizador do Módulo',
    'painel_expansion' => 'Expansão do Painel',
    'installations' => 'Ambientes',
    'workbench' => 'API, Banco & Arquivos',
    'finance' => 'Financeiro',
    'backups' => 'Backups',
    'logs' => 'Auditoria',
    'speedtest' => 'Teste de velocidade',
    'users' => 'Usuários e Permissões',
    'admin' => 'Administração do Painel',
    'system' => 'Sistema e Banco',
    'docs' => 'Documentação',
    'conta' => 'Minha conta',
    'ddns' => 'DDNS',
];
$currentPageTitle = $pageTitles[$page] ?? $panelAppName;
$userTheme = 'dark';
try {
    $stTheme = $db->prepare('SELECT theme_preference FROM ext_users WHERE id = ? LIMIT 1');
    $stTheme->bind_param('i', $currentUser['id']);
    $stTheme->execute();
    $rowTheme = $stTheme->get_result()->fetch_assoc();
    $stTheme->close();
    if (!empty($rowTheme['theme_preference'])) $userTheme = (string)$rowTheme['theme_preference'];
} catch (Throwable $e) {}
?>
<!doctype html>
<html lang="pt-BR" data-bs-theme="<?= $userTheme === 'light' ? 'light' : 'dark' ?>">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title><?= h($currentPageTitle) ?> — PAINEL Master v<?= h($painelVer) ?></title>
<?= painelPwaHeadHtml() ?>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet" />
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
  <link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet" />
  <style>
    :root{
      --pm-sidebar-bg:#141715;
      --pm-accent:#1b5e3f;
      --pm-accent-hover:#144830;
      --pm-green:#1b5e3f;
      --pm-amber:#d97706;
      --pm-red:#dc2626;
    }
    html,body{max-width:100%;overflow-x:hidden;font-family:'Plus Jakarta Sans',system-ui,-apple-system,sans-serif}
    code,.font-mono{font-family:'JetBrains Mono',ui-monospace,SFMono-Regular,monospace}
    .tabular-nums{font-variant-numeric:tabular-nums}
    .btn-primary{--bs-btn-bg:var(--pm-accent);--bs-btn-border-color:var(--pm-accent);--bs-btn-hover-bg:var(--pm-accent-hover);--bs-btn-hover-border-color:var(--pm-accent-hover);--bs-btn-active-bg:var(--pm-accent-hover)}
    .btn-success{--bs-btn-bg:var(--pm-green);--bs-btn-border-color:var(--pm-green);--bs-btn-hover-bg:var(--pm-accent-hover);--bs-btn-hover-border-color:var(--pm-accent-hover)}
    .pm-sidebar{background:var(--pm-sidebar-bg);color:#d4d8d5;width:260px !important;border-right:1px solid rgba(255,255,255,.07)}
    .pm-logo-badge{width:36px;height:36px;border-radius:9px;background:var(--pm-accent);color:#fff;display:inline-flex;align-items:center;justify-content:center;font-size:19px;flex-shrink:0}
    .pm-nav-link{display:flex;align-items:center;gap:10px;padding:10px 13px;border-radius:8px;color:#b8c0bb;text-decoration:none;font-size:13.5px;font-weight:500;transition:background .15s,color .15s;white-space:nowrap}
    .pm-nav-link i{font-size:18px;opacity:.85}
    .pm-nav-link:hover{background:rgba(255,255,255,.07);color:#fff}
    .pm-nav-link.active{background:var(--pm-accent);color:#fff;font-weight:600}
    .pm-nav-link.active i{opacity:1}
    .pm-topbar{min-height:56px;z-index:1020}
    /* Micro barra de loading (regra do Edgar): discreta mas visível —
       3px fixa no topo + rótulo curto do que está acontecendo
       (enviando arquivo, instalando nas bases, processando). */
    #pm-loading{position:fixed;top:0;left:0;right:0;height:3px;z-index:2000;pointer-events:none;opacity:0;transition:opacity .18s}
    #pm-loading.pm-loading-on{opacity:1}
    #pm-loading .pm-loading-bar{height:100%;width:38%;border-radius:0 3px 3px 0;background:linear-gradient(90deg,var(--pm-accent),#2e9e63);animation:pm-loading-slide 1.1s ease-in-out infinite}
    @keyframes pm-loading-slide{0%{transform:translateX(-110%)}55%{transform:translateX(150%)}100%{transform:translateX(280%)}}
    #pm-loading-label{position:fixed;top:8px;right:12px;z-index:2000;pointer-events:none;background:var(--pm-accent);color:#fff;font-size:11px;font-weight:600;line-height:1;padding:5px 9px;border-radius:999px;box-shadow:0 2px 8px rgba(0,0,0,.25);opacity:0;transition:opacity .18s}
    #pm-loading-label.pm-loading-on{opacity:1}
    body.pm-busy{cursor:progress}
    @media(prefers-reduced-motion:reduce){#pm-loading .pm-loading-bar{animation:none;width:100%}}
    .pm-main-col{min-height:100vh;display:flex;flex-direction:column}
    .pm-main-col>main{flex:1 0 auto;width:100%}
    .pm-footer{flex-shrink:0}

    /* Rodapé fixo (1.0.1): instalações em segundo plano e atualizações
       pendentes; só aparece quando há algo, sem cobrir o conteúdo. */
    .pm-statusbar{position:fixed;left:0;right:0;bottom:0;z-index:1030;display:none;background:var(--bs-body-bg);border-top:1px solid var(--bs-border-color);box-shadow:0 -4px 18px rgba(0,0,0,.10);padding:8px 14px;font-size:13px}
    .pm-statusbar.pm-on{display:block}
    body.pm-statusbar-on{padding-bottom:52px}
    .pm-statusbar a{color:inherit;text-decoration:none;display:flex;flex-wrap:wrap;gap:6px 16px;align-items:center}
    @media(max-width:575.98px){body.pm-statusbar-on{padding-bottom:76px}.pm-statusbar{font-size:12.5px}}
    .pm-dot{width:8px;height:8px;border-radius:50%;display:inline-block;flex-shrink:0}
    .pm-dot-ok{background:var(--pm-green)}
    .pm-dot-warn{background:var(--pm-amber)}
    .pm-dot-off{background:#94a3b8}
    .pm-card-chevron{width:34px;height:22px;border-radius:999px;border:1px solid var(--bs-border-color);background:var(--bs-tertiary-bg);color:var(--bs-secondary-color);display:inline-flex;align-items:center;justify-content:center;line-height:1}
    .pm-modules-toolbar{position:sticky;top:56px;z-index:1010;background:var(--bs-tertiary-bg);padding:10px 0;margin-bottom:12px}
    .pm-modules-toolbar .card{box-shadow:0 4px 16px rgba(0,0,0,.08)}
    .pm-import-form{min-width:min(340px,100%)}
    .pm-import-form input[type=file]{min-width:0}
    .pm-console-toggle i.bx-chevron-down{transition:transform .2s}
    .pm-console-toggle[aria-expanded="true"] i.bx-chevron-down{transform:rotate(180deg)}
    .card.pm-versao-divergente{border-color:var(--pm-amber)!important;box-shadow:0 0 0 1px var(--pm-amber)}
    @media(max-width:575.98px){.pm-modules-toolbar{top:52px}.pm-import-form{flex-basis:100%}}
    .pm-modulos-grade{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(340px,100%),1fr));gap:12px;align-items:start}
    .pm-modulos-grade>.card{margin:0}
    .pm-modulos-grade>.card:has(.collapse.show){grid-column:1/-1}
    .pm-modulos-grade .card-body{padding:14px}
    .pm-seg-header{cursor:pointer}
    #baseUpdatesModal .modal-body{max-height:62vh;overflow-y:auto}
    #baseUpdatesModal .pm-pending-list{max-height:46vh;overflow-y:auto}
    #baseUpdatesModal .modal-footer{position:sticky;bottom:0;background:var(--bs-modal-bg,var(--bs-body-bg));z-index:2}
    .pm-card-chevron i{transition:transform .2s}
    .pm-card-chevron[aria-expanded="true"] i{transform:rotate(180deg)}
    /* Tema leve (1.0.1): sem moldura colorida; borda neutra do tema
       (claro/escuro), verde só em botão, menu ativo e detalhe. */
    .card{--bs-card-border-color:var(--bs-border-color);border-radius:12px;box-shadow:0 1px 3px rgba(20,30,25,.06)}
    .modal-content{border-radius:12px}
    
    .pm-console{border:1px solid var(--bs-border-color);border-radius:10px}
    .nav-tabs{--bs-nav-tabs-border-color:var(--pm-accent);--bs-nav-tabs-link-active-border-color:var(--pm-accent) var(--pm-accent) var(--bs-body-bg)}
    /* Sem atributo de estilo inline no HTML do Painel (guia item 77): medidas fixas viram
       classes; dinâmico continua via CSSOM no JS. */
    .pm-telemetry-banner{border:1px solid var(--bs-border-color);border-radius:10px;padding:12px 14px;margin-bottom:16px;background:var(--bs-body-bg)}
    .pm-fs-11{font-size:11px}.pm-fs-115{font-size:11.5px}.pm-fs-12{font-size:12px}.pm-fs-15{font-size:15px}
    .pm-cor-sidebar-muted{color:#94a3b8}
    .pm-cursor-pointer{cursor:pointer}
    .pm-main-wrap{max-width:1280px}
    .pm-min-220{min-width:min(220px,100%)}.pm-min-260{min-width:min(260px,100%)}.pm-min-320{min-width:min(320px,100%)}
    .pm-scroll-38vh{max-height:38vh;overflow-y:auto}
    .pm-maxh-170{max-height:170px;overflow:auto}.pm-maxh-220{max-height:220px;overflow:auto}
    .pm-maxh-260{max-height:260px;overflow:auto}.pm-maxh-280{max-height:280px;overflow:auto}
    .pm-maxh-300{max-height:300px;overflow:auto}.pm-maxh-310{max-height:310px;overflow-y:auto}
    .pm-maxh-320{max-height:320px}.pm-maxh-420{max-height:420px;overflow:auto}
    .pm-pre-wrap{white-space:pre-wrap}
    .pm-iframe-tela{width:100%;height:74vh;border:0;display:block;background:#fff}
    .pm-iframe-exp{width:100%;min-height:520px;border:0;border-radius:10px}
    .pm-card-560{max-width:560px}.pm-card-680{max-width:680px}.pm-card-780{max-width:780px}
    .pm-input-110{max-width:110px}.pm-input-130{max-width:130px}.pm-input-140{max-width:140px}
    .pm-input-160{max-width:160px}.pm-input-220{max-width:220px}
    .table th{font-size:12px;font-weight:600;color:var(--bs-secondary-color);white-space:nowrap}
    .table td{font-size:13px}
    .table td code{word-break:break-all;font-size:12px}
    @media(min-width:992px){
      .pm-layout{display:flex;min-height:100vh}
      .pm-sidebar-wrap{width:260px;flex-shrink:0}
      .pm-sidebar{position:fixed;top:0;bottom:0;left:0;z-index:1030}
      .pm-main-col{flex:1;min-width:0;display:flex;flex-direction:column}
    }
  </style>
  <script>
    (function(){
      var p = <?= json_encode($userTheme) ?>; localStorage.setItem('pm_theme', p);
      function applyTheme(mode){
        var isDark = mode === 'dark' || (mode === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
        document.documentElement.setAttribute('data-bs-theme', isDark ? 'dark' : 'light');
        document.documentElement.classList.toggle('dark', isDark);
        document.querySelectorAll('[data-theme-btn]').forEach(function(b){
          var active = b.dataset.themeBtn === mode;
          b.classList.toggle('btn-primary', active);
          b.classList.toggle('btn-outline-secondary', !active);
        });
      }
      applyTheme(p);
      window.setPmTheme = function(next){
        localStorage.setItem('pm_theme', next);
        applyTheme(next);
        var fd = new FormData();
        fd.append('csrf_token', <?= json_encode($_SESSION['csrf_token'] ?? '') ?>);
        fd.append('action', 'set_theme');
        fd.append('theme', next);
        fetch('index.php', {method: 'POST', body: fd}).catch(function(){});
      };
      document.addEventListener('DOMContentLoaded', function(){
        applyTheme(localStorage.getItem('pm_theme') || 'dark');
        setInterval(function(){
          var el = document.getElementById('pm-live-clock');
          if (el) el.textContent = new Date().toLocaleTimeString('pt-BR');
        }, 1000);
      });
    })();
  </script>
</head>
<body class="bg-body-tertiary">
<div id="pm-loading" class="pm-loading-on" aria-hidden="true"><div class="pm-loading-bar"></div></div>
<div id="pm-loading-label" class="pm-loading-on" role="status" aria-live="polite">Carregando…</div>
<div class="pm-layout">
  <div class="pm-sidebar-wrap">
    <aside class="offcanvas-lg offcanvas-start pm-sidebar d-flex flex-column justify-content-between h-100" tabindex="-1" id="pmSidebarDrawer" aria-labelledby="pmSidebarLabel">
      <div class="d-flex flex-column flex-grow-1 overflow-hidden">
        <div id="pmSidebarLabel" class="visually-hidden">Menu do Painel Master</div>
        <div class="d-flex justify-content-end px-3 pt-3 d-lg-none">
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" data-bs-target="#pmSidebarDrawer" aria-label="Fechar menu"></button>
        </div>
        <nav class="p-2 d-flex flex-column gap-1 overflow-y-auto flex-grow-1">
          <a class="pm-nav-link <?= $page === 'dashboard' ? 'active' : '' ?>" href="?page=dashboard"><i class="bx bx-grid-alt"></i><span>Painel</span></a>
          <a class="pm-nav-link <?= ($page === 'modules' || $page === 'module_screen' || $page === 'painel_expansion') ? 'active' : '' ?>" href="?page=modules" data-pm-tour="painel-nav-modulos"><i class="bx bx-extension"></i><span>Módulos</span></a>
          <a class="pm-nav-link <?= $page === 'installations' ? 'active' : '' ?>" href="?page=installations" data-pm-tour="painel-nav-ambientes"><i class="bx bx-server"></i><span>Ambientes</span></a>
          <?php if ($isAdmin): ?><a class="pm-nav-link <?= $page === 'workbench' ? 'active' : '' ?>" href="?page=workbench"><i class="bx bx-code-alt"></i><span>API, Banco &amp; Arquivos</span></a><?php endif; ?>
          <?php if ($isAdmin && financialControlEnabled($db)): ?><a class="pm-nav-link <?= $page === 'finance' ? 'active' : '' ?>" href="?page=finance"><i class="bx bx-wallet"></i><span>Financeiro</span></a><?php endif; ?>
          <?php if ($isAdmin): ?><a class="pm-nav-link <?= $page === 'backups' ? 'active' : '' ?>" href="?page=backups"><i class="bx bx-archive"></i><span>Backups</span></a><?php endif; ?>
          <?php if ($isAdmin || $isAuditor): ?><a class="pm-nav-link <?= $page === 'logs' ? 'active' : '' ?>" href="?page=logs"><i class="bx bx-shield-quarter"></i><span>Auditoria</span></a><?php endif; ?>
          <?php if ($isAdmin): ?><a class="pm-nav-link <?= $page === 'speedtest' ? 'active' : '' ?>" href="?page=speedtest"><i class="bx bx-tachometer"></i><span>Velocidade</span></a><?php endif; ?>
          <?php if ($isAdmin): ?><a class="pm-nav-link <?= $page === 'ddns' ? 'active' : '' ?>" href="?page=ddns" data-pm-tour="painel-nav-ddns"><i class="bx bx-globe"></i><span>DDNS</span></a><?php endif; ?>
          <hr class="border-secondary border-opacity-25 my-1" />
          <?php if ($isAdmin): ?><a class="pm-nav-link <?= $page === 'admin' ? 'active' : '' ?>" href="?page=admin" data-pm-tour="painel-nav-administracao"><i class="bx bx-slider-alt"></i><span>Administração</span></a><?php endif; ?>
          <?php if ($isSuperAdmin): ?><a class="pm-nav-link <?= $page === 'users' ? 'active' : '' ?>" href="?page=users"><i class="bx bx-group"></i><span>Usuários</span></a><?php endif; ?>
          <?php if ($isAdmin): ?><a class="pm-nav-link <?= $page === 'system' ? 'active' : '' ?>" href="?page=system"><i class="bx bx-cog"></i><span>Sistema e Banco</span></a><?php endif; ?>
          <a class="pm-nav-link <?= $page === 'conta' ? 'active' : '' ?>" href="?page=conta"><i class="bx bx-user-circle"></i><span>Minha conta</span></a>
          <a class="pm-nav-link <?= $page === 'docs' ? 'active' : '' ?>" href="?page=docs"><i class="bx bx-book-open"></i><span>Documentação</span></a>
        </nav>
      </div>
      <div class="p-3 border-top border-secondary border-opacity-25 small">
        <div class="fw-semibold text-white text-truncate"><?= h($currentUser['name']) ?></div>
        <div class="text-truncate mb-2 pm-fs-115 pm-cor-sidebar-muted"><?= h($currentUser['role']) ?> · Banco <?= h(strtoupper((string)($cfg['db_driver'] ?? 'sqlite'))) ?></div>
        <button type="button" id="pm-install-app" onclick="window.pmInstallApp&&window.pmInstallApp()" class="btn btn-sm btn-outline-success me-2"><i class="bx bx-download"></i> Instalar app</button>
        <div id="pm-install-status" class="small mt-2 pm-cor-sidebar-muted" role="status" aria-live="polite"></div>
        <a href="?action=logout" class="text-danger text-decoration-none fw-semibold d-inline-flex align-items-center gap-1">
          <i class="bx bx-log-out"></i> Sair
        </a>
      </div>
    </aside>
  </div>

  <div class="pm-main-col">
    <header class="pm-topbar navbar bg-body border-bottom sticky-top px-3 px-lg-4">
      <div class="d-flex align-items-center gap-2 min-w-0 flex-grow-1">
        <button class="btn btn-outline-secondary btn-sm d-lg-none d-inline-flex align-items-center justify-content-center flex-shrink-0" type="button" data-bs-toggle="offcanvas" data-bs-target="#pmSidebarDrawer" aria-controls="pmSidebarDrawer" aria-label="Abrir navegação">
          <i class="bx bx-menu fs-5"></i>
        </button>
        <a href="?page=dashboard" class="d-flex align-items-center gap-2 text-decoration-none text-body min-w-0" aria-label="Painel Master — início">
          <span class="pm-logo-badge"><i class="bx bx-layer"></i></span>
          <span class="min-w-0 lh-sm">
            <span class="fw-bold d-block text-truncate pm-fs-15">PAINEL Master</span>
            <span class="font-mono d-block text-truncate text-secondary pm-fs-11">v<?= h($painelVer) ?><span class="d-none d-sm-inline"> · Admin da base</span></span>
          </span>
        </a>
        <span class="text-secondary d-none d-md-inline ms-2">|</span>
        <span class="fw-semibold text-truncate d-none d-md-inline"><?= h($currentPageTitle) ?></span>
      </div>
      <span class="small text-secondary font-mono tabular-nums d-none d-sm-inline ms-2" id="pm-live-clock"><?= date('H:i:s') ?></span>
    </header>

    <main class="container-fluid py-4 px-3 px-lg-4 pm-main-wrap">
      <?php if ($flash && (string)($flash['scope'] ?? 'global') === 'global'): ?>
        <div class="alert <?= $flash['type'] === 'error' ? 'alert-danger' : ($flash['type'] === 'warning' ? 'alert-warning' : ($flash['type'] === 'info' ? 'alert-info' : 'alert-success')) ?> alert-dismissible fade show small" role="alert">
          <?= h($flash['message']) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
        </div>
      <?php endif; ?>

      <?php if ($isAdmin && telemetryConsent($db) === ''): ?>
        <div class="pm-telemetry-banner" role="region" aria-label="Telemetria anônima">
          <div class="fw-semibold small mb-1">Telemetria anônima (opcional)</div>
          <p class="small text-secondary mb-2">Se aceitar, o Painel avisa <strong>uma vez só</strong> que foi instalado: sistema operacional e versão dele, com o ID único da instalação p/ não contar duas vezes. <strong>Não</strong> envia URL, IP, empresa, usuários, clientes nem dados da base, e depois disso nada mais é enviado.</p>
          <form method="post" class="d-flex flex-wrap gap-2 m-0">
            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
            <input type="hidden" name="action" value="telemetry_consent" />
            <input type="hidden" name="return_page" value="<?= h(preg_match('/^[a-z_]{1,40}$/', $page) ? $page : 'dashboard') ?>" />
            <button class="btn btn-primary btn-sm fw-semibold" type="submit" name="consent" value="accept">Aceitar</button>
            <button class="btn btn-outline-secondary btn-sm" type="submit" name="consent" value="decline">Não, obrigado</button>
          </form>
        </div>
      <?php endif; ?>
      <?php if ($isAdmin && telemetryDue($db, $cfg)): ?>
        <script>
        // Aviso único de instalação em segundo plano (silencioso).
        (function(){
          var fd = new FormData();
          fd.append('csrf_token', <?= json_encode($_SESSION['csrf_token'] ?? '') ?>);
          fetch('index.php?page=telemetry_ping', {method: 'POST', credentials: 'same-origin', body: fd}).catch(function(){});
        })();
        </script>
      <?php endif; ?>

      <?php if ($page === 'dashboard'): ?>
        <div class="mb-4">
          <h1 class="h4 fw-bold mb-1">Painel</h1>
          <p class="small text-secondary mb-0">PAINEL Master v<?= h($painelVer) ?> · Pasta principal: <code><?= h($ftpBaseDir) ?></code> · Prefixo de tabelas na base: <code><?= h($maposTablePrefix) ?></code></p>
        </div>
        <?php $pmAlertas = painelAlertas($db, $cfg, $currentUser); ?>
        <?php if ($pmAlertas): ?>
          <div class="card border mb-4">
            <div class="card-header bg-transparent py-2 d-flex align-items-center gap-2">
              <h2 class="h6 fw-semibold mb-0"><i class="bx bx-bell me-1"></i>Precisa de atenção</h2>
              <span class="badge text-bg-warning"><?= count($pmAlertas) ?></span>
            </div>
            <div class="list-group list-group-flush">
              <?php foreach ($pmAlertas as $pmAlerta): ?>
                <div class="list-group-item d-flex flex-wrap align-items-center gap-2 py-2">
                  <span class="pm-dot <?= $pmAlerta['nivel'] === 'info' ? 'pm-dot-off' : 'pm-dot-warn' ?>"></span>
                  <span class="flex-grow-1 small"><strong><?= h($pmAlerta['titulo']) ?></strong> <span class="text-secondary"><?= h($pmAlerta['texto']) ?></span></span>
                  <a class="btn btn-outline-secondary btn-sm" href="<?= h($pmAlerta['url']) ?>"><?= h($pmAlerta['acao']) ?></a>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>
        <div class="row g-3 mb-4">
          <div class="col-6 col-lg-3"><div class="card border h-100"><div class="card-body"><div class="small text-secondary fw-semibold">Receita Mensal</div><div class="fs-5 fw-bold tabular-nums text-success mt-1"><?= h(formatBRL($mrrCents)) ?></div></div></div></div>
          <div class="col-6 col-lg-3"><div class="card border h-100"><div class="card-body"><div class="small text-secondary fw-semibold">Ambientes Conectados</div><div class="fs-5 fw-bold tabular-nums mt-1"><?= count($installations) ?></div></div></div></div>
          <div class="col-6 col-lg-3"><div class="card border h-100"><div class="card-body"><div class="small text-secondary fw-semibold">Módulos Instalados</div><div class="fs-5 fw-bold tabular-nums text-primary mt-1"><?= count($deployments) ?></div></div></div></div>
          <div class="col-6 col-lg-3"><div class="card border h-100"><div class="card-body"><div class="small text-secondary fw-semibold">Backups</div><div class="fs-5 fw-bold tabular-nums mt-1"><?= $backupsTotal ?></div></div></div></div>
        </div>

        <div class="card border mb-4">
          <div class="card-header bg-transparent d-flex flex-wrap align-items-center justify-content-between gap-2 py-3">
            <h2 class="h6 fw-semibold mb-0"><i class="bx bx-chip me-1 text-success"></i>Dados do Servidor</h2>
            <span class="small text-secondary font-mono"><?= h($serverInfo['server_time']) ?></span>
          </div>
          <div class="card-body">
            <div class="row g-3 small">
              <div class="col-6 col-md-3"><div class="text-secondary">Host / IP</div><div class="fw-semibold font-mono text-truncate"><?= h($serverInfo['hostname']) ?> · <?= h($serverInfo['server_ip']) ?></div></div>
              <div class="col-6 col-md-3"><div class="text-secondary">PHP / Servidor Web</div><div class="fw-semibold font-mono">PHP <?= h($serverInfo['php_version']) ?></div><div class="text-secondary text-truncate"><?= h($serverInfo['server_software']) ?></div></div>
              <div class="col-6 col-md-3"><div class="text-secondary">Memória / Limites</div><div class="fw-semibold font-mono"><?= h($serverInfo['memory_usage']) ?> / <?= h($serverInfo['memory_limit']) ?></div><div class="text-secondary">Upload: <?= h($serverInfo['upload_max']) ?></div></div>
              <div class="col-6 col-md-3"><div class="text-secondary">Disco / Storage</div><div class="fw-semibold font-mono"><?= h($serverInfo['disk_free']) ?> livres (<?= h((string)$serverInfo['disk_percent']) ?>% usado)</div><div class="<?= $serverInfo['storage_writable'] ? 'text-success' : 'text-danger' ?>"><?= $serverInfo['storage_writable'] ? 'Storage gravável' : 'Storage sem permissão' ?></div></div>
              <div class="col-12 col-md-6"><div class="text-secondary">Sistema Operacional</div><div class="fw-semibold"><?= h($serverInfo['os']) ?></div></div>
              <div class="col-12 col-md-6"><div class="text-secondary">Banco &amp; Extensões Ativas</div><div class="font-mono"><?= h($serverInfo['db_driver']) ?> · Prefixo <code><?= h($serverInfo['table_prefix']) ?></code> · <?= h(implode(', ', $serverInfo['extensions'])) ?></div></div>
            </div>
          </div>
        </div>

        <div class="card border">
          <div class="card-header bg-transparent d-flex flex-wrap align-items-center justify-content-between gap-2 py-3">
            <h2 class="h6 fw-semibold mb-0">Status de Conexão dos Módulos por Ambiente</h2>
            <form method="post" class="m-0">
              <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
              <input type="hidden" name="action" value="check_compatibility" />
              <button class="btn btn-outline-secondary btn-sm" type="submit"><i class="bx bx-refresh align-middle me-1"></i>Verificar Compatibilidade</button>
            </form>
          </div>
          <div class="card-body p-0">
            <?php if (empty($deployments)): ?>
              <div class="p-4 small text-secondary">Nenhum módulo instalado.</div>
            <?php else: ?>
              <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                  <thead><tr><th>Módulo</th><th>Ambiente</th><th>Versão</th><th>Conexão</th><th>Acesso</th></tr></thead>
                  <tbody>
                    <?php foreach ($deployments as $d): ?>
                      <?php
                        $cStatus = (string)($d['connection_status'] ?? ($d['status'] === 'active' ? 'connected' : 'disconnected'));
                        $depM = json_decode((string)($d['mod_manifest'] ?? '{}'), true) ?: [];
                        $depR = trim((string)($depM['maposRoute'] ?? ($depM['extraMenu']['route'] ?? '')));
                        $depOpenUrl = buildMaposModuleUrl((string)($d['inst_url'] ?? ''), $depR);
                      ?>
                      <tr>
                        <td class="fw-semibold"><?= h(moduleDisplayName($d)) ?></td>
                        <td><?= h($d['inst_name']) ?></td>
                        <td><code>v<?= h($d['installed_version']) ?></code></td>
                        <td>
                          <?php if ($cStatus === 'connected'): ?>
                            <span class="d-inline-flex align-items-center gap-2 fw-semibold text-success small"><span class="pm-dot pm-dot-ok"></span> Conectado</span>
                          <?php elseif ($cStatus === 'auto_disabled_incompatible'): ?>
                            <span class="d-inline-flex align-items-center gap-2 fw-semibold text-warning small"><span class="pm-dot pm-dot-warn"></span> Desativado (sem erro)</span>
                          <?php else: ?>
                            <span class="d-inline-flex align-items-center gap-2 fw-semibold text-secondary small"><span class="pm-dot pm-dot-off"></span> Desconectado</span>
                          <?php endif; ?>
                        </td>
                        <td>
                          <div class="d-flex flex-wrap gap-1">
                            <?php if ($depR !== ''): ?>
                              <a class="btn btn-primary btn-sm" href="?page=module_screen&amp;id=<?= (int)$d['module_id'] ?>&amp;inst=<?= (int)$d['installation_id'] ?>"><i class="bx bx-show me-1"></i>Ver no Painel</a>
                            <?php endif; ?>
                            <?php if ($depOpenUrl !== '' && $cStatus === 'connected'): ?>
                              <a class="btn btn-outline-success btn-sm" href="<?= h($depOpenUrl) ?>" target="_blank" rel="noopener noreferrer"><i class="bx bx-link-external"></i></a>
                            <?php endif; ?>
                          </div>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          </div>
        </div>

      <?php elseif ($page === 'modules'): ?>
        <?php $openConsoleId = (int)($_GET['open_console'] ?? 0); ?>
        <?php $orphanCatalog = $isAdmin ? catalogOrphanModules($db) : ['orphans' => [], 'protected' => [], 'associatedCount' => 0]; ?>
        <?php
          // Versao no Painel (catalogo) x instalada na base: divergencia
          // evidenciada no topo, no filtro e no card fechado.
          $pmCatalogVersionById = [];
          foreach ($modules as $pmModRow) $pmCatalogVersionById[(int)$pmModRow['id']] = (string)$pmModRow['version'];
          $pmDivergentDeps = array_values(array_filter($deployments, static fn(array $d): bool => isset($pmCatalogVersionById[(int)$d['module_id']]) && (string)$d['installed_version'] !== $pmCatalogVersionById[(int)$d['module_id']]));
          $pmConsoleOpen = false; // detalhe fica no console, fechado (1.0.1)
          // Leva em segundo plano (1.0.1): andamento/resultado ao
          // reabrir, console da leva (recentes no topo) e retomada.
          $pmJob = $isAdmin ? (installJobIncomplete() ?? installJobLatest()) : null;
          $pmJobDone = 0; $pmJobTotal = 0;
          if ($pmJob) {
            [$pmJobDone, $pmJobTotal] = installJobProgress($pmJob);
            if (($_SESSION['import_console_cleared_job'] ?? '') !== (string)$pmJob['id']) {
              $importConsole = array_slice(array_merge($importConsole, (array)($pmJob['log'] ?? [])), -40);
              if (($pmJob['status'] ?? '') !== 'done') $pmConsoleOpen = true;
            }
          }
        ?>
        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
          <h1 class="h4 fw-bold mb-0">Módulos</h1>
          <span class="badge text-bg-dark font-mono">CORE v<?= h($painelVer) ?></span>
          <?php if (!empty($pmDivergentDeps)): ?>
            <span class="badge text-bg-warning"><i class="bx bx-error-circle me-1"></i><?= count($pmDivergentDeps) ?> versão(ões) diferente(s) na base</span>
          <?php endif; ?>
        </div>

        <div id="pmImportFlash"><?= renderScopedFlash($flash, 'import') ?></div>
        <?php if (($flash['scope'] ?? '') === 'import' && ($flash['type'] ?? '') !== 'error'): ?>
          <script>setTimeout(function(){var f=document.getElementById('pmImportFlash');if(f)f.remove();},6000);</script>
        <?php endif; ?>
        <?php if ($pmJob && (($pmJob['status'] ?? '') !== 'done' || (($_SESSION['import_console_cleared_job'] ?? '') !== (string)$pmJob['id']))): ?>
          <?php $pmJobRunning = (($pmJob['status'] ?? '') !== 'done'); ?>
          <div class="alert <?= $pmJobRunning ? 'alert-info' : (($pmJob['result_type'] ?? '') === 'error' ? 'alert-danger' : (($pmJob['result_type'] ?? '') === 'warning' ? 'alert-warning' : 'alert-success')) ?> py-2 px-3 mb-3 small"
               id="pmInstallJobBanner" data-pm-job-status="<?= h((string)($pmJob['status'] ?? '')) ?>" data-pm-job-done="<?= (int)$pmJobDone ?>" data-pm-job-total="<?= (int)$pmJobTotal ?>" role="status">
            <div class="d-flex flex-wrap align-items-center gap-2">
              <span class="fw-semibold">
                <?php if ($pmJobRunning): ?>
                  <i class="bx bx-loader-alt bx-spin me-1"></i>Instalando em segundo plano: <?= (int)$pmJobDone ?> de <?= (int)$pmJobTotal ?>. Detalhes no console.
                <?php elseif (!empty($pmJob['has_error'])): ?>
                  <i class="bx bx-error-circle me-1"></i>Terminou com erro: <?= (int)$pmJobDone ?> de <?= (int)$pmJobTotal ?>. Detalhes no console.
                <?php elseif (($pmJob['result_type'] ?? '') === 'warning'): ?>
                  <i class="bx bx-check-circle me-1"></i>Instalado com avisos. Detalhes no console.
                <?php else: ?>
                  <i class="bx bx-check-circle me-1"></i>Instalado. Detalhes no console.
                <?php endif; ?>
              </span>
              <?php if (!$pmJobRunning && !empty($pmJob['has_error'])): ?>
                <form method="post" class="m-0 ms-auto">
                  <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                  <input type="hidden" name="action" value="resume_install_job" />
                  <input type="hidden" name="job_id" value="<?= h((string)$pmJob['id']) ?>" />
                  <button class="btn btn-sm btn-outline-dark" type="submit">Retomar o que faltou</button>
                </form>
              <?php endif; ?>
            </div>
            <?php if (!$pmJobRunning && empty($pmJob['has_error'])): ?>
              <script>setTimeout(function(){var b=document.getElementById('pmInstallJobBanner');if(b)b.remove();},6000);</script>
            <?php endif; ?>
            <?php if ($pmJobTotal > 0): ?>
              <div class="progress mt-2" style="height:6px" aria-hidden="true">
                <div class="progress-bar <?= $pmJobRunning ? 'progress-bar-striped progress-bar-animated' : '' ?>" style="width:<?= (int)round($pmJobDone * 100 / max(1, $pmJobTotal)) ?>%"></div>
              </div>
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <div class="pm-modules-toolbar" id="import-area" data-pm-tutorial-tela="painel-importar">
          <div class="card border">
            <div class="card-body py-2 d-flex flex-wrap align-items-center gap-2">
              <div class="input-group input-group-sm flex-grow-1 pm-min-260">
                <span class="input-group-text"><i class="bx bx-search"></i></span>
                <input type="search" class="form-control" id="pmModSearch" data-pm-tour="painel-busca" placeholder="Buscar módulo por nome, slug, categoria ou base…" aria-label="Buscar módulo" />
              </div>
              <select class="form-select form-select-sm w-auto" id="pmModFilter" aria-label="Filtrar módulos por estado">
                <option value="">Todos os estados</option>
                <option value="conectado">Conectados</option>
                <option value="disponivel">Disponíveis</option>
                <option value="erro">Com erro no console</option>
                <option value="divergente">Versão diferente na base</option>
              </select>
              <span class="small text-secondary text-nowrap" id="pmModCount" aria-live="polite"></span>
              <button type="button" class="btn btn-outline-secondary btn-sm text-nowrap" id="pmSegToggleAll"><i class="bx bx-expand-vertical me-1"></i>Expandir seções</button>
              <?php if ($isAdmin): ?>
                <form method="post" enctype="multipart/form-data" class="d-flex gap-2 flex-grow-1 pm-import-form">
                  <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                  <input type="hidden" name="action" value="import_zip" />
                  <input class="form-control form-control-sm flex-grow-1" type="file" name="module_zip[]" data-pm-tour="painel-importar-arquivo" accept=".zip" multiple required aria-label="Arquivos .zip para importar (Core, módulo ou pacote)" title="Core, módulo ou pacote .zip" />
                  <button class="btn btn-primary btn-sm text-nowrap px-3" type="submit" data-pm-tour="painel-importar-botao"><i class="bx bx-upload align-middle me-1"></i>Importar / Atualizar</button>
                </form>
              <?php endif; ?>
              <?php if (!empty($_SESSION['pending_base_updates'])): ?>
                <button type="button" class="btn btn-success btn-sm text-nowrap" data-bs-toggle="modal" data-bs-target="#baseUpdatesModal" data-pm-tour="painel-confirmar-bases"><i class="bx bx-check-shield me-1"></i>Confirmar nas bases (<?= count($_SESSION['pending_base_updates']) ?>)</button>
              <?php endif; ?>
              <?php if ($isAdmin): ?>
                <button type="button" class="btn btn-outline-danger btn-sm text-nowrap" data-bs-toggle="modal" data-bs-target="#orphanCleanupModal" title="Excluir do catálogo os módulos sem associação a nenhum módulo base">
                  <i class="bx bx-trash me-1"></i>Excluir módulos não associados (<?= count($orphanCatalog['orphans']) ?>)
                </button>
              <?php endif; ?>
            </div>
            <?php if ($isAdmin): ?>
              <div class="border-top">
                <div class="d-flex align-items-center gap-2 px-3 py-1 bg-dark text-light small">
                  <button class="btn btn-link btn-sm text-light text-decoration-none p-0 font-mono pm-console-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#pmImportConsoleBody" aria-expanded="<?= $pmConsoleOpen ? 'true' : 'false' ?>" aria-controls="pmImportConsoleBody" title="Ocultar / expandir o console">
                    <i class="bx bx-terminal me-1 text-success"></i>Console de Importação (<?= count($importConsole) ?>)<i class="bx bx-chevron-down ms-1"></i>
                  </button>
                  <?php if (!empty($importConsole)): ?>
                    <form method="post" class="m-0 ms-auto">
                      <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                      <input type="hidden" name="action" value="clear_import_console" />
                      <button class="btn btn-link btn-sm text-secondary text-decoration-none p-0 font-mono" type="submit">Limpar</button>
                    </form>
                  <?php endif; ?>
                </div>
                <div class="collapse <?= $pmConsoleOpen ? 'show' : '' ?>" id="pmImportConsoleBody">
                  <div class="p-3 bg-dark text-light font-mono pm-maxh-170 pm-fs-12">
                    <?php if (empty($importConsole)): ?>
                      <div class="text-secondary">Console pronto.</div>
                    <?php else: ?>
                      <?php foreach (array_reverse($importConsole) as $ic): ?>
                        <div class="mb-1">
                          <span class="text-secondary">[<?= h((string)($ic['at'] ?? '')) ?>]</span>
                          <span class="fw-bold <?= ($ic['level'] ?? '') === 'ERROR' ? 'text-danger' : (($ic['level'] ?? '') === 'OK' ? 'text-success' : (($ic['level'] ?? '') === 'WARN' ? 'text-warning' : 'text-info')) ?>">[<?= h((string)($ic['level'] ?? 'INFO')) ?>]</span>
                          <span><?= h((string)($ic['message'] ?? '')) ?></span>
                        </div>
                      <?php endforeach; ?>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <?php if ($isAdmin): ?>
          <!-- Limpeza do catálogo: lista exata + confirmação forte (docs/LIMPEZA-CATALOGO.md) -->
          <div class="modal fade" id="orphanCleanupModal" tabindex="-1" aria-labelledby="orphanCleanupTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
              <div class="modal-content">
                <div class="modal-header py-2">
                  <h2 class="modal-title h6 fw-bold" id="orphanCleanupTitle"><i class="bx bx-trash me-1 text-danger"></i>Excluir módulos não associados</h2>
                  <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <?php if (empty($orphanCatalog['orphans'])): ?>
                  <div class="modal-body py-3">
                    <p class="small mb-1">Nenhum módulo sem associação.</p>
                  </div>
                  <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Fechar</button>
                  </div>
                <?php else: ?>
                  <form method="post" class="m-0">
                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                    <input type="hidden" name="action" value="delete_orphan_modules" />
                    <?php foreach ($orphanCatalog['orphans'] as $orphan): ?>
                      <input type="hidden" name="module_ids[]" value="<?= (int)$orphan['id'] ?>" />
                    <?php endforeach; ?>
                    <div class="modal-body py-3">
                      <p class="small mb-2">Excluir do catálogo <strong><?= count($orphanCatalog['orphans']) ?> módulo(s)</strong>:</p>
                      <ul class="list-group list-group-flush border rounded mb-2 pm-scroll-38vh">
                        <?php foreach ($orphanCatalog['orphans'] as $orphan): ?>
                          <li class="list-group-item d-flex flex-wrap align-items-center gap-2 py-2 px-3">
                            <span class="fw-semibold small text-break"><?= h(moduleDisplayName($orphan)) ?></span>
                            <span class="badge text-bg-secondary">v<?= h((string)$orphan['version']) ?></span>
                            <code class="small text-break"><?= h((string)$orphan['slug']) ?></code>
                            <span class="small text-secondary ms-auto text-nowrap"><?= h((string)($orphan['category'] ?? '')) ?></span>
                          </li>
                        <?php endforeach; ?>
                      </ul>
                      <p class="small text-secondary mb-2">Backup prévio em <code>storage/modules/.backups/</code>. Associados e protegidos não são tocados.</p>
                      <?php if (!empty($orphanCatalog['protected'])): ?>
                        <details class="small mb-2">
                          <summary class="text-secondary pm-cursor-pointer">Protegidos (<?= count($orphanCatalog['protected']) ?>)</summary>
                          <ul class="mb-0 mt-1 ps-3">
                            <?php foreach ($orphanCatalog['protected'] as $prot): ?>
                              <li><?= h(moduleDisplayName($prot)) ?> <code><?= h((string)$prot['slug']) ?></code> v<?= h((string)$prot['version']) ?> — <?= h((string)$prot['_reason']) ?></li>
                            <?php endforeach; ?>
                          </ul>
                        </details>
                      <?php endif; ?>
                      <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="orphanCleanupAware" name="confirm_aware" value="1" required />
                        <label class="form-check-label small" for="orphanCleanupAware">Confirmo a exclusão dos <?= count($orphanCatalog['orphans']) ?> módulo(s) acima.</label>
                      </div>
                      <label class="form-label small mb-1" for="orphanCleanupText">Digite <strong>EXCLUIR</strong> para confirmar:</label>
                      <input class="form-control form-control-sm" id="orphanCleanupText" name="confirm_text" pattern="EXCLUIR" required autocomplete="off" placeholder="EXCLUIR" aria-label="Digite EXCLUIR para confirmar" />
                    </div>
                    <div class="modal-footer py-2">
                      <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                      <button type="submit" class="btn btn-danger btn-sm"><i class="bx bx-trash me-1"></i>Excluir <?= count($orphanCatalog['orphans']) ?> módulo(s)</button>
                    </div>
                  </form>
                <?php endif; ?>
              </div>
            </div>
          </div>

        <?php endif; ?>

        <?php if (empty($modules)): ?>
          <div class="card border"><div class="card-body small text-secondary">Nenhum módulo importado.</div></div>
        <?php else: ?>
          <?php
            // Modulos DENTRO do card da base (guia, item 34): cada
            // instalacao/base e um card expansivel com (a) subcard de
            // informacoes da base (tambem expansivel) e (b) os modulos
            // dela. Modulo em mais de uma base: card completo so na base
            // principal (menor id de instalacao) e linha de referencia
            // nas demais — duplicar o card duplicaria ids (mod-<id>,
            // gaveta, abas, modais) e quebraria ancora/flash/modal.
            // Integradores ficam em "Integrações" e extras sem base em
            // "Catálogo", fora dos cards de base.
            $moduleTierOf = static function (array $mm): string {
                $manifest = json_decode((string)($mm['manifest_json'] ?? '{}'), true) ?: [];
                $tier = strtolower((string)($manifest['moduleTier'] ?? ''));
                if ($tier === 'integrador' || $tier === 'extra') return $tier;
                return in_array((string)($mm['category'] ?? ''), ['Core / APIv2', 'Pagamentos', 'E-commerce', 'Marketplace', 'Fiscal', 'Comunicação'], true) ? 'integrador' : 'extra';
            };
            $depsByModule = [];
            foreach ($deployments as $d) $depsByModule[(int)$d['module_id']][] = $d;
            $knownInstIds = [];
            foreach ($installations as $inst) $knownInstIds[(int)$inst['id']] = true;
            $baseSegments = [];
            foreach ($installations as $inst) {
                $baseSegments[(int)$inst['id']] = ['type' => 'base', 'inst' => $inst, 'modules' => [], 'refs' => []];
            }
            $integrationModules = [];
            $catalogModules = [];
            $painelExpansionModules = [];
            $sortedModules = $modules;
            usort($sortedModules, static fn($a, $b) => strcmp(moduleDisplayName($a), moduleDisplayName($b)));
            foreach ($sortedModules as $mm) {
                if (moduleTargetIsPainel($mm)) { $painelExpansionModules[] = $mm; continue; }
                if ($moduleTierOf($mm) === 'integrador') { $integrationModules[] = $mm; continue; }
                $mmDeps = array_values(array_filter($depsByModule[(int)$mm['id']] ?? [], static fn(array $d): bool => isset($knownInstIds[(int)$d['installation_id']])));
                if (empty($mmDeps)) { $catalogModules[] = $mm; continue; }
                usort($mmDeps, static fn($a, $b) => (int)$a['installation_id'] <=> (int)$b['installation_id']);
                $principalInstId = (int)$mmDeps[0]['installation_id'];
                $baseSegments[$principalInstId]['modules'][] = $mm;
                foreach (array_slice($mmDeps, 1) as $refDep) {
                    $baseSegments[(int)$refDep['installation_id']]['refs'][] = ['module' => $mm, 'dep' => $refDep, 'principalInstId' => $principalInstId];
                }
            }
            $moduleSegments = array_values($baseSegments);
            $moduleSegments[] = ['type' => 'section', 'title' => 'Expansões do Painel', 'modules' => $painelExpansionModules, 'refs' => []];
            $moduleSegments[] = ['type' => 'section', 'title' => 'Integrações', 'modules' => $integrationModules, 'refs' => []];
            $moduleSegments[] = ['type' => 'section', 'title' => 'Catálogo', 'modules' => $catalogModules, 'refs' => []];
          ?>
          <div class="d-flex flex-column gap-3" id="pmModuleSegments">
            <div class="small text-secondary d-none" id="pmModEmpty">Nenhum módulo encontrado para a busca/filtro. <button type="button" class="btn btn-link btn-sm p-0 align-baseline" id="pmModClear">Limpar busca</button></div>
            <?php foreach ($moduleSegments as $segment): ?>
              <?php if ($segment['type'] === 'base'): ?>
                <?php
                  $segInst = $segment['inst'];
                  $segInstId = (int)$segInst['id'];
                  $segDeps = array_values(array_filter($deployments, static fn(array $d): bool => (int)$d['installation_id'] === $segInstId));
                  $segConnected = count(array_filter($segDeps, static fn(array $d): bool => ($d['connection_status'] ?? '') === 'connected'));
                  $segActiveKeys = 0;
                  foreach ($moduleKeysByPair as $pairKey => $mkRow) {
                      if (str_starts_with((string)$pairKey, $segInstId . '|') && !empty($mkRow['active'])) $segActiveKeys++;
                  }
                  $segConnections = baseModuleConnections($segInst, $segDeps, $segActiveKeys);
                  $segLastBackup = '';
                  foreach ($segDeps as $sd) { if (!empty($sd['last_backup_uid'])) { $segLastBackup = (string)$sd['last_backup_uid']; break; } }
                  $segModuleCount = count($segment['modules']) + count($segment['refs']);
                  $segDivergent = count(array_filter($pmDivergentDeps, static fn(array $d): bool => (int)$d['installation_id'] === $segInstId));
                  $segCredential = !empty($segInst['api_token_enc']) ? 'token da API configurado' : (!empty($segInst['mapos_login_email']) ? 'login salvo (token renovável pelo Core)' : 'sem credencial da API');
                ?>
                <div class="card border" id="base-<?= $segInstId ?>" data-pm-segmento data-pm-collapse="#baseBody-<?= $segInstId ?>">
                  <div class="card-header bg-transparent d-flex flex-wrap align-items-center gap-2 py-3">
                    <span class="badge text-bg-dark">Módulo Base: <?= h(basePluginLabel($segInst)) ?></span>
                    <h2 class="h6 fw-bold mb-0 min-w-0"><button class="btn btn-link p-0 fw-bold text-decoration-none text-reset text-start" type="button" data-bs-toggle="collapse" data-bs-target="#baseBody-<?= $segInstId ?>" aria-expanded="false" title="Clique para expandir ou recolher a base e seus módulos"><?= h($segInst['name']) ?> <i class="bx bx-chevron-down align-middle"></i></button></h2>
                    <code>v<?= h($segInst['mapos_version']) ?></code>
                    <span class="badge text-bg-secondary"><?= $segModuleCount ?> módulo(s)</span>
                    <span class="small text-secondary"><?= $segConnected ?> conectado(s)</span>
                    <?php if ($segDivergent > 0): ?><span class="badge text-bg-warning"><i class="bx bx-error-circle me-1"></i><?= $segDivergent ?> versão(ões) diferente(s)</span><?php endif; ?>
                    <button class="pm-card-chevron ms-auto" type="button" data-bs-toggle="collapse" data-bs-target="#baseBody-<?= $segInstId ?>" aria-expanded="false" aria-label="Expandir ou recolher a base" title="Expandir / recolher"><i class="bx bx-chevron-down"></i></button>
                  </div>
                  <div class="collapse" id="baseBody-<?= $segInstId ?>">
                    <div class="card-body d-flex flex-column gap-3">
                      <!-- Subcard: informacoes da base (expansivel) -->
                      <div class="card border bg-body-tertiary" id="baseInfoCard-<?= $segInstId ?>">
                        <div class="card-body py-2">
                          <div class="d-flex flex-wrap align-items-center gap-2">
                            <h3 class="h6 fw-semibold mb-0"><button class="btn btn-link p-0 fw-semibold text-decoration-none text-reset" type="button" data-bs-toggle="collapse" data-bs-target="#baseInfo-<?= $segInstId ?>" aria-expanded="false" title="Clique para expandir as informações da base"><i class="bx bx-info-circle me-1 text-success"></i>Informações da base <i class="bx bx-chevron-down align-middle"></i></button></h3>
                            <span class="small text-secondary">Base v<?= h($segInst['mapos_version']) ?> · Core v<?= h($painelVer) ?></span>
                            <button class="pm-card-chevron ms-auto" type="button" data-bs-toggle="collapse" data-bs-target="#baseInfo-<?= $segInstId ?>" aria-expanded="false" aria-label="Expandir ou ocultar informações da base" title="Expandir / ocultar"><i class="bx bx-chevron-down"></i></button>
                          </div>
                          <div class="collapse" id="baseInfo-<?= $segInstId ?>">
                          <div class="d-flex flex-wrap gap-1 mt-2" aria-label="Conexões possíveis do módulo base">
                            <?php foreach ($segConnections as $conn): ?>
                              <span class="badge <?= !empty($conn['active']) ? 'text-bg-success' : 'text-bg-secondary' ?>" title="<?= h((string)$conn['description'] . ' — ' . (string)$conn['detail']) ?>"><?= !empty($conn['active']) ? '●' : '○' ?> <?= h((string)$conn['label']) ?><?= !empty($conn['active']) ? ' ativa' : ' inativa' ?></span>
                            <?php endforeach; ?>
                          </div>
                            <div class="row g-2 small mt-1">
                              <div class="col-12 col-md-6"><span class="text-secondary">Versões:</span> base <strong>v<?= h($segInst['mapos_version']) ?></strong> · Painel (Core) <strong>v<?= h($painelVer) ?></strong> · estado <strong><?= h((string)($segInst['status'] ?? '')) ?></strong></div>
                              <div class="col-12 col-md-6"><span class="text-secondary">Credencial:</span> <?= h($segCredential) ?> · chaves de módulo ativas: <strong><?= $segActiveKeys ?></strong></div>
                              <div class="col-12 col-md-6"><span class="text-secondary">URL:</span> <code class="text-break"><?= h($segInst['url']) ?></code></div>
                              <div class="col-12 col-md-6"><span class="text-secondary">Rota da API:</span> <code class="text-break"><?= h((string)($segInst['api_docs_path'] ?: '/api/docs/openapi.json')) ?></code></div>
                              <div class="col-12 col-md-6"><span class="text-secondary">Caminho no servidor:</span> <code class="text-break"><?= h((string)($segInst['mapos_root_path'] ?: '—')) ?></code></div>
                              <div class="col-12 col-md-6"><span class="text-secondary">Backup mais recente:</span> <?= $segLastBackup !== '' ? h($segLastBackup) : '—' ?></div>
                              <div class="col-12">
                                <span class="text-secondary">Último teste:</span>
                                <?php if (!empty($segInst['last_test_message'])): ?>
                                  <span class="<?= in_array((string)($segInst['last_test_status'] ?? ''), ['ok', 'online'], true) ? 'text-success' : 'text-warning' ?>"><?= h((string)$segInst['last_test_message']) ?><?= !empty($segInst['last_tested_at']) ? ' (' . h((string)$segInst['last_tested_at']) . ')' : '' ?></span>
                                <?php else: ?>—<?php endif; ?>
                              </div>
                              <div class="col-12 text-secondary">
                                <?php foreach ($segConnections as $conn): ?>
                                  <span class="<?= !empty($conn['active']) ? 'text-success' : 'text-secondary' ?>"><?= h((string)$conn['label']) ?>: <?= h((string)$conn['detail']) ?></span><?= $conn !== end($segConnections) ? ' · ' : '' ?>
                                <?php endforeach; ?>
                              </div>
                              <?php if ($isAdmin): ?>
                                <div class="col-12 d-flex flex-wrap gap-2">
                                  <a class="btn btn-outline-secondary btn-sm" href="index.php?page=installations&amp;edit=<?= $segInstId ?>"><i class="bx bx-edit me-1"></i>Editar conexão em Ambientes</a>
                                  <a class="btn btn-outline-danger btn-sm" href="index.php?page=workbench&amp;tab=fabrica&amp;inst_id=<?= $segInstId ?>" title="Restaurar em lote os arquivos da base alterados pelos módulos, com backup prévio"><i class="bx bx-reset me-1"></i>Modo de fábrica (restaurar arquivos)</a>
                                </div>
                              <?php endif; ?>
                            </div>
                          </div>
                        </div>
                      </div>
                      <!-- Modulos desta base -->
                      <div class="pm-modulos-grade" aria-label="Módulos de <?= h($segInst['name']) ?>">
              <?php else: ?>
                <?php $segSlug = 'seg-' . preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $segment['title']) ?: $segment['title'])); ?>
                <div data-pm-segmento data-pm-collapse="#<?= h($segSlug) ?>Body">
                  <div class="d-flex align-items-center gap-2 mt-2 pm-seg-header" data-bs-toggle="collapse" data-bs-target="#<?= h($segSlug) ?>Body" aria-expanded="false" role="button" title="Clique para expandir ou recolher a seção">
                    <h2 class="h6 fw-bold mb-0"><i class="bx bx-layer me-1 text-success"></i><?= h($segment['title']) ?></h2>
                    <span class="badge text-bg-secondary"><?= count($segment['modules']) ?></span>
                    <span class="flex-grow-1 border-top"></span>
                    <button class="pm-card-chevron" type="button" data-bs-toggle="collapse" data-bs-target="#<?= h($segSlug) ?>Body" aria-expanded="false" aria-label="Expandir ou recolher <?= h($segment['title']) ?>"><i class="bx bx-chevron-down"></i></button>
                  </div>
                  <div class="collapse" id="<?= h($segSlug) ?>Body">
                  <div class="pm-modulos-grade">
              <?php endif; ?>
              <?php foreach ($segment['modules'] as $m): ?>
              <?php
                $mid = (int)$m['id'];
                $mc = (string)($m['connection_status'] ?? ($m['status'] === 'installed' ? 'connected' : 'disconnected'));
                $mManifest = json_decode((string)($m['manifest_json'] ?? '{}'), true) ?: [];
                $mTier = strtolower((string)($mManifest['moduleTier'] ?? ''));
                if ($mTier !== 'integrador' && $mTier !== 'extra') {
                    $mTier = in_array((string)$m['category'], ['Core / APIv2', 'Pagamentos', 'E-commerce', 'Marketplace', 'Fiscal', 'Comunicação'], true) ? 'integrador' : 'extra';
                }
                $mRoute = trim((string)($mManifest['maposRoute'] ?? ($mManifest['extraMenu']['route'] ?? '')));
                $mMenuLabel = moduleMenuLabel($m, $mManifest);
                // Linha do modulo (manifest_json + readme_md): passar o manifesto
                // decodificado fazia README/tela chegarem vazios (avisos falsos).
                $mCompat = evaluatePhpModuleCompatibility($m);
                $mConsole = json_decode((string)($m['console_json'] ?? '[]'), true);
                if (!is_array($mConsole)) $mConsole = [];
                $mCfgSchema = is_array($mManifest['configSchema'] ?? null) ? $mManifest['configSchema'] : [];
                $mCfgVals = json_decode((string)($m['config_json'] ?? '{}'), true);
                if (!is_array($mCfgVals)) $mCfgVals = [];
                $modDeps = array_values(array_filter($deployments, static fn(array $d): bool => (int)$d['module_id'] === $mid));
                $activeDeps = array_values(array_filter($modDeps, static fn(array $d): bool => ($d['connection_status'] ?? '') === 'connected' || ($d['status'] ?? '') === 'active'));
                $activeDepByInst = [];
                foreach ($activeDeps as $ad) {
                    $activeDepByInst[(int)$ad['installation_id']] = $ad;
                }
                $activeDep = $activeDeps[0] ?? null;
                $directOpenUrl = $activeDep && $mRoute !== '' ? buildMaposModuleUrl((string)($activeDep['inst_url'] ?? ''), $mRoute) : '';
                $showConsoleTab = ($openConsoleId === $mid);
                $activeCount = count($activeDeps);
                $mDisplayName = moduleDisplayName($m);
                $mCustomName = trim((string)($m['display_name'] ?? ''));
                $reqSlugs = moduleRequiredSlugs($m);
                $reqNames = array_map(static function (string $reqSlug) use ($modules): string {
                    foreach ($modules as $candidate) {
                        if ((string)$candidate['slug'] === $reqSlug) return moduleDisplayName($candidate);
                    }
                    return formatModuleDisplayName('', $reqSlug);
                }, $reqSlugs);
                // Versao divergente: catalogo (Painel) x instalada na base.
                $mDivergentDeps = array_values(array_filter($modDeps, static fn(array $d): bool => (string)$d['installed_version'] !== (string)$m['version']));
                // Console so aparece no card recolhido quando ha erro.
                $mConsoleHasError = false;
                foreach (array_slice($mConsole, -5) as $ce) {
                    if (($ce['level'] ?? '') === 'ERROR') { $mConsoleHasError = true; break; }
                }
              ?>
              <div class="card border<?= !empty($mDivergentDeps) ? ' pm-versao-divergente' : '' ?>" id="mod-<?= $mid ?>" data-pm-modulo data-divergente="<?= !empty($mDivergentDeps) ? '1' : '0' ?>" data-estado="<?= $mConsoleHasError ? 'erro' : ($mc === 'connected' || moduleTargetIsPainel($m) ? 'conectado' : 'disponivel') ?>" data-busca="<?= h(strtolower($mDisplayName . ' ' . (string)$m['slug'] . ' ' . (string)$m['category'] . ' ' . implode(' ', array_map(static fn(array $d): string => (string)$d['inst_name'], $modDeps)))) ?>">
                <div class="card-body">
                  <?= renderScopedFlash($flash, 'module_' . $mid) ?>
                  <div class="d-flex flex-column align-items-stretch gap-2">
                    <div class="min-w-0 flex-grow-1">
                      <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <h3 class="h6 fw-bold mb-0"><button class="btn btn-link p-0 fw-bold text-decoration-none text-reset" type="button" data-bs-toggle="collapse" data-bs-target="#modDrawer-<?= $mid ?>" aria-expanded="false" title="Clique para expandir os detalhes"><?= h($mDisplayName) ?> <i class="bx bx-chevron-down align-middle"></i></button></h3>
                        <code title="Versão no Painel">v<?= h($m['version']) ?></code>
                        <?php foreach ($mDivergentDeps as $divDep): ?>
                          <span class="badge text-bg-warning" title="Versão instalada na base diferente da versão no Painel"><i class="bx bx-error-circle me-1"></i><?= h((string)$divDep['inst_name']) ?>: v<?= h((string)$divDep['installed_version']) ?> na base</span>
                        <?php endforeach; ?>
                        <?php if (moduleTargetIsPainel($m)): ?>
                          <span class="d-inline-flex align-items-center gap-1 fw-semibold text-success small"><span class="pm-dot pm-dot-ok"></span> No Painel</span>
                        <?php elseif ($mc === 'connected'): ?>
                          <span class="d-inline-flex align-items-center gap-1 fw-semibold text-success small"><span class="pm-dot pm-dot-ok"></span> Conectado</span>
                        <?php elseif ($mc === 'auto_disabled_incompatible'): ?>
                          <span class="d-inline-flex align-items-center gap-1 fw-semibold text-warning small"><span class="pm-dot pm-dot-warn"></span> Desativado auto</span>
                        <?php else: ?>
                          <span class="d-inline-flex align-items-center gap-1 fw-semibold text-secondary small"><span class="pm-dot pm-dot-off"></span> Disponível</span>
                        <?php endif; ?>
                      </div>
                      <!-- Recolhido: so o basico (nome, versao, estado, base
                           resumida, acoes). Descricao/rota/vinculo/tier na gaveta. -->
                      <div class="small text-secondary">
                        <i class="bx bx-link-alt text-success me-1"></i>
                        <?php if (moduleTargetIsPainel($m)): ?>
                          Expansão do Painel — sem base associada
                        <?php elseif ($activeCount === 0): ?>
                          Sem base associada
                        <?php else: ?>
                          Base: <strong class="text-body"><?= h(implode(', ', array_map(static fn(array $d): string => (string)$d['inst_name'], array_slice($activeDeps, 0, 2)))) ?></strong><?php if ($activeCount > 2): ?> <span class="text-success fw-semibold">+<?= $activeCount - 2 ?></span><?php endif; ?>
                        <?php endif; ?>
                      </div>

                    </div>

                    <div class="d-flex flex-wrap gap-2 mt-1">
                      <?php if (moduleTargetIsPainel($m)): ?>
                        <a class="btn btn-primary btn-sm text-nowrap" href="?page=painel_expansion&amp;slug=<?= h(urlencode((string)$m['slug'])) ?>">
                          <i class="bx bx-window-open me-1"></i>Abrir expansão
                        </a>
                      <?php elseif ($isAdmin): ?>
                        <button class="btn btn-primary btn-sm text-nowrap" type="button" data-bs-toggle="modal" data-bs-target="#assocModal-<?= $mid ?>">
                          <i class="bx bx-download me-1"></i>Instalar / Associar (<?= $activeCount ?>)
                        </button>
                      <?php endif; ?>
                      <?php if ($mRoute !== ''): ?>
                        <a class="btn btn-outline-primary btn-sm text-nowrap" href="?page=module_screen&amp;id=<?= $mid ?><?= $activeDep ? '&amp;inst=' . (int)$activeDep['installation_id'] : '' ?>">
                          <i class="bx bx-window-open me-1"></i>Ver no Painel
                        </a>
                      <?php endif; ?>
                      <?php if ($directOpenUrl !== ''): ?>
                        <a class="btn btn-outline-success btn-sm text-nowrap" href="<?= h($directOpenUrl) ?>" target="_blank" rel="noopener noreferrer">
                          <i class="bx bx-link-external me-1"></i>Abrir na base
                        </a>
                      <?php endif; ?>
                      <?php if ($mConsoleHasError): ?>
                        <button class="btn btn-outline-danger btn-sm text-nowrap" type="button" data-bs-toggle="collapse" data-bs-target="#modDrawer-<?= $mid ?>" aria-expanded="false">
                          <i class="bx bx-terminal me-1"></i>Console (erro)
                        </button>
                      <?php endif; ?>
                    </div>
                  </div>

                  <div class="d-flex justify-content-center mt-1">
                    <button class="pm-card-chevron" type="button" data-bs-toggle="collapse" data-bs-target="#modDrawer-<?= $mid ?>" aria-expanded="false" aria-label="Expandir ou ocultar detalhes do módulo" title="Expandir / ocultar">
                      <i class="bx bx-chevron-down"></i>
                    </button>
                  </div>

                  <!-- Gaveta colapsável de Detalhes / Configurações / Docs / Console -->
                  <div class="collapse mt-3 pt-3 border-top" id="modDrawer-<?= $mid ?>">
                    <div class="small mb-3">
                      <span class="badge <?= $mTier === 'integrador' ? 'text-bg-primary' : 'text-bg-secondary' ?> me-1"><?= $mTier === 'integrador' ? 'Integrador' : 'Extra' ?></span>
                      <?php if ($isAdmin): ?><button class="btn btn-outline-secondary btn-sm py-0" type="button" data-bs-toggle="modal" data-bs-target="#renameModal-<?= $mid ?>"><i class="bx bx-pencil me-1"></i>Renomear</button><?php endif; ?>
                      <?php if ($mCustomName !== ''): ?>
                        <span class="text-secondary">Nome personalizado; original do manifesto: <strong><?= h(formatModuleDisplayName((string)$m['name'], (string)$m['slug'])) ?></strong></span>
                      <?php endif; ?>
                      <?php if (!empty($reqSlugs)): ?>
                        <span class="text-secondary"><i class="bx bx-git-branch text-warning ms-1 me-1"></i>Depende de: <strong><?= h(implode(', ', $reqNames)) ?></strong></span>
                      <?php endif; ?>
                      <?php if ($mRoute !== ''): ?>
                        <span class="text-secondary ms-1">Rota: <code>/index.php/<?= h(ltrim((string)preg_replace('#^/?index\.php/#i', '', ltrim($mRoute, '/')), '/')) ?></code></span>
                      <?php endif; ?>
                      <?php if (trim((string)$m['description']) !== ''): ?>
                      <?php endif; ?>
                    </div>
                    <ul class="nav nav-tabs small mb-3" role="tablist">
                      <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-integ-<?= $mid ?>" type="button">Integração com a base (<?= count($modDeps) ?>)</button></li>
                      <li class="nav-item"><button class="nav-link <?= $showConsoleTab ? 'active' : '' ?>" data-bs-toggle="tab" data-bs-target="#tab-log-<?= $mid ?>" type="button">Console (<?= count($mConsole) ?>)</button></li>
                      <li class="nav-item"><button class="nav-link <?= !$showConsoleTab ? 'active' : '' ?>" data-bs-toggle="tab" data-bs-target="#tab-compat-<?= $mid ?>" type="button">Compatibilidade</button></li>
                      <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-cfg-<?= $mid ?>" type="button">Configurações (<?= count($mCfgSchema) ?>)</button></li>
                      <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-doc-<?= $mid ?>" type="button">Documentação</button></li>
                      <?php if ($isAdmin): ?><li class="nav-item"><button class="nav-link text-danger" data-bs-toggle="tab" data-bs-target="#tab-uninstall-<?= $mid ?>" type="button">Desinstalar</button></li><?php endif; ?>
                    </ul>

                    <div class="tab-content small">
                      <div class="tab-pane fade" id="tab-integ-<?= $mid ?>">
                      <?php if (!empty($modDeps)): ?>
                        <div class="mt-2 small">
                          <div class="fw-semibold text-secondary mb-1"><i class="bx bx-plug me-1"></i>Integração com o módulo base</div>
                          <?php foreach ($modDeps as $dep): ?>
                            <?php
                              $depConn = (string)($dep['connection_status'] ?? '');
                              $depKey = $moduleKeysByPair[(int)$dep['installation_id'] . '|' . (string)$m['slug']] ?? null;
                              $depKeyLabel = !$depKey ? 'sem chave emitida' : (!empty($depKey['active']) ? 'chave ativa' . (!empty($depKey['last_used_at']) ? ' · último uso ' . $depKey['last_used_at'] : ' · ainda não usada') . ((($depKey['last_auth_mode'] ?? '') === 'legado') ? ' · autenticação legada (atualize o módulo para assinar)' : ((($depKey['last_auth_mode'] ?? '') === 'hmac') ? ' · autenticação assinada' : '')) : 'chave revogada');
                            ?>
                            <div class="d-flex flex-wrap align-items-center gap-2 py-1 border-top">
                              <span class="badge text-bg-dark">Base: <?= h(basePluginLabel($dep)) ?></span>
                              <strong><?= h((string)$dep['inst_name']) ?></strong>
                              <span class="text-secondary">Base v<?= h((string)($dep['inst_mapos_version'] ?? '')) ?> · módulo instalado v<?= h((string)$dep['installed_version']) ?></span>
                              <?php if ((string)$dep['installed_version'] !== (string)$m['version']): ?><span class="badge text-bg-warning"><i class="bx bx-error-circle me-1"></i>no Painel: v<?= h((string)$m['version']) ?></span><?php endif; ?>
                              <?php if ($depConn === 'connected'): ?>
                                <span class="fw-semibold text-success"><span class="pm-dot pm-dot-ok"></span> Integração confirmada</span>
                              <?php elseif ($depConn === 'auto_disabled_incompatible'): ?>
                                <span class="fw-semibold text-warning"><span class="pm-dot pm-dot-warn"></span> Desativado por incompatibilidade</span>
                              <?php else: ?>
                                <span class="fw-semibold text-secondary"><span class="pm-dot pm-dot-off"></span> Desconectado</span>
                              <?php endif; ?>
                              <span class="text-secondary">API: <?= !empty($dep['inst_has_api_token']) ? 'token configurado' : (!empty($dep['inst_has_mapos_login']) ? 'login salvo (token renovável)' : 'sem credencial') ?> · Chave do módulo: <?= h($depKeyLabel) ?></span>
                              <span class="text-secondary">Backup: <?= !empty($dep['last_backup_uid']) ? h((string)$dep['last_backup_uid']) : '—' ?> · Atualizado: <?= h((string)($dep['updated_at'] ?? '')) ?></span>
                              <?php
                                // Verificação real de implantação: arquivo na base x pacote (SHA-256).
                                $depRoot = resolveEffectiveMaposRoot((string)($dep['inst_root_path'] ?? ''));
                                $depVerify = $depRoot ? verifyModuleFilesOnBase((string)$m['slug'], $depRoot) : null;
                              ?>
                              <?php if ($depVerify && $depVerify['total'] > 0 && $depVerify['ok']): ?>
                                <span class="fw-semibold text-success">Arquivos na base conferem com o pacote v<?= h((string)$m['version']) ?> (<?= (int)$depVerify['total'] ?> arquivos, fingerprint <?= h($depVerify['fingerprint']) ?>) · último deploy: <?= h((string)($dep['updated_at'] ?? '—')) ?></span>
                              <?php elseif ($depVerify && $depVerify['total'] > 0): ?>
                                <span class="fw-semibold text-danger">⚠ Arquivos na base DIVERGEM do pacote v<?= h((string)$m['version']) ?>: <?= h(implode(', ', array_slice(array_merge($depVerify['divergentes'], $depVerify['ausentes']), 0, 6))) ?> — layout pode estar velho; atualize/reimplante pelo modal ou Instalar/Associar.</span>
                              <?php else: ?>
                                <span class="fw-semibold text-danger">⚠ NÃO foi possível conferir os arquivos na base (raiz não localizada ou pacote sem arquivos) — layout pode estar velho; confira o caminho da base e reimplante pelo modal (Aplicar nas bases marcadas).</span>
                              <?php endif; ?>
                              <?php if (!empty($dep['compatibility_note'])): ?>
                                <span class="text-secondary"><?= h((string)$dep['compatibility_note']) ?></span>
                              <?php endif; ?>
                              <?php if ($depConn !== 'connected'): ?>
                                <?php $depTreatment = integrationErrorTreatment($depConn === 'auto_disabled_incompatible' ? 'MODULE_INCOMPATIBLE' : 'MODULE_DISCONNECTED'); ?>
                                <span class="text-warning">Tratativa: <?= h((string)$depTreatment['action']) ?></span>
                              <?php endif; ?>
                              <?php if (!empty($dep['inst_last_test_message'])): ?>
                                <span class="<?= ($dep['inst_last_test_status'] ?? '') === 'online' || ($dep['inst_last_test_status'] ?? '') === 'ok' ? 'text-success' : 'text-warning' ?>">Último teste da base: <?= h((string)$dep['inst_last_test_message']) ?><?= !empty($dep['inst_last_tested_at']) ? ' (' . h((string)$dep['inst_last_tested_at']) . ')' : '' ?></span>
                              <?php endif; ?>
                            </div>
                          <?php endforeach; ?>
                        </div>
                      <?php endif; ?>
                        <?php if ($isAdmin): ?><button class="btn btn-primary btn-sm mb-2" type="button" data-bs-toggle="modal" data-bs-target="#assocModal-<?= $mid ?>"><i class="bx bx-download me-1"></i>Instalar / Associar módulo</button><?php endif; ?>
                            <?php foreach ($modDeps as $depBtn): ?>
                              <?php $depActive = ($depBtn['status'] ?? 'active') === 'active'; ?>
                              <form method="post" class="d-inline" onsubmit="return confirm('<?= $depActive ? 'Desativar e ocultar este módulo na base?' : 'Reativar este módulo na base?' ?>')">
                                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                                <input type="hidden" name="action" value="<?= $depActive ? 'deactivate_module' : 'reactivate_module' ?>" />
                                <input type="hidden" name="module_id" value="<?= $mid ?>" />
                                <input type="hidden" name="installation_id" value="<?= (int)$depBtn['installation_id'] ?>" />
                                <button class="btn btn-sm mb-2 <?= $depActive ? 'btn-outline-warning' : 'btn-outline-success' ?>" type="submit">
                                  <i class="bx <?= $depActive ? 'bx-hide' : 'bx-show' ?> me-1"></i><?= $depActive ? 'Desativar (ocultar na base)' : 'Reativar na base' ?>: <?= h($depBtn['inst_name'] ?? '') ?>
                                </button>
                              </form>
                            <?php endforeach; ?><?php if (empty($modDeps)): ?><div class="text-secondary">Módulo ainda não associado a nenhum módulo base.</div><?php endif; ?>
                      </div>

                      <div class="tab-pane fade <?= $showConsoleTab ? 'show active' : '' ?>" id="tab-log-<?= $mid ?>">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                          <span></span>
                          <?php if ($isAdmin && !empty($mConsole)): ?>
                            <form method="post" class="m-0">
                              <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                              <input type="hidden" name="action" value="clear_module_console" />
                              <input type="hidden" name="module_id" value="<?= $mid ?>" />
                              <button class="btn btn-outline-secondary btn-sm" type="submit">Limpar console</button>
                            </form>
                          <?php endif; ?>
                        </div>
                        <?php if (empty($mConsole)): ?>
                          <div class="text-secondary">Sem registros.</div>
                        <?php else: ?>
                          <div class="p-2 rounded bg-dark text-light font-mono pm-maxh-220 pm-fs-12 pm-console">
                            <?php foreach (array_reverse($mConsole) as $entry): ?>
                              <div class="mb-1">
                                <span class="text-secondary">[<?= h((string)($entry['at'] ?? '')) ?>]</span>
                                <span class="fw-bold <?= ($entry['level'] ?? '') === 'ERROR' ? 'text-danger' : (($entry['level'] ?? '') === 'WARN' ? 'text-warning' : 'text-success') ?>">[<?= h((string)($entry['level'] ?? 'INFO')) ?>]</span>
                                <?php if (!empty($entry['env'])): ?><span class="text-info">(<?= h((string)$entry['env']) ?>)</span><?php endif; ?>
                                <?= h((string)($entry['message'] ?? '')) ?>
                              </div>
                            <?php endforeach; ?>
                          </div>
                        <?php endif; ?>
                      </div>

                      <div class="tab-pane fade <?= !$showConsoleTab ? 'show active' : '' ?>" id="tab-compat-<?= $mid ?>">
                        <?php $mCompatStatus = (string)($mCompat['status'] ?? 'compatible'); ?>
                        <div class="mb-2 fw-semibold <?= $mCompatStatus === 'incompatible' ? 'text-danger' : ($mCompatStatus === 'warning' ? 'text-warning' : 'text-success') ?>">
                          <?= $mCompatStatus === 'incompatible' ? 'Atenção: requisitos não atendidos abaixo' : ($mCompatStatus === 'warning' ? 'Compatível com avisos — verifique abaixo' : 'Compatível com PAINEL Master v' . h($painelVer)) ?>
                        </div>
                        <ul class="list-group list-group-flush">
                          <?php foreach (($mCompat['checks'] ?? []) as $chk): ?>
                            <li class="list-group-item px-0 py-1 d-flex justify-content-between gap-2">
                              <span><?= !empty($chk['ok']) ? '✅' : ((($chk['severity'] ?? 'warning') === 'error') ? '❌' : '⚠️') ?> <strong><?= h((string)$chk['label']) ?></strong></span>
                              <span class="text-secondary text-end"><?= h((string)$chk['detail']) ?></span>
                            </li>
                          <?php endforeach; ?>
                        </ul>
                      </div>

                      <div class="tab-pane fade" id="tab-cfg-<?= $mid ?>">
                        <?php if (empty($mCfgSchema)): ?>
                          <div class="text-secondary">Sem parâmetros.</div>
                        <?php else: ?>
                          <form method="post" class="row g-2">
                            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                            <input type="hidden" name="action" value="save_module_config" />
                            <input type="hidden" name="module_id" value="<?= $mid ?>" />
                            <?php foreach ($mCfgSchema as $f): ?>
                              <?php $fk = (string)($f['key'] ?? ''); if ($fk === '') continue; $fv = $mCfgVals[$fk] ?? ($f['defaultValue'] ?? ''); ?>
                              <div class="col-md-6">
                                <label class="form-label fw-semibold mb-1"><?= h((string)($f['label'] ?? $fk)) ?></label>
                                <input class="form-control form-control-sm" name="cfg[<?= h($fk) ?>]" value="<?= h((string)$fv) ?>" />
                              </div>
                            <?php endforeach; ?>
                            <div class="col-12 mt-2"><button class="btn btn-primary btn-sm" type="submit">Salvar Configurações</button></div>
                          </form>
                        <?php endif; ?>
                      </div>

                      <div class="tab-pane fade" id="tab-uninstall-<?= $mid ?>">
                        <?php if (moduleTargetIsPainel($m)): ?>
                          <p class="text-secondary">Backup prévio em <code>storage/modules/.backups/</code>. Apaga estado/configurações; nenhuma base é tocada.</p>
                          <form method="post" class="d-flex flex-wrap align-items-center gap-2 py-2 border-top" onsubmit="return confirm('Desinstalar esta expansão do Painel?');">
                            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                            <input type="hidden" name="action" value="painel_expansion_uninstall" />
                            <input type="hidden" name="module_id" value="<?= $mid ?>" />
                            <label class="form-check-label"><input class="form-check-input" type="checkbox" name="remove_catalog" value="1" checked /> Remover também do catálogo</label>
                            <button class="btn btn-danger btn-sm" type="submit"><i class="bx bx-trash me-1"></i>Desinstalar expansão</button>
                          </form>
                        <?php else: ?>
                        <p class="text-secondary">Remove menu, patches, arquivos e chave da base, com backup prévio. Tabelas só se marcar.</p>
                        <?php if (empty($modDeps)): ?>
                          <div class="text-secondary mb-2">Nenhuma implantação ativa.</div>
                        <?php endif; ?>
                        <?php foreach ($modDeps as $dep): ?>
                          <form method="post" class="d-flex flex-wrap align-items-center gap-2 py-2 border-top" onsubmit="return confirm('Desinstalar <?= h(addslashes($mDisplayName)) ?> de <?= h(addslashes((string)$dep['inst_name'])) ?>?');">
                            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                            <input type="hidden" name="action" value="uninstall_module" />
                            <input type="hidden" name="module_id" value="<?= $mid ?>" />
                            <input type="hidden" name="deployment_id" value="<?= (int)$dep['id'] ?>" />
                            <strong><?= h((string)$dep['inst_name']) ?></strong>
                            <label class="form-check-label"><input class="form-check-input" type="checkbox" name="drop_tables" value="1" /> Apagar tabelas do módulo</label>
                            <button class="btn btn-outline-danger btn-sm" type="submit"><i class="bx bx-trash me-1"></i>Desinstalar desta base</button>
                          </form>
                        <?php endforeach; ?>
                        <form method="post" class="d-flex flex-wrap align-items-center gap-2 py-2 border-top" onsubmit="return confirm('Desinstalar de TODAS as bases e remover do catálogo?');">
                          <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                          <input type="hidden" name="action" value="uninstall_module" />
                          <input type="hidden" name="module_id" value="<?= $mid ?>" />
                          <input type="hidden" name="remove_catalog" value="1" />
                          <label class="form-check-label"><input class="form-check-input" type="checkbox" name="drop_tables" value="1" /> Apagar tabelas do módulo</label>
                          <button class="btn btn-danger btn-sm" type="submit"><i class="bx bx-trash me-1"></i>Desinstalar de todas e remover do catálogo</button>
                        </form>
                        <?php endif; ?>
                      </div>

                      <div class="tab-pane fade" id="tab-doc-<?= $mid ?>">
                        <pre class="mb-0 p-3 rounded border bg-body-tertiary pm-pre-wrap pm-maxh-260"><?= h((string)($m['readme_md'] ?: 'Sem documentação adicional informada.')) ?></pre>
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              <?php if ($isAdmin): ?>
                <!-- Modal Escalável de Associação de Instalações MapOS -->
                <div class="modal fade" id="assocModal-<?= $mid ?>" tabindex="-1" aria-hidden="true">
                  <div class="modal-dialog modal-lg modal-dialog-scrollable">
                    <div class="modal-content">
                      <div class="modal-header">
                        <div>
                          <h5 class="modal-title fw-bold mb-0">Associar módulo às instalações da base</h5>
                          <div class="small text-secondary"><?= h($mDisplayName) ?> · <code>v<?= h($m['version']) ?></code></div>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                      </div>
                      <div class="modal-body small">
                        <?php if (empty($installations)): ?>
                          <div class="alert alert-light border mb-0">Nenhuma base cadastrada. Cadastre em <strong>Ambientes</strong>.</div>
                        <?php else: ?>
                          <div class="d-flex flex-column flex-sm-row gap-2 mb-3">
                            <input type="search" class="form-control form-control-sm" placeholder="Buscar instalação por nome, URL ou versão..." oninput="filterAssocModal(<?= $mid ?>, this.value)" />
                            <div class="btn-group btn-group-sm flex-shrink-0" role="group">
                              <button type="button" class="btn btn-outline-secondary active" onclick="setAssocFilter(<?= $mid ?>, 'all', this)">Todas (<?= count($installations) ?>)</button>
                              <button type="button" class="btn btn-outline-secondary" onclick="setAssocFilter(<?= $mid ?>, 'linked', this)">Associadas (<?= $activeCount ?>)</button>
                              <button type="button" class="btn btn-outline-secondary" onclick="setAssocFilter(<?= $mid ?>, 'unlinked', this)">Disponíveis (<?= max(0, count($installations) - $activeCount) ?>)</button>
                            </div>
                          </div>

                          <?php $assocSec = moduleSecurityForDisplay($db, (string)$m['slug'], (string)$m['version'], ''); ?>
                          <?php if (moduleSecurityAckMode($db) !== 'nunca' || empty($assocSec['requiresAck'])): ?>
                          <?= renderModuleSecurityHtml($assocSec, false) ?>
                          <?php endif; ?>
                          <form method="post" id="assocForm-<?= $mid ?>">
                            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                            <input type="hidden" name="action" value="deploy_multi" />
                            <input type="hidden" name="module_id" value="<?= $mid ?>" />
                            <?php if (moduleSecurityAckNeeded($db, $assocSec)): ?>
                              <label class="form-check small border border-danger rounded p-2 ps-4 bg-body-tertiary my-2">
                                <input class="form-check-input" type="checkbox" name="security_ack" value="1" required />
                                <span class="form-check-label"><strong>Estou ciente dos riscos de segurança</strong> acima (acesso fora da API do Painel) e quero instalar mesmo assim.</span>
                              </label>
                            <?php endif; ?>
                            <div class="d-flex justify-content-between align-items-center mb-2">
                              <span class="text-secondary">Bases (backup automático):</span>
                              <div class="d-flex gap-2">
                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" onclick="toggleAssocVisible(<?= $mid ?>, true)">Marcar visíveis</button>
                                <button type="button" class="btn btn-link btn-sm p-0 text-secondary text-decoration-none" onclick="toggleAssocVisible(<?= $mid ?>, false)">Limpar</button>
                              </div>
                            </div>
                            <div class="list-group pm-maxh-310" id="assocList-<?= $mid ?>">
                              <?php foreach ($installations as $inst): ?>
                                <?php
                                  $iid = (int)$inst['id'];
                                  $linkedRow = $activeDepByInst[$iid] ?? null;
                                  $searchHay = strtolower((string)$inst['name'] . ' ' . (string)$inst['url'] . ' ' . (string)$inst['mapos_version']);
                                ?>
                                <div class="list-group-item d-flex align-items-center justify-content-between gap-2 py-2 assoc-item" data-search="<?= h($searchHay) ?>" data-linked="<?= $linkedRow ? '1' : '0' ?>">
                                  <label class="d-flex align-items-center gap-2 min-w-0 flex-grow-1 mb-0 pm-cursor-pointer">
                                    <input class="form-check-input mt-0 flex-shrink-0" type="checkbox" name="installation_ids[]" value="<?= $iid ?>" <?= $linkedRow ? 'checked' : '' ?> />
                                    <div class="min-w-0">
                                      <div class="fw-semibold text-truncate"><?= h($inst['name']) ?> <span class="text-secondary font-mono fw-normal">(v<?= h($inst['mapos_version']) ?>)</span></div>
                                      <div class="text-secondary font-mono text-truncate pm-fs-11"><?= h($inst['url']) ?></div>
                                    </div>
                                  </label>
                                  <div class="d-flex align-items-center gap-1 flex-shrink-0">
                                    <?php if ($linkedRow): ?>
                                      <span class="badge text-bg-success">Associada</span>
                                      <button class="btn btn-outline-danger btn-sm py-0 px-2" type="submit" form="undeployForm-<?= (int)$linkedRow['id'] ?>">Remover</button>
                                    <?php else: ?>
                                      <span class="badge text-bg-light border text-secondary">Disponível</span>
                                    <?php endif; ?>
                                  </div>
                                </div>
                              <?php endforeach; ?>
                            </div>
                          </form>
                          <?php foreach ($activeDeps as $ad): ?>
                            <form method="post" id="undeployForm-<?= (int)$ad['id'] ?>" class="d-none">
                              <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                              <input type="hidden" name="action" value="undeploy_module" />
                              <input type="hidden" name="deployment_id" value="<?= (int)$ad['id'] ?>" />
                            </form>
                          <?php endforeach; ?>
                        <?php endif; ?>
                      </div>
                      <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Fechar</button>
                        <?php if (!empty($installations)): ?>
                          <button type="submit" form="assocForm-<?= $mid ?>" class="btn btn-primary btn-sm"><i class="bx bx-check-shield me-1"></i>Associar e instalar com backup</button>
                        <?php endif; ?>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- Modal Renomear módulo (nome de exibição no Painel) -->
                <div class="modal fade" id="renameModal-<?= $mid ?>" tabindex="-1" aria-hidden="true">
                  <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                      <div class="modal-header">
                        <div>
                          <h5 class="modal-title fw-bold mb-0">Renomear módulo</h5>
                          <div class="small text-secondary">Nome original do manifesto: <strong><?= h(formatModuleDisplayName((string)$m['name'], (string)$m['slug'])) ?></strong> · slug <code><?= h((string)$m['slug']) ?></code> (não muda)</div>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                      </div>
                      <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                        <input type="hidden" name="action" value="rename_module" />
                        <input type="hidden" name="module_id" value="<?= $mid ?>" />
                        <div class="modal-body small">
                          <label class="form-label fw-semibold" for="renameInput-<?= $mid ?>">Nome de exibição no Painel</label>
                          <input class="form-control" id="renameInput-<?= $mid ?>" name="display_name" maxlength="120" value="<?= h($mCustomName) ?>" placeholder="<?= h(formatModuleDisplayName((string)$m['name'], (string)$m['slug'])) ?>" />
                          <div class="form-text">Vazio = nome original.</div>
                        </div>
                        <div class="modal-footer flex-wrap">
                          <?php if ($mCustomName !== ''): ?>
                            <button type="submit" class="btn btn-outline-secondary btn-sm me-auto" onclick="document.getElementById('renameInput-<?= $mid ?>').value=''">Voltar ao nome original</button>
                          <?php endif; ?>
                          <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                          <button type="submit" class="btn btn-primary btn-sm"><i class="bx bx-pencil me-1"></i>Salvar nome</button>
                        </div>
                      </form>
                    </div>
                  </div>
                </div>
              <?php endif; ?>
              <?php endforeach; /* modulos do segmento */ ?>
              <?php if ($segment['type'] === 'base'): ?>
                        <?php foreach ($segment['refs'] as $ref): ?>
                          <?php
                            $refMod = $ref['module'];
                            $refDep = $ref['dep'];
                            $refPrincipalName = '';
                            foreach ($installations as $candInst) {
                                if ((int)$candInst['id'] === (int)$ref['principalInstId']) { $refPrincipalName = (string)$candInst['name']; break; }
                            }
                          ?>
                          <div class="card border<?= (string)$refDep['installed_version'] !== (string)$refMod['version'] ? ' pm-versao-divergente' : '' ?>" data-pm-modulo data-divergente="<?= (string)$refDep['installed_version'] !== (string)$refMod['version'] ? '1' : '0' ?>" data-estado="<?= ($refDep['connection_status'] ?? '') === 'connected' ? 'conectado' : 'disponivel' ?>" data-busca="<?= h(strtolower(moduleDisplayName($refMod) . ' ' . (string)$refMod['slug'] . ' ' . (string)$refMod['category'])) ?>">
                            <div class="card-body py-2 d-flex flex-wrap align-items-center gap-2 small">
                              <strong><?= h(moduleDisplayName($refMod)) ?></strong>
                              <code>v<?= h((string)$refDep['installed_version']) ?> na base</code>
                              <?php if ((string)$refDep['installed_version'] !== (string)$refMod['version']): ?><span class="badge text-bg-warning"><i class="bx bx-error-circle me-1"></i>no Painel: v<?= h((string)$refMod['version']) ?></span><?php endif; ?>
                              <?php if (($refDep['connection_status'] ?? '') === 'connected'): ?>
                                <span class="d-inline-flex align-items-center gap-1 fw-semibold text-success"><span class="pm-dot pm-dot-ok"></span> Conectado</span>
                              <?php elseif (($refDep['connection_status'] ?? '') === 'auto_disabled_incompatible'): ?>
                                <span class="d-inline-flex align-items-center gap-1 fw-semibold text-warning"><span class="pm-dot pm-dot-warn"></span> Desativado auto</span>
                              <?php else: ?>
                                <span class="d-inline-flex align-items-center gap-1 fw-semibold text-secondary"><span class="pm-dot pm-dot-off"></span> Desconectado</span>
                              <?php endif; ?>
                              <span class="text-secondary">Card completo em<?= $refPrincipalName !== '' ? ' <strong class="text-body">' . h($refPrincipalName) . '</strong>' : ' outra base' ?>.</span>
                              <a class="btn btn-outline-primary btn-sm ms-auto text-nowrap" href="#mod-<?= (int)$refMod['id'] ?>"><i class="bx bx-show me-1"></i>Ver card</a>
                            </div>
                          </div>
                        <?php endforeach; ?>
                        <?php if (empty($segment['modules']) && empty($segment['refs'])): ?>
                          <div class="small text-secondary">Nenhum módulo nesta base.</div>
                        <?php endif; ?>
                      </div><!-- /modulos da base -->
                    </div>
                  </div>
                </div><!-- /card da base -->
              <?php else: ?>
                  <?php if (empty($segment['modules'])): ?>
                    <div class="small text-secondary">Nenhum módulo aqui.</div>
                  <?php endif; ?>
                  </div>
                  </div>
                </div>
              <?php endif; ?>
            <?php endforeach; /* segmentos: bases, integracoes, catalogo */ ?>
          </div>
          <script>
            var pmAssocState = {};
            function applyAssocFilters(mid) {
              var st = pmAssocState[mid] || { q: '', mode: 'all' };
              var list = document.getElementById('assocList-' + mid);
              if (!list) return;
              list.querySelectorAll('.assoc-item').forEach(function(row) {
                var hay = row.getAttribute('data-search') || '';
                var linked = row.getAttribute('data-linked') === '1';
                var matchQ = !st.q || hay.indexOf(st.q) !== -1;
                var matchMode = st.mode === 'all' || (st.mode === 'linked' && linked) || (st.mode === 'unlinked' && !linked);
                row.classList.toggle('d-none', !(matchQ && matchMode));
              });
            }
            function filterAssocModal(mid, q) {
              pmAssocState[mid] = Object.assign(pmAssocState[mid] || { q: '', mode: 'all' }, { q: String(q || '').toLowerCase().trim() });
              applyAssocFilters(mid);
            }
            function setAssocFilter(mid, mode, btn) {
              pmAssocState[mid] = Object.assign(pmAssocState[mid] || { q: '', mode: 'all' }, { mode: mode });
              if (btn && btn.parentElement) {
                btn.parentElement.querySelectorAll('button').forEach(function(b) { b.classList.remove('active'); });
                btn.classList.add('active');
              }
              applyAssocFilters(mid);
            }
            // Busca/filtro de modulos + secoes recolhiveis (lista gigante).
            (function() {
              var search = document.getElementById('pmModSearch');
              var filter = document.getElementById('pmModFilter');
              var count = document.getElementById('pmModCount');
              var empty = document.getElementById('pmModEmpty');
              var cards = Array.prototype.slice.call(document.querySelectorAll('[data-pm-modulo]'));
              function norm(s) { return String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }
              function aplicar() {
                var q = norm(search ? search.value : '').trim();
                var estado = filter ? filter.value : '';
                var visiveis = 0;
                cards.forEach(function(card) {
                  var ok = (!q || norm(card.getAttribute('data-busca')).indexOf(q) !== -1)
                    && (!estado || (estado === 'divergente' ? card.getAttribute('data-divergente') === '1' : card.getAttribute('data-estado') === estado));
                  card.classList.toggle('d-none', !ok);
                  if (ok) visiveis++;
                });
                document.querySelectorAll('[data-pm-segmento]').forEach(function(seg) {
                  var algum = seg.querySelector('[data-pm-modulo]:not(.d-none)');
                  seg.classList.toggle('d-none', !algum && (!!q || !!estado));
                  if ((q || estado) && algum && window.bootstrap) {
                    var alvo = seg.getAttribute('data-pm-collapse');
                    var el = alvo ? document.querySelector(alvo) : null;
                    if (el && !el.classList.contains('show')) bootstrap.Collapse.getOrCreateInstance(el, {toggle: false}).show();
                  }
                });
                if (count) count.textContent = visiveis + ' de ' + cards.length + ' módulo(s)';
                if (empty) empty.classList.toggle('d-none', visiveis !== 0);
              }
              if (search) search.addEventListener('input', aplicar);
              if (filter) filter.addEventListener('change', aplicar);
              var clear = document.getElementById('pmModClear');
              if (clear) clear.addEventListener('click', function() {
                if (search) search.value = '';
                if (filter) filter.value = '';
                aplicar();
              });
              var toggleAll = document.getElementById('pmSegToggleAll');
              var recolhido = true;
              if (toggleAll) toggleAll.addEventListener('click', function() {
                recolhido = !recolhido;
                document.querySelectorAll('[data-pm-segmento]').forEach(function(seg) {
                  var alvo = seg.getAttribute('data-pm-collapse');
                  var el = alvo ? document.querySelector(alvo) : null;
                  if (el && window.bootstrap) {
                    var c = bootstrap.Collapse.getOrCreateInstance(el, {toggle: false});
                    if (recolhido) c.hide(); else c.show();
                  }
                });
                toggleAll.innerHTML = recolhido
                  ? '<i class="bx bx-expand-vertical me-1"></i>Expandir seções'
                  : '<i class="bx bx-collapse-vertical me-1"></i>Recolher seções';
              });
              aplicar();
              function expandirHash() {
                if (!location.hash || !window.bootstrap) return;
                var alvo = document.querySelector(location.hash);
                if (!alvo) return;
                var no = alvo.parentElement;
                while (no) {
                  if (no.classList && no.classList.contains('collapse') && !no.classList.contains('show')) {
                    bootstrap.Collapse.getOrCreateInstance(no, {toggle: false}).show();
                  }
                  no = no.parentElement;
                }
              }
              window.addEventListener('hashchange', expandirHash);
              expandirHash();
            })();
            function toggleAssocVisible(mid, checked) {
              var list = document.getElementById('assocList-' + mid);
              if (!list) return;
              list.querySelectorAll('.assoc-item:not(.d-none) input[type="checkbox"]').forEach(function(cb) { cb.checked = checked; });
            }
          </script>
        <?php endif; ?>

      <?php elseif ($page === 'module_screen'): ?>
        <?php
          $modScreenId = (int)($_GET['id'] ?? 0);
          $selectedMod = null;
          foreach ($modules as $mm) {
              if ((int)$mm['id'] === $modScreenId) { $selectedMod = $mm; break; }
          }
          if (!$selectedMod && !empty($modules)) { $selectedMod = $modules[0]; }
          $smManifest = $selectedMod ? (json_decode((string)($selectedMod['manifest_json'] ?? '{}'), true) ?: []) : [];
          $smRoute = trim((string)($smManifest['maposRoute'] ?? ($smManifest['extraMenu']['route'] ?? '')));
          $smMigs = is_array($smManifest['dbMigrations'] ?? null) ? $smManifest['dbMigrations'] : [];

          $selectedInstId = (int)($_GET['inst'] ?? 0);
          $selectedInst = null;
          foreach ($installations as $candI) {
              if ((int)$candI['id'] === $selectedInstId) { $selectedInst = $candI; break; }
          }
          if (!$selectedInst && !empty($installations)) { $selectedInst = $installations[0]; }
          $hasMaposCreds = $selectedInst && !empty($selectedInst['mapos_login_email']) && !empty($selectedInst['mapos_login_pass_enc']);
          $directUrl = ($selectedInst && $smRoute !== '') ? buildMaposModuleUrl((string)$selectedInst['url'], $smRoute) : '';
          $proxySrc = ($selectedMod && $selectedInst && $smRoute !== '')
              ? 'index.php?page=module_proxy&id=' . (int)$selectedMod['id'] . '&inst=' . (int)$selectedInst['id'] . (!empty($_GET['reauth']) ? '&reauth=1' : '')
              : '';
        ?>
        <div class="mb-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
          <a href="?page=modules" class="small text-decoration-none text-secondary">&larr; Voltar para Módulos</a>
          <?php if ($selectedMod && !empty($installations)): ?>
            <form method="get" class="d-flex align-items-center gap-2 m-0">
              <input type="hidden" name="page" value="module_screen" />
              <input type="hidden" name="id" value="<?= (int)$selectedMod['id'] ?>" />
              <label class="small text-secondary text-nowrap">Ambiente:</label>
              <select name="inst" class="form-select form-select-sm" onchange="this.form.submit()">
                <?php foreach ($installations as $iOpt): ?>
                  <option value="<?= (int)$iOpt['id'] ?>" <?= $selectedInst && (int)$selectedInst['id'] === (int)$iOpt['id'] ? 'selected' : '' ?>><?= h($iOpt['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </form>
          <?php endif; ?>
        </div>

        <?php if (!$selectedMod): ?>
          <div class="card border"><div class="card-body">Módulo não encontrado.</div></div>
        <?php else: ?>
          <div class="card border mb-3">
            <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
              <div>
                <h1 class="h5 fw-bold mb-1"><?= h(moduleDisplayName($selectedMod)) ?> <code class="fs-6">v<?= h($selectedMod['version']) ?></code></h1>
              </div>
              <div class="d-flex flex-wrap gap-2">
                <?php if ($proxySrc !== '' && $hasMaposCreds): ?>
                  <a class="btn btn-outline-secondary btn-sm" href="?page=module_screen&amp;id=<?= (int)$selectedMod['id'] ?>&amp;inst=<?= (int)$selectedInst['id'] ?>&amp;reauth=1">
                    <i class="bx bx-refresh me-1"></i>Reautenticar
                  </a>
                <?php endif; ?>
                <?php if ($directUrl !== ''): ?>
                  <a class="btn btn-success btn-sm" href="<?= h($directUrl) ?>" target="_blank" rel="noopener noreferrer">
                    <i class="bx bx-link-external me-1"></i>Abrir em Nova Aba
                  </a>
                <?php endif; ?>
              </div>
            </div>
          </div>

          <?php if ($selectedInst && $smRoute !== ''): ?>
            <div class="card border mb-4">
              <div class="card-header bg-transparent py-2.5 d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="small fw-semibold">
                  <i class="bx bx-lock-open-alt text-success me-1"></i>
                  Visualização Integrada no Painel — <?= h($selectedInst['name']) ?>
                  <span class="text-secondary font-mono ms-1"><?= $hasMaposCreds ? '(' . h((string)$selectedInst['mapos_login_email']) . ')' : '(autenticação pendente)' ?></span>
                </div>
                <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#pmMaposAuthBox">
                  <i class="bx bx-key me-1"></i><?= $hasMaposCreds ? 'Trocar Usuário/Senha MapOS' : 'Conectar Usuário e Senha da base' ?>
                </button>
              </div>
              <div class="collapse <?= !$hasMaposCreds ? 'show' : '' ?>" id="pmMaposAuthBox">
                <div class="card-body border-bottom bg-body-tertiary">
                  <form method="post" class="row g-2 align-items-end">
                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                    <input type="hidden" name="action" value="save_mapos_login" />
                    <input type="hidden" name="installation_id" value="<?= (int)$selectedInst['id'] ?>" />
                    <input type="hidden" name="module_id" value="<?= (int)$selectedMod['id'] ?>" />
                    <div class="col-md-5">
                      <label class="form-label small fw-semibold mb-1">E-mail / usuário da base</label>
                      <input class="form-control form-control-sm" type="email" name="mapos_login_email" value="<?= h((string)($selectedInst['mapos_login_email'] ?? '')) ?>" placeholder="admin@suaempresa.com.br" required />
                    </div>
                    <div class="col-md-4">
                      <label class="form-label small fw-semibold mb-1">Senha da base (armazenada criptografada)</label>
                      <input class="form-control form-control-sm" type="password" name="mapos_login_password" placeholder="<?= $hasMaposCreds ? '•••••••• (salva — preencha para trocar)' : 'Senha de acesso ao MapOS' ?>" <?= !$hasMaposCreds ? 'required' : '' ?> />
                    </div>
                    <div class="col-md-3">
                      <button class="btn btn-primary btn-sm w-100" type="submit"><i class="bx bx-log-in me-1"></i>Autenticar e Abrir Tela</button>
                    </div>
                  </form>
                </div>
              </div>
              <div class="card-body p-0">
                <?php if ($hasMaposCreds): ?>
                  <iframe src="<?= h($proxySrc) ?>" title="<?= h(moduleDisplayName($selectedMod)) ?>" class="pm-iframe-tela"></iframe>
                <?php else: ?>
                  <div class="p-4 text-center small text-secondary">
                    Informe e-mail e senha da base acima.
                  </div>
                <?php endif; ?>
              </div>
            </div>
          <?php endif; ?>

          <div class="row g-4">
            <div class="col-lg-6">
              <div class="card border h-100">
                <div class="card-body">
                  <h2 class="h6 fw-semibold mb-2">Tabelas no banco da base</h2>
                  <?php if (empty($smMigs)): ?>
                    <div class="small text-secondary">Nenhuma tabela.</div>
                  <?php else: ?>
                    <ul class="list-group list-group-flush small">
                      <?php foreach ($smMigs as $mg): ?>
                        <?php $prefTable = preg_replace('/^(?:app_|mod_)/i', $maposTablePrefix, (string)($mg['tableName'] ?? '')); ?>
                        <li class="list-group-item px-0">
                          <code><?= h($prefTable ?: ($maposTablePrefix . 'tabela')) ?></code>
                        </li>
                      <?php endforeach; ?>
                    </ul>
                  <?php endif; ?>
                </div>
              </div>
            </div>
            <div class="col-lg-6">
              <div class="card border h-100">
                <div class="card-body">
                  <details>
                    <summary class="h6 fw-semibold mb-2 pm-cursor-pointer">Guia do Módulo</summary>
                    <pre class="small mb-0 p-3 rounded border pm-pre-wrap pm-maxh-300"><?= h((string)($selectedMod['readme_md'] ?: 'Sem documentação.')) ?></pre>
                  </details>
                </div>
              </div>
            </div>
          </div>
        <?php endif; ?>

      <?php elseif ($page === 'painel_expansion'): ?>
        <?php
          $expSlug = preg_replace('/[^a-z0-9-]/', '-', strtolower((string)($_GET['slug'] ?? '')));
          $expModule = null;
          foreach ($modules as $candidate) {
              if ((string)$candidate['slug'] === $expSlug && moduleTargetIsPainel($candidate)) { $expModule = $candidate; break; }
          }
        ?>
        <?php if (!$expModule): ?>
          <div class="card border"><div class="card-body small text-secondary">Expansão do Painel não encontrada. Importe o módulo em <a href="?page=modules">Módulos</a>.</div></div>
        <?php else: ?>
          <?php
            $expManifest = json_decode((string)($expModule['manifest_json'] ?? '{}'), true) ?: [];
            $expMinRole = painelExpansionMinRole($expManifest);
            $expAllowed = $expMinRole === 'auditor' || $isAdmin;
            $expInstall = $expAllowed ? painelExpansionEnsureInstalled($db, $expModule, $currentUser) : ['ok' => false, 'warnings' => []];
            $expScreens = painelExpansionScreens($expManifest);
            $expScreenId = preg_replace('/[^a-z0-9-]/', '-', strtolower((string)($_GET['screen'] ?? 'main')));
            $expScreen = $expScreens[0];
            foreach ($expScreens as $s) { if ($s['id'] === $expScreenId) { $expScreen = $s; break; } }
            $expConfig = painelExpansionConfigEffective($db, $expModule);
            $expScopes = painelExpansionScopes($expManifest);
          ?>
          <div class="mb-3 d-flex flex-wrap align-items-center gap-2">
            <a class="btn btn-outline-secondary btn-sm" href="?page=modules"><i class="bx bx-arrow-back me-1"></i>Módulos</a>
            <h1 class="h4 fw-bold mb-0"><?= h(moduleDisplayName($expModule)) ?></h1>
            <code>v<?= h($expModule['version']) ?></code>
            <span class="badge text-bg-success">Expansão do Painel</span>
          </div>
          <?php if (!$expAllowed): ?>
            <div class="alert alert-warning small">Esta expansão é só para administradores do Painel.</div>
          <?php else: ?>
            <?php foreach ((array)($expInstall['warnings'] ?? []) as $w): ?>
              <div class="alert alert-warning small py-2 px-3"><?= h((string)$w) ?></div>
            <?php endforeach; ?>
            <?php if (count($expScreens) > 1): ?>
              <div class="d-flex flex-wrap gap-2 mb-3">
                <?php foreach ($expScreens as $s): ?>
                  <a class="btn btn-sm <?= $s['id'] === $expScreen['id'] ? 'btn-primary' : 'btn-outline-secondary' ?>"
                     href="?page=painel_expansion&amp;slug=<?= h(urlencode($expSlug)) ?>&amp;screen=<?= h(urlencode($s['id'])) ?>"><?= h($s['title']) ?></a>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
            <div class="card border mb-4"><div class="card-body p-0">
              <iframe id="pmExpansionFrame" title="<?= h($expScreen['title']) ?>"
                src="index.php?page=painel_expansion_asset&amp;slug=<?= h(urlencode($expSlug)) ?>&amp;file=<?= h(urlencode($expScreen['file'])) ?>"
                sandbox="allow-scripts" class="pm-iframe-exp"></iframe>
            </div></div>
            <script>
              // Ponte expansão <-> API de conexão: a tela roda sandboxed
              // (sem acesso ao DOM/cookies do Painel) e pede dados por
              // postMessage; o Painel busca com a sessão + escopos do
              // manifesto e devolve só o JSON da rota permitida.
              (function () {
                var frame = document.getElementById('pmExpansionFrame');
                var slug = <?= json_encode($expSlug) ?>;
                window.addEventListener('message', function (event) {
                  if (!frame || event.source !== frame.contentWindow) return;
                  var msg = event.data || {};
                  if (!msg.pmApi || typeof msg.pmApi.route !== 'string') return;
                  var route = msg.pmApi.route.replace(/^\/+/, '');
                  var query = msg.pmApi.query && typeof msg.pmApi.query === 'object' ? msg.pmApi.query : {};
                  var qs = Object.keys(query).map(function (k) {
                    return encodeURIComponent(k) + '=' + encodeURIComponent(String(query[k]));
                  }).join('&');
                  fetch('index.php?api=conexao&route=' + encodeURIComponent(route) + (qs ? '&' + qs : ''), {
                    headers: { 'X-PM-Expansion': slug }
                  }).then(function (r) { return r.json(); }).then(function (data) {
                    frame.contentWindow.postMessage({ pmApiResult: { id: msg.pmApi.id || null, route: route, data: data } }, '*');
                  }).catch(function (err) {
                    frame.contentWindow.postMessage({ pmApiResult: { id: msg.pmApi.id || null, route: route,
                      data: { ok: false, error: { code: 'BASE_UNREACHABLE', message: String(err) } } } }, '*');
                  });
                });
              })();
            </script>
            <?php if ($isAdmin && !empty($expConfig['schema'])): ?>
              <div class="card border mb-4"><div class="card-body">
                <h2 class="h6 fw-semibold mb-3">Configurações da expansão</h2>
                <form method="post" class="row g-3">
                  <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                  <input type="hidden" name="action" value="painel_expansion_config" />
                  <input type="hidden" name="module_id" value="<?= (int)$expModule['id'] ?>" />
                  <?php foreach ($expConfig['schema'] as $field): ?>
                    <?php $fkey = (string)$field['key']; $fval = $expConfig['values'][$fkey] ?? ''; ?>
                    <div class="col-12 col-md-6">
                      <label class="form-label small fw-semibold"<?= !empty($field['help']) ? ' title="' . h((string)$field['help']) . '"' : '' ?>><?= h((string)($field['label'] ?? $fkey)) ?></label>
                      <?php if (($field['type'] ?? '') === 'boolean'): ?>
                        <div class="form-check"><input class="form-check-input" type="checkbox" name="cfg[<?= h($fkey) ?>]" value="1" <?= ((string)$fval === '1' || $fval === true) ? 'checked' : '' ?> id="pmExpCfg-<?= h($fkey) ?>" /><label class="form-check-label small" for="pmExpCfg-<?= h($fkey) ?>">Ativado</label></div>
                      <?php elseif (($field['type'] ?? '') === 'select'): ?>
                        <select class="form-select form-select-sm" name="cfg[<?= h($fkey) ?>]">
                          <?php foreach ((array)($field['options'] ?? []) as $opt): ?>
                            <?php $optVal = is_array($opt) ? (string)($opt['value'] ?? '') : (string)$opt; $optLabel = is_array($opt) ? (string)($opt['label'] ?? $optVal) : (string)$opt; ?>
                            <option value="<?= h($optVal) ?>" <?= (string)$fval === $optVal ? 'selected' : '' ?>><?= h($optLabel) ?></option>
                          <?php endforeach; ?>
                        </select>
                      <?php elseif (($field['type'] ?? '') === 'textarea'): ?>
                        <textarea class="form-control form-control-sm" name="cfg[<?= h($fkey) ?>]" rows="3"><?= h((string)$fval) ?></textarea>
                      <?php else: ?>
                        <input class="form-control form-control-sm" type="<?= ($field['type'] ?? '') === 'number' ? 'number' : 'text' ?>" name="cfg[<?= h($fkey) ?>]" value="<?= h((string)$fval) ?>" />
                      <?php endif; ?>
                    </div>
                  <?php endforeach; ?>
                  <div class="col-12"><button class="btn btn-primary btn-sm" type="submit">Salvar configurações</button></div>
                </form>
              </div></div>
            <?php endif; ?>
            <div class="small text-secondary mb-4">
              Escopos: <code><?= h($expScopes ? implode(', ', $expScopes) : 'nenhum') ?></code> ·
              Integração extra via Painel Master · Painel v<?= h($painelVer) ?> · <?= h(moduleDisplayName($expModule)) ?> v<?= h($expModule['version']) ?> ·
              © <?= date('Y') ?> Edgar Meireles · <a href="https://github.com/ICCodeLib/-Map-OS---Painel-Extra" target="_blank" rel="noopener">GitHub</a>
            </div>
          <?php endif; ?>
        <?php endif; ?>

      <?php elseif ($page === 'installations'): ?>
        <?php
          $editInstId = (int)($_GET['edit'] ?? 0);
          $editInst = null;
          foreach ($installations as $candInst) {
              if ((int)$candInst['id'] === $editInstId) { $editInst = $candInst; break; }
          }
        ?>
        <div class="mb-4">
          <h1 class="h4 fw-bold mb-0">Instalações &amp; Conexão API / FTP</h1>
        </div>

        <?php if ($isAdmin && $editInst): ?>
          <div class="card border mb-4 pm-card-780">
            <div class="card-header bg-transparent py-3 d-flex justify-content-between align-items-center">
              <h2 class="h6 fw-semibold mb-0"><i class="bx bx-edit me-1"></i>Editar conexão da base — <?= h($editInst['name']) ?></h2>
              <a class="btn btn-outline-secondary btn-sm" href="index.php?page=installations">Cancelar</a>
            </div>
            <div class="card-body">
              <form method="post" class="row g-3">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                <input type="hidden" name="action" value="update_installation" />
                <input type="hidden" name="installation_id" value="<?= (int)$editInst['id'] ?>" />
                <div class="col-md-6">
                  <label class="form-label small fw-semibold">Nome da Instalação</label>
                  <input class="form-control form-control-sm" name="name" value="<?= h($editInst['name']) ?>" required />
                </div>
                <div class="col-md-6">
                  <label class="form-label small fw-semibold">Versão da base</label>
                  <input class="form-control form-control-sm font-mono" name="mapos_version" value="<?= h($editInst['mapos_version']) ?>" required />
                </div>
                <div class="col-md-7">
                  <label class="form-label small fw-semibold">URL da base</label>
                  <input class="form-control form-control-sm font-mono" name="url" value="<?= h($editInst['url']) ?>" required placeholder="https://exemplo.com.br" />
                </div>
                <div class="col-md-5">
                  <label class="form-label small fw-semibold">Rota da API da base</label>
                  <input class="form-control form-control-sm font-mono" name="api_docs_path" value="<?= h((string)($editInst['api_docs_path'] ?: '/api/docs/openapi.json')) ?>" placeholder="/api/v1 ou /api/docs/openapi.json" />
                </div>
                <div class="col-12">
                  <label class="form-label small fw-semibold">Caminho físico no servidor</label>
                  <input class="form-control form-control-sm font-mono" name="mapos_root_path" value="<?= h((string)($editInst['mapos_root_path'] ?? '')) ?>" placeholder="/home/usuario/public_html" />
                </div>
                <div class="col-12">
                  <label class="form-label small fw-semibold">Token da API (opcional)</label>
                  <input class="form-control form-control-sm font-mono" type="password" name="api_token" placeholder="<?= !empty($editInst['api_token_enc']) ? 'Configurado' : 'Vazio = capturar pelo login abaixo' ?>" />
                  <div class="form-text">Requer <code>API_ENABLED=true</code> no <code>.env</code> da base.</div>
                </div>
                <div class="col-md-6">
                  <label class="form-label small fw-semibold">E-mail / usuário da base</label>
                  <input class="form-control form-control-sm" type="email" name="mapos_login_email" value="<?= h((string)($editInst['mapos_login_email'] ?? '')) ?>" placeholder="admin@suaempresa.com.br" />
                </div>
                <div class="col-md-6">
                  <label class="form-label small fw-semibold">Senha da base (vazio = manter)</label>
                  <input class="form-control form-control-sm" type="password" name="mapos_login_password" placeholder="<?= !empty($editInst['mapos_login_pass_enc']) ? 'Salva' : 'Senha da base' ?>" />
                </div>
                <div class="col-12">
                  <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="tls_inseguro" value="1" id="pmTlsInseguro" <?= !empty($editInst['tls_inseguro']) ? 'checked' : '' ?> />
                    <label class="form-check-label small" for="pmTlsInseguro">Certificado HTTPS da base não confere (autoassinado ou vencido)</label>
                  </div>
                  <div class="form-text">Só ligue se o certificado da base estiver assim e não der para corrigir agora. Fica registrado na auditoria.</div>
                </div>
                <div class="col-12 d-flex flex-wrap gap-2">
                  <button class="btn btn-primary btn-sm px-3" type="submit">Salvar conexão e login da base</button>
                  <button class="btn btn-outline-success btn-sm" type="submit" name="action" value="capture_mapos_token"><i class="bx bx-key me-1"></i>Capturar Token da API agora</button>
                  <a class="btn btn-outline-secondary btn-sm" href="index.php?page=installations">Fechar</a>
                </div>
              </form>
            </div>
          </div>
        <?php endif; ?>

        <?php if ($isAdmin): ?>
          <div class="row g-3 mb-4">
            <div class="col-12 col-xl-6">
              <div class="card border h-100">
                <div class="card-body">
                  <h2 class="h6 fw-semibold mb-3">Diretório base de varredura FTP</h2>
                  <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                    <input type="hidden" name="action" value="scan_ftp" />
                    <div class="mb-3">
                      <label class="form-label small fw-semibold">Caminho raiz para procurar instalações</label>
                      <input class="form-control font-mono form-control-sm" name="ftp_base_dir" value="<?= h($ftpBaseDir) ?>" required />
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                      <button class="btn btn-outline-secondary btn-sm" type="submit" name="register_found" value="0">Escanear pastas</button>
                      <button class="btn btn-primary btn-sm" type="submit" name="register_found" value="1">Escanear e Cadastrar/Atualizar</button>
                    </div>
                  </form>
                  <?php if (is_array($scannedResults)): ?>
                    <div class="mt-3 pt-3 border-top small">
                      <div class="fw-semibold mb-2"><?= count($scannedResults) ?> pasta(s) de base localizada(s):</div>
                      <ul class="mb-0 ps-3">
                        <?php foreach ($scannedResults as $s): ?>
                          <li class="mb-1 text-break"><strong><?= h($s['name']) ?></strong> · <code><?= h($s['url']) ?></code> · <code><?= h($s['path']) ?></code></li>
                        <?php endforeach; ?>
                      </ul>
                    </div>
                  <?php endif; ?>
                </div>
              </div>
            </div>

            <div class="col-12 col-xl-6">
              <div class="card border h-100">
                <div class="card-body">
                  <h2 class="h6 fw-semibold mb-3">Cadastrar Instalação Manualmente</h2>
                  <form method="post" class="row g-2">
                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                    <input type="hidden" name="action" value="create_installation" />
                    <div class="col-md-6">
                      <input class="form-control form-control-sm" name="name" required placeholder="Nome (ex: MapOS Loja 1)" />
                    </div>
                    <div class="col-md-6">
                      <input class="form-control form-control-sm font-mono" name="url" required placeholder="https://meumapos.com.br" />
                    </div>
                    <div class="col-md-4">
                      <input class="form-control form-control-sm font-mono" name="mapos_version" value="6.0.0" placeholder="Versão" />
                    </div>
                    <div class="col-md-8">
                      <input class="form-control form-control-sm font-mono" name="mapos_root_path" placeholder="Caminho FTP (opcional)" />
                    </div>
                    <div class="col-md-6">
                      <input class="form-control form-control-sm" type="email" name="mapos_login_email" placeholder="E-mail MapOS (para abrir telas)" />
                    </div>
                    <div class="col-md-6">
                      <input class="form-control form-control-sm" type="password" name="mapos_login_password" placeholder="Senha MapOS (opcional)" />
                    </div>
                    <div class="col-12">
                      <input class="form-control form-control-sm font-mono" type="password" name="api_token" placeholder="Token Bearer da APIv2 (opcional)" />
                    </div>
                    <div class="col-12"><div class="form-check">
                      <input class="form-check-input" type="checkbox" name="tls_inseguro" value="1" id="pmTlsInseguroNovo" />
                      <label class="form-check-label small" for="pmTlsInseguroNovo">Certificado HTTPS da base não confere (autoassinado ou vencido)</label>
                    </div></div>
                    <div class="col-12">
                      <button class="btn btn-outline-primary btn-sm" type="submit">Adicionar Instalação</button>
                    </div>
                  </form>
                </div>
              </div>
            </div>
          </div>
        <?php endif; ?>

        <div class="card border">
          <div class="card-body p-0">
            <div class="table-responsive">
              <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Instalação</th><th>URL &amp; Rota API</th><th>Caminho FTP</th><th>Ações</th></tr></thead>
                <tbody>
                  <?php foreach ($installations as $inst): ?>
                    <tr>
                      <td>
                        <div class="fw-semibold"><span class="badge text-bg-dark me-1">Módulo Base: <?= h(basePluginLabel($inst)) ?></span><button class="btn btn-link p-0 fw-semibold text-decoration-none text-reset" type="button" data-bs-toggle="collapse" data-bs-target="#instDetail-<?= (int)$inst['id'] ?>" aria-expanded="false" title="Clique para expandir os detalhes"><?= h($inst['name']) ?> <i class="bx bx-chevron-down align-middle"></i></button></div>
                        <div class="small text-secondary font-mono">Base v<?= h($inst['mapos_version']) ?> · estado: <?= h((string)($inst['status'] ?? '')) ?><?= !empty($inst['tls_inseguro']) ? ' · <span class="text-warning fw-semibold">TLS inseguro ligado</span>' : '' ?></div>
                        <?php
                          $instDeps = array_values(array_filter($deployments, static fn(array $d): bool => (int)$d['installation_id'] === (int)$inst['id']));
                          $instConnected = array_values(array_filter($instDeps, static fn(array $d): bool => ($d['connection_status'] ?? '') === 'connected'));
                        ?>
                        <div class="small text-secondary mt-1">
                          Integração com o Core: <?= !empty($inst['api_token_enc']) ? 'token da API configurado' : (!empty($inst['mapos_login_email']) ? 'login salvo (token renovável pelo Core)' : 'sem credencial da API') ?>
                          · módulos conectados: <strong><?= count($instConnected) ?></strong><?= count($instDeps) > count($instConnected) ? ' de ' . count($instDeps) . ' implantados' : '' ?>
                          <?php if (!empty($instConnected)): ?>(<?= h(implode(', ', array_map(static fn(array $d): string => moduleDisplayName($d) . ' v' . (string)$d['installed_version'], $instConnected))) ?>)<?php endif; ?>
                        </div>
                        <?php
                          $instActiveKeys = 0;
                          foreach ($moduleKeysByPair as $pairKey => $mkRow) {
                              if (str_starts_with((string)$pairKey, (int)$inst['id'] . '|') && !empty($mkRow['active'])) $instActiveKeys++;
                          }
                          $baseConnections = baseModuleConnections($inst, $instDeps, $instActiveKeys);
                        ?>
                        <div class="d-flex flex-wrap gap-1 mt-2" aria-label="Conexões possíveis do módulo base">
                          <?php foreach ($baseConnections as $conn): ?>
                            <span class="badge <?= !empty($conn['active']) ? 'text-bg-success' : 'text-bg-secondary' ?>" title="<?= h((string)$conn['description'] . ' — ' . (string)$conn['detail']) ?>">
                              <?= !empty($conn['active']) ? '●' : '○' ?> <?= h((string)$conn['label']) ?><?= !empty($conn['active']) ? ' ativa' : ' inativa' ?>
                            </span>
                          <?php endforeach; ?>
                        </div>
                        <div class="collapse" id="instDetail-<?= (int)$inst['id'] ?>">
                        <div class="small text-secondary mt-1">
                          <?php foreach ($baseConnections as $conn): ?>
                            <span class="<?= !empty($conn['active']) ? 'text-success' : 'text-secondary' ?>"><?= h((string)$conn['label']) ?>: <?= h((string)$conn['detail']) ?></span><?= $conn !== end($baseConnections) ? ' · ' : '' ?>
                          <?php endforeach; ?>
                        </div>
                        <?php if (!empty($inst['last_test_message'])): ?>
                          <div class="small <?= ($inst['last_test_status'] ?? '') === 'online' ? 'text-success' : 'text-warning' ?> mt-1"><?= h((string)$inst['last_test_message']) ?></div>
                        <?php endif; ?>
                        </div>
                      </td>
                      <td>
                        <div><code><?= h($inst['url']) ?></code></div>
                        <div class="small text-secondary font-mono">API: <?= h((string)($inst['api_docs_path'] ?: '/api/docs/openapi.json')) ?> · Token: <?= !empty($inst['api_token_enc']) ? 'Configurado' : 'Não definido' ?></div>
                      </td>
                      <td><code><?= h($inst['mapos_root_path'] ?: '—') ?></code></td>
                      <td>
                        <?php if ($isAdmin): ?>
                          <div class="d-flex flex-wrap gap-2">
                            <a class="btn btn-primary btn-sm text-nowrap" href="index.php?page=installations&amp;edit=<?= (int)$inst['id'] ?>">
                              <i class="bx bx-edit me-1"></i>Editar URL / API
                            </a>
                            <a class="btn btn-outline-secondary btn-sm text-nowrap" href="index.php?page=workbench&amp;tab=github&amp;inst_id=<?= (int)$inst['id'] ?>"><i class="bx bx-git-branch me-1"></i>Restaurar original (GitHub)</a>
                            <a class="btn btn-outline-danger btn-sm text-nowrap" href="index.php?page=workbench&amp;tab=fabrica&amp;inst_id=<?= (int)$inst['id'] ?>" title="Restaurar em lote os arquivos da base alterados pelos módulos, com backup prévio"><i class="bx bx-reset me-1"></i>Modo de fábrica</a>
                            <form method="post" class="m-0">
                              <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                              <input type="hidden" name="action" value="test_installation_api" />
                              <input type="hidden" name="installation_id" value="<?= (int)$inst['id'] ?>" />
                              <button class="btn btn-outline-secondary btn-sm text-nowrap" type="submit">Testar API</button>
                            </form>
                          </div>
                        <?php else: ?>
                          <span class="small text-secondary">—</span>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

      <?php elseif ($page === 'finance' && !financialControlEnabled($db)): ?>
        <div class="card border"><div class="card-body small text-secondary">Controle financeiro <strong>desativado</strong> em Administração.</div></div>
      <?php elseif ($page === 'finance'): ?>
        <div class="mb-4">
          <h1 class="h4 fw-bold mb-0">Financeiro SaaS</h1>
        </div>

        <?php if ($isAdmin && !empty($installations)): ?>
          <div class="card border mb-4 pm-card-680">
            <div class="card-body">
              <h2 class="h6 fw-semibold mb-3">Atribuir / Editar Plano SaaS</h2>
              <form method="post" class="row g-3">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                <input type="hidden" name="action" value="save_subscription" />
                <div class="col-12">
                  <label class="form-label small fw-semibold">Instalação</label>
                  <select class="form-select form-select-sm" name="installation_id">
                    <?php foreach ($installations as $inst): ?>
                      <option value="<?= (int)$inst['id'] ?>"><?= h($inst['name']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-6">
                  <label class="form-label small fw-semibold">Nome do Cliente</label>
                  <input class="form-control form-control-sm" name="client_name" required placeholder="Empresa Cliente Ltda" />
                </div>
                <div class="col-md-6">
                  <label class="form-label small fw-semibold">Plano</label>
                  <select class="form-select form-select-sm" name="plan_name">
                    <option value="Basico">Básico</option>
                    <option value="Profissional" selected>Profissional</option>
                    <option value="Enterprise">Enterprise</option>
                  </select>
                </div>
                <div class="col-6">
                  <label class="form-label small fw-semibold">Valor Mensal (R$)</label>
                  <input class="form-control form-control-sm tabular-nums" name="price_reais" value="149.00" required />
                </div>
                <div class="col-6">
                  <label class="form-label small fw-semibold">Dia de Vencimento</label>
                  <input class="form-control form-control-sm tabular-nums" name="due_day" type="number" min="1" max="28" value="10" required />
                </div>
                <div class="col-12">
                  <button class="btn btn-primary btn-sm px-3" type="submit">Salvar assinatura</button>
                </div>
              </form>
            </div>
          </div>
        <?php endif; ?>

        <div class="card border mb-4">
          <div class="card-header bg-transparent py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h2 class="h6 fw-semibold mb-0">Assinaturas Ativas</h2>
            <span class="small fw-semibold text-success tabular-nums">MRR: <?= h(formatBRL($mrrCents)) ?></span>
          </div>
          <div class="card-body p-0">
            <div class="table-responsive">
              <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Cliente / Instalação</th><th>Plano</th><th>Valor</th><th>Status</th><th>Ações</th></tr></thead>
                <tbody>
                  <?php foreach ($subscriptions as $sub): ?>
                    <tr>
                      <td><div class="fw-semibold"><?= h($sub['client_name']) ?></div><div class="small text-secondary"><?= h($sub['inst_name']) ?></div></td>
                      <td><?= h($sub['plan_name']) ?></td>
                      <td class="text-nowrap font-mono tabular-nums"><?= h(formatBRL((int)$sub['monthly_price_cents'])) ?></td>
                      <td class="text-nowrap fw-semibold small"><?= h($sub['status']) ?></td>
                      <td>
                        <?php if ($isAdmin): ?>
                          <div class="d-flex flex-wrap gap-2">
                            <form method="post" class="m-0">
                              <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                              <input type="hidden" name="action" value="create_invoice" />
                              <input type="hidden" name="subscription_id" value="<?= (int)$sub['id'] ?>" />
                              <button class="btn btn-outline-secondary btn-sm text-nowrap" type="submit">Gerar Fatura</button>
                            </form>
                            <form method="post" class="m-0">
                              <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                              <input type="hidden" name="action" value="toggle_sub_status" />
                              <input type="hidden" name="subscription_id" value="<?= (int)$sub['id'] ?>" />
                              <input type="hidden" name="next_status" value="<?= $sub['status'] === 'suspenso' ? 'em_dia' : 'suspenso' ?>" />
                              <button class="btn btn-outline-secondary btn-sm text-nowrap" type="submit"><?= $sub['status'] === 'suspenso' ? 'Reativar' : 'Suspender' ?></button>
                            </form>
                          </div>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="card border">
          <div class="card-header bg-transparent py-3"><h2 class="h6 fw-semibold mb-0">Faturas Emitidas</h2></div>
          <div class="card-body p-0">
            <div class="table-responsive">
              <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Cliente</th><th>Referência</th><th>Valor</th><th>Status</th><th>Ação</th></tr></thead>
                <tbody>
                  <?php foreach ($invoices as $inv): ?>
                    <tr>
                      <td><?= h($inv['client_name']) ?></td>
                      <td class="font-mono"><?= h($inv['reference_month']) ?></td>
                      <td class="font-mono tabular-nums text-nowrap"><?= h(formatBRL((int)$inv['amount_cents'])) ?></td>
                      <td class="fw-semibold small"><?= h($inv['status']) ?></td>
                      <td>
                        <?php if ($isAdmin && $inv['status'] !== 'pago'): ?>
                          <form method="post" class="m-0">
                            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                            <input type="hidden" name="action" value="pay_invoice" />
                            <input type="hidden" name="invoice_id" value="<?= (int)$inv['id'] ?>" />
                            <button class="btn btn-success btn-sm text-nowrap" type="submit">Confirmar Pagamento</button>
                          </form>
                        <?php else: ?>
                          <span class="text-secondary">—</span>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>


        <?php
          // ===== Frente C: faturamento de módulos + créditos =====
          ensureBillingSchema($db);
          ensureCreditSchema($db);
          if ($isAdmin && getSetting($db, 'credit_daily_auto_process', '1') === '1') {
              try { creditProcessDay($db, date('Y-m-d'), $currentUser); } catch (Throwable $e) {}
          }
          $billingPrices = frenteCDbAll($db,
              'SELECT p.*, i.name AS installation_name FROM ext_module_prices p
               LEFT JOIN ext_installations i ON i.id = p.installation_id
               ORDER BY p.module_slug ASC, p.installation_id ASC');
          $billingInvoices = billingListInvoices($db, ['limit' => 50]);
          $billingReport = billingReports($db,
              preg_match('/^\d{4}-\d{2}$/', (string)($_GET['billing_from'] ?? '')) ? (string)$_GET['billing_from'] : '',
              preg_match('/^\d{4}-\d{2}$/', (string)($_GET['billing_to'] ?? '')) ? (string)$_GET['billing_to'] : '');
          $creditReport = creditReports($db);
          $creditLedger = creditStatement($db, null, 50);
          $overdueWarning = billingOverdueWarning($db);
          $lowBalanceWarning = creditLowBalanceWarning($db);
          $priceModuleOptions = [['slug' => 'base', 'label' => 'Módulo base (qualquer base)']];
          foreach ($modules as $pm) {
              if (moduleTargetIsPainel($pm)) continue;
              $priceModuleOptions[] = ['slug' => (string)$pm['slug'], 'label' => moduleDisplayName($pm) . ' (' . $pm['slug'] . ')'];
          }
        ?>
        <div class="mt-5 mb-3" id="billing-modules">
          <h2 class="h5 fw-bold mb-0">Faturamento de módulos</h2>
        </div>
        <?php if ($overdueWarning): ?>
          <div class="alert alert-warning small py-2 px-3"><?= h($overdueWarning['message']) ?> <a href="#billing-invoices">Ver faturas</a></div>
        <?php endif; ?>
        <?php if ($lowBalanceWarning): ?>
          <div class="alert alert-warning small py-2 px-3"><?= h($lowBalanceWarning['message']) ?> <a href="#credits">Ver créditos</a></div>
        <?php endif; ?>

        <div class="card border mb-4" id="billing-prices">
          <div class="card-header bg-transparent py-3"><h3 class="h6 fw-semibold mb-0">Preços por módulo</h3></div>
          <div class="card-body">
            <?php if ($isAdmin): ?>
              <form method="post" class="row g-2 align-items-end mb-3">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                <input type="hidden" name="action" value="billing_save_price" />
                <div class="col-12 col-md-4">
                  <label class="form-label small fw-semibold">Módulo</label>
                  <select class="form-select form-select-sm" name="module_slug" required>
                    <?php foreach ($priceModuleOptions as $opt): ?>
                      <option value="<?= h($opt['slug']) ?>"><?= h($opt['label']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-12 col-md-3">
                  <label class="form-label small fw-semibold">Vale para</label>
                  <select class="form-select form-select-sm" name="installation_id">
                    <option value="0">Padrão do catálogo (todas)</option>
                    <?php foreach ($installations as $inst): ?>
                      <option value="<?= (int)$inst['id'] ?>">Só <?= h($inst['name']) ?> (sobrescrita)</option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-6 col-md-2">
                  <label class="form-label small fw-semibold">Preço (R$)</label>
                  <input class="form-control form-control-sm tabular-nums" name="price_reais" placeholder="49,90" required />
                </div>
                <div class="col-6 col-md-2">
                  <label class="form-label small fw-semibold">Período</label>
                  <select class="form-select form-select-sm" name="period_type">
                    <?php foreach (billingPeriodTypes() as $pk => $pl): ?>
                      <option value="<?= h($pk) ?>"><?= h($pl) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-6 col-md-1">
                  <div class="form-check small"><input class="form-check-input" type="checkbox" name="active" value="1" checked id="pmPriceActive" /><label class="form-check-label" for="pmPriceActive">Ativo</label></div>
                </div>
                <div class="col-12 col-md-9">
                  <input class="form-control form-control-sm" name="notes" placeholder="Observação (opcional)" />
                </div>
                <div class="col-12 col-md-3"><button class="btn btn-primary btn-sm w-100" type="submit">Salvar preço</button></div>
              </form>
            <?php endif; ?>
            <div class="table-responsive">
              <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Módulo</th><th>Vale para</th><th>Preço</th><th>Período</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                  <?php if (empty($billingPrices)): ?><tr><td colspan="6" class="small text-secondary">Nenhum preço cadastrado.</td></tr><?php endif; ?>
                  <?php foreach ($billingPrices as $price): ?>
                    <tr>
                      <td><code><?= h($price['module_slug']) ?></code><?php if (!empty($price['notes'])): ?><div class="small text-secondary"><?= h($price['notes']) ?></div><?php endif; ?></td>
                      <td><?= (int)$price['installation_id'] === 0 ? 'Padrão do catálogo' : h((string)$price['installation_name']) ?></td>
                      <td class="tabular-nums text-nowrap"><?= h(formatBRL((int)$price['price_cents'])) ?></td>
                      <td><?= h(billingPeriodTypes()[$price['period_type']] ?? $price['period_type']) ?></td>
                      <td><?= !empty($price['active']) ? '<span class="text-success fw-semibold small">Ativo</span>' : '<span class="text-secondary small">Inativo</span>' ?></td>
                      <td><?php if ($isAdmin): ?>
                        <form method="post" class="m-0" onsubmit="return confirm('Remover este preço?')">
                          <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                          <input type="hidden" name="action" value="billing_delete_price" />
                          <input type="hidden" name="price_id" value="<?= (int)$price['id'] ?>" />
                          <button class="btn btn-outline-danger btn-sm" type="submit">Remover</button>
                        </form><?php endif; ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="card border mb-4" id="billing-invoices">
          <div class="card-header bg-transparent py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h3 class="h6 fw-semibold mb-0">Faturas de módulos</h3>
            <span class="small text-secondary">Em aberto: <strong class="tabular-nums"><?= h(formatBRL((int)($billingReport['totals']['open_cents'] ?? 0))) ?></strong> · Vencido: <strong class="tabular-nums text-warning"><?= h(formatBRL((int)$billingReport['overdueTotalCents'])) ?></strong></span>
          </div>
          <div class="card-body">
            <?php if ($isAdmin): ?>
              <div class="row g-3 mb-3">
                <form method="post" class="col-12 col-md-6 row g-2 align-items-end">
                  <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                  <input type="hidden" name="action" value="billing_generate_period" />
                  <div class="col-7"><label class="form-label small fw-semibold">Gerar faturas do período (todas)</label>
                    <input class="form-control form-control-sm" type="month" name="reference_period" value="<?= date('Y-m') ?>" required /></div>
                  <div class="col-5"><button class="btn btn-primary btn-sm w-100" type="submit">Gerar do período</button></div>
                </form>
                <form method="post" class="col-12 col-md-6 row g-2 align-items-end">
                  <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                  <input type="hidden" name="action" value="billing_generate_invoice" />
                  <div class="col-5"><label class="form-label small fw-semibold">Fatura manual</label>
                    <select class="form-select form-select-sm" name="installation_id">
                      <?php foreach ($installations as $inst): ?><option value="<?= (int)$inst['id'] ?>"><?= h($inst['name']) ?></option><?php endforeach; ?>
                    </select></div>
                  <div class="col-4"><input class="form-control form-control-sm" type="month" name="reference_period" value="<?= date('Y-m') ?>" required /></div>
                  <div class="col-3"><button class="btn btn-outline-primary btn-sm w-100" type="submit">Gerar</button></div>
                </form>
              </div>
            <?php endif; ?>
            <div class="table-responsive">
              <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Fatura</th><th>Empresa</th><th>Período / vencimento</th><th>Itens</th><th>Total / saldo</th><th>Status</th><th>Ações</th></tr></thead>
                <tbody>
                  <?php if (empty($billingInvoices)): ?><tr><td colspan="7" class="small text-secondary">Nenhuma fatura de módulos gerada.</td></tr><?php endif; ?>
                  <?php foreach ($billingInvoices as $inv): ?>
                    <tr>
                      <td class="font-mono">#<?= (int)$inv['id'] ?></td>
                      <td><div class="fw-semibold"><?= h($inv['client_name']) ?></div><div class="small text-secondary"><?= h((string)$inv['installation_name']) ?></div></td>
                      <td class="text-nowrap"><?= h($inv['reference_period']) ?><div class="small text-secondary">vence <?= h(date('d/m/Y', strtotime((string)$inv['due_date']))) ?><?= (int)$inv['days_overdue'] > 0 ? ' · ' . (int)$inv['days_overdue'] . ' dia(s) de atraso' : '' ?></div></td>
                      <td class="small"><?php foreach ($inv['items'] as $item): ?>
                        <div><?= h($item['module_name']) ?> <span class="text-secondary">(<?= h($item['period_type']) ?>)</span> — <span class="tabular-nums"><?= h(formatBRL((int)$item['total_cents'])) ?></span></div>
                      <?php endforeach; ?>
                      <?php foreach ($inv['payments'] as $pay): ?>
                        <div class="text-success">Pago <?= h(formatBRL((int)$pay['amount_cents'])) ?> em <?= h(date('d/m/Y', strtotime((string)$pay['paid_at']))) ?> via <?= h($pay['method']) ?> por <?= h($pay['recorded_by']) ?><?= !empty($pay['notes']) ? ' — ' . h($pay['notes']) : '' ?></div>
                      <?php endforeach; ?>
                      <?php if ($inv['status'] === 'cancelada' && !empty($inv['cancel_reason'])): ?><div class="text-danger">Cancelada: <?= h($inv['cancel_reason']) ?></div><?php endif; ?>
                      </td>
                      <td class="tabular-nums text-nowrap"><?= h(formatBRL((int)$inv['total_cents'])) ?><div class="small text-secondary">saldo <?= h(formatBRL((int)$inv['balance_cents'])) ?></div></td>
                      <td><span class="badge <?= $inv['status'] === 'paga' ? 'text-bg-success' : ($inv['status'] === 'vencida' ? 'text-bg-warning' : ($inv['status'] === 'cancelada' ? 'text-bg-secondary' : 'text-bg-primary')) ?>"><?= h(billingInvoiceStatuses()[$inv['status']] ?? $inv['status']) ?></span></td>
                      <td>
                        <?php if ($isAdmin && in_array($inv['status'], ['aberta', 'vencida'], true)): ?>
                          <form method="post" class="d-flex flex-wrap gap-1 mb-1">
                            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                            <input type="hidden" name="action" value="billing_register_payment" />
                            <input type="hidden" name="invoice_id" value="<?= (int)$inv['id'] ?>" />
                            <input class="form-control form-control-sm tabular-nums pm-input-110" name="amount_reais" placeholder="Valor (vazio=total)" />
                            <input class="form-control form-control-sm pm-input-140" type="date" name="paid_at" value="<?= date('Y-m-d') ?>" />
                            <input class="form-control form-control-sm pm-input-110" name="method" placeholder="PIX, boleto..." />
                            <input class="form-control form-control-sm pm-input-160" name="notes" placeholder="Observação" />
                            <button class="btn btn-success btn-sm" type="submit">Baixar</button>
                          </form>
                          <form method="post" class="d-flex flex-wrap gap-1" onsubmit="return confirm('Cancelar esta fatura?')">
                            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                            <input type="hidden" name="action" value="billing_cancel_invoice" />
                            <input type="hidden" name="invoice_id" value="<?= (int)$inv['id'] ?>" />
                            <input class="form-control form-control-sm pm-input-220" name="cancel_reason" placeholder="Motivo do cancelamento" required />
                            <button class="btn btn-outline-danger btn-sm" type="submit">Cancelar</button>
                          </form>
                        <?php else: ?><span class="text-secondary">—</span><?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="card border mb-4" id="billing-reports">
          <div class="card-header bg-transparent py-3"><h3 class="h6 fw-semibold mb-0">Relatórios de faturamento e créditos</h3></div>
          <div class="card-body small">
            <form method="get" class="row g-2 align-items-end mb-3">
              <input type="hidden" name="page" value="finance" />
              <div class="col-5 col-md-3"><label class="form-label small fw-semibold">De (mês)</label>
                <input class="form-control form-control-sm" type="month" name="billing_from" value="<?= h((string)($_GET['billing_from'] ?? '')) ?>" /></div>
              <div class="col-5 col-md-3"><label class="form-label small fw-semibold">Até (mês)</label>
                <input class="form-control form-control-sm" type="month" name="billing_to" value="<?= h((string)($_GET['billing_to'] ?? '')) ?>" /></div>
              <div class="col-2 col-md-2"><button class="btn btn-outline-secondary btn-sm w-100" type="submit">Filtrar</button></div>
            </form>
            <div class="row g-3">
              <div class="col-12 col-lg-4"><h4 class="h6 fw-semibold">Por módulo</h4>
                <?php if (empty($billingReport['byModule'])): ?><p class="text-secondary">Sem faturamento no período.</p><?php endif; ?>
                <?php foreach ($billingReport['byModule'] as $r): ?>
                  <div class="d-flex justify-content-between gap-2 border-bottom py-1"><span class="text-break"><?= h($r['module_name']) ?> <span class="text-secondary">(<?= h($r['period_type']) ?>, <?= (int)$r['invoices'] ?> fatura(s))</span></span><strong class="tabular-nums text-nowrap"><?= h(formatBRL((int)$r['billed_cents'])) ?></strong></div>
                <?php endforeach; ?></div>
              <div class="col-12 col-lg-4"><h4 class="h6 fw-semibold">Por empresa/instalação</h4>
                <?php if (empty($billingReport['byInstallation'])): ?><p class="text-secondary">Sem faturamento no período.</p><?php endif; ?>
                <?php foreach ($billingReport['byInstallation'] as $r): ?>
                  <div class="border-bottom py-1"><div class="d-flex justify-content-between gap-2"><span class="text-break"><?= h((string)($r['client_name'] ?: $r['installation_name'])) ?></span><strong class="tabular-nums text-nowrap"><?= h(formatBRL((int)$r['billed_cents'])) ?></strong></div>
                  <div class="text-secondary">recebido <?= h(formatBRL((int)$r['paid_cents'])) ?> · em aberto <?= h(formatBRL((int)$r['open_cents'])) ?></div></div>
                <?php endforeach; ?></div>
              <div class="col-12 col-lg-4"><h4 class="h6 fw-semibold">Inadimplência</h4>
                <?php if (empty($billingReport['overdue'])): ?><p class="text-secondary">Nenhuma fatura vencida.</p><?php endif; ?>
                <?php foreach ($billingReport['overdue'] as $r): ?>
                  <div class="d-flex justify-content-between gap-2 border-bottom py-1"><span class="text-break">#<?= (int)$r['id'] ?> <?= h($r['client_name']) ?> <span class="text-warning"><?= (int)$r['days_overdue'] ?> dia(s)</span></span><strong class="tabular-nums text-nowrap"><?= h(formatBRL((int)$r['balance_cents'])) ?></strong></div>
                <?php endforeach; ?></div>
            </div>
          </div>
        </div>

        <div class="card border mb-4" id="credits">
          <div class="card-header bg-transparent py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h3 class="h6 fw-semibold mb-0">Créditos por empresa</h3>
            <span class="small text-secondary">1 crédito = 1 centavo · saldo baixo abaixo de <?= h(formatBRL((int)$creditReport['lowBalanceLimitCents'])) ?></span>
          </div>
          <div class="card-body">
            <div class="row g-2 mb-3">
              <?php foreach ($creditReport['balances'] as $bal): ?>
                <div class="col-6 col-md-4 col-lg-3"><div class="border rounded p-2 h-100">
                  <div class="small text-secondary text-break"><?= h($bal['installation_name']) ?></div>
                  <div class="fw-bold tabular-nums <?= (int)$bal['balance_cents'] < 0 ? 'text-danger' : (!empty($bal['low_balance']) ? 'text-warning' : 'text-success') ?>"><?= h(formatBRL((int)$bal['balance_cents'])) ?></div>
                  <div class="small text-secondary tabular-nums"><?= (int)$bal['balance_cents'] ?> créditos<?= !empty($bal['low_balance']) ? ' · saldo baixo' : '' ?></div>
                </div></div>
              <?php endforeach; ?>
            </div>
            <?php if ($isAdmin): ?>
              <div class="row g-3 mb-3">
                <form method="post" class="col-12 col-lg-6 row g-2 align-items-end">
                  <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                  <input type="hidden" name="action" value="credit_add" />
                  <div class="col-12 fw-semibold small">Incluir créditos (manual)</div>
                  <div class="col-5"><select class="form-select form-select-sm" name="installation_id">
                    <?php foreach ($installations as $inst): ?><option value="<?= (int)$inst['id'] ?>"><?= h($inst['name']) ?></option><?php endforeach; ?></select></div>
                  <div class="col-3"><input class="form-control form-control-sm tabular-nums" name="amount_reais" placeholder="R$ 50,00" required /></div>
                  <div class="col-4"><input class="form-control form-control-sm" name="reason" placeholder="Motivo" required /></div>
                  <div class="col-12"><button class="btn btn-primary btn-sm" type="submit">Incluir créditos</button></div>
                </form>
                <form method="post" class="col-12 col-lg-6 row g-2 align-items-end">
                  <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                  <input type="hidden" name="action" value="credit_process_day" />
                  <div class="col-12 fw-semibold small">Processar débito diário (idempotente)</div>
                  <div class="col-6"><input class="form-control form-control-sm" type="date" name="process_date" value="<?= date('Y-m-d') ?>" required /></div>
                  <div class="col-6"><button class="btn btn-outline-primary btn-sm w-100" type="submit">Processar dia</button></div>
                </form>
                <form method="post" class="col-12 col-lg-6 row g-2 align-items-end">
                  <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                  <input type="hidden" name="action" value="credit_adjust" />
                  <div class="col-12 fw-semibold small">Ajuste manual (+/-)</div>
                  <div class="col-5"><select class="form-select form-select-sm" name="installation_id">
                    <?php foreach ($installations as $inst): ?><option value="<?= (int)$inst['id'] ?>"><?= h($inst['name']) ?></option><?php endforeach; ?></select></div>
                  <div class="col-3"><input class="form-control form-control-sm tabular-nums" name="amount_reais" placeholder="-5,00" required /></div>
                  <div class="col-4"><input class="form-control form-control-sm" name="reason" placeholder="Motivo" required /></div>
                  <div class="col-12"><button class="btn btn-outline-secondary btn-sm" type="submit">Registrar ajuste</button></div>
                </form>
                <form method="post" class="col-12 col-lg-6 row g-2 align-items-end">
                  <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                  <input type="hidden" name="action" value="credit_settings" />
                  <div class="col-12 fw-semibold small">Configurações de créditos</div>
                  <div class="col-5"><label class="form-label small">Aviso de saldo baixo (R$)</label>
                    <input class="form-control form-control-sm tabular-nums" name="low_balance_reais" value="<?= h(number_format((int)$creditReport['lowBalanceLimitCents'] / 100, 2, ',', '.')) ?>" /></div>
                  <div class="col-7"><div class="form-check small"><input class="form-check-input" type="checkbox" name="daily_auto_process" value="1" id="pmCreditAuto" <?= getSetting($db, 'credit_daily_auto_process', '1') === '1' ? 'checked' : '' ?> /><label class="form-check-label" for="pmCreditAuto">Processar o dia ao abrir o Financeiro</label></div></div>
                  <div class="col-12"><button class="btn btn-outline-secondary btn-sm" type="submit">Salvar configurações</button>
                  <span class="small text-secondary ms-2">Saldo insuficiente não bloqueia módulo.</span></div>
                </form>
              </div>
            <?php endif; ?>
            <h4 class="h6 fw-semibold">Extrato (mais recentes no topo)</h4>
            <div class="table-responsive">
              <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Quando</th><th>Empresa</th><th>Tipo</th><th>Módulo / referência</th><th>Valor</th><th>Saldo após</th><th>Motivo / quem</th><th></th></tr></thead>
                <tbody>
                  <?php if (empty($creditLedger)): ?><tr><td colspan="8" class="small text-secondary">Nenhum lançamento de créditos.</td></tr><?php endif; ?>
                  <?php foreach ($creditLedger as $entry): ?>
                    <tr>
                      <td class="text-nowrap small"><?= h(date('d/m/Y H:i', strtotime((string)$entry['created_at']))) ?></td>
                      <td><?= h((string)$entry['installation_name']) ?></td>
                      <td><span class="badge <?= $entry['entry_type'] === 'credito' ? 'text-bg-success' : ($entry['entry_type'] === 'debito_uso' ? 'text-bg-warning' : 'text-bg-secondary') ?>"><?= h($entry['entry_type']) ?></span><div class="small text-secondary"><?= h($entry['source']) ?></div></td>
                      <td class="small"><?php if (!empty($entry['module_slug'])): ?><code><?= h($entry['module_slug']) ?></code><?php endif; ?><?= !empty($entry['reference_date']) ? ' · ' . h(date('d/m/Y', strtotime((string)$entry['reference_date']))) : '' ?></td>
                      <td class="tabular-nums text-nowrap <?= (int)$entry['amount_cents'] < 0 ? 'text-danger' : 'text-success' ?>"><?= ((int)$entry['amount_cents'] < 0 ? '-' : '+') . h(formatBRL(abs((int)$entry['amount_cents']))) ?></td>
                      <td class="tabular-nums text-nowrap"><?= h(formatBRL((int)$entry['balance_after_cents'])) ?></td>
                      <td class="small text-break"><?= h((string)($entry['reason'] ?? '')) ?><div class="text-secondary"><?= h($entry['actor_name']) ?></div></td>
                      <td><?php if ($isAdmin && $entry['entry_type'] !== 'estorno'): ?>
                        <form method="post" class="d-flex gap-1" onsubmit="return confirm('Estornar este lançamento?')">
                          <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                          <input type="hidden" name="action" value="credit_reverse" />
                          <input type="hidden" name="ledger_id" value="<?= (int)$entry['id'] ?>" />
                          <input class="form-control form-control-sm pm-input-130" name="reason" placeholder="Motivo" required />
                          <button class="btn btn-outline-danger btn-sm" type="submit">Estornar</button>
                        </form><?php endif; ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <div class="row g-3 small mt-2">
              <div class="col-12 col-lg-6"><h4 class="h6 fw-semibold">Consumo por módulo/dia</h4>
                <?php if (empty($creditReport['consumptionByModuleDay'])): ?><p class="text-secondary">Sem consumo diário registrado.</p><?php endif; ?>
                <?php foreach (array_slice($creditReport['consumptionByModuleDay'], 0, 15) as $r): ?>
                  <div class="d-flex justify-content-between gap-2 border-bottom py-1"><span><?= h(date('d/m/Y', strtotime((string)$r['reference_date']))) ?> · <code><?= h($r['module_slug']) ?></code></span><strong class="tabular-nums"><?= h(formatBRL((int)$r['consumed_cents'])) ?></strong></div>
                <?php endforeach; ?></div>
              <div class="col-12 col-lg-6"><h4 class="h6 fw-semibold">Recargas</h4>
                <?php if (empty($creditReport['recharges'])): ?><p class="text-secondary">Sem recargas registradas.</p><?php endif; ?>
                <?php foreach ($creditReport['recharges'] as $r): ?>
                  <div class="d-flex justify-content-between gap-2 border-bottom py-1"><span>Instalação #<?= (int)$r['installation_id'] ?> · <?= h($r['source']) ?> (<?= (int)$r['recharges'] ?>x)</span><strong class="tabular-nums"><?= h(formatBRL((int)$r['credited_cents'])) ?></strong></div>
                <?php endforeach; ?></div>
            </div>
          </div>
        </div>

      <?php elseif ($page === 'backups'): ?>
        <?php
          $pmRetencao = painelBackupRetencaoConfig($db);
          $pmCheckSessao = is_array($_SESSION['pm_backup_check'] ?? null) ? $_SESSION['pm_backup_check'] : [];
          $pmGatilhos = ['manual' => 'Manual', 'pre_update' => 'Antes de atualizar', 'pre_install' => 'Antes de instalar',
              'pre_uninstall' => 'Antes de desinstalar', 'pre_restore' => 'Antes de restaurar', 'importado' => 'Importado'];
          $bkpPaginas = max(1, (int)ceil($bkpFiltradoTotal / $bkpPorPagina));
          $bkpQuery = http_build_query(array_filter($bkpFiltro));
        ?>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
          <div>
            <h1 class="h4 fw-bold mb-0">Backups</h1>
            <p class="small text-secondary mb-0"><?= $backupsTotal ?> backup(s) do Painel. Baixe uma cópia e guarde fora do servidor.</p>
          </div>
          <form method="post" class="d-flex flex-wrap gap-2 m-0">
            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
            <input type="hidden" name="action" value="backup_criar" />
            <input class="form-control form-control-sm pm-input-220" name="label" placeholder="Nome (opcional)" maxlength="180" />
            <button class="btn btn-primary btn-sm fw-semibold" type="submit"><i class="bx bx-archive align-middle me-1"></i>Criar backup agora</button>
          </form>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-lg-7">
            <div class="card border h-100"><div class="card-body py-3">
              <h2 class="h6 fw-semibold mb-2">Retenção automática</h2>
              <form method="post" class="row g-2 align-items-end">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                <input type="hidden" name="action" value="backup_retencao_salvar" />
                <div class="col-4 col-md-3"><label class="form-label small mb-1">Manter os últimos</label>
                  <input class="form-control form-control-sm" type="number" min="1" max="200" name="manter" value="<?= (int)$pmRetencao['manter'] ?>" /></div>
                <div class="col-4 col-md-3"><label class="form-label small mb-1">Apagar com mais de (dias, 0 = nunca)</label>
                  <input class="form-control form-control-sm" type="number" min="0" max="3650" name="dias" value="<?= (int)$pmRetencao['dias'] ?>" /></div>
                <div class="col-4 col-md-3"><label class="form-label small mb-1">Alertar backup com mais de (dias)</label>
                  <input class="form-control form-control-sm" type="number" min="1" max="90" name="alerta_dias" value="<?= (int)$pmRetencao['alerta_dias'] ?>" /></div>
                <div class="col-12 col-md-3 d-flex gap-2">
                  <button class="btn btn-outline-primary btn-sm" type="submit">Salvar</button>
                  <button class="btn btn-outline-secondary btn-sm" type="submit" name="action" value="backup_retencao_aplicar"
                    onclick="return confirm('Aplicar a retenção agora? Backups antigos fora da regra serão apagados.')">Aplicar agora</button>
                </div>
              </form>
              <p class="small text-secondary mb-0 mt-2">Roda ao criar backup manual. Nunca apaga os mais recentes nem o restaurável mais novo.</p>
            </div></div>
          </div>
          <div class="col-lg-5">
            <div class="card border h-100"><div class="card-body py-3">
              <h2 class="h6 fw-semibold mb-2">Importar backup baixado</h2>
              <?php if ($isSuperAdmin): ?>
              <form method="post" enctype="multipart/form-data" class="d-flex flex-wrap gap-2">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                <input type="hidden" name="action" value="backup_importar" />
                <input class="form-control form-control-sm pm-min-220" type="file" name="backup_zip" accept=".zip" required />
                <button class="btn btn-outline-primary btn-sm" type="submit">Importar .zip</button>
              </form>
              <p class="small text-secondary mb-0 mt-2">Confere o arquivo e registra na lista. Restaurar é o passo seguinte, na linha do backup.</p>
              <?php else: ?>
              <p class="small text-secondary mb-0">Importar e restaurar backup é só Super Admin.</p>
              <?php endif; ?>
            </div></div>
          </div>
        </div>

        <form method="get" class="card border mb-3"><div class="card-body py-2">
          <input type="hidden" name="page" value="backups" />
          <div class="row g-2 align-items-end">
            <div class="col-12 col-md-5"><label class="form-label small mb-1">Buscar</label>
              <input class="form-control form-control-sm" name="q" value="<?= h($bkpFiltro['q']) ?>" placeholder="Nome, código ou quem criou" /></div>
            <div class="col-6 col-md-3"><label class="form-label small mb-1">Tipo</label>
              <select class="form-select form-select-sm" name="gatilho"><option value="">Todos</option>
                <?php foreach ($pmGatilhos as $gv => $gl): ?><option value="<?= h($gv) ?>" <?= $bkpFiltro['gatilho'] === $gv ? 'selected' : '' ?>><?= h($gl) ?></option><?php endforeach; ?>
              </select></div>
            <div class="col-6 col-md-4 d-flex gap-2">
              <button class="btn btn-primary btn-sm" type="submit">Filtrar</button>
              <a class="btn btn-outline-secondary btn-sm" href="?page=backups">Limpar</a>
              <span class="small text-secondary align-self-center"><?= $bkpFiltradoTotal ?> encontrado(s)</span>
            </div>
          </div>
        </div></form>

        <div class="card border">
          <div class="card-body p-0">
            <div class="table-responsive">
              <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Backup</th><th>Tipo</th><th>Tamanho</th><th>Data</th><th class="text-end">Ações</th></tr></thead>
                <tbody>
                  <?php foreach ($backups as $b): ?>
                    <?php
                      $pmResumo = json_decode((string)($b['summary_json'] ?? ''), true);
                      $pmResumo = is_array($pmResumo) ? $pmResumo : [];
                      $pmRestauravel = !empty($pmResumo['restauravel']);
                      $pmCheck = $pmCheckSessao[(string)$b['backup_uid']] ?? null;
                    ?>
                    <tr>
                      <td>
                        <div class="fw-semibold"><?= h($b['label']) ?></div>
                        <div class="small text-secondary">
                          <code><?= h(substr((string)$b['checksum_sha256'], 0, 12)) ?></code>
                          <?php if ($pmRestauravel): ?> · <span class="text-success fw-semibold">restaurável</span><?php if (isset($pmResumo['total_registros'])): ?> (<?= (int)$pmResumo['total_registros'] ?> registros)<?php endif; ?>
                          <?php else: ?> · <span class="text-warning fw-semibold">snapshot antigo</span><?php endif; ?>
                          <?php if (!empty($pmResumo['ultima_conferencia'])): ?>
                            · conferido <?= h(date('d/m/Y H:i', strtotime((string)$pmResumo['ultima_conferencia']['em']) ?: time())) ?>: <?= !empty($pmResumo['ultima_conferencia']['ok']) ? '<span class="text-success">íntegro</span>' : '<span class="text-danger">com problema</span>' ?>
                          <?php endif; ?>
                        </div>
                        <?php if ($pmCheck): ?>
                          <div class="small mt-1 <?= $pmCheck['ok'] ? 'text-success' : 'text-danger' ?>">
                            <?= $pmCheck['ok'] ? 'Conferência: íntegro' . ($pmCheck['restauravel'] ? ', ' . (int)$pmCheck['total_registros'] . ' registros em ' . count((array)$pmCheck['contagens']) . ' tabelas.' : ', sem banco do Painel.') : 'Conferência: ' . h((string)$pmCheck['erro']) ?>
                            <?php if (empty($pmCheck['kid_ok'])): ?> <span class="text-warning">É de outro Painel (app_key diferente).</span><?php endif; ?>
                          </div>
                        <?php endif; ?>
                      </td>
                      <td class="small text-secondary text-nowrap"><?= h($pmGatilhos[(string)$b['trigger_type']] ?? (string)$b['trigger_type']) ?></td>
                      <td class="small text-nowrap"><?= h(formatBytesHuman((float)$b['size_bytes'])) ?></td>
                      <td class="text-nowrap small font-mono"><?= h($b['created_at']) ?><div class="text-secondary"><?= h((string)$b['created_by']) ?></div></td>
                      <td class="text-end">
                        <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                          <a class="btn btn-outline-secondary btn-sm" href="?page=download_backup&amp;uid=<?= h($b['backup_uid']) ?>">Baixar</a>
                          <form method="post" class="m-0">
                            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                            <input type="hidden" name="action" value="backup_conferir" />
                            <input type="hidden" name="backup_uid" value="<?= h($b['backup_uid']) ?>" />
                            <button class="btn btn-outline-secondary btn-sm" type="submit">Conferir</button>
                          </form>
                          <?php if ($isSuperAdmin && $pmRestauravel): ?>
                            <button type="button" class="btn btn-outline-warning btn-sm" data-bs-toggle="modal" data-bs-target="#pmRestore<?= (int)$b['id'] ?>">Restaurar</button>
                          <?php endif; ?>
                          <form method="post" class="m-0" onsubmit="return confirm('Excluir este backup? O arquivo será apagado do servidor.')">
                            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                            <input type="hidden" name="action" value="backup_excluir" />
                            <input type="hidden" name="backup_uid" value="<?= h($b['backup_uid']) ?>" />
                            <button class="btn btn-outline-danger btn-sm" type="submit" aria-label="Excluir backup"><i class="bx bx-trash"></i></button>
                          </form>
                        </div>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                  <?php if (!$backups): ?>
                    <tr><td colspan="5" class="text-secondary small p-3">Nenhum backup encontrado. Crie o primeiro no botão acima.</td></tr>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
          <?php if ($bkpPaginas > 1): ?>
          <div class="card-footer bg-transparent d-flex flex-wrap align-items-center justify-content-between gap-2 py-2">
            <span class="small text-secondary">Mostrando <?= $backups ? (($bkpPagina - 1) * $bkpPorPagina + 1) . '–' . (($bkpPagina - 1) * $bkpPorPagina + count($backups)) : 0 ?> de <?= $bkpFiltradoTotal ?></span>
            <nav class="d-flex gap-1">
              <?php if ($bkpPagina > 1): ?><a class="btn btn-outline-secondary btn-sm" href="?page=backups&amp;<?= h($bkpQuery) ?>&amp;pg=<?= $bkpPagina - 1 ?>">Anterior</a><?php endif; ?>
              <span class="btn btn-sm disabled"><?= $bkpPagina ?> / <?= $bkpPaginas ?></span>
              <?php if ($bkpPagina < $bkpPaginas): ?><a class="btn btn-outline-secondary btn-sm" href="?page=backups&amp;<?= h($bkpQuery) ?>&amp;pg=<?= $bkpPagina + 1 ?>">Próxima</a><?php endif; ?>
            </nav>
          </div>
          <?php endif; ?>
        </div>

        <?php if ($isSuperAdmin): foreach ($backups as $b): ?>
          <?php $pmResumo = json_decode((string)($b['summary_json'] ?? ''), true); if (empty($pmResumo['restauravel'])) continue; ?>
          <div class="modal fade" id="pmRestore<?= (int)$b['id'] ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
              <div class="modal-content">
                <form method="post">
                  <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                  <input type="hidden" name="action" value="backup_restaurar" />
                  <input type="hidden" name="backup_uid" value="<?= h($b['backup_uid']) ?>" />
                  <div class="modal-header">
                    <h5 class="modal-title fw-bold">Restaurar backup</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                  </div>
                  <div class="modal-body small">
                    <p><strong><?= h($b['label']) ?></strong> (<?= h($b['created_at']) ?>)</p>
                    <ul class="ps-3">
                      <li>O banco do Painel volta a este ponto; o que veio depois sai.</li>
                      <li>Antes, criamos um backup do estado atual p/ desfazer.</li>
                      <li>Todas as sessões são encerradas; você entra com a senha da época do backup.</li>
                    </ul>
                    <div class="mb-2">
                      <label class="form-label small fw-semibold">Sua senha</label>
                      <input class="form-control form-control-sm" type="password" name="password" required autocomplete="current-password" />
                    </div>
                    <div class="mb-2">
                      <label class="form-label small fw-semibold">Digite RESTAURAR</label>
                      <input class="form-control form-control-sm" name="confirm_word" required autocomplete="off" />
                    </div>
                    <div class="form-check">
                      <input class="form-check-input" type="checkbox" name="forcar_kid" value="1" id="pmForcarKid<?= (int)$b['id'] ?>" />
                      <label class="form-check-label" for="pmForcarKid<?= (int)$b['id'] ?>">É de outro Painel (app_key diferente) e quero restaurar mesmo assim</label>
                    </div>
                  </div>
                  <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                    <button class="btn btn-warning btn-sm fw-semibold" type="submit">Restaurar agora</button>
                  </div>
                </form>
              </div>
            </div>
          </div>
        <?php endforeach; endif; ?>

      <?php elseif ($page === 'logs'): ?>
        <?php
          $logPaginas = max(1, (int)ceil($logTotal / $logPorPagina));
          $logQuery = http_build_query(array_merge(array_filter($logFiltro), ['por' => $logPorPagina]));
          $pmNiveis = ['INFO' => 'Informação', 'SUCCESS' => 'Sucesso', 'WARN' => 'Aviso', 'ERROR' => 'Erro'];
        ?>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
          <div>
            <h1 class="h4 fw-bold mb-0">Auditoria</h1>
            <p class="small text-secondary mb-0"><?= $logTotal ?> registro(s) no filtro.</p>
          </div>
          <a class="btn btn-outline-secondary btn-sm" href="?page=export_logs&amp;<?= h(http_build_query(array_filter($logFiltro))) ?>"><i class="bx bx-download align-middle me-1"></i>Exportar CSV (filtro inteiro)</a>
        </div>
        <form method="get" class="card border mb-3"><div class="card-body py-2">
          <input type="hidden" name="page" value="logs" />
          <div class="row g-2 align-items-end">
            <div class="col-6 col-md-2"><label class="form-label small mb-1">Módulo / área</label>
              <select class="form-select form-select-sm" name="categoria"><option value="">Todos</option>
              <?php foreach ($logCategorias as $lc): ?><option value="<?= h($lc['category']) ?>" <?= $logFiltro['categoria'] === $lc['category'] ? 'selected' : '' ?>><?= h($lc['category']) ?></option><?php endforeach; ?>
              </select></div>
            <div class="col-6 col-md-2"><label class="form-label small mb-1">Nível</label>
              <select class="form-select form-select-sm" name="nivel"><option value="">Todos</option>
              <?php foreach ($pmNiveis as $nv => $nl): ?><option value="<?= h($nv) ?>" <?= $logFiltro['nivel'] === $nv ? 'selected' : '' ?>><?= h($nl) ?></option><?php endforeach; ?>
              </select></div>
            <div class="col-6 col-md-2"><label class="form-label small mb-1">Usuário</label>
              <input class="form-control form-control-sm" name="usuario" value="<?= h($logFiltro['usuario']) ?>" placeholder="Nome ou e-mail" /></div>
            <div class="col-6 col-md-2"><label class="form-label small mb-1">Buscar no evento</label>
              <input class="form-control form-control-sm" name="busca" value="<?= h($logFiltro['busca']) ?>" placeholder="Texto ou ação" /></div>
            <div class="col-6 col-md-1"><label class="form-label small mb-1">De</label>
              <input class="form-control form-control-sm" type="date" name="de" value="<?= h($logFiltro['de']) ?>" /></div>
            <div class="col-6 col-md-1"><label class="form-label small mb-1">Até</label>
              <input class="form-control form-control-sm" type="date" name="ate" value="<?= h($logFiltro['ate']) ?>" /></div>
            <div class="col-6 col-md-1"><label class="form-label small mb-1">Por página</label>
              <select class="form-select form-select-sm" name="por">
                <?php foreach ([25, 50, 100] as $pp): ?><option value="<?= $pp ?>" <?= $logPorPagina === $pp ? 'selected' : '' ?>><?= $pp ?></option><?php endforeach; ?>
              </select></div>
            <div class="col-6 col-md-1 d-flex gap-1">
              <button class="btn btn-primary btn-sm" type="submit">Filtrar</button>
              <a class="btn btn-outline-secondary btn-sm" href="?page=logs">Limpar</a>
            </div>
          </div>
        </div></form>
        <div class="card border">
          <div class="card-body p-0">
            <div class="table-responsive">
              <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Data</th><th>Nível</th><th>Módulo / área</th><th>Evento</th><th>Usuário</th></tr></thead>
                <tbody>
                  <?php foreach ($logs as $l): ?>
                    <tr>
                      <td class="text-nowrap font-mono small"><?= h($l['created_at']) ?></td>
                      <td class="fw-semibold small <?= $l['level'] === 'ERROR' ? 'text-danger' : ($l['level'] === 'WARN' ? 'text-warning' : ($l['level'] === 'SUCCESS' ? 'text-success' : '')) ?>"><?= h($pmNiveis[(string)$l['level']] ?? (string)$l['level']) ?></td>
                      <td class="small text-nowrap"><?= h($l['category']) ?><div class="text-secondary font-mono pm-fs-11"><?= h($l['action']) ?></div></td>
                      <td><?= h($l['message']) ?></td>
                      <td class="text-nowrap small"><?= h($l['actor_name']) ?> (<?= h($l['actor_role']) ?>)</td>
                    </tr>
                  <?php endforeach; ?>
                  <?php if (!$logs): ?>
                    <tr><td colspan="5" class="text-secondary small p-3">Nenhum registro neste filtro.</td></tr>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
          <div class="card-footer bg-transparent d-flex flex-wrap align-items-center justify-content-between gap-2 py-2">
            <span class="small text-secondary">Mostrando <?= $logs ? (($logPagina - 1) * $logPorPagina + 1) . '–' . (($logPagina - 1) * $logPorPagina + count($logs)) : 0 ?> de <?= $logTotal ?></span>
            <?php if ($logPaginas > 1): ?>
            <nav class="d-flex flex-wrap gap-1">
              <?php if ($logPagina > 1): ?><a class="btn btn-outline-secondary btn-sm" href="?page=logs&amp;<?= h($logQuery) ?>&amp;pg=<?= $logPagina - 1 ?>">Anterior</a><?php endif; ?>
              <?php
                $pmDe = max(1, $logPagina - 2); $pmAte = min($logPaginas, $logPagina + 2);
                for ($pmPg = $pmDe; $pmPg <= $pmAte; $pmPg++):
              ?>
                <a class="btn btn-sm <?= $pmPg === $logPagina ? 'btn-primary' : 'btn-outline-secondary' ?>" href="?page=logs&amp;<?= h($logQuery) ?>&amp;pg=<?= $pmPg ?>"><?= $pmPg ?></a>
              <?php endfor; ?>
              <?php if ($logPagina < $logPaginas): ?><a class="btn btn-outline-secondary btn-sm" href="?page=logs&amp;<?= h($logQuery) ?>&amp;pg=<?= $logPagina + 1 ?>">Próxima</a><?php endif; ?>
            </nav>
            <?php endif; ?>
          </div>
        </div>

      <?php elseif ($page === 'users'): ?>
        <?php
          $userSearch = trim((string)($_GET['q'] ?? ''));
          $usersShown = $usersList;
          if ($userSearch !== '') {
              $needle = mb_strtolower($userSearch);
              $usersShown = array_values(array_filter($usersList, static fn($u) => str_contains(mb_strtolower((string)$u['name'] . ' ' . (string)$u['email'] . ' ' . (string)$u['role']), $needle)));
          }
          $roleLabels = ['super_admin' => 'Super Admin', 'admin' => 'Administrador', 'operator' => 'Operador', 'auditor' => 'Auditor'];
        ?>
        <div class="mb-4">
          <h1 class="h4 fw-bold mb-0">Usuários</h1>
          <p class="small text-secondary mb-0">Só Super Admin. Link de senha e desativar 2FA ficam nas ações de cada usuário.</p>
        </div>
        <?php if (!empty($_SESSION['pm_reset_link'])): $pmLink = $_SESSION['pm_reset_link']; unset($_SESSION['pm_reset_link']); ?>
          <div class="alert alert-warning small">
            <div class="fw-semibold mb-1">Link de recuperação p/ <?= h($pmLink['email']) ?> (vale 1 hora, uso único)</div>
            <div class="d-flex flex-wrap gap-2 align-items-center">
              <code class="text-break flex-grow-1" id="pmResetLink"><?= h($pmLink['link']) ?></code>
              <button type="button" class="btn btn-outline-secondary btn-sm" onclick="navigator.clipboard&&navigator.clipboard.writeText(document.getElementById('pmResetLink').textContent);this.textContent='Copiado'">Copiar</button>
            </div>
            <div class="mt-1">Entregue só p/ a pessoa. Ele não aparece de novo.</div>
          </div>
        <?php endif; ?>
        <?php if ($isSuperAdmin): ?>
          <div class="card border mb-4 pm-card-560">
            <div class="card-body">
              <h2 class="h6 fw-semibold mb-3">Novo Usuário</h2>
              <form method="post" class="row g-3">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                <input type="hidden" name="action" value="create_user" />
                <div class="col-md-6"><label class="form-label small fw-semibold">Nome</label><input class="form-control form-control-sm" name="name" required /></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">E-mail</label><input class="form-control form-control-sm" name="email" type="email" required /></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Senha</label><input class="form-control form-control-sm" name="password" type="password" minlength="6" required /></div>
                <div class="col-md-6">
                  <label class="form-label small fw-semibold">Perfil</label>
                  <select class="form-select form-select-sm" name="role">
                    <option value="super_admin">Super Admin</option>
                    <option value="admin">Administrador</option>
                    <option value="operator">Operador</option>
                    <option value="auditor">Auditor</option>
                  </select>
                </div>
                <div class="col-12"><button class="btn btn-primary btn-sm" type="submit">Criar usuário</button></div>
              </form>
            </div>
          </div>
        <?php endif; ?>
        <form method="get" class="row g-2 mb-3">
          <input type="hidden" name="page" value="users" />
          <div class="col"><input class="form-control form-control-sm" name="q" value="<?= h($userSearch) ?>" placeholder="Buscar por nome, e-mail ou perfil" /></div>
          <div class="col-auto"><button class="btn btn-outline-secondary btn-sm" type="submit">Buscar</button></div>
        </form>
        <div class="card border">
          <div class="card-body p-0">
            <div class="table-responsive">
              <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Nome</th><th>E-mail</th><th>Perfil</th><th>2FA</th><th>Situação</th><?php if ($isSuperAdmin): ?><th class="text-end">Ações</th><?php endif; ?></tr></thead>
                <tbody>
                  <?php foreach ($usersShown as $u): ?>
                    <tr>
                      <td class="fw-semibold"><?= h($u['name']) ?></td>
                      <td><?= h($u['email']) ?></td>
                      <td class="small"><?= h($roleLabels[$u['role']] ?? $u['role']) ?></td>
                      <td class="small"><?= !empty($u['totp_enabled_at']) ? '<span class="text-success fw-semibold">Ativo</span>' : '<span class="text-secondary">Desligado</span>' ?></td>
                      <td class="small"><?= (int)($u['active'] ?? 1) === 1 ? 'Ativo' : 'Desativado' ?><?php if (!empty($u['last_login_at'])): ?><div class="text-secondary">último login <?= h((string)$u['last_login_at']) ?></div><?php endif; ?></td>
                      <?php if ($isSuperAdmin): ?>
                        <td class="text-end">
                          <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                            <button type="button" class="btn btn-outline-secondary btn-sm" title="Editar usuário" aria-label="Editar <?= h($u['name']) ?>" data-bs-toggle="modal" data-bs-target="#pmEditUser<?= (int)$u['id'] ?>"><i class="bx bx-edit-alt"></i></button>
                            <form method="post" class="m-0" onsubmit="return confirm('Gerar link de recuperação de senha p/ <?= h($u['email']) ?>? O link anterior deixa de valer.')">
                              <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                              <input type="hidden" name="action" value="user_reset_link" />
                              <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>" />
                              <button class="btn btn-outline-secondary btn-sm" type="submit" title="Gerar link de senha">Link de senha</button>
                            </form>
                            <form method="post" class="m-0" onsubmit="return confirm('Encerrar todas as sessões de <?= h($u['email']) ?>?')">
                              <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                              <input type="hidden" name="action" value="user_sessoes_revogar" />
                              <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>" />
                              <button class="btn btn-outline-secondary btn-sm" type="submit" title="Encerrar sessões">Sessões</button>
                            </form>
                            <?php if (!empty($u['totp_enabled_at'])): ?>
                            <form method="post" class="m-0" onsubmit="return confirm('Desativar o 2FA de <?= h($u['email']) ?> e encerrar as sessões? Use só se a pessoa perdeu o aparelho.')">
                              <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                              <input type="hidden" name="action" value="user_totp_desativar" />
                              <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>" />
                              <button class="btn btn-outline-warning btn-sm" type="submit" title="Desativar 2FA">Desativar 2FA</button>
                            </form>
                            <?php endif; ?>
                          </div>
                        </td>
                      <?php endif; ?>
                    </tr>
                  <?php endforeach; ?>
                  <?php if (!$usersShown): ?>
                    <tr><td colspan="<?= $isSuperAdmin ? 6 : 5 ?>" class="text-secondary small">Nenhum usuário encontrado.</td></tr>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
        <?php if ($isSuperAdmin): foreach ($usersShown as $u): ?>
          <div class="modal fade" id="pmEditUser<?= (int)$u['id'] ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
              <div class="modal-content">
                <form method="post">
                  <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                  <input type="hidden" name="action" value="edit_user" />
                  <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>" />
                  <div class="modal-header">
                    <h5 class="modal-title fw-bold">Editar usuário</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                  </div>
                  <div class="modal-body row g-3">
                    <div class="col-md-6"><label class="form-label small fw-semibold">Nome</label><input class="form-control form-control-sm" name="name" value="<?= h($u['name']) ?>" required /></div>
                    <div class="col-md-6"><label class="form-label small fw-semibold">E-mail</label><input class="form-control form-control-sm" name="email" type="email" value="<?= h($u['email']) ?>" required /></div>
                    <div class="col-md-6">
                      <label class="form-label small fw-semibold">Perfil</label>
                      <select class="form-select form-select-sm" name="role">
                        <?php foreach ($roleLabels as $roleValue => $roleLabel): ?>
                          <option value="<?= h($roleValue) ?>" <?= $u['role'] === $roleValue ? 'selected' : '' ?>><?= h($roleLabel) ?></option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="col-md-6">
                      <label class="form-label small fw-semibold">Situação</label>
                      <select class="form-select form-select-sm" name="active">
                        <option value="1" <?= (int)($u['active'] ?? 1) === 1 ? 'selected' : '' ?>>Ativo</option>
                        <option value="0" <?= (int)($u['active'] ?? 1) !== 1 ? 'selected' : '' ?>>Desativado</option>
                      </select>
                    </div>
                    <div class="col-md-6"><label class="form-label small fw-semibold">Nova senha (opcional)</label><input class="form-control form-control-sm" name="new_password" type="password" minlength="6" autocomplete="new-password" placeholder="Manter atual" /></div>
                    <div class="col-md-6"><label class="form-label small fw-semibold">Confirmar nova senha</label><input class="form-control form-control-sm" name="confirm_password" type="password" minlength="6" autocomplete="new-password" /></div>
                  </div>
                  <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancelar</button>
                    <button class="btn btn-primary btn-sm" type="submit">Salvar</button>
                  </div>
                </form>
              </div>
            </div>
          </div>
        <?php endforeach; endif; ?>

      <?php elseif ($page === 'conta'): ?>
        <?php
          $pmTotpAtivo = totpAtivo($db, (int)$currentUser['id']);
          $pmTotpSetup = (string)($_SESSION['pm_totp_setup'] ?? '');
          $pmCodigos = is_array($_SESSION['pm_recovery_codes'] ?? null) ? $_SESSION['pm_recovery_codes'] : [];
          if ($pmCodigos) unset($_SESSION['pm_recovery_codes']);
          $pmSessoes = painelSessoesDoUsuario($db, (int)$currentUser['id'], session_id());
          $pmOtpauth = $pmTotpSetup !== ''
              ? 'otpauth://totp/' . rawurlencode('Painel Master:' . $currentUser['email'])
                . '?secret=' . $pmTotpSetup . '&issuer=' . rawurlencode('Painel Master') . '&digits=6&period=30'
              : '';
        ?>
        <div class="mb-4">
          <h1 class="h4 fw-bold mb-0">Minha conta</h1>
          <p class="small text-secondary mb-0"><?= h($currentUser['name']) ?> · <?= h($currentUser['email']) ?> · <?= h($currentUser['role']) ?></p>
        </div>
        <?= renderScopedFlash($flash, 'conta') ?>
        <?= renderScopedFlash($flash, 'password') ?>
        <div class="row g-3">
          <div class="col-lg-6" id="card-senha">
            <div class="card border h-100"><div class="card-body">
              <h2 class="h6 fw-semibold mb-3">Senha</h2>
              <form method="post" class="row g-2">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                <input type="hidden" name="action" value="change_password" />
                <div class="col-12"><label class="form-label small fw-semibold">Senha atual</label><input class="form-control form-control-sm" name="current_password" type="password" required autocomplete="current-password" /></div>
                <div class="col-6"><label class="form-label small fw-semibold">Nova senha</label><input class="form-control form-control-sm" name="new_password" type="password" minlength="6" required autocomplete="new-password" /></div>
                <div class="col-6"><label class="form-label small fw-semibold">Confirmar</label><input class="form-control form-control-sm" name="confirm_password" type="password" minlength="6" required autocomplete="new-password" /></div>
                <div class="col-12 mt-2 d-flex flex-wrap align-items-center gap-2">
                  <button class="btn btn-primary btn-sm" type="submit">Salvar nova senha</button>
                  <span class="small text-secondary">Trocar a senha encerra as outras sessões.</span>
                </div>
              </form>
            </div></div>
          </div>

          <div class="col-lg-6" id="card-2fa">
            <div class="card border h-100"><div class="card-body">
              <h2 class="h6 fw-semibold mb-2">Verificação em duas etapas (2FA)
                <?= $pmTotpAtivo ? '<span class="badge text-bg-success">ativo</span>' : '<span class="badge text-bg-secondary">desligado</span>' ?>
              </h2>
              <?php if ($pmCodigos): ?>
                <div class="alert alert-warning small py-2">
                  <div class="fw-semibold mb-1">Códigos de recuperação — guarde fora do aparelho. Não aparecem de novo.</div>
                  <div class="font-mono"><?= h(implode('   ', $pmCodigos)) ?></div>
                </div>
              <?php endif; ?>
              <?php if (!$pmTotpAtivo && $pmTotpSetup === ''): ?>
                <p class="small text-secondary">Além da senha, o login pede um código do app autenticador (Google Authenticator, Authy etc.).</p>
                <form method="post" class="row g-2">
                  <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                  <input type="hidden" name="action" value="totp_setup_start" />
                  <div class="col-12 col-md-7"><label class="form-label small fw-semibold">Sua senha</label>
                    <input class="form-control form-control-sm" name="password" type="password" required autocomplete="current-password" /></div>
                  <div class="col-12 col-md-5 d-flex align-items-end">
                    <button class="btn btn-primary btn-sm" type="submit">Ativar 2FA</button>
                  </div>
                </form>
              <?php elseif (!$pmTotpAtivo): ?>
                <p class="small text-secondary mb-2">No app autenticador, adicione a conta manualmente com esta chave (ou abra o link no aparelho):</p>
                <p class="font-mono fw-semibold text-break mb-1"><?= h(trim(chunk_split($pmTotpSetup, 4, ' '))) ?></p>
                <p class="small mb-3"><a href="<?= h($pmOtpauth) ?>">Abrir no app autenticador</a></p>
                <form method="post" class="row g-2">
                  <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                  <input type="hidden" name="action" value="totp_setup_confirm" />
                  <div class="col-6"><label class="form-label small fw-semibold">Sua senha</label>
                    <input class="form-control form-control-sm" name="password" type="password" required autocomplete="current-password" /></div>
                  <div class="col-6"><label class="form-label small fw-semibold">Código de 6 dígitos</label>
                    <input class="form-control form-control-sm text-center" name="code" inputmode="numeric" autocomplete="one-time-code" required placeholder="000000" /></div>
                  <div class="col-12"><button class="btn btn-primary btn-sm" type="submit">Confirmar e ativar</button></div>
                </form>
              <?php else: ?>
                <p class="small text-secondary">Códigos de recuperação restantes: <strong><?= totpRecuperacaoRestantes($db, (int)$currentUser['id']) ?></strong> de 8.</p>
                <form method="post" class="row g-2 mb-3">
                  <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                  <input type="hidden" name="action" value="totp_codigos_regenerar" />
                  <div class="col-6"><label class="form-label small fw-semibold">Sua senha</label>
                    <input class="form-control form-control-sm" name="password" type="password" required autocomplete="current-password" /></div>
                  <div class="col-6"><label class="form-label small fw-semibold">Código 2FA</label>
                    <input class="form-control form-control-sm text-center" name="code" inputmode="numeric" autocomplete="one-time-code" required placeholder="000000" /></div>
                  <div class="col-12"><button class="btn btn-outline-secondary btn-sm" type="submit">Gerar códigos de recuperação novos</button></div>
                </form>
                <form method="post" class="row g-2" onsubmit="return confirm('Desativar o 2FA? O login volta a ser só com senha.')">
                  <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                  <input type="hidden" name="action" value="totp_desativar" />
                  <div class="col-6"><label class="form-label small fw-semibold">Sua senha</label>
                    <input class="form-control form-control-sm" name="password" type="password" required autocomplete="current-password" /></div>
                  <div class="col-6"><label class="form-label small fw-semibold">Código 2FA</label>
                    <input class="form-control form-control-sm text-center" name="code" inputmode="numeric" autocomplete="one-time-code" required placeholder="000000" /></div>
                  <div class="col-12"><button class="btn btn-outline-danger btn-sm" type="submit">Desativar 2FA</button></div>
                </form>
              <?php endif; ?>
            </div></div>
          </div>

          <div class="col-12" id="card-sessoes">
            <div class="card border"><div class="card-body">
              <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                <h2 class="h6 fw-semibold mb-0">Sessões ativas (<?= count($pmSessoes) ?>)</h2>
                <?php if (count($pmSessoes) > 1): ?>
                <form method="post" class="m-0" onsubmit="return confirm('Encerrar todas as outras sessões?')">
                  <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                  <input type="hidden" name="action" value="sessoes_revogar_outras" />
                  <button class="btn btn-outline-danger btn-sm" type="submit">Encerrar as outras</button>
                </form>
                <?php endif; ?>
              </div>
              <p class="small text-secondary">Não reconhece alguma? Encerre e troque a senha.</p>
              <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                  <thead><tr><th>Aparelho</th><th>IP</th><th>Entrou</th><th>Último uso</th><th class="text-end">Ação</th></tr></thead>
                  <tbody>
                    <?php foreach ($pmSessoes as $pmSessao): ?>
                      <tr>
                        <td class="fw-semibold"><?= h($pmSessao['aparelho']) ?><?php if (!empty($pmSessao['atual'])): ?> <span class="badge text-bg-success">esta sessão</span><?php endif; ?></td>
                        <td class="small font-mono"><?= h($pmSessao['ip'] ?: '—') ?></td>
                        <td class="small text-nowrap"><?= h(date('d/m/Y H:i', (int)$pmSessao['created_at'])) ?></td>
                        <td class="small text-nowrap"><?= h(date('d/m/Y H:i', (int)$pmSessao['last_seen_at'])) ?></td>
                        <td class="text-end">
                          <?php if (empty($pmSessao['atual'])): ?>
                          <form method="post" class="m-0" onsubmit="return confirm('Encerrar esta sessão?')">
                            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                            <input type="hidden" name="action" value="sessao_revogar" />
                            <input type="hidden" name="sessao_id" value="<?= (int)$pmSessao['id'] ?>" />
                            <button class="btn btn-outline-danger btn-sm" type="submit">Encerrar</button>
                          </form>
                          <?php endif; ?>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                    <?php if (!$pmSessoes): ?><tr><td colspan="5" class="text-secondary small">Nenhuma sessão registrada.</td></tr><?php endif; ?>
                  </tbody>
                </table>
              </div>
            </div></div>
          </div>
        </div>

      <?php elseif ($page === 'system'): ?>
        <div class="mb-4">
          <h1 class="h4 fw-bold mb-1">Sistema, Servidor &amp; Atualização</h1>
          <p class="small text-secondary mb-0">Versão instalada: <strong>PAINEL Master v<?= h($painelVer) ?></strong> · Banco ativo: <code><?= h(strtoupper((string)($cfg['db_driver'] ?? 'sqlite'))) ?></code><?= !empty($cfg['db_source']) ? ' (lido de <code>' . h((string)$cfg['db_source']) . '</code>)' : '' ?></p>
        </div>

        <div class="card border mb-4">
          <div class="card-header bg-transparent py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h2 class="h6 fw-semibold mb-0"><i class="bx bx-chip me-1 text-success"></i>Dados do Servidor</h2>
            <span class="small text-secondary font-mono"><?= h($serverInfo['server_time']) ?></span>
          </div>
          <div class="card-body">
            <div class="row g-3 small">
              <div class="col-6 col-md-4"><div class="text-secondary">Hostname / IP</div><div class="fw-semibold font-mono"><?= h($serverInfo['hostname']) ?> (<?= h($serverInfo['server_ip']) ?>)</div></div>
              <div class="col-6 col-md-4"><div class="text-secondary">PHP / Web Server</div><div class="fw-semibold font-mono">PHP <?= h($serverInfo['php_version']) ?> · <?= h($serverInfo['server_software']) ?></div></div>
              <div class="col-6 col-md-4"><div class="text-secondary">Sistema Operacional</div><div class="fw-semibold"><?= h($serverInfo['os']) ?></div></div>
              <div class="col-6 col-md-4"><div class="text-secondary">Memória / Tempo Máximo</div><div class="fw-semibold font-mono"><?= h($serverInfo['memory_usage']) ?> / <?= h($serverInfo['memory_limit']) ?> · <?= h($serverInfo['max_execution']) ?></div></div>
              <div class="col-6 col-md-4"><div class="text-secondary">Upload / POST</div><div class="fw-semibold font-mono"><?= h($serverInfo['upload_max']) ?></div></div>
              <div class="col-6 col-md-4"><div class="text-secondary">Disco (Livre / Total)</div><div class="fw-semibold font-mono"><?= h($serverInfo['disk_free']) ?> / <?= h($serverInfo['disk_total']) ?> (<?= h((string)$serverInfo['disk_percent']) ?>% usado)</div></div>
              <div class="col-12"><div class="text-secondary">Diretório Web &amp; Extensões</div><div class="font-mono text-break"><?= h($serverInfo['document_root']) ?> · Extensões: <?= h(implode(', ', $serverInfo['extensions'])) ?></div></div>
            </div>
          </div>
        </div>

        <div class="row g-4">
          <?php if ($isAdmin): ?>
            <div class="col-lg-6" id="card-prefix">
              <div class="card border h-100">
                <div class="card-body">
                  <h2 class="h6 fw-semibold mb-2">Prefixo das tabelas criadas na base</h2>
                  <p class="small text-secondary mb-3">Padrão: <code>app_</code>.</p>
                  <?= renderScopedFlash($flash, 'prefix') ?>
                  <form method="post" class="row g-2 align-items-end">
                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                    <input type="hidden" name="action" value="update_table_prefix" />
                    <div class="col-7">
                      <label class="form-label small fw-semibold">Prefixo das tabelas</label>
                      <input class="form-control form-control-sm font-mono" name="mapos_table_prefix" value="<?= h($maposTablePrefix) ?>" placeholder="app_" required />
                    </div>
                    <div class="col-5">
                      <button class="btn btn-primary btn-sm w-100" type="submit">Salvar e Verificar</button>
                    </div>
                  </form>
                </div>
              </div>
            </div>
          <?php endif; ?>

          <?php if ($isSuperAdmin): ?>
            <div class="col-lg-6" id="card-zip-update">
              <div class="card border h-100">
                <div class="card-body">
                  <h2 class="h6 fw-semibold mb-2">Atualizar PAINEL Master pelo Navegador (.zip)</h2>
                  <p class="small text-secondary mb-3">Só o pacote do Painel (<code>.zip</code>). <code>config.php</code> e banco são preservados.</p>
                  <?= renderScopedFlash($flash, 'zip_update') ?>
                  <form method="post" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                    <input type="hidden" name="action" value="import_zip" />
                    <div class="mb-3"><input class="form-control form-control-sm" type="file" name="module_zip[]" accept=".zip" multiple required /></div>
                    <button class="btn btn-success btn-sm fw-semibold" type="submit"><i class="bx bx-cloud-upload align-middle me-1"></i>Importar e Aplicar Atualização (.zip)</button>
                  </form>
                </div>
              </div>
            </div>

            <div class="col-lg-6" id="card-db">
              <div class="card border h-100">
                <div class="card-body">
                  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <h2 class="h6 fw-semibold mb-0">Banco de Dados (.env / config / SQLite)</h2>
                    <form method="post" class="m-0">
                      <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                      <input type="hidden" name="action" value="import_db_from_mapos" />
                      <button class="btn btn-outline-secondary btn-sm" type="submit">Ler automático da base</button>
                    </form>
                  </div>
                  <?= renderScopedFlash($flash, 'db') ?>
                  <form method="post" class="row g-2">
                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                    <input type="hidden" name="action" value="update_db_config" />
                    <div class="col-12">
                      <label class="form-label small fw-semibold">Motor do banco</label>
                      <select class="form-select form-select-sm" name="db_driver">
                        <option value="sqlite" <?= (($cfg['db_driver'] ?? 'sqlite') === 'sqlite') ? 'selected' : '' ?>>Banco Local SQLite (storage/database/painel_master.sqlite)</option>
                        <option value="mysqli" <?= (($cfg['db_driver'] ?? 'sqlite') === 'mysqli') ? 'selected' : '' ?>>MySQLi (base .env / config/database.php / Manual)</option>
                      </select>
                    </div>
                    <div class="col-6"><label class="form-label small fw-semibold">Host MySQLi</label><input class="form-control form-control-sm" name="db_host" value="<?= h((string)($cfg['db_host'] ?? '127.0.0.1')) ?>" /></div>
                    <div class="col-6"><label class="form-label small fw-semibold">Banco MySQLi</label><input class="form-control form-control-sm" name="db_name" value="<?= h((string)($cfg['db_name'] ?? '')) ?>" /></div>
                    <div class="col-6"><label class="form-label small fw-semibold">Usuário MySQLi</label><input class="form-control form-control-sm" name="db_user" value="<?= h((string)($cfg['db_user'] ?? '')) ?>" /></div>
                    <div class="col-6"><label class="form-label small fw-semibold">Nova Senha</label><input class="form-control form-control-sm" name="db_pass" type="password" placeholder="Manter atual" /></div>
                    <div class="col-12 mt-2"><button class="btn btn-primary btn-sm" type="submit">Salvar Configuração do Banco</button></div>
                  </form>
                </div>
              </div>
            </div>
          <?php endif; ?>


          <?php if ($isAdmin): ?>
            <div class="col-lg-6" id="card-github">
              <div class="card border h-100">
                <div class="card-body">
                  <h2 class="h6 fw-semibold mb-3">Atualização via GitHub</h2>
                  <?= renderScopedFlash($flash, 'github') ?>
                  <form method="post" class="row g-2">
                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                    <input type="hidden" name="action" value="check_github_update" />
                    <div class="col-8"><label class="form-label small fw-semibold">Repositório GitHub</label><input class="form-control form-control-sm" name="github_repo" value="<?= h($githubRepo) ?>" required /></div>
                    <div class="col-4"><label class="form-label small fw-semibold">Branch</label><input class="form-control form-control-sm" name="github_branch" value="<?= h($githubBranch) ?>" required /></div>
                    <div class="col-12 mt-2 d-flex flex-wrap gap-2">
                      <button class="btn btn-outline-secondary btn-sm" type="submit">Verificar no GitHub</button>
                      <button class="btn btn-success btn-sm" type="submit" name="action" value="apply_github_update" onclick="return confirm('Baixar a última release e atualizar? Painel primeiro, depois os módulos já instalados, um por vez, com backup.')">Baixar e atualizar</button>
                    </div>
                    <div class="col-12 form-text">Baixa os .zip da última release: Painel primeiro, módulos já instalados depois, em sequência. Fechar a tela não cancela a instalação nas bases.</div>
                  </form>
                  <?php if ($githubCheckResult): ?>
                    <div class="mt-3 p-2 border rounded small">
                      <strong>Versão remota:</strong> <code>v<?= h($githubCheckResult['remote_version']) ?></code>
                      <div class="text-secondary mt-1"><?= nl2br(h($githubCheckResult['notes'])) ?></div>
                    </div>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          <?php endif; ?>
        </div>

      <?php elseif ($page === 'workbench'): ?>
        <?php
          $wbTab = (string)($_GET['tab'] ?? 'api');
          if (!in_array($wbTab, ['api', 'db', 'files', 'github', 'fabrica'], true)) $wbTab = 'api';
          $selInstId = (int)($_GET['inst_id'] ?? ($installations[0]['id'] ?? 0));
          $selSlug = (string)($_GET['slug'] ?? ($modules[0]['slug'] ?? ''));
          $selFile = (string)($_GET['file'] ?? '');
          $wbApiResult = $_SESSION['wb_api_result'] ?? null;
          $wbDbResult = $_SESSION['wb_db_result'] ?? null;
          $wbGithubPreview = $_SESSION['wb_github_preview'] ?? null;
          $wbFactoryResult = $_SESSION['wb_factory_result'] ?? null;
          $dbTables = listPanelDbTablesPhp($db, (string)($cfg['db_driver'] ?? 'sqlite'));
          $modFilesList = [];
          $activeFileData = null;
          if ($wbTab === 'files' && $selSlug !== '') {
              ensureModuleEditorWorkspacePhp($selSlug);
              $modFilesList = listModuleWorkspaceFilesPhp($selSlug);
              if ($selFile === '' && !empty($modFilesList)) $selFile = (string)$modFilesList[0]['path'];
              if ($selFile !== '') $activeFileData = readModuleWorkspaceFilePhp($selSlug, $selFile);
          }
        ?>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
          <div>
            <h1 class="h4 fw-bold mb-0">Central Técnica: API, Banco &amp; Arquivos</h1>
          </div>
          <ul class="nav nav-pills nav-fill small gap-1">
            <li class="nav-item"><a class="nav-link <?= $wbTab === 'api' ? 'active' : '' ?>" href="?page=workbench&amp;tab=api">API da base</a></li>
            <li class="nav-item"><a class="nav-link <?= $wbTab === 'db' ? 'active' : '' ?>" href="?page=workbench&amp;tab=db">Banco de Dados</a></li>
            <li class="nav-item"><a class="nav-link <?= $wbTab === 'files' ? 'active' : '' ?>" href="?page=workbench&amp;tab=files">Editor de Módulos</a></li>
            <li class="nav-item"><a class="nav-link <?= $wbTab === 'github' ? 'active' : '' ?>" href="?page=workbench&amp;tab=github">Restaurar original (GitHub)</a></li>
            <li class="nav-item"><a class="nav-link <?= $wbTab === 'fabrica' ? 'active' : '' ?>" href="?page=workbench&amp;tab=fabrica&amp;inst_id=<?= $selInstId ?>">Modo de fábrica (lote)</a></li>
          </ul>
        </div>

        <?php if ($wbTab === 'api'): ?>
          <div class="card border">
            <div class="card-body">
              <h2 class="h6 fw-semibold mb-3">Executor de requisições à API da base (APIv1 / APIv2)</h2>
              <?= renderScopedFlash($flash, 'wb_api') ?>
              <form method="post" class="row g-2 mb-3">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                <input type="hidden" name="action" value="wb_api_request" />
                <div class="col-md-4">
                  <label class="form-label small fw-semibold">Módulo base (instalação)</label>
                  <select class="form-select form-select-sm" name="installation_id" required>
                    <?php foreach ($installations as $inst): ?>
                      <option value="<?= (int)$inst['id'] ?>" <?= ((int)$inst['id'] === $selInstId) ? 'selected' : '' ?>><?= h($inst['name']) ?> (v<?= h($inst['mapos_version']) ?>)</option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-2">
                  <label class="form-label small fw-semibold">Método</label>
                  <select class="form-select form-select-sm font-mono" name="http_method">
                    <option value="GET">GET</option>
                    <option value="POST">POST</option>
                    <option value="PUT">PUT</option>
                    <option value="PATCH">PATCH</option>
                    <option value="DELETE">DELETE</option>
                  </select>
                </div>
                <div class="col-md-6">
                  <label class="form-label small fw-semibold">Endpoint</label>
                  <input class="form-control form-control-sm font-mono" name="endpoint_path" value="/index.php/api/v1/clientes" required />
                </div>
                <div class="col-12">
                  <label class="form-label small fw-semibold">Corpo JSON (opcional para POST/PUT/PATCH)</label>
                  <textarea class="form-control form-control-sm font-mono" rows="2" name="request_body" placeholder='{"chave": "valor"}'></textarea>
                </div>
                <div class="col-12">
                  <button class="btn btn-primary btn-sm" type="submit">Executar Chamada API</button>
                </div>
              </form>
              <?php if (is_array($wbApiResult)): ?>
                <div class="p-3 border rounded bg-body-tertiary small">
                  <div class="fw-semibold mb-1">Resposta: HTTP <?= h((string)($wbApiResult['status'] ?? 0)) ?> · <?= h((string)($wbApiResult['latencyMs'] ?? 0)) ?>ms · <code><?= h((string)($wbApiResult['url'] ?? '')) ?></code></div>
                  <pre class="mb-0 font-mono pm-maxh-280 pm-fs-115"><?= h((string)($wbApiResult['body'] ?? ($wbApiResult['error'] ?? ''))) ?></pre>
                </div>
              <?php endif; ?>
            </div>
          </div>

        <?php elseif ($wbTab === 'db'): ?>
          <div class="row g-4">
            <div class="col-lg-4">
              <div class="card border h-100">
                <div class="card-body">
                  <h2 class="h6 fw-semibold mb-2">Tabelas do Painel (<?= count($dbTables) ?>)</h2>
                  <div class="list-group list-group-flush small">
                    <?php foreach ($dbTables as $tbl): ?>
                      <div class="list-group-item px-0 py-1 font-mono"><?= h($tbl) ?></div>
                    <?php endforeach; ?>
                  </div>
                </div>
              </div>
            </div>
            <div class="col-lg-8">
              <div class="card border h-100">
                <div class="card-body">
                  <h2 class="h6 fw-semibold mb-2">Console SQL (Somente Leitura com Mascaramento)</h2>
                  <?= renderScopedFlash($flash, 'wb_db') ?>
                  <form method="post" class="mb-3">
                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                    <input type="hidden" name="action" value="wb_db_query" />
                    <textarea class="form-control form-control-sm font-mono mb-2" rows="3" name="sql_query"><?= h((string)($wbDbResult['sql'] ?? 'SELECT id, name, slug, version FROM ext_modules LIMIT 25')) ?></textarea>
                    <button class="btn btn-primary btn-sm" type="submit">Executar Consulta</button>
                  </form>
                  <?php if (is_array($wbDbResult) && !empty($wbDbResult['result']['ok'])): ?>
                    <div class="table-responsive pm-maxh-320">
                      <table class="table table-sm table-bordered small mb-0">
                        <?php $rows = $wbDbResult['result']['rows'] ?? []; ?>
                        <?php if (!empty($rows)): ?>
                          <thead><tr><?php foreach (array_keys($rows[0]) as $col): ?><th><?= h((string)$col) ?></th><?php endforeach; ?></tr></thead>
                          <tbody>
                            <?php foreach ($rows as $r): ?>
                              <tr><?php foreach ($r as $val): ?><td class="font-mono"><?= h((string)$val) ?></td><?php endforeach; ?></tr>
                            <?php endforeach; ?>
                          </tbody>
                        <?php else: ?>
                          <tbody><tr><td class="text-secondary">Consulta retornou 0 linhas.</td></tr></tbody>
                        <?php endif; ?>
                      </table>
                    </div>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          </div>

        <?php elseif ($wbTab === 'files'): ?>
          <div class="card border mb-3">
            <div class="card-body">
              <form method="get" class="row g-2 align-items-end">
                <input type="hidden" name="page" value="workbench" />
                <input type="hidden" name="tab" value="files" />
                <div class="col-md-6">
                  <label class="form-label small fw-semibold">Selecione o Módulo para Editar Arquivos</label>
                  <select class="form-select form-select-sm" name="slug" onchange="this.form.submit()">
                    <?php foreach ($modules as $m): ?>
                      <option value="<?= h($m['slug']) ?>" <?= ($m['slug'] === $selSlug) ? 'selected' : '' ?>><?= h(moduleDisplayName($m)) ?> (v<?= h($m['version']) ?>)</option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-6 small text-secondary">
                  As alterações são validadas (PHP/JSON) e aplicadas automaticamente na próxima implantação no MapOS.
                </div>
              </form>
            </div>
          </div>
          <?= renderScopedFlash($flash, 'wb_files') ?>
          <div class="row g-3">
            <div class="col-lg-4">
              <div class="card border">
                <div class="card-body">
                  <h2 class="h6 fw-semibold mb-2">Arquivos (<?= count($modFilesList) ?>)</h2>
                  <?php if (empty($modFilesList)): ?>
                    <p class="small text-secondary mb-0">Importe o <code>.zip</code> do módulo em Módulos.</p>
                  <?php else: ?>
                    <div class="list-group list-group-flush small">
                      <?php foreach ($modFilesList as $mf): ?>
                        <a href="?page=workbench&amp;tab=files&amp;slug=<?= urlencode($selSlug) ?>&amp;file=<?= urlencode($mf['path']) ?>" class="list-group-item list-group-item-action px-2 py-1 d-flex justify-content-between align-items-center <?= $mf['path'] === $selFile ? 'active' : '' ?>">
                          <span class="font-mono text-truncate"><?= h($mf['path']) ?></span>
                          <?php if (!empty($mf['modified'])): ?><span class="badge bg-warning text-dark">Editado</span><?php endif; ?>
                        </a>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>
                </div>
              </div>
            </div>
            <div class="col-lg-8">
              <div class="card border">
                <div class="card-body">
                  <?php if ($activeFileData): ?>
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                      <div>
                        <strong class="font-mono small"><?= h($activeFileData['path']) ?></strong>
                        <div class="small text-secondary font-mono">SHA-256: <?= h(substr((string)$activeFileData['sha256'], 0, 16)) ?>…</div>
                      </div>
                      <?php if (!empty($activeFileData['has_original'])): ?>
                        <form method="post" class="m-0">
                          <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                          <input type="hidden" name="action" value="wb_restore_module_file" />
                          <input type="hidden" name="module_slug" value="<?= h($selSlug) ?>" />
                          <input type="hidden" name="file_path" value="<?= h($activeFileData['path']) ?>" />
                          <button class="btn btn-outline-warning btn-sm" type="submit">Restaurar Original</button>
                        </form>
                      <?php endif; ?>
                    </div>
                    <form method="post">
                      <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                      <input type="hidden" name="action" value="wb_save_module_file" />
                      <input type="hidden" name="module_slug" value="<?= h($selSlug) ?>" />
                      <input type="hidden" name="file_path" value="<?= h($activeFileData['path']) ?>" />
                      <textarea class="form-control form-control-sm font-mono mb-2" rows="16" name="file_content"><?= h($activeFileData['content']) ?></textarea>
                      <button class="btn btn-primary btn-sm" type="submit">Validar Sintaxe e Salvar Arquivo</button>
                    </form>
                  <?php else: ?>
                    <p class="small text-secondary mb-0">Selecione um arquivo.</p>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          </div>

        <?php elseif ($wbTab === 'github'): ?>
          <div class="card border">
            <div class="card-body">
              <h2 class="h6 fw-semibold mb-2">Restaurar Arquivos Originais do Módulo Base via GitHub</h2>
              <p class="small text-secondary mb-3">Backup prévio em <code>application/backups/mapos-core-github-restore/</code>.</p>
              <?= renderScopedFlash($flash, 'wb_github') ?>
              <form method="post" class="row g-2 mb-3">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                <div class="col-md-4">
                  <label class="form-label small fw-semibold">Módulo base (instalação)</label>
                  <select class="form-select form-select-sm" name="installation_id" required>
                    <?php foreach ($installations as $inst): ?>
                      <option value="<?= (int)$inst['id'] ?>" <?= ((int)$inst['id'] === $selInstId) ? 'selected' : '' ?>><?= h($inst['name']) ?> (v<?= h($inst['mapos_version']) ?>)</option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-4">
                  <label class="form-label small fw-semibold">Repositório GitHub da base</label>
                  <input class="form-control form-control-sm font-mono" name="github_repo" value="<?= h($panelDefaultMaposRepo) ?>" required />
                </div>
                <div class="col-md-4">
                  <label class="form-label small fw-semibold">Versão / Tag (vazio = versão do ambiente)</label>
                  <input class="form-control form-control-sm font-mono" name="mapos_version" placeholder="ex.: 4.48.0 ou 6.0.0" />
                </div>
                <div class="col-12">
                  <label class="form-label small fw-semibold">Caminho relativo na base</label>
                  <input class="form-control form-control-sm font-mono" name="rel_path" value="<?= h((string)($wbGithubPreview['relPath'] ?? 'application/views/tema/topo.php')) ?>" required />
                </div>
                <div class="col-12 d-flex flex-wrap gap-2">
                  <button class="btn btn-outline-primary btn-sm" type="submit" name="action" value="wb_github_preview">Pré-visualizar do GitHub</button>
                  <button class="btn btn-success btn-sm fw-semibold" type="submit" name="action" value="wb_github_restore">Criar backup e restaurar na base</button>
                </div>
              </form>
              <?php if (is_array($wbGithubPreview) && !empty($wbGithubPreview['ok'])): ?>
                <div class="p-3 border rounded bg-body-tertiary small">
                  <div class="fw-semibold mb-1">Tag resolvida: <code><?= h((string)$wbGithubPreview['resolvedRef']) ?></code> · SHA-256: <code><?= h(substr((string)$wbGithubPreview['sha256'], 0, 16)) ?>…</code></div>
                  <pre class="mb-0 font-mono pm-maxh-280 pm-fs-115"><?= h(substr((string)$wbGithubPreview['content'], 0, 8000)) ?></pre>
                </div>
              <?php endif; ?>
            </div>
          </div>
        <?php elseif ($wbTab === 'fabrica'): ?>
          <?php
            $factoryInst = null;
            foreach ($installations as $instCand) {
                if ((int)$instCand['id'] === $selInstId) { $factoryInst = $instCand; break; }
            }
            if ($factoryInst === null && !empty($installations)) $factoryInst = $installations[0];
            $factoryPlan = null;
            if ($factoryInst !== null && !empty($_GET['analisar'])) {
                $factoryPlan = baseFactoryRestorePlan($db, $factoryInst, !isset($_GET['sem_comparar']));
            }
            $factoryActionLabel = ['restore' => 'Restaurar original', 'remove' => 'Remover', 'ignore' => 'Ignorar'];
            $factoryActionCls = ['restore' => 'text-bg-primary', 'remove' => 'text-bg-warning', 'ignore' => 'text-bg-secondary'];
            $factoryStatusCls = ['restaurado' => 'text-bg-success', 'removido' => 'text-bg-warning', 'falhou' => 'text-bg-danger', 'ignorado' => 'text-bg-secondary'];
          ?>
          <div class="card border">
            <div class="card-body">
              <h2 class="h6 fw-semibold mb-2">Modo de fábrica — restaurar em lote os arquivos alterados pelos módulos</h2>
              <div class="row g-3 small mb-3">
                <div class="col-12 col-md-6">
                  <div class="border rounded p-2 h-100">
                    <strong class="text-success">O que faz</strong>
                    <ul class="mb-0 ps-3">
                      <li>Restaura arquivos nativos ao original da tag; arquivo só de módulo é removido.</li>
                      <li>Backup prévio em <code>application/backups/painel-modo-fabrica/</code> — se falhar, nada muda.</li>
                      <li>Módulos desta base ficam inativos e as chaves são revogadas.</li>
                    </ul>
                  </div>
                </div>
                <div class="col-12 col-md-6">
                  <div class="border rounded p-2 h-100">
                    <strong class="text-danger">O que NÃO faz</strong>
                    <ul class="mb-0 ps-3">
                      <li>Não toca em <code>.env</code>, banco, uploads, backups nem dados.</li>
                      <li>Não apaga catálogo, configurações nem tabelas dos módulos.</li>
                    </ul>
                  </div>
                </div>
              </div>
              <?= renderScopedFlash($flash, 'wb_fabrica') ?>
              <?php if (!$isAdmin): ?>
                <div class="alert alert-warning small py-2">Apenas administradores do Painel podem analisar e executar o modo de fábrica.</div>
              <?php elseif ($factoryInst === null): ?>
                <p class="small text-secondary mb-0">Nenhum módulo base cadastrado. Cadastre uma base em Ambientes primeiro.</p>
              <?php else: ?>
                <form method="get" class="row g-2 align-items-end mb-3">
                  <input type="hidden" name="page" value="workbench" />
                  <input type="hidden" name="tab" value="fabrica" />
                  <input type="hidden" name="analisar" value="1" />
                  <div class="col-12 col-md-5">
                    <label class="form-label small fw-semibold">Módulo base (instalação)</label>
                    <select class="form-select form-select-sm" name="inst_id" required>
                      <?php foreach ($installations as $inst): ?>
                        <option value="<?= (int)$inst['id'] ?>" <?= ((int)$inst['id'] === (int)$factoryInst['id']) ? 'selected' : '' ?>><?= h($inst['name']) ?> (<?= h(basePluginLabel($inst)) ?> v<?= h($inst['mapos_version']) ?>)</option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="col-12 col-md-4">
                    <div class="form-check small">
                      <input class="form-check-input" type="checkbox" id="pmFabricaComparar" name="comparar" value="1" <?= empty($_GET['sem_comparar']) ? 'checked' : '' ?> onchange="document.getElementById('pmFabricaSemComparar').disabled=this.checked" />
                      <label class="form-check-label" for="pmFabricaComparar">Comparar com o original da tag no GitHub (recomendado)</label>
                      <input type="hidden" id="pmFabricaSemComparar" name="sem_comparar" value="1" <?= empty($_GET['sem_comparar']) ? 'disabled' : '' ?> />
                    </div>
                  </div>
                  <div class="col-12 col-md-3 d-grid">
                    <button class="btn btn-outline-primary btn-sm fw-semibold" type="submit">Analisar arquivos alterados</button>
                  </div>
                </form>

                <?php if (is_array($factoryPlan) && empty($factoryPlan['ok'])): ?>
                  <div class="alert alert-danger small py-2"><?= h((string)$factoryPlan['error']) ?></div>
                <?php elseif (is_array($factoryPlan)): ?>
                  <p class="small mb-2">
                    Base <strong><?= h($factoryInst['name']) ?></strong> · tag <code><?= h($factoryPlan['tag'] ?: '—') ?></code>
                    · <?= count($factoryPlan['modules']) ?> módulo(s) implantado(s)
                    · <span class="badge text-bg-primary"><?= (int)$factoryPlan['counts']['restore'] ?> restaurar</span>
                    <span class="badge text-bg-warning"><?= (int)$factoryPlan['counts']['remove'] ?> remover</span>
                    <span class="badge text-bg-secondary"><?= (int)$factoryPlan['counts']['ignore'] ?> ignorar</span>
                    <?php if (empty($factoryPlan['compared'])): ?><span class="text-warning">· sem comparação com a tag</span><?php endif; ?>
                  </p>
                  <?php if (empty($factoryPlan['items'])): ?>
                    <div class="alert alert-success small py-2">Nenhum arquivo conhecido alterado pelos módulos nesta base. Nada a restaurar.</div>
                  <?php else: ?>
                    <div class="table-responsive mb-3 pm-maxh-420">
                      <table class="table table-sm table-bordered small mb-0 align-middle">
                        <thead><tr><th>Arquivo</th><th>Ação</th><th>Origem / motivo</th><th>Original da tag</th></tr></thead>
                        <tbody>
                          <?php foreach ($factoryPlan['items'] as $fi): ?>
                            <tr>
                              <td class="font-mono text-break"><?= h($fi['rel']) ?></td>
                              <td class="text-nowrap"><span class="badge <?= $factoryActionCls[$fi['action']] ?? 'text-bg-secondary' ?>"><?= h($factoryActionLabel[$fi['action']] ?? $fi['action']) ?></span></td>
                              <td><?= h(implode(', ', $fi['origins'])) ?><div class="text-secondary"><?= h(implode('; ', $fi['reasons'])) ?>. <?= h($fi['detail']) ?></div></td>
                              <td class="text-nowrap"><?= h(str_replace('_', ' ', (string)$fi['originalStatus'])) ?><?= $fi['originalRef'] !== '' ? ' (' . h($fi['originalRef']) . ')' : '' ?></td>
                            </tr>
                          <?php endforeach; ?>
                        </tbody>
                      </table>
                    </div>
                    <form method="post" class="row g-2 align-items-end border rounded p-3 bg-body-tertiary">
                      <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                      <input type="hidden" name="action" value="wb_factory_restore" />
                      <input type="hidden" name="installation_id" value="<?= (int)$factoryInst['id'] ?>" />
                      <?php if (!empty($factoryPlan['compared'])): ?><input type="hidden" name="compare_original" value="1" /><?php endif; ?>
                      <div class="col-12 col-md-7 small">
                        <div class="form-check">
                          <input class="form-check-input" type="checkbox" id="pmFabricaCiencia" required />
                          <label class="form-check-label" for="pmFabricaCiencia">Entendo: arquivos restaurados/removidos com backup prévio e módulos desta base inativos.</label>
                        </div>
                      </div>
                      <div class="col-12 col-md-3">
                        <label class="form-label small fw-semibold" for="pmFabricaPalavra">Digite FABRICA para confirmar</label>
                        <input class="form-control form-control-sm font-mono" id="pmFabricaPalavra" name="confirm_word" autocomplete="off" required placeholder="FABRICA" />
                      </div>
                      <div class="col-12 col-md-2 d-grid">
                        <button class="btn btn-danger btn-sm fw-semibold" type="submit">Executar modo de fábrica</button>
                      </div>
                    </form>
                  <?php endif; ?>
                <?php endif; ?>
              <?php endif; ?>

              <?php if (is_array($wbFactoryResult) && !empty($wbFactoryResult['items'])
                    && (int)($wbFactoryResult['installation_id'] ?? 0) === (int)($factoryInst['id'] ?? 0)): ?>
                <h3 class="h6 fw-semibold mt-4 mb-2">Relatório da última execução</h3>
                <p class="small mb-2">Backup: <code class="text-break"><?= h((string)($wbFactoryResult['backupRel'] ?? '—')) ?></code>
                  · <?= (int)($wbFactoryResult['counts']['restaurado'] ?? 0) ?> restaurado(s),
                  <?= (int)($wbFactoryResult['counts']['removido'] ?? 0) ?> removido(s),
                  <?= (int)($wbFactoryResult['counts']['falhou'] ?? 0) ?> falha(s),
                  <?= (int)($wbFactoryResult['counts']['ignorado'] ?? 0) ?> ignorado(s).</p>
                <div class="table-responsive mb-2 pm-maxh-420">
                  <table class="table table-sm table-bordered small mb-0 align-middle">
                    <thead><tr><th>Arquivo</th><th>Resultado</th><th>Detalhe</th></tr></thead>
                    <tbody>
                      <?php foreach ($wbFactoryResult['items'] as $fr): ?>
                        <tr>
                          <td class="font-mono text-break"><?= h($fr['rel']) ?></td>
                          <td class="text-nowrap"><span class="badge <?= $factoryStatusCls[$fr['status']] ?? 'text-bg-secondary' ?>"><?= h($fr['status']) ?></span></td>
                          <td><?= h($fr['detail']) ?></td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
                <p class="small text-secondary mb-0"><?= h((string)($wbFactoryResult['guidance'] ?? '')) ?></p>
              <?php endif; ?>
            </div>
          </div>
        <?php endif; ?>

      <?php elseif ($page === 'admin'): ?>
        <div class="mb-4">
          <h1 class="h4 fw-bold mb-0">Administração do Painel</h1>
        </div>
        <?= renderScopedFlash($flash, 'panel_admin') ?>
        <div class="row g-4">
          <div class="col-lg-8">
            <div class="card border">
              <div class="card-body">
                <h2 class="h6 fw-semibold mb-3">Identidade, Segurança e Políticas do Painel</h2>
                <form method="post" class="row g-3">
                  <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                  <input type="hidden" name="action" value="save_panel_admin_settings" />
                  <div class="col-md-6">
                    <label class="form-label small fw-semibold">Nome da Instância do Painel</label>
                    <input class="form-control form-control-sm" name="app_name" value="<?= h($panelAppName) ?>" required />
                  </div>
                  <div class="col-md-6">
                    <label class="form-label small fw-semibold">Rótulo do Ambiente</label>
                    <input class="form-control form-control-sm" name="environment_label" value="<?= h($panelEnvLabel) ?>" placeholder="Produção / Homologação" />
                  </div>
                  <div class="col-md-6">
                    <label class="form-label small fw-semibold">URL Pública Base do Painel</label>
                    <input class="form-control form-control-sm" name="public_base_url" value="<?= h($panelPublicUrl) ?>" placeholder="https://painel.seudominio.com.br" />
                  </div>
                  <div class="col-md-6">
                    <label class="form-label small fw-semibold">Diretório raiz FTP (varredura de bases)</label>
                    <input class="form-control form-control-sm font-mono" name="ftp_base_directory" value="<?= h($ftpBaseDir) ?>" />
                  </div>
                  <div class="col-md-8">
                    <label class="form-label small fw-semibold">Repositório padrão da base MapOS (restauração GitHub)</label>
                    <input class="form-control form-control-sm font-mono" name="default_mapos_github_repo" value="<?= h($panelDefaultMaposRepo) ?>" />
                  </div>
                  <div class="col-md-6">
                    <label class="form-label small fw-semibold">E-mail remetente (recuperar senha)</label>
                    <input class="form-control form-control-sm" type="email" name="mail_from" value="<?= h(getSetting($db, 'mail_from', '')) ?>" placeholder="nao-responda@suaempresa.com.br" />
                  </div>
                  <div class="col-md-3">
                    <label class="form-label small fw-semibold">Alertar DDNS parado após (horas)</label>
                    <input class="form-control form-control-sm" type="number" min="1" max="720" name="ddns_alerta_horas" value="<?= (int)getSetting($db, 'ddns_alerta_horas', '24') ?>" />
                  </div>
                  <div class="col-md-3">
                    <label class="form-label small fw-semibold">Retenção de Logs (dias)</label>
                    <input class="form-control form-control-sm" type="number" min="7" max="365" name="audit_retention_days" value="<?= (int)$panelAuditRetention ?>" />
                  </div>
                  <div class="col-12">
                    <div class="form-check form-switch small mb-2">
                      <input class="form-check-input" type="checkbox" id="pmReqBkp" name="require_backup_before_edit" value="1" <?= $panelRequireBackup ? 'checked' : '' ?> />
                      <label class="form-check-label" for="pmReqBkp">Exigir backup automático obrigatório antes de editar ou restaurar arquivos</label>
                    </div>
                    <div class="form-check form-switch small mb-2">
                      <input class="form-check-input" type="checkbox" id="pmFinControl" name="financial_control_enabled" value="1" <?= financialControlEnabled($db) ? 'checked' : '' ?> />
                      <label class="form-check-label" for="pmFinControl">Controle financeiro SaaS</label>
                    </div>
                    <div class="form-check form-switch small">
                      <input class="form-check-input" type="checkbox" id="pmMaintMode" name="maintenance_mode" value="1" <?= $panelMaintMode ? 'checked' : '' ?> />
                      <label class="form-check-label" for="pmMaintMode">Modo manutenção administrativa (aviso no painel)</label>
                    </div>
                  </div>
                  <div class="col-12"><hr class="my-1" /><div class="fw-semibold small">Segurança na instalação de módulos</div></div>
                  <div class="col-md-6"><label class="form-label small fw-semibold">Confirmar risco alto do pacote</label>
                    <select class="form-select form-select-sm" name="security_ack_mode">
                      <?php $secAckModeAtual = moduleSecurityAckMode($db); ?>
                      <option value="nunca" <?= $secAckModeAtual === 'nunca' ? 'selected' : '' ?>>Não perguntar (instala direto, só registra) — padrão</option>
                      <option value="leva" <?= $secAckModeAtual === 'leva' ? 'selected' : '' ?>>Confirmar uma vez para todos os itens da leva</option>
                      <option value="sempre" <?= $secAckModeAtual === 'sempre' ? 'selected' : '' ?>>Perguntar em cada módulo</option>
                    </select>
                    <div class="form-text small">Vale para o aviso de acesso fora da API do Painel. Sem perguntar, fica registrado no console e na auditoria.</div></div>
                  <div class="col-12"><hr class="my-1" /><div class="fw-semibold small">Cliente que não pagar (inadimplência)</div></div>
                  <?php $inadCfg = inadimplenciaConfig($db); ?>
                  <div class="col-12">
                    <div class="form-check form-switch small">
                      <input class="form-check-input" type="checkbox" id="pmBlockOverdue" name="billing_block_on_overdue" value="1" <?= getSetting($db, 'billing_block_on_overdue', '0') === '1' ? 'checked' : '' ?> />
                      <label class="form-check-label" for="pmBlockOverdue">Pausar módulo/base de quem estiver vencido ou suspenso (libera ao regularizar; você nunca fica fora do Painel)</label>
                    </div>
                  </div>
                  <div class="col-md-4"><label class="form-label small fw-semibold">Bloquear</label>
                    <select class="form-select form-select-sm" name="billing_block_scope">
                      <option value="empresa" <?= $inadCfg['escopo'] === 'empresa' ? 'selected' : '' ?>>Empresa inteira</option>
                      <option value="base" <?= $inadCfg['escopo'] === 'base' ? 'selected' : '' ?>>Base (instalação)</option>
                      <option value="modulo" <?= $inadCfg['escopo'] === 'modulo' ? 'selected' : '' ?>>Só os módulos abaixo</option>
                    </select></div>
                  <div class="col-md-5"><label class="form-label small fw-semibold">Módulos (se for por módulo, separados por vírgula)</label>
                    <input class="form-control form-control-sm font-mono" name="billing_block_modules" value="<?= h(implode(',', $inadCfg['modulos'])) ?>" placeholder="mapos-pdv,mapos-tv-corporativa" /></div>
                  <div class="col-md-3"><label class="form-label small fw-semibold">Avisar antes (dias)</label>
                    <input class="form-control form-control-sm" type="number" min="0" max="30" name="billing_warn_days" value="<?= (int)$inadCfg['aviso_dias'] ?>" /></div>
                  <div class="col-12"><label class="form-label small fw-semibold">Mensagem para o cliente bloqueado</label>
                    <input class="form-control form-control-sm" name="billing_block_message" value="<?= h($inadCfg['mensagem']) ?>" /></div>
                  <div class="col-md-3"><label class="form-label small fw-semibold">Sua empresa</label>
                    <input class="form-control form-control-sm" name="billing_contact_company" value="<?= h($inadCfg['empresa']) ?>" /></div>
                  <div class="col-md-3"><label class="form-label small fw-semibold">Contato</label>
                    <input class="form-control form-control-sm" name="billing_contact_name" value="<?= h($inadCfg['contato']) ?>" /></div>
                  <div class="col-md-3"><label class="form-label small fw-semibold">Telefone</label>
                    <input class="form-control form-control-sm" name="billing_contact_phone" value="<?= h($inadCfg['telefone']) ?>" /></div>
                  <div class="col-md-3"><label class="form-label small fw-semibold">WhatsApp (com DDD)</label>
                    <input class="form-control form-control-sm" name="billing_contact_whatsapp" value="<?= h($inadCfg['whatsapp']) ?>" placeholder="5511999999999" /></div>
                  <div class="col-12">
                    <button class="btn btn-primary btn-sm fw-semibold" type="submit">Salvar Configurações Gerenciais</button>
                  </div>
                </form>
              </div>
            </div>
          </div>
          <div class="col-lg-4">
            <div class="card border h-100">
              <div class="card-body small">
                <h2 class="h6 fw-semibold mb-3">Atalhos Gerenciais v<?= h($painelVer) ?></h2>
                <div class="d-grid gap-2">
                  <a href="?page=users" class="btn btn-outline-secondary btn-sm text-start"><i class="bx bx-group me-1"></i>Gerenciar Usuários &amp; Perfis (<?= count($usersList) ?>)</a>
                  <a href="?page=system#card-prefix" class="btn btn-outline-secondary btn-sm text-start"><i class="bx bx-table me-1"></i>Prefixo de Tabelas: <code><?= h($maposTablePrefix) ?></code></a>
                  <a href="?page=system#card-zip-update" class="btn btn-outline-secondary btn-sm text-start"><i class="bx bx-cloud-upload me-1"></i>Atualização Core v<?= h($painelVer) ?> (.zip)</a>
                  <a href="?page=workbench&amp;tab=github" class="btn btn-outline-secondary btn-sm text-start"><i class="bx bx-git-branch me-1"></i>Restaurar original da base via GitHub</a>
                </div>
              </div>
            </div>
          </div>
        </div>

        <?php if ($isAdmin): ?>
        <div class="card border mt-4" id="telemetria">
          <div class="card-header bg-transparent py-3">
            <h2 class="h6 fw-semibold mb-0"><i class="bx bx-pulse me-1 text-success"></i>Telemetria anônima</h2>
          </div>
          <div class="card-body">
            <?php
              $pmTelemetryConsent = telemetryConsent($db);
              $pmTelemetryId = telemetryInstallId($db);
              $pmTelemetryEndpoint = telemetryEndpoint($db, $cfg);
              $pmTelemetryLastPing = (int)getSetting($db, 'telemetry_last_ping_at', '0');
            ?>
            <p class="small text-secondary">Desligada por padrão. Ligada, avisa <strong>uma vez só</strong> que o Painel foi instalado: sistema operacional e versão dele, com o ID único da instalação p/ não contar duas vezes. <strong>Não</strong> envia URL, IP, empresa, usuários, clientes nem dados da base, e não acompanha o uso depois.</p>
            <form method="post" class="row g-3">
              <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
              <input type="hidden" name="action" value="telemetry_settings" />
              <div class="col-12">
                <div class="form-check form-switch small">
                  <input class="form-check-input" type="checkbox" id="pmTelemetryEnabled" name="telemetry_enabled" value="1" <?= $pmTelemetryConsent === 'accepted' ? 'checked' : '' ?> />
                  <label class="form-check-label" for="pmTelemetryEnabled">Avisar a instalação (uma vez)</label>
                </div>
              </div>
              <div class="col-12 col-md-8">
                <label class="form-label small fw-semibold" for="pmTelemetryEndpoint">Endereço do aviso (URL completa)</label>
                <input class="form-control form-control-sm font-mono" id="pmTelemetryEndpoint" name="telemetry_endpoint" value="<?= h($pmTelemetryEndpoint) ?>" placeholder="https://painel.exemplo.com.br/index.php?api=telemetria&amp;route=ping" />
                <div class="form-text small">Por enquanto o padrão é localhost, p/ testar. Depois é só trocar aqui pelo endereço do serviço. Vazio ao salvar volta ao padrão.</div>
              </div>
              <div class="col-12 col-md-4 small text-secondary align-self-end">
                <?php if ($pmTelemetryConsent === 'accepted'): ?>
                  Ligada<?= $pmTelemetryId !== '' ? ' · ID <code>' . h(substr($pmTelemetryId, 0, 8)) . '…</code>' : '' ?> · último ping: <?= $pmTelemetryLastPing > 0 ? h(date('d/m/Y H:i', $pmTelemetryLastPing)) : 'nunca' ?>
                <?php elseif ($pmTelemetryConsent === 'declined'): ?>
                  Desligada (recusada/desativada; sem ID local).
                <?php else: ?>
                  Ainda não respondida no banner; nada é enviado.
                <?php endif; ?>
              </div>
              <div class="col-12">
                <button class="btn btn-primary btn-sm fw-semibold" type="submit">Salvar telemetria</button>
              </div>
            </form>
          </div>
        </div>
        <?php endif; ?>

        <div class="card border mt-4" id="connection-api">
          <div class="card-header bg-transparent py-3">
            <h2 class="h6 fw-semibold mb-0"><i class="bx bx-key me-1 text-success"></i>API de conexão — chaves</h2>
          </div>
          <div class="card-body">
            <p class="small text-secondary"><code>index.php?api=conexao&amp;route=status</code> · chave mostrada uma única vez.</p>
            <?php if (!empty($_SESSION['connection_key_once'])): ?>
              <div class="alert alert-success small">
                <strong>Sua nova chave (copie agora, não será mostrada de novo):</strong>
                <div class="font-mono text-break mt-1" id="pmConnectionKeyOnce"><?= h((string)$_SESSION['connection_key_once']) ?></div>
              </div>
              <?php unset($_SESSION['connection_key_once']); ?>
            <?php endif; ?>
            <?php if ($isAdmin): ?>
              <form method="post" class="row g-2 align-items-end mb-3">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                <input type="hidden" name="action" value="connection_key_create" />
                <div class="col-12 col-md-4"><label class="form-label small fw-semibold">Rótulo</label>
                  <input class="form-control form-control-sm" name="label" placeholder="Ex.: app do cliente" required /></div>
                <div class="col-6 col-md-2"><label class="form-label small fw-semibold">Expira em (dias, 0=nunca)</label>
                  <input class="form-control form-control-sm tabular-nums" type="number" min="0" name="expires_days" value="0" /></div>
                <div class="col-12 col-md-4">
                  <label class="form-label small fw-semibold">Escopos</label>
                  <div class="d-flex flex-wrap gap-2 small">
                    <?php foreach (connectionApiScopes() as $scopeKey => $scopeLabel): ?>
                      <span class="form-check"><input class="form-check-input" type="checkbox" name="scopes[]" value="<?= h($scopeKey) ?>" id="pmScope-<?= h(str_replace(':', '-', $scopeKey)) ?>" />
                      <label class="form-check-label" for="pmScope-<?= h(str_replace(':', '-', $scopeKey)) ?>" title="<?= h($scopeLabel) ?>"><code><?= h($scopeKey) ?></code></label></span>
                    <?php endforeach; ?>
                  </div>
                </div>
                <div class="col-12 col-md-2"><button class="btn btn-primary btn-sm w-100" type="submit">Criar chave</button></div>
              </form>
            <?php endif; ?>
            <div class="table-responsive">
              <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Rótulo</th><th>Chave</th><th>Escopos</th><th>Estado</th><th>Uso</th><th></th></tr></thead>
                <tbody>
                  <?php $connectionKeys = connectionKeyList($db); ?>
                  <?php if (empty($connectionKeys)): ?><tr><td colspan="6" class="small text-secondary">Nenhuma chave criada.</td></tr><?php endif; ?>
                  <?php foreach ($connectionKeys as $ck): ?>
                    <tr>
                      <td><?= h($ck['label']) ?><div class="small text-secondary">por <?= h($ck['created_by']) ?> em <?= h(date('d/m/Y', strtotime((string)$ck['created_at']))) ?></div></td>
                      <td class="font-mono small"><?= h($ck['key_prefix']) ?>…</td>
                      <td class="small"><code class="text-break"><?= h(implode(', ', json_decode((string)$ck['scopes_json'], true) ?: [])) ?></code></td>
                      <td class="small"><?= !empty($ck['active'])
                          ? (!empty($ck['expires_at']) && strtotime((string)$ck['expires_at']) < time()
                              ? '<span class="text-warning fw-semibold">Expirada</span>'
                              : '<span class="text-success fw-semibold">Ativa</span>' . (!empty($ck['expires_at']) ? '<div class="text-secondary">expira ' . h(date('d/m/Y', strtotime((string)$ck['expires_at']))) . '</div>' : ''))
                          : '<span class="text-secondary">Revogada</span>' ?></td>
                      <td class="small tabular-nums"><?= (int)$ck['use_count'] ?>x<?= !empty($ck['last_used_at']) ? '<div class="text-secondary">' . h(date('d/m/Y H:i', strtotime((string)$ck['last_used_at']))) . '</div>' : '' ?></td>
                      <td><?php if ($isAdmin && !empty($ck['active'])): ?>
                        <form method="post" class="m-0" onsubmit="return confirm('Revogar esta chave? Clientes que a usam param na hora.')">
                          <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                          <input type="hidden" name="action" value="connection_key_revoke" />
                          <input type="hidden" name="key_id" value="<?= (int)$ck['id'] ?>" />
                          <button class="btn btn-outline-danger btn-sm" type="submit">Revogar</button>
                        </form><?php endif; ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

      <?php elseif ($page === 'speedtest'): ?>
        <?php if (!$isAdmin): ?>
          <div class="alert alert-warning small">Apenas Administradores.</div>
        <?php else: $speedHistory = speedTestHistory($db); ?>
        <div class="mb-3 d-flex flex-wrap align-items-center gap-2">
          <h1 class="h4 fw-bold mb-0 me-auto">Teste de velocidade</h1>
          <button type="button" class="btn btn-primary btn-sm" id="pm-speed-start">Iniciar teste</button>
          <button type="button" class="btn btn-outline-secondary btn-sm d-none" id="pm-speed-cancel">Cancelar</button>
        </div>
        <div class="progress mb-3 d-none" id="pm-speed-progress-wrap" style="height:6px">
          <div class="progress-bar" id="pm-speed-progress" role="progressbar" style="width:0%"></div>
        </div>
        <div class="small text-secondary mb-3" id="pm-speed-status" role="status" aria-live="polite">Mede latência, download e upload entre este aparelho e o servidor do Painel.</div>
        <div class="row g-3 mb-3">
          <div class="col-6 col-lg-3"><div class="card border h-100"><div class="card-body"><div class="small text-secondary fw-semibold">Latência</div><div class="fs-5 fw-bold tabular-nums mt-1" id="pm-speed-latency">—</div><div class="small text-secondary" id="pm-speed-latency-min"></div></div></div></div>
          <div class="col-6 col-lg-3"><div class="card border h-100"><div class="card-body"><div class="small text-secondary fw-semibold">Download</div><div class="fs-5 fw-bold tabular-nums mt-1" id="pm-speed-download">—</div></div></div></div>
          <div class="col-6 col-lg-3"><div class="card border h-100"><div class="card-body"><div class="small text-secondary fw-semibold">Upload</div><div class="fs-5 fw-bold tabular-nums mt-1" id="pm-speed-upload">—</div></div></div></div>
          <div class="col-6 col-lg-3"><div class="card border h-100"><div class="card-body"><div class="small text-secondary fw-semibold">Conexão</div><div class="fs-5 fw-bold mt-1" id="pm-speed-class">—</div></div></div></div>
        </div>
        <div class="card border mb-3"><div class="card-body">
          <div class="fw-semibold small mb-2">Tempo de resposta das bases</div>
          <div class="small" id="pm-speed-bases"><span class="text-secondary">Aparece ao fim do teste.</span></div>
        </div></div>
        <div class="card border"><div class="card-body">
          <div class="fw-semibold small mb-2">Últimas medições</div>
          <?php if (!$speedHistory): ?><div class="small text-secondary">Nenhuma medição ainda.</div>
          <?php else: ?><div class="table-responsive"><table class="table table-sm small mb-0 tabular-nums">
            <thead><tr><th>Data/hora</th><th>Download</th><th>Upload</th><th>Latência</th><th>Conexão</th></tr></thead>
            <tbody>
            <?php foreach (array_slice($speedHistory, 0, 10) as $sh): ?>
              <tr><td><?= h(date('d/m/Y H:i', strtotime((string)$sh['at']) ?: time())) ?></td>
              <td><?= h(number_format((float)$sh['download_mbps'], 2, ',', '.')) ?> Mbps</td>
              <td><?= h(number_format((float)$sh['upload_mbps'], 2, ',', '.')) ?> Mbps</td>
              <td><?= h(number_format((float)$sh['latency_ms'], 0, ',', '.')) ?> ms</td>
              <td><?= h((string)$sh['class']) ?></td></tr>
            <?php endforeach; ?>
            </tbody></table></div><?php endif; ?>
        </div></div>
        <script>
        (function(){
          var csrf = <?= json_encode($_SESSION['csrf_token'] ?? '') ?>;
          var startBtn = document.getElementById('pm-speed-start');
          var cancelBtn = document.getElementById('pm-speed-cancel');
          var statusEl = document.getElementById('pm-speed-status');
          var wrap = document.getElementById('pm-speed-progress-wrap');
          var bar = document.getElementById('pm-speed-progress');
          var ctrl = null;
          function setProgress(pct, label){ wrap.classList.remove('d-none'); bar.style.width = pct + '%'; if (label) statusEl.textContent = label; }
          function fmtMbps(v){ return v.toFixed(2).replace('.', ',') + ' Mbps'; }
          function classify(dl, lat){ if (dl >= 25 && lat <= 80) return 'boa'; if (dl >= 5 && lat <= 200) return 'regular'; return 'fraca'; }
          async function ping(){
            var times = [];
            for (var i = 0; i < 5; i++) {
              var t0 = performance.now();
              var r = await fetch('index.php?page=speed_ping&r=' + Math.random(), {credentials:'same-origin', cache:'no-store', signal: ctrl.signal});
              if (!r.ok) throw new Error('ping');
              await r.json();
              times.push(performance.now() - t0);
              setProgress(5 + i * 3, 'Medindo latência…');
            }
            times.sort(function(a,b){ return a-b; });
            return { avg: times.reduce(function(a,b){return a+b;},0) / times.length, min: times[0] };
          }
          async function download(){
            var sizes = [262144, 1048576, 4194304, 8388608], totalBytes = 0, totalMs = 0;
            for (var i = 0; i < sizes.length; i++) {
              var t0 = performance.now();
              var r = await fetch('index.php?page=speed_download&bytes=' + sizes[i] + '&r=' + Math.random(), {credentials:'same-origin', cache:'no-store', signal: ctrl.signal});
              if (!r.ok) throw new Error('download');
              var buf = await r.arrayBuffer();
              var ms = performance.now() - t0;
              totalBytes += buf.byteLength; totalMs += ms;
              document.getElementById('pm-speed-download').textContent = fmtMbps(totalBytes * 8 / (totalMs / 1000) / 1e6);
              setProgress(25 + i * 12, 'Medindo download…');
              if (ms > 3500) break; // adaptativo: não travar hospedagem/rede lenta
            }
            return totalBytes * 8 / (totalMs / 1000) / 1e6;
          }
          function payload(bytes){
            var buf = new Uint8Array(bytes);
            for (var off = 0; off < bytes; off += 65536) crypto.getRandomValues(buf.subarray(off, Math.min(off + 65536, bytes)));
            return buf;
          }
          async function upload(){
            var sizes = [262144, 1048576, 2097152, 4194304], totalBytes = 0, totalMs = 0;
            for (var i = 0; i < sizes.length; i++) {
              var body = payload(sizes[i]);
              var t0 = performance.now();
              var r = await fetch('index.php?page=speed_upload', {method:'POST', credentials:'same-origin', cache:'no-store', signal: ctrl.signal,
                headers: {'Content-Type':'application/octet-stream', 'X-CSRF-Token': csrf}, body: body});
              if (!r.ok) throw new Error('upload');
              var j = await r.json();
              var ms = performance.now() - t0;
              totalBytes += (j.bytes || sizes[i]); totalMs += ms;
              document.getElementById('pm-speed-upload').textContent = fmtMbps(totalBytes * 8 / (totalMs / 1000) / 1e6);
              setProgress(75 + i * 5, 'Medindo upload…');
              if (ms > 3500) break;
            }
            return totalBytes * 8 / (totalMs / 1000) / 1e6;
          }
          startBtn.addEventListener('click', async function(){
            ctrl = new AbortController();
            startBtn.disabled = true; cancelBtn.classList.remove('d-none');
            try {
              var lat = await ping();
              document.getElementById('pm-speed-latency').textContent = Math.round(lat.avg) + ' ms';
              document.getElementById('pm-speed-latency-min').textContent = 'mínimo ' + Math.round(lat.min) + ' ms';
              var dl = await download();
              var ul = await upload();
              setProgress(95, 'Medindo as bases…');
              var bases = [];
              try {
                var rb = await fetch('index.php?page=speed_bases', {method:'POST', credentials:'same-origin', cache:'no-store', signal: ctrl.signal,
                  headers: {'X-CSRF-Token': csrf}});
                var jb = await rb.json();
                bases = jb.bases || [];
              } catch (e) { if (e.name === 'AbortError') throw e; }
              var basesEl = document.getElementById('pm-speed-bases');
              basesEl.innerHTML = bases.length ? bases.map(function(b){
                var d = document.createElement('div');
                d.textContent = b.name + ': ' + (b.ms === null ? 'sem resposta' : b.ms + ' ms');
                return d.outerHTML;
              }).join('') : '<span class="text-secondary">Nenhuma base cadastrada.</span>';
              var cls = classify(dl, lat.avg);
              document.getElementById('pm-speed-class').textContent = cls;
              var fd = new FormData();
              fd.append('csrf_token', csrf);
              fd.append('result', JSON.stringify({latency_ms: lat.avg, latency_min_ms: lat.min, download_mbps: dl, upload_mbps: ul, bases: bases}));
              await fetch('index.php?page=speed_save', {method:'POST', credentials:'same-origin', body: fd});
              setProgress(100, 'Teste concluído.');
            } catch (e) {
              statusEl.textContent = (e && e.name === 'AbortError') ? 'Teste cancelado.' : 'Não consegui medir. Confira a conexão e tente de novo.';
            } finally {
              startBtn.disabled = false; cancelBtn.classList.add('d-none');
              setTimeout(function(){ wrap.classList.add('d-none'); bar.style.width = '0%'; }, 1200);
            }
          });
          cancelBtn.addEventListener('click', function(){ if (ctrl) ctrl.abort(); });
        })();
        </script>
        <?php endif; ?>

        <?php if ($isAdmin): ?>
        <div class="card border mt-4" id="atualizador">
          <div class="card-header bg-transparent py-3">
            <h2 class="h6 fw-semibold mb-0"><i class="bx bx-refresh me-1 text-success"></i>App de atualização (Windows)</h2>
          </div>
          <div class="card-body">
            <p class="small text-secondary">ID único deste Painel (p/ suporte): <code class="user-select-all"><?= h(painelIdUnico($db)) ?></code>
              <form method="post" class="d-inline" onsubmit="return confirm('Regenerar o ID único? Ele muda no app e na telemetria.');">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                <input type="hidden" name="action" value="painel_id_regenerar" />
                <button class="btn btn-link btn-sm p-0 align-baseline" type="submit">Regenerar</button>
              </form></p>
            <p class="small text-secondary">Baixe o <strong>Painel-Atualizador.exe</strong>, instale no PC do local e cole o token dele nas configurações do app (a configuração do app tem senha própria). Cada local tem um token; revogar corta o acesso na hora.</p>
            <?php $atTokenNovo = (string)($_SESSION['atualizador_token_novo'] ?? ''); unset($_SESSION['atualizador_token_novo']); ?>
            <?php if ($atTokenNovo !== ''): ?>
              <div class="alert alert-success small">Token do local (copie agora, só aparece esta vez):<br><code class="user-select-all"><?= h($atTokenNovo) ?></code></div>
            <?php endif; ?>
            <div class="d-flex flex-wrap gap-2 mb-3">
              <a class="btn btn-primary btn-sm" href="assets/atualizador/Painel-Atualizador.exe" download><i class="bx bx-download me-1"></i>Baixar Painel-Atualizador.exe</a>
              <a class="btn btn-outline-secondary btn-sm" href="assets/atualizador/Painel-Atualizador.exe.sha256" download>Hash SHA-256</a>
            </div>
            <form method="post" class="row g-2 align-items-end mb-3">
              <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
              <input type="hidden" name="action" value="atualizador_criar_local" />
              <div class="col-md-6"><label class="form-label small fw-semibold">Nome do local</label>
                <input class="form-control form-control-sm" name="local_nome" placeholder="Ex.: Loja Centro, Caixa 1" required /></div>
              <div class="col-md-3"><button class="btn btn-success btn-sm w-100" type="submit">Criar token do local</button></div>
            </form>
            <?php $atLocais = atualizadorLocais($db); ?>
            <?php if ($atLocais): ?>
            <div class="table-responsive"><table class="table table-sm align-middle mb-0">
              <thead><tr><th>Local</th><th>Situação</th><th>App</th><th>Último acesso</th><th></th></tr></thead>
              <tbody>
              <?php foreach ($atLocais as $atLocal): ?>
                <tr>
                  <td class="fw-semibold"><?= h((string)$atLocal['nome']) ?></td>
                  <td><?= !empty($atLocal['ativo']) ? 'Ativo' : 'Revogado' ?></td>
                  <td><?= h((string)($atLocal['versao_app'] ?: '—')) ?></td>
                  <td class="small"><?= h((string)($atLocal['ultimo_acesso'] ?: 'nunca')) ?></td>
                  <td class="text-end">
                    <?php if (!empty($atLocal['ativo'])): ?>
                    <form method="post" class="d-inline" onsubmit="return confirm('Revogar o token deste local? O app para de acessar.');">
                      <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
                      <input type="hidden" name="action" value="atualizador_revogar_local" />
                      <input type="hidden" name="local_id" value="<?= (int)$atLocal['id'] ?>" />
                      <button class="btn btn-outline-danger btn-sm" type="submit">Revogar</button>
                    </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody></table></div>
            <?php else: ?>
              <p class="small text-secondary mb-0">Nenhum local ainda. Crie o primeiro acima.</p>
            <?php endif; ?>
          </div>
        </div>
        <?php endif; ?>

      <?php elseif ($page === 'ddns'): ?>
        <?php if (!$isAdmin): ?>
          <div class="card border"><div class="card-body small text-secondary">DDNS é só para administradores do Painel.</div></div>
        <?php else: ?>
        <?php
          $ddnsLista = ddnsHosts($db);
          $ddnsCfg = ddnsConfig($db);
          $ddnsAlertas = [];
          foreach ($ddnsLista as $dhAlerta) {
            $alerta = ddnsAlerta($dhAlerta, (int)$ddnsCfg['alerta_horas']);
            if ($alerta) $ddnsAlertas[(int)$dhAlerta['id']] = $alerta;
          }
          $ddnsDominioPublico = ddnsDominioPublico($db);
          $ddnsBase = $panelPublicUrl !== '' ? rtrim($panelPublicUrl, '/') : ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '') . rtrim(dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/'));
          $ddnsChaveNova = (string)($_SESSION['ddns_chave_nova'] ?? '');
          unset($_SESSION['ddns_chave_nova']);
        ?>
        <div class="mb-3" data-pm-tutorial-tela="ddns">
          <h1 class="h4 fw-bold mb-1">DDNS</h1>
          <p class="small text-secondary mb-0">Um lugar para cada loja/filial. Quem atualiza o IP é o roteador de cada lugar: ele chama a URL de atualização quando o IP muda. O Painel só guarda o IP que o roteador avisou.</p>
        </div>
        <?php if ($ddnsChaveNova !== ''): ?>
          <div class="alert alert-warning small">Chave nova: <code class="user-select-all"><?= h($ddnsChaveNova) ?></code> — ela também fica no card do lugar, pronta para colar no roteador.</div>
        <?php endif; ?>
        <div class="card border mb-3"><div class="card-body">
          <h2 class="h6 fw-semibold mb-2">Endereço do DDNS</h2>
          <form method="post" class="row g-2 align-items-center">
            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
            <input type="hidden" name="action" value="ddns_dominio_save" />
            <div class="col-md-6"><input class="form-control form-control-sm font-mono" name="ddns_dominio_publico" value="<?= h($ddnsDominioPublico) ?>" placeholder="ddns.suaempresa.com.br" /></div>
            <div class="col-auto"><button class="btn btn-outline-primary btn-sm" type="submit">Salvar</button></div>
          </form>
          <div class="form-text mt-2">É o endereço que aparece na URL modelo de cada lugar. Deixe vazio para usar o endereço atual do Painel. Antes de usar, aponte esse subdomínio no DNS do seu domínio para o servidor do Painel: registro A com o IP do servidor, ou CNAME para o endereço do Painel. O Painel precisa abrir nesse endereço, na raiz (sem pasta). Isso é feito no seu provedor de DNS; o Painel não cria o registro sozinho.</div>
        </div></div>
        <?php if ($ddnsAlertas): ?>
          <div class="alert alert-warning small" data-pm-tour="ddns-alerta"><strong><?= count($ddnsAlertas) ?> lugar(es) sem atualizar</strong> há mais de <?= (int)$ddnsCfg['alerta_horas'] ?>h: <?= h(implode(', ', array_map(static fn(array $dh): string => (string)($dh['nome'] ?: $dh['dominio']), array_filter($ddnsLista, static fn(array $dh): bool => isset($ddnsAlertas[(int)$dh['id']]))))) ?>. Confira internet e roteador de cada um.</div>
        <?php else: ?>
          <div data-pm-tour="ddns-alerta" class="small text-secondary mb-3">Nenhum lugar parado<?= (int)$ddnsCfg['alerta_horas'] > 0 ? ' (alerta acima de ' . (int)$ddnsCfg['alerta_horas'] . 'h sem atualizar)' : ' (alerta desligado nas configurações)' ?>.</div>
        <?php endif; ?>
        <div class="card border mb-3"><div class="card-body">
          <h2 class="h6 fw-semibold mb-2">Configurações</h2>
          <form method="post" class="row g-2 align-items-end">
            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
            <input type="hidden" name="action" value="ddns_config_save" />
            <div class="col-md-2"><label class="form-label small mb-1">TTL padrão (s)</label><input class="form-control form-control-sm" type="number" name="ddns_ttl_padrao" value="<?= (int)$ddnsCfg['ttl_padrao'] ?>" min="30" max="3600" /></div>
            <div class="col-md-2"><label class="form-label small mb-1">Alertar sem atualizar há (h)</label><input class="form-control form-control-sm" type="number" name="ddns_alerta_horas" value="<?= (int)$ddnsCfg['alerta_horas'] ?>" min="0" max="720" title="0 desliga o alerta" /></div>
            <div class="col-md-2"><label class="form-label small mb-1">Destino padrão</label><select class="form-select form-select-sm" name="ddns_esquema_padrao"><option value="http" <?= $ddnsCfg['esquema_padrao'] !== 'https' ? 'selected' : '' ?>>http</option><option value="https" <?= $ddnsCfg['esquema_padrao'] === 'https' ? 'selected' : '' ?>>https</option></select></div>
            <div class="col-md-2"><label class="form-label small mb-1">Porta padrão</label><input class="form-control form-control-sm" type="number" name="ddns_porta_padrao" value="<?= (int)$ddnsCfg['porta_padrao'] > 0 ? (int)$ddnsCfg['porta_padrao'] : '' ?>" min="0" max="65535" placeholder="Padrão" /></div>
            <div class="col-md-2"><label class="form-label small mb-1">Caminho padrão</label><input class="form-control form-control-sm font-mono" name="ddns_caminho_padrao" value="<?= h($ddnsCfg['caminho_padrao']) ?>" placeholder="/login" /></div>
            <div class="col-auto"><button class="btn btn-outline-primary btn-sm" type="submit">Salvar</button></div>
          </form>
          <div class="form-text mt-2">TTL e destino padrão entram preenchidos em lugar novo (dá para trocar em cada lugar). Alerta 0 desliga.</div>
        </div></div>
        <div class="card border mb-3" data-pm-tour="ddns-novo"><div class="card-body">
          <h2 class="h6 fw-semibold mb-2">Novo lugar</h2>
          <form method="post" class="row g-2">
            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
            <input type="hidden" name="action" value="ddns_save" />
            <div class="col-md-4"><input class="form-control form-control-sm" name="nome" placeholder="Nome (ex.: Loja Centro)" required /></div>
            <div class="col-md-4"><input class="form-control form-control-sm font-mono" name="dominio" placeholder="loja.suaempresa.com.br" required /></div>
            <div class="col-md-2"><input class="form-control form-control-sm" type="number" name="ttl" value="<?= (int)$ddnsCfg['ttl_padrao'] ?>" min="30" max="3600" title="TTL em segundos" /></div>
            <div class="col-md-2 d-flex align-items-center gap-2">
              <div class="form-check mb-0"><input class="form-check-input" type="checkbox" name="ativo" value="1" checked id="ddnsAtivoNovo" /><label class="form-check-label small" for="ddnsAtivoNovo">Ativo</label></div>
              <button class="btn btn-primary btn-sm" type="submit">Criar</button>
            </div>
            <div class="col-md-2"><select class="form-select form-select-sm" name="esquema" title="Como o subdomínio abre o IP"><option value="http" <?= $ddnsCfg['esquema_padrao'] !== 'https' ? 'selected' : '' ?>>http</option><option value="https" <?= $ddnsCfg['esquema_padrao'] === 'https' ? 'selected' : '' ?>>https</option></select></div>
            <div class="col-md-2"><input class="form-control form-control-sm" type="number" name="porta" value="<?= (int)$ddnsCfg['porta_padrao'] > 0 ? (int)$ddnsCfg['porta_padrao'] : '' ?>" min="0" max="65535" placeholder="Porta (opcional)" /></div>
            <div class="col-md-4"><input class="form-control form-control-sm font-mono" name="caminho" value="<?= h($ddnsCfg['caminho_padrao']) ?>" placeholder="Caminho (opcional, ex.: /login)" /></div>
            <div class="col-md-4 form-text">Porta/caminho que o subdomínio do lugar abre no IP atual.</div>
          </form>
          <div class="form-text mt-2">Depois de criar, cole no roteador do lugar os dados do card dele. No TP-Link ER605 é em Custom DDNS.</div>
        </div></div>
        <div data-pm-tour="ddns-lista">
        <?php foreach ($ddnsLista as $dh):
          $ddnsChaveCard = ddnsChaveExibicao($dh, $isAdmin);
          $modelo = ddnsUrlModelo($ddnsBase, (string)$dh['dominio'], $ddnsDominioPublico, $ddnsChaveCard['copiavel'] ? $ddnsChaveCard['valor'] : '');
          $ddnsStatus = (!empty($dh['ativo']) ? 'ativo' : 'desligado') . ($dh['ultimo_status'] ? ' (' . $dh['ultimo_status'] . ')' : '');
          $ddnsCampos = [
            ['URL de atualização (TP-Link ER605)', $modelo['tplink'], true],
            ['URL genérica de atualização', $modelo['generico'], true],
            ['Usuário', $modelo['usuario'], true],
            ['Chave (senha/token)', $ddnsChaveCard['valor'], $ddnsChaveCard['copiavel']],
            ['Domínio/subdomínio', (string)$dh['dominio'], true],
            ['IP atual', (string)($dh['ip_atual'] ?: '—'), !empty($dh['ip_atual'])],
            ['Última atualização', (string)($dh['ultima_atualizacao'] ?: 'nunca'), !empty($dh['ultima_atualizacao'])],
            ['Status', $ddnsStatus, true],
          ];
        ?>
        <div class="card border mb-3"><div class="card-body">
          <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <strong><?= h($dh['nome'] ?: $dh['dominio']) ?></strong>
            <code><?= h($dh['dominio']) ?></code>
            <span class="badge <?= !empty($dh['ativo']) ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= !empty($dh['ativo']) ? 'ativo' : 'desligado' ?></span>
            <?php if (isset($ddnsAlertas[(int)$dh['id']])): ?><span class="badge text-bg-warning" title="<?= h($ddnsAlertas[(int)$dh['id']]['texto']) ?>">sem atualizar há <?= (int)$ddnsAlertas[(int)$dh['id']]['horas'] ?>h</span><?php endif; ?>
            <span class="small text-secondary">IP atual: <strong><?= h((string)($dh['ip_atual'] ?: '—')) ?></strong> · TTL <?= (int)$dh['ttl'] ?>s · última atualização: <?= h((string)($dh['ultima_atualizacao'] ?: 'nunca')) ?><?= $dh['ultimo_status'] ? ' (' . h((string)$dh['ultimo_status']) . ')' : '' ?></span>
          </div>
          <div class="small mb-2">
            <div class="fw-semibold mb-1">Configuração do roteador — quem atualiza o IP é o roteador deste lugar</div>
            <?php foreach ($ddnsCampos as [$ddnsRotulo, $ddnsValor, $ddnsCopiavel]): ?>
            <div class="d-flex flex-wrap align-items-center gap-2 py-1 border-bottom">
              <span class="text-secondary" style="min-width:11rem"><?= h($ddnsRotulo) ?></span>
              <?php if ($ddnsValor !== ''): ?><code class="user-select-all text-break flex-grow-1"><?= h($ddnsValor) ?></code><?php else: ?><span class="text-secondary flex-grow-1">chave antiga não fica guardada — marque Trocar chave e salve para ela aparecer aqui, e atualize no roteador</span><?php endif; ?>
              <?php if ($ddnsCopiavel): ?><button type="button" class="btn btn-outline-secondary btn-sm" data-pm-copy="<?= h($ddnsValor) ?>">Copiar</button><?php endif; ?>
            </div>
            <?php endforeach; ?>
          </div>
          <div class="form-text mb-2">Acesso pelo subdomínio <code><?= h($dh['dominio']) ?></code>: baixe o arquivo e coloque como <code>index.php</code> na pasta desse subdomínio na hospedagem. Ao acessar, ele abre o IP atual deste lugar<?= ((int)$dh['porta'] > 0 || (string)$dh['caminho'] !== '') ? ' em ' . h((string)$dh['esquema']) . '://IP' . ((int)$dh['porta'] > 0 ? ':' . (int)$dh['porta'] : '') . h((string)$dh['caminho']) : '' ?>. Baixar de novo troca a chave de leitura e o arquivo anterior para de funcionar.</div>
          <form method="post" class="row g-2 align-items-center">
            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
            <input type="hidden" name="ddns_id" value="<?= (int)$dh['id'] ?>" />
            <div class="col-md-3"><input class="form-control form-control-sm" name="nome" value="<?= h($dh['nome']) ?>" /></div>
            <div class="col-md-3"><input class="form-control form-control-sm font-mono" name="dominio" value="<?= h($dh['dominio']) ?>" /></div>
            <div class="col-md-1"><input class="form-control form-control-sm" type="number" name="ttl" value="<?= (int)$dh['ttl'] ?>" min="30" max="3600" title="TTL em segundos" /></div>
            <div class="col-auto"><select class="form-select form-select-sm" name="esquema" title="Como o subdomínio abre o IP"><option value="http" <?= (string)$dh['esquema'] !== 'https' ? 'selected' : '' ?>>http</option><option value="https" <?= (string)$dh['esquema'] === 'https' ? 'selected' : '' ?>>https</option></select></div>
            <div class="col-md-1"><input class="form-control form-control-sm" type="number" name="porta" value="<?= (int)$dh['porta'] > 0 ? (int)$dh['porta'] : '' ?>" min="0" max="65535" placeholder="Porta" title="Porta que o subdomínio abre (vazio = padrão)" /></div>
            <div class="col-md-2"><input class="form-control form-control-sm font-mono" name="caminho" value="<?= h($dh['caminho']) ?>" placeholder="/caminho" title="Caminho que o subdomínio abre (opcional)" /></div>
            <div class="col-auto"><div class="form-check mb-0"><input class="form-check-input" type="checkbox" name="ativo" value="1" <?= !empty($dh['ativo']) ? 'checked' : '' ?> id="ddnsAtivo<?= (int)$dh['id'] ?>" /><label class="form-check-label small" for="ddnsAtivo<?= (int)$dh['id'] ?>">Ativo</label></div></div>
            <div class="col-auto"><div class="form-check mb-0"><input class="form-check-input" type="checkbox" name="trocar_chave" value="1" id="ddnsChave<?= (int)$dh['id'] ?>" /><label class="form-check-label small" for="ddnsChave<?= (int)$dh['id'] ?>">Trocar chave</label></div></div>
            <div class="col-auto d-flex gap-2">
              <button class="btn btn-outline-primary btn-sm" type="submit" name="action" value="ddns_save">Salvar</button>
              <button class="btn btn-outline-success btn-sm" type="submit" name="action" value="ddns_baixar" title="Baixa o index.php para a pasta do subdomínio deste lugar" onclick="return confirm('Baixar troca a chave de leitura: o arquivo anterior para de funcionar. Continuar?')">Baixar arquivo</button>
              <button class="btn btn-outline-secondary btn-sm" type="submit" name="action" value="ddns_test" title="Grava seu IP atual como teste">Testar</button>
              <button class="btn btn-outline-danger btn-sm" type="submit" name="action" value="ddns_delete" onclick="return confirm('Excluir este lugar DDNS?')">Excluir</button>
            </div>
          </form>
          <?php $hist = ddnsHistorico($db, (int)$dh['id'], 5); if ($hist): ?>
          <div class="small text-secondary mt-2">Últimas: <?= h(implode(' · ', array_map(static fn(array $r): string => $r['created_at'] . ' ' . $r['ip'] . ' (' . $r['resultado'] . ')', $hist))) ?></div>
          <?php endif; ?>
        </div></div>
        <?php endforeach; ?>
        </div>
        <?php if (!$ddnsLista): ?><div class="card border"><div class="card-body small text-secondary">Nenhum lugar ainda. Crie o primeiro acima.</div></div><?php endif; ?>
        <script>
        (function () {
          document.querySelectorAll('[data-pm-copy]').forEach(function (b) {
            b.addEventListener('click', function () {
              var texto = b.getAttribute('data-pm-copy');
              function feito() { var antes = b.textContent; b.textContent = 'Copiado'; setTimeout(function () { b.textContent = antes; }, 1500); }
              function reserva() {
                var a = document.createElement('textarea');
                a.value = texto; a.style.position = 'fixed'; a.style.opacity = '0';
                document.body.appendChild(a); a.select();
                try { document.execCommand('copy'); feito(); } catch (e) {}
                document.body.removeChild(a);
              }
              if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(texto).then(feito).catch(reserva);
              } else { reserva(); }
            });
          });
        })();
        </script>
        <?php endif; ?>

      <?php elseif ($page === 'docs'): ?>
        <?php
          $pmDocBusca = trim((string)($_GET['q'] ?? ''));
          $pmDocSlug = trim((string)($_GET['doc'] ?? ''));
          $pmDoc = $pmDocSlug !== '' ? painelDocsObter($db, $pmDocSlug) : null;
          $pmDocs = $pmDoc ? null : painelDocsBuscar($db, $pmDocBusca);
          $pmDocsMostrados = $pmDocs ? array_slice($pmDocs['itens'], 0, 60) : [];
        ?>
        <div class="mb-3">
          <h1 class="h4 fw-bold mb-0">Documentação</h1>
          <p class="small text-secondary mb-0">PAINEL Master v<?= h($painelVer) ?> · guias, documentos do Painel e README dos módulos.</p>
        </div>
        <form method="get" class="card border mb-3"><div class="card-body py-2">
          <input type="hidden" name="page" value="docs" />
          <div class="row g-2">
            <div class="col"><input class="form-control form-control-sm" name="q" value="<?= h($pmDocBusca) ?>" placeholder="Buscar na documentação (ex.: backup, 2FA, instalar módulo)" autofocus /></div>
            <div class="col-auto d-flex gap-1">
              <button class="btn btn-primary btn-sm" type="submit">Buscar</button>
              <?php if ($pmDocBusca !== '' || $pmDoc): ?><a class="btn btn-outline-secondary btn-sm" href="?page=docs">Limpar</a><?php endif; ?>
            </div>
          </div>
        </div></form>
        <?php if ($pmDoc): ?>
          <div class="card border"><div class="card-body">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
              <span class="badge text-bg-secondary"><?= h($pmDoc['fonte']) ?></span>
              <a class="btn btn-outline-secondary btn-sm" href="?page=docs<?= $pmDocBusca !== '' ? '&amp;q=' . h(urlencode($pmDocBusca)) : '' ?>">Voltar p/ a lista</a>
            </div>
            <div class="small"><?= painelDocsRenderMd((string)$pmDoc['conteudo']) ?></div>
          </div></div>
        <?php elseif ($pmDocSlug !== ''): ?>
          <div class="alert alert-warning small">Documento não encontrado. <a href="?page=docs">Ver a lista</a>.</div>
        <?php else: ?>
          <p class="small text-secondary"><?= $pmDocs['total'] ?> documento(s)<?= $pmDocBusca !== '' ? ' com "' . h($pmDocBusca) . '"' : '' ?><?= $pmDocs['total'] > count($pmDocsMostrados) ? ' — mostrando os primeiros ' . count($pmDocsMostrados) . ', refine a busca' : '' ?>.</p>
          <div class="card border"><div class="list-group list-group-flush">
            <?php foreach ($pmDocsMostrados as $pmItem): ?>
              <a class="list-group-item list-group-item-action py-2" href="?page=docs&amp;doc=<?= h(urlencode((string)$pmItem['slug'])) ?><?= $pmDocBusca !== '' ? '&amp;q=' . h(urlencode($pmDocBusca)) : '' ?>">
                <span class="d-flex flex-wrap align-items-center gap-2">
                  <strong class="small flex-grow-1"><?= h($pmItem['titulo']) ?></strong>
                  <span class="badge text-bg-secondary"><?= h($pmItem['fonte']) ?></span>
                </span>
                <?php if (!empty($pmItem['trecho'])): ?><span class="small text-secondary d-block mt-1"><?= h($pmItem['trecho']) ?></span><?php endif; ?>
              </a>
            <?php endforeach; ?>
            <?php if (!$pmDocsMostrados): ?>
              <div class="list-group-item small text-secondary py-3">Nada encontrado. Tente outra palavra.</div>
            <?php endif; ?>
          </div></div>
        <?php endif; ?>
      <?php endif; ?>
    </main>
    <div class="pm-statusbar" id="pmStatusbar" role="status">
      <a href="index.php?page=modules" id="pmStatusbarLink">
        <span id="pmStatusbarJob" class="d-none"><i class="bx bx-loader-alt bx-spin me-1"></i><span id="pmStatusbarJobTxt"></span></span>
        <span id="pmStatusbarPending" class="<?= !empty($_SESSION['pending_base_updates']) ? '' : 'd-none' ?>"><i class="bx bx-up-arrow-circle me-1"></i><span id="pmStatusbarPendingTxt"><?= !empty($_SESSION['pending_base_updates']) ? count($_SESSION['pending_base_updates']) . ' atualização(ões) de módulo esperando confirmação nas bases — toque para ver' : '' ?></span></span>
      </a>
    </div>
    <footer class="pm-footer border-top px-3 px-lg-4 py-3 text-center small text-secondary">
      Painel Master v<?= h($painelVer) ?> · © <?= date('Y') ?> Edgar Meireles · <a href="https://github.com/ICCodeLib/-Map-OS---Painel-Extra" target="_blank" rel="noopener">GitHub</a>
    </footer>
  </div>
</div>
<script>
  // Micro barra de loading: aparece ao enviar arquivo/formulário,
  // instalar nas bases, navegar e em fetch/XHR; some ao concluir.
  (function(){
    var bar = document.getElementById('pm-loading');
    var label = document.getElementById('pm-loading-label');
    if (!bar || !label) return;
    var pendentes = 0, navegando = false;
    function mostrar(texto){
      label.textContent = texto || 'Carregando…';
      bar.classList.add('pm-loading-on');
      label.classList.add('pm-loading-on');
      document.body.classList.add('pm-busy');
    }
    function esconder(){
      if (navegando || pendentes > 0) return;
      bar.classList.remove('pm-loading-on');
      label.classList.remove('pm-loading-on');
      document.body.classList.remove('pm-busy');
    }
    // Carga inicial da página: some quando o DOM fica pronto.
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', esconder);
    } else { esconder(); }
    window.addEventListener('pageshow', function(e){
      // Voltar pelo histórico (bfcache): nada está carregando.
      if (e.persisted) { navegando = false; pendentes = 0; esconder(); }
    });
    var rotulos = {
      import_zip: 'Enviando arquivo…',
      import_bundled_zip: 'Enviando arquivo…',
      apply_base_updates: 'Instalando nas bases…',
      resume_install_job: 'Retomando…',
      dismiss_base_updates: 'Salvando…',
      clear_import_console: 'Limpando…'
    };
    document.addEventListener('submit', function(e){
      var form = e.target;
      // Confirm cancelado / validação: não mostra (checa após os
      // handlers inline rodarem).
      setTimeout(function(){
        if (e.defaultPrevented) return;
        var campo = form.querySelector('input[name="action"]');
        var acao = campo ? campo.value : '';
        navegando = true;
        mostrar(rotulos[acao] || 'Processando…');
      }, 0);
    }, true);
    document.addEventListener('click', function(e){
      if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      var a = e.target.closest ? e.target.closest('a[href]') : null;
      if (!a || a.target === '_blank' || a.hasAttribute('download')) return;
      var href = a.getAttribute('href') || '';
      if (!href || href.charAt(0) === '#' || href.indexOf('javascript:') === 0) return;
      if (a.origin && a.origin !== location.origin) return;
      navegando = true;
      mostrar('Carregando…');
    }, true);
    if (window.fetch) {
      var fetchOriginal = window.fetch;
      window.fetch = function(){
        if (String(arguments[0] || '').indexOf('install_job_status') !== -1) {
          return fetchOriginal.apply(this, arguments);
        }
        pendentes++; mostrar('Processando…');
        return fetchOriginal.apply(this, arguments).then(function(r){
          pendentes--; esconder(); return r;
        }, function(err){
          pendentes--; esconder(); throw err;
        });
      };
    }
    if (window.XMLHttpRequest) {
      var openOriginal = XMLHttpRequest.prototype.open;
      var sendOriginal = XMLHttpRequest.prototype.send;
      XMLHttpRequest.prototype.open = function(){
        this.__pmLoading = true;
        return openOriginal.apply(this, arguments);
      };
      XMLHttpRequest.prototype.send = function(){
        if (this.__pmLoading) {
          pendentes++; mostrar('Processando…');
          this.addEventListener('loadend', function(){ pendentes--; esconder(); });
        }
        return sendOriginal.apply(this, arguments);
      };
    }
  })();
</script>
<script>
  // Rodapé fixo: mostra leva em segundo plano + pendências; some vazio.
  (function(){
    var bar=document.getElementById('pmStatusbar'); if(!bar) return;
    var job=document.getElementById('pmStatusbarJob'), jobTxt=document.getElementById('pmStatusbarJobTxt');
    var pend=document.getElementById('pmStatusbarPending'), pendTxt=document.getElementById('pmStatusbarPendingTxt');
    function refresh(){
      var on=!job.classList.contains('d-none')||!pend.classList.contains('d-none');
      bar.classList.toggle('pm-on',on); document.body.classList.toggle('pm-statusbar-on',on);
    }
    refresh();
    <?php if ($isAdmin): ?>
    function consultar(){
      fetch('index.php?page=install_job_status',{credentials:'same-origin'})
        .then(function(r){return r.json();})
        .then(function(j){
          if(j&&j.ok&&j.status&&j.status!=='none'&&j.status!=='done'){
            job.classList.remove('d-none');
            jobTxt.textContent='Instalando/atualizando em segundo plano: '+j.done+' de '+j.total+' — toque para ver';
          } else { job.classList.add('d-none'); }
          if(j&&j.pending_count>0&&pend.classList.contains('d-none')){
            pend.classList.remove('d-none');
            pendTxt.textContent=j.pending_count+' atualização(ões) de módulo esperando confirmação nas bases — toque para ver';
          }
          refresh();
          setTimeout(consultar, job.classList.contains('d-none')?30000:4000);
        })
        .catch(function(){ setTimeout(consultar,30000); });
    }
    setTimeout(consultar,1500);
    <?php endif; ?>
  })();
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php
// Modal pos-importacao (instalar/atualizar nas bases): so abre
// sozinho logo apos importar/atualizar modulo (marca
// pending_base_updates_show, consumida aqui). No login e nas demais
// telas nao aparece; pendente antiga so vira botao "Confirmar nas
// bases" na tela de Modulos, para o usuario abrir quando quiser.
$pmShowBaseUpdatesModal = !empty($_SESSION['pending_base_updates_show']);
unset($_SESSION['pending_base_updates_show']);
if (!empty($_SESSION['pending_base_updates'])): ?>
<div class="modal fade" id="baseUpdatesModal" tabindex="-1" aria-hidden="true" data-pm-auto-show="<?= $pmShowBaseUpdatesModal ? '1' : '0' ?>">
  <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0">Instalar / atualizar módulos nas bases?</h5>
          <div class="small text-secondary">Atualizações pré-marcadas; instalações novas desmarcadas. Backup preventivo nas bases marcadas.</div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
      </div>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
        <input type="hidden" name="action" value="apply_base_updates" />
        <div class="modal-body">
          <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <input type="search" class="form-control form-control-sm flex-grow-1 pm-min-220" id="pmPendingSearch" placeholder="Buscar módulo ou base…" aria-label="Buscar na lista de importação" />
            <button type="button" class="btn btn-outline-secondary btn-sm" id="pmPendingUpdates">Marcar atualizações</button>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="pmPendingNone">Desmarcar tudo</button>
            <span class="small text-secondary" id="pmPendingCount" aria-live="polite"></span>
          </div>
          <div class="list-group pm-pending-list" id="pmPendingList">
            <?php
              // Atualizacoes (ja instalado) no topo, mesmo se a sessao
              // veio de importacoes misturadas; indices originais mantidos.
              $pendingSorted = $_SESSION['pending_base_updates'];
              uasort($pendingSorted, static fn($a, $b) => ((($a['kind'] ?? 'update') === 'update') ? 0 : 1) <=> ((($b['kind'] ?? 'update') === 'update') ? 0 : 1));
              $pendingSection = null;
            ?>
            <?php foreach ($pendingSorted as $i => $row): ?>
              <?php $rowKind = (($row['kind'] ?? 'update') === 'install') ? 'install' : 'update'; ?>
              <?php if ($rowKind !== $pendingSection): $pendingSection = $rowKind; ?>
                <div class="list-group-item bg-body-tertiary fw-semibold small py-2">
                  <?= $rowKind === 'update' ? '<i class="bx bx-refresh me-1"></i>Atualizar' : '<i class="bx bx-plus-circle me-1"></i>Instalar' ?>
                </div>
              <?php endif; ?>
              <label class="list-group-item d-flex gap-3 align-items-start py-2 <?= empty($row['compatible']) ? 'opacity-75' : '' ?>" data-pm-pending data-kind="<?= $rowKind ?>" data-pm-ack="<?= !empty($row['security']['requiresAck']) ? '1' : '0' ?>" data-busca="<?= h(strtolower(moduleDisplayName($row) . ' ' . (string)($row['slug'] ?? '') . ' ' . (string)$row['inst_name'])) ?>">
                <input class="form-check-input mt-1" type="checkbox" name="pending_keys[]" value="<?= (int)$i ?>" <?= empty($row['compatible']) ? 'disabled' : ($rowKind === 'update' ? 'checked' : '') ?> />
                <span class="flex-grow-1">
                  <span class="fw-semibold"><?= h(moduleDisplayName($row)) ?></span>
                  <?php if ($rowKind === 'install'): ?>
                    <span class="badge text-bg-primary">Instalar (novo)</span>
                    <span class="text-secondary small">v<?= h($row['version']) ?></span><br />
                  <?php else: ?>
                    <span class="badge text-bg-warning">Atualizar (já instalado)</span>
                    <span class="text-secondary small">v<?= h($row['installed_version']) ?> → v<?= h($row['version']) ?></span><br />
                  <?php endif; ?>
                  <span class="small">Base: <strong><?= h($row['inst_name']) ?></strong></span><br />
                  <?php if (!empty($row['compatible']) && empty($row['compat_detail'])): ?>
                    <span class="badge text-bg-success">Compatível</span>
                  <?php elseif (!empty($row['compatible'])): ?>
                    <span class="badge text-bg-warning">Compatível com avisos</span>
                    <span class="small text-secondary"><?= h($row['compat_detail']) ?></span>
                  <?php else: ?>
                    <span class="badge text-bg-danger">Incompatível</span>
                    <span class="small text-danger"><?= h($row['compat_detail']) ?></span>
                  <?php endif; ?>
                  <?php
                    // Segurança: instalação mostra o resumo completo
                    // (inclusive limpo); atualização só informa se abrir
                    // brecha nova — mudança só visual não mostra nada.
                    $rowSec = is_array($row['security'] ?? null) ? $row['security'] : null;
                    // 1.0.1: bloco vermelho por módulo só no modo
                    // 'sempre'; 'leva' resume embaixo e 'nunca' (padrão)
                    // não mostra aviso travando.
                    if ($rowSec !== null && (moduleSecurityAckMode($db) === 'sempre' || empty($rowSec['requiresAck']))) {
                        if ($rowKind === 'install') {
                            echo renderModuleSecurityHtml($rowSec, false);
                        } elseif (!empty($rowSec['newRisks'])) {
                            echo renderModuleSecurityHtml($rowSec, true);
                        } elseif (!empty($rowSec['baselineMissing'])) {
                            echo renderModuleSecurityHtml($rowSec, false);
                        }
                    }
                  ?>
                </span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>
        <?php
          $secModeModal = moduleSecurityAckMode($db);
          $secBatchItems = [];
          foreach (($_SESSION['pending_base_updates'] ?? []) as $bi => $brow) {
              if (!empty($brow['security']['requiresAck'])) {
                  $secBatchItems[$bi] = ['name' => moduleDisplayName($brow), 'version' => (string)$brow['version'],
                      'risk' => (string)($brow['security']['risk'] ?? 'alto'),
                      'summary' => (string)($brow['security']['summary'] ?? ''), 'inst_name' => (string)($brow['inst_name'] ?? '')];
              }
          }
        ?>
        <?php if ($secBatchItems && $secModeModal === 'leva'): ?>
        <div class="px-3 pb-2 d-none" id="pmSecurityAckWrap">
          <?= renderModuleSecurityBatchHtml(array_values($secBatchItems), $secModeModal) ?>
          <label class="form-check small border border-danger rounded p-2 ps-4 bg-body-tertiary mt-2">
            <input class="form-check-input" type="checkbox" name="security_ack" value="1" id="pmSecurityAck" />
            <span class="form-check-label"><strong>Estou ciente dos riscos</strong> e quero aplicar todos os itens desta leva mesmo assim.</span>
          </label>
        </div>
        <?php elseif ($secBatchItems && $secModeModal === 'sempre'): ?>
        <div class="px-3 pb-2 d-none" id="pmSecurityAckWrap">
          <?php foreach ($secBatchItems as $bi => $bitem): ?>
          <label class="form-check small border border-danger rounded p-2 ps-4 bg-body-tertiary mt-2 pm-sec-ack-row" data-pending="<?= (int)$bi ?>">
            <input class="form-check-input pm-sec-ack-item" type="checkbox" name="security_ack_items[]" value="<?= (int)$bi ?>" data-pending="<?= (int)$bi ?>" />
            <span class="form-check-label"><strong>Estou ciente dos riscos</strong> de <?= h($bitem['name']) ?> v<?= h($bitem['version']) ?> em <?= h($bitem['inst_name']) ?> e quero aplicar mesmo assim.</span>
          </label>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div class="modal-footer flex-wrap">
          <span class="small text-secondary me-auto" id="pmPendingFooterCount"></span>
          <button type="submit" class="btn btn-outline-secondary" form="dismissBaseUpdatesForm">Só no catálogo</button>
          <button type="submit" class="btn btn-primary" id="pmPendingApply"><i class="bx bx-download me-1"></i>Aplicar nas bases marcadas</button>
        </div>
      </form>
      <form method="post" id="dismissBaseUpdatesForm" class="d-none">
        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>" />
        <input type="hidden" name="action" value="dismiss_base_updates" />
      </form>
    </div>
  </div>
</div>
<script>
  document.addEventListener('DOMContentLoaded', function(){
    var el = document.getElementById('baseUpdatesModal');
    if (el && window.bootstrap && el.getAttribute('data-pm-auto-show') === '1') new bootstrap.Modal(el).show();
    var list = document.getElementById('pmPendingList');
    if (!list) return;
    var search = document.getElementById('pmPendingSearch');
    var count = document.getElementById('pmPendingCount');
    var footerCount = document.getElementById('pmPendingFooterCount');
    var apply = document.getElementById('pmPendingApply');
    function norm(s){return String(s||'').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'');}
    var ackWrap = document.getElementById('pmSecurityAckWrap');
    var ack = document.getElementById('pmSecurityAck');
    function atualizar(){
      var q = norm(search ? search.value : '').trim();
      var marcados = 0, total = 0, precisaCiencia = false, cienciaOk = true;
      var ackItems = document.querySelectorAll('.pm-sec-ack-item');
      list.querySelectorAll('[data-pm-pending]').forEach(function(row){
        var cb = row.querySelector('input[type="checkbox"]');
        row.classList.toggle('d-none', !!q && norm(row.getAttribute('data-busca')).indexOf(q) === -1);
        if (cb && !cb.disabled) {
          total++;
          if (cb.checked) {
            marcados++;
            if (row.getAttribute('data-pm-ack') === '1') {
              precisaCiencia = true;
              // Modo 'sempre': cada módulo marcado precisa da sua ciência.
              ackItems.forEach(function(ai){
                if (ai.getAttribute('data-pending') === cb.value && !ai.checked) cienciaOk = false;
              });
            }
          }
        }
      });
      document.querySelectorAll('.pm-sec-ack-row').forEach(function(r){
        var cb = list.querySelector('input[name="pending_keys[]"][value="' + r.getAttribute('data-pending') + '"]');
        r.classList.toggle('d-none', !(cb && cb.checked && !cb.disabled));
      });
      var texto = marcados + ' de ' + total + ' marcado(s)';
      if (count) count.textContent = texto;
      if (footerCount) footerCount.textContent = texto;
      if (ackWrap) ackWrap.classList.toggle('d-none', !precisaCiencia);
      if (apply) apply.disabled = marcados === 0 || (precisaCiencia && ack && !ack.checked) || (precisaCiencia && !cienciaOk);
    }
    if (ack) ack.addEventListener('change', atualizar);
    document.querySelectorAll('.pm-sec-ack-item').forEach(function(ai){ ai.addEventListener('change', atualizar); });
    if (search) search.addEventListener('input', atualizar);
    list.addEventListener('change', atualizar);
    var btnUpdates = document.getElementById('pmPendingUpdates');
    if (btnUpdates) btnUpdates.addEventListener('click', function(){
      list.querySelectorAll('[data-pm-pending]').forEach(function(row){
        var cb = row.querySelector('input[type="checkbox"]');
        if (cb && !cb.disabled) cb.checked = row.getAttribute('data-kind') === 'update';
      });
      atualizar();
    });
    var btnNone = document.getElementById('pmPendingNone');
    if (btnNone) btnNone.addEventListener('click', function(){
      list.querySelectorAll('input[type="checkbox"]').forEach(function(cb){ cb.checked = false; });
      atualizar();
    });
    atualizar();
  });
</script>
<?php endif; ?>
<?php /* Tutorial interativo (motor do Core, lib/tutorial.php): tour
         "Importar e aplicar módulo" nesta tela; andamento no navegador. */ ?>
<style><?= painelTutorialCssSource() ?></style>
<script><?= painelTutorialJsSource() ?></script>
</body>
</html>
