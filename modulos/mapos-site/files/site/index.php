<?php
/**
 * Site público — Módulo Site v1.0.1 (MIT) · Autor: Edgar Meireles
 *
 * Página do cliente. Funciona na mesma base (/site) ou em outro
 * domínio: copie esta pasta `site/` (com `img/`, as imagens
 * padrão do tema) junto com
 * `assets/css/pm_site_publico.css` e `assets/js/pm_site_publico.js`
 * mantendo o caminho relativo (../assets/...) e preencha as três
 * constantes abaixo. Na mesma base, os valores gravados pelo deploy
 * em application/cache/pm_mapos-site_painel.json vencem as constantes.
 *
 * Só a chave PÚBLICA do site vai aqui — nunca credencial interna.
 * Os dados vêm do Painel: ?api=site&route=dados (slug + chave).
 * O orçamento volta pelo servidor: ?api=site&route=orcamento.
 */
define('PM_SITE_PAINEL_URL', '');       // ex.: https://painel.suaempresa.com.br/index.php
define('PM_SITE_SLUG', '');             // nome curto do site (slug, na tela do módulo)
define('PM_SITE_CHAVE_PUBLICA', '');    // chave pública do site (na tela do módulo/Painel)

$cfgLocal = [
    'painel_url' => PM_SITE_PAINEL_URL,
    'slug' => PM_SITE_SLUG,
    'chave_publica' => PM_SITE_CHAVE_PUBLICA,
];
foreach (['../application/cache/pm_mapos-site_site.json',
          '../application/cache/pm_mapos-site_painel.json'] as $arq) {
    $caminho = __DIR__ . '/' . $arq;
    if (!is_file($caminho)) continue;
    $json = json_decode((string)file_get_contents($caminho), true);
    if (!is_array($json)) continue;
    foreach (['painel_url', 'url', 'painelUrl'] as $k) {
        if (!empty($json[$k])) { $cfgLocal['painel_url'] = (string)$json[$k]; break; }
    }
    if (!empty($json['slug'])) $cfgLocal['slug'] = (string)$json['slug'];
    if (!empty($json['site_slug'])) $cfgLocal['slug'] = (string)$json['site_slug'];
    foreach (['chave_publica', 'site_chave_publica', 'chavePublica'] as $k) {
        if (!empty($json[$k])) { $cfgLocal['chave_publica'] = (string)$json[$k]; break; }
    }
}
// Slug também pode vir na URL: /site/?slug=minha-loja ou /site/minha-loja
if (!empty($_GET['slug'])) $cfgLocal['slug'] = preg_replace('/[^a-z0-9-]/', '', strtolower((string)$_GET['slug']));

function pmSiteChamar(array $cfg, string $route, ?array $corpo = null): ?array
{
    if ($cfg['painel_url'] === '') return null;
    $sep = strpos($cfg['painel_url'], '?') === false ? '?' : '&';
    $url = $cfg['painel_url'] . $sep . 'api=site&route=' . urlencode($route)
        . '&slug=' . urlencode($cfg['slug'])
        . '&chave=' . urlencode($cfg['chave_publica']);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
    ]);
    if ($corpo !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corpo, JSON_UNESCAPED_UNICODE));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept: application/json', 'Content-Type: application/json']);
    }
    $resp = curl_exec($ch);
    $json = $resp !== false ? json_decode((string)$resp, true) : null;
    return is_array($json) ? $json : null;
}

/* -------- Recebe o orçamento e repassa ao Painel -------- */
if (($_GET['acao'] ?? '') === 'orcamento') {
    header('Content-Type: application/json; charset=utf-8');
    // Honeypot: campo escondido que só robô preenche. Finge que deu certo.
    if (!empty($_POST['website_hp'])) {
        echo json_encode(['ok' => true]);
        exit;
    }
    $nome = trim((string)($_POST['nome'] ?? ''));
    $contato = trim((string)($_POST['contato'] ?? ''));
    if ($nome === '' || $contato === '') {
        echo json_encode(['ok' => false, 'error' => 'Preencha seu nome e um WhatsApp ou e-mail.']);
        exit;
    }
    $r = pmSiteChamar($cfgLocal, 'orcamento', [
        'slug' => $cfgLocal['slug'],
        'chave' => $cfgLocal['chave_publica'],
        'nome' => $nome,
        'contato' => $contato,
        'assunto' => trim((string)($_POST['assunto'] ?? '')),
        'mensagem' => trim((string)($_POST['mensagem'] ?? '')),
    ]);
    if ($r === null || empty($r['ok'])) {
        echo json_encode(['ok' => false, 'error' => (string)($r['error'] ?? 'Não deu para enviar agora. Chame no WhatsApp.')]);
        exit;
    }
    echo json_encode(['ok' => true,
        'protocolo' => (int)($r['data']['protocolo'] ?? 0)]);
    exit;
}

