<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: faturamento
 * Faturamento (faturas de vendas/OS/pedidos, API).
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */


/* =====================================================================
 * Faturamento em lote via Painel (backend das rotas faturamento/*) —
 * módulo Faturamento v1.0.0 (Core 1.6.19m). Fatura várias vendas, OS
 * e pedidos de uma vez, reaproveitando o faturamento nativo da base
 * (POST vendas|os/{id}/faturar da APIv2 via Painel — um lançamento por
 * registro, forma/vencimento/recebido; a base não parcela o faturar).
 * Pedido entra pelo fluxo existente do Pedidos (conversão única p/
 * venda nova, pedidos/converter_venda) e a venda gerada é faturada;
 * pedido já convertido e ainda não faturado fatura só o destino, sem
 * reconverter. Dados próprios: app_faturamento_* (lotes/itens =
 * espelho + auditoria de quem faturou o quê), só pelo Painel.
 *
 * Idempotência: o estado na base manda (já faturado nunca refatura —
 * a própria API recusa e conferimos antes), lock por registro contra
 * lote paralelo, lote pelo uuid do cliente (reenviar o mesmo uuid
 * devolve o resultado gravado sem refaturar) e resultado item a item:
 * falha parcial não desfaz os faturados nem duplica conta a receber;
 * repetir o lote só tenta os que faltam. Crediário do Cliente é forma
 * opcional quando o módulo está instalado: valida o limite antes,
 * fatura como Boleto a receber e registra o uso idempotente
 * (nativo-uso-<tipo>-<id>, mesmo uuid do faturamento nativo).
 * Contrato: docs/FATURAMENTO-BACKEND.md.
 * ===================================================================== */

