<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: telemetria
 * Telemetria anônima com consentimento (constantes, ping, receptor, dashboard).
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */


/* =====================================================================
 * Telemetria anônima com consentimento (Core 1.6.24m)
 *
 * Simplificada a pedido do Edgar (1.7.3m): só na instalação, uma
 * vez. Transparente e DESLIGADA por padrão: nada é enviado sem o
 * admin aceitar. Aceitando, vai UM aviso com: evento de instalação,
 * ID único do Painel (p/ não contar duas vezes), sistema
 * operacional (linux/windows/outro) e versão do Painel. Sem ping
 * diário, sem lista de módulos, sem acompanhamento de uso.
 * NUNCA leva URL, IP, empresa, usuários, clientes ou dados da base.
 *
 * Receptor (POST index.php?api=telemetria&route=ping): só grava se o
 * módulo privado `mapos-uso-painel-privado` estiver instalado/ativo
 * NESTA instalação do Painel; sem ele responde 403 e não grava nada.
 * Nunca grava IP nem user-agent. Contrato: docs/TELEMETRIA.md.
 * ===================================================================== */

/** Slug do módulo privado de exibição (fora do pacote público). */
const TELEMETRY_PRIVATE_MODULE_SLUG = 'mapos-uso-painel-privado';

/**
 * Endpoint padrão do ping (URL completa do receptor) — UM lugar só.
 *
 * Por enquanto localhost, p/ testar na própria máquina. Quando o
 * receptor for p/ um serviço (Google/Amazon), troca só esta linha
 * pela URL de lá, ex.:
 * 'https://servico.exemplo.com.br/index.php?api=telemetria&route=ping'
 * Também dá p/ trocar sem mexer no código: campo em Administração
 * → Telemetria (visível p/ quem usa) ou 'telemetry_endpoint' no
 * config.php — os dois vencem este padrão. Vazio = não envia nada.
 * Sem consentimento, nada é enviado de qualquer forma.
 */
const TELEMETRY_ENDPOINT_DEFAULT = 'http://localhost/index.php?api=telemetria&route=ping';

const TELEMETRY_MAX_BODY_BYTES = 16384;
const TELEMETRY_RATE_LIMIT_PER_HOUR = 30;
// Sem ping diário: um aviso só, na instalação (com consentimento).
const TELEMETRY_RETRY_INTERVAL_SECONDS = 3600;   // falha: tenta de novo em 1h
const TELEMETRY_PING_TIMEOUT_SECONDS = 3;

function ensureTelemetrySchema(LocalDbAdapter $db): void {
    frenteCExecDdl($db, [
        "CREATE TABLE IF NOT EXISTS ext_telemetry_installs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            install_id TEXT NOT NULL UNIQUE,
            first_seen TEXT NOT NULL,
            last_seen TEXT NOT NULL,
            panel_version TEXT NOT NULL DEFAULT '',
            server_os TEXT NOT NULL DEFAULT 'other',
            server_kind TEXT NOT NULL DEFAULT 'web',
            php_version TEXT NOT NULL DEFAULT '',
            modules_json TEXT NOT NULL DEFAULT '[]',
            ping_count INTEGER NOT NULL DEFAULT 0,
            rate_window_start TEXT NULL,
            rate_window_count INTEGER NOT NULL DEFAULT 0
        )",
        "CREATE INDEX IF NOT EXISTS idx_telemetry_last_seen ON ext_telemetry_installs(last_seen)",
    ], [
        "CREATE TABLE IF NOT EXISTS ext_telemetry_installs (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            install_id VARCHAR(36) NOT NULL,
            first_seen DATETIME NOT NULL,
            last_seen DATETIME NOT NULL,
            panel_version VARCHAR(32) NOT NULL DEFAULT '',
            server_os VARCHAR(16) NOT NULL DEFAULT 'other',
            server_kind VARCHAR(16) NOT NULL DEFAULT 'web',
            php_version VARCHAR(16) NOT NULL DEFAULT '',
            modules_json TEXT NOT NULL,
            ping_count BIGINT NOT NULL DEFAULT 0,
            rate_window_start DATETIME NULL,
            rate_window_count INT NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY uq_telemetry_install (install_id),
            KEY idx_telemetry_last_seen (last_seen)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ]);
}

