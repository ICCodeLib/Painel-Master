<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: etiquetas-impressoes
 * Etiquetas e Gerenciador de Impressões (modelos, layouts, API).
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */


/* =====================================================================
 * Gerenciador de Impressões (mapos-etiquetas v2.0.0, evolui Etiquetas)
 * Tela própria grande em Extras -> Configurações (subitem, só quem tem
 * acesso às configurações): modelos pré-definidos p/ os demais módulos
 * (OS com QR, produto, lote do balanço, troca/devolução, pedido,
 * equipamento), impressora padrão por tipo/situação (incl. PDV) com
 * ícone configurável, perfis (Argox 80, genérica 58, Epson T20X 80;
 * 80 mm com 2/3 colunas e offset X/Y), servidor de impressões Windows
 * (ZIP pelas configurações) e log sincronizado. Backend etiquetas/* +
 * impressoes/*: modelos em app_etiquetas_modelos, impressoras/padrões/
 * log em app_impressoes_*; produto/OS/cliente pela APIv2 e registros
 * dos módulos (pedidos/trocas/balanço/equipamentos) lidos pelo Painel.
 * Contrato: docs/IMPRESSOES-BACKEND.md.
 * ===================================================================== */

/** Situações de etiqueta e campos do sistema disponíveis em cada uma. */
function etiquetasCatalogo(): array {
    $campos = [
        'empresa' => 'Empresa', 'produto_nome' => 'Nome do produto',
        'preco' => 'Preço de venda', 'estoque' => 'Estoque',
        'unidade' => 'Unidade', 'codigo' => 'Código (texto)',
        'os_numero' => 'Número da OS', 'cliente_nome' => 'Cliente',
        'cliente_telefone' => 'Telefone do cliente',
        'cliente_endereco' => 'Endereço do cliente',
        'equipamento' => 'Equipamento', 'defeito' => 'Defeito relatado',
        'status' => 'Status da OS', 'tecnico' => 'Técnico',
        'data_entrada' => 'Data de entrada', 'previsao' => 'Previsão',
        'data' => 'Data de hoje', 'texto_livre' => 'Texto livre do modelo',
        'descricao' => 'Descrição', 'lote_numero' => 'Número do lote/balanço',
        'conferente' => 'Conferente', 'lote_status' => 'Status do balanço',
        'pedido_numero' => 'Número do pedido', 'pedido_status' => 'Status do pedido',
        'pedido_valor' => 'Valor do pedido', 'pedido_itens' => 'Itens do pedido',
        'troca_numero' => 'Número da troca/devolução',
        'item_devolvido' => 'Item devolvido', 'credito' => 'Crédito',
        'troca_status' => 'Status da troca/devolução',
        'equipamento_id' => 'ID do equipamento', 'proprietario' => 'Proprietário',
        'imei_serie' => 'IMEI / nº de série', 'marca_modelo' => 'Marca / modelo',
    ];
    $situacoes = [
        'produto_preco' => ['rotulo' => 'Produto / preço', 'origem' => 'produto',
            'campos' => ['empresa', 'produto_nome', 'preco', 'codigo', 'unidade', 'estoque', 'texto_livre']],
        'codigo_barras' => ['rotulo' => 'Código de barras', 'origem' => 'produto',
            'campos' => ['produto_nome', 'codigo', 'preco', 'empresa', 'texto_livre']],
        'os_equipamento' => ['rotulo' => 'OS / equipamento do cliente', 'origem' => 'os',
            'campos' => ['empresa', 'os_numero', 'cliente_nome', 'cliente_telefone',
                'equipamento', 'descricao', 'defeito', 'status', 'tecnico',
                'data_entrada', 'previsao', 'texto_livre']],
        'prateleira' => ['rotulo' => 'Prateleira', 'origem' => 'produto',
            'campos' => ['produto_nome', 'preco', 'codigo', 'estoque', 'empresa', 'texto_livre']],
        'envio_retirada' => ['rotulo' => 'Envio / retirada', 'origem' => 'os',
            'campos' => ['empresa', 'cliente_nome', 'cliente_telefone', 'cliente_endereco',
                'os_numero', 'equipamento', 'data', 'texto_livre']],
        // Gerenciador de Impressões v2.0.0: etiquetas pré-definidas p/ os
        // demais módulos (OS com QR já é os_equipamento; produto já é
        // produto_preco/codigo_barras).
        'lote_balanco' => ['rotulo' => 'Lote do balanço (inventário)', 'origem' => 'lote',
            'campos' => ['empresa', 'lote_numero', 'descricao', 'conferente',
                'lote_status', 'data', 'texto_livre']],
        'troca_devolucao' => ['rotulo' => 'Troca / devolução', 'origem' => 'troca',
            'campos' => ['empresa', 'troca_numero', 'cliente_nome', 'item_devolvido',
                'credito', 'troca_status', 'data', 'texto_livre']],
        'pedido' => ['rotulo' => 'Pedido', 'origem' => 'pedido',
            'campos' => ['empresa', 'pedido_numero', 'cliente_nome', 'pedido_itens',
                'pedido_valor', 'pedido_status', 'data', 'texto_livre']],
        'equipamento' => ['rotulo' => 'Equipamento', 'origem' => 'equipamento',
            'campos' => ['empresa', 'equipamento', 'equipamento_id', 'proprietario',
                'marca_modelo', 'imei_serie', 'descricao', 'texto_livre']],
    ];
    return ['campos' => $campos, 'situacoes' => $situacoes,
        'fontes' => ['sistema' => 'Do sistema', 'arial' => 'Arial',
            'verdana' => 'Verdana', 'georgia' => 'Georgia', 'mono' => 'Monoespaçada'],
        'codigo_tipos' => ['barras' => 'Código de barras', 'qr' => 'QR Code',
            'ambos' => 'Barras + QR', 'nenhum' => 'Sem código'],
        'codigo_fontes' => ['auto' => 'EAN ou código individual (ID sem código)',
            'ean' => 'Só EAN (ID se não tiver)', 'individual' => 'Código individual (ID se não tiver)',
            'id' => 'Sempre o ID do produto'],
        // Tipos de impressão com impressora padrão própria (incl. PDV):
        // as situações de etiqueta + documentos dos módulos.
        'tipos_impressao' => impressoesTipos(),
        'perfis_impressora' => impressoesPerfis(),
        'icones' => impressoesIcones()];
}

/** Tipos de impressão (situação/documento) com impressora padrão. */
function impressoesTipos(): array {
    return [
        'produto_preco' => 'Etiqueta de produto / preço',
        'codigo_barras' => 'Etiqueta de código de barras',
        'os_equipamento' => 'Etiqueta de OS (QR)',
        'prateleira' => 'Etiqueta de prateleira',
        'envio_retirada' => 'Etiqueta de envio / retirada',
        'lote_balanco' => 'Etiqueta de lote do balanço',
        'troca_devolucao' => 'Etiqueta de troca / devolução',
        'pedido' => 'Etiqueta de pedido',
        'equipamento' => 'Etiqueta de equipamento',
        'pdv_comprovante' => 'PDV — comprovante de venda',
        'pdv_reducao_z' => 'PDV — Redução Z / fechamento',
        'documento_a4' => 'Documento A4 (OS, venda, relatório)',
        'termo' => 'Termo / comprovante térmico avulso',
    ];
}

/** Perfis de impressora conhecidos (largura/colunas de partida). */
function impressoesPerfis(): array {
    return [
        'argox_80' => ['rotulo' => 'Argox 80 mm (etiqueta)', 'tipo' => 'etiqueta',
            'largura_mm' => 80, 'colunas' => 2],
        'generica_58' => ['rotulo' => 'Genérica 58 mm (térmica)', 'tipo' => 'termica',
            'largura_mm' => 58, 'colunas' => 1],
        'epson_t20x_80' => ['rotulo' => 'Epson T20X 80 mm (térmica)', 'tipo' => 'termica',
            'largura_mm' => 80, 'colunas' => 2],
        'etiqueta_rolo' => ['rotulo' => 'Etiqueta em rolo (outra)', 'tipo' => 'etiqueta',
            'largura_mm' => 60, 'colunas' => 1],
        'a4' => ['rotulo' => 'Folha A4', 'tipo' => 'a4',
            'largura_mm' => 210, 'colunas' => 1],
    ];
}

/** Ícones configuráveis dos botões de impressão (só ícone na tela). */
function impressoesIcones(): array {
    return [
        'printer' => 'Impressora', 'barcode' => 'Código de barras',
        'qr-code' => 'QR Code', 'tag' => 'Etiqueta', 'tags' => 'Etiquetas',
        'receipt' => 'Comprovante', 'file-text' => 'Documento A4',
        'package' => 'Produto / pacote', 'wrench' => 'OS / bancada',
    ];
}

/** Modelos padrão semeados por situação (editáveis/excluíveis). */
function etiquetasModelosPadrao(): array {
    return [
        ['chave' => 'padrao-produto-preco', 'nome' => 'Produto e preço 60×40',
            'situacao' => 'produto_preco', 'largura_mm' => 60, 'altura_mm' => 40,
            'fonte' => 'sistema', 'fonte_tamanho_pt' => 11, 'codigo_tipo' => 'barras',
            'codigo_fonte' => 'auto', 'campos' => ['empresa', 'produto_nome', 'preco', 'codigo']],
        ['chave' => 'padrao-codigo-barras', 'nome' => 'Código de barras 50×30',
            'situacao' => 'codigo_barras', 'largura_mm' => 50, 'altura_mm' => 30,
            'fonte' => 'sistema', 'fonte_tamanho_pt' => 10, 'codigo_tipo' => 'barras',
            'codigo_fonte' => 'auto', 'campos' => ['produto_nome', 'codigo']],
        ['chave' => 'padrao-os-equipamento', 'nome' => 'OS e equipamento 80×50',
            'situacao' => 'os_equipamento', 'largura_mm' => 80, 'altura_mm' => 50,
            'fonte' => 'sistema', 'fonte_tamanho_pt' => 11, 'codigo_tipo' => 'ambos',
            'codigo_fonte' => 'auto',
            'campos' => ['empresa', 'os_numero', 'cliente_nome', 'descricao', 'equipamento', 'data_entrada']],
        ['chave' => 'padrao-prateleira', 'nome' => 'Prateleira 90×30',
            'situacao' => 'prateleira', 'largura_mm' => 90, 'altura_mm' => 30,
            'fonte' => 'sistema', 'fonte_tamanho_pt' => 12, 'codigo_tipo' => 'barras',
            'codigo_fonte' => 'auto', 'campos' => ['produto_nome', 'preco', 'codigo']],
        ['chave' => 'padrao-lote-balanco', 'nome' => 'Lote do balanço 80×40',
            'situacao' => 'lote_balanco', 'largura_mm' => 80, 'altura_mm' => 40,
            'fonte' => 'sistema', 'fonte_tamanho_pt' => 11, 'codigo_tipo' => 'ambos',
            'codigo_fonte' => 'auto',
            'campos' => ['empresa', 'lote_numero', 'descricao', 'conferente']],
        ['chave' => 'padrao-troca-devolucao', 'nome' => 'Troca / devolução 80×50',
            'situacao' => 'troca_devolucao', 'largura_mm' => 80, 'altura_mm' => 50,
            'fonte' => 'sistema', 'fonte_tamanho_pt' => 11, 'codigo_tipo' => 'ambos',
            'codigo_fonte' => 'auto',
            'campos' => ['empresa', 'troca_numero', 'cliente_nome', 'item_devolvido', 'credito']],
        ['chave' => 'padrao-pedido', 'nome' => 'Pedido 80×50',
            'situacao' => 'pedido', 'largura_mm' => 80, 'altura_mm' => 50,
            'fonte' => 'sistema', 'fonte_tamanho_pt' => 11, 'codigo_tipo' => 'ambos',
            'codigo_fonte' => 'auto',
            'campos' => ['empresa', 'pedido_numero', 'cliente_nome', 'pedido_itens', 'pedido_valor']],
        ['chave' => 'padrao-equipamento', 'nome' => 'Equipamento 60×40',
            'situacao' => 'equipamento', 'largura_mm' => 60, 'altura_mm' => 40,
            'fonte' => 'sistema', 'fonte_tamanho_pt' => 10, 'codigo_tipo' => 'ambos',
            'codigo_fonte' => 'auto',
            'campos' => ['equipamento', 'equipamento_id', 'proprietario', 'imei_serie']],
        ['chave' => 'padrao-envio-retirada', 'nome' => 'Envio / retirada 100×70',
            'situacao' => 'envio_retirada', 'largura_mm' => 100, 'altura_mm' => 70,
            'fonte' => 'sistema', 'fonte_tamanho_pt' => 12, 'codigo_tipo' => 'qr',
            'codigo_fonte' => 'auto',
            'campos' => ['empresa', 'cliente_nome', 'cliente_telefone', 'cliente_endereco', 'os_numero']],
    ];
}

