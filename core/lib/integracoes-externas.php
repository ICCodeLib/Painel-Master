<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: integrações externas
 * Módulo Integrações Externas (mapos-integracoes-externas): Google
 * (Gemini + Calendário), Facebook (página), WhatsApp (API oficial
 * Meta, mensagens automáticas) e WooCommerce via
 * WordPress. Só configurações: o módulo não tem menu operacional nem
 * tela própria — aparece apenas em Extras → Config. do Painel
 * (central agrupada, só admin da base), com campos do configSchema
 * (segredos type=secret: cifrados no banco do Painel, mascarados em
 * toda leitura, auditoria sem valor — lib/configuracoes.php) e ações
 * da central (testar conexão, conectar Google, escolher
 * calendário/página, baixar plugin do WordPress, revogar vínculo).
 *
 * Dados transitam pelo Painel, nunca módulo direto: quem chama
 * Google/Facebook/loja é este backend, com o segredo decifrado só no
 * servidor do Painel (moduleConfigSecretValue). Nenhuma rota devolve
 * segredo; estado/teste devolvem só status, mensagem curta pt-BR e
 * próximo passo.
 *
 * Gemini é configuração compartilhada: integracoesGeminiConfig() é a
 * fonte única da chave/modelo p/ qualquer módulo que use IA (ex.:
 * Compras) — não duplicar chave em outro módulo. Se uma frente já
 * tiver gravado a chave no config do Compras, ela é reaproveitada
 * como reserva (sem copiar o valor).
 * Licença: MIT
 */

const INTEGRACOES_EXTERNAS_SLUG = 'mapos-integracoes-externas';

/** Integrações conhecidas: id => [nome, seção na central]. */
function integracoesExternasCatalogo(): array {
    return [
        'gemini' => ['nome' => 'Google Gemini (IA)', 'secao' => 'Google Gemini'],
        'google_calendar' => ['nome' => 'Google Calendário', 'secao' => 'Google Calendário'],
        'facebook' => ['nome' => 'Facebook (página)', 'secao' => 'Facebook'],
        'whatsapp' => ['nome' => 'WhatsApp (API oficial)', 'secao' => 'WhatsApp'],
        'pagamentos_pix' => ['nome' => 'Pagamentos Pix', 'secao' => 'Pagamentos Pix'],
        'woocommerce' => ['nome' => 'WooCommerce (WordPress)', 'secao' => 'WooCommerce'],
    ];
}

function ensureIntegracoesExternasSchema(LocalDbAdapter $db): void {
    frenteCExecDdl($db, [
        "CREATE TABLE IF NOT EXISTS ext_integracoes_estado (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            installation_id INTEGER NOT NULL,
            integracao TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'nunca_testado',
            mensagem TEXT NOT NULL DEFAULT '',
            detalhe_json TEXT NOT NULL DEFAULT '{}',
            testado_em TEXT NULL,
            sincronizado_em TEXT NULL,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(installation_id, integracao)
        )",
        "CREATE TABLE IF NOT EXISTS ext_integracoes_pareamento (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            installation_id INTEGER NOT NULL,
            token_hash TEXT NOT NULL UNIQUE,
            expira_em TEXT NOT NULL,
            usado_em TEXT NULL,
            revogado_em TEXT NULL,
            criado_por TEXT NOT NULL DEFAULT '',
            loja_url TEXT NOT NULL DEFAULT '',
            plugin_versao TEXT NOT NULL DEFAULT '',
            woo_ativo INTEGER NOT NULL DEFAULT 0,
            vinculo_secret_enc TEXT NOT NULL DEFAULT '',
            confirmado_em TEXT NULL,
            ultimo_contato_em TEXT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS ext_integracoes_oauth (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            installation_id INTEGER NOT NULL,
            state_hash TEXT NOT NULL UNIQUE,
            expira_em TEXT NOT NULL,
            usado_em TEXT NULL,
            criado_por TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
    ], [
        "CREATE TABLE IF NOT EXISTS ext_integracoes_estado (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            installation_id INT NOT NULL,
            integracao VARCHAR(40) NOT NULL,
            status VARCHAR(24) NOT NULL DEFAULT 'nunca_testado',
            mensagem VARCHAR(500) NOT NULL DEFAULT '',
            detalhe_json TEXT NOT NULL,
            testado_em DATETIME NULL,
            sincronizado_em DATETIME NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_integracao_estado (installation_id, integracao)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS ext_integracoes_pareamento (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            installation_id INT NOT NULL,
            token_hash VARCHAR(128) NOT NULL,
            expira_em DATETIME NOT NULL,
            usado_em DATETIME NULL,
            revogado_em DATETIME NULL,
            criado_por VARCHAR(180) NOT NULL DEFAULT '',
            loja_url VARCHAR(255) NOT NULL DEFAULT '',
            plugin_versao VARCHAR(40) NOT NULL DEFAULT '',
            woo_ativo TINYINT(1) NOT NULL DEFAULT 0,
            vinculo_secret_enc TEXT NOT NULL,
            confirmado_em DATETIME NULL,
            ultimo_contato_em DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_pareamento_token (token_hash),
            KEY idx_pareamento_inst (installation_id, confirmado_em)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS ext_integracoes_oauth (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            installation_id INT NOT NULL,
            state_hash VARCHAR(128) NOT NULL,
            expira_em DATETIME NOT NULL,
            usado_em DATETIME NULL,
            criado_por VARCHAR(180) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_oauth_state (state_hash)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ]);
}

/* ---------------------------------------------------------------------
 * Configuração (central) — leitura sem segredo + segredo só no servidor
 * ------------------------------------------------------------------- */

/** Valores não-secretos efetivos do módulo (padrão do manifesto). */
function integracoesConfigValores(LocalDbAdapter $db, int $installationId): array {
    $padrao = [
        'gemini_ativo' => false, 'gemini_modelo' => 'gemini-2.5-flash',
        'google_calendar_ativo' => false, 'google_client_id' => '',
        'google_calendar_id' => 'primary', 'google_conta' => '',
        'facebook_ativo' => false, 'facebook_app_id' => '',
        'facebook_page_id' => '', 'facebook_pagina_nome' => '',
        'whatsapp_ativo' => false, 'whatsapp_phone_number_id' => '',
        'whatsapp_numero' => '', 'whatsapp_template_proxima' => '',
        'whatsapp_template_idioma' => 'pt_BR',
        'pix_ativo' => false, 'pix_provedor' => 'chave_manual',
        'pix_chave' => '', 'pix_tipo_chave' => 'aleatoria',
        'pix_nome_recebedor' => '', 'pix_cidade' => '',
        'pix_ambiente' => 'producao',
        'woo_ativo' => false, 'woo_url' => '',
    ];
    try {
        $gravado = moduleConfigStoredValues($db, $installationId, INTEGRACOES_EXTERNAS_SLUG);
    } catch (Throwable $e) {
        return $padrao;
    }
    foreach ($padrao as $k => $v) {
        if (array_key_exists($k, $gravado) && is_scalar($gravado[$k])) {
            $padrao[$k] = is_bool($v) ? !empty($gravado[$k]) : (string)$gravado[$k];
        }
    }
    return $padrao;
}

/** Segredo da central decifrado (só servidor do Painel). */
function integracoesSegredo(LocalDbAdapter $db, array $cfg, int $installationId, string $key): string {
    return moduleConfigSecretValue($db, $cfg, $installationId, INTEGRACOES_EXTERNAS_SLUG, $key);
}

/** Grava valor de config pelo backend (OAuth/escolha): segredo cifra. */
function integracoesConfigGravar(LocalDbAdapter $db, array $cfg, int $installationId,
        string $key, string $value, bool $segredo, string $ator): bool {
    ensureModuleConfigSchema($db);
    $gravado = $value;
    if ($segredo && $value !== '') {
        $gravado = encryptTokenCfg($value, $cfg, 'config:' . INTEGRACOES_EXTERNAS_SLUG . ':' . $key);
        if ($gravado === '') return false;
    }
    $valueJson = json_encode($gravado, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($db->driver === 'sqlite') {
        frenteCDbExec($db,
            'INSERT INTO ext_module_config_values (installation_id, module_slug, config_key, value_json, updated_by, updated_at)
             VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
             ON CONFLICT(installation_id, module_slug, config_key)
             DO UPDATE SET value_json = excluded.value_json, updated_by = excluded.updated_by, updated_at = CURRENT_TIMESTAMP',
            'issss', [$installationId, INTEGRACOES_EXTERNAS_SLUG, $key, $valueJson, $ator]);
    } else {
        frenteCDbExec($db,
            'INSERT INTO ext_module_config_values (installation_id, module_slug, config_key, value_json, updated_by)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE value_json = VALUES(value_json), updated_by = VALUES(updated_by)',
            'issss', [$installationId, INTEGRACOES_EXTERNAS_SLUG, $key, $valueJson, $ator]);
    }
    // Auditoria sem segredo: só "configurado/removido" p/ secret.
    try {
        frenteCDbExec($db,
            'INSERT INTO ext_module_config_audit
             (installation_id, module_slug, config_key, old_value_json, new_value_json, usuario_id, usuario_nome)
             VALUES (?, ?, ?, ?, ?, NULL, ?)',
            'issss', [$installationId, INTEGRACOES_EXTERNAS_SLUG, $key,
                json_encode('[anterior]'),
                json_encode($segredo ? ($value === '' ? '[removido]' : '[configurado]') : $value),
                $ator]);
    } catch (Throwable $e) { /* auditoria acessória */ }
    return true;
}

/**
 * Configuração de IA compartilhada (fonte única): chave + modelo do
 * Gemini p/ qualquer módulo, via Painel. Reserva: chave já gravada
 * no config do Compras por outra frente (não duplica nem copia).
 * Retorna ['ativo'=>bool,'chave'=>string,'modelo'=>string,'origem'=>string]
 * — a chave só existe no servidor; nunca devolver em rota/tela.
 */
function integracoesGeminiConfig(LocalDbAdapter $db, array $cfg, int $installationId): array {
    $valores = integracoesConfigValores($db, $installationId);
    $chave = integracoesSegredo($db, $cfg, $installationId, 'gemini_api_key');
    $origem = $chave !== '' ? INTEGRACOES_EXTERNAS_SLUG : '';
    $ligado = !empty($valores['gemini_ativo']);
    $modelo = trim((string)$valores['gemini_modelo']);
    if ($chave === '') {
        // IA da notinha do Compras (1.8.9m): ia_chave_api/ia_ativa/
        // ia_modelo na central do Compras — reaproveita, sem duplicar.
        foreach (['ia_chave_api', 'gemini_api_key', 'ia_gemini_chave', 'gemini_chave', 'ia_api_key'] as $k) {
            $reserva = moduleConfigSecretValue($db, $cfg, $installationId, 'mapos-compras', $k);
            if ($reserva !== '') { $chave = $reserva; $origem = 'mapos-compras'; break; }
        }
        if ($origem === 'mapos-compras') {
            try {
                $compras = moduleConfigStoredValues($db, $installationId, 'mapos-compras');
                if (!$ligado && !empty($compras['ia_ativa'])) $ligado = true;
                if (trim((string)($compras['ia_modelo'] ?? '')) !== '') {
                    $modelo = trim((string)$compras['ia_modelo']);
                }
            } catch (Throwable $e) { /* valem os valores daqui */ }
        }
    }
    $modelo = $modelo ?: 'gemini-2.5-flash';
    return [
        'ativo' => $ligado && $chave !== '',
        'ligado' => $ligado,
        'chave' => $chave,
        'modelo' => $modelo,
        'origem' => $origem,
    ];
}

/* ---------------------------------------------------------------------
 * HTTP externo (mockável em teste via $GLOBALS['pm_integracoes_http'])
 * ------------------------------------------------------------------- */

/**
 * Chamada HTTP JSON/form p/ serviço externo. Retorna
 * ['status'=>int,'data'=>array|null,'erro'=>string]. Nunca loga
 * cabeçalho/corpo (podem levar segredo). Em teste, um callable em
 * $GLOBALS['pm_integracoes_http'] recebe ($method,$url,$headers,$body)
 * e devolve o mesmo formato — nenhum teste chama rede real.
 */
function integracoesHttp(string $method, string $url, array $headers = [], ?string $body = null): array {
    $mock = $GLOBALS['pm_integracoes_http'] ?? null;
    if (is_callable($mock)) {
        $r = $mock($method, $url, $headers, $body);
        return ['status' => (int)($r['status'] ?? 0),
            'data' => is_array($r['data'] ?? null) ? $r['data'] : null,
            'erro' => (string)($r['erro'] ?? '')];
    }
    $check = validateSafeUrl($url);
    if (!$check['ok']) return ['status' => 0, 'data' => null, 'erro' => (string)$check['error']];
    $headers[] = 'Accept: application/json';
    $headers[] = 'User-Agent: PAINEL-Master/' . PAINEL_MASTER_VERSION;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_FOLLOWLOCATION => false,
        ] + pmCurlTlsOpts(false));
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($raw === false) {
            $cert = pmErroCertificado((int)curl_errno($ch), curl_error($ch));
            return ['status' => $status, 'data' => null,
                'erro' => $cert !== '' ? 'Certificado HTTPS do serviço não confiável/expirado.'
                    : 'Não foi possível conectar ao serviço (rede/DNS).'];
        }
        return ['status' => $status, 'data' => json_decode((string)$raw, true), 'erro' => ''];
    }
    $ctx = stream_context_create(['http' => [
        'method' => strtoupper($method),
        'header' => implode("\r\n", $headers),
        'content' => $body ?? '',
        'timeout' => 15,
        'ignore_errors' => true,
    ]] + pmStreamTlsOpts(false));
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw === false) {
        return ['status' => 0, 'data' => null, 'erro' => 'Não foi possível conectar ao serviço (rede/DNS).'];
    }
    $status = 0;
    foreach ($http_response_header ?? [] as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $mm)) $status = (int)$mm[1];
    }
    return ['status' => $status, 'data' => json_decode($raw, true), 'erro' => ''];
}