/* -------- Busca os dados e monta a página -------- */
$resposta = pmSiteChamar($cfgLocal, 'dados');
$dados = (is_array($resposta) && !empty($resposta['ok']) && is_array($resposta['data'] ?? null))
    ? $resposta['data'] : (is_array($resposta) ? $resposta : []);
$site = is_array($dados['config'] ?? null) ? $dados['config'] : $dados;
$publicado = !isset($site['publicado']) || !empty($site['publicado']);

$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$txt = function (...$valores) {
    foreach ($valores as $v) {
        if ($v !== null && trim((string)$v) !== '') return (string)$v;
    }
    return '';
};
$lista = fn($v) => is_array($v) ? $v : [];
$cor = function ($v, $padrao) {
    return preg_match('/^#[0-9a-fA-F]{3,8}$/', (string)$v) ? (string)$v : $padrao;
};
$nome = $txt($site['nome_empresa'] ?? null, $site['nome'] ?? null, 'Nossa empresa');
$primaria = $cor($site['cor_primaria'] ?? '', '#0b2a5b');
$destaque = $cor($site['cor_destaque'] ?? '', '#d4a017');
$zap = preg_replace('/\D/', '', $txt($site['whatsapp'] ?? null, $site['telefone'] ?? null));
$zapLink = $zap !== '' ? 'https://wa.me/' . (strlen($zap) <= 11 ? '55' . $zap : $zap)
    . '?text=' . rawurlencode('Olá! Vim pelo site e queria um orçamento.') : '';
$servicos = $lista($site['servicos'] ?? null);
$destaques = $lista($site['destaques'] ?? null);
$galeria = array_values(array_filter($lista($site['galeria'] ?? null),
    fn($g) => is_array($g) && $txt($g['imagem'] ?? null, $g['imagem_url'] ?? null) !== ''));
$depoimentos = array_values(array_filter($lista($site['depoimentos'] ?? null),
    fn($d) => is_array($d) && $txt($d['nome'] ?? null) !== '' && $txt($d['texto'] ?? null) !== ''));
$capa = '';
foreach ($galeria as $g) {
    if (!empty($g['destaque'])) { $capa = $txt($g['imagem'] ?? null, $g['imagem_url'] ?? null); break; }
}
if ($capa === '' && $galeria) $capa = $txt($galeria[0]['imagem'] ?? null, $galeria[0]['imagem_url'] ?? null);
/* Imagem padrão gerada do tipo de empresa: cópia local em img/
 * (viaja com a pasta site/) ou, sem ela, a URL que o Painel manda
 * em imagens_padrao. Foto própria sempre vence. */
$padraoArquivo = [
    'assistencia_celulares' => 'img/padrao-celulares.jpg',
    'tecnico_refrigeracao' => 'img/padrao-refrigeracao.jpg',
    'mecanico' => 'img/padrao-mecanico.jpg',
    'atelie_costura_personalizacao' => 'img/padrao-atelie.jpg',
][$txt($site['tipo_empresa'] ?? null)] ?? '';
$padraoHero = ($padraoArquivo !== '' && is_file(__DIR__ . '/' . $padraoArquivo))
    ? $padraoArquivo
    : $txt($site['imagens_padrao']['hero'] ?? null);
$heroImagem = $txt($site['hero_imagem_url'] ?? null, $capa);
if ($heroImagem === '' && $carrosselPadrao = array_filter($lista($site['carrossel'] ?? null),
        fn($c) => is_array($c) && $txt($c['imagem'] ?? null, $c['imagem_url'] ?? null) !== '')) {
    $primeiroSlide = reset($carrosselPadrao);
    $heroImagem = $txt($primeiroSlide['imagem'] ?? null, $primeiroSlide['imagem_url'] ?? null);
}
$heroPadrao = $heroImagem === '' && $padraoHero !== '';
if ($heroPadrao) $heroImagem = $padraoHero;
/* Galeria padrão (recortes da mesma foto) só sem galeria própria. */
$galeriaExibida = $galeria;
if (!$galeriaExibida && $padraoHero !== '') {
    foreach ([['15% 50%', '4/3'], ['50% 50%', '3/4'], ['85% 50%', '16/10']] as $recorte) {
        $galeriaExibida[] = ['imagem' => $padraoHero, 'legenda' => '',
            'destaque' => false, 'padrao' => true,
            'foco' => $recorte[0], 'aspecto' => $recorte[1]];
    }
}
$carrossel = array_values(array_filter($lista($site['carrossel'] ?? null),
    fn($s) => is_array($s) && $txt($s['imagem'] ?? null, $s['imagem_url'] ?? null) !== ''));
