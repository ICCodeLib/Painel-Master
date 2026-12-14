<?php
/**
 * Funções extras em OS/Vendas + nova OS do histórico (1.8.7m).
 *
 * Hub único (botão "Funções extras" nas listas e fichas de OS e
 * Vendas, via módulo Orçamentos) reunindo: orçamentos novos,
 * importar pedido/troca (conversão existente de Pedidos, sem
 * duplicar) e gerar nova OS a partir de uma OS do histórico do
 * cliente — nova OS com cliente/equipamento/defeito adiantados,
 * sem copiar valores, itens, pagamento nem datas da antiga
 * (melhor que reabrir a antiga).
 *
 * Rotas funcoes/*: só módulo Orçamentos (gate de slug); permissão
 * reconferida na base a cada ação.
 */

function funcoesExtrasPermissoes($conn, int $usuarioId, bool $admin): array {
    $tem = fn(string $codigo): bool => $admin
        || ($conn && function_exists('inventarioUsuarioTemPermissao')
            && inventarioUsuarioTemPermissao($conn, $usuarioId, $codigo));
    return [
        'orcamentos' => $tem('pmOrcamentos') || $tem('pmSite'),
        'pedidos' => $tem('pmPedidosConverter') || $tem('pmPedidos'),
        'nova_os' => $tem('pmOrcamentos') || $tem('pmPedidos')
            || $tem('pmPedidosCriar'),
        // Terceirizado na OS: operar é financeiro/faturar/admin
        // (pagar continua só financeiro, reconferido no Faturamento).
        'terceirizado_os' => $tem('pmFaturamentoFinanceiro')
            || $tem('pmFaturamentoFaturar'),
        // Coleta: quem opera Entregas (reconferido lá ao criar).
        'coleta' => $tem('pmEntregas') || $tem('pmEntregasAdmin'),
    ];
}

/** Colunas reais da tabela os (nomes variam entre versões da base). */
function funcoesOsColunas($conn): array {
    $cols = function_exists('equipColunas') ? equipColunas($conn, 'os') : [];
    $pegar = function (array $nomes) use ($cols): ?string {
        foreach ($nomes as $nome) {
            if (isset($cols[strtolower($nome)])) return $cols[strtolower($nome)];
        }
        return null;
    };
    return [
        'id' => $pegar(['idOs', 'id']),
        'cliente' => $pegar(['clientes_id', 'idClientes', 'cliente_id']),
        'descricao' => $pegar(['descricaoProduto', 'descricao_produto', 'descricao']),
        'defeito' => $pegar(['defeito']),
        'observacoes' => $pegar(['observacoes']),
        'status' => $pegar(['status']),
        'data' => $pegar(['dataInicial', 'data_inicial', 'created_at', 'data']),
        'tecnico' => $pegar(['usuarios_id', 'tecnico_id', 'idUsuarios']),
    ];
}

