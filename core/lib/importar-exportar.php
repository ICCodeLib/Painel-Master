<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: importar-exportar
 * Importar/Exportar registros entre bases (transferir*, API).
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */


/* =====================================================================
 * Módulo Importar / Exportar (.edg) — transferência de OS/venda/pedido
 * (unitário ou em lote) entre instalações da base, sempre pelo Painel
 * (rotas transferir/*).
 *
 * O pacote .edg é um ZIP com extensão própria: manifesto.json (versão
 * do formato, UUID, origem, tipo, módulos necessários com versões
 * mínimas e SHA-256 de cada arquivo), manifesto.sha256 (checksum do
 * próprio manifesto), dados.json (cliente, itens, valores, status,
 * anotações, laudo, equipamentos vinculados e lançamento financeiro
 * quando a APIv2 o expõe) e anexos/ (arquivos da OS com hash).
 * Com senha (formato 1.2): dados.json vira dados.enc e os anexos
 * viram anexos/*.enc (AES-256-GCM, chave por PBKDF2-SHA256); o
 * manifesto fica mínimo (sem cliente/resumo — vão dentro do
 * cifrado). expira_em opcional no manifesto: pacote vencido é
 * recusado mesmo sem senha. Cópia do pacote fica no Painel
 * (storage/edg/<instalação>/<uuid>.edg, retenção configurável)
 * p/ rebaixar do histórico; a senha nunca é guardada.
 * Formato documentado em docs/FORMATO-EDG.md do módulo
 * mapos-importar-exportar; backend em docs/IMPORTAR-EXPORTAR-BACKEND.md.
 *
 * Regras (Edgar): prévia com de/para antes de gravar qualquer coisa;
 * número novo no destino com todo o histórico nas observações/
 * anotações; pacote que exige módulo ausente/inativo no destino é
 * recusado sem gravar nada, pedindo a instalação pelo Painel
 * (Extras); importar o mesmo .edg duas vezes não duplica (UUID do
 * pacote em app_transferir_pacotes). Dados nativos só pela APIv2 via
 * Painel; equipamentos pelo mesmo caminho do módulo Equipamentos
 * (tabelas nativas equipamentos/marcas/equipamentos_os + app_
 * equipamentos_*), que é a exceção já documentada daquele módulo —
 * a APIv2 não expõe equipamentos.
 * ===================================================================== */

/** Versão do formato .edg gerada/lida por este Core (1.1 = lote/pedido). */
function transferirFormatoVersao(): string { return '1.2'; }

/** Tipos de registro transferíveis (lote é o pacote, não um registro). */
function transferirTiposRegistro(): array { return ['os', 'venda', 'pedido']; }

function transferirRotuloTipo(string $tipo): string {
    return ['os' => 'OS', 'venda' => 'Venda', 'pedido' => 'Pedido',
            'lote' => 'Lote'][$tipo] ?? ucfirst($tipo);
}

/** Chave estável de um registro dentro do pacote (idempotência). */
function transferirChaveRegistro(string $tipo, int $id): string {
    return $tipo . ':' . $id;
}

/** Config padrão (espelha o configSchema do manifesto do módulo). */
function transferirConfigPadrao(): array {
    return [
        'tamanho_maximo_mb' => 25,
        'importar_financeiro' => true,
        'importar_anexos' => true,
        'status_importado' => 'original',
        'validade_padrao_dias' => 0,
        'dias_historico_pacote' => 90,
        'themeMode' => 'auto',
    ];
}

/**
 * Config efetiva: padrão + valores da central (Extras → Configurações
 * do Painel, banco do Painel). Sem módulo no catálogo, vale o padrão.
 */
function transferirConfig(LocalDbAdapter $db, array $inst): array {
    $config = transferirConfigPadrao();
    try {
        $row = moduleConfigModuleRow($db, 'mapos-importar-exportar');
        if ($row) {
            [, $values] = moduleConfigEffective($db, $inst, $row);
            foreach ($config as $k => $v) {
                if (array_key_exists($k, $values)) $config[$k] = $values[$k];
            }
        }
    } catch (Throwable $e) {
        // Config ilegível não derruba a transferência: vale o padrão.
    }
    $config['tamanho_maximo_mb'] = max(1, min(200, (int)$config['tamanho_maximo_mb']));
    $config['importar_financeiro'] = !empty($config['importar_financeiro']);
    $config['importar_anexos'] = !empty($config['importar_anexos']);
    if (!in_array($config['status_importado'], ['original', 'aberto'], true)) {
        $config['status_importado'] = 'original';
    }
    $config['validade_padrao_dias'] = max(0, min(3650, (int)$config['validade_padrao_dias']));
    $config['dias_historico_pacote'] = max(0, min(3650, (int)$config['dias_historico_pacote']));
    // Tema segue a base (themeMode antigo salvo é ignorado).
    $config['themeMode'] = 'auto';
    return $config;
}


/* ---- Pacote com senha (formato 1.2) e expiração ---- */

/** Chave AES-256 derivada da senha (PBKDF2-SHA256). */
function transferirChaveSenha(string $senha, string $salt, int $iteracoes): string {
    return hash_pbkdf2('sha256', $senha, $salt, max(10000, $iteracoes), 32, true);
}

/**
 * Cifra dados+anexos com a senha. Devolve [arquivosConteudo,
 * arquivosMeta, criptoMeta] prontos p/ o ZIP/manifesto. Puro/testável.
 */
function transferirCifrarConteudo(string $dadosJson, array $anexosConteudo, string $senha): array {
    $salt = random_bytes(16);
    $iteracoes = 200000;
    $chave = transferirChaveSenha($senha, $salt, $iteracoes);
    $cifrar = function (string $claro) use ($chave): array {
        $iv = random_bytes(12);
        $tag = '';
        $cifrado = openssl_encrypt($claro, 'aes-256-gcm', $chave,
            OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        if ($cifrado === false) throw new RuntimeException('Falha ao cifrar o pacote.');
        return [$cifrado, base64_encode($iv), base64_encode($tag)];
    };
    $conteudos = [];
    $meta = [];
    [$cifrado, $iv, $tag] = $cifrar($dadosJson);
    $conteudos['dados.enc'] = $cifrado;
    $meta['dados.enc'] = ['sha256' => hash('sha256', $cifrado),
        'tamanho' => strlen($cifrado), 'iv' => $iv, 'tag' => $tag];
    foreach ($anexosConteudo as $caminho => $conteudo) {
        [$cifrado, $iv, $tag] = $cifrar((string)$conteudo);
        $nomeEnc = $caminho . '.enc';
        $conteudos[$nomeEnc] = $cifrado;
        $meta[$nomeEnc] = ['sha256' => hash('sha256', $cifrado),
            'tamanho' => strlen($cifrado), 'iv' => $iv, 'tag' => $tag];
    }
    return [$conteudos, $meta, [
        'algoritmo' => 'aes-256-gcm', 'kdf' => 'pbkdf2-sha256',
        'iteracoes' => $iteracoes, 'salt' => base64_encode($salt),
    ]];
}

/** Decifra um arquivo do pacote; null = senha errada/adulterado. */
function transferirDecifrarConteudo(string $cifrado, string $senha,
                                    array $cripto, array $arquivoMeta): ?string {
    $salt = base64_decode((string)($cripto['salt'] ?? ''), true);
    $iv = base64_decode((string)($arquivoMeta['iv'] ?? ''), true);
    $tag = base64_decode((string)($arquivoMeta['tag'] ?? ''), true);
    if ($salt === false || $iv === false || $tag === false) return null;
    $chave = transferirChaveSenha($senha, $salt, (int)($cripto['iteracoes'] ?? 200000));
    $claro = openssl_decrypt($cifrado, 'aes-256-gcm', $chave,
        OPENSSL_RAW_DATA, $iv, $tag);
    return $claro === false ? null : $claro;
}

/* ---- Cópia do pacote no Painel (rebaixar do histórico) ---- */

function transferirPacoteGuardadoCaminho(int $instId, string $uuid): ?string {
    if (!preg_match('/^[0-9a-fA-F-]{36}$/', $uuid)) return null;
    return dirname(__DIR__) . '/storage/edg/' . $instId . '/' . strtolower($uuid) . '.edg';
}

/** Guarda a cópia (como está, cifrada ou não) e limpa as vencidas. */
function transferirGuardarPacote(int $instId, string $uuid, string $binario, array $config): bool {
    $dias = (int)($config['dias_historico_pacote'] ?? 90);
    if ($dias <= 0) return false;
    $caminho = transferirPacoteGuardadoCaminho($instId, $uuid);
    if ($caminho === null) return false;
    $dir = dirname($caminho);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) return false;
    $ok = @file_put_contents($caminho, $binario) !== false;
    // Retenção: apaga cópias mais velhas que o configurado.
    foreach (glob($dir . '/*.edg') ?: [] as $arquivo) {
        if (is_file($arquivo) && filemtime($arquivo) < time() - $dias * 86400) {
            @unlink($arquivo);
        }
    }
    return $ok;
}

/**
 * Permissões separadas (reconferidas no banco da base):
 * pmImportarExportar = tudo (compatibilidade);
 * ...Exportar / ...Importar / ...Apagar = só aquela ação.
 * Sem usuario_id (chave do módulo, legado) vale a rota como antes.
 */
function transferirPermissoesUsuario(array $inst, int $usuarioId, bool $admin): array {
    if ($admin || $usuarioId === 1 || $usuarioId <= 0) {
        return ['exportar' => true, 'importar' => true, 'apagar' => true, 'geral' => true];
    }
    $tem = fn(string $codigo): bool => function_exists('relatoriosUsuarioTemPermissao')
        && relatoriosUsuarioTemPermissao($inst, $usuarioId, $codigo);
    $geral = $tem('pmImportarExportar');
    return [
        'geral' => $geral,
        'exportar' => $geral || $tem('pmImportarExportarExportar'),
        'importar' => $geral || $tem('pmImportarExportarImportar'),
        'apagar' => $geral || $tem('pmImportarExportarApagar'),
    ];
}

/** Miniatura (data URI) de imagem p/ prévia de anexos; '' se não der. */
function transferirMiniatura(string $conteudo, string $mime): string {
    if (!str_starts_with($mime, 'image/') || !function_exists('imagecreatefromstring')) {
        return '';
    }
    if (strlen($conteudo) > 8 * 1024 * 1024) return '';
    $img = @imagecreatefromstring($conteudo);
    if (!$img) return '';
    $largura = imagesx($img);
    $altura = imagesy($img);
    $max = 160;
    if ($largura > $max || $altura > $max) {
        $escala = min($max / $largura, $max / $altura);
        $nova = imagescale($img, max(1, (int)round($largura * $escala)),
            max(1, (int)round($altura * $escala)));
        if ($nova) $img = $nova;
    }
    ob_start();
    imagejpeg($img, null, 70);
    $jpeg = (string)ob_get_clean();
    return $jpeg !== '' ? 'data:image/jpeg;base64,' . base64_encode($jpeg) : '';
}

/** Tabelas próprias do módulo na base (idempotente, prefixo app_). */
function ensureTransferirSchema(mysqli|PmBaseDb $conn, string $prefix = 'app_'): void {
    $p = sanitizeMaposTablePrefix($prefix);
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}transferir_pacotes` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `pacote_uuid` VARCHAR(64) NOT NULL,
      `direcao` VARCHAR(16) NOT NULL,
      `tipo` VARCHAR(16) NOT NULL,
      `origem_instalacao` VARCHAR(190) NULL,
      `origem_id` INT NULL,
      `destino_id` INT NULL,
      `registro_chave` VARCHAR(64) NOT NULL DEFAULT '',
      `cliente_nome` VARCHAR(190) NULL,
      `valor_centavos` BIGINT NOT NULL DEFAULT 0,
      `status` VARCHAR(24) NOT NULL DEFAULT 'registrado',
      `detalhe` TEXT NULL,
      `usuario_id` INT NULL,
      `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      UNIQUE KEY `uq_transferir_pacote_direcao` (`pacote_uuid`,`direcao`,`registro_chave`),
      KEY `idx_transferir_criado` (`criado_em`),
      KEY `idx_transferir_tipo` (`tipo`,`direcao`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS `{$p}transferir_auditoria` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `acao` VARCHAR(32) NOT NULL,
      `pacote_uuid` VARCHAR(64) NULL,
      `tipo` VARCHAR(16) NULL,
      `referencia_id` INT NULL,
      `status` VARCHAR(24) NOT NULL,
      `detalhe` TEXT NULL,
      `usuario_id` INT NULL,
      `criado_em` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `idx_transferir_aud_criado` (`criado_em`),
      KEY `idx_transferir_aud_status` (`status`))
      ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Migração v1.1.0 do módulo (lote): idempotência passa a ser por
    // registro dentro do pacote (pacote_uuid + direção + registro_chave),
    // para lote parcialmente importado poder ser reimportado sem duplicar
    // os registros que já entraram. Linhas antigas ficam com chave ''.
    try {
        $cols = [];
        if ($res = @$conn->query("SHOW COLUMNS FROM `{$p}transferir_pacotes`")) {
            while ($r = $res->fetch_assoc()) $cols[strtolower((string)$r['Field'])] = true;
            $res->free();
        }
        if (!isset($cols['registro_chave'])) {
            @$conn->query("ALTER TABLE `{$p}transferir_pacotes`
                ADD COLUMN `registro_chave` VARCHAR(64) NOT NULL DEFAULT '' AFTER `destino_id`");
        }
        $idxCols = [];
        if ($res = @$conn->query("SHOW INDEX FROM `{$p}transferir_pacotes`
                                  WHERE Key_name = 'uq_transferir_pacote_direcao'")) {
            while ($r = $res->fetch_assoc()) $idxCols[(int)$r['Seq_in_index']] = (string)$r['Column_name'];
            $res->free();
        }
        ksort($idxCols);
        if (array_values($idxCols) !== ['pacote_uuid', 'direcao', 'registro_chave']) {
            if ($idxCols) {
                @$conn->query("ALTER TABLE `{$p}transferir_pacotes`
                    DROP INDEX `uq_transferir_pacote_direcao`");
            }
            @$conn->query("ALTER TABLE `{$p}transferir_pacotes`
                ADD UNIQUE KEY `uq_transferir_pacote_direcao`
                (`pacote_uuid`,`direcao`,`registro_chave`)");
        }
    } catch (Throwable $e) {
        // Migração é melhor esforço: sem ela, lote com 2+ registros do
        // mesmo pacote falha no unique antigo e o erro aparece na tela.
    }
}

/** Auditoria do módulo (exportações, prévias, importações e recusas). */
function transferirAuditar(mysqli|PmBaseDb $conn, string $p, string $acao, string $status,
                           string $detalhe, ?string $pacoteUuid = null, ?string $tipo = null,
                           ?int $referenciaId = null, ?int $usuarioId = null): void {
    try {
        equipDbExec($conn, "INSERT INTO `{$p}transferir_auditoria`
            (acao, pacote_uuid, tipo, referencia_id, status, detalhe, usuario_id)
            VALUES (?, ?, ?, ?, ?, ?, ?)",
            [mb_substr($acao, 0, 32), $pacoteUuid, $tipo, $referenciaId,
             mb_substr($status, 0, 24), mb_substr($detalhe, 0, 4000),
             $usuarioId ?: null]);
    } catch (Throwable $e) {
        // Auditoria nunca derruba a operação principal.
    }
}

/** Módulo ativo nesta instalação (deployment), ou null. */
function transferirModuloAtivo(LocalDbAdapter $db, int $instId, string $slug): ?array {
    $st = $db->prepare("SELECT m.slug, m.name, m.version AS versao_catalogo,
            d.installed_version, d.status, d.connection_status
        FROM ext_modules m
        JOIN ext_module_deployments d ON d.module_id = m.id AND d.installation_id = ?
        WHERE m.slug = ? LIMIT 1");
    $st->bind_param('is', $instId, $slug);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$row || ($row['status'] ?? '') !== 'active') return null;
    return [
        'slug' => (string)$row['slug'],
        'nome' => formatModuleDisplayName((string)($row['name'] ?? ''), $slug),
        'versao_instalada' => (string)($row['installed_version'] ?? ''),
        'versao_catalogo' => (string)($row['versao_catalogo'] ?? ''),
        'conectado' => ($row['connection_status'] ?? '') === 'connected',
    ];
}

/** Nome do módulo no catálogo (para a mensagem de recusa), ou o slug. */
function transferirNomeModulo(LocalDbAdapter $db, string $slug): string {
    $st = $db->prepare('SELECT name FROM ext_modules WHERE slug = ? LIMIT 1');
    $st->bind_param('s', $slug);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    return formatModuleDisplayName((string)($row['name'] ?? ''), $slug);
}

/**
 * Módulos exigidos pelo pacote que faltam (ausentes, inativos ou
 * abaixo da versão mínima) nesta instalação. Lista vazia = pode importar.
 */
function transferirModulosFaltantes(LocalDbAdapter $db, int $instId, array $necessarios): array {
    $faltantes = [];
    foreach ($necessarios as $req) {
        $slug = trim((string)($req['slug'] ?? ''));
        if ($slug === '') continue;
        $minima = trim((string)($req['versao_minima'] ?? ''));
        $ativo = transferirModuloAtivo($db, $instId, $slug);
        $nome = formatModuleDisplayName(trim((string)($req['nome'] ?? '')) ?: transferirNomeModulo($db, $slug), $slug);
        if (!$ativo) {
            $faltantes[] = ['slug' => $slug, 'nome' => $nome, 'versao_minima' => $minima,
                            'motivo' => 'não instalado ou inativo nesta base'];
        } elseif ($minima !== '' && $ativo['versao_instalada'] !== ''
                  && compareSemverPhp($ativo['versao_instalada'], $minima) < 0) {
            $faltantes[] = ['slug' => $slug, 'nome' => $nome, 'versao_minima' => $minima,
                            'versao_instalada' => $ativo['versao_instalada'],
                            'motivo' => 'versão instalada abaixo da mínima exigida pelo pacote'];
        }
    }
    return $faltantes;
}

/** Mensagem clara de recusa por módulo faltante (instalar pelo Painel). */
function transferirMensagemModulosFaltantes(array $faltantes): string {
    $partes = [];
    foreach ($faltantes as $f) {
        $partes[] = $f['nome'] . ' (' . $f['slug'] . ')'
            . ($f['versao_minima'] !== '' ? ' versão mínima ' . $f['versao_minima'] : '')
            . ' — ' . $f['motivo']
            . (!empty($f['versao_instalada']) ? ' (instalada: ' . $f['versao_instalada'] . ')' : '');
    }
    return 'Este pacote exige módulo(s) que não estão ativos nesta base: '
        . implode('; ', $partes)
        . '. Nada foi importado. Instale/ative o(s) módulo(s) pelo Painel Master '
        . '(menu Extras da base / Módulos no Painel) e tente importar de novo.';
}

/** Detalhe legível do erro da APIv2 (para a mensagem ao usuário). */
function transferirErroApiDetalhe(array $res): string {
    $data = is_array($res['data'] ?? null) ? $res['data'] : [];
    $msg = (string)($data['error']['message'] ?? $data['message'] ?? '');
    if ($msg === '' && is_array($data['error']['campos'] ?? null)) {
        $partes = [];
        foreach ($data['error']['campos'] as $campo => $erros) {
            $partes[] = $campo . ': ' . implode('; ', array_map('strval', (array)$erros));
        }
        $msg = implode(' | ', $partes);
    }
    return $msg !== '' ? ' — ' . mb_substr($msg, 0, 300) : '';
}

/** Desembrulha {data:...} da APIv2; devolve [] quando não há dados. */
function transferirApiData(array $res): array {
    $data = $res['data']['data'] ?? null;
    return is_array($data) ? $data : [];
}

/** Busca na APIv2 (lista) com termo; devolve só os itens. */
function transferirBuscarApi(LocalDbAdapter $db, array $cfg, array $ctx,
                             string $recurso, string $busca, int $porPagina = 20): array {
    $path = $recurso . '?por_pagina=' . max(1, min(100, $porPagina))
        . ($busca !== '' ? '&busca=' . urlencode($busca) : '');
    $res = maposApiRequest($db, $cfg, $ctx, 'GET', $path);
    if (!$res['ok']) return [];
    $data = $res['data']['data'] ?? [];
    return is_array($data) ? array_values(array_filter($data, 'is_array')) : [];
}

/** Normaliza texto para casamento (minúsculas, espaços únicos). */
function transferirNormalizarTexto($valor): string {
    $v = mb_strtolower(trim((string)$valor));
    return preg_replace('/\s+/u', ' ', $v) ?? $v;
}

/** Só dígitos (documento, EAN, IMEI). */
function transferirDigitos($valor): string {
    return preg_replace('/\D+/', '', (string)$valor) ?? '';
}

/**
 * Baixa o conteúdo binário de um anexo de OS pela APIv2
 * (GET os/{id}/anexos/{anexo}, download autenticado). O Painel usa a
 * credencial da instalação; o módulo nunca a vê.
 */
function transferirBaixarAnexo(LocalDbAdapter $db, array $cfg, array $ctx,
                               int $osId, int $anexoId): array {
    // Garante token válido (renova se preciso) com uma leitura leve.
    maposApiRequest($db, $cfg, $ctx, 'GET', 'os/' . $osId);
    $st = $db->prepare('SELECT api_token_enc, url FROM ext_installations WHERE id = ? LIMIT 1');
    $instId = (int)($ctx['installation_id'] ?? $ctx['id'] ?? 0);
    $st->bind_param('i', $instId);
    $st->execute();
    $row = $st->get_result()->fetch_assoc() ?: [];
    $st->close();
    $token = decryptTokenCfg((string)($row['api_token_enc'] ?? ''), $cfg);
    $base = preg_replace('#/index\.php$#i', '', rtrim((string)($row['url'] ?? $ctx['installation_url'] ?? ''), '/'));
    if ($token === '' || $base === '') {
        return ['ok' => false, 'conteudo' => '', 'erro' => 'Token/URL da base indisponível.'];
    }
    $ch = curl_init($base . '/index.php/api/v2/os/' . $osId . '/anexos/' . $anexoId . '?download=1');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token],
    ] + pmCurlTlsOpts(instalacaoTlsInseguro($ctx)));
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($raw === false || $status < 200 || $status >= 300) {
        return ['ok' => false, 'conteudo' => '', 'erro' => 'HTTP ' . $status];
    }
    return ['ok' => true, 'conteudo' => (string)$raw, 'erro' => ''];
}

/**
 * Equipamentos vinculados a uma OS/venda, com todos os dados para o
 * pacote. Lê pelo caminho do módulo Equipamentos quando as tabelas
 * app_ dele existem; sem elas, lê só a associação nativa
 * equipamentos_os + cadastro nativo (a APIv2 não expõe equipamentos).
 */
