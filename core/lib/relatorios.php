<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: relatorios
 * Relatórios centralizados (catálogo, layouts, geradores, API).
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */



/* =====================================================================
 * Relatórios Avançado (módulo mapos-relatorios v1.0.0)
 *
 * Rotas relatorios/* da API de módulos: catalogo (registro declarativo
 * de relatórios + opções de filtro), gerar (um relatório com filtros)
 * e config. A tela do módulo é só apresentação (tabela/gráfico/CSV/
 * impressão a partir da definição declarada); nenhum dado transita
 * fora do Painel e a chave nunca vai ao navegador.
 *
 * EXCEÇÃO DOCUMENTADA — leitura agregada direta no banco da base,
 * somente pelo Painel, somente SELECT: a APIv2 da base expõe apenas
 * listagens paginadas (clientes/produtos/os/vendas) sem agregação,
 * sem itens agregados por produto, sem forma de pagamento
 * (lancamentos.forma_pgto) e sem histórico de status da OS. Agregar
 * relatório paginando a API e detalhando registro a registro seria
 * inviável e ainda assim incompleto (forma de pagamento não existe
 * na API). Por isso, no mesmo espírito da exceção de Equipamentos
 * (docs/EQUIPAMENTOS-BACKEND.md), o Painel lê de forma agregada e
 * controlada as tabelas nativas vendas, itens_de_vendas, produtos,
 * clientes, usuarios, lancamentos, os, os_status e os_historico:
 * colunas conferidas via INFORMATION_SCHEMA antes do SQL
 * (equipColunas), valores sempre por bind, nenhuma escrita em tabela
 * nativa, nenhuma tabela própria. Se a APIv2 ganhar agregações
 * (produtos mais vendidos, vendas por forma, OS por status/tempo,
 * estoque parado, clientes), esta leitura direta deve ser removida e
 * as rotas passam a usar a API. Ver docs/RELATORIOS-BACKEND.md.
 *
 * Valores monetários sempre em CENTAVOS (inteiro) nas respostas;
 * percentuais com 1 casa decimal. Venda válida = faturada e não
 * cancelada (canceladas só entram se a configuração
 * incluir_canceladas estiver ligada). Limite de linhas por relatório
 * configurável (limite_linhas, teto 1000) — agregação é no banco,
 * não há paginação de listagem da API envolvida.
 * ===================================================================== */

/** Config padrão do módulo Relatórios (espelha o configSchema). */
function relatoriosConfigPadrao(): array {
    return [
        // Centralizar relatórios dos demais módulos (configuração
        // DO módulo Relatórios, Extras → Configurações → Relatórios):
        // ligado = relatórios de todos só na tela de Relatórios e o
        // botão/tela some de dentro de cada módulo; desligado (ou
        // Relatórios não instalado) = cada módulo mostra os seus.
        'centralizar_relatorios' => true,
        'periodo_padrao_dias' => 30,
        'limite_linhas' => 100,
        'dias_estoque_parado' => 60,
        'dias_cliente_inativo' => 90,
        'incluir_canceladas' => false,
        'themeMode' => 'auto',
        // Layout do relatório (editor só-admin, v1.1.4 do módulo):
        // cabeçalho/rodapé com placeholders {{...}} resolvidos na tela,
        // impressão e exportações. Salvo como config do módulo no
        // Painel (ext_module_config_values + auditoria).
        'layout_cabecalho' => "{{empresa}}\n{{relatorio}} — {{periodo}}",
        'layout_rodape' => 'Gerado em {{data_hora}} por {{usuario}} · Página {{pagina}} de {{paginas}} · {{total_linhas}} linha(s)',
        'layout_alinhamento_cabecalho' => 'centro',
        'layout_alinhamento_rodape' => 'centro',
        'layout_fonte_tamanho' => 13,
        'layout_mostrar_logo' => true,
        'layout_logo_posicao' => 'esquerda',
        'layout_mostrar_linha' => true,
    ];
}

/** Layout efetivo a partir da config (normalizado/clampado). */
function relatoriosLayoutDeConfig(array $config): array {
    $padrao = relatoriosConfigPadrao();
    $alinha = fn($v) => in_array($v, ['esquerda', 'centro', 'direita'], true) ? $v : 'centro';
    return [
        'cabecalho' => mb_substr((string)($config['layout_cabecalho'] ?? $padrao['layout_cabecalho']), 0, 2000),
        'rodape' => mb_substr((string)($config['layout_rodape'] ?? $padrao['layout_rodape']), 0, 2000),
        'alinhamento_cabecalho' => $alinha((string)($config['layout_alinhamento_cabecalho'] ?? 'centro')),
        'alinhamento_rodape' => $alinha((string)($config['layout_alinhamento_rodape'] ?? 'centro')),
        'fonte_tamanho' => max(9, min(22, (int)($config['layout_fonte_tamanho'] ?? 13))),
        'mostrar_logo' => !empty($config['layout_mostrar_logo']),
        'logo_posicao' => in_array(($config['layout_logo_posicao'] ?? ''), ['esquerda', 'centro', 'direita'], true)
            ? (string)$config['layout_logo_posicao'] : 'esquerda',
        'mostrar_linha' => !empty($config['layout_mostrar_linha']),
    ];
}

/** Campos clicáveis do editor de layout (placeholder => rótulo/grupo). */
function relatoriosLayoutPlaceholders(): array {
    return [
        ['chave' => 'empresa', 'rotulo' => 'Empresa (razão social)', 'grupo' => 'Empresa'],
        ['chave' => 'documento', 'rotulo' => 'CNPJ/CPF', 'grupo' => 'Empresa'],
        ['chave' => 'inscricao_estadual', 'rotulo' => 'Inscrição estadual', 'grupo' => 'Empresa'],
        ['chave' => 'endereco', 'rotulo' => 'Endereço completo', 'grupo' => 'Empresa'],
        ['chave' => 'rua', 'rotulo' => 'Rua', 'grupo' => 'Empresa'],
        ['chave' => 'numero', 'rotulo' => 'Número', 'grupo' => 'Empresa'],
        ['chave' => 'bairro', 'rotulo' => 'Bairro', 'grupo' => 'Empresa'],
        ['chave' => 'cidade', 'rotulo' => 'Cidade', 'grupo' => 'Empresa'],
        ['chave' => 'uf', 'rotulo' => 'UF', 'grupo' => 'Empresa'],
        ['chave' => 'cep', 'rotulo' => 'CEP', 'grupo' => 'Empresa'],
        ['chave' => 'telefone', 'rotulo' => 'Telefone', 'grupo' => 'Empresa'],
        ['chave' => 'email', 'rotulo' => 'E-mail', 'grupo' => 'Empresa'],
        ['chave' => 'logo', 'rotulo' => 'Logo (imagem)', 'grupo' => 'Empresa'],
        ['chave' => 'relatorio', 'rotulo' => 'Nome do relatório', 'grupo' => 'Relatório'],
        ['chave' => 'descricao', 'rotulo' => 'Descrição do relatório', 'grupo' => 'Relatório'],
        ['chave' => 'periodo', 'rotulo' => 'Período', 'grupo' => 'Relatório'],
        ['chave' => 'inicio', 'rotulo' => 'Data inicial', 'grupo' => 'Relatório'],
        ['chave' => 'fim', 'rotulo' => 'Data final', 'grupo' => 'Relatório'],
        ['chave' => 'filtros', 'rotulo' => 'Filtros aplicados', 'grupo' => 'Relatório'],
        ['chave' => 'total_linhas', 'rotulo' => 'Total de linhas', 'grupo' => 'Relatório'],
        ['chave' => 'resumo', 'rotulo' => 'Resumo (texto)', 'grupo' => 'Relatório'],
        ['chave' => 'data', 'rotulo' => 'Data de geração', 'grupo' => 'Geração'],
        ['chave' => 'hora', 'rotulo' => 'Hora de geração', 'grupo' => 'Geração'],
        ['chave' => 'data_hora', 'rotulo' => 'Data e hora de geração', 'grupo' => 'Geração'],
        ['chave' => 'usuario', 'rotulo' => 'Usuário que gerou', 'grupo' => 'Geração'],
        ['chave' => 'pagina', 'rotulo' => 'Página atual', 'grupo' => 'Paginação'],
        ['chave' => 'paginas', 'rotulo' => 'Total de páginas', 'grupo' => 'Paginação'],
        ['chave' => 'base', 'rotulo' => 'Nome da base/instalação', 'grupo' => 'Sistema'],
        ['chave' => 'painel_versao', 'rotulo' => 'Versão do Painel', 'grupo' => 'Sistema'],
        ['chave' => 'modulo_versao', 'rotulo' => 'Versão do módulo Relatórios', 'grupo' => 'Sistema'],
    ];
}

/**
 * Dados da empresa (emitente) lidos pelo Painel da base — nunca pelo
 * módulo. Tabela/colunas conferidas; sem emitente, cai p/ o nome da
 * instalação e campos vazios (placeholder resolve p/ vazio, sem erro).
 */
/**
 * Dados da empresa já cadastrados na base (emitente do MapOS):
 * nome, documento, telefone, WhatsApp, e-mail, endereço completo,
 * cidade/UF/CEP, logo e URL. Fonte única p/ pré-preencher campo
 * de módulo que hoje pede manual o que o sistema já sabe
 * (endereço de saída da entrega, comprovante do PDV, nome na TV,
 * cidade do clima, contato do Site...). Só preenche vazio: escolha
 * manual salva nunca é sobrescrita por quem chama.
 */
function pmEmpresaBase(LocalDbAdapter $db, int $installationId): array {
    $empresa = ['nome' => '', 'documento' => '', 'telefone' => '',
        'whatsapp' => '', 'email' => '', 'endereco' => '', 'rua' => '',
        'numero' => '', 'bairro' => '', 'cidade' => '', 'uf' => '',
        'cep' => '', 'logo' => '', 'logo_url' => '', 'url' => ''];
    try {
        $inst = frenteCDbOne($db,
            'SELECT * FROM ext_installations WHERE id = ? LIMIT 1',
            'i', [$installationId]) ?: [];
        $empresa['nome'] = trim((string)($inst['name'] ?? ''));
        $empresa['url'] = rtrim(trim((string)($inst['url'] ?? '')), '/');
        $conn = $inst && function_exists('baseDbConnection')
            ? baseDbConnection($inst) : null;
        if ($conn) {
            try {
                $e = relatoriosEmpresa($conn, $inst);
                foreach (['nome', 'documento', 'telefone', 'email',
                    'endereco', 'rua', 'numero', 'bairro', 'cidade',
                    'uf', 'cep'] as $k) {
                    if (trim((string)($e[$k] ?? '')) !== '') {
                        $empresa[$k] = trim((string)$e[$k]);
                    }
                }
                $empresa['logo'] = (string)($e['logo_url'] ?? '');
                $empresa['logo_url'] = $empresa['logo'];
                if (function_exists('equipColunas') && function_exists('pdvDbOne')) {
                    $cols = equipColunas($conn, 'emitente');
                    foreach (['whatsapp', 'celular'] as $col) {
                        if (isset($cols[$col])) {
                            $row = pdvDbOne($conn,
                                'SELECT ' . $cols[$col] . ' AS v FROM emitente ORDER BY 1 LIMIT 1');
                            if ($row && trim((string)($row['v'] ?? '')) !== '') {
                                $empresa['whatsapp'] = trim((string)$row['v']);
                                break;
                            }
                        }
                    }
                }
            } finally {
                $conn->close();
            }
        }
    } catch (Throwable $e) {
        // Pré-preenchimento é acessório: sem base, volta o que há.
    }
    if ($empresa['whatsapp'] === '') $empresa['whatsapp'] = $empresa['telefone'];
    return $empresa;
}

function relatoriosEmpresa(mysqli|PmBaseDb $conn, array $inst): array {
    $empresa = [
        'nome' => trim((string)($inst['name'] ?? '')), 'documento' => '',
        'inscricao_estadual' => '', 'telefone' => '', 'email' => '',
        'cep' => '', 'rua' => '', 'numero' => '', 'bairro' => '',
        'cidade' => '', 'uf' => '', 'endereco' => '', 'logo_url' => '',
    ];
    try {
        $cols = equipColunas($conn, 'emitente');
        if ($cols) {
            $mapa = ['nome' => 'nome', 'documento' => 'cnpj', 'inscricao_estadual' => 'ie',
                'telefone' => 'telefone', 'email' => 'email', 'cep' => 'cep', 'rua' => 'rua',
                'numero' => 'numero', 'bairro' => 'bairro', 'cidade' => 'cidade',
                'uf' => 'uf', 'logo_url' => 'url_logo'];
            if (!isset($cols['uf']) && isset($cols['estado'])) $mapa['uf'] = 'estado';
            $sel = [];
            foreach ($mapa as $destino => $coluna) {
                if (isset($cols[strtolower($coluna)])) $sel[] = $cols[strtolower($coluna)] . ' AS ' . $destino;
            }
            if ($sel) {
                $row = relDbOne($conn, 'SELECT ' . implode(', ', $sel) . ' FROM emitente ORDER BY 1 LIMIT 1');
                if ($row) {
                    foreach ($empresa as $k => $v) {
                        if (isset($row[$k]) && trim((string)$row[$k]) !== '') $empresa[$k] = trim((string)$row[$k]);
                    }
                }
            }
        }
    } catch (Throwable $e) {
        // Sem emitente legível: layout usa o nome da instalação.
    }
    $partes = array_filter([
        trim($empresa['rua'] . ($empresa['numero'] !== '' ? ', ' . $empresa['numero'] : '')),
        $empresa['bairro'],
        trim($empresa['cidade'] . ($empresa['uf'] !== '' ? '/' . $empresa['uf'] : '')),
        $empresa['cep'] !== '' ? 'CEP ' . $empresa['cep'] : '',
    ]);
    $empresa['endereco'] = implode(' · ', $partes);
    // Logo relativo vira absoluto na URL da base (p/ tela/impressão/XLS).
    $logo = trim($empresa['logo_url']);
    if ($logo !== '' && !preg_match('#^(https?:)?//#i', $logo) && !str_starts_with($logo, 'data:')) {
        $base = rtrim((string)($inst['url'] ?? ''), '/');
        if ($base !== '') $empresa['logo_url'] = $base . '/' . ltrim($logo, '/');
    }
    return $empresa;
}

/**
 * Sem duplicação (regra do Edgar): o resumo (cards) é a fonte dos
 * totais; o detalhe não repete o mesmo valor. Remove do gráfico os
 * itens já exibidos na tabela (mesmo rótulo+valor de uma linha),
 * tabelas extras idênticas à principal e linhas de detalhe que são
 * só o total já presente no resumo (mesmo rótulo normalizado+valor).
 * Devolve também o que foi ocultado, p/ auditoria/teste.
 */
