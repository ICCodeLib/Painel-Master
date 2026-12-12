<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: entregas
 * Entregas e Delivery (entregas, entregadores, pagamentos, API).
 *
 * Extraído do lib.php monolítico na geração 1.0.1, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/README.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */


/* =====================================================================
 * Entregas e Delivery via Painel (backend das rotas entregas/*) —
 * módulo mapos-entregas v1.1.0. Entregadores (próprios ou externos
 * Uber/99/iFood/outro, solicitados pela loja ou pelo cliente), fila
 * de entregas ou retiradas na loja (venda/OS/PDV/pedido/compra/
 * avulsa), viagens agrupando entregas de origens mistas, rota do
 * dia com links de navegação, código
 * de confirmação + assinatura/foto, recebimento na entrega, acerto
 * com o caixa por entregador/dia, taxa por bairro/distância,
 * WhatsApp (só link wa.me pronto, nunca envio automático), Kanban
 * e relatórios p/ área central.
 *
 * Dados próprios: app_entregas_* no banco da base, só pelo Painel.
 * Cliente/venda/OS e lançamento financeiro: SEMPRE pela APIv2 da
 * base via Painel (maposApiRequest). A tela do módulo é só
 * apresentação e chama index.php?api=modulos&route=entregas/...
 * com a chave da instalação e usuario_id/usuario_nome da sessão.
 *
 * Permissões reconferidas na base: operar exige pmEntregas (ou
 * admin); cadastro de entregador, acerto, relatórios e regerar
 * código exigem pmEntregasAdmin (id 1, grupo 1 ou cSistema também
 * passam). Retirada: sem endereço obrigatório, taxa 0, fora da rota
 * e de viagem, sem entregador nem "a caminho" (confirmar = retirado).
 * Pedido/compra de origem são lidos das tabelas próprias dos módulos
 * (app_pedidos/app_compras) pelo Painel. Entregador externo pedido
 * pelo cliente não entra no acerto (dinheiro não passa pela loja).
 * Idempotência: entrega e acerto pelo uuid do cliente
 * (UNIQUE); confirmar entrega já entregue devolve o estado sem
 * duplicar recebimento; lançamento do acerto tem espelho local
 * (app_entregas_financeiro) e é retomável. Padrão financeiro:
 * docs/PADRAO-FINANCEIRO-MODULOS.md. Contrato:
 * docs/ENTREGAS-BACKEND.md.
 * ===================================================================== */

