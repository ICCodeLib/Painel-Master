'use strict';
/* Compras v1.0.1 — tela só apresentação; dados pelo Painel via
 * controller ajax_* da base. POSTs serializados numa fila única com
 * renovação de CSRF em toda resposta e repetição única em 403 sem
 * JSON (guia itens 58/60). Sem style= nem JS inline (CSP da base). */
(function () {
  if (window.__pmComprasCarregado) return; window.__pmComprasCarregado = true;
  var __alerta = document.getElementById('pm-cp-js-alerta'); if (__alerta) __alerta.hidden = true;
  var app = document.getElementById('pm-compras-app');
  if (!app) return;
  var dados = {};
  try { dados = JSON.parse(document.getElementById('pm-compras-dados').textContent || '{}'); } catch (e) { dados = {}; }
  var csrfName = app.dataset.csrfName || '';
  var csrfHash = app.dataset.csrfHash || '';
  var fila = Promise.resolve();

  function esc(v) {
    return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function moeda(v) {
    return 'R$ ' + Number(v || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }
  function dataBr(v) {
    if (!v) return '—';
    var p = String(v).slice(0, 10).split('-');
    return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : String(v);
  }
  function hojeIso() { var d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
  function isoMaisDias(dias) { var d = new Date(); d.setDate(d.getDate() + (Number(dias) || 0)); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
  function formasHtml(selecionada) {
    return ['Boleto', 'Pix', 'Dinheiro', 'Cartão de Crédito', 'Cartão de Débito', 'Transferência TED', 'Promissória']
      .map(function (f) { return '<option' + (f === selecionada ? ' selected' : '') + '>' + f + '</option>'; }).join('');
  }
  /* Forma + data + ja pago juntos (confirmacao e detalhe): ja pago
   * trava parcelas em 1 e a data vira data do pagamento. */
  function ligarJaPago(idPago, idData, idLabel, idParcelas, vencimentoPadrao) {
    var pago = document.getElementById(idPago), data = document.getElementById(idData);
    var label = document.getElementById(idLabel), parcelas = idParcelas ? document.getElementById(idParcelas) : null;
    if (!pago || !data) return;
    pago.addEventListener('change', function () {
      if (label) label.textContent = pago.checked ? 'Data do pagamento (já pago)' : 'Vencimento (1ª parcela)';
      if (pago.checked) { data.value = hojeIso(); if (parcelas) { parcelas.value = '1'; parcelas.disabled = true; } }
      else { if (data.value === hojeIso()) data.value = vencimentoPadrao; if (parcelas) parcelas.disabled = false; }
    });
  }
  function num(v) {
    if (typeof v === 'number') return v;
    var s = String(v || '').trim().replace(/\s/g, '');
    if (s.indexOf(',') >= 0) s = s.replace(/\./g, '').replace(',', '.');
    var n = parseFloat(s);
    return isNaN(n) ? 0 : n;
  }
  function uuid() {
    if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
    return 'cp-' + Date.now() + '-' + Math.random().toString(16).slice(2);
  }
  function feedback(msg, tipo) {
    // Erro não deixa "Carregando…" para sempre (1.0.1).
    if (msg && tipo === 'err') {
      document.querySelectorAll('*').forEach(function (el) {
        if (!el.children.length && /^Carregando/.test(el.textContent.trim())) el.textContent = msg;
      });
    }
    var el = document.getElementById('pm-cp-feedback');
    if (!el) return;
    el.hidden = !msg;
    el.className = 'pm-cp-alert pm-cp-alert-' + (tipo || 'ok');
    el.textContent = msg || '';
    if (msg) el.scrollIntoView({ block: 'nearest' });
  }
  function avisosHtml(avisos) {
    if (!avisos || !avisos.length) return '';
    return '<div class="pm-cp-alert pm-cp-alert-warn">' + avisos.map(esc).join('<br>') + '</div>';
  }
  function badgeStatus(status) {
    var mapa = {
      confirmada: ['Confirmada', 'ok'], pendente_estoque: ['Pendente de estoque', 'warn'],
      pendente_financeiro: ['Pendente financeiro', 'warn'], aberta: ['Aberta', 'info'],
      cancelada: ['Cancelada', 'err'], pendente: ['Pendente', 'warn'],
      pago: ['Pago', 'ok'], vencido: ['Vencido', 'err']
    };
    var m = mapa[status] || [status || '—', ''];
    return '<span class="pm-cp-badge' + (m[1] ? ' pm-cp-badge-' + m[1] : '') + '">' + esc(m[0]) + '</span>';
  }

  function parseSeguro(texto) {
    try { return JSON.parse(texto); } catch (e) { return null; }
  }
  function renovarCsrf(json) {
    if (json && json.csrf_hash) csrfHash = json.csrf_hash;
  }
  function pedirEstado() {
    return fetch(app.dataset.urlEstado, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.text(); })
      .then(function (t) { renovarCsrf(parseSeguro(t)); })
      .catch(function () { /* mantém token atual */ });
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
          throw new Error('Resposta inválida do servidor (HTTP ' + r.status + ' em ' + url + '). Recarregue a página e tente de novo.');
        }
        if (!json.ok) throw new Error(json.error || 'Falha na operação. Tente de novo.');
        return json.data || {};
      });
    });
  }
  /* POST serializado: nunca dois ao mesmo tempo disputando o CSRF. */
  function post(url, payload) {
    var resultado = fila.then(function () { return requisicao(url, 'POST', payload, false); });
    fila = resultado.then(function () {}, function () {});
    return resultado;
  }
  function get(url) { return requisicao(url, 'GET', null, false); }

  /* Combobox de busca (fornecedor/produto) com setas+Enter/Esc. */
  function combobox(wrap, url, rotulo, aoEscolher) {
    var input = wrap.querySelector('input[type="search"]');
    var lista = wrap.querySelector('.pm-cp-resultados');
    var timer = null, itens = [], ativo = -1;
    function fechar() { lista.hidden = true; lista.innerHTML = ''; ativo = -1; }
    function desenhar() {
      if (!itens.length) {
        lista.innerHTML = '<div class="pm-cp-resultado">Nada encontrado. Ajuste a busca ou cadastre novo.</div>';
      } else {
        lista.innerHTML = itens.map(function (it, i) {
          return '<button type="button" class="pm-cp-resultado' + (i === ativo ? ' pm-cp-selecionado' : '')
            + '" data-i="' + i + '">' + esc(rotulo(it).titulo)
            + (rotulo(it).detalhe ? '<small>' + esc(rotulo(it).detalhe) + '</small>' : '') + '</button>';
        }).join('');
      }
      lista.hidden = false;
      lista.querySelectorAll('button[data-i]').forEach(function (b) {
        b.addEventListener('click', function () { escolher(itens[Number(b.dataset.i)]); });
      });
    }
    function escolher(it) { if (!it) return; fechar(); input.value = ''; aoEscolher(it); }
    input.addEventListener('input', function () {
      clearTimeout(timer);
      var busca = input.value.trim();
      if (busca.length < 2) { fechar(); return; }
      timer = setTimeout(function () {
        get(url + '?busca=' + encodeURIComponent(busca)).then(function (data) {
          itens = data.fornecedores || data.produtos || [];
          ativo = itens.length ? 0 : -1;
          desenhar();
        }).catch(function (e) {
          itens = [];
          lista.innerHTML = '<div class="pm-cp-resultado">' + esc(e.message) + '</div>';
          lista.hidden = false;
        });
      }, 300);
    });
    input.addEventListener('keydown', function (ev) {
      if (lista.hidden) return;
      if (ev.key === 'ArrowDown') { ev.preventDefault(); ativo = Math.min(itens.length - 1, ativo + 1); desenhar(); }
      else if (ev.key === 'ArrowUp') { ev.preventDefault(); ativo = Math.max(0, ativo - 1); desenhar(); }
      else if (ev.key === 'Enter') { ev.preventDefault(); escolher(itens[ativo]); }
      else if (ev.key === 'Escape') { fechar(); }
    });
    document.addEventListener('click', function (ev) { if (!wrap.contains(ev.target)) fechar(); });
  }

  /* ---------- Lista resumida ---------- */
  function renderLista(compras) {
    var el = document.getElementById('pm-cp-lista');
    if (!el) return;
    if (!compras.length) {
      el.innerHTML = '<div class="pm-cp-vazio">Nenhuma compra ainda. Importe um XML, cole o texto do comprovante ou lance uma compra manual abaixo.</div>';
      return;
    }
    el.innerHTML = '<div class="pm-cp-tabela-wrap"><table class="pm-cp-tabela"><thead><tr>'
      + '<th>Fornecedor</th><th>Número</th><th>Data</th><th class="pm-cp-num">Total</th><th>Status</th><th></th>'
      + '</tr></thead><tbody>'
      + compras.map(function (c) {
        return '<tr><td>' + esc(c.fornecedor || '—') + '<br><span class="pm-cp-muted">' + esc(c.codigo || '') + '</span></td>'
          + '<td>' + esc(c.numero || '—') + '</td><td>' + esc(dataBr(c.data)) + '</td>'
          + '<td class="pm-cp-num">' + moeda(c.valor_total) + '</td><td>' + badgeStatus(c.status) + '</td>'
          + '<td><a class="pm-cp-btn pm-cp-btn-sm" href="' + app.dataset.urlDetalhe + '/' + c.id + '">Abrir</a></td></tr>';
      }).join('')
      + '</tbody></table></div>';
  }
  function carregarLista() {
    var busca = (document.getElementById('pm-cp-busca') || {}).value || '';
    var status = (document.getElementById('pm-cp-filtro-status') || {}).value || '';
    get(app.dataset.urlListar + '?busca=' + encodeURIComponent(busca.trim()) + '&status=' + encodeURIComponent(status))
      .then(function (d) { renderLista(d.compras || []); })
      .catch(function (e) { feedback(e.message, 'err'); });
  }

  /* ---------- Prévia editável (XML/texto/manual) ---------- */
  var previa = null; /* {origem, xml_texto, xml_base64, nota, fornecedor, itens[], credito} */

  function itemHtml(it, i) {
    var acao = it.acao_sugerida || (it.produto_sugerido ? 'vincular' : 'cadastrar');
    var prod = it.produto_sugerido || null;
    return '<div class="pm-cp-item" data-item="' + i + '">'
      + '<h4>Item ' + (i + 1) + ' — ' + esc(it.descricao || '') + '</h4>'
      + (it.codigo || it.ean ? '<p class="pm-cp-muted">Código fornecedor: ' + esc(it.codigo || '—') + ' · EAN: ' + esc(it.ean || '—') + (it.ncm ? ' · NCM: ' + esc(it.ncm) : '') + '</p>' : '')
      + '<div class="pm-cp-grid">'
      + '<div><label>Descrição</label><input type="text" data-campo="descricao" value="' + esc(it.descricao || '') + '" /></div>'
      + '<div><label>Quantidade (nota)</label><input type="text" inputmode="decimal" data-campo="quantidade" value="' + esc(it.quantidade) + '" /></div>'
      + '<div><label>Quantidade recebida (conferência)</label><input type="text" inputmode="decimal" data-campo="quantidade_recebida" value="' + esc(it.quantidade_recebida == null ? it.quantidade : it.quantidade_recebida) + '" /></div>'
      + '<div><label>Valor unitário (R$)</label><input type="text" inputmode="decimal" data-campo="valor_unitario" value="' + esc(Number(it.valor_unitario || 0).toFixed(2).replace('.', ',')) + '" /></div>'
      + '<div><label>Destino do item</label><select data-campo="acao">'
      + '<option value="vincular"' + (acao === 'vincular' ? ' selected' : '') + '>Vincular a produto existente</option>'
      + '<option value="cadastrar"' + (acao === 'cadastrar' ? ' selected' : '') + '>Cadastrar produto novo</option>'
      + '<option value="ignorar">Ignorar item</option></select></div>'
      + '</div>'
      + '<div data-bloco="vincular"' + (acao === 'vincular' ? '' : ' hidden') + '>'
      + (prod ? '<div class="pm-cp-selecionado-box"><span>Produto: <strong>' + esc(prod.descricao) + '</strong> (#' + prod.id + (prod.via ? ' · via ' + esc(prod.via) : '') + ')</span>'
        + '<button type="button" class="pm-cp-btn pm-cp-btn-sm" data-trocar-produto>Trocar</button></div>' : '')
      + '<div class="pm-cp-busca-wrap" data-busca-produto' + (prod ? ' hidden' : '') + '>'
      + '<label>Buscar produto na base</label><input type="search" autocomplete="off" placeholder="Descrição ou código de barras…" />'
      + '<div class="pm-cp-resultados" hidden></div></div></div>'
      + '<div class="pm-cp-grid"><div><label class="pm-cp-check"><input type="checkbox" data-campo="serializado"'
      + (it.serializado ? ' checked' : '') + ' /> Item serializado (gera Equipamento por serial/IMEI)</label></div>'
      + '<div><label>Seriais/IMEIs (um por linha)</label><textarea data-campo="seriais" rows="2">'
      + esc((it.seriais || []).join('\n')) + '</textarea></div></div>'
      + '<div data-bloco="cadastrar"' + (acao === 'cadastrar' ? '' : ' hidden') + '>'
      + '<div class="pm-cp-grid"><div><label>Preço de venda (R$)</label>'
      + '<input type="text" inputmode="decimal" data-campo="preco_venda" value="" /></div></div></div>'
      + '</div>';
  }

  function renderPrevia() {
    var el = document.getElementById('pm-cp-previa');
    if (!el || !previa) return;
    var forn = previa.fornecedor || {};
    var existente = previa.fornecedor_existente || null;
    var nota = previa.nota || {};
    var cfg = dados.config || {};
    var html = '<div class="pm-cp-card"><h3>Prévia</h3>'
      + avisosHtml(previa.avisos)
      + (previa.ja_importada ? '<div class="pm-cp-alert pm-cp-alert-warn">Esta nota já foi importada como '
        + esc(previa.ja_importada.codigo) + '. '
        + '<a href="' + app.dataset.urlDetalhe + '/' + previa.ja_importada.id + '">Abrir compra</a></div>' : '')
      + '<div class="pm-cp-chips">'
      + (nota.numero ? '<span class="pm-cp-chip">Número<strong>' + esc(nota.numero) + (nota.serie ? ' / série ' + esc(nota.serie) : '') + '</strong></span>' : '')
      + (previa.layout ? '<span class="pm-cp-chip">Layout<strong>' + esc(previa.layout.toUpperCase()) + '</strong></span>' : '')
      + '<span class="pm-cp-chip">Total<strong>' + moeda(previa.valor_total) + '</strong></span>'
      + (previa.credito_disponivel > 0 ? '<span class="pm-cp-chip">Crédito do fornecedor<strong>' + moeda(previa.credito_disponivel) + '</strong></span>' : '')
      + '</div>'
      + '<h3>Fornecedor</h3>'
      + '<p class="pm-cp-muted">' + esc(forn.nome || 'Sem nome na nota') + (forn.documento ? ' · documento ' + esc(forn.documento) : '') + '</p>'
      + '<div class="pm-cp-grid"><div><label>Fornecedor</label>'
      + '<select id="pm-cp-forn-acao">'
      + '<option value="existente"' + (existente ? ' selected' : '') + '>Vincular a cadastro existente</option>'
      + '<option value="cadastrar"' + (!existente && forn.nome ? ' selected' : '') + '>Cadastrar fornecedor novo</option>'
      + '<option value="sem_fornecedor">Seguir sem vincular</option></select></div></div>'
      + '<div data-forn-bloco="existente">'
      + (existente ? '<div class="pm-cp-selecionado-box"><span>Fornecedor: <strong>' + esc(existente.nome) + '</strong> (#' + existente.id + ')</span>'
        + '<button type="button" class="pm-cp-btn pm-cp-btn-sm" id="pm-cp-trocar-forn">Trocar</button></div>' : '')
      + '<div class="pm-cp-busca-wrap" id="pm-cp-busca-forn-wrap"' + (existente ? ' hidden' : '') + '>'
      + '<label>Buscar fornecedor na base</label><input type="search" id="pm-cp-busca-forn" autocomplete="off" placeholder="Nome ou documento…" />'
      + '<div class="pm-cp-resultados" hidden></div></div></div>'
      + '<div data-forn-bloco="cadastrar" hidden><div class="pm-cp-grid">'
      + '<div><label>Nome do fornecedor novo</label><input type="text" id="pm-cp-forn-nome" value="' + esc(forn.nome || '') + '" /></div>'
      + '<div><label>Documento (CNPJ/CPF)</label><input type="text" id="pm-cp-forn-doc" value="' + esc(forn.documento || '') + '" /></div>'
      + '</div></div>'
      + '<h3>Itens</h3><div id="pm-cp-previa-itens">'
      + previa.itens.map(itemHtml).join('')
      + '</div>'
      + '<div class="pm-cp-actions"><button type="button" class="pm-cp-btn" id="pm-cp-add-item">+ Adicionar item</button></div>'
      + '<h3>Financeiro</h3><div class="pm-cp-grid">'
      + '<div><label>Forma de pagamento</label><select id="pm-cp-fin-forma">' + formasHtml(cfg.forma_pagamento_padrao || 'Boleto') + '</select></div>'
      + '<div><label id="pm-cp-fin-data-label">Vencimento (1ª parcela)</label><input type="date" id="pm-cp-fin-data" value="' + isoMaisDias(cfg.vencimento_dias == null ? 30 : cfg.vencimento_dias) + '" /></div>'
      + '<div><label class="pm-cp-check"><input type="checkbox" id="pm-cp-fin-pago" /> Já pago (lançamento baixado)</label></div>'
      + '<div><label>Parcelas</label><input type="number" id="pm-cp-fin-parcelas" min="1" max="12" value="' + esc(cfg.parcelas_padrao || 1) + '" /></div>'
      + '<div><label class="pm-cp-check"><input type="checkbox" id="pm-cp-fin-gerar"' + (cfg.gerar_conta_pagar === false ? '' : ' checked') + ' /> Gerar conta a pagar</label></div>'
      + '<div><label class="pm-cp-check"><input type="checkbox" id="pm-cp-fin-usar-credito"' + (previa.credito_disponivel > 0 ? ' checked' : '') + ' /> Abater crédito do fornecedor</label></div>'
      + '</div>'
      + '<div><label>Observações</label><input type="text" id="pm-cp-obs" value="" /></div>'
      + '<div class="pm-cp-actions">'
      + '<button type="button" class="pm-cp-btn pm-cp-btn-primary" id="pm-cp-btn-confirmar">Confirmar compra (estoque + conta a pagar)</button>'
      + '<button type="button" class="pm-cp-btn" id="pm-cp-btn-salvar-rascunho">Salvar rascunho</button>'
      + '<button type="button" class="pm-cp-btn" id="pm-cp-btn-anexar-previa">Anexar foto/XML</button>'
      + '<button type="button" class="pm-cp-btn" id="pm-cp-btn-cancelar-previa">Cancelar prévia</button>'
      + '</div></div>';
    el.innerHTML = html;
    el.hidden = false;
    ligarPrevia();
    el.scrollIntoView({ block: 'start' });
  }

  function ligarPrevia() {
    var acaoForn = document.getElementById('pm-cp-forn-acao');
    function atualizarForn() {
      document.querySelectorAll('[data-forn-bloco]').forEach(function (b) {
        b.hidden = b.dataset.fornBloco !== acaoForn.value;
      });
    }
    acaoForn.addEventListener('change', atualizarForn);
    atualizarForn();
    var trocarForn = document.getElementById('pm-cp-trocar-forn');
    if (trocarForn) trocarForn.addEventListener('click', function () {
      document.getElementById('pm-cp-busca-forn-wrap').hidden = false;
    });
    combobox(document.getElementById('pm-cp-busca-forn-wrap'), app.dataset.urlFornecedores,
      function (f) { return { titulo: f.nome, detalhe: (f.documento || '') + (f.fornecedor ? ' · fornecedor' : '') }; },
      function (f) {
        previa.fornecedor_existente = f;
        acaoForn.value = 'existente';
        renderPrevia();
      });
    document.querySelectorAll('#pm-cp-previa-itens .pm-cp-item').forEach(function (box) {
      var i = Number(box.dataset.item);
      var select = box.querySelector('[data-campo="acao"]');
      select.addEventListener('change', function () {
        box.querySelectorAll('[data-bloco]').forEach(function (b) { b.hidden = b.dataset.bloco !== select.value; });
      });
      var trocar = box.querySelector('[data-trocar-produto]');
      if (trocar) trocar.addEventListener('click', function () {
        box.querySelector('[data-busca-produto]').hidden = false;
      });
      combobox(box.querySelector('[data-busca-produto]'), app.dataset.urlProdutos,
        function (p) { return { titulo: p.descricao, detalhe: 'estoque ' + (p.estoque == null ? '—' : p.estoque) + ' · custo ' + moeda(p.preco_compra) }; },
        function (p) {
          coletarPrevia();
          previa.itens[i].produto_sugerido = { id: p.id, descricao: p.descricao, via: 'busca' };
          previa.itens[i].acao_sugerida = 'vincular';
          renderPrevia();
        });
    });
    document.getElementById('pm-cp-add-item').addEventListener('click', function () {
      coletarPrevia();
      previa.itens.push({ descricao: '', quantidade: 1, valor_unitario: 0, acao_sugerida: 'cadastrar' });
      renderPrevia();
    });
    document.getElementById('pm-cp-btn-cancelar-previa').addEventListener('click', function () {
      previa = null;
      document.getElementById('pm-cp-previa').hidden = true;
      feedback('', 'ok');
    });
    ligarJaPago('pm-cp-fin-pago', 'pm-cp-fin-data', 'pm-cp-fin-data-label', 'pm-cp-fin-parcelas',
      isoMaisDias((dados.config || {}).vencimento_dias == null ? 30 : (dados.config || {}).vencimento_dias));
    document.getElementById('pm-cp-btn-confirmar').addEventListener('click', confirmarCompra);
  }

  /* Lê os campos editáveis da prévia de volta para o objeto. */
  function coletarPrevia() {
    if (!previa) return;
    document.querySelectorAll('#pm-cp-previa-itens .pm-cp-item').forEach(function (box) {
      var i = Number(box.dataset.item);
      var it = previa.itens[i];
      if (!it) return;
      it.descricao = box.querySelector('[data-campo="descricao"]').value.trim();
      it.quantidade = num(box.querySelector('[data-campo="quantidade"]').value);
      it.valor_unitario = num(box.querySelector('[data-campo="valor_unitario"]').value);
      it.acao_sugerida = box.querySelector('[data-campo="acao"]').value;
      var pv = box.querySelector('[data-campo="preco_venda"]');
      it.preco_venda = pv && pv.value.trim() !== '' ? num(pv.value) : null;
      var qr = box.querySelector('[data-campo="quantidade_recebida"]');
      it.quantidade_recebida = qr && qr.value.trim() !== '' ? num(qr.value) : it.quantidade;
      var ser = box.querySelector('[data-campo="serializado"]');
      it.serializado = !!(ser && ser.checked);
      var seriais = box.querySelector('[data-campo="seriais"]');
      it.seriais = seriais ? seriais.value.split(/[\n,;]+/).map(function (v) { return v.trim(); }).filter(Boolean) : [];
    });
  }

  function confirmarCompra() {
    coletarPrevia();
    var acaoForn = document.getElementById('pm-cp-forn-acao').value;
    var itens = previa.itens.map(function (it, i) {
      return {
        indice: i, acao: it.acao_sugerida || 'cadastrar',
        produto_id: it.produto_sugerido ? it.produto_sugerido.id : null,
        descricao: it.descricao, quantidade: it.quantidade, valor_unitario: it.valor_unitario,
        quantidade_recebida: it.quantidade_recebida, serializado: !!it.serializado,
        seriais: it.seriais || [],
        produto: { descricao: it.descricao, preco_venda: it.preco_venda, ean: it.ean || '', unidade: it.unidade || 'UN' }
      };
    });
    var jaPago = document.getElementById('pm-cp-fin-pago').checked;
    var dataFin = document.getElementById('pm-cp-fin-data').value || '';
    var financeiro = {
      gerar: jaPago ? true : document.getElementById('pm-cp-fin-gerar').checked,
      parcelas: jaPago ? 1 : (Number(document.getElementById('pm-cp-fin-parcelas').value) || 1),
      vencimento: dataFin,
      data_pagamento: jaPago ? (dataFin || hojeIso()) : '',
      forma_pagamento: document.getElementById('pm-cp-fin-forma').value,
      usar_credito: document.getElementById('pm-cp-fin-usar-credito').checked,
      ja_pago: jaPago,
      pago_avista: jaPago
    };
    var corpo = {
      fornecedor_acao: acaoForn,
      fornecedor_id: previa.fornecedor_existente ? previa.fornecedor_existente.id : null,
      fornecedor: {
        nome: (document.getElementById('pm-cp-forn-nome') || {}).value || (previa.fornecedor || {}).nome || '',
        documento: (document.getElementById('pm-cp-forn-doc') || {}).value || (previa.fornecedor || {}).documento || ''
      },
      itens: itens, financeiro: financeiro, rascunho_uuid: previa.rascunho_uuid || '',
      observacoes: document.getElementById('pm-cp-obs').value || ''
    };
    var url;
    if (previa.origem === 'xml') {
      corpo.origem = 'nfe';
      corpo.xml_texto = previa.xml_texto || '';
      corpo.xml_base64 = previa.xml_base64 || '';
      url = app.dataset.urlConfirmar;
    } else {
      corpo.uuid = previa.uuid || uuid();
      previa.uuid = corpo.uuid;
      corpo.fornecedor_nome = corpo.fornecedor.nome;
      corpo.fornecedor_documento = corpo.fornecedor.documento;
      url = app.dataset.urlManual;
    }
    var btn = document.getElementById('pm-cp-btn-confirmar');
    btn.disabled = true;
    post(url, corpo).then(function (d) {
      var compra = d.compra || {};
      var msg = d.ja_importada
        ? 'Compra já estava registrada (' + (compra.codigo || '') + '): nada foi duplicado.'
        : 'Compra ' + (compra.codigo || '') + ' confirmada: estoque e financeiro processados.';
      feedback(msg + ((d.avisos && d.avisos.length) ? ' Avisos: ' + d.avisos.join(' ') : ''),
        (d.avisos && d.avisos.length) ? 'warn' : 'ok');
      previa = null;
      document.getElementById('pm-cp-previa').hidden = true;
      carregarLista();
      if (compra.id) window.location.href = app.dataset.urlDetalhe + '/' + compra.id;
    }).catch(function (e) {
      btn.disabled = false;
      feedback(e.message, 'err');
    });
  }

  function previaXml() {
    var arquivo = document.getElementById('pm-cp-xml-arquivo').files[0];
    var texto = document.getElementById('pm-cp-xml-texto').value.trim();
    var chave = document.getElementById('pm-cp-chave').value.trim();
    function enviar(corpo, guardado) {
      post(app.dataset.urlNfePrevia, corpo).then(function (d) {
        if (d.somente_chave) {
          feedback((d.avisos || []).join(' ') || 'Envie o XML para completar itens e fornecedor.', 'warn');
          return;
        }
        previa = Object.assign({ origem: 'xml' }, guardado, d);
        feedback('', 'ok');
        renderPrevia();
      }).catch(function (e) { feedback(e.message, 'err'); });
    }
    if (arquivo) {
      var leitor = new FileReader();
      leitor.onload = function () {
        var b64 = String(leitor.result).split(',')[1] || '';
        enviar({ xml_base64: b64, chave_acesso: chave }, { xml_base64: b64 });
      };
      leitor.readAsDataURL(arquivo);
    } else if (texto) {
      enviar({ xml_texto: texto, chave_acesso: chave }, { xml_texto: texto });
    } else if (chave) {
      enviar({ chave_acesso: chave }, {});
    } else {
      feedback('Envie ou cole o XML, ou informe a chave.', 'warn');
    }
  }

  function previaTexto() {
    var texto = document.getElementById('pm-cp-texto').value.trim();
    if (!texto) { feedback('Cole o texto do comprovante.', 'warn'); return; }
    post(app.dataset.urlTextoPrevia, { texto: texto }).then(function (d) {
      previa = {
        origem: 'texto', uuid: uuid(), itens: d.itens || [], avisos: d.avisos || [],
        fornecedor: { nome: d.fornecedor_nome_sugerido || '', documento: '' },
        fornecedor_existente: null, nota: {}, valor_total: d.soma_itens || 0,
        credito_disponivel: 0, layout: 'comprovante'
      };
      feedback('', 'ok');
      renderPrevia();
    }).catch(function (e) { feedback(e.message, 'err'); });
  }

  /* Foto do comprovante: OCR nativo quando existir; sem OCR, orienta
   * colar o texto. Nunca carrega biblioteca externa (CSP da base). */
  function ligarFoto() {
    var input = document.getElementById('pm-cp-foto');
    if (!input) return;
    var info = document.getElementById('pm-cp-ocr-info');
    if (!('TextDetector' in window)) {
      info.hidden = false; info.textContent = 'Sem OCR neste navegador: cole o texto abaixo.';
    }
    input.addEventListener('change', function () {
      var arquivo = input.files[0];
      if (!arquivo) return;
      if (!('TextDetector' in window) || !window.createImageBitmap) {
        feedback('Sem OCR neste navegador: cole o texto abaixo.', 'warn');
        return;
      }
      createImageBitmap(arquivo).then(function (bitmap) {
        return new TextDetector().detect(bitmap);
      }).then(function (blocos) {
        var texto = (blocos || []).map(function (b) { return b.rawValue || ''; }).join('\n');
        if (!texto.trim()) throw new Error('OCR não reconheceu texto: cole manualmente.');
        document.getElementById('pm-cp-texto').value = texto;
        previaTexto();
      }).catch(function (e) {
        feedback('Não foi possível ler a foto: cole o texto abaixo.', 'warn');
      });
    });
  }

  /* ---------- Detalhe da compra ---------- */
  function tabelaFinanceiro(linhas) {
    if (!linhas || !linhas.length) return '<p class="pm-cp-muted">Nenhum lançamento financeiro gerado.</p>';
    return '<div class="pm-cp-tabela-wrap"><table class="pm-cp-tabela"><thead><tr><th>Tipo</th><th>Parcela</th>'
      + '<th>Vencimento</th><th class="pm-cp-num">Valor</th><th>Status</th></tr></thead><tbody>'
      + linhas.map(function (f) {
        return '<tr><td>' + (f.tipo === 'despesa' ? 'Conta a pagar' : 'Conta a receber') + '</td>'
          + '<td>' + f.parcela + '/' + f.parcelas_total + '</td><td>' + dataBr(f.vencimento) + '</td>'
          + '<td class="pm-cp-num">' + moeda(f.valor) + '</td><td>' + badgeStatus(f.status) + '</td></tr>';
      }).join('') + '</tbody></table></div>';
  }
  function renderDetalhe(compra) {
    var el = document.getElementById('pm-cp-detalhe');
    if (!el) return;
    if (!compra || !compra.id) { el.innerHTML = '<div class="pm-cp-vazio">Compra não encontrada.</div>'; return; }
    el.innerHTML = '<section class="pm-cp-card"><h3>' + esc(compra.codigo) + ' ' + badgeStatus(compra.status) + '</h3>'
      + '<div class="pm-cp-chips">'
      + '<span class="pm-cp-chip">Fornecedor<strong>' + esc(compra.fornecedor_nome || '—') + '</strong></span>'
      + '<span class="pm-cp-chip">Número<strong>' + esc(compra.numero || '—') + '</strong></span>'
      + '<span class="pm-cp-chip">Data<strong>' + dataBr(compra.data_compra || compra.data_emissao) + '</strong></span>'
      + '<span class="pm-cp-chip">Total<strong>' + moeda(compra.valor_total) + '</strong></span>'
      + (compra.credito_abatido > 0 ? '<span class="pm-cp-chip">Crédito abatido<strong>' + moeda(compra.credito_abatido) + '</strong></span>' : '')
      + '<span class="pm-cp-chip">Financeiro<strong>' + esc(compra.financeiro_status || '—') + '</strong></span></div>'
      + (compra.chave_nfe ? '<p class="pm-cp-muted">Chave NF-e: ' + esc(compra.chave_nfe) + '</p>' : '')
      + (compra.observacoes ? '<p class="pm-cp-muted">' + esc(compra.observacoes) + '</p>' : '')
      + '<div class="pm-cp-actions">'
      + (compra.status === 'pendente_estoque' ? '<button type="button" class="pm-cp-btn pm-cp-btn-primary" id="pm-cp-aplicar-estoque">Aplicar estoque pendente</button>' : '')
      + (compra.financeiro_status === 'pendente' || compra.financeiro_status === 'desligado'
        ? '<div class="pm-cp-grid"><div><label>Forma de pagamento</label><select id="pm-cp-det-fin-forma">' + formasHtml((dados.config || {}).forma_pagamento_padrao || 'Boleto') + '</select></div>'
          + '<div><label id="pm-cp-det-fin-data-label">Vencimento</label><input type="date" id="pm-cp-det-fin-data" value="' + isoMaisDias((dados.config || {}).vencimento_dias == null ? 30 : (dados.config || {}).vencimento_dias) + '" /></div>'
          + '<div><label class="pm-cp-check"><input type="checkbox" id="pm-cp-det-fin-pago" /> Já pago (lançamento baixado)</label></div></div>'
          + '<button type="button" class="pm-cp-btn" id="pm-cp-gerar-financeiro">Gerar conta a pagar</button>' : '')
      + '<a class="pm-cp-btn" href="' + app.dataset.urlDetalhe.replace(/\/detalhe$/, '') + '">Voltar às compras</a></div></section>'
      + '<section class="pm-cp-card"><h3>Itens</h3><div class="pm-cp-tabela-wrap"><table class="pm-cp-tabela">'
      + '<thead><tr><th>Descrição</th><th>Produto</th><th class="pm-cp-num">Qtd nota</th><th class="pm-cp-num">Recebido</th><th class="pm-cp-num">Unitário</th><th class="pm-cp-num">Total</th><th>Estoque</th></tr></thead><tbody>'
      + (compra.itens || []).map(function (it) {
        return '<tr><td>' + esc(it.descricao)
          + (it.serializado ? '<br><span class="pm-cp-muted">Serializado: ' + esc((it.seriais || []).join(', '))
            + (Object.keys(it.equipamentos || {}).length
              ? ' · equipamento(s) #' + Object.values(it.equipamentos).join(', #') : '') + '</span>' : '')
          + '</td><td>' + (it.produtos_id ? '#' + it.produtos_id + (it.produto_criado ? ' (novo)' : '') : '—') + '</td>'
          + '<td class="pm-cp-num">' + esc(it.quantidade) + '</td>'
          + '<td class="pm-cp-num"><input type="text" inputmode="decimal" data-conferencia-item="' + it.id
          + '" value="' + esc(it.quantidade_recebida == null ? it.quantidade : it.quantidade_recebida) + '" /></td>'
          + '<td class="pm-cp-num">' + moeda(it.valor_unitario) + '</td>'
          + '<td class="pm-cp-num">' + moeda(it.valor_total) + '</td>'
          + '<td>' + (it.estoque_aplicado ? '<span class="pm-cp-badge pm-cp-badge-ok">Entrou</span>' : '<span class="pm-cp-badge pm-cp-badge-warn">Pendente</span>') + '</td></tr>';
      }).join('') + '</tbody></table></div></section>'
      + '<div class="pm-cp-actions">'
      + '<button type="button" class="pm-cp-btn" data-acao2="conferencia" data-id="' + compra.id + '">Salvar conferência</button>'
      + '<button type="button" class="pm-cp-btn" data-acao2="gerar-equipamentos" data-id="' + compra.id + '">Gerar equipamentos serializados</button>'
      + '<button type="button" class="pm-cp-btn" data-acao2="anexar-compra" data-id="' + compra.id + '">Anexar foto/XML</button>'
      + (compra.status !== 'estornada'
        ? '<button type="button" class="pm-cp-btn" data-acao2="estornar" data-id="' + compra.id + '">Estornar compra</button>' : '')
      + '</div>'
      + '<section class="pm-cp-card"><h3>Anexos</h3>'
      + ((compra.anexos || []).length
        ? (compra.anexos || []).map(function (a) {
            return '<div class="pm-cp-resumo-linha"><span>' + esc(a.nome)
              + ' <span class="pm-cp-muted">' + esc(a.tipo) + ' · ' + Math.round((a.tamanho || 0) / 1024) + ' KB</span></span>'
              + '<button type="button" class="pm-cp-btn pm-cp-btn-sm" data-acao2="baixar-anexo" data-id="' + a.id + '">Baixar</button></div>';
          }).join('')
        : '<p class="pm-cp-muted">Nenhum anexo (o XML da NF-e é guardado ao confirmar).</p>')
      + '</section>'
      + '<section class="pm-cp-card"><h3>Conta a pagar</h3>' + tabelaFinanceiro(compra.financeiro) + '</section>'
      + '<section class="pm-cp-card"><h3>Histórico</h3>'
      + ((compra.historico || []).length
        ? '<div class="pm-cp-tabela-wrap"><table class="pm-cp-tabela"><tbody>' + compra.historico.map(function (hst) {
          return '<tr><td>' + esc(String(hst.created_at || '').slice(0, 16)) + '</td><td><strong>' + esc(hst.evento) + '</strong><br>' + esc(hst.detalhe || '') + '</td></tr>';
        }).join('') + '</tbody></table></div>'
        : '<p class="pm-cp-muted">Sem histórico.</p>')
      + '</section>';
    var btnEstoque = document.getElementById('pm-cp-aplicar-estoque');
    if (btnEstoque) btnEstoque.addEventListener('click', function () {
      btnEstoque.disabled = true;
      post(app.dataset.urlAplicarEstoque, { compra_id: compra.id }).then(function (d) {
        feedback('Estoque aplicado.' + ((d.avisos || []).length ? ' ' + d.avisos.join(' ') : ''),
          (d.avisos || []).length ? 'warn' : 'ok');
        renderDetalhe(d.compra);
      }).catch(function (e) { btnEstoque.disabled = false; feedback(e.message, 'err'); });
    });
    ligarJaPago('pm-cp-det-fin-pago', 'pm-cp-det-fin-data', 'pm-cp-det-fin-data-label', null,
      isoMaisDias((dados.config || {}).vencimento_dias == null ? 30 : (dados.config || {}).vencimento_dias));
    var btnFin = document.getElementById('pm-cp-gerar-financeiro');
    if (btnFin) btnFin.addEventListener('click', function () {
      btnFin.disabled = true;
      var jaPagoDet = !!(document.getElementById('pm-cp-det-fin-pago') || {}).checked;
      var dataDet = (document.getElementById('pm-cp-det-fin-data') || {}).value || '';
      post(app.dataset.urlFinanceiroGerar, { compra_id: compra.id, financeiro: {
        forma_pagamento: (document.getElementById('pm-cp-det-fin-forma') || {}).value || '',
        vencimento: dataDet, data_pagamento: jaPagoDet ? (dataDet || hojeIso()) : '',
        ja_pago: jaPagoDet, pago_avista: jaPagoDet, parcelas: 1
      } }).then(function (d) {
        feedback(d.ja_gerado ? 'Conta a pagar já estava gerada.' : 'Conta a pagar gerada.',
          (d.avisos || []).length ? 'warn' : 'ok');
        renderDetalhe(d.compra);
      }).catch(function (e) { btnFin.disabled = false; feedback(e.message, 'err'); });
    });
  }

  /* ---------- Devoluções ao fornecedor ---------- */
  var devForm = { fornecedor: null, itens: [{ descricao: '', quantidade: 1, valor_unitario: 0, produto: null }], uuid: uuid() };

  function renderDevLista(devolucoes) {
    var el = document.getElementById('pm-cp-dev-lista');
    if (!el) return;
    if (!devolucoes.length) {
      el.innerHTML = '<div class="pm-cp-vazio">Nenhuma devolução ainda. Crie a primeira abaixo.</div>';
      return;
    }
    el.innerHTML = '<div class="pm-cp-tabela-wrap"><table class="pm-cp-tabela"><thead><tr>'
      + '<th>Fornecedor</th><th>Tipo</th><th>Destino</th><th class="pm-cp-num">Total</th><th>Status</th><th></th></tr></thead><tbody>'
      + devolucoes.map(function (d) {
        return '<tr><td>' + esc(d.fornecedor_nome || '—') + '<br><span class="pm-cp-muted">' + esc(d.codigo || '') + '</span></td>'
          + '<td>' + esc(d.tipo) + '</td><td>' + esc(d.destino_credito) + '</td>'
          + '<td class="pm-cp-num">' + moeda(d.valor_total) + '</td><td>' + badgeStatus(d.status) + '</td>'
          + '<td><button type="button" class="pm-cp-btn pm-cp-btn-sm" data-dev-abrir="' + d.id + '">Abrir</button></td></tr>';
      }).join('') + '</tbody></table></div>';
    el.querySelectorAll('[data-dev-abrir]').forEach(function (b) {
      b.addEventListener('click', function () { abrirDevolucao(Number(b.dataset.devAbrir)); });
    });
  }
  function carregarDevLista() {
    get(app.dataset.urlDevolucoesListar).then(function (d) { renderDevLista(d.devolucoes || []); })
      .catch(function (e) { feedback(e.message, 'err'); });
  }
  function renderDevForm() {
    var el = document.getElementById('pm-cp-dev-form');
    if (!el) return;
    el.innerHTML = '<div class="pm-cp-form">'
      + '<div class="pm-cp-grid">'
      + '<div><label>Tipo</label><select id="pm-cp-dev-tipo"><option value="devolucao">Devolução</option><option value="troca">Troca</option></select></div>'
      + '<div><label>Destino do valor</label><select id="pm-cp-dev-destino">'
      + '<option value="credito">Crédito p/ compra futura</option>'
      + '<option value="abatimento">Abatimento na próxima compra</option>'
      + '<option value="conta_receber">Conta a receber do fornecedor</option></select></div>'
      + '<div><label>Motivo</label><input type="text" id="pm-cp-dev-motivo" placeholder="Defeito, avaria, troca…" /></div>'
      + '</div>'
      + '<div><label>Fornecedor</label>'
      + (devForm.fornecedor
        ? '<div class="pm-cp-selecionado-box"><span><strong>' + esc(devForm.fornecedor.nome) + '</strong> (#' + devForm.fornecedor.id + ')</span>'
          + '<button type="button" class="pm-cp-btn pm-cp-btn-sm" id="pm-cp-dev-trocar-forn">Trocar</button></div>'
        : '')
      + '<div class="pm-cp-busca-wrap" id="pm-cp-dev-busca-forn-wrap"' + (devForm.fornecedor ? ' hidden' : '') + '>'
      + '<input type="search" autocomplete="off" placeholder="Buscar fornecedor por nome/documento…" />'
      + '<div class="pm-cp-resultados" hidden></div></div></div>'
      + '<h3>Itens a devolver</h3><div id="pm-cp-dev-itens">'
      + devForm.itens.map(function (it, i) {
        return '<div class="pm-cp-item" data-dev-item="' + i + '"><div class="pm-cp-grid">'
          + '<div><label>Descrição</label><input type="text" data-campo="descricao" value="' + esc(it.descricao) + '" /></div>'
          + '<div><label>Quantidade</label><input type="text" inputmode="decimal" data-campo="quantidade" value="' + esc(it.quantidade) + '" /></div>'
          + '<div><label>Valor unitário (R$)</label><input type="text" inputmode="decimal" data-campo="valor_unitario" value="' + esc(Number(it.valor_unitario || 0).toFixed(2).replace('.', ',')) + '" /></div>'
          + '</div>'
          + (it.produto ? '<div class="pm-cp-selecionado-box"><span>Produto: <strong>' + esc(it.produto.descricao) + '</strong> (#' + it.produto.id + ')</span>'
            + '<button type="button" class="pm-cp-btn pm-cp-btn-sm" data-trocar-produto>Trocar</button></div>' : '')
          + '<div class="pm-cp-busca-wrap" data-busca-produto' + (it.produto ? ' hidden' : '') + '>'
          + '<label>Produto que baixa do estoque</label><input type="search" autocomplete="off" placeholder="Buscar produto…" />'
          + '<div class="pm-cp-resultados" hidden></div></div>'
          + '</div>';
      }).join('')
      + '</div>'
      + '<div class="pm-cp-actions"><button type="button" class="pm-cp-btn" id="pm-cp-dev-add-item">+ Adicionar item</button>'
      + '<button type="button" class="pm-cp-btn pm-cp-btn-primary" id="pm-cp-dev-criar">Criar devolução (aberta)</button></div>'
      + '</div>';
    var trocarForn = document.getElementById('pm-cp-dev-trocar-forn');
    if (trocarForn) trocarForn.addEventListener('click', function () {
      document.getElementById('pm-cp-dev-busca-forn-wrap').hidden = false;
    });
    combobox(document.getElementById('pm-cp-dev-busca-forn-wrap'), app.dataset.urlFornecedores,
      function (f) { return { titulo: f.nome, detalhe: f.documento || '' }; },
      function (f) { coletarDevForm(); devForm.fornecedor = f; renderDevForm(); });
    el.querySelectorAll('[data-dev-item]').forEach(function (box) {
      var i = Number(box.dataset.devItem);
      var trocar = box.querySelector('[data-trocar-produto]');
      if (trocar) trocar.addEventListener('click', function () {
        box.querySelector('[data-busca-produto]').hidden = false;
      });
      combobox(box.querySelector('[data-busca-produto]'), app.dataset.urlProdutos,
        function (p) { return { titulo: p.descricao, detalhe: 'estoque ' + (p.estoque == null ? '—' : p.estoque) }; },
        function (p) {
          coletarDevForm();
          devForm.itens[i].produto = { id: p.id, descricao: p.descricao };
          if (!devForm.itens[i].descricao) devForm.itens[i].descricao = p.descricao;
          renderDevForm();
        });
    });
    document.getElementById('pm-cp-dev-add-item').addEventListener('click', function () {
      coletarDevForm();
      devForm.itens.push({ descricao: '', quantidade: 1, valor_unitario: 0, produto: null });
      renderDevForm();
    });
    document.getElementById('pm-cp-dev-criar').addEventListener('click', criarDevolucao);
  }
  function coletarDevForm() {
    document.querySelectorAll('[data-dev-item]').forEach(function (box) {
      var it = devForm.itens[Number(box.dataset.devItem)];
      if (!it) return;
      it.descricao = box.querySelector('[data-campo="descricao"]').value.trim();
      it.quantidade = num(box.querySelector('[data-campo="quantidade"]').value);
      it.valor_unitario = num(box.querySelector('[data-campo="valor_unitario"]').value);
    });
  }
  function criarDevolucao() {
    coletarDevForm();
    if (!devForm.fornecedor) { feedback('Selecione o fornecedor da devolução.', 'warn'); return; }
    var corpo = {
      uuid: devForm.uuid, tipo: document.getElementById('pm-cp-dev-tipo').value,
      destino_credito: document.getElementById('pm-cp-dev-destino').value,
      motivo: document.getElementById('pm-cp-dev-motivo').value || '',
      fornecedor_acao: 'existente', fornecedor_id: devForm.fornecedor.id,
      fornecedor_nome: devForm.fornecedor.nome,
      itens: devForm.itens.map(function (it) {
        return { descricao: it.descricao, quantidade: it.quantidade, valor_unitario: it.valor_unitario,
          produto_id: it.produto ? it.produto.id : null };
      })
    };
    post(app.dataset.urlDevolucoesCriar, corpo).then(function (d) {
      feedback('Devolução ' + (d.codigo || '') + ' criada (aberta).', 'ok');
      devForm = { fornecedor: null, itens: [{ descricao: '', quantidade: 1, valor_unitario: 0, produto: null }], uuid: uuid() };
      renderDevForm();
      carregarDevLista();
      if (d.devolucao_id) abrirDevolucao(d.devolucao_id);
    }).catch(function (e) { feedback(e.message, 'err'); });
  }
  function abrirDevolucao(id) {
    get(app.dataset.urlDevolucoesDetalhe + '?id=' + id).then(function (d) {
      renderDevDetalhe(d.devolucao || {});
    }).catch(function (e) { feedback(e.message, 'err'); });
  }
  function renderDevDetalhe(dev) {
    var el = document.getElementById('pm-cp-dev-detalhe');
    if (!el || !dev.id) return;
    el.innerHTML = '<section class="pm-cp-card"><h3>' + esc(dev.codigo) + ' ' + badgeStatus(dev.status) + '</h3>'
      + '<div class="pm-cp-chips"><span class="pm-cp-chip">Fornecedor<strong>' + esc(dev.fornecedor_nome || '—') + '</strong></span>'
      + '<span class="pm-cp-chip">Tipo<strong>' + esc(dev.tipo) + '</strong></span>'
      + '<span class="pm-cp-chip">Destino<strong>' + esc(dev.destino_credito) + '</strong></span>'
      + '<span class="pm-cp-chip">Total<strong>' + moeda(dev.valor_total) + '</strong></span></div>'
      + (dev.motivo ? '<p class="pm-cp-muted">Motivo: ' + esc(dev.motivo) + '</p>' : '')
      + '<div class="pm-cp-tabela-wrap"><table class="pm-cp-tabela"><thead><tr><th>Descrição</th><th class="pm-cp-num">Qtd</th>'
      + '<th class="pm-cp-num">Total</th><th>Estoque</th></tr></thead><tbody>'
      + (dev.itens || []).map(function (it) {
        return '<tr><td>' + esc(it.descricao) + '</td><td class="pm-cp-num">' + esc(it.quantidade) + '</td>'
          + '<td class="pm-cp-num">' + moeda(it.valor_total) + '</td>'
          + '<td>' + (it.estoque_baixado ? '<span class="pm-cp-badge pm-cp-badge-ok">Baixou</span>' : '<span class="pm-cp-badge pm-cp-badge-warn">Pendente</span>') + '</td></tr>';
      }).join('') + '</tbody></table></div>'
      + ((dev.creditos || []).length ? '<p class="pm-cp-muted">Crédito: ' + dev.creditos.map(function (c) {
          return moeda(c.saldo) + ' disponível de ' + moeda(c.valor) + ' (' + esc(c.status) + ')';
        }).join('; ') + '</p>' : '')
      + tabelaFinanceiro(dev.financeiro)
      + '<div class="pm-cp-actions">'
      + (dev.status !== 'confirmada' && dev.status !== 'cancelada'
        ? '<button type="button" class="pm-cp-btn pm-cp-btn-primary" id="pm-cp-dev-confirmar">Confirmar (baixar estoque + gerar destino)</button>'
          + '<button type="button" class="pm-cp-btn" id="pm-cp-dev-cancelar">Cancelar devolução</button>' : '')
      + '</div>'
      + ((dev.historico || []).length ? '<h3>Histórico</h3><div class="pm-cp-tabela-wrap"><table class="pm-cp-tabela"><tbody>'
        + dev.historico.map(function (hst) {
          return '<tr><td>' + esc(String(hst.created_at || '').slice(0, 16)) + '</td><td><strong>' + esc(hst.evento) + '</strong><br>' + esc(hst.detalhe || '') + '</td></tr>';
        }).join('') + '</tbody></table></div>' : '')
      + '</section>';
    el.scrollIntoView({ block: 'start' });
    var btnConfirmar = document.getElementById('pm-cp-dev-confirmar');
    if (btnConfirmar) btnConfirmar.addEventListener('click', function () {
      btnConfirmar.disabled = true;
      post(app.dataset.urlDevolucoesConfirmar, { devolucao_id: dev.id }).then(function (d) {
        feedback('Devolução ' + d.status + '.' + ((d.avisos || []).length ? ' ' + d.avisos.join(' ') : ''),
          (d.avisos || []).length ? 'warn' : 'ok');
        carregarDevLista();
        abrirDevolucao(dev.id);
      }).catch(function (e) { btnConfirmar.disabled = false; feedback(e.message, 'err'); });
    });
    var btnCancelar = document.getElementById('pm-cp-dev-cancelar');
    if (btnCancelar) btnCancelar.addEventListener('click', function () {
      post(app.dataset.urlDevolucoesCancelar, { devolucao_id: dev.id }).then(function () {
        feedback('Devolução cancelada.', 'ok');
        carregarDevLista();
        abrirDevolucao(dev.id);
      }).catch(function (e) { feedback(e.message, 'err'); });
    });
  }


  /* ============ Essenciais 2026-12-12 ============ */
  var baseAjaxCp = (app.dataset.urlListar || '').replace(/\/ajax_[^/]*$/, '');
  function urlAjaxCp(nome) { return baseAjaxCp + '/ajax_' + nome; }
  var usuarioCp = (dados.usuario || {});
  get(urlAjaxCp('config')).then(function (d) {
    if (d.usuario) usuarioCp = d.usuario;
    montarExportarCp();
  }).catch(function () {});
  function baixarArquivoCp(arquivo) {
    var bin = atob(arquivo.conteudo_base64 || '');
    var bytes = new Uint8Array(bin.length);
    for (var i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
    var blob = new Blob([bytes], { type: arquivo.mime || 'application/octet-stream' });
    var a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = arquivo.nome || 'exportacao.csv';
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(function () { URL.revokeObjectURL(a.href); }, 4000);
  }
  function escolherAnexoCp(aoEscolher) {
    var input = document.createElement('input');
    input.type = 'file';
    input.accept = '.pdf,.jpg,.jpeg,.png,.webp,.xml,application/pdf,image/*,text/xml';
    input.addEventListener('change', function () {
      var arquivo = input.files && input.files[0];
      if (!arquivo) return;
      var leitor = new FileReader();
      leitor.onload = function () {
        aoEscolher({ nome: arquivo.name, mime: arquivo.type || 'application/pdf',
          conteudo_base64: String(leitor.result || '').split(',')[1] || '' });
      };
      leitor.readAsDataURL(arquivo);
    });
    input.click();
  }
  function salvarRascunhoCp() {
    if (!previa) return Promise.resolve();
    coletarPrevia();
    if (!previa.rascunho_uuid) previa.rascunho_uuid = uuid();
    var titulo = ((previa.fornecedor || {}).nome || 'Compra')
      + ((previa.nota || {}).numero ? ' · NF ' + previa.nota.numero : '')
      + ' · ' + moeda(previa.valor_total || 0);
    return post(urlAjaxCp('rascunho_salvar'), {
      uuid: previa.rascunho_uuid, tipo: previa.origem === 'xml' ? 'nfe' : (previa.origem || 'manual'),
      titulo: titulo, payload: previa
    }).then(function () {
      feedback('Rascunho salvo. Retome depois na lista de rascunhos, sem perder a prévia.', 'ok');
    });
  }
  document.addEventListener('click', function (ev) {
    if (ev.target.id === 'pm-cp-btn-salvar-rascunho') {
      salvarRascunhoCp().catch(function (e) { feedback(e.message, 'err'); });
      return;
    }
    if (ev.target.id === 'pm-cp-btn-anexar-previa') {
      if (!previa) return;
      salvarRascunhoCp().then(function () {
        escolherAnexoCp(function (anexo) {
          post(urlAjaxCp('anexo_salvar'), Object.assign({ rascunho_uuid: previa.rascunho_uuid }, anexo))
            .then(function (d) {
              feedback('Anexo guardado no rascunho; vai junto ao confirmar.'
                + ((d.avisos || []).length ? ' ' + d.avisos.join(' ') : ''), 'ok');
            }).catch(function (e) { feedback(e.message, 'err'); });
        });
      }).catch(function (e) { feedback(e.message, 'err'); });
      return;
    }
    var b = ev.target.closest ? ev.target.closest('button[data-acao2]') : null;
    if (!b) return;
    var acao = b.dataset.acao2;
    var id = Number(b.dataset.id || 0);
    if (acao === 'conferencia') {
      var itens = [];
      document.querySelectorAll('[data-conferencia-item]').forEach(function (input) {
        itens.push({ item_id: Number(input.dataset.conferenciaItem),
          quantidade_recebida: num(input.value) });
      });
      post(urlAjaxCp('conferencia'), { compra_id: id, itens: itens }).then(function (d) {
        feedback('Conferência salva.' + ((d.avisos || []).length ? ' ' + d.avisos.join(' ') : ''),
          (d.avisos || []).length ? 'warn' : 'ok');
        renderDetalhe(d.compra);
      }).catch(function (e) { feedback(e.message, 'err'); });
    } else if (acao === 'gerar-equipamentos') {
      post(urlAjaxCp('gerar_equipamentos'), { compra_id: id }).then(function (d) {
        feedback((d.equipamentos || []).length + ' equipamento(s) serializado(s).'
          + ((d.avisos || []).length ? ' ' + d.avisos.join(' ') : ''),
          (d.avisos || []).length ? 'warn' : 'ok');
        renderDetalhe(d.compra);
      }).catch(function (e) { feedback(e.message, 'err'); });
    } else if (acao === 'anexar-compra') {
      escolherAnexoCp(function (anexo) {
        post(urlAjaxCp('anexo_salvar'), Object.assign({ compra_id: id }, anexo)).then(function () {
          feedback('Anexo guardado na compra.', 'ok');
          window.location.reload();
        }).catch(function (e) { feedback(e.message, 'err'); });
      });
    } else if (acao === 'baixar-anexo') {
      get(urlAjaxCp('anexo') + '?id=' + id).then(function (d) {
        baixarArquivoCp(d.anexo || {});
      }).catch(function (e) { feedback(e.message, 'err'); });
    } else if (acao === 'estornar') {
      var motivo = window.prompt('Motivo do estorno (baixa estoque, exclui contas e devolve crédito):');
      if (!motivo) return;
      var confirmadoPago = window.confirm('Se houver conta a pagar já paga, reabrir e excluir mesmo assim?');
      post(urlAjaxCp('estornar'), { compra_id: id, motivo: motivo, confirmado_pago: confirmadoPago })
        .then(function (d) {
          feedback((d.avisos || []).join(' ') || 'Compra estornada.',
            d.estorno_completo ? 'ok' : 'warn');
          renderDetalhe(d.compra);
        }).catch(function (e) { feedback(e.message, 'err'); });
    } else if (acao === 'rascunho-retomar') {
      get(urlAjaxCp('rascunho') + '?uuid=' + encodeURIComponent(b.dataset.uuid)).then(function (d) {
        previa = (d.rascunho || {}).payload || null;
        if (!previa) { feedback('Rascunho vazio.', 'warn'); return; }
        previa.rascunho_uuid = b.dataset.uuid;
        renderPrevia();
        feedback('Rascunho retomado: confira e confirme quando quiser.', 'ok');
      }).catch(function (e) { feedback(e.message, 'err'); });
    } else if (acao === 'rascunho-descartar') {
      if (!window.confirm('Descartar este rascunho?')) return;
      post(urlAjaxCp('rascunho_descartar'), { uuid: b.dataset.uuid }).then(function () {
        feedback('Rascunho descartado.', 'ok');
        carregarRascunhosCp();
      }).catch(function (e) { feedback(e.message, 'err'); });
    } else if (acao === 'exportar') {
      var inicio = window.prompt('Exportar de (AAAA-MM-DD):', isoMaisDias(-29));
      if (!inicio) return;
      var fim = window.prompt('Até (AAAA-MM-DD):', hojeIso());
      if (!fim) return;
      get(urlAjaxCp('exportar') + '?tipo=' + encodeURIComponent(b.dataset.tipo || 'compras')
        + '&formato=' + encodeURIComponent(b.dataset.formato || 'csv')
        + '&inicio=' + inicio + '&fim=' + fim)
        .then(function (d) { baixarArquivoCp(d.arquivo || {}); feedback('Arquivo exportado.', 'ok'); })
        .catch(function (e) { feedback(e.message, 'err'); });
    }
  });
  function carregarRascunhosCp() {
    var box = document.getElementById('pm-cp-rascunhos');
    if (!box) return;
    get(urlAjaxCp('rascunhos')).then(function (d) {
      var rows = d.rascunhos || [];
      box.innerHTML = rows.length ? rows.map(function (r) {
        return '<div class="pm-cp-resumo-linha"><span><strong>' + esc(r.titulo || r.tipo) + '</strong>'
          + ' <span class="pm-cp-muted">' + esc(r.usuario_nome || '') + ' · '
          + esc(String(r.updated_at || '').slice(0, 16)) + '</span></span>'
          + '<span class="pm-cp-actions">'
          + '<button type="button" class="pm-cp-btn pm-cp-btn-sm" data-acao2="rascunho-retomar" data-uuid="' + esc(r.uuid) + '">Retomar</button>'
          + '<button type="button" class="pm-cp-btn pm-cp-btn-sm" data-acao2="rascunho-descartar" data-uuid="' + esc(r.uuid) + '">Descartar</button>'
          + '</span></div>';
      }).join('') : '<div class="pm-cp-vazio">Nenhum rascunho aberto.</div>';
    }).catch(function () { box.innerHTML = ''; });
  }
  function montarExportarCp() {
    if (document.getElementById('pm-cp-exportar')) return;
    if (!usuarioCp.pode_exportar) return;
    var sec = document.createElement('section');
    sec.className = 'pm-cp-card';
    sec.id = 'pm-cp-exportar';
    sec.innerHTML = '<h3>Exportar</h3><div class="pm-cp-actions">'
      + [['compras', 'Compras'], ['itens', 'Itens'], ['devolucoes', 'Devoluções'], ['financeiro', 'Financeiro']]
        .map(function (t) {
          return '<button type="button" class="pm-cp-btn pm-cp-btn-sm" data-acao2="exportar" data-tipo="'
            + t[0] + '" data-formato="csv">' + t[1] + ' CSV</button>'
            + '<button type="button" class="pm-cp-btn pm-cp-btn-sm" data-acao2="exportar" data-tipo="'
            + t[0] + '" data-formato="xls">' + t[1] + ' XLS</button>';
        }).join('') + '</div>';
    app.appendChild(sec);
  }
  if ((app.dataset.pagina || '') === 'lista') {
    var secRasc = document.createElement('section');
    secRasc.className = 'pm-cp-card';
    secRasc.innerHTML = '<h3>Rascunhos de compra (retomáveis)</h3><div id="pm-cp-rascunhos">'
      + '<div class="pm-cp-vazio">Carregando…</div></div>';
    var listaEl = document.getElementById('pm-cp-lista');
    if (listaEl && listaEl.parentNode) {
      listaEl.parentNode.parentNode.insertBefore(secRasc, listaEl.parentNode.nextSibling);
    } else {
      app.appendChild(secRasc);
    }
    carregarRascunhosCp();
  }

  /* Relatórios: renderizador comum do Core (pm_relatorios_comum). */
  /* ---------- Inicialização por página ---------- */
  var pagina = app.dataset.pagina || '';
  if (pagina === 'lista') {
    renderLista(dados.compras || []);
    document.getElementById('pm-cp-btn-buscar').addEventListener('click', carregarLista);
    document.getElementById('pm-cp-busca').addEventListener('keydown', function (ev) {
      if (ev.key === 'Enter') { ev.preventDefault(); carregarLista(); }
    });
    document.querySelectorAll('[data-pm-origem]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        document.querySelectorAll('[data-pm-origem]').forEach(function (b) { b.classList.toggle('active', b === btn); });
        document.querySelectorAll('[data-pm-painel-origem]').forEach(function (p) {
          p.hidden = p.dataset.pmPainelOrigem !== btn.dataset.pmOrigem;
        });
      });
    });
    document.getElementById('pm-cp-btn-previa-xml').addEventListener('click', previaXml);
    document.getElementById('pm-cp-btn-previa-texto').addEventListener('click', previaTexto);
    document.getElementById('pm-cp-btn-manual').addEventListener('click', function () {
      previa = {
        origem: 'manual', uuid: uuid(), layout: 'manual', nota: {}, valor_total: 0,
        fornecedor: { nome: '', documento: '' }, fornecedor_existente: null,
        itens: [{ descricao: '', quantidade: 1, valor_unitario: 0, acao_sugerida: 'cadastrar' }],
        avisos: [], credito_disponivel: 0
      };
      renderPrevia();
    });
    ligarFoto();
  } else if (pagina === 'detalhe') {
    renderDetalhe(dados.compra || {});
  } else if (pagina === 'devolucoes') {
    renderDevLista(dados.devolucoes || []);
    renderDevForm();
  }
})();