function relatoriosSemDuplicacao(array $resultado, array $def): array {
    $norm = fn($v) => mb_strtolower(trim(preg_replace('/\s+/', ' ', (string)$v)));
    $resumoChaves = [];
    foreach ((array)($resultado['resumo'] ?? []) as $item) {
        $resumoChaves[$norm($item['label'] ?? '') . '|' . (string)($item['valor'] ?? '')] = true;
    }
    $colunas = (array)($def['colunas'] ?? []);
    $rotuloKey = $colunas[0]['key'] ?? null;
    $ocultos = [];
    $filtrarLinhas = function (array $linhas, array $cols, string $origem) use ($norm, $resumoChaves, &$ocultos) {
        if (!$linhas || count($linhas) < 2) return $linhas; // linha única é o detalhe pedido
        $saida = [];
        foreach ($linhas as $linha) {
            $rotulo = $norm($linha[$cols[0]['key'] ?? ''] ?? '');
            $duplicada = false;
            foreach ($cols as $c) {
                $chave = $norm($c['label'] ?? '') . '|' . (string)($linha[$c['key']] ?? '');
                if (isset($resumoChaves[$chave]) && str_contains($rotulo, 'total')) { $duplicada = true; break; }
            }
            if ($duplicada) { $ocultos[] = $origem . ': linha de total já no resumo'; continue; }
            $saida[] = $linha;
        }
        return $saida;
    };
    $resultado['linhas'] = $filtrarLinhas((array)($resultado['linhas'] ?? []), $colunas, 'tabela');
    // Gráfico: barras são visualização; o valor numérico já está na
    // tabela — marca p/ a tela não repetir o número ao lado da barra.
    if (!empty($resultado['grafico']['itens'])) {
        $resultado['grafico']['ocultar_valores'] = true;
        $ocultos[] = 'grafico: valores já na tabela';
    }
    $extras = [];
    $assinaturaPrincipal = md5(json_encode([$colunas, $resultado['linhas']]));
    foreach ((array)($resultado['extras'] ?? []) as $extra) {
        $extra['linhas'] = $filtrarLinhas((array)($extra['linhas'] ?? []),
            (array)($extra['colunas'] ?? []), 'extra ' . (string)($extra['titulo'] ?? ''));
        if (md5(json_encode([$extra['colunas'] ?? [], $extra['linhas']])) === $assinaturaPrincipal) {
            $ocultos[] = 'extra idêntica à tabela principal: ' . (string)($extra['titulo'] ?? '');
            continue;
        }
        $extras[] = $extra;
    }
    $resultado['extras'] = $extras;
    $resultado['deduplicacao'] = ['ocultos' => $ocultos];
    return $resultado;
}

