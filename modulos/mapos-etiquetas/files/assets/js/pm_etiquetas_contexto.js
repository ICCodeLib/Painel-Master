'use strict';
/* Etiquetas v1.0.1 — impressão acionada dos contextos (ícone na linha
 * de produtos, 1 botão só-ícones de impressão automática dentro da
 * OS, ao lado dos botões nativos intactos), botão QR na barra de pesquisa do
 * sistema, leitor de QR em tela cheia e botões da página de impressão.
 * Sem tela/menu próprios: modelos, impressoras e "quando usar" ficam
 * em Extras → Configurações do Painel → Etiquetas.
 * - Botão QR (rodape, todas as telas): lê QR da OS (abre a visualização
 *   direto), do pedido e do lote do balanço (câmera quando o navegador
 *   permite, leitor de código ou digitar/colar; tela cheia libera a
 *   câmera). Resolução/validade pelo Painel (etiquetas/qr).
 * - Dentro da OS: botões nativos Imprimir/Cupom intactos + SOMENTE
 *   1 botão novo, sem texto, só com os ícones das impressões
 *   automáticas escolhidas na central (os_automatica_* + ordem);
 *   1 clique dispara todas, na ordem. Ícone/impressora de cada tipo
 *   vêm dos padrões do Gerenciador de Impressões. Nada escolhido =
 *   botão não aparece.
 * - Modal de etiqueta de produto na lista/campo de produtos: produto +
 *   quantidade + impressora selecionada (cadastradas ou lista da
 *   central; padrão = impressora do tipo). O navegador não troca a
 *   impressora física: a seleção define formato e o nome vai no topo
 *   da folha p/ conferir na janela de impressão.
 * POST ajax serializado com renovação de CSRF (guia itens 58/60).
 * Sem style=/JS inline. */
