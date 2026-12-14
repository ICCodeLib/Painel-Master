<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: licencas
 * Licenças comerciais de módulos (chave, ativação vinculada a 1
 * servidor, token assinado verificável offline, integridade dos
 * arquivos e registro de aceitação de contrato p/ módulo MIT e
 * licenciado). Contrato completo: docs/LICENCAS-E-VALIDACAO.md.
 *
 * Honestidade: PHP editável não é inquebrável. Quem tem o código e
 * o servidor pode remover qualquer trava local. A força real aqui é
 * o conjunto: backend no Painel Pro (quem emite/revoga), token
 * assinado (Ed25519 via sodium; HMAC só como fallback documentado),
 * ativação vinculada ao servidor e hash dos arquivos do pacote.
 * Módulo MIT continua MIT: aceitação registrada, sem trava de uso.
 *
 * Carregado pelo lib.php via require_once — não acessar diretamente.
 * Licença: MIT (o Core; módulo licenciado declara a dele no manifesto)
 */

/** Carência offline padrão: dias sem revalidar online antes de bloquear. */
const LICENCA_CARENCIA_DIAS_PADRAO = 15;
/** Versão do texto de contrato/aceitação gravada em ext_aceitacoes. */
const LICENCA_CONTRATO_VERSAO = '1';
/** Teto do corpo da rota pública de validação (igual à telemetria). */
const LICENCA_MAX_BODY_BYTES = 16384;

/* =====================================================================
 * Schema (idempotente, padrão do Core: frenteCExecDdl SQLite/MySQLi)
 * ===================================================================== */

function ensureLicencasSchema(LocalDbAdapter $db): void {
    frenteCExecDdl($db, [
        "CREATE TABLE IF NOT EXISTS ext_licencas (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            chave_hash TEXT NOT NULL UNIQUE,
            chave_prefixo TEXT NOT NULL DEFAULT '',
            modulo_slug TEXT NOT NULL,
            modulo_nome TEXT NOT NULL DEFAULT '',
            cliente_nome TEXT NOT NULL DEFAULT '',
            cliente_contato TEXT NOT NULL DEFAULT '',
            titular_nome TEXT NOT NULL DEFAULT '',
            titular_documento TEXT NOT NULL DEFAULT '',
            recursos_json TEXT NOT NULL DEFAULT '[]',
            tipo TEXT NOT NULL DEFAULT 'prazo',
            status TEXT NOT NULL DEFAULT 'ativa',
            origem TEXT NOT NULL DEFAULT 'emitida',
            max_servidores INTEGER NOT NULL DEFAULT 1,
            emitida_em TEXT NOT NULL,
            vence_em TEXT NULL,
            revogada_em TEXT NULL,
            revogada_motivo TEXT NOT NULL DEFAULT '',
            observacao TEXT NOT NULL DEFAULT '',
            criada_por TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE INDEX IF NOT EXISTS idx_licencas_modulo ON ext_licencas(modulo_slug, status)",
        "CREATE TABLE IF NOT EXISTS ext_licenca_ativacoes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            licenca_id INTEGER NOT NULL,
            modulo_slug TEXT NOT NULL,
            fingerprint TEXT NOT NULL,
            painel_id TEXT NOT NULL DEFAULT '',
            host TEXT NOT NULL DEFAULT '',
            status TEXT NOT NULL DEFAULT 'ativa',
            token TEXT NOT NULL DEFAULT '',
            token_alg TEXT NOT NULL DEFAULT '',
            ativada_em TEXT NOT NULL,
            ultima_validacao_em TEXT NULL,
            validada_ate TEXT NULL,
            desativada_em TEXT NULL,
            motivo TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE INDEX IF NOT EXISTS idx_lic_ativ_licenca ON ext_licenca_ativacoes(licenca_id, status)",
        "CREATE INDEX IF NOT EXISTS idx_lic_ativ_fp ON ext_licenca_ativacoes(fingerprint, status)",
        "CREATE TABLE IF NOT EXISTS ext_aceitacoes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            modulo_slug TEXT NOT NULL,
            modulo_versao TEXT NOT NULL DEFAULT '',
            tipo TEXT NOT NULL DEFAULT 'mit',
            contrato_versao TEXT NOT NULL DEFAULT '',
            contrato_hash TEXT NOT NULL,
            licenca_id INTEGER NULL,
            aceito_por_nome TEXT NOT NULL DEFAULT '',
            aceito_por_email TEXT NOT NULL DEFAULT '',
            aceito_por_perfil TEXT NOT NULL DEFAULT '',
            painel_id TEXT NOT NULL DEFAULT '',
            host TEXT NOT NULL DEFAULT '',
            aceito_em TEXT NOT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(modulo_slug, tipo, contrato_hash, aceito_por_email)
        )",
        "CREATE INDEX IF NOT EXISTS idx_aceitacoes_modulo ON ext_aceitacoes(modulo_slug, tipo)",
    ], [
        "CREATE TABLE IF NOT EXISTS ext_licencas (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            chave_hash CHAR(64) NOT NULL,
            chave_prefixo VARCHAR(16) NOT NULL DEFAULT '',
            modulo_slug VARCHAR(120) NOT NULL,
            modulo_nome VARCHAR(180) NOT NULL DEFAULT '',
            cliente_nome VARCHAR(180) NOT NULL DEFAULT '',
            cliente_contato VARCHAR(180) NOT NULL DEFAULT '',
            titular_nome VARCHAR(180) NOT NULL DEFAULT '',
            titular_documento VARCHAR(14) NOT NULL DEFAULT '',
            recursos_json TEXT NOT NULL,
            tipo VARCHAR(16) NOT NULL DEFAULT 'prazo',
            status VARCHAR(16) NOT NULL DEFAULT 'ativa',
            origem VARCHAR(24) NOT NULL DEFAULT 'emitida',
            max_servidores INT NOT NULL DEFAULT 1,
            emitida_em DATETIME NOT NULL,
            vence_em DATETIME NULL,
            revogada_em DATETIME NULL,
            revogada_motivo VARCHAR(255) NOT NULL DEFAULT '',
            observacao VARCHAR(255) NOT NULL DEFAULT '',
            criada_por VARCHAR(180) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_licenca_chave (chave_hash),
            KEY idx_licencas_modulo (modulo_slug, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS ext_licenca_ativacoes (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            licenca_id INT UNSIGNED NOT NULL,
            modulo_slug VARCHAR(120) NOT NULL,
            fingerprint CHAR(64) NOT NULL,
            painel_id VARCHAR(36) NOT NULL DEFAULT '',
            host VARCHAR(190) NOT NULL DEFAULT '',
            status VARCHAR(16) NOT NULL DEFAULT 'ativa',
            token TEXT NOT NULL,
            token_alg VARCHAR(16) NOT NULL DEFAULT '',
            ativada_em DATETIME NOT NULL,
            ultima_validacao_em DATETIME NULL,
            validada_ate DATETIME NULL,
            desativada_em DATETIME NULL,
            motivo VARCHAR(255) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_lic_ativ_licenca (licenca_id, status),
            KEY idx_lic_ativ_fp (fingerprint, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS ext_aceitacoes (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            modulo_slug VARCHAR(120) NOT NULL,
            modulo_versao VARCHAR(32) NOT NULL DEFAULT '',
            tipo VARCHAR(16) NOT NULL DEFAULT 'mit',
            contrato_versao VARCHAR(16) NOT NULL DEFAULT '',
            contrato_hash CHAR(64) NOT NULL,
            licenca_id INT UNSIGNED NULL,
            aceito_por_nome VARCHAR(180) NOT NULL DEFAULT '',
            aceito_por_email VARCHAR(180) NOT NULL DEFAULT '',
            aceito_por_perfil VARCHAR(40) NOT NULL DEFAULT '',
            painel_id VARCHAR(36) NOT NULL DEFAULT '',
            host VARCHAR(190) NOT NULL DEFAULT '',
            aceito_em DATETIME NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_aceitacao (modulo_slug, tipo, contrato_hash, aceito_por_email),
            KEY idx_aceitacoes_modulo (modulo_slug, tipo)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ]);
    // Colunas do Pro/titular em banco já criado (idempotente: erro = já existe).
    foreach (["titular_nome VARCHAR(180) NOT NULL DEFAULT ''",
              "titular_documento VARCHAR(14) NOT NULL DEFAULT ''",
              "recursos_json TEXT NOT NULL DEFAULT '[]'"] as $coluna) {
        try {
            $db->query('ALTER TABLE ext_licencas ADD COLUMN ' . $coluna);
        } catch (Throwable $e) {
        }
    }
}

/* =====================================================================
 * Utilidades (datas UTC no banco, chave, fingerprint, auditoria)
 * ===================================================================== */

function licencaAgoraUtc(?int $agora = null): string {
    return gmdate('Y-m-d H:i:s', $agora ?? time());
}

function licencaTs(?string $dataUtc): ?int {
    $dataUtc = trim((string)$dataUtc);
    if ($dataUtc === '') return null;
    $ts = strtotime($dataUtc . ' UTC');
    return $ts === false ? null : $ts;
}

/** Data p/ tela (America/Sao_Paulo), '' quando vazia/vitalícia. */
function licencaDataBr(?string $dataUtc): string {
    $ts = licencaTs($dataUtc);
    if ($ts === null) return '';
    return (new DateTimeImmutable('@' . $ts))
        ->setTimezone(new DateTimeZone('America/Sao_Paulo'))
        ->format('d/m/Y');
}

function licencaSlugValido(string $slug): bool {
    return (bool)preg_match('/^[a-z0-9][a-z0-9\-_]{1,119}$/', $slug);
}

/**
 * Chave legível PM-XXXX-XXXX-XXXX-XXXX-XXXX (alfabeto sem 0/O/1/I,
 * ~100 bits de entropia). Mostrada UMA vez; no banco só o SHA-256
 * (chave aleatória longa dispensa senha lenta — não é senha humana).
 */
function licencaGerarChaveTexto(): string {
    $alfabeto = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $grupos = [];
    for ($g = 0; $g < 5; $g++) {
        $grupo = '';
        for ($i = 0; $i < 4; $i++) {
            $grupo .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
        }
        $grupos[] = $grupo;
    }
    return 'PM-' . implode('-', $grupos);
}

function licencaNormalizarChave(string $chave): string {
    return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim($chave)) ?? '');
}

function licencaHashChave(string $chave): string {
    return hash('sha256', 'pm-licenca|' . licencaNormalizarChave($chave));
}

/** Prefixo curto p/ suporte identificar a licença sem revelar a chave. */
function licencaPrefixoChave(string $chave): string {
    $n = licencaNormalizarChave($chave);
    return substr($n, 0, 2) . '-' . substr($n, 2, 4);
}

function licencaHostAtual(): string {
    $host = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? '')));
    if ($host === '') $host = strtolower(trim((string)(@gethostname() ?: '')));
    // Porta não faz parte da identidade: trocar porta não é trocar servidor.
    $host = preg_replace('/:\d+$/', '', $host) ?? $host;
    return substr(trim($host, '[]'), 0, 190);
}

/**
 * Identidade do servidor: UUID único do Painel + host. Trocar o
 * domínio ou regenerar o ID do Painel muda o fingerprint e pede
 * transferência (é de propósito: é o vínculo anti-cópia).
 */
function licencaFingerprint(LocalDbAdapter $db, ?string $host = null): string {
    return hash('sha256', 'pm-servidor|' . painelIdUnico($db)
        . '|' . strtolower(trim($host ?? licencaHostAtual())));
}

/** Auditoria sem chave/token: só módulo, cliente e prefixo curto. */
function licencaAuditar(LocalDbAdapter $db, string $nivel, string $acao,
                       string $mensagem, array $actor, array $meta = []): void {
    try {
        recordAudit($db, $nivel, 'licencas', $acao, $mensagem, $actor, $meta);
    } catch (Throwable $e) {
        // Auditoria indisponível (ex.: schema parcial) não trava a licença.
    }
}

function licencaCarenciaDias(LocalDbAdapter $db): int {
    try {
        $dias = (int)getSetting($db, 'licenca_carencia_dias',
            (string)LICENCA_CARENCIA_DIAS_PADRAO);
    } catch (Throwable $e) {
        $dias = LICENCA_CARENCIA_DIAS_PADRAO;
    }
    return max(1, min(90, $dias > 0 ? $dias : LICENCA_CARENCIA_DIAS_PADRAO));
}

