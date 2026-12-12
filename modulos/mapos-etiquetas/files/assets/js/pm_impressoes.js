'use strict';
/* Gerenciador de Impressões v1.0.1 — tela própria grande (subitem/aba dentro
 * de Extras → Config. do Painel): modelos em select com editor visual da etiqueta
 * (arrastar/redimensionar, texto, imagem; palco = prévia fiel),
 * impressora da prévia (colunas/offset), impressora padrão por tipo com ícone, perfis de
 * impressora, servidor Windows (ZIP/token) e log. Dados só pelo
 * Painel via controller ajax_*; POSTs serializados com renovação de
 * CSRF e repetição única em 403 sem JSON (guia itens 58/60). Zero
 * style=/JS inline: tamanhos da prévia via CSSOM. */
(function () {
  if (window.__pmImpressoesCarregado) return;
  window.__pmImpressoesCarregado = true;
  /* Lógica pura do editor (arrastar/redimensionar/fonte), exposta
   * p/ prova automatizada; o resto só roda na tela do Gerenciador. */
  function clampNum(v, min, max) { return Math.max(min, Math.min(max, v)); }
  function arred2(v) { return Math.round(v * 100) / 100; }
  function fontePx(fontePt, palcoPx, larguraMm) {
    return fontePt * palcoPx / (larguraMm / 25.4 * 72);
  }
  function moverElemento(el, dxPct, dyPct) {
    el.x = arred2(clampNum(el.x + dxPct, 0, 100 - el.largura));
    el.y = arred2(clampNum(el.y + dyPct, 0, 100 - el.altura));
    return el;
  }
  function redimensionarElemento(el, dwPct, dhPct) {
    el.largura = arred2(clampNum(el.largura + dwPct, 5, 100 - el.x));
    el.altura = arred2(clampNum(el.altura + dhPct, 4, 100 - el.y));
    return el;
  }
  window.__pmImpressoesEditor = { fontePx: fontePx, moverElemento: moverElemento,
    redimensionarElemento: redimensionarElemento, clampNum: clampNum };
  var alerta = document.getElementById('pm-etq-js-alerta');
  if (alerta) alerta.hidden = true;
  var app = document.getElementById('pm-etiquetas-app');
  if (!app || app.dataset.pagina !== 'gerenciador') return;
  if (app.dataset.pmLayout !== 'mapos-etiquetas-1.0.1') {
    var fb = document.getElementById('pm-etq-feedback');
    if (fb) { fb.hidden = false; fb.className = 'pm-etq-alert pm-etq-alert-warn';
      fb.textContent = 'Versão da tela diferente da do script. Recarregue com Ctrl+F5; se continuar, reaplique o Gerenciador de Impressões v1.0.1 nas bases.'; }
  }

  var dados = {};
  var dadosEl = document.getElementById('pm-etiquetas-dados');
  try { dados = JSON.parse((dadosEl && dadosEl.textContent) || '{}'); } catch (e) { dados = {}; }
  var estado = dados.estado || {};
  var csrfName = app.dataset.csrfName || '';
  var csrfHash = app.dataset.csrfHash || '';
  var fila = Promise.resolve();
  var codigoCache = {};
  var modeloAtualId = 0;
  var impressoraAtualId = 0;
  var logCarregado = false;

  function esc(v) {
    return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function num(v, padrao) {
    var n = parseFloat(String(v == null ? '' : v).replace(',', '.'));
    return isNaN(n) ? (padrao || 0) : n;
  }
  function feedback(msg, tipo) {
    // Erro não deixa "Carregando…" para sempre (1.0.1).
    if (msg && tipo === 'err') {
      document.querySelectorAll('*').forEach(function (el) {
        if (!el.children.length && /^Carregando/.test(el.textContent.trim())) el.textContent = msg;
      });
    }
    var el = document.getElementById('pm-etq-feedback');
    if (!el) return;
    el.hidden = !msg;
    el.className = 'pm-etq-alert pm-etq-alert-' + (tipo || 'ok');
    el.textContent = msg || '';
    if (msg) el.scrollIntoView({ block: 'nearest' });
  }
  function parseSeguro(t) { try { return JSON.parse(t); } catch (e) { return null; } }
  function renovarCsrf(json) { if (json && json.csrf_hash) csrfHash = json.csrf_hash; }
  function pedirEstado() {
    return fetch(app.dataset.urlEstado, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.text(); })
      .then(function (t) { renovarCsrf(parseSeguro(t)); })
      .catch(function () { /* mantém token */ });
  }
  function requisicao(url, metodo, payload, repetiu) {
    var opcoes = { method: metodo, headers: { 'Accept': 'application/json' }, credentials: 'same-origin' };
    if (metodo === 'POST') {
      var fd = new FormData();
      fd.append(csrfName, csrfHash);
      fd.append('payload', JSON.stringify(payload || {}));
      opcoes.body = fd;
    }
    return fetch(url, opcoes).then(function (r) {
      return r.text().then(function (texto) {
        var json = parseSeguro(texto);
        renovarCsrf(json);
        if (!json) {
          if (r.status === 403 && metodo === 'POST' && !repetiu) {
            return pedirEstado().then(function () { return requisicao(url, metodo, payload, true); });
          }
          throw new Error('Resposta inválida do servidor (HTTP ' + r.status + '). Recarregue a página e tente de novo.');
        }
        if (!json.ok) throw new Error(json.error || 'Falha na operação. Tente de novo.');
        return json.data || {};
      });
    });
  }
  function enfileirar(fn) {
    var resultado = fila.then(fn, fn);
    fila = resultado.then(function () {}, function () {});
    return resultado;
  }
  function post(url, payload) { return enfileirar(function () { return requisicao(url, 'POST', payload); }); }
  function get(url) { return enfileirar(function () { return requisicao(url, 'GET'); }); }

  /* Ícones dos botões só-ícone (desenho próprio, sem CDN). */
  var ICONES = {
    'printer': '<path d="M6 9V3h12v6"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
    'barcode': '<path d="M4 6v12M8 6v12M11 6v12M15 6v12M18 6v12M21 6v12"/>',
    'qr-code': '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><path d="M14 14h3v3h-3zM21 14v.01M14 21v.01M18 18h3v3h-3z"/>',
    'tag': '<path d="M12 2H2v10l9.3 9.3a1 1 0 0 0 1.4 0l8.6-8.6a1 1 0 0 0 0-1.4z"/><circle cx="7" cy="7" r="1.5"/>',
    'tags': '<path d="M9 3H3v6l8 8 6-6z"/><path d="M15 3h6v6l-3 3"/><circle cx="7" cy="7" r="1.2"/>',
    'receipt': '<path d="M5 2h14v20l-2.3-1.5L14.4 22l-2.4-1.5L9.6 22l-2.3-1.5L5 22z"/><path d="M9 7h6M9 11h6"/>',
    'file-text': '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M9 13h6M9 17h6"/>',
    'package': '<path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="M3 8l9 5 9-5M12 13v8"/>',
    'wrench': '<path d="M14.7 6.3a4.5 4.5 0 0 0-6 6L3 18l3 3 5.7-5.7a4.5 4.5 0 0 0 6-6L14 13l-3-3z"/>'
  };
  function iconeSvg(nome) {
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"'
      + ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
      + (ICONES[nome] || ICONES.printer) + '</svg>';
  }
  window.__pmImpressoesIcone = iconeSvg;

  var catalogo = estado.catalogo || { situacoes: {}, campos: {}, fontes: {}, codigo_tipos: {}, codigo_fontes: {}, tipos_impressao: {}, perfis_impressora: {}, icones: {} };
  function modelos() { return estado.modelos || []; }
  function impressoras() { return estado.impressoras || []; }
  function padroes() { return estado.padroes || []; }

  /* ---------- abas ---------- */
  document.querySelectorAll('.pm-etq-tab[data-aba]').forEach(function (tab) {
    tab.addEventListener('click', function () {
      document.querySelectorAll('.pm-etq-tab[data-aba]').forEach(function (t) {
        t.classList.toggle('active', t === tab);
      });
      document.querySelectorAll('.pm-imp-secao').forEach(function (secao) {
        secao.hidden = secao.dataset.secao !== tab.dataset.aba;
      });
      if (tab.dataset.aba === 'servidor' && !logCarregado) carregarLog();
    });
  });

  /* ---------- modelos ---------- */
  var selSituacao = document.getElementById('pm-imp-situacao');
  var selModelo = document.getElementById('pm-imp-modelo');
  var EXEMPLOS = {
    empresa: 'Sua Empresa', produto_nome: 'Produto exemplo', preco: 'R$ 99,90',
    estoque: '12', unidade: 'UN', codigo: '7891234567890', os_numero: 'OS #123',
    cliente_nome: 'Cliente Exemplo', cliente_telefone: '(11) 99999-0000',
    cliente_endereco: 'Rua Exemplo, 100 · Centro · São Paulo/SP',
    equipamento: 'Celular Exemplo X', descricao: 'Troca de tela',
    defeito: 'Tela quebrada', status: 'Em andamento', tecnico: 'Técnico',
    data_entrada: '11/12/2026', previsao: '13/12/2026', data: '11/12/2026',
    texto_livre: '', lote_numero: 'Lote BAL-0001', conferente: 'Conferente: Ana',
    lote_status: 'contando', pedido_numero: 'Pedido PED-0001',
    pedido_status: 'Aberto', pedido_valor: 'R$ 149,90',
    pedido_itens: '1× Produto exemplo', troca_numero: 'Troca #7',
    item_devolvido: 'Produto devolvido', credito: 'R$ 49,90',
    troca_status: 'disponivel', equipamento_id: 'ID 42',
    proprietario: 'Cliente Exemplo', imei_serie: '356789012345678',
    marca_modelo: 'Marca Modelo'
  };

  function preencherSelect(sel, opcoes, valor) {
    sel.innerHTML = Object.keys(opcoes).map(function (k) {
      return '<option value="' + esc(k) + '"' + (k === valor ? ' selected' : '') + '>'
        + esc(opcoes[k]) + '</option>';
    }).join('');
  }
  function situacaoAtual() { return selSituacao.value; }
  function modeloSelecionado() {
    return modelos().filter(function (m) { return m.id === modeloAtualId; })[0] || null;
  }
  function preencherModelos(manterId) {
    var daSituacao = modelos().filter(function (m) { return m.situacao === situacaoAtual(); });
    selModelo.innerHTML = daSituacao.map(function (m) {
      return '<option value="' + m.id + '">' + esc(m.nome) + ' (' + esc(m.largura_mm)
        + '×' + esc(m.altura_mm) + ' mm)' + (m.padrao ? ' ★ padrão' : '') + '</option>';
    }).join('') || '<option value="">Sem modelo nesta situação</option>';
    var alvo = daSituacao.filter(function (m) { return m.id === manterId; })[0]
      || daSituacao.filter(function (m) { return m.padrao; })[0] || daSituacao[0];
    modeloAtualId = alvo ? alvo.id : 0;
    selModelo.value = modeloAtualId ? String(modeloAtualId) : '';
    carregarModeloNoFormulario();
  }
  /* ---------- editor visual da etiqueta (v2.1.0) ----------
   * Layout em % da etiqueta (contrato do Painel):
   * {versao:1, elementos:[{id,tipo:'campo'|'codigo'|'imagem'|'texto',
   * campo?,texto?,src?,x,y,largura,altura,alinhamento,fonte_pt,
   * negrito,ordem}]}. O palco é a prévia: proporção real do modelo,
   * fonte_pt escalada pela largura do palco. Arrastar/redimensionar
   * com Pointer Events (mouse + toque); setas movem o selecionado. */
  var layoutAtual = { versao: 1, elementos: [] };
  var selElId = '';
  var seqEl = 0;
  function novoIdEl() { seqEl += 1; return 'el-' + Date.now().toString(36) + '-' + seqEl; }
  function elementoSel() {
    return layoutAtual.elementos.filter(function (e) { return e.id === selElId; })[0] || null;
  }
  function fontePadraoCampo(campo, base) {
    if (campo === 'preco') return Math.round(base * 1.7);
    if (['os_numero', 'pedido_numero', 'lote_numero', 'troca_numero'].indexOf(campo) >= 0) {
      return Math.round(base * 1.4);
    }
    if (campo === 'empresa') return Math.max(6, Math.round(base * 0.8));
    return base;
  }
  function negritoPadraoCampo(campo) {
    return ['preco', 'os_numero', 'pedido_numero', 'lote_numero', 'troca_numero',
      'produto_nome', 'cliente_nome', 'equipamento'].indexOf(campo) >= 0;
  }
  /* Layout padrão (modelo antigo sem layout / modelo novo): campos
   * empilhados no topo e código embaixo, sem duplicar o código. */
  function layoutPadrao(campos, textoLivre, codigoTipo, fonteBase) {
    var els = [];
    var y = 3;
    var temCodigo = codigoTipo && codigoTipo !== 'nenhum';
    var alturaUtil = temCodigo ? 62 : 92;
    var lista = (campos || []).filter(function (c) { return c !== 'texto_livre'; });
    var alturaCada = lista.length ? Math.min(16, alturaUtil / lista.length) : 14;
    lista.forEach(function (campo, i) {
      els.push({ id: novoIdEl(), tipo: 'campo', campo: campo, x: 4, y: arred2(y),
        largura: 92, altura: arred2(alturaCada), alinhamento: 'left',
        fonte_pt: fontePadraoCampo(campo, fonteBase),
        negrito: negritoPadraoCampo(campo), ordem: i + 1 });
      y += alturaCada;
    });
    if (textoLivre) {
      els.push({ id: novoIdEl(), tipo: 'texto', texto: textoLivre, x: 4, y: arred2(y),
        largura: 92, altura: 12, alinhamento: 'left', fonte_pt: fonteBase,
        negrito: false, ordem: els.length + 1 });
      y += 12;
    }
    if (temCodigo) {
      els.push({ id: novoIdEl(), tipo: 'codigo', x: 4, y: 68, largura: 92, altura: 29,
        alinhamento: 'center', fonte_pt: Math.max(6, Math.round(fonteBase * 0.8)),
        negrito: false, ordem: els.length + 1 });
    }
    return { versao: 1, elementos: els };
  }
  function normalizarLayout(bruto, m) {
    var fonteBase = m ? (m.fonte_tamanho_pt || 11) : 11;
    if (!bruto || !Array.isArray(bruto.elementos) || !bruto.elementos.length) {
      return layoutPadrao(m ? m.campos : [], m ? m.texto_livre : '',
        m ? m.codigo_tipo : 'ambos', fonteBase);
    }
    var vistos = {};
    var els = bruto.elementos.filter(function (e) {
      return e && ['campo', 'codigo', 'imagem', 'texto'].indexOf(e.tipo) >= 0;
    }).map(function (e, i) {
      var id = String(e.id || '');
      if (!id || vistos[id]) id = novoIdEl();
      vistos[id] = true;
      var largura = clampNum(num(e.largura, 40), 5, 100);
      var altura = clampNum(num(e.altura, 14), 4, 100);
      var el = { id: id, tipo: e.tipo,
        x: arred2(clampNum(num(e.x, 0), 0, 100 - largura)),
        y: arred2(clampNum(num(e.y, 0), 0, 100 - altura)),
        largura: arred2(largura), altura: arred2(altura),
        alinhamento: ['left', 'center', 'right'].indexOf(e.alinhamento) >= 0
          ? e.alinhamento : 'left',
        fonte_pt: clampNum(num(e.fonte_pt, fonteBase), 5, 72),
        negrito: !!e.negrito, ordem: num(e.ordem, i + 1) };
      if (e.tipo === 'campo') el.campo = String(e.campo || '');
      if (e.tipo === 'texto') el.texto = String(e.texto || '');
      if (e.tipo === 'imagem') el.src = String(e.src || '');
      return el;
    }).filter(function (e) {
      return e.tipo !== 'campo' || e.campo;
    });
    els.sort(function (a, b) { return a.ordem - b.ordem; });
    els.forEach(function (e, i) { e.ordem = i + 1; });
    return { versao: 1, elementos: els };
  }
  function carregarModeloNoFormulario() {
    var m = modeloSelecionado();
    var sit = catalogo.situacoes[situacaoAtual()] || { campos: [] };
    document.getElementById('pm-imp-nome').value = m ? m.nome : '';
    document.getElementById('pm-imp-largura').value = m ? m.largura_mm : 60;
    document.getElementById('pm-imp-altura').value = m ? m.altura_mm : 40;
    preencherSelect(document.getElementById('pm-imp-fonte'), catalogo.fontes || {}, m ? m.fonte : 'sistema');
    document.getElementById('pm-imp-fonte-tamanho').value = m ? m.fonte_tamanho_pt : 11;
    preencherSelect(document.getElementById('pm-imp-codigo-tipo'), catalogo.codigo_tipos || {}, m ? m.codigo_tipo : 'ambos');
    preencherSelect(document.getElementById('pm-imp-codigo-fonte'), catalogo.codigo_fontes || {}, m ? m.codigo_fonte : 'auto');
    document.getElementById('pm-imp-modelo-eh-padrao').checked = !!(m && m.padrao);
    if (m) {
      layoutAtual = normalizarLayout(m.layout, m);
    } else {
      layoutAtual = layoutPadrao((sit.campos || []).slice(0, 4), '', 'ambos', 11);
    }
    selElId = '';
    document.getElementById('pm-imp-modelo-info').textContent = m
      ? (m.padrao ? '★ Padrão.' : 'Não é o padrão.')
      : 'Novo modelo.';
    desenharPrevia();
  }
  function camposDoLayout() {
    return layoutAtual.elementos.filter(function (e) { return e.tipo === 'campo'; })
      .map(function (e) { return e.campo; });
  }
  function modeloDoFormulario() {
    var elementos = layoutAtual.elementos.slice()
      .sort(function (a, b) { return a.ordem - b.ordem; })
      .map(function (e, i) {
        var copia = JSON.parse(JSON.stringify(e));
        copia.ordem = i + 1;
        return copia;
      });
    var texto = layoutAtual.elementos.filter(function (e) { return e.tipo === 'texto'; })[0];
    return {
      id: modeloAtualId, nome: document.getElementById('pm-imp-nome').value.trim(),
      situacao: situacaoAtual(),
      largura_mm: num(document.getElementById('pm-imp-largura').value, 60),
      altura_mm: num(document.getElementById('pm-imp-altura').value, 40),
      fonte: document.getElementById('pm-imp-fonte').value,
      fonte_tamanho_pt: num(document.getElementById('pm-imp-fonte-tamanho').value, 11),
      codigo_tipo: document.getElementById('pm-imp-codigo-tipo').value,
      codigo_fonte: document.getElementById('pm-imp-codigo-fonte').value,
      campos: camposDoLayout(),
      texto_livre: texto ? String(texto.texto || '') : '',
      layout: { versao: 1, elementos: elementos },
      padrao: document.getElementById('pm-imp-modelo-eh-padrao').checked
    };
  }

  /* Prévia fiel = palco do editor (proporção real, contido no card). */
  function impressoraPrevia() {
    var sel = document.getElementById('pm-imp-previa-impressora');
    return impressoras().filter(function (i) { return i.id === Number(sel.value); })[0] || null;
  }
  function codigoExemplo(tipo, valor, formato) {
    var chave = tipo + '|' + formato + '|' + valor;
    if (codigoCache[chave] !== undefined) return Promise.resolve(codigoCache[chave]);
    return post(app.dataset.urlCodigo, { tipo: tipo, valor: valor, formato: formato })
      .then(function (d) {
        codigoCache[chave] = d.svg || (d.png_base64 ? 'data:image/png;base64,' + d.png_base64 : '');
        return codigoCache[chave];
      })
      .catch(function () { codigoCache[chave] = ''; return ''; });
  }
  function valoresCodigoExemplo() {
    var sit = situacaoAtual();
    if (sit === 'os_equipamento' || sit === 'envio_retirada') {
      return { barras: '123', formato: 'code128', qr: 'PMOS1:os=123', texto: 'OS #123' };
    }
    if (sit === 'pedido') {
      return { barras: '1', formato: 'code128', qr: 'PMPEDIDO1:pedido=1', texto: 'PED-0001' };
    }
    if (sit === 'lote_balanco') {
      return { barras: '1', formato: 'code128', qr: 'PMLOTE1:lote=1', texto: 'BAL-0001' };
    }
    return { barras: '7891234567890', formato: 'ean13', qr: '7891234567890', texto: '7891234567890' };
  }
  function rotuloElemento(el) {
    if (el.tipo === 'campo') return (catalogo.campos || {})[el.campo] || el.campo;
    if (el.tipo === 'texto') return 'Texto';
    if (el.tipo === 'imagem') return 'Imagem';
    return 'Código';
  }
  function conteudoElemento(el, codigoTipo) {
    if (el.tipo === 'campo') {
      return '<span class="pm-imp-el-conteudo">'
        + esc(EXEMPLOS[el.campo] || rotuloElemento(el)) + '</span>';
    }
    if (el.tipo === 'texto') {
      return '<span class="pm-imp-el-conteudo">' + esc(el.texto || 'Texto') + '</span>';
    }
    if (el.tipo === 'imagem') {
      return '<span class="pm-imp-el-conteudo">'
        + (el.src ? '<img alt="" src="' + esc(el.src) + '" />' : 'Imagem') + '</span>';
    }
    var v = valoresCodigoExemplo();
    var partes = '';
    if (codigoTipo === 'barras' || codigoTipo === 'ambos') {
      partes += '<span class="pm-imp-cod-parte" data-cod="barras">'
        + '<span class="pm-imp-codigo-texto">' + esc(v.texto) + '</span></span>';
    }
    if (codigoTipo === 'qr' || codigoTipo === 'ambos') {
      partes += '<span class="pm-imp-cod-parte pm-imp-cod-qr" data-cod="qr">'
        + (codigoTipo === 'qr'
          ? '<span class="pm-imp-codigo-texto">' + esc(v.texto) + '</span>' : '')
        + '</span>';
    }
    return '<span class="pm-imp-el-conteudo">' + partes + '</span>';
  }
  function desenharCodigoNoPalco(palco, codigoTipo) {
    var v = valoresCodigoExemplo();
    if (codigoTipo === 'barras' || codigoTipo === 'ambos') {
      codigoExemplo('barras', v.barras, v.formato).then(function (svg) {
        palco.querySelectorAll('[data-cod="barras"]').forEach(function (parte) {
          if (svg && !parte.querySelector('svg')) {
            parte.insertAdjacentHTML('afterbegin', svg);
          }
        });
      });
    }
    if (codigoTipo === 'qr' || codigoTipo === 'ambos') {
      codigoExemplo('qr', v.qr, '').then(function (png) {
        palco.querySelectorAll('[data-cod="qr"]').forEach(function (parte) {
          if (png && !parte.querySelector('img')) {
            parte.insertAdjacentHTML('afterbegin',
              '<img alt="QR Code" src="' + esc(png) + '" />');
          }
        });
      });
    }
  }
  function atualizarBarraAdicionar() {
    var sit = catalogo.situacoes[situacaoAtual()] || { campos: [] };
    var usados = camposDoLayout();
    var livres = (sit.campos || []).filter(function (c) {
      return c !== 'texto_livre' && usados.indexOf(c) < 0;
    });
    var sel = document.getElementById('pm-imp-add-campo');
    if (!sel) return;
    sel.innerHTML = livres.map(function (c) {
      return '<option value="' + esc(c) + '">'
        + esc((catalogo.campos || {})[c] || c) + '</option>';
    }).join('') || '<option value="">Sem campo livre</option>';
    document.getElementById('pm-imp-add-campo-btn').disabled = !livres.length;
  }
  function atualizarBarraSelecionado() {
    var barra = document.getElementById('pm-imp-selecionado');
    var el = elementoSel();
    if (!barra) return;
    barra.hidden = !el;
    if (!el) return;
    document.getElementById('pm-imp-sel-nome').textContent = rotuloElemento(el);
    var inputTexto = document.getElementById('pm-imp-sel-texto');
    inputTexto.hidden = el.tipo !== 'texto';
    if (el.tipo === 'texto' && document.activeElement !== inputTexto) {
      inputTexto.value = el.texto || '';
    }
    barra.querySelectorAll('[data-sel-acao]').forEach(function (btn) {
      var acao = btn.dataset.selAcao;
      var ativa = (acao === 'alinhar-' + el.alinhamento)
        || (acao === 'negrito' && el.negrito);
      btn.classList.toggle('pm-imp-acao-ativa', ativa);
      btn.disabled = (acao.indexOf('fonte-') === 0 || acao === 'negrito'
        || acao.indexOf('alinhar-') === 0) && el.tipo === 'imagem';
    });
  }
  function aplicarEstiloElemento(div, el, palcoPx, larguraMm) {
    div.style.left = el.x + '%';
    div.style.top = el.y + '%';
    div.style.width = el.largura + '%';
    div.style.height = el.altura + '%';
    div.style.zIndex = String(el.ordem);
    div.style.textAlign = el.alinhamento;
    div.style.fontWeight = el.negrito ? '800' : '400';
    div.style.fontSize = Math.max(6, fontePx(el.fonte_pt, palcoPx, larguraMm)) + 'px';
  }
  function desenharPrevia() {
    var palco = document.getElementById('pm-imp-previa-palco');
    var wrap = document.getElementById('pm-imp-editor-wrap');
    var info = document.getElementById('pm-imp-previa-info');
    if (!palco || !wrap) return;
    var m = modeloDoFormulario();
    var larguraMm = clampNum(m.largura_mm || 60, 20, 210);
    var alturaMm = clampNum(m.altura_mm || 40, 10, 297);
    var disponivel = Math.max(220, wrap.clientWidth - 30);
    var palcoPx = Math.min(disponivel, 560);
    var palcoAlturaPx = palcoPx * alturaMm / larguraMm;
    if (palcoAlturaPx > 520) {
      palcoAlturaPx = 520;
      palcoPx = palcoAlturaPx * larguraMm / alturaMm;
    }
    palco.style.width = Math.round(palcoPx) + 'px';
    palco.style.height = Math.round(palcoAlturaPx) + 'px';
    var fontes = { sistema: 'Rubik,Arial,sans-serif', arial: 'Arial,sans-serif',
      verdana: 'Verdana,sans-serif', georgia: 'Georgia,serif', mono: "'Courier New',monospace" };
    palco.style.fontFamily = fontes[m.fonte] || fontes.sistema;
    palco.innerHTML = '';
    layoutAtual.elementos.slice()
      .sort(function (a, b) { return a.ordem - b.ordem; })
      .forEach(function (el) {
        if (el.tipo === 'codigo' && m.codigo_tipo === 'nenhum') return;
        var div = document.createElement('div');
        div.className = 'pm-imp-el pm-imp-el-' + el.tipo
          + (el.id === selElId ? ' pm-imp-el-selecionado' : '');
        div.dataset.id = el.id;
        div.tabIndex = 0;
        div.setAttribute('role', 'button');
        div.setAttribute('aria-label', rotuloElemento(el) + ' — arraste para mover');
        div.innerHTML = conteudoElemento(el, m.codigo_tipo)
          + (el.id === selElId ? '<span class="pm-imp-alca" data-alca title="Redimensionar"></span>' : '');
        aplicarEstiloElemento(div, el, palcoPx, larguraMm);
        ligarArrasto(div, el, palco);
        palco.appendChild(div);
      });
    desenharCodigoNoPalco(palco, m.codigo_tipo);
    var imp = impressoraPrevia();
    info.textContent = 'Exemplo · ' + larguraMm + '×' + alturaMm + ' mm'
      + (imp ? ' · ' + imp.nome + ' (' + imp.largura_mm + ' mm, '
        + Math.max(1, Math.min(3, imp.colunas || 1)) + ' coluna(s), posição X '
        + (imp.offset_x_mm || 0) + ' / Y ' + (imp.offset_y_mm || 0) + ' mm)'
        : ' · folha do navegador') + '.';
    atualizarBarraAdicionar();
    atualizarBarraSelecionado();
  }
  function selecionar(id, redesenhar) {
    selElId = id || '';
    if (redesenhar === false) { atualizarBarraSelecionado(); return; }
    desenharPrevia();
    var div = document.querySelector('.pm-imp-el[data-id="' + selElId + '"]');
    if (div && document.activeElement && document.activeElement.classList
        && document.activeElement.classList.contains('pm-imp-el')) div.focus();
  }
  function ligarArrasto(div, el, palco) {
    div.addEventListener('pointerdown', function (ev) {
      ev.preventDefault();
      var redimensionando = !!(ev.target.closest && ev.target.closest('[data-alca]'));
      if (selElId !== el.id) selecionar(el.id);
      var alvo = document.querySelector('.pm-imp-el[data-id="' + el.id + '"]') || div;
      var rect = palco.getBoundingClientRect();
      var inicioX = ev.clientX;
      var inicioY = ev.clientY;
      var original = JSON.parse(JSON.stringify(el));
      /* Move/up na janela: selecionar redesenha o palco e troca o nó
       * do elemento no meio do gesto (mouse e toque). */
      function mover(e2) {
        var dxPct = (e2.clientX - inicioX) / rect.width * 100;
        var dyPct = (e2.clientY - inicioY) / rect.height * 100;
        el.x = original.x; el.y = original.y;
        el.largura = original.largura; el.altura = original.altura;
        if (redimensionando) redimensionarElemento(el, dxPct, dyPct);
        else moverElemento(el, dxPct, dyPct);
        var m = modeloDoFormulario();
        aplicarEstiloElemento(alvo, el, rect.width,
          clampNum(m.largura_mm || 60, 20, 210));
      }
      function soltar() {
        window.removeEventListener('pointermove', mover);
        window.removeEventListener('pointerup', soltar);
        window.removeEventListener('pointercancel', soltar);
        desenharPrevia();
      }
      window.addEventListener('pointermove', mover);
      window.addEventListener('pointerup', soltar);
      window.addEventListener('pointercancel', soltar);
    });
    div.addEventListener('keydown', function (ev) {
      var passo = ev.shiftKey ? 0.2 : 1;
      var mexeu = true;
      if (ev.key === 'ArrowLeft') moverElemento(el, -passo, 0);
      else if (ev.key === 'ArrowRight') moverElemento(el, passo, 0);
      else if (ev.key === 'ArrowUp') moverElemento(el, 0, -passo);
      else if (ev.key === 'ArrowDown') moverElemento(el, 0, passo);
      else if (ev.key === 'Delete' || ev.key === 'Backspace') excluirElemento(el);
      else mexeu = false;
      if (mexeu) {
        ev.preventDefault();
        if (ev.key !== 'Delete' && ev.key !== 'Backspace') desenharPrevia();
        var div2 = document.querySelector('.pm-imp-el[data-id="' + el.id + '"]');
        if (div2) div2.focus();
      }
    });
  }
  function excluirElemento(el) {
    layoutAtual.elementos = layoutAtual.elementos.filter(function (e) { return e.id !== el.id; });
    if (el.tipo === 'codigo') {
      document.getElementById('pm-imp-codigo-tipo').value = 'nenhum';
    }
    selElId = '';
    desenharPrevia();
  }
  function adicionarElemento(el) {
    el.ordem = layoutAtual.elementos.reduce(function (mx, e) {
      return Math.max(mx, e.ordem);
    }, 0) + 1;
    layoutAtual.elementos.push(el);
    selElId = el.id;
    desenharPrevia();
  }
  function sincronizarCodigo() {
    var tipo = document.getElementById('pm-imp-codigo-tipo').value;
    var existe = layoutAtual.elementos.filter(function (e) { return e.tipo === 'codigo'; })[0];
    if (tipo === 'nenhum' && existe) {
      layoutAtual.elementos = layoutAtual.elementos.filter(function (e) { return e.tipo !== 'codigo'; });
      if (selElId === existe.id) selElId = '';
    } else if (tipo !== 'nenhum' && !existe) {
      var base = num(document.getElementById('pm-imp-fonte-tamanho').value, 11);
      layoutAtual.elementos.push({ id: novoIdEl(), tipo: 'codigo', x: 4, y: 68,
        largura: 92, altura: 29, alinhamento: 'center',
        fonte_pt: Math.max(6, Math.round(base * 0.8)), negrito: false,
        ordem: layoutAtual.elementos.length + 1 });
    }
    desenharPrevia();
  }
  /* Imagem do aparelho: reduz/comprime no navegador p/ data URL
   * ≤ ~350 KB antes de entrar no layout. */
  function imagemParaDataUrl(arquivo) {
    return new Promise(function (resolve, reject) {
      var url = URL.createObjectURL(arquivo);
      var img = new Image();
      img.onload = function () {
        URL.revokeObjectURL(url);
        var escala = Math.min(1, 900 / Math.max(img.naturalWidth, img.naturalHeight));
        var tentativas = [1, 0.75, 0.55, 0.4, 0.3];
        for (var t = 0; t < tentativas.length; t++) {
          var w = Math.max(1, Math.round(img.naturalWidth * escala * tentativas[t]));
          var h = Math.max(1, Math.round(img.naturalHeight * escala * tentativas[t]));
          var canvas = document.createElement('canvas');
          canvas.width = w; canvas.height = h;
          var ctx = canvas.getContext('2d');
          ctx.fillStyle = '#ffffff';
          ctx.fillRect(0, 0, w, h);
          ctx.drawImage(img, 0, 0, w, h);
          var qualidades = [0.85, 0.7, 0.55, 0.4];
          for (var q = 0; q < qualidades.length; q++) {
            var dataUrl = canvas.toDataURL('image/jpeg', qualidades[q]);
            if (dataUrl.length <= 350000) { resolve(dataUrl); return; }
          }
        }
        reject(new Error('Imagem grande demais mesmo reduzida. Use uma imagem menor.'));
      };
      img.onerror = function () {
        URL.revokeObjectURL(url);
        reject(new Error('Não consegui ler essa imagem. Tente outro arquivo.'));
      };
      img.src = url;
    });
  }
  function ligarEditor() {
    var palco = document.getElementById('pm-imp-previa-palco');
    palco.addEventListener('pointerdown', function (ev) {
      if (ev.target === palco) selecionar('');
    });
    document.getElementById('pm-imp-add-campo-btn').addEventListener('click', function () {
      var campo = document.getElementById('pm-imp-add-campo').value;
      if (!campo) return;
      var base = num(document.getElementById('pm-imp-fonte-tamanho').value, 11);
      adicionarElemento({ id: novoIdEl(), tipo: 'campo', campo: campo, x: 4, y: 40,
        largura: 92, altura: 14, alinhamento: 'left',
        fonte_pt: fontePadraoCampo(campo, base), negrito: negritoPadraoCampo(campo) });
    });
    document.getElementById('pm-imp-add-texto').addEventListener('click', function () {
      var base = num(document.getElementById('pm-imp-fonte-tamanho').value, 11);
      adicionarElemento({ id: novoIdEl(), tipo: 'texto', texto: 'Texto', x: 24, y: 42,
        largura: 52, altura: 14, alinhamento: 'center', fonte_pt: base, negrito: false });
      var input = document.getElementById('pm-imp-sel-texto');
      if (input) { input.focus(); input.select(); }
    });
    var arquivo = document.getElementById('pm-imp-imagem-arquivo');
    document.getElementById('pm-imp-add-imagem').addEventListener('click', function () {
      arquivo.click();
    });
    arquivo.addEventListener('change', function () {
      var f = arquivo.files && arquivo.files[0];
      arquivo.value = '';
      if (!f) return;
      imagemParaDataUrl(f).then(function (src) {
        adicionarElemento({ id: novoIdEl(), tipo: 'imagem', src: src, x: 34, y: 28,
          largura: 32, altura: 40, alinhamento: 'center', fonte_pt: 11, negrito: false });
      }).catch(function (e) { feedback(e.message, 'err'); });
    });
    document.getElementById('pm-imp-add-imagem-url').addEventListener('click', function () {
      var input = document.getElementById('pm-imp-imagem-url');
      var src = input.value.trim();
      if (!/^https:\/\/[^\s]+$/i.test(src)) {
        feedback('Informe a URL https da imagem.', 'warn');
        input.focus();
        return;
      }
      input.value = '';
      adicionarElemento({ id: novoIdEl(), tipo: 'imagem', src: src, x: 34, y: 28,
        largura: 32, altura: 40, alinhamento: 'center', fonte_pt: 11, negrito: false });
    });
    document.getElementById('pm-imp-sel-texto').addEventListener('input', function (ev) {
      var el = elementoSel();
      if (!el || el.tipo !== 'texto') return;
      el.texto = ev.target.value;
      var div = document.querySelector('.pm-imp-el[data-id="' + el.id + '"] .pm-imp-el-conteudo');
      if (div) div.textContent = el.texto || 'Texto';
    });
    document.querySelectorAll('[data-sel-acao]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var el = elementoSel();
        if (!el) return;
        var acao = btn.dataset.selAcao;
        if (acao.indexOf('alinhar-') === 0) el.alinhamento = acao.slice(8);
        else if (acao === 'centralizar') {
          el.x = arred2((100 - el.largura) / 2);
          el.alinhamento = 'center';
        } else if (acao === 'fonte-menos') el.fonte_pt = clampNum(el.fonte_pt - 1, 5, 72);
        else if (acao === 'fonte-mais') el.fonte_pt = clampNum(el.fonte_pt + 1, 5, 72);
        else if (acao === 'negrito') el.negrito = !el.negrito;
        else if (acao === 'frente') {
          el.ordem = layoutAtual.elementos.reduce(function (mx, e) {
            return Math.max(mx, e.ordem);
          }, 0) + 1;
        } else if (acao === 'excluir') { excluirElemento(el); return; }
        desenharPrevia();
      });
    });
    var timerResize = null;
    window.addEventListener('resize', function () {
      clearTimeout(timerResize);
      timerResize = setTimeout(desenharPrevia, 120);
    });
  }

  selSituacao.innerHTML = Object.keys(catalogo.situacoes || {}).map(function (k) {
    return '<option value="' + esc(k) + '">' + esc(catalogo.situacoes[k].rotulo || k) + '</option>';
  }).join('');
  selSituacao.addEventListener('change', function () { preencherModelos(0); });
  selModelo.addEventListener('change', function () {
    modeloAtualId = Number(selModelo.value) || 0;
    carregarModeloNoFormulario();
  });
  ['pm-imp-nome', 'pm-imp-largura', 'pm-imp-altura', 'pm-imp-fonte',
   'pm-imp-fonte-tamanho', 'pm-imp-previa-impressora'].forEach(function (id) {
    var el = document.getElementById(id);
    if (el) { el.addEventListener('input', desenharPrevia); el.addEventListener('change', desenharPrevia); }
  });
  document.getElementById('pm-imp-codigo-tipo').addEventListener('change', sincronizarCodigo);
  ligarEditor();
  document.getElementById('pm-imp-modelo-novo').addEventListener('click', function () {
    modeloAtualId = 0;
    selModelo.value = '';
    carregarModeloNoFormulario();
    document.getElementById('pm-imp-nome').focus();
  });
  document.getElementById('pm-imp-modelo-form').addEventListener('submit', function (ev) {
    ev.preventDefault();
    feedback('');
    post(app.dataset.urlModeloSalvar, modeloDoFormulario()).then(function (d) {
      estado.modelos = d.modelos || estado.modelos;
      preencherModelos(d.modelo ? d.modelo.id : modeloAtualId);
      feedback(d.mensagem || 'Modelo salvo.', 'ok');
    }).catch(function (e) { feedback(e.message, 'err'); });
  });
  document.getElementById('pm-imp-modelo-padrao').addEventListener('click', function () {
    if (!modeloAtualId) { feedback('Salve o modelo antes de torná-lo padrão.', 'warn'); return; }
    post(app.dataset.urlModeloPadrao, { id: modeloAtualId }).then(function (d) {
      estado.modelos = d.modelos || estado.modelos;
      preencherModelos(modeloAtualId);
      feedback(d.mensagem || 'Modelo padrão definido.', 'ok');
    }).catch(function (e) { feedback(e.message, 'err'); });
  });
  document.getElementById('pm-imp-modelo-excluir').addEventListener('click', function () {
    if (!modeloAtualId) { feedback('Selecione um modelo salvo para excluir.', 'warn'); return; }
    if (!window.confirm('Excluir este modelo de etiqueta?')) return;
    post(app.dataset.urlModeloExcluir, { id: modeloAtualId }).then(function (d) {
      estado.modelos = d.modelos || estado.modelos;
      preencherModelos(0);
      feedback(d.mensagem || 'Modelo excluído.', 'ok');
    }).catch(function (e) { feedback(e.message, 'err'); });
  });

  /* ---------- impressora padrão + ícones ---------- */
  /* Prévia do botão da OS (v2.0.4): 1 botão só-ícones ao lado dos
   * nativos; escolha/ordem na central (os_automatica_*), ícone de
   * cada tipo aqui nos padrões. Sem escolha, botão não aparece. */
  function desenharOsAuto() {
    var caixa = document.getElementById('pm-imp-os-auto');
    if (!caixa) return;
    var config = estado.config || {};
    var tipos = [
      { id: 'termica', chave: 'os_automatica_termica', tipo: 'termo', icone: 'receipt', rotulo: 'térmica (cupom)' },
      { id: 'etiqueta_os', chave: 'os_automatica_etiqueta_os', tipo: 'os_equipamento', icone: 'qr-code', rotulo: 'etiqueta da OS' },
      { id: 'a4', chave: 'os_automatica_a4', tipo: 'documento_a4', icone: 'file-text', rotulo: 'A4' },
      { id: 'codigo_barras', chave: 'os_automatica_codigo_barras', tipo: 'codigo_barras', icone: 'barcode', rotulo: 'etiqueta de código de barras' },
      { id: 'envio_retirada', chave: 'os_automatica_envio_retirada', tipo: 'envio_retirada', icone: 'package', rotulo: 'etiqueta de envio / retirada' }
    ];
    var porId = {};
    tipos.forEach(function (t) {
      var ligado = config[t.chave];
      if (ligado === undefined || ligado === null) {
        ligado = ['termica', 'etiqueta_os', 'a4'].indexOf(t.id) >= 0;
      }
      if (config.botoes_os !== false && ligado) porId[t.id] = t;
    });
    var apelidos = { cupom: 'termica', etiqueta: 'etiqueta_os', os: 'etiqueta_os',
      documento_a4: 'a4', barras: 'codigo_barras', envio: 'envio_retirada', retirada: 'envio_retirada' };
    var lista = [];
    String(config.os_automatica_ordem || 'termica,etiqueta_os,a4').toLowerCase()
      .split(/[^a-z0-9_]+/).forEach(function (nome) {
        var t = porId[apelidos[nome] || nome];
        if (t && lista.indexOf(t) < 0) lista.push(t);
      });
    tipos.forEach(function (t) { if (porId[t.id] && lista.indexOf(t) < 0) lista.push(t); });
    var link = '<a class="pm-etq-btn" href="' + esc(app.dataset.urlConfigCentral || '#')
      + '">Escolher impressões</a>';
    if (!lista.length) {
      caixa.innerHTML = '<span class="pm-etq-muted">Sem botão na OS.</span>' + link;
      return;
    }
    var icones = lista.map(function (t) {
      var linha = document.querySelector('.pm-imp-padrao-linha[data-tipo="' + t.tipo + '"]');
      var sel = linha ? linha.querySelector('[data-campo="icone"]') : null;
      var pd = padroes().filter(function (x) { return x.tipo_impressao === t.tipo; })[0];
      return iconeSvg((sel && sel.value) || (pd && pd.icone) || t.icone);
    }).join('');
    var titulo = 'Imprimir: ' + lista.map(function (t) { return t.rotulo; }).join(' + ');
    caixa.innerHTML = '<span class="pm-imp-os-auto-btn" title="' + esc(titulo)
      + '" aria-label="' + esc(titulo) + '">' + icones + '</span>' + link;
  }

  function desenharPadroes() {
    var caixa = document.getElementById('pm-imp-padroes');
    var opcoesImp = '<option value="">Impressora do navegador (sem padrão)</option>'
      + impressoras().filter(function (i) { return i.ativo; }).map(function (i) {
        return '<option value="' + i.id + '">' + esc(i.nome) + ' · ' + esc(i.largura_mm)
          + ' mm · ' + esc(i.tipo) + '</option>';
      }).join('');
    caixa.innerHTML = padroes().map(function (pd) {
      var iconeAtual = pd.icone || 'printer';
      return '<div class="pm-imp-padrao-linha" data-tipo="' + esc(pd.tipo_impressao) + '">'
        + '<div class="pm-imp-padrao-titulo">' + esc(pd.rotulo)
        + '<small>' + esc(pd.tipo_impressao) + '</small></div>'
        + '<div><label>Impressora</label><select data-campo="impressora">'
        + opcoesImp + '</select></div>'
        + '<div><label>Ícone</label><select data-campo="icone">'
        + Object.keys(catalogo.icones || {}).map(function (k) {
          return '<option value="' + esc(k) + '"' + (k === iconeAtual ? ' selected' : '')
            + '>' + esc(catalogo.icones[k]) + '</option>';
        }).join('') + '</select></div>'
        + '<div class="pm-etq-actions"><span class="pm-imp-icone-preview" data-preview>'
        + iconeSvg(iconeAtual) + '</span>'
        + '<label class="pm-etq-check"><input type="checkbox" data-campo="mostrar"'
        + (pd.mostrar_botao ? ' checked' : '') + ' /> Mostrar</label></div>'
        + '</div>';
    }).join('');
    caixa.querySelectorAll('.pm-imp-padrao-linha').forEach(function (linha) {
      var pd = padroes().filter(function (p) { return p.tipo_impressao === linha.dataset.tipo; })[0];
      var selImp = linha.querySelector('[data-campo="impressora"]');
      if (pd && pd.impressora) selImp.value = String(pd.impressora.id);
      var selIcone = linha.querySelector('[data-campo="icone"]');
      selIcone.addEventListener('change', function () {
        linha.querySelector('[data-preview]').innerHTML = iconeSvg(selIcone.value);
        desenharOsAuto();
      });
    });
    desenharOsAuto();
  }
  document.getElementById('pm-imp-padroes-salvar').addEventListener('click', function () {
    var lista = [];
    document.querySelectorAll('.pm-imp-padrao-linha').forEach(function (linha) {
      lista.push({
        tipo_impressao: linha.dataset.tipo,
        impressora_id: Number(linha.querySelector('[data-campo="impressora"]').value) || null,
        icone: linha.querySelector('[data-campo="icone"]').value,
        mostrar_botao: linha.querySelector('[data-campo="mostrar"]').checked
      });
    });
    post(app.dataset.urlPadroesSalvar, { padroes: lista }).then(function (d) {
      estado.padroes = d.padroes || estado.padroes;
      desenharPadroes();
      feedback(d.mensagem || 'Padrões salvos.', 'ok');
    }).catch(function (e) { feedback(e.message, 'err'); });
  });

  /* ---------- impressoras ---------- */
  var selImpressora = document.getElementById('pm-imp-impressora');
  function preencherImpressoras(manterId) {
    selImpressora.innerHTML = impressoras().map(function (i) {
      return '<option value="' + i.id + '">' + esc(i.nome) + ' · '
        + esc(i.perfil_rotulo || i.perfil) + (i.ativo ? '' : ' (inativa)') + '</option>';
    }).join('') || '<option value="">Nenhuma impressora cadastrada</option>';
    var alvo = impressoras().filter(function (i) { return i.id === manterId; })[0]
      || impressoras()[0];
    impressoraAtualId = alvo ? alvo.id : 0;
    selImpressora.value = impressoraAtualId ? String(impressoraAtualId) : '';
    var selPrevia = document.getElementById('pm-imp-previa-impressora');
    var previaAtual = selPrevia.value;
    selPrevia.innerHTML = '<option value="">Folha do navegador</option>'
      + impressoras().filter(function (i) { return i.ativo; }).map(function (i) {
        return '<option value="' + i.id + '">' + esc(i.nome) + ' · ' + esc(i.largura_mm)
          + ' mm · ' + esc(i.colunas) + ' coluna(s)</option>';
      }).join('');
    if (previaAtual) selPrevia.value = previaAtual;
    carregarImpressoraNoFormulario();
    desenharPadroes();
  }
  function carregarImpressoraNoFormulario() {
    var imp = impressoras().filter(function (i) { return i.id === impressoraAtualId; })[0];
    var perfis = {};
    Object.keys(catalogo.perfis_impressora || {}).forEach(function (k) {
      perfis[k] = catalogo.perfis_impressora[k].rotulo || k;
    });
    preencherSelect(document.getElementById('pm-imp-imp-perfil'), perfis,
      imp ? imp.perfil : 'argox_80');
    document.getElementById('pm-imp-imp-nome').value = imp ? imp.nome : '';
    document.getElementById('pm-imp-imp-tipo').value = imp ? imp.tipo : 'etiqueta';
    document.getElementById('pm-imp-imp-largura').value = imp ? imp.largura_mm : 80;
    document.getElementById('pm-imp-imp-colunas').value = String(imp ? imp.colunas : 2);
    document.getElementById('pm-imp-imp-offset-x').value = imp ? imp.offset_x_mm : 0;
    document.getElementById('pm-imp-imp-offset-y').value = imp ? imp.offset_y_mm : 0;
    document.getElementById('pm-imp-imp-windows').value = imp ? (imp.nome_windows || '') : '';
    document.getElementById('pm-imp-imp-ativo').checked = imp ? !!imp.ativo : true;
  }
  selImpressora.addEventListener('change', function () {
    impressoraAtualId = Number(selImpressora.value) || 0;
    carregarImpressoraNoFormulario();
  });
  document.getElementById('pm-imp-imp-perfil').addEventListener('change', function (ev) {
    var perfil = (catalogo.perfis_impressora || {})[ev.target.value];
    if (!perfil) return;
    document.getElementById('pm-imp-imp-tipo').value = perfil.tipo;
    document.getElementById('pm-imp-imp-largura').value = perfil.largura_mm;
    document.getElementById('pm-imp-imp-colunas').value = String(perfil.colunas || 1);
  });
  document.getElementById('pm-imp-impressora-nova').addEventListener('click', function () {
    impressoraAtualId = 0;
    selImpressora.value = '';
    carregarImpressoraNoFormulario();
    document.getElementById('pm-imp-imp-nome').focus();
  });
  document.getElementById('pm-imp-impressora-form').addEventListener('submit', function (ev) {
    ev.preventDefault();
    post(app.dataset.urlImpressoraSalvar, {
      id: impressoraAtualId,
      nome: document.getElementById('pm-imp-imp-nome').value.trim(),
      perfil: document.getElementById('pm-imp-imp-perfil').value,
      tipo: document.getElementById('pm-imp-imp-tipo').value,
      largura_mm: num(document.getElementById('pm-imp-imp-largura').value, 80),
      colunas: Number(document.getElementById('pm-imp-imp-colunas').value) || 1,
      offset_x_mm: num(document.getElementById('pm-imp-imp-offset-x').value, 0),
      offset_y_mm: num(document.getElementById('pm-imp-imp-offset-y').value, 0),
      nome_windows: document.getElementById('pm-imp-imp-windows').value.trim(),
      ativo: document.getElementById('pm-imp-imp-ativo').checked
    }).then(function (d) {
      estado.impressoras = d.impressoras || estado.impressoras;
      estado.padroes = d.padroes || estado.padroes;
      preencherImpressoras(impressoraAtualId);
      desenharPrevia();
      feedback(d.mensagem || 'Impressora salva.', 'ok');
    }).catch(function (e) { feedback(e.message, 'err'); });
  });
  document.getElementById('pm-imp-impressora-excluir').addEventListener('click', function () {
    if (!impressoraAtualId) { feedback('Selecione uma impressora salva para excluir.', 'warn'); return; }
    if (!window.confirm('Excluir esta impressora? Tipos que a usam voltam à impressora do navegador.')) return;
    post(app.dataset.urlImpressoraExcluir, { id: impressoraAtualId }).then(function (d) {
      estado.impressoras = d.impressoras || estado.impressoras;
      estado.padroes = d.padroes || estado.padroes;
      preencherImpressoras(0);
      desenharPrevia();
      feedback(d.mensagem || 'Impressora excluída.', 'ok');
    }).catch(function (e) { feedback(e.message, 'err'); });
  });

  /* ---------- servidor + log ---------- */
  function desenharServidor() {
    var el = document.getElementById('pm-imp-servidor-estado');
    var srv = estado.servidor;
    el.textContent = srv
      ? 'Servidor "' + srv.nome + '" · token ativo'
        + (srv.ultimo_contato_em ? ' · último contato em ' + srv.ultimo_contato_em : ' · sem contato ainda')
      : 'Sem token gerado.';
  }
  document.getElementById('pm-imp-servidor-token').addEventListener('click', function () {
    if (!window.confirm('Gerar token novo? O token anterior para de valer e o servidor Windows precisa do novo.')) return;
    post(app.dataset.urlServidorToken, { nome: 'Servidor de impressões (Windows)' })
      .then(function (d) {
        var box = document.getElementById('pm-imp-token-box');
        box.hidden = false;
        box.textContent = 'Token (mostrado uma vez, copie agora): ' + (d.servidor_token || '');
        feedback(d.mensagem || 'Token gerado.', 'warn');
        return get(app.dataset.urlImpressoesEstado);
      })
      .then(function (d) { if (d) { estado = d; desenharServidor(); } })
      .catch(function (e) { feedback(e.message, 'err'); });
  });
  function carregarLog() {
    logCarregado = true;
    var status = document.getElementById('pm-imp-log-status').value;
    var terminal = document.getElementById('pm-imp-log-terminal').value.trim();
    var url = app.dataset.urlLog + '?limite=50'
      + (status ? '&status=' + encodeURIComponent(status) : '')
      + (terminal ? '&terminal=' + encodeURIComponent(terminal) : '');
    get(url).then(function (d) {
      var linhas = d.log || [];
      document.getElementById('pm-imp-log-info').textContent =
        linhas.length + ' registro(s)'
        + (d.servidor_ultimo_contato_em
          ? ' · servidor sincronizou em ' + d.servidor_ultimo_contato_em : '');
      var resumo = d.por_terminal || [];
      document.getElementById('pm-imp-log-resumo').innerHTML = resumo.length
        ? '<p class="pm-etq-muted">Últimos 7 dias por terminal: '
          + resumo.map(function (t) {
            return esc(t.terminal) + ' · ' + esc(t.status) + ' ' + esc(t.total);
          }).join(' &nbsp;|&nbsp; ') + '</p>'
        : '';
      document.getElementById('pm-imp-log').innerHTML = linhas.length
        ? '<div class="pm-etq-tabela-wrap"><table class="pm-etq-tabela"><thead><tr>'
          + '<th>Quando</th><th>Tipo</th><th>Documento</th><th>Impressora</th>'
          + '<th>Qtd.</th><th>Terminal</th><th>Status</th><th></th></tr></thead><tbody>'
          + linhas.map(function (l, indice) {
            return '<tr><td>' + esc(l.impresso_em || l.created_at || '') + '</td>'
              + '<td>' + esc(l.tipo_rotulo || l.tipo_impressao) + '</td>'
              + '<td>' + esc([l.documento_tipo, l.documento_ref].filter(Boolean).join(' '))
              + (l.modelo_nome ? '<br /><small>' + esc(l.modelo_nome) + '</small>' : '') + '</td>'
              + '<td>' + esc(l.impressora_nome || '—') + '</td>'
              + '<td class="pm-etq-num">' + esc(l.quantidade) + '</td>'
              + '<td>' + esc(l.terminal_nome || l.terminal_id
                  || (l.origem === 'servidor_windows' ? 'Servidor Windows' : 'Web')) + '</td>'
              + '<td>' + esc(l.status) + (l.detalhe ? '<br /><small>' + esc(l.detalhe) + '</small>' : '')
              + '</td><td>' + (l.reimprimir
                  ? '<button type="button" class="pm-etq-btn pm-etq-btn-sm" data-reimprimir="'
                    + indice + '">Reimprimir</button>' : '') + '</td></tr>';
          }).join('') + '</tbody></table></div>'
        : '<div class="pm-etq-vazio">Nenhuma impressão registrada neste filtro.</div>';
      document.querySelectorAll('[data-reimprimir]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var linha = linhas[parseInt(btn.dataset.reimprimir, 10)];
          if (!linha || !linha.reimprimir) return;
          var form = document.createElement('form');
          form.method = 'post';
          form.action = app.dataset.urlImprimir;
          form.target = '_blank';
          var campoCsrf = document.createElement('input');
          campoCsrf.type = 'hidden'; campoCsrf.name = csrfName; campoCsrf.value = csrfHash;
          form.appendChild(campoCsrf);
          var campo = document.createElement('input');
          campo.type = 'hidden'; campo.name = 'payload';
          campo.value = JSON.stringify(linha.reimprimir);
          form.appendChild(campo);
          document.body.appendChild(form);
          form.submit();
          form.remove();
          feedback('Reimpressão aberta em outra aba.', 'ok');
        });
      });
    }).catch(function (e) { feedback(e.message, 'err'); });
  }
  function conferirApp() {
    var el = document.getElementById('pm-imp-terminal-estado');
    el.textContent = 'Conferindo o app deste terminal…';
    if (!window.PMImpressaoLocal) {
      el.textContent = 'App de impressão local não carregou nesta tela.';
      return;
    }
    window.PMImpressaoLocal.estado().then(function (est) {
      var nomes = (est.impressoras || []).map(function (i) {
        return i.nome || i.name || '';
      }).filter(Boolean);
      el.textContent = 'App aberto' + (est.versao ? ' (v' + est.versao + ')' : '')
        + (est.terminal_nome ? ' · terminal ' + est.terminal_nome : '')
        + ' · impressoras: ' + (nomes.join(', ') || 'nenhuma')
        + (est.logs_pendentes
            ? ' · ' + est.logs_pendentes + ' impressão(ões) na fila p/ sincronizar' : ' · fila vazia')
        + (est.impressoras_erro ? ' · erro ao listar impressoras: ' + est.impressoras_erro : '');
    }).catch(function () {
      el.textContent = 'App não respondeu neste terminal: abra o PM-Impressao.exe e confira de novo.';
    });
  }
  document.getElementById('pm-imp-log-atualizar').addEventListener('click', carregarLog);
  document.getElementById('pm-imp-log-status').addEventListener('change', carregarLog);
  document.getElementById('pm-imp-conferir-app').addEventListener('click', conferirApp);

  /* ---------- início ---------- */
  preencherImpressoras(0);
  preencherModelos(0);
  desenharServidor();
})();