/**
 * O módulo privado está instalado/ativo nesta instalação do Painel?
 * Vale: expansão do Painel ativa, implantação ativa numa base, ou
 * módulo marcado instalado no catálogo sem implantação desativada.
 * Só no catálogo (importado, não instalado) NÃO habilita o receptor.
 */
function telemetryPrivateModuleActive(LocalDbAdapter $db): bool {
    $slug = TELEMETRY_PRIVATE_MODULE_SLUG;
    try {
        $exp = frenteCDbOne($db,
            "SELECT id FROM ext_painel_expansions WHERE slug = ? AND status = 'active' LIMIT 1",
            's', [$slug]);
        if ($exp) return true;
    } catch (Throwable $e) {
    }
    try {
        $dep = frenteCDbOne($db,
            "SELECT d.id FROM ext_module_deployments d
             JOIN ext_modules m ON m.id = d.module_id
             WHERE m.slug = ? AND d.status = 'active' LIMIT 1",
            's', [$slug]);
        if ($dep) return true;
        $mod = frenteCDbOne($db,
            'SELECT id, status FROM ext_modules WHERE slug = ? LIMIT 1', 's', [$slug]);
        if ($mod && (string)$mod['status'] === 'installed') {
            // Instalado no catálogo, mas com implantação desativada
            // numa base = desligado de propósito: não recebe.
            $anyDep = frenteCDbOne($db,
                'SELECT id FROM ext_module_deployments WHERE module_id = ? LIMIT 1',
                'i', [(int)$mod['id']]);
            if (!$anyDep) return true;
        }
    } catch (Throwable $e) {
    }
    return false;
}

function telemetryUuidValido(string $uuid): bool {
    return (bool)preg_match(
        '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',
        trim($uuid));
}

function telemetryNovoUuid(): string {
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

/** '' = ainda não perguntado · 'accepted' · 'declined' (padrão: nada enviado). */
function telemetryConsent(LocalDbAdapter $db): string {
    try {
        $v = getSetting($db, 'telemetry_consent', '');
    } catch (Throwable $e) {
        return '';
    }
    return in_array($v, ['accepted', 'declined'], true) ? $v : '';
}

function telemetryInstallId(LocalDbAdapter $db): string {
    try {
        $id = trim(getSetting($db, 'telemetry_install_id', ''));
    } catch (Throwable $e) {
        return '';
    }
    return telemetryUuidValido($id) ? strtolower($id) : '';
}

/**
 * Aceitar/ligar gera o ID local (se ainda não houver); recusar/
 * desligar apaga o ID e os marcadores de envio. Auditoria sem o ID.
 */
function telemetrySetConsent(LocalDbAdapter $db, bool $accepted, array $actor): void {
    if ($accepted) {
        setSetting($db, 'telemetry_consent', 'accepted');
        if (telemetryInstallId($db) === '') {
            setSetting($db, 'telemetry_install_id', telemetryNovoUuid());
        }
        setSetting($db, 'telemetry_last_attempt_at', '');
        recordAudit($db, 'INFO', 'sistema', 'telemetry.consent_accepted',
            'Telemetria anônima aceita pelo administrador (ping diário, sem URL/IP/dados da base).',
            $actor);
        return;
    }
    setSetting($db, 'telemetry_consent', 'declined');
    setSetting($db, 'telemetry_install_id', '');
    setSetting($db, 'telemetry_last_ping_at', '');
    setSetting($db, 'telemetry_last_attempt_at', '');
    recordAudit($db, 'INFO', 'sistema', 'telemetry.consent_declined',
        'Telemetria anônima recusada/desligada; ID local apagado e nenhum ping será enviado.',
        $actor);
}

/** Host local/privado/sem domínio público (p/ server_kind e endpoint). */
function telemetryHostEhLocal(string $host): bool {
    $host = strtolower(trim(trim($host), '[]'));
    if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost')
        || str_ends_with($host, '.local') || str_ends_with($host, '.lan')
        || str_ends_with($host, '.home') || str_ends_with($host, '.internal')) {
        return true;
    }
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        // IP público de verdade = web; privado/reservado/loopback = local.
        return filter_var($host, FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }
    return !str_contains($host, '.');
}