function transferirEquipamentosDoRegistro(mysqli|PmBaseDb $conn, string $p,
                                          string $tipo, int $registroId): array {
    $ids = [];   // equipamento_id => ['defeito_declarado'=>, ...]
    if ($tipo === 'os') {
        foreach (equipAssociadosOs($conn, $registroId) as $eqId => $defeitos) {
            $ids[(int)$eqId] = $defeitos;
        }
    }
    $temVinculos = pdvTabelaExiste($conn, "{$p}equipamentos_vinculos");
    if ($temVinculos) {
        foreach (equipDbAll($conn, "SELECT equipamento_id, papel FROM `{$p}equipamentos_vinculos`
                     WHERE vinculo_tipo = ? AND vinculo_id = ?", [$tipo, $registroId]) as $v) {
            $eqId = (int)$v['equipamento_id'];
            if (!isset($ids[$eqId])) $ids[$eqId] = [];
            if (!empty($v['papel'])) $ids[$eqId]['papel'] = (string)$v['papel'];
        }
    }
    if (!$ids) return [];
    $temExt = pdvTabelaExiste($conn, "{$p}equipamentos_ext");
    if ($temExt) ensureEquipamentosSchema($conn, $p);
    $equipamentos = [];
    foreach ($ids as $eqId => $extra) {
        $equip = null;
        if ($temExt) {
            $equip = equipBuscar($conn, $p, $eqId);
        }
        if (!$equip) {
            // Sem as tabelas do módulo: cadastro nativo cru.
            $eq = equipColunas($conn, 'equipamentos');
            if (!isset($eq['idequipamentos'])) continue;
            $row = equipDbOne($conn, 'SELECT * FROM `equipamentos` WHERE `'
                . $eq['idequipamentos'] . '` = ? LIMIT 1', [$eqId]);
            if (!$row) continue;
            $equip = [
                'id' => $eqId,
                'equipamento' => (string)($row[$eq['equipamento'] ?? ''] ?? ''),
                'marca' => null, 'modelo' => $row[$eq['modelo'] ?? ''] ?? null,
                'cor' => $row[$eq['cor'] ?? ''] ?? null,
                'num_serie' => $row[$eq['num_serie'] ?? ''] ?? null,
                'descricao' => $row[$eq['descricao'] ?? ''] ?? null,
                'tensao' => $row[$eq['tensao'] ?? ''] ?? null,
                'potencia' => $row[$eq['potencia'] ?? ''] ?? null,
                'voltagem' => $row[$eq['voltagem'] ?? ''] ?? null,
                'data_fabricacao' => $row[$eq['data_fabricacao'] ?? ''] ?? null,
                'proprietario_tipo' => !empty($row[$eq['clientes_id'] ?? '']) ? 'cliente' : 'empresa',
                'cliente_id' => !empty($row[$eq['clientes_id'] ?? '']) ? (int)$row[$eq['clientes_id']] : null,
                'tipo' => 'outro', 'imei' => null, 'capacidade' => null,
                'estado_conservacao' => null, 'acessorios' => null,
                'status' => 'em_manutencao', 'preco_venda_centavos' => 0,
                'custo_centavos' => 0, 'garantia_ate' => null,
                'produto_id' => null, 'observacoes' => null,
            ];
            if (!empty($row[$eq['marcas_id'] ?? ''])) {
                $ma = equipColunas($conn, 'marcas');
                if (isset($ma['idmarcas'], $ma['marca'])) {
                    $marca = equipDbOne($conn, 'SELECT `' . $ma['marca'] . '` AS marca FROM `marcas` WHERE `'
                        . $ma['idmarcas'] . '` = ? LIMIT 1', [(int)$row[$eq['marcas_id']]]);
                    $equip['marca'] = $marca['marca'] ?? null;
                }
            }
        }
        unset($equip['cliente_nome'], $equip['marca_id'], $equip['tem_ext'],
              $equip['criado_em'], $equip['atualizado_em']);
        $equip['vinculo'] = array_filter([
            'papel' => $extra['papel'] ?? null,
            'defeito_declarado' => $extra['defeito_declarado'] ?? null,
            'defeito_encontrado' => $extra['defeito_encontrado'] ?? null,
            'solucao' => $extra['solucao'] ?? null,
        ], fn($v) => $v !== null && $v !== '');
        $equipamentos[] = $equip;
    }
    return $equipamentos;
}

/** Rótulo curto do equipamento para prévia/histórico. */
function transferirEquipRotulo(array $equip): string {
    if (function_exists('equipRotulo')) return equipRotulo($equip);
    return trim(implode(' ', array_filter([
        (string)($equip['equipamento'] ?? ''), (string)($equip['marca'] ?? ''),
        (string)($equip['modelo'] ?? '')]))) ?: 'Equipamento';
}

/**
 * Bloco de histórico/origem inserido nas observações (e resumido em
 * anotação) do registro importado: número original, instalação de
 * origem, datas, status, itens/valores originais, anotações e
 * financeiro — TODO o histórico que o pacote carrega.
 */
function transferirHistoricoTexto(array $manifesto, array $dados): string {
    $tipo = (string)($dados['tipo'] ?? $manifesto['tipo'] ?? '');
    $rotuloTipo = transferirRotuloTipo($tipo);
    $reg = (array)($dados['registro'] ?? []);
    $origem = (array)($manifesto['origem'] ?? []);
    $brl = fn($centavos) => 'R$ ' . number_format(((int)$centavos) / 100, 2, ',', '.');
    $linhas = [];
    $linhas[] = '=== IMPORTADO VIA PAINEL MASTER (.edg) ===';
    $linhas[] = $rotuloTipo . ' original nº ' . (int)($reg['id'] ?? $origem['registro_id'] ?? 0)
        . ' da instalação "' . (string)($origem['instalacao_nome'] ?? 'origem') . '"'
        . (!empty($origem['instalacao_url']) ? ' (' . $origem['instalacao_url'] . ')' : '')
        . '; pacote ' . (string)($manifesto['pacote_uuid'] ?? '')
        . ' gerado em ' . (string)($manifesto['gerado_em'] ?? '')
        . '; importado em ' . date('Y-m-d H:i:s') . ' com número novo nesta base.';
    $cliente = (array)($dados['cliente'] ?? []);
    $linhas[] = 'Cliente original: ' . (string)($cliente['nome'] ?? '')
        . (!empty($cliente['documento']) ? ' (documento ' . $cliente['documento'] . ')' : '')
        . ' — cadastro nº ' . (int)($cliente['id'] ?? 0) . ' na origem.';
    if ($tipo === 'os') {
        $linhas[] = 'Status original: ' . (string)($reg['status'] ?? '')
            . ' (etapa ' . (string)($reg['etapa'] ?? '') . '); técnico: '
            . (string)($reg['tecnico']['nome'] ?? '—')
            . '; abertura ' . (string)($reg['data_inicial'] ?? '—')
            . '; previsão/entrega ' . (string)($reg['data_final'] ?? '—')
            . '; garantia ' . (isset($reg['garantia_dias']) && $reg['garantia_dias'] !== null ? $reg['garantia_dias'] . ' dias' : '—')
            . '; faturado na origem: ' . (!empty($reg['faturado']) ? 'sim' : 'não') . '.';
        if (!empty($reg['descricao_produto'])) $linhas[] = 'Produto/equipamento (origem): ' . $reg['descricao_produto'];
        if (!empty($reg['defeito'])) $linhas[] = 'Defeito relatado (origem): ' . $reg['defeito'];
        if (!empty($reg['laudo_tecnico'])) $linhas[] = 'Laudo técnico (origem): ' . $reg['laudo_tecnico'];
    } elseif ($tipo === 'pedido') {
        $linhas[] = 'Código original: ' . (string)($reg['codigo'] ?? '—')
            . '; tipo do pedido: ' . (string)($reg['tipo'] ?? 'cliente')
            . '; status original: ' . (string)($reg['status'] ?? '')
            . '; criado em ' . (string)($reg['created_at'] ?? '—')
            . (!empty($reg['aprovado_em']) ? '; aprovado em ' . $reg['aprovado_em'] : '')
            . (!empty($reg['faturado_em']) ? '; faturado em ' . $reg['faturado_em'] . ' na origem' : '')
            . '.';
        if (!empty($reg['destino_id']) || !empty($reg['convertido_em'])) {
            $linhas[] = 'Conversão na origem: pedido já convertido para '
                . strtoupper((string)($reg['destino_tipo'] ?? 'venda')) . ' nº '
                . (int)($reg['destino_id'] ?? 0)
                . (!empty($reg['convertido_em']) ? ' em ' . $reg['convertido_em'] : '')
                . '. No destino ele NÃO nasce convertido (conversão é única e o '
                . 'destino original não existe aqui): entra pronto para converter '
                . 'nesta base, sem destino/conversão gravados.';
        }
        if (!empty($reg['origem_id'])) {
            $linhas[] = 'Origem do pedido na base original: '
                . strtoupper((string)($reg['origem_tipo'] ?? '')) . ' nº '
                . (int)$reg['origem_id'] . ' (vínculo não recriado no destino).';
        }
        foreach ((array)($reg['trocas'] ?? []) as $troca) {
            $troca = (array)$troca;
            $linhas[] = 'Troca vinculada (origem): ' . (string)($troca['item_devolvido'] ?? '')
                . ' — crédito ' . $brl($troca['valor_credito_centavos'] ?? 0)
                . ', status ' . (string)($troca['status'] ?? '') . '.';
        }
    } else {
        $linhas[] = 'Status original: ' . (string)($reg['status'] ?? '')
            . '; vendedor: ' . (string)($reg['vendedor']['nome'] ?? '—')
            . '; data da venda ' . (string)($reg['data_venda'] ?? '—')
            . '; garantia ' . (isset($reg['garantia_dias']) && $reg['garantia_dias'] !== null ? $reg['garantia_dias'] . ' dias' : '—')
            . '; faturado na origem: ' . (!empty($reg['faturado']) ? 'sim' : 'não') . '.';
        if (!empty($reg['observacoes_cliente'])) {
            $linhas[] = 'Observações para o cliente (origem): ' . $reg['observacoes_cliente'];
        }
    }
    $itens = [];
    foreach ((array)($dados['produtos'] ?? []) as $item) {
        $itens[] = '- Produto: ' . (string)($item['descricao'] ?? '')
            . (!empty($item['codigo_barras']) ? ' (EAN ' . $item['codigo_barras'] . ')' : '')
            . ' × ' . (string)($item['quantidade'] ?? 1)
            . ' a ' . $brl($item['preco_centavos'] ?? 0)
            . (!empty($item['desconto']) ? ' (desconto ' . $item['desconto']['valor'] . ' ' . $item['desconto']['tipo'] . ')' : '')
            . ' = ' . $brl($item['subtotal_centavos'] ?? 0);
    }
    foreach ((array)($dados['servicos'] ?? []) as $item) {
        $itens[] = '- Serviço: ' . (string)($item['nome'] ?? '')
            . ' × ' . (string)($item['quantidade'] ?? 1)
            . ' a ' . $brl($item['preco_centavos'] ?? 0)
            . (!empty($item['desconto']) ? ' (desconto ' . $item['desconto']['valor'] . ' ' . $item['desconto']['tipo'] . ')' : '')
            . ' = ' . $brl($item['subtotal_centavos'] ?? 0);
    }
    if ($itens) {
        $linhas[] = 'Itens originais:';
        $linhas = array_merge($linhas, $itens);
    }
    $totais = (array)($dados['totais'] ?? []);
    if ($totais) {
        $linhas[] = 'Valores originais: produtos ' . $brl($totais['produtos_centavos'] ?? 0)
            . '; serviços ' . $brl($totais['servicos_centavos'] ?? 0)
            . '; desconto geral ' . $brl($totais['desconto_centavos'] ?? 0)
            . '; TOTAL ' . $brl($totais['total_centavos'] ?? 0) . '.';
    }
    foreach ((array)($dados['equipamentos'] ?? []) as $equip) {
        $linhas[] = 'Equipamento vinculado (origem): ' . transferirEquipRotulo((array)$equip)
            . (!empty($equip['vinculo']['defeito_declarado']) ? ' — defeito declarado: ' . $equip['vinculo']['defeito_declarado'] : '')
            . (!empty($equip['vinculo']['defeito_encontrado']) ? ' — defeito encontrado: ' . $equip['vinculo']['defeito_encontrado'] : '')
            . (!empty($equip['vinculo']['solucao']) ? ' — solução: ' . $equip['vinculo']['solucao'] : '') . '.';
    }
    $fin = $dados['financeiro'] ?? null;
    if (is_array($fin) && $fin) {
        $linhas[] = 'Financeiro original: lançamento nº ' . (int)($fin['id'] ?? 0)
            . ' "' . (string)($fin['descricao'] ?? '') . '" de ' . $brl($fin['valor_liquido_centavos'] ?? $fin['valor_centavos'] ?? 0)
            . ', vencimento ' . (string)($fin['data_vencimento'] ?? '—')
            . ', ' . (!empty($fin['pago']) ? 'pago em ' . (string)($fin['data_pagamento'] ?? '—') : 'em aberto')
            . (!empty($fin['forma_pagamento']) ? ' via ' . $fin['forma_pagamento'] : '') . '.';
    }
    $historico = (array)($reg['historico'] ?? []);
    if ($historico) {
        $linhas[] = 'Histórico de status na origem:';
        foreach ($historico as $h) {
            $linhas[] = '- ' . (string)($h['data_hora'] ?? '') . ': '
                . (string)($h['status_anterior'] ?? '—') . ' → ' . (string)($h['status_novo'] ?? '')
                . (!empty($h['autor']['nome']) ? ' por ' . $h['autor']['nome'] : '')
                . (!empty($h['origem']) ? ' (' . $h['origem'] . ')' : '');
        }
    }
    $anotacoes = (array)($reg['anotacoes'] ?? []);
    if ($anotacoes) {
        $linhas[] = 'Anotações originais:';
        foreach ($anotacoes as $a) {
            $linhas[] = '- [' . (string)($a['data_hora'] ?? '') . '] ' . (string)($a['texto'] ?? '');
        }
    }
    $anexos = (array)($dados['anexos'] ?? []);
    if ($anexos) {
        $linhas[] = 'Anexos originais: ' . implode(', ', array_map(
            fn($a) => (string)($a['nome'] ?? 'anexo'), $anexos)) . '.';
    }
    $linhas[] = '=== FIM DO HISTÓRICO IMPORTADO ===';
    return implode("\n", $linhas);
}

/**
 * Valida um pacote .edg sem gravar nada: tamanho, estrutura ZIP,
 * manifesto + checksum do manifesto, SHA-256 de cada arquivo,
 * caminhos seguros (sem path traversal) e estrutura mínima dos dados.
 * Não há XML no formato (sem superfície XXE). Com $comConteudo,
 * devolve também o conteúdo binário dos anexos para a importação.
 */
function transferirValidarPacote(string $caminho, array $config, bool $comConteudo = false,
                                 string $senha = ''): array {
    $erro = fn(string $msg, string $code = 'PACOTE_INVALIDO') =>
        ['ok' => false, 'erro' => $msg, 'code' => $code];
    if (!is_file($caminho)) return $erro('Arquivo do pacote não encontrado.');
    $limiteBytes = (int)$config['tamanho_maximo_mb'] * 1024 * 1024;
    $tamanho = (int)filesize($caminho);
    if ($tamanho <= 0) return $erro('Pacote vazio.');
    if ($tamanho > $limiteBytes) {
        return $erro('Pacote maior que o limite configurado (' . $config['tamanho_maximo_mb']
            . ' MB em Extras → Configurações do Painel).');
    }
    if (!class_exists('ZipArchive')) return $erro('Servidor sem extensão ZIP (ZipArchive).');
    $zip = new ZipArchive();
    if ($zip->open($caminho) !== true) {
        return $erro('Não foi possível abrir o arquivo: não é um pacote .edg válido (ZIP).');
    }
    try {
        if ($zip->numFiles < 3 || $zip->numFiles > 1000) {
            return $erro('Pacote com quantidade de arquivos inválida (' . $zip->numFiles . ').');
        }
        $entradas = [];
        $totalDescompactado = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $nome = str_replace('\\', '/', (string)($stat['name'] ?? ''));
            // Path traversal / caminho absoluto / nome fora do formato.
            if ($nome === '' || str_starts_with($nome, '/') || preg_match('#(^|/)\.\.(/|$)#', $nome)
                || preg_match('#^[a-zA-Z]:#', $nome)) {
                return $erro('Pacote com caminho de arquivo inseguro: ' . $nome);
            }
            if (!in_array($nome, ['manifesto.json', 'manifesto.sha256', 'dados.json', 'dados.enc'], true)
                && !preg_match('#^anexos/[A-Za-z0-9._-]+$#', $nome)) {
                return $erro('Arquivo inesperado dentro do pacote: ' . $nome);
            }
            $totalDescompactado += (int)($stat['size'] ?? 0);
            if ($totalDescompactado > $limiteBytes * 4) {
                return $erro('Conteúdo descompactado do pacote acima do limite de segurança.');
            }
            $entradas[$nome] = $i;
        }
        foreach (['manifesto.json', 'manifesto.sha256'] as $obrigatorio) {
            if (!isset($entradas[$obrigatorio])) {
                return $erro('Pacote incompleto: falta ' . $obrigatorio . '.');
            }
        }
        if (!isset($entradas['dados.json']) && !isset($entradas['dados.enc'])) {
            return $erro('Pacote incompleto: falta dados.json (ou dados.enc).');
        }
        $manifestoRaw = (string)$zip->getFromName('manifesto.json');
        $checksumManifesto = trim((string)$zip->getFromName('manifesto.sha256'));
        if (!hash_equals(hash('sha256', $manifestoRaw), strtolower($checksumManifesto))) {
            return $erro('Checksum do manifesto não confere: pacote adulterado ou corrompido.');
        }
        $manifesto = json_decode($manifestoRaw, true);
        if (!is_array($manifesto) || ($manifesto['formato'] ?? '') !== 'edg') {
            return $erro('Manifesto inválido: não é um pacote .edg do Painel Master.');
        }
        $versaoFormato = (string)($manifesto['formato_versao'] ?? '');
        if ((int)explode('.', $versaoFormato)[0] !== (int)explode('.', transferirFormatoVersao())[0]) {
            return $erro('Versão do formato .edg (' . $versaoFormato . ') incompatível com este Painel ('
                . transferirFormatoVersao() . '). Atualize o módulo Importar / Exportar pelo Painel.');
        }
        $uuid = trim((string)($manifesto['pacote_uuid'] ?? ''));
        if (!preg_match('/^[0-9a-fA-F-]{36}$/', $uuid)) {
            return $erro('Manifesto sem UUID de pacote válido.');
        }
        $tipo = (string)($manifesto['tipo'] ?? '');
        if (!in_array($tipo, ['os', 'venda', 'pedido', 'lote'], true)) {
            return $erro('Manifesto com tipo inválido (esperado os, venda, pedido ou lote).');
        }
        // Expiração vale mesmo sem senha (e antes de pedir a senha).
        $expiraEm = trim((string)($manifesto['expira_em'] ?? ''));
        if ($expiraEm !== '') {
            $expiraTs = strtotime($expiraEm);
            if ($expiraTs !== false && $expiraTs < time()) {
                return $erro('Pacote expirado em '
                    . date('d/m/Y H:i', $expiraTs)
                    . '. Peça uma nova exportação na origem.', 'PACOTE_EXPIRADO');
            }
        }
        $cifrado = isset($entradas['dados.enc']);
        $cripto = (array)($manifesto['criptografia'] ?? []);
        if ($cifrado && $senha === '') {
            return $erro('Este pacote está protegido por senha. Informe a senha para continuar.',
                'SENHA_NECESSARIA');
        }
        $arquivos = (array)($manifesto['arquivos'] ?? []);
        $nomeDados = $cifrado ? 'dados.enc' : 'dados.json';
        if (!isset($arquivos[$nomeDados]['sha256'])) {
            return $erro('Manifesto sem checksum de ' . $nomeDados . '.');
        }
        // Cada arquivo do ZIP (menos manifesto/checksum) precisa estar
        // no manifesto com hash conferindo; e vice-versa.
        $conteudos = [];
        foreach ($entradas as $nome => $indice) {
            if ($nome === 'manifesto.json' || $nome === 'manifesto.sha256') continue;
            if (!isset($arquivos[$nome]['sha256'])) {
                return $erro('Arquivo fora do manifesto: ' . $nome);
            }
            $conteudo = (string)$zip->getFromIndex($indice);
            if (!hash_equals(hash('sha256', $conteudo), strtolower((string)$arquivos[$nome]['sha256']))) {
                return $erro('Checksum não confere para ' . $nome . ': pacote adulterado ou corrompido.');
            }
            if ($nome === $nomeDados || $comConteudo) $conteudos[$nome] = $conteudo;
        }
        foreach (array_keys($arquivos) as $nome) {
            if (!isset($entradas[$nome])) {
                return $erro('Arquivo do manifesto ausente no pacote: ' . $nome);
            }
        }
        if ($cifrado) {
            // Decifra dados e anexos; o resto do fluxo vê o pacote
            // como se fosse aberto (anexos sem o sufixo .enc).
            $dadosJson = transferirDecifrarConteudo(
                (string)($conteudos['dados.enc'] ?? ''), $senha, $cripto,
                (array)$arquivos['dados.enc']);
            if ($dadosJson === null) {
                return $erro('Senha incorreta para este pacote.', 'SENHA_INVALIDA');
            }
            $decifrados = ['dados.json' => $dadosJson];
            foreach ($conteudos as $nome => $conteudo) {
                if ($nome === 'dados.enc') continue;
                $claro = transferirDecifrarConteudo($conteudo, $senha, $cripto,
                    (array)($arquivos[$nome] ?? []));
                if ($claro === null) {
                    return $erro('Senha incorreta ou anexo adulterado (' . $nome . ').',
                        'SENHA_INVALIDA');
                }
                $decifrados[preg_replace('/\.enc$/', '', $nome)] = $claro;
            }
            $conteudos = $decifrados;
        }
        $dados = json_decode((string)($conteudos['dados.json'] ?? ''), true);
        // Manifesto mínimo (cifrado): resumo/registros/módulos vêm
        // de dentro do conteúdo cifrado (_meta).
        if (is_array($dados) && is_array($dados['_meta'] ?? null)) {
            foreach (['registros', 'modulos_necessarios', 'resumo', 'origem'] as $campo) {
                if (!isset($manifesto[$campo]) && isset($dados['_meta'][$campo])) {
                    $manifesto[$campo] = $dados['_meta'][$campo];
                }
            }
            unset($dados['_meta']);
        }
        if (!is_array($dados) || ($dados['tipo'] ?? '') !== $tipo) {
            return $erro('dados.json inválido ou incompleto para este pacote.');
        }
        // Normaliza para lista de registros: pacote unitário antigo
        // (formato 1.0, OS/venda) vira lista de 1; lote (1.1) traz
        // registros[] com um dados unitário por registro.
        $registros = $tipo === 'lote'
            ? array_values(array_filter((array)($dados['registros'] ?? []), 'is_array'))
            : [$dados];
        if (!$registros || count($registros) > 100) {
            return $erro('Pacote sem registros ou com registros demais (máximo 100).');
        }
        $chavesVistas = [];
        foreach ($registros as $regDados) {
            $regTipo = (string)($regDados['tipo'] ?? '');
            $regId = (int)($regDados['registro']['id'] ?? 0);
            // Pedido de estoque pode não ter cliente; OS/venda sempre têm.
            $clienteOk = $regTipo === 'pedido'
                ? (is_array($regDados['cliente'] ?? null) || ($regDados['cliente'] ?? null) === null)
                : trim((string)($regDados['cliente']['nome'] ?? '')) !== '';
            if (!in_array($regTipo, transferirTiposRegistro(), true) || !$regId
                || !is_array($regDados['registro'] ?? null) || !$clienteOk) {
                return $erro('dados.json com registro inválido ou incompleto neste pacote.');
            }
            $chave = transferirChaveRegistro($regTipo, $regId);
            if (isset($chavesVistas[$chave])) {
                return $erro('Pacote com registro repetido (' . $chave . ').');
            }
            $chavesVistas[$chave] = true;
        }
        return ['ok' => true, 'manifesto' => $manifesto, 'dados' => $dados,
                'registros' => $registros,
                'conteudos' => $conteudos, 'tamanho' => $tamanho];
    } finally {
        $zip->close();
    }
}