if (!$carrossel && $galeria) {
    foreach (array_slice($galeria, 0, 5) as $g) {
        $carrossel[] = ['titulo' => $txt($g['legenda'] ?? null), 'texto' => '',
            'imagem' => $txt($g['imagem'] ?? null, $g['imagem_url'] ?? null), 'link' => ''];
    }
}
// Só campanha ativa p/ o site entra; sem nenhuma, a área nem aparece.
$campanhas = array_values(array_filter(
    $lista($dados['campanhas'] ?? $site['campanhas'] ?? null),
    fn($c) => is_array($c) && $txt($c['titulo'] ?? null, $c['nome'] ?? null, $c['imagem_url'] ?? null, $c['imagem'] ?? null) !== ''
));
$areaCliente = $txt($site['area_cliente_url'] ?? null);
$itensSite = array_values(array_filter(
    $lista($site['itens_site'] ?? $dados['itens_site'] ?? null),
    fn($i) => is_array($i) && (!isset($i['ativo']) || !empty($i['ativo']))
        && $txt($i['titulo'] ?? null, $i['nome'] ?? null) !== ''
));
usort($itensSite, fn($a, $b) => ((int)($a['ordem'] ?? 0)) <=> ((int)($b['ordem'] ?? 0)));
$enderecoCompleto = trim(implode(', ', array_filter([
    $txt($site['endereco'] ?? null),
    trim($txt($site['cidade'] ?? null)
        . ($txt($site['uf'] ?? null) !== '' ? '/' . $site['uf'] : '')),
])));
$mapaQuery = $txt($site['mapa_endereco'] ?? null, $site['mapa_query'] ?? null, $enderecoCompleto);
$mapaEmbed = $mapaQuery !== ''
    ? 'https://www.google.com/maps?q=' . urlencode($mapaQuery) . '&output=embed' : '';
$iconeTipo = [
    'assistencia_celulares' => '📱', 'tecnico_refrigeracao' => '❄️',
    'mecanico' => '🔧', 'atelie_costura_personalizacao' => '✂️',
][$txt($site['tipo_empresa'] ?? null)] ?? '★';
/* Layout editado no módulo: ordem, liga/desliga, título e fundo. */
$layoutPadrao = ['hero', 'carrossel', 'servicos', 'destaques', 'itens',
    'galeria', 'campanhas', 'depoimentos', 'sobre', 'faq', 'orcamento', 'mapa', 'contato'];
$layout = [];
$vistos = [];
foreach ($lista($site['layout'] ?? null) as $sec) {
    if (!is_array($sec) || !in_array($sec['id'] ?? '', $layoutPadrao, true)
        || isset($vistos[$sec['id']])) continue;
    $vistos[$sec['id']] = true;
    $layout[] = $sec;
}
foreach ($layoutPadrao as $id) {
    if (isset($vistos[$id])) continue;
    if ($id === 'faq') {
        // Seção nova em layout antigo entra antes do orçamento.
        $pos = null;
        foreach ($layout as $i => $sec) {
            if ($sec['id'] === 'orcamento') { $pos = $i; break; }
        }
        if ($pos !== null) {
            array_splice($layout, $pos, 0, [['id' => $id, 'ativo' => true]]);
            continue;
        }
    }
    $layout[] = ['id' => $id, 'ativo' => true];
}
$temConteudo = [
    'hero' => true, 'carrossel' => (bool)$carrossel,
    'servicos' => (bool)$servicos, 'destaques' => (bool)$destaques,
    'itens' => (bool)$itensSite, 'galeria' => (bool)$galeriaExibida,
    'campanhas' => (bool)$campanhas, 'depoimentos' => (bool)$depoimentos,
    'sobre' => $txt($site['sobre'] ?? null) !== '',
    'faq' => !empty($site['faq']), 'orcamento' => true,
    'mapa' => $mapaEmbed !== '', 'contato' => true,
];
$titulos = ['servicos' => 'O que a gente faz', 'destaques' => 'Destaques',
    'itens' => 'Produtos e serviços', 'galeria' => 'Nosso trabalho',
    'campanhas' => 'Promoções', 'depoimentos' => 'Quem já foi atendido',
    'sobre' => 'Sobre nós', 'faq' => 'Perguntas frequentes',
    'orcamento' => 'Orçamento sem compromisso',
    'mapa' => 'Como chegar', 'contato' => 'Contato'];