/**
 * Endpoint efetivo: campo em Administração → config.php
 * ('telemetry_endpoint') → constante TELEMETRY_ENDPOINT_DEFAULT.
 * Vazio em todos = não envia nada.
 */
function telemetryEndpoint(LocalDbAdapter $db, array $cfg): string {
    try {
        $saved = trim(getSetting($db, 'telemetry_endpoint', ''));
    } catch (Throwable $e) {
        $saved = '';
    }
    if ($saved !== '') return $saved;
    $fromCfg = trim((string)($cfg['telemetry_endpoint'] ?? ''));
    if ($fromCfg !== '') return $fromCfg;
    return trim(TELEMETRY_ENDPOINT_DEFAULT);
}

/** Valida o endpoint configurado: HTTPS, exceto host local (teste/LAN). */
function telemetryEndpointValido(string $url): array {
    $url = trim($url);
    if ($url === '') return ['ok' => true, 'url' => ''];
    $parts = parse_url($url);
    if (!$parts || empty($parts['scheme']) || empty($parts['host'])
        || !in_array(strtolower((string)$parts['scheme']), ['http', 'https'], true)) {
        return ['ok' => false, 'error' => 'Endpoint inválido. Use a URL completa do ping, começando com https://'];
    }
    if (strtolower((string)$parts['scheme']) === 'http'
        && !telemetryHostEhLocal((string)$parts['host'])) {
        return ['ok' => false, 'error' => 'Endpoint fora da rede local precisa ser https://'];
    }
    $check = validateSafeUrl($url);
    if (!$check['ok']) return ['ok' => false, 'error' => $check['error']];
    return ['ok' => true, 'url' => $url];
}

function telemetryServerOs(): string {
    return match (PHP_OS_FAMILY) {
        'Windows' => 'windows',
        'Linux' => 'linux',
        default => 'other',
    };
}

/**
 * Aviso único de instalação — nada além disto sai da instalação.
 * painel_id é o ID único do Painel: serve só p/ não contar a
 * mesma instalação duas vezes.
 */
function telemetryBuildPayload(LocalDbAdapter $db): array {
    return [
        'evento' => 'instalacao',
        'painel_id' => painelIdUnico($db),
        'server_os' => telemetryServerOs(),
        'panel_version' => PAINEL_MASTER_VERSION,
    ];
}

/** Já avisou a instalação? (uma vez só, mesmo ligando de novo) */
function telemetryInstalacaoEnviada(LocalDbAdapter $db): bool {
    try {
        return getSetting($db, 'telemetry_instalacao_enviada', '') === '1';
    } catch (Throwable $e) {
        return false;
    }
}

function telemetryDue(LocalDbAdapter $db, array $cfg): bool {
    if (telemetryConsent($db) !== 'accepted') return false;
    if (telemetryInstalacaoEnviada($db)) return false;
    if (telemetryEndpoint($db, $cfg) === '') return false;
    try {
        $lastAttempt = (int)getSetting($db, 'telemetry_last_attempt_at', '0');
    } catch (Throwable $e) {
        return false;
    }
    // Falhou? Tenta de novo depois de 1h, até conseguir uma vez.
    if ($lastAttempt > 0 && time() - $lastAttempt < TELEMETRY_RETRY_INTERVAL_SECONDS) return false;
    return true;
}

/**
 * Envia o aviso único de instalação (timeout curto, falha silenciosa
 * discreto, sem payload/endpoint no log). Sem consentimento ou sem
 * endpoint configurado, não envia nada.
 */