/** Candidatos de cliente no destino + sugestão automática de de/para. */
function transferirCasarCliente(LocalDbAdapter $db, array $cfg, array $ctx, array $cliente): array {
    $candidatos = [];
    $vistos = [];
    $adicionar = function (array $lista) use (&$candidatos, &$vistos) {
        foreach ($lista as $c) {
            $id = (int)($c['id'] ?? 0);
            if (!$id || isset($vistos[$id]) || count($candidatos) >= 8) continue;
            $vistos[$id] = true;
            $candidatos[] = ['id' => $id, 'nome' => (string)($c['nome'] ?? ''),
                             'documento' => $c['documento'] ?? null,
                             'email' => $c['email'] ?? null];
        }
    };
    $documento = transferirDigitos($cliente['documento'] ?? '');
    $email = transferirNormalizarTexto($cliente['email'] ?? '');
    if ($documento !== '') {
        $adicionar(transferirBuscarApi($db, $cfg, $ctx, 'clientes', (string)$cliente['documento']));
    }
    if ($email !== '') {
        $adicionar(transferirBuscarApi($db, $cfg, $ctx, 'clientes', (string)$cliente['email']));
    }
    $adicionar(transferirBuscarApi($db, $cfg, $ctx, 'clientes', (string)($cliente['nome'] ?? ''), 8));
    $sugestao = ['acao' => 'incluir', 'id' => null,
                 'motivo' => 'Sem correspondência clara: cadastrar novo cliente.'];
    if ($documento !== '') {
        $exatos = array_values(array_filter($candidatos,
            fn($c) => transferirDigitos($c['documento'] ?? '') === $documento));
        if (count($exatos) === 1) {
            $sugestao = ['acao' => 'vincular', 'id' => $exatos[0]['id'], 'identico' => true,
                         'motivo' => 'Cliente idêntico já existente (documento igual) #' . $exatos[0]['id'] . ': vinculado automaticamente, sem de/para.'];
        }
    }
    if ($sugestao['acao'] === 'incluir' && $email !== '') {
        $exatos = array_values(array_filter($candidatos,
            fn($c) => transferirNormalizarTexto($c['email'] ?? '') === $email));
        if (count($exatos) === 1) {
            $sugestao = ['acao' => 'vincular', 'id' => $exatos[0]['id'], 'identico' => true,
                         'motivo' => 'Cliente idêntico já existente (e-mail igual) #' . $exatos[0]['id'] . ': vinculado automaticamente, sem de/para.'];
        }
    }
    return ['origem' => ['nome' => (string)($cliente['nome'] ?? ''),
                         'documento' => $cliente['documento'] ?? null,
                         'email' => $cliente['email'] ?? null],
            'sugestao' => $sugestao, 'candidatos' => $candidatos];
}

/** De/para de produtos: EAN exato ou descrição exata = vincular. */
function transferirCasarProdutos(LocalDbAdapter $db, array $cfg, array $ctx, array $produtos): array {
    $saida = [];
    foreach (array_values($produtos) as $indice => $item) {
        $item = (array)$item;
        $ean = transferirDigitos($item['codigo_barras'] ?? '');
        $descricao = transferirNormalizarTexto($item['descricao'] ?? '');
        $candidatos = [];
        $vistos = [];
        $buscar = function (string $termo) use ($db, $cfg, $ctx, &$candidatos, &$vistos) {
            if ($termo === '') return;
            foreach (transferirBuscarApi($db, $cfg, $ctx, 'produtos', $termo, 8) as $p) {
                $id = (int)($p['id'] ?? 0);
                if (!$id || isset($vistos[$id]) || count($candidatos) >= 8) continue;
                $vistos[$id] = true;
                $candidatos[] = ['id' => $id, 'descricao' => (string)($p['descricao'] ?? ''),
                                 'codigo_barras' => $p['codigo_barras'] ?? null,
                                 'preco_venda_centavos' => pdvDecimalCentavos($p['preco_venda'] ?? 0),
                                 'estoque' => (int)($p['estoque'] ?? 0)];
            }
        };
        if ($ean !== '') $buscar((string)$item['codigo_barras']);
        $buscar((string)($item['descricao'] ?? ''));
        $sugestao = ['acao' => 'incluir', 'id' => null,
                     'motivo' => 'Sem correspondência clara: cadastrar novo produto.'];
        if ($ean !== '') {
            $exatos = array_values(array_filter($candidatos,
                fn($c) => transferirDigitos($c['codigo_barras'] ?? '') === $ean));
            if (count($exatos) === 1) {
                $sugestao = ['acao' => 'vincular', 'id' => $exatos[0]['id'], 'identico' => true,
                             'motivo' => 'Produto idêntico já existente (EAN igual) #' . $exatos[0]['id'] . ': vinculado automaticamente, sem de/para.'];
            }
        }
        if ($sugestao['acao'] === 'incluir' && $descricao !== '') {
            $exatos = array_values(array_filter($candidatos,
                fn($c) => transferirNormalizarTexto($c['descricao']) === $descricao));
            if (count($exatos) === 1) {
                $sugestao = ['acao' => 'vincular', 'id' => $exatos[0]['id'],
                             'motivo' => 'Descrição idêntica à do produto #' . $exatos[0]['id'] . '.'];
            }
        }
        $saida[] = ['indice' => $indice, 'descricao' => (string)($item['descricao'] ?? ''),
                    'codigo_barras' => $item['codigo_barras'] ?? null,
                    'quantidade' => $item['quantidade'] ?? 1,
                    'preco_centavos' => (int)($item['preco_centavos'] ?? 0),
                    'sugestao' => $sugestao, 'candidatos' => $candidatos];
    }
    return $saida;
}

/** De/para de serviços: nome exato = vincular. */
function transferirCasarServicos(LocalDbAdapter $db, array $cfg, array $ctx, array $servicos): array {
    $saida = [];
    foreach (array_values($servicos) as $indice => $item) {
        $item = (array)$item;
        $nome = transferirNormalizarTexto($item['nome'] ?? '');
        $candidatos = [];
        foreach (transferirBuscarApi($db, $cfg, $ctx, 'servicos', (string)($item['nome'] ?? ''), 8) as $s) {
            $id = (int)($s['id'] ?? 0);
            if (!$id || count($candidatos) >= 8) continue;
            $candidatos[] = ['id' => $id, 'nome' => (string)($s['nome'] ?? ''),
                             'preco_centavos' => pdvDecimalCentavos($s['preco'] ?? 0)];
        }
        $exatos = array_values(array_filter($candidatos,
            fn($c) => transferirNormalizarTexto($c['nome']) === $nome && $nome !== ''));
        $sugestao = count($exatos) === 1
            ? ['acao' => 'vincular', 'id' => $exatos[0]['id'], 'identico' => true,
               'motivo' => 'Serviço idêntico já existente (nome igual) #' . $exatos[0]['id'] . ': vinculado automaticamente, sem de/para.']
            : ['acao' => 'incluir', 'id' => null,
               'motivo' => 'Sem correspondência clara: cadastrar novo serviço.'];
        $saida[] = ['indice' => $indice, 'nome' => (string)($item['nome'] ?? ''),
                    'quantidade' => $item['quantidade'] ?? 1,
                    'preco_centavos' => (int)($item['preco_centavos'] ?? 0),
                    'sugestao' => $sugestao, 'candidatos' => $candidatos];
    }
    return $saida;
}

