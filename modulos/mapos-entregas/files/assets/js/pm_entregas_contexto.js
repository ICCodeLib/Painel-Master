'use strict';
/* Entregas e Delivery v1.0.2 — botão só-ícone (moto) na OS, na venda
 * e no pedido/troca: gera entrega/retirada em poucos cliques já com
 * cliente, endereço, itens e valor a receber (pré-preenchido pelo
 * Painel, entregas/origem). Botões originais intactos, sem bloco em
 * lista. Patch no manifesto do Entregas; Pedidos não é editado. */
(function () {
  if (window.__pmEntregasContextoCarregado) return;
  window.__pmEntregasContextoCarregado = true;
  var ctx = document.getElementById('pm-entregas-contexto');
  if (!ctx) return;
  var csrfName = ctx.dataset.csrfName || '';
  var csrfHash = ctx.dataset.csrfHash || '';
  var MOTO = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor"'
    + ' stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
    + '<circle cx="5.5" cy="17.5" r="3.5"/><circle cx="18.5" cy="17.5" r="3.5"/>'
    + '<path d="M5.5 17.5 9 10h4l2.5 4.5"/><path d="M13 10l2-4h3"/><path d="M9 17.5h6"/></svg>';

  function esc(v) {
    return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function moeda(v) {
    return 'R$ ' + Number(v || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }
  function num(v) { var n = parseFloat(String(v == null ? '' : v).replace(',', '.')); return isNaN(n) ? 0 : n; }
  function parseSeguro(t) { try { return JSON.parse(t); } catch (e) { return null; } }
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
        if (json && json.csrf_hash) csrfHash = json.csrf_hash;
        if (!json) {
          if (r.status === 403 && metodo === 'POST' && !repetiu) {
            return fetch(ctx.dataset.urlEstado, { credentials: 'same-origin' })
              .then(function (r2) { return r2.text(); })
              .then(function (t2) {
                var j2 = parseSeguro(t2);
                if (j2 && j2.csrf_hash) csrfHash = j2.csrf_hash;
                return requisicao(url, metodo, payload, true);
              });
          }
          throw new Error('Sem resposta do servidor (HTTP ' + r.status + '). Recarregue e tente de novo.');
        }
        if (!json.ok) throw new Error(json.error || 'Falha na operação. Tente de novo.');
        return json.data || {};
      });
    });
  }
  var modalSujo = false;
  var modalEsc = null;
  function fecharModal() {
    var raiz = document.getElementById('pm-ent-ctx-modal-raiz');
    if (raiz) raiz.innerHTML = '';
    modalSujo = false;
    if (modalEsc) { document.removeEventListener('keydown', modalEsc); modalEsc = null; }
  }
  function fecharModalUsuario() {
    if (modalSujo && !window.confirm('Fechar sem salvar? O que você preencheu aqui será perdido.')) return;
    fecharModal();
  }
  function cabecalho(titulo) {
    return '<div class="pm-ent-ctx-cabecalho"><h3>' + titulo + '</h3>'
      + '<button type="button" class="pm-ent-ctx-x" data-acao="fechar" aria-label="Fechar" title="Fechar">&times;</button></div>';
  }
  function ligarFechar(raiz) {
    raiz.querySelectorAll('[data-acao="fechar"]').forEach(function (btn) {
      btn.addEventListener('click', fecharModalUsuario);
    });
  }
  function abrirModal(tipo, id) {
    var raiz = document.getElementById('pm-ent-ctx-modal-raiz');
    if (!raiz) {
      raiz = document.createElement('div');
      raiz.id = 'pm-ent-ctx-modal-raiz';
      document.body.appendChild(raiz);
    }
    fecharModal();
    raiz.innerHTML = '<div class="pm-ent-ctx-overlay"><div class="pm-ent-ctx-modal" role="dialog" aria-modal="true" aria-label="Nova entrega">'
      + cabecalho('Nova entrega') + '<p class="pm-ent-ctx-muted">Carregando dados da origem…</p></div></div>';
    ligarFechar(raiz);
    raiz.querySelector('.pm-ent-ctx-overlay').addEventListener('click', function (ev) {
      if (ev.target === ev.currentTarget) fecharModalUsuario();
    });
    raiz.querySelector('.pm-ent-ctx-modal').addEventListener('input', function () { modalSujo = true; });
    raiz.querySelector('.pm-ent-ctx-modal').addEventListener('change', function () { modalSujo = true; });
    modalEsc = function (ev) { if (ev.key === 'Escape') fecharModalUsuario(); };
    document.addEventListener('keydown', modalEsc);
    var url = ctx.dataset.urlOrigem + '?tipo=' + encodeURIComponent(tipo) + '&id=' + encodeURIComponent(id);
    Promise.all([
      requisicao(url, 'GET', null, false),
      requisicao(ctx.dataset.urlEntregadores, 'GET', null, false).catch(function () { return { entregadores: [] }; })
    ]).then(function (res) {
      var o = res[0].origem || {};
      var entregadores = (res[1].entregadores || []).filter(function (e) { return e.ativo !== false; });
      var existentes = (o.existentes || []).map(function (e) {
        return '<p class="pm-ent-ctx-aviso">Já existe ' + esc(e.codigo) + ' (' + esc(e.modalidade)
          + ', ' + esc(e.status) + (e.entregador_nome ? ', ' + esc(e.entregador_nome) : '') + ').</p>';
      }).join('');
      raiz.querySelector('.pm-ent-ctx-modal').innerHTML =
        cabecalho('Nova entrega · ' + esc(o.rotulo || '')) + existentes
        + '<div class="pm-ent-ctx-seg" role="group" aria-label="Modalidade">'
        + '<button type="button" class="pm-ent-ctx-seg-btn active" data-modalidade="entrega">Entregar</button>'
        + '<button type="button" class="pm-ent-ctx-seg-btn" data-modalidade="retirada">Retirar na loja</button></div>'
        + '<p><strong>' + esc(o.cliente_nome || 'Cliente') + '</strong>'
        + (o.cliente_telefone ? ' · ' + esc(o.cliente_telefone) : '') + '</p>'
        + (o.itens_resumo ? '<p class="pm-ent-ctx-muted">' + esc(o.itens_resumo) + '</p>' : '')
        + '<div data-campo="endereco"><label>Endereço</label>'
        + '<input id="pm-ent-ctx-endereco" type="text" value="' + esc([o.endereco, o.numero].filter(Boolean).join(', ')) + '" /></div>'
        + '<div data-campo="bairro"><label>Bairro</label>'
        + '<input id="pm-ent-ctx-bairro" type="text" value="' + esc(o.bairro || '') + '" /></div>'
        + '<div><label>Valor a receber (R$)</label>'
        + '<input id="pm-ent-ctx-valor" type="number" min="0" step="0.01" inputmode="decimal" value="'
        + esc(num(o.valor_a_receber).toFixed(2)) + '" /></div>'
        + '<div data-campo="entregador"><label>Entregador</label><select id="pm-ent-ctx-entregador">'
        + '<option value="">Fila (atribuir depois)</option>'
        + entregadores.map(function (e) {
            return '<option value="' + esc(e.id) + '">' + esc(e.nome) + '</option>';
          }).join('') + '</select></div>'
        + '<div><label>Observações</label><input id="pm-ent-ctx-obs" type="text" /></div>'
        + '<p class="pm-ent-ctx-muted" id="pm-ent-ctx-taxa">'
        + (o.taxa_sugerida > 0 ? 'Taxa sugerida: ' + moeda(o.taxa_sugerida) : 'Sem taxa configurada.') + '</p>'
        + '<p class="pm-ent-ctx-erro" id="pm-ent-ctx-erro" hidden></p>'
        + '<div class="pm-ent-ctx-acoes">'
        + '<button type="button" class="pm-ent-ctx-btn pm-ent-ctx-btn-primary" data-acao="criar">Criar entrega</button>'
        + '<button type="button" class="pm-ent-ctx-btn" data-acao="fechar">Cancelar</button></div>';
      var modalidade = 'entrega';
      raiz.querySelectorAll('.pm-ent-ctx-seg-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
          modalidade = btn.dataset.modalidade;
          raiz.querySelectorAll('.pm-ent-ctx-seg-btn').forEach(function (b) {
            b.classList.toggle('active', b === btn);
          });
          var retirada = modalidade === 'retirada';
          raiz.querySelectorAll('[data-campo]').forEach(function (el) { el.hidden = retirada; });
          document.getElementById('pm-ent-ctx-taxa').hidden = retirada;
          raiz.querySelector('[data-acao="criar"]').textContent = retirada ? 'Criar retirada' : 'Criar entrega';
        });
      });
      ligarFechar(raiz);
      raiz.querySelector('[data-acao="criar"]').addEventListener('click', function () {
        var erro = document.getElementById('pm-ent-ctx-erro');
        var endereco = document.getElementById('pm-ent-ctx-endereco').value.trim();
        if (modalidade === 'entrega' && !endereco) {
          erro.hidden = false;
          erro.textContent = 'Informe o endereço de entrega.';
          return;
        }
        var payload = {
          uuid: 'moto-' + tipo + '-' + id + '-' + Date.now(),
          origem_tipo: tipo, origem_id: Number(id), modalidade: modalidade,
          cliente_id: o.cliente_id || null, cliente_nome: o.cliente_nome || '',
          cliente_telefone: o.cliente_telefone || '',
          endereco: endereco, bairro: document.getElementById('pm-ent-ctx-bairro').value.trim(),
          cidade: o.cidade || '', cep: o.cep || '',
          valor_a_receber: num(document.getElementById('pm-ent-ctx-valor').value),
          itens_resumo: o.itens_resumo || '',
          observacoes: document.getElementById('pm-ent-ctx-obs').value.trim()
        };
        var entregadorId = document.getElementById('pm-ent-ctx-entregador').value;
        if (modalidade === 'entrega' && entregadorId) payload.entregador_id = Number(entregadorId);
        requisicao(ctx.dataset.urlCriar, 'POST', payload, false).then(function (data) {
          var e = data.entrega || {}; modalSujo = false;
          raiz.querySelector('.pm-ent-ctx-modal').innerHTML =
            cabecalho((modalidade === 'retirada' ? 'Retirada' : 'Entrega') + ' ' + esc(e.codigo || '') + ' criada')
            + '<p>' + esc(e.cliente_nome || '') + (e.entregador_nome ? ' · ' + esc(e.entregador_nome) : ' · na fila')
            + (e.codigo_confirmacao ? ' · código ' + esc(e.codigo_confirmacao) : '') + '</p>'
            + ((data.avisos || []).length
              ? '<p class="pm-ent-ctx-aviso">' + esc(data.avisos.join(' ')) + '</p>' : '')
            + '<div class="pm-ent-ctx-acoes">'
            + '<a class="pm-ent-ctx-btn pm-ent-ctx-btn-primary" href="' + esc(ctx.dataset.urlModulo) + '">Abrir Entregas</a>'
            + '<button type="button" class="pm-ent-ctx-btn" data-acao="fechar">Fechar</button></div>';
          ligarFechar(raiz);
        }).catch(function (err) {
          erro.hidden = false;
          erro.textContent = err.message;
        });
      });
    }).catch(function (err) {
      raiz.querySelector('.pm-ent-ctx-modal').innerHTML =
        cabecalho('Nova entrega') + '<p class="pm-ent-ctx-erro">' + esc(err.message) + '</p>'
        + '<div class="pm-ent-ctx-acoes"><button type="button" class="pm-ent-ctx-btn" data-acao="fechar">Fechar</button></div>';
      ligarFechar(raiz);
    });
  }
  function botaoMoto(tipo, id, rotulo) {
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'pm-ent-moto-btn';
    btn.title = rotulo;
    btn.setAttribute('aria-label', rotulo);
    btn.innerHTML = MOTO;
    btn.addEventListener('click', function (ev) {
      ev.preventDefault();
      ev.stopPropagation();
      abrirModal(tipo, id);
    });
    return btn;
  }

  var contexto = ctx.dataset.contexto || '';
  if (contexto === 'os_ficha' || contexto === 'venda_ficha') {
    var tipo = contexto === 'os_ficha' ? 'os' : 'venda';
    var h1 = document.querySelector('h1');
    if (h1 && ctx.dataset.id) {
      h1.appendChild(document.createTextNode(' '));
      h1.appendChild(botaoMoto(tipo, ctx.dataset.id,
        tipo === 'os' ? 'Gerar entrega da OS' : 'Gerar entrega da venda'));
    }
  } else if (contexto === 'pedidos') {
    /* Pedido/troca: ícone dentro do detalhe do card (não na lista
     * resumida); tipo troca_cliente gera origem troca. */
    var aplicar = function () {
      document.querySelectorAll('[data-pedido-id]').forEach(function (card) {
        if (card.querySelector('.pm-ent-moto-btn')) return;
        var detalhe = card.querySelector('.pm-ped-detalhe-completo') || card.querySelector('details');
        if (!detalhe) return;
        var ehTroca = String(card.dataset.tipo || '').indexOf('troca') === 0;
        var wrap = document.createElement('div');
        wrap.className = 'pm-ent-moto-wrap';
        wrap.appendChild(botaoMoto(ehTroca ? 'troca' : 'pedido', card.dataset.pedidoId,
          ehTroca ? 'Gerar entrega/retirada da troca' : 'Gerar entrega do pedido'));
        detalhe.insertBefore(wrap, detalhe.firstChild);
      });
    };
    aplicar();
    var agendado = false;
    new MutationObserver(function () {
      if (agendado) return;
      agendado = true;
      requestAnimationFrame(function () { agendado = false; aplicar(); });
    }).observe(document.body, { childList: true, subtree: true });
  }
})();