/** Módulo do catálogo (ext_modules) ou null; licença do manifesto. */
function licencaModuloCatalogo(LocalDbAdapter $db, string $slug): ?array {
    try {
        return frenteCDbOne($db,
            'SELECT slug, name, display_name, license, version, status
             FROM ext_modules WHERE slug = ? LIMIT 1', 's', [$slug]);
    } catch (Throwable $e) {
        return null;
    }
}

/** MIT (ou vazio) = livre; qualquer outra declaração = licenciado. */
function licencaModuloEhLicenciado(?array $modulo): bool {
    if (!$modulo) return false;
    $lic = strtoupper(trim((string)($modulo['license'] ?? 'MIT')));
    return $lic !== '' && $lic !== 'MIT';
}

/* =====================================================================
 * Token assinado (verificável offline)
 *
 * Formato: pmlic1.<alg>.<payload base64url>.<assinatura base64url>
 * - alg "ed25519" (sodium, preferido): o Painel Pro assina com a
 *   chave secreta; o Painel do cliente guarda só a chave PÚBLICA
 *   (fixada na 1ª ativação) e confere offline — pública não forja.
 * - alg "hs256" (fallback sem sodium): HMAC-SHA256. Quem verifica
 *   precisa do segredo, então o cliente recebe o segredo cifrado
 *   com a app_key dele; admin com banco+app_key consegue forjar.
 *   É só rede de segurança p/ hospedagem sem sodium — documentado
 *   em docs/LICENCAS-E-VALIDACAO.md. Prefira sodium.
 * O segredo do emissor nunca fica puro no banco: cifrado com a
 * app_key (encryptTokenCfg, contexto próprio).
 * ===================================================================== */

function licencaB64Url(string $raw): string {
    return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
}

function licencaB64UrlDecode(string $b64): ?string {
    $raw = base64_decode(strtr($b64, '-_', '+/'), true);
    return $raw === false ? null : $raw;
}

function licencaCfg(?array $cfg): array {
    return $cfg ?? (painelCfgAtual() ?? []);
}

/**
 * Chaves de assinatura DESTE Painel (emissor). Cria na 1ª vez se
 * $criar. Retorna ['alg','publica','segredo'] (segredo só em memória)
 * ou ['erro' => mensagem].
 */
function licencaChavesAssinatura(LocalDbAdapter $db, ?array $cfg = null,
                                 bool $criar = false): array {
    $cfg = licencaCfg($cfg);
    $alg = trim(getSetting($db, 'licenca_sign_alg', ''));
    $publica = trim(getSetting($db, 'licenca_sign_public', ''));
    $segredoEnc = trim(getSetting($db, 'licenca_sign_secret_enc', ''));
    if ($alg !== '' && $segredoEnc !== '') {
        $segredo = decryptTokenCfg($segredoEnc, $cfg, 'licenca-assinatura');
        if ($segredo === '') {
            return ['erro' => 'A chave de assinatura guardada não abre com a app_key atual. '
                . 'Confira o config.php antes de emitir licenças novas.'];
        }
        return ['alg' => $alg, 'publica' => $publica, 'segredo' => $segredo];
    }
    if (!$criar) return ['alg' => '', 'publica' => '', 'segredo' => ''];
    if (trim((string)($cfg['app_key'] ?? '')) === '') {
        return ['erro' => 'Sem app_key no config.php não dá p/ guardar a chave de '
            . 'assinatura com segurança. Abra o Painel uma vez p/ ela ser gerada.'];
    }
    if (function_exists('sodium_crypto_sign_keypair')) {
        $par = sodium_crypto_sign_keypair();
        $alg = 'ed25519';
        $publica = licencaB64Url(sodium_crypto_sign_publickey($par));
        $segredo = licencaB64Url(sodium_crypto_sign_secretkey($par));
    } else {
        $alg = 'hs256';
        $publica = '';
        $segredo = licencaB64Url(random_bytes(32));
    }
    $enc = encryptTokenCfg($segredo, $cfg, 'licenca-assinatura');
    if ($enc === '') return ['erro' => 'Não foi possível cifrar a chave de assinatura.'];
    setSetting($db, 'licenca_sign_alg', $alg);
    setSetting($db, 'licenca_sign_public', $publica);
    setSetting($db, 'licenca_sign_secret_enc', $enc);
    return ['alg' => $alg, 'publica' => $publica, 'segredo' => $segredo];
}

/** Identificação curta da chave pública do emissor (p/ conferir na tela). */
function licencaEmissorIdentificacao(LocalDbAdapter $db): string {
    $publica = trim(getSetting($db, 'licenca_emissor_public', ''))
        ?: trim(getSetting($db, 'licenca_sign_public', ''));
    if ($publica === '') return '';
    return substr(hash('sha256', $publica), 0, 12);
}

/**
 * Assina as claims da ativação. Claims: lic (id), slug, cliente,
 * fp (fingerprint), tipo, vence (ts|null), iat, validado_ate (ts).
 */
function licencaTokenAssinar(LocalDbAdapter $db, array $claims,
                             ?array $cfg = null): array {
    $chaves = licencaChavesAssinatura($db, $cfg, true);
    if (!empty($chaves['erro'])) return ['ok' => false, 'erro' => $chaves['erro']];
    $payload = licencaB64Url((string)json_encode($claims,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $assinado = 'pmlic1.' . $chaves['alg'] . '.' . $payload;
    if ($chaves['alg'] === 'ed25519') {
        $segredo = licencaB64UrlDecode($chaves['segredo']);
        if ($segredo === null || !function_exists('sodium_crypto_sign_detached')) {
            return ['ok' => false, 'erro' => 'sodium indisponível p/ assinar o token.'];
        }
        $sig = sodium_crypto_sign_detached($assinado, $segredo);
    } else {
        $sig = hash_hmac('sha256', $assinado, $chaves['segredo'], true);
    }
    return ['ok' => true, 'alg' => $chaves['alg'],
        'token' => $assinado . '.' . licencaB64Url($sig),
        'publica' => $chaves['publica'],
        // Só no fallback HMAC o cliente precisa do segredo p/ conferir.
        'segredo_hmac' => $chaves['alg'] === 'hs256' ? $chaves['segredo'] : ''];
}

/**
 * Confere o token OFFLINE (sem rede). Retorna claims ou null.
 * ed25519: usa a pública fixada do emissor (ou a própria, quando
 * emissor e cliente são o mesmo Painel). hs256: segredo recebido
 * na ativação, guardado cifrado com a app_key local.
 */
function licencaTokenVerificar(LocalDbAdapter $db, string $token,
                               ?array $cfg = null): ?array {
    $partes = explode('.', trim($token));
    if (count($partes) !== 4 || $partes[0] !== 'pmlic1') return null;
    [, $alg, $payload, $sigB64] = $partes;
    $sig = licencaB64UrlDecode($sigB64);
    $claimsRaw = licencaB64UrlDecode($payload);
    if ($sig === null || $claimsRaw === null) return null;
    $assinado = 'pmlic1.' . $alg . '.' . $payload;
    if ($alg === 'ed25519') {
        if (!function_exists('sodium_crypto_sign_verify_detached')) return null;
        $publicaB64 = trim(getSetting($db, 'licenca_emissor_public', ''))
            ?: trim(getSetting($db, 'licenca_sign_public', ''));
        $publica = $publicaB64 !== '' ? licencaB64UrlDecode($publicaB64) : null;
        if ($publica === null || strlen($publica) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return null;
        }
        try {
            if (!sodium_crypto_sign_verify_detached($sig, $assinado, $publica)) {
                return null;
            }
        } catch (Throwable $e) {
            return null;
        }
    } elseif ($alg === 'hs256') {
        $cfg = licencaCfg($cfg);
        $enc = trim(getSetting($db, 'licenca_emissor_hmac_enc', ''))
            ?: trim(getSetting($db, 'licenca_sign_secret_enc', ''));
        $segredo = $enc !== '' ? decryptTokenCfg($enc, $cfg, 'licenca-assinatura') : '';
        if ($segredo === '') return null;
        if (!hash_equals(hash_hmac('sha256', $assinado, $segredo, true), $sig)) {
            return null;
        }
    } else {
        return null;
    }
    $claims = json_decode($claimsRaw, true);
    return is_array($claims) ? $claims : null;
}

/** Claims padrão de uma ativação (validado_ate = agora + carência). */
function licencaClaims(LocalDbAdapter $db, array $licenca, string $fingerprint,
                       ?int $agora = null): array {
    $agora = $agora ?? time();
    $vence = licencaTs($licenca['vence_em'] ?? null);
    $validadoAte = $agora + licencaCarenciaDias($db) * 86400;
    if ($vence !== null) $validadoAte = min($validadoAte, $vence);
    return [
        'lic' => (int)$licenca['id'],
        'slug' => (string)$licenca['modulo_slug'],
        'cliente' => (string)($licenca['cliente_nome'] ?? ''),
        'fp' => $fingerprint,
        'tipo' => (string)($licenca['tipo'] ?? 'prazo'),
        'recursos' => licencaRecursosSanitizar(
            json_decode((string)($licenca['recursos_json'] ?? '[]'), true) ?: []),
        'titular' => licencaCnpjDigitos((string)($licenca['titular_documento'] ?? '')),
        'vence' => $vence,
        'iat' => $agora,
        'validado_ate' => $validadoAte,
    ];
}

/* =====================================================================
 * Contrato e aceitação (MIT e comercial)
 * ===================================================================== */

function licencaContratoTexto(string $tipo, string $moduloNome = ''): string {
    $nome = $moduloNome !== '' ? $moduloNome : 'este módulo';
    if ($tipo === 'comercial') {
        return "Licença comercial de uso — $nome (versão " . LICENCA_CONTRATO_VERSAO . ").\n"
            . "O uso é permitido somente no servidor ativado, pelo prazo contratado "
            . "(ou de forma vitalícia, quando a licença for vitalícia). É proibido copiar, "
            . "revender, sublicenciar, remover a validação ou alterar os arquivos do módulo; "
            . "arquivo alterado interrompe o funcionamento até a reinstalação do pacote original. "
            . "A transferência p/ outro servidor é feita pelo Painel, liberando o servidor anterior. "
            . "O Painel valida a licença com o emissor e guarda o registro desta aceitação "
            . "(quem aceitou, quando e a versão deste texto).";
    }
    return "Licença MIT — $nome (versão " . LICENCA_CONTRATO_VERSAO . ").\n"
        . "Este módulo é software livre sob a licença MIT: pode usar, copiar, modificar e "
        . "distribuir, mantendo o aviso de copyright e o texto da licença. O software é "
        . "fornecido \"como está\", sem garantia de qualquer tipo. O registro desta aceitação "
        . "guarda quem aceitou, quando e a versão deste texto; ele não limita o uso.";
}

function licencaContratoHash(string $tipo, string $moduloNome = ''): string {
    return hash('sha256', licencaContratoTexto($tipo, $moduloNome));
}

/**
 * Registra a aceitação (idempotente p/ mesma pessoa+texto). Quem,
 * quando, versão do módulo e hash do texto ficam gravados.
 */
function licencaRegistrarAceitacao(LocalDbAdapter $db, string $slug, string $tipo,
                                   array $actor, array $opcoes = []): array {
    ensureLicencasSchema($db);
    $tipo = $tipo === 'comercial' ? 'comercial' : 'mit';
    $modulo = licencaModuloCatalogo($db, $slug);
    $nome = (string)($opcoes['modulo_nome']
        ?? ($modulo['display_name'] ?? $modulo['name'] ?? $slug));
    $hash = licencaContratoHash($tipo, $nome);
    $email = strtolower(trim((string)($actor['email'] ?? '')));
    $existente = frenteCDbOne($db,
        'SELECT * FROM ext_aceitacoes WHERE modulo_slug = ? AND tipo = ?
         AND contrato_hash = ? AND aceito_por_email = ? LIMIT 1',
        'ssss', [$slug, $tipo, $hash, $email]);
    if ($existente) return ['ok' => true, 'aceitacao' => $existente, 'nova' => false];
    frenteCDbExec($db,
        'INSERT INTO ext_aceitacoes (modulo_slug, modulo_versao, tipo,
            contrato_versao, contrato_hash, licenca_id, aceito_por_nome,
            aceito_por_email, aceito_por_perfil, painel_id, host, aceito_em)
         VALUES (?, ?, ?, ?, ?, NULLIF(?, 0), ?, ?, ?, ?, ?, ?)',
        'sssssissssss',
        [$slug, (string)($opcoes['modulo_versao'] ?? $modulo['version'] ?? ''),
         $tipo, LICENCA_CONTRATO_VERSAO, $hash, (int)($opcoes['licenca_id'] ?? 0),
         (string)($actor['name'] ?? ''), $email, (string)($actor['role'] ?? ''),
         painelIdUnico($db), licencaHostAtual(), licencaAgoraUtc()]);
    $linha = frenteCDbOne($db,
        'SELECT * FROM ext_aceitacoes WHERE modulo_slug = ? AND tipo = ?
         AND contrato_hash = ? AND aceito_por_email = ? LIMIT 1',
        'ssss', [$slug, $tipo, $hash, $email]);
    licencaAuditar($db, 'INFO', 'licenca.aceitacao',
        'Aceitação registrada: módulo ' . $slug . ' (' . ($tipo === 'mit' ? 'MIT' : 'comercial')
        . ', contrato v' . LICENCA_CONTRATO_VERSAO . ').', $actor,
        ['modulo' => $slug, 'tipo' => $tipo, 'contrato_hash' => substr($hash, 0, 12)]);
    return ['ok' => true, 'aceitacao' => $linha, 'nova' => true];
}

/** Aceitação mais recente do módulo/tipo (qualquer pessoa) ou null. */
function licencaAceitacaoAtual(LocalDbAdapter $db, string $slug,
                               string $tipo): ?array {
    ensureLicencasSchema($db);
    return frenteCDbOne($db,
        'SELECT * FROM ext_aceitacoes WHERE modulo_slug = ? AND tipo = ?
         ORDER BY id DESC LIMIT 1', 'ss', [$slug, $tipo === 'comercial' ? 'comercial' : 'mit']);
}

function licencaAceitacoesRecentes(LocalDbAdapter $db, int $limite = 30): array {
    ensureLicencasSchema($db);
    return frenteCDbAll($db,
        'SELECT * FROM ext_aceitacoes ORDER BY id DESC LIMIT ?',
        'i', [max(1, min(200, $limite))]);
}

/* =====================================================================
 * Emissão e gestão (Painel Pro / emissor)
 * ===================================================================== */

/**
 * Gera uma licença vinculada a módulo + cliente. A chave aparece
 * UMA vez no retorno ('chave'); no banco fica só o hash.
 * $dados: modulo_slug, modulo_nome, cliente_nome, cliente_contato,
 * tipo ('prazo'|'vitalicia'), dias (prazo) ou vence_em ('Y-m-d'),
 * max_servidores (padrão 1), observacao.
 */
function licencaEmitir(LocalDbAdapter $db, array $dados, array $actor): array {
    ensureLicencasSchema($db);
    $slug = strtolower(trim((string)($dados['modulo_slug'] ?? '')));
    $cliente = trim((string)($dados['cliente_nome'] ?? ''));
    if (!licencaSlugValido($slug)) {
        return ['ok' => false, 'erro' => 'Informe o módulo da licença.'];
    }
    if ($cliente === '') {
        return ['ok' => false, 'erro' => 'Informe o cliente da licença.'];
    }
    $tipo = ($dados['tipo'] ?? 'prazo') === 'vitalicia' ? 'vitalicia' : 'prazo';
    $venceEm = '';
    if ($tipo === 'prazo') {
        $venceData = trim((string)($dados['vence_em'] ?? ''));
        if ($venceData !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $venceData)) {
            $venceEm = $venceData . ' 23:59:59';
        } else {
            $dias = max(1, min(3650, (int)($dados['dias'] ?? 365)));
            $venceEm = licencaAgoraUtc(time() + $dias * 86400);
        }
    }
    $titularDocumento = licencaCnpjDigitos((string)($dados['titular_documento'] ?? ''));
    if ($titularDocumento !== '' && !licencaCnpjValido($titularDocumento)) {
        return ['ok' => false, 'erro' => 'CNPJ do titular inválido. Confira os 14 dígitos.'];
    }
    $recursos = licencaRecursosSanitizar($dados['recursos'] ?? []);
    $modulo = licencaModuloCatalogo($db, $slug);
    $nome = trim((string)($dados['modulo_nome'] ?? ''))
        ?: (string)($modulo['display_name'] ?? $modulo['name'] ?? $slug);
    $chave = licencaGerarChaveTexto();
    frenteCDbExec($db,
        'INSERT INTO ext_licencas (chave_hash, chave_prefixo, modulo_slug,
            modulo_nome, cliente_nome, cliente_contato, titular_nome,
            titular_documento, recursos_json, tipo, status, origem,
            max_servidores, emitida_em, vence_em, observacao, criada_por)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?, \'\'), ?, ?)',
        'sssssssssssissss',
        [licencaHashChave($chave), licencaPrefixoChave($chave), $slug, $nome,
         $cliente, trim((string)($dados['cliente_contato'] ?? '')),
         trim((string)($dados['titular_nome'] ?? '')) ?: $cliente,
         $titularDocumento, (string)json_encode($recursos), $tipo,
         'ativa', 'emitida', max(1, min(50, (int)($dados['max_servidores'] ?? 1))),
         licencaAgoraUtc(), $venceEm,
         substr(trim((string)($dados['observacao'] ?? '')), 0, 255),
         (string)($actor['name'] ?? '')]);
    $licenca = licencaPorId($db, $db->lastInsertId());
    licencaAuditar($db, 'SUCCESS', 'licenca.emitida',
        'Licença gerada: módulo ' . $slug . ', cliente ' . $cliente . ', '
        . ($tipo === 'vitalicia' ? 'vitalícia' : 'vence em ' . licencaDataBr($venceEm))
        . ' (chave ' . licencaPrefixoChave($chave) . '…).', $actor,
        ['modulo' => $slug, 'cliente' => $cliente, 'tipo' => $tipo]);
    return ['ok' => true, 'chave' => $chave, 'licenca' => $licenca];
}

function licencaPorId(LocalDbAdapter $db, int $id): ?array {
    ensureLicencasSchema($db);
    return frenteCDbOne($db, 'SELECT * FROM ext_licencas WHERE id = ? LIMIT 1',
        'i', [$id]);
}

function licencaPorChave(LocalDbAdapter $db, string $chave): ?array {
    ensureLicencasSchema($db);
    if (strlen(licencaNormalizarChave($chave)) < 12) return null;
    return frenteCDbOne($db,
        'SELECT * FROM ext_licencas WHERE chave_hash = ? LIMIT 1',
        's', [licencaHashChave($chave)]);
}

/** Licenças com ativações ativas resumidas (p/ tela, recentes no topo). */
function licencaListar(LocalDbAdapter $db, int $limite = 200): array {
    ensureLicencasSchema($db);
    $licencas = frenteCDbAll($db,
        'SELECT * FROM ext_licencas ORDER BY id DESC LIMIT ?',
        'i', [max(1, min(500, $limite))]);
    foreach ($licencas as &$lic) {
        $lic['ativacoes'] = frenteCDbAll($db,
            'SELECT * FROM ext_licenca_ativacoes WHERE licenca_id = ?
             ORDER BY id DESC LIMIT 10', 'i', [(int)$lic['id']]);
        $lic['estado'] = licencaEstadoResumo($lic);
    }
    unset($lic);
    return $licencas;
}

/** Estado derivado p/ tela/gate: ativa|vencida|revogada. */
function licencaEstadoResumo(array $licenca, ?int $agora = null): string {
    if ((string)($licenca['status'] ?? '') === 'revogada') return 'revogada';
    $vence = licencaTs($licenca['vence_em'] ?? null);
    if ($vence !== null && $vence < ($agora ?? time())) return 'vencida';
    return 'ativa';
}

function licencaAtivacoesAtivas(LocalDbAdapter $db, int $licencaId): array {
    ensureLicencasSchema($db);
    return frenteCDbAll($db,
        "SELECT * FROM ext_licenca_ativacoes
         WHERE licenca_id = ? AND status = 'ativa' ORDER BY id ASC",
        'i', [$licencaId]);
}

/**
 * Ativa a licença NESTE servidor (ou no fingerprint informado, p/
 * rota do Painel Pro). Regra central: 1 servidor por licença
 * (max_servidores); 2º servidor é recusado com mensagem curta.
 * Reativar no mesmo servidor renova o token (idempotente).
 * $opcoes: fingerprint, painel_id, host, slug (confere vínculo),
 * cfg, agora.
 */
function licencaAtivarLocal(LocalDbAdapter $db, array $licenca, array $actor,
                            array $opcoes = []): array {
    ensureLicencasSchema($db);
    $agora = (int)($opcoes['agora'] ?? time());
    $slugPedido = strtolower(trim((string)($opcoes['slug'] ?? '')));
    if ($slugPedido !== '' && $slugPedido !== (string)$licenca['modulo_slug']) {
        return ['ok' => false, 'codigo' => 'modulo_diferente',
            'erro' => 'Esta chave é de outro módulo. Confira a chave e o módulo.'];
    }
    $estado = licencaEstadoResumo($licenca, $agora);
    if ($estado === 'revogada') {
        return ['ok' => false, 'codigo' => 'revogada',
            'erro' => 'Licença revogada. Fale com quem vendeu o módulo.'];
    }
    if ($estado === 'vencida') {
        return ['ok' => false, 'codigo' => 'vencida',
            'erro' => 'Licença vencida em ' . licencaDataBr($licenca['vence_em'] ?? null)
                . '. Renove p/ continuar usando.'];
    }
    // Titular x certificado A1: certificado de outra empresa não
    // ativa licença vinculada a este titular (e vice-versa).
    if (empty($opcoes['ignorar_certificado_local'])) {
        $titularCheck = licencaTitularConfere($db, $licenca, $opcoes);
        if (!$titularCheck['ok']) {
            return ['ok' => false, 'codigo' => $titularCheck['codigo'],
                'erro' => $titularCheck['mensagem']];
        }
    }
    $host = substr(strtolower(trim((string)($opcoes['host'] ?? licencaHostAtual()))), 0, 190);
    $painelId = strtolower(trim((string)($opcoes['painel_id'] ?? painelIdUnico($db))));
    $fingerprint = strtolower(trim((string)($opcoes['fingerprint'] ?? '')));
    if (!preg_match('/^[0-9a-f]{64}$/', $fingerprint)) {
        $fingerprint = hash('sha256', 'pm-servidor|' . $painelId . '|' . $host);
    }
    $ativas = licencaAtivacoesAtivas($db, (int)$licenca['id']);
    $mesmoServidor = null;
    foreach ($ativas as $ativ) {
        if (hash_equals((string)$ativ['fingerprint'], $fingerprint)) {
            $mesmoServidor = $ativ;
            break;
        }
    }
    if (!$mesmoServidor && count($ativas) >= max(1, (int)$licenca['max_servidores'])) {
        licencaAuditar($db, 'WARN', 'licenca.ativacao_recusada',
            'Ativação recusada: licença do módulo ' . $licenca['modulo_slug']
            . ' (cliente ' . $licenca['cliente_nome'] . ') já está em outro servidor.',
            $actor, ['modulo' => (string)$licenca['modulo_slug']]);
        return ['ok' => false, 'codigo' => 'outro_servidor',
            'erro' => 'Esta licença já está ativada em outro servidor. '
                . 'Libere a transferência no Painel de origem ou fale com quem vendeu.'];
    }
    $claims = licencaClaims($db, $licenca, $fingerprint, $agora);
    $assinado = licencaTokenAssinar($db, $claims, $opcoes['cfg'] ?? null);
    if (empty($assinado['ok'])) {
        return ['ok' => false, 'codigo' => 'assinatura',
            'erro' => (string)($assinado['erro'] ?? 'Falha ao assinar o token.')];
    }
    $validadaAte = licencaAgoraUtc((int)$claims['validado_ate']);
    if ($mesmoServidor) {
        frenteCDbExec($db,
            'UPDATE ext_licenca_ativacoes SET token = ?, token_alg = ?,
                painel_id = ?, host = ?, ultima_validacao_em = ?,
                validada_ate = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?',
            'ssssssi',
            [$assinado['token'], $assinado['alg'], $painelId, $host,
             licencaAgoraUtc($agora), $validadaAte, (int)$mesmoServidor['id']]);
        $ativacaoId = (int)$mesmoServidor['id'];
    } else {
        frenteCDbExec($db,
            'INSERT INTO ext_licenca_ativacoes (licenca_id, modulo_slug,
                fingerprint, painel_id, host, status, token, token_alg,
                ativada_em, ultima_validacao_em, validada_ate)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            'issssssssss',
            [(int)$licenca['id'], (string)$licenca['modulo_slug'], $fingerprint,
             $painelId, $host, 'ativa', $assinado['token'], $assinado['alg'],
             licencaAgoraUtc($agora), licencaAgoraUtc($agora), $validadaAte]);
        $ativacaoId = $db->lastInsertId();
    }
    licencaAuditar($db, 'SUCCESS', 'licenca.ativada',
        'Licença ativada: módulo ' . $licenca['modulo_slug'] . ', cliente '
        . $licenca['cliente_nome'] . ', servidor ' . ($host !== '' ? $host : 'local') . '.',
        $actor, ['modulo' => (string)$licenca['modulo_slug'],
                 'cliente' => (string)$licenca['cliente_nome']]);
    $ativacao = frenteCDbOne($db,
        'SELECT * FROM ext_licenca_ativacoes WHERE id = ? LIMIT 1', 'i', [$ativacaoId]);
    return ['ok' => true, 'licenca' => $licenca, 'ativacao' => $ativacao,
        'token' => $assinado['token'], 'alg' => $assinado['alg'],
        'publica' => $assinado['publica'], 'segredo_hmac' => $assinado['segredo_hmac'],
        'claims' => $claims];
}

/** Libera o(s) servidor(es) atual(is) p/ ativar em outro (transferência). */
function licencaTransferir(LocalDbAdapter $db, int $licencaId, array $actor,
                           string $motivo = ''): array {
    ensureLicencasSchema($db);
    $licenca = licencaPorId($db, $licencaId);
    if (!$licenca) return ['ok' => false, 'erro' => 'Licença não encontrada.'];
    $ativas = licencaAtivacoesAtivas($db, $licencaId);
    frenteCDbExec($db,
        "UPDATE ext_licenca_ativacoes SET status = 'transferida',
            desativada_em = ?, motivo = ?, updated_at = CURRENT_TIMESTAMP
         WHERE licenca_id = ? AND status = 'ativa'",
        'ssi', [licencaAgoraUtc(), substr($motivo, 0, 255), $licencaId]);
    licencaAuditar($db, 'WARN', 'licenca.transferencia_liberada',
        'Transferência liberada: módulo ' . $licenca['modulo_slug'] . ', cliente '
        . $licenca['cliente_nome'] . ' (' . count($ativas) . ' servidor(es) liberado(s)).',
        $actor, ['modulo' => (string)$licenca['modulo_slug']]);
    return ['ok' => true, 'liberadas' => count($ativas),
        'mensagem' => 'Servidor liberado. Agora a mesma chave ativa no servidor novo.'];
}

function licencaRevogar(LocalDbAdapter $db, int $licencaId, array $actor,
                        string $motivo = ''): array {
    ensureLicencasSchema($db);
    $licenca = licencaPorId($db, $licencaId);
    if (!$licenca) return ['ok' => false, 'erro' => 'Licença não encontrada.'];
    frenteCDbExec($db,
        "UPDATE ext_licencas SET status = 'revogada', revogada_em = ?,
            revogada_motivo = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?",
        'ssi', [licencaAgoraUtc(), substr($motivo, 0, 255), $licencaId]);
    frenteCDbExec($db,
        "UPDATE ext_licenca_ativacoes SET status = 'revogada',
            desativada_em = ?, motivo = ?, updated_at = CURRENT_TIMESTAMP
         WHERE licenca_id = ? AND status = 'ativa'",
        'ssi', [licencaAgoraUtc(), substr($motivo, 0, 255), $licencaId]);
    licencaAuditar($db, 'WARN', 'licenca.revogada',
        'Licença revogada: módulo ' . $licenca['modulo_slug'] . ', cliente '
        . $licenca['cliente_nome'] . ($motivo !== '' ? ' — ' . $motivo : '') . '.',
        $actor, ['modulo' => (string)$licenca['modulo_slug']]);
    return ['ok' => true, 'mensagem' => 'Licença revogada. O módulo para na próxima validação.'];
}

/**
 * Renova o prazo (soma dias a partir do maior entre hoje e o
 * vencimento atual) e reemite o token das ativações ativas quando
 * este Painel é o emissor. Vitalícia não renova.
 */
function licencaRenovar(LocalDbAdapter $db, int $licencaId, int $dias,
                        array $actor, ?array $cfg = null): array {
    ensureLicencasSchema($db);
    $licenca = licencaPorId($db, $licencaId);
    if (!$licenca) return ['ok' => false, 'erro' => 'Licença não encontrada.'];
    if ((string)$licenca['tipo'] === 'vitalicia') {
        return ['ok' => false, 'erro' => 'Licença vitalícia não precisa renovar.'];
    }
    if ((string)$licenca['status'] === 'revogada') {
        return ['ok' => false, 'erro' => 'Licença revogada não renova. Gere uma nova.'];
    }
    $dias = max(1, min(3650, $dias));
    $base = max(time(), licencaTs($licenca['vence_em'] ?? null) ?? 0);
    $novoVence = licencaAgoraUtc($base + $dias * 86400);
    frenteCDbExec($db,
        'UPDATE ext_licencas SET vence_em = ?, updated_at = CURRENT_TIMESTAMP
         WHERE id = ?', 'si', [$novoVence, $licencaId]);
    $licenca = licencaPorId($db, $licencaId);
    // Token novo p/ quem já está ativado aqui (emissor local).
    foreach (licencaAtivacoesAtivas($db, $licencaId) as $ativ) {
        $claims = licencaClaims($db, $licenca, (string)$ativ['fingerprint']);
        $assinado = licencaTokenAssinar($db, $claims, $cfg);
        if (!empty($assinado['ok'])) {
            frenteCDbExec($db,
                'UPDATE ext_licenca_ativacoes SET token = ?, token_alg = ?,
                    ultima_validacao_em = ?, validada_ate = ?,
                    updated_at = CURRENT_TIMESTAMP WHERE id = ?',
                'ssssi', [$assinado['token'], $assinado['alg'], licencaAgoraUtc(),
                    licencaAgoraUtc((int)$claims['validado_ate']), (int)$ativ['id']]);
        }
    }
    licencaAuditar($db, 'SUCCESS', 'licenca.renovada',
        'Licença renovada: módulo ' . $licenca['modulo_slug'] . ', cliente '
        . $licenca['cliente_nome'] . ', novo vencimento '
        . licencaDataBr($novoVence) . '.', $actor,
        ['modulo' => (string)$licenca['modulo_slug']]);
    return ['ok' => true, 'licenca' => $licenca,
        'mensagem' => 'Renovada até ' . licencaDataBr($novoVence) . '.'];
}

/* =====================================================================
 * Integridade dos arquivos do pacote (editou = bloqueia)
 *
 * Registro: setting licenca_integridade_<slug> com SHA-256 de cada
 * arquivo (caminho relativo => hash), versão e quando foi registrado.
 * Fonte padrão: storage/modules/<slug>.zip (pacote importado).
 * Gate pode passar 'caminho_arquivos' (pasta ou .zip) p/ conferir
 * os arquivos onde o módulo realmente roda (ex.: pasta na base).
 * Arquivos de dados/cache devem ficar fora do pacote conferido.
 * ===================================================================== */

function licencaPacotePadrao(string $slug): string {
    $safe = preg_replace('/[^a-z0-9\-_]/', '', strtolower($slug)) ?? '';
    return dirname(__DIR__) . '/storage/modules/' . $safe . '.zip';
}

/** Mapa caminho relativo => sha256 de uma pasta ou .zip. */
function licencaHashesArquivos(string $caminho): array {
    $hashes = [];
    if (is_dir($caminho)) {
        $base = rtrim($caminho, DIRECTORY_SEPARATOR);
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
            $base, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (!$file->isFile()) continue;
            $rel = str_replace(DIRECTORY_SEPARATOR, '/',
                substr($file->getPathname(), strlen($base) + 1));
            $hash = @hash_file('sha256', $file->getPathname());
            if ($hash !== false) $hashes[$rel] = $hash;
        }
    } elseif (is_file($caminho) && class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($caminho) === true) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $nome = (string)$zip->getNameIndex($i);
                if ($nome === '' || str_ends_with($nome, '/')) continue;
                $conteudo = $zip->getFromIndex($i);
                if ($conteudo !== false) {
                    $hashes[str_replace('\\', '/', $nome)] = hash('sha256', $conteudo);
                }
            }
            $zip->close();
        }
    }
    ksort($hashes);
    return $hashes;
}

