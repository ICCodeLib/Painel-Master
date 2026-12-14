<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: precos-estoque
 * Preços e Estoque (tabelas de preço, alteração em massa com prévia,
 * estoque completo com foto, fornecedores do produto, reposição,
 * custo médio ponderado, margem, curva ABC, giro e parados).
 * Módulo mapos-precos-estoque v3.2.26 (Core 1.8.30m).
 *
 * Carregado pelo lib.php via require_once — não acessar diretamente
 * nem incluir por fora. Registro p/ o principal: lib.php
 * (require_once lib/precos-estoque.php) + despacho
 * moduleApiPrecosEstoque nas cadeias de api/modulos.php e
 * lib/modulos-deploy.php (moduleApiDispatchInterno).
 * Licença: MIT
 *
 * Dados próprios: app_precos_* no banco da base, só pelo Painel.
 * Produto nativo (descrição, EAN, unidade, preços, estoque mínimo):
 * leitura controlada do Painel; ESCRITA sempre pela APIv2 da base via
 * Painel (PATCH produtos/{id}, POST produtos/{id}/estoque delta).
 * A tela do módulo é só apresentação e chama
 * index.php?api=modulos&route=precos_estoque/... com a chave da
 * instalação. Integração com Compras/Multifiliais é conceitual e
 * opcional: nada aqui exige outro módulo instalado (filial é cadastro
 * próprio; a lista de reposição sai agrupada por fornecedor p/
 * lançar no Compras quando ele existir).
 */

/* =====================================================================
 * Cálculos puros (testáveis sem banco)
 * ===================================================================== */

/**
 * Custo médio ponderado após uma entrada, considerando o estoque
 * existente: (estoque × médio atual + entrada × custo da entrada)
 * ÷ (estoque + entrada). Sem estoque anterior, o médio é o custo da
 * entrada. Quantidade de entrada <= 0 não muda o médio.
 */
function precosEstoqueCustoMedioPonderado(float $estoqueAntes, float $custoMedioAntes, float $qtdEntrada, float $custoEntrada): float {
    if ($qtdEntrada <= 0) return round(max(0.0, $custoMedioAntes), 4);
    $estoqueAntes = max(0.0, $estoqueAntes);
    $total = $estoqueAntes + $qtdEntrada;
    if ($total <= 0) return round(max(0.0, $custoEntrada), 4);
    $medio = ($estoqueAntes * max(0.0, $custoMedioAntes) + $qtdEntrada * max(0.0, $custoEntrada)) / $total;
    return round($medio, 4);
}

/** Margem sobre o preço de venda (%) e lucro unitário (R$). */
function precosEstoqueMargem(float $preco, float $custo): array {
    $lucro = round($preco - $custo, 2);
    return ['lucro' => $lucro,
        'margem_pct' => $preco > 0 ? round(($preco - $custo) / $preco * 100, 2) : null,
        'markup_pct' => $custo > 0 ? round(($preco - $custo) / $custo * 100, 2) : null];
}

/**
 * Aplica uma regra de alteração de preço.
 * $regra: ['tipo' => percentual|valor|margem|fixo, 'valor' => float,
 *          'arredondar' => ''|0.10|0.50|1|0.99|0.90 (terminação)]
 * margem: preço = custo ÷ (1 − margem/100). Nunca devolve negativo.
 */
function precosEstoquePrecoRegra(float $precoAtual, float $custo, array $regra): float {
    $tipo = (string)($regra['tipo'] ?? 'percentual');
    $valor = (float)($regra['valor'] ?? 0);
    $novo = match ($tipo) {
        'valor' => $precoAtual + $valor,
        'fixo' => $valor,
        'margem' => ($valor < 100 && $custo > 0) ? $custo / (1 - $valor / 100) : $precoAtual,
        'markup' => $custo > 0 ? $custo * (1 + $valor / 100) : $precoAtual,
        default => $precoAtual * (1 + $valor / 100),
    };
    $term = (string)($regra['arredondar'] ?? '');
    if ($term !== '' && $novo > 0) {
        if (in_array($term, ['0.99', '0.90', '0.49'], true)) {
            $inteiro = floor($novo);
            $novo = $inteiro + (float)$term;
            if ($novo < $precoAtual && $tipo === 'percentual' && $valor > 0) $novo += 1;
        } else {
            $passo = (float)$term;
            if ($passo > 0) $novo = round($novo / $passo) * $passo;
        }
    }
    return round(max(0.0, $novo), 2);
}

/**
 * Curva ABC por receita: ordena desc e classifica pelo acumulado
 * (A até 80%, B até 95%, C o resto). Entrada: lista com 'receita';
 * devolve a mesma lista ordenada com 'abc' e 'acumulado_pct'.
 */
function precosEstoqueCurvaAbc(array $itens, float $corteA = 80.0, float $corteB = 95.0): array {
    usort($itens, fn($a, $b) => ((float)($b['receita'] ?? 0)) <=> ((float)($a['receita'] ?? 0)));
    $total = 0.0;
    foreach ($itens as $it) $total += max(0.0, (float)($it['receita'] ?? 0));
    $acum = 0.0;
    foreach ($itens as &$it) {
        // O item que cruza o corte ainda pertence à faixa (padrão ERP).
        $antesPct = $total > 0 ? $acum / $total * 100 : 100.0;
        $acum += max(0.0, (float)($it['receita'] ?? 0));
        $pct = $total > 0 ? $acum / $total * 100 : 100.0;
        $it['acumulado_pct'] = round($pct, 2);
        $it['participacao_pct'] = $total > 0 ? round(max(0.0, (float)($it['receita'] ?? 0)) / $total * 100, 2) : 0.0;
        $it['abc'] = $total <= 0 ? 'C' : ($antesPct < $corteA ? 'A' : ($antesPct < $corteB ? 'B' : 'C'));
    }
    unset($it);
    return $itens;
}

/**
 * Sugestão de reposição: cobre o giro do período projetado p/ os dias
 * de cobertura desejados + estoque mínimo/segurança, sem passar do
 * estoque máximo (quando cadastrado) e respeitando o pedido mínimo
 * do fornecedor. Devolve quantidade inteira >= 0.
 */
function precosEstoqueSugestaoReposicao(int $estoque, int $estoqueMinimo, int $estoqueMaximo,
        float $vendidoPeriodo, int $diasPeriodo, int $diasCobertura, int $pedidoMinimo = 0): int {
    $giroDia = $diasPeriodo > 0 ? $vendidoPeriodo / $diasPeriodo : 0.0;
    $alvo = (int)ceil($giroDia * max(1, $diasCobertura));
    $alvo = max($alvo, max(0, $estoqueMinimo));
    if ($estoqueMaximo > 0) $alvo = min($alvo, $estoqueMaximo);
    $sugestao = max(0, $alvo - $estoque);
    if ($sugestao > 0 && $pedidoMinimo > $sugestao) $sugestao = $pedidoMinimo;
    return $sugestao;
}

/** Garante tabelas próprias do módulo Preços e Estoque na base. */
function ensurePrecosEstoqueSchema(mysqli|PmBaseDb $conn, string $prefix = 'app_'): void {
    $p = sanitizeMaposTablePrefix($prefix);
    // Filiais (cadastro próprio; Multifiliais, quando existir, usa o
    // mesmo nome/código — sem travar a instalação).
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}precos_filiais` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `nome` VARCHAR(120) NOT NULL,
      `codigo` VARCHAR(40) NOT NULL DEFAULT '', `ativa` TINYINT(1) NOT NULL DEFAULT 1,
      `observacoes` VARCHAR(255) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_precos_filial_nome` (`nome`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Tabela de preço: geral, por filial, por cliente ou por grupo de
    // clientes. Sem item próprio, vale o desconto_pct sobre o preço
    // base; item próprio sempre vence o desconto.
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}precos_tabelas` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `nome` VARCHAR(120) NOT NULL,
      `tipo` VARCHAR(16) NOT NULL DEFAULT 'geral',
      `filial_id` INT UNSIGNED NULL, `filial_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `cliente_id` INT NULL, `cliente_nome` VARCHAR(255) NOT NULL DEFAULT '',
      `grupo_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `desconto_pct` DECIMAL(8,2) NOT NULL DEFAULT 0,
      `prioridade` INT NOT NULL DEFAULT 0, `ativa` TINYINT(1) NOT NULL DEFAULT 1,
      `vigencia_inicio` DATE NULL, `vigencia_fim` DATE NULL,
      `observacoes` VARCHAR(255) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_precos_tabelas_tipo` (`tipo`,`ativa`),
      KEY `idx_precos_tabelas_cliente` (`cliente_id`),
      KEY `idx_precos_tabelas_grupo` (`grupo_nome`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}precos_tabela_itens` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `tabela_id` INT UNSIGNED NOT NULL,
      `produtos_id` INT NOT NULL, `preco` DECIMAL(14,2) NOT NULL DEFAULT 0,
      `preco_promocional` DECIMAL(14,2) NULL,
      `vigencia_inicio` DATE NULL, `vigencia_fim` DATE NULL,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_precos_tabela_item` (`tabela_id`,`produtos_id`),
      KEY `idx_precos_tabela_itens_produto` (`produtos_id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Complemento do produto que a base não tem: categoria, marca,
    // localização, estoque máximo, custo médio/último e observações.
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}precos_produto_ext` (
      `produtos_id` INT NOT NULL, `categoria` VARCHAR(120) NOT NULL DEFAULT '',
      `marca` VARCHAR(120) NOT NULL DEFAULT '', `localizacao` VARCHAR(120) NOT NULL DEFAULT '',
      `estoque_maximo` INT NOT NULL DEFAULT 0,
      `custo_medio` DECIMAL(14,4) NOT NULL DEFAULT 0,
      `custo_ultimo` DECIMAL(14,4) NOT NULL DEFAULT 0,
      `custo_atualizado_em` DATETIME NULL,
      `observacoes` TEXT NULL,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`produtos_id`), KEY `idx_precos_ext_categoria` (`categoria`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}precos_produto_fotos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `produtos_id` INT NOT NULL,
      `ordem` INT NOT NULL DEFAULT 0, `principal` TINYINT(1) NOT NULL DEFAULT 0,
      `mime` VARCHAR(40) NOT NULL DEFAULT 'image/jpeg', `nome` VARCHAR(190) NOT NULL DEFAULT '',
      `dados_base64` MEDIUMTEXT NULL, `url` VARCHAR(500) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_precos_fotos_produto` (`produtos_id`,`principal`,`ordem`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Fornecedores do produto: preço unitário, prazo e pedido mínimo
    // de cada um; o principal alimenta a sugestão de reposição.
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}precos_fornecedores_produto` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `produtos_id` INT NOT NULL,
      `fornecedor_id` INT NULL, `fornecedor_nome` VARCHAR(255) NOT NULL DEFAULT '',
      `codigo_fornecedor` VARCHAR(70) NOT NULL DEFAULT '',
      `preco_unitario` DECIMAL(14,4) NOT NULL DEFAULT 0,
      `prazo_dias` INT NOT NULL DEFAULT 0, `pedido_minimo` INT NOT NULL DEFAULT 0,
      `unidade_compra` VARCHAR(20) NOT NULL DEFAULT '',
      `principal` TINYINT(1) NOT NULL DEFAULT 0,
      `ultima_compra_em` DATE NULL, `observacoes` VARCHAR(255) NOT NULL DEFAULT '',
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_precos_forn_produto` (`produtos_id`,`principal`),
      KEY `idx_precos_forn_fornecedor` (`fornecedor_id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}precos_cliente_grupo` (
      `clientes_id` INT NOT NULL, `grupo_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`clientes_id`), KEY `idx_precos_grupo` (`grupo_nome`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Histórico de preço/custo: toda alteração (manual, tabela, massa,
    // entrada) grava antes/depois, quem e por quê.
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}precos_historico` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `produtos_id` INT NOT NULL,
      `tabela_id` INT UNSIGNED NULL, `lote_id` INT UNSIGNED NULL,
      `campo` VARCHAR(32) NOT NULL DEFAULT 'preco_venda',
      `valor_anterior` DECIMAL(14,4) NULL, `valor_novo` DECIMAL(14,4) NULL,
      `origem` VARCHAR(24) NOT NULL DEFAULT 'manual',
      `motivo` VARCHAR(255) NOT NULL DEFAULT '',
      `usuarios_id` INT NULL, `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_precos_hist_produto` (`produtos_id`,`created_at`),
      KEY `idx_precos_hist_lote` (`lote_id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Alteração em massa: prévia vira lote; aplicar e desfazer usam os
    // itens fotografados (antes/depois por produto).
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}precos_lotes` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `uuid` VARCHAR(64) NULL,
      `titulo` VARCHAR(190) NOT NULL DEFAULT '', `regra_json` TEXT NULL,
      `escopo_json` TEXT NULL, `status` VARCHAR(20) NOT NULL DEFAULT 'previa',
      `total_itens` INT NOT NULL DEFAULT 0, `total_alterados` INT NOT NULL DEFAULT 0,
      `motivo` VARCHAR(255) NOT NULL DEFAULT '',
      `criado_por` INT NULL, `criado_por_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `aplicado_por` INT NULL, `aplicado_por_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `aplicado_em` DATETIME NULL, `desfeito_em` DATETIME NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_precos_lote_uuid` (`uuid`),
      KEY `idx_precos_lotes_status` (`status`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}precos_lote_itens` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `lote_id` INT UNSIGNED NOT NULL,
      `produtos_id` INT NOT NULL, `tabela_id` INT UNSIGNED NULL,
      `descricao` VARCHAR(190) NOT NULL DEFAULT '',
      `preco_anterior` DECIMAL(14,2) NOT NULL DEFAULT 0,
      `preco_novo` DECIMAL(14,2) NOT NULL DEFAULT 0,
      `custo` DECIMAL(14,4) NOT NULL DEFAULT 0,
      `aplicado` TINYINT(1) NOT NULL DEFAULT 0, `erro` VARCHAR(500) NOT NULL DEFAULT '',
      PRIMARY KEY (`id`), UNIQUE KEY `uq_precos_lote_item` (`lote_id`,`produtos_id`),
      KEY `idx_precos_lote_itens_lote` (`lote_id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Entradas que mexem no custo: cada uma recalcula o médio
    // ponderado com o estoque existente e fica auditável.
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}precos_entradas_custo` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `uuid` VARCHAR(64) NULL,
      `produtos_id` INT NOT NULL, `quantidade` DECIMAL(12,3) NOT NULL DEFAULT 0,
      `custo_unitario` DECIMAL(14,4) NOT NULL DEFAULT 0,
      `estoque_antes` INT NOT NULL DEFAULT 0,
      `custo_medio_antes` DECIMAL(14,4) NOT NULL DEFAULT 0,
      `custo_medio_depois` DECIMAL(14,4) NOT NULL DEFAULT 0,
      `estoque_aplicado` TINYINT(1) NOT NULL DEFAULT 0,
      `origem` VARCHAR(24) NOT NULL DEFAULT 'manual',
      `referencia` VARCHAR(190) NOT NULL DEFAULT '',
      `fornecedor_id` INT NULL, `fornecedor_nome` VARCHAR(255) NOT NULL DEFAULT '',
      `usuarios_id` INT NULL, `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_precos_entrada_uuid` (`uuid`),
      KEY `idx_precos_entradas_produto` (`produtos_id`,`created_at`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Lista de reposição salva (fotografia da sugestão), agrupável por
    // fornecedor p/ lançar no Compras ou exportar.
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}precos_reposicoes` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `uuid` VARCHAR(64) NULL,
      `titulo` VARCHAR(190) NOT NULL DEFAULT '', `status` VARCHAR(20) NOT NULL DEFAULT 'aberta',
      `total_itens` INT NOT NULL DEFAULT 0, `valor_estimado` DECIMAL(14,2) NOT NULL DEFAULT 0,
      `criado_por` INT NULL, `criado_por_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_precos_reposicao_uuid` (`uuid`),
      KEY `idx_precos_reposicoes_status` (`status`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}precos_reposicao_itens` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `reposicao_id` INT UNSIGNED NOT NULL,
      `produtos_id` INT NOT NULL, `descricao` VARCHAR(190) NOT NULL DEFAULT '',
      `estoque` INT NOT NULL DEFAULT 0, `estoque_minimo` INT NOT NULL DEFAULT 0,
      `sugerido` INT NOT NULL DEFAULT 0, `quantidade` INT NOT NULL DEFAULT 0,
      `fornecedor_id` INT NULL, `fornecedor_nome` VARCHAR(255) NOT NULL DEFAULT '',
      `preco_unitario` DECIMAL(14,4) NOT NULL DEFAULT 0, `prazo_dias` INT NOT NULL DEFAULT 0,
      PRIMARY KEY (`id`), KEY `idx_precos_reposicao_itens` (`reposicao_id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/** Configurações efetivas do Preços e Estoque (central; padrões do manifesto). */
