/* PAINEL Master — Módulo Crediário do Cliente v1.0.1
 * Integração às telas nativas da base (patches reversíveis do
 * manifesto, removidos ao desativar/desinstalar):
 *  - lista de clientes: ponto do termômetro + saldo devedor discreto
 *    ao lado do nome (limite/disponível no title) — nunca no botão de
 *    ícone das ações (o rótulo sr-only dele já gerou texto sobreposto);
 *  - ficha do cliente: ABA própria "Crediário do Cliente" ao lado de
 *    Dados/OS/Vendas (limite, utilizado, disponível, vencido,
 *    recebimento e histórico); a aba Dados nativa fica intacta;
 *  - formulário de venda/OS: ponto do termômetro ao selecionar o
 *    cliente no autocomplete nativo (observa o campo oculto
 *    clientes_id);
 *  - cabeçalho da venda/OS: ponto ao lado do cliente + opção de
 *    Crediário do Cliente (total/parcial) no modal Faturar nativo;
 *  - editar cliente: seção limite/termômetro só admin, salvando
 *    junto com o formulário nativo.
 * Termômetro é só o ponto colorido, sem texto/legenda, e nunca vai
 * para documento/comprovante do cliente. Dados só pelo Painel: este
 * JS chama os ajax_* do controller do módulo (que chama o Painel
 * server-side com a chave da instalação). Sem permissão
 * pmPagarDepois na base, nada é exibido e a tela nativa não muda.
 * Autor/Criador: Edgar Meireles · MIT.
 */
