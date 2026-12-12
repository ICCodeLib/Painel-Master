/* PAINEL Master — TV Corporativa · Editor de imagens (tipo Paint)
 * Canvas 2D puro, SEM biblioteca externa (licença: código próprio,
 * MIT, autor Edgar Meireles) — a CSP da base bloqueia CDN, script
 * inline e style=; este arquivo externo versionado (?v=) é a rota.
 * Ferramentas: mover, pincel, borracha, preenchimento (balde),
 * conta-gotas, texto (fontes do sistema), formas; camadas simples
 * (mostrar/ocultar, subir/descer, duplicar, excluir, opacidade,
 * rotação, escala); modelos de banner prontos; importar imagem
 * (arquivo, URL, biblioteca, colar, arrastar); desfazer/refazer;
 * exportar PNG e salvar na biblioteca pela rota de upload existente
 * (ajax_upload, base64, origem=editor — dados sempre pelo Painel).
 */
(function () {
  'use strict';
  var app = document.getElementById('pm-tv-app');
  var canvas = document.getElementById('pm-paint-canvas');
  if (!app || !canvas) return;
  function el(id) { return document.getElementById(id); }
  function esc(v) {
    return String(v == null ? '' : v).replace(/[&<>\"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  var baseUrl = app.dataset.baseUrl || '';
  function resolveMidia(url) {
    url = String(url || '');
    if (!url) return '';
    if (/^(https?:)?\/\//i.test(url) || url.charAt(0) === '/' || /^data:/i.test(url)) return url;
    return baseUrl.replace(/\/?$/, '/') + url.replace(/^\//, '');
  }
  function status(texto) { var s = el('pm-paint-status'); if (s) s.textContent = texto || ''; }

  /* ===== Comunicação (upload) — CSRF serializado, padrão do guia
   * itens 58/60: token regenerado a cada POST; lê o cookie, parse
   * seguro e, num 403 sem JSON, renova pela rota de estado e
   * repete uma vez. Fila própria: o JS principal faz o mesmo, então
   * um token velho de qualquer lado se recupera sozinho. ===== */
  var csrfName = app.dataset.csrfName || '';
  var csrfHash = app.dataset.csrfHash || '';
  function csrfDoCookie() {
    var m = document.cookie.match(/(?:^|; )csrf_cookie_name=([^;]*)/);
    if (m) return decodeURIComponent(m[1]);
    var partes = document.cookie.split(';');
    for (var i = 0; i < partes.length; i++) {
      var par = partes[i].split('=');
      if (/csrf/i.test(par[0]) && par[1]) return decodeURIComponent(par.slice(1).join('='));
    }
    return '';
  }
  function lerJson(r) {
    return r.text().then(function (txt) {
      var j = null;
      try { j = JSON.parse(txt); } catch (e) { /* 403 HTML etc. */ }
      if (j && j.csrf_hash) csrfHash = j.csrf_hash;
      return { status: r.status, json: j };
    });
  }
  var filaPost = Promise.resolve();
  function postUmaVez(url, payload) {
    var doCookie = csrfDoCookie();
    if (doCookie) csrfHash = doCookie;
    var fd = new FormData();
    fd.append(csrfName, csrfHash);
    fd.append('payload', JSON.stringify(payload || {}));
    return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin' }).then(lerJson);
  }
  function post(url, payload) {
    var executar = function () {
      return postUmaVez(url, payload).then(function (res) {
        if (res.json) {
          if (!res.json.ok) throw new Error(res.json.error || 'Falha na comunicação com o Painel.');
          return res.json.data || {};
        }
        return fetch(app.dataset.urlEstado, { credentials: 'same-origin' })
          .then(lerJson)
          .then(function () { return postUmaVez(url, payload); })
          .then(function (res2) {
            if (!res2.json) throw new Error('A base recusou o envio (HTTP ' + res2.status +
              ', sem JSON — token/sessão/permissão). Recarregue a página e tente de novo.');
            if (!res2.json.ok) throw new Error(res2.json.error || 'Falha na comunicação com o Painel.');
            return res2.json.data || {};
          });
      });
    };
    var resultado = filaPost.then(executar, executar);
    filaPost = resultado.then(function () {}, function () {});
    return resultado;
  }

  /* ===== Estado ===== */
  var FONTES = {
    'Rubik, Arial, sans-serif': 'Rubik (tema)',
    'Arial, Helvetica, sans-serif': 'Arial',
    'Helvetica, Arial, sans-serif': 'Helvetica',
    'Verdana, Geneva, sans-serif': 'Verdana',
    'Tahoma, Geneva, sans-serif': 'Tahoma',
    "'Trebuchet MS', Verdana, sans-serif": 'Trebuchet MS',
    "'Segoe UI', Arial, sans-serif": 'Segoe UI',
    'Georgia, serif': 'Georgia',
    "'Times New Roman', Times, serif": 'Times New Roman',
    'Garamond, Georgia, serif': 'Garamond',
    "'Courier New', Courier, monospace": 'Courier New',
    'Impact, "Arial Black", sans-serif': 'Impact',
    '"Arial Black", Arial, sans-serif': 'Arial Black',
    "'Comic Sans MS', 'Comic Sans', cursive": 'Comic Sans',
    'system-ui, sans-serif': 'Sistema'
  };
  var ed = {
    ferramenta: 'mover', camadas: [], sel: -1,
    fundo: { tipo: 'gradiente', cor: '#1e1b4b', cor2: '#db2777' },
    historico: [], futuro: [], arrastando: null, imagens: {}, seq: 0
  };
  function ctx() { return canvas.getContext('2d'); }
  function novaCamada(base) {
    ed.seq += 1;
    base.id = 'c' + Date.now().toString(36) + ed.seq;
    base.visivel = base.visivel !== false;
    base.opacidade = base.opacidade == null ? 100 : base.opacidade;
    base.rotacao = base.rotacao || 0;
    return base;
  }

  /* ===== Histórico (desfazer/refazer) ===== */
  function serializar() {
    return JSON.stringify({
      w: canvas.width, h: canvas.height, fundo: ed.fundo, sel: ed.sel,
      camadas: ed.camadas.map(function (c) {
        var copia = {};
        Object.keys(c).forEach(function (k) { if (k.charAt(0) !== '_') copia[k] = c[k]; });
        if (c.tipo === 'desenho' && c._canvas) {
          try { copia.src = c._canvas.toDataURL('image/png'); } catch (e) { copia.src = ''; }
        }
        return copia;
      })
    });
  }
  function registrar() {
    try {
      ed.historico.push(serializar());
      if (ed.historico.length > 40) ed.historico.shift();
      ed.futuro = [];
      sincronizarBotoesHistorico();
    } catch (e) { /* desenho grande demais p/ histórico: segue sem */ }
  }
  function restaurar(json) {
    var d = JSON.parse(json);
    canvas.width = d.w; canvas.height = d.h;
    ed.fundo = d.fundo || ed.fundo;
    ed.camadas = (d.camadas || []).map(function (c) { return prepararCamada(c); });
    ed.sel = Math.min(d.sel == null ? -1 : d.sel, ed.camadas.length - 1);
    sincronizarFundo(); desenhar(); renderCamadas(); syncProps();
  }
  function prepararCamada(c) {
    if (c.tipo === 'imagem') carregarImagem(c);
    if (c.tipo === 'desenho') {
      c._canvas = document.createElement('canvas');
      c._canvas.width = canvas.width; c._canvas.height = canvas.height;
      if (c.src) {
        var img = new Image();
        img.onload = function () {
          c._canvas.getContext('2d').drawImage(img, 0, 0);
          desenhar();
        };
        img.src = c.src;
      }
    }
    return c;
  }
  function desfazer() {
    if (!ed.historico.length) return;
    ed.futuro.push(serializar());
    restaurar(ed.historico.pop());
    sincronizarBotoesHistorico(); status('Desfeito.');
  }
  function refazer() {
    if (!ed.futuro.length) return;
    ed.historico.push(serializar());
    restaurar(ed.futuro.pop());
    sincronizarBotoesHistorico(); status('Refeito.');
  }
  function sincronizarBotoesHistorico() {
    el('pm-paint-desfazer').disabled = !ed.historico.length;
    el('pm-paint-refazer').disabled = !ed.futuro.length;
  }

  /* ===== Renderização ===== */
  function fonteCss(c) {
    return (c.italico ? 'italic ' : '') + (c.negrito === false ? '400 ' : '800 ') +
      c.tamanho + 'px ' + (c.fonte || 'Rubik, Arial, sans-serif');
  }
  function medirTexto(c, g) {
    g.font = fonteCss(c);
    var linhas = String(c.texto || '').split('\n');
    var w = 0;
    linhas.forEach(function (l) { w = Math.max(w, g.measureText(l).width); });
    return { w: Math.max(40, w), h: Math.max(30, linhas.length * c.tamanho * 1.18), linhas: linhas };
  }
  function caminhoForma(g, forma, w, h) {
    var x = -w / 2, y = -h / 2;
    g.beginPath();
    if (forma === 'elipse') {
      g.ellipse(0, 0, Math.abs(w) / 2, Math.abs(h) / 2, 0, 0, Math.PI * 2);
    } else if (forma === 'triangulo') {
      g.moveTo(0, y); g.lineTo(x + w, y + h); g.lineTo(x, y + h); g.closePath();
    } else if (forma === 'losango') {
      g.moveTo(0, y); g.lineTo(x + w, 0); g.lineTo(0, y + h); g.lineTo(x, 0); g.closePath();
    } else if (forma === 'seta') {
      var cab = Math.min(Math.abs(w) * 0.38, Math.abs(h) * 1.1);
      var meio = h * 0.22;
      g.moveTo(x, -meio); g.lineTo(x + w - cab, -meio); g.lineTo(x + w - cab, y);
      g.lineTo(x + w, 0); g.lineTo(x + w - cab, y + h); g.lineTo(x + w - cab, meio);
      g.lineTo(x, meio); g.closePath();
    } else if (forma === 'estrela') {
      for (var i = 0; i < 10; i++) {
        var raio = i % 2 === 0 ? 0.5 : 0.21;
        var ang = -Math.PI / 2 + i * Math.PI / 5;
        var px = Math.cos(ang) * w * raio, py = Math.sin(ang) * h * raio;
        if (i === 0) g.moveTo(px, py); else g.lineTo(px, py);
      }
      g.closePath();
    } else if (forma === 'arredondado' || forma === 'faixa') {
      var r = Math.min(forma === 'faixa' ? h / 2 : 36, Math.abs(w) / 2, Math.abs(h) / 2);
      if (g.roundRect) g.roundRect(x, y, w, h, r); else g.rect(x, y, w, h);
    } else { /* retangulo */
      g.rect(x, y, w, h);
    }
  }
  function desenharEm(g, W, H, comSelecao) {
    g.clearRect(0, 0, W, H);
    if (ed.fundo.tipo === 'cor') { g.fillStyle = ed.fundo.cor; g.fillRect(0, 0, W, H); }
    else if (ed.fundo.tipo === 'gradiente') {
      var grad = g.createLinearGradient(0, 0, W, H);
      grad.addColorStop(0, ed.fundo.cor); grad.addColorStop(1, ed.fundo.cor2);
      g.fillStyle = grad; g.fillRect(0, 0, W, H);
    }
    ed.camadas.forEach(function (c, i) {
      if (c.visivel === false) return;
      g.save();
      g.globalAlpha = (c.opacidade == null ? 100 : c.opacidade) / 100;
      if (c.tipo === 'desenho') {
        if (c._canvas) g.drawImage(c._canvas, 0, 0, W, H);
      } else {
        g.translate(c.x, c.y);
        g.rotate((c.rotacao || 0) * Math.PI / 180);
        if (c.sombra) { g.shadowColor = 'rgba(0,0,0,.55)'; g.shadowBlur = 18; g.shadowOffsetY = 6; }
        if (c.tipo === 'imagem') {
          var img = ed.imagens[c.src];
          if (img && img.complete && img.naturalWidth) g.drawImage(img, -c.w / 2, -c.h / 2, c.w, c.h);
          else { g.strokeStyle = '#999'; g.setLineDash([10, 8]); g.strokeRect(-c.w / 2, -c.h / 2, c.w, c.h); }
        } else if (c.tipo === 'texto') {
          var m = medirTexto(c, g);
          g.font = fonteCss(c);
          g.textAlign = c.alinhamento || 'center';
          g.textBaseline = 'middle';
          var tx = c.alinhamento === 'left' ? -m.w / 2 : (c.alinhamento === 'right' ? m.w / 2 : 0);
          m.linhas.forEach(function (linha, li) {
            var ly = (li - (m.linhas.length - 1) / 2) * c.tamanho * 1.18;
            if (c.contorno) {
              g.lineWidth = Math.max(1, c.contornoLargura || Math.round(c.tamanho / 14));
              g.strokeStyle = c.contornoCor || '#000000';
              g.lineJoin = 'round';
              g.strokeText(linha, tx, ly);
            }
            g.fillStyle = c.cor || '#ffffff';
            g.fillText(linha, tx, ly);
          });
        } else if (c.tipo === 'forma') {
          if (c.forma === 'linha') {
            g.strokeStyle = c.cor || '#ffffff';
            g.lineWidth = c.espessura || 10;
            g.lineCap = 'round';
            g.beginPath(); g.moveTo(-c.w / 2, -c.h / 2); g.lineTo(c.w / 2, c.h / 2); g.stroke();
          } else {
            caminhoForma(g, c.forma, c.w, c.h);
            if (c.preencher !== false) { g.fillStyle = c.cor || '#F37338'; g.fill(); }
            if (c.contornoForma) {
              g.strokeStyle = c.cor2 || '#ffffff';
              g.lineWidth = c.espessura || 8;
              g.lineJoin = 'round';
              g.stroke();
            }
          }
        }
      }
      g.restore();
      if (comSelecao && i === ed.sel && c.tipo !== 'desenho') {
        var bw = c.w, bh = c.h;
        if (c.tipo === 'texto') { var mm = medirTexto(c, g); bw = mm.w; bh = mm.h; }
        g.save();
        g.translate(c.x, c.y);
        g.rotate((c.rotacao || 0) * Math.PI / 180);
        g.strokeStyle = '#F37338'; g.lineWidth = Math.max(2, W / 480);
        g.setLineDash([14, 10]);
        g.strokeRect(-bw / 2 - 8, -bh / 2 - 8, bw + 16, bh + 16);
        g.restore();
      }
    });
  }
  function desenhar() { desenharEm(ctx(), canvas.width, canvas.height, true); }
  function carregarImagem(c) {
    if (ed.imagens[c.src]) return;
    var img = new Image();
    if (!/^data:/.test(c.src)) img.crossOrigin = 'anonymous';
    img.onload = function () { desenhar(); };
    img.onerror = function () {
      status('Não consegui carregar a imagem (URL/CORS). Baixe e importe o arquivo.');
    };
    ed.imagens[c.src] = img;
    img.src = c.src;
  }

  /* ===== Camadas: lista e propriedades ===== */
  function nomeCamada(c) {
    if (c.nome) return c.nome;
    if (c.tipo === 'texto') return 'Texto: ' + String(c.texto || '').slice(0, 30);
    if (c.tipo === 'imagem') return 'Imagem';
    if (c.tipo === 'desenho') return 'Desenho livre';
    var nomes = { retangulo: 'Retângulo', arredondado: 'Retângulo arredondado',
      faixa: 'Faixa/banner', elipse: 'Elipse/círculo', triangulo: 'Triângulo',
      losango: 'Losango', seta: 'Seta', estrela: 'Estrela', linha: 'Linha' };
    return nomes[c.forma] || 'Forma';
  }
  function renderCamadas() {
    var box = el('pm-paint-camadas');
    if (!box) return;
    if (!ed.camadas.length) {
      box.innerHTML = '<p class="pm-tv-muted">Sem camadas. Aplique um modelo ou adicione texto, forma, imagem ou desenho.</p>';
      return;
    }
    box.innerHTML = ed.camadas.map(function (c, i) {
      return '<div class="pm-paint-camada' + (i === ed.sel ? ' sel' : '') +
        (c.visivel === false ? ' oculta' : '') + '">' +
        '<button type="button" class="pm-paint-camada-nome" data-paint-sel="' + i + '" title="Selecionar camada">' +
        (i + 1) + '. ' + esc(nomeCamada(c)) + '</button>' +
        '<button type="button" class="pm-paint-mini" data-paint-visivel="' + i + '" title="' +
        (c.visivel === false ? 'Mostrar camada' : 'Ocultar camada') + '" aria-label="' +
        (c.visivel === false ? 'Mostrar' : 'Ocultar') + ' camada ' + (i + 1) + '">' +
        (c.visivel === false ? '○' : '●') + '</button>' +
        '<button type="button" class="pm-paint-mini" data-paint-cima="' + i + '" title="Subir camada" aria-label="Subir camada ' + (i + 1) + '"' +
        (i === ed.camadas.length - 1 ? ' disabled' : '') + '>↑</button>' +
        '<button type="button" class="pm-paint-mini" data-paint-baixo="' + i + '" title="Descer camada" aria-label="Descer camada ' + (i + 1) + '"' +
        (i === 0 ? ' disabled' : '') + '>↓</button></div>';
    }).reverse().join('');
  }
  function selecionada() { return ed.camadas[ed.sel] || null; }
  function selecionar(i) {
    ed.sel = i;
    desenhar(); renderCamadas(); syncProps();
  }
  function syncProps() {
    var c = selecionada();
    el('pm-paint-sem-camada').hidden = !!c;
    el('pm-paint-props').hidden = !c;
    if (!c) return;
    el('pm-paint-camada-nome').value = c.nome || '';
    var ehTexto = c.tipo === 'texto';
    el('pm-paint-texto-wrap').hidden = !ehTexto;
    el('pm-paint-chroma-wrap').hidden = c.tipo !== 'imagem';
    if (ehTexto) {
      el('pm-paint-texto').value = c.texto || '';
      el('pm-paint-fonte').value = c.fonte || 'Rubik, Arial, sans-serif';
      el('pm-paint-fonte-tamanho').value = c.tamanho || 90;
      el('pm-paint-negrito').setAttribute('aria-pressed', c.negrito === false ? 'false' : 'true');
      el('pm-paint-italico').setAttribute('aria-pressed', c.italico ? 'true' : 'false');
      el('pm-paint-alinhamento').value = c.alinhamento || 'center';
      el('pm-paint-contorno').checked = !!c.contorno;
      el('pm-paint-contorno-cor').value = c.contornoCor || '#000000';
    }
    el('pm-paint-camada-cor').value = c.cor || '#ffffff';
    el('pm-paint-camada-cor2').value = c.cor2 || '#ffffff';
    el('pm-paint-escala').value = c.escala == null ? 100 : c.escala;
    el('pm-paint-rotacao').value = c.rotacao || 0;
    el('pm-paint-opacidade').value = c.opacidade == null ? 100 : c.opacidade;
    el('pm-paint-sombra').checked = !!c.sombra;
    el('pm-paint-escala').disabled = c.tipo === 'desenho';
    el('pm-paint-rotacao').disabled = c.tipo === 'desenho';
  }
  function adicionar(camada) {
    registrar();
    ed.camadas.push(prepararCamada(novaCamada(camada)));
    selecionar(ed.camadas.length - 1);
    return ed.camadas[ed.camadas.length - 1];
  }
  /* Rasteriza imagem/forma selecionada p/ borracha, balde e chroma. */
  function rasterizar(c) {
    /* Quem chama já registrou o histórico (um passo só no desfazer). */
    var nova = adicionarSemRegistrar({ tipo: 'desenho', nome: nomeCamada(c) + ' (editável)',
      x: canvas.width / 2, y: canvas.height / 2, w: canvas.width, h: canvas.height });
    var g = nova._canvas.getContext('2d');
    g.save();
    g.globalAlpha = (c.opacidade == null ? 100 : c.opacidade) / 100;
    g.translate(c.x, c.y);
    g.rotate((c.rotacao || 0) * Math.PI / 180);
    if (c.tipo === 'imagem') {
      var img = ed.imagens[c.src];
      if (img && img.complete && img.naturalWidth) g.drawImage(img, -c.w / 2, -c.h / 2, c.w, c.h);
    } else if (c.tipo === 'forma' && c.forma !== 'linha') {
      caminhoForma(g, c.forma, c.w, c.h);
      if (c.preencher !== false) { g.fillStyle = c.cor || '#F37338'; g.fill(); }
      if (c.contornoForma) { g.strokeStyle = c.cor2 || '#fff'; g.lineWidth = c.espessura || 8; g.stroke(); }
    }
    g.restore();
    /* Remove a original (a rasterizada ocupa o topo; ordem simples). */
    var idx = ed.camadas.indexOf(c);
    if (idx >= 0) ed.camadas.splice(idx, 1);
    selecionar(ed.camadas.indexOf(nova));
    return nova;
  }

  /* ===== Ferramentas no canvas ===== */
  function posicao(ev) {
    var r = canvas.getBoundingClientRect();
    return {
      x: (ev.clientX - r.left) * canvas.width / r.width,
      y: (ev.clientY - r.top) * canvas.height / r.height
    };
  }
  function corPrimaria() { return el('pm-paint-cor').value; }
  function corSecundaria() { return el('pm-paint-cor2').value; }
  function espessura() { return parseInt(el('pm-paint-espessura').value, 10) || 8; }
  function tracar(g, de, para, apagar) {
    g.save();
    if (apagar) g.globalCompositeOperation = 'destination-out';
    else {
      g.strokeStyle = corPrimaria();
      g.globalAlpha = (parseInt(el('pm-paint-pincel-opacidade').value, 10) || 100) / 100;
    }
    g.lineWidth = espessura();
    g.lineCap = el('pm-paint-pincel-forma').value === 'quadrado' ? 'square' : 'round';
    g.lineJoin = 'round';
    g.beginPath(); g.moveTo(de.x, de.y); g.lineTo(para.x, para.y); g.stroke();
    g.restore();
  }
  function hexParaRgba(hex, alfa) {
    var n = parseInt(String(hex).replace('#', ''), 16);
    return [(n >> 16) & 255, (n >> 8) & 255, n & 255, alfa == null ? 255 : alfa];
  }
  /* Preenchimento (balde): flood fill por pilha com tolerância. */
  function preencher(camada, px, py) {
    var g = camada._canvas.getContext('2d');
    var W = camada._canvas.width, H = camada._canvas.height;
    px = Math.floor(px); py = Math.floor(py);
    if (px < 0 || py < 0 || px >= W || py >= H) return;
    var img = g.getImageData(0, 0, W, H);
    var dados = img.data;
    var alfa = Math.round((parseInt(el('pm-paint-pincel-opacidade').value, 10) || 100) * 2.55);
    var nova = hexParaRgba(corPrimaria(), alfa);
    var tol = parseInt(el('pm-paint-tolerancia').value, 10) || 32;
    var i0 = (py * W + px) * 4;
    var alvo = [dados[i0], dados[i0 + 1], dados[i0 + 2], dados[i0 + 3]];
    if (Math.abs(alvo[0] - nova[0]) <= 2 && Math.abs(alvo[1] - nova[1]) <= 2 &&
        Math.abs(alvo[2] - nova[2]) <= 2 && Math.abs(alvo[3] - nova[3]) <= 2) return;
    function parecido(i) {
      return Math.abs(dados[i] - alvo[0]) <= tol && Math.abs(dados[i + 1] - alvo[1]) <= tol &&
        Math.abs(dados[i + 2] - alvo[2]) <= tol && Math.abs(dados[i + 3] - alvo[3]) <= tol;
    }
    var pilha = [[px, py]];
    var visitado = new Uint8Array(W * H);
    while (pilha.length) {
      var p = pilha.pop();
      var x = p[0], y = p[1];
      if (x < 0 || y < 0 || x >= W || y >= H) continue;
      var idx = y * W + x;
      if (visitado[idx]) continue;
      visitado[idx] = 1;
      var i = idx * 4;
      if (!parecido(i)) continue;
      dados[i] = nova[0]; dados[i + 1] = nova[1]; dados[i + 2] = nova[2]; dados[i + 3] = nova[3];
      pilha.push([x + 1, y], [x - 1, y], [x, y + 1], [x, y - 1]);
    }
    g.putImageData(img, 0, 0);
  }
  function camadaNoPonto(p) {
    var g = ctx();
    for (var i = ed.camadas.length - 1; i >= 0; i--) {
      var c = ed.camadas[i];
      if (c.visivel === false || c.tipo === 'desenho') continue;
      var bw = c.w, bh = c.h;
      if (c.tipo === 'texto') { var m = medirTexto(c, g); bw = m.w; bh = m.h; }
      var dx = p.x - c.x, dy = p.y - c.y;
      var ang = -(c.rotacao || 0) * Math.PI / 180;
      var lx = dx * Math.cos(ang) - dy * Math.sin(ang);
      var ly = dx * Math.sin(ang) + dy * Math.cos(ang);
      if (Math.abs(lx) <= bw / 2 + 10 && Math.abs(ly) <= bh / 2 + 10) return i;
    }
    return -1;
  }
  canvas.addEventListener('pointerdown', function (ev) {
    ev.preventDefault();
    canvas.setPointerCapture(ev.pointerId);
    var p = posicao(ev);
    var f = ed.ferramenta;
    if (f === 'conta-gotas') {
      var fora = document.createElement('canvas');
      fora.width = canvas.width; fora.height = canvas.height;
      desenharEm(fora.getContext('2d'), fora.width, fora.height, false);
      try {
        var px = fora.getContext('2d').getImageData(
          Math.max(0, Math.min(canvas.width - 1, Math.floor(p.x))),
          Math.max(0, Math.min(canvas.height - 1, Math.floor(p.y))), 1, 1).data;
        var hex = '#' + [px[0], px[1], px[2]].map(function (v) {
          return ('0' + v.toString(16)).slice(-2);
        }).join('');
        el('pm-paint-cor').value = hex;
        var c0 = selecionada();
        if (c0 && c0.tipo !== 'desenho') { registrar(); c0.cor = hex; desenhar(); syncProps(); }
        status('Cor capturada: ' + hex);
      } catch (e) { status('Conta-gotas bloqueado por imagem externa (CORS).'); }
      return;
    }
    if (f === 'texto') {
      adicionarTexto(p.x, p.y);
      el('pm-paint-texto').focus();
      el('pm-paint-texto').select();
      return;
    }
    if (f === 'pincel' || f === 'borracha') {
      var alvo = selecionada();
      var camada;
      if (f === 'borracha' && alvo && (alvo.tipo === 'imagem' || alvo.tipo === 'forma')) {
        registrar();
        camada = rasterizar(alvo);
      } else {
        registrar();
        camada = camadaDesenhoSemRegistrar();
      }
      ed.arrastando = { tipo: f, camada: camada, ultimo: p };
      tracar(camada._canvas.getContext('2d'), p, p, f === 'borracha');
      desenhar();
      return;
    }
    if (f === 'preenchimento') {
      var sel = selecionada();
      registrar();
      var camadaF = (sel && (sel.tipo === 'imagem' || sel.tipo === 'forma'))
        ? rasterizar(sel) : camadaDesenhoSemRegistrar();
      preencher(camadaF, p.x, p.y);
      desenhar(); renderCamadas(); syncProps();
      status('Área preenchida com ' + corPrimaria() + '.');
      return;
    }
    if (f === 'forma') {
      registrar();
      var forma = el('pm-paint-forma-tipo').value;
      var nova = adicionarSemRegistrar({
        tipo: 'forma', forma: forma, x: p.x, y: p.y, w: 4, h: 4,
        cor: corPrimaria(), cor2: corSecundaria(),
        preencher: el('pm-paint-forma-preencher').checked,
        contornoForma: el('pm-paint-forma-contorno').checked,
        espessura: Math.max(2, Math.round(espessura() / 2)), escala: 100, sombra: false
      });
      ed.arrastando = { tipo: 'forma', camada: nova, inicio: p };
      return;
    }
    /* mover */
    var idx = camadaNoPonto(p);
    if (idx >= 0) {
      selecionar(idx);
      var c = ed.camadas[idx];
      registrar();
      ed.arrastando = { tipo: 'mover', camada: c, dx: p.x - c.x, dy: p.y - c.y, moveu: false };
    } else {
      selecionar(-1);
    }
  });
  /* Variantes sem registrar: quem chamou já registrou o histórico. */
  function adicionarSemRegistrar(camada) {
    ed.camadas.push(prepararCamada(novaCamada(camada)));
    selecionar(ed.camadas.length - 1);
    return ed.camadas[ed.camadas.length - 1];
  }
  function camadaDesenhoSemRegistrar() {
    var c = selecionada();
    if (c && c.tipo === 'desenho' && c.visivel !== false) return c;
    return adicionarSemRegistrar({ tipo: 'desenho', nome: 'Desenho livre',
      x: canvas.width / 2, y: canvas.height / 2, w: canvas.width, h: canvas.height });
  }
  canvas.addEventListener('pointermove', function (ev) {
    if (!ed.arrastando) return;
    var p = posicao(ev);
    var a = ed.arrastando;
    if (a.tipo === 'pincel' || a.tipo === 'borracha') {
      tracar(a.camada._canvas.getContext('2d'), a.ultimo, p, a.tipo === 'borracha');
      a.ultimo = p;
      desenhar();
    } else if (a.tipo === 'forma') {
      a.camada.x = (a.inicio.x + p.x) / 2;
      a.camada.y = (a.inicio.y + p.y) / 2;
      a.camada.w = Math.max(4, Math.abs(p.x - a.inicio.x));
      a.camada.h = a.camada.forma === 'linha'
        ? (p.y - a.inicio.y) : Math.max(4, Math.abs(p.y - a.inicio.y));
      if (a.camada.forma === 'linha') a.camada.w = p.x - a.inicio.x;
      desenhar();
    } else if (a.tipo === 'mover') {
      a.camada.x = Math.round(p.x - a.dx);
      a.camada.y = Math.round(p.y - a.dy);
      a.moveu = true;
      desenhar();
    }
  });
  function fimArrasto() {
    if (!ed.arrastando) return;
    var a = ed.arrastando;
    ed.arrastando = null;
    if (a.tipo === 'mover' && !a.moveu) {
      /* Clique sem arrastar não polui o histórico. */
      ed.historico.pop(); sincronizarBotoesHistorico();
    }
    if (a.tipo === 'forma' && Math.abs(a.camada.w) < 12 && Math.abs(a.camada.h) < 12) {
      a.camada.w = Math.round(canvas.width * 0.32);
      a.camada.h = Math.round(canvas.height * 0.2);
    }
    desenhar(); renderCamadas(); syncProps();
  }
  canvas.addEventListener('pointerup', fimArrasto);
  canvas.addEventListener('pointercancel', fimArrasto);

  /* ===== Adicionar texto / imagem ===== */
  function adicionarTexto(x, y, texto, tamanho) {
    return adicionar({
      tipo: 'texto', texto: texto || 'Texto do banner',
      x: x == null ? canvas.width / 2 : x, y: y == null ? canvas.height / 2 : y,
      w: 600, h: 120, tamanho: tamanho || parseInt(el('pm-paint-fonte-tamanho').value, 10) || 90,
      fonte: el('pm-paint-fonte').value, cor: corPrimaria(), negrito: true, italico: false,
      alinhamento: 'center', contorno: true, contornoCor: '#000000', sombra: true, escala: 100
    });
  }
  function adicionarImagem(src, nome, natW, natH) {
    var escala = Math.min(canvas.width * 0.82 / (natW || canvas.width),
      canvas.height * 0.82 / (natH || canvas.height), 1);
    var w = Math.round((natW || canvas.width) * escala);
    var h = Math.round((natH || canvas.height) * escala);
    var c = adicionar({ tipo: 'imagem', src: src, nome: nome || 'Imagem',
      x: canvas.width / 2, y: canvas.height / 2, w: w, h: h,
      baseW: w, baseH: h, escala: 100, sombra: false });
    status('Imagem adicionada como camada. Arraste com a ferramenta Mover.');
    return c;
  }
  function importarSrc(src, nome) {
    var img = new Image();
    if (!/^data:/.test(src)) img.crossOrigin = 'anonymous';
    img.onload = function () {
      ed.imagens[src] = img;
      adicionarImagem(src, nome, img.naturalWidth, img.naturalHeight);
    };
    img.onerror = function () {
      status('Não consegui importar essa imagem (URL/CORS). Baixe o arquivo e importe pelo aparelho.');
    };
    img.src = src;
  }
  function importarArquivo(arquivo) {
    if (!arquivo || !/^image\//.test(arquivo.type)) {
      status('Escolha um arquivo de imagem (JPG, PNG, GIF ou WebP).');
      return;
    }
    var leitor = new FileReader();
    leitor.onload = function () { importarSrc(String(leitor.result), arquivo.name); };
    leitor.readAsDataURL(arquivo);
  }

  /* ===== Modelos de banner prontos (camadas editáveis) ===== */
  function camadaTextoModelo(texto, x, y, tamanho, cor, fonte) {
    return novaCamada({ tipo: 'texto', texto: texto, x: x, y: y, w: 900, h: 140,
      tamanho: tamanho, fonte: fonte || 'Rubik, Arial, sans-serif', cor: cor,
      negrito: true, italico: false, alinhamento: 'center', contorno: false,
      contornoCor: '#000000', sombra: true, escala: 100 });
  }
  function camadaFormaModelo(forma, x, y, w, h, cor, cor2) {
    return novaCamada({ tipo: 'forma', forma: forma, x: x, y: y, w: w, h: h,
      cor: cor, cor2: cor2 || '#ffffff', preencher: true, contornoForma: false,
      espessura: 8, escala: 100, sombra: false });
  }
  var MODELOS = {
    promocao: function (W, H) {
      return { fundo: { tipo: 'gradiente', cor: '#7c2d12', cor2: '#db2777' }, camadas: [
        camadaFormaModelo('faixa', W / 2, H * 0.16, W * 0.62, H * 0.14, '#facc15'),
        camadaTextoModelo('PROMOÇÃO', W / 2, H * 0.16, Math.round(H * 0.085), '#7c2d12', 'Impact, "Arial Black", sans-serif'),
        camadaTextoModelo('Até 50% OFF', W / 2, H * 0.45, Math.round(H * 0.17), '#ffffff'),
        camadaTextoModelo('em produtos selecionados', W / 2, H * 0.63, Math.round(H * 0.06), '#ffe4e6'),
        camadaFormaModelo('faixa', W / 2, H * 0.84, W * 0.5, H * 0.13, '#ffffff'),
        camadaTextoModelo('Aproveite hoje!', W / 2, H * 0.84, Math.round(H * 0.065), '#be123c')
      ] };
    },
    novidade: function (W, H) {
      return { fundo: { tipo: 'gradiente', cor: '#0f172a', cor2: '#2563eb' }, camadas: [
        camadaFormaModelo('estrela', W * 0.85, H * 0.2, H * 0.3, H * 0.3, '#facc15'),
        camadaTextoModelo('NOVIDADE', W / 2, H * 0.3, Math.round(H * 0.14), '#ffffff'),
        camadaTextoModelo('Chegou o que você esperava', W / 2, H * 0.5, Math.round(H * 0.065), '#bfdbfe'),
        camadaFormaModelo('arredondado', W / 2, H * 0.74, W * 0.44, H * 0.15, '#38bdf8'),
        camadaTextoModelo('Confira na loja', W / 2, H * 0.74, Math.round(H * 0.065), '#082f49')
      ] };
    },
    preco: function (W, H) {
      return { fundo: { tipo: 'cor', cor: '#14532d', cor2: '#14532d' }, camadas: [
        camadaTextoModelo('OFERTA DO DIA', W / 2, H * 0.18, Math.round(H * 0.08), '#bbf7d0'),
        camadaFormaModelo('elipse', W / 2, H * 0.52, H * 0.62, H * 0.62, '#facc15'),
        camadaTextoModelo('R$ 99,90', W / 2, H * 0.5, Math.round(H * 0.13), '#14532d', 'Impact, "Arial Black", sans-serif'),
        camadaTextoModelo('à vista no Pix', W / 2, H * 0.62, Math.round(H * 0.05), '#713f12'),
        camadaTextoModelo('Enquanto durar o estoque', W / 2, H * 0.9, Math.round(H * 0.05), '#dcfce7')
      ] };
    },
    horario: function (W, H) {
      return { fundo: { tipo: 'gradiente', cor: '#1e3a8a', cor2: '#0ea5e9' }, camadas: [
        camadaTextoModelo('Horário de funcionamento', W / 2, H * 0.24, Math.round(H * 0.09), '#ffffff', 'Georgia, serif'),
        camadaFormaModelo('linha', W / 2, H * 0.36, W * 0.5, 0, '#facc15'),
        camadaTextoModelo('Segunda a sábado · 8h às 18h', W / 2, H * 0.52, Math.round(H * 0.07), '#e0f2fe'),
        camadaTextoModelo('Domingo · 8h às 12h', W / 2, H * 0.66, Math.round(H * 0.07), '#e0f2fe')
      ] };
    },
    aviso: function (W, H) {
      return { fundo: { tipo: 'cor', cor: '#fef3c7', cor2: '#fef3c7' }, camadas: [
        camadaFormaModelo('triangulo', W / 2, H * 0.24, H * 0.3, H * 0.26, '#f59e0b'),
        camadaTextoModelo('!', W / 2, H * 0.28, Math.round(H * 0.13), '#78350f'),
        camadaTextoModelo('AVISO', W / 2, H * 0.5, Math.round(H * 0.11), '#92400e'),
        camadaTextoModelo('Escreva aqui o recado para os clientes', W / 2, H * 0.68, Math.round(H * 0.055), '#451a03')
      ] };
    },
    boasvindas: function (W, H) {
      return { fundo: { tipo: 'gradiente', cor: '#312e81', cor2: '#7c3aed' }, camadas: [
        camadaTextoModelo('Seja bem-vindo!', W / 2, H * 0.38, Math.round(H * 0.13), '#ffffff', 'Georgia, serif'),
        camadaTextoModelo('Obrigado pela preferência', W / 2, H * 0.56, Math.round(H * 0.06), '#ddd6fe'),
        camadaFormaModelo('faixa', W / 2, H * 0.78, W * 0.36, H * 0.1, '#f37338'),
        camadaTextoModelo('Volte sempre', W / 2, H * 0.78, Math.round(H * 0.05), '#ffffff')
      ] };
    }
  };
  function aplicarModelo(chave) {
    var fabrica = MODELOS[chave];
    if (!fabrica) return;
    if (ed.camadas.length && !window.confirm(
      'Aplicar o modelo substitui as camadas atuais (dá para desfazer). Continuar?')) return;
    registrar();
    var modelo = fabrica(canvas.width, canvas.height);
    ed.fundo = modelo.fundo;
    ed.camadas = modelo.camadas.map(prepararCamada);
    ed.sel = ed.camadas.length - 1;
    sincronizarFundo(); desenhar(); renderCamadas(); syncProps();
    status('Modelo aplicado — clique nos textos para editar.');
  }

  /* ===== Formato e fundo ===== */
  function sincronizarFundo() {
    el('pm-paint-fundo-tipo').value = ed.fundo.tipo;
    el('pm-paint-fundo-cor').value = ed.fundo.cor;
    el('pm-paint-fundo-cor2').value = ed.fundo.cor2;
    var formato = canvas.width + 'x' + canvas.height;
    var sel = el('pm-paint-formato');
    if ([].some.call(sel.options, function (o) { return o.value === formato; })) sel.value = formato;
    el('pm-paint-largura').value = canvas.width;
    el('pm-paint-altura').value = canvas.height;
  }
  function redimensionar(w, h) {
    w = Math.max(64, Math.min(3840, Math.round(w) || 1920));
    h = Math.max(64, Math.min(3840, Math.round(h) || 1080));
    if (w === canvas.width && h === canvas.height) return;
    registrar();
    var sx = w / canvas.width, sy = h / canvas.height;
    ed.camadas.forEach(function (c) {
      if (c.tipo === 'desenho' && c._canvas) {
        var novo = document.createElement('canvas');
        novo.width = w; novo.height = h;
        novo.getContext('2d').drawImage(c._canvas, 0, 0, w, h);
        c._canvas = novo; c.w = w; c.h = h; c.x = w / 2; c.y = h / 2;
      } else {
        c.x = Math.round(c.x * sx); c.y = Math.round(c.y * sy);
        c.w = Math.round(c.w * sx); c.h = Math.round(c.h * sy);
        if (c.baseW) { c.baseW = Math.round(c.baseW * sx); c.baseH = Math.round(c.baseH * sy); }
        if (c.tipo === 'texto') c.tamanho = Math.max(8, Math.round(c.tamanho * sy));
      }
    });
    canvas.width = w; canvas.height = h;
    sincronizarFundo(); desenhar(); renderCamadas(); syncProps();
    status('Formato ' + w + '×' + h + '.');
  }

  /* ===== Exportar / salvar na biblioteca / rascunho ===== */
  function exportar(formato) {
    var fora = document.createElement('canvas');
    fora.width = canvas.width; fora.height = canvas.height;
    var g = fora.getContext('2d');
    if (formato === 'jpg' && ed.fundo.tipo === 'transparente') {
      g.fillStyle = '#ffffff'; g.fillRect(0, 0, fora.width, fora.height);
    }
    desenharEm(g, fora.width, fora.height, false);
    try {
      return fora.toDataURL(formato === 'jpg' ? 'image/jpeg' : 'image/png', 0.92);
    } catch (e) {
      throw new Error('Imagem de outro site bloqueia a exportação (CORS). Importe o arquivo em vez da URL.');
    }
  }
  function nomeArquivo(titulo, formato) {
    var limpo = String(titulo || 'banner-tv').replace(/[^\w\- ]+/g, '').trim().replace(/\s+/g, '-');
    return (limpo || 'banner-tv') + '.' + formato;
  }
  function baixar() {
    try {
      var formato = el('pm-paint-formato-saida').value;
      var a = document.createElement('a');
      a.href = exportar(formato);
      a.download = nomeArquivo(el('pm-paint-titulo').value.trim(), formato);
      document.body.appendChild(a);
      a.click();
      a.remove();
      status('Arquivo ' + formato.toUpperCase() + ' baixado.');
    } catch (e) { status(e.message); }
  }
  function salvarBiblioteca() {
    var formato = el('pm-paint-formato-saida').value;
    var dataUrl;
    try { dataUrl = exportar(formato); } catch (e) { status(e.message); return; }
    var titulo = el('pm-paint-titulo').value.trim() || 'Banner do editor';
    var btn = el('pm-paint-salvar');
    btn.disabled = true;
    status('Salvando na biblioteca de mídia…');
    post(app.dataset.urlUpload, {
      nome: nomeArquivo(titulo, formato),
      conteudo_base64: dataUrl, origem: 'editor', titulo: titulo
    }).then(function (r) {
      status('Imagem salva na biblioteca: ' + r.url);
      el('pm-paint-salvo').innerHTML =
        '<img src="' + esc(resolveMidia(r.url)) + '" alt="">' +
        '<span class="pm-tv-codigo">' + esc(r.url) + '</span>' +
        '<div class="pm-paint-botoes">' +
        '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-ed-usar-item="' + esc(r.url) + '">Usar em item de playlist</button>' +
        '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-ed-usar-citem="' + esc(r.url) + '">Usar em item de campanha</button>' +
        '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-copiar="' + esc(r.url) + '">Copiar URL</button></div>';
      var atualizar = el('pm-ed-biblioteca-atualizar');
      if (atualizar) atualizar.click();
    }).catch(function (e) {
      status('Não salvou: ' + e.message);
    }).then(function () { btn.disabled = false; });
  }
  var CHAVE_RASCUNHO = 'pm_tv_editor_paint_rascunho';
  function salvarRascunho() {
    try {
      localStorage.setItem(CHAVE_RASCUNHO, serializar());
      status('Rascunho salvo neste navegador.');
    } catch (e) { status('Rascunho grande demais para este navegador. Salve na biblioteca.'); }
  }
  function abrirRascunho() {
    var r = null;
    try { r = localStorage.getItem(CHAVE_RASCUNHO) || localStorage.getItem('pm_tv_editor_rascunho'); } catch (e) {}
    if (!r) { status('Nenhum rascunho salvo neste navegador.'); return; }
    registrar();
    try { restaurar(r); status('Rascunho aberto.'); }
    catch (e) { status('Rascunho inválido.'); }
  }

  /* ===== Ligações da interface ===== */
  function trocarFerramenta(f) {
    ed.ferramenta = f;
    canvas.dataset.ferramenta = f;
    app.querySelectorAll('[data-paint-ferramenta]').forEach(function (b) {
      b.setAttribute('aria-pressed', b.dataset.paintFerramenta === f ? 'true' : 'false');
    });
    var dicas = {
      mover: 'Mover: arraste uma camada; clique fora para desselecionar.',
      pincel: 'Pincel: desenhe na camada de desenho (cria uma se precisar).',
      borracha: 'Borracha: apaga o desenho; em imagem/forma selecionada, apaga nela.',
      preenchimento: 'Preenchimento: clique numa área para pintar com a cor principal.',
      'conta-gotas': 'Conta-gotas: clique para capturar a cor do quadro.',
      texto: 'Texto: clique no quadro onde o texto entra.',
      forma: 'Forma: arraste no quadro para desenhar a forma escolhida.'
    };
    status(dicas[f] || '');
  }
  app.querySelectorAll('[data-paint-ferramenta]').forEach(function (b) {
    b.addEventListener('click', function () { trocarFerramenta(b.dataset.paintFerramenta); });
  });
  app.querySelectorAll('[data-paint-modelo]').forEach(function (b) {
    b.addEventListener('click', function () { aplicarModelo(b.dataset.paintModelo); });
  });
  el('pm-paint-desfazer').addEventListener('click', desfazer);
  el('pm-paint-refazer').addEventListener('click', refazer);
  el('pm-paint-zoom').addEventListener('change', function () {
    canvas.style.width = this.value === 'ajustar' ? '100%' : this.value + '%';
  });
  el('pm-paint-formato').addEventListener('change', function () {
    var p = this.value.split('x');
    redimensionar(parseInt(p[0], 10), parseInt(p[1], 10));
  });
  el('pm-paint-aplicar-tamanho').addEventListener('click', function () {
    redimensionar(parseInt(el('pm-paint-largura').value, 10),
      parseInt(el('pm-paint-altura').value, 10));
  });
  ['pm-paint-fundo-tipo', 'pm-paint-fundo-cor', 'pm-paint-fundo-cor2'].forEach(function (id) {
    var registrado = false;
    el(id).addEventListener('input', function () {
      if (!registrado) { registrar(); registrado = true; }
      ed.fundo = { tipo: el('pm-paint-fundo-tipo').value,
        cor: el('pm-paint-fundo-cor').value, cor2: el('pm-paint-fundo-cor2').value };
      desenhar();
    });
    el(id).addEventListener('change', function () { registrado = false; });
  });
  el('pm-paint-limpar').addEventListener('click', function () {
    if (!ed.camadas.length) return;
    if (!window.confirm('Limpar todas as camadas? Dá para desfazer.')) return;
    registrar();
    ed.camadas = []; ed.sel = -1;
    desenhar(); renderCamadas(); syncProps();
    status('Quadro limpo (fundo mantido).');
  });
  /* Paleta rápida: clique = cor principal; Alt+clique = secundária. */
  app.querySelectorAll('[data-paint-cor-rapida]').forEach(function (b) {
    b.style.background = b.dataset.paintCorRapida;
    b.addEventListener('click', function (ev) {
      var alvo = ev.altKey ? 'pm-paint-cor2' : 'pm-paint-cor';
      el(alvo).value = b.dataset.paintCorRapida;
      var c = selecionada();
      if (!ev.altKey && c && c.tipo !== 'desenho') {
        registrar(); c.cor = b.dataset.paintCorRapida; desenhar(); syncProps();
      }
    });
  });
  el('pm-paint-trocar-cores').addEventListener('click', function () {
    var a = el('pm-paint-cor').value;
    el('pm-paint-cor').value = el('pm-paint-cor2').value;
    el('pm-paint-cor2').value = a;
  });
  el('pm-paint-add-texto').addEventListener('click', function () {
    adicionarTexto();
    el('pm-paint-texto').focus(); el('pm-paint-texto').select();
  });
  el('pm-paint-add-forma').addEventListener('click', function () {
    adicionar({ tipo: 'forma', forma: el('pm-paint-forma-tipo').value,
      x: canvas.width / 2, y: canvas.height / 2,
      w: Math.round(canvas.width * 0.36), h: Math.round(canvas.height * 0.24),
      cor: corPrimaria(), cor2: corSecundaria(),
      preencher: el('pm-paint-forma-preencher').checked,
      contornoForma: el('pm-paint-forma-contorno').checked,
      espessura: Math.max(2, Math.round(espessura() / 2)), escala: 100, sombra: false });
  });
  el('pm-paint-arquivo').addEventListener('change', function () {
    if (this.files && this.files[0]) importarArquivo(this.files[0]);
    this.value = '';
  });
  el('pm-paint-add-url').addEventListener('click', function () {
    var url = el('pm-paint-url').value.trim();
    if (!url) { status('Cole a URL da imagem.'); return; }
    importarSrc(url, url.split('/').pop() || 'Imagem da URL');
  });
  /* Colar (Ctrl+V) e arrastar imagem para o quadro. */
  document.addEventListener('paste', function (ev) {
    var secao = canvas.closest('[data-secao="editor"]');
    if (!secao || secao.hidden) return;
    var itens = (ev.clipboardData || {}).items || [];
    for (var i = 0; i < itens.length; i++) {
      if (/^image\//.test(itens[i].type)) {
        importarArquivo(itens[i].getAsFile());
        ev.preventDefault();
        return;
      }
    }
  });
  canvas.addEventListener('dragover', function (ev) { ev.preventDefault(); });
  canvas.addEventListener('drop', function (ev) {
    ev.preventDefault();
    var arquivo = ev.dataTransfer && ev.dataTransfer.files && ev.dataTransfer.files[0];
    if (arquivo) importarArquivo(arquivo);
  });
  /* Biblioteca existente: "Abrir no editor" entra aqui (captura antes
   * do JS principal, que apontava para o editor antigo). */
  app.addEventListener('click', function (ev) {
    var b = ev.target.closest ? ev.target.closest('[data-ed-abrir]') : null;
    if (!b) return;
    ev.preventDefault();
    ev.stopPropagation();
    importarSrc(resolveMidia(b.dataset.edAbrir), b.dataset.edAbrir.split('/').pop());
    var aba = app.querySelector('[data-aba="editor"]');
    if (aba) aba.click();
    canvas.scrollIntoView({ block: 'center' });
  }, true);
  /* Lista de camadas (selecionar/ocultar/subir/descer). */
  el('pm-paint-camadas').addEventListener('click', function (ev) {
    var b = ev.target.closest ? ev.target.closest('button') : null;
    if (!b || b.disabled) return;
    var d = b.dataset;
    if (d.paintSel != null) { selecionar(parseInt(d.paintSel, 10)); return; }
    registrar();
    if (d.paintVisivel != null) {
      var c = ed.camadas[parseInt(d.paintVisivel, 10)];
      c.visivel = c.visivel === false;
    } else if (d.paintCima != null || d.paintBaixo != null) {
      var i = parseInt(d.paintCima != null ? d.paintCima : d.paintBaixo, 10);
      var j = d.paintCima != null ? i + 1 : i - 1;
      var tmp = ed.camadas[i]; ed.camadas[i] = ed.camadas[j]; ed.camadas[j] = tmp;
      if (ed.sel === i) ed.sel = j; else if (ed.sel === j) ed.sel = i;
    } else { ed.historico.pop(); return; }
    desenhar(); renderCamadas(); syncProps();
  });
  /* Propriedades da camada: registra 1x por edição (input contínuo). */
  function prop(id, aplicar) {
    var registrado = false;
    el(id).addEventListener('input', function () {
      var c = selecionada(); if (!c) return;
      if (!registrado) { registrar(); registrado = true; }
      aplicar(c, el(id));
      desenhar();
    });
    el(id).addEventListener('change', function () {
      registrado = false;
      renderCamadas(); syncProps();
    });
  }
  prop('pm-paint-camada-nome', function (c, campo) { c.nome = campo.value; });
  prop('pm-paint-texto', function (c, campo) { c.texto = campo.value; });
  prop('pm-paint-fonte', function (c, campo) { c.fonte = campo.value; });
  prop('pm-paint-fonte-tamanho', function (c, campo) {
    c.tamanho = Math.max(8, parseInt(campo.value, 10) || 90);
  });
  prop('pm-paint-alinhamento', function (c, campo) { c.alinhamento = campo.value; });
  prop('pm-paint-camada-cor', function (c, campo) { c.cor = campo.value; el('pm-paint-cor').value = campo.value; });
  prop('pm-paint-camada-cor2', function (c, campo) { c.cor2 = campo.value; el('pm-paint-cor2').value = campo.value; });
  prop('pm-paint-contorno-cor', function (c, campo) { c.contornoCor = campo.value; });
  prop('pm-paint-escala', function (c, campo) {
    var nova = parseInt(campo.value, 10) || 100;
    var razao = nova / (c.escala || 100);
    c.escala = nova;
    if (c.tipo === 'texto') c.tamanho = Math.max(8, Math.round(c.tamanho * razao));
    else { c.w = Math.max(4, Math.round(c.w * razao)); c.h = Math.round(c.h * razao); }
  });
  prop('pm-paint-rotacao', function (c, campo) { c.rotacao = parseInt(campo.value, 10) || 0; });
  prop('pm-paint-opacidade', function (c, campo) { c.opacidade = parseInt(campo.value, 10) || 100; });
  prop('pm-paint-sombra', function (c, campo) { c.sombra = campo.checked; });
  prop('pm-paint-contorno', function (c, campo) { c.contorno = campo.checked; });
  el('pm-paint-negrito').addEventListener('click', function () {
    var c = selecionada(); if (!c) return;
    registrar(); c.negrito = c.negrito === false;
    desenhar(); syncProps();
  });
  el('pm-paint-italico').addEventListener('click', function () {
    var c = selecionada(); if (!c) return;
    registrar(); c.italico = !c.italico;
    desenhar(); syncProps();
  });
  el('pm-paint-duplicar').addEventListener('click', function () {
    var c = selecionada(); if (!c) return;
    registrar();
    var copia = JSON.parse(JSON.stringify(c, function (k, v) {
      return k.charAt(0) === '_' ? undefined : v;
    }));
    if (c.tipo === 'desenho' && c._canvas) copia.src = c._canvas.toDataURL('image/png');
    copia.nome = nomeCamada(c) + ' (cópia)';
    if (copia.tipo !== 'desenho') { copia.x += 40; copia.y += 40; }
    ed.camadas.push(prepararCamada(novaCamada(copia)));
    selecionar(ed.camadas.length - 1);
  });
  el('pm-paint-excluir').addEventListener('click', function () {
    if (ed.sel < 0) return;
    registrar();
    ed.camadas.splice(ed.sel, 1);
    selecionar(Math.min(ed.sel, ed.camadas.length - 1));
  });
  el('pm-paint-centralizar').addEventListener('click', function () {
    var c = selecionada(); if (!c || c.tipo === 'desenho') return;
    registrar();
    c.x = canvas.width / 2; c.y = canvas.height / 2;
    desenhar();
  });
  /* Remover fundo por cor (chroma) da imagem selecionada. */
  el('pm-paint-chroma').addEventListener('click', function () {
    var c = selecionada();
    if (!c || c.tipo !== 'imagem') { status('Selecione uma camada de imagem para remover o fundo.'); return; }
    var img = ed.imagens[c.src];
    if (!img || !img.complete || !img.naturalWidth) { status('Imagem ainda carregando.'); return; }
    registrar();
    var camada = rasterizar(c);
    var g = camada._canvas.getContext('2d');
    try {
      var dadosImg = g.getImageData(0, 0, camada._canvas.width, camada._canvas.height);
      var dados = dadosImg.data;
      var alvo = hexParaRgba(el('pm-paint-chroma-cor').value);
      var tol = parseInt(el('pm-paint-chroma-tol').value, 10) || 60;
      for (var i = 0; i < dados.length; i += 4) {
        var dist = Math.abs(dados[i] - alvo[0]) + Math.abs(dados[i + 1] - alvo[1]) +
          Math.abs(dados[i + 2] - alvo[2]);
        if (dist < tol * 2) dados[i + 3] = 0;
        else if (dist < tol * 3) dados[i + 3] = Math.round(dados[i + 3] * (dist - tol * 2) / tol);
      }
      g.putImageData(dadosImg, 0, 0);
      desenhar(); renderCamadas(); syncProps();
      status('Fundo removido por cor. Ajuste com a borracha se sobrar borda.');
    } catch (e) {
      status('Remoção de fundo bloqueada por imagem externa (CORS). Importe o arquivo.');
    }
  });
  el('pm-paint-baixar').addEventListener('click', baixar);
  el('pm-paint-salvar').addEventListener('click', salvarBiblioteca);
  el('pm-paint-rascunho-salvar').addEventListener('click', salvarRascunho);
  el('pm-paint-rascunho-abrir').addEventListener('click', abrirRascunho);
  /* Atalhos (fora de campos de texto). */
  document.addEventListener('keydown', function (ev) {
    var secao = canvas.closest('[data-secao="editor"]');
    if (!secao || secao.hidden) return;
    var alvo = ev.target;
    var digitando = alvo && (/INPUT|TEXTAREA|SELECT/.test(alvo.tagName) || alvo.isContentEditable);
    if ((ev.ctrlKey || ev.metaKey) && !digitando) {
      var tecla = ev.key.toLowerCase();
      if (tecla === 'z' && !ev.shiftKey) { ev.preventDefault(); desfazer(); return; }
      if (tecla === 'y' || (tecla === 'z' && ev.shiftKey)) { ev.preventDefault(); refazer(); return; }
      if (tecla === 's') { ev.preventDefault(); salvarRascunho(); return; }
    }
    if (digitando) return;
    var c = selecionada();
    if ((ev.key === 'Delete' || ev.key === 'Backspace') && c) {
      ev.preventDefault();
      el('pm-paint-excluir').click();
    } else if (c && c.tipo !== 'desenho' && /^Arrow/.test(ev.key)) {
      ev.preventDefault();
      var passo = ev.shiftKey ? 10 : 1;
      if (ev.key === 'ArrowLeft') c.x -= passo;
      if (ev.key === 'ArrowRight') c.x += passo;
      if (ev.key === 'ArrowUp') c.y -= passo;
      if (ev.key === 'ArrowDown') c.y += passo;
      desenhar();
    }
  });

  /* ===== Início: modelo de boas-vindas editável ===== */
  (function iniciar() {
    var selFonte = el('pm-paint-fonte');
    Object.keys(FONTES).forEach(function (valor) {
      var o = document.createElement('option');
      o.value = valor;
      o.textContent = FONTES[valor];
      o.style.fontFamily = valor;
      selFonte.appendChild(o);
    });
    selFonte.value = 'Rubik, Arial, sans-serif';
    var modelo = MODELOS.boasvindas(canvas.width, canvas.height);
    ed.fundo = modelo.fundo;
    ed.camadas = modelo.camadas.map(prepararCamada);
    ed.sel = -1;
    sincronizarFundo();
    trocarFerramenta('mover');
    desenhar(); renderCamadas(); syncProps(); sincronizarBotoesHistorico();
    status('Modelo de boas-vindas carregado — edite os textos ou escolha outro modelo.');
  })();
})();