function moduleApiFuncoesExtras(LocalDbAdapter $db, array $cfg, array $ctx,
    string $route, string $method, array $body, array $query): ?array {
    if (!str_starts_with($route, 'funcoes/')) return null;
    $slug = (string)($ctx['module_slug'] ?? '');
    if ($slug !== '' && $slug !== 'mapos-orcamentos') {
        return [403, ['code' => 'FORBIDDEN',
            'message' => 'Rotas funcoes/* são do módulo Orçamentos.']];
    }
    $metodos = ['funcoes/contexto' => ['GET'], 'funcoes/clientes' => ['GET'],
        'funcoes/historico_os' => ['GET'], 'funcoes/nova_os_historico' => ['POST'],
        'funcoes/importar_pedido' => ['POST'],
        // Delegações: terceirizado na OS -> Faturamento; coleta ->
        // Entregas (modalidade=coleta em entregas/criar).
        'funcoes/os_terceirizados' => ['GET'],
        'funcoes/os_terceirizado_salvar' => ['POST'],
        'funcoes/os_terceirizado_status' => ['POST'],
        'funcoes/coleta_solicitar' => ['POST']];
    if (!isset($metodos[$route])) {
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de funções extras não encontrada.']];
    }
    if (!in_array($method, $metodos[$route], true)) {
        return [405, ['code' => 'METHOD_NOT_ALLOWED',
            'message' => 'Use ' . implode(' ou ', $metodos[$route]) . ' nesta rota.']];
    }
    $instId = (int)($ctx['installation_id'] ?? 0);
    $inst = frenteCDbOne($db, 'SELECT * FROM ext_installations WHERE id = ? LIMIT 1',
        'i', [$instId]);
    if (!$inst) return [502, ['code' => 'BASE_UNREACHABLE', 'message' => 'Base não encontrada.']];
    $ctxFull = array_merge($ctx, $inst);
    $usuarioId = (int)($body['usuario_id'] ?? $query['usuario_id'] ?? 0);
    $admin = !empty($body['usuario_admin']) || !empty($query['usuario_admin'])
        || $usuarioId === 1;
    $conn = function_exists('baseDbConnection') ? baseDbConnection($inst) : null;
    $perms = funcoesExtrasPermissoes($conn, $usuarioId, $admin);
    $err = fn(string $msg, int $status = 422): array =>
        [$status, ['code' => 'VALIDATION', 'message' => $msg]];
    try {
        if ($route === 'funcoes/contexto') {
            $novos = 0;
            try {
                ensureSiteSchema($db);
                $row = frenteCDbOne($db,
                    'SELECT COUNT(*) AS n FROM ext_site_orcamentos'
                    . " WHERE installation_id = ? AND status = 'novo'", 'i', [$instId]);
                $novos = (int)($row['n'] ?? 0);
            } catch (Throwable $e) { /* sem orçamentos ainda */ }
            $pedidosAbertos = [];
            if ($conn && $perms['pedidos']) {
                try {
                    $p = sanitizeMaposTablePrefix(getMaposTablePrefix($db));
                    $clienteId = (int)($query['cliente_id'] ?? 0);
                    $where = "status NOT IN ('Cancelado','Faturado')"
                        . " AND tipo NOT IN ('estoque','troca_fornecedor')"
                        . ' AND convertido_em IS NULL';
                    $params = [];
                    if ($clienteId > 0) { $where .= ' AND clientes_id = ?'; $params[] = $clienteId; }
                    $pedidosAbertos = pdvDbAll($conn,
                        "SELECT id, codigo, tipo, status, clientes_id, valor_liquido"
                        . " FROM `{$p}pedidos` WHERE {$where} ORDER BY id DESC LIMIT 30",
                        $params);
                    foreach ($pedidosAbertos as &$ped) {
                        $ped['id'] = (int)$ped['id'];
                        $ped['valor_liquido'] = (float)$ped['valor_liquido'];
                    }
                    unset($ped);
                } catch (Throwable $e) { $pedidosAbertos = []; }
            }
            $moduloAtivo = fn(string $slug): bool =>
                function_exists('pmModuloAtivoNaBase')
                && pmModuloAtivoNaBase($db, $instId, $slug);
            return [200, ['permissoes' => $perms,
                'orcamentos_novos' => $novos,
                'pedidos_abertos' => $pedidosAbertos,
                'pedidos_disponivel' => $moduloAtivo('mapos-pedidos-trocas'),
                'faturamento_disponivel' => $moduloAtivo('mapos-faturamento'),
                'entregas_disponivel' => $moduloAtivo('mapos-entregas')
                    || $moduloAtivo('mapos-entregas-delivery')
                    || $moduloAtivo('mapos-delivery')]];
        }
        if ($route === 'funcoes/clientes') {
            if (!$perms['nova_os']) return $err('Sem permissão para gerar OS do histórico.', 403);
            $busca = trim((string)($query['busca'] ?? ''));
            if (mb_strlen($busca) < 2) return [200, ['clientes' => []]];
            $r = maposApiRequest($db, $cfg, $ctxFull, 'GET',
                'clientes?pagina=1&por_pagina=20&busca=' . urlencode($busca));
            if (!$r['ok']) return [502, ['code' => 'MAPOS_API_ERROR',
                'message' => 'Falha ao buscar clientes na base (HTTP ' . $r['status'] . ').']];
            $lista = [];
            foreach ((array)($r['data']['data'] ?? []) as $c) {
                $lista[] = ['id' => (int)($c['id'] ?? 0),
                    'nome' => (string)($c['nome'] ?? ''),
                    'telefone' => (string)($c['celular'] ?? $c['telefone'] ?? '')];
            }
            return [200, ['clientes' => $lista]];
        }
        if ($route === 'funcoes/historico_os') {
            if (!$perms['nova_os']) return $err('Sem permissão para gerar OS do histórico.', 403);
            if (!$conn) return [502, ['code' => 'BASE_DB_UNREACHABLE',
                'message' => 'Banco da base inacessível ao Painel no momento.']];
            $clienteId = (int)($query['cliente_id'] ?? 0);
            if (!$clienteId) return $err('Informe o cliente.');
            $cols = funcoesOsColunas($conn);
            if (!$cols['id'] || !$cols['cliente']) {
                return [502, ['code' => 'BASE_SCHEMA',
                    'message' => 'Tabela de OS não reconhecida nesta base.']];
            }
            $sel = [$cols['id'] . ' AS id'];
            foreach (['descricao', 'defeito', 'status', 'data'] as $k) {
                $sel[] = $cols[$k] ? $cols[$k] . ' AS ' . $k : "'' AS " . $k;
            }
            $rows = pdvDbAll($conn,
                'SELECT ' . implode(', ', $sel) . ' FROM os WHERE '
                . $cols['cliente'] . ' = ? ORDER BY ' . $cols['id'] . ' DESC LIMIT 30',
                [$clienteId]);
            foreach ($rows as &$row) $row['id'] = (int)$row['id'];
            unset($row);
            return [200, ['os' => $rows, 'cliente_id' => $clienteId]];
        }
        if ($route === 'funcoes/nova_os_historico') {
            if (!$perms['nova_os']) return $err('Sem permissão para gerar OS do histórico.', 403);
            if (!$conn) return [502, ['code' => 'BASE_DB_UNREACHABLE',
                'message' => 'Banco da base inacessível ao Painel no momento.']];
            $origemId = (int)($body['os_origem_id'] ?? 0);
            if (!$origemId) return $err('Escolha a OS do histórico.');
            $cols = funcoesOsColunas($conn);
            if (!$cols['id'] || !$cols['cliente']) {
                return [502, ['code' => 'BASE_SCHEMA',
                    'message' => 'Tabela de OS não reconhecida nesta base.']];
            }
            $sel = [$cols['id'] . ' AS id', $cols['cliente'] . ' AS cliente_id'];
            foreach (['descricao', 'defeito', 'observacoes', 'tecnico'] as $k) {
                $sel[] = $cols[$k] ? $cols[$k] . ' AS ' . $k : "'' AS " . $k;
            }
            $origem = pdvDbOne($conn,
                'SELECT ' . implode(', ', $sel) . ' FROM os WHERE '
                . $cols['id'] . ' = ? LIMIT 1', [$origemId]);
            if (!$origem || empty($origem['cliente_id'])) {
                return [404, ['code' => 'NOT_FOUND', 'message' => 'OS do histórico não encontrada.']];
            }
            // Idempotência: clique duplo/retry em 2 min devolve a OS
            // já criada desta origem (marcador nas observações).
            $marcador = '[Painel Master] Nova OS a partir da OS #' . $origemId . ' do histórico';
            if ($cols['observacoes']) {
                $recente = pdvDbOne($conn,
                    'SELECT ' . $cols['id'] . ' AS id FROM os WHERE '
                    . $cols['observacoes'] . ' LIKE ?'
                    . ($cols['data'] ? ' AND ' . $cols['data']
                        . ' >= DATE_SUB(NOW(), INTERVAL 2 MINUTE)' : '')
                    . ' ORDER BY ' . $cols['id'] . ' DESC LIMIT 1',
                    ['%' . $marcador . '%']);
                if ($recente) {
                    return [200, ['os_id' => (int)$recente['id'],
                        'ja_existia' => true,
                        'mensagem' => 'OS #' . (int)$recente['id']
                            . ' já tinha sido gerada desta origem (não duplicou).']];
                }
            }
            // Adiantado: cliente, equipamento/descrição e defeito.
            // Nunca: valores, itens/serviços, pagamento, datas antigas.
            $corpo = ['cliente_id' => (int)$origem['cliente_id'],
                'data_final' => date('Y-m-d', strtotime('+7 days')),
                'descricao_produto' => mb_substr(trim((string)($origem['descricao'] ?? ''))
                    ?: 'Equipamento da OS #' . $origemId, 0, 200),
                'observacoes' => $marcador . '. Conferir defeito, valores e prazo na abertura.'];
            $defeito = trim((string)($origem['defeito'] ?? ''));
            if ($defeito !== '') $corpo['defeito'] = mb_substr($defeito, 0, 20000);
            $tecnico = (int)($origem['tecnico'] ?? 0) ?: $usuarioId;
            if ($tecnico > 0) $corpo['tecnico_id'] = $tecnico;
            $r = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'os', $corpo);
            $novaId = (int)($r['data']['data']['id'] ?? 0);
            if (!$r['ok'] || !$novaId) {
                return [502, ['code' => 'MAPOS_API_ERROR',
                    'message' => 'A base recusou a nova OS (HTTP ' . $r['status'] . ').']];
            }
            return [201, ['os_id' => $novaId, 'os_origem_id' => $origemId,
                'mensagem' => 'Nova OS #' . $novaId . ' criada a partir da OS #'
                    . $origemId . ' (sem valores/itens da antiga).']];
        }
        if ($route === 'funcoes/importar_pedido') {
            if (!$perms['pedidos']) return $err('Sem permissão para importar pedido/troca (pmPedidosConverter).', 403);
            $pedidoId = (int)($body['pedido_id'] ?? 0);
            $destTipo = ($body['destino_tipo'] ?? '') === 'os' ? 'os' : 'venda';
            $destId = (int)($body['destino_id'] ?? 0);
            if (!$pedidoId) return $err('Escolha o pedido/troca.');
            // Reaproveita a conversão única de Pedidos: com destino,
            // importa nesta OS/venda; sem destino, cria nova.
            $rotaPedidos = $destId > 0 ? 'pedidos/importar_para'
                : ($destTipo === 'os' ? 'pedidos/converter_os' : 'pedidos/converter_venda');
            $corpo = array_merge($body, ['pedido_id' => $pedidoId,
                'destino_tipo' => $destTipo, 'destino_id' => $destId]);
            return moduleApiPedidosBancada($db, $cfg, $ctx, $rotaPedidos,
                'POST', $corpo, $query);
        }
        if (str_starts_with($route, 'funcoes/os_terceirizado')) {
            if (!$perms['terceirizado_os']) {
                return $err('Sem permissão para terceirizado na OS (pmFaturamentoFaturar ou financeiro).', 403);
            }
            if (!function_exists('pmModuloAtivoNaBase')
                    || !pmModuloAtivoNaBase($db, $instId, 'mapos-faturamento')) {
                return [403, ['code' => 'FORBIDDEN',
                    'message' => 'Módulo Faturamento não está ativo nesta base: terceirizado na OS precisa dele.']];
            }
            // Backend único no Faturamento (slug dele no gate);
            // permissão e regras são reconferidas lá.
            $rotaFat = ['funcoes/os_terceirizados' => 'faturamento/os_terceirizados',
                'funcoes/os_terceirizado_salvar' => 'faturamento/os_terceirizado_salvar',
                'funcoes/os_terceirizado_status' => 'faturamento/os_terceirizado_status'][$route];
            $ctxFat = array_merge($ctx, ['module_slug' => 'mapos-faturamento']);
            return moduleApiFaturamento($db, $cfg, $ctxFat, $rotaFat,
                $method, $body, $query)
                ?? [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de terceirizado na OS não encontrada.']];
        }
        if ($route === 'funcoes/coleta_solicitar') {
            if (!$perms['coleta']) {
                return $err('Sem permissão para solicitar coleta (pmEntregas).', 403);
            }
            $entregasAtivo = function_exists('pmModuloAtivoNaBase') && (
                pmModuloAtivoNaBase($db, $instId, 'mapos-entregas')
                || pmModuloAtivoNaBase($db, $instId, 'mapos-entregas-delivery')
                || pmModuloAtivoNaBase($db, $instId, 'mapos-delivery'));
            if (!$entregasAtivo) {
                return [403, ['code' => 'FORBIDDEN',
                    'message' => 'Módulo Entregas e Delivery não está ativo nesta base: coleta precisa dele.']];
            }
            // Contrato da coleta (backend em Entregas): modalidade
            // forçada aqui; origem_tipo os|venda|avulsa + origem_id,
            // coleta_destino_tipo loja|fornecedor + nome/endereço do
            // destino, cliente_nome/telefone e endereco/numero/
            // bairro/cidade/cep do local de coleta, itens_resumo,
            // observacoes, entregador_id opcional e uuid idempotente
            // vão como vieram.
            $corpo = array_merge($body, ['modalidade' => 'coleta']);
            $ctxEnt = array_merge($ctx, ['module_slug' => 'mapos-entregas']);
            return moduleApiEntregas($db, $cfg, $ctxEnt, 'entregas/criar',
                'POST', $corpo, $query)
                ?? [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de coleta não encontrada.']];
        }
    } finally {
        if ($conn && method_exists($conn, 'close')) $conn->close();
    }
    return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de funções extras não encontrada.']];
}
