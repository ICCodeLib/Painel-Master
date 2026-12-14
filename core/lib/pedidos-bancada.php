<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: pedidos-bancada
 * Pedidos/Insumos & Trocas + Bancada (schema, conversão, crédito de troca, anexos de OS, API).
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */


/** Garante tabelas/colunas próprias de Pedidos e Bancada na base. */
function ensurePedidosBancadaSchema(mysqli|PmBaseDb $conn, string $prefix = 'app_'): void {
    $p = sanitizeMaposTablePrefix($prefix);
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}pedidos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `codigo` VARCHAR(32) NOT NULL,
      `tipo` VARCHAR(32) NOT NULL DEFAULT 'cliente', `status` VARCHAR(32) NOT NULL DEFAULT 'Aberto',
      `clientes_id` INT NULL, `usuarios_id` INT NULL, `origem_tipo` VARCHAR(20) NULL, `origem_id` INT NULL,
      `destino_tipo` VARCHAR(20) NULL, `destino_id` INT NULL,
      `valor_bruto` DECIMAL(10,2) NOT NULL DEFAULT 0, `valor_abatido` DECIMAL(10,2) NOT NULL DEFAULT 0,
      `valor_liquido` DECIMAL(10,2) NOT NULL DEFAULT 0, `observacoes` TEXT NULL,
      `aprovado_por` INT NULL, `aprovado_em` DATETIME NULL, `faturado_em` DATETIME NULL,
      `convertido_em` DATETIME NULL, `convertido_por` INT NULL, `conversao_pendencia` TEXT NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_pedidos_status` (`status`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}pedidos_itens` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `pedido_id` INT UNSIGNED NOT NULL,
      `produtos_id` INT NULL, `categoria_item` VARCHAR(24) NOT NULL DEFAULT 'produto',
      `descricao` VARCHAR(180) NOT NULL, `quantidade` DECIMAL(10,2) NOT NULL DEFAULT 1,
      `preco_custo` DECIMAL(10,2) NOT NULL DEFAULT 0, `preco_unitario` DECIMAL(10,2) NOT NULL DEFAULT 0,
      `subtotal` DECIMAL(10,2) NOT NULL DEFAULT 0, `lancado_em` DATETIME NULL,
      `lancado_destino_tipo` VARCHAR(20) NULL, `lancado_destino_id` INT NULL, PRIMARY KEY (`id`), KEY `idx_itens_pedido` (`pedido_id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}pedidos_trocas` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `pedido_id` INT UNSIGNED NULL, `clientes_id` INT NULL,
      `tipo` VARCHAR(24) NOT NULL DEFAULT 'cliente', `origem_tipo` VARCHAR(20) NOT NULL DEFAULT 'venda',
      `origem_id` INT NOT NULL DEFAULT 0, `destino_tipo` VARCHAR(20) NULL, `destino_id` INT NULL,
      `item_devolvido` VARCHAR(200) NOT NULL, `produtos_id` INT NULL,
      `retornar_estoque` TINYINT(1) NOT NULL DEFAULT 0, `estoque_retornado` TINYINT(1) NOT NULL DEFAULT 0,
      `valor_pago_origem` DECIMAL(10,2) NOT NULL DEFAULT 0, `valor_credito` DECIMAL(10,2) NOT NULL DEFAULT 0,
      `status` VARCHAR(24) NOT NULL DEFAULT 'disponivel', `observacoes` TEXT NULL, `usuarios_id` INT NULL,
      `confirmada_por` INT NULL, `confirmada_em` DATETIME NULL, `faturado_em` DATETIME NULL,
      `venda_origem_id` INT NULL, `quantidade` DECIMAL(10,2) NOT NULL DEFAULT 1,
      `credito_destino` VARCHAR(20) NOT NULL DEFAULT 'conversao',
      `crediario_mov_id` INT UNSIGNED NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, `applied_at` DATETIME NULL,
      PRIMARY KEY (`id`), KEY `idx_trocas_status` (`status`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}bancada_os_importadas` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `os_id` INT NOT NULL, `usuarios_id` INT NOT NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_bancada_os_usuario` (`os_id`,`usuarios_id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Essenciais 2026-12-12: sessões de bancada (cronômetro gravado),
    // histórico de laudo, fila/prioridade da OS, foto do item devolvido
    // e histórico de ações do pedido (editar/cancelar/receber).
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}bancada_sessoes` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `os_id` INT NOT NULL,
      `usuarios_id` INT NOT NULL, `iniciada_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `finalizada_em` DATETIME NULL, `segundos` INT UNSIGNED NULL,
      `checklist_saida` TEXT NULL, `status_os_destino` VARCHAR(64) NULL,
      PRIMARY KEY (`id`), KEY `idx_bancada_sessoes_os` (`os_id`),
      KEY `idx_bancada_sessoes_usuario` (`usuarios_id`,`finalizada_em`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}bancada_laudo_historico` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `os_id` INT NOT NULL,
      `usuarios_id` INT NULL, `usuario_nome` VARCHAR(120) NULL,
      `laudo` MEDIUMTEXT NOT NULL, `origem` VARCHAR(24) NOT NULL DEFAULT 'manual',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_bancada_laudo_os` (`os_id`,`id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}bancada_fila` (
      `os_id` INT NOT NULL, `prioridade` VARCHAR(12) NOT NULL DEFAULT 'normal',
      `prazo` DATE NULL, `responsavel_id` INT NULL,
      `atualizado_por` INT NULL,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`os_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}bancada_anexos_meta` (
      `os_id` INT NOT NULL, `anexo_id` INT NOT NULL,
      `legenda` VARCHAR(255) NULL, `momento` VARCHAR(12) NULL,
      `atualizado_por` INT NULL,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`os_id`,`anexo_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}pedidos_trocas_fotos` (
      `troca_id` INT UNSIGNED NOT NULL, `mime` VARCHAR(64) NOT NULL DEFAULT 'image/jpeg',
      `dados_base64` MEDIUMTEXT NOT NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`troca_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}pedidos_historico` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `pedido_id` INT UNSIGNED NULL,
      `troca_id` INT UNSIGNED NULL, `acao` VARCHAR(32) NOT NULL,
      `detalhe` VARCHAR(500) NULL, `usuarios_id` INT NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_pedidos_hist_pedido` (`pedido_id`,`id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Colunas novas em instalações que já tinham as tabelas (v2.1.0).
    $adds = [
        "{$p}pedidos" => ['aprovado_por' => 'INT NULL', 'aprovado_em' => 'DATETIME NULL', 'faturado_em' => 'DATETIME NULL',
            'convertido_em' => 'DATETIME NULL', 'convertido_por' => 'INT NULL', 'conversao_pendencia' => 'TEXT NULL',
            'uuid' => 'VARCHAR(64) NULL',
            // Prazo/validade, desconto/frete/sinal, cancelamento e
            // pedido de estoque (fornecedor/previsão/recebimento).
            'prazo_entrega' => 'DATE NULL', 'validade_ate' => 'DATE NULL',
            'valor_desconto' => 'DECIMAL(10,2) NOT NULL DEFAULT 0',
            'valor_frete' => 'DECIMAL(10,2) NOT NULL DEFAULT 0',
            'valor_sinal' => 'DECIMAL(10,2) NOT NULL DEFAULT 0',
            'sinal_forma' => 'VARCHAR(40) NULL', 'sinal_em' => 'DATETIME NULL',
            'fornecedor_id' => 'INT NULL', 'previsao_chegada' => 'DATE NULL',
            'cancelado_em' => 'DATETIME NULL', 'cancelado_por' => 'INT NULL',
            'motivo_cancelamento' => 'VARCHAR(500) NULL',
            'duplicado_de_id' => 'INT UNSIGNED NULL',
            'recebido_em' => 'DATETIME NULL'],
        "{$p}pedidos_itens" => ['lancado_em' => 'DATETIME NULL', 'lancado_destino_tipo' => 'VARCHAR(20) NULL', 'lancado_destino_id' => 'INT NULL',
            'servicos_id' => 'INT NULL',
            'quantidade_recebida' => 'DECIMAL(10,3) NOT NULL DEFAULT 0',
            'estoque_recebido' => 'DECIMAL(10,3) NOT NULL DEFAULT 0'],
        "{$p}pedidos_trocas" => ['pedido_id' => 'INT UNSIGNED NULL', 'tipo' => "VARCHAR(24) NOT NULL DEFAULT 'cliente'",
            'estoque_retornado' => 'TINYINT(1) NOT NULL DEFAULT 0', 'confirmada_por' => 'INT NULL',
            'confirmada_em' => 'DATETIME NULL', 'faturado_em' => 'DATETIME NULL', 'venda_origem_id' => 'INT NULL',
            'quantidade' => 'DECIMAL(10,2) NOT NULL DEFAULT 1',
            'credito_destino' => "VARCHAR(20) NOT NULL DEFAULT 'conversao'",
            'crediario_mov_id' => 'INT UNSIGNED NULL', 'uuid' => 'VARCHAR(64) NULL',
            // Item devolvido: estado/serial/foto (foto em tabela própria).
            'estado_item' => 'VARCHAR(40) NULL', 'serial_item' => 'VARCHAR(120) NULL',
            'tem_foto' => 'TINYINT(1) NOT NULL DEFAULT 0'],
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
    // Legado: destino já gravado com status Importado/Faturado = convertido.
    @$conn->query("UPDATE `{$p}pedidos` SET convertido_em = COALESCE(faturado_em, updated_at) WHERE convertido_em IS NULL AND destino_id IS NOT NULL AND status IN ('Importado','Faturado')");
}

/** Pedido já convertido? (convertido_em ou legado destino+Importado/Faturado) */
function pedidoJaConvertido(array $ped): bool {
    return !empty($ped['convertido_em'])
        || (!empty($ped['destino_id']) && in_array((string)($ped['status'] ?? ''), ['Importado','Faturado'], true));
}
function pedidoConvertidoErro(array $ped): array {
    $tipo = strtoupper((string)($ped['destino_tipo'] ?? 'venda'));
    $quando = !empty($ped['convertido_em']) ? ' em ' . $ped['convertido_em'] : '';
    $por = !empty($ped['convertido_por']) ? ' pelo usuário #' . (int)$ped['convertido_por'] : '';
    return [409, ['code' => 'ALREADY_CONVERTED',
        'message' => "Pedido {$ped['codigo']} já foi convertido para {$tipo} #" . (int)($ped['destino_id'] ?? 0) . "{$quando}{$por}. Conversão é única: não é possível converter/importar de novo.",
        'destino_tipo' => $ped['destino_tipo'] ?? null, 'destino_id' => isset($ped['destino_id']) ? (int)$ped['destino_id'] : null,
        'convertido_em' => $ped['convertido_em'] ?? null, 'convertido_por' => isset($ped['convertido_por']) ? (int)$ped['convertido_por'] : null]];
}


/** Erro amigável: pedido/troca do cliente exige cliente (regra do Edgar). */
function pedidosClienteObrigatorioErro(string $contexto): array {
    return [422, ['code' => 'CLIENTE_OBRIGATORIO',
        'message' => 'Selecione o cliente: ' . $contexto . ' exige cliente. '
            . 'Busque pelo nome/documento ou cadastre o cliente antes de salvar.']];
}

/**
 * Destino do crédito da troca do cliente: 'conversao' (abate no
 * desconto ao converter/aplicar em venda/OS) ou 'crediario' (fica
 * como saldo a favor no Crediário do Cliente). Aceita aliases da tela.
 */
function trocaCreditoDestinoNormalizar($valor): string {
    $v = strtolower(trim((string)($valor ?? '')));
    return in_array($v, ['crediario', 'saldo_crediario', 'saldo', 'credito_crediario'], true)
        ? 'crediario' : 'conversao';
}

function pedidosRowWithItems(mysqli|PmBaseDb $conn, string $p, array $row): array {
    $row['itens'] = [];
    $st = $conn->prepare("SELECT * FROM `{$p}pedidos_itens` WHERE pedido_id = ? ORDER BY id");
    $id = (int)$row['id'];
    $st->bind_param('i', $id);
    $st->execute();
    $res = $st->get_result();
    while ($it = $res->fetch_assoc()) $row['itens'][] = $it;
    $st->close();
    return $row;
}

/** Nota de rastreio na venda (observações) ou OS (anotação curta + observações). */
function registrarRastreioNaBase(LocalDbAdapter $db, array $cfg, array $ctx, string $tipo, int $id, string $nota): array {
    $avisos = [];
    if ($tipo === 'os') {
        $r = maposApiRequest($db, $cfg, $ctx, 'POST', "os/{$id}/anotacoes", ['texto' => mb_substr($nota, 0, 240)]);
        if (!$r['ok']) $avisos[] = 'Anotação de rastreio na OS falhou (HTTP ' . $r['status'] . ').';
        $det = maposApiRequest($db, $cfg, $ctx, 'GET', "os/{$id}");
        $obsAtual = (string)($det['data']['data']['observacoes'] ?? '');
        $r2 = maposApiRequest($db, $cfg, $ctx, 'PATCH', "os/{$id}", ['observacoes' => trim($obsAtual . "\n" . $nota)]);
        if (!$r2['ok']) $avisos[] = 'Observações da OS não atualizadas (HTTP ' . $r2['status'] . ').';
    } else {
        $det = maposApiRequest($db, $cfg, $ctx, 'GET', "vendas/{$id}");
        $obsAtual = (string)($det['data']['data']['observacoes'] ?? '');
        $r = maposApiRequest($db, $cfg, $ctx, 'PATCH', "vendas/{$id}", ['observacoes' => trim($obsAtual . "\n" . $nota)]);
        if (!$r['ok']) $avisos[] = 'Observações da venda não atualizadas (HTTP ' . $r['status'] . ').';
    }
    return $avisos;
}

/** Aplica crédito como desconto somando ao desconto atual (API substitui). */
function aplicarCreditoDesconto(LocalDbAdapter $db, array $cfg, array $ctx, string $tipo, int $id, float $credito): array {
    if ($credito <= 0) return ['ok' => true, 'excesso' => 0.0, 'avisos' => []];
    $plural = $tipo === 'os' ? 'os' : 'vendas';
    $det = maposApiRequest($db, $cfg, $ctx, 'GET', "{$plural}/{$id}");
    $totais = $det['data']['data']['totais'] ?? [];
    $atual = (float)($totais['desconto'] ?? $totais['desconto_geral'] ?? $det['data']['data']['desconto'] ?? 0);
    $bruto = (float)($totais['bruto'] ?? 0);
    $novo = round($atual + $credito, 2);
    // A base exige desconto MENOR que o total: crédito que passa do
    // total abate até bruto-0,01 e o excesso volta p/ o chamador
    // deixar como saldo a favor no crediário (nunca some em silêncio).
    $excesso = 0.0;
    if ($bruto > 0 && $novo >= $bruto) {
        $excesso = round($novo - ($bruto - 0.01), 2);
        $novo = round($bruto - 0.01, 2);
    }
    if ($novo <= 0) {
        return ['ok' => false, 'excesso' => $excesso, 'desconto_anterior' => $atual, 'desconto_novo' => $novo,
                'avisos' => ['Destino sem total para abater o crédito (adicione itens antes).']];
    }
    $r = maposApiRequest($db, $cfg, $ctx, 'PUT', "{$plural}/{$id}/desconto", ['tipo' => 'real', 'valor' => number_format($novo, 2, '.', '')]);
    return ['ok' => $r['ok'], 'excesso' => $r['ok'] ? $excesso : 0.0,
            'desconto_anterior' => $atual, 'desconto_novo' => $novo,
            'avisos' => $r['ok'] ? [] : ['Desconto não aplicado (HTTP ' . $r['status'] . ').']];
}

/**
 * Rotas de negócio Pedidos/Bancada da API de módulos.
 * Retorna [statusHttp, payload] ou null se a rota não é daqui.
 * $body = JSON decodificado; $query = $_GET.
 */

/**
 * Bancada: OS encerrada não entra na lista do técnico. Na base v6 o status
 * é configurável (tabela os_status, os.status_id) e quem decide é a ETAPA
 * do status (os_status_helper.php): encerradas = finalizada, faturada e
 * cancelada (faturada/cancelada fecham a OS; finalizada = serviço pronto).
 * Mantidas: orcamento, aberta, em_andamento e aguardando. A APIv2 já traz
 * `etapa` e `status_id`; sem etapa, consulta os_status no banco da base e,
 * em último caso (base antiga), reconhece o nome do status.
 * Retorna ['etapa'=>..., 'status'=>nome] se encerrada, senão null.
 */
function bancadaOsEncerrada(array $os, $conn = null): ?array {
    $encerradas = ['finalizada', 'faturada', 'cancelada'];
    $statusNome = is_array($os['status'] ?? null) ? (string)($os['status']['nome'] ?? '') : (string)($os['status'] ?? '');
    $etapa = strtolower(trim((string)($os['etapa'] ?? (is_array($os['status'] ?? null) ? ($os['status']['etapa'] ?? '') : ''))));
    if ($etapa === '' && $conn instanceof mysqli) {
        try {
            $res = $conn->query('SELECT id, nome, etapa FROM os_status');
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    if ((int)($os['status_id'] ?? 0) > 0 && (int)$row['id'] === (int)$os['status_id']) { $etapa = strtolower((string)$row['etapa']); break; }
                    if ($statusNome !== '' && mb_strtolower(trim((string)$row['nome'])) === mb_strtolower(trim($statusNome))) $etapa = strtolower((string)$row['etapa']);
                }
            }
        } catch (Throwable $e) { /* tabela ausente: cai no nome abaixo */ }
    }
    if ($etapa === '' && $statusNome !== '') {
        $nome = strtr(mb_strtolower($statusNome), ['á'=>'a','à'=>'a','ã'=>'a','â'=>'a','é'=>'e','ê'=>'e','í'=>'i','ó'=>'o','õ'=>'o','ô'=>'o','ú'=>'u','ç'=>'c']);
        if (preg_match('/finaliz|concluid|pront/', $nome)) $etapa = 'finalizada';
        elseif (preg_match('/faturad|fechad|encerrad|entregue/', $nome)) $etapa = 'faturada';
        elseif (preg_match('/cancelad/', $nome)) $etapa = 'cancelada';
    }
    return in_array($etapa, $encerradas, true) ? ['etapa' => $etapa, 'status' => $statusNome] : null;
}


/**
 * Permissão por ação (essenciais 2026-12-12): confere o código pm*
 * no grupo do usuário da base (admin/cSistema sempre passa). O
 * deploy concede os códigos novos pelos defaultProfiles do
 * manifesto (só adiciona); o admin separa na central de permissões.
 * Sem usuario_id (despacho interno do Core) não barra aqui — quem
 * chamou já passou pelo gate da própria rota.
 */
function pmAcaoPermitida(mysqli|PmBaseDb $conn, int $usuarioId, string $codigo): bool {
    if ($usuarioId <= 0) return true;
    $row = function_exists('baseUsuarioPorId') ? baseUsuarioPorId($conn, $usuarioId) : null;
    if (!$row) return false;
    if (function_exists('pdvUsuarioTemPermissao')) {
        return pdvUsuarioTemPermissao($conn, $row, $codigo);
    }
    return (int)$row['idUsuarios'] === 1 || baseUsuarioGrupoId($row) === 1;
}
function pmAcaoNegada(string $codigo, string $rotulo): array {
    return [403, ['code' => 'PERMISSAO_ACAO', 'permissao' => $codigo,
        'message' => 'Sem permissão para ' . $rotulo . ' (' . $codigo . '). '
            . 'Peça ao administrador para liberar em Extras → Config. do Painel → Permissões.']];
}
/** Data Y-m-d válida ou null (aceita dd/mm/aaaa da tela). */
function pmDataOuNull($valor): ?string {
    $v = trim((string)($valor ?? ''));
    if ($v === '') return null;
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m)) {
        return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? "{$m[1]}-{$m[2]}-{$m[3]}" : null;
    }
    if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $v, $m)) {
        return checkdate((int)$m[2], (int)$m[1], (int)$m[3]) ? "{$m[3]}-{$m[2]}-{$m[1]}" : null;
    }
    return null;
}
/** Alertas de prazo/validade do pedido p/ a lista (sem esconder). */
function pedidoAlertasPrazo(array $ped): array {
    $hoje = date('Y-m-d');
    $fechado = in_array((string)($ped['status'] ?? ''), ['Cancelado', 'Faturado', 'Importado', 'Recebido'], true)
        || !empty($ped['cancelado_em']) || !empty($ped['convertido_em']);
    $prazo = pmDataOuNull($ped['prazo_entrega'] ?? null);
    $validade = pmDataOuNull($ped['validade_ate'] ?? null);
    $previsao = pmDataOuNull($ped['previsao_chegada'] ?? null);
    return [
        'atrasado' => !$fechado && $prazo !== null && $prazo < $hoje,
        'vence_hoje' => !$fechado && $prazo === $hoje,
        'validade_vencida' => !$fechado && $validade !== null && $validade < $hoje,
        'previsao_atrasada' => !$fechado && $previsao !== null && $previsao < $hoje
            && (string)($ped['tipo'] ?? '') === 'estoque',
        'dias_atraso' => (!$fechado && $prazo !== null && $prazo < $hoje)
            ? (int)((strtotime($hoje) - strtotime($prazo)) / 86400) : 0,
    ];
}
/** Totais do pedido: bruto - abatido(troca) - desconto + frete. */
function pedidoTotais(float $bruto, float $abatido, float $desconto, float $frete, float $sinal): array {
    $liquido = max(0.0, round($bruto - $abatido - $desconto + $frete, 2));
    return ['valor_bruto' => round($bruto, 2), 'valor_abatido' => round($abatido, 2),
        'valor_desconto' => round($desconto, 2), 'valor_frete' => round($frete, 2),
        'valor_sinal' => round($sinal, 2), 'valor_liquido' => $liquido,
        'valor_restante' => max(0.0, round($liquido - $sinal, 2))];
}
/** Pedido travado p/ editar/excluir/aprovar/cancelar? Motivo ou null. */
function pedidoTravaMotivo(array $ped, bool $temTrocaAplicada = false): ?string {
    if (!empty($ped['cancelado_em']) || (string)($ped['status'] ?? '') === 'Cancelado') {
        return 'Pedido ' . ($ped['codigo'] ?? '') . ' já está cancelado.';
    }
    if (pedidoJaConvertido($ped)) {
        return 'Pedido ' . ($ped['codigo'] ?? '') . ' já convertido para '
            . strtoupper((string)($ped['destino_tipo'] ?? 'venda')) . ' #'
            . (int)($ped['destino_id'] ?? 0) . ': não edita/exclui/cancela. '
            . 'Ajuste na venda/OS de destino ou duplique para um pedido novo.';
    }
    if (!empty($ped['destino_id'])) {
        return 'Pedido ' . ($ped['codigo'] ?? '') . ' com conversão parcial para '
            . strtoupper((string)($ped['destino_tipo'] ?? 'venda')) . ' #'
            . (int)$ped['destino_id'] . ': retome a conversão no mesmo destino; '
            . 'editar/excluir agora duplicaria itens já lançados.';
    }
    if (!empty($ped['faturado_em'])) {
        return 'Pedido ' . ($ped['codigo'] ?? '') . ' já faturado: não edita/exclui/cancela '
            . '(mexeria no financeiro). Estorne pelo Faturamento/venda de destino.';
    }
    if ($temTrocaAplicada) {
        return 'Pedido ' . ($ped['codigo'] ?? '') . ' com troca já aplicada/creditada '
            . '(crédito/estoque já movimentados): não edita/exclui/cancela.';
    }
    return null;
}
function pedidosHistoricoRegistrar(mysqli|PmBaseDb $conn, string $p, ?int $pedidoId,
                                  ?int $trocaId, string $acao, string $detalhe, int $usuarioId): void {
    try {
        $st = $conn->prepare("INSERT INTO `{$p}pedidos_historico` (pedido_id, troca_id, acao, detalhe, usuarios_id) VALUES (?,?,?,?,?)");
        $det = mb_substr($detalhe, 0, 500);
        $st->bind_param('iissi', $pedidoId, $trocaId, $acao, $det, $usuarioId);
        $st->execute(); $st->close();
    } catch (Throwable $e) { /* histórico é acessório */ }
}
/** CSV (;) ou XLS (HTML) p/ exportar relatório/lista. */
function pmExportarArquivo(string $nomeBase, array $cabecalho, array $linhas, string $formato): array {
    $formato = strtolower(trim($formato)) === 'xls' ? 'xls' : 'csv';
    if ($formato === 'xls') {
        $h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $html = '<table border="1"><tr>' . implode('', array_map(fn($c) => '<th>' . $h($c) . '</th>', $cabecalho)) . '</tr>';
        foreach ($linhas as $linha) {
            $html .= '<tr>' . implode('', array_map(fn($c) => '<td>' . $h($c) . '</td>', $linha)) . '</tr>';
        }
        return ['nome_arquivo' => $nomeBase . '.xls',
            'mime' => 'application/vnd.ms-excel; charset=utf-8',
            'conteudo' => "\xEF\xBB\xBF" . '<html><head><meta charset="utf-8"></head><body>' . $html . '</table></body></html>'];
    }
    $out = "\xEF\xBB\xBF";
    $esc = fn($v) => '"' . str_replace('"', '""', (string)$v) . '"';
    $out .= implode(';', array_map($esc, $cabecalho)) . "\r\n";
    foreach ($linhas as $linha) $out .= implode(';', array_map($esc, $linha)) . "\r\n";
    return ['nome_arquivo' => $nomeBase . '.csv', 'mime' => 'text/csv; charset=utf-8', 'conteudo' => $out];
}
/** Módulo ativo+conectado nesta base? (botão de outro módulo só com ele instalado) */
function pmModuloInstaladoNaBase(LocalDbAdapter $db, int $installationId, string $slug): bool {
    try {
        $st = $db->prepare("SELECT d.id FROM ext_module_deployments d JOIN ext_modules m ON m.id = d.module_id
             WHERE d.installation_id = ? AND m.slug = ? AND d.status = 'active'
               AND d.connection_status = 'connected' LIMIT 1");
        $st->bind_param('is', $installationId, $slug);
        $st->execute();
        $ok = (bool)$st->get_result()->fetch_assoc();
        $st->close();
        return $ok;
    } catch (Throwable $e) { return false; }
}

function pedidosTrocaFotoSalvar(mysqli|PmBaseDb $conn, string $p, int $trocaId, string $foto): array {
    $mime = 'image/jpeg';
    if (preg_match('#^data:(image/(?:jpeg|png|webp|gif));base64,(.+)$#s', trim($foto), $m)) {
        $mime = $m[1]; $foto = $m[2];
    }
    $foto = preg_replace('/\s+/', '', trim($foto)) ?? '';
    if ($foto === '' || !preg_match('#^[A-Za-z0-9+/=]+$#', $foto)) {
        return ['ok' => false, 'erro' => 'Foto do item devolvido inválida (não foi salva).'];
    }
    if (strlen($foto) > 2800000) { // ~2 MB binário
        return ['ok' => false, 'erro' => 'Foto do item devolvido maior que 2 MB (não foi salva). Reduza e anexe de novo.'];
    }
    $st = $conn->prepare("INSERT INTO `{$p}pedidos_trocas_fotos` (troca_id, mime, dados_base64)
        VALUES (?,?,?) ON DUPLICATE KEY UPDATE mime = VALUES(mime), dados_base64 = VALUES(dados_base64)");
    $st->bind_param('iss', $trocaId, $mime, $foto);
    $ok = $st->execute(); $st->close();
    if ($ok) $conn->query("UPDATE `{$p}pedidos_trocas` SET tem_foto = 1 WHERE id = {$trocaId}");
    return ['ok' => $ok, 'erro' => $ok ? '' : 'Foto do item devolvido não foi salva.'];
}

function moduleApiPedidosBancada(LocalDbAdapter $db, array $cfg, array $ctx, string $route, string $method, array $body, array $query): ?array {
    $prefixes = ['pedidos/', 'trocas/', 'bancada/', 'cadastros/'];
    $mine = false;
    foreach ($prefixes as $pfx) if (str_starts_with($route, $pfx)) $mine = true;
    if (!$mine) return null;
    $gate = moduleRouteSlugGate($route, (string)($ctx['module_slug'] ?? ''));
    if ($gate !== null) return $gate;

    // Instalação completa (caminho da base) para banco/arquivos.
    $st = $db->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
    $instId = (int)$ctx['installation_id'];
    $st->bind_param('i', $instId);
    $st->execute();
    $inst = $st->get_result()->fetch_assoc() ?: [];
    $st->close();
    $ctxFull = array_merge($ctx, $inst);

    $conn = baseDbConnection($inst);
    if (!$conn) return [502, ['code' => 'BASE_DB_UNREACHABLE', 'message' => 'Banco da base inacessível ao Painel (verifique caminho da base em Ambientes).']];
    $p = sanitizeMaposTablePrefix(getMaposTablePrefix($db));
    ensurePedidosBancadaSchema($conn, $p);
    $usuarioId = (int)($body['usuario_id'] ?? $query['usuario_id'] ?? 0);
    $usuarioAdmin = !empty($body['usuario_admin']);
    $err = fn(string $msg, int $status = 422) => [$status, ['code' => 'VALIDATION', 'message' => $msg]];
    // Permissões separadas por ação (ver ≠ criar ≠ aprovar ≠ converter
    // ≠ excluir). Só vale p/ a chave do próprio módulo: despacho
    // interno (Faturamento convertendo pedido, slug vazio) já passou
    // pelo gate da rota de origem. Bancada criando pedido da OS aceita
    // a permissão dela (pmBancadaPedido) ou a de criar pedido.
    $slugChamador = (string)($ctx['module_slug'] ?? '');
    $permissaoDaRota = [
        'pedidos/criar' => ['pmPedidosCriar', 'criar pedido/troca'],
        'pedidos/importar_origem' => ['pmPedidosCriar', 'importar OS/venda para pedido'],
        'pedidos/importar_nfe_preview' => ['pmPedidosCriar', 'importar NF-e'],
        'pedidos/importar_nfe_confirmar' => ['pmPedidosCriar', 'importar NF-e'],
        'trocas/criar' => ['pmPedidosCriar', 'registrar troca'],
        'pedidos/editar' => ['pmPedidosEditar', 'editar pedido'],
        'pedidos/duplicar' => ['pmPedidosCriar', 'duplicar pedido'],
        'pedidos/cancelar' => ['pmPedidosEditar', 'cancelar pedido'],
        'pedidos/receber' => ['pmPedidosEditar', 'receber pedido de estoque'],
        'pedidos/status' => ['pmPedidosEditar', 'mudar status do pedido'],
        'pedidos/aprovar' => ['pmPedidosAprovar', 'aprovar pedido'],
        'pedidos/importar_para' => ['pmPedidosConverter', 'converter/importar pedido'],
        'pedidos/converter_venda' => ['pmPedidosConverter', 'converter pedido em venda'],
        'pedidos/converter_os' => ['pmPedidosConverter', 'converter pedido em OS'],
        'trocas/aplicar' => ['pmPedidosConverter', 'aplicar crédito da troca'],
        'trocas/creditar_crediario' => ['pmPedidosConverter', 'creditar troca no crediário'],
        'trocas/confirmar_fornecedor' => ['pmPedidosEditar', 'confirmar troca com fornecedor'],
        'pedidos/excluir' => ['pmPedidosExcluir', 'excluir pedido'],
        'pedidos/relatorios' => ['pmPedidosRelatorios', 'ver relatórios de pedidos'],
        'pedidos/site_listar' => ['pmPedidos', 'ver pedidos do site'],
        'pedidos/site_anexo' => ['pmPedidos', 'baixar anexo do pedido do site'],
        'pedidos/site_converter' => ['pmPedidosConverter', 'converter pedido do site'],
        'pedidos/site_status' => ['pmPedidosEditar', 'atender/arquivar pedido do site'],
        'pedidos/exportar' => ['pmPedidosRelatorios', 'exportar pedidos/relatórios'],
        'cadastros/cliente' => ['pmPedidosCriar', 'cadastrar cliente rápido'],
        'cadastros/produto' => ['pmPedidosCriar', 'cadastrar produto rápido'],
        'cadastros/usuario' => ['pmPedidosCriar', 'cadastrar usuário rápido'],
        'bancada/importar_os' => ['pmBancada', 'importar OS para a bancada'],
        'bancada/laudo' => ['pmBancadaLaudo', 'salvar laudo'],
        'bancada/laudo_historico' => ['pmBancadaLaudo', 'ver histórico do laudo'],
        'bancada/anotacao' => ['pmBancadaLaudo', 'anotar na OS'],
        'bancada/cronometro' => ['pmBancada', 'usar o cronômetro da bancada'],
        'bancada/finalizar' => ['pmBancadaFinalizar', 'finalizar serviço da bancada'],
        'bancada/fila' => ['pmBancadaFila', 'organizar a fila da bancada'],
        'bancada/transferir' => ['pmBancadaFila', 'transferir/devolver OS'],
        'bancada/anexo_meta' => ['pmBancadaLaudo', 'editar legenda do anexo'],
        'bancada/anexo_excluir' => ['pmBancadaFinalizar', 'excluir anexo da OS'],
        'bancada/relatorios' => ['pmBancadaRelatorios', 'ver relatórios da bancada'],
        'bancada/exportar' => ['pmBancadaRelatorios', 'exportar relatórios da bancada'],
    ];
    if (isset($permissaoDaRota[$route])
        && in_array($slugChamador, ['mapos-pedidos-trocas', 'mapos-bancada'], true)) {
        [$codigoPerm, $rotuloPerm] = $permissaoDaRota[$route];
        $permitido = pmAcaoPermitida($conn, $usuarioId, $codigoPerm)
            || ($route === 'pedidos/criar' && $slugChamador === 'mapos-bancada'
                && pmAcaoPermitida($conn, $usuarioId, 'pmBancadaPedido'));
        if (!$permitido) { $conn->close(); return pmAcaoNegada($codigoPerm, $rotuloPerm); }
    }

    try {
    switch ($route) {
    case 'pedidos/site_listar': {
        // Pedidos recebidos do site (Sites Pro): mesma fila do
        // Site/Orçamentos, vista da tela de Pedidos. Só origem
        // site/api (manual é do módulo Orçamentos); anexo só
        // metadado aqui — conteúdo sai em pedidos/site_anexo.
        if (!function_exists('siteOrcamentosComAnexos')) {
            return [200, ['pedidos_site' => [], 'novos' => 0, 'total' => 0,
                'avisos' => ['Site não disponível neste Painel.']]];
        }
        ensureSiteSchema($db);
        $onde = ["installation_id = ?", "origem IN ('site', 'api')"];
        $tipos = 'i'; $params = [$instId];
        $statusSite = trim((string)($query['status'] ?? ''));
        if (in_array($statusSite, ['novo', 'em_atendimento', 'atendido', 'arquivado'], true)) {
            $onde[] = 'status = ?'; $tipos .= 's'; $params[] = $statusSite;
        }
        $buscaSite = trim((string)($query['busca'] ?? ''));
        if ($buscaSite !== '') {
            $onde[] = '(nome LIKE ? OR telefone LIKE ? OR email LIKE ?'
                . ' OR servico LIKE ? OR mensagem LIKE ? OR CAST(id AS CHAR) = ?)';
            $like = '%' . $buscaSite . '%';
            $tipos .= 'ssssss';
            array_push($params, $like, $like, $like, $like, $like, $buscaSite);
        }
        if (!empty($query['com_anexo'])) {
            $onde[] = 'EXISTS (SELECT 1 FROM ext_site_orcamento_anexos a'
                . ' WHERE a.orcamento_id = ext_site_orcamentos.id'
                . ' AND a.installation_id = ext_site_orcamentos.installation_id)';
        }
        $ondeSql = implode(' AND ', $onde);
        $totalSite = frenteCDbOne($db,
            "SELECT COUNT(*) AS n FROM ext_site_orcamentos WHERE {$ondeSql}",
            $tipos, $params);
        $novosSite = frenteCDbOne($db,
            'SELECT COUNT(*) AS n FROM ext_site_orcamentos'
            . " WHERE installation_id = ? AND origem IN ('site', 'api')"
            . " AND status = 'novo'", 'i', [$instId]);
        $limiteSite = max(1, min(200, (int)($query['limite'] ?? 100)));
        $rowsSite = frenteCDbAll($db,
            "SELECT * FROM ext_site_orcamentos WHERE {$ondeSql}"
            . " ORDER BY CASE WHEN status = 'novo' THEN 0"
            . " WHEN status = 'em_atendimento' THEN 1 ELSE 2 END, id DESC"
            . " LIMIT {$limiteSite}", $tipos, $params);
        return [200, [
            'pedidos_site' => siteOrcamentosComAnexos($db, $instId, $rowsSite),
            'novos' => (int)($novosSite['n'] ?? 0),
            'total' => (int)($totalSite['n'] ?? 0),
        ]];
    }
    case 'pedidos/site_anexo': {
        // Conteúdo do anexo (base64) só p/ usuário logado com
        // pmPedidos, da própria instalação. Sem URL pública.
        $anexoId = (int)($query['anexo_id'] ?? $body['anexo_id'] ?? 0);
        if (!$anexoId || !function_exists('siteAnexoLinha')) {
            return $err('anexo_id obrigatório.', 404);
        }
        $anexo = siteAnexoLinha($db, $instId, $anexoId);
        if (!$anexo) return $err('Anexo não encontrado nesta base.', 404);
        $conteudo = (string)@file_get_contents((string)$anexo['caminho']);
        if ($conteudo === '') return $err('Anexo indisponível no Painel.', 404);
        if (function_exists('siteHistoricoRegistrar')) {
            siteHistoricoRegistrar($db, $instId, 'anexo_baixar',
                (string)($body['usuario_nome'] ?? $query['usuario_nome'] ?? ''),
                'anexo #' . $anexoId . ' do pedido do site #'
                . (int)$anexo['orcamento_id']);
        }
        return [200, ['anexo' => [
            'id' => (int)$anexo['id'],
            'orcamento_id' => (int)$anexo['orcamento_id'],
            'nome' => siteAnexoNomeSeguro((string)$anexo['nome_original']),
            'mime' => (string)$anexo['mime'],
            'tamanho_bytes' => (int)$anexo['tamanho_bytes'],
            'conteudo_base64' => base64_encode($conteudo),
        ]]];
    }
    case 'pedidos/site_converter': {
        // Virar pedido/OS/venda (conversão única) ou cadastrar
        // cliente/produto (idempotente), pela mesma regra do Site.
        if (!function_exists('siteOrcamentoConverter')) {
            return [502, ['code' => 'SITE_INDISPONIVEL',
                'message' => 'Site não disponível neste Painel.']];
        }
        ensureSiteSchema($db);
        return siteOrcamentoConverter($db, $cfg, $ctx, $instId, $body, false);
    }
    case 'pedidos/site_status': {
        $idSite = (int)($body['id'] ?? 0);
        $statusSite = trim((string)($body['status'] ?? ''));
        if (!$idSite || !in_array($statusSite,
                ['novo', 'em_atendimento', 'atendido', 'arquivado'], true)) {
            return $err('Informe id e status (novo, em_atendimento, atendido ou arquivado).');
        }
        ensureSiteSchema($db);
        $orcSite = frenteCDbOne($db,
            'SELECT * FROM ext_site_orcamentos WHERE id = ? AND installation_id = ? LIMIT 1',
            'ii', [$idSite, $instId]);
        if (!$orcSite) return $err('Pedido do site não encontrado.', 404);
        if ($statusSite === 'novo' && (!empty($orcSite['os_id'])
                || !empty($orcSite['venda_id']) || !empty($orcSite['pedido_id']))) {
            return [409, ['code' => 'JA_CONVERTIDO',
                'message' => 'Pedido do site já convertido não volta para novo.']];
        }
        frenteCDbExec($db,
            'UPDATE ext_site_orcamentos SET status = ?, atendido_por = ?'
            . ' WHERE id = ? AND installation_id = ?',
            'ssii', [$statusSite, (string)($body['usuario_nome'] ?? ''),
                     $idSite, $instId]);
        $orcSite['status'] = $statusSite;
        return [200, ['orcamento' => siteOrcamentoComAnexos($db, $instId, $orcSite)]];
    }
    case 'pedidos/listar': {
        // Filtros status/período/cliente/tipo/busca + paginação de
        // verdade (antes cortava em 200 calado). Sem pagina, mantém o
        // comportamento antigo p/ telas que esperam a lista cheia.
        $where = []; $types = ''; $params = [];
        if (!empty($query['tipo'])) { $where[] = 'tipo = ?'; $types .= 's'; $params[] = (string)$query['tipo']; }
        if (!empty($query['status'])) { $where[] = 'status = ?'; $types .= 's'; $params[] = (string)$query['status']; }
        if (!empty($query['os_id'])) { $where[] = "origem_tipo = 'os' AND origem_id = ?"; $types .= 'i'; $params[] = (int)$query['os_id']; }
        if (!empty($query['origem'])) { $where[] = 'origem_tipo = ?'; $types .= 's'; $params[] = (string)$query['origem']; }
        if (!empty($query['clientes_id'])) { $where[] = 'clientes_id = ?'; $types .= 'i'; $params[] = (int)$query['clientes_id']; }
        if (!empty($query['fornecedor_id'])) { $where[] = '(fornecedor_id = ? OR clientes_id = ?)'; $types .= 'ii'; $params[] = (int)$query['fornecedor_id']; $params[] = (int)$query['fornecedor_id']; }
        $inicioFiltro = pmDataOuNull($query['inicio'] ?? null);
        $fimFiltro = pmDataOuNull($query['fim'] ?? null);
        if ($inicioFiltro) { $where[] = 'created_at >= ?'; $types .= 's'; $params[] = $inicioFiltro . ' 00:00:00'; }
        if ($fimFiltro) { $where[] = 'created_at <= ?'; $types .= 's'; $params[] = $fimFiltro . ' 23:59:59'; }
        $buscaFiltro = trim((string)($query['busca'] ?? ''));
        if ($buscaFiltro !== '') {
            $where[] = '(codigo LIKE ? OR observacoes LIKE ? OR CAST(id AS CHAR) = ?)';
            $like = '%' . $buscaFiltro . '%';
            $types .= 'sss'; $params[] = $like; $params[] = $like; $params[] = $buscaFiltro;
        }
        if (!empty($query['atrasados'])) {
            $where[] = "prazo_entrega IS NOT NULL AND prazo_entrega < CURDATE()
                AND status NOT IN ('Cancelado','Faturado','Importado','Recebido')
                AND cancelado_em IS NULL AND convertido_em IS NULL";
        }
        $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $total = 0;
        $st = $conn->prepare("SELECT COUNT(*) AS n FROM `{$p}pedidos`{$whereSql}");
        if ($params) $st->bind_param($types, ...$params);
        $st->execute();
        $total = (int)($st->get_result()->fetch_assoc()['n'] ?? 0);
        $st->close();
        $porPagina = max(1, min(200, (int)($query['por_pagina'] ?? 200)));
        $pagina = max(1, (int)($query['pagina'] ?? 1));
        $offset = ($pagina - 1) * $porPagina;
        $sql = "SELECT * FROM `{$p}pedidos`{$whereSql} ORDER BY id DESC LIMIT {$porPagina} OFFSET {$offset}";
        $st = $conn->prepare($sql);
        if ($params) $st->bind_param($types, ...$params);
        $st->execute();
        $rows = [];
        $res = $st->get_result();
        while ($r = $res->fetch_assoc()) {
            $row = pedidosRowWithItems($conn, $p, $r);
            $row['alertas'] = pedidoAlertasPrazo($row);
            $row['valor_restante'] = max(0.0, round((float)$row['valor_liquido'] - (float)($row['valor_sinal'] ?? 0), 2));
            // Pedido que nasceu do site: contato + anexos (metadado)
            // p/ a tela baixar sem sair do Pedidos.
            if (($row['origem_tipo'] ?? '') === 'site' && !empty($row['origem_id'])
                    && function_exists('siteOrcamentoComAnexos')) {
                try {
                    ensureSiteSchema($db);
                    $orcRow = frenteCDbOne($db,
                        'SELECT * FROM ext_site_orcamentos'
                        . ' WHERE id = ? AND installation_id = ? LIMIT 1',
                        'ii', [(int)$row['origem_id'], $instId]);
                    $row['site'] = $orcRow
                        ? siteOrcamentoComAnexos($db, $instId, $orcRow) : null;
                } catch (Throwable $e) { $row['site'] = null; }
            }
            $rows[] = $row;
        }
        $st->close();
        return [200, ['pedidos' => $rows, 'total' => $total, 'pagina' => $pagina,
            'por_pagina' => $porPagina,
            'paginas' => max(1, (int)ceil($total / $porPagina)),
            // Botão de outro módulo só aparece com ele instalado.
            'modulos' => [
                'etiquetas' => pmModuloInstaladoNaBase($db, $instId, 'mapos-etiquetas'),
                'compras' => pmModuloInstaladoNaBase($db, $instId, 'mapos-compras'),
                'entregas' => pmModuloInstaladoNaBase($db, $instId, 'mapos-entregas'),
                'crediario' => function_exists('crediarioInstalado') && crediarioInstalado($db, $instId),
            ]]];
    }
    case 'pedidos/imprimir': {
        // Dados completos p/ a tela imprimir o pedido (A4/térmica):
        // {pedido, empresa, cliente}. Emitente lido pelo Painel na
        // base (relatoriosEmpresa, mesma fonte dos Relatórios);
        // cliente pela APIv2 via Painel. Falha ao ler o cliente não
        // trava a impressão: volta só o id + aviso.
        $pedidoId = (int)($query['pedido_id'] ?? $body['pedido_id'] ?? 0);
        if (!$pedidoId) return $err('pedido_id obrigatório para imprimir.');
        $st = $conn->prepare("SELECT * FROM `{$p}pedidos` WHERE id = ? LIMIT 1");
        $st->bind_param('i', $pedidoId); $st->execute();
        $ped = $st->get_result()->fetch_assoc(); $st->close();
        if (!$ped) return [404, ['code' => 'PEDIDO_NAO_ENCONTRADO',
            'message' => 'Pedido #' . $pedidoId . ' não encontrado nesta base. Atualize a lista e tente de novo.']];
        $pedido = pedidosRowWithItems($conn, $p, $ped);
        $intOuNull = fn($v) => $v === null || $v === '' ? null : (int)$v;
        foreach (['id', 'clientes_id', 'usuarios_id', 'origem_id', 'destino_id',
                  'aprovado_por', 'convertido_por'] as $k) {
            if (array_key_exists($k, $pedido)) $pedido[$k] = $intOuNull($pedido[$k]);
        }
        foreach (['valor_bruto', 'valor_abatido', 'valor_liquido'] as $k) {
            $pedido[$k] = round((float)($pedido[$k] ?? 0), 2);
        }
        foreach ($pedido['itens'] as &$it) {
            $it['id'] = (int)$it['id'];
            $it['pedido_id'] = (int)$it['pedido_id'];
            $it['produtos_id'] = $intOuNull($it['produtos_id'] ?? null);
            foreach (['quantidade', 'preco_custo', 'preco_unitario', 'subtotal'] as $k) {
                $it[$k] = round((float)($it[$k] ?? 0), 2);
            }
            $it['lancado_destino_id'] = $intOuNull($it['lancado_destino_id'] ?? null);
        }
        unset($it);
        // Troca(s) vinculada(s) ao pedido, com crédito e destino.
        $trocas = [];
        $st = $conn->prepare("SELECT * FROM `{$p}pedidos_trocas` WHERE pedido_id = ? ORDER BY id");
        $st->bind_param('i', $pedidoId); $st->execute();
        $res = $st->get_result();
        while ($t = $res->fetch_assoc()) {
            foreach (['id', 'pedido_id', 'clientes_id', 'origem_id', 'destino_id',
                      'produtos_id', 'usuarios_id', 'confirmada_por',
                      'venda_origem_id', 'crediario_mov_id'] as $k) {
                if (array_key_exists($k, $t)) $t[$k] = $intOuNull($t[$k]);
            }
            foreach (['valor_pago_origem', 'valor_credito', 'quantidade'] as $k) {
                $t[$k] = round((float)($t[$k] ?? 0), 2);
            }
            $t['retornar_estoque'] = !empty($t['retornar_estoque']);
            $t['estoque_retornado'] = !empty($t['estoque_retornado']);
            $t['credito_destino'] = trocaCreditoDestinoNormalizar($t['credito_destino'] ?? null);
            $trocas[] = $t;
        }
        $st->close();
        $pedido['troca'] = $trocas[0] ?? null;
        $pedido['trocas'] = $trocas;
        $pedido['credito_destino'] = $pedido['troca']['credito_destino'] ?? null;
        $pedido['origem'] = !empty($pedido['origem_tipo'])
            ? ['tipo' => (string)$pedido['origem_tipo'], 'id' => $pedido['origem_id']] : null;
        $pedido['destino'] = !empty($pedido['destino_tipo'])
            ? ['tipo' => (string)$pedido['destino_tipo'], 'id' => $pedido['destino_id']] : null;
        // Nome de quem criou/aprovou (leitura pontual; sem travar).
        $nomeUsuario = function (?int $uid) use ($conn): ?string {
            if (!$uid) return null;
            try {
                $st = $conn->prepare('SELECT nome FROM usuarios WHERE idUsuarios = ? LIMIT 1');
                if (!$st) return null;
                $st->bind_param('i', $uid); $st->execute();
                $row = $st->get_result()->fetch_assoc(); $st->close();
                $nome = trim((string)($row['nome'] ?? ''));
                return $nome !== '' ? $nome : null;
            } catch (Throwable $e) { return null; }
        };
        $pedido['usuario_nome'] = $nomeUsuario($pedido['usuarios_id']);
        $pedido['aprovado_por_nome'] = $nomeUsuario($pedido['aprovado_por']);
        // Cliente (pedido de estoque pode não ter; clientes_id ali é
        // só fornecedor associado, mas os dados servem p/ imprimir).
        $cliente = null; $avisos = [];
        if (!empty($pedido['clientes_id'])) {
            $cliente = ['id' => (int)$pedido['clientes_id'], 'nome' => '', 'documento' => '',
                'telefone' => '', 'celular' => '', 'email' => '', 'fornecedor' => false,
                'endereco' => ['rua' => '', 'numero' => '', 'complemento' => '', 'bairro' => '',
                    'cidade' => '', 'uf' => '', 'cep' => ''],
                'endereco_resumo' => ''];
            $rCli = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'clientes/' . (int)$pedido['clientes_id']);
            if ($rCli['ok'] && is_array($rCli['data']['data'] ?? null)) {
                $c = $rCli['data']['data'];
                $e = is_array($c['endereco'] ?? null) ? $c['endereco'] : [];
                $cliente['nome'] = (string)($c['nome'] ?? '');
                $cliente['documento'] = (string)($c['documento'] ?? '');
                $cliente['telefone'] = (string)($c['telefone'] ?? '');
                $cliente['celular'] = (string)($c['celular'] ?? '');
                $cliente['email'] = (string)($c['email'] ?? '');
                $cliente['fornecedor'] = !empty($c['fornecedor']);
                $cliente['endereco'] = [
                    'rua' => (string)($e['rua'] ?? ''), 'numero' => (string)($e['numero'] ?? ''),
                    'complemento' => (string)($e['complemento'] ?? ''),
                    'bairro' => (string)($e['bairro'] ?? ''), 'cidade' => (string)($e['cidade'] ?? ''),
                    'uf' => (string)($e['estado'] ?? $e['uf'] ?? ''), 'cep' => (string)($e['cep'] ?? ''),
                ];
                $end = $cliente['endereco'];
                $cliente['endereco_resumo'] = trim(implode(', ', array_filter([
                    trim($end['rua'] . ($end['numero'] !== '' ? ', ' . $end['numero'] : '')),
                    $end['complemento'], $end['bairro'],
                    trim($end['cidade'] . ($end['uf'] !== '' ? '/' . $end['uf'] : '')),
                    $end['cep'] !== '' ? 'CEP ' . $end['cep'] : '',
                ])));
            } else {
                $avisos[] = (int)$rCli['status'] === 404
                    ? 'Cliente #' . (int)$pedido['clientes_id'] . ' não encontrado na base; impressão sem os dados do cliente.'
                    : 'Não foi possível ler o cliente na base agora (HTTP ' . $rCli['status'] . '); impressão sem os dados do cliente.';
            }
        }
        return [200, ['pedido' => $pedido,
                      'empresa' => relatoriosEmpresa($conn, $inst),
                      'cliente' => $cliente, 'avisos' => $avisos]];
    }
    case 'pedidos/criar': {
        // Tipos: cliente (exige cliente), troca_cliente (exige cliente;
        // crédito abate na conversão OU fica saldo a favor no
        // crediário), estoque (sem cliente; clientes_id só como
        // fornecedor associado, ex.: NF-e) e troca_fornecedor (básica,
        // sem cliente; confirmação devolve o produto ao estoque).
        // Origem venda/OS é OPCIONAL em todos.
        $tipoBruto = trim((string)($body['tipo'] ?? ''));
        if ($tipoBruto !== '' && !in_array($tipoBruto, ['cliente', 'estoque', 'troca_fornecedor', 'troca_cliente'], true)) {
            return $err('Tipo de pedido inválido: use cliente, estoque, troca_cliente ou troca_fornecedor.');
        }
        $tipo = $tipoBruto !== '' ? $tipoBruto : 'cliente';
        $itens = is_array($body['itens'] ?? null) ? $body['itens'] : [];
        if (!$itens) return $err('Informe ao menos um item do pedido.');
        $clienteId = !empty($body['clientes_id']) ? (int)$body['clientes_id'] : null;
        if (in_array($tipo, ['cliente', 'troca_cliente'], true) && !$clienteId) {
            return pedidosClienteObrigatorioErro($tipo === 'troca_cliente' ? 'a troca do cliente' : 'o pedido do cliente');
        }
        // Origem opcional, mas coerente: tipo+id juntos (venda|os; nfe é
        // interno da importação de NF-e).
        $origemTipo = trim((string)($body['origem_tipo'] ?? '')) ?: null;
        $origemId = !empty($body['origem_id']) ? (int)$body['origem_id'] : null;
        if ($origemTipo !== null && !in_array($origemTipo, ['venda', 'os', 'nfe'], true)) {
            return $err('Origem inválida: escolha venda ou OS, ou deixe a origem em branco.');
        }
        if ($origemTipo !== null && $origemTipo !== 'nfe' && !$origemId) {
            return $err('Informe o número da ' . strtoupper($origemTipo) . ' de origem, ou deixe a origem em branco (é opcional).');
        }
        if ($origemTipo === null && $origemId) {
            return $err('Informe se a origem é venda ou OS, ou limpe o número da origem (é opcional).');
        }
        $trocaBody = is_array($body['troca'] ?? null) ? $body['troca'] : null;
        $creditoDestino = trocaCreditoDestinoNormalizar(
            $body['credito_destino'] ?? ($trocaBody['credito_destino'] ?? null));
        $abatido = max(0, (float)($body['valor_abatido'] ?? 0));
        $creditoTroca = $trocaBody !== null
            ? max(0, (float)($trocaBody['valor_credito'] ?? $abatido)) : $abatido;
        if ($creditoDestino === 'crediario') {
            if ($tipo !== 'troca_cliente') {
                return $err('Saldo a favor no crediário só vale para troca do cliente. '
                    . 'Para os demais tipos, o crédito abate na conversão.');
            }
            if ($creditoTroca <= 0) return $err('Informe o valor do crédito da troca para deixar como saldo a favor no crediário.');
            if (!crediarioInstalado($db, $instId)) {
                return [422, ['code' => 'CREDIARIO_NAO_INSTALADO',
                    'message' => 'Para deixar o crédito da troca como saldo de troca, instale/ative o módulo '
                        . 'Crediário do Cliente nesta base — ou escolha abater o crédito na conversão para venda/OS.']];
            }
            // Crédito vai p/ o crediário: NÃO abate de novo na conversão.
            $abatido = 0.0;
        } elseif ($tipo === 'troca_cliente' && $abatido <= 0 && $creditoTroca > 0) {
            // Troca converte abatendo o devolvido mesmo se a tela só
            // mandou o crédito dentro de troca{}.
            $abatido = $creditoTroca;
        }
        // Cliente informado precisa existir na base (404 da APIv2);
        // falha de comunicação não trava o pedido (aviso na resposta).
        $avisosCriar = []; $clienteNome = null;
        if ($clienteId && in_array($tipo, ['cliente', 'troca_cliente'], true)) {
            $rCli = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'clientes/' . $clienteId);
            if ($rCli['ok']) {
                $clienteNome = (string)($rCli['data']['data']['nome'] ?? '') ?: null;
            } elseif ((int)$rCli['status'] === 404) {
                return [422, ['code' => 'CLIENTE_NAO_ENCONTRADO',
                    'message' => 'Cliente #' . $clienteId . ' não encontrado na base. Selecione o cliente de novo (busca por nome/documento).']];
            } else {
                $avisosCriar[] = 'Não foi possível confirmar o cliente na base agora (HTTP ' . $rCli['status'] . '); confira o vínculo depois.';
            }
        }
        $uuidPedido = mb_substr(trim((string)($body['uuid'] ?? '')), 0, 64);
        if ($uuidPedido !== '') {
            $stU = $conn->prepare("SELECT id, codigo, status, valor_bruto, valor_abatido, valor_liquido FROM `{$p}pedidos` WHERE uuid = ? LIMIT 1");
            $stU->bind_param('s', $uuidPedido); $stU->execute();
            $existente = $stU->get_result()->fetch_assoc(); $stU->close();
            if ($existente) {
                $stT = $conn->prepare("SELECT id, status FROM `{$p}pedidos_trocas` WHERE pedido_id = ? ORDER BY id LIMIT 1");
                $pidExistente = (int)$existente['id'];
                $stT->bind_param('i', $pidExistente); $stT->execute();
                $trocaExistente = $stT->get_result()->fetch_assoc(); $stT->close();
                return [200, ['pedido_id' => $pidExistente, 'codigo' => $existente['codigo'],
                              'status' => $existente['status'], 'ja_existia' => true,
                              'troca_id' => $trocaExistente ? (int)$trocaExistente['id'] : null,
                              'troca_status' => $trocaExistente['status'] ?? null,
                              'credito_destino' => $creditoDestino, 'crediario' => null,
                              'avisos' => [], 'valor_bruto' => (float)$existente['valor_bruto'],
                              'valor_abatido' => (float)$existente['valor_abatido'],
                              'valor_liquido' => (float)$existente['valor_liquido']]];
            }
        }
        $aprovar = !empty($body['aprovar_agora']);
        $status = $aprovar ? 'Aprovado' : 'Aberto';
        $codigo = 'PED-' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        $bruto = 0.0;
        foreach ($itens as $it) $bruto += max(0, (float)($it['quantidade'] ?? 1)) * max(0, (float)($it['preco_unitario'] ?? 0));
        // Prazo/validade, desconto/frete/sinal e estoque (fornecedor/
        // previsão): líquido = bruto - abatido - desconto + frete;
        // sinal é adiantamento (restante = líquido - sinal).
        $descontoPedido = max(0.0, (float)($body['valor_desconto'] ?? $body['desconto'] ?? 0));
        $fretePedido = max(0.0, (float)($body['valor_frete'] ?? $body['frete'] ?? 0));
        $sinalPedido = max(0.0, (float)($body['valor_sinal'] ?? $body['sinal'] ?? 0));
        $totaisPedido = pedidoTotais($bruto, $abatido, $descontoPedido, $fretePedido, $sinalPedido);
        if ($sinalPedido > $totaisPedido['valor_liquido'] + 0.001) {
            return $err('Sinal maior que o valor líquido do pedido: confira desconto/frete/sinal.');
        }
        $liquido = $totaisPedido['valor_liquido'];
        $prazoEntrega = pmDataOuNull($body['prazo_entrega'] ?? null);
        $validadeAte = pmDataOuNull($body['validade_ate'] ?? null);
        if ($validadeAte === null && !empty($body['validade_dias'])) {
            $validadeAte = date('Y-m-d', strtotime('+' . max(1, min(365, (int)$body['validade_dias'])) . ' days'));
        }
        $fornecedorId = !empty($body['fornecedor_id']) ? (int)$body['fornecedor_id']
            : ($tipo === 'estoque' ? $clienteId : null);
        $previsaoChegada = pmDataOuNull($body['previsao_chegada'] ?? null);
        $sinalForma = mb_substr(trim((string)($body['sinal_forma'] ?? '')), 0, 40) ?: null;
        $obs = (string)($body['observacoes'] ?? '');
        $aprovadoPor = $aprovar ? $usuarioId : null;
        $st = $conn->prepare("INSERT INTO `{$p}pedidos` (codigo,tipo,status,clientes_id,usuarios_id,origem_tipo,origem_id,valor_bruto,valor_abatido,valor_liquido,observacoes,aprovado_por,uuid,aprovado_em,prazo_entrega,validade_ate,valor_desconto,valor_frete,valor_sinal,sinal_forma,sinal_em,fornecedor_id,previsao_chegada) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?, " . ($aprovar ? 'NOW()' : 'NULL') . ',?,?,?,?,?,?,?,' . ($sinalPedido > 0 ? 'NOW()' : 'NULL') . ',?,?)');
        $uuidGravado = $uuidPedido !== '' ? $uuidPedido : null;
        $st->bind_param('sssiisidddsisssddddsis', $codigo, $tipo, $status, $clienteId, $usuarioId, $origemTipo, $origemId, $bruto, $abatido, $liquido, $obs, $aprovadoPor, $uuidGravado, $prazoEntrega, $validadeAte, $descontoPedido, $fretePedido, $sinalPedido, $sinalForma, $fornecedorId, $previsaoChegada);
        $st->execute();
        $pedidoId = (int)$conn->insert_id;
        $st->close();
        $st = $conn->prepare("INSERT INTO `{$p}pedidos_itens` (pedido_id,produtos_id,servicos_id,categoria_item,descricao,quantidade,preco_custo,preco_unitario,subtotal) VALUES (?,?,?,?,?,?,?,?,?)");
        foreach ($itens as $it) {
            $prodId = !empty($it['produtos_id']) ? (int)$it['produtos_id'] : null;
            $servId = !empty($it['servicos_id']) ? (int)$it['servicos_id'] : null;
            $cat = (string)($it['categoria_item'] ?? 'produto');
            $desc = mb_substr(trim((string)($it['descricao'] ?? 'Item')), 0, 180);
            $qtd = max(0.01, (float)($it['quantidade'] ?? 1));
            $custo = max(0, (float)($it['preco_custo'] ?? 0));
            $preco = max(0, (float)($it['preco_unitario'] ?? 0));
            $sub = round($qtd * $preco, 2);
            $st->bind_param('iiissdddd', $pedidoId, $prodId, $servId, $cat, $desc, $qtd, $custo, $preco, $sub);
            $st->execute();
        }
        $st->close();
        // Troca vinculada ao pedido (fornecedor ou cliente).
        $trocaId = null; $trocaStatus = null; $crediarioInfo = null;
        if (in_array($tipo, ['troca_fornecedor', 'troca_cliente'], true) && $trocaBody !== null) {
            $t = $trocaBody;
            $trocaTipo = $tipo === 'troca_fornecedor' ? 'fornecedor' : 'cliente';
            $itemDev = mb_substr(trim((string)($t['item_devolvido'] ?? 'Item de troca')), 0, 200);
            $prodId = !empty($t['produtos_id']) ? (int)$t['produtos_id'] : null;
            // Fornecedor: confirmação devolve ao estoque (padrão ligado).
            $retornar = array_key_exists('retornar_estoque', $t)
                ? (!empty($t['retornar_estoque']) ? 1 : 0)
                : ($trocaTipo === 'fornecedor' ? 1 : 0);
            $qtdTroca = max(0.01, (float)($t['quantidade'] ?? 1));
            // Origem venda/OS OPCIONAL da troca (legado: venda_origem_id).
            $tOrigemTipo = trim((string)($t['origem_tipo'] ?? '')) ?: $origemTipo;
            $tOrigemId = !empty($t['origem_id']) ? (int)$t['origem_id'] : $origemId;
            $vendaOrigemId = !empty($t['venda_origem_id']) ? (int)$t['venda_origem_id']
                : ($tOrigemTipo === 'venda' ? $tOrigemId : null);
            if ($vendaOrigemId) { $tOrigemTipo = 'venda'; $tOrigemId = $vendaOrigemId; }
            if (!in_array($tOrigemTipo, ['venda', 'os'], true) || !$tOrigemId) {
                $tOrigemTipo = 'pedido'; $tOrigemId = $pedidoId; $vendaOrigemId = null;
            }
            $valorPagoOrigem = max(0, (float)($t['valor_pago_origem'] ?? 0));
            $trocaStatus = 'disponivel';
            $estadoItem = mb_substr(trim((string)($t['estado_item'] ?? $t['estado'] ?? '')), 0, 40) ?: null;
            $serialItem = mb_substr(trim((string)($t['serial_item'] ?? $t['serial'] ?? $t['imei'] ?? '')), 0, 120) ?: null;
            $fotoTroca = trim((string)($t['foto_base64'] ?? ''));
            $st = $conn->prepare("INSERT INTO `{$p}pedidos_trocas` (pedido_id,clientes_id,tipo,origem_tipo,origem_id,venda_origem_id,valor_pago_origem,item_devolvido,produtos_id,quantidade,retornar_estoque,valor_credito,credito_destino,status,observacoes,usuarios_id,estado_item,serial_item,tem_foto) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
            $temFoto = $fotoTroca !== '' ? 1 : 0;
            $st->bind_param('iissiidsididsssissi', $pedidoId, $clienteId, $trocaTipo, $tOrigemTipo, $tOrigemId, $vendaOrigemId, $valorPagoOrigem, $itemDev, $prodId, $qtdTroca, $retornar, $creditoTroca, $creditoDestino, $trocaStatus, $obs, $usuarioId, $estadoItem, $serialItem, $temFoto);
            $st->execute();
            $trocaId = (int)$conn->insert_id;
            $st->close();
            if ($fotoTroca !== '') {
                $fotoSalva = pedidosTrocaFotoSalvar($conn, $p, $trocaId, $fotoTroca);
                if (!$fotoSalva['ok']) $avisosCriar[] = $fotoSalva['erro'];
            }
            if ($creditoDestino === 'crediario' && $trocaTipo === 'cliente') {
                [$movCred, $resumoCred] = crediarioCreditarTroca($db, $inst, $conn, $p,
                    (int)$clienteId, $clienteNome, $trocaId,
                    (int)round($creditoTroca * 100), $usuarioId);
                if ($movCred === null) {
                    $avisosCriar[] = ($resumoCred[1]['message'] ?? 'Crédito ainda não lançado no crediário.')
                        . ' A troca ficou disponível para creditar depois.';
                    $crediarioInfo = null;
                } else {
                $trocaStatus = 'creditada_crediario';
                $movId = (int)$movCred['id'];
                $conn->query("UPDATE `{$p}pedidos_trocas` SET status = 'creditada_crediario', crediario_mov_id = {$movId}, applied_at = NOW() WHERE id = {$trocaId}");
                $crediarioInfo = ['movimentacao' => $movCred, 'resumo' => $resumoCred];
                }
            }
        }
        pedidosHistoricoRegistrar($conn, $p, $pedidoId, $trocaId, 'criado',
            'Pedido ' . $codigo . ' criado (' . $tipo . ').', $usuarioId);
        return [201, ['pedido_id' => $pedidoId, 'codigo' => $codigo, 'status' => $status, 'troca_id' => $trocaId,
                      'troca_status' => $trocaStatus, 'credito_destino' => $creditoDestino,
                      'crediario' => $crediarioInfo, 'avisos' => $avisosCriar,
                      'valor_bruto' => $bruto, 'valor_abatido' => $abatido, 'valor_liquido' => $liquido,
                      'valor_desconto' => $descontoPedido, 'valor_frete' => $fretePedido,
                      'valor_sinal' => $sinalPedido, 'valor_restante' => $totaisPedido['valor_restante'],
                      'prazo_entrega' => $prazoEntrega, 'validade_ate' => $validadeAte]];
    }
    case 'pedidos/aprovar': {
        $id = (int)($body['pedido_id'] ?? 0);
        if (!$id) return $err('pedido_id obrigatório.');
        $st = $conn->prepare("SELECT * FROM `{$p}pedidos` WHERE id = ?");
        $st->bind_param('i', $id); $st->execute();
        $pedAprovar = $st->get_result()->fetch_assoc(); $st->close();
        if (!$pedAprovar) return $err('Pedido não encontrado.', 404);
        $trava = pedidoTravaMotivo($pedAprovar);
        if ($trava !== null) return [409, ['code' => 'PEDIDO_TRAVADO', 'message' => $trava]];
        if (!empty($pedAprovar['aprovado_em'])) {
            return [200, ['pedido_id' => $id, 'status' => $pedAprovar['status'], 'ja_aprovado' => true]];
        }
        $st = $conn->prepare("UPDATE `{$p}pedidos` SET status = 'Aprovado', aprovado_por = ?, aprovado_em = NOW() WHERE id = ?");
        $st->bind_param('ii', $usuarioId, $id); $st->execute(); $st->close();
        pedidosHistoricoRegistrar($conn, $p, $id, null, 'aprovado', 'Pedido aprovado.', $usuarioId);
        return [200, ['pedido_id' => $id, 'status' => 'Aprovado']];
    }
    case 'pedidos/status': {
        $id = (int)($body['pedido_id'] ?? 0);
        $status = mb_substr(trim((string)($body['status'] ?? '')), 0, 32);
        if (!$id || $status === '') return $err('pedido_id e status obrigatórios.');
        $st = $conn->prepare("SELECT * FROM `{$p}pedidos` WHERE id = ?");
        $st->bind_param('i', $id); $st->execute();
        $row = $st->get_result()->fetch_assoc(); $st->close();
        if (!$row) return $err('Pedido não encontrado.', 404);
        if ($status === 'Cancelado') {
            // Cancelar tem rota própria (motivo + trava de financeiro).
            $body['pedido_id'] = $id;
            return moduleApiPedidosBancada($db, $cfg, $ctx, 'pedidos/cancelar', 'POST', $body, $query);
        }
        $trava = pedidoTravaMotivo($row);
        if ($trava !== null) return [409, ['code' => 'PEDIDO_TRAVADO', 'message' => $trava]];
        if (!empty($row['faturado_em']) && str_starts_with((string)$row['tipo'], 'troca') && !$usuarioAdmin) {
            return $err('Pedido de troca já faturado: somente administrador pode editar.', 403);
        }
        $st = $conn->prepare("UPDATE `{$p}pedidos` SET status = ? WHERE id = ?");
        $st->bind_param('si', $status, $id); $st->execute(); $st->close();
        return [200, ['pedido_id' => $id, 'status' => $status]];
    }
    case 'pedidos/excluir': {
        $id = (int)($body['pedido_id'] ?? 0);
        if (!$id) return $err('pedido_id obrigatório.');
        $st = $conn->prepare("SELECT * FROM `{$p}pedidos` WHERE id = ?");
        $st->bind_param('i', $id); $st->execute();
        $pedExcluir = $st->get_result()->fetch_assoc(); $st->close();
        if (!$pedExcluir) return $err('Pedido não encontrado.', 404);
        // Trava: convertido/faturado/com troca aplicada ou creditada/
        // estoque já recebido não exclui (financeiro/estoque/saldo).
        $trocaAplicada = false;
        $resT = $conn->query("SELECT status, estoque_retornado, crediario_mov_id FROM `{$p}pedidos_trocas` WHERE pedido_id = {$id}");
        if ($resT) while ($tr = $resT->fetch_assoc()) {
            if (in_array((string)$tr['status'], ['aplicada', 'creditada_crediario', 'concluida'], true)
                || !empty($tr['estoque_retornado']) || !empty($tr['crediario_mov_id'])) $trocaAplicada = true;
        }
        $trava = pedidoTravaMotivo($pedExcluir, $trocaAplicada);
        if ($trava === null) {
            $resR = $conn->query("SELECT COALESCE(SUM(quantidade_recebida),0) AS n FROM `{$p}pedidos_itens` WHERE pedido_id = {$id}");
            if ($resR && (float)($resR->fetch_assoc()['n'] ?? 0) > 0) {
                $trava = 'Pedido de estoque já com recebimento (estoque já entrou): não exclui. Cancele o restante ou ajuste o estoque.';
            }
        }
        if ($trava !== null) return [409, ['code' => 'PEDIDO_TRAVADO', 'message' => $trava]];
        if ((float)($pedExcluir['valor_sinal'] ?? 0) > 0 && empty($body['confirmar_sinal'])) {
            return [409, ['code' => 'SINAL_REGISTRADO',
                'message' => 'Pedido com sinal de R$ ' . number_format((float)$pedExcluir['valor_sinal'], 2, ',', '.')
                    . ' registrado: excluir apaga esse registro. Prefira cancelar (mantém histórico) ou confirme a exclusão.']];
        }
        $conn->query("DELETE f FROM `{$p}pedidos_trocas_fotos` f JOIN `{$p}pedidos_trocas` t ON t.id = f.troca_id WHERE t.pedido_id = {$id}");
        $conn->query("DELETE FROM `{$p}pedidos_trocas` WHERE pedido_id = {$id}");
        $conn->query("DELETE FROM `{$p}pedidos_itens` WHERE pedido_id = {$id}");
        $conn->query("DELETE FROM `{$p}pedidos` WHERE id = {$id}");
        return [200, ['excluido' => $id]];
    }
    case 'pedidos/editar': {
        // Editar sem excluir/refazer: campos do pedido + itens (lista
        // completa substitui). Travado se convertido/faturado/cancelado
        // ou troca já aplicada/creditada.
        $id = (int)($body['pedido_id'] ?? 0);
        if (!$id) return $err('pedido_id obrigatório.');
        $st = $conn->prepare("SELECT * FROM `{$p}pedidos` WHERE id = ?");
        $st->bind_param('i', $id); $st->execute();
        $ped = $st->get_result()->fetch_assoc(); $st->close();
        if (!$ped) return $err('Pedido não encontrado.', 404);
        $trocaAplicada = false;
        $resT = $conn->query("SELECT status, crediario_mov_id FROM `{$p}pedidos_trocas` WHERE pedido_id = {$id}");
        if ($resT) while ($tr = $resT->fetch_assoc()) {
            if (in_array((string)$tr['status'], ['aplicada', 'creditada_crediario'], true)
                || !empty($tr['crediario_mov_id'])) $trocaAplicada = true;
        }
        $trava = pedidoTravaMotivo($ped, $trocaAplicada);
        if ($trava !== null) return [409, ['code' => 'PEDIDO_TRAVADO', 'message' => $trava]];
        $sets = []; $types = ''; $params = [];
        $campo = function (string $col, string $tipo, $valor) use (&$sets, &$types, &$params): void {
            $sets[] = "`{$col}` = ?"; $types .= $tipo; $params[] = $valor;
        };
        if (array_key_exists('clientes_id', $body)) {
            $novoCliente = !empty($body['clientes_id']) ? (int)$body['clientes_id'] : null;
            if (in_array((string)$ped['tipo'], ['cliente', 'troca_cliente'], true) && !$novoCliente) {
                return pedidosClienteObrigatorioErro('este pedido');
            }
            $campo('clientes_id', 'i', $novoCliente);
        }
        if (array_key_exists('observacoes', $body)) $campo('observacoes', 's', (string)$body['observacoes']);
        if (array_key_exists('prazo_entrega', $body)) $campo('prazo_entrega', 's', pmDataOuNull($body['prazo_entrega']));
        if (array_key_exists('validade_ate', $body)) $campo('validade_ate', 's', pmDataOuNull($body['validade_ate']));
        if (array_key_exists('previsao_chegada', $body)) $campo('previsao_chegada', 's', pmDataOuNull($body['previsao_chegada']));
        if (array_key_exists('fornecedor_id', $body)) $campo('fornecedor_id', 'i', !empty($body['fornecedor_id']) ? (int)$body['fornecedor_id'] : null);
        if (array_key_exists('sinal_forma', $body)) $campo('sinal_forma', 's', mb_substr(trim((string)$body['sinal_forma']), 0, 40) ?: null);
        $desconto = array_key_exists('valor_desconto', $body) || array_key_exists('desconto', $body)
            ? max(0.0, (float)($body['valor_desconto'] ?? $body['desconto'])) : (float)($ped['valor_desconto'] ?? 0);
        $frete = array_key_exists('valor_frete', $body) || array_key_exists('frete', $body)
            ? max(0.0, (float)($body['valor_frete'] ?? $body['frete'])) : (float)($ped['valor_frete'] ?? 0);
        $sinal = array_key_exists('valor_sinal', $body) || array_key_exists('sinal', $body)
            ? max(0.0, (float)($body['valor_sinal'] ?? $body['sinal'])) : (float)($ped['valor_sinal'] ?? 0);
        $abatido = array_key_exists('valor_abatido', $body)
            ? max(0.0, (float)$body['valor_abatido']) : (float)$ped['valor_abatido'];
        $bruto = (float)$ped['valor_bruto'];
        $itensNovos = is_array($body['itens'] ?? null) ? $body['itens'] : null;
        if ($itensNovos !== null) {
            if (!$itensNovos) return $err('Informe ao menos um item do pedido.');
            $bruto = 0.0;
            foreach ($itensNovos as $it) {
                $bruto += max(0, (float)($it['quantidade'] ?? 1)) * max(0, (float)($it['preco_unitario'] ?? 0));
            }
        }
        $totais = pedidoTotais($bruto, $abatido, $desconto, $frete, $sinal);
        if ($sinal > $totais['valor_liquido'] + 0.001) {
            return $err('Sinal maior que o valor líquido do pedido: confira desconto/frete/sinal.');
        }
        $campo('valor_bruto', 'd', $totais['valor_bruto']);
        $campo('valor_abatido', 'd', $totais['valor_abatido']);
        $campo('valor_desconto', 'd', $totais['valor_desconto']);
        $campo('valor_frete', 'd', $totais['valor_frete']);
        $campo('valor_sinal', 'd', $totais['valor_sinal']);
        $campo('valor_liquido', 'd', $totais['valor_liquido']);
        $types .= 'i'; $params[] = $id;
        $st = $conn->prepare("UPDATE `{$p}pedidos` SET " . implode(', ', $sets)
            . ($sinal > 0 && empty($ped['sinal_em']) ? ', sinal_em = NOW()' : '') . " WHERE id = ?");
        $st->bind_param($types, ...$params); $st->execute(); $st->close();
        if ($itensNovos !== null) {
            // Preserva recebido por produto ao trocar a lista.
            $recebidos = [];
            $resR = $conn->query("SELECT produtos_id, quantidade_recebida, estoque_recebido FROM `{$p}pedidos_itens` WHERE pedido_id = {$id}");
            if ($resR) while ($r = $resR->fetch_assoc()) {
                if (!empty($r['produtos_id'])) $recebidos[(int)$r['produtos_id']] = $r;
            }
            $conn->query("DELETE FROM `{$p}pedidos_itens` WHERE pedido_id = {$id}");
            $st = $conn->prepare("INSERT INTO `{$p}pedidos_itens` (pedido_id,produtos_id,servicos_id,categoria_item,descricao,quantidade,preco_custo,preco_unitario,subtotal,quantidade_recebida,estoque_recebido) VALUES (?,?,?,?,?,?,?,?,?,?,?)");
            foreach ($itensNovos as $it) {
                $prodId = !empty($it['produtos_id']) ? (int)$it['produtos_id'] : null;
                $servId = !empty($it['servicos_id']) ? (int)$it['servicos_id'] : null;
                $cat = (string)($it['categoria_item'] ?? 'produto');
                $desc = mb_substr(trim((string)($it['descricao'] ?? 'Item')), 0, 180);
                $qtd = max(0.01, (float)($it['quantidade'] ?? 1));
                $custo = max(0, (float)($it['preco_custo'] ?? 0));
                $preco = max(0, (float)($it['preco_unitario'] ?? 0));
                $sub = round($qtd * $preco, 2);
                $qtdRec = $prodId && isset($recebidos[$prodId]) ? (float)$recebidos[$prodId]['quantidade_recebida'] : 0.0;
                $estRec = $prodId && isset($recebidos[$prodId]) ? (float)$recebidos[$prodId]['estoque_recebido'] : 0.0;
                $st->bind_param('iiissdddddd', $id, $prodId, $servId, $cat, $desc, $qtd, $custo, $preco, $sub, $qtdRec, $estRec);
                $st->execute();
            }
            $st->close();
        }
        pedidosHistoricoRegistrar($conn, $p, $id, null, 'editado', 'Pedido editado.', $usuarioId);
        return [200, ['pedido_id' => $id, 'editado' => true] + $totais];
    }
    case 'pedidos/duplicar': {
        $id = (int)($body['pedido_id'] ?? 0);
        if (!$id) return $err('pedido_id obrigatório.');
        $st = $conn->prepare("SELECT * FROM `{$p}pedidos` WHERE id = ?");
        $st->bind_param('i', $id); $st->execute();
        $ped = $st->get_result()->fetch_assoc(); $st->close();
        if (!$ped) return $err('Pedido não encontrado.', 404);
        $ped = pedidosRowWithItems($conn, $p, $ped);
        $itens = array_map(fn($it) => [
            'produtos_id' => $it['produtos_id'], 'servicos_id' => $it['servicos_id'] ?? null,
            'categoria_item' => $it['categoria_item'], 'descricao' => $it['descricao'],
            'quantidade' => (float)$it['quantidade'], 'preco_custo' => (float)$it['preco_custo'],
            'preco_unitario' => (float)$it['preco_unitario'],
        ], $ped['itens']);
        // Duplicar troca NÃO duplica crédito: vira pedido do cliente
        // com o mesmo abatido só se a tela confirmar (padrão: sem).
        $tipoNovo = str_starts_with((string)$ped['tipo'], 'troca') ? 'cliente' : (string)$ped['tipo'];
        $novo = [
            'tipo' => $tipoNovo, 'clientes_id' => $ped['clientes_id'],
            'observacoes' => trim((string)$ped['observacoes'] . "\n[Duplicado do pedido " . $ped['codigo'] . ']'),
            'itens' => $itens, 'usuario_id' => $usuarioId,
            'valor_desconto' => (float)($ped['valor_desconto'] ?? 0),
            'valor_frete' => (float)($ped['valor_frete'] ?? 0),
            'fornecedor_id' => $ped['fornecedor_id'] ?? null,
            'previsao_chegada' => $ped['previsao_chegada'] ?? null,
            'prazo_entrega' => $body['prazo_entrega'] ?? null,
            'validade_ate' => $body['validade_ate'] ?? null,
        ];
        if (!empty($body['manter_abatido'])) $novo['valor_abatido'] = (float)$ped['valor_abatido'];
        $res = moduleApiPedidosBancada($db, $cfg, $ctx, 'pedidos/criar', 'POST', $novo, $query);
        if ((int)$res[0] < 400 && !empty($res[1]['pedido_id'])) {
            $novoId = (int)$res[1]['pedido_id'];
            $conn->query("UPDATE `{$p}pedidos` SET duplicado_de_id = {$id} WHERE id = {$novoId}");
            pedidosHistoricoRegistrar($conn, $p, $novoId, null, 'duplicado',
                'Duplicado do pedido ' . $ped['codigo'] . ' (#' . $id . ').', $usuarioId);
            $res[1]['duplicado_de_id'] = $id;
        }
        return $res;
    }
    case 'pedidos/cancelar': {
        $id = (int)($body['pedido_id'] ?? 0);
        $motivo = mb_substr(trim((string)($body['motivo'] ?? '')), 0, 500);
        if (!$id) return $err('pedido_id obrigatório.');
        if ($motivo === '') return $err('Informe o motivo do cancelamento.');
        $st = $conn->prepare("SELECT * FROM `{$p}pedidos` WHERE id = ?");
        $st->bind_param('i', $id); $st->execute();
        $ped = $st->get_result()->fetch_assoc(); $st->close();
        if (!$ped) return $err('Pedido não encontrado.', 404);
        $trocaAplicada = false;
        $resT = $conn->query("SELECT status, estoque_retornado, crediario_mov_id FROM `{$p}pedidos_trocas` WHERE pedido_id = {$id}");
        if ($resT) while ($tr = $resT->fetch_assoc()) {
            if (in_array((string)$tr['status'], ['aplicada', 'creditada_crediario', 'concluida'], true)
                || !empty($tr['estoque_retornado']) || !empty($tr['crediario_mov_id'])) $trocaAplicada = true;
        }
        $trava = pedidoTravaMotivo($ped, $trocaAplicada);
        if ($trava !== null) return [409, ['code' => 'PEDIDO_TRAVADO', 'message' => $trava]];
        $avisos = [];
        if ((float)($ped['valor_sinal'] ?? 0) > 0) {
            $avisos[] = 'Pedido tinha sinal de R$ ' . number_format((float)$ped['valor_sinal'], 2, ',', '.')
                . ': devolva/acerte com o cliente (o cancelamento só registra, não estorna dinheiro).';
        }
        $st = $conn->prepare("UPDATE `{$p}pedidos` SET status = 'Cancelado', cancelado_em = NOW(),
            cancelado_por = ?, motivo_cancelamento = ? WHERE id = ?");
        $st->bind_param('isi', $usuarioId, $motivo, $id); $st->execute(); $st->close();
        $conn->query("UPDATE `{$p}pedidos_trocas` SET status = 'cancelada' WHERE pedido_id = {$id} AND status = 'disponivel'");
        pedidosHistoricoRegistrar($conn, $p, $id, null, 'cancelado', $motivo, $usuarioId);
        return [200, ['pedido_id' => $id, 'status' => 'Cancelado', 'avisos' => $avisos]];
    }
    case 'pedidos/receber': {
        // Pedido de estoque: recebimento parcial/total com entrada no
        // estoque pela APIv2 (ponte com Compras: mesmo caminho de
        // entrada; custo/fornecedor/previsão ficam no pedido).
        $id = (int)($body['pedido_id'] ?? 0);
        if (!$id) return $err('pedido_id obrigatório.');
        $st = $conn->prepare("SELECT * FROM `{$p}pedidos` WHERE id = ?");
        $st->bind_param('i', $id); $st->execute();
        $ped = $st->get_result()->fetch_assoc(); $st->close();
        if (!$ped) return $err('Pedido não encontrado.', 404);
        if ((string)$ped['tipo'] !== 'estoque') {
            return $err('Recebimento é do pedido de estoque. Pedido do cliente converte em venda/OS.');
        }
        $trava = pedidoTravaMotivo($ped);
        if ($trava !== null && (string)$ped['status'] !== 'Recebido') {
            return [409, ['code' => 'PEDIDO_TRAVADO', 'message' => $trava]];
        }
        $ped = pedidosRowWithItems($conn, $p, $ped);
        $recebimentos = is_array($body['itens'] ?? null) ? $body['itens'] : [];
        $porItem = [];
        foreach ($recebimentos as $r) {
            if (is_array($r) && !empty($r['item_id'])) $porItem[(int)$r['item_id']] = (float)($r['quantidade'] ?? 0);
        }
        $avisos = []; $recebidosAgora = 0;
        foreach ($ped['itens'] as $it) {
            $itemId = (int)$it['id'];
            $falta = max(0.0, (float)$it['quantidade'] - (float)($it['quantidade_recebida'] ?? 0));
            $qtd = $porItem[$itemId] ?? (!empty($body['receber_tudo']) ? $falta : 0.0);
            if ($qtd <= 0) continue;
            if ($qtd > $falta + 0.001) {
                return $err('Item "' . $it['descricao'] . '": recebimento maior que o que falta ('
                    . rtrim(rtrim(number_format($falta, 3, ',', '.'), '0'), ',') . ').');
            }
            $entradaEstoque = 0.0;
            if (!empty($it['produtos_id'])) {
                // Estoque da base é inteiro: entrada arredonda e avisa.
                $entrada = (int)round($qtd);
                if ($entrada > 0) {
                    $r = maposApiRequest($db, $cfg, $ctxFull, 'POST',
                        'produtos/' . (int)$it['produtos_id'] . '/estoque', ['quantidade' => $entrada]);
                    if (!$r['ok']) {
                        $avisos[] = 'Estoque do item "' . $it['descricao'] . '" não entrou (HTTP '
                            . $r['status'] . '); recebimento dele não foi registrado. Tente de novo.';
                        continue;
                    }
                    $entradaEstoque = (float)$entrada;
                    if (abs($entrada - $qtd) > 0.001) {
                        $avisos[] = 'Item "' . $it['descricao'] . '": estoque da base é inteiro, entraram '
                            . $entrada . ' un. (recebido ' . $qtd . ').';
                    }
                }
            } else {
                $avisos[] = 'Item sem produto vinculado recebido sem entrada de estoque: ' . $it['descricao'];
            }
            $st = $conn->prepare("UPDATE `{$p}pedidos_itens`
                SET quantidade_recebida = quantidade_recebida + ?, estoque_recebido = estoque_recebido + ?
                WHERE id = ?");
            $st->bind_param('ddi', $qtd, $entradaEstoque, $itemId); $st->execute(); $st->close();
            $recebidosAgora++;
        }
        if ($recebidosAgora === 0 && !$avisos) {
            return $err('Informe a quantidade recebida de ao menos um item (ou receber_tudo).');
        }
        $resumo = $conn->query("SELECT COALESCE(SUM(quantidade),0) AS pedida,
            COALESCE(SUM(quantidade_recebida),0) AS recebida FROM `{$p}pedidos_itens` WHERE pedido_id = {$id}");
        $tot = $resumo ? $resumo->fetch_assoc() : [];
        $completo = (float)($tot['recebida'] ?? 0) >= (float)($tot['pedida'] ?? 0) - 0.001
            && (float)($tot['pedida'] ?? 0) > 0;
        $statusNovo = $completo ? 'Recebido' : 'Recebido parcial';
        $conn->query("UPDATE `{$p}pedidos` SET status = '{$statusNovo}'"
            . ($completo ? ', recebido_em = NOW()' : '') . " WHERE id = {$id}");
        pedidosHistoricoRegistrar($conn, $p, $id, null, 'recebimento',
            $completo ? 'Recebimento completo.' : 'Recebimento parcial.', $usuarioId);
        return [200, ['pedido_id' => $id, 'status' => $statusNovo, 'completo' => $completo,
            'quantidade_pedida' => (float)($tot['pedida'] ?? 0),
            'quantidade_recebida' => (float)($tot['recebida'] ?? 0), 'avisos' => $avisos]];
    }
    case 'pedidos/historico': {
        $id = (int)($query['pedido_id'] ?? $body['pedido_id'] ?? 0);
        if (!$id) return $err('pedido_id obrigatório.');
        $rows = [];
        $st = $conn->prepare("SELECT h.*, u.nome AS usuario_nome FROM `{$p}pedidos_historico` h
            LEFT JOIN usuarios u ON u.idUsuarios = h.usuarios_id
            WHERE h.pedido_id = ? ORDER BY h.id DESC LIMIT 100");
        $st->bind_param('i', $id); $st->execute();
        $res = $st->get_result();
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        $st->close();
        return [200, ['pedido_id' => $id, 'historico' => $rows]];
    }
    case 'pedidos/exportar': {
        // Exporta a lista filtrada (CSV/XLS) — relatório fora da tela.
        $queryExport = $query;
        $queryExport['por_pagina'] = 200;
        $linhas = []; $paginaExp = 1;
        do {
            $queryExport['pagina'] = $paginaExp;
            $res = moduleApiPedidosBancada($db, $cfg, $ctx, 'pedidos/listar', 'GET', [], $queryExport);
            $pedidosExp = $res[1]['pedidos'] ?? [];
            foreach ($pedidosExp as $ped) {
                $linhas[] = [$ped['codigo'], $ped['tipo'], $ped['status'], $ped['clientes_id'] ?? '',
                    $ped['created_at'], $ped['prazo_entrega'] ?? '', $ped['validade_ate'] ?? '',
                    number_format((float)$ped['valor_bruto'], 2, ',', '.'),
                    number_format((float)$ped['valor_abatido'], 2, ',', '.'),
                    number_format((float)($ped['valor_desconto'] ?? 0), 2, ',', '.'),
                    number_format((float)($ped['valor_frete'] ?? 0), 2, ',', '.'),
                    number_format((float)($ped['valor_sinal'] ?? 0), 2, ',', '.'),
                    number_format((float)$ped['valor_liquido'], 2, ',', '.'),
                    !empty($ped['alertas']['atrasado']) ? 'ATRASADO' : '',
                    ($ped['origem_tipo'] ?? '') === 'site' ? 'Site' : ($ped['origem_tipo'] ?? ''),
                    ($ped['origem_tipo'] ?? '') === 'site' ? (int)($ped['origem_id'] ?? 0) : '',
                    !empty($ped['site']['anexos'])
                        ? implode(', ', array_map(static fn(array $a): string =>
                            (string)$a['nome'], $ped['site']['anexos'])) : ''];
            }
            $paginaExp++;
        } while (count($pedidosExp) === 200 && $paginaExp <= 25);
        $arquivo = pmExportarArquivo('pedidos-' . date('Y-m-d'),
            ['Código', 'Tipo', 'Status', 'Cliente/Fornecedor (id)', 'Criado em', 'Prazo', 'Validade',
             'Bruto', 'Abatido', 'Desconto', 'Frete', 'Sinal', 'Líquido', 'Alerta',
             'Origem', 'Pedido do site (nº)', 'Anexos do site'],
            $linhas, (string)($query['formato'] ?? $body['formato'] ?? 'csv'));
        return [200, $arquivo + ['linhas' => count($linhas)]];
    }
    case 'trocas/foto': {
        $trocaId = (int)($query['troca_id'] ?? $body['troca_id'] ?? 0);
        if (!$trocaId) return $err('troca_id obrigatório.');
        if ($method === 'POST') {
            $foto = (string)($body['foto_base64'] ?? '');
            if ($foto === '') return $err('Envie a foto do item devolvido.');
            $salva = pedidosTrocaFotoSalvar($conn, $p, $trocaId, $foto);
            if (!$salva['ok']) return $err($salva['erro']);
            // Estado/serial podem vir junto com a foto.
            $estado = mb_substr(trim((string)($body['estado_item'] ?? '')), 0, 40);
            $serial = mb_substr(trim((string)($body['serial_item'] ?? '')), 0, 120);
            if ($estado !== '' || $serial !== '') {
                $st = $conn->prepare("UPDATE `{$p}pedidos_trocas` SET
                    estado_item = COALESCE(NULLIF(?, ''), estado_item),
                    serial_item = COALESCE(NULLIF(?, ''), serial_item) WHERE id = ?");
                $st->bind_param('ssi', $estado, $serial, $trocaId); $st->execute(); $st->close();
            }
            return [200, ['troca_id' => $trocaId, 'foto_salva' => true]];
        }
        $st = $conn->prepare("SELECT mime, dados_base64 FROM `{$p}pedidos_trocas_fotos` WHERE troca_id = ? LIMIT 1");
        $st->bind_param('i', $trocaId); $st->execute();
        $foto = $st->get_result()->fetch_assoc(); $st->close();
        if (!$foto) return [404, ['code' => 'FOTO_NAO_ENCONTRADA', 'message' => 'Troca sem foto do item devolvido.']];
        return [200, ['troca_id' => $trocaId, 'mime' => $foto['mime'],
            'data_uri' => 'data:' . $foto['mime'] . ';base64,' . $foto['dados_base64']]];
    }
    case 'pedidos/importar_origem': {
        // OS/venda -> pedido (itens lidos pela APIv2 via Painel).
        $tipo = ($body['origem_tipo'] ?? '') === 'os' ? 'os' : 'venda';
        $origemId = (int)($body['origem_id'] ?? 0);
        if (!$origemId) return $err('origem_id obrigatório.');
        $plural = $tipo === 'os' ? 'os' : 'vendas';
        $det = maposApiRequest($db, $cfg, $ctxFull, 'GET', "{$plural}/{$origemId}");
        if (!$det['ok']) return [502, ['code' => 'MAPOS_API_ERROR', 'message' => 'Não foi possível ler a ' . strtoupper($tipo) . ' na base (HTTP ' . $det['status'] . ').']];
        $d = $det['data']['data'] ?? [];
        $itens = [];
        foreach ((array)($d['produtos'] ?? $d['itens'] ?? []) as $it) {
            $itens[] = ['produtos_id' => $it['produto_id'] ?? $it['produto']['id'] ?? $it['produtos_id'] ?? null,
                        'descricao' => $it['descricao'] ?? $it['produto']['descricao'] ?? 'Item',
                        'quantidade' => $it['quantidade'] ?? 1,
                        'preco_unitario' => $it['preco_unitario'] ?? $it['valor_unitario'] ?? $it['preco'] ?? 0];
        }
        foreach ((array)($d['servicos'] ?? []) as $it) {
            $itens[] = ['servicos_id' => $it['servico_id'] ?? $it['servico']['id'] ?? $it['servicos_id'] ?? null,
                        'descricao' => $it['descricao'] ?? $it['nome'] ?? $it['servico']['descricao'] ?? 'Serviço',
                        'categoria_item' => 'servico',
                        'quantidade' => $it['quantidade'] ?? 1,
                        'preco_unitario' => $it['preco_unitario'] ?? $it['valor_unitario'] ?? $it['preco'] ?? 0];
        }
        if (!$itens) return $err('Origem sem itens para importar.');
        $body['itens'] = $itens;
        $body['origem_tipo'] = $tipo; $body['origem_id'] = $origemId;
        $body['clientes_id'] = $body['clientes_id'] ?? ($d['cliente']['id'] ?? null);
        return moduleApiPedidosBancada($db, $cfg, $ctx, 'pedidos/criar', 'POST', $body, $query);
    }
    case 'pedidos/importar_para': {
        // Pedido/troca -> venda ou OS existente. CONVERSÃO ÚNICA (regra
        // do Edgar): já convertido recusa 409 indicando o destino.
        // Falha parcial não trava: itens lançados ficam marcados
        // (lancado_*), pendência registrada, retomar no MESMO destino
        // sem duplicar; só marca convertido após sucesso completo.
        $pedidoId = (int)($body['pedido_id'] ?? 0);
        $destTipo = ($body['destino_tipo'] ?? '') === 'os' ? 'os' : 'venda';
        $destId = (int)($body['destino_id'] ?? 0);
        if (!$pedidoId || !$destId) return $err('pedido_id e destino_id obrigatórios.');
        // Lock por pedido: clique duplo/requisição paralela não lança
        // item nem desconto duas vezes (conversão é única e idempotente).
        $lockNome = 'pm_pedido_' . $pedidoId;
        if (!baseDbLock($conn, $lockNome)) {
            return [409, ['code' => 'CONVERSION_IN_PROGRESS',
                'message' => 'Este pedido já está sendo convertido em outra tela. Aguarde e confira o resultado antes de tentar de novo.']];
        }
        $st = $conn->prepare("SELECT * FROM `{$p}pedidos` WHERE id = ?");
        $st->bind_param('i', $pedidoId); $st->execute();
        $ped = $st->get_result()->fetch_assoc(); $st->close();
        if (!$ped) { baseDbUnlock($conn, $lockNome); return $err('Pedido não encontrado.', 404); }
        if (in_array((string)$ped['tipo'], ['estoque', 'troca_fornecedor'], true)) {
            baseDbUnlock($conn, $lockNome);
            return $err($ped['tipo'] === 'estoque'
                ? 'Pedido de estoque não vira venda/OS (é reposição interna). Converta um pedido do cliente.'
                : 'Troca com fornecedor não vira venda/OS: confirme a troca para o produto voltar ao estoque.');
        }
        if (empty($ped['clientes_id'])) {
            baseDbUnlock($conn, $lockNome);
            return pedidosClienteObrigatorioErro('a conversão deste pedido (criado sem cliente)');
        }
        if (!empty($ped['cancelado_em']) || (string)$ped['status'] === 'Cancelado') {
            baseDbUnlock($conn, $lockNome);
            return [409, ['code' => 'PEDIDO_CANCELADO',
                'message' => 'Pedido ' . $ped['codigo'] . ' está cancelado e não converte. Duplique para um pedido novo.']];
        }
        if (pedidoJaConvertido($ped)) { $e = pedidoConvertidoErro($ped); baseDbUnlock($conn, $lockNome); return $e; }
        if (!empty($ped['destino_id']) && ((string)$ped['destino_tipo'] !== $destTipo || (int)$ped['destino_id'] !== $destId)) {
            baseDbUnlock($conn, $lockNome);
            return [409, ['code' => 'CONVERSION_PENDING',
                'message' => 'Conversão parcial pendente para ' . strtoupper((string)$ped['destino_tipo']) . ' #' . (int)$ped['destino_id']
                    . '. Retome nesse destino para não duplicar itens já lançados. ' . (string)($ped['conversao_pendencia'] ?? ''),
                'destino_tipo' => $ped['destino_tipo'], 'destino_id' => (int)$ped['destino_id']]];
        }
        if (!empty($ped['faturado_em']) && str_starts_with((string)$ped['tipo'], 'troca') && !$usuarioAdmin) {
            baseDbUnlock($conn, $lockNome);
            return $err('Pedido de troca já faturado: somente administrador pode editar.', 403);
        }
        // Reserva o destino já no início (pendência), sem marcar convertido.
        $st = $conn->prepare("UPDATE `{$p}pedidos` SET destino_tipo = ?, destino_id = ? WHERE id = ? AND convertido_em IS NULL");
        $st->bind_param('sii', $destTipo, $destId, $pedidoId); $st->execute(); $st->close();
        $ped = pedidosRowWithItems($conn, $p, $ped);
        $plural = $destTipo === 'os' ? 'os' : 'vendas';
        $avisos = []; $adicionados = 0; $falhas = 0;
        foreach ($ped['itens'] as $it) {
            if (!empty($it['lancado_em'])) continue; // já lançado: retomar sem duplicar
            $ehServico = ($it['categoria_item'] ?? 'produto') === 'servico' || !empty($it['servicos_id']);
            if ($ehServico && $destTipo !== 'os') {
                $falhas++; $avisos[] = 'Serviço "' . $it['descricao'] . '" só entra em OS, não em venda. Converta para OS.';
                continue;
            }
            if ($ehServico && empty($it['servicos_id'])) { $avisos[] = 'Serviço sem cadastro não importado: ' . $it['descricao']; continue; }
            if (!$ehServico && empty($it['produtos_id'])) { $avisos[] = 'Item sem produto cadastrado não importado: ' . $it['descricao']; continue; }
            // APIv2: o campo é 'preco' ('preco_unitario' é ignorado
            // e o item entrava pelo preço do cadastro).
            $r = $ehServico
                ? maposApiRequest($db, $cfg, $ctxFull, 'POST', "os/{$destId}/servicos", [
                    'servico_id' => (int)$it['servicos_id'], 'quantidade' => (float)$it['quantidade'],
                    'preco' => (float)$it['preco_unitario']])
                : maposApiRequest($db, $cfg, $ctxFull, 'POST', "{$plural}/{$destId}/produtos", [
                    'produto_id' => (int)$it['produtos_id'], 'quantidade' => (float)$it['quantidade'],
                    'preco' => (float)$it['preco_unitario']]);
            if ($r['ok']) {
                $adicionados++;
                $itemId = (int)$it['id'];
                $conn->query("UPDATE `{$p}pedidos_itens` SET lancado_em = NOW(), lancado_destino_tipo = '{$destTipo}', lancado_destino_id = {$destId} WHERE id = {$itemId}");
            } else { $falhas++; $avisos[] = 'Item ' . $it['descricao'] . ' não adicionado (HTTP ' . $r['status'] . ').'; }
        }
        if ($falhas > 0) {
            $pend = 'Conversão parcial: ' . $falhas . ' item(ns) falharam ao lançar em ' . strtoupper($destTipo) . ' #' . $destId . ' em ' . date('Y-m-d H:i:s') . '. Retome a importação no mesmo destino.';
            $st = $conn->prepare("UPDATE `{$p}pedidos` SET conversao_pendencia = ? WHERE id = ?");
            $st->bind_param('si', $pend, $pedidoId); $st->execute(); $st->close();
            baseDbUnlock($conn, $lockNome);
            return [200, ['pedido_id' => $pedidoId, 'destino_tipo' => $destTipo, 'destino_id' => $destId,
                          'itens_adicionados' => $adicionados, 'conversao_pendente' => true, 'avisos' => $avisos]];
        }
        // Crédito que abate na conversão: valor_abatido do pedido, ou o
        // crédito da troca vinculada (legado sem abatido). Crédito já
        // deixado como saldo a favor no crediário NUNCA abate de novo.
        $credito = (float)$ped['valor_abatido'];
        $resT = $conn->query("SELECT status, credito_destino, valor_credito FROM `{$p}pedidos_trocas` WHERE pedido_id = {$pedidoId}");
        $creditoTrocaConversao = 0.0;
        if ($resT) while ($tr = $resT->fetch_assoc()) {
            if ((string)$tr['status'] === 'creditada_crediario'
                || (string)($tr['credito_destino'] ?? 'conversao') === 'crediario') {
                $credito = max(0.0, $credito - (float)$tr['valor_credito']);
            } elseif ((string)$tr['status'] !== 'aplicada') {
                $creditoTrocaConversao += (float)$tr['valor_credito'];
            }
        }
        if ($credito <= 0 && $creditoTrocaConversao > 0) $credito = $creditoTrocaConversao;
        // Crédito só na conclusão e uma vez: retomada após pendência de
        // itens ainda não aplicou; convertido_em barra reaplicação.
        $desc = aplicarCreditoDesconto($db, $cfg, $ctxFull, $destTipo, $destId, $credito);
        if (!$desc['ok']) {
            // Desconto falhou: NÃO marca convertido (senão o crédito se
            // perde). Retomar no mesmo destino tenta só o desconto.
            $pend = 'Itens lançados em ' . strtoupper($destTipo) . ' #' . $destId
                . ', mas o crédito/desconto de R$ ' . number_format($credito, 2, ',', '.')
                . ' não foi aplicado em ' . date('Y-m-d H:i:s') . '. Retome a importação no mesmo destino.';
            $st = $conn->prepare("UPDATE `{$p}pedidos` SET conversao_pendencia = ? WHERE id = ?");
            $st->bind_param('si', $pend, $pedidoId); $st->execute(); $st->close();
            baseDbUnlock($conn, $lockNome);
            return [200, ['pedido_id' => $pedidoId, 'destino_tipo' => $destTipo, 'destino_id' => $destId,
                          'itens_adicionados' => $adicionados, 'conversao_pendente' => true,
                          'avisos' => array_merge($avisos, $desc['avisos'],
                              ['Crédito da troca ainda não abatido: retome a conversão neste mesmo destino.'])]];
        }
        $avisos = array_merge($avisos, $desc['avisos']);
        if (($desc['excesso'] ?? 0) > 0) {
            // Crédito maior que o total do destino: excesso fica saldo
            // a favor no crediário (idempotente por pedido).
            [$movExc, $resExc] = crediarioCreditarTroca($db, $inst, $conn, $p,
                (int)$ped['clientes_id'], null, $pedidoId,
                (int)round((float)$desc['excesso'] * 100), $usuarioId,
                'pedido-excesso-' . $pedidoId);
            $avisos[] = $movExc !== null
                ? 'Crédito maior que o total: excesso de R$ ' . number_format((float)$desc['excesso'], 2, ',', '.')
                    . ' ficou como saldo a favor no crediário do cliente.'
                : 'Crédito maior que o total: excesso de R$ ' . number_format((float)$desc['excesso'], 2, ',', '.')
                    . ' não abateu nem virou saldo (Crediário do Cliente não instalado nesta base).';
        }
        $nota = '[Painel Master] Pedido ' . $ped['codigo'] . ' (#' . $pedidoId . ', tipo ' . $ped['tipo'] . ') importado para esta '
              . strtoupper($destTipo) . ': ' . $adicionados . ' item(ns), valor bruto R$ ' . number_format((float)$ped['valor_bruto'], 2, ',', '.')
              . ($credito > 0 ? ', crédito/desconto de troca R$ ' . number_format($credito, 2, ',', '.') : '')
              . ', líquido R$ ' . number_format((float)$ped['valor_liquido'], 2, ',', '.') . '.';
        $avisos = array_merge($avisos, registrarRastreioNaBase($db, $cfg, $ctxFull, $destTipo, $destId, $nota));
        $st = $conn->prepare("UPDATE `{$p}pedidos` SET destino_tipo = ?, destino_id = ?, status = 'Importado', convertido_em = NOW(), convertido_por = ?, conversao_pendencia = NULL WHERE id = ? AND convertido_em IS NULL");
        $st->bind_param('siii', $destTipo, $destId, $usuarioId, $pedidoId); $st->execute(); $st->close();
        // Só troca cujo crédito abateu aqui vira 'aplicada'; a que ficou
        // como saldo a favor mantém 'creditada_crediario'.
        $conn->query("UPDATE `{$p}pedidos_trocas` SET destino_tipo = '{$destTipo}', destino_id = {$destId}, status = 'aplicada', applied_at = NOW() WHERE pedido_id = {$pedidoId} AND status <> 'creditada_crediario' AND COALESCE(credito_destino,'conversao') <> 'crediario'");
        baseDbUnlock($conn, $lockNome);
        return [200, ['pedido_id' => $pedidoId, 'destino_tipo' => $destTipo, 'destino_id' => $destId,
                      'itens_adicionados' => $adicionados, 'credito_abatido' => $credito,
                      'desconto' => $desc, 'rastreio' => $nota, 'avisos' => $avisos]];
    }
    case 'pedidos/converter_venda':
    case 'pedidos/converter_os': {
        // Conversão única p/ venda OU OS nova (itens + crédito da troca
        // abatendo no desconto, via pedidos/importar_para). Parcial
        // retoma no MESMO destino; destino de outro tipo = 409.
        $destTipoConv = $route === 'pedidos/converter_os' ? 'os' : 'venda';
        $pedidoId = (int)($body['pedido_id'] ?? 0);
        if (!$pedidoId) return $err('pedido_id obrigatório.');
        $st = $conn->prepare("SELECT * FROM `{$p}pedidos` WHERE id = ?");
        $st->bind_param('i', $pedidoId); $st->execute();
        $ped = $st->get_result()->fetch_assoc(); $st->close();
        if (!$ped) return $err('Pedido não encontrado.', 404);
        if (in_array((string)$ped['tipo'], ['estoque', 'troca_fornecedor'], true)) {
            return $err($ped['tipo'] === 'estoque'
                ? 'Pedido de estoque não vira venda/OS (é reposição interna). Converta um pedido do cliente.'
                : 'Troca com fornecedor não vira venda/OS: confirme a troca para o produto voltar ao estoque.');
        }
        if (pedidoJaConvertido($ped)) return pedidoConvertidoErro($ped);
        if (empty($ped['clientes_id'])) {
            return pedidosClienteObrigatorioErro('a conversão deste pedido (criado sem cliente)');
        }
        if (!empty($ped['destino_id'])) {
            if ((string)$ped['destino_tipo'] !== $destTipoConv) {
                return [409, ['code' => 'CONVERSION_PENDING',
                    'message' => 'Conversão parcial pendente para ' . strtoupper((string)$ped['destino_tipo'])
                        . ' #' . (int)$ped['destino_id'] . '. Retome nesse destino para não duplicar itens já lançados.',
                    'destino_tipo' => $ped['destino_tipo'], 'destino_id' => (int)$ped['destino_id']]];
            }
            $body['destino_tipo'] = $destTipoConv; $body['destino_id'] = (int)$ped['destino_id'];
            $res = moduleApiPedidosBancada($db, $cfg, $ctx, 'pedidos/importar_para', 'POST', $body, $query);
            $res[1][$destTipoConv === 'os' ? 'os_id' : 'venda_id'] = (int)$ped['destino_id'];
            return $res;
        }
        if ($destTipoConv === 'os') {
            $corpoOs = ['cliente_id' => (int)$ped['clientes_id'],
                'data_final' => date('Y-m-d', strtotime('+7 days')),
                'descricao_produto' => mb_substr('Pedido ' . $ped['codigo'] . ' convertido pelo Painel Master', 0, 200),
                'observacoes' => '[Painel Master] OS criada da conversão do pedido ' . $ped['codigo'] . ' (#' . $pedidoId . ').'];
            if ($usuarioId > 0) $corpoOs['tecnico_id'] = $usuarioId;
            $r = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'os', $corpoOs);
            $destIdConv = (int)($r['data']['data']['id'] ?? 0);
            if (!$r['ok'] || !$destIdConv) return [502, ['code' => 'MAPOS_API_ERROR', 'message' => 'Falha ao criar OS na base (HTTP ' . $r['status'] . ').']];
        } else {
            $r = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'vendas', ['cliente_id' => (int)$ped['clientes_id']]);
            $destIdConv = (int)($r['data']['data']['id'] ?? 0);
            if (!$r['ok'] || !$destIdConv) return [502, ['code' => 'MAPOS_API_ERROR', 'message' => 'Falha ao criar venda na base (HTTP ' . $r['status'] . ').']];
        }
        $body['destino_tipo'] = $destTipoConv; $body['destino_id'] = $destIdConv;
        $res = moduleApiPedidosBancada($db, $cfg, $ctx, 'pedidos/importar_para', 'POST', $body, $query);
        $res[1][$destTipoConv === 'os' ? 'os_id' : 'venda_id'] = $destIdConv;
        return $res;
    }
    case 'pedidos/verificar_faturamento': {
        // Detecta faturamento da venda/OS vinculada e trava a troca
        // (edição só por admin a partir daí).
        $pedidoId = (int)($body['pedido_id'] ?? $query['pedido_id'] ?? 0);
        $st = $conn->prepare("SELECT * FROM `{$p}pedidos` WHERE id = ?");
        $st->bind_param('i', $pedidoId); $st->execute();
        $ped = $st->get_result()->fetch_assoc(); $st->close();
        if (!$ped || empty($ped['destino_id'])) return $err('Pedido sem destino vinculado.', 404);
        $plural = $ped['destino_tipo'] === 'os' ? 'os' : 'vendas';
        $det = maposApiRequest($db, $cfg, $ctxFull, 'GET', "{$plural}/" . (int)$ped['destino_id']);
        $d = $det['data']['data'] ?? [];
        $faturado = !empty($d['faturado']) || in_array(strtolower((string)($d['status']['nome'] ?? $d['status'] ?? '')), ['faturado', 'faturada'], true);
        if ($faturado && empty($ped['faturado_em'])) {
            $conn->query("UPDATE `{$p}pedidos` SET faturado_em = NOW(), status = 'Faturado' WHERE id = {$pedidoId}");
            $conn->query("UPDATE `{$p}pedidos_trocas` SET faturado_em = NOW() WHERE pedido_id = {$pedidoId}");
        }
        return [200, ['pedido_id' => $pedidoId, 'faturado' => $faturado,
                      'edicao_somente_admin' => $faturado && str_starts_with((string)$ped['tipo'], 'troca')]];
    }
    case 'trocas/listar': {
        $where = []; $types = ''; $params = [];
        if (!empty($query['tipo'])) { $where[] = 'tipo = ?'; $types .= 's'; $params[] = (string)$query['tipo']; }
        if (!empty($query['status'])) { $where[] = 'status = ?'; $types .= 's'; $params[] = (string)$query['status']; }
        if (!empty($query['clientes_id'])) { $where[] = 'clientes_id = ?'; $types .= 'i'; $params[] = (int)$query['clientes_id']; }
        $ini = pmDataOuNull($query['inicio'] ?? null); $fim = pmDataOuNull($query['fim'] ?? null);
        if ($ini) { $where[] = 'created_at >= ?'; $types .= 's'; $params[] = $ini . ' 00:00:00'; }
        if ($fim) { $where[] = 'created_at <= ?'; $types .= 's'; $params[] = $fim . ' 23:59:59'; }
        $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $st = $conn->prepare("SELECT COUNT(*) AS n FROM `{$p}pedidos_trocas`{$whereSql}");
        if ($params) $st->bind_param($types, ...$params);
        $st->execute(); $total = (int)($st->get_result()->fetch_assoc()['n'] ?? 0); $st->close();
        $porPagina = max(1, min(200, (int)($query['por_pagina'] ?? 200)));
        $pagina = max(1, (int)($query['pagina'] ?? 1));
        $offset = ($pagina - 1) * $porPagina;
        $st = $conn->prepare("SELECT * FROM `{$p}pedidos_trocas`{$whereSql} ORDER BY id DESC LIMIT {$porPagina} OFFSET {$offset}");
        if ($params) $st->bind_param($types, ...$params);
        $st->execute();
        $rows = []; $res = $st->get_result();
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        $st->close();
        return [200, ['trocas' => $rows, 'total' => $total, 'pagina' => $pagina,
            'por_pagina' => $porPagina, 'paginas' => max(1, (int)ceil($total / $porPagina))]];
    }
    case 'pedidos/clientes': {
        // Busca rápida de clientes p/ o combobox do Pedidos (nome,
        // documento, telefone/celular/e-mail — busca da APIv2), com
        // resumo pronto p/ exibir sem rolar. Termômetro do crediário
        // quando instalado (ponto discreto, nunca em documento).
        $busca = trim((string)($query['busca'] ?? ''));
        $path = 'clientes?pagina=1&por_pagina=20' . ($busca !== '' ? '&busca=' . urlencode($busca) : '');
        $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', $path);
        if (!$r['ok']) return [502, ['code' => 'MAPOS_API_ERROR', 'message' => 'Falha ao buscar clientes na base (HTTP ' . $r['status'] . ').']];
        $lista = is_array($r['data']['data'] ?? null) ? $r['data']['data'] : [];
        if (function_exists('crediarioInstalado') && crediarioInstalado($db, $instId)) {
            try {
                ensureCrediarioSchema($conn, $p);
                $lista = crediarioEnriquecerClientes($conn, $p, crediarioConfig($db, $inst), $lista);
            } catch (Throwable $e) { /* termômetro é acessório */ }
        }
        $clientes = [];
        foreach ($lista as $c) {
            $e = is_array($c['endereco'] ?? null) ? $c['endereco'] : [];
            $end = trim(implode(', ', array_filter([
                trim((string)($e['rua'] ?? '') . (!empty($e['numero']) ? ', ' . $e['numero'] : '')),
                (string)($e['bairro'] ?? ''),
                trim((string)($e['cidade'] ?? '') . (!empty($e['estado']) ? '/' . $e['estado'] : '')),
            ])));
            $clientes[] = [
                'id' => (int)($c['id'] ?? 0),
                'nome' => (string)($c['nome'] ?? ''),
                'documento' => (string)($c['documento'] ?? ''),
                'telefone' => (string)($c['celular'] ?? '') !== '' ? (string)$c['celular'] : (string)($c['telefone'] ?? ''),
                'email' => (string)($c['email'] ?? ''),
                'endereco_resumo' => $end,
                'fornecedor' => !empty($c['fornecedor']),
                'termometro' => $c['crediario']['termometro'] ?? null,
            ];
        }
        return [200, ['clientes' => $clientes, 'busca' => $busca]];
    }
    case 'pedidos/produtos': {
        $busca = trim((string)($query['busca'] ?? ''));
        $path = 'produtos?pagina=1&por_pagina=20' . ($busca !== '' ? '&busca=' . urlencode($busca) : '');
        $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', $path);
        if (!$r['ok']) return [502, ['code' => 'MAPOS_API_ERROR', 'message' => 'Falha ao buscar produtos na base (HTTP ' . $r['status'] . ').']];
        // Reserva: itens de pedidos abertos/aprovados ainda não
        // convertidos/cancelados seguram estoque na busca.
        $reservas = [];
        $resR = $conn->query("SELECT i.produtos_id, COALESCE(SUM(i.quantidade),0) AS reservado
            FROM `{$p}pedidos_itens` i JOIN `{$p}pedidos` pd ON pd.id = i.pedido_id
            WHERE i.produtos_id IS NOT NULL AND pd.convertido_em IS NULL
              AND pd.cancelado_em IS NULL AND pd.status IN ('Aberto','Aprovado','Em Cotacao','Aguardando aprovação')
              AND pd.tipo IN ('cliente','troca_cliente')
            GROUP BY i.produtos_id");
        if ($resR) while ($rrow = $resR->fetch_assoc()) {
            $reservas[(int)$rrow['produtos_id']] = (float)$rrow['reservado'];
        }
        $produtos = [];
        foreach ((array)($r['data']['data'] ?? []) as $pr) {
            $estoque = isset($pr['estoque']) ? (float)$pr['estoque'] : null;
            $reservado = $reservas[(int)($pr['id'] ?? 0)] ?? 0.0;
            $produtos[] = [
                'id' => (int)($pr['id'] ?? 0),
                'descricao' => (string)($pr['descricao'] ?? $pr['nome'] ?? ''),
                'preco_venda' => (float)($pr['preco_venda'] ?? 0),
                'preco_custo' => (float)($pr['preco_custo'] ?? $pr['preco_compra'] ?? 0),
                'estoque' => $estoque,
                'reservado' => $reservado,
                'disponivel' => $estoque === null ? null : $estoque - $reservado,
                'sem_estoque' => $estoque !== null && ($estoque - $reservado) <= 0,
            ];
        }
        return [200, ['produtos' => $produtos, 'busca' => $busca]];
    }
    case 'pedidos/servicos': {
        // Busca rápida de serviços p/ o item novo da troca (converter
        // para OS). Só apresentação na tela; dados pela APIv2.
        $busca = trim((string)($query['busca'] ?? ''));
        $path = 'servicos?pagina=1&por_pagina=20' . ($busca !== '' ? '&busca=' . urlencode($busca) : '');
        $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', $path);
        if (!$r['ok']) return [502, ['code' => 'MAPOS_API_ERROR', 'message' => 'Falha ao buscar serviços na base (HTTP ' . $r['status'] . ').']];
        $servicos = [];
        foreach ((array)($r['data']['data'] ?? []) as $sv) {
            $servicos[] = [
                'id' => (int)($sv['id'] ?? 0),
                'descricao' => (string)($sv['nome'] ?? $sv['descricao'] ?? ''),
                'preco_venda' => (float)($sv['preco'] ?? $sv['preco_venda'] ?? 0),
                'estoque' => null,
            ];
        }
        return [200, ['servicos' => $servicos, 'busca' => $busca]];
    }
    case 'trocas/origem_itens': {
        // Modal "sei a venda/OS": itens e serviços da origem p/
        // selecionar o que é troca/devolução (qtd/valor do item são
        // a base, editável na tela). Leitura pela APIv2 via Painel.
        $origemTipo = trim((string)($query['origem_tipo'] ?? $body['origem_tipo'] ?? ''));
        $origemId = (int)($query['origem_id'] ?? $body['origem_id'] ?? 0);
        if (!in_array($origemTipo, ['venda', 'os'], true) || !$origemId) {
            return $err('Informe se a origem é venda ou OS e o número dela.');
        }
        $plural = $origemTipo === 'os' ? 'os' : 'vendas';
        $det = maposApiRequest($db, $cfg, $ctxFull, 'GET', "{$plural}/{$origemId}");
        if (!$det['ok']) {
            return (int)$det['status'] === 404
                ? [404, ['code' => 'ORIGEM_NAO_ENCONTRADA',
                    'message' => strtoupper($origemTipo) . ' #' . $origemId . ' não encontrada na base. Confira o número ou faça a troca sem venda/OS.']]
                : [502, ['code' => 'MAPOS_API_ERROR',
                    'message' => 'Não foi possível ler a ' . strtoupper($origemTipo) . ' na base (HTTP ' . $det['status'] . '). Tente de novo ou faça a troca sem origem.']];
        }
        $d = is_array($det['data']['data'] ?? null) ? $det['data']['data'] : [];
        $itens = [];
        foreach ((array)($d['produtos'] ?? $d['itens'] ?? []) as $it) {
            if (!is_array($it)) continue;
            $qtd = max(0.01, (float)($it['quantidade'] ?? 1));
            $preco = max(0, (float)($it['preco_unitario'] ?? $it['valor_unitario'] ?? $it['preco'] ?? 0));
            $itens[] = ['tipo' => 'produto',
                'produtos_id' => !empty($it['produto_id']) ? (int)$it['produto_id']
                    : (!empty($it['produtos_id']) ? (int)$it['produtos_id']
                    : (!empty($it['produto']['id']) ? (int)$it['produto']['id'] : null)),
                'servicos_id' => null,
                'descricao' => (string)($it['descricao'] ?? $it['produto']['descricao'] ?? 'Produto'),
                'quantidade' => $qtd, 'preco_unitario' => $preco,
                'subtotal' => round($qtd * $preco, 2)];
        }
        foreach ((array)($d['servicos'] ?? []) as $it) {
            if (!is_array($it)) continue;
            $qtd = max(0.01, (float)($it['quantidade'] ?? 1));
            $preco = max(0, (float)($it['preco_unitario'] ?? $it['valor_unitario'] ?? $it['preco'] ?? 0));
            $itens[] = ['tipo' => 'servico', 'produtos_id' => null,
                'servicos_id' => !empty($it['servico_id']) ? (int)$it['servico_id']
                    : (!empty($it['servicos_id']) ? (int)$it['servicos_id']
                    : (!empty($it['servico']['id']) ? (int)$it['servico']['id'] : null)),
                'descricao' => (string)($it['descricao'] ?? $it['nome'] ?? $it['servico']['descricao'] ?? 'Serviço'),
                'quantidade' => $qtd, 'preco_unitario' => $preco,
                'subtotal' => round($qtd * $preco, 2)];
        }
        $clienteOrigem = is_array($d['cliente'] ?? null) ? $d['cliente'] : [];
        return [200, ['origem_tipo' => $origemTipo, 'origem_id' => $origemId,
            'cliente' => ['id' => (int)($clienteOrigem['id'] ?? 0),
                          'nome' => (string)($clienteOrigem['nome'] ?? '')],
            'itens' => $itens,
            'total' => round(array_sum(array_column($itens, 'subtotal')), 2)]];
    }
    case 'trocas/ultimas_vendas': {
        // Últimas vendas do produto (data, forma de pagamento, cliente)
        // p/ localizar a venda de origem da troca. A APIv2 não expõe
        // itens nem forma de pagamento da venda: leitura agregada
        // SOMENTE-LEITURA do Painel nas tabelas nativas (mesma exceção
        // documentada dos Relatórios), sem escrita e sem credencial
        // no módulo.
        $prodId = (int)($query['produto_id'] ?? $body['produto_id'] ?? 0);
        if (!$prodId) return $err('produto_id obrigatório.');
        $limite = max(1, min(20, (int)($query['limite'] ?? 10)));
        $sql = "SELECT v.idVendas AS venda_id, v.dataVenda AS data_venda, v.status,
                       v.faturado, v.valorTotal AS total_venda,
                       c.idClientes AS cliente_id, c.nomeCliente AS cliente_nome,
                       c.documento AS cliente_documento,
                       iv.quantidade, iv.preco AS preco_item, iv.subTotal AS subtotal_item,
                       l.forma_pgto, l.baixado, l.data_pagamento
                  FROM itens_de_vendas iv
                  JOIN vendas v ON v.idVendas = iv.vendas_id
                  LEFT JOIN clientes c ON c.idClientes = v.clientes_id
                  LEFT JOIN lancamentos l ON l.idLancamentos = v.lancamentos_id
                 WHERE iv.produtos_id = ?
                 ORDER BY v.dataVenda DESC, v.idVendas DESC
                 LIMIT {$limite}";
        $st = $conn->prepare($sql);
        if (!$st) return [502, ['code' => 'BASE_DB_ERROR', 'message' => 'Não foi possível consultar as vendas do produto na base.']];
        $st->bind_param('i', $prodId); $st->execute();
        $vendas = [];
        $res = $st->get_result();
        while ($row = $res->fetch_assoc()) {
            $forma = trim((string)($row['forma_pgto'] ?? ''));
            $vendas[] = [
                'venda_id' => (int)$row['venda_id'],
                'data_venda' => $row['data_venda'],
                'status' => (string)$row['status'],
                'faturado' => (int)$row['faturado'] === 1,
                'cliente' => ['id' => (int)($row['cliente_id'] ?? 0), 'nome' => (string)($row['cliente_nome'] ?? ''),
                              'documento' => (string)($row['cliente_documento'] ?? '')],
                'quantidade' => (float)$row['quantidade'],
                'preco_item' => (float)$row['preco_item'],
                'subtotal_item' => (float)$row['subtotal_item'],
                'total_venda' => (float)$row['total_venda'],
                'forma_pagamento' => $forma !== '' ? $forma : null,
                'pagamento_baixado' => isset($row['baixado']) ? (int)$row['baixado'] === 1 : null,
                'data_pagamento' => $row['data_pagamento'] ?? null,
            ];
        }
        $st->close();
        return [200, ['produto_id' => $prodId, 'vendas' => $vendas,
                      'aviso' => $vendas ? null : 'Nenhuma venda deste produto encontrada. A troca pode ser gerada normalmente, sem venda de origem.']];
    }
    case 'trocas/criar': {
        // Troca do cliente exige cliente sempre; origem venda/OS é
        // opcional (com origem, completa cliente/valor pago e rastreia;
        // sem origem, gera normalmente). Crédito do cliente: abate na
        // conversão/aplicação OU fica saldo a favor no crediário.
        // Troca com fornecedor é básica: lista produtos
        // (pedidos/produtos) e a confirmação devolve ao estoque.
        $tipoBruto = trim((string)($body['tipo'] ?? ''));
        if ($tipoBruto !== '' && !in_array($tipoBruto, ['cliente', 'fornecedor'], true)) {
            return $err('Tipo de troca inválido: use cliente ou fornecedor.');
        }
        $tipo = $tipoBruto !== '' ? $tipoBruto : 'cliente';
        // Troca simples: cliente + valor base bastam; item devolvido
        // é opcional (descrição livre ou itens da venda/OS de origem).
        $itemDev = mb_substr(trim((string)($body['item_devolvido'] ?? '')), 0, 200);
        $clienteId = !empty($body['clientes_id']) ? (int)$body['clientes_id'] : null;
        $prodId = !empty($body['produtos_id']) ? (int)$body['produtos_id'] : null;
        $retornar = array_key_exists('retornar_estoque', $body)
            ? (!empty($body['retornar_estoque']) ? 1 : 0)
            : ($tipo === 'fornecedor' ? 1 : 0);
        $qtdTroca = max(0.01, (float)($body['quantidade'] ?? 1));
        $credito = max(0, (float)($body['valor_credito'] ?? 0));
        $creditoDestino = trocaCreditoDestinoNormalizar($body['credito_destino'] ?? null);
        $obs = (string)($body['observacoes'] ?? '');
        // Itens selecionados no modal da venda/OS de origem: qtd/valor
        // de cada um (editados na tela) somam o valor base se ele não
        // foi informado; a lista fica no rastreio da troca.
        $itensOrigem = [];
        foreach ((array)($body['itens_origem'] ?? []) as $io) {
            if (!is_array($io)) continue;
            $qtdIo = max(0.01, (float)($io['quantidade'] ?? 1));
            $valorIo = max(0, (float)($io['preco_unitario'] ?? $io['valor'] ?? 0));
            $itensOrigem[] = ['tipo' => ($io['tipo'] ?? 'produto') === 'servico' ? 'servico' : 'produto',
                'produtos_id' => !empty($io['produtos_id']) ? (int)$io['produtos_id'] : null,
                'servicos_id' => !empty($io['servicos_id']) ? (int)$io['servicos_id'] : null,
                'descricao' => mb_substr(trim((string)($io['descricao'] ?? 'Item')), 0, 180),
                'quantidade' => $qtdIo, 'preco_unitario' => $valorIo,
                'subtotal' => round($qtdIo * $valorIo, 2)];
        }
        if ($itensOrigem) {
            if ($credito <= 0) $credito = round(array_sum(array_column($itensOrigem, 'subtotal')), 2);
            if ($itemDev === '') {
                $itemDev = mb_substr(implode('; ', array_map(
                    fn($io) => $io['quantidade'] . 'x ' . $io['descricao'], $itensOrigem)), 0, 200);
            }
            $obs = trim($obs . "\n[Painel Master] Devolução da origem: " . implode('; ', array_map(
                fn($io) => $io['quantidade'] . 'x ' . $io['descricao'] . ' (R$ '
                    . number_format($io['subtotal'], 2, ',', '.') . ')', $itensOrigem)) . '.');
            // Um produto só selecionado já vincula o retorno ao estoque.
            if (!$prodId && count($itensOrigem) === 1 && $itensOrigem[0]['produtos_id']) {
                $prodId = $itensOrigem[0]['produtos_id'];
                $qtdTroca = $itensOrigem[0]['quantidade'];
            }
        }
        if ($itemDev === '') $itemDev = 'Item devolvido';
        // Finalizar (troca simples): saldo de troca p/ uso futuro OU
        // converter já em venda/OS nova com o item novo informado.
        $finalizar = trim((string)($body['finalizar'] ?? ''));
        if ($finalizar !== '' && !in_array($finalizar, ['saldo', 'converter_venda', 'converter_os'], true)) {
            return $err('Finalização inválida: escolha saldo de troca ou converter para venda/OS.');
        }
        if ($finalizar === 'saldo') $creditoDestino = 'crediario';
        if (str_starts_with($finalizar, 'converter_')) $creditoDestino = 'conversao';
        if ($finalizar !== '' && $credito <= 0) {
            return $err('Informe o valor base da troca (valor do produto devolvido).');
        }
        $uuidTroca = mb_substr(trim((string)($body['uuid'] ?? '')), 0, 64);
        // Origem opcional: origem_tipo venda|os + origem_id
        // (legado venda_origem_id continua valendo).
        $origemTipo = trim((string)($body['origem_tipo'] ?? '')) ?: null;
        $origemId = !empty($body['origem_id']) ? (int)$body['origem_id'] : null;
        $vendaOrigemId = !empty($body['venda_origem_id']) ? (int)$body['venda_origem_id'] : null;
        if ($vendaOrigemId) { $origemTipo = 'venda'; $origemId = $vendaOrigemId; }
        if ($origemTipo !== null && !in_array($origemTipo, ['venda', 'os'], true)) {
            return $err('Origem inválida: escolha venda ou OS, ou deixe a origem em branco (é opcional).');
        }
        if ($origemTipo !== null && !$origemId) {
            return $err('Informe o número da ' . strtoupper($origemTipo) . ' de origem, ou deixe a origem em branco (é opcional).');
        }
        if ($origemTipo === null && $origemId) {
            return $err('Informe se a origem é venda ou OS, ou limpe o número da origem (é opcional).');
        }
        $valorPagoOrigem = max(0, (float)($body['valor_pago_origem'] ?? 0));
        if ($origemTipo === 'venda') {
            $stV = $conn->prepare("SELECT v.idVendas, v.clientes_id, iv.preco FROM vendas v
                LEFT JOIN itens_de_vendas iv ON iv.vendas_id = v.idVendas AND iv.produtos_id = ?
                WHERE v.idVendas = ? LIMIT 1");
            $prodBusca = $prodId ?? 0;
            $stV->bind_param('ii', $prodBusca, $origemId); $stV->execute();
            $venda = $stV->get_result()->fetch_assoc(); $stV->close();
            if (!$venda) return $err('Venda de origem #' . $origemId . ' não encontrada na base. Confira o número ou gere a troca sem venda de origem.', 404);
            if (!$clienteId && !empty($venda['clientes_id'])) $clienteId = (int)$venda['clientes_id'];
            if ($valorPagoOrigem <= 0 && !empty($venda['preco'])) $valorPagoOrigem = (float)$venda['preco'];
            $obs = trim($obs . "
[Painel Master] Troca vinculada à venda de origem #" . $origemId . '.');
        } elseif ($origemTipo === 'os') {
            $rOs = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'os/' . $origemId);
            if (!$rOs['ok']) {
                return (int)$rOs['status'] === 404
                    ? $err('OS de origem #' . $origemId . ' não encontrada na base. Confira o número ou gere a troca sem OS de origem.', 404)
                    : [502, ['code' => 'MAPOS_API_ERROR', 'message' => 'Não foi possível ler a OS de origem na base (HTTP ' . $rOs['status'] . '). Tente de novo ou gere a troca sem origem.']];
            }
            $osOrigem = $rOs['data']['data'] ?? [];
            if (!$clienteId && !empty($osOrigem['cliente']['id'])) $clienteId = (int)$osOrigem['cliente']['id'];
            $obs = trim($obs . "
[Painel Master] Troca vinculada à OS de origem #" . $origemId . '.');
        }
        if ($tipo === 'cliente' && !$clienteId) {
            return pedidosClienteObrigatorioErro('a troca do cliente');
        }
        if ($creditoDestino === 'crediario') {
            if ($tipo !== 'cliente') {
                return $err('Saldo a favor no crediário só vale para troca do cliente.');
            }
            if ($credito <= 0) return $err('Informe o valor do crédito da troca para deixar como saldo a favor no crediário.');
            if (!crediarioInstalado($db, $instId)) {
                return [422, ['code' => 'CREDIARIO_NAO_INSTALADO',
                    'message' => 'Para deixar o crédito da troca como saldo de troca, instale/ative o módulo '
                        . 'Crediário do Cliente nesta base — ou escolha abater o crédito na conversão para venda/OS.']];
            }
        }
        $clienteNome = null; $avisosTroca = [];
        if ($tipo === 'cliente' && $clienteId) {
            $rCli = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'clientes/' . $clienteId);
            if ($rCli['ok']) $clienteNome = (string)($rCli['data']['data']['nome'] ?? '') ?: null;
            elseif ((int)$rCli['status'] === 404) {
                return [422, ['code' => 'CLIENTE_NAO_ENCONTRADO',
                    'message' => 'Cliente #' . $clienteId . ' não encontrado na base. Selecione o cliente de novo (busca por nome/documento).']];
            } else {
                $avisosTroca[] = 'Não foi possível confirmar o cliente na base agora (HTTP ' . $rCli['status'] . '); confira o vínculo depois.';
            }
        }
        if (str_starts_with($finalizar, 'converter_')) {
            // Converter já: pedido de troca com o item novo + conversão
            // única existente (item lançado na venda/OS aberta, crédito
            // abatido no desconto, excesso vira saldo de troca).
            $destConv = $finalizar === 'converter_os' ? 'os' : 'venda';
            $novo = is_array($body['novo_item'] ?? null) ? $body['novo_item'] : [];
            $novoCategoria = ($novo['categoria_item'] ?? $novo['tipo'] ?? 'produto') === 'servico'
                ? 'servico' : 'produto';
            $novoProdId = !empty($novo['produtos_id']) ? (int)$novo['produtos_id'] : null;
            $novoServId = !empty($novo['servicos_id']) ? (int)$novo['servicos_id'] : null;
            $novoDesc = mb_substr(trim((string)($novo['descricao'] ?? '')), 0, 180);
            $novoQtd = max(0.01, (float)($novo['quantidade'] ?? 1));
            $novoPreco = max(0, (float)($novo['preco_unitario'] ?? $novo['preco'] ?? 0));
            if ($novoCategoria === 'servico' && $destConv !== 'os') {
                return $err('Serviço novo só entra em OS. Converta para OS ou escolha um produto para a venda.');
            }
            if ($novoCategoria === 'produto' && !$novoProdId) {
                return $err('Selecione o produto novo da troca (busca por nome) para abrir a ' . strtoupper($destConv) . ' com ele já informado.');
            }
            if ($novoCategoria === 'servico' && !$novoServId) {
                return $err('Selecione o serviço novo da troca (busca por nome) para abrir a OS com ele já informado.');
            }
            if ($novoDesc === '') $novoDesc = $novoCategoria === 'servico' ? 'Serviço' : 'Produto';
            $criado = moduleApiPedidosBancada($db, $cfg, $ctx, 'pedidos/criar', 'POST', [
                'tipo' => 'troca_cliente', 'clientes_id' => $clienteId,
                'origem_tipo' => $origemTipo, 'origem_id' => $origemId,
                'credito_destino' => 'abater_conversao',
                'valor_abatido' => $credito, 'aprovar_agora' => true,
                'observacoes' => $obs, 'uuid' => $uuidTroca !== '' ? $uuidTroca : null,
                'usuario_id' => $usuarioId, 'usuario_admin' => $usuarioAdmin,
                'itens' => [['produtos_id' => $novoProdId, 'servicos_id' => $novoServId,
                             'categoria_item' => $novoCategoria, 'descricao' => $novoDesc,
                             'quantidade' => $novoQtd, 'preco_unitario' => $novoPreco]],
                'troca' => ['item_devolvido' => $itemDev, 'produtos_id' => $prodId,
                            'retornar_estoque' => (bool)$retornar, 'quantidade' => $qtdTroca,
                            'valor_credito' => $credito, 'credito_destino' => 'conversao',
                            'origem_tipo' => $origemTipo, 'origem_id' => $origemId,
                            'venda_origem_id' => $vendaOrigemId,
                            'valor_pago_origem' => $valorPagoOrigem],
            ], $query);
            if ((int)$criado[0] >= 400) return $criado;
            $pedidoConvId = (int)($criado[1]['pedido_id'] ?? 0);
            $conv = moduleApiPedidosBancada($db, $cfg, $ctx,
                $destConv === 'os' ? 'pedidos/converter_os' : 'pedidos/converter_venda',
                'POST', ['pedido_id' => $pedidoConvId,
                         'usuario_id' => $usuarioId, 'usuario_admin' => $usuarioAdmin], $query);
            $destIdConv = (int)($conv[1][$destConv === 'os' ? 'os_id' : 'venda_id']
                ?? $conv[1]['destino_id'] ?? 0);
            if ((int)$conv[0] >= 400 && ($conv[1]['code'] ?? '') === 'ALREADY_CONVERTED') {
                // Repetir a mesma troca: devolve o destino já gerado.
                return [200, ['troca_id' => $criado[1]['troca_id'] ?? null,
                    'pedido_id' => $pedidoConvId, 'status' => 'aplicada',
                    'ja_convertida' => true, 'destino_tipo' => $destConv,
                    'destino_id' => (int)($conv[1]['destino_id'] ?? 0),
                    ($destConv === 'os' ? 'os_id' : 'venda_id') => (int)($conv[1]['destino_id'] ?? 0),
                    'credito_destino' => 'conversao', 'avisos' => $avisosTroca]];
            }
            if ((int)$conv[0] >= 400) {
                return [(int)$conv[0], ($conv[1] ?? []) + [
                    'pedido_id' => $pedidoConvId, 'troca_id' => $criado[1]['troca_id'] ?? null]];
            }
            // Item devolvido volta ao estoque uma vez (flag na troca).
            $avisosConv = array_merge($avisosTroca, (array)($conv[1]['avisos'] ?? []));
            $trocaConvId = (int)($criado[1]['troca_id'] ?? 0);
            if ($trocaConvId && $retornar && $prodId && empty($conv[1]['conversao_pendente'])) {
                $stE = $conn->prepare("SELECT estoque_retornado FROM `{$p}pedidos_trocas` WHERE id = ?");
                $stE->bind_param('i', $trocaConvId); $stE->execute();
                $rowE = $stE->get_result()->fetch_assoc(); $stE->close();
                if (empty($rowE['estoque_retornado'])) {
                    $rEst = maposApiRequest($db, $cfg, $ctxFull, 'POST',
                        'produtos/' . $prodId . '/estoque', ['quantidade' => $qtdTroca]);
                    if ($rEst['ok']) {
                        $conn->query("UPDATE `{$p}pedidos_trocas` SET estoque_retornado = 1 WHERE id = {$trocaConvId}");
                    } else {
                        $avisosConv[] = 'Item devolvido ainda não voltou ao estoque (HTTP '
                            . $rEst['status'] . '): ajuste o estoque do produto na base.';
                    }
                }
            }
            return [201, ['troca_id' => $criado[1]['troca_id'] ?? null,
                'pedido_id' => $pedidoConvId, 'status' => 'aplicada',
                'credito_destino' => 'conversao',
                'destino_tipo' => $destConv, 'destino_id' => $destIdConv,
                ($destConv === 'os' ? 'os_id' : 'venda_id') => $destIdConv,
                'itens_adicionados' => $conv[1]['itens_adicionados'] ?? null,
                'credito_abatido' => $conv[1]['credito_abatido'] ?? $credito,
                'conversao_pendente' => !empty($conv[1]['conversao_pendente']),
                'origem_tipo' => $origemTipo, 'origem_id' => $origemId,
                'clientes_id' => $clienteId,
                'avisos' => $avisosConv]];
        }
        // Repetir a mesma finalização (uuid) não duplica troca/saldo.
        if ($uuidTroca !== '') {
            $stU = $conn->prepare("SELECT * FROM `{$p}pedidos_trocas` WHERE uuid = ? LIMIT 1");
            $stU->bind_param('s', $uuidTroca); $stU->execute();
            $trocaExistente = $stU->get_result()->fetch_assoc(); $stU->close();
            if ($trocaExistente) {
                $resumoExistente = null;
                if ((string)$trocaExistente['status'] === 'creditada_crediario'
                    && !empty($trocaExistente['clientes_id'])) {
                    ensureCrediarioSchema($conn, $p);
                    $resumoExistente = crediarioResumoCliente($conn, $p,
                        crediarioConfig($db, $inst), (int)$trocaExistente['clientes_id']);
                }
                return [200, ['troca_id' => (int)$trocaExistente['id'], 'tipo' => $trocaExistente['tipo'],
                    'status' => $trocaExistente['status'], 'ja_existia' => true,
                    'credito_destino' => trocaCreditoDestinoNormalizar($trocaExistente['credito_destino'] ?? null),
                    'crediario' => $resumoExistente ? ['resumo' => $resumoExistente] : null,
                    'origem_tipo' => $origemTipo, 'origem_id' => $origemId,
                    'clientes_id' => $clienteId, 'avisos' => $avisosTroca]];
            }
        }
        $statusTroca = 'disponivel';
        $estadoItem = mb_substr(trim((string)($body['estado_item'] ?? $body['estado'] ?? '')), 0, 40) ?: null;
        $serialItem = mb_substr(trim((string)($body['serial_item'] ?? $body['serial'] ?? $body['imei'] ?? '')), 0, 120) ?: null;
        $fotoTroca = trim((string)($body['foto_base64'] ?? ''));
        $temFoto = $fotoTroca !== '' ? 1 : 0;
        $st = $conn->prepare("INSERT INTO `{$p}pedidos_trocas` (clientes_id,tipo,origem_tipo,origem_id,venda_origem_id,valor_pago_origem,item_devolvido,produtos_id,quantidade,retornar_estoque,valor_credito,credito_destino,status,observacoes,usuarios_id,uuid,estado_item,serial_item,tem_foto) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
        $origemTipoGravado = $origemTipo ?? 'sem_origem';
        $origemIdGravado = $origemId ?? 0;
        $uuidGravado = $uuidTroca !== '' ? $uuidTroca : null;
        $st->bind_param('issiidsididsssisssi', $clienteId, $tipo, $origemTipoGravado, $origemIdGravado, $vendaOrigemId, $valorPagoOrigem, $itemDev, $prodId, $qtdTroca, $retornar, $credito, $creditoDestino, $statusTroca, $obs, $usuarioId, $uuidGravado, $estadoItem, $serialItem, $temFoto);
        $st->execute(); $id = (int)$conn->insert_id; $st->close();
        if ($fotoTroca !== '') {
            $fotoSalva = pedidosTrocaFotoSalvar($conn, $p, $id, $fotoTroca);
            if (!$fotoSalva['ok']) $avisosTroca[] = $fotoSalva['erro'];
        }
        $crediarioInfo = null;
        if ($creditoDestino === 'crediario') {
            [$movCred, $resumoCred] = crediarioCreditarTroca($db, $inst, $conn, $p,
                (int)$clienteId, $clienteNome, $id, (int)round($credito * 100), $usuarioId);
            if ($movCred === null) {
                // Troca já gravada e disponível: creditar depois por
                // trocas/creditar_crediario, sem perder o registro.
                $avisosTroca[] = $resumoCred[1]['message'] ?? 'Crédito ainda não lançado no crediário.';
            } else {
                $statusTroca = 'creditada_crediario';
                $movId = (int)$movCred['id'];
                $conn->query("UPDATE `{$p}pedidos_trocas` SET status = 'creditada_crediario', crediario_mov_id = {$movId}, applied_at = NOW() WHERE id = {$id}");
                $crediarioInfo = ['movimentacao' => $movCred, 'resumo' => $resumoCred];
            }
        }
        return [201, ['troca_id' => $id, 'tipo' => $tipo, 'status' => $statusTroca,
                      'credito_destino' => $creditoDestino, 'crediario' => $crediarioInfo,
                      'origem_tipo' => $origemTipo, 'origem_id' => $origemId,
                      'venda_origem_id' => $vendaOrigemId, 'clientes_id' => $clienteId,
                      'avisos' => $avisosTroca]];
    }
    case 'trocas/creditar_crediario': {
        // Deixa o crédito de uma troca do cliente já existente como
        // saldo a favor no crediário (alternativa a abater na
        // conversão). Idempotente: repetir devolve a mesma
        // movimentação; troca já aplicada/convertida recusa 409.
        $id = (int)($body['troca_id'] ?? 0);
        if (!$id) return $err('troca_id obrigatório.');
        $lockNome = 'pm_troca_' . $id;
        if (!baseDbLock($conn, $lockNome)) {
            return [409, ['code' => 'IN_PROGRESS', 'message' => 'Esta troca já está sendo processada em outra tela. Aguarde e confira o resultado.']];
        }
        $st = $conn->prepare("SELECT * FROM `{$p}pedidos_trocas` WHERE id = ?");
        $st->bind_param('i', $id); $st->execute();
        $troca = $st->get_result()->fetch_assoc(); $st->close();
        if (!$troca) { baseDbUnlock($conn, $lockNome); return $err('Troca não encontrada.', 404); }
        if ((string)$troca['tipo'] !== 'cliente') {
            baseDbUnlock($conn, $lockNome);
            return $err('Saldo a favor no crediário só vale para troca do cliente. Troca com fornecedor se confirma para devolver ao estoque.');
        }
        if (empty($troca['clientes_id'])) {
            baseDbUnlock($conn, $lockNome);
            return pedidosClienteObrigatorioErro('creditar esta troca no crediário (troca criada sem cliente)');
        }
        if ((float)$troca['valor_credito'] <= 0) {
            baseDbUnlock($conn, $lockNome);
            return $err('Troca sem valor de crédito: nada para deixar como saldo a favor.');
        }
        if ((string)$troca['status'] === 'creditada_crediario') {
            // Já creditada: devolve o estado atual, sem creditar de novo.
            ensureCrediarioSchema($conn, $p);
            $resumo = crediarioResumoCliente($conn, $p, crediarioConfig($db, $inst), (int)$troca['clientes_id']);
            baseDbUnlock($conn, $lockNome);
            return [200, ['troca_id' => $id, 'status' => 'creditada_crediario', 'ja_existia' => true,
                          'crediario' => ['resumo' => $resumo]]];
        }
        if (!empty($troca['destino_id']) || (string)$troca['status'] === 'aplicada') {
            baseDbUnlock($conn, $lockNome);
            return [409, ['code' => 'ALREADY_CONVERTED',
                'message' => 'Troca #' . $id . ' já foi aplicada/convertida em '
                    . strtoupper((string)($troca['destino_tipo'] ?? 'venda')) . ' #' . (int)($troca['destino_id'] ?? 0)
                    . ': o crédito já abateu lá e não pode virar saldo a favor também.']];
        }
        if (!empty($troca['pedido_id'])) {
            $stP = $conn->prepare("SELECT * FROM `{$p}pedidos` WHERE id = ?");
            $pedIdTroca = (int)$troca['pedido_id'];
            $stP->bind_param('i', $pedIdTroca); $stP->execute();
            $pedTroca = $stP->get_result()->fetch_assoc(); $stP->close();
            if ($pedTroca && pedidoJaConvertido($pedTroca)) {
                baseDbUnlock($conn, $lockNome);
                return [409, ['code' => 'ALREADY_CONVERTED',
                    'message' => 'O pedido desta troca já foi convertido: o crédito já abateu na conversão e não pode virar saldo a favor também.']];
            }
        }
        [$movCred, $resumoCred] = crediarioCreditarTroca($db, $inst, $conn, $p,
            (int)$troca['clientes_id'], null, $id,
            (int)round((float)$troca['valor_credito'] * 100), $usuarioId);
        if ($movCred === null) { baseDbUnlock($conn, $lockNome); return $resumoCred; }
        $movId = (int)$movCred['id'];
        $conn->query("UPDATE `{$p}pedidos_trocas` SET status = 'creditada_crediario', credito_destino = 'crediario', crediario_mov_id = {$movId}, applied_at = NOW() WHERE id = {$id}");
        if (!empty($troca['pedido_id']) && !empty($pedTroca)) {
            // Pedido ainda não convertido não abate o crédito de novo
            // (valores calculados aqui: UPDATE do MySQL avalia as
            // atribuições em ordem e subtrairia duas vezes).
            $novoAbatido = max(0.0, (float)$pedTroca['valor_abatido'] - (float)$troca['valor_credito']);
            $novoLiquido = max(0.0, (float)$pedTroca['valor_bruto'] - $novoAbatido);
            $stU = $conn->prepare("UPDATE `{$p}pedidos` SET valor_abatido = ?, valor_liquido = ? WHERE id = ? AND convertido_em IS NULL");
            $pedIdU = (int)$troca['pedido_id'];
            $stU->bind_param('ddi', $novoAbatido, $novoLiquido, $pedIdU);
            $stU->execute(); $stU->close();
        }
        baseDbUnlock($conn, $lockNome);
        return [200, ['troca_id' => $id, 'status' => 'creditada_crediario',
                      'crediario' => ['movimentacao' => $movCred, 'resumo' => $resumoCred]]];
    }
    case 'trocas/confirmar_fornecedor': {
        // Confirma a troca com o fornecedor: produto volta ao estoque.
        // Idempotente (confirmar de novo não devolve de novo) e honesto:
        // se o retorno ao estoque falhar, NÃO conclui — repetir tenta
        // de novo. Sem produto vinculado, conclui com aviso.
        $id = (int)($body['troca_id'] ?? 0);
        if (!$id) return $err('troca_id obrigatório.');
        $lockNome = 'pm_troca_' . $id;
        if (!baseDbLock($conn, $lockNome)) {
            return [409, ['code' => 'IN_PROGRESS', 'message' => 'Esta troca já está sendo processada em outra tela. Aguarde e confira o resultado.']];
        }
        $st = $conn->prepare("SELECT * FROM `{$p}pedidos_trocas` WHERE id = ?");
        $st->bind_param('i', $id); $st->execute();
        $troca = $st->get_result()->fetch_assoc(); $st->close();
        if (!$troca) { baseDbUnlock($conn, $lockNome); return $err('Troca não encontrada.', 404); }
        if ((string)$troca['tipo'] !== 'fornecedor') {
            baseDbUnlock($conn, $lockNome);
            return $err('Esta é uma troca do cliente: aplique o crédito numa venda/OS ou deixe como saldo a favor no crediário.');
        }
        if ((string)$troca['status'] === 'concluida' && !empty($troca['confirmada_em'])) {
            baseDbUnlock($conn, $lockNome);
            return [200, ['troca_id' => $id, 'status' => 'concluida', 'ja_confirmada' => true,
                          'estoque_retornado' => !empty($troca['estoque_retornado']), 'avisos' => []]];
        }
        $avisos = []; $estoqueRetornado = !empty($troca['estoque_retornado']);
        if (!empty($troca['produtos_id']) && !$estoqueRetornado) {
            $qtdRetorno = max(0.01, (float)($troca['quantidade'] ?? 1));
            $r = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'produtos/' . (int)$troca['produtos_id'] . '/estoque', ['quantidade' => $qtdRetorno]);
            if (!$r['ok']) {
                baseDbUnlock($conn, $lockNome);
                return [502, ['code' => 'ESTOQUE_NAO_RETORNADO',
                    'message' => 'O produto ainda não voltou ao estoque (a base respondeu HTTP ' . $r['status']
                        . '). A troca continua pendente: confira o produto e confirme de novo.']];
            }
            $estoqueRetornado = true;
        } elseif (empty($troca['produtos_id'])) {
            $avisos[] = 'Troca sem produto vinculado: nada voltou ao estoque. Vincule o produto na próxima troca com fornecedor.';
        }
        $retFlag = $estoqueRetornado ? 1 : 0;
        $st = $conn->prepare("UPDATE `{$p}pedidos_trocas` SET status = 'concluida', estoque_retornado = ?, confirmada_por = ?, confirmada_em = NOW() WHERE id = ?");
        $st->bind_param('iii', $retFlag, $usuarioId, $id); $st->execute(); $st->close();
        baseDbUnlock($conn, $lockNome);
        return [200, ['troca_id' => $id, 'status' => 'concluida',
                      'estoque_retornado' => $estoqueRetornado, 'avisos' => $avisos]];
    }
    case 'trocas/aplicar': {
        // Crédito de troca de cliente numa venda/OS, abatendo o
        // devolvido no desconto, com rastreio. Aplicação única e
        // idempotente: estoque retorna uma vez (flag gravada na hora),
        // desconto que falha não marca aplicada (repetir retoma).
        $id = (int)($body['troca_id'] ?? 0);
        $destTipo = ($body['destino_tipo'] ?? '') === 'os' ? 'os' : 'venda';
        $destId = (int)($body['destino_id'] ?? 0);
        if (!$id || !$destId) return $err('Informe a troca e a venda/OS de destino.');
        $lockNome = 'pm_troca_' . $id;
        if (!baseDbLock($conn, $lockNome)) {
            return [409, ['code' => 'IN_PROGRESS', 'message' => 'Esta troca já está sendo processada em outra tela. Aguarde e confira o resultado.']];
        }
        $st = $conn->prepare("SELECT * FROM `{$p}pedidos_trocas` WHERE id = ?");
        $st->bind_param('i', $id); $st->execute();
        $troca = $st->get_result()->fetch_assoc(); $st->close();
        if (!$troca) { baseDbUnlock($conn, $lockNome); return $err('Troca não encontrada.', 404); }
        if ((string)$troca['status'] === 'creditada_crediario') {
            baseDbUnlock($conn, $lockNome);
            return [409, ['code' => 'ALREADY_CREDITED',
                'message' => 'Troca #' . $id . ' já virou saldo a favor no crediário do cliente: '
                    . 'o crédito não abate de novo aqui. Use o saldo no faturamento da venda/OS.']];
        }
        if (!empty($troca['destino_id']) || (string)($troca['status'] ?? '') === 'aplicada') {
            baseDbUnlock($conn, $lockNome);
            return [409, ['code' => 'ALREADY_CONVERTED',
                'message' => 'Troca #' . $id . ' já foi aplicada em ' . strtoupper((string)($troca['destino_tipo'] ?? 'venda')) . ' #' . (int)($troca['destino_id'] ?? 0)
                    . (!empty($troca['applied_at']) ? ' em ' . $troca['applied_at'] : '') . '. Aplicação é única.',
                'destino_tipo' => $troca['destino_tipo'] ?? null, 'destino_id' => isset($troca['destino_id']) ? (int)$troca['destino_id'] : null]];
        }
        if (!empty($troca['faturado_em']) && !$usuarioAdmin) {
            baseDbUnlock($conn, $lockNome);
            return $err('Troca já faturada: somente administrador pode editar.', 403);
        }
        // 1) Estoque primeiro, flag na hora: repetir não devolve de novo.
        if (!empty($troca['retornar_estoque']) && !empty($troca['produtos_id']) && empty($troca['estoque_retornado'])) {
            $qtdRetorno = max(0.01, (float)($troca['quantidade'] ?? 1));
            $r = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'produtos/' . (int)$troca['produtos_id'] . '/estoque', ['quantidade' => $qtdRetorno]);
            if (!$r['ok']) {
                baseDbUnlock($conn, $lockNome);
                return [502, ['code' => 'ESTOQUE_NAO_RETORNADO',
                    'message' => 'O item devolvido ainda não voltou ao estoque (a base respondeu HTTP ' . $r['status']
                        . '). Nada foi abatido: confira o produto e aplique de novo.']];
            }
            $conn->query("UPDATE `{$p}pedidos_trocas` SET estoque_retornado = 1 WHERE id = {$id}");
            $troca['estoque_retornado'] = 1;
        }
        // 2) Desconto: se falhar, não marca aplicada (crédito não se perde).
        $credito = (float)$troca['valor_credito'];
        $desc = aplicarCreditoDesconto($db, $cfg, $ctxFull, $destTipo, $destId, $credito);
        if (!$desc['ok']) {
            baseDbUnlock($conn, $lockNome);
            return [502, ['code' => 'DESCONTO_NAO_APLICADO',
                'message' => 'O crédito da troca ainda não abateu na ' . strtoupper($destTipo) . ' #' . $destId
                    . ' (a base recusou o desconto). A troca continua disponível: confira o destino e aplique de novo.',
                'desconto' => $desc]];
        }
        $avisos = $desc['avisos'];
        if (($desc['excesso'] ?? 0) > 0 && !empty($troca['clientes_id'])) {
            [$movExc, $resExc] = crediarioCreditarTroca($db, $inst, $conn, $p,
                (int)$troca['clientes_id'], null, $id,
                (int)round((float)$desc['excesso'] * 100), $usuarioId,
                'troca-excesso-' . $id);
            $avisos[] = $movExc !== null
                ? 'Crédito maior que o total: excesso de R$ ' . number_format((float)$desc['excesso'], 2, ',', '.')
                    . ' ficou como saldo a favor no crediário do cliente.'
                : 'Crédito maior que o total: excesso de R$ ' . number_format((float)$desc['excesso'], 2, ',', '.')
                    . ' não abateu nem virou saldo (Crediário do Cliente não instalado nesta base).';
        }
        $nota = '[Painel Master] Troca #' . $id . ' (' . $troca['tipo'] . ') aplicada nesta ' . strtoupper($destTipo)
              . ': item "' . $troca['item_devolvido'] . '", crédito R$ ' . number_format($credito, 2, ',', '.')
              . (!empty($troca['pedido_id']) ? ', pedido #' . (int)$troca['pedido_id'] : '') . '.';
        $avisos = array_merge($avisos, registrarRastreioNaBase($db, $cfg, $ctxFull, $destTipo, $destId, $nota));
        $retFlag = !empty($troca['estoque_retornado']) ? 1 : 0;
        $st = $conn->prepare("UPDATE `{$p}pedidos_trocas` SET destino_tipo = ?, destino_id = ?, status = 'aplicada', estoque_retornado = ?, applied_at = NOW() WHERE id = ?");
        $st->bind_param('siii', $destTipo, $destId, $retFlag, $id); $st->execute(); $st->close();
        baseDbUnlock($conn, $lockNome);
        return [200, ['troca_id' => $id, 'desconto' => $desc, 'rastreio' => $nota, 'avisos' => $avisos]];
    }
    case 'pedidos/importar_nfe_preview': {
        // Prévia da importação de NF-e: parsing no Painel (XML nunca é
        // lido direto pela tela). Só chave: valida DV e pré-preenche;
        // baixar XML da SEFAZ exige certificado do destinatário/manifesto
        // (estrutura pronta p/ consulta futura, não prometida agora).
        $chaveInformada = trim((string)($body['chave_acesso'] ?? ''));
        $xmlB64 = (string)($body['xml_base64'] ?? '');
        $avisos = [];
        if ($xmlB64 === '') {
            if ($chaveInformada === '') return $err('Envie o XML da NF-e ou informe a chave de acesso.');
            $parsed = nfeChaveParse($chaveInformada);
            if (!$parsed['ok']) return $err($parsed['erro']);
            $existente = nfeBuscarFornecedor($db, $cfg, $ctxFull, $parsed['cnpj_emitente']);
            return [200, ['somente_chave' => true,
                'nota' => ['chave' => $parsed['chave'], 'numero' => $parsed['numero'], 'serie' => $parsed['serie'],
                           'modelo' => $parsed['modelo'], 'uf' => $parsed['uf'], 'ano_mes' => $parsed['ano_mes']],
                'fornecedor' => ['documento' => $parsed['cnpj_emitente'], 'nome' => ''],
                'fornecedor_existente' => $existente, 'itens' => [], 'valor_total' => 0,
                'avisos' => ['Só com a chave não é possível baixar o XML da SEFAZ: isso exige certificado digital do destinatário e manifestação. Envie o XML da nota para completar fornecedor e itens.']]];
        }
        $xml = base64_decode($xmlB64, true);
        if ($xml === false) return $err('XML enviado não é base64 válido.');
        $nfe = nfeParseXml($xml);
        if (!$nfe['ok']) return $err($nfe['erro']);
        if ($chaveInformada !== '') {
            $parsed = nfeChaveParse($chaveInformada);
            if (!$parsed['ok']) return $err($parsed['erro']);
            if (!empty($nfe['nota']['chave']) && $parsed['chave'] !== $nfe['nota']['chave']) {
                return $err('A chave informada não é a chave deste XML. Confira os dois.');
            }
        }
        $existente = nfeBuscarFornecedor($db, $cfg, $ctxFull, (string)$nfe['fornecedor']['documento']);
        $itens = [];
        foreach ($nfe['itens'] as $it) {
            $match = nfeCasarProduto($db, $cfg, $ctxFull, $it);
            $it['produto_id'] = $match['id'] ?? null;
            $it['produto_descricao'] = $match['descricao'] ?? null;
            $it['correspondencia'] = $match['via'] ?? null;
            if (!$match) $avisos[] = 'Item sem produto correspondente entra como descrição livre: ' . $it['descricao'];
            $itens[] = $it;
        }
        if (!$existente) $avisos[] = 'Fornecedor ainda não cadastrado: escolha cadastrar na hora ou associar a um cadastro existente.';
        return [200, ['somente_chave' => false, 'nota' => $nfe['nota'], 'fornecedor' => $nfe['fornecedor'],
                      'fornecedor_existente' => $existente, 'itens' => $itens,
                      'valor_total' => $nfe['nota']['valor_total'], 'avisos' => $avisos]];
    }
    case 'pedidos/importar_nfe_confirmar': {
        // Confirmação: re-lê o XML no Painel (dados da nota não vêm da
        // tela), resolve o fornecedor conforme a escolha explícita do
        // usuário e grava pedido tipo estoque aguardando aprovação.
        $xml = base64_decode((string)($body['xml_base64'] ?? ''), true);
        if ($xml === false || $xml === '') return $err('Envie o XML da NF-e para confirmar (só a chave não traz os itens).');
        $nfe = nfeParseXml($xml);
        if (!$nfe['ok']) return $err($nfe['erro']);
        $acao = (string)($body['fornecedor_acao'] ?? '');
        $fornecedorId = null; $avisos = [];
        if (in_array($acao, ['existente', 'associar'], true)) {
            $fornecedorId = (int)($body['fornecedor_id'] ?? 0) ?: null;
            if (!$fornecedorId) return $err('Selecione o fornecedor cadastrado para associar.');
        } elseif ($acao === 'cadastrar') {
            $existente = nfeBuscarFornecedor($db, $cfg, $ctxFull, (string)$nfe['fornecedor']['documento']);
            if ($existente) {
                return [409, ['code' => 'CONFLICT',
                    'message' => 'Já existe cadastro com este documento: ' . $existente['nome'] . ' (#' . $existente['id'] . '). Associe a ele em vez de duplicar.',
                    'fornecedor_existente' => $existente]];
            }
            $f = $nfe['fornecedor']; $e = $f['endereco'];
            $cadastro = ['nome' => mb_substr((string)$f['nome'], 0, 255), 'documento' => (string)$f['documento'],
                         'fornecedor' => true,
                         'endereco' => ['cep' => mb_substr((string)$e['cep'], 0, 20), 'rua' => mb_substr((string)$e['rua'], 0, 70),
                                        'numero' => mb_substr((string)$e['numero'], 0, 15), 'complemento' => mb_substr((string)$e['complemento'], 0, 45),
                                        'bairro' => mb_substr((string)$e['bairro'], 0, 45), 'cidade' => mb_substr((string)$e['cidade'], 0, 45),
                                        'estado' => mb_substr((string)$e['estado'], 0, 20)]];
            if (!empty($f['telefone'])) $cadastro['telefone'] = mb_substr((string)$f['telefone'], 0, 20);
            $r = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'clientes', $cadastro);
            $fornecedorId = (int)($r['data']['data']['id'] ?? 0) ?: null;
            if (!$r['ok'] || !$fornecedorId) {
                return [$r['status'] >= 400 ? $r['status'] : 502,
                        ['code' => 'MAPOS_API_ERROR', 'message' => 'Cadastro do fornecedor recusado pela base.', 'base_error' => $r['data']]];
            }
            $avisos[] = 'Fornecedor cadastrado na base (#' . $fornecedorId . ').';
        } elseif ($acao === 'sem_fornecedor') {
            $avisos[] = 'Pedido criado sem fornecedor associado (escolha do usuário).';
        } else {
            return $err('Escolha o que fazer com o fornecedor: usar o existente, associar, cadastrar ou seguir sem associar.');
        }
        $selecoes = is_array($body['itens_produtos_id'] ?? null) ? $body['itens_produtos_id'] : [];
        $itens = [];
        foreach ($nfe['itens'] as $i => $it) {
            $prodId = isset($selecoes[$i]) && (int)$selecoes[$i] > 0 ? (int)$selecoes[$i] : null;
            $itens[] = ['produtos_id' => $prodId,
                        'descricao' => mb_substr(trim(($it['codigo'] !== '' ? '[' . $it['codigo'] . '] ' : '') . $it['descricao']), 0, 180),
                        'categoria_item' => 'produto', 'quantidade' => max(0.01, (float)$it['quantidade']),
                        'preco_custo' => (float)$it['valor_unitario'], 'preco_unitario' => (float)$it['valor_unitario']];
        }
        $nota = $nfe['nota'];
        $obs = '[Painel Master] Importado da NF-e nº ' . $nota['numero'] . ' série ' . $nota['serie']
             . ($nota['data_emissao'] !== '' ? ' emitida em ' . $nota['data_emissao'] : '')
             . ' — fornecedor ' . $nfe['fornecedor']['nome'] . ' (' . $nfe['fornecedor']['documento'] . ')'
             . ', valor total da nota R$ ' . number_format((float)$nota['valor_total'], 2, ',', '.')
             . ($nota['chave'] !== '' ? ', chave de acesso ' . $nota['chave'] : '') . '.';
        $obsUsuario = trim((string)($body['observacoes'] ?? ''));
        if ($obsUsuario !== '') $obs .= "\n" . $obsUsuario;
        $criar = ['usuario_id' => $usuarioId, 'usuario_admin' => $usuarioAdmin,
                  'tipo' => 'estoque', 'clientes_id' => $fornecedorId,
                  'origem_tipo' => 'nfe', 'origem_id' => (int)$nota['numero'] ?: null,
                  'observacoes' => $obs, 'aprovar_agora' => !empty($body['aprovar_agora']), 'itens' => $itens];
        $res = moduleApiPedidosBancada($db, $cfg, $ctx, 'pedidos/criar', 'POST', $criar, $query);
        if ($res[0] < 400) {
            $res[1]['fornecedor_id'] = $fornecedorId;
            $res[1]['nota'] = $nota;
            $res[1]['avisos'] = array_merge($avisos, $res[1]['avisos'] ?? []);
        }
        return $res;
    }
    case 'cadastros/cliente': {
        // Cadastro rápido completo p/ pedidos: nome, documento,
        // telefone/WhatsApp (celular), e-mail e endereço resumido.
        // A base não tem campo de observações do cliente: o texto
        // volta como aviso e a tela anexa às observações do pedido.
        $nome = mb_substr(trim((string)($body['nome'] ?? '')), 0, 255);
        if ($nome === '') return $err('Informe o nome do cliente.');
        $cadastro = ['nome' => $nome];
        foreach (['documento' => 20, 'telefone' => 20, 'celular' => 20, 'email' => 100, 'contato' => 45] as $campo => $max) {
            $v = mb_substr(trim((string)($body[$campo] ?? '')), 0, $max);
            if ($v !== '') $cadastro[$campo] = $v;
        }
        if (!empty($body['fornecedor'])) $cadastro['fornecedor'] = true;
        $e = is_array($body['endereco'] ?? null) ? $body['endereco'] : [];
        $endereco = [];
        foreach (['cep' => 20, 'rua' => 70, 'numero' => 15, 'complemento' => 45, 'bairro' => 45, 'cidade' => 45, 'estado' => 20] as $campo => $max) {
            $v = mb_substr(trim((string)($e[$campo] ?? '')), 0, $max);
            if ($v !== '') $endereco[$campo] = $v;
        }
        if ($endereco) $cadastro['endereco'] = $endereco;
        $r = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'clientes', $cadastro);
        if (!$r['ok']) return [$r['status'] >= 400 ? $r['status'] : 502, ['code' => 'MAPOS_API_ERROR', 'message' => 'Cadastro recusado pela base.', 'base_error' => $r['data']]];
        $saida = is_array($r['data']) ? $r['data'] : ['result' => $r['data']];
        if (trim((string)($body['observacoes'] ?? '')) !== '') {
            $saida['avisos'] = ['A base não guarda observações no cadastro do cliente; o texto foi anexado às observações do pedido/troca.'];
        }
        return [201, $saida];
    }
    case 'cadastros/produto':
    case 'cadastros/usuario': {
        $map = ['cadastros/produto' => 'produtos', 'cadastros/usuario' => 'usuarios'];
        unset($body['usuario_id'], $body['usuario_admin']);
        $r = maposApiRequest($db, $cfg, $ctxFull, 'POST', $map[$route], $body);
        if (!$r['ok']) return [$r['status'] >= 400 ? $r['status'] : 502, ['code' => 'MAPOS_API_ERROR', 'message' => 'Cadastro recusado pela base.', 'base_error' => $r['data']]];
        return [201, is_array($r['data']) ? $r['data'] : ['result' => $r['data']]];
    }
    case 'bancada/os': {
        // OS do técnico logado + importadas por ele; busca importa outras.
        $busca = trim((string)($query['busca'] ?? ''));
        // Busca por número é exata: consulta só aquela OS. Varrer a lista
        // gerava um aviso por OS encerrada encontrada (enxurrada na tela).
        if ($busca !== '' && ctype_digit($busca)) {
            $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'os/' . (int)$busca);
            if (!$r['ok'] || !is_array($r['data']['data'] ?? null)) {
                return [200, ['minhas' => [], 'resultados' => [], 'ocultadas' => [],
                    'avisos' => ['OS #' . (int)$busca . ' não encontrada na base.']]];
            }
            $lista = [$r['data']['data']];
        } else {
            $path = 'os?pagina=1&por_pagina=100' . ($busca !== '' ? '&busca=' . urlencode($busca) : '');
            $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', $path);
            if (!$r['ok']) return [502, ['code' => 'MAPOS_API_ERROR', 'message' => 'Falha ao listar OS na base (HTTP ' . $r['status'] . ').']];
            $lista = $r['data']['data'] ?? [];
        }
        $importadas = [];
        if ($usuarioId > 0) {
            $res = $conn->query("SELECT os_id FROM `{$p}bancada_os_importadas` WHERE usuarios_id = {$usuarioId}");
            while ($row = $res->fetch_assoc()) $importadas[(int)$row['os_id']] = true;
        }
        // Fila da bancada: prioridade/prazo/responsável próprios do
        // Painel (app_bancada_fila) + prazo da OS (data_final).
        $fila = [];
        $resF = $conn->query("SELECT * FROM `{$p}bancada_fila`");
        if ($resF) while ($fr = $resF->fetch_assoc()) $fila[(int)$fr['os_id']] = $fr;
        $sessoesAbertas = [];
        $resS = $conn->query("SELECT os_id, usuarios_id, iniciada_em FROM `{$p}bancada_sessoes` WHERE finalizada_em IS NULL");
        if ($resS) while ($sr = $resS->fetch_assoc()) $sessoesAbertas[(int)$sr['os_id']] = $sr;
        $filtroPrioridade = trim((string)($query['prioridade'] ?? ''));
        $filtroStatus = trim((string)($query['status'] ?? ''));
        $soAtrasadas = !empty($query['atrasadas']);
        $minhas = []; $outras = []; $ocultadas = []; $avisos = [];
        foreach ((array)$lista as $os) {
            $osIdFila = (int)($os['id'] ?? 0);
            $f = $fila[$osIdFila] ?? null;
            $os['bancada'] = [
                'prioridade' => $f['prioridade'] ?? 'normal',
                'prazo' => $f['prazo'] ?? pmDataOuNull($os['data_final'] ?? null),
                'responsavel_id' => isset($f['responsavel_id']) && $f['responsavel_id'] !== null ? (int)$f['responsavel_id'] : null,
                'atrasada' => false,
                'sessao_aberta' => isset($sessoesAbertas[$osIdFila]) ? [
                    'usuarios_id' => (int)$sessoesAbertas[$osIdFila]['usuarios_id'],
                    'iniciada_em' => $sessoesAbertas[$osIdFila]['iniciada_em'],
                ] : null,
            ];
            $os['bancada']['atrasada'] = $os['bancada']['prazo'] !== null
                && $os['bancada']['prazo'] < date('Y-m-d');
            if ($filtroPrioridade !== '' && $os['bancada']['prioridade'] !== $filtroPrioridade) continue;
            if ($soAtrasadas && !$os['bancada']['atrasada']) continue;
            $statusNomeFiltro = is_array($os['status'] ?? null) ? (string)($os['status']['nome'] ?? '') : (string)($os['status'] ?? '');
            if ($filtroStatus !== '' && mb_strtolower($statusNomeFiltro) !== mb_strtolower($filtroStatus)) continue;
            $tecId = (int)($os['tecnico']['id'] ?? 0);
            $os['importada'] = isset($importadas[(int)($os['id'] ?? 0)]);
            $encerrada = bancadaOsEncerrada(is_array($os) ? $os : [], $conn);
            if ($encerrada) {
                // OS encerrada (finalizada/faturada/cancelada) fora da
                // Bancada. Na busca, avisa em vez de sumir em silêncio.
                $ocultadas[] = ['id' => (int)($os['id'] ?? 0), 'status' => $encerrada['status'], 'etapa' => $encerrada['etapa']];
                continue;
            }
            if ($busca !== '') $outras[] = $os;
            elseif ($tecId === $usuarioId || $os['importada']) $minhas[] = $os;
        }
        // Um único aviso discreto, nunca um por OS varrida.
        if ($busca !== '' && $ocultadas) {
            $avisos[] = count($ocultadas) === 1
                ? 'OS #' . $ocultadas[0]['id'] . ' está encerrada (status: '
                    . ($ocultadas[0]['status'] !== '' ? $ocultadas[0]['status'] : $ocultadas[0]['etapa'])
                    . ') e não entra na Bancada.'
                : count($ocultadas) . ' OS encerradas foram ocultadas (só OS em aberto/em andamento aparecem na Bancada).';
        }
        $pesoPrioridade = ['urgente' => 0, 'alta' => 1, 'normal' => 2, 'baixa' => 3];
        $ordenarFila = function (array $a, array $b) use ($pesoPrioridade): int {
            $pa = $pesoPrioridade[$a['bancada']['prioridade'] ?? 'normal'] ?? 2;
            $pb = $pesoPrioridade[$b['bancada']['prioridade'] ?? 'normal'] ?? 2;
            if ($pa !== $pb) return $pa <=> $pb;
            $prazoA = $a['bancada']['prazo'] ?? '9999-12-31';
            $prazoB = $b['bancada']['prazo'] ?? '9999-12-31';
            return strcmp((string)$prazoA, (string)$prazoB);
        };
        usort($minhas, $ordenarFila);
        usort($outras, $ordenarFila);
        return [200, ['minhas' => $minhas, 'resultados' => $outras, 'ocultadas' => $ocultadas, 'avisos' => $avisos]];
    }
    case 'bancada/importar_os': {
        $osId = (int)($body['os_id'] ?? 0);
        if (!$osId || !$usuarioId) return $err('os_id e usuario_id obrigatórios.');
        // Importação manual de OS encerrada: recusa com aviso claro.
        $rOs = maposApiRequest($db, $cfg, $ctxFull, 'GET', "os/{$osId}");
        if (!$rOs['ok']) return [502, ['code' => 'MAPOS_API_ERROR', 'message' => 'OS #' . $osId . ' não encontrada na base (HTTP ' . $rOs['status'] . ').']];
        $encerrada = bancadaOsEncerrada(is_array($rOs['data']['data'] ?? null) ? $rOs['data']['data'] : [], $conn);
        if ($encerrada) {
            return $err('OS #' . $osId . ' está encerrada (status: '
                . ($encerrada['status'] !== '' ? $encerrada['status'] : $encerrada['etapa'])
                . ') e não pode ser importada para a Bancada. Só OS em aberto/em andamento entram aqui.');
        }
        $st = $conn->prepare("INSERT IGNORE INTO `{$p}bancada_os_importadas` (os_id, usuarios_id) VALUES (?, ?)");
        $st->bind_param('ii', $osId, $usuarioId); $st->execute(); $st->close();
        return [200, ['os_id' => $osId, 'importada' => true]];
    }
    case 'bancada/os_detalhe': {
        $osId = (int)($query['os_id'] ?? $body['os_id'] ?? 0);
        $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', "os/{$osId}");
        if (!$r['ok']) return [502, ['code' => 'MAPOS_API_ERROR', 'message' => 'OS não encontrada na base (HTTP ' . $r['status'] . ').']];
        // Abertura direta/busca por número de OS encerrada: mostra com
        // aviso (consulta), mas ela não entra nas listas da Bancada.
        $encerrada = bancadaOsEncerrada(is_array($r['data']['data'] ?? null) ? $r['data']['data'] : [], $conn);
        // Anexos p/ miniatura/visualização na Bancada: tipo pela extensão
        // e se há miniatura na base. A URL da APIv2 (Bearer) NÃO vai ao
        // módulo: o arquivo é servido pela rota bancada/anexo_arquivo.
        if (is_array($r['data']['data']['anexos'] ?? null)) {
            $meta = [];
            $resM = $conn->query("SELECT * FROM `{$p}bancada_anexos_meta` WHERE os_id = {$osId}");
            if ($resM) while ($mr = $resM->fetch_assoc()) $meta[(int)$mr['anexo_id']] = $mr;
            $r['data']['data']['anexos'] = array_map(function ($anexo) use ($meta) {
                $resumo = bancadaAnexoResumo(is_array($anexo) ? $anexo : []);
                $m = $meta[$resumo['id']] ?? null;
                $resumo['legenda'] = $m['legenda'] ?? null;
                $resumo['momento'] = $m['momento'] ?? null; // antes|durante|depois
                return $resumo;
            }, $r['data']['data']['anexos']);
        }
        // Sessões do cronômetro + fila desta OS p/ a tela retomar.
        $sessoes = [];
        $st = $conn->prepare("SELECT s.*, u.nome AS usuario_nome FROM `{$p}bancada_sessoes` s
            LEFT JOIN usuarios u ON u.idUsuarios = s.usuarios_id
            WHERE s.os_id = ? ORDER BY s.id DESC LIMIT 50");
        $st->bind_param('i', $osId); $st->execute();
        $resSes = $st->get_result();
        $totalSegundos = 0; $sessaoAberta = null;
        while ($sr = $resSes->fetch_assoc()) {
            $seg = $sr['segundos'] !== null ? (int)$sr['segundos']
                : max(0, time() - strtotime((string)$sr['iniciada_em']));
            $sr['segundos_atual'] = $seg;
            $totalSegundos += $seg;
            if (empty($sr['finalizada_em']) && $sessaoAberta === null) $sessaoAberta = $sr;
            $sessoes[] = $sr;
        }
        $st->close();
        $r['data']['bancada_sessoes'] = $sessoes;
        $r['data']['bancada_sessao_aberta'] = $sessaoAberta;
        $r['data']['bancada_tempo_total_segundos'] = $totalSegundos;
        $st = $conn->prepare("SELECT * FROM `{$p}bancada_fila` WHERE os_id = ? LIMIT 1");
        $st->bind_param('i', $osId); $st->execute();
        $r['data']['bancada_fila'] = $st->get_result()->fetch_assoc() ?: null;
        $st->close();
        $r['data']['encerrada'] = $encerrada !== null;
        $r['data']['aviso'] = $encerrada
            ? 'Atenção: OS #' . $osId . ' está encerrada (status: '
                . ($encerrada['status'] !== '' ? $encerrada['status'] : $encerrada['etapa'])
                . '). Ela não aparece nas listas da Bancada; aqui é só consulta.'
            : null;
        return [200, $r['data']];
    }
    case 'bancada/laudo': {
        // Laudo livre (+ itens pré-definidos montados na tela) no campo
        // nativo laudo_tecnico da OS, com prefixo de origem
        // "[Bancada · usuário]" (regra do Edgar: registrar que foi
        // incluído pela Bancada e por quem); anotação registra o ato.
        $osId = (int)($body['os_id'] ?? 0);
        $laudo = trim((string)($body['laudo'] ?? ''));
        if (!$osId || $laudo === '') return $err('os_id e laudo obrigatórios.');
        $prefixo = bancadaPrefixoAutor((string)($body['usuario_nome'] ?? ''));
        // Re-salvar não empilha prefixo: troca o prefixo antigo pelo atual.
        $laudoSemPrefixo = (string)preg_replace('/^\[Bancada(?:\s*·[^\]]*|\/[^\]]*)\]\s*/u', '', $laudo);
        $r = maposApiRequest($db, $cfg, $ctxFull, 'PATCH', "os/{$osId}",
            ['laudo_tecnico' => $prefixo . $laudoSemPrefixo]);
        if (!$r['ok']) return [502, ['code' => 'MAPOS_API_ERROR', 'message' => 'Falha ao salvar laudo na OS (HTTP ' . $r['status'] . ').', 'base_error' => $r['data']]];
        $autosave = !empty($body['autosave']);
        // Histórico de versões do laudo (autosave também versiona, mas
        // sem anotação na OS a cada salvamento automático).
        try {
            $st = $conn->prepare("INSERT INTO `{$p}bancada_laudo_historico`
                (os_id, usuarios_id, usuario_nome, laudo, origem) VALUES (?,?,?,?,?)");
            $nomeAutor = mb_substr(trim((string)($body['usuario_nome'] ?? '')), 0, 120) ?: null;
            $origemLaudo = $autosave ? 'autosave' : 'manual';
            $st->bind_param('iisss', $osId, $usuarioId, $nomeAutor, $laudoSemPrefixo, $origemLaudo);
            $st->execute(); $st->close();
        } catch (Throwable $e) { /* histórico é acessório */ }
        if (!$autosave) {
            maposApiRequest($db, $cfg, $ctxFull, 'POST', "os/{$osId}/anotacoes",
                ['texto' => mb_substr($prefixo . 'Laudo atualizado.', 0, 240)]);
        }
        return [200, ['os_id' => $osId, 'laudo_salvo' => true, 'autosave' => $autosave,
            'prefixo' => trim($prefixo), 'salvo_em' => date('Y-m-d H:i:s')]];
    }
    case 'bancada/anotacao': {
        $osId = (int)($body['os_id'] ?? 0);
        $texto = trim((string)($body['texto'] ?? ''));
        if (!$osId || $texto === '') return $err('os_id e texto obrigatórios.');
        $prefixo = bancadaPrefixoAutor((string)($body['usuario_nome'] ?? ''));
        $avisos = [];
        // Anotação da API tem limite de ~240 chars: quebra em partes,
        // cada uma com o prefixo de origem (continuação identificada).
        $textoSemPrefixo = (string)preg_replace('/^\[Bancada(?:\s*·[^\]]*|\/[^\]]*)\]\s*/u', '', $texto);
        $partes = [];
        $restante = $textoSemPrefixo;
        $primeira = true;
        while ($restante !== '') {
            $cabecalho = $prefixo . ($primeira ? '' : '(continuação) ');
            $espaco = max(40, 230 - mb_strlen($cabecalho));
            $partes[] = $cabecalho . mb_substr($restante, 0, $espaco);
            $restante = mb_substr($restante, $espaco);
            $primeira = false;
        }
        foreach ($partes as $parte) {
            $r = maposApiRequest($db, $cfg, $ctxFull, 'POST', "os/{$osId}/anotacoes", ['texto' => $parte]);
            if (!$r['ok']) $avisos[] = 'Parte da anotação falhou (HTTP ' . $r['status'] . ').';
        }
        return [201, ['os_id' => $osId, 'partes' => count($partes), 'avisos' => $avisos, 'prefixo' => trim($prefixo)]];
    }
    case 'bancada/laudo_historico': {
        $osId = (int)($query['os_id'] ?? $body['os_id'] ?? 0);
        if (!$osId) return $err('os_id obrigatório.');
        $rows = [];
        $st = $conn->prepare("SELECT id, os_id, usuarios_id, usuario_nome, laudo, origem, created_at
            FROM `{$p}bancada_laudo_historico` WHERE os_id = ? ORDER BY id DESC LIMIT 50");
        $st->bind_param('i', $osId); $st->execute();
        $res = $st->get_result();
        while ($r = $res->fetch_assoc()) $rows[] = $r;
        $st->close();
        return [200, ['os_id' => $osId, 'versoes' => $rows]];
    }
    case 'bancada/cronometro': {
        // Cronômetro gravado de verdade: sessão por OS/técnico.
        // acao: iniciar|pausar|retomar|estado. Pausar fecha a sessão
        // (segundos gravados); retomar abre outra — o total soma.
        $osId = (int)($body['os_id'] ?? $query['os_id'] ?? 0);
        $acao = strtolower(trim((string)($body['acao'] ?? $query['acao'] ?? 'estado')));
        if (!$osId) return $err('os_id obrigatório.');
        $sessaoAberta = null;
        $st = $conn->prepare("SELECT * FROM `{$p}bancada_sessoes`
            WHERE os_id = ? AND usuarios_id = ? AND finalizada_em IS NULL ORDER BY id DESC LIMIT 1");
        $st->bind_param('ii', $osId, $usuarioId); $st->execute();
        $sessaoAberta = $st->get_result()->fetch_assoc() ?: null; $st->close();
        if (in_array($acao, ['iniciar', 'retomar'], true)) {
            if (!$usuarioId) return $err('usuario_id obrigatório.');
            if (!$sessaoAberta) {
                $st = $conn->prepare("INSERT INTO `{$p}bancada_sessoes` (os_id, usuarios_id) VALUES (?,?)");
                $st->bind_param('ii', $osId, $usuarioId); $st->execute();
                $sessaoId = (int)$conn->insert_id; $st->close();
                $st = $conn->prepare("SELECT * FROM `{$p}bancada_sessoes` WHERE id = ?");
                $st->bind_param('i', $sessaoId); $st->execute();
                $sessaoAberta = $st->get_result()->fetch_assoc(); $st->close();
            }
        } elseif ($acao === 'pausar') {
            if ($sessaoAberta) {
                $seg = max(0, time() - strtotime((string)$sessaoAberta['iniciada_em']));
                $sid = (int)$sessaoAberta['id'];
                $conn->query("UPDATE `{$p}bancada_sessoes` SET finalizada_em = NOW(), segundos = {$seg} WHERE id = {$sid}");
                $sessaoAberta = null;
            }
        } elseif ($acao !== 'estado') {
            return $err('Ação inválida: use iniciar, pausar, retomar ou estado.');
        }
        $total = 0; $sessoes = [];
        $st = $conn->prepare("SELECT * FROM `{$p}bancada_sessoes` WHERE os_id = ? ORDER BY id DESC LIMIT 50");
        $st->bind_param('i', $osId); $st->execute();
        $res = $st->get_result();
        while ($sr = $res->fetch_assoc()) {
            $seg = $sr['segundos'] !== null ? (int)$sr['segundos']
                : max(0, time() - strtotime((string)$sr['iniciada_em']));
            $sr['segundos_atual'] = $seg;
            if ((int)$sr['usuarios_id'] === $usuarioId) $total += $seg;
            $sessoes[] = $sr;
        }
        $st->close();
        return [200, ['os_id' => $osId, 'sessao_aberta' => $sessaoAberta,
            'total_segundos_tecnico' => $total, 'sessoes' => $sessoes]];
    }
    case 'bancada/finalizar': {
        // Finalizar serviço: fecha sessão aberta, grava checklist de
        // saída e muda o status da OS (status_id ou nome; padrão:
        // primeiro status ativo da etapa finalizada).
        $osId = (int)($body['os_id'] ?? 0);
        if (!$osId) return $err('os_id obrigatório.');
        $checklist = is_array($body['checklist'] ?? null) ? $body['checklist'] : [];
        $itensCheck = [];
        foreach ($checklist as $item) {
            if (is_array($item)) {
                $itensCheck[] = ['item' => mb_substr(trim((string)($item['item'] ?? '')), 0, 160),
                    'ok' => !empty($item['ok'])];
            } elseif (is_string($item) && trim($item) !== '') {
                $itensCheck[] = ['item' => mb_substr(trim($item), 0, 160), 'ok' => true];
            }
        }
        $pendentes = array_filter($itensCheck, fn($i) => !$i['ok']);
        if ($pendentes && empty($body['confirmar_pendentes'])) {
            return [409, ['code' => 'CHECKLIST_PENDENTE',
                'message' => 'Checklist de saída com item(ns) não conferido(s): '
                    . implode(', ', array_column($pendentes, 'item'))
                    . '. Confira ou confirme finalizar mesmo assim.',
                'pendentes' => array_values($pendentes)]];
        }
        $avisos = [];
        // Fecha sessão aberta do técnico (tempo gravado).
        $segundosSessao = null;
        $st = $conn->prepare("SELECT * FROM `{$p}bancada_sessoes`
            WHERE os_id = ? AND usuarios_id = ? AND finalizada_em IS NULL ORDER BY id DESC LIMIT 1");
        $st->bind_param('ii', $osId, $usuarioId); $st->execute();
        $aberta = $st->get_result()->fetch_assoc() ?: null; $st->close();
        $checklistJson = json_encode($itensCheck, JSON_UNESCAPED_UNICODE);
        if ($aberta) {
            $segundosSessao = max(0, time() - strtotime((string)$aberta['iniciada_em']));
            $st = $conn->prepare("UPDATE `{$p}bancada_sessoes` SET finalizada_em = NOW(),
                segundos = ?, checklist_saida = ? WHERE id = ?");
            $sid = (int)$aberta['id'];
            $st->bind_param('isi', $segundosSessao, $checklistJson, $sid);
            $st->execute(); $st->close();
        }
        // Status destino: id/nome informado ou etapa finalizada.
        $statusId = (int)($body['status_id'] ?? 0);
        $statusNome = trim((string)($body['status'] ?? ''));
        if (!$statusId && $statusNome === '') {
            try {
                $resSt = $conn->query("SELECT id, nome FROM os_status
                    WHERE etapa = 'finalizada' AND COALESCE(ativo,1) = 1 ORDER BY id LIMIT 1");
                if ($resSt && ($rowSt = $resSt->fetch_assoc())) {
                    $statusId = (int)$rowSt['id']; $statusNome = (string)$rowSt['nome'];
                }
            } catch (Throwable $e) { /* sem os_status: avisa abaixo */ }
        }
        $statusAplicado = null;
        if ($statusId || $statusNome !== '') {
            $corpo = $statusId ? ['status_id' => $statusId] : ['status' => $statusNome];
            $r = maposApiRequest($db, $cfg, $ctxFull, 'PATCH', "os/{$osId}", $corpo);
            if ($r['ok']) {
                $statusAplicado = $statusNome !== '' ? $statusNome : ('#' . $statusId);
                if ($aberta) {
                    $st = $conn->prepare("UPDATE `{$p}bancada_sessoes` SET status_os_destino = ? WHERE id = ?");
                    $st->bind_param('si', $statusAplicado, $sid); $st->execute(); $st->close();
                }
            } else {
                $avisos[] = 'Serviço finalizado na bancada, mas o status da OS não mudou (HTTP '
                    . $r['status'] . '). Mude o status na OS.';
            }
        } else {
            $avisos[] = 'Nenhum status de etapa finalizada cadastrado na base: status da OS não foi alterado.';
        }
        $prefixo = bancadaPrefixoAutor((string)($body['usuario_nome'] ?? ''));
        $tempoTxt = $segundosSessao !== null
            ? ' Tempo da sessão: ' . gmdate('H:i:s', $segundosSessao) . '.' : '';
        $checkTxt = $itensCheck
            ? ' Checklist: ' . implode('; ', array_map(
                fn($i) => ($i['ok'] ? '[ok] ' : '[pendente] ') . $i['item'], $itensCheck)) . '.'
            : '';
        maposApiRequest($db, $cfg, $ctxFull, 'POST', "os/{$osId}/anotacoes",
            ['texto' => mb_substr($prefixo . 'Serviço finalizado na bancada.' . $tempoTxt . $checkTxt, 0, 240)]);
        return [200, ['os_id' => $osId, 'finalizado' => true,
            'segundos_sessao' => $segundosSessao, 'status_os' => $statusAplicado,
            'checklist' => $itensCheck, 'avisos' => $avisos]];
    }
    case 'bancada/fila': {
        // Prioridade/prazo da OS na fila (não mexe no prazo nativo).
        $osId = (int)($body['os_id'] ?? 0);
        if (!$osId) return $err('os_id obrigatório.');
        $prioridade = strtolower(trim((string)($body['prioridade'] ?? 'normal')));
        if (!in_array($prioridade, ['baixa', 'normal', 'alta', 'urgente'], true)) {
            return $err('Prioridade inválida: use baixa, normal, alta ou urgente.');
        }
        $prazo = pmDataOuNull($body['prazo'] ?? null);
        $responsavel = !empty($body['responsavel_id']) ? (int)$body['responsavel_id'] : null;
        $st = $conn->prepare("INSERT INTO `{$p}bancada_fila` (os_id, prioridade, prazo, responsavel_id, atualizado_por)
            VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE prioridade = VALUES(prioridade),
            prazo = VALUES(prazo), responsavel_id = VALUES(responsavel_id),
            atualizado_por = VALUES(atualizado_por)");
        $st->bind_param('issii', $osId, $prioridade, $prazo, $responsavel, $usuarioId);
        $st->execute(); $st->close();
        return [200, ['os_id' => $osId, 'prioridade' => $prioridade, 'prazo' => $prazo,
            'responsavel_id' => $responsavel]];
    }
    case 'bancada/transferir': {
        // Transferir p/ outro técnico (muda técnico da OS via APIv2 +
        // importada p/ ele) ou devolver (sai da minha bancada).
        $osId = (int)($body['os_id'] ?? 0);
        $acao = strtolower(trim((string)($body['acao'] ?? 'transferir')));
        if (!$osId) return $err('os_id obrigatório.');
        if ($acao === 'devolver') {
            $st = $conn->prepare("DELETE FROM `{$p}bancada_os_importadas` WHERE os_id = ? AND usuarios_id = ?");
            $st->bind_param('ii', $osId, $usuarioId); $st->execute(); $st->close();
            return [200, ['os_id' => $osId, 'devolvida' => true,
                'message' => 'OS saiu da sua bancada (o técnico da OS não mudou).']];
        }
        $novoTecnico = (int)($body['tecnico_id'] ?? $body['responsavel_id'] ?? 0);
        if (!$novoTecnico) return $err('Informe o técnico que vai receber a OS.');
        $r = maposApiRequest($db, $cfg, $ctxFull, 'PATCH', "os/{$osId}", ['tecnico_id' => $novoTecnico]);
        if (!$r['ok']) {
            return [502, ['code' => 'MAPOS_API_ERROR',
                'message' => 'Não foi possível transferir a OS (HTTP ' . $r['status'] . '). Confira se o técnico está ativo.']];
        }
        $st = $conn->prepare("INSERT IGNORE INTO `{$p}bancada_os_importadas` (os_id, usuarios_id) VALUES (?,?)");
        $st->bind_param('ii', $osId, $novoTecnico); $st->execute(); $st->close();
        $st = $conn->prepare("DELETE FROM `{$p}bancada_os_importadas` WHERE os_id = ? AND usuarios_id = ?");
        $st->bind_param('ii', $osId, $usuarioId); $st->execute(); $st->close();
        $st = $conn->prepare("INSERT INTO `{$p}bancada_fila` (os_id, responsavel_id, atualizado_por)
            VALUES (?,?,?) ON DUPLICATE KEY UPDATE responsavel_id = VALUES(responsavel_id),
            atualizado_por = VALUES(atualizado_por)");
        $st->bind_param('iii', $osId, $novoTecnico, $usuarioId); $st->execute(); $st->close();
        $prefixo = bancadaPrefixoAutor((string)($body['usuario_nome'] ?? ''));
        maposApiRequest($db, $cfg, $ctxFull, 'POST', "os/{$osId}/anotacoes",
            ['texto' => mb_substr($prefixo . 'OS transferida para o técnico #' . $novoTecnico . '.', 0, 240)]);
        return [200, ['os_id' => $osId, 'transferida_para' => $novoTecnico]];
    }
    case 'bancada/anexo_meta': {
        $osId = (int)($body['os_id'] ?? 0);
        $anexoId = (int)($body['anexo_id'] ?? 0);
        if (!$osId || !$anexoId) return $err('os_id e anexo_id obrigatórios.');
        $legenda = mb_substr(trim((string)($body['legenda'] ?? '')), 0, 255) ?: null;
        $momento = strtolower(trim((string)($body['momento'] ?? '')));
        if ($momento !== '' && !in_array($momento, ['antes', 'durante', 'depois'], true)) {
            return $err('Momento inválido: use antes, durante ou depois.');
        }
        $momento = $momento !== '' ? $momento : null;
        $st = $conn->prepare("INSERT INTO `{$p}bancada_anexos_meta` (os_id, anexo_id, legenda, momento, atualizado_por)
            VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE legenda = VALUES(legenda),
            momento = VALUES(momento), atualizado_por = VALUES(atualizado_por)");
        $st->bind_param('iissi', $osId, $anexoId, $legenda, $momento, $usuarioId);
        $st->execute(); $st->close();
        return [200, ['os_id' => $osId, 'anexo_id' => $anexoId,
            'legenda' => $legenda, 'momento' => $momento]];
    }
    case 'bancada/anexo_excluir': {
        $osId = (int)($body['os_id'] ?? 0);
        $anexoId = (int)($body['anexo_id'] ?? 0);
        if (!$osId || !$anexoId) return $err('os_id e anexo_id obrigatórios.');
        $r = maposApiRequest($db, $cfg, $ctxFull, 'DELETE', "os/{$osId}/anexos/{$anexoId}");
        if (!$r['ok']) {
            return [502, ['code' => 'MAPOS_API_ERROR',
                'message' => 'Não foi possível excluir o anexo (HTTP ' . $r['status'] . ').']];
        }
        $conn->query("DELETE FROM `{$p}bancada_anexos_meta` WHERE os_id = {$osId} AND anexo_id = {$anexoId}");
        return [200, ['os_id' => $osId, 'anexo_id' => $anexoId, 'excluido' => true]];
    }
    case 'bancada/exportar': {
        // Exporta sessões de bancada do período (tempo real por OS/técnico).
        $inicio = pmDataOuNull($query['inicio'] ?? null) ?: date('Y-m-d', strtotime('-29 days'));
        $fim = pmDataOuNull($query['fim'] ?? null) ?: date('Y-m-d');
        $rows = [];
        $st = $conn->prepare("SELECT s.os_id, u.nome AS tecnico, s.iniciada_em, s.finalizada_em,
                s.segundos, s.status_os_destino
            FROM `{$p}bancada_sessoes` s LEFT JOIN usuarios u ON u.idUsuarios = s.usuarios_id
            WHERE s.iniciada_em BETWEEN ? AND ? ORDER BY s.iniciada_em");
        $iniDt = $inicio . ' 00:00:00'; $fimDt = $fim . ' 23:59:59';
        $st->bind_param('ss', $iniDt, $fimDt); $st->execute();
        $res = $st->get_result();
        while ($r = $res->fetch_assoc()) {
            $seg = $r['segundos'] !== null ? (int)$r['segundos']
                : max(0, time() - strtotime((string)$r['iniciada_em']));
            $rows[] = [$r['os_id'], $r['tecnico'] ?? '', $r['iniciada_em'], $r['finalizada_em'] ?? '(aberta)',
                gmdate('H:i:s', $seg), $seg, $r['status_os_destino'] ?? ''];
        }
        $st->close();
        $arquivo = pmExportarArquivo('bancada-sessoes-' . $inicio . '-a-' . $fim,
            ['OS', 'Técnico', 'Início', 'Fim', 'Tempo', 'Segundos', 'Status destino'],
            $rows, (string)($query['formato'] ?? 'csv'));
        return [200, $arquivo + ['linhas' => count($rows)]];
    }
    case 'pedidos/relatorios': {
        $inicio = trim((string)($query['inicio'] ?? '')); $fim = trim((string)($query['fim'] ?? ''));
        $inicioDt = preg_match('/^\d{4}-\d{2}-\d{2}$/', $inicio) ? $inicio . ' 00:00:00' : date('Y-m-d 00:00:00', strtotime('-29 days'));
        $fimDt = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fim) ? $fim . ' 23:59:59' : date('Y-m-d 23:59:59');
        $agg = function (string $sql, array $params = []) use ($conn): array {
            $st = $conn->prepare($sql);
            if ($params) { $t = ''; foreach ($params as $v) $t .= is_int($v) ? 'i' : 's'; $st->bind_param($t, ...$params); }
            $st->execute(); $rows = []; $res = $st->get_result();
            while ($r = $res->fetch_assoc()) $rows[] = $r;
            $st->close(); return $rows;
        };
        $porTipoStatus = $agg("SELECT tipo, status, COUNT(*) quantidade,
            COALESCE(SUM(valor_bruto),0) bruto, COALESCE(SUM(valor_abatido),0) abatido,
            COALESCE(SUM(valor_liquido),0) liquido FROM `{$p}pedidos`
            WHERE created_at BETWEEN ? AND ? GROUP BY tipo, status ORDER BY tipo, status", [$inicioDt, $fimDt]);
        $porDia = $agg("SELECT DATE(created_at) dia, COUNT(*) quantidade, COALESCE(SUM(valor_liquido),0) liquido
            FROM `{$p}pedidos` WHERE created_at BETWEEN ? AND ? GROUP BY DATE(created_at) ORDER BY dia", [$inicioDt, $fimDt]);
        $pendentes = $agg("SELECT id, codigo, tipo, status, clientes_id, valor_liquido, created_at,
            DATEDIFF(NOW(), created_at) dias_aberto FROM `{$p}pedidos`
            WHERE status IN ('Aberto','Aguardando aprovação') AND aprovado_em IS NULL
            ORDER BY created_at ASC LIMIT 100");
        $trocas = $agg("SELECT tipo, status, COUNT(*) quantidade, COALESCE(SUM(valor_credito),0) credito
            FROM `{$p}pedidos_trocas` WHERE created_at BETWEEN ? AND ? GROUP BY tipo, status ORDER BY tipo, status", [$inicioDt, $fimDt]);
        $faturados = $agg("SELECT COUNT(*) quantidade, COALESCE(SUM(valor_liquido),0) liquido FROM `{$p}pedidos`
            WHERE faturado_em BETWEEN ? AND ?", [$inicioDt, $fimDt]);
        $num = fn($rows) => array_map(function ($r) {
            foreach ($r as $k => $v) if (is_numeric($v) && $k !== 'codigo' && $k !== 'dia') $r[$k] = $v + 0;
            return $r;
        }, $rows);
        // Pedidos do site no período (fila do Painel, mesma do
        // Site/Orçamentos): recebidos, com anexo e p/ onde foram.
        $siteRel = ['recebidos' => 0, 'novos' => 0, 'com_anexo' => 0,
            'viraram_pedido' => 0, 'viraram_os' => 0, 'viraram_venda' => 0,
            'produto_cadastrado' => 0, 'arquivados' => 0];
        try {
            ensureSiteSchema($db);
            $rowSite = frenteCDbOne($db,
                'SELECT COUNT(*) AS recebidos,'
                . " SUM(CASE WHEN status = 'novo' THEN 1 ELSE 0 END) AS novos,"
                . ' SUM(CASE WHEN pedido_id IS NOT NULL THEN 1 ELSE 0 END) AS viraram_pedido,'
                . ' SUM(CASE WHEN os_id IS NOT NULL THEN 1 ELSE 0 END) AS viraram_os,'
                . ' SUM(CASE WHEN venda_id IS NOT NULL THEN 1 ELSE 0 END) AS viraram_venda,'
                . ' SUM(CASE WHEN produto_id IS NOT NULL THEN 1 ELSE 0 END) AS produto_cadastrado,'
                . " SUM(CASE WHEN status = 'arquivado' THEN 1 ELSE 0 END) AS arquivados"
                . ' FROM ext_site_orcamentos WHERE installation_id = ?'
                . " AND origem IN ('site', 'api') AND created_at BETWEEN ? AND ?",
                'iss', [$instId, $inicioDt, $fimDt]);
            foreach ($siteRel as $k => $v) {
                if ($k !== 'com_anexo') $siteRel[$k] = (int)($rowSite[$k] ?? 0);
            }
            $rowAnexo = frenteCDbOne($db,
                'SELECT COUNT(DISTINCT o.id) AS n FROM ext_site_orcamentos o'
                . ' JOIN ext_site_orcamento_anexos a ON a.orcamento_id = o.id'
                . ' AND a.installation_id = o.installation_id'
                . ' WHERE o.installation_id = ?'
                . " AND o.origem IN ('site', 'api') AND o.created_at BETWEEN ? AND ?",
                'iss', [$instId, $inicioDt, $fimDt]);
            $siteRel['com_anexo'] = (int)($rowAnexo['n'] ?? 0);
        } catch (Throwable $e) { /* site é acessório do relatório */ }
        return [200, ['inicio' => $inicioDt, 'fim' => $fimDt,
            'site' => $siteRel,
            'por_tipo_status' => $num($porTipoStatus), 'por_dia' => $num($porDia),
            'aprovacoes_pendentes' => $num($pendentes), 'trocas_por_tipo_status' => $num($trocas),
            'faturados_periodo' => $num($faturados)[0] ?? ['quantidade' => 0, 'liquido' => 0]]];
    }
    case 'bancada/relatorios': {
        $inicio = trim((string)($query['inicio'] ?? '')); $fim = trim((string)($query['fim'] ?? ''));
        $inicioTs = preg_match('/^\d{4}-\d{2}-\d{2}$/', $inicio) ? strtotime($inicio) : strtotime('-29 days');
        $fimTs = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fim) ? strtotime($fim . ' 23:59:59') : time();
        $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'os?pagina=1&por_pagina=100');
        if (!$r['ok']) return [502, ['code' => 'MAPOS_API_ERROR', 'message' => 'Falha ao listar OS na base (HTTP ' . $r['status'] . ').']];
        $lista = is_array($r['data']['data'] ?? null) ? $r['data']['data'] : [];
        $porTecnico = []; $porStatus = []; $comLaudo = 0; $semLaudo = 0; $tempos = []; $noPeriodo = 0;
        foreach ($lista as $os) {
            $ini = strtotime((string)($os['data_inicial'] ?? $os['created_at'] ?? '')) ?: null;
            if ($ini && ($ini < $inicioTs || $ini > $fimTs)) continue;
            $noPeriodo++;
            $tecId = (int)($os['tecnico']['id'] ?? 0);
            $tecNome = (string)($os['tecnico']['nome'] ?? ($tecId ? 'Técnico #' . $tecId : 'Sem técnico'));
            $porTecnico[$tecId] ??= ['tecnico_id' => $tecId ?: null, 'tecnico_nome' => $tecNome, 'quantidade_os' => 0, 'com_laudo' => 0];
            $porTecnico[$tecId]['quantidade_os']++;
            $status = (string)($os['status']['nome'] ?? $os['status'] ?? 'Sem status');
            $porStatus[$status] ??= ['status' => $status, 'quantidade_os' => 0];
            $porStatus[$status]['quantidade_os']++;
            $laudo = trim((string)($os['laudo_tecnico'] ?? ''));
            if ($laudo !== '') { $comLaudo++; $porTecnico[$tecId]['com_laudo']++; } else $semLaudo++;
            $fimOs = strtotime((string)($os['data_final'] ?? '')) ?: null;
            if ($ini && $fimOs && $fimOs >= $ini) $tempos[] = ($fimOs - $ini) / 86400;
        }
        $importadas = [];
        $res = $conn->query("SELECT usuarios_id, COUNT(*) quantidade FROM `{$p}bancada_os_importadas` GROUP BY usuarios_id");
        if ($res) while ($row = $res->fetch_assoc()) $importadas[] = ['usuario_id' => (int)$row['usuarios_id'], 'quantidade_os' => (int)$row['quantidade']];
        $sessoesResumo = [];
        try {
            $st = $conn->prepare("SELECT s.usuarios_id, u.nome AS tecnico_nome,
                    COUNT(*) AS sessoes, COUNT(DISTINCT s.os_id) AS os_atendidas,
                    COALESCE(SUM(s.segundos),0) AS segundos
                FROM `{$p}bancada_sessoes` s LEFT JOIN usuarios u ON u.idUsuarios = s.usuarios_id
                WHERE s.iniciada_em BETWEEN ? AND ? AND s.finalizada_em IS NOT NULL
                GROUP BY s.usuarios_id, u.nome ORDER BY segundos DESC");
            $iniDt = date('Y-m-d 00:00:00', $inicioTs); $fimDt = date('Y-m-d H:i:s', $fimTs);
            $st->bind_param('ss', $iniDt, $fimDt); $st->execute();
            $resSes = $st->get_result();
            while ($sr = $resSes->fetch_assoc()) {
                $sr['tempo'] = gmdate('H:i:s', (int)$sr['segundos']);
                $sessoesResumo[] = $sr;
            }
            $st->close();
        } catch (Throwable $e) { /* sessões são acessório do relatório */ }
        return [200, ['inicio' => date('Y-m-d', $inicioTs), 'fim' => date('Y-m-d', $fimTs),
            'tempo_bancada_sessoes' => $sessoesResumo,
            'total_os_periodo' => $noPeriodo, 'por_tecnico' => array_values($porTecnico),
            'por_status' => array_values($porStatus),
            'laudos' => ['com_laudo' => $comLaudo, 'sem_laudo' => $semLaudo],
            'tempo_bancada_dias' => ['os_com_data_final' => count($tempos),
                'media' => $tempos ? round(array_sum($tempos) / count($tempos), 2) : null,
                'minimo' => $tempos ? round(min($tempos), 2) : null,
                'maximo' => $tempos ? round(max($tempos), 2) : null],
            'os_importadas_por_usuario' => $importadas,
            'aviso' => 'Baseado nas 100 OS mais recentes da APIv2 filtradas pelo período (data inicial); laudo conta o campo laudo_tecnico quando a listagem o traz.']];
    }
    }
    } catch (Throwable $e) {
        return [500, ['code' => 'INTERNAL', 'message' => 'Erro tratado no Painel: ' . $e->getMessage()]];
    } finally {
        $conn->close();
    }
    return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de módulo não encontrada.']];
}

/** Prefixo de origem da Bancada: "[Bancada · Nome do usuário] ". */
function bancadaPrefixoAutor(string $usuarioNome): string {
    $autor = mb_substr(trim($usuarioNome) ?: 'Técnico', 0, 60);
    $autor = str_replace(['[', ']', "\n", "\r"], '', $autor);
    return '[Bancada · ' . $autor . '] ';
}

/** Nome de arquivo de anexo da Bancada com origem e usuário. */
function bancadaNomeAnexo(string $fileName, string $usuarioNome): string {
    $base = basename(str_replace('\\', '/', $fileName)) ?: 'anexo';
    if (str_starts_with(mb_strtolower($base), 'bancada-')) return $base;
    $autor = mb_strtolower(trim($usuarioNome) ?: 'tecnico');
    $autor = strtr($autor, ['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','é'=>'e','ê'=>'e','í'=>'i','ó'=>'o','ô'=>'o','õ'=>'o','ú'=>'u','ç'=>'c']);
    $autor = trim((string)preg_replace('/[^a-z0-9]+/', '-', $autor), '-');
    return 'bancada-' . ($autor !== '' ? $autor . '-' : '') . $base;
}

/** Resumo de anexo da OS p/ a Bancada (sem URL/caminho interno). */
function bancadaAnexoResumo(array $anexo): array {
    $nome = (string)($anexo['nome'] ?? $anexo['arquivo'] ?? '');
    $ext = strtolower(pathinfo($nome, PATHINFO_EXTENSION));
    $tipo = 'outro';
    if (!empty($anexo['imagem']) || in_array($ext, ['jpg','jpeg','png','gif','bmp','webp','svg','avif'], true)) $tipo = 'imagem';
    elseif (in_array($ext, ['mp4','webm','mov','m4v','ogg','ogv'], true)) $tipo = 'video';
    elseif (in_array($ext, ['pdf','txt','doc','docx','xls','xlsx','csv','odt','ods'], true)) $tipo = 'documento';
    return [
        'id' => (int)($anexo['id'] ?? 0),
        'nome' => $nome,
        'extensao' => $ext,
        'tipo' => $tipo,
        'imagem' => $tipo === 'imagem',
        'tem_miniatura' => !empty($anexo['miniatura_url']),
    ];
}

/**
 * Baixa o binário de um anexo da OS pela APIv2 (download autenticado),
 * p/ a Bancada exibir miniatura/visualização. O Painel usa a credencial
 * da instalação; módulo/navegador nunca a veem, nem caminho interno.
 * Sem Range (a base não o suporta): o arquivo vem inteiro.
 */
function bancadaBaixarAnexoOs(LocalDbAdapter $db, array $cfg, array $ctx,
                              int $osId, int $anexoId, bool $miniatura, bool $download): array {
    maposApiRequest($db, $cfg, $ctx, 'GET', 'os/' . $osId); // token válido
    $st = $db->prepare('SELECT api_token_enc, url FROM ext_installations WHERE id = ? LIMIT 1');
    $instId = (int)($ctx['installation_id'] ?? $ctx['id'] ?? 0);
    $st->bind_param('i', $instId);
    $st->execute();
    $row = $st->get_result()->fetch_assoc() ?: [];
    $st->close();
    $token = decryptTokenCfg((string)($row['api_token_enc'] ?? ''), $cfg);
    $base = preg_replace('#/index\.php$#i', '', rtrim((string)($row['url'] ?? $ctx['installation_url'] ?? ''), '/'));
    if ($token === '' || $base === '') {
        return ['ok' => false, 'status' => 502, 'conteudo' => '', 'content_type' => '', 'nome' => ''];
    }
    $qs = http_build_query(array_filter(['miniatura' => $miniatura ? 'true' : null,
                                         'download' => $download ? 'true' : null]));
    $ch = curl_init($base . '/index.php/api/v2/os/' . $osId . '/anexos/' . $anexoId . ($qs ? '?' . $qs : ''));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 180, CURLOPT_HEADER => true,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token],
    ] + pmCurlTlsOpts(instalacaoTlsInseguro($ctx)));
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    if ($raw === false || $status < 200 || $status >= 300) {
        return ['ok' => false, 'status' => $status >= 400 ? $status : 502,
                'conteudo' => '', 'content_type' => '', 'nome' => ''];
    }
    $headers = substr((string)$raw, 0, $headerSize);
    $contentType = '';
    $nome = '';
    if (preg_match('/^Content-Type:\s*([^;\r\n]+)/mi', $headers, $m)) $contentType = trim($m[1]);
    if (preg_match('/filename="?([^"\r\n]+)"?/i', $headers, $m)) $nome = basename(trim($m[1]));
    return ['ok' => true, 'status' => 200, 'conteudo' => substr((string)$raw, $headerSize),
            'content_type' => $contentType, 'nome' => $nome];
}
