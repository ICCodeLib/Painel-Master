<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: cliente-pagamentos (geração 1.8.8m)
 * Área do cliente (mine da base): o que ele ainda precisa pagar,
 * pagamento via Pix com comprovante (imagem ou link) enviado pelo
 * cliente e conferência da equipe — a baixa só acontece depois que
 * a equipe aprova. Rotas cliente/* na ponte módulo→Painel, só com a
 * chave do módulo Crediário do Cliente (mapos-pagar-depois), no
 * mesmo padrão de moduleApiCrediario (lib/crediario.php).
 * Contrato completo: docs/CLIENTE-PAGAMENTOS-BACKEND.md.
 * Valores sempre em CENTAVOS (inteiro). Licença: MIT
 */

/**
 * Gate da config area_cliente_ativa (central, padrão ligado):
 * desligada, o cliente não vê pendências nem envia comprovante
 * (403 AREA_CLIENTE_DESATIVADA, mensagem curta p/ a tela do mine).
 * Histórico do cliente e fila/conferir/arquivo da equipe continuam,
 * p/ fechar o que já foi enviado. Retorna a resposta de erro ou
 * null quando a rota pode seguir.
 */
function clientePagamentosGateAreaCliente(string $route, array $config): ?array {
    if (!in_array($route, ['cliente/pendencias', 'cliente/comprovante/enviar'], true)) {
        return null;
    }
    // Sem a chave (config antiga) vale o padrão: ligado.
    if (!array_key_exists('area_cliente_ativa', $config)
        || !empty($config['area_cliente_ativa'])) return null;
    return [403, ['code' => 'AREA_CLIENTE_DESATIVADA',
        'message' => 'Pagamentos pela área do cliente estão desligados no momento. Fale com a loja.']];
}

/** Limites do envio de comprovante pelo cliente. */
function clientePagamentosLimites(): array {
    return ['imagem_max_bytes' => 5 * 1024 * 1024, 'envios_dia' => 10,
            'link_max' => 500, 'observacao_max' => 255];
}

/**
 * Tabela própria app_cliente_comprovantes no banco da base (prefixo
 * configurável, criada idempotente só pelo Painel — padrão app_*).
 * O arquivo da imagem NÃO fica no banco nem em pasta pública: vai
 * p/ storage/cliente-comprovantes/<instalação>/<hash>.<ext> do
 * Painel (deny .htaccess + index 403) e só sai pela rota
 * cliente/comprovante/arquivo, p/ equipe com permissão. A coluna
 * `arquivo` guarda só o nome interno (nunca exposto na API).
 */