$css = is_file(__DIR__ . '/../assets/css/pm_site_publico.css')
    ? (string)file_get_contents(__DIR__ . '/../assets/css/pm_site_publico.css') : '';
$js = is_file(__DIR__ . '/../assets/js/pm_site_publico.js')
    ? (string)file_get_contents(__DIR__ . '/../assets/js/pm_site_publico.js') : '';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title><?= $h($nome) ?><?= $txt($site['slogan'] ?? null) !== '' ? ' — ' . $h($site['slogan']) : '' ?></title>
<meta name="description" content="<?= $h($txt($site['seo_descricao'] ?? null, $site['hero_texto'] ?? null, $site['slogan'] ?? null, $nome)) ?>" />
<?php if ($heroImagem !== ''): ?><meta property="og:image" content="<?= $h($heroImagem) ?>" />
<meta name="twitter:card" content="summary_large_image" />
<meta name="twitter:image" content="<?= $h($heroImagem) ?>" /><?php endif; ?>
<meta property="og:locale" content="pt_BR" />
<?php if ($txt($site['logo_url'] ?? null) !== ''): ?><link rel="icon" href="<?= $h($site['logo_url']) ?>" /><?php endif; ?>
<style>:root{--site-primaria:<?= $h($primaria) ?>;--site-destaque:<?= $h($destaque) ?>}<?= $css ?></style>
</head>
<body>
<a class="site-pular" href="#inicio">Pular para o conteúdo</a>
<?php if (!$publicado || $resposta === null): ?>
  <div class="site-vazio">
    <h1><?= $h($nome) ?></h1>
    <p>Nosso site está sendo preparado. Volte em breve<?= $zapLink !== '' ? ' ou chame no WhatsApp' : '' ?>.</p>
    <?php if ($zapLink !== ''): ?><p><a class="site-btn site-btn-zap" href="<?= $h($zapLink) ?>">Chamar no WhatsApp</a></p><?php endif; ?>
  </div>
<?php else: ?>
<header class="site-topo">
  <div class="site-topo-in">
    <?php if ($txt($site['logo_url'] ?? null) !== ''): ?><img class="site-logo" src="<?= $h($site['logo_url']) ?>" alt="<?= $h($nome) ?>" /><?php endif; ?>
    <span class="site-nome"><?= $h($nome) ?>
      <?php if ($txt($site['slogan'] ?? null) !== ''): ?><span class="site-slogan"><?= $h($site['slogan']) ?></span><?php endif; ?>
      <?php if (isset($site['aberto_agora']) && $site['aberto_agora'] !== null): ?><span class="site-aberto<?= $site['aberto_agora'] ? '' : ' fechado' ?>"><i></i><?= $site['aberto_agora'] ? 'Aberto agora' : 'Fechado agora' ?></span><?php endif; ?>
    </span>
    <nav class="site-menu" aria-label="Seções do site">
      <?php foreach ($layout as $sec): ?>
        <?php if (empty($sec['ativo']) || empty($temConteudo[$sec['id']])
            || !isset($titulos[$sec['id']])) continue; ?>
        <a href="#<?= $h($sec['id']) ?>"><?= $h($titulos[$sec['id']]) ?></a>
      <?php endforeach; ?>
      <?php if ($areaCliente !== ''): ?><a class="site-btn-area" href="<?= $h($areaCliente) ?>">Área do cliente</a><?php endif; ?>
    </nav>
  </div>
</header>

<main id="inicio">
<?php foreach ($layout as $sec): ?>
<?php if (empty($sec['ativo']) || empty($temConteudo[$sec['id']])) continue; ?>
<?php $tituloSec = $txt($sec['titulo'] ?? null, $titulos[$sec['id']] ?? '');
      $subSec = $txt($sec['subtitulo'] ?? null);
      $fundoSec = in_array($sec['fundo'] ?? '', ['claro', 'escuro', 'destaque'], true)
          ? ' fundo-' . $sec['fundo'] : '';
      $estiloSec = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($sec['cor_fundo'] ?? ''))
          ? ' style="background:' . $h($sec['cor_fundo']) . '"' : ''; ?>