/**
 * Registra a conferência dos arquivos (na ativação, na importação
 * ou pelo botão na tela). Registrar de novo substitui: só admin,
 * auditado — é o "aceito este pacote como original".
 */
function licencaRegistrarIntegridade(LocalDbAdapter $db, string $slug,
                                     array $actor, ?string $caminho = null): array {
    ensureLicencasSchema($db);
    $caminho = $caminho ?? licencaPacotePadrao($slug);
    $hashes = licencaHashesArquivos($caminho);
    if ($hashes === []) {
        return ['ok' => false, 'erro' => 'Pacote do módulo não encontrado p/ conferir '
            . 'os arquivos. Reimporte o módulo e tente de novo.'];
    }
    $modulo = licencaModuloCatalogo($db, $slug);
    $registro = [
        'versao' => (string)($modulo['version'] ?? ''),
        'registrado_em' => licencaAgoraUtc(),
        'arquivos' => $hashes,
    ];
    setSetting($db, 'licenca_integridade_' . $slug,
        (string)json_encode($registro, JSON_UNESCAPED_SLASHES));
    licencaAuditar($db, 'INFO', 'licenca.integridade_registrada',
        'Conferência de arquivos registrada: módulo ' . $slug . ' ('
        . count($hashes) . ' arquivo(s)'
        . ($registro['versao'] !== '' ? ', versão ' . $registro['versao'] : '') . ').',
        $actor, ['modulo' => $slug]);
    return ['ok' => true, 'arquivos' => count($hashes), 'registro' => $registro];
}

