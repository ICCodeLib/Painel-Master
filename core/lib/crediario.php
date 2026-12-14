<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: crediario
 * Crediário do Cliente (limite, termômetro, movimentos, API).
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */


/**
 * Credita o valor da troca como saldo a favor no Crediário do Cliente
 * (movimentação tipo credito_troca, efeito negativo, idempotente por
 * uuid troca-credito-<id>: repetir não credita de novo). Exige o
 * módulo Crediário implantado na base. Retorna [movimentacao, resumo]
 * ou [null, erro[status,payload]].
 */
function crediarioCreditarTroca(LocalDbAdapter $db, array $inst, mysqli|PmBaseDb $conn, string $p,
                                int $clienteId, ?string $clienteNome, int $trocaId,
                                int $valorCentavos, int $usuarioId, string $uuidOverride = ''): array {
    if (!crediarioInstalado($db, (int)($inst['id'] ?? 0))) {
        return [null, [422, ['code' => 'CREDIARIO_NAO_INSTALADO',
            'message' => 'Para deixar o crédito da troca como saldo de troca, instale/ative o módulo '
                . 'Crediário do Cliente nesta base — ou escolha abater o crédito na conversão para venda/OS.']]];
    }
    ensureCrediarioSchema($conn, $p);
    $config = crediarioConfig($db, $inst);
    $mov = crediarioRegistrarMov($conn, $p, [
        'uuid' => $uuidOverride !== '' ? $uuidOverride : 'troca-credito-' . $trocaId,
        'cliente_id' => $clienteId, 'cliente_nome' => $clienteNome,
        'tipo' => 'credito_troca', 'valor_centavos' => $valorCentavos,
        'efeito_saldo_centavos' => -$valorCentavos,
        'forma' => 'troca', 'origem_tipo' => 'troca', 'origem_id' => $trocaId,
        'descricao' => pmDescricaoLancamento(['origem' => 'Saldo de troca',
            'numero' => 'Troca Nº ' . $trocaId, 'detalhe' => 'uso futuro, separado do limite',
            'contraparte' => (string)($clienteNome ?? '')]),
        'usuario_id' => $usuarioId ?: null,
    ]);
    return [$mov, crediarioResumoCliente($conn, $p, $config, $clienteId, $clienteNome)];
}



/* =====================================================================
 * Crediário do Cliente via Painel (backend das rotas crediario/*)
 * ---------------------------------------------------------------------
 * Módulo mapos-pagar-depois (independente, menu Extras
 * "Crediário do Cliente" desde a v1.0.3; slug/rotas/tabelas/chaves
 * mantidos, controller Pagar_depois). Dados próprios em
 * app_crediario_clientes / app_crediario_movimentacoes (prefixo
 * configurável), lidos/gravados SÓ pelo Painel no banco da base;
 * cliente/OS/venda nativos só pela APIv2 (maposApiRequest). Valores
 * sempre em CENTAVOS (inteiro). Saldo utilizado = soma de
 * efeito_saldo_centavos das movimentações (uso +, pagamento/estorno
 * -, ajuste com sinal, pagamento_no_ato 0 — só histórico).
 *
 * Configurações vivem na central (Extras → Configurações do Painel,
 * configSchema do manifesto): limite_padrao (R$), exigir_admin_acima_limite,
 * permitir_estourar_confirmacao, prazo_padrao_dias. (Tema segue a
 * base; themeMode removido do schema e forçado 'auto'.)
 *
 * Integração PDV: com o módulo implantado na base, a forma "fiado" do
 * PDV valida o limite na finalização (moduleApiPdv chama
 * crediarioValidarUso) e registra uso idempotente por uuid da venda;
 * sem fiado e com cliente identificado, registra pagamento_no_ato
 * (histórico, sem consumir limite). Sem o módulo implantado, o PDV
 * segue como antes. Cancelar venda do PDV estorna o uso.
 *
 * Termômetro do cliente (verde padrão/amarelo/vermelho, só admin
 * altera) + saldo são expostos na busca de clientes dos módulos
 * nossos (pdv/clientes, equipamentos/clientes e mapos/clientes para
 * slugs da lista crediarioSlugsComTermometro) para o ponto discreto
 * nos seletores — nunca em comprovante/documento do cliente.
 *
 * Faturamento nativo de OS/venda (telas da base) não tem gancho na
 * APIv2: o uso/pagamento vinculado a OS/venda é registrado na tela
 * do módulo (crediario/uso, crediario/pagamento_no_ato) ou pelo PDV
 * ao importar OS/pedido. Limite documentado em
 * docs/PAGAR-DEPOIS-BACKEND.md.
 * ===================================================================== */

function crediarioConfigPadrao(): array {
    return [
        'limite_padrao' => 0,
        'exigir_admin_acima_limite' => true,
        'permitir_estourar_confirmacao' => false,
        'prazo_padrao_dias' => 30,
        'baixar_lancamento_recebimento' => true,
        'juros_mes_pct' => 1, 'multa_pct' => 2, 'pix_chave' => '',
        // Pagamentos na área do cliente (mine): ligado por padrão;
        // desligado, cliente/pendencias e enviar recusam (fila da
        // equipe continua) — gate em lib/cliente-pagamentos.php.
        'area_cliente_ativa' => true,
        'themeMode' => 'auto',
    ];
}

/** Config efetiva: padrão + central (Extras → Configurações do Painel). */
function crediarioConfig(LocalDbAdapter $db, array $inst): array {
    $config = crediarioConfigPadrao();
    try {
        $row = moduleConfigModuleRow($db, 'mapos-pagar-depois');
        if ($row) {
            [, $values] = moduleConfigEffective($db, $inst, $row);
            foreach ($config as $k => $v) {
                if (array_key_exists($k, $values)) $config[$k] = $values[$k];
            }
        }
    } catch (Throwable $e) {
        // Config ilegível não derruba o crediário: vale o padrão.
    }
    $config['limite_padrao_centavos'] = max(0, (int)round(((float)str_replace(',', '.', (string)$config['limite_padrao'])) * 100));
    $config['exigir_admin_acima_limite'] = !empty($config['exigir_admin_acima_limite']);
    $config['permitir_estourar_confirmacao'] = !empty($config['permitir_estourar_confirmacao']);
    $config['prazo_padrao_dias'] = max(0, min(3650, (int)$config['prazo_padrao_dias']));
    $config['baixar_lancamento_recebimento'] = !empty($config['baixar_lancamento_recebimento']);
    $config['juros_mes_pct'] = max(0, min(30, (float)str_replace(',', '.', (string)($config['juros_mes_pct'] ?? 1))));
    $config['multa_pct'] = max(0, min(30, (float)str_replace(',', '.', (string)($config['multa_pct'] ?? 2))));
    $config['pix_chave'] = mb_substr(trim((string)($config['pix_chave'] ?? '')), 0, 140);
    $config['area_cliente_ativa'] = !empty($config['area_cliente_ativa']);
    // Tema segue a base (themeMode antigo salvo é ignorado).
    $config['themeMode'] = 'auto';
    return $config;
}

