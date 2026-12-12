<?php
declare(strict_types=1);

/**
 * Tutorial interativo (módulo Tutorial v1.0.0) — registro central dos
 * tours + motor JS/CSS distribuído pelo Core no deploy da central
 * (assets/js/pm_tutorial.js + assets/css/pm_tutorial.css, mesmo padrão
 * da ajuda "?") + progresso por usuário no banco do Painel.
 *
 * Estilo pedido pelo Edgar: tipo jogo de celular — tela escurecida,
 * retângulo neutro em volta do recurso de verdade, texto curto.
 * Tour é declarativo: id/título/módulo/rota/permissão/passos
 * (seletor data-pm-tour, texto de 1-2 linhas, clique opcional).
 * Passo cujo elemento não existe/está oculto (ex.: sem permissão) é
 * pulado sem travar. Nada aqui executa ação destrutiva: o tour só
 * mostra; passo de clique espera o clique ou avança no Próximo.
 *
 * Entradas: "?" da tela (botão Ver tutorial desta tela, via ajuda),
 * oferta única na primeira visita à tela (aceitar/agora não, sem
 * insistir) e Extras → Tutorial (lista resumida, refazer quando
 * quiser). Progresso (concluído/pulado/ofertado) por instalação +
 * usuário da base, tabela ext_tutorial_progresso no Painel.
 * Licença: MIT · Autor: Edgar Meireles
 */

const PM_TUTORIAL_SLUG = 'mapos-tutorial';