<?php if ($sec['id'] === 'hero'): ?>
<section class="site-hero">
  <div class="site-hero-in">
    <div>
      <span class="site-selo">Orçamento <b>sem compromisso</b></span>
      <h1><?= $h($txt($site['hero_titulo'] ?? null, $site['slogan'] ?? null, $nome)) ?></h1>
      <?php if ($txt($site['hero_texto'] ?? null, $site['slogan'] ?? null) !== ''): ?>
        <p><?= $h($txt($site['hero_texto'] ?? null, $site['slogan'] ?? null)) ?></p>
      <?php endif; ?>
      <div class="site-hero-acoes">
        <a class="site-btn" href="#orcamento">Pedir orçamento</a>
        <?php if ($zapLink !== ''): ?><a class="site-btn site-btn-zap" href="<?= $h($zapLink) ?>" target="_blank" rel="noopener">Chamar no WhatsApp</a><?php endif; ?>
      </div>
      <ul class="site-garantias">
        <li>✓ Garantia do serviço</li><li>✓ Atendimento rápido</li><li>✓ Preço combinado antes</li>
      </ul>
    </div>
    <div class="site-hero-visual">
      <?php if ($heroImagem !== ''): ?>
        <img class="site-hero-img<?= $heroPadrao ? ' foto-padrao' : '' ?>" src="<?= $h($heroImagem) ?>" alt="<?= $h($nome) ?>" fetchpriority="high" decoding="async" />
      <?php else: ?>
        <div class="site-hero-arte"><span><?= $h($iconeTipo) ?></span></div>
      <?php endif; ?>
      <?php if ($txt($site['hero_preco_texto'] ?? null) !== ''): ?>
        <div class="site-flutuante preco"><small>Chamada especial</small><b><?= $h($site['hero_preco_texto']) ?></b></div>
      <?php endif; ?>
      <div class="site-flutuante selo">★<div>Atendimento de confiança<small>cliente acompanha tudo</small></div></div>
    </div>
  </div>
</section>
<?php if ($areaCliente !== ''): ?>
<div class="site-area-card"><div class="in">
  <div><h2>Já é cliente?</h2><p>Acompanhe seus dados, pedidos e serviços na área do cliente.</p></div>
  <a class="site-btn" href="<?= $h($areaCliente) ?>">Acompanhar meus dados</a>
</div></div>
<?php endif; ?>

<?php elseif ($sec['id'] === 'carrossel'): ?>
<section class="site-secao site-revelar<?= $fundoSec ?>"<?= $estiloSec ?>>
  <?php if ($tituloSec !== ''): ?><h2><?= $h($tituloSec) ?></h2><?php endif; ?>
  <div class="site-carrossel">
    <?php foreach ($carrossel as $slide): ?>
      <div class="site-slide">
        <img src="<?= $h($txt($slide['imagem'] ?? null, $slide['imagem_url'] ?? null)) ?>" alt="<?= $h($slide['titulo'] ?? '') ?>" loading="lazy" />
        <?php if ($txt($slide['titulo'] ?? null, $slide['texto'] ?? null) !== ''): ?>
          <div class="site-slide-texto"><h3><?= $h($slide['titulo'] ?? '') ?></h3><p><?= $h($slide['texto'] ?? '') ?></p></div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<?php elseif ($sec['id'] === 'servicos'): ?>
<section class="site-secao site-revelar<?= $fundoSec ?>" id="servicos"<?= $estiloSec ?>>
  <p class="site-eyebrow">Serviços</p><h2><?= $h($tituloSec) ?></h2>
  <?php if ($subSec !== ''): ?><p class="site-sub"><?= $h($subSec) ?></p><?php endif; ?>
  <div class="site-grade">
    <?php foreach ($servicos as $s): if (!is_array($s)) continue; ?>
      <div class="site-card">
        <span class="site-icone"><?= $h($txt($s['icone'] ?? null, '✓')) ?></span>
        <h3><?= $h($s['titulo'] ?? '') ?></h3><p><?= $h($s['texto'] ?? '') ?></p>
        <p class="site-card-acao"><a class="site-btn" href="#orcamento">Pedir orçamento</a></p>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<?php elseif ($sec['id'] === 'destaques' || $sec['id'] === 'itens' || $sec['id'] === 'campanhas'): ?>
<?php $listaSec = $sec['id'] === 'destaques' ? $destaques
    : ($sec['id'] === 'itens' ? $itensSite : $campanhas); ?>