function ensureClienteComprovantesSchema(mysqli|PmBaseDb $conn, string $prefix = 'app_'): void {
    $p = sanitizeMaposTablePrefix($prefix);
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}cliente_comprovantes` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `cliente_id` INT NOT NULL, `cliente_nome` VARCHAR(180) NULL,
      `referencia_tipo` VARCHAR(16) NOT NULL DEFAULT 'geral',
      `referencia_id` INT NULL,
      `referencia_descricao` VARCHAR(255) NULL,
      `valor_centavos` BIGINT NOT NULL DEFAULT 0,
      `valor_pendencia_centavos` BIGINT NULL,
      `tipo_envio` VARCHAR(8) NOT NULL DEFAULT 'imagem',
      `arquivo` VARCHAR(80) NULL, `mime` VARCHAR(40) NULL,
      `tamanho` INT NOT NULL DEFAULT 0, `hash` VARCHAR(64) NOT NULL DEFAULT '',
      `link` VARCHAR(500) NULL, `observacao` VARCHAR(255) NULL,
      `status` VARCHAR(12) NOT NULL DEFAULT 'pendente',
      `motivo_recusa` VARCHAR(255) NULL,
      `conferido_por` INT NULL, `conferido_por_nome` VARCHAR(120) NULL,
      `conferido_em` DATETIME NULL,
      `valor_aprovado_centavos` BIGINT NULL,
      `baixa_detalhe` VARCHAR(500) NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `idx_cli_comp_cliente` (`cliente_id`,`id`),
      KEY `idx_cli_comp_status` (`status`,`id`),
      KEY `idx_cli_comp_hash` (`cliente_id`,`hash`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/** Pasta protegida dos arquivos de comprovante desta instalação. */
function clientePagamentosStorageDir(int $installationId): string {
    return dirname(__DIR__) . '/storage/cliente-comprovantes/' . max(0, $installationId);
}

/** Cria a pasta (0750) com deny + index 403, como storage/modules. */
function clientePagamentosGarantirStorage(string $dir): bool {
    if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) return false;
    // Pasta-mãe também protegida (listagem/arquivo direto nunca).
    $mae = dirname($dir);
    if (basename($mae) === 'cliente-comprovantes' && !is_file($mae . '/.htaccess')) {
        @file_put_contents($mae . '/.htaccess',
            "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n"
            . "<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
        @file_put_contents($mae . '/index.php',
            "<?php\nhttp_response_code(403);\nexit('403 Forbidden - Acesso restrito.');\n");
    }
    if (!is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess',
            "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n"
            . "<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
    }
    if (!is_file($dir . '/index.php')) {
        @file_put_contents($dir . '/index.php',
            "<?php\nhttp_response_code(403);\nexit('403 Forbidden - Acesso restrito.');\n");
    }
    return is_writable($dir);
}

/**
 * Valida a imagem do comprovante (base64, data URI aceita): JPG/PNG/
 * WEBP até 5 MB, MIME conferido pelo conteúdo (finfo + dimensões),
 * nunca pelo nome declarado. Retorna [bytes, mime, ext, erro].
 */
function clientePagamentosValidarImagem(string $base64): array {
    $b64 = trim($base64);
    if (preg_match('#^data:[^;,]+;base64,#i', $b64)) {
        $b64 = (string)preg_replace('#^data:[^;,]+;base64,#i', '', $b64);
    }
    $b64 = preg_replace('/\s+/', '', $b64) ?? '';
    if ($b64 === '') return [null, null, null, 'Envie a imagem do comprovante ou um link.'];
    $max = clientePagamentosLimites()['imagem_max_bytes'];
    if (strlen($b64) > (int)ceil($max * 4 / 3) + 8) {
        return [null, null, null, 'Imagem maior que 5 MB. Envie uma foto menor do comprovante.'];
    }
    $bytes = base64_decode($b64, true);
    if ($bytes === false || $bytes === '') {
        return [null, null, null, 'Imagem inválida. Envie JPG, PNG ou WEBP do comprovante.'];
    }
    if (strlen($bytes) > $max) {
        return [null, null, null, 'Imagem maior que 5 MB. Envie uma foto menor do comprovante.'];
    }
    $mime = null;
    if (class_exists('finfo')) {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: null;
    }
    $info = @getimagesizefromstring($bytes);
    $mimeInfo = is_array($info) ? (string)($info['mime'] ?? '') : '';
    $permitidos = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($permitidos[$mimeInfo]) || ($mime !== null && !isset($permitidos[$mime]))) {
        return [null, null, null, 'Imagem inválida. Envie JPG, PNG ou WEBP do comprovante.'];
    }
    return [$bytes, $mimeInfo, $permitidos[$mimeInfo], null];
}

/**
 * Valida o link do comprovante: só https com host, sem usuário/senha
 * embutidos. O Painel nunca busca o link (sem SSRF): quem abre é a
 * equipe, na tela. Retorna [link, erro].
 */
function clientePagamentosValidarLink(string $link): array {
    $link = trim($link);
    if ($link === '') return [null, 'Envie a imagem do comprovante ou um link.'];
    if (mb_strlen($link) > clientePagamentosLimites()['link_max']
        || preg_match('/[\s\x00-\x1F\x7F]/', $link)) {
        return [null, 'Link inválido. Cole o link https do comprovante.'];
    }
    $partes = parse_url($link);
    $host = strtolower((string)($partes['host'] ?? ''));
    if (!is_array($partes) || strtolower((string)($partes['scheme'] ?? '')) !== 'https'
        || $host === '' || isset($partes['user']) || isset($partes['pass'])
        || (!str_contains($host, '.') && $host !== 'localhost')) {
        return [null, 'Link inválido. Cole o link https do comprovante.'];
    }
    return [$link, null];
}

/**
 * Monta as pendências do cliente a partir das linhas já lidas:
 * lançamentos a receber em aberto, parcelas de planos do
 * Faturamento e saldo devedor do crediário. Sem duplicar: parcela
 * substitui o lançamento dela (mesmo lancamento_id) e lançamento de
 * uso de crediário (venda/OS faturada no fiado) sai da lista — a
 * dívida do crediário já representa o que falta dele.
 * $lancRows: id, descricao, valor_centavos, vencimento, vendas_id, os_id
 * $parcelaRows: id, numero_parcela, total_parcelas, valor_centavos,
 *   vencimento, lancamento_id, plano_numero, origem_tipo, origem_id
 * $crediarioResumo: crediarioResumoCliente() ou null.
 */
function clientePagamentosPendenciasMontar(array $lancRows, array $parcelaRows,
        ?array $crediarioResumo, array $excluirLancamentoIds, string $hoje): array {
    $excluir = [];
    foreach ($excluirLancamentoIds as $id) $excluir[(int)$id] = true;
    foreach ($parcelaRows as $pc) {
        if (!empty($pc['lancamento_id'])) $excluir[(int)$pc['lancamento_id']] = true;
    }
    $itens = [];
    foreach ($lancRows as $l) {
        $id = (int)($l['id'] ?? 0);
        $valor = (int)($l['valor_centavos'] ?? 0);
        if ($id <= 0 || $valor <= 0 || isset($excluir[$id])) continue;
        $descricao = pmDescricaoLimparChaves((string)($l['descricao'] ?? ''));
        if ($descricao === '') {
            $descricao = !empty($l['os_id']) ? 'OS Nº ' . (int)$l['os_id']
                : (!empty($l['vendas_id']) ? 'Venda Nº ' . (int)$l['vendas_id']
                : 'Conta a receber');
        }
        $venc = !empty($l['vencimento']) ? substr((string)$l['vencimento'], 0, 10) : null;
        $itens[] = ['referencia_tipo' => 'lancamento', 'referencia_id' => $id,
            'descricao' => mb_substr($descricao, 0, 255),
            'valor_centavos' => $valor, 'vencimento' => $venc,
            'vencido' => $venc !== null && $venc < $hoje,
            'vencido_centavos' => ($venc !== null && $venc < $hoje) ? $valor : 0,
            'origem_tipo' => !empty($l['os_id']) ? 'os' : (!empty($l['vendas_id']) ? 'venda' : null),
            'origem_id' => !empty($l['os_id']) ? (int)$l['os_id']
                : (!empty($l['vendas_id']) ? (int)$l['vendas_id'] : null),
            'lancamento_id' => $id];
    }
    foreach ($parcelaRows as $pc) {
        $id = (int)($pc['id'] ?? 0);
        $valor = (int)($pc['valor_centavos'] ?? 0);
        if ($id <= 0 || $valor <= 0) continue;
        $numeroParcela = (int)($pc['numero_parcela'] ?? 0);
        $totalParcelas = max(0, (int)($pc['total_parcelas'] ?? 0));
        $rotulo = $numeroParcela === 0 ? 'Adiantamento'
            : 'Parcela ' . $numeroParcela . ($totalParcelas > 0 ? '/' . $totalParcelas : '');
        $descricao = pmDescricaoLancamento(['origem' => 'Faturamento parcial',
            'numero' => (string)($pc['plano_numero'] ?? ''), 'parcela' => $rotulo]);
        $venc = !empty($pc['vencimento']) ? substr((string)$pc['vencimento'], 0, 10) : null;
        $itens[] = ['referencia_tipo' => 'parcela', 'referencia_id' => $id,
            'descricao' => $descricao, 'valor_centavos' => $valor,
            'vencimento' => $venc, 'vencido' => $venc !== null && $venc < $hoje,
            'vencido_centavos' => ($venc !== null && $venc < $hoje) ? $valor : 0,
            'origem_tipo' => ($pc['origem_tipo'] ?? null) ?: null,
            'origem_id' => !empty($pc['origem_id']) ? (int)$pc['origem_id'] : null,
            'lancamento_id' => !empty($pc['lancamento_id']) ? (int)$pc['lancamento_id'] : null];
    }
    $divida = $crediarioResumo ? max(0, (int)($crediarioResumo['utilizado_centavos'] ?? 0)) : 0;
    if ($divida > 0) {
        $venc = !empty($crediarioResumo['proximo_vencimento'])
            ? substr((string)$crediarioResumo['proximo_vencimento'], 0, 10) : null;
        $vencidoCred = min($divida, max(0, (int)($crediarioResumo['vencido_centavos'] ?? 0)));
        $itens[] = ['referencia_tipo' => 'crediario', 'referencia_id' => null,
            'descricao' => 'Saldo do crediário (pagar depois)',
            'valor_centavos' => $divida, 'vencimento' => $venc,
            'vencido' => $vencidoCred > 0, 'vencido_centavos' => $vencidoCred,
            'origem_tipo' => null, 'origem_id' => null, 'lancamento_id' => null];
    }
    usort($itens, function (array $a, array $b): int {
        $va = $a['vencimento'] ?? '9999-12-31';
        $vb = $b['vencimento'] ?? '9999-12-31';
        return [$va, $a['referencia_tipo'], (int)($a['referencia_id'] ?? 0)]
            <=> [$vb, $b['referencia_tipo'], (int)($b['referencia_id'] ?? 0)];
    });
    $total = 0; $vencidoTotal = 0; $proximo = null;
    $porTipo = ['lancamento' => 0, 'parcela' => 0, 'crediario' => 0];
    foreach ($itens as $it) {
        $total += $it['valor_centavos'];
        $vencidoTotal += $it['vencido_centavos'];
        $porTipo[$it['referencia_tipo']] += $it['valor_centavos'];
        if ($it['vencimento'] !== null
            && ($proximo === null || $it['vencimento'] < $proximo)) {
            $proximo = $it['vencimento'];
        }
    }
    return ['itens' => $itens, 'total_centavos' => $total,
        'vencido_centavos' => $vencidoTotal, 'proximo_vencimento' => $proximo,
        'quantidade' => count($itens), 'por_tipo_centavos' => $porTipo];
}

/** Linha do comprovante p/ API: sem nome de arquivo, sem hash. */
function clientePagamentosNormalizar(?array $row): array {
    if (!$row) return [];
    return [
        'id' => (int)$row['id'], 'cliente_id' => (int)$row['cliente_id'],
        'cliente_nome' => $row['cliente_nome'] ?? null,
        'referencia_tipo' => (string)$row['referencia_tipo'],
        'referencia_id' => isset($row['referencia_id']) && $row['referencia_id'] !== null
            ? (int)$row['referencia_id'] : null,
        'referencia_descricao' => $row['referencia_descricao'] ?? null,
        'valor_centavos' => (int)$row['valor_centavos'],
        'valor_pendencia_centavos' => isset($row['valor_pendencia_centavos'])
            && $row['valor_pendencia_centavos'] !== null
            ? (int)$row['valor_pendencia_centavos'] : null,
        'tipo_envio' => (string)$row['tipo_envio'],
        'arquivo_disponivel' => ($row['tipo_envio'] ?? '') === 'imagem'
            && trim((string)($row['arquivo'] ?? '')) !== '',
        'mime' => $row['mime'] ?? null,
        'tamanho' => (int)($row['tamanho'] ?? 0),
        'link' => $row['link'] ?? null,
        'observacao' => $row['observacao'] ?? null,
        'status' => (string)$row['status'],
        'motivo_recusa' => $row['motivo_recusa'] ?? null,
        'conferido_por' => isset($row['conferido_por']) && $row['conferido_por'] !== null
            ? (int)$row['conferido_por'] : null,
        'conferido_por_nome' => $row['conferido_por_nome'] ?? null,
        'conferido_em' => $row['conferido_em'] ?? null,
        'valor_aprovado_centavos' => isset($row['valor_aprovado_centavos'])
            && $row['valor_aprovado_centavos'] !== null
            ? (int)$row['valor_aprovado_centavos'] : null,
        'baixa_detalhe' => $row['baixa_detalhe'] ?? null,
        'created_at' => $row['created_at'] ?? null,
    ];
}

/**
 * Grava o comprovante enviado pelo cliente (status pendente; NADA é
 * baixado aqui). Anti-flood: limite de envios/cliente/dia e dedupe
 * por hash (mesma imagem/link pendente ou aprovado não entra de
 * novo; recusado pode reenviar). A referência já vem validada pela
 * rota (pendência do próprio cliente). Retorna [status, payload].
 */
function clientePagamentosEnviar(mysqli|PmBaseDb $conn, string $p, array $in,
        string $storageDir, ?string $agora = null): array {
    $agora = $agora ?: date('Y-m-d H:i:s');
    $clienteId = (int)($in['cliente_id'] ?? 0);
    $valor = (int)($in['valor_centavos'] ?? 0);
    if ($clienteId <= 0) return [422, ['code' => 'VALIDATION', 'message' => 'cliente_id obrigatório.']];
    if ($valor <= 0 || $valor > 999999999) {
        return [422, ['code' => 'VALIDATION', 'message' => 'Informe o valor pago (valor_centavos maior que zero).']];
    }
    $imagemB64 = trim((string)($in['imagem_base64'] ?? ''));
    $linkBruto = trim((string)($in['link'] ?? ''));
    if (($imagemB64 === '') === ($linkBruto === '')) {
        return [422, ['code' => 'VALIDATION',
            'message' => 'Envie a imagem do comprovante ou um link (só um dos dois).']];
    }
    $tipoEnvio = $imagemB64 !== '' ? 'imagem' : 'link';
    $bytes = null; $mime = null; $ext = null; $link = null;
    if ($tipoEnvio === 'imagem') {
        [$bytes, $mime, $ext, $erro] = clientePagamentosValidarImagem($imagemB64);
        if ($erro !== null) return [422, ['code' => 'VALIDATION', 'message' => $erro]];
        $hash = hash('sha256', (string)$bytes);
    } else {
        [$link, $erro] = clientePagamentosValidarLink($linkBruto);
        if ($erro !== null) return [422, ['code' => 'VALIDATION', 'message' => $erro]];
        $hash = hash('sha256', 'link:' . $link);
    }
    $duplicado = pdvDbOne($conn,
        "SELECT id, status FROM `{$p}cliente_comprovantes`
         WHERE cliente_id = ? AND hash = ? AND status IN ('pendente','aprovado')
         ORDER BY id DESC LIMIT 1", [$clienteId, $hash]);
    if ($duplicado) {
        return [409, ['code' => 'COMPROVANTE_DUPLICADO',
            'message' => 'Este comprovante já foi enviado e está '
                . ((string)$duplicado['status'] === 'aprovado' ? 'aprovado.' : 'aguardando conferência.'),
            'comprovante_id' => (int)$duplicado['id']]];
    }
    $hoje = substr($agora, 0, 10);
    $enviadosHoje = (int)(pdvDbOne($conn,
        "SELECT COUNT(*) AS n FROM `{$p}cliente_comprovantes`
         WHERE cliente_id = ? AND created_at >= ?", [$clienteId, $hoje . ' 00:00:00'])['n'] ?? 0);
    if ($enviadosHoje >= clientePagamentosLimites()['envios_dia']) {
        return [429, ['code' => 'LIMITE_ENVIOS',
            'message' => 'Limite de comprovantes por dia atingido. Aguarde a conferência da equipe.']];
    }
    $arquivo = null;
    if ($tipoEnvio === 'imagem') {
        if (!clientePagamentosGarantirStorage($storageDir)) {
            return [502, ['code' => 'STORAGE_INDISPONIVEL',
                'message' => 'Não foi possível guardar o comprovante agora. Tente de novo em instantes.']];
        }
        $arquivo = $hash . '.' . $ext;
        $destino = $storageDir . DIRECTORY_SEPARATOR . $arquivo;
        if (!is_file($destino) && @file_put_contents($destino, (string)$bytes, LOCK_EX) === false) {
            return [502, ['code' => 'STORAGE_INDISPONIVEL',
                'message' => 'Não foi possível guardar o comprovante agora. Tente de novo em instantes.']];
        }
        @chmod($destino, 0640);
    }
    $referenciaTipo = in_array((string)($in['referencia_tipo'] ?? 'geral'),
        ['lancamento', 'parcela', 'crediario', 'geral'], true)
        ? (string)$in['referencia_tipo'] : 'geral';
    $id = pdvDbExec($conn, "INSERT INTO `{$p}cliente_comprovantes`
        (cliente_id, cliente_nome, referencia_tipo, referencia_id, referencia_descricao,
         valor_centavos, valor_pendencia_centavos, tipo_envio, arquivo, mime, tamanho,
         hash, link, observacao, status, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pendente', ?, ?)",
        [$clienteId,
         isset($in['cliente_nome']) && trim((string)$in['cliente_nome']) !== ''
            ? mb_substr(trim((string)$in['cliente_nome']), 0, 180) : null,
         $referenciaTipo,
         isset($in['referencia_id']) && (int)$in['referencia_id'] > 0 ? (int)$in['referencia_id'] : null,
         isset($in['referencia_descricao']) && trim((string)$in['referencia_descricao']) !== ''
            ? mb_substr(pmDescricaoLimparChaves((string)$in['referencia_descricao']), 0, 255) : null,
         $valor,
         isset($in['valor_pendencia_centavos']) ? (int)$in['valor_pendencia_centavos'] : null,
         $tipoEnvio, $arquivo, $mime, $bytes !== null ? strlen($bytes) : 0,
         $hash, $link,
         isset($in['observacao']) && trim((string)$in['observacao']) !== ''
            ? mb_substr(trim((string)$in['observacao']), 0, 255) : null,
         $agora, $agora]);
    $row = pdvDbOne($conn, "SELECT * FROM `{$p}cliente_comprovantes` WHERE id = ?", [$id]);
    return [201, ['comprovante' => clientePagamentosNormalizar($row),
        'message' => 'Comprovante enviado. A baixa acontece após a conferência da equipe.']];
}

/**
 * Conferência da equipe. Aprovar chama $baixar (caminho existente de
 * baixa da rota) e só marca aprovado se a baixa confirmar; falha de
 * baixa mantém pendente p/ tentar de novo. Aprovar/recusar de novo
 * no mesmo estado é idempotente (não baixa 2x); estado contrário
 * depois de conferido é 409. Recusar exige motivo (cliente vê e
 * pode reenviar). $baixar recebe o comprovante com
 * valor_aprovado_centavos e devolve [ok, status?, code?, message?,
 * detalhe?, avisos?]. Retorna [status, payload].
 */
function clientePagamentosConferir(mysqli|PmBaseDb $conn, string $p, int $id,
        string $acao, string $motivo, int $valorAprovadoCentavos, array $equipe,
        callable $baixar, ?string $agora = null): array {
    $agora = $agora ?: date('Y-m-d H:i:s');
    if (!in_array($acao, ['aprovar', 'recusar'], true)) {
        return [422, ['code' => 'VALIDATION', 'message' => 'Ação inválida: use aprovar ou recusar.']];
    }
    $row = pdvDbOne($conn, "SELECT * FROM `{$p}cliente_comprovantes` WHERE id = ? LIMIT 1", [$id]);
    if (!$row) return [404, ['code' => 'NOT_FOUND', 'message' => 'Comprovante não encontrado.']];
    $statusAtual = (string)$row['status'];
    $alvo = $acao === 'aprovar' ? 'aprovado' : 'recusado';
    if ($statusAtual === $alvo) {
        return [200, ['comprovante' => clientePagamentosNormalizar($row), 'ja_conferido' => true]];
    }
    if ($statusAtual !== 'pendente') {
        return [409, ['code' => 'JA_CONFERIDO',
            'message' => 'Comprovante já ' . $statusAtual . '; não dá para mudar a conferência.',
            'comprovante' => clientePagamentosNormalizar($row)]];
    }
    $equipeId = isset($equipe['usuario_id']) && (int)$equipe['usuario_id'] > 0
        ? (int)$equipe['usuario_id'] : null;
    $equipeNome = isset($equipe['usuario_nome']) && trim((string)$equipe['usuario_nome']) !== ''
        ? mb_substr(trim((string)$equipe['usuario_nome']), 0, 120) : null;
    if ($acao === 'recusar') {
        $motivo = mb_substr(trim($motivo), 0, 255);
        if ($motivo === '') {
            return [422, ['code' => 'VALIDATION',
                'message' => 'Informe o motivo da recusa (o cliente vê e pode reenviar).']];
        }
        pdvDbExec($conn, "UPDATE `{$p}cliente_comprovantes`
            SET status = 'recusado', motivo_recusa = ?, conferido_por = ?,
                conferido_por_nome = ?, conferido_em = ?, updated_at = ?
            WHERE id = ? AND status = 'pendente'",
            [$motivo, $equipeId, $equipeNome, $agora, $agora, $id]);
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}cliente_comprovantes` WHERE id = ?", [$id]);
        return [200, ['comprovante' => clientePagamentosNormalizar($row)]];
    }
    $valorAprovado = $valorAprovadoCentavos > 0 ? $valorAprovadoCentavos : (int)$row['valor_centavos'];
    $paraBaixa = $row;
    $paraBaixa['valor_aprovado_centavos'] = $valorAprovado;
    $baixa = $baixar($paraBaixa);
    if (empty($baixa['ok'])) {
        return [(int)($baixa['status'] ?? 502),
            ['code' => (string)($baixa['code'] ?? 'BAIXA_FALHOU'),
             'message' => (string)($baixa['message']
                ?? 'Não foi possível baixar agora. O comprovante segue pendente; tente de novo.'),
             'comprovante' => clientePagamentosNormalizar($row)]];
    }
    pdvDbExec($conn, "UPDATE `{$p}cliente_comprovantes`
        SET status = 'aprovado', motivo_recusa = NULL, conferido_por = ?,
            conferido_por_nome = ?, conferido_em = ?, valor_aprovado_centavos = ?,
            baixa_detalhe = ?, updated_at = ?
        WHERE id = ? AND status = 'pendente'",
        [$equipeId, $equipeNome, $agora, $valorAprovado,
         isset($baixa['detalhe']) && trim((string)$baixa['detalhe']) !== ''
            ? mb_substr(trim((string)$baixa['detalhe']), 0, 500) : null,
         $agora, $id]);
    $row = pdvDbOne($conn, "SELECT * FROM `{$p}cliente_comprovantes` WHERE id = ?", [$id]);
    $payload = ['comprovante' => clientePagamentosNormalizar($row)];
    if (!empty($baixa['avisos'])) $payload['avisos'] = array_values((array)$baixa['avisos']);
    if (!empty($baixa['ja_baixado'])) $payload['ja_baixado'] = true;
    return [200, $payload];
}