function precosEstoqueConfig(LocalDbAdapter $db, array $inst, array $ctx): array {
    $padrao = ['custo_visivel' => true, 'margem_minima_pct' => 0,
        'dias_cobertura' => 30, 'dias_parado' => 90, 'periodo_giro_dias' => 90,
        'abc_corte_a' => 80, 'abc_corte_b' => 95, 'limite_lista' => 60,
        'atualizar_custo_base' => true, 'relatorios_ativos' => true];
    try {
        $slug = (string)($ctx['module_slug'] ?? '') ?: 'mapos-precos-estoque';
        $row = function_exists('moduleConfigModuleRow') ? moduleConfigModuleRow($db, $slug) : null;
        if ($row) {
            [, $values] = moduleConfigEffective($db, $inst, $row);
            foreach ($padrao as $k => $v) {
                if (array_key_exists($k, (array)$values)) $padrao[$k] = $values[$k];
            }
        }
    } catch (Throwable $e) { /* central ilegível: valem os padrões */ }
    $padrao['custo_visivel'] = !empty($padrao['custo_visivel']);
    $padrao['atualizar_custo_base'] = !empty($padrao['atualizar_custo_base']);
    $padrao['relatorios_ativos'] = !empty($padrao['relatorios_ativos']);
    $padrao['margem_minima_pct'] = max(0, min(95, (float)$padrao['margem_minima_pct']));
    $padrao['dias_cobertura'] = max(1, min(365, (int)$padrao['dias_cobertura']));
    $padrao['dias_parado'] = max(1, min(3650, (int)$padrao['dias_parado']));
    $padrao['periodo_giro_dias'] = max(7, min(730, (int)$padrao['periodo_giro_dias']));
    $padrao['abc_corte_a'] = max(1, min(99, (float)$padrao['abc_corte_a']));
    $padrao['abc_corte_b'] = max($padrao['abc_corte_a'], min(100, (float)$padrao['abc_corte_b']));
    $padrao['limite_lista'] = max(10, min(500, (int)$padrao['limite_lista']));
    return $padrao;
}