<section class="site-secao site-revelar<?= $fundoSec ?>" id="<?= $h($sec['id']) ?>"<?= $estiloSec ?>>
  <h2><?= $h($tituloSec) ?></h2>
  <?php if ($subSec !== ''): ?><p class="site-sub"><?= $h($subSec) ?></p><?php endif; ?>
  <div class="site-grade">
    <?php foreach ($listaSec as $iSec => $item): if (!is_array($item)) continue; ?>
      <div class="site-card">
        <?php if ($txt($item['imagem'] ?? null, $item['imagem_url'] ?? null) !== ''): ?>
          <img src="<?= $h($txt($item['imagem'] ?? null, $item['imagem_url'] ?? null)) ?>" alt="<?= $h($txt($item['titulo'] ?? null, $item['nome'] ?? null)) ?>" loading="lazy" />
        <?php elseif ($sec['id'] === 'destaques' && $padraoHero !== ''): ?>
          <img class="foto-padrao" style="object-position:<?= $h(['15% 50%', '50% 50%', '85% 50%'][$iSec % 3]) ?>" src="<?= $h($padraoHero) ?>" alt="<?= $h($txt($item['titulo'] ?? null, $item['nome'] ?? null)) ?>" loading="lazy" />
        <?php endif; ?>
        <h3><?= $h($txt($item['titulo'] ?? null, $item['nome'] ?? null)) ?></h3>
        <p><?= $h($txt($item['descricao'] ?? null, $item['texto'] ?? null)) ?></p>
        <?php if (isset($item['estoque']) && $item['estoque'] !== null && (int)$item['estoque'] <= 0): ?>
          <span class="site-estoque-selo">Sob encomenda</span>
        <?php endif; ?>
        <?php if ($txt($item['preco_formatado'] ?? null) !== ''): ?>
          <p class="site-card-preco"><?= $h($item['preco_formatado']) ?></p>
        <?php elseif ($txt($item['preco'] ?? null) !== ''): ?>
          <p class="site-card-preco"><?= $h($item['preco']) ?></p>
        <?php endif; ?>
        <p class="site-card-acao"><a class="site-btn" href="<?= $h($txt($item['link'] ?? null, '#orcamento')) ?>">Quero esse</a></p>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<?php elseif ($sec['id'] === 'galeria'): ?>
<section class="site-secao site-revelar<?= $fundoSec ?>" id="galeria"<?= $estiloSec ?>>
  <p class="site-eyebrow">Galeria</p><h2><?= $h($tituloSec) ?></h2>
  <?php if ($subSec !== ''): ?><p class="site-sub"><?= $h($subSec) ?></p><?php endif; ?>
  <div class="site-galeria" id="site-galeria">
    <?php foreach ($galeriaExibida as $i => $g): ?>
      <figure data-foto="<?= (int)$i ?>"<?= !empty($g['padrao']) ? ' class="foto-padrao-fig" style="aspect-ratio:' . $h($g['aspecto'] ?? '4/3') . '"' : '' ?>>
        <?php if (!empty($g['destaque'])): ?><span class="site-capa-selo">DESTAQUE</span><?php endif; ?>
        <img<?= !empty($g['padrao']) ? ' class="foto-padrao" style="object-position:' . $h($g['foco'] ?? '50% 50%') . '"' : '' ?> src="<?= $h($txt($g['imagem'] ?? null, $g['imagem_url'] ?? null)) ?>" alt="<?= $h($txt($g['legenda'] ?? null, $nome)) ?>" loading="lazy" decoding="async" />
        <?php if ($txt($g['legenda'] ?? null) !== ''): ?><figcaption><?= $h($g['legenda']) ?></figcaption><?php endif; ?>
      </figure>
    <?php endforeach; ?>
  </div>
</section>

<?php elseif ($sec['id'] === 'depoimentos'): ?>
<section class="site-secao site-revelar<?= $fundoSec ?>" id="depoimentos"<?= $estiloSec ?>>
  <p class="site-eyebrow">Depoimentos</p><h2><?= $h($tituloSec) ?></h2>
  <?php if ($subSec !== ''): ?><p class="site-sub"><?= $h($subSec) ?></p><?php endif; ?>
  <div class="site-grade">
    <?php foreach ($depoimentos as $d): ?>
      <div class="site-card site-depoimento">
        <div class="site-estrelas"><?= str_repeat('★', max(1, min(5, (int)($d['nota'] ?? 5)))) ?></div>
        <p>“<?= $h($d['texto']) ?>”</p>
        <div class="site-quem"><span class="site-avatar"><?= $h(mb_strtoupper(mb_substr(trim((string)$d['nome']), 0, 1))) ?></span>
        <div><b><?= $h($d['nome']) ?></b><?php if ($txt($d['detalhe'] ?? null) !== ''): ?><small><?= $h($d['detalhe']) ?></small><?php endif; ?></div></div>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<?php elseif ($sec['id'] === 'sobre'): ?>
