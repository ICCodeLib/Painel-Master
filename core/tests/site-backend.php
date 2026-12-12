<?php
declare(strict_types=1);
/**
 * Prova funcional do backend do Site (1.0.1) com SQLite temporário:
 * estado, configurar (admin/slug/chave), itens selecionados, área
 * do cliente (padrão = endereço da base), campanhas (seção some sem
 * campanha ativa), orçamento público + anti-spam, relatórios e
 * render público. Sem banco da base: empresa_base cai p/ a
 * instalação, catálogo/campanhas voltam vazios (não derruba).
 * Uso: php tests/site-backend.php   (sai 1 se algo falhar)
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('403 Forbidden');
}
require_once dirname(__DIR__) . '/lib.php';

$falhas = [];
function okSite(bool $cond, string $label, array &$falhas): void {
    echo ($cond ? '  OK   ' : '  FALHA') . ' ' . $label . "\n";
    if (!$cond) $falhas[] = $label;
}

$tmp = sys_get_temp_dir() . '/pm-site-test-' . bin2hex(random_bytes(4)) . '.sqlite';
$db = new LocalDbAdapter(['db_driver' => 'sqlite', 'sqlite_path' => $tmp,
    'app_key' => bin2hex(random_bytes(32))]);
$db->query("CREATE TABLE ext_installations (id INTEGER PRIMARY KEY,
    name TEXT, url TEXT, mapos_root_path TEXT)");
$db->query("INSERT INTO ext_installations (id, name, url, mapos_root_path)
    VALUES (7, 'Loja Teste', 'https://base.exemplo.com.br/', '')");
$db->query("INSERT INTO ext_installations (id, name, url, mapos_root_path)
    VALUES (8, 'Outra Loja', 'https://outra.exemplo.com.br/', '')");
ensureSiteSchema($db);
ensureSiteSchema($db); // idempotente

$ctx = ['module_slug' => 'mapos-site', 'installation_id' => 7];

// Estado inicial: não configurado, tipos/temas/empresa/resumo.
[$st, $estado] = moduleApiSite($db, [], $ctx, 'site/estado', 'GET', [], []);
okSite($st === 200 && $estado['configurado'] === false, 'estado inicial não configurado', $falhas);
okSite(array_column($estado['tipos'], 'id') === ['assistencia_celulares',
    'tecnico_refrigeracao', 'mecanico', 'atelie_costura_personalizacao']
    && count($estado["temas"]) === 7, 'tipos do Edgar e temas listados', $falhas);
foreach ($estado['tipos'] as $tipoTeste) {
    okSite(count($tipoTeste['servicos_padrao']) >= 4
        && $tipoTeste['slogan_padrao'] !== '' && $tipoTeste['sobre_padrao'] !== ''
        && in_array('orcamento', $tipoTeste['widgets'], true)
        && in_array('area_cliente', $tipoTeste['widgets'], true),
        'tipo ' . $tipoTeste['id'] . ' com textos/serviços/widgets próprios', $falhas);
}
okSite($estado['empresa_base']['nome'] === 'Loja Teste'
    && $estado['empresa_base']['url'] === 'https://base.exemplo.com.br/',
    'empresa_base da instalação (com url)', $falhas);
okSite($estado['area_cliente_url_padrao'] === 'https://base.exemplo.com.br/',
    'área do cliente: padrão é o endereço da base', $falhas);
okSite($estado['campanhas_site'] === [] && $estado['catalogo_base'] === ['produtos' => [], 'servicos' => []],
    'sem banco da base: campanhas/catálogo vazios, sem erro', $falhas);
okSite($estado['resumo'] === ['visitas_30d' => 0, 'orcamentos_30d' => 0, 'orcamentos_novos' => 0],
    'resumo zerado', $falhas);

// Gate de slug e método.
[$stGate] = moduleApiSite($db, [], ['module_slug' => 'mapos-pdv', 'installation_id' => 7],
    'site/estado', 'GET', [], []);
okSite($stGate === 403, 'outro módulo não chama site/*', $falhas);
okSite(moduleRouteSlugGate('site/estado', 'mapos-pdv') !== null
    && moduleRouteSlugGate('site/estado', 'mapos-site') === null,
    'gate de slug site/ -> mapos-site', $falhas);

// Configurar sem admin = 403; com admin salva e gera chave 1x.
$config = [
    'tipo_empresa' => 'assistencia_celulares', 'tema' => 'moderno_azul_dourado',
    'nome_empresa' => 'Loja Teste', 'slug' => 'loja-teste',
    'whatsapp' => '(11) 99999-8888', 'telefone' => '(11) 3333-4444',
    'endereco' => 'Rua A, 100', 'cidade' => 'São Paulo', 'uf' => 'SP',
    'horario' => 'Seg a Sex, 9h às 18h', 'publicado' => true,
    'mostrar_precos' => true,
    'destaques' => [['titulo' => 'Troca de tela', 'texto' => 'Na hora',
        'preco' => 'a partir de R$ 149', 'imagem' => '', 'link' => '']],
    'itens_site' => [
        ['tipo' => 'produto', 'ref_id' => 10, 'titulo' => 'Capinha',
         'descricao' => 'Anti-impacto', 'imagem' => 'https://img.exemplo.com.br/c.jpg',
         'preco_centavos' => 4990, 'mostrar_preco' => true, 'ordem' => 2, 'ativo' => true],
        ['tipo' => 'servico', 'ref_id' => 3, 'titulo' => 'Troca de bateria',
         'descricao' => 'Com garantia', 'imagem' => '',
         'preco_centavos' => 12900, 'mostrar_preco' => false, 'ordem' => 1, 'ativo' => true],
        ['tipo' => 'produto', 'ref_id' => 11, 'titulo' => 'Oculto',
         'descricao' => '', 'imagem' => '', 'preco_centavos' => 100,
         'mostrar_preco' => true, 'ordem' => 0, 'ativo' => false],
        ['tipo' => 'produto', 'ref_id' => 10, 'titulo' => 'Duplicado',
         'descricao' => '', 'imagem' => '', 'preco_centavos' => 1,
         'mostrar_preco' => true, 'ordem' => 3, 'ativo' => true],
    ],
];
[$stSemAdmin] = moduleApiSite($db, [], $ctx, 'site/configurar', 'POST',
    ['config' => $config, 'usuario_id' => 2, 'usuario_admin' => false], []);
okSite($stSemAdmin === 403, 'configurar sem admin = 403', $falhas);
[$stCfg, $salvo] = moduleApiSite($db, [], $ctx, 'site/configurar', 'POST',
    ['config' => $config, 'usuario_id' => 1, 'usuario_admin' => true], []);
okSite($stCfg === 200 && !empty($salvo['chave_publica'])
    && str_starts_with($salvo['chave_publica'], 'pm-site-'),
    'configurar salva e gera chave pública (1ª vez inteira)', $falhas);
okSite(str_contains($salvo['url_publica'], 'site.php?s=loja-teste'),
    'url_publica por slug', $falhas);
okSite(count($salvo['config']['servicos']) >= 4,
    'serviços padrão do tipo quando ausentes', $falhas);
okSite(count($salvo['config']['itens_site']) === 3,
    'itens_site: duplicado tipo+ref_id entra 1x', $falhas);

// Segunda vez: chave não volta inteira, só mascarada.
[$stCfg2, $salvo2] = moduleApiSite($db, [], $ctx, 'site/configurar', 'POST',
    ['config' => ['slogan' => 'Seu celular novo de novo'],
     'usuario_id' => 1, 'usuario_admin' => true], []);
okSite($stCfg2 === 200 && !isset($salvo2['chave_publica'])
    && str_contains($salvo2['chave_publica_mascarada'], '••••'),
    '2ª vez: só chave mascarada, merge mantém o resto', $falhas);
okSite($salvo2['config']['nome_empresa'] === 'Loja Teste',
    'merge por campo ausente mantém config', $falhas);

// Slug de outra instalação = 409.
[$stConflito] = moduleApiSite($db, [], ['module_slug' => 'mapos-site', 'installation_id' => 8],
    'site/configurar', 'POST',
    ['config' => ['nome_empresa' => 'Outra', 'slug' => 'loja-teste'],
     'usuario_id' => 1, 'usuario_admin' => true], []);
okSite($stConflito === 409, 'slug repetido entre instalações = 409', $falhas);

// Público: dados por slug e por chave; itens só ativos/ordenados.
$linha = siteResolverPublico($db, 'loja-teste');
$dados = siteDadosPublicos($db, $linha);
okSite($dados !== null && $dados['config']['nome_empresa'] === 'Loja Teste',
    'dados públicos por slug', $falhas);
okSite(siteResolverPublico($db, '', $salvo['chave_publica']) !== null,
    'resolve por chave pública', $falhas);
$itensPub = $dados['config']['itens_site'];
okSite(array_column($itensPub, 'titulo') === ['Troca de bateria', 'Capinha'],
    'público: só ativo/selecionado, na ordem', $falhas);
okSite($itensPub[0]['preco_formatado'] === '' && $itensPub[0]['preco_centavos'] === 0,
    'preço oculto quando mostrar_preco=false', $falhas);
okSite($itensPub[1]['preco_formatado'] === 'R$ 49,90',
    'preço formatado quando mostrar_preco=true', $falhas);
okSite($dados['config']['area_cliente_url'] === 'https://base.exemplo.com.br/',
    'área do cliente efetiva = endereço da base (config vazia)', $falhas);
okSite(!isset($dados['config']['campanhas_ids']), 'público sem dado interno', $falhas);

// mostrar_precos geral desligado esconde todos os preços.
[$stPreco] = moduleApiSite($db, [], $ctx, 'site/configurar', 'POST',
    ['config' => ['mostrar_precos' => false, 'area_cliente_url' => 'https://cliente.exemplo.com.br/'],
     'usuario_id' => 1, 'usuario_admin' => true], []);
$dados2 = siteDadosPublicos($db, siteResolverPublico($db, 'loja-teste'));
okSite($stPreco === 200 && $dados2['config']['itens_site'][1]['preco_formatado'] === ''
    && $dados2['config']['destaques'][0]['preco'] === '',
    'mostrar_precos=false esconde preço de item e destaque', $falhas);
okSite($dados2['config']['area_cliente_url'] === 'https://cliente.exemplo.com.br/',
    'area_cliente_url configurada vence o padrão', $falhas);
moduleApiSite($db, [], $ctx, 'site/configurar', 'POST',
    ['config' => ['mostrar_precos' => true], 'usuario_id' => 1, 'usuario_admin' => true], []);
$dados = siteDadosPublicos($db, siteResolverPublico($db, 'loja-teste'));

// Render: área do cliente visível, animações, sem campanha = sem seção.
$html = siteRenderPublico($dados);
okSite(str_contains($html, 'Área do cliente')
    && str_contains($html, 'https://cliente.exemplo.com.br/'),
    'render: botão Área do cliente (topo/hero)', $falhas);
okSite(str_contains($html, 'prefers-reduced-motion') && str_contains($html, '@keyframes'),
    'render: animações leves + prefers-reduced-motion', $falhas);
okSite(!str_contains($html, 'id="campanhas"') && !str_contains($html, 'Promoções'),
    'render: sem campanha ativa, seção de campanhas some inteira', $falhas);
okSite(str_contains($html, 'id="itens"') && str_contains($html, 'Capinha')
    && !str_contains($html, 'Oculto'),
    'render: itens selecionados, inativo fora', $falhas);
okSite(str_contains($html, 'wa.me/5511999998888')
    && str_contains($html, 'google.com/maps?q='),
    'render: WhatsApp flutuante e mapa pelo endereço', $falhas);
$dadosCamp = $dados;
$dadosCamp['campanhas'] = [['id' => 1, 'titulo' => 'Promo X', 'texto' => 'Só hoje',
    'imagem' => '', 'link' => '']];
okSite(str_contains(siteRenderPublico($dadosCamp), 'id="campanhas"'),
    'render: com campanha ativa, seção aparece', $falhas);
okSite(str_contains(siteRenderPreparacao('Loja'), 'site'),
    'render: página em preparação', $falhas);

// Orçamento público + honeypot + limite + status + relatórios.
[$stOrc, $orc] = siteOrcamentoReceber($db, $linha,
    ['nome' => 'Maria', 'telefone' => '(11) 98888-7777',
     'servico' => 'Troca de tela', 'mensagem' => 'Quebrou a tela'], 'api');
okSite($stOrc === 201 && !empty($orc['ok']), 'orçamento público grava', $falhas);
[$stHoney] = siteOrcamentoReceber($db, $linha,
    ['nome' => 'Robo', 'telefone' => '(11) 90000-0000',
     'mensagem' => 'spam', 'website' => 'http://spam'], 'api');
[, $estado2] = moduleApiSite($db, [], $ctx, 'site/estado', 'GET', [], []);
okSite($stHoney === 200 && count($estado2['orcamentos']) === 1
    && $estado2['resumo']['orcamentos_novos'] === 1,
    'honeypot responde ok sem gravar', $falhas);
$orcId = (int)$estado2['orcamentos'][0]['id'];
[$stStatus, $statusPayload] = moduleApiSite($db, [], $ctx,
    'site/orcamento_status', 'POST', ['id' => $orcId, 'status' => 'atendido'], []);
okSite($stStatus === 200 && $statusPayload['orcamento']['status'] === 'atendido',
    'orcamento_status atualiza', $falhas);
for ($i = 0; $i < 5; $i++) {
    siteOrcamentoReceber($db, $linha,
        ['nome' => 'Joao', 'telefone' => '(11) 97777-6666', 'mensagem' => 'oi'], 'site');
}
[$stLimite] = siteOrcamentoReceber($db, $linha,
    ['nome' => 'Joao', 'telefone' => '(11) 97777-6666', 'mensagem' => 'oi'], 'site');
okSite($stLimite === 429, 'limite de 5/hora por telefone (hash)', $falhas);

siteRegistrarVisita($db, 7);
siteRegistrarVisita($db, 7);
[$stRel, $rel] = moduleApiSite($db, [], $ctx, 'site/relatorios', 'GET', [], []);
okSite($stRel === 200 && count($rel['por_dia']) === 30
    && $rel['resumo']['visitas_30d'] === 2
    && $rel['por_origem'] !== [],
    'relatórios: 30 dias, visitas agregadas, por origem', $falhas);

// Não publicado não vaza no público.
moduleApiSite($db, [], $ctx, 'site/configurar', 'POST',
    ['config' => ['publicado' => false], 'usuario_id' => 1, 'usuario_admin' => true], []);
okSite(siteDadosPublicos($db, siteResolverPublico($db, 'loja-teste')) === null,
    'não publicado: dados públicos = null (404 na API)', $falhas);

// Temas que a tela envia (inclusive id antigo) nunca dão "tema inválido".
foreach (['azul-dourado', 'moderno_azul_dourado', 'verde', 'escuro',
    'vermelho', 'roxo', 'grafite', 'claro'] as $temaTela) {
    [$erroTema, $cfgTema] = siteConfigNormalizar(
        ['tema' => $temaTela, 'nome' => 'Loja', 'publicado' => true]);
    okSite($erroTema === null && $cfgTema['nome_empresa'] === 'Loja',
        'tema da tela aceito: ' . $temaTela, $falhas);
}

// Galeria + biblioteca de mídia + layout + depoimentos (1.0.1).
$png1x1 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8Xw8AAwMCAO+ip1sAAAAASUVORK5CYII=';
[$stUp, $up] = moduleApiSite($db, [], $ctx, 'site/midia/upload', 'POST',
    ['nome' => 'foto-loja.png', 'conteudo_base64' => $png1x1,
     'usuario_id' => 1, 'usuario_admin' => true], []);
okSite($stUp === 201 && !empty($up['midia']['url'])
    && str_contains($up['midia']['url'], 'route=midia'),
    'upload de imagem entra na biblioteca com URL pública', $falhas);
[$stUp2, $up2] = moduleApiSite($db, [], $ctx, 'site/midia/upload', 'POST',
    ['nome' => 'foto-loja.png', 'conteudo_base64' => $png1x1,
     'usuario_id' => 1, 'usuario_admin' => true], []);
okSite($stUp2 === 201 && $up2['reutilizada'] === true
    && $up2['midia']['arquivo'] === $up['midia']['arquivo'],
    'mesma imagem de novo reaproveita (sem duplicar)', $falhas);
[$stUpSemAdmin] = moduleApiSite($db, [], $ctx, 'site/midia/upload', 'POST',
    ['nome' => 'x.png', 'conteudo_base64' => $png1x1,
     'usuario_id' => 2, 'usuario_admin' => false], []);
okSite($stUpSemAdmin === 403, 'upload sem admin = 403', $falhas);
[$stUpFalso] = moduleApiSite($db, [], $ctx, 'site/midia/upload', 'POST',
    ['nome' => 'disfarce.png', 'conteudo_base64' => base64_encode('<?php echo 1;'),
     'usuario_id' => 1, 'usuario_admin' => true], []);
okSite($stUpFalso === 422, 'arquivo disfarçado de imagem é recusado', $falhas);
$paraServir = siteMidiaParaServir($db, $up['midia']['arquivo']);
okSite($paraServir !== null && is_file($paraServir['caminho'])
    && siteMidiaParaServir($db, '../config.php') === null,
    'servir mídia: só arquivo conhecido da biblioteca', $falhas);

$urlFoto = $up['midia']['url'];
[$stGal, $salvoGal] = moduleApiSite($db, [], $ctx, 'site/configurar', 'POST',
    ['config' => [
        'publicado' => true,
        'galeria' => [
            ['imagem' => $urlFoto, 'legenda' => 'Nossa loja', 'ordem' => 1,
             'ativo' => true, 'destaque' => true],
            ['imagem' => 'https://img.exemplo.com.br/b.jpg', 'legenda' => 'Bancada',
             'ordem' => 0, 'ativo' => true, 'destaque' => true],
            ['imagem' => 'https://img.exemplo.com.br/oculta.jpg', 'legenda' => 'Oculta',
             'ordem' => 2, 'ativo' => false, 'destaque' => false],
        ],
        'depoimentos' => [
            ['nome' => 'Maria', 'texto' => 'Trocaram a tela no mesmo dia.', 'nota' => 5],
            ['nome' => '', 'texto' => 'sem nome sai', 'nota' => 5],
        ],
        'layout' => [
            ['id' => 'galeria', 'ativo' => true, 'titulo' => 'Fotos da loja',
             'subtitulo' => '', 'fundo' => 'escuro'],
            ['id' => 'hero', 'ativo' => true],
            ['id' => 'servicos', 'ativo' => false],
            ['id' => 'galeria', 'ativo' => true],
            ['id' => 'inexistente', 'ativo' => true],
        ],
    ], 'usuario_id' => 1, 'usuario_admin' => true], []);
okSite($stGal === 200 && count($salvoGal['config']['galeria']) === 3
    && count(array_filter($salvoGal['config']['galeria'],
        fn($g) => !empty($g['destaque']))) === 1,
    'galeria salva com capa única', $falhas);
okSite(count($salvoGal['config']['depoimentos']) === 1,
    'depoimento sem nome não entra', $falhas);
$idsLayout = array_column($salvoGal['config']['layout'], 'id');
okSite($idsLayout[0] === 'galeria' && $idsLayout[1] === 'hero'
    && count($idsLayout) === count(siteSecoesLayout())
    && count(array_unique($idsLayout)) === count($idsLayout),
    'layout: ordem salva, sem duplicar, seção nova entra no fim', $falhas);

$dadosGal = siteDadosPublicos($db, siteResolverPublico($db, 'loja-teste'));
okSite(count($dadosGal['config']['galeria']) === 2
    && $dadosGal['config']['galeria'][0]['legenda'] === 'Bancada',
    'público: galeria só ativa, na ordem', $falhas);
$htmlGal = siteRenderPublico($dadosGal);
okSite(str_contains($htmlGal, 'Fotos da loja')
    && str_contains($htmlGal, 'id="galeria-fotos"')
    && str_contains($htmlGal, 'Trocaram a tela no mesmo dia')
    && str_contains($htmlGal, 'Acompanhar meus dados')
    && !str_contains($htmlGal, 'Oculta'),
    'render: galeria + depoimento + área do cliente, oculta fora', $falhas);
okSite(strpos($htmlGal, 'Fotos da loja') < strpos($htmlGal, 'class="hero"'),
    'render segue a ordem do layout (galeria antes do hero)', $falhas);
okSite(!str_contains($htmlGal, 'id="servicos"'),
    'seção desligada no layout some do site', $falhas);

// Sem foto nenhuma: imagem padrão gerada do tipo no hero e na
// galeria (recortes), sem depoimento inventado (1.0.1).
foreach (siteTiposEmpresa() as $tipoTeste) {
    [, $cfgTipo] = siteConfigNormalizar([
        'tipo_empresa' => $tipoTeste['id'], 'nome_empresa' => 'Empresa ' . $tipoTeste['id'],
        'publicado' => true, 'slug' => 'tipo-' . $tipoTeste['id']]);
    $publicaTipo = siteConfigPublica($cfgTipo);
    $htmlTipo = siteRenderPublico(['slug' => $cfgTipo['slug'],
        'config' => $publicaTipo, 'campanhas' => [],
        'url_publica' => '']);
    $padraoTipo = siteImagemPadraoParaServir($tipoTeste['id']);
    okSite(str_contains($htmlTipo, 'hero-foto foto-padrao')
        && str_contains($htmlTipo, 'route=padrao&amp;tipo=' . $tipoTeste['id'])
        && substr_count($htmlTipo, 'class="foto-padrao-fig"') === 3
        && str_contains($htmlTipo, 'Pedir orçamento')
        && !str_contains($htmlTipo, 'id="depoimentos"')
        && !str_contains($htmlTipo, 'id="campanhas"'),
        'tipo ' . $tipoTeste['id'] . ': hero+galeria com imagem padrão do tema',
        $falhas);
    okSite($padraoTipo !== null && is_file($padraoTipo['caminho'])
        && filesize($padraoTipo['caminho']) < 250 * 1024
        && count($publicaTipo['imagens_padrao']['galeria']) === 3,
        'tipo ' . $tipoTeste['id'] . ': arquivo padrão embutido <250KB',
        $falhas);
}
okSite(siteImagemPadraoParaServir('../config') === null
    && siteImagemPadraoUrl('inexistente') === ''
    && count($estado['imagens_padrao']) === 4,
    'imagem padrão: whitelist por tipo + mapa no estado', $falhas);

// Foto própria vence; limpar volta p/ padrão; trocar tipo troca.
[, $cfgPropria] = siteConfigNormalizar([
    'tipo_empresa' => 'mecanico', 'nome_empresa' => 'Oficina',
    'publicado' => true, 'slug' => 'oficina',
    'hero_imagem_url' => 'https://img.exemplo.com.br/minha.jpg',
    'galeria' => [['imagem' => 'https://img.exemplo.com.br/g1.jpg',
        'legenda' => 'Minha foto', 'ativo' => true, 'destaque' => true]],
    'destaques' => [['titulo' => 'Revisão', 'texto' => 'Completa',
        'preco' => '', 'imagem' => '', 'link' => '']]]);
$htmlPropria = siteRenderPublico(['slug' => 'oficina',
    'config' => siteConfigPublica($cfgPropria), 'campanhas' => [],
    'url_publica' => '']);
okSite(str_contains($htmlPropria, 'minha.jpg')
    && !str_contains($htmlPropria, 'hero-foto foto-padrao')
    && !str_contains($htmlPropria, 'class="foto-padrao-fig"')
    && substr_count($htmlPropria, 'route=padrao&amp;tipo=mecanico') >= 1,
    'foto própria vence no hero/galeria; destaque sem foto usa padrão',
    $falhas);
[, $cfgVolta] = siteConfigNormalizar(
    ['hero_imagem_url' => '', 'galeria' => [], 'tipo_empresa' => 'atelie_costura_personalizacao'],
    $cfgPropria);
$htmlVolta = siteRenderPublico(['slug' => 'oficina',
    'config' => siteConfigPublica($cfgVolta), 'campanhas' => [],
    'url_publica' => '']);
okSite(str_contains($htmlVolta, 'route=padrao&amp;tipo=atelie_costura_personalizacao')
    && !str_contains($htmlVolta, 'minha.jpg'),
    'limpar foto + trocar tipo: volta p/ padrão do novo tipo', $falhas);

// Rascunho não vaza; publicar aplica; despublicar tira do ar;
// histórico registra; FAQ/pagamento/atendimento/aberto agora.
[$stRasc, $rasc] = moduleApiSite($db, [], $ctx, 'site/configurar', 'POST',
    ['acao' => 'rascunho', 'usuario_id' => 1, 'usuario_admin' => true,
     'usuario_nome' => 'Admin Teste',
     'config' => ['nome_empresa' => 'Loja Rascunho', 'publicado' => true,
        'horario_inicio' => '08:00', 'horario_fim' => '18:00',
        'dias_funcionamento' => [1, 2, 3, 4, 5, 6],
        'formas_pagamento' => ['Pix', 'Cartão de crédito', 'Vale inventado'],
        'area_atendimento' => 'Centro e bairros próximos',
        'garantia_texto' => 'Garantia de 90 dias no serviço.',
        'faq' => [['pergunta' => 'Faz orçamento sem compromisso?',
                   'resposta' => 'Faz sim, pelo WhatsApp.'],
                  ['pergunta' => '', 'resposta' => 'sem pergunta sai']],
        'hero_imagem_url' => '']], []);
$dadosRasc = siteDadosPublicos($db, siteResolverPublico($db, 'loja-teste'));
okSite($stRasc === 200 && $rasc['tem_rascunho'] === true
    && $dadosRasc['config']['nome_empresa'] === 'Loja Teste',
    'rascunho salvo não vaza p/ o público', $falhas);
[, $estadoRasc] = moduleApiSite($db, [], $ctx, 'site/estado', 'GET', [], []);
okSite($estadoRasc['tem_rascunho'] === true
    && $estadoRasc['config']['nome_empresa'] === 'Loja Rascunho'
    && $estadoRasc['publicado'] === true,
    'estado: tela edita rascunho, publicado continua no ar', $falhas);
[$stPub, $pub] = moduleApiSite($db, [], $ctx, 'site/configurar', 'POST',
    ['acao' => 'publicar', 'usuario_id' => 1, 'usuario_admin' => true,
     'usuario_nome' => 'Admin Teste', 'config' => $rasc['config']], []);
$dadosPub = siteDadosPublicos($db, siteResolverPublico($db, 'loja-teste'));
$htmlPub = siteRenderPublico($dadosPub);
okSite($stPub === 200 && $pub['tem_rascunho'] === false
    && $dadosPub['config']['nome_empresa'] === 'Loja Rascunho'
    && $dadosPub['config']['formas_pagamento'] === ['Pix', 'Cartão de crédito']
    && count($dadosPub['config']['faq']) === 1
    && array_key_exists('aberto_agora', $dadosPub['config']),
    'publicar aplica rascunho (pagamento/FAQ validados)', $falhas);
okSite(str_contains($htmlPub, 'Perguntas frequentes')
    && str_contains($htmlPub, 'Faz orçamento sem compromisso?')
    && str_contains($htmlPub, 'Centro e bairros próximos')
    && str_contains($htmlPub, 'Garantia de 90 dias')
    && str_contains($htmlPub, 'Pix')
    && (str_contains($htmlPub, 'Aberto agora')
        || str_contains($htmlPub, 'Fechado agora'))
    && strpos($htmlPub, 'id="faq"') < strpos($htmlPub, 'id="orcamento"'),
    'render: FAQ antes do orçamento + pagamento/atendimento/garantia/aberto',
    $falhas);
$seg10h = new DateTimeImmutable('2026-12-14 10:00:00',
    new DateTimeZone('America/Sao_Paulo'));
$dom10h = new DateTimeImmutable('2026-12-13 10:00:00',
    new DateTimeZone('America/Sao_Paulo'));
okSite(siteAbertoAgora($dadosPub['config'], $seg10h) === true
    && siteAbertoAgora($dadosPub['config'], $dom10h) === false
    && siteAbertoAgora([], $seg10h) === null,
    'aberto agora: dia/hora certos, sem config = null', $falhas);
[$stDespub] = moduleApiSite($db, [], $ctx, 'site/configurar', 'POST',
    ['acao' => 'despublicar', 'usuario_id' => 1, 'usuario_admin' => true,
     'usuario_nome' => 'Admin Teste', 'config' => []], []);
okSite($stDespub === 200
    && siteDadosPublicos($db, siteResolverPublico($db, 'loja-teste')) === null,
    'despublicar tira do ar sem apagar', $falhas);
[, $estadoHist] = moduleApiSite($db, [], $ctx, 'site/estado', 'GET', [], []);
$acoesHist = array_column($estadoHist['historico'], 'acao');
okSite(in_array('rascunho', $acoesHist, true)
    && in_array('publicar', $acoesHist, true)
    && in_array('despublicar', $acoesHist, true),
    'histórico registra rascunho/publicar/despublicar', $falhas);
moduleApiSite($db, [], $ctx, 'site/configurar', 'POST',
    ['acao' => 'publicar', 'usuario_id' => 1, 'usuario_admin' => true,
     'config' => ['nome_empresa' => 'Loja Teste']], []);

// Módulo desativado na base = site fora do ar (e orçamento recusado).
$db->query("CREATE TABLE ext_modules (id INTEGER PRIMARY KEY, slug TEXT)");
$db->query("CREATE TABLE ext_module_deployments (id INTEGER PRIMARY KEY,
    module_id INTEGER, installation_id INTEGER, status TEXT)");
$db->query("INSERT INTO ext_modules (id, slug) VALUES (1, 'mapos-site')");
$db->query("INSERT INTO ext_module_deployments (module_id, installation_id, status)
    VALUES (1, 7, 'inactive')");
okSite(siteDadosPublicos($db, siteResolverPublico($db, 'loja-teste')) === null,
    'módulo desativado: site fora do ar', $falhas);
[$stOrcInativo] = siteOrcamentoReceber($db,
    siteResolverPublico($db, 'loja-teste'),
    ['nome' => 'Maria', 'telefone' => '(11) 98888-7777', 'mensagem' => 'oi'], 'api');
okSite($stOrcInativo === 404, 'módulo desativado: orçamento recusado', $falhas);
$db->query("UPDATE ext_module_deployments SET status = 'active'");
okSite(siteDadosPublicos($db, siteResolverPublico($db, 'loja-teste')) !== null,
    'módulo reativado: site volta', $falhas);

// Protocolo do orçamento + conversão nos relatórios.
[$stOrc2, $orc2] = siteOrcamentoReceber($db,
    siteResolverPublico($db, 'loja-teste'),
    ['nome' => 'Ana', 'telefone' => '(11) 96666-5555',
     'mensagem' => 'Preciso de orçamento'], 'api');
[, $rel2] = moduleApiSite($db, [], $ctx, 'site/relatorios', 'GET', [], []);
okSite($stOrc2 === 201 && ($orc2['protocolo'] ?? 0) > 0
    && array_key_exists('conversao_pct', $rel2['resumo']),
    'orçamento com protocolo + conversão nos relatórios', $falhas);

// Apagar da biblioteca tira arquivo e registro.
[$stDel] = moduleApiSite($db, [], $ctx, 'site/midia/excluir', 'POST',
    ['id' => $up['midia']['id'], 'usuario_id' => 1, 'usuario_admin' => true], []);
okSite($stDel === 200 && siteMidiaParaServir($db, $up['midia']['arquivo']) === null,
    'apagar imagem da biblioteca', $falhas);


@unlink($tmp);
echo $falhas === [] ? "\nRESULTADO SITE: tudo OK\n"
    : "\nRESULTADO SITE: " . count($falhas) . " falha(s)\n";
exit($falhas === [] ? 0 : 1);