/* ---------------------------------------------------------------------
 * Estado por integração (status/teste/sincronização)
 * ------------------------------------------------------------------- */

function integracoesEstadoGravar(LocalDbAdapter $db, int $installationId, string $integracao,
        string $status, string $mensagem, array $detalhe = [], bool $sincronizou = false): void {
    ensureIntegracoesExternasSchema($db);
    $agora = gmdate('Y-m-d H:i:s');
    $detalheJson = json_encode($detalhe, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $existente = frenteCDbOne($db,
        'SELECT sincronizado_em FROM ext_integracoes_estado WHERE installation_id = ? AND integracao = ? LIMIT 1',
        'is', [$installationId, $integracao]);
    $sinc = $sincronizou ? $agora : ($existente['sincronizado_em'] ?? null);
    if ($db->driver === 'sqlite') {
        frenteCDbExec($db,
            'INSERT INTO ext_integracoes_estado
             (installation_id, integracao, status, mensagem, detalhe_json, testado_em, sincronizado_em, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
             ON CONFLICT(installation_id, integracao) DO UPDATE SET
             status = excluded.status, mensagem = excluded.mensagem,
             detalhe_json = excluded.detalhe_json, testado_em = excluded.testado_em,
             sincronizado_em = excluded.sincronizado_em, updated_at = CURRENT_TIMESTAMP',
            'issssss', [$installationId, $integracao, $status, mb_substr($mensagem, 0, 500),
                $detalheJson, $agora, $sinc]);
    } else {
        frenteCDbExec($db,
            'INSERT INTO ext_integracoes_estado
             (installation_id, integracao, status, mensagem, detalhe_json, testado_em, sincronizado_em)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE status = VALUES(status), mensagem = VALUES(mensagem),
             detalhe_json = VALUES(detalhe_json), testado_em = VALUES(testado_em),
             sincronizado_em = VALUES(sincronizado_em)',
            'issssss', [$installationId, $integracao, $status, mb_substr($mensagem, 0, 500),
                $detalheJson, $agora, $sinc]);
    }
}

function integracoesVinculoWoo(LocalDbAdapter $db, int $installationId): ?array {
    ensureIntegracoesExternasSchema($db);
    return frenteCDbOne($db,
        'SELECT id, loja_url, plugin_versao, woo_ativo, confirmado_em, ultimo_contato_em, revogado_em
         FROM ext_integracoes_pareamento
         WHERE installation_id = ? AND confirmado_em IS NOT NULL AND revogado_em IS NULL
         ORDER BY confirmado_em DESC LIMIT 1', 'i', [$installationId]);
}

/** Estado resumido das integrações (sem segredo) p/ central/API. */
function integracoesEstado(LocalDbAdapter $db, array $cfg, int $installationId): array {
    ensureIntegracoesExternasSchema($db);
    $valores = integracoesConfigValores($db, $installationId);
    $gemini = integracoesGeminiConfig($db, $cfg, $installationId);
    $configurado = [
        'gemini' => $gemini['chave'] !== '',
        'google_calendar' => integracoesSegredo($db, $cfg, $installationId, 'google_refresh_token') !== ''
            && trim((string)$valores['google_client_id']) !== '',
        'facebook' => integracoesSegredo($db, $cfg, $installationId, 'facebook_page_token') !== '',
        'whatsapp' => trim((string)$valores['whatsapp_phone_number_id']) !== ''
            && integracoesSegredo($db, $cfg, $installationId, 'whatsapp_token') !== '',
        'pagamentos_pix' => trim((string)$valores['pix_chave']) !== ''
            || integracoesSegredo($db, $cfg, $installationId, 'pix_token') !== '',
        'woocommerce' => trim((string)$valores['woo_url']) !== ''
            && integracoesSegredo($db, $cfg, $installationId, 'woo_consumer_secret') !== '',
    ];
    $ligado = [
        'gemini' => !empty($valores['gemini_ativo']),
        'google_calendar' => !empty($valores['google_calendar_ativo']),
        'facebook' => !empty($valores['facebook_ativo']),
        'whatsapp' => !empty($valores['whatsapp_ativo']),
        'pagamentos_pix' => !empty($valores['pix_ativo']),
        'woocommerce' => !empty($valores['woo_ativo']),
    ];
    $gravados = [];
    foreach (frenteCDbAll($db,
        'SELECT integracao, status, mensagem, detalhe_json, testado_em, sincronizado_em
         FROM ext_integracoes_estado WHERE installation_id = ?', 'i', [$installationId]) as $r) {
        $gravados[(string)$r['integracao']] = $r;
    }
    $vinculo = integracoesVinculoWoo($db, $installationId);
    $lista = [];
    foreach (integracoesExternasCatalogo() as $id => $info) {
        $g = $gravados[$id] ?? null;
        $status = $g ? (string)$g['status'] : 'nunca_testado';
        $detalhe = $g ? (json_decode((string)$g['detalhe_json'], true) ?: []) : [];
        $rotulo = match ($status) {
            'conectado' => 'conectado',
            'preparado' => 'preparado (falta conta/chave do provedor)',
            'erro' => 'erro',
            default => 'nunca testado',
        };
        $quando = $g && !empty($g['testado_em'])
            ? ' em ' . gmdate('d/m/Y H:i', strtotime((string)$g['testado_em']) ?: time()) . ' UTC' : '';
        $item = [
            'id' => $id,
            'nome' => $info['nome'],
            'secao' => $info['secao'],
            'ligado' => $ligado[$id],
            'configurado' => $configurado[$id],
            'status' => $status,
            'status_rotulo' => ($ligado[$id] ? '' : 'desligado · ')
                . ($configurado[$id] ? $rotulo . $quando : 'sem chave/configuração'),
            'mensagem' => $g ? (string)$g['mensagem'] : '',
            'testado_em' => $g['testado_em'] ?? null,
            'sincronizado_em' => $g['sincronizado_em'] ?? null,
            'detalhe' => is_array($detalhe) ? $detalhe : [],
            'resumo' => 'Status: ' . ($ligado[$id] ? '' : 'desligado · ')
                . ($configurado[$id] ? $rotulo . $quando : 'sem chave/configuração')
                . ($g && !empty($g['sincronizado_em'])
                    ? ' · última sincronização em '
                        . gmdate('d/m/Y H:i', strtotime((string)$g['sincronizado_em']) ?: time()) . ' UTC'
                    : '')
                . ($g && (string)$g['mensagem'] !== '' ? ' — ' . (string)$g['mensagem'] : ''),
        ];
        if ($id === 'woocommerce') {
            $item['vinculo_plugin'] = $vinculo ? [
                'loja_url' => (string)$vinculo['loja_url'],
                'plugin_versao' => (string)$vinculo['plugin_versao'],
                'woo_ativo' => !empty($vinculo['woo_ativo']),
                'confirmado_em' => $vinculo['confirmado_em'],
                'ultimo_contato_em' => $vinculo['ultimo_contato_em'],
            ] : null;
        }
        $lista[] = $item;
    }
    return $lista;
}

/* ---------------------------------------------------------------------
 * Testes de conexão (erro curto pt-BR + próximo passo)
 * ------------------------------------------------------------------- */

/** Resultado padrão de teste: [ok, mensagem, detalhe]. */
function integracoesTesteGemini(LocalDbAdapter $db, array $cfg, int $installationId): array {
    $g = integracoesGeminiConfig($db, $cfg, $installationId);
    if ($g['chave'] === '') {
        return [false, 'Sem chave do Gemini. Cole a chave da API na seção Google Gemini e salve.', []];
    }
    $modelo = preg_replace('/[^A-Za-z0-9._-]/', '', $g['modelo']) ?: 'gemini-2.5-flash';
    $r = integracoesHttp('GET',
        'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($modelo),
        ['x-goog-api-key: ' . $g['chave']]);
    if ($r['status'] >= 200 && $r['status'] < 300) {
        $nome = (string)($r['data']['displayName'] ?? $modelo);
        return [true, 'Conectado ao Gemini (' . $nome . ').', ['modelo' => $modelo, 'nome' => $nome]];
    }
    if (in_array($r['status'], [400, 401, 403], true)) {
        return [false, 'Chave do Gemini recusada. Confira a chave no Google AI Studio e salve de novo.', []];
    }
    if ($r['status'] === 404) {
        return [false, 'Modelo "' . $modelo . '" não encontrado. Escolha outro modelo na seção Google Gemini.', []];
    }
    return [false, $r['erro'] !== '' ? $r['erro'] . ' Tente de novo em instantes.'
        : 'Gemini respondeu HTTP ' . $r['status'] . '. Tente de novo em instantes.', []];
}

/** Access token do Google a partir do refresh token: [token, erro]. */
function integracoesGoogleAccessToken(LocalDbAdapter $db, array $cfg, int $installationId): array {
    $valores = integracoesConfigValores($db, $installationId);
    $clientId = trim((string)$valores['google_client_id']);
    $clientSecret = integracoesSegredo($db, $cfg, $installationId, 'google_client_secret');
    $refresh = integracoesSegredo($db, $cfg, $installationId, 'google_refresh_token');
    if ($clientId === '' || $refresh === '') {
        return ['', 'Google ainda não conectado. Preencha o Client ID e use "Conectar conta Google".'];
    }
    $r = integracoesHttp('POST', 'https://oauth2.googleapis.com/token',
        ['Content-Type: application/x-www-form-urlencoded'],
        http_build_query([
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'refresh_token' => $refresh,
            'grant_type' => 'refresh_token',
        ]));
    $token = (string)($r['data']['access_token'] ?? '');
    if ($token === '') {
        return ['', 'Autorização do Google vencida/revogada. Use "Conectar conta Google" de novo.'];
    }
    return [$token, ''];
}

function integracoesTesteGoogleCalendar(LocalDbAdapter $db, array $cfg, int $installationId): array {
    [$token, $erro] = integracoesGoogleAccessToken($db, $cfg, $installationId);
    if ($token === '') return [false, $erro, []];
    $valores = integracoesConfigValores($db, $installationId);
    $calId = trim((string)$valores['google_calendar_id']) ?: 'primary';
    $r = integracoesHttp('GET',
        'https://www.googleapis.com/calendar/v3/calendars/' . rawurlencode($calId),
        ['Authorization: Bearer ' . $token]);
    if ($r['status'] >= 200 && $r['status'] < 300) {
        $nome = (string)($r['data']['summary'] ?? $calId);
        return [true, 'Conectado ao calendário "' . $nome . '".',
            ['calendario' => $nome, 'calendar_id' => (string)($r['data']['id'] ?? $calId)]];
    }
    if ($r['status'] === 404) {
        return [false, 'Calendário não encontrado nessa conta. Escolha um na lista "Usar este calendário".', []];
    }
    if (in_array($r['status'], [401, 403], true)) {
        return [false, 'Sem permissão no calendário. Conecte a conta Google de novo aceitando o acesso ao Calendário.', []];
    }
    return [false, $r['erro'] !== '' ? $r['erro'] . ' Tente de novo em instantes.'
        : 'Google respondeu HTTP ' . $r['status'] . '. Tente de novo em instantes.', []];
}

function integracoesTesteFacebook(LocalDbAdapter $db, array $cfg, int $installationId): array {
    $token = integracoesSegredo($db, $cfg, $installationId, 'facebook_page_token');
    if ($token === '') {
        return [false, 'Sem token da página. Cole o token na seção Facebook (ou escolha a página pela lista) e salve.', []];
    }
    $r = integracoesHttp('GET',
        'https://graph.facebook.com/v21.0/me?fields=id,name&access_token=' . rawurlencode($token));
    if ($r['status'] >= 200 && $r['status'] < 300 && !empty($r['data']['id'])) {
        $nome = (string)($r['data']['name'] ?? '');
        $pageId = (string)$r['data']['id'];
        $valores = integracoesConfigValores($db, $installationId);
        $esperado = trim((string)$valores['facebook_page_id']);
        if ($esperado !== '' && $esperado !== $pageId) {
            return [false, 'Token é de outra página ("' . $nome . '"). Confira o ID da página ou troque o token.', []];
        }
        return [true, 'Conectado à página "' . $nome . '".',
            ['pagina' => $nome, 'page_id' => $pageId]];
    }
    if (in_array($r['status'], [400, 401, 403], true)) {
        return [false, 'Token do Facebook recusado/vencido. Gere um token novo da página e salve.', []];
    }
    return [false, $r['erro'] !== '' ? $r['erro'] . ' Tente de novo em instantes.'
        : 'Facebook respondeu HTTP ' . $r['status'] . '. Tente de novo em instantes.', []];
}

/** Config do WhatsApp (API oficial Meta) p/ uso interno: token só servidor. */
function integracoesWhatsAppConfig(LocalDbAdapter $db, array $cfg, int $installationId): array {
    $valores = integracoesConfigValores($db, $installationId);
    $phoneId = preg_replace('/\D+/', '', (string)$valores['whatsapp_phone_number_id']) ?? '';
    $token = integracoesSegredo($db, $cfg, $installationId, 'whatsapp_token');
    return [
        'ativo' => !empty($valores['whatsapp_ativo']),
        'configurado' => $phoneId !== '' && $token !== '',
        'phone_number_id' => $phoneId,
        'numero' => trim((string)$valores['whatsapp_numero']),
        'template_proxima' => trim((string)$valores['whatsapp_template_proxima']),
        'template_idioma' => trim((string)$valores['whatsapp_template_idioma']) ?: 'pt_BR',
        'token' => $token,
    ];
}

function integracoesTesteWhatsApp(LocalDbAdapter $db, array $cfg, int $installationId): array {
    $w = integracoesWhatsAppConfig($db, $cfg, $installationId);
    if ($w['phone_number_id'] === '' || $w['token'] === '') {
        return [false, 'Sem WhatsApp configurado. Cole o ID do número (Phone Number ID) e o token da API oficial (Meta) na seção WhatsApp e salve.', []];
    }
    $r = integracoesHttp('GET',
        'https://graph.facebook.com/v21.0/' . $w['phone_number_id']
        . '?fields=display_phone_number,verified_name',
        ['Authorization: Bearer ' . $w['token']]);
    if ($r['status'] >= 200 && $r['status'] < 300 && !empty($r['data']['id'])) {
        $numero = (string)($r['data']['display_phone_number'] ?? '');
        $nome = (string)($r['data']['verified_name'] ?? '');
        return [true, 'Conectado ao WhatsApp' . ($numero !== '' ? ' ' . $numero : '')
            . ($nome !== '' ? ' (' . $nome . ')' : '') . '.',
            ['numero' => $numero, 'nome' => $nome,
             'phone_number_id' => $w['phone_number_id']]];
    }
    if (in_array($r['status'], [400, 401, 403], true)) {
        return [false, 'Token/ID do WhatsApp recusado. Confira o Phone Number ID e gere um token válido no Meta for Developers.', []];
    }
    if ($r['status'] === 404) {
        return [false, 'Número não encontrado na API do WhatsApp. Confira o Phone Number ID.', []];
    }
    return [false, $r['erro'] !== '' ? $r['erro'] . ' Tente de novo em instantes.'
        : 'WhatsApp respondeu HTTP ' . $r['status'] . '. Tente de novo em instantes.', []];
}

/**
 * Envia mensagem automática pelo WhatsApp oficial (só servidor; o
 * token nunca sai daqui). Com template configurado usa template
 * aprovado (funciona fora da janela de 24h) com $parametros na ordem;
 * sem template, texto livre. Retorna [ok, mensagem_curta, id].
 */
function integracoesWhatsAppEnviar(LocalDbAdapter $db, array $cfg, int $installationId,
        string $telefone, string $texto, array $parametros = []): array {
    $w = integracoesWhatsAppConfig($db, $cfg, $installationId);
    if (!$w['ativo']) return [false, 'WhatsApp desligado nas Integrações Externas.', ''];
    if (!$w['configurado']) return [false, 'WhatsApp sem ID do número/token nas Integrações Externas.', ''];
    $tel = preg_replace('/\D+/', '', $telefone) ?? '';
    if (str_starts_with($tel, '0')) $tel = ltrim($tel, '0');
    if (strlen($tel) === 10 || strlen($tel) === 11) $tel = '55' . $tel;
    if (!preg_match('/^55\d{10,11}$/', $tel)) {
        return [false, 'Telefone do cliente inválido para WhatsApp (DDD + número).', ''];
    }
    if ($w['template_proxima'] !== '') {
        $componentes = [];
        if ($parametros) {
            $componentes[] = ['type' => 'body', 'parameters' => array_map(
                fn($v) => ['type' => 'text', 'text' => mb_substr((string)$v, 0, 300)],
                array_values($parametros))];
        }
        $corpo = ['messaging_product' => 'whatsapp', 'to' => $tel,
            'type' => 'template',
            'template' => ['name' => $w['template_proxima'],
                'language' => ['code' => $w['template_idioma']],
                'components' => $componentes]];
    } else {
        $corpo = ['messaging_product' => 'whatsapp', 'to' => $tel,
            'type' => 'text', 'text' => ['body' => mb_substr($texto, 0, 1000)]];
    }
    $r = integracoesHttp('POST',
        'https://graph.facebook.com/v21.0/' . $w['phone_number_id'] . '/messages',
        ['Authorization: Bearer ' . $w['token'], 'Content-Type: application/json'],
        json_encode($corpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $id = (string)($r['data']['messages'][0]['id'] ?? '');
    if ($r['status'] >= 200 && $r['status'] < 300 && $id !== '') {
        integracoesEstadoGravar($db, $installationId, 'whatsapp', 'conectado',
            'Mensagem automática enviada pelo WhatsApp oficial.', ['ultimo_envio_id' => $id], true);
        return [true, 'Mensagem enviada pelo WhatsApp.', $id];
    }
    $detalhe = (string)($r['data']['error']['message'] ?? '');
    $msg = in_array($r['status'], [400, 401, 403], true)
        ? 'WhatsApp recusou o envio. Confira token, ID do número e template aprovado.'
        : ($r['erro'] !== '' ? $r['erro'] : 'WhatsApp respondeu HTTP ' . $r['status'] . '.');
    integracoesEstadoGravar($db, $installationId, 'whatsapp', 'erro',
        $msg . ($detalhe !== '' ? ' (' . mb_substr($detalhe, 0, 200) . ')' : ''));
    return [false, $msg, ''];
}

/** Provedores Pix conhecidos (preparado p/ conectar; ativo só com conta/chave). */
function integracoesPixProvedores(): array {
    return ['chave_manual' => 'Chave Pix da loja (copia-e-cola)',
        'pagseguro' => 'PagSeguro / PagBank',
        'infinitepay' => 'InfinitePay',
        'outro' => 'Outro provedor'];
}

/** Config Pix p/ uso interno (token só servidor, nunca em rota/tela/APK). */
function integracoesPixConfig(LocalDbAdapter $db, array $cfg, int $installationId): array {
    $valores = integracoesConfigValores($db, $installationId);
    $provedor = (string)$valores['pix_provedor'];
    if (!isset(integracoesPixProvedores()[$provedor])) $provedor = 'chave_manual';
    $token = integracoesSegredo($db, $cfg, $installationId, 'pix_token');
    $chave = trim((string)$valores['pix_chave']);
    return [
        'ativo' => !empty($valores['pix_ativo']),
        'provedor' => $provedor,
        'provedor_nome' => integracoesPixProvedores()[$provedor],
        'chave' => $chave,
        'tipo_chave' => trim((string)$valores['pix_tipo_chave']) ?: 'aleatoria',
        'nome_recebedor' => trim((string)$valores['pix_nome_recebedor']),
        'cidade' => trim((string)$valores['pix_cidade']),
        'ambiente' => in_array((string)$valores['pix_ambiente'],
            ['producao', 'sandbox'], true) ? (string)$valores['pix_ambiente'] : 'producao',
        'tem_token' => $token !== '',
        'token' => $token,
        // Ativo de verdade: chave manual pronta, ou provedor com token.
        'pronto' => $provedor === 'chave_manual' ? $chave !== '' : $token !== '',
    ];
}

/** Config Pix pública p/ app/telas: sem token, sem segredo. */
function integracoesPixPublico(LocalDbAdapter $db, array $cfg, int $installationId): array {
    $c = integracoesPixConfig($db, $cfg, $installationId);
    return ['ativo' => $c['ativo'], 'provedor' => $c['provedor'],
        'provedor_nome' => $c['provedor_nome'],
        'chave' => $c['ativo'] ? $c['chave'] : '',
        'tipo_chave' => $c['tipo_chave'],
        'nome_recebedor' => $c['nome_recebedor'],
        'copia_cola_disponivel' => $c['ativo'] && $c['chave'] !== '',
        'pronto' => $c['ativo'] && $c['pronto']];
}

function integracoesPixCrc16(string $dados): string {
    $crc = 0xFFFF;
    for ($i = 0, $n = strlen($dados); $i < $n; $i++) {
        $crc ^= ord($dados[$i]) << 8;
        for ($j = 0; $j < 8; $j++) {
            $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
            $crc &= 0xFFFF;
        }
    }
    return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
}

/** Pix copia-e-cola (BR Code/EMV) da chave da loja. '' se sem chave. */
function integracoesPixCopiaCola(string $chave, string $nome, string $cidade,
        ?float $valor = null, string $txid = ''): string {
    $chave = trim($chave);
    if ($chave === '') return '';
    $campo = fn(string $id, string $v): string =>
        $id . str_pad((string)strlen($v), 2, '0', STR_PAD_LEFT) . $v;
    $semAcento = fn(string $v, int $max): string => mb_substr(trim(
        (string)preg_replace('/[^A-Za-z0-9 ]/', '',
            strtr(mb_strtoupper($v), ['Á'=>'A','À'=>'A','Â'=>'A','Ã'=>'A',
                'É'=>'E','Ê'=>'E','Í'=>'I','Ó'=>'O','Ô'=>'O','Õ'=>'O',
                'Ú'=>'U','Ç'=>'C']))), 0, $max);
    $nome = $semAcento($nome !== '' ? $nome : 'LOJA', 25);
    $cidade = $semAcento($cidade !== '' ? $cidade : 'BRASIL', 15);
    $txid = preg_replace('/[^A-Za-z0-9]/', '', $txid) ?? '';
    $txid = $txid !== '' ? mb_substr($txid, 0, 25) : '***';
    $conta = $campo('00', 'br.gov.bcb.pix') . $campo('01', $chave);
    $payload = $campo('00', '01') . $campo('26', $conta)
        . $campo('52', '0000') . $campo('53', '986')
        . ($valor !== null && $valor > 0
            ? $campo('54', number_format($valor, 2, '.', '')) : '')
        . $campo('58', 'BR') . $campo('59', $nome) . $campo('60', $cidade)
        . $campo('62', $campo('05', $txid)) . '6304';
    return $payload . integracoesPixCrc16($payload);
}

/**
 * Cobrança Pix p/ módulos/app: chave manual gera copia-e-cola já;
 * provedor externo só com conta/token — sem isso devolve erro curto
 * (preparado, não ativo). Nunca devolve token.
 */
function integracoesPixCobranca(LocalDbAdapter $db, array $cfg, int $installationId,
        ?float $valor = null, string $txid = ''): array {
    $c = integracoesPixConfig($db, $cfg, $installationId);
    if (!$c['ativo']) {
        return ['ok' => false, 'erro' => 'Pix desligado nas Integrações Externas.'];
    }
    if ($c['provedor'] !== 'chave_manual' && !$c['tem_token']) {
        return ['ok' => false, 'preparado' => true,
            'erro' => $c['provedor_nome'] . ' está preparado, mas falta conta/token do provedor nas Integrações Externas.'];
    }
    $copia = integracoesPixCopiaCola($c['chave'], $c['nome_recebedor'],
        $c['cidade'], $valor, $txid);
    if ($copia === '') {
        return ['ok' => false,
            'erro' => 'Sem chave Pix cadastrada nas Integrações Externas.'];
    }
    return ['ok' => true, 'provedor' => $c['provedor'],
        'chave' => $c['chave'], 'tipo_chave' => $c['tipo_chave'],
        'nome_recebedor' => $c['nome_recebedor'],
        'valor' => $valor, 'txid' => $txid,
        'copia_cola' => $copia];
}

function integracoesTestePix(LocalDbAdapter $db, array $cfg, int $installationId): array {
    $c = integracoesPixConfig($db, $cfg, $installationId);
    if ($c['provedor'] === 'chave_manual') {
        if ($c['chave'] === '') {
            return [false, 'Sem chave Pix. Cole a chave da loja na seção Pagamentos Pix e salve.', []];
        }
        $copia = integracoesPixCopiaCola($c['chave'], $c['nome_recebedor'],
            $c['cidade'], 1.00, 'TESTE');
        return [true, 'Chave Pix pronta: copia-e-cola gerado p/ teste (R$ 1,00). '
            . 'Confira nome/chave no app do banco antes de usar.',
            ['provedor' => 'chave_manual', 'copia_cola_teste' => $copia]];
    }
    if (!$c['tem_token']) {
        return ['preparado', $c['provedor_nome']
            . ' preparado: falta conta e token do provedor p/ ativar. '
            . 'Enquanto isso, use a chave Pix da loja (copia-e-cola).',
            ['provedor' => $c['provedor']]];
    }
    // Com token: valida formato/ambiente sem prometer cobrança ativa
    // (a conta do provedor é quem confirma; teste real é na conta).
    return ['preparado', $c['provedor_nome']
        . ': token guardado (mascarado). Cobrança pelo provedor só '
        . 'ativa com a conta aprovada lá — confira no painel do provedor.',
        ['provedor' => $c['provedor'], 'ambiente' => $c['ambiente']]];
}

function integracoesTesteWooCommerce(LocalDbAdapter $db, array $cfg, int $installationId): array {
    $valores = integracoesConfigValores($db, $installationId);
    $url = rtrim(trim((string)$valores['woo_url']), '/');
    $ck = integracoesSegredo($db, $cfg, $installationId, 'woo_consumer_key');
    $cs = integracoesSegredo($db, $cfg, $installationId, 'woo_consumer_secret');
    $vinculo = integracoesVinculoWoo($db, $installationId);
    if ($url === '' && $vinculo) $url = rtrim((string)$vinculo['loja_url'], '/');
    if ($url === '') {
        return [false, 'Sem endereço da loja. Preencha o endereço (https) na seção WooCommerce ou instale o plugin na loja.', []];
    }
    if (!str_starts_with(strtolower($url), 'https://')) {
        return [false, 'Endereço da loja precisa ser https (as chaves não viajam sem criptografia).', []];
    }
    if ($ck === '' || $cs === '') {
        if ($vinculo) {
            return [true, 'Plugin vinculado à loja ' . $url . ' (sem chaves da API: preencha consumer key/secret p/ sincronizar dados).',
                ['loja_url' => $url, 'vinculo_plugin' => true, 'woo_ativo' => !empty($vinculo['woo_ativo'])]];
        }
        return [false, 'Sem chaves da loja. Gere consumer key/secret no WooCommerce (Configurações → Avançado → API REST) e salve.', []];
    }
    $r = integracoesHttp('GET', $url . '/wp-json/wc/v3/system_status',
        ['Authorization: Basic ' . base64_encode($ck . ':' . $cs)]);
    if ($r['status'] >= 200 && $r['status'] < 300) {
        $loja = (string)($r['data']['environment']['site_url'] ?? $url);
        $versao = (string)($r['data']['environment']['version'] ?? '');
        return [true, 'Conectado à loja ' . $loja . ($versao !== '' ? ' (WooCommerce ' . $versao . ')' : '') . '.',
            ['loja_url' => $loja, 'woo_versao' => $versao, 'vinculo_plugin' => (bool)$vinculo]];
    }
    if (in_array($r['status'], [401, 403], true)) {
        return [false, 'Chaves da loja recusadas. Gere consumer key/secret novos (leitura/escrita) e salve.', []];
    }
    if ($r['status'] === 404) {
        return [false, 'Loja não respondeu na API do WooCommerce. Confira o endereço e se o WooCommerce está ativo no WordPress.', []];
    }
    return [false, $r['erro'] !== '' ? $r['erro'] . ' Confira o endereço da loja e tente de novo.'
        : 'Loja respondeu HTTP ' . $r['status'] . '. Confira o endereço e tente de novo.', []];
}

/** Testa, grava estado e audita (sem segredo). Retorna item de estado. */
function integracoesTestar(LocalDbAdapter $db, array $cfg, int $installationId,
        string $integracao, array $actor): ?array {
    $catalogo = integracoesExternasCatalogo();
    if (!isset($catalogo[$integracao])) return null;
    [$ok, $mensagem, $detalhe] = match ($integracao) {
        'gemini' => integracoesTesteGemini($db, $cfg, $installationId),
        'google_calendar' => integracoesTesteGoogleCalendar($db, $cfg, $installationId),
        'facebook' => integracoesTesteFacebook($db, $cfg, $installationId),
        'whatsapp' => integracoesTesteWhatsApp($db, $cfg, $installationId),
        'pagamentos_pix' => integracoesTestePix($db, $cfg, $installationId),
        'woocommerce' => integracoesTesteWooCommerce($db, $cfg, $installationId),
    };
    integracoesEstadoGravar($db, $installationId, $integracao,
        $ok === 'preparado' ? 'preparado' : ($ok ? 'conectado' : 'erro'),
        $mensagem, $detalhe, $ok === true);
    try {
        recordAudit($db, $ok ? 'SUCCESS' : 'WARN', 'integracoes',
            'integracoes.testar.' . $integracao,
            'Teste de conexão ' . $catalogo[$integracao]['nome'] . ': '
            . ($ok === 'preparado' ? 'preparado' : ($ok ? 'conectado' : 'erro'))
            . ' — ' . $mensagem,
            ['name' => (string)($actor['name'] ?? 'admin da base'),
             'email' => (string)($actor['email'] ?? ''), 'role' => 'admin']);
    } catch (Throwable $e) { /* auditoria acessória */ }
    foreach (integracoesEstado($db, $cfg, $installationId) as $item) {
        if ($item['id'] === $integracao) return $item;
    }
    return null;
}

/* ---------------------------------------------------------------------
 * Google OAuth (conectar conta) — state de uso único com expiração
 * ------------------------------------------------------------------- */

/** URL pública do Painel p/ callback/plugin (https; http só local). */
function integracoesPainelUrlPublica(LocalDbAdapter $db): string {
    try {
        $url = trim((string)getSetting($db, 'public_base_url', ''));
    } catch (Throwable $e) {
        $url = '';
    }
    if ($url === '') {
        $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
        if ($host !== '') {
            $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
            $url = ($https ? 'https' : 'http') . '://' . $host;
        }
    }
    [$ok, $normalizada] = painelUrlSegura($url);
    return $ok ? $normalizada : '';
}

function integracoesGoogleRedirectUri(LocalDbAdapter $db): string {
    $base = integracoesPainelUrlPublica($db);
    return $base === '' ? '' : $base . '/index.php?api=modulos&route=integracoes/google/callback';
}

/** Monta URL de autorização do Google (state uso único, 15 min). */
function integracoesGoogleConectarUrl(LocalDbAdapter $db, int $installationId, string $ator): array {
    ensureIntegracoesExternasSchema($db);
    $valores = integracoesConfigValores($db, $installationId);
    $clientId = trim((string)$valores['google_client_id']);
    if ($clientId === '') {
        return [false, '', 'Preencha o Client ID do Google na seção Google Calendário e salve antes de conectar.'];
    }
    $redirect = integracoesGoogleRedirectUri($db);
    if ($redirect === '') {
        return [false, '', 'URL pública https do Painel não configurada. Configure em Administração → URL pública e tente de novo.'];
    }
    $state = bin2hex(random_bytes(24));
    frenteCDbExec($db,
        'INSERT INTO ext_integracoes_oauth (installation_id, state_hash, expira_em, criado_por)
         VALUES (?, ?, ?, ?)',
        'isss', [$installationId, hash('sha256', $state),
            gmdate('Y-m-d H:i:s', time() + 900), $ator]);
    $url = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
        'client_id' => $clientId,
        'redirect_uri' => $redirect,
        'response_type' => 'code',
        'scope' => 'https://www.googleapis.com/auth/calendar https://www.googleapis.com/auth/userinfo.email',
        'access_type' => 'offline',
        'prompt' => 'consent',
        'state' => $state,
    ]);
    return [true, $url, ''];
}

/**
 * Callback público do Google: confere state (uso único/expiração),
 * troca o código, grava refresh token cifrado + conta e testa.
 * Retorna [ok, mensagem pt-BR]. Nunca devolve token.
 */
function integracoesGoogleCallback(LocalDbAdapter $db, array $cfg, string $code, string $state): array {
    ensureIntegracoesExternasSchema($db);
    if ($code === '' || $state === '') {
        return [false, 'Retorno do Google incompleto. Volte às configurações e use "Conectar conta Google" de novo.'];
    }
    $linha = frenteCDbOne($db,
        'SELECT id, installation_id, expira_em, usado_em FROM ext_integracoes_oauth
         WHERE state_hash = ? LIMIT 1', 's', [hash('sha256', $state)]);
    if (!$linha || !empty($linha['usado_em'])
            || strtotime((string)$linha['expira_em']) < time()) {
        return [false, 'Link de conexão vencido ou já usado. Volte às configurações e conecte de novo.'];
    }
    frenteCDbExec($db, 'UPDATE ext_integracoes_oauth SET usado_em = ? WHERE id = ?',
        'si', [gmdate('Y-m-d H:i:s'), (int)$linha['id']]);
    $installationId = (int)$linha['installation_id'];
    $ator = (string)($linha['criado_por'] ?? 'admin da base');
    $valores = integracoesConfigValores($db, $installationId);
    $r = integracoesHttp('POST', 'https://oauth2.googleapis.com/token',
        ['Content-Type: application/x-www-form-urlencoded'],
        http_build_query([
            'code' => $code,
            'client_id' => trim((string)$valores['google_client_id']),
            'client_secret' => integracoesSegredo($db, $cfg, $installationId, 'google_client_secret'),
            'redirect_uri' => integracoesGoogleRedirectUri($db),
            'grant_type' => 'authorization_code',
        ]));
    $refresh = (string)($r['data']['refresh_token'] ?? '');
    $access = (string)($r['data']['access_token'] ?? '');
    if ($refresh === '') {
        return [false, 'Google não devolveu a autorização permanente. Conecte de novo aceitando todas as permissões.'];
    }
    if (!integracoesConfigGravar($db, $cfg, $installationId, 'google_refresh_token', $refresh, true, $ator)) {
        return [false, 'Não foi possível guardar a autorização (app_key do Painel). Avise o administrador do Painel.'];
    }
    if ($access !== '') {
        $u = integracoesHttp('GET', 'https://openidconnect.googleapis.com/v1/userinfo',
            ['Authorization: Bearer ' . $access]);
        $email = trim((string)($u['data']['email'] ?? ''));
        if ($email !== '') {
            integracoesConfigGravar($db, $cfg, $installationId, 'google_conta', $email, false, $ator);
        }
    }
    $item = integracoesTestar($db, $cfg, $installationId, 'google_calendar', ['name' => $ator]);
    return [true, 'Conta Google conectada. ' . (string)($item['mensagem'] ?? '')
        . ' Volte a Extras → Config. do Painel → Integrações Externas.'];
}

/* ---------------------------------------------------------------------
 * Plugin autoconfigurador do WordPress (pareamento uso único)
 * ------------------------------------------------------------------- */

/**
 * Gera pareamento (token uso único, 30 min) e o ZIP do plugin WP.
 * O plugin leva só endereço do Painel + token temporário — nenhum
 * segredo permanente. Retorna [ok, zipBinario, nomeArquivo, erro].
 */
function integracoesWooPluginZip(LocalDbAdapter $db, int $installationId, string $ator): array {
    ensureIntegracoesExternasSchema($db);
    $painelUrl = integracoesPainelUrlPublica($db);
    if ($painelUrl === '') {
        return [false, '', '', 'URL pública https do Painel não configurada. Configure em Administração → URL pública e baixe de novo.'];
    }
    if (!class_exists('ZipArchive')) {
        return [false, '', '', 'Servidor do Painel sem ZipArchive: não foi possível gerar o plugin.'];
    }
    $token = bin2hex(random_bytes(24));
    frenteCDbExec($db,
        'INSERT INTO ext_integracoes_pareamento (installation_id, token_hash, expira_em, criado_por)
         VALUES (?, ?, ?, ?)',
        'isss', [$installationId, hash('sha256', $token),
            gmdate('Y-m-d H:i:s', time() + 1800), $ator]);
    $tmp = tempnam(sys_get_temp_dir(), 'pm-woo-plugin-');
    $zip = new ZipArchive();
    if ($tmp === false || $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        return [false, '', '', 'Não foi possível gerar o ZIP do plugin no servidor do Painel.'];
    }
    $zip->addFromString('painel-master-woocommerce/painel-master-woocommerce.php',
        integracoesWooPluginFonte($painelUrl, $token));
    $zip->addFromString('painel-master-woocommerce/README.txt',
        "Painel Master — vínculo WooCommerce\n"
        . "1) No WordPress da loja: Plugins → Adicionar novo → Enviar plugin → este ZIP.\n"
        . "2) Ative o plugin: ele conecta sozinho no Painel Master (token de uso único, vale 30 min).\n"
        . "3) Confira em Extras → Config. do Painel → Integrações Externas → WooCommerce.\n"
        . "Se o token vencer, baixe o plugin de novo no Painel. Revogar o vínculo é no Painel.\n");
    $zip->close();
    $binario = (string)@file_get_contents($tmp);
    @unlink($tmp);
    try {
        recordAudit($db, 'SUCCESS', 'integracoes', 'integracoes.woo.plugin_gerado',
            'Plugin autoconfigurador do WordPress gerado (token de pareamento de uso único, 30 min).',
            ['name' => $ator, 'email' => '', 'role' => 'admin']);
    } catch (Throwable $e) { /* auditoria acessória */ }
    return [true, $binario, 'painel-master-woocommerce.zip', ''];
}

/** Fonte do plugin WP gerado (cabeçalho WP + pareamento na ativação). */
function integracoesWooPluginFonte(string $painelUrl, string $tokenPareamento): string {
    $url = var_export(rtrim($painelUrl, '/'), true);
    $token = var_export($tokenPareamento, true);
    return <<<PHP
<?php
/**
 * Plugin Name: Painel Master — vínculo WooCommerce
 * Description: Conecta esta loja ao Painel Master (pareamento de uso único gerado nas configurações). Não guarda senha nem chave da loja.
 * Version: 1.0.0
 * Author: Edgar Meireles
 * License: MIT
 */
if (!defined('ABSPATH')) { exit; }

define('PM_WOO_PAINEL_URL', {$url});
define('PM_WOO_TOKEN_PAREAMENTO', {$token});

function pm_woo_chamar_painel(\$rota, \$corpo) {
    \$resposta = wp_remote_post(PM_WOO_PAINEL_URL . '/index.php?api=modulos&route=' . \$rota, [
        'timeout' => 20,
        'headers' => ['Content-Type' => 'application/json'],
        'body' => wp_json_encode(\$corpo),
    ]);
    if (is_wp_error(\$resposta)) { return null; }
    \$dados = json_decode(wp_remote_retrieve_body(\$resposta), true);
    return is_array(\$dados) ? \$dados : null;
}

function pm_woo_parear() {
    if (get_option('pm_woo_vinculo_secret')) { return; }
    \$segredo = wp_generate_password(48, false, false);
    \$r = pm_woo_chamar_painel('integracoes/woo/parear', [
        'token' => PM_WOO_TOKEN_PAREAMENTO,
        'loja_url' => home_url('/'),
        'plugin_versao' => '1.0.0',
        'woo_ativo' => class_exists('WooCommerce'),
        'vinculo_secret' => \$segredo,
    ]);
    if (!empty(\$r['ok'])) {
        update_option('pm_woo_vinculo_secret', \$segredo, false);
        update_option('pm_woo_vinculado_em', current_time('mysql'), false);
        delete_option('pm_woo_erro');
    } else {
        update_option('pm_woo_erro', 'Não conectou no Painel Master (token vencido ou já usado). Baixe o plugin de novo nas configurações do Painel e reinstale.', false);
    }
}
register_activation_hook(__FILE__, 'pm_woo_parear');
add_action('admin_init', 'pm_woo_parear');

add_action('admin_notices', function () {
    if (!current_user_can('manage_options')) { return; }
    \$erro = get_option('pm_woo_erro');
    if (\$erro) {
        echo '<div class="notice notice-error"><p><strong>Painel Master:</strong> ' . esc_html(\$erro) . '</p></div>';
    } elseif (get_option('pm_woo_vinculo_secret')) {
        echo '<div class="notice notice-success is-dismissible"><p><strong>Painel Master:</strong> loja vinculada. Confira em Extras → Config. do Painel → Integrações Externas.</p></div>';
    }
});

// Estado do vínculo p/ o Painel conferir (assinado com o segredo do vínculo).
add_action('rest_api_init', function () {
    register_rest_route('painel-master/v1', '/estado', [
        'methods' => 'GET',
        'permission_callback' => function (\$req) {
            \$segredo = (string) get_option('pm_woo_vinculo_secret');
            \$assinatura = (string) \$req->get_header('x_pm_assinatura');
            return \$segredo !== '' && hash_equals(hash_hmac('sha256', 'estado', \$segredo), \$assinatura);
        },
        'callback' => function () {
            return [
                'ok' => true,
                'loja_url' => home_url('/'),
                'woo_ativo' => class_exists('WooCommerce'),
                'plugin_versao' => '1.0.0',
            ];
        },
    ]);
});
PHP;
}

/**
 * Pareamento público chamado pelo plugin WP: token uso único +
 * expiração; grava vínculo (segredo do vínculo cifrado) e confirma.
 * Retorna [statusHttp, payload sem segredo].
 */
function integracoesWooParear(LocalDbAdapter $db, array $cfg, array $body): array {
    ensureIntegracoesExternasSchema($db);
    $token = trim((string)($body['token'] ?? ''));
    $lojaUrl = rtrim(trim((string)($body['loja_url'] ?? '')), '/');
    $segredo = trim((string)($body['vinculo_secret'] ?? ''));
    if ($token === '' || $lojaUrl === '' || strlen($segredo) < 24) {
        return [422, ['code' => 'VALIDATION', 'message' => 'Pareamento incompleto. Reinstale o plugin baixado do Painel.']];
    }
    if (!str_starts_with(strtolower($lojaUrl), 'https://')) {
        return [422, ['code' => 'VALIDATION', 'message' => 'Loja precisa ser https para vincular.']];
    }
    $linha = frenteCDbOne($db,
        'SELECT id, installation_id, expira_em, usado_em, revogado_em, criado_por
         FROM ext_integracoes_pareamento WHERE token_hash = ? LIMIT 1',
        's', [hash('sha256', $token)]);
    if (!$linha || !empty($linha['usado_em']) || !empty($linha['revogado_em'])
            || strtotime((string)$linha['expira_em']) < time()) {
        return [403, ['code' => 'PAREAMENTO_INVALIDO',
            'message' => 'Token de pareamento vencido ou já usado. Baixe o plugin de novo no Painel.']];
    }
    $enc = encryptTokenCfg($segredo, $cfg, 'integracoes:woo-vinculo:' . (int)$linha['installation_id']);
    if ($enc === '') {
        return [500, ['code' => 'INTERNAL', 'message' => 'Painel não conseguiu guardar o vínculo. Tente de novo.']];
    }
    $agora = gmdate('Y-m-d H:i:s');
    frenteCDbExec($db,
        'UPDATE ext_integracoes_pareamento SET usado_em = ?, confirmado_em = ?,
         ultimo_contato_em = ?, loja_url = ?, plugin_versao = ?, woo_ativo = ?,
         vinculo_secret_enc = ? WHERE id = ?',
        'sssssisi', [$agora, $agora, $agora, mb_substr($lojaUrl, 0, 255),
            mb_substr(trim((string)($body['plugin_versao'] ?? '')), 0, 40),
            !empty($body['woo_ativo']) ? 1 : 0, $enc, (int)$linha['id']]);
    // Endereço da loja confirmado pelo plugin entra na configuração
    // (só se ainda vazio — não sobrescreve o que o admin digitou).
    $valores = integracoesConfigValores($db, (int)$linha['installation_id']);
    if (trim((string)$valores['woo_url']) === '') {
        integracoesConfigGravar($db, $cfg, (int)$linha['installation_id'],
            'woo_url', $lojaUrl, false, (string)($linha['criado_por'] ?? 'plugin WordPress'));
    }
    integracoesEstadoGravar($db, (int)$linha['installation_id'], 'woocommerce',
        'conectado', 'Plugin vinculado à loja ' . $lojaUrl . '. Teste a conexão p/ conferir as chaves.',
        ['loja_url' => $lojaUrl, 'vinculo_plugin' => true, 'woo_ativo' => !empty($body['woo_ativo'])], true);
    try {
        recordAudit($db, 'SUCCESS', 'integracoes', 'integracoes.woo.pareado',
            'Loja vinculada pelo plugin do WordPress: ' . $lojaUrl
            . (!empty($body['woo_ativo']) ? ' (WooCommerce ativo)' : ' (WooCommerce não detectado)') . '.',
            ['name' => (string)($linha['criado_por'] ?? 'admin da base'), 'email' => '', 'role' => 'admin']);
    } catch (Throwable $e) { /* auditoria acessória */ }
    return [200, ['vinculado' => true, 'loja_url' => $lojaUrl,
        'message' => 'Loja vinculada ao Painel Master.']];
}

/** Revoga o vínculo do plugin (admin): Painel para de aceitar/usar. */
function integracoesWooRevogar(LocalDbAdapter $db, int $installationId, string $ator): bool {
    ensureIntegracoesExternasSchema($db);
    $vinculo = integracoesVinculoWoo($db, $installationId);
    if (!$vinculo) return false;
    frenteCDbExec($db,
        'UPDATE ext_integracoes_pareamento SET revogado_em = ?, vinculo_secret_enc = \'\' WHERE id = ?',
        'si', [gmdate('Y-m-d H:i:s'), (int)$vinculo['id']]);
    integracoesEstadoGravar($db, $installationId, 'woocommerce', 'nunca_testado',
        'Vínculo do plugin revogado. Baixe o plugin de novo p/ vincular outra vez.', []);
    try {
        recordAudit($db, 'WARN', 'integracoes', 'integracoes.woo.revogado',
            'Vínculo do plugin do WordPress revogado (' . (string)$vinculo['loja_url'] . ').',
            ['name' => $ator, 'email' => '', 'role' => 'admin']);
    } catch (Throwable $e) { /* auditoria acessória */ }
    return true;
}

/* ---------------------------------------------------------------------
 * Rotas da API de módulos (integracoes/*, só este módulo, só admin)
 * ------------------------------------------------------------------- */

function moduleApiIntegracoesExternas(LocalDbAdapter $db, array $cfg, array $ctx,
        string $route, string $method, array $body, array $query): ?array {
    if (!str_starts_with($route, 'integracoes/')) return null;
    if ((string)($ctx['module_slug'] ?? '') !== INTEGRACOES_EXTERNAS_SLUG) {
        return [403, ['code' => 'FORBIDDEN', 'message' => 'Rota exclusiva do módulo Integrações Externas.']];
    }
    $installationId = (int)($ctx['installation_id'] ?? 0);
    $admin = !empty($body['usuario_admin']) || !empty($query['usuario_admin']);
    $ator = trim((string)($body['usuario_nome'] ?? '')) ?: 'admin da base';
    // Central é só admin e o despacho interno já marca usuario_admin;
    // aqui reconfere: sem admin, nada de estado/teste/ação.
    if (!$admin) {
        return [403, ['code' => 'FORBIDDEN', 'message' => 'Integrações Externas é só para administrador da base.']];
    }
    ensureIntegracoesExternasSchema($db);

    if ($route === 'integracoes/estado' && $method === 'GET') {
        $lista = integracoesEstado($db, $cfg, $installationId);
        // Listas p/ itens da central (status + testar, uma por seção).
        $payload = ['integracoes' => $lista];
        foreach ($lista as $item) $payload['estado_' . $item['id']] = [$item];
        return [200, $payload];
    }
    if ($route === 'integracoes/testar' && $method === 'POST') {
        $integracao = trim((string)($body['integracao'] ?? ''));
        $item = integracoesTestar($db, $cfg, $installationId, $integracao, ['name' => $ator]);
        if ($item === null) {
            return [422, ['code' => 'VALIDATION', 'message' => 'Integração desconhecida.']];
        }
        return [200, ['integracao' => $item, 'mensagem' => $item['mensagem'],
            'ok_conexao' => $item['status'] === 'conectado']];
    }
    if ($route === 'integracoes/google/conectar' && $method === 'GET') {
        [$ok, $url, $erro] = integracoesGoogleConectarUrl($db, $installationId, $ator);
        if (!$ok) return [422, ['code' => 'VALIDATION', 'message' => $erro]];
        return [200, ['url' => $url, 'redirect_uri' => integracoesGoogleRedirectUri($db)]];
    }
    if ($route === 'integracoes/google/calendarios' && $method === 'GET') {
        [$token, $erro] = integracoesGoogleAccessToken($db, $cfg, $installationId);
        if ($token === '') return [200, ['calendarios' => [], 'aviso' => $erro]];
        $r = integracoesHttp('GET',
            'https://www.googleapis.com/calendar/v3/users/me/calendarList?maxResults=50',
            ['Authorization: Bearer ' . $token]);
        $calendarios = [];
        foreach ((array)($r['data']['items'] ?? []) as $c) {
            if (empty($c['id'])) continue;
            $calendarios[] = ['id' => (string)$c['id'],
                'nome' => (string)($c['summary'] ?? $c['id'])
                    . (!empty($c['primary']) ? ' (principal)' : '')];
        }
        return [200, ['calendarios' => $calendarios]];
    }
    if ($route === 'integracoes/google/calendario' && $method === 'POST') {
        $calId = trim((string)($body['calendar_id'] ?? ''));
        if ($calId === '' || mb_strlen($calId) > 255) {
            return [422, ['code' => 'VALIDATION', 'message' => 'Escolha um calendário da lista.']];
        }
        integracoesConfigGravar($db, $cfg, $installationId, 'google_calendar_id', $calId, false, $ator);
        $item = integracoesTestar($db, $cfg, $installationId, 'google_calendar', ['name' => $ator]);
        return [200, ['mensagem' => 'Calendário escolhido. ' . (string)($item['mensagem'] ?? '')]];
    }
    if ($route === 'integracoes/facebook/paginas' && $method === 'GET') {
        $userToken = integracoesSegredo($db, $cfg, $installationId, 'facebook_user_token');
        if ($userToken === '') {
            return [200, ['paginas' => [], 'aviso' =>
                'Cole o token de usuário do Facebook p/ listar as páginas, ou cole direto o token da página.']];
        }
        $r = integracoesHttp('GET',
            'https://graph.facebook.com/v21.0/me/accounts?fields=id,name&access_token='
            . rawurlencode($userToken));
        $paginas = [];
        foreach ((array)($r['data']['data'] ?? []) as $p) {
            if (empty($p['id'])) continue;
            // Só id+nome voltam p/ a central: token da página nunca.
            $paginas[] = ['id' => (string)$p['id'], 'nome' => (string)($p['name'] ?? $p['id'])];
        }
        return [200, ['paginas' => $paginas]];
    }
    if ($route === 'integracoes/facebook/pagina' && $method === 'POST') {
        $pageId = trim((string)($body['page_id'] ?? ''));
        $userToken = integracoesSegredo($db, $cfg, $installationId, 'facebook_user_token');
        if ($pageId === '' || $userToken === '') {
            return [422, ['code' => 'VALIDATION', 'message' => 'Cole o token de usuário e escolha uma página da lista.']];
        }
        // Token da página é buscado de novo no servidor (nunca veio
        // da tela) e gravado cifrado.
        $r = integracoesHttp('GET',
            'https://graph.facebook.com/v21.0/me/accounts?fields=id,name,access_token&access_token='
            . rawurlencode($userToken));
        foreach ((array)($r['data']['data'] ?? []) as $p) {
            if ((string)($p['id'] ?? '') !== $pageId) continue;
            integracoesConfigGravar($db, $cfg, $installationId, 'facebook_page_id', $pageId, false, $ator);
            integracoesConfigGravar($db, $cfg, $installationId, 'facebook_pagina_nome',
                (string)($p['name'] ?? ''), false, $ator);
            if (!empty($p['access_token'])) {
                integracoesConfigGravar($db, $cfg, $installationId, 'facebook_page_token',
                    (string)$p['access_token'], true, $ator);
            }
            $item = integracoesTestar($db, $cfg, $installationId, 'facebook', ['name' => $ator]);
            return [200, ['mensagem' => 'Página escolhida. ' . (string)($item['mensagem'] ?? '')]];
        }
        return [422, ['code' => 'VALIDATION', 'message' => 'Página não encontrada nesse token. Confira o token de usuário.']];
    }
    if ($route === 'integracoes/woo/plugin' && $method === 'GET') {
        [$ok, $zip, $nome, $erro] = integracoesWooPluginZip($db, $installationId, $ator);
        if (!$ok) return [422, ['code' => 'VALIDATION', 'message' => $erro]];
        return [200, ['arquivo' => $nome, 'conteudo_base64' => base64_encode($zip),
            'mensagem' => 'Plugin gerado: instale na loja em até 30 min (token de uso único).']];
    }
    if ($route === 'integracoes/woo/revogar' && $method === 'POST') {
        $revogou = integracoesWooRevogar($db, $installationId, $ator);
        return [200, ['mensagem' => $revogou
            ? 'Vínculo do plugin revogado.'
            : 'Não havia vínculo ativo do plugin para revogar.']];
    }
    return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de integrações não encontrada.']];
}