/** Módulo implantado e ativo nesta instalação? (gate das integrações) */
function crediarioInstalado(LocalDbAdapter $db, int $installationId): bool {
    try {
        $st = $db->prepare(
            "SELECT d.id FROM ext_module_deployments d JOIN ext_modules m ON m.id = d.module_id
             WHERE d.installation_id = ? AND m.slug = 'mapos-pagar-depois'
               AND d.status = 'active' AND d.connection_status = 'connected' LIMIT 1");
        $st->bind_param('i', $installationId);
        $st->execute();
        $ok = (bool)$st->get_result()->fetch_assoc();
        $st->close();
        return $ok;
    } catch (Throwable $e) {
        return false;
    }
}

/** Slugs nossos que recebem termômetro+saldo na busca de clientes. */
function crediarioSlugsComTermometro(): array {
    return ['mapos-pagar-depois', 'mapos-pdv', 'mapos-pedidos-trocas',
            'mapos-equipamentos', 'mapos-bancada'];
}

function ensureCrediarioSchema(mysqli|PmBaseDb $conn, string $prefix = 'app_'): void {
    $p = sanitizeMaposTablePrefix($prefix);
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}crediario_clientes` (
      `cliente_id` INT NOT NULL, `cliente_nome` VARCHAR(180) NULL,
      `limite_centavos` BIGINT NULL,
      `termometro` VARCHAR(16) NOT NULL DEFAULT 'verde',
      `observacao` VARCHAR(255) NULL,
      `atualizado_por` INT NULL, `atualizado_por_nome` VARCHAR(120) NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`cliente_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}crediario_movimentacoes` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `uuid` VARCHAR(80) NULL,
      `cliente_id` INT NOT NULL, `cliente_nome` VARCHAR(180) NULL,
      `tipo` VARCHAR(24) NOT NULL,
      `valor_centavos` BIGINT NOT NULL DEFAULT 0,
      `efeito_saldo_centavos` BIGINT NOT NULL DEFAULT 0,
      `forma` VARCHAR(40) NULL, `origem_tipo` VARCHAR(24) NULL, `origem_id` INT NULL,
      `descricao` VARCHAR(255) NULL, `observacao` VARCHAR(255) NULL,
      `vencimento` DATE NULL, `estorno_de_id` INT UNSIGNED NULL,
      `acima_limite` TINYINT(1) NOT NULL DEFAULT 0,
      `confirmado` TINYINT(1) NOT NULL DEFAULT 0,
      `usuario_id` INT NULL, `usuario_nome` VARCHAR(120) NULL,
      `detalhes` JSON NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_crediario_mov_uuid` (`uuid`),
      KEY `idx_crediario_mov_cliente` (`cliente_id`,`id`),
      KEY `idx_crediario_mov_tipo_data` (`tipo`,`created_at`),
      KEY `idx_crediario_mov_origem` (`origem_tipo`,`origem_id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Essenciais 2026-12-12: fila de cobrança/promessa + prazo por cliente.
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}crediario_cobrancas` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `uuid` VARCHAR(80) NULL,
      `cliente_id` INT NOT NULL, `cliente_nome` VARCHAR(180) NULL,
      `telefone` VARCHAR(30) NOT NULL DEFAULT '', `canal` VARCHAR(20) NOT NULL DEFAULT 'whatsapp',
      `valor_centavos` BIGINT NOT NULL DEFAULT 0, `mensagem` TEXT NULL,
      `promessa_data` DATE NULL, `status` VARCHAR(20) NOT NULL DEFAULT 'registrada',
      `usuario_id` INT NULL, `usuario_nome` VARCHAR(120) NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_crediario_cobr_uuid` (`uuid`),
      KEY `idx_crediario_cobr_cliente` (`cliente_id`,`id`),
      KEY `idx_crediario_cobr_promessa` (`promessa_data`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $existentes = [];
    if ($res = @$conn->query("SHOW COLUMNS FROM `{$p}crediario_clientes`")) {
        while ($row = $res->fetch_assoc()) $existentes[strtolower((string)$row['Field'])] = true;
    }
    if (!isset($existentes['prazo_dias'])) {
        @$conn->query("ALTER TABLE `{$p}crediario_clientes` ADD COLUMN `prazo_dias` INT NULL");
    }
}

function crediarioTermometroValido(string $t): string {
    return in_array($t, ['verde', 'amarelo', 'vermelho'], true) ? $t : 'verde';
}

/** Linha do cliente no crediário (ou padrão: limite da central, verde). */
function crediarioClienteRow(mysqli|PmBaseDb $conn, string $p, int $clienteId): ?array {
    return pdvDbOne($conn, "SELECT * FROM `{$p}crediario_clientes` WHERE cliente_id = ?", [$clienteId]);
}

function crediarioSaldoCentavos(mysqli|PmBaseDb $conn, string $p, int $clienteId): int {
    $row = pdvDbOne($conn,
        "SELECT COALESCE(SUM(efeito_saldo_centavos),0) AS saldo FROM `{$p}crediario_movimentacoes` WHERE cliente_id = ?",
        [$clienteId]);
    return (int)($row['saldo'] ?? 0);
}

/**
 * Dois saldos SEPARADOS (regra do Edgar, troca simples 1.6.19m):
 * - limite (pagar depois): uso/pagamento/ajuste consomem e liberam o
 *   limite; é a dívida do cliente;
 * - saldo de troca: credito_troca entra e uso_saldo sai, sem tocar
 *   no limite nem na dívida (e vice-versa).
 * Estorno segue o bucket da movimentação original. Pagamento maior
 * que a dívida vira saldo a favor (excedente), somado ao saldo de
 * troca no total a favor, mas exibido à parte (saldo_troca_*).
 * Retorna [divida, saldo_troca, saldo_a_favor] em centavos.
 */
function crediarioBuckets(array $movs): array {
    $tipoPorId = [];
    foreach ($movs as $m) $tipoPorId[(int)($m['id'] ?? 0)] = (string)($m['tipo'] ?? '');
    $divida = 0; $saldoTrocaBruto = 0;
    foreach ($movs as $m) {
        $tipo = (string)($m['tipo'] ?? '');
        if ($tipo === 'estorno' && !empty($m['estorno_de_id'])) {
            $tipo = $tipoPorId[(int)$m['estorno_de_id']] ?? $tipo;
        }
        $efeito = (int)($m['efeito_saldo_centavos'] ?? 0);
        if (in_array($tipo, ['credito_troca', 'uso_saldo'], true)) {
            $saldoTrocaBruto -= $efeito;
        } else {
            $divida += $efeito;
        }
    }
    $excedente = 0;
    if ($divida < 0) { $excedente = -$divida; $divida = 0; }
    $saldoTroca = $saldoTrocaBruto;
    if ($saldoTroca < 0) { $divida += -$saldoTroca; $saldoTroca = 0; }
    return [$divida, $saldoTroca, $saldoTroca + $excedente];
}

/** Movimentação é do saldo de troca (não do limite)? */
function crediarioMovEhSaldoTroca(array $mov, array $tipoPorId): bool {
    $tipo = (string)($mov['tipo'] ?? '');
    if ($tipo === 'estorno' && !empty($mov['estorno_de_id'])) {
        $tipo = $tipoPorId[(int)$mov['estorno_de_id']] ?? $tipo;
    }
    return in_array($tipo, ['credito_troca', 'uso_saldo'], true);
}

/**
 * Resumo do cliente: limite (próprio ou padrão da central), dívida
 * do limite, disponível do limite, saldo de troca SEPARADO,
 * termômetro e vencidos (FIFO só do limite: pagamentos/estornos/
 * ajustes negativos cobrem os usos mais antigos; crédito de troca
 * não cobre dívida).
 */
function crediarioResumoCliente(mysqli|PmBaseDb $conn, string $p, array $config, int $clienteId, ?string $nome = null): array {
    $row = crediarioClienteRow($conn, $p, $clienteId);
    $limiteProprio = $row && $row['limite_centavos'] !== null ? (int)$row['limite_centavos'] : null;
    $limite = $limiteProprio ?? (int)$config['limite_padrao_centavos'];
    $movs = pdvDbAll($conn,
        "SELECT id, tipo, efeito_saldo_centavos, vencimento, estorno_de_id
         FROM `{$p}crediario_movimentacoes`
         WHERE cliente_id = ? AND efeito_saldo_centavos <> 0 ORDER BY id ASC", [$clienteId]);
    [$utilizado, $saldoTroca, $saldoFavor] = crediarioBuckets($movs);
    $tipoPorId = [];
    foreach ($movs as $m) $tipoPorId[(int)$m['id']] = (string)$m['tipo'];
    // Vencidos por FIFO só do limite (saldo de troca fora da fila).
    $abertos = []; // fila [valor, vencimento]
    foreach ($movs as $m) {
        if (crediarioMovEhSaldoTroca($m, $tipoPorId)) continue;
        $efeito = (int)$m['efeito_saldo_centavos'];
        if ($efeito > 0) {
            $abertos[] = ['valor' => $efeito, 'vencimento' => $m['vencimento']];
        } else {
            $cobrir = -$efeito;
            while ($cobrir > 0 && $abertos) {
                $uso = min($cobrir, $abertos[0]['valor']);
                $abertos[0]['valor'] -= $uso;
                $cobrir -= $uso;
                if ($abertos[0]['valor'] <= 0) array_shift($abertos);
            }
        }
    }
    $hoje = date('Y-m-d');
    $vencido = 0; $proximoVencimento = null;
    foreach ($abertos as $a) {
        if (!$a['vencimento']) continue;
        if ($a['vencimento'] < $hoje) $vencido += $a['valor'];
        if ($proximoVencimento === null || $a['vencimento'] < $proximoVencimento) {
            $proximoVencimento = $a['vencimento'];
        }
    }
    return [
        'cliente_id' => $clienteId,
        'cliente_nome' => $nome ?? ($row['cliente_nome'] ?? null),
        'limite_centavos' => $limite,
        'limite_proprio_centavos' => $limiteProprio,
        'limite_origem' => $limiteProprio !== null ? 'cliente' : 'padrao',
        // Dívida do limite (pagar depois). Saldo de troca é outro
        // saldo: não aumenta o disponível nem abate a dívida.
        'utilizado_centavos' => $utilizado,
        'utilizado_limite_centavos' => $utilizado,
        'saldo_troca_centavos' => $saldoTroca,
        // Total a favor (saldo de troca + pagamento excedente): no
        // faturamento paga primeiro; só a diferença vai em outra
        // forma (crediario/faturamento).
        'saldo_a_favor_centavos' => $saldoFavor,
        'disponivel_centavos' => $limite - $utilizado,
        'termometro' => crediarioTermometroValido((string)($row['termometro'] ?? 'verde')),
        'observacao' => $row['observacao'] ?? null,
        'vencido_centavos' => $vencido,
        'proximo_vencimento' => $proximoVencimento,
        'acima_limite' => $utilizado > $limite,
        'prazo_dias' => $row && isset($row['prazo_dias']) && $row['prazo_dias'] !== null
            ? (int)$row['prazo_dias'] : null,
    ];
}

/** Enriquece lista de clientes (id/nome) com crediario{...} p/ seletores. */
function crediarioEnriquecerClientes(mysqli|PmBaseDb $conn, string $p, array $config, array $clientes): array {
    foreach ($clientes as &$cli) {
        $id = (int)($cli['id'] ?? 0);
        if ($id <= 0) continue;
        $r = crediarioResumoCliente($conn, $p, $config, $id, (string)($cli['nome'] ?? ''));
        $cli['crediario'] = [
            'termometro' => $r['termometro'],
            'limite_centavos' => $r['limite_centavos'],
            'utilizado_centavos' => $r['utilizado_centavos'],
            'disponivel_centavos' => $r['disponivel_centavos'],
            'saldo_troca_centavos' => $r['saldo_troca_centavos'],
            'saldo_a_favor_centavos' => $r['saldo_a_favor_centavos'],
            'vencido_centavos' => $r['vencido_centavos'],
        ];
    }
    unset($cli);
    return $clientes;
}

/**
 * Valida um uso contra o limite. Retorna null se pode, ou
 * [status, payload] de erro (403 exige admin / 409 confirmar ou bloqueado).
 */
function crediarioValidarUso(array $config, array $resumo, int $valorCentavos, bool $usuarioAdmin, bool $confirmado): ?array {
    if ($valorCentavos <= (int)$resumo['disponivel_centavos']) return null;
    $disp = 'R$ ' . number_format(((int)$resumo['disponivel_centavos']) / 100, 2, ',', '.');
    $uso = 'R$ ' . number_format($valorCentavos / 100, 2, ',', '.');
    if (!empty($config['exigir_admin_acima_limite']) && !$usuarioAdmin) {
        return [403, ['code' => 'CREDIARIO_LIMITE',
            'message' => "Crediário de {$uso} acima do disponível do cliente ({$disp}). Acima do limite exige administrador (configuração do Crediário do Cliente).",
            'crediario' => $resumo]];
    }
    if (empty($config['permitir_estourar_confirmacao'])) {
        return [409, ['code' => 'CREDIARIO_LIMITE',
            'message' => "Crediário de {$uso} acima do disponível do cliente ({$disp}) e a configuração não permite estourar o limite.",
            'crediario' => $resumo]];
    }
    if (!$confirmado) {
        return [409, ['code' => 'CREDIARIO_CONFIRMAR',
            'message' => "Crediário de {$uso} acima do disponível do cliente ({$disp}). Confirme para estourar o limite.",
            'crediario' => $resumo]];
    }
    return null;
}

/** Grava movimentação (idempotente por uuid quando informado). Retorna a linha. */
function crediarioRegistrarMov(mysqli|PmBaseDb $conn, string $p, array $mov): array {
    $uuid = trim((string)($mov['uuid'] ?? ''));
    if ($uuid !== '') {
        $existente = pdvDbOne($conn, "SELECT * FROM `{$p}crediario_movimentacoes` WHERE uuid = ?", [$uuid]);
        if ($existente) return crediarioMovNormalizar($existente) + ['ja_existia' => true];
    }
    $id = pdvDbExec($conn, "INSERT INTO `{$p}crediario_movimentacoes`
        (uuid, cliente_id, cliente_nome, tipo, valor_centavos, efeito_saldo_centavos,
         forma, origem_tipo, origem_id, descricao, observacao, vencimento, estorno_de_id,
         acima_limite, confirmado, usuario_id, usuario_nome, detalhes)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
        [$uuid !== '' ? $uuid : null,
         (int)$mov['cliente_id'],
         isset($mov['cliente_nome']) && $mov['cliente_nome'] !== '' ? mb_substr((string)$mov['cliente_nome'], 0, 180) : null,
         (string)$mov['tipo'],
         (int)$mov['valor_centavos'], (int)$mov['efeito_saldo_centavos'],
         isset($mov['forma']) && $mov['forma'] !== '' ? mb_substr((string)$mov['forma'], 0, 40) : null,
         isset($mov['origem_tipo']) && $mov['origem_tipo'] !== '' ? mb_substr((string)$mov['origem_tipo'], 0, 24) : null,
         isset($mov['origem_id']) && (int)$mov['origem_id'] > 0 ? (int)$mov['origem_id'] : null,
         isset($mov['descricao']) && $mov['descricao'] !== '' ? pmDescricaoLimparChaves((string)$mov['descricao']) : null,
         isset($mov['observacao']) && $mov['observacao'] !== '' ? mb_substr((string)$mov['observacao'], 0, 255) : null,
         $mov['vencimento'] ?? null,
         isset($mov['estorno_de_id']) && (int)$mov['estorno_de_id'] > 0 ? (int)$mov['estorno_de_id'] : null,
         !empty($mov['acima_limite']) ? 1 : 0,
         !empty($mov['confirmado']) ? 1 : 0,
         isset($mov['usuario_id']) && (int)$mov['usuario_id'] > 0 ? (int)$mov['usuario_id'] : null,
         isset($mov['usuario_nome']) && $mov['usuario_nome'] !== '' ? mb_substr((string)$mov['usuario_nome'], 0, 120) : null,
         !empty($mov['detalhes']) ? json_encode($mov['detalhes'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null]);
    return crediarioMovNormalizar(pdvDbOne($conn, "SELECT * FROM `{$p}crediario_movimentacoes` WHERE id = ?", [$id]));
}

function crediarioMovNormalizar(?array $row): array {
    if (!$row) return [];
    return [
        'id' => (int)$row['id'], 'uuid' => $row['uuid'] ?? null,
        'cliente_id' => (int)$row['cliente_id'], 'cliente_nome' => $row['cliente_nome'] ?? null,
        'tipo' => (string)$row['tipo'],
        'valor_centavos' => (int)$row['valor_centavos'],
        'efeito_saldo_centavos' => (int)$row['efeito_saldo_centavos'],
        'forma' => $row['forma'] ?? null,
        'origem_tipo' => $row['origem_tipo'] ?? null,
        'origem_id' => isset($row['origem_id']) && $row['origem_id'] !== null ? (int)$row['origem_id'] : null,
        'descricao' => $row['descricao'] ?? null, 'observacao' => $row['observacao'] ?? null,
        'vencimento' => $row['vencimento'] ?? null,
        'estorno_de_id' => isset($row['estorno_de_id']) && $row['estorno_de_id'] !== null ? (int)$row['estorno_de_id'] : null,
        'acima_limite' => !empty($row['acima_limite']), 'confirmado' => !empty($row['confirmado']),
        'usuario_id' => isset($row['usuario_id']) && $row['usuario_id'] !== null ? (int)$row['usuario_id'] : null,
        'usuario_nome' => $row['usuario_nome'] ?? null,
        'created_at' => $row['created_at'] ?? null,
    ];
}

function crediarioFormas(): array {
    return ['dinheiro' => 'Dinheiro', 'pix' => 'Pix', 'cartao_credito' => 'Cartão de crédito',
            'cartao_debito' => 'Cartão de débito', 'boleto' => 'Boleto',
            'transferencia' => 'Transferência', 'pagar_depois' => 'Crediário do Cliente',
            'saldo_crediario' => 'Saldo do crediário', 'troca' => 'Crédito de troca', 'outra' => 'Outra'];
}

/**
 * Registro automático a partir de uma venda do PDV (idempotente pelo
 * uuid da venda): fiado vira uso; sem fiado e com cliente identificado
 * vira pagamento_no_ato (histórico, efeito 0). Retorna resumo ou null.
 */
function crediarioRegistrarVendaPdv(mysqli|PmBaseDb $conn, string $p, array $config, array $venda, array $usuario): ?array {
    $clienteId = (int)($venda['cliente_id'] ?? 0);
    if ($clienteId <= 0) return null;
    $uuidVenda = (string)($venda['uuid'] ?? '');
    $origemTipo = ($venda['origem_tipo'] ?? null) === 'os' ? 'os'
        : (($venda['origem_tipo'] ?? null) === 'pedido' ? 'pedido' : 'venda');
    $origemId = $origemTipo === 'venda'
        ? (isset($venda['venda_base_id']) && $venda['venda_base_id'] ? (int)$venda['venda_base_id'] : null)
        : (isset($venda['origem_id']) && $venda['origem_id'] ? (int)$venda['origem_id'] : null);
    $rotuloOrigem = $origemTipo === 'os' ? 'OS Nº ' . $origemId
        : ($origemTipo === 'pedido' ? 'pedido Nº ' . $origemId : 'venda Nº ' . ($origemId ?: $venda['id'] ?? ''));
    $fiado = 0; $formasAto = [];
    foreach ((array)($venda['pagamentos'] ?? []) as $pg) {
        if (($pg['forma'] ?? '') === 'fiado') $fiado += (int)$pg['valor_centavos'];
        elseif ((int)($pg['valor_centavos'] ?? 0) > 0) {
            $formasAto[] = ['forma' => (string)$pg['forma'], 'valor_centavos' => (int)$pg['valor_centavos']];
        }
    }
    $base = ['cliente_id' => $clienteId, 'cliente_nome' => $venda['cliente_nome'] ?? null,
             'origem_tipo' => $origemTipo, 'origem_id' => $origemId,
             'usuario_id' => $usuario['usuario_id'] ?? null, 'usuario_nome' => $usuario['usuario_nome'] ?? null];
    if ($fiado > 0) {
        $resumoAntes = crediarioResumoCliente($conn, $p, $config, $clienteId);
        $mov = crediarioRegistrarMov($conn, $p, $base + [
            'uuid' => 'pdv-uso-' . $uuidVenda, 'tipo' => 'uso',
            'valor_centavos' => $fiado, 'efeito_saldo_centavos' => $fiado,
            'forma' => 'pagar_depois',
            'descricao' => pmDescricaoLancamento(['origem' => 'Crediário do Cliente',
                'contexto' => 'PDV', 'numero' => ucfirst($rotuloOrigem),
                'operador' => (string)($usuario['usuario_nome'] ?? ''),
                'contraparte' => (string)($venda['cliente_nome'] ?? '')]),
            'vencimento' => date('Y-m-d', strtotime('+' . (int)$config['prazo_padrao_dias'] . ' days')),
            'acima_limite' => $fiado > (int)$resumoAntes['disponivel_centavos'],
            'confirmado' => !empty($usuario['confirmado']),
            'detalhes' => ['pdv_uuid' => $uuidVenda, 'venda_pdv_id' => $venda['id'] ?? null],
        ]);
        return ['movimentacao' => $mov,
                'resumo' => crediarioResumoCliente($conn, $p, $config, $clienteId)];
    }
    $totalAto = array_sum(array_column($formasAto, 'valor_centavos'));
    if ($totalAto > 0) {
        $nomes = array_map(fn($f) => crediarioFormas()[$f['forma']] ?? $f['forma'], $formasAto);
        $mov = crediarioRegistrarMov($conn, $p, $base + [
            'uuid' => 'pdv-ato-' . $uuidVenda, 'tipo' => 'pagamento_no_ato',
            'valor_centavos' => $totalAto, 'efeito_saldo_centavos' => 0,
            'forma' => count($formasAto) === 1 ? $formasAto[0]['forma'] : 'outra',
            'descricao' => pmDescricaoLancamento(['origem' => 'Pagamento no ato',
                'contexto' => 'PDV', 'numero' => ucfirst($rotuloOrigem),
                'forma' => implode(' + ', $nomes),
                'operador' => (string)($usuario['usuario_nome'] ?? ''),
                'contraparte' => (string)($venda['cliente_nome'] ?? '')]),
            'detalhes' => ['pdv_uuid' => $uuidVenda, 'venda_pdv_id' => $venda['id'] ?? null,
                           'formas' => $formasAto],
        ]);
        return ['movimentacao' => $mov,
                'resumo' => crediarioResumoCliente($conn, $p, $config, $clienteId)];
    }
    return null;
}

/** Estorna o uso de uma venda do PDV cancelada (idempotente). */
function crediarioEstornarVendaPdv(mysqli|PmBaseDb $conn, string $p, array $config, array $venda, array $usuario, string $motivo): ?array {
    $uso = pdvDbOne($conn, "SELECT * FROM `{$p}crediario_movimentacoes` WHERE uuid = ?",
        ['pdv-uso-' . (string)($venda['uuid'] ?? '')]);
    if (!$uso) return null;
    $mov = crediarioRegistrarMov($conn, $p, [
        'uuid' => 'pdv-estorno-' . (string)$venda['uuid'],
        'cliente_id' => (int)$uso['cliente_id'], 'cliente_nome' => $uso['cliente_nome'],
        'tipo' => 'estorno', 'valor_centavos' => (int)$uso['valor_centavos'],
        'efeito_saldo_centavos' => -(int)$uso['efeito_saldo_centavos'],
        'forma' => 'pagar_depois', 'origem_tipo' => $uso['origem_tipo'], 'origem_id' => $uso['origem_id'],
        'descricao' => pmDescricaoLancamento(['origem' => 'Estorno do Crediário do Cliente',
            'contexto' => 'PDV',
            'numero' => !empty($venda['venda_base_id']) ? 'Venda Nº ' . (int)$venda['venda_base_id'] : '',
            'detalhe' => 'venda cancelada',
            'operador' => (string)($usuario['usuario_nome'] ?? ''),
            'contraparte' => (string)($uso['cliente_nome'] ?? '')]),
        'observacao' => $motivo, 'estorno_de_id' => (int)$uso['id'],
        'usuario_id' => $usuario['usuario_id'] ?? null, 'usuario_nome' => $usuario['usuario_nome'] ?? null,
    ]);
    return ['movimentacao' => $mov,
            'resumo' => crediarioResumoCliente($conn, $p, $config, (int)$uso['cliente_id'])];
}

/**
 * Baixa na base o lançamento a receber de cada uso de crediário já
 * coberto (FIFO, mesma fila do resumo) após um recebimento — padrão
 * financeiro itens 1/5: sem isso o fiado pago continuava "vencido"
 * no financeiro da base. Só uso vinculado a venda/OS faturada (o
 * lançamento é localizado por vendas.lancamentos_id / os.lancamento,
 * leitura controlada; escrita só via APIv2 PATCH lancamentos/{id}).
 * Idempotente e retomável: lançamento já pago é pulado; falha vira
 * aviso e o próximo recebimento (ou retry com o mesmo uuid) tenta de
 * novo. Uso manual/pedido sem lançamento na base: nada a baixar.
 * Retorna [baixas, avisos].
 */
function crediarioBaixarLancamentosCobertos(LocalDbAdapter $db, array $cfg, array $ctxFull,
        mysqli|PmBaseDb $conn, string $p, array $config, int $clienteId, string $forma): array {
    if (empty($config['baixar_lancamento_recebimento'])) {
        return [[], ['Baixa automática do lançamento desligada na configuração do '
            . 'Crediário do Cliente: baixe o lançamento a receber no financeiro da base.']];
    }
    $movs = pdvDbAll($conn,
        "SELECT id, tipo, efeito_saldo_centavos, origem_tipo, origem_id, estorno_de_id
         FROM `{$p}crediario_movimentacoes`
         WHERE cliente_id = ? AND efeito_saldo_centavos <> 0 ORDER BY id ASC",
        [$clienteId]);
    $tipoPorId = [];
    foreach ($movs as $m) $tipoPorId[(int)$m['id']] = (string)$m['tipo'];
    $fila = []; // [mov_id, restante, tipo, origem_tipo, origem_id]
    foreach ($movs as $m) {
        // Saldo de troca é separado: não cobre uso do limite.
        if (crediarioMovEhSaldoTroca($m, $tipoPorId)) continue;
        $efeito = (int)$m['efeito_saldo_centavos'];
        if ($efeito > 0) {
            $fila[] = ['id' => (int)$m['id'], 'restante' => $efeito,
                'tipo' => (string)$m['tipo'],
                'origem_tipo' => $m['origem_tipo'], 'origem_id' => $m['origem_id']];
        } else {
            $cobrir = -$efeito;
            while ($cobrir > 0 && $fila) {
                $uso = min($cobrir, $fila[0]['restante']);
                $fila[0]['restante'] -= $uso;
                $cobrir -= $uso;
                if ($fila[0]['restante'] <= 0) {
                    $fila[0]['coberto'] = true;
                    $cobertos[] = array_shift($fila);
                }
            }
        }
    }
    $baixas = []; $avisos = []; $vistos = [];
    $formaBase = ['dinheiro' => 'Dinheiro', 'pix' => 'Pix',
        'cartao_credito' => 'Cartão de Crédito', 'cartao_debito' => 'Cartão de Débito',
        'boleto' => 'Boleto', 'transferencia' => 'Transferência TED'][$forma] ?? null;
    foreach ($cobertos ?? [] as $uso) {
        if ($uso['tipo'] !== 'uso'
            || !in_array($uso['origem_tipo'], ['venda', 'os'], true)
            || (int)$uso['origem_id'] <= 0) continue;
        $origemId = (int)$uso['origem_id'];
        $lancamentoId = 0;
        try {
            if ($uso['origem_tipo'] === 'venda'
                && in_array('lancamentos_id', equipColunas($conn, 'vendas'), true)) {
                $row = pdvDbOne($conn,
                    'SELECT lancamentos_id AS lid FROM vendas WHERE idVendas = ?', [$origemId]);
                $lancamentoId = (int)($row['lid'] ?? 0);
            } elseif ($uso['origem_tipo'] === 'os'
                && in_array('lancamento', equipColunas($conn, 'os'), true)) {
                $row = pdvDbOne($conn,
                    'SELECT lancamento AS lid FROM os WHERE idOs = ?', [$origemId]);
                $lancamentoId = (int)($row['lid'] ?? 0);
            }
        } catch (Throwable $e) {
            $lancamentoId = 0;
        }
        if (!$lancamentoId || isset($vistos[$lancamentoId])) continue;
        $vistos[$lancamentoId] = true;
        $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'lancamentos/' . $lancamentoId);
        $lanc = $r['data']['data'] ?? null;
        if (!$r['ok'] || !is_array($lanc)) {
            $avisos[] = 'Lançamento a receber nº ' . $lancamentoId . ' da '
                . ($uso['origem_tipo'] === 'os' ? 'OS' : 'venda') . ' Nº ' . $origemId
                . ' não lido na base (HTTP ' . $r['status'] . '); confira a baixa no financeiro.';
            continue;
        }
        if (($lanc['situacao'] ?? '') === 'pago') continue; // já baixado (manual ou antes)
        if (($lanc['tipo'] ?? '') !== 'receita') continue;
        $corpo = ['pago' => true, 'data_pagamento' => date('Y-m-d')];
        if ($formaBase) $corpo['forma_pagamento'] = $formaBase;
        $rb = maposApiRequest($db, $cfg, $ctxFull, 'PATCH', 'lancamentos/' . $lancamentoId, $corpo);
        if ($rb['ok']) {
            $baixas[] = ['lancamento_id' => $lancamentoId,
                'origem_tipo' => $uso['origem_tipo'], 'origem_id' => $origemId];
        } else {
            $avisos[] = 'Recebimento registrado, mas o lançamento a receber nº '
                . $lancamentoId . ' não foi baixado na base (HTTP ' . $rb['status']
                . '); baixe manualmente ou registre novo recebimento para tentar de novo.';
        }
    }
    return [$baixas, $avisos];
}

/**
 * Despacho crediario/* (estado|clientes|cliente|cliente/salvar|uso|
 * pagamento|pagamento_no_ato|ajuste|estorno|movimentacoes|relatorios|
 * config). Escrita de limite/termômetro/ajuste/estorno: só admin da
 * base. Uso/pagamento: caixa (permissão da rota na base) — o backend
 * confia no usuario_admin vindo da sessão via controller.
 */
function moduleApiCrediario(LocalDbAdapter $db, array $cfg, array $ctx, string $route, string $method, array $body, array $query): ?array {
    if (!str_starts_with($route, 'crediario/')) return null;
    $metodos = [
        'crediario/estado' => ['GET'], 'crediario/clientes' => ['GET'], 'crediario/resumos' => ['GET'],
        'crediario/cliente' => ['GET'], 'crediario/cliente/salvar' => ['POST'],
        'crediario/uso' => ['POST'], 'crediario/pagamento' => ['POST'],
        'crediario/pagamento_no_ato' => ['POST'], 'crediario/ajuste' => ['POST'],
        'crediario/estorno' => ['POST'], 'crediario/faturamento' => ['POST'],
        'crediario/movimentacoes' => ['GET'],
        'crediario/relatorios' => ['GET'], 'crediario/config' => ['GET'],
        // Essenciais 2026-12-12.
        'crediario/cobranca_fila' => ['GET'], 'crediario/cobranca_registrar' => ['POST'],
        'crediario/cobrancas' => ['GET'], 'crediario/extrato' => ['GET'],
        'crediario/exportar' => ['GET'], 'crediario/renegociar' => ['POST'],
        'crediario/estornar_origem' => ['POST'], 'crediario/divergencias' => ['GET'],
    ];
    if (!isset($metodos[$route])) {
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de Crediário do Cliente não encontrada.']];
    }
    if (!in_array($method, $metodos[$route], true)) {
        return [405, ['code' => 'METHOD_NOT_ALLOWED', 'message' => 'Use ' . implode(' ou ', $metodos[$route]) . ' nesta rota.']];
    }
    $slug = (string)($ctx['module_slug'] ?? '');
    if ($slug !== 'mapos-pagar-depois'
        && !($route === 'crediario/cliente' && in_array($slug, crediarioSlugsComTermometro(), true))
        && !($route === 'crediario/faturamento' && $slug === 'mapos-pedidos-trocas')) {
        return [403, ['code' => 'FORBIDDEN', 'message' => 'Crediário do Cliente só responde à chave do módulo mapos-pagar-depois (crediario/cliente também aos módulos nossos com seletor de cliente; crediario/faturamento também ao Pedidos).']];
    }

    $st = $db->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
    $instId = (int)$ctx['installation_id'];
    $st->bind_param('i', $instId);
    $st->execute();
    $inst = $st->get_result()->fetch_assoc() ?: [];
    $st->close();
    $ctxFull = array_merge($ctx, $inst);
    $config = crediarioConfig($db, $inst);
    if ($route === 'crediario/config') {
        return [200, ['config' => $config,
            'modulo_versao' => (string)($ctx['installed_version'] ?? $ctx['module_version'] ?? '')]];
    }

    $conn = baseDbConnection($inst);
    if (!$conn) return [502, ['code' => 'BASE_DB_UNREACHABLE', 'message' => 'Banco da base inacessível ao Painel (verifique caminho da base em Ambientes).']];
    $p = sanitizeMaposTablePrefix(getMaposTablePrefix($db));
    ensureCrediarioSchema($conn, $p);
    $usuarioId = (int)($body['usuario_id'] ?? $query['usuario_id'] ?? 0);
    $usuarioNome = trim((string)($body['usuario_nome'] ?? $query['usuario_nome'] ?? ''));
    $usuarioAdminFlag = !empty($body['usuario_admin']) || !empty($query['usuario_admin']);
    // Permissões por ação reconferidas no banco da base (a flag do
    // navegador não basta). Slugs internos (Pedidos/seletores) mantêm
    // a flag da sessão p/ crediario/faturamento|cliente.
    $permCred = fn(string $codigo): bool => $usuarioId > 0
        && inventarioUsuarioTemPermissao($conn, $usuarioId, $codigo);
    $ehAdminReal = $permCred('cSistema') || $permCred('pmPagarDepoisAdmin');
    $usuarioAdmin = $ehAdminReal || ($slug !== 'mapos-pagar-depois' && $usuarioAdminFlag);
    $podeVerCred = $slug !== 'mapos-pagar-depois' || $permCred('pmPagarDepois')
        || $permCred('pmPagarDepoisReceber') || $permCred('pmPagarDepoisAdmin')
        || $permCred('pmPagarDepoisRelatorios');
    $podeReceber = $permCred('pmPagarDepoisReceber');
    $podeCobrarCred = $permCred('pmPagarDepoisCobrar');
    $podeLimite = $ehAdminReal || $permCred('pmPagarDepoisLimite');
    $podeExportarCred = $permCred('pmPagarDepoisExportar');
    $podeRelatoriosCred = $permCred('pmPagarDepoisRelatorios') || $ehAdminReal;
    $negadoCred = fn(string $codigo) => $err('Esta ação exige a permissão ' . $codigo
        . '. Peça a um administrador para liberar no grupo do usuário.', 403);
    $usuario = ['usuario_id' => $usuarioId ?: null, 'usuario_nome' => $usuarioNome ?: null];
    $err = fn(string $msg, int $status = 422) => [$status, ['code' => 'VALIDATION', 'message' => $msg]];

    // Cliente nativo pela APIv2 (valida existência + nome atual).
    $clienteNativo = function (int $clienteId) use ($db, $cfg, $ctxFull): ?array {
        $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'clientes/' . $clienteId);
        if (!$r['ok']) return null;
        $d = $r['data']['data'] ?? $r['data'] ?? [];
        return is_array($d) && (int)($d['id'] ?? 0) > 0 ? $d : null;
    };

    try {
    switch ($route) {
    case 'crediario/estado': {
        // Totais pelos dois saldos separados (limite x saldo de troca).
        $todas = pdvDbAll($conn, "SELECT id, cliente_id, tipo, efeito_saldo_centavos, estorno_de_id
            FROM `{$p}crediario_movimentacoes` ORDER BY id ASC");
        $porCliente = [];
        foreach ($todas as $m) $porCliente[(int)$m['cliente_id']][] = $m;
        $totDivida = 0; $totSaldoTroca = 0; $totFavor = 0;
        foreach ($porCliente as $movsCli) {
            [$dCli, $tCli, $fCli] = crediarioBuckets($movsCli);
            $totDivida += $dCli; $totSaldoTroca += $tCli; $totFavor += $fCli;
        }
        $comLimite = pdvDbOne($conn, "SELECT COUNT(*) AS n FROM `{$p}crediario_clientes`");
        if (!$podeVerCred) return $negadoCred('pmPagarDepois');
        return [200, ['config' => $config, 'formas' => crediarioFormas(),
            'usuario' => ['id' => $usuarioId, 'nome' => $usuarioNome,
                'admin' => $ehAdminReal, 'pode_ver' => $podeVerCred,
                'pode_receber' => $podeReceber, 'pode_cobrar' => $podeCobrarCred,
                'pode_limite' => $podeLimite, 'pode_exportar' => $podeExportarCred,
                'pode_relatorios' => $podeRelatoriosCred],
            'resumo_geral' => [
                'utilizado_centavos' => $totDivida,
                'clientes_com_movimentacao' => count($porCliente),
                'clientes_cadastrados' => (int)($comLimite['n'] ?? 0),
                'saldo_troca_centavos' => $totSaldoTroca,
                'saldo_a_favor_centavos' => $totFavor,
            ]]];
    }
    case 'crediario/clientes': {
        if (!$podeVerCred) return $negadoCred('pmPagarDepois');
        // Busca nativa pela APIv2 + resumo do crediário de cada um;
        // sem busca, lista quem tem cadastro/saldo no crediário.
        $busca = trim((string)($query['busca'] ?? ''));
        $limite = max(1, min(100, (int)($query['limite'] ?? 50)));
        if ($busca !== '') {
            $r = maposApiRequest($db, $cfg, $ctxFull, 'GET',
                'clientes?pagina=1&por_pagina=' . $limite . '&busca=' . urlencode(mb_substr($busca, 0, 100)));
            if (!$r['ok']) {
                return [$r['status'] >= 400 ? $r['status'] : 502,
                    ['code' => 'MAPOS_API_ERROR', 'message' => 'Falha ao buscar clientes na base (HTTP ' . $r['status'] . ').',
                     'base_error' => $r['data']]];
            }
            $clientes = [];
            foreach (pdvListaApi($r) as $cli) {
                $id = (int)($cli['id'] ?? 0);
                if ($id <= 0) continue;
                $clientes[] = crediarioResumoCliente($conn, $p, $config, $id, (string)($cli['nome'] ?? ''))
                    + ['documento' => isset($cli['documento']) && $cli['documento'] !== null ? (string)$cli['documento'] : null];
            }
            return [200, ['clientes' => $clientes, 'config' => $config]];
        }
        $rows = pdvDbAll($conn, "SELECT cliente_id, MAX(cliente_nome) AS nome FROM (
                SELECT cliente_id, cliente_nome FROM `{$p}crediario_clientes`
                UNION ALL SELECT cliente_id, cliente_nome FROM `{$p}crediario_movimentacoes`
            ) t GROUP BY cliente_id ORDER BY cliente_id DESC LIMIT {$limite}");
        $clientes = [];
        foreach ($rows as $row) {
            $clientes[] = crediarioResumoCliente($conn, $p, $config, (int)$row['cliente_id'], $row['nome']);
        }
        usort($clientes, fn($a, $b) => $b['utilizado_centavos'] <=> $a['utilizado_centavos']);
        return [200, ['clientes' => $clientes, 'config' => $config]];
    }
    case 'crediario/resumos': {
        if (!$podeVerCred) return $negadoCred('pmPagarDepois');
        // Resumos em lote p/ a tela de clientes da base (lista): ids
        // separados por virgula, max. 100, sem validar um a um na APIv2
        // (ids vem da propria listagem nativa). Chave so do modulo.
        $ids = [];
        foreach (explode(',', (string)($query['ids'] ?? '')) as $parte) {
            $id = (int)trim($parte);
            if ($id > 0) $ids[$id] = $id;
            if (count($ids) >= 100) break;
        }
        $resumos = [];
        foreach ($ids as $id) {
            $resumos[(string)$id] = crediarioResumoCliente($conn, $p, $config, $id);
        }
        return [200, ['resumos' => $resumos, 'config' => $config]];
    }
    case 'crediario/cliente': {
        $clienteId = (int)($query['cliente_id'] ?? $body['cliente_id'] ?? 0);
        if (!$clienteId) return $err('cliente_id obrigatório.');
        $nome = trim((string)($query['cliente_nome'] ?? ''));
        return [200, ['cliente' => crediarioResumoCliente($conn, $p, $config, $clienteId, $nome !== '' ? $nome : null),
                      'config' => $config]];
    }
    case 'crediario/cliente/salvar': {
        if (!$podeLimite) return $negadoCred('pmPagarDepoisLimite');
        $clienteId = (int)($body['cliente_id'] ?? 0);
        if (!$clienteId) return $err('cliente_id obrigatório.');
        $nativo = $clienteNativo($clienteId);
        if (!$nativo) return $err('Cliente não encontrado na base.', 404);
        // Campo ausente preserva o que ja existe (salvar so o prazo nao
        // apaga limite/termometro/observacao).
        $existente = pdvDbOne($conn, "SELECT * FROM `{$p}crediario_clientes` WHERE cliente_id = ?", [$clienteId]);
        $limite = array_key_exists('limite_centavos', $body)
            ? ($body['limite_centavos'] === null || $body['limite_centavos'] === ''
                ? null : (int)$body['limite_centavos'])
            : (isset($existente['limite_centavos']) && $existente['limite_centavos'] !== null
                ? (int)$existente['limite_centavos'] : null);
        if ($limite !== null && $limite < 0) return $err('limite_centavos não pode ser negativo.');
        $termometro = array_key_exists('termometro', $body)
            ? crediarioTermometroValido((string)$body['termometro'])
            : crediarioTermometroValido((string)($existente['termometro'] ?? 'verde'));
        $prazoDias = array_key_exists('prazo_dias', $body)
            ? ($body['prazo_dias'] === null || $body['prazo_dias'] === ''
                ? null : max(0, min(3650, (int)$body['prazo_dias'])))
            : (isset($existente['prazo_dias']) && $existente['prazo_dias'] !== null
                ? (int)$existente['prazo_dias'] : null);
        $obs = array_key_exists('observacao', $body)
            ? mb_substr(trim((string)$body['observacao']), 0, 255)
            : ($existente['observacao'] ?? null);
        pdvDbExec($conn, "INSERT INTO `{$p}crediario_clientes`
            (cliente_id, cliente_nome, limite_centavos, termometro, observacao, atualizado_por, atualizado_por_nome, prazo_dias)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE cliente_nome = VALUES(cliente_nome),
              limite_centavos = VALUES(limite_centavos), termometro = VALUES(termometro),
              observacao = VALUES(observacao), atualizado_por = VALUES(atualizado_por),
              atualizado_por_nome = VALUES(atualizado_por_nome), prazo_dias = VALUES(prazo_dias)",
            [$clienteId, mb_substr((string)($nativo['nome'] ?? ''), 0, 180), $limite, $termometro,
             $obs !== '' ? $obs : null, $usuarioId ?: null, $usuarioNome ?: null, $prazoDias]);
        return [200, ['cliente' => crediarioResumoCliente($conn, $p, $config, $clienteId, (string)($nativo['nome'] ?? ''))]];
    }
    case 'crediario/uso':
    case 'crediario/pagamento':
    case 'crediario/pagamento_no_ato':
    case 'crediario/ajuste': {
        if ($route === 'crediario/uso' && !$podeVerCred) return $negadoCred('pmPagarDepois');
        if (in_array($route, ['crediario/pagamento', 'crediario/pagamento_no_ato'], true)
            && !$podeReceber) return $negadoCred('pmPagarDepoisReceber');
        if ($route === 'crediario/ajuste' && !$podeLimite) return $negadoCred('pmPagarDepoisLimite');
        $clienteId = (int)($body['cliente_id'] ?? 0);
        $valor = (int)($body['valor_centavos'] ?? 0);
        if (!$clienteId) return $err('cliente_id obrigatório.');
        if ($route === 'crediario/ajuste') {
            if (!$podeLimite) return $negadoCred('pmPagarDepoisLimite');
            if ($valor === 0) return $err('valor_centavos do ajuste não pode ser zero (use sinal: positivo aumenta a dívida).');
        } elseif ($valor <= 0) {
            return $err('valor_centavos deve ser maior que zero.');
        }
        $uuidPre = trim((string)($body['uuid'] ?? ''));
        if ($uuidPre !== '') {
            $jaGravada = pdvDbOne($conn, "SELECT * FROM `{$p}crediario_movimentacoes` WHERE uuid = ?", [$uuidPre]);
            if ($jaGravada) {
                $extra = [];
                if ($route === 'crediario/pagamento') {
                    // Retry também retoma baixa de lançamento que falhou antes.
                    [$baixas, $avisosBaixa] = crediarioBaixarLancamentosCobertos(
                        $db, $cfg, $ctxFull, $conn, $p, $config, $clienteId,
                        (string)($jaGravada['forma'] ?? 'dinheiro'));
                    $extra = ['baixas_lancamentos' => $baixas, 'avisos' => $avisosBaixa];
                }
                return [200, ['movimentacao' => crediarioMovNormalizar($jaGravada) + ['ja_existia' => true],
                              'cliente' => crediarioResumoCliente($conn, $p, $config, $clienteId, $jaGravada['cliente_nome'] ?? null)] + $extra];
            }
        }
        $nativo = $clienteNativo($clienteId);
        if (!$nativo) return $err('Cliente não encontrado na base.', 404);
        $nome = (string)($nativo['nome'] ?? '');
        $forma = trim((string)($body['forma'] ?? ''));
        $origemTipo = trim((string)($body['origem_tipo'] ?? 'manual')) ?: 'manual';
        if (!in_array($origemTipo, ['os', 'venda', 'pedido', 'troca', 'manual'], true)) $origemTipo = 'manual';
        $origemId = isset($body['origem_id']) && (int)$body['origem_id'] > 0 ? (int)$body['origem_id'] : null;
        $rotuloOrigem = $origemId ? ($origemTipo === 'os' ? 'OS' : ucfirst($origemTipo)) . ' Nº ' . $origemId : null;
        $obs = mb_substr(trim((string)($body['observacao'] ?? '')), 0, 255);
        $uuid = trim((string)($body['uuid'] ?? ''));
        $resumoAntes = crediarioResumoCliente($conn, $p, $config, $clienteId, $nome);
        $mov = ['uuid' => $uuid, 'cliente_id' => $clienteId, 'cliente_nome' => $nome,
                'origem_tipo' => $origemTipo, 'origem_id' => $origemId,
                'observacao' => $obs !== '' ? $obs : null] + $usuario;
        if ($route === 'crediario/uso') {
            $confirmado = !empty($body['confirmado']);
            $bloqueio = crediarioValidarUso($config, $resumoAntes, $valor, $usuarioAdmin, $confirmado);
            if ($bloqueio) return $bloqueio;
            $prazo = isset($body['prazo_dias']) && is_numeric($body['prazo_dias'])
                ? max(0, min(3650, (int)$body['prazo_dias']))
                : ($resumoAntes['prazo_dias'] !== null ? (int)$resumoAntes['prazo_dias']
                    : (int)$config['prazo_padrao_dias']);
            $venc = trim((string)($body['vencimento'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $venc)) {
                $venc = date('Y-m-d', strtotime('+' . $prazo . ' days'));
            }
            $mov += ['tipo' => 'uso', 'valor_centavos' => $valor, 'efeito_saldo_centavos' => $valor,
                     'forma' => 'pagar_depois', 'vencimento' => $venc,
                     'descricao' => pmDescricaoLancamento(['origem' => 'Crediário do Cliente',
                         'numero' => $rotuloOrigem ?: 'uso manual',
                         'operador' => (string)($usuario['usuario_nome'] ?? ''),
                         'contraparte' => $nome]),
                     'acima_limite' => $valor > (int)$resumoAntes['disponivel_centavos'],
                     'confirmado' => $confirmado];
        } elseif ($route === 'crediario/pagamento') {
            if ($forma !== '' && !isset(crediarioFormas()[$forma])) return $err('Forma de pagamento inválida.');
            if ($valor > max(0, (int)$resumoAntes['utilizado_centavos']) && empty($body['confirmado'])) {
                return [409, ['code' => 'CREDIARIO_CONFIRMAR',
                    'message' => 'Pagamento maior que o saldo devedor do cliente (R$ '
                        . number_format(max(0, (int)$resumoAntes['utilizado_centavos']) / 100, 2, ',', '.')
                        . '). Confirme para registrar mesmo assim (o excedente vira saldo a favor, separado do limite).',
                    'crediario' => $resumoAntes]];
            }
            $mov += ['tipo' => 'pagamento', 'valor_centavos' => $valor, 'efeito_saldo_centavos' => -$valor,
                     'forma' => $forma !== '' ? $forma : 'dinheiro',
                     'descricao' => pmDescricaoLancamento(['origem' => 'Recebimento do Crediário do Cliente',
                         'numero' => $rotuloOrigem ?: '',
                         'forma' => crediarioFormas()[$forma] ?? 'Dinheiro',
                         'operador' => (string)($usuario['usuario_nome'] ?? ''),
                         'contraparte' => $nome]),
                     'confirmado' => !empty($body['confirmado'])];
        } elseif ($route === 'crediario/pagamento_no_ato') {
            if ($forma !== '' && !isset(crediarioFormas()[$forma])) return $err('Forma de pagamento inválida.');
            $nomeForma = crediarioFormas()[$forma] ?? 'Dinheiro';
            $mov += ['tipo' => 'pagamento_no_ato', 'valor_centavos' => $valor, 'efeito_saldo_centavos' => 0,
                     'forma' => $forma !== '' ? $forma : 'dinheiro',
                     'descricao' => pmDescricaoLancamento(['origem' => 'Pagamento no ato',
                         'numero' => $rotuloOrigem ?: 'atendimento', 'forma' => $nomeForma,
                         'detalhe' => 'sem usar o limite',
                         'operador' => (string)($usuario['usuario_nome'] ?? ''),
                         'contraparte' => $nome])];
        } else { // ajuste
            if ($obs === '') return $err('Ajuste exige observação (motivo).');
            $mov += ['tipo' => 'ajuste', 'valor_centavos' => abs($valor), 'efeito_saldo_centavos' => $valor,
                     'forma' => $forma !== '' ? $forma : null,
                     'descricao' => pmDescricaoLancamento(['origem' => 'Ajuste manual de saldo do crediário',
                         'numero' => $rotuloOrigem ?: '',
                         'operador' => (string)($usuario['usuario_nome'] ?? ''),
                         'contraparte' => $nome])];
        }
        $gravada = crediarioRegistrarMov($conn, $p, $mov);
        $extra = [];
        if ($route === 'crediario/pagamento') {
            [$baixas, $avisosBaixa] = crediarioBaixarLancamentosCobertos(
                $db, $cfg, $ctxFull, $conn, $p, $config, $clienteId,
                (string)($gravada['forma'] ?? 'dinheiro'));
            $extra = ['baixas_lancamentos' => $baixas, 'avisos' => $avisosBaixa];
        }
        return [201, ['movimentacao' => $gravada,
                      'cliente' => crediarioResumoCliente($conn, $p, $config, $clienteId, $nome)] + $extra];
    }
    case 'crediario/faturamento': {
        // Faturamento de venda/OS pagando primeiro com o saldo a favor
        // do crediário (ex.: crédito de troca) e só a diferença em
        // outra forma — reaproveitando o mecanismo existente do
        // faturamento nativo (uuids nativo-uso|ato-<tipo>-<id> para a
        // diferença; o saldo usa nativo-saldo-<tipo>-<id>), sem
        // duplicar em retry/clique duplo.
        //
        // Corpo: cliente_id, origem_tipo venda|os, origem_id,
        // valor_total_centavos, forma_diferenca (dinheiro|pix|
        // cartao_credito|cartao_debito|boleto|transferencia|outra|
        // pagar_depois = diferença no crediário, valida limite),
        // usar_saldo (padrão true), confirmado (estourar limite),
        // simular (true = só calcula a divisão, não grava; p/ o modal
        // mostrar "saldo R$ X + diferença R$ Y em <forma>").
        $clienteId = (int)($body['cliente_id'] ?? 0);
        $origemTipo = trim((string)($body['origem_tipo'] ?? ''));
        $origemId = (int)($body['origem_id'] ?? 0);
        $total = (int)($body['valor_total_centavos'] ?? 0);
        if (!$clienteId) return $err('Selecione o cliente para faturar com o saldo do crediário.');
        if (!in_array($origemTipo, ['venda', 'os'], true) || !$origemId) {
            return $err('Informe a venda ou OS do faturamento (origem_tipo venda|os e origem_id).');
        }
        if ($total <= 0) return $err('Informe o valor total do faturamento (valor_total_centavos maior que zero).');
        $formaDif = trim((string)($body['forma_diferenca'] ?? 'dinheiro')) ?: 'dinheiro';
        if ($formaDif === 'crediario' || $formaDif === 'fiado') $formaDif = 'pagar_depois';
        if (!isset(crediarioFormas()[$formaDif]) || in_array($formaDif, ['saldo_crediario', 'troca'], true)) {
            return $err('Forma da diferença inválida: escolha como a diferença será paga (dinheiro, Pix, cartão, boleto ou crediário).');
        }
        $usarSaldo = !array_key_exists('usar_saldo', $body) || !empty($body['usar_saldo']);
        $simular = !empty($body['simular']);
        $rotuloOrigem = ($origemTipo === 'os' ? 'OS' : 'venda') . ' Nº ' . $origemId;
        $uuidSaldo = 'nativo-saldo-' . $origemTipo . '-' . $origemId;
        $uuidDif = ($formaDif === 'pagar_depois' ? 'nativo-uso-' : 'nativo-ato-')
            . $origemTipo . '-' . $origemId;

        // Lock por faturamento: duas telas não consomem o saldo 2x.
        $lockNome = 'pm_cred_fat_' . $origemTipo . '_' . $origemId;
        if (!$simular && !baseDbLock($conn, $lockNome)) {
            return [409, ['code' => 'IN_PROGRESS',
                'message' => 'Este faturamento já está sendo registrado em outra tela. Aguarde e confira o resultado.']];
        }
        $sair = function (array $res) use ($conn, $lockNome, $simular): array {
            if (!$simular) baseDbUnlock($conn, $lockNome);
            return $res;
        };
        // Já registrado (retry após faturar na base): devolve a divisão
        // gravada sem revalidar limite nem consumir saldo de novo.
        $movSaldoExistente = pdvDbOne($conn,
            "SELECT * FROM `{$p}crediario_movimentacoes` WHERE uuid = ?", [$uuidSaldo]);
        $movDifExistente = pdvDbOne($conn,
            "SELECT * FROM `{$p}crediario_movimentacoes` WHERE uuid IN (?, ?)",
            ['nativo-uso-' . $origemTipo . '-' . $origemId,
             'nativo-ato-' . $origemTipo . '-' . $origemId]);
        if (!$simular && ($movSaldoExistente || $movDifExistente)) {
            $saldoUsado = $movSaldoExistente ? (int)$movSaldoExistente['valor_centavos'] : 0;
            $diferenca = $movDifExistente ? (int)$movDifExistente['valor_centavos']
                : max(0, $total - $saldoUsado);
            // Falha parcial anterior (saldo gravado, diferença não):
            // completa só a diferença, sem consumir saldo de novo.
            if (!($movSaldoExistente && !$movDifExistente && $diferenca > 0)) {
                return $sair([200, [
                    'cliente_id' => $clienteId, 'origem_tipo' => $origemTipo, 'origem_id' => $origemId,
                    'valor_total_centavos' => $saldoUsado + $diferenca,
                    'saldo_usado_centavos' => $saldoUsado,
                    'diferenca_centavos' => $diferenca,
                    'forma_diferenca' => $movDifExistente
                        ? (string)($movDifExistente['forma'] ?? $formaDif) : null,
                    'ja_existia' => true,
                    'movimentacoes' => array_values(array_filter([
                        $movSaldoExistente ? crediarioMovNormalizar($movSaldoExistente) : null,
                        $movDifExistente ? crediarioMovNormalizar($movDifExistente) : null,
                    ])),
                    'cliente' => crediarioResumoCliente($conn, $p, $config, $clienteId),
                ]]);
            }
        }
        $nativo = $clienteNativo($clienteId);
        if (!$nativo) return $sair($err('Cliente não encontrado na base. Selecione o cliente de novo.', 404));
        $nome = (string)($nativo['nome'] ?? '');
        $resumoAntes = crediarioResumoCliente($conn, $p, $config, $clienteId, $nome);
        // Saldo já consumido numa tentativa parcial conta como usado.
        $saldoJaUsado = $movSaldoExistente ? (int)$movSaldoExistente['valor_centavos'] : 0;
        $saldoFavor = (int)$resumoAntes['saldo_a_favor_centavos'] + $saldoJaUsado;
        $saldoUsado = $usarSaldo ? min($saldoFavor, $total) : 0;
        if ($saldoJaUsado > 0) $saldoUsado = $saldoJaUsado;
        $diferenca = max(0, $total - $saldoUsado);
        if ($formaDif === 'pagar_depois' && $diferenca > 0 && !$movDifExistente) {
            // Saldo de troca é separado do limite: só a diferença
            // consome o limite e é ela que se valida.
            $bloqueio = crediarioValidarUso($config, $resumoAntes,
                $diferenca, $usuarioAdmin, !empty($body['confirmado']));
            if ($bloqueio) return $sair($bloqueio);
        }
        $divisao = [
            'cliente_id' => $clienteId, 'origem_tipo' => $origemTipo, 'origem_id' => $origemId,
            'valor_total_centavos' => $total,
            'saldo_a_favor_centavos' => $saldoFavor,
            'saldo_troca_centavos' => (int)($resumoAntes['saldo_troca_centavos'] ?? 0),
            'saldo_usado_centavos' => $saldoUsado,
            'diferenca_centavos' => $diferenca,
            'forma_diferenca' => $diferenca > 0 ? $formaDif : null,
            'forma_diferenca_nome' => $diferenca > 0 ? (crediarioFormas()[$formaDif] ?? $formaDif) : null,
        ];
        if ($simular) {
            return [200, $divisao + ['simulacao' => true, 'cliente' => $resumoAntes]];
        }
        $movs = [];
        if ($saldoUsado > 0) {
            $movs[] = crediarioRegistrarMov($conn, $p, [
                'uuid' => $uuidSaldo, 'cliente_id' => $clienteId, 'cliente_nome' => $nome,
                'tipo' => 'uso_saldo', 'valor_centavos' => $saldoUsado,
                'efeito_saldo_centavos' => $saldoUsado,
                'forma' => 'saldo_crediario', 'origem_tipo' => $origemTipo, 'origem_id' => $origemId,
                'descricao' => pmDescricaoLancamento(['origem' => 'Pagamento com saldo de troca',
                    'numero' => ucfirst($rotuloOrigem),
                    'operador' => (string)($usuario['usuario_nome'] ?? ''),
                    'contraparte' => $nome]),
            ] + $usuario);
        }
        if ($diferenca > 0 && !$movDifExistente) {
            if ($formaDif === 'pagar_depois') {
                $movs[] = crediarioRegistrarMov($conn, $p, [
                    'uuid' => $uuidDif, 'cliente_id' => $clienteId, 'cliente_nome' => $nome,
                    'tipo' => 'uso', 'valor_centavos' => $diferenca,
                    'efeito_saldo_centavos' => $diferenca,
                    'forma' => 'pagar_depois', 'origem_tipo' => $origemTipo, 'origem_id' => $origemId,
                    'descricao' => pmDescricaoLancamento(['origem' => 'Crediário do Cliente',
                        'numero' => ucfirst($rotuloOrigem),
                        'detalhe' => $saldoUsado > 0 ? 'diferença após saldo' : '',
                        'operador' => (string)($usuario['usuario_nome'] ?? ''),
                        'contraparte' => $nome]),
                    'vencimento' => date('Y-m-d', strtotime('+' . (int)$config['prazo_padrao_dias'] . ' days')),
                    'acima_limite' => $diferenca > (int)$resumoAntes['disponivel_centavos'],
                    'confirmado' => !empty($body['confirmado']),
                ] + $usuario);
            } else {
                $movs[] = crediarioRegistrarMov($conn, $p, [
                    'uuid' => $uuidDif, 'cliente_id' => $clienteId, 'cliente_nome' => $nome,
                    'tipo' => 'pagamento_no_ato', 'valor_centavos' => $diferenca,
                    'efeito_saldo_centavos' => 0,
                    'forma' => $formaDif, 'origem_tipo' => $origemTipo, 'origem_id' => $origemId,
                    'descricao' => pmDescricaoLancamento(['origem' => 'Pagamento no ato',
                        'numero' => ucfirst($rotuloOrigem),
                        'forma' => crediarioFormas()[$formaDif] ?? $formaDif,
                        'detalhe' => $saldoUsado > 0 ? 'diferença após saldo de troca' : '',
                        'operador' => (string)($usuario['usuario_nome'] ?? ''),
                        'contraparte' => $nome]),
                ] + $usuario);
            }
        } elseif ($movDifExistente) {
            $movs[] = crediarioMovNormalizar($movDifExistente) + ['ja_existia' => true];
        }
        return $sair([201, $divisao + [
            'movimentacoes' => $movs,
            'cliente' => crediarioResumoCliente($conn, $p, $config, $clienteId, $nome),
        ]]);
    }
    case 'crediario/estorno': {
        if (!$podeLimite) return $negadoCred('pmPagarDepoisLimite');
        $movId = (int)($body['movimentacao_id'] ?? 0);
        $motivo = mb_substr(trim((string)($body['observacao'] ?? $body['motivo'] ?? '')), 0, 255);
        if (!$movId) return $err('movimentacao_id obrigatório.');
        if ($motivo === '') return $err('Estorno exige observação (motivo).');
        $orig = pdvDbOne($conn, "SELECT * FROM `{$p}crediario_movimentacoes` WHERE id = ?", [$movId]);
        if (!$orig) return $err('Movimentação não encontrada.', 404);
        if ((string)$orig['tipo'] === 'estorno') return $err('Movimentação já é um estorno.', 409);
        $ja = pdvDbOne($conn, "SELECT id FROM `{$p}crediario_movimentacoes` WHERE estorno_de_id = ? LIMIT 1", [$movId]);
        if ($ja) return $err('Movimentação já estornada.', 409);
        $gravada = crediarioRegistrarMov($conn, $p, [
            'cliente_id' => (int)$orig['cliente_id'], 'cliente_nome' => $orig['cliente_nome'],
            'tipo' => 'estorno', 'valor_centavos' => (int)$orig['valor_centavos'],
            'efeito_saldo_centavos' => -(int)$orig['efeito_saldo_centavos'],
            'forma' => $orig['forma'], 'origem_tipo' => $orig['origem_tipo'], 'origem_id' => $orig['origem_id'],
            'descricao' => pmDescricaoLancamento(['origem' => 'Estorno do Crediário do Cliente',
                'numero' => 'Movimentação Nº ' . $movId, 'detalhe' => (string)$orig['tipo'],
                'operador' => (string)($usuario['usuario_nome'] ?? ''),
                'contraparte' => (string)($orig['cliente_nome'] ?? '')]),
            'observacao' => $motivo, 'estorno_de_id' => $movId] + $usuario);
        $avisosEstorno = [];
        if ((string)$orig['tipo'] === 'pagamento') {
            $avisosEstorno[] = 'Estorno de recebimento não reabre lançamento já baixado '
                . 'na base: reabra manualmente no financeiro se for o caso.';
        }
        return [201, ['movimentacao' => $gravada, 'avisos' => $avisosEstorno,
                      'cliente' => crediarioResumoCliente($conn, $p, $config, (int)$orig['cliente_id'], $orig['cliente_nome'])]];
    }
    case 'crediario/movimentacoes': {
        if (!$podeVerCred) return $negadoCred('pmPagarDepois');
        $clienteId = (int)($query['cliente_id'] ?? 0);
        $limite = max(1, min(500, (int)($query['limite'] ?? 100)));
        $where = []; $params = [];
        if ($clienteId) { $where[] = 'cliente_id = ?'; $params[] = $clienteId; }
        $tipo = trim((string)($query['tipo'] ?? ''));
        if ($tipo !== '') { $where[] = 'tipo = ?'; $params[] = $tipo; }
        $sql = "SELECT * FROM `{$p}crediario_movimentacoes`"
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . " ORDER BY id DESC LIMIT {$limite}";
        $movs = array_map('crediarioMovNormalizar', pdvDbAll($conn, $sql, $params));
        $payload = ['movimentacoes' => $movs];
        if ($clienteId) {
            $payload['cliente'] = crediarioResumoCliente($conn, $p, $config, $clienteId);
        }
        return [200, $payload];
    }
    case 'crediario/cobranca_fila': {
        if (!$podeCobrarCred && !$podeVerCred) return $negadoCred('pmPagarDepoisCobrar');
        $dias = max(0, min(90, (int)($query['dias'] ?? 7)));
        $rows = pdvDbAll($conn, "SELECT cliente_id, MAX(cliente_nome) AS nome FROM (
                SELECT cliente_id, cliente_nome FROM `{$p}crediario_clientes`
                UNION ALL SELECT cliente_id, cliente_nome FROM `{$p}crediario_movimentacoes`
            ) t GROUP BY cliente_id");
        $fila = [];
        foreach ($rows as $row) {
            $r = crediarioResumoCliente($conn, $p, $config, (int)$row['cliente_id'], $row['nome']);
            if ($r['utilizado_centavos'] <= 0) continue;
            $proximo = $r['proximo_vencimento'];
            $vencido = $r['vencido_centavos'] > 0;
            $aVencer = $proximo && $proximo <= date('Y-m-d', strtotime('+' . $dias . ' days'));
            if (!$vencido && !$aVencer) continue;
            $diasAtraso = $proximo && $proximo < date('Y-m-d')
                ? (int)((strtotime(date('Y-m-d')) - strtotime($proximo)) / 86400) : 0;
            $base = $vencido ? $r['vencido_centavos'] : $r['utilizado_centavos'];
            $multa = $diasAtraso > 0 ? (int)round($base * (float)$config['multa_pct'] / 100) : 0;
            $juros = $diasAtraso > 0
                ? (int)round($base * (float)$config['juros_mes_pct'] / 100 * $diasAtraso / 30) : 0;
            $ultima = pdvDbOne($conn, "SELECT promessa_data, canal, created_at, usuario_nome
                FROM `{$p}crediario_cobrancas` WHERE cliente_id = ? ORDER BY id DESC LIMIT 1",
                [(int)$row['cliente_id']]);
            $nativo = $clienteNativo((int)$row['cliente_id']);
            $telefone = trim((string)($nativo['celular'] ?? '')) ?: trim((string)($nativo['telefone'] ?? ''));
            $fila[] = $r + ['telefone' => $telefone, 'dias_atraso' => $diasAtraso,
                'multa_centavos' => $multa, 'juros_centavos' => $juros,
                'total_atualizado_centavos' => $base + $multa + $juros,
                'ultima_cobranca' => $ultima];
        }
        usort($fila, fn($a, $b) => $b['vencido_centavos'] <=> $a['vencido_centavos']);
        return [200, ['fila' => $fila, 'pix_chave' => $config['pix_chave'],
            'juros_mes_pct' => $config['juros_mes_pct'], 'multa_pct' => $config['multa_pct']]];
    }
    case 'crediario/cobranca_registrar': {
        if (!$podeCobrarCred) return $negadoCred('pmPagarDepoisCobrar');
        $clienteId = (int)($body['cliente_id'] ?? 0);
        if (!$clienteId) return $err('cliente_id obrigatório.');
        $uuid = mb_substr(trim((string)($body['uuid'] ?? '')), 0, 80);
        if ($uuid !== '') {
            $ja = pdvDbOne($conn, "SELECT * FROM `{$p}crediario_cobrancas` WHERE uuid = ? LIMIT 1", [$uuid]);
            if ($ja) {
                $digitos = preg_replace('/\D+/', '', (string)$ja['telefone']) ?? '';
                $link = strlen($digitos) >= 10
                    ? 'https://wa.me/' . (strlen($digitos) <= 11 ? '55' . $digitos : $digitos)
                        . '?text=' . urlencode((string)$ja['mensagem']) : null;
                return [200, ['cobranca' => $ja, 'ja_existia' => true, 'whatsapp_link' => $link,
                    'avisos' => ['Cobrança já registrada: nada duplicado.']]];
            }
        }
        $nativo = $clienteNativo($clienteId);
        if (!$nativo) return $err('Cliente não encontrado na base.', 404);
        $nome = (string)($nativo['nome'] ?? '');
        $resumo = crediarioResumoCliente($conn, $p, $config, $clienteId, $nome);
        $valor = isset($body['valor_centavos']) && (int)$body['valor_centavos'] > 0
            ? (int)$body['valor_centavos']
            : max(0, (int)$resumo['vencido_centavos'] ?: (int)$resumo['utilizado_centavos']);
        $telefone = mb_substr(trim((string)($body['telefone'] ?? '')), 0, 30)
            ?: (trim((string)($nativo['celular'] ?? '')) ?: trim((string)($nativo['telefone'] ?? '')));
        $promessa = trim((string)($body['promessa_data'] ?? ''));
        $promessa = preg_match('/^\d{4}-\d{2}-\d{2}$/', $promessa) ? $promessa : null;
        $mensagem = mb_substr(trim((string)($body['mensagem'] ?? '')), 0, 1000);
        if ($mensagem === '') {
            $mensagem = 'Olá, ' . $nome . '! '
                . ((int)$resumo['vencido_centavos'] > 0
                    ? 'Consta um saldo vencido de R$ '
                        . number_format($valor / 100, 2, ',', '.') . ' no seu crediário'
                        . ($resumo['proximo_vencimento']
                            ? ' (vencimento ' . date('d/m/Y', strtotime((string)$resumo['proximo_vencimento'])) . ')' : '')
                        . '. '
                    : 'Lembrete do seu crediário: saldo de R$ '
                        . number_format($valor / 100, 2, ',', '.')
                        . ($resumo['proximo_vencimento']
                            ? ' com vencimento em ' . date('d/m/Y', strtotime((string)$resumo['proximo_vencimento'])) : '')
                        . '. ')
                . ($config['pix_chave'] !== '' ? 'Pix para pagamento: ' . $config['pix_chave'] . '. ' : '')
                . 'Se já pagou, desconsidere. Obrigado!';
        }
        $cid = pdvDbExec($conn, "INSERT INTO `{$p}crediario_cobrancas`
            (uuid, cliente_id, cliente_nome, telefone, canal, valor_centavos, mensagem,
             promessa_data, usuario_id, usuario_nome)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$uuid !== '' ? $uuid : null, $clienteId, $nome, $telefone,
             in_array(($body['canal'] ?? ''), ['whatsapp', 'telefone', 'email', 'presencial'], true)
                 ? (string)$body['canal'] : 'whatsapp',
             $valor, $mensagem, $promessa, $usuarioId ?: null, $usuarioNome ?: null]);
        $digitos = preg_replace('/\D+/', '', $telefone) ?? '';
        $link = strlen($digitos) >= 10
            ? 'https://wa.me/' . (strlen($digitos) <= 11 ? '55' . $digitos : $digitos)
                . '?text=' . urlencode($mensagem) : null;
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}crediario_cobrancas` WHERE id = ? LIMIT 1", [$cid]);
        return [201, ['cobranca' => $row, 'mensagem' => $mensagem, 'whatsapp_link' => $link,
            'cliente' => $resumo,
            'avisos' => $telefone === '' ? ['Cliente sem telefone cadastrado: cobrança registrada, sem link de WhatsApp.'] : []]];
    }
    case 'crediario/cobrancas': {
        if (!$podeCobrarCred && !$podeVerCred) return $negadoCred('pmPagarDepoisCobrar');
        $clienteId = (int)($query['cliente_id'] ?? 0);
        $limite = max(1, min(100, (int)($query['limite'] ?? 30)));
        $rows = $clienteId
            ? pdvDbAll($conn, "SELECT * FROM `{$p}crediario_cobrancas`
                WHERE cliente_id = ? ORDER BY id DESC LIMIT {$limite}", [$clienteId])
            : pdvDbAll($conn, "SELECT * FROM `{$p}crediario_cobrancas`
                ORDER BY id DESC LIMIT {$limite}");
        return [200, ['cobrancas' => $rows]];
    }
    case 'crediario/extrato': {
        if (!$podeVerCred) return $negadoCred('pmPagarDepois');
        $clienteId = (int)($query['cliente_id'] ?? 0);
        if (!$clienteId) return $err('cliente_id obrigatório.');
        $limite = max(1, min(500, (int)($query['limite'] ?? 100)));
        $nativo = $clienteNativo($clienteId);
        $nome = (string)($nativo['nome'] ?? '');
        $movs = array_map('crediarioMovNormalizar', pdvDbAll($conn,
            "SELECT * FROM `{$p}crediario_movimentacoes`
             WHERE cliente_id = ? ORDER BY id DESC LIMIT {$limite}", [$clienteId]));
        return [200, ['extrato' => [
            'titulo' => 'Extrato do Crediário do Cliente',
            'cliente' => crediarioResumoCliente($conn, $p, $config, $clienteId, $nome !== '' ? $nome : null),
            'documento' => isset($nativo['documento']) ? (string)$nativo['documento'] : null,
            'telefone' => trim((string)($nativo['celular'] ?? '')) ?: trim((string)($nativo['telefone'] ?? '')),
            'movimentacoes' => $movs,
            'pix_chave' => $config['pix_chave'],
            'emitido_por' => $usuarioNome, 'emitido_em' => date('Y-m-d H:i:s'),
        ]]];
    }
    case 'crediario/exportar': {
        if (!$podeExportarCred) return $negadoCred('pmPagarDepoisExportar');
        $formato = strtolower(trim((string)($query['formato'] ?? 'csv')));
        if (!in_array($formato, ['csv', 'xls'], true)) return $err('Formato inválido: use csv ou xls.');
        $tipoExp = trim((string)($query['tipo'] ?? 'devedores'));
        $inicio = trim((string)($query['inicio'] ?? date('Y-m-d', strtotime('-29 days'))));
        $fim = trim((string)($query['fim'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $inicio) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fim)) {
            return $err('Período inválido (inicio/fim AAAA-MM-DD).');
        }
        $cabecalho = []; $linhas = []; $nomeBase = '';
        if ($tipoExp === 'movimentacoes') {
            $rows = pdvDbAll($conn, "SELECT * FROM `{$p}crediario_movimentacoes`
                WHERE DATE(created_at) BETWEEN ? AND ? ORDER BY id DESC LIMIT 5000",
                [$inicio, $fim]);
            $cabecalho = ['Data', 'Cliente', 'Tipo', 'Valor', 'Efeito saldo', 'Forma', 'Origem', 'Vencimento', 'Descrição', 'Operador'];
            foreach ($rows as $r) {
                $linhas[] = [$r['created_at'], $r['cliente_nome'], $r['tipo'],
                    (int)$r['valor_centavos'] / 100, (int)$r['efeito_saldo_centavos'] / 100,
                    $r['forma'], trim(($r['origem_tipo'] ?? '') . ' ' . ($r['origem_id'] ?? '')),
                    $r['vencimento'], $r['descricao'], $r['usuario_nome']];
            }
            $nomeBase = 'crediario-movimentacoes-' . $inicio . '-a-' . $fim;
        } else {
            $rows = pdvDbAll($conn, "SELECT cliente_id, MAX(cliente_nome) AS nome FROM (
                    SELECT cliente_id, cliente_nome FROM `{$p}crediario_clientes`
                    UNION ALL SELECT cliente_id, cliente_nome FROM `{$p}crediario_movimentacoes`
                ) t GROUP BY cliente_id");
            $cabecalho = ['Cliente', 'Limite', 'Utilizado', 'Disponível', 'Vencido',
                'Saldo a favor', 'Termômetro', 'Próximo vencimento'];
            foreach ($rows as $row) {
                $r = crediarioResumoCliente($conn, $p, $config, (int)$row['cliente_id'], $row['nome']);
                if ($tipoExp === 'devedores' && $r['utilizado_centavos'] <= 0) continue;
                $linhas[] = [$r['cliente_nome'], $r['limite_centavos'] / 100,
                    $r['utilizado_centavos'] / 100, $r['disponivel_centavos'] / 100,
                    $r['vencido_centavos'] / 100, $r['saldo_a_favor_centavos'] / 100,
                    $r['termometro'], $r['proximo_vencimento']];
            }
            $nomeBase = 'crediario-' . $tipoExp . '-' . $fim;
        }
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
            $arquivo = ['nome' => $nomeBase . '.xls',
                'mime' => 'application/vnd.ms-excel; charset=utf-8',
                'conteudo_base64' => base64_encode($out)];
        } else {
            $out = "\xEF\xBB\xBF" . implode(';', $cabecalho) . "\r\n";
            foreach ($linhas as $linha) {
                $out .= implode(';', array_map(fn($v) => str_replace([';', "\r", "\n"], [',', ' ', ' '],
                    is_int($v) || is_float($v) ? number_format((float)$v, 2, ',', '.') : (string)($v ?? '')), $linha)) . "\r\n";
            }
            $arquivo = ['nome' => $nomeBase . '.csv', 'mime' => 'text/csv; charset=utf-8',
                'conteudo_base64' => base64_encode($out)];
        }
        return [200, ['arquivo' => $arquivo]];
    }
    case 'crediario/renegociar': {
        // Parcela/renegocia a dívida: baixa a dívida atual numa
        // movimentação de renegociação e reabre em parcelas com
        // vencimento próprio (FIFO do resumo passa a valer p/ elas).
        // Idempotente pelo uuid.
        if (!$podeLimite) return $negadoCred('pmPagarDepoisLimite');
        $clienteId = (int)($body['cliente_id'] ?? 0);
        $uuid = mb_substr(trim((string)($body['uuid'] ?? '')), 0, 60);
        if (!$clienteId) return $err('cliente_id obrigatório.');
        if ($uuid === '') return $err('Renegociação exige uuid (idempotência).');
        $ja = pdvDbOne($conn, "SELECT id FROM `{$p}crediario_movimentacoes` WHERE uuid = ? LIMIT 1",
            ['reneg-' . $uuid . '-0']);
        $nativo = $clienteNativo($clienteId);
        if (!$nativo) return $err('Cliente não encontrado na base.', 404);
        $nome = (string)($nativo['nome'] ?? '');
        if ($ja) {
            return [200, ['ja_existia' => true,
                'cliente' => crediarioResumoCliente($conn, $p, $config, $clienteId, $nome),
                'avisos' => ['Esta renegociação já foi aplicada: nada foi parcelado de novo.']]];
        }
        $resumo = crediarioResumoCliente($conn, $p, $config, $clienteId, $nome);
        $divida = (int)$resumo['utilizado_centavos'];
        if ($divida <= 0) return $err('Cliente sem dívida no crediário para renegociar.', 409);
        $parcelas = max(1, min(24, (int)($body['parcelas'] ?? 1)));
        $vencInicial = trim((string)($body['vencimento_inicial'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $vencInicial)) {
            $vencInicial = date('Y-m-d', strtotime('+30 days'));
        }
        $intervalo = max(1, min(365, (int)($body['intervalo_dias'] ?? 30)));
        $motivo = mb_substr(trim((string)($body['observacao'] ?? $body['motivo'] ?? '')), 0, 255);
        crediarioRegistrarMov($conn, $p, [
            'uuid' => 'reneg-' . $uuid . '-0', 'cliente_id' => $clienteId, 'cliente_nome' => $nome,
            'tipo' => 'renegociacao', 'valor_centavos' => $divida,
            'efeito_saldo_centavos' => -$divida, 'forma' => 'renegociacao',
            'descricao' => 'Renegociação da dívida em ' . $parcelas . ' parcela(s)',
            'observacao' => $motivo !== '' ? $motivo : null] + $usuario);
        $baseParcela = intdiv($divida, $parcelas);
        $movs = [];
        for ($i = 1; $i <= $parcelas; $i++) {
            $valor = $i === $parcelas ? $divida - $baseParcela * ($parcelas - 1) : $baseParcela;
            $venc = date('Y-m-d', strtotime($vencInicial . ' +' . (($i - 1) * $intervalo) . ' days'));
            $movs[] = crediarioRegistrarMov($conn, $p, [
                'uuid' => 'reneg-' . $uuid . '-' . $i, 'cliente_id' => $clienteId,
                'cliente_nome' => $nome, 'tipo' => 'uso', 'valor_centavos' => $valor,
                'efeito_saldo_centavos' => $valor, 'forma' => 'renegociacao',
                'descricao' => 'Parcela ' . $i . '/' . $parcelas . ' da renegociação',
                'vencimento' => $venc, 'observacao' => $motivo !== '' ? $motivo : null] + $usuario);
        }
        return [201, ['movimentacoes' => $movs,
            'cliente' => crediarioResumoCliente($conn, $p, $config, $clienteId, $nome),
            'avisos' => ['Dívida de R$ ' . number_format($divida / 100, 2, ',', '.')
                . ' renegociada em ' . $parcelas . ' parcela(s), 1ª em '
                . date('d/m/Y', strtotime($vencInicial)) . '.']]];
    }
    case 'crediario/estornar_origem': {
        // Venda/OS cancelada: estorna o uso do crediário vinculado
        // (idempotente por movimentação).
        if (!$podeLimite) return $negadoCred('pmPagarDepoisLimite');
        $origemTipo = trim((string)($body['origem_tipo'] ?? ''));
        $origemId = (int)($body['origem_id'] ?? 0);
        $motivo = mb_substr(trim((string)($body['motivo'] ?? $body['observacao'] ?? '')), 0, 255);
        if (!in_array($origemTipo, ['venda', 'os', 'pedido'], true) || !$origemId) {
            return $err('Informe a origem (venda/os/pedido + número).');
        }
        if ($motivo === '') return $err('Informe o motivo (ex.: venda cancelada).');
        $usos = pdvDbAll($conn, "SELECT * FROM `{$p}crediario_movimentacoes`
            WHERE origem_tipo = ? AND origem_id = ? AND tipo IN ('uso','uso_saldo')
            ORDER BY id", [$origemTipo, $origemId]);
        if (!$usos) {
            return [200, ['estornadas' => 0,
                'avisos' => ['Nenhum uso de crediário vinculado a esta origem.']]];
        }
        $estornadas = 0; $clienteIdEst = 0;
        foreach ($usos as $uso) {
            $clienteIdEst = (int)$uso['cliente_id'];
            $jaEstorno = pdvDbOne($conn, "SELECT id FROM `{$p}crediario_movimentacoes`
                WHERE estorno_de_id = ? LIMIT 1", [(int)$uso['id']]);
            if ($jaEstorno) continue;
            crediarioRegistrarMov($conn, $p, [
                'uuid' => 'estorno-origem-' . $origemTipo . '-' . $origemId . '-' . (int)$uso['id'],
                'cliente_id' => (int)$uso['cliente_id'], 'cliente_nome' => $uso['cliente_nome'],
                'tipo' => 'estorno', 'valor_centavos' => (int)$uso['valor_centavos'],
                'efeito_saldo_centavos' => -(int)$uso['efeito_saldo_centavos'],
                'forma' => $uso['forma'], 'origem_tipo' => $origemTipo, 'origem_id' => $origemId,
                'descricao' => 'Estorno do crediário · ' . ucfirst($origemTipo) . ' Nº ' . $origemId,
                'observacao' => $motivo, 'estorno_de_id' => (int)$uso['id']] + $usuario);
            $estornadas++;
        }
        return [200, ['estornadas' => $estornadas,
            'cliente' => $clienteIdEst
                ? crediarioResumoCliente($conn, $p, $config, $clienteIdEst) : null,
            'avisos' => [$estornadas > 0
                ? $estornadas . ' uso(s) estornado(s) da origem.'
                : 'Uso já estava estornado: nada duplicado.']]];
    }
    case 'crediario/divergencias': {
        // Uso vinculado a venda/OS que não está mais faturada/cancelada
        // na base (provável cancelamento sem estorno do crediário).
        if (!$podeLimite && !$podeVerCred) return $negadoCred('pmPagarDepoisLimite');
        $usos = pdvDbAll($conn, "SELECT m.* FROM `{$p}crediario_movimentacoes` m
            WHERE m.tipo = 'uso' AND m.origem_tipo IN ('venda','os') AND m.origem_id IS NOT NULL
              AND NOT EXISTS (SELECT 1 FROM `{$p}crediario_movimentacoes` e
                              WHERE e.estorno_de_id = m.id)
            ORDER BY m.id DESC LIMIT 50");
        $divergencias = [];
        foreach ($usos as $uso) {
            $plural = $uso['origem_tipo'] === 'os' ? 'os' : 'vendas';
            $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', $plural . '/' . (int)$uso['origem_id']);
            if (!$r['ok']) {
                $divergencias[] = ['movimentacao' => crediarioMovNormalizar($uso),
                    'problema' => 'Origem não lida na base (HTTP ' . $r['status'] . '): pode ter sido excluída.'];
                continue;
            }
            $d = is_array($r['data']['data'] ?? null) ? $r['data']['data'] : [];
            $status = (string)($d['status'] ?? '');
            if (empty($d['faturado']) || stripos($status, 'cancel') !== false) {
                $divergencias[] = ['movimentacao' => crediarioMovNormalizar($uso),
                    'problema' => ucfirst((string)$uso['origem_tipo']) . ' Nº ' . (int)$uso['origem_id']
                        . ' está "' . ($status ?: 'sem status') . '" e '
                        . (empty($d['faturado']) ? 'não faturada' : 'faturada')
                        . ' na base, mas o uso do crediário segue aberto. Estorne pela origem se foi cancelamento.'];
            }
        }
        return [200, ['divergencias' => $divergencias,
            'avisos' => $divergencias ? [] : ['Nenhuma divergência encontrada nos últimos usos vinculados.']]];
    }
    case 'crediario/relatorios': {
        if (!$podeRelatoriosCred) return $negadoCred('pmPagarDepoisRelatorios');
        $inicio = trim((string)($query['inicio'] ?? date('Y-m-d', strtotime('-29 days'))));
        $fim = trim((string)($query['fim'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $inicio) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fim) || $inicio > $fim) {
            return $err('Período inválido (inicio/fim AAAA-MM-DD).');
        }
        $rows = pdvDbAll($conn, "SELECT cliente_id, MAX(cliente_nome) AS nome FROM (
                SELECT cliente_id, cliente_nome FROM `{$p}crediario_clientes`
                UNION ALL SELECT cliente_id, cliente_nome FROM `{$p}crediario_movimentacoes`
            ) t GROUP BY cliente_id");
        $devedores = []; $vencidos = []; $estourados = []; $saldoFavor = []; $porTermometro = [];
        foreach (['verde', 'amarelo', 'vermelho'] as $t) {
            $porTermometro[$t] = ['termometro' => $t, 'clientes' => 0,
                'utilizado_centavos' => 0, 'vencido_centavos' => 0];
        }
        foreach ($rows as $row) {
            $r = crediarioResumoCliente($conn, $p, $config, (int)$row['cliente_id'], $row['nome']);
            $porTermometro[$r['termometro']]['clientes']++;
            $porTermometro[$r['termometro']]['utilizado_centavos'] += max(0, $r['utilizado_centavos']);
            $porTermometro[$r['termometro']]['vencido_centavos'] += $r['vencido_centavos'];
            if ($r['utilizado_centavos'] > 0) $devedores[] = $r;
            if ($r['saldo_a_favor_centavos'] > 0) $saldoFavor[] = $r;
            if ($r['vencido_centavos'] > 0) $vencidos[] = $r;
            if ($r['acima_limite']) $estourados[] = $r;
        }
        $ordenar = fn($a, $b) => $b['utilizado_centavos'] <=> $a['utilizado_centavos'];
        usort($devedores, $ordenar); usort($estourados, $ordenar);
        usort($vencidos, fn($a, $b) => $b['vencido_centavos'] <=> $a['vencido_centavos']);
        usort($saldoFavor, fn($a, $b) => $b['saldo_a_favor_centavos'] <=> $a['saldo_a_favor_centavos']);
        $periodo = pdvDbAll($conn, "SELECT tipo, COUNT(*) AS quantidade,
                COALESCE(SUM(valor_centavos),0) AS valor_centavos,
                COALESCE(SUM(efeito_saldo_centavos),0) AS efeito_centavos
            FROM `{$p}crediario_movimentacoes`
            WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY tipo ORDER BY tipo",
            [$inicio, $fim]);
        $movsPeriodo = array_map('crediarioMovNormalizar', pdvDbAll($conn,
            "SELECT * FROM `{$p}crediario_movimentacoes`
             WHERE DATE(created_at) BETWEEN ? AND ? ORDER BY id DESC LIMIT 500",
            [$inicio, $fim]));
        return [200, [
            'periodo' => ['inicio' => $inicio, 'fim' => $fim],
            'resumo' => [
                'clientes_com_saldo' => count($devedores),
                'total_devedor_centavos' => array_sum(array_column($devedores, 'utilizado_centavos')),
                'total_vencido_centavos' => array_sum(array_column($vencidos, 'vencido_centavos')),
                'clientes_limite_estourado' => count($estourados),
                'clientes_com_saldo_a_favor' => count($saldoFavor),
                'total_saldo_a_favor_centavos' => array_sum(array_column($saldoFavor, 'saldo_a_favor_centavos')),
            ],
            'devedores' => $devedores, 'vencidos' => $vencidos, 'limite_estourado' => $estourados,
            'saldo_a_favor' => $saldoFavor,
            'movimentacoes_por_tipo' => array_map(fn($r) => [
                'tipo' => (string)$r['tipo'], 'quantidade' => (int)$r['quantidade'],
                'valor_centavos' => (int)$r['valor_centavos'],
                'efeito_centavos' => (int)$r['efeito_centavos']], $periodo),
            'movimentacoes_periodo' => $movsPeriodo,
            'por_termometro' => array_values($porTermometro),
            'config' => $config,
        ]];
    }
    }
    return $err('Rota de Crediário do Cliente não encontrada.', 404);
    } catch (Throwable $e) {
        return [500, ['code' => 'INTERNAL', 'message' => 'Erro tratado no Painel: ' . $e->getMessage()]];
    } finally {
        $conn->close();
    }
}