function licencaIntegridadeRegistro(LocalDbAdapter $db, string $slug): ?array {
    try {
        $raw = getSetting($db, 'licenca_integridade_' . $slug, '');
    } catch (Throwable $e) {
        return null;
    }
    $registro = $raw !== '' ? json_decode($raw, true) : null;
    return is_array($registro) && is_array($registro['arquivos'] ?? null)
        ? $registro : null;
}

/**
 * Confere os arquivos atuais contra o registro.
 * estado: ok | alterado | nao_registrada | sem_pacote
 */
function licencaVerificarIntegridade(LocalDbAdapter $db, string $slug,
                                     ?string $caminho = null): array {
    $registro = licencaIntegridadeRegistro($db, $slug);
    if (!$registro) {
        return ['ok' => false, 'estado' => 'nao_registrada', 'alterados' => [],
            'mensagem' => 'Conferência dos arquivos ainda não registrada. '
                . 'Reimporte o módulo ou registre em Licenças.'];
    }
    $caminho = $caminho ?? licencaPacotePadrao($slug);
    $atuais = licencaHashesArquivos($caminho);
    if ($atuais === []) {
        return ['ok' => false, 'estado' => 'sem_pacote', 'alterados' => [],
            'mensagem' => 'Pacote do módulo não encontrado. Reimporte o módulo.'];
    }
    $alterados = [];
    foreach ((array)$registro['arquivos'] as $rel => $hash) {
        if (!isset($atuais[$rel]) || !hash_equals((string)$hash, $atuais[$rel])) {
            $alterados[] = (string)$rel;
        }
    }
    foreach ($atuais as $rel => $hash) {
        if (!isset($registro['arquivos'][$rel])) $alterados[] = (string)$rel;
    }
    if ($alterados !== []) {
        return ['ok' => false, 'estado' => 'alterado', 'alterados' => $alterados,
            'mensagem' => 'Arquivo do módulo foi alterado. '
                . 'Reinstale o pacote original p/ voltar a usar.'];
    }
    return ['ok' => true, 'estado' => 'ok', 'alterados' => [], 'mensagem' => ''];
}

/* =====================================================================
 * Gate público
 *
 *   if (!licencaModuloValida($db, 'mapos-exemplo')) { ...bloqueia... }
 *   $estado = licencaModuloEstado($db, 'mapos-exemplo');
 *   // $estado['mensagem'] é curta e pronta p/ mostrar ao usuário.
 *
 * MIT: sempre válido (aceitação é registro, não trava).
 * Licenciado: exige licença ativa neste servidor, dentro do prazo,
 * token íntegro, dentro da carência offline e arquivos sem edição.
 * $opcoes: caminho_arquivos, fingerprint, host, cfg, agora.
 * ===================================================================== */

