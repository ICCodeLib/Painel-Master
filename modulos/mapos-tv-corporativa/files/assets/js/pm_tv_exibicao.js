/* PAINEL Master - Modulo TV Corporativa - EXIBICAO (tela da TV)
 * JS proprio da exibicao, separado do admin (pm_tv_corporativa.js):
 * ES5 apenas (var/function/XMLHttpRequest) p/ navegador precario de
 * TV antiga - sem fetch/Promise/arrow/template literal/async.
 * NUNCA pede geolocalizacao: clima vem do servidor/config (Painel).
 * Modelo limpo em regioes fixas: principal (campanha/playlist ou
 * associacao QR+codigo), lateral (hora/data + clima + info curta)
 * e rodape fino unico (empresa, data/hora, clima). Widgets do
 * layout salvo sao NORMALIZADOS p/ as regioes (nada flutua por
 * cima, relogio/clima/empresa nao duplicam). Erro de ajax mantem o
 * ultimo conteudo; sem JS, o HTML do servidor ja mostra o padrao e
 * o meta refresh recarrega (removido aqui ao iniciar).
 * Chamadas/mensagens: overlay so com comunicacao ativa, som/voz.
 * Dados sempre pelo Painel Master; chave nunca vem ao navegador.
 * Autor: Edgar Meireles - Licenca MIT.
 */
