<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: multifiliais
 * Multifiliais (rede de lojas: matriz manda, filial opera).
 *
 * Carregado pelo lib.php via require_once — não acessar diretamente
 * nem incluir por fora. Licença: MIT
 */

/* =====================================================================
 * Multifiliais via Painel (backend das rotas multifiliais/*) —
 * módulo mapos-multifiliais v3.2.26 (Core 1.8.30).
 *
 * Modelo: a REDE é registrada na base onde o módulo está instalado
 * (a matriz). Cada filial é um registro próprio (app_multifiliais_*)
 * e pode ser VINCULADA a outra base conhecida do Painel
 * (ext_installations): vinculada, o Painel lê vendas/OS/estoque da
 * base dela (leitura agregada controlada, como Relatórios) e move
 * estoque pela APIv2 daquela base via Painel (produtos/{id}/estoque,
 * delta — mesmo caminho do Inventário). Filial sem vínculo é loja
 * manual: cadastro, metas, transferências e compras registradas,
 * sem números automáticos (a tela marca "sem base vinculada").
 * A própria base entra como filial tipo "matriz" (vínculo = a
 * instalação atual), então dashboard/estoque/faturamento consolidam
 * matriz + filiais do mesmo jeito.
 *
 * Fluxos: transferência solicitar → aprovar/recusar → enviar (baixa
 * estoque da origem) → receber (credita destino; divergência
 * registrada item a item) ; compra centralizada filial pede →
 * matriz aprova → comprada → distribuída (credita estoque da
 * filial, cadastra o produto na base dela se não existir).
 * Movimentação de estoque é idempotente e retomável por item
 * (flags estoque_baixado/creditado/distribuido + erro por item):
 * repetir a ação só tenta o que falta, nunca duplica.
 *
 * Permissões reconferidas no banco da base (admin/cSistema sempre
 * passa): pmMultifiliais vê a rede, pmMultifiliaisGerenciar cadastra
 * filial/meta/fechamento/vínculo de usuário, pmMultifiliaisTransferir
 * solicita/envia/recebe, pmMultifiliaisAprovar aprova/recusa,
 * pmMultifiliaisComprar compra centralizada, pmMultifiliaisRelatorios
 * relatórios/exportação. Além da permissão, o VÍNCULO usuário↔loja
 * (app_multifiliais_usuario_filiais) limita quais lojas cada um vê
 * (config exigir_vinculo_usuario; admin e quem gerencia veem todas).
 * Dados próprios: app_multifiliais_* no banco da base, só pelo
 * Painel. A tela do módulo é só apresentação e chama
 * index.php?api=modulos&route=multifiliais/... com a chave da
 * instalação. Auditoria em app_multifiliais_historico.
 * ===================================================================== */