/** Salva o layout (config do módulo no Painel + auditoria). Só admin. */
function relatoriosSalvarLayout(LocalDbAdapter $db, array $inst, array $layout, array $usuario): array {
    ensureModuleConfigSchema($db);
    $valores = [
        'layout_cabecalho' => $layout['cabecalho'],
        'layout_rodape' => $layout['rodape'],
        'layout_alinhamento_cabecalho' => $layout['alinhamento_cabecalho'],
        'layout_alinhamento_rodape' => $layout['alinhamento_rodape'],
        'layout_fonte_tamanho' => $layout['fonte_tamanho'],
        'layout_mostrar_logo' => $layout['mostrar_logo'],
        'layout_logo_posicao' => $layout['logo_posicao'],
        'layout_mostrar_linha' => $layout['mostrar_linha'],
    ];
    $instId = (int)($inst['id'] ?? 0);
    $slug = 'mapos-relatorios';
    $antigos = moduleConfigStoredValues($db, $instId, $slug);
    $updatedBy = trim((string)($usuario['nome'] ?? '')) ?: 'admin da base';
    foreach ($valores as $key => $value) {
        $valueJson = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($db->driver === 'sqlite') {
            $st = $db->prepare('INSERT INTO ext_module_config_values (installation_id, module_slug, config_key, value_json, updated_by, updated_at)
                VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
                ON CONFLICT(installation_id, module_slug, config_key)
                DO UPDATE SET value_json = excluded.value_json, updated_by = excluded.updated_by, updated_at = CURRENT_TIMESTAMP');
        } else {
            $st = $db->prepare('INSERT INTO ext_module_config_values (installation_id, module_slug, config_key, value_json, updated_by)
                VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE value_json = VALUES(value_json), updated_by = VALUES(updated_by)');
        }
        $st->bind_param('issss', $instId, $slug, $key, $valueJson, $updatedBy);
        $st->execute(); $st->close();
        $old = $antigos[$key] ?? null;
        if ($old !== $value) {
            $oldJson = json_encode($old, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $uid = isset($usuario['id']) ? (int)$usuario['id'] : null;
            $st = $db->prepare('INSERT INTO ext_module_config_audit (installation_id, module_slug, config_key, old_value_json, new_value_json, usuario_id, usuario_nome) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $st->bind_param('issssis', $instId, $slug, $key, $oldJson, $valueJson, $uid, $updatedBy);
            $st->execute(); $st->close();
        }
    }
    return $valores;
}

/** Config efetiva: padrão + central (Extras → Configurações do Painel). */
function relatoriosConfig(LocalDbAdapter $db, array $inst): array {
    $config = relatoriosConfigPadrao();
    try {
        $row = moduleConfigModuleRow($db, 'mapos-relatorios');
        if ($row) {
            [, $values] = moduleConfigEffective($db, $inst, $row);
            foreach ($config as $k => $v) {
                if (array_key_exists($k, $values)) $config[$k] = $values[$k];
            }
        }
        // Layout salvo pelo editor vale mesmo se o manifesto no
        // catálogo ainda não declara as chaves layout_* (antes da
        // reimportação do módulo): lê o valor gravado direto.
        $storedLayout = moduleConfigStoredValues($db, (int)($inst['id'] ?? 0), 'mapos-relatorios');
        foreach (array_keys($config) as $k) {
            if ((str_starts_with($k, 'layout_') || $k === 'centralizar_relatorios')
                    && array_key_exists($k, $storedLayout)) {
                $config[$k] = $storedLayout[$k];
            }
        }
    } catch (Throwable $e) {
        // Config ilegível não derruba o relatório: vale o padrão.
    }
    $config['periodo_padrao_dias'] = max(1, min(3650, (int)$config['periodo_padrao_dias']));
    $config['limite_linhas'] = max(5, min(1000, (int)$config['limite_linhas']));
    $config['dias_estoque_parado'] = max(1, min(3650, (int)$config['dias_estoque_parado']));
    $config['dias_cliente_inativo'] = max(1, min(3650, (int)$config['dias_cliente_inativo']));
    $config['incluir_canceladas'] = !empty($config['incluir_canceladas']);
    $config['centralizar_relatorios'] = !isset($config['centralizar_relatorios'])
        || !empty($config['centralizar_relatorios']);
    $layoutNorm = relatoriosLayoutDeConfig($config);
    $config['layout_cabecalho'] = $layoutNorm['cabecalho'];
    $config['layout_rodape'] = $layoutNorm['rodape'];
    $config['layout_alinhamento_cabecalho'] = $layoutNorm['alinhamento_cabecalho'];
    $config['layout_alinhamento_rodape'] = $layoutNorm['alinhamento_rodape'];
    $config['layout_fonte_tamanho'] = $layoutNorm['fonte_tamanho'];
    $config['layout_mostrar_logo'] = $layoutNorm['mostrar_logo'];
    $config['layout_logo_posicao'] = $layoutNorm['logo_posicao'];
    $config['layout_mostrar_linha'] = $layoutNorm['mostrar_linha'];
    // Tema segue a base (themeMode antigo salvo é ignorado).
    $config['themeMode'] = 'auto';
    return $config;
}

/**
 * Registro declarativo de relatórios. Cada relatório declara id,
 * título, descrição, filtros e colunas; a tela monta abas, filtros,
 * tabela, gráfico, CSV e impressão só a partir desta definição.
 * Adicionar um relatório novo = acrescentar uma entrada aqui + uma
 * função relatoriosGerar<Nome>() — sem reescrever a tela.
 * Tipos de coluna: texto|numero|moeda|pct|data|dias.
 * Tipos de filtro: periodo|select|number (select usa options_source:
 * operadores|tecnicos|formas|status_os|agrupamento).
 */
function relatoriosRegistro(): array {
    $periodo = ['key' => 'periodo', 'label' => 'Período', 'type' => 'periodo'];
    return [
        [
            'id' => 'produtos-mais-vendidos',
            'grupo' => 'Vendas',
            'permissao' => 'pmRelatoriosVendas',
            'titulo' => 'Produtos mais vendidos',
            'descricao' => 'Quantidade, receita, margem (quando há custo) e participação de cada produto nas vendas faturadas do período.',
            'fonte' => 'Leitura agregada pelo Painel: itens_de_vendas + vendas + produtos (APIv2 não agrega itens).',
            'filtros' => [$periodo,
                ['key' => 'operador_id', 'label' => 'Operador', 'type' => 'select', 'options_source' => 'operadores']],
            'colunas' => [
                ['key' => 'produto', 'label' => 'Produto', 'type' => 'texto'],
                ['key' => 'quantidade', 'label' => 'Qtd. vendida', 'type' => 'numero'],
                ['key' => 'receita_centavos', 'label' => 'Receita', 'type' => 'moeda'],
                ['key' => 'custo_centavos', 'label' => 'Custo', 'type' => 'moeda'],
                ['key' => 'margem_centavos', 'label' => 'Margem', 'type' => 'moeda'],
                ['key' => 'margem_pct', 'label' => 'Margem %', 'type' => 'pct'],
                ['key' => 'participacao_pct', 'label' => 'Participação %', 'type' => 'pct'],
            ],
            'handler' => 'relatoriosGerarProdutosMaisVendidos',
        ],
        [
            'id' => 'vendas-periodo-pagamento',
            'grupo' => 'Vendas',
            'permissao' => 'pmRelatoriosVendas',
            'titulo' => 'Vendas por período e forma de pagamento',
            'descricao' => 'Receita e ticket médio por dia/semana/mês, divisão por forma de pagamento e comparativo com o período anterior de mesma duração.',
            'fonte' => 'Leitura agregada pelo Painel: vendas + lancamentos (forma_pgto não existe na APIv2).',
            'filtros' => [$periodo,
                ['key' => 'agrupamento', 'label' => 'Agrupar por', 'type' => 'select', 'options_source' => 'agrupamento'],
                ['key' => 'operador_id', 'label' => 'Operador', 'type' => 'select', 'options_source' => 'operadores'],
                ['key' => 'forma', 'label' => 'Forma de pagamento', 'type' => 'select', 'options_source' => 'formas']],
            'colunas' => [
                ['key' => 'periodo', 'label' => 'Período', 'type' => 'texto'],
                ['key' => 'vendas', 'label' => 'Vendas', 'type' => 'numero'],
                ['key' => 'receita_centavos', 'label' => 'Receita', 'type' => 'moeda'],
                ['key' => 'ticket_medio_centavos', 'label' => 'Ticket médio', 'type' => 'moeda'],
            ],
            'handler' => 'relatoriosGerarVendasPeriodo',
        ],
        [
            'id' => 'os-status-tempo',
            'grupo' => 'OS',
            'permissao' => 'pmRelatoriosOs',
            'titulo' => 'OS por status e tempo médio de reparo',
            'descricao' => 'OS abertas, finalizadas e atrasadas no período, distribuição por status e por técnico e tempo médio até finalizar.',
            'fonte' => 'Leitura agregada pelo Painel: os + os_status + os_historico + usuarios (APIv2 não expõe histórico de status).',
            'filtros' => [$periodo,
                ['key' => 'tecnico_id', 'label' => 'Técnico', 'type' => 'select', 'options_source' => 'tecnicos'],
                ['key' => 'status_id', 'label' => 'Status', 'type' => 'select', 'options_source' => 'status_os']],
            'colunas' => [
                ['key' => 'status', 'label' => 'Status', 'type' => 'texto'],
                ['key' => 'etapa', 'label' => 'Etapa', 'type' => 'texto'],
                ['key' => 'quantidade', 'label' => 'OS', 'type' => 'numero'],
                ['key' => 'valor_centavos', 'label' => 'Valor total', 'type' => 'moeda'],
                ['key' => 'participacao_pct', 'label' => 'Participação %', 'type' => 'pct'],
            ],
            'handler' => 'relatoriosGerarOsStatus',
        ],
        [
            'id' => 'estoque-parado-giro',
            'grupo' => 'Estoque',
            'permissao' => 'pmRelatoriosEstoque',
            'titulo' => 'Estoque parado e giro',
            'descricao' => 'Produtos com estoque sem venda há X dias e valor imobilizado, mais sugestão de reposição dos que mais giram no período.',
            'fonte' => 'Leitura agregada pelo Painel: produtos + itens_de_vendas + vendas.',
            'filtros' => [$periodo,
                ['key' => 'dias_parado', 'label' => 'Sem venda há (dias)', 'type' => 'number']],
            'colunas' => [
                ['key' => 'produto', 'label' => 'Produto', 'type' => 'texto'],
                ['key' => 'estoque', 'label' => 'Estoque', 'type' => 'numero'],
                ['key' => 'ultima_venda', 'label' => 'Última venda', 'type' => 'data'],
                ['key' => 'dias_sem_venda', 'label' => 'Dias sem venda', 'type' => 'dias'],
                ['key' => 'valor_imobilizado_centavos', 'label' => 'Valor imobilizado (custo)', 'type' => 'moeda'],
            ],
            'handler' => 'relatoriosGerarEstoqueParado',
        ],
        [
            'id' => 'clientes-ranking-inativos',
            'grupo' => 'Clientes',
            'permissao' => 'pmRelatoriosClientes',
            'titulo' => 'Clientes que mais compram / inativos',
            'descricao' => 'Ranking de clientes por valor no período, última compra e clientes sem comprar há X dias para reativação.',
            'fonte' => 'Leitura agregada pelo Painel: vendas + clientes.',
            'filtros' => [$periodo,
                ['key' => 'dias_inativo', 'label' => 'Inativo há (dias)', 'type' => 'number'],
                ['key' => 'operador_id', 'label' => 'Operador', 'type' => 'select', 'options_source' => 'operadores']],
            'colunas' => [
                ['key' => 'cliente', 'label' => 'Cliente', 'type' => 'texto'],
                ['key' => 'compras', 'label' => 'Compras', 'type' => 'numero'],
                ['key' => 'total_centavos', 'label' => 'Total no período', 'type' => 'moeda'],
                ['key' => 'ticket_medio_centavos', 'label' => 'Ticket médio', 'type' => 'moeda'],
                ['key' => 'ultima_compra', 'label' => 'Última compra', 'type' => 'data'],
                ['key' => 'dias_sem_comprar', 'label' => 'Dias sem comprar', 'type' => 'dias'],
                ['key' => 'participacao_pct', 'label' => 'Participação %', 'type' => 'pct'],
            ],
            'handler' => 'relatoriosGerarClientes',
        ],
        [
            'id' => 'financeiro-contas',
            'grupo' => 'Financeiro',
            'permissao' => 'pmRelatoriosFinanceiro',
            'titulo' => 'Financeiro — contas a pagar e a receber',
            'descricao' => 'Lançamentos da base por tipo (a receber/a pagar) e situação (pendente, vencido, pago) no período de vencimento, totais em aberto e vencimentos dos próximos 30 dias.',
            'fonte' => 'Leitura agregada pelo Painel: lancamentos (valor líquido = valor_desconto quando há, senão valor − desconto, como na APIv2).',
            'filtros' => [$periodo],
            'colunas' => [
                ['key' => 'conta', 'label' => 'Conta', 'type' => 'texto'],
                ['key' => 'situacao', 'label' => 'Situação', 'type' => 'texto'],
                ['key' => 'lancamentos', 'label' => 'Lançamentos', 'type' => 'numero'],
                ['key' => 'valor_centavos', 'label' => 'Valor líquido', 'type' => 'moeda'],
                ['key' => 'participacao_pct', 'label' => 'Participação %', 'type' => 'pct'],
            ],
            'handler' => 'relatoriosGerarFinanceiroContas',
        ],
    ];
}


/**
 * Permissões de relatórios do usuário (reconferidas no banco da
 * base): pmRelatorios (geral, compatibilidade) libera todos os
 * grupos, custo/margem e exportar; as específicas liberam só o
 * grupo (pmRelatoriosVendas/Os/Estoque/Clientes/Financeiro),
 * pmRelatoriosCusto mostra custo/margem e pmRelatoriosExportar
 * libera CSV/XLS/PDF. Admin da base vê tudo.
 */
function relatoriosPermissoesUsuario(array $inst, int $usuarioId, bool $admin): array {
    $codigos = ['pmRelatorios', 'pmRelatoriosVendas', 'pmRelatoriosOs',
        'pmRelatoriosEstoque', 'pmRelatoriosClientes', 'pmRelatoriosFinanceiro',
        'pmRelatoriosCusto', 'pmRelatoriosExportar'];
    $tem = [];
    foreach ($codigos as $codigo) {
        $tem[$codigo] = $admin || $usuarioId === 1
            || ($usuarioId > 0 && relatoriosUsuarioTemPermissao($inst, $usuarioId, $codigo));
    }
    $geral = !empty($tem['pmRelatorios']);
    return [
        'geral' => $geral,
        'grupos' => [
            'pmRelatoriosVendas' => $geral || !empty($tem['pmRelatoriosVendas']),
            'pmRelatoriosOs' => $geral || !empty($tem['pmRelatoriosOs']),
            'pmRelatoriosEstoque' => $geral || !empty($tem['pmRelatoriosEstoque']),
            'pmRelatoriosClientes' => $geral || !empty($tem['pmRelatoriosClientes']),
            'pmRelatoriosFinanceiro' => $geral || !empty($tem['pmRelatoriosFinanceiro']),
        ],
        'pode_ver_custo' => $geral || !empty($tem['pmRelatoriosCusto']),
        'pode_exportar' => $geral || !empty($tem['pmRelatoriosExportar']),
    ];
}

/**
 * Remove custo/margem de um resultado (colunas, linhas, resumo,
 * extras e gráfico) p/ quem não tem pmRelatoriosCusto. Puro/testável.
 */
function relatoriosSemCusto(array $resultado): array {
    $sensivel = function (string $chave): bool {
        return (bool)preg_match('/custo|margem|imobilizado/i', $chave);
    };
    $limpar = function ($valor) use (&$limpar, $sensivel) {
        if (!is_array($valor)) return $valor;
        $saida = [];
        foreach ($valor as $k => $v) {
            if (is_string($k) && $sensivel($k)) continue;
            // Item de resumo/gráfico rotulado com custo/margem some.
            if (is_array($v) && isset($v['label']) && is_string($v['label'])
                    && $sensivel($v['label'])) continue;
            $saida[$k] = $limpar($v);
        }
        // Lista (resumo/linhas) reindexada p/ JSON sair como array.
        return array_is_list($valor) ? array_values($saida) : $saida;
    };
    return $limpar($resultado);
}

/** Link p/ abrir o registro da linha (produto/cliente) na base. */
function relatoriosLinkLinha(array $linha): ?array {
    if (!empty($linha['produto_id'])) {
        return ['rota' => 'produtos/editar/' . (int)$linha['produto_id'],
            'rotulo' => 'Abrir produto'];
    }
    if (!empty($linha['cliente_id'])) {
        return ['rota' => 'clientes/editar/' . (int)$linha['cliente_id'],
            'rotulo' => 'Abrir cliente'];
    }
    if (!empty($linha['os_id'])) {
        return ['rota' => 'os/editar/' . (int)$linha['os_id'], 'rotulo' => 'Abrir OS'];
    }
    if (!empty($linha['venda_id'])) {
        return ['rota' => 'vendas/editar/' . (int)$linha['venda_id'],
            'rotulo' => 'Abrir venda'];
    }
    return null;
}

/** Auditoria de exportação de relatório (tabela no banco do Painel). */
function relatoriosExportacaoEnsure(LocalDbAdapter $db): void {
    $db->query("CREATE TABLE IF NOT EXISTS ext_relatorios_exportacoes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        installation_id INTEGER NOT NULL,
        usuario_id INTEGER NOT NULL DEFAULT 0,
        usuario_nome TEXT NOT NULL DEFAULT '',
        relatorio_id TEXT NOT NULL DEFAULT '',
        relatorio_titulo TEXT NOT NULL DEFAULT '',
        formato TEXT NOT NULL DEFAULT '',
        periodo_inicio TEXT NOT NULL DEFAULT '',
        periodo_fim TEXT NOT NULL DEFAULT '',
        linhas INTEGER NOT NULL DEFAULT 0,
        criado_em TEXT NOT NULL DEFAULT (datetime('now'))
    )");
}

/** SELECT somente-leitura com binds (erro renomeado p/ Relatórios). */
function relDbAll(mysqli|PmBaseDb $conn, string $sql, array $params = []): array {
    try {
        return pdvDbAll($conn, $sql, $params);
    } catch (Throwable $e) {
        throw new RuntimeException(str_replace('do PDV', 'de Relatórios', $e->getMessage()));
    }
}
function relDbOne(mysqli|PmBaseDb $conn, string $sql, array $params = []): ?array {
    $rows = relDbAll($conn, $sql, $params);
    return $rows[0] ?? null;
}

/**
 * Guarda de schema da leitura agregada: só entra no SQL tabela/coluna
 * conferida no INFORMATION_SCHEMA desta base. Faltando algo, o
 * relatório responde erro claro em vez de SQL quebrado.
 */
function relExigeColunas(mysqli|PmBaseDb $conn, string $tabela, array $colunas): array {
    $reais = equipColunas($conn, $tabela);
    if (!$reais) {
        throw new RuntimeException("A base não tem a tabela nativa `{$tabela}`; o relatório não pode ser gerado nesta base.");
    }
    $faltando = [];
    foreach ($colunas as $col) {
        if (!isset($reais[strtolower($col)])) $faltando[] = $col;
    }
    if ($faltando) {
        throw new RuntimeException("Tabela `{$tabela}` sem as colunas esperadas (" . implode(', ', $faltando) . '); relatório indisponível nesta versão da base.');
    }
    return $reais;
}

/** Fragmento SQL de venda válida (alias v), sem parâmetros. */
function relVendaValidaSql(array $config): string {
    $sql = 'COALESCE(v.faturado, 0) = 1';
    if (empty($config['incluir_canceladas'])) {
        $sql .= " AND LOWER(COALESCE(v.status, '')) NOT LIKE '%cancel%'";
    }
    return $sql;
}

function relCentavos($valor): int {
    return (int)round(((float)$valor) * 100);
}
function relPct(float $parte, float $total): ?float {
    return $total > 0 ? round($parte / $total * 100, 1) : null;
}

/** 1) Produtos mais vendidos no período. */
function relatoriosGerarProdutosMaisVendidos(mysqli|PmBaseDb $conn, array $f): array {
    relExigeColunas($conn, 'vendas', ['idVendas', 'dataVenda', 'faturado', 'status', 'usuarios_id']);
    relExigeColunas($conn, 'itens_de_vendas', ['vendas_id', 'produtos_id', 'quantidade', 'subTotal']);
    relExigeColunas($conn, 'produtos', ['idProdutos', 'descricao', 'precoCompra']);
    $valida = relVendaValidaSql($f['config']);
    $where = "v.dataVenda BETWEEN ? AND ? AND {$valida}";
    $params = [$f['inicio'], $f['fim']];
    if ($f['operador_id'] > 0) { $where .= ' AND v.usuarios_id = ?'; $params[] = $f['operador_id']; }
    $total = relDbOne($conn,
        "SELECT COALESCE(SUM(i.subTotal),0) AS receita, COALESCE(SUM(i.quantidade),0) AS qtd,
                COUNT(DISTINCT i.produtos_id) AS produtos
         FROM itens_de_vendas i JOIN vendas v ON v.idVendas = i.vendas_id WHERE {$where}", $params) ?: [];
    $receitaTotal = (float)($total['receita'] ?? 0);
    $rows = relDbAll($conn,
        "SELECT p.idProdutos AS produto_id, p.descricao AS produto,
                SUM(i.quantidade) AS quantidade, SUM(i.subTotal) AS receita,
                SUM(i.quantidade * COALESCE(p.precoCompra,0)) AS custo,
                MAX(CASE WHEN p.precoCompra IS NULL OR p.precoCompra = 0 THEN 1 ELSE 0 END) AS sem_custo
         FROM itens_de_vendas i
         JOIN vendas v ON v.idVendas = i.vendas_id
         JOIN produtos p ON p.idProdutos = i.produtos_id
         WHERE {$where}
         GROUP BY p.idProdutos, p.descricao
         ORDER BY receita DESC, quantidade DESC
         LIMIT {$f['limite']}", $params);
    $linhas = [];
    $grafico = [];
    $avisos = [];
    foreach ($rows as $r) {
        $receita = (float)$r['receita'];
        $custo = (float)$r['custo'];
        $semCusto = (int)$r['sem_custo'] === 1;
        if ($semCusto) $avisos['custo'] = 'Há produto sem preço de compra cadastrado: margem dele aparece sem custo (confira o cadastro).';
        $linhas[] = [
            'produto_id' => (int)$r['produto_id'],
            'produto' => (string)$r['produto'],
            'quantidade' => (int)$r['quantidade'],
            'receita_centavos' => relCentavos($receita),
            'custo_centavos' => $semCusto ? null : relCentavos($custo),
            'margem_centavos' => $semCusto ? null : relCentavos($receita - $custo),
            'margem_pct' => $semCusto ? null : relPct($receita - $custo, $receita),
            'participacao_pct' => relPct($receita, $receitaTotal),
        ];
        if (count($grafico) < 10) {
            $grafico[] = ['label' => (string)$r['produto'], 'valor' => relCentavos($receita)];
        }
    }
    return [
        'resumo' => [
            ['label' => 'Receita de produtos', 'valor' => relCentavos($receitaTotal), 'tipo' => 'moeda'],
            ['label' => 'Itens vendidos', 'valor' => (int)($total['qtd'] ?? 0), 'tipo' => 'numero'],
            ['label' => 'Produtos diferentes', 'valor' => (int)($total['produtos'] ?? 0), 'tipo' => 'numero'],
        ],
        'linhas' => $linhas,
        'grafico' => ['titulo' => 'Receita por produto (top 10)', 'formato' => 'moeda', 'itens' => $grafico],
        'extras' => [],
        'avisos' => array_values($avisos),
    ];
}

/** 2) Vendas por período (dia/semana/mês) e forma de pagamento. */
function relatoriosGerarVendasPeriodo(mysqli|PmBaseDb $conn, array $f): array {
    relExigeColunas($conn, 'vendas', ['idVendas', 'dataVenda', 'valorTotal', 'faturado', 'status', 'usuarios_id']);
    relExigeColunas($conn, 'lancamentos', ['vendas_id', 'forma_pgto', 'valor']);
    $valida = relVendaValidaSql($f['config']);
    $agrupamento = in_array($f['agrupamento'], ['dia', 'semana', 'mes'], true) ? $f['agrupamento'] : 'dia';
    $exprPeriodo = match ($agrupamento) {
        'semana' => "DATE_FORMAT(DATE_SUB(v.dataVenda, INTERVAL WEEKDAY(v.dataVenda) DAY), '%Y-%m-%d')",
        'mes' => "DATE_FORMAT(v.dataVenda, '%Y-%m')",
        default => "DATE_FORMAT(v.dataVenda, '%Y-%m-%d')",
    };
    // Filtro por forma restringe às vendas com lançamento daquela forma.
    $joinForma = '';
    $whereForma = '';
    $paramsForma = [];
    if ($f['forma'] !== '') {
        $joinForma = ' JOIN lancamentos lf ON lf.vendas_id = v.idVendas';
        $whereForma = ' AND lf.forma_pgto = ?';
        $paramsForma = [$f['forma']];
    }
    $montaWhere = function (string $inicio, string $fim) use ($f, $valida, $whereForma, $paramsForma) {
        $where = "v.dataVenda BETWEEN ? AND ? AND {$valida}{$whereForma}";
        $params = array_merge([$inicio, $fim], $paramsForma);
        if ($f['operador_id'] > 0) { $where .= ' AND v.usuarios_id = ?'; $params[] = $f['operador_id']; }
        return [$where, $params];
    };
    [$where, $params] = $montaWhere($f['inicio'], $f['fim']);
    // DISTINCT por venda antes de agregar: venda com 2 lançamentos da
    // mesma forma não pode contar a receita duas vezes.
    $rows = relDbAll($conn,
        "SELECT periodo, COUNT(*) AS vendas, SUM(valorTotal) AS receita FROM (
           SELECT DISTINCT v.idVendas, {$exprPeriodo} AS periodo, v.valorTotal
           FROM vendas v{$joinForma} WHERE {$where}
         ) t GROUP BY periodo ORDER BY periodo LIMIT {$f['limite']}", $params);
    // Com join de forma, SUM(valorTotal) duplicaria venda com 2 lançamentos
    // da mesma forma; recalcula o total sem join para o resumo/comparativo.
    $totaisDe = function (string $inicio, string $fim) use ($conn, $montaWhere, $joinForma) {
        [$w, $p] = $montaWhere($inicio, $fim);
        if ($joinForma !== '') {
            $row = relDbOne($conn,
                "SELECT COUNT(*) AS vendas, COALESCE(SUM(valorTotal),0) AS receita FROM (
                   SELECT DISTINCT v.idVendas, v.valorTotal FROM vendas v{$joinForma} WHERE {$w}
                 ) t", $p);
        } else {
            $row = relDbOne($conn,
                "SELECT COUNT(*) AS vendas, COALESCE(SUM(v.valorTotal),0) AS receita
                 FROM vendas v WHERE {$w}", $p);
        }
        return [(int)($row['vendas'] ?? 0), (float)($row['receita'] ?? 0)];
    };
    [$vendasTotal, $receitaTotal] = $totaisDe($f['inicio'], $f['fim']);
    // Período anterior de mesma duração, terminando no dia anterior ao início.
    $dias = (int)((strtotime($f['fim']) - strtotime($f['inicio'])) / 86400) + 1;
    $antFim = date('Y-m-d', strtotime($f['inicio'] . ' -1 day'));
    $antInicio = date('Y-m-d', strtotime($antFim . ' -' . ($dias - 1) . ' days'));
    [$vendasAnt, $receitaAnt] = $totaisDe($antInicio, $antFim);
    $delta = fn(float $atual, float $anterior) => $anterior > 0
        ? round(($atual - $anterior) / $anterior * 100, 1) : null;
    $linhas = [];
    $grafico = [];
    foreach ($rows as $r) {
        $receita = (float)$r['receita'];
        $vendas = (int)$r['vendas'];
        $rotulo = (string)$r['periodo'];
        if ($agrupamento === 'semana') $rotulo = 'Semana de ' . date('d/m/Y', strtotime($rotulo));
        elseif ($agrupamento === 'mes') $rotulo = date('m/Y', strtotime($rotulo . '-01'));
        else $rotulo = date('d/m/Y', strtotime($rotulo));
        $linhas[] = [
            'periodo' => $rotulo,
            'vendas' => $vendas,
            'receita_centavos' => relCentavos($receita),
            'ticket_medio_centavos' => $vendas > 0 ? relCentavos($receita / $vendas) : null,
        ];
        $grafico[] = ['label' => $rotulo, 'valor' => relCentavos($receita)];
    }
    // Formas de pagamento: lançamentos ligados às vendas válidas do período.
    $whereF = "v.dataVenda BETWEEN ? AND ? AND {$valida}";
    $paramsF = [$f['inicio'], $f['fim']];
    if ($f['operador_id'] > 0) { $whereF .= ' AND v.usuarios_id = ?'; $paramsF[] = $f['operador_id']; }
    if ($f['forma'] !== '') { $whereF .= ' AND l.forma_pgto = ?'; $paramsF[] = $f['forma']; }
    $formas = relDbAll($conn,
        "SELECT COALESCE(NULLIF(TRIM(l.forma_pgto),''),'(sem forma)') AS forma,
                COUNT(*) AS lancamentos, SUM(l.valor) AS valor
         FROM lancamentos l JOIN vendas v ON v.idVendas = l.vendas_id
         WHERE {$whereF}
         GROUP BY forma ORDER BY valor DESC LIMIT {$f['limite']}", $paramsF);
    $valorFormas = array_sum(array_map(fn($r) => (float)$r['valor'], $formas));
    $linhasFormas = array_map(fn($r) => [
        'forma' => (string)$r['forma'],
        'lancamentos' => (int)$r['lancamentos'],
        'valor_centavos' => relCentavos((float)$r['valor']),
        'participacao_pct' => relPct((float)$r['valor'], $valorFormas),
    ], $formas);
    $avisos = [];
    if (!$formas) $avisos[] = 'Nenhum lançamento financeiro ligado às vendas do período: a divisão por forma de pagamento fica vazia (venda faturada sem lançamento não tem forma registrada).';
    return [
        'resumo' => [
            ['label' => 'Receita no período', 'valor' => relCentavos($receitaTotal), 'tipo' => 'moeda',
             'delta_pct' => $delta($receitaTotal, $receitaAnt)],
            ['label' => 'Vendas', 'valor' => $vendasTotal, 'tipo' => 'numero',
             'delta_pct' => $delta((float)$vendasTotal, (float)$vendasAnt)],
            ['label' => 'Ticket médio', 'valor' => $vendasTotal > 0 ? relCentavos($receitaTotal / $vendasTotal) : null, 'tipo' => 'moeda',
             'delta_pct' => $delta($vendasTotal > 0 ? $receitaTotal / $vendasTotal : 0, $vendasAnt > 0 ? $receitaAnt / $vendasAnt : 0)],
            ['label' => 'Período anterior (' . date('d/m/Y', strtotime($antInicio)) . ' a ' . date('d/m/Y', strtotime($antFim)) . ')',
             'valor' => relCentavos($receitaAnt), 'tipo' => 'moeda'],
        ],
        'linhas' => $linhas,
        'grafico' => ['titulo' => 'Receita por ' . $agrupamento, 'formato' => 'moeda', 'itens' => $grafico],
        'extras' => [[
            'titulo' => 'Por forma de pagamento (lançamentos das vendas do período)',
            'colunas' => [
                ['key' => 'forma', 'label' => 'Forma', 'type' => 'texto'],
                ['key' => 'lancamentos', 'label' => 'Lançamentos', 'type' => 'numero'],
                ['key' => 'valor_centavos', 'label' => 'Valor', 'type' => 'moeda'],
                ['key' => 'participacao_pct', 'label' => 'Participação %', 'type' => 'pct'],
            ],
            'linhas' => $linhasFormas,
        ]],
        'avisos' => $avisos,
    ];
}

/** 3) OS por status, atrasadas, por técnico e tempo médio de reparo. */
function relatoriosGerarOsStatus(mysqli|PmBaseDb $conn, array $f): array {
    relExigeColunas($conn, 'os', ['idOs', 'dataInicial', 'dataFinal', 'valorTotal', 'status_id', 'usuarios_id']);
    relExigeColunas($conn, 'os_status', ['id', 'nome', 'etapa']);
    relExigeColunas($conn, 'usuarios', ['idUsuarios', 'nome']);
    $where = 'o.dataInicial BETWEEN ? AND ?';
    $params = [$f['inicio'], $f['fim']];
    if ($f['tecnico_id'] > 0) { $where .= ' AND o.usuarios_id = ?'; $params[] = $f['tecnico_id']; }
    if ($f['status_id'] > 0) { $where .= ' AND o.status_id = ?'; $params[] = $f['status_id']; }
    $rows = relDbAll($conn,
        "SELECT s.nome AS status, s.etapa, COUNT(*) AS qtd, SUM(o.valorTotal) AS valor
         FROM os o JOIN os_status s ON s.id = o.status_id
         WHERE {$where} GROUP BY s.id, s.nome, s.etapa ORDER BY qtd DESC LIMIT {$f['limite']}", $params);
    $totalOs = array_sum(array_map(fn($r) => (int)$r['qtd'], $rows));
    $linhas = array_map(fn($r) => [
        'status' => (string)$r['status'],
        'etapa' => (string)$r['etapa'],
        'quantidade' => (int)$r['qtd'],
        'valor_centavos' => relCentavos((float)$r['valor']),
        'participacao_pct' => relPct((float)$r['qtd'], (float)$totalOs),
    ], $rows);
    $etapasAbertas = "'orcamento','aberta','em_andamento','aguardando'";
    $resumoRow = relDbOne($conn,
        "SELECT
           SUM(s.etapa IN ({$etapasAbertas})) AS abertas,
           SUM(s.etapa IN ('finalizada','faturada')) AS finalizadas,
           SUM(s.etapa NOT IN ('finalizada','faturada','cancelada')
               AND o.dataFinal IS NOT NULL AND o.dataFinal < CURDATE()) AS atrasadas
         FROM os o JOIN os_status s ON s.id = o.status_id WHERE {$where}", $params) ?: [];
    // Tempo médio de reparo: 1ª transição p/ finalizada/faturada no
    // histórico menos a data inicial. Sem histórico, cai para
    // dataFinal-dataInicial das finalizadas, com aviso (dataFinal é o
    // prazo previsto, não a conclusão real).
    $avisos = [];
    $tempoMedio = null;
    $tempoBase = 0;
    $temHistorico = (bool)equipColunas($conn, 'os_historico');
    if ($temHistorico) {
        $row = relDbOne($conn,
            "SELECT AVG(DATEDIFF(h.primeira, o.dataInicial)) AS media, COUNT(*) AS qtd FROM (
               SELECT hh.os_id, MIN(hh.data_hora) AS primeira
               FROM os_historico hh JOIN os_status ss ON ss.id = hh.status_novo_id
               WHERE ss.etapa IN ('finalizada','faturada') GROUP BY hh.os_id
             ) h JOIN os o ON o.idOs = h.os_id JOIN os_status s ON s.id = o.status_id
             WHERE {$where}", $params);
        if ($row && (int)$row['qtd'] > 0) {
            $tempoMedio = round((float)$row['media'], 1);
            $tempoBase = (int)$row['qtd'];
        }
    }
    if ($tempoMedio === null) {
        $row = relDbOne($conn,
            "SELECT AVG(DATEDIFF(o.dataFinal, o.dataInicial)) AS media, COUNT(*) AS qtd
             FROM os o JOIN os_status s ON s.id = o.status_id
             WHERE {$where} AND s.etapa IN ('finalizada','faturada') AND o.dataFinal IS NOT NULL", $params);
        if ($row && (int)$row['qtd'] > 0) {
            $tempoMedio = round((float)$row['media'], 1);
            $tempoBase = (int)$row['qtd'];
            $avisos[] = 'Tempo médio estimado por dataFinal − dataInicial (sem transição de finalização no histórico); dataFinal é o prazo previsto, então trate como aproximação.';
        }
    }
    $porTecnico = relDbAll($conn,
        "SELECT COALESCE(u.nome,'(sem técnico)') AS tecnico, COUNT(*) AS qtd,
                SUM(s.etapa IN ({$etapasAbertas})) AS abertas,
                SUM(s.etapa IN ('finalizada','faturada')) AS finalizadas,
                SUM(s.etapa NOT IN ('finalizada','faturada','cancelada')
                    AND o.dataFinal IS NOT NULL AND o.dataFinal < CURDATE()) AS atrasadas,
                SUM(o.valorTotal) AS valor
         FROM os o JOIN os_status s ON s.id = o.status_id
         LEFT JOIN usuarios u ON u.idUsuarios = o.usuarios_id
         WHERE {$where} GROUP BY o.usuarios_id, u.nome ORDER BY qtd DESC LIMIT {$f['limite']}", $params);
    return [
        'resumo' => [
            ['label' => 'OS no período', 'valor' => $totalOs, 'tipo' => 'numero'],
            ['label' => 'Abertas', 'valor' => (int)($resumoRow['abertas'] ?? 0), 'tipo' => 'numero'],
            ['label' => 'Finalizadas/faturadas', 'valor' => (int)($resumoRow['finalizadas'] ?? 0), 'tipo' => 'numero'],
            ['label' => 'Atrasadas (prazo vencido)', 'valor' => (int)($resumoRow['atrasadas'] ?? 0), 'tipo' => 'numero'],
            ['label' => 'Tempo médio de reparo' . ($tempoBase ? " ({$tempoBase} OS)" : ''),
             'valor' => $tempoMedio, 'tipo' => 'dias'],
        ],
        'linhas' => $linhas,
        'grafico' => ['titulo' => 'OS por status', 'formato' => 'numero',
            'itens' => array_map(fn($l) => ['label' => $l['status'], 'valor' => $l['quantidade']], $linhas)],
        'extras' => [[
            'titulo' => 'Por técnico',
            'colunas' => [
                ['key' => 'tecnico', 'label' => 'Técnico', 'type' => 'texto'],
                ['key' => 'quantidade', 'label' => 'OS', 'type' => 'numero'],
                ['key' => 'abertas', 'label' => 'Abertas', 'type' => 'numero'],
                ['key' => 'finalizadas', 'label' => 'Finalizadas', 'type' => 'numero'],
                ['key' => 'atrasadas', 'label' => 'Atrasadas', 'type' => 'numero'],
                ['key' => 'valor_centavos', 'label' => 'Valor total', 'type' => 'moeda'],
            ],
            'linhas' => array_map(fn($r) => [
                'tecnico' => (string)$r['tecnico'], 'quantidade' => (int)$r['qtd'],
                'abertas' => (int)$r['abertas'], 'finalizadas' => (int)$r['finalizadas'],
                'atrasadas' => (int)$r['atrasadas'], 'valor_centavos' => relCentavos((float)$r['valor']),
            ], $porTecnico),
        ]],
        'avisos' => $avisos,
    ];
}

/** 4) Estoque parado (sem venda há X dias) e giro/reposicão. */
function relatoriosGerarEstoqueParado(mysqli|PmBaseDb $conn, array $f): array {
    relExigeColunas($conn, 'produtos', ['idProdutos', 'descricao', 'precoCompra', 'precoVenda', 'estoque', 'estoqueMinimo']);
    relExigeColunas($conn, 'vendas', ['idVendas', 'dataVenda', 'faturado', 'status']);
    relExigeColunas($conn, 'itens_de_vendas', ['vendas_id', 'produtos_id', 'quantidade']);
    $valida = relVendaValidaSql($f['config']);
    $diasParado = max(1, min(3650, (int)$f['dias_parado']));
    $corte = date('Y-m-d', strtotime('-' . $diasParado . ' days'));
    // Última venda válida de cada produto + giro no período, numa passada.
    $rows = relDbAll($conn,
        "SELECT p.idProdutos AS produto_id, p.descricao AS produto, p.estoque,
                COALESCE(p.precoCompra,0) AS custo, p.estoqueMinimo,
                uv.ultima_venda, COALESCE(g.qtd_periodo,0) AS qtd_periodo
         FROM produtos p
         LEFT JOIN (
           SELECT i.produtos_id, MAX(v.dataVenda) AS ultima_venda
           FROM itens_de_vendas i JOIN vendas v ON v.idVendas = i.vendas_id
           WHERE {$valida} GROUP BY i.produtos_id
         ) uv ON uv.produtos_id = p.idProdutos
         LEFT JOIN (
           SELECT i.produtos_id, SUM(i.quantidade) AS qtd_periodo
           FROM itens_de_vendas i JOIN vendas v ON v.idVendas = i.vendas_id
           WHERE {$valida} AND v.dataVenda BETWEEN ? AND ? GROUP BY i.produtos_id
         ) g ON g.produtos_id = p.idProdutos
         WHERE p.estoque > 0
         ORDER BY (p.estoque * COALESCE(p.precoCompra,0)) DESC
         LIMIT 1000", [$f['inicio'], $f['fim']]);
    $diasPeriodo = max(1, (int)((strtotime($f['fim']) - strtotime($f['inicio'])) / 86400) + 1);
    $parados = [];
    $reposicao = [];
    $imobilizadoParado = 0.0;
    $imobilizadoTotal = 0.0;
    foreach ($rows as $r) {
        $estoque = (int)$r['estoque'];
        $imobilizado = $estoque * (float)$r['custo'];
        $imobilizadoTotal += $imobilizado;
        $ultima = $r['ultima_venda'] ? substr((string)$r['ultima_venda'], 0, 10) : null;
        if ($ultima === null || $ultima < $corte) {
            $imobilizadoParado += $imobilizado;
            $parados[] = [
                'produto_id' => (int)$r['produto_id'],
                'produto' => (string)$r['produto'],
                'estoque' => $estoque,
                'ultima_venda' => $ultima,
                'dias_sem_venda' => $ultima ? (int)((strtotime(date('Y-m-d')) - strtotime($ultima)) / 86400) : null,
                'valor_imobilizado_centavos' => relCentavos($imobilizado),
            ];
        }
        $qtdPeriodo = (int)$r['qtd_periodo'];
        if ($qtdPeriodo > 0) {
            $giroDia = $qtdPeriodo / $diasPeriodo;
            $cobertura = $giroDia > 0 ? (int)floor($estoque / $giroDia) : null;
            $sugestao = max(0, (int)ceil($giroDia * 30) - $estoque);
            $minimo = $r['estoqueMinimo'] !== null ? (int)$r['estoqueMinimo'] : null;
            if ($minimo !== null && $estoque < $minimo) {
                $sugestao = max($sugestao, $minimo - $estoque);
            }
            if ($sugestao > 0 || ($cobertura !== null && $cobertura < 30)) {
                $reposicao[] = [
                    'produto_id' => (int)$r['produto_id'],
                    'produto' => (string)$r['produto'],
                    'estoque' => $estoque,
                    'vendido_periodo' => $qtdPeriodo,
                    'cobertura_dias' => $cobertura,
                    'sugestao_reposicao' => $sugestao,
                ];
            }
        }
    }
    usort($parados, fn($a, $b) => $b['valor_imobilizado_centavos'] <=> $a['valor_imobilizado_centavos']);
    usort($reposicao, fn($a, $b) => $b['vendido_periodo'] <=> $a['vendido_periodo']);
    $avisos = [];
    if (count($rows) >= 1000) $avisos[] = 'Leitura limitada aos 1000 produtos de maior valor em estoque; refine o cadastro ou peça ampliação do limite.';
    $avisos[] = 'Sugestão de reposição = giro médio do período projetado para 30 dias menos o estoque atual (e nunca abaixo do estoque mínimo cadastrado).';
    return [
        'resumo' => [
            ['label' => "Produtos parados (sem venda há {$diasParado}+ dias)", 'valor' => count($parados), 'tipo' => 'numero'],
            ['label' => 'Valor imobilizado parado (custo)', 'valor' => relCentavos($imobilizadoParado), 'tipo' => 'moeda'],
            ['label' => 'Valor total em estoque (custo)', 'valor' => relCentavos($imobilizadoTotal), 'tipo' => 'moeda'],
            ['label' => 'Produtos para repor', 'valor' => count($reposicao), 'tipo' => 'numero'],
        ],
        'linhas' => array_slice($parados, 0, $f['limite']),
        'grafico' => ['titulo' => 'Valor imobilizado parado (top 10)', 'formato' => 'moeda',
            'itens' => array_map(fn($l) => ['label' => $l['produto'], 'valor' => $l['valor_imobilizado_centavos']],
                array_slice($parados, 0, 10))],
        'extras' => [[
            'titulo' => 'Sugestão de reposição (quem mais gira no período)',
            'colunas' => [
                ['key' => 'produto', 'label' => 'Produto', 'type' => 'texto'],
                ['key' => 'estoque', 'label' => 'Estoque', 'type' => 'numero'],
                ['key' => 'vendido_periodo', 'label' => 'Vendido no período', 'type' => 'numero'],
                ['key' => 'cobertura_dias', 'label' => 'Cobertura (dias)', 'type' => 'dias'],
                ['key' => 'sugestao_reposicao', 'label' => 'Sugerido repor', 'type' => 'numero'],
            ],
            'linhas' => array_slice($reposicao, 0, $f['limite']),
        ]],
        'avisos' => $avisos,
    ];
}

/** 5) Clientes que mais compram + inativos para reativação. */
function relatoriosGerarClientes(mysqli|PmBaseDb $conn, array $f): array {
    relExigeColunas($conn, 'vendas', ['idVendas', 'dataVenda', 'valorTotal', 'faturado', 'status', 'clientes_id', 'usuarios_id']);
    relExigeColunas($conn, 'clientes', ['idClientes', 'nomeCliente', 'fornecedor', 'dataCadastro']);
    $valida = relVendaValidaSql($f['config']);
    $where = "v.dataVenda BETWEEN ? AND ? AND {$valida}";
    $params = [$f['inicio'], $f['fim']];
    if ($f['operador_id'] > 0) { $where .= ' AND v.usuarios_id = ?'; $params[] = $f['operador_id']; }
    $totalRow = relDbOne($conn,
        "SELECT COALESCE(SUM(v.valorTotal),0) AS total, COUNT(*) AS compras,
                COUNT(DISTINCT v.clientes_id) AS clientes
         FROM vendas v WHERE {$where}", $params) ?: [];
    $total = (float)($totalRow['total'] ?? 0);
    $rows = relDbAll($conn,
        "SELECT c.idClientes AS cliente_id, c.nomeCliente AS cliente,
                COUNT(v.idVendas) AS compras, SUM(v.valorTotal) AS total,
                (SELECT MAX(v2.dataVenda) FROM vendas v2
                  WHERE v2.clientes_id = c.idClientes AND " . str_replace('v.', 'v2.', $valida) . ") AS ultima_compra
         FROM vendas v JOIN clientes c ON c.idClientes = v.clientes_id
         WHERE {$where}
         GROUP BY c.idClientes, c.nomeCliente
         ORDER BY total DESC LIMIT {$f['limite']}", $params);
    $hoje = strtotime(date('Y-m-d'));
    $linhas = [];
    foreach ($rows as $r) {
        $compras = (int)$r['compras'];
        $tot = (float)$r['total'];
        $ultima = $r['ultima_compra'] ? substr((string)$r['ultima_compra'], 0, 10) : null;
        $linhas[] = [
            'cliente_id' => (int)$r['cliente_id'],
            'cliente' => (string)$r['cliente'],
            'compras' => $compras,
            'total_centavos' => relCentavos($tot),
            'ticket_medio_centavos' => $compras > 0 ? relCentavos($tot / $compras) : null,
            'ultima_compra' => $ultima,
            'dias_sem_comprar' => $ultima ? (int)(($hoje - strtotime($ultima)) / 86400) : null,
            'participacao_pct' => relPct($tot, $total),
        ];
    }
    $diasInativo = max(1, min(3650, (int)$f['dias_inativo']));
    $corte = date('Y-m-d', strtotime('-' . $diasInativo . ' days'));
    $inativos = relDbAll($conn,
        "SELECT c.idClientes AS cliente_id, c.nomeCliente AS cliente, c.dataCadastro,
                uv.ultima_compra, COALESCE(uv.total_historico,0) AS total_historico,
                COALESCE(uv.compras_historico,0) AS compras_historico
         FROM clientes c
         LEFT JOIN (
           SELECT v.clientes_id, MAX(v.dataVenda) AS ultima_compra,
                  SUM(v.valorTotal) AS total_historico, COUNT(*) AS compras_historico
           FROM vendas v WHERE {$valida} GROUP BY v.clientes_id
         ) uv ON uv.clientes_id = c.idClientes
         WHERE COALESCE(c.fornecedor,0) = 0
           AND ((uv.ultima_compra IS NOT NULL AND uv.ultima_compra < ?)
                OR (uv.ultima_compra IS NULL AND c.dataCadastro IS NOT NULL AND c.dataCadastro < ?))
         ORDER BY uv.total_historico DESC, uv.ultima_compra ASC
         LIMIT {$f['limite']}", [$corte, $corte]);
    $linhasInativos = array_map(fn($r) => [
        'cliente_id' => (int)$r['cliente_id'],
        'cliente' => (string)$r['cliente'],
        'ultima_compra' => $r['ultima_compra'] ? substr((string)$r['ultima_compra'], 0, 10) : null,
        'dias_sem_comprar' => $r['ultima_compra']
            ? (int)(($hoje - strtotime(substr((string)$r['ultima_compra'], 0, 10))) / 86400) : null,
        'compras_historico' => (int)$r['compras_historico'],
        'total_historico_centavos' => relCentavos((float)$r['total_historico']),
    ], $inativos);
    return [
        'resumo' => [
            ['label' => 'Receita no período', 'valor' => relCentavos($total), 'tipo' => 'moeda'],
            ['label' => 'Clientes que compraram', 'valor' => (int)($totalRow['clientes'] ?? 0), 'tipo' => 'numero'],
            ['label' => "Inativos há {$diasInativo}+ dias", 'valor' => count($linhasInativos), 'tipo' => 'numero'],
        ],
        'linhas' => $linhas,
        'grafico' => ['titulo' => 'Total por cliente (top 10)', 'formato' => 'moeda',
            'itens' => array_map(fn($l) => ['label' => $l['cliente'], 'valor' => $l['total_centavos']],
                array_slice($linhas, 0, 10))],
        'extras' => [[
            'titulo' => "Clientes inativos há {$diasInativo}+ dias (reativação; fornecedores fora)",
            'colunas' => [
                ['key' => 'cliente', 'label' => 'Cliente', 'type' => 'texto'],
                ['key' => 'ultima_compra', 'label' => 'Última compra', 'type' => 'data'],
                ['key' => 'dias_sem_comprar', 'label' => 'Dias sem comprar', 'type' => 'dias'],
                ['key' => 'compras_historico', 'label' => 'Compras (histórico)', 'type' => 'numero'],
                ['key' => 'total_historico_centavos', 'label' => 'Total histórico', 'type' => 'moeda'],
            ],
            'linhas' => $linhasInativos,
        ]],
        'avisos' => ['Cliente que nunca comprou entra como inativo só se cadastrado há mais que o limite de dias.'],
    ];
}

/**
 * 6) Financeiro — contas a pagar/receber (padrão financeiro dos
 * módulos, item 8): lançamentos da base por tipo × situação no
 * período de vencimento, totais em aberto (geral, não só período) e
 * vencimentos dos próximos 30 dias. Somente leitura agregada;
 * situação igual à da APIv2 (baixado=pago; vencimento < hoje=vencido).
 */
function relatoriosGerarFinanceiroContas(mysqli|PmBaseDb $conn, array $f): array {
    relExigeColunas($conn, 'lancamentos',
        ['tipo', 'valor', 'desconto', 'valor_desconto', 'data_vencimento',
         'data_pagamento', 'baixado', 'descricao', 'cliente_fornecedor']);
    $liquido = 'CASE WHEN COALESCE(valor_desconto,0) > 0 THEN valor_desconto'
        . ' ELSE valor - COALESCE(desconto,0) END';
    $situacao = "CASE WHEN COALESCE(baixado,0) = 1 THEN 'pago'"
        . " WHEN data_vencimento < CURDATE() THEN 'vencido' ELSE 'pendente' END";
    $tipoSql = "CASE WHEN tipo = 'despesa' THEN 'despesa' ELSE 'receita' END";
    $rows = relDbAll($conn,
        "SELECT {$tipoSql} AS tipo, {$situacao} AS situacao,
                COUNT(*) AS lancamentos, COALESCE(SUM({$liquido}),0) AS valor
         FROM lancamentos
         WHERE data_vencimento BETWEEN ? AND ?
         GROUP BY tipo, situacao ORDER BY tipo, situacao LIMIT {$f['limite']}",
        [$f['inicio'], $f['fim']]);
    $rotuloConta = ['receita' => 'A receber (receita)', 'despesa' => 'A pagar (despesa)'];
    $rotuloSit = ['pendente' => 'Pendente', 'vencido' => 'Vencido', 'pago' => 'Pago'];
    $totalPeriodo = array_sum(array_map(fn($r) => (float)$r['valor'], $rows));
    $linhas = array_map(fn($r) => [
        'conta' => $rotuloConta[$r['tipo']] ?? (string)$r['tipo'],
        'situacao' => $rotuloSit[$r['situacao']] ?? (string)$r['situacao'],
        'lancamentos' => (int)$r['lancamentos'],
        'valor_centavos' => relCentavos((float)$r['valor']),
        'participacao_pct' => relPct((float)$r['valor'], $totalPeriodo),
    ], $rows);
    // Em aberto geral (independe do período) + pago com baixa no período.
    $aberto = relDbAll($conn,
        "SELECT {$tipoSql} AS tipo, {$situacao} AS situacao,
                COUNT(*) AS lancamentos, COALESCE(SUM({$liquido}),0) AS valor
         FROM lancamentos WHERE COALESCE(baixado,0) <> 1
         GROUP BY tipo, situacao", []);
    $soma = function (string $tipo, ?string $sit) use ($aberto): array {
        $n = 0; $v = 0.0;
        foreach ($aberto as $r) {
            if ($r['tipo'] === $tipo && ($sit === null || $r['situacao'] === $sit)) {
                $n += (int)$r['lancamentos']; $v += (float)$r['valor'];
            }
        }
        return [$n, relCentavos($v)];
    };
    [$nReceber, $vReceber] = $soma('receita', null);
    [$nPagar, $vPagar] = $soma('despesa', null);
    [, $vVencido] = [0, $soma('receita', 'vencido')[1] + $soma('despesa', 'vencido')[1]];
    $pagosPeriodo = relDbOne($conn,
        "SELECT COALESCE(SUM(CASE WHEN tipo = 'despesa' THEN 0 ELSE {$liquido} END),0) AS recebido,
                COALESCE(SUM(CASE WHEN tipo = 'despesa' THEN {$liquido} ELSE 0 END),0) AS pago
         FROM lancamentos
         WHERE COALESCE(baixado,0) = 1 AND data_pagamento BETWEEN ? AND ?",
        [$f['inicio'], $f['fim']]);
    $proximos = relDbAll($conn,
        "SELECT {$tipoSql} AS tipo, descricao, cliente_fornecedor, data_vencimento,
                ({$liquido}) AS valor
         FROM lancamentos
         WHERE COALESCE(baixado,0) <> 1
           AND data_vencimento BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
         ORDER BY data_vencimento, idLancamentos LIMIT {$f['limite']}", []);
    $linhasProximos = array_map(fn($r) => [
        'vencimento' => $r['data_vencimento'],
        'conta' => $rotuloConta[$r['tipo']] ?? (string)$r['tipo'],
        'descricao' => (string)($r['descricao'] ?? ''),
        'contraparte' => (string)($r['cliente_fornecedor'] ?? ''),
        'valor_centavos' => relCentavos((float)$r['valor']),
    ], $proximos);
    return [
        'resumo' => [
            ['label' => 'A receber em aberto (' . $nReceber . ' lançamento(s))',
             'valor' => $vReceber, 'tipo' => 'moeda'],
            ['label' => 'A pagar em aberto (' . $nPagar . ' lançamento(s))',
             'valor' => $vPagar, 'tipo' => 'moeda'],
            ['label' => 'Vencido em aberto (receber + pagar)',
             'valor' => $vVencido, 'tipo' => 'moeda'],
            ['label' => 'Recebido no período (baixa)', 'tipo' => 'moeda',
             'valor' => relCentavos((float)($pagosPeriodo['recebido'] ?? 0))],
            ['label' => 'Pago no período (baixa)', 'tipo' => 'moeda',
             'valor' => relCentavos((float)($pagosPeriodo['pago'] ?? 0))],
        ],
        'linhas' => $linhas,
        'grafico' => ['titulo' => 'Valor por conta × situação (vencimento no período)',
            'formato' => 'moeda',
            'itens' => array_map(fn($l) => [
                'label' => $l['conta'] . ' · ' . $l['situacao'],
                'valor' => $l['valor_centavos']], $linhas)],
        'extras' => [[
            'titulo' => 'Vencimentos dos próximos 30 dias (em aberto)',
            'colunas' => [
                ['key' => 'vencimento', 'label' => 'Vencimento', 'type' => 'data'],
                ['key' => 'conta', 'label' => 'Conta', 'type' => 'texto'],
                ['key' => 'descricao', 'label' => 'Descrição', 'type' => 'texto'],
                ['key' => 'contraparte', 'label' => 'Cliente/fornecedor', 'type' => 'texto'],
                ['key' => 'valor_centavos', 'label' => 'Valor líquido', 'type' => 'moeda'],
            ],
            'linhas' => $linhasProximos,
        ]],
        'avisos' => ['Linhas e gráfico usam o vencimento dentro do período; '
            . '"em aberto" no resumo é o total geral ainda sem baixa na base.'],
    ];
}

/**
 * Relatórios declarados pelos OUTROS módulos instalados e ativos nesta
 * instalação (regra do Edgar: área de relatórios centralizada).
 * Contrato declarativo no manifesto de cada módulo:
 *   "reports": [{"id","titulo","descricao","rota","fonte"}]
 * rota = rota da tela do relatório na base (ex.: pedidos/relatorios);
 * fonte = rota da API de módulos que gera os dados (ex.:
 * pedidos/relatorios). Genérico: qualquer módulo novo que declare
 * "reports" (ex.: TV Corporativa) entra sozinho ao ser instalado e
 * ativado nesta base — nada hardcoded por slug, exceto excluir o
 * próprio mapos-relatorios (os dele já vêm de relatoriosRegistro()).
 * Módulo com relatorios_ativos=false nas configurações dele
 * (desativável por módulo) some da área central, mas o relatório
 * continua na tela do próprio módulo. Com centralizar_relatorios
 * DESLIGADO na configuração do módulo Relatórios, a área central
 * mostra só os relatórios próprios e cada módulo mostra os seus.
 * Permissão por relatório: reports[].permissao (código pm*) —
 * quem não tem (nem é admin/cSistema) não vê o card nem gera
 * (relatorios/modulo reconfere no banco da base).
 * Retorna lista agrupada por módulo: [{slug, nome, versao,
 * relatorios: [{id, titulo, descricao, rota, fonte, modulo_slug,
 * modulo_nome}]}]. Entrada inválida é ignorada (nunca quebra o
 * catálogo); rota/fonte só aceitam caminho relativo seguro.
 */
function relatoriosCatalogoModulos(LocalDbAdapter $db, array $inst,
        int $usuarioId = 0, bool $usuarioAdmin = false): array {
    $instId = (int)($inst['id'] ?? 0);
    if ($instId <= 0) return [];
    if (empty(relatoriosCentralizacao($db, $inst)['centralizar'])) return [];
    $st = $db->prepare(
        "SELECT m.*, d.installed_version FROM ext_module_deployments d
         JOIN ext_modules m ON m.id = d.module_id
         WHERE d.installation_id = ? AND d.status = 'active'
         ORDER BY m.name ASC");
    $st->bind_param('i', $instId);
    $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();

    $rotaSegura = function ($valor): ?string {
        $rota = trim((string)$valor);
        $rota = preg_replace('#^/?index\.php/#', '', $rota);
        $rota = ltrim($rota, '/');
        if ($rota === '' || str_contains($rota, '..') || str_contains($rota, '//')) return null;
        return preg_match('#^[A-Za-z0-9_\-/]+(\?[A-Za-z0-9_=&%.\-]+)?$#', $rota) ? $rota : null;
    };

    $grupos = [];
    foreach ($rows as $row) {
        $slug = trim((string)($row['slug'] ?? ''));
        if ($slug === '' || $slug === 'mapos-relatorios') continue;
        $manifest = json_decode((string)($row['manifest_json'] ?? '{}'), true);
        $declarados = is_array($manifest) && is_array($manifest['reports'] ?? null)
            ? $manifest['reports'] : [];
        if (!$declarados) continue;
        // Desativado na central (Extras → Configurações do Painel):
        // some da área central, continua no próprio módulo.
        try {
            [, $valores] = moduleConfigEffective($db, $inst, $row);
            if (array_key_exists('relatorios_ativos', $valores)
                && $valores['relatorios_ativos'] === false) {
                continue;
            }
        } catch (Throwable $e) {
            // Config ilegível não esconde relatório: vale o padrão (ativo).
        }
        $nome = moduleDisplayName($row);
        $relatorios = [];
        $vistos = [];
        foreach ($declarados as $item) {
            if (!is_array($item)) continue;
            $id = trim((string)($item['id'] ?? ''));
            $titulo = trim((string)($item['titulo'] ?? ''));
            $rota = $rotaSegura($item['rota'] ?? '');
            if ($id === '' || $titulo === '' || $rota === null || isset($vistos[$id])) continue;
            $vistos[$id] = true;
            $permissao = trim((string)($item['permissao'] ?? ($item['permission'] ?? '')));
            if (!preg_match('/^(?:pm[A-Z][A-Za-z0-9]{1,60}|cSistema)$/', $permissao)) $permissao = '';
            if ($permissao !== '' && !$usuarioAdmin
                    && !relatoriosUsuarioTemPermissao($inst, $usuarioId, $permissao)) {
                continue;
            }
            $relatorios[] = [
                'id' => $id,
                'titulo' => formatModuleDisplayName($titulo),
                'descricao' => trim((string)($item['descricao'] ?? '')),
                'rota' => $rota,
                'fonte' => $rotaSegura($item['fonte'] ?? '') ?? '',
                'permissao' => $permissao,
                'modulo_slug' => $slug,
                'modulo_nome' => $nome,
            ];
        }
        if (!$relatorios) continue;
        $grupos[] = [
            'slug' => $slug,
            'nome' => $nome,
            'versao' => (string)($row['installed_version'] ?? $row['version'] ?? ''),
            'relatorios' => $relatorios,
        ];
    }
    return $grupos;
}

/**
 * Despacho relatorios/* (catalogo|gerar|config|layout). Só a chave do módulo
 * mapos-relatorios acessa: relatório é dado gerencial sensível.
 */
function moduleApiRelatorios(LocalDbAdapter $db, array $cfg, array $ctx, string $route, string $method, array $body, array $query): ?array {
    if (!str_starts_with($route, 'relatorios/')) return null;
    $metodos = [
        'relatorios/catalogo' => ['GET'],
        'relatorios/gerar' => ['GET'],
        // Relatório de outro módulo gerado na área central.
        'relatorios/modulo' => ['GET'],
        'relatorios/config' => ['GET'],
        // Editor de layout: GET (ver) e POST (salvar) SÓ admin da base.
        'relatorios/layout' => ['GET', 'POST'],
        // Auditoria de exportação: POST registra (e confere
        // pmRelatoriosExportar); GET lista (só admin).
        'relatorios/exportacao' => ['POST'],
        'relatorios/exportacoes' => ['GET'],
    ];
    if (!isset($metodos[$route])) {
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de Relatórios não encontrada.']];
    }
    if (!in_array($method, $metodos[$route], true)) {
        return [405, ['code' => 'METHOD_NOT_ALLOWED', 'message' => 'Use ' . implode(' ou ', $metodos[$route]) . ' nesta rota.']];
    }
    if ((string)($ctx['module_slug'] ?? '') !== 'mapos-relatorios') {
        return [403, ['code' => 'FORBIDDEN', 'message' => 'Relatórios Avançado só responde à chave do módulo mapos-relatorios.']];
    }

    $st = $db->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
    $instId = (int)$ctx['installation_id'];
    $st->bind_param('i', $instId);
    $st->execute();
    $inst = $st->get_result()->fetch_assoc() ?: [];
    $st->close();

    $config = relatoriosConfig($db, $inst);
    if ($route === 'relatorios/exportacao' || $route === 'relatorios/exportacoes') {
        $usuarioIdExp = (int)($body['usuario_id'] ?? $query['usuario_id'] ?? 0);
        $adminExp = !empty($body['usuario_admin']) || !empty($query['usuario_admin']);
        relatoriosExportacaoEnsure($db);
        if ($route === 'relatorios/exportacoes') {
            if (!$adminExp && $usuarioIdExp !== 1) {
                return [403, ['code' => 'FORBIDDEN',
                    'message' => 'Auditoria de exportações é somente para administrador da base.']];
            }
            $stExp = $db->prepare(
                'SELECT * FROM ext_relatorios_exportacoes
                 WHERE installation_id = ? ORDER BY id DESC LIMIT 100');
            $stExp->bind_param('i', $instId);
            $stExp->execute();
            $lista = $stExp->get_result()->fetch_all(MYSQLI_ASSOC);
            $stExp->close();
            return [200, ['exportacoes' => $lista]];
        }
        $permsExp = relatoriosPermissoesUsuario($inst, $usuarioIdExp, $adminExp);
        if (!$permsExp['pode_exportar']) {
            return [403, ['code' => 'FORBIDDEN',
                'message' => 'Sem permissão para exportar relatórios (pmRelatoriosExportar). Peça a um administrador para liberar no grupo do usuário.']];
        }
        $formato = strtolower(trim((string)($body['formato'] ?? '')));
        if (!in_array($formato, ['csv', 'xls', 'pdf', 'imprimir'], true)) $formato = 'csv';
        $stExp = $db->prepare(
            'INSERT INTO ext_relatorios_exportacoes
             (installation_id, usuario_id, usuario_nome, relatorio_id,
              relatorio_titulo, formato, periodo_inicio, periodo_fim, linhas)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $nomeExp = mb_substr(trim((string)($body['usuario_nome'] ?? '')), 0, 120);
        $relId = mb_substr(trim((string)($body['relatorio_id'] ?? '')), 0, 120);
        $relTitulo = mb_substr(trim((string)($body['relatorio_titulo'] ?? '')), 0, 200);
        $iniExp = mb_substr(trim((string)($body['periodo_inicio'] ?? '')), 0, 10);
        $fimExp = mb_substr(trim((string)($body['periodo_fim'] ?? '')), 0, 10);
        $linhasExp = max(0, (int)($body['linhas'] ?? 0));
        $stExp->bind_param('iissssssi', $instId, $usuarioIdExp, $nomeExp, $relId,
            $relTitulo, $formato, $iniExp, $fimExp, $linhasExp);
        $stExp->execute();
        $stExp->close();
        return [200, ['registrado' => true]];
    }
    if ($route === 'relatorios/layout') {
        // Somente administrador pode visualizar OU editar o editor.
        $isAdmin = !empty($body['usuario_admin']) || !empty($query['usuario_admin']);
        if (!$isAdmin) {
            return [403, ['code' => 'FORBIDDEN',
                'message' => 'Editor de layout dos relatórios é somente para administrador da base.']];
        }
        $connLayout = baseDbConnection($inst);
        $empresaLayout = $connLayout ? relatoriosEmpresa($connLayout, $inst)
            : ['nome' => trim((string)($inst['name'] ?? '')), 'logo_url' => ''];
        if ($connLayout) $connLayout->close();
        if ($method === 'POST') {
            $entrada = is_array($body['layout'] ?? null) ? $body['layout'] : $body;
            $novo = relatoriosLayoutDeConfig([
                'layout_cabecalho' => $entrada['cabecalho'] ?? $config['layout_cabecalho'],
                'layout_rodape' => $entrada['rodape'] ?? $config['layout_rodape'],
                'layout_alinhamento_cabecalho' => $entrada['alinhamento_cabecalho'] ?? $config['layout_alinhamento_cabecalho'],
                'layout_alinhamento_rodape' => $entrada['alinhamento_rodape'] ?? $config['layout_alinhamento_rodape'],
                'layout_fonte_tamanho' => $entrada['fonte_tamanho'] ?? $config['layout_fonte_tamanho'],
                'layout_mostrar_logo' => $entrada['mostrar_logo'] ?? $config['layout_mostrar_logo'],
                'layout_logo_posicao' => $entrada['logo_posicao'] ?? $config['layout_logo_posicao'],
                'layout_mostrar_linha' => $entrada['mostrar_linha'] ?? $config['layout_mostrar_linha'],
            ]);
            relatoriosSalvarLayout($db, $inst, $novo, [
                'id' => (int)($body['usuario_id'] ?? $query['usuario_id'] ?? 0),
                'nome' => (string)($body['usuario_nome'] ?? $query['usuario_nome'] ?? ''),
            ]);
            $config = relatoriosConfig($db, $inst);
        }
        return [200, [
            'layout' => relatoriosLayoutDeConfig($config),
            'placeholders' => relatoriosLayoutPlaceholders(),
            'empresa' => $empresaLayout,
            'salvo' => $method === 'POST',
        ]];
    }
    if ($route === 'relatorios/config') {
        return [200, ['config' => $config,
            'modulo_versao' => (string)($ctx['installed_version'] ?? $ctx['module_version'] ?? '')]];
    }
    if ($route === 'relatorios/modulo') {
        return relatoriosGerarDeModulo($db, $cfg, $ctx, $inst, $query);
    }

    $conn = baseDbConnection($inst);
    if (!$conn) return [502, ['code' => 'BASE_DB_UNREACHABLE', 'message' => 'Banco da base inacessível ao Painel (verifique caminho da base em Ambientes).']];
    try {
        $registro = relatoriosRegistro();
        $periodoPadrao = [
            'inicio' => date('Y-m-d', strtotime('-' . ($config['periodo_padrao_dias'] - 1) . ' days')),
            'fim' => date('Y-m-d'),
        ];
        if ($route === 'relatorios/catalogo') {
            $usuarios = [];
            if (equipColunas($conn, 'usuarios')) {
                foreach (relDbAll($conn,
                    'SELECT idUsuarios AS id, nome FROM usuarios WHERE COALESCE(situacao,1) = 1 ORDER BY nome LIMIT 500') as $r) {
                    $usuarios[] = ['id' => (int)$r['id'], 'nome' => (string)$r['nome']];
                }
            }
            $formas = [];
            if (equipColunas($conn, 'lancamentos')) {
                foreach (relDbAll($conn,
                    "SELECT DISTINCT forma_pgto AS forma FROM lancamentos
                     WHERE forma_pgto IS NOT NULL AND TRIM(forma_pgto) <> '' ORDER BY forma_pgto LIMIT 100") as $r) {
                    $formas[] = (string)$r['forma'];
                }
            }
            $statusOs = [];
            if (equipColunas($conn, 'os_status')) {
                foreach (relDbAll($conn,
                    'SELECT id, nome, etapa FROM os_status WHERE COALESCE(ativo,1) = 1 ORDER BY ordem, id LIMIT 100') as $r) {
                    $statusOs[] = ['id' => (int)$r['id'], 'nome' => (string)$r['nome'], 'etapa' => (string)$r['etapa']];
                }
            }
            $permsRel = relatoriosPermissoesUsuario($inst,
                (int)($query['usuario_id'] ?? 0), !empty($query['usuario_admin']));
            $publico = [];
            foreach ($registro as $r) {
                if (empty($permsRel['grupos'][$r['permissao'] ?? ''])) continue;
                unset($r['handler']);
                if (!$permsRel['pode_ver_custo']) {
                    $r['colunas'] = array_values(array_filter($r['colunas'],
                        fn($c) => !preg_match('/custo|margem|imobilizado/i', (string)$c['key'])));
                }
                $r['titulo'] = formatModuleDisplayName((string)($r['titulo'] ?? ''));
                $publico[] = $r;
            }
            // Área centralizada: relatórios declarados ("reports" no
            // manifesto) pelos módulos instalados e ativos nesta base,
            // agrupados por módulo. Falha aqui não derruba os 5
            // próprios: degrada com aviso honesto p/ a tela.
            $modulos = [];
            $modulosErro = null;
            try {
                $modulos = relatoriosCatalogoModulos($db, $inst,
                    (int)($query['usuario_id'] ?? 0), !empty($query['usuario_admin']));
                // Faturamento/créditos do Painel (frente C) também na
                // área de relatórios, quando o financeiro está ligado:
                // cards abrem a tela Financeiro do Painel (url absoluta).
                if (function_exists('billingReportRegistry') && financialControlEnabled($db)) {
                    $painelUrl = rtrim(trim((string)getSetting($db, 'public_base_url', '')), '/');
                    $rels = [];
                    foreach (billingReportRegistry() as $r) {
                        $rels[] = ['id' => $r['id'], 'titulo' => $r['title'],
                            'descricao' => $r['description'], 'rota' => '',
                            'url' => $painelUrl !== '' ? $painelUrl . '/index.php?page=finance' : '',
                            'fonte' => $r['apiRoute'],
                            'modulo_slug' => 'painel-faturamento',
                            'modulo_nome' => 'Painel Master — Faturamento e créditos'];
                    }
                    if ($rels) $modulos[] = ['slug' => 'painel-faturamento',
                        'nome' => 'Painel Master — Faturamento e créditos',
                        'versao' => '', 'relatorios' => $rels];
                }
            } catch (Throwable $e) {
                $modulosErro = 'Relatórios dos outros módulos indisponíveis agora: ' . $e->getMessage();
            }
            return [200, [
                'relatorios' => $publico,
                'pode_exportar' => $permsRel['pode_exportar'],
                'pode_ver_custo' => $permsRel['pode_ver_custo'],
                'centralizar_relatorios' => !empty($config['centralizar_relatorios']),
                'modulos' => $modulos,
                'modulos_erro' => $modulosErro,
                'opcoes' => [
                    'operadores' => $usuarios,
                    'tecnicos' => $usuarios,
                    'formas' => $formas,
                    'status_os' => $statusOs,
                    'agrupamento' => [
                        ['id' => 'dia', 'nome' => 'Dia'],
                        ['id' => 'semana', 'nome' => 'Semana'],
                        ['id' => 'mes', 'nome' => 'Mês'],
                    ],
                ],
                'config' => $config,
                'periodo_padrao' => $periodoPadrao,
                'layout' => relatoriosLayoutDeConfig($config),
                'empresa' => relatoriosEmpresa($conn, $inst),
            ]];
        }

        // relatorios/gerar
        $id = trim((string)($query['id'] ?? ''));
        $def = null;
        foreach ($registro as $r) {
            if ($r['id'] === $id) { $def = $r; break; }
        }
        if (!$def) {
            return [422, ['code' => 'VALIDATION',
                'message' => 'Relatório desconhecido. Disponíveis: ' . implode(', ', array_column($registro, 'id')) . '.']];
        }
        $dataOk = function ($v): ?string {
            $v = trim((string)$v);
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) return null;
            $d = DateTimeImmutable::createFromFormat('Y-m-d', $v);
            return $d && $d->format('Y-m-d') === $v ? $v : null;
        };
        $inicio = $dataOk($query['inicio'] ?? '') ?? $periodoPadrao['inicio'];
        $fim = $dataOk($query['fim'] ?? '') ?? $periodoPadrao['fim'];
        if ($inicio > $fim) {
            return [422, ['code' => 'VALIDATION', 'message' => 'Data inicial maior que a final.']];
        }
        if ((strtotime($fim) - strtotime($inicio)) > 5 * 366 * 86400) {
            return [422, ['code' => 'VALIDATION', 'message' => 'Período máximo de 5 anos por relatório.']];
        }
        $filtros = [
            'inicio' => $inicio,
            'fim' => $fim,
            'operador_id' => max(0, (int)($query['operador_id'] ?? 0)),
            'tecnico_id' => max(0, (int)($query['tecnico_id'] ?? 0)),
            'status_id' => max(0, (int)($query['status_id'] ?? 0)),
            'forma' => mb_substr(trim((string)($query['forma'] ?? '')), 0, 100),
            'agrupamento' => (string)($query['agrupamento'] ?? 'dia'),
            'dias_parado' => isset($query['dias_parado']) && is_numeric($query['dias_parado'])
                ? max(1, min(3650, (int)$query['dias_parado'])) : $config['dias_estoque_parado'],
            'dias_inativo' => isset($query['dias_inativo']) && is_numeric($query['dias_inativo'])
                ? max(1, min(3650, (int)$query['dias_inativo'])) : $config['dias_cliente_inativo'],
            'limite' => isset($query['limite']) && is_numeric($query['limite'])
                ? max(5, min(1000, (int)$query['limite'])) : $config['limite_linhas'],
            'config' => $config,
        ];
        $permsRel = relatoriosPermissoesUsuario($inst,
            (int)($query['usuario_id'] ?? 0), !empty($query['usuario_admin']));
        if (empty($permsRel['grupos'][$def['permissao'] ?? ''])) {
            return [403, ['code' => 'FORBIDDEN',
                'message' => 'Sem permissão para este relatório (' . ($def['permissao'] ?? '')
                    . '). Peça a um administrador para liberar no grupo do usuário.']];
        }
        $handler = (string)$def['handler'];
        $resultado = relatoriosSemDuplicacao($handler($conn, $filtros), $def);
        if (!$permsRel['pode_ver_custo']) $resultado = relatoriosSemCusto($resultado);
        foreach (($resultado['linhas'] ?? []) as $i => $linhaRel) {
            $linkRel = relatoriosLinkLinha((array)$linhaRel);
            if ($linkRel) $resultado['linhas'][$i]['_link'] = $linkRel;
        }
        $publico = $def;
        unset($publico['handler']);
        if (!$permsRel['pode_ver_custo']) {
            $publico['colunas'] = array_values(array_filter($publico['colunas'],
                fn($c) => !preg_match('/custo|margem|imobilizado/i', (string)$c['key'])));
        }
        return [200, [
            'relatorio' => $publico,
            'periodo' => ['inicio' => $inicio, 'fim' => $fim],
            'filtros_aplicados' => array_diff_key($filtros, ['config' => true]),
            'resumo' => $resultado['resumo'] ?? [],
            'linhas' => $resultado['linhas'] ?? [],
            'grafico' => $resultado['grafico'] ?? null,
            'extras' => $resultado['extras'] ?? [],
            'avisos' => $resultado['avisos'] ?? [],
            'deduplicacao' => $resultado['deduplicacao'] ?? ['ocultos' => []],
            'layout' => relatoriosLayoutDeConfig($config),
            'empresa' => relatoriosEmpresa($conn, $inst),
            'usuario' => [
                'id' => (int)($query['usuario_id'] ?? 0),
                'nome' => trim((string)($query['usuario_nome'] ?? '')),
                'admin' => !empty($query['usuario_admin']),
            ],
            'base_nome' => trim((string)($inst['name'] ?? '')),
            'pode_exportar' => $permsRel['pode_exportar'],
            'pode_ver_custo' => $permsRel['pode_ver_custo'],
            'gerado_em' => date('c'),
        ]];
    } catch (RuntimeException $e) {
        return [502, ['code' => 'RELATORIOS_SCHEMA', 'message' => $e->getMessage()]];
    } catch (Throwable $e) {
        return [500, ['code' => 'INTERNAL', 'message' => 'Erro tratado no Painel: ' . $e->getMessage()]];
    } finally {
        $conn->close();
    }
}

/**
 * Centralização ligada nesta instalação? Instalado/ativo o módulo
 * Relatórios E centralizar_relatorios ligado na configuração DELE
 * (Extras → Configurações → Relatórios Avançado; padrão ligado).
 * Sem Relatórios instalado, nunca centraliza: cada módulo mostra
 * os seus relatórios.
 */
function relatoriosCentralizacao(LocalDbAdapter $db, array $installation): array {
    $instId = (int)($installation['id'] ?? $installation['installation_id'] ?? 0);
    $instalado = false;
    if ($instId > 0) {
        try {
            $st = $db->prepare(
                "SELECT d.id FROM ext_module_deployments d
                 JOIN ext_modules m ON m.id = d.module_id
                 WHERE d.installation_id = ? AND m.slug = 'mapos-relatorios'
                   AND d.status = 'active' LIMIT 1"
            );
            $st->bind_param('i', $instId);
            $st->execute();
            $instalado = (bool)$st->get_result()->fetch_assoc();
            $st->close();
        } catch (Throwable $e) {
            $instalado = false;
        }
    }
    $centralizar = $instalado
        && !empty(relatoriosConfig($db, $installation)['centralizar_relatorios']);
    return ['instalado' => $instalado, 'centralizar' => $centralizar];
}

/**
 * Usuário da base tem o código de permissão? Conferido no banco da
 * base pelo Painel (grupo do usuário; id/grupo 1 e cSistema sempre
 * têm). Banco inacessível ou usuário desconhecido = não tem
 * (relatório com permissão declarada não vaza).
 */
function relatoriosUsuarioTemPermissao(array $inst, int $usuarioId, string $codigo): bool {
    if ($codigo === '') return true;
    if ($usuarioId === 1) return true;
    if ($usuarioId <= 0) return false;
    $conn = baseDbConnection($inst);
    if (!$conn) return false;
    try {
        $row = function_exists('baseUsuarioPorId')
            ? baseUsuarioPorId($conn, $usuarioId) : null;
        if (!$row) return false;
        return function_exists('pdvUsuarioTemPermissao')
            && pdvUsuarioTemPermissao($conn, $row, $codigo);
    } catch (Throwable $e) {
        return false;
    } finally {
        $conn->close();
    }
}

/**
 * Estado dos relatórios centralizados de um módulo nesta instalação
 * (regra do Edgar, 1.6.25m): com centralizar_relatorios ligado na
 * configuração do módulo Relatórios E ele instalado/ativo na base,
 * os relatórios de TODOS os módulos aparecem SÓ na tela de
 * Relatórios — o módulo esconde botão/aba/tela de relatório
 * (`ocultar_no_modulo=true`) e a rota dele redireciona p/ lá.
 * Desligado ou sem Relatórios instalado, cada módulo mostra os
 * seus. Desativável por módulo: relatorios_ativos=false nas
 * configurações do módulo tira ele da central (volta a mostrar o
 * dele mesmo com a centralização ligada).
 */
function relatoriosCentralizadosEstado(LocalDbAdapter $db, array $installation, string $slug, array $values): array {
    $central = relatoriosCentralizacao($db, $installation);
    $desativadoNoModulo = array_key_exists('relatorios_ativos', $values)
        && $values['relatorios_ativos'] === false;
    $ocultar = $slug !== 'mapos-relatorios'
        && $central['centralizar'] && !$desativadoNoModulo;
    return [
        'centralizados' => $ocultar,
        'centralizar_relatorios' => $central['centralizar'],
        'modulo_relatorios_instalado' => $central['instalado'],
        'desativado_no_modulo' => $desativadoNoModulo,
        'ocultar_no_modulo' => $ocultar,
    ];
}

/**
 * Gera o relatório de OUTRO módulo na área central
 * (relatorios/modulo?slug=&id=&inicio=&fim=): a definição vem uma
 * vez só do manifesto (reports[]: id/título/descrição/fonte/
 * permissão); os dados vêm da fonte declarada, despachada
 * internamente com o slug do módulo dono (gate de rota continua
 * valendo p/ chamada de rede). Permissão do relatório reconferida
 * no banco da base. Retorna [status, payload].
 */
function relatoriosGerarDeModulo(LocalDbAdapter $db, array $cfg, array $ctx,
        array $inst, array $query): array {
    $central = relatoriosCentralizacao($db, $inst);
    if (!$central['centralizar']) {
        return [409, ['code' => 'CENTRALIZACAO_DESLIGADA',
            'message' => 'Centralização de relatórios desligada: cada módulo mostra os seus relatórios.']];
    }
    $slug = preg_replace('/[^a-z0-9-]/', '-', strtolower(trim((string)($query['slug'] ?? ''))));
    $id = trim((string)($query['id'] ?? ''));
    if ($slug === '' || $slug === 'mapos-relatorios' || $id === '') {
        return [422, ['code' => 'VALIDATION', 'message' => 'Informe slug e id do relatório.']];
    }
    $st = $db->prepare(
        "SELECT m.* FROM ext_module_deployments d
         JOIN ext_modules m ON m.id = d.module_id
         WHERE d.installation_id = ? AND m.slug = ? AND d.status = 'active' LIMIT 1"
    );
    $instId = (int)($inst['id'] ?? 0);
    $st->bind_param('is', $instId, $slug);
    $st->execute();
    $row = $st->get_result()->fetch_assoc() ?: null;
    $st->close();
    if (!$row) {
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Módulo não instalado/ativo nesta base.']];
    }
    try {
        [, $valores] = moduleConfigEffective($db, $inst, $row);
        if (array_key_exists('relatorios_ativos', $valores)
                && $valores['relatorios_ativos'] === false) {
            return [409, ['code' => 'RELATORIO_DESATIVADO_NO_MODULO',
                'message' => 'Relatórios deste módulo desativados da central nas configurações dele.']];
        }
    } catch (Throwable $e) {
        // Config ilegível não bloqueia: vale o padrão (centralizado).
    }
    $manifest = json_decode((string)($row['manifest_json'] ?? '{}'), true) ?: [];
    $def = null;
    foreach ((array)($manifest['reports'] ?? []) as $item) {
        if (is_array($item) && trim((string)($item['id'] ?? '')) === $id) { $def = $item; break; }
    }
    if (!$def) {
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Relatório não declarado no manifesto do módulo.']];
    }
    $fonte = trim((string)($def['fonte'] ?? ''));
    if (!preg_match('#^[a-z][a-z0-9_-]*/[a-z0-9_\-/]+$#', $fonte)) {
        return [422, ['code' => 'VALIDATION', 'message' => 'Relatório sem fonte de dados declarada no manifesto.']];
    }
    $permissao = trim((string)($def['permissao'] ?? ($def['permission'] ?? '')));
    $usuarioId = (int)($query['usuario_id'] ?? 0);
    $usuarioAdmin = !empty($query['usuario_admin']);
    if (preg_match('/^(?:pm[A-Z][A-Za-z0-9]{1,60}|cSistema)$/', $permissao)
            && !$usuarioAdmin
            && !relatoriosUsuarioTemPermissao($inst, $usuarioId, $permissao)) {
        return [403, ['code' => 'FORBIDDEN',
            'message' => 'Sem permissão para este relatório (' . $permissao . '). Peça a um administrador para liberar no grupo do usuário.']];
    }
    $ctxFonte = $ctx;
    $ctxFonte['module_slug'] = $slug;
    $queryFonte = array_intersect_key($query, array_flip(
        ['inicio', 'fim', 'usuario_id', 'usuario_nome', 'usuario_admin']));
    // Fonte que trabalha com "dias" (Equipamentos/Importar): período
    // escolhido vira dias, p/ o filtro valer igual na central.
    $iniTs = strtotime((string)($query['inicio'] ?? ''));
    $fimTs = strtotime((string)($query['fim'] ?? ''));
    if ($iniTs && $fimTs && $fimTs >= $iniTs) {
        $queryFonte['dias'] = (int)(($fimTs - $iniTs) / 86400) + 1;
    }
    $res = moduleApiDispatchInterno($db, $cfg, $ctxFonte, $fonte, 'GET', [], $queryFonte);
    if ($res === null) {
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Fonte do relatório não respondeu (' . $fonte . ').']];
    }
    [$status, $payload] = $res;
    if ($status >= 400) return [$status, $payload];
    $permsMod = relatoriosPermissoesUsuario($inst, $usuarioId, $usuarioAdmin);
    if (!$permsMod['pode_ver_custo'] && is_array($payload)) {
        $payload = relatoriosSemCusto($payload);
    }
    $config = relatoriosConfig($db, $inst);
    $conn = baseDbConnection($inst);
    $empresa = $conn ? relatoriosEmpresa($conn, $inst)
        : ['nome' => trim((string)($inst['name'] ?? '')), 'logo_url' => ''];
    if ($conn) $conn->close();
    return [200, [
        'relatorio' => [
            'id' => $id,
            'titulo' => formatModuleDisplayName((string)($def['titulo'] ?? $id)),
            'descricao' => trim((string)($def['descricao'] ?? '')),
            'modulo_slug' => $slug,
            'modulo_nome' => moduleDisplayName($row),
            'permissao' => $permissao,
        ],
        'dados' => $payload,
        'pode_exportar' => $permsMod['pode_exportar'],
        'pode_ver_custo' => $permsMod['pode_ver_custo'],
        'layout' => relatoriosLayoutDeConfig($config),
        'empresa' => $empresa,
        'base_nome' => trim((string)($inst['name'] ?? '')),
        'gerado_em' => date('c'),
    ]];
}

/**
 * Renderizador comum de relatórios (1.6.25m): UMA tela p/ relatório
 * de qualquer módulo. Distribuído pelo Core a cada deploy (igual à
 * ajuda embutida) como assets/js/pm_relatorios_comum.js +
 * assets/css/pm_relatorios_comum.css. Usado na tela de Relatórios
 * (relatório dos módulos, centralizado) e na casca fina de cada
 * módulo (centralização desligada/sem Relatórios). A definição do
 * relatório mora uma vez só no manifesto (reports[]); os dados vêm
 * da fonte declarada, em seções (cards/tabelas), e este renderizador
 * monta período, tabelas, CSV/XLS e impressão com o layout
 * (cabeçalho/rodapé) — sem código de tela duplicado por módulo.
 */
function relatoriosComumCssSource(): string {
    return <<<'CSS'
/* Relatórios — renderizador comum (Core). Tema da base via --mapos-*. */
.pm-rc { color: var(--mapos-text, inherit); font-size: 14px; }
.pm-rc * { box-sizing: border-box; }
.pm-rc-controles { display: flex; flex-wrap: wrap; gap: 10px; align-items: end; margin: 12px 0; }
.pm-rc-campo { display: flex; flex-direction: column; gap: 4px; }
.pm-rc-campo label { font-size: 12px; opacity: .75; }
.pm-rc-campo input { min-height: 38px; padding: 6px 10px; border: 1px solid var(--mapos-border, #ccc);
  border-radius: 8px; background: var(--mapos-surface, transparent); color: inherit; }
.pm-rc-btn { min-height: 38px; padding: 6px 14px; border: 1px solid var(--mapos-border, #ccc);
  border-radius: 8px; background: var(--mapos-surface, transparent); color: inherit; cursor: pointer; }
.pm-rc-btn-primary { background: var(--mapos-primary, #2563eb); border-color: transparent; color: #fff; font-weight: 600; }
.pm-rc-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin: 12px 0; }
.pm-rc-card { border: 1px solid var(--mapos-border, #ddd); border-radius: 10px; padding: 12px; }
.pm-rc-card small { display: block; opacity: .7; font-size: 12px; overflow-wrap: anywhere; }
.pm-rc-card strong { font-size: 18px; overflow-wrap: anywhere; }
.pm-rc-secao { margin: 18px 0; }
.pm-rc-secao h3 { margin: 0 0 8px; font-size: 16px; }
.pm-rc-tabela-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; }
.pm-rc table { border-collapse: collapse; width: 100%; min-width: 320px; }
.pm-rc th, .pm-rc td { border-bottom: 1px solid var(--mapos-border, #e5e5e5);
  padding: 7px 9px; text-align: left; white-space: nowrap; }
.pm-rc th { font-size: 12px; text-transform: uppercase; letter-spacing: .3px; opacity: .75; }
.pm-rc td.pm-rc-num, .pm-rc th.pm-rc-num { text-align: right; }
.pm-rc-vazio, .pm-rc-erro, .pm-rc-aviso { padding: 14px; border-radius: 10px; margin: 12px 0; }
.pm-rc-vazio { opacity: .7; }
.pm-rc-erro { border: 1px solid #dc2626; color: #dc2626; }
.pm-rc-aviso { border: 1px solid #d97706; }
.pm-rc-layout { text-align: center; white-space: pre-line; margin: 10px 0; }
.pm-rc-layout img { max-height: 56px; }
.pm-rc th button { all: unset; cursor: pointer; font: inherit; text-transform: inherit; }
.pm-rc tr.pm-rc-clicavel { cursor: pointer; }
.pm-rc tr.pm-rc-clicavel:hover td { background: var(--mapos-surface, rgba(127,127,127,.08)); }
@media (max-width: 640px) {
  /* Tabela vira cards no celular: cada linha é um card rotulado. */
  .pm-rc table, .pm-rc tbody, .pm-rc tr, .pm-rc td { display: block; width: 100%; }
  .pm-rc thead { display: none; }
  .pm-rc tr { border: 1px solid var(--mapos-border, #ddd); border-radius: 10px;
    padding: 8px 12px; margin: 0 0 10px; }
  .pm-rc td { border-bottom: 0; padding: 3px 0; white-space: normal;
    display: flex; justify-content: space-between; gap: 12px; }
  .pm-rc td::before { content: attr(data-label); opacity: .65; font-size: 12px;
    text-transform: uppercase; letter-spacing: .3px; }
  .pm-rc td.pm-rc-num { text-align: right; }
  .pm-rc-controles > * { flex: 1 1 140px; }
  .pm-rc-btn { flex: 1 1 100px; }
}
@media print {
  .pm-rc-controles { display: none !important; }
  .pm-rc-tabela-wrap { overflow: visible; }
}
CSS;
}

function relatoriosComumJsSource(): string {
    return <<<'JS'
/* Relatórios — renderizador comum (Core, 1.6.25m).
   window.PmRelatoriosComum.montar(el, {url, titulo, descricao,
   layout, empresa, inicio, fim}) — período + gerar + CSV/XLS/
   imprimir; dados em seções viram cards/tabelas. Sem framework. */
(function () {
  'use strict';
  function el(tag, cls, texto) {
    var n = document.createElement(tag);
    if (cls) n.className = cls;
    if (texto != null) n.textContent = String(texto);
    return n;
  }
  function rotulo(chave) {
    var mapa = { id: 'ID', os: 'OS', qtd: 'Qtd.', quantidade: 'Quantidade',
      created_at: 'Criado em', updated_at: 'Atualizado em' };
    if (mapa[chave]) return mapa[chave];
    return chave.replace(/_centavos$/, '').replace(/_/g, ' ')
      .replace(/\b\w/g, function (c) { return c.toUpperCase(); });
  }
  function ehMoeda(chave) {
    return /(_centavos$|valor|total|preco|custo|saldo|credito|liquido|bruto|abatido|receita|margem|ticket|pagamento)/i.test(chave)
      && !/(quantidade|qtd|dias|percentual|_pct)/i.test(chave);
  }
  function formatar(chave, valor) {
    if (valor === null || valor === undefined || valor === '') return '—';
    if (typeof valor === 'boolean') return valor ? 'Sim' : 'Não';
    if (typeof valor === 'number' || /^-?\d+(\.\d+)?$/.test(String(valor))) {
      var n = Number(valor);
      if (/_centavos$/.test(chave)) n = n / 100;
      if (ehMoeda(chave)) return n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
      if (/(_pct$|percentual|pct)/i.test(chave)) return n.toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + '%';
      return n.toLocaleString('pt-BR', { maximumFractionDigits: 2 });
    }
    var texto = String(valor);
    var m = texto.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/);
    if (m && /(data|dia|vencimento|created|updated|_em$|inicio|fim)/i.test(chave)) {
      return m[3] + '/' + m[2] + '/' + m[1] + (m[4] ? ' ' + m[4] + ':' + m[5] : '');
    }
    return texto;
  }
  function ehListaObjetos(v) {
    return Array.isArray(v) && v.length > 0 && v.every(function (i) {
      return i && typeof i === 'object' && !Array.isArray(i);
    });
  }
  function tabela(titulo, linhas) {
    var secao = el('section', 'pm-rc-secao');
    if (titulo) secao.appendChild(el('h3', null, titulo));
    var colunas = [];
    linhas.forEach(function (l) {
      Object.keys(l).forEach(function (k) {
        if (k !== '_link' && colunas.indexOf(k) < 0) colunas.push(k);
      });
    });
    var wrap = el('div', 'pm-rc-tabela-wrap');
    var t = el('table');
    var thead = el('thead'); var tr = el('tr');
    colunas.forEach(function (c, indice) {
      var th = el('th', ehMoeda(c) || /quantidade|qtd|dias|_pct/.test(c) ? 'pm-rc-num' : null);
      var btn = el('button', null, rotulo(c));
      btn.type = 'button';
      btn.title = 'Ordenar por ' + rotulo(c);
      btn.addEventListener('click', function () { ordenar(t, indice, btn); });
      th.appendChild(btn);
      tr.appendChild(th);
    });
    thead.appendChild(tr); t.appendChild(thead);
    var tbody = el('tbody');
    linhas.forEach(function (l) {
      var tr2 = el('tr');
      if (l._link && l._link.rota) {
        tr2.className = 'pm-rc-clicavel';
        tr2.title = l._link.rotulo || 'Abrir registro';
        tr2.addEventListener('click', function () {
          var base = window.location.pathname.replace(/index\.php.*$/, '');
          window.location.href = base + 'index.php/' + l._link.rota;
        });
      }
      colunas.forEach(function (c) {
        var td = el('td', ehMoeda(c) || /quantidade|qtd|dias|_pct/.test(c) ? 'pm-rc-num' : null,
          formatar(c, l[c]));
        td.dataset.label = rotulo(c);
        td.dataset.valor = l[c] == null ? '' : String(l[c]);
        tr2.appendChild(td);
      });
      tbody.appendChild(tr2);
    });
    t.appendChild(tbody); wrap.appendChild(t); secao.appendChild(wrap);
    secao.dataset.pmRcTitulo = titulo || '';
    return secao;
  }
  function ordenar(tabelaEl, indice, btn) {
    var tbody = tabelaEl.querySelector('tbody');
    var linhas = Array.prototype.slice.call(tbody.querySelectorAll('tr'));
    var desc = btn.dataset.ordem !== 'desc';
    btn.dataset.ordem = desc ? 'desc' : 'asc';
    linhas.sort(function (a, b) {
      var va = a.children[indice] ? a.children[indice].dataset.valor : '';
      var vb = b.children[indice] ? b.children[indice].dataset.valor : '';
      var na = parseFloat(va), nb = parseFloat(vb);
      var cmp = (!isNaN(na) && !isNaN(nb) && va !== '' && vb !== '')
        ? na - nb : String(va).localeCompare(String(vb), 'pt-BR');
      return desc ? -cmp : cmp;
    });
    linhas.forEach(function (l) { tbody.appendChild(l); });
  }
  function cards(itens) {
    var grade = el('div', 'pm-rc-cards');
    itens.forEach(function (item) {
      var card = el('div', 'pm-rc-card');
      card.appendChild(el('small', null, rotulo(item[0])));
      card.appendChild(el('strong', null, formatar(item[0], item[1])));
      grade.appendChild(card);
    });
    return grade;
  }
  function renderizar(destino, dados) {
    destino.textContent = '';
    if (!dados || typeof dados !== 'object') {
      destino.appendChild(el('div', 'pm-rc-vazio', 'Sem dados no período.'));
      return;
    }
    var escalares = [];
    var secoes = [];
    Object.keys(dados).forEach(function (chave) {
      var valor = dados[chave];
      if (['inicio', 'fim', 'periodo'].indexOf(chave) >= 0) return;
      if (chave === 'aviso' || chave === 'avisos') {
        (Array.isArray(valor) ? valor : [valor]).forEach(function (a) {
          if (a) secoes.push(el('div', 'pm-rc-aviso', a));
        });
        return;
      }
      if (ehListaObjetos(valor)) { secoes.push(tabela(rotulo(chave), valor)); return; }
      if (Array.isArray(valor)) {
        if (valor.length) secoes.push(tabela(rotulo(chave),
          valor.map(function (v) { var o = {}; o[rotulo(chave)] = v; return o; })));
        return;
      }
      if (valor && typeof valor === 'object') {
        var sub = Object.keys(valor).map(function (k) { return [k, valor[k]]; })
          .filter(function (i) { return i[1] === null || typeof i[1] !== 'object'; });
        if (sub.length) {
          var secao = el('section', 'pm-rc-secao');
          secao.appendChild(el('h3', null, rotulo(chave)));
          secao.appendChild(cards(sub));
          secoes.push(secao);
        }
        return;
      }
      escalares.push([chave, valor]);
    });
    if (escalares.length) destino.appendChild(cards(escalares));
    secoes.forEach(function (s) { destino.appendChild(s); });
    if (!destino.childNodes.length) {
      destino.appendChild(el('div', 'pm-rc-vazio', 'Sem dados no período.'));
    }
  }
  function layoutTexto(modelo, ctx) {
    return String(modelo || '').replace(/\{\{(\w+)\}\}/g, function (_, chave) {
      return ctx[chave] != null ? String(ctx[chave]) : '';
    }).trim();
  }
  function exportar(destino, formato, ctx) {
    var linhas = [];
    var cab = layoutTexto(ctx.layout && ctx.layout.cabecalho, ctx.valores);
    var rod = layoutTexto(ctx.layout && ctx.layout.rodape, ctx.valores);
    if (cab) cab.split('\n').forEach(function (l) { linhas.push([l]); });
    destino.querySelectorAll('table').forEach(function (t) {
      var secao = t.closest('.pm-rc-secao');
      if (secao && secao.dataset.pmRcTitulo) linhas.push([secao.dataset.pmRcTitulo]);
      t.querySelectorAll('tr').forEach(function (tr) {
        linhas.push(Array.prototype.map.call(tr.children, function (c) { return c.textContent; }));
      });
      linhas.push([]);
    });
    if (rod) rod.split('\n').forEach(function (l) { linhas.push([l]); });
    var conteudo, tipo, nome = (ctx.titulo || 'relatorio').toLowerCase()
      .normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, '-');
    if (formato === 'csv') {
      conteudo = '\ufeff' + linhas.map(function (l) {
        return l.map(function (c) { return '"' + String(c).replace(/"/g, '""') + '"'; }).join(';');
      }).join('\r\n');
      tipo = 'text/csv;charset=utf-8';
    } else {
      conteudo = '<html xmlns:x="urn:schemas-microsoft-com:office:excel"><head><meta charset="utf-8"></head><body><table>'
        + linhas.map(function (l) {
          return '<tr>' + l.map(function (c) {
            return '<td>' + String(c).replace(/&/g, '&amp;').replace(/</g, '&lt;') + '</td>';
          }).join('') + '</tr>';
        }).join('') + '</table></body></html>';
      tipo = 'application/vnd.ms-excel;charset=utf-8';
    }
    var a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([conteudo], { type: tipo }));
    a.download = nome + '.' + formato;
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(function () { URL.revokeObjectURL(a.href); }, 4000);
  }
  function montar(raiz, opts) {
    opts = opts || {};
    raiz.classList.add('pm-rc');
    raiz.textContent = '';
    var hoje = new Date();
    var inicioPadrao = new Date(hoje.getTime() - 29 * 86400000);
    var iso = function (d) { return d.toISOString().slice(0, 10); };
    var controles = el('div', 'pm-rc-controles');
    var campoInicio = el('div', 'pm-rc-campo');
    campoInicio.appendChild(el('label', null, 'Início'));
    var inputInicio = el('input'); inputInicio.type = 'date';
    inputInicio.value = opts.inicio || iso(inicioPadrao);
    campoInicio.appendChild(inputInicio);
    var campoFim = el('div', 'pm-rc-campo');
    campoFim.appendChild(el('label', null, 'Fim'));
    var inputFim = el('input'); inputFim.type = 'date';
    inputFim.value = opts.fim || iso(hoje);
    campoFim.appendChild(inputFim);
    var btnGerar = el('button', 'pm-rc-btn pm-rc-btn-primary', 'Gerar'); btnGerar.type = 'button';
    var campoBusca = el('div', 'pm-rc-campo');
    campoBusca.appendChild(el('label', null, 'Buscar no resultado'));
    var inputBusca = el('input'); inputBusca.type = 'search';
    inputBusca.placeholder = 'Filtrar linhas…';
    campoBusca.appendChild(inputBusca);
    var btnCsv = el('button', 'pm-rc-btn', 'CSV'); btnCsv.type = 'button';
    var btnXls = el('button', 'pm-rc-btn', 'XLS'); btnXls.type = 'button';
    var btnPdf = el('button', 'pm-rc-btn', 'PDF'); btnPdf.type = 'button';
    btnPdf.title = 'Imprimir / salvar em PDF';
    var btnImprimir = el('button', 'pm-rc-btn', 'Imprimir'); btnImprimir.type = 'button';
    [campoInicio, campoFim, campoBusca, btnGerar, btnCsv, btnXls, btnPdf, btnImprimir]
      .forEach(function (n) { controles.appendChild(n); });
    function aplicarPodeExportar(pode) {
      var mostrar = pode !== false;
      [btnCsv, btnXls, btnPdf].forEach(function (b) { b.hidden = !mostrar; });
    }
    aplicarPodeExportar(opts.podeExportar);
    var resultado = el('div', 'pm-rc-resultado');
    raiz.appendChild(controles);
    raiz.appendChild(resultado);
    var ultimo = null;
    function contextoExport() {
      var empresa = (ultimo && ultimo.empresa) || opts.empresa || {};
      var layout = (ultimo && ultimo.layout) || opts.layout || {};
      return {
        titulo: opts.titulo || 'Relatório', layout: layout,
        valores: {
          empresa: empresa.nome || '', documento: empresa.documento || '',
          endereco: empresa.endereco || '', telefone: empresa.telefone || '',
          email: empresa.email || '', relatorio: opts.titulo || '',
          descricao: opts.descricao || '',
          periodo: inputInicio.value + ' a ' + inputFim.value,
          inicio: inputInicio.value, fim: inputFim.value,
          data_hora: new Date().toLocaleString('pt-BR'),
          data: new Date().toLocaleDateString('pt-BR'),
          hora: new Date().toLocaleTimeString('pt-BR'),
          total_linhas: resultado.querySelectorAll('tbody tr').length,
          pagina: 1, paginas: 1, usuario: opts.usuario || '', base: opts.base || ''
        }
      };
    }
    function gerar() {
      resultado.textContent = '';
      resultado.appendChild(el('div', 'pm-rc-vazio', 'Gerando relatório…'));
      var sep = opts.url.indexOf('?') >= 0 ? '&' : '?';
      var url = opts.url + sep + 'inicio=' + encodeURIComponent(inputInicio.value)
        + '&fim=' + encodeURIComponent(inputFim.value);
      fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (json) {
          if (!json || json.ok === false) {
            throw new Error((json && (json.error || json.message)) || 'Falha ao gerar o relatório.');
          }
          ultimo = json.data || json;
          if (ultimo.pode_exportar !== undefined) aplicarPodeExportar(ultimo.pode_exportar);
          renderizar(resultado, ultimo.dados || ultimo);
          filtrar();
        })
        .catch(function (erro) {
          resultado.textContent = '';
          resultado.appendChild(el('div', 'pm-rc-erro', erro.message));
        });
    }
    btnGerar.addEventListener('click', gerar);
    // Seção oculta (aba): só gera quando aparecer — sem chamada
    // nem erro de permissão em tela que o usuário não abriu.
    var gerou = false;
    function gerarUmaVez() { if (!gerou) { gerou = true; gerar(); } }
    function filtrar() {
      var termo = inputBusca.value.trim().toLowerCase();
      resultado.querySelectorAll('tbody tr').forEach(function (tr) {
        tr.hidden = termo !== '' && tr.textContent.toLowerCase().indexOf(termo) < 0;
      });
    }
    inputBusca.addEventListener('input', filtrar);
    function auditar(formato) {
      if (typeof opts.aoExportar === 'function') {
        opts.aoExportar(formato, resultado.querySelectorAll('tbody tr:not([hidden])').length);
      }
    }
    btnCsv.addEventListener('click', function () { auditar('csv'); exportar(resultado, 'csv', contextoExport()); });
    btnXls.addEventListener('click', function () { auditar('xls'); exportar(resultado, 'xls', contextoExport()); });
    btnPdf.addEventListener('click', function () { auditar('pdf'); window.print(); });
    btnImprimir.addEventListener('click', function () { auditar('imprimir'); window.print(); });
    if ('IntersectionObserver' in window) {
      var observador = new IntersectionObserver(function (entradas) {
        if (entradas.some(function (e) { return e.isIntersecting; })) {
          observador.disconnect(); gerarUmaVez();
        }
      });
      observador.observe(raiz);
    } else {
      gerarUmaVez();
    }
    return { gerar: gerar };
  }
  window.PmRelatoriosComum = { montar: montar, renderizar: renderizar };
  // Casca fina de módulo: <div data-pm-rel-comum data-url="..."
  // data-titulo="..."></div> monta sozinho.
  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-pm-rel-comum]').forEach(function (n) {
      montar(n, { url: n.getAttribute('data-url') || '',
        titulo: n.getAttribute('data-titulo') || 'Relatório',
        descricao: n.getAttribute('data-descricao') || '' });
    });
  });
})();
JS;
}