(function () {
  if (window.__pmEtiquetasContextoCarregado) return;
  window.__pmEtiquetasContextoCarregado = true;

  function esc(v) {
    return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function parseSeguro(t) { try { return JSON.parse(t); } catch (e) { return null; } }

  /* Ícones SVG (traço, currentColor) — botões só-ícone diferenciados. */
  var ICONES = {
    'printer': '<path d="M6 9V3h12v6"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
    'file-text': '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M9 13h6M9 17h6"/>',
    'receipt': '<path d="M5 2h14v20l-2-1.5L15 22l-2-1.5L11 22l-2-1.5L7 22l-2-1.5z"/><path d="M9 7h6M9 11h6"/>',
    'tag': '<path d="M12 2H2v10l9.3 9.3a1 1 0 0 0 1.4 0l8.6-8.6a1 1 0 0 0 0-1.4z"/><circle cx="7" cy="7" r="1.6"/>',
    'tags': '<path d="M9 3H3v6l8 8 6-6z"/><path d="M15 3h6v6l-3 3"/><circle cx="7.5" cy="7.5" r="1.4"/>',
    'barcode': '<path d="M4 5v14M8 5v14M11 5v9M15 5v14M18 5v9M21 5v14"/>',
    'qr-code': '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><path d="M14 14h3v3h-3zM21 14v.01M14 21v.01M18 18h3v3h-3z"/>',
    'package': '<path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3 8l9 5 9-5M12 13v8"/>',
    'wrench': '<path d="M14.7 6.3a4.5 4.5 0 0 0-6 6L3 18v3h3l5.7-5.7a4.5 4.5 0 0 0 6-6L14 13l-3-3z"/>'
  };
  function icone(nome) {
    return '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor"'
      + ' stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
      + (ICONES[nome] || ICONES.printer) + '</svg>';
  }

  /* POST serializado (CSRF regenera a cada POST): fila + renovação do
   * token em toda resposta + 1 repetição após 403 sem JSON. */
  function criarPostSerializado(estado) {
    var fila = Promise.resolve();
    function umaVez(url, payload) {
      var corpo = new URLSearchParams();
      corpo.set(estado.csrfName, estado.csrfHash);
      corpo.set('payload', JSON.stringify(payload));
      return fetch(url, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest',
          'Content-Type': 'application/x-www-form-urlencoded' },
        body: corpo.toString()
      }).then(function (r) {
        return r.text().then(function (texto) {
          var json = parseSeguro(texto);
          if (json && json.csrf_hash) estado.csrfHash = json.csrf_hash;
          return { status: r.status, json: json };
        });
      });
    }
    return function postJson(url, payload) {
      var tarefa = fila.then(function () {
        return umaVez(url, payload).then(function (res) {
          if (res.json) return res.json;
          if (res.status === 403 && estado.urlEstado) {
            return fetch(estado.urlEstado, { headers: { 'Accept': 'application/json' },
              credentials: 'same-origin' })
              .then(function (r) { return r.text(); })
              .then(function (texto) {
                var j = parseSeguro(texto);
                if (j && j.csrf_hash) estado.csrfHash = j.csrf_hash;
                return umaVez(url, payload).then(function (res2) {
                  if (res2.json) return res2.json;
                  throw new Error('Sessão/token recusado (HTTP ' + res2.status + '). Recarregue a página e tente de novo.');
                });
              });
          }
          throw new Error('Resposta inesperada do sistema (HTTP ' + res.status + '). Recarregue a página e tente de novo.');
        });
      });
      fila = tarefa.then(function () {}, function () {});
      return tarefa;
    };
  }

  /* Página de impressão standalone: imprimir/fechar. */
  var btnImprimir = document.getElementById('pm-etq-imprimir');
  if (btnImprimir) {
    btnImprimir.addEventListener('click', function () { window.print(); });
    var btnFechar = document.getElementById('pm-etq-fechar');
    if (btnFechar) btnFechar.addEventListener('click', function () { window.close(); });
    return;
  }

  /* ---- Leitor de QR em tela cheia (etiquetas/leitor_qr) ---- */
  var leitor = document.getElementById('pm-etiquetas-leitor');
  if (leitor) {
    var estadoLeitor = { csrfName: leitor.dataset.csrfName || '',
      csrfHash: leitor.dataset.csrfHash || '', urlEstado: leitor.dataset.urlEstado || '' };
    var postLeitor = criarPostSerializado(estadoLeitor);
    var campoLeitor = document.getElementById('pm-etq-leitor-conteudo');
    var erroLeitor = document.getElementById('pm-etq-leitor-erro');
    var videoLeitor = document.getElementById('pm-etq-leitor-video');
    var streamLeitor = null, timerLeitor = null;
    function erroQrLeitor(msg) {
      erroLeitor.textContent = msg || '';
      erroLeitor.hidden = !msg;
    }
    function pararCameraLeitor() {
      if (timerLeitor) { clearInterval(timerLeitor); timerLeitor = null; }
      if (streamLeitor) { streamLeitor.getTracks().forEach(function (t) { t.stop(); }); streamLeitor = null; }
      if (videoLeitor) { videoLeitor.hidden = true; videoLeitor.srcObject = null; }
    }
    function abrirQrLeitor(conteudo) {
      conteudo = String(conteudo || '').trim();
      if (!conteudo) { erroQrLeitor('Leia, digite ou cole o conteúdo do QR.'); return; }
      erroQrLeitor('');
      postLeitor(leitor.dataset.urlQr, { qr: conteudo }).then(function (json) {
        if (!json || !json.ok) throw new Error((json && json.error) || 'QR não reconhecido.');
        var rota = (json.data || {}).rota || '';
        if (!rota) throw new Error('QR sem destino conhecido nesta base.');
        pararCameraLeitor();
        window.location.href = (leitor.dataset.urlBase || '') + '/' + rota;
      }).catch(function (err) { erroQrLeitor(err.message); });
    }
    document.getElementById('pm-etq-leitor-abrir').addEventListener('click', function () {
      abrirQrLeitor(campoLeitor.value);
    });
    campoLeitor.addEventListener('keydown', function (ev) {
      if (ev.key === 'Enter') { ev.preventDefault(); abrirQrLeitor(campoLeitor.value); }
    });
    document.getElementById('pm-etq-leitor-camera').addEventListener('click', function () {
      if (streamLeitor) { pararCameraLeitor(); return; }
      if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || !window.BarcodeDetector) {
        erroQrLeitor('Câmera indisponível: use o leitor de código ou digite/cole.');
        return;
      }
      navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false })
        .then(function (stream) {
          streamLeitor = stream;
          videoLeitor.srcObject = stream;
          videoLeitor.hidden = false;
          videoLeitor.play();
          var detector = new BarcodeDetector({ formats: ['qr_code'] });
          timerLeitor = setInterval(function () {
            detector.detect(videoLeitor).then(function (codigos) {
              if (codigos && codigos.length && codigos[0].rawValue) {
                campoLeitor.value = codigos[0].rawValue;
                abrirQrLeitor(codigos[0].rawValue);
              }
            }).catch(function () {});
          }, 400);
        }).catch(function (err) {
          erroQrLeitor('Câmera bloqueada (' + (err && err.name ? err.name : 'erro')
            + '): permita a câmera ou digite/cole.');
        });
    });
    campoLeitor.focus();
    return;
  }

  var ctx = document.getElementById('pm-etiquetas-contexto');
  var qrBusca = document.getElementById('pm-etiquetas-qr-busca');
  if (!ctx && !qrBusca) return;
  var fonte = ctx || qrBusca;
  var estado = { csrfName: fonte.dataset.csrfName || '',
    csrfHash: fonte.dataset.csrfHash || '', urlEstado: fonte.dataset.urlEstado || '' };
  var postJson = criarPostSerializado(estado);

  fetch(fonte.dataset.urlConfig, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
    .then(function (r) { return r.text(); })
    .then(function (texto) {
      var json = parseSeguro(texto);
      if (!json || !json.ok) throw new Error((json && json.error) || 'Etiquetas indisponível.');
      if (json.csrf_hash) estado.csrfHash = json.csrf_hash;
      var dados = json.data || {};
      if (qrBusca) montarBotaoQrBusca(dados);
      if (ctx) montarContexto(dados);
    })
    .catch(function () {
      /* Sem permissão/configuração: tela nativa fica intacta. */
      if (ctx) ctx.hidden = true;
      if (qrBusca) qrBusca.hidden = true;
    });

  /* ---- Botão QR na barra de pesquisa do sistema ---- */
  function montarBotaoQrBusca(dados) {
    var config = dados.config || {};
    if (config.botoes_qr_busca === false) { qrBusca.hidden = true; return; }
    /* Topbar tem 3 forms de busca (mobile oculto, desktop, paleta):
     * escolhe o visível; no celular o botão fica ao lado da busca. */
    var forms = document.querySelectorAll('header form[role="search"]');
    var formBusca = null;
    for (var i = 0; i < forms.length; i++) {
      if (forms[i].offsetParent !== null || forms[i].getClientRects().length) { formBusca = forms[i]; break; }
    }
    if (!formBusca && forms.length) formBusca = forms[forms.length - 1];
    if (!formBusca || !formBusca.parentNode) { qrBusca.hidden = true; return; }
    qrBusca.innerHTML = '<button type="button" class="pm-etq-qr-btn" id="pm-etq-qr-busca-btn"'
      + ' title="Ler QR da etiqueta (OS, pedido ou lote do balanço)"'
      + ' aria-label="Ler QR da etiqueta (OS, pedido ou lote do balanço)">' + icone('qr-code') + '</button>';
    formBusca.parentNode.insertBefore(qrBusca, formBusca.nextSibling);
    qrBusca.hidden = false;
    document.getElementById('pm-etq-qr-busca-btn').addEventListener('click', abrirModalQr);
  }

  function fecharModalGenerico(modal) {
    if (modal && modal.parentNode) modal.parentNode.removeChild(modal);
  }

  function abrirModalQr() {
    var modal = document.createElement('div');
    modal.className = 'pm-etq-modal-fundo';
    modal.innerHTML = '<div class="pm-etq-modal" role="dialog" aria-modal="true"'
      + ' aria-label="Ler QR da etiqueta">'
      + '<h3>Ler QR da etiqueta</h3>'
      + '<p class="pm-etq-modal-info">Número puro = OS.</p>'
      + '<video class="pm-etq-modal-video" playsinline muted hidden></video>'
      + '<label for="pm-etq-qr-conteudo">Conteúdo do QR</label>'
      + '<input id="pm-etq-qr-conteudo" type="text" autocomplete="off"'
      + ' placeholder="PMOS1:os=123 · PMPEDIDO1:pedido=45 · PMLOTE1:lote=7">'
      + '<div class="pm-etq-modal-erro" hidden></div>'
      + '<div class="pm-etq-modal-acoes">'
      + '<button type="button" class="pm-etq-btn pm-etq-btn-primary" data-acao="abrir">Abrir registro</button>'
      + '<button type="button" class="pm-etq-btn" data-acao="camera">Câmera</button>'
      + '<a class="pm-etq-btn" href="' + esc(qrBusca.dataset.urlLeitor || '#') + '">Leitor em tela cheia</a>'
      + '<button type="button" class="pm-etq-btn" data-acao="fechar">Fechar</button>'
      + '</div></div>';
    document.body.appendChild(modal);
    var campo = modal.querySelector('#pm-etq-qr-conteudo');
    var erro = modal.querySelector('.pm-etq-modal-erro');
    var video = modal.querySelector('.pm-etq-modal-video');
    var stream = null, timer = null;
    function mostrarErro(msg) { erro.textContent = msg || ''; erro.hidden = !msg; }
    function pararCamera() {
      if (timer) { clearInterval(timer); timer = null; }
      if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; }
      video.hidden = true; video.srcObject = null;
    }
    function fechar() { pararCamera(); fecharModalGenerico(modal); }
    function abrir(conteudo) {
      conteudo = String(conteudo || '').trim();
      if (!conteudo) { mostrarErro('Leia, digite ou cole o conteúdo do QR.'); return; }
      mostrarErro('');
      postJson(qrBusca.dataset.urlQr, { qr: conteudo }).then(function (json) {
        if (!json || !json.ok) throw new Error((json && json.error) || 'QR não reconhecido.');
        var rota = (json.data || {}).rota || '';
        if (!rota) throw new Error('QR sem destino conhecido nesta base.');
        pararCamera();
        window.location.href = (qrBusca.dataset.urlBase || '') + '/' + rota;
      }).catch(function (err) { mostrarErro(err.message); });
    }
    modal.addEventListener('click', function (ev) {
      if (ev.target === modal) fechar();
      var acao = ev.target.closest ? (ev.target.closest('[data-acao]') || {}).dataset : null;
      if (!acao) return;
      if (acao.acao === 'fechar') fechar();
      if (acao.acao === 'abrir') abrir(campo.value);
      if (acao.acao === 'camera') {
        if (stream) { pararCamera(); return; }
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || !window.BarcodeDetector) {
          mostrarErro('Câmera indisponível aqui: use o leitor de código ou digite/cole.');
          return;
        }
        navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false })
          .then(function (s) {
            stream = s; video.srcObject = s; video.hidden = false; video.play();
            var detector = new BarcodeDetector({ formats: ['qr_code'] });
            timer = setInterval(function () {
              detector.detect(video).then(function (codigos) {
                if (codigos && codigos.length && codigos[0].rawValue) {
                  campo.value = codigos[0].rawValue;
                  abrir(codigos[0].rawValue);
                }
              }).catch(function () {});
            }, 400);
          }).catch(function (err) {
            mostrarErro('Câmera bloqueada (' + (err && err.name ? err.name : 'erro')
              + '): use o leitor de código ou digite/cole.');
          });
      }
    });
    campo.addEventListener('keydown', function (ev) {
      if (ev.key === 'Enter') { ev.preventDefault(); abrir(campo.value); }
      if (ev.key === 'Escape') fechar();
    });
    campo.focus();
  }

  /* ---- Contextos: produtos / OS ---- */
  function montarContexto(dados) {
    var contexto = ctx.dataset.contexto || '';
    /* Lista de OS: nenhum bloco/barra de etiquetas (regra do Edgar).
     * Bloco legado de versão anterior some; impressão só dentro da OS. */
    if (contexto === 'os') { ctx.remove(); return; }
    var config = dados.config || {};
    var catalogo = dados.catalogo || { situacoes: {} };
    var modelos = dados.modelos || [];
    var padroes = {};
    (dados.padroes || []).forEach(function (p) { padroes[p.tipo_impressao] = p; });
    var chaveBotao = contexto === 'produtos' ? 'botoes_produtos' : 'botoes_os';
    if (config[chaveBotao] === false) { ctx.hidden = true; return; }
    var situacoes = contexto === 'produtos'
      ? ['produto_preco', 'codigo_barras', 'prateleira']
      : ['os_equipamento', 'envio_retirada'];
    var situacaoPadrao = contexto === 'produtos'
      ? (config.situacao_produtos || 'produto_preco')
      : (config.situacao_os || 'os_equipamento');
    if (situacoes.indexOf(situacaoPadrao) < 0) situacaoPadrao = situacoes[0];
    var fichaId = Number(ctx.dataset.id || 0);
    var ehFicha = contexto === 'os_ficha' && fichaId > 0;
    var urlBase = (ctx.dataset.urlImprimir || '').replace(/\/etiquetas\/imprimir.*$/, '');

    function linhasComId() {
      var padrao = contexto === 'produtos'
        ? /\/produtos\/(?:visualizar|editar)\/(\d+)/
        : /\/os\/(?:visualizar|editar)\/(\d+)/;
      var vistos = {};
      var linhas = [];
      document.querySelectorAll('a[href]').forEach(function (a) {
        var m = padrao.exec(a.getAttribute('href') || '');
        if (!m || vistos[m[1]]) return;
        var linha = a.closest('tr');
        if (!linha) return;
        vistos[m[1]] = true;
        linhas.push({ id: Number(m[1]), linha: linha,
          nome: (a.textContent || '').trim() });
      });
      return linhas;
    }
    var linhas = contexto === 'produtos' ? linhasComId() : [];
    if (contexto === 'produtos' && !linhas.length) { ctx.hidden = true; return; }

    /* Impressoras selecionáveis: cadastradas (Gerenciador) ou lista da
     * central; padrão = impressora do tipo de impressão. */
    function impressoras() {
      var lista = (dados.impressoras || []).filter(function (i) { return i.ativo !== false; })
        .map(function (i) { return { id: i.id, nome: i.nome, tipo: i.tipo }; });
      if (!lista.length) lista = (config.impressoras_lista || []).slice();
      if (!lista.length) lista = [{ nome: 'Impressora do navegador', tipo: 'etiqueta' }];
      return lista;
    }
    function impressoraPadrao(tipoImpressao) {
      var pd = padroes[tipoImpressao];
      if (pd && pd.impressora) return pd.impressora;
      var lista = impressoras();
      var tipoCfg = config.impressora_padrao_tipo || 'todas';
      for (var i = 0; i < lista.length; i++) {
        if (tipoCfg !== 'todas' && lista[i].tipo === tipoCfg) return lista[i];
      }
      return lista[0];
    }
    /* v2.0.4: mostrar_botao/impressora_padrao_tipo não filtram mais
     * a OS — quem escolhe é os_automatica_* na central. */
    function formatoDaImpressora(imp) {
      return imp && imp.tipo === 'a4' ? 'folha' : 'rolo';
    }

    function imprimirPayload(payload, janela) {
      var form = document.createElement('form');
      form.method = 'post';
      form.action = ctx.dataset.urlImprimir;
      form.target = janela || '_blank';
      var campoCsrf = document.createElement('input');
      campoCsrf.type = 'hidden'; campoCsrf.name = estado.csrfName; campoCsrf.value = estado.csrfHash;
      var campoPayload = document.createElement('input');
      campoPayload.type = 'hidden'; campoPayload.name = 'payload';
      campoPayload.value = JSON.stringify(payload);
      form.appendChild(campoCsrf);
      form.appendChild(campoPayload);
      document.body.appendChild(form);
      form.submit();
      form.remove();
    }

    /* Dentro da OS (v2.0.4, regra do Edgar): botões nativos
     * Imprimir/Cupom INTACTOS e funcionais + SOMENTE 1 botão novo,
     * sem texto/descrição visível, só com os ícones das impressões
     * automáticas escolhidas na central (os_automatica_*), na ordem
     * de os_automatica_ordem. Um clique dispara todas, na ordem,
     * reaproveitando as rotas existentes (nativas A4/térmica e
     * etiquetas/imprimir com modelo/impressora padrão e cópias).
     * Falha de uma (ex.: popup bloqueado) não impede as demais e
     * volta em feedback curto. Nada escolhido = botão não aparece. */
    var TIPOS_OS_AUTO = [
      { id: 'termica', chave: 'os_automatica_termica', tipoImpressao: 'termo',
        icone: 'receipt', rotulo: 'térmica (cupom)',
        href: urlBase + '/os/imprimirTermica/' + fichaId },
      { id: 'etiqueta_os', chave: 'os_automatica_etiqueta_os', tipoImpressao: 'os_equipamento',
        icone: 'qr-code', rotulo: 'etiqueta da OS', situacao: 'os_equipamento' },
      { id: 'a4', chave: 'os_automatica_a4', tipoImpressao: 'documento_a4',
        icone: 'file-text', rotulo: 'A4', href: urlBase + '/os/imprimir/' + fichaId },
      { id: 'codigo_barras', chave: 'os_automatica_codigo_barras', tipoImpressao: 'codigo_barras',
        icone: 'barcode', rotulo: 'etiqueta de código de barras', situacao: 'os_equipamento' },
      { id: 'envio_retirada', chave: 'os_automatica_envio_retirada', tipoImpressao: 'envio_retirada',
        icone: 'package', rotulo: 'etiqueta de envio / retirada', situacao: 'envio_retirada' }
    ];
    function impressoesAutomaticasOs() {
      var porId = {};
      TIPOS_OS_AUTO.forEach(function (t) {
        /* Sem valor salvo (base ainda sem a config nova): padrão do
         * manifesto — térmica + etiqueta da OS + A4. */
        var ligado = config[t.chave];
        if (ligado === undefined || ligado === null) {
          ligado = ['termica', 'etiqueta_os', 'a4'].indexOf(t.id) >= 0;
        }
        if (ligado) porId[t.id] = t;
      });
      var apelidos = { cupom: 'termica', termica: 'termica', etiqueta: 'etiqueta_os',
        etiqueta_os: 'etiqueta_os', os: 'etiqueta_os', a4: 'a4', documento_a4: 'a4',
        barras: 'codigo_barras', codigo_barras: 'codigo_barras',
        envio: 'envio_retirada', envio_retirada: 'envio_retirada', retirada: 'envio_retirada' };
      var ordem = String(config.os_automatica_ordem || 'termica,etiqueta_os,a4')
        .toLowerCase().split(/[^a-z0-9_]+/);
      var lista = [];
      ordem.forEach(function (nome) {
        var id = apelidos[nome];
        if (id && porId[id] && lista.indexOf(porId[id]) < 0) lista.push(porId[id]);
      });
      /* Escolhida fora da lista de ordem entra no fim, na ordem fixa. */
      TIPOS_OS_AUTO.forEach(function (t) {
        if (porId[t.id] && lista.indexOf(t) < 0) lista.push(t);
      });
      return lista;
    }
    function modeloPadrao(situacao) {
      var daSituacao = modelos.filter(function (m) { return m.situacao === situacao; });
      for (var i = 0; i < daSituacao.length; i++) {
        if (daSituacao[i].padrao) return daSituacao[i].id;
      }
      return daSituacao.length ? daSituacao[0].id : null;
    }
    function dispararImpressaoOs(tipo, indice) {
      var janela = 'pm-etq-os-' + fichaId + '-' + tipo.id + '-' + indice;
      var aberta = window.open('', janela);
      if (!aberta) return false;
      try {
        if (tipo.href) { aberta.location.href = tipo.href; return true; }
        var imp = impressoraPadrao(tipo.tipoImpressao);
        imprimirPayload({
          situacao: tipo.situacao,
          modelo_id: modeloPadrao(tipo.situacao),
          formato: formatoDaImpressora(imp),
          impressora: imp ? { nome: imp.nome, tipo: imp.tipo } : null,
          origem: 'os',
          itens: [{ tipo: 'os', id: fichaId,
            quantidade: Math.max(1, Math.min(200, Number(config.copias_padrao) || 1)) }]
        }, janela);
        return true;
      } catch (e) {
        try { aberta.close(); } catch (e2) { /* janela já fechada */ }
        return false;
      }
    }
    if (ehFicha) {
      /* Limpeza de resíduo da v2.0.4 (ícones substituindo os nativos)
       * e de duplicata se o script rodar de novo: some a caixa antiga
       * e os nativos voltam a ficar visíveis. */
      document.querySelectorAll('#pm-etq-ctx-icones, #pm-etq-os-auto, #pm-etq-os-auto-feedback')
        .forEach(function (el) { el.remove(); });
      var nativos = [];
      document.querySelectorAll('a[href]').forEach(function (a) {
        var href = a.getAttribute('href') || '';
        if (/\/os\/imprimir\/\d+/.test(href) || /\/os\/imprimirTermica\/\d+/.test(href)) {
          a.hidden = false;
          a.removeAttribute('hidden');
          nativos.push(a);
        }
      });
      var automaticas = impressoesAutomaticasOs();
      if (automaticas.length) {
        var rotulos = automaticas.map(function (t) {
          var pd = padroes[t.tipoImpressao];
          return t.rotulo + (pd && pd.impressora ? ' (' + pd.impressora.nome + ')' : '');
        });
        var titulo = 'Imprimir: ' + rotulos.join(' + ');
        var botao = document.createElement('button');
        botao.type = 'button';
        botao.id = 'pm-etq-os-auto';
        botao.className = 'pm-etq-os-auto';
        botao.title = titulo;
        botao.setAttribute('aria-label', titulo);
        botao.setAttribute('data-impressoes', automaticas.map(function (t) { return t.id; }).join(','));
        botao.innerHTML = automaticas.map(function (t) {
          var pd = padroes[t.tipoImpressao];
          return '<span class="pm-etq-os-auto-icone" data-tipo="' + esc(t.id) + '">'
            + icone((pd && pd.icone) || t.icone) + '</span>';
        }).join('');
        var feedback = document.createElement('span');
        feedback.id = 'pm-etq-os-auto-feedback';
        feedback.className = 'pm-etq-os-auto-feedback';
        feedback.setAttribute('aria-live', 'polite');
        feedback.hidden = true;
        botao.addEventListener('click', function () {
          var falhas = [];
          automaticas.forEach(function (t, i) {
            if (!dispararImpressaoOs(t, i)) falhas.push(t.rotulo);
          });
          var abertas = automaticas.length - falhas.length;
          feedback.hidden = false;
          feedback.className = 'pm-etq-os-auto-feedback '
            + (falhas.length ? (abertas ? 'pm-etq-os-auto-warn' : 'pm-etq-os-auto-err')
              : 'pm-etq-os-auto-ok');
          feedback.textContent = falhas.length
            ? abertas + ' de ' + automaticas.length + ' aberta(s); não abriu: '
              + falhas.join(', ') + ' (popup bloqueado?).'
            : automaticas.length + (automaticas.length === 1
              ? ' impressão aberta.' : ' impressões abertas.');
        });
        /* Ao lado dos nativos (depois do Cupom, senão do Imprimir),
         * sem tocar neles; sem nativo na tela, entra após o contexto. */
        var ancora = null;
        nativos.forEach(function (a) {
          if (/\/os\/imprimirTermica\/\d+/.test(a.getAttribute('href') || '')) ancora = a;
        });
        if (!ancora) ancora = nativos[0] || null;
        if (ancora && ancora.parentNode) {
          ancora.parentNode.insertBefore(feedback, ancora.nextSibling);
          ancora.parentNode.insertBefore(botao, feedback);
        } else if (ctx.parentNode) {
          ctx.parentNode.insertBefore(botao, ctx.nextSibling);
          ctx.parentNode.insertBefore(feedback, botao.nextSibling);
        }
      }
      ctx.remove();
    }

    /* Produtos: nenhum bloco/barra na lista; só o ícone discreto na
     * linha, abrindo o modal (produto + quantidade + impressora). */
    if (contexto === 'produtos') {
      linhas.forEach(function (item) {
        var celula = item.linha.querySelector('td');
        if (!celula) return;
        var btnLinha = document.createElement('button');
        btnLinha.type = 'button';
        btnLinha.className = 'pm-etq-btn-icone pm-etq-btn-linha';
        btnLinha.title = 'Imprimir etiqueta deste produto';
        btnLinha.setAttribute('aria-label', 'Imprimir etiqueta do produto ' + item.id);
        btnLinha.innerHTML = icone('tag');
        btnLinha.addEventListener('click', function () { abrirModalProduto(item); });
        celula.appendChild(btnLinha);
      });
      ctx.remove();
    }

    function abrirModalProduto(item) {
      var listaImp = impressoras();
      var padraoImp = impressoraPadrao(situacaoPadrao);
      var modal = document.createElement('div');
      modal.className = 'pm-etq-modal-fundo';
      modal.innerHTML = '<div class="pm-etq-modal" role="dialog" aria-modal="true"'
        + ' aria-label="Etiqueta do produto">'
        + '<h3>Etiqueta do produto</h3>'
        + '<p class="pm-etq-modal-info"><strong>' + esc(item.nome || ('Produto #' + item.id))
        + '</strong> (#' + item.id + ')</p>'
        + '<label for="pm-etq-modal-situacao">Situação</label>'
        + '<select id="pm-etq-modal-situacao">'
        + situacoes.map(function (s) {
            return '<option value="' + esc(s) + '"' + (s === situacaoPadrao ? ' selected' : '')
              + '>' + esc((catalogo.situacoes[s] || {}).rotulo || s) + '</option>';
          }).join('') + '</select>'
        + '<label for="pm-etq-modal-modelo">Modelo</label>'
        + '<select id="pm-etq-modal-modelo"></select>'
        + '<label for="pm-etq-modal-qtd">Quantidade</label>'
        + '<input id="pm-etq-modal-qtd" type="number" min="1" max="200" step="1" value="'
        + esc(config.copias_padrao || 1) + '">'
        + '<label for="pm-etq-modal-impressora">Impressora</label>'
        + '<select id="pm-etq-modal-impressora">'
        + listaImp.map(function (imp, i) {
            var sel = padraoImp && imp.nome === padraoImp.nome && imp.tipo === padraoImp.tipo;
            return '<option value="' + i + '"' + (sel ? ' selected' : '') + '>'
              + esc(imp.nome) + '</option>';
          }).join('') + '</select>'
        + '<div class="pm-etq-modal-erro" hidden></div>'
        + '<div class="pm-etq-modal-acoes">'
        + '<button type="button" class="pm-etq-btn pm-etq-btn-primary" data-acao="imprimir">'
        + icone('printer') + ' Imprimir etiqueta</button>'
        + '<button type="button" class="pm-etq-btn" data-acao="fechar">Fechar</button>'
        + '</div></div>';
      document.body.appendChild(modal);
      var mSituacao = modal.querySelector('#pm-etq-modal-situacao');
      var mModelo = modal.querySelector('#pm-etq-modal-modelo');
      var mQtd = modal.querySelector('#pm-etq-modal-qtd');
      var mImp = modal.querySelector('#pm-etq-modal-impressora');
      var mErro = modal.querySelector('.pm-etq-modal-erro');
      function preencherModelosModal() {
        var daSituacao = modelos.filter(function (m) { return m.situacao === mSituacao.value; });
        mModelo.innerHTML = daSituacao.map(function (m) {
          return '<option value="' + m.id + '"' + (m.padrao ? ' selected' : '') + '>'
            + esc(m.nome) + ' (' + esc(m.largura_mm) + '×' + esc(m.altura_mm) + ' mm)'
            + (m.padrao ? ' ★' : '') + '</option>';
        }).join('') || '<option value="">Sem modelo — Config. do Painel → Etiquetas</option>';
      }
      preencherModelosModal();
      mSituacao.addEventListener('change', preencherModelosModal);
      modal.addEventListener('click', function (ev) {
        if (ev.target === modal) { fecharModalGenerico(modal); return; }
        var alvo = ev.target.closest ? ev.target.closest('[data-acao]') : null;
        if (!alvo) return;
        if (alvo.dataset.acao === 'fechar') fecharModalGenerico(modal);
        if (alvo.dataset.acao === 'imprimir') {
          if (!mModelo.value) {
            mErro.textContent = 'Sem modelo. Crie em Config. do Painel → Etiquetas.';
            mErro.hidden = false;
            return;
          }
          var imp = listaImp[Number(mImp.value) || 0] || null;
          imprimirPayload({
            situacao: mSituacao.value,
            modelo_id: Number(mModelo.value) || null,
            formato: formatoDaImpressora(imp),
            impressora: imp ? { nome: imp.nome, tipo: imp.tipo } : null,
            origem: 'produtos',
            itens: [{ tipo: 'produto', id: item.id,
              quantidade: Math.max(1, Math.min(200, Number(mQtd.value) || 1)) }]
          });
          fecharModalGenerico(modal);
        }
      });
      mQtd.focus();
      mQtd.select();
    }
  }
})();