<section class="site-secao site-revelar<?= $fundoSec ?>" id="sobre"<?= $estiloSec ?>>
  <div class="site-sobre">
    <div>
      <p class="site-eyebrow">Sobre</p><h2><?= $h($tituloSec) ?></h2>
      <p class="site-sobre-texto"><?= $h($site['sobre']) ?></p>
      <ul class="site-garantias escuro">
        <li>✓ Orçamento antes de começar</li>
        <li>✓ Acompanhamento pelo WhatsApp</li>
        <?php if ($txt($site['horario'] ?? null) !== ''): ?><li>✓ <?= $h($site['horario']) ?></li><?php endif; ?>
        <?php if ($txt($site['garantia_texto'] ?? null) !== ''): ?><li>✓ <?= $h($site['garantia_texto']) ?></li><?php endif; ?>
        <?php if ($txt($site['area_atendimento'] ?? null) !== ''): ?><li>✓ Atendemos: <?= $h($site['area_atendimento']) ?></li><?php endif; ?>
      </ul>
    </div>
    <?php if ($capa !== '' && $capa !== $heroImagem): ?>
      <img class="site-sobre-foto" src="<?= $h($capa) ?>" alt="<?= $h($nome) ?>" loading="lazy" />
    <?php elseif (count($galeria) > 1): ?>
      <img class="site-sobre-foto" src="<?= $h($txt($galeria[1]['imagem'] ?? null, $galeria[1]['imagem_url'] ?? null)) ?>" alt="<?= $h($nome) ?>" loading="lazy" />
    <?php elseif ($padraoHero !== ''): ?>
      <img class="site-sobre-foto foto-padrao" style="object-position:82% 50%" src="<?= $h($padraoHero) ?>" alt="<?= $h($nome) ?>" loading="lazy" />
    <?php else: ?>
      <div class="site-hero-arte"><span><?= $h($iconeTipo) ?></span></div>
    <?php endif; ?>
  </div>
</section>

<?php elseif ($sec['id'] === 'faq'): ?>
<section class="site-secao site-revelar<?= $fundoSec ?>" id="faq"<?= $estiloSec ?>>
  <p class="site-eyebrow">Dúvidas</p><h2><?= $h($tituloSec) ?></h2>
  <?php if ($subSec !== ''): ?><p class="site-sub"><?= $h($subSec) ?></p><?php endif; ?>
  <div class="site-faq">
    <?php foreach ($lista($site['faq'] ?? null) as $f): if (!is_array($f)) continue; ?>
      <details><summary><?= $h($f['pergunta'] ?? '') ?></summary><p><?= $h($f['resposta'] ?? '') ?></p></details>
    <?php endforeach; ?>
  </div>
</section>

<?php elseif ($sec['id'] === 'orcamento'): ?>
<section class="site-orcamento site-revelar" id="orcamento">
  <div class="site-orcamento-in">
    <div>
      <p class="site-eyebrow">Orçamento</p>
      <h2><?= $h($tituloSec) ?></h2>
      <p><?= $h($subSec !== '' ? $subSec : 'Conte o que você precisa. A gente responde rápido, sem custo e sem compromisso.') ?></p>
      <ul class="site-garantias">
        <li>✓ Sem compromisso</li><li>✓ Resposta no WhatsApp</li><li>✓ Preço combinado antes</li>
      </ul>
      <?php if (!empty($site['formas_pagamento'])): ?>
        <div class="site-chips" aria-label="Formas de pagamento">
          <?php foreach ($lista($site['formas_pagamento']) as $forma): ?><span><?= $h($forma) ?></span><?php endforeach; ?>
        </div>
      <?php endif; ?>
      <?php if ($zapLink !== ''): ?>
        <p style="margin-top:20px"><a class="site-btn site-btn-zap" href="<?= $h($zapLink) ?>" target="_blank" rel="noopener">Prefiro chamar no WhatsApp</a></p>
      <?php endif; ?>
    </div>
    <form class="site-form" id="site-form-orcamento" method="post" action="?acao=orcamento">
      <div><label for="site-nome">Seu nome</label>
        <input id="site-nome" name="nome" type="text" required maxlength="120" autocomplete="name" /></div>
      <div><label for="site-contato">WhatsApp ou e-mail</label>
        <input id="site-contato" name="contato" type="text" required maxlength="120" autocomplete="tel" /></div>
      <div><label for="site-assunto">O que você procura?</label>
        <input id="site-assunto" name="assunto" type="text" maxlength="160" placeholder="Ex.: troca de tela do meu celular" /></div>
      <div><label for="site-mensagem">Mensagem</label>
        <textarea id="site-mensagem" name="mensagem" maxlength="2000"></textarea></div>
      <div class="site-hp" aria-hidden="true"><label>Não preencha
        <input name="website_hp" type="text" tabindex="-1" autocomplete="off" /></label></div>
      <button class="site-btn" type="submit">Pedir orçamento</button>
      <p class="site-form-msg" id="site-form-msg" role="status"></p>
    </form>
  </div>