/** Registro central dos tours (fonte única; vai embutido no motor JS). */
function tutorialToursRegistro(): array {
    $p = static fn(string $ancora, string $texto, bool $clique = false): array =>
        ['seletor' => '[data-pm-tour="' . $ancora . '"]', 'texto' => $texto]
        + ($clique ? ['clique' => true] : []);
    return [
        [
            'id' => 'painel-importar', 'titulo' => 'Importar e aplicar módulo',
            'modulo' => null, 'rota' => '', 'permissao' => 'admin', 'painel' => true,
            'passos' => [
                $p('painel-busca', 'Ache o módulo pelo nome aqui.'),
                $p('painel-importar-arquivo', 'Escolha o arquivo .zip do módulo ou do Painel.'),
                $p('painel-importar-botao', 'Clique aqui para importar. Nas lojas, nada muda ainda.'),
                $p('painel-confirmar-bases', 'Depois, confirme em quais lojas aplicar.'),
            ],
        ],
        [
            'id' => 'pdv-caixa', 'titulo' => 'Caixa do PDV',
            'modulo' => 'mapos-pdv', 'rota' => 'pdv', 'permissao' => 'pmPdvCaixa',
            'passos' => [
                $p('pdv-busca', 'Bipe o código ou digite o nome do produto.'),
                $p('pdv-itens', 'Os itens da venda ficam aqui. Confira antes de cobrar.'),
                $p('pdv-total', 'Aqui aparece o total que o cliente vai pagar.'),
                $p('pdv-cobrar', 'Tudo certo? Toque aqui para cobrar.'),
            ],
        ],
        [
            'id' => 'pedidos-troca', 'titulo' => 'Pedidos e troca',
            'modulo' => 'mapos-pedidos-trocas', 'rota' => 'pedidos', 'permissao' => 'pmPedidos',
            'passos' => [
                $p('ped-busca', 'Procure o pedido pelo cliente ou número.'),
                $p('ped-novo', 'Pedido novo começa aqui.'),
                $p('ped-trocas', 'Troca do cliente fica nesta aba.'),
                $p('ped-lista', 'Os pedidos aparecem aqui. Toque num para abrir.'),
            ],
        ],
        [
            'id' => 'faturamento', 'titulo' => 'Faturar em lote',
            'modulo' => 'mapos-faturamento', 'rota' => 'faturamento', 'permissao' => 'pmFaturamento',
            'passos' => [
                $p('ft-aba', 'Aqui você fatura várias vendas e OS de uma vez.'),
                $p('ft-selecionar', 'Marque o que vai faturar.'),
                $p('ft-faturar', 'Confira e toque aqui para faturar os marcados.'),
            ],
        ],
        [
            'id' => 'entregas', 'titulo' => 'Entregas',
            'modulo' => 'mapos-entregas', 'rota' => 'entregas', 'permissao' => 'pmEntregas',
            'passos' => [
                $p('ent-nova', 'Entrega nova começa aqui.'),
                $p('ent-kanban', 'Aqui você acompanha cada entrega até o fim.'),
                $p('ent-busca', 'Procure a entrega pelo cliente ou endereço.'),
                $p('ent-lista', 'As entregas ficam nesta lista.'),
            ],
        ],
        [
            'id' => 'tv', 'titulo' => 'TV Corporativa',
            'modulo' => 'mapos-tv-corporativa', 'rota' => 'tv_corporativa', 'permissao' => 'pmTvAdmin',
            'passos' => [
                $p('tv-resumo', 'Aqui você vê as TVs ligadas na loja.'),
                $p('tv-inserir', 'TV nova entra por aqui, com o código da tela.'),
                $p('tv-qr', 'Este é o endereço que a TV abre.'),
            ],
        ],
        [
            'id' => 'inventario', 'titulo' => 'Inventário',
            'modulo' => 'mapos-inventario-auditoria', 'rota' => 'inventario', 'permissao' => 'pmInventario',
            'passos' => [
                $p('inv-modo', 'Escolha como vai contar: pela lista ou bipando.'),
                $p('inv-criar', 'Toque aqui para começar a contagem.'),
                $p('inv-busca', 'Procure um balanço antigo aqui.'),
                $p('inv-lista', 'Os balanços ficam nesta lista.'),
            ],
        ],

        [
            'id' => 'painel-menu', 'titulo' => 'Conhecendo o Painel',
            'modulo' => null, 'rota' => '', 'permissao' => 'admin', 'painel' => true,
            'passos' => [
                $p('painel-nav-modulos', 'Módulos: importe e aplique nas lojas por aqui.'),
                $p('painel-nav-ambientes', 'Ambientes: cada loja/base cadastrada fica aqui.'),
                $p('painel-nav-ddns', 'DDNS: endereço fixo de cada loja, mesmo mudando o IP.'),
                $p('painel-nav-administracao', 'Administração: ajustes e chaves do Painel.'),
            ],
        ],
        [
            'id' => 'ddns', 'titulo' => 'DDNS dos lugares',
            'modulo' => 'painel-ddns', 'rota' => '', 'permissao' => 'admin', 'painel' => true,
            'passos' => [
                $p('ddns-novo', 'Crie um lugar para cada loja ou filial.'),
                $p('ddns-lista', 'Aqui ficam IP atual, última atualização e a URL do roteador.'),
                $p('ddns-alerta', 'Lugar sem atualizar há muito tempo aparece com alerta.'),
            ],
        ],
        [
            'id' => 'etiquetas-avulso', 'titulo' => 'Imprimir etiquetas avulsas',
            'modulo' => 'mapos-etiquetas', 'rota' => 'etiquetas/avulso', 'permissao' => 'pmEtiquetas',
            'passos' => [
                $p('etq-avulso-busca', 'Procure o produto ou bipe o código dele.'),
                $p('etq-avulso-lista', 'Confira a lista e a quantidade de cada etiqueta.'),
                $p('etq-avulso-imprimir', 'Tudo certo? Imprima o lote de uma vez.'),
            ],
        ],
        [
            'id' => 'impressoes-admin', 'titulo' => 'Gerenciador de Impressões',
            'modulo' => 'mapos-etiquetas', 'rota' => 'etiquetas/gerenciador', 'permissao' => 'pmEtiquetasAdmin',
            'passos' => [
                $p('etq-abas', 'Modelos, impressora padrão, impressoras e servidor.'),
                $p('etq-modelo', 'Escolha a situação e o modelo da etiqueta aqui.'),
                $p('etq-log', 'No servidor fica o log, com reimprimir e status por terminal.'),
            ],
        ],
        [
            'id' => 'relatorios', 'titulo' => 'Relatórios',
            'modulo' => 'mapos-relatorios', 'rota' => 'relatorios_avancado', 'permissao' => 'pmRelatorios',
            'passos' => [
                $p('rel-abas', 'Cada aba é um relatório. Toque para trocar.'),
                $p('rel-filtros', 'Ajuste período e filtros do relatório aqui.'),
                $p('rel-gerar', 'Gere e confira o resultado antes de exportar.'),
                $p('rel-resultado', 'Clique numa linha para abrir o registro dela.'),
            ],
        ],
        [
            'id' => 'importar-exportar', 'titulo' => 'Exportar pacote .edg',
            'modulo' => 'mapos-importar-exportar', 'rota' => 'importar_exportar/exportar', 'permissao' => 'pmImportarExportar',
            'passos' => [
                $p('ie-busca', 'Procure a OS, venda ou pedido que vai transferir.'),
                $p('ie-resultados', 'Marque um ou vários registros para o mesmo pacote.'),
                $p('ie-exportar-opcoes', 'Senha e validade do pacote são opcionais, aqui.'),
            ],
        ],
        [
            'id' => 'importar-pacote', 'titulo' => 'Importar pacote .edg',
            'modulo' => 'mapos-importar-exportar', 'rota' => 'importar_exportar/importar', 'permissao' => 'pmImportarExportar',
            'passos' => [
                $p('ie-arquivo', 'Escolha o arquivo .edg que você recebeu.'),
                $p('ie-previa-btn', 'Veja a prévia e o de/para antes de gravar.'),
                $p('ie-historico', 'O histórico guarda baixar de novo e desfazer.'),
            ],
        ],
        [
            'id' => 'tutorial-lista', 'titulo' => 'Tutoriais da equipe',
            'modulo' => 'mapos-tutorial', 'rota' => 'tutorial', 'permissao' => 'pmTutorial',
            'passos' => [
                $p('tu-lista', 'Todos os tutoriais do seu acesso ficam nesta lista.'),
                $p('tu-equipe', 'Administrador vê o andamento da equipe aqui.'),
            ],
        ],
        [
            'id' => 'relogio', 'titulo' => 'Relógio e previsão do tempo',
            'modulo' => 'mapos-topbar-relogio', 'rota' => 'painel_configuracoes', 'permissao' => 'pmRelogio',
            'passos' => [
                $p('relogio-widget', 'Hora e temperatura ficam aqui. Toque para ver a previsão.'),
                $p('cfg-busca', 'Procure Relógio aqui para ajustar o que aparece.'),
            ],
        ],
        [
            'id' => 'bancada', 'titulo' => 'Bancada do técnico',
            'modulo' => 'mapos-bancada', 'rota' => 'bancada', 'permissao' => 'pmBancada',
            'passos' => [
                $p('ban-fila', 'Sua fila de OS fica aqui, por prazo e prioridade.'),
                $p('ban-busca', 'Procure a OS pelo número ou cliente.'),
                $p('ban-os', 'Abra a OS para laudo, fotos e cronômetro.'),
            ],
        ],
        [
            'id' => 'compras', 'titulo' => 'Compras e entrada de nota',
            'modulo' => 'mapos-compras', 'rota' => 'compras', 'permissao' => 'pmCompras',
            'passos' => [
                $p('cmp-busca', 'Procure a compra ou o fornecedor aqui.'),
                $p('cmp-nova', 'Compra nova ou XML da nota começa aqui.'),
                $p('cmp-lista', 'Confira recebido contra a nota antes de confirmar.'),
            ],
        ],
        [
            'id' => 'equipamentos', 'titulo' => 'Equipamentos',
            'modulo' => 'mapos-equipamentos', 'rota' => 'equipamentos', 'permissao' => 'pmEquipamentos',
            'passos' => [
                $p('eqp-busca', 'Procure por IMEI, série, cliente ou equipamento.'),
                $p('eqp-novo', 'Equipamento novo cadastra por aqui.'),
                $p('eqp-lista', 'Toque num equipamento para abrir a ficha dele.'),
            ],
        ],
        [
            'id' => 'crediario', 'titulo' => 'Crediário do cliente',
            'modulo' => 'mapos-pagar-depois', 'rota' => 'pagar_depois', 'permissao' => 'pmPagarDepois',
            'passos' => [
                $p('crd-busca', 'Procure o cliente para ver limite e saldo.'),
                $p('crd-lista', 'Quem deve e quanto aparece nesta lista.'),
                $p('crd-receber', 'Receba o pagamento e gere o recibo por aqui.'),
            ],
        ],
        [
            'id' => 'site', 'titulo' => 'Site da loja',
            'modulo' => 'mapos-site', 'rota' => 'site', 'permissao' => 'pmSite',
            'passos' => [
                $p('st-salvar', 'Salve o rascunho sem mexer no site no ar.'),
                $p('st-publicar', 'Confira a prévia e publique quando estiver pronto.'),
                $p('st-ver-site', 'Abra o site como o cliente vê, por aqui.'),
            ],
        ],
        [
            'id' => 'configuracoes', 'titulo' => 'Configurações e permissões',
            'modulo' => null, 'rota' => 'painel_configuracoes', 'permissao' => 'pmPainelConfiguracoes',
            'passos' => [
                $p('cfg-busca', 'Procure módulo, configuração ou permissão aqui.'),
                $p('cfg-lista', 'Tudo numa tela só: toque num módulo para abrir as opções dele.'),
                $p('cfg-permissoes', 'Quem pode usar cada tela se ajusta aqui.'),
            ],
        ],
    ];
}

