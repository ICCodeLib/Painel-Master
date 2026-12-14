<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: pdv
 * PDV/Frente de Caixa: schema, config, turnos, sync, login do operador, QR de OS/pedido.
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */


/* =====================================================================
 * PDV / Frente de Caixa via Painel (backend das rotas pdv/*)
 * ---------------------------------------------------------------------
 * Dados próprios do PDV (app_pdv_*, prefixo configurável) são lidos e
 * gravados pelo Painel no banco da base; dados nativos (produtos,
 * clientes, venda, estoque, financeiro) vão SEMPRE pela APIv2 da base
 * via Painel (maposApiRequest). A tela do módulo é só apresentação e
 * chama api/modulos.php com a chave da instalação; nunca fala direto
 * com a base e nunca recebe a credencial da API da base.
 *
 * Valores monetários do PDV são CENTAVOS (inteiro) em todas as rotas e
 * tabelas próprias. A conversão para decimal acontece só na fronteira
 * com a APIv2 da base.
 *
 * Venda na base (mesmo caminho de pedidos/converter_venda +
 * pedidos/importar_para, completado com o faturamento):
 *   POST vendas {cliente_id, vendedor_id, status:Aberto, observacoes}
 *   POST vendas/{id}/produtos {produto_id, quantidade, preco, desconto}
 *        (adicionar item baixa o estoque e zera o desconto geral,
 *         por isso o desconto geral vai DEPOIS dos itens)
 *   PUT  vendas/{id}/desconto {tipo:real, valor}  (substitui o atual)
 *   POST vendas/{id}/faturar {descricao, vencimento, forma_pagamento,
 *        recebido, data_recebimento, observacoes}
 *        (cria o lançamento financeiro e marca a venda como Faturado)
 * A base aceita UM lançamento/forma por faturamento: usa-se a forma de
 * maior valor aplicado (fiado vira "Boleto" a receber, sem gateway);
 * o detalhamento da divisão de pagamentos fica em app_pdv_pagamentos e
 * vai resumido nas observações do faturamento. Pagamentos são registro
 * manual do operador (dinheiro/pix/cartões/fiado), sem gateway.
 *
 * Cliente: a venda da base exige cliente_id. Sem cliente informado (e
 * config não exigindo), usa-se o cliente genérico "Consumidor Final",
 * buscado pelo nome exato via APIv2 e criado se não existir; o id fica
 * guardado em app_pdv_config (consumidor_final_cliente_id). Fiado exige
 * cliente real informado (nunca o genérico).
 *
 * Desconto: itens[].desconto_centavos é o desconto da linha;
 * desconto_total_centavos é o desconto GERAL da venda, além dos itens
 * (alias aceito: desconto_geral_centavos). O limite desconto_max_pct da
 * config vale sobre a soma (itens + geral) em relação ao subtotal.
 *
 * Pagamentos: valor_centavos é o valor apresentado na forma e
 * recebido_centavos o entregue pelo cliente (dinheiro). O troco é o
 * excesso sobre o total mais (recebido - valor) em dinheiro; o excesso
 * só pode vir de dinheiro e reduz o valor aplicado em dinheiro que
 * fica gravado (é esse aplicado que entra na conferência do caixa).
 *
 * Cancelamento: só administrador (config permissoes.cancelar, padrão
 * admin) cancela venda já faturada. Tenta-se PATCH vendas/{id}
 * {status:Cancelado} na base (devolve o estoque quando a base aceita);
 * venda faturada pode ser recusada pela base (edição bloqueada) — nesse
 * caso a venda PDV é marcada cancelada, a pendência de estorno na base
 * fica registrada em app_pdv_auditoria/app_pdv_sync_queue e a resposta
 * avisa (pendencia_base). Nenhuma escrita direta em tabela nativa.
 * ===================================================================== */

/**
 * Registro declarativo de formas de pagamento do PDV (v1.3.0):
 * id => [label, base (forma equivalente no faturamento da base),
 * provedor (slug do módulo provedor; 'manual' = registro do operador),
 * tipo manual|gateway, requer_cliente, permite_troco].
 *
 * Ponto de extensão p/ gateways futuros (módulos de gateway p/ Painel
 * e MapOS, ainda NÃO implementados): um módulo provedor declara suas
 * formas em config `formas_gateway` (lista de {id,label,base,provedor,
 * requer_cliente}) gravada via pdv/admin/config; o Core valida e
 * expõe no registro sem código por gateway. Sem declaração, só as
 * formas manuais atuais existem — comportamento idêntico ao anterior.
 * Contrato completo: docs/GATEWAYS-PAGAMENTO.md (módulo PDV) e
 * docs/PDV-BACKEND.md (Core).
 */
function pdvFormasPagamento(?array $config = null): array {
    $formas = [
        'dinheiro' => ['label' => 'Dinheiro', 'base' => 'Dinheiro', 'provedor' => 'manual',
            'tipo' => 'manual', 'requer_cliente' => false, 'permite_troco' => true],
        'pix' => ['label' => 'Pix', 'base' => 'Pix', 'provedor' => 'manual',
            'tipo' => 'manual', 'requer_cliente' => false, 'permite_troco' => false],
        'cartao_credito' => ['label' => 'Cartão de crédito', 'base' => 'Cartão de Crédito',
            'provedor' => 'manual', 'tipo' => 'manual', 'requer_cliente' => false, 'permite_troco' => false],
        'cartao_debito' => ['label' => 'Cartão de débito', 'base' => 'Cartão de Débito',
            'provedor' => 'manual', 'tipo' => 'manual', 'requer_cliente' => false, 'permite_troco' => false],
        'fiado' => ['label' => 'Fiado', 'base' => 'Boleto', 'provedor' => 'manual',
            'tipo' => 'manual', 'requer_cliente' => true, 'permite_troco' => false],
        // Vale-troca gerado na devolução (saldo conferido/baixado no
        // Painel; código do vale vai em referencia_externa).
        'vale_troca' => ['label' => 'Vale-troca', 'base' => 'Dinheiro', 'provedor' => 'manual',
            'tipo' => 'manual', 'requer_cliente' => false, 'permite_troco' => false],
        // TEF/maquininha SEM integração com pinpad (sem credencial/SDK
        // do adquirente): registro manual com NSU/autorização
        // obrigatórios p/ conciliar com o comprovante da maquininha.
        'tef_credito' => ['label' => 'TEF crédito', 'base' => 'Cartão de Crédito', 'provedor' => 'manual',
            'tipo' => 'manual', 'requer_cliente' => false, 'permite_troco' => false],
        'tef_debito' => ['label' => 'TEF débito', 'base' => 'Cartão de Débito', 'provedor' => 'manual',
            'tipo' => 'manual', 'requer_cliente' => false, 'permite_troco' => false],
    ];
    $basesValidas = ['Dinheiro', 'Pix', 'Cartão de Crédito', 'Cartão de Débito', 'Boleto'];
    foreach ((array)($config['formas_gateway'] ?? []) as $decl) {
        if (!is_array($decl)) continue;
        $id = strtolower(trim((string)($decl['id'] ?? '')));
        $provedor = strtolower(trim((string)($decl['provedor'] ?? '')));
        $label = mb_substr(trim((string)($decl['label'] ?? '')), 0, 60);
        $base = (string)($decl['base'] ?? 'Pix');
        if (!preg_match('/^[a-z][a-z0-9_]{1,31}$/', $id) || isset($formas[$id])) continue;
        if (!preg_match('/^[a-z0-9][a-z0-9\-_]{1,63}$/', $provedor) || $provedor === 'manual') continue;
        if ($label === '' || !in_array($base, $basesValidas, true)) continue;
        $formas[$id] = ['label' => $label, 'base' => $base, 'provedor' => $provedor,
            'tipo' => 'gateway', 'requer_cliente' => !empty($decl['requer_cliente']),
            'permite_troco' => false];
    }
    return $formas;
}

/** Estados de um pagamento (gateway): pendente -> aprovado|recusado|expirado. */
function pdvEstadosPagamento(): array {
    return ['pendente', 'aprovado', 'recusado', 'expirado'];
}