/** De/para de equipamentos: IMEI ou nº de série exato = vincular. */
function transferirCasarEquipamentos(mysqli|PmBaseDb $conn, string $p, array $equipamentos): array {
    $saida = [];
    $temExt = pdvTabelaExiste($conn, "{$p}equipamentos_ext");
    foreach (array_values($equipamentos) as $indice => $equip) {
        $equip = (array)$equip;
        $candidatos = [];
        $imei = transferirDigitos($equip['imei'] ?? '');
        $serie = transferirNormalizarTexto($equip['num_serie'] ?? '');
        if ($temExt && $imei !== '') {
            foreach (equipDbAll($conn, "SELECT equipamento_id FROM `{$p}equipamentos_ext`
                         WHERE REPLACE(REPLACE(REPLACE(COALESCE(imei,''),' ',''),'-',''),'.','') = ?
                         LIMIT 8", [$imei]) as $row) {
                $existente = equipBuscar($conn, $p, (int)$row['equipamento_id']);
                if ($existente) {
                    $candidatos[] = ['id' => (int)$existente['id'],
                                     'rotulo' => transferirEquipRotulo($existente),
                                     'imei' => $existente['imei'], 'num_serie' => $existente['num_serie'],
                                     'cliente_nome' => $existente['cliente_nome']];
                }
            }
        }
        if (!$candidatos && $serie !== '') {
            $eq = equipColunas($conn, 'equipamentos');
            if (isset($eq['num_serie'], $eq['idequipamentos'])) {
                foreach (equipDbAll($conn, 'SELECT `' . $eq['idequipamentos'] . '` AS id FROM `equipamentos`
                             WHERE LOWER(TRIM(`' . $eq['num_serie'] . '`)) = ? LIMIT 8', [$serie]) as $row) {
                    $existente = $temExt ? equipBuscar($conn, $p, (int)$row['id']) : null;
                    $candidatos[] = ['id' => (int)$row['id'],
                                     'rotulo' => $existente ? transferirEquipRotulo($existente)
                                                 : 'Equipamento #' . (int)$row['id'],
                                     'imei' => $existente['imei'] ?? null,
                                     'num_serie' => $equip['num_serie'] ?? null,
                                     'cliente_nome' => $existente['cliente_nome'] ?? null];
                }
            }
        }
        $sugestao = count($candidatos) === 1
            ? ['acao' => 'vincular', 'id' => $candidatos[0]['id'], 'identico' => true,
               'motivo' => 'Equipamento idêntico já existente (' . ($imei !== '' ? 'IMEI' : 'nº de série') . ' igual) #'
                           . $candidatos[0]['id'] . ' já cadastrado nesta base.']
            : ['acao' => 'incluir', 'id' => null,
               'motivo' => 'Sem correspondência clara: cadastrar novo equipamento.'];
        $saida[] = ['indice' => $indice, 'rotulo' => transferirEquipRotulo($equip),
                    'imei' => $equip['imei'] ?? null, 'num_serie' => $equip['num_serie'] ?? null,
                    'sugestao' => $sugestao, 'candidatos' => $candidatos];
    }
    return $saida;
}

/** Pacote já importado nesta base? Devolve a linha ou null. */
function transferirPacoteImportado(mysqli|PmBaseDb $conn, string $p, string $uuid): ?array {
    return equipDbOne($conn, "SELECT * FROM `{$p}transferir_pacotes`
        WHERE pacote_uuid = ? AND direcao = 'importacao' LIMIT 1", [$uuid]);
}

/**
 * Registros deste pacote já importados nesta base, por chave
 * (tipo:id de origem). Pacote unitário antigo gravou sem chave:
 * casa pelo tipo+origem_id da linha.
 */
function transferirRegistrosImportados(mysqli|PmBaseDb $conn, string $p,
                                       string $uuid, array $registros): array {
    $linhas = equipDbAll($conn, "SELECT * FROM `{$p}transferir_pacotes`
        WHERE pacote_uuid = ? AND direcao = 'importacao'
          AND status <> 'importacao_desfeita'", [$uuid]);
    $saida = [];
    foreach ($registros as $regDados) {
        $tipo = (string)($regDados['tipo'] ?? '');
        $id = (int)($regDados['registro']['id'] ?? 0);
        $chave = transferirChaveRegistro($tipo, $id);
        foreach ($linhas as $linha) {
            $chaveLinha = trim((string)($linha['registro_chave'] ?? ''));
            if ($chaveLinha === $chave
                || ($chaveLinha === '' && (string)$linha['tipo'] === $tipo
                    && (int)$linha['origem_id'] === $id)) {
                $saida[$chave] = $linha;
                break;
            }
        }
    }
    return $saida;
}

/** Chaves de deduplicação do de/para consolidado do lote. */
function transferirChaveCliente(array $cliente): string {
    $doc = transferirDigitos($cliente['documento'] ?? '');
    if ($doc !== '') return 'doc:' . $doc;
    $email = transferirNormalizarTexto($cliente['email'] ?? '');
    if ($email !== '') return 'email:' . $email;
    return 'nome:' . transferirNormalizarTexto($cliente['nome'] ?? '');
}
function transferirChaveProduto(array $item): string {
    $ean = transferirDigitos($item['codigo_barras'] ?? '');
    if ($ean !== '') return 'ean:' . $ean;
    return 'desc:' . transferirNormalizarTexto($item['descricao'] ?? '');
}
function transferirChaveServico(array $item): string {
    return 'nome:' . transferirNormalizarTexto($item['nome'] ?? '');
}
function transferirChaveEquipamento(array $equip): string {
    $imei = transferirDigitos($equip['imei'] ?? '');
    if ($imei !== '') return 'imei:' . $imei;
    $serie = transferirNormalizarTexto($equip['num_serie'] ?? '');
    if ($serie !== '') return 'serie:' . $serie;
    return 'rotulo:' . transferirNormalizarTexto(transferirEquipRotulo($equip))
        . '|' . transferirNormalizarTexto($equip['cliente_nome'] ?? '');
}

/**
 * De/para consolidado de um pacote (unitário ou lote): cliente/
 * produtos/serviços/equipamentos repetidos entre registros aparecem
 * UMA vez (deduplicados pela chave), com o mapa registro→índice
 * consolidado para a importação resolver cada item.
 */
function transferirDeParaConsolidado(LocalDbAdapter $db, array $cfg, array $ctx,
                                    mysqli|PmBaseDb $conn, string $p,
                                    array $registros): array {
    $clientes = []; $produtos = []; $servicos = []; $equipamentos = [];
    $idxCliente = []; $idxProduto = []; $idxServico = []; $idxEquip = [];
    $mapa = [];
    foreach ($registros as $r => $dados) {
        $dados = (array)$dados;
        $mapa[$r] = ['cliente' => null, 'produtos' => [], 'servicos' => [],
                     'equipamentos' => []];
        $cliente = (array)($dados['cliente'] ?? []);
        if (trim((string)($cliente['nome'] ?? '')) !== '') {
            $chave = transferirChaveCliente($cliente);
            if (!isset($idxCliente[$chave])) {
                $idxCliente[$chave] = count($clientes);
                $clientes[] = transferirCasarCliente($db, $cfg, $ctx, $cliente)
                    + ['chave' => $chave, 'ocorrencias' => 0];
            }
            $clientes[$idxCliente[$chave]]['ocorrencias']++;
            $mapa[$r]['cliente'] = $idxCliente[$chave];
        }
        foreach (array_values((array)($dados['produtos'] ?? [])) as $i => $item) {
            $item = (array)$item;
            $chave = transferirChaveProduto($item);
            if (!isset($idxProduto[$chave])) {
                $idxProduto[$chave] = count($produtos);
                $casado = transferirCasarProdutos($db, $cfg, $ctx, [$item])[0];
                $produtos[] = $casado + ['chave' => $chave, 'ocorrencias' => 0];
            }
            $produtos[$idxProduto[$chave]]['ocorrencias']++;
            $mapa[$r]['produtos'][$i] = $idxProduto[$chave];
        }
        foreach (array_values((array)($dados['servicos'] ?? [])) as $i => $item) {
            $item = (array)$item;
            $chave = transferirChaveServico($item);
            if (!isset($idxServico[$chave])) {
                $idxServico[$chave] = count($servicos);
                $casado = transferirCasarServicos($db, $cfg, $ctx, [$item])[0];
                $servicos[] = $casado + ['chave' => $chave, 'ocorrencias' => 0];
            }
            $servicos[$idxServico[$chave]]['ocorrencias']++;
            $mapa[$r]['servicos'][$i] = $idxServico[$chave];
        }
        foreach (array_values((array)($dados['equipamentos'] ?? [])) as $i => $equip) {
            $equip = (array)$equip;
            $chave = transferirChaveEquipamento($equip);
            if (!isset($idxEquip[$chave])) {
                $idxEquip[$chave] = count($equipamentos);
                $casado = transferirCasarEquipamentos($conn, $p, [$equip])[0];
                $equipamentos[] = $casado + ['chave' => $chave, 'ocorrencias' => 0];
            }
            $equipamentos[$idxEquip[$chave]]['ocorrencias']++;
            $mapa[$r]['equipamentos'][$i] = $idxEquip[$chave];
        }
    }
    // Índices consolidados explícitos (a tela decide por índice).
    foreach (['clientes' => &$clientes, 'produtos' => &$produtos,
              'servicos' => &$servicos, 'equipamentos' => &$equipamentos] as &$lista) {
        foreach ($lista as $i => $entrada) $lista[$i]['indice'] = $i;
    }
    unset($lista);
    return [
        'de_para' => ['clientes' => $clientes, 'produtos' => $produtos,
                      'servicos' => $servicos, 'equipamentos' => $equipamentos],
        'mapa' => $mapa,
    ];
}


/**
 * Registro IDÊNTICO já existente no destino (não perguntar de/para,
 * não duplicar). Definição segura, só correspondência forte:
 *  1. mesmo pacote (UUID) + mesma chave já importado (idempotência);
 *  2. mesma ORIGEM já importada nesta base em outro pacote: mesma
 *     instalação de origem (nome) + mesmo tipo + mesmo nº de origem
 *     em app_transferir_pacotes (importação);
 *  3. o pacote veio DESTA própria base (URL de origem = URL desta
 *     instalação) e o registro original ainda existe aqui.
 * Semelhança de conteúdo (mesmo cliente/valor/itens) NÃO é idêntico:
 * segue o fluxo normal com de/para.
 */
function transferirRegistrosIdenticos(LocalDbAdapter $db, array $cfg, array $ctxFull,
                                      mysqli|PmBaseDb $conn, string $p, array $inst,
                                      array $manifesto, array $registros): array {
    $uuid = (string)($manifesto['pacote_uuid'] ?? '');
    $origemNome = transferirNormalizarTexto($manifesto['origem']['instalacao_nome'] ?? '');
    $origemUrl = rtrim(transferirNormalizarTexto($manifesto['origem']['instalacao_url'] ?? ''), '/');
    $instUrl = rtrim(transferirNormalizarTexto($inst['url'] ?? $ctxFull['installation_url'] ?? ''), '/');
    $mesmaBase = $origemUrl !== '' && $instUrl !== '' && $origemUrl === $instUrl;
    $saida = [];
    foreach ($registros as $dadosReg) {
        $tipo = (string)($dadosReg['tipo'] ?? '');
        $id = (int)($dadosReg['registro']['id'] ?? 0);
        if (!$id) continue;
        $chave = transferirChaveRegistro($tipo, $id);
        foreach (equipDbAll($conn, "SELECT * FROM `{$p}transferir_pacotes`
                     WHERE direcao = 'importacao' AND tipo = ? AND origem_id = ?
                       AND status <> 'importacao_desfeita'
                     ORDER BY id DESC", [$tipo, $id]) as $linha) {
            $mesmoPacote = (string)$linha['pacote_uuid'] === $uuid;
            $mesmaOrigem = $origemNome !== ''
                && transferirNormalizarTexto($linha['origem_instalacao'] ?? '') === $origemNome;
            if ($mesmoPacote || $mesmaOrigem) {
                $saida[$chave] = [
                    'destino_id' => (int)$linha['destino_id'],
                    'tipo' => $tipo,
                    'importado_em' => (string)$linha['criado_em'],
                    'identico' => true,
                    'motivo' => $mesmoPacote
                        ? 'Este objeto já foi importado deste mesmo pacote como nº '
                            . (int)$linha['destino_id'] . '.'
                        : 'Objeto idêntico já existente: mesma origem ('
                            . (string)($manifesto['origem']['instalacao_nome'] ?? 'origem')
                            . ', ' . transferirRotuloTipo($tipo) . ' nº ' . $id
                            . ') já importada nesta base como nº '
                            . (int)$linha['destino_id'] . ' em outro pacote.',
                ];
                break;
            }
        }
        if (isset($saida[$chave]) || !$mesmaBase) continue;
        $existe = false;
        if ($tipo === 'pedido') {
            $existe = pdvTabelaExiste($conn, "{$p}pedidos")
                && (bool)equipDbOne($conn, "SELECT id FROM `{$p}pedidos` WHERE id = ? LIMIT 1", [$id]);
        } else {
            $plural = $tipo === 'os' ? 'os' : 'vendas';
            $existe = maposApiRequest($db, $cfg, $ctxFull, 'GET', "{$plural}/{$id}")['ok'];
        }
        if ($existe) {
            $saida[$chave] = [
                'destino_id' => $id, 'tipo' => $tipo, 'importado_em' => null,
                'identico' => true,
                'motivo' => 'Objeto idêntico já existente: este pacote saiu desta '
                    . 'própria base e o registro original nº ' . $id . ' continua aqui.',
            ];
        }
    }
    return $saida;
}

/**
 * Coleta um registro completo para o pacote .edg (OS/venda pela
 * APIv2 via Painel; pedido pelas tabelas app_pedidos* do módulo
 * Pedidos, também só pelo Painel). Devolve dados unitários + avisos
 * + conteúdo dos anexos (caminhos já prefixados p/ o lote).
 * Lança RuntimeException quando o registro não existe/não lê.
 */
function transferirColetarRegistro(LocalDbAdapter $db, array $cfg, array $ctxFull,
                                   mysqli|PmBaseDb $conn, string $p, array $config,
                                   string $tipo, int $registroId,
                                   string $prefixoAnexo = ''): array {
    $avisos = [];
    if ($tipo === 'pedido') {
        ensurePedidosBancadaSchema($conn, $p);
        $pedido = equipDbOne($conn, "SELECT * FROM `{$p}pedidos` WHERE id = ? LIMIT 1",
                             [$registroId]);
        if (!$pedido) {
            throw new RuntimeException('Pedido nº ' . $registroId . ' não encontrado nesta base.');
        }
        $pedido = pedidosRowWithItems($conn, $p, $pedido);
        $trocas = [];
        if (pdvTabelaExiste($conn, "{$p}pedidos_trocas")) {
            foreach (equipDbAll($conn, "SELECT * FROM `{$p}pedidos_trocas`
                         WHERE pedido_id = ? ORDER BY id", [$registroId]) as $troca) {
                $troca['valor_credito_centavos'] = pdvDecimalCentavos($troca['valor_credito'] ?? 0);
                $troca['valor_pago_origem_centavos'] = pdvDecimalCentavos($troca['valor_pago_origem'] ?? 0);
                $trocas[] = $troca;
            }
        }
        $pedido['trocas'] = $trocas;
        $cliente = null;
        $clienteId = (int)($pedido['clientes_id'] ?? 0);
        if ($clienteId) {
            $resCliente = maposApiRequest($db, $cfg, $ctxFull, 'GET', "clientes/{$clienteId}");
            if ($resCliente['ok']) {
                $cliente = transferirApiData($resCliente);
            } else {
                $avisos[] = 'Cadastro do cliente do pedido não lido (HTTP '
                    . $resCliente['status'] . '); pacote sem cliente.';
            }
        }
        // Itens de produto com cadastro de origem (EAN) p/ o de/para;
        // itens de serviço/troca vão crus em registro.itens.
        $produtos = [];
        foreach ((array)$pedido['itens'] as $item) {
            if ((string)($item['categoria_item'] ?? 'produto') !== 'produto'
                || empty($item['produtos_id'])) {
                continue;
            }
            $cadastro = [];
            $resProd = maposApiRequest($db, $cfg, $ctxFull, 'GET',
                                       'produtos/' . (int)$item['produtos_id']);
            if ($resProd['ok']) $cadastro = transferirApiData($resProd);
            $produtos[] = [
                'produto_id_origem' => (int)$item['produtos_id'],
                'item_id_origem' => (int)$item['id'],
                'descricao' => (string)($cadastro['descricao'] ?? $item['descricao'] ?? ''),
                'codigo_barras' => $cadastro['codigo_barras'] ?? null,
                'unidade' => $cadastro['unidade'] ?? 'UN',
                'preco_compra_centavos' => pdvDecimalCentavos($cadastro['preco_compra'] ?? $item['preco_custo'] ?? 0),
                'preco_venda_centavos' => pdvDecimalCentavos($cadastro['preco_venda'] ?? $item['preco_unitario'] ?? 0),
                'quantidade' => $item['quantidade'] ?? 1,
                'preco_centavos' => pdvDecimalCentavos($item['preco_unitario'] ?? 0),
                'desconto' => null,
                'subtotal_centavos' => pdvDecimalCentavos($item['subtotal'] ?? 0),
            ];
        }
        $dados = [
            'tipo' => 'pedido',
            'registro' => $pedido,
            'cliente' => $cliente,
            'produtos' => $produtos,
            'servicos' => [],
            'totais' => [
                'produtos_centavos' => pdvDecimalCentavos($pedido['valor_bruto'] ?? 0),
                'servicos_centavos' => 0,
                'bruto_centavos' => pdvDecimalCentavos($pedido['valor_bruto'] ?? 0),
                'desconto_centavos' => pdvDecimalCentavos($pedido['valor_abatido'] ?? 0),
                'total_centavos' => pdvDecimalCentavos($pedido['valor_liquido'] ?? 0),
                'desconto_geral' => null,
                'desconto_itens_centavos' => 0,
            ],
            'equipamentos' => [],
            'financeiro' => null,
            'anexos' => [],
        ];
        return ['dados' => $dados, 'avisos' => $avisos, 'anexos_conteudo' => []];
    }

    $plural = $tipo === 'os' ? 'os' : 'vendas';
    $res = maposApiRequest($db, $cfg, $ctxFull, 'GET', "{$plural}/{$registroId}");
    if (!$res['ok']) {
        throw new RuntimeException(transferirRotuloTipo($tipo) . ' nº ' . $registroId
            . ' não encontrada para exportar (HTTP ' . $res['status'] . ')'
            . transferirErroApiDetalhe($res) . '.');
    }
    $registro = transferirApiData($res);
    $clienteId = (int)($registro['cliente']['id'] ?? 0);
    $cliente = (array)($registro['cliente'] ?? []);
    if ($clienteId) {
        $resCliente = maposApiRequest($db, $cfg, $ctxFull, 'GET', "clientes/{$clienteId}");
        if ($resCliente['ok']) $cliente = transferirApiData($resCliente);
        else $avisos[] = 'Cadastro completo do cliente não lido (HTTP ' . $resCliente['status']
            . '); pacote leva só nome/documento/contato do registro.';
    }
    $produtos = [];
    foreach ((array)($registro['produtos'] ?? []) as $item) {
        $cadastro = [];
        $produtoId = (int)($item['produto_id'] ?? 0);
        if ($produtoId) {
            $resProd = maposApiRequest($db, $cfg, $ctxFull, 'GET', "produtos/{$produtoId}");
            if ($resProd['ok']) $cadastro = transferirApiData($resProd);
        }
        $produtos[] = [
            'produto_id_origem' => $produtoId,
            'descricao' => (string)($cadastro['descricao'] ?? $item['descricao'] ?? ''),
            'codigo_barras' => $cadastro['codigo_barras'] ?? null,
            'unidade' => $cadastro['unidade'] ?? $item['unidade'] ?? 'UN',
            'preco_compra_centavos' => pdvDecimalCentavos($cadastro['preco_compra'] ?? $item['preco'] ?? 0),
            'preco_venda_centavos' => pdvDecimalCentavos($cadastro['preco_venda'] ?? $item['preco'] ?? 0),
            'quantidade' => $item['quantidade'] ?? 1,
            'preco_centavos' => pdvDecimalCentavos($item['preco'] ?? 0),
            'desconto' => $item['desconto'] ?? null,
            'subtotal_centavos' => pdvDecimalCentavos($item['subtotal'] ?? 0),
        ];
    }
    $servicos = [];
    foreach ((array)($registro['servicos'] ?? []) as $item) {
        $cadastro = [];
        $servicoId = (int)($item['servico_id'] ?? 0);
        if ($servicoId) {
            $resServ = maposApiRequest($db, $cfg, $ctxFull, 'GET', "servicos/{$servicoId}");
            if ($resServ['ok']) $cadastro = transferirApiData($resServ);
        }
        $servicos[] = [
            'servico_id_origem' => $servicoId,
            'nome' => (string)($cadastro['nome'] ?? $item['nome'] ?? ''),
            'descricao' => $cadastro['descricao'] ?? null,
            'preco_cadastro_centavos' => pdvDecimalCentavos($cadastro['preco'] ?? $item['preco'] ?? 0),
            'quantidade' => $item['quantidade'] ?? 1,
            'preco_centavos' => pdvDecimalCentavos($item['preco'] ?? 0),
            'desconto' => $item['desconto'] ?? null,
            'subtotal_centavos' => pdvDecimalCentavos($item['subtotal'] ?? 0),
        ];
    }
    $financeiro = null;
    $lancamentoId = (int)($registro['lancamento_id'] ?? 0);
    if ($lancamentoId) {
        $resLanc = maposApiRequest($db, $cfg, $ctxFull, 'GET', "lancamentos/{$lancamentoId}");
        if ($resLanc['ok']) {
            $lanc = transferirApiData($resLanc);
            $financeiro = [
                'id' => (int)($lanc['id'] ?? $lancamentoId),
                'tipo' => (string)($lanc['tipo'] ?? 'receita'),
                'descricao' => (string)($lanc['descricao'] ?? ''),
                'cliente_fornecedor' => $lanc['cliente_fornecedor'] ?? null,
                'valor_centavos' => pdvDecimalCentavos($lanc['valor'] ?? 0),
                'desconto_centavos' => pdvDecimalCentavos($lanc['desconto'] ?? 0),
                'valor_liquido_centavos' => pdvDecimalCentavos($lanc['valor_liquido'] ?? $lanc['valor'] ?? 0),
                'data_vencimento' => $lanc['data_vencimento'] ?? null,
                'data_pagamento' => $lanc['data_pagamento'] ?? null,
                'pago' => !empty($lanc['pago']),
                'situacao' => (string)($lanc['situacao'] ?? ''),
                'forma_pagamento' => $lanc['forma_pagamento'] ?? null,
                'observacoes' => (string)($lanc['observacoes'] ?? ''),
            ];
        } else {
            $avisos[] = 'Lançamento financeiro nº ' . $lancamentoId . ' não lido pela APIv2 (HTTP '
                . $resLanc['status'] . '); pacote sem financeiro.';
        }
    }
    $equipamentos = transferirEquipamentosDoRegistro($conn, $p, $tipo, $registroId);
    $anexosMeta = [];
    $anexosConteudo = [];
    if ($tipo === 'os') {
        foreach ((array)($registro['anexos'] ?? []) as $anexo) {
            $anexoId = (int)($anexo['id'] ?? 0);
            $nomeOriginal = (string)($anexo['nome'] ?? ('anexo-' . $anexoId));
            $nomeSeguro = preg_replace('/[^A-Za-z0-9._-]+/', '-', $nomeOriginal) ?: 'anexo';
            $caminho = 'anexos/' . $prefixoAnexo
                . str_pad((string)(count($anexosMeta) + 1), 3, '0', STR_PAD_LEFT)
                . '-' . mb_substr($nomeSeguro, 0, 120);
            $meta = ['id_origem' => $anexoId, 'nome' => $nomeOriginal,
                     'imagem' => !empty($anexo['imagem']), 'caminho' => $caminho,
                     'conteudo_incluido' => false, 'tamanho' => 0, 'sha256' => null];
            if ($config['importar_anexos'] && $anexoId) {
                $download = transferirBaixarAnexo($db, $cfg, $ctxFull, $registroId, $anexoId);
                if ($download['ok']) {
                    $meta['conteudo_incluido'] = true;
                    $meta['tamanho'] = strlen($download['conteudo']);
                    $meta['sha256'] = hash('sha256', $download['conteudo']);
                    $anexosConteudo[$caminho] = $download['conteudo'];
                } else {
                    $avisos[] = 'Anexo "' . $nomeOriginal . '" não baixado da base (' . $download['erro']
                        . '); pacote leva só o registro dele no histórico.';
                }
            } elseif (!$config['importar_anexos']) {
                $avisos[] = 'Anexos desligados na configuração do módulo: "' . $nomeOriginal
                    . '" vai só registrado no histórico, sem o arquivo.';
            }
            $anexosMeta[] = $meta;
        }
    }
    $totaisApi = (array)($registro['totais'] ?? []);
    $dados = [
        'tipo' => $tipo,
        'registro' => $registro,
        'cliente' => $cliente,
        'produtos' => $produtos,
        'servicos' => $servicos,
        'totais' => [
            'produtos_centavos' => pdvDecimalCentavos($totaisApi['produtos'] ?? 0),
            'servicos_centavos' => pdvDecimalCentavos($totaisApi['servicos'] ?? 0),
            'bruto_centavos' => pdvDecimalCentavos($totaisApi['bruto'] ?? 0),
            'desconto_centavos' => pdvDecimalCentavos($totaisApi['desconto'] ?? 0),
            'total_centavos' => pdvDecimalCentavos($totaisApi['total'] ?? 0),
            'desconto_geral' => $totaisApi['desconto_geral'] ?? null,
            'desconto_itens_centavos' => pdvDecimalCentavos($totaisApi['desconto_itens'] ?? 0),
        ],
        'equipamentos' => $equipamentos,
        'financeiro' => $financeiro,
        'anexos' => $anexosMeta,
    ];
    return ['dados' => $dados, 'avisos' => $avisos, 'anexos_conteudo' => $anexosConteudo];
}

/** Resumo de um registro coletado (manifesto/prévia/histórico). */
function transferirResumoRegistro(array $dados): array {
    $reg = (array)($dados['registro'] ?? []);
    return [
        'tipo' => (string)($dados['tipo'] ?? ''),
        'id_origem' => (int)($reg['id'] ?? 0),
        'codigo' => $reg['codigo'] ?? null,
        'cliente_nome' => (string)($dados['cliente']['nome'] ?? ''),
        'status' => (string)($reg['status'] ?? ''),
        'total_centavos' => (int)($dados['totais']['total_centavos'] ?? 0),
        'itens_produtos' => count((array)($dados['produtos'] ?? [])),
        'itens_servicos' => count((array)($dados['servicos'] ?? [])),
        'equipamentos' => count((array)($dados['equipamentos'] ?? [])),
        'anexos' => count((array)($dados['anexos'] ?? [])),
        'tem_financeiro' => !empty($dados['financeiro']),
    ];
}

/**
 * Módulos que o destino precisa ter ativos p/ importar estes
 * registros: sempre Importar/Exportar; Equipamentos se houver
 * equipamento vinculado; Pedidos se houver pedido no pacote.
 */
function transferirModulosNecessarios(array $registros): array {
    $necessarios = [[
        'slug' => 'mapos-importar-exportar',
        'nome' => 'Importar / Exportar',
        'versao_minima' => '1.0.0',
        'motivo' => 'ler e importar pacotes .edg',
    ]];
    $equipamentos = 0;
    $pedidos = 0;
    foreach ($registros as $dados) {
        $equipamentos += count((array)($dados['equipamentos'] ?? []));
        if (($dados['tipo'] ?? '') === 'pedido') $pedidos++;
    }
    if ($equipamentos) {
        $necessarios[] = [
            'slug' => 'mapos-equipamentos',
            'nome' => 'Equipamentos',
            'versao_minima' => '1.0.0',
            'motivo' => 'o pacote tem ' . $equipamentos . ' equipamento(s) vinculado(s)',
        ];
    }
    if ($pedidos) {
        $necessarios[] = [
            'slug' => 'mapos-pedidos-trocas',
            'nome' => 'Pedidos / Trocas',
            'versao_minima' => '2.2.0',
            'motivo' => 'o pacote tem ' . $pedidos . ' pedido(s) (tabelas app_pedidos*)',
        ];
    }
    return $necessarios;
}

/**
 * Desfaz cadastros criados NESTE registro que nenhum registro já
 * importado do lote usa (melhor esforço; nunca apaga pré-existente
 * nem cadastro compartilhado em uso).
 */
function transferirDesfazerCadastros(array $ctx, array &$compartilhado,
                                     array $criadosNeste): void {
    $db = $ctx['db']; $cfg = $ctx['cfg']; $ctxFull = $ctx['ctxFull'];
    $conn = $ctx['conn']; $p = $ctx['p'];
    foreach (['cliente' => 'clientes', 'produto' => 'produtos',
              'servico' => 'servicos'] as $grupo => $recurso) {
        foreach ((array)($criadosNeste[$grupo] ?? []) as $id => $chave) {
            if ((int)($compartilhado['usos'][$grupo][$id] ?? 0) > 0) continue;
            maposApiRequest($db, $cfg, $ctxFull, 'DELETE', "{$recurso}/{$id}");
            if (($compartilhado[$grupo][$chave] ?? null) === $id) {
                unset($compartilhado[$grupo][$chave]);
            }
        }
    }
    foreach ((array)($criadosNeste['equipamento'] ?? []) as $id => $chave) {
        if ((int)($compartilhado['usos']['equipamento'][$id] ?? 0) > 0) continue;
        try {
            equipDbExec($conn, "DELETE FROM `{$p}equipamentos_vinculos` WHERE equipamento_id = ?", [$id]);
            equipDbExec($conn, "DELETE FROM `{$p}equipamentos_historico` WHERE equipamento_id = ?", [$id]);
            equipDbExec($conn, "DELETE FROM `{$p}equipamentos_ext` WHERE equipamento_id = ?", [$id]);
            $eq = equipColunas($conn, 'equipamentos');
            if (isset($eq['idequipamentos'])) {
                equipDbExec($conn, 'DELETE FROM `equipamentos` WHERE `' . $eq['idequipamentos'] . '` = ?', [$id]);
            }
        } catch (Throwable $e) { /* melhor esforço */ }
        if (($compartilhado['equipamento'][$chave] ?? null) === $id) {
            unset($compartilhado['equipamento'][$chave]);
        }
    }
}

/** Marca cadastros usados por um registro importado com sucesso. */
function transferirMarcarUsos(array &$compartilhado, array $usados): void {
    foreach ($usados as $grupo => $ids) {
        foreach ((array)$ids as $id) {
            if ($id) {
                $compartilhado['usos'][$grupo][$id] =
                    (int)($compartilhado['usos'][$grupo][$id] ?? 0) + 1;
            }
        }
    }
}

/**
 * Resolve o cliente de destino (cache do lote por chave do de/para
 * consolidado): vincular existente ou incluir novo uma única vez.
 */
function transferirResolverCliente(array $ctx, array $cliente, ?array $decisao,
                                   array &$compartilhado, array &$criadosNeste,
                                   array &$avisos): ?int {
    if (trim((string)($cliente['nome'] ?? '')) === '') return null;
    $chave = transferirChaveCliente($cliente);
    if (!empty($compartilhado['cliente'][$chave])) {
        return (int)$compartilhado['cliente'][$chave];
    }
    $db = $ctx['db']; $cfg = $ctx['cfg']; $ctxFull = $ctx['ctxFull'];
    if (($decisao['acao'] ?? '') === 'vincular' && !empty($decisao['id'])) {
        $res = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'clientes/' . (int)$decisao['id']);
        if (!$res['ok']) {
            throw new RuntimeException('Cliente escolhido no de/para não existe nesta base (#'
                . (int)$decisao['id'] . ').');
        }
        return $compartilhado['cliente'][$chave] = (int)$decisao['id'];
    }
    $corpoCliente = ['nome' => mb_substr((string)$cliente['nome'], 0, 255)];
    foreach (['documento', 'contato', 'email', 'telefone', 'celular'] as $campo) {
        if (!empty($cliente[$campo])) {
            $corpoCliente[$campo] = mb_substr((string)$cliente[$campo], 0, 100);
        }
    }
    if (isset($cliente['fornecedor'])) {
        $corpoCliente['fornecedor'] = !empty($cliente['fornecedor']);
    }
    $endereco = array_filter((array)($cliente['endereco'] ?? []),
        fn($v) => $v !== null && trim((string)$v) !== '');
    if ($endereco) $corpoCliente['endereco'] = $endereco;
    $res = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'clientes', $corpoCliente);
    if (!$res['ok'] && !empty($corpoCliente['documento'])) {
        unset($corpoCliente['documento']);
        $res = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'clientes', $corpoCliente);
        if ($res['ok']) $avisos[] = 'Cliente cadastrado sem o documento (inválido ou já usado nesta base); documento original está no histórico.';
    }
    if (!$res['ok'] && !empty($corpoCliente['email'])) {
        unset($corpoCliente['email']);
        $res = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'clientes', $corpoCliente);
        if ($res['ok']) $avisos[] = 'Cliente cadastrado sem o e-mail (já usado nesta base); e-mail original está no histórico.';
    }
    if (!$res['ok']) {
        throw new RuntimeException('Falha ao cadastrar o cliente no destino (HTTP '
            . $res['status'] . ')' . transferirErroApiDetalhe($res) . '.');
    }
    $id = (int)(transferirApiData($res)['id'] ?? 0);
    if (!$id) throw new RuntimeException('Cliente de destino não resolvido.');
    $compartilhado['cliente'][$chave] = $id;
    $criadosNeste['cliente'][$id] = $chave;
    return $id;
}

/** Resolve produto de destino (cache do lote; estoque = soma do lote). */
function transferirResolverProduto(array $ctx, array $item, ?array $decisao,
                                   array &$compartilhado, array &$criadosNeste,
                                   array &$avisos): int {
    $chave = transferirChaveProduto($item);
    if (!empty($compartilhado['produto'][$chave])) {
        return (int)$compartilhado['produto'][$chave];
    }
    $db = $ctx['db']; $cfg = $ctx['cfg']; $ctxFull = $ctx['ctxFull'];
    if (($decisao['acao'] ?? '') === 'vincular' && !empty($decisao['id'])) {
        $res = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'produtos/' . (int)$decisao['id']);
        if (!$res['ok']) {
            throw new RuntimeException('Produto escolhido no de/para não existe nesta base (#'
                . (int)$decisao['id'] . ').');
        }
        return $compartilhado['produto'][$chave] = (int)$decisao['id'];
    }
    $estoque = (int)($ctx['estoque_por_chave'][$chave] ?? 0);
    if ($estoque <= 0) $estoque = max(1, (int)ceil((float)($item['quantidade'] ?? 1)));
    $corpo = [
        'descricao' => mb_substr((string)($item['descricao'] ?? 'Produto importado'), 0, 80),
        'unidade' => mb_substr((string)($item['unidade'] ?? 'UN') ?: 'UN', 0, 10),
        'preco_compra' => pdvCentavosDecimal((int)($item['preco_compra_centavos'] ?? $item['preco_centavos'] ?? 0)),
        'preco_venda' => pdvCentavosDecimal((int)($item['preco_venda_centavos'] ?? $item['preco_centavos'] ?? 0)),
        // Estoque inicial = quantidade total do item no pacote: chegou
        // junto com o(s) registro(s); saldo final zero após lançar.
        'estoque' => $estoque,
    ];
    if (!empty($item['codigo_barras'])) {
        $corpo['codigo_barras'] = mb_substr((string)$item['codigo_barras'], 0, 70);
    }
    $res = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'produtos', $corpo);
    if (!$res['ok'] && isset($corpo['codigo_barras'])) {
        unset($corpo['codigo_barras']);
        $res = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'produtos', $corpo);
        if ($res['ok']) $avisos[] = 'Produto "' . $corpo['descricao'] . '" cadastrado sem o código de barras (já usado nesta base).';
    }
    if (!$res['ok']) {
        throw new RuntimeException('Falha ao cadastrar produto "' . $corpo['descricao']
            . '" (HTTP ' . $res['status'] . ')' . transferirErroApiDetalhe($res) . '.');
    }
    $id = (int)(transferirApiData($res)['id'] ?? 0);
    if (!$id) throw new RuntimeException('Produto de destino não resolvido.');
    $compartilhado['produto'][$chave] = $id;
    $criadosNeste['produto'][$id] = $chave;
    return $id;
}

/** Resolve serviço de destino (cache do lote). */
function transferirResolverServico(array $ctx, array $item, ?array $decisao,
                                   array &$compartilhado, array &$criadosNeste): int {
    $chave = transferirChaveServico($item);
    if (!empty($compartilhado['servico'][$chave])) {
        return (int)$compartilhado['servico'][$chave];
    }
    $db = $ctx['db']; $cfg = $ctx['cfg']; $ctxFull = $ctx['ctxFull'];
    if (($decisao['acao'] ?? '') === 'vincular' && !empty($decisao['id'])) {
        $res = maposApiRequest($db, $cfg, $ctxFull, 'GET', 'servicos/' . (int)$decisao['id']);
        if (!$res['ok']) {
            throw new RuntimeException('Serviço escolhido no de/para não existe nesta base (#'
                . (int)$decisao['id'] . ').');
        }
        return $compartilhado['servico'][$chave] = (int)$decisao['id'];
    }
    $corpo = [
        'nome' => mb_substr((string)($item['nome'] ?? 'Serviço importado'), 0, 45),
        'preco' => pdvCentavosDecimal((int)($item['preco_cadastro_centavos'] ?? $item['preco_centavos'] ?? 0)),
    ];
    if (!empty($item['descricao'])) {
        $corpo['descricao'] = mb_substr((string)$item['descricao'], 0, 45);
    }
    $res = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'servicos', $corpo);
    if (!$res['ok']) {
        throw new RuntimeException('Falha ao cadastrar serviço "' . $corpo['nome']
            . '" (HTTP ' . $res['status'] . ')' . transferirErroApiDetalhe($res) . '.');
    }
    $id = (int)(transferirApiData($res)['id'] ?? 0);
    if (!$id) throw new RuntimeException('Serviço de destino não resolvido.');
    $compartilhado['servico'][$chave] = $id;
    $criadosNeste['servico'][$id] = $chave;
    return $id;
}

/**
 * Importa UM registro do pacote (OS/venda/pedido) com número novo e
 * histórico. Lança RuntimeException em falha (desfazendo o registro
 * e os cadastros criados só para ele); avisos não fatais voltam no
 * resultado. $compartilhado é o cache de cadastros do lote.
 */
