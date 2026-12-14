<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: equipamentos
 * Equipamentos (cadastro, vínculo com cliente/OS, API).
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */


/* =====================================================================
 * Equipamentos via Painel (backend das rotas equipamentos/*)
 * ---------------------------------------------------------------------
 * A tela do módulo Equipamentos é só apresentação e chama
 * api/modulos.php com a chave da instalação; nunca fala direto com a
 * base e nunca recebe a credencial da API da base.
 *
 * EXCEÇÃO DOCUMENTADA de escrita em tabela nativa: a APIv2 da base NÃO
 * expõe equipamentos (não há rota equipamentos/marcas/equipamentos_os
 * em application/libraries/Api/Modulos). Como o cadastro de
 * equipamentos precisa viver nas tabelas nativas que a própria base já
 * usa (equipamentos, equipamentos_os, marcas — inclusive para a OS
 * nativa enxergar o equipamento), o PAINEL (nunca o módulo) lê e grava
 * SOMENTE essas três tabelas direto no banco da base, de forma
 * controlada: colunas detectadas via INFORMATION_SCHEMA antes de
 * montar qualquer SQL, valores sempre por bind, e nenhuma outra
 * tabela nativa é escrita por aqui. É o mesmo espírito da leitura
 * controlada já existente, estendido à escrita só onde não há API.
 * OS, vendas, clientes e produtos continuam SEMPRE pela APIv2 via
 * Painel (maposApiRequest): criar OS/venda, associar (verificação),
 * seletores e faturamento não tocam tabela nativa. Se um dia a APIv2
 * ganhar rotas de equipamentos, esta exceção deve ser removida e as
 * rotas abaixo passam a usar a API.
 *
 * Dados próprios do módulo (proprietário, tipo, IMEI, status, preços,
 * garantia, vínculos e histórico) ficam nas tabelas app_equipamentos*
 * (prefixo configurável), acessadas só pelo Painel. Equipamento nativo
 * pré-existente sem linha em app_equipamentos_ext aparece na lista com
 * padrões derivados (proprietário cliente se tem clientes_id, senão
 * empresa; status em_manutencao/em_estoque) e ganha a linha ext na
 * primeira escrita. Valores monetários são CENTAVOS (inteiro).
 * Ver docs/EQUIPAMENTOS-BACKEND.md.
 * ===================================================================== */

/** Status válidos de um equipamento (app_equipamentos_ext.status). */
function equipamentosStatusValidos(): array {
    return ['em_estoque', 'reservado', 'em_manutencao', 'aguardando_retirada',
            'vendido', 'entregue', 'inativo'];
}

/** Tipos padrão de equipamento (config pode trocar a lista). */
function equipamentosTiposPadrao(): array {
    return ['celular', 'tablet', 'notebook', 'computador', 'console', 'tv', 'outro'];
}