function ensureEtiquetasSchema(mysqli|PmBaseDb $conn, string $prefix = 'app_'): void {
    $p = sanitizeMaposTablePrefix($prefix);
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}etiquetas_modelos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `chave_padrao` VARCHAR(64) NULL,
      `nome` VARCHAR(120) NOT NULL,
      `situacao` VARCHAR(32) NOT NULL,
      `largura_mm` DECIMAL(6,1) NOT NULL DEFAULT 60,
      `altura_mm` DECIMAL(6,1) NOT NULL DEFAULT 40,
      `fonte` VARCHAR(24) NOT NULL DEFAULT 'sistema',
      `fonte_tamanho_pt` DECIMAL(5,1) NOT NULL DEFAULT 11,
      `codigo_tipo` VARCHAR(12) NOT NULL DEFAULT 'barras',
      `codigo_fonte` VARCHAR(16) NOT NULL DEFAULT 'auto',
      `mostrar_codigo_texto` TINYINT(1) NOT NULL DEFAULT 1,
      `campos_json` TEXT NOT NULL,
      `layout_json` LONGTEXT NULL,
      `texto_livre` VARCHAR(255) NOT NULL DEFAULT '',
      `padrao` TINYINT(1) NOT NULL DEFAULT 0,
      `usuarios_id` INT NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_etq_chave_padrao` (`chave_padrao`),
      KEY `idx_etq_situacao` (`situacao`,`padrao`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Editor visual de etiqueta (Core 1.6.17m): layout arrastável do
    // modelo (elementos em % da etiqueta). Base antiga ganha a coluna
    // sem perder modelos; layout vazio = layout padrão gerado na leitura.
    $colsEtq = [];
    if ($res = @$conn->query("SHOW COLUMNS FROM `{$p}etiquetas_modelos`")) {
        while ($r = $res->fetch_assoc()) $colsEtq[strtolower($r['Field'])] = true;
        $res->free();
    }
    if (!isset($colsEtq['layout_json'])) {
        @$conn->query("ALTER TABLE `{$p}etiquetas_modelos` ADD COLUMN `layout_json` LONGTEXT NULL");
    }
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}etiquetas_impressoes` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `situacao` VARCHAR(32) NOT NULL,
      `modelo_id` INT UNSIGNED NULL,
      `modelo_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `origem` VARCHAR(32) NOT NULL DEFAULT '',
      `quantidade` INT NOT NULL DEFAULT 0,
      `itens_json` TEXT NULL,
      `usuarios_id` INT NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_etq_imp_data` (`created_at`),
      KEY `idx_etq_imp_situacao` (`situacao`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Gerenciador de Impressões v2.0.0: perfis/impressoras cadastradas,
    // impressora padrão por tipo de impressão (+ ícone do botão) e log
    // de impressões (web + sincronizado do servidor Windows).
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}impressoes_impressoras` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `nome` VARCHAR(120) NOT NULL,
      `perfil` VARCHAR(32) NOT NULL DEFAULT 'etiqueta_rolo',
      `tipo` VARCHAR(16) NOT NULL DEFAULT 'etiqueta',
      `largura_mm` DECIMAL(6,1) NOT NULL DEFAULT 80,
      `colunas` TINYINT NOT NULL DEFAULT 1,
      `offset_x_mm` DECIMAL(5,1) NOT NULL DEFAULT 0,
      `offset_y_mm` DECIMAL(5,1) NOT NULL DEFAULT 0,
      `nome_windows` VARCHAR(190) NOT NULL DEFAULT '',
      `ativo` TINYINT(1) NOT NULL DEFAULT 1,
      `usuarios_id` INT NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_imp_tipo` (`tipo`,`ativo`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}impressoes_padrao` (
      `tipo_impressao` VARCHAR(32) NOT NULL,
      `impressora_id` INT UNSIGNED NULL,
      `icone` VARCHAR(32) NOT NULL DEFAULT 'printer',
      `mostrar_botao` TINYINT(1) NOT NULL DEFAULT 1,
      `usuarios_id` INT NULL,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`tipo_impressao`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}impressoes_log` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `uuid` VARCHAR(64) NULL,
      `origem` VARCHAR(24) NOT NULL DEFAULT 'web',
      `tipo_impressao` VARCHAR(32) NOT NULL DEFAULT '',
      `documento_tipo` VARCHAR(32) NOT NULL DEFAULT '',
      `documento_ref` VARCHAR(64) NOT NULL DEFAULT '',
      `modelo_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `impressora_nome` VARCHAR(190) NOT NULL DEFAULT '',
      `quantidade` INT NOT NULL DEFAULT 1,
      `status` VARCHAR(16) NOT NULL DEFAULT 'ok',
      `detalhe` VARCHAR(500) NOT NULL DEFAULT '',
      `usuarios_id` INT NULL,
      `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `impresso_em` DATETIME NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_imp_log_uuid` (`uuid`),
      KEY `idx_imp_log_data` (`created_at`), KEY `idx_imp_log_tipo` (`tipo_impressao`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Log por terminal: app Windows informa terminal_id/nome na
    // sincronização; status 'fila' = aguardando no terminal.
    $colsLog = [];
    if ($res = @$conn->query("SHOW COLUMNS FROM `{$p}impressoes_log`")) {
        while ($r = $res->fetch_assoc()) $colsLog[strtolower($r['Field'])] = true;
        $res->free();
    }
    if (!isset($colsLog['terminal_id'])) {
        @$conn->query("ALTER TABLE `{$p}impressoes_log`
            ADD COLUMN `terminal_id` VARCHAR(64) NOT NULL DEFAULT ''");
    }
    if (!isset($colsLog['terminal_nome'])) {
        @$conn->query("ALTER TABLE `{$p}impressoes_log`
            ADD COLUMN `terminal_nome` VARCHAR(120) NOT NULL DEFAULT ''");
    }
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}impressoes_servidor` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `nome` VARCHAR(120) NOT NULL DEFAULT 'Servidor de impressões',
      `token_hash` VARCHAR(255) NOT NULL,
      `ultimo_contato_em` DATETIME NULL,
      `ultimo_ip` VARCHAR(64) NOT NULL DEFAULT '',
      `ativo` TINYINT(1) NOT NULL DEFAULT 1,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Semeia as impressoras de exemplo só com a tabela vazia (o admin
    // renomeia/ajusta; excluir todas não as traz de volta sozinho
    // porque o padrão por tipo já aponta p/ ids — sem impressora, o
    // botão volta ao comportamento anterior, sem travar).
    $st = $conn->prepare("SELECT id FROM `{$p}impressoes_impressoras` LIMIT 1");
    if ($st) {
        $st->execute();
        $temImpressora = $st->get_result()->fetch_assoc();
        $st->close();
        if (!$temImpressora) {
            $seeds = [
                ['Argox 80 mm', 'argox_80', 'etiqueta', 80, 2],
                ['Genérica 58 mm', 'generica_58', 'termica', 58, 1],
                ['Epson T20X 80 mm', 'epson_t20x_80', 'termica', 80, 2],
                ['Folha A4', 'a4', 'a4', 210, 1],
            ];
            $idsSeed = [];
            foreach ($seeds as $sd) {
                $st = $conn->prepare("INSERT INTO `{$p}impressoes_impressoras`
                    (nome, perfil, tipo, largura_mm, colunas) VALUES (?,?,?,?,?)");
                if (!$st) continue;
                $st->bind_param('sssdi', $sd[0], $sd[1], $sd[2], $sd[3], $sd[4]);
                $st->execute();
                $idsSeed[$sd[1]] = (int)$conn->insert_id;
                $st->close();
            }
            $padroesSeed = [
                'produto_preco' => ['argox_80', 'tag'], 'codigo_barras' => ['argox_80', 'barcode'],
                'os_equipamento' => ['argox_80', 'qr-code'], 'prateleira' => ['argox_80', 'tag'],
                'envio_retirada' => ['a4', 'file-text'], 'lote_balanco' => ['argox_80', 'package'],
                'troca_devolucao' => ['argox_80', 'tags'], 'pedido' => ['argox_80', 'receipt'],
                'equipamento' => ['argox_80', 'tag'],
                'pdv_comprovante' => ['epson_t20x_80', 'receipt'],
                'pdv_reducao_z' => ['epson_t20x_80', 'receipt'],
                'documento_a4' => ['a4', 'file-text'], 'termo' => ['generica_58', 'printer'],
            ];
            foreach ($padroesSeed as $tipoImp => $cfgSeed) {
                $impId = $idsSeed[$cfgSeed[0]] ?? null;
                if (!$impId) continue;
                $st = $conn->prepare("INSERT IGNORE INTO `{$p}impressoes_padrao`
                    (tipo_impressao, impressora_id, icone) VALUES (?,?,?)");
                if (!$st) continue;
                $st->bind_param('sis', $tipoImp, $impId, $cfgSeed[1]);
                $st->execute();
                $st->close();
            }
        }
    }
    // Semeia um modelo padrão por situação só quando ela não tem nenhum
    // (excluir o último da situação faz o padrão voltar na próxima abertura).
    foreach (etiquetasModelosPadrao() as $m) {
        $st = $conn->prepare("SELECT id FROM `{$p}etiquetas_modelos` WHERE situacao = ? LIMIT 1");
        if (!$st) continue;
        $st->bind_param('s', $m['situacao']);
        $st->execute();
        $existe = $st->get_result()->fetch_assoc();
        $st->close();
        if ($existe) continue;
        $st = $conn->prepare("INSERT IGNORE INTO `{$p}etiquetas_modelos`
            (chave_padrao, nome, situacao, largura_mm, altura_mm, fonte, fonte_tamanho_pt,
             codigo_tipo, codigo_fonte, campos_json, padrao)
            VALUES (?,?,?,?,?,?,?,?,?,?,1)");
        if (!$st) continue;
        $camposJson = json_encode($m['campos']);
        $st->bind_param('sssddsdsss', $m['chave'], $m['nome'], $m['situacao'],
            $m['largura_mm'], $m['altura_mm'], $m['fonte'], $m['fonte_tamanho_pt'],
            $m['codigo_tipo'], $m['codigo_fonte'], $camposJson);
        $st->execute();
        $st->close();
    }
}

/** Configurações efetivas de Etiquetas (central; padrões do manifesto). */
function etiquetasConfig(LocalDbAdapter $db, array $inst, array $ctx): array {
    $padrao = ['botoes_produtos' => true, 'botoes_os' => true,
        'botoes_inventario' => true, 'situacao_produtos' => 'produto_preco',
        'situacao_os' => 'os_equipamento', 'situacao_inventario' => 'prateleira',
        'formato_padrao' => 'folha', 'copias_padrao' => 1,
        'servidor_ativo' => true, 'log_retencao_dias' => 180,
        'impressora_padrao_tipo' => 'todas', 'impressoras' => '',
        'botoes_qr_busca' => true,
        // Botão da OS (Etiquetas v2.0.4): nativos intactos + 1 botão
        // só-ícones com as impressões automáticas escolhidas na central.
        'os_automatica_termica' => true, 'os_automatica_etiqueta_os' => true,
        'os_automatica_a4' => true, 'os_automatica_codigo_barras' => false,
        'os_automatica_envio_retirada' => false,
        'os_automatica_ordem' => 'termica,etiqueta_os,a4',
        'relatorios_ativos' => true];
    try {
        $slug = (string)($ctx['module_slug'] ?? '') ?: 'mapos-etiquetas';
        $row = function_exists('moduleConfigModuleRow') ? moduleConfigModuleRow($db, $slug) : null;
        if ($row) {
            [, $values] = moduleConfigEffective($db, $inst, $row);
            foreach ($padrao as $k => $v) {
                if (array_key_exists($k, (array)$values)) $padrao[$k] = $values[$k];
            }
        }
    } catch (Throwable $e) { /* central ilegível: valem os padrões */ }
    foreach (['botoes_produtos', 'botoes_os', 'botoes_inventario', 'servidor_ativo', 'botoes_qr_busca', 'relatorios_ativos', 'os_automatica_termica', 'os_automatica_etiqueta_os', 'os_automatica_a4', 'os_automatica_codigo_barras', 'os_automatica_envio_retirada'] as $k) {
        $padrao[$k] = !empty($padrao[$k]);
    }
    $catalogo = etiquetasCatalogo();
    foreach (['situacao_produtos', 'situacao_os', 'situacao_inventario'] as $k) {
        if (!isset($catalogo['situacoes'][(string)$padrao[$k]])) {
            $padrao[$k] = ['situacao_produtos' => 'produto_preco',
                'situacao_os' => 'os_equipamento',
                'situacao_inventario' => 'prateleira'][$k];
        }
    }
    if (!in_array($padrao['formato_padrao'], ['folha', 'rolo'], true)) $padrao['formato_padrao'] = 'folha';
    $padrao['copias_padrao'] = max(1, min(50, (int)$padrao['copias_padrao']));
    $padrao['os_automatica_ordem'] = mb_substr(
        preg_replace('/[^a-z0-9_,]/', '', strtolower((string)$padrao['os_automatica_ordem'])), 0, 120)
        ?: 'termica,etiqueta_os,a4';
    $padrao['log_retencao_dias'] = max(7, min(3650, (int)$padrao['log_retencao_dias']));
    // Impressora padrão (QR/impressão 1.6.9m): tipo que filtra os botões
    // só-ícone (só aparece o que sai naquela impressora) + lista
    // selecionável no modal de etiqueta ("Nome|tipo" por linha; tipo
    // a4|termica|etiqueta|codigo_barras). O navegador não enumera nem
    // troca a impressora física: a seleção define formato da página e o
    // nome vai no topo da folha p/ conferir na janela de impressão.
    if (!in_array($padrao['impressora_padrao_tipo'],
        ['todas', 'a4', 'termica', 'etiqueta', 'codigo_barras'], true)) {
        $padrao['impressora_padrao_tipo'] = 'todas';
    }
    $impressoras = [];
    foreach (preg_split('/\r\n|\r|\n/', (string)$padrao['impressoras']) as $linha) {
        $linha = trim($linha);
        if ($linha === '') continue;
        $partes = array_map('trim', explode('|', $linha, 2));
        $tipoImp = strtolower($partes[1] ?? 'etiqueta');
        if (!in_array($tipoImp, ['a4', 'termica', 'etiqueta', 'codigo_barras'], true)) $tipoImp = 'etiqueta';
        $impressoras[] = ['nome' => mb_substr($partes[0], 0, 80), 'tipo' => $tipoImp];
        if (count($impressoras) >= 20) break;
    }
    if (!$impressoras) {
        $impressoras = [['nome' => 'Folha A4', 'tipo' => 'a4'],
            ['nome' => 'Térmica (bobina)', 'tipo' => 'termica'],
            ['nome' => 'Etiqueta (rolo)', 'tipo' => 'etiqueta'],
            ['nome' => 'Código de barras', 'tipo' => 'codigo_barras']];
    }
    $padrao['impressoras_lista'] = $impressoras;
    return $padrao;
}

/** Dígito verificador EAN-13/EAN-8/UPC-A confere? */
function etiquetasEanValido(string $codigo): bool {
    if (!ctype_digit($codigo)) return false;
    $n = strlen($codigo);
    if (!in_array($n, [8, 12, 13], true)) return false;
    $soma = 0;
    for ($i = 0; $i < $n - 1; $i++) {
        $peso = (($n - 1 - $i) % 2 === 1) ? 3 : 1;
        $soma += ((int)$codigo[$i]) * $peso;
    }
    return ((10 - ($soma % 10)) % 10) === (int)$codigo[$n - 1];
}

/**
 * Layout visual da etiqueta (Core 1.6.17m, editor arrastável):
 * modelo.layout = {versao:1, elementos:[{id, tipo:'campo'|'codigo'|
 * 'imagem'|'texto', campo?, texto?, src?, x, y, largura, altura
 * (percentuais 0–100 da etiqueta), alinhamento:'left'|'center'|'right',
 * fonte_pt, negrito, ordem}]}. codigo_tipo do modelo continua mandando
 * no elemento 'codigo' (barras/QR/ambos/nenhum).
 */

/** Normaliza/valida layout vindo da tela; elemento inválido é descartado. */
function etiquetasLayoutNormalizar($layoutIn, array $permitidos, ?string &$erroImagem = null): ?array {
    $erroImagem = null;
    if (is_string($layoutIn)) $layoutIn = json_decode($layoutIn, true);
    if (!is_array($layoutIn) || !is_array($layoutIn['elementos'] ?? null)) return null;
    $elementos = [];
    $ids = [];
    $temCodigo = false;
    foreach ($layoutIn['elementos'] as $idx => $el) {
        if (count($elementos) >= 30) break;
        if (!is_array($el)) continue;
        $tipo = (string)($el['tipo'] ?? '');
        if (!in_array($tipo, ['campo', 'codigo', 'imagem', 'texto'], true)) continue;
        $item = ['tipo' => $tipo];
        if ($tipo === 'campo') {
            $campo = (string)($el['campo'] ?? '');
            if (!in_array($campo, $permitidos, true)) continue;
            $item['campo'] = $campo;
        } elseif ($tipo === 'texto') {
            $texto = mb_substr(trim((string)($el['texto'] ?? '')), 0, 120);
            if ($texto === '') continue;
            $item['texto'] = $texto;
        } elseif ($tipo === 'imagem') {
            $src = trim((string)($el['src'] ?? ''));
            if (preg_match('#^data:image/(png|jpeg|webp|gif);base64,([A-Za-z0-9+/=]+)$#', $src, $mm)) {
                // ~400 KB binários ≈ 546 mil caracteres em base64.
                if (strlen($mm[2]) > 546134) {
                    $erroImagem = 'Imagem grande demais para a etiqueta. Use uma imagem de até 400 KB.';
                    continue;
                }
            } elseif (preg_match('#^https://[^\s"\'<>]{1,492}$#', $src)) {
                // URL curta https: ok.
            } else {
                continue;
            }
            $item['src'] = $src;
        } elseif ($tipo === 'codigo') {
            if ($temCodigo) continue; // um código só, sem duplicar
            $temCodigo = true;
        }
        $num = fn($v, $padrao) => is_numeric($v) ? (float)$v : $padrao;
        $largura = max(2.0, min(100.0, $num($el['largura'] ?? null, 94.0)));
        $altura = max(2.0, min(100.0, $num($el['altura'] ?? null, 12.0)));
        $x = max(0.0, min(100.0 - $largura, $num($el['x'] ?? null, 3.0)));
        $y = max(0.0, min(100.0 - $altura, $num($el['y'] ?? null, 2.0)));
        $alinhamento = (string)($el['alinhamento'] ?? '');
        if (!in_array($alinhamento, ['left', 'center', 'right'], true)) {
            $alinhamento = in_array($tipo, ['codigo', 'imagem'], true) ? 'center' : 'left';
        }
        $id = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($el['id'] ?? ''));
        $id = mb_substr($id, 0, 40) ?: ('el' . ($idx + 1));
        if (isset($ids[$id])) $id .= '-' . ($idx + 1);
        $ids[$id] = true;
        $elementos[] = ['id' => $id] + $item + [
            'x' => round($x, 2), 'y' => round($y, 2),
            'largura' => round($largura, 2), 'altura' => round($altura, 2),
            'alinhamento' => $alinhamento,
            'fonte_pt' => round(max(5.0, min(72.0, $num($el['fonte_pt'] ?? null, 11.0))), 1),
            'negrito' => !empty($el['negrito']),
            'ordem' => is_numeric($el['ordem'] ?? null) ? (int)$el['ordem'] : (int)$idx,
        ];
    }
    usort($elementos, fn($a, $b) => $a['ordem'] <=> $b['ordem']);
    return ['versao' => 1, 'elementos' => array_values($elementos)];
}

/**
 * Layout padrão bonito p/ modelo sem layout salvo (legado ou novo sem
 * editor): empresa pequena no topo, nome, preço grande/negrito, demais
 * campos e código embaixo sem duplicar o texto do código (o campo
 * 'codigo' sai quando há elemento de código, que já mostra o texto).
 */
function etiquetasLayoutPadrao(array $campos, string $codigoTipo, float $fontePt = 11.0, float $alturaMm = 40.0): array {
    $temCodigo = $codigoTipo !== 'nenhum';
    $campos = array_values(array_filter($campos,
        fn($c) => !($temCodigo && $c === 'codigo')));
    // Ordem de leitura: empresa, nome/identificação, preço, resto.
    $prioridade = ['empresa' => 0, 'produto_nome' => 1, 'equipamento' => 1,
        'cliente_nome' => 1, 'os_numero' => 2, 'lote_numero' => 2,
        'pedido_numero' => 2, 'troca_numero' => 2, 'preco' => 3,
        'credito' => 3, 'pedido_valor' => 3];
    usort($campos, fn($a, $b) => ($prioridade[$a] ?? 4) <=> ($prioridade[$b] ?? 4));
    $base = max(6.0, min(20.0, $fontePt)) * max(0.7, min(1.3, $alturaMm / 40.0));
    $estilo = function (string $campo) use ($base): array {
        // [fonte_pt, negrito, alinhamento, peso da altura]
        return match ($campo) {
            'empresa' => [max(6.0, $base - 2.5), false, 'center', 0.8],
            'produto_nome', 'equipamento', 'cliente_nome'
                => [$base * 1.25, true, 'center', 1.5],
            'preco', 'credito', 'pedido_valor'
                => [min(36.0, $base * 1.9), true, 'center', 1.9],
            'os_numero', 'lote_numero', 'pedido_numero', 'troca_numero'
                => [$base * 1.15, true, 'center', 1.2],
            default => [$base, false, 'left', 1.0],
        };
    };
    $alturaCodigo = $temCodigo ? ($codigoTipo === 'qr' ? 32.0 : 27.0) : 0.0;
    $disponivel = 96.0 - $alturaCodigo - ($temCodigo && $campos ? 2.0 : 0.0);
    $pesos = [];
    $somaPesos = 0.0;
    foreach ($campos as $campo) {
        $pesos[$campo] = $estilo($campo)[3];
        $somaPesos += $pesos[$campo];
    }
    $elementos = [];
    $y = 2.0;
    $ordem = 0;
    foreach ($campos as $campo) {
        [$fonte, $negrito, $alinhamento] = $estilo($campo);
        $altura = $somaPesos > 0 ? $disponivel * $pesos[$campo] / $somaPesos : $disponivel;
        $elementos[] = ['id' => 'campo-' . $campo, 'tipo' => 'campo', 'campo' => $campo,
            'x' => 3.0, 'y' => round($y, 2), 'largura' => 94.0,
            'altura' => round(max(2.0, $altura), 2), 'alinhamento' => $alinhamento,
            'fonte_pt' => round(max(5.0, min(72.0, $fonte)), 1),
            'negrito' => $negrito, 'ordem' => $ordem++];
        $y += $altura;
    }
    if ($temCodigo) {
        $yCodigo = $campos ? min(100.0 - $alturaCodigo - 2.0, $y + 2.0) : 2.0;
        $elementos[] = ['id' => 'codigo', 'tipo' => 'codigo',
            'x' => 8.0, 'y' => round(max(0.0, $yCodigo), 2), 'largura' => 84.0,
            'altura' => $campos ? $alturaCodigo : 96.0,
            'alinhamento' => 'center', 'fonte_pt' => round(max(5.0, $base - 1.0), 1),
            'negrito' => false, 'ordem' => $ordem];
    }
    return ['versao' => 1, 'elementos' => $elementos];
}

function moduleApiEtiquetas(LocalDbAdapter $db, array $cfg, array $ctx, string $route, string $method, array $body, array $query): ?array {
    if (!str_starts_with($route, 'etiquetas/') && !str_starts_with($route, 'impressoes/')) return null;
    $slug = (string)($ctx['module_slug'] ?? '');
    // Leitura da impressora padrão/botões e registro de log são p/ todos
    // os módulos (PDV incluído); administrar é só do Gerenciador.
    $rotasCompartilhadas = ['impressoes/padrao', 'impressoes/botoes', 'impressoes/log/registrar'];
    if ($slug !== '' && $slug !== 'mapos-etiquetas' && !in_array($route, $rotasCompartilhadas, true)) {
        return [403, ['code' => 'FORBIDDEN', 'message' => 'Rotas etiquetas/* e a administração de impressoes/* são do Gerenciador de Impressões.']];
    }
    $metodos = [
        'etiquetas/config' => ['GET'], 'etiquetas/modelos' => ['GET'],
        'etiquetas/modelos/salvar' => ['POST'], 'etiquetas/modelos/excluir' => ['POST'],
        'etiquetas/modelos/padrao' => ['POST'],
        'etiquetas/produtos' => ['GET'], 'etiquetas/os' => ['GET'],
        'etiquetas/gerar' => ['POST'], 'etiquetas/relatorios' => ['GET'],
        'etiquetas/qr' => ['POST'],
        'impressoes/estado' => ['GET'],
        'impressoes/impressoras/salvar' => ['POST'],
        'impressoes/impressoras/excluir' => ['POST'],
        'impressoes/padroes/salvar' => ['POST'],
        'impressoes/padrao' => ['GET'], 'impressoes/botoes' => ['GET'],
        'impressoes/log' => ['GET'],
        'impressoes/log/registrar' => ['POST'],
        'impressoes/log/sincronizar' => ['POST'],
        'impressoes/servidor/token' => ['POST'],
    ];
    if (!isset($metodos[$route])) {
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de impressões não encontrada.']];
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
    $usuarioAdmin = !empty($body['usuario_admin']) || !empty($query['usuario_admin']);
    $err = fn(string $msg, int $status = 422) => [$status, ['code' => 'VALIDATION', 'message' => $msg]];
    $config = etiquetasConfig($db, $inst, $ctx);
    $catalogo = etiquetasCatalogo();
    // Permissão separada por ação (reconfere no banco da base):
    // imprimir = pmEtiquetas, administrar = pmEtiquetasAdmin/admin,
    // log/reimprimir = pmEtiquetasLog. Sem usuario_id (chamada
    // legada) vale a chave do módulo, como antes.
    $temPermissao = function (string $codigo) use ($conn, $usuarioId, $usuarioAdmin): bool {
        if ($usuarioAdmin || $usuarioId === 1) return true;
        if ($usuarioId <= 0) return true;
        return function_exists('inventarioUsuarioTemPermissao')
            && inventarioUsuarioTemPermissao($conn, $usuarioId, $codigo);
    };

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
    $modeloOut = function (array $r) use ($catalogo): array {
        $campos = json_decode((string)($r['campos_json'] ?? '[]'), true);
        $campos = is_array($campos) ? array_values($campos) : [];
        // Layout salvo no editor; modelo legado (sem layout_json) abre e
        // imprime com o layout padrão bonito gerado dos campos/código.
        $layout = etiquetasLayoutNormalizar($r['layout_json'] ?? null,
            $catalogo['situacoes'][(string)$r['situacao']]['campos'] ?? []);
        if (!$layout || !$layout['elementos']) {
            $layout = etiquetasLayoutPadrao($campos, (string)$r['codigo_tipo'],
                (float)$r['fonte_tamanho_pt'], (float)$r['altura_mm']);
        }
        return ['id' => (int)$r['id'], 'nome' => (string)$r['nome'],
            'situacao' => (string)$r['situacao'],
            'largura_mm' => (float)$r['largura_mm'], 'altura_mm' => (float)$r['altura_mm'],
            'fonte' => (string)$r['fonte'], 'fonte_tamanho_pt' => (float)$r['fonte_tamanho_pt'],
            'codigo_tipo' => (string)$r['codigo_tipo'], 'codigo_fonte' => (string)$r['codigo_fonte'],
            'mostrar_codigo_texto' => !empty($r['mostrar_codigo_texto']),
            'campos' => $campos,
            'layout' => $layout,
            'texto_livre' => (string)($r['texto_livre'] ?? ''),
            'padrao' => !empty($r['padrao'])];
    };
    $listarModelos = function () use ($all, $p, $modeloOut): array {
        return array_map($modeloOut, $all(
            "SELECT * FROM `{$p}etiquetas_modelos` ORDER BY situacao, padrao DESC, nome, id"));
    };
    // Valida/normaliza um modelo vindo da tela (editor da central ou ação).
    $validarModelo = function (array $in) use ($catalogo, $err) {
        $situacao = (string)($in['situacao'] ?? '');
        if (!isset($catalogo['situacoes'][$situacao])) {
            return $err('Escolha a situação da etiqueta (produto, OS, lote do balanço, troca/devolução, pedido, equipamento etc.).');
        }
        $nome = mb_substr(trim((string)($in['nome'] ?? '')), 0, 120);
        if ($nome === '') return $err('Dê um nome ao modelo de etiqueta.');
        $largura = (float)($in['largura_mm'] ?? 0);
        $altura = (float)($in['altura_mm'] ?? 0);
        if ($largura < 20 || $largura > 210 || $altura < 10 || $altura > 297) {
            return $err('Tamanho fora do aceito: largura de 20 a 210 mm e altura de 10 a 297 mm.');
        }
        $fonte = (string)($in['fonte'] ?? 'sistema');
        if (!isset($catalogo['fontes'][$fonte])) $fonte = 'sistema';
        $tamanho = (float)($in['fonte_tamanho_pt'] ?? 11);
        if ($tamanho < 6 || $tamanho > 72) return $err('Fonte de 6 a 72 pt.');
        $codigoTipo = (string)($in['codigo_tipo'] ?? 'barras');
        if (!isset($catalogo['codigo_tipos'][$codigoTipo])) $codigoTipo = 'barras';
        $codigoFonte = (string)($in['codigo_fonte'] ?? 'auto');
        if (!isset($catalogo['codigo_fontes'][$codigoFonte])) $codigoFonte = 'auto';
        $camposIn = $in['campos'] ?? [];
        if (is_string($camposIn)) $camposIn = array_filter(array_map('trim', explode(',', $camposIn)));
        $permitidos = $catalogo['situacoes'][$situacao]['campos'];
        $campos = [];
        foreach ((array)$camposIn as $c) {
            $c = (string)$c;
            if (in_array($c, $permitidos, true) && !in_array($c, $campos, true)) $campos[] = $c;
        }
        // Layout do editor visual (opcional): elemento inválido é
        // descartado sem derrubar o salvar; imagem grande demais é o
        // único erro (pedindo imagem menor). Com layout, os campos do
        // modelo derivam dos elementos 'campo' (compatibilidade).
        $layout = null;
        if (isset($in['layout'])) {
            $layout = etiquetasLayoutNormalizar($in['layout'], $permitidos, $erroImagem);
            if ($erroImagem) return $err($erroImagem);
            if ($layout && $layout['elementos']) {
                $campos = [];
                foreach ($layout['elementos'] as $el) {
                    if ($el['tipo'] === 'campo' && !in_array($el['campo'], $campos, true)) {
                        $campos[] = $el['campo'];
                    }
                }
            } else {
                $layout = null;
            }
        }
        if (!$campos && $codigoTipo === 'nenhum' && !$layout) {
            return $err('Escolha ao menos um campo para a etiqueta (ou um código de barras/QR).');
        }
        // Sem layout da tela: padrão bonito gerado (prévia inline e
        // modelo salvo já nascem com layout p/ o editor).
        if (!$layout) {
            $layout = etiquetasLayoutPadrao($campos, $codigoTipo, $tamanho, $altura);
        }
        return ['nome' => $nome, 'situacao' => $situacao,
            'largura_mm' => round($largura, 1), 'altura_mm' => round($altura, 1),
            'fonte' => $fonte, 'fonte_tamanho_pt' => round($tamanho, 1),
            'codigo_tipo' => $codigoTipo, 'codigo_fonte' => $codigoFonte,
            'mostrar_codigo_texto' => !isset($in['mostrar_codigo_texto']) || !empty($in['mostrar_codigo_texto']),
            'campos' => $campos,
            'layout' => $layout,
            'texto_livre' => mb_substr(trim((string)($in['texto_livre'] ?? '')), 0, 255),
            'padrao' => !empty($in['padrao'])];
    };

    $impressoraOut = function (array $r): array {
        return ['id' => (int)$r['id'], 'nome' => (string)$r['nome'],
            'perfil' => (string)$r['perfil'],
            'perfil_rotulo' => impressoesPerfis()[(string)$r['perfil']]['rotulo'] ?? (string)$r['perfil'],
            'tipo' => (string)$r['tipo'], 'largura_mm' => (float)$r['largura_mm'],
            'colunas' => max(1, min(3, (int)$r['colunas'])),
            'offset_x_mm' => (float)$r['offset_x_mm'], 'offset_y_mm' => (float)$r['offset_y_mm'],
            'nome_windows' => (string)($r['nome_windows'] ?? ''),
            'ativo' => !empty($r['ativo'])];
    };
    $listarImpressoras = function () use ($all, $p, $impressoraOut): array {
        return array_map($impressoraOut, $all(
            "SELECT * FROM `{$p}impressoes_impressoras` ORDER BY ativo DESC, tipo, nome, id"));
    };
    // Padrão por tipo resolvido (impressora + ícone do botão só-ícone).
    $padroesResolvidos = function () use ($all, $p, $impressoraOut): array {
        $imps = [];
        foreach ($all("SELECT * FROM `{$p}impressoes_impressoras`") as $r) {
            $imps[(int)$r['id']] = $impressoraOut($r);
        }
        $out = [];
        foreach (impressoesTipos() as $tipoImp => $rotulo) {
            $out[$tipoImp] = ['tipo_impressao' => $tipoImp, 'rotulo' => $rotulo,
                'impressora' => null, 'icone' => 'printer', 'mostrar_botao' => true];
        }
        foreach ($all("SELECT * FROM `{$p}impressoes_padrao`") as $r) {
            $tipoImp = (string)$r['tipo_impressao'];
            if (!isset($out[$tipoImp])) continue;
            $imp = $imps[(int)($r['impressora_id'] ?? 0)] ?? null;
            $out[$tipoImp]['impressora'] = ($imp && $imp['ativo']) ? $imp : null;
            $out[$tipoImp]['icone'] = isset(impressoesIcones()[(string)$r['icone']])
                ? (string)$r['icone'] : 'printer';
            $out[$tipoImp]['mostrar_botao'] = !empty($r['mostrar_botao']);
        }
        return $out;
    };
    // Botões só-ícone de um contexto: só o que vai imprimir conforme a
    // configuração (ex.: térmica+etiqueta = 2 ícones; A4+térmica = 2
    // impressoras; +código de barras = etiqueta). Tipos pedidos na
    // ordem, sem repetir impressora+ícone, ocultos fora.
    $botoesContexto = function (array $tipos) use ($padroesResolvidos): array {
        $padroes = $padroesResolvidos();
        $out = []; $vistos = [];
        foreach ($tipos as $tipoImp) {
            $tipoImp = trim((string)$tipoImp);
            $pd = $padroes[$tipoImp] ?? null;
            if (!$pd || !$pd['mostrar_botao']) continue;
            $chave = $tipoImp . '|' . ($pd['impressora']['id'] ?? 0) . '|' . $pd['icone'];
            if (isset($vistos[$chave])) continue;
            $vistos[$chave] = true;
            $out[] = ['tipo_impressao' => $tipoImp, 'rotulo' => $pd['rotulo'],
                'icone' => $pd['icone'], 'impressora' => $pd['impressora'],
                'titulo' => $pd['rotulo'] . ($pd['impressora']
                    ? ' — ' . $pd['impressora']['nome'] : ' — impressora do navegador')];
        }
        return $out;
    };
    $registrarLog = function (array $in) use ($exec, $p, $usuarioId): void {
        $uuid = mb_substr(trim((string)($in['uuid'] ?? '')), 0, 64);
        try {
            $exec("INSERT IGNORE INTO `{$p}impressoes_log`
                (uuid, origem, tipo_impressao, documento_tipo, documento_ref, modelo_nome,
                 impressora_nome, quantidade, status, detalhe, usuarios_id, usuario_nome, impresso_em,
                 terminal_id, terminal_nome)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
                [$uuid !== '' ? $uuid : null,
                 mb_substr(trim((string)($in['origem'] ?? 'web')), 0, 24) ?: 'web',
                 mb_substr(trim((string)($in['tipo_impressao'] ?? '')), 0, 32),
                 mb_substr(trim((string)($in['documento_tipo'] ?? '')), 0, 32),
                 mb_substr(trim((string)($in['documento_ref'] ?? '')), 0, 64),
                 mb_substr(trim((string)($in['modelo_nome'] ?? '')), 0, 120),
                 mb_substr(trim((string)($in['impressora_nome'] ?? '')), 0, 190),
                 max(1, min(10000, (int)($in['quantidade'] ?? 1))),
                 in_array(($in['status'] ?? 'ok'), ['ok', 'erro', 'cancelada', 'fila'], true) ? $in['status'] : 'ok',
                 mb_substr(trim((string)($in['detalhe'] ?? '')), 0, 500),
                 isset($in['usuarios_id']) ? ((int)$in['usuarios_id'] ?: null) : ($usuarioId ?: null),
                 mb_substr(trim((string)($in['usuario_nome'] ?? '')), 0, 120),
                 !empty($in['impresso_em']) && strtotime((string)$in['impresso_em'])
                     ? date('Y-m-d H:i:s', strtotime((string)$in['impresso_em'])) : null,
                 mb_substr(trim((string)($in['terminal_id'] ?? '')), 0, 64),
                 mb_substr(trim((string)($in['terminal_nome'] ?? '')), 0, 120)]);
        } catch (Throwable $e) { /* log nunca trava a impressão */ }
    };

    try {
    ensureEtiquetasSchema($conn, $p);
    switch ($route) {
    case 'etiquetas/config': {
        return [200, ['config' => $config, 'catalogo' => $catalogo,
            'modelos' => $listarModelos(),
            'impressoras' => $listarImpressoras(),
            'padroes' => array_values($padroesResolvidos())]];
    }
    case 'etiquetas/modelos': {
        return [200, ['modelos' => $listarModelos(), 'catalogo' => $catalogo,
            'config' => $config, 'impressoras' => $listarImpressoras(),
            'padroes' => array_values($padroesResolvidos())]];
    }
    case 'impressoes/estado': {
        $servidor = $one("SELECT nome, ultimo_contato_em, ultimo_ip, ativo, created_at
                           FROM `{$p}impressoes_servidor` ORDER BY id DESC LIMIT 1");
        return [200, ['config' => $config, 'catalogo' => $catalogo,
            'modelos' => $listarModelos(), 'impressoras' => $listarImpressoras(),
            'padroes' => array_values($padroesResolvidos()),
            'servidor' => $servidor ? ['nome' => (string)$servidor['nome'],
                'ultimo_contato_em' => $servidor['ultimo_contato_em'],
                'ultimo_ip' => (string)$servidor['ultimo_ip'],
                'ativo' => !empty($servidor['ativo']),
                'token_criado_em' => $servidor['created_at']] : null]];
    }
    case 'impressoes/impressoras/salvar': {
        if (!$usuarioAdmin) return $err('Só administrador cadastra impressoras (Gerenciador de Impressões).', 403);
        $nome = mb_substr(trim((string)($body['nome'] ?? '')), 0, 120);
        if ($nome === '') return $err('Dê um nome à impressora (ex.: Argox da bancada).');
        $perfil = (string)($body['perfil'] ?? 'etiqueta_rolo');
        if (!isset(impressoesPerfis()[$perfil])) $perfil = 'etiqueta_rolo';
        $tipo = (string)($body['tipo'] ?? impressoesPerfis()[$perfil]['tipo']);
        if (!in_array($tipo, ['termica', 'etiqueta', 'a4'], true)) $tipo = 'etiqueta';
        $largura = (float)($body['largura_mm'] ?? impressoesPerfis()[$perfil]['largura_mm']);
        if ($largura < 30 || $largura > 297) return $err('Largura da impressora de 30 a 297 mm.');
        $colunas = max(1, min(3, (int)($body['colunas'] ?? 1)));
        if ($largura >= 75 && $tipo !== 'a4') $colunas = max(1, min(3, $colunas));
        else $colunas = 1;
        $offX = max(-20, min(20, (float)($body['offset_x_mm'] ?? 0)));
        $offY = max(-20, min(20, (float)($body['offset_y_mm'] ?? 0)));
        $nomeWin = mb_substr(trim((string)($body['nome_windows'] ?? '')), 0, 190);
        $ativo = !isset($body['ativo']) || !empty($body['ativo']) ? 1 : 0;
        $id = (int)($body['id'] ?? 0);
        if ($id > 0) {
            if (!$one("SELECT id FROM `{$p}impressoes_impressoras` WHERE id = ? LIMIT 1", [$id])) {
                return $err('Impressora não encontrada nesta base. Atualize a lista.', 404);
            }
            $exec("UPDATE `{$p}impressoes_impressoras` SET nome=?, perfil=?, tipo=?,
                   largura_mm=?, colunas=?, offset_x_mm=?, offset_y_mm=?, nome_windows=?,
                   ativo=?, usuarios_id=? WHERE id=?",
                [$nome, $perfil, $tipo, round($largura, 1), $colunas, round($offX, 1),
                 round($offY, 1), $nomeWin, $ativo, $usuarioId ?: null, $id]);
        } else {
            $id = $exec("INSERT INTO `{$p}impressoes_impressoras`
                (nome, perfil, tipo, largura_mm, colunas, offset_x_mm, offset_y_mm,
                 nome_windows, ativo, usuarios_id) VALUES (?,?,?,?,?,?,?,?,?,?)",
                [$nome, $perfil, $tipo, round($largura, 1), $colunas, round($offX, 1),
                 round($offY, 1), $nomeWin, $ativo, $usuarioId ?: null]);
            if (!$id) return $err('Não foi possível salvar a impressora. Tente de novo.', 500);
        }
        return [200, ['impressoras' => $listarImpressoras(),
            'padroes' => array_values($padroesResolvidos()),
            'mensagem' => 'Impressora "' . $nome . '" salva.']];
    }
    case 'impressoes/impressoras/excluir': {
        if (!$usuarioAdmin) return $err('Só administrador exclui impressoras.', 403);
        $id = (int)($body['id'] ?? 0);
        $atual = $id ? $one("SELECT * FROM `{$p}impressoes_impressoras` WHERE id = ? LIMIT 1", [$id]) : null;
        if (!$atual) return $err('Impressora não encontrada nesta base.', 404);
        $exec("UPDATE `{$p}impressoes_padrao` SET impressora_id = NULL WHERE impressora_id = ?", [$id]);
        $exec("DELETE FROM `{$p}impressoes_impressoras` WHERE id = ?", [$id]);
        return [200, ['impressoras' => $listarImpressoras(),
            'padroes' => array_values($padroesResolvidos()),
            'mensagem' => 'Impressora "' . $atual['nome'] . '" excluída; tipos que a usavam voltaram à impressora do navegador.']];
    }
    case 'impressoes/padroes/salvar': {
        if (!$usuarioAdmin) return $err('Só administrador define a impressora padrão.', 403);
        $lista = is_array($body['padroes'] ?? null) ? $body['padroes'] : [$body];
        $salvos = 0;
        foreach ($lista as $item) {
            if (!is_array($item)) continue;
            $tipoImp = (string)($item['tipo_impressao'] ?? '');
            if (!isset(impressoesTipos()[$tipoImp])) continue;
            $impId = (int)($item['impressora_id'] ?? 0) ?: null;
            if ($impId && !$one("SELECT id FROM `{$p}impressoes_impressoras` WHERE id = ? LIMIT 1", [$impId])) {
                return $err('Impressora escolhida não existe mais nesta base. Atualize a lista.', 404);
            }
            $icone = (string)($item['icone'] ?? 'printer');
            if (!isset(impressoesIcones()[$icone])) $icone = 'printer';
            $mostrar = !isset($item['mostrar_botao']) || !empty($item['mostrar_botao']) ? 1 : 0;
            $exec("INSERT INTO `{$p}impressoes_padrao`
                    (tipo_impressao, impressora_id, icone, mostrar_botao, usuarios_id)
                   VALUES (?,?,?,?,?)
                   ON DUPLICATE KEY UPDATE impressora_id=VALUES(impressora_id),
                    icone=VALUES(icone), mostrar_botao=VALUES(mostrar_botao),
                    usuarios_id=VALUES(usuarios_id)",
                [$tipoImp, $impId, $icone, $mostrar, $usuarioId ?: null]);
            $salvos++;
        }
        if (!$salvos) return $err('Nenhum tipo de impressão válido para salvar.');
        return [200, ['padroes' => array_values($padroesResolvidos()),
            'mensagem' => 'Impressora padrão e ícones salvos (' . $salvos . ' tipo(s)).']];
    }
    case 'impressoes/padrao': {
        $tipoImp = trim((string)($query['tipo'] ?? $query['tipo_impressao'] ?? ''));
        $padroes = $padroesResolvidos();
        if ($tipoImp !== '' && !isset($padroes[$tipoImp])) {
            return $err('Tipo de impressão desconhecido: ' . $tipoImp, 404);
        }
        return [200, $tipoImp !== ''
            ? ['padrao' => $padroes[$tipoImp]]
            : ['padroes' => array_values($padroes)]];
    }
    case 'impressoes/botoes': {
        $tipos = array_filter(array_map('trim',
            explode(',', (string)($query['tipos'] ?? ''))));
        if (!$tipos) return $err('Informe os tipos do contexto (?tipos=pdv_comprovante,codigo_barras).');
        return [200, ['botoes' => $botoesContexto($tipos)]];
    }
    case 'impressoes/log': {
        if (!$temPermissao('pmEtiquetasLog') && !$temPermissao('pmEtiquetasAdmin')) {
            return $err('Sem permissão para o log de impressões (pmEtiquetasLog). Peça a um administrador.', 403);
        }
        $limite = max(1, min(200, (int)($query['limite'] ?? 50)));
        $filtroStatus = trim((string)($query['status'] ?? ''));
        $filtroTerminal = trim((string)($query['terminal'] ?? ''));
        $where = []; $params = [];
        if (in_array($filtroStatus, ['ok', 'erro', 'cancelada', 'fila'], true)) {
            $where[] = 'status = ?'; $params[] = $filtroStatus;
        }
        if ($filtroTerminal !== '') {
            $where[] = '(terminal_id = ? OR terminal_nome LIKE ?)';
            $params[] = $filtroTerminal; $params[] = '%' . $filtroTerminal . '%';
        }
        $linhas = $all("SELECT id, uuid, origem, tipo_impressao, documento_tipo,
                documento_ref, modelo_nome, impressora_nome, quantidade, status,
                detalhe, usuario_nome, impresso_em, created_at,
                terminal_id, terminal_nome
            FROM `{$p}impressoes_log`"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . " ORDER BY id DESC LIMIT " . $limite, $params);
        foreach ($linhas as &$l) {
            $l['id'] = (int)$l['id']; $l['quantidade'] = (int)$l['quantidade'];
            $l['tipo_rotulo'] = impressoesTipos()[(string)$l['tipo_impressao']]
                ?? (string)$l['tipo_impressao'];
            // Reimprimir: só quando dá para remontar o lote (situação
            // conhecida + documento com id). documento_ref pode vir
            // "1,2,3" (lote) — cada id vira um item com a qtd. total
            // dividida não dá para saber: reimprime 1 de cada e a
            // tela avisa; unitário reimprime a quantidade do log.
            $ids = array_values(array_filter(array_map('intval',
                explode(',', (string)$l['documento_ref']))));
            $situacaoOk = isset($catalogo['situacoes'][(string)$l['tipo_impressao']]);
            $tipoDoc = (string)$l['documento_tipo'];
            $l['reimprimir'] = ($situacaoOk && $ids
                && in_array($tipoDoc, ['produto', 'os', 'pedido', 'troca', 'lote', 'equipamento'], true))
                ? ['situacao' => (string)$l['tipo_impressao'],
                   'itens' => array_map(fn($id) => ['tipo' => $tipoDoc, 'id' => $id,
                       'quantidade' => count($ids) === 1 ? max(1, (int)$l['quantidade']) : 1], $ids),
                   'origem' => 'reimpressao_log']
                : null;
        }
        unset($l);
        $porTerminal = $all("SELECT COALESCE(NULLIF(terminal_nome,''), NULLIF(terminal_id,''), '(web/sem terminal)') AS terminal,
                status, COUNT(*) AS total, MAX(created_at) AS ultimo_em
            FROM `{$p}impressoes_log`
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
            GROUP BY terminal, status ORDER BY terminal, status");
        foreach ($porTerminal as &$t) $t['total'] = (int)$t['total'];
        unset($t);
        $servidor = $one("SELECT ultimo_contato_em FROM `{$p}impressoes_servidor`
                           ORDER BY id DESC LIMIT 1");
        return [200, ['log' => $linhas, 'por_terminal' => $porTerminal,
            'servidor_ultimo_contato_em' => $servidor['ultimo_contato_em'] ?? null]];
    }
    case 'impressoes/log/registrar': {
        $registrarLog(array_merge($body, ['origem' => (string)($body['origem'] ?? 'web')]));
        return [200, ['mensagem' => 'Impressão registrada no log.']];
    }
    case 'impressoes/log/sincronizar': {
        // App/servidor Windows: token próprio (hash no banco) além da
        // chave do módulo; lote idempotente por uuid de cada impressão.
        if (empty($config['servidor_ativo'])) {
            return $err('Servidor de impressões desligado nas configurações.', 403);
        }
        $token = trim((string)($body['servidor_token'] ?? ''));
        $servidor = $one("SELECT * FROM `{$p}impressoes_servidor`
                           WHERE ativo = 1 ORDER BY id DESC LIMIT 1");
        if (!$servidor || $token === ''
            || !password_verify($token, (string)$servidor['token_hash'])) {
            return $err('Token do servidor de impressões inválido. Gere um novo no Gerenciador de Impressões e atualize o config do servidor.', 401);
        }
        $itens = is_array($body['itens'] ?? null) ? $body['itens'] : [];
        if (count($itens) > 500) return $err('Lote de log grande demais: no máximo 500 por sincronização.');
        $aceitos = 0;
        foreach ($itens as $item) {
            if (!is_array($item) || trim((string)($item['uuid'] ?? '')) === '') continue;
            $registrarLog(array_merge($item, ['origem' => 'servidor_windows']));
            $aceitos++;
        }
        $exec("UPDATE `{$p}impressoes_servidor` SET ultimo_contato_em = NOW(),
               ultimo_ip = ? WHERE id = ?",
            [mb_substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64), (int)$servidor['id']]);
        return [200, ['aceitos' => $aceitos,
            'mensagem' => $aceitos . ' impressão(ões) sincronizada(s) do servidor Windows.']];
    }
    case 'impressoes/servidor/token': {
        if (!$usuarioAdmin) return $err('Só administrador gera o token do servidor de impressões.', 403);
        $nome = mb_substr(trim((string)($body['nome'] ?? 'Servidor de impressões')), 0, 120)
            ?: 'Servidor de impressões';
        $token = 'pms_' . bin2hex(random_bytes(24));
        $exec("UPDATE `{$p}impressoes_servidor` SET ativo = 0 WHERE ativo = 1");
        $exec("INSERT INTO `{$p}impressoes_servidor` (nome, token_hash) VALUES (?,?)",
            [$nome, password_hash($token, PASSWORD_DEFAULT)]);
        return [200, ['servidor_token' => $token, 'nome' => $nome,
            'mensagem' => 'Token gerado (mostrado uma vez). O token anterior parou de valer; atualize o config do servidor Windows.']];
    }
    case 'etiquetas/modelos/salvar': {
        if (!$usuarioAdmin) return $err('Só administrador edita modelos de etiqueta (Extras → Configurações do Painel → Etiquetas).', 403);
        $m = $validarModelo($body);
        if (isset($m[0]) && is_int($m[0])) return $m;
        $id = (int)($body['id'] ?? 0);
        if ($id > 0) {
            $atual = $one("SELECT * FROM `{$p}etiquetas_modelos` WHERE id = ? LIMIT 1", [$id]);
            if (!$atual) return $err('Modelo não encontrado nesta base. Atualize a lista e tente de novo.', 404);
            $exec("UPDATE `{$p}etiquetas_modelos` SET nome=?, situacao=?, largura_mm=?, altura_mm=?,
                   fonte=?, fonte_tamanho_pt=?, codigo_tipo=?, codigo_fonte=?,
                   mostrar_codigo_texto=?, campos_json=?, layout_json=?, texto_livre=?, usuarios_id=? WHERE id=?",
                [$m['nome'], $m['situacao'], $m['largura_mm'], $m['altura_mm'], $m['fonte'],
                 $m['fonte_tamanho_pt'], $m['codigo_tipo'], $m['codigo_fonte'],
                 $m['mostrar_codigo_texto'] ? 1 : 0, json_encode($m['campos']),
                 json_encode($m['layout']), $m['texto_livre'], $usuarioId ?: null, $id]);
        } else {
            $id = $exec("INSERT INTO `{$p}etiquetas_modelos`
                (nome, situacao, largura_mm, altura_mm, fonte, fonte_tamanho_pt, codigo_tipo,
                 codigo_fonte, mostrar_codigo_texto, campos_json, layout_json, texto_livre, padrao, usuarios_id)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
                [$m['nome'], $m['situacao'], $m['largura_mm'], $m['altura_mm'], $m['fonte'],
                 $m['fonte_tamanho_pt'], $m['codigo_tipo'], $m['codigo_fonte'],
                 $m['mostrar_codigo_texto'] ? 1 : 0, json_encode($m['campos']),
                 json_encode($m['layout']), $m['texto_livre'], 0, $usuarioId ?: null]);
            if (!$id) return $err('Não foi possível salvar o modelo. Tente de novo.', 500);
        }
        if ($m['padrao']) {
            $exec("UPDATE `{$p}etiquetas_modelos` SET padrao = 0 WHERE situacao = ?", [$m['situacao']]);
            $exec("UPDATE `{$p}etiquetas_modelos` SET padrao = 1 WHERE id = ?", [$id]);
        } else {
            // Situação nunca fica sem padrão: se este era o padrão e deixou
            // de ser marcado, ele continua padrão até outro assumir.
            $temPadrao = $one("SELECT id FROM `{$p}etiquetas_modelos` WHERE situacao = ? AND padrao = 1 LIMIT 1",
                [$m['situacao']]);
            if (!$temPadrao) $exec("UPDATE `{$p}etiquetas_modelos` SET padrao = 1 WHERE id = ?", [$id]);
        }
        $salvo = $one("SELECT * FROM `{$p}etiquetas_modelos` WHERE id = ? LIMIT 1", [$id]);
        return [200, ['modelo' => $modeloOut($salvo), 'modelos' => $listarModelos(),
            'mensagem' => 'Modelo "' . $m['nome'] . '" salvo.']];
    }
    case 'etiquetas/modelos/excluir': {
        if (!$usuarioAdmin) return $err('Só administrador exclui modelos de etiqueta.', 403);
        $id = (int)($body['id'] ?? 0);
        $atual = $id ? $one("SELECT * FROM `{$p}etiquetas_modelos` WHERE id = ? LIMIT 1", [$id]) : null;
        if (!$atual) return $err('Modelo não encontrado nesta base.', 404);
        $exec("DELETE FROM `{$p}etiquetas_modelos` WHERE id = ?", [$id]);
        // Sem padrão na situação: o mais antigo assume (ou o semeado volta).
        ensureEtiquetasSchema($conn, $p);
        $temPadrao = $one("SELECT id FROM `{$p}etiquetas_modelos` WHERE situacao = ? AND padrao = 1 LIMIT 1",
            [(string)$atual['situacao']]);
        if (!$temPadrao) {
            $proximo = $one("SELECT id FROM `{$p}etiquetas_modelos` WHERE situacao = ? ORDER BY id LIMIT 1",
                [(string)$atual['situacao']]);
            if ($proximo) $exec("UPDATE `{$p}etiquetas_modelos` SET padrao = 1 WHERE id = ?", [(int)$proximo['id']]);
        }
        return [200, ['excluido' => $id, 'modelos' => $listarModelos(),
            'mensagem' => 'Modelo "' . $atual['nome'] . '" excluído.']];
    }
    case 'etiquetas/modelos/padrao': {
        if (!$usuarioAdmin) return $err('Só administrador define o modelo padrão.', 403);
        $id = (int)($body['id'] ?? 0);
        $atual = $id ? $one("SELECT * FROM `{$p}etiquetas_modelos` WHERE id = ? LIMIT 1", [$id]) : null;
        if (!$atual) return $err('Modelo não encontrado nesta base.', 404);
        $exec("UPDATE `{$p}etiquetas_modelos` SET padrao = 0 WHERE situacao = ?", [(string)$atual['situacao']]);
        $exec("UPDATE `{$p}etiquetas_modelos` SET padrao = 1 WHERE id = ?", [$id]);
        return [200, ['modelo' => $modeloOut($one("SELECT * FROM `{$p}etiquetas_modelos` WHERE id = ? LIMIT 1", [$id])),
            'modelos' => $listarModelos(),
            'mensagem' => '"' . $atual['nome'] . '" é o modelo padrão de '
                . $catalogo['situacoes'][(string)$atual['situacao']]['rotulo'] . '.']];
    }
    case 'etiquetas/produtos': {
        $busca = trim((string)($query['busca'] ?? ''));
        $path = 'produtos?pagina=1&por_pagina=30' . ($busca !== '' ? '&busca=' . urlencode($busca) : '');
        $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', $path);
        if (!$r['ok']) return [502, ['code' => 'MAPOS_API_ERROR', 'message' => 'Falha ao buscar produtos na base (HTTP ' . $r['status'] . ').']];
        $lista = [];
        foreach ((array)($r['data']['data'] ?? []) as $pr) {
            $lista[] = ['id' => (int)($pr['id'] ?? 0),
                'descricao' => (string)($pr['descricao'] ?? ''),
                'codigo_barras' => (string)($pr['codigo_barras'] ?? ''),
                'preco_venda' => (float)($pr['preco_venda'] ?? 0),
                'estoque' => isset($pr['estoque']) ? (int)$pr['estoque'] : null,
                'unidade' => (string)($pr['unidade'] ?? '')];
        }
        return [200, ['produtos' => $lista, 'busca' => $busca]];
    }
    case 'etiquetas/os': {
        $busca = trim((string)($query['busca'] ?? ''));
        if ($busca !== '' && ctype_digit($busca)) {
            $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'os/' . (int)$busca);
            $lista = ($r['ok'] && is_array($r['data']['data'] ?? null)) ? [$r['data']['data']] : [];
        } else {
            $path = 'os?pagina=1&por_pagina=30' . ($busca !== '' ? '&busca=' . urlencode($busca) : '');
            $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', $path);
            if (!$r['ok']) return [502, ['code' => 'MAPOS_API_ERROR', 'message' => 'Falha ao buscar OS na base (HTTP ' . $r['status'] . ').']];
            $lista = (array)($r['data']['data'] ?? []);
        }
        $out = [];
        foreach ($lista as $os) {
            $out[] = ['id' => (int)($os['id'] ?? 0),
                'cliente' => (string)($os['cliente']['nome'] ?? ''),
                'equipamento' => mb_substr(trim((string)($os['descricao_produto'] ?? '')), 0, 120),
                'status' => (string)($os['status'] ?? '')];
        }
        return [200, ['os' => $out, 'busca' => $busca]];
    }
    case 'etiquetas/gerar': {
        // Gera as etiquetas (dados resolvidos pelo Painel) p/ prévia e
        // impressão: uma, várias ou folha inteira saem daqui; a tela só
        // desenha. Itens: [{tipo: produto|os|manual, id, quantidade,
        // campos:{...}}]. Modelo: modelo_id, modelo inline (prévia do
        // editor, sem salvar) ou o padrão da situação.
        $situacao = (string)($body['situacao'] ?? '');
        if (!isset($catalogo['situacoes'][$situacao])) {
            return $err('Informe a situação da etiqueta.');
        }
        $modelo = null;
        if (!empty($body['modelo']) && is_array($body['modelo'])) {
            $m = $validarModelo(array_merge($body['modelo'], ['situacao' => $situacao]));
            if (isset($m[0]) && is_int($m[0])) return $m;
            $modelo = array_merge($m, ['id' => (int)($body['modelo']['id'] ?? 0)]);
        } elseif (!empty($body['modelo_id'])) {
            $row = $one("SELECT * FROM `{$p}etiquetas_modelos` WHERE id = ? LIMIT 1",
                [(int)$body['modelo_id']]);
            if (!$row) return $err('Modelo de etiqueta não encontrado nesta base.', 404);
            $modelo = $modeloOut($row);
            $situacao = $modelo['situacao'];
        } else {
            $row = $one("SELECT * FROM `{$p}etiquetas_modelos`
                         WHERE situacao = ? ORDER BY padrao DESC, id LIMIT 1", [$situacao]);
            if (!$row) return $err('Nenhum modelo para esta situação. Crie um em Extras → Configurações do Painel → Etiquetas.', 404);
            $modelo = $modeloOut($row);
        }
        $itensIn = (array)($body['itens'] ?? []);
        if (!$itensIn) return $err('Selecione ao menos um item para etiquetar.');
        if (count($itensIn) > 100) return $err('Lote grande demais: no máximo 100 itens diferentes por vez.');
        $empresa = relatoriosEmpresa($conn, $inst);
        $avisos = [];
        $etiquetas = [];
        $total = 0;
        $fmtData = function ($v): string {
            $v = trim((string)$v);
            if ($v === '') return '';
            $ts = strtotime($v);
            return $ts ? date('d/m/Y', $ts) : $v;
        };
        foreach ($itensIn as $item) {
            if (!is_array($item)) continue;
            $tipo = (string)($item['tipo'] ?? $catalogo['situacoes'][$situacao]['origem']);
            $id = (int)($item['id'] ?? 0);
            $qtd = max(1, min(200, (int)($item['quantidade'] ?? 1)));
            $total += $qtd;
            if ($total > 500) return $err('Lote grande demais: no máximo 500 etiquetas por impressão.');
            $valores = ['empresa' => (string)$empresa['nome'], 'data' => date('d/m/Y'),
                'texto_livre' => (string)$modelo['texto_livre']];
            $codigo = ['valor' => '', 'formato' => 'code128', 'origem' => '',
                'qr' => '', 'texto' => ''];
            $titulo = '';
            if ($tipo === 'produto') {
                if (!$id) return $err('Produto sem código na seleção.');
                $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'produtos/' . $id);
                $pr = $r['data']['data'] ?? null;
                if (!$r['ok'] || !is_array($pr)) {
                    $avisos[] = 'Produto #' . $id . ' não encontrado na base e ficou fora do lote.';
                    $total -= $qtd;
                    continue;
                }
                $codBarras = trim((string)($pr['codigo_barras'] ?? ''));
                $ehEan = etiquetasEanValido($codBarras);
                // Código: EAN ou código individual do cadastro; sem código
                // no cadastro, o ID do produto (regra do Edgar).
                $fonte = $modelo['codigo_fonte'];
                if ($fonte === 'id' || $codBarras === '' || ($fonte === 'ean' && !$ehEan)) {
                    $codigo = ['valor' => (string)$id, 'formato' => 'code128',
                        'origem' => 'id', 'qr' => (string)$id, 'texto' => (string)$id];
                    if ($codBarras === '' && $fonte !== 'id') {
                        $avisos[] = '"' . ($pr['descricao'] ?? ('Produto #' . $id))
                            . '" não tem EAN/código no cadastro: a etiqueta usa o ID ' . $id . '.';
                    }
                } elseif ($ehEan) {
                    $formato = strlen($codBarras) === 13 ? 'ean13'
                        : (strlen($codBarras) === 8 ? 'ean8' : 'upca');
                    $codigo = ['valor' => $codBarras, 'formato' => $formato,
                        'origem' => 'ean', 'qr' => $codBarras, 'texto' => $codBarras];
                } else {
                    $codigo = ['valor' => $codBarras, 'formato' => 'code128',
                        'origem' => 'individual', 'qr' => $codBarras, 'texto' => $codBarras];
                }
                $titulo = (string)($pr['descricao'] ?? '');
                $valores += [
                    'produto_nome' => $titulo,
                    'preco' => 'R$ ' . number_format((float)($pr['preco_venda'] ?? 0), 2, ',', '.'),
                    'estoque' => isset($pr['estoque']) ? (string)(int)$pr['estoque'] : '',
                    'unidade' => (string)($pr['unidade'] ?? ''),
                    'codigo' => $codigo['texto'],
                ];
            } elseif ($tipo === 'os') {
                if (!$id) return $err('OS sem número na seleção.');
                $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'os/' . $id);
                $os = $r['data']['data'] ?? null;
                if (!$r['ok'] || !is_array($os)) {
                    $avisos[] = 'OS #' . $id . ' não encontrada na base e ficou fora do lote.';
                    $total -= $qtd;
                    continue;
                }
                $cliente = is_array($os['cliente'] ?? null) ? $os['cliente'] : [];
                $endereco = '';
                if (in_array('cliente_endereco', $modelo['campos'], true) && !empty($cliente['id'])) {
                    $rc = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'clientes/' . (int)$cliente['id']);
                    $e = $rc['data']['data']['endereco'] ?? null;
                    if (is_array($e)) {
                        $endereco = trim(implode(' · ', array_filter([
                            trim((string)($e['rua'] ?? '') . (!empty($e['numero']) ? ', ' . $e['numero'] : '')),
                            (string)($e['complemento'] ?? ''), (string)($e['bairro'] ?? ''),
                            trim((string)($e['cidade'] ?? '') . (!empty($e['estado']) ? '/' . $e['estado'] : '')),
                            !empty($e['cep']) ? 'CEP ' . $e['cep'] : '',
                        ])));
                    }
                }
                $titulo = 'OS #' . $id;
                // QR no formato que o PDV já lê p/ importar a OS.
                $codigo = ['valor' => (string)$id, 'formato' => 'code128',
                    'origem' => 'os', 'qr' => 'PMOS1:os=' . $id, 'texto' => 'OS #' . $id];
                $valores += [
                    'os_numero' => 'OS #' . $id,
                    'cliente_nome' => (string)($cliente['nome'] ?? ''),
                    'cliente_telefone' => (string)($cliente['celular'] ?? '') !== ''
                        ? (string)$cliente['celular'] : (string)($cliente['telefone'] ?? ''),
                    'cliente_endereco' => $endereco,
                    'equipamento' => trim((string)($os['descricao_produto'] ?? '')),
                    'descricao' => trim((string)($os['defeito'] ?? '')) !== ''
                        ? trim((string)$os['defeito'])
                        : trim((string)($os['descricao_produto'] ?? '')),
                    'defeito' => trim((string)($os['defeito'] ?? '')),
                    'status' => (string)($os['status'] ?? ''),
                    'tecnico' => (string)($os['tecnico']['nome'] ?? ''),
                    'data_entrada' => $fmtData($os['data_inicial'] ?? ''),
                    'previsao' => $fmtData($os['data_final'] ?? ''),
                    'codigo' => $codigo['texto'],
                ];
            } elseif (in_array($tipo, ['pedido', 'troca', 'lote', 'equipamento'], true)) {
                // Registros dos demais módulos, lidos pelo Painel nas
                // tabelas app_* (nunca pela tela). Módulo dono ausente =
                // aviso no lote, sem quebrar as demais etiquetas.
                if (!$id) return $err('Item sem código na seleção.');
                $tabelaExiste = function (string $t) use ($one): bool {
                    return (bool)$one("SHOW TABLES LIKE ?", [$t]);
                };
                $clienteNome = function ($clienteId) use ($db, $cfg, $ctxFull): string {
                    $clienteId = (int)$clienteId;
                    if (!$clienteId) return '';
                    $rc = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'clientes/' . $clienteId);
                    return (string)($rc['data']['data']['nome'] ?? ('Cliente #' . $clienteId));
                };
                $fmtMoeda = fn($v) => 'R$ ' . number_format((float)$v, 2, ',', '.');
                if ($tipo === 'pedido') {
                    $ped = $tabelaExiste($p . 'pedidos')
                        ? $one("SELECT * FROM `{$p}pedidos` WHERE id = ? LIMIT 1", [$id]) : null;
                    if (!$ped) {
                        $avisos[] = 'Pedido #' . $id . ' não encontrado (módulo Pedidos instalado nesta base?) e ficou fora do lote.';
                        $total -= $qtd; continue;
                    }
                    $itensPed = $tabelaExiste($p . 'pedidos_itens')
                        ? $all("SELECT descricao, quantidade FROM `{$p}pedidos_itens`
                                WHERE pedido_id = ? ORDER BY id LIMIT 6", [$id]) : [];
                    $resumoItens = implode(' · ', array_map(fn($i) =>
                        rtrim(rtrim(number_format((float)$i['quantidade'], 2, ',', '.'), '0'), ',')
                        . '× ' . $i['descricao'], $itensPed));
                    $titulo = 'Pedido ' . ($ped['codigo'] ?: ('#' . $id));
                    $codigo = ['valor' => (string)$id, 'formato' => 'code128',
                        'origem' => 'pedido', 'qr' => 'PMPEDIDO1:pedido=' . $id,
                        'texto' => $titulo];
                    $valores += ['pedido_numero' => $titulo,
                        'cliente_nome' => $clienteNome($ped['clientes_id'] ?? 0),
                        'pedido_itens' => $resumoItens,
                        'pedido_valor' => $fmtMoeda($ped['valor_liquido'] ?? 0),
                        'pedido_status' => (string)($ped['status'] ?? ''),
                        'codigo' => $codigo['texto']];
                } elseif ($tipo === 'troca') {
                    $troca = $tabelaExiste($p . 'pedidos_trocas')
                        ? $one("SELECT * FROM `{$p}pedidos_trocas` WHERE id = ? LIMIT 1", [$id]) : null;
                    $dev = (!$troca && $tabelaExiste($p . 'compras_devolucoes'))
                        ? $one("SELECT * FROM `{$p}compras_devolucoes` WHERE id = ? LIMIT 1", [$id]) : null;
                    if (!$troca && !$dev) {
                        $avisos[] = 'Troca/devolução #' . $id . ' não encontrada (módulos Pedidos/Compras instalados?) e ficou fora do lote.';
                        $total -= $qtd; continue;
                    }
                    if ($troca) {
                        $titulo = 'Troca #' . $id;
                        $valores += ['troca_numero' => $titulo,
                            'cliente_nome' => $clienteNome($troca['clientes_id'] ?? 0),
                            'item_devolvido' => (string)($troca['item_devolvido'] ?? ''),
                            'credito' => $fmtMoeda($troca['valor_credito'] ?? 0),
                            'troca_status' => (string)($troca['status'] ?? '')];
                    } else {
                        $titulo = 'Devolução ' . (($dev['codigo'] ?? '') ?: ('#' . $id));
                        $itensDev = $tabelaExiste($p . 'compras_devolucoes_itens')
                            ? $all("SELECT descricao FROM `{$p}compras_devolucoes_itens`
                                    WHERE devolucao_id = ? ORDER BY id LIMIT 4", [$id]) : [];
                        $valores += ['troca_numero' => $titulo,
                            'cliente_nome' => (string)($dev['fornecedor_nome'] ?? ''),
                            'item_devolvido' => implode(' · ',
                                array_map(fn($i) => (string)$i['descricao'], $itensDev)),
                            'credito' => $fmtMoeda($dev['valor_total'] ?? 0),
                            'troca_status' => (string)($dev['status'] ?? '')];
                    }
                    $codigo = ['valor' => (string)$id, 'formato' => 'code128',
                        'origem' => 'troca', 'qr' => 'PMTROCA1:troca=' . $id,
                        'texto' => $titulo];
                    $valores['codigo'] = $codigo['texto'];
                } elseif ($tipo === 'lote') {
                    $bal = $tabelaExiste($p . 'inventario_balancos')
                        ? $one("SELECT * FROM `{$p}inventario_balancos` WHERE id = ? LIMIT 1", [$id]) : null;
                    if (!$bal) {
                        $avisos[] = 'Lote/balanço #' . $id . ' não encontrado (módulo Inventário instalado?) e ficou fora do lote.';
                        $total -= $qtd; continue;
                    }
                    $conferente = trim((string)($bal['fechado_por_nome'] ?? ''))
                        ?: trim((string)($bal['aprovado1_por_nome'] ?? ''))
                        ?: trim((string)($bal['criado_por_nome'] ?? ''));
                    $titulo = 'Lote ' . (($bal['codigo'] ?? '') ?: ('#' . $id));
                    $codigo = ['valor' => (string)$id, 'formato' => 'code128',
                        'origem' => 'lote', 'qr' => 'PMLOTE1:lote=' . $id,
                        'texto' => $titulo];
                    $valores += ['lote_numero' => $titulo,
                        'descricao' => (string)($bal['titulo'] ?? ''),
                        'conferente' => $conferente !== '' ? 'Conferente: ' . $conferente : '',
                        'lote_status' => (string)($bal['status'] ?? ''),
                        'codigo' => $codigo['texto']];
                } else { // equipamento
                    $eq = null;
                    if (function_exists('equipSelectSql') && function_exists('equipColunas')) {
                        $colsEq = equipColunas($conn, 'equipamentos');
                        if (isset($colsEq['idequipamentos'])) {
                            $eq = $one(equipSelectSql($conn, $p)
                                . " WHERE e.`{$colsEq['idequipamentos']}` = ? LIMIT 1", [$id]);
                        }
                    }
                    if (!$eq) {
                        $avisos[] = 'Equipamento #' . $id . ' não encontrado na base e ficou fora do lote.';
                        $total -= $qtd; continue;
                    }
                    $eqN = function_exists('equipNormalizar') ? equipNormalizar($eq) : $eq;
                    $proprietario = trim((string)($eqN['cliente_nome'] ?? ''))
                        ?: ((($eqN['proprietario_tipo'] ?? 'empresa') === 'cliente')
                            ? 'Cliente' : (string)$empresa['nome']);
                    $imeiSerie = trim((string)($eqN['imei'] ?? ''))
                        ?: trim((string)($eqN['num_serie'] ?? ''));
                    $titulo = (string)($eqN['equipamento'] ?? ('Equipamento #' . $id));
                    // EAN/código individual quando houver (IMEI/série);
                    // sem código, o ID do equipamento.
                    $codigo = ['valor' => $imeiSerie !== '' ? $imeiSerie : (string)$id,
                        'formato' => 'code128',
                        'origem' => $imeiSerie !== '' ? 'individual' : 'id',
                        'qr' => 'PMEQP1:equipamento=' . $id,
                        'texto' => $imeiSerie !== '' ? $imeiSerie : ('ID ' . $id)];
                    $valores += ['equipamento' => $titulo,
                        'equipamento_id' => 'ID ' . $id,
                        'proprietario' => $proprietario,
                        'marca_modelo' => trim(((string)($eqN['marca'] ?? '')) . ' '
                            . ((string)($eqN['modelo'] ?? ''))),
                        'imei_serie' => $imeiSerie,
                        'descricao' => (string)($eqN['descricao'] ?? ''),
                        'cliente_nome' => (string)($eqN['cliente_nome'] ?? ''),
                        'codigo' => $codigo['texto']];
                }
            } elseif ($tipo === 'manual') {
                $manual = is_array($item['campos'] ?? null) ? $item['campos'] : [];
                foreach ($manual as $k => $v) {
                    if (isset($catalogo['campos'][(string)$k]) && is_scalar($v)) {
                        $valores[(string)$k] = mb_substr(trim((string)$v), 0, 500);
                    }
                }
                $titulo = (string)($valores['produto_nome'] ?? $valores['cliente_nome'] ?? 'Etiqueta');
                $valorCodigo = trim((string)($manual['codigo'] ?? ''));
                if ($valorCodigo !== '') {
                    $codigo = ['valor' => $valorCodigo,
                        'formato' => etiquetasEanValido($valorCodigo)
                            ? (strlen($valorCodigo) === 13 ? 'ean13' : (strlen($valorCodigo) === 8 ? 'ean8' : 'upca'))
                            : 'code128',
                        'origem' => etiquetasEanValido($valorCodigo) ? 'ean' : 'individual',
                        'qr' => $valorCodigo, 'texto' => $valorCodigo];
                }
            } else {
                return $err('Tipo de item desconhecido na seleção de etiquetas.');
            }
            $camposOut = [];
            foreach ($modelo['campos'] as $chave) {
                $valor = trim((string)($valores[$chave] ?? ''));
                if ($valor === '') continue;
                $camposOut[] = ['chave' => $chave,
                    'rotulo' => $catalogo['campos'][$chave] ?? $chave, 'valor' => $valor];
            }
            $etiquetas[] = ['ref_tipo' => $tipo, 'ref_id' => $id ?: null,
                'titulo' => $titulo, 'quantidade' => $qtd,
                'campos' => $camposOut, 'codigo' => $codigo];
        }
        if (!$etiquetas) {
            return $err('Nenhum item válido para etiquetar. ' . implode(' ', $avisos), 404);
        }
        $avisos = array_values(array_unique($avisos));
        if (!isset($body['registrar']) || !empty($body['registrar'])) {
            $exec("INSERT INTO `{$p}etiquetas_impressoes`
                (situacao, modelo_id, modelo_nome, origem, quantidade, itens_json, usuarios_id)
                VALUES (?,?,?,?,?,?,?)",
                [$situacao, $modelo['id'] ?: null, $modelo['nome'],
                 mb_substr(trim((string)($body['origem'] ?? '')), 0, 32), $total,
                 json_encode(array_map(fn($e) => ['tipo' => $e['ref_tipo'],
                     'id' => $e['ref_id'], 'quantidade' => $e['quantidade']], $etiquetas)),
                 $usuarioId ?: null]);
            $padraoSit = $padroesResolvidos()[$situacao] ?? null;
            $registrarLog(['origem' => 'web', 'tipo_impressao' => $situacao,
                'documento_tipo' => (string)($etiquetas[0]['ref_tipo'] ?? ''),
                'documento_ref' => implode(',', array_map(
                    fn($e) => (string)($e['ref_id'] ?? ''), array_slice($etiquetas, 0, 10))),
                'modelo_nome' => $modelo['nome'],
                'impressora_nome' => (string)($padraoSit['impressora']['nome'] ?? ''),
                'quantidade' => $total, 'status' => 'ok',
                'detalhe' => mb_substr(trim((string)($body['origem'] ?? '')), 0, 120),
                'usuario_nome' => mb_substr(trim((string)($body['usuario_nome'] ?? '')), 0, 120)]);
        }
        $padraoSit = $padroesResolvidos()[$situacao] ?? null;
        return [200, ['situacao' => $situacao,
            'situacao_rotulo' => $catalogo['situacoes'][$situacao]['rotulo'],
            'modelo' => $modelo, 'etiquetas' => $etiquetas,
            'total' => $total, 'avisos' => $avisos, 'config' => $config,
            'impressora_padrao' => $padraoSit['impressora'] ?? null,
            'botoes' => $botoesContexto([$situacao])]];
    }
    case 'etiquetas/qr': {
        // Botão QR da barra de pesquisa (1.6.9m): resolve o conteúdo
        // lido (câmera/leitor/digitado) p/ a rota que abre o registro
        // na base — OS direto na visualização, pedido na lista aberta,
        // lote no detalhe do balanço. Valida formato e base aqui; quem
        // abre continua exigindo login/permissão da tela de destino.
        $parsed = pmQrParse(trim((string)($body['qr'] ?? '')));
        if (!empty($parsed['erro'])) {
            return [422, ['code' => 'QR_INVALIDO', 'message' => $parsed['erro']]];
        }
        if (!pdvQrOsBaseConfere($parsed['base'] ?? null, $inst)) {
            return [422, ['code' => 'QR_OUTRA_BASE',
                'message' => 'Este QR é de outra base (' . ($parsed['base'] ?? '') . '); confira o registro nesta base.']];
        }
        $rota = pmQrRota($parsed);
        if ($rota === null) {
            return [422, ['code' => 'QR_INVALIDO', 'message' => 'QR sem destino conhecido nesta base.']];
        }
        // Destino de outro módulo só abre se ele estiver ativo nesta
        // base (senão a rota não existe e o usuário cai em erro).
        $moduloDestino = ['pedido' => 'mapos-pedidos-trocas',
            'troca' => 'mapos-pedidos-trocas',
            'lote' => 'mapos-inventario-auditoria',
            'equipamento' => 'mapos-equipamentos'][$parsed['tipo']] ?? null;
        if ($moduloDestino !== null && function_exists('transferirModuloAtivo')
                && !transferirModuloAtivo($db, $instId, $moduloDestino)) {
            return [422, ['code' => 'QR_MODULO_AUSENTE',
                'message' => 'Este QR abre um registro do módulo '
                    . transferirNomeModulo($db, $moduloDestino)
                    . ', que não está ativo nesta base. Instale/ative pelo Painel Master.']];
        }
        $rotulos = ['os' => 'OS #' . $parsed['id'], 'pedido' => 'Pedido #' . $parsed['id'],
            'lote' => 'Lote do balanço #' . $parsed['id'], 'venda' => 'Venda #' . $parsed['id'],
            'equipamento' => 'Equipamento #' . $parsed['id'],
            'troca' => 'Troca #' . $parsed['id']];
        return [200, ['tipo' => $parsed['tipo'], 'id' => (int)$parsed['id'],
            'rota' => $rota, 'rotulo' => $rotulos[$parsed['tipo']] ?? ('#' . $parsed['id'])]];
    }
    case 'etiquetas/relatorios': {
        $inicio = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($query['inicio'] ?? ''))
            ? (string)$query['inicio'] : date('Y-m-01');
        $fim = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($query['fim'] ?? ''))
            ? (string)$query['fim'] : date('Y-m-d');
        $iniDt = $inicio . ' 00:00:00';
        $fimDt = $fim . ' 23:59:59';
        $num = function (array $rows): array {
            foreach ($rows as &$r) {
                foreach (['quantidade', 'impressoes', 'modelos'] as $k) {
                    if (isset($r[$k])) $r[$k] = (int)$r[$k];
                }
            }
            unset($r);
            return $rows;
        };
        $totais = $one("SELECT COUNT(*) impressoes, COALESCE(SUM(quantidade),0) quantidade
                        FROM `{$p}etiquetas_impressoes` WHERE created_at BETWEEN ? AND ?",
            [$iniDt, $fimDt]) ?: [];
        $porSituacao = $num($all("SELECT situacao, COUNT(*) impressoes,
            COALESCE(SUM(quantidade),0) quantidade FROM `{$p}etiquetas_impressoes`
            WHERE created_at BETWEEN ? AND ? GROUP BY situacao ORDER BY quantidade DESC",
            [$iniDt, $fimDt]));
        foreach ($porSituacao as &$r) {
            $r['rotulo'] = $catalogo['situacoes'][$r['situacao']]['rotulo'] ?? $r['situacao'];
        }
        unset($r);
        return [200, ['inicio' => $inicio, 'fim' => $fim,
            'totais' => ['impressoes' => (int)($totais['impressoes'] ?? 0),
                'quantidade' => (int)($totais['quantidade'] ?? 0),
                'modelos' => (int)($one("SELECT COUNT(*) c FROM `{$p}etiquetas_modelos`")['c'] ?? 0)],
            'por_situacao' => $porSituacao,
            'por_modelo' => $num($all("SELECT modelo_nome, COUNT(*) impressoes,
                COALESCE(SUM(quantidade),0) quantidade FROM `{$p}etiquetas_impressoes`
                WHERE created_at BETWEEN ? AND ? GROUP BY modelo_nome
                ORDER BY quantidade DESC LIMIT 20", [$iniDt, $fimDt])),
            'por_origem' => $num($all("SELECT origem, COUNT(*) impressoes,
                COALESCE(SUM(quantidade),0) quantidade FROM `{$p}etiquetas_impressoes`
                WHERE created_at BETWEEN ? AND ? GROUP BY origem
                ORDER BY quantidade DESC LIMIT 20", [$iniDt, $fimDt])),
            'ultimas' => $num($all("SELECT situacao, modelo_nome, origem, quantidade, created_at
                FROM `{$p}etiquetas_impressoes` ORDER BY id DESC LIMIT 20")),
            'impressoes_log' => [
                'totais' => $one("SELECT COUNT(*) impressoes,
                        COALESCE(SUM(quantidade),0) quantidade,
                        SUM(status = 'erro') erros
                    FROM `{$p}impressoes_log` WHERE created_at BETWEEN ? AND ?",
                    [$iniDt, $fimDt]) ?: [],
                'por_impressora' => $num($all("SELECT impressora_nome, COUNT(*) impressoes,
                        COALESCE(SUM(quantidade),0) quantidade
                    FROM `{$p}impressoes_log` WHERE created_at BETWEEN ? AND ?
                    GROUP BY impressora_nome ORDER BY quantidade DESC LIMIT 20",
                    [$iniDt, $fimDt])),
                'por_origem' => $num($all("SELECT origem, COUNT(*) impressoes,
                        COALESCE(SUM(quantidade),0) quantidade
                    FROM `{$p}impressoes_log` WHERE created_at BETWEEN ? AND ?
                    GROUP BY origem ORDER BY quantidade DESC LIMIT 20",
                    [$iniDt, $fimDt])),
            ]]];
    }
    }
    } catch (Throwable $e) {
        error_log('[etiquetas] ' . get_class($e) . ' ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine());
        return [500, ['code' => 'INTERNAL', 'message' => 'Erro tratado no Painel ao processar Etiquetas. Tente de novo; se repetir, confira o log do Painel.']];
    } finally {
        $conn->close();
    }
    return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de Etiquetas não encontrada.']];
}