/* Lista enxuta (transversal): ultimos 10 registros resumidos; o resto
 * so aparece no "Mostrar mais" (+10 por toque). Detalhe continua ao
 * abrir o registro. Agrupa por pai (tbody/secao), respeita item
 * oculto por filtro/busca e reaplica quando a lista e redesenhada.
 * Sem style=/JS inline; impressao mostra tudo (CSS @media print). */
(function () {
  var LISTAS = [["#pm-cp-lista", "tbody tr"], ["#pm-cp-dev-lista", "tbody tr"]];
  var PASSO = 10;
  function aplicar(cont, sel) {
    if (!cont) return;
    var limite = Number(cont.dataset.pmEnxutaLimite || PASSO);
    var grupos = new Map();
    cont.querySelectorAll(sel).forEach(function (item) {
      if (item.hidden) { item.removeAttribute('data-pm-enxuta-oculto'); return; }
      var pai = item.parentElement || cont;
      if (!grupos.has(pai)) grupos.set(pai, []);
      grupos.get(pai).push(item);
    });
    var restantes = 0;
    grupos.forEach(function (itens) {
      itens.forEach(function (item, i) {
        if (i < limite) item.removeAttribute('data-pm-enxuta-oculto');
        else { item.setAttribute('data-pm-enxuta-oculto', '1'); restantes++; }
      });
    });
    var btn = cont.__pmEnxutaBtn;
    if (!restantes) { if (btn) btn.hidden = true; return; }
    if (!btn) {
      btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'pm-enxuta-mais';
      btn.addEventListener('click', function () {
        cont.dataset.pmEnxutaLimite = String(Number(cont.dataset.pmEnxutaLimite || PASSO) + PASSO);
        aplicar(cont, sel);
      });
      cont.insertAdjacentElement('afterend', btn);
      cont.__pmEnxutaBtn = btn;
    }
    btn.hidden = false;
    btn.textContent = 'Mostrar mais (' + restantes + ' registro(s) restante(s))';
  }
  function ligar() {
    LISTAS.forEach(function (par) {
      document.querySelectorAll(par[0]).forEach(function (cont) {
        if (cont.__pmEnxutaLigado) { aplicar(cont, par[1]); return; }
        cont.__pmEnxutaLigado = true;
        aplicar(cont, par[1]);
        var agendado = false;
        new MutationObserver(function () {
          if (agendado) return; agendado = true;
          requestAnimationFrame(function () { agendado = false; aplicar(cont, par[1]); });
        }).observe(cont, { childList: true, subtree: true, attributes: true, attributeFilter: ['hidden'] });
      });
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ligar);
  else ligar();
})();