/** Garante as tabelas próprias de Equipamentos na base (idempotente). */
function ensureEquipamentosSchema(mysqli|PmBaseDb $conn, string $prefix = 'app_'): void {
    $p = sanitizeMaposTablePrefix($prefix);
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}equipamentos_config` (
      `chave` VARCHAR(64) NOT NULL, `valor` TEXT NULL,
      `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`chave`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}equipamentos_ext` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `equipamento_id` INT NOT NULL,
      `proprietario_tipo` VARCHAR(16) NOT NULL DEFAULT 'empresa',
      `tipo` VARCHAR(40) NOT NULL DEFAULT 'outro',
      `imei` VARCHAR(32) NULL, `capacidade` VARCHAR(40) NULL,
      `estado_conservacao` VARCHAR(60) NULL, `acessorios` TEXT NULL,
      `status` VARCHAR(32) NOT NULL DEFAULT 'em_estoque',
      `preco_venda_centavos` BIGINT NOT NULL DEFAULT 0,
      `custo_centavos` BIGINT NOT NULL DEFAULT 0,
      `garantia_ate` DATE NULL, `produto_id` INT NULL,
      `observacoes` TEXT NULL,
      `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `atualizado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_equip_ext_equipamento` (`equipamento_id`),
      KEY `idx_equip_ext_status` (`status`), KEY `idx_equip_ext_imei` (`imei`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}equipamentos_vinculos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `equipamento_id` INT NOT NULL,
      `vinculo_tipo` VARCHAR(16) NOT NULL, `vinculo_id` INT NOT NULL,
      `papel` VARCHAR(40) NULL, `usuario_id` INT NULL,
      `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      UNIQUE KEY `uq_equip_vinculo` (`equipamento_id`,`vinculo_tipo`,`vinculo_id`),
      KEY `idx_equip_vinculos_equip` (`equipamento_id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}equipamentos_fotos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `equipamento_id` INT NOT NULL, `os_id` INT NULL,
      `tipo` VARCHAR(20) NOT NULL DEFAULT 'geral',
      `legenda` VARCHAR(190) NOT NULL DEFAULT '',
      `mime` VARCHAR(40) NOT NULL DEFAULT 'image/jpeg',
      `foto_base64` MEDIUMTEXT NOT NULL, `bytes` INT NOT NULL DEFAULT 0,
      `usuario_id` INT NULL,
      `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_equip_fotos` (`equipamento_id`,`id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}equipamentos_checklist` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `equipamento_id` INT NOT NULL, `os_id` INT NULL,
      `itens_json` TEXT NOT NULL, `observacoes` TEXT NULL,
      `usuario_id` INT NULL, `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_equip_checklist` (`equipamento_id`,`id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}equipamentos_historico` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `equipamento_id` INT NOT NULL,
      `evento` VARCHAR(64) NOT NULL, `detalhe` TEXT NULL,
      `usuario_id` INT NULL,
      `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_equip_hist_equip` (`equipamento_id`,`id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Colunas novas em instalações que já tinham as tabelas (idempotente).
    $adds = [
        "{$p}equipamentos_ext" => [
            'proprietario_tipo' => "VARCHAR(16) NOT NULL DEFAULT 'empresa'",
            'tipo' => "VARCHAR(40) NOT NULL DEFAULT 'outro'",
            'imei' => 'VARCHAR(32) NULL', 'capacidade' => 'VARCHAR(40) NULL',
            'estado_conservacao' => 'VARCHAR(60) NULL', 'acessorios' => 'TEXT NULL',
            'status' => "VARCHAR(32) NOT NULL DEFAULT 'em_estoque'",
            'preco_venda_centavos' => 'BIGINT NOT NULL DEFAULT 0',
            'custo_centavos' => 'BIGINT NOT NULL DEFAULT 0',
            'garantia_ate' => 'DATE NULL', 'produto_id' => 'INT NULL',
            'observacoes' => 'TEXT NULL',
            'inativo_motivo' => "VARCHAR(500) NOT NULL DEFAULT ''",
            'criado_em' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
            'atualizado_em' => 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
        ],
        "{$p}equipamentos_vinculos" => ['papel' => 'VARCHAR(40) NULL', 'usuario_id' => 'INT NULL'],
        "{$p}equipamentos_historico" => ['detalhe' => 'TEXT NULL', 'usuario_id' => 'INT NULL'],
    ];
    foreach ($adds as $table => $cols) {
        $existing = [];
        if ($res = @$conn->query("SHOW COLUMNS FROM `{$table}`")) {
            while ($r = $res->fetch_assoc()) $existing[strtolower((string)$r['Field'])] = true;
            $res->free();
        }
        foreach ($cols as $col => $def) {
            if (!isset($existing[strtolower($col)])) {
                @$conn->query("ALTER TABLE `{$table}` ADD COLUMN `{$col}` {$def}");
            }
        }
    }
}

/** SELECT/INSERT/UPDATE genérico (mesmo mecanismo do PDV, erro renomeado). */
function equipDbAll(mysqli|PmBaseDb $conn, string $sql, array $params = []): array {
    try {
        return pdvDbAll($conn, $sql, $params);
    } catch (Throwable $e) {
        throw new RuntimeException(str_replace('do PDV', 'de Equipamentos', $e->getMessage()));
    }
}
function equipDbOne(mysqli|PmBaseDb $conn, string $sql, array $params = []): ?array {
    $rows = equipDbAll($conn, $sql, $params);
    return $rows[0] ?? null;
}
function equipDbExec(mysqli|PmBaseDb $conn, string $sql, array $params = []): int {
    equipDbAll($conn, $sql, $params);
    return (int)$conn->insert_id;
}

/**
 * Colunas reais de uma tabela da base (INFORMATION_SCHEMA), mapa
 * minúsculas => nome real. É a guarda da exceção de escrita nativa:
 * só entra no SQL coluna que existe de fato nesta base.
 */
function equipColunas(mysqli|PmBaseDb $conn, string $tabela): array {
    $cols = [];
    foreach (equipDbAll($conn,
        'SELECT COLUMN_NAME AS nome FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$tabela]) as $r) {
        $cols[strtolower((string)$r['nome'])] = (string)$r['nome'];
    }
    return $cols;
}

/** Config padrão de Equipamentos. */
function equipConfigPadrao(): array {
    return [
        'tipos' => equipamentosTiposPadrao(),
        'status_lista' => equipamentosStatusValidos(),
        'garantia_meses' => 3,
        'exigir_imei_celular' => false,
    ];
}

/** Config: padrões + app_equipamentos_config (valor JSON por chave). */
function equipLerConfig(mysqli|PmBaseDb $conn, string $p): array {
    $config = equipConfigPadrao();
    foreach (equipDbAll($conn, "SELECT chave, valor FROM `{$p}equipamentos_config`") as $row) {
        $chave = (string)$row['chave'];
        if (!array_key_exists($chave, $config)) continue;
        $valor = json_decode((string)($row['valor'] ?? ''), true);
        if ($valor === null && trim((string)($row['valor'] ?? '')) !== 'null') continue;
        $config[$chave] = $valor;
    }
    $config['tipos'] = array_values(array_filter(array_map(
        fn($t) => mb_substr(trim((string)$t), 0, 40), (array)$config['tipos']))) ?: equipamentosTiposPadrao();
    $config['status_lista'] = array_values(array_intersect(
        array_map('strval', (array)$config['status_lista']), equipamentosStatusValidos()))
        ?: equipamentosStatusValidos();
    $config['garantia_meses'] = max(0, min(120, (int)$config['garantia_meses']));
    $config['exigir_imei_celular'] = !empty($config['exigir_imei_celular']);
    return $config;
}

function equipSalvarConfigChave(mysqli|PmBaseDb $conn, string $p, string $chave, $valor): void {
    equipDbExec($conn, "INSERT INTO `{$p}equipamentos_config` (chave, valor) VALUES (?, ?)
        ON DUPLICATE KEY UPDATE valor = VALUES(valor)",
        [$chave, json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
}

function equipHistorico(mysqli|PmBaseDb $conn, string $p, int $equipamentoId,
                        string $evento, ?string $detalhe, ?int $usuarioId): void {
    equipDbExec($conn, "INSERT INTO `{$p}equipamentos_historico`
        (equipamento_id, evento, detalhe, usuario_id) VALUES (?, ?, ?, ?)",
        [$equipamentoId, mb_substr($evento, 0, 64),
         $detalhe !== null ? mb_substr($detalhe, 0, 2000) : null,
         $usuarioId ?: null]);
}

/**
 * SELECT base (nativa + marca + cliente + ext) com colunas detectadas:
 * coluna ausente nesta base vira NULL com o mesmo alias, para o resto
 * do código não depender da versão exata do schema nativo.
 */
function equipSelectSql(mysqli|PmBaseDb $conn, string $p): string {
    $eq = equipColunas($conn, 'equipamentos');
    $ma = equipColunas($conn, 'marcas');
    $cl = equipColunas($conn, 'clientes');
    $col = function (array $cols, string $aliasTabela, string $coluna, string $alias): string {
        return isset($cols[strtolower($coluna)])
            ? "`{$aliasTabela}`.`{$cols[strtolower($coluna)]}` AS `{$alias}`"
            : "NULL AS `{$alias}`";
    };
    $nomeCliente = 'nomeCliente';
    foreach (['nomeCliente', 'nome', 'name'] as $candidata) {
        if (isset($cl[strtolower($candidata)])) { $nomeCliente = $candidata; break; }
    }
    $sel = [
        $col($eq, 'e', 'idEquipamentos', 'id'),
        $col($eq, 'e', 'equipamento', 'equipamento'),
        $col($eq, 'e', 'num_serie', 'num_serie'),
        $col($eq, 'e', 'modelo', 'modelo'),
        $col($eq, 'e', 'cor', 'cor'),
        $col($eq, 'e', 'descricao', 'descricao'),
        $col($eq, 'e', 'tensao', 'tensao'),
        $col($eq, 'e', 'potencia', 'potencia'),
        $col($eq, 'e', 'voltagem', 'voltagem'),
        $col($eq, 'e', 'data_fabricacao', 'data_fabricacao'),
        $col($eq, 'e', 'marcas_id', 'marca_id'),
        $col($eq, 'e', 'clientes_id', 'cliente_id'),
        $col($ma, 'm', 'marca', 'marca'),
        $col($cl, 'c', $nomeCliente, 'cliente_nome'),
        'x.id AS ext_id', 'x.proprietario_tipo', 'x.tipo', 'x.imei', 'x.capacidade',
        'x.estado_conservacao', 'x.acessorios', 'x.status',
        'x.preco_venda_centavos', 'x.custo_centavos', 'x.garantia_ate',
        'x.produto_id', 'x.observacoes', 'x.criado_em', 'x.atualizado_em',
    ];
    $joinMarca = isset($ma['idmarcas']) && isset($eq['marcas_id'])
        ? "LEFT JOIN `marcas` m ON m.`{$ma['idmarcas']}` = e.`{$eq['marcas_id']}`" : 'LEFT JOIN `marcas` m ON 1 = 0';
    $joinCliente = isset($cl['idclientes']) && isset($eq['clientes_id'])
        ? "LEFT JOIN `clientes` c ON c.`{$cl['idclientes']}` = e.`{$eq['clientes_id']}`" : 'LEFT JOIN `clientes` c ON 1 = 0';
    return 'SELECT ' . implode(', ', $sel) . " FROM `equipamentos` e
        {$joinMarca} {$joinCliente}
        LEFT JOIN `{$p}equipamentos_ext` x ON x.equipamento_id = e.`{$eq['idequipamentos']}`";
}

/** Normaliza a linha do SELECT base para o contrato da tela. */
function equipNormalizar(array $row): array {
    $clienteId = isset($row['cliente_id']) && $row['cliente_id'] !== null ? (int)$row['cliente_id'] : null;
    $proprietario = (string)($row['proprietario_tipo'] ?? '');
    if (!in_array($proprietario, ['empresa', 'cliente'], true)) {
        $proprietario = $clienteId ? 'cliente' : 'empresa';
    }
    $status = (string)($row['status'] ?? '');
    if (!in_array($status, equipamentosStatusValidos(), true)) {
        $status = $proprietario === 'cliente' ? 'em_manutencao' : 'em_estoque';
    }
    $txt = fn($v) => $v === null || $v === '' ? null : (string)$v;
    return [
        'id' => (int)$row['id'],
        'equipamento' => (string)($row['equipamento'] ?? ''),
        'marca' => $txt($row['marca'] ?? null),
        'marca_id' => isset($row['marca_id']) && $row['marca_id'] !== null ? (int)$row['marca_id'] : null,
        'modelo' => $txt($row['modelo'] ?? null),
        'cor' => $txt($row['cor'] ?? null),
        'num_serie' => $txt($row['num_serie'] ?? null),
        'descricao' => $txt($row['descricao'] ?? null),
        'tensao' => $txt($row['tensao'] ?? null),
        'potencia' => $txt($row['potencia'] ?? null),
        'voltagem' => $txt($row['voltagem'] ?? null),
        'data_fabricacao' => $txt($row['data_fabricacao'] ?? null),
        'proprietario_tipo' => $proprietario,
        'cliente_id' => $clienteId,
        'cliente_nome' => $txt($row['cliente_nome'] ?? null),
        'tipo' => (string)($row['tipo'] ?? '') !== '' ? (string)$row['tipo'] : 'outro',
        'imei' => $txt($row['imei'] ?? null),
        'capacidade' => $txt($row['capacidade'] ?? null),
        'estado_conservacao' => $txt($row['estado_conservacao'] ?? null),
        'acessorios' => $txt($row['acessorios'] ?? null),
        'status' => $status,
        'preco_venda_centavos' => (int)($row['preco_venda_centavos'] ?? 0),
        'custo_centavos' => (int)($row['custo_centavos'] ?? 0),
        'garantia_ate' => $txt($row['garantia_ate'] ?? null),
        'produto_id' => isset($row['produto_id']) && $row['produto_id'] !== null ? (int)$row['produto_id'] : null,
        'observacoes' => $txt($row['observacoes'] ?? null),
        'criado_em' => $txt($row['criado_em'] ?? null),
        'atualizado_em' => $txt($row['atualizado_em'] ?? null),
        'tem_ext' => !empty($row['ext_id']),
    ];
}

/** Um equipamento normalizado pelo id nativo, ou null. */
function equipBuscar(mysqli|PmBaseDb $conn, string $p, int $id): ?array {
    $eq = equipColunas($conn, 'equipamentos');
    if (!isset($eq['idequipamentos'])) return null;
    $row = equipDbOne($conn, equipSelectSql($conn, $p)
        . " WHERE e.`{$eq['idequipamentos']}` = ? LIMIT 1", [$id]);
    return $row ? equipNormalizar($row) : null;
}

/** Rótulo curto p/ observações/histórico: "Celular Samsung A54 (IMEI ...)". */
function equipRotulo(array $equip): string {
    $partes = array_filter([
        (string)($equip['equipamento'] ?? ''),
        (string)($equip['marca'] ?? ''),
        (string)($equip['modelo'] ?? ''),
    ]);
    $rotulo = trim(implode(' ', $partes)) ?: ('Equipamento #' . (int)($equip['id'] ?? 0));
    $ids = [];
    if (!empty($equip['imei'])) $ids[] = 'IMEI ' . $equip['imei'];
    if (!empty($equip['num_serie'])) $ids[] = 'nº de série ' . $equip['num_serie'];
    return $rotulo . ($ids ? ' (' . implode(', ', $ids) . ')' : '');
}

/**
 * Busca a marca pelo nome (sem diferenciar caixa) ou cria em `marcas`
 * (exceção nativa documentada no topo). Retorna o id ou null.
 */
function equipMarcaId(mysqli|PmBaseDb $conn, ?string $marca): ?int {
    $marca = mb_substr(trim((string)$marca), 0, 100);
    if ($marca === '') return null;
    $ma = equipColunas($conn, 'marcas');
    if (!isset($ma['idmarcas'], $ma['marca'])) return null;
    $row = equipDbOne($conn, "SELECT `{$ma['idmarcas']}` AS id FROM `marcas`
        WHERE LOWER(TRIM(`{$ma['marca']}`)) = LOWER(?) LIMIT 1", [$marca]);
    if ($row) return (int)$row['id'];
    $cols = [$ma['marca']]; $vals = ['?']; $params = [$marca];
    if (isset($ma['cadastro'])) { $cols[] = $ma['cadastro']; $vals[] = 'CURDATE()'; }
    if (isset($ma['situacao'])) { $cols[] = $ma['situacao']; $vals[] = '?'; $params[] = 1; }
    $sql = 'INSERT INTO `marcas` (`' . implode('`, `', $cols) . '`) VALUES (' . implode(', ', $vals) . ')';
    return equipDbExec($conn, $sql, $params) ?: null;
}

/**
 * Grava (insert ou update) os campos próprios em app_equipamentos_ext.
 * $dados usa as chaves do contrato; só as presentes são gravadas.
 */
function equipGravarExt(mysqli|PmBaseDb $conn, string $p, int $equipamentoId, array $dados): void {
    $permitidos = ['proprietario_tipo', 'tipo', 'imei', 'capacidade', 'estado_conservacao',
                   'acessorios', 'status', 'preco_venda_centavos', 'custo_centavos',
                   'garantia_ate', 'produto_id', 'observacoes'];
    $campos = [];
    foreach ($permitidos as $campo) {
        if (array_key_exists($campo, $dados)) $campos[$campo] = $dados[$campo];
    }
    $existe = equipDbOne($conn, "SELECT id FROM `{$p}equipamentos_ext` WHERE equipamento_id = ?", [$equipamentoId]);
    if (!$existe) {
        $cols = array_merge(['equipamento_id'], array_keys($campos));
        $sql = "INSERT INTO `{$p}equipamentos_ext` (`" . implode('`, `', $cols) . '`) VALUES ('
             . implode(', ', array_fill(0, count($cols), '?')) . ')';
        equipDbExec($conn, $sql, array_merge([$equipamentoId], array_values($campos)));
        return;
    }
    if (!$campos) return;
    $sets = implode(', ', array_map(fn($c) => "`{$c}` = ?", array_keys($campos)));
    equipDbExec($conn, "UPDATE `{$p}equipamentos_ext` SET {$sets} WHERE equipamento_id = ?",
        array_merge(array_values($campos), [$equipamentoId]));
}

/**
 * Grava campos nativos em `equipamentos` (exceção documentada): só
 * colunas que existem nesta base e só as chaves presentes em $dados
 * (chaves = nomes de coluna nativos já mapeados pelo chamador).
 */
function equipGravarNativo(mysqli|PmBaseDb $conn, ?int $id, array $dados): int {
    $eq = equipColunas($conn, 'equipamentos');
    $campos = [];
    foreach ($dados as $coluna => $valor) {
        if (isset($eq[strtolower((string)$coluna)])) $campos[$eq[strtolower((string)$coluna)]] = $valor;
    }
    if ($id === null) {
        $sql = 'INSERT INTO `equipamentos` (`' . implode('`, `', array_keys($campos)) . '`) VALUES ('
             . implode(', ', array_fill(0, count($campos), '?')) . ')';
        return equipDbExec($conn, $sql, array_values($campos));
    }
    if (!$campos) return $id;
    $sets = implode(', ', array_map(fn($c) => "`{$c}` = ?", array_keys($campos)));
    equipDbExec($conn, "UPDATE `equipamentos` SET {$sets} WHERE `{$eq['idequipamentos']}` = ?",
        array_merge(array_values($campos), [$id]));
    return $id;
}

/** Vínculo equipamento ↔ OS/venda (idempotente). Retorna true se é novo. */
function equipVincular(mysqli|PmBaseDb $conn, string $p, int $equipamentoId, string $tipo,
                       int $vinculoId, ?string $papel, ?int $usuarioId): bool {
    $existe = equipDbOne($conn, "SELECT id FROM `{$p}equipamentos_vinculos`
        WHERE equipamento_id = ? AND vinculo_tipo = ? AND vinculo_id = ?",
        [$equipamentoId, $tipo, $vinculoId]);
    if ($existe) return false;
    equipDbExec($conn, "INSERT INTO `{$p}equipamentos_vinculos`
        (equipamento_id, vinculo_tipo, vinculo_id, papel, usuario_id) VALUES (?, ?, ?, ?, ?)",
        [$equipamentoId, $tipo, $vinculoId, $papel, $usuarioId ?: null]);
    return true;
}

/**
 * Registra o equipamento na OS nativa (equipamentos_os, exceção
 * documentada) se ainda não estiver. Retorna true se criou a linha.
 */
function equipAssociarOsNativo(mysqli|PmBaseDb $conn, int $equipamentoId, int $osId,
                               ?string $defeitoDeclarado, ?string $defeitoEncontrado = null,
                               ?string $solucao = null): bool {
    $cols = equipColunas($conn, 'equipamentos_os');
    if (!isset($cols['equipamentos_id'], $cols['os_id'])) return false;
    $existe = equipDbOne($conn, "SELECT `{$cols['idequipamentos_os']}` AS id FROM `equipamentos_os`
        WHERE `{$cols['equipamentos_id']}` = ? AND `{$cols['os_id']}` = ? LIMIT 1",
        [$equipamentoId, $osId]);
    if ($existe) return false;
    $dados = ['equipamentos_id' => $equipamentoId, 'os_id' => $osId,
              'defeito_declarado' => $defeitoDeclarado !== null ? mb_substr($defeitoDeclarado, 0, 200) : null,
              'defeito_encontrado' => $defeitoEncontrado !== null ? mb_substr($defeitoEncontrado, 0, 200) : null,
              'solucao' => $solucao !== null ? mb_substr($solucao, 0, 45) : null];
    $campos = [];
    foreach ($dados as $coluna => $valor) {
        if (isset($cols[strtolower($coluna)])) $campos[$cols[strtolower($coluna)]] = $valor;
    }
    $sql = 'INSERT INTO `equipamentos_os` (`' . implode('`, `', array_keys($campos)) . '`) VALUES ('
         . implode(', ', array_fill(0, count($campos), '?')) . ')';
    equipDbExec($conn, $sql, array_values($campos));
    return true;
}


/**
 * Associações nativas de uma OS: mapa equipamento_id => defeitos
 * (equipamentos_os). Vazio se a tabela/colunas não existirem nesta base.
 */
function equipAssociadosOs(mysqli|PmBaseDb $conn, int $osId): array {
    $cols = equipColunas($conn, 'equipamentos_os');
    if (!isset($cols['equipamentos_id'], $cols['os_id'])) return [];
    $sel = fn(string $c) => isset($cols[strtolower($c)])
        ? "`{$cols[strtolower($c)]}` AS `{$c}`" : "NULL AS `{$c}`";
    $mapa = [];
    foreach (equipDbAll($conn, 'SELECT ' . implode(', ', [
            $sel('equipamentos_id'), $sel('defeito_declarado'),
            $sel('defeito_encontrado'), $sel('solucao')])
        . " FROM `equipamentos_os` WHERE `{$cols['os_id']}` = ?", [$osId]) as $row) {
        $mapa[(int)$row['equipamentos_id']] = [
            'defeito_declarado' => $row['defeito_declarado'] ?? null,
            'defeito_encontrado' => $row['defeito_encontrado'] ?? null,
            'solucao' => $row['solucao'] ?? null,
        ];
    }
    return $mapa;
}

/**
 * Atualiza defeito declarado/encontrado/solução de uma associação
 * equipamentos_os já existente (só os campos não-nulos informados).
 */
function equipAtualizarDefeitosOs(mysqli|PmBaseDb $conn, int $equipamentoId, int $osId,
                                  ?string $defeitoDeclarado, ?string $defeitoEncontrado,
                                  ?string $solucao): void {
    $cols = equipColunas($conn, 'equipamentos_os');
    if (!isset($cols['equipamentos_id'], $cols['os_id'])) return;
    $dados = ['defeito_declarado' => $defeitoDeclarado !== null ? mb_substr($defeitoDeclarado, 0, 200) : null,
              'defeito_encontrado' => $defeitoEncontrado !== null ? mb_substr($defeitoEncontrado, 0, 200) : null,
              'solucao' => $solucao !== null ? mb_substr($solucao, 0, 45) : null];
    $sets = []; $params = [];
    foreach ($dados as $coluna => $valor) {
        if ($valor === null || !isset($cols[strtolower($coluna)])) continue;
        $sets[] = "`{$cols[strtolower($coluna)]}` = ?";
        $params[] = $valor;
    }
    if (!$sets) return;
    $params[] = $equipamentoId; $params[] = $osId;
    equipDbExec($conn, 'UPDATE `equipamentos_os` SET ' . implode(', ', $sets)
        . " WHERE `{$cols['equipamentos_id']}` = ? AND `{$cols['os_id']}` = ?", $params);
}

/** Remove a associação nativa equipamentos_os. True se removeu linha. */
function equipDesassociarOsNativo(mysqli|PmBaseDb $conn, int $equipamentoId, int $osId): bool {
    $cols = equipColunas($conn, 'equipamentos_os');
    if (!isset($cols['equipamentos_id'], $cols['os_id'])) return false;
    $existe = equipDbOne($conn, "SELECT `{$cols['idequipamentos_os']}` AS id FROM `equipamentos_os`
        WHERE `{$cols['equipamentos_id']}` = ? AND `{$cols['os_id']}` = ? LIMIT 1",
        [$equipamentoId, $osId]);
    if (!$existe) return false;
    equipDbExec($conn, "DELETE FROM `equipamentos_os`
        WHERE `{$cols['equipamentos_id']}` = ? AND `{$cols['os_id']}` = ?",
        [$equipamentoId, $osId]);
    return true;
}

/**
 * Passa o equipamento para o cliente informado (decisão do Edgar,
 * aba Equipamentos da OS): equipamento da empresa associado a OS/venda
 * de cliente vira do cliente automaticamente; equipamento de outro
 * cliente só muda com transferência confirmada (quem chama decide).
 * Grava cliente nativo + proprietário/status no ext e registra o
 * evento 'transferido' no histórico (relatório de transferências).
 * Retorna 'empresa'|'outro_cliente'|null (null = já era deste cliente).
 * Deve ser chamado dentro da transação do chamador.
 */
function equipPassarParaCliente(mysqli|PmBaseDb $conn, string $p, array $equip,
                                int $clienteId, ?string $clienteNome, string $contexto,
                                ?int $usuarioId): ?string {
    if (!$clienteId) return null;
    $eraEmpresa = ($equip['proprietario_tipo'] ?? '') !== 'cliente' || empty($equip['cliente_id']);
    if (!$eraEmpresa && (int)$equip['cliente_id'] === $clienteId) return null;
    $origem = $eraEmpresa ? 'empresa' : 'outro_cliente';
    $nomeNovo = trim((string)$clienteNome) !== '' ? trim((string)$clienteNome) : ('cliente #' . $clienteId);
    $nomeAntigo = $eraEmpresa ? 'a empresa'
        : (trim((string)($equip['cliente_nome'] ?? '')) !== ''
            ? (string)$equip['cliente_nome'] : ('cliente #' . (int)$equip['cliente_id']));
    equipGravarNativo($conn, (int)$equip['id'], ['clientes_id' => $clienteId]);
    equipGravarExt($conn, $p, (int)$equip['id'], [
        'proprietario_tipo' => 'cliente', 'tipo' => $equip['tipo'] ?? 'outro',
        'status' => 'em_manutencao',
    ]);
    equipHistorico($conn, $p, (int)$equip['id'], 'transferido',
        'Proprietário: de ' . $nomeAntigo . ' para ' . $nomeNovo . ' (' . $contexto . ').',
        $usuarioId ?: null);
    return $origem;
}

/** Resumo da OS vinda da APIv2 para a aba Equipamentos. */
function equipResumoOs(array $os, int $osId): array {
    return [
        'id' => (int)($os['id'] ?? $osId),
        'cliente_id' => (int)($os['cliente']['id'] ?? $os['cliente_id'] ?? 0) ?: null,
        'cliente_nome' => isset($os['cliente']['nome']) ? (string)$os['cliente']['nome'] : null,
        'status' => isset($os['status']['nome']) ? (string)$os['status']['nome']
            : (isset($os['status']) && is_string($os['status']) ? $os['status'] : null),
        'descricao_produto' => isset($os['descricao_produto']) ? (string)$os['descricao_produto'] : null,
        'defeito' => isset($os['defeito']) ? (string)$os['defeito'] : null,
        'data_final' => $os['data_final'] ?? null,
    ];
}

/** Erro padronizado de chamada à APIv2 da base. */
function equipErroApi(array $res, string $mensagem): array {
    return [$res['status'] >= 400 ? $res['status'] : 502,
            ['code' => 'MAPOS_API_ERROR',
             'message' => $mensagem . ' (HTTP ' . $res['status'] . ').',
             'base_error' => $res['data']]];
}

/** Data Y-m-d válida ou null (aceita também d/m/Y da tela). */
function equipDataValida($valor): ?string {
    $v = trim((string)($valor ?? ''));
    if ($v === '') return null;
    foreach (['Y-m-d', 'd/m/Y'] as $formato) {
        $dt = DateTimeImmutable::createFromFormat($formato, $v);
        if ($dt && $dt->format($formato) === $v) return $dt->format('Y-m-d');
    }
    return null;
}

/**
 * Rotas de negócio Equipamentos da API de módulos.
 * Retorna [statusHttp, payload] ou null se a rota não é daqui.
 * $body = JSON decodificado; $query = $_GET.
 */
function moduleApiEquipamentos(LocalDbAdapter $db, array $cfg, array $ctx, string $route, string $method, array $body, array $query): ?array {
    if (!str_starts_with($route, 'equipamentos/')) return null;
    $gate = moduleRouteSlugGate($route, (string)($ctx['module_slug'] ?? ''));
    if ($gate !== null) return $gate;

    $metodos = [
        'equipamentos/listar' => ['GET'], 'equipamentos/detalhe' => ['GET'],
        'equipamentos/criar' => ['POST'], 'equipamentos/atualizar' => ['POST'],
        'equipamentos/associar_os' => ['POST'], 'equipamentos/criar_os' => ['POST'],
        'equipamentos/os_detalhe' => ['GET'], 'equipamentos/buscar' => ['GET'],
        'equipamentos/desassociar_os' => ['POST'],
        'equipamentos/criar_e_associar_os' => ['POST'],
        'equipamentos/criar_venda' => ['POST'], 'equipamentos/associar_venda' => ['POST'],
        'equipamentos/clientes' => ['GET'], 'equipamentos/os' => ['GET'],
        'equipamentos/vendas' => ['GET'], 'equipamentos/relatorios' => ['GET'],
        'equipamentos/config' => ['GET', 'POST'],
        'equipamentos/foto_adicionar' => ['POST'],
        'equipamentos/foto_excluir' => ['POST'],
        'equipamentos/checklist_salvar' => ['POST'],
        'equipamentos/inativar' => ['POST'],
        'equipamentos/duplicar' => ['POST'],
        'equipamentos/excluir' => ['POST'],
        'equipamentos/exportar' => ['GET'],
    ];
    if (!isset($metodos[$route])) {
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de Equipamentos não encontrada.']];
    }
    if (!in_array($method, $metodos[$route], true)) {
        return [405, ['code' => 'METHOD_NOT_ALLOWED', 'message' => 'Use ' . implode(' ou ', $metodos[$route]) . ' nesta rota.']];
    }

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
    $usuarioId = (int)($body['usuario_id'] ?? $query['usuario_id'] ?? 0);
    $err = fn(string $msg, int $status = 422) => [$status, ['code' => 'VALIDATION', 'message' => $msg]];
    $conflito = fn(string $msg) => [409, ['code' => 'CONFLICT', 'message' => $msg]];

    try {
    ensureEquipamentosSchema($conn, $p);
    if (!pdvTabelaExiste($conn, 'equipamentos')) {
        return [502, ['code' => 'EQUIPAMENTOS_TABELA_AUSENTE',
            'message' => 'A base não tem a tabela nativa de equipamentos; o módulo Equipamentos exige uma base com essa tabela.']];
    }
    $config = equipLerConfig($conn, $p);
    // Permissões separadas: pmEquipamentosLeitura só vê; escrever
    // (criar/editar/vincular/vender/foto/checklist/excluir/config)
    // exige pmEquipamentos; config e excluir exigem admin do módulo.
    $podeEscrever = inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmEquipamentos');
    $podeLer = $podeEscrever
        || inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmEquipamentosLeitura');
    $ehAdminEquip = inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmEquipamentosAdmin');
    $rotasEscrita = ['equipamentos/criar', 'equipamentos/atualizar',
        'equipamentos/associar_os', 'equipamentos/desassociar_os',
        'equipamentos/criar_e_associar_os', 'equipamentos/criar_os',
        'equipamentos/criar_venda', 'equipamentos/associar_venda',
        'equipamentos/foto_adicionar', 'equipamentos/foto_excluir',
        'equipamentos/checklist_salvar', 'equipamentos/inativar',
        'equipamentos/duplicar'];
    if ($usuarioId > 0 && !$podeLer) {
        return [403, ['code' => 'FORBIDDEN',
            'message' => 'Sem permissão de Equipamentos (pmEquipamentos ou pmEquipamentosLeitura). Peça a um administrador.']];
    }
    if ($usuarioId > 0 && in_array($route, $rotasEscrita, true) && !$podeEscrever) {
        return [403, ['code' => 'FORBIDDEN',
            'message' => 'Permissão só de leitura: esta ação exige pmEquipamentos.']];
    }
    if ($usuarioId > 0 && $route === 'equipamentos/excluir' && !$ehAdminEquip) {
        return [403, ['code' => 'FORBIDDEN',
            'message' => 'Excluir equipamento exige administrador do módulo (pmEquipamentosAdmin). Prefira inativar com motivo.']];
    }
    if ($usuarioId > 0 && $route === 'equipamentos/config' && $method === 'POST' && !$ehAdminEquip) {
        return [403, ['code' => 'FORBIDDEN',
            'message' => 'Configurações de Equipamentos exigem administrador do módulo (pmEquipamentosAdmin).']];
    }

    // Valida duplicidade de IMEI (ext) e nº de série (nativa).
    $duplicado = function (?string $imei, ?string $numSerie, int $excluirId) use ($conn, $p): ?string {
        $imeiDigitos = preg_replace('/\D+/', '', (string)$imei) ?? '';
        if ($imeiDigitos !== '') {
            $row = equipDbOne($conn, "SELECT equipamento_id FROM `{$p}equipamentos_ext`
                WHERE REPLACE(REPLACE(REPLACE(COALESCE(imei,''),' ',''),'-',''),'.','') = ?
                  AND equipamento_id <> ? LIMIT 1", [$imeiDigitos, $excluirId]);
            if ($row) return 'Já existe equipamento com este IMEI (#' . (int)$row['equipamento_id'] . ').';
        }
        $numSerie = trim((string)$numSerie);
        if ($numSerie !== '') {
            $eq = equipColunas($conn, 'equipamentos');
            if (isset($eq['num_serie'], $eq['idequipamentos'])) {
                $row = equipDbOne($conn, "SELECT `{$eq['idequipamentos']}` AS id FROM `equipamentos`
                    WHERE LOWER(TRIM(`{$eq['num_serie']}`)) = LOWER(?) AND `{$eq['idequipamentos']}` <> ? LIMIT 1",
                    [$numSerie, $excluirId]);
                if ($row) return 'Já existe equipamento com este nº de série (#' . (int)$row['id'] . ').';
            }
        }
        return null;
    };

    // Extrai/valida os campos do contrato presentes no body.
    // $atual = equipamento existente (atualizar) ou [] (criar).
    $camposDoBody = function (array $atual) use ($body, $config, $err) {
        $get = fn(string $campo, $padrao = null) => array_key_exists($campo, $body) ? $body[$campo] : ($atual[$campo] ?? $padrao);
        $txt = function (string $campo, int $max) use ($get) {
            $v = $get($campo);
            $v = $v === null ? null : mb_substr(trim((string)$v), 0, $max);
            return $v === '' ? null : $v;
        };
        $clienteId = $get('cliente_id');
        $clienteId = $clienteId === null || $clienteId === '' ? null : (int)$clienteId;
        $proprietario = (string)$get('proprietario_tipo', $clienteId ? 'cliente' : 'empresa');
        if (!in_array($proprietario, ['empresa', 'cliente'], true)) {
            return $err('proprietario_tipo deve ser empresa ou cliente.');
        }
        if ($proprietario === 'cliente' && !$clienteId) {
            return $err('Equipamento de cliente exige cliente_id.');
        }
        if ($proprietario === 'empresa' && !array_key_exists('cliente_id', $body)) $clienteId = null;
        $status = (string)$get('status', $proprietario === 'cliente' ? 'em_manutencao' : 'em_estoque');
        if (!in_array($status, equipamentosStatusValidos(), true)) {
            return $err('status inválido: use ' . implode(', ', equipamentosStatusValidos()) . '.');
        }
        $tipo = mb_substr(trim((string)$get('tipo', 'outro')) ?: 'outro', 0, 40);
        $imei = $txt('imei', 32);
        if (!empty($config['exigir_imei_celular']) && $tipo === 'celular' && !$imei) {
            return $err('IMEI obrigatório para celular (configuração do módulo).');
        }
        $preco = (int)$get('preco_venda_centavos', $get('preco_centavos', 0));
        $custo = (int)$get('custo_centavos', 0);
        if ($preco < 0 || $custo < 0) return $err('Preço/custo em centavos não pode ser negativo.');
        $garantiaAte = $get('garantia_ate');
        if ($garantiaAte !== null && $garantiaAte !== '' && equipDataValida($garantiaAte) === null) {
            return $err('garantia_ate deve ser uma data válida (AAAA-MM-DD).');
        }
        $produtoId = $get('produto_id');
        return ['ok' => true, 'campos' => [
            'equipamento' => $txt('equipamento', 150),
            'marca' => $txt('marca', 100),
            'modelo' => $txt('modelo', 80),
            'cor' => $txt('cor', 45),
            'num_serie' => $txt('num_serie', 80),
            'descricao' => $txt('descricao', 150),
            'tensao' => $txt('tensao', 45),
            'potencia' => $txt('potencia', 45),
            'voltagem' => $txt('voltagem', 45),
            'data_fabricacao' => equipDataValida($get('data_fabricacao')),
            'cliente_id' => $clienteId,
            'proprietario_tipo' => $proprietario,
            'tipo' => $tipo,
            'imei' => $imei,
            'capacidade' => $txt('capacidade', 40),
            'estado_conservacao' => $txt('estado_conservacao', 60),
            'acessorios' => $txt('acessorios', 2000),
            'status' => $status,
            'preco_venda_centavos' => $preco,
            'custo_centavos' => $custo,
            'garantia_ate' => equipDataValida($garantiaAte),
            'produto_id' => $produtoId === null || $produtoId === '' ? null : (int)$produtoId,
            'observacoes' => $txt('observacoes', 5000),
        ]];
    };

    switch ($route) {
    case 'equipamentos/listar': {
        $where = []; $params = [];
        $eqCols = equipColunas($conn, 'equipamentos');
        $busca = trim((string)($query['busca'] ?? ''));
        if ($busca !== '') {
            $like = '%' . $busca . '%';
            $alvos = [];
            foreach (['equipamento', 'modelo', 'num_serie'] as $coluna) {
                if (isset($eqCols[$coluna])) { $alvos[] = "e.`{$eqCols[$coluna]}` LIKE ?"; $params[] = $like; }
            }
            $maCols = equipColunas($conn, 'marcas');
            if (isset($maCols['marca'])) { $alvos[] = "m.`{$maCols['marca']}` LIKE ?"; $params[] = $like; }
            $alvos[] = 'x.imei LIKE ?'; $params[] = $like;
            $clCols = equipColunas($conn, 'clientes');
            foreach (['nomecliente', 'nome', 'name'] as $coluna) {
                if (isset($clCols[$coluna])) { $alvos[] = "c.`{$clCols[$coluna]}` LIKE ?"; $params[] = $like; break; }
            }
            if ($alvos) $where[] = '(' . implode(' OR ', $alvos) . ')';
        }
        $clienteCol = isset($eqCols['clientes_id']) ? "e.`{$eqCols['clientes_id']}`" : 'NULL';
        $status = trim((string)($query['status'] ?? ''));
        if ($status !== '') {
            $where[] = "COALESCE(x.status, IF({$clienteCol} IS NULL, 'em_estoque', 'em_manutencao')) = ?";
            $params[] = $status;
        }
        $proprietario = trim((string)($query['proprietario'] ?? $query['proprietario_tipo'] ?? ''));
        if ($proprietario !== '') {
            $where[] = "COALESCE(x.proprietario_tipo, IF({$clienteCol} IS NULL, 'empresa', 'cliente')) = ?";
            $params[] = $proprietario;
        }
        $tipo = trim((string)($query['tipo'] ?? ''));
        if ($tipo !== '') { $where[] = "COALESCE(x.tipo, 'outro') = ?"; $params[] = $tipo; }
        $limite = max(1, min(500, (int)($query['limite'] ?? 200)));
        $sql = equipSelectSql($conn, $p)
             . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
             . ' ORDER BY e.`' . $eqCols['idequipamentos'] . '` DESC LIMIT ' . $limite;
        $equipamentos = array_map('equipNormalizar', equipDbAll($conn, $sql, $params));
        return [200, ['equipamentos' => $equipamentos,
            'etiquetas_disponivel' => pmModuloAtivoNaBase($db, $instId, 'mapos-etiquetas'),
            'usuario' => ['pode_escrever' => $podeEscrever, 'admin' => $ehAdminEquip]]];
    }
    case 'equipamentos/detalhe': {
        $id = (int)($query['id'] ?? $body['id'] ?? 0);
        if (!$id) return $err('id obrigatório.');
        $equip = equipBuscar($conn, $p, $id);
        if (!$equip) return $err('Equipamento não encontrado.', 404);
        // Defeitos da associação nativa mais recente com OS.
        $equip['defeito_declarado'] = null;
        $equip['defeito_encontrado'] = null;
        $equip['solucao'] = null;
        $colsOs = equipColunas($conn, 'equipamentos_os');
        $osNativas = [];
        if (isset($colsOs['equipamentos_id'], $colsOs['os_id'])) {
            $sel = fn(string $c) => isset($colsOs[strtolower($c)])
                ? "`{$colsOs[strtolower($c)]}` AS `{$c}`" : "NULL AS `{$c}`";
            $osNativas = equipDbAll($conn, 'SELECT ' . implode(', ', [
                    $sel('idEquipamentos_os'), $sel('os_id'), $sel('defeito_declarado'),
                    $sel('defeito_encontrado'), $sel('solucao')])
                . " FROM `equipamentos_os` WHERE `{$colsOs['equipamentos_id']}` = ?
                    ORDER BY `{$colsOs['idequipamentos_os']}` DESC", [$id]);
            if ($osNativas) {
                $equip['defeito_declarado'] = $osNativas[0]['defeito_declarado'] ?? null;
                $equip['defeito_encontrado'] = $osNativas[0]['defeito_encontrado'] ?? null;
                $equip['solucao'] = $osNativas[0]['solucao'] ?? null;
            }
        }
        $vinculos = [];
        $vistos = [];
        foreach (equipDbAll($conn, "SELECT * FROM `{$p}equipamentos_vinculos`
                     WHERE equipamento_id = ? ORDER BY id DESC", [$id]) as $v) {
            $vistos[$v['vinculo_tipo'] . ':' . (int)$v['vinculo_id']] = true;
            $vinculos[] = [
                'tipo' => (string)$v['vinculo_tipo'], 'id' => (int)$v['vinculo_id'],
                'rotulo' => ($v['vinculo_tipo'] === 'os' ? 'OS #' : 'Venda #') . (int)$v['vinculo_id'],
                'papel' => $v['papel'] ?? null, 'usuario_id' => isset($v['usuario_id']) && $v['usuario_id'] !== null ? (int)$v['usuario_id'] : null,
                'criado_em' => $v['criado_em'] ?? null,
            ];
        }
        foreach ($osNativas as $osNativa) {
            $osId = (int)($osNativa['os_id'] ?? 0);
            if (!$osId || isset($vistos['os:' . $osId])) continue;
            $vinculos[] = ['tipo' => 'os', 'id' => $osId, 'rotulo' => 'OS #' . $osId,
                           'papel' => null, 'usuario_id' => null, 'criado_em' => null,
                           'origem' => 'nativo'];
        }
        $historico = [];
        foreach (equipDbAll($conn, "SELECT * FROM `{$p}equipamentos_historico`
                     WHERE equipamento_id = ? ORDER BY id DESC LIMIT 100", [$id]) as $h) {
            $historico[] = ['id' => (int)$h['id'], 'evento' => (string)$h['evento'],
                            'detalhe' => $h['detalhe'] ?? null,
                            'usuario_id' => isset($h['usuario_id']) && $h['usuario_id'] !== null ? (int)$h['usuario_id'] : null,
                            'criado_em' => $h['criado_em'] ?? null];
        }
        $fotos = [];
        foreach (equipDbAll($conn, "SELECT id, equipamento_id, os_id, tipo, legenda, mime,
                        bytes, usuario_id, criado_em, foto_base64
                     FROM `{$p}equipamentos_fotos` WHERE equipamento_id = ?
                     ORDER BY id DESC LIMIT 30", [$id]) as $f) {
            $fotos[] = ['id' => (int)$f['id'], 'os_id' => $f['os_id'] ? (int)$f['os_id'] : null,
                'tipo' => (string)$f['tipo'], 'legenda' => (string)$f['legenda'],
                'mime' => (string)$f['mime'], 'bytes' => (int)$f['bytes'],
                'criado_em' => $f['criado_em'],
                'data_uri' => 'data:' . $f['mime'] . ';base64,' . $f['foto_base64']];
        }
        $checklists = [];
        foreach (equipDbAll($conn, "SELECT * FROM `{$p}equipamentos_checklist`
                     WHERE equipamento_id = ? ORDER BY id DESC LIMIT 20", [$id]) as $ck) {
            $checklists[] = ['id' => (int)$ck['id'],
                'os_id' => $ck['os_id'] ? (int)$ck['os_id'] : null,
                'itens' => json_decode((string)$ck['itens_json'], true) ?: [],
                'observacoes' => $ck['observacoes'] ?? null,
                'usuario_nome' => (string)($ck['usuario_nome'] ?? ''),
                'criado_em' => $ck['criado_em']];
        }
        return [200, ['equipamento' => $equip, 'vinculos' => $vinculos,
            'historico' => $historico, 'fotos' => $fotos, 'checklists' => $checklists,
            'etiquetas_disponivel' => pmModuloAtivoNaBase($db, $instId, 'mapos-etiquetas'),
            'usuario' => ['pode_escrever' => $podeEscrever, 'admin' => $ehAdminEquip]]];
    }
    case 'equipamentos/criar': {
        $validado = $camposDoBody([]);
        if (!isset($validado['ok'])) return $validado;
        $c = $validado['campos'];
        if (!$c['equipamento']) return $err('equipamento obrigatório.');
        $dup = $duplicado($c['imei'], $c['num_serie'], 0);
        if ($dup) return $conflito($dup);
        $conn->query('START TRANSACTION');
        try {
            $id = equipGravarNativo($conn, null, [
                'equipamento' => $c['equipamento'], 'num_serie' => $c['num_serie'],
                'modelo' => $c['modelo'], 'cor' => $c['cor'], 'descricao' => $c['descricao'],
                'tensao' => $c['tensao'], 'potencia' => $c['potencia'], 'voltagem' => $c['voltagem'],
                'data_fabricacao' => $c['data_fabricacao'],
                'marcas_id' => equipMarcaId($conn, $c['marca']),
                'clientes_id' => $c['cliente_id'],
            ]);
            equipGravarExt($conn, $p, $id, $c);
            equipHistorico($conn, $p, $id, 'criado',
                'Equipamento cadastrado (' . $c['proprietario_tipo'] . ', status ' . $c['status'] . ').',
                $usuarioId ?: null);
            $conn->query('COMMIT');
        } catch (Throwable $e) {
            $conn->query('ROLLBACK');
            throw $e;
        }
        return [201, ['equipamento' => equipBuscar($conn, $p, $id), 'id' => $id]];
    }
    case 'equipamentos/atualizar': {
        $id = (int)($body['id'] ?? $body['equipamento_id'] ?? 0);
        if (!$id) return $err('id obrigatório.');
        $atual = equipBuscar($conn, $p, $id);
        if (!$atual) return $err('Equipamento não encontrado.', 404);
        $validado = $camposDoBody($atual);
        if (!isset($validado['ok'])) return $validado;
        $c = $validado['campos'];
        if (!$c['equipamento']) return $err('equipamento obrigatório.');
        $dup = $duplicado($c['imei'], $c['num_serie'], $id);
        if ($dup) return $conflito($dup);
        $conn->query('START TRANSACTION');
        try {
            equipGravarNativo($conn, $id, [
                'equipamento' => $c['equipamento'], 'num_serie' => $c['num_serie'],
                'modelo' => $c['modelo'], 'cor' => $c['cor'], 'descricao' => $c['descricao'],
                'tensao' => $c['tensao'], 'potencia' => $c['potencia'], 'voltagem' => $c['voltagem'],
                'data_fabricacao' => $c['data_fabricacao'],
                'marcas_id' => array_key_exists('marca', $body) ? equipMarcaId($conn, $c['marca']) : $atual['marca_id'],
                'clientes_id' => $c['cliente_id'],
            ]);
            equipGravarExt($conn, $p, $id, $c);
            if ($c['status'] !== $atual['status']) {
                equipHistorico($conn, $p, $id, 'status',
                    'Status: ' . $atual['status'] . ' → ' . $c['status'] . '.', $usuarioId ?: null);
            } else {
                equipHistorico($conn, $p, $id, 'atualizado', 'Cadastro atualizado.', $usuarioId ?: null);
            }
            $conn->query('COMMIT');
        } catch (Throwable $e) {
            $conn->query('ROLLBACK');
            throw $e;
        }
        return [200, ['equipamento' => equipBuscar($conn, $p, $id), 'id' => $id]];
    }
    case 'equipamentos/associar_os': {
        // Aba Equipamentos da OS: associar (equipamentos_os + vínculo).
        // Equipamento da empresa vira do cliente da OS automaticamente;
        // equipamento de OUTRO cliente exige transferir=true (confirmação
        // de um clique na tela) — sem isso, 409 TRANSFERENCIA_NECESSARIA
        // e nada é gravado. Transferência fica no histórico.
        $id = (int)($body['equipamento_id'] ?? $body['id'] ?? 0);
        $osId = (int)($body['os_id'] ?? 0);
        if (!$id || !$osId) return $err('equipamento_id e os_id obrigatórios.');
        $equip = equipBuscar($conn, $p, $id);
        if (!$equip) return $err('Equipamento não encontrado.', 404);
        $rOs = maposApiRequest($db, $cfg, $ctxFull, 'GET', "os/{$osId}");
        if (!$rOs['ok']) return equipErroApi($rOs, 'OS #' . $osId . ' não encontrada na base');
        $os = is_array($rOs['data']['data'] ?? null) ? $rOs['data']['data'] : [];
        $resumoOs = equipResumoOs($os, $osId);
        $clienteOs = (int)($resumoOs['cliente_id'] ?? 0);
        $deOutroCliente = $equip['proprietario_tipo'] === 'cliente'
            && !empty($equip['cliente_id']) && $clienteOs
            && (int)$equip['cliente_id'] !== $clienteOs;
        if ($deOutroCliente && empty($body['transferir'])) {
            return [409, ['code' => 'TRANSFERENCIA_NECESSARIA',
                'message' => 'Este equipamento pertence a '
                    . ($equip['cliente_nome'] ?: ('cliente #' . (int)$equip['cliente_id']))
                    . '. Confirme a transferência para '
                    . ($resumoOs['cliente_nome'] ?: ('cliente #' . $clienteOs))
                    . ' para associá-lo a esta OS.',
                'cliente_atual_id' => (int)$equip['cliente_id'],
                'cliente_atual_nome' => $equip['cliente_nome'],
                'cliente_os_id' => $clienteOs,
                'cliente_os_nome' => $resumoOs['cliente_nome']]];
        }
        $defeito = trim((string)($body['defeito_declarado'] ?? $body['defeito'] ?? '')) ?: null;
        $defeitoEncontrado = trim((string)($body['defeito_encontrado'] ?? '')) ?: null;
        $solucao = trim((string)($body['solucao'] ?? '')) ?: null;
        $transferencia = null;
        $conn->query('START TRANSACTION');
        try {
            $criouNativo = equipAssociarOsNativo($conn, $id, $osId, $defeito,
                $defeitoEncontrado, $solucao);
            if (!$criouNativo) {
                equipAtualizarDefeitosOs($conn, $id, $osId, $defeito, $defeitoEncontrado, $solucao);
            }
            $novo = equipVincular($conn, $p, $id, 'os', $osId,
                mb_substr(trim((string)($body['papel'] ?? 'manutencao')) ?: 'manutencao', 0, 40),
                $usuarioId ?: null);
            if ($clienteOs) {
                $transferencia = equipPassarParaCliente($conn, $p, $equip, $clienteOs,
                    $resumoOs['cliente_nome'], 'associado à OS #' . $osId, $usuarioId ?: null);
            }
            if (!$transferencia) {
                $ext = ['proprietario_tipo' => $equip['proprietario_tipo'], 'tipo' => $equip['tipo'],
                        'status' => $equip['status']];
                if ($equip['proprietario_tipo'] === 'cliente') $ext['status'] = 'em_manutencao';
                equipGravarExt($conn, $p, $id, $ext);
            }
            if ($novo || $criouNativo) {
                equipHistorico($conn, $p, $id, 'associado_os',
                    'Associado à OS #' . $osId . ($defeito ? ' — defeito declarado: ' . $defeito : '') . '.',
                    $usuarioId ?: null);
            }
            $conn->query('COMMIT');
        } catch (Throwable $e) {
            $conn->query('ROLLBACK');
            throw $e;
        }
        $atualizado = equipBuscar($conn, $p, $id);
        return [200, ['equipamento_id' => $id, 'os_id' => $osId,
                      'status' => $atualizado['status'], 'equipamento' => $atualizado,
                      'transferido' => $transferencia !== null,
                      'transferencia_origem' => $transferencia,
                      'ja_associado' => !$novo && !$criouNativo]];
    }
    case 'equipamentos/desassociar_os': {
        $id = (int)($body['equipamento_id'] ?? $body['id'] ?? 0);
        $osId = (int)($body['os_id'] ?? 0);
        if (!$id || !$osId) return $err('equipamento_id e os_id obrigatórios.');
        $equip = equipBuscar($conn, $p, $id);
        if (!$equip) return $err('Equipamento não encontrado.', 404);
        $conn->query('START TRANSACTION');
        try {
            $removeuNativo = equipDesassociarOsNativo($conn, $id, $osId);
            $vinculo = equipDbOne($conn, "SELECT id FROM `{$p}equipamentos_vinculos`
                WHERE equipamento_id = ? AND vinculo_tipo = 'os' AND vinculo_id = ?",
                [$id, $osId]);
            if ($vinculo) {
                equipDbExec($conn, "DELETE FROM `{$p}equipamentos_vinculos` WHERE id = ?",
                    [(int)$vinculo['id']]);
            }
            $desassociado = $removeuNativo || (bool)$vinculo;
            if ($desassociado) {
                equipHistorico($conn, $p, $id, 'desassociado_os',
                    'Desassociado da OS #' . $osId . '.', $usuarioId ?: null);
            }
            $conn->query('COMMIT');
        } catch (Throwable $e) {
            $conn->query('ROLLBACK');
            throw $e;
        }
        return [200, ['equipamento_id' => $id, 'os_id' => $osId,
                      'desassociado' => $desassociado,
                      'equipamento' => equipBuscar($conn, $p, $id)]];
    }
    case 'equipamentos/os_detalhe': {
        // Aba Equipamentos da OS: OS (APIv2) + associados (destaque) +
        // equipamentos já vinculados ao cliente da OS.
        $osId = (int)($query['os_id'] ?? $body['os_id'] ?? 0);
        if (!$osId) return $err('os_id obrigatório.');
        $rOs = maposApiRequest($db, $cfg, $ctxFull, 'GET', "os/{$osId}");
        if (!$rOs['ok']) return equipErroApi($rOs, 'OS #' . $osId . ' não encontrada na base');
        $os = is_array($rOs['data']['data'] ?? null) ? $rOs['data']['data'] : [];
        $resumoOs = equipResumoOs($os, $osId);
        $clienteOs = (int)($resumoOs['cliente_id'] ?? 0);
        $associadosMapa = equipAssociadosOs($conn, $osId);
        // Vínculos próprios também contam como associação (origem Painel).
        foreach (equipDbAll($conn, "SELECT equipamento_id FROM `{$p}equipamentos_vinculos`
                     WHERE vinculo_tipo = 'os' AND vinculo_id = ?", [$osId]) as $v) {
            $associadosMapa[(int)$v['equipamento_id']] ??= [
                'defeito_declarado' => null, 'defeito_encontrado' => null, 'solucao' => null];
        }
        $eqCols = equipColunas($conn, 'equipamentos');
        $associados = [];
        if ($associadosMapa) {
            $ids = array_keys($associadosMapa);
            $sql = equipSelectSql($conn, $p)
                 . ' WHERE e.`' . $eqCols['idequipamentos'] . '` IN ('
                 . implode(', ', array_fill(0, count($ids), '?')) . ')'
                 . ' ORDER BY e.`' . $eqCols['idequipamentos'] . '` DESC';
            foreach (equipDbAll($conn, $sql, $ids) as $row) {
                $eq = equipNormalizar($row);
                $eq['associado_os'] = true;
                $eq = array_merge($eq, $associadosMapa[$eq['id']] ?? []);
                $associados[] = $eq;
            }
        }
        $doCliente = [];
        if ($clienteOs && isset($eqCols['clientes_id'])) {
            $sql = equipSelectSql($conn, $p)
                 . ' WHERE e.`' . $eqCols['clientes_id'] . '` = ?'
                 . ' ORDER BY e.`' . $eqCols['idequipamentos'] . '` DESC LIMIT 200';
            foreach (equipDbAll($conn, $sql, [$clienteOs]) as $row) {
                $eq = equipNormalizar($row);
                $eq['associado_os'] = isset($associadosMapa[$eq['id']]);
                if ($eq['associado_os']) $eq = array_merge($eq, $associadosMapa[$eq['id']]);
                $doCliente[] = $eq;
            }
        }
        return [200, ['os' => $resumoOs, 'associados' => $associados,
                      'do_cliente' => $doCliente]];
    }
    case 'equipamentos/buscar': {
        // Pesquisa da aba (IMEI/serial/modelo/cliente...): como listar,
        // mas anotando a relação com a OS quando os_id é informado:
        // associado | cliente_os | outro_cliente | empresa.
        $busca = trim((string)($query['busca'] ?? ''));
        $osId = (int)($query['os_id'] ?? 0);
        $clienteOs = (int)($query['cliente_id'] ?? 0);
        $associadosMapa = $osId ? equipAssociadosOs($conn, $osId) : [];
        if ($osId && !$clienteOs) {
            $rOs = maposApiRequest($db, $cfg, $ctxFull, 'GET', "os/{$osId}");
            if ($rOs['ok']) {
                $os = is_array($rOs['data']['data'] ?? null) ? $rOs['data']['data'] : [];
                $clienteOs = (int)(equipResumoOs($os, $osId)['cliente_id'] ?? 0);
            }
        }
        $where = []; $params = [];
        if ($busca !== '') {
            $like = '%' . $busca . '%';
            $eqCols = equipColunas($conn, 'equipamentos');
            $alvos = [];
            foreach (['equipamento', 'modelo', 'num_serie'] as $coluna) {
                if (isset($eqCols[$coluna])) { $alvos[] = "e.`{$eqCols[$coluna]}` LIKE ?"; $params[] = $like; }
            }
            $maCols = equipColunas($conn, 'marcas');
            if (isset($maCols['marca'])) { $alvos[] = "m.`{$maCols['marca']}` LIKE ?"; $params[] = $like; }
            $alvos[] = 'x.imei LIKE ?'; $params[] = $like;
            $imeiDigitos = preg_replace('/\D+/', '', $busca) ?? '';
            if ($imeiDigitos !== '' && $imeiDigitos !== $busca) {
                $alvos[] = "REPLACE(REPLACE(REPLACE(COALESCE(x.imei,''),' ',''),'-',''),'.','') LIKE ?";
                $params[] = '%' . $imeiDigitos . '%';
            }
            $clCols = equipColunas($conn, 'clientes');
            foreach (['nomecliente', 'nome', 'name'] as $coluna) {
                if (isset($clCols[$coluna])) { $alvos[] = "c.`{$clCols[$coluna]}` LIKE ?"; $params[] = $like; break; }
            }
            if ($alvos) $where[] = '(' . implode(' OR ', $alvos) . ')';
        }
        $limite = max(1, min(100, (int)($query['limite'] ?? 50)));
        $sql = equipSelectSql($conn, $p)
             . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
             . ' ORDER BY e.`' . equipColunas($conn, 'equipamentos')['idequipamentos'] . '` DESC LIMIT ' . $limite;
        $equipamentos = [];
        foreach (equipDbAll($conn, $sql, $params) as $row) {
            $eq = equipNormalizar($row);
            $eq['associado_os'] = isset($associadosMapa[$eq['id']]);
            if ($eq['associado_os']) {
                $eq['relacao_os'] = 'associado';
                $eq = array_merge($eq, $associadosMapa[$eq['id']]);
            } elseif ($clienteOs && (int)($eq['cliente_id'] ?? 0) === $clienteOs) {
                $eq['relacao_os'] = 'cliente_os';
            } elseif ($eq['proprietario_tipo'] === 'cliente' && !empty($eq['cliente_id'])) {
                $eq['relacao_os'] = 'outro_cliente';
            } else {
                $eq['relacao_os'] = 'empresa';
            }
            $equipamentos[] = $eq;
        }
        return [200, ['equipamentos' => $equipamentos, 'cliente_os_id' => $clienteOs ?: null]];
    }
    case 'equipamentos/criar_e_associar_os': {
        // Novo equipamento a partir da aba da OS: nasce vinculado ao
        // cliente da OS e já associado a ela (uma transação).
        $osId = (int)($body['os_id'] ?? 0);
        if (!$osId) return $err('os_id obrigatório.');
        $rOs = maposApiRequest($db, $cfg, $ctxFull, 'GET', "os/{$osId}");
        if (!$rOs['ok']) return equipErroApi($rOs, 'OS #' . $osId . ' não encontrada na base');
        $os = is_array($rOs['data']['data'] ?? null) ? $rOs['data']['data'] : [];
        $resumoOs = equipResumoOs($os, $osId);
        $clienteOs = (int)($resumoOs['cliente_id'] ?? 0);
        if (!$clienteOs) return $err('A OS #' . $osId . ' não tem cliente identificado na base.');
        $validado = $camposDoBody([]);
        if (!isset($validado['ok'])) return $validado;
        $c = $validado['campos'];
        if (!$c['equipamento']) return $err('equipamento obrigatório.');
        // O proprietário é sempre o cliente da OS, venha o que vier da tela.
        $c['proprietario_tipo'] = 'cliente';
        $c['cliente_id'] = $clienteOs;
        if (!isset($body['status'])) $c['status'] = 'em_manutencao';
        $dup = $duplicado($c['imei'], $c['num_serie'], 0);
        if ($dup) return $conflito($dup);
        $defeito = trim((string)($body['defeito_declarado'] ?? $body['defeito'] ?? '')) ?: null;
        $defeitoEncontrado = trim((string)($body['defeito_encontrado'] ?? '')) ?: null;
        $conn->query('START TRANSACTION');
        try {
            $id = equipGravarNativo($conn, null, [
                'equipamento' => $c['equipamento'], 'num_serie' => $c['num_serie'],
                'modelo' => $c['modelo'], 'cor' => $c['cor'], 'descricao' => $c['descricao'],
                'tensao' => $c['tensao'], 'potencia' => $c['potencia'], 'voltagem' => $c['voltagem'],
                'data_fabricacao' => $c['data_fabricacao'],
                'marcas_id' => equipMarcaId($conn, $c['marca']),
                'clientes_id' => $clienteOs,
            ]);
            equipGravarExt($conn, $p, $id, $c);
            equipHistorico($conn, $p, $id, 'criado',
                'Equipamento cadastrado na aba da OS #' . $osId . ' para '
                . ($resumoOs['cliente_nome'] ?: ('cliente #' . $clienteOs))
                . ' (status ' . $c['status'] . ').', $usuarioId ?: null);
            equipAssociarOsNativo($conn, $id, $osId, $defeito, $defeitoEncontrado);
            equipVincular($conn, $p, $id, 'os', $osId, 'manutencao', $usuarioId ?: null);
            equipHistorico($conn, $p, $id, 'associado_os',
                'Associado à OS #' . $osId . ($defeito ? ' — defeito declarado: ' . $defeito : '') . '.',
                $usuarioId ?: null);
            $conn->query('COMMIT');
        } catch (Throwable $e) {
            $conn->query('ROLLBACK');
            throw $e;
        }
        return [201, ['equipamento' => equipBuscar($conn, $p, $id), 'id' => $id, 'os_id' => $osId]];
    }
    case 'equipamentos/criar_os': {
        $id = (int)($body['equipamento_id'] ?? $body['id'] ?? 0);
        if (!$id) return $err('equipamento_id obrigatório.');
        $equip = equipBuscar($conn, $p, $id);
        if (!$equip) return $err('Equipamento não encontrado.', 404);
        $clienteId = (int)($body['cliente_id'] ?? $equip['cliente_id'] ?? 0);
        if (!$clienteId) return $err('cliente_id obrigatório para criar a OS (equipamento sem cliente vinculado).');
        $defeito = trim((string)($body['defeito'] ?? $body['descricao'] ?? $body['defeito_declarado'] ?? ''));
        $descricaoProduto = trim((string)($body['descricao_produto'] ?? '')) ?: equipRotulo($equip);
        $dataFinal = equipDataValida($body['data_final'] ?? null)
            ?: date('Y-m-d', strtotime('+7 days'));
        $corpo = [
            'cliente_id' => $clienteId,
            'data_final' => $dataFinal,
            'descricao_produto' => mb_substr($descricaoProduto, 0, 20000),
            'observacoes' => '[Equipamentos] OS do equipamento #' . $id . ' — ' . equipRotulo($equip) . '.',
        ];
        if ($defeito !== '') $corpo['defeito'] = mb_substr($defeito, 0, 20000);
        if ($usuarioId > 0) $corpo['tecnico_id'] = $usuarioId;
        $rOs = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'os', $corpo);
        $osId = (int)($rOs['data']['data']['id'] ?? 0);
        if (!$rOs['ok'] || !$osId) return equipErroApi($rOs, 'Falha ao criar a OS na base');
        $conn->query('START TRANSACTION');
        try {
            equipAssociarOsNativo($conn, $id, $osId, $defeito !== '' ? $defeito : null);
            equipVincular($conn, $p, $id, 'os', $osId, 'manutencao', $usuarioId ?: null);
            equipGravarExt($conn, $p, $id, [
                'proprietario_tipo' => 'cliente', 'tipo' => $equip['tipo'],
                'status' => 'em_manutencao',
            ]);
            equipGravarNativo($conn, $id, ['clientes_id' => $clienteId]);
            equipHistorico($conn, $p, $id, 'os_criada',
                'OS #' . $osId . ' criada' . ($defeito !== '' ? ' — defeito: ' . $defeito : '') . '.',
                $usuarioId ?: null);
            $conn->query('COMMIT');
        } catch (Throwable $e) {
            $conn->query('ROLLBACK');
            throw $e;
        }
        return [201, ['os_id' => $osId, 'equipamento_id' => $id,
                      'equipamento' => equipBuscar($conn, $p, $id)]];
    }

    case 'equipamentos/criar_venda':
    case 'equipamentos/associar_venda': {
        $id = (int)($body['equipamento_id'] ?? $body['id'] ?? 0);
        if (!$id) return $err('equipamento_id obrigatório.');
        $equip = equipBuscar($conn, $p, $id);
        if (!$equip) return $err('Equipamento não encontrado.', 404);
        if (in_array($equip['status'], ['vendido', 'entregue'], true)) {
            return $conflito('Equipamento já está ' . $equip['status'] . '; venda duplicada bloqueada.');
        }
        $avisos = [];
        $garantiaAte = equipDataValida($body['garantia_ate'] ?? null) ?: $equip['garantia_ate'];
        if (!$garantiaAte && (int)$config['garantia_meses'] > 0) {
            $garantiaAte = date('Y-m-d', strtotime('+' . (int)$config['garantia_meses'] . ' months'));
        }
        if ($route === 'equipamentos/associar_venda') {
            $vendaId = (int)($body['venda_id'] ?? 0);
            if (!$vendaId) return $err('venda_id obrigatório.');
            $rVenda = maposApiRequest($db, $cfg, $ctxFull, 'GET', "vendas/{$vendaId}");
            if (!$rVenda['ok']) return equipErroApi($rVenda, 'Venda #' . $vendaId . ' não encontrada na base');
            $venda = is_array($rVenda['data']['data'] ?? null) ? $rVenda['data']['data'] : [];
            $clienteId = (int)($body['cliente_id'] ?? $venda['cliente']['id'] ?? $venda['cliente_id'] ?? $equip['cliente_id'] ?? 0);
            $totalCentavos = (int)($body['preco_centavos'] ?? $body['preco_venda_centavos']
                ?? ($equip['preco_venda_centavos'] ?: pdvDecimalCentavos($venda['totais']['total'] ?? $venda['total'] ?? 0)));
        } else {
            $clienteId = (int)($body['cliente_id'] ?? 0);
            if (!$clienteId) return $err('cliente_id obrigatório para vender o equipamento.');
            $totalCentavos = (int)($body['preco_centavos'] ?? $body['preco_venda_centavos']
                ?? $equip['preco_venda_centavos']);
            if ($totalCentavos < 0) return $err('preco_centavos não pode ser negativo.');
            // Venda sem produto vinculado nascia zerada/sem item na
            // base: bloqueia e orienta (vincular produto aqui mesmo
            // pelo body ou no cadastro). Nada é criado.
            $produtoVendaId = (int)($body['produto_id'] ?? $equip['produto_id'] ?? 0);
            if (!$produtoVendaId) {
                return [409, ['code' => 'SEM_PRODUTO_VINCULADO',
                    'message' => 'Equipamento sem produto vinculado: a venda nasceria sem item e zerada na base. '
                        . 'Vincule um produto ao equipamento (campo produto_id) e tente de novo — nenhuma venda foi criada.']];
            }
            if ($totalCentavos === 0 && empty($body['confirmar_valor_zero'])) {
                return [422, ['code' => 'VALOR_ZERO',
                    'message' => 'Preço de venda zerado: informe o preço ou confirme a venda por R$ 0,00 (confirmar_valor_zero). Nenhuma venda foi criada.']];
            }
            if ($produtoVendaId !== (int)($equip['produto_id'] ?? 0)) {
                equipGravarExt($conn, $p, $id, ['produto_id' => $produtoVendaId]);
                $equip['produto_id'] = $produtoVendaId;
            }
            $corpo = [
                'cliente_id' => $clienteId,
                'status' => 'Aberto',
                'observacoes' => '[Equipamentos] Venda do equipamento #' . $id . ' — ' . equipRotulo($equip)
                    . '. Valor: R$ ' . number_format($totalCentavos / 100, 2, ',', '.')
                    . ($garantiaAte ? '. Garantia até ' . date('d/m/Y', strtotime($garantiaAte)) : '') . '.',
            ];
            if ($usuarioId > 0) $corpo['vendedor_id'] = $usuarioId;
            if ((int)$config['garantia_meses'] > 0) {
                $corpo['garantia_dias'] = (int)$config['garantia_meses'] * 30;
            }
            $rVenda = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'vendas', $corpo);
            $vendaId = (int)($rVenda['data']['data']['id'] ?? 0);
            if (!$rVenda['ok'] || !$vendaId) return equipErroApi($rVenda, 'Falha ao criar a venda na base');
            if (!empty($equip['produto_id'])) {
                // Item na venda: baixa o estoque do produto e dá total à venda.
                $rItem = maposApiRequest($db, $cfg, $ctxFull, 'POST', "vendas/{$vendaId}/produtos", [
                    'produto_id' => (int)$equip['produto_id'], 'quantidade' => 1,
                    'preco' => pdvCentavosDecimal($totalCentavos),
                ]);
                if (!$rItem['ok']) {
                    $rCanc = maposApiRequest($db, $cfg, $ctxFull, 'PATCH', "vendas/{$vendaId}",
                        ['status' => 'Cancelado']);
                    return [$rItem['status'] >= 400 ? $rItem['status'] : 502,
                        ['code' => 'MAPOS_API_ERROR',
                         'message' => 'A base recusou o produto vinculado na venda (HTTP ' . $rItem['status'] . '). '
                             . ($rCanc['ok'] ? 'A venda criada foi cancelada; o equipamento não foi marcado como vendido.'
                                             : 'ATENÇÃO: não foi possível cancelar a venda #' . $vendaId . ' na base; verifique manualmente.'),
                         'venda_id' => $vendaId, 'base_error' => $rItem['data']]];
                }
                $totalBase = pdvDecimalCentavos($rItem['data']['data']['totais']['total'] ?? 0);
                if ($totalBase > 0) $totalCentavos = $totalBase;
            }
        }
        $conn->query('START TRANSACTION');
        try {
            equipVincular($conn, $p, $id, 'venda', $vendaId, 'venda', $usuarioId ?: null);
            if ($clienteId && ($equip['proprietario_tipo'] !== 'cliente'
                    || (int)($equip['cliente_id'] ?? 0) !== $clienteId)) {
                // Empresa (ou outro cliente) -> cliente da venda, com
                // histórico de transferência (relatório de transferências).
                $rCli = maposApiRequest($db, $cfg, $ctxFull, 'GET', "clientes/{$clienteId}");
                $nomeClienteVenda = $rCli['ok']
                    ? (string)($rCli['data']['data']['nome'] ?? '') : '';
                equipPassarParaCliente($conn, $p, $equip, $clienteId,
                    $nomeClienteVenda !== '' ? $nomeClienteVenda : null,
                    'venda #' . $vendaId, $usuarioId ?: null);
            }
            $ext = ['proprietario_tipo' => 'cliente', 'tipo' => $equip['tipo'],
                    'status' => 'vendido', 'garantia_ate' => $garantiaAte];
            if ($totalCentavos > 0) $ext['preco_venda_centavos'] = $totalCentavos;
            equipGravarExt($conn, $p, $id, $ext);
            if ($clienteId) equipGravarNativo($conn, $id, ['clientes_id' => $clienteId]);
            equipHistorico($conn, $p, $id, 'vendido',
                'Vendido na venda #' . $vendaId . ' por R$ '
                . number_format($totalCentavos / 100, 2, ',', '.')
                . ($garantiaAte ? '; garantia até ' . date('d/m/Y', strtotime($garantiaAte)) : '') . '.',
                $usuarioId ?: null);
            $conn->query('COMMIT');
        } catch (Throwable $e) {
            $conn->query('ROLLBACK');
            throw $e;
        }
        return [$route === 'equipamentos/criar_venda' ? 201 : 200, [
            'venda_id' => $vendaId, 'equipamento_id' => $id,
            'total_centavos' => $totalCentavos, 'garantia_ate' => $garantiaAte,
            'avisos' => $avisos, 'equipamento' => equipBuscar($conn, $p, $id),
        ]];
    }
    case 'equipamentos/clientes':
    case 'equipamentos/os':
    case 'equipamentos/vendas': {
        $recurso = substr($route, strlen('equipamentos/'));
        $busca = trim((string)($query['busca'] ?? ''));
        $limite = max(1, min(100, (int)($query['limite'] ?? 30)));
        $path = $recurso . '?pagina=1&por_pagina=' . $limite
            . ($busca !== '' ? '&busca=' . urlencode(mb_substr($busca, 0, 100)) : '');
        $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', $path);
        if (!$r['ok']) return equipErroApi($r, 'Falha ao listar ' . $recurso . ' na base');
        $lista = pdvListaApi($r);
        if (!$lista && ctype_digit($busca) && $recurso !== 'clientes') {
            $r2 = maposApiRequest($db, $cfg, $ctxFull, 'GET', $recurso . '/' . (int)$busca);
            if ($r2['ok']) $lista = pdvListaApi($r2);
        }
        $saida = [];
        foreach ($lista as $item) {
            if ($recurso === 'clientes') {
                $saida[] = ['id' => (int)($item['id'] ?? 0), 'nome' => (string)($item['nome'] ?? ''),
                            'documento' => isset($item['documento']) && $item['documento'] !== null ? (string)$item['documento'] : null];
            } elseif ($recurso === 'os') {
                $resumo = pdvOsResumo($item);
                $saida[] = ['id' => $resumo['id'], 'numero' => $resumo['numero'],
                            'cliente_id' => $resumo['cliente_id'], 'cliente_nome' => $resumo['cliente_nome'],
                            'status' => $resumo['status'], 'etapa' => $resumo['etapa'],
                            'descricao_produto' => $resumo['descricao_produto'],
                            'data_final' => $resumo['data_final'],
                            'rotulo' => 'OS #' . $resumo['id']
                                . ($resumo['cliente_nome'] ? ' — ' . $resumo['cliente_nome'] : '')
                                . ($resumo['status'] !== '' ? ' (' . $resumo['status'] . ')' : '')];
            } else {
                $vendaId = (int)($item['id'] ?? 0);
                $clienteNome = isset($item['cliente']['nome']) ? (string)$item['cliente']['nome'] : null;
                $saida[] = ['id' => $vendaId, 'numero' => '#' . $vendaId,
                            'cliente_id' => isset($item['cliente']['id']) ? (int)$item['cliente']['id'] : null,
                            'cliente_nome' => $clienteNome,
                            'status' => (string)($item['status'] ?? ''),
                            'total_centavos' => pdvDecimalCentavos($item['totais']['total'] ?? $item['total'] ?? 0),
                            'data_venda' => $item['data_venda'] ?? null,
                            'rotulo' => 'Venda #' . $vendaId
                                . ($clienteNome ? ' — ' . $clienteNome : '')
                                . (!empty($item['status']) ? ' (' . $item['status'] . ')' : '')];
            }
        }
        // Pagar Depois implantado: termômetro+saldo no seletor de cliente.
        if ($recurso === 'clientes' && crediarioInstalado($db, $instId)) {
            ensureCrediarioSchema($conn, $p);
            $saida = crediarioEnriquecerClientes($conn, $p, crediarioConfig($db, $inst), $saida);
        }
        $payload = [$recurso => $saida];
        if ($recurso === 'os') $payload['ordens'] = $saida;
        return [200, $payload];
    }
    case 'equipamentos/relatorios': {
        $dias = max(1, min(365, (int)($query['dias'] ?? 30)));
        $todos = array_map('equipNormalizar',
            equipDbAll($conn, equipSelectSql($conn, $p) . ' ORDER BY e.`' . equipColunas($conn, 'equipamentos')['idequipamentos'] . '` DESC LIMIT 2000'));
        $vinculosPorEquip = [];
        foreach (equipDbAll($conn, "SELECT * FROM `{$p}equipamentos_vinculos` ORDER BY id") as $v) {
            $vinculosPorEquip[(int)$v['equipamento_id']][] = $v;
        }
        $osNativasPorEquip = [];
        $colsOs = equipColunas($conn, 'equipamentos_os');
        if (isset($colsOs['equipamentos_id'], $colsOs['os_id'])) {
            foreach (equipDbAll($conn, "SELECT `{$colsOs['equipamentos_id']}` AS equipamento_id,
                         `{$colsOs['os_id']}` AS os_id FROM `equipamentos_os`") as $row) {
                $osNativasPorEquip[(int)$row['equipamento_id']][] = (int)$row['os_id'];
            }
        }
        $porStatus = array_fill_keys(equipamentosStatusValidos(), 0);
        $porProprietario = ['empresa' => 0, 'cliente' => 0];
        $porTipo = array_fill_keys($config['tipos'], 0);
        $porCliente = [];
        $emManutencao = []; $vendidosPeriodo = []; $garantiaVencendo = []; $semVinculo = [];
        $hoje = new DateTimeImmutable('today');
        $corte = $hoje->modify('-' . $dias . ' days');
        foreach ($todos as $equip) {
            $porStatus[$equip['status']]++;
            $porProprietario[$equip['proprietario_tipo']]++;
            $porTipo[$equip['tipo']] = ($porTipo[$equip['tipo']] ?? 0) + 1;
            if ($equip['cliente_nome']) {
                $porCliente[$equip['cliente_nome']] = ($porCliente[$equip['cliente_nome']] ?? 0) + 1;
            }
            $vinculos = $vinculosPorEquip[$equip['id']] ?? [];
            $ultimaOs = null; $ultimaVenda = null;
            foreach ($vinculos as $v) {
                if ($v['vinculo_tipo'] === 'os') $ultimaOs = $v;
                if ($v['vinculo_tipo'] === 'venda') $ultimaVenda = $v;
            }
            if ($equip['status'] === 'em_manutencao') {
                $desde = $ultimaOs['criado_em'] ?? $equip['atualizado_em'] ?? $equip['criado_em'];
                $diasParado = $desde
                    ? max(0, -(int)$hoje->diff(new DateTimeImmutable(substr((string)$desde, 0, 10)))->format('%r%a'))
                    : 0;
                $emManutencao[] = ['id' => $equip['id'], 'equipamento' => $equip['equipamento'],
                    'cliente_nome' => $equip['cliente_nome'], 'dias' => $diasParado,
                    'os_id' => $ultimaOs ? (int)$ultimaOs['vinculo_id']
                        : (($osNativasPorEquip[$equip['id']] ?? []) ? end($osNativasPorEquip[$equip['id']]) : null)];
            }
            if (in_array($equip['status'], ['vendido', 'entregue'], true)) {
                $quando = $ultimaVenda['criado_em'] ?? $equip['atualizado_em'] ?? $equip['criado_em'];
                if ($quando && new DateTimeImmutable(substr((string)$quando, 0, 10)) >= $corte) {
                    $vendidosPeriodo[] = ['id' => $equip['id'], 'equipamento' => $equip['equipamento'],
                        'cliente_nome' => $equip['cliente_nome'],
                        'preco_venda_centavos' => $equip['preco_venda_centavos'],
                        'venda_id' => $ultimaVenda ? (int)$ultimaVenda['vinculo_id'] : null,
                        'criado_em' => $quando];
                }
            }
            if ($equip['garantia_ate']) {
                $restantes = (int)$hoje->diff(new DateTimeImmutable($equip['garantia_ate']))->format('%r%a');
                if ($restantes >= 0 && $restantes <= $dias) {
                    $garantiaVencendo[] = ['id' => $equip['id'], 'equipamento' => $equip['equipamento'],
                        'garantia_ate' => $equip['garantia_ate'], 'dias_restantes' => $restantes];
                }
            }
            if (!$vinculos && empty($osNativasPorEquip[$equip['id']])) {
                $semVinculo[] = ['id' => $equip['id'], 'equipamento' => $equip['equipamento'],
                                 'status' => $equip['status']];
            }
        }
        arsort($porCliente);
        // Transferências de proprietário no período (evento 'transferido':
        // empresa->cliente ao associar OS/venda e cliente->cliente na aba).
        $eqColsRel = equipColunas($conn, 'equipamentos');
        $nomeEqCol = isset($eqColsRel['equipamento'])
            ? "e.`{$eqColsRel['equipamento']}`" : "''";
        $transferenciasPeriodo = [];
        foreach (equipDbAll($conn, "SELECT h.equipamento_id, h.detalhe, h.criado_em,
                        {$nomeEqCol} AS equipamento
                     FROM `{$p}equipamentos_historico` h
                     LEFT JOIN `equipamentos` e
                       ON e.`{$eqColsRel['idequipamentos']}` = h.equipamento_id
                     WHERE h.evento = 'transferido'
                       AND h.criado_em >= DATE_SUB(NOW(), INTERVAL ? DAY)
                     ORDER BY h.id DESC LIMIT 200", [$dias]) as $h) {
            $transferenciasPeriodo[] = [
                'id' => (int)$h['equipamento_id'],
                'equipamento_id' => (int)$h['equipamento_id'],
                'equipamento' => (string)($h['equipamento'] ?? ''),
                'detalhe' => $h['detalhe'] ?? null,
                'criado_em' => $h['criado_em'] ?? null,
            ];
        }
        $mapa = fn(array $m, string $chave) => array_map(
            fn($k, $total) => [$chave => $k, 'total' => $total], array_keys($m), array_values($m));
        return [200, [
            'periodo_dias' => $dias,
            'total_equipamentos' => count($todos),
            'por_status' => $mapa($porStatus, 'status'),
            'por_proprietario' => $mapa($porProprietario, 'proprietario_tipo'),
            'por_tipo' => $mapa($porTipo, 'tipo'),
            'em_manutencao' => $emManutencao,
            'vendidos_periodo' => $vendidosPeriodo,
            'garantia_vencendo' => $garantiaVencendo,
            'sem_vinculo' => $semVinculo,
            'transferencias_periodo' => $transferenciasPeriodo,
            'total_transferencias_periodo' => count($transferenciasPeriodo),
            'por_cliente' => array_map(
                fn($nome, $total) => ['cliente_nome' => $nome, 'total' => $total],
                array_keys($porCliente), array_values($porCliente)),
        ]];
    }
    case 'equipamentos/foto_adicionar': {
        $id = (int)($body['equipamento_id'] ?? $body['id'] ?? 0);
        if (!$id || !equipBuscar($conn, $p, $id)) return $err('Equipamento não encontrado.', 404);
        $mime = strtolower(trim((string)($body['mime'] ?? 'image/jpeg')));
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return $err('Foto deve ser JPEG, PNG ou WebP.');
        }
        $base64 = preg_replace('/^data:[^;]+;base64,/', '', trim((string)($body['foto_base64'] ?? '')));
        $binario = base64_decode((string)$base64, true);
        if ($binario === false || $binario === '') return $err('Foto vazia ou ilegível: tire/envie de novo.');
        if (strlen($binario) > 1200 * 1024) {
            return $err('Foto grande demais (máx. 1,2 MB): reduza a resolução da câmera e tente de novo.');
        }
        $assinatura = substr($binario, 0, 12);
        $confere = ($mime === 'image/jpeg' && str_starts_with($assinatura, "\xFF\xD8"))
            || ($mime === 'image/png' && str_starts_with($assinatura, "\x89PNG"))
            || ($mime === 'image/webp' && str_contains($assinatura, 'WEBP'));
        if (!$confere) return $err('O arquivo não é uma imagem ' . strtoupper(substr($mime, 6)) . ' válida.');
        $tipoFoto = in_array(($body['tipo'] ?? 'geral'), ['geral', 'antes', 'depois', 'defeito'], true)
            ? (string)$body['tipo'] : 'geral';
        $fotoId = equipDbExec($conn, "INSERT INTO `{$p}equipamentos_fotos`
            (equipamento_id, os_id, tipo, legenda, mime, foto_base64, bytes, usuario_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [$id, (int)($body['os_id'] ?? 0) ?: null, $tipoFoto,
             mb_substr(trim((string)($body['legenda'] ?? '')), 0, 190), $mime,
             base64_encode($binario), strlen($binario), $usuarioId ?: null]);
        equipHistorico($conn, $p, $id, 'foto_adicionada',
            'Foto adicionada (' . $tipoFoto . ')'
            . (trim((string)($body['legenda'] ?? '')) !== '' ? ': ' . trim((string)$body['legenda']) : '') . '.',
            $usuarioId ?: null);
        return [201, ['foto_id' => $fotoId, 'equipamento_id' => $id]];
    }
    case 'equipamentos/foto_excluir': {
        $fotoId = (int)($body['foto_id'] ?? $body['id'] ?? 0);
        $foto = $fotoId ? equipDbOne($conn,
            "SELECT id, equipamento_id FROM `{$p}equipamentos_fotos` WHERE id = ? LIMIT 1",
            [$fotoId]) : null;
        if (!$foto) return $err('Foto não encontrada.', 404);
        equipDbExec($conn, "DELETE FROM `{$p}equipamentos_fotos` WHERE id = ?", [$fotoId]);
        equipHistorico($conn, $p, (int)$foto['equipamento_id'], 'foto_excluida',
            'Foto #' . $fotoId . ' excluída da galeria.', $usuarioId ?: null);
        return [200, ['foto_id' => $fotoId, 'excluida' => true]];
    }
    case 'equipamentos/checklist_salvar': {
        // Checklist de entrada (acessórios/bloqueio/contas/testes),
        // ligado ao equipamento e, se houver, à OS/Bancada.
        $id = (int)($body['equipamento_id'] ?? $body['id'] ?? 0);
        if (!$id || !equipBuscar($conn, $p, $id)) return $err('Equipamento não encontrado.', 404);
        $padrao = ['acessorios_conferidos', 'sem_bloqueio_senha', 'contas_removidas',
            'tela_ok', 'bateria_ok', 'cameras_ok', 'botoes_ok', 'som_ok',
            'carrega_ok', 'wifi_ok'];
        $itensIn = is_array($body['itens'] ?? null) ? $body['itens'] : [];
        $itens = [];
        foreach ($padrao as $chaveCk) {
            $v = (string)($itensIn[$chaveCk] ?? 'na');
            $itens[$chaveCk] = in_array($v, ['ok', 'falha', 'na'], true) ? $v : 'na';
        }
        $osIdCk = (int)($body['os_id'] ?? 0) ?: null;
        $ckId = equipDbExec($conn, "INSERT INTO `{$p}equipamentos_checklist`
            (equipamento_id, os_id, itens_json, observacoes, usuario_id, usuario_nome)
            VALUES (?, ?, ?, ?, ?, ?)",
            [$id, $osIdCk, json_encode($itens, JSON_UNESCAPED_UNICODE),
             mb_substr(trim((string)($body['observacoes'] ?? '')), 0, 2000) ?: null,
             $usuarioId ?: null,
             mb_substr(trim((string)($body['usuario_nome'] ?? $query['usuario_nome'] ?? '')), 0, 120)]);
        $falhas = array_keys(array_filter($itens, fn($v) => $v === 'falha'));
        equipHistorico($conn, $p, $id, 'checklist_entrada',
            'Checklist de entrada registrado' . ($osIdCk ? ' (OS #' . $osIdCk . ')' : '')
            . ($falhas ? '; falhas: ' . implode(', ', $falhas) : '; sem falhas apontadas') . '.',
            $usuarioId ?: null);
        return [201, ['checklist_id' => $ckId, 'equipamento_id' => $id,
            'itens' => $itens, 'falhas' => $falhas]];
    }
    case 'equipamentos/inativar': {
        $id = (int)($body['equipamento_id'] ?? $body['id'] ?? 0);
        $motivo = mb_substr(trim((string)($body['motivo'] ?? '')), 0, 500);
        if ($motivo === '') return $err('Informe o motivo da inativação (fica no histórico).');
        $equip = $id ? equipBuscar($conn, $p, $id) : null;
        if (!$equip) return $err('Equipamento não encontrado.', 404);
        if ($equip['status'] === 'inativo') return $conflito('Equipamento já está inativo.');
        equipGravarExt($conn, $p, $id, ['status' => 'inativo',
            'proprietario_tipo' => $equip['proprietario_tipo'], 'tipo' => $equip['tipo']]);
        try {
            equipDbExec($conn, "UPDATE `{$p}equipamentos_ext` SET inativo_motivo = ?
                WHERE equipamento_id = ?", [$motivo, $id]);
        } catch (Throwable $e) { /* coluna nova: historico guarda o motivo */ }
        equipHistorico($conn, $p, $id, 'inativado',
            'Inativado (antes: ' . $equip['status'] . '). Motivo: ' . $motivo,
            $usuarioId ?: null);
        return [200, ['equipamento' => equipBuscar($conn, $p, $id)]];
    }
    case 'equipamentos/duplicar': {
        $id = (int)($body['equipamento_id'] ?? $body['id'] ?? 0);
        $origem = $id ? equipBuscar($conn, $p, $id) : null;
        if (!$origem) return $err('Equipamento não encontrado.', 404);
        // Cópia sem IMEI/série (únicos) e sem vínculos/fotos/checklist.
        $conn->query('START TRANSACTION');
        try {
            $novoId = equipGravarNativo($conn, null, [
                'equipamento' => $origem['equipamento'], 'num_serie' => null,
                'modelo' => $origem['modelo'], 'cor' => $origem['cor'],
                'descricao' => $origem['descricao'], 'tensao' => $origem['tensao'],
                'potencia' => $origem['potencia'], 'voltagem' => $origem['voltagem'],
                'data_fabricacao' => $origem['data_fabricacao'],
                'marcas_id' => $origem['marca_id'],
                'clientes_id' => $origem['cliente_id'],
            ]);
            equipGravarExt($conn, $p, $novoId, [
                'proprietario_tipo' => $origem['proprietario_tipo'],
                'tipo' => $origem['tipo'], 'imei' => null,
                'capacidade' => $origem['capacidade'],
                'estado_conservacao' => $origem['estado_conservacao'],
                'acessorios' => $origem['acessorios'],
                'status' => $origem['proprietario_tipo'] === 'cliente'
                    ? 'em_manutencao' : 'em_estoque',
                'preco_venda_centavos' => $origem['preco_venda_centavos'],
                'custo_centavos' => $origem['custo_centavos'],
                'garantia_ate' => $origem['garantia_ate'],
                'produto_id' => $origem['produto_id'],
                'observacoes' => $origem['observacoes'],
            ]);
            equipHistorico($conn, $p, $novoId, 'criado',
                'Duplicado do equipamento #' . $id . ' (IMEI/série não copiados).',
                $usuarioId ?: null);
            $conn->query('COMMIT');
        } catch (Throwable $e) {
            $conn->query('ROLLBACK');
            throw $e;
        }
        return [201, ['equipamento' => equipBuscar($conn, $p, $novoId), 'id' => $novoId,
            'avisos' => ['Equipamento duplicado sem IMEI/nº de série: informe os do novo aparelho.']]];
    }
    case 'equipamentos/excluir': {
        $id = (int)($body['equipamento_id'] ?? $body['id'] ?? 0);
        $motivo = mb_substr(trim((string)($body['motivo'] ?? '')), 0, 500);
        if ($motivo === '') return $err('Informe o motivo da exclusão.');
        $equip = $id ? equipBuscar($conn, $p, $id) : null;
        if (!$equip) return $err('Equipamento não encontrado.', 404);
        $vinculos = equipDbOne($conn, "SELECT COUNT(*) AS n FROM `{$p}equipamentos_vinculos`
            WHERE equipamento_id = ?", [$id]);
        $colsOsEx = equipColunas($conn, 'equipamentos_os');
        $osNativas = 0;
        if (isset($colsOsEx['equipamentos_id'])) {
            $osNativas = (int)(equipDbOne($conn,
                "SELECT COUNT(*) AS n FROM `equipamentos_os` WHERE `{$colsOsEx['equipamentos_id']}` = ?",
                [$id])['n'] ?? 0);
        }
        if ((int)($vinculos['n'] ?? 0) > 0 || $osNativas > 0
                || in_array($equip['status'], ['vendido', 'entregue'], true)) {
            return $conflito('Equipamento com vínculo de OS/venda não pode ser excluído '
                . '(histórico/financeiro). Inative com motivo em vez de excluir.');
        }
        $conn->query('START TRANSACTION');
        try {
            equipDbExec($conn, "DELETE FROM `{$p}equipamentos_fotos` WHERE equipamento_id = ?", [$id]);
            equipDbExec($conn, "DELETE FROM `{$p}equipamentos_checklist` WHERE equipamento_id = ?", [$id]);
            equipDbExec($conn, "DELETE FROM `{$p}equipamentos_ext` WHERE equipamento_id = ?", [$id]);
            equipDbExec($conn, "DELETE FROM `{$p}equipamentos_historico` WHERE equipamento_id = ?", [$id]);
            $eqColsEx = equipColunas($conn, 'equipamentos');
            equipDbExec($conn, "DELETE FROM `equipamentos` WHERE `{$eqColsEx['idequipamentos']}` = ?", [$id]);
            $conn->query('COMMIT');
        } catch (Throwable $e) {
            $conn->query('ROLLBACK');
            throw $e;
        }
        error_log('[equipamentos] excluido #' . $id . ' por usuario ' . $usuarioId . ': ' . $motivo);
        return [200, ['equipamento_id' => $id, 'excluido' => true]];
    }
    case 'equipamentos/exportar': {
        $formato = strtolower(trim((string)($query['formato'] ?? 'csv')));
        if (!in_array($formato, ['csv', 'xls'], true)) {
            return $err('Formato inválido: use csv ou xls.');
        }
        $todos = array_map('equipNormalizar', equipDbAll($conn,
            equipSelectSql($conn, $p) . ' ORDER BY e.`'
            . equipColunas($conn, 'equipamentos')['idequipamentos'] . '` DESC LIMIT 5000'));
        $cab = ['ID', 'Equipamento', 'Marca', 'Modelo', 'Tipo', 'IMEI', 'Nº de série',
            'Proprietário', 'Cliente', 'Status', 'Custo (R$)', 'Preço venda (R$)',
            'Garantia até'];
        $linhas = [];
        foreach ($todos as $e) {
            $linhas[] = [$e['id'], $e['equipamento'], $e['marca'] ?? '', $e['modelo'] ?? '',
                $e['tipo'], $e['imei'] ?? '', $e['num_serie'] ?? '',
                $e['proprietario_tipo'], $e['cliente_nome'] ?? '', $e['status'],
                number_format($e['custo_centavos'] / 100, 2, ',', ''),
                number_format($e['preco_venda_centavos'] / 100, 2, ',', ''),
                $e['garantia_ate'] ?? ''];
        }
        if ($formato === 'csv') {
            $conteudo = "\xEF\xBB\xBF" . implode(';', $cab) . "\r\n";
            foreach ($linhas as $l) {
                $conteudo .= implode(';', array_map(
                    fn($v) => '"' . str_replace('"', '""', (string)$v) . '"', $l)) . "\r\n";
            }
            $mime = 'text/csv; charset=utf-8';
        } else {
            $conteudo = '<html><head><meta charset="utf-8"></head><body><table border="1"><tr>'
                . implode('', array_map(fn($c) => '<th>' . htmlspecialchars($c) . '</th>', $cab))
                . '</tr>';
            foreach ($linhas as $l) {
                $conteudo .= '<tr>' . implode('', array_map(
                    fn($v) => '<td>' . htmlspecialchars((string)$v) . '</td>', $l)) . '</tr>';
            }
            $conteudo .= '</table></body></html>';
            $mime = 'application/vnd.ms-excel';
        }
        return [200, ['arquivo' => ['nome' => 'equipamentos-' . date('Y-m-d') . '.' . $formato,
            'mime' => $mime, 'formato' => $formato,
            'conteudo_base64' => base64_encode($conteudo)]]];
    }
    case 'equipamentos/config': {
        if ($method === 'POST') {
            $entrada = is_array($body['config'] ?? null) ? $body['config'] : $body;
            if (array_key_exists('tipos', $entrada)) {
                $tipos = array_values(array_unique(array_filter(array_map(
                    fn($t) => mb_substr(trim((string)$t), 0, 40), (array)$entrada['tipos']))));
                if (!$tipos) return $err('tipos não pode ficar vazio.');
                equipSalvarConfigChave($conn, $p, 'tipos', $tipos);
            }
            if (array_key_exists('status_lista', $entrada)) {
                $statusLista = array_values(array_intersect(
                    array_map('strval', (array)$entrada['status_lista']), equipamentosStatusValidos()));
                if (!$statusLista) return $err('status_lista deve conter ao menos um status válido.');
                equipSalvarConfigChave($conn, $p, 'status_lista', $statusLista);
            }
            if (array_key_exists('garantia_meses', $entrada)) {
                $meses = (int)$entrada['garantia_meses'];
                if ($meses < 0 || $meses > 120) return $err('garantia_meses deve ficar entre 0 e 120.');
                equipSalvarConfigChave($conn, $p, 'garantia_meses', $meses);
            }
            if (array_key_exists('exigir_imei_celular', $entrada)) {
                equipSalvarConfigChave($conn, $p, 'exigir_imei_celular', !empty($entrada['exigir_imei_celular']));
            }
            $config = equipLerConfig($conn, $p);
        }
        return [200, array_merge($config, ['config' => $config])];
    }
    }
    } catch (Throwable $e) {
        return [500, ['code' => 'INTERNAL', 'message' => 'Erro tratado no Painel: ' . $e->getMessage()]];
    } finally {
        $conn->close();
    }
    return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de Equipamentos não encontrada.']];
}