</section>

<?php elseif ($sec['id'] === 'mapa'): ?>
<section class="site-secao site-revelar<?= $fundoSec ?>" id="mapa"<?= $estiloSec ?>>
  <p class="site-eyebrow">Localização</p><h2><?= $h($tituloSec) ?></h2>
  <p class="site-sub"><?= $h($enderecoCompleto) ?></p>
  <iframe class="site-mapa" src="<?= $h($mapaEmbed) ?>" loading="lazy" title="Mapa — <?= $h($nome) ?>"></iframe>
</section>

<?php elseif ($sec['id'] === 'contato'): ?>
<section class="site-secao site-revelar<?= $fundoSec ?>" id="contato"<?= $estiloSec ?>>
  <p class="site-eyebrow">Contato</p><h2><?= $h($tituloSec) ?></h2>
  <?php if ($subSec !== ''): ?><p class="site-sub"><?= $h($subSec) ?></p><?php endif; ?>
  <div class="site-contato-grade">
    <?php if ($zapLink !== ''): ?><div class="site-contato-item"><b>WhatsApp</b><a href="<?= $h($zapLink) ?>" target="_blank" rel="noopener"><?= $h($txt($site['whatsapp'] ?? null, $site['telefone'] ?? null)) ?></a></div><?php endif; ?>
    <?php if ($txt($site['telefone'] ?? null) !== ''): ?><div class="site-contato-item"><b>Telefone</b><span><?= $h($site['telefone']) ?></span></div><?php endif; ?>
    <?php if ($txt($site['email'] ?? null) !== ''): ?><div class="site-contato-item"><b>E-mail</b><a href="mailto:<?= $h($site['email']) ?>"><?= $h($site['email']) ?></a></div><?php endif; ?>
    <?php if ($enderecoCompleto !== ''): ?><div class="site-contato-item"><b>Endereço</b><span><?= $h($enderecoCompleto) ?></span></div><?php endif; ?>
    <?php if ($txt($site['horario'] ?? null) !== ''): ?><div class="site-contato-item"><b>Horário</b><span><?= $h($site['horario']) ?></span></div><?php endif; ?>
    <?php if ($areaCliente !== ''): ?><div class="site-contato-item"><b>Área do cliente</b><a href="<?= $h($areaCliente) ?>">Acompanhar meus dados</a></div><?php endif; ?>
    <?php if ($txt($site['area_atendimento'] ?? null) !== ''): ?><div class="site-contato-item"><b>Área de atendimento</b><span><?= $h($site['area_atendimento']) ?></span></div><?php endif; ?>
    <?php if (!empty($site['formas_pagamento'])): ?><div class="site-contato-item"><b>Formas de pagamento</b><span><?= $h(implode(' · ', $lista($site['formas_pagamento']))) ?></span></div><?php endif; ?>
  </div>
</section>
<?php endif; ?>
<?php endforeach; ?>
</main>

<footer class="site-rodape">
  <div class="site-rodape-in">
    <div><strong><?= $h($nome) ?></strong><span><?= $h($site['slogan'] ?? '') ?></span></div>
    <div><span><?= $h($enderecoCompleto) ?></span><span><?= $h($site['telefone'] ?? '') ?></span></div>
    <div><span><?= $h($site['horario'] ?? '') ?></span>
      <?php if ($areaCliente !== ''): ?><a href="<?= $h($areaCliente) ?>">Área do cliente</a><?php endif; ?></div>
  </div>
  <div class="site-credito"><span>© <?= date('Y') ?> <?= $h($nome) ?></span><?php if ($txt($site['privacidade_url'] ?? null) !== ''): ?><span><a href="<?= $h($site['privacidade_url']) ?>">Política de privacidade</a></span><?php endif; ?><span>Site via Painel Master</span></div>
</footer>
<?php if ($zapLink !== ''): ?>
  <a class="site-zap-flutuante" href="<?= $h($zapLink) ?>" target="_blank" rel="noopener">WhatsApp</a>
<?php endif; ?>
<div class="site-lightbox" id="site-lightbox" role="dialog" aria-label="Foto ampliada">
  <button type="button" class="fechar" aria-label="Fechar">×</button>
  <button type="button" class="ant" aria-label="Foto anterior">‹</button>
  <figure><img alt="" /><figcaption></figcaption></figure>
  <button type="button" class="prox" aria-label="Próxima foto">›</button>
</div>
<?php endif; ?>
<script><?= $js ?></script>
</body>
</html>
