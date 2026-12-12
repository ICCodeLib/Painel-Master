'use strict';
/* Faturamento v1.0.1 — tela só apresentação; dados pelo Painel via
 * controller ajax_* da base. POSTs serializados numa fila única com
 * renovação de CSRF em toda resposta e repetição única em 403 sem
 * JSON (guia itens 58/60). Sem style= nem JS inline (CSP da base). */
(function () {
  if (window.__pmFaturamentoCarregado) return; window.__pmFaturamentoCarregado = true;
  var __alerta = document.getElementById('pm-ft-js-alerta'); if (__alerta) __alerta.hidden = true;
  var app = document.getElementById('pm-faturamento-app');
  if (!app) return;
  var dados = {};
  try { dados = JSON.parse(document.getElementById('pm-faturamento-dados').textContent || '{}'); } catch (e) { dados = {}; }
  var estado = dados.estado || {};
  var config = estado.config || {};
  var usuario = estado.usuario || {};
  var pagina = dados.pagina || app.dataset.pagina || 'faturar';
  var csrfName = app.dataset.csrfName || '';
  var csrfHash = app.dataset.csrfHash || '';
  var fila = Promise.resolve();
  var FORMAS_LANC = ['Dinheiro', 'Pix', 'Boleto', 'Cartão de Crédito', 'Cartão de Débito',
    'Cheque', 'Cheque Pré-datado', 'Depósito', 'Transferência DOC', 'Transferência TED', 'Promissória'];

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
  function uuid() {
    if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
    return 'ft-' + Date.now() + '-' + Math.random().toString(16).slice(2);
  }
  function feedback(msg, tipo) {
    var el = document.getElementById('pm-ft-feedback');
    if (!el) return;
    el.hidden = !msg;
    el.className = 'pm-ft-alert pm-ft-alert-' + (tipo || 'ok');
    el.textContent = msg || '';
    if (msg) el.scrollIntoView({ block: 'nearest' });
    // Erro não deixa a tela "Carregando…" para sempre: troca o
    // placeholder pelo erro curto e para.
    if (msg && tipo === 'err') {
      app.querySelectorAll('.pm-ft-vazio').forEach(function (box) {
        if (/^Carregando/.test(box.textContent.trim())) {
          box.textContent = msg;
        }
      });
    }
  }
  function badgeStatus(status) {
    var mapa = {
      sucesso: ['Faturado', 'ok'], ja_faturado: ['Já faturado', 'warn'], erro: ['Erro', 'err'],
      aberto: ['Aberto', 'info'], parcial: ['Parcial', 'warn'], faturado: ['Faturado', 'info'],
      quitado: ['Quitado', 'ok'], pendente: ['Pendente', 'warn'], pago: ['Pago', 'ok'],
      vencido: ['Vencido', 'err'], concluido: ['Concluído', 'ok'], falhou: ['Falhou', 'err']
    };
    var m = mapa[status] || [status || '—', ''];
    return '<span class="pm-ft-badge' + (m[1] ? ' pm-ft-badge-' + m[1] : '') + '">' + esc(m[0]) + '</span>';
  }
  function parseSeguro(texto) { try { return JSON.parse(texto); } catch (e) { return null; } }
  function renovarCsrf(json) { if (json && json.csrf_hash) csrfHash = json.csrf_hash; }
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
          throw new Error('Resposta inválida do servidor (HTTP ' + r.status + '). Recarregue a página e tente de novo.');
        }
        if (!json.ok) throw new Error(json.error || 'Falha na operação. Tente de novo.');
        return json.data || {};
      });
    });
  }
  function post(url, payload) {
    var resultado = fila.then(function () { return requisicao(url, 'POST', payload, false); });
    fila = resultado.then(function () {}, function () {});
    return resultado;
  }
  function get(url) { return requisicao(url, 'GET', null, false); }
  function qs(obj) {
    var p = [];
    Object.keys(obj).forEach(function (k) {
      if (obj[k] !== null && obj[k] !== undefined && obj[k] !== '') p.push(k + '=' + encodeURIComponent(obj[k]));
    });
    return p.length ? '?' + p.join('&') : '';
  }
  function formasOptions(selecionada, comCrediario) {
    var formas = (estado.formas || ['Dinheiro', 'Pix', 'Cartão de Crédito', 'Cartão de Débito', 'Boleto', 'Depósito', 'Cheque']).slice();
    if (comCrediario && estado.crediario_disponivel) formas.push('Crediário do Cliente');
    return formas.map(function (f) {
      return '<option value="' + esc(f) + '"' + (f === selecionada ? ' selected' : '') + '>' + esc(f) + '</option>';
    }).join('');
  }
  function formasLancOptions(selecionada) {
    return FORMAS_LANC.map(function (f) {
      return '<option value="' + esc(f) + '"' + (f === selecionada ? ' selected' : '') + '>' + esc(f) + '</option>';
    }).join('');
  }

  /* ============ Faturar em lote ============ */
  if (pagina === 'faturar') {
    var tipoAtual = 'venda';
    var limite = 10;
    var itensVisiveis = [];
    var selecionados = {}; // chave tipo:id -> item (persiste entre tipos)
    var clienteFiltro = null;
    var timerBusca = null;

    function chave(it) { return it.tipo + ':' + it.id; }
    function atualizarBarra() {
      var lista = Object.keys(selecionados).map(function (k) { return selecionados[k]; });
      var total = lista.reduce(function (s, it) { return s + Number(it.total || 0); }, 0);
      var porTipo = {};
      lista.forEach(function (it) { porTipo[it.tipo] = (porTipo[it.tipo] || 0) + 1; });
      var detalhe = Object.keys(porTipo).map(function (t) {
        return porTipo[t] + ' ' + (t === 'os' ? 'OS' : t === 'pedido' ? 'pedido(s)' : 'venda(s)');
      }).join(' · ');
      document.getElementById('pm-ft-sel-total').textContent =
        lista.length + (lista.length === 1 ? ' selecionado' : ' selecionados') + ' · ' + moeda(total);
      document.getElementById('pm-ft-sel-detalhe').textContent = detalhe;
      var btn = document.getElementById('pm-ft-btn-faturar');
      btn.disabled = !lista.length || !usuario.pode_faturar;
      btn.textContent = usuario.pode_faturar ? 'Faturar selecionados' : 'Sem permissão para faturar';
      var vis = itensVisiveis;
      var selVis = document.getElementById('pm-ft-sel-visiveis');
      selVis.checked = vis.length > 0 && vis.every(function (it) { return !!selecionados[chave(it)]; });
    }
    function desenharLista(itens, avisos) {
      itensVisiveis = itens;
      var box = document.getElementById('pm-ft-lista');
      var info = document.getElementById('pm-ft-lista-info');
      info.textContent = itens.length ? itens.length + ' faturável(is)' : '';
      var html = (avisos || []).map(function (a) {
        return '<div class="pm-ft-alert pm-ft-alert-warn">' + esc(a) + '</div>';
      }).join('');
      if (!itens.length) {
        html += '<div class="pm-ft-vazio">Nada faturável com esses filtros.</div>';
      } else {
        html += itens.map(function (it) {
          var sel = !!selecionados[chave(it)];
          return '<label class="pm-ft-linha' + (sel ? ' selecionada' : '') + '">'
            + '<input type="checkbox" data-chave="' + esc(chave(it)) + '"' + (sel ? ' checked' : '') + ' />'
            + '<span class="pm-ft-linha-info"><strong>' + esc(it.numero) + '</strong>'
            + '<small>' + esc(it.cliente_nome || 'Sem cliente') + ' · ' + esc(it.status || '')
            + ' · ' + dataBr(it.data) + '</small></span>'
            + '<span class="pm-ft-linha-valor">' + moeda(it.total) + '</span></label>';
        }).join('');
      }
      box.innerHTML = html;
      box.querySelectorAll('input[type="checkbox"][data-chave]').forEach(function (chk) {
        chk.addEventListener('change', function () {
          var it = itensVisiveis.filter(function (x) { return chave(x) === chk.dataset.chave; })[0];
          if (!it) return;
          if (chk.checked) selecionados[chave(it)] = it; else delete selecionados[chave(it)];
          chk.closest('.pm-ft-linha').classList.toggle('selecionada', chk.checked);
          atualizarBarra();
        });
      });
      atualizarBarra();
    }
    function carregarLista() {
      var params = {
        tipo: tipoAtual, limite: limite,
        busca: document.getElementById('pm-ft-busca').value.trim(),
        cliente_id: clienteFiltro ? clienteFiltro.id : '',
        status: document.getElementById('pm-ft-status').value,
        de: document.getElementById('pm-ft-de').value,
        ate: document.getElementById('pm-ft-ate').value
      };
      document.getElementById('pm-ft-lista').innerHTML = '<div class="pm-ft-vazio">Carregando…</div>';
      return get(app.dataset.urlListar + qs(params)).then(function (d) {
        desenharLista(d.itens || [], d.avisos || []);
        document.getElementById('pm-ft-btn-mais').hidden = !d.tem_mais;
      }).catch(function (e) { feedback(e.message, 'err'); });
    }
    function preencherStatus() {
      var sel = document.getElementById('pm-ft-status');
      var opcoes = (estado.status || {})[tipoAtual] || [];
      sel.innerHTML = '<option value="">Todos faturáveis</option>' + opcoes.map(function (s) {
        return '<option value="' + esc(s) + '">' + esc(s) + '</option>';
      }).join('');
    }
    document.querySelectorAll('.pm-ft-tipo').forEach(function (btn) {
      btn.addEventListener('click', function () {
        document.querySelectorAll('.pm-ft-tipo').forEach(function (b) { b.classList.remove('active'); });
        btn.classList.add('active');
        tipoAtual = btn.dataset.tipo;
        limite = 10;
        preencherStatus();
        carregarLista();
      });
    });
    ['pm-ft-busca'].forEach(function (id) {
      document.getElementById(id).addEventListener('input', function () {
        clearTimeout(timerBusca);
        timerBusca = setTimeout(function () { limite = 10; carregarLista(); }, 350);
      });
    });
    ['pm-ft-status', 'pm-ft-de', 'pm-ft-ate'].forEach(function (id) {
      document.getElementById(id).addEventListener('change', function () { limite = 10; carregarLista(); });
    });
    document.getElementById('pm-ft-btn-mais').addEventListener('click', function () {
      limite += 10; carregarLista();
    });
    document.getElementById('pm-ft-sel-visiveis').addEventListener('change', function (ev) {
      itensVisiveis.forEach(function (it) {
        if (ev.target.checked) selecionados[chave(it)] = it; else delete selecionados[chave(it)];
      });
      desenharLista(itensVisiveis, []);
    });

    /* Cliente autocompletar: mín. 2 letras, debounce, máx. 10. */
    var cliInput = document.getElementById('pm-ft-cliente');
    var cliLista = document.getElementById('pm-ft-cliente-resultados');
    var cliSelBox = document.getElementById('pm-ft-cliente-selecionado');
    var cliItens = [], cliAtivo = -1, cliTimer = null;
    function fecharClientes() { cliLista.hidden = true; cliLista.innerHTML = ''; cliAtivo = -1; }
    function desenharClientes() {
      if (!cliItens.length) {
        cliLista.innerHTML = '<div class="pm-ft-resultado">Nenhum cliente encontrado.</div>';
      } else {
        cliLista.innerHTML = cliItens.map(function (c, i) {
          var ponto = c.termometro
            ? '<span class="pm-ft-ponto pm-ft-ponto-' + esc(c.termometro) + '"></span>' : '';
          return '<button type="button" class="pm-ft-resultado' + (i === cliAtivo ? ' pm-ft-selecionado' : '')
            + '" data-i="' + i + '">' + ponto + esc(c.nome)
            + '<small>' + esc([c.documento, c.telefone].filter(Boolean).join(' · ')) + '</small></button>';
        }).join('');
      }
      cliLista.hidden = false;
      cliLista.querySelectorAll('button[data-i]').forEach(function (b) {
        b.addEventListener('click', function () { escolherCliente(cliItens[Number(b.dataset.i)]); });
      });
    }
    function escolherCliente(c) {
      clienteFiltro = c;
      fecharClientes();
      cliInput.value = '';
      cliInput.hidden = true;
      cliSelBox.hidden = false;
      cliSelBox.innerHTML = '<span>' + esc(c.nome) + '</span>'
        + '<button type="button" class="pm-ft-btn pm-ft-btn-sm" id="pm-ft-cliente-limpar">Limpar</button>';
      document.getElementById('pm-ft-cliente-limpar').addEventListener('click', function () {
        clienteFiltro = null;
        cliSelBox.hidden = true; cliSelBox.innerHTML = '';
        cliInput.hidden = false; cliInput.focus();
        limite = 10; carregarLista();
      });
      limite = 10; carregarLista();
    }
    cliInput.addEventListener('input', function () {
      clearTimeout(cliTimer);
      var termo = cliInput.value.trim();
      if (termo.length < 2) { fecharClientes(); return; }
      cliTimer = setTimeout(function () {
        get(app.dataset.urlClientes + qs({ busca: termo })).then(function (d) {
          cliItens = (d.clientes || []).slice(0, 10); cliAtivo = -1; desenharClientes();
        }).catch(function (e) {
          cliLista.innerHTML = '<div class="pm-ft-resultado">' + esc(e.message) + '</div>';
          cliLista.hidden = false;
        });
      }, 300);
    });
    cliInput.addEventListener('keydown', function (ev) {
      if (cliLista.hidden) return;
      if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') {
        ev.preventDefault();
        cliAtivo = ev.key === 'ArrowDown'
          ? Math.min(cliItens.length - 1, cliAtivo + 1) : Math.max(0, cliAtivo - 1);
        desenharClientes();
      } else if (ev.key === 'Enter' && cliAtivo >= 0 && cliItens[cliAtivo]) {
        ev.preventDefault(); escolherCliente(cliItens[cliAtivo]);
      } else if (ev.key === 'Escape') fecharClientes();
    });
    document.addEventListener('click', function (ev) {
      if (!ev.target.closest('.pm-ft-busca-wrap')) fecharClientes();
    });

    /* Modal de confirmação + faturar (total ou parcial). */
    function fecharModal() {
      var m = document.getElementById('pm-ft-modal');
      if (m) m.remove();
    }
    function abrirModal() {
      var lista = Object.keys(selecionados).map(function (k) { return selecionados[k]; });
      if (!lista.length) return;
      var total = lista.reduce(function (s, it) { return s + Number(it.total || 0); }, 0);
      var porTipo = {};
      lista.forEach(function (it) { porTipo[it.tipo] = (porTipo[it.tipo] || 0) + 1; });
      var clientes = {};
      lista.forEach(function (it) { if (it.cliente_id) clientes[it.cliente_id] = it.cliente_nome || ''; });
      var qtdClientes = Object.keys(clientes).length;
      var resumo = Object.keys(porTipo).map(function (t) {
        return '<div class="pm-ft-resumo-linha"><span>'
          + (t === 'os' ? 'OS' : t === 'pedido' ? 'Pedidos' : 'Vendas')
          + '</span><strong>' + porTipo[t] + '</strong></div>';
      }).join('')
        + '<div class="pm-ft-resumo-linha"><span>Total</span><strong>' + moeda(total) + '</strong></div>'
        + (qtdClientes > 1
          ? '<div class="pm-ft-alert pm-ft-alert-warn">Clientes diferentes no lote (' + qtdClientes
            + '). Cada registro fatura no seu cliente.</div>' : '');
      var formaPadrao = config.forma_padrao || 'Pix';
      var vencPadrao = isoMaisDias(config.vencimento_dias || 0);
      var overlay = document.createElement('div');
      overlay.className = 'pm-ft-modal-overlay';
      overlay.id = 'pm-ft-modal';
      overlay.innerHTML = '<div class="pm-ft-modal" role="dialog" aria-modal="true" aria-label="Confirmar faturamento">'
        + '<h3>Faturar ' + lista.length + (lista.length === 1 ? ' registro' : ' registros') + '</h3>'
        + resumo
        + '<div class="pm-ft-grid">'
        + '<div><label for="pm-ft-m-modo">Modo</label><select id="pm-ft-m-modo">'
        + '<option value="total">Total</option><option value="parcial">Parcial (adiantamento + restante parcelado)</option></select></div>'
        + '<div><label for="pm-ft-m-forma">Forma de pagamento</label><select id="pm-ft-m-forma">'
        + formasOptions(formaPadrao, true) + '</select></div>'
        + '<div id="pm-ft-m-recebido-box"><label class="pm-ft-check"><input type="checkbox" id="pm-ft-m-recebido"'
        + (config.recebido_padrao ? ' checked' : '') + ' /> Já recebido</label></div>'
        + '<div><label for="pm-ft-m-vencimento" id="pm-ft-m-vencimento-label">Vencimento</label>'
        + '<input id="pm-ft-m-vencimento" type="date" value="' + vencPadrao + '" /></div>'
        + '<div class="pm-ft-m-parcial" hidden><label for="pm-ft-m-adiantamento-pct">Adiantamento (%)</label>'
        + '<input id="pm-ft-m-adiantamento-pct" type="number" min="0" max="100" step="1" value="50" /></div>'
        + '<div class="pm-ft-m-parcial" hidden><label for="pm-ft-m-forma-restante">Restante em</label>'
        + '<select id="pm-ft-m-forma-restante">' + formasLancOptions('Boleto') + '</select></div>'
        + '<div class="pm-ft-m-parcial" hidden><label for="pm-ft-m-parcelas">Parcelas do restante</label>'
        + '<input id="pm-ft-m-parcelas" type="number" min="1" max="12" step="1" value="'
        + esc(config.parcelas_padrao || 1) + '" /></div>'
        + '<div><label for="pm-ft-m-conta">Conta destino</label>'
        + '<input id="pm-ft-m-conta" type="text" list="pm-ft-contas" value="' + esc(config.conta_destino_padrao || '') + '" />'
        + '<datalist id="pm-ft-contas">' + (estado.contas_destino || []).map(function (c) { return '<option value="' + esc(c) + '">'; }).join('') + '</datalist></div>'
        + '<div><label for="pm-ft-m-categoria">Categoria</label>'
        + '<input id="pm-ft-m-categoria" type="text" list="pm-ft-categorias" value="' + esc(config.categoria_padrao || '') + '" />'
        + '<datalist id="pm-ft-categorias">' + (estado.categorias || []).map(function (c) { return '<option value="' + esc(c) + '">'; }).join('') + '</datalist></div>'
        + '<div class="pm-ft-m-parcial" hidden><label for="pm-ft-m-intervalo">Intervalo (dias)</label>'
        + '<input id="pm-ft-m-intervalo" type="number" min="1" max="365" step="1" value="'
        + esc(config.intervalo_parcelas_dias || 30) + '" /></div>'
        + '</div>'
        + '<div class="pm-ft-actions pm-ft-mais">'
        + '<button type="button" class="pm-ft-btn" id="pm-ft-m-cancelar">Cancelar</button>'
        + '<button type="button" class="pm-ft-btn pm-ft-btn-primary" id="pm-ft-m-confirmar">Confirmar</button>'
        + '</div></div>';
      app.appendChild(overlay);
      var modoSel = overlay.querySelector('#pm-ft-m-modo');
      var formaSel = overlay.querySelector('#pm-ft-m-forma');
      var recebidoChk = overlay.querySelector('#pm-ft-m-recebido');
      var vencInput = overlay.querySelector('#pm-ft-m-vencimento');
      var vencLabel = overlay.querySelector('#pm-ft-m-vencimento-label');
      function sincronizarModal() {
        var parcial = modoSel.value === 'parcial';
        overlay.querySelectorAll('.pm-ft-m-parcial').forEach(function (el) { el.hidden = !parcial; });
        var crediario = formaSel.value === 'Crediário do Cliente';
        overlay.querySelector('#pm-ft-m-recebido-box').hidden = parcial || crediario;
        if (crediario) recebidoChk.checked = false;
        vencLabel.textContent = parcial ? '1º vencimento do restante'
          : (recebidoChk.checked ? 'Data do recebimento' : 'Vencimento');
        if (!parcial && recebidoChk.checked && vencInput.value === vencPadrao) vencInput.value = hojeIso();
      }
      modoSel.addEventListener('change', sincronizarModal);
      formaSel.addEventListener('change', sincronizarModal);
      recebidoChk.addEventListener('change', sincronizarModal);
      sincronizarModal();
      overlay.querySelector('#pm-ft-m-cancelar').addEventListener('click', fecharModal);
      overlay.addEventListener('click', function (ev) { if (ev.target === overlay) fecharModal(); });
      overlay.querySelector('#pm-ft-m-confirmar').addEventListener('click', function () {
        var btn = this;
        btn.disabled = true; btn.textContent = 'Faturando…';
        var payload = {
          lote_uuid: uuid(),
          modo: modoSel.value,
          forma_pagamento: formaSel.value,
          recebido: recebidoChk.checked,
          vencimento: vencInput.value,
          data_recebimento: recebidoChk.checked ? vencInput.value : null,
          conta_destino: overlay.querySelector('#pm-ft-m-conta').value.trim(),
          categoria: overlay.querySelector('#pm-ft-m-categoria').value.trim(),
          itens: lista.map(function (it) { return { tipo: it.tipo, id: it.id }; })
        };
        if (modoSel.value === 'parcial') {
          payload.parcial = {
            adiantamento_pct: Number(overlay.querySelector('#pm-ft-m-adiantamento-pct').value || 0),
            forma_restante: overlay.querySelector('#pm-ft-m-forma-restante').value,
            parcelas: Number(overlay.querySelector('#pm-ft-m-parcelas').value || 1),
            vencimento_inicial: vencInput.value,
            intervalo_dias: Number(overlay.querySelector('#pm-ft-m-intervalo').value || 30)
          };
        }
        post(app.dataset.urlFaturar, payload).then(function (d) {
          fecharModal();
          mostrarResultado(d, payload);
          (d.resultados || []).forEach(function (r) {
            if (r.status === 'sucesso' || r.status === 'ja_faturado') {
              delete selecionados[r.tipo + ':' + r.id];
            }
          });
          carregarLista();
          carregarHistorico();
        }).catch(function (e) {
          btn.disabled = false; btn.textContent = 'Confirmar';
          feedback(e.message, 'err');
        });
      });
    }
    function mostrarResultado(d, payloadAnterior) {
      var r = d.resumo || {};
      var tipoMsg = r.erro ? (r.sucesso || r.ja_faturado ? 'warn' : 'err') : 'ok';
      feedback('Lote #' + d.lote_id + ': ' + (r.sucesso || 0) + ' faturado(s), '
        + (r.ja_faturado || 0) + ' já faturado(s), ' + (r.erro || 0) + ' erro(s) · '
        + moeda(r.total || 0) + '.', tipoMsg);
      var falhos = (d.resultados || []).filter(function (x) { return x.status === 'erro'; });
      var html = '<section class="pm-ft-card"><h3>Resultado do lote #' + esc(d.lote_id) + '</h3>'
        + (d.resultados || []).map(function (x) {
          return '<div class="pm-ft-resumo-linha"><span><strong>' + esc(x.numero) + '</strong> '
            + esc(x.cliente_nome || '') + ' ' + badgeStatus(x.status)
            + (x.erro ? '<small class="pm-ft-muted"> ' + esc(x.erro) + '</small>' : '')
            + '</span><strong>' + moeda(x.valor) + '</strong></div>';
        }).join('')
        + (falhos.length
          ? '<div class="pm-ft-actions pm-ft-mais"><button type="button" class="pm-ft-btn" id="pm-ft-btn-retomar">Tentar de novo só os falhos (' + falhos.length + ')</button></div>'
          : '')
        + '</section>';
      document.getElementById('pm-ft-resultado').innerHTML = html;
      var btnRetomar = document.getElementById('pm-ft-btn-retomar');
      if (btnRetomar) {
        btnRetomar.addEventListener('click', function () {
          btnRetomar.disabled = true; btnRetomar.textContent = 'Tentando…';
          var payload = Object.assign({}, payloadAnterior, {
            lote_uuid: uuid(),
            confirmado_crediario: true,
            itens: falhos.map(function (x) { return { tipo: x.tipo, id: x.id }; })
          });
          post(app.dataset.urlFaturar, payload).then(function (d2) {
            mostrarResultado(d2, payload);
            carregarLista(); carregarHistorico();
          }).catch(function (e) { feedback(e.message, 'err'); });
        });
      }
    }
    document.getElementById('pm-ft-btn-faturar').addEventListener('click', abrirModal);

    function carregarHistorico() {
      return get(app.dataset.urlHistorico + qs({ limite: 10 })).then(function (d) {
        var box = document.getElementById('pm-ft-historico');
        var lotes = d.lotes || [];
        box.innerHTML = lotes.length ? lotes.map(function (l) {
          return '<div class="pm-ft-resumo-linha"><span><strong>Lote #' + l.id + '</strong> '
            + esc(l.forma_pagamento) + ' · ' + esc(l.usuario_nome || '') + ' · '
            + dataBr(l.created_at) + ' ' + badgeStatus(l.status)
            + '<small class="pm-ft-muted"> ' + l.qtd_sucesso + ' faturado(s), '
            + l.qtd_ja_faturado + ' já faturado(s), ' + l.qtd_erro + ' erro(s)</small></span>'
            + '<strong>' + moeda(l.total) + '</strong>'
            + '<span class="pm-ft-actions">'
            + '<button type="button" class="pm-ft-btn pm-ft-btn-sm" data-acao2="lote-detalhe" data-id="' + l.id + '">Detalhe</button>'
            + '<button type="button" class="pm-ft-btn pm-ft-btn-sm" data-acao2="recibo" data-tipo="lote" data-id="' + l.id + '">Recibo</button>'
            + (usuario.pode_estornar && l.status !== 'desfeito'
              ? '<button type="button" class="pm-ft-btn pm-ft-btn-sm" data-acao2="lote-desfazer" data-id="' + l.id + '">Desfazer lote</button>' : '')
            + '</span></div>';
        }).join('') : '<div class="pm-ft-vazio">Nenhum lote ainda.</div>';
      }).catch(function () { /* histórico é acessório */ });
    }
    preencherStatus();
    carregarLista();
    carregarHistorico();
  }

  /* ============ Parciais ============ */
  if (pagina === 'parciais') {
    var formaAd = document.getElementById('pm-ft-pc-forma-adiantamento');
    var formaRe = document.getElementById('pm-ft-pc-forma-restante');
    formaAd.innerHTML = formasLancOptions('Pix');
    formaRe.innerHTML = formasLancOptions('Boleto');
    document.getElementById('pm-ft-pc-data-adiantamento').value = hojeIso();
    document.getElementById('pm-ft-pc-vencimento').value = isoMaisDias(30);
    document.getElementById('pm-ft-pc-parcelas').value = config.parcelas_padrao || 1;
    document.getElementById('pm-ft-pc-intervalo').value = config.intervalo_parcelas_dias || 30;
    var origemSel = document.getElementById('pm-ft-pc-origem');
    function sincronizarOrigem() {
      var despesa = origemSel.value === 'despesa';
      document.getElementById('pm-ft-pc-numero-box').hidden = despesa;
      document.getElementById('pm-ft-pc-despesa-box').hidden = !despesa;
      document.getElementById('pm-ft-pc-fornecedor-box').hidden = !despesa;
      document.getElementById('pm-ft-pc-total-box').hidden = !despesa;
    }
    origemSel.addEventListener('change', sincronizarOrigem);
    sincronizarOrigem();

    function planoHtml(pl) {
      var parcelas = (pl.parcelas || []).map(function (pc) {
        return '<div class="pm-ft-resumo-linha"><span>' + esc(pc.rotulo) + ' · '
          + esc(pc.forma || '') + ' · venc. ' + dataBr(pc.vencimento) + ' '
          + badgeStatus(pc.status)
          + (pc.lancamento_id ? '<small class="pm-ft-muted"> lançamento #' + pc.lancamento_id + '</small>' : '')
          + (pc.erro ? '<small class="pm-ft-muted"> ' + esc(pc.erro) + '</small>' : '')
          + '</span><strong>' + moeda(pc.valor) + '</strong>'
          + '<span class="pm-ft-actions">'
          + ((pc.status === 'pendente' || pc.status === 'vencido') && usuario.pode_baixar
            ? '<button type="button" class="pm-ft-btn pm-ft-btn-sm" data-acao2="baixar-parcela" data-id="' + pl.id + '" data-parcela="' + pc.id + '">Baixar</button>'
              + '<button type="button" class="pm-ft-btn pm-ft-btn-sm" data-acao2="prorrogar" data-parcela="' + pc.id + '">Prorrogar</button>' : '')
          + (pc.status === 'pago'
            ? '<button type="button" class="pm-ft-btn pm-ft-btn-sm" data-acao2="recibo" data-tipo="parcela" data-id="' + pc.id + '">Recibo</button>'
              + (usuario.pode_estornar
                ? '<button type="button" class="pm-ft-btn pm-ft-btn-sm" data-acao2="estornar-baixa" data-parcela="' + pc.id + '">Estornar baixa</button>' : '')
            : '')
          + '</span></div>';
      }).join('');
      var acoes = '';
      if (usuario.pode_faturar && pl.nao_programado > 0) {
        acoes += '<button type="button" class="pm-ft-btn pm-ft-btn-sm" data-acao="restante" data-id="' + pl.id + '">Programar restante (' + moeda(pl.nao_programado) + ')</button>';
      }
      if (usuario.pode_baixar && (pl.parcelas || []).some(function (pc) { return pc.status === 'pendente' || pc.status === 'vencido'; })) {
        acoes += '<button type="button" class="pm-ft-btn pm-ft-btn-sm" data-acao="baixar" data-id="' + pl.id + '">Baixar parcelas pendentes</button>';
      }
      if (!pl.cancelado && usuario.pode_faturar && pl.saldo_restante > 0) {
        acoes += '<button type="button" class="pm-ft-btn pm-ft-btn-sm" data-acao2="renegociar" data-id="' + pl.id + '">Renegociar</button>';
      }
      if (!pl.cancelado && usuario.pode_cobrar && pl.tipo === 'receita' && pl.saldo_restante > 0) {
        acoes += '<button type="button" class="pm-ft-btn pm-ft-btn-sm" data-acao2="cobrar" data-id="' + pl.id + '">Cobrar (WhatsApp)</button>';
      }
      if (usuario.pode_faturar) {
        acoes += '<button type="button" class="pm-ft-btn pm-ft-btn-sm" data-acao2="anexar" data-id="' + pl.id + '">Anexar NF</button>';
      }
      if (!pl.cancelado && usuario.pode_estornar) {
        acoes += '<button type="button" class="pm-ft-btn pm-ft-btn-sm" data-acao2="cancelar-plano" data-id="' + pl.id + '">Cancelar plano</button>';
      }
      return '<div class="pm-ft-item"><h4>' + esc(pl.numero) + ' ' + badgeStatus(pl.status)
        + ' <span class="pm-ft-badge">' + (pl.tipo === 'despesa' ? 'Despesa' : 'Receita') + '</span></h4>'
        + '<div class="pm-ft-resumo-linha"><span>' + esc(pl.cliente_nome || '') + '</span>'
        + ((pl.conta_destino || pl.categoria)
          ? '<small class="pm-ft-muted">' + esc([pl.conta_destino, pl.categoria].filter(Boolean).join(' · ')) + '</small>' : '')
        + '<strong>Total ' + moeda(pl.total) + ' · Pago ' + moeda(pl.pago)
        + ' · Saldo ' + moeda(pl.saldo_restante) + '</strong></div>'
        + parcelas
        + (acoes ? '<div class="pm-ft-actions pm-ft-mais">' + acoes + '</div>' : '')
        + '</div>';
    }
    window.__pmFtPlanoHtml = planoHtml;
    function carregarParciais() {
      var status = document.getElementById('pm-ft-pc-filtro-status').value;
      return get(app.dataset.urlParciais + qs({ status: status, limite: 20 })).then(function (d) {
        var box = document.getElementById('pm-ft-parciais');
        var planos = d.planos || [];
        box.innerHTML = planos.length ? planos.map(planoHtml).join('')
          : '<div class="pm-ft-vazio">Nenhum plano parcial.</div>';
        box.querySelectorAll('button[data-acao]').forEach(function (b) {
          b.addEventListener('click', function () {
            var planoId = Number(b.dataset.id);
            if (b.dataset.acao === 'baixar') {
              b.disabled = true;
              post(app.dataset.urlParcialBaixar, { plano_id: planoId }).then(function (r) {
                feedback('Parcelas baixadas: ' + (r.baixadas || 0) + '.', r.avisos && r.avisos.length ? 'warn' : 'ok');
                carregarParciais();
              }).catch(function (e) { feedback(e.message, 'err'); });
            } else {
              var parcelas = window.prompt('Parcelas do restante (1 a 12):', '1');
              if (parcelas === null) return;
              var forma = window.prompt('Forma do restante (Boleto, Cartão de Crédito, Pix…):', 'Boleto');
              if (forma === null) return;
              b.disabled = true;
              post(app.dataset.urlParcialRestante, {
                plano_id: planoId, parcelas: Number(parcelas || 1), forma_restante: forma,
                vencimento_inicial: isoMaisDias(30),
                intervalo_dias: config.intervalo_parcelas_dias || 30
              }).then(function (r) {
                feedback('Restante programado.', r.avisos && r.avisos.length ? 'warn' : 'ok');
                carregarParciais();
              }).catch(function (e) { feedback(e.message, 'err'); });
            }
          });
        });
      }).catch(function (e) { feedback(e.message, 'err'); });
    }
    document.getElementById('pm-ft-pc-filtro-status').addEventListener('change', carregarParciais);
    document.getElementById('pm-ft-btn-parcial-criar').addEventListener('click', function () {
      var btn = this;
      var payload = {
        uuid: uuid(),
        origem_tipo: origemSel.value,
        origem_id: Number(document.getElementById('pm-ft-pc-numero').value || 0),
        descricao: document.getElementById('pm-ft-pc-descricao').value.trim(),
        cliente_nome: document.getElementById('pm-ft-pc-fornecedor').value.trim(),
        total: Number(document.getElementById('pm-ft-pc-total').value || 0),
        adiantamento: Number(document.getElementById('pm-ft-pc-adiantamento').value || 0),
        forma_adiantamento: formaAd.value,
        data_adiantamento: document.getElementById('pm-ft-pc-data-adiantamento').value,
        forma_restante: formaRe.value,
        parcelas: Number(document.getElementById('pm-ft-pc-parcelas').value || 0),
        vencimento_inicial: document.getElementById('pm-ft-pc-vencimento').value,
        intervalo_dias: Number(document.getElementById('pm-ft-pc-intervalo').value || 30),
        conta_destino: (document.getElementById('pm-ft-pc-conta') || {}).value || '',
        categoria: (document.getElementById('pm-ft-pc-categoria') || {}).value || ''
      };
      btn.disabled = true; btn.textContent = 'Registrando…';
      post(app.dataset.urlParcialCriar, payload).then(function (d) {
        btn.disabled = false; btn.textContent = 'Registrar parcial';
        var pl = d.plano || {};
        feedback((d.ja_existia ? 'Plano já existia (não duplicado): ' : 'Parcial registrado: ')
          + (pl.numero || '') + ' · saldo ' + moeda(pl.saldo_restante || 0) + '.',
          d.avisos && d.avisos.length ? 'warn' : 'ok');
        carregarParciais();
      }).catch(function (e) {
        btn.disabled = false; btn.textContent = 'Registrar parcial';
        feedback(e.message, 'err');
      });
    });
    carregarParciais();
  }

  /* ============ Financeiro (configurações fora da central) ============ */
  if (pagina === 'financeiro') {
    function campoHtml(modulo, campo, valor) {
      var id = 'pm-ft-fin-' + modulo.slug + '-' + campo.key;
      var rotulo = '<label for="' + esc(id) + '">' + esc(campo.label || campo.key) + '</label>';
      var ajuda = campo.help ? '<small class="pm-ft-muted">' + esc(campo.help) + '</small>' : '';
      if (campo.type === 'boolean') {
        return '<div><label class="pm-ft-check"><input type="checkbox" id="' + esc(id)
          + '" data-chave="' + esc(campo.key) + '"' + (valor ? ' checked' : '') + ' /> '
          + esc(campo.label || campo.key) + '</label>' + ajuda + '</div>';
      }
      if (campo.type === 'select') {
        var opcoes = (campo.options || []).map(function (o) {
          var v = typeof o === 'object' ? o.value : o;
          var l = typeof o === 'object' ? (o.label || o.value) : o;
          return '<option value="' + esc(v) + '"' + (String(v) === String(valor) ? ' selected' : '') + '>' + esc(l) + '</option>';
        }).join('');
        return '<div>' + rotulo + '<select id="' + esc(id) + '" data-chave="' + esc(campo.key) + '">'
          + opcoes + '</select>' + ajuda + '</div>';
      }
      var tipo = campo.type === 'number' ? 'number' : 'text';
      return '<div>' + rotulo + '<input id="' + esc(id) + '" data-chave="' + esc(campo.key)
        + '" type="' + tipo + '" value="' + esc(valor == null ? '' : valor) + '" />' + ajuda + '</div>';
    }
    function carregarFinanceiro() {
      return get(app.dataset.urlFinanceiroConfig).then(function (d) {
        var box = document.getElementById('pm-ft-financeiro');
        var modulos = d.modulos || [];
        if (!modulos.length) {
          box.innerHTML = '<div class="pm-ft-vazio">Nenhum módulo com configurações financeiras nesta base.</div>';
          return;
        }
        box.innerHTML = modulos.map(function (m, i) {
          return '<section class="pm-ft-card" data-modulo="' + esc(m.slug) + '">'
            + '<h3>' + esc(m.nome) + ' <span class="pm-ft-selo">v' + esc(m.versao) + '</span></h3>'
            + '<div class="pm-ft-grid">'
            + m.campos.map(function (c) { return campoHtml(m, c, (m.valores || {})[c.key]); }).join('')
            + '</div><div class="pm-ft-actions pm-ft-mais">'
            + '<button type="button" class="pm-ft-btn pm-ft-btn-primary" data-salvar="' + i + '">Salvar</button>'
            + '</div></section>';
        }).join('');
        box.querySelectorAll('button[data-salvar]').forEach(function (b) {
          b.addEventListener('click', function () {
            var m = modulos[Number(b.dataset.salvar)];
            var secao = b.closest('[data-modulo]');
            var values = {};
            secao.querySelectorAll('[data-chave]').forEach(function (el) {
              var campo = m.campos.filter(function (c) { return c.key === el.dataset.chave; })[0] || {};
              if (campo.type === 'boolean') values[el.dataset.chave] = el.checked;
              else if (campo.type === 'number') values[el.dataset.chave] = Number(el.value || 0);
              else values[el.dataset.chave] = el.value;
            });
            b.disabled = true; b.textContent = 'Salvando…';
            post(app.dataset.urlFinanceiroConfig, { module_slug: m.slug, values: values })
              .then(function () {
                b.disabled = false; b.textContent = 'Salvar';
                feedback('Financeiro de ' + m.nome + ' salvo.', 'ok');
              }).catch(function (e) {
                b.disabled = false; b.textContent = 'Salvar';
                feedback(e.message, 'err');
              });
          });
        });
      }).catch(function (e) { feedback(e.message, 'err'); });
    }
    carregarFinanceiro();
  }

  /* ============ Holerites + Terceirizados (financeiro/admin) ============ */
  function numFt(v) { var n = parseFloat(String(v == null ? '' : v).replace(',', '.')); return isNaN(n) ? 0 : n; }
  function valFt(id) { var el = document.getElementById(id); return el ? el.value : ''; }
  function modalFt(titulo, corpoHtml) {
    var antigo = document.getElementById('pm-ft-modal-geral');
    if (antigo) antigo.remove();
    var overlay = document.createElement('div');
    overlay.className = 'pm-ft-modal-overlay';
    overlay.id = 'pm-ft-modal-geral';
    overlay.innerHTML = '<div class="pm-ft-modal" role="dialog" aria-modal="true" aria-label="'
      + esc(titulo) + '"><h3>' + esc(titulo) + '</h3>' + corpoHtml + '</div>';
    app.appendChild(overlay);
    overlay.addEventListener('click', function (ev) {
      if (ev.target === overlay) overlay.remove();
    });
    var fechar = overlay.querySelector('[data-acao="fechar-modal"]');
    if (fechar) fechar.addEventListener('click', function () { overlay.remove(); });
    return overlay.querySelector('.pm-ft-modal');
  }
  var usuariosVinculoCache = null;
  function carregarUsuariosVinculo() {
    if (usuariosVinculoCache) return Promise.resolve(usuariosVinculoCache);
    return get(app.dataset.urlUsuariosVinculo).then(function (data) {
      usuariosVinculoCache = data;
      return data;
    });
  }
  function selectUsuarioVinculo(id, atualId, tipo) {
    var dados = usuariosVinculoCache || { usuarios: [] };
    var opcoes = '<option value="">Sem vínculo (não usa o sistema)</option>'
      + (dados.usuarios || []).filter(function (u) {
          var ocupado = tipo === 'funcionario' ? u.funcionario_id : u.terceirizado_id;
          return !ocupado || String(u.id) === String(atualId || '');
        }).map(function (u) {
          return '<option value="' + esc(u.id) + '"'
            + (String(u.id) === String(atualId || '') ? ' selected' : '') + '>'
            + esc(u.nome) + ' · ' + esc(u.email)
            + (u.grupo_nome ? ' · ' + esc(u.grupo_nome) : '')
            + (u.ativo ? '' : ' · login inativo') + '</option>';
        }).join('');
    return '<div><label for="' + id + '">Usuário do sistema (login)</label>'
      + '<select id="' + id + '">' + opcoes + '</select></div>';
  }
  function campoFt(id, rotulo, tipo, valor) {
    return '<div><label for="' + id + '">' + esc(rotulo) + '</label>'
      + '<input id="' + id + '" type="' + (tipo || 'text') + '" value="' + esc(valor == null ? '' : valor) + '" /></div>';
  }

  if (pagina === 'holerites') {
    var funcionarios = [];
    document.getElementById('pm-ft-hol-forma').innerHTML =
      formasLancOptions(config.forma_padrao || 'Pix');
    function linhaItemHtml(tipo, descricao, valor) {
      return '<div class="pm-ft-grid pm-ft-hol-linha" data-tipo="' + tipo + '">'
        + '<div><label>Descrição</label><input type="text" class="pm-ft-hol-desc" value="'
        + esc(descricao || '') + '" /></div>'
        + '<div><label>Valor (R$)</label><input type="number" min="0" step="0.01" inputmode="decimal" class="pm-ft-hol-valor" value="'
        + esc(valor != null ? numFt(valor).toFixed(2) : '') + '" /></div>'
        + '<div class="pm-ft-actions"><button type="button" class="pm-ft-btn" data-acao="remover-linha">Remover</button></div></div>';
    }
    function ligarLinhas() {
      app.querySelectorAll('.pm-ft-hol-linha [data-acao="remover-linha"]').forEach(function (btn) {
        btn.onclick = function () { btn.closest('.pm-ft-hol-linha').remove(); resumirHolerite(); };
      });
      app.querySelectorAll('.pm-ft-hol-valor').forEach(function (inp) {
        inp.oninput = resumirHolerite;
      });
    }
    function coletarItens(tipo) {
      var itens = [];
      app.querySelectorAll('.pm-ft-hol-linha[data-tipo="' + tipo + '"]').forEach(function (linha) {
        var desc = linha.querySelector('.pm-ft-hol-desc').value.trim();
        var valor = numFt(linha.querySelector('.pm-ft-hol-valor').value);
        if (desc && valor > 0) itens.push({ descricao: desc, valor: valor });
      });
      return itens;
    }
    function resumirHolerite() {
      var prov = coletarItens('provento').reduce(function (s, i) { return s + i.valor; }, 0);
      var desc = coletarItens('desconto').reduce(function (s, i) { return s + i.valor; }, 0);
      document.getElementById('pm-ft-hol-resumo').textContent =
        'Proventos ' + moeda(prov) + ' · Descontos ' + moeda(desc)
        + ' · Líquido ' + moeda(prov - desc);
    }
    function adicionarLinha(tipo, descricao, valor) {
      var box = document.getElementById(tipo === 'provento' ? 'pm-ft-hol-proventos' : 'pm-ft-hol-descontos');
      box.insertAdjacentHTML('beforeend', linhaItemHtml(tipo, descricao, valor));
      ligarLinhas();
      resumirHolerite();
    }
    document.getElementById('pm-ft-btn-add-provento').addEventListener('click', function () {
      adicionarLinha('provento', '', null);
    });
    document.getElementById('pm-ft-btn-add-desconto').addEventListener('click', function () {
      adicionarLinha('desconto', '', null);
    });
    adicionarLinha('provento', 'Salário base', null);

    function carregarFuncionarios() {
      var buscaEl = document.getElementById('pm-ft-func-busca');
      var busca = buscaEl ? buscaEl.value.trim() : '';
      return get(app.dataset.urlFuncionarios
        + (busca ? '?busca=' + encodeURIComponent(busca) : '')).then(function (data) {
        funcionarios = data.funcionarios || [];
        var sel = document.getElementById('pm-ft-hol-funcionario');
        var atual = sel.value;
        sel.innerHTML = '<option value="">Selecione…</option>' + funcionarios
          .filter(function (f) { return f.ativo; })
          .map(function (f) {
            return '<option value="' + esc(f.id) + '">' + esc(f.nome)
              + (f.cargo ? ' (' + esc(f.cargo) + ')' : '') + '</option>';
          }).join('');
        if (atual) sel.value = atual;
        document.getElementById('pm-ft-funcionarios').innerHTML = funcionarios.length
          ? funcionarios.map(function (f) {
              var u = f.usuario || null;
              return '<div class="pm-ft-item"><h4>' + esc(f.nome)
                + (f.ativo ? '' : ' <span class="pm-ft-badge pm-ft-badge-err">Inativo</span>') + '</h4>'
                + '<p class="pm-ft-muted">' + esc([f.cargo,
                    u ? 'Login: ' + u.email + (u.grupo_nome ? ' · ' + u.grupo_nome : '')
                      + (u.ativo ? '' : ' · login inativo') : 'Sem login vinculado',
                    f.documento,
                    f.admissao ? 'Admissão ' + dataBr(f.admissao) : '',
                    f.demissao ? 'Demissão ' + dataBr(f.demissao) : '',
                    f.salario_base ? 'Salário base ' + moeda(f.salario_base) : '',
                    f.comissao_percentual ? 'Comissão ' + String(f.comissao_percentual).replace('.', ',') + '%' : '',
                    f.chave_pagamento ? 'Chave: ' + f.chave_pagamento : ''].filter(Boolean).join(' · ') || '—')
                + '</p><div class="pm-ft-actions">'
                + '<button type="button" class="pm-ft-btn pm-ft-btn-sm" data-acao="editar-funcionario" data-id="'
                + esc(f.id) + '">Editar</button></div></div>';
            }).join('')
          : '<div class="pm-ft-vazio">Nenhum funcionário cadastrado.</div>';
        app.querySelectorAll('[data-acao="editar-funcionario"]').forEach(function (btn) {
          btn.addEventListener('click', function () {
            modalFuncionario(funcionarios.filter(function (f) {
              return String(f.id) === btn.dataset.id;
            })[0]);
          });
        });
      }).catch(function (e) { feedback(e.message, 'err'); });
    }
    function modalFuncionario(f) {
      f = f || {};
      carregarUsuariosVinculo().catch(function () { return { usuarios: [], grupos: [] }; })
        .then(function (dados) {
        var podeGrupo = !!(dados && dados.pode_alterar_grupo);
        var grupoAtual = f.usuario ? f.usuario.permissoes_id : '';
        var modal = modalFt(f.id ? 'Editar funcionário' : 'Novo funcionário',
          '<div class="pm-ft-grid">'
          + selectUsuarioVinculo('pm-ft-func-usuario', f.usuarios_id, 'funcionario')
          + campoFt('pm-ft-func-nome', 'Nome (vem do login se vinculado)', 'text', f.nome)
          + campoFt('pm-ft-func-cargo', 'Cargo', 'text', f.cargo)
          + campoFt('pm-ft-func-documento', 'Documento (CPF)', 'text', f.documento)
          + campoFt('pm-ft-func-admissao', 'Admissão', 'date', f.admissao)
          + campoFt('pm-ft-func-demissao', 'Demissão', 'date', f.demissao)
          + campoFt('pm-ft-func-salario', 'Salário base (R$)', 'number', f.salario_base)
          + campoFt('pm-ft-func-comissao', 'Comissão no PDV (%)', 'number', f.comissao_percentual)
          + campoFt('pm-ft-func-chave', 'Chave de pagamento (Pix)', 'text', f.chave_pagamento)
          + (podeGrupo
            ? '<div><label for="pm-ft-func-grupo">Grupo de permissão do login</label>'
              + '<select id="pm-ft-func-grupo"><option value="">Manter atual</option>'
              + ((dados.grupos || []).map(function (g) {
                  return '<option value="' + esc(g.id) + '"'
                    + (String(g.id) === String(grupoAtual) ? ' selected' : '') + '>'
                    + esc(g.nome) + '</option>';
                }).join('')) + '</select></div>'
            : (f.usuario && f.usuario.grupo_nome
              ? '<div><label>Grupo de permissão</label><p class="pm-ft-muted">'
                + esc(f.usuario.grupo_nome) + '</p></div>' : ''))
          + campoFt('pm-ft-func-obs', 'Observações', 'text', f.observacoes)
          + '<div><label><input id="pm-ft-func-ativo" type="checkbox"'
          + (f.ativo === false ? '' : ' checked') + ' /> Ativo</label></div>'
          + (podeGrupo
            ? '<div><label><input id="pm-ft-func-alterar-login" type="checkbox" /> '
              + 'Ativar/desativar o login junto</label></div>' : '')
          + '</div><div class="pm-ft-actions">'
          + '<button type="button" class="pm-ft-btn pm-ft-btn-primary" data-acao="confirmar">Salvar funcionário</button>'
          + '<button type="button" class="pm-ft-btn" data-acao="fechar-modal">Cancelar</button></div>');
        var selUsuario = document.getElementById('pm-ft-func-usuario');
        selUsuario.addEventListener('change', function () {
          var u = ((dados.usuarios || []).filter(function (x) {
            return String(x.id) === selUsuario.value;
          })[0]) || null;
          if (u) {
            document.getElementById('pm-ft-func-nome').value = u.nome;
            if (u.cpf) document.getElementById('pm-ft-func-documento').value = u.cpf;
            var selGrupo = document.getElementById('pm-ft-func-grupo');
            if (selGrupo) selGrupo.value = String(u.permissoes_id);
          }
        });
        modal.querySelector('[data-acao="confirmar"]').addEventListener('click', function () {
          var grupoEl = document.getElementById('pm-ft-func-grupo');
          var loginEl = document.getElementById('pm-ft-func-alterar-login');
          post(app.dataset.urlFuncionarioSalvar, {
            id: f.id || null,
            usuarios_id: selUsuario.value ? Number(selUsuario.value) : null,
            nome: valFt('pm-ft-func-nome').trim(),
            cargo: valFt('pm-ft-func-cargo').trim(),
            documento: valFt('pm-ft-func-documento').trim(),
            admissao: valFt('pm-ft-func-admissao') || null,
            demissao: valFt('pm-ft-func-demissao') || null,
            salario_base: numFt(valFt('pm-ft-func-salario')),
            comissao_percentual: numFt(valFt('pm-ft-func-comissao')),
            chave_pagamento: valFt('pm-ft-func-chave').trim(),
            observacoes: valFt('pm-ft-func-obs').trim(),
            permissoes_id: grupoEl && grupoEl.value ? Number(grupoEl.value) : null,
            alterar_login: !!(loginEl && loginEl.checked),
            ativo: document.getElementById('pm-ft-func-ativo').checked
          }).then(function (d) {
            usuariosVinculoCache = null;
            feedback('Funcionário salvo.'
              + ((d.avisos || []).length ? ' ' + d.avisos.join(' ') : ''),
              (d.avisos || []).length ? 'warn' : 'ok');
            document.getElementById('pm-ft-modal-geral').remove();
            carregarFuncionarios();
          }).catch(function (e) { feedback(e.message, 'err'); });
        });
      });
    }
    document.getElementById('pm-ft-btn-novo-funcionario').addEventListener('click', function () {
      modalFuncionario(null);
    });
    var buscaFuncTimer = null;
    var buscaFuncEl = document.getElementById('pm-ft-func-busca');
    if (buscaFuncEl) buscaFuncEl.addEventListener('input', function () {
      clearTimeout(buscaFuncTimer);
      buscaFuncTimer = setTimeout(carregarFuncionarios, 350);
    });
    document.getElementById('pm-ft-hol-funcionario').addEventListener('change', function () {
      var f = funcionarios.filter(function (x) {
        return String(x.id) === valFt('pm-ft-hol-funcionario');
      })[0];
      if (f && numFt(f.salario_base) > 0) {
        var primeira = app.querySelector('.pm-ft-hol-linha[data-tipo="provento"] .pm-ft-hol-valor');
        if (primeira && !primeira.value) {
          primeira.value = numFt(f.salario_base).toFixed(2);
          resumirHolerite();
        }
      }
      if (f && f.usuarios_id) {
        get(app.dataset.urlFuncionarioComissao + '?funcionario_id=' + encodeURIComponent(f.id)
          + '&competencia=' + encodeURIComponent(valFt('pm-ft-hol-competencia') || ''))
          .then(function (d) {
            if (d.comissao_valor > 0) {
              feedback('Comissão do PDV na competência: ' + moeda(d.comissao_valor)
                + ' (' + d.vendas_pdv + ' venda(s)). Entra no holerite se a opção estiver marcada.', 'ok');
            }
          }).catch(function () { /* comissão é só conferência */ });
      }
    });
    function imprimirHolerite(h) {
      var prov = (h.itens || []).filter(function (i) { return i.tipo === 'provento'; });
      var desc = (h.itens || []).filter(function (i) { return i.tipo === 'desconto'; });
      var linha = function (i, sinal) {
        return '<tr><td>' + esc(i.descricao) + '</td><td class="pm-ft-num">'
          + sinal + ' ' + moeda(i.valor) + '</td></tr>';
      };
      var box = document.getElementById('pm-ft-holerite-impressao');
      box.hidden = false;
      box.innerHTML = '<div class="pm-ft-doc"><h2>Holerite ' + esc(h.codigo) + '</h2>'
        + '<p><strong>' + esc(h.funcionario_nome) + '</strong>'
        + (h.cargo ? ' · ' + esc(h.cargo) : '') + '<br />Competência: ' + esc(h.competencia)
        + ' · Período: ' + esc(dataBr(h.inicio)) + ' a ' + esc(dataBr(h.fim)) + '</p>'
        + '<table class="pm-ft-tabela"><tbody>'
        + prov.map(function (i) { return linha(i, '+'); }).join('')
        + desc.map(function (i) { return linha(i, '−'); }).join('')
        + '<tr><td><strong>Total de proventos</strong></td><td class="pm-ft-num"><strong>'
        + moeda(h.total_proventos) + '</strong></td></tr>'
        + '<tr><td><strong>Total de descontos</strong></td><td class="pm-ft-num"><strong>'
        + moeda(h.total_descontos) + '</strong></td></tr>'
        + '<tr><td><strong>Líquido a receber</strong></td><td class="pm-ft-num"><strong>'
        + moeda(h.liquido) + '</strong></td></tr>'
        + '</tbody></table>'
        + '<p class="pm-ft-muted">Forma: ' + esc(h.forma_pagamento)
        + ' · Vencimento: ' + esc(dataBr(h.vencimento))
        + ' · Situação: ' + esc(h.financeiro_status) + '</p>'
        + '<p class="pm-ft-assinatura">Assinatura: ___________________________________</p></div>';
      window.print();
    }
    function carregarHolerites() {
      return get(app.dataset.urlHolerites).then(function (data) {
        var lista = data.holerites || [];
        document.getElementById('pm-ft-holerites').innerHTML = lista.length
          ? lista.map(function (h) {
              return '<div class="pm-ft-item"><h4>' + esc(h.codigo) + ' · '
                + esc(h.funcionario_nome) + ' · ' + esc(h.competencia) + ' · '
                + moeda(h.liquido) + '</h4>'
                + '<p class="pm-ft-muted">Proventos ' + moeda(h.total_proventos)
                + ' · Descontos ' + moeda(h.total_descontos) + ' · ' + esc(h.forma_pagamento)
                + ' · ' + esc(h.status === 'cancelado' ? 'Cancelado' : h.financeiro_status)
                + (h.lancamento_id ? ' · lançamento #' + esc(h.lancamento_id) : '') + '</p>'
                + '<div class="pm-ft-actions">'
                + '<button type="button" class="pm-ft-btn pm-ft-btn-sm" data-acao="hol-imprimir" data-id="' + esc(h.id) + '">Imprimir / PDF</button>'
                + (h.status !== 'cancelado' && h.financeiro_status === 'pendente' && !h.lancamento_id
                  ? '<button type="button" class="pm-ft-btn pm-ft-btn-sm" data-acao="hol-financeiro" data-id="' + esc(h.id) + '">Gerar financeiro</button>' : '')
                + (h.status !== 'cancelado'
                  ? '<button type="button" class="pm-ft-btn pm-ft-btn-sm" data-acao="hol-cancelar" data-id="' + esc(h.id) + '">Cancelar</button>' : '')
                + '</div></div>';
            }).join('')
          : '<div class="pm-ft-vazio">Nenhum holerite gerado ainda.</div>';
        app.querySelectorAll('[data-acao="hol-imprimir"]').forEach(function (btn) {
          btn.addEventListener('click', function () {
            var h = lista.filter(function (x) { return String(x.id) === btn.dataset.id; })[0];
            if (h) imprimirHolerite(h);
          });
        });
        app.querySelectorAll('[data-acao="hol-financeiro"]').forEach(function (btn) {
          btn.addEventListener('click', function () {
            post(app.dataset.urlHoleriteFinanceiro, { holerite_id: Number(btn.dataset.id) })
              .then(function (d) {
                feedback('Financeiro do holerite gerado.'
                  + ((d.avisos || []).length ? ' ' + d.avisos.join(' ') : ''),
                  (d.avisos || []).length ? 'warn' : 'ok');
                carregarHolerites();
              }).catch(function (e) { feedback(e.message, 'err'); });
          });
        });
        app.querySelectorAll('[data-acao="hol-cancelar"]').forEach(function (btn) {
          btn.addEventListener('click', function () {
            if (!window.confirm('Cancelar este holerite?')) return;
            post(app.dataset.urlHoleriteCancelar, { id: Number(btn.dataset.id) })
              .then(function (d) {
                feedback((d.avisos || ['Holerite cancelado.']).join(' '), 'warn');
                carregarHolerites();
              }).catch(function (e) { feedback(e.message, 'err'); });
          });
        });
      }).catch(function (e) { feedback(e.message, 'err'); });
    }
    document.getElementById('pm-ft-btn-holerite-gerar').addEventListener('click', function () {
      if (!valFt('pm-ft-hol-funcionario')) { feedback('Selecione o funcionário.', 'warn'); return; }
      post(app.dataset.urlHoleriteGerar, {
        uuid: uuid(), funcionario_id: Number(valFt('pm-ft-hol-funcionario')),
        competencia: valFt('pm-ft-hol-competencia'),
        proventos: coletarItens('provento'), descontos: coletarItens('desconto'),
        forma_pagamento: valFt('pm-ft-hol-forma'),
        vencimento: valFt('pm-ft-hol-vencimento') || null,
        pago: document.getElementById('pm-ft-hol-pago').checked,
        incluir_comissao: !!(document.getElementById('pm-ft-hol-comissao')
          && document.getElementById('pm-ft-hol-comissao').checked)
      }).then(function (d) {
        var h = d.holerite || {};
        feedback('Holerite ' + (h.codigo || '') + ' gerado · líquido ' + moeda(h.liquido) + '.'
          + ((d.avisos || []).length ? ' ' + d.avisos.join(' ') : ''),
          (d.avisos || []).length ? 'warn' : 'ok');
        carregarHolerites();
      }).catch(function (e) { feedback(e.message, 'err'); });
    });
    carregarFuncionarios();
    carregarHolerites();
  }

  if (pagina === 'terceirizados') {
    var terceirizados = [];
    document.getElementById('pm-ft-ter-forma').innerHTML =
      formasLancOptions(config.forma_padrao || 'Pix');
    function carregarTerceirizados() {
      return get(app.dataset.urlTerceirizados).then(function (data) {
        terceirizados = data.terceirizados || [];
        var sel = document.getElementById('pm-ft-ter-terceirizado');
        var atual = sel.value;
        sel.innerHTML = '<option value="">Selecione…</option>' + terceirizados
          .filter(function (t) { return t.ativo; })
          .map(function (t) {
            return '<option value="' + esc(t.id) + '">' + esc(t.nome)
              + (t.servico ? ' (' + esc(t.servico) + ')' : '') + '</option>';
          }).join('');
        if (atual) sel.value = atual;
        document.getElementById('pm-ft-terceirizados').innerHTML = terceirizados.length
          ? terceirizados.map(function (t) {
              return '<div class="pm-ft-item"><h4>' + esc(t.nome)
                + (t.ativo ? '' : ' <span class="pm-ft-badge pm-ft-badge-err">Inativo</span>') + '</h4>'
                + '<p class="pm-ft-muted">' + esc([t.servico,
                    t.usuario ? 'Login: ' + t.usuario.email
                      + (t.usuario.grupo_nome ? ' · ' + t.usuario.grupo_nome : '') : 'Sem login vinculado',
                    t.documento,
                    t.chave_pagamento ? 'Chave: ' + t.chave_pagamento : ''].filter(Boolean).join(' · ') || '—')
                + '</p><div class="pm-ft-actions">'
                + '<button type="button" class="pm-ft-btn pm-ft-btn-sm" data-acao="editar-terceirizado" data-id="'
                + esc(t.id) + '">Editar</button></div></div>';
            }).join('')
          : '<div class="pm-ft-vazio">Nenhum terceirizado cadastrado.</div>';
        app.querySelectorAll('[data-acao="editar-terceirizado"]').forEach(function (btn) {
          btn.addEventListener('click', function () {
            modalTerceirizado(terceirizados.filter(function (t) {
              return String(t.id) === btn.dataset.id;
            })[0]);
          });
        });
      }).catch(function (e) { feedback(e.message, 'err'); });
    }
    function modalTerceirizado(t) {
      t = t || {};
      carregarUsuariosVinculo().catch(function () { return { usuarios: [] }; })
        .then(function (dados) {
        var modal = modalFt(t.id ? 'Editar terceirizado' : 'Novo terceirizado',
          '<div class="pm-ft-grid">'
          + selectUsuarioVinculo('pm-ft-terc-usuario', t.usuarios_id, 'terceirizado')
          + campoFt('pm-ft-terc-nome', 'Nome (vem do login se vinculado)', 'text', t.nome)
          + campoFt('pm-ft-terc-servico', 'Serviço', 'text', t.servico)
          + campoFt('pm-ft-terc-documento', 'Documento', 'text', t.documento)
          + campoFt('pm-ft-terc-chave', 'Chave de pagamento (Pix)', 'text', t.chave_pagamento)
          + campoFt('pm-ft-terc-obs', 'Observações', 'text', t.observacoes)
          + '<div><label><input id="pm-ft-terc-ativo" type="checkbox"'
          + (t.ativo === false ? '' : ' checked') + ' /> Ativo</label></div>'
          + '</div><div class="pm-ft-actions">'
          + '<button type="button" class="pm-ft-btn pm-ft-btn-primary" data-acao="confirmar">Salvar terceirizado</button>'
          + '<button type="button" class="pm-ft-btn" data-acao="fechar-modal">Cancelar</button></div>');
        var selUsuario = document.getElementById('pm-ft-terc-usuario');
        selUsuario.addEventListener('change', function () {
          var u = ((dados.usuarios || []).filter(function (x) {
            return String(x.id) === selUsuario.value;
          })[0]) || null;
          if (u) {
            document.getElementById('pm-ft-terc-nome').value = u.nome;
            if (u.cpf) document.getElementById('pm-ft-terc-documento').value = u.cpf;
          }
        });
        modal.querySelector('[data-acao="confirmar"]').addEventListener('click', function () {
          post(app.dataset.urlTerceirizadoSalvar, {
            id: t.id || null,
            usuarios_id: selUsuario.value ? Number(selUsuario.value) : null,
            nome: valFt('pm-ft-terc-nome').trim(),
            servico: valFt('pm-ft-terc-servico').trim(),
            documento: valFt('pm-ft-terc-documento').trim(),
            chave_pagamento: valFt('pm-ft-terc-chave').trim(),
            observacoes: valFt('pm-ft-terc-obs').trim(),
            ativo: document.getElementById('pm-ft-terc-ativo').checked
          }).then(function () {
            usuariosVinculoCache = null;
            feedback('Terceirizado salvo.', 'ok');
            document.getElementById('pm-ft-modal-geral').remove();
            carregarTerceirizados();
          }).catch(function (e) { feedback(e.message, 'err'); });
        });
      });
    }
    document.getElementById('pm-ft-btn-novo-terceirizado').addEventListener('click', function () {
      modalTerceirizado(null);
    });
    function carregarPagamentosTerceirizados() {
      return get(app.dataset.urlTerceirizadoPagamentos).then(function (data) {
        var lista = data.pagamentos || [];
        document.getElementById('pm-ft-ter-pagamentos').innerHTML = lista.length
          ? lista.map(function (p) {
              return '<div class="pm-ft-item"><h4>' + esc(p.codigo) + ' · '
                + esc(p.terceirizado_nome) + ' · ' + moeda(p.valor) + '</h4>'
                + '<p class="pm-ft-muted">' + esc(p.descricao)
                + (p.inicio ? ' · ' + esc(dataBr(p.inicio)) + (p.fim ? ' a ' + esc(dataBr(p.fim)) : '') : '')
                + ' · ' + esc(p.forma_pagamento) + ' · ' + esc(p.financeiro_status)
                + (p.lancamento_id ? ' · lançamento #' + esc(p.lancamento_id) : '') + '</p>'
                + (p.financeiro_status === 'pendente' && !p.lancamento_id
                  ? '<div class="pm-ft-actions"><button type="button" class="pm-ft-btn pm-ft-btn-sm" data-acao="ter-financeiro" data-id="'
                    + esc(p.id) + '">Gerar financeiro</button></div>' : '')
                + '</div>';
            }).join('')
          : '<div class="pm-ft-vazio">Nenhum pagamento gerado ainda.</div>';
        app.querySelectorAll('[data-acao="ter-financeiro"]').forEach(function (btn) {
          btn.addEventListener('click', function () {
            post(app.dataset.urlTerceirizadoFinanceiro, { pagamento_id: Number(btn.dataset.id) })
              .then(function (d) {
                feedback('Financeiro do pagamento gerado.'
                  + ((d.avisos || []).length ? ' ' + d.avisos.join(' ') : ''),
                  (d.avisos || []).length ? 'warn' : 'ok');
                carregarPagamentosTerceirizados();
              }).catch(function (e) { feedback(e.message, 'err'); });
          });
        });
      }).catch(function (e) { feedback(e.message, 'err'); });
    }
    document.getElementById('pm-ft-btn-terceirizado-pagar').addEventListener('click', function () {
      if (!valFt('pm-ft-ter-terceirizado')) { feedback('Selecione o terceirizado.', 'warn'); return; }
      post(app.dataset.urlTerceirizadoPagar, {
        uuid: uuid(), terceirizado_id: Number(valFt('pm-ft-ter-terceirizado')),
        descricao: valFt('pm-ft-ter-descricao').trim(),
        valor: numFt(valFt('pm-ft-ter-valor')),
        inicio: valFt('pm-ft-ter-inicio') || null,
        fim: valFt('pm-ft-ter-fim') || null,
        forma_pagamento: valFt('pm-ft-ter-forma'),
        vencimento: valFt('pm-ft-ter-vencimento') || null,
        pago: document.getElementById('pm-ft-ter-pago').checked,
        observacoes: valFt('pm-ft-ter-obs').trim()
      }).then(function (d) {
        var p = d.pagamento || {};
        feedback('Pagamento ' + (p.codigo || '') + ' gerado · ' + moeda(p.valor) + '.'
          + ((d.avisos || []).length ? ' ' + d.avisos.join(' ') : ''),
          (d.avisos || []).length ? 'warn' : 'ok');
        carregarPagamentosTerceirizados();
      }).catch(function (e) { feedback(e.message, 'err'); });
    });
    carregarTerceirizados();
    carregarPagamentosTerceirizados();
  }


  /* ============ Essenciais 2026-12-12 ============ */
  var baseAjax = (app.dataset.urlHistorico || '').replace(/\/ajax_[^/]*$/, '');
  function urlAjax(nome) { return baseAjax + '/ajax_' + nome; }
  function baixarArquivo(arquivo) {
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
  function imprimirRecibo(recibo) {
    var itens = (recibo.itens || []).map(function (it) {
      var desc = it.descricao || it.numero || '';
      var valor = it.valor != null ? it.valor : (it.liquido != null ? it.liquido : '');
      return '<div class="pm-ft-resumo-linha"><span>' + esc((it.tipo ? (it.tipo === 'desconto' ? '- ' : '+ ') : '') + desc)
        + '</span><strong>' + (valor === '' ? '' : moeda(valor)) + '</strong></div>';
    }).join('');
    var box = document.getElementById('pm-ft-recibo-impressao');
    if (!box) {
      box = document.createElement('div');
      box.id = 'pm-ft-recibo-impressao';
      box.className = 'pm-ft-impressao';
      app.appendChild(box);
    }
    box.hidden = false;
    box.innerHTML = '<h3>' + esc(recibo.titulo || 'Recibo') + ' ' + esc(recibo.numero || '') + '</h3>'
      + '<div class="pm-ft-resumo-linha"><span>' + esc(recibo.contraparte || '') + '</span><strong>' + moeda(recibo.valor) + '</strong></div>'
      + '<p>' + esc(recibo.descricao || '') + '</p>'
      + itens
      + '<p>Forma: ' + esc(recibo.forma || '—') + ' · Vencimento: ' + dataBr(recibo.vencimento)
      + ' · Situação: ' + esc(recibo.status || '') + '</p>'
      + (recibo.pix_chave ? '<p>Pix: ' + esc(recibo.pix_chave) + '</p>' : '')
      + '<p class="pm-ft-muted">Emitido por ' + esc(recibo.emitido_por || '') + ' em '
      + esc(String(recibo.emitido_em || '').replace('T', ' ')) + '</p>'
      + '<div class="pm-ft-actions"><button type="button" class="pm-ft-btn pm-ft-btn-primary" id="pm-ft-recibo-print">Imprimir / PDF</button>'
      + '<button type="button" class="pm-ft-btn" id="pm-ft-recibo-fechar">Fechar</button></div>';
    box.scrollIntoView({ block: 'nearest' });
    document.getElementById('pm-ft-recibo-print').addEventListener('click', function () { window.print(); });
    document.getElementById('pm-ft-recibo-fechar').addEventListener('click', function () { box.hidden = true; });
  }
  function recarregarPagina() { window.location.reload(); }

  document.addEventListener('click', function (ev) {
    var b = ev.target.closest ? ev.target.closest('button[data-acao2]') : null;
    if (!b) return;
    var acao = b.dataset.acao2;
    var id = Number(b.dataset.id || 0);
    var parcelaId = Number(b.dataset.parcela || 0);
    function feito(d, msg) {
      feedback(msg + ((d.avisos || []).length ? ' ' + d.avisos.join(' ') : ''),
        (d.avisos || []).length ? 'warn' : 'ok');
      recarregarPagina();
    }
    if (acao === 'baixar-parcela') {
      var comAcrescimo = window.confirm('Baixar esta parcela? OK = com multa/juros se vencida; Cancelar = sem acréscimo.');
      b.disabled = true;
      post(app.dataset.urlParcialBaixar, { plano_id: id, parcela_id: parcelaId, aplicar_acrescimo: comAcrescimo })
        .then(function (d) { feito(d, 'Parcela baixada.'); })
        .catch(function (e) { feedback(e.message, 'err'); b.disabled = false; });
    } else if (acao === 'prorrogar') {
      var novaData = window.prompt('Nova data de vencimento (AAAA-MM-DD):', isoMaisDias(30));
      if (!novaData) return;
      post(urlAjax('parcial_prorrogar'), { parcela_id: parcelaId, nova_data: novaData })
        .then(function (d) { feito(d, 'Parcela prorrogada.'); })
        .catch(function (e) { feedback(e.message, 'err'); });
    } else if (acao === 'estornar-baixa') {
      var motivoE = window.prompt('Motivo do estorno da baixa:');
      if (!motivoE) return;
      post(urlAjax('parcial_estornar_baixa'), { parcela_id: parcelaId, motivo: motivoE })
        .then(function (d) { feito(d, 'Baixa estornada.'); })
        .catch(function (e) { feedback(e.message, 'err'); });
    } else if (acao === 'renegociar') {
      var qtd = window.prompt('Renegociar saldo em quantas parcelas (1 a 24)?', '3');
      if (!qtd) return;
      var formaR = window.prompt('Forma das parcelas (Boleto, Pix, Cartão de Crédito…):', 'Boleto');
      if (!formaR) return;
      var vencR = window.prompt('1º vencimento (AAAA-MM-DD):', isoMaisDias(30));
      if (!vencR) return;
      post(urlAjax('parcial_renegociar'), { plano_id: id, uuid: uuid(), parcelas: Number(qtd),
        forma_restante: formaR, vencimento_inicial: vencR, intervalo_dias: 30 })
        .then(function (d) { feito(d, 'Plano renegociado.'); })
        .catch(function (e) { feedback(e.message, 'err'); });
    } else if (acao === 'cancelar-plano') {
      var motivoC = window.prompt('Motivo do cancelamento do plano:');
      if (!motivoC) return;
      post(urlAjax('parcial_cancelar'), { plano_id: id, motivo: motivoC })
        .then(function (d) { feito(d, 'Plano cancelado.'); })
        .catch(function (e) { feedback(e.message, 'err'); });
    } else if (acao === 'cobrar') {
      var promessa = window.prompt('Promessa de pagamento (AAAA-MM-DD, opcional):', '');
      post(urlAjax('cobranca_registrar'), { plano_id: id, uuid: uuid(),
        promessa_data: promessa || null })
        .then(function (d) {
          feedback('Cobrança registrada.' + ((d.avisos || []).length ? ' ' + d.avisos.join(' ') : ''),
            (d.avisos || []).length ? 'warn' : 'ok');
          if (d.whatsapp_link) window.open(d.whatsapp_link, '_blank', 'noopener');
        })
        .catch(function (e) { feedback(e.message, 'err'); });
    } else if (acao === 'anexar') {
      var input = document.createElement('input');
      input.type = 'file';
      input.accept = '.pdf,.jpg,.jpeg,.png,.webp,.xml,application/pdf,image/*,text/xml';
      input.addEventListener('change', function () {
        var arquivo = input.files && input.files[0];
        if (!arquivo) return;
        var leitor = new FileReader();
        leitor.onload = function () {
          var b64 = String(leitor.result || '').split(',')[1] || '';
          post(urlAjax('anexo_salvar'), { plano_id: id, nome: arquivo.name,
            mime: arquivo.type || 'application/pdf', conteudo_base64: b64 })
            .then(function (d) { feito(d, 'NF anexada ao plano.'); })
            .catch(function (e) { feedback(e.message, 'err'); });
        };
        leitor.readAsDataURL(arquivo);
      });
      input.click();
    } else if (acao === 'recibo') {
      get(urlAjax('recibo') + qs({ tipo: b.dataset.tipo || 'parcela', id: id }))
        .then(function (d) { imprimirRecibo(d.recibo || {}); })
        .catch(function (e) { feedback(e.message, 'err'); });
    } else if (acao === 'lote-detalhe') {
      get(urlAjax('lote_detalhe') + qs({ id: id })).then(function (d) {
        var lote = d.lote || {};
        var html = '<section class="pm-ft-card"><h3>Lote #' + esc(lote.id) + ' ' + badgeStatus(lote.status) + '</h3>'
          + (d.agrupado_por_cliente || []).map(function (g) {
            return '<div class="pm-ft-resumo-linha"><span>' + esc(g.cliente_nome || '—')
              + ' <small class="pm-ft-muted">' + g.quantidade + ' registro(s)</small></span><strong>'
              + moeda(g.total) + '</strong></div>';
          }).join('')
          + (d.itens || []).map(function (it) {
            return '<div class="pm-ft-resumo-linha"><span><strong>' + esc(it.numero) + '</strong> '
              + esc(it.cliente_nome || '') + ' ' + badgeStatus(it.status)
              + (it.erro ? '<small class="pm-ft-muted"> ' + esc(it.erro) + '</small>' : '')
              + '</span><strong>' + moeda(it.valor) + '</strong></div>';
          }).join('') + '</section>';
        var alvo = document.getElementById('pm-ft-resultado') || app;
        alvo.innerHTML = html;
        alvo.scrollIntoView({ block: 'nearest' });
      }).catch(function (e) { feedback(e.message, 'err'); });
    } else if (acao === 'lote-desfazer') {
      var motivoL = window.prompt('Motivo p/ desfazer o lote (exclui lançamentos e libera venda/OS):');
      if (!motivoL) return;
      post(urlAjax('lote_desfazer'), { lote_id: id, motivo: motivoL })
        .then(function (d) { feito(d, 'Lote desfeito.'); })
        .catch(function (e) { feedback(e.message, 'err'); });
    } else if (acao === 'ter-cancelar') {
      var motivoT = window.prompt('Motivo do cancelamento do pagamento:');
      if (!motivoT) return;
      post(urlAjax('terceirizado_cancelar'), { pagamento_id: id, motivo: motivoT })
        .then(function (d) { feito(d, 'Pagamento cancelado.'); })
        .catch(function (e) { feedback(e.message, 'err'); });
    } else if (acao === 'vale-cancelar') {
      if (!window.confirm('Cancelar este vale? O lançamento dele é excluído na base.')) return;
      post(urlAjax('vale_cancelar'), { vale_id: id })
        .then(function (d) { feito(d, 'Vale cancelado.'); })
        .catch(function (e) { feedback(e.message, 'err'); });
    } else if (acao === 'exportar') {
      var hoje = hojeIso();
      var inicio = window.prompt('Exportar de (AAAA-MM-DD):', isoMaisDias(-29));
      if (!inicio) return;
      var fim = window.prompt('Até (AAAA-MM-DD):', hoje);
      if (!fim) return;
      get(urlAjax('exportar') + qs({ tipo: b.dataset.tipo || 'lotes',
        formato: b.dataset.formato || 'csv', inicio: inicio, fim: fim }))
        .then(function (d) { baixarArquivo(d.arquivo || {}); feedback('Arquivo exportado.', 'ok'); })
        .catch(function (e) { feedback(e.message, 'err'); });
    }
  });

  function painelExportar(tipos) {
    if (!usuario.pode_exportar) return '';
    return '<section class="pm-ft-card"><h3>Exportar</h3><div class="pm-ft-actions">'
      + tipos.map(function (t) {
        return '<button type="button" class="pm-ft-btn pm-ft-btn-sm" data-acao2="exportar" data-tipo="'
          + t[0] + '" data-formato="csv">' + esc(t[1]) + ' CSV</button>'
          + '<button type="button" class="pm-ft-btn pm-ft-btn-sm" data-acao2="exportar" data-tipo="'
          + t[0] + '" data-formato="xls">' + esc(t[1]) + ' XLS</button>';
      }).join('') + '</div></section>';
  }

  if (pagina === 'faturar') {
    var barra = document.getElementById('pm-ft-barra');
    if (barra && usuario.pode_faturar) {
      var btnTodos = document.createElement('button');
      btnTodos.type = 'button';
      btnTodos.className = 'pm-ft-btn';
      btnTodos.textContent = 'Selecionar todos do filtro';
      btnTodos.addEventListener('click', function () {
        var btnMais = document.getElementById('pm-ft-btn-mais');
        var limiteLote = Number(config.limite_lote || 50);
        var cliques = 0;
        function expandir() {
          var visiveis = document.querySelectorAll('#pm-ft-lista input[type="checkbox"][data-chave]').length;
          if (btnMais && !btnMais.hidden && visiveis < limiteLote && cliques < 20) {
            cliques++; btnMais.click();
            setTimeout(expandir, 450);
            return;
          }
          var selVis = document.getElementById('pm-ft-sel-visiveis');
          if (selVis && !selVis.checked) { selVis.checked = true; selVis.dispatchEvent(new Event('change')); }
          feedback('Selecionados os faturáveis do filtro (até o limite do lote: ' + limiteLote + ').', 'ok');
        }
        expandir();
      });
      barra.appendChild(btnTodos);
    }
    var histBox = document.getElementById('pm-ft-historico-box');
    if (histBox) histBox.insertAdjacentHTML('afterend', painelExportar([['lotes', 'Lotes']]));
  }

  if (pagina === 'parciais') {
    var listaParciais = document.getElementById('pm-ft-parciais');
    if (listaParciais) {
      var topo = document.createElement('div');
      topo.className = 'pm-ft-grid';
      topo.innerHTML = '<div><label for="pm-ft-pc-busca">Buscar plano (número/cliente)</label>'
        + '<input id="pm-ft-pc-busca" type="search" placeholder="Digite e Enter" /></div>'
        + '<div><label for="pm-ft-pc-conta">Conta destino (novo plano)</label>'
        + '<input id="pm-ft-pc-conta" type="text" list="pm-ft-contas2" value="' + esc(config.conta_destino_padrao || '') + '" />'
        + '<datalist id="pm-ft-contas2">' + (estado.contas_destino || []).map(function (c) { return '<option value="' + esc(c) + '">'; }).join('') + '</datalist></div>'
        + '<div><label for="pm-ft-pc-categoria">Categoria (novo plano)</label>'
        + '<input id="pm-ft-pc-categoria" type="text" list="pm-ft-categorias2" value="' + esc(config.categoria_padrao || '') + '" />'
        + '<datalist id="pm-ft-categorias2">' + (estado.categorias || []).map(function (c) { return '<option value="' + esc(c) + '">'; }).join('') + '</datalist></div>';
      listaParciais.parentNode.insertBefore(topo, listaParciais);
      var offsetParciais = 0;
      var btnMaisParciais = document.createElement('button');
      btnMaisParciais.type = 'button';
      btnMaisParciais.className = 'pm-ft-btn';
      btnMaisParciais.textContent = 'Mostrar mais planos';
      function renderPlanosExtra(planos, substituir) {
        var html = (planos || []).map(function (pl) {
          return window.__pmFtPlanoHtml ? window.__pmFtPlanoHtml(pl)
            : '<div class="pm-ft-item"><h4>' + esc(pl.numero) + '</h4></div>';
        }).join('');
        if (substituir) listaParciais.innerHTML = html || '<div class="pm-ft-vazio">Nenhum plano encontrado.</div>';
        else listaParciais.insertAdjacentHTML('beforeend', html);
        listaParciais.querySelectorAll('button[data-acao]:not([data-ligado])').forEach(function (b) {
          b.dataset.ligado = '1';
          b.addEventListener('click', function () {
            var planoId = Number(b.dataset.id);
            if (b.dataset.acao === 'baixar') {
              b.disabled = true;
              post(app.dataset.urlParcialBaixar, { plano_id: planoId }).then(function (r) {
                feedback('Parcelas baixadas: ' + (r.baixadas || 0) + '.',
                  r.avisos && r.avisos.length ? 'warn' : 'ok');
                window.location.reload();
              }).catch(function (e) { b.disabled = false; feedback(e.message, 'err'); });
            } else {
              var parcelas = window.prompt('Parcelas do restante (1 a 12):', '1');
              if (parcelas === null) return;
              var forma = window.prompt('Forma do restante (Boleto, Cartão de Crédito, Pix…):', 'Boleto');
              if (forma === null) return;
              b.disabled = true;
              post(app.dataset.urlParcialRestante, {
                plano_id: planoId, parcelas: Number(parcelas || 1), forma_restante: forma,
                vencimento_inicial: isoMaisDias(30),
                intervalo_dias: config.intervalo_parcelas_dias || 30
              }).then(function () {
                feedback('Restante programado.', 'ok');
                window.location.reload();
              }).catch(function (e) { b.disabled = false; feedback(e.message, 'err'); });
            }
          });
        });
      }
      btnMaisParciais.addEventListener('click', function () {
        offsetParciais += 20;
        var busca = document.getElementById('pm-ft-pc-busca').value.trim();
        get(app.dataset.urlParciais + qs({ limite: 20, offset: offsetParciais, busca: busca }))
          .then(function (d) {
            if (!(d.planos || []).length) { feedback('Não há mais planos.', 'warn'); return; }
            renderPlanosExtra(d.planos, false);
            feedback(d.planos.length + ' plano(s) a mais carregado(s). Agrupado: '
              + (d.agrupado_por_cliente || []).map(function (g) {
                return (g.cliente_nome || '—') + ' ' + moeda(g.saldo_restante);
              }).join(' · '), 'ok');
          }).catch(function (e) { feedback(e.message, 'err'); });
      });
      listaParciais.parentNode.insertBefore(btnMaisParciais, listaParciais.nextSibling);
      document.getElementById('pm-ft-pc-busca').addEventListener('keydown', function (ev) {
        if (ev.key !== 'Enter') return;
        offsetParciais = 0;
        var busca = this.value.trim();
        get(app.dataset.urlParciais + qs({ limite: 20, busca: busca })).then(function (d) {
          renderPlanosExtra(d.planos || [], true);
          feedback((d.planos || []).length + ' plano(s) encontrado(s)'
            + (d.tem_mais ? ' (há mais: Mostrar mais)' : '') + '. Agrupado por cliente: '
            + (d.agrupado_por_cliente || []).map(function (g) {
              return (g.cliente_nome || '—') + ' saldo ' + moeda(g.saldo_restante);
            }).join(' · '), 'ok');
        }).catch(function (e) { feedback(e.message, 'err'); });
      });
      // Fornecedor autocompletar (despesa) + conta/categoria no criar:
      var fornInput = document.getElementById('pm-ft-pc-fornecedor');
      if (fornInput) {
        fornInput.setAttribute('list', 'pm-ft-fornecedores');
        var dl = document.createElement('datalist');
        dl.id = 'pm-ft-fornecedores';
        fornInput.parentNode.appendChild(dl);
        var timerForn = null;
        fornInput.addEventListener('input', function () {
          clearTimeout(timerForn);
          var termo = fornInput.value.trim();
          if (termo.length < 2) return;
          timerForn = setTimeout(function () {
            get(urlAjax('fornecedores') + qs({ busca: termo })).then(function (d) {
              dl.innerHTML = (d.fornecedores || []).map(function (f) {
                return '<option value="' + esc(f.nome) + '">' + esc(f.detalhe || '') + '</option>';
              }).join('');
            }).catch(function () {});
          }, 350);
        });
      }
      listaParciais.insertAdjacentHTML('afterend',
        painelExportar([['parciais', 'Planos'], ['parcelas', 'Parcelas']]));
    }
    // Fila de cobrança de vencidos
    if (usuario.pode_cobrar) {
      var secCobranca = document.createElement('section');
      secCobranca.className = 'pm-ft-card';
      secCobranca.innerHTML = '<h3>Cobrança de vencidos</h3><div id="pm-ft-vencidos">'
        + '<div class="pm-ft-vazio">Carregando…</div></div>';
      app.appendChild(secCobranca);
      get(urlAjax('vencidos') + qs({ dias: 7 })).then(function (d) {
        var box = document.getElementById('pm-ft-vencidos');
        var itens = d.itens || [];
        box.innerHTML = itens.length ? itens.map(function (it) {
          return '<div class="pm-ft-resumo-linha"><span><strong>' + esc(it.cliente_nome || '—')
            + '</strong> ' + esc(it.numero) + ' parcela ' + it.numero_parcela
            + ' · venc. ' + dataBr(it.vencimento)
            + (it.dias_atraso > 0 ? ' <span class="pm-ft-badge pm-ft-badge-err">' + it.dias_atraso + 'd atraso</span>' : '')
            + '<small class="pm-ft-muted"> multa ' + moeda(it.multa) + ' + juros ' + moeda(it.juros) + '</small>'
            + '</span><strong>' + moeda(it.total_atualizado) + '</strong>'
            + '<span class="pm-ft-actions"><button type="button" class="pm-ft-btn pm-ft-btn-sm" '
            + 'data-acao2="cobrar" data-id="' + it.plano_id + '">Cobrar</button></span></div>';
        }).join('') : '<div class="pm-ft-vazio">Nada vencido ou vencendo em 7 dias.</div>';
      }).catch(function (e) { feedback(e.message, 'err'); });
    }
  }

  if (pagina === 'holerites') {
    var holBox = document.getElementById('pm-ft-holerites');
    if (holBox) {
      var sec = document.createElement('section');
      sec.className = 'pm-ft-card';
      sec.innerHTML = '<h3>Gerar p/ todos + recorrentes + vales</h3>'
        + '<div class="pm-ft-grid">'
        + '<div><label>Competência</label><input id="pm-ft-todos-competencia" type="month" value="'
        + hojeIso().slice(0, 7) + '" /></div>'
        + '<div><label>Tipo</label><select id="pm-ft-todos-tipo">'
        + '<option value="mensal">Mensal (salário + recorrentes − vales)</option>'
        + '<option value="ferias">Férias (+ terço)</option>'
        + '<option value="decimo_terceiro">13º salário</option></select></div>'
        + '<div><label>Dias de férias / avos do 13º</label>'
        + '<input id="pm-ft-todos-dias" type="number" min="1" max="30" value="30" /></div>'
        + '</div><div class="pm-ft-actions pm-ft-mais">'
        + '<button type="button" class="pm-ft-btn pm-ft-btn-primary" id="pm-ft-btn-gerar-todos">Gerar p/ todos os ativos</button>'
        + '<button type="button" class="pm-ft-btn" id="pm-ft-btn-recorrente">+ Recorrente</button>'
        + '<button type="button" class="pm-ft-btn" id="pm-ft-btn-vale">+ Vale/adiantamento</button>'
        + '</div><div id="pm-ft-recorrentes"></div><div id="pm-ft-vales"></div>';
      holBox.parentNode.insertBefore(sec, holBox);
      document.getElementById('pm-ft-btn-gerar-todos').addEventListener('click', function () {
        var tipo = document.getElementById('pm-ft-todos-tipo').value;
        var dias = Number(document.getElementById('pm-ft-todos-dias').value || 30);
        post(urlAjax('holerite_gerar_todos'), {
          competencia: document.getElementById('pm-ft-todos-competencia').value,
          tipo: tipo, dias_ferias: dias, avos: Math.min(12, dias)
        }).then(function (d) {
          feedback((d.gerados || []).length + ' holerite(s) gerado(s), '
            + (d.pulados || []).length + ' pulado(s)'
            + ((d.pulados || []).length
              ? ' (' + d.pulados.map(function (x) { return x.funcionario + ': ' + x.motivo; }).join('; ') + ')' : '')
            + '.', (d.avisos || []).length ? 'warn' : 'ok');
          setTimeout(recarregarPagina, 1200);
        }).catch(function (e) { feedback(e.message, 'err'); });
      });
      function carregarRecorrentesVales() {
        get(urlAjax('recorrentes')).then(function (d) {
          var box = document.getElementById('pm-ft-recorrentes');
          var rows = d.recorrentes || [];
          box.innerHTML = rows.length ? '<h4>Recorrentes</h4>' + rows.map(function (r) {
            return '<div class="pm-ft-resumo-linha"><span>' + (r.tipo === 'desconto' ? '- ' : '+ ')
              + esc(r.descricao) + ' <small class="pm-ft-muted">funcionário #' + r.funcionario_id
              + (r.ativo ? '' : ' · inativo') + '</small></span><strong>' + moeda(r.valor) + '</strong></div>';
          }).join('') : '';
        }).catch(function () {});
        get(urlAjax('vales')).then(function (d) {
          var box = document.getElementById('pm-ft-vales');
          var rows = d.vales || [];
          box.innerHTML = rows.length ? '<h4>Vales/adiantamentos</h4>' + rows.map(function (v) {
            return '<div class="pm-ft-resumo-linha"><span><strong>' + esc(v.codigo) + '</strong> '
              + esc(v.funcionario_nome) + ' · ' + esc(v.competencia) + ' ' + badgeStatus(v.status === 'aberto' ? 'pendente' : v.status)
              + '</span><strong>' + moeda(v.valor) + '</strong>'
              + '<span class="pm-ft-actions">'
              + '<button type="button" class="pm-ft-btn pm-ft-btn-sm" data-acao2="recibo" data-tipo="vale" data-id="' + v.id + '">Recibo</button>'
              + (v.status === 'aberto' && usuario.pode_estornar
                ? '<button type="button" class="pm-ft-btn pm-ft-btn-sm" data-acao2="vale-cancelar" data-id="' + v.id + '">Cancelar</button>' : '')
              + '</span></div>';
          }).join('') : '';
        }).catch(function () {});
      }
      carregarRecorrentesVales();
      document.getElementById('pm-ft-btn-recorrente').addEventListener('click', function () {
        var fid = window.prompt('ID do funcionário (veja na lista acima):');
        if (!fid) return;
        var tipo = window.prompt('Tipo: provento ou desconto?', 'provento');
        if (!tipo) return;
        var desc = window.prompt('Descrição (ex.: vale-transporte, plano de saúde):');
        if (!desc) return;
        var valor = window.prompt('Valor mensal (R$):');
        if (!valor) return;
        post(urlAjax('recorrente_salvar'), { funcionario_id: Number(fid),
          tipo: tipo.trim().toLowerCase(), descricao: desc,
          valor: Number(String(valor).replace(',', '.')) })
          .then(function () { feedback('Recorrente salvo.', 'ok'); carregarRecorrentesVales(); })
          .catch(function (e) { feedback(e.message, 'err'); });
      });
      document.getElementById('pm-ft-btn-vale').addEventListener('click', function () {
        var fid = window.prompt('ID do funcionário:');
        if (!fid) return;
        var valor = window.prompt('Valor do vale/adiantamento (R$):');
        if (!valor) return;
        var comp = window.prompt('Competência do desconto (AAAA-MM):', hojeIso().slice(0, 7));
        if (!comp) return;
        post(urlAjax('vale_registrar'), { uuid: uuid(), funcionario_id: Number(fid),
          valor: Number(String(valor).replace(',', '.')), competencia: comp, pago: true })
          .then(function (d) {
            feedback('Vale registrado; desconta no holerite de ' + comp + '.', 'ok');
            carregarRecorrentesVales();
          }).catch(function (e) { feedback(e.message, 'err'); });
      });
      holBox.insertAdjacentHTML('afterend', painelExportar([['funcionarios', 'Funcionários'], ['holerites', 'Holerites']]));
    }
  }

  if (pagina === 'terceirizados') {
    var pagBox = document.getElementById('pm-ft-ter-pagamentos');
    if (pagBox) {
      pagBox.insertAdjacentHTML('afterend', painelExportar([['terceirizados', 'Terceirizados']]));
      // Recibo/cancelar por pagamento (delegação via data-acao2):
      var obs = new MutationObserver(function () {
        pagBox.querySelectorAll('[data-acao="ter-financeiro"]').forEach(function (btn) {
          if (btn.dataset.essenciais) return;
          btn.dataset.essenciais = '1';
          var id = btn.dataset.id;
          btn.insertAdjacentHTML('afterend',
            ' <button type="button" class="pm-ft-btn pm-ft-btn-sm" data-acao2="recibo" data-tipo="terceirizado" data-id="' + id + '">Recibo</button>'
            + (usuario.pode_estornar
              ? ' <button type="button" class="pm-ft-btn pm-ft-btn-sm" data-acao2="ter-cancelar" data-id="' + id + '">Cancelar</button>' : ''));
        });
      });
      obs.observe(pagBox, { childList: true, subtree: true });
    }
  }

  /* Relatórios: renderizador comum do Core (pm_relatorios_comum). */
})();