/** Tour pelo id (null se não existe). */
function tutorialTourPorId(string $id): ?array {
    foreach (tutorialToursRegistro() as $tour) {
        if ($tour['id'] === $id) return $tour;
    }
    return null;
}

/**
 * Valida o registro (usado em teste): ids únicos, texto curto
 * (<= 90 caracteres, 1-2 linhas no balão), seletor data-pm-tour.
 * Retorna lista de erros (vazia = ok).
 */
function tutorialRegistroErros(): array {
    $erros = [];
    $ids = [];
    foreach (tutorialToursRegistro() as $tour) {
        $id = (string)($tour['id'] ?? '');
        if ($id === '' || isset($ids[$id])) $erros[] = 'id duplicado/vazio: ' . $id;
        $ids[$id] = true;
        if (count($tour['passos'] ?? []) < 2) $erros[] = $id . ': tour curto demais';
        foreach ((array)($tour['passos'] ?? []) as $i => $passo) {
            $texto = trim((string)($passo['texto'] ?? ''));
            if ($texto === '' || mb_strlen($texto) > 90) {
                $erros[] = $id . ' passo ' . ($i + 1) . ': texto fora de 1-90 caracteres';
            }
            if (!preg_match('/^\[data-pm-tour="[a-z0-9-]+"\]$/', (string)($passo['seletor'] ?? ''))) {
                $erros[] = $id . ' passo ' . ($i + 1) . ': seletor fora do padrão data-pm-tour';
            }
        }
    }
    return $erros;
}

