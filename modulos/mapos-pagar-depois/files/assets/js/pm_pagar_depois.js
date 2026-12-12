/* PAINEL Master — Módulo Crediário do Cliente v1.0.1
 * Tela só de apresentação: tudo via controller do módulo (que chama o
 * Painel server-side). Valores em centavos; entrada em R$ pt-BR.
 * Autor/Criador: Edgar Meireles · MIT.
 */
(function () {
  'use strict';
  if (window.__pmPagarDepoisCarregado) return; window.__pmPagarDepoisCarregado = true;
  var __alerta = document.getElementById('pm-pd-js-alerta'); if (__alerta) __alerta.hidden = true;
  var app = document.getElementById('pm-pagar-depois-app');
  if (!app) return;
  var dadosEl = document.getElementById('pm-pd-dados');
  var inicial = {};
  try { inicial = JSON.parse(dadosEl ? dadosEl.textContent : '{}') || {}; } catch (e) { inicial = {}; }
  var usuario = inicial.usuario || {};
  var csrfName = app.dataset.csrfName;
  var csrfHash = app.dataset.csrfHash;
  var clienteAtual = null;

  function $(id) { return document.getElementById(id); }
  function esc(v) {
    return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function brl(centavos) {
    if (centavos == null) return '—';
    return (Number(centavos) / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
  }
  function dataBr(v) {
    if (!v) return '—';
    var p = String(v).slice(0, 10).split('-');
    return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : String(v);
  }
  function dataHoraBr(v) {
    if (!v) return '—';
    var d = new Date(String(v).replace(' ', 'T'));
    return isNaN(d) ? String(v) : d.toLocaleString('pt-BR');
  }
  // "1.234,56" / "1234.56" / "50" -> centavos (inteiro, pode ser negativo)
  function parseCentavos(texto) {
    var t = String(texto || '').trim().replace(/[R$\s]/g, '');
    if (!t) return null;
    var neg = t.charAt(0) === '-';
    t = t.replace(/^-/, '');
    if (t.indexOf(',') >= 0) t = t.replace(/\./g, '').replace(',', '.');
    var n = Number(t);
    if (!isFinite(n)) return null;
    return (neg ? -1 : 1) * Math.round(n * 100);
  }
  function feedback(msg, tipo) {
    // Erro não deixa "Carregando…" para sempre (1.0.1).
    if (msg && tipo === 'err') {
      document.querySelectorAll('*').forEach(function (el) {
        if (!el.children.length && /^Carregando/.test(el.textContent.trim())) el.textContent = msg;
      });
    }
    var box = $('pm-pd-feedback');
    if (!box) return;
    box.className = 'pm-pd-alert pm-pd-alert-' + (tipo || 'ok');
    box.textContent = msg || '';
    box.hidden = !msg;
    if (msg) box.scrollIntoView({ block: 'nearest' });
  }
  // CSRF da base regenera a cada POST (inclusive nativos): POSTs em
  // paralelo disputando o token caíam em 403 HTML e o r.json()
  // estourava "token inválido ... is not valid JSON" na tela do
  // Edgar (recebimento maior que o devido). Padrão do PDV v1.6.2:
  // fila serial de POSTs, token renovado em toda resposta (e pelo
  // cookie), parse seguro e, num 403 sem JSON, renovação via
  // ajax_estado com UMA retentativa. Erro de negócio (ex.:
  // CREDIARIO_CONFIRMAR) volta em JSON e vira confirmação amigável.
  function csrfDoCookie() {
    var metaNome = document.querySelector('meta[name="csrf-token-name"]');
    var metaCookie = document.querySelector('meta[name="csrf-cookie-name"]');
    if (!metaNome || !metaCookie) return null;
    var nome = metaCookie.getAttribute('content') || '';
    var partes = String(document.cookie || '').split(';');
    for (var i = 0; i < partes.length; i++) {
      var par = partes[i].trim().split('=');
      if (par[0] === nome) return { campo: metaNome.getAttribute('content') || csrfName,
        valor: decodeURIComponent(par.slice(1).join('=')) };
    }
    return null;
  }
  function urlEstado() {
    if (app.dataset.urlEstado) return app.dataset.urlEstado;
    var p = app.dataset.urlPagamento || '';
    return p ? p.replace(/ajax_pagamento.*$/, 'ajax_estado') : '';
  }
  function tratarResposta(r, url) {
    return r.text().then(function (texto) {
      var json = null;
      try { json = JSON.parse(texto); } catch (e) { /* não-JSON */ }
      if (!json) {
        var rota = String(url || '').split('/').pop() || 'ajax';
        var e = new Error(r.status === 403
          ? 'A base recusou a ação (HTTP 403 em ' + rota + '): token vencido, sessão expirada ou sem permissão. Recarregue a tela.'
          : 'A base respondeu HTTP ' + r.status + ' sem JSON em ' + rota + '. Recarregue a tela.');
        e.code = r.status === 403 ? 'HTTP_403_SEM_JSON' : 'HTTP_SEM_JSON';
        throw e;
      }
      if (json.csrf_hash) csrfHash = json.csrf_hash;
      if (!json.ok) { var e2 = new Error(json.error || 'Erro.'); e2.code = json.code; e2.crediario = json.crediario; throw e2; }
      return json.data || {};
    });
  }
  function getJson(url) {
    return fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return tratarResposta(r, url); });
  }
  var filaPost = Promise.resolve();
  function postJsonUmaVez(url, corpo) {
    var fd = new FormData();
    var csrf = csrfDoCookie();
    fd.append(csrf ? csrf.campo : csrfName, csrf ? csrf.valor : csrfHash);
    fd.append('payload', JSON.stringify(corpo || {}));
    return fetch(url, { method: 'POST', credentials: 'same-origin',
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: fd })
      .then(function (r) { return tratarResposta(r, url); });
  }
  function postJson(url, corpo) {
    var executar = function () {
      return postJsonUmaVez(url, corpo).catch(function (err) {
        if (!err || err.code !== 'HTTP_403_SEM_JSON' || !urlEstado()) throw err;
        return getJson(urlEstado()).then(function () { return postJsonUmaVez(url, corpo); });
      });
    };
    var resultado = filaPost.then(executar, executar);
    filaPost = resultado.then(function () {}, function () {});
    return resultado;
  }
  function ponto(termometro) {
    var t = ['verde', 'amarelo', 'vermelho'].indexOf(termometro) >= 0 ? termometro : 'verde';
    return '<span class="pm-pd-ponto pm-pd-ponto-' + t + '" aria-hidden="true"></span>';
  }
  var TIPOS = {
    uso: 'Uso do limite', pagamento: 'Recebimento',
    pagamento_no_ato: 'Pagamento no ato', ajuste: 'Ajuste', estorno: 'Estorno',
    credito_troca: 'Saldo de troca (crédito)', uso_saldo: 'Uso do saldo de troca'
  };
  var FORMAS = {
    dinheiro: 'Dinheiro', pix: 'Pix', cartao_credito: 'Cartão de crédito',
    cartao_debito: 'Cartão de débito', boleto: 'Boleto',
    transferencia: 'Transferência', pagar_depois: 'Crediário do Cliente', outra: 'Outra'
  };

  // ---------------- Tela principal ----------------
  var busca = $('pm-pd-busca');
  if (busca) {
    var timer = null;
    function linhaCliente(c) {
      return '<button type="button" class="pm-pd-resultado" data-cliente-id="' + esc(c.cliente_id) + '">' +
        '<span>' + ponto(c.termometro) + ' ' + esc(c.cliente_nome || ('Cliente #' + c.cliente_id)) +
        ' <span class="pm-pd-muted">#' + esc(c.cliente_id) + '</span></span>' +
        '<span class="pm-pd-muted">disponível ' + esc(brl(c.disponivel_centavos)) +
        (c.utilizado_centavos > 0 ? ' · devendo ' + esc(brl(c.utilizado_centavos)) : '') +
        (c.saldo_troca_centavos > 0 ? ' · saldo de troca ' + esc(brl(c.saldo_troca_centavos)) : '') +
        '</span></button>';
    }
    function mostrarClientes(lista) {
      var box = $('pm-pd-resultados');
      lista = lista.slice(0, 10);
      box.innerHTML = lista.length ? lista.map(linhaCliente).join('')
        : '<p class="pm-pd-muted">' + (busca.value.trim().length >= 2
          ? 'Nenhum cliente encontrado.' : 'Digite nome, documento ou telefone…') + '</p>';
      box.querySelectorAll('[data-cliente-id]').forEach(function (btn) {
        btn.addEventListener('click', function () { selecionar(Number(btn.dataset.clienteId)); });
      });
    }
    mostrarClientes([]); /* autocompletar: sem lista ao abrir */
    busca.addEventListener('input', function () {
      clearTimeout(timer);
      timer = setTimeout(function () {
        var termo = busca.value.trim();
        if (termo.length < 2) { mostrarClientes([]); return; }
        getJson(app.dataset.urlClientes + '?busca=' + encodeURIComponent(termo))
          .then(function (d) { mostrarClientes(d.clientes || []); })
          .catch(function (e) { feedback(e.message, 'err'); });
      }, 350);
    });

    function kpi(label, valor, negativo) {
      return '<div class="pm-pd-kpi"><div class="pm-pd-kpi-label">' + esc(label) + '</div>' +
        '<div class="pm-pd-kpi-valor' + (negativo ? ' negativo' : '') + '">' + esc(valor) + '</div></div>';
    }
    function mostrarCliente(c) {
      clienteAtual = c;
      $('pm-pd-cliente-card').hidden = false;
      $('pm-pd-cliente-nome').innerHTML = ponto(c.termometro) + ' ' +
        esc(c.cliente_nome || ('Cliente #' + c.cliente_id)) + ' <span class="pm-pd-muted">#' + esc(c.cliente_id) + '</span>';
      $('pm-pd-kpis').innerHTML =
        kpi('Limite (' + (c.limite_origem === 'cliente' ? 'do cliente' : 'padrão') + ')', brl(c.limite_centavos)) +
        kpi('Devendo (limite)', brl(c.utilizado_centavos)) +
        kpi('Disponível (limite)', brl(c.disponivel_centavos), c.disponivel_centavos < 0) +
        kpi('Saldo de troca', brl(c.saldo_troca_centavos || 0)) +
        kpi('Vencido', brl(c.vencido_centavos), c.vencido_centavos > 0);
      $('pm-pd-cliente-extra').textContent =
        (c.proximo_vencimento ? 'Próximo vencimento: ' + dataBr(c.proximo_vencimento) + '. ' : '') +
        (c.acima_limite ? 'Cliente acima do limite. ' : '') +
        (c.observacao ? 'Obs.: ' + c.observacao : '');
      carregarHistorico();
    }
    function selecionar(clienteId) {
      getJson(app.dataset.urlCliente + '?cliente_id=' + clienteId)
        .then(function (d) { mostrarCliente(d.cliente); feedback(''); })
        .catch(function (e) { feedback(e.message, 'err'); });
    }
    function carregarHistorico() {
      if (!clienteAtual) return;
      getJson(app.dataset.urlMovimentacoes + '?cliente_id=' + clienteAtual.cliente_id + '&limite=100')
        .then(function (d) {
          var movs = d.movimentacoes || [];
          $('pm-pd-historico').innerHTML = movs.length
            ? '<div class="pm-pd-tabela-wrap"><table><thead><tr><th>Data</th><th>Tipo</th><th>Descrição</th>' +
              '<th>Forma</th><th class="num">Valor</th><th>Vencimento</th><th>Usuário</th><th></th></tr></thead><tbody>' +
              movs.map(function (m) {
                var origem = m.origem_id ? ' (' + esc(String(m.origem_tipo || '').toUpperCase()) + ' #' + esc(m.origem_id) + ')' : '';
                return '<tr><td>' + esc(dataHoraBr(m.created_at)) + '</td><td>' + esc(TIPOS[m.tipo] || m.tipo) + '</td>' +
                  '<td>' + esc(m.descricao || '') + origem +
                  (m.observacao ? '<br /><span class="pm-pd-muted">' + esc(m.observacao) + '</span>' : '') + '</td>' +
                  '<td>' + esc(FORMAS[m.forma] || m.forma || '—') + '</td>' +
                  '<td class="num">' + esc(brl(m.valor_centavos)) + '</td>' +
                  '<td>' + esc(dataBr(m.vencimento)) + '</td>' +
                  '<td>' + esc(m.usuario_nome || '—') + '</td>' +
                  '<td>' + (usuario.usuario_admin && m.tipo !== 'estorno'
                    ? '<button type="button" class="pm-pd-btn" data-estornar="' + esc(m.id) + '">Estornar</button>' : '') +
                  '</td></tr>';
              }).join('') + '</tbody></table></div>'
            : '<p class="pm-pd-muted">Sem movimentações ainda.</p>';
          $('pm-pd-historico').querySelectorAll('[data-estornar]').forEach(function (btn) {
            btn.addEventListener('click', function () {
              var motivo = window.prompt('Motivo do estorno da movimentação #' + btn.dataset.estornar + ':');
              if (!motivo) return;
              postJson(app.dataset.urlEstorno, { movimentacao_id: Number(btn.dataset.estornar), observacao: motivo })
                .then(function (d) { feedback('Estorno registrado.'); mostrarCliente(d.cliente); })
                .catch(function (e) { feedback(e.message, 'err'); });
            });
          });
        })
        .catch(function (e) { feedback(e.message, 'err'); });
    }

    function corpoAcao() {
      return {
        cliente_id: clienteAtual ? clienteAtual.cliente_id : 0,
        valor_centavos: parseCentavos($('pm-pd-valor').value),
        forma: $('pm-pd-forma').value,
        origem_tipo: $('pm-pd-origem-tipo').value,
        origem_id: Number($('pm-pd-origem-id').value) || null,
        observacao: $('pm-pd-obs-acao').value.trim(),
        uuid: 'tela-' + Date.now() + '-' + Math.random().toString(36).slice(2, 10)
      };
    }
    function acao(url, sucesso) {
      if (!clienteAtual) { feedback('Selecione um cliente primeiro.', 'warn'); return; }
      var corpo = corpoAcao();
      if (corpo.valor_centavos == null || corpo.valor_centavos === 0) {
        feedback('Informe o valor em R$ (ex.: 150,00).', 'warn'); return;
      }
      var enviar = function () {
        return postJson(url, corpo).then(function (d) {
          feedback(sucesso);
          $('pm-pd-valor').value = ''; $('pm-pd-obs-acao').value = '';
          if (d.cliente) mostrarCliente(d.cliente);
        });
      };
      enviar().catch(function (e) {
        if (e.code === 'CREDIARIO_CONFIRMAR' && window.confirm(e.message + '\n\nConfirmar mesmo assim?')) {
          corpo.confirmado = true;
          enviar().catch(function (e2) { feedback(e2.message, 'err'); });
        } else {
          feedback(e.message, 'err');
        }
      });
    }
    $('pm-pd-btn-uso').addEventListener('click', function () {
      acao(app.dataset.urlUso, 'Uso manual registrado (limite consumido).');
    });
    $('pm-pd-btn-pagamento').addEventListener('click', function () {
      acao(app.dataset.urlPagamento, 'Recebimento registrado (limite liberado).');
    });
    $('pm-pd-btn-ato').addEventListener('click', function () {
      acao(app.dataset.urlPagamentoNoAto, 'Pagamento no ato registrado no histórico (sem usar o limite).');
    });
    var btnAjuste = $('pm-pd-btn-ajuste');
    if (btnAjuste) btnAjuste.addEventListener('click', function () {
      acao(app.dataset.urlAjuste, 'Ajuste de saldo registrado.');
    });

    /* ============ Essenciais 2026-12-12 ============ */
    TIPOS.renegociacao = 'Renegociação';
    var baseAjaxPd = (app.dataset.urlEstado || '').replace(/\/ajax_[^/]*$/, '');
    function urlAjaxPd(nome) { return baseAjaxPd + '/ajax_' + nome; }
    var usuarioPd = {};
    function uuidPd() {
      return 'tela-' + Date.now() + '-' + Math.random().toString(36).slice(2, 10);
    }
    function baixarArquivoPd(arquivo) {
      var bin = atob(arquivo.conteudo_base64 || '');
      var bytes = new Uint8Array(bin.length);
      for (var i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
      var a = document.createElement('a');
      a.href = URL.createObjectURL(new Blob([bytes], { type: arquivo.mime || 'application/octet-stream' }));
      a.download = arquivo.nome || 'exportacao.csv';
      document.body.appendChild(a); a.click(); a.remove();
      setTimeout(function () { URL.revokeObjectURL(a.href); }, 4000);
    }
    // Vencimento por uso (data própria, além do prazo do cliente/padrão).
    var gridPd = document.querySelector('#pm-pd-cliente-card .pm-pd-grid');
    if (gridPd && !$('pm-pd-vencimento')) {
      var campoVenc = document.createElement('div');
      campoVenc.innerHTML = '<label for="pm-pd-vencimento">Vencimento do uso (opcional)</label>'
        + '<input id="pm-pd-vencimento" type="date" />';
      gridPd.appendChild(campoVenc);
    }
    var corpoAcaoOriginalPd = corpoAcao;
    corpoAcao = function () {
      var corpo = corpoAcaoOriginalPd();
      var venc = $('pm-pd-vencimento');
      if (venc && venc.value) corpo.vencimento = venc.value;
      return corpo;
    };
    // Ações do cliente selecionado.
    var acoesCliente = document.createElement('div');
    acoesCliente.className = 'pm-pd-actions';
    acoesCliente.innerHTML =
      '<button type="button" class="pm-pd-btn" data-acao2="extrato">Extrato/recibo (imprimir)</button>'
      + '<button type="button" class="pm-pd-btn" data-acao2="cobrar-cliente">Cobrar no WhatsApp</button>'
      + '<button type="button" class="pm-pd-btn" data-acao2="prazo-cliente">Prazo deste cliente</button>'
      + '<button type="button" class="pm-pd-btn" data-acao2="renegociar">Parcelar/renegociar dívida</button>'
      + '<button type="button" class="pm-pd-btn" data-acao2="estornar-origem">Estornar uso de venda/OS cancelada</button>';
    var historicoTitulo = null;
    document.querySelectorAll('#pm-pd-cliente-card h3').forEach(function (h) {
      if (h.textContent.trim() === 'Histórico') historicoTitulo = h;
    });
    if (historicoTitulo) historicoTitulo.parentNode.insertBefore(acoesCliente, historicoTitulo);
    // Fila de cobrança + divergências + exportar (abaixo da busca).
    var secFila = document.createElement('section');
    secFila.className = 'pm-pd-card';
    secFila.setAttribute('data-pm-tour', 'crd-lista');
    secFila.innerHTML = '<h3>Cobrança (vencidos e a vencer)</h3><div id="pm-pd-fila">'
      + '<p class="pm-pd-muted">Carregando…</p></div>'
      + '<h3>Divergências (uso de venda/OS cancelada)</h3><div id="pm-pd-divergencias">'
      + '<p class="pm-pd-muted">Carregando…</p></div>'
      + '<div class="pm-pd-actions" id="pm-pd-exportar" hidden>'
      + '<button type="button" class="pm-pd-btn" data-acao2="exportar" data-tipo="devedores" data-formato="csv">Devedores CSV</button>'
      + '<button type="button" class="pm-pd-btn" data-acao2="exportar" data-tipo="devedores" data-formato="xls">Devedores XLS</button>'
      + '<button type="button" class="pm-pd-btn" data-acao2="exportar" data-tipo="movimentacoes" data-formato="csv">Movimentações CSV</button>'
      + '<button type="button" class="pm-pd-btn" data-acao2="exportar" data-tipo="movimentacoes" data-formato="xls">Movimentações XLS</button>'
      + '</div>';
    var cardBusca = busca.closest ? busca.closest('section') : null;
    if (cardBusca && cardBusca.parentNode) {
      cardBusca.parentNode.insertBefore(secFila, cardBusca.nextSibling);
    } else {
      app.appendChild(secFila);
    }
    function carregarFilaPd() {
      getJson(urlAjaxPd('cobranca_fila') + '?dias=7').then(function (d) {
        var rows = d.fila || [];
        $('pm-pd-fila').innerHTML = rows.length
          ? '<div class="pm-pd-tabela-wrap"><table><thead><tr><th>Cliente</th><th class="num">Devendo</th>'
            + '<th class="num">Multa/juros</th><th class="num">Total atualizado</th><th>Vencimento</th>'
            + '<th>Última cobrança/promessa</th><th></th></tr></thead><tbody>'
            + rows.map(function (r) {
              return '<tr><td>' + ponto(r.termometro) + ' ' + esc(r.cliente_nome || ('#' + r.cliente_id))
                + (r.telefone ? '<br /><span class="pm-pd-muted">' + esc(r.telefone) + '</span>' : '') + '</td>'
                + '<td class="num">' + esc(brl(r.devendo_centavos)) + '</td>'
                + '<td class="num">' + esc(brl(r.acrescimo_centavos)) + '</td>'
                + '<td class="num">' + esc(brl(r.total_atualizado_centavos)) + '</td>'
                + '<td>' + esc(dataBr(r.vencimento_mais_antigo))
                + (r.dias_atraso > 0 ? '<br /><span class="pm-pd-muted">' + r.dias_atraso + ' dia(s) de atraso</span>' : '')
                + '</td>'
                + '<td>' + (r.ultima_cobranca_em ? esc(dataHoraBr(r.ultima_cobranca_em)) : '—')
                + (r.promessa_data ? '<br /><span class="pm-pd-muted">prometeu ' + esc(dataBr(r.promessa_data)) + '</span>' : '')
                + '</td>'
                + '<td><button type="button" class="pm-pd-btn" data-acao2="cobrar" data-id="' + r.cliente_id + '">Cobrar</button> '
                + '<button type="button" class="pm-pd-btn" data-acao2="abrir-cliente" data-id="' + r.cliente_id + '">Abrir</button></td></tr>';
            }).join('') + '</tbody></table></div>'
          : '<p class="pm-pd-muted">Ninguém vencido ou vencendo nos próximos 7 dias.</p>';
      }).catch(function (e) {
        $('pm-pd-fila').innerHTML = '<p class="pm-pd-muted">' + esc(e.message) + '</p>';
      });
      getJson(urlAjaxPd('divergencias')).then(function (d) {
        var rows = d.divergencias || [];
        $('pm-pd-divergencias').innerHTML = rows.length
          ? rows.map(function (r) {
            return '<div class="pm-pd-alert pm-pd-alert-warn">' + esc(r.cliente_nome || ('Cliente #' + r.cliente_id))
              + ': ' + esc(brl(r.valor_centavos)) + ' em ' + esc(String(r.origem_tipo || '').toUpperCase())
              + ' #' + esc(r.origem_id) + ' — ' + esc(r.problema || '')
              + ' <button type="button" class="pm-pd-btn" data-acao2="estornar-origem-div" data-tipo="'
              + esc(r.origem_tipo) + '" data-id="' + esc(r.origem_id) + '">Estornar uso</button></div>';
          }).join('')
          : '<p class="pm-pd-muted">Nenhuma divergência encontrada.</p>';
      }).catch(function (e) {
        $('pm-pd-divergencias').innerHTML = '<p class="pm-pd-muted">' + esc(e.message) + '</p>';
      });
    }
    function cobrarClientePd(clienteId) {
      var promessa = window.prompt('Promessa de pagamento (AAAA-MM-DD, opcional):', '');
      if (promessa === null) return;
      postJson(urlAjaxPd('cobranca_registrar'), {
        cliente_id: clienteId, uuid: uuidPd(), promessa_data: promessa || ''
      }).then(function (d) {
        feedback('Cobrança registrada' + (promessa ? ' com promessa para ' + dataBr(promessa) : '') + '.');
        if (d.whatsapp_link) window.open(d.whatsapp_link, '_blank', 'noopener');
        else if (d.mensagem) window.prompt('Sem telefone válido: copie a mensagem de cobrança:', d.mensagem);
        carregarFilaPd();
      }).catch(function (e) { feedback(e.message, 'err'); });
    }
    function estornarOrigemPd(tipo, id) {
      var motivo = window.prompt('Motivo do estorno do uso de ' + String(tipo).toUpperCase() + ' #' + id + ':');
      if (!motivo) return;
      postJson(urlAjaxPd('estornar_origem'), { origem_tipo: tipo, origem_id: id, motivo: motivo })
        .then(function (d) {
          feedback((d.avisos || []).join(' ') || 'Uso estornado.',
            (d.avisos || []).length ? 'warn' : 'ok');
          if (clienteAtual) selecionar(clienteAtual.cliente_id);
          carregarFilaPd();
        }).catch(function (e) { feedback(e.message, 'err'); });
    }
    document.addEventListener('click', function (ev) {
      var b = ev.target.closest ? ev.target.closest('button[data-acao2]') : null;
      if (!b) return;
      var acao2 = b.dataset.acao2;
      if (acao2 === 'cobrar') {
        cobrarClientePd(Number(b.dataset.id));
      } else if (acao2 === 'abrir-cliente') {
        selecionar(Number(b.dataset.id));
      } else if (acao2 === 'estornar-origem-div') {
        estornarOrigemPd(b.dataset.tipo, Number(b.dataset.id));
      } else if (acao2 === 'exportar') {
        var hoje = new Date();
        var inicioPadrao = new Date(hoje.getTime() - 29 * 86400000).toISOString().slice(0, 10);
        var inicio = window.prompt('Exportar de (AAAA-MM-DD):', inicioPadrao);
        if (!inicio) return;
        var fim = window.prompt('Até (AAAA-MM-DD):', hoje.toISOString().slice(0, 10));
        if (!fim) return;
        getJson(urlAjaxPd('exportar') + '?tipo=' + encodeURIComponent(b.dataset.tipo)
          + '&formato=' + encodeURIComponent(b.dataset.formato)
          + '&inicio=' + inicio + '&fim=' + fim)
          .then(function (d) { baixarArquivoPd(d.arquivo || {}); feedback('Arquivo exportado.'); })
          .catch(function (e) { feedback(e.message, 'err'); });
      } else if (!clienteAtual) {
        feedback('Selecione um cliente primeiro.', 'warn');
      } else if (acao2 === 'cobrar-cliente') {
        cobrarClientePd(clienteAtual.cliente_id);
      } else if (acao2 === 'extrato') {
        getJson(urlAjaxPd('extrato') + '?cliente_id=' + clienteAtual.cliente_id).then(function (d) {
          var r = d.recibo || {};
          var area = $('pm-pd-extrato-print');
          if (!area) {
            area = document.createElement('section');
            area.id = 'pm-pd-extrato-print';
            area.className = 'pm-pd-card';
            app.appendChild(area);
          }
          area.innerHTML = '<h3>Extrato do crediário — ' + esc(r.cliente_nome || '') + '</h3>'
            + '<p>Limite: ' + esc(brl(r.limite_centavos)) + ' · Devendo: ' + esc(brl(r.devendo_centavos))
            + ' · Disponível: ' + esc(brl(r.disponivel_centavos))
            + (r.vencido_centavos > 0 ? ' · Vencido: ' + esc(brl(r.vencido_centavos)) : '') + '</p>'
            + (r.pix_chave ? '<p>Pix para pagar: <strong>' + esc(r.pix_chave) + '</strong></p>' : '')
            + '<div class="pm-pd-tabela-wrap"><table><thead><tr><th>Data</th><th>Tipo</th>'
            + '<th class="num">Valor</th><th>Vencimento</th></tr></thead><tbody>'
            + (r.movimentacoes || []).map(function (m) {
              return '<tr><td>' + esc(dataHoraBr(m.created_at)) + '</td><td>'
                + esc(TIPOS[m.tipo] || m.tipo) + (m.descricao ? ' — ' + esc(m.descricao) : '')
                + '</td><td class="num">' + esc(brl(m.valor_centavos)) + '</td><td>'
                + esc(dataBr(m.vencimento)) + '</td></tr>';
            }).join('') + '</tbody></table></div>'
            + '<p class="pm-pd-muted">Emitido em ' + esc(dataHoraBr(r.emitido_em)) + '</p>';
          window.print();
        }).catch(function (e) { feedback(e.message, 'err'); });
      } else if (acao2 === 'prazo-cliente') {
        var atual = clienteAtual.prazo_dias == null ? '' : String(clienteAtual.prazo_dias);
        var dias = window.prompt('Prazo de vencimento deste cliente (dias; vazio = prazo padrão):', atual);
        if (dias === null) return;
        postJson(app.dataset.urlSalvarCliente, {
          cliente_id: clienteAtual.cliente_id,
          prazo_dias: dias.trim() === '' ? '' : Number(dias)
        }).then(function (d) {
          feedback('Prazo do cliente salvo; vale para os próximos usos sem data própria.');
          if (d.cliente) mostrarCliente(d.cliente);
        }).catch(function (e) { feedback(e.message, 'err'); });
      } else if (acao2 === 'renegociar') {
        var parcelas = window.prompt('Parcelar a dívida de ' + brl(clienteAtual.utilizado_centavos)
          + ' em quantas parcelas (1 a 24)?', '3');
        if (!parcelas) return;
        var primeiro = window.prompt('Primeiro vencimento (AAAA-MM-DD):',
          new Date(Date.now() + 30 * 86400000).toISOString().slice(0, 10));
        if (!primeiro) return;
        var intervalo = window.prompt('Intervalo entre parcelas (dias):', '30');
        if (!intervalo) return;
        var motivoR = window.prompt('Motivo da renegociação (opcional):', '') || '';
        postJson(urlAjaxPd('renegociar'), {
          cliente_id: clienteAtual.cliente_id, uuid: uuidPd(),
          parcelas: Number(parcelas), primeiro_vencimento: primeiro,
          intervalo_dias: Number(intervalo), motivo: motivoR
        }).then(function (d) {
          feedback('Dívida renegociada em ' + (d.parcelas || []).length + ' parcela(s).');
          if (d.cliente) mostrarCliente(d.cliente);
          carregarFilaPd();
        }).catch(function (e) { feedback(e.message, 'err'); });
      } else if (acao2 === 'estornar-origem') {
        var tipo = window.prompt('Origem cancelada: venda, os ou pedido?', 'venda');
        if (!tipo) return;
        var oid = window.prompt('Número da ' + tipo + ':');
        if (!oid) return;
        estornarOrigemPd(tipo.trim().toLowerCase(), Number(oid));
      }
    });
    getJson(urlEstado()).then(function (d) {
      usuarioPd = d.usuario || {};
      if (usuarioPd.pode_exportar) $('pm-pd-exportar').hidden = false;
      // Permissão por ação na tela (backend confere de novo).
      if (usuarioPd.pode_receber === false) {
        $('pm-pd-btn-pagamento').hidden = true;
        $('pm-pd-btn-ato').hidden = true;
      }
      if (usuarioPd.pode_cobrar === false) {
        document.querySelector('[data-acao2="cobrar-cliente"]').hidden = true;
      }
      if (usuarioPd.pode_limite === false) {
        ['prazo-cliente', 'renegociar', 'estornar-origem'].forEach(function (a) {
          var btn = document.querySelector('[data-acao2="' + a + '"]');
          if (btn) btn.hidden = true;
        });
      }
    }).catch(function () {});
    carregarFilaPd();
  }

  /* Relatórios: renderizador comum do Core (pm_relatorios_comum). */
})();

/* Lista enxuta (transversal): ultimos 10 registros resumidos; o resto
 * so aparece no "Mostrar mais" (+10 por toque). Detalhe continua ao
 * abrir o registro. Agrupa por pai (tbody/secao), respeita item
 * oculto por filtro/busca e reaplica quando a lista e redesenhada.
 * Sem style=/JS inline; impressao mostra tudo (CSS @media print). */
(function () {
  var LISTAS = [["#pm-pd-resultados", ".pm-pd-resultado"], ["#pm-pd-historico", "tbody tr"]];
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
