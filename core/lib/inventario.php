<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: inventario
 * Inventário e Auditoria (contagem, importação/exportação de arquivos, API).
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */


/* =====================================================================
 * Inventário e Auditoria via Painel (backend das rotas inventario/*)
 * — módulo mapos-inventario-auditoria v1.0.0. Contagem física de
 * estoque em dois modos: "lista" (balanço nasce com todos os produtos
 * e o estoque do sistema fotografado; preenche a contagem de cada um)
 * e "livre" (bipa/digita EAN ou ID e soma; só os contados entram).
 * Fechar a contagem é a VERIFICAÇÃO: calcula divergências (faltando/
 * sobrando, em quantidade e em valor de custo/venda) e congela os
 * limites vigentes. O ajuste de estoque SÓ acontece depois da
 * aprovação de um admin da base (reconferido no banco da base, nunca
 * pela flag do navegador); divergência acima do limite configurável
 * (valor de custo e/ou quantidade) exige uma SEGUNDA aprovação, de
 * OUTRO admin. Aplicar é passo explícito, idempotente e retomável
 * item a item (delta sobre o estoque atual, preservando movimentos
 * feitos durante a contagem; estoque nunca fica negativo — a APIv2
 * recusa e o item fica pendente com aviso).
 *
 * Dados próprios: app_inventario_* no banco da base, só pelo Painel.
 * Produtos: leitura controlada do Painel (EAN/ID/busca e fotografia
 * do estoque); ESCRITA de estoque sempre pela APIv2 via Painel
 * (produtos/{id}/estoque, delta). A tela do módulo é só apresentação
 * e chama index.php?api=modulos&route=inventario/... com a chave da
 * instalação. Auditoria completa: quem criou/contou/fechou/aprovou
 * (1ª e 2ª)/recusou/aplicou, com antes/depois por item e histórico.
 * Contrato: docs/INVENTARIO-BACKEND.md.
 * ===================================================================== */