function licencaModuloEstado(LocalDbAdapter $db, string $slug,
                             array $opcoes = []): array {
    ensureLicencasSchema($db);
    $agora = (int)($opcoes['agora'] ?? time());
    $modulo = licencaModuloCatalogo($db, $slug);
    if (!licencaModuloEhLicenciado($modulo)) {
        $aceitacao = licencaAceitacaoAtual($db, $slug, 'mit');
        return ['ok' => true, 'licenciado' => false, 'codigo' => 'mit',
            'mensagem' => '', 'aceitacao_registrada' => $aceitacao !== null,
            'aceitacao' => $aceitacao];
    }
    $falha = static fn(string $codigo, string $mensagem, array $extra = []): array =>
        array_merge(['ok' => false, 'licenciado' => true, 'codigo' => $codigo,
            'mensagem' => $mensagem], $extra);

    $fingerprint = strtolower(trim((string)($opcoes['fingerprint'] ?? '')));
    if (!preg_match('/^[0-9a-f]{64}$/', $fingerprint)) {
        $fingerprint = licencaFingerprint($db, $opcoes['host'] ?? null);
    }
    $ativacao = frenteCDbOne($db,
        "SELECT a.*, l.cliente_nome, l.tipo, l.status AS licenca_status,
                l.vence_em, l.max_servidores
         FROM ext_licenca_ativacoes a
         JOIN ext_licencas l ON l.id = a.licenca_id
         WHERE a.modulo_slug = ? AND a.fingerprint = ? AND a.status = 'ativa'
         ORDER BY a.id DESC LIMIT 1",
        'ss', [$slug, $fingerprint]);
    if (!$ativacao) {
        // Revogada aqui? Mensagem certa em vez de "sem ativação".
        $revogada = frenteCDbOne($db,
            "SELECT l.id FROM ext_licencas l
             JOIN ext_licenca_ativacoes a ON a.licenca_id = l.id
             WHERE a.modulo_slug = ? AND a.fingerprint = ?
               AND l.status = 'revogada' LIMIT 1",
            'ss', [$slug, $fingerprint]);
        if ($revogada) {
            return $falha('revogada',
                'Licença revogada. Fale com quem vendeu o módulo.');
        }
        // Existe licença ativa em outro servidor? Mensagem ajuda o suporte.
        $outro = frenteCDbOne($db,
            "SELECT a.id FROM ext_licenca_ativacoes a
             JOIN ext_licencas l ON l.id = a.licenca_id
             WHERE a.modulo_slug = ? AND a.status = 'ativa'
               AND l.status = 'ativa' LIMIT 1", 's', [$slug]);
        return $falha($outro ? 'outro_servidor' : 'sem_ativacao',
            $outro
                ? 'Licença ativada em outro servidor. Libere a transferência p/ usar aqui.'
                : 'Módulo licenciado sem ativação neste servidor. Ative a chave em Licenças.');
    }
    if ((string)$ativacao['licenca_status'] === 'revogada') {
        return $falha('revogada', 'Licença revogada. Fale com quem vendeu o módulo.',
            ['ativacao' => $ativacao]);
    }
    $vence = licencaTs($ativacao['vence_em'] ?? null);
    if ($vence !== null && $vence < $agora) {
        return $falha('vencida',
            'Licença vencida em ' . licencaDataBr($ativacao['vence_em'] ?? null)
            . '. Renove p/ continuar usando.', ['ativacao' => $ativacao]);
    }
    $claims = licencaTokenVerificar($db, (string)$ativacao['token'],
        $opcoes['cfg'] ?? null);
    if (!$claims
        || (string)($claims['slug'] ?? '') !== $slug
        || !hash_equals((string)($claims['fp'] ?? ''), $fingerprint)
        || (int)($claims['lic'] ?? 0) !== (int)$ativacao['licenca_id']) {
        return $falha('token_invalido',
            'Validação da licença não confere. Reative a chave em Licenças.',
            ['ativacao' => $ativacao]);
    }
    $claimsVence = $claims['vence'] ?? null;
    if ($claimsVence !== null && (int)$claimsVence < $agora) {
        return $falha('vencida',
            'Licença vencida. Renove e revalide em Licenças.',
            ['ativacao' => $ativacao, 'claims' => $claims]);
    }
    $validadaAte = licencaTs($ativacao['validada_ate'] ?? null)
        ?? (int)($claims['validado_ate'] ?? 0);
    if ($validadaAte > 0 && $validadaAte < $agora) {
        return $falha('carencia',
            'Licença sem validação há mais de ' . licencaCarenciaDias($db)
            . ' dias. Conecte o servidor à internet e revalide em Licenças.',
            ['ativacao' => $ativacao, 'claims' => $claims]);
    }
    $integridade = licencaVerificarIntegridade($db, $slug,
        $opcoes['caminho_arquivos'] ?? null);
    if (!$integridade['ok']) {
        return $falha('integridade_' . $integridade['estado'],
            $integridade['mensagem'],
            ['ativacao' => $ativacao, 'claims' => $claims,
             'integridade' => $integridade]);
    }
    $aceitacao = licencaAceitacaoAtual($db, $slug, 'comercial');
    return ['ok' => true, 'licenciado' => true, 'codigo' => 'ativa',
        'mensagem' => '', 'ativacao' => $ativacao, 'claims' => $claims,
        'integridade' => $integridade,
        'aceitacao_registrada' => $aceitacao !== null,
        'vence_em' => $ativacao['vence_em'] ?? null,
        'validada_ate' => $ativacao['validada_ate'] ?? null];
}

function licencaModuloValida(LocalDbAdapter $db, string $slug,
                             array $opcoes = []): bool {
    try {
        return licencaModuloEstado($db, $slug, $opcoes)['ok'];
    } catch (Throwable $e) {
        // Erro inesperado não libera módulo licenciado calado, mas
        // também não derruba módulo MIT por falha de leitura.
        $modulo = null;
        try { $modulo = licencaModuloCatalogo($db, $slug); } catch (Throwable $e2) {}
        return !licencaModuloEhLicenciado($modulo);
    }
}

/* =====================================================================
 * Ativação pelo cliente + validação online no Painel Pro
 *
 * Endpoint do emissor: setting licenca_endpoint (tela Licenças) ou
 * 'licenca_endpoint' no config.php. HTTPS obrigatório fora da rede
 * local (mesma regra da telemetria). A chave só viaja nessa chamada
 * de ativação; revalidação manda só o token assinado.
 * ===================================================================== */

function licencaEndpoint(LocalDbAdapter $db, ?array $cfg = null): string {
    $cfg = licencaCfg($cfg);
    try {
        $salvo = trim(getSetting($db, 'licenca_endpoint', ''));
    } catch (Throwable $e) {
        $salvo = '';
    }
    if ($salvo !== '') return $salvo;
    return trim((string)($cfg['licenca_endpoint'] ?? ''));
}

function licencaSalvarConfig(LocalDbAdapter $db, string $endpoint,
                             int $carenciaDias, array $actor): array {
    $check = telemetryEndpointValido($endpoint);
    if (!$check['ok']) return ['ok' => false, 'erro' => $check['error']];
    setSetting($db, 'licenca_endpoint', $check['url']);
    setSetting($db, 'licenca_carencia_dias',
        (string)max(1, min(90, $carenciaDias)));
    licencaAuditar($db, 'INFO', 'licenca.config',
        'Configurações de licenças salvas (endereço de validação e carência de '
        . max(1, min(90, $carenciaDias)) . ' dias).', $actor);
    return ['ok' => true, 'mensagem' => 'Configurações de licenças salvas.'];
}

/**
 * Ativa uma chave neste servidor: se a licença foi gerada aqui,
 * ativa local; senão, valida no Painel Pro (endpoint configurado)
 * e guarda o espelho local (sem a chave, só hash) + token.
 * $opcoes: slug, cfg, aceitar_contrato (bool), modulo_versao.
 */
function licencaAtivar(LocalDbAdapter $db, string $chave, array $actor,
                       array $opcoes = []): array {
    ensureLicencasSchema($db);
    $local = licencaPorChave($db, $chave);
    if ($local) {
        $res = licencaAtivarLocal($db, $local, $actor, $opcoes);
        if (!empty($res['ok'])) {
            licencaAposAtivar($db, $res, $actor, $opcoes);
        }
        return $res;
    }
    $endpoint = licencaEndpoint($db, $opcoes['cfg'] ?? null);
    if ($endpoint === '') {
        return ['ok' => false, 'codigo' => 'nao_encontrada',
            'erro' => 'Chave não encontrada neste Painel. Confira a chave ou '
                . 'informe o endereço de validação em Licenças → Configurações.'];
    }
    $valid = telemetryEndpointValido($endpoint);
    if (!$valid['ok']) {
        return ['ok' => false, 'codigo' => 'endpoint',
            'erro' => 'Endereço de validação inválido: ' . $valid['error']];
    }
    $host = licencaHostAtual();
    $resposta = httpJsonRequestMethod('POST', $endpoint, [
        'acao' => 'ativar',
        'chave' => trim($chave),
        'slug' => strtolower(trim((string)($opcoes['slug'] ?? ''))),
        'fingerprint' => licencaFingerprint($db, $host),
        'painel_id' => painelIdUnico($db),
        'host' => $host,
        'titular_documento' => (string)(licencaCertificadoAtual($db)['cnpj'] ?? ''),
    ], '', 10);
    $data = is_array($resposta['data'] ?? null) ? $resposta['data'] : [];
    if (empty($resposta['ok']) || empty($data['ok'])) {
        return ['ok' => false, 'codigo' => (string)($data['codigo'] ?? 'rede'),
            'erro' => (string)($data['message'] ?? $data['erro']
                ?? 'Não foi possível validar a chave agora. Confira a internet e tente de novo.')];
    }
    $res = licencaGravarEspelhoRemoto($db, $chave, $data, $actor, $opcoes);
    if (!empty($res['ok'])) licencaAposAtivar($db, $res, $actor, $opcoes);
    return $res;
}

/** Pós-ativação: aceitação do contrato + registro de integridade. */
function licencaAposAtivar(LocalDbAdapter $db, array $res, array $actor,
                           array $opcoes): void {
    $slug = (string)($res['licenca']['modulo_slug'] ?? '');
    if ($slug === '') return;
    if (!empty($opcoes['aceitar_contrato'])) {
        licencaRegistrarAceitacao($db, $slug, 'comercial', $actor, [
            'licenca_id' => (int)($res['licenca']['id'] ?? 0),
            'modulo_nome' => (string)($res['licenca']['modulo_nome'] ?? $slug),
            'modulo_versao' => (string)($opcoes['modulo_versao'] ?? ''),
        ]);
    }
    // Pacote presente: registra a conferência já na ativação.
    if (!licencaIntegridadeRegistro($db, $slug)
        && is_file(licencaPacotePadrao($slug))) {
        licencaRegistrarIntegridade($db, $slug, $actor);
    }
}

/** Grava licença espelho + ativação vindas do Painel Pro. */
function licencaGravarEspelhoRemoto(LocalDbAdapter $db, string $chave,
                                    array $data, array $actor,
                                    array $opcoes = []): array {
    $remota = is_array($data['licenca'] ?? null) ? $data['licenca'] : [];
    $slug = strtolower(trim((string)($remota['modulo_slug'] ?? '')));
    $token = (string)($data['token'] ?? '');
    if (!licencaSlugValido($slug) || $token === '') {
        return ['ok' => false, 'codigo' => 'resposta',
            'erro' => 'Resposta de validação incompleta. Tente de novo.'];
    }
    // Fixa a chave pública do emissor na 1ª ativação; troca depois
    // só com ação do admin (não aceita troca silenciosa).
    $publica = trim((string)($data['publica'] ?? ''));
    if ($publica !== '') {
        $fixada = trim(getSetting($db, 'licenca_emissor_public', ''));
        if ($fixada !== '' && !hash_equals($fixada, $publica)) {
            return ['ok' => false, 'codigo' => 'emissor',
                'erro' => 'A chave do emissor mudou. Confirme com quem vendeu '
                    . 'antes de ativar (proteção contra servidor falso).'];
        }
        setSetting($db, 'licenca_emissor_public', $publica);
    }
    $segredoHmac = trim((string)($data['segredo_hmac'] ?? ''));
    if ($segredoHmac !== '') {
        $cfg = licencaCfg($opcoes['cfg'] ?? null);
        $enc = encryptTokenCfg($segredoHmac, $cfg, 'licenca-assinatura');
        if ($enc === '') {
            return ['ok' => false, 'codigo' => 'assinatura',
                'erro' => 'Sem app_key p/ guardar a validação. Abra o Painel e tente de novo.'];
        }
        setSetting($db, 'licenca_emissor_hmac_enc', $enc);
    }
    $claims = licencaTokenVerificar($db, $token, $opcoes['cfg'] ?? null);
    if (!$claims || (string)($claims['slug'] ?? '') !== $slug
        || !hash_equals((string)($claims['fp'] ?? ''), licencaFingerprint($db))) {
        return ['ok' => false, 'codigo' => 'token_invalido',
            'erro' => 'O token recebido não confere p/ este servidor. Tente ativar de novo.'];
    }
    $existente = licencaPorChave($db, $chave);
    $venceEm = !empty($remota['vence_em']) ? (string)$remota['vence_em'] : '';
    if ($existente) {
        frenteCDbExec($db,
            "UPDATE ext_licencas SET modulo_slug = ?, modulo_nome = ?,
                cliente_nome = ?, titular_nome = ?, titular_documento = ?,
                recursos_json = ?, tipo = ?, status = 'ativa',
                vence_em = NULLIF(?, ''), updated_at = CURRENT_TIMESTAMP
             WHERE id = ?",
            'ssssssssi', [$slug, (string)($remota['modulo_nome'] ?? $slug),
                (string)($remota['cliente_nome'] ?? ''),
                (string)($remota['titular_nome'] ?? ''),
                licencaCnpjDigitos((string)($remota['titular_documento'] ?? '')),
                (string)json_encode(licencaRecursosSanitizar($remota['recursos'] ?? [])),
                (string)($remota['tipo'] ?? 'prazo'), $venceEm,
                (int)$existente['id']]);
        $licencaId = (int)$existente['id'];
    } else {
        frenteCDbExec($db,
            'INSERT INTO ext_licencas (chave_hash, chave_prefixo, modulo_slug,
                modulo_nome, cliente_nome, titular_nome, titular_documento,
                recursos_json, tipo, status, origem,
                max_servidores, emitida_em, vence_em, criada_por)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, NULLIF(?, \'\'), ?)',
            'ssssssssssssss',
            [licencaHashChave($chave), licencaPrefixoChave($chave), $slug,
             (string)($remota['modulo_nome'] ?? $slug),
             (string)($remota['cliente_nome'] ?? ''),
             (string)($remota['titular_nome'] ?? ''),
             licencaCnpjDigitos((string)($remota['titular_documento'] ?? '')),
             (string)json_encode(licencaRecursosSanitizar($remota['recursos'] ?? [])),
             (string)($remota['tipo'] ?? 'prazo'), 'ativa', 'ativada_remota',
             licencaAgoraUtc(), $venceEm, (string)($actor['name'] ?? '')]);
        $licencaId = $db->lastInsertId();
    }
    $fingerprint = licencaFingerprint($db);
    $validadaAte = licencaAgoraUtc((int)($claims['validado_ate'] ?? time()));
    $ativacao = frenteCDbOne($db,
        "SELECT * FROM ext_licenca_ativacoes WHERE licenca_id = ?
         AND fingerprint = ? AND status = 'ativa' LIMIT 1",
        'is', [$licencaId, $fingerprint]);
    if ($ativacao) {
        frenteCDbExec($db,
            'UPDATE ext_licenca_ativacoes SET token = ?, token_alg = ?,
                ultima_validacao_em = ?, validada_ate = ?,
                updated_at = CURRENT_TIMESTAMP WHERE id = ?',
            'ssssi', [$token, (string)($data['alg'] ?? ''), licencaAgoraUtc(),
                $validadaAte, (int)$ativacao['id']]);
    } else {
        frenteCDbExec($db,
            'INSERT INTO ext_licenca_ativacoes (licenca_id, modulo_slug,
                fingerprint, painel_id, host, status, token, token_alg,
                ativada_em, ultima_validacao_em, validada_ate)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            'issssssssss',
            [$licencaId, $slug, $fingerprint, painelIdUnico($db),
             licencaHostAtual(), 'ativa', $token, (string)($data['alg'] ?? ''),
             licencaAgoraUtc(), licencaAgoraUtc(), $validadaAte]);
    }
    licencaAuditar($db, 'SUCCESS', 'licenca.ativada_remota',
        'Licença validada no emissor e ativada: módulo ' . $slug . ', cliente '
        . (string)($remota['cliente_nome'] ?? '') . '.', $actor,
        ['modulo' => $slug]);
    return ['ok' => true, 'licenca' => licencaPorId($db, $licencaId),
        'token' => $token, 'claims' => $claims];
}