function telemetrySendPing(LocalDbAdapter $db, array $cfg): array {
    if (telemetryConsent($db) !== 'accepted' || telemetryInstalacaoEnviada($db)) {
        return ['sent' => false, 'reason' => 'sem_consentimento'];
    }
    $endpoint = telemetryEndpoint($db, $cfg);
    if ($endpoint === '') {
        return ['sent' => false, 'reason' => 'sem_endpoint'];
    }
    $valid = telemetryEndpointValido($endpoint);
    if (!$valid['ok']) {
        logPainelError('TELEMETRY', 'endpoint configurado inválido; ping não enviado.');
        return ['sent' => false, 'reason' => 'endpoint_invalido'];
    }
    if (!telemetryDue($db, $cfg)) {
        return ['sent' => false, 'reason' => 'aguardando_intervalo'];
    }
    // Marca a tentativa antes de enviar: abas simultâneas não duplicam.
    setSetting($db, 'telemetry_last_attempt_at', (string)time());
    $res = httpJsonRequestMethod('POST', $endpoint, telemetryBuildPayload($db), '',
        TELEMETRY_PING_TIMEOUT_SECONDS);
    if (!empty($res['ok'])) {
        setSetting($db, 'telemetry_instalacao_enviada', '1');
        setSetting($db, 'telemetry_last_ping_at', (string)time());
        return ['sent' => true, 'status' => (int)$res['status']];
    }
    logPainelError('TELEMETRY', 'aviso de instalação não entregue (HTTP ' . (int)($res['status'] ?? 0)
        . '); nova tentativa em até 1h ao abrir o Painel.');
    return ['sent' => false, 'reason' => 'falha_envio', 'status' => (int)($res['status'] ?? 0)];
}

/**
 * Receptor do aviso de instalação. Retorna [status, payload JSON].
 * Sem o módulo privado ativo: 403 e nada gravado. Aceita o formato
 * novo (evento/painel_id/server_os/panel_version) e o antigo (só
 * aproveita sistema e versão; o resto é ignorado, não gravado).
 * Mesma instalação avisando de novo não conta duas vezes.
 * IP e user-agent nunca são lidos nem gravados.
 */
function telemetryHandlePing(LocalDbAdapter $db, string $method, string $rawBody,
                             string $contentType): array {
    if (strtoupper($method) !== 'POST') {
        return [405, ['ok' => false, 'code' => 'METHOD_NOT_ALLOWED',
            'message' => 'Use POST.']];
    }
    if (!telemetryPrivateModuleActive($db)) {
        return [403, ['ok' => false, 'code' => 'TELEMETRY_DISABLED',
            'message' => 'Telemetria não habilitada nesta instalação.']];
    }
    if (!str_starts_with(strtolower(trim($contentType)), 'application/json')) {
        return [415, ['ok' => false, 'code' => 'UNSUPPORTED_MEDIA_TYPE',
            'message' => 'Envie application/json.']];
    }
    if (strlen($rawBody) > TELEMETRY_MAX_BODY_BYTES) {
        return [413, ['ok' => false, 'code' => 'PAYLOAD_TOO_LARGE',
            'message' => 'Payload acima do limite.']];
    }
    $data = json_decode($rawBody, true);
    $invalid = static fn(string $field): array => [422, ['ok' => false,
        'code' => 'VALIDATION', 'message' => 'Campo inválido: ' . $field]];
    if (!is_array($data) || array_is_list($data)) return $invalid('json');
    $allowed = ['evento', 'painel_id', 'install_id', 'panel_version',
        'server_os', 'server_kind', 'php_version', 'modules', 'sent_at'];
    foreach (array_keys($data) as $key) {
        if (!in_array($key, $allowed, true)) return $invalid((string)$key);
    }
    $installId = strtolower(trim((string)($data['painel_id'] ?? $data['install_id'] ?? '')));
    if (!telemetryUuidValido($installId)) return $invalid('painel_id');
    if (!in_array($data['server_os'] ?? '', ['linux', 'windows', 'other'], true)) {
        return $invalid('server_os');
    }
    $panelVersion = (string)($data['panel_version'] ?? '');
    if ($panelVersion !== '' && !preg_match('/^\d{1,3}\.\d{1,3}\.\d{1,3}$/', $panelVersion)) {
        return $invalid('panel_version');
    }

    ensureTelemetrySchema($db);
    $now = gmdate('Y-m-d H:i:s');
    $existing = frenteCDbOne($db,
        'SELECT id FROM ext_telemetry_installs WHERE install_id = ? LIMIT 1',
        's', [$installId]);
    if ($existing) {
        // Já contou: instalação é uma vez só, nada mais é gravado.
        return [200, ['ok' => true, 'ja_registrada' => true]];
    }
    frenteCDbExec($db,
        'INSERT INTO ext_telemetry_installs
            (install_id, first_seen, last_seen, panel_version, server_os,
             server_kind, php_version, modules_json, ping_count,
             rate_window_start, rate_window_count)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, 1)',
        'sssssssss',
        [$installId, $now, $now, $panelVersion, (string)$data['server_os'],
         'web', '', '[]', $now]);
    return [200, ['ok' => true]];
}