/** Garante as tabelas próprias do PDV na base (prefixo configurável). */
function ensurePdvSchema(mysqli|PmBaseDb $conn, string $prefix = 'app_'): void {
    $p = sanitizeMaposTablePrefix($prefix);
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}pdv_config` (
      `chave` VARCHAR(64) NOT NULL, `valor` TEXT NULL,
      `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`chave`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}pdv_turnos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `uuid` VARCHAR(64) NULL,
      `operador_id` INT NOT NULL, `caixa_nome` VARCHAR(80) NOT NULL DEFAULT 'Caixa 1',
      `fundo_troco_centavos` BIGINT NOT NULL DEFAULT 0,
      `malote_numero` VARCHAR(60) NULL, `caixa_numero` VARCHAR(20) NULL,
      `aberto_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, `fechado_em` DATETIME NULL,
      `fechado_por` INT NULL, `status` VARCHAR(16) NOT NULL DEFAULT 'aberto',
      `conferencia` JSON NULL, `diferenca_centavos` BIGINT NULL,
      `fechamento_tipo` VARCHAR(32) NULL, `fechamento_motivo` VARCHAR(255) NULL,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_pdv_turnos_uuid` (`uuid`),
      KEY `idx_pdv_turnos_operador_status` (`operador_id`,`status`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}pdv_vendas` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `uuid` VARCHAR(64) NOT NULL,
      `turno_id` INT UNSIGNED NOT NULL, `venda_base_id` INT NULL,
      `cliente_id` INT NULL, `vendedor_id` INT NULL, `operador_id` INT NULL,
      `subtotal_centavos` BIGINT NOT NULL DEFAULT 0, `desconto_centavos` BIGINT NOT NULL DEFAULT 0,
      `total_centavos` BIGINT NOT NULL DEFAULT 0, `status` VARCHAR(16) NOT NULL DEFAULT 'finalizada',
      `origem_tipo` VARCHAR(20) NULL, `origem_id` INT NULL,
      `origem_descricao` VARCHAR(500) NULL, `garantia_dias` INT NULL,
      `motivo_cancelamento` VARCHAR(255) NULL, `dispositivo` VARCHAR(120) NULL,
      `criado_em_local` VARCHAR(40) NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_pdv_vendas_uuid` (`uuid`),
      KEY `idx_pdv_vendas_turno` (`turno_id`), KEY `idx_pdv_vendas_created` (`created_at`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}pdv_venda_itens` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `venda_id` INT UNSIGNED NOT NULL,
      `produto_id` INT NULL, `codigo` VARCHAR(60) NULL, `descricao` VARCHAR(180) NOT NULL,
      `quantidade` DECIMAL(10,2) NOT NULL DEFAULT 1,
      `preco_unitario_centavos` BIGINT NOT NULL DEFAULT 0, `desconto_centavos` BIGINT NOT NULL DEFAULT 0,
      `subtotal_centavos` BIGINT NOT NULL DEFAULT 0,
      PRIMARY KEY (`id`), KEY `idx_pdv_itens_venda` (`venda_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Pagamentos: formas manuais (provedor 'manual', estado 'aprovado')
    // e, no futuro, gateway (provedor = slug do módulo, estado
    // pendente/aprovado/recusado/expirado, referencia_externa do
    // provedor p/ conciliação; conciliado_em/conciliacao registram o
    // fechamento com o extrato do provedor). Ver pdvFormasPagamento().
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}pdv_pagamentos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `venda_id` INT UNSIGNED NOT NULL,
      `forma` VARCHAR(32) NOT NULL, `valor_centavos` BIGINT NOT NULL DEFAULT 0,
      `recebido_centavos` BIGINT NOT NULL DEFAULT 0, `troco_centavos` BIGINT NOT NULL DEFAULT 0,
      `provedor` VARCHAR(64) NOT NULL DEFAULT 'manual',
      `estado` VARCHAR(16) NOT NULL DEFAULT 'aprovado',
      `referencia_externa` VARCHAR(160) NULL,
      `conciliado_em` DATETIME NULL, `conciliacao` JSON NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_pdv_pagamentos_venda` (`venda_id`),
      KEY `idx_pdv_pagamentos_estado` (`provedor`,`estado`),
      UNIQUE KEY `uq_pdv_pagamentos_ref` (`provedor`,`referencia_externa`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}pdv_movimentacoes` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `uuid` VARCHAR(64) NULL,
      `turno_id` INT UNSIGNED NOT NULL, `tipo` VARCHAR(16) NOT NULL,
      `valor_centavos` BIGINT NOT NULL DEFAULT 0, `motivo` VARCHAR(255) NULL,
      `usuario_id` INT NULL, `autorizador_id` INT NULL,
      `autorizador_nome` VARCHAR(120) NULL, `autorizado_em` DATETIME NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_pdv_mov_uuid` (`uuid`),
      KEY `idx_pdv_mov_turno` (`turno_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}pdv_auditoria` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `acao` VARCHAR(48) NOT NULL,
      `usuario_id` INT NULL, `turno_id` INT UNSIGNED NULL, `venda_id` INT UNSIGNED NULL,
      `motivo` VARCHAR(255) NULL, `detalhes` JSON NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_pdv_auditoria_created` (`created_at`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}pdv_sync_queue` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `uuid` VARCHAR(64) NOT NULL,
      `tipo` VARCHAR(48) NOT NULL, `payload` JSON NULL,
      `estado` VARCHAR(16) NOT NULL DEFAULT 'pendente', `tentativas` INT NOT NULL DEFAULT 0,
      `ultimo_erro` VARCHAR(500) NULL,
      `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_pdv_sync_estado` (`estado`), KEY `idx_pdv_sync_uuid` (`uuid`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Caixas (PDVs) e terminais vinculados: empresa com vários caixas.
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}pdv_caixas` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `nome` VARCHAR(80) NOT NULL,
      `numero` VARCHAR(20) NULL, `loja_setor` VARCHAR(80) NULL,
      `ativo` TINYINT(1) NOT NULL DEFAULT 1,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}pdv_terminais` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `caixa_id` INT UNSIGNED NOT NULL,
      `nome` VARCHAR(80) NOT NULL, `identificacao` VARCHAR(160) NULL,
      `token_hash` VARCHAR(64) NOT NULL, `operador_id` INT NULL,
      `ativo` TINYINT(1) NOT NULL DEFAULT 1, `ultimo_acesso_em` DATETIME NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_pdv_terminais_token` (`token_hash`),
      KEY `idx_pdv_terminais_caixa` (`caixa_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Redução Z + verificação dos fechamentos (PDV v1.6.46): uma Z
    // por turno fechado (UNIQUE turno_id = idempotente), numeração
    // sequencial GERAL da base (não por caixa/terminal), snapshot
    // congelado em `dados` (reimpressão fiel) e estado da
    // conferência remota da Retaguarda (pendente|conferido|divergente).
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}pdv_reducoes_z` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `turno_id` INT UNSIGNED NOT NULL, `numero` BIGINT NOT NULL,
      `caixa_id` INT UNSIGNED NULL, `terminal_id` INT UNSIGNED NULL,
      `caixa_nome` VARCHAR(80) NULL,
      `operador_id` INT NULL, `fechado_por` INT NULL,
      `fechamento_tipo` VARCHAR(32) NULL,
      `dados` JSON NULL,
      `conferencia_estado` VARCHAR(16) NOT NULL DEFAULT 'pendente',
      `conferido_por` INT NULL, `conferido_em` DATETIME NULL,
      `divergencia_motivo` VARCHAR(255) NULL,
      `autoaprovacao` TINYINT(1) NOT NULL DEFAULT 0,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_pdv_reducao_z_turno` (`turno_id`),
      UNIQUE KEY `uq_pdv_reducao_z_numero` (`numero`),
      KEY `idx_pdv_reducao_z_estado` (`conferencia_estado`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Senha de acesso do PDV por operador (PDV v1.6.46): alternativa
    // GARANTIDA ao login da base no caixa — quando a senha da base
    // não confere (hash truncado/legado, senha salva antiga do app
    // instalado, duplicado), o Painel tenta esta senha, definida
    // pelo admin (pmPdvAdmin) na Retaguarda/central. SÓ o hash
    // (password_hash) fica gravado, na tabela própria do PDV no
    // banco da base via Painel (padrão app_pdv_*); nunca texto,
    // nunca no navegador, nunca devolvida em rota nenhuma.
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}pdv_operador_senhas` (
      `usuario_id` INT NOT NULL,
      `senha_hash` VARCHAR(255) NOT NULL,
      `definida_por` INT NULL,
      `definida_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `ultimo_uso_em` DATETIME NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`usuario_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Limite de tentativas do login do caixa (PDV v1.6.35): tabela
    // PROPRIA do PDV, separada do Limite_login nativo da base
    // (escopo 'usuario' compartilhado com o login do sistema: falha
    // no caixa bloqueava o sistema e vice-versa, IP da loja somava
    // tudo e sucesso nao limpava o IP — testar virava bloqueio de
    // ate 1h sem nem conferir a senha). Chave e HMAC (segredo no
    // Painel): nenhum identificador/IP puro gravado.
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}pdv_login_tentativas` (
      `chave_hash` CHAR(64) NOT NULL,
      `tipo` VARCHAR(16) NOT NULL,
      `falhas` INT NOT NULL DEFAULT 0,
      `bloqueado_ate` DATETIME NULL,
      `ultima_falha` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`chave_hash`),
      KEY `idx_pdv_login_bloqueio` (`bloqueado_ate`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Essenciais 2026-12-12: venda suspensa/orçamento, devolução/
    // estorno parcial, vale-troca e cobrança Pix (QR + confirmação).
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}pdv_suspensas` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `uuid` VARCHAR(64) NOT NULL,
      `tipo` VARCHAR(16) NOT NULL DEFAULT 'suspensa',
      `operador_id` INT NULL, `caixa_id` INT UNSIGNED NULL, `terminal_id` INT UNSIGNED NULL,
      `cliente_id` INT NULL, `cliente_nome` VARCHAR(160) NULL,
      `vendedor_id` INT NULL, `itens` JSON NULL, `desconto_centavos` BIGINT NOT NULL DEFAULT 0,
      `total_centavos` BIGINT NOT NULL DEFAULT 0, `observacoes` VARCHAR(500) NULL,
      `status` VARCHAR(16) NOT NULL DEFAULT 'aberta',
      `validade_ate` DATE NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_pdv_suspensas_uuid` (`uuid`),
      KEY `idx_pdv_suspensas_status` (`status`,`tipo`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}pdv_devolucoes` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `uuid` VARCHAR(64) NOT NULL,
      `venda_id` INT UNSIGNED NOT NULL, `turno_id` INT UNSIGNED NULL,
      `operador_id` INT NULL, `cliente_id` INT NULL,
      `valor_centavos` BIGINT NOT NULL DEFAULT 0,
      `forma_estorno` VARCHAR(32) NOT NULL DEFAULT 'dinheiro',
      `vale_codigo` VARCHAR(32) NULL, `motivo` VARCHAR(500) NULL,
      `estoque_devolvido` TINYINT(1) NOT NULL DEFAULT 0,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_pdv_devolucoes_uuid` (`uuid`),
      KEY `idx_pdv_devolucoes_venda` (`venda_id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}pdv_devolucao_itens` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `devolucao_id` INT UNSIGNED NOT NULL,
      `venda_item_id` INT UNSIGNED NULL, `produto_id` INT NULL,
      `descricao` VARCHAR(180) NOT NULL, `quantidade` DECIMAL(10,3) NOT NULL DEFAULT 1,
      `valor_centavos` BIGINT NOT NULL DEFAULT 0, `serial` VARCHAR(120) NULL,
      PRIMARY KEY (`id`), KEY `idx_pdv_dev_itens_dev` (`devolucao_id`),
      KEY `idx_pdv_dev_itens_venda_item` (`venda_item_id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}pdv_vales` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `codigo` VARCHAR(32) NOT NULL,
      `cliente_id` INT NULL, `valor_centavos` BIGINT NOT NULL DEFAULT 0,
      `saldo_centavos` BIGINT NOT NULL DEFAULT 0,
      `origem_tipo` VARCHAR(24) NULL, `origem_id` INT UNSIGNED NULL,
      `status` VARCHAR(16) NOT NULL DEFAULT 'ativo', `validade_ate` DATE NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_pdv_vales_codigo` (`codigo`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}pdv_pix_cobrancas` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `txid` VARCHAR(35) NOT NULL,
      `valor_centavos` BIGINT NOT NULL DEFAULT 0,
      `estado` VARCHAR(16) NOT NULL DEFAULT 'pendente',
      `operador_id` INT NULL, `turno_id` INT UNSIGNED NULL,
      `venda_uuid` VARCHAR(64) NULL, `confirmado_por` INT NULL,
      `confirmado_em` DATETIME NULL, `expira_em` DATETIME NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_pdv_pix_txid` (`txid`),
      KEY `idx_pdv_pix_estado` (`estado`,`created_at`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Migrações idempotentes em instalações que já tinham as tabelas.
    $adds = [
        "{$p}pdv_vendas" => ['origem_tipo' => 'VARCHAR(20) NULL', 'origem_id' => 'INT NULL',
            'caixa_id' => 'INT UNSIGNED NULL', 'terminal_id' => 'INT UNSIGNED NULL',
            // Venda sincronizada apos fechamento administrativo (retaguarda).
            'ajuste_pos_fechamento' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'cliente_nome' => 'VARCHAR(160) NULL',
            'comissao_centavos' => 'BIGINT NOT NULL DEFAULT 0',
            'comissao_pct' => 'DECIMAL(6,2) NULL',
            // OS importada: descrição do serviço + garantia da OS
            // (somente leitura no PDV; snapshot do que veio da base).
            'origem_descricao' => 'VARCHAR(500) NULL',
            'garantia_dias' => 'INT NULL'],
        "{$p}pdv_turnos" => ['caixa_id' => 'INT UNSIGNED NULL', 'terminal_id' => 'INT UNSIGNED NULL',
            // Abertura: malote (opcional) + número do caixa das
            // configurações (snapshot; operador não troca).
            'malote_numero' => 'VARCHAR(60) NULL',
            'caixa_numero' => 'VARCHAR(20) NULL',
            // Fechamento: operador (no caixa) x retaguarda_offline (administrativo).
            'fechamento_tipo' => 'VARCHAR(32) NULL', 'fechamento_motivo' => 'VARCHAR(255) NULL'],
        "{$p}pdv_movimentacoes" => ['ajuste_pos_fechamento' => 'TINYINT(1) NOT NULL DEFAULT 0',
            // Autorização de admin no ato (sangria/suprimento).
            'autorizador_id' => 'INT NULL', 'autorizador_nome' => 'VARCHAR(120) NULL',
            'autorizado_em' => 'DATETIME NULL'],
        // Gateways futuros (v1.3.0): provedor/estado/referência/conciliação.
        "{$p}pdv_pagamentos" => ['provedor' => "VARCHAR(64) NOT NULL DEFAULT 'manual'",
            'estado' => "VARCHAR(16) NOT NULL DEFAULT 'aprovado'",
            'referencia_externa' => 'VARCHAR(160) NULL',
            'conciliado_em' => 'DATETIME NULL', 'conciliacao' => 'JSON NULL',
            'created_at' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
            'updated_at' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'],
        // Comprovante (v1.6.6): código do item e nome do cliente p/
        // reimpressão fiel ao layout (sem depender da tela da venda).
        "{$p}pdv_venda_itens" => ['codigo' => 'VARCHAR(60) NULL',
            // Serial/IMEI e garantia por item (comprovante/consulta).
            'serial' => 'VARCHAR(120) NULL', 'garantia_meses' => 'INT NULL',
            'quantidade_devolvida' => 'DECIMAL(10,3) NOT NULL DEFAULT 0'],
        // (comissão/cliente_nome/origem entraram na entrada
        // pdv_vendas acima — chave duplicada apagaria o restante.)
        // PDV offline (v1.1.0): desfecho da fila sincronizada.
        "{$p}pdv_sync_queue" => ['dispositivo' => 'VARCHAR(160) NULL',
            'terminal_id' => 'INT UNSIGNED NULL', 'caixa_id' => 'INT UNSIGNED NULL',
            'operador_id' => 'INT NULL', 'criado_em_local' => 'VARCHAR(40) NULL',
            'resultado' => 'JSON NULL', 'resolvido_por' => 'INT NULL',
            'resolvido_em' => 'DATETIME NULL', 'resolucao' => 'VARCHAR(255) NULL'],
    ];
    foreach ($adds as $table => $cols) {
        $existing = [];
        if ($res = @$conn->query("SHOW COLUMNS FROM `{$table}`")) {
            while ($r = $res->fetch_assoc()) $existing[strtolower((string)$r['Field'])] = true;
            $res->free();
        }
        foreach ($cols as $col => $def) {
            if (!isset($existing[$col])) {
                @$conn->query("ALTER TABLE `{$table}` ADD COLUMN `{$col}` {$def}");
            }
        }
    }
    @$conn->query("ALTER TABLE `{$p}pdv_venda_itens` MODIFY `quantidade` DECIMAL(10,3) NOT NULL DEFAULT 1");
    @$conn->query("ALTER TABLE `{$p}pdv_pagamentos` ADD KEY `idx_pdv_pagamentos_estado` (`provedor`,`estado`)");
    @$conn->query("ALTER TABLE `{$p}pdv_pagamentos` ADD UNIQUE KEY `uq_pdv_pagamentos_ref` (`provedor`,`referencia_externa`)");
}

/** Caixa/terminal normalizados (nunca expõe token/hash). */
function pdvCaixaNormalizar(?array $row): ?array {
    if (!$row) return null;
    return ['id' => (int)$row['id'], 'nome' => (string)$row['nome'],
        'numero' => $row['numero'] ?? null, 'loja_setor' => $row['loja_setor'] ?? null,
        'ativo' => !empty($row['ativo']), 'created_at' => $row['created_at'] ?? null];
}
function pdvTerminalNormalizar(?array $row): ?array {
    if (!$row) return null;
    return ['id' => (int)$row['id'], 'caixa_id' => (int)$row['caixa_id'],
        'caixa_nome' => $row['caixa_nome'] ?? null, 'nome' => (string)$row['nome'],
        'identificacao' => $row['identificacao'] ?? null,
        'operador_id' => isset($row['operador_id']) && $row['operador_id'] !== null ? (int)$row['operador_id'] : null,
        'ativo' => !empty($row['ativo']), 'ultimo_acesso_em' => $row['ultimo_acesso_em'] ?? null,
        'created_at' => $row['created_at'] ?? null];
}
/** Resolve terminal pelo token (identificação sem senha; login continua exigido). */
function pdvTerminalPorToken(mysqli|PmBaseDb $conn, string $p, string $token): ?array {
    $token = trim($token);
    if (!preg_match('/^[A-Za-z0-9\-_]{16,80}$/', $token)) return null;
    $row = pdvDbOne($conn, "SELECT t.*, c.nome AS caixa_nome, c.ativo AS caixa_ativo
        FROM `{$p}pdv_terminais` t JOIN `{$p}pdv_caixas` c ON c.id = t.caixa_id
        WHERE t.token_hash = ?", [hash('sha256', $token)]);
    if (!$row) return null;
    $t = pdvTerminalNormalizar($row);
    $t['caixa_ativo'] = !empty($row['caixa_ativo']);
    return $t;
}

/** SELECT genérico nas tabelas próprias (mysqli ou fallback PDO). */
function pdvDbAll(mysqli|PmBaseDb $conn, string $sql, array $params = []): array {
    $st = $conn->prepare($sql);
    if (!$st) throw new RuntimeException('Falha ao preparar consulta do PDV: ' . (string)($conn->error ?? ''));
    if ($params) {
        $types = '';
        foreach ($params as $v) $types .= is_int($v) ? 'i' : (is_float($v) ? 'd' : 's');
        $st->bind_param($types, ...$params);
    }
    if (!$st->execute()) {
        $erro = (string)($conn->error ?? '');
        $st->close();
        throw new RuntimeException('Falha em consulta do PDV' . ($erro !== '' ? ': ' . $erro : '.'));
    }
    $rows = [];
    $res = $st->get_result();
    if ($res) while ($r = $res->fetch_assoc()) $rows[] = $r;
    $st->close();
    return $rows;
}

function pdvDbOne(mysqli|PmBaseDb $conn, string $sql, array $params = []): ?array {
    $rows = pdvDbAll($conn, $sql, $params);
    return $rows[0] ?? null;
}

/** INSERT/UPDATE genérico; retorna o insert_id (0 em UPDATE). */
function pdvDbExec(mysqli|PmBaseDb $conn, string $sql, array $params = []): int {
    pdvDbAll($conn, $sql, $params);
    return (int)$conn->insert_id;
}

function pdvNovoUuid(): string {
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

function pdvUuidValido(string $uuid): bool {
    return (bool)preg_match('/^[A-Za-z0-9][A-Za-z0-9\-_]{7,63}$/', $uuid);
}

/** Centavos (inteiro) -> decimal da APIv2 ("12.34"). */
function pdvCentavosDecimal(int $centavos): string {
    return number_format($centavos / 100, 2, '.', '');
}

/** Decimal da APIv2 (string/float) -> centavos (inteiro). */
function pdvDecimalCentavos($valor): int {
    return (int)round(((float)str_replace(',', '.', (string)$valor)) * 100);
}


/** CRC16-CCITT (0xFFFF) do BR Code Pix. */
function pdvPixCrc16(string $payload): string {
    $crc = 0xFFFF;
    for ($i = 0, $n = strlen($payload); $i < $n; $i++) {
        $crc ^= ord($payload[$i]) << 8;
        for ($j = 0; $j < 8; $j++) {
            $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
            $crc &= 0xFFFF;
        }
    }
    return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
}
function pdvPixCampo(string $id, string $valor): string {
    return $id . str_pad((string)strlen($valor), 2, '0', STR_PAD_LEFT) . $valor;
}
function pdvPixTexto(string $texto, int $max): string {
    $t = strtr(mb_strtoupper(trim($texto)), ['Á'=>'A','À'=>'A','Ã'=>'A','Â'=>'A','É'=>'E','Ê'=>'E',
        'Í'=>'I','Ó'=>'O','Õ'=>'O','Ô'=>'O','Ú'=>'U','Ç'=>'C']);
    $t = preg_replace('/[^A-Z0-9 ]/', '', $t) ?? '';
    return mb_substr(trim(preg_replace('/\s+/', ' ', $t) ?? ''), 0, $max);
}
/**
 * Pix copia-e-cola (BR Code estático com valor + txid). Sem
 * credencial de PSP/banco não há consulta automática de pagamento:
 * a confirmação é manual do operador (ver pdv/pix/confirmar) ou por
 * webhook de um provedor futuro. Retorna null sem chave.
 */
function pdvPixBrCode(string $chave, string $nome, string $cidade,
                      int $valorCentavos, string $txid): ?string {
    $chave = trim($chave);
    if ($chave === '' || $valorCentavos <= 0) return null;
    $txid = preg_replace('/[^A-Za-z0-9]/', '', $txid) ?: '***';
    $txid = substr($txid, 0, 25);
    $mai = pdvPixCampo('00', 'br.gov.bcb.pix') . pdvPixCampo('01', $chave);
    $payload = pdvPixCampo('00', '01')
        . pdvPixCampo('26', $mai)
        . pdvPixCampo('52', '0000')
        . pdvPixCampo('53', '986')
        . pdvPixCampo('54', number_format($valorCentavos / 100, 2, '.', ''))
        . pdvPixCampo('58', 'BR')
        . pdvPixCampo('59', pdvPixTexto($nome !== '' ? $nome : 'LOJA', 25))
        . pdvPixCampo('60', pdvPixTexto($cidade !== '' ? $cidade : 'SAO PAULO', 15))
        . pdvPixCampo('62', pdvPixCampo('05', $txid))
        . '6304';
    return $payload . pdvPixCrc16($payload);
}
/**
 * Etiqueta de balança EAN-13 prefixo 2: 2 + código(6) + valor/peso(5)
 * + dígito. Modo preco: valor em centavos; modo peso: gramas.
 * Retorna ['codigo_produto','valor_centavos'|'peso_gramas'] ou null.
 */
function pdvBalancaParse(string $codigo, string $modo = 'preco'): ?array {
    $c = preg_replace('/\D/', '', $codigo) ?? '';
    if (strlen($c) !== 13 || $c[0] !== '2') return null;
    $produto = ltrim(substr($c, 1, 6), '0');
    $campo = (int)substr($c, 7, 5);
    if ($produto === '' || $campo <= 0) return null;
    return $modo === 'peso'
        ? ['codigo_produto' => $produto, 'peso_gramas' => $campo,
           'quantidade_kg' => round($campo / 1000, 3)]
        : ['codigo_produto' => $produto, 'valor_centavos' => $campo];
}
/** Comissão da venda (centavos) sobre o total, pct da config. */
function pdvComissaoCentavos(int $totalCentavos, float $pct): int {
    if ($totalCentavos <= 0 || $pct <= 0) return 0;
    return (int)round($totalCentavos * $pct / 100);
}

function pdvConfigPadrao(): array {
    return [
        'exigir_cliente' => false,
        'desconto_max_pct' => 10.0,
        'sangria_exige_admin' => true,
        // Sangria E suprimento exigem autenticação de administrador
        // de Frente de Caixa (pmPdvAdmin) no ato (padrão ligado;
        // desligar só admin, com aviso). Offline: bloqueado.
        'movimentacao_exige_autenticacao_admin' => true,
        'formas_ativas' => array_keys(pdvFormasPagamento()),
        'comprovante_largura_mm' => 80,
        'comprovante_cabecalho' => '',
        'comprovante_rodape' => '',
        // Layout do comprovante (PDV v1.6.6): editor na Retaguarda +
        // central de configurações (configSchema), sincronizado p/
        // app_pdv_config (moduleConfigLegacyMap). Padrões = cupom
        // anterior (tudo visível, QR/chave Pix desligados).
        'comprovante_empresa_nome' => '',
        'comprovante_empresa_documento' => '',
        'comprovante_empresa_endereco' => '',
        'comprovante_empresa_telefone' => '',
        'comprovante_empresa_logo_url' => '',
        'comprovante_titulo' => '',
        'comprovante_fonte' => 'normal',
        'comprovante_vias' => 1,
        'comprovante_mostrar_cliente' => true,
        'comprovante_mostrar_operador' => true,
        'comprovante_mostrar_caixa' => true,
        'comprovante_mostrar_data' => true,
        'comprovante_mostrar_numero' => true,
        'comprovante_mostrar_codigo_item' => true,
        'comprovante_mostrar_descontos' => true,
        'comprovante_mostrar_pagamentos' => true,
        'comprovante_mostrar_troco' => true,
        'comprovante_mostrar_qr' => false,
        'comprovante_mostrar_chave_pix' => false,
        'comprovante_chave_pix' => '',
        'fiado_prazo_dias' => 30,
        'permissoes' => ['desconto' => 'operador', 'cancelar' => 'admin', 'fechar' => 'operador'],
        'consumidor_final_cliente_id' => null,
        // Cliente padrão EXPLÍCITO (v1.2.0 do PDV): id escolhido pelo
        // admin (central ou admin do PDV) p/ venda sem cliente
        // identificado, no lugar do genérico automático. O id do
        // genérico automático também mora em consumidor_final_*
        // (cache), mas com explicito=false — é isso que distingue.
        'consumidor_final_cliente_nome' => '',
        'consumidor_final_explicito' => false,
        // Aparência/protetor de tela do PDV + TV Corporativa (tv/*):
        // fundo do caixa e protetor por inatividade; com
        // tv_corporativa_ativa o protetor consome tv/terminal.
        'fundo_tipo' => 'padrao',
        'fundo_cor' => '',
        'fundo_cor2' => '',
        'fundo_imagem_url' => '',
        'protetor_ativo' => true,
        'protetor_minutos' => 5,
        'protetor_tipo' => 'tv',
        'protetor_midia_url' => '',
        'protetor_relogio' => true,
        'protetor_nome_empresa' => '',
        'protetor_nao_com_venda' => true,
        'tv_corporativa_ativa' => false,
        // PDV offline (v1.1.0): cache local + fila no navegador;
        // fiado/Pagar Depois é sempre bloqueado offline (regra fixa).
        'offline_ativo' => true,
        // Banco local (cache) e impressao do terminal (v1.6.4):
        // verificacao periodica configuravel e impressora padrao
        // local p/ impressao silenciosa via lancador/quiosque.
        'cache_atualizacao_minutos' => 15,
        'impressora_padrao' => '',
        'impressao_silenciosa' => false,
        'impressao_automatica' => true,
        // Instalador do caixa (v1.6.9): aplicadas no terminal pelo
        // pacote/lancador (atalhos, iniciar com o Windows, tela cheia).
        'instalador_iniciar_windows' => false,
        'instalador_atalho_area_trabalho' => true,
        'instalador_tela_cheia' => false,
        // Impressão de etiquetas no terminal do caixa (Gerenciador
        // de Impressões): o instalador leva o PM-Impressao.exe e
        // estas opções viram o dados/pm-impressao.json inicial.
        'etiquetas_servidor_ativo' => true,
        'etiquetas_situacao_padrao' => 'produto_preco',
        'etiquetas_perfil_padrao' => 'argox_80',
        'etiquetas_colunas' => 2,
        'etiquetas_impressora' => '',
        'etiquetas_porta' => 17890,
        // Tecla de chamada do caixa (PDV v1.5.0): F12 padrão,
        // escolhível na central/admin do PDV (sincronizado).
        'chamada_tecla' => 'F12',
        // Atalho p/ minimizar o caixa (1.7.0m): sem tecla F p/ não
        // brigar com F2..F12 do caixa; F12 segue comunicação/fila.
        'minimizar_atalho' => 'Alt+M',
        // Formas declaradas por módulos de gateway futuros (v1.3.0):
        // [{id,label,base,provedor,requer_cliente}]; vazio = só manual.
        'formas_gateway' => [],
        // Essenciais 2026-12-12.
        'pix_chave' => '', 'pix_nome' => '', 'pix_cidade' => '',
        'pix_exige_confirmacao' => false, 'pix_expira_minutos' => 30,
        'tef_ativo' => false,
        'comissao_pct' => 0.0,
        'garantia_meses_padrao' => 0,
        'serial_obrigatorio' => false,
        'venda_fracionada_ativa' => false,
        'balanca_ativa' => false, 'balanca_modo' => 'preco',
        'orcamento_validade_dias' => 7,
        'vale_validade_dias' => 90,
        'gaveta_ativa' => false,
        // Caixa automático (1.8.6m): número/nome vêm das
        // configurações (central) ou do caixa/terminal cadastrado;
        // o operador não troca na abertura (backend recusa).
        'caixa_numero_padrao' => '1',
        'caixa_nome_padrao' => '',
        // Malote na abertura: opcional por padrão; admin pode exigir.
        'malote_obrigatorio' => false,
    ];
}

/** Config do PDV: padrões + app_pdv_config (valor JSON por chave). */
function pdvLerConfig(mysqli|PmBaseDb $conn, string $p): array {
    $config = pdvConfigPadrao();
    foreach (pdvDbAll($conn, "SELECT chave, valor FROM `{$p}pdv_config`") as $row) {
        $chave = (string)$row['chave'];
        if (!array_key_exists($chave, $config)) continue;
        $valor = json_decode((string)($row['valor'] ?? ''), true);
        if ($valor === null && trim((string)($row['valor'] ?? '')) !== 'null') continue;
        if ($chave === 'permissoes' && is_array($valor)) {
            $config['permissoes'] = array_merge($config['permissoes'], $valor);
        } else {
            $config[$chave] = $valor;
        }
    }
    if (!is_array($config['formas_gateway'])) $config['formas_gateway'] = [];
    foreach (['pix_chave' => 160, 'pix_nome' => 60, 'pix_cidade' => 40] as $kPix => $limPix) {
        $config[$kPix] = mb_substr(trim((string)($config[$kPix] ?? '')), 0, $limPix);
    }
    if ($config['pix_chave'] === '' && trim((string)($config['comprovante_chave_pix'] ?? '')) !== '') {
        $config['pix_chave'] = trim((string)$config['comprovante_chave_pix']);
    }
    // Empresa do comprovante/protetor e recebedor Pix vazios vêm do
    // emitente da base (MapOS já tem); preenchido manual fica.
    $camposEmpresa = ['comprovante_empresa_nome', 'comprovante_empresa_documento',
        'comprovante_empresa_endereco', 'comprovante_empresa_telefone',
        'comprovante_empresa_logo_url', 'protetor_nome_empresa',
        'pix_nome', 'pix_cidade'];
    $faltaEmpresa = false;
    foreach ($camposEmpresa as $kEmp) {
        if (trim((string)($config[$kEmp] ?? '')) === '') $faltaEmpresa = true;
    }
    if ($faltaEmpresa && function_exists('relatoriosEmpresa')) {
        try {
            $emp = relatoriosEmpresa($conn, []);
            $preencher = [
                'comprovante_empresa_nome' => $emp['nome'] ?? '',
                'comprovante_empresa_documento' => $emp['documento'] ?? '',
                'comprovante_empresa_endereco' => $emp['endereco'] ?? '',
                'comprovante_empresa_telefone' => $emp['telefone'] ?? '',
                'comprovante_empresa_logo_url' => $emp['logo_url'] ?? '',
                'protetor_nome_empresa' => $emp['nome'] ?? '',
                'pix_nome' => $emp['nome'] ?? '',
                'pix_cidade' => $emp['cidade'] ?? '',
            ];
            foreach ($preencher as $kEmp => $vEmp) {
                if (trim((string)($config[$kEmp] ?? '')) === ''
                    && trim((string)$vEmp) !== '') {
                    $config[$kEmp] = trim((string)$vEmp);
                }
            }
            $config['pix_nome'] = mb_substr((string)$config['pix_nome'], 0, 60);
            $config['pix_cidade'] = mb_substr((string)$config['pix_cidade'], 0, 40);
        } catch (Throwable $e) { /* sem emitente: fica como esta */ }
    }
    foreach (['pix_exige_confirmacao', 'tef_ativo', 'serial_obrigatorio',
              'venda_fracionada_ativa', 'balanca_ativa', 'gaveta_ativa'] as $kBool) {
        $config[$kBool] = !empty($config[$kBool]);
    }
    $config['pix_expira_minutos'] = max(1, min(1440, (int)($config['pix_expira_minutos'] ?? 30)));
    $config['comissao_pct'] = max(0.0, min(100.0, (float)($config['comissao_pct'] ?? 0)));
    $config['garantia_meses_padrao'] = max(0, min(120, (int)($config['garantia_meses_padrao'] ?? 0)));
    if (!in_array($config['balanca_modo'] ?? '', ['preco', 'peso'], true)) $config['balanca_modo'] = 'preco';
    $config['orcamento_validade_dias'] = max(1, min(365, (int)($config['orcamento_validade_dias'] ?? 7)));
    $config['vale_validade_dias'] = max(1, min(730, (int)($config['vale_validade_dias'] ?? 90)));
    $config['cache_atualizacao_minutos'] = max(1, min(1440, (int)($config['cache_atualizacao_minutos'] ?? 15)));
    $config['impressora_padrao'] = mb_substr(trim((string)($config['impressora_padrao'] ?? '')), 0, 160);
    $config['impressao_silenciosa'] = !empty($config['impressao_silenciosa']);
    $config['impressao_automatica'] = !isset($config['impressao_automatica']) || !empty($config['impressao_automatica']);
    foreach (['instalador_iniciar_windows','instalador_atalho_area_trabalho','instalador_tela_cheia'] as $kInst) $config[$kInst] = !empty($config[$kInst]);
    $config['etiquetas_servidor_ativo'] = !isset($config['etiquetas_servidor_ativo']) || !empty($config['etiquetas_servidor_ativo']);
    if (!in_array($config['etiquetas_situacao_padrao'] ?? '', ['produto_preco','codigo_barras','os_equipamento','prateleira','envio_retirada','lote_balanco','troca_devolucao','pedido','equipamento','pdv_comprovante','pdv_reducao_z','documento_a4','termo'], true)) {
        $config['etiquetas_situacao_padrao'] = 'produto_preco';
    }
    if (!in_array($config['etiquetas_perfil_padrao'] ?? '', ['argox_80','generica_58','generica_80','epson_t20x_80','etiqueta_rolo','a4'], true)) {
        $config['etiquetas_perfil_padrao'] = 'argox_80';
    }
    $config['etiquetas_colunas'] = max(1, min(3, (int)($config['etiquetas_colunas'] ?? 2)));
    $config['etiquetas_impressora'] = mb_substr(trim((string)($config['etiquetas_impressora'] ?? '')), 0, 160);
    $config['etiquetas_porta'] = max(1024, min(65535, (int)($config['etiquetas_porta'] ?? 17890)));
    if (!in_array($config['chamada_tecla'] ?? '', ['F12', 'F10', 'F11', 'nenhuma'], true)) {
        $config['chamada_tecla'] = 'F12';
    }
    if (!in_array($config['minimizar_atalho'] ?? '', ['Alt+M', 'Alt+J', 'Ctrl+Alt+M', 'nenhuma'], true)) {
        $config['minimizar_atalho'] = 'Alt+M';
    }
    // Layout do comprovante: normaliza enum/booleanos/textos p/ a
    // tela nunca receber valor fora do contrato (v1.6.6).
    if (!in_array($config['comprovante_fonte'] ?? '', ['compacto', 'normal', 'grande'], true)) {
        $config['comprovante_fonte'] = 'normal';
    }
    $config['comprovante_vias'] = ((int)($config['comprovante_vias'] ?? 1)) === 2 ? 2 : 1;
    $config['comprovante_largura_mm'] = ((int)($config['comprovante_largura_mm'] ?? 80)) === 58 ? 58 : 80;
    foreach (['comprovante_mostrar_cliente', 'comprovante_mostrar_operador',
              'comprovante_mostrar_caixa', 'comprovante_mostrar_data',
              'comprovante_mostrar_numero', 'comprovante_mostrar_codigo_item',
              'comprovante_mostrar_descontos', 'comprovante_mostrar_pagamentos',
              'comprovante_mostrar_troco', 'comprovante_mostrar_qr',
              'comprovante_mostrar_chave_pix'] as $chaveBool) {
        $config[$chaveBool] = !empty($config[$chaveBool]);
    }
    foreach (['comprovante_empresa_nome' => 120, 'comprovante_empresa_documento' => 40,
              'comprovante_empresa_endereco' => 200, 'comprovante_empresa_telefone' => 40,
              'comprovante_empresa_logo_url' => 500, 'comprovante_titulo' => 60,
              'comprovante_chave_pix' => 160] as $chaveTexto => $limite) {
        $config[$chaveTexto] = mb_substr(trim((string)($config[$chaveTexto] ?? '')), 0, $limite);
    }
    // Logo: só http(s) ou caminho da própria base (sem javascript:/data:).
    $logo = $config['comprovante_empresa_logo_url'];
    if ($logo !== '' && !preg_match('#^(https?://|/[^/])#i', $logo)) {
        $config['comprovante_empresa_logo_url'] = '';
    }
    $config['caixa_numero_padrao'] = mb_substr(trim((string)($config['caixa_numero_padrao'] ?? '1')), 0, 20) ?: '1';
    $config['caixa_nome_padrao'] = mb_substr(trim((string)($config['caixa_nome_padrao'] ?? '')), 0, 80);
    $config['malote_obrigatorio'] = !empty($config['malote_obrigatorio']);
    $config['formas_ativas'] = array_values(array_intersect(
        array_map('strval', (array)$config['formas_ativas']),
        array_keys(pdvFormasPagamento($config))));
    return $config;
}

function pdvSalvarConfigChave(mysqli|PmBaseDb $conn, string $p, string $chave, $valor): void {
    pdvDbExec($conn, "INSERT INTO `{$p}pdv_config` (chave, valor) VALUES (?, ?)
        ON DUPLICATE KEY UPDATE valor = VALUES(valor)",
        [$chave, json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
}

function pdvFormasResposta(array $config): array {
    $ativas = (array)($config['formas_ativas'] ?? []);
    $out = [];
    foreach (pdvFormasPagamento($config) as $id => $f) {
        $out[] = ['id' => $id, 'label' => $f['label'], 'ativo' => in_array($id, $ativas, true),
            'provedor' => $f['provedor'], 'tipo' => $f['tipo'],
            'requer_cliente' => $f['requer_cliente'], 'permite_troco' => $f['permite_troco'],
            'estados' => $f['tipo'] === 'gateway' ? pdvEstadosPagamento() : ['aprovado']];
    }
    return $out;
}

function pdvAuditar(mysqli|PmBaseDb $conn, string $p, string $acao, ?int $usuarioId,
                    ?int $turnoId = null, ?int $vendaId = null, ?string $motivo = null, array $detalhes = []): void {
    pdvDbExec($conn, "INSERT INTO `{$p}pdv_auditoria` (acao, usuario_id, turno_id, venda_id, motivo, detalhes)
        VALUES (?, ?, ?, ?, ?, ?)",
        [$acao, $usuarioId, $turnoId, $vendaId, $motivo !== null ? mb_substr($motivo, 0, 255) : null,
         $detalhes ? json_encode($detalhes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null]);
}

function pdvSyncRegistrar(mysqli|PmBaseDb $conn, string $p, string $uuid, string $tipo,
                          array $payload, string $estado, ?string $erro = null): int {
    // Credencial nunca persiste na fila (autorizador de movimentação).
    unset($payload['autorizador_senha'], $payload['autorizador_identificador'], $payload['senha'],
        $payload['fechamento_senha'], $payload['senha_fechamento'],
        $payload['senha_confirmacao'], $payload['identificador_confirmacao']);
    return pdvDbExec($conn, "INSERT INTO `{$p}pdv_sync_queue` (uuid, tipo, payload, estado, tentativas, ultimo_erro)
        VALUES (?, ?, ?, ?, 1, ?)",
        [$uuid, $tipo, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
         $estado, $erro !== null ? mb_substr($erro, 0, 500) : null]);
}

function pdvTurnoNormalizar(?array $row): ?array {
    if (!$row) return null;
    $conferencia = isset($row['conferencia']) && $row['conferencia'] !== null
        ? json_decode((string)$row['conferencia'], true) : null;
    return [
        'id' => (int)$row['id'], 'turno_id' => (int)$row['id'],
        'uuid' => $row['uuid'] ?? null,
        'operador_id' => (int)$row['operador_id'],
        'caixa_nome' => (string)$row['caixa_nome'],
        'fundo_troco_centavos' => (int)$row['fundo_troco_centavos'],
        'malote_numero' => isset($row['malote_numero']) && trim((string)$row['malote_numero']) !== ''
            ? trim((string)$row['malote_numero']) : null,
        'caixa_numero' => isset($row['caixa_numero']) && trim((string)$row['caixa_numero']) !== ''
            ? trim((string)$row['caixa_numero']) : null,
        'aberto_em' => $row['aberto_em'] ?? null, 'fechado_em' => $row['fechado_em'] ?? null,
        'fechado_por' => isset($row['fechado_por']) && $row['fechado_por'] !== null ? (int)$row['fechado_por'] : null,
        'caixa_id' => isset($row['caixa_id']) && $row['caixa_id'] !== null ? (int)$row['caixa_id'] : null,
        'terminal_id' => isset($row['terminal_id']) && $row['terminal_id'] !== null ? (int)$row['terminal_id'] : null,
        'status' => (string)$row['status'],
        'fechamento_tipo' => isset($row['fechamento_tipo']) && $row['fechamento_tipo'] !== null && $row['fechamento_tipo'] !== ''
            ? (string)$row['fechamento_tipo'] : null,
        'fechamento_motivo' => $row['fechamento_motivo'] ?? null,
        'fechado_pela_retaguarda' => ($row['fechamento_tipo'] ?? null) === 'retaguarda_offline',
        'operador_nome' => isset($row['operador_nome']) && trim((string)$row['operador_nome']) !== ''
            ? trim((string)$row['operador_nome']) : null,
        'terminal_nome' => isset($row['terminal_nome']) && trim((string)$row['terminal_nome']) !== ''
            ? trim((string)$row['terminal_nome']) : null,
        'terminal_ultimo_acesso_em' => $row['terminal_ultimo_acesso_em'] ?? null,
        'conferencia' => $conferencia,
        'diferenca_centavos' => isset($row['diferenca_centavos']) && $row['diferenca_centavos'] !== null
            ? (int)$row['diferenca_centavos'] : null,
    ];
}

/**
 * Caixa configurado p/ abertura automática (1.8.6m): o número vem
 * das configurações — terminal vinculado > caixa cadastrado cujo
 * número é o caixa_numero_padrao da central > único caixa ativo >
 * nome/número padrão da central. O operador não escolhe nem troca:
 * quem chama confere o que o cliente mandou contra isto e recusa
 * divergência. Retorna [caixa_id|null, nome, numero, origem].
 */
function pdvCaixaConfigurado(mysqli|PmBaseDb $conn, string $p, array $config,
        ?array $terminal = null): array {
    $numeroPadrao = trim((string)($config['caixa_numero_padrao'] ?? '1')) ?: '1';
    $nomePadrao = trim((string)($config['caixa_nome_padrao'] ?? ''));
    if ($terminal && !empty($terminal['caixa_id'])) {
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}pdv_caixas` WHERE id = ?",
            [(int)$terminal['caixa_id']]);
        if ($row) {
            return ['caixa_id' => (int)$row['id'], 'nome' => (string)$row['nome'],
                'numero' => trim((string)($row['numero'] ?? '')) ?: $numeroPadrao,
                'origem' => 'terminal'];
        }
        return ['caixa_id' => (int)$terminal['caixa_id'],
            'nome' => (string)($terminal['caixa_nome'] ?? ('Caixa ' . $numeroPadrao)),
            'numero' => $numeroPadrao, 'origem' => 'terminal'];
    }
    try {
        $ativos = pdvDbAll($conn,
            "SELECT * FROM `{$p}pdv_caixas` WHERE ativo = 1 ORDER BY numero, nome, id");
    } catch (Throwable $e) {
        $ativos = [];
    }
    foreach ($ativos as $row) {
        if (trim((string)($row['numero'] ?? '')) === $numeroPadrao) {
            return ['caixa_id' => (int)$row['id'], 'nome' => (string)$row['nome'],
                'numero' => $numeroPadrao, 'origem' => 'configuracao'];
        }
    }
    if (count($ativos) === 1) {
        $row = $ativos[0];
        return ['caixa_id' => (int)$row['id'], 'nome' => (string)$row['nome'],
            'numero' => trim((string)($row['numero'] ?? '')) ?: $numeroPadrao,
            'origem' => 'caixa_unico'];
    }
    return ['caixa_id' => null,
        'nome' => $nomePadrao !== '' ? $nomePadrao : 'Caixa ' . $numeroPadrao,
        'numero' => $numeroPadrao,
        'origem' => count($ativos) > 1 ? 'configuracao_sem_caixa' : 'configuracao'];
}

/** Número do malote da abertura: opcional (ou exigido na config). */
function pdvMaloteNormalizar($valor, bool $obrigatorio): array {
    $malote = mb_substr(trim((string)($valor ?? '')), 0, 60);
    if ($malote === '') {
        return $obrigatorio
            ? [null, 'Informe o número do malote para abrir o caixa (configuração do PDV).']
            : [null, null];
    }
    if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9 .\/_-]*$/u', $malote)) {
        return [null, 'Número do malote inválido: use letras, números, espaço, ponto, barra, hífen ou _.'];
    }
    return [$malote, null];
}

/** Garantia da OS (dias) como veio da base — somente leitura no PDV. */
function pdvOsGarantiaDias(array $os): ?int {
    foreach (['garantia_dias', 'garantia'] as $k) {
        if (isset($os[$k]) && is_numeric($os[$k])) {
            return max(0, min(9999, (int)$os[$k]));
        }
    }
    return null;
}

/** Garantia da OS em meses (aprox.) p/ exibição somente leitura. */
function pdvOsGarantiaMeses(array $os): ?int {
    $dias = pdvOsGarantiaDias($os);
    return $dias === null ? null : (int)round($dias / 30);
}
/** Texto curto da garantia da OS (somente leitura). */
function pdvOsGarantiaTexto(array $os): string {
    $dias = pdvOsGarantiaDias($os);
    if ($dias === null) return 'Garantia não informada na OS';
    if ($dias === 0) return 'Sem garantia';
    $meses = (int)round($dias / 30);
    return $meses >= 1 && abs($meses * 30 - $dias) <= 15
        ? $meses . ($meses === 1 ? ' mês' : ' meses') . ' (' . $dias . ' dias)'
        : $dias . ($dias === 1 ? ' dia' : ' dias');
}

/** Descrição do serviço da OS p/ registrar na importação/venda. */
function pdvOsDescricaoServico(array $os): ?string {
    $partes = [];
    foreach (['descricao_servico', 'servico_descricao', 'defeito', 'descricao_produto'] as $k) {
        $v = trim((string)($os[$k] ?? ''));
        if ($v !== '' && !in_array($v, $partes, true)) $partes[] = $v;
    }
    $servicos = [];
    foreach ((array)($os['servicos'] ?? []) as $it) {
        if (!is_array($it)) continue;
        $nome = trim((string)($it['nome'] ?? $it['descricao'] ?? ''));
        if ($nome !== '' && !in_array($nome, $servicos, true)) $servicos[] = $nome;
    }
    if ($servicos) $partes[] = implode('; ', $servicos);
    $texto = trim(implode(' — ', $partes));
    return $texto !== '' ? mb_substr($texto, 0, 500) : null;
}

/**
 * O cliente tentou editar a garantia da OS pelo PDV? Garantia é
 * somente leitura: eco igual ao da OS passa; valor diferente (no
 * corpo ou em item ja_na_base) é recusado. Retorna mensagem ou null.
 */
function pdvOsGarantiaEdicaoRecusada(array $body, ?int $garantiaOsDias): ?string {
    $msg = 'Garantia da OS é somente leitura no PDV: para alterar, edite a OS na base.';
    foreach (['garantia_dias', 'garantia'] as $k) {
        if (array_key_exists($k, $body) && $body[$k] !== null && $body[$k] !== ''
                && (!is_numeric($body[$k]) || (int)$body[$k] !== (int)($garantiaOsDias ?? -1))) {
            return $msg;
        }
    }
    if (array_key_exists('garantia_meses', $body) && $body['garantia_meses'] !== null
            && $body['garantia_meses'] !== '') {
        // Meses só ecoam se baterem (aprox. 30 dias/mês) com a OS.
        if ($garantiaOsDias === null
                || abs((int)$body['garantia_meses'] * 30 - $garantiaOsDias) > 15) {
            return $msg;
        }
    }
    foreach ((array)($body['itens'] ?? []) as $it) {
        if (!is_array($it) || empty($it['ja_na_base'])) continue;
        foreach (['garantia_dias', 'garantia'] as $k) {
            if (array_key_exists($k, $it) && $it[$k] !== null && $it[$k] !== ''
                    && (!is_numeric($it[$k]) || (int)$it[$k] !== (int)($garantiaOsDias ?? -1))) {
                return $msg;
            }
        }
        if (array_key_exists('garantia_meses', $it) && $it['garantia_meses'] !== null
                && $it['garantia_meses'] !== ''
                && ($garantiaOsDias === null
                    || abs((int)$it['garantia_meses'] * 30 - $garantiaOsDias) > 15)) {
            return $msg;
        }
    }
    return null;
}

/**
 * Senha p/ fechar o PDV (1.8.6m): confere no servidor a senha de
 * admin (pmPdvAdmin/admin da base, por identificador ou sendo o
 * próprio logado) OU a do próprio operador logado do turno (senha
 * de acesso do PDV ou senha da base dele). Senha nunca é gravada.
 * Retorna [autorizador|null, motivo]: autorizador =
 * ['id','nome','tipo' => operador|admin].
 */
function pdvFechamentoSenhaConferir(mysqli|PmBaseDb $conn, string $p,
        array $turno, int $usuarioId, array $body): array {
    $senha = (string)($body['senha_confirmacao'] ?? $body['fechamento_senha']
        ?? $body['senha_fechamento'] ?? $body['autorizador_senha']
        ?? $body['senha'] ?? '');
    $ident = trim((string)($body['identificador_confirmacao']
        ?? $body['autorizador_identificador']
        ?? $body['fechamento_identificador'] ?? ''));
    if (trim($senha) === '') return [null, 'sem_senha'];
    $ehAdmin = function (array $row) use ($conn): bool {
        if (!empty($row['dataExpiracao'])
                && strtotime((string)$row['dataExpiracao']) !== false
                && strtotime((string)$row['dataExpiracao']) < time()) return false;
        return baseUsuarioEhAdmin($conn, $row)
            || pdvUsuarioTemPermissao($conn, $row, 'pmPdvAdmin');
    };
    // Admin identificado no ato (outra pessoa autorizando).
    if ($ident !== '') {
        [$row] = pdvValidarCredencialUsuario($conn, $ident, $senha);
        if (!$row) {
            // Senha de acesso do PDV do admin também vale.
            [, , , , , , $rows] = pdvValidarCredencialUsuario($conn, $ident, $senha, true);
            [$row] = pdvSenhaAcessoConferir($conn, $p, is_array($rows) ? $rows : [], $senha);
        }
        if ($row && $ehAdmin($row)) {
            return [['id' => (int)$row['idUsuarios'],
                'nome' => mb_substr(trim((string)($row['nome'] ?? '')), 0, 120) ?: 'Administrador',
                'tipo' => 'admin'], 'ok'];
        }
        return [null, $row ? 'sem_admin' : 'senha_nao_confere'];
    }
    // Sem identificador: senha do próprio logado — operador do
    // turno ou admin logado fechando.
    $logado = baseUsuarioPorId($conn, $usuarioId);
    if (!$logado) return [null, 'usuario_nao_encontrado'];
    $confere = false;
    [$rowAcesso] = pdvSenhaAcessoConferir($conn, $p, [$logado], $senha);
    if ($rowAcesso) $confere = true;
    if (!$confere) {
        [$rowBase] = pdvValidarCredencialUsuario($conn, (string)$usuarioId, $senha);
        $confere = $rowBase !== null && (int)$rowBase['idUsuarios'] === $usuarioId;
    }
    if (!$confere) return [null, 'senha_nao_confere'];
    if ((int)($turno['operador_id'] ?? 0) === $usuarioId) {
        return [['id' => $usuarioId,
            'nome' => mb_substr(trim((string)($logado['nome'] ?? '')), 0, 120) ?: 'Operador',
            'tipo' => 'operador'], 'ok'];
    }
    if ($ehAdmin($logado)) {
        return [['id' => $usuarioId,
            'nome' => mb_substr(trim((string)($logado['nome'] ?? '')), 0, 120) ?: 'Administrador',
            'tipo' => 'admin'], 'ok'];
    }
    return [null, 'sem_admin'];
}

/** Nome do usuário da base (operador), p/ textos amigáveis. Falha = null. */
function pdvUsuarioNome(mysqli|PmBaseDb $conn, ?int $usuarioId): ?string {
    if (!$usuarioId) return null;
    try {
        $row = pdvDbOne($conn, "SELECT nome FROM usuarios WHERE idUsuarios = ? LIMIT 1", [$usuarioId]);
        $nome = trim((string)($row['nome'] ?? ''));
        return $nome !== '' ? $nome : null;
    } catch (Throwable $e) {
        return null;
    }
}

/** Turno fechado administrativamente pela Retaguarda (terminal offline)? */
function pdvTurnoFechadoRetaguarda(?array $turno): bool {
    return $turno !== null && ($turno['status'] ?? '') === 'fechado'
        && (($turno['fechamento_tipo'] ?? null) === 'retaguarda_offline'
            || !empty($turno['fechado_pela_retaguarda']));
}

/**
 * Descrição AMIGÁVEL do lançamento financeiro gerado pelo PDV
 * (v1.6.6): caixa/terminal, número da venda/OS na base e operador —
 * ex.: "Venda PDV • Caixa 1 • Venda Nº 2123 • Crediário do Cliente • Operador: Edgar Meireles" (helper pmDescricaoLancamento).
 * O UUID da venda é só interno (idempotência/auditoria nas tabelas
 * app_pdv_*): NUNCA vai na descrição do lançamento nem em observação
 * visível ao cliente (era o "Venda PDV <uuid>" estranho no financeiro).
 */
function pdvDescricaoLancamento(array $ctx): string {
    $plural = (string)($ctx['plural'] ?? 'vendas');
    $numero = (int)($ctx['numero'] ?? 0);
    $caixa = trim((string)($ctx['caixa_nome'] ?? ''));
    $terminal = trim((string)($ctx['terminal_nome'] ?? ''));
    $contexto = $caixa;
    if ($terminal !== '' && $terminal !== $caixa) {
        $contexto = $contexto !== '' ? $contexto . ' • Terminal ' . $terminal : 'Terminal ' . $terminal;
    }
    $forma = trim((string)($ctx['forma'] ?? ''));
    if (!empty($ctx['fiado'])) $forma = 'Crediário do Cliente';
    return pmDescricaoLancamento([
        'origem' => $plural === 'os' ? 'OS paga no PDV' : 'Venda PDV',
        'contexto' => $contexto,
        'numero' => $numero > 0 ? ($plural === 'os' ? 'OS Nº ' : 'Venda Nº ') . $numero : '',
        'forma' => $forma,
        'operador' => trim((string)($ctx['operador_nome'] ?? '')),
        'contraparte' => trim((string)($ctx['cliente_nome'] ?? '')),
    ]);
}

function pdvVendaNormalizar(mysqli|PmBaseDb $conn, string $p, array $row, bool $comDetalhes = true): array {
    $venda = [
        'id' => (int)$row['id'], 'venda_pdv_id' => (int)$row['id'],
        'uuid' => (string)$row['uuid'], 'turno_id' => (int)$row['turno_id'],
        'venda_base_id' => isset($row['venda_base_id']) && $row['venda_base_id'] !== null ? (int)$row['venda_base_id'] : null,
        'cliente_id' => isset($row['cliente_id']) && $row['cliente_id'] !== null ? (int)$row['cliente_id'] : null,
        'vendedor_id' => isset($row['vendedor_id']) && $row['vendedor_id'] !== null ? (int)$row['vendedor_id'] : null,
        'operador_id' => isset($row['operador_id']) && $row['operador_id'] !== null ? (int)$row['operador_id'] : null,
        'subtotal_centavos' => (int)$row['subtotal_centavos'],
        'desconto_centavos' => (int)$row['desconto_centavos'],
        'total_centavos' => (int)$row['total_centavos'],
        'status' => (string)$row['status'],
        'origem_tipo' => isset($row['origem_tipo']) && $row['origem_tipo'] !== null && $row['origem_tipo'] !== ''
            ? (string)$row['origem_tipo'] : null,
        'origem_id' => isset($row['origem_id']) && $row['origem_id'] !== null ? (int)$row['origem_id'] : null,
        'origem' => !empty($row['origem_tipo']) && !empty($row['origem_id'])
            ? ['tipo' => (string)$row['origem_tipo'], 'id' => (int)$row['origem_id'],
               'descricao' => isset($row['origem_descricao']) && trim((string)$row['origem_descricao']) !== ''
                   ? trim((string)$row['origem_descricao']) : null] : null,
        'origem_descricao' => isset($row['origem_descricao']) && trim((string)$row['origem_descricao']) !== ''
            ? trim((string)$row['origem_descricao']) : null,
        // Garantia da OS importada (dias, somente leitura no PDV).
        'garantia_dias' => isset($row['garantia_dias']) && $row['garantia_dias'] !== null
            ? (int)$row['garantia_dias'] : null,
        'garantia_somente_leitura' => ($row['origem_tipo'] ?? null) === 'os',
        'caixa_id' => isset($row['caixa_id']) && $row['caixa_id'] !== null ? (int)$row['caixa_id'] : null,
        'terminal_id' => isset($row['terminal_id']) && $row['terminal_id'] !== null ? (int)$row['terminal_id'] : null,
        'motivo_cancelamento' => $row['motivo_cancelamento'] ?? null,
        'comissao_centavos' => (int)($row['comissao_centavos'] ?? 0),
        'comissao_pct' => isset($row['comissao_pct']) && $row['comissao_pct'] !== null ? (float)$row['comissao_pct'] : null,
        'ajuste_pos_fechamento' => !empty($row['ajuste_pos_fechamento']),
        'dispositivo' => $row['dispositivo'] ?? null,
        'criado_em_local' => $row['criado_em_local'] ?? null,
        'created_at' => $row['created_at'] ?? null,
        'itens' => [], 'pagamentos' => [], 'troco_centavos' => 0,
        // Reimpressão do comprovante (v1.6.6): nomes p/ o layout.
        'cliente_nome' => isset($row['cliente_nome']) && $row['cliente_nome'] !== null
            ? (string)$row['cliente_nome'] : null,
        'usuario_nome' => null, 'caixa_nome' => null, 'terminal_nome' => null,
    ];
    if (!empty($venda['operador_id'])) {
        $venda['usuario_nome'] = pdvUsuarioNome($conn, (int)$venda['operador_id']);
    }
    if (!empty($venda['caixa_id'])) {
        $cx = pdvDbOne($conn, "SELECT nome FROM `{$p}pdv_caixas` WHERE id = ?", [(int)$venda['caixa_id']]);
        $venda['caixa_nome'] = $cx ? (string)$cx['nome'] : null;
    }
    if (empty($venda['caixa_nome']) && !empty($venda['turno_id'])) {
        $tn = pdvDbOne($conn, "SELECT caixa_nome FROM `{$p}pdv_turnos` WHERE id = ?", [(int)$venda['turno_id']]);
        $venda['caixa_nome'] = $tn && !empty($tn['caixa_nome']) ? (string)$tn['caixa_nome'] : null;
    }
    if (!empty($venda['terminal_id'])) {
        $tm = pdvDbOne($conn, "SELECT nome FROM `{$p}pdv_terminais` WHERE id = ?", [(int)$venda['terminal_id']]);
        $venda['terminal_nome'] = $tm ? (string)$tm['nome'] : null;
    }
    if ($comDetalhes) {
        foreach (pdvDbAll($conn, "SELECT * FROM `{$p}pdv_venda_itens` WHERE venda_id = ? ORDER BY id", [(int)$row['id']]) as $it) {
            $venda['itens'][] = [
                'id' => (int)$it['id'],
                'produto_id' => isset($it['produto_id']) && $it['produto_id'] !== null ? (int)$it['produto_id'] : null,
                'codigo' => isset($it['codigo']) && $it['codigo'] !== null ? (string)$it['codigo'] : null,
                'descricao' => (string)$it['descricao'],
                'quantidade' => (float)$it['quantidade'] == (int)$it['quantidade'] ? (int)$it['quantidade'] : (float)$it['quantidade'],
                'preco_unitario_centavos' => (int)$it['preco_unitario_centavos'],
                'desconto_centavos' => (int)$it['desconto_centavos'],
                'subtotal_centavos' => (int)$it['subtotal_centavos'],
                'serial' => $it['serial'] ?? null,
                'garantia_meses' => isset($it['garantia_meses']) && $it['garantia_meses'] !== null ? (int)$it['garantia_meses'] : null,
                'quantidade_devolvida' => (float)($it['quantidade_devolvida'] ?? 0),
            ];
        }
        foreach (pdvDbAll($conn, "SELECT * FROM `{$p}pdv_pagamentos` WHERE venda_id = ? ORDER BY id", [(int)$row['id']]) as $pg) {
            $venda['pagamentos'][] = [
                'id' => (int)$pg['id'], 'forma' => (string)$pg['forma'],
                'valor_centavos' => (int)$pg['valor_centavos'],
                'recebido_centavos' => (int)$pg['recebido_centavos'],
                'troco_centavos' => (int)$pg['troco_centavos'],
                'provedor' => (string)($pg['provedor'] ?? 'manual'),
                'estado' => (string)($pg['estado'] ?? 'aprovado'),
                'referencia_externa' => $pg['referencia_externa'] ?? null,
                'conciliado_em' => $pg['conciliado_em'] ?? null,
            ];
            $venda['troco_centavos'] += (int)$pg['troco_centavos'];
        }
    }
    return $venda;
}

/**
 * Esperado em caixa por forma: fundo de troco (dinheiro) + pagamentos
 * aplicados das vendas finalizadas do turno + suprimentos - sangrias
 * (movimentações são em dinheiro). Venda cancelada não entra.
 */
function pdvEsperadoPorForma(mysqli|PmBaseDb $conn, string $p, array $turno): array {
    $esperado = array_fill_keys(array_keys(pdvFormasPagamento()), 0);
    $esperado['dinheiro'] += (int)$turno['fundo_troco_centavos'];
    $rows = pdvDbAll($conn, "SELECT pg.forma, COALESCE(SUM(pg.valor_centavos),0) AS total
        FROM `{$p}pdv_pagamentos` pg JOIN `{$p}pdv_vendas` v ON v.id = pg.venda_id
        WHERE v.turno_id = ? AND v.status = 'finalizada' GROUP BY pg.forma", [(int)$turno['id']]);
    foreach ($rows as $r) {
        if (isset($esperado[(string)$r['forma']])) $esperado[(string)$r['forma']] += (int)$r['total'];
    }
    $rows = pdvDbAll($conn, "SELECT tipo, COALESCE(SUM(valor_centavos),0) AS total
        FROM `{$p}pdv_movimentacoes` WHERE turno_id = ? GROUP BY tipo", [(int)$turno['id']]);
    foreach ($rows as $r) {
        if ($r['tipo'] === 'suprimento') $esperado['dinheiro'] += (int)$r['total'];
        elseif (in_array($r['tipo'], ['sangria', 'estorno'], true)) $esperado['dinheiro'] -= (int)$r['total'];
    }
    return $esperado;
}

/* =====================================================================
 * REDUÇÃO Z + VERIFICAÇÃO DOS FECHAMENTOS (PDV v1.6.46)
 * ---------------------------------------------------------------------
 * Ao fechar o caixa/turno (operador no caixa, Retaguarda remota/
 * offline ou fechamento offline sincronizado/reconciliado) o Painel
 * gera a REDUÇÃO Z do turno: numeração sequencial GERAL da base
 * (1, 2, 3... por instalação, não por caixa/terminal — caixa,
 * terminal e operador vão impressos na Z), snapshot congelado dos
 * totais (reimpressão fiel na Retaguarda) e estado de conferência
 * pendente. Idempotente: UNIQUE(turno_id) — fechar de novo, reenviar
 * a fila ou listar fechamentos antigos (backfill) nunca duplica a Z
 * nem troca o número. Ajuste pós-fechamento sincronizado DEPOIS da Z
 * não altera o snapshot: aparece à parte no detalhe da conferência.
 *
 * Conferência remota (padrão ERP), só pmPdvAdmin: pendente ->
 * conferido (aprovar) ou divergente (motivo obrigatório); divergente
 * pode ser aprovado depois e conferido pode virar divergente, tudo
 * com trilha em app_pdv_auditoria. AUTOAPROVAÇÃO: quem fechou não
 * aprova o próprio fechamento se houver OUTRO admin pmPdvAdmin ativo
 * na base; se for o único admin, aprova com exceção auditada
 * (autoaprovacao=1 + registro na trilha).
 * ===================================================================== */

/** Snapshot dos totais do turno fechado p/ a Redução Z. */
function pdvReducaoZSnapshot(mysqli|PmBaseDb $conn, string $p, array $turno, array $config): array {
    $turnoId = (int)$turno['id'];
    $conferencia = is_array($turno['conferencia'] ?? null) ? $turno['conferencia'] : [];
    $esperadoCalc = pdvEsperadoPorForma($conn, $p, $turno);
    $pagPorForma = [];
    foreach (pdvDbAll($conn, "SELECT pg.forma, COUNT(*) AS qtd,
            COALESCE(SUM(pg.valor_centavos),0) AS total
        FROM `{$p}pdv_pagamentos` pg JOIN `{$p}pdv_vendas` v ON v.id = pg.venda_id
        WHERE v.turno_id = ? AND v.status = 'finalizada' GROUP BY pg.forma", [$turnoId]) as $r) {
        $pagPorForma[(string)$r['forma']] = ['quantidade' => (int)$r['qtd'],
            'total_centavos' => (int)$r['total']];
    }
    $formas = [];
    $esperadoTotal = 0; $contadoTotal = 0; $temContagem = false;
    foreach (pdvFormasPagamento($config) as $forma => $def) {
        $conf = is_array($conferencia[$forma] ?? null) ? $conferencia[$forma] : [];
        $esperado = isset($conf['esperado_centavos']) && $conf['esperado_centavos'] !== null
            ? (int)$conf['esperado_centavos'] : (int)($esperadoCalc[$forma] ?? 0);
        $contado = array_key_exists('contado_centavos', $conf) && $conf['contado_centavos'] !== null
            ? (int)$conf['contado_centavos'] : null;
        if ($contado !== null) { $temContagem = true; $contadoTotal += $contado; }
        $esperadoTotal += $esperado;
        $formas[] = ['forma' => $forma, 'label' => $def['label'],
            'quantidade' => $pagPorForma[$forma]['quantidade'] ?? 0,
            'vendas_centavos' => $pagPorForma[$forma]['total_centavos'] ?? 0,
            'esperado_centavos' => $esperado,
            'contado_centavos' => $contado,
            'diferenca_centavos' => $contado !== null ? $contado - $esperado : null];
    }
    $vendas = pdvDbOne($conn, "SELECT
        SUM(CASE WHEN status='finalizada' THEN 1 ELSE 0 END) AS qtd,
        COALESCE(SUM(CASE WHEN status='finalizada' THEN total_centavos ELSE 0 END),0) AS total,
        COALESCE(SUM(CASE WHEN status='finalizada' THEN desconto_centavos ELSE 0 END),0) AS desconto,
        SUM(CASE WHEN status='cancelada' THEN 1 ELSE 0 END) AS qtd_canceladas,
        COALESCE(SUM(CASE WHEN status='cancelada' THEN total_centavos ELSE 0 END),0) AS total_canceladas,
        SUM(CASE WHEN ajuste_pos_fechamento=1 AND status='finalizada' THEN 1 ELSE 0 END) AS qtd_ajustes,
        COALESCE(SUM(CASE WHEN ajuste_pos_fechamento=1 AND status='finalizada' THEN total_centavos ELSE 0 END),0) AS total_ajustes
        FROM `{$p}pdv_vendas` WHERE turno_id = ?", [$turnoId]) ?: [];
    $mov = ['sangria' => ['quantidade' => 0, 'total_centavos' => 0],
            'suprimento' => ['quantidade' => 0, 'total_centavos' => 0]];
    foreach (pdvDbAll($conn, "SELECT tipo, COUNT(*) AS qtd,
            COALESCE(SUM(valor_centavos),0) AS total
        FROM `{$p}pdv_movimentacoes` WHERE turno_id = ? GROUP BY tipo", [$turnoId]) as $r) {
        if (isset($mov[(string)$r['tipo']])) {
            $mov[(string)$r['tipo']] = ['quantidade' => (int)$r['qtd'],
                'total_centavos' => (int)$r['total']];
        }
    }
    $terminalNome = $turno['terminal_nome'] ?? null;
    if (!$terminalNome && !empty($turno['terminal_id'])) {
        $tm = pdvDbOne($conn, "SELECT nome FROM `{$p}pdv_terminais` WHERE id = ?",
            [(int)$turno['terminal_id']]);
        $terminalNome = $tm ? (string)$tm['nome'] : null;
    }
    return [
        'turno_id' => $turnoId,
        'caixa_id' => $turno['caixa_id'] ?? null,
        'caixa_nome' => (string)($turno['caixa_nome'] ?? 'Caixa'),
        'terminal_id' => $turno['terminal_id'] ?? null,
        'terminal_nome' => $terminalNome,
        'operador_id' => (int)$turno['operador_id'],
        'operador_nome' => $turno['operador_nome'] ?? pdvUsuarioNome($conn, (int)$turno['operador_id']),
        'fechado_por' => $turno['fechado_por'] ?? null,
        'fechado_por_nome' => !empty($turno['fechado_por'])
            ? pdvUsuarioNome($conn, (int)$turno['fechado_por']) : null,
        'fechamento_tipo' => $turno['fechamento_tipo'] ?? 'operador',
        'fechamento_motivo' => $turno['fechamento_motivo'] ?? null,
        'aberto_em' => $turno['aberto_em'] ?? null,
        'fechado_em' => $turno['fechado_em'] ?? null,
        'fundo_troco_centavos' => (int)($turno['fundo_troco_centavos'] ?? 0),
        'formas' => $formas,
        'vendas' => ['quantidade' => (int)($vendas['qtd'] ?? 0),
            'total_centavos' => (int)($vendas['total'] ?? 0),
            'desconto_centavos' => (int)($vendas['desconto'] ?? 0)],
        'cancelamentos' => ['quantidade' => (int)($vendas['qtd_canceladas'] ?? 0),
            'total_centavos' => (int)($vendas['total_canceladas'] ?? 0)],
        'sangrias' => $mov['sangria'], 'suprimentos' => $mov['suprimento'],
        'esperado_total_centavos' => $esperadoTotal,
        'contado_total_centavos' => $temContagem ? $contadoTotal : null,
        'diferenca_total_centavos' => $temContagem ? $contadoTotal - $esperadoTotal
            : ($turno['diferenca_centavos'] ?? null),
        'contagem_informada' => $temContagem,
        'ajustes_pos_fechamento' => ['quantidade' => (int)($vendas['qtd_ajustes'] ?? 0),
            'total_centavos' => (int)($vendas['total_ajustes'] ?? 0)],
    ];
}

/** Linha da Z -> resposta (snapshot + estado da conferência). */
function pdvReducaoZNormalizar(?array $row): ?array {
    if (!$row) return null;
    $dados = isset($row['dados']) && $row['dados'] !== null
        ? (json_decode((string)$row['dados'], true) ?: []) : [];
    $dados['id'] = (int)$row['id'];
    $dados['reducao_z_id'] = (int)$row['id'];
    $dados['numero'] = (int)$row['numero'];
    $dados['turno_id'] = (int)$row['turno_id'];
    $dados['conferencia_estado'] = (string)($row['conferencia_estado'] ?? 'pendente');
    $dados['conferido_por'] = isset($row['conferido_por']) && $row['conferido_por'] !== null
        ? (int)$row['conferido_por'] : null;
    $dados['conferido_em'] = $row['conferido_em'] ?? null;
    $dados['divergencia_motivo'] = $row['divergencia_motivo'] ?? null;
    $dados['autoaprovacao'] = !empty($row['autoaprovacao']);
    $dados['gerada_em'] = $row['created_at'] ?? null;
    return $dados;
}

function pdvReducaoZDoTurno(mysqli|PmBaseDb $conn, string $p, int $turnoId): ?array {
    return pdvReducaoZNormalizar(pdvDbOne($conn,
        "SELECT * FROM `{$p}pdv_reducoes_z` WHERE turno_id = ?", [$turnoId]));
}

/**
 * Gera (ou devolve) a Redução Z do turno FECHADO. Idempotente:
 * [reducao, geradaAgora]. Turno aberto/inexistente -> [null,false].
 */
function pdvReducaoZGerar(mysqli|PmBaseDb $conn, string $p, int $turnoId,
                          array $config, ?int $usuarioId = null): array {
    $existente = pdvReducaoZDoTurno($conn, $p, $turnoId);
    if ($existente) return [$existente, false];
    $turno = pdvTurnoNormalizar(pdvDbOne($conn,
        "SELECT t.*, u.nome AS operador_nome, term.nome AS terminal_nome
         FROM `{$p}pdv_turnos` t
         LEFT JOIN usuarios u ON u.idUsuarios = t.operador_id
         LEFT JOIN `{$p}pdv_terminais` term ON term.id = t.terminal_id
         WHERE t.id = ?", [$turnoId]));
    if (!$turno || $turno['status'] !== 'fechado') return [null, false];
    // Numeração cronológica: fechamentos antigos ainda sem Z (de
    // antes da v1.6.46) recebem a Z antes desta, na ordem em que
    // fecharam. Guarda estática evita recursão do backfill.
    static $backfillEmCurso = false;
    if (!$backfillEmCurso) {
        $backfillEmCurso = true;
        try {
            foreach (pdvDbAll($conn, "SELECT t.id FROM `{$p}pdv_turnos` t
                    LEFT JOIN `{$p}pdv_reducoes_z` z ON z.turno_id = t.id
                    WHERE t.status = 'fechado' AND z.id IS NULL AND t.id < ?
                    ORDER BY t.fechado_em ASC, t.id ASC LIMIT 500", [$turnoId]) as $r) {
                pdvReducaoZGerar($conn, $p, (int)$r['id'], $config, $usuarioId);
            }
        } finally {
            $backfillEmCurso = false;
        }
        $existente = pdvReducaoZDoTurno($conn, $p, $turnoId);
        if ($existente) return [$existente, false];
    }
    $snapshot = pdvReducaoZSnapshot($conn, $p, $turno, $config);
    for ($tentativa = 0; $tentativa < 5; $tentativa++) {
        $max = pdvDbOne($conn, "SELECT COALESCE(MAX(numero),0) AS m FROM `{$p}pdv_reducoes_z`");
        $numero = (int)($max['m'] ?? 0) + 1;
        $snapshot['numero'] = $numero;
        try {
            pdvDbExec($conn, "INSERT INTO `{$p}pdv_reducoes_z`
                (turno_id, numero, caixa_id, terminal_id, caixa_nome, operador_id,
                 fechado_por, fechamento_tipo, dados, conferencia_estado)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pendente')",
                [$turnoId, $numero, $snapshot['caixa_id'], $snapshot['terminal_id'],
                 $snapshot['caixa_nome'], $snapshot['operador_id'],
                 $snapshot['fechado_por'], $snapshot['fechamento_tipo'],
                 json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        } catch (Throwable $e) {
            // Corrida: outro fechamento pegou o número ou a Z deste
            // turno nasceu em paralelo — devolve a existente ou tenta
            // o próximo número, nunca duplica.
            $existente = pdvReducaoZDoTurno($conn, $p, $turnoId);
            if ($existente) return [$existente, false];
            continue;
        }
        $reducao = pdvReducaoZDoTurno($conn, $p, $turnoId);
        pdvAuditar($conn, $p, 'reducao_z_gerada', $usuarioId, $turnoId, null, null,
            ['numero' => $numero, 'fechamento_tipo' => $snapshot['fechamento_tipo'],
             'esperado_total_centavos' => $snapshot['esperado_total_centavos'],
             'contado_total_centavos' => $snapshot['contado_total_centavos'],
             'diferenca_total_centavos' => $snapshot['diferenca_total_centavos']]);
        return [$reducao, true];
    }
    return [pdvReducaoZDoTurno($conn, $p, $turnoId), false];
}

/** Backfill: Z dos turnos fechados sem Z (ordem cronológica). */
function pdvReducoesZBackfill(mysqli|PmBaseDb $conn, string $p, array $config,
                              ?string $inicioDt = null, ?string $fimDt = null): int {
    $sql = "SELECT t.id FROM `{$p}pdv_turnos` t
        LEFT JOIN `{$p}pdv_reducoes_z` z ON z.turno_id = t.id
        WHERE t.status = 'fechado' AND z.id IS NULL";
    $params = [];
    if ($inicioDt !== null && $fimDt !== null) {
        $sql .= " AND t.fechado_em BETWEEN ? AND ?";
        $params = [$inicioDt, $fimDt];
    }
    $sql .= " ORDER BY t.fechado_em ASC, t.id ASC LIMIT 500";
    $geradas = 0;
    foreach (pdvDbAll($conn, $sql, $params) as $r) {
        [, $gerada] = pdvReducaoZGerar($conn, $p, (int)$r['id'], $config);
        if ($gerada) $geradas++;
    }
    return $geradas;
}

/** Detalhe da conferência: Z + trilha de auditoria + ajustes atuais. */
function pdvFechamentoDetalhe(mysqli|PmBaseDb $conn, string $p, array $reducao): array {
    $turnoId = (int)$reducao['turno_id'];
    $historico = [];
    foreach (pdvDbAll($conn, "SELECT a.*, u.nome AS usuario_nome
            FROM `{$p}pdv_auditoria` a
            LEFT JOIN usuarios u ON u.idUsuarios = a.usuario_id
            WHERE a.turno_id = ? AND a.acao IN ('caixa_fechar',
              'caixa_fechar_retaguarda_offline', 'reducao_z_gerada',
              'fechamento_conferido', 'fechamento_divergente')
            ORDER BY a.id ASC", [$turnoId]) as $r) {
        $historico[] = ['acao' => (string)$r['acao'],
            'usuario_id' => isset($r['usuario_id']) && $r['usuario_id'] !== null ? (int)$r['usuario_id'] : null,
            'usuario_nome' => $r['usuario_nome'] ?? null,
            'motivo' => $r['motivo'] ?? null,
            'detalhes' => isset($r['detalhes']) && $r['detalhes'] !== null
                ? json_decode((string)$r['detalhes'], true) : null,
            'em' => $r['created_at'] ?? null];
    }
    $aj = pdvDbOne($conn, "SELECT COUNT(*) AS qtd,
            COALESCE(SUM(total_centavos),0) AS total FROM `{$p}pdv_vendas`
        WHERE turno_id = ? AND ajuste_pos_fechamento = 1 AND status = 'finalizada'",
        [$turnoId]) ?: [];
    $ajustesAtuais = ['quantidade' => (int)($aj['qtd'] ?? 0),
        'total_centavos' => (int)($aj['total'] ?? 0)];
    $ajustesNaZ = $reducao['ajustes_pos_fechamento'] ?? ['quantidade' => 0, 'total_centavos' => 0];
    if (!empty($reducao['conferido_por'])) {
        $conf = pdvDbOne($conn, "SELECT nome FROM usuarios WHERE idUsuarios = ? LIMIT 1",
            [(int)$reducao['conferido_por']]);
        $reducao['conferido_por_nome'] = $conf['nome'] ?? null;
    }
    return ['reducao_z' => $reducao, 'historico' => $historico,
        'ajustes_pos_fechamento_atuais' => $ajustesAtuais,
        // Ajuste que sincronizou depois da Z: snapshot preservado,
        // conferência precisa enxergar a diferença.
        'ajustes_apos_reducao_z' => $ajustesAtuais['quantidade'] > (int)($ajustesNaZ['quantidade'] ?? 0)];
}

/** Admins pmPdvAdmin ativos na base (p/ regra de autoaprovação). */
function pdvAdminsRetaguarda(mysqli|PmBaseDb $conn, ?int $excluirId = null): array {
    $admins = [];
    try {
        $rows = pdvDbAll($conn, "SELECT idUsuarios, nome, permissoes_id, situacao
            FROM usuarios WHERE COALESCE(situacao,1) = 1");
    } catch (Throwable $e) {
        return $admins;
    }
    foreach ($rows as $row) {
        $id = (int)$row['idUsuarios'];
        if ($excluirId !== null && $id === $excluirId) continue;
        if (pdvUsuarioTemPermissao($conn, $row, 'pmPdvAdmin')) {
            $admins[] = ['id' => $id, 'nome' => (string)($row['nome'] ?? '')];
        }
    }
    return $admins;
}

/**
 * Quem confere é pmPdvAdmin de verdade? A rota da base já barra por
 * permissions_map; aqui o Painel confere o usuário da sessão contra
 * a permissão na base (nunca só a flag vinda do navegador).
 */
function pdvUsuarioEhAdminRetaguarda(mysqli|PmBaseDb $conn, int $usuarioId): bool {
    if ($usuarioId <= 0) return false;
    try {
        $row = pdvDbOne($conn, "SELECT idUsuarios, permissoes_id, situacao
            FROM usuarios WHERE idUsuarios = ? LIMIT 1", [$usuarioId]);
    } catch (Throwable $e) {
        return false;
    }
    if (!$row || (int)($row['situacao'] ?? 1) !== 1) return false;
    return pdvUsuarioTemPermissao($conn, $row, 'pmPdvAdmin');
}

/** Lista de registros de uma resposta da APIv2 (data.data ou data). */
function pdvListaApi(array $res): array {
    $data = $res['data']['data'] ?? $res['data'] ?? [];
    if (!is_array($data)) return [];
    if (isset($data['id'])) return [$data];
    return array_values(array_filter($data, 'is_array'));
}

/**
 * Cliente genérico "Consumidor Final" da base (venda exige cliente):
 * usa o id guardado na config, senão busca pelo nome exato via APIv2 e
 * cria se não existir. Retorna ['id'=>int] ou ['erro'=>mensagem,'status'=>int].
 */
function pdvClienteConsumidorFinal(LocalDbAdapter $db, array $cfg, array $ctxFull,
                                   mysqli|PmBaseDb $conn, string $p, array $config, bool $forcarBusca = false): array {
    $guardado = (int)($config['consumidor_final_cliente_id'] ?? 0);
    $explicito = !empty($config['consumidor_final_explicito']);
    if ($guardado > 0 && !$forcarBusca) {
        return ['id' => $guardado, 'explicito' => $explicito,
            'nome' => (string)($config['consumidor_final_cliente_nome'] ?? '')];
    }
    if ($explicito && $guardado > 0) {
        // Cliente padrão configurado não existe mais na base: NÃO
        // troca em silêncio pelo genérico (apagaria a configuração).
        return ['erro' => 'O cliente padrão configurado (#' . $guardado . ') não foi aceito pela base '
                . '(excluído?). Ajuste o cliente padrão em Extras → Configurações do Painel (PDV) '
                . 'ou na Retaguarda do PDV, ou identifique o cliente no pagamento.',
                'status' => 422, 'base_error' => null];
    }
    $r = maposApiRequest($db, $cfg, $ctxFull, 'GET',
        'clientes?por_pagina=50&busca=' . urlencode('Consumidor Final'));
    if ($r['ok']) {
        foreach (pdvListaApi($r) as $cli) {
            if (mb_strtolower(trim((string)($cli['nome'] ?? ''))) === 'consumidor final' && (int)($cli['id'] ?? 0) > 0) {
                pdvSalvarConfigChave($conn, $p, 'consumidor_final_cliente_id', (int)$cli['id']);
                pdvSalvarConfigChave($conn, $p, 'consumidor_final_cliente_nome', 'Consumidor Final');
                pdvSalvarConfigChave($conn, $p, 'consumidor_final_explicito', false);
                return ['id' => (int)$cli['id'], 'explicito' => false, 'nome' => 'Consumidor Final'];
            }
        }
    }
    $r = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'clientes', ['nome' => 'Consumidor Final']);
    $id = (int)($r['data']['data']['id'] ?? 0);
    if (!$r['ok'] || !$id) {
        return ['erro' => 'Não foi possível obter/criar o cliente genérico "Consumidor Final" na base (HTTP '
                . $r['status'] . '). Informe um cliente ou cadastre "Consumidor Final" na base.',
                'status' => $r['status'] >= 400 ? $r['status'] : 502, 'base_error' => $r['data']];
    }
    pdvSalvarConfigChave($conn, $p, 'consumidor_final_cliente_id', $id);
    pdvSalvarConfigChave($conn, $p, 'consumidor_final_cliente_nome', 'Consumidor Final');
    pdvSalvarConfigChave($conn, $p, 'consumidor_final_explicito', false);
    return ['id' => $id, 'explicito' => false, 'nome' => 'Consumidor Final'];
}

/**
 * Nome do cliente padrão explícito quando só o id foi configurado
 * (central): resolve pela APIv2 uma vez e guarda na config, p/ a
 * tela do caixa/admin mostrar quem é. Falha não quebra a rota.
 */
function pdvClientePadraoResolverNome(LocalDbAdapter $db, array $cfg, array $ctxFull,
                                      mysqli|PmBaseDb $conn, string $p, array &$config): void {
    $id = (int)($config['consumidor_final_cliente_id'] ?? 0);
    if ($id <= 0 || empty($config['consumidor_final_explicito'])) return;
    if (trim((string)($config['consumidor_final_cliente_nome'] ?? '')) !== '') return;
    $cache = [];
    $nome = pdvClienteNomeApi($db, $cfg, $ctxFull, $id, $cache);
    if ($nome !== null && trim($nome) !== '') {
        $config['consumidor_final_cliente_nome'] = trim($nome);
        pdvSalvarConfigChave($conn, $p, 'consumidor_final_cliente_nome', trim($nome));
    }
}

/**
 * Fatura na base a partir dos pagamentos aplicados do PDV: a venda
 * (vendas/{id}/faturar) ou, na importação de OS, a própria OS
 * (os/{id}/faturar — sem criar venda duplicada: os produtos da OS já
 * baixaram o estoque e o serviço não entra em venda da base).
 */
function pdvFaturarNaBase(LocalDbAdapter $db, array $cfg, array $ctxFull, int $vendaBaseId,
                          array $pagamentos, array $config, string $uuid,
                          string $plural = 'vendas', ?string $descricao = null,
                          ?array $ctxDescricao = null): array {
    // $uuid fica só na idempotência/auditoria interna — nunca no texto
    // do lançamento (descricao/observacoes visíveis no financeiro).
    $principal = null; $fiado = 0; $resumo = [];
    foreach ($pagamentos as $pg) {
        $resumo[] = (pdvFormasPagamento($config)[$pg['forma']]['label'] ?? $pg['forma'])
            . ' R$ ' . number_format($pg['valor_centavos'] / 100, 2, ',', '.');
        if ($pg['forma'] === 'fiado') $fiado += (int)$pg['valor_centavos'];
        if ($principal === null || (int)$pg['valor_centavos'] > (int)$principal['valor_centavos']) $principal = $pg;
    }
    $formaBase = $principal ? (pdvFormasPagamento($config)[$principal['forma']]['base'] ?? 'Dinheiro') : 'Dinheiro';
    $recebido = $fiado === 0;
    $vencimento = $recebido ? date('Y-m-d')
        : date('Y-m-d', strtotime('+' . max(0, (int)($config['fiado_prazo_dias'] ?? 30)) . ' days'));
    $formaLabel = $fiado > 0 ? 'Crediário do Cliente'
        : ($principal ? (pdvFormasPagamento($config)[$principal['forma']]['label'] ?? $formaBase) : '');
    $ctxDesc = array_merge(['plural' => $plural, 'numero' => $vendaBaseId, 'fiado' => $fiado > 0,
        'forma' => $formaLabel], $ctxDescricao ?? []);
    $corpo = [
        'descricao' => $descricao !== null && trim($descricao) !== ''
            ? pmDescricaoLimparChaves($descricao) : pdvDescricaoLancamento($ctxDesc),
        'vencimento' => $vencimento,
        'forma_pagamento' => $formaBase,
        'recebido' => $recebido,
        'observacoes' => '[PDV] Pagamentos: ' . ($resumo ? implode('; ', $resumo) : 'sem pagamento (total zero)')
            . '. Divisão detalhada registrada no PDV (Painel Master).',
    ];
    if ($recebido) $corpo['data_recebimento'] = date('Y-m-d');
    return maposApiRequest($db, $cfg, $ctxFull, 'POST', "{$plural}/{$vendaBaseId}/faturar", $corpo);
}

/** Tabela existe no banco da base? (sem criar nada — só leitura.) */
function pdvTabelaExiste(mysqli|PmBaseDb $conn, string $tabela): bool {
    try {
        $row = pdvDbOne($conn,
            'SELECT TABLE_NAME AS nome FROM INFORMATION_SCHEMA.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1', [$tabela]);
        return $row !== null;
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Módulo Pedidos instalado nesta base? O PDV é instalável sozinho (sem
 * requiresModules): importar pedido só funciona se as tabelas app_pedidos*
 * existirem. NÃO chama ensurePedidosBancadaSchema de propósito — criar as
 * tabelas aqui mascararia a ausência do módulo.
 */
function pdvPedidosInstalado(mysqli|PmBaseDb $conn, string $p): bool {
    return pdvTabelaExiste($conn, "{$p}pedidos") && pdvTabelaExiste($conn, "{$p}pedidos_itens");
}

/** Erro amigável quando importar pedido sem o módulo Pedidos na base. */
function pdvErroPedidosNaoInstalado(): array {
    return [409, ['code' => 'PEDIDOS_NAO_INSTALADO',
        'message' => 'Importar pedido exige o módulo Pedidos instalado nesta base. '
            . 'Instale/ative o Pedidos no Painel ou lance os itens manualmente no PDV.']];
}

/** Quantidade para JSON: inteiro quando é inteiro, senão decimal. */
function pdvQtdNumero(float $qtd): int|float {
    return floor($qtd) === $qtd ? (int)$qtd : round($qtd, 2);
}

/**
 * Motivo de um pedido NÃO ser importável no PDV (null = importável).
 * Importável: tipo cliente/troca_cliente, status Aberto/Aprovado, sem
 * faturamento e sem destino já vinculado (não importado antes).
 */
function pdvPedidoImportavelMotivo(array $row): ?string {
    $tipo = (string)($row['tipo'] ?? 'cliente');
    if (!in_array($tipo, ['cliente', 'troca_cliente'], true)) {
        return 'Pedido do tipo "' . $tipo . '" não é importável no PDV (só pedidos de cliente/troca de cliente).';
    }
    if (!empty($row['faturado_em'])) return 'Pedido já faturado; não pode ser importado de novo no PDV.';
    if (!empty($row['destino_id'])) {
        return 'Pedido já importado para ' . (string)($row['destino_tipo'] ?? 'venda')
            . ' #' . (int)$row['destino_id'] . '; não pode ser importado de novo no PDV.';
    }
    $status = mb_strtolower(trim((string)($row['status'] ?? '')));
    if (!in_array($status, ['aberto', 'aprovado'], true)) {
        return 'Pedido com status "' . (string)($row['status'] ?? '') . '" não é importável no PDV '
            . '(só Aberto ou Aprovado, ainda não faturado/importado).';
    }
    return null;
}

/** Nome do cliente pela APIv2 (cache por requisição, por referência). */
function pdvClienteNomeApi(LocalDbAdapter $db, array $cfg, array $ctxFull, ?int $clienteId, array &$cache): ?string {
    if (!$clienteId) return null;
    if (array_key_exists($clienteId, $cache)) return $cache[$clienteId];
    $nome = null;
    $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'clientes/' . $clienteId);
    if ($r['ok']) {
        $nome = trim((string)($r['data']['data']['nome'] ?? '')) ?: null;
    }
    return $cache[$clienteId] = $nome;
}

/** Resumo de pedido importável para a lista do PDV (valores em centavos). */
function pdvPedidoResumo(array $row, ?string $clienteNome): array {
    return [
        'id' => (int)$row['id'], 'pedido_id' => (int)$row['id'],
        'numero' => (string)($row['codigo'] ?? ('#' . (int)$row['id'])),
        'codigo' => (string)($row['codigo'] ?? ''),
        'tipo' => (string)($row['tipo'] ?? 'cliente'),
        'status' => (string)($row['status'] ?? ''),
        'cliente' => ['id' => !empty($row['clientes_id']) ? (int)$row['clientes_id'] : null, 'nome' => $clienteNome],
        'cliente_id' => !empty($row['clientes_id']) ? (int)$row['clientes_id'] : null,
        'cliente_nome' => $clienteNome,
        'subtotal_centavos' => pdvDecimalCentavos($row['valor_bruto'] ?? 0),
        'credito_troca_centavos' => pdvDecimalCentavos($row['valor_abatido'] ?? 0),
        'total_centavos' => pdvDecimalCentavos($row['valor_liquido'] ?? 0),
        'created_at' => $row['created_at'] ?? null,
    ];
}

/**
 * Prévia completa de um pedido para lançar na grade do PDV (não grava nada).
 * O crédito de troca (valor_abatido) vai como desconto_geral_centavos: a
 * tela lança esse valor no desconto geral da grade e a finalização NÃO
 * aplica o crédito de novo (sem duplicar).
 */
function pdvPedidoPrevia(LocalDbAdapter $db, array $cfg, array $ctxFull,
                         mysqli|PmBaseDb $conn, string $p, array $row): array {
    $cache = [];
    $clienteId = !empty($row['clientes_id']) ? (int)$row['clientes_id'] : null;
    $clienteNome = pdvClienteNomeApi($db, $cfg, $ctxFull, $clienteId, $cache);
    $itens = []; $avisos = []; $somaItens = 0;
    foreach (pdvDbAll($conn, "SELECT * FROM `{$p}pedidos_itens` WHERE pedido_id = ? ORDER BY id",
             [(int)$row['id']]) as $it) {
        $produtoId = !empty($it['produtos_id']) ? (int)$it['produtos_id'] : null;
        $qtd = (float)($it['quantidade'] ?? 1);
        $preco = pdvDecimalCentavos($it['preco_unitario'] ?? 0);
        $subtotal = pdvDecimalCentavos($it['subtotal'] ?? 0);
        $brutoItem = (int)round($qtd * $preco);
        $descontoItem = max(0, $brutoItem - $subtotal);
        if ($subtotal > $brutoItem) {
            $avisos[] = 'Item "' . (string)$it['descricao'] . '": subtotal do pedido maior que qtd × preço; confira o preço na grade.';
        }
        if (!$produtoId) {
            $avisos[] = 'Item sem produto cadastrado entra como descrição livre e não é lançado na venda da base: '
                . (string)$it['descricao'] . '.';
        }
        if ($produtoId && floor($qtd) !== $qtd) {
            $avisos[] = 'Item "' . (string)$it['descricao'] . '" tem quantidade fracionada; a venda da base controla produto por unidade inteira.';
        }
        $somaItens += $brutoItem - $descontoItem;
        $itens[] = [
            'produto_id' => $produtoId,
            'servico_id' => null,
            'descricao' => (string)$it['descricao'],
            'categoria' => (string)($it['categoria_item'] ?? 'produto'),
            'quantidade' => pdvQtdNumero($qtd),
            'preco_unitario_centavos' => $preco,
            'desconto_centavos' => $descontoItem,
            'subtotal_centavos' => $brutoItem - $descontoItem,
            'ja_na_base' => false,
        ];
    }
    $subtotal = pdvDecimalCentavos($row['valor_bruto'] ?? 0);
    $credito = pdvDecimalCentavos($row['valor_abatido'] ?? 0);
    $total = pdvDecimalCentavos($row['valor_liquido'] ?? 0);
    if (abs($somaItens - $subtotal) > 1) {
        $avisos[] = 'Soma dos itens difere do valor bruto gravado no pedido; a grade manda no total final.';
    }
    if ($credito > 0) {
        $avisos[] = 'Crédito de troca de R$ ' . number_format($credito / 100, 2, ',', '.')
            . ' já vai como desconto geral da grade; não aplique de novo.';
    }
    return [
        'origem' => ['tipo' => 'pedido', 'id' => (int)$row['id'], 'codigo' => (string)($row['codigo'] ?? '')],
        'pedido_id' => (int)$row['id'],
        'numero' => (string)($row['codigo'] ?? ('#' . (int)$row['id'])),
        'tipo' => (string)($row['tipo'] ?? 'cliente'),
        'status' => (string)($row['status'] ?? ''),
        'cliente' => ['id' => $clienteId, 'nome' => $clienteNome],
        'cliente_id' => $clienteId, 'cliente_nome' => $clienteNome,
        'itens' => $itens,
        'subtotal_centavos' => $subtotal,
        'desconto_itens_centavos' => array_sum(array_column($itens, 'desconto_centavos')),
        'credito_troca_centavos' => $credito,
        'desconto_geral_centavos' => $credito,
        'desconto_total_centavos' => $credito,
        'total_centavos' => $total,
        'observacoes' => (string)($row['observacoes'] ?? ''),
        'avisos' => $avisos,
    ];
}

/** Motivo de uma OS NÃO ser importável no PDV (null = importável). */
function pdvOsImportavelMotivo(array $os, $conn = null): ?string {
    if (!empty($os['faturado'])) return 'OS já faturada; não pode ser importada de novo no PDV.';
    $encerrada = bancadaOsEncerrada($os, $conn);
    if ($encerrada) {
        return 'OS encerrada (status: ' . ($encerrada['status'] !== '' ? $encerrada['status'] : $encerrada['etapa'])
            . ', etapa ' . $encerrada['etapa'] . '); só OS não finalizada/faturada/cancelada entra no PDV.';
    }
    return null;
}


/**
 * QR code da OS p/ importar no PDV (PDV v1.6.4; formato documentado
 * em mapos-pdv/docs/QR-OS.md p/ a geração futura do QR):
 *   PMOS1:os=<id>;base=<identificador da base>
 * Sem dados sensíveis (só número da OS + base). Também aceitos, p/
 * leitor/digitar/colar: JSON {"pm":"os","v":1,"os_id":N,"base":"..."},
 * URL com /os/<id> ou ?os_id=<id>, e o número puro da OS.
 * Devolve ['os_id'=>int,'base'=>?string] ou ['erro'=>mensagem].
 */
function pdvQrOsParse(string $qr): array {
    $qr = trim($qr);
    if ($qr === '' || mb_strlen($qr) > 512) return ['erro' => 'Conteúdo do QR vazio ou longo demais.'];
    if (ctype_digit($qr)) return ['os_id' => (int)$qr, 'base' => null];
    if (preg_match('/^PMOS1:(.+)$/i', $qr, $m)) {
        $osId = 0; $base = null;
        foreach (explode(';', $m[1]) as $par) {
            $kv = explode('=', $par, 2);
            if (count($kv) !== 2) continue;
            $k = strtolower(trim($kv[0])); $v = trim($kv[1]);
            if (($k === 'os' || $k === 'os_id') && ctype_digit($v)) $osId = (int)$v;
            if ($k === 'base' && $v !== '') $base = $v;
        }
        return $osId > 0 ? ['os_id' => $osId, 'base' => $base]
            : ['erro' => 'QR sem número de OS válido (formato PMOS1:os=<número>;base=<base>).'];
    }
    if ($qr[0] === '{') {
        $j = json_decode($qr, true);
        if (is_array($j) && (($j['pm'] ?? '') === 'os' || isset($j['os_id']))) {
            $osId = (int)($j['os_id'] ?? $j['os'] ?? 0);
            if ($osId > 0) return ['os_id' => $osId,
                'base' => isset($j['base']) && trim((string)$j['base']) !== '' ? trim((string)$j['base']) : null];
        }
        return ['erro' => 'QR em JSON sem os_id válido.'];
    }
    if (preg_match('#/os/(\d+)#', $qr, $m) || preg_match('/[?&]os_id=(\d+)/', $qr, $m)) {
        $host = parse_url($qr, PHP_URL_HOST);
        return ['os_id' => (int)$m[1], 'base' => is_string($host) && $host !== '' ? $host : null];
    }
    return ['erro' => 'Conteúdo não reconhecido como QR de OS (esperado PMOS1:os=<número>;base=<base>).'];
}

/** A base do QR confere com esta instalação? (id, nome ou host da URL) */
function pdvQrOsBaseConfere(?string $baseQr, array $inst): bool {
    if ($baseQr === null || trim($baseQr) === '') return true;
    $alvo = mb_strtolower(trim($baseQr));
    $candidatos = [(string)($inst['id'] ?? ''), mb_strtolower(trim((string)($inst['name'] ?? '')))];
    foreach (['base_url', 'url', 'mapos_url'] as $k) {
        $host = parse_url((string)($inst[$k] ?? ''), PHP_URL_HOST);
        if (is_string($host) && $host !== '') $candidatos[] = mb_strtolower($host);
        if (!empty($inst[$k])) $candidatos[] = mb_strtolower(rtrim(trim((string)$inst[$k]), '/'));
    }
    return in_array($alvo, $candidatos, true) || in_array(rtrim($alvo, '/'), $candidatos, true);
}

/**
 * QR genérico das etiquetas/documentos do Painel Master (1.6.9m):
 *   PMOS1:os=<id>;base=<base>            -> OS
 *   PMPEDIDO1:pedido=<id>;base=<base>    -> pedido (etiqueta/documento)
 *   PMLOTE1:lote=<id>;base=<base>        -> lote do balanço (inventário;
 *                                           balanco=<id> também aceito)
 *   PMVENDA1:venda=<id>;base=<base>      -> venda (comprovante do PDV)
 *   PMEQP1:equipamento=<id>;base=<base> -> equipamento (etiqueta)
 *   PMTROCA1:troca=<id>;base=<base>     -> troca/devolução (etiqueta)
 * Sem dados sensíveis: só tipo, número e base. Também aceitos JSON
 * {"pm":"pedido","v":1,"pedido_id":N,"base":"..."}, URL da base
 * (/os/<id>, pedidos?...pedido=<id>, inventario/detalhe/<id>) e número
 * puro (= OS, leitor/digitação). Devolve ['tipo','id','base'] ou ['erro'].
 * Quem resolve/abre é quem chama (busca do sistema, PDV), sempre com
 * login/permissão e validação da base — o QR sozinho não dá acesso.
 */
function pmQrParse(string $qr): array {
    $qr = trim($qr);
    if ($qr === '' || mb_strlen($qr) > 512) return ['erro' => 'Conteúdo do QR vazio ou longo demais.'];
    if (ctype_digit($qr)) return ['tipo' => 'os', 'id' => (int)$qr, 'base' => null];
    $prefixos = ['PMOS1' => ['os', ['os', 'os_id']],
        'PMPEDIDO1' => ['pedido', ['pedido', 'pedido_id']],
        'PMLOTE1' => ['lote', ['lote', 'lote_id', 'balanco', 'balanco_id']],
        'PMVENDA1' => ['venda', ['venda', 'venda_id']],
        'PMEQP1' => ['equipamento', ['equipamento', 'equipamento_id', 'eqp']],
        'PMTROCA1' => ['troca', ['troca', 'troca_id', 'devolucao', 'devolucao_id']]];
    if (preg_match('/^(PMOS1|PMPEDIDO1|PMLOTE1|PMVENDA1|PMEQP1|PMTROCA1):(.+)$/i', $qr, $m)) {
        [$tipo, $chaves] = $prefixos[strtoupper($m[1])];
        $id = 0; $base = null;
        foreach (explode(';', $m[2]) as $par) {
            $kv = explode('=', $par, 2);
            if (count($kv) !== 2) continue;
            $k = strtolower(trim($kv[0])); $v = trim($kv[1]);
            if (in_array($k, $chaves, true) && ctype_digit($v)) $id = (int)$v;
            if ($k === 'base' && $v !== '') $base = $v;
        }
        return $id > 0 ? ['tipo' => $tipo, 'id' => $id, 'base' => $base]
            : ['erro' => 'QR sem número válido (formato ' . strtoupper($m[1]) . ':' . $chaves[0] . '=<número>;base=<base>).'];
    }
    if ($qr[0] === '{') {
        $j = json_decode($qr, true);
        if (is_array($j)) {
            $tipo = strtolower(trim((string)($j['pm'] ?? $j['tipo'] ?? '')));
            $mapa = ['os' => 'os_id', 'pedido' => 'pedido_id',
                'lote' => 'lote_id', 'balanco' => 'balanco_id', 'venda' => 'venda_id',
                'equipamento' => 'equipamento_id', 'troca' => 'troca_id'];
            if ($tipo === 'balanco') $tipo = 'lote';
            if (isset($mapa[$tipo])) {
                $id = (int)($j[$mapa[$tipo]] ?? $j[$tipo] ?? $j['id'] ?? 0);
                if ($id > 0) return ['tipo' => $tipo, 'id' => $id,
                    'base' => isset($j['base']) && trim((string)$j['base']) !== '' ? trim((string)$j['base']) : null];
            }
        }
        return ['erro' => 'QR em JSON sem tipo/número válido (pm: os|pedido|lote|venda|equipamento|troca).'];
    }
    $host = parse_url($qr, PHP_URL_HOST);
    $baseUrl = is_string($host) && $host !== '' ? $host : null;
    if (preg_match('#/inventario/detalhe/(\d+)#', $qr, $m)
        || preg_match('/[?&](?:lote|balanco)(?:_id)?=(\d+)/', $qr, $m)) {
        return ['tipo' => 'lote', 'id' => (int)$m[1], 'base' => $baseUrl];
    }
    if (preg_match('/[?&]pedido(?:_id)?=(\d+)/', $qr, $m)
        || preg_match('#/pedidos/(?:imprimir|detalhe)/(\d+)#', $qr, $m)) {
        return ['tipo' => 'pedido', 'id' => (int)$m[1], 'base' => $baseUrl];
    }
    if (preg_match('#/os/(?:visualizar/|editar/)?(\d+)#', $qr, $m)
        || preg_match('/[?&]os_id=(\d+)/', $qr, $m)) {
        return ['tipo' => 'os', 'id' => (int)$m[1], 'base' => $baseUrl];
    }
    if (preg_match('#/vendas/(?:visualizar/)?(\d+)#', $qr, $m)) {
        return ['tipo' => 'venda', 'id' => (int)$m[1], 'base' => $baseUrl];
    }
    if (preg_match('#/equipamentos/(?:detalhe/)?(\d+)#', $qr, $m)
        || preg_match('/[?&]equipamento(?:_id)?=(\d+)/', $qr, $m)) {
        return ['tipo' => 'equipamento', 'id' => (int)$m[1], 'base' => $baseUrl];
    }
    if (preg_match('/[?&]troca(?:_id)?=(\d+)/', $qr, $m)
        || preg_match('#/pedidos/aba/trocas#', $qr)) {
        if (isset($m[1])) return ['tipo' => 'troca', 'id' => (int)$m[1], 'base' => $baseUrl];
    }
    return ['erro' => 'Conteúdo não reconhecido como QR do sistema (esperado PMOS1/PMPEDIDO1/PMLOTE1/PMEQP1/PMTROCA1).'];
}

/** Rota interna da base que abre o registro do QR (busca do sistema). */
function pmQrRota(array $parsed): ?string {
    $id = (int)($parsed['id'] ?? 0);
    if ($id <= 0) return null;
    return match ((string)($parsed['tipo'] ?? '')) {
        'os' => 'os/visualizar/' . $id,
        'pedido' => 'pedidos/aba/pedidos?pedido=' . $id,
        'lote' => 'inventario/detalhe/' . $id,
        'venda' => 'vendas/visualizar/' . $id,
        'equipamento' => 'equipamentos/detalhe/' . $id,
        'troca' => 'pedidos/aba/trocas?troca=' . $id,
        default => null,
    };
}

/** Resumo de OS importável para a lista do PDV (valores em centavos). */
function pdvOsResumo(array $os): array {
    $statusNome = is_array($os['status'] ?? null) ? (string)($os['status']['nome'] ?? '') : (string)($os['status'] ?? '');
    return [
        'id' => (int)($os['id'] ?? 0), 'os_id' => (int)($os['id'] ?? 0),
        'numero' => '#' . (int)($os['id'] ?? 0),
        'cliente' => ['id' => isset($os['cliente']['id']) ? (int)$os['cliente']['id'] : null,
                      'nome' => isset($os['cliente']['nome']) ? (string)$os['cliente']['nome'] : null],
        'cliente_id' => isset($os['cliente']['id']) ? (int)$os['cliente']['id'] : null,
        'cliente_nome' => isset($os['cliente']['nome']) ? (string)$os['cliente']['nome'] : null,
        'status' => $statusNome,
        'etapa' => (string)($os['etapa'] ?? ''),
        'faturado' => !empty($os['faturado']),
        'total_centavos' => pdvDecimalCentavos($os['total'] ?? ($os['totais']['total'] ?? 0)),
        'descricao_produto' => isset($os['descricao_produto']) ? (string)$os['descricao_produto'] : null,
        'descricao_servico' => pdvOsDescricaoServico($os),
        'garantia_dias' => pdvOsGarantiaDias($os),
        'garantia_meses' => pdvOsGarantiaMeses($os),
        'garantia_texto' => pdvOsGarantiaTexto($os),
        'garantia_somente_leitura' => true,
        'data_inicial' => $os['data_inicial'] ?? null, 'data_final' => $os['data_final'] ?? null,
    ];
}

/**
 * Prévia completa de uma OS para lançar na grade do PDV (não grava nada).
 * Produtos e serviços da OS viram itens da grade marcados ja_na_base=true:
 * produto já baixou o estoque ao entrar na OS e serviço não entra em venda
 * da base (venda só aceita produtos), por isso a finalização com origem OS
 * fatura a PRÓPRIA OS (os/{id}/faturar) em vez de criar uma venda duplicada.
 * Serviço vai como item de descrição livre (produto_id null, servico_id
 * preenchido) só para a grade/comprovante do PDV.
 */
function pdvOsPrevia(array $os): array {
    $itens = []; $avisos = [];
    $garantiaDiasOs = pdvOsGarantiaDias($os);
    $montar = function (?int $produtoId, ?int $servicoId, string $descricao, string $categoria,
                        float $qtd, int $preco, int $subtotal) use (&$itens, &$avisos, $os, $garantiaDiasOs): void {
        $brutoItem = (int)round($qtd * $preco);
        $descontoItem = max(0, $brutoItem - $subtotal);
        if ($subtotal > $brutoItem) {
            $avisos[] = 'Item "' . $descricao . '": subtotal da OS maior que qtd × preço; confira o preço na grade.';
        }
        $itens[] = [
            'produto_id' => $produtoId, 'servico_id' => $servicoId,
            'descricao' => $descricao, 'categoria' => $categoria,
            'quantidade' => pdvQtdNumero($qtd),
            'preco_unitario_centavos' => $preco,
            'desconto_centavos' => $descontoItem,
            'subtotal_centavos' => $brutoItem - $descontoItem,
            'ja_na_base' => true,
            // Garantia da OS por item: só mostrar, não editar.
            'garantia_dias' => $garantiaDiasOs,
            'garantia_meses' => pdvOsGarantiaMeses($os),
            'garantia_texto' => pdvOsGarantiaTexto($os),
            'garantia_somente_leitura' => true,
        ];
    };
    foreach ((array)($os['produtos'] ?? []) as $it) {
        if (!is_array($it)) continue;
        $montar(!empty($it['produto_id']) ? (int)$it['produto_id'] : null, null,
            (string)($it['descricao'] ?? 'Produto'), 'produto',
            (float)($it['quantidade'] ?? 1), pdvDecimalCentavos($it['preco'] ?? 0),
            pdvDecimalCentavos($it['subtotal'] ?? 0));
    }
    foreach ((array)($os['servicos'] ?? []) as $it) {
        if (!is_array($it)) continue;
        $montar(null, !empty($it['servico_id']) ? (int)$it['servico_id'] : null,
            (string)($it['nome'] ?? $it['descricao'] ?? 'Serviço'), 'servico',
            (float)($it['quantidade'] ?? 1), pdvDecimalCentavos($it['preco'] ?? 0),
            pdvDecimalCentavos($it['subtotal'] ?? 0));
    }
    $totais = is_array($os['totais'] ?? null) ? $os['totais'] : [];
    $subtotal = pdvDecimalCentavos($totais['bruto'] ?? 0);
    $descontoGeral = pdvDecimalCentavos($totais['desconto'] ?? 0);
    $total = pdvDecimalCentavos($totais['total'] ?? 0);
    $avisos[] = 'Ao finalizar, o PDV fatura a própria OS #' . (int)($os['id'] ?? 0)
        . ' na base (sem criar venda duplicada) e anota o pagamento na OS.';
    return [
        'origem' => ['tipo' => 'os', 'id' => (int)($os['id'] ?? 0),
            'descricao' => pdvOsDescricaoServico($os)],
        'descricao_servico' => pdvOsDescricaoServico($os),
        'descricao_produto' => isset($os['descricao_produto']) ? (string)$os['descricao_produto'] : null,
        // Garantia só para mostrar: editar pelo PDV é recusado.
        'garantia_dias' => pdvOsGarantiaDias($os),
        'garantia_meses' => pdvOsGarantiaMeses($os),
        'garantia_texto' => pdvOsGarantiaTexto($os),
        'garantia_somente_leitura' => true,
        'os_id' => (int)($os['id'] ?? 0),
        'numero' => '#' . (int)($os['id'] ?? 0),
        'status' => is_array($os['status'] ?? null) ? (string)($os['status']['nome'] ?? '') : (string)($os['status'] ?? ''),
        'etapa' => (string)($os['etapa'] ?? ''),
        'cliente' => ['id' => isset($os['cliente']['id']) ? (int)$os['cliente']['id'] : null,
                      'nome' => isset($os['cliente']['nome']) ? (string)$os['cliente']['nome'] : null],
        'cliente_id' => isset($os['cliente']['id']) ? (int)$os['cliente']['id'] : null,
        'cliente_nome' => isset($os['cliente']['nome']) ? (string)$os['cliente']['nome'] : null,
        'itens' => $itens,
        'subtotal_centavos' => $subtotal,
        'desconto_itens_centavos' => array_sum(array_column($itens, 'desconto_centavos')),
        'credito_troca_centavos' => 0,
        'desconto_geral_centavos' => $descontoGeral,
        'desconto_total_centavos' => $descontoGeral,
        'total_centavos' => $total,
        'avisos' => $avisos,
    ];
}

/** Resumo textual das formas aplicadas (anotação/observações). */
function pdvFormasResumo(array $pagamentos): string {
    $partes = [];
    foreach ($pagamentos as $pg) {
        if ((int)($pg['valor_centavos'] ?? 0) <= 0) continue;
        $partes[] = (pdvFormasPagamento()[$pg['forma']]['label'] ?? (string)$pg['forma'])
            . ' R$ ' . number_format(((int)$pg['valor_centavos']) / 100, 2, ',', '.');
    }
    return $partes ? implode('; ', $partes) : 'sem pagamento (total zero)';
}

/**
 * Marca o pedido como importado para a venda do PDV (e faturado, quando a
 * venda faturou), com vínculo destino_tipo/destino_id — mesmo desfecho de
 * pedidos/importar_para + pedidos/verificar_faturamento, sem reaplicar o
 * crédito (ele já foi como desconto geral da grade). Idempotente: só mexe
 * se o destino ainda é nulo ou já é esta venda. Trocas vinculadas idem.
 */
function pdvMarcarPedidoImportado(mysqli|PmBaseDb $conn, string $p, int $pedidoId,
                                  int $vendaBaseId, bool $faturada): void {
    if ($faturada) {
        pdvDbExec($conn, "UPDATE `{$p}pedidos`
            SET destino_tipo = 'venda', destino_id = ?, status = 'Faturado',
                faturado_em = COALESCE(faturado_em, NOW())
            WHERE id = ? AND (destino_id IS NULL OR destino_id = ?)",
            [$vendaBaseId, $pedidoId, $vendaBaseId]);
    } else {
        pdvDbExec($conn, "UPDATE `{$p}pedidos`
            SET destino_tipo = 'venda', destino_id = ?, status = 'Importado'
            WHERE id = ? AND (destino_id IS NULL OR destino_id = ?)",
            [$vendaBaseId, $pedidoId, $vendaBaseId]);
    }
    if (pdvTabelaExiste($conn, "{$p}pedidos_trocas")) {
        if ($faturada) {
            pdvDbExec($conn, "UPDATE `{$p}pedidos_trocas`
                SET destino_tipo = 'venda', destino_id = ?, status = 'aplicada',
                    applied_at = COALESCE(applied_at, NOW()),
                    faturado_em = COALESCE(faturado_em, NOW())
                WHERE pedido_id = ? AND (destino_id IS NULL OR destino_id = ?)",
                [$vendaBaseId, $pedidoId, $vendaBaseId]);
        } else {
            pdvDbExec($conn, "UPDATE `{$p}pedidos_trocas`
                SET destino_tipo = 'venda', destino_id = ?, status = 'aplicada',
                    applied_at = COALESCE(applied_at, NOW())
                WHERE pedido_id = ? AND (destino_id IS NULL OR destino_id = ?)",
                [$vendaBaseId, $pedidoId, $vendaBaseId]);
        }
    }
}

/** Desfaz a reserva (claim) do pedido quando a venda na base não vingou. */
function pdvReverterClaimPedido(mysqli|PmBaseDb $conn, string $p, int $pedidoId, string $statusOriginal): void {
    try {
        pdvDbExec($conn, "UPDATE `{$p}pedidos` SET status = ?, destino_tipo = NULL, destino_id = NULL
            WHERE id = ? AND status = 'Importado' AND destino_id IS NULL",
            [$statusOriginal, $pedidoId]);
    } catch (Throwable $e) { /* melhor esforço: o erro original é o que importa */ }
}

/**
 * Anotação de pagamento na OS via APIv2 (antes de faturar: OS faturada pode
 * recusar anotação). Não repete se já houver anotação com este uuid.
 * Retorna avisos (vazio = anotou ou já estava anotado).
 */
function pdvAnotarOsPagamento(LocalDbAdapter $db, array $cfg, array $ctxFull, int $osId,
                              string $uuid, int $turnoId, array $pagamentos, int $totalCentavos,
                              ?array $osDetalhe = null): array {
    // Sem UUID no texto (visível na OS): a deduplicação é pelo marcador
    // do turno — a OS só é paga uma vez no PDV.
    $marcador = '[PDV] Pago no PDV (turno #' . $turnoId . ')';
    if ($osDetalhe !== null) {
        foreach ((array)($osDetalhe['anotacoes'] ?? []) as $an) {
            $textoAn = (string)($an['texto'] ?? '');
            if (is_array($an) && (str_contains($textoAn, $marcador) || str_contains($textoAn, $uuid))) return [];
        }
    }
    $texto = $marcador . ': '
        . pdvFormasResumo($pagamentos)
        . '. Total R$ ' . number_format($totalCentavos / 100, 2, ',', '.') . '.';
    $r = maposApiRequest($db, $cfg, $ctxFull, 'POST', "os/{$osId}/anotacoes",
        ['texto' => mb_substr($texto, 0, 240)]);
    return $r['ok'] ? [] : ['Anotação de pagamento na OS #' . $osId . ' falhou (HTTP ' . $r['status'] . ').'];
}


/**
 * Rotas pdv/* da API de módulos. Mesmo contrato de
 * moduleApiPedidosBancada: retorna null se a rota não é do PDV, ou
 * [status, payload]. Ligado no despacho de api/modulos.php antes das
 * rotas de Pedidos/Bancada (menos invasivo: não altera aquela função).
 */
/**
 * ---- PDV OFFLINE (v1.1.0): fila de sincronização e conflitos ----
 * Operações feitas sem conexão ficam na fila do navegador (IndexedDB)
 * e chegam em lote por pdv/sync. Cada operação tem UUID próprio (o
 * mesmo da venda/turno/movimentação) e é aplicada pela MESMA rota
 * online correspondente (recursão em moduleApiPdv), então validação,
 * idempotência e lançamento na base são idênticos ao fluxo online.
 * O registro em app_pdv_sync_queue com tipo 'sync:<tipo>' guarda
 * estado (aplicado|conflito|erro|descartado), payload, resultado e
 * motivo: reenvio do mesmo UUID devolve o desfecho gravado sem
 * reaplicar; conflito não some nem trava as demais operações — o
 * admin resolve em pdv/sync/resolver (aceitar/ajustar/descartar).
 */
function pdvSyncOpNormalizar(?array $row): ?array {
    if (!$row) return null;
    $payload = isset($row['payload']) && $row['payload'] !== null
        ? json_decode((string)$row['payload'], true) : null;
    $resultado = isset($row['resultado']) && $row['resultado'] !== null
        ? json_decode((string)$row['resultado'], true) : null;
    return [
        'id' => (int)$row['id'], 'uuid' => (string)$row['uuid'],
        'tipo' => str_starts_with((string)$row['tipo'], 'sync:')
            ? substr((string)$row['tipo'], 5) : (string)$row['tipo'],
        'estado' => (string)$row['estado'],
        'motivo' => $row['ultimo_erro'] ?? null,
        'tentativas' => (int)($row['tentativas'] ?? 0),
        'dispositivo' => $row['dispositivo'] ?? null,
        'terminal_id' => isset($row['terminal_id']) && $row['terminal_id'] !== null ? (int)$row['terminal_id'] : null,
        'caixa_id' => isset($row['caixa_id']) && $row['caixa_id'] !== null ? (int)$row['caixa_id'] : null,
        'operador_id' => isset($row['operador_id']) && $row['operador_id'] !== null ? (int)$row['operador_id'] : null,
        'criado_em_local' => $row['criado_em_local'] ?? null,
        'criado_em' => $row['criado_em'] ?? null,
        'atualizado_em' => $row['atualizado_em'] ?? null,
        'resolvido_por' => isset($row['resolvido_por']) && $row['resolvido_por'] !== null ? (int)$row['resolvido_por'] : null,
        'resolvido_em' => $row['resolvido_em'] ?? null,
        'resolucao' => $row['resolucao'] ?? null,
        'payload' => is_array($payload) ? $payload : null,
        'resultado' => is_array($resultado) ? $resultado : null,
    ];
}

/** Grava/atualiza o desfecho de uma operação de sincronização. */
function pdvSyncGravarOp(mysqli|PmBaseDb $conn, string $p, array $op, string $estado,
                         ?string $motivo, ?array $resultado, ?int $resolvidoPor = null,
                         ?string $resolucao = null): array {
    $tipoSync = 'sync:' . $op['tipo'];
    $payloadGravar = is_array($op['payload'] ?? null) ? $op['payload'] : [];
    // Credencial de autorizador nunca persiste na fila offline.
    unset($payloadGravar['autorizador_senha'], $payloadGravar['autorizador_identificador'], $payloadGravar['senha']);
    $payloadJson = json_encode($payloadGravar, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $resultadoJson = $resultado !== null
        ? json_encode($resultado, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
    $existente = pdvDbOne($conn, "SELECT * FROM `{$p}pdv_sync_queue` WHERE tipo = ? AND uuid = ? ORDER BY id DESC LIMIT 1",
        [$tipoSync, $op['uuid']]);
    $meta = [
        isset($op['dispositivo']) ? mb_substr((string)$op['dispositivo'], 0, 160) : null,
        isset($op['terminal_id']) && (int)$op['terminal_id'] > 0 ? (int)$op['terminal_id'] : null,
        isset($op['caixa_id']) && (int)$op['caixa_id'] > 0 ? (int)$op['caixa_id'] : null,
        isset($op['operador_id']) && (int)$op['operador_id'] > 0 ? (int)$op['operador_id'] : null,
        isset($op['criado_em_local']) ? mb_substr((string)$op['criado_em_local'], 0, 40) : null,
    ];
    if ($existente) {
        pdvDbExec($conn, "UPDATE `{$p}pdv_sync_queue` SET payload = ?, estado = ?,
            tentativas = tentativas + 1, ultimo_erro = ?, resultado = ?,
            dispositivo = COALESCE(?, dispositivo), terminal_id = COALESCE(?, terminal_id),
            caixa_id = COALESCE(?, caixa_id), operador_id = COALESCE(?, operador_id),
            criado_em_local = COALESCE(?, criado_em_local),
            resolvido_por = ?, resolvido_em = " . ($resolvidoPor ? 'NOW()' : 'resolvido_em') . ",
            resolucao = COALESCE(?, resolucao) WHERE id = ?",
            array_merge([$payloadJson, $estado,
                $motivo !== null ? mb_substr($motivo, 0, 500) : null, $resultadoJson],
                $meta, [$resolvidoPor, $resolucao !== null ? mb_substr($resolucao, 0, 255) : null,
                (int)$existente['id']]));
        $id = (int)$existente['id'];
    } else {
        $id = pdvDbExec($conn, "INSERT INTO `{$p}pdv_sync_queue`
            (uuid, tipo, payload, estado, tentativas, ultimo_erro, resultado,
             dispositivo, terminal_id, caixa_id, operador_id, criado_em_local,
             resolvido_por, resolvido_em, resolucao)
            VALUES (?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?, ?, " . ($resolvidoPor ? 'NOW()' : 'NULL') . ", ?)",
            array_merge([$op['uuid'], $tipoSync, $payloadJson, $estado,
                $motivo !== null ? mb_substr($motivo, 0, 500) : null, $resultadoJson],
                $meta, [$resolvidoPor, $resolucao !== null ? mb_substr($resolucao, 0, 255) : null]));
    }
    return pdvSyncOpNormalizar(pdvDbOne($conn, "SELECT * FROM `{$p}pdv_sync_queue` WHERE id = ?", [$id]));
}

/**
 * Turno pelo UUID da abertura offline. Se a abertura caiu num turno
 * já aberto do operador (ja_aberto), o UUID offline não existe na
 * tabela de turnos: o vínculo fica no resultado da operação de
 * abertura na fila — é daí que as vendas seguintes resolvem o turno.
 */
function pdvSyncTurnoIdPorUuid(mysqli|PmBaseDb $conn, string $p, string $uuid): ?int {
    if ($uuid === '') return null;
    $row = pdvDbOne($conn, "SELECT id FROM `{$p}pdv_turnos` WHERE uuid = ?", [$uuid]);
    if ($row) return (int)$row['id'];
    $op = pdvSyncOpNormalizar(pdvDbOne($conn,
        "SELECT * FROM `{$p}pdv_sync_queue` WHERE tipo = 'sync:abertura' AND uuid = ? ORDER BY id DESC LIMIT 1",
        [$uuid]));
    $turnoId = (int)($op['resultado']['turno']['id'] ?? $op['resultado']['id'] ?? 0);
    return $turnoId > 0 ? $turnoId : null;
}

/** Lista paginada da APIv2 até o teto (cache offline do caixa). */
function pdvListaApiPaginada(LocalDbAdapter $db, array $cfg, array $ctxFull,
                             string $recurso, int $teto): array {
    $itens = []; $pagina = 1; $truncado = false; $erro = null;
    while (count($itens) < $teto) {
        $r = maposApiRequest($db, $cfg, $ctxFull, 'GET',
            $recurso . '?pagina=' . $pagina . '&por_pagina=100');
        if (!$r['ok']) { $erro = $r; break; }
        $lista = pdvListaApi($r);
        foreach ($lista as $item) {
            if (count($itens) >= $teto) { $truncado = true; break; }
            $itens[] = $item;
        }
        if (count($lista) < 100) break;
        if (count($itens) >= $teto) $truncado = true;
        $pagina++;
        if ($pagina > 100) { $truncado = true; break; }
    }
    return ['itens' => $itens, 'truncado' => $truncado, 'erro' => $erro];
}

/**
 * Aplica UMA operação da fila offline pela rota online equivalente.
 * Retorna [estado, resultado|null, motivo|null, code].
 * - aplicado: gravado na base/Painel (resultado da rota).
 * - conflito: recusa definitiva ou divergência detectada (preço,
 *   estoque, cliente/produto excluído, fiado offline, turno fechado…)
 *   — fica registrado p/ o admin resolver; não trava as demais.
 * - erro: falha transitória (base/Painel) — a fila tenta de novo.
 * Com $aceitarConflitos (resolução do admin) as pré-checagens de
 * divergência são puladas e a rota online decide (ex.: estoque pode
 * ficar negativo se a base aceitar; se ela recusar, volta a conflito).
 */
function pdvSyncAplicarOp(LocalDbAdapter $db, array $cfg, array $ctx, array $ctxFull,
                          mysqli|PmBaseDb $conn, string $p, array $config,
                          int $usuarioId, bool $usuarioAdmin, array $op,
                          bool $aceitarConflitos = false): array {
    $tipo = (string)($op['tipo'] ?? '');
    $uuid = trim((string)($op['uuid'] ?? ''));
    $payload = is_array($op['payload'] ?? null) ? $op['payload'] : [];
    $rotas = ['abertura' => 'pdv/caixa/abrir', 'venda' => 'pdv/venda/finalizar',
              'movimentacao' => 'pdv/movimentacao', 'fechamento' => 'pdv/caixa/fechar',
              'cancelamento' => 'pdv/venda/cancelar'];
    if (!isset($rotas[$tipo])) return ['conflito', null, 'Tipo de operação desconhecido: ' . $tipo . '.', 'SYNC_TIPO_INVALIDO'];
    if (!pdvUuidValido($uuid)) return ['conflito', null, 'UUID da operação inválido.', 'SYNC_UUID_INVALIDO'];
    if (empty($config['offline_ativo']) && !$aceitarConflitos) {
        return ['conflito', null, 'Modo offline desativado na configuração do PDV; operação aguardando o administrador.', 'OFFLINE_DESATIVADO'];
    }
    // Idempotência da fila: desfecho final gravado não reaplica.
    $gravada = pdvSyncOpNormalizar(pdvDbOne($conn,
        "SELECT * FROM `{$p}pdv_sync_queue` WHERE tipo = ? AND uuid = ? ORDER BY id DESC LIMIT 1",
        ['sync:' . $tipo, $uuid]));
    if ($gravada && in_array($gravada['estado'], ['aplicado', 'descartado'], true)) {
        return [$gravada['estado'], array_merge((array)$gravada['resultado'], ['ja_existia' => true]),
                $gravada['motivo'], 'JA_EXISTIA'];
    }
    if ($gravada && $gravada['estado'] === 'conflito' && !$aceitarConflitos
        && empty($op['_ajustado'])) {
        return ['conflito', $gravada['resultado'], $gravada['motivo'], 'CONFLITO_REGISTRADO'];
    }
    // Operador original da fila (quem vendeu offline); o admin é o da
    // sessão que sincroniza/resolve — nunca o declarado no payload.
    $operadorId = (int)($payload['usuario_id'] ?? 0) ?: $usuarioId;
    $body = $payload;
    // Flag interna de reconciliação: só o sync a define (nunca o payload).
    unset($body['usuario_admin'], $body['_ajustado'], $body['_sync_pos_fechamento'],
        $body['_sync_admin_aceitou'], $body['_autorizador_resolucao_id'],
        $body['_autorizador_resolucao_nome'],
        // Senha de autorizador NUNCA entra na fila/sync.
        $body['autorizador_senha'], $body['autorizador_identificador'],
        $body['senha'], $body['fechamento_senha'], $body['senha_fechamento'],
        $body['fechamento_identificador'], $body['senha_confirmacao'],
        $body['identificador_confirmacao']);
    if ($aceitarConflitos && $usuarioAdmin && in_array($tipo, ['movimentacao', 'fechamento'], true)) {
        // Admin aceitou na Retaguarda: essa decisão é a autorização
        // (registrada como autorizador na movimentação/auditoria).
        $body['_sync_admin_aceitou'] = true;
        $body['_autorizador_resolucao_id'] = $usuarioId;
        try {
            $rowRes = pdvDbOne($conn, "SELECT nome FROM usuarios WHERE idUsuarios = ? LIMIT 1", [$usuarioId]);
            $body['_autorizador_resolucao_nome'] = (string)($rowRes['nome'] ?? '');
        } catch (Throwable $e) { /* nome acessório */ }
    }
    $body['usuario_id'] = $operadorId;
    $body['usuario_admin'] = $usuarioAdmin;
    $body['uuid'] = $uuid;

    if (in_array($tipo, ['venda', 'movimentacao', 'fechamento'], true)) {
        $turnoUuid = trim((string)($payload['turno_uuid'] ?? ''));
        if (empty($body['turno_id']) && $turnoUuid !== '') {
            $turnoId = pdvSyncTurnoIdPorUuid($conn, $p, $turnoUuid);
            if (!$turnoId) {
                return ['conflito', null,
                    'Turno da operação (' . $turnoUuid . ') não encontrado no Painel: a abertura offline pode estar em conflito. Resolva a abertura e aceite esta operação.',
                    'TURNO_NAO_ENCONTRADO'];
            }
            $body['turno_id'] = $turnoId;
        }
    }
    // Reconciliação pós-fechamento administrativo (v1.6.6): se o turno
    // foi fechado pela Retaguarda com o terminal offline, a fila que
    // sincroniza depois ENTRA sem duplicar (UUID idempotente) e sem
    // reabrir o turno — venda/movimentação viram ajuste pós-fechamento
    // visível na Retaguarda; o fechamento da fila só confirma o já
    // fechado (conferência original preservada).
    $turnoSync = null;
    if (in_array($tipo, ['venda', 'movimentacao', 'fechamento'], true) && !empty($body['turno_id'])) {
        $turnoSync = pdvTurnoNormalizar(pdvDbOne($conn,
            "SELECT * FROM `{$p}pdv_turnos` WHERE id = ?", [(int)$body['turno_id']]));
        if (pdvTurnoFechadoRetaguarda($turnoSync)) {
            $body['_sync_pos_fechamento'] = true;
        }
    }
    if ($tipo === 'fechamento' && !$aceitarConflitos && empty($body['_sync_pos_fechamento'])) {
        // Fechar com venda/movimentação do turno em conflito/erro
        // congelaria a conferência sem elas: aguarda resolução.
        $turnoUuid = trim((string)($payload['turno_uuid'] ?? ''));
        if ($turnoUuid !== '') {
            $pendentes = pdvDbOne($conn, "SELECT COUNT(*) AS n FROM `{$p}pdv_sync_queue`
                WHERE tipo IN ('sync:venda','sync:movimentacao')
                  AND estado IN ('conflito','erro') AND payload LIKE ?",
                ['%' . $turnoUuid . '%']);
            if ((int)($pendentes['n'] ?? 0) > 0) {
                return ['conflito', null,
                    'Fechamento aguardando: há operação(ões) deste turno em conflito/erro. Resolva-as e aceite o fechamento (ou aceite o fechamento mesmo assim).',
                    'FECHAMENTO_AGUARDANDO'];
            }
        }
    }
    if ($tipo === 'cancelamento') {
        $vendaUuid = trim((string)($payload['venda_uuid'] ?? ''));
        if (empty($body['venda_pdv_id']) && $vendaUuid !== '') {
            $vendaRow = pdvDbOne($conn, "SELECT id FROM `{$p}pdv_vendas` WHERE uuid = ?", [$vendaUuid]);
            if (!$vendaRow) {
                return ['conflito', null,
                    'Venda a cancelar (' . $vendaUuid . ') ainda não existe no Painel (pode estar em conflito). Resolva a venda e aceite o cancelamento.',
                    'VENDA_NAO_ENCONTRADA'];
            }
            $body['venda_pdv_id'] = (int)$vendaRow['id'];
        }
        $body['uuid'] = $vendaUuid !== '' ? $vendaUuid : $uuid;
    }
    if ($tipo === 'venda' && !$aceitarConflitos) {
        $divergencias = [];
        // Regra do fiado offline: BLOQUEADO (limite/termômetro do cache
        // podem estar desatualizados). A tela já bloqueia; se chegar
        // aqui, vira conflito p/ o admin decidir — nunca aplica sozinho.
        foreach ((array)($payload['pagamentos'] ?? []) as $pg) {
            if (($pg['forma'] ?? '') === 'fiado' && (int)($pg['valor_centavos'] ?? 0) > 0) {
                $divergencias[] = 'Fiado/Crediário do Cliente não é permitido offline (regra do PDV): o limite do cliente no cache pode estar desatualizado.';
                break;
            }
        }
        $clienteId = (int)($payload['cliente_id'] ?? 0);
        if ($clienteId > 0 && empty($payload['origem_tipo'])) {
            $rCli = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'clientes/' . $clienteId);
            if (!$rCli['ok'] && (int)$rCli['status'] === 404) {
                $divergencias[] = 'Cliente #' . $clienteId . ' não existe mais na base (excluído após o cache offline).';
            } elseif (!$rCli['ok']) {
                return ['erro', null, 'Não foi possível conferir o cliente na base (HTTP ' . $rCli['status'] . '); a fila tenta de novo.', 'BASE_INDISPONIVEL'];
            }
        }
        $qtdPorProduto = []; $precoPorProduto = []; $descPorProduto = [];
        foreach ((array)($payload['itens'] ?? []) as $it) {
            $pid = (int)($it['produto_id'] ?? 0);
            if (!$pid || !empty($it['ja_na_base'])) continue;
            $qtdPorProduto[$pid] = ($qtdPorProduto[$pid] ?? 0) + (float)($it['quantidade'] ?? 0);
            $precoPorProduto[$pid] = (int)($it['preco_unitario_centavos'] ?? 0);
            $descPorProduto[$pid] = (string)($it['descricao'] ?? ('Produto #' . $pid));
        }
        foreach ($qtdPorProduto as $pid => $qtd) {
            $rProd = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'produtos/' . $pid);
            if (!$rProd['ok'] && (int)$rProd['status'] === 404) {
                $divergencias[] = 'Produto "' . $descPorProduto[$pid] . '" (#' . $pid . ') não existe mais na base (excluído após o cache offline).';
                continue;
            }
            if (!$rProd['ok']) {
                return ['erro', null, 'Não foi possível conferir o produto #' . $pid . ' na base (HTTP ' . $rProd['status'] . '); a fila tenta de novo.', 'BASE_INDISPONIVEL'];
            }
            $prod = is_array($rProd['data']['data'] ?? null) ? $rProd['data']['data'] : [];
            $precoAtual = pdvDecimalCentavos($prod['preco_venda'] ?? 0);
            if ($precoAtual !== $precoPorProduto[$pid]) {
                $divergencias[] = 'Preço de "' . $descPorProduto[$pid] . '" mudou: cobrado offline R$ '
                    . number_format($precoPorProduto[$pid] / 100, 2, ',', '.') . ', preço atual na base R$ '
                    . number_format($precoAtual / 100, 2, ',', '.') . '.';
            }
            $estoqueAtual = isset($prod['estoque']) ? (float)$prod['estoque'] : null;
            if ($estoqueAtual !== null && $estoqueAtual < $qtd) {
                $divergencias[] = 'Estoque insuficiente de "' . $descPorProduto[$pid] . '": vendido offline '
                    . rtrim(rtrim(number_format($qtd, 2, ',', '.'), '0'), ',') . ', estoque atual '
                    . rtrim(rtrim(number_format($estoqueAtual, 2, ',', '.'), '0'), ',') . '.';
            }
        }
        if ($divergencias) {
            return ['conflito', ['divergencias' => $divergencias],
                    implode(' ', $divergencias), 'CONFLITO_OFFLINE'];
        }
    }
    if ($tipo === 'venda' && $aceitarConflitos) {
        // Admin aceitou mesmo assim: confirma também o Pagar Depois
        // acima do limite, se for o caso (decisão registrada).
        $body['crediario_confirmado'] = true;
    }
    $res = moduleApiPdv($db, $cfg, $ctx, $rotas[$tipo], 'POST', $body, []);
    if ($res === null) return ['erro', null, 'Rota interna da operação não respondeu.', 'SYNC_SEM_ROTA'];
    [$status, $dados] = $res;
    if ($status >= 200 && $status < 300) {
        return ['aplicado', is_array($dados) ? $dados : [], null, ''];
    }
    $motivo = (string)($dados['message'] ?? ('Operação recusada (HTTP ' . $status . ').'));
    $code = (string)($dados['code'] ?? '');
    // 5xx / falha da base = transitório (fila tenta de novo), exceto
    // quando a venda já foi registrada e só o faturamento pendente
    // falhou: reenviar o UUID conclui sem duplicar — também 'erro'.
    if ($status >= 500 || $code === 'MAPOS_API_ERROR' || $code === 'BASE_DB_UNREACHABLE') {
        return ['erro', is_array($dados) ? $dados : null, $motivo, $code !== '' ? $code : 'ERRO_TRANSITORIO'];
    }
    return ['conflito', is_array($dados) ? $dados : null, $motivo, $code !== '' ? $code : 'RECUSADO'];
}


/**
 * Valida ID/crachá (leitor) ou e-mail + senha de um usuário da base,
 * server-side (mesma regra do login do PDV isolado). Retorna
 * [linha|null, motivo, formatoHash, legado, linhaDiag, detalhe,
 * linhasCandidatas]. Nunca devolve senha. As candidatas (todas as
 * linhas do identificador) servem p/ a senha de acesso do PDV
 * (pdvSenhaAcessoConferir) tentar o operador ativo certo mesmo com
 * duplicado/inativo na frente.
 */
function pdvValidarCredencialUsuario(mysqli|PmBaseDb $conn, string $ident, string $senhaBruta, bool $soResolver = false): array {
    $ident = trim($ident);
    $senha = trim($senhaBruta);
    $detalhe = ['ident_tipo' => str_contains($ident, '@') ? 'email' : 'id',
        'registros' => 0, 'hash_comprimento' => 0, 'senha_bytes' => strlen($senha),
        'senha_chars' => mb_strlen($senha), 'espacos_borda' => $senhaBruta !== $senha,
        'nao_ascii' => (bool)preg_match('/[^\x00-\x7F]/', $senha), 'variante' => ''];
    try {
        $banco = pdvDbOne($conn, "SELECT DATABASE() AS banco");
        $detalhe['banco'] = (string)($banco['banco'] ?? '');
    } catch (Throwable $e) { $detalhe['banco'] = ''; }
    if ($ident === '' || $senha === '') return [null, 'sem_credencial', '', false, null, $detalhe, []];
    // E-MAIL PRIMEIRO: quem tem @ e e-mail (e-mail com numeros nao
    // vira ID). TODAS as linhas com o mesmo e-mail/CPF sao
    // conferidas (v1.6.42): bases reais tem usuario duplicado com o
    // mesmo e-mail (um inativo/antigo na frente) e o LIMIT 1 antigo
    // conferia a senha na linha errada -> senha_nao_confere mesmo
    // com a senha certa, enquanto o login nativo (situacao=1)
    // entrava. Ativos primeiro; senha que confere numa linha ativa
    // entra; se so confere em inativa, motivo e usuario_inativo.
    $identLimpo = preg_replace('/[\s\-._]+/', '', $ident) ?? $ident;
    if (str_contains($ident, '@')) {
        $detalhe['ident_tipo'] = 'email';
        if (!filter_var($ident, FILTER_VALIDATE_EMAIL)) {
            return [null, 'identificador_formato_invalido', '', false, null, $detalhe, []];
        }
        try {
            $rows = pdvDbAll($conn,
                "SELECT * FROM usuarios WHERE LOWER(TRIM(email)) = LOWER(?) ORDER BY (COALESCE(situacao,1) = 1) DESC, idUsuarios ASC LIMIT 10",
                [$ident]);
        } catch (Throwable $e) {
            // Base migrada antiga sem usuarios.situacao: sem o
            // fallback o login virava HTTP 500 (v1.6.43).
            error_log('[Painel Master][pdv_login] usuarios por email: ' . $e->getMessage());
            try {
                $rows = pdvDbAll($conn,
                    "SELECT * FROM usuarios WHERE LOWER(TRIM(email)) = LOWER(?) ORDER BY idUsuarios ASC LIMIT 10",
                    [$ident]);
            } catch (Throwable $e2) {
                // Erro de banco NAO e "operador nao encontrado"
                // (v1.6.35): mascarar fazia o admin conferir ID/senha
                // a toa e ainda contava falha no limite.
                error_log('[Painel Master][pdv_login] usuarios por email (fallback): ' . $e2->getMessage());
                return [null, 'identidade_banco_erro', '', false, null, $detalhe, []];
            }
        }
    } elseif (preg_match('/^\d{11}$/', preg_replace('/\D+/', '', $ident) ?? '')) {
        $detalhe['ident_tipo'] = 'cpf';
        $cpf = preg_replace('/\D+/', '', $ident);
        try {
            $rows = pdvDbAll($conn,
                "SELECT * FROM usuarios WHERE REPLACE(REPLACE(REPLACE(cpf,'.',''),'-',''),' ','') = ? ORDER BY (COALESCE(situacao,1) = 1) DESC, idUsuarios ASC LIMIT 10",
                [$cpf]);
        } catch (Throwable $e) {
            error_log('[Painel Master][pdv_login] usuarios por cpf: ' . $e->getMessage());
            // Base migrada sem a coluna cpf: orienta ID/e-mail em
            // vez de recusar como se o operador nao existisse.
            $semColuna = stripos($e->getMessage(), 'cpf') !== false
                && (stripos($e->getMessage(), 'unknown column') !== false
                    || stripos($e->getMessage(), 'doesn') !== false);
            return [null, $semColuna ? 'cpf_sem_coluna' : 'identidade_banco_erro',
                '', false, null, $detalhe, []];
        }
    } elseif (preg_match('/^\D*0*(\d{1,10})\D*$/', $identLimpo, $mm)) {
        $detalhe['ident_tipo'] = 'id';
        try {
            $rows = pdvDbAll($conn, "SELECT * FROM usuarios WHERE idUsuarios = ? LIMIT 1", [(int)$mm[1]]);
        } catch (Throwable $e) {
            error_log('[Painel Master][pdv_login] usuarios por id: ' . $e->getMessage());
            return [null, 'identidade_banco_erro', '', false, null, $detalhe, []];
        }
    } else {
        return [null, 'identificador_formato_invalido', '', false, null, $detalhe, []];
    }
    $detalhe['registros'] = count($rows);
    if ($soResolver) {
        // Login do caixa (v1.6.35): a senha conferida e SO a do
        // operador — aqui so resolve o identificador p/ as linhas
        // candidatas, sem gastar bcrypt na senha da base nem
        // gerar diagnostico de hash da base (confundia a causa).
        if (!$rows) {
            return [null, $detalhe['ident_tipo'] === 'email' ? 'email_nao_encontrado' : 'usuario_nao_encontrado',
                '', false, null, $detalhe, []];
        }
        return [null, 'identidade_resolvida', '', false, $rows[0], $detalhe, $rows];
    }
    if (!$rows) {
        return [null, $detalhe['ident_tipo'] === 'email' ? 'email_nao_encontrado' : 'usuario_nao_encontrado',
            '', false, null, $detalhe, []];
    }
    // Candidatas: aparada (login nativo apara), como digitada
    // (cadastro grava sem aparar), e variantes de codificacao p/
    // senha com acento gravada em base antiga (latin1/windows-1252)
    // ou normalizacao unicode diferente do teclado. E a MESMA
    // senha digitada; so muda a representacao em bytes.
    $candidatas = [];
    $addCand = function (string $valor, string $rotulo) use (&$candidatas) {
        if ($valor !== '' && !isset($candidatas[$valor])) $candidatas[$valor] = $rotulo;
    };
    $addCand($senha, 'aparada');
    $addCand($senhaBruta, 'como_digitada');
    if ($detalhe['nao_ascii']) {
        $addCand(mb_convert_encoding($senha, 'ISO-8859-1', 'UTF-8'), 'latin1');
        $addCand(mb_convert_encoding($senha, 'Windows-1252', 'UTF-8'), 'windows1252');
        if (class_exists('Normalizer')) {
            $addCand((string)Normalizer::normalize($senha, Normalizer::FORM_C), 'nfc');
            $addCand((string)Normalizer::normalize($senha, Normalizer::FORM_D), 'nfd');
        }
    }
    $inativoQueConfere = null; $formatoInativo = ''; $legadoInativo = false;
    $primeiro = $rows[0]; $formatoPrimeiro = ''; $legadoPrimeiro = false;
    foreach ($rows as $i => $row) {
        $hash = trim((string)($row['senha'] ?? ''));
        $formato = 'desconhecido'; $confere = false; $legado = false; $variante = '';
        if ($hash === '') {
            $formato = 'vazio';
        } elseif (preg_match('/^\$(2[ayb]|argon2)/', $hash)) {
            $formato = str_starts_with($hash, '$argon2') ? 'argon2' : 'bcrypt';
            // bcrypt valido tem 60 caracteres: menos que isso e hash
            // truncado (coluna curta/importacao) e NUNCA confere —
            // diagnostico proprio, orientando redefinir a senha.
            if ($formato === 'bcrypt' && strlen($hash) !== 60) $formato = 'bcrypt_truncado';
            foreach ($candidatas as $cand => $rotulo) {
                if (password_verify($cand, $hash)) { $confere = true; $variante = $rotulo; break; }
            }
        } elseif (preg_match('/^[a-f0-9]{32}$/i', $hash)) {
            $formato = 'md5_legado'; $legado = true;
            foreach ($candidatas as $cand => $rotulo) if (hash_equals(strtolower($hash), md5($cand))) { $confere = true; $variante = $rotulo; break; }
        } elseif (preg_match('/^[a-f0-9]{40}$/i', $hash)) {
            $formato = 'sha1_legado'; $legado = true;
            foreach ($candidatas as $cand => $rotulo) if (hash_equals(strtolower($hash), sha1($cand))) { $confere = true; $variante = $rotulo; break; }
        } elseif (preg_match('/^[a-f0-9]{64}$/i', $hash)) {
            $formato = 'sha256_legado'; $legado = true;
            foreach ($candidatas as $cand => $rotulo) if (hash_equals(strtolower($hash), hash('sha256', $cand))) { $confere = true; $variante = $rotulo; break; }
        } else {
            $formato = 'texto_legado'; $legado = true;
            foreach ($candidatas as $cand => $rotulo) if (hash_equals($hash, $cand)) { $confere = true; $variante = $rotulo; break; }
        }
        if ($i === 0) {
            $formatoPrimeiro = $formato; $legadoPrimeiro = $legado;
            $detalhe['hash_comprimento'] = strlen($hash);
        }
        if (!$confere) continue;
        $detalhe['variante'] = $variante;
        $detalhe['hash_comprimento'] = strlen($hash);
        if ((int)($row['situacao'] ?? 1) === 1) {
            return [$row, 'ok', $formato, $legado, $row, $detalhe, $rows];
        }
        if ($inativoQueConfere === null) {
            $inativoQueConfere = $row; $formatoInativo = $formato; $legadoInativo = $legado;
        }
    }
    // Tempo parecido com o caminho que confere.
    password_verify($senha, '$2y$12$as5wptyRExe36.CMu5o7vODVOzM1KVZ.PLep3qTOd6G.AFhrLAu5u');
    if ($inativoQueConfere !== null) {
        return [null, 'usuario_inativo', $formatoInativo, $legadoInativo, $inativoQueConfere, $detalhe, $rows];
    }
    $motivo = $formatoPrimeiro === 'bcrypt_truncado' ? 'hash_truncado' : 'senha_nao_confere';
    return [null, $motivo, $formatoPrimeiro, $legadoPrimeiro, $primeiro, $detalhe, $rows];
}

/** Grupo do usuário, tolerando nome de coluna de base migrada. */
function baseUsuarioGrupoId(array $row): int {
    foreach (['permissoes_id', 'idPermissao', 'permissao_id', 'permissoesId'] as $k) {
        if (isset($row[$k]) && (int)$row[$k] > 0) return (int)$row[$k];
    }
    return 0;
}

/** Permissões do grupo: serializado (MapOS) ou JSON (base migrada). */
function basePermissoesDecodificar($raw): array {
    if (is_array($raw)) return $raw;
    $raw = trim((string)($raw ?? ''));
    if ($raw === '') return [];
    $perms = @unserialize($raw, ['allowed_classes' => false]);
    if (is_array($perms)) return $perms;
    $perms = json_decode($raw, true);
    return is_array($perms) ? $perms : [];
}

function baseGrupoDoUsuario(mysqli|PmBaseDb $conn, array $row): ?array {
    $gid = baseUsuarioGrupoId($row);
    if ($gid <= 0) return null;
    try {
        // SELECT *: base migrada pode não ter situacao/nome.
        return pdvDbOne($conn, "SELECT * FROM permissoes WHERE idPermissao = ? LIMIT 1", [$gid]);
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * Admin da base passa sempre, sem depender de código de grupo:
 * usuário id 1, grupo id 1, grupo com cSistema ou grupo chamado
 * Administrador/Admin. (Bug 1.8.0m: admin barrado no Financeiro.)
 */
function baseUsuarioEhAdmin(mysqli|PmBaseDb $conn, array $row): bool {
    if ((int)($row['idUsuarios'] ?? $row['id'] ?? 0) === 1) return true;
    if (baseUsuarioGrupoId($row) === 1) return true;
    $grupo = baseGrupoDoUsuario($conn, $row);
    if (!$grupo) return false;
    $perms = basePermissoesDecodificar($grupo['permissoes'] ?? '');
    if (!empty($perms['cSistema'])) return true;
    $nome = mb_strtolower(trim((string)($grupo['nome'] ?? '')));
    return in_array($nome, ['administrador', 'administradores', 'admin'], true);
}

/**
 * Usuário da base por id, tolerando base migrada sem `situacao`
 * (sem a coluna = ativo; situacao explicitamente 0 = inativo).
 */
function baseUsuarioPorId(mysqli|PmBaseDb $conn, int $usuarioId): ?array {
    if ($usuarioId <= 0) return null;
    try {
        $row = pdvDbOne($conn, "SELECT * FROM usuarios WHERE idUsuarios = ? LIMIT 1", [$usuarioId]);
    } catch (Throwable $e) {
        return null;
    }
    if (!$row) return null;
    if (array_key_exists('situacao', $row) && $row['situacao'] !== null
        && !in_array($row['situacao'], [1, '1', true, 'ativo', 'Ativo'], true)) {
        return null;
    }
    return $row;
}

/** Usuário tem o código de permissão ou é admin da base (sempre)? */
function pdvUsuarioTemPermissao(mysqli|PmBaseDb $conn, array $row, string $codigo): bool {
    if (baseUsuarioEhAdmin($conn, $row)) return true;
    $grupo = baseGrupoDoUsuario($conn, $row);
    if (!$grupo) return false;
    if (array_key_exists('situacao', $grupo) && $grupo['situacao'] !== null
        && !in_array($grupo['situacao'], [1, '1', true, 'ativo', 'Ativo'], true)) {
        return false;
    }
    $perms = basePermissoesDecodificar($grupo['permissoes'] ?? '');
    return !empty($perms[$codigo]);
}

/** Mínimo da senha de acesso do PDV (aviso na tela do admin). */
function pdvSenhaAcessoMinimo(): int { return 6; }

/**
 * Valida a NOVA senha de acesso do PDV definida pelo admin.
 * Retorna a senha aparada ou [null, mensagem]. Aparada porque o
 * login do caixa apara a senha digitada (mesma regra da base);
 * teto de 72 bytes é o limite do bcrypt (acima, truncaria em
 * silêncio e a senha "certa" nunca conferiria inteira).
 */
function pdvSenhaAcessoValidarNova(string $bruta, string $confirmacao): array {
    $senha = trim($bruta);
    if ($senha === '') return [null, 'Informe a nova senha de acesso do PDV.'];
    if (mb_strlen($senha) < pdvSenhaAcessoMinimo()) {
        return [null, 'A senha de acesso do PDV precisa de pelo menos '
            . pdvSenhaAcessoMinimo() . ' caracteres.'];
    }
    if (strlen($senha) > 72) {
        return [null, 'A senha de acesso do PDV pode ter no máximo 72 caracteres simples (limite do hash).'];
    }
    if (!hash_equals($senha, trim($confirmacao))) {
        return [null, 'A confirmação não confere com a nova senha de acesso do PDV. Digite as duas iguais.'];
    }
    return [$senha, null];
}

/**
 * Confere a senha digitada contra a SENHA DE ACESSO DO PDV dos
 * operadores candidatos (linhas do identificador já resolvidas por
 * pdvValidarCredencialUsuario). Só operador ATIVO entra; duplicado
 * com o mesmo e-mail/CPF: tenta todas as linhas ativas. Sem senha
 * definida p/ ninguém, gasta um password_verify de fachada (tempo
 * parecido) e devolve null — a recusa não vaza se existe senha.
 */
function pdvSenhaAcessoConferir(mysqli|PmBaseDb $conn, string $p, array $rows, string $senhaBruta): array {
    // Retorna [linha|null, temSenhaDefinida] (v1.6.47: login do caixa
    // é SÓ pela senha do operador; sem senha definida a tela orienta
    // o admin a definir no cadastro de operadores).
    $senha = trim($senhaBruta);
    if ($senha === '' || !$rows) return [null, false, false];
    $ids = [];
    foreach ($rows as $row) {
        if ((int)($row['situacao'] ?? 1) === 1 && (int)($row['idUsuarios'] ?? 0) > 0) {
            $ids[(int)$row['idUsuarios']] = $row;
        }
    }
    if (!$ids) return [null, false, false];
    $hashes = [];
    try {
        foreach (pdvDbAll($conn, "SELECT usuario_id, senha_hash FROM `{$p}pdv_operador_senhas`
            WHERE usuario_id IN (" . implode(',', array_map('intval', array_keys($ids))) . ")") as $r) {
            $hashes[(int)$r['usuario_id']] = trim((string)($r['senha_hash'] ?? ''));
        }
    } catch (Throwable $e) {
        // Erro de banco NÃO é "senha não definida" (v1.6.42): mascarar
        // permissão/tabela inacessível como primeiro acesso fazia o
        // admin redefinir a senha à toa e o login seguir falhando.
        error_log('[Painel Master][pdv_login] erro ao ler senhas de operador: ' . $e->getMessage());
        return [null, false, true];
    }
    $conferiu = false;
    foreach ($ids as $id => $row) {
        $hash = $hashes[$id] ?? '';
        if ($hash === '') continue;
        $conferiu = true;
        if (password_verify($senha, $hash)) return [$row, true, false];
    }
    if (!$conferiu) {
        password_verify($senha, '$2y$12$as5wptyRExe36.CMu5o7vODVOzM1KVZ.PLep3qTOd6G.AFhrLAu5u');
    }
    return [null, $conferiu, false];
}

/**
 * Limite de tentativas do login do caixa (PDV v1.6.35) — PROPRIO
 * do PDV, no Core, tabela app_pdv_login_tentativas da base.
 * Por que nao o Limite_login nativo: escopos sao fixos na base
 * (arquivo nativo, modulo nao edita) e o escopo 'usuario' e o
 * MESMO do login do sistema — a chave de IP somava caixa + sistema
 * + loja inteira (NAT), sucesso nao limpava o IP, 5 falhas por
 * identificador (ID e e-mail em chaves diferentes) com backoff ate
 * 1h: testar o login bloqueava o teste e podia travar o sistema.
 * Numeros: operador 10 falhas/15min (erra Caps/autofill/teste sem
 * travar; chute online fica em ~10 + 1 a cada pausa), IP 100/15min
 * (loja com varios caixas no mesmo IP nao se pune; spray de fora
 * para), pausa 60s dobrando com teto de 300s (nunca 1h). So conta
 * senha que nao confere e identificador desconhecido: erro de
 * configuracao (sem senha definida, inativo, sem permissao, banco)
 * NAO conta — contar travava justamente a instalacao/teste.
 * Sucesso zera o operador; admin definir/remover a senha tambem
 * zera (saida manual do bloqueio). IP nao zera no sucesso (conta
 * valida nao libera spray contra outras), mas decai na janela.
 * Chave = HMAC-SHA256 com segredo guardado no Painel: tabela nao
 * guarda identificador nem IP puros. Falha do limite = fail-open
 * logado (caixa nao para; a senha continua conferida com bcrypt).
 */
function pdvLoginLimiteConfig(): array {
    return ['operador' => 10, 'ip' => 100, 'janela_segundos' => 900,
        'pausa_inicial_segundos' => 60, 'pausa_maxima_segundos' => 300];
}
function pdvLoginLimiteDuracao(int $falhas, int $limite): int {
    $cfg = pdvLoginLimiteConfig();
    if ($falhas < $limite) return 0;
    $expoente = min($falhas - $limite, 10);
    return (int)min($cfg['pausa_inicial_segundos'] * (2 ** $expoente),
        $cfg['pausa_maxima_segundos']);
}
function pdvLoginLimiteSegredo(LocalDbAdapter $db): string {
    try {
        $segredo = trim(getSetting($db, 'pdv_login_limite_segredo', ''));
        if (strlen($segredo) < 32) {
            $segredo = bin2hex(random_bytes(32));
            setSetting($db, 'pdv_login_limite_segredo', $segredo);
        }
        return $segredo;
    } catch (Throwable $e) {
        error_log('[Painel Master][pdv_login] segredo do limite: ' . $e->getMessage());
        return 'pdv-login-limite-sem-segredo';
    }
}
/** Chaves do limite: operador(es) ativo(s) resolvido(s) ou o
 *  identificador desconhecido (hash), sempre + IP (hash). */
function pdvLoginLimiteChaves(LocalDbAdapter $db, int $instId, array $rows, string $ident, string $ip): array {
    $cfg = pdvLoginLimiteConfig();
    $segredo = pdvLoginLimiteSegredo($db);
    $hash = fn(string $tipo, string $valor): string =>
        hash_hmac('sha256', $tipo . '|' . $instId . '|' . $valor, $segredo);
    $chaves = [];
    $ativos = [];
    foreach ($rows as $row) {
        if ((int)($row['situacao'] ?? 1) === 1 && (int)($row['idUsuarios'] ?? 0) > 0) {
            $ativos[(int)$row['idUsuarios']] = true;
        }
    }
    if ($ativos) {
        foreach (array_keys($ativos) as $id) {
            $chaves[] = ['tipo' => 'operador', 'chave' => $hash('operador', (string)$id),
                'limite' => $cfg['operador'], 'operador_id' => $id];
        }
    } elseif (!$rows) {
        $chaves[] = ['tipo' => 'identificador',
            'chave' => $hash('identificador', mb_strtolower(trim($ident))),
            'limite' => $cfg['operador'], 'operador_id' => 0];
    }
    if ($ip !== '') {
        $chaves[] = ['tipo' => 'ip', 'chave' => $hash('ip', $ip),
            'limite' => $cfg['ip'], 'operador_id' => 0];
    }
    return $chaves;
}
/** [segundos restantes, tipo] do bloqueio vigente; [0,''] livre. */
function pdvLoginLimiteBloqueio(mysqli|PmBaseDb $conn, string $p, array $chaves): array {
    if (!$chaves) return [0, ''];
    try {
        $hashes = array_map(fn($c) => $c['chave'], $chaves);
        $linhas = pdvDbAll($conn, "SELECT chave_hash, bloqueado_ate FROM `{$p}pdv_login_tentativas`
            WHERE chave_hash IN (" . implode(',', array_fill(0, count($hashes), '?')) . ")",
            $hashes);
        $porHash = [];
        foreach ($linhas as $l) $porHash[(string)$l['chave_hash']] = $l['bloqueado_ate'];
        $restante = 0; $tipo = '';
        foreach ($chaves as $c) {
            $ate = $porHash[$c['chave']] ?? null;
            if ($ate === null) continue;
            $seg = strtotime((string)$ate) - time();
            if ($seg > $restante) { $restante = $seg; $tipo = $c['tipo']; }
        }
        return [max(0, $restante), $tipo];
    } catch (Throwable $e) {
        error_log('[Painel Master][pdv_login] limite (leitura): ' . $e->getMessage());
        return [0, ''];
    }
}
/** Registra a falha nas chaves; devolve [restantes do operador
 *  (null se nao houver chave de operador), pausa gerada em s]. */
function pdvLoginLimiteRegistrarFalha(mysqli|PmBaseDb $conn, string $p, array $chaves): array {
    $cfg = pdvLoginLimiteConfig();
    $restantes = null; $pausa = 0;
    try {
        foreach ($chaves as $c) {
            pdvDbExec($conn, "INSERT INTO `{$p}pdv_login_tentativas`
                (chave_hash, tipo, falhas, bloqueado_ate, ultima_falha)
                VALUES (?, ?, 1, NULL, NOW())
                ON DUPLICATE KEY UPDATE
                  falhas = IF(ultima_falha < DATE_SUB(NOW(), INTERVAL ? SECOND)
                      AND (bloqueado_ate IS NULL OR bloqueado_ate < NOW()), 1, falhas + 1),
                  ultima_falha = NOW()",
                [$c['chave'], $c['tipo'], $cfg['janela_segundos']]);
            $linha = pdvDbOne($conn, "SELECT falhas FROM `{$p}pdv_login_tentativas`
                WHERE chave_hash = ?", [$c['chave']]);
            $falhas = (int)($linha['falhas'] ?? 1);
            $duracao = pdvLoginLimiteDuracao($falhas, (int)$c['limite']);
            if ($duracao > 0) {
                pdvDbExec($conn, "UPDATE `{$p}pdv_login_tentativas`
                    SET bloqueado_ate = DATE_ADD(NOW(), INTERVAL ? SECOND)
                    WHERE chave_hash = ?", [$duracao, $c['chave']]);
                $pausa = max($pausa, $duracao);
            }
            if ($c['tipo'] !== 'ip') {
                $r = max(0, (int)$c['limite'] - $falhas);
                $restantes = $restantes === null ? $r : min($restantes, $r);
            }
        }
        pdvDbExec($conn, "DELETE FROM `{$p}pdv_login_tentativas`
            WHERE ultima_falha < DATE_SUB(NOW(), INTERVAL 1 DAY)
              AND (bloqueado_ate IS NULL OR bloqueado_ate < NOW())");
    } catch (Throwable $e) {
        error_log('[Painel Master][pdv_login] limite (falha): ' . $e->getMessage());
    }
    return [$restantes, $pausa];
}
/** Zera as chaves de operador/identificador (sucesso ou acao do
 *  admin ao definir/remover a senha). IP fica: decai na janela. */
function pdvLoginLimiteZerar(mysqli|PmBaseDb $conn, string $p, array $chaves): void {
    try {
        foreach ($chaves as $c) {
            if ($c['tipo'] === 'ip') continue;
            pdvDbExec($conn, "DELETE FROM `{$p}pdv_login_tentativas` WHERE chave_hash = ?",
                [$c['chave']]);
        }
    } catch (Throwable $e) {
        error_log('[Painel Master][pdv_login] limite (zerar): ' . $e->getMessage());
    }
}

/**
 * Operadores do PDV p/ a Retaguarda/central (só admin): usuários
 * ativos com pmPdvCaixa e/ou pmPdvAdmin (+ admin da base), com o
 * estado da senha de acesso (tem/não tem, definida em/por quem,
 * último uso) — NUNCA o hash nem a senha.
 */
function pdvOperadoresListar(mysqli|PmBaseDb $conn, string $p): array {
    $senhas = [];
    try {
        foreach (pdvDbAll($conn, "SELECT s.usuario_id, s.definida_em, s.ultimo_uso_em,
                u.nome AS definida_por_nome
            FROM `{$p}pdv_operador_senhas` s
            LEFT JOIN usuarios u ON u.idUsuarios = s.definida_por") as $r) {
            $senhas[(int)$r['usuario_id']] = $r;
        }
    } catch (Throwable $e) { /* sem tabela ainda: ninguém tem senha */ }
    $operadores = [];
    $rows = pdvDbAll($conn, "SELECT idUsuarios, nome, email, permissoes_id, situacao
        FROM usuarios WHERE COALESCE(situacao,1) = 1 ORDER BY nome, idUsuarios LIMIT 500");
    foreach ($rows as $row) {
        $caixa = pdvUsuarioTemPermissao($conn, $row, 'pmPdvCaixa');
        $admin = pdvUsuarioTemPermissao($conn, $row, 'pmPdvAdmin');
        if (!$caixa && !$admin) continue;
        $id = (int)$row['idUsuarios'];
        $s = $senhas[$id] ?? null;
        $operadores[] = [
            'id' => $id, 'nome' => (string)($row['nome'] ?? ''),
            'email' => (string)($row['email'] ?? ''),
            'pdv_caixa' => $caixa, 'pdv_admin' => $admin,
            'tem_senha_pdv' => $s !== null,
            // Rótulo pronto p/ central (labelTemplate sem condicional).
            'senha_pdv_rotulo' => $s !== null ? 'senha do PDV definida' : 'sem senha do PDV',
            'senha_definida_em' => $s['definida_em'] ?? null,
            'senha_definida_por_nome' => $s['definida_por_nome'] ?? null,
            'senha_ultimo_uso_em' => $s['ultimo_uso_em'] ?? null,
        ];
    }
    return $operadores;
}