/**
 * Revalida online as licenças ativas deste servidor (renova a
 * carência; revogação/vencimento no emissor refletem aqui).
 * Falha de rede não bloqueia na hora: vale a carência do token.
 * Retorna [slug => resultado].
 */
function licencaRevalidarOnline(LocalDbAdapter $db, ?array $cfg = null,
                                ?string $soSlug = null,
                                bool $forcar = false): array {
    ensureLicencasSchema($db);
    // Sem forçar (botão na tela força), no máximo 1 tentativa/dia:
    // abrir o Painel não vira martelada no emissor.
    if (!$forcar) {
        try {
            $ultima = (int)getSetting($db, 'licenca_ultima_tentativa_revalidacao', '0');
        } catch (Throwable $e) {
            $ultima = 0;
        }
        if ($ultima > 0 && time() - $ultima < 20 * 3600) return [];
    }
    try {
        setSetting($db, 'licenca_ultima_tentativa_revalidacao', (string)time());
    } catch (Throwable $e) {
    }
    $endpoint = licencaEndpoint($db, $cfg);
    $fingerprint = licencaFingerprint($db);
    $sql = "SELECT a.*, l.origem FROM ext_licenca_ativacoes a
            JOIN ext_licencas l ON l.id = a.licenca_id
            WHERE a.fingerprint = ? AND a.status = 'ativa'";
    $params = [$fingerprint];
    $types = 's';
    if ($soSlug !== null && $soSlug !== '') {
        $sql .= ' AND a.modulo_slug = ?';
        $params[] = $soSlug;
        $types .= 's';
    }
    $resultados = [];
    foreach (frenteCDbAll($db, $sql, $types, $params) as $ativ) {
        $slug = (string)$ativ['modulo_slug'];
        if ((string)$ativ['origem'] !== 'ativada_remota' || $endpoint === '') {
            // Emissor é este Painel (ou sem endpoint): revalidação local.
            $licenca = licencaPorId($db, (int)$ativ['licenca_id']);
            if ($licenca && (string)$ativ['origem'] !== 'ativada_remota') {
                $actor = ['name' => 'Sistema', 'email' => '', 'role' => 'sistema'];
                $res = licencaAtivarLocal($db, $licenca, $actor, ['cfg' => $cfg]);
                $resultados[$slug] = ['ok' => !empty($res['ok']),
                    'mensagem' => !empty($res['ok'])
                        ? 'Validação renovada neste Painel.'
                        : (string)($res['erro'] ?? 'Falha ao revalidar.')];
            } else {
                $resultados[$slug] = ['ok' => false,
                    'mensagem' => 'Sem endereço de validação configurado; '
                        . 'vale a carência do token atual.'];
            }
            continue;
        }
        $resposta = httpJsonRequestMethod('POST', $endpoint, [
            'acao' => 'revalidar',
            'token' => (string)$ativ['token'],
            'fingerprint' => $fingerprint,
            'painel_id' => painelIdUnico($db),
            'host' => licencaHostAtual(),
        ], '', 10);
        $data = is_array($resposta['data'] ?? null) ? $resposta['data'] : [];
        if (!empty($resposta['ok']) && !empty($data['ok'])
            && (string)($data['token'] ?? '') !== '') {
            $claims = licencaTokenVerificar($db, (string)$data['token'], $cfg);
            if ($claims) {
                $remota = is_array($data['licenca'] ?? null) ? $data['licenca'] : [];
                frenteCDbExec($db,
                    'UPDATE ext_licenca_ativacoes SET token = ?, token_alg = ?,
                        ultima_validacao_em = ?, validada_ate = ?,
                        updated_at = CURRENT_TIMESTAMP WHERE id = ?',
                    'ssssi', [(string)$data['token'], (string)($data['alg'] ?? ''),
                        licencaAgoraUtc(),
                        licencaAgoraUtc((int)($claims['validado_ate'] ?? time())),
                        (int)$ativ['id']]);
                if (array_key_exists('vence_em', $remota)) {
                    frenteCDbExec($db,
                        "UPDATE ext_licencas SET vence_em = NULLIF(?, ''),
                            updated_at = CURRENT_TIMESTAMP WHERE id = ?",
                        'si', [(string)($remota['vence_em'] ?? ''),
                            (int)$ativ['licenca_id']]);
                }
                $resultados[$slug] = ['ok' => true,
                    'mensagem' => 'Licença revalidada; carência renovada.'];
                continue;
            }
        }
        $codigo = (string)($data['codigo'] ?? '');
        if (in_array($codigo, ['revogada', 'vencida', 'outro_servidor'], true)) {
            // Emissor disse não: reflete aqui (gate bloqueia).
            frenteCDbExec($db,
                "UPDATE ext_licenca_ativacoes SET status = ?,
                    desativada_em = ?, motivo = ?,
                    updated_at = CURRENT_TIMESTAMP WHERE id = ?",
                'sssi', [$codigo === 'revogada' ? 'revogada' : 'transferida',
                    licencaAgoraUtc(), $codigo, (int)$ativ['id']]);
            if ($codigo === 'revogada') {
                frenteCDbExec($db,
                    "UPDATE ext_licencas SET status = 'revogada',
                        revogada_em = ?, updated_at = CURRENT_TIMESTAMP
                     WHERE id = ?",
                    'si', [licencaAgoraUtc(), (int)$ativ['licenca_id']]);
            }
        }
        $resultados[$slug] = ['ok' => false,
            'mensagem' => (string)($data['message'] ?? $data['erro']
                ?? 'Sem resposta do emissor agora; vale a carência do token.')];
    }
    return $resultados;
}

/**
 * Rota pública do Painel Pro (emissor): ativar / revalidar /
 * desativar. Retorna [status HTTP, payload]. Erros genéricos p/
 * não revelar se a chave existe; auditoria sem chave/token.
 * Ligada em index.php?api=licenca&route=validar.
 */
function licencaHandleValidacao(LocalDbAdapter $db, string $method,
                                string $rawBody, string $contentType,
                                ?array $cfg = null): array {
    if (strtoupper($method) !== 'POST') {
        return [405, ['ok' => false, 'code' => 'METHOD_NOT_ALLOWED',
            'message' => 'Use POST.']];
    }
    if (!str_starts_with(strtolower(trim($contentType)), 'application/json')) {
        return [415, ['ok' => false, 'code' => 'UNSUPPORTED_MEDIA_TYPE',
            'message' => 'Envie application/json.']];
    }
    if (strlen($rawBody) > LICENCA_MAX_BODY_BYTES) {
        return [413, ['ok' => false, 'code' => 'PAYLOAD_TOO_LARGE',
            'message' => 'Payload acima do limite.']];
    }
    $data = json_decode($rawBody, true);
    if (!is_array($data) || array_is_list($data)) {
        return [422, ['ok' => false, 'code' => 'VALIDATION',
            'message' => 'JSON inválido.']];
    }
    ensureLicencasSchema($db);
    $actor = ['name' => 'Validação de licença', 'email' => '', 'role' => 'sistema'];
    $acao = (string)($data['acao'] ?? '');
    $fingerprint = strtolower(trim((string)($data['fingerprint'] ?? '')));
    $host = substr(strtolower(trim((string)($data['host'] ?? ''))), 0, 190);
    $painelId = strtolower(trim((string)($data['painel_id'] ?? '')));
    if (!preg_match('/^[0-9a-f]{64}$/', $fingerprint)) {
        return [422, ['ok' => false, 'codigo' => 'fingerprint',
            'message' => 'Identificação do servidor inválida.']];
    }

    if ($acao === 'ativar') {
        $licenca = licencaPorChave($db, (string)($data['chave'] ?? ''));
        if (!$licenca) {
            return [404, ['ok' => false, 'codigo' => 'nao_encontrada',
                'message' => 'Chave não reconhecida. Confira a chave e tente de novo.']];
        }
        $titularLicenca = licencaCnpjDigitos((string)($licenca['titular_documento'] ?? ''));
        $titularCliente = licencaCnpjDigitos((string)($data['titular_documento'] ?? ''));
        if ($titularLicenca !== '' && $titularCliente !== ''
            && !hash_equals($titularLicenca, $titularCliente)) {
            return [409, ['ok' => false, 'codigo' => 'titular_diferente',
                'message' => 'O certificado deste servidor é de outra empresa. '
                    . 'Esta licença é do titular contratado.']];
        }
        $res = licencaAtivarLocal($db, $licenca, $actor, [
            'fingerprint' => $fingerprint, 'host' => $host,
            'painel_id' => $painelId, 'ignorar_certificado_local' => true,
            'slug' => (string)($data['slug'] ?? ''), 'cfg' => $cfg,
        ]);
        if (empty($res['ok'])) {
            return [409, ['ok' => false, 'codigo' => (string)($res['codigo'] ?? 'recusada'),
                'message' => (string)$res['erro']]];
        }
        return [200, licencaPayloadRemoto($res)];
    }

    if ($acao === 'revalidar' || $acao === 'desativar') {
        $claims = licencaTokenVerificar($db, (string)($data['token'] ?? ''), $cfg);
        if (!$claims || !hash_equals((string)($claims['fp'] ?? ''), $fingerprint)) {
            return [401, ['ok' => false, 'codigo' => 'token_invalido',
                'message' => 'Validação não confere p/ este servidor. Reative a chave.']];
        }
        $licenca = licencaPorId($db, (int)($claims['lic'] ?? 0));
        if (!$licenca) {
            return [404, ['ok' => false, 'codigo' => 'nao_encontrada',
                'message' => 'Licença não reconhecida.']];
        }
        $estado = licencaEstadoResumo($licenca);
        if ($estado !== 'ativa') {
            return [409, ['ok' => false, 'codigo' => $estado,
                'message' => $estado === 'revogada'
                    ? 'Licença revogada. Fale com quem vendeu o módulo.'
                    : 'Licença vencida. Renove p/ continuar usando.']];
        }
        $ativaAqui = false;
        foreach (licencaAtivacoesAtivas($db, (int)$licenca['id']) as $ativ) {
            if (hash_equals((string)$ativ['fingerprint'], $fingerprint)) {
                $ativaAqui = true;
                break;
            }
        }
        if (!$ativaAqui) {
            return [409, ['ok' => false, 'codigo' => 'outro_servidor',
                'message' => 'Licença ativada em outro servidor. '
                    . 'Libere a transferência p/ usar aqui.']];
        }
        if ($acao === 'desativar') {
            frenteCDbExec($db,
                "UPDATE ext_licenca_ativacoes SET status = 'transferida',
                    desativada_em = ?, motivo = 'desativada pelo cliente',
                    updated_at = CURRENT_TIMESTAMP
                 WHERE licenca_id = ? AND fingerprint = ? AND status = 'ativa'",
                'sis', [licencaAgoraUtc(), (int)$licenca['id'], $fingerprint]);
            licencaAuditar($db, 'INFO', 'licenca.desativada_cliente',
                'Servidor liberado pelo cliente: módulo ' . $licenca['modulo_slug']
                . ', cliente ' . $licenca['cliente_nome'] . '.', $actor);
            return [200, ['ok' => true,
                'message' => 'Servidor liberado. A chave pode ativar em outro.']];
        }
        $res = licencaAtivarLocal($db, $licenca, $actor, [
            'fingerprint' => $fingerprint, 'host' => $host,
            'painel_id' => $painelId, 'ignorar_certificado_local' => true,
            'cfg' => $cfg,
        ]);
        if (empty($res['ok'])) {
            return [409, ['ok' => false, 'codigo' => (string)($res['codigo'] ?? 'recusada'),
                'message' => (string)$res['erro']]];
        }
        return [200, licencaPayloadRemoto($res)];
    }

    return [422, ['ok' => false, 'codigo' => 'acao',
        'message' => 'Ação de validação desconhecida.']];
}

