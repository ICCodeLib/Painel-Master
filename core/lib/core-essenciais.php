<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: core-essenciais
 * Essenciais do Core aprovados pelo Edgar (2026-12-12): backup do
 * Painel criar/conferir/restaurar/excluir/retenção/importar,
 * recuperar senha, 2FA (TOTP + códigos de recuperação), sessões
 * ativas revogáveis, alertas acionáveis do dashboard e
 * Documentação com busca/conteúdo (docs/*.md + README dos módulos).
 *
 * Segurança: token de recuperação e código de recuperação só como
 * hash; segredo TOTP cifrado com a app_key; sessão guardada como
 * hash do ID; backup NÃO leva sessões/tokens/códigos de recuperação
 * (estado de segurança nasce limpo na restauração) nem o registro
 * de backups (ext_backups fica, p/ o pré-restauração continuar
 * listado e desfazer ser possível).
 * Carregado pelo lib.php via require_once.
 * Licença: MIT
 */

// ---------------------------------------------------------------------------
// Schema e helpers de banco
// ---------------------------------------------------------------------------

function painelCoreEssenciaisSchema(LocalDbAdapter $db): void
{
    $sqlite = [
        "ALTER TABLE ext_users ADD COLUMN totp_secret_enc TEXT NULL",
        "ALTER TABLE ext_users ADD COLUMN totp_enabled_at INTEGER NULL",
        "ALTER TABLE ext_users ADD COLUMN totp_last_step INTEGER NOT NULL DEFAULT 0",
        "CREATE TABLE IF NOT EXISTS ext_user_sessions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            session_hash TEXT NOT NULL UNIQUE,
            ip TEXT NOT NULL DEFAULT '',
            user_agent TEXT NOT NULL DEFAULT '',
            created_at INTEGER NOT NULL,
            last_seen_at INTEGER NOT NULL,
            revoked_at INTEGER NULL
        )",
        "CREATE INDEX IF NOT EXISTS idx_user_sessions_user ON ext_user_sessions(user_id, revoked_at)",
        "CREATE TABLE IF NOT EXISTS ext_password_resets (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            token_hash TEXT NOT NULL UNIQUE,
            expires_at INTEGER NOT NULL,
            used_at INTEGER NULL,
            created_ip TEXT NOT NULL DEFAULT '',
            created_at INTEGER NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS ext_totp_recovery (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            code_hash TEXT NOT NULL,
            used_at INTEGER NULL,
            created_at INTEGER NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS ext_auth_attempts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email TEXT NOT NULL DEFAULT '',
            ip TEXT NOT NULL DEFAULT '',
            success INTEGER NOT NULL DEFAULT 0,
            created_at INTEGER NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS idx_auth_attempts ON ext_auth_attempts(email, ip, created_at)",
    ];
    $mysql = [
        "ALTER TABLE ext_users ADD COLUMN totp_secret_enc TEXT NULL",
        "ALTER TABLE ext_users ADD COLUMN totp_enabled_at BIGINT NULL",
        "ALTER TABLE ext_users ADD COLUMN totp_last_step BIGINT NOT NULL DEFAULT 0",
        // Gatilho/escopo do backup viram texto livre (manual, pre_restore,
        // importado...); ENUM antigo recusaria os novos no MySQL.
        "ALTER TABLE ext_backups MODIFY trigger_type VARCHAR(30) NOT NULL DEFAULT 'manual'",
        "ALTER TABLE ext_backups MODIFY scope VARCHAR(30) NOT NULL DEFAULT 'full'",
        "CREATE TABLE IF NOT EXISTS ext_user_sessions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id INT UNSIGNED NOT NULL,
            session_hash CHAR(64) NOT NULL UNIQUE,
            ip VARCHAR(45) NOT NULL DEFAULT '',
            user_agent VARCHAR(255) NOT NULL DEFAULT '',
            created_at BIGINT NOT NULL,
            last_seen_at BIGINT NOT NULL,
            revoked_at BIGINT NULL,
            PRIMARY KEY (id), KEY idx_user_sessions_user (user_id, revoked_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS ext_password_resets (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id INT UNSIGNED NOT NULL,
            token_hash CHAR(64) NOT NULL UNIQUE,
            expires_at BIGINT NOT NULL,
            used_at BIGINT NULL,
            created_ip VARCHAR(45) NOT NULL DEFAULT '',
            created_at BIGINT NOT NULL,
            PRIMARY KEY (id), KEY idx_password_resets_user (user_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS ext_totp_recovery (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id INT UNSIGNED NOT NULL,
            code_hash CHAR(64) NOT NULL,
            used_at BIGINT NULL,
            created_at BIGINT NOT NULL,
            PRIMARY KEY (id), KEY idx_totp_recovery_user (user_id, used_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS ext_auth_attempts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            email VARCHAR(180) NOT NULL DEFAULT '',
            ip VARCHAR(45) NOT NULL DEFAULT '',
            success TINYINT(1) NOT NULL DEFAULT 0,
            created_at BIGINT NOT NULL,
            PRIMARY KEY (id), KEY idx_auth_attempts (email, ip, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];
    foreach (($db->driver === 'sqlite' ? $sqlite : $mysql) as $sql) {
        try { $db->query($sql); } catch (Throwable $e) { /* já existe */ }
    }
}

function coreDbAll(LocalDbAdapter $db, string $sql, string $types = '', array $params = []): array
{
    $st = $db->prepare($sql);
    if ($types !== '') $st->bind_param($types, ...$params);
    $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    return $rows;
}

function coreDbOne(LocalDbAdapter $db, string $sql, string $types = '', array $params = []): ?array
{
    $rows = coreDbAll($db, $sql, $types, $params);
    return $rows[0] ?? null;
}

function coreDbExec(LocalDbAdapter $db, string $sql, string $types = '', array $params = []): void
{
    $st = $db->prepare($sql);
    if ($types !== '') $st->bind_param($types, ...$params);
    $st->execute();
    $st->close();
}

/** IP da requisição (sem confiar em X-Forwarded-For forjável). */
function authIp(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function authUserAgent(): string
{
    return substr(trim((string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 255);
}

/** Rótulo curto do aparelho a partir do user-agent (p/ lista de sessões). */
function authAparelhoRotulo(string $ua): string
{
    $ua = strtolower($ua);
    $so = str_contains($ua, 'android') ? 'Android'
        : (str_contains($ua, 'iphone') || str_contains($ua, 'ipad') ? 'iPhone/iPad'
        : (str_contains($ua, 'windows') ? 'Windows'
        : (str_contains($ua, 'macintosh') || str_contains($ua, 'mac os') ? 'Mac'
        : (str_contains($ua, 'linux') ? 'Linux' : 'Aparelho'))));
    $nav = str_contains($ua, 'edg/') ? 'Edge'
        : (str_contains($ua, 'chrome') ? 'Chrome'
        : (str_contains($ua, 'firefox') ? 'Firefox'
        : (str_contains($ua, 'safari') ? 'Safari' : 'navegador')));
    return $so . ' · ' . $nav;
}

// ---------------------------------------------------------------------------
// Sessões ativas
// ---------------------------------------------------------------------------

function painelSessaoHash(string $sessionId): string
{
    return hash('sha256', 'pm-sessao|' . $sessionId);
}

/** Registra (ou reativa) a sessão atual do usuário. */
function painelSessaoRegistrar(LocalDbAdapter $db, int $userId, string $sessionId, string $ip = '', string $ua = ''): void
{
    if ($userId <= 0 || $sessionId === '') return;
    painelCoreEssenciaisSchema($db);
    $hash = painelSessaoHash($sessionId);
    $now = time();
    $row = coreDbOne($db, 'SELECT id FROM ext_user_sessions WHERE session_hash = ? LIMIT 1', 's', [$hash]);
    if ($row) {
        coreDbExec($db, 'UPDATE ext_user_sessions SET user_id = ?, ip = ?, user_agent = ?, last_seen_at = ?, revoked_at = NULL WHERE id = ?',
            'issii', [$userId, $ip, $ua, $now, (int)$row['id']]);
    } else {
        coreDbExec($db, 'INSERT INTO ext_user_sessions (user_id, session_hash, ip, user_agent, created_at, last_seen_at) VALUES (?, ?, ?, ?, ?, ?)',
            'isssii', [$userId, $hash, $ip, $ua, $now, $now]);
    }
}

/**
 * A sessão continua válida? Sessão antiga (anterior ao recurso, sem
 * linha) é registrada e segue válida; revogada derruba na hora.
 * Atualiza last_seen no máximo 1x/min.
 */
function painelSessaoValida(LocalDbAdapter $db, int $userId, string $sessionId, string $ip = '', string $ua = ''): bool
{
    if ($userId <= 0 || $sessionId === '') return false;
    try {
        painelCoreEssenciaisSchema($db);
        $hash = painelSessaoHash($sessionId);
        $row = coreDbOne($db, 'SELECT id, user_id, last_seen_at, revoked_at FROM ext_user_sessions WHERE session_hash = ? LIMIT 1', 's', [$hash]);
        if (!$row) {
            painelSessaoRegistrar($db, $userId, $sessionId, $ip, $ua);
            return true;
        }
        if (!empty($row['revoked_at']) || (int)$row['user_id'] !== $userId) return false;
        if (time() - (int)$row['last_seen_at'] >= 60) {
            coreDbExec($db, 'UPDATE ext_user_sessions SET last_seen_at = ?, ip = ? WHERE id = ?', 'isi', [time(), $ip, (int)$row['id']]);
        }
        return true;
    } catch (Throwable $e) {
        return true; // banco indisponível aqui não derruba quem já estava logado
    }
}

/** Sessões ativas do usuário (mais recentes primeiro), marcando a atual. */
function painelSessoesDoUsuario(LocalDbAdapter $db, int $userId, string $sessionIdAtual = ''): array
{
    painelCoreEssenciaisSchema($db);
    $hashAtual = $sessionIdAtual !== '' ? painelSessaoHash($sessionIdAtual) : '';
    $rows = coreDbAll($db,
        'SELECT id, session_hash, ip, user_agent, created_at, last_seen_at FROM ext_user_sessions
         WHERE user_id = ? AND revoked_at IS NULL ORDER BY last_seen_at DESC', 'i', [$userId]);
    foreach ($rows as &$r) {
        $r['atual'] = $hashAtual !== '' && hash_equals((string)$r['session_hash'], $hashAtual);
        $r['aparelho'] = authAparelhoRotulo((string)$r['user_agent']);
        unset($r['session_hash']);
    }
    unset($r);
    return $rows;
}

function painelSessaoRevogar(LocalDbAdapter $db, int $sessaoId, int $userId): bool
{
    painelCoreEssenciaisSchema($db);
    $row = coreDbOne($db, 'SELECT id FROM ext_user_sessions WHERE id = ? AND user_id = ? AND revoked_at IS NULL LIMIT 1', 'ii', [$sessaoId, $userId]);
    if (!$row) return false;
    coreDbExec($db, 'UPDATE ext_user_sessions SET revoked_at = ? WHERE id = ?', 'ii', [time(), $sessaoId]);
    return true;
}

/** Revoga todas menos a atual; retorna quantas caíram. */
function painelSessoesRevogarOutras(LocalDbAdapter $db, int $userId, string $sessionIdAtual): int
{
    painelCoreEssenciaisSchema($db);
    $antes = coreDbOne($db, 'SELECT COUNT(*) AS c FROM ext_user_sessions WHERE user_id = ? AND revoked_at IS NULL AND session_hash <> ?',
        'is', [$userId, painelSessaoHash($sessionIdAtual)]);
    coreDbExec($db, 'UPDATE ext_user_sessions SET revoked_at = ? WHERE user_id = ? AND revoked_at IS NULL AND session_hash <> ?',
        'iis', [time(), $userId, painelSessaoHash($sessionIdAtual)]);
    return (int)($antes['c'] ?? 0);
}

function painelSessoesRevogarTodas(LocalDbAdapter $db, int $userId): int
{
    painelCoreEssenciaisSchema($db);
    $antes = coreDbOne($db, 'SELECT COUNT(*) AS c FROM ext_user_sessions WHERE user_id = ? AND revoked_at IS NULL', 'i', [$userId]);
    coreDbExec($db, 'UPDATE ext_user_sessions SET revoked_at = ? WHERE user_id = ? AND revoked_at IS NULL', 'ii', [time(), $userId]);
    return (int)($antes['c'] ?? 0);
}

// ---------------------------------------------------------------------------
// Tentativas de login (trava temporária)
// ---------------------------------------------------------------------------

/** 5 falhas em 15 min p/ e-mail+IP, ou 20 falhas do IP, trava o login. */
function authTentativasBloqueado(LocalDbAdapter $db, string $email, string $ip): bool
{
    try {
        painelCoreEssenciaisSchema($db);
        $desde = time() - 900;
        $r1 = coreDbOne($db, 'SELECT COUNT(*) AS c FROM ext_auth_attempts WHERE email = ? AND ip = ? AND success = 0 AND created_at >= ?',
            'ssi', [strtolower(trim($email)), $ip, $desde]);
        if ((int)($r1['c'] ?? 0) >= 5) return true;
        $r2 = coreDbOne($db, 'SELECT COUNT(*) AS c FROM ext_auth_attempts WHERE ip = ? AND success = 0 AND created_at >= ?',
            'si', [$ip, $desde]);
        return (int)($r2['c'] ?? 0) >= 20;
    } catch (Throwable $e) {
        return false;
    }
}

function authTentativaRegistrar(LocalDbAdapter $db, string $email, string $ip, bool $success): void
{
    try {
        painelCoreEssenciaisSchema($db);
        coreDbExec($db, 'INSERT INTO ext_auth_attempts (email, ip, success, created_at) VALUES (?, ?, ?, ?)',
            'ssii', [strtolower(trim($email)), $ip, $success ? 1 : 0, time()]);
        if ($success) {
            coreDbExec($db, 'DELETE FROM ext_auth_attempts WHERE email = ? AND ip = ? AND success = 0',
                'ss', [strtolower(trim($email)), $ip]);
        }
        coreDbExec($db, 'DELETE FROM ext_auth_attempts WHERE created_at < ?', 'i', [time() - 86400]);
    } catch (Throwable $e) { /* trava nunca derruba o login */ }
}

// ---------------------------------------------------------------------------
// Recuperar senha
// ---------------------------------------------------------------------------

/** Cria token de recuperação (1h, uso único); devolve o token em claro 1x. */
function senhaResetCriar(LocalDbAdapter $db, int $userId, string $ip = ''): string
{
    painelCoreEssenciaisSchema($db);
    coreDbExec($db, 'UPDATE ext_password_resets SET used_at = ? WHERE user_id = ? AND used_at IS NULL', 'ii', [time(), $userId]);
    $token = bin2hex(random_bytes(32));
    coreDbExec($db, 'INSERT INTO ext_password_resets (user_id, token_hash, expires_at, created_ip, created_at) VALUES (?, ?, ?, ?, ?)',
        'isisi', [$userId, hash('sha256', $token), time() + 3600, $ip, time()]);
    return $token;
}

/** Linha do reset + usuário, se token válido e não expirado/usado. */
function senhaResetValidar(LocalDbAdapter $db, string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
    painelCoreEssenciaisSchema($db);
    $row = coreDbOne($db,
        'SELECT r.id AS reset_id, r.expires_at, r.used_at, u.id AS user_id, u.name, u.email, u.role, u.active
         FROM ext_password_resets r JOIN ext_users u ON u.id = r.user_id
         WHERE r.token_hash = ? LIMIT 1', 's', [hash('sha256', $token)]);
    if (!$row || !empty($row['used_at']) || (int)$row['expires_at'] < time() || (int)$row['active'] !== 1) return null;
    return $row;
}

/** Troca a senha pelo token, consome o token e derruba as sessões. */
function senhaResetUsar(LocalDbAdapter $db, string $token, string $novaSenha): array
{
    $row = senhaResetValidar($db, $token);
    if (!$row) return ['ok' => false, 'erro' => 'Link inválido ou expirado. Peça um novo em "Esqueci minha senha".'];
    if (strlen($novaSenha) < 6) return ['ok' => false, 'erro' => 'A nova senha deve ter no mínimo 6 caracteres.'];
    $userId = (int)$row['user_id'];
    coreDbExec($db, 'UPDATE ext_users SET password_hash = ? WHERE id = ?', 'si',
        [password_hash($novaSenha, PASSWORD_DEFAULT), $userId]);
    coreDbExec($db, 'UPDATE ext_password_resets SET used_at = ? WHERE id = ?', 'ii', [time(), (int)$row['reset_id']]);
    painelSessoesRevogarTodas($db, $userId);
    recordAudit($db, 'SUCCESS', 'seguranca', 'auth.password_reset',
        'Senha redefinida pelo link de recuperação (' . $row['email'] . '); sessões encerradas.',
        ['name' => (string)$row['name'], 'email' => (string)$row['email'], 'role' => (string)$row['role']]);
    return ['ok' => true, 'erro' => '', 'email' => (string)$row['email']];
}

/**
 * Pedido "esqueci minha senha": resposta sempre genérica (não revela
 * se o e-mail existe). Se existir e não estourar o limite (3/h por
 * conta, 10/h por IP), cria token e tenta enviar por e-mail (mail()
 * da hospedagem; remetente em Administração → E-mail de recuperação).
 * Sem e-mail funcionando, o Super Admin gera o link em Usuários.
 * Retorna true se o e-mail foi aceito p/ envio (uso interno/teste).
 */
function senhaResetSolicitar(LocalDbAdapter $db, array $cfg, string $email, string $ip, string $baseUrl): bool
{
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return false;
    painelCoreEssenciaisSchema($db);
    $user = coreDbOne($db, 'SELECT id, name, email, role, active FROM ext_users WHERE LOWER(email) = ? LIMIT 1', 's', [$email]);
    if (!$user || (int)$user['active'] !== 1) return false;
    $desde = time() - 3600;
    $porConta = coreDbOne($db, 'SELECT COUNT(*) AS c FROM ext_password_resets WHERE user_id = ? AND created_at >= ?', 'ii', [(int)$user['id'], $desde]);
    $porIp = coreDbOne($db, 'SELECT COUNT(*) AS c FROM ext_password_resets WHERE created_ip = ? AND created_at >= ?', 'si', [$ip, $desde]);
    if ((int)($porConta['c'] ?? 0) >= 3 || (int)($porIp['c'] ?? 0) >= 10) return false;

    $token = senhaResetCriar($db, (int)$user['id'], $ip);
    $link = rtrim($baseUrl, '/') . '/index.php?redefinir=' . $token;
    $de = trim(getSetting($db, 'mail_from', ''));
    if (!filter_var($de, FILTER_VALIDATE_EMAIL)) {
        $host = preg_replace('/[^a-z0-9.\-]/i', '', (string)(parse_url($baseUrl, PHP_URL_HOST) ?: 'localhost'));
        $de = 'nao-responda@' . ($host !== '' ? $host : 'localhost');
    }
    $assunto = '=?UTF-8?B?' . base64_encode('Painel Master — redefinir senha') . '?=';
    $corpo = "Olá, " . $user['name'] . ".\n\n"
        . "Recebemos um pedido para redefinir a senha do Painel Master.\n"
        . "Abra o link abaixo em até 1 hora e escolha a nova senha:\n\n" . $link . "\n\n"
        . "Se não foi você, ignore este e-mail; sua senha continua a mesma.\n";
    $headers = 'From: Painel Master <' . $de . ">\r\nContent-Type: text/plain; charset=UTF-8\r\n";
    $enviado = function_exists('mail') && @mail((string)$user['email'], $assunto, $corpo, $headers);
    recordAudit($db, $enviado ? 'INFO' : 'WARN', 'seguranca', 'auth.password_reset_request',
        'Link de recuperação pedido para ' . $user['email'] . ($enviado ? ' e enviado por e-mail.' : '; e-mail não saiu (confira o remetente em Administração ou gere o link em Usuários).'),
        ['name' => (string)$user['name'], 'email' => (string)$user['email'], 'role' => (string)$user['role']]);
    return $enviado;
}

// ---------------------------------------------------------------------------
// 2FA (TOTP RFC 6238 + códigos de recuperação)
// ---------------------------------------------------------------------------

function totpBase32Encode(string $bin): string
{
    $alfabeto = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = 0; $valor = 0; $saida = '';
    foreach (str_split($bin) as $c) {
        $valor = ($valor << 8) | ord($c);
        $bits += 8;
        while ($bits >= 5) {
            $saida .= $alfabeto[($valor >> ($bits - 5)) & 31];
            $bits -= 5;
        }
    }
    if ($bits > 0) $saida .= $alfabeto[($valor << (5 - $bits)) & 31];
    return $saida;
}

function totpBase32Decode(string $b32): string
{
    $alfabeto = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $b32 = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $b32) ?? '');
    $bits = 0; $valor = 0; $saida = '';
    foreach (str_split($b32) as $c) {
        $pos = strpos($alfabeto, $c);
        if ($pos === false) continue;
        $valor = ($valor << 5) | $pos;
        $bits += 5;
        if ($bits >= 8) {
            $saida .= chr(($valor >> ($bits - 8)) & 255);
            $bits -= 8;
        }
    }
    return $saida;
}

function totpSegredoNovo(): string
{
    return totpBase32Encode(random_bytes(20));
}

/** Código de 6 dígitos p/ um instante (passo de 30s). */
function totpCodigo(string $segredoB32, ?int $instante = null): string
{
    $passo = intdiv($instante ?? time(), 30);
    $hash = hash_hmac('sha1', pack('J', $passo), totpBase32Decode($segredoB32), true);
    $off = ord($hash[19]) & 0x0f;
    $num = ((ord($hash[$off]) & 0x7f) << 24) | (ord($hash[$off + 1]) << 16)
        | (ord($hash[$off + 2]) << 8) | ord($hash[$off + 3]);
    return str_pad((string)($num % 1000000), 6, '0', STR_PAD_LEFT);
}

/**
 * Confere o código (janela ±1 passo). Retorna o passo aceito (>0) ou
 * 0. Passo já usado ou anterior ao último é recusado (sem reuso).
 */
function totpConferir(string $segredoB32, string $codigo, int $ultimoPasso = 0, ?int $instante = null): int
{
    $codigo = preg_replace('/\D/', '', $codigo) ?? '';
    if (strlen($codigo) !== 6 || $segredoB32 === '') return 0;
    $agora = $instante ?? time();
    foreach ([-30, 0, 30] as $delta) {
        $passo = intdiv($agora + $delta, 30);
        if ($passo <= $ultimoPasso) continue;
        if (hash_equals(totpCodigo($segredoB32, $agora + $delta), $codigo)) return $passo;
    }
    return 0;
}

function totpUsuario(LocalDbAdapter $db, int $userId): ?array
{
    painelCoreEssenciaisSchema($db);
    return coreDbOne($db, 'SELECT id, name, email, role, totp_secret_enc, totp_enabled_at, totp_last_step FROM ext_users WHERE id = ? LIMIT 1', 'i', [$userId]);
}

function totpAtivo(LocalDbAdapter $db, int $userId): bool
{
    $u = totpUsuario($db, $userId);
    return $u !== null && !empty($u['totp_enabled_at']) && (string)($u['totp_secret_enc'] ?? '') !== '';
}

/** Gera 8 códigos de recuperação novos (invalida os antigos); claro 1x. */
function totpRecuperacaoGerar(LocalDbAdapter $db, int $userId): array
{
    painelCoreEssenciaisSchema($db);
    coreDbExec($db, 'DELETE FROM ext_totp_recovery WHERE user_id = ?', 'i', [$userId]);
    $codigos = [];
    for ($i = 0; $i < 8; $i++) {
        $cru = strtoupper(bin2hex(random_bytes(4))); // 8 hex
        $codigo = substr($cru, 0, 4) . '-' . substr($cru, 4, 4);
        $codigos[] = $codigo;
        coreDbExec($db, 'INSERT INTO ext_totp_recovery (user_id, code_hash, created_at) VALUES (?, ?, ?)',
            'isi', [$userId, hash('sha256', strtoupper(str_replace('-', '', $codigo))), time()]);
    }
    return $codigos;
}

/** Ativa o 2FA com o segredo confirmado; devolve códigos de recuperação. */
function totpAtivar(LocalDbAdapter $db, array $cfg, int $userId, string $segredoB32): array
{
    painelCoreEssenciaisSchema($db);
    coreDbExec($db, 'UPDATE ext_users SET totp_secret_enc = ?, totp_enabled_at = ?, totp_last_step = 0 WHERE id = ?',
        'sii', [encryptTokenCfg($segredoB32, $cfg, 'totp'), time(), $userId]);
    return totpRecuperacaoGerar($db, $userId);
}

function totpDesativar(LocalDbAdapter $db, int $userId): void
{
    painelCoreEssenciaisSchema($db);
    coreDbExec($db, 'UPDATE ext_users SET totp_secret_enc = NULL, totp_enabled_at = NULL, totp_last_step = 0 WHERE id = ?', 'i', [$userId]);
    coreDbExec($db, 'DELETE FROM ext_totp_recovery WHERE user_id = ?', 'i', [$userId]);
}

/**
 * Confere código do login 2FA: TOTP ou código de recuperação (uso
 * único). Marca passo/código como usados.
 */
function totpLoginConferir(LocalDbAdapter $db, array $cfg, int $userId, string $codigo): bool
{
    $u = totpUsuario($db, $userId);
    if (!$u || empty($u['totp_enabled_at'])) return false;
    $segredo = decryptTokenCfg((string)($u['totp_secret_enc'] ?? ''), $cfg, 'totp');
    if ($segredo !== '') {
        $passo = totpConferir($segredo, $codigo, (int)($u['totp_last_step'] ?? 0));
        if ($passo > 0) {
            coreDbExec($db, 'UPDATE ext_users SET totp_last_step = ? WHERE id = ?', 'ii', [$passo, $userId]);
            return true;
        }
    }
    $normalizado = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $codigo) ?? '');
    if (strlen($normalizado) === 8) {
        $row = coreDbOne($db, 'SELECT id FROM ext_totp_recovery WHERE user_id = ? AND code_hash = ? AND used_at IS NULL LIMIT 1',
            'is', [$userId, hash('sha256', $normalizado)]);
        if ($row) {
            coreDbExec($db, 'UPDATE ext_totp_recovery SET used_at = ? WHERE id = ?', 'ii', [time(), (int)$row['id']]);
            return true;
        }
    }
    return false;
}

/** Quantos códigos de recuperação ainda valem. */
function totpRecuperacaoRestantes(LocalDbAdapter $db, int $userId): int
{
    painelCoreEssenciaisSchema($db);
    $r = coreDbOne($db, 'SELECT COUNT(*) AS c FROM ext_totp_recovery WHERE user_id = ? AND used_at IS NULL', 'i', [$userId]);
    return (int)($r['c'] ?? 0);
}

// ---------------------------------------------------------------------------
// Backup do Painel (criar / conferir / restaurar / excluir / retenção)
// ---------------------------------------------------------------------------

/** Tabelas que nunca entram no backup (estado de segurança efêmero). */
function painelBackupTabelasExcluidas(): array
{
    return ['ext_backups', 'ext_user_sessions', 'ext_password_resets',
        'ext_totp_recovery', 'ext_auth_attempts', 'ext_module_nonces'];
}

function painelBackupDir(?string $dir = null): string
{
    return $dir !== null && $dir !== '' ? rtrim($dir, '/') : dirname(__DIR__) . '/storage/backups';
}

/** Tabelas ext_* existentes no banco do Painel. */
function painelBackupTabelas(LocalDbAdapter $db): array
{
    $nomes = [];
    if ($db->driver === 'sqlite') {
        $rows = $db->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE 'ext\\_%' ESCAPE '\\' ORDER BY name")
            ->fetch_all(MYSQLI_ASSOC);
        foreach ($rows as $r) $nomes[] = (string)$r['name'];
    } else {
        $rows = $db->query("SHOW TABLES LIKE 'ext\\_%'")->fetch_all(MYSQLI_ASSOC);
        foreach ($rows as $r) $nomes[] = (string)array_values($r)[0];
    }
    return array_values(array_filter($nomes, static fn(string $n): bool =>
        preg_match('/^ext_[a-z0-9_]+$/', $n) === 1));
}

/** Colunas atuais de uma tabela ext_*. */
function painelBackupColunas(LocalDbAdapter $db, string $tabela): array
{
    if (!preg_match('/^ext_[a-z0-9_]+$/', $tabela)) return [];
    $cols = [];
    if ($db->driver === 'sqlite') {
        foreach ($db->query('PRAGMA table_info(' . $tabela . ')')->fetch_all(MYSQLI_ASSOC) as $r) {
            $cols[] = (string)$r['name'];
        }
    } else {
        foreach ($db->query('SHOW COLUMNS FROM `' . $tabela . '`')->fetch_all(MYSQLI_ASSOC) as $r) {
            $cols[] = (string)$r['Field'];
        }
    }
    return $cols;
}

/**
 * Cria backup completo do Painel: ZIP com snapshot-data.json (todas
 * as tabelas ext_* menos as excluídas), CHECKSUM.sha256 e
 * manifest.json. Registra em ext_backups e audita.
 */
function painelBackupCriar(LocalDbAdapter $db, array $cfg, string $label, array $actor, string $trigger = 'manual', ?string $dir = null): array
{
    painelCoreEssenciaisSchema($db);
    $backupDir = painelBackupDir($dir);
    if (!is_dir($backupDir) && !@mkdir($backupDir, 0750, true)) {
        throw new RuntimeException('Sem permissão para criar storage/backups/.');
    }
    $excluidas = painelBackupTabelasExcluidas();
    $tabelas = [];
    $contagens = [];
    foreach (painelBackupTabelas($db) as $tabela) {
        if (in_array($tabela, $excluidas, true)) continue;
        $rows = $db->query('SELECT * FROM `' . $tabela . '`')->fetch_all(MYSQLI_ASSOC);
        $tabelas[$tabela] = $rows;
        $contagens[$tabela] = count($rows);
    }
    $uid = 'bkp_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4));
    $payload = [
        'backup_uid' => $uid,
        'painel_version' => PAINEL_MASTER_VERSION,
        'label' => $label,
        'scope' => 'full',
        'trigger_type' => $trigger,
        'created_at' => date('c'),
        'created_by' => (string)($actor['email'] ?? ''),
        'app_key_kid' => appKeyKid((string)($cfg['app_key'] ?? '')),
        'painel_db' => [
            'driver' => $db->driver,
            'tabelas' => $tabelas,
            'contagens' => $contagens,
            'excluidas' => $excluidas,
        ],
    ];
    $json = (string)json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $checksum = hash('sha256', $json);
    $manifest = [
        'backup_uid' => $uid,
        'painel_version' => PAINEL_MASTER_VERSION,
        'label' => $label,
        'trigger_type' => $trigger,
        'created_at' => $payload['created_at'],
        'created_by' => $payload['created_by'],
        'app_key_kid' => $payload['app_key_kid'],
        'contagens' => $contagens,
        'excluidas' => $excluidas,
        'restauravel' => true,
        'nota' => 'Restaurar volta o banco do Painel a este ponto e encerra todas as sessões. '
            . 'Credenciais cifradas exigem a mesma app_key (config.php) deste Painel.',
    ];
    $fileName = $uid . '.zip';
    $zipPath = $backupDir . '/' . $fileName;
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Não foi possível criar o .zip em storage/backups/.');
    }
    $zip->addFromString('snapshot-data.json', $json);
    $zip->addFromString('CHECKSUM.sha256', $checksum . "  snapshot-data.json\n");
    $zip->addFromString('manifest.json', (string)json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $zip->close();
    $size = (int)filesize($zipPath);
    $summary = ['restauravel' => true, 'contagens' => $contagens,
        'total_registros' => array_sum($contagens)];
    coreDbExec($db,
        'INSERT INTO ext_backups (backup_uid, label, scope, trigger_type, module_slug, installation_id, file_name, size_bytes, checksum_sha256, summary_json, created_by)
         VALUES (?, ?, ?, ?, NULL, NULL, ?, ?, ?, ?, ?)',
        'ssssisss', [$uid, $label, 'full', $trigger, $fileName, $size, $checksum,
            (string)json_encode($summary, JSON_UNESCAPED_UNICODE), (string)($actor['email'] ?? '')]);
    recordAudit($db, 'SUCCESS', 'backup', 'backup.' . $trigger,
        'Backup "' . $label . '" criado (' . array_sum($contagens) . ' registros, SHA-256 ' . substr($checksum, 0, 12) . ').',
        $actor, ['backup_uid' => $uid, 'contagens' => $contagens]);
    return ['backup_uid' => $uid, 'file_name' => $fileName, 'size_bytes' => $size,
        'checksum_sha256' => $checksum, 'contagens' => $contagens,
        'total_registros' => array_sum($contagens)];
}

/**
 * Lê e confere um ZIP de backup sem extrair nada p/ disco.
 * Retorna [ok, erro, payload, checksum_ok, restauravel, contagens, kid].
 */
function painelBackupLerArquivo(string $zipPath): array
{
    $base = ['ok' => false, 'erro' => '', 'payload' => null, 'checksum_ok' => false,
        'restauravel' => false, 'contagens' => [], 'app_key_kid' => '', 'arquivos' => []];
    if (!is_file($zipPath)) { $base['erro'] = 'Arquivo não encontrado.'; return $base; }
    if (!class_exists('ZipArchive')) { $base['erro'] = 'Extensão zip do PHP não está ativa.'; return $base; }
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) { $base['erro'] = 'ZIP inválido ou corrompido.'; return $base; }
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $base['arquivos'][] = (string)$zip->getNameIndex($i);
    }
    $json = $zip->getFromName('snapshot-data.json');
    $checksumTxt = $zip->getFromName('CHECKSUM.sha256');
    $zip->close();
    if ($json === false || $json === '') { $base['erro'] = 'ZIP sem snapshot-data.json (não é backup do Painel).'; return $base; }
    $payload = json_decode($json, true);
    if (!is_array($payload)) { $base['erro'] = 'snapshot-data.json inválido.'; return $base; }
    $checksumReal = hash('sha256', $json);
    $checksumGravado = '';
    if (is_string($checksumTxt) && preg_match('/([a-f0-9]{64})/', $checksumTxt, $m)) {
        $checksumGravado = $m[1];
    }
    $base['payload'] = $payload;
    $base['checksum_sha256'] = $checksumReal;
    $base['checksum_ok'] = $checksumGravado !== '' && hash_equals($checksumGravado, $checksumReal);
    $base['app_key_kid'] = (string)($payload['app_key_kid'] ?? '');
    $tabelas = $payload['painel_db']['tabelas'] ?? null;
    $base['restauravel'] = is_array($tabelas) && isset($tabelas['ext_users']) && isset($tabelas['ext_settings']);
    if (is_array($tabelas)) {
        foreach ($tabelas as $nome => $rows) {
            $base['contagens'][(string)$nome] = is_array($rows) ? count($rows) : 0;
        }
    }
    $base['ok'] = $base['checksum_ok'];
    if (!$base['checksum_ok']) {
        $base['erro'] = 'Checksum não confere: o arquivo foi alterado ou corrompeu.';
    }
    return $base;
}

/** Linha do backup pelo UID (ou null). */
function painelBackupLinha(LocalDbAdapter $db, string $uid): ?array
{
    $uid = preg_replace('/[^a-zA-Z0-9_-]/', '', $uid) ?? '';
    if ($uid === '') return null;
    return coreDbOne($db, 'SELECT * FROM ext_backups WHERE backup_uid = ? LIMIT 1', 's', [$uid]);
}

/**
 * Conferir: arquivo existe, ZIP abre, checksum bate com o ZIP e com
 * o registro, e diz se dá p/ restaurar. Grava o resultado no resumo.
 */
function painelBackupConferir(LocalDbAdapter $db, array $cfg, string $uid, ?string $dir = null): array
{
    $linha = painelBackupLinha($db, $uid);
    if (!$linha) return ['ok' => false, 'erro' => 'Backup não encontrado.', 'restauravel' => false];
    $path = painelBackupDir($dir) . '/' . basename((string)$linha['file_name']);
    $leitura = painelBackupLerArquivo($path);
    $registroOk = !empty($leitura['checksum_sha256'])
        && hash_equals((string)$linha['checksum_sha256'], (string)$leitura['checksum_sha256']);
    $kidAtual = appKeyKid((string)($cfg['app_key'] ?? ''));
    $kidOk = $leitura['app_key_kid'] === '' || $leitura['app_key_kid'] === $kidAtual;
    $ok = $leitura['ok'] && $registroOk;
    $resumo = json_decode((string)($linha['summary_json'] ?? ''), true);
    if (!is_array($resumo)) $resumo = [];
    $resumo['restauravel'] = $leitura['restauravel'];
    $resumo['contagens'] = $leitura['contagens'];
    $resumo['ultima_conferencia'] = ['em' => date('c'), 'ok' => $ok, 'kid_ok' => $kidOk];
    try {
        coreDbExec($db, 'UPDATE ext_backups SET summary_json = ? WHERE id = ?',
            'si', [(string)json_encode($resumo, JSON_UNESCAPED_UNICODE), (int)$linha['id']]);
    } catch (Throwable $e) { /* conferir não falha por não gravar */ }
    return [
        'ok' => $ok,
        'erro' => $ok ? '' : ($leitura['erro'] !== '' ? $leitura['erro'] : 'Checksum do registro não confere com o arquivo.'),
        'restauravel' => $leitura['restauravel'],
        'contagens' => $leitura['contagens'],
        'total_registros' => array_sum($leitura['contagens']),
        'kid_ok' => $kidOk,
        'arquivos' => $leitura['arquivos'],
        'label' => (string)$linha['label'],
    ];
}

function painelBackupExcluir(LocalDbAdapter $db, string $uid, array $actor, ?string $dir = null): array
{
    $linha = painelBackupLinha($db, $uid);
    if (!$linha) return ['ok' => false, 'erro' => 'Backup não encontrado.'];
    $path = painelBackupDir($dir) . '/' . basename((string)$linha['file_name']);
    if (is_file($path) && !@unlink($path)) {
        return ['ok' => false, 'erro' => 'Não foi possível apagar o arquivo do backup.'];
    }
    coreDbExec($db, 'DELETE FROM ext_backups WHERE id = ?', 'i', [(int)$linha['id']]);
    recordAudit($db, 'WARN', 'backup', 'backup.delete',
        'Backup "' . $linha['label'] . '" (' . $linha['backup_uid'] . ') excluído.', $actor);
    return ['ok' => true, 'erro' => '', 'label' => (string)$linha['label']];
}

/** Retenção: manter N mais recentes; apagar mais velhos que X dias (0 = desligado). */
function painelBackupRetencaoConfig(LocalDbAdapter $db): array
{
    return [
        'manter' => max(1, min(200, (int)getSetting($db, 'backup_retention_count', '20'))),
        'dias' => max(0, min(3650, (int)getSetting($db, 'backup_retention_days', '0'))),
        'alerta_dias' => max(1, min(90, (int)getSetting($db, 'backup_alerta_dias', '7'))),
    ];
}

/**
 * Aplica a retenção: nunca apaga os N mais recentes nem o backup
 * restaurável mais novo. Retorna os UIDs apagados.
 */
function painelBackupAplicarRetencao(LocalDbAdapter $db, array $actor, ?string $dir = null): array
{
    $cfgRet = painelBackupRetencaoConfig($db);
    $linhas = coreDbAll($db, 'SELECT * FROM ext_backups ORDER BY id DESC');
    $apagados = [];
    $limiteData = $cfgRet['dias'] > 0 ? time() - $cfgRet['dias'] * 86400 : null;
    $maisNovoRestauravel = null;
    foreach ($linhas as $l) {
        $resumo = json_decode((string)($l['summary_json'] ?? ''), true);
        if (!empty($resumo['restauravel'])) { $maisNovoRestauravel = (string)$l['backup_uid']; break; }
    }
    foreach ($linhas as $i => $l) {
        if ($i < $cfgRet['manter']) continue;
        if ((string)$l['backup_uid'] === $maisNovoRestauravel) continue;
        $velho = $limiteData !== null && strtotime((string)$l['created_at']) !== false
            && strtotime((string)$l['created_at']) < $limiteData;
        // Sem limite de dias, o que passou do "manter N" sai; com limite,
        // só sai quem também está velho.
        if ($limiteData !== null && !$velho) continue;
        $res = painelBackupExcluir($db, (string)$l['backup_uid'], $actor, $dir);
        if ($res['ok']) $apagados[] = (string)$l['backup_uid'];
    }
    if ($apagados) {
        recordAudit($db, 'INFO', 'backup', 'backup.retention',
            'Retenção apagou ' . count($apagados) . ' backup(s) antigo(s).', $actor,
            ['apagados' => $apagados, 'manter' => $cfgRet['manter'], 'dias' => $cfgRet['dias']]);
    }
    return $apagados;
}

/**
 * Restaurar: confere o ZIP, cria backup pré-restauração (obrigatório),
 * volta as tabelas do dump (colunas que existem hoje), limpa sessões/
 * tokens/códigos de recuperação e audita. Registro de backups fica.
 * Quem chamou deve encerrar a sessão e mandar p/ o login.
 */
function painelBackupRestaurar(LocalDbAdapter $db, array $cfg, string $uid, array $actor, ?string $dir = null, bool $forcarKidDiferente = false): array
{
    $linha = painelBackupLinha($db, $uid);
    if (!$linha) return ['ok' => false, 'erro' => 'Backup não encontrado.'];
    $path = painelBackupDir($dir) . '/' . basename((string)$linha['file_name']);
    $leitura = painelBackupLerArquivo($path);
    if (!$leitura['ok']) return ['ok' => false, 'erro' => $leitura['erro']];
    if (!$leitura['restauravel']) {
        return ['ok' => false, 'erro' => 'Este backup é antigo (só snapshot, sem o banco do Painel) e não dá p/ restaurar por aqui. Baixe e guarde; crie um backup novo p/ ter restauração.'];
    }
    $kidAtual = appKeyKid((string)($cfg['app_key'] ?? ''));
    if ($leitura['app_key_kid'] !== '' && $leitura['app_key_kid'] !== $kidAtual && !$forcarKidDiferente) {
        return ['ok' => false, 'erro' => 'Este backup é de outro Painel (app_key diferente): as credenciais cifradas não abririam aqui. Restaure só se souber o que está fazendo, marcando a confirmação.'];
    }
    // Backup pré-restauração obrigatório: sem ele, não mexe em nada.
    try {
        $pre = painelBackupCriar($db, $cfg, 'Antes de restaurar "' . $linha['label'] . '"', $actor, 'pre_restore', $dir);
    } catch (Throwable $e) {
        return ['ok' => false, 'erro' => 'Não foi possível criar o backup pré-restauração (' . $e->getMessage() . '). Nada foi alterado.'];
    }
    $tabelasDump = (array)$leitura['payload']['painel_db']['tabelas'];
    $existentes = painelBackupTabelas($db);
    $excluidas = painelBackupTabelasExcluidas();
    $restauradas = [];
    $ignoradas = [];
    try {
        if ($db->driver === 'sqlite') $db->query('PRAGMA foreign_keys = OFF');
        else $db->query('SET FOREIGN_KEY_CHECKS = 0');
        $db->query('BEGIN');
        foreach ($tabelasDump as $tabela => $rows) {
            $tabela = (string)$tabela;
            if (!preg_match('/^ext_[a-z0-9_]+$/', $tabela) || in_array($tabela, $excluidas, true)
                || !in_array($tabela, $existentes, true) || !is_array($rows)) {
                $ignoradas[] = $tabela;
                continue;
            }
            $colunas = painelBackupColunas($db, $tabela);
            $db->query('DELETE FROM `' . $tabela . '`');
            foreach ($rows as $row) {
                if (!is_array($row)) continue;
                $cols = array_values(array_intersect($colunas, array_keys($row)));
                if (!$cols) continue;
                $sql = 'INSERT INTO `' . $tabela . '` (`' . implode('`, `', $cols) . '`) VALUES ('
                    . implode(', ', array_fill(0, count($cols), '?')) . ')';
                $params = [];
                foreach ($cols as $c) {
                    $v = $row[$c];
                    $params[] = is_bool($v) ? ($v ? 1 : 0) : $v;
                }
                coreDbExec($db, $sql, str_repeat('s', count($cols)), $params);
            }
            $restauradas[$tabela] = count($rows);
        }
        // Segurança nasce limpa: sessões, links e códigos antigos caem.
        foreach (['ext_user_sessions', 'ext_password_resets', 'ext_totp_recovery', 'ext_auth_attempts'] as $t) {
            if (in_array($t, $existentes, true)) $db->query('DELETE FROM `' . $t . '`');
        }
        $db->query('COMMIT');
    } catch (Throwable $e) {
        try { $db->query('ROLLBACK'); } catch (Throwable $e2) {}
        if ($db->driver === 'sqlite') { try { $db->query('PRAGMA foreign_keys = ON'); } catch (Throwable $e2) {} }
        else { try { $db->query('SET FOREIGN_KEY_CHECKS = 1'); } catch (Throwable $e2) {} }
        return ['ok' => false, 'erro' => 'Falha ao restaurar (' . $e->getMessage() . '). O banco voltou ao estado anterior; backup pré-restauração: ' . $pre['backup_uid'] . '.'];
    }
    if ($db->driver === 'sqlite') { try { $db->query('PRAGMA foreign_keys = ON'); } catch (Throwable $e) {} }
    else { try { $db->query('SET FOREIGN_KEY_CHECKS = 1'); } catch (Throwable $e) {} }
    try { ensurePainelSchema($db); } catch (Throwable $e) {}
    // Configurações restauradas valem já nesta requisição (1.8.5m).
    $GLOBALS['pm_settings_cache'] = [];
    recordAudit($db, 'WARN', 'backup', 'backup.restore',
        'Backup "' . $linha['label'] . '" restaurado (' . array_sum($restauradas) . ' registros em '
        . count($restauradas) . ' tabelas). Pré-restauração: ' . $pre['backup_uid'] . '. Sessões encerradas.',
        $actor, ['backup_uid' => $uid, 'pre_restore_uid' => $pre['backup_uid'],
            'restauradas' => $restauradas, 'ignoradas' => $ignoradas]);
    return ['ok' => true, 'erro' => '', 'pre_restore_uid' => $pre['backup_uid'],
        'restauradas' => $restauradas, 'ignoradas' => $ignoradas,
        'total_registros' => array_sum($restauradas)];
}

/**
 * Importar backup .zip baixado antes (desastre/troca de servidor):
 * confere estrutura e checksum, guarda em storage/backups e registra.
 * Não restaura sozinho.
 */
function painelBackupImportar(LocalDbAdapter $db, array $cfg, string $tmpPath, array $actor, ?string $dir = null): array
{
    painelCoreEssenciaisSchema($db);
    $leitura = painelBackupLerArquivo($tmpPath);
    if (!$leitura['ok']) return ['ok' => false, 'erro' => $leitura['erro']];
    $payload = (array)$leitura['payload'];
    $uid = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($payload['backup_uid'] ?? '')) ?? '';
    if ($uid === '' || painelBackupLinha($db, $uid)) {
        $uid = 'bkp_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4));
    }
    $backupDir = painelBackupDir($dir);
    if (!is_dir($backupDir) && !@mkdir($backupDir, 0750, true)) {
        return ['ok' => false, 'erro' => 'Sem permissão para criar storage/backups/.'];
    }
    $fileName = $uid . '.zip';
    if (!@copy($tmpPath, $backupDir . '/' . $fileName)) {
        return ['ok' => false, 'erro' => 'Não foi possível guardar o arquivo importado.'];
    }
    $label = trim((string)($payload['label'] ?? '')) ?: 'Backup importado';
    $summary = ['restauravel' => $leitura['restauravel'], 'contagens' => $leitura['contagens'],
        'total_registros' => array_sum($leitura['contagens']), 'importado' => true];
    coreDbExec($db,
        'INSERT INTO ext_backups (backup_uid, label, scope, trigger_type, module_slug, installation_id, file_name, size_bytes, checksum_sha256, summary_json, created_by)
         VALUES (?, ?, ?, ?, NULL, NULL, ?, ?, ?, ?, ?)',
        'sssssisss', [$uid, $label, 'full', 'importado', $fileName,
            (int)filesize($backupDir . '/' . $fileName), (string)$leitura['checksum_sha256'],
            (string)json_encode($summary, JSON_UNESCAPED_UNICODE), (string)($actor['email'] ?? '')]);
    recordAudit($db, 'INFO', 'backup', 'backup.import',
        'Backup "' . $label . '" importado (' . ($leitura['restauravel'] ? 'restaurável' : 'só snapshot') . ').', $actor,
        ['backup_uid' => $uid]);
    return ['ok' => true, 'erro' => '', 'backup_uid' => $uid, 'label' => $label,
        'restauravel' => $leitura['restauravel']];
}

// ---------------------------------------------------------------------------
// Alertas acionáveis do dashboard
// ---------------------------------------------------------------------------

/**
 * Alertas do Painel, cada um com destino p/ resolver: base offline,
 * backup velho/ausente, atualização esperando, inadimplência e DDNS
 * parado. Sem chamada de rede aqui (dashboard não pode travar).
 * Cada alerta: [nivel: danger|warning|info, titulo, texto, url, acao].
 */
function painelAlertas(LocalDbAdapter $db, array $cfg, array $user): array
{
    $alertas = [];
    $isAdmin = isAdminRole((string)($user['role'] ?? ''));

    // Bases offline / sem confirmação recente. Estado real (1.8.5m):
    // módulo da base falando com o Painel (last_used_at da chave) é
    // prova de vida — base em uso não ganha alerta de "offline"/
    // "nunca testada" por teste manual velho, e o registro se
    // corrige sozinho. Sem uso recente, teste falho antigo vira só
    // "sem confirmação recente" (info), não "offline" (danger):
    // offline só com falha recente e nenhum uso depois dela.
    try {
        if (function_exists('ensureModuleApiSchema')) ensureModuleApiSchema($db);
        $bases = coreDbAll($db, "SELECT i.id, i.name, i.status, i.last_test_status, i.last_tested_at,
                (SELECT MAX(k.last_used_at) FROM ext_module_keys k
                  WHERE k.installation_id = i.id AND k.active = 1) AS last_module_use
            FROM ext_installations i ORDER BY i.name");
        foreach ($bases as $b) {
            if (strtolower((string)$b['status']) === 'inativa') continue;
            $st = (string)($b['last_test_status'] ?? 'untested');
            $testedTs = !empty($b['last_tested_at']) ? (strtotime((string)$b['last_tested_at']) ?: 0) : 0;
            $useTs = !empty($b['last_module_use']) ? (strtotime((string)$b['last_module_use']) ?: 0) : 0;
            $aliveByUse = $useTs > 0 && $useTs >= $testedTs && $useTs > time() - 7 * 86400;
            if ($aliveByUse) {
                if (!in_array($st, ['ok', 'online'], true) || $testedTs < $useTs) {
                    try {
                        coreDbExec($db, "UPDATE ext_installations SET last_test_status = 'ok',
                            last_test_message = 'Base respondendo (uso recente de módulo)',
                            last_tested_at = ? WHERE id = ?",
                            'si', [(string)$b['last_module_use'], (int)$b['id']]);
                    } catch (Throwable $e) {}
                }
                continue;
            }
            $recent = $testedTs > time() - 86400;
            if ($st === 'error' && $recent) {
                $alertas[] = ['nivel' => 'danger', 'titulo' => 'Base offline: ' . $b['name'],
                    'texto' => 'Teste de conexão falhou em ' . $b['last_tested_at'] . ' e nenhum módulo respondeu depois.',
                    'url' => '?page=installations', 'acao' => 'Testar base'];
            } elseif ($st === 'auth_error' && $recent) {
                $alertas[] = ['nivel' => 'warning', 'titulo' => 'Base recusou o acesso: ' . $b['name'],
                    'texto' => 'A base respondeu, mas recusou o token/login (401/403).',
                    'url' => '?page=installations', 'acao' => 'Rever acesso'];
            } elseif ($st === 'error' || $st === 'auth_error' || $st === 'untested' || $st === ''
                || ($testedTs > 0 && $testedTs < time() - 7 * 86400)) {
                $alertas[] = ['nivel' => 'info', 'titulo' => 'Base sem confirmação recente: ' . $b['name'],
                    'texto' => ($b['last_tested_at']
                        ? 'Último teste em ' . $b['last_tested_at'] . ', sem uso de módulo depois. '
                        : 'Ainda sem teste nem uso de módulo registrado. ')
                        . 'Teste a conexão p/ confirmar se está no ar.',
                    'url' => '?page=installations', 'acao' => 'Testar base'];
            }
        }
    } catch (Throwable $e) {}

    if ($isAdmin) {
        // Backup velho ou ausente
        try {
            $ret = painelBackupRetencaoConfig($db);
            $ultimo = coreDbOne($db, 'SELECT label, created_at FROM ext_backups ORDER BY id DESC LIMIT 1');
            if (!$ultimo) {
                $alertas[] = ['nivel' => 'danger', 'titulo' => 'Nenhum backup do Painel',
                    'texto' => 'Crie o primeiro backup p/ poder restaurar se algo der errado.',
                    'url' => '?page=backups', 'acao' => 'Criar backup'];
            } elseif (strtotime((string)$ultimo['created_at']) !== false
                && strtotime((string)$ultimo['created_at']) < time() - $ret['alerta_dias'] * 86400) {
                $dias = (int)floor((time() - strtotime((string)$ultimo['created_at'])) / 86400);
                $alertas[] = ['nivel' => $dias >= 30 ? 'danger' : 'warning',
                    'titulo' => 'Backup velho (' . $dias . ' dias)',
                    'texto' => 'Último backup em ' . $ultimo['created_at'] . '.',
                    'url' => '?page=backups', 'acao' => 'Criar backup'];
            }
        } catch (Throwable $e) {}

        // Atualização de módulo esperando confirmação nas bases
        try {
            // Só conta catálogo MAIOR que o instalado (1.8.15m): mesma
            // versão reimportada ou base acima do catálogo não é pendência.
            $pendRows = coreDbAll($db,
                "SELECT d.installed_version, m.version FROM ext_module_deployments d JOIN ext_modules m ON m.id = d.module_id
                 WHERE d.status = 'active' AND d.installed_version <> m.version");
            $pendCount = count(array_filter($pendRows, static fn(array $r): bool =>
                moduleCatalogVersionIsNewer((string)$r['version'], (string)$r['installed_version'])));
            if ($pendCount > 0) {
                $alertas[] = ['nivel' => 'warning',
                    'titulo' => $pendCount . ' atualização(ões) de módulo esperando',
                    'texto' => 'Versão nova no catálogo ainda não confirmada nas bases.',
                    'url' => '?page=modules', 'acao' => 'Confirmar nas bases'];
            }
        } catch (Throwable $e) {}

        // Atualização do Core já verificada no GitHub (sem rede aqui)
        try {
            $remota = trim(getSetting($db, 'github_remote_version', ''));
            if ($remota !== '' && version_compare($remota, PAINEL_MASTER_VERSION, '>')) {
                $alertas[] = ['nivel' => 'info',
                    'titulo' => 'Painel Master v' . $remota . ' disponível',
                    'texto' => 'Você está na v' . PAINEL_MASTER_VERSION . '. Atualize em Sistema (Painel primeiro, módulos depois).',
                    'url' => '?page=system#card-github', 'acao' => 'Atualizar'];
            }
        } catch (Throwable $e) {}

        // Inadimplência / saldo baixo
        try {
            $vencidas = function_exists('billingOverdueWarning') ? billingOverdueWarning($db) : null;
            if ($vencidas) {
                $alertas[] = ['nivel' => 'warning', 'titulo' => 'Inadimplência',
                    'texto' => (string)$vencidas['message'],
                    'url' => '?page=finance#billing-invoices', 'acao' => 'Abrir Financeiro'];
            }
            $saldo = function_exists('creditLowBalanceWarning') ? creditLowBalanceWarning($db) : null;
            if ($saldo) {
                $alertas[] = ['nivel' => 'warning', 'titulo' => 'Saldo de créditos baixo',
                    'texto' => (string)$saldo['message'],
                    'url' => '?page=finance#credits', 'acao' => 'Ver créditos'];
            }
        } catch (Throwable $e) {}

        // DDNS parado
        try {
            $horas = max(1, min(720, (int)getSetting($db, 'ddns_alerta_horas', '24')));
            $hosts = coreDbAll($db,
                'SELECT nome, dominio, ultima_atualizacao, created_at FROM ext_ddns_hosts WHERE ativo = 1 ORDER BY nome, dominio');
            foreach ($hosts as $host) {
                $ultima = !empty($host['ultima_atualizacao']) ? strtotime((string)$host['ultima_atualizacao']) : false;
                $criado = strtotime((string)$host['created_at']);
                $parado = $ultima !== false
                    ? $ultima < time() - $horas * 3600
                    : ($criado !== false && $criado < time() - $horas * 3600);
                if ($parado) {
                    $alertas[] = ['nivel' => 'warning',
                        'titulo' => 'DDNS parado: ' . ($host['nome'] !== '' ? $host['nome'] : $host['dominio']),
                        'texto' => $ultima !== false
                            ? 'Sem atualizar desde ' . $host['ultima_atualizacao'] . ' (limite ' . $horas . 'h). Confira o roteador.'
                            : 'Nunca atualizou. Confira a configuração do roteador.',
                        'url' => '?page=ddns', 'acao' => 'Abrir DDNS'];
                }
            }
        } catch (Throwable $e) { /* tabela DDNS pode não existir ainda */ }
    }
    return $alertas;
}

// ---------------------------------------------------------------------------
// Documentação (busca + conteúdo)
// ---------------------------------------------------------------------------

/** Guias curtos embutidos (uso diário), além dos docs/*.md do pacote. */
function painelDocsGuias(): array
{
    return [
        ['slug' => 'guia-primeiros-passos', 'titulo' => 'Primeiros passos', 'fonte' => 'Guia',
         'conteudo' => "# Primeiros passos\n\n1. Em **Ambientes**, cadastre ou detecte a base e teste a conexão.\n2. Em **Módulos**, importe o `.zip` e confirme a instalação nas bases.\n3. Em **Backups**, crie um backup do Painel e baixe uma cópia.\n4. Em **Minha conta**, ligue o **2FA** e confira suas sessões ativas.\n"],
        ['slug' => 'guia-backup', 'titulo' => 'Backup e restauração', 'fonte' => 'Guia',
         'conteudo' => "# Backup e restauração\n\n- **Criar backup** guarda o banco do Painel (usuários, bases, módulos, configurações e financeiro) num `.zip` com checksum.\n- **Conferir** valida o arquivo sem restaurar nada.\n- **Restaurar** (só Super Admin) volta o Painel àquele ponto, encerra todas as sessões e cria antes um backup do estado atual p/ desfazer.\n- **Retenção** mantém os backups mais recentes e apaga os velhos.\n- Guarde uma cópia baixada fora do servidor. Restaurar em outro servidor exige a mesma `app_key` do `config.php`, senão as credenciais cifradas não abrem.\n"],
        ['slug' => 'guia-seguranca', 'titulo' => 'Senha, 2FA e sessões', 'fonte' => 'Guia',
         'conteudo' => "# Senha, 2FA e sessões\n\n- **Esqueci minha senha**: na tela de login, o link de recuperação vale 1 hora e só uma vez. Se o e-mail não sair, o Super Admin gera o link em **Usuários**.\n- **2FA**: em **Minha conta**, ative com um app autenticador e guarde os códigos de recuperação fora do aparelho.\n- **Sessões ativas**: veja onde sua conta está logada e encerre o que não reconhecer.\n- Trocar a senha encerra as outras sessões.\n"],
        ['slug' => 'guia-perfis', 'titulo' => 'Perfis de acesso', 'fonte' => 'Guia',
         'conteudo' => "# Perfis de acesso\n\n- **Super Admin**: tudo, inclusive usuários, restauração de backup e banco.\n- **Administrador**: operação do Painel, módulos, bases, financeiro, backups e Administração.\n- **Operador**: uso diário dos módulos, sem Administração/Usuários.\n- **Auditor**: consulta e auditoria, sem alterar configurações.\n"],
    ];
}

function painelDocsNormalizar(string $texto): string
{
    $texto = mb_strtolower($texto);
    return strtr($texto, ['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','é'=>'e','ê'=>'e','í'=>'i',
        'ó'=>'o','ô'=>'o','õ'=>'o','ú'=>'u','ç'=>'c']);
}

/**
 * Lista a documentação: guias embutidos + docs/*.md do pacote +
 * README dos módulos do catálogo. Sem o conteúdo inteiro na lista.
 */
function painelDocsListar(LocalDbAdapter $db, ?string $raiz = null): array
{
    $raiz = $raiz ?? dirname(__DIR__);
    $itens = [];
    foreach (painelDocsGuias() as $g) {
        $itens[] = ['slug' => $g['slug'], 'titulo' => $g['titulo'], 'fonte' => $g['fonte']];
    }
    foreach (glob($raiz . '/docs/*.md') ?: [] as $arquivo) {
        $nome = basename($arquivo, '.md');
        $inicio = (string)@file_get_contents($arquivo, false, null, 0, 4096);
        $titulo = $nome;
        if (preg_match('/^#\s+(.+)$/m', $inicio, $m)) $titulo = trim($m[1]);
        $itens[] = ['slug' => 'doc-' . strtolower($nome), 'titulo' => $titulo, 'fonte' => 'Painel'];
    }
    try {
        foreach (coreDbAll($db, "SELECT slug, name, display_name FROM ext_modules WHERE readme_md IS NOT NULL AND readme_md <> '' ORDER BY name") as $mod) {
            $itens[] = ['slug' => 'modulo-' . (string)$mod['slug'],
                'titulo' => trim((string)($mod['display_name'] ?? '')) !== '' ? (string)$mod['display_name'] : (string)$mod['name'],
                'fonte' => 'Módulo'];
        }
    } catch (Throwable $e) {}
    return $itens;
}

/** Conteúdo de um documento pelo slug (sem caminho livre). */
function painelDocsObter(LocalDbAdapter $db, string $slug, ?string $raiz = null): ?array
{
    $raiz = $raiz ?? dirname(__DIR__);
    foreach (painelDocsGuias() as $g) {
        if ($g['slug'] === $slug) return $g;
    }
    if (str_starts_with($slug, 'doc-')) {
        $nome = strtoupper(substr($slug, 4));
        if (!preg_match('/^[A-Z0-9._-]+$/', $nome)) return null;
        $arquivo = $raiz . '/docs/' . $nome . '.md';
        // Nome real pode ter caixa diferente no disco: procura no glob.
        if (!is_file($arquivo)) {
            foreach (glob($raiz . '/docs/*.md') ?: [] as $candidato) {
                if (strtoupper(basename($candidato, '.md')) === $nome) { $arquivo = $candidato; break; }
            }
        }
        if (!is_file($arquivo)) return null;
        $conteudo = (string)@file_get_contents($arquivo);
        $titulo = basename($arquivo, '.md');
        if (preg_match('/^#\s+(.+)$/m', $conteudo, $m)) $titulo = trim($m[1]);
        return ['slug' => $slug, 'titulo' => $titulo, 'fonte' => 'Painel', 'conteudo' => $conteudo];
    }
    if (str_starts_with($slug, 'modulo-')) {
        $modSlug = substr($slug, 7);
        try {
            $mod = coreDbOne($db, 'SELECT slug, name, display_name, readme_md FROM ext_modules WHERE slug = ? LIMIT 1', 's', [$modSlug]);
        } catch (Throwable $e) {
            $mod = null;
        }
        if (!$mod || trim((string)($mod['readme_md'] ?? '')) === '') return null;
        return ['slug' => $slug,
            'titulo' => trim((string)($mod['display_name'] ?? '')) !== '' ? (string)$mod['display_name'] : (string)$mod['name'],
            'fonte' => 'Módulo', 'conteudo' => (string)$mod['readme_md']];
    }
    return null;
}

/** Busca na documentação (título + conteúdo, sem acento/caixa). */
function painelDocsBuscar(LocalDbAdapter $db, string $busca, ?string $raiz = null): array
{
    $busca = trim($busca);
    $itens = painelDocsListar($db, $raiz);
    if ($busca === '') {
        foreach ($itens as &$i) $i['trecho'] = '';
        unset($i);
        return ['total' => count($itens), 'itens' => $itens];
    }
    $agulha = painelDocsNormalizar($busca);
    $achados = [];
    foreach ($itens as $item) {
        $doc = painelDocsObter($db, (string)$item['slug'], $raiz);
        if (!$doc) continue;
        $texto = painelDocsNormalizar($doc['titulo'] . "\n" . $doc['conteudo']);
        $pos = mb_strpos($texto, $agulha);
        if ($pos === false) continue;
        $inicio = max(0, $pos - 60);
        $trecho = trim(preg_replace('/\s+/', ' ', mb_substr($doc['conteudo'], $inicio, 180)) ?? '');
        $item['trecho'] = ($inicio > 0 ? '…' : '') . $trecho . '…';
        $item['_titulo_bate'] = str_contains(painelDocsNormalizar((string)$item['titulo']), $agulha) ? 0 : 1;
        $achados[] = $item;
    }
    usort($achados, static fn(array $a, array $b): int => $a['_titulo_bate'] <=> $b['_titulo_bate']);
    foreach ($achados as &$a) unset($a['_titulo_bate']);
    unset($a);
    return ['total' => count($achados), 'itens' => $achados];
}

/**
 * Markdown simples e seguro p/ tela de Documentação: escapa tudo e
 * só então aplica títulos, listas, código, negrito e links http(s).
 */
function painelDocsRenderMd(string $md): string
{
    $linhas = preg_split('/\r\n|\r|\n/', $md) ?: [];
    $html = [];
    $emLista = false;
    $emCodigo = false;
    $codigo = [];
    $inline = static function (string $s): string {
        $s = h($s);
        $s = preg_replace('/`([^`]+)`/', '<code>$1</code>', $s) ?? $s;
        $s = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $s) ?? $s;
        $s = preg_replace('#\[([^\]]+)\]\((https?://[^)\s]+)\)#',
            '<a href="$2" target="_blank" rel="noopener">$1</a>', $s) ?? $s;
        return $s;
    };
    foreach ($linhas as $linha) {
        if (str_starts_with(trim($linha), '```')) {
            if ($emCodigo) {
                $html[] = '<pre class="pm-pre-wrap small border rounded p-2"><code>' . h(implode("\n", $codigo)) . '</code></pre>';
                $codigo = [];
                $emCodigo = false;
            } else {
                if ($emLista) { $html[] = '</ul>'; $emLista = false; }
                $emCodigo = true;
            }
            continue;
        }
        if ($emCodigo) { $codigo[] = $linha; continue; }
        $trim = trim($linha);
        if ($trim === '') {
            if ($emLista) { $html[] = '</ul>'; $emLista = false; }
            continue;
        }
        if (preg_match('/^(#{1,4})\s+(.*)$/', $trim, $m)) {
            if ($emLista) { $html[] = '</ul>'; $emLista = false; }
            $nivel = min(6, strlen($m[1]) + 2);
            $html[] = '<h' . $nivel . ' class="fw-semibold mt-3 mb-2">' . $inline($m[2]) . '</h' . $nivel . '>';
            continue;
        }
        if (preg_match('/^[-*]\s+(.*)$/', $trim, $m) || preg_match('/^\d+[.)]\s+(.*)$/', $trim, $m)) {
            if (!$emLista) { $html[] = '<ul class="ps-3 mb-2">'; $emLista = true; }
            $html[] = '<li>' . $inline($m[1]) . '</li>';
            continue;
        }
        if ($emLista) { $html[] = '</ul>'; $emLista = false; }
        if (preg_match('/^---+$/', $trim)) { $html[] = '<hr />'; continue; }
        if (str_starts_with($trim, '|')) {
            $html[] = '<div class="font-mono small text-break">' . $inline($trim) . '</div>';
            continue;
        }
        $html[] = '<p class="mb-2">' . $inline($trim) . '</p>';
    }
    if ($emCodigo && $codigo) {
        $html[] = '<pre class="pm-pre-wrap small border rounded p-2"><code>' . h(implode("\n", $codigo)) . '</code></pre>';
    }
    if ($emLista) $html[] = '</ul>';
    return implode("\n", $html);
}