function moduleApiPrecosEstoque(LocalDbAdapter $db, array $cfg, array $ctx, string $route, string $method, array $body, array $query): ?array {
    if (!str_starts_with($route, 'precos_estoque/')) return null;
    $slug = (string)($ctx['module_slug'] ?? '');
    if ($slug !== '' && $slug !== 'mapos-precos-estoque') {
        return [403, ['code' => 'FORBIDDEN', 'message' => 'Rotas precos_estoque/* são do módulo Preços e Estoque.']];
    }
    $metodos = [
        'precos_estoque/config' => ['GET'], 'precos_estoque/painel' => ['GET'],
        'precos_estoque/produtos' => ['GET'], 'precos_estoque/produto' => ['GET'],
        'precos_estoque/tabelas' => ['GET'], 'precos_estoque/tabela_itens' => ['GET'],
        'precos_estoque/historico' => ['GET'], 'precos_estoque/reposicao' => ['GET'],
        'precos_estoque/reposicoes' => ['GET'], 'precos_estoque/relatorios' => ['GET'],
        'precos_estoque/exportar' => ['GET'], 'precos_estoque/clientes' => ['GET'],
        'precos_estoque/fornecedores' => ['GET'], 'precos_estoque/lotes' => ['GET'],
        'precos_estoque/produto_salvar' => ['POST'],
        'precos_estoque/produto_foto_salvar' => ['POST'],
        'precos_estoque/produto_foto_remover' => ['POST'],
        'precos_estoque/tabela_salvar' => ['POST'],
        'precos_estoque/tabela_excluir' => ['POST'],
        'precos_estoque/tabela_item_salvar' => ['POST'],
        'precos_estoque/tabela_item_remover' => ['POST'],
        'precos_estoque/filial_salvar' => ['POST'],
        'precos_estoque/cliente_grupo_salvar' => ['POST'],
        'precos_estoque/preco_resolver' => ['POST'],
        'precos_estoque/massa_previa' => ['POST'],
        'precos_estoque/massa_aplicar' => ['POST'],
        'precos_estoque/massa_desfazer' => ['POST'],
        'precos_estoque/fornecedor_produto_salvar' => ['POST'],
        'precos_estoque/fornecedor_produto_remover' => ['POST'],
        'precos_estoque/entrada_custo' => ['POST'],
        'precos_estoque/custo_ajustar' => ['POST'],
        'precos_estoque/reposicao_salvar' => ['POST'],
        'precos_estoque/reposicao_status' => ['POST'],
    ];
    if (!isset($metodos[$route])) {
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de Preços e Estoque não encontrada.']];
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
    $err = fn(string $msg, int $status = 422) =>
        [$status, ['code' => $status === 403 ? 'FORBIDDEN' : 'VALIDATION', 'message' => $msg]];
    $config = precosEstoqueConfig($db, $inst, $ctx);

    // ---- helpers locais ----
    $one = function (string $sql, array $params = []) use ($conn): ?array {
        $st = $conn->prepare($sql);
        if (!$st) return null;
        if ($params) { $t = ''; foreach ($params as $v) $t .= is_int($v) ? 'i' : (is_float($v) ? 'd' : 's'); $st->bind_param($t, ...$params); }
        $st->execute(); $row = $st->get_result()->fetch_assoc(); $st->close();
        return $row ?: null;
    };
    $all = function (string $sql, array $params = []) use ($conn): array {
        $st = $conn->prepare($sql);
        if (!$st) return [];
        if ($params) { $t = ''; foreach ($params as $v) $t .= is_int($v) ? 'i' : (is_float($v) ? 'd' : 's'); $st->bind_param($t, ...$params); }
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
    $num = fn($v): float => is_numeric($v) ? (float)$v
        : (function_exists('comprasNumeroBr') ? comprasNumeroBr((string)$v) : 0.0);
    $dataValida = fn($v): ?string => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($v)) ? trim($v) : null;

    // Permissões reconferidas no banco da base (admin/cSistema nunca
    // barrado: pdvUsuarioTemPermissao já libera id/grupo 1 e cSistema).
    $perm = fn(string $codigo): bool => inventarioUsuarioTemPermissao($conn, $usuarioId, $codigo);
    $podeVer = $perm('pmPrecosEstoque') || $perm('pmPrecosEstoqueEditar') || $perm('pmPrecosEstoqueAdmin');
    $podeEditar = $perm('pmPrecosEstoqueEditar');
    $podeAdmin = $perm('pmPrecosEstoqueAdmin');
    $podeCusto = $perm('pmPrecosEstoqueCusto') || $podeEditar || $podeAdmin;
    $podeExportar = $perm('pmPrecosEstoqueExportar') || $podeAdmin;
    $verCusto = $podeCusto && ($config['custo_visivel'] || $podeEditar || $podeAdmin);
    $negado = fn(string $codigo) => $err('Esta ação exige a permissão ' . $codigo
        . '. Peça a um administrador para liberar no grupo do usuário.', 403);
    $usuarioArray = fn(): array => ['id' => $usuarioId, 'admin' => $podeAdmin,
        'pode_ver' => $podeVer, 'pode_editar' => $podeEditar,
        'pode_custo' => $podeCusto, 'ver_custo' => $verCusto,
        'pode_exportar' => $podeExportar];

    $historico = function (int $produtoId, string $campo, ?float $antes, ?float $depois,
            string $origem = 'manual', string $motivo = '', ?int $tabelaId = null, ?int $loteId = null)
            use ($exec, $p, $usuarioId, $usuarioNome): void {
        if ($antes !== null && $depois !== null && abs($antes - $depois) < 0.00005) return;
        $exec("INSERT INTO `{$p}precos_historico`
               (produtos_id, tabela_id, lote_id, campo, valor_anterior, valor_novo, origem, motivo, usuarios_id, usuario_nome)
               VALUES (?,?,?,?,?,?,?,?,?,?)",
            [$produtoId, $tabelaId, $loteId, $campo, $antes, $depois, $origem,
             mb_substr($motivo, 0, 255), $usuarioId ?: null, $usuarioNome]);
    };

    // Produto nativo + complemento + foto principal (data URI curta só
    // na lista; detalhe traz todas). Custo médio: o gravado, ou o
    // preço de compra da base enquanto não houve entrada registrada.
    $produtoSelect = "SELECT pr.idProdutos, pr.codDeBarra, pr.descricao, pr.unidade,
            pr.precoCompra, pr.precoVenda, pr.estoque, pr.estoqueMinimo, pr.entrada, pr.saida,
            x.categoria, x.marca, x.localizacao, x.estoque_maximo, x.custo_medio,
            x.custo_ultimo, x.custo_atualizado_em, x.observacoes AS ext_observacoes,
            f.mime AS foto_mime, f.dados_base64 AS foto_dados, f.url AS foto_url
        FROM produtos pr
        LEFT JOIN `{$p}precos_produto_ext` x ON x.produtos_id = pr.idProdutos
        LEFT JOIN `{$p}precos_produto_fotos` f ON f.id = (
            SELECT f2.id FROM `{$p}precos_produto_fotos` f2
            WHERE f2.produtos_id = pr.idProdutos
            ORDER BY f2.principal DESC, f2.ordem, f2.id LIMIT 1)";
    $produtoArray = function (array $r) use ($verCusto, $config): array {
        $preco = round((float)($r['precoVenda'] ?? 0), 2);
        $custoBase = round((float)($r['precoCompra'] ?? 0), 4);
        $custoMedio = (float)($r['custo_medio'] ?? 0) > 0 ? round((float)$r['custo_medio'], 4) : $custoBase;
        $estoque = (int)($r['estoque'] ?? 0);
        $minimo = $r['estoqueMinimo'] === null ? 0 : (int)$r['estoqueMinimo'];
        $margem = precosEstoqueMargem($preco, $custoMedio);
        $foto = '';
        if (!empty($r['foto_dados'])) {
            $foto = 'data:' . ($r['foto_mime'] ?: 'image/jpeg') . ';base64,' . $r['foto_dados'];
        } elseif (!empty($r['foto_url'])) {
            $foto = (string)$r['foto_url'];
        }
        $out = ['id' => (int)$r['idProdutos'], 'descricao' => (string)$r['descricao'],
            'codigo_barras' => (string)($r['codDeBarra'] ?? ''),
            'unidade' => (string)($r['unidade'] ?? 'UN'),
            'preco_venda' => $preco, 'estoque' => $estoque, 'estoque_minimo' => $minimo,
            'estoque_maximo' => (int)($r['estoque_maximo'] ?? 0),
            'categoria' => (string)($r['categoria'] ?? ''), 'marca' => (string)($r['marca'] ?? ''),
            'localizacao' => (string)($r['localizacao'] ?? ''),
            'entrada' => !empty($r['entrada']), 'saida' => !empty($r['saida']),
            'foto' => $foto,
            'situacao' => $estoque <= 0 ? 'sem_estoque'
                : ($minimo > 0 && $estoque <= $minimo ? 'abaixo_minimo' : 'ok'),
            'valor_estoque_venda' => round($estoque * $preco, 2)];
        if ($verCusto) {
            $out += ['preco_custo' => $custoBase, 'custo_medio' => $custoMedio,
                'custo_ultimo' => (float)($r['custo_ultimo'] ?? 0) > 0
                    ? round((float)$r['custo_ultimo'], 4) : $custoBase,
                'lucro' => $margem['lucro'], 'margem_pct' => $margem['margem_pct'],
                'markup_pct' => $margem['markup_pct'],
                'valor_estoque_custo' => round($estoque * $custoMedio, 2),
                'margem_baixa' => $config['margem_minima_pct'] > 0
                    && $margem['margem_pct'] !== null
                    && $margem['margem_pct'] < $config['margem_minima_pct']];
        }
        return $out;
    };
    $buscarProduto = function (int $id) use ($one, $produtoSelect): ?array {
        return $id > 0 ? $one($produtoSelect . ' WHERE pr.idProdutos = ? LIMIT 1', [$id]) : null;
    };

    // Vendas válidas do período por produto (giro/ABC/parados): leitura
    // agregada controlada, mesmo critério dos Relatórios do Core.
    $vendasPeriodo = function (int $dias) use ($all): array {
        $inicio = date('Y-m-d', strtotime('-' . max(1, $dias - 1) . ' days'));
        $rows = [];
        try {
            $rows = $all("SELECT i.produtos_id, SUM(i.quantidade) AS qtd,
                    SUM(i.subTotal) AS receita, MAX(v.dataVenda) AS ultima_venda
                FROM itens_de_vendas i JOIN vendas v ON v.idVendas = i.vendas_id
                WHERE COALESCE(v.faturado,0) = 1
                  AND LOWER(COALESCE(v.status,'')) NOT LIKE '%cancel%'
                  AND v.dataVenda >= ?
                GROUP BY i.produtos_id", [$inicio]);
        } catch (Throwable $e) { $rows = []; }
        $mapa = [];
        foreach ($rows as $r) {
            $mapa[(int)$r['produtos_id']] = ['qtd' => (float)$r['qtd'],
                'receita' => round((float)$r['receita'], 2),
                'ultima_venda' => $r['ultima_venda'] ? substr((string)$r['ultima_venda'], 0, 10) : null];
        }
        // Última venda de sempre (p/ parado), mesmo fora do período.
        try {
            foreach ($all("SELECT i.produtos_id, MAX(v.dataVenda) AS ultima_venda
                    FROM itens_de_vendas i JOIN vendas v ON v.idVendas = i.vendas_id
                    WHERE COALESCE(v.faturado,0) = 1
                      AND LOWER(COALESCE(v.status,'')) NOT LIKE '%cancel%'
                    GROUP BY i.produtos_id") as $r) {
                $id = (int)$r['produtos_id'];
                if (!isset($mapa[$id])) {
                    $mapa[$id] = ['qtd' => 0.0, 'receita' => 0.0, 'ultima_venda' => null];
                }
                $mapa[$id]['ultima_venda'] = $r['ultima_venda']
                    ? substr((string)$r['ultima_venda'], 0, 10) : null;
            }
        } catch (Throwable $e) { /* sem vendas: giro zerado */ }
        return $mapa;
    };

    // Todos os produtos (cap de segurança) já enriquecidos p/ painel,
    // reposição, ABC, giro, parados e relatórios.
    $catalogo = function (int $diasGiro) use ($all, $produtoSelect, $produtoArray, $vendasPeriodo, $config): array {
        $vendas = $vendasPeriodo($diasGiro);
        $itens = [];
        foreach ($all($produtoSelect . ' ORDER BY pr.descricao LIMIT 5000') as $r) {
            $pr = $produtoArray($r);
            $v = $vendas[$pr['id']] ?? ['qtd' => 0.0, 'receita' => 0.0, 'ultima_venda' => null];
            $giroDia = $diasGiro > 0 ? $v['qtd'] / $diasGiro : 0.0;
            $pr['vendido_periodo'] = (int)round($v['qtd']);
            $pr['receita_periodo'] = $v['receita'];
            $pr['receita'] = $v['receita'];
            $pr['ultima_venda'] = $v['ultima_venda'];
            $pr['dias_sem_venda'] = $v['ultima_venda']
                ? (int)((strtotime(date('Y-m-d')) - strtotime($v['ultima_venda'])) / 86400) : null;
            $pr['giro_dia'] = round($giroDia, 4);
            $pr['giro_periodo'] = $pr['estoque'] > 0
                ? round($v['qtd'] / max(1, $pr['estoque']), 2) : null;
            $pr['cobertura_dias'] = $giroDia > 0 ? (int)floor($pr['estoque'] / $giroDia) : null;
            $pr['parado'] = $pr['estoque'] > 0
                && ($pr['dias_sem_venda'] === null || $pr['dias_sem_venda'] >= $config['dias_parado']);
            $itens[] = $pr;
        }
        return precosEstoqueCurvaAbc($itens, $config['abc_corte_a'], $config['abc_corte_b']);
    };

    $exportarArquivo = function (string $nomeBase, array $cabecalho, array $linhas, string $formato): array {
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
            return ['nome' => $nomeBase . '.xls', 'mime' => 'application/vnd.ms-excel; charset=utf-8',
                'conteudo_base64' => base64_encode($out)];
        }
        $out = "\xEF\xBB\xBF" . implode(';', $cabecalho) . "\r\n";
        foreach ($linhas as $linha) {
            $out .= implode(';', array_map(fn($v) => str_replace([';', "\r", "\n"], [',', ' ', ' '],
                is_int($v) || is_float($v) ? number_format((float)$v, 2, ',', '.') : (string)($v ?? '')), $linha)) . "\r\n";
        }
        return ['nome' => $nomeBase . '.csv', 'mime' => 'text/csv; charset=utf-8',
            'conteudo_base64' => base64_encode($out)];
    };

    try {
        ensurePrecosEstoqueSchema($conn, $p);
        switch ($route) {
        case 'precos_estoque/config': {
            if (!$podeVer) return $negado('pmPrecosEstoque');
            return [200, ['config' => $config, 'usuario' => $usuarioArray()]];
        }
        case 'precos_estoque/painel': {
            if (!$podeVer) return $negado('pmPrecosEstoque');
            $dias = max(7, min(730, (int)($query['dias'] ?? $config['periodo_giro_dias'])));
            $itens = $catalogo($dias);
            $valorCusto = 0.0; $valorVenda = 0.0; $unidades = 0;
            $semEstoque = 0; $abaixoMinimo = 0; $parados = []; $margemBaixa = 0;
            $porCategoria = []; $abcResumo = ['A' => 0, 'B' => 0, 'C' => 0];
            $abcReceita = ['A' => 0.0, 'B' => 0.0, 'C' => 0.0];
            foreach ($itens as $it) {
                $unidades += max(0, $it['estoque']);
                $valorVenda += $it['valor_estoque_venda'];
                $valorCusto += (float)($it['valor_estoque_custo'] ?? 0);
                if ($it['situacao'] === 'sem_estoque') $semEstoque++;
                if ($it['situacao'] === 'abaixo_minimo') $abaixoMinimo++;
                if (!empty($it['margem_baixa'])) $margemBaixa++;
                if ($it['parado']) $parados[] = $it;
                $cat = $it['categoria'] !== '' ? $it['categoria'] : 'Sem categoria';
                $porCategoria[$cat] = ($porCategoria[$cat] ?? 0) + (float)($it['valor_estoque_custo'] ?? $it['valor_estoque_venda']);
                $abcResumo[$it['abc']]++;
                $abcReceita[$it['abc']] += $it['receita_periodo'];
            }
            usort($parados, fn($a, $b) => ((float)($b['valor_estoque_custo'] ?? 0)) <=> ((float)($a['valor_estoque_custo'] ?? 0)));
            arsort($porCategoria);
            $topMargem = $itens;
            usort($topMargem, fn($a, $b) => ((float)($b['lucro'] ?? 0) * max(0, $b['vendido_periodo']))
                <=> ((float)($a['lucro'] ?? 0) * max(0, $a['vendido_periodo'])));
            $topGiro = $itens;
            usort($topGiro, fn($a, $b) => $b['vendido_periodo'] <=> $a['vendido_periodo']);
            $graf = fn(array $lista, callable $valor): array => array_map(
                fn($it) => ['label' => $it['descricao'], 'valor' => round((float)$valor($it), 2),
                    'produto_id' => $it['id']], array_slice($lista, 0, 10));
            return [200, [
                'dias' => $dias, 'config' => $config, 'usuario' => $usuarioArray(),
                'resumo' => ['produtos' => count($itens), 'unidades' => $unidades,
                    'valor_estoque_custo' => $verCusto ? round($valorCusto, 2) : null,
                    'valor_estoque_venda' => round($valorVenda, 2),
                    'lucro_potencial' => $verCusto ? round($valorVenda - $valorCusto, 2) : null,
                    'sem_estoque' => $semEstoque, 'abaixo_minimo' => $abaixoMinimo,
                    'parados' => count($parados),
                    'valor_parado' => $verCusto ? round(array_sum(array_map(
                        fn($it) => (float)($it['valor_estoque_custo'] ?? 0), $parados)), 2) : null,
                    'margem_baixa' => $margemBaixa],
                'abc' => ['quantidades' => $abcResumo,
                    'receita' => array_map(fn($v) => round($v, 2), $abcReceita)],
                'graficos' => [
                    'valor_categoria' => array_map(fn($k, $v) => ['label' => $k, 'valor' => round($v, 2)],
                        array_keys(array_slice($porCategoria, 0, 10, true)),
                        array_values(array_slice($porCategoria, 0, 10, true))),
                    'margem' => $verCusto ? $graf($topMargem,
                        fn($it) => (float)($it['lucro'] ?? 0) * max(0, $it['vendido_periodo'])) : [],
                    'giro' => $graf($topGiro, fn($it) => $it['vendido_periodo']),
                    'receita' => $graf($itens, fn($it) => $it['receita_periodo']),
                    'parados' => $verCusto ? $graf($parados,
                        fn($it) => (float)($it['valor_estoque_custo'] ?? 0)) : [],
                ],
                'parados_top' => array_slice($parados, 0, 20),
            ]];
        }
        case 'precos_estoque/produtos': {
            if (!$podeVer) return $negado('pmPrecosEstoque');
            $busca = trim((string)($query['busca'] ?? ''));
            $categoria = trim((string)($query['categoria'] ?? ''));
            $situacao = trim((string)($query['situacao'] ?? ''));
            $ordenar = trim((string)($query['ordenar'] ?? 'descricao'));
            $pagina = max(1, (int)($query['pagina'] ?? 1));
            $limite = max(10, min(500, (int)($query['limite'] ?? $config['limite_lista'])));
            $where = []; $params = [];
            if ($busca !== '') {
                $where[] = '(pr.descricao LIKE ? OR pr.codDeBarra LIKE ? OR CAST(pr.idProdutos AS CHAR) = ?)';
                $params[] = '%' . $busca . '%'; $params[] = '%' . $busca . '%'; $params[] = $busca;
            }
            if ($categoria !== '') { $where[] = 'x.categoria = ?'; $params[] = $categoria; }
            if ($situacao === 'sem_estoque') $where[] = 'pr.estoque <= 0';
            if ($situacao === 'abaixo_minimo') $where[] = 'pr.estoque > 0 AND pr.estoqueMinimo > 0 AND pr.estoque <= pr.estoqueMinimo';
            if ($situacao === 'ok') $where[] = 'pr.estoque > 0 AND (pr.estoqueMinimo IS NULL OR pr.estoqueMinimo = 0 OR pr.estoque > pr.estoqueMinimo)';
            $sqlWhere = $where ? ' WHERE ' . implode(' AND ', $where) : '';
            $total = (int)(($one("SELECT COUNT(*) AS n FROM produtos pr
                LEFT JOIN `{$p}precos_produto_ext` x ON x.produtos_id = pr.idProdutos" . $sqlWhere,
                $params) ?: [])['n'] ?? 0);
            $ordem = match ($ordenar) {
                'estoque' => 'pr.estoque DESC', 'preco' => 'pr.precoVenda DESC',
                'valor' => '(pr.estoque * pr.precoVenda) DESC',
                'custo' => 'pr.precoCompra DESC', default => 'pr.descricao',
            };
            $offset = ($pagina - 1) * $limite;
            $rows = $all($produtoSelect . $sqlWhere . " ORDER BY {$ordem} LIMIT {$limite} OFFSET {$offset}", $params);
            $categorias = array_map(fn($r) => (string)$r['categoria'],
                $all("SELECT DISTINCT categoria FROM `{$p}precos_produto_ext`
                      WHERE categoria <> '' ORDER BY categoria LIMIT 200"));
            return [200, ['produtos' => array_map($produtoArray, $rows),
                'total' => $total, 'pagina' => $pagina, 'limite' => $limite,
                'categorias' => $categorias, 'usuario' => $usuarioArray(), 'config' => $config]];
        }
        case 'precos_estoque/produto': {
            if (!$podeVer) return $negado('pmPrecosEstoque');
            $id = (int)($query['id'] ?? 0);
            $row = $buscarProduto($id);
            if (!$row) return $err('Produto não encontrado nesta base.', 404);
            $fotos = [];
            foreach ($all("SELECT id, ordem, principal, mime, nome, dados_base64, url
                    FROM `{$p}precos_produto_fotos` WHERE produtos_id = ?
                    ORDER BY principal DESC, ordem, id", [$id]) as $f) {
                $fotos[] = ['id' => (int)$f['id'], 'principal' => !empty($f['principal']),
                    'nome' => (string)$f['nome'],
                    'src' => !empty($f['dados_base64'])
                        ? 'data:' . ($f['mime'] ?: 'image/jpeg') . ';base64,' . $f['dados_base64']
                        : (string)$f['url']];
            }
            $fornecedores = [];
            foreach ($all("SELECT * FROM `{$p}precos_fornecedores_produto`
                    WHERE produtos_id = ? ORDER BY principal DESC, preco_unitario, id", [$id]) as $f) {
                $fornecedores[] = ['id' => (int)$f['id'],
                    'fornecedor_id' => $f['fornecedor_id'] === null ? null : (int)$f['fornecedor_id'],
                    'fornecedor_nome' => (string)$f['fornecedor_nome'],
                    'codigo_fornecedor' => (string)$f['codigo_fornecedor'],
                    'preco_unitario' => round((float)$f['preco_unitario'], 4),
                    'prazo_dias' => (int)$f['prazo_dias'],
                    'pedido_minimo' => (int)$f['pedido_minimo'],
                    'unidade_compra' => (string)$f['unidade_compra'],
                    'principal' => !empty($f['principal']),
                    'ultima_compra_em' => $f['ultima_compra_em'],
                    'observacoes' => (string)$f['observacoes']];
            }
            $precosTabela = [];
            foreach ($all("SELECT i.tabela_id, i.preco, i.preco_promocional, t.nome, t.tipo
                    FROM `{$p}precos_tabela_itens` i
                    JOIN `{$p}precos_tabelas` t ON t.id = i.tabela_id
                    WHERE i.produtos_id = ? ORDER BY t.nome", [$id]) as $t) {
                $precosTabela[] = ['tabela_id' => (int)$t['tabela_id'], 'tabela' => (string)$t['nome'],
                    'tipo' => (string)$t['tipo'], 'preco' => round((float)$t['preco'], 2),
                    'preco_promocional' => $t['preco_promocional'] === null ? null
                        : round((float)$t['preco_promocional'], 2)];
            }
            $historicoRows = $all("SELECT campo, valor_anterior, valor_novo, origem, motivo,
                    usuario_nome, created_at FROM `{$p}precos_historico`
                WHERE produtos_id = ? ORDER BY id DESC LIMIT 50", [$id]);
            $entradas = $all("SELECT quantidade, custo_unitario, estoque_antes, custo_medio_antes,
                    custo_medio_depois, origem, referencia, fornecedor_nome, usuario_nome, created_at
                FROM `{$p}precos_entradas_custo` WHERE produtos_id = ? ORDER BY id DESC LIMIT 30", [$id]);
            $vendas = $vendasPeriodo($config['periodo_giro_dias'])[$id]
                ?? ['qtd' => 0.0, 'receita' => 0.0, 'ultima_venda' => null];
            return [200, ['produto' => $produtoArray($row)
                    + ['observacoes' => (string)($row['ext_observacoes'] ?? ''),
                       'custo_atualizado_em' => $row['custo_atualizado_em'] ?? null],
                'fotos' => $fotos, 'fornecedores' => $fornecedores,
                'precos_tabela' => $precosTabela, 'historico' => $historicoRows,
                'entradas_custo' => $entradas,
                'vendas_periodo' => ['dias' => $config['periodo_giro_dias'],
                    'quantidade' => (int)round($vendas['qtd']),
                    'receita' => $vendas['receita'], 'ultima_venda' => $vendas['ultima_venda']],
                'usuario' => $usuarioArray(), 'config' => $config]];
        }
        case 'precos_estoque/clientes':
        case 'precos_estoque/fornecedores': {
            if (!$podeVer) return $negado('pmPrecosEstoque');
            $busca = trim((string)($query['busca'] ?? ''));
            $soFornecedor = $route === 'precos_estoque/fornecedores';
            $where = []; $params = [];
            if ($soFornecedor) $where[] = 'COALESCE(c.fornecedor,0) = 1';
            if ($busca !== '') {
                $where[] = '(c.nomeCliente LIKE ? OR c.documento LIKE ?)';
                $params[] = '%' . $busca . '%'; $params[] = '%' . $busca . '%';
            }
            $sql = "SELECT c.idClientes, c.nomeCliente, c.documento, c.fornecedor,
                    COALESCE(g.grupo_nome,'') AS grupo_nome
                FROM clientes c
                LEFT JOIN `{$p}precos_cliente_grupo` g ON g.clientes_id = c.idClientes"
                . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
                . ' ORDER BY c.nomeCliente LIMIT 30';
            $lista = [];
            try {
                foreach ($all($sql, $params) as $c) {
                    $lista[] = ['id' => (int)$c['idClientes'], 'nome' => (string)$c['nomeCliente'],
                        'documento' => (string)($c['documento'] ?? ''),
                        'fornecedor' => !empty($c['fornecedor']),
                        'grupo_nome' => (string)$c['grupo_nome']];
                }
            } catch (Throwable $e) { $lista = []; }
            $grupos = array_map(fn($r) => (string)$r['grupo_nome'],
                $all("SELECT DISTINCT grupo_nome FROM `{$p}precos_cliente_grupo`
                      WHERE grupo_nome <> '' ORDER BY grupo_nome LIMIT 200"));
            return [200, ['clientes' => $lista, 'grupos' => $grupos]];
        }
        case 'precos_estoque/tabelas': {
            if (!$podeVer) return $negado('pmPrecosEstoque');
            $tabelas = [];
            foreach ($all("SELECT t.*, (SELECT COUNT(*) FROM `{$p}precos_tabela_itens` i
                        WHERE i.tabela_id = t.id) AS total_itens
                    FROM `{$p}precos_tabelas` t ORDER BY t.tipo, t.nome") as $t) {
                $tabelas[] = ['id' => (int)$t['id'], 'nome' => (string)$t['nome'],
                    'tipo' => (string)$t['tipo'],
                    'filial_id' => $t['filial_id'] === null ? null : (int)$t['filial_id'],
                    'filial_nome' => (string)$t['filial_nome'],
                    'cliente_id' => $t['cliente_id'] === null ? null : (int)$t['cliente_id'],
                    'cliente_nome' => (string)$t['cliente_nome'],
                    'grupo_nome' => (string)$t['grupo_nome'],
                    'desconto_pct' => round((float)$t['desconto_pct'], 2),
                    'prioridade' => (int)$t['prioridade'], 'ativa' => !empty($t['ativa']),
                    'vigencia_inicio' => $t['vigencia_inicio'], 'vigencia_fim' => $t['vigencia_fim'],
                    'observacoes' => (string)$t['observacoes'],
                    'total_itens' => (int)$t['total_itens']];
            }
            $filiais = [];
            foreach ($all("SELECT * FROM `{$p}precos_filiais` ORDER BY nome") as $f) {
                $filiais[] = ['id' => (int)$f['id'], 'nome' => (string)$f['nome'],
                    'codigo' => (string)$f['codigo'], 'ativa' => !empty($f['ativa'])];
            }
            return [200, ['tabelas' => $tabelas, 'filiais' => $filiais,
                'usuario' => $usuarioArray(), 'config' => $config]];
        }
        case 'precos_estoque/tabela_itens': {
            if (!$podeVer) return $negado('pmPrecosEstoque');
            $tabelaId = (int)($query['tabela_id'] ?? 0);
            $tabela = $one("SELECT * FROM `{$p}precos_tabelas` WHERE id = ? LIMIT 1", [$tabelaId]);
            if (!$tabela) return $err('Tabela de preço não encontrada.', 404);
            $busca = trim((string)($query['busca'] ?? ''));
            $where = 'i.tabela_id = ?'; $params = [$tabelaId];
            if ($busca !== '') { $where .= ' AND (pr.descricao LIKE ? OR pr.codDeBarra LIKE ?)'; $params[] = '%' . $busca . '%'; $params[] = '%' . $busca . '%'; }
            $itens = [];
            foreach ($all("SELECT i.id, i.produtos_id, i.preco, i.preco_promocional,
                    i.vigencia_inicio, i.vigencia_fim, pr.descricao, pr.codDeBarra,
                    pr.precoVenda, pr.precoCompra, pr.estoque
                FROM `{$p}precos_tabela_itens` i
                JOIN produtos pr ON pr.idProdutos = i.produtos_id
                WHERE {$where} ORDER BY pr.descricao LIMIT 500", $params) as $i) {
                $preco = round((float)$i['preco'], 2);
                $custo = round((float)($i['precoCompra'] ?? 0), 4);
                $m = precosEstoqueMargem($preco, $custo);
                $itens[] = ['id' => (int)$i['id'], 'produtos_id' => (int)$i['produtos_id'],
                    'descricao' => (string)$i['descricao'],
                    'codigo_barras' => (string)($i['codDeBarra'] ?? ''),
                    'preco' => $preco,
                    'preco_promocional' => $i['preco_promocional'] === null ? null : round((float)$i['preco_promocional'], 2),
                    'preco_base' => round((float)$i['precoVenda'], 2),
                    'estoque' => (int)$i['estoque'],
                    'vigencia_inicio' => $i['vigencia_inicio'], 'vigencia_fim' => $i['vigencia_fim']]
                    + ($verCusto ? ['custo' => $custo, 'lucro' => $m['lucro'], 'margem_pct' => $m['margem_pct']] : []);
            }
            return [200, ['tabela' => ['id' => (int)$tabela['id'], 'nome' => (string)$tabela['nome'],
                'tipo' => (string)$tabela['tipo'],
                'desconto_pct' => round((float)$tabela['desconto_pct'], 2)],
                'itens' => $itens, 'usuario' => $usuarioArray()]];
        }
        case 'precos_estoque/tabela_salvar': {
            if (!$podeEditar) return $negado('pmPrecosEstoqueEditar');
            $nome = mb_substr(trim((string)($body['nome'] ?? '')), 0, 120);
            if ($nome === '') return $err('Informe o nome da tabela de preço.');
            $tipo = in_array(($body['tipo'] ?? ''), ['geral', 'filial', 'cliente', 'grupo'], true)
                ? (string)$body['tipo'] : 'geral';
            $clienteId = !empty($body['cliente_id']) ? (int)$body['cliente_id'] : null;
            $grupo = mb_substr(trim((string)($body['grupo_nome'] ?? '')), 0, 120);
            $filialId = !empty($body['filial_id']) ? (int)$body['filial_id'] : null;
            $filialNome = mb_substr(trim((string)($body['filial_nome'] ?? '')), 0, 120);
            if ($tipo === 'cliente' && !$clienteId) return $err('Tabela por cliente: selecione o cliente.');
            if ($tipo === 'grupo' && $grupo === '') return $err('Tabela por grupo: informe o nome do grupo.');
            if ($tipo === 'filial' && $filialNome === '' && !$filialId) return $err('Tabela por filial: selecione ou informe a filial.');
            if ($filialId && $filialNome === '') {
                $f = $one("SELECT nome FROM `{$p}precos_filiais` WHERE id = ? LIMIT 1", [$filialId]);
                $filialNome = (string)($f['nome'] ?? '');
            }
            $dados = [$nome, $tipo, $filialId, $filialNome, $clienteId,
                mb_substr(trim((string)($body['cliente_nome'] ?? '')), 0, 255), $grupo,
                max(-100, min(100, $num($body['desconto_pct'] ?? 0))),
                (int)($body['prioridade'] ?? 0), !empty($body['ativa'] ?? true) ? 1 : 0,
                $dataValida($body['vigencia_inicio'] ?? null), $dataValida($body['vigencia_fim'] ?? null),
                mb_substr(trim((string)($body['observacoes'] ?? '')), 0, 255)];
            $id = (int)($body['id'] ?? 0);
            if ($id > 0) {
                if (!$one("SELECT id FROM `{$p}precos_tabelas` WHERE id = ? LIMIT 1", [$id])) {
                    return $err('Tabela de preço não encontrada.', 404);
                }
                $exec("UPDATE `{$p}precos_tabelas` SET nome=?, tipo=?, filial_id=?, filial_nome=?,
                       cliente_id=?, cliente_nome=?, grupo_nome=?, desconto_pct=?, prioridade=?,
                       ativa=?, vigencia_inicio=?, vigencia_fim=?, observacoes=? WHERE id=?",
                    [...$dados, $id]);
            } else {
                $id = $exec("INSERT INTO `{$p}precos_tabelas`
                    (nome, tipo, filial_id, filial_nome, cliente_id, cliente_nome, grupo_nome,
                     desconto_pct, prioridade, ativa, vigencia_inicio, vigencia_fim, observacoes)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)", $dados);
            }
            return [200, ['id' => $id, 'mensagem' => 'Tabela "' . $nome . '" salva.']];
        }
        case 'precos_estoque/tabela_excluir': {
            if (!$podeAdmin) return $negado('pmPrecosEstoqueAdmin');
            $id = (int)($body['id'] ?? 0);
            $t = $one("SELECT nome FROM `{$p}precos_tabelas` WHERE id = ? LIMIT 1", [$id]);
            if (!$t) return $err('Tabela de preço não encontrada.', 404);
            $exec("DELETE FROM `{$p}precos_tabela_itens` WHERE tabela_id = ?", [$id]);
            $exec("DELETE FROM `{$p}precos_tabelas` WHERE id = ?", [$id]);
            return [200, ['mensagem' => 'Tabela "' . $t['nome'] . '" excluída (preços base não mudam).']];
        }
        case 'precos_estoque/tabela_item_salvar': {
            if (!$podeEditar) return $negado('pmPrecosEstoqueEditar');
            $tabelaId = (int)($body['tabela_id'] ?? 0);
            $produtoId = (int)($body['produto_id'] ?? 0);
            $preco = round($num($body['preco'] ?? 0), 2);
            if ($preco < 0) return $err('Preço não pode ser negativo.');
            $tabela = $one("SELECT nome FROM `{$p}precos_tabelas` WHERE id = ? LIMIT 1", [$tabelaId]);
            if (!$tabela) return $err('Tabela de preço não encontrada.', 404);
            if (!$buscarProduto($produtoId)) return $err('Produto não encontrado nesta base.', 404);
            $antes = $one("SELECT preco FROM `{$p}precos_tabela_itens`
                           WHERE tabela_id = ? AND produtos_id = ? LIMIT 1", [$tabelaId, $produtoId]);
            $promo = isset($body['preco_promocional']) && $body['preco_promocional'] !== ''
                ? round($num($body['preco_promocional']), 2) : null;
            $exec("INSERT INTO `{$p}precos_tabela_itens`
                   (tabela_id, produtos_id, preco, preco_promocional, vigencia_inicio, vigencia_fim)
                   VALUES (?,?,?,?,?,?)
                   ON DUPLICATE KEY UPDATE preco = VALUES(preco),
                     preco_promocional = VALUES(preco_promocional),
                     vigencia_inicio = VALUES(vigencia_inicio),
                     vigencia_fim = VALUES(vigencia_fim)",
                [$tabelaId, $produtoId, $preco, $promo,
                 $dataValida($body['vigencia_inicio'] ?? null),
                 $dataValida($body['vigencia_fim'] ?? null)]);
            $historico($produtoId, 'preco_tabela', $antes ? (float)$antes['preco'] : null, $preco,
                'tabela', 'Tabela ' . $tabela['nome'], $tabelaId);
            return [200, ['mensagem' => 'Preço salvo na tabela "' . $tabela['nome'] . '".']];
        }
        case 'precos_estoque/tabela_item_remover': {
            if (!$podeEditar) return $negado('pmPrecosEstoqueEditar');
            $exec("DELETE FROM `{$p}precos_tabela_itens` WHERE tabela_id = ? AND produtos_id = ?",
                [(int)($body['tabela_id'] ?? 0), (int)($body['produto_id'] ?? 0)]);
            return [200, ['mensagem' => 'Produto fora da tabela: volta a valer o desconto/preço base.']];
        }
        case 'precos_estoque/filial_salvar': {
            if (!$podeEditar) return $negado('pmPrecosEstoqueEditar');
            $nome = mb_substr(trim((string)($body['nome'] ?? '')), 0, 120);
            if ($nome === '') return $err('Informe o nome da filial.');
            $id = (int)($body['id'] ?? 0);
            $dados = [$nome, mb_substr(trim((string)($body['codigo'] ?? '')), 0, 40),
                !empty($body['ativa'] ?? true) ? 1 : 0,
                mb_substr(trim((string)($body['observacoes'] ?? '')), 0, 255)];
            if ($id > 0) {
                $exec("UPDATE `{$p}precos_filiais` SET nome=?, codigo=?, ativa=?, observacoes=? WHERE id=?",
                    [...$dados, $id]);
            } else {
                $id = $exec("INSERT INTO `{$p}precos_filiais` (nome, codigo, ativa, observacoes)
                             VALUES (?,?,?,?)
                             ON DUPLICATE KEY UPDATE codigo = VALUES(codigo), ativa = VALUES(ativa)",
                    $dados);
                if (!$id) {
                    $id = (int)(($one("SELECT id FROM `{$p}precos_filiais` WHERE nome = ? LIMIT 1",
                        [$nome]) ?: [])['id'] ?? 0);
                }
            }
            return [200, ['id' => $id, 'mensagem' => 'Filial "' . $nome . '" salva.']];
        }
        case 'precos_estoque/cliente_grupo_salvar': {
            if (!$podeEditar) return $negado('pmPrecosEstoqueEditar');
            $clienteId = (int)($body['cliente_id'] ?? 0);
            if (!$clienteId) return $err('Selecione o cliente.');
            $grupo = mb_substr(trim((string)($body['grupo_nome'] ?? '')), 0, 120);
            if ($grupo === '') {
                $exec("DELETE FROM `{$p}precos_cliente_grupo` WHERE clientes_id = ?", [$clienteId]);
                return [200, ['mensagem' => 'Cliente fora de grupo de preço.']];
            }
            $exec("INSERT INTO `{$p}precos_cliente_grupo` (clientes_id, grupo_nome) VALUES (?,?)
                   ON DUPLICATE KEY UPDATE grupo_nome = VALUES(grupo_nome)", [$clienteId, $grupo]);
            return [200, ['mensagem' => 'Cliente no grupo "' . $grupo . '".']];
        }
        case 'precos_estoque/preco_resolver': {
            if (!$podeVer) return $negado('pmPrecosEstoque');
            $produtoId = (int)($body['produto_id'] ?? 0);
            $row = $buscarProduto($produtoId);
            if (!$row) return $err('Produto não encontrado nesta base.', 404);
            $clienteId = (int)($body['cliente_id'] ?? 0);
            $filialNome = trim((string)($body['filial_nome'] ?? ''));
            $grupo = trim((string)($body['grupo_nome'] ?? ''));
            if ($clienteId && $grupo === '') {
                $g = $one("SELECT grupo_nome FROM `{$p}precos_cliente_grupo` WHERE clientes_id = ? LIMIT 1",
                    [$clienteId]);
                $grupo = (string)($g['grupo_nome'] ?? '');
            }
            $hoje = date('Y-m-d');
            // Precedência: cliente > grupo > filial > geral; dentro do
            // tipo, maior prioridade; item próprio vence desconto.
            $candidatas = $all("SELECT t.*, i.preco AS item_preco, i.preco_promocional
                FROM `{$p}precos_tabelas` t
                LEFT JOIN `{$p}precos_tabela_itens` i
                  ON i.tabela_id = t.id AND i.produtos_id = ?
                  AND (i.vigencia_inicio IS NULL OR i.vigencia_inicio <= ?)
                  AND (i.vigencia_fim IS NULL OR i.vigencia_fim >= ?)
                WHERE t.ativa = 1
                  AND (t.vigencia_inicio IS NULL OR t.vigencia_inicio <= ?)
                  AND (t.vigencia_fim IS NULL OR t.vigencia_fim >= ?)
                ORDER BY t.prioridade DESC, t.id", [$produtoId, $hoje, $hoje, $hoje, $hoje]);
            $peso = ['cliente' => 4, 'grupo' => 3, 'filial' => 2, 'geral' => 1];
            $melhor = null; $melhorPeso = -1;
            foreach ($candidatas as $t) {
                $casa = match ($t['tipo']) {
                    'cliente' => $clienteId > 0 && (int)$t['cliente_id'] === $clienteId,
                    'grupo' => $grupo !== '' && (string)$t['grupo_nome'] === $grupo,
                    'filial' => $filialNome !== '' && (string)$t['filial_nome'] === $filialNome,
                    default => true,
                };
                if (!$casa) continue;
                $w = ($peso[$t['tipo']] ?? 0) * 1000 + (int)$t['prioridade'];
                if ($w > $melhorPeso) { $melhorPeso = $w; $melhor = $t; }
            }
            $precoBase = round((float)$row['precoVenda'], 2);
            if (!$melhor) {
                return [200, ['produto_id' => $produtoId, 'preco_base' => $precoBase,
                    'preco_final' => $precoBase, 'origem' => 'Preço base do produto',
                    'tabela' => null]];
            }
            if ($melhor['item_preco'] !== null) {
                $final = $melhor['preco_promocional'] !== null
                    ? round((float)$melhor['preco_promocional'], 2)
                    : round((float)$melhor['item_preco'], 2);
                $origem = 'Tabela "' . $melhor['nome'] . '" (preço do produto'
                    . ($melhor['preco_promocional'] !== null ? ', promocional' : '') . ')';
            } else {
                $final = round($precoBase * (1 - (float)$melhor['desconto_pct'] / 100), 2);
                $origem = 'Tabela "' . $melhor['nome'] . '" ('
                    . rtrim(rtrim(number_format((float)$melhor['desconto_pct'], 2, ',', '.'), '0'), ',')
                    . '% sobre o preço base)';
            }
            return [200, ['produto_id' => $produtoId, 'preco_base' => $precoBase,
                'preco_final' => max(0.0, $final), 'origem' => $origem,
                'tabela' => ['id' => (int)$melhor['id'], 'nome' => (string)$melhor['nome'],
                    'tipo' => (string)$melhor['tipo']]]];
        }
        case 'precos_estoque/produto_salvar': {
            if (!$podeEditar) return $negado('pmPrecosEstoqueEditar');
            $id = (int)($body['id'] ?? 0);
            $antes = $id > 0 ? $buscarProduto($id) : null;
            if ($id > 0 && !$antes) return $err('Produto não encontrado nesta base.', 404);
            $descricao = mb_substr(trim((string)($body['descricao'] ?? '')), 0, 80);
            if ($descricao === '') return $err('Informe a descrição do produto.');
            $payload = ['descricao' => $descricao,
                'unidade' => mb_substr(trim((string)($body['unidade'] ?? 'UN')) ?: 'UN', 0, 10),
                'preco_venda' => number_format(max(0, $num($body['preco_venda'] ?? 0)), 2, '.', ''),
                'entrada' => !empty($body['entrada'] ?? true),
                'saida' => !empty($body['saida'] ?? true)];
            if ($podeCusto && array_key_exists('preco_custo', $body)) {
                $payload['preco_compra'] = number_format(max(0, $num($body['preco_custo'])), 2, '.', '');
            }
            $ean = mb_substr(trim((string)($body['codigo_barras'] ?? '')), 0, 70);
            if ($ean !== '') $payload['codigo_barras'] = $ean;
            $avisos = [];
            if ($id > 0) {
                $r = maposApiRequest($db, $cfg, $ctxFull, 'PATCH', 'produtos/' . $id, $payload);
                if (!$r['ok']) {
                    return [$r['status'] >= 400 ? $r['status'] : 502,
                        ['code' => 'VALIDATION',
                         'message' => 'A base recusou salvar o produto (HTTP ' . $r['status'] . '). Confira os campos e tente de novo.',
                         'base_error' => $r['data']]];
                }
            } else {
                $payload['estoque'] = max(0, (int)($body['estoque_inicial'] ?? 0));
                $r = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'produtos', $payload);
                $id = (int)($r['data']['data']['id'] ?? 0);
                if (!$r['ok'] || !$id) {
                    return [$r['status'] >= 400 ? $r['status'] : 502,
                        ['code' => 'VALIDATION',
                         'message' => 'A base recusou cadastrar o produto (HTTP ' . $r['status'] . ').',
                         'base_error' => $r['data']]];
                }
            }
            // Estoque mínimo: campo nativo sem garantia na APIv2 —
            // tenta e avisa sem derrubar o salvamento.
            if (array_key_exists('estoque_minimo', $body)) {
                $minimo = max(0, (int)$body['estoque_minimo']);
                $rMin = maposApiRequest($db, $cfg, $ctxFull, 'PATCH', 'produtos/' . $id,
                    ['estoque_minimo' => $minimo]);
                if (!$rMin['ok']) {
                    $avisos[] = 'Estoque mínimo não aceito pela API da base (HTTP ' . $rMin['status']
                        . '): ajuste no cadastro do produto do sistema. O restante foi salvo.';
                }
            }
            $exec("INSERT INTO `{$p}precos_produto_ext`
                   (produtos_id, categoria, marca, localizacao, estoque_maximo, observacoes)
                   VALUES (?,?,?,?,?,?)
                   ON DUPLICATE KEY UPDATE categoria = VALUES(categoria), marca = VALUES(marca),
                     localizacao = VALUES(localizacao), estoque_maximo = VALUES(estoque_maximo),
                     observacoes = VALUES(observacoes)",
                [$id, mb_substr(trim((string)($body['categoria'] ?? '')), 0, 120),
                 mb_substr(trim((string)($body['marca'] ?? '')), 0, 120),
                 mb_substr(trim((string)($body['localizacao'] ?? '')), 0, 120),
                 max(0, (int)($body['estoque_maximo'] ?? 0)),
                 mb_substr(trim((string)($body['observacoes'] ?? '')), 0, 2000)]);
            if ($antes) {
                $historico($id, 'preco_venda', (float)$antes['precoVenda'],
                    (float)$payload['preco_venda'], 'manual',
                    mb_substr(trim((string)($body['motivo'] ?? '')), 0, 255));
                if (isset($payload['preco_compra'])) {
                    $historico($id, 'preco_custo', (float)($antes['precoCompra'] ?? 0),
                        (float)$payload['preco_compra'], 'manual');
                }
            }
            return [200, ['id' => $id, 'avisos' => $avisos,
                'mensagem' => 'Produto "' . $descricao . '" salvo.']];
        }
        case 'precos_estoque/produto_foto_salvar': {
            if (!$podeEditar) return $negado('pmPrecosEstoqueEditar');
            $produtoId = (int)($body['produto_id'] ?? 0);
            if (!$buscarProduto($produtoId)) return $err('Produto não encontrado nesta base.', 404);
            $url = trim((string)($body['url'] ?? ''));
            $dados = trim((string)($body['foto_base64'] ?? ''));
            $mime = 'image/jpeg';
            if ($dados !== '' && preg_match('#^data:(image/(?:jpeg|png|webp|gif));base64,(.+)$#s', $dados, $m)) {
                $mime = $m[1]; $dados = $m[2];
            }
            $dados = preg_replace('/\s+/', '', $dados) ?? '';
            if ($dados !== '') {
                if (!preg_match('#^[A-Za-z0-9+/=]+$#', $dados)) return $err('Foto inválida: envie JPG, PNG ou WebP.');
                if (strlen($dados) > 2800000) return $err('Foto maior que 2 MB: reduza e envie de novo.');
                $bin = base64_decode($dados, true);
                if ($bin === false || @getimagesizefromstring($bin) === false) {
                    return $err('Arquivo não é uma imagem válida (JPG, PNG ou WebP).');
                }
                $url = '';
            } elseif ($url !== '') {
                if (!preg_match('#^https?://#i', $url)) return $err('Link da foto deve começar com http:// ou https://.');
                $url = mb_substr($url, 0, 500);
            } else {
                return $err('Envie a foto ou o link dela.');
            }
            $principal = !empty($body['principal']);
            $total = (int)(($one("SELECT COUNT(*) AS n FROM `{$p}precos_produto_fotos`
                                   WHERE produtos_id = ?", [$produtoId]) ?: [])['n'] ?? 0);
            if ($total >= 8) return $err('Máximo de 8 fotos por produto: remova uma antes.');
            if ($principal || $total === 0) {
                $exec("UPDATE `{$p}precos_produto_fotos` SET principal = 0 WHERE produtos_id = ?",
                    [$produtoId]);
                $principal = true;
            }
            $fotoId = $exec("INSERT INTO `{$p}precos_produto_fotos`
                (produtos_id, ordem, principal, mime, nome, dados_base64, url)
                VALUES (?,?,?,?,?,?,?)",
                [$produtoId, $total, $principal ? 1 : 0, $mime,
                 mb_substr(trim((string)($body['nome'] ?? '')), 0, 190),
                 $dados !== '' ? $dados : null, $url]);
            return [200, ['id' => $fotoId, 'mensagem' => 'Foto salva no produto.']];
        }
        case 'precos_estoque/produto_foto_remover': {
            if (!$podeEditar) return $negado('pmPrecosEstoqueEditar');
            $fotoId = (int)($body['foto_id'] ?? 0);
            $foto = $one("SELECT produtos_id, principal FROM `{$p}precos_produto_fotos` WHERE id = ? LIMIT 1",
                [$fotoId]);
            if (!$foto) return $err('Foto não encontrada.', 404);
            $exec("DELETE FROM `{$p}precos_produto_fotos` WHERE id = ?", [$fotoId]);
            if (!empty($foto['principal'])) {
                $exec("UPDATE `{$p}precos_produto_fotos` SET principal = 1
                       WHERE produtos_id = ? ORDER BY ordem, id LIMIT 1",
                    [(int)$foto['produtos_id']]);
            }
            return [200, ['mensagem' => 'Foto removida.']];
        }
        case 'precos_estoque/fornecedor_produto_salvar': {
            if (!$podeEditar) return $negado('pmPrecosEstoqueEditar');
            $produtoId = (int)($body['produto_id'] ?? 0);
            if (!$buscarProduto($produtoId)) return $err('Produto não encontrado nesta base.', 404);
            $nome = mb_substr(trim((string)($body['fornecedor_nome'] ?? '')), 0, 255);
            $fornecedorId = !empty($body['fornecedor_id']) ? (int)$body['fornecedor_id'] : null;
            if ($nome === '' && !$fornecedorId) return $err('Selecione ou informe o fornecedor.');
            if ($nome === '' && $fornecedorId) {
                try {
                    $c = $one('SELECT nomeCliente FROM clientes WHERE idClientes = ? LIMIT 1', [$fornecedorId]);
                    $nome = (string)($c['nomeCliente'] ?? '');
                } catch (Throwable $e) { $nome = ''; }
            }
            $principal = !empty($body['principal']);
            if ($principal) {
                $exec("UPDATE `{$p}precos_fornecedores_produto` SET principal = 0 WHERE produtos_id = ?",
                    [$produtoId]);
            }
            $dados = [$produtoId, $fornecedorId, $nome,
                mb_substr(trim((string)($body['codigo_fornecedor'] ?? '')), 0, 70),
                max(0, $num($body['preco_unitario'] ?? 0)),
                max(0, (int)($body['prazo_dias'] ?? 0)),
                max(0, (int)($body['pedido_minimo'] ?? 0)),
                mb_substr(trim((string)($body['unidade_compra'] ?? '')), 0, 20),
                $principal ? 1 : 0, $dataValida($body['ultima_compra_em'] ?? null),
                mb_substr(trim((string)($body['observacoes'] ?? '')), 0, 255)];
            $id = (int)($body['id'] ?? 0);
            if ($id > 0) {
                $exec("UPDATE `{$p}precos_fornecedores_produto` SET produtos_id=?, fornecedor_id=?,
                       fornecedor_nome=?, codigo_fornecedor=?, preco_unitario=?, prazo_dias=?,
                       pedido_minimo=?, unidade_compra=?, principal=?, ultima_compra_em=?,
                       observacoes=? WHERE id=?", [...$dados, $id]);
            } else {
                $id = $exec("INSERT INTO `{$p}precos_fornecedores_produto`
                    (produtos_id, fornecedor_id, fornecedor_nome, codigo_fornecedor, preco_unitario,
                     prazo_dias, pedido_minimo, unidade_compra, principal, ultima_compra_em, observacoes)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?)", $dados);
            }
            return [200, ['id' => $id, 'mensagem' => 'Fornecedor do produto salvo.']];
        }
        case 'precos_estoque/fornecedor_produto_remover': {
            if (!$podeEditar) return $negado('pmPrecosEstoqueEditar');
            $exec("DELETE FROM `{$p}precos_fornecedores_produto` WHERE id = ?",
                [(int)($body['id'] ?? 0)]);
            return [200, ['mensagem' => 'Fornecedor removido do produto.']];
        }
        case 'precos_estoque/entrada_custo': {
            if (!$podeCusto) return $negado('pmPrecosEstoqueCusto');
            $produtoId = (int)($body['produto_id'] ?? 0);
            $row = $buscarProduto($produtoId);
            if (!$row) return $err('Produto não encontrado nesta base.', 404);
            $qtd = $num($body['quantidade'] ?? 0);
            $custoEntrada = $num($body['custo_unitario'] ?? 0);
            if ($qtd <= 0) return $err('Informe a quantidade que entrou.');
            if ($custoEntrada < 0) return $err('Custo unitário não pode ser negativo.');
            $uuid = mb_substr(trim((string)($body['uuid'] ?? '')), 0, 64);
            if ($uuid !== '') {
                $ja = $one("SELECT id, custo_medio_depois FROM `{$p}precos_entradas_custo`
                            WHERE uuid = ? LIMIT 1", [$uuid]);
                if ($ja) {
                    return [200, ['id' => (int)$ja['id'], 'ja_existia' => true,
                        'custo_medio' => round((float)$ja['custo_medio_depois'], 4),
                        'mensagem' => 'Esta entrada já estava registrada: custo médio mantido, sem duplicar.']];
                }
            }
            $estoqueAntes = (int)$row['estoque'];
            $medioAntes = (float)($row['custo_medio'] ?? 0) > 0
                ? (float)$row['custo_medio'] : (float)($row['precoCompra'] ?? 0);
            $medioDepois = precosEstoqueCustoMedioPonderado(
                (float)$estoqueAntes, $medioAntes, $qtd, $custoEntrada);
            $aplicarEstoque = !empty($body['aplicar_estoque']);
            $avisos = [];
            $estoqueAplicado = 0;
            if ($aplicarEstoque) {
                $delta = (int)round($qtd);
                if (abs($qtd - $delta) > 0.0001) {
                    $avisos[] = 'Estoque da base é inteiro: entrada de ' . $qtd
                        . ' aplicada como ' . $delta . ' un. (custo médio usa a quantidade exata).';
                }
                if ($delta !== 0) {
                    $rEst = maposApiRequest($db, $cfg, $ctxFull, 'POST',
                        'produtos/' . $produtoId . '/estoque', ['quantidade' => $delta]);
                    if (!$rEst['ok']) {
                        return [$rEst['status'] >= 400 ? $rEst['status'] : 502,
                            ['code' => 'VALIDATION',
                             'message' => 'Entrada no estoque recusada pela base (HTTP ' . $rEst['status']
                                 . '): nada foi registrado. Tente de novo.',
                             'base_error' => $rEst['data']]];
                    }
                    $estoqueAplicado = 1;
                }
            }
            $exec("INSERT INTO `{$p}precos_produto_ext`
                   (produtos_id, custo_medio, custo_ultimo, custo_atualizado_em)
                   VALUES (?,?,?,NOW())
                   ON DUPLICATE KEY UPDATE custo_medio = VALUES(custo_medio),
                     custo_ultimo = VALUES(custo_ultimo), custo_atualizado_em = NOW()",
                [$produtoId, $medioDepois, $custoEntrada]);
            $entradaId = $exec("INSERT INTO `{$p}precos_entradas_custo`
                (uuid, produtos_id, quantidade, custo_unitario, estoque_antes, custo_medio_antes,
                 custo_medio_depois, estoque_aplicado, origem, referencia, fornecedor_id,
                 fornecedor_nome, usuarios_id, usuario_nome)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
                [$uuid !== '' ? $uuid : null, $produtoId, $qtd, $custoEntrada, $estoqueAntes,
                 $medioAntes, $medioDepois, $estoqueAplicado,
                 in_array(($body['origem'] ?? ''), ['manual', 'compras', 'ajuste'], true)
                     ? (string)$body['origem'] : 'manual',
                 mb_substr(trim((string)($body['referencia'] ?? '')), 0, 190),
                 !empty($body['fornecedor_id']) ? (int)$body['fornecedor_id'] : null,
                 mb_substr(trim((string)($body['fornecedor_nome'] ?? '')), 0, 255),
                 $usuarioId ?: null, $usuarioNome]);
            $historico($produtoId, 'custo_medio', $medioAntes, $medioDepois, 'entrada',
                'Entrada de ' . rtrim(rtrim(number_format($qtd, 3, ',', '.'), '0'), ',')
                . ' un. a R$ ' . number_format($custoEntrada, 2, ',', '.'));
            if ($config['atualizar_custo_base']) {
                $rCusto = maposApiRequest($db, $cfg, $ctxFull, 'PATCH', 'produtos/' . $produtoId,
                    ['preco_compra' => number_format($medioDepois, 2, '.', '')]);
                if (!$rCusto['ok']) {
                    $avisos[] = 'Custo médio gravado aqui, mas o preço de compra da base não '
                        . 'atualizou (HTTP ' . $rCusto['status'] . ').';
                }
            }
            // Preço do fornecedor acompanha a entrada (quando informado).
            if (!empty($body['fornecedor_id']) || trim((string)($body['fornecedor_nome'] ?? '')) !== '') {
                $exec("UPDATE `{$p}precos_fornecedores_produto`
                       SET preco_unitario = ?, ultima_compra_em = CURDATE()
                       WHERE produtos_id = ? AND (fornecedor_id = ? OR fornecedor_nome = ?)",
                    [$custoEntrada, $produtoId,
                     !empty($body['fornecedor_id']) ? (int)$body['fornecedor_id'] : -1,
                     trim((string)($body['fornecedor_nome'] ?? ''))]);
            }
            return [200, ['id' => $entradaId, 'custo_medio_antes' => round($medioAntes, 4),
                'custo_medio' => $medioDepois, 'estoque_antes' => $estoqueAntes,
                'estoque_aplicado' => (bool)$estoqueAplicado, 'avisos' => $avisos,
                'mensagem' => 'Entrada registrada: custo médio agora é R$ '
                    . number_format($medioDepois, 2, ',', '.') . '.']];
        }
        case 'precos_estoque/custo_ajustar': {
            if (!$podeCusto) return $negado('pmPrecosEstoqueCusto');
            $produtoId = (int)($body['produto_id'] ?? 0);
            $row = $buscarProduto($produtoId);
            if (!$row) return $err('Produto não encontrado nesta base.', 404);
            $novo = $num($body['custo_medio'] ?? -1);
            if ($novo < 0) return $err('Informe o novo custo médio (não pode ser negativo).');
            $antes = (float)($row['custo_medio'] ?? 0) > 0
                ? (float)$row['custo_medio'] : (float)($row['precoCompra'] ?? 0);
            $exec("INSERT INTO `{$p}precos_produto_ext`
                   (produtos_id, custo_medio, custo_atualizado_em) VALUES (?,?,NOW())
                   ON DUPLICATE KEY UPDATE custo_medio = VALUES(custo_medio),
                     custo_atualizado_em = NOW()", [$produtoId, $novo]);
            $historico($produtoId, 'custo_medio', $antes, $novo, 'ajuste',
                mb_substr(trim((string)($body['motivo'] ?? 'Ajuste manual do custo médio')), 0, 255));
            $avisos = [];
            if ($config['atualizar_custo_base']) {
                $rCusto = maposApiRequest($db, $cfg, $ctxFull, 'PATCH', 'produtos/' . $produtoId,
                    ['preco_compra' => number_format($novo, 2, '.', '')]);
                if (!$rCusto['ok']) $avisos[] = 'Preço de compra da base não atualizou (HTTP ' . $rCusto['status'] . ').';
            }
            return [200, ['custo_medio' => round($novo, 4), 'avisos' => $avisos,
                'mensagem' => 'Custo médio ajustado.']];
        }
        case 'precos_estoque/historico': {
            if (!$podeVer) return $negado('pmPrecosEstoque');
            $produtoId = (int)($query['produto_id'] ?? 0);
            $where = ''; $params = [];
            if ($produtoId > 0) { $where = 'WHERE h.produtos_id = ?'; $params[] = $produtoId; }
            $rows = $all("SELECT h.produtos_id, pr.descricao, h.campo, h.valor_anterior,
                    h.valor_novo, h.origem, h.motivo, h.usuario_nome, h.created_at
                FROM `{$p}precos_historico` h
                LEFT JOIN produtos pr ON pr.idProdutos = h.produtos_id
                {$where} ORDER BY h.id DESC LIMIT 200", $params);
            return [200, ['historico' => $rows]];
        }
        case 'precos_estoque/massa_previa': {
            if (!$podeEditar) return $negado('pmPrecosEstoqueEditar');
            $regra = is_array($body['regra'] ?? null) ? $body['regra'] : [];
            $tipo = in_array(($regra['tipo'] ?? ''), ['percentual', 'valor', 'margem', 'markup', 'fixo'], true)
                ? (string)$regra['tipo'] : 'percentual';
            $regra = ['tipo' => $tipo, 'valor' => $num($regra['valor'] ?? 0),
                'arredondar' => in_array((string)($regra['arredondar'] ?? ''),
                    ['', '0.10', '0.50', '1', '0.99', '0.90', '0.49'], true)
                    ? (string)($regra['arredondar'] ?? '') : ''];
            if ($tipo === 'margem' && $regra['valor'] >= 100) {
                return $err('Margem alvo deve ser menor que 100%.');
            }
            $escopo = is_array($body['escopo'] ?? null) ? $body['escopo'] : [];
            $tabelaId = !empty($escopo['tabela_id']) ? (int)$escopo['tabela_id'] : null;
            $categoria = trim((string)($escopo['categoria'] ?? ''));
            $busca = trim((string)($escopo['busca'] ?? ''));
            $ids = array_values(array_filter(array_map('intval', (array)($escopo['produto_ids'] ?? []))));
            $somenteComEstoque = !empty($escopo['somente_com_estoque']);
            $where = []; $params = [];
            if ($ids) {
                $where[] = 'pr.idProdutos IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
                $params = [...$params, ...$ids];
            }
            if ($categoria !== '') { $where[] = 'x.categoria = ?'; $params[] = $categoria; }
            if ($busca !== '') { $where[] = '(pr.descricao LIKE ? OR pr.codDeBarra LIKE ?)'; $params[] = '%' . $busca . '%'; $params[] = '%' . $busca . '%'; }
            if ($somenteComEstoque) $where[] = 'pr.estoque > 0';
            $sqlWhere = $where ? ' WHERE ' . implode(' AND ', $where) : '';
            $rows = $all($produtoSelect . $sqlWhere . ' ORDER BY pr.descricao LIMIT 2000', $params);
            if (!$rows) return $err('Nenhum produto no escopo escolhido: ajuste a busca/categoria e tente de novo.');
            // Com tabela, o preço atual é o item da tabela (ou o base
            // com o desconto dela) e o novo grava no item da tabela.
            $itensTabela = [];
            $descontoTabela = 0.0;
            if ($tabelaId) {
                $tabela = $one("SELECT nome, desconto_pct FROM `{$p}precos_tabelas` WHERE id = ? LIMIT 1",
                    [$tabelaId]);
                if (!$tabela) return $err('Tabela de preço não encontrada.', 404);
                $descontoTabela = (float)$tabela['desconto_pct'];
                foreach ($all("SELECT produtos_id, preco FROM `{$p}precos_tabela_itens` WHERE tabela_id = ?",
                        [$tabelaId]) as $i) {
                    $itensTabela[(int)$i['produtos_id']] = (float)$i['preco'];
                }
            }
            $uuid = mb_substr(trim((string)($body['uuid'] ?? '')), 0, 64);
            $titulo = mb_substr(trim((string)($body['titulo'] ?? '')), 0, 190)
                ?: 'Alteração em massa ' . date('d/m/Y H:i');
            $loteId = $exec("INSERT INTO `{$p}precos_lotes`
                (uuid, titulo, regra_json, escopo_json, status, motivo, criado_por, criado_por_nome)
                VALUES (?,?,?,?,?,?,?,?)",
                [$uuid !== '' ? $uuid : null, $titulo,
                 json_encode($regra, JSON_UNESCAPED_UNICODE),
                 json_encode(['tabela_id' => $tabelaId, 'categoria' => $categoria,
                     'busca' => $busca, 'produto_ids' => $ids,
                     'somente_com_estoque' => $somenteComEstoque], JSON_UNESCAPED_UNICODE),
                 'previa', mb_substr(trim((string)($body['motivo'] ?? '')), 0, 255),
                 $usuarioId ?: null, $usuarioNome]);
            $previa = []; $alterados = 0;
            foreach ($rows as $r) {
                $pr = $produtoArray($r);
                $custo = (float)($r['custo_medio'] ?? 0) > 0
                    ? (float)$r['custo_medio'] : (float)($r['precoCompra'] ?? 0);
                $atual = $tabelaId
                    ? round($itensTabela[$pr['id']] ?? $pr['preco_venda'] * (1 - $descontoTabela / 100), 2)
                    : $pr['preco_venda'];
                $novo = precosEstoquePrecoRegra($atual, $custo, $regra);
                $exec("INSERT INTO `{$p}precos_lote_itens`
                       (lote_id, produtos_id, tabela_id, descricao, preco_anterior, preco_novo, custo)
                       VALUES (?,?,?,?,?,?,?)
                       ON DUPLICATE KEY UPDATE preco_anterior = VALUES(preco_anterior),
                         preco_novo = VALUES(preco_novo), custo = VALUES(custo)",
                    [$loteId, $pr['id'], $tabelaId, $pr['descricao'], $atual, $novo, $custo]);
                if (abs($novo - $atual) >= 0.005) $alterados++;
                $mAntes = precosEstoqueMargem($atual, $custo);
                $mDepois = precosEstoqueMargem($novo, $custo);
                $previa[] = ['produto_id' => $pr['id'], 'descricao' => $pr['descricao'],
                    'codigo_barras' => $pr['codigo_barras'], 'estoque' => $pr['estoque'],
                    'preco_atual' => $atual, 'preco_novo' => $novo,
                    'diferenca' => round($novo - $atual, 2),
                    'diferenca_pct' => $atual > 0 ? round(($novo - $atual) / $atual * 100, 2) : null]
                    + ($verCusto ? ['custo' => round($custo, 4),
                        'margem_antes_pct' => $mAntes['margem_pct'],
                        'margem_depois_pct' => $mDepois['margem_pct'],
                        'abaixo_custo' => $custo > 0 && $novo < $custo] : []);
            }
            $exec("UPDATE `{$p}precos_lotes` SET total_itens = ?, total_alterados = ? WHERE id = ?",
                [count($previa), $alterados, $loteId]);
            return [200, ['lote_id' => $loteId, 'titulo' => $titulo, 'regra' => $regra,
                'tabela_id' => $tabelaId, 'total_itens' => count($previa),
                'total_alterados' => $alterados, 'previa' => $previa,
                'mensagem' => 'Prévia pronta: nada foi alterado ainda. Confira e aplique.']];
        }
        case 'precos_estoque/massa_aplicar':
        case 'precos_estoque/massa_desfazer': {
            if (!$podeAdmin) return $negado('pmPrecosEstoqueAdmin');
            $desfazer = $route === 'precos_estoque/massa_desfazer';
            $loteId = (int)($body['lote_id'] ?? 0);
            $lote = $one("SELECT * FROM `{$p}precos_lotes` WHERE id = ? LIMIT 1", [$loteId]);
            if (!$lote) return $err('Lote de alteração não encontrado.', 404);
            if (!$desfazer && $lote['status'] === 'aplicado') {
                return [200, ['lote_id' => $loteId, 'ja_aplicado' => true,
                    'mensagem' => 'Este lote já estava aplicado: nada duplicado.']];
            }
            if (!$desfazer && $lote['status'] !== 'previa') {
                return $err('Este lote está "' . $lote['status'] . '" e não pode ser aplicado. Gere uma prévia nova.');
            }
            if ($desfazer && $lote['status'] !== 'aplicado') {
                return $err('Só dá para desfazer lote aplicado (este está "' . $lote['status'] . '").');
            }
            $itens = $all("SELECT * FROM `{$p}precos_lote_itens` WHERE lote_id = ? ORDER BY id", [$loteId]);
            $aplicados = 0; $falhas = [];
            foreach ($itens as $it) {
                $alvo = $desfazer ? (float)$it['preco_anterior'] : (float)$it['preco_novo'];
                $de = $desfazer ? (float)$it['preco_novo'] : (float)$it['preco_anterior'];
                if (abs($alvo - $de) < 0.005) continue;
                if (!empty($it['tabela_id'])) {
                    $exec("INSERT INTO `{$p}precos_tabela_itens` (tabela_id, produtos_id, preco)
                           VALUES (?,?,?)
                           ON DUPLICATE KEY UPDATE preco = VALUES(preco)",
                        [(int)$it['tabela_id'], (int)$it['produtos_id'], $alvo]);
                    $aplicados++;
                } else {
                    $r = maposApiRequest($db, $cfg, $ctxFull, 'PATCH',
                        'produtos/' . (int)$it['produtos_id'],
                        ['preco_venda' => number_format($alvo, 2, '.', '')]);
                    if (!$r['ok']) {
                        $falhas[] = $it['descricao'] . ' (HTTP ' . $r['status'] . ')';
                        $exec("UPDATE `{$p}precos_lote_itens` SET erro = ? WHERE id = ?",
                            ['Base recusou: HTTP ' . $r['status'], (int)$it['id']]);
                        continue;
                    }
                    $aplicados++;
                }
                $exec("UPDATE `{$p}precos_lote_itens` SET aplicado = ?, erro = '' WHERE id = ?",
                    [$desfazer ? 0 : 1, (int)$it['id']]);
                $historico((int)$it['produtos_id'],
                    !empty($it['tabela_id']) ? 'preco_tabela' : 'preco_venda',
                    $de, $alvo, $desfazer ? 'massa_desfazer' : 'massa',
                    (string)($lote['motivo'] ?: $lote['titulo']),
                    !empty($it['tabela_id']) ? (int)$it['tabela_id'] : null, $loteId);
            }
            if ($falhas && !$desfazer) {
                return [200, ['lote_id' => $loteId, 'aplicados' => $aplicados,
                    'falhas' => $falhas,
                    'mensagem' => $aplicados . ' preço(s) aplicado(s); falhou em: '
                        . implode('; ', array_slice($falhas, 0, 5))
                        . '. O lote continua em prévia p/ tentar de novo sem duplicar os já aplicados.']];
            }
            if ($desfazer) {
                $exec("UPDATE `{$p}precos_lotes` SET status = 'desfeito', desfeito_em = NOW() WHERE id = ?",
                    [$loteId]);
                return [200, ['lote_id' => $loteId, 'aplicados' => $aplicados,
                    'mensagem' => 'Lote desfeito: ' . $aplicados . ' preço(s) voltaram ao valor anterior.']];
            }
            $exec("UPDATE `{$p}precos_lotes` SET status = 'aplicado', aplicado_por = ?,
                   aplicado_por_nome = ?, aplicado_em = NOW(), total_alterados = ? WHERE id = ?",
                [$usuarioId ?: null, $usuarioNome, $aplicados, $loteId]);
            return [200, ['lote_id' => $loteId, 'aplicados' => $aplicados,
                'mensagem' => $aplicados . ' preço(s) aplicado(s). Dá para desfazer o lote depois.']];
        }
        case 'precos_estoque/lotes': {
            if (!$podeVer) return $negado('pmPrecosEstoque');
            $rows = $all("SELECT id, titulo, regra_json, status, total_itens, total_alterados,
                    motivo, criado_por_nome, aplicado_por_nome, aplicado_em, created_at
                FROM `{$p}precos_lotes` ORDER BY id DESC LIMIT 50");
            foreach ($rows as &$r) {
                $r['id'] = (int)$r['id'];
                $r['regra'] = json_decode((string)$r['regra_json'], true) ?: [];
                unset($r['regra_json']);
            }
            unset($r);
            return [200, ['lotes' => $rows, 'usuario' => $usuarioArray()]];
        }
        case 'precos_estoque/reposicao': {
            if (!$podeVer) return $negado('pmPrecosEstoque');
            $dias = max(7, min(730, (int)($query['dias'] ?? $config['periodo_giro_dias'])));
            $cobertura = max(1, min(365, (int)($query['dias_cobertura'] ?? $config['dias_cobertura'])));
            $itens = $catalogo($dias);
            // Fornecedor principal (ou mais barato) de cada produto.
            $fornPrincipal = [];
            foreach ($all("SELECT * FROM `{$p}precos_fornecedores_produto`
                    ORDER BY principal DESC, preco_unitario, id") as $f) {
                $pid = (int)$f['produtos_id'];
                if (!isset($fornPrincipal[$pid])) $fornPrincipal[$pid] = $f;
            }
            $lista = [];
            foreach ($itens as $it) {
                $f = $fornPrincipal[$it['id']] ?? null;
                $sugerido = precosEstoqueSugestaoReposicao($it['estoque'], $it['estoque_minimo'],
                    $it['estoque_maximo'], (float)$it['vendido_periodo'], $dias, $cobertura,
                    $f ? (int)$f['pedido_minimo'] : 0);
                $precisa = $sugerido > 0 || $it['situacao'] !== 'ok';
                if (!$precisa) continue;
                $precoForn = $f ? round((float)$f['preco_unitario'], 4)
                    : (float)($it['custo_ultimo'] ?? $it['preco_custo'] ?? 0);
                $lista[] = ['produto_id' => $it['id'], 'descricao' => $it['descricao'],
                    'codigo_barras' => $it['codigo_barras'], 'foto' => $it['foto'],
                    'estoque' => $it['estoque'], 'estoque_minimo' => $it['estoque_minimo'],
                    'estoque_maximo' => $it['estoque_maximo'],
                    'vendido_periodo' => $it['vendido_periodo'],
                    'cobertura_dias' => $it['cobertura_dias'], 'abc' => $it['abc'],
                    'situacao' => $it['situacao'], 'sugerido' => $sugerido,
                    'fornecedor_id' => $f && $f['fornecedor_id'] !== null ? (int)$f['fornecedor_id'] : null,
                    'fornecedor_nome' => $f ? (string)$f['fornecedor_nome'] : '',
                    'preco_unitario' => $verCusto ? $precoForn : null,
                    'prazo_dias' => $f ? (int)$f['prazo_dias'] : 0,
                    'valor_estimado' => $verCusto ? round($sugerido * $precoForn, 2) : null];
            }
            usort($lista, fn($a, $b) => [$a['fornecedor_nome'], -$a['sugerido']]
                <=> [$b['fornecedor_nome'], -$b['sugerido']]);
            $porFornecedor = [];
            foreach ($lista as $li) {
                $nome = $li['fornecedor_nome'] !== '' ? $li['fornecedor_nome'] : 'Sem fornecedor cadastrado';
                $porFornecedor[$nome] ??= ['fornecedor' => $nome, 'itens' => 0, 'unidades' => 0, 'valor' => 0.0];
                $porFornecedor[$nome]['itens']++;
                $porFornecedor[$nome]['unidades'] += $li['sugerido'];
                $porFornecedor[$nome]['valor'] += (float)($li['valor_estimado'] ?? 0);
            }
            return [200, ['dias' => $dias, 'dias_cobertura' => $cobertura,
                'itens' => $lista, 'por_fornecedor' => array_values($porFornecedor),
                'total_itens' => count($lista),
                'valor_estimado' => $verCusto ? round(array_sum(array_map(
                    fn($li) => (float)($li['valor_estimado'] ?? 0), $lista)), 2) : null,
                'usuario' => $usuarioArray(), 'config' => $config]];
        }
        case 'precos_estoque/reposicao_salvar': {
            if (!$podeEditar) return $negado('pmPrecosEstoqueEditar');
            $itensBody = array_values(array_filter((array)($body['itens'] ?? []),
                fn($i) => is_array($i) && (int)($i['produto_id'] ?? 0) > 0
                    && (int)($i['quantidade'] ?? $i['sugerido'] ?? 0) > 0));
            if (!$itensBody) return $err('Nenhum item com quantidade para salvar na lista de reposição.');
            $uuid = mb_substr(trim((string)($body['uuid'] ?? '')), 0, 64);
            if ($uuid !== '') {
                $ja = $one("SELECT id FROM `{$p}precos_reposicoes` WHERE uuid = ? LIMIT 1", [$uuid]);
                if ($ja) return [200, ['id' => (int)$ja['id'], 'ja_existia' => true,
                    'mensagem' => 'Esta lista já estava salva, sem duplicar.']];
            }
            $titulo = mb_substr(trim((string)($body['titulo'] ?? '')), 0, 190)
                ?: 'Reposição ' . date('d/m/Y H:i');
            $id = $exec("INSERT INTO `{$p}precos_reposicoes`
                (uuid, titulo, status, criado_por, criado_por_nome) VALUES (?,?,?,?,?)",
                [$uuid !== '' ? $uuid : null, $titulo, 'aberta', $usuarioId ?: null, $usuarioNome]);
            $valor = 0.0;
            foreach ($itensBody as $i) {
                $qtd = (int)($i['quantidade'] ?? $i['sugerido']);
                $preco = max(0, $num($i['preco_unitario'] ?? 0));
                $valor += $qtd * $preco;
                $exec("INSERT INTO `{$p}precos_reposicao_itens`
                    (reposicao_id, produtos_id, descricao, estoque, estoque_minimo, sugerido,
                     quantidade, fornecedor_id, fornecedor_nome, preco_unitario, prazo_dias)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?)",
                    [$id, (int)$i['produto_id'],
                     mb_substr(trim((string)($i['descricao'] ?? '')), 0, 190),
                     (int)($i['estoque'] ?? 0), (int)($i['estoque_minimo'] ?? 0),
                     (int)($i['sugerido'] ?? $qtd), $qtd,
                     !empty($i['fornecedor_id']) ? (int)$i['fornecedor_id'] : null,
                     mb_substr(trim((string)($i['fornecedor_nome'] ?? '')), 0, 255),
                     $preco, max(0, (int)($i['prazo_dias'] ?? 0))]);
            }
            $exec("UPDATE `{$p}precos_reposicoes` SET total_itens = ?, valor_estimado = ? WHERE id = ?",
                [count($itensBody), round($valor, 2), $id]);
            return [200, ['id' => $id, 'total_itens' => count($itensBody),
                'valor_estimado' => round($valor, 2),
                'mensagem' => 'Lista de reposição salva. Exporte ou lance a compra por fornecedor.']];
        }
        case 'precos_estoque/reposicoes': {
            if (!$podeVer) return $negado('pmPrecosEstoque');
            $listas = [];
            foreach ($all("SELECT * FROM `{$p}precos_reposicoes` ORDER BY id DESC LIMIT 30") as $r) {
                $itensLista = $all("SELECT produtos_id, descricao, estoque, sugerido, quantidade,
                        fornecedor_id, fornecedor_nome, preco_unitario, prazo_dias
                    FROM `{$p}precos_reposicao_itens` WHERE reposicao_id = ? ORDER BY fornecedor_nome, descricao",
                    [(int)$r['id']]);
                $listas[] = ['id' => (int)$r['id'], 'titulo' => (string)$r['titulo'],
                    'status' => (string)$r['status'], 'total_itens' => (int)$r['total_itens'],
                    'valor_estimado' => round((float)$r['valor_estimado'], 2),
                    'criado_por_nome' => (string)$r['criado_por_nome'],
                    'created_at' => $r['created_at'], 'itens' => $itensLista];
            }
            return [200, ['reposicoes' => $listas, 'usuario' => $usuarioArray()]];
        }
        case 'precos_estoque/reposicao_status': {
            if (!$podeEditar) return $negado('pmPrecosEstoqueEditar');
            $status = in_array(($body['status'] ?? ''), ['aberta', 'comprada', 'cancelada'], true)
                ? (string)$body['status'] : '';
            if ($status === '') return $err('Status inválido: use aberta, comprada ou cancelada.');
            $exec("UPDATE `{$p}precos_reposicoes` SET status = ? WHERE id = ?",
                [$status, (int)($body['id'] ?? 0)]);
            return [200, ['mensagem' => 'Lista marcada como ' . $status . '.']];
        }
        case 'precos_estoque/relatorios': {
            if (!$podeAdmin) return $negado('pmPrecosEstoqueAdmin');
            $dias = max(7, min(730, (int)($query['dias'] ?? $config['periodo_giro_dias'])));
            $itens = $catalogo($dias);
            $abc = ['A' => [], 'B' => [], 'C' => []];
            foreach ($itens as $it) $abc[$it['abc']][] = $it;
            $parados = array_values(array_filter($itens, fn($it) => $it['parado']));
            usort($parados, fn($a, $b) => ((float)($b['valor_estoque_custo'] ?? 0))
                <=> ((float)($a['valor_estoque_custo'] ?? 0)));
            $giro = $itens;
            usort($giro, fn($a, $b) => $b['vendido_periodo'] <=> $a['vendido_periodo']);
            $margens = array_values(array_filter($itens, fn($it) => isset($it['margem_pct'])));
            usort($margens, fn($a, $b) => ((float)($a['margem_pct'] ?? 0)) <=> ((float)($b['margem_pct'] ?? 0)));
            $porTabela = [];
            foreach ($all("SELECT t.nome, t.tipo, COUNT(i.id) AS itens,
                    COALESCE(AVG(i.preco),0) AS preco_medio
                FROM `{$p}precos_tabelas` t
                LEFT JOIN `{$p}precos_tabela_itens` i ON i.tabela_id = t.id
                GROUP BY t.id, t.nome, t.tipo ORDER BY t.nome") as $t) {
                $porTabela[] = ['tabela' => (string)$t['nome'], 'tipo' => (string)$t['tipo'],
                    'itens' => (int)$t['itens'], 'preco_medio' => round((float)$t['preco_medio'], 2)];
            }
            $resumoItem = fn(array $it): array => ['produto_id' => $it['id'],
                'descricao' => $it['descricao'], 'estoque' => $it['estoque'],
                'preco_venda' => $it['preco_venda'],
                'custo_medio' => $it['custo_medio'] ?? null,
                'margem_pct' => $it['margem_pct'] ?? null, 'lucro' => $it['lucro'] ?? null,
                'vendido_periodo' => $it['vendido_periodo'],
                'receita_periodo' => $it['receita_periodo'], 'abc' => $it['abc'],
                'participacao_pct' => $it['participacao_pct'],
                'cobertura_dias' => $it['cobertura_dias'],
                'ultima_venda' => $it['ultima_venda'], 'dias_sem_venda' => $it['dias_sem_venda'],
                'valor_estoque_custo' => $it['valor_estoque_custo'] ?? null];
            return [200, ['dias' => $dias, 'config' => $config, 'usuario' => $usuarioArray(),
                'abc' => ['A' => array_map($resumoItem, array_slice($abc['A'], 0, 100)),
                    'B' => array_map($resumoItem, array_slice($abc['B'], 0, 100)),
                    'C' => array_map($resumoItem, array_slice($abc['C'], 0, 100)),
                    'totais' => ['A' => count($abc['A']), 'B' => count($abc['B']), 'C' => count($abc['C'])]],
                'parados' => array_map($resumoItem, array_slice($parados, 0, 100)),
                'giro_top' => array_map($resumoItem, array_slice($giro, 0, 30)),
                'margem_menor' => array_map($resumoItem, array_slice($margens, 0, 30)),
                'por_tabela' => $porTabela,
                'valor_estoque_custo' => $verCusto ? round(array_sum(array_map(
                    fn($it) => (float)($it['valor_estoque_custo'] ?? 0), $itens)), 2) : null,
                'valor_estoque_venda' => round(array_sum(array_map(
                    fn($it) => $it['valor_estoque_venda'], $itens)), 2)]];
        }
        case 'precos_estoque/exportar': {
            if (!$podeExportar) return $negado('pmPrecosEstoqueExportar');
            $formato = strtolower(trim((string)($query['formato'] ?? 'csv')));
            if (!in_array($formato, ['csv', 'xls'], true)) return $err('Formato inválido: use csv ou xls.');
            $tipo = trim((string)($query['tipo'] ?? 'estoque'));
            $dias = max(7, min(730, (int)($query['dias'] ?? $config['periodo_giro_dias'])));
            $hoje = date('Y-m-d');
            if ($tipo === 'historico') {
                $rows = $all("SELECT h.created_at, pr.descricao, h.campo, h.valor_anterior,
                        h.valor_novo, h.origem, h.motivo, h.usuario_nome
                    FROM `{$p}precos_historico` h
                    LEFT JOIN produtos pr ON pr.idProdutos = h.produtos_id
                    ORDER BY h.id DESC LIMIT 5000");
                $arquivo = $exportarArquivo('precos-historico-' . $hoje,
                    ['Data', 'Produto', 'Campo', 'Antes', 'Depois', 'Origem', 'Motivo', 'Quem'],
                    array_map(fn($r) => [$r['created_at'], $r['descricao'], $r['campo'],
                        $r['valor_anterior'] === null ? '' : (float)$r['valor_anterior'],
                        $r['valor_novo'] === null ? '' : (float)$r['valor_novo'],
                        $r['origem'], $r['motivo'], $r['usuario_nome']], $rows), $formato);
            } elseif ($tipo === 'tabelas') {
                $rows = $all("SELECT t.nome, t.tipo, pr.descricao, pr.codDeBarra, i.preco,
                        i.preco_promocional, pr.precoVenda
                    FROM `{$p}precos_tabela_itens` i
                    JOIN `{$p}precos_tabelas` t ON t.id = i.tabela_id
                    JOIN produtos pr ON pr.idProdutos = i.produtos_id
                    ORDER BY t.nome, pr.descricao LIMIT 5000");
                $arquivo = $exportarArquivo('precos-tabelas-' . $hoje,
                    ['Tabela', 'Tipo', 'Produto', 'EAN', 'Preço tabela', 'Promocional', 'Preço base'],
                    array_map(fn($r) => [$r['nome'], $r['tipo'], $r['descricao'], $r['codDeBarra'],
                        (float)$r['preco'],
                        $r['preco_promocional'] === null ? '' : (float)$r['preco_promocional'],
                        (float)$r['precoVenda']], $rows), $formato);
            } elseif ($tipo === 'reposicao') {
                $cobertura = max(1, min(365, (int)($query['dias_cobertura'] ?? $config['dias_cobertura'])));
                $itens = $catalogo($dias);
                $fornPrincipal = [];
                foreach ($all("SELECT * FROM `{$p}precos_fornecedores_produto`
                        ORDER BY principal DESC, preco_unitario, id") as $f) {
                    if (!isset($fornPrincipal[(int)$f['produtos_id']])) {
                        $fornPrincipal[(int)$f['produtos_id']] = $f;
                    }
                }
                $linhas = [];
                foreach ($itens as $it) {
                    $f = $fornPrincipal[$it['id']] ?? null;
                    $sugerido = precosEstoqueSugestaoReposicao($it['estoque'], $it['estoque_minimo'],
                        $it['estoque_maximo'], (float)$it['vendido_periodo'], $dias, $cobertura,
                        $f ? (int)$f['pedido_minimo'] : 0);
                    if ($sugerido <= 0 && $it['situacao'] === 'ok') continue;
                    $precoForn = $f ? (float)$f['preco_unitario'] : (float)($it['custo_ultimo'] ?? 0);
                    $linhas[] = [$f ? (string)$f['fornecedor_nome'] : 'Sem fornecedor',
                        $it['descricao'], $it['codigo_barras'], $it['estoque'],
                        $it['estoque_minimo'], $it['vendido_periodo'], $sugerido,
                        round($precoForn, 4), round($sugerido * $precoForn, 2),
                        $f ? (int)$f['prazo_dias'] : 0];
                }
                $arquivo = $exportarArquivo('precos-reposicao-' . $hoje,
                    ['Fornecedor', 'Produto', 'EAN', 'Estoque', 'Mínimo', 'Vendido período',
                     'Sugerido', 'Preço fornecedor', 'Valor estimado', 'Prazo (dias)'],
                    $linhas, $formato);
            } else {
                $itens = $catalogo($dias);
                if ($tipo === 'abc') {
                    $arquivo = $exportarArquivo('precos-curva-abc-' . $hoje,
                        ['Curva', 'Produto', 'EAN', 'Estoque', 'Vendido período', 'Receita período',
                         'Participação %', 'Acumulado %', 'Preço venda', 'Custo médio', 'Margem %'],
                        array_map(fn($it) => [$it['abc'], $it['descricao'], $it['codigo_barras'],
                            $it['estoque'], $it['vendido_periodo'], $it['receita_periodo'],
                            $it['participacao_pct'], $it['acumulado_pct'], $it['preco_venda'],
                            $it['custo_medio'] ?? '', $it['margem_pct'] ?? ''], $itens), $formato);
                } elseif ($tipo === 'parados') {
                    $parados = array_values(array_filter($itens, fn($it) => $it['parado']));
                    $arquivo = $exportarArquivo('precos-parados-' . $hoje,
                        ['Produto', 'EAN', 'Estoque', 'Última venda', 'Dias sem venda',
                         'Custo médio', 'Valor parado', 'Preço venda'],
                        array_map(fn($it) => [$it['descricao'], $it['codigo_barras'], $it['estoque'],
                            $it['ultima_venda'] ?? 'nunca', $it['dias_sem_venda'] ?? '',
                            $it['custo_medio'] ?? '', $it['valor_estoque_custo'] ?? '',
                            $it['preco_venda']], $parados), $formato);
                } else {
                    $arquivo = $exportarArquivo('precos-estoque-' . $hoje,
                        ['Produto', 'EAN', 'Categoria', 'Marca', 'Localização', 'Unidade', 'Estoque',
                         'Mínimo', 'Máximo', 'Preço venda', 'Custo médio', 'Último custo',
                         'Margem %', 'Lucro un.', 'Valor estoque (custo)', 'Valor estoque (venda)',
                         'Vendido período', 'Curva ABC', 'Última venda'],
                        array_map(fn($it) => [$it['descricao'], $it['codigo_barras'], $it['categoria'],
                            $it['marca'], $it['localizacao'], $it['unidade'], $it['estoque'],
                            $it['estoque_minimo'], $it['estoque_maximo'], $it['preco_venda'],
                            $it['custo_medio'] ?? '', $it['custo_ultimo'] ?? '',
                            $it['margem_pct'] ?? '', $it['lucro'] ?? '',
                            $it['valor_estoque_custo'] ?? '', $it['valor_estoque_venda'],
                            $it['vendido_periodo'], $it['abc'], $it['ultima_venda'] ?? ''],
                            $itens), $formato);
                }
            }
            return [200, ['arquivo' => $arquivo]];
        }
        }
    } catch (Throwable $e) {
        error_log('[precos-estoque] ' . get_class($e) . ' ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine());
        return [500, ['code' => 'INTERNAL', 'message' => 'Erro tratado no Painel ao processar Preços e Estoque. Tente de novo; se repetir, confira o log do Painel.']];
    } finally {
        $conn->close();
    }
    return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de Preços e Estoque não encontrada.']];
}
