<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: entregas
 * Entregas e Delivery (entregas, entregadores, pagamentos, API).
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */


/* =====================================================================
 * Entregas e Delivery via Painel (backend das rotas entregas/*) —
 * módulo mapos-entregas v1.1.0. Entregadores (próprios ou externos
 * Uber/99/iFood/outro, solicitados pela loja ou pelo cliente), fila
 * de entregas, retiradas na loja ou coletas (motoboy busca no
 * endereço informado e leva ao destino: loja/fornecedor/cliente/
 * outro) (venda/OS/PDV/pedido/compra/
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
 * Externo (Uber/99/iFood/outro): mínimo é o app + o valor da
 * corrida (taxa da entrega/coleta); nome/telefone/placa/código
 * da corrida/solicitado_por são opcionais (nome padrão = app).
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

/** Desenvolvedor exibido no app do entregador (config + APK). */
const ENTREGAS_DESENVOLVEDOR = 'Edgar Meireles';
/** Par do APK Signing Block com a loja (multi-canal): 'PMLJ'. */
const ENTREGAS_APK_ID_LOJA = 0x504d4c4a;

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
      `coleta_destino_tipo` VARCHAR(16) NOT NULL DEFAULT '',
      `coleta_destino_nome` VARCHAR(190) NOT NULL DEFAULT '',
      `coleta_destino_endereco` VARCHAR(500) NOT NULL DEFAULT '',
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
    // APK do entregador (1.8.3m): documentos do cadastro, chat
    // (central/cliente), ocorrências e eventos idempotentes do app.
    // Contrato: docs/APP-ENTREGADOR.md.
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}entregas_documentos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `entregador_id` INT UNSIGNED NOT NULL, `tipo` VARCHAR(40) NOT NULL,
      `mime` VARCHAR(40) NOT NULL DEFAULT 'image/jpeg',
      `foto_base64` MEDIUMTEXT NOT NULL, `bytes` INT NOT NULL DEFAULT 0,
      `hash` VARCHAR(64) NOT NULL DEFAULT '',
      `validade` DATE NULL, `situacao` VARCHAR(16) NOT NULL DEFAULT 'pendente',
      `motivo` VARCHAR(500) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_ent_docs` (`entregador_id`,`tipo`,`id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}entregas_mensagens` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `entregador_id` INT UNSIGNED NOT NULL, `entrega_id` INT UNSIGNED NULL,
      `canal` VARCHAR(16) NOT NULL DEFAULT 'central',
      `autor` VARCHAR(16) NOT NULL DEFAULT 'entregador',
      `texto` VARCHAR(1000) NOT NULL, `lida_em` DATETIME NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `idx_ent_msg` (`entregador_id`,`canal`,`id`),
      KEY `idx_ent_msg_entrega` (`entrega_id`,`id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}entregas_ocorrencias` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `entregador_id` INT UNSIGNED NOT NULL, `entrega_id` INT UNSIGNED NULL,
      `tipo` VARCHAR(40) NOT NULL, `texto` VARCHAR(1000) NOT NULL DEFAULT '',
      `mime` VARCHAR(40) NOT NULL DEFAULT '', `foto_base64` MEDIUMTEXT NULL,
      `bytes` INT NOT NULL DEFAULT 0,
      `latitude` DECIMAL(10,7) NULL, `longitude` DECIMAL(10,7) NULL,
      `situacao` VARCHAR(16) NOT NULL DEFAULT 'aberta',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `idx_ent_ocorr` (`entregador_id`,`id`),
      KEY `idx_ent_ocorr_entrega` (`entrega_id`,`id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}entregas_eventos_app` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `event_id` VARCHAR(64) NOT NULL,
      `entregador_id` INT UNSIGNED NOT NULL, `entrega_id` INT UNSIGNED NOT NULL,
      `evento` VARCHAR(40) NOT NULL, `detalhe` VARCHAR(500) NOT NULL DEFAULT '',
      `latitude` DECIMAL(10,7) NULL, `longitude` DECIMAL(10,7) NULL,
      `ocorrido_em` DATETIME NOT NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_ent_evento_app` (`event_id`),
      KEY `idx_ent_evento_entrega` (`entrega_id`,`id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Rota sugerida (vizinho mais próximo): sugestão pendente por
    // entregador/dia; aceitar grava rota_ordem, recusar mantém a dele.
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}entregas_rota_sugestoes` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `entregador_id` INT UNSIGNED NOT NULL, `rota_data` DATE NOT NULL,
      `ids_json` TEXT NOT NULL, `origem_tipo` VARCHAR(16) NOT NULL DEFAULT '',
      `origem_lat` DECIMAL(10,7) NULL, `origem_lon` DECIMAL(10,7) NULL,
      `distancia_total_km` DECIMAL(10,2) NULL,
      `sem_coordenada_json` TEXT NULL,
      `status` VARCHAR(16) NOT NULL DEFAULT 'pendente',
      `criado_por_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `decidido_em` DATETIME NULL, `decidido_por` VARCHAR(160) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `idx_ent_rota_sug` (`entregador_id`,`rota_data`,`status`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Vale do entregador: adiantamento usando o dinheiro que já está
    // com ele (recebido das entregas sem acerto + troco confirmado).
    // detalhes_json aloca o valor por entrega (FIFO): o acerto
    // desconta o vale do esperado e o pagamento abate do a pagar —
    // sem contar o mesmo dinheiro duas vezes.
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}entregas_vales` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `uuid` VARCHAR(64) NULL, `codigo` VARCHAR(20) NOT NULL DEFAULT '',
      `entregador_id` INT UNSIGNED NOT NULL,
      `entregador_nome` VARCHAR(160) NOT NULL DEFAULT '',
      `valor` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `detalhes_json` TEXT NULL,
      `status` VARCHAR(16) NOT NULL DEFAULT 'aberto',
      `pagamento_id` INT UNSIGNED NULL,
      `solicitado_valor` DECIMAL(12,2) NULL,
      `mensagem_id` INT UNSIGNED NULL,
      `gerado_em` DATETIME NULL, `gerado_por` VARCHAR(160) NOT NULL DEFAULT '',
      `aceito_em` DATETIME NULL, `recusado_em` DATETIME NULL,
      `recusa_motivo` VARCHAR(500) NOT NULL DEFAULT '',
      `lancamento_id` INT UNSIGNED NULL,
      `financeiro_status` VARCHAR(24) NOT NULL DEFAULT 'pendente',
      `observacoes` VARCHAR(500) NOT NULL DEFAULT '',
      `forma_pagamento` VARCHAR(16) NOT NULL DEFAULT 'dinheiro',
      `pix_chave` VARCHAR(190) NOT NULL DEFAULT '',
      `pix_titular` VARCHAR(160) NOT NULL DEFAULT '',
      `resposta_texto` VARCHAR(1000) NOT NULL DEFAULT '',
      `respondido_por` VARCHAR(160) NOT NULL DEFAULT '',
      `respondido_em` DATETIME NULL,
      `usuarios_id` INT NULL, `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `abatido_em` DATETIME NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_ent_vale_uuid` (`uuid`),
      KEY `idx_ent_vale_entregador` (`entregador_id`,`status`))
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
            'ultima_posicao_em' => 'DATETIME NULL',
            // APK do entregador (1.8.3m): cadastro pelo app. Quem já
            // existia (criado pelo admin) nasce 'aprovado'; cadastro
            // pelo app entra 'pendente' e não recebe corrida.
            'cpf' => "VARCHAR(14) NOT NULL DEFAULT ''",
            'data_nascimento' => 'DATE NULL',
            'email' => "VARCHAR(190) NOT NULL DEFAULT ''",
            'endereco' => "VARCHAR(500) NOT NULL DEFAULT ''",
            'situacao_cadastro' => "VARCHAR(16) NOT NULL DEFAULT 'aprovado'",
            'motivo_recusa' => "VARCHAR(500) NOT NULL DEFAULT ''",
            'online' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'online_em' => 'DATETIME NULL',
            'veiculo_modelo' => "VARCHAR(80) NOT NULL DEFAULT ''",
            'veiculo_cor' => "VARCHAR(40) NOT NULL DEFAULT ''",
            'veiculo_ano' => 'INT NULL',
            'pix_tipo' => "VARCHAR(20) NOT NULL DEFAULT ''",
            'pix_titular' => "VARCHAR(160) NOT NULL DEFAULT ''",
            'pix_documento' => "VARCHAR(20) NOT NULL DEFAULT ''",
            'recuperacao_solicitada_em' => 'DATETIME NULL',
            'excluido_em' => 'DATETIME NULL',
            // 1.8.11m: código de acesso próprio do entregador (só o
            // hash fica; o código aparece uma vez, ao gerar) e
            // vínculo opcional com usuário do sistema (usuarios).
            // Usuário vinculado desativado revoga o acesso ao app.
            'usuario_id' => 'INT NULL',
            'codigo_acesso_hash' => "VARCHAR(64) NOT NULL DEFAULT ''",
            'codigo_acesso_gerado_em' => 'DATETIME NULL',
            // Maquininha de cartão que está com o entregador.
            'maquininha_codigo' => "VARCHAR(60) NOT NULL DEFAULT ''",
            'maquininha_empresa' => "VARCHAR(120) NOT NULL DEFAULT ''",
            // 1.8.28m: entrega atual/próxima selecionada pelo
            // entregador na rota (ele pode trocar manualmente).
            'entrega_atual_id' => 'INT UNSIGNED NULL',
            'entrega_atual_em' => 'DATETIME NULL'],
        "{$p}entregas_entregas" => [
            'modalidade' => "VARCHAR(16) NOT NULL DEFAULT 'entrega'",
            // Coleta: destino p/ onde o motoboy leva o que buscou
            // (loja|fornecedor|cliente|outro); vazio fora da coleta.
            'coleta_destino_tipo' => "VARCHAR(16) NOT NULL DEFAULT ''",
            'coleta_destino_nome' => "VARCHAR(190) NOT NULL DEFAULT ''",
            'coleta_destino_endereco' => "VARCHAR(500) NOT NULL DEFAULT ''",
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
            'nova_atribuicao_em' => 'DATETIME NULL',
            // APK do entregador (1.8.3m): oferta com prazo e etapa
            // fina da corrida (na_coleta/coletada/em_rota/no_destino/
            // devolvendo/devolvida) sobre o status existente.
            'oferta_expira_em' => 'DATETIME NULL',
            'etapa_app' => "VARCHAR(24) NOT NULL DEFAULT ''",
            // Troco a levar: definido antes de sair (troco_para -
            // valor_a_receber ou valor direto); sair exige o
            // entregador confirmar que saiu com ele (data/hora).
            'troco_a_levar' => 'DECIMAL(12,2) NOT NULL DEFAULT 0',
            'troco_confirmado_em' => 'DATETIME NULL',
            'troco_confirmado_valor' => 'DECIMAL(12,2) NULL',
            'troco_confirmado_por' => "VARCHAR(160) NOT NULL DEFAULT ''",
            // Ordem da sugestão pendente (0 = sem sugestão); ao
            // aceitar vira rota_ordem e volta a 0.
            'rota_sugerida_ordem' => 'INT NOT NULL DEFAULT 0',
            // Aviso ao cliente só quando a entrega é a próxima da
            // fila do entregador (uma vez; status do envio).
            'cliente_avisado_proxima_em' => 'DATETIME NULL',
            'cliente_aviso_status' => "VARCHAR(24) NOT NULL DEFAULT ''"],
        // 1.8.11m: pagamento do entregador por km/fixo/percentual,
        // regra por entregador e snapshot do cálculo no item;
        // conferência do recebido pode ser desligada na config.
        "{$p}entregas_tarifas" => [
            'entregador_id' => 'INT UNSIGNED NULL',
            'tipo_calculo' => "VARCHAR(16) NOT NULL DEFAULT 'fixo'",
            'valor_minimo' => 'DECIMAL(12,2) NOT NULL DEFAULT 0'],
        "{$p}entregas_pagamentos_itens" => [
            'tipo_calculo' => "VARCHAR(16) NOT NULL DEFAULT 'fixo'",
            'base_calculo' => 'DECIMAL(12,2) NULL',
            'valor_unitario' => 'DECIMAL(12,2) NULL'],
        "{$p}entregas_acertos" => [
            'conferido' => 'TINYINT(1) NOT NULL DEFAULT 1',
            // Vale já com o entregador descontado do esperado.
            'vales_total' => 'DECIMAL(12,2) NOT NULL DEFAULT 0'],
        "{$p}entregas_pagamentos" => [
            // Pagamento em dinheiro abatendo vale/saldo em mãos:
            // liquido = total - vale_abatido (o que sai do caixa).
            'vale_abatido' => 'DECIMAL(12,2) NOT NULL DEFAULT 0',
            'liquido_dinheiro' => 'DECIMAL(12,2) NULL'],
        // Alerta p/ entregador (tela de pedido/Entregas -> app):
        // reaproveita entregas_mensagens com tipo/status/resposta.
        "{$p}entregas_vales" => [
            // Vale por Pix (além do dinheiro em mãos) + resposta do
            // Financeiro à solicitação (aprovar/recusar/responder).
            'forma_pagamento' => "VARCHAR(16) NOT NULL DEFAULT 'dinheiro'",
            'pix_chave' => "VARCHAR(190) NOT NULL DEFAULT ''",
            'pix_titular' => "VARCHAR(160) NOT NULL DEFAULT ''",
            'resposta_texto' => "VARCHAR(1000) NOT NULL DEFAULT ''",
            'respondido_por' => "VARCHAR(160) NOT NULL DEFAULT ''",
            'respondido_em' => 'DATETIME NULL'],
        "{$p}entregas_mensagens" => [
            'tipo' => "VARCHAR(16) NOT NULL DEFAULT 'mensagem'",
            'pedido_id' => 'INT UNSIGNED NULL',
            'origem_tipo' => "VARCHAR(24) NOT NULL DEFAULT ''",
            'origem_ref' => "VARCHAR(80) NOT NULL DEFAULT ''",
            'enviado_por_id' => 'INT NULL',
            'enviado_por_nome' => "VARCHAR(120) NOT NULL DEFAULT ''",
            'status' => "VARCHAR(16) NOT NULL DEFAULT 'enviado'",
            'resposta_texto' => "VARCHAR(1000) NOT NULL DEFAULT ''",
            'respondido_em' => 'DATETIME NULL'],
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
        // Assinatura desenhada na finalização: ligada por padrão
        // (como era); desligada, o campo some no APK/app web/central.
        'assinatura_ativa' => true,
        'taxa_padrao' => 0, 'taxas_por_bairro' => '', 'taxas_por_distancia' => '',
        'taxa_gratis_acima' => 0, 'prazo_padrao_minutos' => 60, 'limite_lista' => 50,
        'endereco_loja' => '', 'app_navegacao_padrao' => 'google',
        'whatsapp_template_saiu' => 'Olá, {cliente}! Seu pedido {entrega} saiu para entrega com {entregador}. Previsão: {previsao}. Código de confirmação: {codigo}.',
        'whatsapp_template_entregue' => 'Olá, {cliente}! Seu pedido {entrega} foi entregue. Obrigado pela preferência!',
        'whatsapp_template_codigo' => 'Olá, {cliente}! O código de confirmação da sua entrega {entrega} é {codigo}. Informe ao entregador ao receber.',
        'whatsapp_template_retirada' => 'Olá, {cliente}! Seu pedido {entrega} está pronto para retirada. Código de confirmação: {codigo}.',
        // Cliente só é avisado quando a entrega dele é a próxima da
        // fila (rastreio ao vivo também só então); envio automático
        // pelo WhatsApp oficial das Integrações Externas, se ligado.
        'aviso_proxima_ativo' => true,
        'whatsapp_template_proxima' => 'Olá, {cliente}! Sua entrega {entrega} é a próxima da fila e já está a caminho com {entregador}. Acompanhe: {rastreio}',
        // Entrega saiu (a caminho/inserida pelo entregador): marca
        // "Saiu para entrega" no status da OS/venda vinculada.
        'marcar_saiu_origem' => true,
        'os_status_saiu' => 'Saiu para entrega',
        'venda_status_saiu' => 'Saiu para entrega',
        'gerar_lancamento_acerto' => true, 'forma_lancamento_taxa' => 'Dinheiro',
        'diferenca_vencimento_dias' => 7, 'crediario_registrar_uso' => false,
        'pagamento_forma_padrao' => 'Pix', 'pagamento_vencimento_dias' => 0,
        // Conferência do recebido (acerto): desligada, o acerto
        // fecha sem informar o dinheiro entregue e o pagamento do
        // entregador não cobra conferência pendente.
        'conferencia_recebido_ativa' => true,
        // Vale do entregador: desligado some pedido no app/mensagens
        // e geração no Financeiro (histórico fica).
        'vale_ativo' => true,
        'app_token_dias' => 30,
        'rastreio_tempo_real' => true, 'rastreio_intervalo_seg' => 20,
        'rastreio_alerta_seg' => 120, 'rastreio_historico_dias' => 30,
        'relatorios_ativos' => true,
        // APK do entregador (1.8.3m): marca/raios/tempos/documentos
        // vêm da config do módulo; estes são os padrões do Painel.
        'app_marca_nome' => '', 'app_cor_primaria' => '#FF6A00',
        'app_raio_coleta_m' => 150, 'app_tempo_oferta_seg' => 30,
        // Valor da entrega ao entregador: desligado por padrão.
        'app_mostrar_valor_entrega' => false,
        'app_versao_minima' => '1.0.0',
        'app_documentos_exigidos' => 'selfie,cnh,documento_moto',
        'app_formas_pagamento' => 'dinheiro,pix,cartao,sem_cobranca',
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
              'assinatura_ativa',
              'gerar_lancamento_acerto', 'crediario_registrar_uso', 'relatorios_ativos',
              'conferencia_recebido_ativa', 'vale_ativo', 'app_mostrar_valor_entrega',
              'aviso_proxima_ativo', 'marcar_saiu_origem',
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
              'whatsapp_template_proxima', 'os_status_saiu',
              'venda_status_saiu', 'forma_lancamento_taxa'] as $k) {
        $padrao[$k] = (string)$padrao[$k];
    }
    // APK do entregador: normaliza marca/cor/raio/tempo/versão/listas.
    $padrao['app_marca_nome'] = mb_substr(trim((string)$padrao['app_marca_nome']), 0, 120);
    $cor = strtoupper(trim((string)$padrao['app_cor_primaria']));
    $padrao['app_cor_primaria'] = preg_match('/^#[0-9A-F]{6}$/', $cor) ? $cor : '#FF6A00';
    $padrao['app_raio_coleta_m'] = max(10, min(5000, (int)$padrao['app_raio_coleta_m'] ?: 150));
    $padrao['app_tempo_oferta_seg'] = max(5, min(600, (int)$padrao['app_tempo_oferta_seg'] ?: 30));
    $versaoMin = trim((string)$padrao['app_versao_minima']);
    $padrao['app_versao_minima'] = preg_match('/^\d+(\.\d+){0,3}$/', $versaoMin) ? $versaoMin : '1.0.0';
    foreach (['app_documentos_exigidos', 'app_formas_pagamento'] as $k) {
        $lista = is_array($padrao[$k]) ? $padrao[$k]
            : preg_split('/[,;\s]+/', (string)$padrao[$k]);
        $padrao[$k] = implode(',', array_values(array_unique(array_filter(
            array_map(fn($v) => mb_strtolower(trim((string)$v)), $lista ?: [])))));
    }
    if ($padrao['app_documentos_exigidos'] === '') {
        $padrao['app_documentos_exigidos'] = 'selfie,cnh,documento_moto';
    }
    if ($padrao['app_formas_pagamento'] === '') {
        $padrao['app_formas_pagamento'] = 'dinheiro,pix,cartao,sem_cobranca';
    }
    // Saída da entrega é a empresa: endereço da loja vazio usa o
    // endereço do emitente da base (MapOS já tem); marca do app
    // vazia usa o nome da empresa. Preenchido manual fica.
    if (trim((string)$padrao['endereco_loja']) === ''
        || trim((string)$padrao['app_marca_nome']) === '') {
        $empresa = pmEmpresaBase($db, (int)($inst['id'] ?? 0));
        if (trim((string)$padrao['endereco_loja']) === '') {
            $padrao['endereco_loja'] = (string)$empresa['endereco'];
        }
        if (trim((string)$padrao['app_marca_nome']) === '') {
            $padrao['app_marca_nome'] = mb_substr((string)$empresa['nome'], 0, 120);
        }
    }
    return $padrao;
}

/** Dinheiro em centavos (inteiro) p/ os retornos novos do APK. */
function entregasCentavos($valor): int {
    return (int)round(((float)$valor) * 100);
}

/** Plataforma do externo normalizada (uber|99|ifood|outro) ou ''. */
function entregasPlataformaNormalizar($valor): string {
    $v = mb_strtolower(trim((string)($valor ?? '')));
    $v = strtr($v, [' ' => '', '-' => '', '_' => '']);
    return match ($v) {
        'uber', 'ubereats', 'uberflash', 'ubermoto' => 'uber',
        '99', '99food', '99entrega', '99moto' => '99',
        'ifood' => 'ifood',
        'outro', 'outra', 'externo' => 'outro',
        default => '',
    };
}

/** Rótulo do app do externo (nome padrão do cadastro mínimo). */
function entregasPlataformaRotulo(string $plataforma): string {
    return match (entregasPlataformaNormalizar($plataforma)) {
        'uber' => 'Uber', '99' => '99', 'ifood' => 'iFood',
        default => 'Outro',
    };
}

/**
 * Resumo curto da corrida p/ o externo (acessório interno, ex.:
 * conferir/colar no app se precisar — o fluxo normal só pede o
 * app e o valor). Só o necessário: tipo+código, retirar em,
 * entregar em, itens, cobrar/não cobrar, troco, código e obs.
 * Coleta: cliente_nome/telefone/endereço = quem entrega na
 * coleta; destino = coleta_destino_* (loja usa nome/endereço
 * informados quando o destino gravado está vazio).
 */
function entregasResumoExterno(array $e, string $lojaNome = '', string $lojaEndereco = ''): string {
    $modalidade = (string)($e['modalidade'] ?? 'entrega') ?: 'entrega';
    $ehColeta = $modalidade === 'coleta';
    $tipo = $ehColeta ? 'COLETA'
        : ($modalidade === 'retirada' ? 'RETIRADA' : 'ENTREGA');
    $codigo = trim((string)($e['codigo'] ?? ''));
    if ($codigo === '' && !empty($e['id'])) {
        $codigo = 'ENT-' . str_pad((string)(int)$e['id'], 6, '0', STR_PAD_LEFT);
    }
    $enderecoCliente = trim((string)($e['endereco_completo'] ?? ''));
    if ($enderecoCliente === '') {
        $partes = [];
        $rua = trim((string)($e['endereco'] ?? ''));
        if ($rua !== '') {
            $partes[] = $rua . (!empty($e['numero']) ? ', ' . $e['numero'] : '');
        }
        foreach (['complemento', 'bairro', 'cidade', 'cep'] as $k) {
            if (!empty($e[$k])) $partes[] = trim((string)$e[$k]);
        }
        $enderecoCliente = implode(' - ', $partes);
    }
    $referencia = trim((string)($e['referencia'] ?? ''));
    if ($referencia !== '' && !str_contains($enderecoCliente, $referencia)) {
        $enderecoCliente = trim($enderecoCliente
            . ($enderecoCliente !== '' ? ' - ' : '') . 'Ref: ' . $referencia);
    }
    $clienteNome = trim((string)($e['cliente_nome'] ?? ''));
    $clienteTel = trim((string)($e['cliente_telefone'] ?? $e['telefone'] ?? ''));
    $lojaNome = trim($lojaNome);
    $lojaEndereco = trim($lojaEndereco);
    $linhas = [$tipo . ($codigo !== '' ? ' ' . $codigo : '')];
    $bloco = function (string $rotulo, string $nome, string $endereco,
            string $telefone = '') use (&$linhas): void {
        $linhas[] = $rotulo . ': ' . ($nome !== '' ? $nome : '-');
        if ($endereco !== '') $linhas[] = $endereco;
        if ($telefone !== '') $linhas[] = 'Tel: ' . $telefone;
    };
    if ($ehColeta) {
        $bloco('RETIRAR EM', $clienteNome, $enderecoCliente, $clienteTel);
        $destTipo = trim((string)($e['coleta_destino_tipo'] ?? '')) ?: 'loja';
        $destNome = trim((string)($e['coleta_destino_nome'] ?? ''));
        $destEndereco = trim((string)($e['coleta_destino_endereco'] ?? ''));
        if ($destTipo === 'loja') {
            if ($destNome === '') $destNome = $lojaNome;
            if ($destEndereco === '') $destEndereco = $lojaEndereco;
        }
        if ($destNome === '') {
            $destNome = match ($destTipo) {
                'fornecedor' => 'Fornecedor', 'cliente' => 'Cliente',
                'outro' => 'Destino', default => 'Loja',
            };
        }
        $bloco('ENTREGAR EM', $destNome, $destEndereco);
    } else {
        $bloco('RETIRAR EM', $lojaNome !== '' ? $lojaNome : 'Loja', $lojaEndereco);
        $bloco('ENTREGAR EM', $clienteNome, $enderecoCliente, $clienteTel);
    }
    $itens = trim((string)($e['itens_resumo'] ?? $e['itens'] ?? ''));
    if ($itens !== '') $linhas[] = 'Itens: ' . $itens;
    $valor = round(max(0, (float)($e['valor_a_receber'] ?? 0)), 2);
    $fmt = fn(float $v): string => 'R$ ' . number_format($v, 2, ',', '.');
    $linhas[] = $valor > 0 ? 'COBRAR ' . $fmt($valor) : 'NÃO COBRAR (já pago)';
    $trocoPara = isset($e['troco_para']) && $e['troco_para'] !== null
        && $e['troco_para'] !== '' ? round((float)$e['troco_para'], 2) : null;
    $trocoLevar = round(max(0, (float)($e['troco_a_levar']
        ?? $e['troco_levar'] ?? $e['troco'] ?? 0)), 2);
    if ($valor > 0 && $trocoPara !== null && $trocoPara > $valor) {
        $levar = $trocoLevar > 0 ? $trocoLevar : round($trocoPara - $valor, 2);
        $linhas[] = 'Troco para ' . $fmt($trocoPara)
            . ' (levar ' . $fmt($levar) . ')';
    } elseif ($trocoLevar > 0) {
        $linhas[] = 'Troco a levar: ' . $fmt($trocoLevar);
    }
    $codigoConf = trim((string)($e['codigo_confirmacao'] ?? ''));
    if ($codigoConf !== '') $linhas[] = 'Código de confirmação: ' . $codigoConf;
    $obs = trim((string)($e['observacoes'] ?? ''));
    if ($obs !== '') $linhas[] = 'Obs: ' . $obs;
    return implode("\n", $linhas);
}

/** CPF válido (dígitos verificadores); aceita com ou sem máscara. */
function entregasCpfValido(string $cpf): bool {
    $d = preg_replace('/\D+/', '', $cpf) ?? '';
    if (strlen($d) !== 11 || preg_match('/^(\d)\1{10}$/', $d)) return false;
    for ($t = 9; $t < 11; $t++) {
        $soma = 0;
        for ($i = 0; $i < $t; $i++) $soma += (int)$d[$i] * ($t + 1 - $i);
        if (((10 * $soma) % 11) % 10 !== (int)$d[$t]) return false;
    }
    return true;
}

/**
 * Código de acesso do entregador (1.8.11m): 12 caracteres sem
 * ambíguos (sem 0/O/1/I/L), exibido em 3 grupos de 4 p/ ditar e
 * digitar no app. Aleatório forte (~59 bits): no banco fica só o
 * SHA-256 do código normalizado e o login tem trava de tentativas,
 * então hash rápido é seguro aqui e permite busca direta.
 */
function entregasCodigoAcessoGerar(): string {
    $alfabeto = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    $codigo = '';
    for ($i = 0; $i < 12; $i++) {
        $codigo .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
    }
    return implode('-', str_split($codigo, 4));
}

/** Normaliza o código digitado (maiúsculas, sem separadores). */
function entregasCodigoAcessoNormalizar(string $codigo): string {
    return preg_replace('/[^A-Z0-9]/', '', mb_strtoupper(trim($codigo))) ?? '';
}

function entregasCodigoAcessoHash(string $codigo): string {
    return hash('sha256', entregasCodigoAcessoNormalizar($codigo));
}

/**
 * Pares do APK Signing Block: [início do bloco, [id => valor]] ou
 * null se o arquivo não é um ZIP/APK legível (sem EOCD, ZIP64).
 * Sem bloco de assinatura, devolve [offset do diretório central, []].
 */
function entregasApkBlocoAssinatura(string $apk): ?array {
    $len = strlen($apk);
    $eocd = strrpos($apk, "PK\x05\x06");
    if ($eocd === false || $eocd + 22 > $len) return null;
    $comentario = unpack('v', substr($apk, $eocd + 20, 2))[1];
    if ($eocd + 22 + $comentario !== $len) return null;
    $cdOffset = unpack('V', substr($apk, $eocd + 16, 4))[1];
    $cdSize = unpack('V', substr($apk, $eocd + 12, 4))[1];
    if ($cdOffset === 0xFFFFFFFF || $cdSize === 0xFFFFFFFF
        || $cdOffset + $cdSize !== $eocd) return null;
    if ($cdOffset < 24
        || substr($apk, $cdOffset - 16, 16) !== 'APK Sig Block 42') {
        return [$cdOffset, [], $cdOffset, $eocd];
    }
    $tamanho = unpack('P', substr($apk, $cdOffset - 24, 8))[1];
    $inicio = $cdOffset - $tamanho - 8;
    if ($inicio < 0 || $tamanho < 24
        || unpack('P', substr($apk, $inicio, 8))[1] !== $tamanho) return null;
    $pares = [];
    $pos = $inicio + 8;
    $fimPares = $cdOffset - 24;
    while ($pos < $fimPares) {
        if ($pos + 12 > $fimPares) return null;
        $parLen = unpack('P', substr($apk, $pos, 8))[1];
        if ($parLen < 4 || $pos + 8 + $parLen > $fimPares) return null;
        $id = unpack('V', substr($apk, $pos + 8, 4))[1];
        $pares[$id] = substr($apk, $pos + 12, $parLen - 4);
        $pos += 8 + $parLen;
    }
    if ($pos !== $fimPares) return null;
    return [$inicio, $pares, $cdOffset, $eocd];
}

/**
 * Personaliza o APK com a loja (1.8.11m, técnica multi-canal):
 * injeta no APK Signing Block um par ID 0x504d4c4a com o JSON
 * {painel_url, base_id, empresa_nome, desenvolvedor} — só
 * identificação pública, nenhum segredo. Assinatura v2/v3 não
 * cobre pares desconhecidos do bloco: ela continua válida (o
 * conteúdo assinado — entradas, diretório central e EOCD com o
 * offset do bloco — não muda). Havendo par de padding, ele
 * encolhe e o bloco mantém o tamanho (offset nem muda); sem
 * espaço, o bloco cresce e o offset do diretório é corrigido.
 * Devolve o APK novo ou null se o arquivo não é APK legível.
 */
/**
 * Atualização do APK pelo próprio app (1.8.15m): versão do app que
 * mora no pacote do módulo Entregas do catálogo (metadado gerado no
 * build) + versão do módulo. O app compara o versionCode dele e,
 * havendo maior, mostra aviso discreto e baixa por baixar_apk
 * (personalizado com a loja) instalando por cima — mesmo pacote e
 * mesma assinatura, dados e login preservados pelo Android.
 */
/** versionCode derivado da versão do módulo (única fonte: manifesto). */
function entregasApkVersaoCodigo(string $versao): int {
    $partes = array_map('intval', explode('.', trim($versao)));
    if (count($partes) < 2 || $partes[0] <= 0) return 0;
    return $partes[0] * 1000000 + ($partes[1] ?? 0) * 1000 + ($partes[2] ?? 0);
}

/**
 * Monta a informação de atualização do APK. A versão que manda é a
 * do módulo Entregas (manifesto dentro do pacote do catálogo, ou a
 * versão registrada no catálogo): APK = mesma numeração do módulo.
 * O metadado do build (Painel-Entregador.json) só confirma; se ele
 * ficar para trás (módulo atualizado sem regerar o metadado — causa
 * de o app não mostrar atualização), vale a versão do módulo e
 * meta_divergente sinaliza o pacote p/ o build ser refeito.
 */
function entregasApkAtualizacaoMontar(?array $meta, string $moduloVersao): array {
    $metaVersao = trim((string)($meta['versionName'] ?? ''));
    $metaCodigo = (int)($meta['versionCode'] ?? 0);
    $moduloVersao = trim($moduloVersao);
    $moduloCodigo = entregasApkVersaoCodigo($moduloVersao);
    $usaModulo = $moduloCodigo > 0 && $moduloCodigo >= $metaCodigo;
    $codigo = $usaModulo ? $moduloCodigo : $metaCodigo;
    return [
        'disponivel' => $codigo > 0,
        'apk_versao' => $usaModulo ? $moduloVersao : $metaVersao,
        'apk_version_code' => $codigo,
        'modulo_versao' => $moduloVersao,
        'sha256' => (string)($meta['sha256'] ?? ''),
        'meta_versao' => $metaVersao,
        'meta_version_code' => $metaCodigo,
        'meta_divergente' => $moduloCodigo > 0 && $metaCodigo !== $moduloCodigo,
    ];
}

function entregasApkAtualizacaoInfo(LocalDbAdapter $db): array {
    $moduloVersao = '';
    try {
        $st = $db->prepare("SELECT version FROM ext_modules WHERE slug = 'mapos-entregas' LIMIT 1");
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $st->close();
        $moduloVersao = (string)($row['version'] ?? '');
    } catch (Throwable $e) { /* catálogo acessório */ }
    $meta = null;
    $zipPath = dirname(__DIR__) . '/storage/modules/mapos-entregas.zip';
    if (is_file($zipPath)) {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) === true) {
            $metaRaw = $zip->getFromName('files/assets/instalador/Painel-Entregador.json');
            $metaLido = is_string($metaRaw) ? json_decode($metaRaw, true) : null;
            $meta = is_array($metaLido) ? $metaLido : null;
            // Manifesto do pacote manda (é a versão que foi importada,
            // mesmo se o registro do catálogo estiver atrasado).
            $manifestoRaw = $zip->getFromName('mapos-module.json');
            $manifesto = is_string($manifestoRaw)
                ? json_decode($manifestoRaw, true) : null;
            if (is_array($manifesto) && trim((string)($manifesto['version'] ?? '')) !== '') {
                $moduloVersao = trim((string)$manifesto['version']);
            }
            $zip->close();
        }
    }
    return entregasApkAtualizacaoMontar($meta, $moduloVersao);
}

function entregasApkPersonalizar(string $apk, array $dados): ?string {
    $bloco = entregasApkBlocoAssinatura($apk);
    if ($bloco === null) return null;
    [$inicio, $pares, $cdOffset, $eocd] = $bloco;
    $json = json_encode([
        'painel_url' => (string)($dados['painel_url'] ?? ''),
        'base_id' => (int)($dados['base_id'] ?? 0),
        'empresa_nome' => (string)($dados['empresa_nome'] ?? ''),
        'desenvolvedor' => (string)($dados['desenvolvedor'] ?? ENTREGAS_DESENVOLVEDOR),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) return null;
    $pares[ENTREGAS_APK_ID_LOJA] = $json;
    // Padding (0x42726577) é descartável: sai e volta no tamanho
    // que faltar p/ o bloco não mudar de tamanho, se couber.
    $paddingId = 0x42726577;
    $tamanhoAtual = $cdOffset - $inicio;
    unset($pares[$paddingId]);
    $corpo = '';
    foreach ($pares as $id => $valor) {
        $corpo .= pack('P', strlen($valor) + 4) . pack('V', $id) . $valor;
    }
    $semPadding = strlen($corpo) + 32; // cabeçalho 8 + rodapé 24
    if ($semPadding <= $tamanhoAtual) {
        $sobra = $tamanhoAtual - $semPadding;
        if ($sobra >= 12) {
            $corpo .= pack('P', $sobra - 8) . pack('V', $paddingId)
                . str_repeat("\0", $sobra - 12);
        } elseif ($sobra > 0) {
            // Sobra menor que um par: bloco encolhe esses bytes.
            $tamanhoAtual -= $sobra;
        }
    } else {
        $tamanhoAtual = $semPadding;
    }
    $tamanho = $tamanhoAtual - 8;
    $novoBloco = pack('P', $tamanho) . $corpo
        . pack('P', $tamanho) . 'APK Sig Block 42';
    $novoCdOffset = $inicio + strlen($novoBloco);
    $novoEocd = substr($apk, $eocd);
    $novoEocd = substr_replace($novoEocd, pack('V', $novoCdOffset), 16, 4);
    return substr($apk, 0, $inicio) . $novoBloco
        . substr($apk, $cdOffset, $eocd - $cdOffset) . $novoEocd;
}

/**
 * Valor a pagar ao entregador por uma entrega, pela regra da
 * tabela (1.8.11m): fixo (R$), por_km (R$/km × distância) ou
 * percentual (% do cobrado do cliente: valor_recebido, senão
 * valor_a_receber). valor_minimo é piso. Sem distância, por_km
 * paga só o piso. Devolve valor + snapshot do cálculo.
 */
function entregasValorTarifa(array $tarifa, array $entrega): array {
    $tipo = (string)($tarifa['tipo_calculo'] ?? 'fixo');
    if (!in_array($tipo, ['fixo', 'por_km', 'percentual'], true)) $tipo = 'fixo';
    $unitario = max(0, round((float)($tarifa['valor'] ?? 0), 2));
    $minimo = max(0, round((float)($tarifa['valor_minimo'] ?? 0), 2));
    $dist = isset($entrega['distancia_km']) && $entrega['distancia_km'] !== null
        && $entrega['distancia_km'] !== ''
        ? max(0, (float)$entrega['distancia_km']) : null;
    $cobrado = isset($entrega['valor_recebido']) && $entrega['valor_recebido'] !== null
        && (float)$entrega['valor_recebido'] > 0
        ? round((float)$entrega['valor_recebido'], 2)
        : max(0, round((float)($entrega['valor_a_receber'] ?? 0), 2));
    [$valor, $base, $detalhe] = match ($tipo) {
        'por_km' => $dist === null
            ? [0.0, null, 'sem distância registrada: vale o valor mínimo']
            : [round($unitario * $dist, 2), round($dist, 2),
               'R$ ' . number_format($unitario, 2, ',', '.') . '/km × '
               . number_format($dist, 2, ',', '.') . ' km'],
        'percentual' => [round($cobrado * $unitario / 100, 2), $cobrado,
            number_format($unitario, 2, ',', '.') . '% de R$ '
            . number_format($cobrado, 2, ',', '.') . ' cobrado'],
        default => [$unitario, null,
            'fixo de R$ ' . number_format($unitario, 2, ',', '.')],
    };
    if ($valor < $minimo) {
        $detalhe .= ' (piso de R$ ' . number_format($minimo, 2, ',', '.') . ')';
        $valor = $minimo;
    }
    return ['valor' => round($valor, 2), 'tipo_calculo' => $tipo,
        'base_calculo' => $base, 'valor_unitario' => $unitario,
        'detalhe' => $detalhe];
}

/** Lê a personalização da loja do APK (contrato com o app). */
function entregasApkLerPersonalizacao(string $apk): ?array {
    $bloco = entregasApkBlocoAssinatura($apk);
    if ($bloco === null || !isset($bloco[1][ENTREGAS_APK_ID_LOJA])) return null;
    $dados = json_decode($bloco[1][ENTREGAS_APK_ID_LOJA], true);
    return is_array($dados) ? $dados : null;
}

/**
 * Transição de evento do APK sobre status/etapa existentes.
 * Devolve [nova_etapa, novo_status|null] ou null se inválida (409).
 * Sequência: aceita -> na_coleta -> coletada -> em_rota (a_caminho)
 * -> no_destino -> concluir (rota própria); em_rota/no_destino ->
 * devolvendo (nao_entregue) -> devolvida.
 */
function entregasAppEventoTransicao(string $status, string $etapa, string $evento, bool $aceita): ?array {
    return match ($evento) {
        'cheguei_coleta' => $status === 'atribuida' && $aceita && $etapa === ''
            ? ['na_coleta', null] : null,
        'coletado' => $status === 'atribuida' && $etapa === 'na_coleta'
            ? ['coletada', null] : null,
        // Iniciar = marcar a entrega selecionada como iniciada.
        // Na rota com várias paradas a coleta é em lote, então
        // iniciar vale de aceita/na coleta/coletada (sem exigir
        // repetir a coleta de cada parada na rua).
        'iniciar' => $status === 'atribuida' && $aceita
            && in_array($etapa, ['', 'na_coleta', 'coletada'], true)
            ? ['em_rota', 'a_caminho'] : null,
        // a_caminho sem etapa (loja marcou na tela) também anda:
        // sem isto o ENTREGUEI do app caía em 409 e travava.
        'cheguei_cliente' => $status === 'a_caminho'
            && in_array($etapa, ['em_rota', ''], true)
            ? ['no_destino', null] : null,
        'nao_consegui' => $status === 'a_caminho'
            && in_array($etapa, ['em_rota', 'no_destino', ''], true)
            ? ['devolvendo', 'nao_entregue'] : null,
        'devolvido' => $status === 'nao_entregue' && $etapa === 'devolvendo'
            ? ['devolvida', null] : null,
        default => null,
    };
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

/**
 * Ordem sugerida das paradas (vizinho mais próximo a partir da
 * origem — loja ou posição do entregador). $paradas na ordem atual,
 * cada uma com id/latitude/longitude (lat/lng também aceitos).
 * Parada sem coordenada mantém a ordem relativa e vai p/ o fim,
 * com aviso; sem nenhuma coordenada, a ordem atual é mantida.
 * Sem origem, começa da 1ª parada com coordenada (trecho dela = 0).
 * Devolve ordem_ids, paradas numeradas c/ trecho, total e avisos.
 */
function entregasRotaSugerida(array $paradas, ?array $origem = null): array {
    $comCoord = []; $semCoord = [];
    foreach (array_values($paradas) as $i => $parada) {
        $lat = entregasCoordenadaValida(
            $parada['latitude'] ?? $parada['lat'] ?? null, -90, 90);
        $lon = entregasCoordenadaValida(
            $parada['longitude'] ?? $parada['lng'] ?? $parada['lon'] ?? null,
            -180, 180);
        $item = ['id' => (int)($parada['id'] ?? 0), 'indice' => $i,
            'latitude' => $lat, 'longitude' => $lon];
        if ($lat === null || $lon === null || ($lat === 0.0 && $lon === 0.0)) {
            $semCoord[] = $item;
        } else {
            $comCoord[] = $item;
        }
    }
    $origemLat = $origem ? entregasCoordenadaValida(
        $origem['latitude'] ?? $origem['lat'] ?? null, -90, 90) : null;
    $origemLon = $origem ? entregasCoordenadaValida(
        $origem['longitude'] ?? $origem['lng'] ?? $origem['lon'] ?? null,
        -180, 180) : null;
    $temOrigem = $origemLat !== null && $origemLon !== null
        && !($origemLat === 0.0 && $origemLon === 0.0);
    $ordenadas = []; $totalM = 0.0;
    $atualLat = $temOrigem ? $origemLat : null;
    $atualLon = $temOrigem ? $origemLon : null;
    while ($comCoord) {
        $melhor = 0; $melhorM = null;
        foreach ($comCoord as $k => $item) {
            $distM = $atualLat === null ? 0.0 : entregasDistanciaMetros(
                $atualLat, $atualLon, $item['latitude'], $item['longitude']);
            if ($melhorM === null || $distM < $melhorM - 0.001
                || (abs($distM - $melhorM) <= 0.001
                    && $item['indice'] < $comCoord[$melhor]['indice'])) {
                $melhor = $k; $melhorM = $distM;
            }
        }
        $escolhida = $comCoord[$melhor];
        array_splice($comCoord, $melhor, 1);
        $trechoM = $atualLat === null ? 0.0 : (float)$melhorM;
        $totalM += $trechoM;
        $escolhida['distancia_trecho_km'] = round($trechoM / 1000, 2);
        $escolhida['sem_coordenada'] = false;
        $ordenadas[] = $escolhida;
        $atualLat = $escolhida['latitude'];
        $atualLon = $escolhida['longitude'];
    }
    foreach ($semCoord as $item) {
        $item['distancia_trecho_km'] = null;
        $item['sem_coordenada'] = true;
        $ordenadas[] = $item;
    }
    $avisos = [];
    if ($semCoord && count($semCoord) < count($paradas)) {
        $avisos[] = count($semCoord) . ' parada(s) sem coordenada no mapa: '
            . 'ficaram no fim, na ordem atual. Localize o endereço '
            . '(Distância/taxa pelo mapa) p/ entrar na sugestão.';
    }
    if (!$temOrigem && $ordenadas && !$semCoord) {
        $avisos[] = 'Sem posição da loja/entregador: sugestão a partir da '
            . 'primeira parada.';
    }
    if ($paradas && count($semCoord) === count($paradas)) {
        $avisos = ['Nenhuma parada com coordenada no mapa: ordem atual '
            . 'mantida. Localize os endereços (Distância/taxa pelo mapa) '
            . 'p/ gerar a sugestão.'];
    }
    $paradasOut = [];
    foreach ($ordenadas as $i => $item) {
        $paradasOut[] = ['id' => $item['id'], 'ordem_sugerida' => $i + 1,
            'latitude' => $item['latitude'], 'longitude' => $item['longitude'],
            'distancia_trecho_km' => $item['distancia_trecho_km'],
            'sem_coordenada' => $item['sem_coordenada']];
    }
    return ['ordem_ids' => array_map(fn($x) => $x['id'], $paradasOut),
        'paradas' => $paradasOut,
        'distancia_total_km' => $paradas && count($semCoord) < count($paradas)
            ? round($totalM / 1000, 2) : null,
        'sem_coordenada_ids' => array_map(fn($x) => $x['id'], $semCoord),
        'avisos' => $avisos];
}

/** Troco que o entregador leva: direto, ou troco_para - a receber. */
function entregasTrocoALevar(float $valorAReceber, $trocoPara = null,
        $trocoALevar = null): float {
    if ($trocoALevar !== null && $trocoALevar !== '') {
        return max(0.0, round((float)str_replace(',', '.',
            (string)$trocoALevar), 2));
    }
    if ($trocoPara !== null && $trocoPara !== '') {
        $para = round((float)str_replace(',', '.', (string)$trocoPara), 2);
        return $para > $valorAReceber ? round($para - $valorAReceber, 2) : 0.0;
    }
    return 0.0;
}

/**
 * Comprovante mínimo p/ concluir: basta UM dos exigidos na config
 * (código OU foto OU assinatura — nome ou desenho). Nenhum exigido
 * = conclui sem comprovante (como antes). $provas: codigo/foto/
 * assinatura (bool). Devolve ok + exigidos/presentes p/ a tela/app.
 */
function entregasComprovanteMinimo(array $config, array $provas): array {
    $exigidos = [];
    if (!empty($config['exigir_codigo_confirmacao'])) $exigidos[] = 'codigo';
    if (!empty($config['exigir_foto'])) $exigidos[] = 'foto';
    if (!empty($config['exigir_assinatura'])) $exigidos[] = 'assinatura';
    $presentes = array_values(array_filter(
        ['codigo', 'foto', 'assinatura'], fn($k) => !empty($provas[$k])));
    $aceitos = array_values(array_intersect($exigidos, $presentes));
    return ['ok' => $exigidos === [] || $aceitos !== [],
        'exigidos' => $exigidos, 'presentes' => $presentes,
        'aceito' => $aceitos[0] ?? null,
        'rotulos' => ['codigo' => 'código de confirmação',
            'foto' => 'foto do comprovante',
            'assinatura' => 'assinatura/nome de quem recebeu']];
}

/** Entrega marcada como iniciada pelo entregador (a caminho). */
function entregasEntregaIniciada(array $e): bool {
    return (string)($e['status'] ?? '') === 'a_caminho'
        && in_array((string)($e['etapa_app'] ?? ''), ['em_rota', 'no_destino', ''], true);
}

/**
 * Atual/próxima da rota: a selecionada manualmente manda; sem
 * seleção válida, a iniciada; depois a aceita; depois a 1ª aberta.
 * $rows já vem na ordem da rota (rota_ordem/prazo/id).
 */
function entregasAtualDaRota(array $rows, ?int $selecionadaId): ?array {
    $abertas = array_values(array_filter($rows, fn($r) =>
        in_array((string)($r['status'] ?? ''), ['atribuida', 'a_caminho'], true)));
    if (!$abertas) return null;
    if ($selecionadaId) {
        foreach ($abertas as $r) {
            if ((int)$r['id'] === $selecionadaId) return $r;
        }
    }
    foreach ($abertas as $r) if (entregasEntregaIniciada($r)) return $r;
    foreach ($abertas as $r) if (!empty($r['aceita_em'])) return $r;
    return $abertas[0];
}

/**
 * Cliente só é avisado quando a entrega dele é a atual/próxima
 * da fila E já foi marcada como iniciada. Uma vez só.
 */
function entregasClienteDeveAvisarProxima(array $e, ?array $atual): bool {
    return $atual !== null
        && (int)($e['id'] ?? 0) === (int)($atual['id'] ?? 0)
        && entregasEntregaIniciada($e)
        && (string)($e['modalidade'] ?? 'entrega') !== 'coleta'
        && empty($e['cliente_avisado_proxima_em']);
}

/**
 * Normaliza o concluir do app: o APK manda pagamento/comprovação
 * aninhados ({pagamento:{forma,recebido_centavos},
 * comprovacao:{codigo,foto_base64,assinatura_base64}}); o backend
 * lia só o topo e a foto/assinatura "sumiam" (422 comprovante),
 * forma virava dinheiro e já-pago cobrava de novo no acerto.
 * Aceita os dois formatos, topo manda quando presente.
 */
function entregasConcluirNormalizar(array $body): array {
    $pag = is_array($body['pagamento'] ?? null) ? $body['pagamento'] : [];
    $prov = is_array($body['comprovacao'] ?? null) ? $body['comprovacao'] : [];
    $pega = function (array $fontes, array $chaves) {
        foreach ($fontes as $f) {
            foreach ($chaves as $k) {
                if (isset($f[$k]) && $f[$k] !== '' && $f[$k] !== null) return $f[$k];
            }
        }
        return null;
    };
    $forma = mb_strtolower(trim((string)($pega([$body, $pag],
        ['forma_recebimento', 'forma', 'tipo']) ?? '')));
    $forma = match (true) {
        str_contains($forma, 'pix') => 'pix',
        str_contains($forma, 'cart') => 'cartao',
        str_contains($forma, 'crediario') || str_contains($forma, 'crediário') => 'crediario',
        str_contains($forma, 'pago') || str_contains($forma, 'online')
            || str_contains($forma, 'sem_cobranca') || str_contains($forma, 'sem cobrança') => 'sem_cobranca',
        str_contains($forma, 'dinheiro') || str_contains($forma, 'especie')
            || str_contains($forma, 'espécie') => 'dinheiro',
        default => $forma,
    };
    if ($forma !== '') $body['forma_recebimento'] = $forma;
    $recCent = $pega([$body, $pag], ['valor_recebido_centavos', 'recebido_centavos']);
    if (!isset($body['valor_recebido']) && $recCent !== null && is_numeric($recCent)) {
        $body['valor_recebido'] = round(((float)$recCent) / 100, 2);
    }
    $trocoCent = $pega([$body, $pag], ['troco_para_centavos']);
    if (!isset($body['troco_para']) && $trocoCent !== null && is_numeric($trocoCent)) {
        $body['troco_para'] = round(((float)$trocoCent) / 100, 2);
    }
    $codigo = $pega([$body, $prov], ['codigo', 'codigo_confirmacao']);
    if ($codigo !== null) $body['codigo'] = $codigo;
    $foto = $pega([$body, $prov], ['foto_base64', 'foto']);
    if ($foto !== null) $body['foto_base64'] = $foto;
    $ass = $pega([$body, $prov],
        ['assinatura_desenho', 'assinatura_base64', 'assinatura']);
    if ($ass !== null && is_string($ass) && strlen($ass) > 80) {
        $body['assinatura_desenho'] = $ass;
    }
    $recebidoPor = $pega([$body, $prov], ['recebido_por', 'assinatura_nome']);
    if ($recebidoPor !== null) $body['recebido_por'] = $recebidoPor;
    return $body;
}

/**
 * Saldo em mãos do entregador (vale/adiantamento): dinheiro recebido
 * das entregas ainda sem acerto + troco confirmado com ele, menos
 * vales já gerados/aceitos ainda não abatidos. $aPagar opcional:
 * líquido em dinheiro que ainda sai do caixa e sobra em mãos.
 */
function entregasSaldoEmMaos(float $recebidoSemAcerto, float $trocoComEle,
        float $valesReservados, ?float $aPagar = null): array {
    $bruto = round(max(0.0, $recebidoSemAcerto) + max(0.0, $trocoComEle), 2);
    $reservado = round(max(0.0, $valesReservados), 2);
    $disponivel = round(max(0.0, $bruto - $reservado), 2);
    $out = ['dinheiro_recebido_sem_acerto' => round(max(0.0, $recebidoSemAcerto), 2),
        'troco_com_ele' => round(max(0.0, $trocoComEle), 2),
        'saldo_bruto' => $bruto, 'vales_reservados' => $reservado,
        'disponivel' => $disponivel,
        'disponivel_centavos' => (int)round($disponivel * 100)];
    if ($aPagar !== null) {
        $out['a_pagar'] = round(max(0.0, $aPagar), 2);
        $out['vale_maximo'] = round(min($disponivel, $out['a_pagar']), 2);
        $out['liquido_a_pagar_dinheiro'] = round(max(0.0, $out['a_pagar'] - $disponivel), 2);
        $out['sobra_em_maos'] = round(max(0.0, $disponivel - $out['a_pagar']), 2);
    }
    return $out;
}

/** Transições do vale: solicitado -> gerado -> aceito/recusado. */
function entregasValeTransicaoValida(string $de, string $para): bool {
    $mapa = ['solicitado' => ['gerado', 'cancelado'],
        'gerado' => ['aceito', 'recusado', 'cancelado'],
        'aceito' => ['abatido'], 'recusado' => [], 'cancelado' => [],
        'abatido' => []];
    return in_array($para, $mapa[$de] ?? [], true);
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
        $st2 = $conn->prepare("SELECT e.id, e.codigo, e.status, e.prazo, e.entregador_nome,
                e.entregador_id, e.rota_data, e.rota_ordem,
                e.cliente_avisado_proxima_em,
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
            'modalidade' => (string)($row['modalidade'] ?? 'entrega') ?: 'entrega',
            'status_rotulo' => (string)($row['modalidade'] ?? '') === 'retirada'
                && $row['status'] !== 'entregue' ? 'Pronto para retirada na loja'
                : ((string)($row['modalidade'] ?? '') === 'coleta'
                    && $row['status'] === 'a_caminho' ? 'Coleta a caminho'
                    : ($rotulos[(string)$row['status']] ?? (string)$row['status'])),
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
        // Rastreio ao vivo só quando é a próxima da fila do
        // entregador (antes: só "preparando", sem posição).
        $ehProxima = false;
        if (!empty($row['entregador_id'])
                && (string)$row['status'] === 'a_caminho') {
            $stProx = $conn->prepare("SELECT id FROM `{$p}entregas_entregas`
                WHERE entregador_id = ? AND modalidade IN ('entrega','coleta')
                  AND status IN ('atribuida','a_caminho')
                ORDER BY rota_data, (rota_ordem = 0), rota_ordem,
                         (prazo IS NULL), prazo, id LIMIT 1");
            if ($stProx) {
                $entIdProx = (int)$row['entregador_id'];
                $stProx->bind_param('i', $entIdProx);
                $stProx->execute();
                $proxRow = $stProx->get_result()->fetch_assoc();
                $stProx->close();
                $ehProxima = $proxRow && (int)$proxRow['id'] === (int)$row['id'];
            }
        }
        $rastreio['proxima_da_fila'] = $ehProxima;
        if ((string)$row['status'] === 'a_caminho' && $ehProxima
            && !empty($configRastreio['rastreio_tempo_real'])
            && $idadePosicao !== null
            && ($row['ultima_lat'] ?? null) !== null
            && ($row['ultima_lon'] ?? null) !== null) {
            $rastreio['posicao'] = [
                'latitude' => round((float)$row['ultima_lat'], 3),
                'longitude' => round((float)$row['ultima_lon'], 3),
                'atualizado_em' => (string)$row['ultima_posicao_em'],
                'idade_seg' => $idadePosicao,
                'sem_sinal' => $idadePosicao >= 300];
            if (($row['destino_lat'] ?? null) !== null
                && ($row['destino_lon'] ?? null) !== null) {
                $distanciaRestante = entregasDistanciaKm(
                    (float)$row['ultima_lat'], (float)$row['ultima_lon'],
                    (float)$row['destino_lat'], (float)$row['destino_lon']);
                $rastreio['distancia_restante_km'] = $distanciaRestante;
            }
        }
        // Contato da loja (emitente da base): a página do módulo mostra
        // depois da entrega, com botão de WhatsApp. Só dado público da
        // empresa — nunca do cliente/entregador.
        $loja = ['nome' => trim((string)($inst['name'] ?? '')), 'telefone' => '',
            'email' => '', 'endereco' => '', 'whatsapp_link' => ''];
        try {
            if (function_exists('relatoriosEmpresa')) {
                $emp = relatoriosEmpresa($conn, $inst);
                foreach (['nome', 'telefone', 'email', 'endereco'] as $k) {
                    if (trim((string)($emp[$k] ?? '')) !== '') $loja[$k] = trim((string)$emp[$k]);
                }
            }
            $waNumero = preg_replace('/\D+/', '', $loja['telefone']) ?? '';
            if (str_starts_with($waNumero, '0')) $waNumero = ltrim($waNumero, '0');
            if (strlen($waNumero) === 10 || strlen($waNumero) === 11) $waNumero = '55' . $waNumero;
            if ((strlen($waNumero) === 12 || strlen($waNumero) === 13) && str_starts_with($waNumero, '55')) {
                $loja['whatsapp_link'] = 'https://wa.me/' . $waNumero . '?text='
                    . rawurlencode('Olá! Sobre a minha entrega ' . (string)$row['codigo'] . '.');
            }
        } catch (Throwable $e) { /* contato é acessório */ }
        $rastreio['loja'] = $loja;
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
        'entregas/resumo_externo' => ['GET'],
        'entregas/kanban' => ['GET'], 'entregas/rota' => ['GET'],
        'entregas/comprovante' => ['GET'], 'entregas/whatsapp' => ['GET'],
        'entregas/acerto' => ['GET'], 'entregas/acertos' => ['GET'],
        'entregas/relatorios' => ['GET'],
        'entregas/criar' => ['POST'], 'entregas/atualizar' => ['POST'],
        'entregas/atribuir' => ['POST'], 'entregas/status' => ['POST'],
        'entregas/confirmar' => ['POST'], 'entregas/regerar_codigo' => ['POST'],
        'entregas/rota/ordenar' => ['POST'],
        'entregas/rota/sugerir' => ['POST'],
        'entregas/rota/sugestao' => ['GET'],
        'entregas/rota/sugestao/decidir' => ['POST'],
        'entregas/troco/confirmar' => ['POST'],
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
        // Vale do entregador (saldo em mãos): Financeiro gera,
        // entregador aceita/recusa no app p/ finalizar.
        'entregas/pagamento/vale_gerar' => ['POST'],
        'entregas/pagamento/vales' => ['GET'],
        'entregas/pagamento/vale_cancelar' => ['POST'],
        'entregas/pagamento/vale_responder' => ['POST'],
        'entregas/pagamento/vale_financeiro_gerar' => ['POST'],
        'entregas/acesso/definir' => ['POST'],
        'entregas/acesso/revogar' => ['POST'],
        'entregas/acesso/status' => ['GET'],
        // 1.8.11m: código de acesso próprio + vínculo com usuário
        // do sistema (lista p/ o select da tela de Entregadores).
        'entregas/acesso/codigo' => ['POST'],
        'entregas/acesso/vincular_usuario' => ['POST'],
        'entregas/usuarios' => ['GET'],
        'entregas/app/login' => ['POST'], 'entregas/app/logout' => ['POST'],
        'entregas/app/fila' => ['GET'], 'entregas/app/aceitar' => ['POST'],
        'entregas/app/iniciar' => ['POST'], 'entregas/app/concluir' => ['POST'],
        'entregas/app/selecionar' => ['POST'],
        'entregas/app/valores' => ['GET'], 'entregas/app/perfil' => ['GET', 'POST'],
        'entregas/app/historico' => ['GET'],
        'entregas/app/posicao' => ['POST'],
        'entregas/app/rota_sugerida' => ['GET', 'POST'],
        'entregas/app/rota_sugerida/decidir' => ['POST'],
        'entregas/app/rota_aceitar' => ['POST'],
        'entregas/app/troco_confirmar' => ['POST'],
        'entregas/app/criar' => ['POST'],
        'entregas/app/vale' => ['GET', 'POST'],
        'entregas/app/vale_aceitar' => ['POST'],
        'entregas/app/vale_recusar' => ['POST'],
        // APK do entregador (1.8.3m, docs/APP-ENTREGADOR.md): endpoint
        // público api/entregador.php despacha p/ cá sem chave de módulo;
        // autenticação é o token do entregador (config/cadastro/
        // recuperar são pré-login).
        'entregas/app/config' => ['GET'], 'entregas/app/clima' => ['GET'],
        'entregas/app/cadastro' => ['POST'],
        'entregas/app/documentos' => ['GET', 'POST'],
        'entregas/app/recuperar' => ['POST'],
        'entregas/app/status' => ['POST'],
        'entregas/app/oferta' => ['GET'],
        'entregas/app/recusar' => ['POST'],
        'entregas/app/evento' => ['POST'],
        'entregas/app/ganhos' => ['GET'],
        'entregas/app/mensagens' => ['GET', 'POST'],
        'entregas/alerta_enviar' => ['POST'],
        'entregas/alertas' => ['GET'],
        // Mensagens dos entregadores (lado da loja, tela Entregas):
        // lista por entregador, contador de atenção (mensagem nova
        // + vale pedido), responder e marcar lida.
        'entregas/mensagens' => ['GET'],
        'entregas/mensagens/contador' => ['GET'],
        'entregas/mensagens/responder' => ['POST'],
        'entregas/mensagens/lida' => ['POST'],
        'entregas/app/alertas' => ['GET'],
        'entregas/app/avisos' => ['GET'],
        'entregas/app/alerta_responder' => ['POST'],
        'entregas/app/ocorrencia' => ['POST'],
        'entregas/app/pix' => ['POST'],
        'entregas/app/excluir_conta' => ['POST'],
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
            'cpf' => (string)($r['cpf'] ?? ''), 'email' => (string)($r['email'] ?? ''),
            'data_nascimento' => $r['data_nascimento'] ?? null,
            'endereco' => (string)($r['endereco'] ?? ''),
            'situacao_cadastro' => (string)($r['situacao_cadastro'] ?? 'aprovado') ?: 'aprovado',
            'motivo_recusa' => (string)($r['motivo_recusa'] ?? ''),
            'online' => !empty($r['online']), 'online_em' => $r['online_em'] ?? null,
            'veiculo_modelo' => (string)($r['veiculo_modelo'] ?? ''),
            'veiculo_cor' => (string)($r['veiculo_cor'] ?? ''),
            'veiculo_ano' => isset($r['veiculo_ano']) && $r['veiculo_ano'] !== null
                ? (int)$r['veiculo_ano'] : null,
            'chave_pagamento' => (string)($r['chave_pagamento'] ?? ''),
            'pix_tipo' => (string)($r['pix_tipo'] ?? ''),
            'pix_titular' => (string)($r['pix_titular'] ?? ''),
            'pix_documento' => (string)($r['pix_documento'] ?? ''),
            'maquininha_codigo' => (string)($r['maquininha_codigo'] ?? ''),
            'maquininha_empresa' => (string)($r['maquininha_empresa'] ?? ''),
            'maquininha' => ['codigo' => (string)($r['maquininha_codigo'] ?? ''),
                'empresa' => (string)($r['maquininha_empresa'] ?? '')],
            'login' => (string)($r['login'] ?? ''),
            'tem_acesso' => !empty($r['login']) && !empty($r['senha_hash']),
            'usuario_id' => !empty($r['usuario_id']) ? (int)$r['usuario_id'] : null,
            'tem_codigo_acesso' => !empty($r['codigo_acesso_hash']),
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
            'coleta_destino_tipo' => (string)($r['coleta_destino_tipo'] ?? ''),
            'coleta_destino_nome' => (string)($r['coleta_destino_nome'] ?? ''),
            'coleta_destino_endereco' => (string)($r['coleta_destino_endereco'] ?? ''),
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
            'valor_a_receber_centavos' => entregasCentavos($r['valor_a_receber']),
            'taxa_entrega' => round((float)$r['taxa_entrega'], 2),
            'taxa_entrega_centavos' => entregasCentavos($r['taxa_entrega']),
            'taxa_origem' => (string)$r['taxa_origem'],
            'prioridade' => (string)$r['prioridade'], 'prazo' => $r['prazo'],
            'rota_data' => $r['rota_data'], 'rota_ordem' => (int)$r['rota_ordem'],
            'rota_sugerida_ordem' => (int)($r['rota_sugerida_ordem'] ?? 0),
            'status' => (string)$r['status'],
            'entregador_id' => $r['entregador_id'] === null ? null : (int)$r['entregador_id'],
            'entregador_nome' => (string)$r['entregador_nome'],
            'entregador_tipo' => (string)($r['entregador_tipo'] ?? ''),
            'entregador_plataforma' => (string)($r['entregador_plataforma'] ?? ''),
            'entregador_solicitado_por' => (string)($r['entregador_solicitado_por'] ?? ''),
            'entregador_maquininha_codigo' => (string)($r['entregador_maquininha_codigo'] ?? ''),
            'entregador_maquininha_empresa' => (string)($r['entregador_maquininha_empresa'] ?? ''),
            // Contrato do app: maquininha{codigo,empresa}.
            'maquininha' => [
                'codigo' => (string)($r['entregador_maquininha_codigo'] ?? ''),
                'empresa' => (string)($r['entregador_maquininha_empresa'] ?? '')],
            // Contrato do app: exige_codigo/foto/assinatura (basta um
            // dos exigidos p/ concluir — comprovante mínimo).
            'exige_codigo' => !empty($config['exigir_codigo_confirmacao']),
            'exige_foto' => !empty($config['exigir_foto']),
            'exige_assinatura' => !empty($config['exigir_assinatura']),
            'assinatura_ativa' => !empty($config['assinatura_ativa']),
            'cliente_avisado_proxima_em' => $r['cliente_avisado_proxima_em'] ?? null,
            'cliente_aviso_status' => (string)($r['cliente_aviso_status'] ?? ''),
            'observacoes' => $r['observacoes'], 'motivo' => (string)$r['motivo'],
            'codigo_confirmacao' => (string)$r['codigo_confirmacao'],
            'codigo_confirmado' => !empty($r['codigo_confirmado']),
            'recebido_por' => (string)$r['recebido_por'],
            'assinatura_nome' => (string)$r['assinatura_nome'],
            'tem_foto' => !empty($r['foto_hash']), 'foto_mime' => (string)$r['foto_mime'],
            'foto_bytes' => (int)$r['foto_bytes'],
            'forma_recebimento' => $r['forma_recebimento'],
            'valor_recebido' => $r['valor_recebido'] === null ? null : round((float)$r['valor_recebido'], 2),
            'valor_recebido_centavos' => $r['valor_recebido'] === null ? null
                : entregasCentavos($r['valor_recebido']),
            'troco_para' => $r['troco_para'] === null ? null : round((float)$r['troco_para'], 2),
            'troco_para_centavos' => $r['troco_para'] === null ? null
                : entregasCentavos($r['troco_para']),
            'troco' => round((float)$r['troco'], 2),
            'troco_centavos' => entregasCentavos($r['troco']),
            'troco_a_levar' => round((float)($r['troco_a_levar'] ?? 0), 2),
            'troco_a_levar_centavos' => entregasCentavos($r['troco_a_levar'] ?? 0),
            // Contrato do app: troco_levar_centavos.
            'troco_levar' => round((float)($r['troco_a_levar'] ?? 0), 2),
            'troco_levar_centavos' => entregasCentavos($r['troco_a_levar'] ?? 0),
            'troco_status' => (float)($r['troco_a_levar'] ?? 0) <= 0
                ? 'sem_troco'
                : (!empty($r['troco_confirmado_em']) ? 'confirmado' : 'pendente'),
            'troco_confirmado' => !empty($r['troco_confirmado_em']),
            'troco_confirmado_em' => $r['troco_confirmado_em'] ?? null,
            'troco_confirmado_valor' => isset($r['troco_confirmado_valor'])
                && $r['troco_confirmado_valor'] !== null
                ? round((float)$r['troco_confirmado_valor'], 2) : null,
            'troco_confirmado_valor_centavos' => isset($r['troco_confirmado_valor'])
                && $r['troco_confirmado_valor'] !== null
                ? entregasCentavos($r['troco_confirmado_valor']) : null,
            'troco_confirmado_por' => (string)($r['troco_confirmado_por'] ?? ''),
            'etapa_app' => (string)($r['etapa_app'] ?? ''),
            'oferta_expira_em' => $r['oferta_expira_em'] ?? null,
            'acerto_id' => $r['acerto_id'] === null ? null : (int)$r['acerto_id'],
            'itens_resumo' => (string)($r['itens_resumo'] ?? ''),
            'aceita_em' => $r['aceita_em'] ?? null,
            'latitude' => isset($r['latitude']) && $r['latitude'] !== null ? (float)$r['latitude'] : null,
            'longitude' => isset($r['longitude']) && $r['longitude'] !== null ? (float)$r['longitude'] : null,
            'tentativas' => (int)($r['tentativas'] ?? 0),
            'tem_rastreio' => !empty($r['rastreio_token_hash']),
            'tem_assinatura_desenho' => !empty($r['assinatura_desenho']),
            'mostrar_valor_entrega' => !empty($config['app_mostrar_valor_entrega']),
            'nova_atribuicao' => !empty($r['nova_atribuicao_em']) && empty($r['aceita_em'])
                && (string)$r['status'] === 'atribuida',
            'pagamento_id' => empty($r['pagamento_id']) ? null : (int)$r['pagamento_id'],
            'valor_pagamento' => isset($r['valor_pagamento']) && $r['valor_pagamento'] !== null
                ? round((float)$r['valor_pagamento'], 2) : null,
            'valor_pagamento_centavos' => isset($r['valor_pagamento']) && $r['valor_pagamento'] !== null
                ? entregasCentavos($r['valor_pagamento']) : null,
            'atribuida_em' => $r['atribuida_em'], 'saiu_em' => $r['saiu_em'],
            'entregue_em' => $r['entregue_em'], 'nao_entregue_em' => $r['nao_entregue_em'],
            'cancelada_em' => $r['cancelada_em'],
            'criado_por_nome' => (string)$r['criado_por_nome'],
            'created_at' => $r['created_at'], 'updated_at' => $r['updated_at'],
            'navegacao' => $endereco !== '' ? $linksNavegacao($endereco, $app) : null,
            'atrasada' => !empty($r['prazo']) && strtotime((string)$r['prazo']) < time()
                && in_array((string)$r['status'], ['aguardando', 'atribuida', 'a_caminho'], true),
        ];
        // Acessório interno (não é o fluxo do externo: app+valor).
        $out['resumo_externo'] = entregasResumoExterno(
            array_merge($r, ['endereco_completo' => $endereco]),
            (string)($config['app_marca_nome'] ?? ''),
            (string)($config['endereco_loja'] ?? ''));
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
                en.maquininha_codigo AS entregador_maquininha_codigo,
                en.maquininha_empresa AS entregador_maquininha_empresa,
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
    // ---- Troco a levar + rota sugerida (loja e app) ----
    // Confirmar troco: idempotente (repetir não muda data/hora).
    // Valor informado diferente do a levar = erro curto, sem gravar.
    $confirmarTroco = function (array $e, $valorIn, string $por)
        use ($exec, $historico, $p, $err, $dinheiro) {
        $aLevar = round((float)($e['troco_a_levar'] ?? 0), 2);
        if ($aLevar <= 0) return [true, null, false];
        if ($valorIn !== null && $valorIn !== ''
            && abs($dinheiro($valorIn) - $aLevar) > 0.005) {
            return [false, $err('Troco a levar é R$ '
                . number_format($aLevar, 2, ',', '.') . ': confirme esse valor.',
                409, ['code' => 'TROCO_VALOR_DIFERENTE',
                    'troco_a_levar' => $aLevar,
                    'troco_a_levar_centavos' => entregasCentavos($aLevar)]), false];
        }
        if (!empty($e['troco_confirmado_em'])) return [true, null, true];
        $exec("UPDATE `{$p}entregas_entregas` SET troco_confirmado_em = NOW(),
                troco_confirmado_valor = ?, troco_confirmado_por = ?
               WHERE id = ?", [$aLevar, mb_substr($por, 0, 160), (int)$e['id']]);
        $historico((int)$e['id'], 'troco_confirmado',
            'Troco de R$ ' . number_format($aLevar, 2, ',', '.')
            . ' confirmado (' . $por . '): saiu com o troco.');
        return [true, null, false];
    };
    // Bloqueio de saída: troco pendente sem confirmação (nem inline
    // no corpo: troco_confirmado=1 ou troco_confirmado_valor) = 409
    // curto p/ o app pedir a confirmação e reenviar.
    $trocoBloqueio = function (array $e, array $bodyIn, string $por)
        use ($confirmarTroco, $err) {
        $aLevar = round((float)($e['troco_a_levar'] ?? 0), 2);
        if ($aLevar <= 0 || !empty($e['troco_confirmado_em'])) return null;
        $confirmou = !empty($bodyIn['troco_confirmado'])
            && $bodyIn['troco_confirmado'] !== '0'
            || isset($bodyIn['troco_confirmado_valor']);
        if ($confirmou) {
            [, $erroTroco] = $confirmarTroco($e,
                $bodyIn['troco_confirmado_valor'] ?? null, $por);
            return $erroTroco;
        }
        return $err('Confirme o troco de R$ '
            . number_format($aLevar, 2, ',', '.')
            . ' antes de sair.', 409,
            ['code' => 'TROCO_PENDENTE', 'troco_a_levar' => $aLevar,
             'troco_a_levar_centavos' => entregasCentavos($aLevar),
             'troco_para' => isset($e['troco_para']) && $e['troco_para'] !== null
                 ? round((float)$e['troco_para'], 2) : null]);
    };
    $sugestaoOut = function (array $sug, ?array $calc = null)
        use ($all, $p, $entregaOut): array {
        $ids = array_values(array_filter(array_map('intval',
            (array)json_decode((string)($sug['ids_json'] ?? '[]'), true))));
        $semCoord = array_values(array_filter(array_map('intval',
            (array)json_decode((string)($sug['sem_coordenada_json'] ?? '[]'), true))));
        $trechos = [];
        foreach ((array)($calc['paradas'] ?? []) as $paradaCalc) {
            $trechos[(int)$paradaCalc['id']] = $paradaCalc;
        }
        $porId = [];
        if ($ids) {
            foreach ($all("SELECT e.*, en.app_navegacao AS entregador_app,
                    en.tipo AS entregador_tipo,
                    en.plataforma AS entregador_plataforma,
                    en.solicitado_por AS entregador_solicitado_por,
                    en.maquininha_codigo AS entregador_maquininha_codigo,
                    en.maquininha_empresa AS entregador_maquininha_empresa,
                    v.codigo AS viagem_codigo
                FROM `{$p}entregas_entregas` e
                LEFT JOIN `{$p}entregas_entregadores` en ON en.id = e.entregador_id
                LEFT JOIN `{$p}entregas_viagens` v ON v.id = e.viagem_id
                WHERE e.id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")",
                $ids) as $row) {
                $porId[(int)$row['id']] = $entregaOut($row);
            }
        }
        $paradas = [];
        foreach ($ids as $i => $entregaId) {
            if (!isset($porId[$entregaId])) continue;
            $parada = $porId[$entregaId];
            $parada['ordem_sugerida'] = $i + 1;
            $parada['parada_numero'] = $i + 1;
            // Contrato do app: ordem/entrega_id/numero/tipo/nome/lat/lng.
            $parada['ordem'] = $i + 1;
            $parada['entrega_id'] = $entregaId;
            $parada['numero'] = (string)($parada['codigo'] ?? $entregaId);
            $parada['tipo'] = 'entrega';
            $parada['nome'] = (string)($parada['cliente_nome'] ?? '');
            $parada['telefone'] = (string)($parada['cliente_telefone'] ?? '');
            $parada['lat'] = $parada['latitude'] ?? null;
            $parada['lng'] = $parada['longitude'] ?? null;
            $parada['distancia_trecho_km'] =
                $trechos[$entregaId]['distancia_trecho_km'] ?? null;
            $parada['distancia_km'] = $parada['distancia_trecho_km'];
            $parada['sem_coordenada'] = in_array($entregaId, $semCoord, true);
            $paradas[] = $parada;
        }
        $avisos = (array)($calc['avisos'] ?? []);
        if (!$avisos && $semCoord) {
            $avisos[] = count($semCoord) . ' parada(s) sem coordenada no '
                . 'mapa: ficaram no fim, na ordem atual.';
        }
        $outSug = ['id' => (int)$sug['id'],
            'rota_id' => (int)$sug['id'],
            'aceita' => (string)$sug['status'] === 'aceita',
            'entregador_id' => (int)$sug['entregador_id'],
            'rota_data' => (string)$sug['rota_data'],
            'data' => (string)$sug['rota_data'],
            'status' => (string)$sug['status'],
            'origem_tipo' => (string)($sug['origem_tipo'] ?? ''),
            'origem' => ['latitude' => isset($sug['origem_lat'])
                    && $sug['origem_lat'] !== null ? (float)$sug['origem_lat'] : null,
                'longitude' => isset($sug['origem_lon'])
                    && $sug['origem_lon'] !== null ? (float)$sug['origem_lon'] : null],
            'distancia_total_km' => isset($sug['distancia_total_km'])
                && $sug['distancia_total_km'] !== null
                ? round((float)$sug['distancia_total_km'], 2) : null,
            'ordem_ids' => $ids, 'paradas' => $paradas,
            'sem_coordenada_ids' => $semCoord, 'avisos' => $avisos,
            'criado_por_nome' => (string)($sug['criado_por_nome'] ?? ''),
            'criado_em' => $sug['created_at'] ?? null,
            'decidido_em' => $sug['decidido_em'] ?? null,
            'decidido_por' => (string)($sug['decidido_por'] ?? '')];
        // Contrato do app: rota{id, aceita, paradas[]}.
        $outSug['rota'] = ['id' => $outSug['id'],
            'aceita' => $outSug['aceita'], 'status' => $outSug['status'],
            'paradas' => $paradas,
            'distancia_total_km' => $outSug['distancia_total_km'],
            'avisos' => $avisos];
        return $outSug;
    };
    $sugestaoPendente = function (int $entregadorId, ?string $data = null)
        use ($one, $p): ?array {
        $sql = "SELECT * FROM `{$p}entregas_rota_sugestoes`
            WHERE entregador_id = ? AND status = 'pendente'";
        $params = [$entregadorId];
        if ($data !== null) { $sql .= ' AND rota_data = ?'; $params[] = $data; }
        return $one($sql . ' ORDER BY id DESC LIMIT 1', $params);
    };
    // Gera (e grava como pendente) a ordem sugerida das selecionadas.
    $gerarSugestao = function (array $ent, array $ids, string $data,
            $latIn, $lonIn, string $criadoPor)
        use ($all, $exec, $p, $err, $config, $conn, $sugestaoOut) {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (count($ids) < 2) {
            return $err('Selecione pelo menos 2 entregas p/ sugerir a ordem.');
        }
        $rows = $all("SELECT * FROM `{$p}entregas_entregas`
            WHERE entregador_id = ? AND rota_data = ?
              AND modalidade IN ('entrega','coleta')
              AND status IN ('atribuida','a_caminho')
              AND id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")
            ORDER BY (rota_ordem = 0), rota_ordem, (prazo IS NULL), prazo, id",
            array_merge([(int)$ent['id'], $data], $ids));
        $validos = array_map(fn($r) => (int)$r['id'], $rows);
        $ignoradas = array_values(array_diff($ids, $validos));
        if (count($rows) < 2) {
            return $err('Menos de 2 entregas abertas deste entregador/dia '
                . 'na seleção: atualize a rota e selecione de novo.', 409,
                ['ignoradas' => $ignoradas]);
        }
        // Origem: posição informada > posição do entregador (em rota
        // ou fresca) > loja (endereço geocodificado, com cache) >
        // última posição conhecida > primeira parada.
        $origem = null; $origemTipo = 'sem_origem';
        $latBody = entregasCoordenadaValida($latIn, -90, 90);
        $lonBody = entregasCoordenadaValida($lonIn, -180, 180);
        $ultimaLat = isset($ent['ultima_lat']) && $ent['ultima_lat'] !== null
            ? (float)$ent['ultima_lat'] : null;
        $ultimaLon = isset($ent['ultima_lon']) && $ent['ultima_lon'] !== null
            ? (float)$ent['ultima_lon'] : null;
        $idadePos = !empty($ent['ultima_posicao_em'])
            ? time() - (int)strtotime((string)$ent['ultima_posicao_em']) : null;
        $emRota = (string)($ent['disponibilidade'] ?? '') === 'em_rota'
            || array_filter($rows, fn($r) => (string)$r['status'] === 'a_caminho');
        if ($latBody !== null && $lonBody !== null) {
            $origem = ['latitude' => $latBody, 'longitude' => $lonBody];
            $origemTipo = 'posicao';
        } elseif ($ultimaLat !== null && $ultimaLon !== null
            && ($emRota || ($idadePos !== null && $idadePos <= 1800))) {
            $origem = ['latitude' => $ultimaLat, 'longitude' => $ultimaLon];
            $origemTipo = 'posicao';
        } elseif (trim((string)$config['endereco_loja']) !== ''
            && ($geoLoja = entregasGeocodificar($conn, $p,
                (string)$config['endereco_loja']))) {
            $origem = ['latitude' => $geoLoja['latitude'],
                'longitude' => $geoLoja['longitude']];
            $origemTipo = 'loja';
        } elseif ($ultimaLat !== null && $ultimaLon !== null) {
            $origem = ['latitude' => $ultimaLat, 'longitude' => $ultimaLon];
            $origemTipo = 'posicao';
        }
        $calc = entregasRotaSugerida($rows, $origem);
        // Nova sugestão substitui a pendente do mesmo entregador/dia.
        $exec("UPDATE `{$p}entregas_rota_sugestoes`
                SET status = 'substituida', decidido_em = NOW()
               WHERE entregador_id = ? AND rota_data = ?
                 AND status = 'pendente'", [(int)$ent['id'], $data]);
        $exec("UPDATE `{$p}entregas_entregas` SET rota_sugerida_ordem = 0
               WHERE entregador_id = ? AND rota_data = ?",
            [(int)$ent['id'], $data]);
        $sugId = $exec("INSERT INTO `{$p}entregas_rota_sugestoes`
            (entregador_id, rota_data, ids_json, origem_tipo, origem_lat,
             origem_lon, distancia_total_km, sem_coordenada_json,
             status, criado_por_nome)
            VALUES (?,?,?,?,?,?,?,?, 'pendente', ?)",
            [(int)$ent['id'], $data, json_encode($calc['ordem_ids']),
             $origemTipo, $origem['latitude'] ?? null,
             $origem['longitude'] ?? null, $calc['distancia_total_km'],
             json_encode($calc['sem_coordenada_ids']), $criadoPor]);
        foreach ($calc['paradas'] as $paradaCalc) {
            $exec("UPDATE `{$p}entregas_entregas`
                    SET rota_sugerida_ordem = ? WHERE id = ?",
                [$paradaCalc['ordem_sugerida'], $paradaCalc['id']]);
        }
        $sug = ['id' => $sugId, 'entregador_id' => (int)$ent['id'],
            'rota_data' => $data, 'status' => 'pendente',
            'origem_tipo' => $origemTipo,
            'origem_lat' => $origem['latitude'] ?? null,
            'origem_lon' => $origem['longitude'] ?? null,
            'distancia_total_km' => $calc['distancia_total_km'],
            'ids_json' => json_encode($calc['ordem_ids']),
            'sem_coordenada_json' => json_encode($calc['sem_coordenada_ids']),
            'criado_por_nome' => $criadoPor,
            'created_at' => date('Y-m-d H:i:s')];
        $avisos = $calc['avisos'];
        if ($ignoradas) {
            $avisos[] = 'Fora da sugestão (não abertas deste entregador/dia): '
                . implode(', ', $ignoradas) . '.';
        }
        return [200, ['sugestao' => $sugestaoOut($sug, $calc),
            'ignoradas' => $ignoradas, 'avisos' => $avisos]];
    };
    // Aceitar grava a ordem sugerida em rota_ordem; recusar mantém a
    // ordem do entregador. Repetir a mesma decisão é idempotente.
    $decidirSugestao = function (array $ent, int $sugId, bool $aceitar,
            string $por)
        use ($one, $exec, $p, $err, $historico, $sugestaoOut, $sugestaoPendente) {
        $sug = $sugId ? $one("SELECT * FROM `{$p}entregas_rota_sugestoes`
                WHERE id = ? AND entregador_id = ? LIMIT 1",
                [$sugId, (int)$ent['id']])
            : $sugestaoPendente((int)$ent['id']);
        if (!$sug) return $err('Nenhuma sugestão de rota pendente.', 404);
        $statusAtual = (string)$sug['status'];
        if ($statusAtual !== 'pendente') {
            $mesma = ($statusAtual === 'aceita' && $aceitar)
                || ($statusAtual === 'recusada' && !$aceitar);
            if ($mesma) {
                return [200, ['sugestao' => $sugestaoOut($sug),
                    'ja_decidida' => true,
                    'avisos' => ['Sugestão já estava ' . $statusAtual
                        . ': nada foi duplicado.']]];
            }
            return $err('Sugestão já foi ' . $statusAtual
                . ': gere uma nova p/ mudar a ordem.', 409);
        }
        $ids = array_values(array_filter(array_map('intval',
            (array)json_decode((string)$sug['ids_json'], true))));
        foreach ($ids as $i => $entregaId) {
            if ($aceitar) {
                $exec("UPDATE `{$p}entregas_entregas`
                        SET rota_ordem = ?, rota_sugerida_ordem = 0
                       WHERE id = ? AND entregador_id = ?
                         AND status IN ('atribuida','a_caminho')",
                    [$i + 1, $entregaId, (int)$ent['id']]);
            }
            $historico($entregaId, $aceitar
                ? 'rota_sugerida_aceita' : 'rota_sugerida_recusada',
                $aceitar ? 'Ordem sugerida aceita (' . $por . '): parada '
                        . ($i + 1) . ' de ' . count($ids) . '.'
                    : 'Ordem sugerida recusada (' . $por
                        . '): mantida a ordem do entregador.');
        }
        $exec("UPDATE `{$p}entregas_entregas` SET rota_sugerida_ordem = 0
               WHERE entregador_id = ? AND rota_data = ?",
            [(int)$ent['id'], (string)$sug['rota_data']]);
        $novoStatus = $aceitar ? 'aceita' : 'recusada';
        $exec("UPDATE `{$p}entregas_rota_sugestoes`
                SET status = ?, decidido_em = NOW(), decidido_por = ?
               WHERE id = ?", [$novoStatus, mb_substr($por, 0, 160),
                (int)$sug['id']]);
        $sug['status'] = $novoStatus;
        $sug['decidido_em'] = date('Y-m-d H:i:s');
        $sug['decidido_por'] = $por;
        return [200, ['sugestao' => $sugestaoOut($sug),
            'aceita' => $aceitar,
            'avisos' => [$aceitar
                ? 'Ordem sugerida aplicada à rota.'
                : 'Ordem atual mantida.']]];
    };
    // Cadastro do entregador. Externo (Uber/99/iFood/outro): o
    // mínimo é o app — nome/telefone/whatsapp/veículo/placa/código
    // da corrida/solicitado_por são opcionais (nome padrão = app,
    // solicitado_por padrão = loja; o valor da corrida vai na
    // entrega/coleta, como taxa). Próprio continua exigindo nome.
    $validarEntregador = function (array $in, ?array $atual) use ($texto, $err) {
        $campo = fn(string $k, int $max) => array_key_exists($k, $in)
            ? $texto($in[$k], $max) : (string)($atual[$k] ?? '');
        $tipo = mb_strtolower(trim(array_key_exists('tipo', $in)
            ? (string)$in['tipo'] : (string)($atual['tipo'] ?? 'proprio')));
        if ($tipo === '') $tipo = 'proprio';
        if (!in_array($tipo, ['proprio', 'externo'], true)) {
            return $err('Tipo de entregador inválido: use próprio ou externo (Uber, 99, iFood ou outro).');
        }
        $ehExterno = $tipo === 'externo';
        $plataforma = '';
        if ($ehExterno) {
            $plataforma = entregasPlataformaNormalizar(
                array_key_exists('plataforma', $in) ? $in['plataforma']
                    : ($atual['plataforma'] ?? ''));
            if ($plataforma === '') {
                return $err('Escolha o app do entregador externo: Uber, 99, iFood ou outro.');
            }
        }
        $nome = array_key_exists('nome', $in) ? $texto($in['nome'], 160)
            : (string)($atual['nome'] ?? '');
        if ($nome === '' && $ehExterno) {
            $nome = entregasPlataformaRotulo($plataforma);
        }
        if ($nome === '') return $err('Informe o nome do entregador.');
        $app = array_key_exists('app_navegacao', $in) ? (string)$in['app_navegacao']
            : (string)($atual['app_navegacao'] ?? 'google');
        if (!in_array($app, ['google', 'waze', 'apple', 'outro'], true)) {
            if (!$ehExterno) {
                return $err('App de navegação inválido: escolha Google Maps, Waze, Apple Maps ou Outro.');
            }
            $app = 'google';
        }
        $disp = array_key_exists('disponibilidade', $in) ? (string)$in['disponibilidade']
            : (string)($atual['disponibilidade'] ?? 'disponivel');
        if (!in_array($disp, ['disponivel', 'em_rota', 'indisponivel', 'folga'], true)) {
            if (!$ehExterno) {
                return $err('Disponibilidade inválida: use disponível, em rota, indisponível ou folga.');
            }
            $disp = 'disponivel';
        }
        $solicitadoPor = mb_strtolower(trim(array_key_exists('solicitado_por', $in)
            ? (string)$in['solicitado_por']
            : (string)($atual['solicitado_por'] ?? 'loja')));
        if (!in_array($solicitadoPor, ['loja', 'cliente'], true)) {
            if (!$ehExterno) {
                return $err('Solicitado por inválido: use loja ou cliente.');
            }
            $solicitadoPor = 'loja';
        }
        // Aprovação do cadastro do APK pela rota admin existente.
        // Externo não usa o app da loja: nasce aprovado.
        $situacao = $ehExterno ? 'aprovado'
            : (array_key_exists('situacao_cadastro', $in)
                ? (string)$in['situacao_cadastro']
                : (string)($atual['situacao_cadastro'] ?? 'aprovado'));
        if (!in_array($situacao, ['pendente', 'aprovado', 'recusado'], true)) {
            return $err('Situação do cadastro inválida: use pendente, aprovado ou recusado.');
        }
        return ['nome' => $nome, 'telefone' => $campo('telefone', 30),
            'situacao_cadastro' => $situacao,
            'motivo_recusa' => $situacao === 'recusado' ? $campo('motivo_recusa', 500) : '',
            'tipo' => $tipo, 'plataforma' => $plataforma,
            'solicitado_por' => $solicitadoPor,
            'codigo_corrida' => $campo('codigo_corrida', 190),
            'whatsapp' => $campo('whatsapp', 30) ?: $campo('telefone', 30),
            'veiculo' => $campo('veiculo', 80),
            'placa' => mb_strtoupper($campo('placa', 16)),
            'disponibilidade' => $disp, 'app_navegacao' => $app,
            'ativo' => array_key_exists('ativo', $in) ? (!empty($in['ativo']) ? 1 : 0)
                : (int)($atual['ativo'] ?? 1),
            'maquininha_codigo' => $campo('maquininha_codigo', 60),
            'maquininha_empresa' => $campo('maquininha_empresa', 120),
            'observacoes' => $campo('observacoes', 500)];
    };
    // Destino da coleta: padrão loja (nome/endereço da empresa —
    // config endereco_loja/marca, que já caem p/ o emitente da
    // base via pmEmpresaBase; aqui reconfere se vier vazio).
    // Fornecedor exige nome; cliente/outro exigem nome ou endereço
    // (cliente sem nome usa o nome de quem entrega na coleta).
    // Devolve [tipo, nome, endereco] ou erro pronto.
    $resolverColetaDestino = function ($tipoIn, $nomeIn, $enderecoIn,
            string $clienteNome = '')
        use ($db, $inst, $config, $texto, $err) {
        $tipo = mb_strtolower(trim((string)($tipoIn ?? ''))) ?: 'loja';
        if (!in_array($tipo, ['loja', 'fornecedor', 'cliente', 'outro'], true)) {
            return $err('Destino da coleta inválido: use loja, fornecedor, cliente ou outro.');
        }
        $nome = $texto($nomeIn ?? '', 190);
        $endereco = $texto($enderecoIn ?? '', 500);
        if ($tipo === 'loja') {
            if ($nome === '') $nome = $texto($config['app_marca_nome'] ?? '', 190);
            if ($endereco === '') $endereco = $texto($config['endereco_loja'] ?? '', 500);
            if (($nome === '' || $endereco === '')
                    && function_exists('pmEmpresaBase')) {
                $empresa = pmEmpresaBase($db, (int)($inst['id'] ?? 0));
                if ($nome === '') $nome = $texto($empresa['nome'] ?? '', 190);
                if ($endereco === '') $endereco = $texto($empresa['endereco'] ?? '', 500);
            }
        } elseif ($tipo === 'fornecedor' && $nome === '') {
            return $err('Informe o nome do fornecedor de destino da coleta.');
        } elseif ($tipo === 'cliente' && $nome === '') {
            $nome = $texto($clienteNome, 190);
            if ($nome === '' && $endereco === '') {
                return $err('Informe o nome ou o endereço do cliente de destino da coleta.');
            }
        } elseif ($tipo === 'outro' && $nome === '' && $endereco === '') {
            return $err('Informe o nome ou o endereço do destino da coleta.');
        }
        return [$tipo, $nome, $endereco];
    };
    // Externo inline (criar/atribuir sem cadastro prévio): só o
    // app + o valor. Aceita entregador_externo{plataforma,valor},
    // plataforma_externa/entregador_plataforma/plataforma (com
    // entregador_tipo/tipo=externo) e valor_corrida/valor_externo/
    // valor/taxa_entrega. Reaproveita o cadastro ativo do app
    // (nome = app) ou cria um mínimo; nome/telefone/placa/código
    // da corrida/solicitado_por, se vierem, são gravados, nunca
    // exigidos. Devolve null (sem externo inline),
    // ['entregador_id'=>, 'valor'=>, 'plataforma'=>] ou erro pronto.
    $externoInline = function (array $body, bool $valorObrigatorio = true)
        use ($one, $exec, $p, $err, $dinheiro, $texto) {
        $sub = is_array($body['entregador_externo'] ?? null)
            ? $body['entregador_externo'] : [];
        $plataformaIn = $sub['plataforma'] ?? $body['plataforma_externa']
            ?? $body['entregador_plataforma'] ?? null;
        if ($plataformaIn === null
                && (mb_strtolower(trim((string)($body['entregador_tipo']
                        ?? $body['tipo_entregador'] ?? ''))) === 'externo'
                    || !empty($sub))) {
            $plataformaIn = $body['plataforma'] ?? '';
        }
        if ($plataformaIn === null && !$sub) return null;
        $plataforma = entregasPlataformaNormalizar($plataformaIn);
        if ($plataforma === '') {
            return $err('Escolha o app do entregador externo: Uber, 99, iFood ou outro.');
        }
        $valorIn = $sub['valor'] ?? $sub['valor_corrida'] ?? $sub['taxa_entrega']
            ?? $body['valor_corrida'] ?? $body['valor_externo']
            ?? $body['taxa_externo'] ?? $body['taxa_entrega'] ?? null;
        if (($valorIn === null || $valorIn === '') && $valorObrigatorio) {
            return $err('Informe o valor da corrida do '
                . entregasPlataformaRotulo($plataforma) . ' (pode ser 0).');
        }
        $valor = $valorIn === null || $valorIn === ''
            ? null : max(0, $dinheiro($valorIn));
        $solicitadoPor = mb_strtolower(trim((string)($sub['solicitado_por']
            ?? $body['solicitado_por'] ?? 'loja')));
        if (!in_array($solicitadoPor, ['loja', 'cliente'], true)) {
            $solicitadoPor = 'loja';
        }
        $nome = $texto($sub['nome'] ?? $body['entregador_nome'] ?? '', 160)
            ?: entregasPlataformaRotulo($plataforma);
        $existente = $one("SELECT * FROM `{$p}entregas_entregadores`
            WHERE tipo = 'externo' AND plataforma = ? AND ativo = 1
              AND COALESCE(solicitado_por,'loja') = ?
            ORDER BY id LIMIT 1", [$plataforma, $solicitadoPor]);
        if ($existente) {
            return ['entregador_id' => (int)$existente['id'],
                'valor' => $valor, 'plataforma' => $plataforma,
                'nome' => (string)$existente['nome']];
        }
        $telefone = $texto($sub['telefone'] ?? '', 30);
        $id = $exec("INSERT INTO `{$p}entregas_entregadores`
            (nome, telefone, whatsapp, veiculo, placa, disponibilidade,
             app_navegacao, tipo, plataforma, solicitado_por,
             codigo_corrida, ativo, observacoes, situacao_cadastro)
            VALUES (?,?,?,?,?,'disponivel','google','externo',?,?,?,1,'','aprovado')",
            [$nome, $telefone, $telefone,
             $texto($sub['veiculo'] ?? '', 80),
             mb_strtoupper($texto($sub['placa'] ?? '', 16)),
             $plataforma, $solicitadoPor,
             $texto($sub['codigo_corrida'] ?? $body['codigo_corrida'] ?? '', 190)]);
        return ['entregador_id' => $id, 'valor' => $valor,
            'plataforma' => $plataforma, 'nome' => $nome];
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
            'vales_total' => round((float)($r['vales_total'] ?? 0), 2),
            'taxas_total' => round((float)$r['taxas_total'], 2),
            'por_forma' => json_decode((string)($r['por_forma_json'] ?? '{}'), true) ?: [],
            'observacoes' => (string)$r['observacoes'],
            'conferido' => !isset($r['conferido']) || !empty($r['conferido']),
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
        // Vale gerado/aceito alocado nestas entregas já ficou com o
        // entregador: desconta do esperado em dinheiro do acerto.
        $valesTotal = 0.0;
        $idsPrevia = array_map(fn($x) => (int)$x['id'], $rows);
        if ($idsPrevia) {
            foreach ($all("SELECT detalhes_json FROM `{$p}entregas_vales`
                    WHERE entregador_id = ? AND status IN ('gerado','aceito','abatido')",
                    [$entregadorId]) as $vRow) {
                foreach ((array)json_decode((string)($vRow['detalhes_json'] ?? '[]'), true) as $d) {
                    if (in_array((int)($d['entrega_id'] ?? 0), $idsPrevia, true)) {
                        $valesTotal = round($valesTotal + (float)($d['valor'] ?? 0), 2);
                    }
                }
            }
        }
        $valesTotal = min($valesTotal, round($esperadoDinheiro, 2));
        return ['entregas' => $rows, 'entregas_qtd' => count($rows),
            'por_forma' => $porForma,
            'vales_total' => $valesTotal,
            'esperado_dinheiro_bruto' => round($esperadoDinheiro, 2),
            'esperado_dinheiro' => round($esperadoDinheiro - $valesTotal, 2),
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
            $tipo === 'proxima' => $config['whatsapp_template_proxima'],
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
            '{rastreio}' => '',
            '{endereco}' => trim((string)$entrega['endereco']
                . (!empty($entrega['numero']) ? ', ' . $entrega['numero'] : '')),
        ]);
        return ['ok' => true, 'telefone' => $tel, 'mensagem' => $mensagem,
            'link' => 'https://wa.me/' . $tel . '?text=' . rawurlencode($mensagem),
            'tipo' => $tipo];
    };

    // ---- saldo em mãos + vale do entregador ----
    // Dinheiro que já está com ele: recebido em dinheiro sem acerto
    // + troco confirmado em entrega aberta. Vale gerado/aceito
    // reserva esse saldo (alocado por entrega, FIFO); ao aceitar,
    // vira lançamento (despesa paga) + comprovante, e abate do
    // pagamento (líquido) e do esperado no acerto — sem duplicar.
    $fontesSaldo = function (int $entregadorId) use ($all, $p): array {
        $recebido = $all("SELECT id, codigo, valor_recebido, entregue_em
            FROM `{$p}entregas_entregas`
            WHERE entregador_id = ? AND status = 'entregue'
              AND forma_recebimento = 'dinheiro' AND acerto_id IS NULL
              AND COALESCE(valor_recebido, 0) > 0
            ORDER BY entregue_em, id", [$entregadorId]);
        $troco = $all("SELECT id, codigo, troco_a_levar, troco_confirmado_em
            FROM `{$p}entregas_entregas`
            WHERE entregador_id = ? AND status IN ('atribuida','a_caminho')
              AND troco_confirmado_em IS NOT NULL
              AND COALESCE(troco_a_levar, 0) > 0
            ORDER BY troco_confirmado_em, id", [$entregadorId]);
        return [$recebido, $troco];
    };
    $valesReservados = function (int $entregadorId) use ($all, $p): array {
        // Alocações já reservadas por entrega (vale gerado/aceito).
        $porEntrega = []; $total = 0.0;
        foreach ($all("SELECT valor, detalhes_json FROM `{$p}entregas_vales`
                WHERE entregador_id = ? AND status IN ('gerado','aceito')
              AND COALESCE(forma_pagamento,'dinheiro') <> 'pix'",
                [$entregadorId]) as $v) {
            $total = round($total + (float)$v['valor'], 2);
            foreach ((array)json_decode((string)($v['detalhes_json'] ?? '[]'), true) as $d) {
                $eid = (int)($d['entrega_id'] ?? 0);
                if ($eid) $porEntrega[$eid] = round(
                    ($porEntrega[$eid] ?? 0) + (float)($d['valor'] ?? 0), 2);
            }
        }
        return [$total, $porEntrega];
    };
    $saldoEmMaos = function (int $entregadorId, ?float $aPagar = null)
        use ($fontesSaldo, $valesReservados): array {
        [$recebido, $troco] = $fontesSaldo($entregadorId);
        [$reservado] = $valesReservados($entregadorId);
        $saldo = entregasSaldoEmMaos(
            array_sum(array_map(fn($r) => (float)$r['valor_recebido'], $recebido)),
            array_sum(array_map(fn($r) => (float)$r['troco_a_levar'], $troco)),
            $reservado, $aPagar);
        $saldo['recebido_qtd'] = count($recebido);
        $saldo['troco_qtd'] = count($troco);
        return $saldo;
    };
    $valeOut = function (array $v): array {
        $detalhes = (array)json_decode((string)($v['detalhes_json'] ?? '[]'), true);
        $valor = round((float)$v['valor'], 2);
        $out = ['id' => (int)$v['id'], 'codigo' => (string)$v['codigo'],
            'uuid' => $v['uuid'] ?? null,
            'entregador_id' => (int)$v['entregador_id'],
            'entregador_nome' => (string)$v['entregador_nome'],
            'valor' => $valor, 'valor_centavos' => entregasCentavos($valor),
            'solicitado_valor' => isset($v['solicitado_valor'])
                && $v['solicitado_valor'] !== null
                ? round((float)$v['solicitado_valor'], 2) : null,
            'status' => (string)$v['status'],
            'detalhes' => $detalhes,
            'pagamento_id' => empty($v['pagamento_id']) ? null : (int)$v['pagamento_id'],
            'mensagem_id' => empty($v['mensagem_id']) ? null : (int)$v['mensagem_id'],
            'gerado_em' => $v['gerado_em'] ?? null,
            'gerado_por' => (string)($v['gerado_por'] ?? ''),
            'aceito_em' => $v['aceito_em'] ?? null,
            'recusado_em' => $v['recusado_em'] ?? null,
            'recusa_motivo' => (string)($v['recusa_motivo'] ?? ''),
            'lancamento_id' => empty($v['lancamento_id']) ? null : (int)$v['lancamento_id'],
            'financeiro_status' => (string)($v['financeiro_status'] ?? 'pendente'),
            'observacoes' => (string)($v['observacoes'] ?? ''),
            'forma_pagamento' => (($v['forma_pagamento'] ?? 'dinheiro') === 'pix'
                ? 'pix' : 'dinheiro'),
            'forma_rotulo' => (($v['forma_pagamento'] ?? 'dinheiro') === 'pix'
                ? 'Pix' : 'Dinheiro (saldo em mãos)'),
            'pix_chave' => (string)($v['pix_chave'] ?? ''),
            'pix_titular' => (string)($v['pix_titular'] ?? ''),
            'resposta_texto' => (string)($v['resposta_texto'] ?? ''),
            'respondido_por' => (string)($v['respondido_por'] ?? ''),
            'respondido_em' => $v['respondido_em'] ?? null,
            'usuario_nome' => (string)($v['usuario_nome'] ?? ''),
            'abatido_em' => $v['abatido_em'] ?? null,
            'created_at' => $v['created_at'] ?? null];
        // Comprovante de pagamento do vale (app/Financeiro imprimem).
        $out['comprovante'] = in_array($out['status'], ['aceito', 'abatido'], true)
            ? ['numero' => $out['codigo'] ?: ('VALE-' . $out['id']),
                'tipo' => 'vale_entregador',
                'entregador_nome' => $out['entregador_nome'],
                'valor' => $valor, 'valor_centavos' => $out['valor_centavos'],
                'forma' => $out['forma_rotulo'],
                'aceito_em' => $out['aceito_em'],
                'lancamento_id' => $out['lancamento_id'],
                'origem' => $detalhes,
                'texto' => 'Comprovante de vale ' . ($out['codigo'] ?: $out['id'])
                    . ': ' . $out['entregador_nome'] . ' recebeu/ficou com R$ '
                    . number_format($valor, 2, ',', '.')
                    . ($out['forma_pagamento'] === 'pix'
                        ? ' por Pix' . ($out['pix_titular'] !== ''
                            ? ' (' . $out['pix_titular'] . ')' : '')
                        : ' em dinheiro (saldo das entregas/troco)')
                    . ', aceito em '
                    . (string)($out['aceito_em'] ?? '') . '. Abate do pagamento do entregador.']
            : null;
        return $out;
    };
    $mensagemCentral = function (int $entregadorId, string $textoMsg)
        use ($exec, $p): int {
        return $exec("INSERT INTO `{$p}entregas_mensagens`
            (entregador_id, canal, autor, texto, tipo, status)
            VALUES (?, 'central', 'central', ?, 'vale', 'enviado')",
            [$entregadorId, mb_substr($textoMsg, 0, 1000)]);
    };
    // Mensagens da loja (canal central, tipo mensagem/vale; alerta
    // tem fluxo próprio e chat com cliente não entra aqui).
    // Não lida = do entregador com lida_em nulo. Vale solicitado
    // chama atenção mesmo depois de a mensagem dele ser lida (só
    // sai quando o Financeiro gera/cancela): total sem duplicar a
    // mensagem do vale ainda não lida.
    $mensagemOut = fn(array $m): array => [
        'id' => (int)$m['id'],
        'entregador_id' => (int)$m['entregador_id'],
        'entrega_id' => empty($m['entrega_id']) ? null : (int)$m['entrega_id'],
        'autor' => (string)$m['autor'], 'texto' => (string)$m['texto'],
        'tipo' => (string)($m['tipo'] ?? 'mensagem'),
        'status' => (string)($m['status'] ?? 'enviado'),
        'enviado_por_nome' => (string)($m['enviado_por_nome'] ?? ''),
        'lida_em' => $m['lida_em'] ?? null,
        'nao_lida' => (string)$m['autor'] === 'entregador'
            && empty($m['lida_em']),
        'criado_em' => $m['created_at'] ?? null];
    $mensagensTotais = function () use ($one, $p, $config): array {
        $naoLidas = (int)($one("SELECT COUNT(*) AS n
            FROM `{$p}entregas_mensagens`
            WHERE canal = 'central' AND autor = 'entregador'
              AND tipo IN ('mensagem','vale') AND lida_em IS NULL")['n'] ?? 0);
        $vales = (int)($one("SELECT COUNT(*) AS n
            FROM `{$p}entregas_vales` WHERE status = 'solicitado'")['n'] ?? 0);
        $valesJaContados = (int)($one("SELECT COUNT(*) AS n
            FROM `{$p}entregas_vales` v
            JOIN `{$p}entregas_mensagens` m ON m.id = v.mensagem_id
            WHERE v.status = 'solicitado' AND m.autor = 'entregador'
              AND m.lida_em IS NULL")['n'] ?? 0);
        if (empty($config['vale_ativo'])) { $vales = 0; $valesJaContados = 0; }
        return ['nao_lidas' => $naoLidas, 'vales_solicitados' => $vales,
            'vale_ativo' => !empty($config['vale_ativo']),
            'total' => $naoLidas + max(0, $vales - $valesJaContados)];
    };
    // Gera o vale (Financeiro). Dinheiro: aloca FIFO do saldo em
    // mãos. Pix: adiantamento p/ a chave do entregador, sem tocar
    // no saldo em mãos (o dinheiro das entregas acerta normal);
    // nos dois, o aceite no app finaliza e abate do pagamento.
    // $valeRow null = vale novo direto do Financeiro.
    $gerarVale = function (array $ent, ?array $valeRow, $valorIn,
            string $por, string $obs = '', string $forma = 'dinheiro',
            string $resposta = '', string $pixChaveIn = '')
        use ($one, $exec, $p, $err, $dinheiro, $fontesSaldo,
             $valesReservados, $saldoEmMaos, $valeOut, $mensagemCentral,
             $usuarioId, $usuarioNome) {
        $entId = (int)$ent['id'];
        $forma = $forma === 'pix' ? 'pix' : 'dinheiro';
        $saldo = $saldoEmMaos($entId);
        $valor = $valorIn === null || $valorIn === ''
            ? ($forma === 'pix' ? 0.0 : $saldo['disponivel'])
            : round(max(0, $dinheiro($valorIn)), 2);
        if ($valor <= 0) {
            return $err($forma === 'pix'
                ? 'Informe o valor do vale Pix.'
                : 'Informe o valor do vale (saldo em mãos disponível: R$ '
                    . number_format($saldo['disponivel'], 2, ',', '.') . ').');
        }
        $pixChave = ''; $pixTitular = ''; $detalhes = [];
        if ($forma === 'pix') {
            $pixChave = mb_substr(trim($pixChaveIn !== '' ? $pixChaveIn
                : (string)($ent['chave_pagamento'] ?? '')), 0, 190);
            $pixTitular = mb_substr((string)($ent['pix_titular'] ?? ''), 0, 160);
            if ($pixChave === '') {
                return $err('Entregador sem chave Pix no cadastro: '
                    . 'peça p/ ele cadastrar no app (Perfil → Pix) ou informe a chave.', 409,
                    ['code' => 'PIX_SEM_CHAVE']);
            }
        } else {
            if ($valor > $saldo['disponivel'] + 0.005) {
                return $err('Vale de R$ ' . number_format($valor, 2, ',', '.')
                    . ' acima do saldo em mãos disponível (R$ '
                    . number_format($saldo['disponivel'], 2, ',', '.')
                    . ': recebido sem acerto + troco, menos vales já gerados).', 409,
                    ['code' => 'SALDO_INSUFICIENTE', 'saldo_em_maos' => $saldo]);
            }
            [$recebido, $troco] = $fontesSaldo($entId);
            [, $reservadoPorEntrega] = $valesReservados($entId);
            $falta = $valor;
            foreach (array_merge(
                    array_map(fn($r) => ['entrega_id' => (int)$r['id'],
                        'codigo' => (string)$r['codigo'], 'origem' => 'dinheiro_recebido',
                        'disponivel' => round((float)$r['valor_recebido']
                            - ($reservadoPorEntrega[(int)$r['id']] ?? 0), 2)], $recebido),
                    array_map(fn($r) => ['entrega_id' => (int)$r['id'],
                        'codigo' => (string)$r['codigo'], 'origem' => 'troco',
                        'disponivel' => round((float)$r['troco_a_levar']
                            - ($reservadoPorEntrega[(int)$r['id']] ?? 0), 2)], $troco))
                    as $fonte) {
                if ($falta <= 0.005) break;
                $usa = round(min($falta, max(0, $fonte['disponivel'])), 2);
                if ($usa <= 0) continue;
                $detalhes[] = ['entrega_id' => $fonte['entrega_id'],
                    'codigo' => $fonte['codigo'], 'origem' => $fonte['origem'],
                    'valor' => $usa];
                $falta = round($falta - $usa, 2);
            }
            if ($falta > 0.005) {
                return $err('Saldo em mãos mudou agora: confira e gere de novo.', 409,
                    ['code' => 'SALDO_INSUFICIENTE', 'saldo_em_maos' => $saldo]);
            }
        }
        $resposta = mb_substr(trim($resposta), 0, 1000);
        if ($valeRow) {
            $valeId = (int)$valeRow['id'];
            $exec("UPDATE `{$p}entregas_vales` SET valor = ?,
                    detalhes_json = ?, status = 'gerado',
                    forma_pagamento = ?, pix_chave = ?, pix_titular = ?,
                    resposta_texto = ?, respondido_por = ?,
                    respondido_em = NOW(),
                    gerado_em = NOW(), gerado_por = ?,
                    observacoes = ?, usuarios_id = ?, usuario_nome = ?
                   WHERE id = ?",
                [$valor, json_encode($detalhes, JSON_UNESCAPED_UNICODE),
                 $forma, $pixChave, $pixTitular, $resposta,
                 mb_substr($por, 0, 160),
                 mb_substr($por, 0, 160), mb_substr($obs, 0, 500),
                 $usuarioId ?: null, $usuarioNome, $valeId]);
        } else {
            $valeId = $exec("INSERT INTO `{$p}entregas_vales`
                (entregador_id, entregador_nome, valor, detalhes_json,
                 status, forma_pagamento, pix_chave, pix_titular,
                 resposta_texto, respondido_por, respondido_em,
                 gerado_em, gerado_por, observacoes,
                 usuarios_id, usuario_nome)
                VALUES (?,?,?,?, 'gerado', ?, ?, ?, ?, ?, NOW(),
                        NOW(), ?, ?, ?, ?)",
                [$entId, (string)$ent['nome'], $valor,
                 json_encode($detalhes, JSON_UNESCAPED_UNICODE),
                 $forma, $pixChave, $pixTitular, $resposta,
                 mb_substr($por, 0, 160),
                 mb_substr($por, 0, 160), mb_substr($obs, 0, 500),
                 $usuarioId ?: null, $usuarioNome]);
        }
        $codigo = 'VAL-' . str_pad((string)$valeId, 6, '0', STR_PAD_LEFT);
        $exec("UPDATE `{$p}entregas_vales` SET codigo = ? WHERE id = ?",
            [$codigo, $valeId]);
        $mensagemCentral($entId, 'Vale ' . $codigo . ' de R$ '
            . number_format($valor, 2, ',', '.')
            . ($forma === 'pix'
                ? ' por Pix gerado pelo Financeiro p/ a sua chave '
                    . $pixChave . '. Confira o recebimento e aceite no app '
                    . 'p/ finalizar; o valor abate do seu pagamento.'
                : ' gerado pelo Financeiro (dinheiro que já está com você). '
                    . 'Aceite no app p/ finalizar; o valor abate do seu pagamento.')
            . ($resposta !== '' ? ' Resposta da loja: ' . $resposta : ''));
        $vale = $one("SELECT * FROM `{$p}entregas_vales` WHERE id = ? LIMIT 1",
            [$valeId]);
        return [201, ['vale' => $valeOut($vale), 'saldo_em_maos' => $saldoEmMaos($entId),
            'avisos' => ['Vale ' . $codigo . ' gerado'
                . ($forma === 'pix' ? ' por Pix (envie p/ a chave ' . $pixChave . ')' : '')
                . ': aguardando o entregador aceitar no app.']]];
    };
    // Aceite do entregador finaliza: lançamento despesa paga
    // (adiantamento) idempotente + comprovante no valeOut.
    $lancarVale = function (array $vale)
        use ($db, $cfg, $ctxFull, $exec, $p): array {
        if (!empty($vale['lancamento_id'])) {
            return ['ok' => true, 'lancamento_id' => (int)$vale['lancamento_id'],
                'avisos' => []];
        }
        $valor = round((float)$vale['valor'], 2);
        $ehPix = (($vale['forma_pagamento'] ?? 'dinheiro') === 'pix');
        $payload = ['tipo' => 'despesa',
            'descricao' => pmDescricaoLancamento(['origem' => 'Vale entregador',
                'numero' => (string)$vale['codigo'],
                'forma' => $ehPix ? 'Pix' : 'Dinheiro',
                'contraparte' => (string)$vale['entregador_nome']]),
            'cliente_fornecedor' => mb_substr((string)$vale['entregador_nome'], 0, 255),
            'valor' => number_format($valor, 2, '.', ''),
            'data_vencimento' => date('Y-m-d'), 'parcelas' => 1,
            'forma_pagamento' => $ehPix ? 'Pix' : 'Dinheiro', 'pago' => true,
            'data_pagamento' => date('Y-m-d'),
            'observacoes' => '[Painel Master · Entregas e Delivery] Vale '
                . $vale['codigo'] . ' aceito pelo entregador: adiantamento '
                . ($ehPix
                    ? 'por Pix p/ a chave ' . (string)($vale['pix_chave'] ?? '')
                        . (!empty($vale['pix_titular'])
                            ? ' (' . $vale['pix_titular'] . ')' : '') . ', '
                    : 'em dinheiro do saldo em mãos (recebido das entregas/troco), ')
                . 'abate do pagamento do entregador. Origem: '
                . (string)($vale['detalhes_json'] ?? '')];
        $r = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'lancamentos', $payload);
        $criados = $r['data']['data'] ?? null;
        if (!$r['ok'] || !is_array($criados) || !$criados) {
            $exec("UPDATE `{$p}entregas_vales`
                   SET financeiro_status = 'pendente' WHERE id = ?",
                [(int)$vale['id']]);
            return ['ok' => false, 'lancamento_id' => null,
                'avisos' => ['Vale aceito, mas o lançamento ainda não foi gerado na base (HTTP '
                    . $r['status'] . '). Gere pelo Financeiro sem duplicar.']];
        }
        $l = array_values($criados)[0];
        $exec("UPDATE `{$p}entregas_vales` SET lancamento_id = ?,
                financeiro_status = 'pago' WHERE id = ?",
            [(int)($l['id'] ?? 0) ?: null, (int)$vale['id']]);
        return ['ok' => true, 'lancamento_id' => (int)($l['id'] ?? 0),
            'avisos' => []];
    };

    // ---- saiu p/ entrega na origem (OS/venda) + próxima da fila ----
    $marcarSaiuOrigem = function (array $e) use ($one, $exec, $p, $config,
            $historico): array {
        $avisos = [];
        if (empty($config['marcar_saiu_origem'])) return $avisos;
        if ((string)($e['modalidade'] ?? 'entrega') === 'coleta') return $avisos;
        $tipo = (string)($e['origem_tipo'] ?? '');
        $oid = (int)($e['origem_id'] ?? 0);
        if (!$oid || !in_array($tipo, ['os', 'venda', 'pdv'], true)) return $avisos;
        try {
            if ($tipo === 'os') {
                $nome = mb_substr(trim((string)$config['os_status_saiu']) ?: 'Saiu para entrega', 0, 45);
                $os = $one('SELECT * FROM os WHERE idOs = ? LIMIT 1', [$oid]);
                if (!$os) return $avisos;
                if (array_key_exists('status_id', $os)) {
                    $atual = !empty($os['status_id']) ? $one(
                        'SELECT * FROM os_status WHERE id = ? LIMIT 1',
                        [(int)$os['status_id']]) : null;
                    if ($atual && in_array((string)$atual['etapa'],
                            ['faturada', 'cancelada'], true)) {
                        $historico((int)$e['id'], 'origem_saiu_ignorado',
                            'OS #' . $oid . ' está ' . $atual['nome']
                            . ': status não alterado ao sair p/ entrega.');
                        return $avisos;
                    }
                    $st = $one('SELECT * FROM os_status WHERE nome = ? LIMIT 1', [$nome]);
                    if (!$st) {
                        $ordem = (int)($one('SELECT COALESCE(MAX(ordem),0) AS m FROM os_status')['m'] ?? 0) + 1;
                        $stId = $exec('INSERT INTO os_status (nome, etapa, cor, ordem, listar, ativo)
                                       VALUES (?, ?, ?, ?, 1, 1)',
                            [$nome, 'finalizada', 'info', $ordem]);
                        $st = ['id' => $stId, 'nome' => $nome];
                    }
                    if ((int)($os['status_id'] ?? 0) !== (int)$st['id']) {
                        $exec('UPDATE os SET status_id = ? WHERE idOs = ?',
                            [(int)$st['id'], $oid]);
                        try {
                            $exec('INSERT INTO os_historico
                                   (os_id, status_anterior_id, status_novo_id,
                                    usuarios_id, data_hora, origem)
                                   VALUES (?,?,?,?,NOW(), ?)',
                                [$oid, !empty($os['status_id']) ? (int)$os['status_id'] : null,
                                 (int)$st['id'], null, 'api']);
                        } catch (Throwable $ex) { /* histórico acessório */ }
                        $historico((int)$e['id'], 'origem_saiu',
                            'OS #' . $oid . ' marcada "' . $nome . '" no MapOS.');
                        $avisos[] = 'OS #' . $oid . ' marcada "' . $nome . '".';
                    }
                } elseif (array_key_exists('status', $os)
                        && !in_array(mb_strtolower((string)$os['status']),
                            ['faturado', 'cancelado'], true)
                        && (string)$os['status'] !== $nome) {
                    $exec('UPDATE os SET status = ? WHERE idOs = ?', [$nome, $oid]);
                    $historico((int)$e['id'], 'origem_saiu',
                        'OS #' . $oid . ' marcada "' . $nome . '" no MapOS.');
                    $avisos[] = 'OS #' . $oid . ' marcada "' . $nome . '".';
                }
            } else {
                $nome = mb_substr(trim((string)$config['venda_status_saiu']) ?: 'Saiu para entrega', 0, 45);
                $venda = $one('SELECT idVendas, status, faturado FROM vendas WHERE idVendas = ? LIMIT 1', [$oid]);
                if (!$venda) return $avisos;
                if (!empty($venda['faturado'])
                        || mb_strtolower((string)$venda['status']) === 'cancelado') {
                    $historico((int)$e['id'], 'origem_saiu_ignorado',
                        'Venda #' . $oid . ' faturada/cancelada: status não alterado ao sair p/ entrega.');
                    return $avisos;
                }
                if ((string)$venda['status'] !== $nome) {
                    $exec('UPDATE vendas SET status = ? WHERE idVendas = ?', [$nome, $oid]);
                    $historico((int)$e['id'], 'origem_saiu',
                        'Venda #' . $oid . ' marcada "' . $nome . '" no MapOS.');
                    $avisos[] = 'Venda #' . $oid . ' marcada "' . $nome . '".';
                }
            }
        } catch (Throwable $ex) {
            $historico((int)$e['id'], 'origem_saiu_erro',
                'Não foi possível marcar saiu p/ entrega na origem '
                . $tipo . ' #' . $oid . ' agora.');
        }
        return $avisos;
    };
    // Rota aberta do entregador na ordem (sugestão pendente não
    // manda — só a aceita, que já virou rota_ordem).
    $rotaAberta = function (int $entregadorId) use ($all, $p): array {
        if (!$entregadorId) return [];
        return $all("SELECT * FROM `{$p}entregas_entregas`
            WHERE entregador_id = ? AND modalidade IN ('entrega','coleta')
              AND status IN ('atribuida','a_caminho')
            ORDER BY rota_data, (rota_ordem = 0), rota_ordem,
                     (prazo IS NULL), prazo, id", [$entregadorId]);
    };
    // Atual/próxima: seleção manual do entregador manda.
    $atualDaRota = function (int $entregadorId)
        use ($one, $p, $rotaAberta): ?array {
        if (!$entregadorId) return null;
        $entRow = $one("SELECT entrega_atual_id FROM `{$p}entregas_entregadores`
            WHERE id = ? LIMIT 1", [$entregadorId]);
        $sel = !empty($entRow['entrega_atual_id'])
            ? (int)$entRow['entrega_atual_id'] : null;
        return entregasAtualDaRota($rotaAberta($entregadorId), $sel);
    };
    $proximaDaFila = $atualDaRota;
    // Grava a atual/próxima selecionada (null limpa).
    $selecionarAtual = function (int $entregadorId, ?int $entregaId)
        use ($exec, $p): void {
        $exec("UPDATE `{$p}entregas_entregadores`
               SET entrega_atual_id = ?, entrega_atual_em = NOW()
              WHERE id = ?", [$entregaId, $entregadorId]);
    };
    // Avisa o cliente SÓ quando a entrega dele vira a próxima (uma
    // vez). WhatsApp oficial das Integrações se ligado; senão fica
    // registrado pendente + link manual (nunca avisa antes).
    $avisarProxima = function (int $entregadorId)
        use ($db, $cfg, $instId, $one, $exec, $p, $config, $historico,
             $proximaDaFila, $whatsappLink): array {
        if (empty($config['aviso_proxima_ativo']) || !$entregadorId) return [];
        $e = $proximaDaFila($entregadorId);
        // Só quando é a atual/próxima E o entregador marcou como
        // iniciada. Aceitar a rota ou virar a próxima sem iniciar
        // não avisa ninguém.
        if (!$e || !entregasClienteDeveAvisarProxima($e, $e)) return [];
        $rastreioTxt = !empty($e['rastreio_token_hash'])
            ? 'Acompanhe pelo link de rastreio enviado pela loja.' : '';
        $mensagem = strtr((string)$config['whatsapp_template_proxima'], [
            '{cliente}' => (string)$e['cliente_nome'],
            '{entrega}' => (string)$e['codigo'],
            '{codigo}' => (string)$e['codigo_confirmacao'],
            '{entregador}' => (string)($e['entregador_nome'] ?: 'nosso entregador'),
            '{previsao}' => !empty($e['prazo'])
                ? date('d/m/Y H:i', strtotime((string)$e['prazo'])) : 'em breve',
            '{valor}' => 'R$ ' . number_format((float)$e['valor_a_receber'], 2, ',', '.'),
            '{rastreio}' => $rastreioTxt,
        ]);
        $statusAviso = 'pendente_manual'; $avisos = [];
        if (function_exists('integracoesWhatsAppEnviar')) {
            [$okWa, $msgWa] = integracoesWhatsAppEnviar($db, $cfg, $instId,
                (string)$e['cliente_telefone'], $mensagem,
                [(string)$e['cliente_nome'], (string)$e['codigo'],
                 (string)($e['entregador_nome'] ?: 'nosso entregador')]);
            if ($okWa) {
                $statusAviso = 'enviado_whatsapp';
                $avisos[] = 'Cliente avisado no WhatsApp: entrega é a próxima da fila.';
            } else {
                $avisos[] = 'Aviso de próxima da fila não enviado automaticamente: '
                    . $msgWa;
            }
        }
        $exec("UPDATE `{$p}entregas_entregas`
               SET cliente_avisado_proxima_em = NOW(), cliente_aviso_status = ?
              WHERE id = ? AND cliente_avisado_proxima_em IS NULL",
            [$statusAviso, (int)$e['id']]);
        $historico((int)$e['id'], 'cliente_aviso_proxima',
            'Entrega virou a próxima da fila: cliente '
            . ($statusAviso === 'enviado_whatsapp'
                ? 'avisado pelo WhatsApp oficial.'
                : 'a avisar (link manual na tela).'));
        $wa = $whatsappLink($e, 'saiu');
        return ['entrega_id' => (int)$e['id'], 'status' => $statusAviso,
            'whatsapp_link' => $wa['ok'] ? $wa['link'] : null,
            'mensagem' => $mensagem, 'avisos' => $avisos];
    };
    // Saiu p/ entrega: origem no MapOS + aviso se for a próxima.
    // $avisarCliente só quando foi o ENTREGADOR que marcou a
    // atual/próxima como iniciada (app iniciar/evento/selecionar
    // já iniciada/concluir p/ próxima já iniciada). Loja marcando
    // "a caminho" na tela ou aceitar a rota não avisa o cliente.
    $aoSairEntrega = function (array $e, bool $avisarCliente = false)
        use ($marcarSaiuOrigem, $avisarProxima): array {
        $avisos = $marcarSaiuOrigem($e);
        if (!$avisarCliente) return $avisos;
        $aviso = $avisarProxima((int)($e['entregador_id'] ?? 0));
        return array_merge($avisos, (array)($aviso['avisos'] ?? []));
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
                    entregador_nome = '', status = 'aguardando', rota_ordem = 0,
                    oferta_expira_em = NULL, etapa_app = '', aceita_em = NULL
                WHERE id = ?", [$id]);
            return;
        }
        $rotaData = (string)($entrega['rota_data'] ?: date('Y-m-d'));
        $ordem = $ordemRota ?? (int)($one("SELECT COALESCE(MAX(rota_ordem),0) AS m
            FROM `{$p}entregas_entregas`
            WHERE entregador_id = ? AND rota_data = ? AND id <> ?",
            [(int)$ent['id'], $rotaData, $id])['m'] ?? 0) + 1;
        // Trocou o entregador: nova oferta do zero (atribuida aguardando
        // aceite), mesmo se estava a_caminho com outro.
        $trocou = (int)($entrega['entregador_id'] ?? 0) !== (int)$ent['id'];
        $novoStatus = !$trocou && (string)$entrega['status'] === 'a_caminho'
            ? 'a_caminho' : 'atribuida';
        $limparOferta = $trocou ? 1 : 0;
        $exec("UPDATE `{$p}entregas_entregas` SET entregador_id = ?, entregador_nome = ?,
                status = ?, rota_ordem = ?, atribuida_em = NOW(), motivo = '',
                oferta_expira_em = CASE WHEN ? = 1 THEN NULL ELSE oferta_expira_em END,
                etapa_app = CASE WHEN ? = 1 THEN '' ELSE etapa_app END,
                aceita_em = CASE WHEN ? = 1 THEN NULL ELSE aceita_em END
            WHERE id = ?", [(int)$ent['id'], (string)$ent['nome'], $novoStatus, $ordem,
                $limparOferta, $limparOferta, $limparOferta, $id]);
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
    // Valor a pagar por entrega entregue: regra da tabela (entregador/
    // modalidade/bairro/distância/urgência, mais específica vence;
    // fixo, por km ou percentual do cobrado — 1.8.11m) SUBSTITUI a
    // taxa cobrada do cliente — nunca soma os dois (sem duplicar).
    // Sem regra: reaproveita a taxa_entrega; retirada sem regra = 0.
    // A tela fica no Financeiro (Faturamento); aqui é só o cálculo.
    $valorPagamentoEntrega = function (array $e) use ($all, $p, $normalizar): array {
        $modalidade = (string)($e['modalidade'] ?? 'entrega') ?: 'entrega';
        $bairro = $normalizar((string)($e['bairro'] ?? ''));
        $dist = isset($e['distancia_km']) && $e['distancia_km'] !== null && $e['distancia_km'] !== ''
            ? (float)$e['distancia_km'] : null;
        $urgencia = (string)($e['prioridade'] ?? 'normal');
        $entregadorId = (int)($e['entregador_id'] ?? 0);
        $melhor = null; $melhorScore = -1;
        foreach ($all("SELECT * FROM `{$p}entregas_tarifas` WHERE ativo = 1") as $t) {
            $regraEntregador = !empty($t['entregador_id']) ? (int)$t['entregador_id'] : 0;
            if ($regraEntregador !== 0 && $regraEntregador !== $entregadorId) continue;
            if ((string)$t['modalidade'] !== '' && (string)$t['modalidade'] !== $modalidade) continue;
            if ((string)$t['urgencia'] !== '' && (string)$t['urgencia'] !== $urgencia) continue;
            $bairroRegra = $normalizar((string)$t['bairro']);
            if ($bairroRegra !== '' && $bairroRegra !== $bairro) continue;
            $ateKm = $t['distancia_ate_km'] === null ? null : (float)$t['distancia_ate_km'];
            if ($ateKm !== null && ($dist === null || $dist > $ateKm)) continue;
            $score = ($regraEntregador !== 0 ? 16 : 0)
                + ($bairroRegra !== '' ? 8 : 0) + ((string)$t['urgencia'] !== '' ? 4 : 0)
                + ($ateKm !== null ? 2 : 0) + ((string)$t['modalidade'] !== '' ? 1 : 0);
            if ($score > $melhorScore
                || ($score === $melhorScore && $melhor !== null
                    && ($ateKm ?? PHP_FLOAT_MAX) < ($melhor['distancia_ate_km'] === null
                        ? PHP_FLOAT_MAX : (float)$melhor['distancia_ate_km']))) {
                $melhor = $t; $melhorScore = $score;
            }
        }
        if ($melhor) {
            $calc = entregasValorTarifa($melhor, $e);
            return ['valor' => $calc['valor'], 'origem' => 'tabela',
                'tarifa_id' => (int)$melhor['id'],
                'tarifa_nome' => (string)$melhor['nome'],
                'tipo_calculo' => $calc['tipo_calculo'],
                'base_calculo' => $calc['base_calculo'],
                'valor_unitario' => $calc['valor_unitario'],
                'detalhe' => $calc['detalhe']];
        }
        if ($modalidade === 'retirada') {
            return ['valor' => 0.0, 'origem' => 'sem_tarifa', 'tarifa_id' => null,
                'tarifa_nome' => '', 'tipo_calculo' => 'fixo',
                'base_calculo' => null, 'valor_unitario' => 0.0, 'detalhe' => ''];
        }
        return ['valor' => round(max(0, (float)($e['taxa_entrega'] ?? 0)), 2),
            'origem' => 'taxa', 'tarifa_id' => null, 'tarifa_nome' => '',
            'tipo_calculo' => 'fixo', 'base_calculo' => null,
            'valor_unitario' => round(max(0, (float)($e['taxa_entrega'] ?? 0)), 2),
            'detalhe' => 'taxa cobrada do cliente'];
    };
    $pagamentoOut = function (array $r) use ($all, $p): array {
        $itens = $all("SELECT entrega_id, codigo, modalidade, bairro, distancia_km,
                prioridade, valor, origem_valor, entregue_em,
                tipo_calculo, base_calculo, valor_unitario
            FROM `{$p}entregas_pagamentos_itens` WHERE pagamento_id = ?
            ORDER BY entregue_em, id", [(int)$r['id']]);
        foreach ($itens as &$it) {
            $it['entrega_id'] = (int)$it['entrega_id'];
            $it['valor'] = round((float)$it['valor'], 2);
            $it['distancia_km'] = $it['distancia_km'] === null ? null : round((float)$it['distancia_km'], 2);
            $it['tipo_calculo'] = (string)($it['tipo_calculo'] ?? 'fixo') ?: 'fixo';
            $it['base_calculo'] = isset($it['base_calculo']) && $it['base_calculo'] !== null
                ? round((float)$it['base_calculo'], 2) : null;
            $it['valor_unitario'] = isset($it['valor_unitario']) && $it['valor_unitario'] !== null
                ? round((float)$it['valor_unitario'], 2) : null;
        }
        unset($it);
        return ['id' => (int)$r['id'], 'codigo' => (string)$r['codigo'], 'uuid' => $r['uuid'],
            'entregador_id' => (int)$r['entregador_id'],
            'entregador_nome' => (string)$r['entregador_nome'],
            'inicio' => $r['inicio'], 'fim' => $r['fim'],
            'entregas_qtd' => (int)$r['entregas_qtd'],
            'total' => round((float)$r['total'], 2),
            'vale_abatido' => round((float)($r['vale_abatido'] ?? 0), 2),
            'vale_abatido_centavos' => entregasCentavos($r['vale_abatido'] ?? 0),
            'liquido_dinheiro' => isset($r['liquido_dinheiro'])
                && $r['liquido_dinheiro'] !== null
                ? round((float)$r['liquido_dinheiro'], 2)
                : round((float)$r['total'] - (float)($r['vale_abatido'] ?? 0), 2),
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
        $liquidoPag = isset($pag['liquido_dinheiro'])
            && $pag['liquido_dinheiro'] !== null
            ? round((float)$pag['liquido_dinheiro'], 2)
            : round((float)$pag['total'] - (float)($pag['vale_abatido'] ?? 0), 2);
        if ($liquidoPag <= 0) {
            $exec("UPDATE `{$p}entregas_pagamentos` SET financeiro_status = ? WHERE id = ?",
                [(float)($pag['vale_abatido'] ?? 0) > 0 ? 'pago' : 'sem_lancamento', $pagId]);
            return ['ok' => true, 'lancamento_id' => null,
                'avisos' => [(float)($pag['vale_abatido'] ?? 0) > 0
                    ? 'Pagamento coberto pelo vale aceito: nada sai do caixa.'
                    : 'Pagamento sem valor: nenhum lançamento gerado.']];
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
            'valor' => number_format($liquidoPag, 2, '.', ''),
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
    // Usuário do sistema vinculado (1.8.11m): existe e está ativo?
    // baseUsuarioPorId já devolve null p/ situacao desativada.
    $usuarioVinculado = function (array $ent) use ($conn): ?array {
        $uid = (int)($ent['usuario_id'] ?? 0);
        if ($uid <= 0 || !function_exists('baseUsuarioPorId')) return null;
        return baseUsuarioPorId($conn, $uid);
    };
    $vinculoOk = function (array $ent) use ($usuarioVinculado): bool {
        return empty($ent['usuario_id']) || $usuarioVinculado($ent) !== null;
    };
    // Entregador do token do app (isolamento: só os dados dele).
    // Usuário vinculado desativado/excluído revoga o token na hora.
    $entregadorDoToken = function () use ($one, $exec, $p, $body, $query, $vinculoOk): ?array {
        $token = trim((string)($body['token'] ?? $query['token'] ?? ''));
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
        $ent = $one("SELECT * FROM `{$p}entregas_entregadores`
            WHERE token_hash = ? AND ativo = 1 LIMIT 1", [hash('sha256', $token)]);
        if (!$ent || empty($ent['token_expira_em'])
            || strtotime((string)$ent['token_expira_em']) <= time()) return null;
        if (!$vinculoOk($ent)) {
            $exec("UPDATE `{$p}entregas_entregadores` SET token_hash = '',
                    token_expira_em = NULL WHERE id = ?", [(int)$ent['id']]);
            return null;
        }
        return $ent;
    };
    // Valida vínculo pedido no corpo: [usuario_id|null, erro|null].
    // Campo é usuario_vinculo_id: usuario_id do corpo é o usuário
    // da sessão da tela. Sem a chave, mantém o vínculo atual.
    $validarVinculo = function (array $ent, array $in)
        use ($one, $p, $conn, $err): array {
        if (!array_key_exists('usuario_vinculo_id', $in)) {
            return [!empty($ent['usuario_id']) ? (int)$ent['usuario_id'] : null, null, false];
        }
        $uid = (int)($in['usuario_vinculo_id'] ?? 0);
        if ($uid <= 0) return [null, null, true];
        $usuario = function_exists('baseUsuarioPorId')
            ? baseUsuarioPorId($conn, $uid) : null;
        if (!$usuario) {
            return [null, $err('Usuário do sistema não encontrado ou desativado. Escolha outro.'), true];
        }
        $outro = $one("SELECT id, nome FROM `{$p}entregas_entregadores`
            WHERE usuario_id = ? AND id <> ? LIMIT 1", [$uid, (int)$ent['id']]);
        if ($outro) {
            return [null, $err('Este usuário já está vinculado ao entregador '
                . $outro['nome'] . '. Desvincule lá antes.', 409), true];
        }
        return [$uid, null, true];
    };
    // Estado do acesso p/ a tela (nunca devolve código/hash/senha).
    $acessoOut = function (array $ent) use ($usuarioVinculado): array {
        $usuario = $usuarioVinculado($ent);
        return ['entregador_id' => (int)$ent['id'],
            'nome' => (string)$ent['nome'], 'login' => (string)($ent['login'] ?? ''),
            'tem_acesso' => !empty($ent['login']) && !empty($ent['senha_hash']),
            'tem_codigo_acesso' => !empty($ent['codigo_acesso_hash']),
            'codigo_acesso_gerado_em' => $ent['codigo_acesso_gerado_em'] ?? null,
            'usuario_id' => !empty($ent['usuario_id']) ? (int)$ent['usuario_id'] : null,
            'usuario_nome' => $usuario ? (string)($usuario['nome'] ?? '') : '',
            'usuario_ativo' => empty($ent['usuario_id']) ? null : $usuario !== null,
            'token_ativo' => !empty($ent['token_hash']) && !empty($ent['token_expira_em'])
                && strtotime((string)$ent['token_expira_em']) > time(),
            'token_expira_em' => $ent['token_expira_em'] ?? null,
            'chave_pagamento' => (string)($ent['chave_pagamento'] ?? '')];
    };
    $perfilEntregador = fn(array $ent): array => [
        'id' => (int)$ent['id'], 'nome' => (string)$ent['nome'],
        'login' => (string)($ent['login'] ?? ''),
        'telefone' => (string)$ent['telefone'], 'whatsapp' => (string)$ent['whatsapp'],
        'celular' => (string)$ent['telefone'],
        'email' => (string)($ent['email'] ?? ''),
        'cpf' => (string)($ent['cpf'] ?? ''),
        'data_nascimento' => $ent['data_nascimento'] ?? null,
        'endereco' => (string)($ent['endereco'] ?? ''),
        'situacao_cadastro' => (string)($ent['situacao_cadastro'] ?? 'aprovado') ?: 'aprovado',
        'motivo_recusa' => (string)($ent['motivo_recusa'] ?? ''),
        'online' => !empty($ent['online']),
        'veiculo' => (string)$ent['veiculo'], 'placa' => (string)$ent['placa'],
        'veiculo_modelo' => (string)($ent['veiculo_modelo'] ?? ''),
        'veiculo_cor' => (string)($ent['veiculo_cor'] ?? ''),
        'veiculo_ano' => isset($ent['veiculo_ano']) && $ent['veiculo_ano'] !== null
            ? (int)$ent['veiculo_ano'] : null,
        'app_navegacao' => (string)$ent['app_navegacao'],
        'disponibilidade' => (string)$ent['disponibilidade'],
        'chave_pagamento' => (string)($ent['chave_pagamento'] ?? ''),
        'chave_pix' => (string)($ent['chave_pagamento'] ?? ''),
        'pix_tipo' => (string)($ent['pix_tipo'] ?? ''),
        'pix_titular' => (string)($ent['pix_titular'] ?? ''),
        'pix_documento' => (string)($ent['pix_documento'] ?? ''),
        'maquininha_codigo' => (string)($ent['maquininha_codigo'] ?? ''),
        'maquininha' => ['codigo' => (string)($ent['maquininha_codigo'] ?? ''),
            'empresa' => (string)($ent['maquininha_empresa'] ?? '')],
        'maquininha_empresa' => (string)($ent['maquininha_empresa'] ?? '')];
    // APK: pendente/recusado entra e completa cadastro, mas não
    // recebe corrida (fila/oferta vazias, aceite/evento recusados).
    $cadastroAprovado = fn(array $ent): bool =>
        ((string)($ent['situacao_cadastro'] ?? 'aprovado') ?: 'aprovado') === 'aprovado';
    $erroCadastro = function (array $ent) use ($err) {
        $sit = (string)($ent['situacao_cadastro'] ?? 'aprovado') ?: 'aprovado';
        return $err($sit === 'recusado'
            ? 'Cadastro recusado'
                . (!empty($ent['motivo_recusa']) ? ': ' . $ent['motivo_recusa'] : '')
                . '. Corrija os documentos e fale com a central.'
            : 'Cadastro em análise. Você recebe corridas depois da aprovação da central.',
            403, ['situacao_cadastro' => $sit]);
    };
    // Foto base64 validada (mesma regra do concluir): [b64,mime,bytes]
    // ou erro pronto [$status,$payload].
    $validarFotoApp = function (string $fotoB64) use ($config, $err) {
        $fotoB64 = trim($fotoB64);
        if (str_starts_with($fotoB64, 'data:')) {
            $fotoB64 = (string)preg_replace('/^data:[^;]+;base64,/', '', $fotoB64);
        }
        if ($fotoB64 === '') return $err('Envie a foto.');
        $bin = base64_decode($fotoB64, true);
        if ($bin === false || $bin === '') return $err('Foto inválida. Tire de novo.');
        if (strlen($bin) > $config['foto_max_kb'] * 1024) {
            return $err('Foto grande demais (máx. ' . $config['foto_max_kb'] . ' KB).');
        }
        $mime = str_starts_with($bin, "\xFF\xD8\xFF") ? 'image/jpeg'
            : (str_starts_with($bin, "\x89PNG") ? 'image/png'
            : (str_starts_with($bin, 'RIFF') ? 'image/webp' : ''));
        if ($mime === '') return $err('Foto inválida: use JPEG, PNG ou WebP.');
        return [base64_encode($bin), $mime, strlen($bin)];
    };
    // Oferta atual: atribuída e não aceita. O prazo começa quando o
    // app vê a oferta (atribuição antiga p/ rota futura não expira
    // sozinha); vencido sem aceite, volta p/ aguardando sem entregador.
    $ofertaAtual = function (array $ent) use ($one, $exec, $p, $config, $historico,
        $entregaOut, $valorPagamentoEntrega): ?array {
        // Off-line = parou de trabalhar: sem oferta nova.
        if (empty($ent['online'])) return null;
        $e = $one("SELECT e.*, v.codigo AS viagem_codigo
            FROM `{$p}entregas_entregas` e
            LEFT JOIN `{$p}entregas_viagens` v ON v.id = e.viagem_id
            WHERE e.entregador_id = ? AND e.modalidade IN ('entrega','coleta')
              AND e.status IN ('atribuida','a_caminho') AND e.aceita_em IS NULL
            ORDER BY e.rota_data, e.rota_ordem, e.prazo, e.id LIMIT 1",
            [(int)$ent['id']]);
        if (!$e) return null;
        $expira = !empty($e['oferta_expira_em'])
            ? strtotime((string)$e['oferta_expira_em']) : false;
        if ($expira !== false && $expira <= time()) {
            $exec("UPDATE `{$p}entregas_entregas` SET entregador_id = NULL,
                    entregador_nome = '', status = 'aguardando', rota_ordem = 0,
                    oferta_expira_em = NULL, etapa_app = '' WHERE id = ?",
                [(int)$e['id']]);
            $historico((int)$e['id'], 'oferta_expirada',
                'Oferta expirou sem aceite de ' . $ent['nome'] . '; voltou p/ a fila.');
            return null;
        }
        if ($expira === false) {
            $expira = time() + (int)$config['app_tempo_oferta_seg'];
            $exec("UPDATE `{$p}entregas_entregas` SET oferta_expira_em = ?
                   WHERE id = ?", [date('Y-m-d H:i:s', $expira), (int)$e['id']]);
            $e['oferta_expira_em'] = date('Y-m-d H:i:s', $expira);
        }
        $out = $entregaOut(array_merge($e, [
            'entregador_app' => $ent['app_navegacao'],
            'entregador_tipo' => $ent['tipo'] ?? 'proprio',
            'entregador_plataforma' => $ent['plataforma'] ?? '',
            'entregador_solicitado_por' => $ent['solicitado_por'] ?? 'loja',
            'entregador_maquininha_codigo' => $ent['maquininha_codigo'] ?? '',
            'entregador_maquininha_empresa' => $ent['maquininha_empresa'] ?? '']));
        $out['mostrar_valor_entrega'] = !empty($config['app_mostrar_valor_entrega']);
        if ($out['mostrar_valor_entrega']) {
            $ganho = $valorPagamentoEntrega($e)['valor'];
            $out['ganho'] = $ganho;
            $out['ganho_centavos'] = entregasCentavos($ganho);
        }
        $out['expira_em'] = $e['oferta_expira_em'];
        $out['tempo_restante_seg'] = max(0, $expira - time());
        return $out;
    };
    // Pendente da loja sem entregador (aguardando): o entregador
    // assume pela busca/fila do app. UPDATE com a condição na
    // cláusula = quem chegar primeiro leva; o outro relê e vê que
    // já tem dono (sem corrida duplicada).
    $assumirDisponivel = function (array $ent, int $id) use ($one, $exec, $p, $historico): bool {
        $e = $one("SELECT * FROM `{$p}entregas_entregas` WHERE id = ? LIMIT 1", [$id]);
        if (!$e || (string)$e['status'] !== 'aguardando'
            || !empty($e['entregador_id'])
            || !in_array((string)($e['modalidade'] ?? 'entrega'), ['entrega', 'coleta'], true)) return false;
        $rotaData = (string)($e['rota_data'] ?? '') !== ''
            ? (string)$e['rota_data'] : date('Y-m-d');
        $ordem = (int)($one("SELECT COALESCE(MAX(rota_ordem),0) AS m
            FROM `{$p}entregas_entregas`
            WHERE entregador_id = ? AND rota_data = ?",
            [(int)$ent['id'], $rotaData])['m'] ?? 0) + 1;
        $exec("UPDATE `{$p}entregas_entregas` SET entregador_id = ?,
                entregador_nome = ?, status = 'atribuida', rota_ordem = ?,
                atribuida_em = NOW(), oferta_expira_em = NULL
               WHERE id = ? AND status = 'aguardando'
                 AND entregador_id IS NULL AND modalidade IN ('entrega','coleta')",
            [(int)$ent['id'], (string)$ent['nome'], $ordem, $id]);
        $depois = $one("SELECT entregador_id FROM `{$p}entregas_entregas`
            WHERE id = ? LIMIT 1", [$id]);
        if ((int)($depois['entregador_id'] ?? 0) !== (int)$ent['id']) return false;
        $historico($id, 'atribuida',
            'Assumida por ' . $ent['nome'] . ' no app (estava aguardando na loja).');
        return true;
    };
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
            'entregas/pagamentos', 'entregas/pagamento/vale_gerar',
            'entregas/pagamento/vales', 'entregas/pagamento/vale_cancelar',
            'entregas/pagamento/vale_financeiro_gerar',
            'entregas/acesso/definir', 'entregas/acesso/revogar',
            'entregas/acesso/status', 'entregas/acesso/codigo',
            'entregas/acesso/vincular_usuario', 'entregas/usuarios',
            'entregas/acerto/exportar'];
        // Pagamento/conferência do entregador moram no Financeiro
        // (1.8.11m): pmFaturamentoFinanceiro equivale a admin aqui.
        $rotasFinanceiro = ['entregas/pagamento/tabela',
            'entregas/pagamento/tabela_salvar', 'entregas/pagamento/tabela_excluir',
            'entregas/pagamento/listar', 'entregas/pagamento/gerar',
            'entregas/pagamento/financeiro_gerar', 'entregas/pagamentos',
            'entregas/pagamento/vale_gerar', 'entregas/pagamento/vales',
            'entregas/pagamento/vale_cancelar',
            'entregas/pagamento/vale_financeiro_gerar',
            'entregas/acerto', 'entregas/acertos', 'entregas/acerto/fechar',
            'entregas/acerto/financeiro_gerar', 'entregas/acerto/exportar',
            'entregas/entregadores'];
        $podeFinanceiro = in_array($route, $rotasFinanceiro, true)
            && inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmFaturamentoFinanceiro');
        if (in_array($route, $rotasAdmin, true)) {
            if (!$ehAdmin() && !$podeFinanceiro) return $err('Esta ação exige administrador de Entregas (pmEntregasAdmin) ou Financeiro (pmFaturamentoFinanceiro). Peça a um administrador.', 403);
        } elseif (!$podeOperar() && !$podeFinanceiro) {
            // Alerta da tela de pedido: pmPedidos também pode enviar/
            // ver status e listar entregadores (reconfere no caso).
            $rotasAlerta = ['entregas/alerta_enviar', 'entregas/alertas',
                'entregas/entregadores'];
            $podeAlerta = in_array($route, $rotasAlerta, true)
                && (inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmPedidos')
                    || inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmPedidosCriar'));
            if (!$podeAlerta) {
                return $err('Sem permissão para Entregas (pmEntregas). Peça a um administrador para liberar no grupo do usuário.', 403);
            }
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
             tipo, plataforma, solicitado_por, codigo_corrida, ativo, observacoes,
             situacao_cadastro, motivo_recusa, maquininha_codigo, maquininha_empresa)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
            [$dados['nome'], $dados['telefone'], $dados['whatsapp'], $dados['veiculo'],
             $dados['placa'], $dados['disponibilidade'], $dados['app_navegacao'],
             $dados['tipo'], $dados['plataforma'], $dados['solicitado_por'],
             $dados['codigo_corrida'], $dados['ativo'], $dados['observacoes'],
              $dados['situacao_cadastro'], $dados['motivo_recusa'],
              $dados['maquininha_codigo'], $dados['maquininha_empresa']]);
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
                ativo = ?, observacoes = ?, situacao_cadastro = ?,
                motivo_recusa = ?, maquininha_codigo = ?,
                maquininha_empresa = ? WHERE id = ?",
            [$dados['nome'], $dados['telefone'], $dados['whatsapp'], $dados['veiculo'],
             $dados['placa'], $dados['disponibilidade'], $dados['app_navegacao'],
             $dados['tipo'], $dados['plataforma'], $dados['solicitado_por'],
             $dados['codigo_corrida'], $dados['ativo'], $dados['observacoes'],
              $dados['situacao_cadastro'], $dados['motivo_recusa'],
              $dados['maquininha_codigo'], $dados['maquininha_empresa'], $id]);
        if (isset($body['situacao_cadastro'])
            && (string)($atual['situacao_cadastro'] ?? 'aprovado') !== $dados['situacao_cadastro']) {
            $acessoLog($id, (string)($atual['login'] ?? ''), 'cadastro_' . $dados['situacao_cadastro'],
                'por ' . ($usuarioNome ?: 'admin')
                . ($dados['motivo_recusa'] !== '' ? ': ' . $dados['motivo_recusa'] : ''));
        }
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
        $modalidade = mb_strtolower(trim((string)($body['modalidade'] ?? 'entrega')));
        if (!in_array($modalidade, ['entrega', 'retirada', 'coleta'], true)) {
            return $err('Modalidade inválida: use entrega, retirada ou coleta.');
        }
        $ehRetirada = $modalidade === 'retirada';
        $ehColeta = $modalidade === 'coleta';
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
            return $err($ehColeta
                ? 'Informe o nome de quem entrega na coleta (cliente/fornecedor).'
                : 'Cliente obrigatório: selecione o cliente cadastrado ou informe o nome de quem vai receber.');
        }
        if ($endereco === '' && !$ehRetirada) {
            return $err($ehColeta
                ? 'Informe o endereço da coleta (rua/avenida de onde o motoboy vai buscar).'
                : 'Informe o endereço de entrega (rua/avenida). Sem endereço o entregador não tem para onde ir.');
        }
        // Destino da coleta (padrão: loja). Fora da coleta, vazio.
        $coletaDestinoTipo = ''; $coletaDestinoNome = ''; $coletaDestinoEndereco = '';
        if ($ehColeta) {
            $destTipoIn = $body['coleta_destino_tipo'] ?? $body['destino_tipo'] ?? '';
            $destNomeIn = $body['coleta_destino_nome'] ?? $body['destino_nome'] ?? '';
            if (trim((string)$destNomeIn) === ''
                    && mb_strtolower(trim((string)$destTipoIn)) === 'fornecedor'
                    && $origemTipo === 'compra') {
                $destNomeIn = $clienteNome;
            }
            $destino = $resolverColetaDestino($destTipoIn, $destNomeIn,
                $body['coleta_destino_endereco'] ?? $body['destino_endereco'] ?? '',
                $clienteNome);
            if (isset($destino[0]) && is_int($destino[0])) return $destino;
            [$coletaDestinoTipo, $coletaDestinoNome, $coletaDestinoEndereco] = $destino;
        }
        $valorReceber = max(0, round((float)($valorReceber ?? 0), 2));
        // Troco a levar: nota que o cliente vai entregar (troco_para)
        // ou valor direto; entregador confirma antes de sair.
        $trocoParaIn = isset($body['troco_para']) && $body['troco_para'] !== ''
            ? max(0, $dinheiro($body['troco_para'])) : null;
        if ($trocoParaIn !== null && $trocoParaIn > 0
            && $trocoParaIn < $valorReceber) {
            return $err('Troco para (R$ '
                . number_format($trocoParaIn, 2, ',', '.')
                . ') é menor que o valor a receber (R$ '
                . number_format($valorReceber, 2, ',', '.') . ').');
        }
        $trocoALevar = $ehRetirada ? 0.0 : entregasTrocoALevar(
            $valorReceber, $trocoParaIn, $body['troco_a_levar'] ?? null);
        if ($trocoALevar > 0) {
            $avisos[] = 'Troco a levar: R$ '
                . number_format($trocoALevar, 2, ',', '.')
                . ' (entregador confirma antes de sair).';
        }
        $distancia = isset($body['distancia_km']) && $body['distancia_km'] !== ''
            ? round(max(0, (float)str_replace(',', '.', (string)$body['distancia_km'])), 2) : null;
        // Externo sem cadastro prévio: só app + valor da corrida
        // (valor vira a taxa; sem nome/telefone/placa/código).
        $externo = null;
        if (!$ehRetirada && empty($body['entregador_id'])) {
            $externo = $externoInline($body);
            if (is_array($externo) && isset($externo[0])
                    && is_int($externo[0])) return $externo;
        } elseif ($ehRetirada
                && (!empty($body['plataforma_externa'])
                    || !empty($body['entregador_externo']))) {
            return $err('Retirada na loja não tem entregador: o cliente retira no balcão.');
        }
        $valorCorridaIn = $body['valor_corrida'] ?? $body['valor_externo']
            ?? $body['taxa_externo'] ?? null;
        if ($ehRetirada) {
            $taxa = 0.0;
            $taxaOrigem = 'retirada';
        } elseif ($externo) {
            $taxa = round((float)$externo['valor'], 2);
            $taxaOrigem = 'externo';
        } elseif ($valorCorridaIn !== null && $valorCorridaIn !== '') {
            $taxa = max(0, $dinheiro($valorCorridaIn));
            $taxaOrigem = 'externo';
        } elseif (array_key_exists('taxa_entrega', $body) && $body['taxa_entrega'] !== null && $body['taxa_entrega'] !== '') {
            $taxa = max(0, $dinheiro($body['taxa_entrega']));
            $taxaOrigem = 'manual';
        } else {
            // Coleta calcula como entrega (bairro/distância/padrão).
            $sim = $simularTaxa($bairro, $distancia, $valorReceber);
            $taxa = $sim['taxa'];
            $taxaOrigem = $sim['origem'];
            if ($taxa > 0) $avisos[] = 'Taxa ' . ($ehColeta ? 'da coleta' : 'de entrega')
                . ' calculada: R$ '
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
        if (!$entregadorId && $externo) {
            $entregadorId = (int)$externo['entregador_id'];
        }
        if (!$entregadorId && $viagem && !empty($viagem['entregador_id'])) {
            $entregadorId = (int)$viagem['entregador_id'];
        }
        // Um único entregador ativo (próprio, aprovado, não
        // indisponível): a entrega nova já nasce dele e aparece na
        // fila/busca do app, sem a loja precisar atribuir na mão.
        $autoAtribuida = false;
        if (!$entregadorId && !$ehRetirada) {
            $ativos = $all("SELECT id, nome FROM `{$p}entregas_entregadores`
                WHERE ativo = 1 AND COALESCE(tipo,'proprio') = 'proprio'
                  AND COALESCE(situacao_cadastro,'aprovado') = 'aprovado'
                  AND COALESCE(disponibilidade,'disponivel') <> 'indisponivel'
                ORDER BY id LIMIT 2");
            if (count($ativos) === 1) {
                $entregadorId = (int)$ativos[0]['id'];
                $autoAtribuida = true;
            }
        }
        $entregadorNome = '';
        $status = 'aguardando';
        if ($entregadorId) {
            $ent = $one("SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1", [$entregadorId]);
            if (!$ent) return $err('Entregador não encontrado. Selecione de novo na lista.', 404);
            if (empty($ent['ativo'])) return $err('Entregador desativado: escolha outro ou reative o cadastro.');
            // Externo já cadastrado: o valor da corrida é o outro
            // campo mínimo (não calcula taxa de bairro p/ o app).
            if ((string)($ent['tipo'] ?? 'proprio') === 'externo'
                    && !$externo && $taxaOrigem !== 'externo'
                    && !(array_key_exists('taxa_entrega', $body)
                        && $body['taxa_entrega'] !== null
                        && $body['taxa_entrega'] !== '')) {
                return $err('Informe o valor da corrida do '
                    . entregasPlataformaRotulo((string)($ent['plataforma'] ?? ''))
                    . ' (pode ser 0).');
            }
            if ((string)($ent['tipo'] ?? 'proprio') === 'externo'
                    && $taxaOrigem === 'manual') {
                $taxaOrigem = 'externo';
            }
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
             endereco, numero, complemento, bairro, cidade, cep, referencia,
             coleta_destino_tipo, coleta_destino_nome, coleta_destino_endereco,
             distancia_km,
             valor_a_receber, taxa_entrega, taxa_origem, prioridade, prazo, rota_data, rota_ordem,
             status, entregador_id, entregador_nome, observacoes, codigo_confirmacao,
             usuarios_id, criado_por_nome, atribuida_em, itens_resumo,
             troco_para, troco_a_levar)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
            [$uuid !== '' ? $uuid : null, $origemTipo, $origemId, $origemRef,
             $modalidade, $viagemId, $viagemOrdem,
             $clienteId, $clienteNome, $telefone, $endereco, $numero, $complemento,
             $bairro, $cidade, $cep, $texto($body['referencia'] ?? '', 190),
             $coletaDestinoTipo, $coletaDestinoNome, $coletaDestinoEndereco,
             $distancia,
             $valorReceber, $taxa, $taxaOrigem, $prioridade, $prazo, $rotaData, $rotaOrdem,
             $status, $entregadorId, $entregadorNome,
             $texto($body['observacoes'] ?? '', 2000) ?: null, $codigoConfirmacao,
             $usuarioId ?: null, $usuarioNome,
             $entregadorId ? date('Y-m-d H:i:s') : null,
             $itensResumo !== '' ? $itensResumo : null,
              $ehRetirada ? null : $trocoParaIn, $trocoALevar]);
        $codigo = 'ENT-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT);
        $exec("UPDATE `{$p}entregas_entregas` SET codigo = ? WHERE id = ?", [$codigo, $id]);
        $historico($id, 'criada', $ehColeta
            ? 'Coleta criada (' . $codigo . ', ' . $origemTipo
                . ($origemId ? ' #' . $origemId : '') . '): buscar com '
                . $clienteNome . ', entregar em '
                . ($coletaDestinoNome !== '' ? $coletaDestinoNome
                    : $coletaDestinoTipo) . '.'
                . ($viagem ? ' Viagem ' . $viagem['codigo'] . '.' : '')
            : ($ehRetirada ? 'Retirada ' : 'Entrega ') . $codigo
                . ' criada (' . $origemTipo . ($origemId ? ' #' . $origemId : '')
                . ') para ' . $clienteNome . '.'
                . ($viagem ? ' Viagem ' . $viagem['codigo'] . '.' : ''));
        if ($entregadorId) $historico($id, 'atribuida', $autoAtribuida
            ? 'Atribuída automaticamente a ' . $entregadorNome . ' (único entregador ativo).'
            : 'Atribuída a ' . $entregadorNome . ' na criação.');
        if ($autoAtribuida) $avisos[] = ($ehColeta ? 'Coleta' : 'Entrega')
            . ' atribuída automaticamente a '
            . $entregadorNome . ' (único entregador ativo).';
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
            $modalidadeFiltro = mb_strtolower(trim((string)$query['modalidade']));
            if (!in_array($modalidadeFiltro, ['entrega', 'retirada', 'coleta'], true)) {
                return $err('Modalidade inválida: use entrega, retirada ou coleta.');
            }
            $where[] = 'e.modalidade = ?'; $params[] = $modalidadeFiltro;
        }
        if (!empty($query['viagem_id'])) {
            $where[] = 'e.viagem_id = ?'; $params[] = (int)$query['viagem_id'];
        }
        if (!empty($query['data']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$query['data'])) {
            $where[] = 'e.rota_data = ?'; $params[] = (string)$query['data'];
        }
        if (!empty($query['busca'])) {
            $where[] = '(e.cliente_nome LIKE ? OR e.codigo LIKE ? OR e.bairro LIKE ?
                         OR e.cliente_telefone LIKE ? OR e.coleta_destino_nome LIKE ?
                         OR CAST(e.origem_id AS CHAR) = ?)';
            $b = '%' . (string)$query['busca'] . '%';
            array_push($params, $b, $b, $b, $b, $b, (string)$query['busca']);
        }
        $rows = $all("SELECT e.*, en.app_navegacao AS entregador_app,
                en.tipo AS entregador_tipo, en.plataforma AS entregador_plataforma,
                en.solicitado_por AS entregador_solicitado_por,
                en.maquininha_codigo AS entregador_maquininha_codigo,
                en.maquininha_empresa AS entregador_maquininha_empresa,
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
    case 'entregas/resumo_externo': {
        $id = (int)($query['id'] ?? $query['entrega_id'] ?? $body['id'] ?? 0);
        $r = $id ? $buscarEntrega($id) : null;
        if (!$r) return $err('Entrega não encontrada nesta base. Atualize a fila e tente de novo.', 404);
        $out = $entregaOut($r);
        return [200, ['resumo_externo' => $out['resumo_externo'],
            'codigo' => $out['codigo'], 'modalidade' => $out['modalidade']]];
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
            'modalidade' => $out['modalidade'],
            'coleta_destino_tipo' => $out['coleta_destino_tipo'],
            'coleta_destino_nome' => $out['coleta_destino_nome'],
            'coleta_destino_endereco' => $out['coleta_destino_endereco'],
            'viagem_id' => $out['viagem_id'],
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
            ? mb_strtolower(trim((string)$body['modalidade'])) : $modalidadeAtual;
        if (!in_array($modalidadeNova, ['entrega', 'retirada', 'coleta'], true)) {
            return $err('Modalidade inválida: use entrega, retirada ou coleta.');
        }
        $trocouModalidade = $modalidadeNova !== $modalidadeAtual;
        if ($trocouModalidade
            && !in_array((string)$atual['status'], ['aguardando', 'atribuida'], true)) {
            return $err('Só dá para trocar a modalidade enquanto está '
                . 'aguardando ou atribuída.', 409);
        }
        $enderecoFinal = array_key_exists('endereco', $body)
            ? $texto($body['endereco'], 255) : (string)$atual['endereco'];
        if ($modalidadeNova !== 'retirada' && $enderecoFinal === '') {
            return $err($modalidadeNova === 'coleta'
                ? 'Informe o endereço da coleta (rua/avenida de onde o motoboy vai buscar).'
                : 'Informe o endereço de entrega (rua/avenida). Sem endereço o entregador não tem para onde ir.');
        }
        // Destino final da coleta (ou vazio fora dela). Troca
        // envolvendo coleta e edição do destino: só aguardando.
        $clienteNomeFinal = array_key_exists('cliente_nome', $body)
            ? $texto($body['cliente_nome'], 190) : (string)$atual['cliente_nome'];
        $destinoAtual = [(string)($atual['coleta_destino_tipo'] ?? ''),
            (string)($atual['coleta_destino_nome'] ?? ''),
            (string)($atual['coleta_destino_endereco'] ?? '')];
        $destinoFinal = ['', '', ''];
        if ($modalidadeNova === 'coleta') {
            $destino = $resolverColetaDestino(
                $body['coleta_destino_tipo'] ?? $body['destino_tipo']
                    ?? ($modalidadeAtual === 'coleta' ? $destinoAtual[0] : ''),
                $body['coleta_destino_nome'] ?? $body['destino_nome']
                    ?? ($modalidadeAtual === 'coleta' ? $destinoAtual[1] : ''),
                $body['coleta_destino_endereco'] ?? $body['destino_endereco']
                    ?? ($modalidadeAtual === 'coleta' ? $destinoAtual[2] : ''),
                $clienteNomeFinal);
            if (isset($destino[0]) && is_int($destino[0])) return $destino;
            $destinoFinal = $destino;
        }
        $mudouDestino = $destinoFinal !== $destinoAtual;
        if ((($trocouModalidade
                    && ($modalidadeNova === 'coleta' || $modalidadeAtual === 'coleta'))
                || ($modalidadeNova === 'coleta' && $mudouDestino))
            && (string)$atual['status'] !== 'aguardando') {
            return $err('Coleta e destino só mudam enquanto está aguardando.', 409);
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
        if ($trocouModalidade) {
            $sets[] = '`modalidade` = ?'; $params[] = $modalidadeNova;
        }
        if ($mudouDestino) {
            $sets[] = '`coleta_destino_tipo` = ?'; $params[] = $destinoFinal[0];
            $sets[] = '`coleta_destino_nome` = ?'; $params[] = $destinoFinal[1];
            $sets[] = '`coleta_destino_endereco` = ?'; $params[] = $destinoFinal[2];
        }
        $valorCorridaIn = $body['valor_corrida'] ?? $body['valor_externo']
            ?? $body['taxa_externo'] ?? null;
        if ($modalidadeNova === 'retirada') {
            // Retirada: taxa sempre 0, sem entregador, fora de viagem/rota.
            $sets[] = '`taxa_entrega` = 0';
            $sets[] = "`taxa_origem` = 'retirada'";
            if ($trocouModalidade) {
                if (!array_key_exists('troco_para', $body)
                        && !array_key_exists('troco_a_levar', $body)
                        && !array_key_exists('valor_a_receber', $body)) {
                    $sets[] = '`troco_para` = NULL';
                    $sets[] = '`troco_a_levar` = 0';
                }
                $sets[] = '`entregador_id` = NULL';
                $sets[] = "`entregador_nome` = ''";
                $sets[] = "`status` = 'aguardando'";
                $sets[] = '`rota_ordem` = 0';
                $sets[] = '`viagem_id` = NULL';
                $sets[] = '`viagem_ordem` = 0';
            }
        } elseif ($valorCorridaIn !== null && $valorCorridaIn !== '') {
            // Valor da corrida do externo (app já escolhido).
            $sets[] = '`taxa_entrega` = ?'; $params[] = max(0, $dinheiro($valorCorridaIn));
            $sets[] = "`taxa_origem` = 'externo'";
        } elseif (array_key_exists('taxa_entrega', $body)
                && $body['taxa_entrega'] !== null && $body['taxa_entrega'] !== '') {
            $sets[] = '`taxa_entrega` = ?'; $params[] = max(0, $dinheiro($body['taxa_entrega']));
            $sets[] = "`taxa_origem` = 'manual'";
        } elseif ($trocouModalidade && $modalidadeAtual === 'retirada') {
            // Saindo da retirada (taxa 0) p/ entrega/coleta: calcula
            // como entrega. Entrega<->coleta mantém a taxa atual.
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
        if (array_key_exists('troco_para', $body)
            || array_key_exists('troco_a_levar', $body)
            || array_key_exists('valor_a_receber', $body)) {
            $valorFinal = array_key_exists('valor_a_receber', $body)
                ? max(0, $dinheiro($body['valor_a_receber']))
                : round((float)$atual['valor_a_receber'], 2);
            $trocoParaFinal = array_key_exists('troco_para', $body)
                ? ($body['troco_para'] === '' || $body['troco_para'] === null
                    ? null : max(0, $dinheiro($body['troco_para'])))
                : (isset($atual['troco_para']) && $atual['troco_para'] !== null
                    ? round((float)$atual['troco_para'], 2) : null);
            if ($trocoParaFinal !== null && $trocoParaFinal > 0
                && $trocoParaFinal < $valorFinal
                && !array_key_exists('troco_a_levar', $body)) {
                return $err('Troco para (R$ '
                    . number_format($trocoParaFinal, 2, ',', '.')
                    . ') é menor que o valor a receber (R$ '
                    . number_format($valorFinal, 2, ',', '.') . ').');
            }
            $trocoALevarNovo = $modalidadeNova === 'retirada' ? 0.0
                : entregasTrocoALevar($valorFinal, $trocoParaFinal,
                    $body['troco_a_levar'] ?? null);
            $sets[] = '`troco_para` = ?';
            $params[] = $modalidadeNova === 'retirada' ? null : $trocoParaFinal;
            $sets[] = '`troco_a_levar` = ?'; $params[] = $trocoALevarNovo;
            if (abs($trocoALevarNovo
                    - round((float)($atual['troco_a_levar'] ?? 0), 2)) > 0.005) {
                // Valor mudou: confirmação anterior não vale mais.
                $sets[] = '`troco_confirmado_em` = NULL';
                $sets[] = '`troco_confirmado_valor` = NULL';
                $sets[] = "`troco_confirmado_por` = ''";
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
        // Externo sem cadastro: só app + valor da corrida.
        $externo = null;
        if (!$entregadorId
                && (string)($atual['modalidade'] ?? 'entrega') !== 'retirada') {
            $externo = $externoInline($body);
            if (is_array($externo) && isset($externo[0])
                    && is_int($externo[0])) return $externo;
            if ($externo) $entregadorId = (int)$externo['entregador_id'];
        }
        if ($entregadorId && (string)($atual['modalidade'] ?? 'entrega') === 'retirada') {
            return $err('Retirada na loja não tem entregador: o cliente retira no balcão.');
        }
        if (!$entregadorId) {
            $exec("UPDATE `{$p}entregas_entregas` SET entregador_id = NULL, entregador_nome = '',
                    status = 'aguardando', rota_ordem = 0, oferta_expira_em = NULL,
                    etapa_app = '', aceita_em = NULL WHERE id = ?", [$id]);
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
        $novoStatus = (int)($atual['entregador_id'] ?? 0) === $entregadorId
            && (string)$atual['status'] === 'a_caminho' ? 'a_caminho' : 'atribuida';
        $rotaData = (string)($atual['rota_data'] ?: date('Y-m-d'));
        $ordem = (int)$atual['rota_ordem'];
        if ((int)($atual['entregador_id'] ?? 0) !== $entregadorId || $ordem <= 0) {
            $ordem = (int)($one("SELECT COALESCE(MAX(rota_ordem),0) AS m
                FROM `{$p}entregas_entregas` WHERE entregador_id = ? AND rota_data = ? AND id <> ?",
                [$entregadorId, $rotaData, $id])['m'] ?? 0) + 1;
        }
        // Valor da corrida do externo vira a taxa (inline já exige;
        // cadastrado, se informado atualiza, senão mantém a taxa).
        $valorCorridaIn = $body['valor_corrida'] ?? $body['valor_externo']
            ?? $body['taxa_externo'] ?? $body['taxa_entrega'] ?? null;
        $valorCorrida = $externo ? $externo['valor']
            : ((string)($ent['tipo'] ?? 'proprio') === 'externo'
                && $valorCorridaIn !== null && $valorCorridaIn !== ''
                ? max(0, $dinheiro($valorCorridaIn)) : null);
        $exec("UPDATE `{$p}entregas_entregas` SET entregador_id = ?, entregador_nome = ?,
                status = ?, rota_ordem = ?, atribuida_em = NOW(), motivo = '',
                aceita_em = NULL, nova_atribuicao_em = NOW(),
                oferta_expira_em = NULL,
                taxa_entrega = CASE WHEN ? IS NULL THEN taxa_entrega ELSE ? END,
                taxa_origem = CASE WHEN ? IS NULL THEN taxa_origem ELSE 'externo' END,
                etapa_app = CASE WHEN ? = 'a_caminho' THEN etapa_app ELSE '' END
               WHERE id = ?",
            [$entregadorId, (string)$ent['nome'], $novoStatus, $ordem,
             $valorCorrida, $valorCorrida, $valorCorrida, $novoStatus, $id]);
        $historico($id, 'atribuida', 'Atribuída a ' . $ent['nome'] . '.'
            . ($valorCorrida !== null
                ? ' Valor da corrida: R$ '
                    . number_format($valorCorrida, 2, ',', '.') . '.' : ''));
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
                    oferta_expira_em = NULL, etapa_app = '', aceita_em = NULL,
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
            $bloqueioTroco = $trocoBloqueio($atual, $body,
                (string)$atual['entregador_nome']
                    . ' (confirmado na loja por '
                    . ($usuarioNome ?: 'loja') . ')');
            if ($bloqueioTroco) return $bloqueioTroco;
            $exec("UPDATE `{$p}entregas_entregas` SET status = 'a_caminho',
                    saiu_em = NOW(), motivo = '',
                    etapa_app = CASE WHEN COALESCE(etapa_app,'') = ''
                        THEN 'em_rota' ELSE etapa_app END
                   WHERE id = ?", [$id]);
            $ent = $one("SELECT id FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1",
                [(int)$atual['entregador_id']]);
            if ($ent) $exec("UPDATE `{$p}entregas_entregadores`
                SET disponibilidade = 'em_rota' WHERE id = ?", [(int)$atual['entregador_id']]);
            $historico($id, 'a_caminho',
                ((string)($atual['modalidade'] ?? 'entrega') === 'coleta'
                    ? 'Saiu para a coleta com ' : 'Saiu para entrega com ')
                . $atual['entregador_nome'] . '.');
            $avisosSaiu = $aoSairEntrega($buscarEntrega($id) ?: $atual);
            $detalhe = $detalheEntrega($id);
            $wa = $whatsappLink($atual, 'saiu');
            return [200, ['entrega' => $detalhe,
                'whatsapp' => $wa['ok'] ? $wa : null,
                'avisos' => array_merge($avisosSaiu,
                    $wa['ok'] ? [] : [$wa['erro']])]];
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
        }
        $recebidoPor = $texto($body['recebido_por'] ?? $body['assinatura_nome'] ?? '', 160)
            ?: (string)($atual['recebido_por'] ?? '');
        $assinatura = $texto($body['assinatura_nome'] ?? $body['recebido_por'] ?? '', 160)
            ?: (string)($atual['assinatura_nome'] ?? '');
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
        }
        // Mínimo p/ concluir: basta UM dos exigidos na config
        // (código OU foto OU assinatura nome/desenho).
        $desenhoIn = trim((string)($body['assinatura_desenho'] ?? ''));
        $desenhoValido = false;
        if ($desenhoIn !== '') {
            $binDesenhoIn = base64_decode(
                (string)preg_replace('#^data:image/png;base64,#', '', $desenhoIn), true);
            $desenhoValido = $binDesenhoIn !== false
                && str_starts_with($binDesenhoIn, "\x89PNG")
                && strlen($binDesenhoIn) <= 300 * 1024;
        }
        $minimo = entregasComprovanteMinimo($config, [
            'codigo' => $codigoOk || !empty($atual['codigo_confirmado']),
            'foto' => $fotoB64 !== '' || !empty($atual['foto_hash']),
            'assinatura' => $assinatura !== '' || $recebidoPor !== ''
                || $desenhoValido || !empty($atual['assinatura_desenho'])]);
        if (!$minimo['ok']) {
            return $err('Para concluir, informe pelo menos um: '
                . implode(' ou ', array_map(
                    fn($k) => $minimo['rotulos'][$k], $minimo['exigidos']))
                . '.', 422, ['code' => 'COMPROVANTE_MINIMO',
                    'comprovante_minimo' => $minimo]);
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
                ? $dinheiro($body['valor_entregue_cliente'])
                : (isset($atual['troco_para']) && $atual['troco_para'] !== null
                    ? round((float)$atual['troco_para'], 2) : null));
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
                ? 'Retirado na loja'
                : ((string)($atual['modalidade'] ?? 'entrega') === 'coleta'
                    ? 'Coleta entregue no destino' : 'Entregue'))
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
        $avisoProx = !empty($atual['entregador_id'])
            ? $avisarProxima((int)$atual['entregador_id']) : [];
        $avisos = array_merge($avisos, (array)($avisoProx['avisos'] ?? []));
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
                en.maquininha_codigo AS entregador_maquininha_codigo,
                en.maquininha_empresa AS entregador_maquininha_empresa,
                v.codigo AS viagem_codigo
            FROM `{$p}entregas_entregas` e
            LEFT JOIN `{$p}entregas_entregadores` en ON en.id = e.entregador_id
            LEFT JOIN `{$p}entregas_viagens` v ON v.id = e.viagem_id
            WHERE e.entregador_id = ? AND e.rota_data = ? AND e.status <> 'cancelada'
              AND e.modalidade IN ('entrega','coleta')
            ORDER BY (e.rota_ordem = 0), e.rota_ordem,
                FIELD(e.prioridade,'urgente','alta','normal','baixa'), (e.prazo IS NULL), e.prazo, e.id",
            [$entregadorId, $data]);
        $paradas = array_map(fn($r) => $entregaOut($r), $rows);
        $numParada = 0;
        foreach ($paradas as $i => $paradaRota) {
            if (in_array($paradaRota['status'], ['atribuida', 'a_caminho'], true)) {
                $numParada++;
                $paradas[$i]['parada_numero'] =
                    $paradaRota['rota_sugerida_ordem'] > 0
                        ? $paradaRota['rota_sugerida_ordem'] : $numParada;
            } else {
                $paradas[$i]['parada_numero'] = null;
            }
        }
        $sugPendente = $sugestaoPendente($entregadorId, $data);
        $pendentes = array_values(array_filter($paradas,
            fn($r) => in_array($r['status'], ['atribuida', 'a_caminho'], true)));
        $destinos = array_map(fn($r) => $r['endereco_completo'], $pendentes);
        return [200, ['data' => $data, 'entregador' => $entregadorOut($ent),
            'paradas' => $paradas, 'pendentes' => count($pendentes),
            'sugestao' => $sugPendente ? $sugestaoOut($sugPendente) : null,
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
                  AND modalidade IN ('entrega','coleta')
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
    case 'entregas/rota/sugerir': {
        // Ordem sugerida das selecionadas (vizinho mais próximo a
        // partir da loja/posição); fica pendente p/ aceitar/recusar
        // na tela ou no app do entregador.
        $entregadorId = (int)($body['entregador_id'] ?? 0);
        $ent = $entregadorId ? $one(
            "SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1",
            [$entregadorId]) : null;
        if (!$ent) return $err('Informe o entregador da rota.', 404);
        $data = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($body['data'] ?? ''))
            ? (string)$body['data'] : date('Y-m-d');
        return $gerarSugestao($ent,
            (array)($body['ids'] ?? $body['entregas_ids'] ?? []), $data,
            $body['latitude'] ?? $body['lat'] ?? null,
            $body['longitude'] ?? $body['lng'] ?? $body['lon'] ?? null,
            $usuarioNome ?: 'loja');
    }
    case 'entregas/rota/sugestao': {
        $entregadorId = (int)($query['entregador_id'] ?? 0);
        if (!$entregadorId) return $err('Informe o entregador da rota.');
        $data = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($query['data'] ?? ''))
            ? (string)$query['data'] : null;
        $sug = $sugestaoPendente($entregadorId, $data);
        return [200, ['sugestao' => $sug ? $sugestaoOut($sug) : null]];
    }
    case 'entregas/rota/sugestao/decidir': {
        $sugId = (int)($body['sugestao_id'] ?? $body['id'] ?? 0);
        $entregadorId = (int)($body['entregador_id'] ?? 0);
        if (!$entregadorId && $sugId) {
            $sugRow = $one("SELECT entregador_id FROM `{$p}entregas_rota_sugestoes`
                WHERE id = ? LIMIT 1", [$sugId]);
            $entregadorId = (int)($sugRow['entregador_id'] ?? 0);
        }
        $ent = $entregadorId ? $one(
            "SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1",
            [$entregadorId]) : null;
        if (!$ent) return $err('Entregador não encontrado.', 404);
        $aceitar = array_key_exists('aceitar', $body)
            ? !empty($body['aceitar']) && $body['aceitar'] !== '0'
            : in_array((string)($body['decisao'] ?? ''),
                ['aceita', 'aceitar', 'sim'], true);
        return $decidirSugestao($ent, $sugId, $aceitar,
            (string)$ent['nome'] . ' (loja: ' . ($usuarioNome ?: 'loja') . ')');
    }
    case 'entregas/troco/confirmar': {
        // Loja registra a confirmação do entregador (o app confirma
        // direto em entregas/app/troco_confirmar). Idempotente.
        $id = (int)($body['id'] ?? $body['entrega_id'] ?? 0);
        $atual = $id ? $buscarEntrega($id) : null;
        if (!$atual) return $err('Entrega não encontrada.', 404);
        if (round((float)($atual['troco_a_levar'] ?? 0), 2) <= 0) {
            return [200, ['entrega' => $detalheEntrega($id),
                'avisos' => ['Esta entrega não tem troco a levar.']]];
        }
        [, $erroTroco, $jaConfirmado] = $confirmarTroco($atual,
            $body['valor'] ?? $body['troco_confirmado_valor'] ?? null,
            (string)$atual['entregador_nome']
                . ' (confirmado na loja por ' . ($usuarioNome ?: 'loja') . ')');
        if ($erroTroco) return $erroTroco;
        return [200, ['entrega' => $detalheEntrega($id),
            'ja_confirmado' => $jaConfirmado,
            'avisos' => [$jaConfirmado
                ? 'Troco já estava confirmado: data/hora mantidas.'
                : 'Troco confirmado.']]];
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
                en.maquininha_codigo AS entregador_maquininha_codigo,
                en.maquininha_empresa AS entregador_maquininha_empresa,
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
            unset($card['navegacao'], $card['observacoes'], $card['codigo_confirmacao'],
                $card['resumo_externo']);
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
        if (!in_array($tipo, ['saiu', 'entregue', 'codigo', 'retirada', 'proxima'], true)) {
            return $err('Tipo de mensagem inválido: use saiu, entregue, codigo, retirada ou proxima.');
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
            'conferencia_ativa' => !empty($config['conferencia_recebido_ativa']),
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
        $conferenciaAtiva = !empty($config['conferencia_recebido_ativa']);
        $semValor = !array_key_exists('valor_entregue', $body)
            || $body['valor_entregue'] === '' || $body['valor_entregue'] === null;
        if ($conferenciaAtiva && $semValor) {
            return $err('Informe o valor em dinheiro que o entregador entregou ao caixa.');
        }
        $valorEntregue = $semValor ? null : max(0, $dinheiro($body['valor_entregue']));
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
            // Conferência desligada e sem valor: fecha pelo esperado,
            // marcado como não conferido (histórico honesto).
            $conferido = $valorEntregue !== null;
            if (!$conferido) $valorEntregue = $previa['esperado_dinheiro'];
            $diferenca = round($valorEntregue - $previa['esperado_dinheiro'], 2);
            $obsAcerto = $texto($body['observacoes'] ?? '', 500);
            if (!$conferido) {
                $obsAcerto = trim('Fechado sem conferência do recebido (desligada nas configurações). '
                    . $obsAcerto);
            }
            $acertoId = $exec("INSERT INTO `{$p}entregas_acertos`
                (uuid, entregador_id, entregador_nome, data, entregas_qtd,
                 esperado_dinheiro, esperado_total, valor_entregue, diferenca,
                 taxas_total, por_forma_json, observacoes, conferido,
                 usuarios_id, usuario_nome, fechado_em, vales_total)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),?)",
                [$uuid !== '' ? $uuid : null, $entregadorId, (string)$ent['nome'], $data,
                 $previa['entregas_qtd'], $previa['esperado_dinheiro'], $previa['esperado_total'],
                 $valorEntregue, $diferenca, $previa['taxas_total'],
                 json_encode($previa['por_forma'], JSON_UNESCAPED_UNICODE),
                 mb_substr($obsAcerto, 0, 500), $conferido ? 1 : 0,
                 $usuarioId ?: null, $usuarioNome,
                 (float)($previa['vales_total'] ?? 0)]);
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
            'itens_resumo' => '', 'valor_a_receber' => 0.0, 'rotulo' => '',
            // Coleta a partir desta origem: destino padrão é a loja.
            'coleta_destino_tipo' => 'loja',
            'coleta_destino_nome' => (string)($config['app_marca_nome'] ?? ''),
            'coleta_destino_endereco' => (string)($config['endereco_loja'] ?? '')];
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
        $tarifas = $all("SELECT t.*, en.nome AS entregador_nome
            FROM `{$p}entregas_tarifas` t
            LEFT JOIN `{$p}entregas_entregadores` en ON en.id = t.entregador_id
            ORDER BY t.ativo DESC, t.id");
        foreach ($tarifas as &$t) {
            $t['id'] = (int)$t['id'];
            $t['valor'] = round((float)$t['valor'], 2);
            $t['valor_minimo'] = round((float)($t['valor_minimo'] ?? 0), 2);
            $t['tipo_calculo'] = (string)($t['tipo_calculo'] ?? 'fixo') ?: 'fixo';
            $t['entregador_id'] = !empty($t['entregador_id']) ? (int)$t['entregador_id'] : null;
            $t['entregador_nome'] = (string)($t['entregador_nome'] ?? '');
            $t['distancia_ate_km'] = $t['distancia_ate_km'] === null ? null : round((float)$t['distancia_ate_km'], 2);
            $t['ativo'] = !empty($t['ativo']);
        }
        unset($t);
        return [200, ['tarifas' => $tarifas,
            'conferencia_ativa' => !empty($config['conferencia_recebido_ativa'])]];
    }
    case 'entregas/pagamento/tabela_salvar': {
        $tid = (int)($body['id'] ?? 0);
        $modalidade = (string)($body['modalidade'] ?? '');
        $urgencia = (string)($body['urgencia'] ?? '');
        $tipoCalculo = (string)($body['tipo_calculo'] ?? 'fixo');
        if (!in_array($modalidade, ['', 'entrega', 'retirada', 'coleta'], true)) {
            return $err('Modalidade inválida: use entrega, retirada, coleta ou todas.');
        }
        if (!in_array($urgencia, ['', 'baixa', 'normal', 'alta', 'urgente'], true)) {
            return $err('Urgência inválida: use baixa, normal, alta, urgente ou todas.');
        }
        if (!in_array($tipoCalculo, ['fixo', 'por_km', 'percentual'], true)) {
            return $err('Tipo de cálculo inválido: use fixo, por km ou percentual do cobrado.');
        }
        $valor = max(0, $dinheiro($body['valor'] ?? 0));
        if ($tipoCalculo === 'percentual' && $valor > 100) {
            return $err('Percentual do cobrado: máximo de 100%.');
        }
        $valorMinimo = max(0, $dinheiro($body['valor_minimo'] ?? 0));
        $regraEntregadorId = (int)($body['entregador_id'] ?? 0) ?: null;
        if ($regraEntregadorId && !$one(
                "SELECT id FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1",
                [$regraEntregadorId])) {
            return $err('Entregador da regra não encontrado.', 404);
        }
        $dist = isset($body['distancia_ate_km']) && $body['distancia_ate_km'] !== ''
            ? round(max(0, (float)str_replace(',', '.', (string)$body['distancia_ate_km'])), 2) : null;
        $campos = [$texto($body['nome'] ?? '', 120), $modalidade,
            $texto($body['bairro'] ?? '', 90), $dist, $urgencia, $valor,
            array_key_exists('ativo', $body) ? (!empty($body['ativo']) ? 1 : 0) : 1,
            $regraEntregadorId, $tipoCalculo, $valorMinimo];
        if ($tid) {
            if (!$one("SELECT id FROM `{$p}entregas_tarifas` WHERE id = ? LIMIT 1", [$tid])) {
                return $err('Regra da tabela não encontrada. Atualize a lista.', 404);
            }
            $exec("UPDATE `{$p}entregas_tarifas` SET nome = ?, modalidade = ?, bairro = ?,
                    distancia_ate_km = ?, urgencia = ?, valor = ?, ativo = ?,
                    entregador_id = ?, tipo_calculo = ?, valor_minimo = ? WHERE id = ?",
                array_merge($campos, [$tid]));
        } else {
            $tid = $exec("INSERT INTO `{$p}entregas_tarifas`
                (nome, modalidade, bairro, distancia_ate_km, urgencia, valor, ativo,
                 entregador_id, tipo_calculo, valor_minimo)
                VALUES (?,?,?,?,?,?,?,?,?,?)", $campos);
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
                    'pagos_qtd' => 0, 'pagos_total' => 0.0,
                    'sem_conferencia_qtd' => 0, 'sem_conferencia_dinheiro' => 0.0,
                    'itens' => []];
            }
            $semConferencia = empty($r['acerto_id'])
                && (string)($r['forma_recebimento'] ?? '') === 'dinheiro'
                && (float)($r['valor_recebido'] ?? 0) > 0;
            $item = ['id' => (int)$r['id'], 'codigo' => (string)$r['codigo'],
                'modalidade' => (string)($r['modalidade'] ?? 'entrega'),
                'cliente_nome' => (string)$r['cliente_nome'], 'bairro' => (string)$r['bairro'],
                'distancia_km' => $r['distancia_km'] === null ? null : round((float)$r['distancia_km'], 2),
                'prioridade' => (string)$r['prioridade'], 'entregue_em' => $r['entregue_em'],
                'valor' => $calc['valor'], 'origem_valor' => $calc['origem'],
                'tipo_calculo' => $calc['tipo_calculo'] ?? 'fixo',
                'base_calculo' => $calc['base_calculo'] ?? null,
                'valor_unitario' => $calc['valor_unitario'] ?? null,
                'detalhe_calculo' => $calc['detalhe'] ?? '',
                'tarifa_nome' => $calc['tarifa_nome'] ?? '',
                'valor_cobrado' => round((float)($r['valor_recebido'] ?? 0) > 0
                    ? (float)$r['valor_recebido'] : (float)($r['valor_a_receber'] ?? 0), 2),
                'forma_recebimento' => (string)($r['forma_recebimento'] ?? ''),
                'sem_conferencia' => $semConferencia,
                'pagamento_id' => $r['pagamento_id'] ? (int)$r['pagamento_id'] : null,
                'externo_cliente' => $externoCliente];
            $porEntregador[$eid]['itens'][] = $item;
            if ($externoCliente) continue;
            if ($semConferencia && !$r['pagamento_id']) {
                $porEntregador[$eid]['sem_conferencia_qtd']++;
                $porEntregador[$eid]['sem_conferencia_dinheiro'] = round(
                    $porEntregador[$eid]['sem_conferencia_dinheiro']
                    + (float)$r['valor_recebido'], 2);
            }
            if ($r['pagamento_id']) {
                $porEntregador[$eid]['pagos_qtd']++;
                $porEntregador[$eid]['pagos_total'] = round($porEntregador[$eid]['pagos_total'] + $calc['valor'], 2);
            } else {
                $porEntregador[$eid]['a_pagar_qtd']++;
                $porEntregador[$eid]['a_pagar_total'] = round($porEntregador[$eid]['a_pagar_total'] + $calc['valor'], 2);
            }
        }
        foreach ($porEntregador as $eid => &$pe) {
            $pe['saldo_em_maos'] = $saldoEmMaos($eid, $pe['a_pagar_total']);
            $pe['vales'] = array_map($valeOut, $all(
                "SELECT * FROM `{$p}entregas_vales`
                 WHERE entregador_id = ? AND status IN ('solicitado','gerado','aceito')
                 ORDER BY id DESC LIMIT 20", [$eid]));
        }
        unset($pe);
        return [200, ['inicio' => $inicio, 'fim' => $fim,
            'conferencia_ativa' => !empty($config['conferencia_recebido_ativa']),
            'vale_ativo' => !empty($config['vale_ativo']),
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
        // Trava por entregador: duas telas gerando ao mesmo tempo não
        // pagam a mesma entrega duas vezes.
        $lockNome = 'pm_entregas_pagamento_' . $entregadorId;
        if (!baseDbLock($conn, $lockNome)) {
            return [409, ['code' => 'IN_PROGRESS',
                'message' => 'Este pagamento já está sendo gerado em outra tela. Aguarde e confira o resultado.']];
        }
        $rows = $all("SELECT * FROM `{$p}entregas_entregas`
            WHERE entregador_id = ? AND status = 'entregue' AND pagamento_id IS NULL
              AND DATE(entregue_em) BETWEEN ? AND ? ORDER BY entregue_em, id",
            [$entregadorId, $inicio, $fim]);
        if (!$rows) {
            baseDbUnlock($conn, $lockNome);
            return $err('Nada a pagar para ' . $ent['nome'] . ' no período (já pago ou sem entregas).', 409);
        }
        // Conferência do recebido: dinheiro recebido pelo entregador
        // e ainda sem acerto no período segura o pagamento (dá p/
        // confirmar mesmo assim; desligar nas configurações tira a
        // cobrança).
        $semConferencia = array_values(array_filter($rows, fn($r) =>
            empty($r['acerto_id'])
            && (string)($r['forma_recebimento'] ?? '') === 'dinheiro'
            && (float)($r['valor_recebido'] ?? 0) > 0));
        $usarSaldo = !empty($config['vale_ativo'])
            && (!empty($body['usar_saldo_em_maos'])
            || !empty($body['abater_saldo']));
        if (!empty($config['conferencia_recebido_ativa']) && $semConferencia
            && empty($body['confirmar_sem_conferencia']) && !$usarSaldo) {
            $dinheiroPendente = array_sum(array_map(
                fn($r) => (float)$r['valor_recebido'], $semConferencia));
            baseDbUnlock($conn, $lockNome);
            return [409, ['code' => 'CONFERENCIA_PENDENTE',
                'message' => $ent['nome'] . ' recebeu R$ '
                    . number_format($dinheiroPendente, 2, ',', '.')
                    . ' em dinheiro em ' . count($semConferencia)
                    . ' entrega(s) do período ainda sem conferência/acerto. '
                    . 'Confira o recebido antes de pagar, ou confirme gerar mesmo assim.',
                'sem_conferencia_qtd' => count($semConferencia),
                'sem_conferencia_dinheiro' => round($dinheiroPendente, 2)]];
        }
        $itens = []; $total = 0.0; $porValor = [];
        foreach ($rows as $r) {
            $calc = $valorPagamentoEntrega($r);
            $itens[] = ['row' => $r, 'valor' => $calc['valor'], 'origem' => $calc['origem'],
                'tipo_calculo' => $calc['tipo_calculo'], 'base_calculo' => $calc['base_calculo'],
                'valor_unitario' => $calc['valor_unitario'], 'detalhe' => $calc['detalhe']];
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
        $porTipo = [];
        foreach ($itens as $i) {
            $rotulo = ['fixo' => 'fixo', 'por_km' => 'por km',
                'percentual' => 'percentual do cobrado'][$i['tipo_calculo']] ?? $i['tipo_calculo'];
            $porTipo[$rotulo] = ($porTipo[$rotulo] ?? 0) + 1;
        }
        $obs = '[Painel Master · Entregas e Delivery] Pagamento de entregador'
            . ' · Entregador: ' . $ent['nome']
            . ' · Período: ' . date('d/m/Y', strtotime($inicio)) . ' a ' . date('d/m/Y', strtotime($fim))
            . ' · Entregas/retiradas: ' . count($itens)
            . ' · Cálculo: ' . implode(', ', array_map(
                fn($t, $q) => $q . 'x ' . $t, array_keys($porTipo), $porTipo))
            . ' · Unitário: ' . implode(', ', $unitarios)
            . ' · Total: R$ ' . number_format($total, 2, ',', '.')
            . ' · Entregas: ' . implode(', ', array_map(fn($i) => $i['row']['codigo'], $itens));
        $obsExtra = $texto($body['observacoes'] ?? '', 500);
        if ($obsExtra !== '') $obs .= ' · ' . $obsExtra;
        // Vale aceito abate do total (líquido sai do caixa); vale
        // maior que o total abate parcial e o resto continua aceito
        // p/ o próximo pagamento (detalhes ficam no vale).
        $valesAceitos = $all("SELECT * FROM `{$p}entregas_vales`
            WHERE entregador_id = ? AND status = 'aceito' ORDER BY id",
            [$entregadorId]);
        $valeAbatido = 0.0; $valesAbater = [];
        foreach ($valesAceitos as $vAceito) {
            if ($valeAbatido >= $total - 0.005) break;
            $usaVale = round(min((float)$vAceito['valor'],
                $total - $valeAbatido), 2);
            if ($usaVale <= 0) continue;
            $valesAbater[] = ['vale' => $vAceito, 'valor' => $usaVale,
                'inteiro' => $usaVale >= (float)$vAceito['valor'] - 0.005];
            $valeAbatido = round($valeAbatido + $usaVale, 2);
        }
        $liquido = round($total - $valeAbatido, 2);
        if ($valeAbatido > 0) {
            $obs .= ' · Vale abatido: R$ '
                . number_format($valeAbatido, 2, ',', '.')
                . ' · Líquido em dinheiro: R$ '
                . number_format($liquido, 2, ',', '.');
            if ($liquido <= 0.005) $forma = 'Dinheiro';
        }
        $pagId = $exec("INSERT INTO `{$p}entregas_pagamentos`
            (uuid, entregador_id, entregador_nome, inicio, fim, entregas_qtd, total,
             forma_pagamento, vencimento, observacoes, usuarios_id, usuario_nome,
             vale_abatido, liquido_dinheiro)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
            [$uuid !== '' ? $uuid : null, $entregadorId, (string)$ent['nome'], $inicio, $fim,
             count($itens), $total, $forma, $vencimento, $obs,
             $usuarioId ?: null, $usuarioNome, $valeAbatido, $liquido]);
        $codigo = 'PGE-' . str_pad((string)$pagId, 6, '0', STR_PAD_LEFT);
        $exec("UPDATE `{$p}entregas_pagamentos` SET codigo = ? WHERE id = ?", [$codigo, $pagId]);
        foreach ($itens as $i) {
            $r = $i['row'];
            $exec("INSERT INTO `{$p}entregas_pagamentos_itens`
                (pagamento_id, entrega_id, codigo, modalidade, bairro, distancia_km,
                 prioridade, valor, origem_valor, entregue_em,
                 tipo_calculo, base_calculo, valor_unitario)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)",
                [$pagId, (int)$r['id'], (string)$r['codigo'],
                 (string)($r['modalidade'] ?? 'entrega'), (string)$r['bairro'],
                 $r['distancia_km'], (string)$r['prioridade'], $i['valor'], $i['origem'],
                 $r['entregue_em'], $i['tipo_calculo'], $i['base_calculo'],
                 $i['valor_unitario']]);
            $exec("UPDATE `{$p}entregas_entregas` SET pagamento_id = ?,
                    valor_pagamento = ?, pagamento_origem = ? WHERE id = ?",
                [$pagId, $i['valor'], $i['origem'], (int)$r['id']]);
            $historico((int)$r['id'], 'pagamento_gerado', 'Pagamento ' . $codigo
                . ' gerado p/ ' . $ent['nome'] . ' (R$ '
                . number_format($i['valor'], 2, ',', '.') . ').');
        }
        foreach ($valesAbater as $va) {
            if ($va['inteiro']) {
                $exec("UPDATE `{$p}entregas_vales` SET status = 'abatido',
                        pagamento_id = ?, abatido_em = NOW() WHERE id = ?",
                    [$pagId, (int)$va['vale']['id']]);
            } else {
                // Abate parcial: reduz o vale aceito restante.
                $exec("UPDATE `{$p}entregas_vales` SET valor = valor - ?,
                        observacoes = CONCAT(observacoes, ?)
                       WHERE id = ?",
                    [$va['valor'], ' Abate parcial R$ '
                        . number_format($va['valor'], 2, ',', '.')
                        . ' no pagamento #' . $pagId . '.',
                     (int)$va['vale']['id']]);
            }
        }
        $avisosPag = [];
        if ($valeAbatido > 0) {
            $avisosPag[] = 'Vale aceito abatido: R$ '
                . number_format($valeAbatido, 2, ',', '.')
                . ' · líquido em dinheiro: R$ '
                . number_format($liquido, 2, ',', '.') . '.';
        }
        if ($usarSaldo && $liquido > 0.005) {
            $saldoPag = $saldoEmMaos($entregadorId, $liquido);
            if ($saldoPag['vale_maximo'] > 0.005) {
                $resVale = $gerarVale($ent, null, $saldoPag['vale_maximo'],
                    ($usuarioNome ?: 'Financeiro'),
                    'Vale do pagamento ' . $codigo . ' (saldo em mãos).');
                $avisosPag = array_merge($avisosPag,
                    (array)($resVale[1]['avisos'] ?? []),
                    ['Entregador precisa aceitar o vale no app p/ finalizar o abatimento.']);
            }
        }
        $pag = $one("SELECT * FROM `{$p}entregas_pagamentos` WHERE id = ? LIMIT 1", [$pagId]);
        $g = $gerarLancamentoPagamento($pag, !empty($body['pago']));
        $pag = $one("SELECT * FROM `{$p}entregas_pagamentos` WHERE id = ? LIMIT 1", [$pagId]);
        baseDbUnlock($conn, $lockNome);
        return [201, ['pagamento' => $pagamentoOut($pag),
            'saldo_em_maos' => $saldoEmMaos($entregadorId),
            'avisos' => array_merge($avisosPag, $g['avisos'])]];
    }
    case 'entregas/pagamento/vale_gerar': {
        if (empty($config['vale_ativo'])) {
            return $err('Vale desativado nas configurações do módulo Entregas.', 403,
                ['code' => 'VALE_DESATIVADO']);
        }
        // Financeiro gera o vale: de um pedido do entregador
        // (vale_id solicitado) ou direto (entregador_id + valor;
        // sem valor = todo o saldo em mãos disponível, ou o menor
        // entre saldo e a pagar se vier a_pagar). Aguarda aceite.
        $valeId = (int)($body['vale_id'] ?? $body['id'] ?? 0);
        $valeRow = null;
        if ($valeId) {
            $valeRow = $one("SELECT * FROM `{$p}entregas_vales` WHERE id = ? LIMIT 1",
                [$valeId]);
            if (!$valeRow) return $err('Pedido de vale não encontrado.', 404);
            if ((string)$valeRow['status'] === 'gerado') {
                return [200, ['vale' => $valeOut($valeRow), 'ja_gerado' => true,
                    'avisos' => ['Vale já estava gerado: aguardando aceite do entregador.']]];
            }
            if ((string)$valeRow['status'] !== 'solicitado') {
                return $err('Vale está "' . $valeRow['status']
                    . '": não dá p/ gerar de novo.', 409);
            }
        }
        $entregadorId = $valeRow ? (int)$valeRow['entregador_id']
            : (int)($body['entregador_id'] ?? 0);
        $ent = $entregadorId ? $one(
            "SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1",
            [$entregadorId]) : null;
        if (!$ent) return $err('Selecione o entregador.', 404);
        if ($acertoExternoCliente($ent)) {
            return $err('Entregador externo solicitado pelo cliente não recebe vale da loja.');
        }
        $valorIn = $body['valor'] ?? null;
        if (($valorIn === null || $valorIn === '') && $valeRow
                && !empty($valeRow['solicitado_valor'])) {
            $valorIn = (float)$valeRow['solicitado_valor'];
        }
        if (($valorIn === null || $valorIn === '')
                && isset($body['a_pagar']) && $body['a_pagar'] !== '') {
            $saldoTmp = $saldoEmMaos($entregadorId, max(0, $dinheiro($body['a_pagar'])));
            $valorIn = $saldoTmp['vale_maximo'];
        }
        $lockNome = 'pm_entregas_vale_' . $entregadorId;
        if (!baseDbLock($conn, $lockNome)) {
            return [409, ['code' => 'IN_PROGRESS',
                'message' => 'Vale deste entregador já está sendo gerado em outra tela. Aguarde.']];
        }
        $formaVale = strtolower($texto(
            $body['forma_pagamento'] ?? $body['forma']
            ?? ($valeRow['forma_pagamento'] ?? 'dinheiro'), 16));
        try {
            return $gerarVale($ent, $valeRow, $valorIn,
                ($usuarioNome ?: 'Financeiro'),
                $texto($body['observacoes'] ?? '', 500),
                $formaVale === 'pix' ? 'pix' : 'dinheiro',
                $texto($body['resposta_texto'] ?? $body['resposta'] ?? '', 1000),
                $texto($body['pix_chave'] ?? '', 190));
        } finally {
            baseDbUnlock($conn, $lockNome);
        }
    }
    case 'entregas/pagamento/vales': {
        $where = []; $params = [];
        if ((int)($query['entregador_id'] ?? 0) > 0) {
            $where[] = 'entregador_id = ?';
            $params[] = (int)$query['entregador_id'];
        }
        if (!empty($query['status'])) {
            $where[] = 'status = ?'; $params[] = (string)$query['status'];
        }
        $rows = $all("SELECT * FROM `{$p}entregas_vales`"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY id DESC LIMIT 100', $params);
        $saldos = [];
        foreach (array_unique(array_map(fn($r) => (int)$r['entregador_id'], $rows)) as $eid) {
            $saldos[$eid] = $saldoEmMaos($eid);
        }
        return [200, ['vales' => array_map($valeOut, $rows),
            'vale_ativo' => !empty($config['vale_ativo']),
            'saldos_em_maos' => $saldos]];
    }
    case 'entregas/pagamento/vale_cancelar': {
        $valeId = (int)($body['vale_id'] ?? $body['id'] ?? 0);
        $vale = $valeId ? $one("SELECT * FROM `{$p}entregas_vales` WHERE id = ? LIMIT 1",
            [$valeId]) : null;
        if (!$vale) return $err('Vale não encontrado.', 404);
        if (!entregasValeTransicaoValida((string)$vale['status'], 'cancelado')) {
            return $err('Vale está "' . $vale['status']
                . '": só solicitado/gerado pode ser cancelado.', 409);
        }
        $respostaCanc = $texto($body['resposta_texto']
            ?? $body['resposta'] ?? $body['motivo'] ?? '', 1000);
        $exec("UPDATE `{$p}entregas_vales` SET status = 'cancelado',
                resposta_texto = ?, respondido_por = ?, respondido_em = NOW()
               WHERE id = ?",
            [$respostaCanc, mb_substr($usuarioNome ?: 'Financeiro', 0, 160),
             $valeId]);
        $mensagemCentral((int)$vale['entregador_id'], 'Vale '
            . $vale['codigo'] . ' '
            . ((string)$vale['status'] === 'solicitado'
                ? 'recusado' : 'cancelado') . ' pelo Financeiro.'
            . ($respostaCanc !== '' ? ' Resposta da loja: ' . $respostaCanc : ''));
        $vale = $one("SELECT * FROM `{$p}entregas_vales` WHERE id = ? LIMIT 1",
            [$valeId]);
        return [200, ['vale' => $valeOut($vale),
            'saldo_em_maos' => $saldoEmMaos((int)$vale['entregador_id']),
            'avisos' => ['Vale cancelado: saldo liberado.']]];
    }
    case 'entregas/pagamento/vale_responder': {
        // Responder à solicitação sem decidir ainda: texto vai p/
        // as mensagens do app e fica gravado no vale.
        $valeId = (int)($body['vale_id'] ?? $body['id'] ?? 0);
        $vale = $valeId ? $one("SELECT * FROM `{$p}entregas_vales` WHERE id = ? LIMIT 1",
            [$valeId]) : null;
        if (!$vale) return $err('Vale não encontrado.', 404);
        $respostaVale = $texto($body['resposta_texto']
            ?? $body['resposta'] ?? $body['texto'] ?? '', 1000);
        if ($respostaVale === '') return $err('Escreva a resposta p/ o entregador.');
        $exec("UPDATE `{$p}entregas_vales` SET resposta_texto = ?,
                respondido_por = ?, respondido_em = NOW() WHERE id = ?",
            [$respostaVale, mb_substr($usuarioNome ?: 'Financeiro', 0, 160),
             $valeId]);
        $mensagemCentral((int)$vale['entregador_id'], 'Sobre o seu pedido de vale '
            . $vale['codigo'] . ': ' . $respostaVale);
        $vale = $one("SELECT * FROM `{$p}entregas_vales` WHERE id = ? LIMIT 1",
            [$valeId]);
        return [200, ['vale' => $valeOut($vale),
            'avisos' => ['Resposta enviada p/ o entregador nas mensagens.']]];
    }
    case 'entregas/pagamento/vale_financeiro_gerar': {
        $valeId = (int)($body['vale_id'] ?? $body['id'] ?? 0);
        $vale = $valeId ? $one("SELECT * FROM `{$p}entregas_vales` WHERE id = ? LIMIT 1",
            [$valeId]) : null;
        if (!$vale) return $err('Vale não encontrado.', 404);
        if (!in_array((string)$vale['status'], ['aceito', 'abatido'], true)) {
            return $err('Vale ainda não foi aceito pelo entregador: lançamento só depois do aceite.', 409);
        }
        $lanc = $lancarVale($vale);
        $vale = $one("SELECT * FROM `{$p}entregas_vales` WHERE id = ? LIMIT 1",
            [$valeId]);
        return [200, ['vale' => $valeOut($vale), 'avisos' => $lanc['avisos']]];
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
        return [200, ['acesso' => $acessoOut($ent)]];
    }
    case 'entregas/usuarios': {
        // Usuários ativos do sistema p/ vincular ao entregador.
        $rows = $all("SELECT idUsuarios AS id, nome FROM usuarios
            WHERE COALESCE(situacao, 1) IN (1, '1', 'ativo', 'Ativo')
            ORDER BY nome, idUsuarios LIMIT 500");
        return [200, ['usuarios' => array_map(fn($u) => [
            'id' => (int)$u['id'], 'nome' => (string)$u['nome']], $rows)]];
    }
    case 'entregas/acesso/codigo': {
        // Gera/regenera o código de acesso: aparece SÓ nesta
        // resposta (banco guarda o hash); regenerar revoga o token.
        $entregadorId = (int)($body['entregador_id'] ?? 0);
        $ent = $entregadorId
            ? $one("SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1", [$entregadorId]) : null;
        if (!$ent) return $err('Entregador não encontrado.', 404);
        if ((string)($ent['tipo'] ?? 'proprio') === 'externo') {
            return $err('Entregador externo usa o app da plataforma: código de acesso é só p/ entregador da loja.');
        }
        [$usuarioId, $erroVinculo] = $validarVinculo($ent, $body);
        if ($erroVinculo) return $erroVinculo;
        $codigo = ''; $hash = '';
        for ($tentativa = 0; $tentativa < 5; $tentativa++) {
            $codigo = entregasCodigoAcessoGerar();
            $hash = entregasCodigoAcessoHash($codigo);
            if (!$one("SELECT id FROM `{$p}entregas_entregadores`
                    WHERE codigo_acesso_hash = ? AND id <> ? LIMIT 1",
                    [$hash, $entregadorId])) break;
            $codigo = '';
        }
        if ($codigo === '') return $err('Não foi possível gerar o código agora. Tente de novo.', 500);
        $exec("UPDATE `{$p}entregas_entregadores` SET codigo_acesso_hash = ?,
                codigo_acesso_gerado_em = NOW(), usuario_id = ?,
                token_hash = '', token_expira_em = NULL WHERE id = ?",
            [$hash, $usuarioId, $entregadorId]);
        $acessoLog($entregadorId, (string)($ent['login'] ?? ''), 'codigo_acesso_gerado',
            'por ' . ($usuarioNome ?: 'admin'));
        $ent = $one("SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1", [$entregadorId]);
        return [200, ['acesso' => $acessoOut($ent), 'codigo_acesso' => $codigo,
            'avisos' => ['Anote o código agora: ele não aparece de novo. '
                . 'Gerar outro derruba a sessão atual do entregador.']]];
    }
    case 'entregas/acesso/vincular_usuario': {
        $entregadorId = (int)($body['entregador_id'] ?? 0);
        $ent = $entregadorId
            ? $one("SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1", [$entregadorId]) : null;
        if (!$ent) return $err('Entregador não encontrado.', 404);
        if (!array_key_exists('usuario_vinculo_id', $body)) {
            return $err('Informe o usuário do sistema (ou vazio p/ desvincular).');
        }
        [$usuarioId, $erroVinculo] = $validarVinculo($ent, $body);
        if ($erroVinculo) return $erroVinculo;
        // Trocar/desvincular revoga a sessão: identidade mudou.
        $exec("UPDATE `{$p}entregas_entregadores` SET usuario_id = ?,
                token_hash = '', token_expira_em = NULL WHERE id = ?",
            [$usuarioId, $entregadorId]);
        $acessoLog($entregadorId, (string)($ent['login'] ?? ''),
            $usuarioId ? 'usuario_vinculado' : 'usuario_desvinculado',
            'por ' . ($usuarioNome ?: 'admin'));
        $ent = $one("SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1", [$entregadorId]);
        return [200, ['acesso' => $acessoOut($ent)]];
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
        [$usuarioId, $erroVinculo] = $validarVinculo($ent, $body);
        if ($erroVinculo) return $erroVinculo;
        // Definir/trocar acesso revoga o token atual (sessões caem).
        $exec("UPDATE `{$p}entregas_entregadores` SET login = ?, senha_hash = ?,
                usuario_id = ?, token_hash = '', token_expira_em = NULL WHERE id = ?",
            [$login, password_hash($senha, PASSWORD_DEFAULT), $usuarioId, $entregadorId]);
        $acessoLog($entregadorId, $login, 'acesso_definido', 'por ' . ($usuarioNome ?: 'admin'));
        $ent = $one("SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1", [$entregadorId]);
        return [200, ['acesso' => $acessoOut($ent)]];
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
        // Código de acesso próprio (1.8.11m) OU login/e-mail/celular
        // + senha (reserva): mesmo token/sessão. Usuário do sistema
        // vinculado precisa estar ativo nos dois caminhos.
        $codigoAcesso = entregasCodigoAcessoNormalizar(
            (string)($body['codigo_acesso'] ?? ''));
        $login = mb_strtolower($texto($body['login'] ?? $body['email']
            ?? $body['celular'] ?? '', 190));
        $senha = (string)($body['senha'] ?? '');
        // Trava de tentativas por identidade tentada (sem gravar o
        // código: só um prefixo do hash dele).
        $chaveTentativa = $codigoAcesso !== ''
            ? 'codigo:' . substr(entregasCodigoAcessoHash($codigoAcesso), 0, 16)
            : mb_substr($login, 0, 80);
        $falhas = (int)($one("SELECT COUNT(*) AS c FROM `{$p}entregas_acesso_log`
            WHERE login = ? AND evento = 'login_falha'
              AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)",
            [$chaveTentativa])['c'] ?? 0);
        if ($falhas >= 10) {
            return $err('Muitas tentativas. Aguarde 15 minutos ou peça ao administrador.', 429);
        }
        $ent = null; $candidatos = [];
        if ($codigoAcesso !== '') {
            $ent = strlen($codigoAcesso) === 12 ? $one(
                "SELECT * FROM `{$p}entregas_entregadores`
                 WHERE ativo = 1 AND codigo_acesso_hash = ? LIMIT 1",
                [entregasCodigoAcessoHash($codigoAcesso)]) : null;
        } else {
            $digitos = preg_replace('/\D+/', '', $login) ?? '';
            $candidatos = $login !== '' ? $all("SELECT * FROM `{$p}entregas_entregadores`
                WHERE ativo = 1 AND (login = ? OR email = ?
                    OR (? <> '' AND (REPLACE(REPLACE(REPLACE(REPLACE(telefone,' ',''),'-',''),'(',''),')','') = ?
                        OR REPLACE(REPLACE(REPLACE(REPLACE(whatsapp,' ',''),'-',''),'(',''),')','') = ?)))
                LIMIT 5", [$login, $login, $digitos, $digitos, $digitos]) : [];
            foreach ($candidatos as $cand) {
                if (!empty($cand['senha_hash'])
                    && password_verify($senha, (string)$cand['senha_hash'])) {
                    $ent = $cand;
                    break;
                }
            }
        }
        if (!$ent) {
            $acessoLog($candidatos ? (int)$candidatos[0]['id'] : null,
                $chaveTentativa, 'login_falha');
            return $err($codigoAcesso !== ''
                ? 'Código de acesso inválido. Confira e tente de novo.'
                : 'Login ou senha inválidos. Confira e tente de novo.', 403);
        }
        if (!$vinculoOk($ent)) {
            $acessoLog((int)$ent['id'], $chaveTentativa, 'login_usuario_desativado');
            return $err('Seu usuário do sistema está desativado. Fale com a central.', 403);
        }
        $token = bin2hex(random_bytes(32));
        $expira = date('Y-m-d H:i:s', time() + $config['app_token_dias'] * 86400);
        $exec("UPDATE `{$p}entregas_entregadores` SET token_hash = ?, token_expira_em = ?
               WHERE id = ?", [hash('sha256', $token), $expira, (int)$ent['id']]);
        $acessoLog((int)$ent['id'], $chaveTentativa, 'login_ok');
        $ent = $one("SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1", [(int)$ent['id']]);
        $perfil = $perfilEntregador($ent);
        return [200, ['token' => $token, 'expira_em' => $expira,
            'situacao_cadastro' => $perfil['situacao_cadastro'],
            'motivo_recusa' => $perfil['motivo_recusa'],
            'perfil' => $perfil]];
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
        if (!$cadastroAprovado($ent)) {
            // Pendente/recusado não recebe corrida.
            return [200, ['perfil' => $perfilEntregador($ent), 'fila' => [],
                'oferta' => null, 'disponiveis' => [], 'disponiveis_qtd' => 0,
                'novas_atribuicoes' => 0,
                'situacao_cadastro' => $perfilEntregador($ent)['situacao_cadastro'],
                'rastreio' => ['tempo_real' => !empty($config['rastreio_tempo_real']),
                    'intervalo_seg' => (int)$config['rastreio_intervalo_seg']],
                'rota_completa' => $linksRota([], (string)$ent['app_navegacao'],
                    (string)$config['endereco_loja'])]];
        }
        $oferta = $ofertaAtual($ent);
        // Pendentes da loja p/ fazer (entregas/coletas aguardando,
        // sem entregador): aparecem na busca/fila do app e ele
        // assume com aceitar/evento aceitar. Retirada é do cliente
        // no balcão, não entra.
        $dispRows = $all("SELECT e.*, v.codigo AS viagem_codigo
            FROM `{$p}entregas_entregas` e
            LEFT JOIN `{$p}entregas_viagens` v ON v.id = e.viagem_id
            WHERE e.entregador_id IS NULL AND e.modalidade IN ('entrega','coleta')
              AND e.status = 'aguardando'
            ORDER BY e.prazo, e.id LIMIT 50");
        $disponiveis = array_map(fn($r) => array_merge($entregaOut(array_merge($r, [
            'entregador_app' => $ent['app_navegacao'],
            'entregador_tipo' => $ent['tipo'] ?? 'proprio',
            'entregador_plataforma' => $ent['plataforma'] ?? '',
            'entregador_solicitado_por' => $ent['solicitado_por'] ?? 'loja',
            'entregador_maquininha_codigo' => $ent['maquininha_codigo'] ?? '',
            'entregador_maquininha_empresa' => $ent['maquininha_empresa'] ?? ''])),
            ['disponivel' => true, 'sem_entregador' => true]), $dispRows);
        $rows = $all("SELECT e.*, v.codigo AS viagem_codigo
            FROM `{$p}entregas_entregas` e
            LEFT JOIN `{$p}entregas_viagens` v ON v.id = e.viagem_id
            WHERE e.entregador_id = ? AND e.modalidade IN ('entrega','coleta')
              AND e.status IN ('atribuida','a_caminho','nao_entregue')
              AND COALESCE(e.etapa_app,'') <> 'devolvida'
            ORDER BY e.rota_data, e.rota_ordem, e.prazo, e.id", [(int)$ent['id']]);
        $fila = array_map(fn($r) => $entregaOut(array_merge($r, [
            'entregador_app' => $ent['app_navegacao'],
            'entregador_tipo' => $ent['tipo'] ?? 'proprio',
            'entregador_plataforma' => $ent['plataforma'] ?? '',
            'entregador_solicitado_por' => $ent['solicitado_por'] ?? 'loja',
            'entregador_maquininha_codigo' => $ent['maquininha_codigo'] ?? '',
            'entregador_maquininha_empresa' => $ent['maquininha_empresa'] ?? ''])), $rows);
        // Rota completa p/ o app: paradas numeradas, atual/próxima
        // selecionada e corrida ativa (sem isto, depois de concluir
        // uma, a próxima aceita não voltava p/ a tela do app).
        $atualFila = entregasAtualDaRota($rows,
            !empty($ent['entrega_atual_id']) ? (int)$ent['entrega_atual_id'] : null);
        $atualIdFila = $atualFila ? (int)$atualFila['id'] : null;
        foreach ($fila as $iFila => &$itemFila) {
            $itemFila['parada_numero'] = $iFila + 1;
            $itemFila['ordem'] = $iFila + 1;
            $itemFila['entrega_id'] = (int)$itemFila['id'];
            $itemFila['nome'] = (string)($itemFila['cliente_nome'] ?? '');
            $itemFila['lat'] = $itemFila['latitude'] ?? null;
            $itemFila['lng'] = $itemFila['longitude'] ?? null;
            $itemFila['eh_atual'] = $atualIdFila !== null
                && (int)$itemFila['id'] === $atualIdFila;
            $itemFila['eh_proxima'] = $itemFila['eh_atual'];
            $itemFila['iniciada'] = entregasEntregaIniciada($itemFila);
        }
        unset($itemFila);
        $corridaAtivaFila = null;
        foreach ($fila as $itemFila) {
            if (!empty($itemFila['eh_atual'])
                && (!empty($itemFila['aceita_em']) || !empty($itemFila['iniciada']))) {
                $corridaAtivaFila = $itemFila;
                break;
            }
        }
        $destinos = array_values(array_filter(array_map(
            fn($f) => $f['endereco_completo'], $fila)));
        $novas = count(array_filter($fila, fn($f) => !empty($f['nova_atribuicao'])));
        $sugFila = $sugestaoPendente((int)$ent['id']);
        $valesFila = array_map($valeOut, $all(
            "SELECT * FROM `{$p}entregas_vales`
             WHERE entregador_id = ? AND status IN ('solicitado','gerado','aceito')
             ORDER BY id DESC LIMIT 10", [(int)$ent['id']]));
        $msgNaoLidasFila = $all("SELECT id, autor, texto, tipo, created_at
            FROM `{$p}entregas_mensagens`
            WHERE entregador_id = ? AND lida_em IS NULL
              AND ((canal = 'central' AND autor = 'central'
                    AND tipo IN ('mensagem','vale'))
                   OR (canal = 'cliente' AND autor = 'cliente'))
            ORDER BY id DESC LIMIT 20", [(int)$ent['id']]);
        return [200, ['perfil' => $perfilEntregador($ent), 'fila' => $fila,
            'corrida_ativa' => $corridaAtivaFila,
            'entrega_atual_id' => $atualIdFila,
            'proxima_entrega_id' => $atualIdFila,
            'assinatura_ativa' => !empty($config['assinatura_ativa']),
            'rota' => ['aceita' => $sugFila ? false : count($fila) > 0,
                'atual_id' => $atualIdFila, 'proxima_id' => $atualIdFila,
                'paradas' => $fila],
            'mensagens_nao_lidas' => count($msgNaoLidasFila),
            'ultima_mensagem' => !empty($msgNaoLidasFila[0]) ? [
                'id' => (int)$msgNaoLidasFila[0]['id'],
                'autor' => (string)$msgNaoLidasFila[0]['autor'],
                'tipo' => (string)($msgNaoLidasFila[0]['tipo'] ?? 'mensagem'),
                'texto' => (string)$msgNaoLidasFila[0]['texto'],
                'criado_em' => $msgNaoLidasFila[0]['created_at']] : null,
            'vale_ativo' => !empty($config['vale_ativo']),
            'vales' => $valesFila,
            'vale_pendente_aceite' => array_values(array_filter($valesFila,
                fn($v) => $v['status'] === 'gerado'))[0] ?? null,
            'saldo_em_maos' => $saldoEmMaos((int)$ent['id']),
            'pix' => function_exists('integracoesPixPublico')
                ? integracoesPixPublico($db, $cfg, $instId)
                : ['ativo' => false, 'pronto' => false],
            'oferta' => $oferta,
            'disponiveis' => $disponiveis,
            'disponiveis_qtd' => count($disponiveis),
            // Atualização do APK também no polling da fila: módulo
            // atualizado com o app aberto aparece sem reabrir/login
            // (antes só vinha na config, buscada na abertura).
            'atualizacao_app' => entregasApkAtualizacaoInfo($db),
            'rota_sugerida' => $sugFila ? $sugestaoOut($sugFila) : null,
            'situacao_cadastro' => 'aprovado',
            'novas_atribuicoes' => $novas,
            'rastreio' => ['tempo_real' => !empty($config['rastreio_tempo_real']),
                'intervalo_seg' => (int)$config['rastreio_intervalo_seg']],
            'rota_completa' => $linksRota($destinos, (string)$ent['app_navegacao'],
                (string)$config['endereco_loja'])]];
    }
    case 'entregas/app/selecionar': {
        // Entregador escolhe manualmente qual entrega da rota está
        // fazendo (atual/próxima). Idempotente. Cliente só é
        // avisado se esta já estiver iniciada.
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        if (!$cadastroAprovado($ent)) return $erroCadastro($ent);
        $id = (int)($body['id'] ?? $body['entrega_id'] ?? 0);
        $e = $id ? $buscarEntrega($id) : null;
        if (!$e || (int)($e['entregador_id'] ?? 0) !== (int)$ent['id']) {
            return $err('Entrega não encontrada na sua rota.', 404);
        }
        if (!in_array((string)$e['status'], ['atribuida', 'a_caminho'], true)) {
            return $err('Esta entrega não está aberta na sua rota.', 409);
        }
        $jaEra = !empty($ent['entrega_atual_id'])
            && (int)$ent['entrega_atual_id'] === $id;
        $selecionarAtual((int)$ent['id'], $id);
        if (!$jaEra) {
            $historico($id, 'selecionada_atual',
                'Selecionada como atual/próxima por ' . $ent['nome'] . ' no app.');
        }
        $avisoSel = $avisarProxima((int)$ent['id']);
        return [200, ['entrega' => $detalheEntrega($id),
            'entrega_atual_id' => $id, 'proxima_entrega_id' => $id,
            'iniciada' => entregasEntregaIniciada($e),
            'avisos' => array_merge(
                ['Entrega atual: ' . ($e['cliente_nome'] ?: $e['codigo']) . '.'],
                (array)($avisoSel['avisos'] ?? []))]];
    }
    case 'entregas/app/aceitar':
    case 'entregas/app/iniciar':
    case 'entregas/app/concluir': {
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        if (!$cadastroAprovado($ent)) return $erroCadastro($ent);
        $id = (int)($body['id'] ?? $body['entrega_id'] ?? 0);
        $e = $id ? $buscarEntrega($id) : null;
        // Aceitar pendente da loja sem entregador = assumir.
        if ($route === 'entregas/app/aceitar' && $e
            && empty($e['entregador_id'])) {
            if (!$assumirDisponivel($ent, $id)) {
                return $err('Esta entrega já foi assumida ou não está mais aguardando. Atualize a fila.', 409);
            }
            $e = $buscarEntrega($id);
        }
        // Isolamento: entrega de outro entregador = não encontrada.
        if (!$e || (int)($e['entregador_id'] ?? 0) !== (int)$ent['id']) {
            return $err('Entrega não encontrada na sua fila.', 404);
        }
        if ($route === 'entregas/app/aceitar') {
            if (!in_array((string)$e['status'], ['atribuida', 'a_caminho', 'nao_entregue'], true)) {
                return $err('Esta entrega não está aguardando aceite.', 409);
            }
            $exec("UPDATE `{$p}entregas_entregas` SET aceita_em = NOW(),
                    oferta_expira_em = NULL WHERE id = ?", [$id]);
            $historico($id, 'aceita_app', 'Aceita por ' . $ent['nome'] . ' no app.');
            if (empty($ent['entrega_atual_id'])) {
                $selecionarAtual((int)$ent['id'], $id);
            }
            return [200, ['entrega' => $detalheEntrega($id),
                'entrega_atual_id' => !empty($ent['entrega_atual_id'])
                    ? (int)$ent['entrega_atual_id'] : $id]];
        }
        if ($route === 'entregas/app/iniciar') {
            if (entregasEntregaIniciada($e)) {
                $selecionarAtual((int)$ent['id'], $id);
                $avisoJa = $avisarProxima((int)$ent['id']);
                return [200, ['entrega' => $detalheEntrega($id),
                    'ja_iniciada' => true, 'entrega_atual_id' => $id,
                    'avisos' => (array)($avisoJa['avisos'] ?? [])]];
            }
            if (!in_array((string)$e['status'], ['atribuida', 'nao_entregue'], true)) {
                return $err('Só inicia entrega atribuída a você.', 409);
            }
            $bloqueioTroco = $trocoBloqueio($e, $body, (string)$ent['nome']);
            if ($bloqueioTroco) return $bloqueioTroco;
            $exec("UPDATE `{$p}entregas_entregas` SET status = 'a_caminho',
                    saiu_em = NOW(), aceita_em = COALESCE(aceita_em, NOW()), motivo = '',
                    oferta_expira_em = NULL, etapa_app = 'em_rota'
                   WHERE id = ?", [$id]);
            $exec("UPDATE `{$p}entregas_entregadores` SET disponibilidade = 'em_rota'
                   WHERE id = ?", [(int)$ent['id']]);
            $historico($id, 'a_caminho', 'Saiu p/ entrega (' . $ent['nome'] . ', app).');
            // Iniciou = é a atual/próxima dele; aí sim o cliente
            // desta entrega pode ser avisado.
            $selecionarAtual((int)$ent['id'], $id);
            $avisosSaiu = $aoSairEntrega($buscarEntrega($id) ?: $e, true);
            $detalhe = $detalheEntrega($id);
            $wa = $whatsappLink($e, 'saiu');
            return [200, ['entrega' => $detalhe, 'avisos' => $avisosSaiu,
                'whatsapp' => $wa['ok'] ? $wa : null]];
        }
        // concluir: mesmo comprovante da tela (código/foto/recebimento).
        $body = entregasConcluirNormalizar($body);
        $proximaAposConcluir = function () use ($atualDaRota, $selecionarAtual,
                $detalheEntrega, $ent, $id): ?array {
            $prox = $atualDaRota((int)$ent['id']);
            if ($prox && (int)$prox['id'] === $id) $prox = null;
            $selecionarAtual((int)$ent['id'],
                $prox ? (int)$prox['id'] : null);
            return $prox ? $detalheEntrega((int)$prox['id']) : null;
        };
        if ((string)$e['status'] === 'entregue') {
            $proxJa = $proximaAposConcluir();
            return [200, ['entrega' => $detalheEntrega($id), 'ja_entregue' => true,
                'proxima_entrega' => $proxJa,
                'tem_proxima' => $proxJa !== null,
                'avisos' => ['Esta entrega já estava concluída: nada foi duplicado.']]];
        }
        if (!in_array((string)$e['status'], ['atribuida', 'a_caminho'], true)) {
            return $err('Esta entrega não pode ser concluída agora.', 409);
        }
        $codigo = $texto($body['codigo'] ?? $body['codigo_confirmacao'] ?? '', 8);
        if ($codigo !== '' && !hash_equals((string)$e['codigo_confirmacao'], $codigo)) {
            $exec("UPDATE `{$p}entregas_entregas`
                   SET codigo_tentativas = codigo_tentativas + 1 WHERE id = ?", [$id]);
            $historico($id, 'codigo_errado', 'Código incorreto no app (' . $ent['nome'] . ').');
            return $err('Código de confirmação incorreto. Confira com o cliente.');
        }
        $recebidoPor = $texto($body['recebido_por'] ?? $body['assinatura_nome'] ?? '', 160)
            ?: (string)($e['recebido_por'] ?? $e['assinatura_nome'] ?? '');
        $fotoB64 = trim((string)($body['foto_base64'] ?? ''));
        if (str_starts_with($fotoB64, 'data:')) {
            $fotoB64 = (string)preg_replace('/^data:[^;]+;base64,/', '', $fotoB64);
        }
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
        // Mínimo p/ concluir: basta UM dos exigidos na config
        // (código OU foto OU assinatura nome/desenho).
        $desenhoInApp = trim((string)($body['assinatura_desenho'] ?? ''));
        $desenhoValidoApp = false;
        if ($desenhoInApp !== '') {
            $binDesenhoAppIn = base64_decode(
                (string)preg_replace('#^data:image/png;base64,#', '', $desenhoInApp), true);
            $desenhoValidoApp = $binDesenhoAppIn !== false
                && str_starts_with($binDesenhoAppIn, "\x89PNG")
                && strlen($binDesenhoAppIn) <= 300 * 1024;
        }
        $minimoApp = entregasComprovanteMinimo($config, [
            'codigo' => $codigo !== '' || !empty($e['codigo_confirmado']),
            'foto' => $fotoB64 !== '' || !empty($e['foto_hash']),
            'assinatura' => $recebidoPor !== '' || $desenhoValidoApp
                || !empty($e['assinatura_desenho'])]);
        if (!$minimoApp['ok']) {
            return $err('Para concluir, informe pelo menos um: '
                . implode(' ou ', array_map(
                    fn($k) => $minimoApp['rotulos'][$k], $minimoApp['exigidos']))
                . '.', 422, ['code' => 'COMPROVANTE_MINIMO',
                    'comprovante_minimo' => $minimoApp]);
        }
        $forma = (string)($body['forma_recebimento'] ?? '');
        if (!in_array($forma, ['dinheiro', 'pix', 'cartao', 'crediario', 'sem_cobranca'], true)) {
            $forma = (float)$e['valor_a_receber'] > 0 ? 'dinheiro' : 'sem_cobranca';
        }
        $valorRecebido = array_key_exists('valor_recebido', $body)
            ? max(0, $dinheiro($body['valor_recebido']))
            : ($forma === 'sem_cobranca' ? 0.0 : round((float)$e['valor_a_receber'], 2));
        $trocoPara = isset($body['troco_para']) && $body['troco_para'] !== ''
            ? max(0, $dinheiro($body['troco_para']))
            : (isset($e['troco_para']) && $e['troco_para'] !== null
                ? round((float)$e['troco_para'], 2) : null);
        $troco = $trocoPara !== null
            ? round(max(0, $trocoPara - (float)$e['valor_a_receber']), 2) : 0.0;
        $avisos = [];
        if ($valorRecebido < (float)$e['valor_a_receber'] - 0.005 && $forma !== 'sem_cobranca') {
            $avisos[] = 'Recebido menor que o valor a receber: diferença registrada p/ o acerto.';
        }
        $exec("UPDATE `{$p}entregas_entregas` SET status = 'entregue', entregue_em = NOW(),
                etapa_app = 'entregue', oferta_expira_em = NULL,
                codigo_confirmado = ?, recebido_por = ?, assinatura_nome = ?,
                foto_base64 = ?, foto_mime = ?, foto_bytes = ?, foto_hash = ?,
                forma_recebimento = ?, valor_recebido = ?, troco_para = ?, troco = ?
               WHERE id = ?",
            [$codigo !== '' ? 1 : (int)($e['codigo_confirmado'] ?? 0),
             $recebidoPor, $recebidoPor,
             $fotoB64 !== '' ? $fotoB64 : ($e['foto_base64'] ?? null),
             $fotoB64 !== '' ? $fotoMime : (string)($e['foto_mime'] ?? ''),
             $fotoB64 !== '' ? $fotoBytes : (int)($e['foto_bytes'] ?? 0),
             $fotoB64 !== '' ? $fotoHash : (string)($e['foto_hash'] ?? ''),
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
        // Próxima da rota vira a atual automaticamente. O cliente
        // dela só é avisado se ela já estiver iniciada; senão o
        // aviso espera o entregador marcar "iniciar".
        $proxConcluir = $proximaAposConcluir();
        $avisoProxApp = $avisarProxima((int)$ent['id']);
        $avisos = array_merge($avisos, (array)($avisoProxApp['avisos'] ?? []));
        $eventIdConcluir = $texto($body['event_id'] ?? '', 64);
        if ($eventIdConcluir !== '') {
            $jaEv = $one("SELECT id FROM `{$p}entregas_eventos_app`
                WHERE event_id = ? LIMIT 1", [$eventIdConcluir]);
            if (!$jaEv) {
                $exec("INSERT INTO `{$p}entregas_eventos_app`
                    (event_id, entregador_id, entrega_id, evento, detalhe, ocorrido_em)
                    VALUES (?,?,?,?,?,NOW())",
                    [$eventIdConcluir, (int)$ent['id'], $id, 'concluir', '']);
            }
        }
        $wa = $whatsappLink($e, 'entregue');
        return [200, ['entrega' => $detalheEntrega($id), 'avisos' => $avisos,
            'proxima_entrega' => $proxConcluir,
            'tem_proxima' => $proxConcluir !== null,
            'entrega_atual_id' => $proxConcluir ? (int)$proxConcluir['id'] : null,
            'whatsapp' => $wa['ok'] ? $wa : null]];
    }
    case 'entregas/app/valores':
    case 'entregas/app/ganhos': {
        // Servidor calcula tudo (APK nunca fecha ganho): ganho por
        // entrega = tabela/taxa existente; snapshot quando já há
        // pagamento gerado. Dinheiro também em *_centavos.
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        $ganhoDe = fn(array $r): float => isset($r['valor_pagamento'])
            && $r['valor_pagamento'] !== null
            ? round((float)$r['valor_pagamento'], 2)
            : $valorPagamentoEntrega($r)['valor'];
        $entregues = $all("SELECT * FROM `{$p}entregas_entregas`
            WHERE entregador_id = ? AND status = 'entregue'
            ORDER BY entregue_em DESC, id DESC LIMIT 500", [(int)$ent['id']]);
        $hojeData = date('Y-m-d');
        $semanaInicio = date('Y-m-d', strtotime('monday this week'));
        $mesInicio = date('Y-m-01');
        $periodos = ['hoje' => $hojeData, 'semana' => $semanaInicio, 'mes' => $mesInicio];
        $resumo = [];
        foreach ($periodos as $nome => $inicio) {
            $resumo[$nome] = ['entregues' => 0, 'ganho' => 0.0, 'recebido' => 0.0];
        }
        $aReceber = 0.0; $aReceberQtd = 0; $dinheiroMaos = 0.0;
        $extrato = [];
        foreach ($entregues as $r) {
            $ganho = $ganhoDe($r);
            $dia = substr((string)($r['entregue_em'] ?? ''), 0, 10);
            foreach ($periodos as $nome => $inicio) {
                if ($dia >= $inicio && $dia <= $hojeData) {
                    $resumo[$nome]['entregues']++;
                    $resumo[$nome]['ganho'] = round($resumo[$nome]['ganho'] + $ganho, 2);
                    $resumo[$nome]['recebido'] = round($resumo[$nome]['recebido']
                        + (float)($r['valor_recebido'] ?? 0), 2);
                }
            }
            if (empty($r['pagamento_id'])) {
                $aReceber = round($aReceber + $ganho, 2);
                $aReceberQtd++;
            }
            if ((string)($r['forma_recebimento'] ?? '') === 'dinheiro'
                && empty($r['acerto_id'])) {
                $dinheiroMaos = round($dinheiroMaos + (float)($r['valor_recebido'] ?? 0), 2);
            }
            if (count($extrato) < 50) {
                $extrato[] = ['entrega_id' => (int)$r['id'],
                    'codigo' => (string)$r['codigo'],
                    'cliente_nome' => (string)$r['cliente_nome'],
                    'bairro' => (string)$r['bairro'],
                    'entregue_em' => $r['entregue_em'],
                    'forma_recebimento' => $r['forma_recebimento'],
                    'valor_recebido' => round((float)($r['valor_recebido'] ?? 0), 2),
                    'valor_recebido_centavos' => entregasCentavos($r['valor_recebido'] ?? 0),
                    'ganho' => $ganho, 'ganho_centavos' => entregasCentavos($ganho),
                    'pagamento_id' => empty($r['pagamento_id']) ? null : (int)$r['pagamento_id'],
                    'acerto_id' => empty($r['acerto_id']) ? null : (int)$r['acerto_id']];
            }
        }
        foreach ($resumo as $nome => $r) {
            $resumo[$nome]['ganho_centavos'] = entregasCentavos($r['ganho']);
            $resumo[$nome]['recebido_centavos'] = entregasCentavos($r['recebido']);
        }
        $pagamentos = $all("SELECT * FROM `{$p}entregas_pagamentos`
            WHERE entregador_id = ? ORDER BY id DESC LIMIT 30", [(int)$ent['id']]);
        $pagosTotal = 0.0; $repasses = [];
        foreach ($pagamentos as $pg) {
            if ((string)$pg['financeiro_status'] === 'pago') {
                $pagosTotal = round($pagosTotal + (float)$pg['total'], 2);
            }
            $rep = $pagamentoOut($pg);
            $rep['total_centavos'] = entregasCentavos($pg['total']);
            $repasses[] = $rep;
        }
        $saldoMaos = $saldoEmMaos((int)$ent['id'], $aReceber);
        $valesGanhos = array_map($valeOut, $all(
            "SELECT * FROM `{$p}entregas_vales`
             WHERE entregador_id = ? ORDER BY id DESC LIMIT 30",
            [(int)$ent['id']]));
        $valesAceitosTotal = round(array_sum(array_map(
            fn($v) => $v['status'] === 'aceito' ? $v['valor'] : 0, $valesGanhos)), 2);
        $saldo = round($aReceber - $dinheiroMaos, 2);
        return [200, ['a_receber' => $aReceber,
            'a_receber_liquido' => round(max(0, $aReceber - $valesAceitosTotal), 2),
            'a_receber_liquido_centavos' => entregasCentavos(max(0, $aReceber - $valesAceitosTotal)),
            'vales' => $valesGanhos,
            'vale_pendente_aceite' => array_values(array_filter($valesGanhos,
                fn($v) => $v['status'] === 'gerado'))[0] ?? null,
            'saldo_em_maos' => $saldoMaos,
            'a_receber_centavos' => entregasCentavos($aReceber),
            'a_receber_qtd' => $aReceberQtd,
            'pagos_total' => $pagosTotal,
            'pagos_total_centavos' => entregasCentavos($pagosTotal),
            'dinheiro_em_maos' => $dinheiroMaos,
            'dinheiro_em_maos_centavos' => entregasCentavos($dinheiroMaos),
            'saldo' => $saldo, 'saldo_centavos' => entregasCentavos($saldo),
            'pagamentos' => $repasses, 'repasses' => $repasses,
            'extrato' => $extrato,
            'hoje' => $resumo['hoje'], 'semana' => $resumo['semana'],
            'mes' => $resumo['mes']]];
    }
    case 'entregas/app/perfil':
    case 'entregas/app/pix': {
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        if ($method === 'GET') return [200, ['perfil' => $perfilEntregador($ent)]];
        $appNav = (string)($body['app_navegacao'] ?? $ent['app_navegacao']);
        if (!in_array($appNav, ['google', 'waze', 'apple', 'outro'], true)) {
            return $err('App de navegação inválido.');
        }
        // Trocar chave Pix exige a senha (perfil ou rota pix).
        $chaveNova = $texto($body['chave_pagamento'] ?? $body['chave_pix']
            ?? ($ent['chave_pagamento'] ?? ''), 190);
        $pixMudou = $chaveNova !== (string)($ent['chave_pagamento'] ?? '')
            || (isset($body['pix_tipo'])
                && $texto($body['pix_tipo'], 20) !== (string)($ent['pix_tipo'] ?? ''))
            || (isset($body['pix_titular'])
                && $texto($body['pix_titular'], 160) !== (string)($ent['pix_titular'] ?? ''))
            || (isset($body['pix_documento'])
                && $texto($body['pix_documento'], 20) !== (string)($ent['pix_documento'] ?? ''));
        if ($pixMudou && !password_verify(
                (string)($body['senha'] ?? $body['senha_atual'] ?? ''),
                (string)$ent['senha_hash'])) {
            return $err('Para trocar a chave Pix, informe sua senha.', 403);
        }
        if (!empty($body['senha_nova'])) {
            if (!password_verify((string)($body['senha_atual'] ?? $body['senha'] ?? ''),
                    (string)$ent['senha_hash'])) {
                return $err('Senha atual incorreta.', 403);
            }
            if (mb_strlen((string)$body['senha_nova']) < 6) {
                return $err('Nova senha: mínimo de 6 caracteres.');
            }
        }
        $exec("UPDATE `{$p}entregas_entregadores` SET telefone = ?, whatsapp = ?,
                veiculo = ?, placa = ?, app_navegacao = ?, chave_pagamento = ?,
                pix_tipo = ?, pix_titular = ?, pix_documento = ?,
                veiculo_modelo = ?, veiculo_cor = ?,
                maquininha_codigo = ?, maquininha_empresa = ?
               WHERE id = ?",
            [$texto($body['telefone'] ?? $body['celular'] ?? $ent['telefone'], 30),
             $texto($body['whatsapp'] ?? $ent['whatsapp'], 30),
             $texto($body['veiculo'] ?? $body['veiculo_modelo'] ?? $ent['veiculo'], 80),
             mb_strtoupper($texto($body['placa'] ?? $ent['placa'], 16)),
             $appNav, $chaveNova,
             $texto($body['pix_tipo'] ?? ($ent['pix_tipo'] ?? ''), 20),
             $texto($body['pix_titular'] ?? ($ent['pix_titular'] ?? ''), 160),
             $texto($body['pix_documento'] ?? ($ent['pix_documento'] ?? ''), 20),
             $texto($body['veiculo_modelo'] ?? ($ent['veiculo_modelo'] ?? ''), 80),
              $texto($body['veiculo_cor'] ?? ($ent['veiculo_cor'] ?? ''), 40),
              $texto($body['maquininha_codigo'] ?? ($ent['maquininha_codigo'] ?? ''), 60),
              $texto($body['maquininha_empresa'] ?? ($ent['maquininha_empresa'] ?? ''), 120),
             (int)$ent['id']]);
        if ($pixMudou) {
            $acessoLog((int)$ent['id'], (string)($ent['login'] ?? ''), 'pix_trocado');
        }
        if (!empty($body['senha_nova'])) {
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
        $where = ['e.entregador_id = ?'];
        $params = [(int)$ent['id']];
        $statusFiltro = (string)($query['status'] ?? '');
        if ($statusFiltro !== '') {
            if (!in_array($statusFiltro,
                    ['entregue', 'nao_entregue', 'cancelada', 'atribuida', 'a_caminho'], true)) {
                return $err('Status inválido no filtro do histórico.');
            }
            $where[] = 'e.status = ?';
            $params[] = $statusFiltro;
        } else {
            $where[] = "e.status IN ('entregue','nao_entregue','cancelada')";
        }
        foreach (['inicio' => '>=', 'fim' => '<='] as $k => $op) {
            $data = (string)($query[$k] ?? $query['data_' . $k] ?? '');
            if ($data !== '') {
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)
                    || strtotime($data) === false) {
                    return $err('Data inválida no filtro (use AAAA-MM-DD).');
                }
                $where[] = "DATE(COALESCE(e.entregue_em, e.updated_at)) {$op} ?";
                $params[] = $data;
            }
        }
        $limite = max(1, min(200, (int)($query['limite'] ?? 50)));
        $rows = $all("SELECT e.*, v.codigo AS viagem_codigo
            FROM `{$p}entregas_entregas` e
            LEFT JOIN `{$p}entregas_viagens` v ON v.id = e.viagem_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY COALESCE(e.entregue_em, e.updated_at) DESC LIMIT {$limite}", $params);
        $hist = array_map(fn($r) => $entregaOut(array_merge($r, [
            'entregador_app' => $ent['app_navegacao'],
            'entregador_tipo' => $ent['tipo'] ?? 'proprio',
            'entregador_plataforma' => $ent['plataforma'] ?? '',
            'entregador_solicitado_por' => $ent['solicitado_por'] ?? 'loja',
            'entregador_maquininha_codigo' => $ent['maquininha_codigo'] ?? '',
            'entregador_maquininha_empresa' => $ent['maquininha_empresa'] ?? ''])), $rows);
        return [200, ['historico' => $hist]];
    }
    case 'entregas/app/posicao': {
        // Rastreamento em tempo real: só grava com rastreio ligado E
        // entrega a_caminho (pausa/fora de serviço não rastreia).
        // Lote offline (posicoes[]): pontos guardados sem internet,
        // com horário original; entrega já concluída/devolvida ainda
        // aceita o lote dela (sincronização atrasada), nunca de outro.
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        $intervalo = (int)$config['rastreio_intervalo_seg'];
        if (empty($config['rastreio_tempo_real'])) {
            return $err('Rastreio em tempo real desligado.', 409,
                ['rastreio_tempo_real' => false, 'intervalo_seg' => $intervalo]);
        }
        $registrarPosicao = function (array $item, bool $lote)
            use ($ent, $one, $exec, $p, $config, $err, $intervalo): array {
            $ativa = null;
            $entregaIdBody = (int)($item['entrega_id'] ?? 0);
            if ($entregaIdBody) {
                $statusOk = $lote
                    ? "status IN ('a_caminho','entregue','nao_entregue')"
                    : "status = 'a_caminho'";
                $ativa = $one("SELECT id FROM `{$p}entregas_entregas`
                    WHERE id = ? AND entregador_id = ? AND {$statusOk}
                      AND modalidade IN ('entrega','coleta') LIMIT 1",
                    [$entregaIdBody, (int)$ent['id']]);
                if (!$ativa && $lote) {
                    return $err('Entrega não encontrada na sua fila.', 404,
                        ['intervalo_seg' => $intervalo]);
                }
            }
            if (!$ativa) {
                $ativa = $one("SELECT id FROM `{$p}entregas_entregas`
                    WHERE entregador_id = ? AND status = 'a_caminho'
                      AND modalidade IN ('entrega','coleta')
                    ORDER BY rota_ordem, prazo, id LIMIT 1", [(int)$ent['id']]);
            }
            if (!$ativa) {
                return $err('Sem entrega a caminho: posição não registrada.', 409,
                    ['intervalo_seg' => $intervalo]);
            }
            $lat = entregasCoordenadaValida($item['latitude'] ?? $item['lat'] ?? null, -90, 90);
            $lon = entregasCoordenadaValida($item['longitude'] ?? $item['lng']
                ?? $item['lon'] ?? null, -180, 180);
            if ($lat === null || $lon === null || ($lat === 0.0 && $lon === 0.0)) {
                return $err('Posição inválida: confira o GPS e tente de novo.');
            }
            $agora = time();
            $registradoTs = $agora;
            $registradoIn = $item['registrado_em'] ?? $item['ocorrido_em']
                ?? $item['horario'] ?? null;
            if (!empty($registradoIn)) {
                $tsBody = is_numeric($registradoIn)
                    ? (int)$registradoIn
                    : strtotime((string)$registradoIn);
                // Relógio do aparelho muito fora: vale a hora do servidor.
                if ($tsBody !== false && $tsBody <= $agora + 300
                    && $tsBody >= $agora - ($lote ? 7 * 86400 : 86400)) {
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
            $precisao = entregasRastreioNumero($item['precisao_m'] ?? null, 0, 10000);
            $velocidade = entregasRastreioNumero($item['velocidade_kmh'] ?? null, 0, 250);
            $direcao = entregasRastreioNumero($item['direcao'] ?? null, -360, 720);
            if ($direcao !== null) $direcao = fmod(fmod($direcao, 360) + 360, 360);
            $bateria = entregasRastreioNumero($item['bateria_pct'] ?? null, 0, 100);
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
            $atual = $one("SELECT ultima_posicao_em FROM `{$p}entregas_entregadores`
                WHERE id = ? LIMIT 1", [(int)$ent['id']]);
            if (empty($atual['ultima_posicao_em'])
                || strtotime((string)$atual['ultima_posicao_em']) <= $registradoTs) {
                $exec("UPDATE `{$p}entregas_entregadores`
                       SET ultima_lat = ?, ultima_lon = ?, ultima_posicao_em = ?
                       WHERE id = ?",
                    [$lat, $lon, $registradoEm, (int)$ent['id']]);
            }
            return [200, ['ok' => true, 'intervalo_seg' => $intervalo,
                'entrega_id' => (int)$ativa['id'], 'registrado_em' => $registradoEm]];
        };
        $lote = $body['posicoes'] ?? $body['posicoes_lote'] ?? null;
        if (is_array($lote)) {
            if ($lote === []) return $err('Nenhuma posição no lote.');
            if (count($lote) > 200) {
                return $err('Lote grande demais: envie no máximo 200 posições por vez.');
            }
            $itens = array_values(array_filter($lote, 'is_array'));
            usort($itens, fn($a, $b) => strcmp(
                (string)($a['registrado_em'] ?? $a['ocorrido_em'] ?? ''),
                (string)($b['registrado_em'] ?? $b['ocorrido_em'] ?? '')));
            $aceitos = 0; $ignorados = 0; $recusados = 0; $erros = [];
            foreach ($itens as $item) {
                [$stItem, $payloadItem] = $registrarPosicao($item, true);
                if ($stItem >= 400) {
                    $recusados++;
                    if (count($erros) < 5) $erros[] = (string)($payloadItem['message'] ?? 'Posição recusada.');
                } elseif (!empty($payloadItem['ignorado'])) {
                    $ignorados++;
                } else {
                    $aceitos++;
                }
            }
            $exec("DELETE FROM `{$p}entregas_posicoes`
                   WHERE registrado_em < DATE_SUB(NOW(), INTERVAL "
                . (int)$config['rastreio_historico_dias'] . " DAY) LIMIT 500");
            return [200, ['ok' => true, 'aceitos' => $aceitos,
                'ignorados' => $ignorados, 'recusados' => $recusados,
                'erros' => $erros, 'intervalo_seg' => $intervalo]];
        }
        $resPosicao = $registrarPosicao($body, false);
        if ($resPosicao[0] < 400) {
            // Poda do histórico (limitada por chamada, índice por data).
            $exec("DELETE FROM `{$p}entregas_posicoes`
                   WHERE registrado_em < DATE_SUB(NOW(), INTERVAL "
                . (int)$config['rastreio_historico_dias'] . " DAY) LIMIT 500");
        }
        return $resPosicao;
    }
    case 'entregas/app/rota_sugerida': {
        // Buscar/gerar a ordem sugerida das paradas do entregador.
        // GET sem ids = sugestão pendente (ou null); com ids (GET
        // ?ids=1,2,3 ou POST {ids:[...], latitude, longitude, data})
        // gera uma nova a partir da posição/loja.
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        if (!$cadastroAprovado($ent)) return $erroCadastro($ent);
        $in = array_merge($query, $body);
        $ids = $in['ids'] ?? $in['entregas_ids'] ?? null;
        if (is_string($ids)) $ids = explode(',', $ids);
        $data = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($in['data'] ?? ''))
            ? (string)$in['data'] : date('Y-m-d');
        if (!is_array($ids) || !$ids) {
            $sug = $sugestaoPendente((int)$ent['id'],
                isset($in['data']) ? $data : null);
            $sugOut = $sug ? $sugestaoOut($sug) : null;
            return [200, ['sugestao' => $sugOut,
                'rota' => $sugOut['rota'] ?? null,
                'rota_sugerida' => $sugOut]];
        }
        return $gerarSugestao($ent, $ids, $data,
            $in['latitude'] ?? $in['lat'] ?? null,
            $in['longitude'] ?? $in['lng'] ?? $in['lon'] ?? null,
            (string)$ent['nome'] . ' (app)');
    }
    case 'entregas/app/rota_sugerida/decidir': {
        // Aceitar grava a ordem sugerida; recusar mantém a dele.
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        if (!$cadastroAprovado($ent)) return $erroCadastro($ent);
        $aceitar = array_key_exists('aceitar', $body)
            ? !empty($body['aceitar']) && $body['aceitar'] !== '0'
            : in_array((string)($body['decisao'] ?? ''),
                ['aceita', 'aceitar', 'sim'], true);
        return $decidirSugestao($ent,
            (int)($body['sugestao_id'] ?? $body['id'] ?? 0), $aceitar,
            (string)$ent['nome'] . ' (app)');
    }
    case 'entregas/app/rota_aceitar': {
        // Contrato do app: POST rota_aceitar {rota_id, paradas:[ids]}
        // (paradas na ordem aceita; sem sugestão no servidor, grava a
        // ordem enviada nas entregas abertas dele). Idempotente.
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        if (!$cadastroAprovado($ent)) return $erroCadastro($ent);
        $rotaId = (int)($body['rota_id'] ?? $body['sugestao_id'] ?? $body['id'] ?? 0);
        $paradasIn = $body['paradas'] ?? $body['ids'] ?? [];
        if (is_string($paradasIn)) $paradasIn = explode(',', $paradasIn);
        $paradasIds = array_values(array_unique(array_filter(array_map(
            fn($v) => is_array($v)
                ? (int)($v['entrega_id'] ?? $v['id'] ?? 0) : (int)$v,
            (array)$paradasIn))));
        if ($rotaId) {
            $res = $decidirSugestao($ent, $rotaId, true,
                (string)$ent['nome'] . ' (app)');
            if ($res[0] < 400) {
                $res[1]['rota'] = $res[1]['sugestao']['rota'] ?? null;
                $res[1]['aceita'] = true;
                $primeira = $res[1]['rota']['paradas'][0]['entrega_id'] ?? null;
                if ($primeira) {
                    $selecionarAtual((int)$ent['id'], (int)$primeira);
                    $res[1]['entrega_atual_id'] = (int)$primeira;
                }
            }
            return $res;
        }
        $pendente = $sugestaoPendente((int)$ent['id']);
        if ($pendente && !$paradasIds) {
            $res = $decidirSugestao($ent, (int)$pendente['id'], true,
                (string)$ent['nome'] . ' (app)');
            if ($res[0] < 400) {
                $res[1]['rota'] = $res[1]['sugestao']['rota'] ?? null;
                $res[1]['aceita'] = true;
                $primeira = $res[1]['rota']['paradas'][0]['entrega_id'] ?? null;
                if ($primeira) {
                    $selecionarAtual((int)$ent['id'], (int)$primeira);
                    $res[1]['entrega_atual_id'] = (int)$primeira;
                }
            }
            return $res;
        }
        if (!$paradasIds) {
            return $err('Informe a rota (rota_id) ou as paradas na ordem aceita.');
        }
        $aplicadas = [];
        foreach ($paradasIds as $i => $entregaId) {
            $row = $one("SELECT id FROM `{$p}entregas_entregas`
                WHERE id = ? AND entregador_id = ?
                  AND status IN ('atribuida','a_caminho') LIMIT 1",
                [$entregaId, (int)$ent['id']]);
            if (!$row) continue;
            $exec("UPDATE `{$p}entregas_entregas`
                   SET rota_ordem = ?, rota_sugerida_ordem = 0 WHERE id = ?",
                [$i + 1, $entregaId]);
            $historico($entregaId, 'rota_sugerida_aceita',
                'Ordem aceita pelo entregador (app): parada ' . ($i + 1) . '.');
            $aplicadas[] = $entregaId;
        }
        if (!$aplicadas) {
            return $err('Nenhuma parada aberta sua na ordem enviada. Atualize a fila.', 409);
        }
        if ($pendente) {
            $exec("UPDATE `{$p}entregas_rota_sugestoes`
                   SET status = 'aceita', decidido_em = NOW(), decidido_por = ?
                  WHERE id = ?",
                [(string)$ent['nome'] . ' (app)', (int)$pendente['id']]);
        }
        // Aceitar a rota NÃO avisa cliente nenhum: aviso só quando
        // a entrega for a atual/próxima e for marcada iniciada.
        if ($aplicadas) $selecionarAtual((int)$ent['id'], (int)$aplicadas[0]);
        $paradasRotaAceita = [];
        foreach ($aplicadas as $i => $eid) {
            $det = $detalheEntrega((int)$eid);
            if (!$det) continue;
            $det['ordem'] = $i + 1;
            $det['parada_numero'] = $i + 1;
            $det['entrega_id'] = (int)$eid;
            $det['nome'] = (string)($det['cliente_nome'] ?? '');
            $det['lat'] = $det['latitude'] ?? null;
            $det['lng'] = $det['longitude'] ?? null;
            $det['eh_atual'] = $i === 0;
            $det['eh_proxima'] = $i === 0;
            $paradasRotaAceita[] = $det;
        }
        return [200, ['aceita' => true, 'ordem_ids' => $aplicadas,
            'entrega_atual_id' => $aplicadas ? (int)$aplicadas[0] : null,
            'rota' => ['id' => $pendente ? (int)$pendente['id'] : null,
                'aceita' => true,
                'atual_id' => $aplicadas ? (int)$aplicadas[0] : null,
                'paradas' => $paradasRotaAceita],
            'avisos' => ['Rota aceita. A loja foi avisada.']]];
    }
    case 'entregas/app/criar': {
        // Entregador insere uma entrega (app): nasce atribuída a ele
        // e já saiu p/ entrega; OS/venda vinculada é marcada no MapOS.
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        if (!$cadastroAprovado($ent)) return $erroCadastro($ent);
        $origemTipo = (string)($body['origem_tipo'] ?? 'avulsa');
        if (!in_array($origemTipo, ['avulsa', 'venda', 'os', 'pdv', 'pedido'], true)) {
            return $err('Origem inválida: use avulsa, venda, os, pdv ou pedido.');
        }
        $origemId = (int)($body['origem_id'] ?? 0) ?: null;
        $clienteNome = $texto($body['cliente_nome'] ?? $body['nome'] ?? '', 160);
        $endereco = $texto($body['endereco'] ?? '', 255);
        if ($origemTipo === 'avulsa' && ($clienteNome === '' || $endereco === '')) {
            return $err('Informe cliente e endereço da entrega.');
        }
        if ($origemId && in_array($origemTipo, ['venda', 'pdv', 'os'], true)) {
            $path = $origemTipo === 'os' ? 'os/' . $origemId : 'vendas/' . $origemId;
            $rOrigem = maposApiRequest($db, $cfg, $ctxFull, 'GET', $path);
            if (!$rOrigem['ok']) {
                return $err(ucfirst($origemTipo) . ' #' . $origemId
                    . ' não encontrada na base.', 404);
            }
            $dOrigem = (array)($rOrigem['data']['data'] ?? []);
            if ($clienteNome === '') {
                $clienteNome = $texto($dOrigem['cliente_nome']
                    ?? $dOrigem['nome_cliente'] ?? ($dOrigem['cliente']['nome'] ?? ''), 160);
            }
            if ($endereco === '') {
                $endereco = $texto($dOrigem['endereco'] ?? '', 255);
            }
        }
        $valorReceber = max(0, $dinheiro($body['valor_a_receber'] ?? $body['valor'] ?? 0));
        $trocoPara = isset($body['troco_para']) && $body['troco_para'] !== ''
            ? max(0, $dinheiro($body['troco_para'])) : null;
        $trocoALevar = entregasTrocoALevar($valorReceber, $trocoPara,
            $body['troco_a_levar'] ?? $body['troco_levar'] ?? null);
        $uuid = $texto($body['uuid'] ?? '', 64);
        if ($uuid !== '') {
            $ja = $one("SELECT id FROM `{$p}entregas_entregas` WHERE uuid = ? LIMIT 1", [$uuid]);
            if ($ja) return [200, ['entrega' => $detalheEntrega((int)$ja['id']),
                'ja_existia' => true, 'avisos' => ['Entrega já inserida: nada duplicado.']]];
        }
        $hoje = date('Y-m-d');
        $ordem = (int)($one("SELECT COALESCE(MAX(rota_ordem),0) AS m
            FROM `{$p}entregas_entregas`
            WHERE entregador_id = ? AND rota_data = ?",
            [(int)$ent['id'], $hoje])['m'] ?? 0) + 1;
        $codigo = 'ENT-' . strtoupper(bin2hex(random_bytes(3)));
        $novoId = $exec("INSERT INTO `{$p}entregas_entregas`
            (uuid, codigo, origem_tipo, origem_id, modalidade, cliente_nome,
             cliente_telefone, endereco, numero, bairro, cidade, cep,
             valor_a_receber, troco_para, troco_a_levar, rota_data,
             rota_ordem, status, entregador_id, entregador_nome,
             observacoes, criado_por_nome, atribuida_em, saiu_em, aceita_em)
            VALUES (?,?,?,?, 'entrega', ?,?,?,?,?,?,?,?,?,?,?,?,?, 'a_caminho',
                    ?,?,?,?, NOW(), NOW(), NOW())",
            [$uuid !== '' ? $uuid : null, $codigo, $origemTipo, $origemId,
             $clienteNome, $texto($body['cliente_telefone'] ?? $body['telefone'] ?? '', 30),
             $endereco, $texto($body['numero'] ?? '', 20),
             $texto($body['bairro'] ?? '', 90), $texto($body['cidade'] ?? '', 90),
             $texto($body['cep'] ?? '', 12), $valorReceber, $trocoPara,
             $trocoALevar, $hoje, $ordem, (int)$ent['id'],
             (string)$ent['nome'], $texto($body['observacoes'] ?? '', 500),
             (string)$ent['nome'] . ' (app)']);
        $codigo = 'ENT-' . str_pad((string)$novoId, 6, '0', STR_PAD_LEFT);
        $exec("UPDATE `{$p}entregas_entregas` SET codigo = ? WHERE id = ?",
            [$codigo, $novoId]);
        $exec("UPDATE `{$p}entregas_entregadores`
               SET disponibilidade = 'em_rota' WHERE id = ?", [(int)$ent['id']]);
        $historico($novoId, 'criada_app',
            'Entrega inserida pelo entregador (app) e já saiu p/ entrega.');
        $nova = $buscarEntrega($novoId);
        $selecionarAtual((int)$ent['id'], (int)$novoId);
        $avisos = $aoSairEntrega($nova, true);
        if ($trocoALevar > 0) {
            $avisos[] = 'Troco a levar de R$ '
                . number_format($trocoALevar, 2, ',', '.')
                . ': confirme no app que saiu com ele.';
        }
        return [201, ['entrega' => $detalheEntrega($novoId),
            'avisos' => $avisos]];
    }
    case 'entregas/app/vale': {
        // App: ver saldo/vales (GET) e pedir vale pelas mensagens
        // (POST {valor?, texto?} -> solicitado + mensagem central).
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        if (!$cadastroAprovado($ent)) return $erroCadastro($ent);
        if ($method === 'POST') {
            if (empty($config['vale_ativo'])) {
                return $err('Vale desativado pela loja.', 403,
                    ['code' => 'VALE_DESATIVADO', 'vale_ativo' => false]);
            }
            $valorPedido = isset($body['valor']) && $body['valor'] !== ''
                ? round(max(0, $dinheiro($body['valor'])), 2) : null;
            $uuid = $texto($body['uuid'] ?? '', 64);
            if ($uuid !== '') {
                $ja = $one("SELECT * FROM `{$p}entregas_vales`
                    WHERE uuid = ? AND entregador_id = ? LIMIT 1",
                    [$uuid, (int)$ent['id']]);
                if ($ja) return [200, ['vale' => $valeOut($ja),
                    'ja_existia' => true,
                    'saldo_em_maos' => $saldoEmMaos((int)$ent['id'])]];
            }
            $formaPedido = strtolower($texto(
                $body['forma_pagamento'] ?? $body['forma'] ?? 'dinheiro', 16)) === 'pix'
                ? 'pix' : 'dinheiro';
            if ($formaPedido === 'pix'
                    && trim((string)($ent['chave_pagamento'] ?? '')) === '') {
                return $err('Cadastre sua chave Pix no Perfil p/ pedir vale por Pix.', 409,
                    ['code' => 'PIX_SEM_CHAVE']);
            }
            $saldo = $saldoEmMaos((int)$ent['id']);
            if ($formaPedido !== 'pix' && $valorPedido !== null
                    && $valorPedido > $saldo['disponivel'] + 0.005) {
                return $err('Vale pedido acima do saldo em mãos disponível (R$ '
                    . number_format($saldo['disponivel'], 2, ',', '.') . ').', 409,
                    ['code' => 'SALDO_INSUFICIENTE', 'saldo_em_maos' => $saldo]);
            }
            $textoPedido = $texto($body['texto'] ?? $body['mensagem'] ?? '', 500);
            $msgTexto = 'Pedido de vale'
                . ($formaPedido === 'pix' ? ' por Pix' : '')
                . ($valorPedido ? ' de R$ ' . number_format($valorPedido, 2, ',', '.') : '')
                . ($formaPedido === 'pix'
                    ? ' (chave: ' . (string)$ent['chave_pagamento'] . ').'
                    : ' (saldo em mãos: R$ '
                        . number_format($saldo['disponivel'], 2, ',', '.') . ').')
                . ($textoPedido !== '' ? ' ' . $textoPedido : '');
            $msgId = $exec("INSERT INTO `{$p}entregas_mensagens`
                (entregador_id, canal, autor, texto, tipo, status)
                VALUES (?, 'central', 'entregador', ?, 'vale', 'enviado')",
                [(int)$ent['id'], $msgTexto]);
            $valeId = $exec("INSERT INTO `{$p}entregas_vales`
                (uuid, entregador_id, entregador_nome, valor,
                 solicitado_valor, mensagem_id, status, forma_pagamento,
                 pix_chave, pix_titular, observacoes)
                VALUES (?,?,?,?,?,?, 'solicitado', ?, ?, ?, ?)",
                [$uuid !== '' ? $uuid : null, (int)$ent['id'],
                 (string)$ent['nome'], $valorPedido ?? 0, $valorPedido,
                 $msgId, $formaPedido,
                 $formaPedido === 'pix' ? (string)$ent['chave_pagamento'] : '',
                 $formaPedido === 'pix' ? (string)($ent['pix_titular'] ?? '') : '',
                 $textoPedido]);
            $codigo = 'VAL-' . str_pad((string)$valeId, 6, '0', STR_PAD_LEFT);
            $exec("UPDATE `{$p}entregas_vales` SET codigo = ? WHERE id = ?",
                [$codigo, $valeId]);
            $vale = $one("SELECT * FROM `{$p}entregas_vales` WHERE id = ? LIMIT 1",
                [$valeId]);
            return [201, ['vale' => $valeOut($vale),
                'saldo_em_maos' => $saldo,
                'avisos' => ['Pedido de vale enviado ao Financeiro pelas mensagens.']]];
        }
        $vales = $all("SELECT * FROM `{$p}entregas_vales`
            WHERE entregador_id = ? ORDER BY id DESC LIMIT 30",
            [(int)$ent['id']]);
        return [200, ['vale_ativo' => !empty($config['vale_ativo']),
            'saldo_em_maos' => $saldoEmMaos((int)$ent['id']),
            'vales' => array_map($valeOut, $vales),
            'pendentes' => array_values(array_filter(
                array_map($valeOut, $vales),
                fn($v) => $v['status'] === 'gerado'))]];
    }
    case 'entregas/app/vale_aceitar':
    case 'entregas/app/vale_recusar': {
        // Aceitar finaliza o vale (lançamento + comprovante);
        // recusar devolve o saldo. Repetir é idempotente.
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        if (!$cadastroAprovado($ent)) return $erroCadastro($ent);
        $aceitar = $route === 'entregas/app/vale_aceitar';
        $valeId = (int)($body['vale_id'] ?? $body['id'] ?? 0);
        $vale = $valeId ? $one("SELECT * FROM `{$p}entregas_vales`
                WHERE id = ? AND entregador_id = ? LIMIT 1",
                [$valeId, (int)$ent['id']])
            : $one("SELECT * FROM `{$p}entregas_vales`
                WHERE entregador_id = ? AND status = 'gerado'
                ORDER BY id DESC LIMIT 1", [(int)$ent['id']]);
        if (!$vale) return $err('Nenhum vale aguardando aceite.', 404);
        $statusVale = (string)$vale['status'];
        if ($aceitar && in_array($statusVale, ['aceito', 'abatido'], true)) {
            $lanc = $lancarVale($vale);
            $vale = $one("SELECT * FROM `{$p}entregas_vales` WHERE id = ? LIMIT 1",
                [(int)$vale['id']]);
            return [200, ['vale' => $valeOut($vale), 'ja_aceito' => true,
                'saldo_em_maos' => $saldoEmMaos((int)$ent['id']),
                'avisos' => array_merge(['Vale já estava aceito.'], $lanc['avisos'])]];
        }
        if (!$aceitar && $statusVale === 'recusado') {
            return [200, ['vale' => $valeOut($vale), 'ja_recusado' => true,
                'saldo_em_maos' => $saldoEmMaos((int)$ent['id'])]];
        }
        if ($statusVale !== 'gerado') {
            return $err('Vale está "' . $statusVale
                . '": só vale gerado pelo Financeiro pode ser aceito/recusado.', 409);
        }
        if ($aceitar) {
            $exec("UPDATE `{$p}entregas_vales`
                   SET status = 'aceito', aceito_em = NOW() WHERE id = ?",
                [(int)$vale['id']]);
            $vale['status'] = 'aceito';
            $vale['aceito_em'] = date('Y-m-d H:i:s');
            $lanc = $lancarVale($vale);
            $mensagemCentral((int)$ent['id'], 'Vale ' . $vale['codigo']
                . ' aceito por você: R$ '
                . number_format((float)$vale['valor'], 2, ',', '.')
                . ((($vale['forma_pagamento'] ?? 'dinheiro') === 'pix')
                    ? ' por Pix' : ' em dinheiro')
                . ', abate do seu pagamento. Comprovante no app.');
            $vale = $one("SELECT * FROM `{$p}entregas_vales` WHERE id = ? LIMIT 1",
                [(int)$vale['id']]);
            return [200, ['vale' => $valeOut($vale),
                'comprovante' => $valeOut($vale)['comprovante'],
                'saldo_em_maos' => $saldoEmMaos((int)$ent['id']),
                'avisos' => array_merge(['Vale aceito e registrado.'], $lanc['avisos'])]];
        }
        $motivo = $texto($body['motivo'] ?? $body['texto'] ?? '', 500);
        $exec("UPDATE `{$p}entregas_vales` SET status = 'recusado',
                recusado_em = NOW(), recusa_motivo = ? WHERE id = ?",
            [$motivo, (int)$vale['id']]);
        $mensagemCentral((int)$ent['id'], 'Vale ' . $vale['codigo']
            . ' recusado por você. O saldo voltou p/ conferência/acerto.');
        $vale = $one("SELECT * FROM `{$p}entregas_vales` WHERE id = ? LIMIT 1",
            [(int)$vale['id']]);
        return [200, ['vale' => $valeOut($vale),
            'saldo_em_maos' => $saldoEmMaos((int)$ent['id']),
            'avisos' => ['Vale recusado: nada foi abatido.']]];
    }
    case 'entregas/app/troco_confirmar': {
        // Entregador confirma que saiu com o troco (valor + data/hora
        // gravados; repetir é idempotente).
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        if (!$cadastroAprovado($ent)) return $erroCadastro($ent);
        $id = (int)($body['id'] ?? $body['entrega_id'] ?? 0);
        $e = $id ? $buscarEntrega($id) : null;
        if (!$e || (int)($e['entregador_id'] ?? 0) !== (int)$ent['id']) {
            return $err('Entrega não encontrada na sua fila.', 404);
        }
        if (round((float)($e['troco_a_levar'] ?? 0), 2) <= 0) {
            return [200, ['entrega' => $detalheEntrega($id),
                'avisos' => ['Esta entrega não tem troco a levar.']]];
        }
        [, $erroTroco, $jaConfirmado] = $confirmarTroco($e,
            $body['valor'] ?? $body['troco_confirmado_valor'] ?? null,
            (string)$ent['nome'] . ' (app)');
        if ($erroTroco) return $erroTroco;
        return [200, ['entrega' => $detalheEntrega($id),
            'ja_confirmado' => $jaConfirmado,
            'avisos' => [$jaConfirmado
                ? 'Troco já estava confirmado.'
                : 'Troco confirmado. Boa entrega!']]];
    }
    case 'entregas/app/config': {
        // Pré-login: marca/cor/raios/tempos/documentos/formas da
        // config do módulo (com padrões). Sem dado de entregador.
        $marca = (string)$config['app_marca_nome']
            ?: (string)($inst['name'] ?? '') ?: 'Painel Master';
        // Perfil do app (1.8.22m): logo da loja (emitente da base,
        // absoluto) + coordenadas da loja p/ o mapa fixo de fundo.
        // Acessório: qualquer falha vira logo vazio/coordenada null,
        // nunca derruba a config. Geocode reaproveita o cache da
        // base (inclusive o negativo: endereço não achado não chama
        // o Nominatim de novo a cada config).
        $empresaLogoUrl = '';
        $lojaLat = null; $lojaLon = null;
        try {
            $empresaCfg = function_exists('relatoriosEmpresa')
                ? relatoriosEmpresa($conn, $inst) : [];
            $logoCfg = trim((string)($empresaCfg['logo_url'] ?? ''));
            if (str_starts_with($logoCfg, '//')) $logoCfg = 'https:' . $logoCfg;
            if ($logoCfg !== '' && !preg_match('#^(https?://|data:image/)#i', $logoCfg)) {
                $baseCfg = rtrim(trim((string)($inst['url'] ?? '')), '/');
                $logoCfg = $baseCfg !== '' ? $baseCfg . '/' . ltrim($logoCfg, '/') : '';
            }
            if (preg_match('#^(https?://|data:image/)#i', $logoCfg)) {
                $empresaLogoUrl = $logoCfg;
            }
            $enderecoLojaCfg = trim((string)$config['endereco_loja'])
                ?: trim((string)($empresaCfg['endereco'] ?? ''));
            if ($enderecoLojaCfg !== '') {
                $geoLoja = entregasGeocodificar($conn, $p, $enderecoLojaCfg);
                if ($geoLoja) {
                    $lojaLat = (float)$geoLoja['latitude'];
                    $lojaLon = (float)$geoLoja['longitude'];
                }
            }
        } catch (Throwable $e) {
            $empresaLogoUrl = ''; $lojaLat = null; $lojaLon = null;
        }
        return [200, ['config' => [
            'marca_nome' => $marca,
            'empresa_nome' => $marca,
            'desenvolvedor' => ENTREGAS_DESENVOLVEDOR,
            'cor_primaria' => (string)$config['app_cor_primaria'],
            'raio_coleta_m' => (int)$config['app_raio_coleta_m'],
            'tempo_oferta_seg' => (int)$config['app_tempo_oferta_seg'],
            'versao_minima' => (string)$config['app_versao_minima'],
            'documentos_exigidos' => array_values(array_filter(
                explode(',', (string)$config['app_documentos_exigidos']))),
            'formas_pagamento' => array_values(array_filter(
                explode(',', (string)$config['app_formas_pagamento']))),
            'exigir_codigo_confirmacao' => !empty($config['exigir_codigo_confirmacao']),
            'codigo_confirmacao_digitos' => (int)$config['codigo_confirmacao_digitos'],
            'exigir_foto' => !empty($config['exigir_foto']),
            'exigir_assinatura' => !empty($config['exigir_assinatura']),
            // Contrato do app (basta um dos exigidos p/ concluir).
            'exige_codigo' => !empty($config['exigir_codigo_confirmacao']),
            'exige_foto' => !empty($config['exigir_foto']),
            'exige_assinatura' => !empty($config['exigir_assinatura']),
            'assinatura_ativa' => !empty($config['assinatura_ativa']),
            // Basta UM dos exigidos p/ concluir (codigo/foto/assinatura).
            'comprovante_minimo' => entregasComprovanteMinimo($config, []),
            'endereco_loja' => (string)$config['endereco_loja'],
            // Logo/coordenadas da loja p/ o card do Perfil no app
            // (null = sem endereço ou não localizado; app usa reserva).
            'empresa_logo_url' => $empresaLogoUrl,
            'loja_latitude' => $lojaLat,
            'loja_longitude' => $lojaLon,
            'vale_ativo' => !empty($config['vale_ativo']),
            'rastreio_tempo_real' => !empty($config['rastreio_tempo_real']),
            'rastreio_intervalo_seg' => (int)$config['rastreio_intervalo_seg'],
            // Pix da loja (Integrações Externas): chave/copia-e-cola
            // p/ receber; token de provedor nunca vai p/ o app.
            'pix' => function_exists('integracoesPixPublico')
                ? integracoesPixPublico($db, $cfg, $instId)
                : ['ativo' => false, 'pronto' => false],
            'painel_versao' => PAINEL_MASTER_VERSION,
            // Atualização do APK pelo próprio app (aviso discreto).
            'atualizacao_app' => entregasApkAtualizacaoInfo($db),
            'base' => ['id' => (int)($inst['id'] ?? 0),
                'nome' => (string)($inst['name'] ?? '')],
        ]]];
    }
    case 'entregas/app/clima': {
        // Previsão do tempo p/ o APK via servidor (mesmo padrão do
        // Relógio/TV: Open-Meteo pelo Painel, cache de 15 min em
        // tvClima). Coordenada: lat/lon do app (GPS) > última
        // posição do entregador (token, se houver) > padrão da TV.
        $latQ = entregasCoordenadaValida($query['lat'] ?? $query['latitude'] ?? null, -90, 90);
        $lonQ = entregasCoordenadaValida($query['lon'] ?? $query['lng']
            ?? $query['longitude'] ?? null, -180, 180);
        $dispClima = null;
        if ($latQ !== null && $lonQ !== null && ($latQ !== 0.0 || $lonQ !== 0.0)) {
            $dispClima = ['geo_lat' => $latQ, 'geo_lon' => $lonQ,
                'ip_cidade' => $texto($query['cidade'] ?? '', 80)];
        } else {
            $entClima = $entregadorDoToken();
            if ($entClima && ($entClima['ultima_lat'] ?? null) !== null
                && ($entClima['ultima_lon'] ?? null) !== null) {
                $dispClima = ['geo_lat' => (float)$entClima['ultima_lat'],
                    'geo_lon' => (float)$entClima['ultima_lon'], 'ip_cidade' => ''];
            }
        }
        $clima = function_exists('tvClima')
            ? tvClima($conn, $p, [], $dispClima) : null;
        return [200, ['clima' => $clima,
            'disponivel' => $clima !== null]];
    }
    case 'entregas/app/cadastro': {
        // Cadastro pelo APK: entra pendente, login = e-mail (celular
        // também entra), token já emitido p/ enviar documentos.
        $nome = $texto($body['nome'] ?? '', 160);
        $cpf = preg_replace('/\D+/', '', (string)($body['cpf'] ?? '')) ?? '';
        $nascimento = $texto($body['data_nascimento'] ?? $body['nascimento'] ?? '', 10);
        $celular = preg_replace('/\D+/', '', (string)($body['celular']
            ?? $body['telefone'] ?? '')) ?? '';
        if (str_starts_with($celular, '55') && strlen($celular) > 11) {
            $celular = substr($celular, 2);
        }
        $email = mb_strtolower($texto($body['email'] ?? '', 190));
        $endereco = $texto($body['endereco'] ?? '', 500);
        $senha = (string)($body['senha'] ?? '');
        if ($nome === '') return $err('Informe seu nome completo.');
        if (!entregasCpfValido($cpf)) return $err('CPF inválido. Confira os números.');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $nascimento)
            || strtotime($nascimento) === false
            || strtotime($nascimento) > time()) {
            return $err('Data de nascimento inválida (use AAAA-MM-DD).');
        }
        if (!in_array(strlen($celular), [10, 11], true)) {
            return $err('Celular inválido: informe DDD + número.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $err('E-mail inválido. Confira e tente de novo.');
        }
        if ($endereco === '') return $err('Informe seu endereço.');
        if (mb_strlen($senha) < 6) return $err('Senha: mínimo de 6 caracteres.');
        $ja = $one("SELECT id FROM `{$p}entregas_entregadores`
            WHERE ativo = 1 AND (email = ? OR login = ? OR cpf = ?
                OR REPLACE(REPLACE(REPLACE(REPLACE(telefone,' ',''),'-',''),'(',''),')','') = ?)
            LIMIT 1", [$email, $email, $cpf, $celular]);
        if ($ja) {
            return $err('Já existe cadastro com este e-mail, CPF ou celular. Entre ou recupere a senha.', 409);
        }
        $token = bin2hex(random_bytes(32));
        $expira = date('Y-m-d H:i:s', time() + $config['app_token_dias'] * 86400);
        $id = $exec("INSERT INTO `{$p}entregas_entregadores`
            (nome, telefone, whatsapp, veiculo, placa, disponibilidade,
             app_navegacao, tipo, ativo, login, senha_hash, token_hash,
             token_expira_em, cpf, data_nascimento, email, endereco,
             situacao_cadastro, online)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,0)",
            [$nome, $celular, $celular, '', '', 'indisponivel',
             (string)$config['app_navegacao_padrao'], 'proprio', 1,
             mb_substr($email, 0, 80), password_hash($senha, PASSWORD_DEFAULT),
             hash('sha256', $token), $expira, $cpf, $nascimento, $email,
             $endereco, 'pendente']);
        $acessoLog($id, mb_substr($email, 0, 80), 'cadastro_app');
        $ent = $one("SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1", [$id]);
        return [201, ['token' => $token, 'expira_em' => $expira,
            'situacao_cadastro' => 'pendente',
            'mensagem' => 'Cadastro enviado. Envie os documentos e aguarde a aprovação da central.',
            'perfil' => $perfilEntregador($ent)]];
    }
    case 'entregas/app/documentos': {
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        if ($method === 'GET') {
            $docs = $all("SELECT id, tipo, mime, bytes, validade, situacao,
                    motivo, created_at, updated_at
                FROM `{$p}entregas_documentos`
                WHERE entregador_id = ? ORDER BY id DESC LIMIT 50",
                [(int)$ent['id']]);
            foreach ($docs as &$d) {
                $d['id'] = (int)$d['id'];
                $d['bytes'] = (int)$d['bytes'];
            }
            unset($d);
            return [200, ['documentos' => $docs,
                'documentos_exigidos' => array_values(array_filter(
                    explode(',', (string)$config['app_documentos_exigidos']))),
                'situacao_cadastro' => $perfilEntregador($ent)['situacao_cadastro'],
                'perfil' => $perfilEntregador($ent)]];
        }
        $tipo = mb_strtolower($texto($body['tipo'] ?? '', 40));
        $tiposOk = array_unique(array_merge(
            array_filter(explode(',', (string)$config['app_documentos_exigidos'])),
            ['selfie', 'cnh', 'documento_moto', 'comprovante_endereco', 'outro']));
        if (!in_array($tipo, $tiposOk, true)) {
            return $err('Tipo de documento inválido. Envie um dos documentos exigidos.');
        }
        $validade = $texto($body['validade'] ?? '', 10);
        if ($validade !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $validade)
                || strtotime($validade) === false)) {
            return $err('Validade inválida (use AAAA-MM-DD).');
        }
        $foto = $validarFotoApp((string)($body['foto_base64'] ?? $body['foto'] ?? ''));
        if (isset($foto[0]) && is_int($foto[0])) return $foto;
        [$fotoB64, $fotoMime, $fotoBytes] = $foto;
        $docId = $exec("INSERT INTO `{$p}entregas_documentos`
            (entregador_id, tipo, mime, foto_base64, bytes, hash, validade)
            VALUES (?,?,?,?,?,?,?)",
            [(int)$ent['id'], $tipo, $fotoMime, $fotoB64, $fotoBytes,
             hash('sha256', (string)base64_decode($fotoB64)),
             $validade !== '' ? $validade : null]);
        // Veículo pode vir junto do documento da moto.
        $placa = mb_strtoupper($texto($body['placa'] ?? '', 16));
        $modelo = $texto($body['veiculo_modelo'] ?? $body['modelo'] ?? '', 80);
        $cor = $texto($body['veiculo_cor'] ?? $body['cor'] ?? '', 40);
        $ano = (int)($body['veiculo_ano'] ?? $body['ano'] ?? 0);
        if ($placa !== '' || $modelo !== '' || $cor !== '' || $ano > 0) {
            $exec("UPDATE `{$p}entregas_entregadores` SET
                    placa = CASE WHEN ? <> '' THEN ? ELSE placa END,
                    veiculo_modelo = CASE WHEN ? <> '' THEN ? ELSE veiculo_modelo END,
                    veiculo = CASE WHEN ? <> '' THEN ? ELSE veiculo END,
                    veiculo_cor = CASE WHEN ? <> '' THEN ? ELSE veiculo_cor END,
                    veiculo_ano = CASE WHEN ? > 0 THEN ? ELSE veiculo_ano END
                   WHERE id = ?",
                [$placa, $placa, $modelo, $modelo, $modelo, $modelo,
                 $cor, $cor, $ano, $ano, (int)$ent['id']]);
        }
        $ent = $one("SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1",
            [(int)$ent['id']]);
        return [201, ['documento' => ['id' => $docId, 'tipo' => $tipo,
                'mime' => $fotoMime, 'bytes' => $fotoBytes,
                'validade' => $validade !== '' ? $validade : null,
                'situacao' => 'pendente'],
            'perfil' => $perfilEntregador($ent)]];
    }
    case 'entregas/app/recuperar': {
        // Resposta sempre genérica (não revela se a conta existe);
        // pedido fica registrado p/ a central redefinir a senha.
        $login = mb_strtolower($texto($body['login'] ?? $body['email']
            ?? $body['celular'] ?? '', 190));
        $digitos = preg_replace('/\D+/', '', $login) ?? '';
        if ($login !== '') {
            $ent = $one("SELECT id FROM `{$p}entregas_entregadores`
                WHERE ativo = 1 AND (login = ? OR email = ?
                    OR (? <> '' AND REPLACE(REPLACE(REPLACE(REPLACE(telefone,' ',''),'-',''),'(',''),')','') = ?))
                LIMIT 1", [$login, $login, $digitos, $digitos]);
            if ($ent) {
                $exec("UPDATE `{$p}entregas_entregadores`
                       SET recuperacao_solicitada_em = NOW() WHERE id = ?",
                    [(int)$ent['id']]);
                $acessoLog((int)$ent['id'], mb_substr($login, 0, 80),
                    'recuperacao_solicitada');
            }
        }
        return [200, ['ok' => true,
            'mensagem' => 'Se houver cadastro com esses dados, a central recebe o pedido e ajuda a recuperar o acesso.']];
    }
    case 'entregas/app/status': {
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        $onlineIn = $body['online'] ?? null;
        if ($onlineIn === null && isset($body['status'])) {
            $onlineIn = in_array((string)$body['status'], ['online', 'disponivel'], true);
        }
        if ($onlineIn === null) return $err('Informe se você está online ou offline.');
        $online = !empty($onlineIn) && $onlineIn !== '0' && $onlineIn !== 'offline';
        if ($online && !$cadastroAprovado($ent)) return $erroCadastro($ent);
        $emRota = (string)$ent['disponibilidade'] === 'em_rota';
        $disp = $emRota ? 'em_rota' : ($online ? 'disponivel' : 'indisponivel');
        $exec("UPDATE `{$p}entregas_entregadores` SET online = ?,
                online_em = NOW(), disponibilidade = ? WHERE id = ?",
            [$online ? 1 : 0, $disp, (int)$ent['id']]);
        $ent = $one("SELECT * FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1",
            [(int)$ent['id']]);
        return [200, ['online' => $online, 'disponibilidade' => $disp,
            'perfil' => $perfilEntregador($ent)]];
    }
    case 'entregas/app/oferta': {
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        if (!$cadastroAprovado($ent)) {
            return [200, ['oferta' => null,
                'situacao_cadastro' => $perfilEntregador($ent)['situacao_cadastro']]];
        }
        return [200, ['oferta' => $ofertaAtual($ent)]];
    }
    case 'entregas/app/recusar': {
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        if (!$cadastroAprovado($ent)) return $erroCadastro($ent);
        $id = (int)($body['id'] ?? $body['entrega_id'] ?? 0);
        $motivo = $texto($body['motivo'] ?? '', 500);
        $e = $id ? $buscarEntrega($id) : null;
        if (!$e || (int)($e['entregador_id'] ?? 0) !== (int)$ent['id']) {
            return $err('Entrega não encontrada na sua fila.', 404);
        }
        if (!in_array((string)$e['status'], ['atribuida','a_caminho'], true) || !empty($e['aceita_em'])) {
            return $err('Só recusa oferta ainda não aceita.', 409);
        }
        $exec("UPDATE `{$p}entregas_entregas` SET entregador_id = NULL,
                entregador_nome = '', status = 'aguardando', rota_ordem = 0,
                oferta_expira_em = NULL, etapa_app = '', motivo = ?
               WHERE id = ?", [$motivo, $id]);
        $historico($id, 'oferta_recusada', 'Recusada por ' . $ent['nome']
            . ($motivo !== '' ? ': ' . $motivo : '') . '; voltou p/ a fila.');
        return [200, ['ok' => true,
            'mensagem' => 'Corrida recusada e devolvida p/ a fila.']];
    }
    case 'entregas/app/evento': {
        // Mudança de etapa idempotente por event_id (fila offline do
        // APK reenvia sem duplicar). Inválida = 409, sem consumir o id.
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        if (!$cadastroAprovado($ent)) return $erroCadastro($ent);
        $eventId = $texto($body['event_id'] ?? '', 64);
        $evento = mb_strtolower($texto($body['evento'] ?? $body['acao']
            ?? $body['status'] ?? '', 40));
        // Apelidos que o APK já enviou (aceite quebrou com "Evento
        // inválido"): aceita os nomes antigos e os atuais.
        $evento = ['aceita' => 'aceitar', 'aceito' => 'aceitar',
            'iniciar_entrega' => 'iniciar', 'saiu' => 'iniciar',
            'cheguei_destino' => 'cheguei_cliente',
            'nao_consegui_entregar' => 'nao_consegui'][$evento] ?? $evento;
        $id = (int)($body['id'] ?? $body['entrega_id'] ?? 0);
        if ($eventId === '') return $err('Informe o identificador do evento.');
        if (!in_array($evento, ['aceitar', 'cheguei_coleta', 'coletado', 'iniciar',
                'cheguei_cliente', 'nao_consegui', 'devolvido'], true)) {
            return $err('Evento inválido.');
        }
        $ja = $one("SELECT * FROM `{$p}entregas_eventos_app`
            WHERE event_id = ? LIMIT 1", [$eventId]);
        if ($ja) {
            if ((int)$ja['entregador_id'] !== (int)$ent['id']
                || (int)$ja['entrega_id'] !== $id) {
                return $err('Identificador de evento já usado em outra corrida.', 409);
            }
            return [200, ['ok' => true, 'ja_registrado' => true,
                'evento' => (string)$ja['evento'],
                'entrega' => $detalheEntrega($id)]];
        }
        $e = $id ? $buscarEntrega($id) : null;
        if ($evento === 'aceitar' && $e && empty($e['entregador_id'])) {
            if (!$assumirDisponivel($ent, $id)) {
                return $err('Esta entrega já foi assumida ou não está mais aguardando. Atualize a fila.', 409);
            }
            $e = $buscarEntrega($id);
        }
        if (!$e || (int)($e['entregador_id'] ?? 0) !== (int)$ent['id']) {
            return $err('Entrega não encontrada na sua fila.', 404);
        }
        $motivo = $texto($body['motivo'] ?? '', 500);
        if ($evento === 'aceitar') {
            if (!in_array((string)$e['status'], ['atribuida', 'a_caminho', 'nao_entregue'], true)) {
                return $err('Esta entrega não está aguardando aceite.', 409);
            }
            $exec("INSERT INTO `{$p}entregas_eventos_app`
                (event_id, entregador_id, entrega_id, evento, detalhe, ocorrido_em)
                VALUES (?,?,?,?,?,NOW())",
                [$eventId, (int)$ent['id'], $id, 'aceitar', $motivo]);
            if (empty($e['aceita_em'])) {
                $exec("UPDATE `{$p}entregas_entregas` SET aceita_em = NOW(),
                        oferta_expira_em = NULL WHERE id = ?", [$id]);
                $historico($id, 'aceita_app', 'Aceita por ' . $ent['nome'] . ' no app.');
            }
            if (empty($ent['entrega_atual_id'])) {
                $selecionarAtual((int)$ent['id'], $id);
            }
            return [200, ['ok' => true, 'evento' => 'aceitar',
                'entrega' => $detalheEntrega($id)]];
        }
        if ($evento === 'nao_consegui' && $motivo === '') {
            return $err('Informe o motivo de não conseguir entregar.');
        }
        if ($evento === 'iniciar') {
            $bloqueioTroco = $trocoBloqueio($e, $body, (string)$ent['nome']);
            if ($bloqueioTroco) return $bloqueioTroco;
        }
        // Selecionar + iniciar/coletar no app implica aceitar esta
        // entrega da rota (sem isto, atribuída sem aceite travava).
        if (empty($e['aceita_em'])
            && in_array($evento, ['iniciar', 'cheguei_coleta', 'coletado'], true)
            && (string)$e['status'] === 'atribuida') {
            $exec("UPDATE `{$p}entregas_entregas`
                   SET aceita_em = NOW(), oferta_expira_em = NULL WHERE id = ?",
                [$id]);
            $e['aceita_em'] = date('Y-m-d H:i:s');
            $historico($id, 'aceita_app',
                'Aceita por ' . $ent['nome'] . ' ao iniciar no app.');
        }
        $transicao = entregasAppEventoTransicao((string)$e['status'],
            (string)($e['etapa_app'] ?? ''), $evento, !empty($e['aceita_em']));
        if ($transicao === null) {
            return $err('Esta etapa não é válida agora para esta corrida. Atualize a fila.', 409,
                ['status' => (string)$e['status'],
                 'etapa_app' => (string)($e['etapa_app'] ?? '')]);
        }
        [$novaEtapa, $novoStatus] = $transicao;
        $lat = entregasCoordenadaValida($body['latitude'] ?? $body['lat'] ?? null, -90, 90);
        $lon = entregasCoordenadaValida($body['longitude'] ?? $body['lng']
            ?? $body['lon'] ?? null, -180, 180);
        $ocorridoTs = time();
        $ocorridoIn = $body['ocorrido_em'] ?? $body['occurred_at'] ?? null;
        if (!empty($ocorridoIn)) {
            $tsIn = is_numeric($ocorridoIn) ? (int)$ocorridoIn
                : strtotime((string)$ocorridoIn);
            if ($tsIn !== false && $tsIn <= time() + 300
                && $tsIn >= time() - 7 * 86400) {
                $ocorridoTs = $tsIn;
            }
        }
        $ocorridoEm = date('Y-m-d H:i:s', $ocorridoTs);
        $exec("INSERT INTO `{$p}entregas_eventos_app`
            (event_id, entregador_id, entrega_id, evento, detalhe,
             latitude, longitude, ocorrido_em)
            VALUES (?,?,?,?,?,?,?,?)",
            [$eventId, (int)$ent['id'], $id, $evento, $motivo,
             $lat, $lon, $ocorridoEm]);
        if ($evento === 'iniciar') {
            $exec("UPDATE `{$p}entregas_entregas` SET status = 'a_caminho',
                    etapa_app = 'em_rota', saiu_em = ?, motivo = '',
                    oferta_expira_em = NULL WHERE id = ?", [$ocorridoEm, $id]);
            $exec("UPDATE `{$p}entregas_entregadores`
                   SET disponibilidade = 'em_rota' WHERE id = ?",
                [(int)$ent['id']]);
        } elseif ($evento === 'nao_consegui') {
            // Foto da ocorrência (cliente ausente/recusou) fica guardada
            // na entrega p/ a central conferir.
            $fotoOc = trim((string)($body['foto_base64'] ?? ''));
            $fotoSql = '';
            $fotoParams = [];
            if ($fotoOc !== '') {
                $fotoVal = $validarFotoApp($fotoOc);
                if (isset($fotoVal[0]) && is_int($fotoVal[0])) return $fotoVal;
                [$fB64, $fMime, $fBytes] = $fotoVal;
                $fotoSql = ', foto_base64 = ?, foto_mime = ?, foto_bytes = ?, foto_hash = ?';
                $fotoParams = [$fB64, $fMime, $fBytes,
                    hash('sha256', (string)base64_decode($fB64))];
            }
            $exec("UPDATE `{$p}entregas_entregas` SET status = 'nao_entregue',
                    etapa_app = 'devolvendo', nao_entregue_em = ?,
                    motivo = ?, tentativas = tentativas + 1{$fotoSql} WHERE id = ?",
                array_merge([$ocorridoEm, $motivo], $fotoParams, [$id]));
        } else {
            $exec("UPDATE `{$p}entregas_entregas` SET etapa_app = ?
                   WHERE id = ?", [$novaEtapa, $id]);
        }
        $rotulos = ['cheguei_coleta' => 'Chegou na coleta',
            'coletado' => 'Pedido coletado', 'iniciar' => 'Saiu p/ entrega',
            'cheguei_cliente' => 'Chegou no cliente',
            'nao_consegui' => 'Não conseguiu entregar',
            'devolvido' => 'Devolvido na loja'];
        $historico($id, 'app_' . $evento, $rotulos[$evento] . ' (' . $ent['nome']
            . ', app' . ($motivo !== '' ? ' · ' . $motivo : '') . ').');
        $resposta = ['ok' => true, 'ja_registrado' => false,
            'evento' => $evento, 'etapa_app' => $novaEtapa,
            'status' => $novoStatus ?? (string)$e['status'],
            'entrega' => $detalheEntrega($id)];
        if ($evento === 'iniciar') {
            $selecionarAtual((int)$ent['id'], $id);
            $resposta['entrega_atual_id'] = $id;
            $resposta['avisos'] = $aoSairEntrega($buscarEntrega($id) ?: $e, true);
            $wa = $whatsappLink($e, 'saiu');
            $resposta['whatsapp'] = $wa['ok'] ? $wa : null;
        }
        if ($evento === 'devolvido') {
            $proxDev = $atualDaRota((int)$ent['id']);
            $selecionarAtual((int)$ent['id'],
                $proxDev ? (int)$proxDev['id'] : null);
            $resposta['proxima_entrega'] = $proxDev
                ? $detalheEntrega((int)$proxDev['id']) : null;
            $resposta['tem_proxima'] = $proxDev !== null;
        }
        return [200, $resposta];
    }
    case 'entregas/mensagens/contador': {
        // Contador leve p/ o selo/aviso da tela (polling).
        return [200, ['contador' => $mensagensTotais()]];
    }
    case 'entregas/mensagens': {
        // Sem entregador_id: lista por entregador (ativos p/ iniciar
        // conversa + quem tem histórico/pendência), atenção no topo.
        // Com entregador_id: conversa (últimas 100) + vales em aberto.
        // Abrir NÃO marca lida: marcar é ação explícita (lida) ou
        // responder.
        $entregadorId = (int)($query['entregador_id'] ?? 0);
        if ($entregadorId > 0) {
            $ent = $one("SELECT id, nome, ativo
                FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1",
                [$entregadorId]);
            if (!$ent) return $err('Entregador não encontrado.', 404);
            $msgs = $all("SELECT * FROM `{$p}entregas_mensagens`
                WHERE entregador_id = ? AND canal = 'central'
                  AND tipo IN ('mensagem','vale')
                ORDER BY id DESC LIMIT 100", [$entregadorId]);
            $vales = $all("SELECT * FROM `{$p}entregas_vales`
                WHERE entregador_id = ?
                  AND status IN ('solicitado','gerado')
                ORDER BY id DESC LIMIT 20", [$entregadorId]);
            return [200, [
                'entregador' => ['id' => (int)$ent['id'],
                    'nome' => (string)$ent['nome'],
                    'ativo' => !empty($ent['ativo'])],
                'mensagens' => array_map($mensagemOut,
                    array_reverse($msgs)),
                'vales' => array_map($valeOut, $vales),
                'contador' => $mensagensTotais()]];
        }
        $rows = $all("SELECT e.id AS entregador_id, e.nome AS entregador_nome,
                e.ativo,
                (SELECT COUNT(*) FROM `{$p}entregas_mensagens` m
                  WHERE m.entregador_id = e.id AND m.canal = 'central'
                    AND m.tipo IN ('mensagem','vale')
                    AND m.autor = 'entregador' AND m.lida_em IS NULL)
                    AS nao_lidas,
                (SELECT COUNT(*) FROM `{$p}entregas_vales` v
                  WHERE v.entregador_id = e.id
                    AND v.status = 'solicitado') AS vales_solicitados,
                (SELECT COUNT(*) FROM `{$p}entregas_vales` v
                  JOIN `{$p}entregas_mensagens` m ON m.id = v.mensagem_id
                  WHERE v.entregador_id = e.id
                    AND v.status = 'solicitado'
                    AND m.autor = 'entregador' AND m.lida_em IS NULL)
                    AS vales_msg_nao_lida,
                ult.id AS ultima_id, ult.autor AS ultima_autor,
                ult.tipo AS ultima_tipo, ult.texto AS ultima_texto,
                ult.created_at AS ultima_em
            FROM `{$p}entregas_entregadores` e
            LEFT JOIN `{$p}entregas_mensagens` ult ON ult.id = (
                SELECT MAX(m2.id) FROM `{$p}entregas_mensagens` m2
                WHERE m2.entregador_id = e.id AND m2.canal = 'central'
                  AND m2.tipo IN ('mensagem','vale'))
            WHERE e.ativo = 1 OR ult.id IS NOT NULL
               OR EXISTS (SELECT 1 FROM `{$p}entregas_vales` v2
                    WHERE v2.entregador_id = e.id
                      AND v2.status = 'solicitado')");
        $conversas = [];
        foreach ($rows as $r) {
            $naoLidas = (int)$r['nao_lidas'];
            $vales = (int)$r['vales_solicitados'];
            $conversas[] = [
                'entregador_id' => (int)$r['entregador_id'],
                'entregador_nome' => (string)$r['entregador_nome'],
                'ativo' => !empty($r['ativo']),
                'nao_lidas' => $naoLidas, 'vales_solicitados' => $vales,
                'atencao' => $naoLidas
                    + max(0, $vales - (int)$r['vales_msg_nao_lida']),
                'ultima' => empty($r['ultima_id']) ? null : [
                    'id' => (int)$r['ultima_id'],
                    'autor' => (string)$r['ultima_autor'],
                    'tipo' => (string)$r['ultima_tipo'],
                    'texto' => (string)$r['ultima_texto'],
                    'criado_em' => $r['ultima_em']]];
        }
        usort($conversas, fn($a, $b) =>
            [$b['atencao'], $b['ultima']['id'] ?? 0, $a['entregador_nome']]
            <=> [$a['atencao'], $a['ultima']['id'] ?? 0,
                $b['entregador_nome']]);
        return [200, ['conversas' => $conversas,
            'contador' => $mensagensTotais()]];
    }
    case 'entregas/mensagens/responder': {
        $entregadorId = (int)($body['entregador_id'] ?? 0);
        $textoMsg = $texto($body['texto'] ?? $body['mensagem'] ?? '', 1000);
        if (!$entregadorId || $textoMsg === '') {
            return $err('Escolha o entregador e escreva a resposta.');
        }
        $ent = $one("SELECT id, nome, ativo
            FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1",
            [$entregadorId]);
        if (!$ent) return $err('Entregador não encontrado.', 404);
        if (empty($ent['ativo'])) {
            return $err('Entregador inativo: resposta não enviada.', 409);
        }
        $msgId = $exec("INSERT INTO `{$p}entregas_mensagens`
            (entregador_id, canal, autor, texto, tipo,
             enviado_por_id, enviado_por_nome, status)
            VALUES (?, 'central', 'central', ?, 'mensagem', ?, ?, 'enviado')",
            [$entregadorId, $textoMsg, $usuarioId ?: null, $usuarioNome]);
        // Responder implica ter lido o que ele mandou até aqui.
        $exec("UPDATE `{$p}entregas_mensagens` SET lida_em = NOW()
            WHERE entregador_id = ? AND canal = 'central'
              AND tipo IN ('mensagem','vale') AND autor = 'entregador'
              AND lida_em IS NULL", [$entregadorId]);
        $msg = $one("SELECT * FROM `{$p}entregas_mensagens`
            WHERE id = ? LIMIT 1", [$msgId]);
        return [201, ['mensagem' => $mensagemOut($msg),
            'contador' => $mensagensTotais(),
            'avisos' => ['Resposta enviada p/ ' . $ent['nome']
                . ' no app.']]];
    }
    case 'entregas/mensagens/lida': {
        // {id} uma, {entregador_id} as dele, {} todas. Idempotente.
        // Vale solicitado continua no contador até o Financeiro
        // gerar/cancelar, mesmo com a mensagem lida.
        $id = (int)($body['id'] ?? 0);
        $entregadorId = (int)($body['entregador_id'] ?? 0);
        $where = ["canal = 'central'", "tipo IN ('mensagem','vale')",
            "autor = 'entregador'", 'lida_em IS NULL'];
        $params = [];
        if ($id > 0) {
            $msg = $one("SELECT id, autor, canal, tipo, lida_em
                FROM `{$p}entregas_mensagens` WHERE id = ? LIMIT 1", [$id]);
            if (!$msg || (string)$msg['autor'] !== 'entregador'
                    || (string)$msg['canal'] !== 'central'
                    || !in_array((string)$msg['tipo'],
                        ['mensagem', 'vale'], true)) {
                return $err('Mensagem não encontrada.', 404);
            }
            $where[] = 'id = ?'; $params[] = $id;
        } elseif ($entregadorId > 0) {
            $where[] = 'entregador_id = ?'; $params[] = $entregadorId;
        }
        $marcadas = (int)($one("SELECT COUNT(*) AS n
            FROM `{$p}entregas_mensagens` WHERE "
            . implode(' AND ', $where), $params)['n'] ?? 0);
        if ($marcadas > 0) {
            $exec("UPDATE `{$p}entregas_mensagens` SET lida_em = NOW()
                WHERE " . implode(' AND ', $where), $params);
        }
        return [200, ['marcadas' => $marcadas,
            'contador' => $mensagensTotais()]];
    }
    case 'entregas/alerta_enviar': {
        // Alerta da tela de pedido/Entregas p/ o entregador no app:
        // confirmação/recusa/resposta voltam p/ quem enviou.
        $podeAlertar = $podeOperar()
            || inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmPedidos')
            || inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmPedidosCriar');
        if (!$podeAlertar) {
            return $err('Sem permissão para alertar entregador (pmEntregas ou pmPedidos). Peça a um administrador.', 403);
        }
        $entregadorId = (int)($body['entregador_id'] ?? 0);
        $textoAlerta = $texto($body['texto'] ?? $body['mensagem'] ?? '', 500);
        if (!$entregadorId || $textoAlerta === '') {
            return $err('Escolha o entregador e escreva o alerta.');
        }
        $ent = $one("SELECT id, nome, ativo FROM `{$p}entregas_entregadores` WHERE id = ? LIMIT 1",
            [$entregadorId]);
        if (!$ent) return $err('Entregador não encontrado.', 404);
        if (empty($ent['ativo'])) return $err('Entregador inativo: alerta não enviado.', 409);
        // Anti-spam: teto de pendentes por entregador, teto/hora por
        // remetente e dedupe do mesmo texto em 2 minutos.
        $pendentes = $one("SELECT COUNT(*) AS n FROM `{$p}entregas_mensagens`
            WHERE entregador_id = ? AND tipo = 'alerta'
              AND status IN ('enviado','lido')", [$entregadorId]);
        if ((int)($pendentes['n'] ?? 0) >= 5) {
            return $err('Este entregador já tem 5 alertas esperando resposta. Aguarde a resposta antes de enviar outro.', 429);
        }
        $hora = $one("SELECT COUNT(*) AS n FROM `{$p}entregas_mensagens`
            WHERE tipo = 'alerta' AND enviado_por_id = ?
              AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)",
            [$usuarioId]);
        if ((int)($hora['n'] ?? 0) >= 20) {
            return $err('Muitos alertas enviados na última hora. Aguarde um pouco.', 429);
        }
        $igual = $one("SELECT id FROM `{$p}entregas_mensagens`
            WHERE entregador_id = ? AND tipo = 'alerta' AND texto = ?
              AND created_at >= DATE_SUB(NOW(), INTERVAL 2 MINUTE)
            ORDER BY id DESC LIMIT 1", [$entregadorId, $textoAlerta]);
        if ($igual) {
            return [200, ['alerta' => ['id' => (int)$igual['id'],
                'status' => 'enviado', 'duplicado' => true],
                'mensagem' => 'Alerta igual já enviado agora há pouco (não duplicou).']];
        }
        $pedidoId = (int)($body['pedido_id'] ?? 0) ?: null;
        $entregaId = (int)($body['entrega_id'] ?? 0) ?: null;
        $origemTipo = $texto($body['origem_tipo'] ?? ($pedidoId ? 'pedido' : 'entregas'), 24);
        $origemRef = $texto($body['origem_ref'] ?? '', 80);
        $alertaId = $exec("INSERT INTO `{$p}entregas_mensagens`
            (entregador_id, entrega_id, canal, autor, texto, tipo,
             pedido_id, origem_tipo, origem_ref, enviado_por_id,
             enviado_por_nome, status)
            VALUES (?,?, 'central', 'central', ?, 'alerta', ?, ?, ?, ?, ?, 'enviado')",
            [$entregadorId, $entregaId, $textoAlerta, $pedidoId,
             $origemTipo, $origemRef, $usuarioId ?: null, $usuarioNome]);
        if ($entregaId) {
            $historico($entregaId, 'alerta_entregador',
                'Alerta p/ ' . $ent['nome'] . ': ' . $textoAlerta);
        }
        return [201, ['alerta' => ['id' => $alertaId,
            'entregador_id' => $entregadorId,
            'entregador_nome' => (string)$ent['nome'],
            'texto' => $textoAlerta, 'status' => 'enviado',
            'pedido_id' => $pedidoId, 'origem_ref' => $origemRef],
            'mensagem' => 'Alerta enviado p/ ' . $ent['nome'] . ' no app.']];
    }
    case 'entregas/alertas': {
        // Status/histórico p/ quem enviou (tela pedido/Entregas).
        $podeVer = $podeOperar()
            || inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmPedidos');
        if (!$podeVer) return $err('Sem permissão para ver alertas.', 403);
        $where = ["m.tipo = 'alerta'"]; $params = [];
        if ((int)($query['pedido_id'] ?? 0) > 0) {
            $where[] = 'm.pedido_id = ?'; $params[] = (int)$query['pedido_id'];
        }
        if ((int)($query['entregador_id'] ?? 0) > 0) {
            $where[] = 'm.entregador_id = ?'; $params[] = (int)$query['entregador_id'];
        }
        if (!$ehAdmin() && (int)($query['pedido_id'] ?? 0) <= 0) {
            // Sem filtro de pedido, cada um vê os que enviou (admin vê todos).
            $where[] = 'm.enviado_por_id = ?'; $params[] = $usuarioId;
        }
        $rows = $all("SELECT m.*, e.nome AS entregador_nome
            FROM `{$p}entregas_mensagens` m
            LEFT JOIN `{$p}entregas_entregadores` e ON e.id = m.entregador_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY m.id DESC LIMIT 50", $params);
        foreach ($rows as &$r) {
            $r['id'] = (int)$r['id'];
            $r['criado_em'] = $r['created_at'];
        }
        unset($r);
        return [200, ['alertas' => $rows]];
    }
    case 'entregas/app/avisos': {
        // Consulta leve do serviço em primeiro plano do APK (online,
        // app em segundo plano/fechado): oferta, mensagens não lidas,
        // alertas esperando resposta e vale aguardando aceite.
        // NÃO marca nada como lido — quem marca é abrir o chat/alerta.
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        $entId = (int)$ent['id'];
        $naoLidas = $all("SELECT id, entrega_id, canal, autor, texto, tipo,
                enviado_por_nome, created_at
            FROM `{$p}entregas_mensagens`
            WHERE entregador_id = ? AND lida_em IS NULL
              AND ((canal = 'central' AND autor = 'central'
                    AND tipo IN ('mensagem','vale'))
                   OR (canal = 'cliente' AND autor = 'cliente'))
            ORDER BY id DESC LIMIT 20", [$entId]);
        $alertasPend = $all("SELECT id, entrega_id, pedido_id, origem_tipo,
                origem_ref, texto, status, enviado_por_nome, created_at
            FROM `{$p}entregas_mensagens`
            WHERE entregador_id = ? AND tipo = 'alerta'
              AND status IN ('enviado','lido')
              AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
            ORDER BY id DESC LIMIT 10", [$entId]);
        foreach ($alertasPend as &$aPend) {
            $aPend['id'] = (int)$aPend['id'];
            $aPend['criado_em'] = $aPend['created_at'];
        }
        unset($aPend);
        $valePend = !empty($config['vale_ativo']) ? $one(
            "SELECT * FROM `{$p}entregas_vales`
             WHERE entregador_id = ? AND status = 'gerado'
             ORDER BY id DESC LIMIT 1", [$entId]) : null;
        $ultima = $naoLidas[0] ?? null;
        return [200, [
            'online' => !empty($ent['online']),
            'oferta' => $cadastroAprovado($ent) ? $ofertaAtual($ent) : null,
            'mensagens_nao_lidas' => count($naoLidas),
            'ultima_mensagem' => $ultima ? [
                'id' => (int)$ultima['id'],
                'autor' => (string)$ultima['autor'],
                'canal' => (string)$ultima['canal'],
                'tipo' => (string)($ultima['tipo'] ?? 'mensagem'),
                'texto' => (string)$ultima['texto'],
                'enviado_por_nome' => (string)($ultima['enviado_por_nome'] ?? ''),
                'criado_em' => $ultima['created_at']] : null,
            'alertas' => $alertasPend,
            'alertas_pendentes' => count($alertasPend),
            'vale_ativo' => !empty($config['vale_ativo']),
            'vale_pendente_aceite' => $valePend ? $valeOut($valePend) : null,
            'disponiveis_qtd' => $cadastroAprovado($ent) ? (int)($one(
                "SELECT COUNT(*) AS c FROM `{$p}entregas_entregas`
                 WHERE entregador_id IS NULL AND modalidade IN ('entrega','coleta')
                   AND status = 'aguardando'")['c'] ?? 0) : 0,
            'atualizacao_app' => entregasApkAtualizacaoInfo($db)]];
    }
    case 'entregas/app/alertas': {
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        $rows = $all("SELECT id, entrega_id, pedido_id, origem_tipo,
                origem_ref, texto, status, resposta_texto,
                enviado_por_nome, lida_em, respondido_em, created_at
            FROM `{$p}entregas_mensagens`
            WHERE entregador_id = ? AND tipo = 'alerta'
              AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
            ORDER BY CASE WHEN status IN ('enviado','lido') THEN 0 ELSE 1 END,
                id DESC LIMIT 30", [(int)$ent['id']]);
        // Abrir a lista marca lido (quem enviou vê o status mudar).
        $exec("UPDATE `{$p}entregas_mensagens`
            SET status = 'lido', lida_em = NOW()
            WHERE entregador_id = ? AND tipo = 'alerta' AND status = 'enviado'",
            [(int)$ent['id']]);
        foreach ($rows as &$r) {
            $r['id'] = (int)$r['id'];
            if ($r['status'] === 'enviado') $r['status'] = 'lido';
            $r['criado_em'] = $r['created_at'];
        }
        unset($r);
        $pendentes = count(array_filter($rows,
            fn($r) => in_array($r['status'], ['enviado', 'lido'], true)));
        return [200, ['alertas' => $rows, 'pendentes' => $pendentes]];
    }
    case 'entregas/app/alerta_responder': {
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        $id = (int)($body['id'] ?? 0);
        $acao = (string)($body['acao'] ?? '');
        $resposta = $texto($body['texto'] ?? $body['resposta'] ?? '', 500);
        if (!$id || !in_array($acao, ['confirmar', 'recusar', 'responder'], true)) {
            return $err('Informe o alerta e confirme, recuse ou responda.');
        }
        if ($acao === 'responder' && $resposta === '') {
            return $err('Escreva a resposta.');
        }
        $alerta = $one("SELECT * FROM `{$p}entregas_mensagens`
            WHERE id = ? AND entregador_id = ? AND tipo = 'alerta' LIMIT 1",
            [$id, (int)$ent['id']]);
        if (!$alerta) return $err('Alerta não encontrado.', 404);
        if (in_array((string)$alerta['status'],
            ['confirmado', 'recusado', 'respondido'], true)) {
            return [200, ['alerta' => ['id' => $id,
                'status' => (string)$alerta['status'], 'ja_respondido' => true],
                'mensagem' => 'Este alerta já foi respondido.']];
        }
        $novoStatus = ['confirmar' => 'confirmado',
            'recusar' => 'recusado', 'responder' => 'respondido'][$acao];
        $exec("UPDATE `{$p}entregas_mensagens`
            SET status = ?, resposta_texto = ?, respondido_em = NOW(),
                lida_em = COALESCE(lida_em, NOW())
            WHERE id = ? AND entregador_id = ?",
            [$novoStatus, $resposta, $id, (int)$ent['id']]);
        if (!empty($alerta['entrega_id'])) {
            $historico((int)$alerta['entrega_id'], 'alerta_resposta',
                'Entregador ' . $novoStatus . ' o alerta'
                . ($resposta !== '' ? ': ' . $resposta : '.'));
        }
        return [200, ['alerta' => ['id' => $id, 'status' => $novoStatus,
            'resposta_texto' => $resposta],
            'mensagem' => 'Resposta enviada p/ a loja.']];
    }
    case 'entregas/app/mensagens': {
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        $canal = (string)($body['canal'] ?? $query['canal'] ?? 'central');
        if (!in_array($canal, ['central', 'cliente'], true)) {
            return $err('Canal inválido: use central ou cliente.');
        }
        $entregaId = (int)($body['entrega_id'] ?? $query['entrega_id'] ?? 0);
        if ($canal === 'cliente' || $entregaId > 0) {
            // Cliente só da corrida ativa do próprio entregador.
            $ativa = $entregaId ? $one("SELECT id FROM `{$p}entregas_entregas`
                WHERE id = ? AND entregador_id = ?
                  AND status IN ('atribuida','a_caminho') LIMIT 1",
                [$entregaId, (int)$ent['id']]) : null;
            if (!$ativa && $canal === 'cliente') {
                $ativa = $one("SELECT id FROM `{$p}entregas_entregas`
                    WHERE entregador_id = ? AND status = 'a_caminho'
                    ORDER BY rota_ordem, prazo, id LIMIT 1", [(int)$ent['id']]);
                $entregaId = $ativa ? (int)$ativa['id'] : 0;
            }
            if ($canal === 'cliente' && !$ativa) {
                return $err('Chat com o cliente só durante a corrida ativa.', 409);
            }
            if ($entregaId > 0 && !$ativa && $canal === 'central') {
                $dona = $one("SELECT id FROM `{$p}entregas_entregas`
                    WHERE id = ? AND entregador_id = ? LIMIT 1",
                    [$entregaId, (int)$ent['id']]);
                if (!$dona) return $err('Entrega não encontrada na sua fila.', 404);
            }
        }
        if ($method === 'POST') {
            $textoMsg = $texto($body['texto'] ?? $body['mensagem'] ?? '', 1000);
            // Pedido de vale pelas mensagens: tipo=vale (valor opcional).
            if (in_array((string)($body['tipo'] ?? ''), ['vale', 'vale_pedido'], true)
                    && $canal === 'central') {
                if (empty($config['vale_ativo'])) {
                    return $err('Vale desativado pela loja.', 403,
                        ['code' => 'VALE_DESATIVADO', 'vale_ativo' => false]);
                }
                $valorPedido = isset($body['valor']) && $body['valor'] !== ''
                    ? round(max(0, $dinheiro($body['valor'])), 2)
                    : (isset($body['valor_centavos'])
                        ? round(max(0, (int)$body['valor_centavos']) / 100, 2) : null);
                $formaPedido = strtolower($texto(
                    $body['forma_pagamento'] ?? $body['forma'] ?? 'dinheiro', 16)) === 'pix'
                    ? 'pix' : 'dinheiro';
                if ($formaPedido === 'pix'
                        && trim((string)($ent['chave_pagamento'] ?? '')) === '') {
                    return $err('Cadastre sua chave Pix no Perfil p/ pedir vale por Pix.', 409,
                        ['code' => 'PIX_SEM_CHAVE']);
                }
                $saldoMsg = $saldoEmMaos((int)$ent['id']);
                if ($formaPedido !== 'pix' && $valorPedido !== null
                        && $valorPedido > $saldoMsg['disponivel'] + 0.005) {
                    return $err('Vale pedido acima do saldo em mãos disponível (R$ '
                        . number_format($saldoMsg['disponivel'], 2, ',', '.') . ').', 409,
                        ['code' => 'SALDO_INSUFICIENTE', 'saldo_em_maos' => $saldoMsg]);
                }
                if ($textoMsg === '') {
                    $textoMsg = 'Pedido de vale'
                        . ($valorPedido ? ' de R$ '
                            . number_format($valorPedido, 2, ',', '.') : '') . '.';
                }
                $msgId = $exec("INSERT INTO `{$p}entregas_mensagens`
                    (entregador_id, canal, autor, texto, tipo, status)
                    VALUES (?, 'central', 'entregador', ?, 'vale', 'enviado')",
                    [(int)$ent['id'], $textoMsg]);
                $valeId = $exec("INSERT INTO `{$p}entregas_vales`
                    (entregador_id, entregador_nome, valor, solicitado_valor,
                     mensagem_id, status, forma_pagamento, pix_chave,
                     pix_titular, observacoes)
                    VALUES (?,?,?,?,?, 'solicitado', ?, ?, ?, ?)",
                    [(int)$ent['id'], (string)$ent['nome'],
                     $valorPedido ?? 0, $valorPedido, $msgId, $formaPedido,
                     $formaPedido === 'pix' ? (string)$ent['chave_pagamento'] : '',
                     $formaPedido === 'pix' ? (string)($ent['pix_titular'] ?? '') : '',
                     $textoMsg]);
                $codigoVale = 'VAL-' . str_pad((string)$valeId, 6, '0', STR_PAD_LEFT);
                $exec("UPDATE `{$p}entregas_vales` SET codigo = ? WHERE id = ?",
                    [$codigoVale, $valeId]);
                $valeMsg = $one("SELECT * FROM `{$p}entregas_vales` WHERE id = ? LIMIT 1",
                    [$valeId]);
                return [201, ['mensagem' => ['id' => $msgId, 'canal' => 'central',
                        'autor' => 'entregador', 'texto' => $textoMsg,
                        'tipo' => 'vale', 'criado_em' => date('Y-m-d H:i:s')],
                    'vale' => $valeOut($valeMsg),
                    'saldo_em_maos' => $saldoMsg,
                    'avisos' => ['Pedido de vale enviado ao Financeiro.']]];
            }
            if ($textoMsg === '') return $err('Escreva a mensagem.');
            $msgId = $exec("INSERT INTO `{$p}entregas_mensagens`
                (entregador_id, entrega_id, canal, autor, texto)
                VALUES (?,?,?,?,?)",
                [(int)$ent['id'], $entregaId ?: null, $canal,
                 'entregador', $textoMsg]);
            return [201, ['mensagem' => ['id' => $msgId, 'canal' => $canal,
                'autor' => 'entregador', 'texto' => $textoMsg,
                'entrega_id' => $entregaId ?: null,
                'criado_em' => date('Y-m-d H:i:s')]]];
        }
        $desdeId = max(0, (int)($query['desde_id'] ?? 0));
        $whereMsg = 'entregador_id = ? AND canal = ? AND id > ?';
        $paramsMsg = [(int)$ent['id'], $canal, $desdeId];
        if ($canal === 'cliente') {
            $whereMsg .= ' AND entrega_id = ?';
            $paramsMsg[] = $entregaId;
        }
        $msgs = $all("SELECT id, entrega_id, canal, autor, texto, lida_em,
                tipo, status, created_at
            FROM `{$p}entregas_mensagens` WHERE {$whereMsg}
            ORDER BY id ASC LIMIT 200", $paramsMsg);
        $exec("UPDATE `{$p}entregas_mensagens` SET lida_em = NOW()
               WHERE entregador_id = ? AND canal = ? AND autor <> 'entregador'
                 AND lida_em IS NULL", [(int)$ent['id'], $canal]);
        foreach ($msgs as &$m) {
            $m['id'] = (int)$m['id'];
            $m['entrega_id'] = $m['entrega_id'] === null ? null : (int)$m['entrega_id'];
            $m['criado_em'] = $m['created_at'];
        }
        unset($m);
        return [200, ['mensagens' => $msgs, 'canal' => $canal,
            'entrega_id' => $entregaId ?: null]];
    }
    case 'entregas/app/ocorrencia': {
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        $tipo = mb_strtolower($texto($body['tipo'] ?? '', 40));
        if (!in_array($tipo, ['cliente_ausente', 'endereco_errado',
                'acidente', 'moto_quebrada', 'emergencia', 'outro'], true)) {
            return $err('Tipo de ocorrência inválido.');
        }
        $textoOcorr = $texto($body['texto'] ?? $body['descricao'] ?? '', 1000);
        $entregaId = (int)($body['entrega_id'] ?? $body['id'] ?? 0);
        if ($entregaId > 0) {
            $dona = $one("SELECT id FROM `{$p}entregas_entregas`
                WHERE id = ? AND entregador_id = ? LIMIT 1",
                [$entregaId, (int)$ent['id']]);
            if (!$dona) return $err('Entrega não encontrada na sua fila.', 404);
        }
        $fotoB64 = null; $fotoMime = ''; $fotoBytes = 0;
        if (!empty($body['foto_base64']) || !empty($body['foto'])) {
            $foto = $validarFotoApp((string)($body['foto_base64'] ?? $body['foto']));
            if (isset($foto[0]) && is_int($foto[0])) return $foto;
            [$fotoB64, $fotoMime, $fotoBytes] = $foto;
        }
        $ocorrId = $exec("INSERT INTO `{$p}entregas_ocorrencias`
            (entregador_id, entrega_id, tipo, texto, mime, foto_base64,
             bytes, latitude, longitude)
            VALUES (?,?,?,?,?,?,?,?,?)",
            [(int)$ent['id'], $entregaId ?: null, $tipo, $textoOcorr,
             $fotoMime, $fotoB64, $fotoBytes,
             entregasCoordenadaValida($body['latitude'] ?? $body['lat'] ?? null, -90, 90),
             entregasCoordenadaValida($body['longitude'] ?? $body['lng'] ?? null, -180, 180)]);
        if ($entregaId > 0) {
            $historico($entregaId, 'ocorrencia_app', 'Ocorrência ' . $tipo
                . ' (' . $ent['nome'] . ', app'
                . ($textoOcorr !== '' ? ' · ' . $textoOcorr : '') . ').');
        }
        return [201, ['ocorrencia' => ['id' => $ocorrId, 'tipo' => $tipo,
            'texto' => $textoOcorr, 'entrega_id' => $entregaId ?: null,
            'tem_foto' => $fotoB64 !== null, 'situacao' => 'aberta']]];
    }
    case 'entregas/app/excluir_conta': {
        // Anonimiza e desativa (histórico financeiro fica, sem dado
        // pessoal); exige senha e nenhuma corrida ativa.
        $ent = $entregadorDoToken();
        if (!$ent) return $err('Sessão expirada. Entre de novo.', 403);
        if (!password_verify((string)($body['senha'] ?? $body['senha_atual'] ?? ''),
                (string)$ent['senha_hash'])) {
            return $err('Informe sua senha para excluir a conta.', 403);
        }
        $ativas = (int)($one("SELECT COUNT(*) AS c FROM `{$p}entregas_entregas`
            WHERE entregador_id = ? AND status IN ('atribuida','a_caminho')",
            [(int)$ent['id']])['c'] ?? 0);
        if ($ativas > 0) {
            return $err('Você tem corrida ativa: conclua ou fale com a central antes de excluir a conta.', 409);
        }
        $exec("DELETE FROM `{$p}entregas_documentos` WHERE entregador_id = ?",
            [(int)$ent['id']]);
        $exec("UPDATE `{$p}entregas_ocorrencias`
               SET foto_base64 = NULL, mime = '', bytes = 0
               WHERE entregador_id = ?", [(int)$ent['id']]);
        $exec("UPDATE `{$p}entregas_entregadores` SET
                nome = 'Entregador excluído', telefone = '', whatsapp = '',
                veiculo = '', placa = '', login = '', senha_hash = '',
                codigo_acesso_hash = '', codigo_acesso_gerado_em = NULL,
                usuario_id = NULL, token_hash = '', token_expira_em = NULL,
                chave_pagamento = '', cpf = '', data_nascimento = NULL,
                email = '', endereco = '', online = 0,
                disponibilidade = 'indisponivel', ativo = 0,
                veiculo_modelo = '', veiculo_cor = '', veiculo_ano = NULL,
                pix_tipo = '', pix_titular = '', pix_documento = '',
                excluido_em = NOW()
               WHERE id = ?", [(int)$ent['id']]);
        $acessoLog((int)$ent['id'], '', 'conta_excluida', 'pelo app');
        try {
            recordAudit($db, 'WARN', 'entregas', 'entregador.conta_excluida',
                'Entregador #' . (int)$ent['id'] . ' excluiu a conta pelo app (anonimizado).',
                ['name' => 'App do entregador', 'email' => '', 'role' => 'app']);
        } catch (Throwable $e) { /* auditoria do Painel é complementar */ }
        return [200, ['ok' => true,
            'mensagem' => 'Conta excluída. Seus dados pessoais foram removidos.']];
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
        $rowsMapa = $all("SELECT en.id, en.nome, en.veiculo, en.placa, en.online, en.disponibilidade,
                en.maquininha_codigo, en.maquininha_empresa,
                en.ultima_lat, en.ultima_lon, en.ultima_posicao_em,
                lp.precisao_m, lp.velocidade_kmh, lp.bateria_pct,
                lp.latitude AS ponto_lat, lp.longitude AS ponto_lon,
                lp.registrado_em AS ponto_em,
                (SELECT COUNT(*) FROM `{$p}entregas_entregas` ea
                  WHERE ea.entregador_id = en.id AND ea.status = 'a_caminho'
                    AND ea.modalidade IN ('entrega','coleta')) AS a_caminho_qtd
            FROM `{$p}entregas_entregadores` en
            LEFT JOIN `{$p}entregas_posicoes` lp ON lp.id = (
                SELECT id FROM `{$p}entregas_posicoes`
                WHERE entregador_id = en.id
                ORDER BY registrado_em DESC, id DESC LIMIT 1)
            WHERE EXISTS (SELECT 1 FROM `{$p}entregas_entregas` e2
                    WHERE e2.entregador_id = en.id AND e2.status = 'a_caminho'
                      AND e2.modalidade IN ('entrega','coleta'))
               OR en.ultima_posicao_em >= DATE_SUB(NOW(), INTERVAL 12 HOUR)
            ORDER BY en.nome, en.id");
        $ativasMapa = [];
        foreach ($all("SELECT id, codigo, cliente_nome, bairro, status,
                latitude, longitude, entregador_id, rota_ordem,
                rota_sugerida_ordem, troco_a_levar, troco_confirmado_em
            FROM `{$p}entregas_entregas`
            WHERE status IN ('atribuida','a_caminho') AND modalidade IN ('entrega','coleta')
              AND entregador_id IS NOT NULL
            ORDER BY entregador_id, (rota_ordem = 0), rota_ordem, prazo, id") as $ea) {
            $numMapa = count($ativasMapa[(int)$ea['entregador_id']] ?? []) + 1;
            $ativasMapa[(int)$ea['entregador_id']][] = [
                'id' => (int)$ea['id'], 'codigo' => (string)$ea['codigo'],
                'cliente_nome' => (string)$ea['cliente_nome'],
                'bairro' => (string)$ea['bairro'], 'status' => (string)$ea['status'],
                'rota_ordem' => (int)$ea['rota_ordem'],
                'rota_sugerida_ordem' => (int)($ea['rota_sugerida_ordem'] ?? 0),
                // Parada numerada no mapa: sugestão pendente manda.
                'parada_numero' => (int)($ea['rota_sugerida_ordem'] ?? 0) > 0
                    ? (int)$ea['rota_sugerida_ordem'] : $numMapa,
                'troco_a_levar' => round((float)($ea['troco_a_levar'] ?? 0), 2),
                'troco_status' => (float)($ea['troco_a_levar'] ?? 0) <= 0
                    ? 'sem_troco'
                    : (!empty($ea['troco_confirmado_em'])
                        ? 'confirmado' : 'pendente'),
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
                'maquininha_codigo' => (string)($r['maquininha_codigo'] ?? ''),
                'maquininha_empresa' => (string)($r['maquininha_empresa'] ?? ''),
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
                'online' => !empty($r['online']),
                'disponibilidade' => (string)($r['disponibilidade'] ?? ''),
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
        // Site de rastreio é do módulo Entregas: página pública em
        // /rastreio na raiz da base (files/rastreio do pacote, padrão
        // /entregador). O link antigo apontava p/ api/modulos.php —
        // pasta que a hospedagem pode não servir ("página não
        // publicada") e devolvia JSON, não página.
        $baseLoja = rtrim(trim((string)($inst['url'] ?? '')), '/');
        $baseLoja = preg_replace('#/(index\.php|api(/.*)?)$#', '', $baseLoja) ?? $baseLoja;
        $link = ($baseLoja !== '' ? $baseLoja : '') . '/rastreio/?t=' . $token;
        return [200, ['rastreio_token' => $token, 'rastreio_link' => $link,
            'avisos' => ['Envie o link ao cliente: abre sem login, mostra andamento e onde está o entregador, sem endereço nem valores. Gerar de novo invalida o anterior.']]];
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
                'Distância km', 'Taxa (R$)', 'A receber (R$)', 'Recebido (R$)', 'Prazo', 'Entregue em',
                'Modalidade', 'Destino da coleta'];
            $linhasExp = array_map(fn($r) => [(string)$r['codigo'], (string)$r['cliente_nome'],
                (string)$r['bairro'], (string)$r['cidade'], (string)$r['status'],
                (string)$r['entregador_nome'],
                $r['distancia_km'] === null ? '' : number_format((float)$r['distancia_km'], 2, ',', ''),
                number_format((float)$r['taxa_entrega'], 2, ',', ''),
                number_format((float)$r['valor_a_receber'], 2, ',', ''),
                $r['valor_recebido'] === null ? '' : number_format((float)$r['valor_recebido'], 2, ',', ''),
                (string)($r['prazo'] ?? ''), (string)($r['entregue_em'] ?? ''),
                (string)($r['modalidade'] ?? 'entrega'),
                trim((string)($r['coleta_destino_nome'] ?? '')
                    . (!empty($r['coleta_destino_endereco'])
                        ? ' - ' . $r['coleta_destino_endereco'] : ''))], $rowsExp);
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