/** Contador de comprovantes pendentes (fila da equipe / cliente). */
function clientePagamentosContadorPendentes(mysqli|PmBaseDb $conn, string $p,
        ?int $clienteId = null): int {
    $row = $clienteId !== null && $clienteId > 0
        ? pdvDbOne($conn, "SELECT COUNT(*) AS n FROM `{$p}cliente_comprovantes`
             WHERE status = 'pendente' AND cliente_id = ?", [$clienteId])
        : pdvDbOne($conn, "SELECT COUNT(*) AS n FROM `{$p}cliente_comprovantes`
             WHERE status = 'pendente'");
    return (int)($row['n'] ?? 0);
}

/**
 * Lê o arquivo do comprovante (só a rota chama, após permissão da
 * equipe). Nome interno conferido contra a pasta — sem caminho
 * vindo do cliente. Retorna [mime, bytes] ou null.
 */
function clientePagamentosLerArquivo(array $row, string $storageDir): ?array {
    $arquivo = basename(trim((string)($row['arquivo'] ?? '')));
    if ($arquivo === '' || !preg_match('/^[a-f0-9]{64}\.(jpg|png|webp)$/', $arquivo)) return null;
    $caminho = $storageDir . DIRECTORY_SEPARATOR . $arquivo;
    $realDir = realpath($storageDir);
    $real = realpath($caminho);
    if ($realDir === false || $real === false
        || !str_starts_with($real, rtrim($realDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
        return null;
    }
    $bytes = @file_get_contents($real);
    if ($bytes === false || $bytes === '') return null;
    return [(string)($row['mime'] ?? 'application/octet-stream'), $bytes];
}

/**
 * Chave Pix da empresa: config pix_chave do módulo Crediário;
 * fallback pix_chave do Faturamento (config existente) e, por fim,
 * a configuração pix_key da base (tabela configuracoes do MapOS,
 * leitura guardada por colunas — sem helper anterior no Core).
 */
function clientePagamentosPixChave(LocalDbAdapter $db, array $inst,
        mysqli|PmBaseDb $conn): array {
    $chave = trim((string)(crediarioConfig($db, $inst)['pix_chave'] ?? ''));
    $origem = $chave !== '' ? 'crediario' : null;
    if ($chave === '' && function_exists('faturamentoConfig')) {
        try {
            $chave = trim((string)(faturamentoConfig($db, $inst,
                ['module_slug' => 'mapos-faturamento'])['pix_chave'] ?? ''));
            if ($chave !== '') $origem = 'faturamento';
        } catch (Throwable $e) { /* config ilegível: segue p/ base */ }
    }
    if ($chave === '') {
        try {
            $cols = equipColunas($conn, 'configuracoes');
            if (isset($cols['config'], $cols['valor'])) {
                $row = pdvDbOne($conn,
                    'SELECT ' . $cols['valor'] . ' AS v FROM configuracoes WHERE '
                    . $cols['config'] . " = 'pix_key' LIMIT 1");
                $chave = trim((string)($row['v'] ?? ''));
                if ($chave !== '') $origem = 'base';
            }
        } catch (Throwable $e) { /* sem configuracoes legível: sem chave */ }
    }
    $empresaNome = '';
    try {
        $empresaNome = trim((string)(pmEmpresaBase($db, (int)($inst['id'] ?? 0))['nome'] ?? ''));
    } catch (Throwable $e) { /* nome é acessório */ }
    return ['chave' => mb_substr($chave, 0, 140), 'configurada' => $chave !== '',
            'origem' => $origem, 'nome_empresa' => $empresaNome];
}

/**
 * Pendências atuais do cliente lidas da base (lançamentos via
 * leitura controlada com colunas conferidas; parcelas só se as
 * tabelas do Faturamento existirem; crediário pelo resumo oficial).
 */
function clientePagamentosPendenciasAtuais(mysqli|PmBaseDb $conn, string $p,
        array $configCrediario, int $clienteId): array {
    $lancRows = [];
    $colsLanc = [];
    try { $colsLanc = equipColunas($conn, 'lancamentos'); } catch (Throwable $e) { $colsLanc = []; }
    if (isset($colsLanc['idlancamentos'], $colsLanc['valor'], $colsLanc['baixado'],
              $colsLanc['clientes_id'])) {
        $sel = ['l.' . $colsLanc['idlancamentos'] . ' AS id',
                'l.' . $colsLanc['valor'] . ' AS valor'];
        foreach (['descricao', 'data_vencimento', 'vendas_id', 'desconto', 'valor_desconto'] as $c) {
            $sel[] = isset($colsLanc[$c]) ? 'l.' . $colsLanc[$c] . ' AS ' . $c : 'NULL AS ' . $c;
        }
        $joins = ''; $params = [$clienteId];
        $condCliente = 'l.' . $colsLanc['clientes_id'] . ' = ?';
        $colsVendas = [];
        try { $colsVendas = equipColunas($conn, 'vendas'); } catch (Throwable $e) { $colsVendas = []; }
        if (isset($colsLanc['vendas_id'], $colsVendas['idvendas'], $colsVendas['clientes_id'])) {
            $joins .= ' LEFT JOIN vendas v ON v.' . $colsVendas['idvendas']
                . ' = l.' . $colsLanc['vendas_id'];
            $condCliente .= ' OR v.' . $colsVendas['clientes_id'] . ' = ?';
            $params[] = $clienteId;
        }
        $sel[] = 'NULL AS os_id';
        $colsOs = [];
        try { $colsOs = equipColunas($conn, 'os'); } catch (Throwable $e) { $colsOs = []; }
        if (isset($colsOs['idos'], $colsOs['lancamento'], $colsOs['clientes_id'])) {
            $joins .= ' LEFT JOIN os o ON o.' . $colsOs['lancamento']
                . ' = l.' . $colsLanc['idlancamentos'];
            $sel[count($sel) - 1] = 'o.' . $colsOs['idos'] . ' AS os_id';
            $condCliente .= ' OR o.' . $colsOs['clientes_id'] . ' = ?';
            $params[] = $clienteId;
        }
        $condTipo = isset($colsLanc['tipo'])
            ? " AND COALESCE(l." . $colsLanc['tipo'] . ", '') <> 'despesa'" : '';
        $rows = pdvDbAll($conn,
            'SELECT ' . implode(', ', $sel) . ' FROM lancamentos l' . $joins
            . ' WHERE (' . $condCliente . ') AND COALESCE(l.' . $colsLanc['baixado'] . ', 0) <> 1'
            . $condTipo . ' ORDER BY l.' . $colsLanc['idlancamentos'] . ' ASC LIMIT 200',
            $params);
        foreach ($rows as $r) {
            $liquido = isset($r['valor_desconto']) && (float)$r['valor_desconto'] > 0
                ? (float)$r['valor_desconto']
                : (float)str_replace(',', '.', (string)$r['valor'])
                    - (float)($r['desconto'] ?? 0);
            $lancRows[] = ['id' => (int)$r['id'], 'descricao' => $r['descricao'] ?? null,
                'valor_centavos' => (int)round($liquido * 100),
                'vencimento' => $r['data_vencimento'] ?? null,
                'vendas_id' => !empty($r['vendas_id']) ? (int)$r['vendas_id'] : null,
                'os_id' => !empty($r['os_id']) ? (int)$r['os_id'] : null];
        }
    }
    // Lançamento de uso de crediário não duplica com a dívida.
    $excluir = [];
    try {
        $usos = pdvDbAll($conn,
            "SELECT m.origem_tipo, m.origem_id FROM `{$p}crediario_movimentacoes` m
             WHERE m.cliente_id = ? AND m.tipo = 'uso'
               AND m.origem_tipo IN ('venda','os') AND m.origem_id IS NOT NULL
               AND NOT EXISTS (SELECT 1 FROM `{$p}crediario_movimentacoes` e
                                WHERE e.tipo = 'estorno' AND e.estorno_de_id = m.id)",
            [$clienteId]);
        foreach ($usos as $uso) {
            $lid = 0;
            if ($uso['origem_tipo'] === 'venda'
                && in_array('lancamentos_id', equipColunas($conn, 'vendas'), true)) {
                $lid = (int)(pdvDbOne($conn,
                    'SELECT lancamentos_id AS lid FROM vendas WHERE idVendas = ?',
                    [(int)$uso['origem_id']])['lid'] ?? 0);
            } elseif ($uso['origem_tipo'] === 'os'
                && in_array('lancamento', equipColunas($conn, 'os'), true)) {
                $lid = (int)(pdvDbOne($conn,
                    'SELECT lancamento AS lid FROM os WHERE idOs = ?',
                    [(int)$uso['origem_id']])['lid'] ?? 0);
            }
            if ($lid > 0) $excluir[] = $lid;
        }
    } catch (Throwable $e) { /* sem mapa de usos: lista segue */ }
    $parcelaRows = [];
    if (pdvTabelaExiste($conn, "{$p}faturamento_planos")
        && pdvTabelaExiste($conn, "{$p}faturamento_parcelas")) {
        $colsPlano = equipColunas($conn, "{$p}faturamento_planos");
        $condCancelado = isset($colsPlano['cancelado_em'])
            ? ' AND pl.cancelado_em IS NULL' : '';
        $rows = pdvDbAll($conn,
            "SELECT pc.id, pc.numero_parcela, pc.valor, pc.vencimento, pc.lancamento_id,
                    pl.numero AS plano_numero, pl.origem_tipo, pl.origem_id,
                    (SELECT COUNT(*) FROM `{$p}faturamento_parcelas` pc2
                      WHERE pc2.plano_id = pl.id AND pc2.numero_parcela > 0) AS total_parcelas
             FROM `{$p}faturamento_parcelas` pc
             JOIN `{$p}faturamento_planos` pl ON pl.id = pc.plano_id
             WHERE pl.cliente_id = ? AND pl.tipo = 'receita'{$condCancelado}
               AND pc.status IN ('pendente','vencido')
             ORDER BY pc.vencimento ASC, pc.id ASC LIMIT 200", [$clienteId]);
        foreach ($rows as $r) {
            $parcelaRows[] = ['id' => (int)$r['id'],
                'numero_parcela' => (int)$r['numero_parcela'],
                'total_parcelas' => (int)$r['total_parcelas'],
                'valor_centavos' => pdvDecimalCentavos($r['valor']),
                'vencimento' => $r['vencimento'] ?? null,
                'lancamento_id' => !empty($r['lancamento_id']) ? (int)$r['lancamento_id'] : null,
                'plano_numero' => $r['plano_numero'] ?? '',
                'origem_tipo' => $r['origem_tipo'] ?? null,
                'origem_id' => !empty($r['origem_id']) ? (int)$r['origem_id'] : null];
        }
    }
    $resumo = crediarioResumoCliente($conn, $p, $configCrediario, $clienteId);
    return clientePagamentosPendenciasMontar($lancRows, $parcelaRows, $resumo,
        $excluir, date('Y-m-d')) + ['crediario' => $resumo];
}

/**
 * Despacho cliente/* (pendencias|comprovante/enviar|comprovantes|
 * comprovantes/fila|comprovante/arquivo|comprovante/conferir).
 * Cliente (área mine, via controller do módulo): pendências, enviar
 * e histórico do próprio cliente_id — referência conferida contra
 * as pendências dele. Equipe: fila/arquivo/conferir exigem
 * pmPagarDepoisReceber ou pmPagarDepoisCobrar (admin da base passa,
 * reconferido no banco da base como no crediario/*).
 */
function moduleApiClientePagamentos(LocalDbAdapter $db, array $cfg, array $ctx,
        string $route, string $method, array $body, array $query): ?array {
    if (!str_starts_with($route, 'cliente/')) return null;
    $metodos = [
        'cliente/pendencias' => ['GET'],
        'cliente/comprovante/enviar' => ['POST'],
        'cliente/comprovantes' => ['GET'],
        'cliente/comprovantes/fila' => ['GET'],
        'cliente/comprovante/arquivo' => ['GET'],
        'cliente/comprovante/conferir' => ['POST'],
    ];
    if (!isset($metodos[$route])) {
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota da área do cliente não encontrada.']];
    }
    if (!in_array($method, $metodos[$route], true)) {
        return [405, ['code' => 'METHOD_NOT_ALLOWED',
            'message' => 'Use ' . implode(' ou ', $metodos[$route]) . ' nesta rota.']];
    }
    if ((string)($ctx['module_slug'] ?? '') !== 'mapos-pagar-depois') {
        return [403, ['code' => 'FORBIDDEN',
            'message' => 'Área do cliente só responde à chave do módulo mapos-pagar-depois.']];
    }
    $st = $db->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
    $instId = (int)$ctx['installation_id'];
    $st->bind_param('i', $instId);
    $st->execute();
    $inst = $st->get_result()->fetch_assoc() ?: [];
    $st->close();
    $ctxFull = array_merge($ctx, $inst);
    $conn = baseDbConnection($inst);
    if (!$conn) {
        return [502, ['code' => 'BASE_DB_UNREACHABLE',
            'message' => 'Banco da base inacessível ao Painel (verifique caminho da base em Ambientes).']];
    }
    $p = sanitizeMaposTablePrefix(getMaposTablePrefix($db));
    ensureCrediarioSchema($conn, $p);
    ensureClienteComprovantesSchema($conn, $p);
    $config = crediarioConfig($db, $inst);
    $err = fn(string $msg, int $status = 422) => [$status, ['code' => 'VALIDATION', 'message' => $msg]];
    $auditar = function (string $acao, string $mensagem, array $actor, array $meta) use ($db): void {
        try {
            recordAudit($db, 'INFO', 'cliente_pagamentos', $acao, $mensagem,
                $actor + ['email' => '', 'role' => 'modulo'], $meta);
        } catch (Throwable $e) { /* auditoria não trava o fluxo */ }
    };
    $usuarioId = (int)($body['usuario_id'] ?? $query['usuario_id'] ?? 0);
    $usuarioNome = trim((string)($body['usuario_nome'] ?? $query['usuario_nome'] ?? ''));
    $equipeOk = $usuarioId > 0
        && (inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmPagarDepoisReceber')
            || inventarioUsuarioTemPermissao($conn, $usuarioId, 'pmPagarDepoisCobrar'));
    $negadoEquipe = [403, ['code' => 'FORBIDDEN',
        'message' => 'Conferência de comprovantes exige a permissão pmPagarDepoisReceber '
            . 'ou pmPagarDepoisCobrar. Peça a um administrador para liberar no grupo do usuário.']];
    $gateAreaCliente = clientePagamentosGateAreaCliente($route, $config);
    if ($gateAreaCliente !== null) return $gateAreaCliente;

    try {
    switch ($route) {
    case 'cliente/pendencias': {
        $clienteId = (int)($query['cliente_id'] ?? $body['cliente_id'] ?? 0);
        if (!$clienteId) return $err('cliente_id obrigatório.');
        $pend = clientePagamentosPendenciasAtuais($conn, $p, $config, $clienteId);
        return [200, ['cliente_id' => $clienteId,
            'pendencias' => $pend['itens'],
            'total_centavos' => $pend['total_centavos'],
            'vencido_centavos' => $pend['vencido_centavos'],
            'proximo_vencimento' => $pend['proximo_vencimento'],
            'quantidade' => $pend['quantidade'],
            'por_tipo_centavos' => $pend['por_tipo_centavos'],
            'crediario' => ['utilizado_centavos' => $pend['crediario']['utilizado_centavos'],
                'saldo_a_favor_centavos' => $pend['crediario']['saldo_a_favor_centavos'],
                'vencido_centavos' => $pend['crediario']['vencido_centavos'],
                'proximo_vencimento' => $pend['crediario']['proximo_vencimento']],
            'pix' => clientePagamentosPixChave($db, $inst, $conn),
            'comprovantes_pendentes' => clientePagamentosContadorPendentes($conn, $p, $clienteId),
            'limites' => clientePagamentosLimites()]];
    }
    case 'cliente/comprovante/enviar': {
        $clienteId = (int)($body['cliente_id'] ?? 0);
        if (!$clienteId) return $err('cliente_id obrigatório.');
        $rCli = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'clientes/' . $clienteId);
        $nativo = $rCli['ok'] ? ($rCli['data']['data'] ?? $rCli['data'] ?? []) : [];
        if (!is_array($nativo) || (int)($nativo['id'] ?? 0) <= 0) {
            return $err('Cliente não encontrado na base.', 404);
        }
        $referenciaTipo = trim((string)($body['referencia_tipo'] ?? 'geral')) ?: 'geral';
        if (!in_array($referenciaTipo, ['lancamento', 'parcela', 'crediario', 'geral'], true)) {
            return $err('referencia_tipo inválida: use lancamento, parcela, crediario ou geral.');
        }
        $referenciaId = isset($body['referencia_id']) && (int)$body['referencia_id'] > 0
            ? (int)$body['referencia_id'] : null;
        $pend = clientePagamentosPendenciasAtuais($conn, $p, $config, $clienteId);
        $descricao = null; $valorPendencia = null;
        if ($referenciaTipo === 'geral') {
            if ($pend['total_centavos'] <= 0) {
                return [409, ['code' => 'SEM_PENDENCIAS',
                    'message' => 'Você não tem valor pendente para pagar agora.']];
            }
            $descricao = 'Pagamento geral das pendências';
            $valorPendencia = $pend['total_centavos'];
        } else {
            foreach ($pend['itens'] as $item) {
                if ($item['referencia_tipo'] === $referenciaTipo
                    && (int)($item['referencia_id'] ?? 0) === (int)($referenciaId ?? 0)) {
                    $descricao = $item['descricao'];
                    $valorPendencia = $item['valor_centavos'];
                    break;
                }
            }
            if ($descricao === null) {
                return [404, ['code' => 'PENDENCIA_NAO_ENCONTRADA',
                    'message' => 'Pendência não encontrada para este cliente. Atualize a lista e tente de novo.']];
            }
        }
        $res = clientePagamentosEnviar($conn, $p, [
            'cliente_id' => $clienteId, 'cliente_nome' => (string)($nativo['nome'] ?? ''),
            'referencia_tipo' => $referenciaTipo, 'referencia_id' => $referenciaId,
            'referencia_descricao' => $descricao,
            'valor_centavos' => (int)($body['valor_centavos'] ?? 0),
            'valor_pendencia_centavos' => $valorPendencia,
            'imagem_base64' => (string)($body['imagem_base64'] ?? ''),
            'link' => (string)($body['link'] ?? ''),
            'observacao' => (string)($body['observacao'] ?? ''),
        ], clientePagamentosStorageDir($instId));
        if ($res[0] < 400) {
            $comp = $res[1]['comprovante'];
            $auditar('cliente.comprovante.enviar',
                'Comprovante Pix #' . $comp['id'] . ' enviado pelo cliente #' . $clienteId
                . ' (' . $referenciaTipo . ', ' . formatBRL($comp['valor_centavos'])
                . '), aguardando conferência.',
                ['name' => (string)($nativo['nome'] ?? 'Cliente')],
                ['comprovante_id' => $comp['id'], 'cliente_id' => $clienteId,
                 'referencia_tipo' => $referenciaTipo, 'referencia_id' => $referenciaId,
                 'valor_centavos' => $comp['valor_centavos']]);
            $res[1]['comprovantes_pendentes_equipe'] =
                clientePagamentosContadorPendentes($conn, $p);
        }
        return $res;
    }
    case 'cliente/comprovantes': {
        $clienteId = (int)($query['cliente_id'] ?? 0);
        if (!$clienteId) return $err('cliente_id obrigatório.');
        $limite = max(1, min(100, (int)($query['limite'] ?? 50)));
        $rows = pdvDbAll($conn,
            "SELECT * FROM `{$p}cliente_comprovantes` WHERE cliente_id = ?
             ORDER BY id DESC LIMIT {$limite}", [$clienteId]);
        return [200, ['cliente_id' => $clienteId,
            'comprovantes' => array_map('clientePagamentosNormalizar', $rows),
            'comprovantes_pendentes' => clientePagamentosContadorPendentes($conn, $p, $clienteId)]];
    }
    case 'cliente/comprovantes/fila': {
        if (!$equipeOk) return $negadoEquipe;
        $status = trim((string)($query['status'] ?? 'pendente'));
        if (!in_array($status, ['pendente', 'aprovado', 'recusado', 'todos'], true)) {
            return $err('status inválido: use pendente, aprovado, recusado ou todos.');
        }
        $limite = max(1, min(200, (int)($query['limite'] ?? 100)));
        $rows = $status === 'todos'
            ? pdvDbAll($conn, "SELECT * FROM `{$p}cliente_comprovantes`
                 ORDER BY id DESC LIMIT {$limite}")
            : pdvDbAll($conn, "SELECT * FROM `{$p}cliente_comprovantes`
                 WHERE status = ? ORDER BY id ASC LIMIT {$limite}", [$status]);
        return [200, ['comprovantes' => array_map('clientePagamentosNormalizar', $rows),
            'contador_pendentes' => clientePagamentosContadorPendentes($conn, $p)]];
    }
    case 'cliente/comprovante/arquivo': {
        if (!$equipeOk) return $negadoEquipe;
        $id = (int)($query['id'] ?? 0);
        if (!$id) return $err('id do comprovante obrigatório.');
        $row = pdvDbOne($conn, "SELECT * FROM `{$p}cliente_comprovantes` WHERE id = ? LIMIT 1", [$id]);
        if (!$row) return [404, ['code' => 'NOT_FOUND', 'message' => 'Comprovante não encontrado.']];
        if ((string)$row['tipo_envio'] === 'link') {
            return [200, ['id' => $id, 'tipo_envio' => 'link', 'link' => $row['link']]];
        }
        $arquivo = clientePagamentosLerArquivo($row, clientePagamentosStorageDir($instId));
        if ($arquivo === null) {
            return [404, ['code' => 'ARQUIVO_INDISPONIVEL',
                'message' => 'Imagem do comprovante não encontrada no Painel. Peça reenvio ao cliente.']];
        }
        return [200, ['id' => $id, 'tipo_envio' => 'imagem', 'mime' => $arquivo[0],
            'imagem_base64' => base64_encode($arquivo[1])]];
    }
    case 'cliente/comprovante/conferir': {
        if (!$equipeOk) return $negadoEquipe;
        $id = (int)($body['id'] ?? $body['comprovante_id'] ?? 0);
        if (!$id) return $err('id do comprovante obrigatório.');
        $acao = trim((string)($body['acao'] ?? ''));
        // Baixa pelos caminhos existentes, conforme a referência.
        // Valor divergente: lançamento/parcela não baixam parcial na
        // base (pago é total) — aprovar exige valor igual ao da
        // pendência atual; crediário/geral aceita parcial até a
        // dívida. Fora disso, 409 orientando recusar com motivo.
        $baixar = function (array $comp) use ($db, $cfg, $ctxFull, $conn, $p, $config,
                $usuarioId, $usuarioNome): array {
            $clienteId = (int)$comp['cliente_id'];
            $valorAprovado = (int)$comp['valor_aprovado_centavos'];
            $tipo = (string)$comp['referencia_tipo'];
            $refId = isset($comp['referencia_id']) && $comp['referencia_id'] !== null
                ? (int)$comp['referencia_id'] : null;
            $divergente = fn(string $msg) => ['ok' => false, 'status' => 409,
                'code' => 'VALOR_DIVERGENTE', 'message' => $msg];
            if ($tipo === 'crediario' || $tipo === 'geral') {
                $resumo = crediarioResumoCliente($conn, $p, $config, $clienteId);
                $divida = max(0, (int)$resumo['utilizado_centavos']);
                if ($divida <= 0) {
                    return ['ok' => false, 'status' => 409, 'code' => 'SEM_DIVIDA_CREDIARIO',
                        'message' => 'Cliente sem saldo devedor no crediário para baixar. '
                            . 'Recuse com motivo ou peça novo envio referenciando a pendência certa.'];
                }
                if ($valorAprovado > $divida) {
                    return $divergente('Valor aprovado (' . formatBRL($valorAprovado)
                        . ') maior que o saldo devedor do crediário (' . formatBRL($divida)
                        . '). Recuse com motivo orientando o cliente, ou aprove só até a dívida.');
                }
                $mov = crediarioRegistrarMov($conn, $p, [
                    'uuid' => 'cliente-comprovante-' . (int)$comp['id'],
                    'cliente_id' => $clienteId, 'cliente_nome' => $comp['cliente_nome'],
                    'tipo' => 'pagamento', 'valor_centavos' => $valorAprovado,
                    'efeito_saldo_centavos' => -$valorAprovado, 'forma' => 'pix',
                    'origem_tipo' => 'manual',
                    'descricao' => pmDescricaoLancamento([
                        'origem' => 'Recebimento Pix conferido',
                        'numero' => 'Comprovante Nº ' . (int)$comp['id'],
                        'detalhe' => (string)($comp['referencia_descricao'] ?? ''),
                        'operador' => $usuarioNome,
                        'contraparte' => (string)($comp['cliente_nome'] ?? '')]),
                    'usuario_id' => $usuarioId ?: null,
                    'usuario_nome' => $usuarioNome ?: null]);
                [$baixas, $avisos] = crediarioBaixarLancamentosCobertos(
                    $db, $cfg, $ctxFull, $conn, $p, $config, $clienteId, 'pix');
                return ['ok' => true, 'avisos' => $avisos,
                    'ja_baixado' => !empty($mov['ja_existia']),
                    'detalhe' => 'Baixa no crediário: pagamento Pix de '
                        . formatBRL($valorAprovado) . ' (movimentação Nº ' . (int)$mov['id'] . ')'
                        . ($baixas ? '; lançamento(s) baixado(s): '
                            . implode(', ', array_map(fn($b) => 'nº ' . $b['lancamento_id'], $baixas)) : '')
                        . '.'];
            }
            $pend = clientePagamentosPendenciasAtuais($conn, $p, $config, $clienteId);
            $item = null;
            foreach ($pend['itens'] as $it) {
                if ($it['referencia_tipo'] === $tipo
                    && (int)($it['referencia_id'] ?? 0) === (int)($refId ?? 0)) {
                    $item = $it; break;
                }
            }
            if ($item === null) {
                // Fora das pendências: já baixado por outro caminho?
                if ($tipo === 'lancamento' && $refId) {
                    $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'lancamentos/' . $refId);
                    if ($r['ok'] && (($r['data']['data']['situacao'] ?? '') === 'pago')) {
                        return ['ok' => true, 'ja_baixado' => true,
                            'detalhe' => 'Lançamento nº ' . $refId . ' já estava baixado na base.'];
                    }
                }
                if ($tipo === 'parcela' && $refId
                    && pdvTabelaExiste($conn, "{$p}faturamento_parcelas")) {
                    $pc = pdvDbOne($conn,
                        "SELECT status FROM `{$p}faturamento_parcelas` WHERE id = ? LIMIT 1",
                        [$refId]);
                    if ($pc && (string)$pc['status'] === 'pago') {
                        return ['ok' => true, 'ja_baixado' => true,
                            'detalhe' => 'Parcela nº ' . $refId . ' já estava baixada.'];
                    }
                }
                return ['ok' => false, 'status' => 409, 'code' => 'PENDENCIA_NAO_ENCONTRADA',
                    'message' => 'Pendência não está mais em aberto para este cliente. '
                        . 'Confira o financeiro e recuse com motivo se for o caso.'];
            }
            if ($valorAprovado !== (int)$item['valor_centavos']) {
                return $divergente('Valor aprovado (' . formatBRL($valorAprovado)
                    . ') diferente do valor da pendência (' . formatBRL((int)$item['valor_centavos'])
                    . '), e lançamento/parcela não baixa parcial na base. '
                    . 'Recuse com motivo orientando o cliente a pagar a diferença ou reenviar.');
            }
            $lancamentoId = $tipo === 'lancamento' ? $refId : $item['lancamento_id'];
            $avisos = [];
            if ($lancamentoId) {
                $r = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'lancamentos/' . $lancamentoId);
                $lanc = $r['data']['data'] ?? null;
                if (!$r['ok'] || !is_array($lanc)) {
                    return ['ok' => false, 'status' => 502, 'code' => 'MAPOS_API_ERROR',
                        'message' => 'Lançamento nº ' . $lancamentoId
                            . ' não lido na base (HTTP ' . $r['status']
                            . '). Comprovante segue pendente; tente de novo.'];
                }
                if (($lanc['situacao'] ?? '') !== 'pago') {
                    if (($lanc['tipo'] ?? 'receita') === 'despesa') {
                        return ['ok' => false, 'status' => 409, 'code' => 'PENDENCIA_NAO_ENCONTRADA',
                            'message' => 'Lançamento não é conta a receber. Recuse com motivo.'];
                    }
                    $rb = maposApiRequest($db, $cfg, $ctxFull, 'PATCH',
                        'lancamentos/' . $lancamentoId,
                        ['pago' => true, 'data_pagamento' => date('Y-m-d'),
                         'forma_pagamento' => 'Pix']);
                    if (!$rb['ok']) {
                        return ['ok' => false, 'status' => 502, 'code' => 'MAPOS_API_ERROR',
                            'message' => 'Lançamento nº ' . $lancamentoId
                                . ' não baixado na base (HTTP ' . $rb['status']
                                . '). Comprovante segue pendente; tente de novo.'];
                    }
                }
            }
            if ($tipo === 'parcela' && $refId) {
                $colsPc = equipColunas($conn, "{$p}faturamento_parcelas");
                $sets = ["status = 'pago'"]; $paramsPc = [];
                if (isset($colsPc['forma'])) { $sets[] = 'forma = ?'; $paramsPc[] = 'Pix'; }
                if (isset($colsPc['baixado_em'])) {
                    $sets[] = 'baixado_em = ?'; $paramsPc[] = date('Y-m-d H:i:s');
                }
                $paramsPc[] = $refId;
                pdvDbExec($conn, "UPDATE `{$p}faturamento_parcelas` SET "
                    . implode(', ', $sets) . ' WHERE id = ?', $paramsPc);
                if (!$lancamentoId) {
                    $avisos[] = 'Parcela baixada no plano; ela ainda não tinha lançamento na base.';
                }
            }
            return ['ok' => true, 'avisos' => $avisos,
                'detalhe' => 'Baixa Pix de ' . formatBRL($valorAprovado) . ' em '
                    . (string)($comp['referencia_descricao'] ?? $tipo)
                    . ($lancamentoId ? ' (lançamento nº ' . $lancamentoId . ')' : '') . '.'];
        };
        $lockNome = 'pm_cli_comp_' . $id;
        if (!baseDbLock($conn, $lockNome)) {
            return [409, ['code' => 'IN_PROGRESS',
                'message' => 'Este comprovante já está sendo conferido em outra tela. Aguarde e confira o resultado.']];
        }
        try {
            $res = clientePagamentosConferir($conn, $p, $id, $acao,
                (string)($body['motivo'] ?? ''),
                (int)($body['valor_aprovado_centavos'] ?? 0),
                ['usuario_id' => $usuarioId, 'usuario_nome' => $usuarioNome], $baixar);
        } finally {
            baseDbUnlock($conn, $lockNome);
        }
        if ($res[0] < 400 && empty($res[1]['ja_conferido'])) {
            $comp = $res[1]['comprovante'];
            $auditar('cliente.comprovante.' . ($acao === 'aprovar' ? 'aprovar' : 'recusar'),
                'Comprovante Pix #' . $id . ' do cliente #' . $comp['cliente_id'] . ' '
                . $comp['status'] . ' por ' . ($usuarioNome ?: 'equipe')
                . ($acao === 'aprovar'
                    ? ' (' . formatBRL((int)$comp['valor_aprovado_centavos']) . ').'
                    : ': ' . (string)$comp['motivo_recusa']),
                ['name' => $usuarioNome ?: 'Equipe'],
                ['comprovante_id' => $id, 'cliente_id' => $comp['cliente_id'],
                 'status' => $comp['status'],
                 'valor_aprovado_centavos' => $comp['valor_aprovado_centavos'],
                 'conferido_por' => $usuarioId ?: null]);
        }
        if ($res[0] < 400) {
            $res[1]['contador_pendentes'] = clientePagamentosContadorPendentes($conn, $p);
        }
        return $res;
    }
    }
    } catch (Throwable $e) {
        return [500, ['code' => 'ERRO_INTERNO',
            'message' => 'Erro ao processar pagamentos do cliente. Tente de novo; se repetir, avise a equipe.']];
    }
    return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota da área do cliente não encontrada.']];
}