/**
 * Só o que o Edgar quer ver no módulo privado: total de
 * instalações e divisão por sistema operacional. Nada de quem usa,
 * atividade, módulos ou lista de instalações.
 */
function telemetryDashboard(LocalDbAdapter $db, int $recentLimit = 20): array {
    ensureTelemetrySchema($db);
    $rows = frenteCDbAll($db,
        'SELECT server_os, COUNT(*) AS total FROM ext_telemetry_installs
         GROUP BY server_os');
    $total = 0;
    $byOs = [];
    foreach ($rows as $row) {
        $n = (int)$row['total'];
        $total += $n;
        $byOs[] = ['server_os' => (string)$row['server_os'], 'count' => $n];
    }
    usort($byOs, static fn(array $a, array $b): int => $b['count'] <=> $a['count']);
    return [
        'generated_at' => gmdate('c'),
        'total' => $total,
        'by_server_os' => $byOs,
    ];
}

/* =====================================================================
 * Passos de validação junto à instalação (licenças/aceitação)
 *
 * Junto ao aviso único de instalação moram os passos de validação
 * do Painel Pro: aceitação de contrato dos módulos MIT e estado das
 * licenças comerciais (lib/licencas.php). Isto NÃO muda a telemetria:
 * o payload continua o mesmo, nada de módulo/licença entra no aviso
 * e sem consentimento nada da telemetria é enviado. A revalidação
 * online de licença é contrato com o emissor (só o token assinado,
 * no máximo 1x/dia), separada do consentimento da telemetria.
 * Contrato: docs/LICENCAS-E-VALIDACAO.md.
 * ===================================================================== */

/** Checklist de validação da instalação p/ tela Licenças/admin. */
function telemetryPassosValidacao(LocalDbAdapter $db): array {
    $consent = telemetryConsent($db);
    $passos = [[
        'id' => 'telemetria_instalacao',
        'ok' => $consent !== '',
        'texto' => $consent === 'accepted'
            ? 'Aviso de instalação aceito (uma vez só, sem dados da empresa).'
            : ($consent === 'declined'
                ? 'Aviso de instalação recusado; nada é enviado.'
                : 'Aviso de instalação ainda não respondido (opcional).'),
    ]];
    if (function_exists('licencaPassosValidacao')) {
        $passos = array_merge($passos, licencaPassosValidacao($db));
    }
    return $passos;
}

/**
 * Vale disparar a chamada em segundo plano ao abrir o Painel?
 * Aviso de instalação devido OU revalidação de licença devida.
 * Cada um respeita a própria regra (consentimento x contrato).
 */
function telemetryValidacaoDevida(LocalDbAdapter $db, array $cfg): bool {
    if (telemetryDue($db, $cfg)) return true;
    return function_exists('licencaRevalidacaoDevida')
        && licencaRevalidacaoDevida($db);
}