/** Garante tabelas próprias do módulo Multifiliais na base. */
function ensureMultifiliaisSchema(mysqli|PmBaseDb $conn, string $prefix = 'app_'): void {
    $p = sanitizeMaposTablePrefix($prefix);
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}multifiliais_filiais` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `codigo` VARCHAR(20) NOT NULL,
      `nome` VARCHAR(160) NOT NULL, `tipo` VARCHAR(10) NOT NULL DEFAULT 'filial',
      `installation_id` INT NULL, `base_nome` VARCHAR(160) NOT NULL DEFAULT '',
      `cnpj` VARCHAR(20) NOT NULL DEFAULT '', `cidade` VARCHAR(100) NOT NULL DEFAULT '',
      `uf` VARCHAR(2) NOT NULL DEFAULT '', `endereco` VARCHAR(255) NOT NULL DEFAULT '',
      `responsavel` VARCHAR(120) NOT NULL DEFAULT '', `telefone` VARCHAR(30) NOT NULL DEFAULT '',
      `email` VARCHAR(160) NOT NULL DEFAULT '', `cor` VARCHAR(9) NOT NULL DEFAULT '',
      `ativa` TINYINT(1) NOT NULL DEFAULT 1, `ordem` INT NOT NULL DEFAULT 0,
      `observacoes` VARCHAR(500) NOT NULL DEFAULT '',
      `criado_por` INT NULL, `criado_por_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_mf_filiais_codigo` (`codigo`),
      KEY `idx_mf_filiais_ativa` (`ativa`,`ordem`,`nome`),
      KEY `idx_mf_filiais_inst` (`installation_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}multifiliais_usuario_filiais` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `usuarios_id` INT NOT NULL,
      `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '', `filial_id` INT UNSIGNED NOT NULL,
      `papel` VARCHAR(12) NOT NULL DEFAULT 'ver',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_mf_usuario_filial` (`usuarios_id`,`filial_id`),
      KEY `idx_mf_usuario_filiais_filial` (`filial_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}multifiliais_transferencias` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `codigo` VARCHAR(24) NOT NULL DEFAULT '',
      `uuid` VARCHAR(64) NULL, `origem_id` INT UNSIGNED NOT NULL,
      `destino_id` INT UNSIGNED NOT NULL, `status` VARCHAR(24) NOT NULL DEFAULT 'solicitada',
      `motivo` VARCHAR(255) NOT NULL DEFAULT '', `observacoes` VARCHAR(500) NOT NULL DEFAULT '',
      `divergencia_obs` VARCHAR(500) NOT NULL DEFAULT '',
      `total_itens` INT NOT NULL DEFAULT 0, `total_qtd` INT NOT NULL DEFAULT 0,
      `valor_custo` DECIMAL(14,2) NOT NULL DEFAULT 0,
      `solicitado_por` INT NULL, `solicitado_por_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `aprovado_por` INT NULL, `aprovado_por_nome` VARCHAR(120) NOT NULL DEFAULT '', `aprovado_em` DATETIME NULL,
      `recusa_motivo` VARCHAR(500) NOT NULL DEFAULT '',
      `enviado_por` INT NULL, `enviado_por_nome` VARCHAR(120) NOT NULL DEFAULT '', `enviado_em` DATETIME NULL,
      `recebido_por` INT NULL, `recebido_por_nome` VARCHAR(120) NOT NULL DEFAULT '', `recebido_em` DATETIME NULL,
      `cancelado_por` INT NULL, `cancelado_por_nome` VARCHAR(120) NOT NULL DEFAULT '', `cancelado_em` DATETIME NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_mf_transf_uuid` (`uuid`),
      KEY `idx_mf_transf_status` (`status`,`created_at`),
      KEY `idx_mf_transf_origem` (`origem_id`), KEY `idx_mf_transf_destino` (`destino_id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}multifiliais_transferencia_itens` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `transferencia_id` INT UNSIGNED NOT NULL,
      `descricao` VARCHAR(190) NOT NULL DEFAULT '', `codigo_barras` VARCHAR(70) NOT NULL DEFAULT '',
      `produto_id_origem` INT NULL, `produto_id_destino` INT NULL,
      `qtd_solicitada` INT NOT NULL DEFAULT 0, `qtd_aprovada` INT NULL,
      `qtd_enviada` INT NULL, `qtd_recebida` INT NULL,
      `preco_custo` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `estoque_baixado` TINYINT(1) NOT NULL DEFAULT 0,
      `estoque_creditado` TINYINT(1) NOT NULL DEFAULT 0,
      `erro` VARCHAR(500) NOT NULL DEFAULT '',
      PRIMARY KEY (`id`), KEY `idx_mf_transf_itens` (`transferencia_id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}multifiliais_compras` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `codigo` VARCHAR(24) NOT NULL DEFAULT '',
      `uuid` VARCHAR(64) NULL, `filial_id` INT UNSIGNED NOT NULL,
      `status` VARCHAR(16) NOT NULL DEFAULT 'solicitada',
      `fornecedor` VARCHAR(160) NOT NULL DEFAULT '', `previsao` DATE NULL,
      `observacoes` VARCHAR(500) NOT NULL DEFAULT '', `recusa_motivo` VARCHAR(500) NOT NULL DEFAULT '',
      `total_estimado` DECIMAL(14,2) NOT NULL DEFAULT 0,
      `total_comprado` DECIMAL(14,2) NOT NULL DEFAULT 0,
      `solicitado_por` INT NULL, `solicitado_por_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `aprovado_por` INT NULL, `aprovado_por_nome` VARCHAR(120) NOT NULL DEFAULT '', `aprovado_em` DATETIME NULL,
      `comprado_por` INT NULL, `comprado_por_nome` VARCHAR(120) NOT NULL DEFAULT '', `comprado_em` DATETIME NULL,
      `distribuido_por` INT NULL, `distribuido_por_nome` VARCHAR(120) NOT NULL DEFAULT '', `distribuido_em` DATETIME NULL,
      `cancelado_por` INT NULL, `cancelado_por_nome` VARCHAR(120) NOT NULL DEFAULT '', `cancelado_em` DATETIME NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_mf_compras_uuid` (`uuid`),
      KEY `idx_mf_compras_status` (`status`,`created_at`), KEY `idx_mf_compras_filial` (`filial_id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}multifiliais_compra_itens` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `compra_id` INT UNSIGNED NOT NULL,
      `descricao` VARCHAR(190) NOT NULL DEFAULT '', `codigo_barras` VARCHAR(70) NOT NULL DEFAULT '',
      `produto_id_filial` INT NULL,
      `qtd_pedida` INT NOT NULL DEFAULT 0, `qtd_aprovada` INT NULL, `qtd_distribuida` INT NULL,
      `custo_estimado` DECIMAL(12,2) NOT NULL DEFAULT 0, `custo_real` DECIMAL(12,2) NULL,
      `preco_venda` DECIMAL(12,2) NOT NULL DEFAULT 0,
      `estoque_distribuido` TINYINT(1) NOT NULL DEFAULT 0,
      `erro` VARCHAR(500) NOT NULL DEFAULT '',
      PRIMARY KEY (`id`), KEY `idx_mf_compra_itens` (`compra_id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}multifiliais_metas` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `filial_id` INT UNSIGNED NOT NULL,
      `competencia` VARCHAR(7) NOT NULL, `tipo` VARCHAR(16) NOT NULL DEFAULT 'faturamento',
      `valor_meta` DECIMAL(14,2) NOT NULL DEFAULT 0, `observacoes` VARCHAR(255) NOT NULL DEFAULT '',
      `definido_por` INT NULL, `definido_por_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_mf_metas` (`filial_id`,`competencia`,`tipo`),
      KEY `idx_mf_metas_comp` (`competencia`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}multifiliais_fechamentos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `filial_id` INT UNSIGNED NULL,
      `competencia` VARCHAR(7) NOT NULL, `status` VARCHAR(12) NOT NULL DEFAULT 'fechado',
      `snapshot_json` LONGTEXT NULL, `observacoes` VARCHAR(500) NOT NULL DEFAULT '',
      `fechado_por` INT NULL, `fechado_por_nome` VARCHAR(120) NOT NULL DEFAULT '', `fechado_em` DATETIME NULL,
      `reaberto_por` INT NULL, `reaberto_por_nome` VARCHAR(120) NOT NULL DEFAULT '', `reaberto_em` DATETIME NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_mf_fechamento` (`filial_id`,`competencia`),
      KEY `idx_mf_fechamentos_comp` (`competencia`,`status`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}multifiliais_historico` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `entidade` VARCHAR(24) NOT NULL,
      `entidade_id` INT NOT NULL DEFAULT 0, `evento` VARCHAR(40) NOT NULL,
      `detalhe` VARCHAR(500) NOT NULL DEFAULT '',
      `usuarios_id` INT NULL, `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_mf_historico` (`entidade`,`entidade_id`,`created_at`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/** Config do módulo (central de configurações; padrão seguro). */
function multifiliaisConfig(LocalDbAdapter $db, array $inst, array $ctx): array {
    $padrao = ['exigir_aprovacao_transferencia' => true, 'exigir_aprovacao_compra' => true,
        'baixar_estoque_transferencia' => true, 'permitir_divergencia_recebimento' => true,
        'exigir_vinculo_usuario' => true, 'meta_padrao_mensal' => 0, 'dia_fechamento' => 5,
        'limite_lista' => 50, 'relatorios_ativos' => true];
    try {
        $slug = (string)($ctx['module_slug'] ?? '') ?: 'mapos-multifiliais';
        $row = function_exists('moduleConfigModuleRow') ? moduleConfigModuleRow($db, $slug) : null;
        if ($row) {
            [, $values] = moduleConfigEffective($db, $inst, $row);
            foreach ($padrao as $k => $v) {
                if (array_key_exists($k, (array)$values)) $padrao[$k] = $values[$k];
            }
        }
    } catch (Throwable $e) { /* central ilegível: valem os padrões */ }
    foreach (['exigir_aprovacao_transferencia', 'exigir_aprovacao_compra',
              'baixar_estoque_transferencia', 'permitir_divergencia_recebimento',
              'exigir_vinculo_usuario', 'relatorios_ativos'] as $k) {
        $padrao[$k] = !empty($padrao[$k]);
    }
    $padrao['meta_padrao_mensal'] = max(0, (float)$padrao['meta_padrao_mensal']);
    $padrao['dia_fechamento'] = max(1, min(28, (int)$padrao['dia_fechamento']));
    $padrao['limite_lista'] = max(10, min(200, (int)$padrao['limite_lista']));
    return $padrao;
}

/** Usuário da base tem a permissão? Reconferido no banco da base. */
function multifiliaisUsuarioTemPermissao(mysqli|PmBaseDb $conn, int $usuarioId, string $codigo): bool {
    $row = function_exists('baseUsuarioPorId') ? baseUsuarioPorId($conn, $usuarioId) : null;
    if (!$row) return false;
    return pdvUsuarioTemPermissao($conn, $row, $codigo);
}

/** Cor de gráfico da loja: a cadastrada ou paleta estável pelo id. */
function multifiliaisCor(array $filial): string {
    $cor = trim((string)($filial['cor'] ?? ''));
    if (preg_match('/^#[0-9a-fA-F]{6}$/', $cor)) return $cor;
    $paleta = ['#F37338', '#3B82F6', '#136234', '#8a5207', '#7c3aed', '#0a5a86',
        '#b31818', '#0f766e', '#b45309', '#4f46e5', '#be185d', '#365314'];
    return $paleta[((int)($filial['id'] ?? 0)) % count($paleta)];
}

/** Filial em formato de tela (sem dado interno). */
function multifiliaisFilialArray(array $f): array {
    return ['id' => (int)$f['id'], 'codigo' => (string)$f['codigo'],
        'nome' => (string)$f['nome'], 'tipo' => (string)$f['tipo'],
        'installation_id' => isset($f['installation_id']) && $f['installation_id'] !== null
            ? (int)$f['installation_id'] : null,
        'base_nome' => (string)($f['base_nome'] ?? ''),
        'vinculada' => !empty($f['installation_id']),
        'cnpj' => (string)($f['cnpj'] ?? ''), 'cidade' => (string)($f['cidade'] ?? ''),
        'uf' => (string)($f['uf'] ?? ''), 'endereco' => (string)($f['endereco'] ?? ''),
        'responsavel' => (string)($f['responsavel'] ?? ''),
        'telefone' => (string)($f['telefone'] ?? ''), 'email' => (string)($f['email'] ?? ''),
        'cor' => multifiliaisCor($f), 'ativa' => !empty($f['ativa']),
        'ordem' => (int)($f['ordem'] ?? 0), 'observacoes' => (string)($f['observacoes'] ?? '')];
}

function moduleApiMultifiliais(LocalDbAdapter $db, array $cfg, array $ctx, string $route, string $method, array $body, array $query): ?array {
    if (!str_starts_with($route, 'multifiliais/')) return null;
    $slug = (string)($ctx['module_slug'] ?? '');
    if ($slug !== '' && $slug !== 'mapos-multifiliais') {
        return [403, ['code' => 'FORBIDDEN', 'message' => 'Rotas multifiliais/* são do módulo Multifiliais.']];
    }
    $metodos = [
        'multifiliais/config' => ['GET'], 'multifiliais/dashboard' => ['GET'],
        'multifiliais/filiais' => ['GET'], 'multifiliais/bases' => ['GET'],
        'multifiliais/filial_salvar' => ['POST'], 'multifiliais/filial_status' => ['POST'],
        'multifiliais/estoque' => ['GET'], 'multifiliais/faturamento' => ['GET'],
        'multifiliais/produtos' => ['GET'],
        'multifiliais/transferencias' => ['GET'], 'multifiliais/transferencia_detalhe' => ['GET'],
        'multifiliais/transferencia_criar' => ['POST'], 'multifiliais/transferencia_acao' => ['POST'],
        'multifiliais/compras' => ['GET'], 'multifiliais/compra_detalhe' => ['GET'],
        'multifiliais/compra_criar' => ['POST'], 'multifiliais/compra_acao' => ['POST'],
        'multifiliais/metas' => ['GET'], 'multifiliais/meta_salvar' => ['POST'],
        'multifiliais/meta_excluir' => ['POST'],
        'multifiliais/fechamentos' => ['GET'], 'multifiliais/fechamento_fechar' => ['POST'],
        'multifiliais/fechamento_reabrir' => ['POST'],
        'multifiliais/usuarios' => ['GET'], 'multifiliais/usuario_vinculo_salvar' => ['POST'],
        'multifiliais/relatorios' => ['GET'], 'multifiliais/exportar' => ['GET'],
        'multifiliais/historico' => ['GET'],
    ];
    if (!isset($metodos[$route])) {
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de Multifiliais não encontrada.']];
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
    ensureMultifiliaisSchema($conn, $p);
    $usuarioId = (int)($body['usuario_id'] ?? $query['usuario_id'] ?? 0);
    $usuarioNome = mb_substr(trim((string)($body['usuario_nome'] ?? $query['usuario_nome'] ?? '')), 0, 120);
    $err = fn(string $msg, int $status = 422, array $extra = []) =>
        [$status, array_merge(['code' => $status === 403 ? 'FORBIDDEN' : 'VALIDATION', 'message' => $msg], $extra)];
    $config = multifiliaisConfig($db, $inst, $ctx);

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
    $historico = function (string $entidade, int $id, string $evento, string $detalhe = '')
        use ($exec, $p, $usuarioId, $usuarioNome): void {
        $exec("INSERT INTO `{$p}multifiliais_historico` (entidade, entidade_id, evento, detalhe, usuarios_id, usuario_nome)
               VALUES (?,?,?,?,?,?)",
            [$entidade, $id, $evento, mb_substr($detalhe, 0, 500), $usuarioId ?: null, $usuarioNome]);
    };
    $perm = fn(string $codigo): bool => multifiliaisUsuarioTemPermissao($conn, $usuarioId, $codigo);
    $podeVer = $perm('pmMultifiliais');
    $podeGerenciar = $perm('pmMultifiliaisGerenciar');
    $podeTransferir = $perm('pmMultifiliaisTransferir');
    $podeAprovar = $perm('pmMultifiliaisAprovar');
    $podeComprar = $perm('pmMultifiliaisComprar');
    $podeRelatorios = $perm('pmMultifiliaisRelatorios');
    $veTudo = $podeGerenciar; // admin entra aqui: permissão reconferida já libera admin
    $usuarioArray = fn(): array => ['id' => $usuarioId, 'pode_ver' => $podeVer,
        'pode_gerenciar' => $podeGerenciar, 'pode_transferir' => $podeTransferir,
        'pode_aprovar' => $podeAprovar, 'pode_comprar' => $podeComprar,
        'pode_relatorios' => $podeRelatorios, 've_tudo' => $veTudo];
    if (!$podeVer && !$podeGerenciar && !$podeTransferir && !$podeAprovar && !$podeComprar && !$podeRelatorios) {
        return $err('Sem permissão para Multifiliais (pmMultifiliais). Peça a um administrador para liberar no grupo do usuário.', 403);
    }

    // Lojas visíveis p/ este usuário (vínculo usuário↔loja).
    $vinculos = [];
    foreach ($all("SELECT filial_id, papel FROM `{$p}multifiliais_usuario_filiais` WHERE usuarios_id = ?", [$usuarioId]) as $v) {
        $vinculos[(int)$v['filial_id']] = (string)$v['papel'];
    }
    $filiaisRows = $all("SELECT * FROM `{$p}multifiliais_filiais` ORDER BY ordem, nome");
    $visivel = function (array $f) use ($veTudo, $config, $vinculos): bool {
        if ($veTudo) return true;
        if (!$config['exigir_vinculo_usuario']) return !empty($f['ativa']);
        return isset($vinculos[(int)$f['id']]);
    };
    $filiaisVisiveis = array_values(array_filter($filiaisRows, $visivel));
    $filialPorId = [];
    foreach ($filiaisRows as $f) $filialPorId[(int)$f['id']] = $f;
    $exigeFilialVisivel = function (int $id) use ($filialPorId, $visivel, $err) {
        $f = $filialPorId[$id] ?? null;
        if (!$f) return $err('Loja não encontrada. Atualize a tela e tente de novo.', 404);
        if (!$visivel($f)) return $err('Você não tem acesso a esta loja. Peça a um administrador para vincular seu usuário a ela.', 403);
        return $f;
    };

    // Instalação (base) de uma filial vinculada, p/ ler/mover dados.
    $instalacaoDaFilial = function (array $f) use ($db, $inst, $instId): ?array {
        $iid = (int)($f['installation_id'] ?? 0);
        if ($iid <= 0) return null;
        if ($iid === $instId) return $inst;
        $st = $db->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
        if (!$st) return null;
        $st->bind_param('i', $iid);
        $st->execute();
        $row = $st->get_result()->fetch_assoc() ?: null;
        $st->close();
        return $row;
    };
    $connDaFilial = function (array $f) use ($instalacaoDaFilial, $conn, $instId) {
        if ((int)($f['installation_id'] ?? 0) === $instId) return $conn;
        $i = $instalacaoDaFilial($f);
        return $i ? baseDbConnection($i) : null;
    };
    // Consulta genérica numa conexão qualquer (base da filial).
    $qAll = function ($c, string $sql, array $params = []): array {
        if (!$c) return [];
        try {
            $st = $c->prepare($sql);
            if (!$st) return [];
            if ($params) { $t = ''; foreach ($params as $v) $t .= is_int($v) ? 'i' : (is_float($v) ? 'd' : 's'); $st->bind_param($t, ...$params); }
            $st->execute(); $rows = []; $res = $st->get_result();
            while ($r = $res->fetch_assoc()) $rows[] = $r;
            $st->close(); return $rows;
        } catch (Throwable $e) { return []; }
    };
    $qOne = function ($c, string $sql, array $params = []) use ($qAll): ?array {
        $rows = $qAll($c, $sql, $params);
        return $rows[0] ?? null;
    };

    $dataValida = function ($v): ?string {
        $v = trim((string)$v);
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false ? $v : null;
    };
    $competenciaValida = function ($v): ?string {
        $v = trim((string)$v);
        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $v) ? $v : null;
    };
    $periodo = function () use ($query, $dataValida): array {
        $fim = $dataValida($query['fim'] ?? null) ?: date('Y-m-d');
        $inicio = $dataValida($query['inicio'] ?? null) ?: date('Y-m-01', strtotime($fim));
        if ($inicio > $fim) [$inicio, $fim] = [$fim, $inicio];
        return [$inicio, $fim];
    };

    // Números de uma loja vinculada no período (vendas/OS/estoque).
    // Sem vínculo ou base inacessível: zeros + motivo, nunca quebra a rede.
    $metricasFilial = function (array $f, string $inicio, string $fim) use ($connDaFilial, $qOne): array {
        $base = ['vinculada' => !empty($f['installation_id']), 'acessivel' => false, 'motivo' => '',
            'vendas_qtd' => 0, 'faturamento' => 0.0, 'ticket_medio' => 0.0,
            'os_qtd' => 0, 'os_valor' => 0.0, 'os_abertas' => 0,
            'estoque_itens' => 0, 'estoque_unidades' => 0, 'estoque_valor_custo' => 0.0,
            'estoque_valor_venda' => 0.0, 'estoque_zerados' => 0, 'estoque_abaixo_minimo' => 0];
        if (empty($f['installation_id'])) { $base['motivo'] = 'sem_base'; return $base; }
        $c = $connDaFilial($f);
        if (!$c) { $base['motivo'] = 'base_inacessivel'; return $base; }
        $ini = $inicio . ' 00:00:00'; $fimd = $fim . ' 23:59:59';
        $v = $qOne($c, "SELECT COUNT(*) AS qtd, COALESCE(SUM(valorTotal),0) AS total FROM vendas
            WHERE dataVenda BETWEEN ? AND ? AND COALESCE(faturado,0) = 1
              AND LOWER(COALESCE(status,'')) NOT LIKE '%cancel%'", [$ini, $fimd]);
        $o = $qOne($c, "SELECT COUNT(*) AS qtd, COALESCE(SUM(o.valorTotal),0) AS total,
              SUM(s.etapa IN ('orcamento','aberta','em_andamento','aguardando')) AS abertas
            FROM os o LEFT JOIN os_status s ON s.id = o.status_id
            WHERE o.dataInicial BETWEEN ? AND ?", [$ini, $fimd]);
        $e = $qOne($c, "SELECT COUNT(*) AS itens, COALESCE(SUM(estoque),0) AS unidades,
              COALESCE(SUM(estoque * COALESCE(precoCompra,0)),0) AS valor_custo,
              COALESCE(SUM(estoque * COALESCE(precoVenda,0)),0) AS valor_venda,
              SUM(estoque <= 0) AS zerados,
              SUM(estoqueMinimo > 0 AND estoque <= estoqueMinimo) AS abaixo
            FROM produtos WHERE COALESCE(entrada,1) = 1 OR COALESCE(saida,1) = 1");
        if ($v === null && $o === null && $e === null) { $base['motivo'] = 'base_inacessivel'; return $base; }
        $base['acessivel'] = true;
        $base['vendas_qtd'] = (int)($v['qtd'] ?? 0);
        $base['faturamento'] = round((float)($v['total'] ?? 0), 2);
        $base['ticket_medio'] = $base['vendas_qtd'] > 0 ? round($base['faturamento'] / $base['vendas_qtd'], 2) : 0.0;
        $base['os_qtd'] = (int)($o['qtd'] ?? 0);
        $base['os_valor'] = round((float)($o['total'] ?? 0), 2);
        $base['os_abertas'] = (int)($o['abertas'] ?? 0);
        $base['estoque_itens'] = (int)($e['itens'] ?? 0);
        $base['estoque_unidades'] = (int)($e['unidades'] ?? 0);
        $base['estoque_valor_custo'] = round((float)($e['valor_custo'] ?? 0), 2);
        $base['estoque_valor_venda'] = round((float)($e['valor_venda'] ?? 0), 2);
        $base['estoque_zerados'] = (int)($e['zerados'] ?? 0);
        $base['estoque_abaixo_minimo'] = (int)($e['abaixo'] ?? 0);
        return $base;
    };
    // Série diária de faturamento de uma loja (gráfico comparando lojas).
    $serieFilial = function (array $f, string $inicio, string $fim) use ($connDaFilial, $qAll): array {
        if (empty($f['installation_id'])) return [];
        $c = $connDaFilial($f);
        if (!$c) return [];
        $rows = $qAll($c, "SELECT DATE(dataVenda) AS dia, COUNT(*) AS qtd, COALESCE(SUM(valorTotal),0) AS total
            FROM vendas WHERE dataVenda BETWEEN ? AND ? AND COALESCE(faturado,0) = 1
              AND LOWER(COALESCE(status,'')) NOT LIKE '%cancel%'
            GROUP BY DATE(dataVenda) ORDER BY dia", [$inicio . ' 00:00:00', $fim . ' 23:59:59']);
        $mapa = [];
        foreach ($rows as $r) $mapa[(string)$r['dia']] = ['qtd' => (int)$r['qtd'], 'total' => round((float)$r['total'], 2)];
        return $mapa;
    };
    $diasDoPeriodo = function (string $inicio, string $fim): array {
        $dias = []; $t = strtotime($inicio); $fimT = strtotime($fim);
        while ($t <= $fimT && count($dias) < 366) { $dias[] = date('Y-m-d', $t); $t = strtotime('+1 day', $t); }
        return $dias;
    };

    switch ($route) {
    case 'multifiliais/config': {
        $pend = $one("SELECT
            SUM(status = 'solicitada') AS transf_solicitadas,
            SUM(status = 'aprovada') AS transf_aprovadas,
            SUM(status = 'enviada') AS transf_enviadas,
            SUM(status = 'recebida_divergencia') AS transf_divergencias
            FROM `{$p}multifiliais_transferencias`") ?: [];
        $pendC = $one("SELECT SUM(status = 'solicitada') AS compras_solicitadas,
            SUM(status = 'comprada') AS compras_distribuir
            FROM `{$p}multifiliais_compras`") ?: [];
        return [200, ['config' => $config, 'usuario' => $usuarioArray(),
            'filiais' => array_map('multifiliaisFilialArray', $filiaisVisiveis),
            'total_filiais' => count($filiaisRows),
            'pendencias' => [
                'transferencias_solicitadas' => (int)($pend['transf_solicitadas'] ?? 0),
                'transferencias_aprovadas' => (int)($pend['transf_aprovadas'] ?? 0),
                'transferencias_enviadas' => (int)($pend['transf_enviadas'] ?? 0),
                'transferencias_divergencias' => (int)($pend['transf_divergencias'] ?? 0),
                'compras_solicitadas' => (int)($pendC['compras_solicitadas'] ?? 0),
                'compras_distribuir' => (int)($pendC['compras_distribuir'] ?? 0)]]];
    }

    case 'multifiliais/dashboard': {
        [$inicio, $fim] = $periodo();
        $competencia = substr($fim, 0, 7);
        $metas = [];
        foreach ($all("SELECT filial_id, tipo, valor_meta FROM `{$p}multifiliais_metas` WHERE competencia = ?", [$competencia]) as $m) {
            $metas[(int)$m['filial_id']][(string)$m['tipo']] = (float)$m['valor_meta'];
        }
        $dias = $diasDoPeriodo($inicio, $fim);
        $lojas = []; $rede = ['faturamento' => 0.0, 'vendas_qtd' => 0, 'os_qtd' => 0, 'os_valor' => 0.0,
            'os_abertas' => 0, 'estoque_unidades' => 0, 'estoque_valor_custo' => 0.0,
            'estoque_zerados' => 0, 'estoque_abaixo_minimo' => 0, 'lojas_ativas' => 0, 'lojas_vinculadas' => 0];
        $serieRede = array_fill_keys($dias, 0.0);
        foreach ($filiaisVisiveis as $f) {
            if (empty($f['ativa'])) continue;
            $rede['lojas_ativas']++;
            $m = $metricasFilial($f, $inicio, $fim);
            if ($m['vinculada']) $rede['lojas_vinculadas']++;
            foreach (['faturamento', 'vendas_qtd', 'os_qtd', 'os_valor', 'os_abertas',
                      'estoque_unidades', 'estoque_valor_custo', 'estoque_zerados', 'estoque_abaixo_minimo'] as $k) {
                $rede[$k] += $m[$k];
            }
            $serie = $serieFilial($f, $inicio, $fim);
            $pontos = [];
            foreach ($dias as $dia) {
                $total = $serie[$dia]['total'] ?? 0.0;
                $pontos[] = ['dia' => $dia, 'total' => $total, 'qtd' => $serie[$dia]['qtd'] ?? 0];
                $serieRede[$dia] = round($serieRede[$dia] + $total, 2);
            }
            $metaFat = $metas[(int)$f['id']]['faturamento'] ?? ($config['meta_padrao_mensal'] ?: null);
            $lojas[] = array_merge(multifiliaisFilialArray($f), $m, [
                'serie' => $pontos,
                'meta_faturamento' => $metaFat !== null ? round((float)$metaFat, 2) : null,
                'meta_pct' => $metaFat ? round($m['faturamento'] / (float)$metaFat * 100, 1) : null]);
        }
        $rede['faturamento'] = round($rede['faturamento'], 2);
        $rede['os_valor'] = round($rede['os_valor'], 2);
        $rede['estoque_valor_custo'] = round($rede['estoque_valor_custo'], 2);
        $rede['ticket_medio'] = $rede['vendas_qtd'] > 0 ? round($rede['faturamento'] / $rede['vendas_qtd'], 2) : 0.0;
        foreach ($lojas as &$l) {
            $l['participacao_pct'] = $rede['faturamento'] > 0
                ? round($l['faturamento'] / $rede['faturamento'] * 100, 1) : null;
        }
        unset($l);
        usort($lojas, fn($a, $b) => $b['faturamento'] <=> $a['faturamento']);
        $ranking = array_map(fn($l) => ['filial_id' => $l['id'], 'nome' => $l['nome'], 'cor' => $l['cor'],
            'faturamento' => $l['faturamento'], 'vendas_qtd' => $l['vendas_qtd'],
            'ticket_medio' => $l['ticket_medio'], 'os_qtd' => $l['os_qtd'],
            'participacao_pct' => $l['participacao_pct']], $lojas);
        return [200, ['inicio' => $inicio, 'fim' => $fim, 'competencia' => $competencia,
            'rede' => $rede, 'lojas' => $lojas, 'ranking' => $ranking,
            'serie_rede' => array_map(fn($dia) => ['dia' => $dia, 'total' => $serieRede[$dia]], $dias)]];
    }

    case 'multifiliais/filiais': {
        $lista = $podeGerenciar ? $filiaisRows : $filiaisVisiveis;
        return [200, ['filiais' => array_map('multifiliaisFilialArray', $lista),
            'usuario' => $usuarioArray()]];
    }

    case 'multifiliais/bases': {
        if (!$podeGerenciar) return $err('Vincular base exige pmMultifiliaisGerenciar. Peça a um administrador.', 403);
        $rows = [];
        $st = $db->prepare('SELECT id, name, url, status, base_type FROM ext_installations ORDER BY name');
        if ($st) {
            $st->execute();
            $res = $st->get_result();
            while ($r = $res->fetch_assoc()) {
                $rows[] = ['id' => (int)$r['id'], 'nome' => (string)$r['name'],
                    'url' => (string)$r['url'], 'status' => (string)($r['status'] ?? ''),
                    'base_type' => (string)($r['base_type'] ?? 'mapos'),
                    'atual' => (int)$r['id'] === $instId];
            }
            $st->close();
        }
        return [200, ['bases' => $rows]];
    }

    case 'multifiliais/filial_salvar': {
        if (!$podeGerenciar) return $err('Cadastrar/editar loja exige pmMultifiliaisGerenciar. Peça a um administrador.', 403);
        $id = (int)($body['id'] ?? 0);
        $nome = mb_substr(trim((string)($body['nome'] ?? '')), 0, 160);
        if ($nome === '') return $err('Informe o nome da loja.');
        $tipo = ($body['tipo'] ?? 'filial') === 'matriz' ? 'matriz' : 'filial';
        $codigo = mb_strtoupper(mb_substr(trim((string)($body['codigo'] ?? '')), 0, 20));
        if ($codigo === '') {
            $base = preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($nome)) ?: 'LOJA';
            $codigo = substr($base, 0, 12);
            $n = 2;
            while ($one("SELECT id FROM `{$p}multifiliais_filiais` WHERE codigo = ? AND id <> ?", [$codigo, $id])) {
                $codigo = substr($base, 0, 10) . $n++;
            }
        }
        $dup = $one("SELECT id, nome FROM `{$p}multifiliais_filiais` WHERE codigo = ? AND id <> ?", [$codigo, $id]);
        if ($dup) return $err('Já existe loja com o código ' . $codigo . ' (' . $dup['nome'] . '). Use outro código.');
        $installationId = (int)($body['installation_id'] ?? 0) ?: null;
        $baseNome = '';
        if ($installationId) {
            $st = $db->prepare('SELECT id, name FROM ext_installations WHERE id = ? LIMIT 1');
            $st->bind_param('i', $installationId);
            $st->execute();
            $b = $st->get_result()->fetch_assoc();
            $st->close();
            if (!$b) return $err('Base escolhida não existe mais no Painel. Recarregue e escolha outra.');
            $baseNome = (string)$b['name'];
            $outra = $one("SELECT id, nome FROM `{$p}multifiliais_filiais` WHERE installation_id = ? AND id <> ?",
                [$installationId, $id]);
            if ($outra) return $err('Esta base já está vinculada à loja ' . $outra['nome'] . '. Uma base = uma loja.');
        }
        $cor = trim((string)($body['cor'] ?? ''));
        if ($cor !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/', $cor)) $cor = '';
        $dados = [$codigo, $nome, $tipo, $installationId, $baseNome,
            mb_substr(preg_replace('/\D+/', '', (string)($body['cnpj'] ?? '')), 0, 20),
            mb_substr(trim((string)($body['cidade'] ?? '')), 0, 100),
            mb_strtoupper(mb_substr(trim((string)($body['uf'] ?? '')), 0, 2)),
            mb_substr(trim((string)($body['endereco'] ?? '')), 0, 255),
            mb_substr(trim((string)($body['responsavel'] ?? '')), 0, 120),
            mb_substr(trim((string)($body['telefone'] ?? '')), 0, 30),
            mb_substr(trim((string)($body['email'] ?? '')), 0, 160),
            $cor, isset($body['ativa']) ? (!empty($body['ativa']) ? 1 : 0) : 1,
            (int)($body['ordem'] ?? 0),
            mb_substr(trim((string)($body['observacoes'] ?? '')), 0, 500)];
        if ($id > 0) {
            if (!isset($filialPorId[$id])) return $err('Loja não encontrada. Atualize a tela.', 404);
            $exec("UPDATE `{$p}multifiliais_filiais` SET codigo=?, nome=?, tipo=?, installation_id=?,
                   base_nome=?, cnpj=?, cidade=?, uf=?, endereco=?, responsavel=?, telefone=?,
                   email=?, cor=?, ativa=?, ordem=?, observacoes=? WHERE id=?",
                array_merge($dados, [$id]));
            $historico('filial', $id, 'editada', $nome . ($baseNome !== '' ? ' · base ' . $baseNome : ' · sem base'));
        } else {
            $id = $exec("INSERT INTO `{$p}multifiliais_filiais`
                (codigo, nome, tipo, installation_id, base_nome, cnpj, cidade, uf, endereco,
                 responsavel, telefone, email, cor, ativa, ordem, observacoes, criado_por, criado_por_nome)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
                array_merge($dados, [$usuarioId ?: null, $usuarioNome]));
            $historico('filial', $id, 'criada', $nome . ' (' . $tipo . ')');
        }
        $f = $one("SELECT * FROM `{$p}multifiliais_filiais` WHERE id = ?", [$id]);
        return [200, ['filial' => multifiliaisFilialArray($f)]];
    }

    case 'multifiliais/filial_status': {
        if (!$podeGerenciar) return $err('Ativar/desativar loja exige pmMultifiliaisGerenciar. Peça a um administrador.', 403);
        $id = (int)($body['id'] ?? 0);
        if (!isset($filialPorId[$id])) return $err('Loja não encontrada. Atualize a tela.', 404);
        $ativa = !empty($body['ativa']) ? 1 : 0;
        $exec("UPDATE `{$p}multifiliais_filiais` SET ativa = ? WHERE id = ?", [$ativa, $id]);
        $historico('filial', $id, $ativa ? 'ativada' : 'desativada', (string)$filialPorId[$id]['nome']);
        return [200, ['filial' => multifiliaisFilialArray(
            $one("SELECT * FROM `{$p}multifiliais_filiais` WHERE id = ?", [$id]))]];
    }

    case 'multifiliais/estoque': {
        $filialId = (int)($query['filial_id'] ?? 0);
        $busca = trim((string)($query['busca'] ?? ''));
        $limite = max(10, min(500, (int)($query['limite'] ?? $config['limite_lista'])));
        $offset = max(0, (int)($query['offset'] ?? 0));
        $somente = ($query['somente'] ?? '') === 'zerados' ? 'zerados'
            : (($query['somente'] ?? '') === 'abaixo_minimo' ? 'abaixo' : '');
        $lojas = $filiaisVisiveis;
        if ($filialId > 0) {
            $f = $exigeFilialVisivel($filialId);
            if (isset($f[0])) return $f;
            $lojas = [$f];
        }
        // Consolida por EAN (ou descrição) somando as lojas vinculadas.
        $mapa = []; $avisos = [];
        foreach ($lojas as $f) {
            if (empty($f['ativa']) && $filialId === 0) continue;
            if (empty($f['installation_id'])) {
                $avisos[] = $f['nome'] . ': sem base vinculada, estoque não entra.';
                continue;
            }
            $c = $connDaFilial($f);
            if (!$c) { $avisos[] = $f['nome'] . ': base inacessível agora.'; continue; }
            $where = '1=1'; $params = [];
            if ($busca !== '') {
                $where .= ' AND (descricao LIKE ? OR codDeBarra LIKE ?)';
                $params[] = '%' . $busca . '%'; $params[] = '%' . $busca . '%';
            }
            if ($somente === 'zerados') $where .= ' AND estoque <= 0';
            if ($somente === 'abaixo') $where .= ' AND estoqueMinimo > 0 AND estoque <= estoqueMinimo';
            $rows = $qAll($c, "SELECT idProdutos, descricao, codDeBarra, estoque, estoqueMinimo,
                    COALESCE(precoCompra,0) AS custo, COALESCE(precoVenda,0) AS venda
                FROM produtos WHERE {$where} ORDER BY descricao LIMIT 2000", $params);
            foreach ($rows as $r) {
                $ean = trim((string)($r['codDeBarra'] ?? ''));
                $chave = $ean !== '' ? 'ean:' . $ean : 'desc:' . mb_strtolower(trim((string)$r['descricao']));
                if (!isset($mapa[$chave])) {
                    $mapa[$chave] = ['descricao' => (string)$r['descricao'], 'codigo_barras' => $ean,
                        'estoque_total' => 0, 'valor_custo' => 0.0, 'valor_venda' => 0.0, 'por_loja' => []];
                }
                $qtd = (int)$r['estoque'];
                $mapa[$chave]['estoque_total'] += $qtd;
                $mapa[$chave]['valor_custo'] = round($mapa[$chave]['valor_custo'] + $qtd * (float)$r['custo'], 2);
                $mapa[$chave]['valor_venda'] = round($mapa[$chave]['valor_venda'] + $qtd * (float)$r['venda'], 2);
                $mapa[$chave]['por_loja'][] = ['filial_id' => (int)$f['id'], 'loja' => (string)$f['nome'],
                    'cor' => multifiliaisCor($f), 'produto_id' => (int)$r['idProdutos'],
                    'estoque' => $qtd, 'estoque_minimo' => (int)($r['estoqueMinimo'] ?? 0),
                    'preco_custo' => round((float)$r['custo'], 2), 'preco_venda' => round((float)$r['venda'], 2)];
            }
        }
        $itens = array_values($mapa);
        usort($itens, fn($a, $b) => strcmp($a['descricao'], $b['descricao']));
        $total = count($itens);
        $resumo = ['produtos' => $total,
            'unidades' => array_sum(array_column($itens, 'estoque_total')),
            'valor_custo' => round(array_sum(array_column($itens, 'valor_custo')), 2),
            'valor_venda' => round(array_sum(array_column($itens, 'valor_venda')), 2)];
        return [200, ['itens' => array_slice($itens, $offset, $limite), 'total' => $total,
            'tem_mais' => $offset + $limite < $total, 'resumo' => $resumo, 'avisos' => $avisos,
            'lojas' => array_map('multifiliaisFilialArray', $lojas)]];
    }

    case 'multifiliais/faturamento': {
        [$inicio, $fim] = $periodo();
        $agrupar = ($query['agrupar'] ?? 'dia') === 'mes' ? 'mes' : 'dia';
        $lojas = []; $serieRede = [];
        foreach ($filiaisVisiveis as $f) {
            if (empty($f['ativa'])) continue;
            $m = $metricasFilial($f, $inicio, $fim);
            $serie = [];
            if (!empty($f['installation_id']) && ($c = $connDaFilial($f))) {
                $expr = $agrupar === 'mes' ? "DATE_FORMAT(dataVenda, '%Y-%m')" : 'DATE(dataVenda)';
                foreach ($qAll($c, "SELECT {$expr} AS periodo, COUNT(*) AS qtd,
                        COALESCE(SUM(valorTotal),0) AS total FROM vendas
                    WHERE dataVenda BETWEEN ? AND ? AND COALESCE(faturado,0) = 1
                      AND LOWER(COALESCE(status,'')) NOT LIKE '%cancel%'
                    GROUP BY periodo ORDER BY periodo",
                    [$inicio . ' 00:00:00', $fim . ' 23:59:59']) as $r) {
                    $serie[] = ['periodo' => (string)$r['periodo'], 'qtd' => (int)$r['qtd'],
                        'total' => round((float)$r['total'], 2)];
                    $serieRede[(string)$r['periodo']] = round(($serieRede[(string)$r['periodo']] ?? 0) + (float)$r['total'], 2);
                }
            }
            $lojas[] = array_merge(multifiliaisFilialArray($f), $m, ['serie' => $serie]);
        }
        ksort($serieRede);
        $redeFat = round(array_sum(array_column($lojas, 'faturamento')), 2);
        foreach ($lojas as &$l) {
            $l['participacao_pct'] = $redeFat > 0 ? round($l['faturamento'] / $redeFat * 100, 1) : null;
        }
        unset($l);
        usort($lojas, fn($a, $b) => $b['faturamento'] <=> $a['faturamento']);
        return [200, ['inicio' => $inicio, 'fim' => $fim, 'agrupar' => $agrupar, 'lojas' => $lojas,
            'rede' => ['faturamento' => $redeFat,
                'vendas_qtd' => array_sum(array_column($lojas, 'vendas_qtd')),
                'os_qtd' => array_sum(array_column($lojas, 'os_qtd')),
                'os_valor' => round(array_sum(array_column($lojas, 'os_valor')), 2)],
            'serie_rede' => array_map(fn($k, $v) => ['periodo' => $k, 'total' => $v],
                array_keys($serieRede), array_values($serieRede))]];
    }

    case 'multifiliais/produtos': {
        // Autocompletar p/ transferência/compra: produtos da base da
        // loja (ou da matriz, se a loja não tem base vinculada).
        $filialId = (int)($query['filial_id'] ?? 0);
        $busca = trim((string)($query['busca'] ?? ''));
        if (mb_strlen($busca) < 2) return [200, ['produtos' => []]];
        $c = $conn; $fonte = 'matriz';
        if ($filialId > 0) {
            $f = $exigeFilialVisivel($filialId);
            if (isset($f[0])) return $f;
            if (!empty($f['installation_id'])) { $c = $connDaFilial($f); $fonte = (string)$f['nome']; }
        }
        if (!$c) return $err('Base desta loja inacessível agora. Tente de novo em instantes.', 502);
        $rows = $qAll($c, "SELECT idProdutos, descricao, codDeBarra, estoque,
                COALESCE(precoCompra,0) AS custo, COALESCE(precoVenda,0) AS venda
            FROM produtos WHERE descricao LIKE ? OR codDeBarra = ?
            ORDER BY descricao LIMIT 20", ['%' . $busca . '%', $busca]);
        return [200, ['fonte' => $fonte, 'produtos' => array_map(fn($r) => [
            'id' => (int)$r['idProdutos'], 'descricao' => (string)$r['descricao'],
            'codigo_barras' => (string)($r['codDeBarra'] ?? ''), 'estoque' => (int)$r['estoque'],
            'preco_custo' => round((float)$r['custo'], 2), 'preco_venda' => round((float)$r['venda'], 2)], $rows)]];
    }

    case 'multifiliais/transferencias': {
        $status = trim((string)($query['status'] ?? ''));
        $filialId = (int)($query['filial_id'] ?? 0);
        $where = '1=1'; $params = [];
        $idsVisiveis = array_map(fn($f) => (int)$f['id'], $filiaisVisiveis);
        if (!$veTudo) {
            if (!$idsVisiveis) return [200, ['transferencias' => []]];
            $where .= ' AND (origem_id IN (' . implode(',', $idsVisiveis) . ')
                        OR destino_id IN (' . implode(',', $idsVisiveis) . '))';
        }
        if ($status !== '') { $where .= ' AND status = ?'; $params[] = $status; }
        if ($filialId > 0) { $where .= ' AND (origem_id = ? OR destino_id = ?)'; $params[] = $filialId; $params[] = $filialId; }
        $rows = $all("SELECT * FROM `{$p}multifiliais_transferencias` WHERE {$where}
            ORDER BY created_at DESC, id DESC LIMIT " . (int)$config['limite_lista'], $params);
        return [200, ['transferencias' => array_map(
            fn($t) => multifiliaisTransferenciaArray($t, $filialPorId), $rows)]];
    }

    case 'multifiliais/transferencia_detalhe': {
        $id = (int)($query['id'] ?? 0);
        $t = $one("SELECT * FROM `{$p}multifiliais_transferencias` WHERE id = ?", [$id]);
        if (!$t) return $err('Transferência não encontrada. Atualize a tela.', 404);
        foreach (['origem_id', 'destino_id'] as $k) {
            $f = $exigeFilialVisivel((int)$t[$k]);
            if (isset($f[0]) && !$veTudo) {
                // Quem vê uma ponta vê a transferência (a outra loja é só nome).
                $outra = $k === 'origem_id' ? 'destino_id' : 'origem_id';
                $f2 = $exigeFilialVisivel((int)$t[$outra]);
                if (isset($f2[0])) return $f;
                break;
            }
        }
        $itens = $all("SELECT * FROM `{$p}multifiliais_transferencia_itens` WHERE transferencia_id = ? ORDER BY id", [$id]);
        $hist = $all("SELECT evento, detalhe, usuario_nome, created_at FROM `{$p}multifiliais_historico`
            WHERE entidade = 'transferencia' AND entidade_id = ? ORDER BY created_at DESC, id DESC LIMIT 50", [$id]);
        return [200, ['transferencia' => multifiliaisTransferenciaArray($t, $filialPorId),
            'itens' => array_map('multifiliaisTransferenciaItemArray', $itens), 'historico' => $hist]];
    }

    case 'multifiliais/transferencia_criar': {
        if (!$podeTransferir && !$podeGerenciar) {
            return $err('Solicitar transferência exige pmMultifiliaisTransferir. Peça a um administrador.', 403);
        }
        $uuid = mb_substr(trim((string)($body['uuid'] ?? '')), 0, 64);
        if ($uuid !== '') {
            $existente = $one("SELECT * FROM `{$p}multifiliais_transferencias` WHERE uuid = ?", [$uuid]);
            if ($existente) {
                return [200, ['transferencia' => multifiliaisTransferenciaArray($existente, $filialPorId),
                    'ja_existia' => true]];
            }
        }
        $origemId = (int)($body['origem_id'] ?? 0);
        $destinoId = (int)($body['destino_id'] ?? 0);
        if ($origemId === $destinoId) return $err('Origem e destino são a mesma loja. Escolha lojas diferentes.');
        foreach ([$origemId, $destinoId] as $fid) {
            $f = $exigeFilialVisivel($fid);
            if (isset($f[0])) return $f;
            if (empty($f['ativa'])) return $err('A loja ' . $f['nome'] . ' está desativada e não entra em transferência.');
        }
        $itensBrutos = is_array($body['itens'] ?? null) ? $body['itens'] : [];
        $itens = [];
        foreach ($itensBrutos as $it) {
            $descricao = mb_substr(trim((string)($it['descricao'] ?? '')), 0, 190);
            $qtd = (int)($it['quantidade'] ?? $it['qtd_solicitada'] ?? 0);
            if ($descricao === '' || $qtd <= 0) continue;
            $itens[] = ['descricao' => $descricao,
                'codigo_barras' => mb_substr(trim((string)($it['codigo_barras'] ?? '')), 0, 70),
                'produto_id_origem' => (int)($it['produto_id'] ?? 0) ?: null,
                'qtd' => $qtd, 'preco_custo' => max(0, (float)($it['preco_custo'] ?? 0))];
        }
        if (!$itens) return $err('Adicione pelo menos um produto com quantidade maior que zero.');
        $status = $config['exigir_aprovacao_transferencia'] ? 'solicitada' : 'aprovada';
        $id = $exec("INSERT INTO `{$p}multifiliais_transferencias`
            (uuid, origem_id, destino_id, status, motivo, observacoes, total_itens, total_qtd,
             valor_custo, solicitado_por, solicitado_por_nome, aprovado_por, aprovado_por_nome, aprovado_em)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
            [$uuid ?: null, $origemId, $destinoId, $status,
             mb_substr(trim((string)($body['motivo'] ?? '')), 0, 255),
             mb_substr(trim((string)($body['observacoes'] ?? '')), 0, 500),
             count($itens), array_sum(array_column($itens, 'qtd')),
             round(array_sum(array_map(fn($i) => $i['qtd'] * $i['preco_custo'], $itens)), 2),
             $usuarioId ?: null, $usuarioNome,
             $status === 'aprovada' ? ($usuarioId ?: null) : null,
             $status === 'aprovada' ? $usuarioNome : '',
             $status === 'aprovada' ? date('Y-m-d H:i:s') : null]);
        $codigo = 'TRF-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT);
        $exec("UPDATE `{$p}multifiliais_transferencias` SET codigo = ? WHERE id = ?", [$codigo, $id]);
        foreach ($itens as $i) {
            $exec("INSERT INTO `{$p}multifiliais_transferencia_itens`
                (transferencia_id, descricao, codigo_barras, produto_id_origem, qtd_solicitada,
                 qtd_aprovada, preco_custo) VALUES (?,?,?,?,?,?,?)",
                [$id, $i['descricao'], $i['codigo_barras'], $i['produto_id_origem'], $i['qtd'],
                 $status === 'aprovada' ? $i['qtd'] : null, $i['preco_custo']]);
        }
        $historico('transferencia', $id, 'solicitada',
            $codigo . ': ' . $filialPorId[$origemId]['nome'] . ' → ' . $filialPorId[$destinoId]['nome']
            . ' · ' . count($itens) . ' item(ns)');
        $t = $one("SELECT * FROM `{$p}multifiliais_transferencias` WHERE id = ?", [$id]);
        return [200, ['transferencia' => multifiliaisTransferenciaArray($t, $filialPorId), 'ja_existia' => false]];
    }

    case 'multifiliais/transferencia_acao': {
        $id = (int)($body['id'] ?? 0);
        $acao = trim((string)($body['acao'] ?? ''));
        $t = $one("SELECT * FROM `{$p}multifiliais_transferencias` WHERE id = ?", [$id]);
        if (!$t) return $err('Transferência não encontrada. Atualize a tela.', 404);
        $origem = $filialPorId[(int)$t['origem_id']] ?? null;
        $destino = $filialPorId[(int)$t['destino_id']] ?? null;
        if (!$origem || !$destino) return $err('Loja da transferência não existe mais.', 404);
        if (!$veTudo && !$visivel($origem) && !$visivel($destino)) {
            return $err('Você não tem acesso às lojas desta transferência.', 403);
        }
        $itens = $all("SELECT * FROM `{$p}multifiliais_transferencia_itens` WHERE transferencia_id = ? ORDER BY id", [$id]);
        $qtdsBody = [];
        foreach ((array)($body['itens'] ?? []) as $it) {
            if (isset($it['id'])) $qtdsBody[(int)$it['id']] = $it;
        }
        $avisos = [];
        $status = (string)$t['status'];

        if ($acao === 'aprovar' || $acao === 'recusar') {
            if (!$podeAprovar && !$podeGerenciar) return $err('Aprovar/recusar exige pmMultifiliaisAprovar. Peça a um administrador.', 403);
            if ($status !== 'solicitada') return $err('Só transferência solicitada pode ser aprovada/recusada (esta está "' . $status . '"). Atualize a tela.');
            if ($acao === 'recusar') {
                $motivo = mb_substr(trim((string)($body['motivo'] ?? '')), 0, 500);
                $exec("UPDATE `{$p}multifiliais_transferencias` SET status='recusada', recusa_motivo=?,
                       aprovado_por=?, aprovado_por_nome=?, aprovado_em=NOW() WHERE id=?",
                    [$motivo, $usuarioId ?: null, $usuarioNome, $id]);
                $historico('transferencia', $id, 'recusada', $motivo);
            } else {
                foreach ($itens as $i) {
                    $qtd = isset($qtdsBody[(int)$i['id']]['qtd_aprovada'])
                        ? max(0, (int)$qtdsBody[(int)$i['id']]['qtd_aprovada']) : (int)$i['qtd_solicitada'];
                    $exec("UPDATE `{$p}multifiliais_transferencia_itens` SET qtd_aprovada = ? WHERE id = ?",
                        [$qtd, (int)$i['id']]);
                }
                $exec("UPDATE `{$p}multifiliais_transferencias` SET status='aprovada',
                       aprovado_por=?, aprovado_por_nome=?, aprovado_em=NOW() WHERE id=?",
                    [$usuarioId ?: null, $usuarioNome, $id]);
                $historico('transferencia', $id, 'aprovada', (string)$t['codigo']);
            }
        } elseif ($acao === 'cancelar') {
            if (!$podeTransferir && !$podeGerenciar) return $err('Cancelar exige pmMultifiliaisTransferir. Peça a um administrador.', 403);
            if (!in_array($status, ['solicitada', 'aprovada'], true)) {
                return $err('Só dá para cancelar antes do envio (esta está "' . $status . '"). Depois de enviada, receba e faça uma transferência de volta se precisar.');
            }
            $exec("UPDATE `{$p}multifiliais_transferencias` SET status='cancelada',
                   cancelado_por=?, cancelado_por_nome=?, cancelado_em=NOW() WHERE id=?",
                [$usuarioId ?: null, $usuarioNome, $id]);
            $historico('transferencia', $id, 'cancelada', (string)$t['codigo']);
        } elseif ($acao === 'enviar') {
            if (!$podeTransferir && !$podeGerenciar) return $err('Enviar exige pmMultifiliaisTransferir. Peça a um administrador.', 403);
            if (!in_array($status, ['aprovada', 'enviada'], true)) {
                return $err('Só transferência aprovada pode ser enviada (esta está "' . $status . '").');
            }
            // Baixa do estoque da origem, item a item, retomável.
            $instOrigem = $instalacaoDaFilial($origem);
            $connOrigem = $connDaFilial($origem);
            $pendentes = 0;
            foreach ($itens as $i) {
                $qtdEnv = isset($qtdsBody[(int)$i['id']]['qtd_enviada'])
                    ? max(0, (int)$qtdsBody[(int)$i['id']]['qtd_enviada'])
                    : (int)($i['qtd_aprovada'] ?? $i['qtd_solicitada']);
                if (!empty($i['estoque_baixado'])) continue;
                if ($qtdEnv <= 0) {
                    $exec("UPDATE `{$p}multifiliais_transferencia_itens` SET qtd_enviada=0, estoque_baixado=1, erro='' WHERE id=?",
                        [(int)$i['id']]);
                    continue;
                }
                $erroItem = '';
                if (!$config['baixar_estoque_transferencia']) {
                    $avisos[] = 'Baixa de estoque desligada nas configurações: envio só registrado.';
                } elseif (!$instOrigem || !$connOrigem) {
                    $avisos[] = $origem['nome'] . ' sem base vinculada: envio registrado sem baixar estoque.';
                } else {
                    $prod = multifiliaisAcharProduto($connOrigem, (string)$i['codigo_barras'],
                        (string)$i['descricao'], (int)($i['produto_id_origem'] ?? 0));
                    if (!$prod) {
                        $erroItem = 'Produto não encontrado na base de ' . $origem['nome'] . ' (EAN/descrição). Cadastre ou ajuste e envie de novo.';
                    } elseif ((int)$prod['estoque'] < $qtdEnv) {
                        $erroItem = 'Estoque de ' . $origem['nome'] . ' insuficiente: tem ' . (int)$prod['estoque']
                            . ', enviaria ' . $qtdEnv . '. Ajuste a quantidade enviada.';
                    } else {
                        $r = multifiliaisMoverEstoque($db, $cfg, $instOrigem, (int)$prod['idProdutos'], -$qtdEnv);
                        if (empty($r['ok'])) $erroItem = 'Base de ' . $origem['nome'] . ' recusou a baixa: ' . $r['erro'];
                        else $exec("UPDATE `{$p}multifiliais_transferencia_itens` SET produto_id_origem=? WHERE id=?",
                            [(int)$prod['idProdutos'], (int)$i['id']]);
                    }
                }
                if ($erroItem !== '') {
                    $pendentes++;
                    $exec("UPDATE `{$p}multifiliais_transferencia_itens` SET erro=? WHERE id=?",
                        [mb_substr($erroItem, 0, 500), (int)$i['id']]);
                    $avisos[] = $i['descricao'] . ': ' . $erroItem;
                } else {
                    $exec("UPDATE `{$p}multifiliais_transferencia_itens`
                           SET qtd_enviada=?, estoque_baixado=1, erro='' WHERE id=?",
                        [$qtdEnv, (int)$i['id']]);
                }
            }
            $exec("UPDATE `{$p}multifiliais_transferencias` SET status='enviada',
                   enviado_por=?, enviado_por_nome=?, enviado_em=NOW() WHERE id=?",
                [$usuarioId ?: null, $usuarioNome, $id]);
            $historico('transferencia', $id, 'enviada',
                (string)$t['codigo'] . ($pendentes ? ' · ' . $pendentes . ' item(ns) pendente(s) de baixa' : ''));
            if ($pendentes) $avisos[] = 'Envio parcial: corrija os itens acima e clique em Enviar de novo (não duplica os já baixados).';
        } elseif ($acao === 'receber') {
            if (!$podeTransferir && !$podeGerenciar) return $err('Receber exige pmMultifiliaisTransferir. Peça a um administrador.', 403);
            if (!in_array($status, ['enviada', 'recebida_divergencia'], true)) {
                return $err('Só transferência enviada pode ser recebida (esta está "' . $status . '").');
            }
            $naoBaixados = array_filter($itens, fn($i) => empty($i['estoque_baixado']));
            if ($naoBaixados && $config['baixar_estoque_transferencia'] && !empty($origem['installation_id'])) {
                return $err('Ainda há item sem baixa na origem. Complete o envio antes de receber.');
            }
            $instDestino = $instalacaoDaFilial($destino);
            $connDestino = $connDaFilial($destino);
            $divergiu = false; $pendentes = 0;
            foreach ($itens as $i) {
                $enviada = (int)($i['qtd_enviada'] ?? $i['qtd_aprovada'] ?? $i['qtd_solicitada']);
                $recebida = isset($qtdsBody[(int)$i['id']]['qtd_recebida'])
                    ? max(0, (int)$qtdsBody[(int)$i['id']]['qtd_recebida']) : $enviada;
                if ($recebida !== $enviada) $divergiu = true;
                if (!empty($i['estoque_creditado'])) continue;
                if (!$config['permitir_divergencia_recebimento'] && $recebida !== $enviada) {
                    return $err('Recebimento divergente está bloqueado nas configurações: "' . $i['descricao']
                        . '" enviou ' . $enviada . ' e receberia ' . $recebida . '. Confira a mercadoria ou peça ao admin para liberar divergência.');
                }
                $erroItem = '';
                if ($recebida > 0 && $config['baixar_estoque_transferencia'] && $instDestino && $connDestino) {
                    $prod = multifiliaisAcharProduto($connDestino, (string)$i['codigo_barras'],
                        (string)$i['descricao'], (int)($i['produto_id_destino'] ?? 0));
                    if (!$prod) {
                        // Cadastra na base do destino p/ não travar a rede.
                        $criado = multifiliaisCriarProduto($db, $cfg, $instDestino, [
                            'descricao' => (string)$i['descricao'], 'codigo_barras' => (string)$i['codigo_barras'],
                            'preco_custo' => (float)$i['preco_custo'], 'preco_venda' => 0]);
                        if (empty($criado['ok'])) $erroItem = 'Produto não existe em ' . $destino['nome']
                            . ' e o cadastro foi recusado: ' . $criado['erro'];
                        else $prod = ['idProdutos' => $criado['id']];
                    }
                    if ($erroItem === '' && $prod) {
                        $r = multifiliaisMoverEstoque($db, $cfg, $instDestino, (int)$prod['idProdutos'], $recebida);
                        if (empty($r['ok'])) $erroItem = 'Base de ' . $destino['nome'] . ' recusou a entrada: ' . $r['erro'];
                        else $exec("UPDATE `{$p}multifiliais_transferencia_itens` SET produto_id_destino=? WHERE id=?",
                            [(int)$prod['idProdutos'], (int)$i['id']]);
                    }
                } elseif ($recebida > 0 && (!$instDestino || !$connDestino)) {
                    $avisos[] = $destino['nome'] . ' sem base vinculada: recebimento registrado sem creditar estoque.';
                }
                if ($erroItem !== '') {
                    $pendentes++;
                    $exec("UPDATE `{$p}multifiliais_transferencia_itens` SET erro=? WHERE id=?",
                        [mb_substr($erroItem, 0, 500), (int)$i['id']]);
                    $avisos[] = $i['descricao'] . ': ' . $erroItem;
                } else {
                    $exec("UPDATE `{$p}multifiliais_transferencia_itens`
                           SET qtd_recebida=?, estoque_creditado=1, erro='' WHERE id=?",
                        [$recebida, (int)$i['id']]);
                }
            }
            if ($pendentes) {
                $avisos[] = 'Recebimento parcial: corrija os itens acima e clique em Receber de novo (não duplica os já creditados).';
                $t2 = $one("SELECT * FROM `{$p}multifiliais_transferencias` WHERE id = ?", [$id]);
                return [200, ['transferencia' => multifiliaisTransferenciaArray($t2, $filialPorId), 'avisos' => $avisos]];
            }
            $novoStatus = $divergiu ? 'recebida_divergencia' : 'recebida';
            $exec("UPDATE `{$p}multifiliais_transferencias` SET status=?, divergencia_obs=?,
                   recebido_por=?, recebido_por_nome=?, recebido_em=NOW() WHERE id=?",
                [$novoStatus, mb_substr(trim((string)($body['divergencia_obs'] ?? '')), 0, 500),
                 $usuarioId ?: null, $usuarioNome, $id]);
            $historico('transferencia', $id, $novoStatus, (string)$t['codigo']
                . ($divergiu ? ' · com divergência' : ''));
        } else {
            return $err('Ação desconhecida. Atualize a tela.');
        }
        $t2 = $one("SELECT * FROM `{$p}multifiliais_transferencias` WHERE id = ?", [$id]);
        $itens2 = $all("SELECT * FROM `{$p}multifiliais_transferencia_itens` WHERE transferencia_id = ? ORDER BY id", [$id]);
        return [200, ['transferencia' => multifiliaisTransferenciaArray($t2, $filialPorId),
            'itens' => array_map('multifiliaisTransferenciaItemArray', $itens2),
            'avisos' => array_values(array_unique($avisos))]];
    }

    case 'multifiliais/compras': {
        $status = trim((string)($query['status'] ?? ''));
        $filialId = (int)($query['filial_id'] ?? 0);
        $where = '1=1'; $params = [];
        $idsVisiveis = array_map(fn($f) => (int)$f['id'], $filiaisVisiveis);
        if (!$veTudo) {
            if (!$idsVisiveis) return [200, ['compras' => []]];
            $where .= ' AND filial_id IN (' . implode(',', $idsVisiveis) . ')';
        }
        if ($status !== '') { $where .= ' AND status = ?'; $params[] = $status; }
        if ($filialId > 0) { $where .= ' AND filial_id = ?'; $params[] = $filialId; }
        $rows = $all("SELECT * FROM `{$p}multifiliais_compras` WHERE {$where}
            ORDER BY created_at DESC, id DESC LIMIT " . (int)$config['limite_lista'], $params);
        return [200, ['compras' => array_map(fn($c) => multifiliaisCompraArray($c, $filialPorId), $rows)]];
    }

    case 'multifiliais/compra_detalhe': {
        $id = (int)($query['id'] ?? 0);
        $c = $one("SELECT * FROM `{$p}multifiliais_compras` WHERE id = ?", [$id]);
        if (!$c) return $err('Pedido de compra não encontrado. Atualize a tela.', 404);
        $f = $exigeFilialVisivel((int)$c['filial_id']);
        if (isset($f[0])) return $f;
        $itens = $all("SELECT * FROM `{$p}multifiliais_compra_itens` WHERE compra_id = ? ORDER BY id", [$id]);
        $hist = $all("SELECT evento, detalhe, usuario_nome, created_at FROM `{$p}multifiliais_historico`
            WHERE entidade = 'compra' AND entidade_id = ? ORDER BY created_at DESC, id DESC LIMIT 50", [$id]);
        return [200, ['compra' => multifiliaisCompraArray($c, $filialPorId),
            'itens' => array_map('multifiliaisCompraItemArray', $itens), 'historico' => $hist]];
    }

    case 'multifiliais/compra_criar': {
        if (!$podeComprar && !$podeGerenciar && !$podeTransferir) {
            return $err('Pedir compra centralizada exige pmMultifiliaisComprar. Peça a um administrador.', 403);
        }
        $uuid = mb_substr(trim((string)($body['uuid'] ?? '')), 0, 64);
        if ($uuid !== '') {
            $existente = $one("SELECT * FROM `{$p}multifiliais_compras` WHERE uuid = ?", [$uuid]);
            if ($existente) return [200, ['compra' => multifiliaisCompraArray($existente, $filialPorId), 'ja_existia' => true]];
        }
        $filialId = (int)($body['filial_id'] ?? 0);
        $f = $exigeFilialVisivel($filialId);
        if (isset($f[0])) return $f;
        if (empty($f['ativa'])) return $err('A loja ' . $f['nome'] . ' está desativada.');
        $itens = [];
        foreach ((array)($body['itens'] ?? []) as $it) {
            $descricao = mb_substr(trim((string)($it['descricao'] ?? '')), 0, 190);
            $qtd = (int)($it['quantidade'] ?? $it['qtd_pedida'] ?? 0);
            if ($descricao === '' || $qtd <= 0) continue;
            $itens[] = ['descricao' => $descricao,
                'codigo_barras' => mb_substr(trim((string)($it['codigo_barras'] ?? '')), 0, 70),
                'produto_id_filial' => (int)($it['produto_id'] ?? 0) ?: null, 'qtd' => $qtd,
                'custo_estimado' => max(0, (float)($it['custo_estimado'] ?? $it['preco_custo'] ?? 0)),
                'preco_venda' => max(0, (float)($it['preco_venda'] ?? 0))];
        }
        if (!$itens) return $err('Adicione pelo menos um produto com quantidade maior que zero.');
        $status = $config['exigir_aprovacao_compra'] ? 'solicitada' : 'aprovada';
        $previsao = $dataValida($body['previsao'] ?? null);
        $id = $exec("INSERT INTO `{$p}multifiliais_compras`
            (uuid, filial_id, status, fornecedor, previsao, observacoes, total_estimado,
             solicitado_por, solicitado_por_nome, aprovado_por, aprovado_por_nome, aprovado_em)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?)",
            [$uuid ?: null, $filialId, $status,
             mb_substr(trim((string)($body['fornecedor'] ?? '')), 0, 160), $previsao,
             mb_substr(trim((string)($body['observacoes'] ?? '')), 0, 500),
             round(array_sum(array_map(fn($i) => $i['qtd'] * $i['custo_estimado'], $itens)), 2),
             $usuarioId ?: null, $usuarioNome,
             $status === 'aprovada' ? ($usuarioId ?: null) : null,
             $status === 'aprovada' ? $usuarioNome : '',
             $status === 'aprovada' ? date('Y-m-d H:i:s') : null]);
        $codigo = 'CMP-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT);
        $exec("UPDATE `{$p}multifiliais_compras` SET codigo = ? WHERE id = ?", [$codigo, $id]);
        foreach ($itens as $i) {
            $exec("INSERT INTO `{$p}multifiliais_compra_itens`
                (compra_id, descricao, codigo_barras, produto_id_filial, qtd_pedida, qtd_aprovada,
                 custo_estimado, preco_venda) VALUES (?,?,?,?,?,?,?,?)",
                [$id, $i['descricao'], $i['codigo_barras'], $i['produto_id_filial'], $i['qtd'],
                 $status === 'aprovada' ? $i['qtd'] : null, $i['custo_estimado'], $i['preco_venda']]);
        }
        $historico('compra', $id, 'solicitada', $codigo . ': ' . $f['nome'] . ' · ' . count($itens) . ' item(ns)');
        return [200, ['compra' => multifiliaisCompraArray(
            $one("SELECT * FROM `{$p}multifiliais_compras` WHERE id = ?", [$id]), $filialPorId),
            'ja_existia' => false]];
    }

    case 'multifiliais/compra_acao': {
        $id = (int)($body['id'] ?? 0);
        $acao = trim((string)($body['acao'] ?? ''));
        $c = $one("SELECT * FROM `{$p}multifiliais_compras` WHERE id = ?", [$id]);
        if (!$c) return $err('Pedido de compra não encontrado. Atualize a tela.', 404);
        $filial = $filialPorId[(int)$c['filial_id']] ?? null;
        if (!$filial) return $err('Loja do pedido não existe mais.', 404);
        if (!$veTudo && !$visivel($filial)) return $err('Você não tem acesso à loja deste pedido.', 403);
        $itens = $all("SELECT * FROM `{$p}multifiliais_compra_itens` WHERE compra_id = ? ORDER BY id", [$id]);
        $qtdsBody = [];
        foreach ((array)($body['itens'] ?? []) as $it) {
            if (isset($it['id'])) $qtdsBody[(int)$it['id']] = $it;
        }
        $avisos = []; $status = (string)$c['status'];

        if ($acao === 'aprovar' || $acao === 'recusar') {
            if (!$podeAprovar && !$podeGerenciar) return $err('Aprovar/recusar compra exige pmMultifiliaisAprovar. Peça a um administrador.', 403);
            if ($status !== 'solicitada') return $err('Só pedido solicitado pode ser aprovado/recusado (este está "' . $status . '").');
            if ($acao === 'recusar') {
                $motivo = mb_substr(trim((string)($body['motivo'] ?? '')), 0, 500);
                $exec("UPDATE `{$p}multifiliais_compras` SET status='recusada', recusa_motivo=?,
                       aprovado_por=?, aprovado_por_nome=?, aprovado_em=NOW() WHERE id=?",
                    [$motivo, $usuarioId ?: null, $usuarioNome, $id]);
                $historico('compra', $id, 'recusada', $motivo);
            } else {
                foreach ($itens as $i) {
                    $qtd = isset($qtdsBody[(int)$i['id']]['qtd_aprovada'])
                        ? max(0, (int)$qtdsBody[(int)$i['id']]['qtd_aprovada']) : (int)$i['qtd_pedida'];
                    $exec("UPDATE `{$p}multifiliais_compra_itens` SET qtd_aprovada = ? WHERE id = ?",
                        [$qtd, (int)$i['id']]);
                }
                $exec("UPDATE `{$p}multifiliais_compras` SET status='aprovada',
                       aprovado_por=?, aprovado_por_nome=?, aprovado_em=NOW() WHERE id=?",
                    [$usuarioId ?: null, $usuarioNome, $id]);
                $historico('compra', $id, 'aprovada', (string)$c['codigo']);
            }
        } elseif ($acao === 'comprada') {
            if (!$podeComprar && !$podeGerenciar) return $err('Marcar comprada exige pmMultifiliaisComprar. Peça a um administrador.', 403);
            if ($status !== 'aprovada') return $err('Só pedido aprovado pode ser marcado como comprado (este está "' . $status . '").');
            $total = 0.0;
            foreach ($itens as $i) {
                $custoReal = isset($qtdsBody[(int)$i['id']]['custo_real'])
                    ? max(0, (float)$qtdsBody[(int)$i['id']]['custo_real']) : (float)$i['custo_estimado'];
                $exec("UPDATE `{$p}multifiliais_compra_itens` SET custo_real = ? WHERE id = ?",
                    [$custoReal, (int)$i['id']]);
                $total += (int)($i['qtd_aprovada'] ?? $i['qtd_pedida']) * $custoReal;
            }
            $fornecedor = mb_substr(trim((string)($body['fornecedor'] ?? $c['fornecedor'])), 0, 160);
            $exec("UPDATE `{$p}multifiliais_compras` SET status='comprada', fornecedor=?,
                   total_comprado=?, comprado_por=?, comprado_por_nome=?, comprado_em=NOW() WHERE id=?",
                [$fornecedor, round($total, 2), $usuarioId ?: null, $usuarioNome, $id]);
            $historico('compra', $id, 'comprada', (string)$c['codigo'] . ' · ' . $fornecedor);
        } elseif ($acao === 'distribuir') {
            if (!$podeComprar && !$podeGerenciar) return $err('Distribuir exige pmMultifiliaisComprar. Peça a um administrador.', 403);
            if (!in_array($status, ['comprada', 'distribuida'], true)) {
                return $err('Só compra comprada pode ser distribuída à loja (esta está "' . $status . '").');
            }
            $instFilial = $instalacaoDaFilial($filial);
            $connFilial = $connDaFilial($filial);
            $pendentes = 0;
            foreach ($itens as $i) {
                $qtdDist = isset($qtdsBody[(int)$i['id']]['qtd_distribuida'])
                    ? max(0, (int)$qtdsBody[(int)$i['id']]['qtd_distribuida'])
                    : (int)($i['qtd_aprovada'] ?? $i['qtd_pedida']);
                if (!empty($i['estoque_distribuido'])) continue;
                $erroItem = '';
                if ($qtdDist > 0 && $instFilial && $connFilial) {
                    $prod = multifiliaisAcharProduto($connFilial, (string)$i['codigo_barras'],
                        (string)$i['descricao'], (int)($i['produto_id_filial'] ?? 0));
                    if (!$prod) {
                        $criado = multifiliaisCriarProduto($db, $cfg, $instFilial, [
                            'descricao' => (string)$i['descricao'], 'codigo_barras' => (string)$i['codigo_barras'],
                            'preco_custo' => (float)($i['custo_real'] ?? $i['custo_estimado']),
                            'preco_venda' => (float)$i['preco_venda']]);
                        if (empty($criado['ok'])) $erroItem = 'Cadastro do produto em ' . $filial['nome']
                            . ' recusado: ' . $criado['erro'];
                        else $prod = ['idProdutos' => $criado['id']];
                    }
                    if ($erroItem === '' && $prod) {
                        $r = multifiliaisMoverEstoque($db, $cfg, $instFilial, (int)$prod['idProdutos'], $qtdDist);
                        if (empty($r['ok'])) $erroItem = 'Base de ' . $filial['nome'] . ' recusou a entrada: ' . $r['erro'];
                        else $exec("UPDATE `{$p}multifiliais_compra_itens` SET produto_id_filial=? WHERE id=?",
                            [(int)$prod['idProdutos'], (int)$i['id']]);
                    }
                } elseif ($qtdDist > 0) {
                    $avisos[] = $filial['nome'] . ' sem base vinculada: distribuição registrada sem creditar estoque.';
                }
                if ($erroItem !== '') {
                    $pendentes++;
                    $exec("UPDATE `{$p}multifiliais_compra_itens` SET erro=? WHERE id=?",
                        [mb_substr($erroItem, 0, 500), (int)$i['id']]);
                    $avisos[] = $i['descricao'] . ': ' . $erroItem;
                } else {
                    $exec("UPDATE `{$p}multifiliais_compra_itens`
                           SET qtd_distribuida=?, estoque_distribuido=1, erro='' WHERE id=?",
                        [$qtdDist, (int)$i['id']]);
                }
            }
            if ($pendentes) {
                $avisos[] = 'Distribuição parcial: corrija os itens acima e clique em Distribuir de novo (não duplica os já creditados).';
            } else {
                $exec("UPDATE `{$p}multifiliais_compras` SET status='distribuida',
                       distribuido_por=?, distribuido_por_nome=?, distribuido_em=NOW() WHERE id=?",
                    [$usuarioId ?: null, $usuarioNome, $id]);
                $historico('compra', $id, 'distribuida', (string)$c['codigo'] . ' → ' . $filial['nome']);
            }
        } elseif ($acao === 'cancelar') {
            if (!$podeComprar && !$podeGerenciar) return $err('Cancelar exige pmMultifiliaisComprar. Peça a um administrador.', 403);
            if (!in_array($status, ['solicitada', 'aprovada'], true)) {
                return $err('Só dá para cancelar antes de comprar (este está "' . $status . '").');
            }
            $exec("UPDATE `{$p}multifiliais_compras` SET status='cancelada',
                   cancelado_por=?, cancelado_por_nome=?, cancelado_em=NOW() WHERE id=?",
                [$usuarioId ?: null, $usuarioNome, $id]);
            $historico('compra', $id, 'cancelada', (string)$c['codigo']);
        } else {
            return $err('Ação desconhecida. Atualize a tela.');
        }
        $c2 = $one("SELECT * FROM `{$p}multifiliais_compras` WHERE id = ?", [$id]);
        $itens2 = $all("SELECT * FROM `{$p}multifiliais_compra_itens` WHERE compra_id = ? ORDER BY id", [$id]);
        return [200, ['compra' => multifiliaisCompraArray($c2, $filialPorId),
            'itens' => array_map('multifiliaisCompraItemArray', $itens2),
            'avisos' => array_values(array_unique($avisos))]];
    }

    case 'multifiliais/metas': {
        $competencia = $competenciaValida($query['competencia'] ?? null) ?: date('Y-m');
        $inicio = $competencia . '-01';
        $fim = date('Y-m-t', strtotime($inicio));
        $metasRows = $all("SELECT * FROM `{$p}multifiliais_metas` WHERE competencia = ?", [$competencia]);
        $metas = [];
        foreach ($metasRows as $m) $metas[(int)$m['filial_id']][(string)$m['tipo']] = $m;
        $lojas = [];
        foreach ($filiaisVisiveis as $f) {
            if (empty($f['ativa'])) continue;
            $m = $metricasFilial($f, $inicio, $fim);
            $realizado = ['faturamento' => $m['faturamento'], 'vendas' => (float)$m['vendas_qtd'],
                'os' => (float)$m['os_qtd'], 'ticket' => $m['ticket_medio']];
            $linhas = [];
            foreach (['faturamento', 'vendas', 'os', 'ticket'] as $tipo) {
                $meta = isset($metas[(int)$f['id']][$tipo]) ? (float)$metas[(int)$f['id']][$tipo]['valor_meta'] : null;
                if ($meta === null && $tipo === 'faturamento' && $config['meta_padrao_mensal'] > 0) {
                    $meta = $config['meta_padrao_mensal'];
                }
                $linhas[] = ['tipo' => $tipo, 'meta' => $meta, 'realizado' => $realizado[$tipo],
                    'pct' => $meta ? round($realizado[$tipo] / $meta * 100, 1) : null,
                    'falta' => $meta !== null ? round(max(0, $meta - $realizado[$tipo]), 2) : null];
            }
            // Projeção simples pelo ritmo do mês (só competência atual).
            $projecao = null;
            if ($competencia === date('Y-m')) {
                $dia = (int)date('j'); $diasMes = (int)date('t');
                $projecao = $dia > 0 ? round($m['faturamento'] / $dia * $diasMes, 2) : null;
            }
            $lojas[] = array_merge(multifiliaisFilialArray($f), [
                'vinculada' => $m['vinculada'], 'acessivel' => $m['acessivel'],
                'metas' => $linhas, 'projecao_faturamento' => $projecao]);
        }
        return [200, ['competencia' => $competencia, 'lojas' => $lojas,
            'dia_fechamento' => $config['dia_fechamento']]];
    }

    case 'multifiliais/meta_salvar': {
        if (!$podeGerenciar) return $err('Definir meta exige pmMultifiliaisGerenciar. Peça a um administrador.', 403);
        $filialId = (int)($body['filial_id'] ?? 0);
        $f = $exigeFilialVisivel($filialId);
        if (isset($f[0])) return $f;
        $competencia = $competenciaValida($body['competencia'] ?? null);
        if (!$competencia) return $err('Informe a competência no formato mês/ano.');
        $tipo = in_array(($body['tipo'] ?? ''), ['faturamento', 'vendas', 'os', 'ticket'], true)
            ? (string)$body['tipo'] : 'faturamento';
        $valor = max(0, (float)($body['valor_meta'] ?? 0));
        $exec("INSERT INTO `{$p}multifiliais_metas`
            (filial_id, competencia, tipo, valor_meta, observacoes, definido_por, definido_por_nome)
            VALUES (?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE valor_meta=VALUES(valor_meta), observacoes=VALUES(observacoes),
                definido_por=VALUES(definido_por), definido_por_nome=VALUES(definido_por_nome)",
            [$filialId, $competencia, $tipo, $valor,
             mb_substr(trim((string)($body['observacoes'] ?? '')), 0, 255),
             $usuarioId ?: null, $usuarioNome]);
        $historico('meta', $filialId, 'definida', $f['nome'] . ' · ' . $competencia . ' · ' . $tipo . ' · ' . $valor);
        return [200, ['ok' => true]];
    }

    case 'multifiliais/meta_excluir': {
        if (!$podeGerenciar) return $err('Excluir meta exige pmMultifiliaisGerenciar. Peça a um administrador.', 403);
        $filialId = (int)($body['filial_id'] ?? 0);
        $competencia = $competenciaValida($body['competencia'] ?? null);
        $tipo = in_array(($body['tipo'] ?? ''), ['faturamento', 'vendas', 'os', 'ticket'], true)
            ? (string)$body['tipo'] : 'faturamento';
        if (!$competencia) return $err('Informe a competência.');
        $exec("DELETE FROM `{$p}multifiliais_metas` WHERE filial_id=? AND competencia=? AND tipo=?",
            [$filialId, $competencia, $tipo]);
        $historico('meta', $filialId, 'excluida', $competencia . ' · ' . $tipo);
        return [200, ['ok' => true]];
    }

    case 'multifiliais/fechamentos': {
        $competencia = $competenciaValida($query['competencia'] ?? null) ?: date('Y-m', strtotime('-1 month'));
        $rows = $all("SELECT * FROM `{$p}multifiliais_fechamentos` WHERE competencia = ? ORDER BY filial_id", [$competencia]);
        $porFilial = [];
        foreach ($rows as $r) $porFilial[$r['filial_id'] === null ? 0 : (int)$r['filial_id']] = $r;
        $inicio = $competencia . '-01'; $fim = date('Y-m-t', strtotime($inicio));
        $lojas = []; $redeAtual = ['faturamento' => 0.0, 'vendas_qtd' => 0, 'os_qtd' => 0, 'os_valor' => 0.0];
        foreach ($filiaisVisiveis as $f) {
            if (empty($f['ativa'])) continue;
            $m = $metricasFilial($f, $inicio, $fim);
            foreach (array_keys($redeAtual) as $k) $redeAtual[$k] += $m[$k];
            $fech = $porFilial[(int)$f['id']] ?? null;
            $lojas[] = array_merge(multifiliaisFilialArray($f), [
                'atual' => ['faturamento' => $m['faturamento'], 'vendas_qtd' => $m['vendas_qtd'],
                    'os_qtd' => $m['os_qtd'], 'os_valor' => $m['os_valor'],
                    'ticket_medio' => $m['ticket_medio'], 'vinculada' => $m['vinculada'],
                    'acessivel' => $m['acessivel']],
                'fechamento' => $fech ? multifiliaisFechamentoArray($fech) : null]);
        }
        $redeAtual['faturamento'] = round($redeAtual['faturamento'], 2);
        $redeAtual['os_valor'] = round($redeAtual['os_valor'], 2);
        $fechRede = $porFilial[0] ?? null;
        // Pendências que travam/avisam o fechamento da competência.
        $pendTransf = $one("SELECT COUNT(*) AS n FROM `{$p}multifiliais_transferencias`
            WHERE status IN ('solicitada','aprovada','enviada','recebida_divergencia')
              AND DATE_FORMAT(created_at, '%Y-%m') <= ?", [$competencia]);
        $pendCompra = $one("SELECT COUNT(*) AS n FROM `{$p}multifiliais_compras`
            WHERE status IN ('solicitada','aprovada','comprada')
              AND DATE_FORMAT(created_at, '%Y-%m') <= ?", [$competencia]);
        return [200, ['competencia' => $competencia, 'lojas' => $lojas,
            'rede' => ['atual' => $redeAtual,
                'fechamento' => $fechRede ? multifiliaisFechamentoArray($fechRede) : null],
            'pendencias' => ['transferencias_abertas' => (int)($pendTransf['n'] ?? 0),
                'compras_abertas' => (int)($pendCompra['n'] ?? 0)],
            'dia_fechamento' => $config['dia_fechamento']]];
    }

    case 'multifiliais/fechamento_fechar': {
        if (!$podeGerenciar) return $err('Fechar o mês exige pmMultifiliaisGerenciar. Peça a um administrador.', 403);
        $competencia = $competenciaValida($body['competencia'] ?? null);
        if (!$competencia) return $err('Informe a competência do fechamento.');
        if ($competencia >= date('Y-m') && empty($body['confirmar_mes_atual'])) {
            return $err('Esta competência ainda não terminou. Feche depois do fim do mês ou confirme fechar mesmo assim.',
                422, ['confirmar_mes_atual' => true]);
        }
        $filialId = (int)($body['filial_id'] ?? 0); // 0 = rede inteira
        $inicio = $competencia . '-01'; $fim = date('Y-m-t', strtotime($inicio));
        $snapshotLojas = [];
        $alvo = $filiaisVisiveis;
        if ($filialId > 0) {
            $f = $exigeFilialVisivel($filialId);
            if (isset($f[0])) return $f;
            $alvo = [$f];
        }
        $tot = ['faturamento' => 0.0, 'vendas_qtd' => 0, 'os_qtd' => 0, 'os_valor' => 0.0,
            'estoque_unidades' => 0, 'estoque_valor_custo' => 0.0];
        foreach ($alvo as $f) {
            if (empty($f['ativa'])) continue;
            $m = $metricasFilial($f, $inicio, $fim);
            $snapshotLojas[] = ['filial_id' => (int)$f['id'], 'nome' => (string)$f['nome'],
                'faturamento' => $m['faturamento'], 'vendas_qtd' => $m['vendas_qtd'],
                'ticket_medio' => $m['ticket_medio'], 'os_qtd' => $m['os_qtd'],
                'os_valor' => $m['os_valor'], 'estoque_unidades' => $m['estoque_unidades'],
                'estoque_valor_custo' => $m['estoque_valor_custo'],
                'vinculada' => $m['vinculada'], 'acessivel' => $m['acessivel']];
            foreach (array_keys($tot) as $k) $tot[$k] += $m[$k];
        }
        $tot['faturamento'] = round($tot['faturamento'], 2);
        $tot['os_valor'] = round($tot['os_valor'], 2);
        $tot['estoque_valor_custo'] = round($tot['estoque_valor_custo'], 2);
        $tot['ticket_medio'] = $tot['vendas_qtd'] > 0 ? round($tot['faturamento'] / $tot['vendas_qtd'], 2) : 0.0;
        $snapshot = json_encode(['competencia' => $competencia, 'totais' => $tot, 'lojas' => $snapshotLojas],
            JSON_UNESCAPED_UNICODE);
        $existente = $one("SELECT id, status FROM `{$p}multifiliais_fechamentos`
            WHERE competencia = ? AND filial_id " . ($filialId > 0 ? '= ?' : 'IS NULL'),
            $filialId > 0 ? [$competencia, $filialId] : [$competencia]);
        if ($existente && $existente['status'] === 'fechado' && empty($body['confirmar_refechar'])) {
            return $err('Esta competência já está fechada. Reabra antes ou confirme fechar de novo (o retrato antigo é substituído).',
                422, ['confirmar_refechar' => true]);
        }
        $obs = mb_substr(trim((string)($body['observacoes'] ?? '')), 0, 500);
        if ($existente) {
            $exec("UPDATE `{$p}multifiliais_fechamentos` SET status='fechado', snapshot_json=?,
                   observacoes=?, fechado_por=?, fechado_por_nome=?, fechado_em=NOW() WHERE id=?",
                [$snapshot, $obs, $usuarioId ?: null, $usuarioNome, (int)$existente['id']]);
            $fid = (int)$existente['id'];
        } else {
            $fid = $exec("INSERT INTO `{$p}multifiliais_fechamentos`
                (filial_id, competencia, status, snapshot_json, observacoes, fechado_por, fechado_por_nome, fechado_em)
                VALUES (?,?,?,?,?,?,?,NOW())",
                [$filialId ?: null, $competencia, 'fechado', $snapshot, $obs, $usuarioId ?: null, $usuarioNome]);
        }
        $historico('fechamento', $fid, 'fechado', $competencia . ' · '
            . ($filialId > 0 ? (string)$alvo[0]['nome'] : 'rede') . ' · faturamento ' . $tot['faturamento']);
        return [200, ['fechamento' => multifiliaisFechamentoArray(
            $one("SELECT * FROM `{$p}multifiliais_fechamentos` WHERE id = ?", [$fid]))]];
    }

    case 'multifiliais/fechamento_reabrir': {
        if (!$podeGerenciar) return $err('Reabrir fechamento exige pmMultifiliaisGerenciar. Peça a um administrador.', 403);
        $id = (int)($body['id'] ?? 0);
        $fech = $one("SELECT * FROM `{$p}multifiliais_fechamentos` WHERE id = ?", [$id]);
        if (!$fech) return $err('Fechamento não encontrado. Atualize a tela.', 404);
        if ($fech['status'] !== 'fechado') return $err('Este fechamento não está fechado.');
        $exec("UPDATE `{$p}multifiliais_fechamentos` SET status='reaberto',
               reaberto_por=?, reaberto_por_nome=?, reaberto_em=NOW() WHERE id=?",
            [$usuarioId ?: null, $usuarioNome, $id]);
        $historico('fechamento', $id, 'reaberto', (string)$fech['competencia']);
        return [200, ['fechamento' => multifiliaisFechamentoArray(
            $one("SELECT * FROM `{$p}multifiliais_fechamentos` WHERE id = ?", [$id]))]];
    }

    case 'multifiliais/usuarios': {
        if (!$podeGerenciar) return $err('Ver vínculos de usuário exige pmMultifiliaisGerenciar. Peça a um administrador.', 403);
        $busca = trim((string)($query['busca'] ?? ''));
        $where = '1=1'; $params = [];
        if ($busca !== '') { $where .= ' AND nome LIKE ?'; $params[] = '%' . $busca . '%'; }
        $usuarios = $qAll($conn, "SELECT idUsuarios, nome FROM usuarios WHERE {$where} ORDER BY nome LIMIT 100", $params);
        $vinculosTodos = [];
        foreach ($all("SELECT usuarios_id, filial_id, papel FROM `{$p}multifiliais_usuario_filiais`") as $v) {
            $vinculosTodos[(int)$v['usuarios_id']][] = ['filial_id' => (int)$v['filial_id'],
                'papel' => (string)$v['papel'],
                'loja' => (string)($filialPorId[(int)$v['filial_id']]['nome'] ?? '')];
        }
        return [200, ['usuarios' => array_map(fn($u) => ['id' => (int)$u['idUsuarios'],
                'nome' => (string)$u['nome'],
                'vinculos' => $vinculosTodos[(int)$u['idUsuarios']] ?? []], $usuarios),
            'filiais' => array_map('multifiliaisFilialArray', $filiaisRows),
            'exigir_vinculo' => $config['exigir_vinculo_usuario']]];
    }

    case 'multifiliais/usuario_vinculo_salvar': {
        if (!$podeGerenciar) return $err('Vincular usuário a loja exige pmMultifiliaisGerenciar. Peça a um administrador.', 403);
        $uid = (int)($body['usuarios_id'] ?? 0);
        if ($uid <= 0) return $err('Escolha o usuário.');
        $u = $qOne($conn, 'SELECT idUsuarios, nome FROM usuarios WHERE idUsuarios = ? LIMIT 1', [$uid]);
        if (!$u) return $err('Usuário não encontrado nesta base.', 404);
        // Substitui o conjunto de lojas do usuário (tela manda a lista).
        $exec("DELETE FROM `{$p}multifiliais_usuario_filiais` WHERE usuarios_id = ?", [$uid]);
        $salvos = [];
        foreach ((array)($body['vinculos'] ?? []) as $v) {
            $fid = (int)($v['filial_id'] ?? 0);
            if (!isset($filialPorId[$fid])) continue;
            $papel = in_array(($v['papel'] ?? ''), ['ver', 'operar', 'gerenciar'], true) ? (string)$v['papel'] : 'ver';
            $exec("INSERT INTO `{$p}multifiliais_usuario_filiais` (usuarios_id, usuario_nome, filial_id, papel)
                   VALUES (?,?,?,?)", [$uid, (string)$u['nome'], $fid, $papel]);
            $salvos[] = $filialPorId[$fid]['nome'] . ' (' . $papel . ')';
        }
        $historico('usuario', $uid, 'vinculos_atualizados',
            (string)$u['nome'] . ': ' . ($salvos ? implode(', ', $salvos) : 'sem loja'));
        return [200, ['ok' => true, 'vinculos' => $salvos]];
    }

    case 'multifiliais/relatorios': {
        if (!$podeRelatorios && !$podeGerenciar) {
            return $err('Relatórios de Multifiliais exigem pmMultifiliaisRelatorios. Peça a um administrador.', 403);
        }
        [$inicio, $fim] = $periodo();
        $porLoja = []; $serieRede = [];
        foreach ($filiaisVisiveis as $f) {
            if (empty($f['ativa'])) continue;
            $m = $metricasFilial($f, $inicio, $fim);
            $porLoja[] = ['loja' => (string)$f['nome'], 'tipo' => (string)$f['tipo'],
                'faturamento' => $m['faturamento'], 'vendas' => $m['vendas_qtd'],
                'ticket_medio' => $m['ticket_medio'], 'os' => $m['os_qtd'],
                'os_valor' => $m['os_valor'], 'estoque_unidades' => $m['estoque_unidades'],
                'estoque_valor_custo' => $m['estoque_valor_custo'],
                'zerados' => $m['estoque_zerados'], 'abaixo_minimo' => $m['estoque_abaixo_minimo']];
            foreach ($serieFilial($f, $inicio, $fim) as $dia => $s) {
                $serieRede[$dia] = round(($serieRede[$dia] ?? 0) + $s['total'], 2);
            }
        }
        ksort($serieRede);
        $transf = $all("SELECT status, COUNT(*) AS qtd, COALESCE(SUM(total_qtd),0) AS unidades,
                COALESCE(SUM(valor_custo),0) AS valor FROM `{$p}multifiliais_transferencias`
            WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY status", [$inicio, $fim]);
        $compras = $all("SELECT status, COUNT(*) AS qtd, COALESCE(SUM(total_estimado),0) AS estimado,
                COALESCE(SUM(total_comprado),0) AS comprado FROM `{$p}multifiliais_compras`
            WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY status", [$inicio, $fim]);
        $divergencias = $all("SELECT t.codigo, t.created_at, o.nome AS origem, d.nome AS destino,
                i.descricao, i.qtd_enviada, i.qtd_recebida
            FROM `{$p}multifiliais_transferencias` t
            JOIN `{$p}multifiliais_transferencia_itens` i ON i.transferencia_id = t.id
            LEFT JOIN `{$p}multifiliais_filiais` o ON o.id = t.origem_id
            LEFT JOIN `{$p}multifiliais_filiais` d ON d.id = t.destino_id
            WHERE t.status = 'recebida_divergencia' AND i.qtd_recebida <> i.qtd_enviada
              AND DATE(t.created_at) BETWEEN ? AND ? ORDER BY t.created_at DESC LIMIT 100",
            [$inicio, $fim]);
        return [200, ['inicio' => $inicio, 'fim' => $fim,
            'por_loja' => $porLoja,
            'serie_rede' => array_map(fn($k, $v) => ['dia' => $k, 'total' => $v],
                array_keys($serieRede), array_values($serieRede)),
            'transferencias_por_status' => array_map(fn($r) => ['status' => (string)$r['status'],
                'qtd' => (int)$r['qtd'], 'unidades' => (int)$r['unidades'],
                'valor_custo' => round((float)$r['valor'], 2)], $transf),
            'compras_por_status' => array_map(fn($r) => ['status' => (string)$r['status'],
                'qtd' => (int)$r['qtd'], 'estimado' => round((float)$r['estimado'], 2),
                'comprado' => round((float)$r['comprado'], 2)], $compras),
            'divergencias' => $divergencias]];
    }

    case 'multifiliais/exportar': {
        if (!$podeRelatorios && !$podeGerenciar) {
            return $err('Exportar exige pmMultifiliaisRelatorios. Peça a um administrador.', 403);
        }
        $tipo = in_array(($query['tipo'] ?? ''), ['filiais', 'faturamento', 'estoque',
            'transferencias', 'compras', 'metas', 'fechamentos'], true) ? (string)$query['tipo'] : 'faturamento';
        $formato = ($query['formato'] ?? 'csv') === 'xls' ? 'xls' : 'csv';
        [$inicio, $fim] = $periodo();
        $colunas = []; $linhas = [];
        if ($tipo === 'filiais') {
            $colunas = ['Código', 'Loja', 'Tipo', 'Base vinculada', 'Cidade', 'UF', 'Responsável', 'Telefone', 'Ativa'];
            foreach ($filiaisVisiveis as $f) {
                $a = multifiliaisFilialArray($f);
                $linhas[] = [$a['codigo'], $a['nome'], $a['tipo'], $a['base_nome'], $a['cidade'],
                    $a['uf'], $a['responsavel'], $a['telefone'], $a['ativa'] ? 'Sim' : 'Não'];
            }
        } elseif ($tipo === 'faturamento') {
            $colunas = ['Loja', 'Faturamento', 'Vendas', 'Ticket médio', 'OS', 'Valor OS',
                'Estoque unidades', 'Estoque valor custo', 'Zerados', 'Abaixo do mínimo'];
            foreach ($filiaisVisiveis as $f) {
                if (empty($f['ativa'])) continue;
                $m = $metricasFilial($f, $inicio, $fim);
                $linhas[] = [(string)$f['nome'], $m['faturamento'], $m['vendas_qtd'], $m['ticket_medio'],
                    $m['os_qtd'], $m['os_valor'], $m['estoque_unidades'], $m['estoque_valor_custo'],
                    $m['estoque_zerados'], $m['estoque_abaixo_minimo']];
            }
        } elseif ($tipo === 'estoque') {
            $colunas = ['Produto', 'Código de barras', 'Loja', 'Estoque', 'Mínimo', 'Custo', 'Venda'];
            foreach ($filiaisVisiveis as $f) {
                if (empty($f['ativa']) || empty($f['installation_id'])) continue;
                $c = $connDaFilial($f);
                if (!$c) continue;
                foreach ($qAll($c, "SELECT descricao, codDeBarra, estoque, estoqueMinimo,
                        COALESCE(precoCompra,0) AS custo, COALESCE(precoVenda,0) AS venda
                    FROM produtos ORDER BY descricao LIMIT 5000") as $r) {
                    $linhas[] = [(string)$r['descricao'], (string)($r['codDeBarra'] ?? ''),
                        (string)$f['nome'], (int)$r['estoque'], (int)($r['estoqueMinimo'] ?? 0),
                        round((float)$r['custo'], 2), round((float)$r['venda'], 2)];
                }
            }
        } elseif ($tipo === 'transferencias') {
            $colunas = ['Código', 'Data', 'Origem', 'Destino', 'Status', 'Itens', 'Unidades', 'Valor custo', 'Solicitante'];
            foreach ($all("SELECT * FROM `{$p}multifiliais_transferencias`
                    WHERE DATE(created_at) BETWEEN ? AND ? ORDER BY created_at", [$inicio, $fim]) as $t) {
                $linhas[] = [(string)$t['codigo'], substr((string)$t['created_at'], 0, 10),
                    (string)($filialPorId[(int)$t['origem_id']]['nome'] ?? ''),
                    (string)($filialPorId[(int)$t['destino_id']]['nome'] ?? ''),
                    (string)$t['status'], (int)$t['total_itens'], (int)$t['total_qtd'],
                    round((float)$t['valor_custo'], 2), (string)$t['solicitado_por_nome']];
            }
        } elseif ($tipo === 'compras') {
            $colunas = ['Código', 'Data', 'Loja', 'Status', 'Fornecedor', 'Estimado', 'Comprado', 'Previsão'];
            foreach ($all("SELECT * FROM `{$p}multifiliais_compras`
                    WHERE DATE(created_at) BETWEEN ? AND ? ORDER BY created_at", [$inicio, $fim]) as $c) {
                $linhas[] = [(string)$c['codigo'], substr((string)$c['created_at'], 0, 10),
                    (string)($filialPorId[(int)$c['filial_id']]['nome'] ?? ''), (string)$c['status'],
                    (string)$c['fornecedor'], round((float)$c['total_estimado'], 2),
                    round((float)$c['total_comprado'], 2), (string)($c['previsao'] ?? '')];
            }
        } elseif ($tipo === 'metas') {
            $colunas = ['Loja', 'Competência', 'Tipo', 'Meta', 'Observações'];
            foreach ($all("SELECT * FROM `{$p}multifiliais_metas` ORDER BY competencia DESC, filial_id LIMIT 1000") as $m) {
                $linhas[] = [(string)($filialPorId[(int)$m['filial_id']]['nome'] ?? ''),
                    (string)$m['competencia'], (string)$m['tipo'],
                    round((float)$m['valor_meta'], 2), (string)$m['observacoes']];
            }
        } else {
            $colunas = ['Competência', 'Loja', 'Status', 'Faturamento', 'Vendas', 'OS', 'Fechado por', 'Fechado em'];
            foreach ($all("SELECT * FROM `{$p}multifiliais_fechamentos` ORDER BY competencia DESC LIMIT 500") as $fe) {
                $snap = json_decode((string)($fe['snapshot_json'] ?? ''), true) ?: [];
                $tot = $snap['totais'] ?? [];
                $linhas[] = [(string)$fe['competencia'],
                    $fe['filial_id'] === null ? 'Rede' : (string)($filialPorId[(int)$fe['filial_id']]['nome'] ?? ''),
                    (string)$fe['status'], round((float)($tot['faturamento'] ?? 0), 2),
                    (int)($tot['vendas_qtd'] ?? 0), (int)($tot['os_qtd'] ?? 0),
                    (string)$fe['fechado_por_nome'], (string)($fe['fechado_em'] ?? '')];
            }
        }
        $historico('exportacao', 0, 'exportado', $tipo . ' · ' . $formato . ' · ' . count($linhas) . ' linha(s)');
        return [200, ['tipo' => $tipo, 'formato' => $formato, 'inicio' => $inicio, 'fim' => $fim,
            'colunas' => $colunas, 'linhas' => $linhas,
            'nome_arquivo' => 'multifiliais-' . $tipo . '-' . $inicio . '-' . $fim . '.' . $formato]];
    }

    case 'multifiliais/historico': {
        $entidade = preg_replace('/[^a-z_]/', '', (string)($query['entidade'] ?? ''));
        $id = (int)($query['id'] ?? 0);
        $where = '1=1'; $params = [];
        if ($entidade !== '') { $where .= ' AND entidade = ?'; $params[] = $entidade; }
        if ($id > 0) { $where .= ' AND entidade_id = ?'; $params[] = $id; }
        $rows = $all("SELECT entidade, entidade_id, evento, detalhe, usuario_nome, created_at
            FROM `{$p}multifiliais_historico` WHERE {$where}
            ORDER BY created_at DESC, id DESC LIMIT " . (int)$config['limite_lista'], $params);
        return [200, ['historico' => $rows]];
    }
    }
    return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de Multifiliais não encontrada.']];
}

/** Transferência em formato de tela. */
function multifiliaisTransferenciaArray(array $t, array $filialPorId): array {
    $nome = fn($id) => (string)($filialPorId[(int)$id]['nome'] ?? ('Loja #' . (int)$id));
    return ['id' => (int)$t['id'], 'codigo' => (string)$t['codigo'],
        'origem_id' => (int)$t['origem_id'], 'origem' => $nome($t['origem_id']),
        'destino_id' => (int)$t['destino_id'], 'destino' => $nome($t['destino_id']),
        'status' => (string)$t['status'], 'motivo' => (string)$t['motivo'],
        'observacoes' => (string)$t['observacoes'],
        'divergencia_obs' => (string)$t['divergencia_obs'],
        'recusa_motivo' => (string)$t['recusa_motivo'],
        'total_itens' => (int)$t['total_itens'], 'total_qtd' => (int)$t['total_qtd'],
        'valor_custo' => round((float)$t['valor_custo'], 2),
        'solicitado_por_nome' => (string)$t['solicitado_por_nome'],
        'aprovado_por_nome' => (string)$t['aprovado_por_nome'], 'aprovado_em' => $t['aprovado_em'],
        'enviado_por_nome' => (string)$t['enviado_por_nome'], 'enviado_em' => $t['enviado_em'],
        'recebido_por_nome' => (string)$t['recebido_por_nome'], 'recebido_em' => $t['recebido_em'],
        'created_at' => (string)$t['created_at']];
}

function multifiliaisTransferenciaItemArray(array $i): array {
    $intOuNull = fn($v) => $v === null ? null : (int)$v;
    return ['id' => (int)$i['id'], 'descricao' => (string)$i['descricao'],
        'codigo_barras' => (string)$i['codigo_barras'],
        'qtd_solicitada' => (int)$i['qtd_solicitada'], 'qtd_aprovada' => $intOuNull($i['qtd_aprovada']),
        'qtd_enviada' => $intOuNull($i['qtd_enviada']), 'qtd_recebida' => $intOuNull($i['qtd_recebida']),
        'preco_custo' => round((float)$i['preco_custo'], 2),
        'estoque_baixado' => !empty($i['estoque_baixado']),
        'estoque_creditado' => !empty($i['estoque_creditado']),
        'erro' => (string)$i['erro']];
}

/** Compra centralizada em formato de tela. */
function multifiliaisCompraArray(array $c, array $filialPorId): array {
    return ['id' => (int)$c['id'], 'codigo' => (string)$c['codigo'],
        'filial_id' => (int)$c['filial_id'],
        'loja' => (string)($filialPorId[(int)$c['filial_id']]['nome'] ?? ('Loja #' . (int)$c['filial_id'])),
        'status' => (string)$c['status'], 'fornecedor' => (string)$c['fornecedor'],
        'previsao' => $c['previsao'], 'observacoes' => (string)$c['observacoes'],
        'recusa_motivo' => (string)$c['recusa_motivo'],
        'total_estimado' => round((float)$c['total_estimado'], 2),
        'total_comprado' => round((float)$c['total_comprado'], 2),
        'solicitado_por_nome' => (string)$c['solicitado_por_nome'],
        'aprovado_por_nome' => (string)$c['aprovado_por_nome'],
        'comprado_por_nome' => (string)$c['comprado_por_nome'],
        'distribuido_por_nome' => (string)$c['distribuido_por_nome'],
        'created_at' => (string)$c['created_at']];
}

function multifiliaisCompraItemArray(array $i): array {
    $intOuNull = fn($v) => $v === null ? null : (int)$v;
    return ['id' => (int)$i['id'], 'descricao' => (string)$i['descricao'],
        'codigo_barras' => (string)$i['codigo_barras'],
        'qtd_pedida' => (int)$i['qtd_pedida'], 'qtd_aprovada' => $intOuNull($i['qtd_aprovada']),
        'qtd_distribuida' => $intOuNull($i['qtd_distribuida']),
        'custo_estimado' => round((float)$i['custo_estimado'], 2),
        'custo_real' => $i['custo_real'] === null ? null : round((float)$i['custo_real'], 2),
        'preco_venda' => round((float)$i['preco_venda'], 2),
        'estoque_distribuido' => !empty($i['estoque_distribuido']),
        'erro' => (string)$i['erro']];
}

function multifiliaisFechamentoArray(array $fe): array {
    return ['id' => (int)$fe['id'],
        'filial_id' => $fe['filial_id'] === null ? null : (int)$fe['filial_id'],
        'competencia' => (string)$fe['competencia'], 'status' => (string)$fe['status'],
        'snapshot' => json_decode((string)($fe['snapshot_json'] ?? ''), true) ?: null,
        'observacoes' => (string)$fe['observacoes'],
        'fechado_por_nome' => (string)$fe['fechado_por_nome'], 'fechado_em' => $fe['fechado_em'],
        'reaberto_por_nome' => (string)$fe['reaberto_por_nome'], 'reaberto_em' => $fe['reaberto_em']];
}

/**
 * Acha o produto na base de uma loja: id conhecido → EAN exato →
 * descrição exata (sem caixa). Ambíguo (2+ com mesmo EAN) devolve o
 * primeiro por id — a divergência aparece no histórico da tela.
 */
function multifiliaisAcharProduto($conn, string $ean, string $descricao, int $produtoId = 0): ?array {
    if (!$conn) return null;
    $buscar = function (string $sql, array $params) use ($conn): ?array {
        try {
            $st = $conn->prepare($sql);
            if (!$st) return null;
            $t = ''; foreach ($params as $v) $t .= is_int($v) ? 'i' : 's';
            $st->bind_param($t, ...$params);
            $st->execute(); $row = $st->get_result()->fetch_assoc(); $st->close();
            return $row ?: null;
        } catch (Throwable $e) { return null; }
    };
    $cols = 'idProdutos, descricao, codDeBarra, estoque';
    if ($produtoId > 0) {
        $r = $buscar("SELECT {$cols} FROM produtos WHERE idProdutos = ? LIMIT 1", [$produtoId]);
        if ($r) return $r;
    }
    $ean = trim($ean);
    if ($ean !== '') {
        $r = $buscar("SELECT {$cols} FROM produtos WHERE codDeBarra = ? ORDER BY idProdutos LIMIT 1", [$ean]);
        if ($r) return $r;
    }
    $descricao = trim($descricao);
    if ($descricao !== '') {
        return $buscar("SELECT {$cols} FROM produtos WHERE LOWER(descricao) = LOWER(?) ORDER BY idProdutos LIMIT 1",
            [$descricao]);
    }
    return null;
}

/** Move estoque pela APIv2 da base da loja (delta, via Painel). */
function multifiliaisMoverEstoque(LocalDbAdapter $db, array $cfg, array $instalacao, int $produtoId, int $delta): array {
    if ($delta === 0) return ['ok' => true];
    $r = maposApiRequest($db, $cfg, $instalacao, 'POST',
        'produtos/' . $produtoId . '/estoque', ['quantidade' => $delta]);
    if (!empty($r['ok'])) return ['ok' => true];
    $msg = (string)($r['data']['message'] ?? $r['data']['error']['message']
        ?? $r['error'] ?? ('HTTP ' . ($r['status'] ?? '?')));
    return ['ok' => false, 'erro' => $msg];
}

/** Cadastra produto na base da loja (recebimento/distribuição). */
function multifiliaisCriarProduto(LocalDbAdapter $db, array $cfg, array $instalacao, array $prod): array {
    $descricao = mb_substr(trim((string)($prod['descricao'] ?? '')), 0, 80);
    if ($descricao === '') return ['ok' => false, 'erro' => 'Produto sem descrição.'];
    $payload = ['descricao' => $descricao, 'unidade' => 'UN',
        'preco_compra' => number_format(max(0, (float)($prod['preco_custo'] ?? 0)), 2, '.', ''),
        'preco_venda' => number_format(max(0, (float)($prod['preco_venda'] ?? 0)), 2, '.', ''),
        'estoque' => 0, 'entrada' => true, 'saida' => true];
    $ean = trim((string)($prod['codigo_barras'] ?? ''));
    if ($ean !== '') $payload['codigo_barras'] = mb_substr($ean, 0, 70);
    $r = maposApiRequest($db, $cfg, $instalacao, 'POST', 'produtos', $payload);
    $id = (int)($r['data']['data']['id'] ?? 0);
    if (empty($r['ok']) || !$id) {
        return ['ok' => false, 'erro' => (string)($r['data']['message']
            ?? $r['data']['error']['message'] ?? ('HTTP ' . ($r['status'] ?? '?')))];
    }
    return ['ok' => true, 'id' => $id];
}