/** Tabela de progresso no banco do Painel (SQLite e MySQL). */
function ensureTutorialSchema(LocalDbAdapter $db): void {
    if ($db->driver === 'sqlite') {
        $db->query("CREATE TABLE IF NOT EXISTS ext_tutorial_progresso (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            installation_id INTEGER NOT NULL,
            usuario_id INTEGER NOT NULL,
            tour_id TEXT NOT NULL,
            estado TEXT NOT NULL,
            updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(installation_id, usuario_id, tour_id)
        )");
    } else {
        $db->query("CREATE TABLE IF NOT EXISTS ext_tutorial_progresso (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            installation_id INT NOT NULL,
            usuario_id INT NOT NULL,
            tour_id VARCHAR(80) NOT NULL,
            estado VARCHAR(20) NOT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_tutorial_progresso (installation_id, usuario_id, tour_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
}

/** Estados do usuário: [tour_id => concluido|pulado|ofertado]. */
function tutorialProgressoDoUsuario(LocalDbAdapter $db, int $installationId, int $usuarioId): array {
    ensureTutorialSchema($db);
    $st = $db->prepare('SELECT tour_id, estado FROM ext_tutorial_progresso
        WHERE installation_id = ? AND usuario_id = ?');
    $st->bind_param('ii', $installationId, $usuarioId);
    $st->execute();
    $out = [];
    $res = $st->get_result();
    while ($row = $res->fetch_assoc()) {
        $out[(string)$row['tour_id']] = (string)$row['estado'];
    }
    $st->close();
    return $out;
}

/**
 * Grava estado. concluido/nao_mostrar são finais (nada rebaixa);
 * lembrar_depois volta a oferecer na próxima visita (diferente de
 * nao_mostrar, que nunca mais oferece); pulado = saiu no meio do
 * tour (não oferece de novo, mas fica na lista p/ rever); ofertado
 * é legado (oferta mostrada sem escolha = oferece de novo).
 */
function tutorialMarcarProgresso(LocalDbAdapter $db, int $installationId,
    int $usuarioId, string $tourId, string $estado): bool {
    if (!in_array($estado, ['concluido', 'pulado', 'ofertado',
        'lembrar_depois', 'nao_mostrar'], true)) return false;
    if (tutorialTourPorId($tourId) === null || $usuarioId <= 0) return false;
    $atual = tutorialProgressoDoUsuario($db, $installationId, $usuarioId)[$tourId] ?? '';
    if (in_array($atual, ['concluido', 'nao_mostrar'], true)
            && $estado !== $atual) return true;
    if ($estado === 'ofertado' && $atual !== '') return true;
    if ($estado === 'lembrar_depois' && $atual === 'pulado') return true;
    if ($db->driver === 'sqlite') {
        $st = $db->prepare('INSERT INTO ext_tutorial_progresso
            (installation_id, usuario_id, tour_id, estado, updated_at)
            VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP)
            ON CONFLICT(installation_id, usuario_id, tour_id)
            DO UPDATE SET estado = excluded.estado, updated_at = CURRENT_TIMESTAMP');
    } else {
        $st = $db->prepare('INSERT INTO ext_tutorial_progresso
            (installation_id, usuario_id, tour_id, estado)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE estado = VALUES(estado)');
    }
    $st->bind_param('iiss', $installationId, $usuarioId, $tourId, $estado);
    $ok = $st->execute();
    $st->close();
    return (bool)$ok;
}

/**
 * Andamento da equipe (só admin, rota tutorial/equipe): progresso de
 * todos os usuários desta instalação, com nome lido da base quando
 * dá. Resumo por tour p/ o admin ver quem falta fazer.
 */
function tutorialProgressoEquipe(LocalDbAdapter $db, int $installationId,
    array $nomes = []): array {
    ensureTutorialSchema($db);
    $st = $db->prepare('SELECT usuario_id, tour_id, estado, updated_at
        FROM ext_tutorial_progresso WHERE installation_id = ?
        ORDER BY usuario_id, tour_id');
    $st->bind_param('i', $installationId);
    $st->execute();
    $usuarios = [];
    $resumo = [];
    $res = $st->get_result();
    while ($row = $res->fetch_assoc()) {
        $uid = (int)$row['usuario_id'];
        $tourId = (string)$row['tour_id'];
        if (!isset($usuarios[$uid])) {
            $usuarios[$uid] = ['usuario_id' => $uid,
                'nome' => (string)($nomes[$uid] ?? ('Usuário #' . $uid)),
                'tours' => []];
        }
        $usuarios[$uid]['tours'][$tourId] = ['estado' => (string)$row['estado'],
            'atualizado_em' => (string)$row['updated_at']];
        $resumo[$tourId][(string)$row['estado']] =
            ($resumo[$tourId][(string)$row['estado']] ?? 0) + 1;
    }
    $st->close();
    return ['usuarios' => array_values($usuarios), 'resumo' => $resumo,
        'tours' => array_map(static fn(array $t): array => [
            'id' => $t['id'], 'titulo' => $t['titulo']],
            array_values(array_filter(tutorialToursRegistro(),
                static fn(array $t): bool => empty($t['painel']))))];
}

/**
 * Reseta o andamento (só admin): um usuário, um tour, ou tudo da
 * instalação (filtros vazios). Devolve quantas linhas saíram; na
 * próxima visita o tour volta a ser oferecido.
 */
function tutorialResetarProgresso(LocalDbAdapter $db, int $installationId,
    int $usuarioId = 0, string $tourId = ''): int {
    ensureTutorialSchema($db);
    if ($tourId !== '' && tutorialTourPorId($tourId) === null) return 0;
    $sql = 'DELETE FROM ext_tutorial_progresso WHERE installation_id = ?';
    $tipos = 'i'; $params = [$installationId];
    if ($usuarioId > 0) { $sql .= ' AND usuario_id = ?'; $tipos .= 'i'; $params[] = $usuarioId; }
    if ($tourId !== '') { $sql .= ' AND tour_id = ?'; $tipos .= 's'; $params[] = $tourId; }
    $st = $db->prepare($sql);
    $st->bind_param($tipos, ...$params);
    $st->execute();
    $afetados = (int)($st->affected_rows ?? 0);
    $st->close();
    return $afetados;
}

/** Usuário da base tem o código? (admin/cSistema sempre; reconfere no banco). */
function tutorialUsuarioTemPermissao($conn, int $usuarioId, string $codigo): bool {
    if ($codigo === 'admin') {
        // Tour do Painel: quem decide é a tela do Painel (admin logado).
        return true;
    }
    if (!$conn || $usuarioId <= 0) return false;
    if (function_exists('inventarioUsuarioTemPermissao')) {
        return inventarioUsuarioTemPermissao($conn, $usuarioId, $codigo);
    }
    return false;
}

/** Config do módulo Tutorial (central): oferecer na primeira vez? */
function tutorialOferecerPrimeiraVez(LocalDbAdapter $db, array $installation): bool {
    if (!function_exists('moduleConfigStoredValues')) return true;
    try {
        $valores = moduleConfigStoredValues($db, (int)($installation['id'] ?? 0), PM_TUTORIAL_SLUG);
    } catch (Throwable $e) {
        return true;
    }
    if (!array_key_exists('oferecer_primeira_vez', $valores)) return true;
    return (bool)$valores['oferecer_primeira_vez'];
}

/**
 * API do módulo Tutorial (rotas tutorial/*, só slug mapos-tutorial):
 * - GET  tutorial/lista   tours que o usuário pode ver + estado dele
 * - GET  tutorial/estado  ?tour=<id> estado + pode oferecer?
 * - POST tutorial/marcar  {tour, estado} concluido|pulado|
 *   lembrar_depois|nao_mostrar (ofertado é legado)
 * - GET  tutorial/equipe  andamento da equipe (só admin da base)
 * - POST tutorial/resetar {usuario_id_alvo?, tour?} (só admin)
 * Permissão do tour é reconferida no banco da base: tour de recurso
 * que o usuário não pode ver nem entra na lista.
 */
function moduleApiTutorial(LocalDbAdapter $db, array $cfg, array $ctx,
    string $route, string $method, array $body, array $query): ?array {
    if (!str_starts_with($route, 'tutorial/')) return null;
    $slug = (string)($ctx['module_slug'] ?? '');
    if ($slug !== '' && $slug !== PM_TUTORIAL_SLUG) {
        return [403, ['code' => 'FORBIDDEN', 'message' => 'Rotas tutorial/* são do módulo Tutorial.']];
    }
    $metodos = [
        'tutorial/lista' => ['GET'], 'tutorial/estado' => ['GET'],
        'tutorial/marcar' => ['POST'], 'tutorial/equipe' => ['GET'],
        'tutorial/resetar' => ['POST'],
    ];
    if (!isset($metodos[$route])) {
        return [404, ['code' => 'NOT_FOUND', 'message' => 'Rota de Tutorial não encontrada.']];
    }
    if (!in_array($method, $metodos[$route], true)) {
        return [405, ['code' => 'METHOD_NOT_ALLOWED',
            'message' => 'Use ' . implode(' ou ', $metodos[$route]) . ' nesta rota.']];
    }
    $instId = (int)($ctx['installation_id'] ?? 0);
    $usuarioId = (int)($body['usuario_id'] ?? $query['usuario_id'] ?? 0);
    if ($usuarioId <= 0) {
        return [422, ['code' => 'VALIDATION', 'message' => 'Usuário não identificado.']];
    }
    $st = $db->prepare('SELECT * FROM ext_installations WHERE id = ? LIMIT 1');
    $st->bind_param('i', $instId);
    $st->execute();
    $inst = $st->get_result()->fetch_assoc() ?: [];
    $st->close();
    $conn = $inst && function_exists('baseDbConnection') ? baseDbConnection($inst) : null;
    $progresso = tutorialProgressoDoUsuario($db, $instId, $usuarioId);
    $oferecer = tutorialOferecerPrimeiraVez($db, $inst);

    if ($route === 'tutorial/lista') {
        $tours = [];
        foreach (tutorialToursRegistro() as $tour) {
            if (!empty($tour['painel'])) continue; // tela do Painel, não da base
            if (!tutorialUsuarioTemPermissao($conn, $usuarioId, (string)$tour['permissao'])) continue;
            $tours[] = [
                'id' => $tour['id'], 'titulo' => $tour['titulo'],
                'rota' => $tour['rota'], 'passos' => count($tour['passos']),
                'estado' => $progresso[$tour['id']] ?? 'novo',
            ];
        }
        if ($conn && method_exists($conn, 'close')) $conn->close();
        return [200, ['tours' => $tours, 'oferecer_primeira_vez' => $oferecer]];
    }
    if ($route === 'tutorial/equipe' || $route === 'tutorial/resetar') {
        // Só admin da base (id 1 ou grupo 1, reconferido no banco).
        $ehAdmin = !empty($body['usuario_admin']) || !empty($query['usuario_admin']);
        if ($ehAdmin && $conn && $usuarioId !== 1
                && function_exists('pdvDbOne')) {
            try {
                $linha = pdvDbOne($conn,
                    'SELECT permissoes_id FROM usuarios WHERE idUsuarios = ? LIMIT 1',
                    [$usuarioId]);
                $ehAdmin = $linha && (int)($linha['permissoes_id'] ?? 0) === 1;
            } catch (Throwable $e) { $ehAdmin = false; }
        }
        if (!$ehAdmin) {
            if ($conn && method_exists($conn, 'close')) $conn->close();
            return [403, ['code' => 'FORBIDDEN',
                'message' => 'Andamento da equipe é só para administrador da base.']];
        }
        if ($route === 'tutorial/resetar') {
            $alvo = (int)($body['usuario_id_alvo'] ?? 0);
            $tourReset = trim((string)($body['tour'] ?? ''));
            if ($tourReset !== '' && tutorialTourPorId($tourReset) === null) {
                if ($conn && method_exists($conn, 'close')) $conn->close();
                return [422, ['code' => 'VALIDATION', 'message' => 'Tutorial não encontrado.']];
            }
            $removidos = tutorialResetarProgresso($db, $instId, $alvo, $tourReset);
            if ($conn && method_exists($conn, 'close')) $conn->close();
            return [200, ['removidos' => $removidos,
                'mensagem' => $removidos > 0
                    ? 'Andamento resetado: o tutorial volta a ser oferecido.'
                    : 'Nada para resetar (sem andamento gravado).']];
        }
        $nomes = [];
        if ($conn && function_exists('pdvDbAll')) {
            try {
                foreach (pdvDbAll($conn,
                    'SELECT idUsuarios, nome FROM usuarios ORDER BY nome LIMIT 500') as $u) {
                    $nomes[(int)$u['idUsuarios']] = (string)$u['nome'];
                }
            } catch (Throwable $e) { /* nome é apoio */ }
        }
        if ($conn && method_exists($conn, 'close')) $conn->close();
        return [200, tutorialProgressoEquipe($db, $instId, $nomes)];
    }
    $tourId = trim((string)($body['tour'] ?? $query['tour'] ?? ''));
    $tour = tutorialTourPorId($tourId);
    if ($tour === null) {
        if ($conn && method_exists($conn, 'close')) $conn->close();
        return [422, ['code' => 'VALIDATION', 'message' => 'Tutorial não encontrado.']];
    }
    $podeVer = tutorialUsuarioTemPermissao($conn, $usuarioId, (string)$tour['permissao']);
    if ($conn && method_exists($conn, 'close')) $conn->close();
    if (!$podeVer) {
        return [403, ['code' => 'FORBIDDEN', 'message' => 'Este tutorial não é para o seu acesso.']];
    }
    if ($route === 'tutorial/estado') {
        $estado = $progresso[$tourId] ?? 'novo';
        return [200, ['tour' => $tourId, 'estado' => $estado,
            'oferecer' => $oferecer && in_array($estado,
                ['novo', 'ofertado', 'lembrar_depois'], true)]];
    }
    $estado = trim((string)($body['estado'] ?? ''));
    if (!tutorialMarcarProgresso($db, $instId, $usuarioId, $tourId, $estado)) {
        return [422, ['code' => 'VALIDATION', 'message' => 'Não deu para guardar o andamento.']];
    }
    return [200, ['tour' => $tourId, 'estado' => $estado]];
}

/** CSS do motor (tema da base, sem moldura colorida). */
function painelTutorialCssSource(): string {
    return <<<'PM_TUTORIAL_CSS'
/* Painel Master — Tutorial interativo (motor do Core). Tema da base
   (--mapos-*), destaque neutro (sem moldura colorida), PC + celular.
   !important só no crítico p/ vencer o reset da base v6. */
.pm-tour-dim{position:fixed!important;z-index:5000;background:rgba(8,8,16,.62)!important;margin:0!important;padding:0!important;border:0!important}
.pm-tour-anel{position:fixed!important;z-index:5001;margin:0!important;padding:0!important;border:2px solid rgba(255,255,255,.92)!important;border-radius:10px!important;box-shadow:0 0 0 1px rgba(0,0,0,.45)!important;pointer-events:none!important;background:transparent!important}
.pm-tour-balao{position:fixed!important;z-index:5002;width:min(340px,calc(100vw - 24px))!important;margin:0!important;padding:14px 16px 12px!important;border-radius:14px!important;border:1px solid var(--mapos-border,#e5e7eb)!important;background:var(--mapos-surface,#fff)!important;color:var(--mapos-text,#18181b)!important;box-shadow:0 18px 44px rgba(0,0,0,.38)!important;font-family:inherit}
.pm-tour-texto{margin:0 0 10px!important;padding:0!important;font-size:15px!important;line-height:1.45!important;overflow-wrap:anywhere}
.pm-tour-rodape{display:flex!important;align-items:center!important;gap:8px!important;margin:0!important;padding:0!important;flex-wrap:wrap}
.pm-tour-progresso{font-size:12px!important;color:var(--mapos-muted,#52525b)!important;margin-right:auto!important}
.pm-tour-btn{flex:0 0 auto!important;padding:8px 14px!important;margin:0!important;border-radius:999px!important;border:1px solid var(--mapos-border,#e5e7eb)!important;background:transparent!important;color:inherit!important;font:inherit;font-size:14px!important;font-weight:700!important;cursor:pointer!important;appearance:none!important;min-height:38px}
.pm-tour-btn[hidden]{display:none!important}
.pm-tour-btn-primario{background:var(--mapos-primary,#F37338)!important;border-color:var(--mapos-primary,#F37338)!important;color:var(--mapos-on-primary,#fff)!important}
.pm-tour-sair{position:absolute!important;top:6px!important;right:8px!important;width:30px!important;height:30px!important;padding:0!important;margin:0!important;border:0!important;border-radius:999px!important;background:transparent!important;color:var(--mapos-muted,#52525b)!important;font-size:15px!important;cursor:pointer!important;appearance:none!important}
.pm-tour-btn:focus-visible,.pm-tour-sair:focus-visible{outline:3px solid var(--mapos-ring,#3b82f6);outline-offset:2px}
.pm-tour-oferta{position:fixed!important;z-index:5002;left:50%!important;bottom:18px!important;transform:translateX(-50%);width:min(360px,calc(100vw - 24px))!important;margin:0!important;padding:14px 16px 12px!important;border-radius:14px!important;border:1px solid var(--mapos-border,#e5e7eb)!important;background:var(--mapos-surface,#fff)!important;color:var(--mapos-text,#18181b)!important;box-shadow:0 18px 44px rgba(0,0,0,.38)!important;font-family:inherit}
@media (max-width:640px){.pm-tour-balao{width:calc(100vw - 24px)!important}.pm-tour-texto{font-size:16px!important}}
PM_TUTORIAL_CSS;
}

/**
 * JS do motor (fonte única; instalado na base em
 * assets/js/pm_tutorial.js e servido pelo módulo Tutorial em
 * tutorial/asset_js). Tours do registro central vão embutidos.
 * Sem JS inline nas telas (CSP script-src 'self').
 */
function painelTutorialJsSource(): string {
    $tours = json_encode(tutorialToursRegistro(),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $js = <<<'PM_TUTORIAL_JS'
/* Painel Master — Tutorial interativo (motor do Core, MIT).
   Tela escurecida + retângulo neutro no recurso de verdade + balão
   curto. Anterior/Próximo/Pular, progresso, sair sempre, teclado
   (setas/Enter/Esc), reposiciona em resize/rotação/rolagem, passo
   sem elemento visível é pulado. Não executa nada sozinho. */
(function () {
  'use strict';
  var TOURS = __PM_TOURS_JSON__;
  function tourPorId(id) {
    for (var i = 0; i < TOURS.length; i++) if (TOURS[i].id === id) return TOURS[i];
    return null;
  }
  // Próximo passo visível a partir de `de`, andando `dir` (+1/-1).
  // `visivel(passo)` decide; -1 = acabou nessa direção.
  function escolherPasso(passos, de, dir, visivel) {
    for (var i = de; i >= 0 && i < passos.length; i += dir) {
      if (visivel(passos[i])) return i;
    }
    return -1;
  }
  if (typeof module !== 'undefined' && module.exports) {
    module.exports = { tours: TOURS, tourPorId: tourPorId, escolherPasso: escolherPasso };
  }
  if (typeof document === 'undefined' || window.__pmTutorial) return;
  window.__pmTutorial = true;

  var ativo = null; // {tour, indice, els:{dims,anel,balao}, alvo, aoClicarAlvo}

  function elementoDoPasso(passo) {
    var el = null;
    try { el = document.querySelector(passo.seletor); } catch (e) { el = null; }
    if (!el) return null;
    var r = el.getBoundingClientRect();
    if (r.width < 2 || r.height < 2) return null;
    var estilo = window.getComputedStyle(el);
    if (estilo.display === 'none' || estilo.visibility === 'hidden') return null;
    return el;
  }
  function raizTela() { return document.querySelector('[data-pm-tutorial-tela]'); }
  function urlBase() {
    var raiz = raizTela();
    return raiz ? (raiz.getAttribute('data-pm-tutorial-url') || '') : '';
  }
  function marcar(tourId, estado) {
    var base = urlBase();
    if (!base) {
      try { localStorage.setItem('pm_tutorial_' + tourId, estado); } catch (e) {}
      return;
    }
    var fd = new FormData();
    fd.append('payload', JSON.stringify({ tour: tourId, estado: estado }));
    var csrf = document.querySelector('[data-csrf-name]');
    if (csrf) fd.append(csrf.getAttribute('data-csrf-name'), csrf.getAttribute('data-csrf-hash') || '');
    fetch(base + '/ajax_marcar', { method: 'POST', body: fd, credentials: 'same-origin' })
      .catch(function () {});
  }
  function estadoLocal(tourId) {
    try { return localStorage.getItem('pm_tutorial_' + tourId) || ''; } catch (e) { return ''; }
  }

  function montar() {
    var dims = [];
    for (var i = 0; i < 4; i++) {
      var d = document.createElement('div');
      d.className = 'pm-tour-dim';
      document.body.appendChild(d);
      dims.push(d);
    }
    var anel = document.createElement('div');
    anel.className = 'pm-tour-anel';
    document.body.appendChild(anel);
    var balao = document.createElement('div');
    balao.className = 'pm-tour-balao';
    balao.setAttribute('role', 'dialog');
    balao.setAttribute('aria-live', 'polite');
    balao.innerHTML =
      '<button type="button" class="pm-tour-sair" aria-label="Sair do tutorial">✕</button>' +
      '<p class="pm-tour-texto"></p>' +
      '<div class="pm-tour-rodape">' +
      '<span class="pm-tour-progresso"></span>' +
      '<button type="button" class="pm-tour-btn" data-tour-acao="pular">Pular</button>' +
      '<button type="button" class="pm-tour-btn" data-tour-acao="anterior">Anterior</button>' +
      '<button type="button" class="pm-tour-btn pm-tour-btn-primario" data-tour-acao="proximo">Próximo</button>' +
      '</div>';
    document.body.appendChild(balao);
    balao.addEventListener('click', function (ev) {
      var sair = ev.target.closest('.pm-tour-sair');
      if (sair) { encerrar('pulado'); return; }
      var btn = ev.target.closest('[data-tour-acao]');
      if (!btn) return;
      var acao = btn.getAttribute('data-tour-acao');
      if (acao === 'pular') encerrar('pulado');
      else if (acao === 'anterior') irPara(ativo.indice - 1, -1);
      else irPara(ativo.indice + 1, 1);
    });
    return { dims: dims, anel: anel, balao: balao };
  }

  function posicionar() {
    if (!ativo || !ativo.alvo) return;
    var r = ativo.alvo.getBoundingClientRect();
    var folga = 6;
    var x = Math.max(0, r.left - folga), y = Math.max(0, r.top - folga);
    var w = Math.min(window.innerWidth - x, r.width + folga * 2);
    var h = Math.min(window.innerHeight - y, r.height + folga * 2);
    var dims = ativo.els.dims;
    var por = function (el, l, t, largura, altura) {
      el.style.left = l + 'px'; el.style.top = t + 'px';
      el.style.width = Math.max(0, largura) + 'px';
      el.style.height = Math.max(0, altura) + 'px';
    };
    por(dims[0], 0, 0, window.innerWidth, y);                    // cima
    por(dims[1], 0, y + h, window.innerWidth, window.innerHeight - y - h); // baixo
    por(dims[2], 0, y, x, h);                                    // esquerda
    por(dims[3], x + w, y, window.innerWidth - x - w, h);        // direita
    por(ativo.els.anel, x, y, w, h);
    var balao = ativo.els.balao;
    var bw = balao.offsetWidth, bh = balao.offsetHeight;
    var bx = Math.min(Math.max(12, x + w / 2 - bw / 2), window.innerWidth - bw - 12);
    var by = y + h + 14;
    if (by + bh > window.innerHeight - 12) by = y - bh - 14;     // sem espaço embaixo: acima
    if (by < 12) by = Math.min(window.innerHeight - bh - 12, y + h + 14);
    balao.style.left = Math.max(12, bx) + 'px';
    balao.style.top = Math.max(12, by) + 'px';
  }
  var reposicionarAgendado = false;
  function aoMudarTela() {
    if (!ativo || reposicionarAgendado) return;
    reposicionarAgendado = true;
    window.requestAnimationFrame(function () {
      reposicionarAgendado = false;
      posicionar();
    });
  }

  function mostrarPasso(indice) {
    var tour = ativo.tour;
    var passo = tour.passos[indice];
    ativo.indice = indice;
    ativo.alvo = elementoDoPasso(passo);
    if (ativo.aoClicarAlvo) {
      document.removeEventListener('click', ativo.aoClicarAlvo, true);
      ativo.aoClicarAlvo = null;
    }
    if (passo.clique && ativo.alvo) {
      var alvo = ativo.alvo;
      ativo.aoClicarAlvo = function (ev) {
        if (ev.target === alvo || alvo.contains(ev.target)) {
          document.removeEventListener('click', ativo.aoClicarAlvo, true);
          ativo.aoClicarAlvo = null;
          setTimeout(function () { if (ativo) irPara(ativo.indice + 1, 1); }, 350);
        }
      };
      document.addEventListener('click', ativo.aoClicarAlvo, true);
    }
    ativo.els.balao.querySelector('.pm-tour-texto').textContent = passo.texto;
    ativo.els.balao.querySelector('.pm-tour-progresso').textContent =
      (indice + 1) + ' de ' + tour.passos.length;
    ativo.els.balao.querySelector('[data-tour-acao="anterior"]').hidden =
      escolherPasso(tour.passos, indice - 1, -1, function (p) { return !!elementoDoPasso(p); }) < 0;
    ativo.els.balao.querySelector('[data-tour-acao="proximo"]').textContent =
      escolherPasso(tour.passos, indice + 1, 1, function (p) { return !!elementoDoPasso(p); }) < 0
        ? 'Terminar' : 'Próximo';
    if (ativo.alvo && ativo.alvo.scrollIntoView) {
      ativo.alvo.scrollIntoView({ block: 'center', behavior: 'smooth' });
    }
    posicionar();
    setTimeout(posicionar, 380); // depois da rolagem suave
    var prox = ativo.els.balao.querySelector('[data-tour-acao="proximo"]');
    if (prox) prox.focus();
  }

  function irPara(de, dir) {
    if (!ativo) return;
    var indice = escolherPasso(ativo.tour.passos, de, dir,
      function (p) { return !!elementoDoPasso(p); });
    if (indice < 0) {
      encerrar(dir > 0 ? 'concluido' : 'pulado');
      return;
    }
    mostrarPasso(indice);
  }

  function aoTeclar(ev) {
    if (!ativo) return;
    if (ev.key === 'Escape') { ev.preventDefault(); encerrar('pulado'); }
    else if (ev.key === 'ArrowRight' || ev.key === 'Enter') { ev.preventDefault(); irPara(ativo.indice + 1, 1); }
    else if (ev.key === 'ArrowLeft') { ev.preventDefault(); irPara(ativo.indice - 1, -1); }
  }

  function encerrar(estado) {
    if (!ativo) return;
    var tourId = ativo.tour.id;
    if (ativo.aoClicarAlvo) document.removeEventListener('click', ativo.aoClicarAlvo, true);
    ativo.els.dims.forEach(function (d) { d.remove(); });
    ativo.els.anel.remove();
    ativo.els.balao.remove();
    ativo = null;
    document.removeEventListener('keydown', aoTeclar, true);
    window.removeEventListener('resize', aoMudarTela);
    window.removeEventListener('orientationchange', aoMudarTela);
    window.removeEventListener('scroll', aoMudarTela, true);
    if (estado) marcar(tourId, estado);
  }

  function iniciar(tourId) {
    var tour = tourPorId(tourId);
    if (!tour) return false;
    if (ativo) encerrar(null);
    ativo = { tour: tour, indice: 0, els: montar(), alvo: null, aoClicarAlvo: null };
    document.addEventListener('keydown', aoTeclar, true);
    window.addEventListener('resize', aoMudarTela);
    window.addEventListener('orientationchange', aoMudarTela);
    window.addEventListener('scroll', aoMudarTela, true);
    var primeiro = escolherPasso(tour.passos, 0, 1,
      function (p) { return !!elementoDoPasso(p); });
    if (primeiro < 0) { encerrar(null); return false; }
    mostrarPasso(primeiro);
    return true;
  }

  function oferecer(tour) {
    var caixa = document.createElement('div');
    caixa.className = 'pm-tour-oferta';
    caixa.setAttribute('role', 'dialog');
    caixa.innerHTML =
      '<p class="pm-tour-texto">Quer ver rapidinho como funciona?</p>' +
      '<div class="pm-tour-rodape">' +
      '<button type="button" class="pm-tour-btn" data-oferta="nunca">Não mostrar</button>' +
      '<button type="button" class="pm-tour-btn" data-oferta="depois">Lembrar depois</button>' +
      '<button type="button" class="pm-tour-btn pm-tour-btn-primario" data-oferta="sim">Ver tutorial</button>' +
      '</div>';
    document.body.appendChild(caixa);
    caixa.addEventListener('click', function (ev) {
      var btn = ev.target.closest('[data-oferta]');
      if (!btn) return;
      caixa.remove();
      var escolha = btn.getAttribute('data-oferta');
      if (escolha === 'sim') iniciar(tour.id);
      else if (escolha === 'depois') marcar(tour.id, 'lembrar_depois');
      else marcar(tour.id, 'nao_mostrar');
    });
  }

  function arranque() {
    var raiz = raizTela();
    var params = new URLSearchParams(window.location.search);
    var pedido = params.get('pm_tutorial');
    if (pedido && tourPorId(pedido)) { iniciar(pedido); return; }
    if (!raiz) return;
    var tour = tourPorId(raiz.getAttribute('data-pm-tutorial-tela'));
    if (!tour) return;
    var base = urlBase();
    if (!base) { // Painel: andamento no navegador
      var estadoSalvo = estadoLocal(tour.id);
      if (!estadoSalvo || estadoSalvo === 'ofertado'
          || estadoSalvo === 'lembrar_depois') oferecer(tour);
      return;
    }
    fetch(base + '/ajax_estado?tour=' + encodeURIComponent(tour.id),
      { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        var dados = (json && json.data) || {};
        if (dados.oferecer) oferecer(tour);
      })
      .catch(function () {}); // sem módulo Tutorial: sem oferta, sem erro na tela
  }

  window.PmTutorial = { iniciar: iniciar, tours: TOURS };
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', arranque);
  } else {
    arranque();
  }
})();
PM_TUTORIAL_JS;
    return str_replace('__PM_TOURS_JSON__', (string)$tours, $js);
}
