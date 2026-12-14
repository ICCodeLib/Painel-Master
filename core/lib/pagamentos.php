<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: pagamentos (gateways)
 * Backend de cobranças do carrinho do site, do Painel e do MapOS:
 * Mercado Pago e Asaas, com Pix, boleto, cartão e link de pagamento.
 *
 * Cartão NUNCA passa pelo Painel: cartão/link usam o checkout
 * hospedado do gateway (Checkout Pro do Mercado Pago / link de
 * pagamento do Asaas) e qualquer campo de cartão enviado pelo
 * chamador é recusado (pagamentosRecusarCartao) — nada de número,
 * validade, CVV ou token de cartão é recebido nem gravado.
 *
 * Configuração por instalação na central de configurações
 * (ext_module_config_values, slug das Integrações Externas, chaves
 * pag_*), segredos cifrados com encryptTokenCfg no contexto
 * "config:<slug>:<chave>" — o mesmo formato que
 * moduleConfigSecretValue() lê, então declarar os campos pag_* no
 * configSchema do módulo faz a central exibir/salvar sem código novo.
 * Leitura p/ tela/API é sempre mascarada (pagamentosConfigObter).
 *
 * Cobrança idempotente pela chave do chamador (ex.: id do pedido do
 * site): mesma instalação+chave devolve a cobrança já criada, sem
 * chamar o gateway de novo; mesma chave com valor/método diferente é
 * conflito. Linha gravada antes da chamada ao gateway: se a rede
 * cair no meio, repetir com a mesma chave retoma (Mercado Pago com o
 * mesmo X-Idempotency-Key; Asaas reconciliando por externalReference)
 * sem duplicar cobrança.
 *
 * Webhook nunca confia no corpo recebido: valida a assinatura
 * (Mercado Pago x-signature HMAC; Asaas asaas-access-token) quando o
 * segredo está configurado e SEMPRE confirma consultando o provedor
 * antes de mudar o status. Valor divergente nunca marca pago.
 *
 * Transporte HTTP injetável (teste sem rede): callable
 *   fn(string $method, string $url, array $headers, ?string $body):
 *       array{status:int, data:?array, erro:string}
 * passado por parâmetro ou em $GLOBALS['pm_pagamentos_http']; sem
 * ele usa integracoesHttp() do Core (TLS verificado).
 *
 * Integração (principal): require_once depois de lib/core.php,
 * lib/configuracoes.php e lib/integracoes-externas.php. Rotas
 * sugeridas: criar/consultar/listar atrás da autenticação normal
 * (site via API do Painel, nunca gateway direto) e webhook público
 * chamando pagamentosProcessarWebhook com provedor+instalação da
 * query (a notification_url enviada ao Mercado Pago já leva
 * ?provedor=mercadopago&instalacao=<id>; no Asaas o webhook é
 * cadastrado no painel do Asaas apontando p/ a mesma rota com
 * ?provedor=asaas&instalacao=<id> e o token configurado aqui).
 * Licença: MIT
 */

/** Slug da central onde a config mora (Integrações Externas). */
const PAGAMENTOS_CONFIG_SLUG = 'mapos-integracoes-externas';
const PAGAMENTOS_PROVEDORES = ['mercadopago', 'asaas'];
const PAGAMENTOS_METODOS = ['pix', 'cartao', 'boleto', 'link'];
const PAGAMENTOS_STATUS = ['pendente', 'pago', 'recusado', 'expirado', 'cancelado', 'estornado'];

/* ---------------------------------------------------------------------
 * Schema — ext_pagamentos (SQLite e MySQL)
 * ------------------------------------------------------------------- */