/** Garante tabelas próprias do módulo Faturamento na base. */
function ensureFaturamentoSchema(mysqli|PmBaseDb $conn, string $prefix = 'app_'): void {
    $p = sanitizeMaposTablePrefix($prefix);
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}faturamento_lotes` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `uuid` VARCHAR(64) NOT NULL,
      `forma_pagamento` VARCHAR(40) NOT NULL DEFAULT 'Pix',
      `vencimento` DATE NULL, `recebido` TINYINT(1) NOT NULL DEFAULT 0,
      `qtd_itens` INT NOT NULL DEFAULT 0, `qtd_sucesso` INT NOT NULL DEFAULT 0,
      `qtd_erro` INT NOT NULL DEFAULT 0, `qtd_ja_faturado` INT NOT NULL DEFAULT 0,
      `total` DECIMAL(14,2) NOT NULL DEFAULT 0,
      `status` VARCHAR(16) NOT NULL DEFAULT 'processando',
      `usuarios_id` INT NULL, `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_fat_lotes_uuid` (`uuid`),
      KEY `idx_fat_lotes_created` (`created_at`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}faturamento_itens` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `lote_id` INT UNSIGNED NOT NULL,
      `tipo` VARCHAR(10) NOT NULL, `registro_id` INT NOT NULL,
      `numero` VARCHAR(40) NOT NULL DEFAULT '',
      `cliente_id` INT NULL, `cliente_nome` VARCHAR(180) NOT NULL DEFAULT '',
      `valor` DECIMAL(14,2) NOT NULL DEFAULT 0,
      `status` VARCHAR(16) NOT NULL DEFAULT 'erro',
      `destino_tipo` VARCHAR(10) NULL, `destino_id` INT NULL,
      `lancamento_id` INT NULL, `erro` VARCHAR(500) NOT NULL DEFAULT '',
      `usuarios_id` INT NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_fat_itens_lote` (`lote_id`),
      KEY `idx_fat_itens_registro` (`tipo`,`registro_id`),
      KEY `idx_fat_itens_created` (`created_at`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}faturamento_planos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `uuid` VARCHAR(64) NOT NULL,
      `tipo` VARCHAR(10) NOT NULL DEFAULT 'receita',
      `origem_tipo` VARCHAR(12) NOT NULL, `origem_id` INT NULL,
      `numero` VARCHAR(180) NOT NULL DEFAULT '',
      `cliente_id` INT NULL, `cliente_nome` VARCHAR(180) NOT NULL DEFAULT '',
      `total` DECIMAL(14,2) NOT NULL DEFAULT 0,
      `forma_adiantamento` VARCHAR(40) NULL, `forma_restante` VARCHAR(40) NULL,
      `parcelas_qtd` INT NOT NULL DEFAULT 0, `vencimento_inicial` DATE NULL,
      `intervalo_dias` INT NOT NULL DEFAULT 30,
      `status` VARCHAR(16) NOT NULL DEFAULT 'aberto',
      `usuarios_id` INT NULL, `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_fat_planos_uuid` (`uuid`),
      KEY `idx_fat_planos_origem` (`origem_tipo`,`origem_id`),
      KEY `idx_fat_planos_status` (`status`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}faturamento_parcelas` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `plano_id` INT UNSIGNED NOT NULL,
      `numero_parcela` INT NOT NULL DEFAULT 0,
      `valor` DECIMAL(14,2) NOT NULL DEFAULT 0, `vencimento` DATE NULL,
      `forma` VARCHAR(40) NULL, `lancamento_id` INT NULL,
      `status` VARCHAR(16) NOT NULL DEFAULT 'pendente',
      `erro` VARCHAR(500) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_fat_parcelas` (`plano_id`,`numero_parcela`),
      KEY `idx_fat_parcelas_status` (`status`,`vencimento`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // v1.1.0: funcionários (cadastro simples, sem duplicar usuário),
    // holerites e terceirizados com pagamentos espelhados.
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}faturamento_funcionarios` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `nome` VARCHAR(160) NOT NULL,
      `cargo` VARCHAR(100) NOT NULL DEFAULT '', `documento` VARCHAR(30) NOT NULL DEFAULT '',
      `admissao` DATE NULL, `salario_base` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `chave_pagamento` VARCHAR(190) NOT NULL DEFAULT '', `usuarios_id` INT NULL,
      `comissao_percentual` DECIMAL(5,2) NOT NULL DEFAULT 0, `demissao` DATE NULL,
      `ativo` TINYINT(1) NOT NULL DEFAULT 1, `observacoes` VARCHAR(500) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_fat_func_usuario` (`usuarios_id`),
      KEY `idx_fat_func_ativo` (`ativo`,`nome`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}faturamento_holerites` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `codigo` VARCHAR(32) NOT NULL DEFAULT '',
      `uuid` VARCHAR(64) NULL, `funcionario_id` INT UNSIGNED NOT NULL,
      `funcionario_nome` VARCHAR(160) NOT NULL DEFAULT '',
      `cargo` VARCHAR(100) NOT NULL DEFAULT '', `competencia` VARCHAR(7) NOT NULL,
      `inicio` DATE NULL, `fim` DATE NULL,
      `total_proventos` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `total_descontos` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `liquido` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `forma_pagamento` VARCHAR(40) NOT NULL DEFAULT 'Pix', `vencimento` DATE NULL,
      `lancamento_id` INT NULL, `financeiro_status` VARCHAR(24) NOT NULL DEFAULT 'pendente',
      `status` VARCHAR(16) NOT NULL DEFAULT 'gerado', `observacoes` TEXT NULL,
      `usuarios_id` INT NULL, `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_fat_hol_uuid` (`uuid`),
      KEY `idx_fat_hol_func` (`funcionario_id`,`competencia`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}faturamento_holerite_itens` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `holerite_id` INT UNSIGNED NOT NULL,
      `tipo` VARCHAR(12) NOT NULL DEFAULT 'provento',
      `descricao` VARCHAR(140) NOT NULL DEFAULT '',
      `valor` DECIMAL(12,2) NOT NULL DEFAULT 0,
      PRIMARY KEY (`id`), KEY `idx_fat_hol_itens` (`holerite_id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}faturamento_terceirizados` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `nome` VARCHAR(160) NOT NULL,
      `documento` VARCHAR(30) NOT NULL DEFAULT '',
      `servico` VARCHAR(140) NOT NULL DEFAULT '',
      `chave_pagamento` VARCHAR(190) NOT NULL DEFAULT '', `usuarios_id` INT NULL,
      `ativo` TINYINT(1) NOT NULL DEFAULT 1, `observacoes` VARCHAR(500) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_fat_terc_usuario` (`usuarios_id`),
      KEY `idx_fat_terc_ativo` (`ativo`,`nome`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}faturamento_terceirizados_pagamentos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `codigo` VARCHAR(32) NOT NULL DEFAULT '',
      `uuid` VARCHAR(64) NULL, `terceirizado_id` INT UNSIGNED NOT NULL,
      `terceirizado_nome` VARCHAR(160) NOT NULL DEFAULT '',
      `descricao` VARCHAR(180) NOT NULL DEFAULT '', `inicio` DATE NULL, `fim` DATE NULL,
      `valor` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `forma_pagamento` VARCHAR(40) NOT NULL DEFAULT 'Pix', `vencimento` DATE NULL,
      `lancamento_id` INT NULL, `financeiro_status` VARCHAR(24) NOT NULL DEFAULT 'pendente',
      `observacoes` TEXT NULL, `usuarios_id` INT NULL,
      `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_fat_terc_pag_uuid` (`uuid`),
      KEY `idx_fat_terc_pag` (`terceirizado_id`,`created_at`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Terceirizado na OS: serviço externo vinculado a uma OS (custo
    // do terceirizado x valor cobrado do cliente), com ciclo
    // solicitada -> aceita -> em_execucao -> concluida (ou
    // cancelada) e pagamento só após concluída, gerando pagamento
    // de terceirizado + conta a pagar (pagamento_id). Espelho
    // próprio do Painel; a OS continua sendo da base (validada via
    // APIv2 ao salvar, quando possível).
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}faturamento_os_terceirizados` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `uuid` VARCHAR(64) NOT NULL,
      `os_id` INT NOT NULL,
      `cliente_id` INT NULL, `cliente_nome` VARCHAR(180) NOT NULL DEFAULT '',
      `terceirizado_id` INT UNSIGNED NULL,
      `terceirizado_nome` VARCHAR(160) NOT NULL DEFAULT '',
      `servico` VARCHAR(255) NOT NULL DEFAULT '',
      `valor_custo` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `valor_cobrado` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `status` VARCHAR(20) NOT NULL DEFAULT 'solicitada',
      `prazo` DATE NULL, `observacoes` TEXT NULL,
      `concluida_em` DATETIME NULL, `cancelada_em` DATETIME NULL,
      `cancelado_motivo` VARCHAR(500) NOT NULL DEFAULT '',
      `pagamento_id` INT UNSIGNED NULL,
      `usuarios_id` INT NULL, `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `atualizado_usuarios_id` INT NULL,
      `atualizado_usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_fat_os_terc_uuid` (`uuid`),
      KEY `idx_fat_os_terc_os` (`os_id`,`status`),
      KEY `idx_fat_os_terc_status` (`status`,`prazo`),
      KEY `idx_fat_os_terc_terceirizado` (`terceirizado_id`,`status`),
      KEY `idx_fat_os_terc_pagamento` (`pagamento_id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Essenciais 2026-12-12: cobrança/promessa, recorrentes, vales,
    // anexos (NF da despesa) e operações idempotentes (renegociar etc).
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}faturamento_cobrancas` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `uuid` VARCHAR(64) NULL,
      `plano_id` INT UNSIGNED NULL, `parcela_id` INT UNSIGNED NULL,
      `cliente_id` INT NULL, `cliente_nome` VARCHAR(180) NOT NULL DEFAULT '',
      `telefone` VARCHAR(30) NOT NULL DEFAULT '', `canal` VARCHAR(20) NOT NULL DEFAULT 'whatsapp',
      `valor` DECIMAL(14,2) NOT NULL DEFAULT 0, `vencimento` DATE NULL,
      `mensagem` TEXT NULL, `promessa_data` DATE NULL,
      `status` VARCHAR(20) NOT NULL DEFAULT 'registrada',
      `usuarios_id` INT NULL, `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_fat_cobr_uuid` (`uuid`),
      KEY `idx_fat_cobr_plano` (`plano_id`), KEY `idx_fat_cobr_promessa` (`promessa_data`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}faturamento_recorrentes` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `funcionario_id` INT UNSIGNED NOT NULL, `tipo` VARCHAR(12) NOT NULL DEFAULT 'provento',
      `descricao` VARCHAR(140) NOT NULL DEFAULT '', `valor` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `ativo` TINYINT(1) NOT NULL DEFAULT 1,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_fat_recorr_func` (`funcionario_id`,`ativo`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}faturamento_vales` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `codigo` VARCHAR(32) NOT NULL DEFAULT '',
      `uuid` VARCHAR(64) NULL, `funcionario_id` INT UNSIGNED NOT NULL,
      `funcionario_nome` VARCHAR(160) NOT NULL DEFAULT '',
      `competencia` VARCHAR(7) NOT NULL, `valor` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `forma_pagamento` VARCHAR(40) NOT NULL DEFAULT 'Pix', `vencimento` DATE NULL,
      `lancamento_id` INT NULL, `financeiro_status` VARCHAR(24) NOT NULL DEFAULT 'pendente',
      `status` VARCHAR(20) NOT NULL DEFAULT 'aberto', `holerite_id` INT UNSIGNED NULL,
      `observacoes` VARCHAR(500) NOT NULL DEFAULT '',
      `usuarios_id` INT NULL, `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_fat_vales_uuid` (`uuid`),
      KEY `idx_fat_vales_func` (`funcionario_id`,`competencia`,`status`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}faturamento_anexos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `plano_id` INT UNSIGNED NULL,
      `nome` VARCHAR(190) NOT NULL DEFAULT '', `mime` VARCHAR(80) NOT NULL DEFAULT '',
      `tamanho` INT NOT NULL DEFAULT 0, `hash` VARCHAR(64) NOT NULL DEFAULT '',
      `conteudo` MEDIUMBLOB NULL, `usuarios_id` INT NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_fat_anexos_plano` (`plano_id`),
      UNIQUE KEY `uq_fat_anexos_hash` (`plano_id`,`hash`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}faturamento_operacoes` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `uuid` VARCHAR(64) NOT NULL,
      `tipo` VARCHAR(32) NOT NULL, `referencia_id` INT NULL,
      `detalhe` VARCHAR(500) NOT NULL DEFAULT '', `usuarios_id` INT NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_fat_oper_uuid` (`uuid`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Colunas novas em tabelas existentes (idempotente, sem migração manual).
    $colunas = [
        'faturamento_lotes' => ['conta_destino' => "VARCHAR(80) NOT NULL DEFAULT ''",
            'categoria' => "VARCHAR(80) NOT NULL DEFAULT ''",
            'desfeito_em' => 'DATETIME NULL', 'desfeito_motivo' => "VARCHAR(500) NOT NULL DEFAULT ''"],
        'faturamento_planos' => ['conta_destino' => "VARCHAR(80) NOT NULL DEFAULT ''",
            'categoria' => "VARCHAR(80) NOT NULL DEFAULT ''",
            'cancelado_em' => 'DATETIME NULL', 'cancelado_motivo' => "VARCHAR(500) NOT NULL DEFAULT ''"],
        'faturamento_parcelas' => ['acrescimo' => 'DECIMAL(12,2) NOT NULL DEFAULT 0',
            'baixado_em' => 'DATETIME NULL'],
        'faturamento_holerites' => ['tipo' => "VARCHAR(20) NOT NULL DEFAULT 'mensal'"],
        'faturamento_terceirizados_pagamentos' => ['status' => "VARCHAR(20) NOT NULL DEFAULT 'gerado'",
            'cancelado_motivo' => "VARCHAR(500) NOT NULL DEFAULT ''"],
        // Funcionário vinculado ao usuário da base (1.8.0m): ficha RH
        // 1:1 com o login, sem cadastro duplicado.
        'faturamento_funcionarios' => ['comissao_percentual' => 'DECIMAL(5,2) NOT NULL DEFAULT 0',
            'demissao' => 'DATE NULL'],
        'faturamento_terceirizados' => ['usuarios_id' => 'INT NULL'],
    ];
    foreach ($colunas as $tabela => $defs) {
        $existentes = [];
        if ($res = @$conn->query("SHOW COLUMNS FROM `{$p}{$tabela}`")) {
            while ($row = $res->fetch_assoc()) $existentes[strtolower((string)$row['Field'])] = true;
        }
        foreach ($defs as $col => $def) {
            if (!isset($existentes[strtolower($col)])) {
                @$conn->query("ALTER TABLE `{$p}{$tabela}` ADD COLUMN `{$col}` {$def}");
            }
        }
    }
    // Um usuário = no máximo um funcionário e um terceirizado.
    // Se já houver duplicado antigo, o índice não entra e a rota
    // barra duplicado novo (nada é apagado automaticamente).
    foreach (['faturamento_funcionarios' => 'uq_fat_func_usuario',
              'faturamento_terceirizados' => 'uq_fat_terc_usuario'] as $tabela => $indice) {
        $tem = false;
        if ($res = @$conn->query("SHOW INDEX FROM `{$p}{$tabela}`")) {
            while ($row = $res->fetch_assoc()) {
                if (($row['Key_name'] ?? '') === $indice) $tem = true;
            }
        }
        if (!$tem) @$conn->query("ALTER TABLE `{$p}{$tabela}` ADD UNIQUE KEY `{$indice}` (`usuarios_id`)");
    }
}

/** Comissão do funcionário vinculado (PDV usa no lugar da geral). */
function faturamentoComissaoFuncionario(mysqli|PmBaseDb $conn, string $prefix, int $usuariosId): ?float {
    if ($usuariosId <= 0) return null;
    $p = sanitizeMaposTablePrefix($prefix);
    if (!pdvTabelaExiste($conn, "{$p}faturamento_funcionarios")) return null;
    $row = pdvDbOne($conn, "SELECT comissao_percentual FROM `{$p}faturamento_funcionarios`
        WHERE usuarios_id = ? AND ativo = 1 LIMIT 1", [$usuariosId]);
    if (!$row) return null;
    $pct = (float)($row['comissao_percentual'] ?? 0);
    return $pct > 0 ? min(100.0, $pct) : null;
}

/** Configurações efetivas do Faturamento (central; padrões do manifesto). */
function faturamentoConfig(LocalDbAdapter $db, array $inst, array $ctx): array {
    $padrao = ['forma_padrao' => 'Pix', 'vencimento_dias' => 0,
        'recebido_padrao' => true, 'permitir_cliente_misto' => true,
        'limite_lote' => 50, 'parcelas_padrao' => 1, 'intervalo_parcelas_dias' => 30,
        'relatorios_ativos' => true, 'juros_mes_pct' => 1, 'multa_pct' => 2,
        'pix_chave' => '', 'conta_destino_padrao' => '', 'categoria_padrao' => ''];
    try {
        $slug = (string)($ctx['module_slug'] ?? '') ?: 'mapos-faturamento';
        $row = function_exists('moduleConfigModuleRow') ? moduleConfigModuleRow($db, $slug) : null;
        if ($row) {
            [, $values] = moduleConfigEffective($db, $inst, $row);
            foreach ($padrao as $k => $v) {
                if (array_key_exists($k, (array)$values)) $padrao[$k] = $values[$k];
            }
        }
    } catch (Throwable $e) { /* central ilegível: valem os padrões */ }
    $padrao['recebido_padrao'] = !empty($padrao['recebido_padrao']);
    $padrao['permitir_cliente_misto'] = !empty($padrao['permitir_cliente_misto']);
    $padrao['relatorios_ativos'] = !empty($padrao['relatorios_ativos']);
    $padrao['vencimento_dias'] = max(0, min(365, (int)$padrao['vencimento_dias']));
    $padrao['limite_lote'] = max(1, min(200, (int)$padrao['limite_lote']));
    $padrao['parcelas_padrao'] = max(0, min(12, (int)$padrao['parcelas_padrao']));
    $padrao['intervalo_parcelas_dias'] = max(1, min(365, (int)$padrao['intervalo_parcelas_dias']));
    $padrao['juros_mes_pct'] = max(0, min(30, (float)str_replace(',', '.', (string)$padrao['juros_mes_pct'])));
    $padrao['multa_pct'] = max(0, min(30, (float)str_replace(',', '.', (string)$padrao['multa_pct'])));
    $padrao['pix_chave'] = mb_substr(trim((string)$padrao['pix_chave']), 0, 140);
    $padrao['conta_destino_padrao'] = mb_substr(trim((string)$padrao['conta_destino_padrao']), 0, 80);
    $padrao['categoria_padrao'] = mb_substr(trim((string)$padrao['categoria_padrao']), 0, 80);
    return $padrao;
}

/** Formas do faturamento nativo (OS_FORMAS_PAGAMENTO da base). */
function faturamentoFormas(): array {
    return ['Dinheiro', 'Pix', 'Cartão de Crédito', 'Cartão de Débito',
        'Boleto', 'Depósito', 'Cheque'];
}

function moduleApiFaturamento(LocalDbAdapter $db, array $cfg, array $ctx, string $route, string $method, array $body, array $query): ?array {
    if (!str_starts_with($route, 'faturamento/')) return null;
    $slug = (string)($ctx['module_slug'] ?? '');
    if ($slug !== '' && $slug !== 'mapos-faturamento') {
        return [403, ['code' => 'FORBIDDEN', 'message' => 'Rotas faturamento/* são do módulo Faturamento.']];
    }
    $metodos = [
        'faturamento/config' => ['GET'], 'faturamento/listar' => ['GET'],
        'faturamento/clientes' => ['GET'], 'faturamento/faturar' => ['POST'],
        'faturamento/historico' => ['GET'], 'faturamento/relatorios' => ['GET'],
        'faturamento/parciais' => ['GET'], 'faturamento/parcial_detalhe' => ['GET'],
        'faturamento/parcial_criar' => ['POST'], 'faturamento/parcial_restante' => ['POST'],
        'faturamento/parcial_baixar' => ['POST'],
        'faturamento/financeiro_config' => ['GET', 'POST'],
        // v1.1.0: holerite + terceirizados (só financeiro/admin).
        'faturamento/funcionarios' => ['GET'],
        'faturamento/funcionario_salvar' => ['POST'],
        'faturamento/usuarios_vinculo' => ['GET'],
        'faturamento/funcionario_comissao' => ['GET'],
        'faturamento/holerites' => ['GET'],
        'faturamento/holerite_detalhe' => ['GET'],
        'faturamento/holerite_gerar' => ['POST'],
        'faturamento/holerite_financeiro_gerar' => ['POST'],
        'faturamento/holerite_cancelar' => ['POST'],
        'faturamento/terceirizados' => ['GET'],
        'faturamento/terceirizado_salvar' => ['POST'],
        'faturamento/terceirizado_pagar' => ['POST'],
        'faturamento/terceirizado_pagamentos' => ['GET'],
        'faturamento/terceirizado_financeiro_gerar' => ['POST'],
        // Terceirizado na OS (operar: financeiro/faturar/admin;
        // listar geral e pagar: só financeiro/admin).
        'faturamento/os_terceirizados' => ['GET'],
        'faturamento/os_terceirizado_salvar' => ['POST'],
        'faturamento/os_terceirizado_status' => ['POST'],
        'faturamento/os_terceirizado_pagar' => ['POST'],
        // Essenciais 2026-12-12.
        'faturamento/lote_detalhe' => ['GET'], 'faturamento/lote_desfazer' => ['POST'],
        'faturamento/parcial_prorrogar' => ['POST'],
        'faturamento/parcial_renegociar' => ['POST'],
        'faturamento/parcial_cancelar' => ['POST'],
        'faturamento/parcial_estornar_baixa' => ['POST'],
        'faturamento/vencidos' => ['GET'], 'faturamento/cobranca_registrar' => ['POST'],
        'faturamento/cobrancas' => ['GET'], 'faturamento/recibo' => ['GET'],
        'faturamento/exportar' => ['GET'], 'faturamento/fornecedores' => ['GET'],
        'faturamento/anexo_salvar' => ['POST'], 'faturamento/anexo' => ['GET'],
        'faturamento/holerite_gerar_todos' => ['POST'],
        'faturamento/recorrentes' => ['GET'], 'faturamento/recorrente_salvar' => ['POST'],
        'faturamento/vales' => ['GET'], 'faturamento/vale_registrar' => ['POST'],
        'faturamento/vale_cancelar' => ['POST'],
        'faturamento/terceirizado_cancelar' => ['POST'],
        // 1.8.11m: pagamento + conferência do entregador moram no
        // Financeiro; delegam ao backend de Entregas (cálculo e
        // histórico únicos, sem duplicar).
        'faturamento/entregadores' => ['GET'],
        'faturamento/entregadores/tabela' => ['GET'],
        'faturamento/entregadores/tabela_salvar' => ['POST'],
        'faturamento/entregadores/tabela_excluir' => ['POST'],
        'faturamento/entregadores/listar' => ['GET'],
        'faturamento/entregadores/gerar' => ['POST'],
        'faturamento/entregadores/financeiro_gerar' => ['POST'],
        'faturamento/entregadores/pagamentos' => ['GET'],
        'faturamento/entregadores/acerto' => ['GET'],
        'faturamento/entregadores/acertos' => ['GET'],
        'faturamento/entregadores/acerto_fechar' => ['POST'],
        'faturamento/entregadores/acerto_financeiro' => ['POST'],
        'faturamento/entregadores/vale_gerar' => ['POST'],
        'faturamento/entregadores/vales' => ['GET'],
        'faturamento/entregadores/vale_cancelar' => ['POST'],
        'faturamento/entregadores/vale_responder' => ['POST'],
        'faturamento/entregadores/vale_financeiro' => ['POST'],
    ];
    if (!isset($metodos[$route])) {
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de Faturamento não encontrada.']];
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
    $err = fn(string $msg, int $status = 422) => [$status, ['code' => 'VALIDATION', 'message' => $msg]];
    $config = faturamentoConfig($db, $inst, $ctx);
    $podeVer = inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmFaturamento')
        || inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmFaturamentoFaturar')
        || inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmFaturamentoRelatorios');
    $podeFaturar = inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmFaturamentoFaturar');
    $podeRelatorios = inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmFaturamentoRelatorios');
    // Admin da base passa sempre (id/grupo/cSistema reconferidos no
    // banco, ou usuario_admin já reconferido pelo gate da API).
    $ehAdminBase = $usuarioId === 1
        || !empty($body['usuario_admin']) || !empty($query['usuario_admin'])
        || inventarioUsuarioTemPermissao($conn, $usuarioId, 'cSistema');
    $podeVer = $ehAdminBase || $podeVer;
    $podeFaturar = $ehAdminBase || $podeFaturar;
    $podeRelatorios = $ehAdminBase || $podeRelatorios;
    $podeFinanceiro = $ehAdminBase
        || inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmFaturamentoFinanceiro');
    // Terceirizado na OS: quem opera a OS (pmFaturamentoFaturar) ou
    // o financeiro cria/edita/muda status e lista os da OS aberta
    // (vê o custo porque é quem lança); listar geral (sem os_id) e
    // pagar continuam só financeiro/admin.
    $podeOsTerceirizado = $podeFinanceiro || $podeFaturar;
    // Permissões por ação (essenciais 2026-12-12): baixar/cobrar/
    // estornar/exportar não vêm junto com ver/faturar.
    $podeBaixar = $ehAdminBase || inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmFaturamentoBaixar');
    $podeCobrar = $ehAdminBase || inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmFaturamentoCobrar');
    $podeEstornar = $ehAdminBase || inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmFaturamentoEstornar');
    $podeExportar = $ehAdminBase || inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmFaturamentoExportar');
    $crediarioOk = function_exists('crediarioInstalado') && crediarioInstalado($db, $instId);
    $pedidosOk = pdvTabelaExiste($conn, "{$p}pedidos");

    // ---- helpers locais ----
    $dataValida = function ($v): ?string {
        $v = trim((string)($v ?? ''));
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)) return null;
        return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $v : null;
    };
    $resumoVenda = fn(array $v): array => [
        'tipo' => 'venda', 'id' => (int)$v['id'], 'numero' => 'Venda #' . (int)$v['id'],
        'cliente_id' => isset($v['cliente']['id']) ? (int)$v['cliente']['id'] : null,
        'cliente_nome' => (string)($v['cliente']['nome'] ?? ''),
        'status' => (string)($v['status'] ?? ''), 'data' => $v['data_venda'] ?? null,
        'total' => round((float)($v['total'] ?? 0), 2),
        'faturavel' => empty($v['faturado']) && ($v['status'] ?? '') !== 'Cancelado'
            && round((float)($v['total'] ?? 0), 2) > 0,
    ];
    $resumoOs = fn(array $o): array => [
        'tipo' => 'os', 'id' => (int)$o['id'], 'numero' => 'OS #' . (int)$o['id'],
        'cliente_id' => isset($o['cliente']['id']) ? (int)$o['cliente']['id'] : null,
        'cliente_nome' => (string)($o['cliente']['nome'] ?? ''),
        'status' => (string)($o['status'] ?? ''), 'data' => $o['data_inicial'] ?? null,
        'total' => round((float)($o['total'] ?? 0), 2),
        'faturavel' => empty($o['faturado']) && ($o['etapa'] ?? '') !== 'cancelada'
            && round((float)($o['total'] ?? 0), 2) > 0,
    ];
    $nomesClientes = function (array $ids) use ($db, $cfg, $ctxFull): array {
        $nomes = [];
        foreach (array_unique(array_filter(array_map('intval', $ids))) as $cid) {
            $cache = [];
            $nome = pdvClienteNomeApi($db, $cfg, $ctxFull, $cid, $cache);
            if ($nome) $nomes[$cid] = $nome;
        }
        return $nomes;
    };
    // ---- Essenciais 2026-12-12: helpers ----
    $acrescimo = function (float $valor, ?string $vencimento, ?string $ref = null) use ($config): array {
        $ref = $ref ?: date('Y-m-d');
        $dias = 0;
        if ($vencimento && $vencimento < $ref) {
            $dias = (int)((strtotime($ref) - strtotime($vencimento)) / 86400);
        }
        $multa = $dias > 0 ? round($valor * (float)$config['multa_pct'] / 100, 2) : 0.0;
        $juros = $dias > 0 ? round($valor * (float)$config['juros_mes_pct'] / 100 * $dias / 30, 2) : 0.0;
        return ['dias_atraso' => $dias, 'multa' => $multa, 'juros' => $juros,
            'acrescimo' => round($multa + $juros, 2),
            'total_atualizado' => round($valor + $multa + $juros, 2)];
    };
    $telefoneCliente = function (?int $clienteId) use ($db, $cfg, $ctxFull): string {
        if (!$clienteId) return '';
        $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'clientes/' . $clienteId);
        $d = is_array($r['data']['data'] ?? null) ? $r['data']['data'] : [];
        $tel = trim((string)($d['celular'] ?? '')) ?: trim((string)($d['telefone'] ?? ''));
        return $tel;
    };
    $linkWhatsapp = function (string $telefone, string $mensagem): ?string {
        $digitos = preg_replace('/\D+/', '', $telefone) ?? '';
        if (strlen($digitos) < 10) return null;
        if (strlen($digitos) <= 11) $digitos = '55' . $digitos;
        return 'https://wa.me/' . $digitos . '?text=' . urlencode($mensagem);
    };
    $exportarArquivo = function (string $nomeBase, array $cabecalho, array $linhas, string $formato): array {
        $fmtCel = function ($v): string {
            if (is_float($v) || is_int($v)) return number_format((float)$v, 2, ',', '.');
            return (string)($v ?? '');
        };
        if ($formato === 'xls') {
            $x = fn($v): string => htmlspecialchars((string)$v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
                . '<?mso-application progid="Excel.Sheet"?>' . "\n"
                . '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"'
                . ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"><Worksheet ss:Name="Dados"><Table>';
            $out .= '<Row>' . implode('', array_map(
                fn($c) => '<Cell><Data ss:Type="String">' . $x($c) . '</Data></Cell>', $cabecalho)) . '</Row>';
            foreach ($linhas as $linha) {
                $out .= '<Row>';
                foreach ($linha as $v) {
                    $out .= is_int($v) || is_float($v)
                        ? '<Cell><Data ss:Type="Number">' . $x(number_format((float)$v, 2, '.', '')) . '</Data></Cell>'
                        : '<Cell><Data ss:Type="String">' . $x($v ?? '') . '</Data></Cell>';
                }
                $out .= '</Row>';
            }
            $out .= '</Table></Worksheet></Workbook>';
            return ['nome' => $nomeBase . '.xls',
                'mime' => 'application/vnd.ms-excel; charset=utf-8',
                'conteudo_base64' => base64_encode($out)];
        }
        $out = "\xEF\xBB\xBF" . implode(';', array_map(
            fn($c) => str_replace([';', "\r", "\n"], [',', ' ', ' '], (string)$c), $cabecalho)) . "\r\n";
        foreach ($linhas as $linha) {
            $out .= implode(';', array_map(
                fn($v) => str_replace([';', "\r", "\n"], [',', ' ', ' '], $fmtCel($v)), $linha)) . "\r\n";
        }
        return ['nome' => $nomeBase . '.csv', 'mime' => 'text/csv; charset=utf-8',
            'conteudo_base64' => base64_encode($out)];
    };
    // Operação idempotente por uuid (renegociar/desfazer/gerar todos):
    // true = já feita antes (não repetir o efeito).
    $operacaoRegistrar = function (string $uuid, string $tipo, ?int $ref, string $detalhe)
            use ($conn, $p, $usuarioId): bool {
        if ($uuid === '') return false;
        $ja = pdvDbOne($conn, "SELECT id FROM `{$p}faturamento_operacoes` WHERE uuid = ? LIMIT 1", [$uuid]);
        if ($ja) return true;
        pdvDbExec($conn, "INSERT INTO `{$p}faturamento_operacoes`
            (uuid, tipo, referencia_id, detalhe, usuarios_id) VALUES (?, ?, ?, ?, ?)",
            [$uuid, $tipo, $ref, mb_substr($detalhe, 0, 500), $usuarioId ?: null]);
        return false;
    };

    // ---- Fatura parcial (adiantamento + restante parcelado) ----
    // Plano próprio espelhado (app_faturamento_planos/parcelas) com
    // lançamentos da base gerados pelo Painel (POST lancamentos, um
    // por adiantamento/parcela, forma própria de cada um). O
    // faturamento nativo venda/OS é total e único, por isso o parcial
    // NÃO usa vendas|os/{id}/faturar: gera os lançamentos receita/
    // despesa e o módulo controla saldo/status (aberto, parcial,
    // faturado = lançamentos cobrem o total, quitado = tudo baixado).
    // Nunca acima do total; repetir (mesmo uuid ou mesma origem)
    // devolve o plano existente e só gera o que faltou.
    $formasLanc = ['Dinheiro', 'Pix', 'Boleto', 'Cartão de Crédito', 'Cartão de Débito',
        'Cheque', 'Cheque Pré-datado', 'Depósito', 'Transferência DOC', 'Transferência TED', 'Promissória'];
    $planoResumo = function (array $plano, array $parcelas): array {
        $total = round((float)$plano['total'], 2);
        $pago = 0.0; $programado = 0.0;
        foreach ($parcelas as $pc) {
            if (!empty($pc['lancamento_id'])) $programado += (float)$pc['valor'];
            if (($pc['status'] ?? '') === 'pago') $pago += (float)$pc['valor'];
        }
        $pago = round($pago, 2); $programado = round($programado, 2);
        $status = $pago >= $total - 0.005 ? 'quitado'
            : ($programado >= $total - 0.005 ? 'faturado'
            : ($pago > 0 ? 'parcial' : 'aberto'));
        return ['id' => (int)$plano['id'], 'uuid' => $plano['uuid'],
            'tipo' => $plano['tipo'], 'origem_tipo' => $plano['origem_tipo'],
            'origem_id' => $plano['origem_id'] === null ? null : (int)$plano['origem_id'],
            'numero' => $plano['numero'],
            'cliente_id' => $plano['cliente_id'] === null ? null : (int)$plano['cliente_id'],
            'cliente_nome' => $plano['cliente_nome'],
            'total' => $total, 'pago' => $pago, 'programado' => $programado,
            'saldo_restante' => round(max(0, $total - $pago), 2),
            'nao_programado' => round(max(0, $total - $programado), 2),
            'status' => !empty($plano['cancelado_em']) ? 'cancelado' : $status,
            'forma_adiantamento' => $plano['forma_adiantamento'],
            'forma_restante' => $plano['forma_restante'],
            'parcelas_qtd' => (int)$plano['parcelas_qtd'],
            'vencimento_inicial' => $plano['vencimento_inicial'],
            'intervalo_dias' => (int)$plano['intervalo_dias'],
            'conta_destino' => (string)($plano['conta_destino'] ?? ''),
            'categoria' => (string)($plano['categoria'] ?? ''),
            'cancelado' => !empty($plano['cancelado_em']),
            'usuario_nome' => $plano['usuario_nome'],
            'created_at' => $plano['created_at'],
            'parcelas' => array_map(fn($pc) => [
                'id' => (int)$pc['id'], 'numero_parcela' => (int)$pc['numero_parcela'],
                'rotulo' => (int)$pc['numero_parcela'] === 0 ? 'Adiantamento'
                    : 'Parcela ' . (int)$pc['numero_parcela'],
                'valor' => round((float)$pc['valor'], 2),
                'vencimento' => $pc['vencimento'], 'forma' => $pc['forma'],
                'lancamento_id' => $pc['lancamento_id'] === null ? null : (int)$pc['lancamento_id'],
                'status' => $pc['status'], 'erro' => $pc['erro'] !== '' ? $pc['erro'] : null,
                'acrescimo' => round((float)($pc['acrescimo'] ?? 0), 2),
            ], $parcelas)];
    };
    $planoDetalhe = function (int $planoId) use ($conn, $p, $planoResumo): ?array {
        $plano = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_planos` WHERE id = ? LIMIT 1", [$planoId]);
        if (!$plano) return null;
        $parcelas = pdvDbAll($conn, "SELECT * FROM `{$p}faturamento_parcelas` WHERE plano_id = ? ORDER BY numero_parcela, id", [$planoId]);
        $resumo = $planoResumo($plano, $parcelas);
        if (empty($plano['cancelado_em']) && $resumo['status'] !== $plano['status']) {
            pdvDbExec($conn, "UPDATE `{$p}faturamento_planos` SET status = ? WHERE id = ?", [$resumo['status'], $planoId]);
        }
        return $resumo;
    };
    // Sincroniza parcelas pendentes com a base (baixa feita lá reflete).
    $sincronizarPlano = function (int $planoId) use ($db, $cfg, $ctxFull, $conn, $p): void {
        $pendentes = pdvDbAll($conn, "SELECT * FROM `{$p}faturamento_parcelas`
            WHERE plano_id = ? AND status IN ('pendente','vencido') AND lancamento_id IS NOT NULL", [$planoId]);
        foreach ($pendentes as $pc) {
            $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'lancamentos/' . (int)$pc['lancamento_id']);
            $sit = (string)($r['data']['data']['situacao'] ?? '');
            if ($r['ok'] && in_array($sit, ['pendente', 'pago', 'vencido'], true) && $sit !== $pc['status']) {
                pdvDbExec($conn, "UPDATE `{$p}faturamento_parcelas` SET status = ? WHERE id = ?", [$sit, (int)$pc['id']]);
            }
        }
    };
    // Gera na base os lançamentos ainda não gerados do plano.
    $gerarLancamentosPlano = function (int $planoId) use ($db, $cfg, $ctxFull, $conn, $p): array {
        $plano = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_planos` WHERE id = ? LIMIT 1", [$planoId]);
        $avisos = [];
        if (!$plano) return ['avisos' => ['Plano não encontrado.']];
        $parcelas = pdvDbAll($conn, "SELECT * FROM `{$p}faturamento_parcelas`
            WHERE plano_id = ? AND lancamento_id IS NULL ORDER BY numero_parcela, id", [$planoId]);
        $totalParcelas = (int)pdvDbOne($conn, "SELECT COUNT(*) c FROM `{$p}faturamento_parcelas`
            WHERE plano_id = ? AND numero_parcela > 0", [$planoId])['c'];
        foreach ($parcelas as $pc) {
            $ehAdiantamento = (int)$pc['numero_parcela'] === 0;
            $sufixo = $ehAdiantamento ? ' - Adiantamento'
                : ' - Parcela ' . (int)$pc['numero_parcela'] . '/' . max(1, $totalParcelas);
            $descricao = pmDescricaoLancamento([
                'origem' => 'Faturamento parcial',
                'numero' => (string)$plano['numero'],
                'forma' => (string)$pc['forma'],
                'parcela' => $ehAdiantamento ? 'Adiantamento'
                    : 'Parcela ' . (int)$pc['numero_parcela'] . '/' . max(1, $totalParcelas),
                'operador' => (string)($plano['usuario_nome'] ?? ''),
                'contraparte' => (string)$plano['cliente_nome'],
            ]);
            $payload = ['tipo' => $plano['tipo'], 'descricao' => $descricao,
                'cliente_fornecedor' => mb_substr((string)$plano['cliente_nome'] ?: 'Cliente', 0, 255),
                'valor' => number_format((float)$pc['valor'], 2, '.', ''),
                'data_vencimento' => $pc['vencimento'],
                'forma_pagamento' => $pc['forma'],
                'observacoes' => '[Painel Master · Faturamento parcial] ' . $plano['numero']
                    . $sufixo . ' · plano #' . $planoId
                    . (!empty($plano['conta_destino']) ? ' · conta: ' . $plano['conta_destino'] : '')
                    . (!empty($plano['categoria']) ? ' · categoria: ' . $plano['categoria'] : '') . '.'];
            if (!empty($plano['cliente_id'])) $payload['cliente_id'] = (int)$plano['cliente_id'];
            if (($pc['status'] ?? '') === 'pago') {
                $payload['pago'] = true;
                $payload['data_pagamento'] = $pc['vencimento'];
            }
            $r = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'lancamentos', $payload);
            $criado = $r['data']['data'][0] ?? null;
            if (!$r['ok'] || !is_array($criado) || empty($criado['id'])) {
                $msg = 'Lançamento do ' . mb_strtolower(trim($sufixo, ' -'))
                    . ' ainda não gerado na base (HTTP ' . $r['status'] . '). Repita para retomar sem duplicar.';
                pdvDbExec($conn, "UPDATE `{$p}faturamento_parcelas` SET erro = ? WHERE id = ?",
                    [mb_substr($msg, 0, 500), (int)$pc['id']]);
                $avisos[] = $msg;
                continue;
            }
            $sit = (string)($criado['situacao'] ?? (($pc['status'] ?? '') === 'pago' ? 'pago' : 'pendente'));
            pdvDbExec($conn, "UPDATE `{$p}faturamento_parcelas` SET lancamento_id = ?, status = ?, erro = '' WHERE id = ?",
                [(int)$criado['id'], in_array($sit, ['pendente', 'pago', 'vencido'], true) ? $sit : 'pendente', (int)$pc['id']]);
        }
        return ['avisos' => $avisos];
    };
    // Cria (ou devolve) o plano parcial de uma origem. Retorna
    // ['ok'=>bool,'plano'=>resumo,'avisos'=>[],'erro'=>?string,'ja_existia'=>bool]
    $criarPlanoParcial = function (array $in) use ($db, $cfg, $ctx, $ctxFull, $conn, $p, $config,
            $formasLanc, $dataValida, $planoDetalhe, $gerarLancamentosPlano, $nomesClientes,
            $pedidosOk, $usuarioId, $usuarioNome, $body): array {
        $origemTipo = trim((string)($in['origem_tipo'] ?? ''));
        $origemId = (int)($in['origem_id'] ?? 0);
        $uuid = mb_substr(trim((string)($in['uuid'] ?? '')), 0, 64);
        if ($uuid === '') $uuid = 'parcial-' . bin2hex(random_bytes(8));
        $existente = pdvDbOne($conn, "SELECT id FROM `{$p}faturamento_planos` WHERE uuid = ? LIMIT 1", [$uuid]);
        if ($existente) {
            $g = $gerarLancamentosPlano((int)$existente['id']);
            return ['ok' => true, 'ja_existia' => true, 'avisos' => $g['avisos'],
                'plano' => $planoDetalhe((int)$existente['id'])];
        }
        $tipo = $origemTipo === 'despesa' ? 'despesa' : 'receita';
        $total = 0.0; $clienteId = !empty($in['cliente_id']) ? (int)$in['cliente_id'] : null;
        $clienteNome = mb_substr(trim((string)($in['cliente_nome'] ?? '')), 0, 180);
        $numero = '';
        if (in_array($origemTipo, ['venda', 'os'], true)) {
            if (!$origemId) return ['ok' => false, 'erro' => 'Informe o número da ' . ($origemTipo === 'os' ? 'OS' : 'venda') . '.'];
            $plural = $origemTipo === 'os' ? 'os' : 'vendas';
            $det = maposApiRequest($db, $cfg, $ctxFull, 'GET', "{$plural}/{$origemId}");
            if (!$det['ok']) return ['ok' => false, 'erro' => ($origemTipo === 'os' ? 'OS' : 'Venda') . ' #' . $origemId . ' não lida na base (HTTP ' . $det['status'] . ').'];
            $d = is_array($det['data']['data'] ?? null) ? $det['data']['data'] : [];
            if (!empty($d['faturado'])) return ['ok' => false, 'erro' => ($origemTipo === 'os' ? 'OS' : 'Venda') . ' #' . $origemId . ' já faturada na base; parcial não entra para não duplicar.'];
            $total = round((float)($d['totais']['total'] ?? 0), 2);
            $clienteId = $clienteId ?: (isset($d['cliente']['id']) ? (int)$d['cliente']['id'] : null);
            $clienteNome = $clienteNome !== '' ? $clienteNome : (string)($d['cliente']['nome'] ?? '');
            $numero = ($origemTipo === 'os' ? 'OS Nº ' : 'Venda Nº ') . $origemId;
        } elseif ($origemTipo === 'pedido') {
            if (!$pedidosOk) return ['ok' => false, 'erro' => 'Módulo Pedidos não instalado nesta base.'];
            if (!$origemId) return ['ok' => false, 'erro' => 'Informe o pedido.'];
            ensurePedidosBancadaSchema($conn, $p);
            $ped = pdvDbOne($conn, "SELECT * FROM `{$p}pedidos` WHERE id = ? LIMIT 1", [$origemId]);
            if (!$ped) return ['ok' => false, 'erro' => 'Pedido #' . $origemId . ' não encontrado nesta base.'];
            if (!in_array((string)$ped['tipo'], ['cliente', 'troca_cliente'], true)) {
                return ['ok' => false, 'erro' => 'Pedido de estoque/troca com fornecedor não fatura (é reposição interna).'];
            }
            if (!empty($ped['faturado_em'])) return ['ok' => false, 'erro' => 'Pedido ' . $ped['codigo'] . ' já faturado; parcial não entra para não duplicar.'];
            // Conversão única existente; o plano fica sobre o pedido e
            // a venda gerada é o destino (sem faturar o total nela).
            if (empty($ped['destino_id'])) {
                $conv = moduleApiPedidosBancada($db, $cfg, $ctx, 'pedidos/converter_venda', 'POST',
                    ['pedido_id' => $origemId, 'usuario_id' => $usuarioId,
                     'usuario_nome' => $usuarioNome,
                     'usuario_admin' => !empty($body['usuario_admin'])], []);
                if ((int)$conv[0] >= 400 || empty($conv[1]['venda_id'] ?? $conv[1]['destino_id'] ?? 0)) {
                    return ['ok' => false, 'erro' => mb_substr((string)($conv[1]['message'] ?? 'Falha ao converter o pedido para venda.'), 0, 300)];
                }
                if (!empty($conv[1]['conversao_pendente'])) {
                    return ['ok' => false, 'erro' => 'Conversão do pedido ficou parcial. Repita para retomar no mesmo destino, sem duplicar.'];
                }
                $ped = pdvDbOne($conn, "SELECT * FROM `{$p}pedidos` WHERE id = ? LIMIT 1", [$origemId]);
            }
            $total = round((float)$ped['valor_liquido'], 2);
            $clienteId = $clienteId ?: (!empty($ped['clientes_id']) ? (int)$ped['clientes_id'] : null);
            if ($clienteNome === '' && $clienteId) {
                $nomes = $nomesClientes([$clienteId]);
                $clienteNome = $nomes[$clienteId] ?? '';
            }
            $numero = 'Pedido ' . $ped['codigo'];
        } elseif ($origemTipo === 'despesa') {
            $total = round((float)($in['total'] ?? 0), 2);
            $numero = mb_substr(trim((string)($in['descricao'] ?? '')), 0, 180);
            if ($numero === '') return ['ok' => false, 'erro' => 'Informe a descrição da despesa/conta a pagar.'];
            if ($clienteNome === '') return ['ok' => false, 'erro' => 'Informe o fornecedor da despesa.'];
            $origemId = 0;
        } else {
            return ['ok' => false, 'erro' => 'Origem inválida: use venda, os, pedido ou despesa.'];
        }
        if ($total <= 0) return ['ok' => false, 'erro' => 'Total sem valor para faturar parcial. Lance os itens/valor e tente de novo.'];
        // Mesmo registro já tem plano: devolve o existente (não duplica).
        if ($origemId > 0) {
            $jaPlano = pdvDbOne($conn, "SELECT id FROM `{$p}faturamento_planos`
                WHERE origem_tipo = ? AND origem_id = ? AND cancelado_em IS NULL ORDER BY id LIMIT 1", [$origemTipo, $origemId]);
            if ($jaPlano) {
                $g = $gerarLancamentosPlano((int)$jaPlano['id']);
                return ['ok' => true, 'ja_existia' => true, 'avisos' => $g['avisos'],
                    'plano' => $planoDetalhe((int)$jaPlano['id'])];
            }
        }
        $adiantamento = isset($in['adiantamento_pct'])
            ? round($total * max(0, min(100, (float)$in['adiantamento_pct'])) / 100, 2)
            : round((float)($in['adiantamento'] ?? 0), 2);
        if ($adiantamento < 0 || $adiantamento > $total) {
            return ['ok' => false, 'erro' => 'Adiantamento de R$ ' . number_format($adiantamento, 2, ',', '.')
                . ' acima do total de R$ ' . number_format($total, 2, ',', '.') . '. Nunca acima do total.'];
        }
        $restante = round($total - $adiantamento, 2);
        $parcelasQtd = max(0, min(12, (int)($in['parcelas'] ?? $config['parcelas_padrao'] ?? 1)));
        if ($restante <= 0) $parcelasQtd = 0;
        if ($adiantamento <= 0 && $parcelasQtd === 0) {
            return ['ok' => false, 'erro' => 'Informe o adiantamento ou programe o restante em parcelas.'];
        }
        $formaAdiantamento = trim((string)($in['forma_adiantamento'] ?? 'Pix'));
        $formaRestante = trim((string)($in['forma_restante'] ?? 'Boleto'));
        if (!in_array($formaAdiantamento, $formasLanc, true)) $formaAdiantamento = 'Pix';
        if (!in_array($formaRestante, $formasLanc, true)) $formaRestante = 'Boleto';
        $dataAdiantamento = $dataValida($in['data_adiantamento'] ?? null) ?: date('Y-m-d');
        $vencInicial = $dataValida($in['vencimento_inicial'] ?? null)
            ?: date('Y-m-d', strtotime('+' . max(1, (int)($config['vencimento_dias'] ?? 30)) . ' days'));
        $intervalo = max(1, min(365, (int)($in['intervalo_dias'] ?? $config['intervalo_parcelas_dias'] ?? 30)));
        $contaDestino = mb_substr(trim((string)($in['conta_destino'] ?? $config['conta_destino_padrao'] ?? '')), 0, 80);
        $categoria = mb_substr(trim((string)($in['categoria'] ?? $config['categoria_padrao'] ?? '')), 0, 80);
        $planoId = pdvDbExec($conn, "INSERT INTO `{$p}faturamento_planos`
            (uuid, tipo, origem_tipo, origem_id, numero, cliente_id, cliente_nome, total,
             forma_adiantamento, forma_restante, parcelas_qtd, vencimento_inicial, intervalo_dias,
             status, usuarios_id, usuario_nome, conta_destino, categoria)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'aberto', ?, ?, ?, ?)",
            [$uuid, $tipo, $origemTipo, $origemId ?: null, mb_substr($numero, 0, 180),
             $clienteId, $clienteNome, $total, $formaAdiantamento, $formaRestante,
             $parcelasQtd, $vencInicial, $intervalo, $usuarioId ?: null, $usuarioNome,
             $contaDestino, $categoria]);
        if ($adiantamento > 0) {
            pdvDbExec($conn, "INSERT INTO `{$p}faturamento_parcelas`
                (plano_id, numero_parcela, valor, vencimento, forma, status)
                VALUES (?, 0, ?, ?, ?, 'pago')",
                [$planoId, $adiantamento, $dataAdiantamento, $formaAdiantamento]);
        }
        if ($restante > 0 && $parcelasQtd > 0) {
            $centavos = (int)round($restante * 100);
            $baseParcela = intdiv($centavos, $parcelasQtd);
            for ($i = 1; $i <= $parcelasQtd; $i++) {
                $valorCent = $i === $parcelasQtd
                    ? $centavos - $baseParcela * ($parcelasQtd - 1) : $baseParcela;
                $venc = date('Y-m-d', strtotime($vencInicial . ' +' . (($i - 1) * $intervalo) . ' days'));
                pdvDbExec($conn, "INSERT INTO `{$p}faturamento_parcelas`
                    (plano_id, numero_parcela, valor, vencimento, forma, status)
                    VALUES (?, ?, ?, ?, ?, 'pendente')",
                    [$planoId, $i, $valorCent / 100, $venc, $formaRestante]);
            }
        }
        $g = $gerarLancamentosPlano($planoId);
        return ['ok' => true, 'ja_existia' => false, 'avisos' => $g['avisos'],
            'plano' => $planoDetalhe($planoId)];
    };

    // ---- v1.1.0: holerite de funcionários + terceirizados ----
    // Só financeiro/admin (pmFaturamentoFinanceiro ou cSistema).
    // Cadastro simples no módulo (a base não tem funcionário), sem
    // duplicar usuário: usuarios_id é vínculo opcional validado.
    $dinheiroFat = function ($v): float {
        if (is_int($v) || is_float($v)) return round((float)$v, 2);
        $s = trim(str_replace(['R$', ' '], '', (string)$v));
        if (str_contains($s, ',') && str_contains($s, '.')) $s = str_replace(['.', ','], ['', '.'], $s);
        elseif (str_contains($s, ',')) $s = str_replace(',', '.', $s);
        return is_numeric($s) ? round((float)$s, 2) : 0.0;
    };
    $textoFat = fn($v, int $max): string => mb_substr(trim((string)($v ?? '')), 0, $max);
    // Conta a pagar (despesa) idempotente pelo espelho da linha.
    $lancamentoDespesa = function (string $tabela, int $id, string $descricao,
            string $contraparte, float $valor, string $vencimento, string $forma,
            string $observacoes, bool $pago)
        use ($db, $cfg, $ctxFull, $conn, $p): array {
        $row = pdvDbOne($conn, "SELECT lancamento_id FROM `{$p}{$tabela}` WHERE id = ? LIMIT 1", [$id]);
        if (!empty($row['lancamento_id'])) {
            return ['ok' => true, 'lancamento_id' => (int)$row['lancamento_id'], 'avisos' => []];
        }
        if ($valor <= 0) {
            pdvDbExec($conn, "UPDATE `{$p}{$tabela}` SET financeiro_status = 'sem_lancamento' WHERE id = ?", [$id]);
            return ['ok' => true, 'lancamento_id' => null,
                'avisos' => ['Sem valor líquido: nenhum lançamento gerado.']];
        }
        $payload = ['tipo' => 'despesa', 'descricao' => pmDescricaoLimparChaves($descricao),
            'cliente_fornecedor' => mb_substr($contraparte, 0, 255),
            'valor' => number_format($valor, 2, '.', ''),
            'data_vencimento' => $vencimento, 'parcelas' => 1,
            'forma_pagamento' => $forma, 'observacoes' => $observacoes];
        if ($pago) { $payload['pago'] = true; $payload['data_pagamento'] = date('Y-m-d'); }
        $r = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'lancamentos', $payload);
        $criado = $r['data']['data'][0] ?? null;
        if (!$r['ok'] || !is_array($criado) || empty($criado['id'])) {
            pdvDbExec($conn, "UPDATE `{$p}{$tabela}` SET financeiro_status = 'pendente' WHERE id = ?", [$id]);
            return ['ok' => false, 'lancamento_id' => null,
                'avisos' => ['Conta a pagar ainda não gerada na base (HTTP ' . $r['status']
                    . '). Repita a geração para retomar, sem duplicar.']];
        }
        $sit = (string)($criado['situacao'] ?? ($pago ? 'pago' : 'pendente'));
        pdvDbExec($conn, "UPDATE `{$p}{$tabela}` SET lancamento_id = ?, financeiro_status = ? WHERE id = ?",
            [(int)$criado['id'], in_array($sit, ['pago', 'pendente', 'vencido'], true) ? $sit : 'pendente', $id]);
        return ['ok' => true, 'lancamento_id' => (int)$criado['id'], 'avisos' => []];
    };
    // Funcionário = ficha RH do usuário da base (nome/CPF/contato e
    // grupo de permissão vêm do login; cargo/admissão/salário/comissão
    // ficam na ficha). Sem vínculo só p/ quem não usa o sistema.
    $usuarioVinculo = function (?int $uid) use ($conn): ?array {
        if (!$uid) return null;
        $u = pdvDbOne($conn, "SELECT u.idUsuarios, u.nome, u.email, u.cpf,
                u.telefone, u.celular, u.situacao, u.permissoes_id,
                g.nome AS grupo_nome
            FROM usuarios u LEFT JOIN permissoes g ON g.idPermissao = u.permissoes_id
            WHERE u.idUsuarios = ? LIMIT 1", [$uid]);
        if (!$u) return null;
        return ['id' => (int)$u['idUsuarios'], 'nome' => (string)$u['nome'],
            'email' => (string)$u['email'], 'cpf' => (string)($u['cpf'] ?? ''),
            'telefone' => trim((string)($u['celular'] ?? '')) ?: (string)($u['telefone'] ?? ''),
            'ativo' => !empty($u['situacao']),
            'permissoes_id' => (int)$u['permissoes_id'],
            'grupo_nome' => (string)($u['grupo_nome'] ?? '')];
    };
    $funcionarioOut = function (array $r) use ($usuarioVinculo): array {
        $uid = ($r['usuarios_id'] ?? null) === null ? null : (int)$r['usuarios_id'];
        $usuario = $usuarioVinculo($uid);
        return ['id' => (int)$r['id'],
            'nome' => $usuario['nome'] ?? (string)$r['nome'],
            'cargo' => (string)$r['cargo'],
            'documento' => (string)$r['documento'] !== '' ? (string)$r['documento']
                : (string)($usuario['cpf'] ?? ''),
            'admissao' => $r['admissao'], 'demissao' => $r['demissao'] ?? null,
            'salario_base' => round((float)$r['salario_base'], 2),
            'comissao_percentual' => round((float)($r['comissao_percentual'] ?? 0), 2),
            'chave_pagamento' => (string)$r['chave_pagamento'],
            'usuarios_id' => $uid, 'usuario' => $usuario,
            'ativo' => !empty($r['ativo']), 'observacoes' => (string)$r['observacoes']];
    };
    $holeriteOut = function (array $r) use ($conn, $p): array {
        $itens = pdvDbAll($conn, "SELECT tipo, descricao, valor
            FROM `{$p}faturamento_holerite_itens` WHERE holerite_id = ? ORDER BY tipo DESC, id",
            [(int)$r['id']]);
        foreach ($itens as &$it) $it['valor'] = round((float)$it['valor'], 2);
        unset($it);
        return ['id' => (int)$r['id'], 'codigo' => (string)$r['codigo'], 'uuid' => $r['uuid'],
            'funcionario_id' => (int)$r['funcionario_id'],
            'funcionario_nome' => (string)$r['funcionario_nome'],
            'cargo' => (string)$r['cargo'], 'competencia' => (string)$r['competencia'],
            'inicio' => $r['inicio'], 'fim' => $r['fim'],
            'total_proventos' => round((float)$r['total_proventos'], 2),
            'total_descontos' => round((float)$r['total_descontos'], 2),
            'liquido' => round((float)$r['liquido'], 2),
            'forma_pagamento' => (string)$r['forma_pagamento'],
            'vencimento' => $r['vencimento'],
            'lancamento_id' => $r['lancamento_id'] === null ? null : (int)$r['lancamento_id'],
            'financeiro_status' => (string)$r['financeiro_status'],
            'status' => (string)$r['status'], 'tipo' => (string)($r['tipo'] ?? 'mensal'),
            'observacoes' => (string)($r['observacoes'] ?? ''),
            'usuario_nome' => (string)$r['usuario_nome'],
            'created_at' => $r['created_at'], 'itens' => $itens];
    };
    $terceirizadoOut = function (array $r) use ($usuarioVinculo): array {
        $uid = ($r['usuarios_id'] ?? null) === null ? null : (int)$r['usuarios_id'];
        $usuario = $usuarioVinculo($uid);
        return ['id' => (int)$r['id'],
            'nome' => $usuario['nome'] ?? (string)$r['nome'],
            'documento' => (string)$r['documento'] !== '' ? (string)$r['documento']
                : (string)($usuario['cpf'] ?? ''),
            'servico' => (string)$r['servico'],
            'chave_pagamento' => (string)$r['chave_pagamento'],
            'usuarios_id' => $uid, 'usuario' => $usuario,
            'ativo' => !empty($r['ativo']), 'observacoes' => (string)$r['observacoes']];
    };
    $pagTerceirizadoOut = fn(array $r): array => [
        'id' => (int)$r['id'], 'codigo' => (string)$r['codigo'], 'uuid' => $r['uuid'],
        'terceirizado_id' => (int)$r['terceirizado_id'],
        'terceirizado_nome' => (string)$r['terceirizado_nome'],
        'descricao' => (string)$r['descricao'],
        'inicio' => $r['inicio'], 'fim' => $r['fim'],
        'valor' => round((float)$r['valor'], 2),
        'forma_pagamento' => (string)$r['forma_pagamento'],
        'vencimento' => $r['vencimento'],
        'lancamento_id' => $r['lancamento_id'] === null ? null : (int)$r['lancamento_id'],
        'financeiro_status' => (string)$r['financeiro_status'],
        'status' => (string)($r['status'] ?? 'gerado'),
        'observacoes' => (string)($r['observacoes'] ?? ''),
        'usuario_nome' => (string)$r['usuario_nome'], 'created_at' => $r['created_at']];
    $osTerceirizadoOut = fn(array $r): array => [
        'id' => (int)$r['id'], 'uuid' => (string)$r['uuid'],
        'os_id' => (int)$r['os_id'],
        'cliente_id' => $r['cliente_id'] === null ? null : (int)$r['cliente_id'],
        'cliente_nome' => (string)$r['cliente_nome'],
        'terceirizado_id' => $r['terceirizado_id'] === null ? null : (int)$r['terceirizado_id'],
        'terceirizado_nome' => (string)$r['terceirizado_nome'],
        'servico' => (string)$r['servico'],
        'valor_custo' => round((float)$r['valor_custo'], 2),
        'valor_cobrado' => round((float)$r['valor_cobrado'], 2),
        'margem' => round((float)$r['valor_cobrado'] - (float)$r['valor_custo'], 2),
        'status' => (string)$r['status'], 'prazo' => $r['prazo'],
        'observacoes' => (string)($r['observacoes'] ?? ''),
        'concluida_em' => $r['concluida_em'] ?? null,
        'cancelada_em' => $r['cancelada_em'] ?? null,
        'cancelado_motivo' => (string)($r['cancelado_motivo'] ?? ''),
        'pagamento_id' => $r['pagamento_id'] === null ? null : (int)$r['pagamento_id'],
        'pago' => !empty($r['pagamento_id']),
        'usuarios_id' => $r['usuarios_id'] === null ? null : (int)$r['usuarios_id'],
        'usuario_nome' => (string)$r['usuario_nome'],
        'atualizado_usuarios_id' => ($r['atualizado_usuarios_id'] ?? null) === null
            ? null : (int)$r['atualizado_usuarios_id'],
        'atualizado_usuario_nome' => (string)($r['atualizado_usuario_nome'] ?? ''),
        'created_at' => $r['created_at'], 'updated_at' => $r['updated_at']];
    $sincronizarFinanceiro = function (string $tabela, array $rows)
        use ($db, $cfg, $ctxFull, $conn, $p): array {
        foreach ($rows as &$r) {
            if (!empty($r['lancamento_id'])
                && in_array((string)$r['financeiro_status'], ['pendente', 'vencido'], true)) {
                $lr = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'lancamentos/' . (int)$r['lancamento_id']);
                $sit = (string)($lr['data']['data']['situacao'] ?? '');
                if ($lr['ok'] && in_array($sit, ['pendente', 'pago', 'vencido'], true)
                    && $sit !== $r['financeiro_status']) {
                    pdvDbExec($conn, "UPDATE `{$p}{$tabela}` SET financeiro_status = ? WHERE id = ?",
                        [$sit, (int)$r['id']]);
                    $r['financeiro_status'] = $sit;
                }
            }
        }
        unset($r);
        return $rows;
    };

    // Gera 1 holerite (mensal/férias/13º) idempotente por
    // funcionário+competência+tipo (e uuid). Vales abertos da
    // competência entram como desconto quando $incluirVales.
    $gerarHolerite = function (array $func, string $competencia, string $tipo, array $itens,
            string $forma, string $vencimento, bool $pago, string $obsExtra, string $uuid,
            bool $incluirVales)
        use ($conn, $p, $lancamentoDespesa, $holeriteOut, $usuarioId, $usuarioNome, $config, $formasLanc): array {
        if ($uuid !== '') {
            $ja = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_holerites` WHERE uuid = ? LIMIT 1", [$uuid]);
            if ($ja) return ['ok' => true, 'ja_existia' => true, 'holerite' => $holeriteOut($ja),
                'avisos' => ['Este holerite já estava gerado: nada foi duplicado.']];
        }
        $existente = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_holerites`
            WHERE funcionario_id = ? AND competencia = ? AND tipo = ? AND status <> 'cancelado' LIMIT 1",
            [(int)$func['id'], $competencia, $tipo]);
        if ($existente) {
            return ['ok' => true, 'ja_existia' => true, 'holerite' => $holeriteOut($existente),
                'avisos' => ['Já existe holerite (' . $tipo . ') de ' . $func['nome'] . ' em '
                    . $competencia . ' (' . $existente['codigo'] . '): nada foi duplicado.']];
        }
        $vales = [];
        if ($incluirVales) {
            $vales = pdvDbAll($conn, "SELECT * FROM `{$p}faturamento_vales`
                WHERE funcionario_id = ? AND competencia = ? AND status = 'aberto' ORDER BY id",
                [(int)$func['id'], $competencia]);
            foreach ($vales as $vale) {
                $itens[] = ['tipo' => 'desconto',
                    'descricao' => 'Vale/adiantamento ' . $vale['codigo'],
                    'valor' => round((float)$vale['valor'], 2), 'vale_id' => (int)$vale['id']];
            }
        }
        $totalProv = 0.0; $totalDesc = 0.0;
        foreach ($itens as $it) {
            if ($it['tipo'] === 'provento') $totalProv = round($totalProv + $it['valor'], 2);
            else $totalDesc = round($totalDesc + $it['valor'], 2);
        }
        if (!$itens || $totalProv <= 0) {
            return ['ok' => false, 'erro' => 'Informe ao menos um provento (ex.: salário base) com valor.'];
        }
        $liquido = round($totalProv - $totalDesc, 2);
        if ($liquido < 0) return ['ok' => false, 'erro' => 'Descontos acima dos proventos: líquido negativo não gera holerite.'];
        if (!in_array($forma, $formasLanc, true)) $forma = 'Pix';
        $inicio = $competencia . '-01';
        $fim = date('Y-m-t', strtotime($inicio));
        $linhasObs = [];
        foreach ($itens as $it) {
            $linhasObs[] = ($it['tipo'] === 'provento' ? '+' : '-')
                . ' ' . $it['descricao'] . ' R$ ' . number_format($it['valor'], 2, ',', '.');
        }
        $rotuloTipo = ['mensal' => 'Holerite', 'ferias' => 'Férias',
            'decimo_terceiro' => '13º salário'][$tipo] ?? 'Holerite';
        $obs = '[Painel Master · Faturamento · ' . $rotuloTipo . '] Funcionário: ' . $func['nome']
            . ($func['cargo'] !== '' ? ' (' . $func['cargo'] . ')' : '')
            . ' · Competência: ' . $competencia
            . ' · ' . implode(' · ', $linhasObs)
            . ' · Líquido: R$ ' . number_format($liquido, 2, ',', '.')
            . ($obsExtra !== '' ? ' · ' . $obsExtra : '');
        $hid = pdvDbExec($conn, "INSERT INTO `{$p}faturamento_holerites`
            (uuid, funcionario_id, funcionario_nome, cargo, competencia, inicio, fim,
             total_proventos, total_descontos, liquido, forma_pagamento, vencimento,
             observacoes, usuarios_id, usuario_nome, tipo)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
            [$uuid !== '' ? $uuid : null, (int)$func['id'], (string)$func['nome'],
             (string)$func['cargo'], $competencia, $inicio, $fim,
             $totalProv, $totalDesc, $liquido, $forma, $vencimento, $obs,
             $usuarioId ?: null, $usuarioNome, $tipo]);
        $codigo = 'HOL-' . str_pad((string)$hid, 6, '0', STR_PAD_LEFT);
        pdvDbExec($conn, "UPDATE `{$p}faturamento_holerites` SET codigo = ? WHERE id = ?", [$codigo, $hid]);
        foreach ($itens as $it) {
            pdvDbExec($conn, "INSERT INTO `{$p}faturamento_holerite_itens`
                (holerite_id, tipo, descricao, valor) VALUES (?,?,?,?)",
                [$hid, $it['tipo'], $it['descricao'], $it['valor']]);
            if (!empty($it['vale_id'])) {
                pdvDbExec($conn, "UPDATE `{$p}faturamento_vales`
                    SET status = 'descontado', holerite_id = ? WHERE id = ? AND status = 'aberto'",
                    [$hid, (int)$it['vale_id']]);
            }
        }
        $g = $lancamentoDespesa('faturamento_holerites', $hid,
            pmDescricaoLancamento(['origem' => $rotuloTipo, 'numero' => $codigo, 'forma' => $forma,
                'periodo' => 'Competência ' . $competencia, 'operador' => $usuarioNome,
                'contraparte' => (string)$func['nome']]),
            (string)$func['nome'], $liquido, $vencimento, $forma, $obs, $pago);
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_holerites` WHERE id = ? LIMIT 1", [$hid]);
        return ['ok' => true, 'ja_existia' => false, 'holerite' => $holeriteOut($row),
            'avisos' => $g['avisos']];
    };
    $itensRecorrentes = function (array $func) use ($conn, $p): array {
        $itens = [];
        if ((float)$func['salario_base'] > 0) {
            $itens[] = ['tipo' => 'provento', 'descricao' => 'Salário base',
                'valor' => round((float)$func['salario_base'], 2)];
        }
        foreach (pdvDbAll($conn, "SELECT * FROM `{$p}faturamento_recorrentes`
                WHERE funcionario_id = ? AND ativo = 1 ORDER BY tipo DESC, id", [(int)$func['id']]) as $rec) {
            $itens[] = ['tipo' => (string)$rec['tipo'], 'descricao' => (string)$rec['descricao'],
                'valor' => round((float)$rec['valor'], 2)];
        }
        return $itens;
    };

    try {
    ensureFaturamentoSchema($conn, $p);
    // Entregadores no Financeiro: só quem tem o financeiro; exige
    // Entregas ativo na base e delega (permissão reconferida lá).
    if (str_starts_with($route, 'faturamento/entregadores')) {
        if (!$podeFinanceiro) {
            return $err('Sem permissão para o Financeiro (pmFaturamentoFinanceiro). Peça a um administrador.', 403);
        }
        $stEnt = $db->prepare("SELECT d.id FROM ext_module_deployments d
            JOIN ext_modules m ON m.id = d.module_id
            WHERE d.installation_id = ? AND d.status = 'active'
              AND m.slug IN ('mapos-entregas','mapos-entregas-delivery','mapos-delivery')
            LIMIT 1");
        $stEnt->bind_param('i', $instId);
        $stEnt->execute();
        $entregasAtivo = (bool)$stEnt->get_result()->fetch_assoc();
        $stEnt->close();
        if (!$entregasAtivo) {
            return [403, ['code' => 'FORBIDDEN',
                'message' => 'Entregas e Delivery não está ativo nesta base: pagamento de entregador precisa dele.']];
        }
        $mapaEntregadores = [
            'faturamento/entregadores' => 'entregas/entregadores',
            'faturamento/entregadores/tabela' => 'entregas/pagamento/tabela',
            'faturamento/entregadores/tabela_salvar' => 'entregas/pagamento/tabela_salvar',
            'faturamento/entregadores/tabela_excluir' => 'entregas/pagamento/tabela_excluir',
            'faturamento/entregadores/listar' => 'entregas/pagamento/listar',
            'faturamento/entregadores/gerar' => 'entregas/pagamento/gerar',
            'faturamento/entregadores/financeiro_gerar' => 'entregas/pagamento/financeiro_gerar',
            'faturamento/entregadores/pagamentos' => 'entregas/pagamentos',
            'faturamento/entregadores/acerto' => 'entregas/acerto',
            'faturamento/entregadores/acertos' => 'entregas/acertos',
            'faturamento/entregadores/acerto_fechar' => 'entregas/acerto/fechar',
            'faturamento/entregadores/acerto_financeiro' => 'entregas/acerto/financeiro_gerar',
            'faturamento/entregadores/vale_gerar' => 'entregas/pagamento/vale_gerar',
            'faturamento/entregadores/vales' => 'entregas/pagamento/vales',
            'faturamento/entregadores/vale_cancelar' => 'entregas/pagamento/vale_cancelar',
            'faturamento/entregadores/vale_responder' => 'entregas/pagamento/vale_responder',
            'faturamento/entregadores/vale_financeiro' => 'entregas/pagamento/vale_financeiro_gerar',
        ];
        $ctxEntregas = array_merge($ctx, ['module_slug' => 'mapos-entregas']);
        return moduleApiEntregas($db, $cfg, $ctxEntregas,
            $mapaEntregadores[$route], $method, $body, $query)
            ?? [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de entregadores não encontrada.']];
    }
    switch ($route) {
    case 'faturamento/config': {
        if (!$podeVer) return $err('Sem permissão para Faturamento (pmFaturamento). Peça a um administrador para liberar no grupo do usuário.', 403);
        $statusOs = [];
        $rOp = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'os/opcoes');
        if ($rOp['ok']) {
            foreach ((array)($rOp['data']['data']['status'] ?? []) as $s) {
                $nome = trim((string)($s['nome'] ?? ''));
                if ($nome !== '') $statusOs[] = $nome;
            }
        }
        return [200, ['config' => $config, 'formas' => faturamentoFormas(),
            'crediario_disponivel' => $crediarioOk, 'pedidos_disponivel' => $pedidosOk,
            'status' => [
                'venda' => ['Orçamento', 'Negociação', 'Aberto', 'Aprovado'],
                'os' => $statusOs,
                'pedido' => ['Aberto', 'Aprovado', 'Importado'],
            ],
            'usuario' => ['id' => $usuarioId, 'nome' => $usuarioNome,
                'pode_ver' => $podeVer, 'pode_faturar' => $podeFaturar,
                'pode_relatorios' => $podeRelatorios,
                'pode_baixar' => $podeBaixar, 'pode_cobrar' => $podeCobrar,
                'pode_estornar' => $podeEstornar, 'pode_exportar' => $podeExportar,
                'pode_financeiro' => $podeFinanceiro]],
            'contas_destino' => array_values(array_filter(array_unique(array_merge(
                [$config['conta_destino_padrao']],
                array_column(pdvDbAll($conn, "SELECT DISTINCT conta_destino FROM `{$p}faturamento_planos`
                    WHERE conta_destino <> '' ORDER BY conta_destino LIMIT 50"), 'conta_destino'),
                array_column(pdvDbAll($conn, "SELECT DISTINCT conta_destino FROM `{$p}faturamento_lotes`
                    WHERE conta_destino <> '' ORDER BY conta_destino LIMIT 50"), 'conta_destino'))))),
            'categorias' => array_values(array_filter(array_unique(array_merge(
                [$config['categoria_padrao']],
                array_column(pdvDbAll($conn, "SELECT DISTINCT categoria FROM `{$p}faturamento_planos`
                    WHERE categoria <> '' ORDER BY categoria LIMIT 50"), 'categoria'),
                array_column(pdvDbAll($conn, "SELECT DISTINCT categoria FROM `{$p}faturamento_lotes`
                    WHERE categoria <> '' ORDER BY categoria LIMIT 50"), 'categoria')))))];
    }
    case 'faturamento/clientes': {
        if (!$podeVer) return $err('Sem permissão para Faturamento (pmFaturamento).', 403);
        $busca = trim((string)($query['busca'] ?? ''));
        if (mb_strlen($busca) < 2) return [200, ['clientes' => [], 'busca' => $busca]];
        $r = maposApiRequest($db, $cfg, $ctxFull, 'GET',
            'clientes?pagina=1&por_pagina=10&busca=' . urlencode($busca));
        if (!$r['ok']) return [502, ['code' => 'MAPOS_API_ERROR', 'message' => 'Falha ao buscar clientes na base (HTTP ' . $r['status'] . ').']];
        $lista = is_array($r['data']['data'] ?? null) ? $r['data']['data'] : [];
        if ($crediarioOk) {
            try {
                ensureCrediarioSchema($conn, $p);
                $lista = crediarioEnriquecerClientes($conn, $p, crediarioConfig($db, $inst), $lista);
            } catch (Throwable $e) { /* termômetro é acessório */ }
        }
        $clientes = [];
        foreach ($lista as $c) {
            $clientes[] = ['id' => (int)($c['id'] ?? 0), 'nome' => (string)($c['nome'] ?? ''),
                'documento' => (string)($c['documento'] ?? ''),
                'telefone' => (string)($c['celular'] ?? '') !== '' ? (string)$c['celular'] : (string)($c['telefone'] ?? ''),
                'termometro' => $c['crediario']['termometro'] ?? null];
        }
        return [200, ['clientes' => $clientes, 'busca' => $busca]];
    }
    case 'faturamento/listar': {
        if (!$podeVer) return $err('Sem permissão para Faturamento (pmFaturamento).', 403);
        $tipo = trim((string)($query['tipo'] ?? 'venda'));
        if (!in_array($tipo, ['venda', 'os', 'pedido'], true)) return $err('Tipo inválido: use venda, os ou pedido.');
        $limite = max(1, min(200, (int)($query['limite'] ?? 10)));
        $busca = mb_substr(trim((string)($query['busca'] ?? '')), 0, 100);
        $clienteId = (int)($query['cliente_id'] ?? 0);
        $status = mb_substr(trim((string)($query['status'] ?? '')), 0, 60);
        $de = $dataValida($query['de'] ?? null);
        $ate = $dataValida($query['ate'] ?? null);
        $itens = []; $ocultos = 0; $temMais = false;
        $comPlano = [];
        foreach (pdvDbAll($conn, "SELECT origem_id FROM `{$p}faturamento_planos`
                WHERE origem_tipo = ? AND origem_id IS NOT NULL", [$tipo]) as $rp) {
            $comPlano[(int)$rp['origem_id']] = true;
        }

        if ($tipo === 'pedido') {
            if (!$pedidosOk) {
                return [200, ['tipo' => $tipo, 'itens' => [], 'tem_mais' => false,
                    'avisos' => ['Módulo Pedidos não instalado nesta base: pedidos não entram no lote.']]];
            }
            ensurePedidosBancadaSchema($conn, $p);
            $where = ["tipo IN ('cliente','troca_cliente')", 'faturado_em IS NULL',
                "(status IN ('Aberto','Aprovado') OR (status = 'Importado' AND destino_id IS NOT NULL))",
                'valor_liquido > 0'];
            $params = [];
            if ($status !== '') { $where[] = 'status = ?'; $params[] = $status; }
            if ($clienteId) { $where[] = 'clientes_id = ?'; $params[] = $clienteId; }
            if ($de) { $where[] = 'DATE(created_at) >= ?'; $params[] = $de; }
            if ($ate) { $where[] = 'DATE(created_at) <= ?'; $params[] = $ate; }
            if ($busca !== '') {
                $where[] = '(codigo LIKE ? OR id = ?)';
                $params[] = '%' . $busca . '%'; $params[] = ctype_digit($busca) ? (int)$busca : 0;
            }
            $rows = pdvDbAll($conn, "SELECT * FROM `{$p}pedidos` WHERE " . implode(' AND ', $where)
                . ' ORDER BY id DESC LIMIT ' . ($limite + 1), $params);
            $rows = array_values(array_filter($rows, fn($r) => empty($comPlano[(int)$r['id']])));
            $temMais = count($rows) > $limite;
            $rows = array_slice($rows, 0, $limite);
            $nomes = $nomesClientes(array_column($rows, 'clientes_id'));
            foreach ($rows as $r) {
                $itens[] = ['tipo' => 'pedido', 'id' => (int)$r['id'],
                    'numero' => (string)($r['codigo'] ?: ('Pedido #' . (int)$r['id'])),
                    'cliente_id' => !empty($r['clientes_id']) ? (int)$r['clientes_id'] : null,
                    'cliente_nome' => $nomes[(int)($r['clientes_id'] ?? 0)] ?? '',
                    'status' => (string)$r['status'],
                    'data' => substr((string)$r['created_at'], 0, 10),
                    'total' => round((float)$r['valor_liquido'], 2), 'faturavel' => true,
                    'destino' => !empty($r['destino_id'])
                        ? ['tipo' => (string)$r['destino_tipo'], 'id' => (int)$r['destino_id']] : null];
            }
            $agrupado = [];
            foreach ($itens as $itA) {
                $chaveA = (string)($itA['cliente_id'] ?? 0) . '|' . $itA['cliente_nome'];
                $agrupado[$chaveA] ??= ['cliente_id' => $itA['cliente_id'],
                    'cliente_nome' => $itA['cliente_nome'], 'quantidade' => 0, 'total' => 0.0];
                $agrupado[$chaveA]['quantidade']++;
                $agrupado[$chaveA]['total'] = round($agrupado[$chaveA]['total'] + $itA['total'], 2);
            }
            return [200, ['tipo' => $tipo, 'itens' => $itens, 'tem_mais' => $temMais,
                'agrupado_por_cliente' => array_values($agrupado), 'avisos' => []]];
        }

        // Venda/OS pela APIv2, paginando até juntar o limite de
        // faturáveis (já faturados/cancelados/sem valor ficam fora).
        $plural = $tipo === 'os' ? 'os' : 'vendas';
        $pagina = 1;
        while (count($itens) < $limite && $pagina <= 10) {
            $qs = ['pagina' => $pagina, 'por_pagina' => 50];
            if ($busca !== '') $qs['busca'] = $busca;
            if ($clienteId) $qs['cliente_id'] = $clienteId;
            if ($de) $qs['de'] = $de;
            if ($ate) $qs['ate'] = $ate;
            if ($tipo === 'venda') $qs['status'] = $status !== '' ? $status : 'abertas';
            elseif ($status !== '') $qs['status'] = $status;
            $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', $plural . '?' . http_build_query($qs));
            if (!$r['ok']) {
                return [502, ['code' => 'MAPOS_API_ERROR',
                    'message' => 'Falha ao listar ' . ($tipo === 'os' ? 'OS' : 'vendas') . ' na base (HTTP ' . $r['status'] . ').']];
            }
            $lista = is_array($r['data']['data'] ?? null) ? $r['data']['data'] : [];
            if (!$lista) break;
            foreach ($lista as $row) {
                $resumo = $tipo === 'os' ? $resumoOs($row) : $resumoVenda($row);
                if (!$resumo['faturavel'] || !empty($comPlano[$resumo['id']])) { $ocultos++; continue; }
                if (count($itens) < $limite) $itens[] = $resumo;
                else $temMais = true;
            }
            if (count($lista) < 50) break;
            $pagina++;
        }
        $avisos = $ocultos > 0
            ? [$ocultos . ' registro(s) já faturado(s), cancelado(s) ou sem valor ficaram fora da lista.'] : [];
        $agrupado = [];
        foreach ($itens as $itA) {
            $chaveA = (string)($itA['cliente_id'] ?? 0) . '|' . $itA['cliente_nome'];
            $agrupado[$chaveA] ??= ['cliente_id' => $itA['cliente_id'],
                'cliente_nome' => $itA['cliente_nome'], 'quantidade' => 0, 'total' => 0.0];
            $agrupado[$chaveA]['quantidade']++;
            $agrupado[$chaveA]['total'] = round($agrupado[$chaveA]['total'] + $itA['total'], 2);
        }
        return [200, ['tipo' => $tipo, 'itens' => $itens, 'tem_mais' => $temMais,
            'agrupado_por_cliente' => array_values($agrupado), 'avisos' => $avisos]];
    }
    case 'faturamento/historico': {
        if (!$podeVer) return $err('Sem permissão para Faturamento (pmFaturamento).', 403);
        $limite = max(1, min(50, (int)($query['limite'] ?? 10)));
        $lotes = pdvDbAll($conn, "SELECT * FROM `{$p}faturamento_lotes` ORDER BY id DESC LIMIT {$limite}");
        foreach ($lotes as &$l) {
            foreach (['id', 'qtd_itens', 'qtd_sucesso', 'qtd_erro', 'qtd_ja_faturado', 'usuarios_id'] as $k) {
                $l[$k] = $l[$k] === null ? null : (int)$l[$k];
            }
            $l['total'] = round((float)$l['total'], 2);
            $l['recebido'] = !empty($l['recebido']);
            unset($l['uuid']);
        }
        unset($l);
        return [200, ['lotes' => $lotes]];
    }
    case 'faturamento/usuarios_vinculo': {
        // Usuários da base p/ vincular funcionário/terceirizado e
        // grupos de permissão (só financeiro/admin; sem senha).
        if (!$podeFinanceiro) return $err('Usuários p/ vínculo exigem financeiro (pmFaturamentoFinanceiro) ou administrador.', 403);
        $busca = $textoFat($query['busca'] ?? '', 100);
        $where = $busca !== '' ? 'WHERE (u.nome LIKE ? OR u.email LIKE ?)' : '';
        $params = $busca !== '' ? ['%' . $busca . '%', '%' . $busca . '%'] : [];
        $rows = pdvDbAll($conn, "SELECT u.idUsuarios, u.nome, u.email, u.cpf,
                u.telefone, u.celular, u.situacao, u.permissoes_id,
                g.nome AS grupo_nome,
                f.id AS funcionario_id, t.id AS terceirizado_id
            FROM usuarios u
            LEFT JOIN permissoes g ON g.idPermissao = u.permissoes_id
            LEFT JOIN `{$p}faturamento_funcionarios` f ON f.usuarios_id = u.idUsuarios
            LEFT JOIN `{$p}faturamento_terceirizados` t ON t.usuarios_id = u.idUsuarios
            {$where} ORDER BY u.situacao DESC, u.nome LIMIT 200", $params);
        $usuarios = array_map(fn(array $u): array => [
            'id' => (int)$u['idUsuarios'], 'nome' => (string)$u['nome'],
            'email' => (string)$u['email'], 'cpf' => (string)($u['cpf'] ?? ''),
            'telefone' => trim((string)($u['celular'] ?? ''))
                ?: (string)($u['telefone'] ?? ''),
            'ativo' => !empty($u['situacao']),
            'permissoes_id' => (int)$u['permissoes_id'],
            'grupo_nome' => (string)($u['grupo_nome'] ?? ''),
            'funcionario_id' => $u['funcionario_id'] === null ? null : (int)$u['funcionario_id'],
            'terceirizado_id' => $u['terceirizado_id'] === null ? null : (int)$u['terceirizado_id'],
        ], $rows);
        $grupos = array_map(fn(array $g): array => [
            'id' => (int)$g['idPermissao'], 'nome' => (string)$g['nome']],
            pdvDbAll($conn, "SELECT idPermissao, nome FROM permissoes ORDER BY nome"));
        return [200, ['usuarios' => $usuarios, 'grupos' => $grupos,
            'pode_alterar_grupo' => $ehAdminBase]];
    }
    case 'faturamento/funcionarios': {
        if (!$podeFinanceiro) return $err('Funcionários/holerite exigem financeiro (pmFaturamentoFinanceiro) ou administrador.', 403);
        $busca = $textoFat($query['busca'] ?? '', 100);
        $rows = $busca !== ''
            ? pdvDbAll($conn, "SELECT f.* FROM `{$p}faturamento_funcionarios` f
                LEFT JOIN usuarios u ON u.idUsuarios = f.usuarios_id
                WHERE f.nome LIKE ? OR u.nome LIKE ? OR f.cargo LIKE ?
                ORDER BY f.ativo DESC, f.nome LIMIT 100",
                ['%' . $busca . '%', '%' . $busca . '%', '%' . $busca . '%'])
            : pdvDbAll($conn, "SELECT * FROM `{$p}faturamento_funcionarios`
                ORDER BY ativo DESC, nome LIMIT 100");
        return [200, ['funcionarios' => array_map($funcionarioOut, $rows)]];
    }
    case 'faturamento/funcionario_salvar': {
        if (!$podeFinanceiro) return $err('Funcionários/holerite exigem financeiro (pmFaturamentoFinanceiro) ou administrador.', 403);
        $fid = (int)($body['id'] ?? 0);
        $atual = $fid ? pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_funcionarios` WHERE id = ? LIMIT 1", [$fid]) : null;
        if ($fid && !$atual) return $err('Funcionário não encontrado.', 404);
        $usuariosId = array_key_exists('usuarios_id', $body)
            ? ((int)$body['usuarios_id'] ?: null) : ($atual['usuarios_id'] ?? null);
        $usuario = null;
        if ($usuariosId) {
            $usuario = $usuarioVinculo((int)$usuariosId);
            if (!$usuario) return $err('Usuário da base #' . $usuariosId . ' não encontrado p/ vincular.');
            $outro = pdvDbOne($conn, "SELECT id, nome FROM `{$p}faturamento_funcionarios`
                WHERE usuarios_id = ? AND id <> ? LIMIT 1", [$usuariosId, $fid]);
            if ($outro) return $err('Este usuário já é o funcionário "' . $outro['nome']
                . '" (#' . (int)$outro['id'] . '): edite aquela ficha, sem duplicar.', 409);
            $terc = pdvDbOne($conn, "SELECT id, nome FROM `{$p}faturamento_terceirizados`
                WHERE usuarios_id = ? AND ativo = 1 LIMIT 1", [$usuariosId]);
            if ($terc) return $err('Este usuário está como terceirizado ativo ("' . $terc['nome']
                . '"): inative o terceirizado antes de virar funcionário.', 409);
        }
        // Vinculado: nome/documento vêm do usuário (sem duplicar).
        $nome = $usuario['nome'] ?? (array_key_exists('nome', $body)
            ? $textoFat($body['nome'], 160) : (string)($atual['nome'] ?? ''));
        if ($nome === '') return $err('Vincule um usuário do sistema ou informe o nome do funcionário.');
        $campo = fn(string $k, int $max) => array_key_exists($k, $body)
            ? $textoFat($body[$k], $max) : (string)($atual[$k] ?? '');
        $documento = $usuario && $campo('documento', 30) === ''
            ? (string)$usuario['cpf'] : $campo('documento', 30);
        $admissao = array_key_exists('admissao', $body)
            ? $dataValida($body['admissao'] ?? null) : ($atual['admissao'] ?? null);
        $demissao = array_key_exists('demissao', $body)
            ? $dataValida($body['demissao'] ?? null) : ($atual['demissao'] ?? null);
        if ($admissao && $demissao && $demissao < $admissao) {
            return $err('Demissão não pode ser antes da admissão.');
        }
        $salario = array_key_exists('salario_base', $body)
            ? max(0, $dinheiroFat($body['salario_base'])) : (float)($atual['salario_base'] ?? 0);
        $comissao = array_key_exists('comissao_percentual', $body)
            ? max(0.0, min(100.0, (float)str_replace(',', '.', (string)$body['comissao_percentual'])))
            : (float)($atual['comissao_percentual'] ?? 0);
        $ativo = array_key_exists('ativo', $body) ? (!empty($body['ativo']) ? 1 : 0)
            : (int)($atual['ativo'] ?? 1);
        if (!$ativo && !$demissao) $demissao = date('Y-m-d');
        if ($ativo && array_key_exists('ativo', $body) && !array_key_exists('demissao', $body)) $demissao = null;
        // Grupo de permissão do login: só admin troca, nunca do admin #1.
        $grupoNovo = array_key_exists('permissoes_id', $body) ? (int)$body['permissoes_id'] : 0;
        if ($grupoNovo && $usuario && $grupoNovo !== (int)$usuario['permissoes_id']) {
            if (!$ehAdminBase) return $err('Trocar o grupo de permissão do funcionário exige administrador.', 403);
            if ((int)$usuariosId === 1) return $err('O usuário administrador principal não muda de grupo por aqui.', 409);
            if (!pdvDbOne($conn, "SELECT idPermissao FROM permissoes WHERE idPermissao = ? LIMIT 1", [$grupoNovo])) {
                return $err('Grupo de permissão não encontrado.');
            }
        } else {
            $grupoNovo = 0;
        }
        $valores = [$nome, $campo('cargo', 100), $documento, $admissao, $demissao,
            $salario, $comissao, $campo('chave_pagamento', 190), $usuariosId, $ativo,
            $campo('observacoes', 500)];
        if ($fid) {
            pdvDbExec($conn, "UPDATE `{$p}faturamento_funcionarios` SET nome = ?, cargo = ?,
                    documento = ?, admissao = ?, demissao = ?, salario_base = ?,
                    comissao_percentual = ?, chave_pagamento = ?, usuarios_id = ?,
                    ativo = ?, observacoes = ? WHERE id = ?",
                array_merge($valores, [$fid]));
        } else {
            $fid = pdvDbExec($conn, "INSERT INTO `{$p}faturamento_funcionarios`
                (nome, cargo, documento, admissao, demissao, salario_base,
                 comissao_percentual, chave_pagamento, usuarios_id, ativo, observacoes)
                VALUES (?,?,?,?,?,?,?,?,?,?,?)", $valores);
        }
        $avisos = [];
        if ($grupoNovo && $usuariosId) {
            pdvDbExec($conn, "UPDATE usuarios SET permissoes_id = ? WHERE idUsuarios = ?",
                [$grupoNovo, $usuariosId]);
            $avisos[] = 'Grupo de permissão do login atualizado.';
        }
        // Desativar/reativar o login junto: só admin, nunca o #1.
        if (!empty($body['alterar_login']) && $usuariosId && (int)$usuariosId !== 1) {
            if (!$ehAdminBase) return $err('Ativar/desativar o login do funcionário exige administrador.', 403);
            pdvDbExec($conn, "UPDATE usuarios SET situacao = ? WHERE idUsuarios = ?",
                [$ativo, $usuariosId]);
            $avisos[] = $ativo ? 'Login do funcionário reativado.' : 'Login do funcionário desativado.';
        }
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_funcionarios` WHERE id = ? LIMIT 1", [$fid]);
        return [200, ['funcionario' => $funcionarioOut($row), 'avisos' => $avisos]];
    }
    case 'faturamento/funcionario_comissao': {
        // Comissão apurada no PDV p/ a competência (vendedor = usuário
        // vinculado), p/ entrar como provento do holerite sem redigitar.
        if (!$podeFinanceiro) return $err('Comissão exige financeiro (pmFaturamentoFinanceiro) ou administrador.', 403);
        $fid = (int)($query['funcionario_id'] ?? 0);
        $func = $fid ? pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_funcionarios`
            WHERE id = ? LIMIT 1", [$fid]) : null;
        if (!$func) return $err('Funcionário não encontrado.', 404);
        $competencia = $textoFat($query['competencia'] ?? date('Y-m'), 7);
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $competencia)) {
            return $err('Informe a competência (mês/ano).');
        }
        $inicio = $competencia . '-01';
        $fim = date('Y-m-t', strtotime($inicio));
        $vendas = 0; $totalVendido = 0.0; $comissao = 0.0;
        if (!empty($func['usuarios_id']) && pdvTabelaExiste($conn, "{$p}pdv_vendas")) {
            $r = pdvDbOne($conn, "SELECT COUNT(*) AS qtd,
                    COALESCE(SUM(total_centavos),0) AS total,
                    COALESCE(SUM(comissao_centavos),0) AS comissao
                FROM `{$p}pdv_vendas`
                WHERE COALESCE(vendedor_id, operador_id) = ?
                  AND status = 'finalizada'
                  AND DATE(created_at) BETWEEN ? AND ?",
                [(int)$func['usuarios_id'], $inicio, $fim]);
            $vendas = (int)($r['qtd'] ?? 0);
            $totalVendido = round(((int)($r['total'] ?? 0)) / 100, 2);
            $comissao = round(((int)($r['comissao'] ?? 0)) / 100, 2);
        }
        return [200, ['funcionario_id' => $fid, 'competencia' => $competencia,
            'usuarios_id' => $func['usuarios_id'] === null ? null : (int)$func['usuarios_id'],
            'comissao_percentual' => round((float)($func['comissao_percentual'] ?? 0), 2),
            'vendas_pdv' => $vendas, 'total_vendido' => $totalVendido,
            'comissao_valor' => $comissao]];
    }
    case 'faturamento/holerites': {
        if (!$podeFinanceiro) return $err('Holerites exigem financeiro (pmFaturamentoFinanceiro) ou administrador.', 403);
        $funcionarioId = (int)($query['funcionario_id'] ?? 0);
        $competencia = $textoFat($query['competencia'] ?? '', 7);
        $where = []; $params = [];
        if ($funcionarioId) { $where[] = 'funcionario_id = ?'; $params[] = $funcionarioId; }
        if (preg_match('/^\d{4}-\d{2}$/', $competencia)) {
            $where[] = 'competencia = ?'; $params[] = $competencia;
        }
        $rows = pdvDbAll($conn, "SELECT * FROM `{$p}faturamento_holerites`"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY competencia DESC, id DESC LIMIT 60', $params);
        $rows = $sincronizarFinanceiro('faturamento_holerites', $rows);
        return [200, ['holerites' => array_map($holeriteOut, $rows)]];
    }
    case 'faturamento/holerite_detalhe': {
        if (!$podeFinanceiro) return $err('Holerites exigem financeiro (pmFaturamentoFinanceiro) ou administrador.', 403);
        $hid = (int)($query['id'] ?? 0);
        $row = $hid ? pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_holerites` WHERE id = ? LIMIT 1", [$hid]) : null;
        if (!$row) return $err('Holerite não encontrado.', 404);
        return [200, ['holerite' => $holeriteOut($row)]];
    }
    case 'faturamento/holerite_gerar': {
        if (!$podeFinanceiro) return $err('Holerites exigem financeiro (pmFaturamentoFinanceiro) ou administrador.', 403);
        $funcionarioId = (int)($body['funcionario_id'] ?? 0);
        $func = $funcionarioId ? pdvDbOne($conn,
            "SELECT * FROM `{$p}faturamento_funcionarios` WHERE id = ? LIMIT 1", [$funcionarioId]) : null;
        if (!$func) return $err('Selecione o funcionário (cadastre em Funcionários se não houver).', 404);
        if (!empty($func['usuarios_id'])) {
            $uVinc = $usuarioVinculo((int)$func['usuarios_id']);
            if ($uVinc) $func['nome'] = $uVinc['nome'];
        }
        $competencia = $textoFat($body['competencia'] ?? '', 7);
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $competencia)) {
            return $err('Informe a competência do holerite (mês/ano).');
        }
        $tipo = in_array(($body['tipo'] ?? ''), ['mensal', 'ferias', 'decimo_terceiro'], true)
            ? (string)$body['tipo'] : 'mensal';
        $itens = [];
        foreach (['provento' => 'proventos', 'desconto' => 'descontos'] as $t => $chave) {
            foreach ((array)($body[$chave] ?? []) as $it) {
                if (!is_array($it)) continue;
                $desc = $textoFat($it['descricao'] ?? '', 140);
                $valor = max(0, $dinheiroFat($it['valor'] ?? 0));
                if ($desc === '' || $valor <= 0) continue;
                $itens[] = ['tipo' => $t, 'descricao' => $desc, 'valor' => $valor];
            }
        }
        if (!$itens) {
            $salario = round((float)$func['salario_base'], 2);
            if ($tipo === 'ferias') {
                $dias = max(1, min(30, (int)($body['dias_ferias'] ?? 30)));
                $baseFerias = round($salario / 30 * $dias, 2);
                $itens[] = ['tipo' => 'provento', 'descricao' => 'Férias (' . $dias . ' dias)', 'valor' => $baseFerias];
                if (!array_key_exists('terco', $body) || !empty($body['terco'])) {
                    $itens[] = ['tipo' => 'provento', 'descricao' => 'Terço constitucional',
                        'valor' => round($baseFerias / 3, 2)];
                }
            } elseif ($tipo === 'decimo_terceiro') {
                $avos = max(1, min(12, (int)($body['avos'] ?? 12)));
                $itens[] = ['tipo' => 'provento',
                    'descricao' => '13º salário (' . $avos . '/12)',
                    'valor' => round($salario * $avos / 12, 2)];
            } else {
                $itens = $itensRecorrentes($func);
            }
        }
        // Comissão apurada no PDV entra como provento quando pedido
        // e ainda não lançada à mão (sem duplicar).
        if (!empty($body['incluir_comissao']) && $tipo === 'mensal'
            && !empty($func['usuarios_id']) && pdvTabelaExiste($conn, "{$p}pdv_vendas")
            && !array_filter($itens, fn(array $i): bool =>
                $i['tipo'] === 'provento' && stripos($i['descricao'], 'comiss') === 0)) {
            $rCom = pdvDbOne($conn, "SELECT COALESCE(SUM(comissao_centavos),0) AS comissao
                FROM `{$p}pdv_vendas`
                WHERE COALESCE(vendedor_id, operador_id) = ? AND status = 'finalizada'
                  AND DATE(created_at) BETWEEN ? AND ?",
                [(int)$func['usuarios_id'], $competencia . '-01',
                 date('Y-m-t', strtotime($competencia . '-01'))]);
            $valorComissao = round(((int)($rCom['comissao'] ?? 0)) / 100, 2);
            if ($valorComissao > 0) {
                $itens[] = ['tipo' => 'provento',
                    'descricao' => 'Comissão PDV ' . $competencia, 'valor' => $valorComissao];
            }
        }
        $forma = (string)($body['forma_pagamento'] ?? $config['forma_padrao']);
        $vencimento = $dataValida($body['vencimento'] ?? null)
            ?: date('Y-m-d', strtotime('+' . $config['vencimento_dias'] . ' days'));
        $res = $gerarHolerite($func, $competencia, $tipo, $itens, $forma, $vencimento,
            !empty($body['pago']), $textoFat($body['observacoes'] ?? '', 500),
            $textoFat($body['uuid'] ?? '', 64),
            !array_key_exists('incluir_vales', $body) || !empty($body['incluir_vales']));
        if (empty($res['ok'])) return $err((string)($res['erro'] ?? 'Não foi possível gerar o holerite.'));
        return [!empty($res['ja_existia']) ? 200 : 201,
            ['holerite' => $res['holerite'], 'ja_existia' => !empty($res['ja_existia']),
             'avisos' => $res['avisos'] ?? []]];
    }
    case 'faturamento/holerite_financeiro_gerar': {
        if (!$podeFinanceiro) return $err('Holerites exigem financeiro (pmFaturamentoFinanceiro) ou administrador.', 403);
        $hid = (int)($body['holerite_id'] ?? $body['id'] ?? 0);
        $row = $hid ? pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_holerites` WHERE id = ? LIMIT 1", [$hid]) : null;
        if (!$row) return $err('Holerite não encontrado.', 404);
        if ((string)$row['status'] === 'cancelado') return $err('Holerite cancelado não gera lançamento.', 409);
        $g = $lancamentoDespesa('faturamento_holerites', $hid,
            pmDescricaoLancamento(['origem' => 'Holerite', 'numero' => (string)$row['codigo'],
                'forma' => (string)$row['forma_pagamento'],
                'periodo' => 'Competência ' . $row['competencia'],
                'operador' => (string)($row['usuario_nome'] ?? ''),
                'contraparte' => (string)$row['funcionario_nome']]),
            (string)$row['funcionario_nome'], (float)$row['liquido'],
            (string)($row['vencimento'] ?: date('Y-m-d')),
            (string)$row['forma_pagamento'], (string)($row['observacoes'] ?? ''),
            !empty($body['pago']));
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_holerites` WHERE id = ? LIMIT 1", [$hid]);
        return [200, ['holerite' => $holeriteOut($row), 'avisos' => $g['avisos']]];
    }
    case 'faturamento/holerite_cancelar': {
        if (!$podeFinanceiro) return $err('Holerites exigem financeiro (pmFaturamentoFinanceiro) ou administrador.', 403);
        $hid = (int)($body['id'] ?? 0);
        $row = $hid ? pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_holerites` WHERE id = ? LIMIT 1", [$hid]) : null;
        if (!$row) return $err('Holerite não encontrado.', 404);
        if ((string)$row['status'] === 'cancelado') {
            return [200, ['holerite' => $holeriteOut($row), 'avisos' => ['Holerite já estava cancelado.']]];
        }
        $avisos = [];
        if (!empty($row['lancamento_id']) && (string)$row['financeiro_status'] !== 'pago') {
            $r = maposApiRequest($db, $cfg, $ctxFull, 'DELETE', 'lancamentos/' . (int)$row['lancamento_id']);
            $avisos[] = ($r['ok'] || $r['status'] === 404)
                ? 'Lançamento pendente excluído na base.'
                : 'Lançamento #' . (int)$row['lancamento_id'] . ' não excluído na base (HTTP '
                    . $r['status'] . '): exclua lá p/ não pagar em duplicidade.';
        } elseif (!empty($row['lancamento_id'])) {
            $avisos[] = 'Lançamento já pago continua na base: estorne o pagamento lá se for o caso.';
        }
        pdvDbExec($conn, "UPDATE `{$p}faturamento_vales` SET status = 'aberto', holerite_id = NULL
            WHERE holerite_id = ? AND status = 'descontado'", [$hid]);
        pdvDbExec($conn, "UPDATE `{$p}faturamento_holerites` SET status = 'cancelado' WHERE id = ?", [$hid]);
        $avisos[] = 'Holerite cancelado; vales descontados voltaram a abertos.';
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_holerites` WHERE id = ? LIMIT 1", [$hid]);
        return [200, ['holerite' => $holeriteOut($row), 'avisos' => $avisos]];
    }
    case 'faturamento/terceirizados': {
        if (!$podeFinanceiro) return $err('Terceirizados exigem financeiro (pmFaturamentoFinanceiro) ou administrador.', 403);
        $rows = pdvDbAll($conn, "SELECT * FROM `{$p}faturamento_terceirizados`
            ORDER BY ativo DESC, nome LIMIT 100");
        return [200, ['terceirizados' => array_map($terceirizadoOut, $rows)]];
    }
    case 'faturamento/terceirizado_salvar': {
        if (!$podeFinanceiro) return $err('Terceirizados exigem financeiro (pmFaturamentoFinanceiro) ou administrador.', 403);
        $tid = (int)($body['id'] ?? 0);
        $atual = $tid ? pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_terceirizados` WHERE id = ? LIMIT 1", [$tid]) : null;
        if ($tid && !$atual) return $err('Terceirizado não encontrado.', 404);
        $usuariosId = array_key_exists('usuarios_id', $body)
            ? ((int)$body['usuarios_id'] ?: null) : ($atual['usuarios_id'] ?? null);
        $usuario = null;
        if ($usuariosId) {
            $usuario = $usuarioVinculo((int)$usuariosId);
            if (!$usuario) return $err('Usuário da base #' . $usuariosId . ' não encontrado p/ vincular.');
            $outro = pdvDbOne($conn, "SELECT id, nome FROM `{$p}faturamento_terceirizados`
                WHERE usuarios_id = ? AND id <> ? LIMIT 1", [$usuariosId, $tid]);
            if ($outro) return $err('Este usuário já é o terceirizado "' . $outro['nome']
                . '" (#' . (int)$outro['id'] . '): edite aquele cadastro, sem duplicar.', 409);
            $func = pdvDbOne($conn, "SELECT id, nome FROM `{$p}faturamento_funcionarios`
                WHERE usuarios_id = ? AND ativo = 1 LIMIT 1", [$usuariosId]);
            if ($func) return $err('Este usuário é funcionário ativo ("' . $func['nome']
                . '"): pague pelo holerite, ou inative o funcionário antes.', 409);
        }
        $nome = $usuario['nome'] ?? (array_key_exists('nome', $body)
            ? $textoFat($body['nome'], 160) : (string)($atual['nome'] ?? ''));
        if ($nome === '') return $err('Vincule um usuário do sistema ou informe o nome do terceirizado.');
        $campo = fn(string $k, int $max) => array_key_exists($k, $body)
            ? $textoFat($body[$k], $max) : (string)($atual[$k] ?? '');
        $documento = $usuario && $campo('documento', 30) === ''
            ? (string)$usuario['cpf'] : $campo('documento', 30);
        $ativo = array_key_exists('ativo', $body) ? (!empty($body['ativo']) ? 1 : 0)
            : (int)($atual['ativo'] ?? 1);
        $valores = [$nome, $documento, $campo('servico', 140),
            $campo('chave_pagamento', 190), $usuariosId, $ativo, $campo('observacoes', 500)];
        if ($tid) {
            pdvDbExec($conn, "UPDATE `{$p}faturamento_terceirizados` SET nome = ?,
                    documento = ?, servico = ?, chave_pagamento = ?, usuarios_id = ?,
                    ativo = ?, observacoes = ? WHERE id = ?", array_merge($valores, [$tid]));
        } else {
            $tid = pdvDbExec($conn, "INSERT INTO `{$p}faturamento_terceirizados`
                (nome, documento, servico, chave_pagamento, usuarios_id, ativo, observacoes)
                VALUES (?,?,?,?,?,?,?)", $valores);
        }
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_terceirizados` WHERE id = ? LIMIT 1", [$tid]);
        return [200, ['terceirizado' => $terceirizadoOut($row)]];
    }
    case 'faturamento/terceirizado_pagar': {
        if (!$podeFinanceiro) return $err('Terceirizados exigem financeiro (pmFaturamentoFinanceiro) ou administrador.', 403);
        $uuid = $textoFat($body['uuid'] ?? '', 64);
        if ($uuid !== '') {
            $ja = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_terceirizados_pagamentos` WHERE uuid = ? LIMIT 1", [$uuid]);
            if ($ja) {
                $g = $lancamentoDespesa('faturamento_terceirizados_pagamentos', (int)$ja['id'],
                    pmDescricaoLancamento(['origem' => 'Pagamento terceirizado', 'numero' => (string)$ja['codigo'],
                        'forma' => (string)$ja['forma_pagamento'],
                        'periodo' => !empty($ja['inicio']) ? date('d/m/Y', strtotime((string)$ja['inicio']))
                            . (!empty($ja['fim']) ? ' a ' . date('d/m/Y', strtotime((string)$ja['fim'])) : '') : '',
                        'detalhe' => (string)$ja['descricao'],
                        'operador' => (string)($ja['usuario_nome'] ?? ''),
                        'contraparte' => (string)$ja['terceirizado_nome']]),
                    (string)$ja['terceirizado_nome'], (float)$ja['valor'],
                    (string)($ja['vencimento'] ?: date('Y-m-d')),
                    (string)$ja['forma_pagamento'], (string)($ja['observacoes'] ?? ''),
                    !empty($body['pago']));
                $ja = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_terceirizados_pagamentos` WHERE id = ? LIMIT 1", [(int)$ja['id']]);
                return [200, ['pagamento' => $pagTerceirizadoOut($ja), 'ja_existia' => true,
                    'avisos' => array_merge(['Este pagamento já estava gerado: nada foi duplicado.'], $g['avisos'])]];
            }
        }
        $terceirizadoId = (int)($body['terceirizado_id'] ?? 0);
        $terc = $terceirizadoId ? pdvDbOne($conn,
            "SELECT * FROM `{$p}faturamento_terceirizados` WHERE id = ? LIMIT 1", [$terceirizadoId]) : null;
        if (!$terc && $textoFat($body['nome'] ?? '', 160) !== '') {
            // Cadastro rápido no ato do pagamento (sem duplicar nome igual).
            $nomeNovo = $textoFat($body['nome'], 160);
            $terc = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_terceirizados`
                WHERE nome = ? LIMIT 1", [$nomeNovo]);
            if (!$terc) {
                $novoId = pdvDbExec($conn, "INSERT INTO `{$p}faturamento_terceirizados`
                    (nome, servico, chave_pagamento) VALUES (?,?,?)",
                    [$nomeNovo, $textoFat($body['servico'] ?? '', 140),
                     $textoFat($body['chave_pagamento'] ?? '', 190)]);
                $terc = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_terceirizados` WHERE id = ? LIMIT 1", [$novoId]);
            }
        }
        if (!$terc) return $err('Selecione o terceirizado ou informe o nome p/ cadastrar.', 404);
        $descricao = $textoFat($body['descricao'] ?? $body['servico'] ?? $terc['servico'], 180);
        if ($descricao === '') return $err('Informe a descrição do serviço.');
        $valor = max(0, $dinheiroFat($body['valor'] ?? 0));
        if ($valor <= 0) return $err('Informe o valor do pagamento.');
        $inicio = $dataValida($body['inicio'] ?? null);
        $fim = $dataValida($body['fim'] ?? null);
        $forma = (string)($body['forma_pagamento'] ?? $config['forma_padrao']);
        if (!in_array($forma, $formasLanc, true)) $forma = 'Pix';
        $vencimento = $dataValida($body['vencimento'] ?? null)
            ?: date('Y-m-d', strtotime('+' . $config['vencimento_dias'] . ' days'));
        $obs = '[Painel Master · Faturamento · Terceirizado] ' . $terc['nome']
            . ' · Serviço: ' . $descricao
            . ($inicio ? ' · Período: ' . date('d/m/Y', strtotime($inicio))
                . ($fim ? ' a ' . date('d/m/Y', strtotime($fim)) : '') : '')
            . ' · Valor: R$ ' . number_format($valor, 2, ',', '.');
        $obsExtra = $textoFat($body['observacoes'] ?? '', 500);
        if ($obsExtra !== '') $obs .= ' · ' . $obsExtra;
        $pid = pdvDbExec($conn, "INSERT INTO `{$p}faturamento_terceirizados_pagamentos`
            (uuid, terceirizado_id, terceirizado_nome, descricao, inicio, fim, valor,
             forma_pagamento, vencimento, observacoes, usuarios_id, usuario_nome)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?)",
            [$uuid !== '' ? $uuid : null, (int)$terc['id'], (string)$terc['nome'],
             $descricao, $inicio, $fim, $valor, $forma, $vencimento, $obs,
             $usuarioId ?: null, $usuarioNome]);
        $codigo = 'TER-' . str_pad((string)$pid, 6, '0', STR_PAD_LEFT);
        pdvDbExec($conn, "UPDATE `{$p}faturamento_terceirizados_pagamentos`
            SET codigo = ? WHERE id = ?", [$codigo, $pid]);
        $g = $lancamentoDespesa('faturamento_terceirizados_pagamentos', $pid,
            pmDescricaoLancamento(['origem' => 'Pagamento terceirizado', 'numero' => $codigo,
                'forma' => $forma,
                'periodo' => $inicio ? date('d/m/Y', strtotime($inicio))
                    . ($fim ? ' a ' . date('d/m/Y', strtotime($fim)) : '') : '',
                'detalhe' => $descricao, 'operador' => $usuarioNome,
                'contraparte' => (string)$terc['nome']]),
            (string)$terc['nome'], $valor, $vencimento, $forma, $obs, !empty($body['pago']));
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_terceirizados_pagamentos` WHERE id = ? LIMIT 1", [$pid]);
        return [201, ['pagamento' => $pagTerceirizadoOut($row), 'avisos' => $g['avisos']]];
    }
    case 'faturamento/terceirizado_pagamentos': {
        if (!$podeFinanceiro) return $err('Terceirizados exigem financeiro (pmFaturamentoFinanceiro) ou administrador.', 403);
        $terceirizadoId = (int)($query['terceirizado_id'] ?? 0);
        $rows = $terceirizadoId
            ? pdvDbAll($conn, "SELECT * FROM `{$p}faturamento_terceirizados_pagamentos`
                WHERE terceirizado_id = ? ORDER BY id DESC LIMIT 60", [$terceirizadoId])
            : pdvDbAll($conn, "SELECT * FROM `{$p}faturamento_terceirizados_pagamentos`
                ORDER BY id DESC LIMIT 60");
        $rows = $sincronizarFinanceiro('faturamento_terceirizados_pagamentos', $rows);
        return [200, ['pagamentos' => array_map($pagTerceirizadoOut, $rows)]];
    }
    case 'faturamento/terceirizado_financeiro_gerar': {
        if (!$podeFinanceiro) return $err('Terceirizados exigem financeiro (pmFaturamentoFinanceiro) ou administrador.', 403);
        $pid = (int)($body['pagamento_id'] ?? $body['id'] ?? 0);
        $row = $pid ? pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_terceirizados_pagamentos` WHERE id = ? LIMIT 1", [$pid]) : null;
        if (!$row) return $err('Pagamento não encontrado.', 404);
        $g = $lancamentoDespesa('faturamento_terceirizados_pagamentos', $pid,
            pmDescricaoLancamento(['origem' => 'Pagamento terceirizado', 'numero' => (string)$row['codigo'],
                'forma' => (string)$row['forma_pagamento'],
                'periodo' => !empty($row['inicio']) ? date('d/m/Y', strtotime((string)$row['inicio']))
                    . (!empty($row['fim']) ? ' a ' . date('d/m/Y', strtotime((string)$row['fim'])) : '') : '',
                'detalhe' => (string)$row['descricao'],
                'operador' => (string)($row['usuario_nome'] ?? ''),
                'contraparte' => (string)$row['terceirizado_nome']]),
            (string)$row['terceirizado_nome'], (float)$row['valor'],
            (string)($row['vencimento'] ?: date('Y-m-d')),
            (string)$row['forma_pagamento'], (string)($row['observacoes'] ?? ''),
            !empty($body['pago']));
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_terceirizados_pagamentos` WHERE id = ? LIMIT 1", [$pid]);
        return [200, ['pagamento' => $pagTerceirizadoOut($row), 'avisos' => $g['avisos']]];
    }
    case 'faturamento/os_terceirizados': {
        // Com os_id é a lista da OS aberta (quem opera); sem os_id é
        // a lista geral do financeiro.
        $osId = (int)($query['os_id'] ?? 0);
        if ($osId > 0 && !$podeOsTerceirizado) {
            return $err('Terceirizado na OS exige pmFaturamentoFaturar, financeiro ou administrador.', 403);
        }
        if ($osId <= 0 && !$podeFinanceiro) {
            return $err('Lista geral de terceirizados na OS exige financeiro (pmFaturamentoFinanceiro) ou administrador. Informe os_id p/ ver os de uma OS.', 403);
        }
        $statusFiltro = $textoFat($query['status'] ?? '', 20);
        $statusValidos = ['solicitada', 'aceita', 'em_execucao', 'concluida', 'cancelada'];
        if ($statusFiltro !== '' && !in_array($statusFiltro, $statusValidos, true)) {
            return $err('Status inválido: use ' . implode(', ', $statusValidos) . '.');
        }
        $terceirizadoId = (int)($query['terceirizado_id'] ?? 0);
        $limite = max(1, min(200, (int)($query['limite'] ?? 100)));
        $where = []; $params = [];
        if ($osId > 0) { $where[] = 'os_id = ?'; $params[] = $osId; }
        if ($statusFiltro !== '') { $where[] = 'status = ?'; $params[] = $statusFiltro; }
        if ($terceirizadoId > 0) { $where[] = 'terceirizado_id = ?'; $params[] = $terceirizadoId; }
        $rows = pdvDbAll($conn, "SELECT * FROM `{$p}faturamento_os_terceirizados`"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY id DESC LIMIT ' . $limite, $params);
        // Seletor: só id/nome/serviço dos ativos (sem documento nem
        // chave de pagamento p/ quem só opera a OS).
        $ativos = pdvDbAll($conn, "SELECT id, nome, servico FROM `{$p}faturamento_terceirizados`
            WHERE ativo = 1 ORDER BY nome LIMIT 100");
        $resumo = ['quantidade' => count($rows), 'por_status' => [],
            'total_custo' => 0.0, 'total_cobrado' => 0.0, 'total_margem' => 0.0];
        foreach ($rows as $r) {
            $resumo['por_status'][$r['status']] = ($resumo['por_status'][$r['status']] ?? 0) + 1;
            if ($r['status'] !== 'cancelada') {
                $resumo['total_custo'] = round($resumo['total_custo'] + (float)$r['valor_custo'], 2);
                $resumo['total_cobrado'] = round($resumo['total_cobrado'] + (float)$r['valor_cobrado'], 2);
            }
        }
        $resumo['total_margem'] = round($resumo['total_cobrado'] - $resumo['total_custo'], 2);
        return [200, ['os_terceirizados' => array_map($osTerceirizadoOut, $rows),
            'terceirizados' => array_map(fn($t) => ['id' => (int)$t['id'],
                'nome' => (string)$t['nome'], 'servico' => (string)$t['servico'],
                'ativo' => true], $ativos),
            'resumo' => $resumo,
            'permissoes' => ['pode_operar' => $podeOsTerceirizado,
                'pode_financeiro' => $podeFinanceiro, 'pode_pagar' => $podeFinanceiro]]];
    }
    case 'faturamento/os_terceirizado_salvar': {
        if (!$podeOsTerceirizado) {
            return $err('Terceirizado na OS exige pmFaturamentoFaturar, financeiro ou administrador.', 403);
        }
        $id = (int)($body['id'] ?? $body['os_terceirizado_id'] ?? 0);
        $uuid = $textoFat($body['uuid'] ?? '', 64);
        $atual = $id ? pdvDbOne($conn,
            "SELECT * FROM `{$p}faturamento_os_terceirizados` WHERE id = ? LIMIT 1", [$id]) : null;
        if ($id && !$atual) return $err('Terceirizado na OS não encontrado.', 404);
        if ($uuid !== '') {
            $porUuid = pdvDbOne($conn,
                "SELECT * FROM `{$p}faturamento_os_terceirizados` WHERE uuid = ? LIMIT 1", [$uuid]);
            if ($porUuid && !$id) {
                // Reenvio da criação (clique duplo/retry): devolve o
                // já gravado, sem duplicar nem sobrescrever.
                return [200, ['os_terceirizado' => $osTerceirizadoOut($porUuid),
                    'item' => $osTerceirizadoOut($porUuid), 'ja_existia' => true,
                    'avisos' => ['Este terceirizado na OS já estava gravado: nada foi duplicado.']]];
            }
            if ($porUuid && (int)$porUuid['id'] !== $id) {
                return $err('Este uuid já pertence a outro terceirizado na OS (#'
                    . (int)$porUuid['id'] . ').', 409);
            }
        }
        if ($atual && (in_array((string)$atual['status'], ['concluida', 'cancelada'], true)
                || !empty($atual['pagamento_id']))) {
            return $err('Terceirizado na OS ' . $atual['status']
                . (!empty($atual['pagamento_id']) ? ' e já pago' : '')
                . ' não pode ser editado. Lance um novo se precisar corrigir.', 409);
        }
        $avisos = [];
        $osId = array_key_exists('os_id', $body) ? (int)$body['os_id']
            : (int)($atual['os_id'] ?? 0);
        if ($osId <= 0) return $err('Informe a OS do serviço terceirizado.');
        $clienteId = array_key_exists('cliente_id', $body)
            ? ((int)$body['cliente_id'] ?: null) : ($atual['cliente_id'] ?? null);
        $clienteNome = array_key_exists('cliente_nome', $body)
            ? $textoFat($body['cliente_nome'], 180) : (string)($atual['cliente_nome'] ?? '');
        // Valida a OS na base quando possível e completa o cliente
        // com o dela (a OS manda). 404 = OS inexistente barra; API
        // fora do ar não trava o lançamento, só avisa.
        if (!$atual || $osId !== (int)$atual['os_id'] || $clienteNome === '') {
            $detOs = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'os/' . $osId);
            if ($detOs['ok']) {
                $dOs = is_array($detOs['data']['data'] ?? null) ? $detOs['data']['data'] : [];
                if (!empty($dOs['cliente']['id'])) $clienteId = (int)$dOs['cliente']['id'];
                if (!empty($dOs['cliente']['nome'])) {
                    $clienteNome = $textoFat($dOs['cliente']['nome'], 180);
                }
            } elseif ((int)($detOs['status'] ?? 0) === 404) {
                return $err('OS #' . $osId . ' não encontrada na base.', 404);
            } else {
                $avisos[] = 'Não foi possível confirmar a OS #' . $osId
                    . ' na base agora (HTTP ' . (int)($detOs['status'] ?? 0)
                    . '); gravado com os dados informados.';
            }
        }
        // Terceirizado: pelo id ou cadastro rápido pelo nome
        // (reaproveita nome igual, sem duplicar cadastro).
        $terceirizadoId = array_key_exists('terceirizado_id', $body)
            ? ((int)$body['terceirizado_id'] ?: null)
            : ($atual['terceirizado_id'] ?? null);
        $terc = $terceirizadoId ? pdvDbOne($conn,
            "SELECT * FROM `{$p}faturamento_terceirizados` WHERE id = ? LIMIT 1",
            [$terceirizadoId]) : null;
        if ($terceirizadoId && !$terc) return $err('Terceirizado não encontrado.', 404);
        $nomeRapido = $textoFat($body['terceirizado_nome'] ?? $body['nome'] ?? '', 160);
        if (!$terc && $nomeRapido !== '') {
            $terc = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_terceirizados`
                WHERE nome = ? LIMIT 1", [$nomeRapido]);
            if ($terc && empty($terc['ativo'])) {
                pdvDbExec($conn, "UPDATE `{$p}faturamento_terceirizados` SET ativo = 1 WHERE id = ?",
                    [(int)$terc['id']]);
                $avisos[] = 'Terceirizado "' . $terc['nome'] . '" estava inativo e foi reativado.';
            }
            if (!$terc) {
                $novoTercId = pdvDbExec($conn, "INSERT INTO `{$p}faturamento_terceirizados`
                    (nome, servico, chave_pagamento) VALUES (?,?,?)",
                    [$nomeRapido, $textoFat($body['servico'] ?? '', 140),
                     $textoFat($body['chave_pagamento'] ?? '', 190)]);
                $terc = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_terceirizados`
                    WHERE id = ? LIMIT 1", [$novoTercId]);
                $avisos[] = 'Terceirizado "' . $nomeRapido . '" cadastrado.';
            }
        }
        if (!$terc) return $err('Selecione o terceirizado ou informe o nome p/ cadastrar.');
        if (empty($terc['ativo'])
                && (!$atual || (int)($atual['terceirizado_id'] ?? 0) !== (int)$terc['id'])) {
            return $err('Terceirizado "' . $terc['nome'] . '" está inativo: reative no Financeiro ou escolha outro.', 409);
        }
        $servico = array_key_exists('servico', $body)
            ? $textoFat($body['servico'], 255)
            : (string)($atual['servico'] ?? '');
        if ($servico === '') $servico = $textoFat($terc['servico'] ?? '', 255);
        if ($servico === '') return $err('Informe o serviço terceirizado.');
        $valorCusto = array_key_exists('valor_custo', $body)
            ? max(0, $dinheiroFat($body['valor_custo']))
            : round((float)($atual['valor_custo'] ?? 0), 2);
        $valorCobrado = array_key_exists('valor_cobrado', $body)
            ? max(0, $dinheiroFat($body['valor_cobrado']))
            : ($atual ? round((float)$atual['valor_cobrado'], 2) : $valorCusto);
        $prazo = $atual['prazo'] ?? null;
        if (array_key_exists('prazo', $body)) {
            $prazoBruto = trim((string)($body['prazo'] ?? ''));
            $prazo = $prazoBruto === '' ? null : $dataValida($prazoBruto);
            if ($prazoBruto !== '' && $prazo === null) {
                return $err('Prazo inválido: use AAAA-MM-DD.');
            }
        }
        $observacoes = array_key_exists('observacoes', $body)
            ? $textoFat($body['observacoes'], 2000)
            : (string)($atual['observacoes'] ?? '');
        // Status nasce solicitada/aceita/em_execucao; concluir ou
        // cancelar é pela rota de status (com data/motivo).
        $statusNovo = $textoFat($body['status'] ?? '', 20);
        if ($atual) {
            if ($statusNovo !== '' && $statusNovo !== (string)$atual['status']) {
                return $err('Mude o status pela ação de status (concluir/cancelar registra data e motivo).', 409);
            }
            $statusNovo = (string)$atual['status'];
        } elseif ($statusNovo === '') {
            $statusNovo = 'solicitada';
        } elseif (!in_array($statusNovo, ['solicitada', 'aceita', 'em_execucao'], true)) {
            return $err('Status inicial inválido: use solicitada, aceita ou em_execucao (concluir/cancelar é pela ação de status).');
        }
        $valores = [$osId, $clienteId, $clienteNome, (int)$terc['id'],
            $textoFat($terc['nome'], 160), $servico, $valorCusto, $valorCobrado,
            $statusNovo, $prazo, $observacoes !== '' ? $observacoes : null];
        if ($atual) {
            pdvDbExec($conn, "UPDATE `{$p}faturamento_os_terceirizados` SET os_id = ?,
                    cliente_id = ?, cliente_nome = ?, terceirizado_id = ?,
                    terceirizado_nome = ?, servico = ?, valor_custo = ?,
                    valor_cobrado = ?, status = ?, prazo = ?, observacoes = ?,
                    atualizado_usuarios_id = ?, atualizado_usuario_nome = ?
                WHERE id = ?",
                array_merge($valores, [$usuarioId ?: null, $usuarioNome, $id]));
        } else {
            if ($uuid === '') $uuid = 'os-terc-req-' . bin2hex(random_bytes(10));
            try {
                $id = pdvDbExec($conn, "INSERT INTO `{$p}faturamento_os_terceirizados`
                    (uuid, os_id, cliente_id, cliente_nome, terceirizado_id,
                     terceirizado_nome, servico, valor_custo, valor_cobrado,
                     status, prazo, observacoes, usuarios_id, usuario_nome,
                     atualizado_usuarios_id, atualizado_usuario_nome)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
                    array_merge([$uuid], $valores,
                        [$usuarioId ?: null, $usuarioNome, $usuarioId ?: null, $usuarioNome]));
            } catch (Throwable $e) {
                // Corrida no uuid único: devolve o que entrou.
                $ja = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_os_terceirizados`
                    WHERE uuid = ? LIMIT 1", [$uuid]);
                if (!$ja) throw $e;
                return [200, ['os_terceirizado' => $osTerceirizadoOut($ja),
                    'item' => $osTerceirizadoOut($ja), 'ja_existia' => true,
                    'avisos' => array_merge($avisos,
                        ['Este terceirizado na OS já estava gravado: nada foi duplicado.'])]];
            }
        }
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_os_terceirizados`
            WHERE id = ? LIMIT 1", [$id]);
        return [$atual ? 200 : 201, ['os_terceirizado' => $osTerceirizadoOut($row),
            'item' => $osTerceirizadoOut($row), 'ja_existia' => false,
            'avisos' => $avisos]];
    }
    case 'faturamento/os_terceirizado_status': {
        if (!$podeOsTerceirizado) {
            return $err('Terceirizado na OS exige pmFaturamentoFaturar, financeiro ou administrador.', 403);
        }
        $id = (int)($body['id'] ?? $body['os_terceirizado_id'] ?? 0);
        $row = $id ? pdvDbOne($conn,
            "SELECT * FROM `{$p}faturamento_os_terceirizados` WHERE id = ? LIMIT 1", [$id]) : null;
        if (!$row) return $err('Terceirizado na OS não encontrado.', 404);
        $novo = $textoFat($body['status'] ?? $body['novo_status'] ?? '', 20);
        $transicoes = [
            'solicitada' => ['aceita', 'em_execucao', 'cancelada'],
            'aceita' => ['em_execucao', 'concluida', 'cancelada'],
            'em_execucao' => ['aceita', 'concluida', 'cancelada'],
            'concluida' => [], 'cancelada' => []];
        if (!isset($transicoes[$novo])) {
            return $err('Status inválido: use ' . implode(', ', array_keys($transicoes)) . '.');
        }
        if ($novo === (string)$row['status']) {
            return [200, ['os_terceirizado' => $osTerceirizadoOut($row),
                'item' => $osTerceirizadoOut($row), 'ja_existia' => true,
                'avisos' => ['Já estava como ' . $novo . ': nada mudou.']]];
        }
        if (!in_array($novo, $transicoes[(string)$row['status']] ?? [], true)) {
            return $err('Não dá p/ ir de ' . $row['status'] . ' p/ ' . $novo
                . ($row['status'] === 'concluida'
                    ? ': serviço concluído não reabre (lance um novo se precisar).'
                    : ($row['status'] === 'cancelada' ? ': serviço cancelado não reabre.' : '.')), 409);
        }
        $motivo = $textoFat($body['motivo'] ?? $body['cancelado_motivo'] ?? '', 500);
        if ($novo === 'cancelada') {
            if (!empty($row['pagamento_id'])) {
                return $err('Serviço já pago não cancela por aqui: trate o pagamento no Financeiro.', 409);
            }
            if ($motivo === '') return $err('Informe o motivo do cancelamento.');
        }
        pdvDbExec($conn, "UPDATE `{$p}faturamento_os_terceirizados` SET status = ?,
                concluida_em = CASE WHEN ? = 'concluida'
                    THEN COALESCE(concluida_em, NOW()) ELSE concluida_em END,
                cancelada_em = CASE WHEN ? = 'cancelada' THEN NOW() ELSE cancelada_em END,
                cancelado_motivo = CASE WHEN ? = 'cancelada' THEN ? ELSE cancelado_motivo END,
                atualizado_usuarios_id = ?, atualizado_usuario_nome = ?
            WHERE id = ?",
            [$novo, $novo, $novo, $novo, $motivo, $usuarioId ?: null, $usuarioNome, $id]);
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_os_terceirizados`
            WHERE id = ? LIMIT 1", [$id]);
        return [200, ['os_terceirizado' => $osTerceirizadoOut($row),
            'item' => $osTerceirizadoOut($row), 'ja_existia' => false, 'avisos' => []]];
    }
    case 'faturamento/os_terceirizado_pagar': {
        // Pagar é só financeiro/admin, e só serviço concluído:
        // gera o pagamento do terceirizado + conta a pagar na base,
        // idempotente pelo pagamento_id e pelo uuid determinístico
        // os-terc-<id> do pagamento (repetir retoma, não duplica).
        if (!$podeFinanceiro) {
            return $err('Pagar terceirizado da OS exige financeiro (pmFaturamentoFinanceiro) ou administrador.', 403);
        }
        $id = (int)($body['id'] ?? $body['os_terceirizado_id'] ?? 0);
        $row = $id ? pdvDbOne($conn,
            "SELECT * FROM `{$p}faturamento_os_terceirizados` WHERE id = ? LIMIT 1", [$id]) : null;
        if (!$row) return $err('Terceirizado na OS não encontrado.', 404);
        $uuidPagamento = 'os-terc-' . $id;
        $pagamento = !empty($row['pagamento_id'])
            ? pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_terceirizados_pagamentos`
                WHERE id = ? LIMIT 1", [(int)$row['pagamento_id']])
            : pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_terceirizados_pagamentos`
                WHERE uuid = ? LIMIT 1", [$uuidPagamento]);
        if ($pagamento) {
            if (empty($row['pagamento_id'])) {
                pdvDbExec($conn, "UPDATE `{$p}faturamento_os_terceirizados`
                    SET pagamento_id = ? WHERE id = ?", [(int)$pagamento['id'], $id]);
            }
            $g = $lancamentoDespesa('faturamento_terceirizados_pagamentos', (int)$pagamento['id'],
                pmDescricaoLancamento(['origem' => 'Pagamento terceirizado',
                    'numero' => (string)$pagamento['codigo'],
                    'forma' => (string)$pagamento['forma_pagamento'],
                    'detalhe' => (string)$pagamento['descricao'],
                    'operador' => (string)($pagamento['usuario_nome'] ?? ''),
                    'contraparte' => (string)$pagamento['terceirizado_nome']]),
                (string)$pagamento['terceirizado_nome'], (float)$pagamento['valor'],
                (string)($pagamento['vencimento'] ?: date('Y-m-d')),
                (string)$pagamento['forma_pagamento'],
                (string)($pagamento['observacoes'] ?? ''), !empty($body['pago']));
            $pagamento = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_terceirizados_pagamentos`
                WHERE id = ? LIMIT 1", [(int)$pagamento['id']]);
            $row = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_os_terceirizados`
                WHERE id = ? LIMIT 1", [$id]);
            return [200, ['os_terceirizado' => $osTerceirizadoOut($row),
                'item' => $osTerceirizadoOut($row),
                'pagamento' => $pagTerceirizadoOut($pagamento),
                'lancamento_id' => $g['lancamento_id'], 'ja_existia' => true,
                'avisos' => array_merge(
                    ['Este serviço já tinha pagamento gerado: nada foi duplicado.'],
                    $g['avisos'])]];
        }
        if ((string)$row['status'] !== 'concluida') {
            return $err('Só paga serviço concluído (atual: ' . $row['status']
                . '). Conclua o serviço antes de pagar.', 409);
        }
        if (empty($row['terceirizado_id'])) {
            return $err('Serviço sem terceirizado vinculado: edite e vincule antes de pagar.', 409);
        }
        $valor = array_key_exists('valor', $body)
            ? max(0, $dinheiroFat($body['valor']))
            : round((float)$row['valor_custo'], 2);
        if ($valor <= 0) {
            return $err('Valor de custo zerado: informe o valor do pagamento.');
        }
        $forma = (string)($body['forma_pagamento'] ?? $body['forma'] ?? $config['forma_padrao']);
        if (!in_array($forma, $formasLanc, true)) $forma = 'Pix';
        $vencimento = $dataValida($body['vencimento'] ?? null)
            ?: date('Y-m-d', strtotime('+' . $config['vencimento_dias'] . ' days'));
        $descricao = $textoFat('OS #' . (int)$row['os_id'] . ' - ' . $row['servico'], 180);
        $obs = '[Painel Master · Faturamento · Terceirizado na OS] OS #'
            . (int)$row['os_id'] . ' · Cliente: ' . ($row['cliente_nome'] ?: '-')
            . ' · Terceirizado: ' . $row['terceirizado_nome']
            . ' · Serviço: ' . $row['servico']
            . ' · Custo: R$ ' . number_format((float)$row['valor_custo'], 2, ',', '.')
            . ' · Cobrado do cliente: R$ '
            . number_format((float)$row['valor_cobrado'], 2, ',', '.')
            . (!empty($row['concluida_em'])
                ? ' · Concluído em ' . date('d/m/Y H:i', strtotime((string)$row['concluida_em'])) : '');
        $obsExtra = $textoFat($body['observacoes'] ?? '', 500);
        if ($obsExtra !== '') $obs .= ' · ' . $obsExtra;
        try {
            $pid = pdvDbExec($conn, "INSERT INTO `{$p}faturamento_terceirizados_pagamentos`
                (uuid, terceirizado_id, terceirizado_nome, descricao, inicio, fim, valor,
                 forma_pagamento, vencimento, observacoes, usuarios_id, usuario_nome)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?)",
                [$uuidPagamento, (int)$row['terceirizado_id'],
                 (string)$row['terceirizado_nome'], $descricao, null,
                 !empty($row['concluida_em'])
                     ? substr((string)$row['concluida_em'], 0, 10) : null,
                 $valor, $forma, $vencimento, $obs, $usuarioId ?: null, $usuarioNome]);
        } catch (Throwable $e) {
            $ja = pdvDbOne($conn, "SELECT id FROM `{$p}faturamento_terceirizados_pagamentos`
                WHERE uuid = ? LIMIT 1", [$uuidPagamento]);
            if (!$ja) throw $e;
            $pid = (int)$ja['id'];
        }
        $codigo = 'TER-' . str_pad((string)$pid, 6, '0', STR_PAD_LEFT);
        pdvDbExec($conn, "UPDATE `{$p}faturamento_terceirizados_pagamentos`
            SET codigo = ? WHERE id = ? AND codigo = ''", [$codigo, $pid]);
        // Vincula antes da conta a pagar: se ela falhar, repetir a
        // rota retoma pelo pagamento_id sem gerar outro pagamento.
        pdvDbExec($conn, "UPDATE `{$p}faturamento_os_terceirizados`
            SET pagamento_id = ?, atualizado_usuarios_id = ?,
                atualizado_usuario_nome = ? WHERE id = ?",
            [$pid, $usuarioId ?: null, $usuarioNome, $id]);
        $g = $lancamentoDespesa('faturamento_terceirizados_pagamentos', $pid,
            pmDescricaoLancamento(['origem' => 'Pagamento terceirizado',
                'numero' => $codigo, 'forma' => $forma, 'detalhe' => $descricao,
                'operador' => $usuarioNome,
                'contraparte' => (string)$row['terceirizado_nome']]),
            (string)$row['terceirizado_nome'], $valor, $vencimento, $forma, $obs,
            !empty($body['pago']));
        $pagamento = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_terceirizados_pagamentos`
            WHERE id = ? LIMIT 1", [$pid]);
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_os_terceirizados`
            WHERE id = ? LIMIT 1", [$id]);
        return [201, ['os_terceirizado' => $osTerceirizadoOut($row),
            'item' => $osTerceirizadoOut($row),
            'pagamento' => $pagTerceirizadoOut($pagamento),
            'lancamento_id' => $g['lancamento_id'], 'ja_existia' => false,
            'avisos' => $g['avisos']]];
    }
    case 'faturamento/relatorios': {
        if (!$podeRelatorios) return $err('Relatórios de Faturamento exigem pmFaturamentoRelatorios. Peça a um administrador.', 403);
        $inicio = $dataValida($query['inicio'] ?? null) ?: date('Y-m-d', strtotime('-29 days'));
        $fim = $dataValida($query['fim'] ?? null) ?: date('Y-m-d');
        $iniDt = $inicio . ' 00:00:00'; $fimDt = $fim . ' 23:59:59';
        $num = function (array $rows): array {
            foreach ($rows as &$r) {
                foreach ($r as $k => $v) {
                    if (is_numeric($v) && !in_array($k, ['dia', 'tipo', 'status', 'forma_pagamento', 'operador', 'numero', 'cliente_nome'], true)) $r[$k] = $v + 0;
                }
            }
            unset($r); return $rows;
        };
        $tot = pdvDbOne($conn, "SELECT COUNT(*) lotes, COALESCE(SUM(qtd_sucesso),0) faturados,
                COALESCE(SUM(qtd_erro),0) erros, COALESCE(SUM(total),0) total
            FROM `{$p}faturamento_lotes` WHERE created_at BETWEEN ? AND ?", [$iniDt, $fimDt]) ?: [];
        $porTipo = $num(pdvDbAll($conn, "SELECT tipo, status, COUNT(*) quantidade,
                COALESCE(SUM(valor),0) total FROM `{$p}faturamento_itens`
            WHERE created_at BETWEEN ? AND ? GROUP BY tipo, status ORDER BY tipo, status", [$iniDt, $fimDt]));
        $porOperador = $num(pdvDbAll($conn, "SELECT COALESCE(NULLIF(usuario_nome,''),'—') operador,
                COUNT(*) lotes, COALESCE(SUM(qtd_sucesso),0) faturados, COALESCE(SUM(total),0) total
            FROM `{$p}faturamento_lotes` WHERE created_at BETWEEN ? AND ?
            GROUP BY operador ORDER BY total DESC LIMIT 50", [$iniDt, $fimDt]));
        $porForma = $num(pdvDbAll($conn, "SELECT forma_pagamento, COUNT(*) lotes,
                COALESCE(SUM(qtd_sucesso),0) faturados, COALESCE(SUM(total),0) total
            FROM `{$p}faturamento_lotes` WHERE created_at BETWEEN ? AND ?
            GROUP BY forma_pagamento ORDER BY total DESC", [$iniDt, $fimDt]));
        $linhas = $num(pdvDbAll($conn, "SELECT i.created_at, i.tipo, i.numero, i.cliente_nome,
                i.valor, i.status, i.destino_tipo, i.destino_id, i.lancamento_id, i.erro,
                l.forma_pagamento, l.vencimento, l.recebido,
                COALESCE(NULLIF(l.usuario_nome,''),'—') operador
            FROM `{$p}faturamento_itens` i JOIN `{$p}faturamento_lotes` l ON l.id = i.lote_id
            WHERE i.created_at BETWEEN ? AND ? ORDER BY i.id DESC LIMIT 500", [$iniDt, $fimDt]));
        foreach ($linhas as &$ln) $ln['recebido'] = !empty($ln['recebido']);
        unset($ln);
        $parciaisTot = pdvDbOne($conn, "SELECT COUNT(*) planos,
                COALESCE(SUM(total),0) total FROM `{$p}faturamento_planos`
            WHERE created_at BETWEEN ? AND ?", [$iniDt, $fimDt]) ?: [];
        $parciaisStatus = $num(pdvDbAll($conn, "SELECT status, tipo, COUNT(*) quantidade,
                COALESCE(SUM(total),0) total FROM `{$p}faturamento_planos`
            WHERE created_at BETWEEN ? AND ? GROUP BY status, tipo ORDER BY status, tipo",
            [$iniDt, $fimDt]));
        $parcelasVencer = $num(pdvDbAll($conn, "SELECT pc.vencimento, pc.valor, pc.forma,
                pc.numero_parcela, pl.numero, pl.cliente_nome, pl.tipo
            FROM `{$p}faturamento_parcelas` pc
            JOIN `{$p}faturamento_planos` pl ON pl.id = pc.plano_id
            WHERE pc.status IN ('pendente','vencido') AND pc.lancamento_id IS NOT NULL
              AND pc.vencimento <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
            ORDER BY pc.vencimento ASC LIMIT 100"));
        $adiantamentos = $num(pdvDbAll($conn, "SELECT pl.tipo, COUNT(*) quantidade,
                COALESCE(SUM(pc.valor),0) total FROM `{$p}faturamento_parcelas` pc
            JOIN `{$p}faturamento_planos` pl ON pl.id = pc.plano_id
            WHERE pc.numero_parcela = 0 AND pc.created_at BETWEEN ? AND ?
            GROUP BY pl.tipo", [$iniDt, $fimDt]));
        $holeritesRel = $num(pdvDbAll($conn, "SELECT competencia, financeiro_status,
                COUNT(*) quantidade, COALESCE(SUM(liquido),0) total
            FROM `{$p}faturamento_holerites`
            WHERE status <> 'cancelado' AND created_at BETWEEN ? AND ?
            GROUP BY competencia, financeiro_status ORDER BY competencia DESC",
            [$iniDt, $fimDt]));
        $holeritesLinhas = $num(pdvDbAll($conn, "SELECT codigo, funcionario_nome,
                competencia, total_proventos, total_descontos, liquido,
                forma_pagamento, vencimento, financeiro_status
            FROM `{$p}faturamento_holerites`
            WHERE status <> 'cancelado' AND created_at BETWEEN ? AND ?
            ORDER BY id DESC LIMIT 200", [$iniDt, $fimDt]));
        $terceirizadosRel = $num(pdvDbAll($conn, "SELECT terceirizado_nome,
                financeiro_status, COUNT(*) quantidade, COALESCE(SUM(valor),0) total
            FROM `{$p}faturamento_terceirizados_pagamentos`
            WHERE created_at BETWEEN ? AND ?
            GROUP BY terceirizado_nome, financeiro_status
            ORDER BY total DESC LIMIT 100", [$iniDt, $fimDt]));
        return [200, ['inicio' => $inicio, 'fim' => $fim,
            'holerites' => ['por_competencia' => $holeritesRel, 'linhas' => $holeritesLinhas],
            'terceirizados' => $terceirizadosRel,
            'parciais' => ['planos' => (int)($parciaisTot['planos'] ?? 0),
                'total' => round((float)($parciaisTot['total'] ?? 0), 2),
                'por_status' => $parciaisStatus, 'adiantamentos' => $adiantamentos,
                'parcelas_vencer' => $parcelasVencer],
            'totais' => ['lotes' => (int)($tot['lotes'] ?? 0),
                'faturados' => (int)($tot['faturados'] ?? 0),
                'erros' => (int)($tot['erros'] ?? 0),
                'total' => round((float)($tot['total'] ?? 0), 2)],
            'por_tipo' => $porTipo, 'por_operador' => $porOperador,
            'por_forma' => $porForma, 'linhas' => $linhas]];
    }
    case 'faturamento/parciais': {
        if (!$podeVer) return $err('Sem permissão para Faturamento (pmFaturamento).', 403);
        $limite = max(1, min(100, (int)($query['limite'] ?? 20)));
        $offset = max(0, (int)($query['offset'] ?? 0));
        $statusFiltro = trim((string)($query['status'] ?? ''));
        $busca = mb_substr(trim((string)($query['busca'] ?? '')), 0, 100);
        $where = []; $params = [];
        if ($busca !== '') {
            $where[] = '(numero LIKE ? OR cliente_nome LIKE ? OR id = ?)';
            $params = ['%' . $busca . '%', '%' . $busca . '%', ctype_digit($busca) ? (int)$busca : 0];
        }
        $rows = pdvDbAll($conn, "SELECT id FROM `{$p}faturamento_planos`"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . " ORDER BY id DESC LIMIT " . ($limite + 1) . " OFFSET {$offset}", $params);
        $temMais = count($rows) > $limite;
        $rows = array_slice($rows, 0, $limite);
        $planos = [];
        foreach ($rows as $r) {
            $sincronizarPlano((int)$r['id']);
            $det = $planoDetalhe((int)$r['id']);
            if ($det && ($statusFiltro === '' || $det['status'] === $statusFiltro)) $planos[] = $det;
        }
        $agrupado = [];
        foreach ($planos as $plA) {
            $chaveA = (string)($plA['cliente_id'] ?? 0) . '|' . $plA['cliente_nome'];
            $agrupado[$chaveA] ??= ['cliente_id' => $plA['cliente_id'],
                'cliente_nome' => $plA['cliente_nome'], 'planos' => 0,
                'total' => 0.0, 'saldo_restante' => 0.0];
            $agrupado[$chaveA]['planos']++;
            $agrupado[$chaveA]['total'] = round($agrupado[$chaveA]['total'] + $plA['total'], 2);
            $agrupado[$chaveA]['saldo_restante'] = round($agrupado[$chaveA]['saldo_restante'] + $plA['saldo_restante'], 2);
        }
        return [200, ['planos' => $planos, 'tem_mais' => $temMais,
            'offset' => $offset, 'limite' => $limite,
            'agrupado_por_cliente' => array_values($agrupado)]];
    }
    case 'faturamento/parcial_detalhe': {
        if (!$podeVer) return $err('Sem permissão para Faturamento (pmFaturamento).', 403);
        $planoId = (int)($query['id'] ?? $body['id'] ?? 0);
        if (!$planoId) return $err('Informe o plano (id).');
        $sincronizarPlano($planoId);
        $det = $planoDetalhe($planoId);
        if (!$det) return $err('Plano parcial não encontrado.', 404);
        $det['anexos'] = pdvDbAll($conn, "SELECT id, nome, mime, tamanho, created_at
            FROM `{$p}faturamento_anexos` WHERE plano_id = ? ORDER BY id DESC", [$planoId]);
        $det['cobrancas'] = pdvDbAll($conn, "SELECT id, canal, valor, vencimento, promessa_data,
            status, usuario_nome, created_at FROM `{$p}faturamento_cobrancas`
            WHERE plano_id = ? ORDER BY id DESC LIMIT 20", [$planoId]);
        return [200, ['plano' => $det]];
    }
    case 'faturamento/parcial_criar': {
        if (!$podeFaturar) return $err('Fatura parcial exige pmFaturamentoFaturar. Peça a um administrador.', 403);
        $res = $criarPlanoParcial($body);
        if (empty($res['ok'])) return $err((string)($res['erro'] ?? 'Não foi possível criar a fatura parcial.'));
        return [200, ['plano' => $res['plano'], 'ja_existia' => !empty($res['ja_existia']),
            'avisos' => $res['avisos'] ?? []]];
    }
    case 'faturamento/parcial_restante': {
        // Programar (parcelas) ou baixar de uma vez o saldo ainda não
        // programado do plano. Nunca acima do saldo.
        if (!$podeFaturar) return $err('Programar/baixar restante exige pmFaturamentoFaturar.', 403);
        $planoId = (int)($body['plano_id'] ?? 0);
        if (!$planoId) return $err('Informe o plano (plano_id).');
        $sincronizarPlano($planoId);
        $det = $planoDetalhe($planoId);
        if (!$det) return $err('Plano parcial não encontrado.', 404);
        if (!empty($det['cancelado'])) return $err('Plano cancelado não programa restante. Crie um novo plano se for o caso.', 409);
        $saldo = (float)$det['nao_programado'];
        if ($saldo <= 0) {
            return [200, ['plano' => $det, 'avisos' => ['Restante já programado/faturado; nada a programar de novo.']]];
        }
        $parcelasQtd = max(1, min(12, (int)($body['parcelas'] ?? 1)));
        $forma = trim((string)($body['forma_restante'] ?? $body['forma'] ?? 'Boleto'));
        if (!in_array($forma, $formasLanc, true)) $forma = 'Boleto';
        $vencInicial = $dataValida($body['vencimento_inicial'] ?? null) ?: date('Y-m-d');
        $intervalo = max(1, min(365, (int)($body['intervalo_dias'] ?? $config['intervalo_parcelas_dias'])));
        $baixarAgora = !empty($body['recebido']) && $parcelasQtd === 1;
        $maxParcela = (int)pdvDbOne($conn, "SELECT COALESCE(MAX(numero_parcela),0) m
            FROM `{$p}faturamento_parcelas` WHERE plano_id = ?", [$planoId])['m'];
        $centavos = (int)round($saldo * 100);
        $baseParcela = intdiv($centavos, $parcelasQtd);
        for ($i = 1; $i <= $parcelasQtd; $i++) {
            $valorCent = $i === $parcelasQtd
                ? $centavos - $baseParcela * ($parcelasQtd - 1) : $baseParcela;
            $venc = date('Y-m-d', strtotime($vencInicial . ' +' . (($i - 1) * $intervalo) . ' days'));
            pdvDbExec($conn, "INSERT INTO `{$p}faturamento_parcelas`
                (plano_id, numero_parcela, valor, vencimento, forma, status)
                VALUES (?, ?, ?, ?, ?, ?)",
                [$planoId, $maxParcela + $i, $valorCent / 100, $venc, $forma,
                 $baixarAgora ? 'pago' : 'pendente']);
        }
        $g = $gerarLancamentosPlano($planoId);
        return [200, ['plano' => $planoDetalhe($planoId), 'avisos' => $g['avisos']]];
    }
    case 'faturamento/parcial_baixar': {
        // Baixa parcela(s) pendente(s) do plano na base (PATCH
        // lancamentos). Repetir não baixa de novo.
        if (!$podeBaixar) return $err('Baixar parcela exige a permissão pmFaturamentoBaixar (separada de faturar). Peça a um administrador.', 403);
        $planoId = (int)($body['plano_id'] ?? 0);
        $parcelaId = (int)($body['parcela_id'] ?? 0);
        if (!$planoId) return $err('Informe o plano (plano_id).');
        $sincronizarPlano($planoId);
        $sql = "SELECT * FROM `{$p}faturamento_parcelas` WHERE plano_id = ?
            AND status IN ('pendente','vencido') AND lancamento_id IS NOT NULL"
            . ($parcelaId ? ' AND id = ?' : '') . ' ORDER BY numero_parcela';
        $pendentes = pdvDbAll($conn, $sql, $parcelaId ? [$planoId, $parcelaId] : [$planoId]);
        if (!$pendentes) {
            return [200, ['plano' => $planoDetalhe($planoId),
                'avisos' => ['Nenhuma parcela pendente para baixar (já baixada ou sem lançamento).']]];
        }
        $dataPagamento = $dataValida($body['data_pagamento'] ?? null) ?: date('Y-m-d');
        $avisos = []; $baixadas = 0;
        $aplicarAcrescimo = !empty($body['aplicar_acrescimo']);
        foreach ($pendentes as $pc) {
            $forma = trim((string)($body['forma'] ?? $pc['forma'] ?? 'Pix'));
            if (!in_array($forma, $formasLanc, true)) $forma = (string)$pc['forma'];
            $corpoBaixa = ['pago' => true, 'data_pagamento' => $dataPagamento, 'forma_pagamento' => $forma];
            $ac = $acrescimo((float)$pc['valor'], $pc['vencimento'], $dataPagamento);
            if ($aplicarAcrescimo && $ac['acrescimo'] > 0) {
                $corpoBaixa['valor'] = number_format($ac['total_atualizado'], 2, '.', '');
            }
            $r = maposApiRequest($db, $cfg, $ctxFull, 'PATCH', 'lancamentos/' . (int)$pc['lancamento_id'], $corpoBaixa);
            if (!$r['ok']) {
                $avisos[] = 'Parcela ' . (int)$pc['numero_parcela'] . ' não baixada na base (HTTP '
                    . $r['status'] . '). Tente de novo.';
                continue;
            }
            pdvDbExec($conn, "UPDATE `{$p}faturamento_parcelas` SET status = 'pago', forma = ?,
                acrescimo = ?, baixado_em = NOW() WHERE id = ?",
                [$forma, $aplicarAcrescimo ? $ac['acrescimo'] : 0, (int)$pc['id']]);
            if ($aplicarAcrescimo && $ac['acrescimo'] > 0) {
                $avisos[] = 'Parcela ' . (int)$pc['numero_parcela'] . ' baixada com acréscimo de R$ '
                    . number_format($ac['acrescimo'], 2, ',', '.') . ' (multa R$ '
                    . number_format($ac['multa'], 2, ',', '.') . ' + juros R$ '
                    . number_format($ac['juros'], 2, ',', '.') . ', ' . $ac['dias_atraso'] . ' dia(s) de atraso).';
            }
            $baixadas++;
        }
        $det = $planoDetalhe($planoId);
        if ($det && $det['status'] === 'quitado' && $det['origem_tipo'] === 'pedido' && $det['origem_id']) {
            $conn->query("UPDATE `{$p}pedidos` SET faturado_em = COALESCE(faturado_em, NOW()), status = 'Faturado' WHERE id = " . (int)$det['origem_id']);
        }
        return [200, ['plano' => $det, 'baixadas' => $baixadas, 'avisos' => $avisos]];
    }
    case 'faturamento/lote_detalhe': {
        if (!$podeVer) return $err('Sem permissão para Faturamento (pmFaturamento).', 403);
        $loteId = (int)($query['id'] ?? 0);
        $lote = $loteId ? pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_lotes` WHERE id = ? LIMIT 1", [$loteId]) : null;
        if (!$lote) return $err('Lote não encontrado.', 404);
        unset($lote['uuid']);
        $lote['total'] = round((float)$lote['total'], 2);
        $lote['recebido'] = !empty($lote['recebido']);
        $itens = pdvDbAll($conn, "SELECT * FROM `{$p}faturamento_itens` WHERE lote_id = ? ORDER BY id", [$loteId]);
        $agrupado = [];
        foreach ($itens as &$it) {
            $it['valor'] = round((float)$it['valor'], 2);
            $chaveA = (string)($it['cliente_id'] ?? 0) . '|' . $it['cliente_nome'];
            $agrupado[$chaveA] ??= ['cliente_id' => $it['cliente_id'] === null ? null : (int)$it['cliente_id'],
                'cliente_nome' => $it['cliente_nome'], 'quantidade' => 0, 'total' => 0.0];
            $agrupado[$chaveA]['quantidade']++;
            if ($it['status'] === 'sucesso') $agrupado[$chaveA]['total'] = round($agrupado[$chaveA]['total'] + $it['valor'], 2);
        }
        unset($it);
        return [200, ['lote' => $lote, 'itens' => $itens,
            'agrupado_por_cliente' => array_values($agrupado)]];
    }
    case 'faturamento/lote_desfazer': {
        // Estorno guiado do lote: exclui os lançamentos gerados (a
        // base desfaz o faturamento da venda/OS), estorna uso de
        // crediário e libera pedido. Item a item, retomável: repetir
        // continua de onde parou sem duplicar estorno.
        if (!$podeEstornar) return $err('Desfazer lote exige a permissão pmFaturamentoEstornar. Peça a um administrador.', 403);
        $loteId = (int)($body['lote_id'] ?? $body['id'] ?? 0);
        $motivo = $textoFat($body['motivo'] ?? '', 500);
        if (!$loteId) return $err('Informe o lote (lote_id).');
        if ($motivo === '') return $err('Informe o motivo do estorno do lote.');
        $lote = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_lotes` WHERE id = ? LIMIT 1", [$loteId]);
        if (!$lote) return $err('Lote não encontrado.', 404);
        if (!empty($lote['desfeito_em'])) {
            return [200, ['lote_id' => $loteId, 'status' => 'desfeito',
                'avisos' => ['Este lote já estava desfeito: nada foi estornado de novo.']]];
        }
        $itens = pdvDbAll($conn, "SELECT * FROM `{$p}faturamento_itens`
            WHERE lote_id = ? AND status = 'sucesso' ORDER BY id", [$loteId]);
        $avisos = []; $desfeitos = 0; $pendentes = 0;
        foreach ($itens as $it) {
            $okItem = true;
            if (!empty($it['lancamento_id'])) {
                $r = maposApiRequest($db, $cfg, $ctxFull, 'DELETE', 'lancamentos/' . (int)$it['lancamento_id']);
                if (!$r['ok'] && $r['status'] !== 404) {
                    $okItem = false; $pendentes++;
                    $avisos[] = $it['numero'] . ': lançamento #' . (int)$it['lancamento_id']
                        . ' não excluído na base (HTTP ' . $r['status'] . '). Repita o desfazer para retomar.';
                }
            }
            if ($okItem && ($lote['forma_pagamento'] ?? '') === 'Crediário do Cliente'
                && $crediarioOk && !empty($it['cliente_id'])) {
                $destTipo = (string)($it['destino_tipo'] ?: $it['tipo']);
                $destId = (int)($it['destino_id'] ?: $it['registro_id']);
                $uso = pdvDbOne($conn, "SELECT * FROM `{$p}crediario_movimentacoes`
                    WHERE uuid = ? LIMIT 1", ['nativo-uso-' . $destTipo . '-' . $destId]);
                if ($uso) {
                    ensureCrediarioSchema($conn, $p);
                    crediarioRegistrarMov($conn, $p, [
                        'uuid' => 'lote-desfazer-' . $loteId . '-' . $destTipo . '-' . $destId,
                        'cliente_id' => (int)$uso['cliente_id'], 'cliente_nome' => $uso['cliente_nome'],
                        'tipo' => 'estorno', 'valor_centavos' => (int)$uso['valor_centavos'],
                        'efeito_saldo_centavos' => -(int)$uso['efeito_saldo_centavos'],
                        'forma' => 'pagar_depois', 'origem_tipo' => $destTipo, 'origem_id' => $destId,
                        'descricao' => 'Estorno do crediário · lote #' . $loteId . ' desfeito',
                        'observacao' => $motivo, 'estorno_de_id' => (int)$uso['id'],
                        'usuario_id' => $usuarioId ?: null, 'usuario_nome' => $usuarioNome ?: null]);
                }
            }
            if ($okItem && $it['tipo'] === 'pedido' && $pedidosOk) {
                $conn->query("UPDATE `{$p}pedidos` SET faturado_em = NULL WHERE id = " . (int)$it['registro_id']);
            }
            if ($okItem) {
                pdvDbExec($conn, "UPDATE `{$p}faturamento_itens` SET status = 'estornado',
                    erro = ? WHERE id = ?", ['Lote desfeito: ' . $motivo, (int)$it['id']]);
                $desfeitos++;
            }
        }
        if ($pendentes === 0) {
            pdvDbExec($conn, "UPDATE `{$p}faturamento_lotes` SET status = 'desfeito',
                desfeito_em = NOW(), desfeito_motivo = ? WHERE id = ?", [$motivo, $loteId]);
            $avisos[] = 'Lote desfeito: ' . $desfeitos . ' item(ns) estornado(s). '
                . 'Venda/OS voltaram a faturáveis na base.';
        } else {
            $avisos[] = 'Desfazer parcial: ' . $desfeitos . ' item(ns) estornado(s), '
                . $pendentes . ' pendente(s). Repita para retomar sem duplicar.';
        }
        return [200, ['lote_id' => $loteId, 'desfeitos' => $desfeitos,
            'pendentes' => $pendentes, 'avisos' => $avisos]];
    }
    case 'faturamento/parcial_prorrogar': {
        if (!$podeFaturar && !$podeBaixar) return $err('Prorrogar parcela exige pmFaturamentoFaturar ou pmFaturamentoBaixar.', 403);
        $parcelaId = (int)($body['parcela_id'] ?? 0);
        $novaData = $dataValida($body['nova_data'] ?? $body['vencimento'] ?? null);
        if (!$parcelaId || !$novaData) return $err('Informe a parcela e a nova data de vencimento.');
        $pc = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_parcelas` WHERE id = ? LIMIT 1", [$parcelaId]);
        if (!$pc) return $err('Parcela não encontrada.', 404);
        if (!in_array((string)$pc['status'], ['pendente', 'vencido'], true)) {
            return $err('Só parcela pendente/vencida prorroga (esta está ' . $pc['status'] . ').', 409);
        }
        $avisos = [];
        if (!empty($pc['lancamento_id'])) {
            $r = maposApiRequest($db, $cfg, $ctxFull, 'PATCH', 'lancamentos/' . (int)$pc['lancamento_id'],
                ['data_vencimento' => $novaData]);
            if (!$r['ok']) return [502, ['code' => 'MAPOS_API_ERROR',
                'message' => 'A base não aceitou prorrogar o lançamento (HTTP ' . $r['status'] . '). Nada foi alterado.']];
        }
        $statusNovo = $novaData < date('Y-m-d') ? 'vencido' : 'pendente';
        pdvDbExec($conn, "UPDATE `{$p}faturamento_parcelas` SET vencimento = ?, status = ? WHERE id = ?",
            [$novaData, $statusNovo, $parcelaId]);
        $avisos[] = 'Parcela prorrogada para ' . date('d/m/Y', strtotime($novaData)) . '.';
        return [200, ['plano' => $planoDetalhe((int)$pc['plano_id']), 'avisos' => $avisos]];
    }
    case 'faturamento/parcial_renegociar': {
        // Reprograma o saldo pendente (parcelas não pagas + não
        // programado) em novas parcelas. Lançamentos pendentes são
        // excluídos na base; pagos ficam intactos. Idempotente pelo
        // uuid da operação.
        if (!$podeFaturar) return $err('Renegociar plano exige pmFaturamentoFaturar.', 403);
        $planoId = (int)($body['plano_id'] ?? 0);
        $uuidOp = $textoFat($body['uuid'] ?? '', 64);
        if (!$planoId) return $err('Informe o plano (plano_id).');
        $sincronizarPlano($planoId);
        $det = $planoDetalhe($planoId);
        if (!$det) return $err('Plano parcial não encontrado.', 404);
        if (!empty($det['cancelado'])) return $err('Plano cancelado não renegocia.', 409);
        if ($uuidOp !== '' && $operacaoRegistrar($uuidOp, 'renegociar', $planoId, 'Renegociação do plano #' . $planoId)) {
            return [200, ['plano' => $det, 'ja_existia' => true,
                'avisos' => ['Esta renegociação já foi aplicada: nada foi reprogramado de novo.']]];
        }
        $pendentes = pdvDbAll($conn, "SELECT * FROM `{$p}faturamento_parcelas`
            WHERE plano_id = ? AND status IN ('pendente','vencido') ORDER BY numero_parcela", [$planoId]);
        $saldo = round(array_sum(array_map(fn($pc) => (float)$pc['valor'], $pendentes))
            + (float)$det['nao_programado'], 2);
        if ($saldo <= 0) {
            return [200, ['plano' => $det, 'avisos' => ['Sem saldo pendente para renegociar (plano quitado).']]];
        }
        foreach ($pendentes as $pc) {
            if (!empty($pc['lancamento_id'])) {
                $r = maposApiRequest($db, $cfg, $ctxFull, 'DELETE', 'lancamentos/' . (int)$pc['lancamento_id']);
                if (!$r['ok'] && $r['status'] !== 404) {
                    return [502, ['code' => 'MAPOS_API_ERROR',
                        'message' => 'Não foi possível excluir o lançamento da parcela '
                            . (int)$pc['numero_parcela'] . ' na base (HTTP ' . $r['status']
                            . '). Renegociação interrompida sem reprogramar; tente de novo.']];
                }
            }
        }
        pdvDbExec($conn, "DELETE FROM `{$p}faturamento_parcelas`
            WHERE plano_id = ? AND status IN ('pendente','vencido')", [$planoId]);
        $parcelasQtd = max(1, min(12, (int)($body['parcelas'] ?? 1)));
        $forma = trim((string)($body['forma_restante'] ?? $body['forma'] ?? 'Boleto'));
        if (!in_array($forma, $formasLanc, true)) $forma = 'Boleto';
        $vencInicial = $dataValida($body['vencimento_inicial'] ?? null) ?: date('Y-m-d', strtotime('+30 days'));
        $intervalo = max(1, min(365, (int)($body['intervalo_dias'] ?? $config['intervalo_parcelas_dias'])));
        $maxParcela = (int)pdvDbOne($conn, "SELECT COALESCE(MAX(numero_parcela),0) m
            FROM `{$p}faturamento_parcelas` WHERE plano_id = ?", [$planoId])['m'];
        $centavos = (int)round($saldo * 100);
        $baseParcela = intdiv($centavos, $parcelasQtd);
        for ($i = 1; $i <= $parcelasQtd; $i++) {
            $valorCent = $i === $parcelasQtd ? $centavos - $baseParcela * ($parcelasQtd - 1) : $baseParcela;
            $venc = date('Y-m-d', strtotime($vencInicial . ' +' . (($i - 1) * $intervalo) . ' days'));
            pdvDbExec($conn, "INSERT INTO `{$p}faturamento_parcelas`
                (plano_id, numero_parcela, valor, vencimento, forma, status)
                VALUES (?, ?, ?, ?, ?, 'pendente')",
                [$planoId, $maxParcela + $i, $valorCent / 100, $venc, $forma]);
        }
        $g = $gerarLancamentosPlano($planoId);
        return [200, ['plano' => $planoDetalhe($planoId),
            'avisos' => array_merge(['Saldo de R$ ' . number_format($saldo, 2, ',', '.')
                . ' renegociado em ' . $parcelasQtd . ' parcela(s).'], $g['avisos'])]];
    }
    case 'faturamento/parcial_cancelar': {
        if (!$podeEstornar) return $err('Cancelar plano exige a permissão pmFaturamentoEstornar.', 403);
        $planoId = (int)($body['plano_id'] ?? 0);
        $motivo = $textoFat($body['motivo'] ?? '', 500);
        if (!$planoId) return $err('Informe o plano (plano_id).');
        if ($motivo === '') return $err('Informe o motivo do cancelamento.');
        $sincronizarPlano($planoId);
        $det = $planoDetalhe($planoId);
        if (!$det) return $err('Plano parcial não encontrado.', 404);
        if (!empty($det['cancelado'])) {
            return [200, ['plano' => $det, 'avisos' => ['Plano já estava cancelado.']]];
        }
        if ((float)$det['pago'] > 0) {
            return $err('Plano com R$ ' . number_format((float)$det['pago'], 2, ',', '.')
                . ' já pago não cancela direto: estorne a baixa das parcelas pagas primeiro '
                . '(botão Estornar baixa) e depois cancele.', 409);
        }
        $pendentes = pdvDbAll($conn, "SELECT * FROM `{$p}faturamento_parcelas`
            WHERE plano_id = ? AND status IN ('pendente','vencido')", [$planoId]);
        foreach ($pendentes as $pc) {
            if (!empty($pc['lancamento_id'])) {
                $r = maposApiRequest($db, $cfg, $ctxFull, 'DELETE', 'lancamentos/' . (int)$pc['lancamento_id']);
                if (!$r['ok'] && $r['status'] !== 404) {
                    return [502, ['code' => 'MAPOS_API_ERROR',
                        'message' => 'Lançamento da parcela ' . (int)$pc['numero_parcela']
                            . ' não excluído na base (HTTP ' . $r['status'] . '). Cancelamento interrompido; tente de novo.']];
                }
            }
        }
        pdvDbExec($conn, "UPDATE `{$p}faturamento_parcelas` SET status = 'cancelada'
            WHERE plano_id = ? AND status IN ('pendente','vencido')", [$planoId]);
        pdvDbExec($conn, "UPDATE `{$p}faturamento_planos` SET status = 'cancelado',
            cancelado_em = NOW(), cancelado_motivo = ? WHERE id = ?", [$motivo, $planoId]);
        return [200, ['plano' => $planoDetalhe($planoId),
            'avisos' => ['Plano cancelado e lançamentos pendentes excluídos na base.']]];
    }
    case 'faturamento/parcial_estornar_baixa': {
        if (!$podeEstornar) return $err('Estornar baixa exige a permissão pmFaturamentoEstornar.', 403);
        $parcelaId = (int)($body['parcela_id'] ?? 0);
        $motivo = $textoFat($body['motivo'] ?? '', 500);
        if (!$parcelaId) return $err('Informe a parcela (parcela_id).');
        if ($motivo === '') return $err('Informe o motivo do estorno da baixa.');
        $pc = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_parcelas` WHERE id = ? LIMIT 1", [$parcelaId]);
        if (!$pc) return $err('Parcela não encontrada.', 404);
        if ((string)$pc['status'] !== 'pago') {
            return [200, ['plano' => $planoDetalhe((int)$pc['plano_id']),
                'avisos' => ['Parcela não está paga: nada a estornar.']]];
        }
        if (!empty($pc['lancamento_id'])) {
            $corpo = ['pago' => false];
            if ((float)($pc['acrescimo'] ?? 0) > 0) {
                $corpo['valor'] = number_format((float)$pc['valor'], 2, '.', '');
            }
            $r = maposApiRequest($db, $cfg, $ctxFull, 'PATCH', 'lancamentos/' . (int)$pc['lancamento_id'], $corpo);
            if (!$r['ok']) {
                return [502, ['code' => 'MAPOS_API_ERROR',
                    'message' => 'A base não reabriu o lançamento (HTTP ' . $r['status']
                        . '). Confira o controle de baixa da base e tente de novo.']];
            }
        }
        $statusNovo = ($pc['vencimento'] && $pc['vencimento'] < date('Y-m-d')) ? 'vencido' : 'pendente';
        pdvDbExec($conn, "UPDATE `{$p}faturamento_parcelas` SET status = ?, acrescimo = 0,
            baixado_em = NULL, erro = ? WHERE id = ?",
            [$statusNovo, 'Baixa estornada: ' . $motivo, $parcelaId]);
        return [200, ['plano' => $planoDetalhe((int)$pc['plano_id']),
            'avisos' => ['Baixa estornada: parcela voltou a ' . $statusNovo . '.']]];
    }
    case 'faturamento/vencidos': {
        if (!$podeCobrar && !$podeVer) return $err('Cobrança exige a permissão pmFaturamentoCobrar.', 403);
        $dias = max(0, min(90, (int)($query['dias'] ?? 7)));
        $rows = pdvDbAll($conn, "SELECT pc.id parcela_id, pc.plano_id, pc.numero_parcela,
                pc.valor, pc.vencimento, pc.forma, pc.status, pl.numero, pl.cliente_id,
                pl.cliente_nome, pl.tipo, pl.origem_tipo
            FROM `{$p}faturamento_parcelas` pc
            JOIN `{$p}faturamento_planos` pl ON pl.id = pc.plano_id
            WHERE pc.status IN ('pendente','vencido') AND pc.lancamento_id IS NOT NULL
              AND pl.cancelado_em IS NULL AND pl.tipo = 'receita'
              AND pc.vencimento <= DATE_ADD(CURDATE(), INTERVAL {$dias} DAY)
            ORDER BY pc.vencimento ASC LIMIT 200");
        $telefones = [];
        $itens = []; $agrupado = [];
        foreach ($rows as $row) {
            $ac = $acrescimo((float)$row['valor'], $row['vencimento']);
            $cid = $row['cliente_id'] === null ? null : (int)$row['cliente_id'];
            if ($cid && !array_key_exists($cid, $telefones)) $telefones[$cid] = $telefoneCliente($cid);
            $item = ['parcela_id' => (int)$row['parcela_id'], 'plano_id' => (int)$row['plano_id'],
                'numero' => $row['numero'], 'numero_parcela' => (int)$row['numero_parcela'],
                'cliente_id' => $cid, 'cliente_nome' => $row['cliente_nome'],
                'telefone' => $cid ? ($telefones[$cid] ?? '') : '',
                'valor' => round((float)$row['valor'], 2), 'vencimento' => $row['vencimento'],
                'forma' => $row['forma']] + $ac;
            $itens[] = $item;
            $chaveA = (string)($cid ?? 0) . '|' . $row['cliente_nome'];
            $agrupado[$chaveA] ??= ['cliente_id' => $cid, 'cliente_nome' => $row['cliente_nome'],
                'telefone' => $item['telefone'], 'parcelas' => 0, 'total' => 0.0,
                'total_atualizado' => 0.0, 'vencido' => 0.0];
            $agrupado[$chaveA]['parcelas']++;
            $agrupado[$chaveA]['total'] = round($agrupado[$chaveA]['total'] + $item['valor'], 2);
            $agrupado[$chaveA]['total_atualizado'] = round($agrupado[$chaveA]['total_atualizado'] + $item['total_atualizado'], 2);
            if ($ac['dias_atraso'] > 0) $agrupado[$chaveA]['vencido'] = round($agrupado[$chaveA]['vencido'] + $item['total_atualizado'], 2);
        }
        return [200, ['itens' => $itens, 'agrupado_por_cliente' => array_values($agrupado),
            'juros_mes_pct' => $config['juros_mes_pct'], 'multa_pct' => $config['multa_pct'],
            'pix_chave' => $config['pix_chave']]];
    }
    case 'faturamento/cobranca_registrar': {
        if (!$podeCobrar) return $err('Registrar cobrança exige a permissão pmFaturamentoCobrar.', 403);
        $planoId = (int)($body['plano_id'] ?? 0);
        $parcelaId = (int)($body['parcela_id'] ?? 0);
        $uuid = $textoFat($body['uuid'] ?? '', 64);
        if ($uuid !== '') {
            $ja = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_cobrancas` WHERE uuid = ? LIMIT 1", [$uuid]);
            if ($ja) {
                return [200, ['cobranca' => $ja, 'ja_existia' => true,
                    'whatsapp_link' => $linkWhatsapp((string)$ja['telefone'], (string)$ja['mensagem']),
                    'avisos' => ['Cobrança já registrada: nada duplicado.']]];
            }
        }
        $plano = $planoId ? pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_planos` WHERE id = ? LIMIT 1", [$planoId]) : null;
        $parcela = $parcelaId ? pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_parcelas` WHERE id = ? LIMIT 1", [$parcelaId]) : null;
        if (!$plano && $parcela) {
            $plano = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_planos` WHERE id = ? LIMIT 1", [(int)$parcela['plano_id']]);
            $planoId = (int)$parcela['plano_id'];
        }
        if (!$plano) return $err('Informe o plano/parcela da cobrança.', 404);
        $valor = $parcela ? (float)$parcela['valor'] : (float)($body['valor'] ?? 0);
        $vencimento = $parcela['vencimento'] ?? $dataValida($body['vencimento'] ?? null);
        $ac = $acrescimo($valor, $vencimento);
        $clienteId = $plano['cliente_id'] === null ? null : (int)$plano['cliente_id'];
        $telefone = $textoFat($body['telefone'] ?? '', 30) ?: $telefoneCliente($clienteId);
        $promessa = $dataValida($body['promessa_data'] ?? null);
        $mensagem = $textoFat($body['mensagem'] ?? '', 1000);
        if ($mensagem === '') {
            $mensagem = 'Olá, ' . ($plano['cliente_nome'] ?: 'cliente') . '! '
                . ($ac['dias_atraso'] > 0 ? 'Sua parcela de ' : 'Lembrete da parcela de ')
                . 'R$ ' . number_format($ac['total_atualizado'], 2, ',', '.')
                . ' (' . $plano['numero'] . ($parcela ? ', parcela ' . (int)$parcela['numero_parcela'] : '') . ') '
                . ($ac['dias_atraso'] > 0
                    ? 'venceu em ' . date('d/m/Y', strtotime((string)$vencimento)) . ' (' . $ac['dias_atraso'] . ' dia(s) de atraso, já com multa/juros). '
                    : 'vence em ' . ($vencimento ? date('d/m/Y', strtotime((string)$vencimento)) : 'breve') . '. ')
                . ($config['pix_chave'] !== '' ? 'Pix para pagamento: ' . $config['pix_chave'] . '. ' : '')
                . 'Qualquer dúvida, estamos à disposição. Obrigado!';
        }
        $cid = pdvDbExec($conn, "INSERT INTO `{$p}faturamento_cobrancas`
            (uuid, plano_id, parcela_id, cliente_id, cliente_nome, telefone, canal, valor,
             vencimento, mensagem, promessa_data, usuarios_id, usuario_nome)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$uuid !== '' ? $uuid : null, $planoId ?: null, $parcelaId ?: null, $clienteId,
             (string)$plano['cliente_nome'], $telefone,
             in_array(($body['canal'] ?? ''), ['whatsapp', 'telefone', 'email', 'presencial'], true)
                 ? (string)$body['canal'] : 'whatsapp',
             $ac['total_atualizado'], $vencimento, $mensagem, $promessa,
             $usuarioId ?: null, $usuarioNome]);
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_cobrancas` WHERE id = ? LIMIT 1", [$cid]);
        return [201, ['cobranca' => $row, 'mensagem' => $mensagem,
            'whatsapp_link' => $linkWhatsapp($telefone, $mensagem),
            'avisos' => $telefone === '' ? ['Cliente sem telefone cadastrado: cobrança registrada, mas sem link de WhatsApp.'] : []]];
    }
    case 'faturamento/cobrancas': {
        if (!$podeCobrar && !$podeVer) return $err('Cobrança exige a permissão pmFaturamentoCobrar.', 403);
        $limite = max(1, min(100, (int)($query['limite'] ?? 30)));
        $rows = pdvDbAll($conn, "SELECT * FROM `{$p}faturamento_cobrancas`
            ORDER BY id DESC LIMIT {$limite}");
        return [200, ['cobrancas' => $rows]];
    }
    case 'faturamento/recibo': {
        // Dados p/ recibo imprimível (parcela/lote/holerite/terceirizado).
        $tipoRecibo = trim((string)($query['tipo'] ?? 'parcela'));
        $idRecibo = (int)($query['id'] ?? 0);
        if (!$idRecibo) return $err('Informe o registro do recibo (id).');
        if (in_array($tipoRecibo, ['holerite', 'terceirizado', 'vale'], true) && !$podeFinanceiro) {
            return $err('Recibo financeiro exige pmFaturamentoFinanceiro ou administrador.', 403);
        }
        if (!in_array($tipoRecibo, ['holerite', 'terceirizado', 'vale'], true) && !$podeVer) {
            return $err('Sem permissão para Faturamento (pmFaturamento).', 403);
        }
        $recibo = null;
        if ($tipoRecibo === 'parcela') {
            $pc = pdvDbOne($conn, "SELECT pc.*, pl.numero, pl.cliente_nome, pl.tipo
                FROM `{$p}faturamento_parcelas` pc JOIN `{$p}faturamento_planos` pl ON pl.id = pc.plano_id
                WHERE pc.id = ? LIMIT 1", [$idRecibo]);
            if (!$pc) return $err('Parcela não encontrada.', 404);
            $recibo = ['titulo' => 'Recibo de pagamento', 'numero' => 'REC-P' . $idRecibo,
                'contraparte' => $pc['cliente_nome'],
                'descricao' => $pc['numero'] . ' · ' . ((int)$pc['numero_parcela'] === 0
                    ? 'Adiantamento' : 'Parcela ' . (int)$pc['numero_parcela']),
                'valor' => round((float)$pc['valor'] + (float)($pc['acrescimo'] ?? 0), 2),
                'forma' => $pc['forma'], 'vencimento' => $pc['vencimento'],
                'status' => $pc['status'], 'data' => $pc['baixado_em'] ?: $pc['updated_at']];
        } elseif ($tipoRecibo === 'lote') {
            $lote = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_lotes` WHERE id = ? LIMIT 1", [$idRecibo]);
            if (!$lote) return $err('Lote não encontrado.', 404);
            $itens = pdvDbAll($conn, "SELECT numero, cliente_nome, valor, status
                FROM `{$p}faturamento_itens` WHERE lote_id = ? ORDER BY id", [$idRecibo]);
            $recibo = ['titulo' => 'Recibo de faturamento em lote', 'numero' => 'REC-L' . $idRecibo,
                'contraparte' => '', 'descricao' => 'Lote #' . $idRecibo . ' · ' . $lote['qtd_sucesso'] . ' faturado(s)',
                'valor' => round((float)$lote['total'], 2), 'forma' => $lote['forma_pagamento'],
                'vencimento' => $lote['vencimento'], 'status' => $lote['status'],
                'data' => $lote['created_at'], 'itens' => $itens,
                'conta_destino' => (string)($lote['conta_destino'] ?? ''),
                'categoria' => (string)($lote['categoria'] ?? '')];
        } elseif ($tipoRecibo === 'holerite') {
            $row = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_holerites` WHERE id = ? LIMIT 1", [$idRecibo]);
            if (!$row) return $err('Holerite não encontrado.', 404);
            $h = $holeriteOut($row);
            $recibo = ['titulo' => 'Holerite', 'numero' => $h['codigo'],
                'contraparte' => $h['funcionario_nome'],
                'descricao' => 'Competência ' . $h['competencia'] . ' · ' . $h['cargo'],
                'valor' => $h['liquido'], 'forma' => $h['forma_pagamento'],
                'vencimento' => $h['vencimento'], 'status' => $h['financeiro_status'],
                'data' => $h['created_at'], 'itens' => $h['itens'],
                'total_proventos' => $h['total_proventos'], 'total_descontos' => $h['total_descontos']];
        } elseif ($tipoRecibo === 'vale') {
            $row = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_vales` WHERE id = ? LIMIT 1", [$idRecibo]);
            if (!$row) return $err('Vale não encontrado.', 404);
            $recibo = ['titulo' => 'Recibo de vale/adiantamento', 'numero' => (string)$row['codigo'],
                'contraparte' => (string)$row['funcionario_nome'],
                'descricao' => 'Vale da competência ' . $row['competencia']
                    . ($row['observacoes'] !== '' ? ' · ' . $row['observacoes'] : ''),
                'valor' => round((float)$row['valor'], 2), 'forma' => $row['forma_pagamento'],
                'vencimento' => $row['vencimento'], 'status' => $row['status'],
                'data' => $row['created_at']];
        } else {
            $row = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_terceirizados_pagamentos` WHERE id = ? LIMIT 1", [$idRecibo]);
            if (!$row) return $err('Pagamento não encontrado.', 404);
            $recibo = ['titulo' => 'Recibo de pagamento a terceirizado', 'numero' => (string)$row['codigo'],
                'contraparte' => (string)$row['terceirizado_nome'],
                'descricao' => (string)$row['descricao'],
                'valor' => round((float)$row['valor'], 2), 'forma' => $row['forma_pagamento'],
                'vencimento' => $row['vencimento'], 'status' => $row['financeiro_status'],
                'data' => $row['created_at']];
        }
        $recibo['pix_chave'] = $config['pix_chave'];
        $recibo['emitido_por'] = $usuarioNome;
        $recibo['emitido_em'] = date('Y-m-d H:i:s');
        return [200, ['recibo' => $recibo]];
    }
    case 'faturamento/exportar': {
        if (!$podeExportar) return $err('Exportar exige a permissão pmFaturamentoExportar. Peça a um administrador.', 403);
        $formato = strtolower(trim((string)($query['formato'] ?? 'csv')));
        if (!in_array($formato, ['csv', 'xls'], true)) return $err('Formato inválido: use csv ou xls.');
        $tipoExp = trim((string)($query['tipo'] ?? 'lotes'));
        $inicio = $dataValida($query['inicio'] ?? null) ?: date('Y-m-d', strtotime('-29 days'));
        $fim = $dataValida($query['fim'] ?? null) ?: date('Y-m-d');
        $iniDt = $inicio . ' 00:00:00'; $fimDt = $fim . ' 23:59:59';
        if ($tipoExp === 'parcelas') {
            $rows = pdvDbAll($conn, "SELECT pl.numero, pl.cliente_nome, pc.numero_parcela,
                    pc.valor, pc.acrescimo, pc.vencimento, pc.forma, pc.status, pc.lancamento_id
                FROM `{$p}faturamento_parcelas` pc JOIN `{$p}faturamento_planos` pl ON pl.id = pc.plano_id
                WHERE pc.created_at BETWEEN ? AND ? ORDER BY pc.vencimento, pc.id LIMIT 5000",
                [$iniDt, $fimDt]);
            $arquivo = $exportarArquivo('faturamento-parcelas-' . $inicio . '-a-' . $fim,
                ['Origem', 'Cliente/Fornecedor', 'Parcela', 'Valor', 'Acréscimo', 'Vencimento', 'Forma', 'Status', 'Lançamento'],
                array_map(fn($r) => [$r['numero'], $r['cliente_nome'], (int)$r['numero_parcela'],
                    (float)$r['valor'], (float)($r['acrescimo'] ?? 0), $r['vencimento'],
                    $r['forma'], $r['status'], $r['lancamento_id']], $rows), $formato);
        } elseif ($tipoExp === 'parciais') {
            $rows = pdvDbAll($conn, "SELECT numero, cliente_nome, tipo, total, status,
                    conta_destino, categoria, usuario_nome, created_at
                FROM `{$p}faturamento_planos` WHERE created_at BETWEEN ? AND ?
                ORDER BY id DESC LIMIT 5000", [$iniDt, $fimDt]);
            $arquivo = $exportarArquivo('faturamento-parciais-' . $inicio . '-a-' . $fim,
                ['Origem', 'Cliente/Fornecedor', 'Tipo', 'Total', 'Status', 'Conta destino', 'Categoria', 'Operador', 'Criado em'],
                array_map(fn($r) => [$r['numero'], $r['cliente_nome'], $r['tipo'], (float)$r['total'],
                    $r['status'], $r['conta_destino'] ?? '', $r['categoria'] ?? '',
                    $r['usuario_nome'], $r['created_at']], $rows), $formato);
        } elseif ($tipoExp === 'funcionarios') {
            if (!$podeFinanceiro) return $err('Exportar funcionários exige pmFaturamentoFinanceiro.', 403);
            $rows = pdvDbAll($conn, "SELECT f.*, u.nome AS usuario_nome, u.email AS usuario_email,
                    g.nome AS grupo_nome
                FROM `{$p}faturamento_funcionarios` f
                LEFT JOIN usuarios u ON u.idUsuarios = f.usuarios_id
                LEFT JOIN permissoes g ON g.idPermissao = u.permissoes_id
                ORDER BY f.ativo DESC, f.nome LIMIT 5000");
            $arquivo = $exportarArquivo('faturamento-funcionarios',
                ['Funcionário', 'Usuário (login)', 'E-mail', 'Grupo de permissão', 'Cargo',
                 'Documento', 'Admissão', 'Demissão', 'Salário base', 'Comissão %',
                 'Chave de pagamento', 'Ativo'],
                array_map(fn($r) => [$r['usuario_nome'] ?? $r['nome'], $r['usuario_nome'] ?? '',
                    $r['usuario_email'] ?? '', $r['grupo_nome'] ?? '', $r['cargo'],
                    $r['documento'], $r['admissao'], $r['demissao'] ?? '',
                    (float)$r['salario_base'], (float)($r['comissao_percentual'] ?? 0),
                    $r['chave_pagamento'], !empty($r['ativo']) ? 'Sim' : 'Não'], $rows), $formato);
        } elseif ($tipoExp === 'holerites') {
            if (!$podeFinanceiro) return $err('Exportar holerites exige pmFaturamentoFinanceiro.', 403);
            $rows = pdvDbAll($conn, "SELECT codigo, funcionario_nome, competencia, tipo,
                    total_proventos, total_descontos, liquido, forma_pagamento, vencimento, financeiro_status
                FROM `{$p}faturamento_holerites` WHERE created_at BETWEEN ? AND ?
                ORDER BY id DESC LIMIT 5000", [$iniDt, $fimDt]);
            $arquivo = $exportarArquivo('faturamento-holerites-' . $inicio . '-a-' . $fim,
                ['Código', 'Funcionário', 'Competência', 'Tipo', 'Proventos', 'Descontos', 'Líquido', 'Forma', 'Vencimento', 'Financeiro'],
                array_map(fn($r) => [$r['codigo'], $r['funcionario_nome'], $r['competencia'],
                    $r['tipo'] ?? 'mensal', (float)$r['total_proventos'], (float)$r['total_descontos'],
                    (float)$r['liquido'], $r['forma_pagamento'], $r['vencimento'],
                    $r['financeiro_status']], $rows), $formato);
        } elseif ($tipoExp === 'terceirizados') {
            if (!$podeFinanceiro) return $err('Exportar terceirizados exige pmFaturamentoFinanceiro.', 403);
            $rows = pdvDbAll($conn, "SELECT codigo, terceirizado_nome, descricao, valor,
                    forma_pagamento, vencimento, financeiro_status, created_at
                FROM `{$p}faturamento_terceirizados_pagamentos` WHERE created_at BETWEEN ? AND ?
                ORDER BY id DESC LIMIT 5000", [$iniDt, $fimDt]);
            $arquivo = $exportarArquivo('faturamento-terceirizados-' . $inicio . '-a-' . $fim,
                ['Código', 'Terceirizado', 'Descrição', 'Valor', 'Forma', 'Vencimento', 'Financeiro', 'Criado em'],
                array_map(fn($r) => [$r['codigo'], $r['terceirizado_nome'], $r['descricao'],
                    (float)$r['valor'], $r['forma_pagamento'], $r['vencimento'],
                    $r['financeiro_status'], $r['created_at']], $rows), $formato);
        } else {
            $rows = pdvDbAll($conn, "SELECT i.created_at, i.numero, i.cliente_nome, i.valor,
                    i.status, l.forma_pagamento, l.vencimento, l.conta_destino, l.categoria,
                    l.usuario_nome, i.lancamento_id
                FROM `{$p}faturamento_itens` i JOIN `{$p}faturamento_lotes` l ON l.id = i.lote_id
                WHERE i.created_at BETWEEN ? AND ? ORDER BY i.id DESC LIMIT 5000", [$iniDt, $fimDt]);
            $arquivo = $exportarArquivo('faturamento-lotes-' . $inicio . '-a-' . $fim,
                ['Data', 'Registro', 'Cliente', 'Valor', 'Status', 'Forma', 'Vencimento', 'Conta destino', 'Categoria', 'Operador', 'Lançamento'],
                array_map(fn($r) => [$r['created_at'], $r['numero'], $r['cliente_nome'],
                    (float)$r['valor'], $r['status'], $r['forma_pagamento'], $r['vencimento'],
                    $r['conta_destino'] ?? '', $r['categoria'] ?? '', $r['usuario_nome'],
                    $r['lancamento_id']], $rows), $formato);
        }
        return [200, ['arquivo' => $arquivo, 'inicio' => $inicio, 'fim' => $fim]];
    }
    case 'faturamento/fornecedores': {
        if (!$podeVer) return $err('Sem permissão para Faturamento (pmFaturamento).', 403);
        $busca = trim((string)($query['busca'] ?? ''));
        if (mb_strlen($busca) < 2) return [200, ['fornecedores' => []]];
        $r = maposApiRequest($db, $cfg, $ctxFull, 'GET',
            'lancamentos/sugestoes?busca=' . urlencode($busca));
        $lista = [];
        if ($r['ok']) {
            foreach ((array)($r['data']['data'] ?? []) as $sug) {
                $lista[] = ['id' => $sug['cliente_id'] ?? null, 'nome' => (string)($sug['nome'] ?? ''),
                    'detalhe' => (string)($sug['detalhe'] ?? '')];
            }
        }
        if (!$lista) {
            $r2 = maposApiRequest($db, $cfg, $ctxFull, 'GET',
                'clientes?pagina=1&por_pagina=10&busca=' . urlencode($busca));
            foreach ((array)($r2['data']['data'] ?? []) as $c) {
                $lista[] = ['id' => (int)($c['id'] ?? 0), 'nome' => (string)($c['nome'] ?? ''),
                    'detalhe' => (string)($c['documento'] ?? '')];
            }
        }
        return [200, ['fornecedores' => $lista]];
    }
    case 'faturamento/anexo_salvar': {
        if (!$podeFaturar) return $err('Anexar NF exige pmFaturamentoFaturar.', 403);
        $planoId = (int)($body['plano_id'] ?? 0);
        if (!$planoId || !pdvDbOne($conn, "SELECT id FROM `{$p}faturamento_planos` WHERE id = ? LIMIT 1", [$planoId])) {
            return $err('Plano não encontrado para anexar.', 404);
        }
        $conteudo = base64_decode((string)($body['conteudo_base64'] ?? ''), true);
        if ($conteudo === false || $conteudo === '') return $err('Envie o arquivo do anexo (PDF ou imagem).');
        if (strlen($conteudo) > 5 * 1024 * 1024) return $err('Anexo acima de 5 MB. Envie um arquivo menor.');
        $mime = $textoFat($body['mime'] ?? '', 80);
        if (!in_array($mime, ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'text/xml', 'application/xml'], true)) {
            return $err('Anexo deve ser PDF, imagem (JPG/PNG/WebP) ou XML.');
        }
        $hash = hash('sha256', $conteudo);
        $ja = pdvDbOne($conn, "SELECT id, nome FROM `{$p}faturamento_anexos`
            WHERE plano_id = ? AND hash = ? LIMIT 1", [$planoId, $hash]);
        if ($ja) return [200, ['anexo' => $ja, 'ja_existia' => true,
            'avisos' => ['Este arquivo já estava anexado ao plano.']]];
        $aid = pdvDbExec($conn, "INSERT INTO `{$p}faturamento_anexos`
            (plano_id, nome, mime, tamanho, hash, conteudo, usuarios_id)
            VALUES (?, ?, ?, ?, ?, ?, ?)",
            [$planoId, $textoFat($body['nome'] ?? 'anexo', 190), $mime,
             strlen($conteudo), $hash, $conteudo, $usuarioId ?: null]);
        return [201, ['anexo' => ['id' => $aid, 'nome' => $textoFat($body['nome'] ?? 'anexo', 190),
            'mime' => $mime, 'tamanho' => strlen($conteudo)], 'avisos' => []]];
    }
    case 'faturamento/anexo': {
        if (!$podeVer) return $err('Sem permissão para Faturamento (pmFaturamento).', 403);
        $aid = (int)($query['id'] ?? 0);
        $row = $aid ? pdvDbOne($conn, "SELECT id, plano_id, nome, mime, tamanho, conteudo
            FROM `{$p}faturamento_anexos` WHERE id = ? LIMIT 1", [$aid]) : null;
        if (!$row) return $err('Anexo não encontrado.', 404);
        return [200, ['anexo' => ['id' => (int)$row['id'], 'nome' => $row['nome'],
            'mime' => $row['mime'], 'tamanho' => (int)$row['tamanho'],
            'conteudo_base64' => base64_encode((string)$row['conteudo'])]]];
    }
    case 'faturamento/holerite_gerar_todos': {
        if (!$podeFinanceiro) return $err('Holerites exigem financeiro (pmFaturamentoFinanceiro) ou administrador.', 403);
        $competencia = $textoFat($body['competencia'] ?? '', 7);
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $competencia)) {
            return $err('Informe a competência (mês/ano).');
        }
        $tipo = in_array(($body['tipo'] ?? ''), ['mensal', 'ferias', 'decimo_terceiro'], true)
            ? (string)$body['tipo'] : 'mensal';
        $forma = (string)($body['forma_pagamento'] ?? $config['forma_padrao']);
        $vencimento = $dataValida($body['vencimento'] ?? null)
            ?: date('Y-m-d', strtotime('+' . $config['vencimento_dias'] . ' days'));
        $funcionarios = pdvDbAll($conn, "SELECT * FROM `{$p}faturamento_funcionarios`
            WHERE ativo = 1 ORDER BY nome LIMIT 200");
        $gerados = []; $pulados = []; $avisos = [];
        foreach ($funcionarios as $func) {
            $itens = $tipo === 'mensal' ? $itensRecorrentes($func) : [];
            if ($tipo === 'ferias') {
                $dias = max(1, min(30, (int)($body['dias_ferias'] ?? 30)));
                $baseFerias = round((float)$func['salario_base'] / 30 * $dias, 2);
                $itens = [['tipo' => 'provento', 'descricao' => 'Férias (' . $dias . ' dias)', 'valor' => $baseFerias],
                    ['tipo' => 'provento', 'descricao' => 'Terço constitucional', 'valor' => round($baseFerias / 3, 2)]];
            } elseif ($tipo === 'decimo_terceiro') {
                $avos = max(1, min(12, (int)($body['avos'] ?? 12)));
                $itens = [['tipo' => 'provento', 'descricao' => '13º salário (' . $avos . '/12)',
                    'valor' => round((float)$func['salario_base'] * $avos / 12, 2)]];
            }
            $res = $gerarHolerite($func, $competencia, $tipo, $itens, $forma, $vencimento,
                !empty($body['pago']), '', '', true);
            if (empty($res['ok'])) {
                $pulados[] = ['funcionario' => $func['nome'], 'motivo' => $res['erro'] ?? 'sem proventos'];
                continue;
            }
            if (!empty($res['ja_existia'])) {
                $pulados[] = ['funcionario' => $func['nome'], 'motivo' => 'já tinha holerite na competência'];
            } else {
                $gerados[] = $res['holerite'];
            }
            $avisos = array_merge($avisos, $res['avisos'] ?? []);
        }
        return [200, ['competencia' => $competencia, 'tipo' => $tipo,
            'gerados' => $gerados, 'pulados' => $pulados, 'avisos' => $avisos]];
    }
    case 'faturamento/recorrentes': {
        if (!$podeFinanceiro) return $err('Recorrentes exigem financeiro (pmFaturamentoFinanceiro) ou administrador.', 403);
        $fid = (int)($query['funcionario_id'] ?? 0);
        $rows = $fid
            ? pdvDbAll($conn, "SELECT * FROM `{$p}faturamento_recorrentes`
                WHERE funcionario_id = ? ORDER BY ativo DESC, tipo DESC, id", [$fid])
            : pdvDbAll($conn, "SELECT * FROM `{$p}faturamento_recorrentes`
                ORDER BY funcionario_id, tipo DESC, id LIMIT 200");
        foreach ($rows as &$r) {
            $r['id'] = (int)$r['id']; $r['funcionario_id'] = (int)$r['funcionario_id'];
            $r['valor'] = round((float)$r['valor'], 2); $r['ativo'] = !empty($r['ativo']);
        }
        unset($r);
        return [200, ['recorrentes' => $rows]];
    }
    case 'faturamento/recorrente_salvar': {
        if (!$podeFinanceiro) return $err('Recorrentes exigem financeiro (pmFaturamentoFinanceiro) ou administrador.', 403);
        $rid = (int)($body['id'] ?? 0);
        $atual = $rid ? pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_recorrentes` WHERE id = ? LIMIT 1", [$rid]) : null;
        if ($rid && !$atual) return $err('Recorrente não encontrado.', 404);
        $fid = (int)($body['funcionario_id'] ?? $atual['funcionario_id'] ?? 0);
        if (!$fid || !pdvDbOne($conn, "SELECT id FROM `{$p}faturamento_funcionarios` WHERE id = ? LIMIT 1", [$fid])) {
            return $err('Selecione o funcionário do recorrente.', 404);
        }
        $tipo = in_array(($body['tipo'] ?? $atual['tipo'] ?? ''), ['provento', 'desconto'], true)
            ? (string)($body['tipo'] ?? $atual['tipo']) : 'provento';
        $descricao = array_key_exists('descricao', $body)
            ? $textoFat($body['descricao'], 140) : (string)($atual['descricao'] ?? '');
        if ($descricao === '') return $err('Informe a descrição do recorrente (ex.: vale-transporte).');
        $valor = array_key_exists('valor', $body)
            ? max(0, $dinheiroFat($body['valor'])) : (float)($atual['valor'] ?? 0);
        if ($valor <= 0) return $err('Informe o valor do recorrente.');
        $ativo = array_key_exists('ativo', $body) ? (!empty($body['ativo']) ? 1 : 0) : (int)($atual['ativo'] ?? 1);
        if ($rid) {
            pdvDbExec($conn, "UPDATE `{$p}faturamento_recorrentes` SET funcionario_id = ?,
                tipo = ?, descricao = ?, valor = ?, ativo = ? WHERE id = ?",
                [$fid, $tipo, $descricao, $valor, $ativo, $rid]);
        } else {
            $rid = pdvDbExec($conn, "INSERT INTO `{$p}faturamento_recorrentes`
                (funcionario_id, tipo, descricao, valor, ativo) VALUES (?, ?, ?, ?, ?)",
                [$fid, $tipo, $descricao, $valor, $ativo]);
        }
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_recorrentes` WHERE id = ? LIMIT 1", [$rid]);
        $row['valor'] = round((float)$row['valor'], 2);
        $row['ativo'] = !empty($row['ativo']);
        return [200, ['recorrente' => $row]];
    }
    case 'faturamento/vales': {
        if (!$podeFinanceiro) return $err('Vales exigem financeiro (pmFaturamentoFinanceiro) ou administrador.', 403);
        $fid = (int)($query['funcionario_id'] ?? 0);
        $comp = $textoFat($query['competencia'] ?? '', 7);
        $where = []; $params = [];
        if ($fid) { $where[] = 'funcionario_id = ?'; $params[] = $fid; }
        if (preg_match('/^\d{4}-\d{2}$/', $comp)) { $where[] = 'competencia = ?'; $params[] = $comp; }
        $rows = pdvDbAll($conn, "SELECT * FROM `{$p}faturamento_vales`"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY id DESC LIMIT 100', $params);
        foreach ($rows as &$r) $r['valor'] = round((float)$r['valor'], 2);
        unset($r);
        return [200, ['vales' => $rows]];
    }
    case 'faturamento/vale_registrar': {
        if (!$podeFinanceiro) return $err('Vales exigem financeiro (pmFaturamentoFinanceiro) ou administrador.', 403);
        $uuid = $textoFat($body['uuid'] ?? '', 64);
        if ($uuid !== '') {
            $ja = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_vales` WHERE uuid = ? LIMIT 1", [$uuid]);
            if ($ja) return [200, ['vale' => $ja, 'ja_existia' => true,
                'avisos' => ['Este vale já estava registrado: nada foi duplicado.']]];
        }
        $fid = (int)($body['funcionario_id'] ?? 0);
        $func = $fid ? pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_funcionarios` WHERE id = ? LIMIT 1", [$fid]) : null;
        if (!$func) return $err('Selecione o funcionário do vale.', 404);
        $competencia = $textoFat($body['competencia'] ?? date('Y-m'), 7);
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $competencia)) return $err('Informe a competência do vale (mês/ano).');
        $valor = max(0, $dinheiroFat($body['valor'] ?? 0));
        if ($valor <= 0) return $err('Informe o valor do vale/adiantamento.');
        $forma = (string)($body['forma_pagamento'] ?? $config['forma_padrao']);
        if (!in_array($forma, $formasLanc, true)) $forma = 'Pix';
        $vencimento = $dataValida($body['vencimento'] ?? null) ?: date('Y-m-d');
        $obs = $textoFat($body['observacoes'] ?? '', 500);
        $vid = pdvDbExec($conn, "INSERT INTO `{$p}faturamento_vales`
            (uuid, funcionario_id, funcionario_nome, competencia, valor, forma_pagamento,
             vencimento, observacoes, usuarios_id, usuario_nome)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$uuid !== '' ? $uuid : null, $fid, (string)$func['nome'], $competencia, $valor,
             $forma, $vencimento, $obs, $usuarioId ?: null, $usuarioNome]);
        $codigo = 'VALE-' . str_pad((string)$vid, 6, '0', STR_PAD_LEFT);
        pdvDbExec($conn, "UPDATE `{$p}faturamento_vales` SET codigo = ? WHERE id = ?", [$codigo, $vid]);
        $g = $lancamentoDespesa('faturamento_vales', $vid,
            pmDescricaoLancamento(['origem' => 'Vale/adiantamento', 'numero' => $codigo,
                'forma' => $forma, 'periodo' => 'Competência ' . $competencia,
                'operador' => $usuarioNome, 'contraparte' => (string)$func['nome']]),
            (string)$func['nome'], $valor, $vencimento, $forma,
            '[Painel Master · Faturamento · Vale] ' . $func['nome'] . ' · ' . $competencia
                . ($obs !== '' ? ' · ' . $obs : '')
                . ' · desconta no holerite da competência.',
            !array_key_exists('pago', $body) || !empty($body['pago']));
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_vales` WHERE id = ? LIMIT 1", [$vid]);
        $row['valor'] = round((float)$row['valor'], 2);
        return [201, ['vale' => $row, 'avisos' => $g['avisos']]];
    }
    case 'faturamento/vale_cancelar': {
        if (!$podeFinanceiro || !$podeEstornar) return $err('Cancelar vale exige financeiro e pmFaturamentoEstornar.', 403);
        $vid = (int)($body['vale_id'] ?? $body['id'] ?? 0);
        $row = $vid ? pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_vales` WHERE id = ? LIMIT 1", [$vid]) : null;
        if (!$row) return $err('Vale não encontrado.', 404);
        if ((string)$row['status'] === 'cancelado') return [200, ['vale' => $row, 'avisos' => ['Vale já estava cancelado.']]];
        if ((string)$row['status'] === 'descontado') {
            return $err('Vale já descontado no holerite #' . (int)$row['holerite_id']
                . ': cancele o holerite primeiro ou ajuste no próximo.', 409);
        }
        $avisos = [];
        if (!empty($row['lancamento_id'])) {
            $r = maposApiRequest($db, $cfg, $ctxFull, 'DELETE', 'lancamentos/' . (int)$row['lancamento_id']);
            if (!$r['ok'] && $r['status'] !== 404) {
                return [502, ['code' => 'MAPOS_API_ERROR',
                    'message' => 'Lançamento do vale não excluído na base (HTTP ' . $r['status'] . '). Vale não cancelado.']];
            }
            $avisos[] = 'Lançamento do vale excluído na base.';
        }
        pdvDbExec($conn, "UPDATE `{$p}faturamento_vales` SET status = 'cancelado' WHERE id = ?", [$vid]);
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_vales` WHERE id = ? LIMIT 1", [$vid]);
        return [200, ['vale' => $row, 'avisos' => $avisos]];
    }
    case 'faturamento/terceirizado_cancelar': {
        if (!$podeFinanceiro || !$podeEstornar) return $err('Cancelar pagamento de terceirizado exige financeiro e pmFaturamentoEstornar.', 403);
        $pid = (int)($body['pagamento_id'] ?? $body['id'] ?? 0);
        $motivo = $textoFat($body['motivo'] ?? '', 500);
        if ($motivo === '') return $err('Informe o motivo do cancelamento.');
        $row = $pid ? pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_terceirizados_pagamentos` WHERE id = ? LIMIT 1", [$pid]) : null;
        if (!$row) return $err('Pagamento não encontrado.', 404);
        if ((string)($row['status'] ?? '') === 'cancelado') {
            return [200, ['pagamento' => $pagTerceirizadoOut($row), 'avisos' => ['Pagamento já estava cancelado.']]];
        }
        $avisos = [];
        if (!empty($row['lancamento_id'])) {
            $r = maposApiRequest($db, $cfg, $ctxFull, 'DELETE', 'lancamentos/' . (int)$row['lancamento_id']);
            if (!$r['ok'] && $r['status'] !== 404) {
                return [502, ['code' => 'MAPOS_API_ERROR',
                    'message' => 'Lançamento não excluído na base (HTTP ' . $r['status'] . '). Pagamento não cancelado.']];
            }
            $avisos[] = 'Lançamento excluído na base.';
        }
        pdvDbExec($conn, "UPDATE `{$p}faturamento_terceirizados_pagamentos`
            SET status = 'cancelado', cancelado_motivo = ? WHERE id = ?", [$motivo, $pid]);
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_terceirizados_pagamentos` WHERE id = ? LIMIT 1", [$pid]);
        return [200, ['pagamento' => $pagTerceirizadoOut($row), 'avisos' => $avisos]];
    }
    case 'faturamento/financeiro_config': {
        // Configurações financeiras dos módulos FORA da central
        // (regra do Edgar 1.6.19m): tela própria Extras -> Financeiro,
        // só admin da base (reconferido), mesmos valores/auditoria da
        // central (ext_module_config_values/audit) — nada se perde e
        // nada duplica: a central não mostra a seção Financeiro
        // quando o Faturamento está ativo na base.
        if (!$ehAdminBase) {
            return $err('Configurações do financeiro exigem administrador da base.', 403);
        }
        $st = $db->prepare(
            "SELECT m.*, d.installed_version FROM ext_module_deployments d
             JOIN ext_modules m ON m.id = d.module_id
             WHERE d.installation_id = ? AND d.status = 'active' ORDER BY m.name ASC");
        $st->bind_param('i', $instId);
        $st->execute();
        $rowsFin = $st->get_result()->fetch_all(MYSQLI_ASSOC);
        $st->close();
        if ($method === 'GET') {
            $modulos = [];
            foreach ($rowsFin as $rowFin) {
                [$schemaFin, $valuesFin] = moduleConfigEffective($db, $inst, $rowFin);
                $campos = array_values(array_filter($schemaFin,
                    fn($f) => ($f['section'] ?? '') === 'Financeiro'));
                if (!$campos) continue;
                $vals = [];
                foreach ($campos as $f) $vals[$f['key']] = $valuesFin[$f['key']] ?? null;
                $modulos[] = ['slug' => (string)$rowFin['slug'],
                    'nome' => moduleDisplayName($rowFin),
                    'versao' => (string)($rowFin['installed_version'] ?? $rowFin['version'] ?? ''),
                    'campos' => $campos, 'valores' => $vals];
            }
            return [200, ['modulos' => $modulos]];
        }
        $targetSlug = trim((string)($body['module_slug'] ?? ''));
        $input = is_array($body['values'] ?? null) ? $body['values'] : null;
        if ($targetSlug === '' || $input === null) return $err('Informe module_slug e values.');
        $moduleRow = moduleConfigModuleRow($db, $targetSlug);
        if (!$moduleRow) return $err('Módulo "' . $targetSlug . '" não encontrado no catálogo.', 404);
        $ativo = false;
        foreach ($rowsFin as $rowFin) if ((string)$rowFin['slug'] === $targetSlug) $ativo = true;
        if (!$ativo) return $err('Módulo não está instalado/ativo nesta base.', 409);
        $schemaFin = moduleConfigSchemaForModuleRow($moduleRow);
        $byKey = [];
        foreach ($schemaFin as $f) $byKey[$f['key']] = $f;
        $errors = []; $clean = [];
        foreach ($input as $key => $value) {
            $key = (string)$key;
            if (!isset($byKey[$key]) || ($byKey[$key]['section'] ?? '') !== 'Financeiro') {
                $errors[$key] = 'Chave não é configuração financeira deste módulo.';
                continue;
            }
            [$okCoerce, $coerced, $errorCoerce] = moduleConfigCoerceValue($byKey[$key], $value);
            if (!$okCoerce) { $errors[$key] = $errorCoerce; continue; }
            $clean[$key] = $coerced;
        }
        if ($errors) return [422, ['code' => 'VALIDATION', 'message' => 'Confira os campos destacados.', 'erros' => $errors]];
        if (!$clean) return $err('Nenhum valor enviado para salvar.');
        [, $oldValues] = moduleConfigEffective($db, $inst, $moduleRow);
        ensureModuleConfigSchema($db);
        $updatedBy = $usuarioNome !== '' ? $usuarioNome : 'admin da base';
        $changed = [];
        foreach ($clean as $key => $value) {
            $valueJson = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($db->driver === 'sqlite') {
                $st = $db->prepare('INSERT INTO ext_module_config_values
                    (installation_id, module_slug, config_key, value_json, updated_by, updated_at)
                    VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
                    ON CONFLICT(installation_id, module_slug, config_key)
                    DO UPDATE SET value_json = excluded.value_json,
                        updated_by = excluded.updated_by, updated_at = CURRENT_TIMESTAMP');
            } else {
                $st = $db->prepare('INSERT INTO ext_module_config_values
                    (installation_id, module_slug, config_key, value_json, updated_by)
                    VALUES (?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE value_json = VALUES(value_json),
                        updated_by = VALUES(updated_by)');
            }
            $st->bind_param('issss', $instId, $targetSlug, $key, $valueJson, $updatedBy);
            $st->execute(); $st->close();
            $old = $oldValues[$key] ?? null;
            if ($old !== $value) {
                $changed[] = $key;
                $oldJson = json_encode($old, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $st = $db->prepare('INSERT INTO ext_module_config_audit
                    (installation_id, module_slug, config_key, old_value_json, new_value_json,
                     usuario_id, usuario_nome) VALUES (?, ?, ?, ?, ?, ?, ?)');
                $uidBind = $usuarioId ?: null;
                $st->bind_param('issssis', $instId, $targetSlug, $key, $oldJson, $valueJson, $uidBind, $usuarioNome);
                $st->execute(); $st->close();
            }
        }
        $warnings = moduleConfigSyncLegacy($db, $inst, $targetSlug, $clean);
        return [200, ['module_slug' => $targetSlug, 'saved' => array_keys($clean),
            'changed' => $changed, 'avisos' => $warnings]];
    }
    case 'faturamento/faturar': {
        if (!$podeFaturar) return $err('Faturar em lote exige pmFaturamentoFaturar. Peça a um administrador para liberar no grupo do usuário.', 403);
        $uuid = mb_substr(trim((string)($body['lote_uuid'] ?? '')), 0, 64);
        if ($uuid === '') return $err('Informe o lote_uuid (idempotência do lote).');
        $forma = trim((string)($body['forma_pagamento'] ?? $config['forma_padrao']));
        $formaCrediario = in_array(mb_strtolower($forma), ['crediario', 'crediário', 'pagar_depois', 'fiado'], true);
        if ($formaCrediario) {
            if (!$crediarioOk) {
                return $err('Crediário do Cliente não instalado nesta base. Instale/ative o módulo ou escolha outra forma de pagamento.');
            }
            $forma = 'Crediário do Cliente';
        } elseif (!in_array($forma, faturamentoFormas(), true)) {
            return $err('Forma de pagamento inválida: escolha uma forma do faturamento da base (' . implode(', ', faturamentoFormas()) . ').');
        }
        $recebido = $formaCrediario ? false
            : (array_key_exists('recebido', $body) ? !empty($body['recebido']) : $config['recebido_padrao']);
        $vencimento = $dataValida($body['vencimento'] ?? null)
            ?: date('Y-m-d', strtotime('+' . $config['vencimento_dias'] . ' days'));
        if ($recebido) $vencimento = $dataValida($body['data_recebimento'] ?? null) ?: date('Y-m-d');
        $confirmadoCrediario = !empty($body['confirmado_crediario']);
        $modoParcial = trim((string)($body['modo'] ?? 'total')) === 'parcial';
        $parcialBody = is_array($body['parcial'] ?? null) ? $body['parcial'] : [];
        $itensBody = is_array($body['itens'] ?? null) ? $body['itens'] : [];
        // Deduplica a seleção (mesmo registro 2x no lote fatura 1x).
        $selecao = [];
        foreach ($itensBody as $it) {
            if (!is_array($it)) continue;
            $t = trim((string)($it['tipo'] ?? ''));
            $id = (int)($it['id'] ?? 0);
            if (in_array($t, ['venda', 'os', 'pedido'], true) && $id > 0) $selecao[$t . ':' . $id] = ['tipo' => $t, 'id' => $id];
        }
        $selecao = array_values($selecao);
        if (!$selecao) return $err('Selecione ao menos uma venda, OS ou pedido para faturar.');
        if (count($selecao) > $config['limite_lote']) {
            return $err('Lote com ' . count($selecao) . ' itens acima do limite configurado (' . $config['limite_lote'] . '). Fature em lotes menores ou ajuste o limite nas Configurações do Painel.');
        }


        // Cliente misto desligado na central: confere ANTES de faturar
        // qualquer item (nada fatura pela metade por essa regra).
        if (!$config['permitir_cliente_misto'] && count($selecao) > 1) {
            $clientesPre = [];
            foreach ($selecao as $selPre) {
                if ($selPre['tipo'] === 'pedido') {
                    if ($pedidosOk) {
                        ensurePedidosBancadaSchema($conn, $p);
                        $rowPre = pdvDbOne($conn, "SELECT clientes_id FROM `{$p}pedidos` WHERE id = ? LIMIT 1", [$selPre['id']]);
                        if (!empty($rowPre['clientes_id'])) $clientesPre[(int)$rowPre['clientes_id']] = true;
                    }
                } else {
                    $pluralPre = $selPre['tipo'] === 'os' ? 'os' : 'vendas';
                    $detPre = maposApiRequest($db, $cfg, $ctxFull, 'GET', "{$pluralPre}/{$selPre['id']}");
                    $cidPre = (int)($detPre['data']['data']['cliente']['id'] ?? 0);
                    if ($cidPre) $clientesPre[$cidPre] = true;
                }
            }
            if (count($clientesPre) > 1) {
                return $err('Lote com clientes diferentes não é permitido (configuração do módulo). Fature um cliente por lote ou libere cliente misto nas Configurações do Painel.');
            }
        }

        // Mesmo uuid reenviado: devolve o resultado gravado, sem
        // refaturar (clique duplo/retry de rede).
        $loteExistente = pdvDbOne($conn, "SELECT * FROM `{$p}faturamento_lotes` WHERE uuid = ? LIMIT 1", [$uuid]);
        if ($loteExistente && ($loteExistente['status'] ?? '') !== 'processando') {
            $gravados = pdvDbAll($conn, "SELECT * FROM `{$p}faturamento_itens` WHERE lote_id = ? ORDER BY id",
                [(int)$loteExistente['id']]);
            $resultados = [];
            foreach ($gravados as $g) {
                $resultados[] = ['tipo' => $g['tipo'], 'id' => (int)$g['registro_id'],
                    'numero' => $g['numero'], 'cliente_nome' => $g['cliente_nome'],
                    'valor' => round((float)$g['valor'], 2), 'status' => $g['status'],
                    'destino_tipo' => $g['destino_tipo'],
                    'destino_id' => $g['destino_id'] === null ? null : (int)$g['destino_id'],
                    'lancamento_id' => $g['lancamento_id'] === null ? null : (int)$g['lancamento_id'],
                    'erro' => $g['erro'] !== '' ? $g['erro'] : null];
            }
            return [200, ['lote_id' => (int)$loteExistente['id'], 'ja_existia' => true,
                'forma_pagamento' => $loteExistente['forma_pagamento'],
                'resultados' => $resultados,
                'resumo' => ['sucesso' => (int)$loteExistente['qtd_sucesso'],
                    'erro' => (int)$loteExistente['qtd_erro'],
                    'ja_faturado' => (int)$loteExistente['qtd_ja_faturado'],
                    'total' => round((float)$loteExistente['total'], 2)]]];
        }
        $loteId = $loteExistente ? (int)$loteExistente['id']
            : pdvDbExec($conn, "INSERT INTO `{$p}faturamento_lotes`
                (uuid, forma_pagamento, vencimento, recebido, qtd_itens, usuarios_id, usuario_nome,
                 conta_destino, categoria)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$uuid, $forma, $vencimento, $recebido ? 1 : 0, count($selecao),
                 $usuarioId ?: null, $usuarioNome,
                 mb_substr(trim((string)($body['conta_destino'] ?? $config['conta_destino_padrao'] ?? '')), 0, 80),
                 mb_substr(trim((string)($body['categoria'] ?? $config['categoria_padrao'] ?? '')), 0, 80)]);

        $credConfig = $formaCrediario ? crediarioConfig($db, $inst) : [];
        if ($formaCrediario) ensureCrediarioSchema($conn, $p);
        if ($pedidosOk) ensurePedidosBancadaSchema($conn, $p);
        $usuarioArr = ['usuario_id' => $usuarioId ?: null, 'usuario_nome' => $usuarioNome ?: null];

        // Fatura um destino venda/OS na base; devolve resultado do item.
        $faturarDestino = function (string $destTipo, int $destId, string $rotulo, ?int $clienteId, string $clienteNome)
                use ($db, $cfg, $ctxFull, $forma, $formaCrediario, $recebido, $vencimento,
                     $conn, $p, $credConfig, $confirmadoCrediario, $usuarioArr, $resumoVenda, $resumoOs): array {
            $plural = $destTipo === 'os' ? 'os' : 'vendas';
            $det = maposApiRequest($db, $cfg, $ctxFull, 'GET', "{$plural}/{$destId}");
            if (!$det['ok']) {
                return ['status' => 'erro', 'valor' => 0.0, 'lancamento_id' => null,
                    'erro' => ($destTipo === 'os' ? 'OS' : 'Venda') . ' #' . $destId
                        . ' não lida na base (HTTP ' . $det['status'] . '). Confira se ainda existe e tente de novo.'];
            }
            $d = is_array($det['data']['data'] ?? null) ? $det['data']['data'] : [];
            $total = round((float)($d['totais']['total'] ?? 0), 2);
            $cliId = $clienteId ?: (isset($d['cliente']['id']) ? (int)$d['cliente']['id'] : null);
            $cliNome = $clienteNome !== '' ? $clienteNome : (string)($d['cliente']['nome'] ?? '');
            $jaFaturado = !empty($d['faturado']);
            if ($jaFaturado) {
                // Reconcilia crediário: faturado antes sem uso gravado
                // (falha parcial) registra só o uso, sem refaturar.
                $aviso = null;
                if ($formaCrediario && $cliId && $total > 0) {
                    $mov = pdvDbOne($conn, "SELECT id FROM `{$p}crediario_movimentacoes` WHERE uuid = ? LIMIT 1",
                        ['nativo-uso-' . $destTipo . '-' . $destId]);
                    if (!$mov) {
                        crediarioRegistrarMov($conn, $p, [
                            'uuid' => 'nativo-uso-' . $destTipo . '-' . $destId,
                            'cliente_id' => $cliId, 'cliente_nome' => $cliNome,
                            'tipo' => 'uso', 'valor_centavos' => (int)round($total * 100),
                            'efeito_saldo_centavos' => (int)round($total * 100),
                            'forma' => 'pagar_depois', 'origem_tipo' => $destTipo, 'origem_id' => $destId,
                            'descricao' => pmDescricaoLancamento(['origem' => 'Crediário do Cliente',
                                'contexto' => 'Faturamento em lote', 'numero' => $rotulo,
                                'operador' => (string)($usuarioArr['usuario_nome'] ?? ''),
                                'contraparte' => $cliNome]),
                            'vencimento' => $vencimento] + $usuarioArr);
                        $aviso = 'Já estava faturado; uso do crediário registrado agora (sem refaturar).';
                    }
                }
                return ['status' => 'ja_faturado', 'valor' => $total,
                    'cliente_id' => $cliId, 'cliente_nome' => $cliNome,
                    'lancamento_id' => isset($d['lancamento_id']) && $d['lancamento_id'] ? (int)$d['lancamento_id'] : null,
                    'erro' => $aviso ?: 'Já faturado antes; não faturado de novo.'];
            }
            if ($total <= 0) {
                return ['status' => 'erro', 'valor' => $total, 'cliente_id' => $cliId,
                    'cliente_nome' => $cliNome, 'lancamento_id' => null,
                    'erro' => 'Sem itens/valor para faturar. Lance os itens na ' . ($destTipo === 'os' ? 'OS' : 'venda') . ' e tente de novo.'];
            }
            if ($formaCrediario) {
                if (!$cliId) {
                    return ['status' => 'erro', 'valor' => $total, 'cliente_id' => null,
                        'cliente_nome' => $cliNome, 'lancamento_id' => null,
                        'erro' => 'Crediário exige cliente identificado. Vincule o cliente e tente de novo.'];
                }
                $resumo = crediarioResumoCliente($conn, $p, $credConfig, $cliId, $cliNome);
                $bloqueio = crediarioValidarUso($credConfig, $resumo, (int)round($total * 100),
                    inventarioUsuarioTemPermissao($conn, (int)($usuarioArr['usuario_id'] ?? 0), 'cSistema'),
                    $confirmadoCrediario);
                if ($bloqueio) {
                    return ['status' => 'erro', 'valor' => $total, 'cliente_id' => $cliId,
                        'cliente_nome' => $cliNome, 'lancamento_id' => null,
                        'codigo' => $bloqueio[1]['code'] ?? 'CREDIARIO_LIMITE',
                        'erro' => (string)($bloqueio[1]['message'] ?? 'Crediário acima do limite do cliente.')];
                }
            }
            $descricao = pmDescricaoLancamento([
                'origem' => 'Faturamento em lote',
                'numero' => ($destTipo === 'os' ? 'OS Nº ' : 'Venda Nº ') . $destId
                    . (str_starts_with($rotulo, 'Pedido') ? ' • ' . $rotulo : ''),
                'forma' => $formaCrediario ? 'Crediário do Cliente' : $forma,
                'operador' => (string)($usuarioArr['usuario_nome'] ?? ''),
                'contraparte' => $cliNome,
            ]);
            $corpo = ['descricao' => $descricao,
                'vencimento' => $vencimento,
                'forma_pagamento' => $formaCrediario ? 'Boleto' : $forma,
                'recebido' => $recebido,
                'observacoes' => '[Painel Master · Faturamento em lote] ' . $rotulo
                    . ' faturado em lote por ' . ($usuarioArr['usuario_nome'] ?: 'operador')
                    . ($formaCrediario ? ' · Crediário do Cliente (a receber).' : '.')];
            if ($recebido) $corpo['data_recebimento'] = $vencimento;
            $r = maposApiRequest($db, $cfg, $ctxFull, 'POST', "{$plural}/{$destId}/faturar", $corpo);
            if (!$r['ok']) {
                $msgBase = trim((string)($r['data']['message'] ?? $r['data']['error']['message'] ?? ''));
                $jaFat = stripos($msgBase, 'já foi faturad') !== false || stripos($msgBase, 'ja_faturada') !== false;
                return ['status' => $jaFat ? 'ja_faturado' : 'erro', 'valor' => $total,
                    'cliente_id' => $cliId, 'cliente_nome' => $cliNome, 'lancamento_id' => null,
                    'erro' => $jaFat ? 'Já faturado antes; não faturado de novo.'
                        : 'Base recusou o faturamento (HTTP ' . $r['status'] . ')'
                            . ($msgBase !== '' ? ': ' . mb_substr($msgBase, 0, 200) : '. Tente de novo.')];
            }
            $novo = is_array($r['data']['data'] ?? null) ? $r['data']['data'] : [];
            $lancId = isset($novo['lancamento_id']) && $novo['lancamento_id'] ? (int)$novo['lancamento_id'] : null;
            $avisos = [];
            if ($formaCrediario && $cliId) {
                try {
                    crediarioRegistrarMov($conn, $p, [
                        'uuid' => 'nativo-uso-' . $destTipo . '-' . $destId,
                        'cliente_id' => $cliId, 'cliente_nome' => $cliNome,
                        'tipo' => 'uso', 'valor_centavos' => (int)round($total * 100),
                        'efeito_saldo_centavos' => (int)round($total * 100),
                        'forma' => 'pagar_depois', 'origem_tipo' => $destTipo, 'origem_id' => $destId,
                        'descricao' => pmDescricaoLancamento(['origem' => 'Crediário do Cliente',
                                'contexto' => 'Faturamento em lote', 'numero' => $rotulo,
                                'operador' => (string)($usuarioArr['usuario_nome'] ?? ''),
                                'contraparte' => $cliNome]),
                        'vencimento' => $vencimento,
                        'acima_limite' => $confirmadoCrediario,
                        'confirmado' => $confirmadoCrediario] + $usuarioArr);
                } catch (Throwable $e) {
                    $avisos[] = 'Faturado, mas o uso do crediário não foi registrado. Repita o item no lote para registrar sem refaturar.';
                }
            }
            return ['status' => 'sucesso', 'valor' => $total, 'cliente_id' => $cliId,
                'cliente_nome' => $cliNome, 'lancamento_id' => $lancId,
                'erro' => $avisos ? implode(' ', $avisos) : null];
        };

        $resultados = []; $clientesLote = [];
        foreach ($selecao as $sel) {
            $tipo = $sel['tipo']; $id = $sel['id'];
            $lockNome = 'pm_fat_' . $tipo . '_' . $id;
            if (!baseDbLock($conn, $lockNome)) {
                $resultados[] = ['tipo' => $tipo, 'id' => $id, 'numero' => ucfirst($tipo) . ' #' . $id,
                    'cliente_nome' => '', 'valor' => 0.0, 'status' => 'erro',
                    'destino_tipo' => null, 'destino_id' => null, 'lancamento_id' => null,
                    'erro' => 'Este registro já está sendo faturado em outra tela. Aguarde e confira o resultado.'];
                continue;
            }
            try {
                if ($modoParcial) {
                    $resPlano = $criarPlanoParcial([
                        'uuid' => $uuid . '-' . $tipo . '-' . $id,
                        'origem_tipo' => $tipo, 'origem_id' => $id,
                        'adiantamento_pct' => (float)($parcialBody['adiantamento_pct'] ?? 0),
                        'forma_adiantamento' => $formaCrediario ? 'Boleto' : $forma,
                        'data_adiantamento' => date('Y-m-d'),
                        'forma_restante' => (string)($parcialBody['forma_restante'] ?? 'Boleto'),
                        'parcelas' => (int)($parcialBody['parcelas'] ?? 1),
                        'vencimento_inicial' => (string)($parcialBody['vencimento_inicial'] ?? $vencimento),
                        'intervalo_dias' => (int)($parcialBody['intervalo_dias'] ?? $config['intervalo_parcelas_dias']),
                        'conta_destino' => (string)($body['conta_destino'] ?? ''),
                        'categoria' => (string)($body['categoria'] ?? ''),
                    ]);
                    if (empty($resPlano['ok'])) {
                        $res = ['numero' => ucfirst($tipo) . ' #' . $id, 'status' => 'erro',
                            'valor' => 0.0, 'cliente_id' => null, 'cliente_nome' => '',
                            'destino_tipo' => null, 'destino_id' => null, 'lancamento_id' => null,
                            'erro' => (string)($resPlano['erro'] ?? 'Falha na fatura parcial.')];
                    } else {
                        $pl = $resPlano['plano'];
                        $res = ['numero' => $pl['numero'],
                            'status' => !empty($resPlano['ja_existia']) ? 'ja_faturado' : 'sucesso',
                            'valor' => (float)$pl['total'],
                            'cliente_id' => $pl['cliente_id'], 'cliente_nome' => $pl['cliente_nome'],
                            'destino_tipo' => $tipo, 'destino_id' => $id, 'lancamento_id' => null,
                            'plano_id' => $pl['id'], 'plano_status' => $pl['status'],
                            'saldo_restante' => $pl['saldo_restante'],
                            'erro' => !empty($resPlano['avisos']) ? implode(' ', $resPlano['avisos'])
                                : (!empty($resPlano['ja_existia']) ? 'Já tinha fatura parcial; não duplicado.' : null)];
                    }
                } elseif ($tipo === 'pedido') {
                    if (!$pedidosOk) {
                        $res = ['numero' => 'Pedido #' . $id, 'status' => 'erro', 'valor' => 0.0,
                            'cliente_id' => null, 'cliente_nome' => '', 'destino_tipo' => null,
                            'destino_id' => null, 'lancamento_id' => null,
                            'erro' => 'Módulo Pedidos não instalado nesta base.'];
                    } else {
                        $ped = pdvDbOne($conn, "SELECT * FROM `{$p}pedidos` WHERE id = ? LIMIT 1", [$id]);
                        if (!$ped) {
                            $res = ['numero' => 'Pedido #' . $id, 'status' => 'erro', 'valor' => 0.0,
                                'cliente_id' => null, 'cliente_nome' => '', 'destino_tipo' => null,
                                'destino_id' => null, 'lancamento_id' => null,
                                'erro' => 'Pedido não encontrado nesta base. Atualize a lista.'];
                        } elseif (!in_array((string)$ped['tipo'], ['cliente', 'troca_cliente'], true)) {
                            $res = ['numero' => (string)$ped['codigo'], 'status' => 'erro',
                                'valor' => round((float)$ped['valor_liquido'], 2),
                                'cliente_id' => null, 'cliente_nome' => '', 'destino_tipo' => null,
                                'destino_id' => null, 'lancamento_id' => null,
                                'erro' => 'Pedido de estoque/troca com fornecedor não fatura (é reposição interna).'];
                        } elseif (!empty($ped['faturado_em'])) {
                            $res = ['numero' => (string)$ped['codigo'], 'status' => 'ja_faturado',
                                'valor' => round((float)$ped['valor_liquido'], 2),
                                'cliente_id' => !empty($ped['clientes_id']) ? (int)$ped['clientes_id'] : null,
                                'cliente_nome' => '',
                                'destino_tipo' => $ped['destino_tipo'] ?? null,
                                'destino_id' => !empty($ped['destino_id']) ? (int)$ped['destino_id'] : null,
                                'lancamento_id' => null,
                                'erro' => 'Pedido já faturado antes; não faturado de novo.'];
                        } else {
                            $nomes = $nomesClientes([$ped['clientes_id'] ?? 0]);
                            $cliNome = $nomes[(int)($ped['clientes_id'] ?? 0)] ?? '';
                            $destTipo = !empty($ped['destino_tipo']) ? (string)$ped['destino_tipo'] : null;
                            $destId = !empty($ped['destino_id']) ? (int)$ped['destino_id'] : null;
                            if (!$destId) {
                                // Fluxo existente do Pedidos: conversão
                                // única p/ venda nova (itens + crédito).
                                $conv = moduleApiPedidosBancada($db, $cfg, $ctx,
                                    'pedidos/converter_venda', 'POST',
                                    ['pedido_id' => $id, 'usuario_id' => $usuarioId,
                                     'usuario_nome' => $usuarioNome,
                                     'usuario_admin' => !empty($body['usuario_admin'])], []);
                                $destId = (int)($conv[1]['venda_id'] ?? $conv[1]['destino_id'] ?? 0);
                                $destTipo = 'venda';
                                if ((int)$conv[0] >= 400 || !$destId) {
                                    $res = ['numero' => (string)$ped['codigo'], 'status' => 'erro',
                                        'valor' => round((float)$ped['valor_liquido'], 2),
                                        'cliente_id' => !empty($ped['clientes_id']) ? (int)$ped['clientes_id'] : null,
                                        'cliente_nome' => $cliNome, 'destino_tipo' => null,
                                        'destino_id' => null, 'lancamento_id' => null,
                                        'erro' => mb_substr((string)($conv[1]['message']
                                            ?? 'Falha ao converter o pedido para venda.'), 0, 300)];
                                    $destId = null;
                                } elseif (!empty($conv[1]['conversao_pendente'])) {
                                    $res = ['numero' => (string)$ped['codigo'], 'status' => 'erro',
                                        'valor' => round((float)$ped['valor_liquido'], 2),
                                        'cliente_id' => !empty($ped['clientes_id']) ? (int)$ped['clientes_id'] : null,
                                        'cliente_nome' => $cliNome, 'destino_tipo' => 'venda',
                                        'destino_id' => $destId, 'lancamento_id' => null,
                                        'erro' => 'Conversão do pedido ficou parcial (venda #' . $destId
                                            . '). Repita o item para retomar no mesmo destino, sem duplicar.'];
                                    $destId = null;
                                }
                            }
                            if (!empty($destId)) {
                                $rFat = $faturarDestino($destTipo ?: 'venda', $destId,
                                    'Pedido ' . $ped['codigo'],
                                    !empty($ped['clientes_id']) ? (int)$ped['clientes_id'] : null, $cliNome);
                                if (in_array($rFat['status'], ['sucesso', 'ja_faturado'], true)) {
                                    $conn->query("UPDATE `{$p}pedidos` SET faturado_em = COALESCE(faturado_em, NOW()), status = 'Faturado' WHERE id = {$id}");
                                    $conn->query("UPDATE `{$p}pedidos_trocas` SET faturado_em = COALESCE(faturado_em, NOW()) WHERE pedido_id = {$id}");
                                }
                                $res = ['numero' => (string)$ped['codigo']] + $rFat
                                    + ['destino_tipo' => $destTipo ?: 'venda', 'destino_id' => $destId];
                            }
                        }
                    }
                } else {
                    $rFat = $faturarDestino($tipo, $id,
                        ($tipo === 'os' ? 'OS Nº ' : 'Venda Nº ') . $id, null, '');
                    $res = ['numero' => ($tipo === 'os' ? 'OS #' : 'Venda #') . $id] + $rFat
                        + ['destino_tipo' => $tipo, 'destino_id' => $id];
                }
            } catch (Throwable $e) {
                error_log('[faturamento] item ' . $tipo . '#' . $id . ' ' . get_class($e) . ' ' . $e->getMessage());
                $res = ['numero' => ucfirst($tipo) . ' #' . $id, 'status' => 'erro', 'valor' => 0.0,
                    'cliente_id' => null, 'cliente_nome' => '', 'destino_tipo' => null,
                    'destino_id' => null, 'lancamento_id' => null,
                    'erro' => 'Erro ao faturar este item. Confira o registro na base e tente de novo só ele.'];
            } finally {
                baseDbUnlock($conn, $lockNome);
            }
            $res = array_merge(['tipo' => $tipo, 'id' => $id, 'numero' => '', 'cliente_id' => null,
                'cliente_nome' => '', 'valor' => 0.0, 'status' => 'erro', 'destino_tipo' => null,
                'destino_id' => null, 'lancamento_id' => null, 'erro' => null], $res);
            if (!empty($res['cliente_id'])) $clientesLote[(int)$res['cliente_id']] = true;
            $resultados[] = $res;
            pdvDbExec($conn, "INSERT INTO `{$p}faturamento_itens`
                (lote_id, tipo, registro_id, numero, cliente_id, cliente_nome, valor, status,
                 destino_tipo, destino_id, lancamento_id, erro, usuarios_id)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$loteId, $tipo, $id, mb_substr((string)$res['numero'], 0, 40),
                 $res['cliente_id'] ?: null, mb_substr((string)$res['cliente_nome'], 0, 180),
                 round((float)$res['valor'], 2), $res['status'],
                 $res['destino_tipo'], $res['destino_id'], $res['lancamento_id'],
                 mb_substr((string)($res['erro'] ?? ''), 0, 500), $usuarioId ?: null]);
        }
        $sucesso = count(array_filter($resultados, fn($r) => $r['status'] === 'sucesso'));
        $erros = count(array_filter($resultados, fn($r) => $r['status'] === 'erro'));
        $jaFat = count(array_filter($resultados, fn($r) => $r['status'] === 'ja_faturado'));
        $totalSucesso = round(array_sum(array_map(
            fn($r) => $r['status'] === 'sucesso' ? (float)$r['valor'] : 0.0, $resultados)), 2);
        $statusLote = $erros === 0 ? 'concluido' : ($sucesso + $jaFat > 0 ? 'parcial' : 'falhou');
        pdvDbExec($conn, "UPDATE `{$p}faturamento_lotes` SET qtd_sucesso = ?, qtd_erro = ?,
                qtd_ja_faturado = ?, total = ?, status = ? WHERE id = ?",
            [$sucesso, $erros, $jaFat, $totalSucesso, $statusLote, $loteId]);
        return [200, ['lote_id' => $loteId, 'ja_existia' => false,
            'forma_pagamento' => $forma, 'vencimento' => $vencimento, 'recebido' => $recebido,
            'cliente_misto' => count($clientesLote) > 1,
            'resultados' => $resultados,
            'resumo' => ['sucesso' => $sucesso, 'erro' => $erros,
                'ja_faturado' => $jaFat, 'total' => $totalSucesso]]];
    }
    }
    } catch (Throwable $e) {
        error_log('[faturamento] ' . get_class($e) . ' ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine());
        return [500, ['code' => 'INTERNAL', 'message' => 'Erro tratado no Painel ao processar Faturamento. Tente de novo; se repetir, confira o log do Painel.']];
    } finally {
        $conn->close();
    }
    return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de Faturamento não encontrada.']];
}