/** Garante tabelas próprias do módulo Entregas e Delivery na base. */
function ensureEntregasSchema(mysqli|PmBaseDb $conn, string $prefix = 'app_'): void {
    $p = sanitizeMaposTablePrefix($prefix);
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}entregas_entregadores` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `nome` VARCHAR(160) NOT NULL,
      `telefone` VARCHAR(30) NOT NULL DEFAULT '', `whatsapp` VARCHAR(30) NOT NULL DEFAULT '',
      `veiculo` VARCHAR(80) NOT NULL DEFAULT '', `placa` VARCHAR(16) NOT NULL DEFAULT '',
      `disponibilidade` VARCHAR(16) NOT NULL DEFAULT 'disponivel',
      `app_navegacao` VARCHAR(16) NOT NULL DEFAULT 'google',
      `tipo` VARCHAR(16) NOT NULL DEFAULT 'proprio',
      `plataforma` VARCHAR(16) NOT NULL DEFAULT '',
      `solicitado_por` VARCHAR(16) NOT NULL DEFAULT 'loja',
      `codigo_corrida` VARCHAR(190) NOT NULL DEFAULT '',
      `ativo` TINYINT(1) NOT NULL DEFAULT 1, `observacoes` VARCHAR(500) NOT NULL DEFAULT '',
      `ultima_lat` DECIMAL(10,7) NULL, `ultima_lon` DECIMAL(10,7) NULL,
      `ultima_posicao_em` DATETIME NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_entregadores_ativo` (`ativo`,`disponibilidade`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}entregas_entregas` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `codigo` VARCHAR(32) NOT NULL DEFAULT '',
      `uuid` VARCHAR(64) NULL,
      `origem_tipo` VARCHAR(16) NOT NULL DEFAULT 'avulsa', `origem_id` INT NULL,
      `origem_ref` VARCHAR(80) NOT NULL DEFAULT '',
      `modalidade` VARCHAR(16) NOT NULL DEFAULT 'entrega',
      `viagem_id` INT UNSIGNED NULL, `viagem_ordem` INT NOT NULL DEFAULT 0,
      `cliente_id` INT NULL, `cliente_nome` VARCHAR(190) NOT NULL DEFAULT '',
      `cliente_telefone` VARCHAR(30) NOT NULL DEFAULT '',
      `endereco` VARCHAR(255) NOT NULL DEFAULT '', `numero` VARCHAR(20) NOT NULL DEFAULT '',
      `complemento` VARCHAR(120) NOT NULL DEFAULT '', `bairro` VARCHAR(90) NOT NULL DEFAULT '',
      `cidade` VARCHAR(90) NOT NULL DEFAULT '', `cep` VARCHAR(16) NOT NULL DEFAULT '',
      `referencia` VARCHAR(190) NOT NULL DEFAULT '',
      `distancia_km` DECIMAL(8,2) NULL,
      `valor_a_receber` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `taxa_entrega` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `taxa_origem` VARCHAR(16) NOT NULL DEFAULT 'manual',
      `prioridade` VARCHAR(12) NOT NULL DEFAULT 'normal',
      `prazo` DATETIME NULL, `rota_data` DATE NULL, `rota_ordem` INT NOT NULL DEFAULT 0,
      `status` VARCHAR(20) NOT NULL DEFAULT 'aguardando',
      `entregador_id` INT UNSIGNED NULL, `entregador_nome` VARCHAR(160) NOT NULL DEFAULT '',
      `observacoes` TEXT NULL, `motivo` VARCHAR(500) NOT NULL DEFAULT '',
      `codigo_confirmacao` VARCHAR(8) NOT NULL DEFAULT '',
      `codigo_tentativas` INT NOT NULL DEFAULT 0, `codigo_confirmado` TINYINT(1) NOT NULL DEFAULT 0,
      `recebido_por` VARCHAR(160) NOT NULL DEFAULT '',
      `assinatura_nome` VARCHAR(160) NOT NULL DEFAULT '',
      `foto_base64` MEDIUMTEXT NULL, `foto_mime` VARCHAR(40) NOT NULL DEFAULT '',
      `foto_bytes` INT NOT NULL DEFAULT 0, `foto_hash` VARCHAR(64) NOT NULL DEFAULT '',
      `forma_recebimento` VARCHAR(20) NULL,
      `valor_recebido` DECIMAL(12,2) NULL, `troco_para` DECIMAL(12,2) NULL,
      `troco` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `crediario_mov_id` INT NULL, `acerto_id` INT UNSIGNED NULL,
      `usuarios_id` INT NULL, `criado_por_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `atribuida_em` DATETIME NULL, `saiu_em` DATETIME NULL,
      `entregue_em` DATETIME NULL, `nao_entregue_em` DATETIME NULL,
      `cancelada_em` DATETIME NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_entregas_uuid` (`uuid`),
      KEY `idx_entregas_status` (`status`,`prazo`),
      KEY `idx_entregas_entregador` (`entregador_id`,`rota_data`),
      KEY `idx_entregas_origem` (`origem_tipo`,`origem_id`),
      KEY `idx_entregas_cliente` (`cliente_id`),
      KEY `idx_entregas_viagem` (`viagem_id`,`viagem_ordem`),
      KEY `idx_entregas_acerto` (`acerto_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}entregas_viagens` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `codigo` VARCHAR(32) NOT NULL DEFAULT '',
      `nome` VARCHAR(160) NOT NULL DEFAULT '', `data` DATE NULL,
      `entregador_id` INT UNSIGNED NULL, `entregador_nome` VARCHAR(160) NOT NULL DEFAULT '',
      `status` VARCHAR(16) NOT NULL DEFAULT 'aberta',
      `observacoes` VARCHAR(500) NOT NULL DEFAULT '',
      `usuarios_id` INT NULL, `criado_por_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_entregas_viagens_data` (`data`,`status`),
      KEY `idx_entregas_viagens_entregador` (`entregador_id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}entregas_historico` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `entrega_id` INT UNSIGNED NOT NULL,
      `evento` VARCHAR(40) NOT NULL, `detalhe` VARCHAR(500) NOT NULL DEFAULT '',
      `usuarios_id` INT NULL, `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_entregas_hist` (`entrega_id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}entregas_acertos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `codigo` VARCHAR(32) NOT NULL DEFAULT '',
      `uuid` VARCHAR(64) NULL, `entregador_id` INT UNSIGNED NOT NULL,
      `entregador_nome` VARCHAR(160) NOT NULL DEFAULT '', `data` DATE NOT NULL,
      `entregas_qtd` INT NOT NULL DEFAULT 0,
      `esperado_dinheiro` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `esperado_total` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `valor_entregue` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `diferenca` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `taxas_total` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `por_forma_json` TEXT NULL, `observacoes` VARCHAR(500) NOT NULL DEFAULT '',
      `financeiro_status` VARCHAR(24) NOT NULL DEFAULT 'sem_lancamento',
      `usuarios_id` INT NULL, `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `fechado_em` DATETIME NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_entregas_acerto_uuid` (`uuid`),
      KEY `idx_entregas_acertos` (`entregador_id`,`data`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}entregas_acertos_itens` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `acerto_id` INT UNSIGNED NOT NULL,
      `entrega_id` INT UNSIGNED NOT NULL, `codigo` VARCHAR(32) NOT NULL DEFAULT '',
      `cliente_nome` VARCHAR(190) NOT NULL DEFAULT '',
      `forma_recebimento` VARCHAR(20) NULL,
      `valor_recebido` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `taxa_entrega` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `entregue_em` DATETIME NULL,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_entregas_acerto_item` (`entrega_id`),
      KEY `idx_entregas_acerto_itens` (`acerto_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}entregas_financeiro` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `acerto_id` INT UNSIGNED NOT NULL,
      `lancamento_id` INT NULL, `tipo_lancamento` VARCHAR(20) NOT NULL,
      `tipo` VARCHAR(12) NOT NULL DEFAULT 'receita',
      `valor` DECIMAL(12,2) NOT NULL DEFAULT 0, `vencimento` DATE NULL,
      `status` VARCHAR(16) NOT NULL DEFAULT 'pendente',
      `forma_pagamento` VARCHAR(40) NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_entregas_fin` (`acerto_id`,`tipo_lancamento`),
      KEY `idx_entregas_fin_acerto` (`acerto_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // v1.2.0: tabela de pagamento do entregador, pagamentos (conta a
    // pagar espelhada), itens snapshot e log de acesso do app.
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}entregas_tarifas` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `nome` VARCHAR(120) NOT NULL DEFAULT '',
      `modalidade` VARCHAR(16) NOT NULL DEFAULT '', `bairro` VARCHAR(90) NOT NULL DEFAULT '',
      `distancia_ate_km` DECIMAL(8,2) NULL, `urgencia` VARCHAR(12) NOT NULL DEFAULT '',
      `valor` DECIMAL(12,2) NOT NULL DEFAULT 0, `ativo` TINYINT(1) NOT NULL DEFAULT 1,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_ent_tarifas_ativo` (`ativo`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}entregas_pagamentos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `codigo` VARCHAR(32) NOT NULL DEFAULT '',
      `uuid` VARCHAR(64) NULL, `entregador_id` INT UNSIGNED NOT NULL,
      `entregador_nome` VARCHAR(160) NOT NULL DEFAULT '',
      `inicio` DATE NOT NULL, `fim` DATE NOT NULL,
      `entregas_qtd` INT NOT NULL DEFAULT 0, `total` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `forma_pagamento` VARCHAR(40) NOT NULL DEFAULT 'Pix', `vencimento` DATE NULL,
      `lancamento_id` INT NULL, `financeiro_status` VARCHAR(24) NOT NULL DEFAULT 'pendente',
      `observacoes` TEXT NULL, `usuarios_id` INT NULL,
      `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_ent_pag_uuid` (`uuid`),
      KEY `idx_ent_pag_entregador` (`entregador_id`,`inicio`,`fim`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}entregas_pagamentos_itens` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `pagamento_id` INT UNSIGNED NOT NULL,
      `entrega_id` INT UNSIGNED NOT NULL, `codigo` VARCHAR(32) NOT NULL DEFAULT '',
      `modalidade` VARCHAR(16) NOT NULL DEFAULT 'entrega',
      `bairro` VARCHAR(90) NOT NULL DEFAULT '', `distancia_km` DECIMAL(8,2) NULL,
      `prioridade` VARCHAR(12) NOT NULL DEFAULT 'normal',
      `valor` DECIMAL(12,2) NOT NULL DEFAULT 0, `origem_valor` VARCHAR(20) NOT NULL DEFAULT 'taxa',
      `entregue_em` DATETIME NULL,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_ent_pag_item` (`entrega_id`),
      KEY `idx_ent_pag_itens` (`pagamento_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}entregas_acesso_log` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `entregador_id` INT UNSIGNED NULL,
      `login` VARCHAR(80) NOT NULL DEFAULT '', `evento` VARCHAR(40) NOT NULL,
      `detalhe` VARCHAR(300) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_ent_acesso` (`entregador_id`,`created_at`),
      KEY `idx_ent_acesso_login` (`login`,`created_at`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}entregas_fotos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `entrega_id` INT UNSIGNED NOT NULL,
      `mime` VARCHAR(40) NOT NULL DEFAULT 'image/jpeg',
      `foto_base64` MEDIUMTEXT NOT NULL, `bytes` INT NOT NULL DEFAULT 0,
      `legenda` VARCHAR(190) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_ent_fotos` (`entrega_id`,`id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Cache de geocodificação (Nominatim/OSM, sem chave paga): endereço
    // normalizado -> lat/lon. Limite declarado: uso justo do serviço
    // público (~1 requisição/segundo, sem garantia); por isso cache
    // permanente e chamada só quando pedida (nunca em massa).
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}entregas_geocode` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `endereco_hash` VARCHAR(64) NOT NULL, `endereco` VARCHAR(500) NOT NULL DEFAULT '',
      `latitude` DECIMAL(10,7) NULL, `longitude` DECIMAL(10,7) NULL,
      `fonte` VARCHAR(40) NOT NULL DEFAULT 'nominatim',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_ent_geocode` (`endereco_hash`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Rastreamento em tempo real: pontos do app do entregador (só com
    // entrega a_caminho; ver entregas/app/posicao). Histórico podado
    // por rastreio_historico_dias a cada ponto aceito.
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}entregas_posicoes` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `entregador_id` INT UNSIGNED NOT NULL, `entrega_id` INT UNSIGNED NULL,
      `latitude` DECIMAL(10,7) NOT NULL, `longitude` DECIMAL(10,7) NOT NULL,
      `precisao_m` DECIMAL(8,1) NULL, `velocidade_kmh` DECIMAL(6,1) NULL,
      `direcao` DECIMAL(5,1) NULL, `bateria_pct` TINYINT UNSIGNED NULL,
      `registrado_em` DATETIME NOT NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `idx_ent_pos_entregador` (`entregador_id`,`registrado_em`),
      KEY `idx_ent_pos_entrega` (`entrega_id`,`registrado_em`),
      KEY `idx_ent_pos_registrado` (`registrado_em`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Colunas novas em bases que já tinham as tabelas (v1.1.0).
    $adds = [
        "{$p}entregas_entregadores" => [
            'tipo' => "VARCHAR(16) NOT NULL DEFAULT 'proprio'",
            'plataforma' => "VARCHAR(16) NOT NULL DEFAULT ''",
            'solicitado_por' => "VARCHAR(16) NOT NULL DEFAULT 'loja'",
            'codigo_corrida' => "VARCHAR(190) NOT NULL DEFAULT ''",
            // v1.2.0: acesso próprio do entregador (app/PWA) + chave.
            'login' => "VARCHAR(80) NOT NULL DEFAULT ''",
            'senha_hash' => "VARCHAR(255) NOT NULL DEFAULT ''",
            'token_hash' => "VARCHAR(64) NOT NULL DEFAULT ''",
            'token_expira_em' => 'DATETIME NULL',
            'chave_pagamento' => "VARCHAR(190) NOT NULL DEFAULT ''",
            // Rastreamento em tempo real: última posição conhecida.
            'ultima_lat' => 'DECIMAL(10,7) NULL',
            'ultima_lon' => 'DECIMAL(10,7) NULL',
            'ultima_posicao_em' => 'DATETIME NULL'],
        "{$p}entregas_entregas" => [
            'modalidade' => "VARCHAR(16) NOT NULL DEFAULT 'entrega'",
            'viagem_id' => 'INT UNSIGNED NULL',
            'viagem_ordem' => 'INT NOT NULL DEFAULT 0',
            // v1.2.0: itens da origem, aceite no app e pagamento.
            'itens_resumo' => 'TEXT NULL',
            'aceita_em' => 'DATETIME NULL',
            'pagamento_id' => 'INT UNSIGNED NULL',
            'valor_pagamento' => 'DECIMAL(12,2) NULL',
            'pagamento_origem' => "VARCHAR(20) NOT NULL DEFAULT ''",
            'latitude' => 'DECIMAL(10,7) NULL',
            'longitude' => 'DECIMAL(10,7) NULL',
            'tentativas' => 'INT NOT NULL DEFAULT 0',
            'rastreio_token_hash' => "VARCHAR(64) NOT NULL DEFAULT ''",
            'assinatura_desenho' => 'MEDIUMTEXT NULL',
            'nova_atribuicao_em' => 'DATETIME NULL'],
    ];
    foreach ($adds as $table => $cols) {
        $existing = [];
        if ($res = @$conn->query("SHOW COLUMNS FROM `{$table}`")) {
            while ($r = $res->fetch_assoc()) $existing[strtolower($r['Field'])] = true;
            $res->free();
        }
        foreach ($cols as $col => $def) {
            if (!isset($existing[strtolower($col)])) {
                @$conn->query("ALTER TABLE `{$table}` ADD COLUMN `{$col}` {$def}");
            }
        }
    }
}

/** Configurações efetivas do Entregas (central; padrões do manifesto). */
function entregasConfig(LocalDbAdapter $db, array $inst, array $ctx): array {
    $padrao = [
        'codigo_confirmacao_digitos' => 4, 'exigir_codigo_confirmacao' => false,
        'exigir_assinatura' => false, 'exigir_foto' => false, 'foto_max_kb' => 800,
        'taxa_padrao' => 0, 'taxas_por_bairro' => '', 'taxas_por_distancia' => '',
        'taxa_gratis_acima' => 0, 'prazo_padrao_minutos' => 60, 'limite_lista' => 50,
        'endereco_loja' => '', 'app_navegacao_padrao' => 'google',
        'whatsapp_template_saiu' => 'Olá, {cliente}! Seu pedido {entrega} saiu para entrega com {entregador}. Previsão: {previsao}. Código de confirmação: {codigo}.',
        'whatsapp_template_entregue' => 'Olá, {cliente}! Seu pedido {entrega} foi entregue. Obrigado pela preferência!',
        'whatsapp_template_codigo' => 'Olá, {cliente}! O código de confirmação da sua entrega {entrega} é {codigo}. Informe ao entregador ao receber.',
        'whatsapp_template_retirada' => 'Olá, {cliente}! Seu pedido {entrega} está pronto para retirada. Código de confirmação: {codigo}.',
        'gerar_lancamento_acerto' => true, 'forma_lancamento_taxa' => 'Dinheiro',
        'diferenca_vencimento_dias' => 7, 'crediario_registrar_uso' => false,
        'pagamento_forma_padrao' => 'Pix', 'pagamento_vencimento_dias' => 0,
        'app_token_dias' => 30,
        'rastreio_tempo_real' => true, 'rastreio_intervalo_seg' => 20,
        'rastreio_alerta_seg' => 120, 'rastreio_historico_dias' => 30,
        'relatorios_ativos' => true,
    ];
    try {
        $slug = (string)($ctx['module_slug'] ?? '') ?: 'mapos-entregas';
        $row = function_exists('moduleConfigModuleRow') ? moduleConfigModuleRow($db, $slug) : null;
        if ($row) {
            [, $values] = moduleConfigEffective($db, $inst, $row);
            foreach ($padrao as $k => $v) {
                if (array_key_exists($k, (array)$values)) $padrao[$k] = $values[$k];
            }
        }
    } catch (Throwable $e) { /* central ilegível: valem os padrões */ }
    $padrao['codigo_confirmacao_digitos'] = max(4, min(6, (int)$padrao['codigo_confirmacao_digitos']));
    foreach (['exigir_codigo_confirmacao', 'exigir_assinatura', 'exigir_foto',
              'gerar_lancamento_acerto', 'crediario_registrar_uso', 'relatorios_ativos',
              'rastreio_tempo_real'] as $k) {
        $padrao[$k] = !empty($padrao[$k]);
    }
    $padrao['foto_max_kb'] = max(50, min(4096, (int)$padrao['foto_max_kb']));
    $padrao['taxa_padrao'] = max(0, round((float)str_replace(',', '.', (string)$padrao['taxa_padrao']), 2));
    $padrao['taxa_gratis_acima'] = max(0, round((float)str_replace(',', '.', (string)$padrao['taxa_gratis_acima']), 2));
    $padrao['prazo_padrao_minutos'] = max(0, min(10080, (int)$padrao['prazo_padrao_minutos']));
    $padrao['limite_lista'] = max(5, min(200, (int)$padrao['limite_lista']));
    $padrao['diferenca_vencimento_dias'] = max(0, min(365, (int)$padrao['diferenca_vencimento_dias']));
    $padrao['pagamento_vencimento_dias'] = max(0, min(365, (int)$padrao['pagamento_vencimento_dias']));
    $padrao['app_token_dias'] = max(1, min(365, (int)$padrao['app_token_dias']));
    $padrao = array_merge($padrao, entregasConfigRastreio($padrao));
    $padrao['pagamento_forma_padrao'] = (string)$padrao['pagamento_forma_padrao'] ?: 'Pix';
    if (!in_array((string)$padrao['app_navegacao_padrao'], ['google', 'waze', 'apple', 'outro'], true)) {
        $padrao['app_navegacao_padrao'] = 'google';
    }
    foreach (['taxas_por_bairro', 'taxas_por_distancia', 'endereco_loja',
              'whatsapp_template_saiu', 'whatsapp_template_entregue',
              'whatsapp_template_codigo', 'whatsapp_template_retirada',
              'forma_lancamento_taxa'] as $k) {
        $padrao[$k] = (string)$padrao[$k];
    }
    return $padrao;
}

/** Distância em linha reta (km) entre dois pontos — estimativa p/ taxa/rota. */
function entregasDistanciaMetros(float $lat1, float $lon1, float $lat2, float $lon2): float {
    $rad = M_PI / 180;
    $a = sin(($lat2 - $lat1) * $rad / 2) ** 2
        + cos($lat1 * $rad) * cos($lat2 * $rad) * sin(($lon2 - $lon1) * $rad / 2) ** 2;
    return 6371000 * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

function entregasDistanciaKm(float $lat1, float $lon1, float $lat2, float $lon2): float {
    return round(entregasDistanciaMetros($lat1, $lon1, $lat2, $lon2) / 1000, 2);
}

/** Normaliza as configs de rastreio (padrões + limites do contrato). */
function entregasConfigRastreio(array $config): array {
    return [
        'rastreio_tempo_real' => !isset($config['rastreio_tempo_real'])
            ? true : !empty($config['rastreio_tempo_real']),
        'rastreio_intervalo_seg' => max(10, min(120,
            (int)($config['rastreio_intervalo_seg'] ?? 20) ?: 20)),
        'rastreio_alerta_seg' => max(60, min(900,
            (int)($config['rastreio_alerta_seg'] ?? 120) ?: 120)),
        'rastreio_historico_dias' => max(1, min(365,
            (int)($config['rastreio_historico_dias'] ?? 30) ?: 30)),
    ];
}

/** Coordenada válida (aceita vírgula decimal) ou null. */
function entregasCoordenadaValida($valor, float $min, float $max): ?float {
    if (is_bool($valor) || $valor === null || $valor === '') return null;
    if (is_string($valor)) $valor = str_replace(',', '.', trim($valor));
    if (!is_numeric($valor)) return null;
    $n = (float)$valor;
    return $n >= $min && $n <= $max ? $n : null;
}

/** Número opcional do GPS (precisão/velocidade/direção/bateria). */
function entregasRastreioNumero($valor, float $min, float $max): ?float {
    if (is_bool($valor) || $valor === null || $valor === '') return null;
    if (is_string($valor)) $valor = str_replace(',', '.', trim($valor));
    if (!is_numeric($valor)) return null;
    return max($min, min($max, (float)$valor));
}

/** Sinal do entregador no mapa pela idade da última posição. */
function entregasRastreioSinal(?int $idadeSeg, int $alertaSeg): string {
    if ($idadeSeg === null || $idadeSeg > 3 * $alertaSeg) return 'sem_sinal';
    return $idadeSeg > $alertaSeg ? 'atrasado' : 'ok';
}

/**
 * Throttle de bateria: ponto novo <10s do último e moveu <15m é
 * ignorado (ok sem gravar). $ultima = linha de entregas_posicoes.
 */
function entregasRastreioIgnorar(?array $ultima, float $lat, float $lon, int $agoraTs): bool {
    if (!$ultima || empty($ultima['registrado_em'])) return false;
    $ultimoTs = strtotime((string)$ultima['registrado_em']);
    if ($ultimoTs === false || $agoraTs - $ultimoTs >= 10 || $agoraTs < $ultimoTs) return false;
    return entregasDistanciaMetros((float)$ultima['latitude'], (float)$ultima['longitude'],
        $lat, $lon) < 15;
}

/** Reduz pontos p/ no máximo $max, mantendo primeiro e último. */
function entregasRastreioDownsample(array $pontos, int $max = 300): array {
    $total = count($pontos);
    if ($max < 2 || $total <= $max) return array_values($pontos);
    $pontos = array_values($pontos);
    $out = [];
    for ($i = 0; $i < $max; $i++) {
        $out[] = $pontos[(int)round($i * ($total - 1) / ($max - 1))];
    }
    return $out;
}

/** Texto curto de andamento p/ o rastreio público do cliente. */
function entregasRastreioAndamento(string $status, ?float $distanciaKm, bool $retirada = false): string {
    if ($retirada && $status !== 'entregue') return 'Pronto para retirada na loja.';
    return match ($status) {
        'entregue' => 'Entrega concluída.',
        'cancelada' => 'Entrega cancelada.',
        'nao_entregue' => 'Nova tentativa será feita.',
        'a_caminho' => $distanciaKm === null ? 'Entregador a caminho.'
            : ($distanciaKm <= 0.3 ? 'Entregador chegando.'
                : 'Entregador a caminho, a cerca de '
                    . number_format($distanciaKm, 1, ',', '.') . ' km.'),
        default => 'Preparando seu pedido.',
    };
}

/**
 * Geocodifica endereço sem chave paga (Nominatim/OpenStreetMap).
 * LIMITE DECLARADO: serviço público de uso justo (~1 req/s, sem SLA,
 * precisão varia; endereço incompleto pode não achar). Cache
 * permanente na base: mesmo endereço nunca chama de novo. Retorna
 * ['latitude','longitude','fonte'=>'nominatim'|'cache'] ou null.
 */
function entregasGeocodificar(mysqli|PmBaseDb $conn, string $p, string $endereco): ?array {
    $endereco = trim(preg_replace('/\s+/', ' ', $endereco) ?? '');
    if (mb_strlen($endereco) < 8) return null;
    $hash = hash('sha256', mb_strtolower($endereco));
    try {
        $st = $conn->prepare("SELECT latitude, longitude FROM `{$p}entregas_geocode`
            WHERE endereco_hash = ? LIMIT 1");
        if ($st) {
            $st->bind_param('s', $hash);
            $st->execute();
            $row = $st->get_result()->fetch_assoc();
            $st->close();
            if ($row) {
                return $row['latitude'] === null || (float)$row['latitude'] === 0.0 ? null : [
                    'latitude' => (float)$row['latitude'],
                    'longitude' => (float)$row['longitude'], 'fonte' => 'cache'];
            }
        }
    } catch (Throwable $e) { /* sem cache: tenta a chamada */ }
    $url = 'https://nominatim.openstreetmap.org/search?format=jsonv2&limit=1&countrycodes=br&q='
        . rawurlencode($endereco);
    $ctxHttp = stream_context_create(['http' => [
        'timeout' => 6, 'ignore_errors' => true,
        'header' => "User-Agent: PainelMaster-Entregas/1.0 (geocodificacao de entrega)\r\n"
            . "Accept: application/json\r\n"]]);
    $resposta = @file_get_contents($url, false, $ctxHttp);
    $dados = $resposta !== false ? json_decode($resposta, true) : null;
    $lat = isset($dados[0]['lat']) ? (float)$dados[0]['lat'] : null;
    $lon = isset($dados[0]['lon']) ? (float)$dados[0]['lon'] : null;
    try {
        $st = $conn->prepare("INSERT INTO `{$p}entregas_geocode`
            (endereco_hash, endereco, latitude, longitude, fonte)
            VALUES (?, ?, ?, ?, 'nominatim')
            ON DUPLICATE KEY UPDATE latitude = VALUES(latitude),
                longitude = VALUES(longitude)");
        if ($st) {
            $st->bind_param('ssdd', $hash, mb_substr($endereco, 0, 500), $lat, $lon);
            $st->execute();
            $st->close();
        }
    } catch (Throwable $e) { /* cache é acessório */ }
    return $lat === null ? null
        : ['latitude' => $lat, 'longitude' => $lon, 'fonte' => 'nominatim'];
}

/**
 * Rastreio público do cliente (link com token, sem chave de módulo):
 * token = "{instalacao}.{aleatorio}"; só o hash fica na base. Devolve
 * só status/previsão/entregador (primeiro nome) e, a caminho com
 * rastreio ligado e posição fresca (<5min), posição arredondada a
 * 3 casas + distância restante estimada + andamento curto — sem
 * endereço, valor, código de confirmação, telefone, placa ou nome
 * completo.
 */
function entregasRastreioPublico(LocalDbAdapter $db, array $cfg, string $token): ?array {
    if (!preg_match('/^(\d+)\.([a-f0-9]{32,64})$/', trim($token), $m)) {
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Link de rastreio inválido.']];
    }
    $instId = (int)$m[1];
    $st = $db->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
    $st->bind_param('i', $instId);
    $st->execute();
    $inst = $st->get_result()->fetch_assoc() ?: [];
    $st->close();
    if (!$inst) return [404, ['code' => 'NOT_FOUND', 'message' => 'Link de rastreio inválido.']];
    $conn = baseDbConnection($inst);
    if (!$conn) return [502, ['code' => 'BASE_DB_UNREACHABLE', 'message' => 'Rastreio indisponível agora.']];
    try {
        $p = sanitizeMaposTablePrefix(getMaposTablePrefix($db));
        ensureEntregasSchema($conn, $p);
        $st2 = $conn->prepare("SELECT e.codigo, e.status, e.prazo, e.entregador_nome,
                e.modalidade, e.saiu_em, e.entregue_em, e.nao_entregue_em, e.tentativas,
                e.latitude AS destino_lat, e.longitude AS destino_lon,
                en.ultima_lat, en.ultima_lon, en.ultima_posicao_em
            FROM `{$p}entregas_entregas` e
            LEFT JOIN `{$p}entregas_entregadores` en ON en.id = e.entregador_id
            WHERE e.rastreio_token_hash = ? LIMIT 1");
        if (!$st2) return [404, ['code' => 'NOT_FOUND', 'message' => 'Entrega não encontrada.']];
        $hash = hash('sha256', trim($token));
        $st2->bind_param('s', $hash);
        $st2->execute();
        $row = $st2->get_result()->fetch_assoc();
        $st2->close();
        if (!$row) return [404, ['code' => 'NOT_FOUND', 'message' => 'Entrega não encontrada.']];
        $rotulos = ['aguardando' => 'Preparando', 'atribuida' => 'Preparando',
            'a_caminho' => 'Saiu para entrega', 'entregue' => 'Entregue',
            'nao_entregue' => 'Tentativa não concluída — nova tentativa a caminho',
            'cancelada' => 'Cancelada'];
        $primeiroNome = trim(explode(' ', trim((string)$row['entregador_nome']))[0] ?? '');
        $rastreio = [
            'codigo' => (string)$row['codigo'],
            'status' => (string)$row['status'],
            'status_rotulo' => (string)($row['modalidade'] ?? '') === 'retirada'
                && $row['status'] !== 'entregue' ? 'Pronto para retirada na loja'
                : ($rotulos[(string)$row['status']] ?? (string)$row['status']),
            'previsao' => $row['prazo'], 'entregador' => $primeiroNome,
            'saiu_em' => $row['saiu_em'], 'entregue_em' => $row['entregue_em'],
            'tentativas' => (int)($row['tentativas'] ?? 0)];
        // Posição ao vivo só a caminho, com rastreio ligado e ponto
        // fresco (<5min), arredondada a 3 casas (~100m). Nunca
        // telefone, placa ou nome completo do entregador.
        $distanciaRestante = null;
        $configRastreio = entregasConfig($db, $inst, ['module_slug' => 'mapos-entregas']);
        $idadePosicao = !empty($row['ultima_posicao_em'])
            ? max(0, time() - (int)strtotime((string)$row['ultima_posicao_em'])) : null;
        if ((string)$row['status'] === 'a_caminho'
            && !empty($configRastreio['rastreio_tempo_real'])
            && $idadePosicao !== null && $idadePosicao < 300
            && ($row['ultima_lat'] ?? null) !== null
            && ($row['ultima_lon'] ?? null) !== null) {
            $rastreio['posicao'] = [
                'latitude' => round((float)$row['ultima_lat'], 3),
                'longitude' => round((float)$row['ultima_lon'], 3),
                'atualizado_em' => (string)$row['ultima_posicao_em'],
                'idade_seg' => $idadePosicao];
            if (($row['destino_lat'] ?? null) !== null
                && ($row['destino_lon'] ?? null) !== null) {
                $distanciaRestante = entregasDistanciaKm(
                    (float)$row['ultima_lat'], (float)$row['ultima_lon'],
                    (float)$row['destino_lat'], (float)$row['destino_lon']);
                $rastreio['distancia_restante_km'] = $distanciaRestante;
            }
        }
        $rastreio['andamento'] = entregasRastreioAndamento(
            (string)$row['status'], $distanciaRestante,
            (string)($row['modalidade'] ?? '') === 'retirada');
        return [200, ['rastreio' => $rastreio]];
    } finally {
        $conn->close();
    }
}

function moduleApiEntregas(LocalDbAdapter $db, array $cfg, array $ctx, string $route, string $method, array $body, array $query): ?array {
    if (!str_starts_with($route, 'entregas/')) return null;
    $slug = (string)($ctx['module_slug'] ?? '');
    if ($slug !== '' && !in_array($slug, ['mapos-entregas', 'mapos-entregas-delivery', 'mapos-delivery'], true)) {
        return [403, ['code' => 'FORBIDDEN', 'message' => 'Rotas entregas/* são do módulo Entregas e Delivery.']];
    }
    $metodos = [
        'entregas/config' => ['GET'], 'entregas/clientes' => ['GET'],
        'entregas/entregadores' => ['GET'],
        'entregas/entregadores/criar' => ['POST'],
        'entregas/entregadores/atualizar' => ['POST'],
        'entregas/entregadores/excluir' => ['POST'],
        'entregas/entregadores/disponibilidade' => ['POST'],
        'entregas/listar' => ['GET'], 'entregas/detalhe' => ['GET'],
        'entregas/kanban' => ['GET'], 'entregas/rota' => ['GET'],
        'entregas/comprovante' => ['GET'], 'entregas/whatsapp' => ['GET'],
        'entregas/acerto' => ['GET'], 'entregas/acertos' => ['GET'],
        'entregas/relatorios' => ['GET'],
        'entregas/criar' => ['POST'], 'entregas/atualizar' => ['POST'],
        'entregas/atribuir' => ['POST'], 'entregas/status' => ['POST'],
        'entregas/confirmar' => ['POST'], 'entregas/regerar_codigo' => ['POST'],
        'entregas/rota/ordenar' => ['POST'],
        'entregas/taxa/simular' => ['POST', 'GET'],
        'entregas/acerto/fechar' => ['POST'],
        'entregas/acerto/financeiro_gerar' => ['POST'],
        'entregas/viagens' => ['GET'],
        'entregas/viagens/criar' => ['POST'],
        'entregas/viagens/vincular' => ['POST'],
        'entregas/viagens/atribuir' => ['POST'],
        'entregas/viagens/status' => ['POST'],
        // v1.2.0: origem p/ botão moto, vínculo posterior, pagamento
        // do entregador (tabela/listar/gerar) e app do entregador.
        'entregas/origem' => ['GET'], 'entregas/vincular_origem' => ['POST'],
        'entregas/pagamento/tabela' => ['GET'],
        'entregas/pagamento/tabela_salvar' => ['POST'],
        'entregas/pagamento/tabela_excluir' => ['POST'],
        'entregas/pagamento/listar' => ['GET'],
        'entregas/pagamento/gerar' => ['POST'],
        'entregas/pagamento/financeiro_gerar' => ['POST'],
        'entregas/pagamentos' => ['GET'],
        'entregas/acesso/definir' => ['POST'],
        'entregas/acesso/revogar' => ['POST'],
        'entregas/acesso/status' => ['GET'],
        'entregas/app/login' => ['POST'], 'entregas/app/logout' => ['POST'],
        'entregas/app/fila' => ['GET'], 'entregas/app/aceitar' => ['POST'],
        'entregas/app/iniciar' => ['POST'], 'entregas/app/concluir' => ['POST'],
        'entregas/app/valores' => ['GET'], 'entregas/app/perfil' => ['GET', 'POST'],
        'entregas/app/historico' => ['GET'],
        'entregas/app/posicao' => ['POST'],
        'entregas/mapa' => ['GET'],
        'entregas/rota_historico' => ['GET'],
        'entregas/nova_tentativa' => ['POST'],
        'entregas/geocodificar' => ['POST'],
        'entregas/rastreio/gerar' => ['POST'],
        'entregas/acerto/exportar' => ['GET'],
        'entregas/exportar' => ['GET'],
    ];
    if (!isset($metodos[$route])) {
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de Entregas não encontrada.']];
    }
    if (!in_array($method, $metodos[$route], true)) {
        return [405, ['code' => 'METHOD_NOT_ALLOWED', 'message' => 'Use ' . implode(' ou ', $metodos[$route]) . ' nesta rota.']];
    }
    $st = $db->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
    $instId = (int)($ctx['installation_id'] ?? 0);
    $st->bind_param('i', $instId);
    $st->execute();
    $inst = $st->get_result()->fetch_assoc() ?: [];
    $st->close();
    $ctxFull = array_merge($ctx, $inst);
    $conn = baseDbConnection($inst);
    if (!$conn) return [502, ['code' => 'BASE_DB_UNREACHABLE', 'message' => 'Banco da base inacessível ao Painel (verifique caminho da base em Ambientes).']];
    $p = sanitizeMaposTablePrefix(getMaposTablePrefix($db));
    $usuarioId = (int)($body['usuario_id'] ?? $query['usuario_id'] ?? 0);
    $usuarioNome = mb_substr(trim((string)($body['usuario_nome'] ?? $query['usuario_nome'] ?? '')), 0, 120);
    $err = fn(string $msg, int $status = 422, array $extra = []) =>
        [$status, array_merge(['code' => $status === 403 ? 'FORBIDDEN' : ($status === 404 ? 'NOT_FOUND' : ($status === 409 ? 'CONFLICT' : 'VALIDATION')), 'message' => $msg], $extra)];
    $config = entregasConfig($db, $inst, $ctx);

    // ---- helpers locais ----
    $one = function (string $sql, array $params = []) use ($conn): ?array {
        $st = $conn->prepare($sql);
        if (!$st) return null;
        if ($params) { $t = ''; foreach ($params as $v) $t .= is_int($v) ? 'i' : 's'; $st->bind_param($t, ...$params); }
        $st->execute(); $row = $st->get_result()->fetch_assoc(); $st->close();
        return $row ?: null;
    };
    $all = function (string $sql, array $params = []) use ($conn): array {
        $st = $conn->prepare($sql);
        if (!$st) return [];
        if ($params) { $t = ''; foreach ($params as $v) $t .= is_int($v) ? 'i' : 's'; $st->bind_param($t, ...$params); }
        $st->execute(); $rows = []; $res = $st->get_result();
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        $st->close(); return $rows;
    };
    $exec = function (string $sql, array $params = []) use ($conn): int {
        $st = $conn->prepare($sql);
        if (!$st) return 0;
        if ($params) { $t = ''; foreach ($params as $v) $t .= is_int($v) ? 'i' : (is_float($v) ? 'd' : 's'); $st->bind_param($t, ...$params); }
        $st->execute(); $id = (int)$conn->insert_id; $st->close();
        return $id;
    };
    $historico = function (int $entregaId, string $evento, string $detalhe = '')
        use ($exec, $p, $usuarioId, $usuarioNome): void {
        $exec("INSERT INTO `{$p}entregas_historico` (entrega_id, evento, detalhe, usuarios_id, usuario_nome)
               VALUES (?,?,?,?,?)",
            [$entregaId, $evento, mb_substr($detalhe, 0, 500), $usuarioId ?: null, $usuarioNome]);
    };
    $ehAdmin = fn(): bool => inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmEntregasAdmin');
    $podeOperar = fn(): bool => $ehAdmin()
        || inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmEntregas');
    $dinheiro = function ($v): float {
        if (is_int($v) || is_float($v)) return round((float)$v, 2);
        $s = trim(str_replace(['R$', ' '], '', (string)$v));
        if (str_contains($s, ',') && str_contains($s, '.')) $s = str_replace(['.', ','], ['', '.'], $s);
        elseif (str_contains($s, ',')) $s = str_replace(',', '.', $s);
        return is_numeric($s) ? round((float)$s, 2) : 0.0;
    };
    $texto = fn($v, int $max): string => mb_substr(trim((string)($v ?? '')), 0, $max);
    $normalizar = function (string $s): string {
        $s = mb_strtolower(trim($s));
        return trim((string)preg_replace('/\s+/', ' ',
            strtr($s, ['á'=>'a','à'=>'a','ã'=>'a','â'=>'a','é'=>'e','ê'=>'e','í'=>'i',
                'ó'=>'o','õ'=>'o','ô'=>'o','ú'=>'u','ç'=>'c'])));
    };
    $telefoneWa = function (string $tel): ?string {
        $d = preg_replace('/\D+/', '', $tel) ?? '';
        if (str_starts_with($d, '00')) $d = substr($d, 2);
        if (str_starts_with($d, '0')) $d = ltrim($d, '0');
        if (strlen($d) === 10 || strlen($d) === 11) $d = '55' . $d;
        return (strlen($d) === 12 || strlen($d) === 13) && str_starts_with($d, '55') ? $d : null;
    };
    $enderecoCompleto = function (array $r): string {
        $partes = [];
        $rua = trim((string)($r['endereco'] ?? ''));
        if ($rua !== '') $partes[] = $rua . (!empty($r['numero']) ? ', ' . $r['numero'] : '');
        foreach (['complemento', 'bairro', 'cidade', 'cep'] as $k) {
            if (!empty($r[$k])) $partes[] = (string)$r[$k];
        }
        return implode(' - ', $partes);
    };
    $linksNavegacao = function (string $destino, string $appPreferido): array {
        $enc = rawurlencode($destino);
        $links = [
            'google' => 'https://www.google.com/maps/dir/?api=1&destination=' . $enc,
            'waze' => 'https://waze.com/ul?q=' . $enc . '&navigate=yes',
            'apple' => 'https://maps.apple.com/?daddr=' . $enc,
        ];
        $app = in_array($appPreferido, ['google', 'waze', 'apple'], true) ? $appPreferido : 'google';
        $links['app_preferido'] = $appPreferido;
        $links['preferido'] = $links[$app];
        return $links;
    };
    $linksRota = function (array $destinos, string $appPreferido, string $origem) use ($linksNavegacao): array {
        $destinos = array_values(array_filter(array_map('strval', $destinos), fn($d) => trim($d) !== ''));
        if (!$destinos) return ['google' => null, 'waze' => null, 'apple' => null,
            'app_preferido' => $appPreferido, 'preferido' => null, 'paradas' => 0, 'avisos' => []];
        $ultimo = array_pop($destinos);
        $google = 'https://www.google.com/maps/dir/?api=1'
            . ($origem !== '' ? '&origin=' . rawurlencode($origem) : '')
            . ($destinos ? '&waypoints=' . implode('%7C', array_map('rawurlencode', $destinos)) : '')
            . '&destination=' . rawurlencode($ultimo);
        $todos = array_merge($destinos, [$ultimo]);
        $apple = 'https://maps.apple.com/?daddr='
            . implode('+to:', array_map('rawurlencode', $todos));
        // Waze não aceita rota com várias paradas: link da 1ª parada.
        $waze = $linksNavegacao($todos[0], 'waze')['waze'];
        $links = ['google' => $google, 'waze' => $waze, 'apple' => $apple];
        $app = in_array($appPreferido, ['google', 'waze', 'apple'], true) ? $appPreferido : 'google';
        $links['app_preferido'] = $appPreferido;
        $links['preferido'] = $links[$app];
        $links['paradas'] = count($todos);
        $links['avisos'] = count($todos) > 1
            ? ['Waze não monta rota com várias paradas: o link abre a primeira parada; use o link de cada parada ou Google/Apple para a rota completa.']
            : [];
        return $links;
    };
    // Taxa: bairro específico vence; depois faixa de distância; depois padrão.
    $simularTaxa = function (string $bairro, $distanciaKm, float $valorPedido) use ($config, $normalizar, $dinheiro): array {
        if ($config['taxa_gratis_acima'] > 0 && $valorPedido >= $config['taxa_gratis_acima']) {
            return ['taxa' => 0.0, 'origem' => 'gratis_acima',
                'detalhe' => 'Taxa grátis para pedido a partir de R$ '
                    . number_format($config['taxa_gratis_acima'], 2, ',', '.') . '.'];
        }
        $bairroNorm = $normalizar($bairro);
        if ($bairroNorm !== '' && trim($config['taxas_por_bairro']) !== '') {
            $mapa = [];
            $json = json_decode($config['taxas_por_bairro'], true);
            if (is_array($json)) {
                foreach ($json as $k => $v) $mapa[$normalizar((string)$k)] = $dinheiro($v);
            } else {
                foreach (preg_split('/\r\n|\r|\n|;/', $config['taxas_por_bairro']) ?: [] as $linha) {
                    if (preg_match('/^\s*(.+?)\s*[=:]\s*([\d.,]+)\s*$/', trim($linha), $m)) {
                        $mapa[$normalizar($m[1])] = $dinheiro($m[2]);
                    }
                }
            }
            if (array_key_exists($bairroNorm, $mapa)) {
                return ['taxa' => round(max(0, $mapa[$bairroNorm]), 2), 'origem' => 'bairro',
                    'detalhe' => 'Taxa do bairro ' . $bairro . '.'];
            }
        }
        $dist = $distanciaKm === null || $distanciaKm === '' ? null
            : (float)str_replace(',', '.', (string)$distanciaKm);
        if ($dist !== null && $dist >= 0 && trim($config['taxas_por_distancia']) !== '') {
            $faixas = [];
            $json = json_decode($config['taxas_por_distancia'], true);
            if (is_array($json)) {
                foreach ($json as $k => $v) $faixas[] = [(float)str_replace(',', '.', (string)$k), $dinheiro($v)];
            } else {
                foreach (preg_split('/\r\n|\r|\n|;/', $config['taxas_por_distancia']) ?: [] as $linha) {
                    // "5=8,00", "5: 8.00" ou "0-5=8,00" (vale o teto da faixa)
                    if (preg_match('/^\s*(?:[\d.,]+\s*-\s*)?([\d.,]+)\s*[=:]\s*([\d.,]+)\s*$/', trim($linha), $m)) {
                        $faixas[] = [(float)str_replace(',', '.', $m[1]), $dinheiro($m[2])];
                    }
                }
            }
            usort($faixas, fn($a, $b) => $a[0] <=> $b[0]);
            foreach ($faixas as [$ateKm, $taxa]) {
                if ($dist <= $ateKm) {
                    return ['taxa' => round(max(0, $taxa), 2), 'origem' => 'distancia',
                        'detalhe' => 'Faixa de até ' . rtrim(rtrim(number_format($ateKm, 2, ',', '.'), '0'), ',') . ' km.'];
                }
            }
            if ($faixas) {
                $ultima = end($faixas);
                return ['taxa' => round(max(0, $ultima[1]), 2), 'origem' => 'distancia',
                    'detalhe' => 'Acima da maior faixa: vale a taxa da faixa de até '
                        . rtrim(rtrim(number_format($ultima[0], 2, ',', '.'), '0'), ',') . ' km.'];
            }
        }
        return ['taxa' => round(max(0, $config['taxa_padrao']), 2), 'origem' => 'padrao',
            'detalhe' => $config['taxa_padrao'] > 0 ? 'Taxa padrão do módulo.' : 'Sem taxa configurada para este bairro/distância.'];
    };
    $entregadorOut = function (array $r): array {
        return ['id' => (int)$r['id'], 'nome' => (string)$r['nome'],
            'telefone' => (string)$r['telefone'], 'whatsapp' => (string)$r['whatsapp'],
            'veiculo' => (string)$r['veiculo'], 'placa' => (string)$r['placa'],
            'disponibilidade' => (string)$r['disponibilidade'],
            'app_navegacao' => (string)$r['app_navegacao'],
            'tipo' => (string)($r['tipo'] ?? 'proprio') ?: 'proprio',
            'plataforma' => (string)($r['plataforma'] ?? ''),
            'solicitado_por' => (string)($r['solicitado_por'] ?? 'loja') ?: 'loja',
            'codigo_corrida' => (string)($r['codigo_corrida'] ?? ''),
            'ativo' => !empty($r['ativo']), 'observacoes' => (string)$r['observacoes'],
            'login' => (string)($r['login'] ?? ''),
            'tem_acesso' => !empty($r['login']) && !empty($r['senha_hash']),
            'token_ativo' => !empty($r['token_hash'])
                && !empty($r['token_expira_em'])
                && strtotime((string)$r['token_expira_em']) > time(),
            'ultima_lat' => isset($r['ultima_lat']) && $r['ultima_lat'] !== null
                ? (float)$r['ultima_lat'] : null,
            'ultima_lon' => isset($r['ultima_lon']) && $r['ultima_lon'] !== null
                ? (float)$r['ultima_lon'] : null,
            'ultima_posicao_em' => $r['ultima_posicao_em'] ?? null,
            'created_at' => $r['created_at'], 'updated_at' => $r['updated_at']];
    };
    $entregaOut = function (array $r, bool $comFoto = false) use ($enderecoCompleto, $linksNavegacao, $config): array {
        $endereco = $enderecoCompleto($r);
        $app = (string)($r['entregador_app'] ?? '') ?: $config['app_navegacao_padrao'];
        $out = [
            'id' => (int)$r['id'], 'codigo' => (string)$r['codigo'], 'uuid' => $r['uuid'],
            'origem_tipo' => (string)$r['origem_tipo'],
            'origem_id' => $r['origem_id'] === null ? null : (int)$r['origem_id'],
            'origem_ref' => (string)$r['origem_ref'],
            'modalidade' => (string)($r['modalidade'] ?? 'entrega') ?: 'entrega',
            'viagem_id' => empty($r['viagem_id']) ? null : (int)$r['viagem_id'],
            'viagem_codigo' => (string)($r['viagem_codigo'] ?? ''),
            'viagem_ordem' => (int)($r['viagem_ordem'] ?? 0),
            'cliente_id' => $r['cliente_id'] === null ? null : (int)$r['cliente_id'],
            'cliente_nome' => (string)$r['cliente_nome'],
            'cliente_telefone' => (string)$r['cliente_telefone'],
            'endereco' => (string)$r['endereco'], 'numero' => (string)$r['numero'],
            'complemento' => (string)$r['complemento'], 'bairro' => (string)$r['bairro'],
            'cidade' => (string)$r['cidade'], 'cep' => (string)$r['cep'],
            'referencia' => (string)$r['referencia'], 'endereco_completo' => $endereco,
            'distancia_km' => $r['distancia_km'] === null ? null : round((float)$r['distancia_km'], 2),
            'valor_a_receber' => round((float)$r['valor_a_receber'], 2),
            'taxa_entrega' => round((float)$r['taxa_entrega'], 2),
            'taxa_origem' => (string)$r['taxa_origem'],
            'prioridade' => (string)$r['prioridade'], 'prazo' => $r['prazo'],
            'rota_data' => $r['rota_data'], 'rota_ordem' => (int)$r['rota_ordem'],
            'status' => (string)$r['status'],
            'entregador_id' => $r['entregador_id'] === null ? null : (int)$r['entregador_id'],
            'entregador_nome' => (string)$r['entregador_nome'],
            'entregador_tipo' => (string)($r['entregador_tipo'] ?? ''),
            'entregador_plataforma' => (string)($r['entregador_plataforma'] ?? ''),
            'entregador_solicitado_por' => (string)($r['entregador_solicitado_por'] ?? ''),
            'observacoes' => $r['observacoes'], 'motivo' => (string)$r['motivo'],
            'codigo_confirmacao' => (string)$r['codigo_confirmacao'],
            'codigo_confirmado' => !empty($r['codigo_confirmado']),
            'recebido_por' => (string)$r['recebido_por'],
            'assinatura_nome' => (string)$r['assinatura_nome'],
            'tem_foto' => !empty($r['foto_hash']), 'foto_mime' => (string)$r['foto_mime'],
            'foto_bytes' => (int)$r['foto_bytes'],
            'forma_recebimento' => $r['forma_recebimento'],
            'valor_recebido' => $r['valor_recebido'] === null ? null : round((float)$r['valor_recebido'], 2),
            'troco_para' => $r['troco_para'] === null ? null : round((float)$r['troco_para'], 2),
            'troco' => round((float)$r['troco'], 2),
            'acerto_id' => $r['acerto_id'] === null ? null : (int)$r['acerto_id'],
            'itens_resumo' => (string)($r['itens_resumo'] ?? ''),
            'aceita_em' => $r['aceita_em'] ?? null,
            'latitude' => isset($r['latitude']) && $r['latitude'] !== null ? (float)$r['latitude'] : null,
            'longitude' => isset($r['longitude']) && $r['longitude'] !== null ? (float)$r['longitude'] : null,
            'tentativas' => (int)($r['tentativas'] ?? 0),
            'tem_rastreio' => !empty($r['rastreio_token_hash']),
            'tem_assinatura_desenho' => !empty($r['assinatura_desenho']),
            'nova_atribuicao' => !empty($r['nova_atribuicao_em']) && empty($r['aceita_em'])
                && (string)$r['status'] === 'atribuida',
            'pagamento_id' => empty($r['pagamento_id']) ? null : (int)$r['pagamento_id'],
            'valor_pagamento' => isset($r['valor_pagamento']) && $r['valor_pagamento'] !== null
                ? round((float)$r['valor_pagamento'], 2) : null,
            'atribuida_em' => $r['atribuida_em'], 'saiu_em' => $r['saiu_em'],
            'entregue_em' => $r['entregue_em'], 'nao_entregue_em' => $r['nao_entregue_em'],
            'cancelada_em' => $r['cancelada_em'],
            'criado_por_nome' => (string)$r['criado_por_nome'],
            'created_at' => $r['created_at'], 'updated_at' => $r['updated_at'],
            'navegacao' => $endereco !== '' ? $linksNavegacao($endereco, $app) : null,
            'atrasada' => !empty($r['prazo']) && strtotime((string)$r['prazo']) < time()
                && in_array((string)$r['status'], ['aguardando', 'atribuida', 'a_caminho'], true),
        ];
        if ($comFoto && !empty($r['foto_base64'])) {
            $out['foto_base64'] = (string)$r['foto_base64'];
            $out['foto_data_uri'] = 'data:' . ($r['foto_mime'] ?: 'image/jpeg')
                . ';base64,' . $r['foto_base64'];
        }
        return $out;
    };
    $buscarEntrega = function (int $id) use ($one, $p): ?array {
        return $one("SELECT e.*, en.app_navegacao AS entregador_app,
                en.tipo AS entregador_tipo, en.plataforma AS entregador_plataforma,
                en.solicitado_por AS entregador_solicitado_por,
                v.codigo AS viagem_codigo
            FROM `{$p}entregas_entregas` e
            LEFT JOIN `{$p}entregas_entregadores` en ON en.id = e.entregador_id
            LEFT JOIN `{$p}entregas_viagens` v ON v.id = e.viagem_id
            WHERE e.id = ? LIMIT 1", [$id]);
    };
    $detalheEntrega = function (int $id, bool $comFoto = false)
        use ($buscarEntrega, $entregaOut, $all, $p): ?array {
        $r = $buscarEntrega($id);
        if (!$r) return null;
        $out = $entregaOut($r, $comFoto);
        $out['historico'] = $all("SELECT evento, detalhe, usuarios_id, usuario_nome, created_at
            FROM `{$p}entregas_historico` WHERE entrega_id = ? ORDER BY id DESC LIMIT 100", [$id]);
        $out['fotos'] = array_map(fn($f) => [
            'id' => (int)$f['id'], 'mime' => (string)$f['mime'],
            'legenda' => (string)$f['legenda'], 'bytes' => (int)$f['bytes'],
            'criado_em' => $f['created_at'],
            'data_uri' => 'data:' . $f['mime'] . ';base64,' . $f['foto_base64']],
            $all("SELECT * FROM `{$p}entregas_fotos` WHERE entrega_id = ?
                  ORDER BY id DESC LIMIT 20", [$id]));
        if ($comFoto && !empty($r['assinatura_desenho'])) {
            $out['assinatura_desenho'] = (string)$r['assinatura_desenho'];
        }
        return $out;
    };
    $validarEntregador = function (array $in, ?array $atual) use ($texto, $err) {
        $nome = array_key_exists('nome', $in) ? $texto($in['nome'], 160) : (string)($atual['nome'] ?? '');
        if ($nome === '') return $err('Informe o nome do entregador.');
        $app = array_key_exists('app_navegacao', $in) ? (string)$in['app_navegacao']
            : (string)($atual['app_navegacao'] ?? 'google');
        if (!in_array($app, ['google', 'waze', 'apple', 'outro'], true)) {
            return $err('App de navegação inválido: escolha Google Maps, Waze, Apple Maps ou Outro.');
        }
        $disp = array_key_exists('disponibilidade', $in) ? (string)$in['disponibilidade']
            : (string)($atual['disponibilidade'] ?? 'disponivel');
        if (!in_array($disp, ['disponivel', 'em_rota', 'indisponivel', 'folga'], true)) {
            return $err('Disponibilidade inválida: use disponível, em rota, indisponível ou folga.');
        }
        $campo = fn(string $k, int $max) => array_key_exists($k, $in)
            ? $texto($in[$k], $max) : (string)($atual[$k] ?? '');
        $tipo = array_key_exists('tipo', $in) ? (string)$in['tipo']
            : (string)($atual['tipo'] ?? 'proprio');
        if (!in_array($tipo, ['proprio', 'externo'], true)) {
            return $err('Tipo de entregador inválido: use próprio ou externo (Uber, 99, iFood ou outro).');
        }
        $plataforma = $tipo === 'externo'
            ? (array_key_exists('plataforma', $in) ? (string)$in['plataforma']
                : (string)($atual['plataforma'] ?? '')) : '';
        if ($tipo === 'externo' && !in_array($plataforma, ['uber', '99', 'ifood', 'outro'], true)) {
            return $err('Informe a plataforma do entregador externo: Uber, 99, iFood ou outro.');
        }
        $solicitadoPor = array_key_exists('solicitado_por', $in) ? (string)$in['solicitado_por']
            : (string)($atual['solicitado_por'] ?? 'loja');
        if (!in_array($solicitadoPor, ['loja', 'cliente'], true)) {
            return $err('Solicitado por inválido: use loja ou cliente.');
        }
        return ['nome' => $nome, 'telefone' => $campo('telefone', 30),
            'tipo' => $tipo, 'plataforma' => $plataforma,
            'solicitado_por' => $solicitadoPor,
            'codigo_corrida' => $campo('codigo_corrida', 190),
            'whatsapp' => $campo('whatsapp', 30) ?: $campo('telefone', 30),
            'veiculo' => $campo('veiculo', 80),
            'placa' => mb_strtoupper($campo('placa', 16)),
            'disponibilidade' => $disp, 'app_navegacao' => $app,
            'ativo' => array_key_exists('ativo', $in) ? (!empty($in['ativo']) ? 1 : 0)
                : (int)($atual['ativo'] ?? 1),
            'observacoes' => $campo('observacoes', 500)];
    };
    // Lançamentos do acerto (taxa + diferença), idempotentes pelo espelho.
    $gerarFinanceiroAcerto = function (array $acerto) use ($db, $cfg, $ctxFull, $one, $all, $exec, $p, $config): array {
        $acertoId = (int)$acerto['id'];
        if (empty($config['gerar_lancamento_acerto'])) {
            $exec("UPDATE `{$p}entregas_acertos` SET financeiro_status = 'desligado' WHERE id = ?", [$acertoId]);
            return ['ok' => true, 'lancamentos' => $all("SELECT * FROM `{$p}entregas_financeiro` WHERE acerto_id = ?", [$acertoId]),
                'avisos' => ['Lançamento financeiro do acerto desligado na configuração do módulo: nenhum lançamento foi gerado.']];
        }
        $formas = ['Dinheiro', 'Pix', 'Boleto', 'Cartão de Crédito', 'Cartão de Débito',
            'Cheque', 'Depósito', 'Transferência DOC', 'Transferência TED', 'Promissória'];
        $formaTaxa = in_array($config['forma_lancamento_taxa'], $formas, true)
            ? $config['forma_lancamento_taxa'] : 'Dinheiro';
        $itens = [];
        if ((float)$acerto['taxas_total'] > 0) {
            $itens[] = ['tipo_lancamento' => 'taxa', 'valor' => round((float)$acerto['taxas_total'], 2),
                'descricao' => pmDescricaoLancamento(['origem' => 'Taxas de entrega',
                    'numero' => 'Acerto ' . $acerto['codigo'], 'forma' => $formaTaxa,
                    'periodo' => date('d/m/Y', strtotime((string)$acerto['data'])),
                    'quantidade' => (int)$acerto['entregas_qtd'] > 0
                        ? (int)$acerto['entregas_qtd'] . ((int)$acerto['entregas_qtd'] === 1 ? ' entrega' : ' entregas') : '',
                    'operador' => (string)($acerto['usuario_nome'] ?? ''),
                    'contraparte' => (string)$acerto['entregador_nome']]),
                'vencimento' => (string)$acerto['data'], 'forma' => $formaTaxa, 'pago' => true];
        }
        if ((float)$acerto['diferenca'] < 0) {
            $itens[] = ['tipo_lancamento' => 'diferenca', 'valor' => round(abs((float)$acerto['diferenca']), 2),
                'descricao' => pmDescricaoLancamento(['origem' => 'Diferença de acerto de entregas',
                    'numero' => 'Acerto ' . $acerto['codigo'], 'forma' => 'Dinheiro',
                    'periodo' => date('d/m/Y', strtotime((string)$acerto['data'])),
                    'operador' => (string)($acerto['usuario_nome'] ?? ''),
                    'contraparte' => (string)$acerto['entregador_nome']]),
                'vencimento' => date('Y-m-d', strtotime((string)$acerto['data']
                    . ' +' . $config['diferenca_vencimento_dias'] . ' days')),
                'forma' => 'Dinheiro', 'pago' => false];
        }
        $avisos = []; $lancamentos = [];
        foreach ($itens as $item) {
            $existente = $one("SELECT * FROM `{$p}entregas_financeiro`
                WHERE acerto_id = ? AND tipo_lancamento = ? LIMIT 1",
                [$acertoId, $item['tipo_lancamento']]);
            if ($existente) { $lancamentos[] = $existente; continue; }
            $payload = ['tipo' => 'receita', 'descricao' => pmDescricaoLimparChaves($item['descricao']),
                'cliente_fornecedor' => mb_substr((string)$acerto['entregador_nome'], 0, 255),
                'valor' => number_format($item['valor'], 2, '.', ''),
                'data_vencimento' => $item['vencimento'], 'parcelas' => 1,
                'forma_pagamento' => $item['forma'],
                'observacoes' => '[Painel Master · Entregas e Delivery] Acerto #' . $acertoId
                    . ' (' . $acerto['codigo'] . ') de ' . $acerto['data']
                    . ' · lançamento de ' . $item['tipo_lancamento'] . ' gerado pelo módulo.'];
            if ($item['pago']) { $payload['pago'] = true; $payload['data_pagamento'] = $item['vencimento']; }
            $r = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'lancamentos', $payload);
            $criados = $r['data']['data'] ?? null;
            if (!$r['ok'] || !is_array($criados) || !$criados) {
                $avisos[] = 'Lançamento de ' . $item['tipo_lancamento']
                    . ' ainda não gerado na base (HTTP ' . $r['status']
                    . '). Use "Gerar financeiro" no acerto para tentar de novo, sem duplicar.';
                continue;
            }
            $l = array_values($criados)[0];
            $fid = $exec("INSERT INTO `{$p}entregas_financeiro`
                (acerto_id, lancamento_id, tipo_lancamento, tipo, valor, vencimento, status, forma_pagamento)
                VALUES (?,?,?,?,?,?,?,?)",
                [$acertoId, (int)($l['id'] ?? 0) ?: null, $item['tipo_lancamento'], 'receita',
                 round((float)($l['valor_liquido'] ?? $l['valor'] ?? $item['valor']), 2),
                 ($l['data_vencimento'] ?? null) ?: $item['vencimento'],
                 (string)($l['situacao'] ?? ($item['pago'] ? 'pago' : 'pendente')), $item['forma']]);
            $lancamentos[] = ['id' => $fid, 'acerto_id' => $acertoId,
                'lancamento_id' => (int)($l['id'] ?? 0), 'tipo_lancamento' => $item['tipo_lancamento'],
                'tipo' => 'receita', 'valor' => $item['valor'],
                'vencimento' => $item['vencimento'],
                'status' => (string)($l['situacao'] ?? 'pendente'), 'forma_pagamento' => $item['forma']];
        }
        $statusFin = $avisos ? 'pendente' : ($lancamentos ? 'gerado' : 'sem_lancamento');
        $exec("UPDATE `{$p}entregas_acertos` SET financeiro_status = ? WHERE id = ?", [$statusFin, $acertoId]);
        return ['ok' => !$avisos, 'lancamentos' => $lancamentos, 'avisos' => $avisos,
            'financeiro_status' => $statusFin];
    };
    $acertoOut = function (array $r) use ($all, $p): array {
        $out = ['id' => (int)$r['id'], 'codigo' => (string)$r['codigo'], 'uuid' => $r['uuid'],
            'entregador_id' => (int)$r['entregador_id'],
            'entregador_nome' => (string)$r['entregador_nome'], 'data' => $r['data'],
            'entregas_qtd' => (int)$r['entregas_qtd'],
            'esperado_dinheiro' => round((float)$r['esperado_dinheiro'], 2),
            'esperado_total' => round((float)$r['esperado_total'], 2),
            'valor_entregue' => round((float)$r['valor_entregue'], 2),
            'diferenca' => round((float)$r['diferenca'], 2),
            'taxas_total' => round((float)$r['taxas_total'], 2),
            'por_forma' => json_decode((string)($r['por_forma_json'] ?? '{}'), true) ?: [],
            'observacoes' => (string)$r['observacoes'],
            'financeiro_status' => (string)$r['financeiro_status'],
            'usuario_nome' => (string)$r['usuario_nome'], 'fechado_em' => $r['fechado_em'],
            'created_at' => $r['created_at']];
        $out['itens'] = $all("SELECT entrega_id, codigo, cliente_nome, forma_recebimento,
                valor_recebido, taxa_entrega, entregue_em
            FROM `{$p}entregas_acertos_itens` WHERE acerto_id = ? ORDER BY entregue_em, id",
            [(int)$r['id']]);
        foreach ($out['itens'] as &$it) {
            $it['entrega_id'] = (int)$it['entrega_id'];
            $it['valor_recebido'] = round((float)$it['valor_recebido'], 2);
            $it['taxa_entrega'] = round((float)$it['taxa_entrega'], 2);
        }
        unset($it);
        $out['financeiro'] = $all("SELECT id, lancamento_id, tipo_lancamento, tipo, valor,
                vencimento, status, forma_pagamento
            FROM `{$p}entregas_financeiro` WHERE acerto_id = ? ORDER BY id", [(int)$r['id']]);
        foreach ($out['financeiro'] as &$f) {
            $f['id'] = (int)$f['id'];
            $f['lancamento_id'] = $f['lancamento_id'] === null ? null : (int)$f['lancamento_id'];
            $f['valor'] = round((float)$f['valor'], 2);
        }
        unset($f);
        return $out;
    };
    // Prévia do acerto: entregues do dia ainda sem acerto fechado.
    $previaAcerto = function (int $entregadorId, string $data) use ($all, $p): array {
        $rows = $all("SELECT id, codigo, cliente_nome, forma_recebimento, valor_recebido,
                taxa_entrega, entregue_em, valor_a_receber
            FROM `{$p}entregas_entregas`
            WHERE entregador_id = ? AND status = 'entregue' AND acerto_id IS NULL
              AND DATE(entregue_em) = ? ORDER BY entregue_em, id", [$entregadorId, $data]);
        $porForma = []; $esperadoDinheiro = 0.0; $esperadoTotal = 0.0; $taxas = 0.0;
        foreach ($rows as &$r) {
            $r['id'] = (int)$r['id'];
            $r['valor_recebido'] = round((float)($r['valor_recebido'] ?? 0), 2);
            $r['taxa_entrega'] = round((float)$r['taxa_entrega'], 2);
            $r['valor_a_receber'] = round((float)$r['valor_a_receber'], 2);
            $forma = (string)($r['forma_recebimento'] ?? 'sem_cobranca');
            $porForma[$forma] = round(($porForma[$forma] ?? 0) + $r['valor_recebido'], 2);
            $esperadoTotal += $r['valor_recebido'];
            if ($forma === 'dinheiro') $esperadoDinheiro += $r['valor_recebido'];
            $taxas += $r['taxa_entrega'];
        }
        unset($r);
        return ['entregas' => $rows, 'entregas_qtd' => count($rows),
            'por_forma' => $porForma,
            'esperado_dinheiro' => round($esperadoDinheiro, 2),
            'esperado_total' => round($esperadoTotal, 2),
            'taxas_total' => round($taxas, 2)];
    };
    $whatsappLink = function (array $entrega, string $tipo) use ($config, $telefoneWa): array {
        $tel = $telefoneWa((string)$entrega['cliente_telefone']);
        if ($tel === null) {
            return ['ok' => false, 'erro' => 'Telefone do cliente inválido para WhatsApp: confira o DDD + número (ex.: 11 99999-9999).'];
        }
        $ehRetirada = (string)($entrega['modalidade'] ?? 'entrega') === 'retirada';
        $template = match (true) {
            $tipo === 'entregue' => $config['whatsapp_template_entregue'],
            $tipo === 'codigo' => $config['whatsapp_template_codigo'],
            $tipo === 'retirada' || ($tipo === 'saiu' && $ehRetirada)
                => $config['whatsapp_template_retirada'],
            default => $config['whatsapp_template_saiu'],
        };
        $previsao = !empty($entrega['prazo'])
            ? date('d/m/Y H:i', strtotime((string)$entrega['prazo'])) : 'em breve';
        $mensagem = strtr($template, [
            '{cliente}' => (string)$entrega['cliente_nome'],
            '{entrega}' => (string)$entrega['codigo'],
            '{codigo}' => (string)$entrega['codigo_confirmacao'],
            '{entregador}' => (string)($entrega['entregador_nome'] ?: 'nosso entregador'),
            '{previsao}' => $previsao,
            '{valor}' => 'R$ ' . number_format((float)$entrega['valor_a_receber'], 2, ',', '.'),
            '{endereco}' => trim((string)$entrega['endereco']
                . (!empty($entrega['numero']) ? ', ' . $entrega['numero'] : '')),
        ]);
        return ['ok' => true, 'telefone' => $tel, 'mensagem' => $mensagem,
            'link' => 'https://wa.me/' . $tel . '?text=' . rawurlencode($mensagem),
            'tipo' => $tipo];
    };

    // ---- viagens (v1.1.0): agrupam entregas de origens mistas ----
    $viagemOut = function (array $v) use ($all, $p): array {
        $entregas = $all("SELECT id, codigo, modalidade, origem_tipo, origem_id,
                cliente_nome, status, viagem_ordem, valor_a_receber, entregador_id,
                entregador_nome
            FROM `{$p}entregas_entregas` WHERE viagem_id = ?
            ORDER BY viagem_ordem, id", [(int)$v['id']]);
        $total = 0.0;
        foreach ($entregas as &$e) {
            $e['id'] = (int)$e['id'];
            $e['origem_id'] = $e['origem_id'] === null ? null : (int)$e['origem_id'];
            $e['viagem_ordem'] = (int)$e['viagem_ordem'];
            $e['valor_a_receber'] = round((float)$e['valor_a_receber'], 2);
            $e['entregador_id'] = $e['entregador_id'] === null ? null : (int)$e['entregador_id'];
            $total += $e['valor_a_receber'];
        }
        unset($e);
        return ['id' => (int)$v['id'], 'codigo' => (string)$v['codigo'],
            'nome' => (string)$v['nome'], 'data' => $v['data'],
            'entregador_id' => empty($v['entregador_id']) ? null : (int)$v['entregador_id'],
            'entregador_nome' => (string)$v['entregador_nome'],
            'status' => (string)$v['status'],
            'observacoes' => (string)$v['observacoes'],
            'criado_por_nome' => (string)$v['criado_por_nome'],
            'created_at' => $v['created_at'], 'updated_at' => $v['updated_at'],
            'entregas' => $entregas, 'entregas_qtd' => count($entregas),
            'valor_total_receber' => round($total, 2)];
    };
    $buscarViagem = function (int $id) use ($one, $p): ?array {
        return $id ? $one("SELECT * FROM `{$p}entregas_viagens` WHERE id = ? LIMIT 1", [$id]) : null;
    };
    // Valida entregas p/ entrar numa viagem; devolve linhas ou erro pronto.
    $validarEntregasViagem = function (array $ids) use ($one, $p, $err) {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) return $err('Selecione ao menos uma entrega para a viagem.');
        $rows = []; $faltam = []; $fechadas = []; $retiradas = [];
        foreach ($ids as $eid) {
            $r = $one("SELECT * FROM `{$p}entregas_entregas` WHERE id = ? LIMIT 1", [$eid]);
            if (!$r) { $faltam[] = '#' . $eid; continue; }
            if (in_array((string)$r['status'], ['entregue', 'cancelada'], true)) $fechadas[] = $r['codigo'];
            elseif ((string)($r['modalidade'] ?? 'entrega') === 'retirada') $retiradas[] = $r['codigo'];
            else $rows[] = $r;
        }
        if ($faltam) return $err('Entrega(s) não encontrada(s): ' . implode(', ', $faltam) . '. Atualize a fila.', 404);
        if ($retiradas) return $err('Retirada na loja não entra em viagem: ' . implode(', ', $retiradas) . '.');
        if ($fechadas) return $err('Entrega(s) já entregue(s)/cancelada(s) não entram em viagem: '
            . implode(', ', $fechadas) . '.', 409);
        return $rows;
    };
    // Atribui/desatribui uma entrega (reuso: fila, viagem, criação).
    // $ordemRota null = próxima posição do entregador no dia.
    $atribuirEntrega = function (array $entrega, ?array $ent, ?int $ordemRota = null)
        use ($one, $exec, $p): void {
        $id = (int)$entrega['id'];
        if (!$ent) {
            $exec("UPDATE `{$p}entregas_entregas` SET entregador_id = NULL,
                    entregador_nome = '', status = 'aguardando', rota_ordem = 0
                WHERE id = ?", [$id]);
            return;
        }
        $rotaData = (string)($entrega['rota_data'] ?: date('Y-m-d'));
        $ordem = $ordemRota ?? (int)($one("SELECT COALESCE(MAX(rota_ordem),0) AS m
            FROM `{$p}entregas_entregas`
            WHERE entregador_id = ? AND rota_data = ? AND id <> ?",
            [(int)$ent['id'], $rotaData, $id])['m'] ?? 0) + 1;
        $novoStatus = (string)$entrega['status'] === 'a_caminho' ? 'a_caminho' : 'atribuida';
        $exec("UPDATE `{$p}entregas_entregas` SET entregador_id = ?, entregador_nome = ?,
                status = ?, rota_ordem = ?, atribuida_em = NOW(), motivo = ''
            WHERE id = ?", [(int)$ent['id'], (string)$ent['nome'], $novoStatus, $ordem, $id]);
    };
    // Vincula entregas já validadas à viagem (ordem sequencial no fim);
    // com entregador na viagem, atribui todas (um histórico por entrega).
    $vincularViagem = function (array $viagem, array $rows)
        use ($one, $exec, $p, $historico, $atribuirEntrega): void {
        $ordem = (int)($one("SELECT COALESCE(MAX(viagem_ordem),0) AS m
            FROM `{$p}entregas_entregas` WHERE viagem_id = ?", [(int)$viagem['id']])['m'] ?? 0);
        $ent = !empty($viagem['entregador_id'])
            ? $one("SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1",
                [(int)$viagem['entregador_id']]) : null;
        $ordemRota = null;
        foreach ($rows as $r) {
            $ordem++;
            $exec("UPDATE `{$p}entregas_entregas` SET viagem_id = ?, viagem_ordem = ?
                WHERE id = ?", [(int)$viagem['id'], $ordem, (int)$r['id']]);
            $detalhe = 'Vinculada à viagem ' . $viagem['codigo'] . '.';
            if ($ent && !empty($ent['ativo'])) {
                if ($ordemRota === null) {
                    $rotaData = (string)($r['rota_data'] ?: date('Y-m-d'));
                    $ordemRota = (int)($one("SELECT COALESCE(MAX(rota_ordem),0) AS m
                        FROM `{$p}entregas_entregas`
                        WHERE entregador_id = ? AND rota_data = ? AND id <> ?",
                        [(int)$ent['id'], $rotaData, (int)$r['id']])['m'] ?? 0);
                }
                $atribuirEntrega($r, $ent, ++$ordemRota);
                $detalhe .= ' Atribuída a ' . $ent['nome'] . ' pela viagem.';
            }
            $historico((int)$r['id'], 'viagem_vinculada', $detalhe);
        }
    };
    $acertoExternoCliente = fn(array $ent): bool =>
        (string)($ent['tipo'] ?? 'proprio') === 'externo'
        && (string)($ent['solicitado_por'] ?? 'loja') === 'cliente';
    $erroAcertoExterno = fn() => $err('Entregador externo solicitado pelo cliente não entra '
        . 'no acerto: o dinheiro não passa pela loja.');

    // ---- v1.2.0: pagamento do entregador + app do entregador ----
    // Valor a pagar por entrega entregue: regra da tabela (modalidade/
    // bairro/distância/urgência, mais específica vence) SUBSTITUI a
    // taxa cobrada do cliente — nunca soma os dois (sem duplicar).
    // Sem regra: reaproveita a taxa_entrega; retirada sem regra = 0.
    $valorPagamentoEntrega = function (array $e) use ($all, $p, $normalizar): array {
        $modalidade = (string)($e['modalidade'] ?? 'entrega') ?: 'entrega';
        $bairro = $normalizar((string)($e['bairro'] ?? ''));
        $dist = isset($e['distancia_km']) && $e['distancia_km'] !== null && $e['distancia_km'] !== ''
            ? (float)$e['distancia_km'] : null;
        $urgencia = (string)($e['prioridade'] ?? 'normal');
        $melhor = null; $melhorScore = -1;
        foreach ($all("SELECT * FROM `{$p}entregas_tarifas` WHERE ativo = 1") as $t) {
            if ((string)$t['modalidade'] !== '' && (string)$t['modalidade'] !== $modalidade) continue;
            if ((string)$t['urgencia'] !== '' && (string)$t['urgencia'] !== $urgencia) continue;
            $bairroRegra = $normalizar((string)$t['bairro']);
            if ($bairroRegra !== '' && $bairroRegra !== $bairro) continue;
            $ateKm = $t['distancia_ate_km'] === null ? null : (float)$t['distancia_ate_km'];
            if ($ateKm !== null && ($dist === null || $dist > $ateKm)) continue;
            $score = ($bairroRegra !== '' ? 8 : 0) + ((string)$t['urgencia'] !== '' ? 4 : 0)
                + ($ateKm !== null ? 2 : 0) + ((string)$t['modalidade'] !== '' ? 1 : 0);
            if ($score > $melhorScore
                || ($score === $melhorScore && $melhor !== null
                    && ($ateKm ?? PHP_FLOAT_MAX) < ($melhor['distancia_ate_km'] === null
                        ? PHP_FLOAT_MAX : (float)$melhor['distancia_ate_km']))) {
                $melhor = $t; $melhorScore = $score;
            }
        }
        if ($melhor) {
            return ['valor' => round(max(0, (float)$melhor['valor']), 2),
                'origem' => 'tabela', 'tarifa_id' => (int)$melhor['id'],
                'tarifa_nome' => (string)$melhor['nome']];
        }
        if ($modalidade === 'retirada') {
            return ['valor' => 0.0, 'origem' => 'sem_tarifa', 'tarifa_id' => null, 'tarifa_nome' => ''];
        }
        return ['valor' => round(max(0, (float)($e['taxa_entrega'] ?? 0)), 2),
            'origem' => 'taxa', 'tarifa_id' => null, 'tarifa_nome' => ''];
    };
    $pagamentoOut = function (array $r) use ($all, $p): array {
        $itens = $all("SELECT entrega_id, codigo, modalidade, bairro, distancia_km,
                prioridade, valor, origem_valor, entregue_em
            FROM `{$p}entregas_pagamentos_itens` WHERE pagamento_id = ?
            ORDER BY entregue_em, id", [(int)$r['id']]);
        foreach ($itens as &$it) {
            $it['entrega_id'] = (int)$it['entrega_id'];
            $it['valor'] = round((float)$it['valor'], 2);
            $it['distancia_km'] = $it['distancia_km'] === null ? null : round((float)$it['distancia_km'], 2);
        }
        unset($it);
        return ['id' => (int)$r['id'], 'codigo' => (string)$r['codigo'], 'uuid' => $r['uuid'],
            'entregador_id' => (int)$r['entregador_id'],
            'entregador_nome' => (string)$r['entregador_nome'],
            'inicio' => $r['inicio'], 'fim' => $r['fim'],
            'entregas_qtd' => (int)$r['entregas_qtd'],
            'total' => round((float)$r['total'], 2),
            'forma_pagamento' => (string)$r['forma_pagamento'],
            'vencimento' => $r['vencimento'],
            'lancamento_id' => $r['lancamento_id'] === null ? null : (int)$r['lancamento_id'],
            'financeiro_status' => (string)$r['financeiro_status'],
            'observacoes' => (string)($r['observacoes'] ?? ''),
            'usuario_nome' => (string)$r['usuario_nome'],
            'created_at' => $r['created_at'], 'itens' => $itens];
    };
    // Conta a pagar do pagamento (despesa na base via Painel),
    // idempotente pelo espelho: já tem lancamento_id, não gera outro.
    $gerarLancamentoPagamento = function (array $pag, bool $pago = false)
        use ($db, $cfg, $ctxFull, $one, $exec, $p): array {
        $pagId = (int)$pag['id'];
        if (!empty($pag['lancamento_id'])) {
            return ['ok' => true, 'lancamento_id' => (int)$pag['lancamento_id'], 'avisos' => []];
        }
        if ((float)$pag['total'] <= 0) {
            $exec("UPDATE `{$p}entregas_pagamentos` SET financeiro_status = 'sem_lancamento' WHERE id = ?", [$pagId]);
            return ['ok' => true, 'lancamento_id' => null,
                'avisos' => ['Pagamento sem valor: nenhum lançamento gerado.']];
        }
        $payload = ['tipo' => 'despesa',
            'descricao' => pmDescricaoLancamento(['origem' => 'Pagamento entregador',
                'numero' => (string)$pag['codigo'], 'forma' => (string)$pag['forma_pagamento'],
                'periodo' => date('d/m/Y', strtotime((string)$pag['inicio']))
                    . ' a ' . date('d/m/Y', strtotime((string)$pag['fim'])),
                'quantidade' => (int)$pag['entregas_qtd'] > 0
                    ? (int)$pag['entregas_qtd'] . ((int)$pag['entregas_qtd'] === 1 ? ' entrega' : ' entregas') : '',
                'operador' => (string)($pag['usuario_nome'] ?? ''),
                'contraparte' => (string)$pag['entregador_nome']]),
            'cliente_fornecedor' => mb_substr((string)$pag['entregador_nome'], 0, 255),
            'valor' => number_format((float)$pag['total'], 2, '.', ''),
            'data_vencimento' => (string)($pag['vencimento'] ?: date('Y-m-d')),
            'parcelas' => 1, 'forma_pagamento' => (string)$pag['forma_pagamento'],
            'observacoes' => (string)($pag['observacoes'] ?? '')];
        if ($pago) { $payload['pago'] = true; $payload['data_pagamento'] = date('Y-m-d'); }
        $r = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'lancamentos', $payload);
        $criados = $r['data']['data'] ?? null;
        if (!$r['ok'] || !is_array($criados) || !$criados) {
            $exec("UPDATE `{$p}entregas_pagamentos` SET financeiro_status = 'pendente' WHERE id = ?", [$pagId]);
            return ['ok' => false, 'lancamento_id' => null,
                'avisos' => ['Conta a pagar ainda não gerada na base (HTTP ' . $r['status']
                    . '). Use "Gerar financeiro" no pagamento para tentar de novo, sem duplicar.']];
        }
        $l = array_values($criados)[0];
        $sit = (string)($l['situacao'] ?? ($pago ? 'pago' : 'pendente'));
        $exec("UPDATE `{$p}entregas_pagamentos` SET lancamento_id = ?, financeiro_status = ? WHERE id = ?",
            [(int)($l['id'] ?? 0) ?: null, in_array($sit, ['pago', 'pendente', 'vencido'], true) ? $sit : 'pendente', $pagId]);
        return ['ok' => true, 'lancamento_id' => (int)($l['id'] ?? 0), 'avisos' => []];
    };
    $acessoLog = function (?int $entregadorId, string $login, string $evento, string $detalhe = '')
        use ($exec, $p): void {
        $exec("INSERT INTO `{$p}entregas_acesso_log` (entregador_id, login, evento, detalhe)
               VALUES (?,?,?,?)",
            [$entregadorId, mb_substr($login, 0, 80), $evento, mb_substr($detalhe, 0, 300)]);
    };
    // Entregador do token do app (isolamento: só os dados dele).
    $entregadorDoToken = function () use ($one, $p, $body, $query): ?array {
        $token = trim((string)($body['token'] ?? $query['token'] ?? ''));
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
        $ent = $one("SELECT * FROM `{$p}entregas_entregadores`
            WHERE token_hash = ? AND ativo = 1 LIMIT 1", [hash('sha256', $token)]);
        if (!$ent || empty($ent['token_expira_em'])
            || strtotime((string)$ent['token_expira_em']) <= time()) return null;
        return $ent;
    };
    $perfilEntregador = fn(array $ent): array => [
        'id' => (int)$ent['id'], 'nome' => (string)$ent['nome'],
        'login' => (string)($ent['login'] ?? ''),
        'telefone' => (string)$ent['telefone'], 'whatsapp' => (string)$ent['whatsapp'],
        'veiculo' => (string)$ent['veiculo'], 'placa' => (string)$ent['placa'],
        'app_navegacao' => (string)$ent['app_navegacao'],
        'disponibilidade' => (string)$ent['disponibilidade'],
        'chave_pagamento' => (string)($ent['chave_pagamento'] ?? '')];
    // Itens da origem p/ exibir no card/app (resumo texto, sem duplicar dado).
    $itensResumoPedido = function (int $pedidoId) use ($one, $all, $p): string {
        $tabela = $p . 'pedidos_itens';
        $existe = $one("SELECT COUNT(*) AS c FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?", [$tabela]);
        if (empty($existe['c'])) return '';
        $partes = [];
        foreach ($all("SELECT descricao, quantidade FROM `{$tabela}`
                WHERE pedido_id = ? ORDER BY id LIMIT 30", [$pedidoId]) as $it) {
            $qtd = rtrim(rtrim(number_format((float)$it['quantidade'], 2, ',', '.'), '0'), ',');
            $partes[] = $qtd . 'x ' . trim((string)$it['descricao']);
        }
        return mb_substr(implode('; ', $partes), 0, 1000);
    };
    $itensResumoApi = function (array $d): string {
        $partes = [];
        foreach (['itens', 'produtos', 'servicos'] as $k) {
            foreach ((array)($d[$k] ?? []) as $it) {
                if (!is_array($it)) continue;
                $desc = trim((string)($it['descricao'] ?? $it['nome']
                    ?? $it['produto']['nome'] ?? $it['servico']['nome'] ?? ''));
                if ($desc === '') continue;
                $qtd = rtrim(rtrim(number_format((float)($it['quantidade'] ?? 1), 2, ',', '.'), '0'), ',');
                $partes[] = $qtd . 'x ' . $desc;
            }
        }
        return mb_substr(implode('; ', array_slice($partes, 0, 30)), 0, 1000);
    };

    try {
    ensureEntregasSchema($conn, $p);
    // Leitura de config/entregadores p/ central (dispatch interno com
    // usuario_admin=1, sem usuario_id) não exige permissão da base;
    // todo o resto reconfere pmEntregas/pmEntregasAdmin na base.
    $leituraCentral = in_array($route, ['entregas/config', 'entregas/entregadores'], true)
        && (!empty($body['usuario_admin']) || !empty($query['usuario_admin']));
    if (!$leituraCentral && $route !== 'entregas/config'
        && !str_starts_with($route, 'entregas/app/')) {
        $rotasAdmin = ['entregas/entregadores/criar', 'entregas/entregadores/atualizar',
            'entregas/entregadores/excluir', 'entregas/regerar_codigo',
            'entregas/acerto/fechar', 'entregas/acerto/financeiro_gerar',
            'entregas/relatorios',
            'entregas/pagamento/tabela', 'entregas/pagamento/tabela_salvar',
            'entregas/pagamento/tabela_excluir', 'entregas/pagamento/listar',
            'entregas/pagamento/gerar', 'entregas/pagamento/financeiro_gerar',
            'entregas/pagamentos',
            'entregas/acesso/definir', 'entregas/acesso/revogar',
            'entregas/acesso/status', 'entregas/acerto/exportar'];
        if (in_array($route, $rotasAdmin, true)) {
            if (!$ehAdmin()) return $err('Esta ação exige administrador de Entregas (pmEntregasAdmin). Peça a um administrador.', 403);
        } elseif (!$podeOperar()) {
            return $err('Sem permissão para Entregas (pmEntregas). Peça a um administrador para liberar no grupo do usuário.', 403);
        }
    }
    switch ($route) {
    case 'entregas/config': {
        return [200, ['config' => $config,
            'usuario' => ['id' => $usuarioId, 'admin' => $ehAdmin(), 'pode_operar' => $podeOperar()]]];
    }
    case 'entregas/clientes': {
        $busca = trim((string)($query['busca'] ?? ''));
        $path = 'clientes?pagina=1&por_pagina=20' . ($busca !== '' ? '&busca=' . urlencode($busca) : '');
        $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', $path);
        if (!$r['ok']) return [502, ['code' => 'MAPOS_API_ERROR', 'message' => 'Falha ao buscar clientes na base (HTTP ' . $r['status'] . ').']];
        $lista = [];
        foreach ((array)($r['data']['data'] ?? []) as $c) {
            $e = is_array($c['endereco'] ?? null) ? $c['endereco'] : [];
            $lista[] = ['id' => (int)($c['id'] ?? 0), 'nome' => (string)($c['nome'] ?? ''),
                'documento' => (string)($c['documento'] ?? ''),
                'telefone' => (string)($c['celular'] ?? '') !== '' ? (string)$c['celular'] : (string)($c['telefone'] ?? ''),
                'endereco' => ['rua' => (string)($e['rua'] ?? ''), 'numero' => (string)($e['numero'] ?? ''),
                    'complemento' => (string)($e['complemento'] ?? ''), 'bairro' => (string)($e['bairro'] ?? ''),
                    'cidade' => (string)($e['cidade'] ?? ''), 'cep' => (string)($e['cep'] ?? '')]];
        }
        return [200, ['clientes' => $lista, 'busca' => $busca]];
    }
    case 'entregas/entregadores': {
        $where = []; $params = [];
        if (isset($query['ativo']) && $query['ativo'] !== '') {
            $where[] = 'ativo = ?'; $params[] = !empty($query['ativo']) && $query['ativo'] !== '0' ? 1 : 0;
        }
        if (!empty($query['disponibilidade'])) {
            $where[] = 'disponibilidade = ?'; $params[] = (string)$query['disponibilidade'];
        }
        if (!empty($query['tipo'])) {
            $where[] = 'tipo = ?'; $params[] = (string)$query['tipo'];
        }
        if (!empty($query['plataforma'])) {
            $where[] = 'plataforma = ?'; $params[] = (string)$query['plataforma'];
        }
        if (!empty($query['busca'])) {
            $where[] = '(nome LIKE ? OR telefone LIKE ? OR placa LIKE ?)';
            $b = '%' . (string)$query['busca'] . '%';
            array_push($params, $b, $b, $b);
        }
        $rows = $all("SELECT * FROM `{$p}entregas_entregadores`"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . " ORDER BY ativo DESC, nome, id", $params);
        // Carga do dia ajuda a escolher quem recebe a próxima entrega.
        $hoje = date('Y-m-d');
        $carga = [];
        foreach ($all("SELECT entregador_id, COUNT(*) AS qtd FROM `{$p}entregas_entregas`
                WHERE rota_data = ? AND status IN ('atribuida','a_caminho')
                GROUP BY entregador_id", [$hoje]) as $c) {
            $carga[(int)$c['entregador_id']] = (int)$c['qtd'];
        }
        $lista = array_map(function (array $r) use ($entregadorOut, $carga): array {
            $out = $entregadorOut($r);
            $out['entregas_hoje_abertas'] = $carga[(int)$r['id']] ?? 0;
            return $out;
        }, $rows);
        return [200, ['entregadores' => $lista, 'config' => $config,
            'usuario' => ['id' => $usuarioId, 'admin' => $ehAdmin(), 'pode_operar' => $podeOperar()]]];
    }
    case 'entregas/entregadores/criar': {
        $dados = $validarEntregador($body, null);
        if (isset($dados[0]) && is_int($dados[0])) return $dados;
        $id = $exec("INSERT INTO `{$p}entregas_entregadores`
            (nome, telefone, whatsapp, veiculo, placa, disponibilidade, app_navegacao,
             tipo, plataforma, solicitado_por, codigo_corrida, ativo, observacoes)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)",
            [$dados['nome'], $dados['telefone'], $dados['whatsapp'], $dados['veiculo'],
             $dados['placa'], $dados['disponibilidade'], $dados['app_navegacao'],
             $dados['tipo'], $dados['plataforma'], $dados['solicitado_por'],
             $dados['codigo_corrida'], $dados['ativo'], $dados['observacoes']]);
        return [201, ['entregador' => $entregadorOut($one(
            "SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1", [$id]))]];
    }
    case 'entregas/entregadores/atualizar': {
        $id = (int)($body['id'] ?? 0);
        $atual = $id ? $one("SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1", [$id]) : null;
        if (!$atual) return $err('Entregador não encontrado. Atualize a lista e tente de novo.', 404);
        $dados = $validarEntregador($body, $atual);
        if (isset($dados[0]) && is_int($dados[0])) return $dados;
        $exec("UPDATE `{$p}entregas_entregadores` SET nome = ?, telefone = ?, whatsapp = ?,
                veiculo = ?, placa = ?, disponibilidade = ?, app_navegacao = ?,
                tipo = ?, plataforma = ?, solicitado_por = ?, codigo_corrida = ?,
                ativo = ?, observacoes = ? WHERE id = ?",
            [$dados['nome'], $dados['telefone'], $dados['whatsapp'], $dados['veiculo'],
             $dados['placa'], $dados['disponibilidade'], $dados['app_navegacao'],
             $dados['tipo'], $dados['plataforma'], $dados['solicitado_por'],
             $dados['codigo_corrida'], $dados['ativo'], $dados['observacoes'], $id]);
        if (empty($dados['ativo'])) {
            // Desativar não apaga histórico; entregas abertas continuam
            // atribuídas até serem remanejadas (aviso honesto).
            $abertas = (int)($one("SELECT COUNT(*) AS c FROM `{$p}entregas_entregas`
                WHERE entregador_id = ? AND status IN ('atribuida','a_caminho')", [$id])['c'] ?? 0);
            if ($abertas > 0) {
                return [200, ['entregador' => $entregadorOut($one(
                    "SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1", [$id])),
                    'avisos' => ['Entregador desativado, mas ainda tem ' . $abertas
                        . ' entrega(s) aberta(s) atribuída(s): remaneje na fila.']]];
            }
        }
        return [200, ['entregador' => $entregadorOut($one(
            "SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1", [$id]))]];
    }
    case 'entregas/entregadores/disponibilidade': {
        $id = (int)($body['id'] ?? $body['entregador_id'] ?? 0);
        $disp = (string)($body['disponibilidade'] ?? '');
        if (!in_array($disp, ['disponivel', 'em_rota', 'indisponivel', 'folga'], true)) {
            return $err('Disponibilidade inválida: use disponível, em rota, indisponível ou folga.');
        }
        $atual = $id ? $one("SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1", [$id]) : null;
        if (!$atual) return $err('Entregador não encontrado. Atualize a lista e tente de novo.', 404);
        $exec("UPDATE `{$p}entregas_entregadores` SET disponibilidade = ? WHERE id = ?", [$disp, $id]);
        return [200, ['entregador' => $entregadorOut($one(
            "SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1", [$id]))]];
    }
    case 'entregas/entregadores/excluir': {
        $id = (int)($body['id'] ?? 0);
        $atual = $id ? $one("SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1", [$id]) : null;
        if (!$atual) return $err('Entregador não encontrado. Atualize a lista e tente de novo.', 404);
        $usos = (int)($one("SELECT (SELECT COUNT(*) FROM `{$p}entregas_entregas` WHERE entregador_id = ?)
            + (SELECT COUNT(*) FROM `{$p}entregas_acertos` WHERE entregador_id = ?)
            + (SELECT COUNT(*) FROM `{$p}entregas_viagens` WHERE entregador_id = ?) AS c",
            [$id, $id, $id])['c'] ?? 0);
        if ($usos > 0) {
            return $err('Este entregador já tem entregas/acertos registrados: desative em vez de excluir, para não perder o histórico.', 409);
        }
        $exec("DELETE FROM `{$p}entregas_entregadores` WHERE id = ?", [$id]);
        return [200, ['excluido' => $id, 'mensagem' => 'Entregador excluído.']];
    }
    case 'entregas/taxa/simular': {
        $in = array_merge($query, $body);
        $bairro = $texto($in['bairro'] ?? '', 90);
        $distancia = $in['distancia_km'] ?? null;
        $valor = $dinheiro($in['valor_pedido'] ?? $in['valor_a_receber'] ?? 0);
        $sim = (string)($in['modalidade'] ?? 'entrega') === 'retirada'
            ? ['taxa' => 0.0, 'origem' => 'retirada', 'detalhe' => 'Retirada na loja: sem taxa.']
            : $simularTaxa($bairro, $distancia, $valor);
        return [200, ['bairro' => $bairro,
            'distancia_km' => $distancia === null || $distancia === '' ? null
                : round((float)str_replace(',', '.', (string)$distancia), 2),
            'valor_pedido' => $valor, 'taxa' => $sim['taxa'],
            'taxa_origem' => $sim['origem'], 'detalhe' => $sim['detalhe']]];
    }
    case 'entregas/criar': {
        $uuid = $texto($body['uuid'] ?? '', 64);
        if ($uuid !== '') {
            $ja = $one("SELECT id FROM `{$p}entregas_entregas` WHERE uuid = ? LIMIT 1", [$uuid]);
            if ($ja) return [200, ['entrega' => $detalheEntrega((int)$ja['id']),
                'ja_existia' => true,
                'avisos' => ['Esta entrega já estava criada: nada foi duplicado.']]];
        }
        $origemTipo = (string)($body['origem_tipo'] ?? 'avulsa');
        if (!in_array($origemTipo, ['avulsa', 'venda', 'os', 'pdv', 'pedido', 'troca', 'compra'], true)) {
            return $err('Origem inválida: use venda, OS, PDV, pedido, troca, compra ou avulsa.');
        }
        $modalidade = (string)($body['modalidade'] ?? 'entrega');
        if (!in_array($modalidade, ['entrega', 'retirada'], true)) {
            return $err('Modalidade inválida: use entrega ou retirada.');
        }
        $ehRetirada = $modalidade === 'retirada';
        $origemId = (int)($body['origem_id'] ?? 0) ?: null;
        $origemRef = $texto($body['origem_ref'] ?? '', 80);
        if ($origemTipo !== 'avulsa' && !$origemId && $origemRef === '') {
            return $err('Informe o número da ' . strtoupper($origemTipo) . ' de origem, ou crie como entrega avulsa.');
        }
        if (in_array($origemTipo, ['pedido', 'troca', 'compra'], true) && !$origemId) {
            return $err('Informe o número do ' . $origemTipo . ' de origem, ou crie como entrega avulsa.');
        }
        $viagemId = (int)($body['viagem_id'] ?? 0) ?: null;
        $viagem = null;
        if ($viagemId) {
            if ($ehRetirada) return $err('Retirada na loja não entra em viagem.');
            $viagem = $buscarViagem($viagemId);
            if (!$viagem) return $err('Viagem não encontrada. Atualize a lista e tente de novo.', 404);
            if ((string)$viagem['status'] !== 'aberta') {
                return $err('Viagem ' . $viagem['codigo'] . ' já está ' . $viagem['status']
                    . ': escolha uma viagem aberta.', 409);
            }
        }
        $clienteId = (int)($body['cliente_id'] ?? 0) ?: null;
        $clienteNome = $texto($body['cliente_nome'] ?? '', 190);
        $telefone = $texto($body['cliente_telefone'] ?? $body['telefone'] ?? '', 30);
        $enderecoIn = is_array($body['endereco'] ?? null) ? $body['endereco'] : [];
        $campoEnd = function (string $k, array $aliases, int $max) use ($body, $enderecoIn, $texto): string {
            foreach (array_merge([$k], $aliases) as $alias) {
                if (!empty($body[$alias]) && is_string($body[$alias])) return $texto($body[$alias], $max);
                if (!empty($enderecoIn[$alias])) return $texto($enderecoIn[$alias], $max);
            }
            return '';
        };
        $endereco = $campoEnd('endereco', ['rua', 'logradouro'], 255);
        $numero = $campoEnd('numero', [], 20);
        $complemento = $campoEnd('complemento', [], 120);
        $bairro = $campoEnd('bairro', [], 90);
        $cidade = $campoEnd('cidade', [], 90);
        $cep = $campoEnd('cep', [], 16);
        $valorReceber = array_key_exists('valor_a_receber', $body)
            ? $dinheiro($body['valor_a_receber']) : null;
        $avisos = [];
        $itensResumo = $texto($body['itens_resumo'] ?? '', 1000);
        // Origem pedido/troca/compra: tabelas próprias dos módulos, pelo Painel.
        if ($origemId && in_array($origemTipo, ['pedido', 'troca', 'compra'], true)) {
            $tabela = $p . ($origemTipo === 'compra' ? 'compras' : 'pedidos');
            $existe = $one("SELECT COUNT(*) AS c FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?", [$tabela]);
            if (empty($existe['c'])) {
                return $err('Módulo ' . ($origemTipo === 'pedido' ? 'Pedidos' : 'Compras')
                    . ' não instalado nesta base: crie como entrega avulsa.');
            }
            $origem = $one("SELECT * FROM `{$tabela}` WHERE id = ? LIMIT 1", [$origemId]);
            if (!$origem) {
                return $err(ucfirst($origemTipo) . ' #' . $origemId
                    . ' não encontrado na base. Confira o número ou crie como avulsa.', 404);
            }
            if ($origemTipo === 'troca'
                && !str_starts_with((string)($origem['tipo'] ?? ''), 'troca')) {
                return $err('Pedido #' . $origemId . ' não é uma troca: use origem pedido.', 409);
            }
            if (in_array($origemTipo, ['pedido', 'troca'], true)) {
                if (!$clienteId && !empty($origem['clientes_id'])) {
                    $clienteId = (int)$origem['clientes_id'];
                }
                if ($valorReceber === null) $valorReceber = $dinheiro($origem['valor_liquido'] ?? 0);
                if ($itensResumo === '') $itensResumo = $itensResumoPedido($origemId);
            } else {
                // Compra costuma ser coleta no fornecedor: nome completa,
                // valor só entra se não informado (0 explícito é respeitado).
                if ($clienteNome === '') $clienteNome = $texto($origem['fornecedor_nome'] ?? '', 190);
                if ($valorReceber === null) $valorReceber = $dinheiro($origem['valor_total'] ?? 0);
            }
        }
        // Origem venda/OS/PDV: completa cliente/valor pela APIv2.
        if ($origemId && in_array($origemTipo, ['venda', 'pdv', 'os'], true)) {
            $path = $origemTipo === 'os' ? 'os/' . $origemId : 'vendas/' . $origemId;
            $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', $path);
            if (!$r['ok']) {
                return (int)$r['status'] === 404
                    ? $err(strtoupper($origemTipo) . ' #' . $origemId
                        . ' não encontrada na base. Confira o número ou crie como avulsa.', 404)
                    : [502, ['code' => 'MAPOS_API_ERROR',
                        'message' => 'Não foi possível ler a origem na base (HTTP ' . $r['status']
                            . '). Tente de novo ou crie como avulsa.']];
            }
            $d = is_array($r['data']['data'] ?? null) ? $r['data']['data'] : [];
            if (!$clienteId && !empty($d['cliente']['id'])) $clienteId = (int)$d['cliente']['id'];
            if ($clienteNome === '' && !empty($d['cliente']['nome'])) {
                $clienteNome = $texto($d['cliente']['nome'], 190);
            }
            if ($valorReceber === null) {
                $totais = is_array($d['totais'] ?? null) ? $d['totais'] : [];
                $valorReceber = $dinheiro($totais['total'] ?? $d['valor_total']
                    ?? $d['total'] ?? $d['valor'] ?? 0);
            }
            if ($itensResumo === '') $itensResumo = $itensResumoApi($d);
        }
        if ($clienteId) {
            $rCli = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'clientes/' . $clienteId);
            if ($rCli['ok']) {
                $c = is_array($rCli['data']['data'] ?? null) ? $rCli['data']['data'] : [];
                if ($clienteNome === '') $clienteNome = $texto($c['nome'] ?? '', 190);
                if ($telefone === '') {
                    $telefone = $texto(($c['celular'] ?? '') !== '' ? $c['celular'] : ($c['telefone'] ?? ''), 30);
                }
                $e = is_array($c['endereco'] ?? null) ? $c['endereco'] : [];
                if ($endereco === '') $endereco = $texto($e['rua'] ?? '', 255);
                if ($numero === '') $numero = $texto($e['numero'] ?? '', 20);
                if ($complemento === '') $complemento = $texto($e['complemento'] ?? '', 120);
                if ($bairro === '') $bairro = $texto($e['bairro'] ?? '', 90);
                if ($cidade === '') $cidade = $texto($e['cidade'] ?? '', 90);
                if ($cep === '') $cep = $texto($e['cep'] ?? '', 16);
            } elseif ((int)$rCli['status'] === 404) {
                return $err('Cliente #' . $clienteId
                    . ' não encontrado na base. Selecione o cliente de novo (busca por nome/documento).');
            } else {
                $avisos[] = 'Não foi possível confirmar o cliente na base agora (HTTP '
                    . $rCli['status'] . '); confira o vínculo depois.';
            }
        }
        if ($clienteNome === '' && !$clienteId) {
            return $err('Cliente obrigatório: selecione o cliente cadastrado ou informe o nome de quem vai receber.');
        }
        if ($endereco === '' && !$ehRetirada) {
            return $err('Informe o endereço de entrega (rua/avenida). Sem endereço o entregador não tem para onde ir.');
        }
        $valorReceber = max(0, round((float)($valorReceber ?? 0), 2));
        $distancia = isset($body['distancia_km']) && $body['distancia_km'] !== ''
            ? round(max(0, (float)str_replace(',', '.', (string)$body['distancia_km'])), 2) : null;
        if ($ehRetirada) {
            $taxa = 0.0;
            $taxaOrigem = 'retirada';
        } elseif (array_key_exists('taxa_entrega', $body) && $body['taxa_entrega'] !== null && $body['taxa_entrega'] !== '') {
            $taxa = max(0, $dinheiro($body['taxa_entrega']));
            $taxaOrigem = 'manual';
        } else {
            $sim = $simularTaxa($bairro, $distancia, $valorReceber);
            $taxa = $sim['taxa'];
            $taxaOrigem = $sim['origem'];
            if ($taxa > 0) $avisos[] = 'Taxa de entrega calculada: R$ '
                . number_format($taxa, 2, ',', '.') . ' (' . $sim['detalhe'] . ')';
        }
        $prioridade = (string)($body['prioridade'] ?? 'normal');
        if (!in_array($prioridade, ['baixa', 'normal', 'alta', 'urgente'], true)) {
            return $err('Prioridade inválida: use baixa, normal, alta ou urgente.');
        }
        $prazo = null;
        $prazoIn = trim((string)($body['prazo'] ?? ''));
        if ($prazoIn !== '') {
            $ts = strtotime($prazoIn);
            if (!$ts) return $err('Prazo inválido: informe data e hora (ex.: 2026-12-11 18:30).');
            $prazo = date('Y-m-d H:i:s', $ts);
        } elseif ($config['prazo_padrao_minutos'] > 0) {
            $prazo = date('Y-m-d H:i:s', time() + $config['prazo_padrao_minutos'] * 60);
        }
        $entregadorId = (int)($body['entregador_id'] ?? 0) ?: null;
        if ($ehRetirada && $entregadorId) {
            return $err('Retirada na loja não tem entregador: o cliente retira no balcão.');
        }
        if (!$entregadorId && $viagem && !empty($viagem['entregador_id'])) {
            $entregadorId = (int)$viagem['entregador_id'];
        }
        $entregadorNome = '';
        $status = 'aguardando';
        if ($entregadorId) {
            $ent = $one("SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1", [$entregadorId]);
            if (!$ent) return $err('Entregador não encontrado. Selecione de novo na lista.', 404);
            if (empty($ent['ativo'])) return $err('Entregador desativado: escolha outro ou reative o cadastro.');
            $entregadorNome = (string)$ent['nome'];
            $status = 'atribuida';
        }
        $codigoConfirmacao = str_pad((string)random_int(0, (10 ** $config['codigo_confirmacao_digitos']) - 1),
            $config['codigo_confirmacao_digitos'], '0', STR_PAD_LEFT);
        $rotaData = $prazo ? substr($prazo, 0, 10) : date('Y-m-d');
        $rotaOrdem = 0;
        if ($entregadorId) {
            $rotaOrdem = (int)($one("SELECT COALESCE(MAX(rota_ordem),0) AS m
                FROM `{$p}entregas_entregas` WHERE entregador_id = ? AND rota_data = ?",
                [$entregadorId, $rotaData])['m'] ?? 0) + 1;
        }
        $viagemOrdem = $viagem ? (int)($one("SELECT COALESCE(MAX(viagem_ordem),0) AS m
            FROM `{$p}entregas_entregas` WHERE viagem_id = ?", [$viagemId])['m'] ?? 0) + 1 : 0;
        $id = $exec("INSERT INTO `{$p}entregas_entregas`
            (uuid, origem_tipo, origem_id, origem_ref, modalidade, viagem_id, viagem_ordem,
             cliente_id, cliente_nome, cliente_telefone,
             endereco, numero, complemento, bairro, cidade, cep, referencia, distancia_km,
             valor_a_receber, taxa_entrega, taxa_origem, prioridade, prazo, rota_data, rota_ordem,
             status, entregador_id, entregador_nome, observacoes, codigo_confirmacao,
             usuarios_id, criado_por_nome, atribuida_em, itens_resumo)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
            [$uuid !== '' ? $uuid : null, $origemTipo, $origemId, $origemRef,
             $modalidade, $viagemId, $viagemOrdem,
             $clienteId, $clienteNome, $telefone, $endereco, $numero, $complemento,
             $bairro, $cidade, $cep, $texto($body['referencia'] ?? '', 190), $distancia,
             $valorReceber, $taxa, $taxaOrigem, $prioridade, $prazo, $rotaData, $rotaOrdem,
             $status, $entregadorId, $entregadorNome,
             $texto($body['observacoes'] ?? '', 2000) ?: null, $codigoConfirmacao,
             $usuarioId ?: null, $usuarioNome,
             $entregadorId ? date('Y-m-d H:i:s') : null,
             $itensResumo !== '' ? $itensResumo : null]);
        $codigo = 'ENT-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT);
        $exec("UPDATE `{$p}entregas_entregas` SET codigo = ? WHERE id = ?", [$codigo, $id]);
        $historico($id, 'criada', ($ehRetirada ? 'Retirada ' : 'Entrega ') . $codigo
            . ' criada (' . $origemTipo . ($origemId ? ' #' . $origemId : '')
            . ') para ' . $clienteNome . '.'
            . ($viagem ? ' Viagem ' . $viagem['codigo'] . '.' : ''));
        if ($entregadorId) $historico($id, 'atribuida', 'Atribuída a ' . $entregadorNome . ' na criação.');
        return [201, ['entrega' => $detalheEntrega($id), 'avisos' => $avisos]];
    }
    case 'entregas/listar': {
        $limite = max(1, min(200, (int)($query['limite'] ?? $config['limite_lista'])));
        $where = []; $params = [];
        if (!empty($query['status'])) {
            $statusList = array_values(array_filter(array_map('trim',
                explode(',', (string)$query['status']))));
            $validos = array_intersect($statusList,
                ['aguardando', 'atribuida', 'a_caminho', 'entregue', 'nao_entregue', 'cancelada']);
            if ($validos) {
                $where[] = 'e.status IN (' . implode(',', array_fill(0, count($validos), '?')) . ')';
                array_push($params, ...$validos);
            }
        }
        if (!empty($query['entregador_id'])) {
            $where[] = 'e.entregador_id = ?'; $params[] = (int)$query['entregador_id'];
        }
        if (!empty($query['modalidade'])) {
            if (!in_array((string)$query['modalidade'], ['entrega', 'retirada'], true)) {
                return $err('Modalidade inválida: use entrega ou retirada.');
            }
            $where[] = 'e.modalidade = ?'; $params[] = (string)$query['modalidade'];
        }
        if (!empty($query['viagem_id'])) {
            $where[] = 'e.viagem_id = ?'; $params[] = (int)$query['viagem_id'];
        }
        if (!empty($query['data']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$query['data'])) {
            $where[] = 'e.rota_data = ?'; $params[] = (string)$query['data'];
        }
        if (!empty($query['busca'])) {
            $where[] = '(e.cliente_nome LIKE ? OR e.codigo LIKE ? OR e.bairro LIKE ?
                         OR e.cliente_telefone LIKE ? OR CAST(e.origem_id AS CHAR) = ?)';
            $b = '%' . (string)$query['busca'] . '%';
            array_push($params, $b, $b, $b, $b, (string)$query['busca']);
        }
        $rows = $all("SELECT e.*, en.app_navegacao AS entregador_app,
                en.tipo AS entregador_tipo, en.plataforma AS entregador_plataforma,
                en.solicitado_por AS entregador_solicitado_por,
                v.codigo AS viagem_codigo
            FROM `{$p}entregas_entregas` e
            LEFT JOIN `{$p}entregas_entregadores` en ON en.id = e.entregador_id
            LEFT JOIN `{$p}entregas_viagens` v ON v.id = e.viagem_id"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . " ORDER BY FIELD(e.status,'a_caminho','atribuida','aguardando','nao_entregue','entregue','cancelada'),
                FIELD(e.prioridade,'urgente','alta','normal','baixa'),
                (e.prazo IS NULL), e.prazo, e.id LIMIT {$limite}", $params);
        return [200, ['entregas' => array_map(fn($r) => $entregaOut($r), $rows),
            'limite' => $limite, 'config' => $config,
            'usuario' => ['id' => $usuarioId, 'admin' => $ehAdmin(), 'pode_operar' => $podeOperar()]]];
    }
    case 'entregas/detalhe': {
        $id = (int)($query['id'] ?? $body['id'] ?? 0);
        $detalhe = $id ? $detalheEntrega($id, !empty($query['foto'])) : null;
        if (!$detalhe) return $err('Entrega não encontrada nesta base. Atualize a fila e tente de novo.', 404);
        return [200, ['entrega' => $detalhe, 'config' => $config]];
    }
    case 'entregas/comprovante': {
        $id = (int)($query['id'] ?? 0);
        $r = $id ? $buscarEntrega($id) : null;
        if (!$r) return $err('Entrega não encontrada nesta base.', 404);
        $out = $entregaOut($r, true);
        return [200, ['comprovante' => [
            'entrega_id' => (int)$r['id'], 'codigo' => (string)$r['codigo'],
            'status' => (string)$r['status'],
            'codigo_confirmacao' => (string)$r['codigo_confirmacao'],
            'codigo_confirmado' => !empty($r['codigo_confirmado']),
            'recebido_por' => (string)$r['recebido_por'],
            'assinatura_nome' => (string)$r['assinatura_nome'],
            'tem_foto' => $out['tem_foto'], 'foto_mime' => $out['foto_mime'],
            'foto_bytes' => $out['foto_bytes'],
            'foto_base64' => $out['foto_base64'] ?? null,
            'foto_data_uri' => $out['foto_data_uri'] ?? null,
            'forma_recebimento' => $r['forma_recebimento'],
            'valor_recebido' => $out['valor_recebido'], 'troco' => $out['troco'],
            'entregue_em' => $r['entregue_em'],
            'entregador_nome' => (string)$r['entregador_nome'],
            'modalidade' => $out['modalidade'], 'viagem_id' => $out['viagem_id'],
            'viagem_codigo' => $out['viagem_codigo'],
            'cliente_nome' => (string)$r['cliente_nome']]]];
    }
    case 'entregas/atualizar': {
        $id = (int)($body['id'] ?? 0);
        $atual = $id ? $buscarEntrega($id) : null;
        if (!$atual) return $err('Entrega não encontrada. Atualize a fila e tente de novo.', 404);
        if (in_array((string)$atual['status'], ['entregue', 'cancelada'], true)) {
            return $err('Entrega já ' . $atual['status'] . ': não dá para editar. Crie uma nova se precisar corrigir.', 409);
        }
        $modalidadeAtual = (string)($atual['modalidade'] ?? 'entrega') ?: 'entrega';
        $modalidadeNova = array_key_exists('modalidade', $body)
            ? (string)$body['modalidade'] : $modalidadeAtual;
        if (!in_array($modalidadeNova, ['entrega', 'retirada'], true)) {
            return $err('Modalidade inválida: use entrega ou retirada.');
        }
        $trocouModalidade = $modalidadeNova !== $modalidadeAtual;
        if ($trocouModalidade
            && !in_array((string)$atual['status'], ['aguardando', 'atribuida'], true)) {
            return $err('Só dá para trocar entre entrega e retirada enquanto está '
                . 'aguardando ou atribuída.', 409);
        }
        $enderecoFinal = array_key_exists('endereco', $body)
            ? $texto($body['endereco'], 255) : (string)$atual['endereco'];
        if ($modalidadeNova === 'entrega' && $enderecoFinal === '') {
            return $err('Informe o endereço de entrega (rua/avenida). Sem endereço o entregador não tem para onde ir.');
        }
        $sets = []; $params = [];
        $camposTexto = ['cliente_nome' => 190, 'cliente_telefone' => 30, 'endereco' => 255,
            'numero' => 20, 'complemento' => 120, 'bairro' => 90, 'cidade' => 90,
            'cep' => 16, 'referencia' => 190, 'observacoes' => 2000];
        foreach ($camposTexto as $campo => $max) {
            if (array_key_exists($campo, $body)) {
                $sets[] = "`{$campo}` = ?"; $params[] = $texto($body[$campo], $max);
            }
        }
        if (array_key_exists('cliente_id', $body)) {
            $sets[] = '`cliente_id` = ?';
            $params[] = (int)$body['cliente_id'] ?: null;
        }
        if (array_key_exists('valor_a_receber', $body)) {
            $sets[] = '`valor_a_receber` = ?';
            $params[] = max(0, $dinheiro($body['valor_a_receber']));
        }
        if ($modalidadeNova === 'retirada') {
            // Retirada: taxa sempre 0, sem entregador, fora de viagem/rota.
            $sets[] = '`taxa_entrega` = 0';
            $sets[] = "`taxa_origem` = 'retirada'";
            if ($trocouModalidade) {
                $sets[] = "`modalidade` = 'retirada'";
                $sets[] = '`entregador_id` = NULL';
                $sets[] = "`entregador_nome` = ''";
                $sets[] = "`status` = 'aguardando'";
                $sets[] = '`rota_ordem` = 0';
                $sets[] = '`viagem_id` = NULL';
                $sets[] = '`viagem_ordem` = 0';
            }
        } elseif (array_key_exists('taxa_entrega', $body)) {
            $sets[] = '`taxa_entrega` = ?'; $params[] = max(0, $dinheiro($body['taxa_entrega']));
            $sets[] = "`taxa_origem` = 'manual'";
            if ($trocouModalidade) $sets[] = "`modalidade` = 'entrega'";
        } elseif ($trocouModalidade) {
            $sets[] = "`modalidade` = 'entrega'";
            $sim = $simularTaxa(
                array_key_exists('bairro', $body) ? $texto($body['bairro'], 90) : (string)$atual['bairro'],
                array_key_exists('distancia_km', $body) ? $body['distancia_km'] : $atual['distancia_km'],
                array_key_exists('valor_a_receber', $body)
                    ? max(0, $dinheiro($body['valor_a_receber'])) : (float)$atual['valor_a_receber']);
            $sets[] = '`taxa_entrega` = ?'; $params[] = $sim['taxa'];
            $sets[] = '`taxa_origem` = ?'; $params[] = $sim['origem'];
        }
        if (array_key_exists('distancia_km', $body)) {
            $sets[] = '`distancia_km` = ?';
            $params[] = $body['distancia_km'] === '' || $body['distancia_km'] === null ? null
                : round(max(0, (float)str_replace(',', '.', (string)$body['distancia_km'])), 2);
        }
        if (array_key_exists('prioridade', $body)) {
            if (!in_array((string)$body['prioridade'], ['baixa', 'normal', 'alta', 'urgente'], true)) {
                return $err('Prioridade inválida: use baixa, normal, alta ou urgente.');
            }
            $sets[] = '`prioridade` = ?'; $params[] = (string)$body['prioridade'];
        }
        if (array_key_exists('prazo', $body)) {
            $prazoIn = trim((string)$body['prazo']);
            if ($prazoIn === '') {
                $sets[] = '`prazo` = NULL';
            } else {
                $ts = strtotime($prazoIn);
                if (!$ts) return $err('Prazo inválido: informe data e hora (ex.: 2026-12-11 18:30).');
                $sets[] = '`prazo` = ?'; $params[] = date('Y-m-d H:i:s', $ts);
                $sets[] = '`rota_data` = ?'; $params[] = date('Y-m-d', $ts);
            }
        }
        if (!$sets) return $err('Nada para atualizar: informe ao menos um campo.');
        $params[] = $id;
        $exec("UPDATE `{$p}entregas_entregas` SET " . implode(', ', $sets) . " WHERE id = ?", $params);
        $historico($id, 'atualizada', $trocouModalidade
            ? 'Modalidade alterada para ' . $modalidadeNova . '.'
            : 'Dados da entrega atualizados.');
        return [200, ['entrega' => $detalheEntrega($id)]];
    }
    case 'entregas/atribuir': {
        $id = (int)($body['id'] ?? $body['entrega_id'] ?? 0);
        $atual = $id ? $buscarEntrega($id) : null;
        if (!$atual) return $err('Entrega não encontrada. Atualize a fila e tente de novo.', 404);
        if (in_array((string)$atual['status'], ['entregue', 'cancelada'], true)) {
            return $err('Entrega já ' . $atual['status'] . ': não dá para atribuir.', 409);
        }
        $entregadorId = array_key_exists('entregador_id', $body) && $body['entregador_id'] !== null
            ? (int)$body['entregador_id'] : 0;
        if ($entregadorId && (string)($atual['modalidade'] ?? 'entrega') === 'retirada') {
            return $err('Retirada na loja não tem entregador: o cliente retira no balcão.');
        }
        if (!$entregadorId) {
            $exec("UPDATE `{$p}entregas_entregas` SET entregador_id = NULL, entregador_nome = '',
                    status = 'aguardando', rota_ordem = 0 WHERE id = ?", [$id]);
            $historico($id, 'desatribuida', 'Entrega voltou para a fila (sem entregador).');
            return [200, ['entrega' => $detalheEntrega($id)]];
        }
        $ent = $one("SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1", [$entregadorId]);
        if (!$ent) return $err('Entregador não encontrado. Selecione de novo na lista.', 404);
        if (empty($ent['ativo'])) return $err('Entregador desativado: escolha outro ou reative o cadastro.');
        $avisos = [];
        if ((string)$ent['disponibilidade'] !== 'disponivel') {
            $avisos[] = 'Entregador está como "' . $ent['disponibilidade']
                . '": entrega atribuída mesmo assim, confira com ele.';
        }
        $novoStatus = (string)$atual['status'] === 'a_caminho' ? 'a_caminho' : 'atribuida';
        $rotaData = (string)($atual['rota_data'] ?: date('Y-m-d'));
        $ordem = (int)$atual['rota_ordem'];
        if ((int)($atual['entregador_id'] ?? 0) !== $entregadorId || $ordem <= 0) {
            $ordem = (int)($one("SELECT COALESCE(MAX(rota_ordem),0) AS m
                FROM `{$p}entregas_entregas` WHERE entregador_id = ? AND rota_data = ? AND id <> ?",
                [$entregadorId, $rotaData, $id])['m'] ?? 0) + 1;
        }
        $exec("UPDATE `{$p}entregas_entregas` SET entregador_id = ?, entregador_nome = ?,
                status = ?, rota_ordem = ?, atribuida_em = NOW(), motivo = '',
                aceita_em = NULL, nova_atribuicao_em = NOW() WHERE id = ?",
            [$entregadorId, (string)$ent['nome'], $novoStatus, $ordem, $id]);
        $historico($id, 'atribuida', 'Atribuída a ' . $ent['nome'] . '.');
        return [200, ['entrega' => $detalheEntrega($id), 'avisos' => $avisos]];
    }
    case 'entregas/status':
    case 'entregas/confirmar': {
        $id = (int)($body['id'] ?? $body['entrega_id'] ?? 0);
        $atual = $id ? $buscarEntrega($id) : null;
        if (!$atual) return $err('Entrega não encontrada. Atualize a fila e tente de novo.', 404);
        $novo = $route === 'entregas/confirmar' ? 'entregue'
            : (string)($body['status'] ?? '');
        if (!in_array($novo, ['aguardando', 'atribuida', 'a_caminho', 'entregue',
                              'nao_entregue', 'cancelada'], true)) {
            return $err('Status inválido: use aguardando, atribuída, a caminho, entregue, não entregue ou cancelada.');
        }
        $statusAtual = (string)$atual['status'];
        if ($statusAtual === 'entregue' && $novo === 'entregue') {
            return [200, ['entrega' => $detalheEntrega($id), 'ja_entregue' => true,
                'avisos' => ['Entrega já estava confirmada: recebimento não foi duplicado.']]];
        }
        if (in_array($statusAtual, ['entregue', 'cancelada'], true)) {
            return $err('Entrega já ' . $statusAtual . ': status não muda mais.', 409);
        }
        $motivo = $texto($body['motivo'] ?? '', 500);
        if ($novo === 'atribuida') {
            return $err('Para atribuir, use a ação de atribuir entregador (entregas/atribuir).');
        }
        if ($novo === 'aguardando') {
            if (!in_array($statusAtual, ['atribuida', 'a_caminho', 'nao_entregue'], true)) {
                return $err('Entrega em "' . $statusAtual . '" não volta para aguardando.', 409);
            }
            $exec("UPDATE `{$p}entregas_entregas` SET status = 'aguardando',
                    entregador_id = NULL, entregador_nome = '', rota_ordem = 0,
                    motivo = ? WHERE id = ?", [$motivo, $id]);
            $historico($id, 'reaberta', 'Voltou para a fila.' . ($motivo !== '' ? ' Motivo: ' . $motivo : ''));
            return [200, ['entrega' => $detalheEntrega($id)]];
        }
        if ($novo === 'a_caminho') {
            if ((string)($atual['modalidade'] ?? 'entrega') === 'retirada') {
                return $err('Retirada na loja não sai para entrega: confirme quando o cliente retirar.');
            }
            if (empty($atual['entregador_id'])) {
                return $err('Atribua um entregador antes de marcar "a caminho".');
            }
            if (!in_array($statusAtual, ['atribuida', 'nao_entregue'], true)) {
                return $err('Entrega em "' . $statusAtual . '" não pode sair para entrega agora.', 409);
            }
            $exec("UPDATE `{$p}entregas_entregas` SET status = 'a_caminho',
                    saiu_em = NOW(), motivo = '' WHERE id = ?", [$id]);
            $ent = $one("SELECT id FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1",
                [(int)$atual['entregador_id']]);
            if ($ent) $exec("UPDATE `{$p}entregas_entregadores`
                SET disponibilidade = 'em_rota' WHERE id = ?", [(int)$atual['entregador_id']]);
            $historico($id, 'a_caminho', 'Saiu para entrega com ' . $atual['entregador_nome'] . '.');
            $detalhe = $detalheEntrega($id);
            $wa = $whatsappLink($atual, 'saiu');
            return [200, ['entrega' => $detalhe,
                'whatsapp' => $wa['ok'] ? $wa : null,
                'avisos' => $wa['ok'] ? [] : [$wa['erro']]]];
        }
        if (in_array($novo, ['nao_entregue', 'cancelada'], true)) {
            if ($motivo === '') {
                return $err($novo === 'cancelada'
                    ? 'Informe o motivo do cancelamento.'
                    : 'Informe o motivo de não ter entregue (ex.: cliente ausente, endereço não localizado).');
            }
            $coluna = $novo === 'cancelada' ? 'cancelada_em' : 'nao_entregue_em';
            $exec("UPDATE `{$p}entregas_entregas` SET status = ?, motivo = ?,
                    `{$coluna}` = NOW() WHERE id = ?", [$novo, $motivo, $id]);
            $historico($id, $novo, ($novo === 'cancelada' ? 'Cancelada. ' : 'Não entregue. ')
                . 'Motivo: ' . $motivo);
            return [200, ['entrega' => $detalheEntrega($id)]];
        }
        // ---- entregue (confirmar) ----
        $avisos = [];
        $codigoIn = trim((string)($body['codigo'] ?? $body['codigo_confirmacao'] ?? ''));
        $codigoOk = false;
        if ($codigoIn !== '') {
            if (!hash_equals((string)$atual['codigo_confirmacao'], $codigoIn)) {
                $exec("UPDATE `{$p}entregas_entregas`
                    SET codigo_tentativas = codigo_tentativas + 1 WHERE id = ?", [$id]);
                $historico($id, 'codigo_recusado', 'Código de confirmação informado não confere.');
                return $err('Código de confirmação não confere. Confira com o cliente e tente de novo.');
            }
            $codigoOk = true;
        } elseif (!empty($config['exigir_codigo_confirmacao'])) {
            return $err('Informe o código de confirmação que o cliente recebeu (exigido na configuração do módulo).');
        }
        $recebidoPor = $texto($body['recebido_por'] ?? $body['assinatura_nome'] ?? '', 160);
        $assinatura = $texto($body['assinatura_nome'] ?? $body['recebido_por'] ?? '', 160);
        if (!empty($config['exigir_assinatura']) && $assinatura === '') {
            return $err('Informe o nome de quem recebeu (assinatura exigida na configuração do módulo).');
        }
        // Foto do comprovante: base64 limitado, tipo conferido pelos bytes.
        $fotoB64 = trim((string)($body['foto_base64'] ?? ''));
        $fotoMime = ''; $fotoBytes = 0; $fotoHash = '';
        if ($fotoB64 !== '') {
            if (preg_match('#^data:([^;]+);base64,#', $fotoB64, $m)) {
                $fotoMime = strtolower(trim($m[1]));
                $fotoB64 = (string)preg_replace('#^data:[^;]+;base64,#', '', $fotoB64);
            }
            if (strlen($fotoB64) > (int)($config['foto_max_kb'] * 1024 * 4 / 3) + 1024) {
                return $err('Foto grande demais: reduza para até ' . $config['foto_max_kb']
                    . ' KB (configuração do módulo) e tente de novo.');
            }
            $binario = base64_decode($fotoB64, true);
            if ($binario === false || $binario === '') return $err('Foto ilegível (base64 inválido). Tire/envie de novo.');
            $fotoBytes = strlen($binario);
            if ($fotoBytes > $config['foto_max_kb'] * 1024) {
                return $err('Foto grande demais: reduza para até ' . $config['foto_max_kb'] . ' KB e tente de novo.');
            }
            $mimeReal = str_starts_with($binario, "\xFF\xD8\xFF") ? 'image/jpeg'
                : (str_starts_with($binario, "\x89PNG") ? 'image/png'
                : (str_starts_with($binario, 'RIFF') && substr($binario, 8, 4) === 'WEBP'
                    ? 'image/webp' : ''));
            if ($mimeReal === '') return $err('Foto em formato não aceito: envie JPEG, PNG ou WebP.');
            $fotoMime = $mimeReal;
            $fotoHash = hash('sha256', $binario);
            $fotoB64 = base64_encode($binario);
        } elseif (!empty($config['exigir_foto']) && empty($atual['foto_hash'])) {
            return $err('Envie a foto do comprovante (exigida na configuração do módulo).');
        }
        $forma = (string)($body['forma_recebimento'] ?? '');
        $devido = round((float)$atual['valor_a_receber'], 2);
        if ($forma === '') $forma = $devido > 0 ? 'dinheiro' : 'sem_cobranca';
        if (!in_array($forma, ['dinheiro', 'pix', 'cartao', 'crediario', 'sem_cobranca'], true)) {
            return $err('Forma de recebimento inválida: use dinheiro, Pix, cartão, crediário ou sem cobrança.');
        }
        $trocoPara = isset($body['troco_para']) && $body['troco_para'] !== ''
            ? $dinheiro($body['troco_para'])
            : (isset($body['valor_entregue_cliente']) && $body['valor_entregue_cliente'] !== ''
                ? $dinheiro($body['valor_entregue_cliente']) : null);
        $valorRecebidoIn = isset($body['valor_recebido']) && $body['valor_recebido'] !== ''
            ? $dinheiro($body['valor_recebido']) : null;
        $troco = 0.0;
        if ($forma === 'sem_cobranca') {
            $valorRecebido = 0.0;
            if ($devido > 0) $avisos[] = 'Entrega com valor a receber de R$ '
                . number_format($devido, 2, ',', '.') . ' confirmada como sem cobrança.';
        } elseif ($trocoPara !== null && $trocoPara > 0) {
            if ($trocoPara < $devido) {
                return $err('Valor entregue pelo cliente (R$ '
                    . number_format($trocoPara, 2, ',', '.') . ') é menor que o valor a receber (R$ '
                    . number_format($devido, 2, ',', '.') . ').');
            }
            $troco = round($trocoPara - $devido, 2);
            $valorRecebido = $valorRecebidoIn !== null && $valorRecebidoIn <= $devido
                ? $valorRecebidoIn : $devido;
        } elseif ($valorRecebidoIn !== null) {
            if ($forma === 'dinheiro' && $valorRecebidoIn > $devido && $devido > 0) {
                // Cliente entregou nota maior: excedente é troco, o caixa
                // espera só o valor devido no acerto do entregador.
                $troco = round($valorRecebidoIn - $devido, 2);
                $trocoPara = $valorRecebidoIn;
                $valorRecebido = $devido;
                $avisos[] = 'Troco de R$ ' . number_format($troco, 2, ',', '.')
                    . ' calculado (cliente entregou R$ '
                    . number_format($valorRecebidoIn, 2, ',', '.') . ').';
            } else {
                $valorRecebido = max(0, $valorRecebidoIn);
            }
        } else {
            $valorRecebido = $devido;
        }
        if ($forma !== 'sem_cobranca' && $devido > 0 && $valorRecebido < $devido) {
            $avisos[] = 'Recebido R$ ' . number_format($valorRecebido, 2, ',', '.')
                . ' de R$ ' . number_format($devido, 2, ',', '.')
                . ': diferença de R$ ' . number_format($devido - $valorRecebido, 2, ',', '.')
                . ' fica registrada para conferência.';
        }
        $exec("UPDATE `{$p}entregas_entregas` SET status = 'entregue', entregue_em = NOW(),
                motivo = '', codigo_confirmado = ?, recebido_por = ?, assinatura_nome = ?,
                forma_recebimento = ?, valor_recebido = ?, troco_para = ?, troco = ?
                " . ($fotoB64 !== '' ? ", foto_base64 = ?, foto_mime = ?, foto_bytes = ?, foto_hash = ?" : '')
            . " WHERE id = ?",
            array_merge([$codigoOk ? 1 : (int)$atual['codigo_confirmado'],
                $recebidoPor, $assinatura, $forma, $valorRecebido, $trocoPara, $troco],
                $fotoB64 !== '' ? [$fotoB64, $fotoMime, $fotoBytes, $fotoHash] : [], [$id]));
        // Várias fotos + assinatura desenhada (canvas -> PNG base64).
        $fotosExtras = is_array($body['fotos'] ?? null) ? array_slice($body['fotos'], 0, 6) : [];
        $fotosGravadas = 0;
        foreach ($fotosExtras as $fotoExtra) {
            $b64Extra = is_array($fotoExtra) ? trim((string)($fotoExtra['foto_base64'] ?? ''))
                : trim((string)$fotoExtra);
            $b64Extra = (string)preg_replace('#^data:[^;]+;base64,#', '', $b64Extra);
            $binExtra = $b64Extra !== '' ? base64_decode($b64Extra, true) : false;
            if ($binExtra === false || $binExtra === ''
                || strlen($binExtra) > $config['foto_max_kb'] * 1024) continue;
            $mimeExtra = str_starts_with($binExtra, "\xFF\xD8\xFF") ? 'image/jpeg'
                : (str_starts_with($binExtra, "\x89PNG") ? 'image/png'
                : (str_starts_with($binExtra, 'RIFF') ? 'image/webp' : ''));
            if ($mimeExtra === '') continue;
            $exec("INSERT INTO `{$p}entregas_fotos`
                   (entrega_id, mime, foto_base64, bytes, legenda) VALUES (?, ?, ?, ?, ?)",
                [$id, $mimeExtra, base64_encode($binExtra), strlen($binExtra),
                 is_array($fotoExtra) ? $texto($fotoExtra['legenda'] ?? '', 190) : '']);
            $fotosGravadas++;
        }
        $desenho = trim((string)($body['assinatura_desenho'] ?? ''));
        if ($desenho !== '') {
            $desenhoB64 = (string)preg_replace('#^data:image/png;base64,#', '', $desenho);
            $binDesenho = base64_decode($desenhoB64, true);
            if ($binDesenho !== false && str_starts_with($binDesenho, "\x89PNG")
                && strlen($binDesenho) <= 300 * 1024) {
                $exec("UPDATE `{$p}entregas_entregas` SET assinatura_desenho = ? WHERE id = ?",
                    ['data:image/png;base64,' . base64_encode($binDesenho), $id]);
            }
        }
        $historico($id, 'entregue',
            ((string)($atual['modalidade'] ?? 'entrega') === 'retirada'
                ? 'Retirado na loja' : 'Entregue')
            . ($recebidoPor !== '' ? ' para ' . $recebidoPor : '')
            . ($codigoOk ? ' com código confirmado' : '')
            . ($fotoB64 !== '' ? ', com foto' : '')
            . '. Recebimento: ' . $forma . ' R$ '
            . number_format($valorRecebido, 2, ',', '.')
            . ($troco > 0 ? ' (troco R$ ' . number_format($troco, 2, ',', '.') . ')' : '') . '.');
        // Crediário: só registra uso se configurado (origem já faturada
        // geraria duplicidade); idempotente pelo uuid da entrega.
        $crediarioInfo = null;
        if ($forma === 'crediario' && $valorRecebido > 0) {
            if (!empty($config['crediario_registrar_uso'])
                && !empty($atual['cliente_id']) && crediarioInstalado($db, $instId)) {
                try {
                    ensureCrediarioSchema($conn, $p);
                    $cfgCred = crediarioConfig($db, $inst);
                    $mov = crediarioRegistrarMov($conn, $p, [
                        'uuid' => 'entrega-uso-' . $id,
                        'cliente_id' => (int)$atual['cliente_id'],
                        'cliente_nome' => (string)$atual['cliente_nome'],
                        'tipo' => 'uso',
                        'valor_centavos' => (int)round($valorRecebido * 100),
                        'efeito_saldo_centavos' => (int)round($valorRecebido * 100),
                        'forma' => 'pagar_depois', 'origem_tipo' => 'entrega',
                        'origem_id' => $id,
                        'descricao' => pmDescricaoLancamento(['origem' => 'Crediário do Cliente',
                            'numero' => 'Entrega ' . $atual['codigo'],
                            'operador' => $usuarioNome,
                            'contraparte' => (string)$atual['cliente_nome']]),
                        'vencimento' => date('Y-m-d',
                            strtotime('+' . $cfgCred['prazo_padrao_dias'] . ' days')),
                        'usuario_id' => $usuarioId ?: null, 'usuario_nome' => $usuarioNome]);
                    $exec("UPDATE `{$p}entregas_entregas` SET crediario_mov_id = ? WHERE id = ?",
                        [(int)$mov['id'], $id]);
                    $crediarioInfo = $mov;
                } catch (Throwable $e) {
                    $avisos[] = 'Uso no crediário ainda não registrado; confira no módulo Crediário do Cliente.';
                }
            } else {
                $avisos[] = 'Recebimento no crediário registrado na entrega (fora do acerto em dinheiro).'
                    . (empty($config['crediario_registrar_uso'])
                        ? ' Uso no módulo Crediário não foi lançado (configuração desligada, para não duplicar venda/OS já faturada).'
                        : '');
            }
        }
        $detalhe = $detalheEntrega($id);
        $wa = $whatsappLink($atual, 'entregue');
        return [200, ['entrega' => $detalhe, 'crediario' => $crediarioInfo,
            'whatsapp' => $wa['ok'] ? $wa : null, 'avisos' => $avisos]];
    }
    case 'entregas/regerar_codigo': {
        $id = (int)($body['id'] ?? $body['entrega_id'] ?? 0);
        $atual = $id ? $buscarEntrega($id) : null;
        if (!$atual) return $err('Entrega não encontrada.', 404);
        if (in_array((string)$atual['status'], ['entregue', 'cancelada'], true)) {
            return $err('Entrega já ' . $atual['status'] . ': código não muda mais.', 409);
        }
        $novoCodigo = str_pad((string)random_int(0, (10 ** $config['codigo_confirmacao_digitos']) - 1),
            $config['codigo_confirmacao_digitos'], '0', STR_PAD_LEFT);
        $exec("UPDATE `{$p}entregas_entregas` SET codigo_confirmacao = ?,
                codigo_confirmado = 0 WHERE id = ?", [$novoCodigo, $id]);
        $historico($id, 'codigo_regerado', 'Novo código de confirmação gerado pelo administrador.');
        return [200, ['entrega' => $detalheEntrega($id),
            'avisos' => ['Avise o cliente do novo código: o anterior não vale mais.']]];
    }
    case 'entregas/rota': {
        $entregadorId = (int)($query['entregador_id'] ?? 0);
        if (!$entregadorId) return $err('Informe o entregador da rota.');
        $ent = $one("SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1", [$entregadorId]);
        if (!$ent) return $err('Entregador não encontrado.', 404);
        $data = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($query['data'] ?? ''))
            ? (string)$query['data'] : date('Y-m-d');
        $rows = $all("SELECT e.*, en.app_navegacao AS entregador_app,
                en.tipo AS entregador_tipo, en.plataforma AS entregador_plataforma,
                en.solicitado_por AS entregador_solicitado_por,
                v.codigo AS viagem_codigo
            FROM `{$p}entregas_entregas` e
            LEFT JOIN `{$p}entregas_entregadores` en ON en.id = e.entregador_id
            LEFT JOIN `{$p}entregas_viagens` v ON v.id = e.viagem_id
            WHERE e.entregador_id = ? AND e.rota_data = ? AND e.status <> 'cancelada'
              AND e.modalidade = 'entrega'
            ORDER BY (e.rota_ordem = 0), e.rota_ordem,
                FIELD(e.prioridade,'urgente','alta','normal','baixa'), (e.prazo IS NULL), e.prazo, e.id",
            [$entregadorId, $data]);
        $paradas = array_map(fn($r) => $entregaOut($r), $rows);
        $pendentes = array_values(array_filter($paradas,
            fn($r) => in_array($r['status'], ['atribuida', 'a_caminho'], true)));
        $destinos = array_map(fn($r) => $r['endereco_completo'], $pendentes);
        return [200, ['data' => $data, 'entregador' => $entregadorOut($ent),
            'paradas' => $paradas, 'pendentes' => count($pendentes),
            'rota_completa' => $linksRota($destinos, (string)$ent['app_navegacao'],
                trim($config['endereco_loja']))]];
    }
    case 'entregas/rota/ordenar': {
        $entregadorId = (int)($body['entregador_id'] ?? 0);
        $ids = array_values(array_filter(array_map('intval', (array)($body['ids'] ?? []))));
        if (!$entregadorId || !$ids) {
            return $err('Informe o entregador e a lista de entregas na ordem desejada.');
        }
        $data = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($body['data'] ?? ''))
            ? (string)$body['data'] : date('Y-m-d');
        $ordem = 1; $ignoradas = [];
        foreach ($ids as $entregaId) {
            $row = $one("SELECT id FROM `{$p}entregas_entregas`
                WHERE id = ? AND entregador_id = ? AND rota_data = ?
                  AND modalidade = 'entrega'
                  AND status IN ('atribuida','a_caminho') LIMIT 1",
                [$entregaId, $entregadorId, $data]);
            if (!$row) { $ignoradas[] = $entregaId; continue; }
            $exec("UPDATE `{$p}entregas_entregas` SET rota_ordem = ? WHERE id = ?",
                [$ordem++, $entregaId]);
        }
        return [200, ['ordenadas' => $ordem - 1, 'ignoradas' => $ignoradas,
            'avisos' => $ignoradas
                ? ['Algumas entregas não estavam na rota deste entregador/dia e ficaram fora da ordem: '
                    . implode(', ', $ignoradas) . '.'] : []]];
    }
    case 'entregas/kanban': {
        $data = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($query['data'] ?? ''))
            ? (string)$query['data'] : date('Y-m-d');
        $where = ['e.rota_data = ?']; $params = [$data];
        if (!empty($query['entregador_id'])) {
            $where[] = 'e.entregador_id = ?'; $params[] = (int)$query['entregador_id'];
        }
        // Fila aguardando de dias anteriores continua visível no quadro.
        $rows = $all("SELECT e.*, en.app_navegacao AS entregador_app,
                en.tipo AS entregador_tipo, en.plataforma AS entregador_plataforma,
                en.solicitado_por AS entregador_solicitado_por,
                v.codigo AS viagem_codigo
            FROM `{$p}entregas_entregas` e
            LEFT JOIN `{$p}entregas_entregadores` en ON en.id = e.entregador_id
            LEFT JOIN `{$p}entregas_viagens` v ON v.id = e.viagem_id
            WHERE (e.rota_data = ? OR e.status = 'aguardando')"
            . (!empty($query['entregador_id']) ? ' AND (e.entregador_id = ? OR e.status = \'aguardando\')' : '')
            . " ORDER BY FIELD(e.prioridade,'urgente','alta','normal','baixa'),
                (e.prazo IS NULL), e.prazo, e.id LIMIT 500",
            !empty($query['entregador_id']) ? [$data, (int)$query['entregador_id']] : [$data]);
        $rotulos = ['aguardando' => 'Aguardando', 'atribuida' => 'Atribuída',
            'a_caminho' => 'A caminho', 'entregue' => 'Entregue',
            'nao_entregue' => 'Não entregue', 'cancelada' => 'Cancelada'];
        $colunas = [];
        foreach ($rotulos as $status => $rotulo) {
            $colunas[$status] = ['status' => $status, 'rotulo' => $rotulo,
                'total' => 0, 'valor_a_receber' => 0.0, 'cards' => []];
        }
        foreach ($rows as $r) {
            $card = $entregaOut($r);
            unset($card['navegacao'], $card['observacoes'], $card['codigo_confirmacao']);
            $colunas[$r['status']]['cards'][] = $card;
            $colunas[$r['status']]['total']++;
            $colunas[$r['status']]['valor_a_receber'] = round(
                $colunas[$r['status']]['valor_a_receber'] + (float)$r['valor_a_receber'], 2);
        }
        return [200, ['data' => $data, 'colunas' => array_values($colunas),
            'config' => $config]];
    }
    case 'entregas/whatsapp': {
        $id = (int)($query['id'] ?? $query['entrega_id'] ?? 0);
        $tipo = (string)($query['tipo'] ?? 'saiu');
        if (!in_array($tipo, ['saiu', 'entregue', 'codigo', 'retirada'], true)) {
            return $err('Tipo de mensagem inválido: use saiu, entregue, codigo ou retirada.');
        }
        $atual = $id ? $buscarEntrega($id) : null;
        if (!$atual) return $err('Entrega não encontrada.', 404);
        $wa = $whatsappLink($atual, $tipo);
        if (!$wa['ok']) return $err($wa['erro']);
        return [200, ['whatsapp' => $wa,
            'avisos' => ['Link pronto: o envio é manual, ao tocar no link. Nada foi enviado automaticamente.']]];
    }
    case 'entregas/acerto': {
        $entregadorId = (int)($query['entregador_id'] ?? 0);
        if (!$entregadorId) return $err('Informe o entregador do acerto.');
        $ent = $one("SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1", [$entregadorId]);
        if (!$ent) return $err('Entregador não encontrado.', 404);
        if ($acertoExternoCliente($ent)) return $erroAcertoExterno();
        $data = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($query['data'] ?? ''))
            ? (string)$query['data'] : date('Y-m-d');
        $previa = $previaAcerto($entregadorId, $data);
        $fechados = $all("SELECT * FROM `{$p}entregas_acertos`
            WHERE entregador_id = ? AND data = ? ORDER BY id DESC", [$entregadorId, $data]);
        return [200, ['data' => $data, 'entregador' => $entregadorOut($ent),
            'previa' => $previa,
            'acertos_fechados' => array_map($acertoOut, $fechados), 'config' => $config]];
    }
    case 'entregas/acertos': {
        $where = []; $params = [];
        if (!empty($query['entregador_id'])) {
            $where[] = 'entregador_id = ?'; $params[] = (int)$query['entregador_id'];
        }
        foreach (['inicio' => 'data >= ?', 'fim' => 'data <= ?'] as $k => $cond) {
            if (!empty($query[$k]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$query[$k])) {
                $where[] = $cond; $params[] = (string)$query[$k];
            }
        }
        $limite = max(1, min(200, (int)($query['limite'] ?? $config['limite_lista'])));
        $rows = $all("SELECT * FROM `{$p}entregas_acertos`"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . " ORDER BY data DESC, id DESC LIMIT {$limite}", $params);
        return [200, ['acertos' => array_map($acertoOut, $rows), 'limite' => $limite]];
    }
    case 'entregas/acerto/fechar': {
        $uuid = $texto($body['uuid'] ?? '', 64);
        if ($uuid !== '') {
            $ja = $one("SELECT * FROM `{$p}entregas_acertos` WHERE uuid = ? LIMIT 1", [$uuid]);
            if ($ja) return [200, ['acerto' => $acertoOut($ja), 'ja_existia' => true,
                'avisos' => ['Este acerto já estava fechado: nada foi duplicado.']]];
        }
        $entregadorId = (int)($body['entregador_id'] ?? 0);
        if (!$entregadorId) return $err('Informe o entregador do acerto.');
        $ent = $one("SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1", [$entregadorId]);
        if (!$ent) return $err('Entregador não encontrado.', 404);
        if ($acertoExternoCliente($ent)) return $erroAcertoExterno();
        $data = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($body['data'] ?? ''))
            ? (string)$body['data'] : date('Y-m-d');
        if (!array_key_exists('valor_entregue', $body) || $body['valor_entregue'] === '') {
            return $err('Informe o valor em dinheiro que o entregador entregou ao caixa.');
        }
        $valorEntregue = max(0, $dinheiro($body['valor_entregue']));
        $lockNome = 'pm_entregas_acerto_' . $entregadorId . '_' . $data;
        if (!baseDbLock($conn, $lockNome)) {
            return [409, ['code' => 'IN_PROGRESS',
                'message' => 'Este acerto já está sendo fechado em outra tela. Aguarde e confira o resultado.']];
        }
        try {
            $previa = $previaAcerto($entregadorId, $data);
            if ($previa['entregas_qtd'] === 0) {
                return $err('Nenhuma entrega entregue sem acerto para este entregador nesta data. '
                    . 'Confira a data ou veja os acertos já fechados.', 409);
            }
            $diferenca = round($valorEntregue - $previa['esperado_dinheiro'], 2);
            $acertoId = $exec("INSERT INTO `{$p}entregas_acertos`
                (uuid, entregador_id, entregador_nome, data, entregas_qtd,
                 esperado_dinheiro, esperado_total, valor_entregue, diferenca,
                 taxas_total, por_forma_json, observacoes, usuarios_id, usuario_nome, fechado_em)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())",
                [$uuid !== '' ? $uuid : null, $entregadorId, (string)$ent['nome'], $data,
                 $previa['entregas_qtd'], $previa['esperado_dinheiro'], $previa['esperado_total'],
                 $valorEntregue, $diferenca, $previa['taxas_total'],
                 json_encode($previa['por_forma'], JSON_UNESCAPED_UNICODE),
                 $texto($body['observacoes'] ?? '', 500),
                 $usuarioId ?: null, $usuarioNome]);
            $codigo = 'ACE-' . str_pad((string)$acertoId, 6, '0', STR_PAD_LEFT);
            $exec("UPDATE `{$p}entregas_acertos` SET codigo = ? WHERE id = ?", [$codigo, $acertoId]);
            foreach ($previa['entregas'] as $item) {
                $exec("INSERT INTO `{$p}entregas_acertos_itens`
                    (acerto_id, entrega_id, codigo, cliente_nome, forma_recebimento,
                     valor_recebido, taxa_entrega, entregue_em) VALUES (?,?,?,?,?,?,?,?)",
                    [$acertoId, $item['id'], $item['codigo'], $item['cliente_nome'],
                     $item['forma_recebimento'], $item['valor_recebido'],
                     $item['taxa_entrega'], $item['entregue_em']]);
                $exec("UPDATE `{$p}entregas_entregas` SET acerto_id = ? WHERE id = ?",
                    [$acertoId, $item['id']]);
                $historico((int)$item['id'], 'acerto_fechado',
                    'Entrou no acerto ' . $codigo . ' de ' . $ent['nome'] . ' (' . $data . ').');
            }
            $acerto = $one("SELECT * FROM `{$p}entregas_acertos` WHERE id = ? LIMIT 1", [$acertoId]);
            $fin = $gerarFinanceiroAcerto($acerto);
            $avisos = $fin['avisos'];
            if ($diferenca < 0) $avisos[] = 'Faltaram R$ '
                . number_format(abs($diferenca), 2, ',', '.')
                . ' no acerto: diferença registrada'
                . (!empty($config['gerar_lancamento_acerto']) ? ' e lançada como conta a receber do entregador.' : '.');
            if ($diferenca > 0) $avisos[] = 'Sobraram R$ '
                . number_format($diferenca, 2, ',', '.')
                . ' no acerto: valor registrado para conferência (sem lançamento automático).';
            $acerto = $one("SELECT * FROM `{$p}entregas_acertos` WHERE id = ? LIMIT 1", [$acertoId]);
            return [201, ['acerto' => $acertoOut($acerto), 'avisos' => $avisos]];
        } finally {
            baseDbUnlock($conn, $lockNome);
        }
    }
    case 'entregas/acerto/financeiro_gerar': {
        $acertoId = (int)($body['acerto_id'] ?? $body['id'] ?? 0);
        $acerto = $acertoId
            ? $one("SELECT * FROM `{$p}entregas_acertos` WHERE id = ? LIMIT 1", [$acertoId]) : null;
        if (!$acerto) return $err('Acerto não encontrado.', 404);
        $fin = $gerarFinanceiroAcerto($acerto);
        $acerto = $one("SELECT * FROM `{$p}entregas_acertos` WHERE id = ? LIMIT 1", [$acertoId]);
        return [200, ['acerto' => $acertoOut($acerto), 'avisos' => $fin['avisos']]];
    }
    case 'entregas/viagens': {
        $where = []; $params = [];
        if (!empty($query['data']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$query['data'])) {
            $where[] = 'data = ?'; $params[] = (string)$query['data'];
        }
        if (!empty($query['status'])
            && in_array((string)$query['status'], ['aberta', 'concluida', 'cancelada'], true)) {
            $where[] = 'status = ?'; $params[] = (string)$query['status'];
        }
        if (!empty($query['entregador_id'])) {
            $where[] = 'entregador_id = ?'; $params[] = (int)$query['entregador_id'];
        }
        $limite = max(1, min(200, (int)($query['limite'] ?? $config['limite_lista'])));
        $rows = $all("SELECT * FROM `{$p}entregas_viagens`"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . " ORDER BY FIELD(status,'aberta','concluida','cancelada'), data DESC, id DESC"
            . " LIMIT {$limite}", $params);
        return [200, ['viagens' => array_map($viagemOut, $rows), 'limite' => $limite,
            'config' => $config,
            'usuario' => ['id' => $usuarioId, 'admin' => $ehAdmin(), 'pode_operar' => $podeOperar()]]];
    }
    case 'entregas/viagens/criar': {
        $entregaIds = (array)($body['entrega_ids'] ?? $body['entregas'] ?? []);
        $rows = [];
        if ($entregaIds) {
            $rows = $validarEntregasViagem($entregaIds);
            if (isset($rows[0]) && is_int($rows[0])) return $rows;
        }
        $data = trim((string)($body['data'] ?? ''));
        if ($data !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) {
            return $err('Data da viagem inválida: use AAAA-MM-DD.');
        }
        if ($data === '') $data = date('Y-m-d');
        $entregadorId = (int)($body['entregador_id'] ?? 0) ?: null;
        $entregadorNome = '';
        if ($entregadorId) {
            $ent = $one("SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1",
                [$entregadorId]);
            if (!$ent) return $err('Entregador não encontrado. Selecione de novo na lista.', 404);
            if (empty($ent['ativo'])) return $err('Entregador desativado: escolha outro ou reative o cadastro.');
            $entregadorNome = (string)$ent['nome'];
        }
        $id = $exec("INSERT INTO `{$p}entregas_viagens`
            (nome, data, entregador_id, entregador_nome, status, observacoes,
             usuarios_id, criado_por_nome)
            VALUES (?,?,?,?,?,?,?,?)",
            [$texto($body['nome'] ?? '', 160), $data, $entregadorId, $entregadorNome,
             'aberta', $texto($body['observacoes'] ?? '', 500),
             $usuarioId ?: null, $usuarioNome]);
        $codigo = 'VIA-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT);
        $nome = $texto($body['nome'] ?? '', 160);
        $exec("UPDATE `{$p}entregas_viagens` SET codigo = ?"
            . ($nome === '' ? ", nome = ?" : '') . " WHERE id = ?",
            $nome === '' ? [$codigo, 'Viagem ' . $codigo, $id] : [$codigo, $id]);
        $viagem = $buscarViagem($id);
        if ($rows) $vincularViagem($viagem, $rows);
        return [201, ['viagem' => $viagemOut($buscarViagem($id))]];
    }
    case 'entregas/viagens/vincular': {
        $viagem = $buscarViagem((int)($body['viagem_id'] ?? $body['id'] ?? 0));
        if (!$viagem) return $err('Viagem não encontrada. Atualize a lista e tente de novo.', 404);
        $acao = (string)($body['acao'] ?? 'adicionar');
        if (!in_array($acao, ['adicionar', 'remover'], true)) {
            return $err('Ação inválida: use adicionar ou remover.');
        }
        $entregaIds = array_values(array_unique(array_filter(array_map('intval',
            (array)($body['entrega_ids'] ?? $body['entregas'] ?? [])))));
        if (!$entregaIds) return $err('Selecione ao menos uma entrega.');
        if ($acao === 'remover') {
            foreach ($entregaIds as $eid) {
                $r = $one("SELECT id, viagem_id FROM `{$p}entregas_entregas`
                    WHERE id = ? LIMIT 1", [$eid]);
                if (!$r || (int)($r['viagem_id'] ?? 0) !== (int)$viagem['id']) continue;
                $exec("UPDATE `{$p}entregas_entregas`
                    SET viagem_id = NULL, viagem_ordem = 0 WHERE id = ?", [$eid]);
                $historico($eid, 'viagem_desvinculada',
                    'Removida da viagem ' . $viagem['codigo'] . ' (entregador mantido).');
            }
            return [200, ['viagem' => $viagemOut($buscarViagem((int)$viagem['id']))]];
        }
        if ((string)$viagem['status'] !== 'aberta') {
            return $err('Viagem ' . $viagem['codigo'] . ' já está ' . $viagem['status']
                . ': só viagem aberta recebe entregas.', 409);
        }
        $rows = $validarEntregasViagem($entregaIds);
        if (isset($rows[0]) && is_int($rows[0])) return $rows;
        $vincularViagem($viagem, $rows);
        return [200, ['viagem' => $viagemOut($buscarViagem((int)$viagem['id']))]];
    }
    case 'entregas/viagens/atribuir': {
        $viagem = $buscarViagem((int)($body['viagem_id'] ?? $body['id'] ?? 0));
        if (!$viagem) return $err('Viagem não encontrada. Atualize a lista e tente de novo.', 404);
        if ((string)$viagem['status'] !== 'aberta') {
            return $err('Viagem ' . $viagem['codigo'] . ' já está ' . $viagem['status']
                . ': não dá para atribuir.', 409);
        }
        $entregadorId = array_key_exists('entregador_id', $body) && $body['entregador_id'] !== null
            ? (int)$body['entregador_id'] : 0;
        $ent = null;
        if ($entregadorId) {
            $ent = $one("SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1",
                [$entregadorId]);
            if (!$ent) return $err('Entregador não encontrado. Selecione de novo na lista.', 404);
            if (empty($ent['ativo'])) return $err('Entregador desativado: escolha outro ou reative o cadastro.');
        }
        $exec("UPDATE `{$p}entregas_viagens` SET entregador_id = ?, entregador_nome = ?
            WHERE id = ?", [$entregadorId ?: null, $ent ? (string)$ent['nome'] : '',
            (int)$viagem['id']]);
        $abertas = $all("SELECT * FROM `{$p}entregas_entregas`
            WHERE viagem_id = ? AND status IN ('aguardando','atribuida','a_caminho','nao_entregue')
            ORDER BY viagem_ordem, id", [(int)$viagem['id']]);
        $ordemRota = null;
        foreach ($abertas as $r) {
            if ($ent) {
                if ($ordemRota === null) {
                    $rotaData = (string)($r['rota_data'] ?: date('Y-m-d'));
                    $ordemRota = (int)($one("SELECT COALESCE(MAX(rota_ordem),0) AS m
                        FROM `{$p}entregas_entregas`
                        WHERE entregador_id = ? AND rota_data = ? AND id <> ?",
                        [$entregadorId, $rotaData, (int)$r['id']])['m'] ?? 0);
                }
                $atribuirEntrega($r, $ent, ++$ordemRota);
                $historico((int)$r['id'], 'atribuida',
                    'Atribuída a ' . $ent['nome'] . ' pela viagem ' . $viagem['codigo'] . '.');
            } else {
                $atribuirEntrega($r, null);
                $historico((int)$r['id'], 'desatribuida',
                    'Entregador removido pela viagem ' . $viagem['codigo'] . ': voltou para a fila.');
            }
        }
        return [200, ['viagem' => $viagemOut($buscarViagem((int)$viagem['id']))]];
    }
    case 'entregas/viagens/status': {
        $viagem = $buscarViagem((int)($body['viagem_id'] ?? $body['id'] ?? 0));
        if (!$viagem) return $err('Viagem não encontrada. Atualize a lista e tente de novo.', 404);
        $novo = (string)($body['status'] ?? '');
        if (!in_array($novo, ['aberta', 'concluida', 'cancelada'], true)) {
            return $err('Status da viagem inválido: use aberta, concluída ou cancelada.');
        }
        if ($novo === 'concluida') {
            $pendentes = (int)($one("SELECT COUNT(*) AS c FROM `{$p}entregas_entregas`
                WHERE viagem_id = ? AND status NOT IN ('entregue','cancelada')",
                [(int)$viagem['id']])['c'] ?? 0);
            if ($pendentes > 0) {
                return $err('Viagem ainda tem ' . $pendentes
                    . ' entrega(s) aberta(s): conclua quando todas forem entregues ou canceladas.', 409);
            }
        }
        $exec("UPDATE `{$p}entregas_viagens` SET status = ? WHERE id = ?",
            [$novo, (int)$viagem['id']]);
        if ($novo === 'cancelada') {
            $abertas = $all("SELECT id FROM `{$p}entregas_entregas`
                WHERE viagem_id = ? AND status NOT IN ('entregue','cancelada')",
                [(int)$viagem['id']]);
            foreach ($abertas as $r) {
                $exec("UPDATE `{$p}entregas_entregas`
                    SET viagem_id = NULL, viagem_ordem = 0 WHERE id = ?", [(int)$r['id']]);
                $historico((int)$r['id'], 'viagem_desvinculada',
                    'Viagem ' . $viagem['codigo'] . ' cancelada: entrega desvinculada.');
            }
        }
        return [200, ['viagem' => $viagemOut($buscarViagem((int)$viagem['id']))]];
    }
    case 'entregas/origem': {
        // Pré-preenchimento do botão moto (OS/venda/pedido/troca/compra):
        // cliente, endereço, itens e valor a receber, poucos cliques.
        $tipo = (string)($query['tipo'] ?? '');
        $oid = (int)($query['id'] ?? 0);
        if (!in_array($tipo, ['venda', 'os', 'pedido', 'troca', 'compra'], true) || !$oid) {
            return $err('Informe a origem (venda, OS, pedido, troca ou compra) e o número.');
        }
        $dados = ['origem_tipo' => $tipo, 'origem_id' => $oid, 'cliente_id' => null,
            'cliente_nome' => '', 'cliente_telefone' => '', 'endereco' => '', 'numero' => '',
            'complemento' => '', 'bairro' => '', 'cidade' => '', 'cep' => '',
            'itens_resumo' => '', 'valor_a_receber' => 0.0, 'rotulo' => ''];
        if (in_array($tipo, ['venda', 'os'], true)) {
            $r = maposApiRequest($db, $cfg, $ctxFull, 'GET',
                ($tipo === 'os' ? 'os/' : 'vendas/') . $oid);
            if (!$r['ok']) {
                return (int)$r['status'] === 404
                    ? $err(strtoupper($tipo) . ' #' . $oid . ' não encontrada na base.', 404)
                    : [502, ['code' => 'MAPOS_API_ERROR', 'message' => 'Não foi possível ler a origem na base (HTTP ' . $r['status'] . ').']];
            }
            $d = is_array($r['data']['data'] ?? null) ? $r['data']['data'] : [];
            $dados['cliente_id'] = !empty($d['cliente']['id']) ? (int)$d['cliente']['id'] : null;
            $dados['cliente_nome'] = (string)($d['cliente']['nome'] ?? '');
            $dados['itens_resumo'] = $itensResumoApi($d);
            $totais = is_array($d['totais'] ?? null) ? $d['totais'] : [];
            $dados['valor_a_receber'] = $dinheiro($totais['total'] ?? $d['valor_total'] ?? $d['total'] ?? 0);
            $dados['rotulo'] = ($tipo === 'os' ? 'OS #' : 'Venda #') . $oid;
        } else {
            $tabela = $p . ($tipo === 'compra' ? 'compras' : 'pedidos');
            $existe = $one("SELECT COUNT(*) AS c FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?", [$tabela]);
            if (empty($existe['c'])) {
                return $err('Módulo ' . ($tipo === 'compra' ? 'Compras' : 'Pedidos')
                    . ' não instalado nesta base.');
            }
            $origem = $one("SELECT * FROM `{$tabela}` WHERE id = ? LIMIT 1", [$oid]);
            if (!$origem) return $err(ucfirst($tipo) . ' #' . $oid . ' não encontrado na base.', 404);
            if ($tipo === 'troca' && !str_starts_with((string)($origem['tipo'] ?? ''), 'troca')) {
                return $err('Pedido #' . $oid . ' não é uma troca: use origem pedido.', 409);
            }
            if ($tipo === 'compra') {
                $dados['cliente_nome'] = (string)($origem['fornecedor_nome'] ?? '');
                $dados['valor_a_receber'] = $dinheiro($origem['valor_total'] ?? 0);
                $dados['rotulo'] = 'Compra ' . (string)($origem['codigo'] ?? ('#' . $oid));
            } else {
                $dados['cliente_id'] = !empty($origem['clientes_id']) ? (int)$origem['clientes_id'] : null;
                $dados['valor_a_receber'] = $dinheiro($origem['valor_liquido'] ?? 0);
                $dados['itens_resumo'] = $itensResumoPedido($oid);
                $dados['rotulo'] = ($tipo === 'troca' ? 'Troca ' : 'Pedido ')
                    . (string)($origem['codigo'] ?? ('#' . $oid));
            }
        }
        if ($dados['cliente_id']) {
            $rCli = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'clientes/' . $dados['cliente_id']);
            if ($rCli['ok']) {
                $c = is_array($rCli['data']['data'] ?? null) ? $rCli['data']['data'] : [];
                if ($dados['cliente_nome'] === '') $dados['cliente_nome'] = (string)($c['nome'] ?? '');
                $dados['cliente_telefone'] = (string)(($c['celular'] ?? '') !== ''
                    ? $c['celular'] : ($c['telefone'] ?? ''));
                $e = is_array($c['endereco'] ?? null) ? $c['endereco'] : [];
                foreach (['rua' => 'endereco', 'numero' => 'numero', 'complemento' => 'complemento',
                          'bairro' => 'bairro', 'cidade' => 'cidade', 'cep' => 'cep'] as $de => $para) {
                    $dados[$para] = (string)($e[$de] ?? '');
                }
            }
        }
        $sim = $simularTaxa($dados['bairro'], null, (float)$dados['valor_a_receber']);
        $dados['taxa_sugerida'] = $sim['taxa'];
        $dados['taxa_detalhe'] = $sim['detalhe'];
        // Entregas já geradas desta origem (evita duplicar sem perceber).
        $dados['existentes'] = $all("SELECT id, codigo, modalidade, status, entregador_nome
            FROM `{$p}entregas_entregas` WHERE origem_tipo = ? AND origem_id = ?
              AND status <> 'cancelada' ORDER BY id DESC LIMIT 10", [$tipo, $oid]);
        return [200, ['origem' => $dados]];
    }
    case 'entregas/vincular_origem': {
        // Vincular depois: entrega avulsa passa a apontar p/ a origem.
        $id = (int)($body['id'] ?? 0);
        $tipo = (string)($body['origem_tipo'] ?? '');
        $oid = (int)($body['origem_id'] ?? 0);
        $entrega = $id ? $buscarEntrega($id) : null;
        if (!$entrega) return $err('Entrega não encontrada. Atualize a fila.', 404);
        if (!in_array($tipo, ['venda', 'os', 'pdv', 'pedido', 'troca', 'compra', 'avulsa'], true)) {
            return $err('Origem inválida: use venda, OS, pedido, troca, compra ou avulsa.');
        }
        if ($tipo !== 'avulsa' && !$oid) return $err('Informe o número da origem.');
        if (in_array($tipo, ['pedido', 'troca', 'compra'], true)) {
            $tabela = $p . ($tipo === 'compra' ? 'compras' : 'pedidos');
            $origem = $one("SELECT id, tipo FROM `{$tabela}` WHERE id = ? LIMIT 1", [$oid]);
            if (!$origem) return $err(ucfirst($tipo) . ' #' . $oid . ' não encontrado na base.', 404);
            if ($tipo === 'troca' && !str_starts_with((string)($origem['tipo'] ?? ''), 'troca')) {
                return $err('Pedido #' . $oid . ' não é uma troca: use origem pedido.', 409);
            }
        }
        $exec("UPDATE `{$p}entregas_entregas` SET origem_tipo = ?, origem_id = ? WHERE id = ?",
            [$tipo, $tipo === 'avulsa' ? null : $oid, $id]);
        $historico($id, 'origem_vinculada', 'Origem vinculada: ' . $tipo
            . ($oid ? ' #' . $oid : '') . '.');
        return [200, ['entrega' => $detalheEntrega($id)]];
    }
    case 'entregas/pagamento/tabela': {
        $tarifas = $all("SELECT * FROM `{$p}entregas_tarifas` ORDER BY ativo DESC, id");
        foreach ($tarifas as &$t) {
            $t['id'] = (int)$t['id'];
            $t['valor'] = round((float)$t['valor'], 2);
            $t['distancia_ate_km'] = $t['distancia_ate_km'] === null ? null : round((float)$t['distancia_ate_km'], 2);
            $t['ativo'] = !empty($t['ativo']);
        }
        unset($t);
        return [200, ['tarifas' => $tarifas]];
    }
    case 'entregas/pagamento/tabela_salvar': {
        $tid = (int)($body['id'] ?? 0);
        $modalidade = (string)($body['modalidade'] ?? '');
        $urgencia = (string)($body['urgencia'] ?? '');
        if (!in_array($modalidade, ['', 'entrega', 'retirada'], true)) {
            return $err('Modalidade inválida: use entrega, retirada ou todas.');
        }
        if (!in_array($urgencia, ['', 'baixa', 'normal', 'alta', 'urgente'], true)) {
            return $err('Urgência inválida: use baixa, normal, alta, urgente ou todas.');
        }
        $valor = max(0, $dinheiro($body['valor'] ?? 0));
        $dist = isset($body['distancia_ate_km']) && $body['distancia_ate_km'] !== ''
            ? round(max(0, (float)str_replace(',', '.', (string)$body['distancia_ate_km'])), 2) : null;
        $campos = [$texto($body['nome'] ?? '', 120), $modalidade,
            $texto($body['bairro'] ?? '', 90), $dist, $urgencia, $valor,
            array_key_exists('ativo', $body) ? (!empty($body['ativo']) ? 1 : 0) : 1];
        if ($tid) {
            if (!$one("SELECT id FROM `{$p}entregas_tarifas` WHERE id = ? LIMIT 1", [$tid])) {
                return $err('Regra da tabela não encontrada. Atualize a lista.', 404);
            }
            $exec("UPDATE `{$p}entregas_tarifas` SET nome = ?, modalidade = ?, bairro = ?,
                    distancia_ate_km = ?, urgencia = ?, valor = ?, ativo = ? WHERE id = ?",
                array_merge($campos, [$tid]));
        } else {
            $tid = $exec("INSERT INTO `{$p}entregas_tarifas`
                (nome, modalidade, bairro, distancia_ate_km, urgencia, valor, ativo)
                VALUES (?,?,?,?,?,?,?)", $campos);
        }
        return [200, ['tarifa' => $one("SELECT * FROM `{$p}entregas_tarifas` WHERE id = ? LIMIT 1", [$tid])]];
    }
    case 'entregas/pagamento/tabela_excluir': {
        $tid = (int)($body['id'] ?? 0);
        if (!$tid || !$one("SELECT id FROM `{$p}entregas_tarifas` WHERE id = ? LIMIT 1", [$tid])) {
            return $err('Regra da tabela não encontrada.', 404);
        }
        $exec("DELETE FROM `{$p}entregas_tarifas` WHERE id = ?", [$tid]);
        return [200, ['excluida' => true]];
    }
    case 'entregas/pagamento/listar': {
        // Entregues por entregador/período: a pagar x pagos, com o
        // valor calculado pela tabela (ou taxa reaproveitada).
        $inicio = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($query['inicio'] ?? ''))
            ? (string)$query['inicio'] : date('Y-m-01');
        $fim = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($query['fim'] ?? ''))
            ? (string)$query['fim'] : date('Y-m-d');
        $entregadorId = (int)($query['entregador_id'] ?? 0);
        $where = ["e.status = 'entregue'", 'DATE(e.entregue_em) BETWEEN ? AND ?',
            'e.entregador_id IS NOT NULL'];
        $params = [$inicio, $fim];
        if ($entregadorId) { $where[] = 'e.entregador_id = ?'; $params[] = $entregadorId; }
        $rows = $all("SELECT e.*, en.tipo AS entregador_tipo, en.solicitado_por
            FROM `{$p}entregas_entregas` e
            LEFT JOIN `{$p}entregas_entregadores` en ON en.id = e.entregador_id
            WHERE " . implode(' AND ', $where) . ' ORDER BY e.entregador_nome, e.entregue_em, e.id',
            $params);
        $porEntregador = [];
        foreach ($rows as $r) {
            $eid = (int)$r['entregador_id'];
            $externoCliente = (string)($r['entregador_tipo'] ?? 'proprio') === 'externo'
                && (string)($r['solicitado_por'] ?? 'loja') === 'cliente';
            $calc = $r['pagamento_id']
                ? ['valor' => round((float)$r['valor_pagamento'], 2), 'origem' => (string)$r['pagamento_origem']]
                : $valorPagamentoEntrega($r);
            if (!isset($porEntregador[$eid])) {
                $porEntregador[$eid] = ['entregador_id' => $eid,
                    'entregador_nome' => (string)$r['entregador_nome'],
                    'a_pagar_qtd' => 0, 'a_pagar_total' => 0.0,
                    'pagos_qtd' => 0, 'pagos_total' => 0.0, 'itens' => []];
            }
            $item = ['id' => (int)$r['id'], 'codigo' => (string)$r['codigo'],
                'modalidade' => (string)($r['modalidade'] ?? 'entrega'),
                'cliente_nome' => (string)$r['cliente_nome'], 'bairro' => (string)$r['bairro'],
                'distancia_km' => $r['distancia_km'] === null ? null : round((float)$r['distancia_km'], 2),
                'prioridade' => (string)$r['prioridade'], 'entregue_em' => $r['entregue_em'],
                'valor' => $calc['valor'], 'origem_valor' => $calc['origem'],
                'pagamento_id' => $r['pagamento_id'] ? (int)$r['pagamento_id'] : null,
                'externo_cliente' => $externoCliente];
            $porEntregador[$eid]['itens'][] = $item;
            if ($externoCliente) continue;
            if ($r['pagamento_id']) {
                $porEntregador[$eid]['pagos_qtd']++;
                $porEntregador[$eid]['pagos_total'] = round($porEntregador[$eid]['pagos_total'] + $calc['valor'], 2);
            } else {
                $porEntregador[$eid]['a_pagar_qtd']++;
                $porEntregador[$eid]['a_pagar_total'] = round($porEntregador[$eid]['a_pagar_total'] + $calc['valor'], 2);
            }
        }
        return [200, ['inicio' => $inicio, 'fim' => $fim,
            'entregadores' => array_values($porEntregador)]];
    }
    case 'entregas/pagamento/gerar': {
        $uuid = $texto($body['uuid'] ?? '', 64);
        if ($uuid !== '') {
            $ja = $one("SELECT * FROM `{$p}entregas_pagamentos` WHERE uuid = ? LIMIT 1", [$uuid]);
            if ($ja) {
                $g = $gerarLancamentoPagamento($ja, !empty($body['pago']));
                $ja = $one("SELECT * FROM `{$p}entregas_pagamentos` WHERE id = ? LIMIT 1", [(int)$ja['id']]);
                return [200, ['pagamento' => $pagamentoOut($ja), 'ja_existia' => true,
                    'avisos' => array_merge(['Este pagamento já estava gerado: nada foi duplicado.'], $g['avisos'])]];
            }
        }
        $entregadorId = (int)($body['entregador_id'] ?? 0);
        $ent = $entregadorId
            ? $one("SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1", [$entregadorId]) : null;
        if (!$ent) return $err('Selecione o entregador.', 404);
        if ($acertoExternoCliente($ent)) {
            return $err('Entregador externo solicitado pelo cliente não é pago pela loja.');
        }
        $inicio = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($body['inicio'] ?? ''))
            ? (string)$body['inicio'] : date('Y-m-01');
        $fim = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($body['fim'] ?? ''))
            ? (string)$body['fim'] : date('Y-m-d');
        if ($fim < $inicio) return $err('Período inválido: o fim é antes do início.');
        $rows = $all("SELECT * FROM `{$p}entregas_entregas`
            WHERE entregador_id = ? AND status = 'entregue' AND pagamento_id IS NULL
              AND DATE(entregue_em) BETWEEN ? AND ? ORDER BY entregue_em, id",
            [$entregadorId, $inicio, $fim]);
        if (!$rows) {
            return $err('Nada a pagar para ' . $ent['nome'] . ' no período (já pago ou sem entregas).', 409);
        }
        $itens = []; $total = 0.0; $porValor = [];
        foreach ($rows as $r) {
            $calc = $valorPagamentoEntrega($r);
            $itens[] = ['row' => $r, 'valor' => $calc['valor'], 'origem' => $calc['origem']];
            $total = round($total + $calc['valor'], 2);
            $chave = number_format($calc['valor'], 2, '.', '');
            $porValor[$chave] = ($porValor[$chave] ?? 0) + 1;
        }
        $formas = ['Dinheiro', 'Pix', 'Boleto', 'Cartão de Crédito', 'Cartão de Débito',
            'Cheque', 'Depósito', 'Transferência DOC', 'Transferência TED', 'Promissória'];
        $forma = (string)($body['forma_pagamento'] ?? $config['pagamento_forma_padrao']);
        if (!in_array($forma, $formas, true)) $forma = 'Pix';
        $vencimento = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($body['vencimento'] ?? ''))
            ? (string)$body['vencimento']
            : date('Y-m-d', strtotime('+' . $config['pagamento_vencimento_dias'] . ' days'));
        $unitarios = [];
        foreach ($porValor as $v => $q) {
            $unitarios[] = $q . 'x R$ ' . number_format((float)$v, 2, ',', '.');
        }
        $obs = '[Painel Master · Entregas e Delivery] Pagamento de entregador'
            . ' · Entregador: ' . $ent['nome']
            . ' · Período: ' . date('d/m/Y', strtotime($inicio)) . ' a ' . date('d/m/Y', strtotime($fim))
            . ' · Entregas/retiradas: ' . count($itens)
            . ' · Unitário: ' . implode(', ', $unitarios)
            . ' · Total: R$ ' . number_format($total, 2, ',', '.')
            . ' · Entregas: ' . implode(', ', array_map(fn($i) => $i['row']['codigo'], $itens));
        $obsExtra = $texto($body['observacoes'] ?? '', 500);
        if ($obsExtra !== '') $obs .= ' · ' . $obsExtra;
        $pagId = $exec("INSERT INTO `{$p}entregas_pagamentos`
            (uuid, entregador_id, entregador_nome, inicio, fim, entregas_qtd, total,
             forma_pagamento, vencimento, observacoes, usuarios_id, usuario_nome)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?)",
            [$uuid !== '' ? $uuid : null, $entregadorId, (string)$ent['nome'], $inicio, $fim,
             count($itens), $total, $forma, $vencimento, $obs,
             $usuarioId ?: null, $usuarioNome]);
        $codigo = 'PGE-' . str_pad((string)$pagId, 6, '0', STR_PAD_LEFT);
        $exec("UPDATE `{$p}entregas_pagamentos` SET codigo = ? WHERE id = ?", [$codigo, $pagId]);
        foreach ($itens as $i) {
            $r = $i['row'];
            $exec("INSERT INTO `{$p}entregas_pagamentos_itens`
                (pagamento_id, entrega_id, codigo, modalidade, bairro, distancia_km,
                 prioridade, valor, origem_valor, entregue_em) VALUES (?,?,?,?,?,?,?,?,?,?)",
                [$pagId, (int)$r['id'], (string)$r['codigo'],
                 (string)($r['modalidade'] ?? 'entrega'), (string)$r['bairro'],
                 $r['distancia_km'], (string)$r['prioridade'], $i['valor'], $i['origem'],
                 $r['entregue_em']]);
            $exec("UPDATE `{$p}entregas_entregas` SET pagamento_id = ?,
                    valor_pagamento = ?, pagamento_origem = ? WHERE id = ?",
                [$pagId, $i['valor'], $i['origem'], (int)$r['id']]);
            $historico((int)$r['id'], 'pagamento_gerado', 'Pagamento ' . $codigo
                . ' gerado p/ ' . $ent['nome'] . ' (R$ '
                . number_format($i['valor'], 2, ',', '.') . ').');
        }
        $pag = $one("SELECT * FROM `{$p}entregas_pagamentos` WHERE id = ? LIMIT 1", [$pagId]);
        $g = $gerarLancamentoPagamento($pag, !empty($body['pago']));
        $pag = $one("SELECT * FROM `{$p}entregas_pagamentos` WHERE id = ? LIMIT 1", [$pagId]);
        return [201, ['pagamento' => $pagamentoOut($pag), 'avisos' => $g['avisos']]];
    }
    case 'entregas/pagamento/financeiro_gerar': {
        $pagId = (int)($body['pagamento_id'] ?? $body['id'] ?? 0);
        $pag = $pagId ? $one("SELECT * FROM `{$p}entregas_pagamentos` WHERE id = ? LIMIT 1", [$pagId]) : null;
        if (!$pag) return $err('Pagamento não encontrado.', 404);
        $g = $gerarLancamentoPagamento($pag, !empty($body['pago']));
        $pag = $one("SELECT * FROM `{$p}entregas_pagamentos` WHERE id = ? LIMIT 1", [$pagId]);
        return [200, ['pagamento' => $pagamentoOut($pag), 'avisos' => $g['avisos']]];
    }
    case 'entregas/pagamentos': {
        $entregadorId = (int)($query['entregador_id'] ?? 0);
        $limite = max(1, min(100, (int)($query['limite'] ?? 30)));
        $rows = $entregadorId
            ? $all("SELECT * FROM `{$p}entregas_pagamentos` WHERE entregador_id = ?
                    ORDER BY id DESC LIMIT {$limite}", [$entregadorId])
            : $all("SELECT * FROM `{$p}entregas_pagamentos` ORDER BY id DESC LIMIT {$limite}");
        // Baixa feita na base reflete aqui (status sincronizado).
        foreach ($rows as &$r) {
            if (!empty($r['lancamento_id'])
                && in_array((string)$r['financeiro_status'], ['pendente', 'vencido'], true)) {
                $lr = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'lancamentos/' . (int)$r['lancamento_id']);
                $sit = (string)($lr['data']['data']['situacao'] ?? '');
                if ($lr['ok'] && in_array($sit, ['pendente', 'pago', 'vencido'], true)
                    && $sit !== $r['financeiro_status']) {
                    $exec("UPDATE `{$p}entregas_pagamentos` SET financeiro_status = ? WHERE id = ?",
                        [$sit, (int)$r['id']]);
                    $r['financeiro_status'] = $sit;
                }
            }
        }
        unset($r);
        return [200, ['pagamentos' => array_map($pagamentoOut, $rows)]];
    }
    case 'entregas/acesso/status': {
        $entregadorId = (int)($query['entregador_id'] ?? 0);
        $ent = $entregadorId
            ? $one("SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1", [$entregadorId]) : null;
        if (!$ent) return $err('Entregador não encontrado.', 404);
        return [200, ['acesso' => ['entregador_id' => (int)$ent['id'],
            'nome' => (string)$ent['nome'], 'login' => (string)($ent['login'] ?? ''),
            'tem_acesso' => !empty($ent['login']) && !empty($ent['senha_hash']),
            'token_ativo' => !empty($ent['token_hash']) && !empty($ent['token_expira_em'])
                && strtotime((string)$ent['token_expira_em']) > time(),
            'token_expira_em' => $ent['token_expira_em'] ?? null,
            'chave_pagamento' => (string)($ent['chave_pagamento'] ?? '')]]];
    }
    case 'entregas/acesso/definir': {
        $entregadorId = (int)($body['entregador_id'] ?? 0);
        $ent = $entregadorId
            ? $one("SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1", [$entregadorId]) : null;
        if (!$ent) return $err('Entregador não encontrado.', 404);
        if ((string)($ent['tipo'] ?? 'proprio') === 'externo') {
            return $err('Entregador externo usa o app da plataforma: acesso próprio é só p/ entregador da loja.');
        }
        $login = mb_strtolower($texto($body['login'] ?? '', 80));
        $senha = (string)($body['senha'] ?? '');
        if (!preg_match('/^[a-z0-9._-]{3,80}$/', $login)) {
            return $err('Login inválido: use letras, números, ponto, hífen ou underline (mín. 3).');
        }
        if (mb_strlen($senha) < 6) return $err('Senha do entregador: mínimo de 6 caracteres.');
        $outro = $one("SELECT id FROM `{$p}entregas_entregadores`
            WHERE login = ? AND id <> ? LIMIT 1", [$login, $entregadorId]);
        if ($outro) return $err('Este login já é de outro entregador. Escolha outro.', 409);
        // Definir/trocar acesso revoga o token atual (sessões caem).
        $exec("UPDATE `{$p}entregas_entregadores` SET login = ?, senha_hash = ?,
                token_hash = '', token_expira_em = NULL WHERE id = ?",
            [$login, password_hash($senha, PASSWORD_DEFAULT), $entregadorId]);
        $acessoLog($entregadorId, $login, 'acesso_definido', 'por ' . ($usuarioNome ?: 'admin'));
        return [200, ['acesso' => ['entregador_id' => $entregadorId, 'login' => $login,
            'tem_acesso' => true, 'token_ativo' => false]]];
    }
    case 'entregas/acesso/revogar': {
        $entregadorId = (int)($body['entregador_id'] ?? 0);
        $ent = $entregadorId
            ? $one("SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1", [$entregadorId]) : null;
        if (!$ent) return $err('Entregador não encontrado.', 404);
        $exec("UPDATE `{$p}entregas_entregadores` SET token_hash = '',
                token_expira_em = NULL WHERE id = ?", [$entregadorId]);
        $acessoLog($entregadorId, (string)($ent['login'] ?? ''), 'token_revogado',
            'por ' . ($usuarioNome ?: 'admin'));
        return [200, ['revogado' => true]];
    }
    case 'entregas/app/login': {
        $login = mb_strtolower($texto($body['login'] ?? '', 80));
        $senha = (string)($body['senha'] ?? '');
        $falhas = (int)($one("SELECT COUNT(*) AS c FROM `{$p}entregas_acesso_log`
            WHERE login = ? AND evento = 'login_falha'
              AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)", [$login])['c'] ?? 0);
        if ($falhas >= 10) {
            return $err('Muitas tentativas. Aguarde 15 minutos ou peça ao administrador.', 429);
        }
        $ent = $login !== '' ? $one("SELECT * FROM `{$p}entregas_entregadores`
            WHERE login = ? AND ativo = 1 LIMIT 1", [$login]) : null;
        if (!$ent || empty($ent['senha_hash'])
            || !password_verify($senha, (string)$ent['senha_hash'])) {
            $acessoLog($ent ? (int)$ent['id'] : null, $login, 'login_falha');
            return $err('Login ou senha inválidos. Confira e tente de novo.', 403);
        }
        $token = bin2hex(random_bytes(32));
        $expira = date('Y-m-d H:i:s', time() + $config['app_token_dias'] * 86400);
        $exec("UPDATE `{$p}entregas_entregadores` SET token_hash = ?, token_expira_em = ?
               WHERE id = ?", [hash('sha256', $token), $expira, (int)$ent['id']]);
        $acessoLog((int)$ent['id'], $login, 'login_ok');
        $ent = $one("SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1", [(int)$ent['id']]);
        return [200, ['token' => $token, 'expira_em' => $expira,
            'perfil' => $perfilEntregador($ent)]];
    }
    case 'entregas/app/logout': {
        $ent = $entregadorDoToken();
        if ($ent) {
            $exec("UPDATE `{$p}entregas_entregadores` SET token_hash = '',
                    token_expira_em = NULL WHERE id = ?", [(int)$ent['id']]);
            $acessoLog((int)$ent['id'], (string)($ent['login'] ?? ''), 'logout');
        }
        return [200, ['ok' => true]];
    }
    case 'entregas/app/fila': {
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        $rows = $all("SELECT e.*, v.codigo AS viagem_codigo
            FROM `{$p}entregas_entregas` e
            LEFT JOIN `{$p}entregas_viagens` v ON v.id = e.viagem_id
            WHERE e.entregador_id = ? AND e.modalidade = 'entrega'
              AND e.status IN ('atribuida','a_caminho','nao_entregue')
            ORDER BY e.rota_data, e.rota_ordem, e.prazo, e.id", [(int)$ent['id']]);
        $fila = array_map(fn($r) => $entregaOut(array_merge($r, [
            'entregador_app' => $ent['app_navegacao'],
            'entregador_tipo' => $ent['tipo'] ?? 'proprio',
            'entregador_plataforma' => $ent['plataforma'] ?? '',
            'entregador_solicitado_por' => $ent['solicitado_por'] ?? 'loja'])), $rows);
        $destinos = array_values(array_filter(array_map(
            fn($f) => $f['endereco_completo'], $fila)));
        $novas = count(array_filter($fila, fn($f) => !empty($f['nova_atribuicao'])));
        return [200, ['perfil' => $perfilEntregador($ent), 'fila' => $fila,
            'novas_atribuicoes' => $novas,
            'rastreio' => ['tempo_real' => !empty($config['rastreio_tempo_real']),
                'intervalo_seg' => (int)$config['rastreio_intervalo_seg']],
            'rota_completa' => $linksRota($destinos, (string)$ent['app_navegacao'],
                (string)$config['endereco_loja'])]];
    }
    case 'entregas/app/aceitar':
    case 'entregas/app/iniciar':
    case 'entregas/app/concluir': {
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        $id = (int)($body['id'] ?? 0);
        $e = $id ? $buscarEntrega($id) : null;
        // Isolamento: entrega de outro entregador = não encontrada.
        if (!$e || (int)($e['entregador_id'] ?? 0) !== (int)$ent['id']) {
            return $err('Entrega não encontrada na sua fila.', 404);
        }
        if ($route === 'entregas/app/aceitar') {
            if (!in_array((string)$e['status'], ['atribuida', 'nao_entregue'], true)) {
                return $err('Esta entrega não está aguardando aceite.', 409);
            }
            $exec("UPDATE `{$p}entregas_entregas` SET aceita_em = NOW() WHERE id = ?", [$id]);
            $historico($id, 'aceita_app', 'Aceita por ' . $ent['nome'] . ' no app.');
            return [200, ['entrega' => $detalheEntrega($id)]];
        }
        if ($route === 'entregas/app/iniciar') {
            if (!in_array((string)$e['status'], ['atribuida', 'nao_entregue'], true)) {
                return $err('Só inicia entrega atribuída a você.', 409);
            }
            $exec("UPDATE `{$p}entregas_entregas` SET status = 'a_caminho',
                    saiu_em = NOW(), aceita_em = COALESCE(aceita_em, NOW()), motivo = ''
                   WHERE id = ?", [$id]);
            $exec("UPDATE `{$p}entregas_entregadores` SET disponibilidade = 'em_rota'
                   WHERE id = ?", [(int)$ent['id']]);
            $historico($id, 'a_caminho', 'Saiu p/ entrega (' . $ent['nome'] . ', app).');
            $detalhe = $detalheEntrega($id);
            $wa = $whatsappLink($e, 'saiu');
            return [200, ['entrega' => $detalhe,
                'whatsapp' => $wa['ok'] ? $wa : null]];
        }
        // concluir: mesmo comprovante da tela (código/foto/recebimento).
        if ((string)$e['status'] === 'entregue') {
            return [200, ['entrega' => $detalheEntrega($id), 'ja_entregue' => true,
                'avisos' => ['Esta entrega já estava concluída: nada foi duplicado.']]];
        }
        if (!in_array((string)$e['status'], ['atribuida', 'a_caminho'], true)) {
            return $err('Esta entrega não pode ser concluída agora.', 409);
        }
        $codigo = $texto($body['codigo'] ?? '', 8);
        if ($config['exigir_codigo_confirmacao'] && $codigo === '') {
            return $err('Informe o código de confirmação do cliente.');
        }
        if ($codigo !== '' && !hash_equals((string)$e['codigo_confirmacao'], $codigo)) {
            $exec("UPDATE `{$p}entregas_entregas`
                   SET codigo_tentativas = codigo_tentativas + 1 WHERE id = ?", [$id]);
            $historico($id, 'codigo_errado', 'Código incorreto no app (' . $ent['nome'] . ').');
            return $err('Código de confirmação incorreto. Confira com o cliente.');
        }
        $recebidoPor = $texto($body['recebido_por'] ?? $body['assinatura_nome'] ?? '', 160);
        if ($config['exigir_assinatura'] && $recebidoPor === '') {
            return $err('Informe quem recebeu.');
        }
        $fotoB64 = trim((string)($body['foto_base64'] ?? ''));
        if (str_starts_with($fotoB64, 'data:')) {
            $fotoB64 = (string)preg_replace('/^data:[^;]+;base64,/', '', $fotoB64);
        }
        if ($config['exigir_foto'] && $fotoB64 === '') return $err('Foto do comprovante obrigatória.');
        $fotoMime = ''; $fotoBytes = 0; $fotoHash = '';
        if ($fotoB64 !== '') {
            $bin = base64_decode($fotoB64, true);
            if ($bin === false || $bin === '') return $err('Foto inválida. Tire de novo.');
            $fotoBytes = strlen($bin);
            if ($fotoBytes > $config['foto_max_kb'] * 1024) {
                return $err('Foto grande demais (máx. ' . $config['foto_max_kb'] . ' KB).');
            }
            $fotoMime = str_starts_with($bin, "\xFF\xD8\xFF") ? 'image/jpeg'
                : (str_starts_with($bin, "\x89PNG") ? 'image/png'
                : (str_starts_with($bin, 'RIFF') ? 'image/webp' : ''));
            if ($fotoMime === '') return $err('Foto inválida: use JPEG, PNG ou WebP.');
            $fotoHash = hash('sha256', $bin);
        }
        $forma = (string)($body['forma_recebimento'] ?? '');
        if (!in_array($forma, ['dinheiro', 'pix', 'cartao', 'crediario', 'sem_cobranca'], true)) {
            $forma = (float)$e['valor_a_receber'] > 0 ? 'dinheiro' : 'sem_cobranca';
        }
        $valorRecebido = array_key_exists('valor_recebido', $body)
            ? max(0, $dinheiro($body['valor_recebido']))
            : ($forma === 'sem_cobranca' ? 0.0 : round((float)$e['valor_a_receber'], 2));
        $trocoPara = isset($body['troco_para']) && $body['troco_para'] !== ''
            ? max(0, $dinheiro($body['troco_para'])) : null;
        $troco = $trocoPara !== null
            ? round(max(0, $trocoPara - (float)$e['valor_a_receber']), 2) : 0.0;
        $avisos = [];
        if ($valorRecebido < (float)$e['valor_a_receber'] - 0.005 && $forma !== 'sem_cobranca') {
            $avisos[] = 'Recebido menor que o valor a receber: diferença registrada p/ o acerto.';
        }
        $exec("UPDATE `{$p}entregas_entregas` SET status = 'entregue', entregue_em = NOW(),
                codigo_confirmado = ?, recebido_por = ?, assinatura_nome = ?,
                foto_base64 = ?, foto_mime = ?, foto_bytes = ?, foto_hash = ?,
                forma_recebimento = ?, valor_recebido = ?, troco_para = ?, troco = ?
               WHERE id = ?",
            [$codigo !== '' ? 1 : 0, $recebidoPor, $recebidoPor,
             $fotoB64 !== '' ? $fotoB64 : null, $fotoMime, $fotoBytes, $fotoHash,
             $forma, $valorRecebido, $trocoPara, $troco, $id]);
        foreach (array_slice(is_array($body['fotos'] ?? null) ? $body['fotos'] : [], 0, 6) as $fotoExtraApp) {
            $b64App = is_array($fotoExtraApp) ? trim((string)($fotoExtraApp['foto_base64'] ?? ''))
                : trim((string)$fotoExtraApp);
            $b64App = (string)preg_replace('#^data:[^;]+;base64,#', '', $b64App);
            $binApp = $b64App !== '' ? base64_decode($b64App, true) : false;
            if ($binApp === false || $binApp === ''
                || strlen($binApp) > $config['foto_max_kb'] * 1024) continue;
            $mimeApp = str_starts_with($binApp, "\xFF\xD8\xFF") ? 'image/jpeg'
                : (str_starts_with($binApp, "\x89PNG") ? 'image/png'
                : (str_starts_with($binApp, 'RIFF') ? 'image/webp' : ''));
            if ($mimeApp === '') continue;
            $exec("INSERT INTO `{$p}entregas_fotos`
                   (entrega_id, mime, foto_base64, bytes, legenda) VALUES (?, ?, ?, ?, '')",
                [$id, $mimeApp, base64_encode($binApp), strlen($binApp)]);
        }
        $desenhoApp = trim((string)($body['assinatura_desenho'] ?? ''));
        if ($desenhoApp !== '') {
            $binDesenhoApp = base64_decode(
                (string)preg_replace('#^data:image/png;base64,#', '', $desenhoApp), true);
            if ($binDesenhoApp !== false && str_starts_with($binDesenhoApp, "\x89PNG")
                && strlen($binDesenhoApp) <= 300 * 1024) {
                $exec("UPDATE `{$p}entregas_entregas` SET assinatura_desenho = ? WHERE id = ?",
                    ['data:image/png;base64,' . base64_encode($binDesenhoApp), $id]);
            }
        }
        $historico($id, 'entregue', 'Entregue por ' . $ent['nome'] . ' (app)'
            . ($recebidoPor !== '' ? ' · recebeu: ' . $recebidoPor : '') . '.');
        $abertas = (int)($one("SELECT COUNT(*) AS c FROM `{$p}entregas_entregas`
            WHERE entregador_id = ? AND status = 'a_caminho'", [(int)$ent['id']])['c'] ?? 0);
        if ($abertas === 0) {
            $exec("UPDATE `{$p}entregas_entregadores` SET disponibilidade = 'disponivel'
                   WHERE id = ? AND disponibilidade = 'em_rota'", [(int)$ent['id']]);
        }
        $wa = $whatsappLink($e, 'entregue');
        return [200, ['entrega' => $detalheEntrega($id), 'avisos' => $avisos,
            'whatsapp' => $wa['ok'] ? $wa : null]];
    }
    case 'entregas/app/valores': {
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        $abertas = $all("SELECT * FROM `{$p}entregas_entregas`
            WHERE entregador_id = ? AND status = 'entregue' AND pagamento_id IS NULL
            ORDER BY entregue_em", [(int)$ent['id']]);
        $aReceber = 0.0;
        foreach ($abertas as $r) $aReceber = round($aReceber + $valorPagamentoEntrega($r)['valor'], 2);
        $pagamentos = $all("SELECT * FROM `{$p}entregas_pagamentos`
            WHERE entregador_id = ? ORDER BY id DESC LIMIT 30", [(int)$ent['id']]);
        $pagosTotal = 0.0;
        foreach ($pagamentos as $pg) {
            if ((string)$pg['financeiro_status'] === 'pago') {
                $pagosTotal = round($pagosTotal + (float)$pg['total'], 2);
            }
        }
        $hoje = $one("SELECT COUNT(*) AS entregues,
                COALESCE(SUM(valor_recebido),0) AS recebido
            FROM `{$p}entregas_entregas` WHERE entregador_id = ?
              AND status = 'entregue' AND DATE(entregue_em) = CURDATE()", [(int)$ent['id']]);
        return [200, ['a_receber' => $aReceber, 'a_receber_qtd' => count($abertas),
            'pagos_total' => $pagosTotal,
            'pagamentos' => array_map($pagamentoOut, $pagamentos),
            'hoje' => ['entregues' => (int)($hoje['entregues'] ?? 0),
                'recebido' => round((float)($hoje['recebido'] ?? 0), 2)]]];
    }
    case 'entregas/app/perfil': {
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        if ($method === 'GET') return [200, ['perfil' => $perfilEntregador($ent)]];
        $appNav = (string)($body['app_navegacao'] ?? $ent['app_navegacao']);
        if (!in_array($appNav, ['google', 'waze', 'apple', 'outro'], true)) {
            return $err('App de navegação inválido.');
        }
        $exec("UPDATE `{$p}entregas_entregadores` SET telefone = ?, whatsapp = ?,
                veiculo = ?, placa = ?, app_navegacao = ?, chave_pagamento = ?
               WHERE id = ?",
            [$texto($body['telefone'] ?? $ent['telefone'], 30),
             $texto($body['whatsapp'] ?? $ent['whatsapp'], 30),
             $texto($body['veiculo'] ?? $ent['veiculo'], 80),
             mb_strtoupper($texto($body['placa'] ?? $ent['placa'], 16)),
             $appNav,
             $texto($body['chave_pagamento'] ?? ($ent['chave_pagamento'] ?? ''), 190),
             (int)$ent['id']]);
        if (!empty($body['senha_nova'])) {
            if (!password_verify((string)($body['senha_atual'] ?? ''), (string)$ent['senha_hash'])) {
                return $err('Senha atual incorreta.', 403);
            }
            if (mb_strlen((string)$body['senha_nova']) < 6) {
                return $err('Nova senha: mínimo de 6 caracteres.');
            }
            $exec("UPDATE `{$p}entregas_entregadores` SET senha_hash = ? WHERE id = ?",
                [password_hash((string)$body['senha_nova'], PASSWORD_DEFAULT), (int)$ent['id']]);
            $acessoLog((int)$ent['id'], (string)($ent['login'] ?? ''), 'senha_trocada');
        }
        $ent = $one("SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1", [(int)$ent['id']]);
        return [200, ['perfil' => $perfilEntregador($ent)]];
    }
    case 'entregas/app/historico': {
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        $rows = $all("SELECT e.*, v.codigo AS viagem_codigo
            FROM `{$p}entregas_entregas` e
            LEFT JOIN `{$p}entregas_viagens` v ON v.id = e.viagem_id
            WHERE e.entregador_id = ? AND e.status IN ('entregue','nao_entregue','cancelada')
            ORDER BY COALESCE(e.entregue_em, e.updated_at) DESC LIMIT 50", [(int)$ent['id']]);
        $hist = array_map(fn($r) => $entregaOut(array_merge($r, [
            'entregador_app' => $ent['app_navegacao'],
            'entregador_tipo' => $ent['tipo'] ?? 'proprio',
            'entregador_plataforma' => $ent['plataforma'] ?? '',
            'entregador_solicitado_por' => $ent['solicitado_por'] ?? 'loja'])), $rows);
        return [200, ['historico' => $hist]];
    }
    case 'entregas/app/posicao': {
        // Rastreamento em tempo real: só grava com rastreio ligado E
        // entrega a_caminho (pausa/fora de serviço não rastreia).
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        $intervalo = (int)$config['rastreio_intervalo_seg'];
        if (empty($config['rastreio_tempo_real'])) {
            return $err('Rastreio em tempo real desligado.', 409,
                ['rastreio_tempo_real' => false, 'intervalo_seg' => $intervalo]);
        }
        $ativa = null;
        $entregaIdBody = (int)($body['entrega_id'] ?? 0);
        if ($entregaIdBody) {
            $ativa = $one("SELECT id FROM `{$p}entregas_entregas`
                WHERE id = ? AND entregador_id = ? AND status = 'a_caminho'
                  AND modalidade = 'entrega' LIMIT 1",
                [$entregaIdBody, (int)$ent['id']]);
        }
        if (!$ativa) {
            $ativa = $one("SELECT id FROM `{$p}entregas_entregas`
                WHERE entregador_id = ? AND status = 'a_caminho'
                  AND modalidade = 'entrega'
                ORDER BY rota_ordem, prazo, id LIMIT 1", [(int)$ent['id']]);
        }
        if (!$ativa) {
            return $err('Sem entrega a caminho: posição não registrada.', 409,
                ['intervalo_seg' => $intervalo]);
        }
        $lat = entregasCoordenadaValida($body['latitude'] ?? null, -90, 90);
        $lon = entregasCoordenadaValida($body['longitude'] ?? null, -180, 180);
        if ($lat === null || $lon === null || ($lat === 0.0 && $lon === 0.0)) {
            return $err('Posição inválida: confira o GPS e tente de novo.');
        }
        $agora = time();
        $registradoTs = $agora;
        if (!empty($body['registrado_em'])) {
            $tsBody = is_numeric($body['registrado_em'])
                ? (int)$body['registrado_em']
                : strtotime((string)$body['registrado_em']);
            // Relógio do aparelho muito fora: vale a hora do servidor.
            if ($tsBody !== false && $tsBody <= $agora + 300
                && $tsBody >= $agora - 86400) {
                $registradoTs = $tsBody;
            }
        }
        $ultima = $one("SELECT * FROM `{$p}entregas_posicoes`
            WHERE entregador_id = ? ORDER BY registrado_em DESC, id DESC LIMIT 1",
            [(int)$ent['id']]);
        if (entregasRastreioIgnorar($ultima, $lat, $lon, $registradoTs)) {
            return [200, ['ok' => true, 'ignorado' => true,
                'intervalo_seg' => $intervalo, 'entrega_id' => (int)$ativa['id']]];
        }
        $precisao = entregasRastreioNumero($body['precisao_m'] ?? null, 0, 10000);
        $velocidade = entregasRastreioNumero($body['velocidade_kmh'] ?? null, 0, 250);
        $direcao = entregasRastreioNumero($body['direcao'] ?? null, -360, 720);
        if ($direcao !== null) $direcao = fmod(fmod($direcao, 360) + 360, 360);
        $bateria = entregasRastreioNumero($body['bateria_pct'] ?? null, 0, 100);
        $registradoEm = date('Y-m-d H:i:s', $registradoTs);
        $exec("INSERT INTO `{$p}entregas_posicoes`
            (entregador_id, entrega_id, latitude, longitude, precisao_m,
             velocidade_kmh, direcao, bateria_pct, registrado_em)
            VALUES (?,?,?,?,?,?,?,?,?)",
            [(int)$ent['id'], (int)$ativa['id'], $lat, $lon,
             $precisao === null ? null : round($precisao, 1),
             $velocidade === null ? null : round($velocidade, 1),
             $direcao === null ? null : round($direcao, 1),
             $bateria === null ? null : (int)round($bateria),
             $registradoEm]);
        // Última posição nunca anda p/ trás (ponto atrasado da fila).
        if (empty($ent['ultima_posicao_em'])
            || strtotime((string)$ent['ultima_posicao_em']) <= $registradoTs) {
            $exec("UPDATE `{$p}entregas_entregadores`
                   SET ultima_lat = ?, ultima_lon = ?, ultima_posicao_em = ?
                   WHERE id = ?",
                [$lat, $lon, $registradoEm, (int)$ent['id']]);
        }
        // Poda do histórico (limitada por chamada, índice por data).
        $exec("DELETE FROM `{$p}entregas_posicoes`
               WHERE registrado_em < DATE_SUB(NOW(), INTERVAL "
            . (int)$config['rastreio_historico_dias'] . " DAY) LIMIT 500");
        return [200, ['ok' => true, 'intervalo_seg' => $intervalo,
            'entrega_id' => (int)$ativa['id'], 'registrado_em' => $registradoEm]];
    }
    case 'entregas/mapa': {
        // Mapa da operação: quem está a caminho ou mandou posição nos
        // últimos 30min, com sinal pela idade do último ponto.
        $alertaSeg = (int)$config['rastreio_alerta_seg'];
        $configMapa = ['rastreio_tempo_real' => !empty($config['rastreio_tempo_real']),
            'rastreio_intervalo_seg' => (int)$config['rastreio_intervalo_seg'],
            'rastreio_alerta_seg' => $alertaSeg,
            'intervalo_seg' => (int)$config['rastreio_intervalo_seg'],
            'alerta_seg' => $alertaSeg];
        if (empty($config['rastreio_tempo_real'])) {
            return [200, ['entregadores' => [], 'config' => $configMapa,
                'gerado_em' => date('Y-m-d H:i:s')]];
        }
        $rowsMapa = $all("SELECT en.id, en.nome, en.veiculo, en.placa,
                en.ultima_lat, en.ultima_lon, en.ultima_posicao_em,
                lp.precisao_m, lp.velocidade_kmh, lp.bateria_pct,
                lp.latitude AS ponto_lat, lp.longitude AS ponto_lon,
                lp.registrado_em AS ponto_em,
                (SELECT COUNT(*) FROM `{$p}entregas_entregas` ea
                  WHERE ea.entregador_id = en.id AND ea.status = 'a_caminho'
                    AND ea.modalidade = 'entrega') AS a_caminho_qtd
            FROM `{$p}entregas_entregadores` en
            LEFT JOIN `{$p}entregas_posicoes` lp ON lp.id = (
                SELECT id FROM `{$p}entregas_posicoes`
                WHERE entregador_id = en.id
                ORDER BY registrado_em DESC, id DESC LIMIT 1)
            WHERE EXISTS (SELECT 1 FROM `{$p}entregas_entregas` e2
                    WHERE e2.entregador_id = en.id AND e2.status = 'a_caminho'
                      AND e2.modalidade = 'entrega')
               OR en.ultima_posicao_em >= DATE_SUB(NOW(), INTERVAL 30 MINUTE)
            ORDER BY en.nome, en.id");
        $ativasMapa = [];
        foreach ($all("SELECT id, codigo, cliente_nome, bairro, status,
                latitude, longitude, entregador_id
            FROM `{$p}entregas_entregas`
            WHERE status IN ('atribuida','a_caminho') AND modalidade = 'entrega'
              AND entregador_id IS NOT NULL
            ORDER BY rota_ordem, prazo, id") as $ea) {
            $ativasMapa[(int)$ea['entregador_id']][] = [
                'id' => (int)$ea['id'], 'codigo' => (string)$ea['codigo'],
                'cliente_nome' => (string)$ea['cliente_nome'],
                'bairro' => (string)$ea['bairro'], 'status' => (string)$ea['status'],
                'latitude' => $ea['latitude'] === null ? null : (float)$ea['latitude'],
                'longitude' => $ea['longitude'] === null ? null : (float)$ea['longitude']];
        }
        $listaMapa = [];
        foreach ($rowsMapa as $r) {
            $ultimaEm = $r['ultima_posicao_em'] ?: ($r['ponto_em'] ?? null);
            $idade = $ultimaEm ? max(0, time() - (int)strtotime((string)$ultimaEm)) : null;
            $sinal = entregasRastreioSinal($idade, $alertaSeg);
            $listaMapa[] = [
                'id' => (int)$r['id'], 'nome' => (string)$r['nome'],
                'veiculo' => (string)$r['veiculo'], 'placa' => (string)$r['placa'],
                'latitude' => ($r['ultima_lat'] ?? null) !== null ? (float)$r['ultima_lat']
                    : (($r['ponto_lat'] ?? null) !== null ? (float)$r['ponto_lat'] : null),
                'longitude' => ($r['ultima_lon'] ?? null) !== null ? (float)$r['ultima_lon']
                    : (($r['ponto_lon'] ?? null) !== null ? (float)$r['ponto_lon'] : null),
                'precisao_m' => ($r['precisao_m'] ?? null) === null ? null
                    : round((float)$r['precisao_m'], 1),
                'velocidade_kmh' => ($r['velocidade_kmh'] ?? null) === null ? null
                    : round((float)$r['velocidade_kmh'], 1),
                'bateria_pct' => ($r['bateria_pct'] ?? null) === null ? null
                    : (int)$r['bateria_pct'],
                'ultima_posicao_em' => $ultimaEm, 'idade_seg' => $idade,
                'sinal' => $sinal,
                'entregas_ativas' => $ativasMapa[(int)$r['id']] ?? [],
                'alerta' => (int)$r['a_caminho_qtd'] > 0 && $sinal !== 'ok'];
        }
        return [200, ['entregadores' => $listaMapa, 'config' => $configMapa,
            'gerado_em' => date('Y-m-d H:i:s')]];
    }
    case 'entregas/rota_historico': {
        // Rota percorrida no dia, resumida p/ desenhar no mapa.
        $entregadorId = (int)($query['entregador_id'] ?? $body['entregador_id'] ?? 0);
        if (!$entregadorId) return $err('Informe o entregador.');
        $entHist = $one("SELECT id, nome FROM `{$p}entregas_entregadores`
            WHERE id = ? LIMIT 1", [$entregadorId]);
        if (!$entHist) return $err('Entregador não encontrado.', 404);
        $dataHist = trim((string)($query['data'] ?? $body['data'] ?? date('Y-m-d')));
        $dtHist = DateTimeImmutable::createFromFormat('Y-m-d', $dataHist);
        if (!$dtHist || $dtHist->format('Y-m-d') !== $dataHist) {
            return $err('Data inválida: use AAAA-MM-DD.');
        }
        $pontosHist = $all("SELECT entrega_id, latitude, longitude, precisao_m,
                velocidade_kmh, bateria_pct, registrado_em
            FROM `{$p}entregas_posicoes`
            WHERE entregador_id = ? AND registrado_em >= ? AND registrado_em < ?
            ORDER BY registrado_em, id",
            [$entregadorId, $dataHist . ' 00:00:00',
             $dtHist->modify('+1 day')->format('Y-m-d') . ' 00:00:00']);
        $distanciaHist = 0.0;
        $anteriorHist = null;
        foreach ($pontosHist as $pt) {
            if ($anteriorHist !== null) {
                $trechoM = entregasDistanciaMetros(
                    (float)$anteriorHist['latitude'], (float)$anteriorHist['longitude'],
                    (float)$pt['latitude'], (float)$pt['longitude']);
                $dtSeg = strtotime((string)$pt['registrado_em'])
                    - strtotime((string)$anteriorHist['registrado_em']);
                // Salto de GPS (velocidade implícita absurda) não soma.
                if (!($dtSeg > 0 && $trechoM / $dtSeg * 3.6 > 160)) {
                    $distanciaHist += $trechoM;
                }
            }
            $anteriorHist = $pt;
        }
        $pontosOut = array_map(fn($pt) => [
            'latitude' => (float)$pt['latitude'],
            'longitude' => (float)$pt['longitude'],
            'precisao_m' => $pt['precisao_m'] === null ? null : round((float)$pt['precisao_m'], 1),
            'velocidade_kmh' => $pt['velocidade_kmh'] === null ? null
                : round((float)$pt['velocidade_kmh'], 1),
            'bateria_pct' => $pt['bateria_pct'] === null ? null : (int)$pt['bateria_pct'],
            'entrega_id' => $pt['entrega_id'] === null ? null : (int)$pt['entrega_id'],
            'registrado_em' => (string)$pt['registrado_em']],
            entregasRastreioDownsample($pontosHist, 300));
        return [200, ['entregador_id' => $entregadorId,
            'entregador_nome' => (string)$entHist['nome'], 'data' => $dataHist,
            'pontos' => $pontosOut, 'total_pontos' => count($pontosHist),
            'distancia_km' => round($distanciaHist / 1000, 2),
            'inicio' => $pontosHist ? (string)$pontosHist[0]['registrado_em'] : null,
            'fim' => $pontosHist
                ? (string)$pontosHist[count($pontosHist) - 1]['registrado_em'] : null]];
    }
    case 'entregas/nova_tentativa': {
        // Não entregue -> reagenda sem perder histórico: volta p/ fila
        // (ou mesmo entregador), tentativas++, novo prazo opcional.
        $id = (int)($body['id'] ?? $body['entrega_id'] ?? 0);
        $atual = $id ? $buscarEntrega($id) : null;
        if (!$atual) return $err('Entrega não encontrada.', 404);
        if ((string)$atual['status'] !== 'nao_entregue') {
            return $err('Nova tentativa é só p/ entrega não entregue (status: '
                . $atual['status'] . ').', 409);
        }
        $prazoNovo = trim((string)($body['prazo'] ?? ''));
        $setsNt = ["status = ?", "tentativas = tentativas + 1", "motivo = ''",
            'aceita_em = NULL', 'nova_atribuicao_em = NOW()'];
        $paramsNt = [empty($atual['entregador_id']) ? 'aguardando' : 'atribuida'];
        if (!empty($body['entregador_id'])) {
            $entNt = $one("SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1",
                [(int)$body['entregador_id']]);
            if (!$entNt || empty($entNt['ativo'])) return $err('Entregador inválido/desativado.', 404);
            $setsNt[] = 'entregador_id = ?'; $paramsNt[] = (int)$entNt['id'];
            $setsNt[] = 'entregador_nome = ?'; $paramsNt[] = (string)$entNt['nome'];
            $paramsNt[0] = 'atribuida';
        }
        if ($prazoNovo !== '') {
            $tsNt = strtotime($prazoNovo);
            if (!$tsNt) return $err('Prazo inválido: informe data e hora.');
            $setsNt[] = 'prazo = ?'; $paramsNt[] = date('Y-m-d H:i:s', $tsNt);
            $setsNt[] = 'rota_data = ?'; $paramsNt[] = date('Y-m-d', $tsNt);
        }
        $paramsNt[] = $id;
        $exec("UPDATE `{$p}entregas_entregas` SET " . implode(', ', $setsNt)
            . ' WHERE id = ?', $paramsNt);
        $tentativaN = (int)($atual['tentativas'] ?? 0) + 1;
        $historico($id, 'nova_tentativa', 'Nova tentativa nº ' . ($tentativaN + 1)
            . ' reagendada' . ($prazoNovo !== '' ? ' p/ ' . date('d/m/Y H:i', strtotime($prazoNovo)) : '')
            . '. Motivo anterior: ' . ($atual['motivo'] ?: '—') . '. Histórico preservado.');
        return [200, ['entrega' => $detalheEntrega($id),
            'avisos' => ['Nova tentativa reagendada sem perder o histórico.']]];
    }
    case 'entregas/geocodificar': {
        // Endereço -> lat/lon (Nominatim/OSM sem chave, cache na base)
        // + distância da loja e taxa recalculada. Limite no retorno.
        $id = (int)($body['id'] ?? $body['entrega_id'] ?? 0);
        $enderecoGeo = trim((string)($body['endereco'] ?? ''));
        $atual = null;
        if ($id) {
            $atual = $buscarEntrega($id);
            if (!$atual) return $err('Entrega não encontrada.', 404);
            if ($enderecoGeo === '') $enderecoGeo = $enderecoCompleto($atual);
        }
        if ($enderecoGeo === '') return $err('Informe o endereço ou a entrega.');
        $geo = entregasGeocodificar($conn, $p, $enderecoGeo);
        $limiteGeo = 'Geocodificação gratuita (OpenStreetMap/Nominatim, sem chave): '
            . 'uso justo de ~1 endereço/segundo, sem garantia de precisão; '
            . 'resultado fica em cache na base. Confira a distância antes de cobrar.';
        if (!$geo) {
            return [422, ['code' => 'GEOCODE_NAO_ACHOU',
                'message' => 'Endereço não localizado no mapa gratuito. Confira rua/número/cidade ou informe a distância manualmente.',
                'limite' => $limiteGeo]];
        }
        $distanciaGeo = null; $taxaGeo = null;
        $lojaGeo = trim((string)$config['endereco_loja']) !== ''
            ? entregasGeocodificar($conn, $p, (string)$config['endereco_loja']) : null;
        if ($lojaGeo) {
            $distanciaGeo = entregasDistanciaKm($lojaGeo['latitude'], $lojaGeo['longitude'],
                $geo['latitude'], $geo['longitude']);
        }
        if ($id) {
            $setsGeo = ['latitude = ?', 'longitude = ?'];
            $paramsGeo = [$geo['latitude'], $geo['longitude']];
            if ($distanciaGeo !== null && empty($body['manter_distancia'])) {
                $setsGeo[] = 'distancia_km = ?'; $paramsGeo[] = $distanciaGeo;
                if (empty($body['manter_taxa'])
                    && !in_array((string)$atual['status'], ['entregue', 'cancelada'], true)) {
                    $simGeo = $simularTaxa((string)$atual['bairro'], $distanciaGeo,
                        (float)$atual['valor_a_receber']);
                    $setsGeo[] = 'taxa_entrega = ?'; $paramsGeo[] = $simGeo['taxa'];
                    $setsGeo[] = "taxa_origem = 'distancia_geo'";
                    $taxaGeo = $simGeo;
                }
            }
            $paramsGeo[] = $id;
            $exec("UPDATE `{$p}entregas_entregas` SET " . implode(', ', $setsGeo)
                . ' WHERE id = ?', $paramsGeo);
            $historico($id, 'geocodificada', 'Endereço localizado no mapa ('
                . $geo['fonte'] . ')'
                . ($distanciaGeo !== null ? '; distância da loja ~'
                    . number_format($distanciaGeo, 2, ',', '.') . ' km (linha reta)' : '') . '.');
        }
        return [200, ['geocode' => $geo, 'distancia_km' => $distanciaGeo,
            'taxa' => $taxaGeo, 'limite' => $limiteGeo,
            'entrega' => $id ? $detalheEntrega($id) : null]];
    }
    case 'entregas/rastreio/gerar': {
        $id = (int)($body['id'] ?? $body['entrega_id'] ?? 0);
        $atual = $id ? $buscarEntrega($id) : null;
        if (!$atual) return $err('Entrega não encontrada.', 404);
        $token = $instId . '.' . bin2hex(random_bytes(16));
        $exec("UPDATE `{$p}entregas_entregas` SET rastreio_token_hash = ? WHERE id = ?",
            [hash('sha256', $token), $id]);
        $historico($id, 'rastreio_gerado', 'Link de rastreio do cliente gerado (anterior invalidado).');
        $basePainel = function_exists('sitePainelBaseUrl') ? sitePainelBaseUrl() : '';
        $link = ($basePainel !== '' ? $basePainel : '')
            . '/api/modulos.php?route=entregas/rastreio&t=' . $token;
        return [200, ['rastreio_token' => $token, 'rastreio_link' => $link,
            'avisos' => ['Envie o link ao cliente: mostra só status/previsão, sem endereço nem valores. Gerar de novo invalida o anterior.']]];
    }
    case 'entregas/acerto/exportar':
    case 'entregas/exportar': {
        $formato = strtolower(trim((string)($query['formato'] ?? 'csv')));
        if (!in_array($formato, ['csv', 'xls'], true)) {
            return $err('Formato inválido: use csv ou xls.');
        }
        if ($route === 'entregas/acerto/exportar') {
            $acertoId = (int)($query['acerto_id'] ?? $query['id'] ?? 0);
            $acerto = $acertoId ? $one("SELECT * FROM `{$p}entregas_acertos` WHERE id = ? LIMIT 1",
                [$acertoId]) : null;
            if (!$acerto) return $err('Acerto não encontrado.', 404);
            $itensExp = $all("SELECT * FROM `{$p}entregas_acertos_itens`
                WHERE acerto_id = ? ORDER BY entregue_em, id", [$acertoId]);
            $cabExp = ['Entrega', 'Cliente', 'Forma', 'Recebido (R$)', 'Taxa (R$)', 'Entregue em'];
            $linhasExp = array_map(fn($i) => [(string)$i['codigo'], (string)$i['cliente_nome'],
                (string)($i['forma_recebimento'] ?? ''),
                number_format((float)$i['valor_recebido'], 2, ',', ''),
                number_format((float)$i['taxa_entrega'], 2, ',', ''),
                (string)($i['entregue_em'] ?? '')], $itensExp);
            $nomeExp = 'acerto-' . preg_replace('/[^A-Za-z0-9_-]/', '_',
                (string)$acerto['codigo']) . '.' . $formato;
        } else {
            $inicioExp = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($query['inicio'] ?? ''))
                ? (string)$query['inicio'] : date('Y-m-d', strtotime('-29 days'));
            $fimExp = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($query['fim'] ?? ''))
                ? (string)$query['fim'] : date('Y-m-d');
            $rowsExp = $all("SELECT * FROM `{$p}entregas_entregas`
                WHERE created_at BETWEEN ? AND ? ORDER BY id DESC LIMIT 5000",
                [$inicioExp . ' 00:00:00', $fimExp . ' 23:59:59']);
            $cabExp = ['Código', 'Cliente', 'Bairro', 'Cidade', 'Status', 'Entregador',
                'Distância km', 'Taxa (R$)', 'A receber (R$)', 'Recebido (R$)', 'Prazo', 'Entregue em'];
            $linhasExp = array_map(fn($r) => [(string)$r['codigo'], (string)$r['cliente_nome'],
                (string)$r['bairro'], (string)$r['cidade'], (string)$r['status'],
                (string)$r['entregador_nome'],
                $r['distancia_km'] === null ? '' : number_format((float)$r['distancia_km'], 2, ',', ''),
                number_format((float)$r['taxa_entrega'], 2, ',', ''),
                number_format((float)$r['valor_a_receber'], 2, ',', ''),
                $r['valor_recebido'] === null ? '' : number_format((float)$r['valor_recebido'], 2, ',', ''),
                (string)($r['prazo'] ?? ''), (string)($r['entregue_em'] ?? '')], $rowsExp);
            $nomeExp = 'entregas-' . $inicioExp . '-a-' . $fimExp . '.' . $formato;
        }
        if ($formato === 'csv') {
            $conteudoExp = "\xEF\xBB\xBF" . implode(';', $cabExp) . "\r\n";
            foreach ($linhasExp as $l) {
                $conteudoExp .= implode(';', array_map(
                    fn($v) => '"' . str_replace('"', '""', (string)$v) . '"', $l)) . "\r\n";
            }
            $mimeExp = 'text/csv; charset=utf-8';
        } else {
            $conteudoExp = '<html><head><meta charset="utf-8"></head><body><table border="1"><tr>'
                . implode('', array_map(fn($c) => '<th>' . htmlspecialchars($c) . '</th>', $cabExp))
                . '</tr>';
            foreach ($linhasExp as $l) {
                $conteudoExp .= '<tr>' . implode('', array_map(
                    fn($v) => '<td>' . htmlspecialchars((string)$v) . '</td>', $l)) . '</tr>';
            }
            $conteudoExp .= '</table></body></html>';
            $mimeExp = 'application/vnd.ms-excel';
        }
        return [200, ['arquivo' => ['nome' => $nomeExp, 'mime' => $mimeExp,
            'formato' => $formato, 'conteudo_base64' => base64_encode($conteudoExp)]]];
    }
    case 'entregas/relatorios': {
        $inicio = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($query['inicio'] ?? ''))
            ? (string)$query['inicio'] : date('Y-m-d', strtotime('-29 days'));
        $fim = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($query['fim'] ?? ''))
            ? (string)$query['fim'] : date('Y-m-d');
        $iniDt = $inicio . ' 00:00:00'; $fimDt = $fim . ' 23:59:59';
        $num = function (array $rows): array {
            foreach ($rows as &$r) {
                foreach ($r as $k => $v) if (is_numeric($v)) $r[$k] = $v + 0;
            }
            unset($r);
            return $rows;
        };
        $porStatus = $num($all("SELECT status, COUNT(*) AS entregas,
                COALESCE(SUM(valor_a_receber),0) AS valor_a_receber,
                COALESCE(SUM(taxa_entrega),0) AS taxas
            FROM `{$p}entregas_entregas` WHERE created_at BETWEEN ? AND ?
            GROUP BY status ORDER BY entregas DESC", [$iniDt, $fimDt]));
        $porEntregador = $num($all("SELECT entregador_id, entregador_nome,
                COUNT(*) AS entregas,
                SUM(status = 'entregue') AS entregues,
                SUM(status = 'nao_entregue') AS nao_entregues,
                COALESCE(SUM(CASE WHEN status = 'entregue' THEN valor_recebido END),0) AS valor_recebido,
                COALESCE(SUM(CASE WHEN status = 'entregue' THEN taxa_entrega END),0) AS taxas,
                ROUND(AVG(CASE WHEN status = 'entregue'
                    THEN TIMESTAMPDIFF(MINUTE, COALESCE(saiu_em, created_at), entregue_em) END),1)
                    AS tempo_medio_min
            FROM `{$p}entregas_entregas`
            WHERE created_at BETWEEN ? AND ? AND entregador_id IS NOT NULL
            GROUP BY entregador_id, entregador_nome ORDER BY entregues DESC, entregas DESC",
            [$iniDt, $fimDt]));
        $tempoMedio = $num($all("SELECT COUNT(*) AS entregues,
                ROUND(AVG(TIMESTAMPDIFF(MINUTE, COALESCE(saiu_em, created_at), entregue_em)),1)
                    AS tempo_medio_min,
                ROUND(AVG(TIMESTAMPDIFF(MINUTE, created_at, entregue_em)),1)
                    AS tempo_medio_total_min
            FROM `{$p}entregas_entregas`
            WHERE status = 'entregue' AND entregue_em BETWEEN ? AND ?", [$iniDt, $fimDt]));
        $naoEntregues = $all("SELECT id, codigo, cliente_nome, bairro, entregador_nome,
                motivo, prazo, nao_entregue_em, created_at
            FROM `{$p}entregas_entregas`
            WHERE status = 'nao_entregue' AND created_at BETWEEN ? AND ?
            ORDER BY id DESC LIMIT 100", [$iniDt, $fimDt]);
        $porForma = $num($all("SELECT forma_recebimento AS forma, COUNT(*) AS entregas,
                COALESCE(SUM(valor_recebido),0) AS valor_recebido,
                COALESCE(SUM(troco),0) AS troco
            FROM `{$p}entregas_entregas`
            WHERE status = 'entregue' AND entregue_em BETWEEN ? AND ?
            GROUP BY forma_recebimento ORDER BY valor_recebido DESC", [$iniDt, $fimDt]));
        $porBairro = $num($all("SELECT bairro, COUNT(*) AS entregas,
                SUM(status = 'entregue') AS entregues,
                COALESCE(SUM(taxa_entrega),0) AS taxas
            FROM `{$p}entregas_entregas` WHERE created_at BETWEEN ? AND ?
            GROUP BY bairro ORDER BY entregas DESC LIMIT 30", [$iniDt, $fimDt]));
        $porModalidade = $num($all("SELECT modalidade, COUNT(*) AS entregas,
                SUM(status = 'entregue') AS entregues,
                COALESCE(SUM(CASE WHEN status = 'entregue' THEN valor_recebido END),0) AS valor_recebido,
                COALESCE(SUM(taxa_entrega),0) AS taxas
            FROM `{$p}entregas_entregas` WHERE created_at BETWEEN ? AND ?
            GROUP BY modalidade ORDER BY entregas DESC", [$iniDt, $fimDt]));
        $porTipoEntregador = $num($all("SELECT COALESCE(en.tipo,'proprio') AS tipo,
                COALESCE(en.plataforma,'') AS plataforma,
                COALESCE(en.solicitado_por,'loja') AS solicitado_por,
                COUNT(*) AS entregas, SUM(e.status = 'entregue') AS entregues,
                COALESCE(SUM(CASE WHEN e.status = 'entregue' THEN e.valor_recebido END),0) AS valor_recebido,
                COALESCE(SUM(CASE WHEN e.status = 'entregue' THEN e.taxa_entrega END),0) AS taxas
            FROM `{$p}entregas_entregas` e
            LEFT JOIN `{$p}entregas_entregadores` en ON en.id = e.entregador_id
            WHERE e.created_at BETWEEN ? AND ? AND e.entregador_id IS NOT NULL
            GROUP BY tipo, plataforma, solicitado_por ORDER BY entregas DESC",
            [$iniDt, $fimDt]));
        $viagensPeriodo = $num($all("SELECT status, COUNT(*) AS viagens
            FROM `{$p}entregas_viagens` WHERE created_at BETWEEN ? AND ?
            GROUP BY status ORDER BY viagens DESC", [$iniDt, $fimDt]));
        // Valores a acertar: dinheiro entregue ao cliente, ainda sem acerto.
        // Externo solicitado pelo cliente fica fora (dinheiro não passa pela loja).
        $aAcertar = $num($all("SELECT e.entregador_id, e.entregador_nome, COUNT(*) AS entregas,
                COALESCE(SUM(e.valor_recebido),0) AS valor_dinheiro,
                COALESCE(SUM(e.taxa_entrega),0) AS taxas,
                MIN(DATE(e.entregue_em)) AS desde
            FROM `{$p}entregas_entregas` e
            LEFT JOIN `{$p}entregas_entregadores` en ON en.id = e.entregador_id
            WHERE e.status = 'entregue' AND e.acerto_id IS NULL
              AND e.forma_recebimento = 'dinheiro' AND e.entregador_id IS NOT NULL
              AND NOT (COALESCE(en.tipo,'proprio') = 'externo'
                       AND COALESCE(en.solicitado_por,'loja') = 'cliente')
            GROUP BY e.entregador_id, e.entregador_nome ORDER BY valor_dinheiro DESC"));
        $atrasadas = $num($all("SELECT COUNT(*) AS entregas
            FROM `{$p}entregas_entregas`
            WHERE status IN ('aguardando','atribuida','a_caminho')
              AND prazo IS NOT NULL AND prazo < NOW()"));
        $acertosPeriodo = $num($all("SELECT COUNT(*) AS acertos,
                COALESCE(SUM(esperado_dinheiro),0) AS esperado_dinheiro,
                COALESCE(SUM(valor_entregue),0) AS valor_entregue,
                COALESCE(SUM(diferenca),0) AS diferenca,
                COALESCE(SUM(taxas_total),0) AS taxas
            FROM `{$p}entregas_acertos` WHERE data BETWEEN ? AND ?", [$inicio, $fim]));
        $pagEntregadores = $num($all("SELECT entregador_nome, financeiro_status,
                COUNT(*) AS pagamentos, COALESCE(SUM(entregas_qtd),0) AS entregas,
                COALESCE(SUM(total),0) AS total
            FROM `{$p}entregas_pagamentos` WHERE fim BETWEEN ? AND ?
            GROUP BY entregador_nome, financeiro_status
            ORDER BY entregador_nome, financeiro_status", [$inicio, $fim]));
        $aPagarEntregadores = [];
        foreach ($all("SELECT e.* FROM `{$p}entregas_entregas` e
                LEFT JOIN `{$p}entregas_entregadores` en ON en.id = e.entregador_id
                WHERE e.status = 'entregue' AND e.pagamento_id IS NULL
                  AND e.entregador_id IS NOT NULL
                  AND NOT (COALESCE(en.tipo,'proprio') = 'externo'
                           AND COALESCE(en.solicitado_por,'loja') = 'cliente')") as $r) {
            $eid = (int)$r['entregador_id'];
            if (!isset($aPagarEntregadores[$eid])) {
                $aPagarEntregadores[$eid] = ['entregador_id' => $eid,
                    'entregador_nome' => (string)$r['entregador_nome'],
                    'entregas' => 0, 'total' => 0.0];
            }
            $aPagarEntregadores[$eid]['entregas']++;
            $aPagarEntregadores[$eid]['total'] = round(
                $aPagarEntregadores[$eid]['total'] + $valorPagamentoEntrega($r)['valor'], 2);
        }
        return [200, ['periodo' => ['inicio' => $inicio, 'fim' => $fim],
            'pagamentos_entregadores' => $pagEntregadores,
            'a_pagar_entregadores' => array_values($aPagarEntregadores),
            'por_status' => $porStatus, 'por_entregador' => $porEntregador,
            'tempo_medio' => $tempoMedio[0] ?? [],
            'nao_entregues' => $naoEntregues, 'por_forma' => $porForma,
            'por_bairro' => $porBairro, 'por_modalidade' => $porModalidade,
            'por_tipo_entregador' => $porTipoEntregador,
            'viagens' => $viagensPeriodo,
            'valores_a_acertar' => $aAcertar,
            'atrasadas' => (int)($atrasadas[0]['entregas'] ?? 0),
            'acertos' => $acertosPeriodo[0] ?? [], 'config' => $config]];
    }
    }
    } catch (Throwable $e) {
        error_log('[entregas] ' . get_class($e) . ' ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine());
        return [500, ['code' => 'INTERNAL', 'message' => 'Erro tratado no Painel ao processar Entregas. Tente de novo; se repetir, confira o log do Painel.']];
    } finally {
        $conn->close();
    }
    return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de Entregas não encontrada.']];
}