function transferirImportarRegistro(array $ctx, array $manifesto, array $dados,
                                    array $decisoes, array &$compartilhado): array {
    $tipo = (string)($dados['tipo'] ?? '');
    if ($tipo === 'pedido') {
        return transferirImportarPedido($ctx, $manifesto, $dados, $decisoes, $compartilhado);
    }
    $db = $ctx['db']; $cfg = $ctx['cfg']; $ctxFull = $ctx['ctxFull'];
    $conn = $ctx['conn']; $p = $ctx['p']; $config = $ctx['config'];
    $uuid = (string)$ctx['uuid']; $usuarioId = (int)$ctx['usuario_id'];
    $avisos = [];
    $criadosNeste = ['cliente' => [], 'produto' => [], 'servico' => [],
                     'equipamento' => []];
    $registroId = null;
    $plural = $tipo === 'os' ? 'os' : 'vendas';
    try {
        $clienteDestinoId = transferirResolverCliente($ctx, (array)($dados['cliente'] ?? []),
            $decisoes['cliente'] ?? null, $compartilhado, $criadosNeste, $avisos);
        if (!$clienteDestinoId) throw new RuntimeException('Cliente de destino não resolvido.');

        $produtoDestino = [];
        foreach (array_values((array)($dados['produtos'] ?? [])) as $indice => $item) {
            $produtoDestino[$indice] = transferirResolverProduto($ctx, (array)$item,
                $decisoes['produtos'][$indice] ?? null, $compartilhado, $criadosNeste, $avisos);
        }
        $servicoDestino = [];
        foreach (array_values((array)($dados['servicos'] ?? [])) as $indice => $item) {
            $servicoDestino[$indice] = transferirResolverServico($ctx, (array)$item,
                $decisoes['servicos'][$indice] ?? null, $compartilhado, $criadosNeste);
        }

        $reg = (array)$dados['registro'];
        $historico = transferirHistoricoTexto($manifesto, $dados);
        $obsOriginal = trim((string)($reg['observacoes'] ?? ''));
        $observacoes = mb_substr($historico
            . ($obsOriginal !== '' ? "\n\nObservações originais:\n" . $obsOriginal : ''), 0, 19500);
        $statusOriginal = (string)($reg['status'] ?? '');
        $etapaOriginal = (string)($reg['etapa'] ?? '');
        $querOriginal = $config['status_importado'] === 'original';
        if ($tipo === 'os') {
            $dataInicial = equipDataValida($reg['data_inicial'] ?? null) ?: date('Y-m-d');
            $dataFinal = equipDataValida($reg['data_final'] ?? null)
                ?: date('Y-m-d', strtotime($dataInicial . ' +7 days'));
            if ($dataFinal < $dataInicial) {
                $dataFinal = date('Y-m-d', strtotime($dataInicial . ' +7 days'));
            }
            $corpo = [
                'cliente_id' => $clienteDestinoId,
                'data_inicial' => $dataInicial,
                'data_final' => $dataFinal,
                'descricao_produto' => mb_substr((string)($reg['descricao_produto'] ?? ''), 0, 19500),
                'defeito' => mb_substr((string)($reg['defeito'] ?? ''), 0, 19500),
                'observacoes' => $observacoes,
                'laudo_tecnico' => mb_substr((string)($reg['laudo_tecnico'] ?? ''), 0, 19500),
            ];
            if (isset($reg['garantia_dias']) && $reg['garantia_dias'] !== null) {
                $corpo['garantia_dias'] = max(0, min(9999, (int)$reg['garantia_dias']));
            }
            $tecnicoNome = trim((string)($reg['tecnico']['nome'] ?? ''));
            if ($tecnicoNome !== '') {
                $candidatos = array_values(array_filter(
                    transferirBuscarApi($db, $cfg, $ctxFull, 'usuarios', $tecnicoNome, 8),
                    fn($u) => transferirNormalizarTexto($u['nome'] ?? '') === transferirNormalizarTexto($tecnicoNome)));
                if (count($candidatos) === 1) $corpo['tecnico_id'] = (int)$candidatos[0]['id'];
            }
            if ($querOriginal && $statusOriginal !== ''
                && !in_array($etapaOriginal, ['faturada', 'cancelada'], true)) {
                $corpo['status'] = $statusOriginal;
            }
            $res = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'os', $corpo);
            if (!$res['ok'] && isset($corpo['status'])) {
                unset($corpo['status']);
                $res = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'os', $corpo);
                if ($res['ok']) $avisos[] = 'Status original "' . $statusOriginal . '" não existe/está inativo nesta base; OS importada no status inicial.';
            }
            if (!$res['ok']) throw new RuntimeException('Falha ao criar a OS no destino (HTTP ' . $res['status'] . ')' . transferirErroApiDetalhe($res) . '.');
            $registroId = (int)(transferirApiData($res)['id'] ?? 0);
        } else {
            $corpo = [
                'cliente_id' => $clienteDestinoId,
                'data_venda' => equipDataValida($reg['data_venda'] ?? null) ?: date('Y-m-d'),
                'observacoes' => $observacoes,
                'observacoes_cliente' => mb_substr((string)($reg['observacoes_cliente'] ?? ''), 0, 19500),
            ];
            if (isset($reg['garantia_dias']) && $reg['garantia_dias'] !== null) {
                $corpo['garantia_dias'] = max(0, min(9999, (int)$reg['garantia_dias']));
            }
            $vendedorNome = trim((string)($reg['vendedor']['nome'] ?? ''));
            if ($vendedorNome !== '') {
                $candidatos = array_values(array_filter(
                    transferirBuscarApi($db, $cfg, $ctxFull, 'usuarios', $vendedorNome, 8),
                    fn($u) => transferirNormalizarTexto($u['nome'] ?? '') === transferirNormalizarTexto($vendedorNome)));
                if (count($candidatos) === 1) $corpo['vendedor_id'] = (int)$candidatos[0]['id'];
            }
            $corpo['status'] = 'Aberto';
            if ($querOriginal && $statusOriginal !== ''
                && !in_array($statusOriginal, ['Faturado', 'Cancelado'], true)) {
                $corpo['status'] = $statusOriginal;
            } elseif ($querOriginal && $statusOriginal === 'Faturado') {
                $corpo['status'] = 'Finalizado';
            }
            $res = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'vendas', $corpo);
            if (!$res['ok'] && $corpo['status'] !== 'Aberto') {
                $corpo['status'] = 'Aberto';
                $res = maposApiRequest($db, $cfg, $ctxFull, 'POST', 'vendas', $corpo);
                if ($res['ok']) $avisos[] = 'Status original "' . $statusOriginal . '" não aceito nesta base; venda importada como Aberto.';
            }
            if (!$res['ok']) throw new RuntimeException('Falha ao criar a venda no destino (HTTP ' . $res['status'] . ')' . transferirErroApiDetalhe($res) . '.');
            $registroId = (int)(transferirApiData($res)['id'] ?? 0);
        }
        if (!$registroId) throw new RuntimeException('Registro criado sem número no destino.');

        foreach (array_values((array)($dados['produtos'] ?? [])) as $indice => $item) {
            $corpoItem = [
                'produto_id' => $produtoDestino[$indice],
                'quantidade' => max(1, (int)round((float)($item['quantidade'] ?? 1))),
                'preco' => pdvCentavosDecimal((int)($item['preco_centavos'] ?? 0)),
            ];
            if (!empty($item['desconto']['tipo']) && isset($item['desconto']['valor'])) {
                $corpoItem['desconto'] = ['tipo' => (string)$item['desconto']['tipo'],
                                          'valor' => (string)$item['desconto']['valor']];
            }
            $res = maposApiRequest($db, $cfg, $ctxFull, 'POST',
                "{$plural}/{$registroId}/produtos", $corpoItem);
            if (!$res['ok']) {
                throw new RuntimeException('Falha ao lançar produto "' . (string)($item['descricao'] ?? '')
                    . '" no registro importado (HTTP ' . $res['status'] . ')' . transferirErroApiDetalhe($res) . '.');
            }
        }
        if ($tipo === 'os') {
            foreach (array_values((array)($dados['servicos'] ?? [])) as $indice => $item) {
                $corpoItem = [
                    'servico_id' => $servicoDestino[$indice],
                    'quantidade' => max(0.01, (float)($item['quantidade'] ?? 1)),
                    'preco' => pdvCentavosDecimal((int)($item['preco_centavos'] ?? 0)),
                ];
                if (!empty($item['desconto']['tipo']) && isset($item['desconto']['valor'])) {
                    $corpoItem['desconto'] = ['tipo' => (string)$item['desconto']['tipo'],
                                              'valor' => (string)$item['desconto']['valor']];
                }
                $res = maposApiRequest($db, $cfg, $ctxFull, 'POST',
                    "os/{$registroId}/servicos", $corpoItem);
                if (!$res['ok']) {
                    throw new RuntimeException('Falha ao lançar serviço "' . (string)($item['nome'] ?? '')
                        . '" na OS importada (HTTP ' . $res['status'] . ')' . transferirErroApiDetalhe($res) . '.');
                }
            }
        }
        $descontoGeral = $dados['totais']['desconto_geral'] ?? null;
        if (is_array($descontoGeral) && !empty($descontoGeral['tipo'])
            && (float)($descontoGeral['valor'] ?? 0) > 0) {
            $res = maposApiRequest($db, $cfg, $ctxFull, 'PUT',
                "{$plural}/{$registroId}/desconto",
                ['tipo' => (string)$descontoGeral['tipo'],
                 'valor' => (string)$descontoGeral['valor']]);
            if (!$res['ok']) $avisos[] = 'Desconto geral original não aplicado (HTTP ' . $res['status'] . '); confira os valores.';
        }

        if ($tipo === 'os') {
            foreach ((array)($reg['anotacoes'] ?? []) as $anotacao) {
                $texto = '[Origem ' . (string)($anotacao['data_hora'] ?? '') . '] '
                    . (string)($anotacao['texto'] ?? '');
                foreach (mb_str_split($texto, 240) as $pedaco) {
                    $res = maposApiRequest($db, $cfg, $ctxFull, 'POST',
                        "os/{$registroId}/anotacoes", ['texto' => $pedaco]);
                    if (!$res['ok']) {
                        $avisos[] = 'Uma anotação original não foi regravada (HTTP ' . $res['status']
                            . '); ela está completa nas observações.';
                        break;
                    }
                }
            }
            $resumoAnotacao = 'Importado via Painel (.edg): OS original nº '
                . (int)($reg['id'] ?? 0) . ' de "'
                . (string)($manifesto['origem']['instalacao_nome'] ?? 'origem')
                . '". Histórico completo nas observações.';
            maposApiRequest($db, $cfg, $ctxFull, 'POST', "os/{$registroId}/anotacoes",
                ['texto' => mb_substr($resumoAnotacao, 0, 240)]);
        }

        if ($tipo === 'os' && $config['importar_anexos']) {
            foreach ((array)($dados['anexos'] ?? []) as $anexo) {
                $caminho = (string)($anexo['caminho'] ?? '');
                $conteudo = $ctx['conteudos'][$caminho] ?? null;
                if (empty($anexo['conteudo_incluido']) || $conteudo === null) {
                    if (!empty($anexo['nome'])) {
                        $avisos[] = 'Anexo "' . $anexo['nome'] . '" sem arquivo no pacote; ficou só no histórico.';
                    }
                    continue;
                }
                $tmpAnexo = tempnam(sys_get_temp_dir(), 'pm-edg-anexo-');
                if ($tmpAnexo === false || file_put_contents($tmpAnexo, $conteudo) === false) {
                    $avisos[] = 'Anexo "' . (string)($anexo['nome'] ?? '') . '" não gravado temporariamente no Painel.';
                    continue;
                }
                $res = maposApiUploadAnexoOs($db, $cfg, $ctxFull, $registroId,
                    $tmpAnexo, (string)($anexo['nome'] ?? 'anexo'));
                @unlink($tmpAnexo);
                if (!$res['ok']) {
                    $avisos[] = 'Anexo "' . (string)($anexo['nome'] ?? '') . '" recusado pela base (HTTP '
                        . $res['status'] . '); confira tipo/tamanho permitidos.';
                }
            }
        } elseif ($tipo === 'os' && !empty($dados['anexos'])) {
            $avisos[] = 'Anexos do pacote não importados (desligado na configuração do módulo).';
        }

        $equipamentosDestino = [];
        if (!empty($dados['equipamentos'])) {
            ensureEquipamentosSchema($conn, $p);
            foreach (array_values((array)$dados['equipamentos']) as $indice => $equip) {
                $equip = (array)$equip;
                $chave = transferirChaveEquipamento($equip);
                $dec = $decisoes['equipamentos'][$indice] ?? ['acao' => 'incluir', 'id' => null];
                $equipId = null;
                if (!empty($compartilhado['equipamento'][$chave])
                    && equipBuscar($conn, $p, (int)$compartilhado['equipamento'][$chave])) {
                    $equipId = (int)$compartilhado['equipamento'][$chave];
                } elseif (($dec['acao'] ?? '') === 'vincular' && !empty($dec['id'])
                    && equipBuscar($conn, $p, (int)$dec['id'])) {
                    $equipId = (int)$dec['id'];
                    $compartilhado['equipamento'][$chave] = $equipId;
                } else {
                    if (($dec['acao'] ?? '') === 'vincular' && !empty($dec['id'])) {
                        $avisos[] = 'Equipamento escolhido no de/para (#' . (int)$dec['id']
                            . ') não encontrado; cadastrado novo a partir do pacote.';
                    }
                    $proprietario = ($equip['proprietario_tipo'] ?? '') === 'empresa'
                        ? 'empresa' : 'cliente';
                    $conn->query('START TRANSACTION');
                    try {
                        $equipId = equipGravarNativo($conn, null, [
                            'equipamento' => mb_substr((string)($equip['equipamento'] ?? 'Equipamento importado'), 0, 150),
                            'num_serie' => $equip['num_serie'] ?? null,
                            'modelo' => $equip['modelo'] ?? null,
                            'cor' => $equip['cor'] ?? null,
                            'descricao' => $equip['descricao'] ?? null,
                            'tensao' => $equip['tensao'] ?? null,
                            'potencia' => $equip['potencia'] ?? null,
                            'voltagem' => $equip['voltagem'] ?? null,
                            'data_fabricacao' => equipDataValida($equip['data_fabricacao'] ?? null),
                            'marcas_id' => equipMarcaId($conn, $equip['marca'] ?? null),
                            'clientes_id' => $proprietario === 'cliente' ? $clienteDestinoId : null,
                        ]);
                        equipGravarExt($conn, $p, $equipId, [
                            'proprietario_tipo' => $proprietario,
                            'tipo' => mb_substr((string)($equip['tipo'] ?? 'outro') ?: 'outro', 0, 40),
                            'imei' => $equip['imei'] ?? null,
                            'capacidade' => $equip['capacidade'] ?? null,
                            'estado_conservacao' => $equip['estado_conservacao'] ?? null,
                            'acessorios' => $equip['acessorios'] ?? null,
                            'status' => in_array(($equip['status'] ?? ''), equipamentosStatusValidos(), true)
                                ? $equip['status'] : 'em_manutencao',
                            'preco_venda_centavos' => (int)($equip['preco_venda_centavos'] ?? 0),
                            'custo_centavos' => (int)($equip['custo_centavos'] ?? 0),
                            'garantia_ate' => equipDataValida($equip['garantia_ate'] ?? null),
                            'produto_id' => null,
                            'observacoes' => trim((string)($equip['observacoes'] ?? '')
                                . "\nImportado via Painel (.edg) de \""
                                . (string)($manifesto['origem']['instalacao_nome'] ?? 'origem')
                                . '", equipamento nº ' . (int)($equip['id'] ?? 0) . ' na origem.'),
                        ]);
                        equipHistorico($conn, $p, $equipId, 'importado_edg',
                            'Equipamento importado via pacote .edg ' . $uuid
                            . ' junto com ' . ($tipo === 'os' ? 'a OS' : 'a venda')
                            . ' nº ' . $registroId . ' (origem: equipamento nº '
                            . (int)($equip['id'] ?? 0) . ').',
                            $usuarioId ?: null);
                        $conn->query('COMMIT');
                    } catch (Throwable $e) {
                        $conn->query('ROLLBACK');
                        throw $e;
                    }
                    $compartilhado['equipamento'][$chave] = $equipId;
                    $criadosNeste['equipamento'][$equipId] = $chave;
                }
                $vinculo = (array)($equip['vinculo'] ?? []);
                equipVincular($conn, $p, $equipId, $tipo, $registroId,
                    isset($vinculo['papel']) ? (string)$vinculo['papel'] : null,
                    $usuarioId ?: null);
                if ($tipo === 'os') {
                    equipAssociarOsNativo($conn, $equipId, $registroId,
                        isset($vinculo['defeito_declarado']) ? (string)$vinculo['defeito_declarado'] : null,
                        isset($vinculo['defeito_encontrado']) ? (string)$vinculo['defeito_encontrado'] : null,
                        isset($vinculo['solucao']) ? (string)$vinculo['solucao'] : null);
                }
                equipHistorico($conn, $p, $equipId, 'vinculado_importacao',
                    'Vinculado ' . ($tipo === 'os' ? 'à OS' : 'à venda') . ' nº ' . $registroId
                    . ' na importação .edg ' . $uuid . '.', $usuarioId ?: null);
                $equipamentosDestino[] = ['indice' => $indice, 'id' => $equipId,
                                          'rotulo' => transferirEquipRotulo($equip)];
            }
        }

        $financeiroDestino = null;
        $fin = $dados['financeiro'] ?? null;
        if (is_array($fin) && $fin && $config['importar_financeiro']) {
            $formas = ['Dinheiro', 'Pix', 'Cartão de Crédito', 'Cartão de Débito',
                       'Boleto', 'Depósito', 'Cheque'];
            $forma = in_array(($fin['forma_pagamento'] ?? ''), $formas, true)
                ? $fin['forma_pagamento'] : 'Dinheiro';
            $vencimento = equipDataValida($fin['data_vencimento'] ?? null) ?: date('Y-m-d');
            $corpoFatura = [
                'descricao' => pmDescricaoLimparChaves((string)($fin['descricao'] ?? ''))
                    ?: pmDescricaoLancamento(['origem' => $tipo === 'os' ? 'OS importada' : 'Venda importada',
                        'numero' => ($tipo === 'os' ? 'OS Nº ' : 'Venda Nº ') . $registroId,
                        'forma' => $forma]),
                'vencimento' => $vencimento,
                'forma_pagamento' => $forma,
                'recebido' => !empty($fin['pago']),
                'observacoes' => mb_substr('Importado via Painel (.edg): lançamento original nº '
                    . (int)($fin['id'] ?? 0) . ' de "'
                    . (string)($manifesto['origem']['instalacao_nome'] ?? 'origem') . '". '
                    . (string)($fin['observacoes'] ?? ''), 0, 2000),
            ];
            if (!empty($fin['pago'])) {
                $corpoFatura['data_recebimento'] = equipDataValida($fin['data_pagamento'] ?? null)
                    ?: date('Y-m-d');
            }
            $res = maposApiRequest($db, $cfg, $ctxFull, 'POST',
                "{$plural}/{$registroId}/faturar", $corpoFatura);
            if ($res['ok']) {
                $detalhe = transferirApiData($res);
                $financeiroDestino = ['lancamento_id' => (int)($detalhe['lancamento_id'] ?? 0) ?: null,
                                      'faturado' => true];
            } else {
                $avisos[] = 'Financeiro original não refaturado no destino (HTTP ' . $res['status']
                    . '); registro importado sem fatura — fature manualmente se for o caso.';
            }
        } elseif (is_array($fin) && $fin && !$config['importar_financeiro']) {
            $avisos[] = 'Financeiro do pacote não importado (desligado na configuração do módulo); dados originais estão no histórico.';
        }

        if ($querOriginal && (($tipo === 'os' && $etapaOriginal === 'cancelada')
            || ($tipo === 'venda' && $statusOriginal === 'Cancelado'))) {
            $res = maposApiRequest($db, $cfg, $ctxFull, 'PATCH',
                "{$plural}/{$registroId}", ['status' => $statusOriginal]);
            if (!$res['ok']) {
                $avisos[] = 'Status original "' . $statusOriginal . '" não aplicado no destino (HTTP '
                    . $res['status'] . '); ajuste manualmente.';
            }
        }

        transferirMarcarUsos($compartilhado, [
            'cliente' => [$clienteDestinoId],
            'produto' => array_values($produtoDestino),
            'servico' => array_values($servicoDestino),
            'equipamento' => array_column($equipamentosDestino, 'id'),
        ]);
        return [
            'tipo' => $tipo, 'destino_id' => $registroId,
            'cliente_id' => $clienteDestinoId,
            'cliente_criado' => !empty($criadosNeste['cliente']),
            'produtos_criados' => array_keys($criadosNeste['produto']),
            'servicos_criados' => array_keys($criadosNeste['servico']),
            'equipamentos' => $equipamentosDestino,
            'financeiro' => $financeiroDestino,
            'avisos' => $avisos,
        ];
    } catch (Throwable $e) {
        if ($registroId) {
            maposApiRequest($db, $cfg, $ctxFull, 'DELETE', "{$plural}/{$registroId}");
        }
        transferirDesfazerCadastros($ctx, $compartilhado, $criadosNeste);
        throw $e;
    }
}

/**
 * Importa um PEDIDO do pacote para app_pedidos* (módulo Pedidos).
 * Conversão única respeitada: destino, convertido_em/por e faturado_em da
 * origem NÃO são copiados (o destino original não existe aqui) —
 * pedido convertido/faturado na origem entra como Aprovado, pronto
 * para converter nesta base, com a conversão original no histórico.
 * Troca já aplicada/concluída na origem não é recriada (crédito já
 * usado); troca disponível é recriada disponível.
 */