(function () {
  'use strict';
  if (window.__pmTvExibicaoCarregado) return;
  window.__pmTvExibicaoCarregado = true;

  var tela = document.getElementById('pm-tv-tela');
  if (!tela) return;
  /* JS vivo: o meta refresh (fallback sem JS) sai de cena. */
  var metaRefresh = document.getElementById('pm-tv-meta-refresh');
  if (metaRefresh && metaRefresh.parentNode) {
    metaRefresh.parentNode.removeChild(metaRefresh);
  }
  function attr(nome) { return tela.getAttribute('data-' + nome) || ''; }
  function el(id) { return document.getElementById(id); }
  function esc(v) {
    return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function trim(v) { return String(v == null ? '' : v).replace(/^\s+|\s+$/g, ''); }
  function resolveMidia(url) {
    url = String(url || '');
    if (!url) return '';
    if (/^(https?:)?\/\//i.test(url) || url.charAt(0) === '/' || /^data:/i.test(url)) return url;
    return attr('base-url').replace(/\/?$/, '/') + url.replace(/^\//, '');
  }
  var publico = attr('modo') === 'publico';
  var csrfName = attr('csrf-name');
  var csrfHash = attr('csrf-hash');
  var palco = el('pm-tv-palco');
  var vinculoBox = el('pm-tv-vinculo');
  var progresso = el('pm-tv-progresso');
  var dados = { playlist: null, campanha: null, fundo: null, itens: [],
    config: {}, layout: null, clima: null, widgets: {} };
  var assinatura = '';
  var indice = 0;
  var timer = null;
  var inicioSlide = 0;
  var duracaoSlide = 10000;
  var tokenTv = '';
  var fingerprintTv = '';

  /* ---------- relogio/data/clima (texto) ---------- */
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function horaAgora() {
    var d = new Date();
    return pad(d.getHours()) + ':' + pad(d.getMinutes());
  }
  var DIAS = ['domingo', 'segunda-feira', 'terca-feira', 'quarta-feira',
    'quinta-feira', 'sexta-feira', 'sabado'];
  var MESES = ['janeiro', 'fevereiro', 'marco', 'abril', 'maio', 'junho',
    'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
  function dataAgora() {
    var d = new Date();
    return DIAS[d.getDay()] + ', ' + d.getDate() + ' de ' + MESES[d.getMonth()];
  }
  function saudacaoTexto() {
    var h = new Date().getHours();
    return h < 12 ? 'Bom dia' : (h < 18 ? 'Boa tarde' : 'Boa noite');
  }
  function climaRotulo(codigo) {
    var c = parseInt(codigo, 10);
    if (c === 0) return 'Ensolarado';
    if (c === 1 || c === 2) return 'Parcialmente nublado';
    if (c === 3) return 'Nublado';
    if (c === 45 || c === 48) return 'Neblina';
    if (c >= 51 && c <= 57) return 'Garoa';
    if (c >= 61 && c <= 67) return 'Chuva';
    if (c >= 71 && c <= 77) return 'Neve';
    if (c >= 80 && c <= 82) return 'Pancadas de chuva';
    if (c >= 95) return 'Tempestade';
    return 'Tempo';
  }
  function climaTexto(clima) {
    if (!clima || clima.temp == null) return '--\u00B0C';
    var partes = [climaRotulo(clima.codigo) + ' ' + Math.round(clima.temp) + '\u00B0C'];
    if (clima.min != null && clima.max != null) {
      partes.push(Math.round(clima.min) + '\u00B0/' + Math.round(clima.max) + '\u00B0');
    }
    if (clima.chuva_chance != null) partes.push('chuva ' + clima.chuva_chance + '%');
    if (clima.cidade) partes.push(clima.cidade);
    return partes.join(' \u00B7 ');
  }
  function horaCurta(v) {
    if (!v) return '';
    var d = new Date(String(v).replace(' ', 'T'));
    return isNaN(d.getTime()) ? '' : pad(d.getHours()) + ':' + pad(d.getMinutes());
  }
  function empresaNome() {
    var cfg = dados.config || {};
    return cfg.nome_empresa || (dados.widgets || {}).empresa || '';
  }
  function tickRelogios() {
    var hora = horaAgora();
    var data = dataAgora();
    var lat = el('pm-tv-lateral-hora');
    if (lat) lat.textContent = hora;
    var latData = el('pm-tv-lateral-data');
    if (latData) latData.textContent = data;
    var rod = el('pm-tv-rodape-datahora');
    if (rod) rod.textContent = data + ' \u00B7 ' + hora;
    if (progresso && duracaoSlide > 0) {
      var pct = Math.min(100, ((new Date().getTime() - inicioSlide) / duracaoSlide) * 100);
      progresso.style.width = pct + '%';
    }
  }
  setInterval(tickRelogios, 1000);

  /* ---------- ajax ES5 serializado (CSRF regenera a cada POST) ----------
   * Fila unica: heartbeat/exibir/registrar/acao em paralelo derrubavam
   * uns aos outros com 403. Callback(erro, dados, status). */
  var fila = [];
  var filaOcupada = false;
  function csrfDoCookie() {
    try {
      var partes = document.cookie.split('; ');
      for (var i = 0; i < partes.length; i++) {
        var par = partes[i].split('=');
        if (/csrf/i.test(par[0]) && par[1]) {
          return decodeURIComponent(par.slice(1).join('='));
        }
      }
    } catch (e) {}
    return '';
  }
  function xhrPost(url, payload, cb, repetiu) {
    var doCookie = csrfDoCookie();
    if (doCookie) csrfHash = doCookie;
    var xhr = new XMLHttpRequest();
    xhr.open('POST', url, true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
    xhr.onreadystatechange = function () {
      if (xhr.readyState !== 4) return;
      var j = null;
      try { j = JSON.parse(xhr.responseText); } catch (e) {}
      if (j && j.csrf_hash) csrfHash = j.csrf_hash;
      var h = null;
      try { h = xhr.getResponseHeader('X-CSRF-Hash'); } catch (e2) {}
      if (h) csrfHash = h;
      if (!j) {
        if (!repetiu && (xhr.status === 403 || xhr.status === 400)) {
          xhrPost(url, payload, cb, true);
          return;
        }
        cb(new Error('A base respondeu HTTP ' + xhr.status + ' sem JSON.'), null, xhr.status);
        return;
      }
      if (!j.ok) {
        var erro = new Error(j.error || 'Falha na comunicacao com o Painel.');
        erro.status = j.status;
        cb(erro, null, j.status || xhr.status);
        return;
      }
      cb(null, j.data || {}, xhr.status);
    };
    xhr.onerror = function () {
      cb(new Error('Sem conexao com a base.'), null, 0);
    };
    var corpo = encodeURIComponent(csrfName) + '=' + encodeURIComponent(csrfHash) +
      '&payload=' + encodeURIComponent(JSON.stringify(payload || {}));
    xhr.send(corpo);
  }
  function post(url, payload, cb) {
    fila.push({ url: url, payload: payload, cb: cb });
    bombear();
  }
  function bombear() {
    if (filaOcupada || !fila.length) return;
    filaOcupada = true;
    var item = fila.shift();
    xhrPost(item.url, item.payload, function (erro, dadosRes, status) {
      filaOcupada = false;
      try { item.cb(erro, dadosRes, status); } catch (e) {}
      bombear();
    }, false);
  }
  function postPublico(url, payload, cb) {
    var corpo = { fingerprint: fingerprintTv, geo_status: 'indisponivel' };
    var k;
    for (k in payload) {
      if (Object.prototype.hasOwnProperty.call(payload, k)) corpo[k] = payload[k];
    }
    post(url, corpo, cb);
  }
  function getJson(url, cb) {
    var xhr = new XMLHttpRequest();
    xhr.open('GET', url, true);
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
    xhr.onreadystatechange = function () {
      if (xhr.readyState !== 4) return;
      var j = null;
      try { j = JSON.parse(xhr.responseText); } catch (e) {}
      if (j && j.csrf_hash) csrfHash = j.csrf_hash;
      if (!j || !j.ok) {
        cb(new Error((j && j.error) || 'sem dados'), null, xhr.status);
        return;
      }
      cb(null, j.data || {}, xhr.status);
    };
    xhr.onerror = function () { cb(new Error('sem conexao'), null, 0); };
    xhr.send(null);
  }

  /* ---------- vinculo/associacao (publico) ---------- */
  function guardarLocal(chave, valor) {
    try {
      if (valor) localStorage.setItem(chave, valor);
      else localStorage.removeItem(chave);
    } catch (e) {}
  }
  function lerLocal(chave) {
    try { return localStorage.getItem(chave) || ''; } catch (e) { return ''; }
  }
  if (publico) {
    tokenTv = lerLocal('pm_tv_token');
    fingerprintTv = lerLocal('pm_tv_fingerprint');
    if (!fingerprintTv) {
      fingerprintTv = 'tv-' + new Date().getTime().toString(36) + '-' +
        Math.random().toString(36).slice(2, 12) + '-' +
        Math.random().toString(36).slice(2, 8);
      guardarLocal('pm_tv_fingerprint', fingerprintTv);
    }
  }
  function mostrarVinculo(mensagem) {
    if (!vinculoBox) return;
    vinculoBox.hidden = false;
    if (palco) palco.hidden = true;
    var erro = el('pm-tv-vinculo-erro');
    if (erro) { erro.hidden = !mensagem; erro.textContent = mensagem || ''; }
  }
  function entrarTelaCheia() {
    try {
      var doc = document;
      if (doc.fullscreenElement || doc.webkitFullscreenElement) return;
      var raiz = doc.documentElement;
      var pedir = raiz.requestFullscreen || raiz.webkitRequestFullscreen;
      if (pedir) {
        var r = pedir.call(raiz);
        if (r && r.catch) r.catch(function () {});
      }
    } catch (e) {}
  }
  function esconderVinculo() {
    if (vinculoBox) vinculoBox.hidden = true;
    if (palco) palco.hidden = false;
    /* Cookie avisa o servidor p/ nao gerar codigo de associacao a
     * toa no HTML inicial das proximas aberturas. */
    try { document.cookie = 'pm_tv_vinculada=1; path=/; max-age=31536000'; } catch (e) {}
    try { document.cookie = 'pm_tv_assoc=; path=/; max-age=0'; } catch (e) {}
    /* Vinculou: modo tela cheia (navegador pode exigir gesto;
     * nesse caso o primeiro toque/tecla entra). */
    entrarTelaCheia();
  }
  document.addEventListener('click', function () {
    if (tokenTv) entrarTelaCheia();
  });
  document.addEventListener('keydown', function () {
    if (tokenTv) entrarTelaCheia();
  });
  function vincular(payload, btn) {
    if (btn) btn.disabled = true;
    postPublico(attr('url-vincular'), payload, function (erro, d) {
      if (btn) btn.disabled = false;
      if (erro) { mostrarVinculo(erro.message); return; }
      tokenTv = d.token || '';
      guardarLocal('pm_tv_token', tokenTv);
      try { history.replaceState(null, '', location.pathname); } catch (e) {}
      esconderVinculo();
      assinatura = '';
      carregar();
    });
  }
  var assocCodigo = '';
  var assocToken = '';
  var assocQrToken = '';
  var assocExpiraEm = 0;
  var assocTimer = null;
  var assocExpiraTimer = null;
  function assocStatus(txt) {
    var e = el('pm-tv-assoc-status');
    if (e) e.textContent = txt;
  }
  function assocGuardar() {
    try {
      document.cookie = assocToken
        ? 'pm_tv_assoc=' + btoa(JSON.stringify({
            codigo: assocCodigo, token_associacao: assocToken,
            qr_token: assocQrToken, expira_em_ms: assocExpiraEm
          })) + '; path=/; max-age=3600'
        : 'pm_tv_assoc=; path=/; max-age=0';
    } catch (e) {}
    if (assocToken) {
      guardarLocal('pm_tv_assoc', JSON.stringify({
        codigo: assocCodigo, token_associacao: assocToken,
        qr_token: assocQrToken, expira_em: assocExpiraEm
      }));
    } else {
      guardarLocal('pm_tv_assoc', '');
    }
  }
  function assocLimpar() {
    assocCodigo = ''; assocToken = ''; assocQrToken = ''; assocExpiraEm = 0;
    if (assocTimer) { clearInterval(assocTimer); assocTimer = null; }
    if (assocExpiraTimer) { clearTimeout(assocExpiraTimer); assocExpiraTimer = null; }
    assocGuardar();
  }
  function assocQr() {
    var img = el('pm-tv-assoc-qr');
    if (!img || !attr('url-qr-associacao') || !assocQrToken) return;
    img.onerror = function () { img.hidden = true; };
    img.onload = function () { img.hidden = false; };
    img.src = attr('url-qr-associacao') + '?qr_token=' + encodeURIComponent(assocQrToken);
  }
  function assocExpiraMs(d) {
    var seg = parseInt((d && (d.expira_segundos != null ? d.expira_segundos : d.expira)) || 0, 10);
    if (seg > 0 && seg < 86400) return new Date().getTime() + seg * 1000;
    var quando = Date.parse((d && (d.expira_em || d.expira)) || '');
    return isNaN(quando) ? 0 : quando;
  }
  function assocMostrar() {
    var c = el('pm-tv-assoc-codigo');
    if (c) c.textContent = assocCodigo || '------';
    assocStatus(assocCodigo
      ? 'Aponte a camera do celular para o QR ou, no admin, clique em Inserir e digite o codigo. Aguardando associacao\u2026'
      : 'O Painel nao devolveu o codigo. Tente gerar um novo codigo.');
  }
  function assocAgendar(d) {
    if (assocTimer) clearInterval(assocTimer);
    if (assocExpiraTimer) clearTimeout(assocExpiraTimer);
    var poll = parseInt((d && d.poll_segundos) || 3, 10);
    poll = Math.min(10, Math.max(2, isNaN(poll) ? 3 : poll));
    if (assocToken) assocTimer = setInterval(assocConferir, poll * 1000);
    var resta = assocExpiraEm - new Date().getTime();
    if (assocToken && resta > 5000) {
      assocExpiraTimer = setTimeout(function () {
        if (!tokenTv) assocIniciar();
      }, resta);
    }
  }
  function assocConferir() {
    if (!assocToken || tokenTv) return;
    postPublico(attr('url-associacao-status'),
      { token_associacao: assocToken, codigo: assocCodigo },
      function (erro, d) {
        if (erro || !d) return; /* polling: nunca trava a tela */
        if (d.token || d.associado) {
          assocLimpar();
          if (d.token) {
            tokenTv = d.token;
            guardarLocal('pm_tv_token', tokenTv);
            esconderVinculo();
            assinatura = '';
            carregar();
          } else {
            assocStatus('Associado! Carregando a programacao\u2026');
          }
        }
      });
  }
  function assocIniciar() {
    assocStatus('Gerando codigo de associacao\u2026');
    postPublico(attr('url-associacao-iniciar'), {}, function (erro, d) {
      if (erro) {
        assocLimpar();
        var c = el('pm-tv-assoc-codigo');
        if (c) c.textContent = '------';
        var img = el('pm-tv-assoc-qr');
        if (img) img.hidden = true;
        assocStatus(erro.message +
          ' Enquanto isso, use \u201CJa tenho PIN ou codigo do admin\u201D abaixo.');
        /* Tenta de novo sozinho: TV antiga nao pode ficar morta. */
        assocExpiraTimer = setTimeout(function () {
          if (!tokenTv) assocIniciar();
        }, 30000);
        return;
      }
      assocCodigo = String((d && d.codigo) || '').replace(/\D/g, '').slice(0, 6);
      assocToken = String((d && d.token_associacao) || '');
      assocQrToken = String((d && d.qr_token) || '');
      assocExpiraEm = assocExpiraMs(d);
      assocGuardar();
      assocMostrar();
      assocQr();
      assocAgendar(d);
    });
  }
  function assocRetomarOuIniciar() {
    /* 1) codigo guardado de abertura anterior: e ELE que o admin
     * pode ja ter vinculado; codigo novo do servidor nao pode
     * atropelar e deixar a TV presa no QR. */
    var salvo = null;
    try { salvo = JSON.parse(lerLocal('pm_tv_assoc') || 'null'); } catch (e) {}
    if (salvo && salvo.token_associacao && salvo.qr_token &&
        /^\d{6}$/.test(String(salvo.codigo || '')) &&
        (!salvo.expira_em || salvo.expira_em > new Date().getTime() + 5000)) {
      assocCodigo = String(salvo.codigo);
      assocToken = String(salvo.token_associacao);
      assocQrToken = String(salvo.qr_token);
      assocExpiraEm = parseInt(salvo.expira_em, 10) || 0;
      assocMostrar();
      assocQr();
      assocAgendar({});
      assocConferir();
      return;
    }
    /* 2) codigo renderizado pelo servidor no HTML inicial. */
    var srvCodigo = attr('assoc-codigo');
    var srvToken = attr('assoc-token');
    var srvQr = attr('assoc-qr-token');
    var srvExpira = parseInt(attr('assoc-expira'), 10) || 0;
    if (/^\d{6}$/.test(srvCodigo) && srvToken && srvQr &&
        (!srvExpira || srvExpira > new Date().getTime() + 5000)) {
      assocCodigo = srvCodigo;
      assocToken = srvToken;
      assocQrToken = srvQr;
      assocExpiraEm = srvExpira;
      assocGuardar();
      assocMostrar();
      assocAgendar({});
      assocConferir();
      return;
    }
    assocIniciar();
  }
  if (publico && vinculoBox) {
    var btnPin = el('pm-tv-btn-vincular-pin');
    var btnCodigo = el('pm-tv-btn-vincular-codigo');
    var btnMostrarCodigo = el('pm-tv-btn-mostrar-codigo');
    var btnMostrarPin = el('pm-tv-btn-mostrar-pin');
    if (btnMostrarCodigo) btnMostrarCodigo.onclick = function () {
      el('pm-tv-vinculo-pin').hidden = true;
      el('pm-tv-vinculo-codigo').hidden = false;
    };
    if (btnMostrarPin) btnMostrarPin.onclick = function () {
      el('pm-tv-vinculo-codigo').hidden = true;
      el('pm-tv-vinculo-pin').hidden = false;
    };
    if (btnPin) btnPin.onclick = function () {
      vincular({
        codigo_dispositivo: trim(el('pm-tv-codigo-dispositivo').value).toUpperCase(),
        pin: trim(el('pm-tv-pin').value)
      }, btnPin);
    };
    if (btnCodigo) btnCodigo.onclick = function () {
      vincular({
        codigo_vinculo: trim(el('pm-tv-codigo-vinculo').value).toUpperCase()
      }, btnCodigo);
    };
    var pinInput = el('pm-tv-pin');
    if (pinInput) pinInput.onkeydown = function (ev) {
      if ((ev.keyCode || ev.which) === 13 && btnPin) btnPin.onclick();
    };
    var codigoInput = el('pm-tv-codigo-vinculo');
    if (codigoInput) codigoInput.onkeydown = function (ev) {
      if ((ev.keyCode || ev.which) === 13 && btnCodigo) btnCodigo.onclick();
    };
    var btnNovoCodigo = el('pm-tv-btn-novo-codigo-assoc');
    if (btnNovoCodigo) btnNovoCodigo.onclick = function () {
      assocLimpar();
      assocIniciar();
    };
    if (attr('vinculo')) {
      vincular({ token_vinculo: attr('vinculo') }, null);
    } else if (!tokenTv) {
      mostrarVinculo('');
      assocRetomarOuIniciar();
    } else {
      esconderVinculo();
    }
    setInterval(function () {
      if (tokenTv) {
        postPublico(attr('url-heartbeat'), { token: tokenTv }, function (erro, d) {
          if (!erro) processarComunicacao(d);
        });
      }
    }, 5000);
  }

  /* ---------- regioes: principal / lateral / rodape ---------- */
  function imagemPadrao() {
    return dados.imagem_padrao_url || (dados.config || {}).imagem_padrao_url || '';
  }
  function aplicarFundo(fundo) {
    fundo = fundo || {};
    var tipo = fundo.tipo || 'gradiente';
    var imagem = (tipo === 'imagem' && fundo.imagem_url) ? fundo.imagem_url
      : (tipo === 'imagem' ? imagemPadrao() : '');
    tela.style.backgroundImage = '';
    tela.style.backgroundColor = '';
    if (imagem) {
      var url = resolveMidia(imagem);
      tela.style.backgroundImage = 'url("' + url.replace(/"/g, '%22') + '")';
      tela.style.backgroundSize = 'cover';
      tela.style.backgroundPosition = 'center center';
      var teste = new Image();
      teste.onerror = function () {
        var padrao = imagemPadrao();
        if (padrao && imagem !== padrao) {
          tela.style.backgroundImage = 'url("' +
            resolveMidia(padrao).replace(/"/g, '%22') + '")';
        } else {
          tela.style.backgroundImage = '';
        }
      };
      teste.src = url;
    } else if (tipo === 'cor' && fundo.cor) {
      tela.style.backgroundColor = fundo.cor;
    } else if (tipo === 'gradiente' && (fundo.cor || fundo.cor2)) {
      tela.style.backgroundImage = 'linear-gradient(135deg,' +
        (fundo.cor || '#1e1b4b') + ' 0%,' + (fundo.cor2 || '#db2777') + ' 130%)';
    }
    /* Sem fundo configurado: vale o gradiente padrao do CSS. */
  }
  function slideHtml(item) {
    var empresa = empresaNome();
    if (!item) {
      if (imagemPadrao()) {
        return '<div class="pm-tv-slide"><img src="' +
          esc(resolveMidia(imagemPadrao())) + '" alt=""></div>';
      }
      /* Padrao limpo: saudacao na principal; hora/clima na lateral
       * e no rodape - sem relogio gigante duplicado. */
      return '<div class="pm-tv-slide">' +
        '<div class="pm-tv-slide-saudacao">' + esc(saudacaoTexto()) + '!</div>' +
        (empresa ? '<div class="pm-tv-slide-empresa">' + esc(empresa) + '</div>' : '') +
        '</div>';
    }
    var titulo = item.titulo
      ? '<h1 class="pm-tv-slide-titulo">' + esc(item.titulo) + '</h1>' : '';
    var texto = item.texto
      ? '<p class="pm-tv-slide-texto">' + esc(item.texto) + '</p>' : '';
    if (item.tipo === 'relogio') {
      /* Hora ja vive na lateral/rodape: aqui so saudacao/titulo/texto. */
      return '<div class="pm-tv-slide">' +
        '<div class="pm-tv-slide-saudacao">' + esc(saudacaoTexto()) + '!</div>' +
        titulo + texto + '</div>';
    }
    if (item.tipo === 'imagem' && item.midia_url) {
      var fb = imagemPadrao();
      return '<div class="pm-tv-slide">' + titulo +
        '<img src="' + esc(resolveMidia(item.midia_url)) + '" alt="' +
        esc(item.titulo || '') + '"' +
        (fb && !item.imagem_padrao
          ? ' data-midia-fallback="' + esc(resolveMidia(fb)) + '"' : '') + '>' +
        texto + '</div>';
    }
    if (item.tipo === 'video' && item.midia_url) {
      return '<div class="pm-tv-slide">' + titulo +
        '<video src="' + esc(resolveMidia(item.midia_url)) +
        '" autoplay muted loop playsinline preload="auto"></video>' + texto + '</div>';
    }
    var midia = '';
    if (item.midia_url && /\.(mp4|webm|mov)(\?|$)/i.test(item.midia_url)) {
      midia = '<video src="' + esc(resolveMidia(item.midia_url)) +
        '" autoplay muted loop playsinline preload="auto"></video>';
    } else if (item.midia_url) {
      var fb2 = imagemPadrao();
      midia = '<img src="' + esc(resolveMidia(item.midia_url)) + '" alt="' +
        esc(item.titulo || '') + '"' +
        (fb2 ? ' data-midia-fallback="' + esc(resolveMidia(fb2)) + '"' : '') + '>';
    } else if (imagemPadrao() && (titulo || texto)) {
      midia = '<img src="' + esc(resolveMidia(imagemPadrao())) + '" alt="">';
    }
    return '<div class="pm-tv-slide">' + titulo + midia + texto + '</div>';
  }
  /* Widgets do layout salvo -> lateral (info curta), normalizados:
   * principal/barra/relogio/clima/empresa/saudacao sao absorvidos
   * pelas regioes fixas (sem duplicar); texto/preco/logo/midia/
   * chamadas/mensagens/campanhas empilham na lateral, no maximo 4. */
  function lateralWidgetsHtml() {
    var layout = dados.layout || null;
    var blocos = (layout && layout.blocos) || [];
    var widgets = dados.widgets || {};
    var nomes = { chamadas: 'Ultimas chamadas', mensagens: 'Mensagens',
      campanhas: 'Campanhas' };
    var html = '';
    var usados = 0;
    var i;
    var ordenados = blocos.slice(0).sort(function (a, b) {
      return (a.z || 0) - (b.z || 0);
    });
    for (i = 0; i < ordenados.length && usados < 4; i++) {
      var b = ordenados[i];
      if (!b || !b.tipo) continue;
      if (b.tipo === 'principal' || b.tipo === 'relogio' || b.tipo === 'clima' ||
          b.tipo === 'empresa' || b.tipo === 'saudacao') continue;
      if (b.tipo === 'barra') {
        if (b.titulo) {
          html += '<div class="pm-tv-widget"><div class="pm-tv-widget-texto">' +
            esc(b.titulo) + '</div></div>';
          usados++;
        }
        continue;
      }
      if (b.tipo === 'texto') {
        if (!b.titulo && !b.texto) continue;
        html += '<div class="pm-tv-widget">' +
          (b.titulo ? '<div class="pm-tv-widget-titulo">' + esc(b.titulo) + '</div>' : '') +
          (b.texto ? '<div class="pm-tv-widget-texto">' + esc(b.texto) + '</div>' : '') +
          '</div>';
        usados++;
      } else if (b.tipo === 'preco') {
        html += '<div class="pm-tv-widget">' +
          (b.titulo ? '<div class="pm-tv-widget-titulo">' + esc(b.titulo) + '</div>' : '') +
          '<div class="pm-tv-widget-preco">' + esc(b.preco || '') + '</div>' +
          (b.texto ? '<div class="pm-tv-widget-texto">' + esc(b.texto) + '</div>' : '') +
          '</div>';
        usados++;
      } else if (b.tipo === 'logo' || b.tipo === 'midia') {
        var urlMidia = b.midia_url || imagemPadrao();
        if (!urlMidia) continue;
        if (/\.(mp4|webm|mov)(\?|$)/i.test(urlMidia)) {
          html += '<div class="pm-tv-widget"><video src="' +
            esc(resolveMidia(urlMidia)) + '" muted autoplay loop playsinline></video></div>';
        } else {
          html += '<div class="pm-tv-widget"><img src="' +
            esc(resolveMidia(urlMidia)) + '" alt="' + esc(b.titulo || '') + '"' +
            (imagemPadrao() && b.midia_url
              ? ' data-midia-fallback="' + esc(resolveMidia(imagemPadrao())) + '"' : '') +
            '></div>';
        }
        usados++;
      } else if (b.tipo === 'chamadas' || b.tipo === 'mensagens' ||
          b.tipo === 'campanhas') {
        var lista = (widgets[b.tipo] || []).slice(0, Math.min(3, b.quantidade || 3));
        if (!lista.length) continue;
        var itensHtml = '';
        for (var j = 0; j < lista.length; j++) {
          var m = lista[j];
          if (b.tipo === 'campanhas') {
            itensHtml += '<li>' + esc(m.nome || '') + '</li>';
          } else {
            var hora = horaCurta(m.criado_em);
            itensHtml += '<li>' + (hora ? '<span class="pm-tv-widget-hora">' +
              esc(hora) + '</span> ' : '') + '<strong>' + esc(m.titulo || '') +
              '</strong>' + (m.texto ? ' \u2014 ' + esc(m.texto) : '') + '</li>';
          }
        }
        html += '<div class="pm-tv-widget"><div class="pm-tv-widget-titulo">' +
          esc(b.titulo || nomes[b.tipo]) + '</div><ul class="pm-tv-widget-lista">' +
          itensHtml + '</ul></div>';
        usados++;
      }
    }
    return html;
  }
  function atualizarRegioes() {
    var cfg = dados.config || {};
    var empresa = empresaNome();
    var latEmpresa = el('pm-tv-lateral-empresa');
    if (latEmpresa) {
      latEmpresa.textContent = empresa;
      latEmpresa.hidden = !empresa;
    }
    var latSaudacao = el('pm-tv-lateral-saudacao');
    if (latSaudacao) latSaudacao.textContent = saudacaoTexto();
    var latHora = el('pm-tv-lateral-hora');
    if (latHora) latHora.hidden = cfg.mostrar_relogio === false;
    var clima = dados.clima ? climaTexto(dados.clima) : '';
    var latClima = el('pm-tv-lateral-clima');
    if (latClima && clima) latClima.textContent = clima;
    var rodClima = el('pm-tv-rodape-clima');
    if (rodClima && clima) rodClima.textContent = clima;
    var rodSistema = el('pm-tv-rodape-sistema');
    if (rodSistema) rodSistema.textContent = empresa || 'TV Corporativa';
    var rodape = el('pm-tv-rodape');
    if (rodape) rodape.hidden = cfg.mostrar_rodape === false;
    var corpo = el('pm-tv-corpo');
    if (corpo) {
      corpo.className = 'pm-tv-corpo' +
        (cfg.mostrar_rodape === false ? ' pm-tv-sem-rodape' : '');
    }
    var caixaWidgets = el('pm-tv-lateral-widgets');
    if (caixaWidgets) caixaWidgets.innerHTML = lateralWidgetsHtml();
    tickRelogios();
  }
  function registrar(item) {
    if (!item || (!dados.playlist && !dados.campanha)) return;
    if (publico) {
      if (!tokenTv) return;
      postPublico(attr('url-registrar'), {
        token: tokenTv,
        playlist_id: dados.playlist ? dados.playlist.id : null,
        item_id: dados.campanha ? null : item.id,
        campanha_id: dados.campanha ? dados.campanha.id : null,
        campanha_item_id: dados.campanha ? item.id : null
      }, function () {});
      return;
    }
    post(attr('url-exibicao'), {
      playlist_id: dados.playlist ? dados.playlist.id : null,
      item_id: dados.campanha ? null : item.id,
      campanha_id: dados.campanha ? dados.campanha.id : null,
      campanha_item_id: dados.campanha ? item.id : null,
      caixa_id: parseInt(attr('caixa-id'), 10) || null,
      terminal_id: parseInt(attr('terminal-id'), 10) || null,
      origem: 'tv'
    }, function () {});
  }
  function ligarMidias() {
    if (!tela.querySelectorAll) return;
    var midias = tela.querySelectorAll('img[data-midia-fallback], video');
    for (var i = 0; i < midias.length; i++) {
      (function (midia) {
        midia.onerror = function () {
          var fb = midia.getAttribute('data-midia-fallback');
          if (fb && midia.tagName === 'IMG' && midia.src !== fb) {
            midia.removeAttribute('data-midia-fallback');
            midia.src = fb;
            return;
          }
          if ((dados.itens || []).length > 1) proximo();
        };
        if (midia.tagName === 'VIDEO' && midia.play) {
          try {
            var tocar = midia.play();
            if (tocar && tocar.catch) tocar.catch(function () {});
          } catch (e) {}
        }
      })(midias[i]);
    }
  }
  function mostrar() {
    clearTimeout(timer);
    var itens = dados.itens || [];
    var item = itens.length ? itens[indice % itens.length] : null;
    if (palco && !(publico && !tokenTv)) {
      palco.hidden = false;
      palco.innerHTML = slideHtml(item);
    }
    atualizarRegioes();
    var cfg = dados.config || {};
    duracaoSlide = Math.max(3,
      (item && item.duracao_segundos) || cfg.duracao_padrao_segundos || 10) * 1000;
    inicioSlide = new Date().getTime();
    if (progresso) progresso.style.width = '0%';
    if (item) registrar(item);
    ligarMidias();
    timer = setTimeout(proximo, duracaoSlide);
  }
  function proximo() {
    var itens = dados.itens || [];
    indice = itens.length ? (indice + 1) % itens.length : 0;
    mostrar();
  }
  function aplicarNovosDados(novo) {
    var novaAssinatura = JSON.stringify([novo.playlist, novo.campanha, novo.fundo,
      novo.itens, novo.config, novo.layout, novo.clima, novo.widgets,
      novo.imagem_padrao_url]);
    if (novaAssinatura === assinatura) return;
    assinatura = novaAssinatura;
    dados = novo;
    indice = 0;
    aplicarFundo(dados.fundo);
    mostrar();
  }
  function carregar() {
    if (publico) {
      if (!tokenTv) { mostrarVinculo(''); return; }
      postPublico(attr('url-exibir'), { token: tokenTv }, function (erro, novo) {
        if (erro) {
          /* Erro mantem o ultimo conteudo; so sessao revogada
           * (401/403 com assinatura ja carregada ou nao) volta p/
           * associacao. Sem nada carregado, mostra associacao. */
          if (erro.status === 401 || erro.status === 403) {
            tokenTv = '';
            guardarLocal('pm_tv_token', '');
            try {
              document.cookie = 'pm_tv_vinculada=; path=/; max-age=0';
            } catch (e) {}
            mostrarVinculo(erro.message);
            if (!assocToken) assocRetomarOuIniciar();
          } else if (!assinatura) {
            mostrarVinculo('');
            if (!assocToken) assocRetomarOuIniciar();
          }
          return;
        }
        esconderVinculo();
        processarComunicacao(novo);
        aplicarNovosDados(novo);
      });
      return;
    }
    var url = attr('url-terminal');
    var params = [];
    if (attr('caixa-id') && attr('caixa-id') !== '0') {
      params.push('caixa_id=' + encodeURIComponent(attr('caixa-id')));
    }
    if (attr('terminal-id') && attr('terminal-id') !== '0') {
      params.push('terminal_id=' + encodeURIComponent(attr('terminal-id')));
    }
    if (attr('dispositivo-id') && attr('dispositivo-id') !== '0') {
      params.push('dispositivo_id=' + encodeURIComponent(attr('dispositivo-id')));
      comDispositivoId = parseInt(attr('dispositivo-id'), 10) || comDispositivoId;
    }
    if (params.length) {
      url += (url.indexOf('?') >= 0 ? '&' : '?') + params.join('&');
    }
    getJson(url, function (erro, novo) {
      if (erro) {
        if (!assinatura) { assinatura = 'erro'; mostrar(); }
        return; /* mantem ultimo conteudo */
      }
      processarComunicacao(novo);
      aplicarNovosDados(novo);
    });
  }
  /* Clima do servidor (config/localizacao do Painel), nunca do aparelho. */
  function carregarClima() {
    if (!attr('url-clima')) return;
    post(attr('url-clima'), {}, function (erro, d) {
      if (erro || !d || !d.clima) return;
      if (!dados.clima) dados.clima = d.clima;
      var txt = climaTexto(d.clima);
      var lat = el('pm-tv-lateral-clima');
      if (lat) lat.textContent = txt;
      var rod = el('pm-tv-rodape-clima');
      if (rod) rod.textContent = txt;
    });
  }

  /* ---------- comunicacao (chamada/mensagem/solicitacoes) ---------- */
  var comFila = [];
  var comSolicitacoes = [];
  var comModo = null;
  var comAtual = null;
  var comVistas = {};
  var comTimerFim = null;
  var comDispositivoId = null;
  var comRestanteSlide = 0;
  var comBox = el('pm-tv-comunicacao');
  var btnSom = el('pm-tv-btn-som');
  var audioCtx = null;
  var somTimer = null;
  var somLiberado = false;
  var vozTimer = null;
  var vozComecou = false;

  function comData(v) {
    if (!v) return null;
    var d = new Date(String(v).replace(' ', 'T'));
    return isNaN(d.getTime()) ? null : d;
  }
  function contemId(lista, id) {
    for (var i = 0; i < lista.length; i++) {
      if (lista[i] && lista[i].id === id) return true;
    }
    return false;
  }
  function processarComunicacao(resposta) {
    if (!resposta) return;
    if (resposta.config) {
      var cfg = dados.config || {};
      for (var k in resposta.config) {
        if (Object.prototype.hasOwnProperty.call(resposta.config, k)) {
          cfg[k] = resposta.config[k];
        }
      }
      dados.config = cfg;
    }
    if (resposta.dispositivo_id) {
      comDispositivoId = parseInt(resposta.dispositivo_id, 10) || comDispositivoId;
    } else if (resposta.dispositivo && resposta.dispositivo.id) {
      comDispositivoId = parseInt(resposta.dispositivo.id, 10) || comDispositivoId;
    }
    var lista = resposta.comunicacao;
    if (!lista || typeof lista.length !== 'number') return;
    var novaSolicitacao = null;
    var agora = new Date().getTime();
    for (var i = 0; i < lista.length; i++) {
      var m = lista[i];
      if (!m || m.id == null || comVistas[m.id]) continue;
      if (comAtual && comAtual.id === m.id) continue;
      if (contemId(comFila, m.id) || contemId(comSolicitacoes, m.id)) continue;
      var expira = comData(m.expira_em);
      if (expira && expira.getTime() <= agora) { comVistas[m.id] = true; continue; }
      if (m.tipo === 'solicitacao_caixa') {
        comSolicitacoes.push(m);
        novaSolicitacao = m;
      } else {
        comFila.push(m);
      }
    }
    comSolicitacoes.sort(function (a, b) {
      var x = String(a.criado_em || '');
      var y = String(b.criado_em || '');
      return x < y ? -1 : (x > y ? 1 : 0);
    });
    comFila.sort(function (a, b) {
      var pa = a.tipo === 'chamada_caixa' ? 0 : 1;
      var pb = b.tipo === 'chamada_caixa' ? 0 : 1;
      if (pa !== pb) return pa - pb;
      var x = String(a.criado_em || '');
      var y = String(b.criado_em || '');
      return x < y ? -1 : (x > y ? 1 : 0);
    });
    if (comModo === 'solicitacoes' && comFila.length &&
        comFila[0].tipo === 'chamada_caixa') {
      pararSom();
      clearTimeout(comTimerFim);
      comModo = null;
      if (comBox) comBox.hidden = true;
    } else if (comAtual && comAtual.tipo !== 'chamada_caixa' &&
        ((comFila.length && comFila[0].tipo === 'chamada_caixa') ||
         comSolicitacoes.length)) {
      pararSom();
      clearTimeout(comTimerFim);
      comFila.unshift(comAtual);
      comAtual = null;
      comModo = null;
      if (comBox) comBox.hidden = true;
    }
    if (comModo === 'solicitacoes') {
      if (novaSolicitacao) mostrarFilaSolicitacoes(novaSolicitacao);
      return;
    }
    if (!comAtual) proximaComunicacao();
  }
  function proximaComunicacao() {
    if (!(comFila.length && comFila[0].tipo === 'chamada_caixa') &&
        comSolicitacoes.length) {
      mostrarFilaSolicitacoes(null);
      return;
    }
    while (comFila.length) {
      var m = comFila.shift();
      var expira = comData(m.expira_em);
      if (expira && expira.getTime() <= new Date().getTime()) {
        comVistas[m.id] = true;
        continue;
      }
      mostrarComunicacao(m);
      return;
    }
  }
  function pausarSlide() {
    comRestanteSlide = Math.max(1000,
      inicioSlide + duracaoSlide - new Date().getTime());
    clearTimeout(timer);
  }
  function mostrarFilaSolicitacoes(nova) {
    if (!comBox) {
      for (var i = 0; i < comSolicitacoes.length; i++) {
        comVistas[comSolicitacoes[i].id] = true;
      }
      comSolicitacoes = [];
      return;
    }
    var agora = new Date().getTime();
    var ativas = [];
    for (var j = 0; j < comSolicitacoes.length; j++) {
      var expira = comData(comSolicitacoes[j].expira_em);
      if (expira && expira.getTime() <= agora) {
        comVistas[comSolicitacoes[j].id] = true;
      } else {
        ativas.push(comSolicitacoes[j]);
      }
    }
    comSolicitacoes = ativas;
    if (!comSolicitacoes.length) {
      comModo = null;
      comBox.hidden = true;
      return;
    }
    var primeiraVez = comModo !== 'solicitacoes';
    comModo = 'solicitacoes';
    comAtual = null;
    comBox.setAttribute('data-tipo', 'solicitacao_caixa');
    var emergencia = false;
    var html = '';
    for (var k = 0; k < comSolicitacoes.length; k++) {
      var m = comSolicitacoes[k];
      var origem = m.origem || {};
      var hora = comData(m.criado_em);
      var horaTxt = hora ? pad(hora.getHours()) + ':' + pad(hora.getMinutes()) : '';
      var ehEmergencia = m.categoria === 'emergencia';
      if (ehEmergencia) emergencia = true;
      html += '<div class="pm-tv-solicitacao-linha' +
        (ehEmergencia ? ' pm-tv-solicitacao-emergencia' : '') + '">' +
        (ehEmergencia ? '<strong>EMERGENCIA</strong> \u00B7 ' : '') +
        '<strong>' + esc(origem.caixa_nome || 'Caixa') + '</strong>' +
        (origem.usuario_nome && !m.exibicao_neutra
          ? ' \u00B7 ' + esc(origem.usuario_nome) : '') +
        ' \u2014 ' + esc(m.exibicao_neutra ? (m.texto || 'Comparecer ao caixa.')
          : (m.motivo || m.texto || 'Solicitacao')) +
        (horaTxt ? ' <span class="pm-tv-solicitacao-hora">' + esc(horaTxt) +
          '</span>' : '') + '</div>';
    }
    el('pm-tv-comunicacao-rotulo').textContent =
      emergencia ? 'Emergencia / supervisoes' : 'Chamadas de supervisor';
    el('pm-tv-comunicacao-titulo').textContent = comSolicitacoes.length +
      (comSolicitacoes.length === 1
        ? ' solicitacao aguardando' : ' solicitacoes aguardando');
    var textoEl = el('pm-tv-comunicacao-texto');
    textoEl.hidden = false;
    textoEl.innerHTML = html;
    el('pm-tv-comunicacao-detalhe').textContent = '';
    esconderAcoesComunicacao();
    if (primeiraVez) pausarSlide();
    comBox.hidden = false;
    for (var n = 0; n < comSolicitacoes.length; n++) {
      confirmarExibida(comSolicitacoes[n]);
    }
    var referencia = nova || comSolicitacoes[comSolicitacoes.length - 1];
    if (nova || primeiraVez) tocarSom(referencia);
    agendarFimComunicacao(referencia, 60);
  }
  function esconderAcoesComunicacao() {
    var acoes = ['confirmar', 'recusar', 'fechar'];
    for (var i = 0; i < acoes.length; i++) {
      var b = el('pm-tv-comunicacao-' + acoes[i]);
      if (b) b.hidden = true;
    }
    var caixaAcoes = el('pm-tv-comunicacao-acoes');
    if (caixaAcoes) caixaAcoes.hidden = true;
  }
  function agendarFimComunicacao(m, padraoSegundos) {
    var duracao = Math.max(5, Math.min(3600,
      parseInt(m.duracao_segundos, 10) || padraoSegundos)) * 1000;
    var expira = comData(m.expira_em);
    if (expira) {
      duracao = Math.min(duracao,
        Math.max(1000, expira.getTime() - new Date().getTime()));
    }
    clearTimeout(comTimerFim);
    comTimerFim = setTimeout(encerrarComunicacao, duracao);
  }
  function mostrarComunicacao(m) {
    if (!comBox) { comVistas[m.id] = true; return; }
    comAtual = m;
    comModo = m.tipo === 'chamada_caixa' ? 'chamada' : 'mensagem';
    var chamada = m.tipo === 'chamada_caixa';
    var sistema = m.tipo === 'notificacao_sistema';
    var origem = m.origem || {};
    comBox.setAttribute('data-tipo', chamada ? 'chamada_caixa'
      : (sistema ? 'notificacao_sistema' : 'mensagem_admin'));
    el('pm-tv-comunicacao-rotulo').textContent = chamada
      ? 'Chamada para o cliente'
      : (sistema ? 'Aviso do sistema' : 'Mensagem do administrador');
    el('pm-tv-comunicacao-titulo').textContent = m.titulo || (chamada
      ? (origem.caixa_nome ? origem.caixa_nome + ' chamando' : 'Caixa chamando')
      : 'Aviso');
    var textoEl = el('pm-tv-comunicacao-texto');
    textoEl.textContent = m.texto || '';
    textoEl.hidden = !m.texto;
    var detalhes = [];
    if (chamada && origem.caixa_nome) detalhes.push(origem.caixa_nome);
    if (chamada && origem.usuario_nome) detalhes.push('Operador: ' + origem.usuario_nome);
    if (!chamada && !sistema && m.motivo) detalhes.push('Motivo: ' + m.motivo);
    if (!chamada && !sistema && m.remetente_nome) detalhes.push('De: ' + m.remetente_nome);
    el('pm-tv-comunicacao-detalhe').textContent = detalhes.join(' \u00B7 ');
    var semConfirmacao = !!(chamada || sistema || m.exige_confirmacao === false ||
      (m.acoes && typeof m.acoes.length === 'number' && m.acoes.length === 0));
    var btnConfirmar = el('pm-tv-comunicacao-confirmar');
    var btnRecusar = el('pm-tv-comunicacao-recusar');
    var btnFechar = el('pm-tv-comunicacao-fechar');
    if (btnConfirmar) { btnConfirmar.hidden = semConfirmacao; btnConfirmar.disabled = false; }
    if (btnRecusar) { btnRecusar.hidden = semConfirmacao || !chamada; btnRecusar.disabled = false; }
    if (btnFechar) { btnFechar.hidden = semConfirmacao || chamada; btnFechar.disabled = false; }
    var caixaAcoes = el('pm-tv-comunicacao-acoes');
    if (caixaAcoes) caixaAcoes.hidden = semConfirmacao;
    pausarSlide();
    comBox.hidden = false;
    confirmarExibida(m);
    tocarSom(m);
    agendarFimComunicacao(m, 30);
  }
  function encerrarComunicacao() {
    var i;
    if (comModo === 'solicitacoes') {
      for (i = 0; i < comSolicitacoes.length; i++) {
        comVistas[comSolicitacoes[i].id] = true;
      }
      comSolicitacoes = [];
    }
    if (comAtual) comVistas[comAtual.id] = true;
    comAtual = null;
    comModo = null;
    clearTimeout(comTimerFim);
    pararSom();
    if (comBox) comBox.hidden = true;
    if (comFila.length || comSolicitacoes.length) {
      proximaComunicacao();
      return;
    }
    inicioSlide = new Date().getTime() -
      Math.max(0, duracaoSlide - comRestanteSlide);
    clearTimeout(timer);
    timer = setTimeout(proximo, comRestanteSlide || duracaoSlide);
  }
  function confirmarExibida(m) {
    if (!m || !attr('url-comunicacao-acao')) return;
    if (publico) {
      postPublico(attr('url-comunicacao-acao'), {
        mensagem_id: m.id, acao: 'exibida', token: tokenTv,
        dispositivo_id: comDispositivoId
      }, function () {});
    } else {
      post(attr('url-comunicacao-acao'), {
        mensagem_id: m.id, acao: 'exibida', dispositivo_id: comDispositivoId
      }, function () {});
    }
  }
  function registrarAcao(acao) {
    if (!comAtual) return;
    if (comAtual.tipo === 'chamada_caixa' ||
        comAtual.tipo === 'solicitacao_caixa' ||
        comAtual.exige_confirmacao === false) return;
    var m = comAtual;
    var acoes = ['confirmar', 'recusar', 'fechar'];
    for (var i = 0; i < acoes.length; i++) {
      var b = el('pm-tv-comunicacao-' + acoes[i]);
      if (b) b.disabled = true;
    }
    if (!attr('url-comunicacao-acao')) { encerrarComunicacao(); return; }
    var concluir = function () { encerrarComunicacao(); };
    if (publico) {
      postPublico(attr('url-comunicacao-acao'), {
        mensagem_id: m.id, acao: acao, token: tokenTv,
        dispositivo_id: comDispositivoId
      }, concluir);
    } else {
      post(attr('url-comunicacao-acao'), {
        mensagem_id: m.id, acao: acao, dispositivo_id: comDispositivoId,
        caixa_id: parseInt(attr('caixa-id'), 10) || null,
        terminal_id: parseInt(attr('terminal-id'), 10) || null
      }, concluir);
    }
  }
  if (comBox) {
    var bc = el('pm-tv-comunicacao-confirmar');
    var br = el('pm-tv-comunicacao-recusar');
    var bf = el('pm-tv-comunicacao-fechar');
    if (bc) bc.onclick = function () { registrarAcao('confirmada'); };
    if (br) br.onclick = function () { registrarAcao('recusada'); };
    if (bf) bf.onclick = function () { registrarAcao('fechada'); };
  }

  /* ---------- som (WebAudio) + voz (speechSynthesis), se houver ---------- */
  /* Pre-carrega as vozes pt-BR: em varios navegadores getVoices() nasce
   * vazio e so enche no voiceschanged; sem isto a 1a fala pode sair na
   * voz padrao (outro idioma) mesmo com lang pt-BR. */
  try {
    if (window.speechSynthesis && speechSynthesis.getVoices) {
      speechSynthesis.getVoices();
      if (speechSynthesis.addEventListener) {
        speechSynthesis.addEventListener('voiceschanged', function () {
          speechSynthesis.getVoices();
        });
      }
    }
  } catch (eVoz) {}
  function garantirAudio() {
    try {
      if (!audioCtx) {
        var AC = window.AudioContext || window.webkitAudioContext;
        if (!AC) return null;
        audioCtx = new AC();
      }
      if (audioCtx.state === 'suspended' && audioCtx.resume) {
        var p = audioCtx.resume();
        if (p && p.catch) p.catch(function () {});
      }
    } catch (e) {
      audioCtx = null;
    }
    somLiberado = !!audioCtx && audioCtx.state === 'running';
    if (btnSom) btnSom.hidden = somLiberado;
    return audioCtx;
  }
  function nota(freq, inicio, duracao, onda, volume) {
    if (!audioCtx) return;
    var osc = audioCtx.createOscillator();
    var ganho = audioCtx.createGain();
    osc.type = onda;
    osc.frequency.value = freq;
    var t = audioCtx.currentTime + inicio;
    ganho.gain.setValueAtTime(0.0001, t);
    ganho.gain.exponentialRampToValueAtTime(Math.max(0.0002, volume), t + 0.02);
    ganho.gain.exponentialRampToValueAtTime(0.0001, t + duracao);
    osc.connect(ganho);
    ganho.connect(audioCtx.destination);
    osc.start(t);
    osc.stop(t + duracao + 0.05);
  }
  function padraoSom(nome, volume) {
    var i;
    if (nome === 'campainha') {
      for (i = 0; i < 8; i++) nota(i % 2 ? 1318 : 1046, i * 0.16, 0.15, 'triangle', volume);
      return 1500;
    }
    if (nome === 'alerta') {
      for (i = 0; i < 3; i++) nota(880, i * 0.32, 0.24, 'sawtooth', volume * 0.7);
      return 1100;
    }
    if (nome === 'suave') {
      nota(660, 0, 0.5, 'sine', volume * 0.8);
      nota(880, 0.28, 0.7, 'sine', volume * 0.8);
      return 1100;
    }
    nota(1568, 0, 0.9, 'sine', volume);
    nota(2093, 0, 0.6, 'sine', volume * 0.45);
    nota(1568, 0.55, 0.9, 'sine', volume);
    nota(2093, 0.55, 0.6, 'sine', volume * 0.45);
    return 1600;
  }
  function vozConfig(m) {
    var cfg = dados.config || {};
    var voz = m.voz || {};
    var chamada = m.tipo === 'chamada_caixa';
    var supervisor = m.tipo === 'solicitacao_caixa' ||
      m.tipo === 'emergencia_caixa';
    var prefixo = supervisor ? 'solicitacao' : 'chamada';
    var ativa = voz.ativa != null ? voz.ativa
      : (m.voz_ativa != null ? m.voz_ativa
        : (chamada ? cfg.chamada_voz_ativa
          : (supervisor ? cfg.solicitacao_voz_ativa
            : cfg.mensagem_voz_ativa)));
    var velocidade = parseFloat(voz.velocidade != null ? voz.velocidade
      : (m.voz_velocidade != null ? m.voz_velocidade
        : cfg[prefixo + '_voz_velocidade']));
    var repetir = parseInt(voz.repetir != null ? voz.repetir
      : (m.voz_repetir != null ? m.voz_repetir
        : cfg[prefixo + '_voz_repetir']), 10);
    return {
      ativa: ativa == null ? false : (!!ativa && ativa !== '0'),
      velocidade: isNaN(velocidade) ? 1 : Math.max(0.5, Math.min(2, velocidade)),
      vezes: isNaN(repetir) || repetir < 1 ? 1 : Math.min(5, repetir),
      nome: trim(voz.nome || m.voz_nome || cfg[prefixo + '_voz_nome'] || '')
    };
  }
  function textoFalado(m) {
    if (m.texto_voz) return m.texto_voz;
    var origem = m.origem || {};
    if (m.tipo === 'chamada_caixa') {
      var quem = origem.caixa_nome ||
        (origem.caixa_id ? 'Caixa ' + origem.caixa_id : 'Caixa');
      var chamado = trim(m.titulo || '');
      if (chamado && chamado !== 'Chamada para atendimento') {
        return chamado + ', por favor, dirija-se ao ' + quem + '. Obrigado!';
      }
      return 'Cliente, por favor, dirija-se ao ' + quem + '. Obrigado!';
    }
    if (m.tipo === 'solicitacao_caixa') {
      return m.exibicao_neutra ? 'Equipe, por favor, comparecer ao caixa.'
        : trim((m.titulo ? m.titulo + '. ' : '') + (m.motivo || m.texto || ''));
    }
    return trim((m.titulo ? m.titulo + '. ' : '') + (m.texto || ''));
  }
  function falar(m, aoTerminar) {
    var vc = vozConfig(m);
    var texto = textoFalado(m);
    if (!vc.ativa || !texto || !window.speechSynthesis ||
        typeof SpeechSynthesisUtterance === 'undefined') {
      if (aoTerminar) aoTerminar(false);
      return;
    }
    try {
      speechSynthesis.cancel();
      var fala = new SpeechSynthesisUtterance(texto);
      fala.lang = 'pt-BR';
      var vozes = speechSynthesis.getVoices ? speechSynthesis.getVoices() : [];
      var escolhida = null;
      var i;
      for (i = 0; i < vozes.length; i++) {
        if (vc.nome && vozes[i].name === vc.nome) { escolhida = vozes[i]; break; }
      }
      if (!escolhida) {
        for (i = 0; i < vozes.length; i++) {
          if (/^pt[-_]BR/i.test(vozes[i].lang || '')) { escolhida = vozes[i]; break; }
        }
      }
      if (!escolhida) {
        for (i = 0; i < vozes.length; i++) {
          if (/^pt/i.test(vozes[i].lang || '')) { escolhida = vozes[i]; break; }
        }
      }
      if (escolhida) fala.voice = escolhida;
      fala.rate = vc.velocidade;
      fala.volume = Math.max(0, Math.min(100,
        m.volume == null ? 100 : parseInt(m.volume, 10) || 0)) / 100;
      vozComecou = false;
      var terminou = false;
      var concluir = function (falou) {
        if (terminou) return;
        terminou = true;
        if (aoTerminar) aoTerminar(falou);
      };
      fala.onstart = function () {
        vozComecou = true;
        if (btnSom && somLiberado) btnSom.hidden = true;
      };
      fala.onend = function () { concluir(true); };
      fala.onerror = function () { concluir(vozComecou); };
      speechSynthesis.speak(fala);
      setTimeout(function () {
        if (!vozComecou && comAtual === m && btnSom) btnSom.hidden = false;
      }, 1500);
      var estimativa = Math.min(60000, 4000 + texto.length * 110 / vc.velocidade);
      setTimeout(function () { concluir(vozComecou); }, estimativa);
    } catch (e) {
      if (aoTerminar) aoTerminar(false);
    }
  }
  function tocarSom(m) {
    pararSom();
    var nome = m.som || 'sino';
    var volume = Math.max(0, Math.min(100,
      m.volume == null ? 80 : parseInt(m.volume, 10) || 0)) / 100 * 0.5;
    var vc = vozConfig(m);
    var temSom = nome !== 'nenhum' && volume > 0 && !!garantirAudio();
    var ciclo = temSom ? padraoSom(nome, volume) : 250;
    if (!vc.ativa) {
      if (temSom && m.repetir) {
        somTimer = setInterval(function () {
          if (!comAtual && comModo !== 'solicitacoes') { pararSom(); return; }
          if (garantirAudio() && somLiberado) padraoSom(nome, volume);
        }, ciclo + 900);
      }
      return;
    }
    var falas = 0;
    var agendarVoz = function () {
      vozTimer = setTimeout(function () {
        if (comAtual !== m && comModo !== 'solicitacoes') return;
        falas++;
        falar(m, function () {
          if (comAtual !== m && comModo !== 'solicitacoes') return;
          if (falas < vc.vezes) {
            vozTimer = setTimeout(function () {
              if (temSom && garantirAudio() && somLiberado) padraoSom(nome, volume);
              agendarVoz();
            }, 1200);
          } else if (temSom && m.repetir) {
            somTimer = setInterval(function () {
              if (!comAtual && comModo !== 'solicitacoes') { pararSom(); return; }
              if (garantirAudio() && somLiberado) padraoSom(nome, volume);
            }, ciclo + 900);
          }
        });
      }, ciclo + 250);
    };
    agendarVoz();
  }
  function pararSom() {
    if (somTimer) { clearInterval(somTimer); somTimer = null; }
    if (vozTimer) { clearTimeout(vozTimer); vozTimer = null; }
    try {
      if (window.speechSynthesis) speechSynthesis.cancel();
    } catch (e) {}
  }
  function gestoLiberaSom() {
    var estavaBloqueado = !somLiberado || (comAtual && !vozComecou);
    garantirAudio();
    if (estavaBloqueado && comAtual) tocarSom(comAtual);
    else if (btnSom && somLiberado && !comAtual) btnSom.hidden = true;
  }
  if (document.addEventListener) {
    document.addEventListener('click', gestoLiberaSom, false);
    document.addEventListener('keydown', gestoLiberaSom, false);
    document.addEventListener('touchstart', gestoLiberaSom, false);
  }
  if (btnSom) {
    btnSom.onclick = function () {
      garantirAudio();
      if (comAtual) { tocarSom(comAtual); return; }
      if (somLiberado) padraoSom('sino', 0.35);
      falar({ tipo: 'mensagem_admin', voz_ativa: true,
        texto: 'Som e voz das chamadas ativados.', volume: 100 }, function () {});
      btnSom.hidden = true;
    };
  }
  var btnFs = el('pm-tv-btn-fullscreen');
  if (btnFs) {
    btnFs.onclick = function () {
      var raiz = document.documentElement;
      try {
        if (document.fullscreenElement || document.webkitFullscreenElement) {
          if (document.exitFullscreen) document.exitFullscreen();
          else if (document.webkitExitFullscreen) document.webkitExitFullscreen();
        } else if (raiz.requestFullscreen) {
          raiz.requestFullscreen();
        } else if (raiz.webkitRequestFullscreen) {
          raiz.webkitRequestFullscreen();
        }
      } catch (e) {}
    };
  }

  /* ---------- partida ---------- */
  if (btnSom) btnSom.hidden = false;
  garantirAudio();
  tickRelogios();
  if (!(publico && !tokenTv)) mostrar();
  else atualizarRegioes();
  carregarClima();
  setInterval(carregarClima, 600000);
  carregar();
  setInterval(carregar, publico ? 30000 : 5000);
})();