function pagamentosEnsureSchema(LocalDbAdapter $db): void {
    if ($db->driver === 'sqlite') {
        $db->query("CREATE TABLE IF NOT EXISTS ext_pagamentos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            installation_id INTEGER NOT NULL,
            provedor TEXT NOT NULL,
            metodo TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'pendente',
            valor_centavos INTEGER NOT NULL,
            moeda TEXT NOT NULL DEFAULT 'BRL',
            descricao TEXT NOT NULL DEFAULT '',
            referencia TEXT NOT NULL DEFAULT '',
            chave_idempotencia TEXT NOT NULL,
            hash_requisicao TEXT NOT NULL DEFAULT '',
            provedor_id TEXT NULL,
            provedor_cliente_id TEXT NOT NULL DEFAULT '',
            link_pagamento TEXT NOT NULL DEFAULT '',
            pix_copia_cola TEXT NOT NULL DEFAULT '',
            pix_qr_base64 TEXT NOT NULL DEFAULT '',
            boleto_url TEXT NOT NULL DEFAULT '',
            boleto_linha_digitavel TEXT NOT NULL DEFAULT '',
            vencimento_em TEXT NULL,
            pago_em TEXT NULL,
            origem TEXT NOT NULL DEFAULT '',
            origem_id TEXT NOT NULL DEFAULT '',
            cliente_nome TEXT NOT NULL DEFAULT '',
            cliente_email TEXT NOT NULL DEFAULT '',
            cliente_documento_mascarado TEXT NOT NULL DEFAULT '',
            dados_json TEXT NOT NULL DEFAULT '{}',
            erro TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(installation_id, chave_idempotencia),
            UNIQUE(provedor, provedor_id)
        )");
        $db->query('CREATE INDEX IF NOT EXISTS idx_pagamentos_inst_status
            ON ext_pagamentos (installation_id, status, created_at)');
        $db->query('CREATE INDEX IF NOT EXISTS idx_pagamentos_referencia
            ON ext_pagamentos (installation_id, referencia)');
    } else {
        $db->query("CREATE TABLE IF NOT EXISTS ext_pagamentos (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            installation_id INT NOT NULL,
            provedor VARCHAR(24) NOT NULL,
            metodo VARCHAR(16) NOT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'pendente',
            valor_centavos INT NOT NULL,
            moeda VARCHAR(3) NOT NULL DEFAULT 'BRL',
            descricao VARCHAR(255) NOT NULL DEFAULT '',
            referencia VARCHAR(160) NOT NULL DEFAULT '',
            chave_idempotencia VARCHAR(160) NOT NULL,
            hash_requisicao VARCHAR(64) NOT NULL DEFAULT '',
            provedor_id VARCHAR(80) NULL,
            provedor_cliente_id VARCHAR(80) NOT NULL DEFAULT '',
            link_pagamento VARCHAR(1024) NOT NULL DEFAULT '',
            pix_copia_cola TEXT NOT NULL,
            pix_qr_base64 MEDIUMTEXT NOT NULL,
            boleto_url VARCHAR(1024) NOT NULL DEFAULT '',
            boleto_linha_digitavel VARCHAR(80) NOT NULL DEFAULT '',
            vencimento_em DATETIME NULL,
            pago_em DATETIME NULL,
            origem VARCHAR(40) NOT NULL DEFAULT '',
            origem_id VARCHAR(80) NOT NULL DEFAULT '',
            cliente_nome VARCHAR(180) NOT NULL DEFAULT '',
            cliente_email VARCHAR(180) NOT NULL DEFAULT '',
            cliente_documento_mascarado VARCHAR(24) NOT NULL DEFAULT '',
            dados_json TEXT NOT NULL,
            erro VARCHAR(500) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_pagamentos_idempotencia (installation_id, chave_idempotencia),
            UNIQUE KEY uq_pagamentos_provedor (provedor, provedor_id),
            KEY idx_pagamentos_inst_status (installation_id, status, created_at),
            KEY idx_pagamentos_referencia (installation_id, referencia)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
}

/* ---------------------------------------------------------------------
 * Banco (padrão do Core, sem depender da ordem de require)
 * ------------------------------------------------------------------- */

function pagamentosDbAll(LocalDbAdapter $db, string $sql, array $params = []): array {
    $st = $db->prepare($sql);
    if ($params) {
        $types = implode('', array_map(
            static fn($p): string => is_int($p) ? 'i' : 's', $params));
        $st->bind_param($types, ...$params);
    }
    $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    return $rows;
}

function pagamentosDbOne(LocalDbAdapter $db, string $sql, array $params = []): ?array {
    $rows = pagamentosDbAll($db, $sql, $params);
    return $rows[0] ?? null;
}

function pagamentosDbExec(LocalDbAdapter $db, string $sql, array $params = []): void {
    $st = $db->prepare($sql);
    if ($params) {
        $types = implode('', array_map(
            static fn($p): string => is_int($p) ? 'i' : 's', $params));
        $st->bind_param($types, ...$params);
    }
    $st->execute();
    $st->close();
}

/* ---------------------------------------------------------------------
 * Configuração por instalação
 * ------------------------------------------------------------------- */

/** Campos de segredo (cifrados, mascarados em toda leitura). */
function pagamentosConfigSegredos(): array {
    return ['mp_access_token', 'mp_webhook_secret',
        'asaas_api_key', 'asaas_webhook_token'];
}

function pagamentosConfigPadrao(): array {
    return [
        'ativo' => false,
        'provedor_padrao' => 'mercadopago',
        'ambiente' => 'producao', // producao|sandbox (Asaas: URL; MP: init_point)
        'metodos' => ['pix', 'cartao', 'boleto', 'link'],
        'webhook_url' => '',
        'retorno_url' => '',
        'pix_expiracao_minutos' => 30,
        'boleto_vencimento_dias' => 3,
        'parcelas_max' => 12,
        'mp_public_key' => '',
        'mp_access_token' => '',
        'mp_webhook_secret' => '',
        'asaas_api_key' => '',
        'asaas_webhook_token' => '',
    ];
}

/** Chave gravada na central (prefixo pag_ p/ conviver no slug). */
function pagamentosConfigChave(string $campo): string {
    return 'pag_' . $campo;
}

function pagamentosNormalizarProvedor($valor): string {
    $v = strtolower(trim((string)$valor));
    $v = str_replace([' ', '-'], '_', $v);
    if (in_array($v, ['mercadopago', 'mercado_pago', 'mp'], true)) return 'mercadopago';
    if ($v === 'asaas') return 'asaas';
    return '';
}

function pagamentosNormalizarMetodo($valor): string {
    $v = strtolower(trim((string)$valor));
    $v = str_replace([' ', '-'], '_', $v);
    $mapa = [
        'pix' => 'pix', 'cartao' => 'cartao', 'cartão' => 'cartao',
        'credito' => 'cartao', 'credit_card' => 'cartao', 'card' => 'cartao',
        'boleto' => 'boleto', 'ticket' => 'boleto',
        'link' => 'link', 'link_pagamento' => 'link', 'checkout' => 'link',
    ];
    return $mapa[$v] ?? '';
}

/** URL de webhook/retorno: https (http só localhost, p/ teste). */
function pagamentosUrlValida(string $url): bool {
    if ($url === '') return true;
    $p = parse_url($url);
    if (!$p || empty($p['host'])) return false;
    $scheme = strtolower((string)($p['scheme'] ?? ''));
    if ($scheme === 'https') return true;
    $host = strtolower(trim((string)$p['host'], '[]'));
    return $scheme === 'http'
        && in_array($host, ['localhost', '127.0.0.1', '::1'], true);
}

/**
 * Normaliza uma config recebida (formulário/API). Aceita parcial:
 * campo ausente mantém o atual (ou o padrão). Segredo vazio ou com a
 * máscara mantém o gravado — limpar segredo é explícito, via
 * 'limpar_segredos' => ['mp_access_token', ...] em pagamentosConfigSalvar.
 * Retorna ['ok'=>bool,'erro'=>string,'config'=>array].
 */
function pagamentosConfigNormalizar(array $entrada, ?array $atual = null): array {
    $cfg = array_merge(pagamentosConfigPadrao(), $atual ?? []);
    $erro = static fn(string $m): array => ['ok' => false, 'erro' => $m, 'config' => []];

    if (array_key_exists('ativo', $entrada)) {
        $cfg['ativo'] = filter_var($entrada['ativo'], FILTER_VALIDATE_BOOLEAN);
    }
    if (array_key_exists('provedor_padrao', $entrada)
            || array_key_exists('provedor', $entrada)) {
        $p = pagamentosNormalizarProvedor(
            $entrada['provedor_padrao'] ?? $entrada['provedor']);
        if ($p === '') return $erro('Provedor inválido. Use Mercado Pago ou Asaas.');
        $cfg['provedor_padrao'] = $p;
    }
    if (array_key_exists('ambiente', $entrada)) {
        $a = strtolower(trim((string)$entrada['ambiente']));
        if (!in_array($a, ['producao', 'produção', 'sandbox', 'teste'], true)) {
            return $erro('Ambiente inválido. Use produção ou sandbox.');
        }
        $cfg['ambiente'] = in_array($a, ['sandbox', 'teste'], true) ? 'sandbox' : 'producao';
    }
    if (array_key_exists('metodos', $entrada)) {
        $lista = is_array($entrada['metodos'])
            ? $entrada['metodos']
            : explode(',', (string)$entrada['metodos']);
        $metodos = [];
        foreach ($lista as $m) {
            $n = pagamentosNormalizarMetodo($m);
            if ($n !== '' && !in_array($n, $metodos, true)) $metodos[] = $n;
        }
        if (!$metodos) return $erro('Selecione ao menos um método de pagamento.');
        $cfg['metodos'] = $metodos;
    }
    foreach (['webhook_url', 'retorno_url'] as $campo) {
        if (array_key_exists($campo, $entrada)) {
            $url = trim((string)$entrada[$campo]);
            if (!pagamentosUrlValida($url)) {
                return $erro('URL inválida: use https:// (http só em localhost).');
            }
            $cfg[$campo] = $url;
        }
    }
    $limites = ['pix_expiracao_minutos' => [5, 10080],
        'boleto_vencimento_dias' => [0, 90], 'parcelas_max' => [1, 21]];
    foreach ($limites as $campo => [$min, $max]) {
        if (array_key_exists($campo, $entrada)) {
            $cfg[$campo] = max($min, min($max, (int)$entrada[$campo]));
        }
    }
    if (array_key_exists('mp_public_key', $entrada)) {
        $cfg['mp_public_key'] = trim((string)$entrada['mp_public_key']);
    }
    foreach (pagamentosConfigSegredos() as $campo) {
        if (!array_key_exists($campo, $entrada)) continue;
        $v = trim((string)$entrada[$campo]);
        // Vazio/máscara = manter o gravado (formulário nunca recebe o claro).
        if ($v === '' || $v === pagamentosMascara()) continue;
        $cfg[$campo] = $v;
    }
    return ['ok' => true, 'erro' => '', 'config' => $cfg];
}

function pagamentosMascara(): string {
    return function_exists('moduleConfigSecretMask')
        ? moduleConfigSecretMask() : '••••••••';
}

/** Config com segredos mascarados + flag *_configurado (p/ tela/API). */
function pagamentosConfigMascarar(array $config): array {
    $out = array_merge(pagamentosConfigPadrao(), $config);
    foreach (pagamentosConfigSegredos() as $campo) {
        $tem = trim((string)($out[$campo] ?? '')) !== '';
        $out[$campo] = $tem ? pagamentosMascara() : '';
        $out[$campo . '_configurado'] = $tem;
    }
    return $out;
}

/** Valores gravados na central p/ esta instalação: [campo => valor]. */
function pagamentosConfigGravada(LocalDbAdapter $db, int $installationId): array {
    if (function_exists('ensureModuleConfigSchema')) {
        ensureModuleConfigSchema($db);
    }
    $gravado = [];
    if (function_exists('moduleConfigStoredValues')) {
        $gravado = moduleConfigStoredValues(
            $db, $installationId, PAGAMENTOS_CONFIG_SLUG);
    } else {
        foreach (pagamentosDbAll($db,
                'SELECT config_key, value_json FROM ext_module_config_values
                 WHERE installation_id = ? AND module_slug = ?',
                [$installationId, PAGAMENTOS_CONFIG_SLUG]) as $row) {
            $gravado[(string)$row['config_key']] =
                json_decode((string)($row['value_json'] ?? 'null'), true);
        }
    }
    $out = [];
    foreach (array_keys(pagamentosConfigPadrao()) as $campo) {
        $chave = pagamentosConfigChave($campo);
        if (array_key_exists($chave, $gravado)) $out[$campo] = $gravado[$chave];
    }
    return $out;
}

/** Config completa COM segredos decifrados — só servidor do Painel. */
function pagamentosConfigComSegredos(LocalDbAdapter $db, array $cfg, int $installationId): array {
    $gravada = pagamentosConfigGravada($db, $installationId);
    $segredos = [];
    foreach (pagamentosConfigSegredos() as $campo) {
        $chave = pagamentosConfigChave($campo);
        if (function_exists('moduleConfigSecretValue')) {
            $segredos[$campo] = moduleConfigSecretValue(
                $db, $cfg, $installationId, PAGAMENTOS_CONFIG_SLUG, $chave);
        } else {
            $raw = $gravada[$campo] ?? '';
            $segredos[$campo] = (is_string($raw) && str_starts_with($raw, 'v2.'))
                ? decryptTokenCfg($raw, $cfg,
                    'config:' . PAGAMENTOS_CONFIG_SLUG . ':' . $chave)
                : '';
        }
        unset($gravada[$campo]); // nunca deixar o cifrado vazar p/ fora
    }
    $norm = pagamentosConfigNormalizar(array_merge($gravada, $segredos));
    return $norm['ok'] ? $norm['config'] : pagamentosConfigPadrao();
}

/**
 * Config p/ tela/API: segredos mascarados. É esta que o principal
 * devolve; a com segredos é interna deste backend.
 */
function pagamentosConfigObter(LocalDbAdapter $db, array $cfg, int $installationId): array {
    return pagamentosConfigMascarar(
        pagamentosConfigComSegredos($db, $cfg, $installationId));
}

/**
 * Salva config (parcial) da instalação. Segredo novo é cifrado;
 * vazio/máscara mantém; 'limpar_segredos' => [campo,...] apaga.
 * Retorna ['ok','erro','config'=>mascarada].
 */
function pagamentosConfigSalvar(LocalDbAdapter $db, array $cfg, int $installationId,
        array $entrada, string $ator = ''): array {
    $atual = pagamentosConfigComSegredos($db, $cfg, $installationId);
    $norm = pagamentosConfigNormalizar($entrada, $atual);
    if (!$norm['ok']) return ['ok' => false, 'erro' => $norm['erro'], 'config' => []];
    $nova = $norm['config'];
    $limpar = is_array($entrada['limpar_segredos'] ?? null)
        ? $entrada['limpar_segredos'] : [];
    foreach ($limpar as $campo) {
        if (in_array($campo, pagamentosConfigSegredos(), true)) $nova[$campo] = '';
    }
    if (function_exists('ensureModuleConfigSchema')) {
        ensureModuleConfigSchema($db);
    }
    foreach ($nova as $campo => $valor) {
        $gravado = $valor;
        if (in_array($campo, pagamentosConfigSegredos(), true)) {
            if ((string)$valor === '') {
                $gravado = '';
            } else {
                $gravado = encryptTokenCfg((string)$valor, $cfg,
                    'config:' . PAGAMENTOS_CONFIG_SLUG . ':'
                    . pagamentosConfigChave($campo));
                if ($gravado === '') {
                    return ['ok' => false,
                        'erro' => 'Não foi possível cifrar o segredo. Verifique a chave do Painel.',
                        'config' => []];
                }
            }
        }
        $json = json_encode($gravado, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $chave = pagamentosConfigChave($campo);
        if ($db->driver === 'sqlite') {
            pagamentosDbExec($db,
                'INSERT INTO ext_module_config_values
                 (installation_id, module_slug, config_key, value_json, updated_by, updated_at)
                 VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
                 ON CONFLICT(installation_id, module_slug, config_key)
                 DO UPDATE SET value_json = excluded.value_json,
                     updated_by = excluded.updated_by, updated_at = CURRENT_TIMESTAMP',
                [$installationId, PAGAMENTOS_CONFIG_SLUG, $chave, $json, $ator]);
        } else {
            pagamentosDbExec($db,
                'INSERT INTO ext_module_config_values
                 (installation_id, module_slug, config_key, value_json, updated_by)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE value_json = VALUES(value_json),
                     updated_by = VALUES(updated_by)',
                [$installationId, PAGAMENTOS_CONFIG_SLUG, $chave, $json, $ator]);
        }
    }
    return ['ok' => true, 'erro' => '',
        'config' => pagamentosConfigMascarar($nova)];
}

/* ---------------------------------------------------------------------
 * Validações de entrada (cartão, documento, valor)
 * ------------------------------------------------------------------- */

/**
 * Recusa qualquer campo de cartão (recursivo) e número de cartão
 * solto em texto (Luhn). Retorna mensagem de erro ou '' se limpo.
 * Cartão é só pelo checkout hospedado do gateway.
 */
function pagamentosRecusarCartao(array $dados, string $caminho = ''): string {
    $permitidos = ['aceitacartao', 'cartaoabilitado', 'cartaoativo'];
    foreach ($dados as $chave => $valor) {
        $norm = preg_replace('/[^a-z0-9]/', '',
            strtolower((string)$chave)) ?? '';
        if (is_string($chave) && !in_array($norm, $permitidos, true)
                && preg_match('/cartao|card|cvv|cvc|codigoseguranca|'
                    . 'nomeimpresso|track[12]|^pan$/', $norm)) {
            return 'Dados de cartão não são aceitos aqui. '
                . 'O cartão é digitado só na página do provedor.';
        }
        if (is_array($valor)) {
            $erro = pagamentosRecusarCartao($valor, $caminho . $chave . '.');
            if ($erro !== '') return $erro;
        } elseif (is_string($valor)
                && !in_array($norm, ['documento', 'cpf', 'cnpj', 'telefone',
                    'celular', 'chaveidempotencia', 'referencia', 'origemid',
                    'webhookurl', 'retornourl', 'email'], true)
                && pagamentosPareceNumeroCartao($valor)) {
            return 'Dados de cartão não são aceitos aqui. '
                . 'O cartão é digitado só na página do provedor.';
        }
    }
    return '';
}

/** Sequência de 13–19 dígitos (com espaços/hífens) válida no Luhn. */
function pagamentosPareceNumeroCartao(string $texto): bool {
    if (!preg_match_all('/(?<!\d)(?:\d[ -]?){12,18}\d(?!\d)/', $texto, $m)) {
        return false;
    }
    foreach ($m[0] as $candidato) {
        $digitos = preg_replace('/\D/', '', $candidato) ?? '';
        $n = strlen($digitos);
        if ($n < 13 || $n > 19) continue;
        $soma = 0;
        for ($i = 0; $i < $n; $i++) {
            $d = (int)$digitos[$n - 1 - $i];
            if ($i % 2 === 1) {
                $d *= 2;
                if ($d > 9) $d -= 9;
            }
            $soma += $d;
        }
        if ($soma % 10 === 0) return true;
    }
    return false;
}

function pagamentosDocumentoValido(string $digitos): bool {
    $n = strlen($digitos);
    if ($n !== 11 && $n !== 14) return false;
    if (preg_match('/^(\d)\1+$/', $digitos)) return false;
    $calc = static function (string $base, int $pesoInicial): int {
        $soma = 0;
        for ($i = 0; $i < strlen($base); $i++) {
            $soma += (int)$base[$i] * ($pesoInicial - $i);
        }
        $r = $soma % 11;
        return $r < 2 ? 0 : 11 - $r;
    };
    if ($n === 11) {
        return $calc(substr($digitos, 0, 9), 10) === (int)$digitos[9]
            && $calc(substr($digitos, 0, 10), 11) === (int)$digitos[10];
    }
    $calcCnpj = static function (string $base): int {
        $soma = 0;
        $peso = strlen($base) - 7;
        for ($i = 0; $i < strlen($base); $i++) {
            $soma += (int)$base[$i] * $peso--;
            if ($peso < 2) $peso = 9;
        }
        $r = $soma % 11;
        return $r < 2 ? 0 : 11 - $r;
    };
    return $calcCnpj(substr($digitos, 0, 12)) === (int)$digitos[12]
        && $calcCnpj(substr($digitos, 0, 13)) === (int)$digitos[13];
}

function pagamentosDocumentoMascarado(string $digitos): string {
    if (strlen($digitos) === 11) return '***.***.***-' . substr($digitos, -2);
    if (strlen($digitos) === 14) return '**.***.***/****-' . substr($digitos, -2);
    return $digitos === '' ? '' : '***';
}

/* ---------------------------------------------------------------------
 * HTTP (injetável) e erro do provedor
 * ------------------------------------------------------------------- */

function pagamentosHttp(string $method, string $url, array $headers,
        ?string $body, ?callable $transporte): array {
    $fn = $transporte ?? ($GLOBALS['pm_pagamentos_http'] ?? null);
    if (is_callable($fn)) {
        $r = $fn($method, $url, $headers, $body);
        return ['status' => (int)($r['status'] ?? 0),
            'data' => is_array($r['data'] ?? null) ? $r['data'] : null,
            'erro' => (string)($r['erro'] ?? '')];
    }
    if (function_exists('integracoesHttp')) {
        return integracoesHttp($method, $url, $headers, $body);
    }
    $headers[] = 'Accept: application/json';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($raw === false) {
            return ['status' => $status, 'data' => null,
                'erro' => 'Não foi possível conectar ao provedor (rede/DNS).'];
        }
        return ['status' => $status,
            'data' => json_decode((string)$raw, true), 'erro' => ''];
    }
    $ctx = stream_context_create(['http' => [
        'method' => strtoupper($method),
        'header' => implode("\r\n", $headers),
        'content' => $body ?? '',
        'timeout' => 20,
        'ignore_errors' => true,
    ], 'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw === false) {
        return ['status' => 0, 'data' => null,
            'erro' => 'Não foi possível conectar ao provedor (rede/DNS).'];
    }
    $status = 0;
    foreach ($http_response_header ?? [] as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d+)#', $h, $mm)) $status = (int)$mm[1];
    }
    return ['status' => $status, 'data' => json_decode($raw, true), 'erro' => ''];
}

/** Erro curto pt-BR a partir da resposta do provedor (sem segredo). */
function pagamentosErroProvedor(string $provedor, array $resposta): string {
    $nome = $provedor === 'asaas' ? 'Asaas' : 'Mercado Pago';
    if (($resposta['erro'] ?? '') !== '') {
        return mb_substr((string)$resposta['erro'], 0, 200);
    }
    $status = (int)($resposta['status'] ?? 0);
    $data = is_array($resposta['data'] ?? null) ? $resposta['data'] : [];
    $detalhe = '';
    if ($provedor === 'asaas') {
        $detalhe = (string)($data['errors'][0]['description'] ?? '');
    } else {
        $detalhe = (string)($data['cause'][0]['description']
            ?? $data['message'] ?? '');
    }
    $detalhe = trim(preg_replace('/\s+/', ' ', $detalhe) ?? '');
    if ($status === 401 || $status === 403) {
        return $nome . ' recusou a chave configurada. Confira em Configurações.';
    }
    if ($status === 404) return $nome . ': cobrança não encontrada.';
    if ($status >= 500 || $status === 0) {
        return $nome . ' indisponível agora. Tente de novo em instantes.';
    }
    return $detalhe !== ''
        ? $nome . ': ' . mb_substr($detalhe, 0, 180)
        : $nome . ' recusou a solicitação (HTTP ' . $status . ').';
}

function pagamentosHttpOk(array $resposta): bool {
    $s = (int)($resposta['status'] ?? 0);
    return $s >= 200 && $s < 300 && is_array($resposta['data'] ?? null);
}

/* ---------------------------------------------------------------------
 * Status
 * ------------------------------------------------------------------- */

function pagamentosMapearStatusMercadoPago(string $status, string $detalhe = ''): string {
    switch (strtolower(trim($status))) {
        case 'approved':
        case 'authorized':
            return 'pago';
        case 'refunded':
        case 'charged_back':
            return 'estornado';
        case 'cancelled':
            return 'cancelado';
        case 'rejected':
            return 'recusado';
        case 'pending':
        case 'in_process':
        case 'in_mediation':
        default:
            return 'pendente';
    }
}

function pagamentosMapearStatusAsaas(string $status): string {
    switch (strtoupper(trim($status))) {
        case 'RECEIVED':
        case 'CONFIRMED':
        case 'RECEIVED_IN_CASH':
        case 'DUNNING_RECEIVED':
            return 'pago';
        case 'REFUNDED':
        case 'REFUND_REQUESTED':
        case 'REFUND_IN_PROGRESS':
        case 'CHARGEBACK_REQUESTED':
        case 'CHARGEBACK_DISPUTE':
        case 'AWAITING_CHARGEBACK_REVERSAL':
            return 'estornado';
        case 'OVERDUE':
            return 'expirado';
        case 'DELETED':
            return 'cancelado';
        default: // PENDING e demais aguardando
            return 'pendente';
    }
}

/** Transição permitida (nunca rebaixa pago; estornado é final). */
function pagamentosStatusPodeMudar(string $atual, string $novo): bool {
    if ($atual === $novo) return true;
    $mapa = [
        'pendente' => PAGAMENTOS_STATUS,
        'pago' => ['estornado'],
        'recusado' => ['pendente', 'pago'],
        'expirado' => ['pago', 'cancelado', 'estornado'],
        'cancelado' => ['pago', 'estornado'],
        'estornado' => [],
    ];
    return in_array($novo, $mapa[$atual] ?? [], true);
}

/* ---------------------------------------------------------------------
 * Linha pública
 * ------------------------------------------------------------------- */

function pagamentosFormatarLinha(array $row): array {
    $dados = json_decode((string)($row['dados_json'] ?? '{}'), true);
    return [
        'id' => (int)$row['id'],
        'installation_id' => (int)$row['installation_id'],
        'provedor' => (string)$row['provedor'],
        'metodo' => (string)$row['metodo'],
        'status' => (string)$row['status'],
        'valor_centavos' => (int)$row['valor_centavos'],
        'moeda' => (string)($row['moeda'] ?? 'BRL'),
        'descricao' => (string)($row['descricao'] ?? ''),
        'referencia' => (string)($row['referencia'] ?? ''),
        'chave_idempotencia' => (string)($row['chave_idempotencia'] ?? ''),
        'provedor_id' => ($row['provedor_id'] ?? null) !== null
            ? (string)$row['provedor_id'] : null,
        'link_pagamento' => (string)($row['link_pagamento'] ?? ''),
        'pix_copia_cola' => (string)($row['pix_copia_cola'] ?? ''),
        'pix_qr_base64' => (string)($row['pix_qr_base64'] ?? ''),
        'boleto_url' => (string)($row['boleto_url'] ?? ''),
        'boleto_linha_digitavel' => (string)($row['boleto_linha_digitavel'] ?? ''),
        'vencimento_em' => $row['vencimento_em'] ?? null,
        'pago_em' => $row['pago_em'] ?? null,
        'origem' => (string)($row['origem'] ?? ''),
        'origem_id' => (string)($row['origem_id'] ?? ''),
        'cliente_nome' => (string)($row['cliente_nome'] ?? ''),
        'cliente_email' => (string)($row['cliente_email'] ?? ''),
        'cliente_documento_mascarado' =>
            (string)($row['cliente_documento_mascarado'] ?? ''),
        'dados' => is_array($dados) ? $dados : [],
        'erro' => (string)($row['erro'] ?? ''),
        'created_at' => $row['created_at'] ?? null,
        'updated_at' => $row['updated_at'] ?? null,
    ];
}

function pagamentosLinhaPorId(LocalDbAdapter $db, int $id): ?array {
    return pagamentosDbOne($db,
        'SELECT * FROM ext_pagamentos WHERE id = ? LIMIT 1', [$id]);
}

function pagamentosAtualizarLinha(LocalDbAdapter $db, int $id, array $campos): array {
    $permitidos = ['status', 'provedor_id', 'provedor_cliente_id',
        'link_pagamento', 'pix_copia_cola', 'pix_qr_base64', 'boleto_url',
        'boleto_linha_digitavel', 'vencimento_em', 'pago_em', 'dados_json',
        'erro'];
    $sets = [];
    $params = [];
    foreach ($campos as $campo => $valor) {
        if (!in_array($campo, $permitidos, true)) continue;
        $sets[] = $campo . ' = ?';
        $params[] = $valor;
    }
    if ($sets) {
        if ($db->driver === 'sqlite') $sets[] = 'updated_at = CURRENT_TIMESTAMP';
        $params[] = $id;
        pagamentosDbExec($db,
            'UPDATE ext_pagamentos SET ' . implode(', ', $sets) . ' WHERE id = ?',
            $params);
    }
    return pagamentosLinhaPorId($db, $id) ?? [];
}

/** Resumo seguro do provedor p/ dados_json (sem pagador/segredo). */
function pagamentosResumoProvedor(array $row, array $data, string $tipoId): array {
    $anterior = json_decode((string)($row['dados_json'] ?? '{}'), true);
    $resumo = is_array($anterior) ? $anterior : [];
    $resumo['tipo_id'] = $tipoId;
    $resumo['status_provedor'] = (string)($data['status'] ?? $resumo['status_provedor'] ?? '');
    if (!empty($data['payment_method_id'])) {
        $resumo['payment_method_id'] = (string)$data['payment_method_id'];
    }
    if (!empty($data['billingType'])) {
        $resumo['billing_type'] = (string)$data['billingType'];
    }
    if (!empty($data['installments'])) {
        $resumo['parcelas'] = (int)$data['installments'];
    }
    if (!empty($data['paymentLink'])) {
        $resumo['link_id'] = (string)$data['paymentLink'];
    }
    return $resumo;
}

/**
 * Aplica dados confirmados do provedor na linha (status, links, Pix,
 * boleto, vencimento, pago_em). Valor divergente nunca marca pago.
 * Retorna ['ok'=>bool,'erro'=>string,'linha'=>array].
 */
function pagamentosAplicarProvedor(LocalDbAdapter $db, array $row,
        string $novoStatus, array $data, string $tipoId, array $extras = []): array {
    $valorProvedor = $extras['valor_centavos'] ?? null;
    $erro = '';
    if ($valorProvedor !== null
            && (int)$valorProvedor !== (int)$row['valor_centavos']) {
        $erro = 'Valor confirmado pelo provedor difere do cobrado. '
            . 'Pagamento não baixado; confira no provedor.';
        if ($novoStatus === 'pago') $novoStatus = (string)$row['status'];
    }
    if (!pagamentosStatusPodeMudar((string)$row['status'], $novoStatus)) {
        $novoStatus = (string)$row['status'];
    }
    $campos = [
        'status' => $novoStatus,
        'dados_json' => json_encode(
            pagamentosResumoProvedor($row, $data, $tipoId),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'erro' => $erro,
    ];
    foreach (['provedor_id', 'provedor_cliente_id', 'link_pagamento',
            'pix_copia_cola', 'pix_qr_base64', 'boleto_url',
            'boleto_linha_digitavel', 'vencimento_em'] as $campo) {
        if (array_key_exists($campo, $extras) && $extras[$campo] !== null
                && $extras[$campo] !== '') {
            $campos[$campo] = $extras[$campo];
        }
    }
    if ($novoStatus === 'pago' && empty($row['pago_em'])) {
        $campos['pago_em'] = $extras['pago_em'] ?? gmdate('Y-m-d H:i:s');
    }
    $linha = pagamentosAtualizarLinha($db, (int)$row['id'], $campos);
    return ['ok' => $erro === '', 'erro' => $erro, 'linha' => $linha];
}

/* ---------------------------------------------------------------------
 * Provedores — criação
 * ------------------------------------------------------------------- */

function pagamentosBaseAsaas(array $config): string {
    return ($config['ambiente'] ?? '') === 'sandbox'
        ? 'https://api-sandbox.asaas.com/v3'
        : 'https://api.asaas.com/v3';
}

function pagamentosHeadersMp(array $config, string $idempotencia = ''): array {
    $headers = [
        'Authorization: Bearer ' . (string)$config['mp_access_token'],
        'Content-Type: application/json',
    ];
    if ($idempotencia !== '') $headers[] = 'X-Idempotency-Key: ' . $idempotencia;
    return $headers;
}

function pagamentosHeadersAsaas(array $config): array {
    return [
        'access_token: ' . (string)$config['asaas_api_key'],
        'Content-Type: application/json',
        'User-Agent: PAINEL-Master',
    ];
}

/** notification_url com provedor+instalação p/ a rota do principal. */
function pagamentosWebhookUrl(array $config, array $pedido): string {
    $url = trim((string)($pedido['webhook_url'] ?? ''));
    if ($url === '') $url = trim((string)($config['webhook_url'] ?? ''));
    if ($url === '') return '';
    $sep = str_contains($url, '?') ? '&' : '?';
    if (!str_contains($url, 'provedor=')) {
        $url .= $sep . 'provedor=' . $pedido['provedor']
            . '&instalacao=' . (int)$pedido['installation_id'];
    }
    return $url;
}

/**
 * Cria no Mercado Pago. Retorna ['ok','erro','status','data','tipo_id','extras'].
 * Pix/boleto: /v1/payments. Cartão/link: Checkout Pro (hospedado).
 */
function pagamentosCriarMercadoPago(array $config, array $pedido,
        ?callable $transporte): array {
    $valor = ((int)$pedido['valor_centavos']) / 100;
    $cliente = $pedido['cliente'];
    $webhook = pagamentosWebhookUrl($config, $pedido);
    $idem = hash('sha256', $pedido['installation_id'] . '|'
        . $pedido['chave_idempotencia']);

    if (in_array($pedido['metodo'], ['cartao', 'link'], true)) {
        $itens = [];
        $soma = 0;
        foreach ($pedido['itens'] as $item) {
            $qtd = max(1, (int)($item['quantidade'] ?? 1));
            $unit = (int)($item['valor_centavos'] ?? 0);
            if ($unit <= 0) continue;
            $soma += $qtd * $unit;
            $itens[] = [
                'title' => mb_substr((string)($item['titulo']
                    ?? $item['nome'] ?? $pedido['descricao']), 0, 120),
                'quantity' => $qtd,
                'unit_price' => $unit / 100,
                'currency_id' => 'BRL',
            ];
        }
        if (!$itens || $soma !== (int)$pedido['valor_centavos']) {
            $itens = [[
                'title' => mb_substr($pedido['descricao'], 0, 120),
                'quantity' => 1,
                'unit_price' => $valor,
                'currency_id' => 'BRL',
            ]];
        }
        $body = [
            'items' => $itens,
            'external_reference' => $pedido['referencia'],
            'statement_descriptor' => mb_substr($pedido['descricao'], 0, 22),
            'payment_methods' => [
                'installments' => max(1, (int)$pedido['parcelas']),
            ],
        ];
        if ($pedido['metodo'] === 'cartao') {
            // Só cartão na página hospedada (sem Pix/boleto).
            $body['payment_methods']['excluded_payment_types'] = [
                ['id' => 'ticket'], ['id' => 'atm'],
                ['id' => 'bank_transfer'],
            ];
        }
        if ($cliente['email'] !== '') {
            $body['payer'] = ['email' => $cliente['email']];
            if ($cliente['nome'] !== '') $body['payer']['name'] = $cliente['nome'];
        }
        if ($webhook !== '') $body['notification_url'] = $webhook;
        $retorno = trim((string)($pedido['retorno_url'] ?? ''));
        if ($retorno === '') {
            $retorno = trim((string)($config['retorno_url'] ?? ''));
        }
        if ($retorno !== '') {
            $body['back_urls'] = ['success' => $retorno,
                'failure' => $retorno, 'pending' => $retorno];
            if (str_starts_with(strtolower($retorno), 'https://')) {
                $body['auto_return'] = 'approved';
            }
        }
        if (!empty($pedido['vencimento_ts'])) {
            $body['expires'] = true;
            $body['expiration_date_to'] =
                date('c', (int)$pedido['vencimento_ts']);
        }
        $r = pagamentosHttp('POST',
            'https://api.mercadopago.com/checkout/preferences',
            pagamentosHeadersMp($config, $idem),
            json_encode($body, JSON_UNESCAPED_UNICODE), $transporte);
        if (!pagamentosHttpOk($r)) {
            return ['ok' => false,
                'erro' => pagamentosErroProvedor('mercadopago', $r)];
        }
        $data = $r['data'];
        $link = ($config['ambiente'] ?? '') === 'sandbox'
            && !empty($data['sandbox_init_point'])
            ? (string)$data['sandbox_init_point']
            : (string)($data['init_point'] ?? '');
        return ['ok' => true, 'erro' => '', 'status' => 'pendente',
            'data' => $data, 'tipo_id' => 'preferencia',
            'extras' => [
                'provedor_id' => (string)($data['id'] ?? ''),
                'link_pagamento' => $link,
                'vencimento_em' => !empty($pedido['vencimento_ts'])
                    ? gmdate('Y-m-d H:i:s', (int)$pedido['vencimento_ts']) : null,
            ]];
    }

    // Pix / boleto direto.
    $payer = ['email' => $cliente['email']];
    if ($cliente['nome'] !== '') {
        $partes = preg_split('/\s+/', trim($cliente['nome']), 2) ?: [];
        $payer['first_name'] = $partes[0] ?? '';
        $payer['last_name'] = $partes[1] ?? ($partes[0] ?? '');
    }
    if ($cliente['documento'] !== '') {
        $payer['identification'] = [
            'type' => strlen($cliente['documento']) === 14 ? 'CNPJ' : 'CPF',
            'number' => $cliente['documento'],
        ];
    }
    if ($pedido['metodo'] === 'boleto' && !empty($cliente['endereco'])) {
        $e = $cliente['endereco'];
        $payer['address'] = array_filter([
            'zip_code' => preg_replace('/\D/', '', (string)($e['cep'] ?? '')),
            'street_name' => (string)($e['rua'] ?? ''),
            'street_number' => (string)($e['numero'] ?? ''),
            'neighborhood' => (string)($e['bairro'] ?? ''),
            'city' => (string)($e['cidade'] ?? ''),
            'federal_unit' => strtoupper((string)($e['uf'] ?? '')),
        ], static fn($v): bool => $v !== '');
    }
    $body = [
        'transaction_amount' => $valor,
        'description' => mb_substr($pedido['descricao'], 0, 255),
        'payment_method_id' => $pedido['metodo'] === 'pix' ? 'pix' : 'bolbradesco',
        'payer' => $payer,
        'external_reference' => $pedido['referencia'],
    ];
    if ($webhook !== '') $body['notification_url'] = $webhook;
    if (!empty($pedido['vencimento_ts'])) {
        $body['date_of_expiration'] = date('c', (int)$pedido['vencimento_ts']);
    }
    $r = pagamentosHttp('POST', 'https://api.mercadopago.com/v1/payments',
        pagamentosHeadersMp($config, $idem),
        json_encode($body, JSON_UNESCAPED_UNICODE), $transporte);
    if (!pagamentosHttpOk($r)) {
        return ['ok' => false, 'erro' => pagamentosErroProvedor('mercadopago', $r)];
    }
    return pagamentosResultadoPagamentoMp($r['data'], $pedido);
}

/** Extrai status/links/Pix/boleto de um pagamento do Mercado Pago. */
function pagamentosResultadoPagamentoMp(array $data, array $pedido = []): array {
    $tx = is_array($data['point_of_interaction']['transaction_data'] ?? null)
        ? $data['point_of_interaction']['transaction_data'] : [];
    $detalhes = is_array($data['transaction_details'] ?? null)
        ? $data['transaction_details'] : [];
    $boletoUrl = (string)($detalhes['external_resource_url'] ?? '');
    $status = pagamentosMapearStatusMercadoPago(
        (string)($data['status'] ?? ''), (string)($data['status_detail'] ?? ''));
    $vencimento = !empty($data['date_of_expiration'])
        ? gmdate('Y-m-d H:i:s', strtotime((string)$data['date_of_expiration']))
        : (!empty($pedido['vencimento_ts'])
            ? gmdate('Y-m-d H:i:s', (int)$pedido['vencimento_ts']) : null);
    if ($status === 'pendente' && $vencimento !== null
            && strtotime($vencimento . ' UTC') < time()
            && ($pedido['metodo'] ?? '') === 'pix') {
        $status = 'expirado';
    }
    return ['ok' => true, 'erro' => '', 'status' => $status,
        'data' => $data, 'tipo_id' => 'pagamento',
        'extras' => [
            'provedor_id' => (string)($data['id'] ?? ''),
            'link_pagamento' => (string)($tx['ticket_url'] ?? $boletoUrl),
            'pix_copia_cola' => (string)($tx['qr_code'] ?? ''),
            'pix_qr_base64' => (string)($tx['qr_code_base64'] ?? ''),
            'boleto_url' => $boletoUrl,
            'vencimento_em' => $vencimento,
            'pago_em' => !empty($data['date_approved'])
                ? gmdate('Y-m-d H:i:s', strtotime((string)$data['date_approved']))
                : null,
            'valor_centavos' => isset($data['transaction_amount'])
                ? (int)round(((float)$data['transaction_amount']) * 100) : null,
            'referencia' => (string)($data['external_reference'] ?? ''),
        ]];
}

/** Cliente Asaas: reaproveita por documento ou cria. '' + erro se falhar. */
function pagamentosClienteAsaas(array $config, array $pedido,
        ?callable $transporte): array {
    if (!empty($pedido['provedor_cliente_id'])) {
        return ['ok' => true, 'id' => (string)$pedido['provedor_cliente_id']];
    }
    $base = pagamentosBaseAsaas($config);
    $cliente = $pedido['cliente'];
    if ($cliente['documento'] !== '') {
        $r = pagamentosHttp('GET',
            $base . '/customers?cpfCnpj=' . urlencode($cliente['documento']),
            pagamentosHeadersAsaas($config), null, $transporte);
        if (pagamentosHttpOk($r) && !empty($r['data']['data'][0]['id'])) {
            return ['ok' => true, 'id' => (string)$r['data']['data'][0]['id']];
        }
    }
    $body = array_filter([
        'name' => $cliente['nome'],
        'cpfCnpj' => $cliente['documento'],
        'email' => $cliente['email'],
        'mobilePhone' => preg_replace('/\D/', '', $cliente['telefone']),
        'externalReference' => $cliente['documento'] !== ''
            ? 'doc:' . $cliente['documento'] : '',
        'notificationDisabled' => true,
    ], static fn($v): bool => $v !== '' && $v !== null);
    $r = pagamentosHttp('POST', $base . '/customers',
        pagamentosHeadersAsaas($config),
        json_encode($body, JSON_UNESCAPED_UNICODE), $transporte);
    if (!pagamentosHttpOk($r) || empty($r['data']['id'])) {
        return ['ok' => false, 'id' => '',
            'erro' => pagamentosErroProvedor('asaas', $r)];
    }
    return ['ok' => true, 'id' => (string)$r['data']['id']];
}

/**
 * Cria no Asaas. Pix/boleto: /payments (+ QR/linha digitável).
 * Cartão/link: /paymentLinks (página hospedada do Asaas).
 * $reconciliar: repetição após falha — procura por externalReference
 * antes de criar outra, p/ não duplicar.
 */
function pagamentosCriarAsaas(array $config, array $pedido,
        ?callable $transporte, bool $reconciliar = false): array {
    $base = pagamentosBaseAsaas($config);
    $valor = ((int)$pedido['valor_centavos']) / 100;

    if (in_array($pedido['metodo'], ['cartao', 'link'], true)) {
        $dias = max(1, (int)ceil(
            (((int)($pedido['vencimento_ts'] ?? time())) - time()) / 86400));
        $body = [
            'name' => mb_substr($pedido['descricao'], 0, 100),
            'description' => mb_substr($pedido['descricao'], 0, 500),
            'value' => $valor,
            'billingType' => $pedido['metodo'] === 'cartao'
                ? 'CREDIT_CARD' : 'UNDEFINED',
            'chargeType' => 'DETACHED',
            'dueDateLimitDays' => $dias,
            'notificationEnabled' => false,
        ];
        if ((int)$pedido['parcelas'] > 1) {
            $body['maxInstallmentCount'] = (int)$pedido['parcelas'];
        }
        $r = pagamentosHttp('POST', $base . '/paymentLinks',
            pagamentosHeadersAsaas($config),
            json_encode($body, JSON_UNESCAPED_UNICODE), $transporte);
        if (!pagamentosHttpOk($r)) {
            return ['ok' => false, 'erro' => pagamentosErroProvedor('asaas', $r)];
        }
        $data = $r['data'];
        return ['ok' => true, 'erro' => '', 'status' => 'pendente',
            'data' => $data, 'tipo_id' => 'link',
            'extras' => [
                'provedor_id' => (string)($data['id'] ?? ''),
                'link_pagamento' => (string)($data['url'] ?? ''),
                'vencimento_em' => !empty($pedido['vencimento_ts'])
                    ? gmdate('Y-m-d H:i:s', (int)$pedido['vencimento_ts']) : null,
            ]];
    }

    if ($reconciliar) {
        $r = pagamentosHttp('GET', $base . '/payments?externalReference='
            . urlencode($pedido['referencia']),
            pagamentosHeadersAsaas($config), null, $transporte);
        if (pagamentosHttpOk($r)) {
            foreach ((array)($r['data']['data'] ?? []) as $existente) {
                if (is_array($existente)
                        && (int)round(((float)($existente['value'] ?? 0)) * 100)
                            === (int)$pedido['valor_centavos']) {
                    return pagamentosResultadoPagamentoAsaas(
                        $config, $existente, $pedido, $transporte);
                }
            }
        }
    }

    $cliente = pagamentosClienteAsaas($config, $pedido, $transporte);
    if (!$cliente['ok']) return ['ok' => false, 'erro' => $cliente['erro']];
    $body = [
        'customer' => $cliente['id'],
        'billingType' => $pedido['metodo'] === 'pix' ? 'PIX' : 'BOLETO',
        'value' => $valor,
        'dueDate' => date('Y-m-d', (int)($pedido['vencimento_ts'] ?? time())),
        'description' => mb_substr($pedido['descricao'], 0, 500),
        'externalReference' => $pedido['referencia'],
        'postalService' => false,
    ];
    $r = pagamentosHttp('POST', $base . '/payments',
        pagamentosHeadersAsaas($config),
        json_encode($body, JSON_UNESCAPED_UNICODE), $transporte);
    if (!pagamentosHttpOk($r)) {
        return ['ok' => false, 'erro' => pagamentosErroProvedor('asaas', $r)];
    }
    $resultado = pagamentosResultadoPagamentoAsaas(
        $config, $r['data'], $pedido, $transporte);
    $resultado['extras']['provedor_cliente_id'] = $cliente['id'];
    return $resultado;
}

/** Extrai status/links e busca QR Pix / linha digitável no Asaas. */
function pagamentosResultadoPagamentoAsaas(array $config, array $data,
        array $pedido, ?callable $transporte): array {
    $base = pagamentosBaseAsaas($config);
    $id = (string)($data['id'] ?? '');
    $extras = [
        'provedor_id' => $id,
        'provedor_cliente_id' => (string)($data['customer'] ?? ''),
        'link_pagamento' => (string)($data['invoiceUrl'] ?? ''),
        'boleto_url' => (string)($data['bankSlipUrl'] ?? ''),
        'vencimento_em' => !empty($data['dueDate'])
            ? $data['dueDate'] . ' 23:59:59' : null,
        'pago_em' => null,
        'valor_centavos' => isset($data['value'])
            ? (int)round(((float)$data['value']) * 100) : null,
        'referencia' => (string)($data['externalReference'] ?? ''),
    ];
    foreach (['paymentDate', 'clientPaymentDate', 'confirmedDate'] as $campo) {
        if (!empty($data[$campo])) {
            $extras['pago_em'] = $data[$campo] . ' 00:00:00';
            break;
        }
    }
    $status = pagamentosMapearStatusAsaas((string)($data['status'] ?? ''));
    // Detalhes p/ o cliente pagar (falha aqui não invalida a cobrança:
    // invoiceUrl continua valendo e consultar busca de novo).
    if ($id !== '' && $status === 'pendente'
            && (($pedido['metodo'] ?? '') === 'pix'
                || ($data['billingType'] ?? '') === 'PIX')) {
        $r = pagamentosHttp('GET', $base . '/payments/'
            . urlencode($id) . '/pixQrCode',
            pagamentosHeadersAsaas($config), null, $transporte);
        if (pagamentosHttpOk($r)) {
            $extras['pix_copia_cola'] = (string)($r['data']['payload'] ?? '');
            $extras['pix_qr_base64'] = (string)($r['data']['encodedImage'] ?? '');
            if (!empty($r['data']['expirationDate'])) {
                $extras['vencimento_em'] = gmdate('Y-m-d H:i:s',
                    strtotime((string)$r['data']['expirationDate']));
            }
        }
    }
    if ($id !== '' && $status === 'pendente'
            && (($pedido['metodo'] ?? '') === 'boleto'
                || ($data['billingType'] ?? '') === 'BOLETO')) {
        $r = pagamentosHttp('GET', $base . '/payments/'
            . urlencode($id) . '/identificationField',
            pagamentosHeadersAsaas($config), null, $transporte);
        if (pagamentosHttpOk($r)) {
            $extras['boleto_linha_digitavel'] =
                (string)($r['data']['identificationField'] ?? '');
        }
    }
    return ['ok' => true, 'erro' => '', 'status' => $status,
        'data' => $data, 'tipo_id' => 'cobranca', 'extras' => $extras];
}

/* ---------------------------------------------------------------------
 * Criar cobrança (idempotente)
 * ------------------------------------------------------------------- */

/**
 * Normaliza/valida o pedido de cobrança. $dados aceitos:
 * valor_centavos (ou valor em reais), metodo, provedor (opcional),
 * descricao, chave_idempotencia (recomendada: id do pedido),
 * referencia (opcional), origem/origem_id (site|painel|mapos...),
 * cliente [nome,email,documento,telefone,endereco[cep,rua,numero,
 * bairro,cidade,uf]], itens [[titulo,quantidade,valor_centavos]],
 * parcelas, vencimento (data/datetime ou timestamp),
 * webhook_url/retorno_url (opcionais), provedor_cliente_id (Asaas).
 */
function pagamentosNormalizarPedido(array $config, int $installationId,
        array $dados): array {
    $erro = static fn(string $m): array => ['ok' => false, 'erro' => $m];
    $erroCartao = pagamentosRecusarCartao($dados);
    if ($erroCartao !== '') return $erro($erroCartao);

    $valorCentavos = 0;
    if (isset($dados['valor_centavos'])) {
        $valorCentavos = (int)$dados['valor_centavos'];
    } elseif (isset($dados['valor'])) {
        $valorCentavos = (int)round(((float)str_replace(',', '.',
            (string)$dados['valor'])) * 100);
    }
    if ($valorCentavos <= 0) return $erro('Informe um valor maior que zero.');

    $metodo = pagamentosNormalizarMetodo($dados['metodo'] ?? '');
    if ($metodo === '') {
        return $erro('Método inválido. Use Pix, cartão, boleto ou link.');
    }
    if (!in_array($metodo, $config['metodos'], true)) {
        return $erro('Método de pagamento desativado nas configurações.');
    }
    $provedor = pagamentosNormalizarProvedor(
        $dados['provedor'] ?? $config['provedor_padrao']);
    if ($provedor === '') return $erro('Provedor inválido. Use Mercado Pago ou Asaas.');

    $clienteIn = is_array($dados['cliente'] ?? null) ? $dados['cliente'] : [];
    $cliente = [
        'nome' => trim((string)($clienteIn['nome'] ?? $dados['cliente_nome'] ?? '')),
        'email' => strtolower(trim((string)($clienteIn['email']
            ?? $dados['cliente_email'] ?? ''))),
        'documento' => preg_replace('/\D/', '', (string)($clienteIn['documento']
            ?? $clienteIn['cpf_cnpj'] ?? $dados['cliente_documento'] ?? '')) ?? '',
        'telefone' => trim((string)($clienteIn['telefone']
            ?? $clienteIn['celular'] ?? '')),
        'endereco' => is_array($clienteIn['endereco'] ?? null)
            ? $clienteIn['endereco'] : [],
    ];
    if ($cliente['email'] !== ''
            && !filter_var($cliente['email'], FILTER_VALIDATE_EMAIL)) {
        return $erro('E-mail do cliente inválido.');
    }
    if ($cliente['documento'] !== ''
            && !pagamentosDocumentoValido($cliente['documento'])) {
        return $erro('CPF/CNPJ do cliente inválido.');
    }
    // Exigências mínimas de cada provedor/método (erro curto, sem rede).
    if ($provedor === 'mercadopago' && $metodo === 'pix'
            && $cliente['email'] === '') {
        return $erro('Pix pelo Mercado Pago precisa do e-mail do cliente.');
    }
    if ($metodo === 'boleto'
            && ($cliente['nome'] === '' || $cliente['documento'] === '')) {
        return $erro('Boleto precisa de nome e CPF/CNPJ do cliente.');
    }
    if ($provedor === 'mercadopago' && $metodo === 'boleto'
            && $cliente['email'] === '') {
        return $erro('Boleto pelo Mercado Pago precisa do e-mail do cliente.');
    }
    if ($provedor === 'asaas' && in_array($metodo, ['pix', 'boleto'], true)
            && ($cliente['nome'] === '' || $cliente['documento'] === '')) {
        return $erro('Cobrança no Asaas precisa de nome e CPF/CNPJ do cliente.');
    }

    $chave = trim((string)($dados['chave_idempotencia'] ?? ''));
    if ($chave === '') {
        $chave = 'auto-' . bin2hex(random_bytes(16));
    }
    if (mb_strlen($chave) > 160) return $erro('Chave de idempotência muito longa.');
    $referencia = trim((string)($dados['referencia'] ?? ''));
    if ($referencia === '') {
        $referencia = 'pm' . $installationId . '-'
            . substr(hash('sha256', $chave), 0, 32);
    }
    if (mb_strlen($referencia) > 160) return $erro('Referência muito longa.');

    $vencimentoTs = null;
    if (!empty($dados['vencimento'])) {
        $vencimentoTs = is_numeric($dados['vencimento'])
            ? (int)$dados['vencimento']
            : strtotime((string)$dados['vencimento']);
        if (!$vencimentoTs) return $erro('Vencimento inválido.');
    } elseif ($metodo === 'pix') {
        $vencimentoTs = time() + ((int)$config['pix_expiracao_minutos'] * 60);
    } elseif ($metodo === 'boleto') {
        $vencimentoTs = strtotime('+' . (int)$config['boleto_vencimento_dias']
            . ' days 23:59:59');
    } else {
        $vencimentoTs = strtotime('+'
            . max(1, (int)$config['boleto_vencimento_dias']) . ' days 23:59:59');
    }
    if ($vencimentoTs < time() - 86400) return $erro('Vencimento já passou.');

    $parcelas = max(1, min((int)$config['parcelas_max'],
        (int)($dados['parcelas'] ?? $config['parcelas_max'])));
    $descricao = trim((string)($dados['descricao'] ?? ''));
    if ($descricao === '') $descricao = 'Pedido ' . $referencia;

    $pedido = [
        'installation_id' => $installationId,
        'provedor' => $provedor,
        'metodo' => $metodo,
        'valor_centavos' => $valorCentavos,
        'descricao' => mb_substr($descricao, 0, 255),
        'chave_idempotencia' => $chave,
        'referencia' => $referencia,
        'origem' => mb_substr(trim((string)($dados['origem'] ?? '')), 0, 40),
        'origem_id' => mb_substr(trim((string)($dados['origem_id'] ?? '')), 0, 80),
        'cliente' => $cliente,
        'itens' => is_array($dados['itens'] ?? null) ? $dados['itens'] : [],
        'parcelas' => $parcelas,
        'vencimento_ts' => $vencimentoTs,
        'webhook_url' => trim((string)($dados['webhook_url'] ?? '')),
        'retorno_url' => trim((string)($dados['retorno_url'] ?? '')),
        'provedor_cliente_id' => trim((string)($dados['provedor_cliente_id'] ?? '')),
    ];
    foreach (['webhook_url', 'retorno_url'] as $campo) {
        if (!pagamentosUrlValida($pedido[$campo])) {
            return $erro('URL inválida: use https:// (http só em localhost).');
        }
    }
    $pedido['hash_requisicao'] = hash('sha256', (string)json_encode([
        $pedido['provedor'], $pedido['metodo'], $pedido['valor_centavos'],
        $pedido['descricao'], $pedido['referencia'], $pedido['origem'],
        $pedido['origem_id'], $cliente['email'], $cliente['documento'],
    ]));
    return ['ok' => true, 'erro' => '', 'pedido' => $pedido];
}

/**
 * Cria a cobrança (ou devolve a já criada p/ a mesma chave).
 * Retorna ['ok','erro','pagamento'=>linha pública,'reaproveitado'=>bool].
 */
function pagamentosCriarCobranca(LocalDbAdapter $db, array $cfg,
        int $installationId, array $dados, ?callable $transporte = null): array {
    pagamentosEnsureSchema($db);
    $config = pagamentosConfigComSegredos($db, $cfg, $installationId);
    if (empty($config['ativo'])) {
        return ['ok' => false,
            'erro' => 'Pagamentos desativados nas configurações.',
            'pagamento' => null, 'reaproveitado' => false];
    }
    $norm = pagamentosNormalizarPedido($config, $installationId, $dados);
    if (!$norm['ok']) {
        return ['ok' => false, 'erro' => $norm['erro'],
            'pagamento' => null, 'reaproveitado' => false];
    }
    $pedido = $norm['pedido'];
    $segredo = $pedido['provedor'] === 'asaas'
        ? $config['asaas_api_key'] : $config['mp_access_token'];
    if (trim((string)$segredo) === '') {
        return ['ok' => false,
            'erro' => 'Chave do provedor não configurada. Preencha em Configurações.',
            'pagamento' => null, 'reaproveitado' => false];
    }

    $existente = pagamentosDbOne($db,
        'SELECT * FROM ext_pagamentos
         WHERE installation_id = ? AND chave_idempotencia = ? LIMIT 1',
        [$installationId, $pedido['chave_idempotencia']]);
    $reconciliar = false;
    if ($existente) {
        if (!hash_equals((string)$existente['hash_requisicao'],
                $pedido['hash_requisicao'])) {
            return ['ok' => false,
                'erro' => 'Esta chave já foi usada com outros dados. '
                    . 'Use uma chave nova para outra cobrança.',
                'pagamento' => pagamentosFormatarLinha($existente),
                'reaproveitado' => true];
        }
        if (!empty($existente['provedor_id'])) {
            return ['ok' => true, 'erro' => '',
                'pagamento' => pagamentosFormatarLinha($existente),
                'reaproveitado' => true];
        }
        // Tentativa anterior não chegou ao provedor (ou caiu no meio):
        // retoma na mesma linha, sem duplicar.
        $reconciliar = true;
        $row = $existente;
    } else {
        try {
            pagamentosDbExec($db,
                'INSERT INTO ext_pagamentos
                 (installation_id, provedor, metodo, status, valor_centavos,
                  descricao, referencia, chave_idempotencia, hash_requisicao,
                  origem, origem_id, cliente_nome, cliente_email,
                  cliente_documento_mascarado, vencimento_em,
                  pix_copia_cola, pix_qr_base64, dados_json)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'\', \'\', \'{}\')',
                [$installationId, $pedido['provedor'], $pedido['metodo'],
                    'pendente', $pedido['valor_centavos'], $pedido['descricao'],
                    $pedido['referencia'], $pedido['chave_idempotencia'],
                    $pedido['hash_requisicao'], $pedido['origem'],
                    $pedido['origem_id'], $pedido['cliente']['nome'],
                    $pedido['cliente']['email'],
                    pagamentosDocumentoMascarado($pedido['cliente']['documento']),
                    gmdate('Y-m-d H:i:s', (int)$pedido['vencimento_ts'])]);
            $row = pagamentosLinhaPorId($db, $db->lastInsertId());
        } catch (Throwable $e) {
            // Corrida: outra requisição gravou a mesma chave primeiro.
            $row = pagamentosDbOne($db,
                'SELECT * FROM ext_pagamentos
                 WHERE installation_id = ? AND chave_idempotencia = ? LIMIT 1',
                [$installationId, $pedido['chave_idempotencia']]);
            if (!$row) {
                return ['ok' => false,
                    'erro' => 'Não foi possível registrar a cobrança. Tente de novo.',
                    'pagamento' => null, 'reaproveitado' => false];
            }
            if (!empty($row['provedor_id'])) {
                return ['ok' => true, 'erro' => '',
                    'pagamento' => pagamentosFormatarLinha($row),
                    'reaproveitado' => true];
            }
            $reconciliar = true;
        }
    }

    $resultado = $pedido['provedor'] === 'asaas'
        ? pagamentosCriarAsaas($config, $pedido, $transporte, $reconciliar)
        : pagamentosCriarMercadoPago($config, $pedido, $transporte);
    if (!$resultado['ok']) {
        $linha = pagamentosAtualizarLinha($db, (int)$row['id'],
            ['erro' => mb_substr((string)$resultado['erro'], 0, 500)]);
        return ['ok' => false, 'erro' => (string)$resultado['erro'],
            'pagamento' => pagamentosFormatarLinha($linha),
            'reaproveitado' => $reconciliar];
    }
    $aplicado = pagamentosAplicarProvedor($db, $row, $resultado['status'],
        $resultado['data'], $resultado['tipo_id'], $resultado['extras']);
    return ['ok' => $aplicado['ok'], 'erro' => $aplicado['erro'],
        'pagamento' => pagamentosFormatarLinha($aplicado['linha']),
        'reaproveitado' => $reconciliar];
}

/* ---------------------------------------------------------------------
 * Consultar / listar / obter
 * ------------------------------------------------------------------- */

/** Linha por id (int) ou referência/chave/id do provedor (string). */
function pagamentosBuscarLinha(LocalDbAdapter $db, int $installationId,
        $idOuReferencia): ?array {
    pagamentosEnsureSchema($db);
    if (is_int($idOuReferencia) || (is_string($idOuReferencia)
            && ctype_digit($idOuReferencia) && strlen($idOuReferencia) < 10
            && pagamentosDbOne($db,
                'SELECT id FROM ext_pagamentos WHERE id = ? AND installation_id = ?',
                [(int)$idOuReferencia, $installationId]))) {
        return pagamentosDbOne($db,
            'SELECT * FROM ext_pagamentos WHERE id = ? AND installation_id = ? LIMIT 1',
            [(int)$idOuReferencia, $installationId]);
    }
    return pagamentosDbOne($db,
        'SELECT * FROM ext_pagamentos WHERE installation_id = ?
         AND (referencia = ? OR chave_idempotencia = ? OR provedor_id = ?)
         ORDER BY id DESC LIMIT 1',
        [$installationId, (string)$idOuReferencia,
            (string)$idOuReferencia, (string)$idOuReferencia]);
}

function pagamentosObterPagamento(LocalDbAdapter $db, int $installationId,
        $idOuReferencia): ?array {
    $row = pagamentosBuscarLinha($db, $installationId, $idOuReferencia);
    return $row ? pagamentosFormatarLinha($row) : null;
}

/**
 * Confirma o status no provedor e atualiza a linha.
 * Retorna ['ok','erro','pagamento'].
 */
function pagamentosConsultar(LocalDbAdapter $db, array $cfg,
        int $installationId, $idOuReferencia,
        ?callable $transporte = null): array {
    $row = pagamentosBuscarLinha($db, $installationId, $idOuReferencia);
    if (!$row) {
        return ['ok' => false, 'erro' => 'Cobrança não encontrada.',
            'pagamento' => null];
    }
    $config = pagamentosConfigComSegredos($db, $cfg, $installationId);
    $resultado = pagamentosConsultarProvedor($config, $row, $transporte);
    if (!$resultado['ok']) {
        return ['ok' => false, 'erro' => $resultado['erro'],
            'pagamento' => pagamentosFormatarLinha($row)];
    }
    if (!empty($resultado['sem_mudanca'])) {
        // Ex.: link ainda sem pagamento — só expira pelo vencimento local.
        $status = (string)$row['status'];
        if ($status === 'pendente' && !empty($row['vencimento_em'])
                && strtotime((string)$row['vencimento_em'] . ' UTC') < time()) {
            $status = 'expirado';
        }
        $linha = $status !== (string)$row['status']
            ? pagamentosAtualizarLinha($db, (int)$row['id'], ['status' => $status])
            : $row;
        return ['ok' => true, 'erro' => '',
            'pagamento' => pagamentosFormatarLinha($linha)];
    }
    $aplicado = pagamentosAplicarProvedor($db, $row, $resultado['status'],
        $resultado['data'], $resultado['tipo_id'], $resultado['extras']);
    return ['ok' => $aplicado['ok'], 'erro' => $aplicado['erro'],
        'pagamento' => pagamentosFormatarLinha($aplicado['linha'])];
}

/** Consulta crua ao provedor a partir da linha. */
function pagamentosConsultarProvedor(array $config, array $row,
        ?callable $transporte): array {
    $dados = json_decode((string)($row['dados_json'] ?? '{}'), true);
    $tipoId = is_array($dados) ? (string)($dados['tipo_id'] ?? '') : '';
    $provedorId = (string)($row['provedor_id'] ?? '');
    $pedido = ['metodo' => (string)$row['metodo'],
        'referencia' => (string)$row['referencia'],
        'valor_centavos' => (int)$row['valor_centavos']];

    if ($row['provedor'] === 'mercadopago') {
        if ($tipoId === 'preferencia' || $provedorId === '') {
            $r = pagamentosHttp('GET',
                'https://api.mercadopago.com/v1/payments/search'
                . '?external_reference=' . urlencode((string)$row['referencia']),
                pagamentosHeadersMp($config), null, $transporte);
            if (!pagamentosHttpOk($r)) {
                return ['ok' => false,
                    'erro' => pagamentosErroProvedor('mercadopago', $r)];
            }
            $resultados = array_values(array_filter(
                (array)($r['data']['results'] ?? []), 'is_array'));
            if (!$resultados) return ['ok' => true, 'sem_mudanca' => true];
            // Pago ganha; senão o mais recente.
            usort($resultados, static function (array $a, array $b): int {
                $pa = ($a['status'] ?? '') === 'approved' ? 0 : 1;
                $pb = ($b['status'] ?? '') === 'approved' ? 0 : 1;
                return $pa <=> $pb
                    ?: strcmp((string)($b['date_created'] ?? ''),
                        (string)($a['date_created'] ?? ''));
            });
            return pagamentosResultadoPagamentoMp($resultados[0], $pedido);
        }
        $r = pagamentosHttp('GET',
            'https://api.mercadopago.com/v1/payments/' . urlencode($provedorId),
            pagamentosHeadersMp($config), null, $transporte);
        if (!pagamentosHttpOk($r)) {
            return ['ok' => false,
                'erro' => pagamentosErroProvedor('mercadopago', $r)];
        }
        return pagamentosResultadoPagamentoMp($r['data'], $pedido);
    }

    // Asaas
    if ($tipoId === 'link' || $provedorId === '') {
        $r = pagamentosHttp('GET', pagamentosBaseAsaas($config)
            . '/payments?externalReference=' . urlencode((string)$row['referencia']),
            pagamentosHeadersAsaas($config), null, $transporte);
        if (!pagamentosHttpOk($r)) {
            return ['ok' => false, 'erro' => pagamentosErroProvedor('asaas', $r)];
        }
        $resultados = array_values(array_filter(
            (array)($r['data']['data'] ?? []), 'is_array'));
        if (!$resultados) return ['ok' => true, 'sem_mudanca' => true];
        return pagamentosResultadoPagamentoAsaas(
            $config, $resultados[0], $pedido, $transporte);
    }
    $r = pagamentosHttp('GET', pagamentosBaseAsaas($config)
        . '/payments/' . urlencode($provedorId),
        pagamentosHeadersAsaas($config), null, $transporte);
    if (!pagamentosHttpOk($r)) {
        return ['ok' => false, 'erro' => pagamentosErroProvedor('asaas', $r)];
    }
    return pagamentosResultadoPagamentoAsaas(
        $config, $r['data'], $pedido, $transporte);
}

/**
 * Lista cobranças da instalação. Filtros: status, provedor, metodo,
 * origem, busca (referência/cliente/e-mail), limite (máx. 200), offset.
 * Retorna ['ok'=>true,'pagamentos'=>[...],'total'=>int].
 */
function pagamentosListar(LocalDbAdapter $db, int $installationId,
        array $filtros = []): array {
    pagamentosEnsureSchema($db);
    $where = ['installation_id = ?'];
    $params = [$installationId];
    foreach (['status', 'provedor', 'metodo', 'origem'] as $campo) {
        $v = trim((string)($filtros[$campo] ?? ''));
        if ($v === '') continue;
        if ($campo === 'provedor') $v = pagamentosNormalizarProvedor($v) ?: $v;
        if ($campo === 'metodo') $v = pagamentosNormalizarMetodo($v) ?: $v;
        $where[] = $campo . ' = ?';
        $params[] = $v;
    }
    $busca = trim((string)($filtros['busca'] ?? ''));
    if ($busca !== '') {
        $where[] = '(referencia LIKE ? OR cliente_nome LIKE ?'
            . ' OR cliente_email LIKE ? OR origem_id LIKE ?)';
        $like = '%' . $busca . '%';
        array_push($params, $like, $like, $like, $like);
    }
    $sqlWhere = implode(' AND ', $where);
    $total = pagamentosDbOne($db,
        'SELECT COUNT(*) AS total FROM ext_pagamentos WHERE ' . $sqlWhere,
        $params);
    $limite = max(1, min(200, (int)($filtros['limite'] ?? 50)));
    $offset = max(0, (int)($filtros['offset'] ?? 0));
    $rows = pagamentosDbAll($db,
        'SELECT * FROM ext_pagamentos WHERE ' . $sqlWhere
        . ' ORDER BY id DESC LIMIT ' . $limite . ' OFFSET ' . $offset,
        $params);
    return ['ok' => true, 'erro' => '',
        'pagamentos' => array_map('pagamentosFormatarLinha', $rows),
        'total' => (int)($total['total'] ?? 0)];
}

/* ---------------------------------------------------------------------
 * Webhook
 * ------------------------------------------------------------------- */

/** Cabeçalhos em minúsculas: aceita mapa ou lista "Nome: valor". */
function pagamentosNormalizarHeaders(array $headers): array {
    $out = [];
    foreach ($headers as $chave => $valor) {
        if (is_int($chave) && is_string($valor) && str_contains($valor, ':')) {
            [$nome, $v] = explode(':', $valor, 2);
            $out[strtolower(trim($nome))] = trim($v);
        } else {
            $out[strtolower(trim((string)$chave))] = trim((string)$valor);
        }
    }
    return $out;
}

/** Assinatura do Mercado Pago (x-signature HMAC-SHA256). */
function pagamentosValidarAssinaturaMp(array $headers, array $query,
        array $corpo, string $segredo): bool {
    $assinatura = (string)($headers['x-signature'] ?? '');
    if ($assinatura === '' || $segredo === '') return false;
    $partes = [];
    foreach (explode(',', $assinatura) as $trecho) {
        $kv = explode('=', trim($trecho), 2);
        if (count($kv) === 2) $partes[trim($kv[0])] = trim($kv[1]);
    }
    $ts = (string)($partes['ts'] ?? '');
    $v1 = (string)($partes['v1'] ?? '');
    if ($ts === '' || $v1 === '') return false;
    $dataId = (string)($query['data.id'] ?? $corpo['data']['id'] ?? '');
    if ($dataId !== '' && !ctype_digit($dataId)) {
        $dataId = strtolower($dataId);
    }
    $manifest = '';
    if ($dataId !== '') $manifest .= 'id:' . $dataId . ';';
    $requestId = (string)($headers['x-request-id'] ?? '');
    if ($requestId !== '') $manifest .= 'request-id:' . $requestId . ';';
    $manifest .= 'ts:' . $ts . ';';
    return hash_equals(hash_hmac('sha256', $manifest, $segredo), $v1);
}

/**
 * Processa webhook do provedor: valida assinatura/token quando
 * configurado, confirma no provedor e atualiza a cobrança.
 * $corpo: JSON cru (string) ou já decodificado; $query: query string.
 * Retorna ['ok','erro','http_status','ignorado','assinatura_validada',
 *          'evento','pagamento'] — http_status é o que a rota deve
 * responder (401 assinatura inválida; 502 provedor não confirmou,
 * p/ o provedor reenviar; 200 processado/ignorado).
 */
function pagamentosProcessarWebhook(LocalDbAdapter $db, array $cfg,
        int $installationId, string $provedor, array $headers, $corpo,
        array $query = [], ?callable $transporte = null): array {
    pagamentosEnsureSchema($db);
    $provedor = pagamentosNormalizarProvedor($provedor);
    $headers = pagamentosNormalizarHeaders($headers);
    $corpoArray = is_array($corpo) ? $corpo
        : (json_decode((string)$corpo, true) ?: []);
    $base = ['ok' => false, 'erro' => '', 'http_status' => 200,
        'ignorado' => false, 'assinatura_validada' => false,
        'evento' => '', 'pagamento' => null];
    if ($provedor === '') {
        return array_merge($base, ['erro' => 'Provedor inválido.',
            'http_status' => 400]);
    }
    $config = pagamentosConfigComSegredos($db, $cfg, $installationId);

    if ($provedor === 'mercadopago') {
        $segredo = trim((string)$config['mp_webhook_secret']);
        if ($segredo !== '') {
            if (!pagamentosValidarAssinaturaMp($headers, $query, $corpoArray, $segredo)) {
                return array_merge($base,
                    ['erro' => 'Assinatura do webhook inválida.',
                        'http_status' => 401]);
            }
            $base['assinatura_validada'] = true;
        }
        $tipo = (string)($corpoArray['type'] ?? $query['type']
            ?? $query['topic'] ?? '');
        $base['evento'] = $tipo;
        $pagamentoId = (string)($corpoArray['data']['id']
            ?? $query['data.id'] ?? $query['id'] ?? '');
        if ($tipo !== '' && $tipo !== 'payment') {
            return array_merge($base, ['ok' => true, 'ignorado' => true]);
        }
        if ($pagamentoId === '') {
            return array_merge($base, ['ok' => true, 'ignorado' => true]);
        }
        // Confirmação autoritativa no provedor.
        $r = pagamentosHttp('GET',
            'https://api.mercadopago.com/v1/payments/' . urlencode($pagamentoId),
            pagamentosHeadersMp($config), null, $transporte);
        if (!pagamentosHttpOk($r)) {
            return array_merge($base,
                ['erro' => pagamentosErroProvedor('mercadopago', $r),
                    'http_status' => 502]);
        }
        $resultado = pagamentosResultadoPagamentoMp($r['data']);
    } else {
        $token = trim((string)$config['asaas_webhook_token']);
        if ($token !== '') {
            $recebido = (string)($headers['asaas-access-token'] ?? '');
            if (!hash_equals($token, $recebido)) {
                return array_merge($base,
                    ['erro' => 'Token do webhook inválido.',
                        'http_status' => 401]);
            }
            $base['assinatura_validada'] = true;
        }
        $base['evento'] = (string)($corpoArray['event'] ?? '');
        $pagamentoId = (string)($corpoArray['payment']['id'] ?? '');
        if ($pagamentoId === '') {
            return array_merge($base, ['ok' => true, 'ignorado' => true]);
        }
        $r = pagamentosHttp('GET', pagamentosBaseAsaas($config)
            . '/payments/' . urlencode($pagamentoId),
            pagamentosHeadersAsaas($config), null, $transporte);
        if (!pagamentosHttpOk($r)) {
            return array_merge($base,
                ['erro' => pagamentosErroProvedor('asaas', $r),
                    'http_status' => 502]);
        }
        $resultado = pagamentosResultadoPagamentoAsaas(
            $config, $r['data'], [], $transporte);
    }

    // Localiza a cobrança: id do provedor, referência ou link (Asaas).
    $extras = $resultado['extras'];
    $row = pagamentosDbOne($db,
        'SELECT * FROM ext_pagamentos WHERE installation_id = ? AND provedor = ?
         AND (provedor_id = ? OR referencia = ?) ORDER BY id DESC LIMIT 1',
        [$installationId, $provedor, $pagamentoId,
            (string)($extras['referencia'] ?? '')]);
    if (!$row && $provedor === 'asaas'
            && !empty($resultado['data']['paymentLink'])) {
        $row = pagamentosDbOne($db,
            'SELECT * FROM ext_pagamentos WHERE installation_id = ?
             AND provedor = ? AND provedor_id = ? LIMIT 1',
            [$installationId, $provedor,
                (string)$resultado['data']['paymentLink']]);
    }
    if (!$row) {
        // Cobrança que não nasceu aqui: ignora sem criar órfã.
        return array_merge($base, ['ok' => true, 'ignorado' => true]);
    }
    $aplicado = pagamentosAplicarProvedor($db, $row, $resultado['status'],
        $resultado['data'], $resultado['tipo_id'], $extras);
    return array_merge($base, [
        'ok' => $aplicado['ok'],
        'erro' => $aplicado['erro'],
        'http_status' => 200,
        'pagamento' => pagamentosFormatarLinha($aplicado['linha']),
    ]);
}