function transferirImportarPedido(array $ctx, array $manifesto, array $dados,
                                  array $decisoes, array &$compartilhado): array {
    $conn = $ctx['conn']; $p = $ctx['p'];
    $usuarioId = (int)$ctx['usuario_id'];
    $avisos = [];
    $criadosNeste = ['cliente' => [], 'produto' => [], 'servico' => [],
                     'equipamento' => []];
    $pedidoId = null;
    try {
        ensurePedidosBancadaSchema($conn, $p);
        $reg = (array)$dados['registro'];
        $clienteDestinoId = transferirResolverCliente($ctx, (array)($dados['cliente'] ?? []),
            $decisoes['cliente'] ?? null, $compartilhado, $criadosNeste, $avisos);

        // Produto de destino por item de origem (de/para consolidado).
        $produtoPorItem = [];
        $produtoPorOrigem = [];
        foreach (array_values((array)($dados['produtos'] ?? [])) as $indice => $item) {
            $destino = transferirResolverProduto($ctx, (array)$item,
                $decisoes['produtos'][$indice] ?? null, $compartilhado, $criadosNeste, $avisos);
            if (!empty($item['item_id_origem'])) {
                $produtoPorItem[(int)$item['item_id_origem']] = $destino;
            }
            if (!empty($item['produto_id_origem'])) {
                $produtoPorOrigem[(int)$item['produto_id_origem']] = $destino;
            }
        }

        $statusOriginal = (string)($reg['status'] ?? 'Aberto');
        $status = $statusOriginal;
        if (in_array($statusOriginal, ['Importado', 'Faturado'], true)
            || !empty($reg['convertido_em'])) {
            $status = 'Aprovado';
            $avisos[] = 'Pedido estava "' . $statusOriginal . '"'
                . (!empty($reg['convertido_em']) ? ' (convertido na origem)' : '')
                . ': importado como Aprovado, sem destino/conversão, para converter '
                . 'nesta base (conversão é única; histórico completo nas observações).';
        } elseif (!in_array($status, ['Aberto', 'Aprovado', 'Cancelado'], true)) {
            $status = 'Aberto';
            $avisos[] = 'Status original do pedido ("' . $statusOriginal
                . '") não reconhecido; importado como Aberto.';
        }
        $historico = transferirHistoricoTexto($manifesto, $dados);
        $obsOriginal = trim((string)($reg['observacoes'] ?? ''));
        $observacoes = $historico
            . ($obsOriginal !== '' ? "\n\nObservações originais:\n" . $obsOriginal : '');
        $codigo = 'PED-' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        $tipoPedido = in_array(($reg['tipo'] ?? ''), ['cliente', 'estoque',
            'troca_fornecedor', 'troca_cliente'], true) ? (string)$reg['tipo'] : 'cliente';

        $conn->query('START TRANSACTION');
        try {
            equipDbExec($conn, "INSERT INTO `{$p}pedidos`
                (codigo, tipo, status, clientes_id, usuarios_id, origem_tipo, origem_id,
                 destino_tipo, destino_id, valor_bruto, valor_abatido, valor_liquido,
                 observacoes, aprovado_por, aprovado_em, faturado_em,
                 convertido_em, convertido_por, conversao_pendencia)
                VALUES (?, ?, ?, ?, ?, NULL, NULL, NULL, NULL, ?, ?, ?, ?, NULL, ?, NULL,
                        NULL, NULL, NULL)",
                [$codigo, $tipoPedido, $status, $clienteDestinoId,
                 $usuarioId ?: null,
                 pdvCentavosDecimal((int)($dados['totais']['bruto_centavos'] ?? 0)),
                 pdvCentavosDecimal((int)($dados['totais']['desconto_centavos'] ?? 0)),
                 pdvCentavosDecimal((int)($dados['totais']['total_centavos'] ?? 0)),
                 $observacoes,
                 $status === 'Aprovado' ? ($reg['aprovado_em'] ?? date('Y-m-d H:i:s')) : null]);
            $pedidoId = (int)$conn->insert_id;
            foreach ((array)($reg['itens'] ?? []) as $item) {
                $item = (array)$item;
                $produtoDestino = $produtoPorItem[(int)($item['id'] ?? 0)]
                    ?? $produtoPorOrigem[(int)($item['produtos_id'] ?? 0)] ?? null;
                equipDbExec($conn, "INSERT INTO `{$p}pedidos_itens`
                    (pedido_id, produtos_id, categoria_item, descricao, quantidade,
                     preco_custo, preco_unitario, subtotal,
                     lancado_em, lancado_destino_tipo, lancado_destino_id)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, NULL, NULL, NULL)",
                    [$pedidoId, $produtoDestino,
                     mb_substr((string)($item['categoria_item'] ?? 'produto'), 0, 24),
                     mb_substr((string)($item['descricao'] ?? 'Item'), 0, 180),
                     (string)($item['quantidade'] ?? 1),
                     pdvCentavosDecimal(pdvDecimalCentavos($item['preco_custo'] ?? 0)),
                     pdvCentavosDecimal(pdvDecimalCentavos($item['preco_unitario'] ?? 0)),
                     pdvCentavosDecimal(pdvDecimalCentavos($item['subtotal'] ?? 0))]);
            }
            foreach ((array)($reg['trocas'] ?? []) as $troca) {
                $troca = (array)$troca;
                if ((string)($troca['status'] ?? '') !== 'disponivel') {
                    $avisos[] = 'Troca vinculada "' . (string)($troca['item_devolvido'] ?? '')
                        . '" estava "' . (string)($troca['status'] ?? '')
                        . '" na origem e não foi recriada (crédito já usado); consta no histórico.';
                    continue;
                }
                equipDbExec($conn, "INSERT INTO `{$p}pedidos_trocas`
                    (pedido_id, clientes_id, tipo, origem_tipo, origem_id, destino_tipo,
                     destino_id, item_devolvido, produtos_id, retornar_estoque,
                     estoque_retornado, valor_pago_origem, valor_credito, status,
                     observacoes, usuarios_id)
                    VALUES (?, ?, ?, 'pedido', ?, NULL, NULL, ?, ?, ?, 0, ?, ?, 'disponivel', ?, ?)",
                    [$pedidoId, $clienteDestinoId,
                     in_array(($troca['tipo'] ?? ''), ['cliente', 'fornecedor'], true)
                         ? (string)$troca['tipo'] : 'cliente',
                     $pedidoId,
                     mb_substr((string)($troca['item_devolvido'] ?? 'Item de troca'), 0, 200),
                     $produtoPorOrigem[(int)($troca['produtos_id'] ?? 0)] ?? null,
                     !empty($troca['retornar_estoque']) ? 1 : 0,
                     pdvCentavosDecimal((int)($troca['valor_pago_origem_centavos'] ?? 0)),
                     pdvCentavosDecimal((int)($troca['valor_credito_centavos'] ?? 0)),
                     trim((string)($troca['observacoes'] ?? '')
                         . "\nImportada via Painel (.edg) com o pedido original "
                         . (string)($reg['codigo'] ?? ('nº ' . (int)($reg['id'] ?? 0))) . '.'),
                     $usuarioId ?: null]);
            }
            $conn->query('COMMIT');
        } catch (Throwable $e) {
            $conn->query('ROLLBACK');
            $pedidoId = null;
            throw $e;
        }

        transferirMarcarUsos($compartilhado, [
            'cliente' => [$clienteDestinoId],
            'produto' => array_values($produtoPorItem),
        ]);
        return [
            'tipo' => 'pedido', 'destino_id' => $pedidoId, 'codigo' => $codigo,
            'status' => $status,
            'cliente_id' => $clienteDestinoId,
            'cliente_criado' => !empty($criadosNeste['cliente']),
            'produtos_criados' => array_keys($criadosNeste['produto']),
            'servicos_criados' => [],
            'equipamentos' => [],
            'financeiro' => null,
            'avisos' => $avisos,
        ];
    } catch (Throwable $e) {
        if ($pedidoId) {
            try {
                equipDbExec($conn, "DELETE FROM `{$p}pedidos_trocas` WHERE pedido_id = ?", [$pedidoId]);
                equipDbExec($conn, "DELETE FROM `{$p}pedidos_itens` WHERE pedido_id = ?", [$pedidoId]);
                equipDbExec($conn, "DELETE FROM `{$p}pedidos` WHERE id = ?", [$pedidoId]);
            } catch (Throwable $ignored) { /* melhor esforço */ }
        }
        transferirDesfazerCadastros($ctx, $compartilhado, $criadosNeste);
        throw $e;
    }
}

/**
 * Rotas de negócio Importar/Exportar da API de módulos.
 * Retorna [statusHttp, payload] ou null se a rota não é daqui.
 * O arquivo .edg viaja em base64 no JSON (exportar devolve, prévia/
 * importar recebem): a tela do módulo é só apresentação e o Painel
 * valida/monta o pacote inteiro.
 */