/** Garante tabelas próprias do módulo Inventário e Auditoria na base. */
function ensureInventarioSchema(mysqli|PmBaseDb $conn, string $prefix = 'app_'): void {
    $p = sanitizeMaposTablePrefix($prefix);
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}inventario_balancos` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `codigo` VARCHAR(32) NOT NULL DEFAULT '',
      `uuid` VARCHAR(64) NULL, `titulo` VARCHAR(190) NOT NULL DEFAULT '',
      `modo` VARCHAR(10) NOT NULL DEFAULT 'livre',
      `escopo` VARCHAR(20) NOT NULL DEFAULT 'produtos',
      `status` VARCHAR(32) NOT NULL DEFAULT 'contando',
      `observacoes` TEXT NULL,
      `total_itens` INT NOT NULL DEFAULT 0, `total_contados` INT NOT NULL DEFAULT 0,
      `total_divergentes` INT NOT NULL DEFAULT 0,
      `qtd_faltando` INT NOT NULL DEFAULT 0, `qtd_sobrando` INT NOT NULL DEFAULT 0,
      `valor_faltando_custo` DECIMAL(14,2) NOT NULL DEFAULT 0,
      `valor_sobrando_custo` DECIMAL(14,2) NOT NULL DEFAULT 0,
      `valor_faltando_venda` DECIMAL(14,2) NOT NULL DEFAULT 0,
      `valor_sobrando_venda` DECIMAL(14,2) NOT NULL DEFAULT 0,
      `exige_segunda_aprovacao` TINYINT(1) NOT NULL DEFAULT 0,
      `limite_valor_usado` DECIMAL(14,2) NOT NULL DEFAULT 0,
      `limite_qtd_usado` INT NOT NULL DEFAULT 0,
      `criado_por` INT NULL, `criado_por_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `fechado_por` INT NULL, `fechado_por_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `fechado_em` DATETIME NULL,
      `aprovado1_por` INT NULL, `aprovado1_por_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `aprovado1_em` DATETIME NULL,
      `aprovado2_por` INT NULL, `aprovado2_por_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `aprovado2_em` DATETIME NULL,
      `recusado_por` INT NULL, `recusado_por_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `recusado_em` DATETIME NULL, `recusa_motivo` VARCHAR(500) NOT NULL DEFAULT '',
      `aplicado_por` INT NULL, `aplicado_por_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `aplicado_em` DATETIME NULL, `recontagem_de_id` INT UNSIGNED NULL,
      `contagem_cega` TINYINT(1) NOT NULL DEFAULT 0,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_inventario_uuid` (`uuid`),
      KEY `idx_inventario_status` (`status`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}inventario_itens` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `balanco_id` INT UNSIGNED NOT NULL,
      `tipo_item` VARCHAR(15) NOT NULL DEFAULT 'produto',
      `produtos_id` INT NOT NULL DEFAULT 0, `equipamentos_id` INT NOT NULL DEFAULT 0,
      `descricao` VARCHAR(190) NOT NULL DEFAULT '',
      `codigo_barras` VARCHAR(70) NOT NULL DEFAULT '',
      `identificador` VARCHAR(120) NOT NULL DEFAULT '',
      `estoque_sistema` INT NOT NULL DEFAULT 0,
      `quantidade_contada` INT NULL,
      `preco_custo` DECIMAL(14,2) NOT NULL DEFAULT 0,
      `preco_venda` DECIMAL(14,2) NOT NULL DEFAULT 0,
      `contado_por` INT NULL, `contado_por_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `contado_em` DATETIME NULL, `bipagens` INT NOT NULL DEFAULT 0,
      `ajuste_aplicado` TINYINT(1) NOT NULL DEFAULT 0,
      `estoque_antes` INT NULL, `estoque_depois` INT NULL, `ajuste_delta` INT NULL,
      `aplicado_por` INT NULL, `aplicado_em` DATETIME NULL,
      `ajuste_erro` VARCHAR(500) NOT NULL DEFAULT '',
      `qtd_anterior` INT NULL, `alerta_equipamento` VARCHAR(40) NOT NULL DEFAULT '',
      PRIMARY KEY (`id`),
      UNIQUE KEY `uq_inventario_item` (`balanco_id`,`tipo_item`,`produtos_id`,`equipamentos_id`),
      KEY `idx_inventario_itens_balanco` (`balanco_id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}inventario_importacoes` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `uuid` VARCHAR(64) NOT NULL,
      `balanco_id` INT UNSIGNED NOT NULL, `formato` VARCHAR(10) NOT NULL DEFAULT '',
      `nome_arquivo` VARCHAR(190) NOT NULL DEFAULT '', `hash_arquivo` VARCHAR(64) NOT NULL DEFAULT '',
      `linhas_json` LONGTEXT NULL, `resumo_json` TEXT NULL,
      `status` VARCHAR(20) NOT NULL DEFAULT 'previa',
      `criado_por` INT NULL, `criado_por_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `aplicado_por` INT NULL, `aplicado_por_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `aplicado_em` DATETIME NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), UNIQUE KEY `uq_inventario_importacao_uuid` (`uuid`),
      KEY `idx_inventario_importacao_balanco` (`balanco_id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Migração aditiva (v1.0.4): bases com tabelas da v1.0.0–1.0.3 ganham
    // escopo/tipo de item/identificador sem perder contagem. Coluna só é
    // criada se faltar (INFORMATION_SCHEMA); a UNIQUE antiga
    // (balanco_id,produtos_id) é trocada pela nova com tipo/equipamento.
    $colunas = function (string $tabela) use ($conn): array {
        $cols = [];
        try {
            $st = $conn->prepare('SELECT COLUMN_NAME AS nome FROM INFORMATION_SCHEMA.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
            if (!$st) return $cols;
            $st->bind_param('s', $tabela);
            $st->execute();
            $res = $st->get_result();
            while ($r = $res->fetch_assoc()) $cols[strtolower((string)$r['nome'])] = true;
            $st->close();
        } catch (Throwable $e) { /* sem leitura: CREATE acima já cobre base nova */ }
        return $cols;
    };
    $colsBalanco = $colunas($p . 'inventario_balancos');
    if ($colsBalanco && !isset($colsBalanco['escopo'])) {
        try { $conn->query("ALTER TABLE `{$p}inventario_balancos`
            ADD COLUMN `escopo` VARCHAR(20) NOT NULL DEFAULT 'produtos' AFTER `modo`"); }
        catch (Throwable $e) { error_log('[inventario] migracao escopo: ' . $e->getMessage()); }
    }
    $colsItens = $colunas($p . 'inventario_itens');
    if ($colsItens && !isset($colsItens['tipo_item'])) {
        try {
            $conn->query("ALTER TABLE `{$p}inventario_itens`
                ADD COLUMN `tipo_item` VARCHAR(15) NOT NULL DEFAULT 'produto' AFTER `balanco_id`,
                ADD COLUMN `equipamentos_id` INT NOT NULL DEFAULT 0 AFTER `produtos_id`,
                ADD COLUMN `identificador` VARCHAR(120) NOT NULL DEFAULT '' AFTER `codigo_barras`");
            $conn->query("UPDATE `{$p}inventario_itens` SET identificador = codigo_barras
                WHERE identificador = '' AND codigo_barras <> ''");
            $conn->query("ALTER TABLE `{$p}inventario_itens` DROP INDEX `uq_inventario_item`");
            $conn->query("ALTER TABLE `{$p}inventario_itens`
                ADD UNIQUE KEY `uq_inventario_item` (`balanco_id`,`tipo_item`,`produtos_id`,`equipamentos_id`)");
        } catch (Throwable $e) { error_log('[inventario] migracao itens: ' . $e->getMessage()); }
    }
    // Migração aditiva (essenciais 2026-12-12): recontagem, contagem
    // cega (fotografada na criação), desfazer bipagem e alerta de
    // equipamento não achado.
    foreach ([
        ['inventario_balancos', 'recontagem_de_id', 'INT UNSIGNED NULL'],
        ['inventario_balancos', 'contagem_cega', 'TINYINT(1) NOT NULL DEFAULT 0'],
        ['inventario_itens', 'qtd_anterior', 'INT NULL'],
        ['inventario_itens', 'alerta_equipamento', "VARCHAR(40) NOT NULL DEFAULT ''"],
    ] as [$tabelaMig, $colMig, $defMig]) {
        $colsMig = $colunas($p . $tabelaMig);
        if ($colsMig && !isset($colsMig[$colMig])) {
            try { $conn->query("ALTER TABLE `{$p}{$tabelaMig}` ADD COLUMN `{$colMig}` {$defMig}"); }
            catch (Throwable $e) { error_log('[inventario] migracao ' . $colMig . ': ' . $e->getMessage()); }
        }
    }
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}inventario_historico` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT, `balanco_id` INT UNSIGNED NOT NULL,
      `evento` VARCHAR(40) NOT NULL, `detalhe` VARCHAR(500) NOT NULL DEFAULT '',
      `usuarios_id` INT NULL, `usuario_nome` VARCHAR(120) NOT NULL DEFAULT '',
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`), KEY `idx_inventario_hist` (`balanco_id`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/** Configurações efetivas do Inventário (central; padrões do manifesto). */
/** Módulo ativo nesta base? Sem implantação = não instalado (botão some). */
function pmModuloAtivoNaBase(LocalDbAdapter $db, int $installationId, string $slug): bool {
    try {
        $rows = frenteCDbAll($db,
            'SELECT d.status FROM ext_module_deployments d'
            . ' JOIN ext_modules m ON m.id = d.module_id'
            . ' WHERE m.slug = ? AND d.installation_id = ? LIMIT 1',
            'si', [$slug, $installationId]);
        return $rows && (string)$rows[0]['status'] === 'active';
    } catch (Throwable $e) {
        return false;
    }
}

function inventarioConfig(LocalDbAdapter $db, array $inst, array $ctx): array {
    $padrao = ['limite_valor_segunda_aprovacao' => 500, 'limite_qtd_segunda_aprovacao' => 50,
        'exigir_contagem_completa' => true, 'limite_lista' => 20, 'relatorios_ativos' => true,
        'contagem_cega' => false];
    try {
        $slug = (string)($ctx['module_slug'] ?? '') ?: 'mapos-inventario-auditoria';
        $row = function_exists('moduleConfigModuleRow') ? moduleConfigModuleRow($db, $slug) : null;
        if ($row) {
            [, $values] = moduleConfigEffective($db, $inst, $row);
            foreach ($padrao as $k => $v) {
                if (array_key_exists($k, (array)$values)) $padrao[$k] = $values[$k];
            }
        }
    } catch (Throwable $e) { /* central ilegível: valem os padrões */ }
    $padrao['limite_valor_segunda_aprovacao'] = max(0, (float)$padrao['limite_valor_segunda_aprovacao']);
    $padrao['limite_qtd_segunda_aprovacao'] = max(0, (int)$padrao['limite_qtd_segunda_aprovacao']);
    $padrao['exigir_contagem_completa'] = !empty($padrao['exigir_contagem_completa']);
    $padrao['relatorios_ativos'] = !empty($padrao['relatorios_ativos']);
    $padrao['contagem_cega'] = !empty($padrao['contagem_cega']);
    $padrao['limite_lista'] = max(5, min(100, (int)$padrao['limite_lista']));
    return $padrao;
}

/**
 * Usuário da base tem a permissão? Reconferido no banco da base
 * (id 1, grupo 1, cSistema ou o código) — a flag usuario_admin do
 * navegador nunca basta p/ aprovar/aplicar (guia item 76).
 */
function inventarioUsuarioTemPermissao(mysqli|PmBaseDb $conn, int $usuarioId, string $codigo): bool {
    $row = function_exists('baseUsuarioPorId') ? baseUsuarioPorId($conn, $usuarioId) : null;
    if (!$row) return false;
    return pdvUsuarioTemPermissao($conn, $row, $codigo);
}

/**
 * Linhas de exportação do balanço (produto e equipamento), na ordem da
 * tela. `identificador` é a métrica de identificação: EAN/ID do produto,
 * IMEI/nº de série/ID do equipamento.
 */
function inventarioLinhasExportacao(array $balanco): array {
    $linhas = [];
    foreach ((array)($balanco['itens'] ?? []) as $it) {
        $tipo = (($it['tipo_item'] ?? 'produto') === 'equipamento') ? 'equipamento' : 'produto';
        $id = $tipo === 'equipamento' ? (int)($it['equipamentos_id'] ?? 0) : (int)($it['produtos_id'] ?? 0);
        $ident = trim((string)($it['identificador'] ?? '')) ?: trim((string)($it['codigo_barras'] ?? ''));
        if ($ident === '') $ident = (string)$id;
        $contado = ($it['quantidade_contada'] ?? null) === null ? null : (int)$it['quantidade_contada'];
        $sistema = (int)($it['estoque_sistema'] ?? 0);
        $linhas[] = [
            'tipo' => $tipo, 'identificador' => $ident, 'id' => $id,
            'descricao' => (string)($it['descricao'] ?? ''),
            'sistema' => $sistema, 'contado' => $contado,
            'divergencia' => $contado === null ? null : $contado - $sistema,
            'preco_custo' => round((float)($it['preco_custo'] ?? 0), 2),
            'preco_venda' => round((float)($it['preco_venda'] ?? 0), 2),
        ];
    }
    return $linhas;
}

/** PDF mínimo (texto, Courier) sem biblioteca: páginas A4 paisagem. */
function inventarioPdfTexto(array $linhasTexto, string $titulo): string {
    $porPagina = 42;
    $paginas = array_chunk($linhasTexto, $porPagina) ?: [[]];
    $objetos = [];
    $esc = fn(string $t): string => str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'],
        mb_convert_encoding($t, 'ISO-8859-1', 'UTF-8'));
    $conteudos = [];
    foreach ($paginas as $i => $pagina) {
        $stream = "BT /F1 13 Tf 36 555 Td (" . $esc($titulo) . ") Tj ET\n";
        $stream .= "BT /F2 8.5 Tf 36 532 Td 13 TL\n";
        foreach ($pagina as $linha) {
            $stream .= '(' . $esc($linha) . ") Tj T*\n";
        }
        $stream .= 'ET';
        $conteudos[] = $stream;
    }
    // 1 catálogo, 2 páginas, 3/4 fontes, depois página+conteúdo por folha.
    $kids = [];
    $n = 5;
    foreach ($conteudos as $i => $c) { $kids[] = ($n + $i * 2) . ' 0 R'; }
    $objetos[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $objetos[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($conteudos) . ' >>';
    $objetos[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
    $objetos[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>';
    foreach ($conteudos as $i => $c) {
        $pag = $n + $i * 2;
        $objetos[$pag] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 842 595]'
            . ' /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . ($pag + 1) . ' 0 R >>';
        $objetos[$pag + 1] = '<< /Length ' . strlen($c) . " >>\nstream\n" . $c . "\nendstream";
    }
    ksort($objetos);
    $pdf = "%PDF-1.4\n";
    $offsets = [];
    foreach ($objetos as $num => $corpo) {
        $offsets[$num] = strlen($pdf);
        $pdf .= $num . " 0 obj\n" . $corpo . "\nendobj\n";
    }
    $xref = strlen($pdf);
    $total = max(array_keys($objetos)) + 1;
    $pdf .= "xref\n0 {$total}\n0000000000 65535 f \n";
    for ($i = 1; $i < $total; $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
    }
    $pdf .= "trailer\n<< /Size {$total} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
    return $pdf;
}

/**
 * Gera o arquivo de exportação do balanço. Formatos:
 * csv/xls/pdf = relatório completo (todos os itens); txt/edi = arquivo
 * de CONTAGEM (só itens contados) no layout simples do coletor, para
 * importar de volta aqui ou em coletor/APK externo (ver
 * docs/INVENTARIO-BACKEND.md, "Formato do coletor").
 * Retorna [nome, mime, conteudo binário].
 */
function inventarioGerarArquivo(array $balanco, string $formato): array {
    $linhas = inventarioLinhasExportacao($balanco);
    $codigo = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($balanco['codigo'] ?? 'inventario')) ?: 'inventario';
    $base = 'inventario-' . strtolower($codigo);
    $num = fn($v): string => number_format((float)$v, 2, ',', '.');
    if ($formato === 'csv') {
        $out = "\xEF\xBB\xBF" . "tipo;identificador;id;descricao;sistema;contado;divergencia;preco_custo;preco_venda;valor_divergencia_custo\r\n";
        foreach ($linhas as $l) {
            $campos = [$l['tipo'], $l['identificador'], $l['id'],
                str_replace([';', "\r", "\n"], [',', ' ', ' '], $l['descricao']),
                $l['sistema'], $l['contado'] ?? '', $l['divergencia'] ?? '',
                $num($l['preco_custo']), $num($l['preco_venda']),
                $l['divergencia'] === null ? '' : $num(abs($l['divergencia']) * $l['preco_custo'])];
            $out .= implode(';', $campos) . "\r\n";
        }
        return [$base . '.csv', 'text/csv; charset=utf-8', $out];
    }
    if ($formato === 'txt') {
        // Layout do coletor: 1 linha por item contado, "identificador;quantidade".
        $out = "# Inventario " . ($balanco['codigo'] ?? '') . " - " . ($balanco['titulo'] ?? '') . "\r\n"
            . "# formato coletor: identificador;quantidade (EAN/ID produto, IMEI/serie/ID equipamento)\r\n";
        foreach ($linhas as $l) {
            if ($l['contado'] === null) continue;
            $out .= $l['identificador'] . ';' . $l['contado'] . "\r\n";
        }
        return [$base . '.txt', 'text/plain; charset=utf-8', $out];
    }
    if ($formato === 'edi') {
        // Largura fixa (79 col.): tipo P/E(1) identificador(20) qtd(6)
        // descricao(40) sistema(6) divergencia com sinal(6).
        $out = '';
        foreach ($linhas as $l) {
            if ($l['contado'] === null) continue;
            $desc = mb_convert_encoding(mb_substr($l['descricao'], 0, 40), 'ISO-8859-1', 'UTF-8');
            $out .= ($l['tipo'] === 'equipamento' ? 'E' : 'P')
                . str_pad(mb_substr($l['identificador'], 0, 20), 20)
                . str_pad((string)max(0, $l['contado']), 6, '0', STR_PAD_LEFT)
                . str_pad($desc, 40)
                . str_pad((string)max(0, $l['sistema']), 6, '0', STR_PAD_LEFT)
                . sprintf('%+06d', (int)$l['divergencia']) . "\r\n";
        }
        return [$base . '.edi', 'text/plain; charset=iso-8859-1', $out];
    }
    if ($formato === 'xls') {
        // SpreadsheetML: Excel/LibreOffice abrem como planilha (.xls).
        $x = fn($v): string => htmlspecialchars((string)$v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $cel = fn($v, bool $numero = false): string => '<Cell><Data ss:Type="'
            . ($numero ? 'Number' : 'String') . '">' . $x($v) . '</Data></Cell>';
        $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<?mso-application progid="Excel.Sheet"?>' . "\n"
            . '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"'
            . ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">'
            . '<Worksheet ss:Name="Inventario"><Table>';
        $out .= '<Row>' . implode('', array_map(fn($c) => $cel($c),
            ['tipo', 'identificador', 'id', 'descricao', 'sistema', 'contado', 'divergencia',
             'preco_custo', 'preco_venda', 'valor_divergencia_custo'])) . '</Row>';
        foreach ($linhas as $l) {
            $out .= '<Row>' . $cel($l['tipo']) . $cel($l['identificador']) . $cel($l['id'], true)
                . $cel($l['descricao']) . $cel($l['sistema'], true)
                . ($l['contado'] === null ? '<Cell/>' : $cel($l['contado'], true))
                . ($l['divergencia'] === null ? '<Cell/>' : $cel($l['divergencia'], true))
                . $cel($l['preco_custo'], true) . $cel($l['preco_venda'], true)
                . ($l['divergencia'] === null ? '<Cell/>'
                    : $cel(round(abs($l['divergencia']) * $l['preco_custo'], 2), true))
                . '</Row>';
        }
        $out .= '</Table></Worksheet></Workbook>';
        return [$base . '.xls', 'application/vnd.ms-excel', $out];
    }
    // pdf
    $texto = [];
    $texto[] = ($balanco['codigo'] ?? '') . ' - ' . ($balanco['titulo'] ?? '')
        . ' | status: ' . ($balanco['status'] ?? '') . ' | modo: ' . ($balanco['modo'] ?? '')
        . ' | escopo: ' . ($balanco['escopo'] ?? 'produtos');
    $texto[] = 'Contados ' . (int)($balanco['total_contados'] ?? 0) . '/' . (int)($balanco['total_itens'] ?? 0)
        . ' | faltando ' . (int)($balanco['qtd_faltando'] ?? 0) . ' un. (R$ ' . $num($balanco['valor_faltando_custo'] ?? 0) . ' custo)'
        . ' | sobrando ' . (int)($balanco['qtd_sobrando'] ?? 0) . ' un. (R$ ' . $num($balanco['valor_sobrando_custo'] ?? 0) . ' custo)';
    $texto[] = str_repeat('-', 118);
    $texto[] = sprintf('%-11s %-20s %-38s %8s %8s %8s %12s', 'TIPO', 'IDENTIFICADOR', 'DESCRICAO', 'SISTEMA', 'CONTADO', 'DIVERG.', 'VALOR CUSTO');
    foreach ($linhas as $l) {
        $texto[] = sprintf('%-11s %-20s %-38s %8d %8s %8s %12s',
            mb_substr($l['tipo'], 0, 11), mb_substr($l['identificador'], 0, 20),
            mb_substr($l['descricao'], 0, 38), $l['sistema'],
            $l['contado'] === null ? '-' : (string)$l['contado'],
            $l['divergencia'] === null ? '-' : sprintf('%+d', $l['divergencia']),
            $l['divergencia'] === null ? '-' : $num(abs($l['divergencia']) * $l['preco_custo']));
    }
    return [$base . '.pdf', 'application/pdf',
        inventarioPdfTexto($texto, 'Inventario e Auditoria - ' . ($balanco['codigo'] ?? ''))];
}

/**
 * Lê arquivo de contagem importado (csv/txt/edi/xls/xlsx) e devolve
 * linhas [identificador, quantidade, tipo_hint]. Layouts documentados
 * em docs/INVENTARIO-BACKEND.md. Erro de formato: ['erro' => msg].
 */
function inventarioParseImportacao(string $formato, string $conteudo): array {
    $qtd = function ($v): ?int {
        $v = trim(str_replace(',', '.', (string)$v));
        if ($v === '' || !is_numeric($v)) return null;
        return (int)round((float)$v);
    };
    $deMatriz = function (array $matriz) use ($qtd): array {
        // Cabeçalho conhecido (exportação nossa/planilha) mapeia colunas;
        // sem cabeçalho vale o layout do coletor: identificador;quantidade.
        $idxIdent = 0; $idxQtd = 1; $idxTipo = -1; $inicio = 0;
        if ($matriz) {
            $cab = array_map(fn($c) => preg_replace('/[^a-z_]/', '',
                strtolower(strtr((string)$c, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ç'=>'c','ã'=>'a','õ'=>'o']))),
                $matriz[0]);
            $acha = function (array $nomes) use ($cab): int {
                foreach ($nomes as $n) { $i = array_search($n, $cab, true); if ($i !== false) return (int)$i; }
                return -1;
            };
            $iIdent = $acha(['identificador', 'codigo_barras', 'ean', 'imei', 'num_serie', 'serie', 'codigo']);
            $iQtd = $acha(['contado', 'quantidade_contada', 'quantidade', 'qtd']);
            if ($iIdent >= 0 && $iQtd >= 0) {
                $idxIdent = $iIdent; $idxQtd = $iQtd; $idxTipo = $acha(['tipo']); $inicio = 1;
            }
        }
        $linhas = [];
        for ($i = $inicio; $i < count($matriz); $i++) {
            $ident = trim((string)($matriz[$i][$idxIdent] ?? ''));
            if ($ident === '' || str_starts_with($ident, '#')) continue;
            // Relatório reimportado: item não contado (contado vazio) não entra.
            if ($inicio === 1 && trim((string)($matriz[$i][$idxQtd] ?? '')) === '') continue;
            $quantidade = $qtd($matriz[$i][$idxQtd] ?? '1');
            $tipo = $idxTipo >= 0 ? strtolower(trim((string)($matriz[$i][$idxTipo] ?? ''))) : '';
            $linhas[] = ['identificador' => $ident,
                'quantidade' => $quantidade ?? 1,
                'quantidade_valida' => $quantidade !== null && $quantidade >= 0,
                'tipo_hint' => in_array($tipo, ['produto', 'equipamento'], true) ? $tipo : ''];
        }
        return $linhas;
    };
    if ($formato === 'edi') {
        $linhas = [];
        foreach (preg_split('/\r\n|\r|\n/', $conteudo) as $linha) {
            if (trim($linha) === '') continue;
            if (strlen($linha) < 27) {
                $linhas[] = ['identificador' => trim($linha), 'quantidade' => 0,
                    'quantidade_valida' => false, 'tipo_hint' => '', 'erro_linha' => 'linha EDI curta demais'];
                continue;
            }
            $quantidade = $qtd(substr($linha, 21, 6));
            $linhas[] = ['identificador' => trim(substr($linha, 1, 20)),
                'quantidade' => $quantidade ?? 0,
                'quantidade_valida' => $quantidade !== null && $quantidade >= 0,
                'tipo_hint' => $linha[0] === 'E' ? 'equipamento' : ($linha[0] === 'P' ? 'produto' : '')];
        }
        return ['linhas' => $linhas];
    }
    if ($formato === 'xls' || $formato === 'xlsx') {
        $matriz = inventarioParsePlanilha($conteudo);
        if ($matriz === null) {
            return ['erro' => 'Planilha não reconhecida: use o XLS exportado daqui, um XLSX ou CSV/TXT do coletor.'];
        }
        return ['linhas' => $deMatriz($matriz)];
    }
    // csv/txt: remove BOM, detecta delimitador na 1ª linha útil.
    $texto = preg_replace('/^\xEF\xBB\xBF/', '', $conteudo);
    if (!mb_check_encoding($texto, 'UTF-8')) {
        $texto = mb_convert_encoding($texto, 'UTF-8', 'ISO-8859-1');
    }
    $brutas = preg_split('/\r\n|\r|\n/', $texto);
    $delim = ';';
    foreach ($brutas as $b) {
        if (trim($b) === '' || str_starts_with(trim($b), '#')) continue;
        $contagens = [';' => substr_count($b, ';'), "\t" => substr_count($b, "\t"), ',' => substr_count($b, ',')];
        arsort($contagens);
        $delim = (string)array_key_first($contagens);
        if ($contagens[$delim] === 0) $delim = ';';
        break;
    }
    $matriz = [];
    foreach ($brutas as $b) {
        if (trim($b) === '' || str_starts_with(trim($b), '#')) continue;
        $matriz[] = str_getcsv($b, $delim, '"', '');
    }
    return ['linhas' => $deMatriz($matriz)];
}

/** Planilha XLS (SpreadsheetML) ou XLSX (zip+xml) -> matriz de células. */
function inventarioParsePlanilha(string $conteudo): ?array {
    $xmlSeguro = function (string $xml) {
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) return null;
        $prev = libxml_use_internal_errors(true);
        $obj = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOENT);
        libxml_use_internal_errors($prev);
        return $obj === false ? null : $obj;
    };
    if (str_starts_with(ltrim($conteudo), '<?xml') || str_contains(substr($conteudo, 0, 500), 'Workbook')) {
        $wb = $xmlSeguro($conteudo);
        if (!$wb) return null;
        $wb->registerXPathNamespace('ss', 'urn:schemas-microsoft-com:office:spreadsheet');
        $matriz = [];
        foreach ($wb->xpath('//ss:Worksheet[1]//ss:Row') ?: [] as $row) {
            $celulas = [];
            foreach ($row->children('urn:schemas-microsoft-com:office:spreadsheet')->Cell as $cell) {
                $attrs = $cell->attributes('urn:schemas-microsoft-com:office:spreadsheet');
                $indice = isset($attrs['Index']) ? (int)$attrs['Index'] - 1 : count($celulas);
                while (count($celulas) < $indice) $celulas[] = '';
                $celulas[] = (string)($cell->children('urn:schemas-microsoft-com:office:spreadsheet')->Data ?? '');
            }
            $matriz[] = $celulas;
        }
        return $matriz ?: null;
    }
    if (str_starts_with($conteudo, "PK\x03\x04") && class_exists('ZipArchive')) {
        $tmp = tempnam(sys_get_temp_dir(), 'pm-inv-xlsx-');
        if ($tmp === false || file_put_contents($tmp, $conteudo) === false) return null;
        try {
            $zip = new ZipArchive();
            if ($zip->open($tmp) !== true) return null;
            $strings = [];
            $ssXml = $zip->getFromName('xl/sharedStrings.xml');
            if ($ssXml !== false && ($ss = $xmlSeguro($ssXml))) {
                foreach ($ss->si as $si) {
                    $txt = '';
                    foreach ($si->xpath('.//*[local-name()="t"]') ?: [] as $t) $txt .= (string)$t;
                    $strings[] = $txt;
                }
            }
            $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
            $zip->close();
            if ($sheetXml === false || !($sheet = $xmlSeguro($sheetXml))) return null;
            $matriz = [];
            foreach ($sheet->xpath('//*[local-name()="row"]') ?: [] as $row) {
                $celulas = [];
                foreach ($row->xpath('./*[local-name()="c"]') ?: [] as $c) {
                    $ref = (string)($c['r'] ?? '');
                    $col = 0;
                    if (preg_match('/^([A-Z]+)/', $ref, $m)) {
                        foreach (str_split($m[1]) as $letra) $col = $col * 26 + (ord($letra) - 64);
                        $col--;
                    } else {
                        $col = count($celulas);
                    }
                    while (count($celulas) < $col) $celulas[] = '';
                    $v = $c->xpath('./*[local-name()="v"]');
                    $valor = $v ? (string)$v[0] : '';
                    if ((string)($c['t'] ?? '') === 's') $valor = $strings[(int)$valor] ?? '';
                    elseif ((string)($c['t'] ?? '') === 'inlineStr') {
                        $t = $c->xpath('.//*[local-name()="t"]');
                        $valor = $t ? (string)$t[0] : '';
                    }
                    $celulas[] = $valor;
                }
                $matriz[] = $celulas;
            }
            return $matriz ?: null;
        } finally {
            @unlink($tmp);
        }
    }
    return null;
}

function moduleApiInventario(LocalDbAdapter $db, array $cfg, array $ctx, string $route, string $method, array $body, array $query): ?array {
    if (!str_starts_with($route, 'inventario/')) return null;
    $slug = (string)($ctx['module_slug'] ?? '');
    if ($slug !== '' && $slug !== 'mapos-inventario-auditoria') {
        return [403, ['code' => 'FORBIDDEN', 'message' => 'Rotas inventario/* são do módulo Inventário e Auditoria.']];
    }
    $metodos = [
        'inventario/config' => ['GET'], 'inventario/listar' => ['GET'],
        'inventario/detalhe' => ['GET'], 'inventario/produtos' => ['GET'],
        'inventario/relatorios' => ['GET'], 'inventario/exportar' => ['GET'],
        'inventario/importar_previa' => ['POST'], 'inventario/importar_aplicar' => ['POST'],
        'inventario/criar' => ['POST'], 'inventario/contar' => ['POST'],
        'inventario/item_remover' => ['POST'], 'inventario/fechar_contagem' => ['POST'],
        'inventario/reabrir' => ['POST'], 'inventario/aprovar' => ['POST'],
        'inventario/recusar' => ['POST'], 'inventario/cancelar' => ['POST'],
        'inventario/aplicar' => ['POST'], 'inventario/desfazer' => ['POST'],
        'inventario/recontagem' => ['POST'],
        'inventario/equipamento_alerta' => ['POST'],
        'inventario/produto_cadastrar' => ['POST'],
    ];
    if (!isset($metodos[$route])) {
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de Inventário não encontrada.']];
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
        [$status, array_merge(['code' => $status === 403 ? 'FORBIDDEN' : 'VALIDATION', 'message' => $msg], $extra)];
    $config = inventarioConfig($db, $inst, $ctx);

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
    $historico = function (int $balancoId, string $evento, string $detalhe = '')
        use ($exec, $p, $usuarioId, $usuarioNome): void {
        $exec("INSERT INTO `{$p}inventario_historico` (balanco_id, evento, detalhe, usuarios_id, usuario_nome)
               VALUES (?,?,?,?,?)",
            [$balancoId, $evento, mb_substr($detalhe, 0, 500), $usuarioId ?: null, $usuarioNome]);
    };
    $ehAdmin = fn(): bool => inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmInventarioAdmin');
    $podeContar = fn(): bool => inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmInventario');
    // Exportar/importar têm permissão própria (v1.0.4); admin/cSistema
    // passam pela mesma reconferência na base.
    $podeExportar = fn(): bool => inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmInventarioExportar');
    $podeImportar = fn(): bool => inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmInventarioImportar');
    $usuarioArray = fn(): array => ['id' => $usuarioId, 'admin' => $ehAdmin(),
        'pode_contar' => $podeContar(), 'pode_exportar' => $podeExportar(),
        'pode_importar' => $podeImportar()];
    $produtoArray = function (array $pr): array {
        return ['id' => (int)$pr['idProdutos'], 'descricao' => (string)$pr['descricao'],
            'codigo_barras' => (string)($pr['codDeBarra'] ?? ''),
            'estoque' => (int)$pr['estoque'],
            'preco_custo' => round((float)($pr['precoCompra'] ?? 0), 2),
            'preco_venda' => round((float)($pr['precoVenda'] ?? 0), 2)];
    };
    // Resolve produto por ID, EAN exato ou busca. Retorna
    // ['produto'=>...] | ['candidatos'=>[...]] | ['erro'=>msg].
    $resolverProduto = function (array $body) use ($one, $all, $produtoArray): array {
        $pid = (int)($body['produto_id'] ?? 0);
        if ($pid > 0) {
            $pr = $one("SELECT idProdutos, descricao, codDeBarra, estoque, precoCompra, precoVenda
                        FROM produtos WHERE idProdutos = ? LIMIT 1", [$pid]);
            return $pr ? ['produto' => $produtoArray($pr)]
                       : ['erro' => 'Produto #' . $pid . ' não encontrado nesta base.'];
        }
        $codigo = trim((string)($body['codigo'] ?? ''));
        if ($codigo === '') return ['erro' => 'Informe o código de barras (EAN) ou o ID do produto.'];
        $porEan = $all("SELECT idProdutos, descricao, codDeBarra, estoque, precoCompra, precoVenda
                        FROM produtos WHERE codDeBarra = ? ORDER BY idProdutos LIMIT 10", [$codigo]);
        if (count($porEan) === 1) return ['produto' => $produtoArray($porEan[0])];
        if (count($porEan) > 1) {
            return ['erro' => 'Mais de um produto com o código de barras ' . $codigo . ': escolha qual foi contado.',
                'candidatos' => array_map($produtoArray, $porEan)];
        }
        if (ctype_digit($codigo)) {
            $pr = $one("SELECT idProdutos, descricao, codDeBarra, estoque, precoCompra, precoVenda
                        FROM produtos WHERE idProdutos = ? LIMIT 1", [(int)$codigo]);
            if ($pr) return ['produto' => $produtoArray($pr)];
        }
        return ['erro' => 'Nenhum produto com código/ID "' . $codigo . '" nesta base. Confira o código ou busque pelo nome.'];
    };
    // Equipamentos: tabelas nativas + extensão do módulo Equipamentos
    // (IMEI/status/valores), lidas pelo Painel. Sem a extensão instalada,
    // vale o cadastro nativo (nº de série/ID).
    $temEquipExt = null;
    $equipSelect = function () use ($conn, $p, &$temEquipExt): string {
        if ($temEquipExt === null) {
            $temEquipExt = false;
            try {
                $st = $conn->prepare('SELECT TABLE_NAME AS nome FROM INFORMATION_SCHEMA.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
                if ($st) {
                    $tabela = $p . 'equipamentos_ext';
                    $st->bind_param('s', $tabela);
                    $st->execute();
                    $temEquipExt = (bool)$st->get_result()->fetch_assoc();
                    $st->close();
                }
            } catch (Throwable $e) { $temEquipExt = false; }
        }
        $ext = $temEquipExt
            ? ", x.imei, x.status AS ext_status, x.proprietario_tipo, x.custo_centavos, x.preco_venda_centavos"
            : ", '' AS imei, '' AS ext_status, '' AS proprietario_tipo, 0 AS custo_centavos, 0 AS preco_venda_centavos";
        $join = $temEquipExt ? " LEFT JOIN `{$p}equipamentos_ext` x ON x.equipamento_id = e.idEquipamentos" : '';
        return "SELECT e.idEquipamentos, e.equipamento, e.num_serie, e.modelo, e.clientes_id,
                       m.marca{$ext}
                FROM equipamentos e
                LEFT JOIN marcas m ON m.idMarcas = e.marcas_id{$join}";
    };
    $equipamentoArray = function (array $eq): array {
        $descricao = trim((string)$eq['equipamento']
            . (!empty($eq['marca']) ? ' ' . $eq['marca'] : '')
            . (!empty($eq['modelo']) ? ' ' . $eq['modelo'] : ''));
        $imei = trim((string)($eq['imei'] ?? ''));
        $serie = trim((string)($eq['num_serie'] ?? ''));
        return ['id' => (int)$eq['idEquipamentos'], 'descricao' => $descricao,
            'imei' => $imei, 'num_serie' => $serie,
            'identificador' => $imei !== '' ? $imei : ($serie !== '' ? $serie : (string)(int)$eq['idEquipamentos']),
            'status' => (string)($eq['ext_status'] ?? ''),
            'proprietario_tipo' => (string)($eq['proprietario_tipo'] ?? ''),
            'preco_custo' => round(((int)($eq['custo_centavos'] ?? 0)) / 100, 2),
            'preco_venda' => round(((int)($eq['preco_venda_centavos'] ?? 0)) / 100, 2)];
    };
    // Resolve equipamento por ID, IMEI (só dígitos) ou nº de série.
    $resolverEquipamento = function (array $body) use ($one, $all, $equipSelect, $equipamentoArray): array {
        $eid = (int)($body['equipamento_id'] ?? 0);
        if ($eid > 0) {
            $eq = $one($equipSelect() . ' WHERE e.idEquipamentos = ? LIMIT 1', [$eid]);
            return $eq ? ['equipamento' => $equipamentoArray($eq)]
                       : ['erro' => 'Equipamento #' . $eid . ' não encontrado nesta base.'];
        }
        $codigo = trim((string)($body['codigo'] ?? ''));
        if ($codigo === '') return ['erro' => 'Informe o IMEI, o nº de série ou o ID do equipamento.'];
        $digitos = preg_replace('/\D+/', '', $codigo);
        $rows = [];
        $base = $equipSelect();
        if ($digitos !== '' && strlen($digitos) >= 8 && str_contains($base, 'equipamentos_ext')) {
            $rows = $all($base . " WHERE REPLACE(REPLACE(REPLACE(COALESCE(x.imei,''),' ',''),'-',''),'.','') = ?
                        ORDER BY e.idEquipamentos LIMIT 10", [$digitos]);
        }
        if (!$rows) {
            $rows = $all($equipSelect() . ' WHERE e.num_serie = ? ORDER BY e.idEquipamentos LIMIT 10', [$codigo]);
        }
        if (count($rows) === 1) return ['equipamento' => $equipamentoArray($rows[0])];
        if (count($rows) > 1) {
            return ['erro' => 'Mais de um equipamento com o identificador ' . $codigo . ': escolha qual foi conferido.',
                'candidatos' => array_map($equipamentoArray, $rows)];
        }
        if (ctype_digit($codigo)) {
            $eq = $one($equipSelect() . ' WHERE e.idEquipamentos = ? LIMIT 1', [(int)$codigo]);
            if ($eq) return ['equipamento' => $equipamentoArray($eq)];
        }
        return ['erro' => 'Nenhum equipamento com IMEI/série/ID "' . $codigo . '" nesta base.'];
    };
    // Resolve o que foi bipado/digitado conforme o escopo do balanço:
    // produto (EAN/ID), equipamento (IMEI/série/ID) ou candidatos dos
    // dois quando o mesmo código casa com ambos (tela pede escolha).
    $resolverItem = function (array $body, string $escopo)
        use ($resolverProduto, $resolverEquipamento): array {
        if ((int)($body['equipamento_id'] ?? 0) > 0) {
            if ($escopo === 'produtos') return ['erro' => 'Este balanço é só de produtos: equipamento não entra. Crie um balanço de equipamentos ou ambos.'];
            $r = $resolverEquipamento($body);
            return isset($r['equipamento']) ? ['tipo' => 'equipamento', 'equipamento' => $r['equipamento']] : $r;
        }
        if ((int)($body['produto_id'] ?? 0) > 0) {
            if ($escopo === 'equipamentos') return ['erro' => 'Este balanço é só de equipamentos: produto não entra. Crie um balanço de produtos ou ambos.'];
            $r = $resolverProduto($body);
            return isset($r['produto']) ? ['tipo' => 'produto', 'produto' => $r['produto']] : $r;
        }
        $codigo = trim((string)($body['codigo'] ?? ''));
        if ($codigo === '') return ['erro' => 'Informe o código: EAN/ID do produto ou IMEI/série/ID do equipamento.'];
        $achados = [];
        if ($escopo !== 'equipamentos') {
            $r = $resolverProduto($body);
            if (isset($r['produto'])) $achados[] = ['tipo' => 'produto'] + $r['produto'];
            foreach ((array)($r['candidatos'] ?? []) as $c) $achados[] = ['tipo' => 'produto'] + $c;
        }
        if ($escopo !== 'produtos') {
            $r = $resolverEquipamento($body);
            if (isset($r['equipamento'])) $achados[] = ['tipo' => 'equipamento'] + $r['equipamento'];
            foreach ((array)($r['candidatos'] ?? []) as $c) $achados[] = ['tipo' => 'equipamento'] + $c;
        }
        if (count($achados) === 1) {
            $a = $achados[0];
            return $a['tipo'] === 'equipamento'
                ? ['tipo' => 'equipamento', 'equipamento' => $a]
                : ['tipo' => 'produto', 'produto' => $a];
        }
        if (count($achados) > 1) {
            return ['erro' => 'O código ' . $codigo . ' casa com mais de um item: escolha qual foi contado/conferido.',
                'candidatos' => $achados];
        }
        return ['erro' => 'Nenhum ' . ($escopo === 'equipamentos' ? 'equipamento' : ($escopo === 'produtos' ? 'produto' : 'produto/equipamento'))
            . ' com código "' . $codigo . '" nesta base. Confira o código ou busque pelo nome.'];
    };
    $resumoBalanco = function (array $r): array {
        foreach (['id', 'total_itens', 'total_contados', 'total_divergentes',
                  'qtd_faltando', 'qtd_sobrando', 'limite_qtd_usado'] as $k) $r[$k] = (int)$r[$k];
        foreach (['valor_faltando_custo', 'valor_sobrando_custo', 'valor_faltando_venda',
                  'valor_sobrando_venda', 'limite_valor_usado'] as $k) $r[$k] = round((float)$r[$k], 2);
        $r['exige_segunda_aprovacao'] = !empty($r['exige_segunda_aprovacao']);
        return $r;
    };
    $detalheBalanco = function (int $id, bool $mascararCega = true)
        use ($one, $all, $p, $resumoBalanco, $ehAdmin): ?array {
        $b = $one("SELECT * FROM `{$p}inventario_balancos` WHERE id = ? LIMIT 1", [$id]);
        if (!$b) return null;
        $b = $resumoBalanco($b);
        $itens = $all("SELECT * FROM `{$p}inventario_itens` WHERE balanco_id = ?
                       ORDER BY (quantidade_contada IS NULL) DESC, descricao, id", [$id]);
        foreach ($itens as &$it) {
            foreach (['id', 'balanco_id', 'produtos_id', 'equipamentos_id', 'estoque_sistema', 'bipagens'] as $k) $it[$k] = (int)($it[$k] ?? 0);
            $it['tipo_item'] = (($it['tipo_item'] ?? 'produto') === 'equipamento') ? 'equipamento' : 'produto';
            $it['identificador'] = trim((string)($it['identificador'] ?? '')) ?: (string)($it['codigo_barras'] ?? '');
            foreach (['quantidade_contada', 'estoque_antes', 'estoque_depois', 'ajuste_delta'] as $k) {
                $it[$k] = $it[$k] === null ? null : (int)$it[$k];
            }
            $it['preco_custo'] = round((float)$it['preco_custo'], 2);
            $it['preco_venda'] = round((float)$it['preco_venda'], 2);
            $it['ajuste_aplicado'] = !empty($it['ajuste_aplicado']);
            $it['divergencia'] = $it['quantidade_contada'] === null ? null
                : $it['quantidade_contada'] - $it['estoque_sistema'];
        }
        unset($it);
        // Contagem cega: quem conta (não admin) não vê sistema,
        // divergência nem preços — só o que contou. Admin vê tudo;
        // exportação (permissão própria) chama com $mascararCega=false.
        $b['contagem_cega'] = !empty($b['contagem_cega']);
        $b['contagem_cega_ativa'] = $mascararCega && $b['contagem_cega'] && !$ehAdmin();
        if ($b['contagem_cega_ativa']) {
            foreach ($itens as &$itCego) {
                $itCego['estoque_sistema'] = null;
                $itCego['divergencia'] = null;
                $itCego['preco_custo'] = null;
                $itCego['preco_venda'] = null;
            }
            unset($itCego);
            foreach (['total_divergentes', 'qtd_faltando', 'qtd_sobrando',
                      'valor_faltando_custo', 'valor_sobrando_custo',
                      'valor_faltando_venda', 'valor_sobrando_venda'] as $kCego) {
                $b[$kCego] = null;
            }
        }
        $b['itens'] = $itens;
        $b['historico'] = $all("SELECT evento, detalhe, usuarios_id, usuario_nome, created_at
                                FROM `{$p}inventario_historico` WHERE balanco_id = ?
                                ORDER BY id DESC LIMIT 100", [$id]);
        return $b;
    };
    // Recalcula totais/divergências a partir dos itens contados.
    $recalcular = function (int $balancoId) use ($all, $exec, $p): array {
        $itens = $all("SELECT estoque_sistema, quantidade_contada, preco_custo, preco_venda
                       FROM `{$p}inventario_itens` WHERE balanco_id = ?", [$balancoId]);
        $t = ['total_itens' => count($itens), 'total_contados' => 0, 'total_divergentes' => 0,
            'qtd_faltando' => 0, 'qtd_sobrando' => 0,
            'valor_faltando_custo' => 0.0, 'valor_sobrando_custo' => 0.0,
            'valor_faltando_venda' => 0.0, 'valor_sobrando_venda' => 0.0];
        foreach ($itens as $it) {
            if ($it['quantidade_contada'] === null) continue;
            $t['total_contados']++;
            $div = (int)$it['quantidade_contada'] - (int)$it['estoque_sistema'];
            if ($div === 0) continue;
            $t['total_divergentes']++;
            if ($div < 0) {
                $t['qtd_faltando'] += -$div;
                $t['valor_faltando_custo'] += -$div * (float)$it['preco_custo'];
                $t['valor_faltando_venda'] += -$div * (float)$it['preco_venda'];
            } else {
                $t['qtd_sobrando'] += $div;
                $t['valor_sobrando_custo'] += $div * (float)$it['preco_custo'];
                $t['valor_sobrando_venda'] += $div * (float)$it['preco_venda'];
            }
        }
        foreach (['valor_faltando_custo', 'valor_sobrando_custo',
                  'valor_faltando_venda', 'valor_sobrando_venda'] as $k) $t[$k] = round($t[$k], 2);
        $exec("UPDATE `{$p}inventario_balancos` SET total_itens = ?, total_contados = ?,
               total_divergentes = ?, qtd_faltando = ?, qtd_sobrando = ?,
               valor_faltando_custo = ?, valor_sobrando_custo = ?,
               valor_faltando_venda = ?, valor_sobrando_venda = ? WHERE id = ?",
            [$t['total_itens'], $t['total_contados'], $t['total_divergentes'],
             $t['qtd_faltando'], $t['qtd_sobrando'], $t['valor_faltando_custo'],
             $t['valor_sobrando_custo'], $t['valor_faltando_venda'],
             $t['valor_sobrando_venda'], $balancoId]);
        return $t;
    };

    try {
    ensureInventarioSchema($conn, $p);
    switch ($route) {
    case 'inventario/config': {
        return [200, ['config' => $config,
            'etiquetas_disponivel' => pmModuloAtivoNaBase($db, $instId, 'mapos-etiquetas'),
            'usuario' => $usuarioArray()]];
    }
    case 'inventario/listar': {
        // RESUMIDO: últimos balanços; detalhe só ao abrir. Balanço em
        // aberto (contando/aguardando) é retomável pelo detalhe.
        $limite = max(1, min(100, (int)($query['limite'] ?? $config['limite_lista'])));
        $where = []; $params = [];
        if (!empty($query['status'])) { $where[] = 'status = ?'; $params[] = (string)$query['status']; }
        if (!empty($query['busca'])) {
            $where[] = '(titulo LIKE ? OR codigo LIKE ?)';
            $b = '%' . (string)$query['busca'] . '%';
            array_push($params, $b, $b);
        }
        $sql = "SELECT id, codigo, titulo, modo, escopo, status, total_itens, total_contados,
                       total_divergentes, qtd_faltando, qtd_sobrando,
                       valor_faltando_custo, valor_sobrando_custo,
                       valor_faltando_venda, valor_sobrando_venda,
                       exige_segunda_aprovacao, limite_valor_usado, limite_qtd_usado,
                       criado_por_nome, created_at, updated_at
                FROM `{$p}inventario_balancos`"
             . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
             . " ORDER BY id DESC LIMIT {$limite}";
        $rows = array_map($resumoBalanco, $all($sql, $params));
        return [200, ['balancos' => $rows, 'limite' => $limite, 'config' => $config,
            'etiquetas_disponivel' => pmModuloAtivoNaBase($db, $instId, 'mapos-etiquetas'),
            'usuario' => $usuarioArray()]];
    }
    case 'inventario/detalhe': {
        $id = (int)($query['id'] ?? $body['id'] ?? 0);
        $b = $id ? $detalheBalanco($id) : null;
        if (!$b) return $err('Balanço não encontrado nesta base. Atualize a lista e tente de novo.', 404);
        return [200, ['balanco' => $b, 'config' => $config,
            'etiquetas_disponivel' => pmModuloAtivoNaBase($db, $instId, 'mapos-etiquetas'),
            'usuario' => $usuarioArray()]];
    }
    case 'inventario/produtos': {
        // Busca p/ contagem: EAN/ID exato ou nome/código parcial.
        $busca = trim((string)($query['busca'] ?? ''));
        if ($busca === '') return [200, ['produtos' => [], 'busca' => '']];
        $rows = $all("SELECT idProdutos, descricao, codDeBarra, estoque, precoCompra, precoVenda
                      FROM produtos
                      WHERE codDeBarra = ? OR descricao LIKE ? OR codDeBarra LIKE ?
                      ORDER BY (codDeBarra = ?) DESC, descricao LIMIT 20",
            [$busca, '%' . $busca . '%', '%' . $busca . '%', $busca]);
        if (!$rows && ctype_digit($busca)) {
            $rows = $all("SELECT idProdutos, descricao, codDeBarra, estoque, precoCompra, precoVenda
                          FROM produtos WHERE idProdutos = ? LIMIT 1", [(int)$busca]);
        }
        $eqRows = $all($equipSelect() . " WHERE e.equipamento LIKE ? OR e.num_serie LIKE ?
                        OR e.modelo LIKE ? ORDER BY e.equipamento LIMIT 20",
            ['%' . $busca . '%', '%' . $busca . '%', '%' . $busca . '%']);
        if (!$eqRows) {
            $r = $resolverEquipamento(['codigo' => $busca]);
            if (isset($r['equipamento'])) $eqRows = null;
            $equipamentos = isset($r['equipamento']) ? [$r['equipamento']]
                : array_map($equipamentoArray, $eqRows ?: []);
        } else {
            $equipamentos = array_map($equipamentoArray, $eqRows);
        }
        return [200, ['produtos' => array_map($produtoArray, $rows),
            'equipamentos' => $equipamentos, 'busca' => $busca]];
    }
    case 'inventario/criar': {
        if (!$podeContar()) return $err('Sem permissão para criar balanço (pmInventario). Peça a um administrador.', 403);
        $uuid = mb_substr(trim((string)($body['uuid'] ?? '')), 0, 64);
        if ($uuid !== '') {
            $ja = $one("SELECT id FROM `{$p}inventario_balancos` WHERE uuid = ? LIMIT 1", [$uuid]);
            if ($ja) return [200, ['balanco' => $detalheBalanco((int)$ja['id']), 'ja_existia' => true,
                'avisos' => ['Este balanço já estava criado: nada foi duplicado.']]];
        }
        $modo = ($body['modo'] ?? 'livre') === 'lista' ? 'lista' : 'livre';
        $escopo = in_array(($body['escopo'] ?? 'produtos'), ['produtos', 'equipamentos', 'ambos'], true)
            ? (string)$body['escopo'] : 'produtos';
        $titulo = mb_substr(trim((string)($body['titulo'] ?? '')), 0, 190);
        if ($titulo === '') $titulo = 'Balanço de ' . date('d/m/Y H:i');
        $id = $exec("INSERT INTO `{$p}inventario_balancos`
                     (uuid, titulo, modo, escopo, status, observacoes, criado_por, criado_por_nome, contagem_cega)
                     VALUES (?,?,?,?,?,?,?,?,?)",
            [$uuid !== '' ? $uuid : null, $titulo, $modo, $escopo, 'contando',
             mb_substr(trim((string)($body['observacoes'] ?? '')), 0, 2000) ?: null,
             $usuarioId ?: null, $usuarioNome,
             array_key_exists('contagem_cega', $body)
                 ? (!empty($body['contagem_cega']) ? 1 : 0)
                 : ($config['contagem_cega'] ? 1 : 0)]);
        if (!$id) return $err('Não foi possível criar o balanço. Tente de novo.', 500);
        $exec("UPDATE `{$p}inventario_balancos` SET codigo = ? WHERE id = ?",
            ['INV-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT), $id]);
        $avisos = [];
        if ($modo === 'lista') {
            // Fotografia na abertura: estoque dos produtos e presença
            // esperada (1) dos equipamentos que deveriam estar na loja
            // (fora vendido/entregue/inativo).
            $totalFoto = 0;
            if ($escopo !== 'equipamentos') {
                $produtos = $all("SELECT idProdutos, descricao, codDeBarra, estoque, precoCompra, precoVenda
                                  FROM produtos ORDER BY descricao, idProdutos");
                foreach ($produtos as $pr) {
                    $exec("INSERT INTO `{$p}inventario_itens`
                           (balanco_id, tipo_item, produtos_id, equipamentos_id, descricao, codigo_barras,
                            identificador, estoque_sistema, preco_custo, preco_venda)
                           VALUES (?,'produto',?,0,?,?,?,?,?,?)",
                        [$id, (int)$pr['idProdutos'], mb_substr((string)$pr['descricao'], 0, 190),
                         (string)($pr['codDeBarra'] ?? ''),
                         trim((string)($pr['codDeBarra'] ?? '')) ?: (string)(int)$pr['idProdutos'],
                         (int)$pr['estoque'],
                         round((float)($pr['precoCompra'] ?? 0), 2), round((float)($pr['precoVenda'] ?? 0), 2)]);
                }
                $totalFoto += count($produtos);
                if (!$produtos && $escopo === 'produtos') $avisos[] = 'A base não tem produtos cadastrados: o balanço em lista nasceu vazio.';
            }
            if ($escopo !== 'produtos') {
                $equipamentos = $all($equipSelect()
                    . " WHERE COALESCE(x.status,'') NOT IN ('vendido','entregue','inativo')
                        ORDER BY e.equipamento, e.idEquipamentos");
                // Sem extensão instalada, x.status não existe no SELECT:
                // equipSelect devolve ext_status vazio e a consulta falha
                // (prepare falso = []); refaz sem o filtro nesse caso.
                if (!$equipamentos && !str_contains($equipSelect(), 'equipamentos_ext')) {
                    $equipamentos = $all($equipSelect() . ' ORDER BY e.equipamento, e.idEquipamentos');
                }
                foreach ($equipamentos as $eqRow) {
                    $eq = $equipamentoArray($eqRow);
                    $exec("INSERT INTO `{$p}inventario_itens`
                           (balanco_id, tipo_item, produtos_id, equipamentos_id, descricao, codigo_barras,
                            identificador, estoque_sistema, preco_custo, preco_venda)
                           VALUES (?,'equipamento',0,?,?, '',?,?,?,?)",
                        [$id, $eq['id'], mb_substr($eq['descricao'], 0, 190),
                         $eq['identificador'], 1, $eq['preco_custo'], $eq['preco_venda']]);
                }
                $totalFoto += count($equipamentos);
                if (!$equipamentos && $escopo === 'equipamentos') $avisos[] = 'Nenhum equipamento para conferir nesta base: o balanço em lista nasceu vazio.';
            }
            $avisos[] = 'Fotografia na abertura (' . $totalFoto . ' item(ns)). Movimentos durante a contagem aparecem como divergência: conte com a loja fechada ou feche a contagem logo.';
        }
        $recalcular($id);
        $historico($id, 'criado', 'Balanço criado em modo ' . ($modo === 'lista' ? 'lista (fotografia)' : 'livre (bipar/digitar)')
            . ', escopo ' . $escopo . '.');
        return [201, ['balanco' => $detalheBalanco($id), 'avisos' => $avisos]];
    }
    case 'inventario/contar': {
        if (!$podeContar()) return $err('Sem permissão para contar (pmInventario). Peça a um administrador.', 403);
        $balancoId = (int)($body['balanco_id'] ?? 0);
        $b = $balancoId ? $one("SELECT * FROM `{$p}inventario_balancos` WHERE id = ? LIMIT 1", [$balancoId]) : null;
        if (!$b) return $err('Balanço não encontrado nesta base.', 404);
        if ($b['status'] !== 'contando') {
            return $err('Este balanço não está em contagem (status: ' . $b['status']
                . '). Reabra a contagem (admin) para alterar quantidades.', 409);
        }
        $escopo = in_array(($b['escopo'] ?? 'produtos'), ['produtos', 'equipamentos', 'ambos'], true)
            ? (string)$b['escopo'] : 'produtos';
        $res = $resolverItem($body, $escopo);
        if (isset($res['erro'])) {
            return $err($res['erro'], 422, isset($res['candidatos']) ? ['candidatos' => $res['candidatos']] : []);
        }
        $tipo = $res['tipo'];
        $alvo = $tipo === 'equipamento' ? $res['equipamento'] : $res['produto'];
        $acao = ($body['acao'] ?? 'somar') === 'definir' ? 'definir' : 'somar';
        $qtd = (int)($body['quantidade'] ?? 1);
        if ($acao === 'somar' && $qtd === 0) return $err('Quantidade a somar não pode ser zero.');
        if ($acao === 'definir' && $qtd < 0) return $err('Quantidade contada não pode ser negativa.');
        if (abs($qtd) > 1000000) return $err('Quantidade fora do razoável: confira o valor digitado.');
        $item = $one("SELECT * FROM `{$p}inventario_itens`
                      WHERE balanco_id = ? AND tipo_item = ? AND produtos_id = ? AND equipamentos_id = ? LIMIT 1",
            [$balancoId, $tipo, $tipo === 'produto' ? $alvo['id'] : 0,
             $tipo === 'equipamento' ? $alvo['id'] : 0]);
        if (!$item && $b['modo'] === 'lista') {
            return $err('Item fora da lista fotografada na abertura do balanço (cadastrado depois?). '
                . 'Use um balanço em modo livre para incluí-lo, ou recrie o balanço em lista.', 409);
        }
        $avisos = [];
        // Equipamento é presença: bipar confere (1), bipar de novo avisa
        // sem somar; definir aceita 0 (não encontrado) ou 1 (conferido).
        $novaQtd = function (?int $atual) use ($tipo, $acao, $qtd, $alvo, &$avisos): ?int {
            if ($tipo === 'equipamento') {
                if ($acao === 'definir') return min(1, max(0, $qtd));
                if ($atual === 1) $avisos[] = '"' . $alvo['descricao'] . '" já estava conferido: nada somado.';
                return 1;
            }
            if ($acao === 'definir') return $qtd;
            return $atual === null ? max(0, $qtd) : $atual + $qtd;
        };
        if (!$item) {
            $itemId = $exec("INSERT INTO `{$p}inventario_itens`
                             (balanco_id, tipo_item, produtos_id, equipamentos_id, descricao, codigo_barras,
                              identificador, estoque_sistema, quantidade_contada, preco_custo, preco_venda,
                              contado_por, contado_por_nome, contado_em, bipagens, qtd_anterior)
                             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),1,-1)",
                [$balancoId, $tipo, $tipo === 'produto' ? $alvo['id'] : 0,
                 $tipo === 'equipamento' ? $alvo['id'] : 0,
                 mb_substr($alvo['descricao'], 0, 190),
                 $tipo === 'produto' ? $alvo['codigo_barras'] : '',
                 $tipo === 'produto'
                     ? (trim((string)$alvo['codigo_barras']) ?: (string)$alvo['id'])
                     : $alvo['identificador'],
                 $tipo === 'produto' ? $alvo['estoque'] : 1,
                 $novaQtd(null), $alvo['preco_custo'], $alvo['preco_venda'],
                 $usuarioId ?: null, $usuarioNome]);
            $item = $one("SELECT * FROM `{$p}inventario_itens` WHERE id = ? LIMIT 1", [$itemId]);
        } else {
            $atual = $item['quantidade_contada'] === null ? null : (int)$item['quantidade_contada'];
            $nova = $novaQtd($atual);
            if ($nova === null || $nova < 0) return $err('A contagem de "' . $alvo['descricao'] . '" ficaria negativa: confira a quantidade.');
            $exec("UPDATE `{$p}inventario_itens` SET quantidade_contada = ?, bipagens = bipagens + 1,
                   qtd_anterior = ?, contado_por = ?, contado_por_nome = ?, contado_em = NOW() WHERE id = ?",
                [$nova, $atual === null ? -1 : $atual, $usuarioId ?: null, $usuarioNome, (int)$item['id']]);
            $item = $one("SELECT * FROM `{$p}inventario_itens` WHERE id = ? LIMIT 1", [(int)$item['id']]);
        }
        $totais = $recalcular($balancoId);
        $cego = !empty($b['contagem_cega']) && !$ehAdmin();
        if ($cego) {
            foreach (['total_divergentes', 'qtd_faltando', 'qtd_sobrando',
                      'valor_faltando_custo', 'valor_sobrando_custo',
                      'valor_faltando_venda', 'valor_sobrando_venda'] as $kCego) {
                $totais[$kCego] = null;
            }
        }
        return [200, ['contagem_cega_ativa' => $cego, 'item' => [
                'id' => (int)$item['id'], 'tipo_item' => $tipo,
                'produtos_id' => (int)$item['produtos_id'],
                'equipamentos_id' => (int)($item['equipamentos_id'] ?? 0),
                'descricao' => (string)$item['descricao'], 'codigo_barras' => (string)$item['codigo_barras'],
                'identificador' => (string)($item['identificador'] ?? ''),
                'estoque_sistema' => $cego ? null : (int)$item['estoque_sistema'],
                'quantidade_contada' => $item['quantidade_contada'] === null ? null : (int)$item['quantidade_contada'],
                'divergencia' => $cego ? null
                    : (int)$item['quantidade_contada'] - (int)$item['estoque_sistema'],
                'bipagens' => (int)$item['bipagens']],
            'totais' => $totais, 'avisos' => $avisos]];
    }
    case 'inventario/item_remover': {
        if (!$podeContar()) return $err('Sem permissão para alterar a contagem (pmInventario).', 403);
        $balancoId = (int)($body['balanco_id'] ?? 0);
        $itemId = (int)($body['item_id'] ?? 0);
        $b = $balancoId ? $one("SELECT * FROM `{$p}inventario_balancos` WHERE id = ? LIMIT 1", [$balancoId]) : null;
        if (!$b) return $err('Balanço não encontrado nesta base.', 404);
        if ($b['status'] !== 'contando') return $err('Só é possível remover item com o balanço em contagem.', 409);
        $item = $itemId ? $one("SELECT * FROM `{$p}inventario_itens` WHERE id = ? AND balanco_id = ? LIMIT 1",
            [$itemId, $balancoId]) : null;
        if (!$item) return $err('Item não encontrado neste balanço.', 404);
        if ($b['modo'] === 'lista') {
            // Em lista o item volta a "não contado", nunca some da fotografia.
            $exec("UPDATE `{$p}inventario_itens` SET quantidade_contada = NULL, bipagens = 0,
                   contado_por = NULL, contado_por_nome = '', contado_em = NULL WHERE id = ?", [$itemId]);
        } else {
            $exec("DELETE FROM `{$p}inventario_itens` WHERE id = ?", [$itemId]);
        }
        $historico($balancoId, 'item_removido', 'Contagem removida: ' . $item['descricao']
            . ' (contado: ' . ($item['quantidade_contada'] ?? '—') . ').');
        $recalcular($balancoId);
        return [200, ['balanco' => $detalheBalanco($balancoId)]];
    }
    case 'inventario/fechar_contagem': {
        if (!$podeContar()) return $err('Sem permissão para fechar a contagem (pmInventario).', 403);
        $balancoId = (int)($body['balanco_id'] ?? 0);
        $b = $balancoId ? $one("SELECT * FROM `{$p}inventario_balancos` WHERE id = ? LIMIT 1", [$balancoId]) : null;
        if (!$b) return $err('Balanço não encontrado nesta base.', 404);
        if ($b['status'] !== 'contando') {
            return $err('A contagem deste balanço já foi fechada (status: ' . $b['status'] . ').', 409);
        }
        $totais = $recalcular($balancoId);
        $naoContados = $totais['total_itens'] - $totais['total_contados'];
        if ($b['modo'] === 'lista' && $naoContados > 0 && $config['exigir_contagem_completa']) {
            return $err('Faltam ' . $naoContados . ' produto(s) sem contagem. Conte todos ou desligue '
                . '"Exigir contagem completa" nas configurações do módulo (Extras → Configurações do Painel).', 409,
                ['nao_contados' => $naoContados]);
        }
        if ($totais['total_contados'] === 0) {
            return $err('Nenhum item contado ainda: conte pelo menos um produto antes de fechar.');
        }
        $valorDivergencia = round($totais['valor_faltando_custo'] + $totais['valor_sobrando_custo'], 2);
        $qtdDivergencia = $totais['qtd_faltando'] + $totais['qtd_sobrando'];
        $exigeSegunda = ($config['limite_valor_segunda_aprovacao'] > 0
                && $valorDivergencia > $config['limite_valor_segunda_aprovacao'])
            || ($config['limite_qtd_segunda_aprovacao'] > 0
                && $qtdDivergencia > $config['limite_qtd_segunda_aprovacao']);
        $exec("UPDATE `{$p}inventario_balancos` SET status = 'aguardando_aprovacao',
               exige_segunda_aprovacao = ?, limite_valor_usado = ?, limite_qtd_usado = ?,
               fechado_por = ?, fechado_por_nome = ?, fechado_em = NOW(),
               aprovado1_por = NULL, aprovado1_por_nome = '', aprovado1_em = NULL,
               aprovado2_por = NULL, aprovado2_por_nome = '', aprovado2_em = NULL
               WHERE id = ?",
            [$exigeSegunda ? 1 : 0, $config['limite_valor_segunda_aprovacao'],
             $config['limite_qtd_segunda_aprovacao'], $usuarioId ?: null, $usuarioNome, $balancoId]);
        $naoAchados = $all("SELECT id, equipamentos_id, descricao, identificador
                            FROM `{$p}inventario_itens`
                            WHERE balanco_id = ? AND tipo_item = 'equipamento'
                              AND quantidade_contada = 0 ORDER BY descricao", [$balancoId]);
        foreach ($naoAchados as $na) {
            $exec("UPDATE `{$p}inventario_itens` SET alerta_equipamento = 'pendente'
                   WHERE id = ? AND alerta_equipamento = ''", [(int)$na['id']]);
        }
        if ($naoAchados) {
            $historico($balancoId, 'alerta_equipamento_nao_achado',
                count($naoAchados) . ' equipamento(s) não encontrado(s) na conferência: '
                . implode('; ', array_map(fn($na) => $na['descricao']
                    . ' (' . $na['identificador'] . ')', array_slice($naoAchados, 0, 10)))
                . '. Ação pendente na tela do balanço (marcar inativo ou registrar ocorrência).');
        }
        $historico($balancoId, 'contagem_fechada',
            'Verificação: ' . $totais['total_contados'] . ' contado(s), ' . $totais['total_divergentes']
            . ' divergente(s); faltando ' . $totais['qtd_faltando'] . ' un. (R$ '
            . number_format($totais['valor_faltando_custo'], 2, ',', '.') . ' custo), sobrando '
            . $totais['qtd_sobrando'] . ' un. (R$ '
            . number_format($totais['valor_sobrando_custo'], 2, ',', '.') . ' custo).'
            . ($naoContados > 0 ? ' ' . $naoContados . ' não contado(s) fora do ajuste.' : '')
            . ($exigeSegunda ? ' Acima do limite: exige segunda aprovação de outro admin.' : ''));
        return [200, ['balanco' => $detalheBalanco($balancoId),
            'alertas_equipamentos' => array_map(fn($na) => [
                'item_id' => (int)$na['id'], 'equipamentos_id' => (int)$na['equipamentos_id'],
                'descricao' => (string)$na['descricao'],
                'identificador' => (string)$na['identificador']], $naoAchados),
            'avisos' => ['Contagem fechada e verificada. O estoque ainda NÃO foi ajustado: '
                . 'aguarda aprovação de administrador'
                . ($exigeSegunda ? ' e uma segunda aprovação de outro administrador (acima do limite).' : '.')]]];
    }
    case 'inventario/reabrir': {
        if (!$ehAdmin()) return $err('Reabrir a contagem exige administrador (pmInventarioAdmin).', 403);
        $balancoId = (int)($body['balanco_id'] ?? 0);
        $b = $balancoId ? $one("SELECT * FROM `{$p}inventario_balancos` WHERE id = ? LIMIT 1", [$balancoId]) : null;
        if (!$b) return $err('Balanço não encontrado nesta base.', 404);
        if (!in_array($b['status'], ['aguardando_aprovacao', 'aguardando_segunda_aprovacao'], true)) {
            return $err('Só balanço aguardando aprovação pode reabrir a contagem (status: ' . $b['status'] . ').', 409);
        }
        $exec("UPDATE `{$p}inventario_balancos` SET status = 'contando',
               aprovado1_por = NULL, aprovado1_por_nome = '', aprovado1_em = NULL,
               aprovado2_por = NULL, aprovado2_por_nome = '', aprovado2_em = NULL
               WHERE id = ?", [$balancoId]);
        $historico($balancoId, 'contagem_reaberta', 'Contagem reaberta pelo administrador; aprovações anteriores anuladas.');
        return [200, ['balanco' => $detalheBalanco($balancoId)]];
    }
    case 'inventario/aprovar': {
        if (!$ehAdmin()) return $err('Aprovar balanço exige administrador (pmInventarioAdmin), reconferido na base.', 403);
        $balancoId = (int)($body['balanco_id'] ?? 0);
        $b = $balancoId ? $one("SELECT * FROM `{$p}inventario_balancos` WHERE id = ? LIMIT 1", [$balancoId]) : null;
        if (!$b) return $err('Balanço não encontrado nesta base.', 404);
        if ($b['status'] === 'aguardando_aprovacao') {
            if (!empty($b['exige_segunda_aprovacao'])) {
                $exec("UPDATE `{$p}inventario_balancos` SET status = 'aguardando_segunda_aprovacao',
                       aprovado1_por = ?, aprovado1_por_nome = ?, aprovado1_em = NOW() WHERE id = ?",
                    [$usuarioId ?: null, $usuarioNome, $balancoId]);
                $historico($balancoId, 'aprovacao_1', 'Primeira aprovação registrada. Aguarda segunda aprovação de OUTRO administrador.');
                return [200, ['balanco' => $detalheBalanco($balancoId),
                    'avisos' => ['Primeira aprovação registrada. Como a divergência passou do limite, '
                        . 'outro administrador precisa aprovar antes do ajuste.']]];
            }
            $exec("UPDATE `{$p}inventario_balancos` SET status = 'aprovado',
                   aprovado1_por = ?, aprovado1_por_nome = ?, aprovado1_em = NOW() WHERE id = ?",
                [$usuarioId ?: null, $usuarioNome, $balancoId]);
            $historico($balancoId, 'aprovado', 'Balanço aprovado pelo administrador. Ajuste liberado (ainda não aplicado).');
            return [200, ['balanco' => $detalheBalanco($balancoId),
                'avisos' => ['Balanço aprovado. Use "Aplicar ajuste de estoque" para gravar as divergências.']]];
        }
        if ($b['status'] === 'aguardando_segunda_aprovacao') {
            if ((int)($b['aprovado1_por'] ?? 0) === $usuarioId) {
                return $err('A segunda aprovação precisa ser de OUTRO administrador (a primeira foi sua).', 403);
            }
            $exec("UPDATE `{$p}inventario_balancos` SET status = 'aprovado',
                   aprovado2_por = ?, aprovado2_por_nome = ?, aprovado2_em = NOW() WHERE id = ?",
                [$usuarioId ?: null, $usuarioNome, $balancoId]);
            $historico($balancoId, 'aprovacao_2', 'Segunda aprovação registrada (administrador diferente da primeira). Ajuste liberado.');
            return [200, ['balanco' => $detalheBalanco($balancoId),
                'avisos' => ['Segunda aprovação registrada. Use "Aplicar ajuste de estoque" para gravar as divergências.']]];
        }
        return $err('Este balanço não está aguardando aprovação (status: ' . $b['status'] . ').', 409);
    }
    case 'inventario/recusar': {
        if (!$ehAdmin()) return $err('Recusar balanço exige administrador (pmInventarioAdmin).', 403);
        $balancoId = (int)($body['balanco_id'] ?? 0);
        $motivo = mb_substr(trim((string)($body['motivo'] ?? '')), 0, 500);
        if ($motivo === '') return $err('Informe o motivo da recusa (fica na auditoria).');
        $b = $balancoId ? $one("SELECT * FROM `{$p}inventario_balancos` WHERE id = ? LIMIT 1", [$balancoId]) : null;
        if (!$b) return $err('Balanço não encontrado nesta base.', 404);
        if (!in_array($b['status'], ['aguardando_aprovacao', 'aguardando_segunda_aprovacao'], true)) {
            return $err('Só balanço aguardando aprovação pode ser recusado (status: ' . $b['status'] . ').', 409);
        }
        $exec("UPDATE `{$p}inventario_balancos` SET status = 'recusado',
               recusado_por = ?, recusado_por_nome = ?, recusado_em = NOW(), recusa_motivo = ?
               WHERE id = ?", [$usuarioId ?: null, $usuarioNome, $motivo, $balancoId]);
        $historico($balancoId, 'recusado', 'Balanço recusado: ' . $motivo . ' Estoque não foi ajustado.');
        return [200, ['balanco' => $detalheBalanco($balancoId),
            'avisos' => ['Balanço recusado. Nenhum ajuste de estoque foi feito.']]];
    }
    case 'inventario/cancelar': {
        $balancoId = (int)($body['balanco_id'] ?? 0);
        $b = $balancoId ? $one("SELECT * FROM `{$p}inventario_balancos` WHERE id = ? LIMIT 1", [$balancoId]) : null;
        if (!$b) return $err('Balanço não encontrado nesta base.', 404);
        if (!$ehAdmin() && (int)($b['criado_por'] ?? 0) !== $usuarioId) {
            return $err('Cancelar exige administrador ou quem criou o balanço.', 403);
        }
        if (!in_array($b['status'], ['contando', 'aguardando_aprovacao', 'aguardando_segunda_aprovacao'], true)) {
            return $err('Este balanço não pode mais ser cancelado (status: ' . $b['status'] . ').', 409);
        }
        $exec("UPDATE `{$p}inventario_balancos` SET status = 'cancelado' WHERE id = ?", [$balancoId]);
        $historico($balancoId, 'cancelado', 'Balanço cancelado sem ajuste de estoque.');
        return [200, ['balanco' => $detalheBalanco($balancoId)]];
    }
    case 'inventario/aplicar': {
        if (!$ehAdmin()) return $err('Aplicar ajuste exige administrador (pmInventarioAdmin), reconferido na base.', 403);
        $balancoId = (int)($body['balanco_id'] ?? 0);
        $b = $balancoId ? $one("SELECT * FROM `{$p}inventario_balancos` WHERE id = ? LIMIT 1", [$balancoId]) : null;
        if (!$b) return $err('Balanço não encontrado nesta base.', 404);
        if (!in_array($b['status'], ['aprovado', 'pendente_ajuste'], true)) {
            // Recusa sem aprovação: o coração da regra.
            return $err('Ajuste recusado: este balanço ainda não foi aprovado'
                . (!empty($b['exige_segunda_aprovacao']) && $b['status'] === 'aguardando_segunda_aprovacao'
                    ? ' pela segunda aprovação de outro administrador' : ' por um administrador')
                . ' (status: ' . $b['status'] . '). Nenhum estoque foi alterado.', 409);
        }
        $itens = $all("SELECT * FROM `{$p}inventario_itens`
                       WHERE balanco_id = ? AND quantidade_contada IS NOT NULL
                         AND ajuste_aplicado = 0 ORDER BY id", [$balancoId]);
        $aplicados = 0; $conferidos = 0; $naoEncontrados = 0; $avisos = [];
        foreach ($itens as $it) {
            $delta = (int)$it['quantidade_contada'] - (int)$it['estoque_sistema'];
            if (($it['tipo_item'] ?? 'produto') === 'equipamento') {
                // Equipamento não tem estoque p/ ajustar: aplicar registra
                // a conferência aprovada (conferido x não encontrado) na
                // auditoria, sem mudar status do equipamento sozinho.
                $exec("UPDATE `{$p}inventario_itens` SET ajuste_aplicado = 1, ajuste_delta = ?,
                       estoque_antes = ?, estoque_depois = ?, aplicado_por = ?, aplicado_em = NOW(),
                       ajuste_erro = '' WHERE id = ?",
                    [$delta, (int)$it['estoque_sistema'], (int)$it['quantidade_contada'],
                     $usuarioId ?: null, (int)$it['id']]);
                if ((int)$it['quantidade_contada'] >= 1) $conferidos++; else $naoEncontrados++;
                continue;
            }
            if ($delta === 0) {
                $exec("UPDATE `{$p}inventario_itens` SET ajuste_aplicado = 1, ajuste_delta = 0,
                       estoque_antes = ?, estoque_depois = ?, aplicado_por = ?, aplicado_em = NOW(),
                       ajuste_erro = '' WHERE id = ?",
                    [(int)$it['estoque_sistema'], (int)$it['estoque_sistema'],
                     $usuarioId ?: null, (int)$it['id']]);
                continue;
            }
            $antes = $one("SELECT estoque FROM produtos WHERE idProdutos = ? LIMIT 1",
                [(int)$it['produtos_id']]);
            if (!$antes) {
                $exec("UPDATE `{$p}inventario_itens` SET ajuste_erro = ? WHERE id = ?",
                    ['Produto excluído da base depois da contagem.', (int)$it['id']]);
                $avisos[] = 'Produto excluído da base, ajuste pendente: ' . $it['descricao'];
                continue;
            }
            $r = maposApiRequest($db, $cfg, $ctxFull, 'POST',
                'produtos/' . (int)$it['produtos_id'] . '/estoque', ['quantidade' => $delta]);
            if (empty($r['ok'])) {
                $msg = (string)($r['data']['message'] ?? $r['data']['error']['message'] ?? ('HTTP ' . ($r['status'] ?? '?')));
                $exec("UPDATE `{$p}inventario_itens` SET ajuste_erro = ? WHERE id = ?",
                    [mb_substr($msg, 0, 500), (int)$it['id']]);
                $avisos[] = 'Ajuste pendente em "' . $it['descricao'] . '" (' . sprintf('%+d', $delta)
                    . ' un.): a base recusou — ' . $msg
                    . ' Confira o estoque atual e aplique de novo (não duplica os já aplicados).';
                continue;
            }
            $depois = isset($r['data']['data']['estoque']) ? (int)$r['data']['data']['estoque']
                : (int)$antes['estoque'] + $delta;
            $exec("UPDATE `{$p}inventario_itens` SET ajuste_aplicado = 1, ajuste_delta = ?,
                   estoque_antes = ?, estoque_depois = ?, aplicado_por = ?, aplicado_em = NOW(),
                   ajuste_erro = '' WHERE id = ?",
                [$delta, (int)$antes['estoque'], $depois, $usuarioId ?: null, (int)$it['id']]);
            $aplicados++;
        }
        $restantes = $all("SELECT id FROM `{$p}inventario_itens`
                           WHERE balanco_id = ? AND quantidade_contada IS NOT NULL
                             AND ajuste_aplicado = 0", [$balancoId]);
        if ($restantes) {
            $exec("UPDATE `{$p}inventario_balancos` SET status = 'pendente_ajuste' WHERE id = ?", [$balancoId]);
            $historico($balancoId, 'ajuste_parcial',
                $aplicados . ' ajuste(s) aplicado(s); ' . count($restantes) . ' pendente(s) (ver itens).');
            return [200, ['balanco' => $detalheBalanco($balancoId), 'avisos' => $avisos]];
        }
        $exec("UPDATE `{$p}inventario_balancos` SET status = 'aplicado',
               aplicado_por = ?, aplicado_por_nome = ?, aplicado_em = NOW() WHERE id = ?",
            [$usuarioId ?: null, $usuarioNome, $balancoId]);
        $historico($balancoId, 'ajuste_aplicado',
            'Ajuste aplicado: ' . $aplicados . ' produto(s) corrigido(s) pela divergência aprovada'
            . ($conferidos || $naoEncontrados
                ? '; equipamentos conferidos: ' . $conferidos . ', não encontrados: ' . $naoEncontrados
                  . ' (status do equipamento não muda sozinho)' : '') . '.');
        return [200, ['balanco' => $detalheBalanco($balancoId),
            'avisos' => array_merge($avisos, ['Ajuste aplicado conforme o balanço aprovado.'
                . ($naoEncontrados ? ' ' . $naoEncontrados . ' equipamento(s) não encontrado(s) ficaram registrados na auditoria.' : '')])]];
    }
    case 'inventario/exportar': {
        if (!$podeExportar()) return $err('Exportar inventário exige a permissão pmInventarioExportar. Peça a um administrador.', 403);
        $balancoId = (int)($query['id'] ?? $body['id'] ?? 0);
        $formato = strtolower(trim((string)($query['formato'] ?? $body['formato'] ?? 'csv')));
        if (!in_array($formato, ['csv', 'txt', 'edi', 'xls', 'pdf'], true)) {
            return $err('Formato inválido: use csv, txt, edi, xls ou pdf.');
        }
        $b = $balancoId ? $detalheBalanco($balancoId, false) : null;
        if (!$b) return $err('Balanço não encontrado nesta base.', 404);
        [$nome, $mime, $conteudo] = inventarioGerarArquivo($b, $formato);
        $historico($balancoId, 'exportado', 'Inventário exportado em ' . strtoupper($formato)
            . ' (' . $nome . ', ' . count($b['itens']) . ' item(ns)).');
        return [200, ['arquivo' => ['nome' => $nome, 'mime' => $mime, 'formato' => $formato,
            'conteudo_base64' => base64_encode($conteudo)]]];
    }
    case 'inventario/importar_previa': {
        // Prévia de/para: resolve cada linha do arquivo (coletor, planilha
        // ou EDI), mostra divergências e NÃO aplica nada. Aplicar é o
        // passo seguinte, com confirmação (importar_aplicar).
        if (!$podeImportar()) return $err('Importar contagem exige a permissão pmInventarioImportar. Peça a um administrador.', 403);
        $balancoId = (int)($body['balanco_id'] ?? 0);
        $b = $balancoId ? $one("SELECT * FROM `{$p}inventario_balancos` WHERE id = ? LIMIT 1", [$balancoId]) : null;
        if (!$b) return $err('Balanço não encontrado nesta base.', 404);
        if ($b['status'] !== 'contando') {
            return $err('Só balanço em contagem recebe importação (status: ' . $b['status']
                . '). Reabra a contagem (admin) para importar.', 409);
        }
        $formato = strtolower(trim((string)($body['formato'] ?? '')));
        $nomeArquivo = mb_substr(trim((string)($body['nome_arquivo'] ?? '')), 0, 190);
        if ($formato === '' && preg_match('/\.(csv|txt|edi|xls|xlsx)$/i', $nomeArquivo, $m)) {
            $formato = strtolower($m[1]);
        }
        if (!in_array($formato, ['csv', 'txt', 'edi', 'xls', 'xlsx'], true)) {
            return $err('Formato não reconhecido: envie CSV, TXT (coletor), EDI, XLS ou XLSX.');
        }
        $conteudo = base64_decode((string)($body['conteudo_base64'] ?? ''), true);
        if ($conteudo === false || $conteudo === '') return $err('Arquivo vazio ou ilegível: confira e envie de novo.');
        if (strlen($conteudo) > 2 * 1024 * 1024) return $err('Arquivo grande demais (máx. 2 MB): divida a contagem.');
        $parse = inventarioParseImportacao($formato, $conteudo);
        if (isset($parse['erro'])) return $err($parse['erro']);
        $linhasArquivo = (array)($parse['linhas'] ?? []);
        if (!$linhasArquivo) return $err('Nenhuma linha de contagem no arquivo. Layout: identificador;quantidade por linha.');
        if (count($linhasArquivo) > 5000) return $err('Arquivo com linhas demais (máx. 5000): divida a contagem.');
        $escopo = in_array(($b['escopo'] ?? 'produtos'), ['produtos', 'equipamentos', 'ambos'], true)
            ? (string)$b['escopo'] : 'produtos';
        $itensAtuais = [];
        foreach ($all("SELECT * FROM `{$p}inventario_itens` WHERE balanco_id = ?", [$balancoId]) as $it) {
            $itensAtuais[($it['tipo_item'] ?? 'produto') . ':' . (int)($it['produtos_id'] ?: $it['equipamentos_id'])] = $it;
        }
        $previa = []; $aplicaveis = []; $vistos = [];
        $resumo = ['linhas' => count($linhasArquivo), 'ok' => 0, 'erros' => 0,
            'ambiguos' => 0, 'duplicados' => 0, 'divergentes' => 0];
        foreach ($linhasArquivo as $linha) {
            $ident = trim((string)$linha['identificador']);
            $qtdArquivo = (int)$linha['quantidade'];
            $base = ['identificador' => $ident, 'quantidade_arquivo' => $qtdArquivo,
                'tipo' => '', 'id' => 0, 'descricao' => '', 'sistema' => null,
                'contado_atual' => null, 'divergencia' => null, 'status' => 'erro', 'mensagem' => ''];
            if (empty($linha['quantidade_valida'])) {
                $base['mensagem'] = (string)($linha['erro_linha'] ?? 'Quantidade inválida no arquivo.');
                $previa[] = $base; $resumo['erros']++;
                continue;
            }
            $escopoLinha = $escopo;
            if (($linha['tipo_hint'] ?? '') === 'produto' && $escopo !== 'equipamentos') $escopoLinha = 'produtos';
            if (($linha['tipo_hint'] ?? '') === 'equipamento' && $escopo !== 'produtos') $escopoLinha = 'equipamentos';
            $res = $resolverItem(['codigo' => $ident], $escopoLinha);
            if (isset($res['erro'])) {
                $base['status'] = !empty($res['candidatos']) ? 'ambiguo' : 'erro';
                $base['mensagem'] = $res['erro'];
                $base['candidatos'] = (array)($res['candidatos'] ?? []);
                $previa[] = $base;
                $resumo[$base['status'] === 'ambiguo' ? 'ambiguos' : 'erros']++;
                continue;
            }
            $tipo = $res['tipo'];
            $alvo = $tipo === 'equipamento' ? $res['equipamento'] : $res['produto'];
            $chave = $tipo . ':' . $alvo['id'];
            $itemAtual = $itensAtuais[$chave] ?? null;
            if (!$itemAtual && $b['modo'] === 'lista') {
                $base['tipo'] = $tipo; $base['id'] = (int)$alvo['id'];
                $base['descricao'] = (string)$alvo['descricao'];
                $base['mensagem'] = 'Fora da lista fotografada na abertura do balanço: não entra nesta importação.';
                $previa[] = $base; $resumo['erros']++;
                continue;
            }
            $sistema = $itemAtual ? (int)$itemAtual['estoque_sistema']
                : ($tipo === 'produto' ? (int)$alvo['estoque'] : 1);
            $qtdFinal = $tipo === 'equipamento' ? min(1, max(0, $qtdArquivo)) : max(0, $qtdArquivo);
            $duplicado = isset($vistos[$chave]);
            if ($duplicado) {
                // Mesmo item repetido no arquivo (bipagens do coletor):
                // soma p/ produto, presença p/ equipamento.
                $resumo['duplicados']++;
                $qtdFinal = $tipo === 'equipamento' ? 1
                    : (int)$aplicaveis[$chave]['quantidade'] + $qtdFinal;
            }
            $vistos[$chave] = true;
            $aplicaveis[$chave] = ['tipo' => $tipo, 'id' => (int)$alvo['id'],
                'identificador' => $tipo === 'equipamento' ? $alvo['identificador']
                    : (trim((string)$alvo['codigo_barras']) ?: (string)$alvo['id']),
                'descricao' => (string)$alvo['descricao'], 'quantidade' => $qtdFinal];
            $base['tipo'] = $tipo; $base['id'] = (int)$alvo['id'];
            $base['descricao'] = (string)$alvo['descricao'];
            $base['sistema'] = $sistema;
            $base['contado_atual'] = $itemAtual && $itemAtual['quantidade_contada'] !== null
                ? (int)$itemAtual['quantidade_contada'] : null;
            $base['quantidade_final'] = $qtdFinal;
            $base['divergencia'] = $qtdFinal - $sistema;
            $base['status'] = 'ok';
            $base['mensagem'] = $duplicado ? 'Repetido no arquivo: quantidades somadas.' : '';
            if ($base['divergencia'] !== 0) $resumo['divergentes']++;
            $previa[] = $base; $resumo['ok']++;
        }
        $uuid = function_exists('random_bytes')
            ? bin2hex(random_bytes(16)) : md5(uniqid('inv-imp-', true));
        $importacaoId = $exec("INSERT INTO `{$p}inventario_importacoes`
            (uuid, balanco_id, formato, nome_arquivo, hash_arquivo, linhas_json, resumo_json,
             status, criado_por, criado_por_nome) VALUES (?,?,?,?,?,?,?,?,?,?)",
            [$uuid, $balancoId, $formato, $nomeArquivo, hash('sha256', $conteudo),
             json_encode(array_values($aplicaveis), JSON_UNESCAPED_UNICODE),
             json_encode($resumo, JSON_UNESCAPED_UNICODE), 'previa',
             $usuarioId ?: null, $usuarioNome]);
        $historico($balancoId, 'importacao_previa', 'Prévia de importação ' . strtoupper($formato)
            . ($nomeArquivo !== '' ? ' (' . $nomeArquivo . ')' : '') . ': ' . $resumo['ok']
            . ' linha(s) ok, ' . $resumo['erros'] . ' erro(s), ' . $resumo['ambiguos']
            . ' ambígua(s). Nada foi aplicado ainda.');
        return [200, ['importacao' => ['id' => $importacaoId, 'uuid' => $uuid,
                'formato' => $formato, 'nome_arquivo' => $nomeArquivo],
            'previa' => $previa, 'resumo' => $resumo,
            'avisos' => ['Prévia pronta: nada foi aplicado. Confira as divergências e confirme para gravar a contagem.']]];
    }
    case 'inventario/importar_aplicar': {
        if (!$podeImportar()) return $err('Importar contagem exige a permissão pmInventarioImportar. Peça a um administrador.', 403);
        if (empty($body['confirmar'])) {
            return $err('Importação não confirmada: confira a prévia e confirme para aplicar. Nada foi gravado.', 409);
        }
        $impId = (int)($body['importacao_id'] ?? 0);
        $impUuid = trim((string)($body['importacao_uuid'] ?? ''));
        $imp = $impId ? $one("SELECT * FROM `{$p}inventario_importacoes` WHERE id = ? LIMIT 1", [$impId])
            : ($impUuid !== '' ? $one("SELECT * FROM `{$p}inventario_importacoes` WHERE uuid = ? LIMIT 1", [$impUuid]) : null);
        if (!$imp) return $err('Prévia de importação não encontrada: envie o arquivo de novo.', 404);
        $balancoId = (int)$imp['balanco_id'];
        if ($imp['status'] === 'aplicada') {
            return [200, ['balanco' => $detalheBalanco($balancoId), 'ja_aplicada' => true,
                'avisos' => ['Esta importação já estava aplicada: nada foi duplicado.']]];
        }
        if ($imp['status'] !== 'previa') return $err('Esta importação não pode ser aplicada (status: ' . $imp['status'] . ').', 409);
        $b = $one("SELECT * FROM `{$p}inventario_balancos` WHERE id = ? LIMIT 1", [$balancoId]);
        if (!$b) return $err('Balanço não encontrado nesta base.', 404);
        if ($b['status'] !== 'contando') {
            return $err('Este balanço não está em contagem (status: ' . $b['status'] . '): importação não aplicada.', 409);
        }
        $linhas = json_decode((string)($imp['linhas_json'] ?? '[]'), true) ?: [];
        $aplicadas = 0; $ignoradas = 0;
        foreach ($linhas as $linha) {
            $tipo = (($linha['tipo'] ?? 'produto') === 'equipamento') ? 'equipamento' : 'produto';
            $alvoId = (int)($linha['id'] ?? 0);
            $qtd = $tipo === 'equipamento' ? min(1, max(0, (int)$linha['quantidade']))
                : max(0, (int)$linha['quantidade']);
            $item = $one("SELECT * FROM `{$p}inventario_itens`
                          WHERE balanco_id = ? AND tipo_item = ? AND produtos_id = ? AND equipamentos_id = ? LIMIT 1",
                [$balancoId, $tipo, $tipo === 'produto' ? $alvoId : 0,
                 $tipo === 'equipamento' ? $alvoId : 0]);
            if (!$item && $b['modo'] === 'lista') { $ignoradas++; continue; }
            if (!$item) {
                // Modo livre: fotografia na entrada, como na bipagem.
                $res = $resolverItem($tipo === 'equipamento'
                    ? ['equipamento_id' => $alvoId] : ['produto_id' => $alvoId],
                    (string)($b['escopo'] ?? 'ambos'));
                if (isset($res['erro'])) { $ignoradas++; continue; }
                $alvo = $tipo === 'equipamento' ? $res['equipamento'] : $res['produto'];
                $exec("INSERT INTO `{$p}inventario_itens`
                       (balanco_id, tipo_item, produtos_id, equipamentos_id, descricao, codigo_barras,
                        identificador, estoque_sistema, quantidade_contada, preco_custo, preco_venda,
                        contado_por, contado_por_nome, contado_em, bipagens)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),1)",
                    [$balancoId, $tipo, $tipo === 'produto' ? $alvoId : 0,
                     $tipo === 'equipamento' ? $alvoId : 0,
                     mb_substr((string)$alvo['descricao'], 0, 190),
                     $tipo === 'produto' ? (string)$alvo['codigo_barras'] : '',
                     (string)($linha['identificador'] ?? ''),
                     $tipo === 'produto' ? (int)$alvo['estoque'] : 1, $qtd,
                     (float)$alvo['preco_custo'], (float)$alvo['preco_venda'],
                     $usuarioId ?: null, $usuarioNome]);
            } else {
                $exec("UPDATE `{$p}inventario_itens` SET quantidade_contada = ?,
                       bipagens = bipagens + 1, contado_por = ?, contado_por_nome = ?,
                       contado_em = NOW() WHERE id = ?",
                    [$qtd, $usuarioId ?: null, $usuarioNome, (int)$item['id']]);
            }
            $aplicadas++;
        }
        $exec("UPDATE `{$p}inventario_importacoes` SET status = 'aplicada',
               aplicado_por = ?, aplicado_por_nome = ?, aplicado_em = NOW() WHERE id = ?",
            [$usuarioId ?: null, $usuarioNome, (int)$imp['id']]);
        $recalcular($balancoId);
        $historico($balancoId, 'importacao_aplicada', 'Importação ' . strtoupper((string)$imp['formato'])
            . ' aplicada após confirmação: ' . $aplicadas . ' item(ns) gravado(s) na contagem'
            . ($ignoradas ? ', ' . $ignoradas . ' ignorado(s)' : '')
            . '. Estoque só muda após fechar, aprovar e aplicar o balanço.');
        return [200, ['balanco' => $detalheBalanco($balancoId),
            'avisos' => ['Contagem importada (' . $aplicadas . ' item(ns)). Feche a contagem para verificar; o estoque só muda após aprovação.']]];
    }
    case 'inventario/desfazer': {
        // Desfaz a última bipagem/contagem (qtd_anterior gravada no
        // contar; -1 = item nasceu naquela bipagem).
        if (!$podeContar()) return $err('Sem permissão para alterar a contagem (pmInventario).', 403);
        $balancoId = (int)($body['balanco_id'] ?? 0);
        $b = $balancoId ? $one("SELECT * FROM `{$p}inventario_balancos` WHERE id = ? LIMIT 1", [$balancoId]) : null;
        if (!$b) return $err('Balanço não encontrado nesta base.', 404);
        if ($b['status'] !== 'contando') return $err('Só dá para desfazer com o balanço em contagem.', 409);
        $item = $one("SELECT * FROM `{$p}inventario_itens`
                      WHERE balanco_id = ? AND qtd_anterior IS NOT NULL
                      ORDER BY contado_em DESC, id DESC LIMIT 1", [$balancoId]);
        if (!$item) return $err('Nada para desfazer: nenhuma bipagem registrada nesta sessão de contagem.', 409);
        $anterior = (int)$item['qtd_anterior'];
        if ($anterior < 0 && $b['modo'] === 'livre') {
            $exec("DELETE FROM `{$p}inventario_itens` WHERE id = ?", [(int)$item['id']]);
        } else {
            $exec("UPDATE `{$p}inventario_itens` SET quantidade_contada = ?,
                   bipagens = GREATEST(bipagens - 1, 0), qtd_anterior = NULL WHERE id = ?",
                [$anterior < 0 ? null : $anterior, (int)$item['id']]);
        }
        $historico($balancoId, 'bipagem_desfeita', 'Última contagem desfeita: '
            . $item['descricao'] . ' voltou para '
            . ($anterior < 0 ? 'não contado' : (string)$anterior) . '.');
        $recalcular($balancoId);
        return [200, ['balanco' => $detalheBalanco($balancoId),
            'avisos' => ['Bipagem desfeita: ' . $item['descricao'] . '.']]];
    }
    case 'inventario/recontagem': {
        // Novo balanço em lista só com os divergentes do original
        // (sistema fotografado do original), ligado por recontagem_de_id.
        if (!$podeContar()) return $err('Sem permissão para criar balanço (pmInventario).', 403);
        $balancoId = (int)($body['balanco_id'] ?? 0);
        $origem = $balancoId ? $one("SELECT * FROM `{$p}inventario_balancos` WHERE id = ? LIMIT 1", [$balancoId]) : null;
        if (!$origem) return $err('Balanço não encontrado nesta base.', 404);
        if ($origem['status'] === 'contando') {
            return $err('Feche a contagem antes de recontar os divergentes.', 409);
        }
        $divergentes = $all("SELECT * FROM `{$p}inventario_itens`
                             WHERE balanco_id = ? AND quantidade_contada IS NOT NULL
                               AND quantidade_contada <> estoque_sistema ORDER BY descricao",
            [$balancoId]);
        if (!$divergentes) return $err('Nenhum item divergente neste balanço: nada para recontar.', 409);
        $novoId = $exec("INSERT INTO `{$p}inventario_balancos`
                         (titulo, modo, escopo, status, observacoes, criado_por, criado_por_nome,
                          recontagem_de_id, contagem_cega)
                         VALUES (?,?,?,?,?,?,?,?,?)",
            ['Recontagem de ' . ($origem['codigo'] ?: ('#' . $balancoId)), 'lista',
             (string)($origem['escopo'] ?? 'produtos'), 'contando',
             'Recontagem dos ' . count($divergentes) . ' divergente(s) do balanço '
                 . ($origem['codigo'] ?: ('#' . $balancoId)) . '.',
             $usuarioId ?: null, $usuarioNome, $balancoId,
             !empty($origem['contagem_cega']) ? 1 : 0]);
        if (!$novoId) return $err('Não foi possível criar a recontagem. Tente de novo.', 500);
        $exec("UPDATE `{$p}inventario_balancos` SET codigo = ? WHERE id = ?",
            ['INV-' . str_pad((string)$novoId, 6, '0', STR_PAD_LEFT), $novoId]);
        foreach ($divergentes as $it) {
            $exec("INSERT INTO `{$p}inventario_itens`
                   (balanco_id, tipo_item, produtos_id, equipamentos_id, descricao, codigo_barras,
                    identificador, estoque_sistema, preco_custo, preco_venda)
                   VALUES (?,?,?,?,?,?,?,?,?,?)",
                [$novoId, (string)$it['tipo_item'], (int)$it['produtos_id'],
                 (int)$it['equipamentos_id'], (string)$it['descricao'],
                 (string)$it['codigo_barras'], (string)$it['identificador'],
                 (int)$it['estoque_sistema'], (float)$it['preco_custo'],
                 (float)$it['preco_venda']]);
        }
        $recalcular($novoId);
        $historico($balancoId, 'recontagem_criada', 'Recontagem criada (balanço #'
            . $novoId . ') com ' . count($divergentes) . ' divergente(s).');
        $historico($novoId, 'criado', 'Recontagem dos divergentes do balanço '
            . ($origem['codigo'] ?: ('#' . $balancoId)) . '.');
        return [201, ['balanco' => $detalheBalanco($novoId),
            'avisos' => ['Recontagem criada com ' . count($divergentes)
                . ' item(ns) divergente(s). O balanço original não foi alterado.']]];
    }
    case 'inventario/equipamento_alerta': {
        // Ação sobre equipamento não achado: marcar inativo (extensão
        // Equipamentos, com motivo) ou só registrar a ocorrência.
        if (!$ehAdmin()) return $err('Tratar alerta de equipamento exige administrador (pmInventarioAdmin).', 403);
        $balancoId = (int)($body['balanco_id'] ?? 0);
        $itemId = (int)($body['item_id'] ?? 0);
        $acao = (string)($body['acao'] ?? '');
        if (!in_array($acao, ['marcar_inativo', 'registrar_ocorrencia'], true)) {
            return $err('Ação inválida: use marcar_inativo ou registrar_ocorrencia.');
        }
        $item = $itemId ? $one("SELECT * FROM `{$p}inventario_itens`
                                WHERE id = ? AND balanco_id = ? AND tipo_item = 'equipamento' LIMIT 1",
            [$itemId, $balancoId]) : null;
        if (!$item) return $err('Item de equipamento não encontrado neste balanço.', 404);
        if ((int)($item['quantidade_contada'] ?? 1) !== 0) {
            return $err('Este equipamento foi conferido: não há alerta para tratar.', 409);
        }
        $motivo = mb_substr(trim((string)($body['motivo'] ?? '')), 0, 500)
            ?: 'Não encontrado na conferência do inventário.';
        if ($acao === 'marcar_inativo') {
            try {
                $exec("UPDATE `{$p}equipamentos_ext` SET status = 'inativo'
                       WHERE equipamento_id = ?", [(int)$item['equipamentos_id']]);
            } catch (Throwable $e) {
                return $err('Módulo Equipamentos não instalado nesta base: registre a ocorrência ou instale o módulo para inativar.', 409);
            }
        }
        $exec("UPDATE `{$p}inventario_itens` SET alerta_equipamento = ? WHERE id = ?",
            [$acao === 'marcar_inativo' ? 'inativado' : 'ocorrencia_registrada', $itemId]);
        $historico($balancoId, 'alerta_equipamento_tratado',
            ($acao === 'marcar_inativo' ? 'Equipamento marcado inativo' : 'Ocorrência registrada')
            . ': ' . $item['descricao'] . ' (' . $item['identificador'] . '). Motivo: ' . $motivo);
        return [200, ['balanco' => $detalheBalanco($balancoId),
            'avisos' => [$acao === 'marcar_inativo'
                ? 'Equipamento marcado como inativo.'
                : 'Ocorrência registrada na auditoria do balanço.']]];
    }
    case 'inventario/produto_cadastrar': {
        // Produto bipado sem cadastro: cadastra pela APIv2 (estoque 0)
        // e já conta no balanço em andamento.
        if (!$podeContar()) return $err('Sem permissão para contar (pmInventario).', 403);
        $balancoId = (int)($body['balanco_id'] ?? 0);
        $b = $balancoId ? $one("SELECT * FROM `{$p}inventario_balancos` WHERE id = ? LIMIT 1", [$balancoId]) : null;
        if (!$b) return $err('Balanço não encontrado nesta base.', 404);
        if ($b['status'] !== 'contando') return $err('Este balanço não está em contagem.', 409);
        if (($b['escopo'] ?? 'produtos') === 'equipamentos') {
            return $err('Este balanço é só de equipamentos: produto não entra.', 409);
        }
        $descricao = mb_substr(trim((string)($body['descricao'] ?? '')), 0, 80);
        if ($descricao === '') return $err('Informe a descrição do produto novo.');
        $codigo = mb_substr(trim((string)($body['codigo'] ?? '')), 0, 70);
        if ($codigo !== '') {
            $ja = $one('SELECT idProdutos FROM produtos WHERE codDeBarra = ? LIMIT 1', [$codigo]);
            if ($ja) return $err('Já existe produto com este código (#' . (int)$ja['idProdutos']
                . '): conte pelo código em vez de cadastrar outro.', 409);
        }
        $payload = ['descricao' => $descricao, 'unidade' => 'UN',
            'preco_compra' => number_format(max(0, (float)($body['preco_custo'] ?? 0)), 2, '.', ''),
            'preco_venda' => number_format(max(0, (float)($body['preco_venda'] ?? 0)), 2, '.', ''),
            'estoque' => 0, 'entrada' => true, 'saida' => true];
        if ($codigo !== '') $payload['codigo_barras'] = $codigo;
        $r = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'produtos', $payload);
        $novoId = (int)($r['data']['data']['id'] ?? 0);
        if (!$r['ok'] || !$novoId) {
            return $err('Cadastro do produto recusado pela base (HTTP ' . ($r['status'] ?? '?')
                . '). Confira os dados ou cadastre direto na base.', 502);
        }
        $qtd = max(0, (int)($body['quantidade'] ?? 1));
        $exec("INSERT INTO `{$p}inventario_itens`
               (balanco_id, tipo_item, produtos_id, equipamentos_id, descricao, codigo_barras,
                identificador, estoque_sistema, quantidade_contada, preco_custo, preco_venda,
                contado_por, contado_por_nome, contado_em, bipagens, qtd_anterior)
               VALUES (?,'produto',?,0,?,?,?,0,?,?,?,?,?,NOW(),1,-1)",
            [$balancoId, $novoId, $descricao, $codigo,
             $codigo !== '' ? $codigo : (string)$novoId, $qtd,
             max(0, (float)($body['preco_custo'] ?? 0)),
             max(0, (float)($body['preco_venda'] ?? 0)),
             $usuarioId ?: null, $usuarioNome]);
        $recalcular($balancoId);
        $historico($balancoId, 'produto_cadastrado_contado',
            'Produto sem cadastro cadastrado e contado: ' . $descricao
            . ' (#' . $novoId . ', ' . $qtd . ' un.; estoque do sistema 0).');
        return [201, ['balanco' => $detalheBalanco($balancoId), 'produto_id' => $novoId,
            'avisos' => ['Produto cadastrado e contado (' . $qtd . ' un.). '
                . 'O ajuste de estoque segue o fluxo normal de aprovação.']]];
    }
    case 'inventario/relatorios': {
        if (!$ehAdmin()) return $err('Relatórios de inventário exigem administrador (pmInventarioAdmin).', 403);
        $inicio = trim((string)($query['inicio'] ?? ''));
        $fim = trim((string)($query['fim'] ?? ''));
        $inicioDt = preg_match('/^\d{4}-\d{2}-\d{2}$/', $inicio) ? $inicio . ' 00:00:00'
            : date('Y-m-d 00:00:00', strtotime('-89 days'));
        $fimDt = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fim) ? $fim . ' 23:59:59' : date('Y-m-d 23:59:59');
        $num = function (array $rows): array {
            foreach ($rows as &$r) {
                foreach ($r as $k => $v) if (is_numeric($v)) $r[$k] = $v + 0;
            }
            unset($r);
            return $rows;
        };
        $porStatus = $num($all("SELECT status, COUNT(*) AS balancos,
                COALESCE(SUM(qtd_faltando),0) AS qtd_faltando, COALESCE(SUM(qtd_sobrando),0) AS qtd_sobrando,
                COALESCE(SUM(valor_faltando_custo),0) AS valor_faltando_custo,
                COALESCE(SUM(valor_sobrando_custo),0) AS valor_sobrando_custo
            FROM `{$p}inventario_balancos` WHERE created_at BETWEEN ? AND ?
            GROUP BY status ORDER BY balancos DESC", [$inicioDt, $fimDt]));
        $aplicados = $num($all("SELECT COUNT(*) AS balancos,
                COALESCE(SUM(qtd_faltando),0) AS qtd_faltando, COALESCE(SUM(qtd_sobrando),0) AS qtd_sobrando,
                COALESCE(SUM(valor_faltando_custo),0) AS valor_faltando_custo,
                COALESCE(SUM(valor_sobrando_custo),0) AS valor_sobrando_custo,
                COALESCE(SUM(valor_faltando_venda),0) AS valor_faltando_venda,
                COALESCE(SUM(valor_sobrando_venda),0) AS valor_sobrando_venda
            FROM `{$p}inventario_balancos`
            WHERE status = 'aplicado' AND aplicado_em BETWEEN ? AND ?", [$inicioDt, $fimDt]));
        $topDivergentes = $num($all("SELECT i.produtos_id, i.descricao, i.codigo_barras,
                COUNT(*) AS vezes, COALESCE(SUM(i.quantidade_contada - i.estoque_sistema),0) AS divergencia_total,
                COALESCE(SUM(ABS(i.quantidade_contada - i.estoque_sistema) * i.preco_custo),0) AS valor_custo
            FROM `{$p}inventario_itens` i
            JOIN `{$p}inventario_balancos` b ON b.id = i.balanco_id
            WHERE b.created_at BETWEEN ? AND ? AND i.quantidade_contada IS NOT NULL
              AND i.quantidade_contada <> i.estoque_sistema
            GROUP BY i.produtos_id, i.descricao, i.codigo_barras
            ORDER BY valor_custo DESC LIMIT 20", [$inicioDt, $fimDt]));
        $pendentes = $num($all("SELECT id, codigo, titulo, status, total_divergentes,
                qtd_faltando, qtd_sobrando, valor_faltando_custo, valor_sobrando_custo,
                exige_segunda_aprovacao, created_at
            FROM `{$p}inventario_balancos`
            WHERE status IN ('contando','aguardando_aprovacao','aguardando_segunda_aprovacao','aprovado','pendente_ajuste')
            ORDER BY id DESC LIMIT 50"));
        $auditoria = $all("SELECT h.balanco_id, b.codigo, h.evento, h.detalhe, h.usuario_nome, h.created_at
            FROM `{$p}inventario_historico` h
            JOIN `{$p}inventario_balancos` b ON b.id = h.balanco_id
            WHERE h.created_at BETWEEN ? AND ?
            ORDER BY h.id DESC LIMIT 100", [$inicioDt, $fimDt]);
        return [200, ['periodo' => ['inicio' => substr($inicioDt, 0, 10), 'fim' => substr($fimDt, 0, 10)],
            'por_status' => $porStatus, 'aplicados' => $aplicados[0] ?? [],
            'top_divergentes' => $topDivergentes, 'pendentes' => $pendentes,
            'auditoria' => $auditoria, 'config' => $config]];
    }
    }
    } catch (Throwable $e) {
        error_log('[inventario] ' . get_class($e) . ' ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine());
        return [500, ['code' => 'INTERNAL', 'message' => 'Erro tratado no Painel ao processar Inventário. Tente de novo; se repetir, confira o log do Painel.']];
    } finally {
        $conn->close();
    }
    return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de Inventário não encontrada.']];
}