/** Payload que o emissor devolve ao cliente (sem chave, sem segredo salvo HMAC). */
function licencaPayloadRemoto(array $res): array {
    $licenca = $res['licenca'];
    return [
        'ok' => true,
        'token' => $res['token'],
        'alg' => $res['alg'],
        'publica' => $res['publica'],
        'segredo_hmac' => $res['segredo_hmac'],
        'licenca' => [
            'modulo_slug' => (string)$licenca['modulo_slug'],
            'modulo_nome' => (string)$licenca['modulo_nome'],
            'cliente_nome' => (string)$licenca['cliente_nome'],
            'tipo' => (string)$licenca['tipo'],
            'titular_nome' => (string)($licenca['titular_nome'] ?? ''),
            'titular_documento' => (string)($licenca['titular_documento'] ?? ''),
            'recursos' => licencaRecursosSanitizar(
                json_decode((string)($licenca['recursos_json'] ?? '[]'), true) ?: []),
            'vence_em' => $licenca['vence_em'] ?? null,
        ],
    ];
}

/**
 * Passos de validação desta instalação (junto à telemetria de
 * instalação, sem enviar nada): aceitações MIT pendentes, licenças
 * ativas/vencendo, integridade e carência. P/ tela Licenças e
 * resumo administrativo. Nunca inclui chave/token.
 */