function moduleApiTransferir(LocalDbAdapter $db, array $cfg, array $ctx, string $route, string $method, array $body, array $query): ?array {
    if (!str_starts_with($route, 'transferir/')) return null;
    $gate = moduleRouteSlugGate($route, (string)($ctx['module_slug'] ?? ''));
    if ($gate !== null) return $gate;

    $metodos = [
        'transferir/buscar' => ['GET'],
        'transferir/exportar' => ['POST'],
        'transferir/previa' => ['POST'],
        'transferir/importar' => ['POST'],
        'transferir/excluir_apos_exportar' => ['POST'],
        'transferir/desfazer_importacao' => ['POST'],
        'transferir/pacote_baixar' => ['POST'],
        'transferir/historico' => ['GET'],
        'transferir/relatorios' => ['GET'],
        'transferir/config' => ['GET'],
    ];
    if (!isset($metodos[$route])) {
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de Importar / Exportar não encontrada.']];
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
    $err = fn(string $msg, int $status = 422, string $code = 'VALIDATION') =>
        [$status, ['code' => $code, 'message' => $msg]];

    try {
    ensureTransferirSchema($conn, $p);
    $config = transferirConfig($db, $inst);
    // Permissão separada por ação, reconferida no banco da base
    // (pmImportarExportar geral continua liberando tudo).
    $usuarioAdminReq = !empty($body['usuario_admin']) || !empty($query['usuario_admin']);
    $permsTransferir = transferirPermissoesUsuario($inst, $usuarioId, $usuarioAdminReq);
    $acaoRota = [
        'transferir/buscar' => 'exportar', 'transferir/exportar' => 'exportar',
        'transferir/previa' => 'importar', 'transferir/importar' => 'importar',
        'transferir/excluir_apos_exportar' => 'apagar',
        'transferir/desfazer_importacao' => 'apagar',
    ][$route] ?? null;
    if ($acaoRota !== null && empty($permsTransferir[$acaoRota])) {
        $codigoPerm = ['exportar' => 'pmImportarExportarExportar',
            'importar' => 'pmImportarExportarImportar',
            'apagar' => 'pmImportarExportarApagar'][$acaoRota];
        return [403, ['code' => 'FORBIDDEN',
            'message' => 'Sem permissão para ' . $acaoRota . ' neste módulo ('
                . $codigoPerm . '). Peça a um administrador para liberar no grupo do usuário.']];
    }

    switch ($route) {
    case 'transferir/config': {
        return [200, ['config' => $config, 'formato_versao' => transferirFormatoVersao(),
                      'permissoes' => $permsTransferir,
                      'modulo_versao' => (string)($ctx['installed_version'] ?? $ctx['module_version'] ?? '')]];
    }

    case 'transferir/buscar': {
        $tipo = (string)($query['tipo'] ?? 'os');
        if (!in_array($tipo, transferirTiposRegistro(), true)) {
            return $err('tipo deve ser os, venda ou pedido.');
        }
        $busca = trim((string)($query['busca'] ?? ''));
        $filtroStatus = trim((string)($query['status'] ?? ''));
        $itens = [];
        if ($tipo === 'pedido') {
            ensurePedidosBancadaSchema($conn, $p);
            $where = [];
            $params = [];
            if ($busca !== '') {
                $where[] = '(ped.codigo LIKE ? OR CAST(ped.id AS CHAR) = ?)';
                $params[] = '%' . $busca . '%';
                $params[] = $busca;
            }
            if ($filtroStatus !== '') {
                $where[] = 'ped.status = ?';
                $params[] = $filtroStatus;
            }
            $sql = "SELECT ped.* FROM `{$p}pedidos` ped"
                . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
                . ' ORDER BY ped.id DESC LIMIT 60';
            foreach (equipDbAll($conn, $sql, $params) as $r) {
                $clienteNome = '';
                if (!empty($r['clientes_id'])) {
                    $resCliente = maposApiRequest($db, $cfg, $ctxFull, 'GET',
                                                  'clientes/' . (int)$r['clientes_id']);
                    if ($resCliente['ok']) {
                        $clienteNome = (string)(transferirApiData($resCliente)['nome'] ?? '');
                    }
                }
                if ($busca !== '' && $clienteNome !== ''
                    && stripos($clienteNome, $busca) === false
                    && stripos((string)$r['codigo'], $busca) === false
                    && (string)$r['id'] !== $busca) {
                    continue;
                }
                $itens[] = [
                    'id' => (int)$r['id'], 'tipo' => 'pedido',
                    'codigo' => (string)$r['codigo'],
                    'cliente_nome' => $clienteNome,
                    'status' => (string)$r['status'],
                    'tipo_pedido' => (string)$r['tipo'],
                    'data' => $r['created_at'] ?? null,
                    'descricao' => (string)($r['observacoes'] ?? ''),
                    'faturado' => !empty($r['faturado_em']),
                    'convertido' => pedidoJaConvertido($r),
                    'total_centavos' => pdvDecimalCentavos($r['valor_liquido'] ?? 0),
                ];
                if (count($itens) >= 30) break;
            }
            // Busca por cliente sem casar código/número: varre recentes.
            if (!$itens && $busca !== '') {
                foreach (equipDbAll($conn, "SELECT ped.* FROM `{$p}pedidos` ped
                             ORDER BY ped.id DESC LIMIT 60") as $r) {
                    if (empty($r['clientes_id'])) continue;
                    if ($filtroStatus !== '' && (string)$r['status'] !== $filtroStatus) continue;
                    $resCliente = maposApiRequest($db, $cfg, $ctxFull, 'GET',
                                                  'clientes/' . (int)$r['clientes_id']);
                    $clienteNome = $resCliente['ok']
                        ? (string)(transferirApiData($resCliente)['nome'] ?? '') : '';
                    if ($clienteNome === '' || stripos($clienteNome, $busca) === false) continue;
                    $itens[] = [
                        'id' => (int)$r['id'], 'tipo' => 'pedido',
                        'codigo' => (string)$r['codigo'],
                        'cliente_nome' => $clienteNome,
                        'status' => (string)$r['status'],
                        'tipo_pedido' => (string)$r['tipo'],
                        'data' => $r['created_at'] ?? null,
                        'descricao' => (string)($r['observacoes'] ?? ''),
                        'faturado' => !empty($r['faturado_em']),
                        'convertido' => pedidoJaConvertido($r),
                        'total_centavos' => pdvDecimalCentavos($r['valor_liquido'] ?? 0),
                    ];
                    if (count($itens) >= 30) break;
                }
            }
            return [200, ['tipo' => $tipo, 'itens' => $itens]];
        }
        $recurso = $tipo === 'os' ? 'os' : 'vendas';
        foreach (transferirBuscarApi($db, $cfg, $ctxFull, $recurso, $busca, 30) as $r) {
            if ($filtroStatus !== ''
                && transferirNormalizarTexto($r['status'] ?? '')
                   !== transferirNormalizarTexto($filtroStatus)) {
                continue;
            }
            $itens[] = [
                'id' => (int)($r['id'] ?? 0), 'tipo' => $tipo,
                'cliente_nome' => (string)($r['cliente']['nome'] ?? ''),
                'status' => (string)($r['status'] ?? ''),
                'data' => $tipo === 'os' ? ($r['data_inicial'] ?? null) : ($r['data_venda'] ?? null),
                'descricao' => (string)($r['descricao_produto'] ?? ''),
                'faturado' => !empty($r['faturado']),
                'total_centavos' => pdvDecimalCentavos($r['total'] ?? 0),
            ];
        }
        return [200, ['tipo' => $tipo, 'itens' => $itens]];
    }

    case 'transferir/exportar': {
        // Unitário legado {tipo,id} ou lote {registros:[{tipo,id},...]}
        // (várias OS/vendas/pedidos num .edg só, formato 1.1).
        $pedidosExport = [];
        if (is_array($body['registros'] ?? null)) {
            foreach ($body['registros'] as $item) {
                $item = (array)$item;
                $t = (string)($item['tipo'] ?? '');
                $i = (int)($item['id'] ?? $item['registro_id'] ?? 0);
                if (in_array($t, transferirTiposRegistro(), true) && $i > 0) {
                    $pedidosExport[transferirChaveRegistro($t, $i)] = ['tipo' => $t, 'id' => $i];
                }
            }
            $pedidosExport = array_values($pedidosExport);
        } else {
            $t = (string)($body['tipo'] ?? '');
            $i = (int)($body['id'] ?? $body['registro_id'] ?? 0);
            if (in_array($t, transferirTiposRegistro(), true) && $i > 0) {
                $pedidosExport[] = ['tipo' => $t, 'id' => $i];
            }
        }
        if (!$pedidosExport) {
            return $err('Informe ao menos um registro para exportar (OS, venda ou pedido).');
        }
        if (count($pedidosExport) > 50) {
            return $err('Lote com registros demais (máximo 50 por pacote .edg).');
        }
        $lote = count($pedidosExport) > 1;
        $registrosDados = [];
        $anexosConteudo = [];
        $avisos = [];
        $falhas = [];
        foreach ($pedidosExport as $indice => $item) {
            try {
                $coletado = transferirColetarRegistro($db, $cfg, $ctxFull, $conn, $p,
                    $config, $item['tipo'], $item['id'],
                    $lote ? 'r' . ($indice + 1) . '-' : '');
                $registrosDados[] = $coletado['dados'];
                $anexosConteudo = array_merge($anexosConteudo, $coletado['anexos_conteudo']);
                foreach ($coletado['avisos'] as $aviso) {
                    $avisos[] = transferirRotuloTipo($item['tipo']) . ' nº ' . $item['id']
                        . ': ' . $aviso;
                }
            } catch (Throwable $e) {
                $falhas[] = ['tipo' => $item['tipo'], 'id' => $item['id'],
                             'erro' => $e->getMessage()];
                transferirAuditar($conn, $p, 'exportar', 'recusado', $e->getMessage(),
                    null, $item['tipo'], $item['id'], $usuarioId ?: null);
            }
        }
        if (!$registrosDados) {
            return [422, ['code' => 'EXPORTACAO_FALHOU',
                'message' => 'Nenhum registro pôde ser exportado: '
                    . implode(' ', array_column($falhas, 'erro')),
                'falhas' => $falhas]];
        }
        // Reindexa: lote de verdade só se sobrou mais de um registro.
        $lote = count($registrosDados) > 1;
        $tipoPacote = $lote ? 'lote' : (string)$registrosDados[0]['tipo'];
        $senhaPacote = (string)($body['senha'] ?? '');
        if ($senhaPacote !== '' && mb_strlen($senhaPacote) < 6) {
            return $err('Senha do pacote precisa de ao menos 6 caracteres.');
        }
        $validadeDias = isset($body['validade_dias']) && is_numeric($body['validade_dias'])
            ? max(0, min(3650, (int)$body['validade_dias']))
            : (int)$config['validade_padrao_dias'];
        $expiraEm = $validadeDias > 0
            ? date('c', time() + $validadeDias * 86400) : null;
        // Unitário OS/venda continua formato 1.0 (compatível com
        // Painel antigo); pedido/lote 1.1; com senha, 1.2 (cifrado).
        $formatoVersao = $senhaPacote !== '' ? '1.2'
            : ((!$lote && in_array($tipoPacote, ['os', 'venda'], true))
                ? '1.0' : '1.1');
        $dadosPacote = $lote
            ? ['tipo' => 'lote', 'registros' => $registrosDados]
            : $registrosDados[0];
        $necessarios = transferirModulosNecessarios($registrosDados);
        $resumos = array_map('transferirResumoRegistro', $registrosDados);
        $uuid = pdvNovoUuid();
        $resumoPacote = [
            'registros' => count($registrosDados),
            'cliente_nome' => $lote ? '' : (string)($resumos[0]['cliente_nome'] ?? ''),
            'status' => $lote ? '' : (string)($resumos[0]['status'] ?? ''),
            'total_centavos' => array_sum(array_column($resumos, 'total_centavos')),
            'itens_produtos' => array_sum(array_column($resumos, 'itens_produtos')),
            'itens_servicos' => array_sum(array_column($resumos, 'itens_servicos')),
            'equipamentos' => array_sum(array_column($resumos, 'equipamentos')),
            'anexos' => array_sum(array_column($resumos, 'anexos')),
            'tem_financeiro' => (bool)array_filter(array_column($resumos, 'tem_financeiro')),
        ];
        if ($senhaPacote !== '') {
            // Resumo/registros/módulos vão DENTRO do cifrado: o
            // manifesto aberto não mostra cliente nem valores.
            $dadosPacote['_meta'] = [
                'registros' => $resumos, 'modulos_necessarios' => $necessarios,
                'resumo' => $resumoPacote,
                'origem' => [
                    'instalacao_id' => $instId,
                    'instalacao_nome' => (string)($inst['name'] ?? $ctx['installation_name'] ?? ''),
                    'instalacao_url' => (string)($inst['url'] ?? $ctx['installation_url'] ?? ''),
                    'registro_tipo' => $tipoPacote,
                    'registro_id' => $lote ? null : (int)$registrosDados[0]['registro']['id'],
                ],
            ];
        }
        $dadosJson = json_encode($dadosPacote, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        $conteudosZip = ['dados.json' => $dadosJson] + $anexosConteudo;
        $criptoMeta = null;
        if ($senhaPacote !== '') {
            [$conteudosZip, $arquivos, $criptoMeta] = transferirCifrarConteudo(
                $dadosJson, $anexosConteudo, $senhaPacote);
        } else {
            $arquivos = [];
            foreach ($conteudosZip as $caminho => $conteudo) {
                $arquivos[$caminho] = ['sha256' => hash('sha256', $conteudo),
                                       'tamanho' => strlen($conteudo)];
            }
        }
        $manifesto = [
            'formato' => 'edg',
            'formato_versao' => $formatoVersao,
            'pacote_uuid' => $uuid,
            'gerado_em' => date('c'),
            'gerador' => [
                'modulo' => 'mapos-importar-exportar',
                'modulo_versao' => (string)($ctx['installed_version'] ?? $ctx['module_version'] ?? ''), // sem versão conhecida: vazio, nunca número inventado
                'painel_versao' => PAINEL_MASTER_VERSION,
            ],
            'origem' => [
                'instalacao_id' => $instId,
                'instalacao_nome' => (string)($inst['name'] ?? $ctx['installation_name'] ?? ''),
                'instalacao_url' => (string)($inst['url'] ?? $ctx['installation_url'] ?? ''),
                'registro_tipo' => $tipoPacote,
                'registro_id' => $lote ? null : (int)$registrosDados[0]['registro']['id'],
            ],
            'tipo' => $tipoPacote,
            'arquivos' => $arquivos,
        ];
        if ($expiraEm !== null) $manifesto['expira_em'] = $expiraEm;
        if ($criptoMeta !== null) {
            $manifesto['criptografia'] = $criptoMeta;
            $manifesto['origem'] = ['instalacao_nome' => (string)($inst['name'] ?? '')];
        } else {
            $manifesto['registros'] = $resumos;
            $manifesto['modulos_necessarios'] = $necessarios;
            $manifesto['resumo'] = $resumoPacote;
        }
        $manifestoJson = json_encode($manifesto, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        $tmp = tempnam(sys_get_temp_dir(), 'pm-edg-');
        $zip = new ZipArchive();
        if ($tmp === false || $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return [500, ['code' => 'INTERNAL', 'message' => 'Não foi possível montar o pacote .edg no servidor do Painel.']];
        }
        $zip->addFromString('manifesto.json', $manifestoJson);
        $zip->addFromString('manifesto.sha256', hash('sha256', $manifestoJson) . "\n");
        foreach ($conteudosZip as $caminho => $conteudo) {
            $zip->addFromString($caminho, $conteudo);
        }
        $zip->close();
        $pacote = (string)file_get_contents($tmp);
        @unlink($tmp);
        if (strlen($pacote) > $config['tamanho_maximo_mb'] * 1024 * 1024) {
            transferirAuditar($conn, $p, 'exportar', 'recusado',
                'Pacote gerado acima do limite configurado (' . $config['tamanho_maximo_mb'] . ' MB).',
                $uuid, $tipoPacote, null, $usuarioId ?: null);
            return $err('Pacote gerado ficou acima do limite configurado (' . $config['tamanho_maximo_mb']
                . ' MB). Aumente o limite em Extras → Configurações do Painel, exporte sem anexos ou divida o lote.', 413, 'PACOTE_MUITO_GRANDE');
        }
        foreach ($registrosDados as $indice => $dadosReg) {
            $resumo = $resumos[$indice];
            equipDbExec($conn, "INSERT INTO `{$p}transferir_pacotes`
                (pacote_uuid, direcao, tipo, origem_instalacao, origem_id, destino_id,
                 registro_chave, cliente_nome, valor_centavos, status, detalhe, usuario_id)
                VALUES (?, 'exportacao', ?, ?, ?, NULL, ?, ?, ?, 'exportado', ?, ?)",
                [$uuid, $resumo['tipo'], (string)($inst['name'] ?? ''),
                 $resumo['id_origem'],
                 transferirChaveRegistro($resumo['tipo'], $resumo['id_origem']),
                 mb_substr((string)$resumo['cliente_nome'], 0, 190),
                 $resumo['total_centavos'],
                 $avisos ? mb_substr(implode(' ', $avisos), 0, 2000) : null,
                 $usuarioId ?: null]);
            transferirAuditar($conn, $p, 'exportar',
                ($avisos || $falhas) ? 'sucesso_com_avisos' : 'sucesso',
                transferirRotuloTipo($resumo['tipo']) . ' nº ' . $resumo['id_origem']
                . ' exportada para .edg' . ($lote ? ' (lote de ' . count($registrosDados) . ')' : '')
                . ' (' . strlen($pacote) . ' bytes).',
                $uuid, $resumo['tipo'], $resumo['id_origem'], $usuarioId ?: null);
        }
        transferirGuardarPacote($instId, $uuid, $pacote, $config);
        $nomeArquivo = $lote
            ? 'lote-' . count($registrosDados) . '-registros-' . date('Ymd-His') . '.edg'
            : $tipoPacote . '-' . (int)$registrosDados[0]['registro']['id'] . '-'
                . date('Ymd-His') . '.edg';
        return [200, [
            'nome_arquivo' => $nomeArquivo,
            'pacote_uuid' => $uuid,
            'tamanho' => strlen($pacote),
            'pacote_base64' => base64_encode($pacote),
            'lote' => $lote,
            'registros' => $resumos,
            'falhas' => $falhas,
            'resumo' => $resumoPacote,
            'protegido_senha' => $senhaPacote !== '',
            'expira_em' => $expiraEm,
            'modulos_necessarios' => $necessarios,
            'avisos' => $avisos,
        ]];
    }

    case 'transferir/previa':
    case 'transferir/importar': {
        $base64 = (string)($body['pacote_base64'] ?? '');
        if ($base64 === '') return $err('Envie o arquivo .edg (pacote_base64).');
        $binario = base64_decode($base64, true);
        if ($binario === false || $binario === '') return $err('Arquivo .edg ilegível (base64 inválido).');
        $tmp = tempnam(sys_get_temp_dir(), 'pm-edg-in-');
        if ($tmp === false || file_put_contents($tmp, $binario) === false) {
            return [500, ['code' => 'INTERNAL', 'message' => 'Não foi possível guardar o pacote temporariamente no Painel.']];
        }
        try {
            // Prévia também lê o conteúdo (miniaturas dos anexos).
            $validado = transferirValidarPacote($tmp, $config, true,
                (string)($body['senha'] ?? ''));
        } finally {
            @unlink($tmp);
        }
        if (!$validado['ok']) {
            transferirAuditar($conn, $p, $route === 'transferir/previa' ? 'previa' : 'importar',
                'recusado', 'Pacote recusado na validação: ' . $validado['erro'],
                null, null, null, $usuarioId ?: null);
            return $err($validado['erro'], 422, (string)($validado['code'] ?? 'PACOTE_INVALIDO'));
        }
        $manifesto = $validado['manifesto'];
        $registros = $validado['registros'];
        // Importação em pedaços (progresso/cancelar/retomar na tela):
        // só as chaves pedidas entram neste pedaço.
        $apenasChaves = array_values(array_filter(array_map(
            fn($v) => trim((string)$v), (array)($body['apenas_chaves'] ?? []))));
        if ($apenasChaves) {
            $registros = array_values(array_filter($registros, function ($regDados) use ($apenasChaves) {
                return in_array(transferirChaveRegistro((string)$regDados['tipo'],
                    (int)$regDados['registro']['id']), $apenasChaves, true);
            }));
            if (!$registros) {
                return $err('Nenhum registro do pacote bate com as chaves pedidas neste pedaço.');
            }
        }
        $uuid = (string)$manifesto['pacote_uuid'];
        $tipo = (string)$manifesto['tipo'];
        $lote = $tipo === 'lote' || count($registros) > 1;
        $necessarios = (array)($manifesto['modulos_necessarios'] ?? []);
        // Defesa em profundidade: equipamento/pedido no pacote exige o
        // módulo mesmo se um manifesto antigo/adulterado não declarar.
        foreach (transferirModulosNecessarios($registros) as $req) {
            if (!array_filter($necessarios, fn($n) => ($n['slug'] ?? '') === $req['slug'])) {
                $necessarios[] = $req;
            }
        }
        $faltantes = transferirModulosFaltantes($db, $instId, $necessarios);
        $jaImportados = transferirRegistrosImportados($conn, $p, $uuid, $registros);
        // Objeto idêntico já existente: sem de/para e sem duplicar.
        $identicos = transferirRegistrosIdenticos($db, $cfg, $ctxFull, $conn, $p,
                                                  $inst, $manifesto, $registros);
        $registrosNovos = [];
        foreach ($registros as $indice => $dadosReg) {
            $chaveReg = transferirChaveRegistro((string)$dadosReg['tipo'],
                                                (int)$dadosReg['registro']['id']);
            if (!isset($identicos[$chaveReg])) $registrosNovos[$indice] = $dadosReg;
        }
        $consolidado = transferirDeParaConsolidado($db, $cfg, $ctxFull, $conn, $p,
                                                   $registrosNovos);
        $deParaConsolidado = $consolidado['de_para'];
        $mapaDePara = $consolidado['mapa'];

        $previaRegistros = [];
        foreach ($registros as $indice => $dadosReg) {
            $resumo = transferirResumoRegistro($dadosReg);
            $chave = transferirChaveRegistro($resumo['tipo'], $resumo['id_origem']);
            $ja = $jaImportados[$chave] ?? null;
            $identico = $identicos[$chave] ?? null;
            $previaRegistros[] = $resumo + [
                'indice' => $indice,
                'chave' => $chave,
                'etapa' => (string)($dadosReg['registro']['etapa'] ?? ''),
                'faturado' => !empty($dadosReg['registro']['faturado'])
                    || !empty($dadosReg['registro']['faturado_em']),
                'anotacoes' => count((array)($dadosReg['registro']['anotacoes'] ?? [])),
                'ja_importado' => $ja ? [
                    'destino_id' => (int)$ja['destino_id'],
                    'tipo' => (string)$ja['tipo'],
                    'importado_em' => (string)$ja['criado_em'],
                ] : null,
                // Objeto completo e coeso: itens/vínculos/histórico juntos.
                'objeto' => $resumo + [
                    'anotacoes' => count((array)($dadosReg['registro']['anotacoes'] ?? [])),
                    'trocas' => count((array)($dadosReg['registro']['trocas'] ?? [])),
                ],
                'identico' => $identico !== null,
                'ja_existente' => $identico,
                'de_para_oculto' => $identico !== null,
                'historico' => transferirHistoricoTexto($manifesto, $dadosReg),
                'anexos_detalhe' => array_map(function ($anexo) use ($validado) {
                    $anexo = (array)$anexo;
                    $caminho = (string)($anexo['arquivo'] ?? $anexo['caminho'] ?? '');
                    $conteudo = $caminho !== '' ? (string)($validado['conteudos'][$caminho] ?? '') : '';
                    $mime = (string)($anexo['mime'] ?? $anexo['tipo_mime'] ?? '');
                    if ($mime === '' && $conteudo !== '' && function_exists('finfo_open')) {
                        $finfo = finfo_open(FILEINFO_MIME_TYPE);
                        $mime = $finfo ? (string)finfo_buffer($finfo, $conteudo) : '';
                    }
                    return [
                        'nome' => (string)($anexo['nome'] ?? basename($caminho)),
                        'tamanho' => $conteudo !== '' ? strlen($conteudo)
                            : (int)($anexo['tamanho'] ?? 0),
                        'mime' => $mime,
                        'miniatura' => $conteudo !== ''
                            ? transferirMiniatura($conteudo, $mime) : '',
                    ];
                }, array_values((array)($dadosReg['anexos'] ?? []))),
            ];
        }
        $todosJaImportados = count($identicos) === count($registros);
        // Compatibilidade unitária: de_para no formato antigo
        // (cliente objeto + listas) além do consolidado.
        $deParaLegado = null;
        if (!$lote) {
            $deParaLegado = [
                'cliente' => $deParaConsolidado['clientes'][0]
                    ?? ['origem' => ['nome' => '', 'documento' => null, 'email' => null],
                        'sugestao' => ['acao' => 'incluir', 'id' => null, 'motivo' => ''],
                        'candidatos' => []],
                'produtos' => $deParaConsolidado['produtos'],
                'servicos' => $deParaConsolidado['servicos'],
                'equipamentos' => $deParaConsolidado['equipamentos'],
            ];
        }
        $primeiro = $previaRegistros[0];
        $previa = [
            'pacote_uuid' => $uuid,
            'formato_versao' => (string)($manifesto['formato_versao'] ?? ''),
            'tipo' => $tipo,
            'lote' => $lote,
            'origem' => (array)($manifesto['origem'] ?? []),
            'gerado_em' => (string)($manifesto['gerado_em'] ?? ''),
            'resumo' => (array)($manifesto['resumo'] ?? []),
            'registros' => $previaRegistros,
            'registro' => [
                'id_origem' => $primeiro['id_origem'],
                'status' => $primeiro['status'],
                'etapa' => $primeiro['etapa'],
                'faturado' => $primeiro['faturado'],
                'total_centavos' => $primeiro['total_centavos'],
                'anotacoes' => $primeiro['anotacoes'],
                'anexos' => $primeiro['anexos'],
                'tem_financeiro' => $primeiro['tem_financeiro'],
                'equipamentos' => $primeiro['equipamentos'],
            ],
            'modulos_necessarios' => $necessarios,
            'modulos_faltantes' => $faltantes,
            'ja_importado' => (!$lote && $todosJaImportados)
                ? $primeiro['ja_importado'] : null,
            'todos_ja_importados' => $todosJaImportados,
            'de_para_oculto' => $registrosNovos === [],
            'identicos' => count($identicos),
            'de_para' => $lote ? $deParaConsolidado : $deParaLegado,
            'de_para_consolidado' => $deParaConsolidado,
            'historico' => $primeiro['historico'],
            'protegido_senha' => !empty($manifesto['criptografia']),
            'expira_em' => $manifesto['expira_em'] ?? null,
        ];

        if ($route === 'transferir/previa') {
            if ($faltantes) {
                transferirAuditar($conn, $p, 'previa', 'recusado',
                    transferirMensagemModulosFaltantes($faltantes),
                    $uuid, $tipo, null, $usuarioId ?: null);
            } elseif ($todosJaImportados) {
                transferirAuditar($conn, $p, 'previa', 'recusado',
                    'Pacote com objeto(s) idêntico(s) já existente(s) nesta base ('
                    . count($registros) . ' registro(s)); sem de/para e sem duplicar.',
                    $uuid, $tipo, null, $usuarioId ?: null);
            } else {
                transferirAuditar($conn, $p, 'previa', 'sucesso',
                    'Prévia de importação gerada (nada gravado): '
                    . count($registros) . ' registro(s).',
                    $uuid, $tipo, null, $usuarioId ?: null);
            }
            return [200, ['previa' => $previa]];
        }

        // ---- Importar (só depois da confirmação do de/para) ----
        if ($faltantes) {
            $msg = transferirMensagemModulosFaltantes($faltantes);
            transferirAuditar($conn, $p, 'importar', 'recusado', $msg,
                $uuid, $tipo, null, $usuarioId ?: null);
            return [409, ['code' => 'MODULO_NECESSARIO_AUSENTE', 'message' => $msg,
                          'modulos_faltantes' => $faltantes, 'previa' => $previa]];
        }
        if ($todosJaImportados) {
            $msg = $lote
                ? 'Todos os ' . count($registros) . ' objeto(s) deste pacote já existem '
                    . 'idênticos nesta base. Nada foi duplicado e nenhum de/para é necessário.'
                : ($primeiro['ja_existente']['motivo']
                    ?? 'Este objeto já existe idêntico nesta base.')
                    . ' Nada foi duplicado e nenhum de/para é necessário.';
            transferirAuditar($conn, $p, 'importar', 'recusado', $msg,
                $uuid, $tipo,
                $lote ? null : (int)($primeiro['ja_existente']['destino_id'] ?? 0),
                $usuarioId ?: null);
            return [409, ['code' => 'PACOTE_JA_IMPORTADO', 'message' => $msg,
                          'destino_id' => $lote ? null
                              : (int)($primeiro['ja_existente']['destino_id'] ?? 0),
                          'tipo' => $tipo, 'previa' => $previa,
                          'resultados' => array_map(fn($r) => [
                              'tipo' => $r['tipo'], 'id_origem' => $r['id_origem'],
                              'status' => 'ja_existente_identico',
                              'destino_id' => $r['ja_existente']['destino_id'] ?? null,
                              'mensagem' => $r['ja_existente']['motivo'] ?? '',
                          ], $previaRegistros)]];
        }

        // Decisões: lote decide pelo índice consolidado
        // {clientes:{i},produtos:{i},...}; unitário legado decide
        // {cliente,produtos:{i},...}. Sem decisão vale a sugestão.
        $decisoesBrutas = (array)($body['decisoes'] ?? []);
        // Decisões indexadas pela chave estável do de/para (a tela
        // importa em pedaços e o índice consolidado muda por pedaço).
        $decisoesPorChave = (array)($body['decisoes_por_chave'] ?? []);
        $decisaoConsolidada = function (string $grupo, ?int $indiceConsolidado)
            use ($decisoesBrutas, $decisoesPorChave, $deParaConsolidado, $lote) {
            if ($indiceConsolidado === null) return null;
            $sugestao = $deParaConsolidado[$grupo][$indiceConsolidado]['sugestao']
                ?? ['acao' => 'incluir', 'id' => null];
            $d = null;
            $chaveEntrada = (string)($deParaConsolidado[$grupo][$indiceConsolidado]['chave'] ?? '');
            if ($chaveEntrada !== '' && is_array($decisoesPorChave[$grupo][$chaveEntrada] ?? null)) {
                $d = $decisoesPorChave[$grupo][$chaveEntrada];
            }
            if ($d === null && isset($decisoesBrutas[$grupo]) && is_array($decisoesBrutas[$grupo])) {
                $d = $decisoesBrutas[$grupo][$indiceConsolidado]
                    ?? $decisoesBrutas[$grupo][(string)$indiceConsolidado] ?? null;
            }
            if (!$lote && $grupo === 'clientes' && is_array($decisoesBrutas['cliente'] ?? null)) {
                $d = $decisoesBrutas['cliente'];
            }
            if (!empty($sugestao['identico'])) {
                // Item idêntico já existente: vincula automaticamente,
                // sem oferecer de/para (decisão da tela é ignorada).
                return ['acao' => 'vincular', 'id' => $sugestao['id'] ?? null];
            }
            if (is_array($d) && in_array(($d['acao'] ?? ''), ['incluir', 'vincular'], true)) {
                return ['acao' => $d['acao'],
                        'id' => isset($d['id']) && (int)$d['id'] > 0 ? (int)$d['id'] : null];
            }
            return ['acao' => $sugestao['acao'] ?? 'incluir',
                    'id' => $sugestao['id'] ?? null];
        };

        // Estoque inicial do produto incluído = soma das quantidades
        // dele em todo o pacote (saldo zero após lançar todos).
        $estoquePorChave = [];
        foreach ($registros as $dadosReg) {
            if (($dadosReg['tipo'] ?? '') === 'pedido') continue;
            foreach ((array)($dadosReg['produtos'] ?? []) as $item) {
                $chave = transferirChaveProduto((array)$item);
                $estoquePorChave[$chave] = (int)($estoquePorChave[$chave] ?? 0)
                    + max(1, (int)round((float)($item['quantidade'] ?? 1)));
            }
        }
        $ctxImport = [
            'db' => $db, 'cfg' => $cfg, 'ctxFull' => $ctxFull,
            'conn' => $conn, 'p' => $p, 'config' => $config,
            'uuid' => $uuid, 'usuario_id' => $usuarioId,
            'conteudos' => $validado['conteudos'],
            'estoque_por_chave' => $estoquePorChave,
        ];
        $compartilhado = ['cliente' => [], 'produto' => [], 'servico' => [],
                          'equipamento' => [], 'usos' => []];
        $resultados = [];
        $sucessos = 0;
        $erros = 0;
        $avisosGerais = [];
        foreach ($registros as $indice => $dadosReg) {
            $resumo = $previaRegistros[$indice];
            $chave = $resumo['chave'];
            if (isset($identicos[$chave])) {
                transferirAuditar($conn, $p, 'importar', 'recusado',
                    $identicos[$chave]['motivo'] . ' Objeto pulado sem de/para e sem duplicar.',
                    $uuid, $resumo['tipo'], (int)$identicos[$chave]['destino_id'],
                    $usuarioId ?: null);
                $resultados[] = [
                    'tipo' => $resumo['tipo'], 'id_origem' => $resumo['id_origem'],
                    'objeto' => $resumo['objeto'],
                    'status' => 'ja_existente_identico',
                    'destino_id' => (int)$identicos[$chave]['destino_id'],
                    'mensagem' => $identicos[$chave]['motivo']
                        . ' Pulado sem de/para e sem duplicar.',
                    'avisos' => [],
                ];
                continue;
            }
            $mapa = $mapaDePara[$indice];
            $decisoes = [
                'cliente' => $decisaoConsolidada('clientes', $mapa['cliente']),
                'produtos' => [], 'servicos' => [], 'equipamentos' => [],
            ];
            foreach ($mapa['produtos'] as $i => $cons) {
                $decisoes['produtos'][$i] = $decisaoConsolidada('produtos', $cons);
            }
            foreach ($mapa['servicos'] as $i => $cons) {
                $decisoes['servicos'][$i] = $decisaoConsolidada('servicos', $cons);
            }
            foreach ($mapa['equipamentos'] as $i => $cons) {
                $decisoes['equipamentos'][$i] = $decisaoConsolidada('equipamentos', $cons);
            }
            try {
                $resultado = transferirImportarRegistro($ctxImport, $manifesto,
                    $dadosReg, $decisoes, $compartilhado);
                equipDbExec($conn, "INSERT INTO `{$p}transferir_pacotes`
                    (pacote_uuid, direcao, tipo, origem_instalacao, origem_id, destino_id,
                     registro_chave, cliente_nome, valor_centavos, status, detalhe, usuario_id)
                    VALUES (?, 'importacao', ?, ?, ?, ?, ?, ?, ?, 'importado', ?, ?)",
                    [$uuid, $resumo['tipo'],
                     mb_substr((string)($manifesto['origem']['instalacao_nome'] ?? ''), 0, 190),
                     $resumo['id_origem'], $resultado['destino_id'], $chave,
                     mb_substr((string)$resumo['cliente_nome'], 0, 190),
                     $resumo['total_centavos'],
                     $resultado['avisos'] ? mb_substr(implode(' ', $resultado['avisos']), 0, 2000) : null,
                     $usuarioId ?: null]);
                transferirAuditar($conn, $p, 'importar',
                    $resultado['avisos'] ? 'sucesso_com_avisos' : 'sucesso',
                    transferirRotuloTipo($resumo['tipo']) . ' original nº '
                    . $resumo['id_origem'] . ' importada como nº '
                    . $resultado['destino_id']
                    . ($resultado['cliente_id'] ? ' (cliente #' . $resultado['cliente_id'] . ')' : '')
                    . '.' . ($resultado['avisos']
                        ? ' Avisos: ' . implode(' ', $resultado['avisos']) : ''),
                    $uuid, $resumo['tipo'], $resultado['destino_id'], $usuarioId ?: null);
                $sucessos++;
                $avisosGerais = array_merge($avisosGerais, $resultado['avisos']);
                $resultados[] = [
                    'tipo' => $resumo['tipo'], 'id_origem' => $resumo['id_origem'],
                    'objeto' => $resumo['objeto'],
                    'status' => $resultado['avisos'] ? 'sucesso_com_avisos' : 'sucesso',
                    'destino_id' => $resultado['destino_id'],
                    'codigo' => $resultado['codigo'] ?? null,
                    'cliente_id' => $resultado['cliente_id'],
                    'mensagem' => transferirRotuloTipo($resumo['tipo'])
                        . ' importada com número novo: nº ' . $resultado['destino_id'] . '.',
                    'avisos' => $resultado['avisos'],
                    'equipamentos' => $resultado['equipamentos'],
                    'financeiro' => $resultado['financeiro'],
                ];
            } catch (Throwable $e) {
                // Um registro falhar NÃO derruba o lote: os demais
                // seguem; reimportar o mesmo pacote retoma só os que
                // faltam (idempotência por registro).
                $erros++;
                transferirAuditar($conn, $p, 'importar', 'recusado',
                    transferirRotuloTipo($resumo['tipo']) . ' original nº '
                    . $resumo['id_origem'] . ' não importada: ' . $e->getMessage()
                    . ' Registro e cadastros criados só para ele foram removidos (melhor esforço).',
                    $uuid, $resumo['tipo'], $resumo['id_origem'], $usuarioId ?: null);
                $resultados[] = [
                    'tipo' => $resumo['tipo'], 'id_origem' => $resumo['id_origem'],
                    'objeto' => $resumo['objeto'],
                    'status' => 'erro', 'destino_id' => null,
                    'mensagem' => $e->getMessage(), 'avisos' => [],
                ];
            }
        }

        if ($sucessos > 0) transferirGuardarPacote($instId, $uuid, $binario, $config);
        $jaCount = count($registros) - $sucessos - $erros;
        if (!$lote && $erros > 0 && $sucessos === 0) {
            return [502, ['code' => 'IMPORTACAO_DESFEITA',
                'message' => $resultados[0]['mensagem']
                    . ' Nada ficou gravado: o registro e os cadastros criados nesta tentativa foram removidos.',
                'previa' => $previa, 'resultados' => $resultados]];
        }
        $mensagem = $lote
            ? 'Lote importado: ' . $sucessos . ' registro(s) com número novo'
                . ($jaCount ? ', ' . $jaCount . ' já importado(s) antes (sem duplicar)' : '')
                . ($erros ? ', ' . $erros . ' com erro (veja o resultado por registro; '
                    . 'reimportar o mesmo pacote retoma só os que faltam)' : '')
                . '. Histórico completo nas observações/anotações de cada registro.'
            : $resultados[0]['mensagem'] . ' Histórico completo nas observações'
                . ($primeiro['tipo'] === 'os' ? ' e anotações.' : '.');
        return [$sucessos > 0 ? 201 : 200, [
            'lote' => $lote,
            'tipo' => $tipo,
            'destino_id' => $lote ? null : ($resultados[0]['destino_id'] ?? null),
            'resultados' => $resultados,
            'sucessos' => $sucessos, 'erros' => $erros, 'ja_importados' => $jaCount,
            'pacote_uuid' => $uuid,
            'avisos' => $avisosGerais,
            'mensagem' => $mensagem,
        ]];
    }

    case 'transferir/excluir_apos_exportar': {
        // Apagar APÓS exportar (regra do Edgar): fluxo separado, nunca
        // padrão, só admin, só registro que consta exportado neste
        // pacote (UUID) nesta base, com confirmação forte digitada
        // (EXCLUIR) + marcador de ciência. Auditoria completa.
        $uuid = trim((string)($body['pacote_uuid'] ?? ''));
        $confirmacao = trim((string)($body['confirmacao'] ?? ''));
        $ciente = !empty($body['ciente']);
        $usuarioAdmin = !empty($body['usuario_admin']);
        $usuarioNome = trim((string)($body['usuario_nome'] ?? ''));
        $alvos = [];
        if (is_array($body['registros'] ?? null)) {
            foreach ($body['registros'] as $item) {
                $item = (array)$item;
                $t = (string)($item['tipo'] ?? '');
                $i = (int)($item['id'] ?? $item['registro_id'] ?? 0);
                if (in_array($t, transferirTiposRegistro(), true) && $i > 0) {
                    $alvos[transferirChaveRegistro($t, $i)] = ['tipo' => $t, 'id' => $i];
                }
            }
            $alvos = array_values($alvos);
        } else {
            $t = (string)($body['tipo'] ?? '');
            $i = (int)($body['id'] ?? $body['registro_id'] ?? 0);
            if (in_array($t, transferirTiposRegistro(), true) && $i > 0) {
                $alvos[] = ['tipo' => $t, 'id' => $i];
            }
        }
        $recusar = function (string $msg, int $status, string $code)
            use ($conn, $p, $uuid, $alvos, $usuarioId, $usuarioNome) {
            transferirAuditar($conn, $p, 'excluir_apos_exportar', 'recusado',
                $msg . ' (usuário #' . $usuarioId
                . ($usuarioNome !== '' ? ' ' . $usuarioNome : '') . ')',
                $uuid !== '' ? $uuid : null,
                count($alvos) === 1 ? $alvos[0]['tipo'] : null,
                count($alvos) === 1 ? $alvos[0]['id'] : null,
                $usuarioId ?: null);
            return [$status, ['code' => $code, 'message' => $msg]];
        };
        if (!$usuarioAdmin) {
            return $recusar('Apagar após exportar exige administrador da base. Nada foi apagado.',
                            403, 'FORBIDDEN');
        }
        if ($uuid === '' || !preg_match('/^[0-9a-fA-F-]{36}$/', $uuid) || !$alvos) {
            return $recusar('Informe o pacote exportado (UUID) e o(s) registro(s) a apagar. Nada foi apagado.',
                            422, 'VALIDATION');
        }
        if ($confirmacao !== 'EXCLUIR' || !$ciente) {
            return $recusar('Confirmação forte incompleta: marque a ciência e digite EXCLUIR '
                . 'para apagar. Nada foi apagado.', 422, 'CONFIRMACAO_FRACA');
        }
        $resultados = [];
        $apagados = 0;
        $erros = 0;
        foreach ($alvos as $alvo) {
            $tipo = $alvo['tipo'];
            $id = $alvo['id'];
            $chave = transferirChaveRegistro($tipo, $id);
            $rotulo = transferirRotuloTipo($tipo) . ' nº ' . $id;
            // Só apaga o que consta EXPORTADO neste pacote nesta base.
            $exportacao = equipDbOne($conn, "SELECT * FROM `{$p}transferir_pacotes`
                WHERE pacote_uuid = ? AND direcao = 'exportacao'
                  AND (registro_chave = ? OR (registro_chave = '' AND tipo = ? AND origem_id = ?))
                LIMIT 1", [$uuid, $chave, $tipo, $id]);
            if (!$exportacao) {
                $erros++;
                $msg = $rotulo . ' não consta exportado neste pacote nesta base: '
                    . 'nunca apaga sem exportar antes. Nada foi apagado deste registro.';
                transferirAuditar($conn, $p, 'excluir_apos_exportar', 'recusado', $msg,
                    $uuid, $tipo, $id, $usuarioId ?: null);
                $resultados[] = ['tipo' => $tipo, 'id' => $id, 'status' => 'recusado',
                                 'mensagem' => $msg, 'avisos' => []];
                continue;
            }
            if ((string)$exportacao['status'] === 'exportado_e_excluido') {
                $resultados[] = ['tipo' => $tipo, 'id' => $id, 'status' => 'ja_excluido',
                    'mensagem' => $rotulo . ' já tinha sido apagado após esta exportação.',
                    'avisos' => []];
                continue;
            }
            $avisos = [];
            $erro = null;
            if ($tipo === 'pedido') {
                ensurePedidosBancadaSchema($conn, $p);
                $existe = equipDbOne($conn, "SELECT id, codigo FROM `{$p}pedidos`
                    WHERE id = ? LIMIT 1", [$id]);
                if (!$existe) {
                    $erro = $rotulo . ' não existe mais nesta base.';
                } else {
                    $conn->query('START TRANSACTION');
                    try {
                        $trocas = equipDbExec($conn,
                            "DELETE FROM `{$p}pedidos_trocas` WHERE pedido_id = ?", [$id]);
                        $itens = equipDbExec($conn,
                            "DELETE FROM `{$p}pedidos_itens` WHERE pedido_id = ?", [$id]);
                        equipDbExec($conn, "DELETE FROM `{$p}pedidos` WHERE id = ?", [$id]);
                        $conn->query('COMMIT');
                        $avisos[] = 'Pedido ' . (string)$existe['codigo'] . ' apagado com '
                            . 'seus itens e trocas vinculadas (tabelas app_pedidos*).';
                    } catch (Throwable $e) {
                        $conn->query('ROLLBACK');
                        $erro = 'Falha ao apagar o pedido: ' . $e->getMessage();
                    }
                }
            } else {
                $plural = $tipo === 'os' ? 'os' : 'vendas';
                $res = maposApiRequest($db, $cfg, $ctxFull, 'DELETE', "{$plural}/{$id}");
                if (!$res['ok']) {
                    // Limites da APIv2/base: cobrança ativa bloqueia;
                    // OS com fatura já baixada bloqueia; venda/OS
                    // faturada só bloqueia com o controle de edição
                    // ligado (admin pode excluir com ele desligado —
                    // verificado em teste). A mensagem da base vai
                    // na íntegra.
                    $erro = $rotulo . ' não apagado: a base recusou a exclusão (HTTP '
                        . $res['status'] . ')' . transferirErroApiDetalhe($res)
                        . '. O registro continua nesta base.';
                } else {
                    // Vínculos próprios dos módulos (a API já removeu
                    // itens/anexos/anotações/histórico e a fatura).
                    if (pdvTabelaExiste($conn, "{$p}equipamentos_vinculos")) {
                        equipDbExec($conn, "DELETE FROM `{$p}equipamentos_vinculos`
                            WHERE vinculo_tipo = ? AND vinculo_id = ?", [$tipo, $id]);
                        $avisos[] = 'Vínculos de equipamentos com o registro removidos '
                            . '(os equipamentos continuam cadastrados).';
                    }
                    if ($tipo === 'os' && pdvTabelaExiste($conn, "{$p}bancada_os_importadas")) {
                        equipDbExec($conn, "DELETE FROM `{$p}bancada_os_importadas`
                            WHERE os_id = ?", [$id]);
                    }
                    $pedidosOrigem = pdvTabelaExiste($conn, "{$p}pedidos")
                        ? equipDbOne($conn, "SELECT COUNT(*) AS total FROM `{$p}pedidos`
                              WHERE origem_tipo = ? AND origem_id = ?", [$tipo, $id])
                        : null;
                    if ($pedidosOrigem && (int)$pedidosOrigem['total'] > 0) {
                        $avisos[] = (int)$pedidosOrigem['total'] . ' pedido(s) tinham este '
                            . 'registro como origem e foram mantidos (origem fica só no histórico deles).';
                    }
                    $confere = maposApiRequest($db, $cfg, $ctxFull, 'GET', "{$plural}/{$id}");
                    if ($confere['ok']) {
                        $erro = $rotulo . ': a base aceitou a exclusão mas o registro '
                            . 'ainda responde na API; confira manualmente.';
                    }
                }
            }
            if ($erro !== null) {
                $erros++;
                transferirAuditar($conn, $p, 'excluir_apos_exportar', 'recusado',
                    $erro . ' Pacote ' . $uuid . ', usuário #' . $usuarioId
                    . ($usuarioNome !== '' ? ' (' . $usuarioNome . ')' : '') . '.',
                    $uuid, $tipo, $id, $usuarioId ?: null);
                $resultados[] = ['tipo' => $tipo, 'id' => $id, 'status' => 'erro',
                                 'mensagem' => $erro, 'avisos' => $avisos];
                continue;
            }
            $apagados++;
            equipDbExec($conn, "UPDATE `{$p}transferir_pacotes`
                SET status = 'exportado_e_excluido',
                    detalhe = CONCAT(COALESCE(detalhe,''), ?)
                WHERE id = ?",
                [' Apagado após exportar em ' . date('Y-m-d H:i:s')
                 . ' pelo usuário #' . $usuarioId
                 . ($usuarioNome !== '' ? ' (' . $usuarioNome . ')' : '')
                 . ' (pacote ' . $uuid . ').',
                 (int)$exportacao['id']]);
            transferirAuditar($conn, $p, 'excluir_apos_exportar',
                $avisos ? 'sucesso_com_avisos' : 'sucesso',
                $rotulo . ' apagado após exportação confirmada (pacote ' . $uuid
                . ', cliente "' . (string)($exportacao['cliente_nome'] ?? '')
                . '", valor ' . (int)$exportacao['valor_centavos'] . ' centavos) pelo usuário #'
                . $usuarioId . ($usuarioNome !== '' ? ' (' . $usuarioNome . ')' : '')
                . ' em ' . date('Y-m-d H:i:s') . '.'
                . ($avisos ? ' ' . implode(' ', $avisos) : ''),
                $uuid, $tipo, $id, $usuarioId ?: null);
            $resultados[] = ['tipo' => $tipo, 'id' => $id, 'status' => 'apagado',
                'mensagem' => $rotulo . ' apagado desta base (exportação no pacote '
                    . $uuid . ' registrada na auditoria).',
                'avisos' => $avisos];
        }
        return [200, [
            'pacote_uuid' => $uuid,
            'apagados' => $apagados, 'erros' => $erros,
            'resultados' => $resultados,
            'mensagem' => $apagados . ' registro(s) apagado(s) após exportar'
                . ($erros ? '; ' . $erros . ' não apagado(s) — veja o resultado por registro.' : '.'),
        ]];
    }


    case 'transferir/desfazer_importacao': {
        // Desfazer importação: apaga o que ESTE pacote importou
        // nesta base (status importado), com confirmação forte.
        // Trava (não apaga) registro já faturado/convertido aqui:
        // estorno é manual/guiado, nunca apagar por cima de
        // financeiro/estoque já gerado.
        $uuid = trim((string)($body['pacote_uuid'] ?? ''));
        if (!preg_match('/^[0-9a-fA-F-]{36}$/', $uuid)) {
            return $err('Informe o pacote importado (UUID) para desfazer.');
        }
        if (trim((string)($body['confirmacao'] ?? '')) !== 'DESFAZER' || empty($body['ciente'])) {
            return $err('Confirmação forte incompleta: marque a ciência e digite DESFAZER. Nada foi apagado.',
                422, 'CONFIRMACAO_FRACA');
        }
        $linhas = equipDbAll($conn, "SELECT * FROM `{$p}transferir_pacotes`
            WHERE pacote_uuid = ? AND direcao = 'importacao' AND status = 'importado'
            ORDER BY id", [$uuid]);
        if (!$linhas) {
            return $err('Nenhum registro importado deste pacote para desfazer (já desfeito ou pacote de outra base).',
                404, 'NADA_PARA_DESFAZER');
        }
        $resultados = [];
        $desfeitos = 0;
        $travados = 0;
        foreach ($linhas as $linha) {
            $tipo = (string)$linha['tipo'];
            $destinoId = (int)$linha['destino_id'];
            $rotulo = transferirRotuloTipo($tipo) . ' nº ' . $destinoId;
            $trava = null;
            $erro = null;
            if ($tipo === 'pedido') {
                ensurePedidosBancadaSchema($conn, $p);
                $pedido = equipDbOne($conn, "SELECT * FROM `{$p}pedidos` WHERE id = ? LIMIT 1",
                    [$destinoId]);
                if (!$pedido) {
                    $erro = $rotulo . ' não existe mais nesta base.';
                } elseif (!empty($pedido['faturado_em']) || pedidoJaConvertido($pedido)) {
                    $trava = $rotulo . ' já foi '
                        . (!empty($pedido['faturado_em']) ? 'faturado' : 'convertido')
                        . ' nesta base: desfazer apagaria financeiro/estoque já gerado. '
                        . 'Estorne/cancele o faturamento ou a conversão primeiro e tente de novo.';
                } else {
                    $conn->query('START TRANSACTION');
                    try {
                        equipDbExec($conn, "DELETE FROM `{$p}pedidos_trocas` WHERE pedido_id = ?", [$destinoId]);
                        equipDbExec($conn, "DELETE FROM `{$p}pedidos_itens` WHERE pedido_id = ?", [$destinoId]);
                        equipDbExec($conn, "DELETE FROM `{$p}pedidos` WHERE id = ?", [$destinoId]);
                        $conn->query('COMMIT');
                    } catch (Throwable $e) {
                        $conn->query('ROLLBACK');
                        $erro = 'Falha ao apagar o pedido: ' . $e->getMessage();
                    }
                }
            } else {
                $plural = $tipo === 'os' ? 'os' : 'vendas';
                $atual = maposApiRequest($db, $cfg, $ctxFull, 'GET', "{$plural}/{$destinoId}");
                if (!$atual['ok']) {
                    $erro = $rotulo . ' não existe mais nesta base.';
                } elseif (!empty(transferirApiData($atual)['faturado'])) {
                    $trava = $rotulo . ' já foi faturado nesta base: desfazer apagaria '
                        . 'financeiro/estoque já gerado. Estorne o faturamento primeiro '
                        . '(financeiro da base) e tente de novo.';
                } else {
                    $res = maposApiRequest($db, $cfg, $ctxFull, 'DELETE', "{$plural}/{$destinoId}");
                    if (!$res['ok']) {
                        $erro = $rotulo . ' não apagado: a base recusou a exclusão (HTTP '
                            . $res['status'] . ')' . transferirErroApiDetalhe($res) . '.';
                    } elseif (pdvTabelaExiste($conn, "{$p}equipamentos_vinculos")) {
                        equipDbExec($conn, "DELETE FROM `{$p}equipamentos_vinculos`
                            WHERE vinculo_tipo = ? AND vinculo_id = ?", [$tipo, $destinoId]);
                    }
                }
            }
            if ($trava !== null) {
                $travados++;
                transferirAuditar($conn, $p, 'desfazer_importacao', 'recusado', $trava,
                    $uuid, $tipo, $destinoId, $usuarioId ?: null);
                $resultados[] = ['tipo' => $tipo, 'destino_id' => $destinoId,
                    'status' => 'travado', 'mensagem' => $trava];
                continue;
            }
            if ($erro !== null) {
                transferirAuditar($conn, $p, 'desfazer_importacao', 'recusado', $erro,
                    $uuid, $tipo, $destinoId, $usuarioId ?: null);
                $resultados[] = ['tipo' => $tipo, 'destino_id' => $destinoId,
                    'status' => 'erro', 'mensagem' => $erro];
                continue;
            }
            $desfeitos++;
            equipDbExec($conn, "UPDATE `{$p}transferir_pacotes`
                SET status = 'importacao_desfeita',
                    detalhe = CONCAT(COALESCE(detalhe,''), ?)
                WHERE id = ?",
                [' Importação desfeita em ' . date('Y-m-d H:i:s')
                 . ' pelo usuário #' . $usuarioId . '.', (int)$linha['id']]);
            transferirAuditar($conn, $p, 'desfazer_importacao', 'sucesso',
                $rotulo . ' apagado ao desfazer a importação do pacote ' . $uuid . '.',
                $uuid, $tipo, $destinoId, $usuarioId ?: null);
            $resultados[] = ['tipo' => $tipo, 'destino_id' => $destinoId,
                'status' => 'desfeito',
                'mensagem' => $rotulo . ' apagado (importação desfeita).'];
        }
        return [200, [
            'pacote_uuid' => $uuid, 'desfeitos' => $desfeitos, 'travados' => $travados,
            'resultados' => $resultados,
            'mensagem' => $desfeitos . ' registro(s) desfeito(s)'
                . ($travados ? '; ' . $travados . ' travado(s) por já ter faturamento/conversão — veja o motivo por registro.' : '.')
                . ' Reimportar o mesmo pacote volta a importar os desfeitos.',
        ]];
    }

    case 'transferir/pacote_baixar': {
        // Rebaixar a cópia guardada no Painel. Permissão conforme a
        // direção registrada no histórico desta base.
        $uuid = trim((string)($body['pacote_uuid'] ?? ''));
        $caminho = transferirPacoteGuardadoCaminho($instId, $uuid);
        if ($caminho === null || !is_file($caminho)) {
            return $err('Cópia deste pacote não está guardada no Painel (pacote antigo, '
                . 'retenção vencida ou histórico desligado nas configurações).',
                404, 'PACOTE_NAO_GUARDADO');
        }
        $registroHist = equipDbOne($conn, "SELECT direcao FROM `{$p}transferir_pacotes`
            WHERE pacote_uuid = ? ORDER BY id LIMIT 1", [$uuid]);
        if (!$registroHist) {
            return $err('Pacote não consta no histórico desta base.', 404, 'PACOTE_NAO_GUARDADO');
        }
        $acaoNecessaria = ($registroHist['direcao'] ?? '') === 'importacao' ? 'importar' : 'exportar';
        if (empty($permsTransferir[$acaoNecessaria])) {
            return [403, ['code' => 'FORBIDDEN',
                'message' => 'Sem permissão para rebaixar este pacote (' . $acaoNecessaria . ').']];
        }
        $binario = (string)file_get_contents($caminho);
        transferirAuditar($conn, $p, 'pacote_baixar', 'sucesso',
            'Cópia do pacote ' . $uuid . ' rebaixada do histórico (' . strlen($binario) . ' bytes).',
            $uuid, null, null, $usuarioId ?: null);
        return [200, [
            'nome_arquivo' => 'pacote-' . substr(strtolower($uuid), 0, 8) . '.edg',
            'pacote_uuid' => $uuid, 'tamanho' => strlen($binario),
            'pacote_base64' => base64_encode($binario),
        ]];
    }

    case 'transferir/historico': {
        $limite = max(1, min(200, (int)($query['limite'] ?? 50)));
        $pacotes = [];
        foreach (equipDbAll($conn, "SELECT * FROM `{$p}transferir_pacotes`
                     ORDER BY id DESC LIMIT {$limite}") as $row) {
            $pacotes[] = [
                'id' => (int)$row['id'], 'pacote_uuid' => (string)$row['pacote_uuid'],
                'direcao' => (string)$row['direcao'], 'tipo' => (string)$row['tipo'],
                'origem_instalacao' => $row['origem_instalacao'] ?? null,
                'origem_id' => isset($row['origem_id']) ? (int)$row['origem_id'] : null,
                'destino_id' => isset($row['destino_id']) && $row['destino_id'] !== null ? (int)$row['destino_id'] : null,
                'registro_chave' => $row['registro_chave'] ?? '',
                'cliente_nome' => $row['cliente_nome'] ?? null,
                'valor_centavos' => (int)$row['valor_centavos'],
                'status' => (string)$row['status'], 'detalhe' => $row['detalhe'] ?? null,
                'criado_em' => (string)$row['criado_em'],
                'pode_baixar' => ($caminhoHist = transferirPacoteGuardadoCaminho(
                        $instId, (string)$row['pacote_uuid'])) !== null && is_file($caminhoHist),
                'pode_desfazer' => (string)$row['direcao'] === 'importacao'
                    && (string)$row['status'] === 'importado'
                    && !empty($permsTransferir['apagar']),
            ];
        }
        return [200, ['pacotes' => $pacotes]];
    }

    case 'transferir/relatorios': {
        $dias = max(1, min(3650, (int)($query['dias'] ?? 30)));
        $inicio = date('Y-m-d 00:00:00', strtotime('-' . ($dias - 1) . ' days'));
        $porDirecaoStatus = [];
        foreach (equipDbAll($conn, "SELECT direcao, status, COUNT(*) AS total,
                        COALESCE(SUM(valor_centavos),0) AS valor
                     FROM `{$p}transferir_pacotes` WHERE criado_em >= ?
                     GROUP BY direcao, status ORDER BY direcao, status", [$inicio]) as $row) {
            $porDirecaoStatus[] = ['direcao' => (string)$row['direcao'],
                                   'status' => (string)$row['status'],
                                   'total' => (int)$row['total'],
                                   'valor_centavos' => (int)$row['valor']];
        }
        $porTipo = [];
        foreach (equipDbAll($conn, "SELECT tipo, direcao, COUNT(*) AS total,
                        COALESCE(SUM(valor_centavos),0) AS valor
                     FROM `{$p}transferir_pacotes` WHERE criado_em >= ?
                     GROUP BY tipo, direcao ORDER BY tipo, direcao", [$inicio]) as $row) {
            $porTipo[] = ['tipo' => (string)$row['tipo'], 'direcao' => (string)$row['direcao'],
                          'total' => (int)$row['total'],
                          'valor_centavos' => (int)$row['valor']];
        }
        $porOrigem = [];
        foreach (equipDbAll($conn, "SELECT COALESCE(NULLIF(origem_instalacao,''),'(esta base)') AS origem,
                        direcao, COUNT(*) AS total
                     FROM `{$p}transferir_pacotes` WHERE criado_em >= ?
                     GROUP BY origem, direcao ORDER BY total DESC LIMIT 20", [$inicio]) as $row) {
            $porOrigem[] = ['origem' => (string)$row['origem'],
                            'direcao' => (string)$row['direcao'],
                            'total' => (int)$row['total']];
        }
        $auditoria = [];
        $recusas = 0;
        foreach (equipDbAll($conn, "SELECT status, COUNT(*) AS total
                     FROM `{$p}transferir_auditoria` WHERE criado_em >= ?
                     GROUP BY status", [$inicio]) as $row) {
            $auditoria[(string)$row['status']] = (int)$row['total'];
            if ($row['status'] === 'recusado') $recusas = (int)$row['total'];
        }
        $ultimasRecusas = [];
        foreach (equipDbAll($conn, "SELECT acao, tipo, referencia_id, detalhe, criado_em
                     FROM `{$p}transferir_auditoria`
                     WHERE status = 'recusado' AND criado_em >= ?
                     ORDER BY id DESC LIMIT 20", [$inicio]) as $row) {
            $ultimasRecusas[] = ['acao' => (string)$row['acao'],
                                 'tipo' => $row['tipo'] ?? null,
                                 'referencia_id' => isset($row['referencia_id']) && $row['referencia_id'] !== null
                                     ? (int)$row['referencia_id'] : null,
                                 'detalhe' => (string)($row['detalhe'] ?? ''),
                                 'criado_em' => (string)$row['criado_em']];
        }
        // Exclusões após exportar (auditoria) + pacotes distintos.
        $exclusoes = equipDbOne($conn, "SELECT
                SUM(acao='excluir_apos_exportar' AND status IN ('sucesso','sucesso_com_avisos')) AS apagados,
                SUM(acao='excluir_apos_exportar' AND status='recusado') AS recusadas
             FROM `{$p}transferir_auditoria` WHERE criado_em >= ?", [$inicio]) ?: [];
        $ultimasExclusoes = [];
        foreach (equipDbAll($conn, "SELECT acao, pacote_uuid, tipo, referencia_id,
                        status, detalhe, usuario_id, criado_em
                     FROM `{$p}transferir_auditoria`
                     WHERE acao = 'excluir_apos_exportar' AND criado_em >= ?
                     ORDER BY id DESC LIMIT 20", [$inicio]) as $row) {
            $ultimasExclusoes[] = [
                'pacote_uuid' => $row['pacote_uuid'] ?? null,
                'tipo' => $row['tipo'] ?? null,
                'referencia_id' => isset($row['referencia_id']) && $row['referencia_id'] !== null
                    ? (int)$row['referencia_id'] : null,
                'status' => (string)$row['status'],
                'detalhe' => (string)($row['detalhe'] ?? ''),
                'usuario_id' => isset($row['usuario_id']) && $row['usuario_id'] !== null
                    ? (int)$row['usuario_id'] : null,
                'criado_em' => (string)$row['criado_em']];
        }
        $porAcao = [];
        foreach (equipDbAll($conn, "SELECT acao, status, COUNT(*) AS total
                     FROM `{$p}transferir_auditoria` WHERE criado_em >= ?
                     GROUP BY acao, status ORDER BY acao, status", [$inicio]) as $row) {
            $porAcao[] = ['acao' => (string)$row['acao'], 'status' => (string)$row['status'],
                          'total' => (int)$row['total']];
        }
        $totais = equipDbOne($conn, "SELECT
                SUM(direcao='exportacao') AS exportacoes,
                SUM(direcao='importacao') AS importacoes,
                COUNT(DISTINCT pacote_uuid) AS pacotes,
                COALESCE(SUM(CASE WHEN direcao='exportacao' THEN valor_centavos ELSE 0 END),0) AS valor_exportado,
                COALESCE(SUM(CASE WHEN direcao='importacao' THEN valor_centavos ELSE 0 END),0) AS valor_importado
             FROM `{$p}transferir_pacotes` WHERE criado_em >= ?", [$inicio]) ?: [];
        return [200, [
            'dias' => $dias, 'inicio' => substr($inicio, 0, 10),
            'totais' => [
                'exportacoes' => (int)($totais['exportacoes'] ?? 0),
                'importacoes' => (int)($totais['importacoes'] ?? 0),
                'valor_exportado_centavos' => (int)($totais['valor_exportado'] ?? 0),
                'valor_importado_centavos' => (int)($totais['valor_importado'] ?? 0),
                'recusas' => $recusas,
                'exclusoes' => (int)($exclusoes['apagados'] ?? 0),
                'exclusoes_recusadas' => (int)($exclusoes['recusadas'] ?? 0),
                'pacotes' => (int)($totais['pacotes'] ?? 0),
            ],
            'por_direcao_status' => $porDirecaoStatus,
            'por_tipo' => $porTipo,
            'por_origem_destino' => $porOrigem,
            'auditoria_por_status' => $auditoria,
            'ultimas_recusas' => $ultimasRecusas,
            'ultimas_exclusoes' => $ultimasExclusoes,
            'auditoria_por_acao' => $porAcao,
        ]];
    }
    }
    } catch (Throwable $e) {
        return [500, ['code' => 'INTERNAL', 'message' => 'Erro tratado no Painel: ' . $e->getMessage()]];
    } finally {
        $conn->close();
    }
    return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de Importar / Exportar não encontrada.']];
}
