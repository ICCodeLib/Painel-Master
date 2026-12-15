<?php
/**
 * Rastreio público da entrega — Módulo Entregas e Delivery v1.0.2
 * Autor: Edgar Meireles · Licença: MIT
 *
 * Site simples do módulo, em /rastreio na raiz da base (padrão
 * /entregador e /tv): abre sem login pelo link com token que a loja
 * envia ao cliente. Mostra andamento e, a caminho, onde está o
 * entregador em tempo real (posição aproximada, sem dados pessoais:
 * sem endereço, valor, telefone, placa ou nome completo). Depois da
 * entrega, informa que finalizou e mostra o contato da loja com
 * botão de WhatsApp.
 *
 * Os dados vêm do Painel (rota pública entregas/rastreio, token
 * próprio): esta página consulta pelo servidor usando o endereço do
 * Painel gravado no deploy (application/cache/pm_mapos-entregas_painel.json,
 * só a URL — a chave do módulo nunca é lida nem exposta aqui).
 */
declare(strict_types=1);

$token = trim((string)($_GET['t'] ?? $_GET['token'] ?? ''));

function pmRastreioPainelUrl(): string
{
    $file = dirname(__DIR__) . '/application/cache/pm_mapos-entregas_painel.json';
    $cfg = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
    $url = is_array($cfg) ? rtrim(trim((string)($cfg['painel_url'] ?? '')), '/') : '';
    if ($url === '') return '';
    $host = strtolower((string)parse_url($url, PHP_URL_HOST));
    $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
    $local = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    // Só https (http só em localhost de teste): nunca consulta endereço estranho.
    return ($scheme === 'https' || ($scheme === 'http' && $local)) ? $url : '';
}