(function () {
  'use strict';
  if (window.__pmPagarDepoisClientesCarregado) return; window.__pmPagarDepoisClientesCarregado = true;
  var raiz = document.getElementById('pm-pd-clientes');
  if (!raiz) return;
  var modo = raiz.dataset.modo || '';
  var csrfName = raiz.dataset.csrfName || '';
  var csrfHash = raiz.dataset.csrfHash || '';
  var admin = raiz.dataset.admin === '1';
  var CORES = { verde: '#16a34a', amarelo: '#eab308', vermelho: '#dc2626' };
  var FORMAS = {
    dinheiro: 'Dinheiro', pix: 'Pix', cartao_credito: 'Cartão de crédito',
    cartao_debito: 'Cartão de débito', boleto: 'Boleto',
    transferencia: 'Transferência', outra: 'Outra'
  };
  var TIPOS = {
    uso: 'Uso do limite', pagamento: 'Recebimento',
    pagamento_no_ato: 'Pagamento no ato', ajuste: 'Ajuste', estorno: 'Estorno',
    credito_troca: 'Saldo de troca (crédito)', uso_saldo: 'Uso do saldo de troca'
  };

  function esc(v) {
    return String(v == null ? '' : v).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }
  function brl(centavos) {
    if (centavos == null) return '—';
    return (Number(centavos) / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
  }
  function parseCentavos(texto) {
    var t = String(texto || '').trim().replace(/[R$\s]/g, '');
    if (!t) return null;
    if (t.indexOf(',') >= 0) t = t.replace(/\./g, '').replace(',', '.');
    var n = Number(t);
    return isFinite(n) ? Math.round(n * 100) : null;
  }
  function dataHoraBr(v) {
    if (!v) return '—';
    var d = new Date(String(v).replace(' ', 'T'));
    return isNaN(d) ? String(v) : d.toLocaleString('pt-BR');
  }
  function pontoHtml(termometro, titulo) {
    var tom = CORES[termometro] ? termometro : 'verde';
    return '<span class="pm-pdc-ponto pm-pdc-ponto-' + tom + '" aria-hidden="true"' +
      (titulo ? ' title="' + esc(titulo) + '"' : '') + '></span>';
  }
  function tituloResumo(r) {
    return 'Crediário do Cliente — limite ' + brl(r.limite_centavos) +
      ' · devendo ' + brl(Math.max(0, r.utilizado_centavos || 0)) +
      ' · disponível ' + brl(r.disponivel_centavos) +
      (r.saldo_troca_centavos > 0 ? ' · saldo de troca ' + brl(r.saldo_troca_centavos) : '') +
      (r.vencido_centavos > 0 ? ' · vencido ' + brl(r.vencido_centavos) : '');
  }

  // CSRF regenera a cada POST: fila serial + parse seguro + 403 sem
  // JSON renova via ajax_estado e repete uma vez (padrão PDV v1.6.2;
  // era o "token inválido ... is not valid JSON" no recebimento
  // maior que o devido). Sem permissão segue silencioso (semPermissao).
  function urlEstado() {
    if (raiz.dataset.urlEstado) return raiz.dataset.urlEstado;
    var p = raiz.dataset.urlPagamento || '';
    return p ? p.replace(/ajax_pagamento.*$/, 'ajax_estado') : '';
  }
  function tratarResposta(r, url) {
    return r.text().then(function (texto) {
      var json = null;
      try { json = JSON.parse(texto); } catch (e) { /* não-JSON */ }
      if (!json) {
        var e = new Error(r.status === 403
          ? 'A base recusou a ação (HTTP 403): token vencido, sessão expirada ou sem permissão. Recarregue a tela.'
          : 'A base respondeu HTTP ' + r.status + ' sem JSON. Recarregue a tela.');
        e.code = r.status === 403 ? 'HTTP_403_SEM_JSON' : 'HTTP_SEM_JSON';
        e.semPermissao = r.status !== 403;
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
  // CSRF atual pelo cookie (mesmo padrao do lib/http.js da base):
  // o token regenera a cada POST, inclusive os nativos.
  function csrfDoCookie() {
    var metaNome = document.querySelector('meta[name="csrf-token-name"]');
    var metaCookie = document.querySelector('meta[name="csrf-cookie-name"]');
    if (!metaNome || !metaCookie) return null;
    var nome = metaCookie.getAttribute('content') || '';
    var partes = String(document.cookie || '').split(';');
    for (var i = 0; i < partes.length; i++) {
      var par = partes[i].trim().split('=');
      if (par[0] === nome) {
        return { campo: metaNome.getAttribute('content') || csrfName,
                 valor: decodeURIComponent(par.slice(1).join('=')) };
      }
    }
    return null;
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

  // ---------------- Lista de clientes ----------------
  function modoLista() {
    var links = {};
    document.querySelectorAll('a[href*="clientes/visualizar/"]').forEach(function (a) {
      var m = /clientes\/visualizar\/(\d+)/.exec(a.getAttribute('href') || '');
      if (!m) return;
      var id = m[1];
      // Só o link do nome. O botão de ícone (olho) das ações também
      // aponta para visualizar e tem rótulo só para leitor de tela
      // (textContent não vazio): anexar nele jogava "devendo R$ X"
      // sobre os ícones. Ícone = svg dentro do link: fora.
      if (!(a.textContent || '').trim()) return;
      if (a.querySelector('svg')) return;
      (links[id] = links[id] || []).push(a);
    });
    var ids = Object.keys(links);
    if (!ids.length) return;
    getJson(raiz.dataset.urlResumos + '?ids=' + ids.join(',')).then(function (data) {
      var resumos = data.resumos || {};
      ids.forEach(function (id) {
        var r = resumos[id];
        if (!r) return;
        links[id].forEach(function (a) {
          if (a.querySelector('.pm-pdc-ponto')) return;
          var extra = document.createElement('span');
          extra.className = 'pm-pdc-lista-extra';
          extra.innerHTML = pontoHtml(r.termometro, tituloResumo(r)) +
            (r.utilizado_centavos > 0
              ? '<span class="pm-pdc-saldo" title="' + esc(tituloResumo(r)) + '">devendo ' + esc(brl(r.utilizado_centavos)) + '</span>'
              : '');
          a.appendChild(extra);
        });
      });
    }).catch(function () { /* sem permissão/Painel fora: lista intacta */ });
  }

  // ---------------- Cabeçalho venda/OS ----------------
  function modoCabecalho() {
    var link = null, id = null;
    document.querySelectorAll('a[href*="clientes/visualizar/"]').forEach(function (a) {
      var m = /clientes\/visualizar\/(\d+)/.exec(a.getAttribute('href') || '');
      if (m && (a.textContent || '').trim() && !a.querySelector('svg') && !link) { link = a; id = m[1]; }
    });
    if (!link || !id) return;
    getJson(raiz.dataset.urlResumos + '?ids=' + id).then(function (data) {
      var r = (data.resumos || {})[id];
      if (!r || link.querySelector('.pm-pdc-ponto')) return;
      var extra = document.createElement('span');
      extra.className = 'pm-pdc-lista-extra';
      extra.innerHTML = pontoHtml(r.termometro, tituloResumo(r));
      link.appendChild(extra);
    }).catch(function () { /* idem */ });
  }

  // ---------------- Seletor venda/OS (autocomplete nativo) ----------------
  function modoSeletor() {
    var oculto = document.querySelector('input[name="clientes_id"]');
    if (!oculto) return;
    var caixa = oculto.closest('div') || oculto.parentNode;
    var visivel = caixa ? caixa.querySelector('input:not([type="hidden"])') : null;
    var selo = document.createElement('span');
    selo.className = 'pm-pdc-seletor-selo';
    selo.hidden = true;
    if (visivel && visivel.parentNode) {
      visivel.parentNode.appendChild(selo);
    } else if (caixa) {
      caixa.appendChild(selo);
    }
    var ultimoId = null;
    function atualizar() {
      var id = parseInt(oculto.value, 10) || 0;
      if (id === ultimoId) return;
      ultimoId = id;
      if (!id) { selo.hidden = true; selo.innerHTML = ''; return; }
      getJson(raiz.dataset.urlResumos + '?ids=' + id).then(function (data) {
        if (ultimoId !== id) return;
        var r = (data.resumos || {})[String(id)];
        if (!r) { selo.hidden = true; return; }
        selo.innerHTML = pontoHtml(r.termometro, tituloResumo(r)) +
          '<span class="pm-pdc-saldo" title="' + esc(tituloResumo(r)) + '">disponível ' +
          esc(brl(r.disponivel_centavos)) + '</span>';
        selo.hidden = false;
      }).catch(function () { selo.hidden = true; });
    }
    oculto.addEventListener('change', atualizar);
    oculto.addEventListener('input', atualizar);
    if (window.MutationObserver) {
      new MutationObserver(atualizar).observe(oculto, { attributes: true, attributeFilter: ['value'] });
    }
    // Autocomplete nativo grava .value sem evento em alguns fluxos.
    setInterval(atualizar, 700);
    atualizar();
  }

  // ---------------- Ficha do cliente ----------------
  function modoFicha() {
    var clienteId = parseInt(raiz.dataset.clienteId, 10) || 0;
    if (!clienteId) return;
    var painel = document.createElement('section');
    painel.className = 'pm-pdc-painel';
    painel.setAttribute('aria-label', 'Crediário do Cliente');
    painel.hidden = true;
    painel.innerHTML =
      '<div class="pm-pdc-cab"><h2>Crediário do Cliente</h2><span class="pm-pdc-cab-ponto"></span>' +
      '<a class="pm-pdc-link" href="' + esc(raiz.dataset.urlModulo) + '">Abrir módulo</a></div>' +
      '<div class="pm-pdc-feedback" hidden></div>' +
      '<div class="pm-pdc-kpis">' +
      '<div class="pm-pdc-kpi"><span>Limite</span><strong data-kpi="limite">—</strong><small data-kpi="limite-origem"></small></div>' +
      '<div class="pm-pdc-kpi"><span>Devendo</span><strong data-kpi="utilizado">—</strong><small data-kpi="vencido"></small></div>' +
      '<div class="pm-pdc-kpi"><span>Disponível</span><strong data-kpi="disponivel">—</strong></div>' +
      '<div class="pm-pdc-kpi"><span>Saldo de troca</span><strong data-kpi="saldo-troca">—</strong></div>' +
      '</div>' +
      (admin
        ? '<p><a class="pm-pdc-link" href="' + esc(raiz.dataset.urlEditar || '#') + '">Editar limite/termômetro</a></p>'
        : '') +
      '<form class="pm-pdc-form" data-form="pagamento">' +
      '<label>Recebimento (R$)<input name="valor" inputmode="decimal" placeholder="0,00"></label>' +
      '<label>Forma<select name="forma">' +
      Object.keys(FORMAS).map(function (f) {
        return '<option value="' + f + '">' + esc(FORMAS[f]) + '</option>';
      }).join('') +
      '</select></label>' +
      '<button type="submit" class="pm-pdc-btn pm-pdc-btn-primary">Registrar recebimento</button></form>' +
      '<button type="button" class="pm-pdc-btn" data-acao="historico">Histórico de movimentações</button>' +
      '<div class="pm-pdc-historico" hidden></div>' +
      '<p class="pm-pdc-rodape">Integração extra via Painel Master · Crediário do Cliente v1.0.1 · ' +
      '© ' + new Date().getFullYear() + ' Edgar Meireles · ' +
      '<a href="https://github.com/ICCodeLib/-Map-OS---Painel-Extra" target="_blank" rel="noopener">GitHub</a></p>';

    // Aba própria ao lado de Dados/OS/Vendas: o painel NÃO entra na
    // aba Dados (os dados nativos do cliente ficam intactos) e só
    // aparece ao abrir a aba Crediário do Cliente.
    var pai = raiz.parentNode;
    var abasNativas = [];
    pai.querySelectorAll('a[href*="clientes/visualizar/"]').forEach(function (a) {
      var texto = (a.textContent || '').replace(/\s+/g, ' ').trim();
      if (/^(Dados|OS|Ordens de serviço|Vendas)(\s*\d+)?$/.test(texto) && !a.querySelector('.pm-pdc-ponto')) {
        abasNativas.push(a);
      }
    });
    var barraAbas = abasNativas.length
      ? (abasNativas[0].closest('nav') || abasNativas[0].parentNode) : null;
    var abaCrediario = null;
    var conteudoNativo = [];
    var crediarioAtivo = false;
    if (barraAbas) {
      pai.insertBefore(painel, barraAbas.nextSibling);
      Array.prototype.forEach.call(pai.children, function (el) {
        if (el !== barraAbas && el !== painel && el !== raiz &&
            el.tagName !== 'SCRIPT' && el.tagName !== 'LINK' &&
            !(barraAbas.compareDocumentPosition(el) & Node.DOCUMENT_POSITION_PRECEDING)) {
          conteudoNativo.push(el);
        }
      });
      abaCrediario = document.createElement('a');
      abaCrediario.href = '#pm-crediario';
      abaCrediario.textContent = 'Crediário do Cliente';
      abaCrediario.className = (abasNativas[abasNativas.length - 1].className || '') + ' pm-pdc-aba';
      abaCrediario.setAttribute('aria-selected', 'false');
      (abasNativas[abasNativas.length - 1].parentNode || barraAbas).appendChild(abaCrediario);
      abaCrediario.addEventListener('click', function (ev) {
        ev.preventDefault();
        ativarCrediario();
      });
    } else {
      // Sem barra de abas reconhecida: painel no fim da ficha, nunca
      // acima dos dados nativos.
      pai.appendChild(painel);
      painel.hidden = false;
    }
    function ativarCrediario() {
      crediarioAtivo = true;
      conteudoNativo.forEach(function (el) {
        if (el.dataset.pmPdcDisplay === undefined) el.dataset.pmPdcDisplay = el.style.display || '';
        el.style.display = 'none';
      });
      painel.hidden = false;
      if (abaCrediario) {
        abaCrediario.classList.add('pm-pdc-aba-ativa');
        abaCrediario.setAttribute('aria-selected', 'true');
      }
      abasNativas.forEach(function (a) {
        if (a.getAttribute('aria-current')) {
          a.removeAttribute('aria-current');
          var inativa = abasNativas.filter(function (o) { return o !== a; })[0];
          if (inativa) a.className = inativa.className;
        }
      });
      if (window.history && history.replaceState) {
        history.replaceState(null, '', '#pm-crediario');
      }
    }

    var feedbackEl = painel.querySelector('.pm-pdc-feedback');
    function feedback(msg, tipo) {
    // Erro não deixa "Carregando…" para sempre (1.0.1).
    if (msg && tipo === 'err') {
      document.querySelectorAll('*').forEach(function (el) {
        if (!el.children.length && /^Carregando/.test(el.textContent.trim())) el.textContent = msg;
      });
    }
      feedbackEl.className = 'pm-pdc-feedback pm-pdc-feedback-' + (tipo || 'ok');
      feedbackEl.textContent = msg || '';
      feedbackEl.hidden = !msg;
    }
    var resumoAtual = null;
    function pintar(r) {
      resumoAtual = r;
      painel.querySelector('.pm-pdc-cab-ponto').innerHTML = pontoHtml(r.termometro, tituloResumo(r));
      painel.querySelector('[data-kpi="limite"]').textContent = brl(r.limite_centavos);
      painel.querySelector('[data-kpi="limite-origem"]').textContent =
        r.limite_origem === 'cliente' ? 'limite próprio' : 'limite padrão';
      painel.querySelector('[data-kpi="utilizado"]').textContent = brl(Math.max(0, r.utilizado_centavos || 0));
      painel.querySelector('[data-kpi="vencido"]').textContent =
        r.vencido_centavos > 0 ? 'vencido ' + brl(r.vencido_centavos) : '';
      painel.querySelector('[data-kpi="disponivel"]').textContent = brl(r.disponivel_centavos);
      var kpiTroca = painel.querySelector('[data-kpi="saldo-troca"]');
      if (kpiTroca) kpiTroca.textContent = brl(r.saldo_troca_centavos || 0);
    }
    function carregar() {
      return getJson(raiz.dataset.urlCliente + '?cliente_id=' + clienteId)
        .then(function (data) { pintar(data.cliente || {}); });
    }
    carregar().then(function () {
      if (location.hash === '#pm-crediario' && abaCrediario) ativarCrediario();
    }).catch(function (e) {
      if (e && e.semPermissao) {
        painel.remove();
        if (abaCrediario) abaCrediario.remove();
        return;
      }
      feedback('Crediário do Cliente indisponível: ' + (e.message || 'erro de comunicação com o Painel.'), 'erro');
      if (location.hash === '#pm-crediario' && abaCrediario) ativarCrediario();
    });


    var formPag = painel.querySelector('[data-form="pagamento"]');
    formPag.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var valor = parseCentavos(formPag.valor.value);
      if (!valor || valor <= 0) { feedback('Informe o valor do recebimento.', 'erro'); return; }
      function enviar(confirmado) {
        return postJson(raiz.dataset.urlPagamento, {
          cliente_id: clienteId, valor_centavos: valor,
          forma: formPag.forma.value, origem_tipo: 'manual', confirmado: !!confirmado
        });
      }
      enviar(false).then(function (data) {
        pintar(data.cliente || {});
        formPag.valor.value = '';
        feedback('Recebimento registrado.', 'ok');
        carregarHistorico(true);
      }).catch(function (e) {
        if (e.code === 'CREDIARIO_CONFIRMAR' && window.confirm(e.message)) {
          enviar(true).then(function (data) {
            pintar(data.cliente || {});
            formPag.valor.value = '';
            feedback('Recebimento registrado.', 'ok');
            carregarHistorico(true);
          }).catch(function (e2) { feedback(e2.message || 'Falha no recebimento.', 'erro'); });
        } else {
          feedback(e.message || 'Falha no recebimento.', 'erro');
        }
      });
    });

    var historicoEl = painel.querySelector('.pm-pdc-historico');
    function carregarHistorico(manterAberto) {
      if (historicoEl.hidden && !manterAberto) return;
      getJson(raiz.dataset.urlMovimentacoes + '?cliente_id=' + clienteId + '&limite=50')
        .then(function (data) {
          var movs = data.movimentacoes || [];
          historicoEl.innerHTML = movs.length
            ? '<ul class="pm-pdc-movs">' + movs.map(function (m) {
                return '<li><span>' + esc(TIPOS[m.tipo] || m.tipo) + ' · ' +
                  esc(m.descricao || '') +
                  (m.forma ? ' · ' + esc(FORMAS[m.forma] || m.forma) : '') +
                  '<small>' + esc(dataHoraBr(m.created_at)) +
                  (m.usuario_nome ? ' · ' + esc(m.usuario_nome) : '') + '</small></span>' +
                  '<strong>' + esc(brl(m.valor_centavos)) + '</strong></li>';
              }).join('') + '</ul>'
            : '<p class="pm-pdc-muted">Nenhuma movimentação ainda.</p>';
          historicoEl.hidden = false;
        })
        .catch(function (e) { feedback(e.message || 'Falha ao carregar histórico.', 'erro'); });
    }
    painel.querySelector('[data-acao="historico"]').addEventListener('click', function () {
      if (!historicoEl.hidden) { historicoEl.hidden = true; return; }
      historicoEl.hidden = false;
      carregarHistorico(true);
    });
  }

  // ---------------- Editar cliente (formulário nativo, só admin) ----------------
  function modoEditarCliente() {
    var clienteId = parseInt(raiz.dataset.clienteId, 10) || 0;
    // Cadastro novo (sem id) e não-admin: nada aparece.
    if (!clienteId || !admin) return;
    // Formulário do cliente = o que tem o campo nomeCliente (não o
    // primeiro POST da página, que pode ser busca/logout do layout).
    var campoNome = document.querySelector('input[name="nomeCliente"]');
    var form = campoNome ? campoNome.closest('form') : null;
    if (!form) return;
    // A seção entra de imediato (admin editando): se o Painel demorar
    // ou falhar, ela continua visível com o aviso, em vez de sumir.
    var secao = document.createElement('section');
    secao.className = 'pm-pdc-painel pm-pdc-editar';
    secao.setAttribute('aria-label', 'Crediário do Cliente');
    secao.innerHTML =
      '<div class="pm-pdc-cab"><h2>Crediário do Cliente</h2>' +
      '<span class="pm-pdc-cab-ponto"></span></div>' +
      '<div class="pm-pdc-feedback" hidden></div>' +
      '<p class="pm-pdc-muted" data-pm-resumo>Carregando limite e saldo do cliente…</p>' +
      '<div class="pm-pdc-form">' +
      '<label>Limite próprio (R$)<input name="pm_pd_limite" inputmode="decimal" placeholder="vazio = limite padrão"></label>' +
      '<label>Termômetro<select name="pm_pd_termometro">' +
      '<option value="verde">Verde</option><option value="amarelo">Amarelo</option>' +
      '<option value="vermelho">Vermelho</option></select></label></div>' +
      '<p class="pm-pdc-rodape">Integração extra via Painel Master · Crediário do Cliente v1.0.1 · ' +
      '© ' + new Date().getFullYear() + ' Edgar Meireles · ' +
      '<a href="https://github.com/ICCodeLib/-Map-OS---Painel-Extra" target="_blank" rel="noopener">GitHub</a></p>';
    var limiteEl = secao.querySelector('[name="pm_pd_limite"]');
    var termoEl = secao.querySelector('[name="pm_pd_termometro"]');
    var feedbackEl = secao.querySelector('.pm-pdc-feedback');
    var resumoEl = secao.querySelector('[data-pm-resumo]');
    function erro(msg) {
      feedbackEl.className = 'pm-pdc-feedback pm-pdc-feedback-erro';
      feedbackEl.textContent = msg;
      feedbackEl.hidden = false;
    }
    // Entra no formulário nativo, antes dos botões Cancelar/Salvar.
    form.insertBefore(secao, form.lastElementChild);
    var inicial = null;
    getJson(raiz.dataset.urlCliente + '?cliente_id=' + clienteId).then(function (data) {
      var r = data.cliente || {};
      secao.querySelector('.pm-pdc-cab-ponto').innerHTML = pontoHtml(r.termometro, tituloResumo(r));
      resumoEl.textContent = 'Limite ' + brl(r.limite_centavos) +
        (r.limite_origem === 'cliente' ? ' (próprio)' : ' (padrão)') +
        ' · devendo ' + brl(Math.max(0, r.utilizado_centavos || 0)) +
        ' · disponível ' + brl(r.disponivel_centavos) +
        (r.saldo_troca_centavos > 0 ? ' · saldo de troca ' + brl(r.saldo_troca_centavos) : '') +
        (r.vencido_centavos > 0 ? ' · vencido ' + brl(r.vencido_centavos) : '') +
        '.';
      // Não sobrescreve o que o admin já digitou enquanto carregava.
      if (!limiteEl.value) {
        limiteEl.value = r.limite_proprio_centavos == null
          ? '' : (r.limite_proprio_centavos / 100).toFixed(2).replace('.', ',');
      }
      termoEl.value = r.termometro || 'verde';
      inicial = limiteEl.value.trim() + '|' + termoEl.value;
    }).catch(function (e) {
      if (e && e.semPermissao) { secao.remove(); return; }
      resumoEl.textContent = 'Não foi possível carregar o crediário agora.';
      erro('Crediário indisponível: ' + (e.message || 'erro de comunicação com o Painel.'));
      inicial = '|verde';
    });
    var liberado = false;
    form.addEventListener('submit', function (ev) {
      if (liberado) return;
      var atual = limiteEl.value.trim() + '|' + termoEl.value;
      if (inicial !== null && atual === inicial) return;
      if (!form.checkValidity()) return;
      var texto = limiteEl.value.trim();
      var limite = texto === '' ? null : parseCentavos(texto);
      ev.preventDefault();
      ev.stopPropagation();
      if (texto !== '' && (limite == null || limite < 0)) {
        erro('Limite inválido: valor em R$ ou vazio.');
        limiteEl.focus();
        return;
      }
      postJson(raiz.dataset.urlSalvar, {
        cliente_id: clienteId, limite_centavos: limite, termometro: termoEl.value
      }).then(function () {
        liberado = true;
        if (form.requestSubmit) form.requestSubmit(); else form.submit();
      }).catch(function (e) {
        erro('Crediário não salvo (cliente também não foi salvo): ' +
          (e.message || 'falha de comunicação com o Painel.'));
        secao.scrollIntoView({ block: 'nearest' });
      });
    }, true);
  }

  // ---------------- Faturar venda/OS com Crediário do Cliente ----------------
  // Ponto exato do fluxo nativo (MapOS v6): botão Faturar no cabeçalho
  // abre o modal #faturar-venda/#faturar-os; os campos têm
  // form="form-faturar" e o submit é AJAX (data-os-acao="faturar",
  // POST vendas/faturar|os/faturar). A forma nativa é lista fixa
  // (OS_FORMAS_PAGAMENTO: Dinheiro, Pix, Cartão de Crédito/Débito,
  // Boleto, Depósito, Cheque) validada no servidor — "Crediário" não
  // é forma aceita. Por isso: bloco próprio no modal + interceptação
  // do submit (capture, antes do motor nativo) só quando há permissão
  // do módulo: pré-valida o limite pelo Painel, fatura pelo endpoint
  // nativo (uso total = lançamento Boleto a receber, como o fiado do
  // PDV; parcial = forma escolhida p/ o restante) e registra uso
  // idempotente (uuid nativo-uso-<tipo>-<id>) e/ou pagamento no ato
  // do restante recebido (nativo-ato-<tipo>-<id>). Se o registro
  // falhar após faturar, o modal fica aberto e "Faturar" de novo
  // tenta só o registro (nunca fatura duas vezes). Sem permissão,
  // nada é injetado nem interceptado.
  var FORMA_NATIVA = {
    'Dinheiro': 'dinheiro', 'Pix': 'pix', 'Cartão de Crédito': 'cartao_credito',
    'Cartão de Débito': 'cartao_debito', 'Boleto': 'boleto',
    'Depósito': 'transferencia', 'Cheque': 'outra'
  };
  function modoFaturar() {
    var form = document.getElementById('form-faturar');
    var formaEl = document.getElementById('fatura-forma');
    var clienteId = parseInt(raiz.dataset.clienteId, 10) || 0;
    var origemTipo = raiz.dataset.origemTipo || '';
    var origemId = parseInt(raiz.dataset.origemId, 10) || 0;
    var total = parseInt(raiz.dataset.totalCentavos, 10) || 0;
    if (!form || !formaEl || !clienteId || !origemId || total <= 0) return;
    if (!raiz.dataset.urlUso || !raiz.dataset.urlAto) return;
    getJson(raiz.dataset.urlCliente + '?cliente_id=' + clienteId).then(function (data) {
      var r = data.cliente || {};
      var config = data.config || {};
      var disponivel = Number(r.disponivel_centavos || 0);
      // Uma linha discreta, sem caixa (v1.0.8, captura do Edgar: o
      // bloco anterior ocupava caixa grande e o modal pedia rolagem):
      // checkbox + disponível na mesma linha e o valor aparece
      // inline, na própria linha, só ao marcar — nada de campo
      // abaixo aumentando o modal. Limite total/devendo/vencido e
      // textos longos ficam na ficha/página do módulo.
      // Sem disponível: linha apagada; desabilitada com motivo curto
      // quando a configuração não deixa estourar o limite (se deixa,
      // com confirmação/admin, continua marcável).
      var semDisponivel = disponivel <= 0;
      var podeEstourar = !!config.permitir_estourar_confirmacao &&
        (!config.exigir_admin_acima_limite || admin);
      var bloqueado = semDisponivel && !podeEstourar;
      var motivo = Number(r.limite_centavos || 0) <= 0 ? 'sem limite' : 'limite usado';
      var bloco = document.createElement('div');
      bloco.className = 'pm-pdc-faturar' + (semDisponivel ? ' pm-pdc-faturar-sem' : '');
      bloco.innerHTML =
        '<div class="pm-pdc-faturar-linha">' +
        '<label class="pm-pdc-faturar-check"><input type="checkbox" data-pm-uso' +
        (bloqueado ? ' disabled' : '') + '> ' +
        '<span>Usar <strong>Crediário do Cliente</strong> ' +
        pontoHtml(r.termometro, 'Disponível ' + brl(disponivel)) + '</span></label>' +
        '<span class="pm-pdc-faturar-disp">disp. <strong>' +
        esc(brl(disponivel)) + '</strong>' +
        (bloqueado ? ' · ' + motivo : '') + '</span>' +
        '<label class="pm-pdc-faturar-valor" data-pm-campos hidden>' +
        '<span aria-hidden="true">R$</span>' +
        '<input data-pm-valor inputmode="decimal" aria-label="Valor no crediário em reais"></label>' +
        '</div>' +
        '<div class="pm-pdc-feedback" data-pm-feedback hidden></div>';
      var campoForma = formaEl.closest('div') || formaEl;
      campoForma.parentNode.insertBefore(bloco, campoForma);
      var usarEl = bloco.querySelector('[data-pm-uso]');
      var camposEl = bloco.querySelector('[data-pm-campos]');
      var valorEl = bloco.querySelector('[data-pm-valor]');
      var feedbackEl = bloco.querySelector('[data-pm-feedback]');
      var recebidoEl = document.getElementById('fatura-recebido');
      var vencimentoEl = document.getElementById('fatura-vencimento');
      var sugestao = disponivel > 0 ? Math.min(total, disponivel) : total;
      valorEl.value = (sugestao / 100).toFixed(2).replace('.', ',');
      function feedback(msg, tipo) {
        feedbackEl.className = 'pm-pdc-feedback pm-pdc-feedback-' + (tipo || 'erro');
        feedbackEl.textContent = msg || '';
        feedbackEl.hidden = !msg;
      }
      function valorUso() { return usarEl.checked ? parseCentavos(valorEl.value) : 0; }
      function pintarCampos() { camposEl.hidden = !usarEl.checked; }
      usarEl.addEventListener('change', function () {
        if (usarEl.checked && valorUso() >= total) {
          if (recebidoEl) { recebidoEl.checked = false; recebidoEl.dispatchEvent(new Event('change', { bubbles: true })); }
          if (vencimentoEl && config.prazo_padrao_dias != null) {
            var d = new Date(); d.setDate(d.getDate() + Number(config.prazo_padrao_dias || 0));
            vencimentoEl.value = d.toISOString().slice(0, 10);
          }
        }
        pintarCampos();
        if (usarEl.checked) valorEl.focus();
      });
      pintarCampos();

      var faturado = false, redirecionar = '', enviando = false, confirmado = false;
      function registrar(uso, ato, formaAto, obsAto) {
        var fila = [];
        if (uso > 0) fila.push(function () { return postJson(raiz.dataset.urlUso, {
          cliente_id: clienteId, valor_centavos: uso, origem_tipo: origemTipo,
          origem_id: origemId, confirmado: confirmado,
          uuid: 'nativo-uso-' + origemTipo + '-' + origemId,
          observacao: 'Faturamento nativo da base'
        }).catch(function (e) {
          if (e.code === 'CREDIARIO_CONFIRMAR' && window.confirm(e.message)) {
            confirmado = true;
            return postJson(raiz.dataset.urlUso, {
              cliente_id: clienteId, valor_centavos: uso, origem_tipo: origemTipo,
              origem_id: origemId, confirmado: true,
              uuid: 'nativo-uso-' + origemTipo + '-' + origemId,
              observacao: 'Faturamento nativo da base'
            });
          }
          throw e;
        }); });
        if (ato > 0) fila.push(function () { return postJson(raiz.dataset.urlAto, {
          cliente_id: clienteId, valor_centavos: ato, forma: formaAto,
          origem_tipo: origemTipo, origem_id: origemId,
          uuid: 'nativo-ato-' + origemTipo + '-' + origemId, observacao: obsAto || ''
        }); });
        return fila.reduce(function (p, fn) { return p.then(fn); }, Promise.resolve());
      }
      document.addEventListener('submit', function (ev) {
        if (ev.target !== form || enviando) { if (ev.target === form) { ev.preventDefault(); ev.stopPropagation(); } return; }
        ev.preventDefault();
        ev.stopPropagation();
        feedback('');
        var uso = valorUso();
        if (usarEl.checked && (uso == null || uso <= 0 || uso > total)) {
          feedback('Valor do crediário inválido: informe entre R$ 0,01 e ' + brl(total) + '.');
          valorEl.focus();
          return;
        }
        uso = uso || 0;
        var recebido = !!(recebidoEl && recebidoEl.checked);
        var restante = total - uso;
        var ato = restante > 0 && recebido ? restante : 0;
        var formaNativa = formaEl.value || '';
        if (restante > 0 && !formaNativa) {
          feedback('Escolha a forma de pagamento do restante (' + brl(restante) + ').');
          formaEl.focus();
          return;
        }
        var btn = document.querySelector('[type="submit"][form="form-faturar"]');
        function ocupado(sim) {
          enviando = sim;
          if (btn) btn.disabled = sim;
        }
        function concluir() {
          ocupado(false);
          if (redirecionar) window.location.assign(redirecionar);
          else window.location.reload();
        }
        function registrarEConcluir() {
          return registrar(uso, ato, FORMA_NATIVA[formaNativa] || 'outra',
            formaNativa === 'Cheque' ? 'Cheque' : '')
            .then(concluir)
            .catch(function (e) {
              ocupado(false);
              feedback('Faturado, mas o crediário falhou: ' +
                (e.message || 'erro de comunicação.') +
                ' Clique em Faturar de novo (não fatura duas vezes).', 'erro');
            });
        }
        if (faturado) { ocupado(true); registrarEConcluir(); return; }
        ocupado(true);
        // Pré-validação fresca do limite antes de faturar na base.
        var pre = uso > 0
          ? getJson(raiz.dataset.urlCliente + '?cliente_id=' + clienteId).then(function (d2) {
              var r2 = d2.cliente || {}, c2 = d2.config || {};
              if (uso <= Number(r2.disponivel_centavos || 0)) return;
              if (c2.exigir_admin_acima_limite && !admin) {
                throw new Error('Crediário de ' + brl(uso) + ' acima do disponível do cliente (' +
                  brl(r2.disponivel_centavos) + '). Acima do limite exige administrador.');
              }
              if (!c2.permitir_estourar_confirmacao) {
                throw new Error('Crediário de ' + brl(uso) + ' acima do disponível do cliente (' +
                  brl(r2.disponivel_centavos) + ') e a configuração não permite estourar o limite.');
              }
              if (!window.confirm('Crediário de ' + brl(uso) + ' acima do disponível do cliente (' +
                brl(r2.disponivel_centavos) + '). Confirmar para estourar o limite?')) {
                throw new Error('Faturamento cancelado: crediário acima do limite não confirmado.');
              }
              confirmado = true;
            })
          : Promise.resolve();
        pre.then(function () {
          var dados = new FormData(form);
          dados.set('aba', 'resumo');
          if (uso >= total && uso > 0) {
            // Total no crediário: forma nativa aceita = Boleto a receber.
            dados.set('formaPgto', 'Boleto');
            dados.delete('recebido'); dados.delete('recebimento');
          }
          var csrf = csrfDoCookie();
          if (csrf) dados.set(csrf.campo, csrf.valor);
          return fetch(form.action, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: dados
          }).then(function (resp) {
            return resp.json().catch(function () { return {}; }).then(function (json) {
              if (!resp.ok || json.result === false) {
                var erros = json.erros || {};
                var msgs = Object.keys(erros).map(function (k) { return erros[k]; });
                throw new Error(msgs.join(' ') || json.message ||
                  'A base recusou o faturamento (HTTP ' + resp.status + ').');
              }
              redirecionar = json.redirecionar || '';
            });
          });
        }).then(function () {
          faturado = true;
          return registrarEConcluir();
        }).catch(function (e) {
          ocupado(false);
          feedback(e.message || 'Não foi possível faturar. Tente de novo.');
        });
      }, true);
    }).catch(function () { /* sem permissão/Painel fora: modal nativo intacto */ });
  }

  if (modo === 'lista') modoLista();
  else if (modo === 'ficha') modoFicha();
  else if (modo === 'seletor') modoSeletor();
  else if (modo === 'cabecalho') { modoCabecalho(); modoFaturar(); }
  else if (modo === 'editar-cliente') modoEditarCliente();
})();