function licencaPassosValidacao(LocalDbAdapter $db): array {
    ensureLicencasSchema($db);
    $passos = [];
    $mitPendentes = [];
    try {
        $modulos = frenteCDbAll($db,
            'SELECT slug, name, display_name, license, version
             FROM ext_modules ORDER BY slug ASC');
    } catch (Throwable $e) {
        $modulos = [];
    }
    foreach ($modulos as $mod) {
        if (licencaModuloEhLicenciado($mod)) continue;
        if (!licencaAceitacaoAtual($db, (string)$mod['slug'], 'mit')) {
            $mitPendentes[] = (string)$mod['slug'];
        }
    }
    $passos[] = ['id' => 'aceitacao_mit',
        'ok' => $mitPendentes === [],
        'texto' => $mitPendentes === []
            ? 'Aceitação MIT registrada p/ os módulos livres instalados.'
            : count($mitPendentes) . ' módulo(s) MIT sem aceitação registrada.',
        'pendentes' => $mitPendentes];

    $licenciados = [];
    foreach ($modulos as $mod) {
        if (!licencaModuloEhLicenciado($mod)) continue;
        $estado = licencaModuloEstado($db, (string)$mod['slug']);
        $licenciados[] = ['slug' => (string)$mod['slug'],
            'ok' => $estado['ok'], 'codigo' => $estado['codigo'],
            'mensagem' => $estado['mensagem']];
    }
    $comProblema = array_filter($licenciados, static fn(array $l): bool => !$l['ok']);
    $passos[] = ['id' => 'licencas_ativas',
        'ok' => $comProblema === [],
        'texto' => $licenciados === []
            ? 'Nenhum módulo licenciado instalado.'
            : ($comProblema === []
                ? count($licenciados) . ' módulo(s) licenciado(s) válido(s) neste servidor.'
                : count($comProblema) . ' módulo(s) licenciado(s) com pendência.'),
        'modulos' => $licenciados];

    $cert = licencaCertificadoAtual($db);
    $pro = licencaRecursoEstado($db, LICENCA_PRO_SLUG);
    $passos[] = ['id' => 'painel_pro',
        'ok' => $pro['ok'] || $pro['codigo'] === 'sem_licenca_pro',
        'texto' => $pro['ok']
            ? 'Recursos Pro ativos p/ o titular'
                . ($cert ? ' (certificado ' . licencaCnpjFormatar((string)$cert['cnpj'])
                    . ', válido até ' . licencaDataBr($cert['valido_ate'] ?? null) . ')' : '')
                . '.'
            : ($pro['codigo'] === 'sem_licenca_pro'
                ? 'Recursos Pro não contratados (mesmo Painel, sem versão separada).'
                : 'Recursos Pro com pendência: ' . $pro['mensagem'])];
    $passos[] = ['id' => 'validacao_online',
        'ok' => licencaEndpoint($db) !== '' || $licenciados === [],
        'texto' => licencaEndpoint($db) !== ''
            ? 'Endereço de validação configurado; carência offline de '
                . licencaCarenciaDias($db) . ' dias.'
            : 'Sem endereço de validação: licenças geradas aqui validam localmente; '
                . 'chave de outro Painel precisa do endereço do emissor.'];
    return $passos;
}

/**
 * Revalidação online está devida? (licença remota ativa, última
 * tentativa há +20h e carência acabando em até 3 dias ou vencida).
 * Usado junto ao aviso de instalação da telemetria — mas é validação
 * de contrato, não telemetria: não depende do consentimento dela e
 * só fala com o emissor da licença, mandando só o token assinado.
 */
function licencaRevalidacaoDevida(LocalDbAdapter $db): bool {
    ensureLicencasSchema($db);
    if (licencaEndpoint($db) === '') return false;
    try {
        $ultima = (int)getSetting($db, 'licenca_ultima_tentativa_revalidacao', '0');
    } catch (Throwable $e) {
        $ultima = 0;
    }
    if ($ultima > 0 && time() - $ultima < 20 * 3600) return false;
    $limite = licencaAgoraUtc(time() + 3 * 86400);
    $row = frenteCDbOne($db,
        "SELECT a.id FROM ext_licenca_ativacoes a
         JOIN ext_licencas l ON l.id = a.licenca_id
         WHERE a.fingerprint = ? AND a.status = 'ativa'
           AND l.origem = 'ativada_remota'
           AND (a.validada_ate IS NULL OR a.validada_ate <= ?)
         LIMIT 1",
        'ss', [licencaFingerprint($db), $limite]);
    return $row !== null;
}

/* =====================================================================
 * Painel Pro no MESMO Core (sem 2 versões)
 *
 * Recurso Pro é feature flag comprada à parte: a licença carrega
 * 'recursos' (ex.: ['painel-pro']) e o titular (CNPJ). O código é
 * um só; sem licença válida neste servidor, o recurso fica desligado:
 *
 *   if (licencaRecursoProValido($db, 'painel-pro')) { ... }
 *
 * Certificado A1 da empresa: só VALIDA titular/validade. Sozinho
 * não ativa nada; de outra empresa, não ativa o Pro desta licença.
 * A chave privada NUNCA sai do servidor nem é guardada: na
 * importação, o .pfx é aberto em memória, lemos só os dados
 * públicos (titular, CNPJ, validade, emissor, impressão digital)
 * e descartamos chave privada, arquivo e senha.
 * ===================================================================== */

/** Slug da licença que liga os recursos Pro em geral. */
const LICENCA_PRO_SLUG = 'painel-pro';
/** Recursos sugeridos p/ tela; outros nomes no mesmo padrão valem. */
const LICENCA_RECURSOS_PRO = ['painel-pro', 'site-pro'];

function licencaCnpjDigitos(string $documento): string {
    return substr(preg_replace('/\D/', '', $documento) ?? '', 0, 14);
}

function licencaCnpjValido(string $documento): bool {
    $cnpj = licencaCnpjDigitos($documento);
    if (strlen($cnpj) !== 14 || preg_match('/^(\d)\1{13}$/', $cnpj)) return false;
    foreach ([12, 13] as $pos) {
        $soma = 0;
        $peso = $pos - 7;
        for ($i = 0; $i < $pos; $i++) {
            $soma += (int)$cnpj[$i] * $peso--;
            if ($peso < 2) $peso = 9;
        }
        $digito = $soma % 11 < 2 ? 0 : 11 - ($soma % 11);
        if ((int)$cnpj[$pos] !== $digito) return false;
    }
    return true;
}

function licencaCnpjFormatar(string $documento): string {
    $c = licencaCnpjDigitos($documento);
    if (strlen($c) !== 14) return $documento;
    return substr($c, 0, 2) . '.' . substr($c, 2, 3) . '.' . substr($c, 5, 3)
        . '/' . substr($c, 8, 4) . '-' . substr($c, 12, 2);
}

/** Lista de recursos (feature flags) limpa: nomes curtos, sem repetir. */
function licencaRecursosSanitizar($recursos): array {
    if (is_string($recursos)) {
        $recursos = preg_split('/[\s,;]+/', $recursos) ?: [];
    }
    $limpos = [];
    foreach ((array)$recursos as $recurso) {
        $recurso = strtolower(trim((string)$recurso));
        if ($recurso === '*' || preg_match('/^[a-z0-9][a-z0-9\-_]{1,60}$/', $recurso)) {
            $limpos[$recurso] = true;
        }
    }
    return array_keys($limpos);
}

function licencaRecursosDaLicenca(array $licenca): array {
    return licencaRecursosSanitizar(
        json_decode((string)($licenca['recursos_json'] ?? '[]'), true) ?: []);
}

/** Dados públicos do certificado importado (sem chave privada) ou null. */
function licencaCertificadoAtual(LocalDbAdapter $db): ?array {
    try {
        $raw = getSetting($db, 'licenca_certificado_json', '');
    } catch (Throwable $e) {
        return null;
    }
    $cert = $raw !== '' ? json_decode($raw, true) : null;
    return is_array($cert) && !empty($cert['cnpj']) ? $cert : null;
}

/** Extraí CNPJ do certificado (CN "EMPRESA:CNPJ", serialNumber ou SAN). */
function licencaCertificadoCnpj(array $info): string {
    $candidatos = [
        (string)($info['subject']['CN'] ?? ''),
        (string)($info['subject']['serialNumber'] ?? ''),
        (string)($info['extensions']['subjectAltName'] ?? ''),
    ];
    foreach ($candidatos as $texto) {
        if (preg_match_all('/\d{14}/', preg_replace('/\D/', ' ', $texto) ?? '', $m)) {
            foreach ($m[0] as $cnpj) {
                if (licencaCnpjValido($cnpj)) return $cnpj;
            }
        }
        $digitos = preg_replace('/\D/', '', $texto) ?? '';
        if (strlen($digitos) >= 14) {
            for ($i = 0; $i + 14 <= strlen($digitos); $i++) {
                $cnpj = substr($digitos, $i, 14);
                if (licencaCnpjValido($cnpj)) return $cnpj;
            }
        }
    }
    return '';
}

/**
 * Importa o certificado A1 (.pfx/.p12) só p/ validar titular e
 * validade. Senha e chave privada são descartadas na hora: ficam
 * gravados apenas titular, CNPJ, validade, emissor e a impressão
 * digital do certificado público.
 */
function licencaCertificadoImportar(LocalDbAdapter $db, string $pfxConteudo,
                                    string $senha, array $actor): array {
    if (!function_exists('openssl_pkcs12_read')) {
        return ['ok' => false, 'erro' => 'Este servidor não tem openssl p/ ler o certificado.'];
    }
    $dados = [];
    if (!@openssl_pkcs12_read($pfxConteudo, $dados, $senha)
        || empty($dados['cert'])) {
        return ['ok' => false, 'erro' => 'Não foi possível abrir o certificado. '
            . 'Confira o arquivo .pfx/.p12 e a senha.'];
    }
    // Daqui em diante só o certificado público interessa.
    unset($dados['pkey'], $pfxConteudo, $senha);
    $info = openssl_x509_parse((string)$dados['cert']);
    if (!is_array($info)) {
        return ['ok' => false, 'erro' => 'Certificado ilegível.'];
    }
    $cnpj = licencaCertificadoCnpj($info);
    if ($cnpj === '') {
        return ['ok' => false, 'erro' => 'Não encontrei o CNPJ da empresa neste '
            . 'certificado. Use o certificado A1 da empresa (e-CNPJ).'];
    }
    $cn = (string)($info['subject']['CN'] ?? '');
    $titular = trim(preg_replace('/[:\-]?\s*\d{14}$/', '', $cn) ?? $cn);
    $cert = [
        'titular' => $titular !== '' ? $titular : $cn,
        'cnpj' => $cnpj,
        'valido_de' => licencaAgoraUtc((int)($info['validFrom_time_t'] ?? 0)),
        'valido_ate' => licencaAgoraUtc((int)($info['validTo_time_t'] ?? 0)),
        'emissor' => (string)($info['issuer']['CN'] ?? $info['issuer']['O'] ?? ''),
        'serie' => (string)($info['serialNumberHex'] ?? $info['serialNumber'] ?? ''),
        'impressao' => (string)openssl_x509_fingerprint((string)$dados['cert'], 'sha256'),
        'importado_em' => licencaAgoraUtc(),
        'importado_por' => (string)($actor['name'] ?? ''),
    ];
    setSetting($db, 'licenca_certificado_json',
        (string)json_encode($cert, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    licencaAuditar($db, 'INFO', 'licenca.certificado_importado',
        'Certificado da empresa importado p/ validação: ' . $cert['titular']
        . ' (' . licencaCnpjFormatar($cnpj) . '), válido até '
        . licencaDataBr($cert['valido_ate'])
        . '. Chave privada não foi guardada.', $actor,
        ['cnpj' => licencaCnpjFormatar($cnpj)]);
    $vencido = licencaTs($cert['valido_ate']) < time();
    return ['ok' => true, 'certificado' => $cert,
        'mensagem' => 'Certificado reconhecido: ' . $cert['titular'] . ' ('
            . licencaCnpjFormatar($cnpj) . '), válido até '
            . licencaDataBr($cert['valido_ate']) . '.'
            . ($vencido ? ' Atenção: ele já venceu; renove o certificado.' : '')
            . ' A chave privada não ficou guardada.'];
}

function licencaCertificadoRemover(LocalDbAdapter $db, array $actor): array {
    $cert = licencaCertificadoAtual($db);
    setSetting($db, 'licenca_certificado_json', '');
    licencaAuditar($db, 'WARN', 'licenca.certificado_removido',
        'Certificado da empresa removido da validação'
        . ($cert ? ' (' . licencaCnpjFormatar((string)$cert['cnpj']) . ')' : '') . '.',
        $actor);
    return ['ok' => true, 'mensagem' => 'Certificado removido.'];
}

/**
 * Exigir certificado p/ recurso Pro com titular? Ligado: sem
 * certificado importado, Pro não libera. Desligado (transição):
 * libera pela licença e avisa que o certificado está pendente;
 * certificado importado de outra empresa/vencido bloqueia sempre.
 */
/**
 * Modo de validação do Pro: 'chave' (agora — chave criada/ativada)
 * ou 'a1' (depois — certificado A1 do titular como validador
 * primário, sem campo de chave). Licença continua existindo nos
 * dois: A1 sozinho nunca ativa Pro de outra empresa. Compras de
 * licença/módulos Pro serão pela PMStore (loja futura).
 */
function licencaProModoValidacao(LocalDbAdapter $db, ?string $valor = null): string {
    if ($valor !== null) {
        $valor = $valor === 'a1' ? 'a1' : 'chave';
        setSetting($db, 'licenca_pro_modo_validacao', $valor);
        licencaProExigirCertificado($db, $valor === 'a1');
        return $valor;
    }
    try {
        return getSetting($db, 'licenca_pro_modo_validacao', 'chave') === 'a1'
            ? 'a1' : 'chave';
    } catch (Throwable $e) { return 'chave'; }
}

function licencaProExigirCertificado(LocalDbAdapter $db, ?bool $valor = null): bool {
    if ($valor !== null) {
        setSetting($db, 'licenca_pro_exigir_certificado', $valor ? '1' : '0');
        return $valor;
    }
    try {
        return getSetting($db, 'licenca_pro_exigir_certificado', '0') === '1';
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Titular da licença x certificado importado.
 * ok=false só quando há divergência real (outra empresa, vencido)
 * ou exigência ligada sem certificado. $opcoes: agora.
 */
function licencaTitularConfere(LocalDbAdapter $db, array $licenca,
                               array $opcoes = []): array {
    $titular = licencaCnpjDigitos((string)($licenca['titular_documento'] ?? ''));
    if ($titular === '') {
        return ['ok' => true, 'codigo' => 'sem_titular', 'mensagem' => ''];
    }
    $cert = licencaCertificadoAtual($db);
    if (!$cert) {
        if (licencaProExigirCertificado($db)) {
            return ['ok' => false, 'codigo' => 'certificado_ausente',
                'mensagem' => 'Importe o certificado A1 da empresa em Licenças '
                    . 'p/ liberar os recursos Pro.'];
        }
        return ['ok' => true, 'codigo' => 'certificado_pendente',
            'mensagem' => 'Certificado da empresa ainda não importado.'];
    }
    if (!hash_equals($titular, licencaCnpjDigitos((string)$cert['cnpj']))) {
        return ['ok' => false, 'codigo' => 'titular_diferente',
            'mensagem' => 'O certificado importado é de outra empresa ('
                . licencaCnpjFormatar((string)$cert['cnpj'])
                . '). Esta licença é do titular '
                . licencaCnpjFormatar($titular) . '.'];
    }
    $agora = (int)($opcoes['agora'] ?? time());
    if ((licencaTs($cert['valido_ate'] ?? null) ?? 0) < $agora) {
        return ['ok' => false, 'codigo' => 'certificado_vencido',
            'mensagem' => 'Certificado da empresa venceu em '
                . licencaDataBr($cert['valido_ate'] ?? null)
                . '. Renove e importe o novo em Licenças.'];
    }
    return ['ok' => true, 'codigo' => 'titular_confere', 'mensagem' => '',
        'certificado' => $cert];
}

/**
 * Estado de um recurso Pro (feature flag) neste servidor: exige
 * licença ativa aqui com o recurso, dentro do prazo/carência, token
 * íntegro e titular conferindo com o certificado. Certificado
 * sozinho, sem licença, nunca libera.
 */
function licencaRecursoEstado(LocalDbAdapter $db, string $recurso,
                              array $opcoes = []): array {
    ensureLicencasSchema($db);
    $recurso = strtolower(trim($recurso));
    $agora = (int)($opcoes['agora'] ?? time());
    $falha = static fn(string $codigo, string $mensagem): array =>
        ['ok' => false, 'recurso' => $recurso, 'codigo' => $codigo,
         'mensagem' => $mensagem];
    $fingerprint = strtolower(trim((string)($opcoes['fingerprint'] ?? '')));
    if (!preg_match('/^[0-9a-f]{64}$/', $fingerprint)) {
        $fingerprint = licencaFingerprint($db, $opcoes['host'] ?? null);
    }
    $candidatas = frenteCDbAll($db,
        "SELECT a.*, l.cliente_nome, l.titular_nome, l.titular_documento,
                l.recursos_json, l.tipo, l.status AS licenca_status, l.vence_em
         FROM ext_licenca_ativacoes a
         JOIN ext_licencas l ON l.id = a.licenca_id
         WHERE a.fingerprint = ? AND a.status = 'ativa'
         ORDER BY a.id DESC",
        's', [$fingerprint]);
    $comRecurso = [];
    foreach ($candidatas as $ativ) {
        $recursos = licencaRecursosDaLicenca($ativ);
        // Painel Pro leva os recursos Pro NOVOS (1.10.7m): quem já
        // tem a licença geral não precisa de licença nova p/ recurso
        // Pro lançado depois (registrado em LICENCA_RECURSOS_PRO,
        // ex.: site-pro). Recurso avulso/fora do registro continua
        // valendo só p/ ele mesmo.
        $proGeral = in_array(LICENCA_PRO_SLUG, $recursos, true)
            || (string)$ativ['modulo_slug'] === LICENCA_PRO_SLUG;
        if (in_array($recurso, $recursos, true) || in_array('*', $recursos, true)
            || ($proGeral && in_array($recurso, LICENCA_RECURSOS_PRO, true))) {
            $comRecurso[] = $ativ;
        }
    }
    if ($comRecurso === []) {
        return $falha('sem_licenca_pro',
            'Recurso Pro não contratado p/ este servidor. '
            . 'O certificado sozinho não ativa; é preciso a licença Pro.');
    }
    $ultimaFalha = null;
    foreach ($comRecurso as $ativ) {
        if ((string)$ativ['licenca_status'] === 'revogada') {
            $ultimaFalha = $falha('revogada', 'Licença Pro revogada. Fale com quem vendeu.');
            continue;
        }
        $vence = licencaTs($ativ['vence_em'] ?? null);
        if ($vence !== null && $vence < $agora) {
            $ultimaFalha = $falha('vencida', 'Licença Pro vencida em '
                . licencaDataBr($ativ['vence_em'] ?? null) . '. Renove p/ continuar.');
            continue;
        }
        $claims = licencaTokenVerificar($db, (string)$ativ['token'],
            $opcoes['cfg'] ?? null);
        if (!$claims || !hash_equals((string)($claims['fp'] ?? ''), $fingerprint)) {
            $ultimaFalha = $falha('token_invalido',
                'Validação da licença Pro não confere. Reative a chave em Licenças.');
            continue;
        }
        $validadaAte = licencaTs($ativ['validada_ate'] ?? null)
            ?? (int)($claims['validado_ate'] ?? 0);
        if ($validadaAte > 0 && $validadaAte < $agora) {
            $ultimaFalha = $falha('carencia',
                'Licença Pro sem validação há mais de ' . licencaCarenciaDias($db)
                . ' dias. Conecte à internet e revalide em Licenças.');
            continue;
        }
        $titular = licencaTitularConfere($db, $ativ, $opcoes);
        if (!$titular['ok']) {
            $ultimaFalha = $falha($titular['codigo'], $titular['mensagem']);
            continue;
        }
        return ['ok' => true, 'recurso' => $recurso, 'codigo' => 'ativo',
            'mensagem' => '', 'ativacao' => $ativ, 'claims' => $claims,
            'certificado_codigo' => $titular['codigo']];
    }
    return $ultimaFalha ?? $falha('sem_licenca_pro', 'Recurso Pro indisponível.');
}

function licencaRecursoProValido(LocalDbAdapter $db, string $recurso,
                                array $opcoes = []): bool {
    try {
        return licencaRecursoEstado($db, $recurso, $opcoes)['ok'];
    } catch (Throwable $e) {
        return false;
    }
}

/** Atalho: recursos Pro em geral estão liberados neste servidor? */
function licencaProAtiva(LocalDbAdapter $db, array $opcoes = []): bool {
    return licencaRecursoProValido($db, LICENCA_PRO_SLUG, $opcoes);
}


/** Modal do Pro: estado óbvio + ativar com chave, sem sair da tela. */
function licencaProModalHtml(LocalDbAdapter $db, string $csrf, bool $isSuperAdmin, ?array $cfg = null): string {
    $estado = licencaRecursoEstado($db, LICENCA_PRO_SLUG, ['cfg' => $cfg]);
    $ativo = !empty($estado['ok']);
    $html = '<div class="modal fade" id="pmProModal" tabindex="-1" '
        . 'aria-labelledby="pmProModalTitulo" aria-hidden="true">'
        . '<div class="modal-dialog"><div class="modal-content">'
        . '<div class="modal-header"><h2 class="modal-title h5" id="pmProModalTitulo">Painel Pro</h2>'
        . '<span class="badge ' . ($ativo ? 'text-bg-success' : 'text-bg-secondary') . ' ms-2">'
        . ($ativo ? 'Pro ativo' : 'Pro desligado') . '</span>'
        . '<button type="button" class="btn-close ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button></div>'
        . '<div class="modal-body">'
        . '<p class="small text-secondary">Recursos Pro: atalhos e gráficos na tela inicial, '
        . 'Site Pro e os demais recursos Pro novos, sem nova licença.</p>';
    if ($ativo) {
        $html .= '<div class="alert alert-success small py-2">Pro ativo neste servidor. '
            . 'Os atalhos e gráficos já estão na tela inicial.</div>';
    } else {
        if (($estado['codigo'] ?? '') !== 'sem_licenca_pro') {
            $html .= '<div class="alert alert-warning small py-2">'
                . h((string)$estado['mensagem']) . '</div>';
        }
        $html .= '<form method="post" class="pm-pro-form">'
            . '<input type="hidden" name="csrf_token" value="' . h($csrf) . '" />'
            . '<label class="form-label small fw-semibold">Tem a chave comprada?</label>'
            . '<input class="form-control form-control-sm font-mono text-uppercase mb-2" name="chave" '
            . 'placeholder="PM-XXXX-XXXX-XXXX-XXXX-XXXX" autocomplete="off" />'
            . '<div class="form-check mb-2"><input class="form-check-input" type="checkbox" '
            . 'name="aceitar_contrato" value="1" id="pmProAceite" />'
            . '<label class="form-check-label small" for="pmProAceite">Li e aceito o contrato de uso.</label></div>'
            . '<button class="btn btn-outline-success btn-sm" type="submit" name="action" '
            . 'value="licenca_pro_ativar_chave">Ativar com a chave</button> '
            . '<a class="btn btn-outline-secondary btn-sm" href="?page=pmstore">Comprar na PM Store</a>'
            . '</form>';
    }
    $html .= '<div class="pm-pro-result mt-3" aria-live="polite"></div></div>'
        . '<div class="modal-footer"><button type="button" class="btn btn-outline-secondary btn-sm" '
        . 'data-bs-dismiss="modal">Fechar</button></div>'
        . '</div></div></div>';
    return $html;
}