// Dados em JSON p/ a própria página atualizar sem recarregar.
if (isset($_GET['dados'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    $painel = pmRastreioPainelUrl();
    if ($painel === '' || $token === '') {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => ['message' => 'Link de rastreio inválido.']], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $url = $painel . '/index.php?api=modulos&route=entregas/rastreio&formato=json&t=' . rawurlencode($token);
    $ctx = stream_context_create(['http' => [
        'timeout' => 10, 'ignore_errors' => true,
        'header' => "Accept: application/json\r\nUser-Agent: PainelMaster-Rastreio/1.0\r\n",
    ]]);
    $resposta = @file_get_contents($url, false, $ctx);
    $status = 502;
    foreach ((array)($http_response_header ?? []) as $linha) {
        if (preg_match('#^HTTP/\S+\s+(\d+)#', (string)$linha, $m)) $status = (int)$m[1];
    }
    if ($resposta === false || $resposta === '') {
        http_response_code(502);
        echo json_encode(['ok' => false, 'error' => ['message' => 'Rastreio indisponível agora. Tente de novo em instantes.']], JSON_UNESCAPED_UNICODE);
        exit;
    }
    http_response_code($status >= 100 && $status < 600 ? $status : 502);
    echo $resposta;
    exit;
}

$nonce = bin2hex(random_bytes(12));
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; script-src 'nonce-{$nonce}'; style-src 'nonce-{$nonce}'; connect-src 'self'; frame-src https://www.openstreetmap.org; img-src data:; base-uri 'none'; form-action 'none'");
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Acompanhar entrega</title>
<style nonce="<?= $nonce ?>">
*{box-sizing:border-box}body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#f4f6f8;color:#17212b}
.topo{background:#14532d;color:#fff;padding:18px 16px}.topo .loja{font-size:13px;opacity:.85}.topo h1{margin:2px 0 0;font-size:22px}
main{max-width:720px;margin:0 auto;padding:16px}
.cartao{background:#fff;border:1px solid #dde3e8;border-radius:14px;padding:16px;margin-bottom:14px}
.andamento{font-size:20px;font-weight:700;margin:0 0 4px}.detalhe{color:#5b6b7a;margin:0}
.etapas{display:flex;gap:6px;margin:16px 0 4px}.etapa{flex:1;text-align:center;font-size:12px;color:#8a97a3}
.etapa i{display:block;height:6px;border-radius:3px;background:#dde3e8;margin-bottom:6px}
.etapa.feita{color:#14532d;font-weight:600}.etapa.feita i{background:#22c55e}
.mapa{width:100%;height:340px;border:0;border-radius:12px;background:#e8edf1}
.sem-mapa{padding:28px 16px;text-align:center;color:#5b6b7a;background:#eef2f5;border-radius:12px}
.linhas{display:grid;grid-template-columns:1fr 1fr;gap:10px 16px;margin-top:12px}
.linhas small{display:block;color:#8a97a3;font-size:12px}.linhas b{font-size:15px}
.finalizada{text-align:center;padding:8px 0}.finalizada .ok{font-size:44px;line-height:1;color:#16a34a}
.finalizada h2{margin:8px 0 4px;font-size:22px}
.contato p{margin:4px 0;color:#33424f}
.botao{display:block;text-align:center;background:#22c55e;color:#fff;font-weight:700;font-size:17px;
 padding:14px;border-radius:12px;text-decoration:none;margin-top:14px}
.botao:active{background:#16a34a}
.rodape{text-align:center;color:#8a97a3;font-size:12px;padding:6px 16px 24px}
.erro{text-align:center;padding:32px 16px}.erro h2{margin:0 0 6px}
@media(max-width:520px){.mapa{height:280px}.linhas{grid-template-columns:1fr 1fr}}
</style>
</head>
<body>
<header class="topo">
  <div class="loja" id="loja">Sua entrega</div>
  <h1>Acompanhar entrega</h1>
</header>
<main>
  <section class="cartao" id="cartao-status">
    <p class="andamento" id="andamento">Carregando…</p>
    <p class="detalhe" id="detalhe"></p>
    <div class="etapas" id="etapas">
      <div class="etapa" data-etapa="0"><i></i>Preparando</div>
      <div class="etapa" data-etapa="1"><i></i>Saiu para entrega</div>
      <div class="etapa" data-etapa="2"><i></i>Entregue</div>
    </div>
    <div class="linhas" id="linhas"></div>
  </section>

  <section class="cartao" id="cartao-mapa" hidden>
    <iframe class="mapa" id="mapa" title="Mapa: onde está o entregador" loading="lazy" hidden></iframe>
    <div class="sem-mapa" id="sem-mapa">Aguardando a posição do entregador…</div>
    <p class="detalhe" id="mapa-nota" style="margin-top:10px"></p>
  </section>

  <section class="cartao" id="cartao-final" hidden>
    <div class="finalizada">
      <div class="ok">✓</div>
      <h2>Entrega finalizada</h2>
      <p class="detalhe" id="final-quando"></p>
    </div>
    <div class="contato" id="contato"></div>
    <a class="botao" id="botao-whatsapp" href="#" target="_blank" rel="noopener" hidden>Falar com a loja no WhatsApp</a>
  </section>

  <section class="cartao erro" id="cartao-erro" hidden>
    <h2>Link não encontrado</h2>
    <p class="detalhe" id="erro-texto">Confira o link que a loja enviou ou peça um novo.</p>
  </section>
</main>
<footer class="rodape">Privacidade: posição aproximada do entregador, atualizada automaticamente.
  A localização dele só é enviada enquanto está online trabalhando; offline, nada é enviado.
  Nesta página não aparecem endereço, valor, telefone nem código de confirmação.
  Quem tiver este link vê o andamento da entrega — não repasse para estranhos.
  Dúvida sobre seus dados? Fale com a loja.</footer>

<script nonce="<?= $nonce ?>">
(function () {
  'use strict';
  var token = <?= json_encode($token, JSON_UNESCAPED_SLASHES) ?>;
  var ultimoMapa = null, timer = null, encerrado = false;
  function el(id) { return document.getElementById(id); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
    return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function dataHora(v) {
    if (!v) return '';
    var d = new Date(String(v).replace(' ', 'T'));
    return isNaN(d) ? '' : d.toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
  }
  function etapaAtual(status) {
    if (status === 'entregue') return 2;
    if (status === 'a_caminho' || status === 'nao_entregue') return 1;
    return 0;
  }
  function mostrarMapa(pos) {
    var lat = Number(pos.latitude), lon = Number(pos.longitude);
    if (!isFinite(lat) || !isFinite(lon)) return;
    // Só recarrega o mapa se andou de verdade (sem piscar a cada atualização).
    if (ultimoMapa && Math.abs(ultimoMapa[0] - lat) < 0.0005 && Math.abs(ultimoMapa[1] - lon) < 0.0005) return;
    ultimoMapa = [lat, lon];
    var d = 0.012;
    el('mapa').src = 'https://www.openstreetmap.org/export/embed.html?bbox='
      + (lon - d) + '%2C' + (lat - d) + '%2C' + (lon + d) + '%2C' + (lat + d)
      + '&layer=mapnik&marker=' + lat + '%2C' + lon;
    el('mapa').hidden = false;
    el('sem-mapa').hidden = true;
  }
  function render(r) {
    var loja = r.loja || {};
    if (loja.nome) el('loja').textContent = loja.nome;
    el('andamento').textContent = r.andamento || r.status_rotulo || 'Acompanhando sua entrega';
    el('detalhe').textContent = r.codigo ? 'Entrega ' + r.codigo : '';
    var etapa = etapaAtual(r.status);
    Array.prototype.forEach.call(document.querySelectorAll('.etapa'), function (e) {
      e.classList.toggle('feita', Number(e.dataset.etapa) <= etapa);
    });
    var linhas = [];
    if (r.entregador) linhas.push(['Entregador', r.entregador]);
    if (r.previsao) linhas.push(['Previsão', dataHora(r.previsao)]);
    if (r.distancia_restante_km != null) {
      linhas.push(['Distância', 'cerca de ' + Number(r.distancia_restante_km).toFixed(1).replace('.', ',') + ' km']);
    }
    if (r.posicao && r.posicao.idade_seg != null) {
      linhas.push(['Posição', r.posicao.idade_seg < 60 ? 'agora mesmo'
        : 'há ' + Math.round(r.posicao.idade_seg / 60) + ' min']);
    }
    el('linhas').innerHTML = linhas.map(function (l) {
      return '<div><small>' + esc(l[0]) + '</small><b>' + esc(l[1]) + '</b></div>';
    }).join('');

    var entregue = r.status === 'entregue';
    var cancelada = r.status === 'cancelada';
    encerrado = entregue || cancelada;
    el('cartao-mapa').hidden = encerrado;
    if (!encerrado) {
      if (r.posicao) {
        mostrarMapa(r.posicao);
        el('mapa-nota').textContent = r.posicao.sem_sinal
          ? 'Sem sinal agora: o marcador mostra a última localização do entregador.'
          : 'O marcador mostra onde o entregador está agora (posição aproximada).';
      } else {
        el('mapa').hidden = true;
        el('sem-mapa').hidden = false;
        el('sem-mapa').textContent = r.status === 'a_caminho'
          ? 'Aguardando a posição do entregador…'
          : 'O mapa aparece quando o entregador sair para a entrega.';
        el('mapa-nota').textContent = '';
      }
    }

    el('cartao-final').hidden = !entregue;
    if (entregue) {
      el('final-quando').textContent = r.entregue_em
        ? 'Entregue em ' + dataHora(r.entregue_em) + '. Obrigado pela preferência!'
        : 'Obrigado pela preferência!';
      var contato = [];
      if (loja.nome) contato.push('<p><b>' + esc(loja.nome) + '</b></p>');
      if (loja.endereco) contato.push('<p>' + esc(loja.endereco) + '</p>');
      if (loja.telefone) contato.push('<p>Telefone: ' + esc(loja.telefone) + '</p>');
      if (loja.email) contato.push('<p>E-mail: ' + esc(loja.email) + '</p>');
      el('contato').innerHTML = contato.join('');
      var wa = String(loja.whatsapp_link || '');
      if (/^https:\/\/wa\.me\/\d+/.test(wa)) {
        el('botao-whatsapp').href = wa;
        el('botao-whatsapp').hidden = false;
      } else {
        el('botao-whatsapp').hidden = true;
      }
    }
  }
  function erro(msg) {
    el('cartao-status').hidden = true;
    el('cartao-mapa').hidden = true;
    el('cartao-final').hidden = true;
    el('cartao-erro').hidden = false;
    if (msg) el('erro-texto').textContent = msg;
  }
  function buscar() {
    if (!token) { erro('Link de rastreio inválido. Peça um novo para a loja.'); return; }
    fetch('?dados=1&t=' + encodeURIComponent(token), { headers: { 'Accept': 'application/json' } })
      .then(function (resp) { return resp.json().then(function (j) { return { status: resp.status, j: j }; }); })
      .then(function (r) {
        var dados = r.j && r.j.data && r.j.data.rastreio;
        if (!dados) {
          if (r.status === 404) { erro('Link de rastreio inválido ou expirado. Peça um novo para a loja.'); encerrado = true; }
          return;
        }
        el('cartao-erro').hidden = true;
        el('cartao-status').hidden = false;
        render(dados);
      })
      .catch(function () { /* sem internet: mantém a última tela e tenta de novo */ })
      .then(function () {
        clearTimeout(timer);
        if (!encerrado) timer = setTimeout(buscar, document.hidden ? 60000 : 15000);
      });
  }
  document.addEventListener('visibilitychange', function () { if (!document.hidden && !encerrado) buscar(); });
  buscar();
})();
</script>
</body>
</html>
