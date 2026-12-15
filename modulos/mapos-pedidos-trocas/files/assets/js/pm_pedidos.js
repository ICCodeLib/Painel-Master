// Pedidos v3.2.28 — apresentação (responsivo PC + celular).
// Arquivo externo versionado: a CSP da base é script-src 'self'
// (script inline, mesmo com nonce, é bloqueado).
document.addEventListener('DOMContentLoaded', function () {
  if (window.__pmPedidosCarregado) return; window.__pmPedidosCarregado = true;
  var __alerta = document.getElementById('pm-ped-js-alerta'); if (__alerta) __alerta.hidden = true;
  // Folha de impressao: botao chama a impressao do navegador.
  document.querySelectorAll('[data-pm-imprimir]').forEach(function (b) {
    b.addEventListener('click', function () { window.print(); });
  });
  // Confirmacao sem JS inline (CSP): data-pm-confirmar no form.
  document.querySelectorAll('form[data-pm-confirmar]').forEach(function (f) {
    f.addEventListener('submit', function (ev) {
      if (!window.confirm(f.getAttribute('data-pm-confirmar'))) ev.preventDefault();
    });
  });
  // Lista de pedidos: filtro por tipo + busca texto (sem recarregar).
  var buscaLista = document.getElementById('pm-ped-busca-lista');
  var filtroTipo = '';
  function aplicarFiltroLista() {
    var termo = buscaLista ? buscaLista.value.trim().toLowerCase() : '';
    var total = 0, visiveis = 0;
    document.querySelectorAll('[data-pm-pedido]').forEach(function (card) {
      total++;
      var okTipo = !filtroTipo || card.getAttribute('data-tipo') === filtroTipo;
      // Busca enxerga tambem o detalhe recolhido (item, observacao):
      // o registro aparece resumido e o usuario abre p/ ver completo.
      var okTermo = !termo || card.textContent.toLowerCase().indexOf(termo) !== -1;
      card.hidden = !(okTipo && okTermo);
      if (!card.hidden) visiveis++;
    });
    var vazia = document.getElementById('pm-ped-lista-vazia');
    if (vazia) vazia.hidden = !(total && !visiveis);
    var conta = document.getElementById('pm-ped-lista-conta');
    if (conta) conta.textContent = (visiveis === total ? total : visiveis + ' de ' + total) + ' registro(s)';
  }
  document.querySelectorAll('[data-pm-filtro-tipo]').forEach(function (chip) {
    chip.addEventListener('click', function () {
      filtroTipo = chip.getAttribute('data-pm-filtro-tipo') || '';
      document.querySelectorAll('[data-pm-filtro-tipo]').forEach(function (c) {
        c.classList.toggle('active', c === chip);
      });
      aplicarFiltroLista();
    });
  });
  if (buscaLista) buscaLista.addEventListener('input', aplicarFiltroLista);

  // Novo pedido: 4 tipos separados controlam cliente/troca/credito.
  var troca = document.getElementById('pm-ped-troca-fields');
  var clienteBloco = document.getElementById('pm-ped-cliente-bloco');
  var creditoDestino = document.getElementById('pm-ped-credito-destino');
  function tipoAtual() {
    var marcado = document.querySelector('#pm-ped-novo-form input[name="tipo"]:checked');
    return marcado ? marcado.value : 'cliente';
  }
  function syncTipo() {
    var tipo = tipoAtual();
    var ehTroca = tipo === 'troca_cliente';
    var exigeCliente = tipo === 'cliente' || tipo === 'troca_cliente';
    if (troca) troca.hidden = !ehTroca;
    if (creditoDestino) creditoDestino.hidden = tipo !== 'troca_cliente';
    if (clienteBloco) {
      clienteBloco.hidden = tipo === 'estoque';
      var marca = clienteBloco.querySelector('[data-pm-cliente-obrigatorio]');
      if (marca) marca.hidden = !exigeCliente;
    }
    atualizarTotal();
  }
  document.querySelectorAll('#pm-ped-novo-form input[name="tipo"]').forEach(function (r) {
    r.addEventListener('change', syncTipo);
  });
  // Origem venda/OS opcional: numero so habilita com tipo escolhido.
  var origemTipo = document.getElementById('pm-ped-origem-tipo');
  var origemId = document.getElementById('pm-ped-origem-id');
  function syncOrigem() {
    if (!origemTipo || !origemId) return;
    origemId.disabled = !origemTipo.value;
    origemId.required = !!origemTipo.value;
    if (!origemTipo.value) origemId.value = '';
  }
  if (origemTipo) { origemTipo.addEventListener('change', syncOrigem); syncOrigem(); }
  // Aba Trocas: cliente obrigatorio so na troca do cliente.
  function syncTrocaTipo() {
    var marcado = document.querySelector('input[name="troca_tipo"]:checked');
    var ehCliente = !marcado || marcado.value === 'cliente';
    var destino = document.getElementById('pm-ped-troca-credito-destino');
    if (destino) destino.hidden = !ehCliente;
    document.querySelectorAll('#pm-ped-troca-cliente-selecionado').forEach(function () {});
    var bloco = document.getElementById('pm-ped-troca-cliente-busca');
    if (bloco) {
      var rotulo = bloco.closest('div');
      var marca = rotulo ? rotulo.parentElement.querySelector('[data-pm-cliente-obrigatorio]') : null;
      if (marca) marca.hidden = !ehCliente;
    }
  }
  document.querySelectorAll('input[name="troca_tipo"]').forEach(function (r) {
    r.addEventListener('change', syncTrocaTipo);
  });
  syncTrocaTipo();
  // Total ao vivo dos itens (bruto - credito da troca = liquido).
  function moeda(v) {
    return 'R$ ' + Number(v || 0).toFixed(2).replace('.', ',')
      .replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  }
  function atualizarTotal() {
    var bruto = 0;
    document.querySelectorAll('#pm-ped-itens .pm-ped-item-row').forEach(function (linha) {
      var qtd = parseFloat((linha.querySelector('[name="item_quantidade[]"]') || {}).value) || 0;
      var preco = parseFloat((linha.querySelector('[name="item_preco[]"]') || {}).value) || 0;
      bruto += qtd * preco;
    });
    var campoCredito = document.getElementById('pm-ped-valor-abatido');
    var credito = (troca && !troca.hidden && campoCredito)
      ? (parseFloat(campoCredito.value) || 0) : 0;
    var elBruto = document.getElementById('pm-ped-total-bruto');
    var elCredito = document.getElementById('pm-ped-total-credito');
    var elWrap = document.getElementById('pm-ped-total-credito-wrap');
    var elLiquido = document.getElementById('pm-ped-total-liquido');
    if (elBruto) elBruto.textContent = moeda(bruto);
    if (elWrap) elWrap.hidden = !(credito > 0);
    if (elCredito) elCredito.textContent = '− ' + moeda(credito);
    if (elLiquido) elLiquido.textContent = moeda(Math.max(0, bruto - credito));
  }
  document.addEventListener('input', function (ev) {
    if (ev.target.closest && ev.target.closest('#pm-ped-itens, #pm-ped-troca-fields')) atualizarTotal();
  });
  syncTipo();

  // Pagar Depois: ponto discreto (sem texto/legenda) ao lado do
  // seletor de cliente, conforme o termômetro da opção escolhida.
  document.querySelectorAll('select[name="clientes_id"]').forEach(function (sel) {
    var ponto = document.createElement('span');
    ponto.setAttribute('aria-hidden', 'true');
    ponto.className = 'pm-ped-ponto'; ponto.hidden = true;
    sel.insertAdjacentElement('afterend', ponto);
    function syncPonto() {
      var opt = sel.options[sel.selectedIndex];
      var cores = { verde: '#16a34a', amarelo: '#eab308', vermelho: '#dc2626' };
      var cor = opt ? cores[opt.dataset.termometro] : null;
      ponto.hidden = !cor;
      if (cor) ponto.style.background = cor;
    }
    sel.addEventListener('change', syncPonto);
    syncPonto();
  });
  var add = document.getElementById('pm-ped-add-item');
  var itens = document.getElementById('pm-ped-itens');
  var seqItem = 1;
  if (add && itens) {
    add.addEventListener('click', function () {
      var row = itens.querySelector('.pm-ped-item-row');
      if (!row) return;
      var clone = row.cloneNode(true);
      seqItem++;
      clone.querySelectorAll('input').forEach(function (campo) {
        if (campo.name === 'item_quantidade[]') campo.value = '1';
        else if (campo.name === 'item_preco[]') campo.value = '0';
        else if (campo.type !== 'hidden' || campo.name === 'item_produto_id[]') campo.value = '';
        if (campo.id) campo.id = campo.id + '-' + seqItem;
      });
      var lista = clone.querySelector('.pm-ped-combo-lista');
      if (lista) { lista.innerHTML = ''; lista.hidden = true; }
      var sel = clone.querySelector('.pm-ped-selecionado');
      if (sel) { sel.innerHTML = ''; sel.hidden = true; }
      var limpar = clone.querySelector('[data-pm-combo-limpar]');
      if (limpar) limpar.hidden = true;
      itens.appendChild(clone);
      var combo = clone.querySelector('[data-pm-combo]');
      if (combo && window.__pmPedidosInitCombo) window.__pmPedidosInitCombo(combo);
      var busca = clone.querySelector('.pm-ped-combo-input');
      if (busca) busca.focus();
      atualizarTotal();
    });
    itens.addEventListener('click', function (ev) {
      var btn = ev.target.closest('[data-pm-remover-item]');
      if (!btn) return;
      var linhas = itens.querySelectorAll('.pm-ped-item-row');
      if (linhas.length <= 1) {
        var linha = btn.closest('.pm-ped-item-row');
        linha.querySelectorAll('input').forEach(function (c) {
          if (c.name === 'item_quantidade[]') c.value = '1';
          else if (c.name === 'item_preco[]') c.value = '0';
          else if (c.type !== 'hidden' || c.name === 'item_produto_id[]') c.value = '';
        });
      } else {
        btn.closest('.pm-ped-item-row').remove();
      }
      atualizarTotal();
    });
  }


  // ---- Cadastro rápido em modal (aba Novo Pedido) ----
  var modal = document.getElementById('pm-ped-modal');
  if (!modal) return; // sem modal nesta tela (não deveria acontecer)
  var titulo = document.getElementById('pm-ped-modal-titulo');
  var erroBox = document.getElementById('pm-ped-modal-erro');
  var feedback = document.getElementById('pm-ped-novo-feedback') || document.getElementById('pm-ped-troca-feedback');
  var forms = {
    cliente: document.getElementById('pm-ped-modal-form-cliente'),
    produto: document.getElementById('pm-ped-modal-form-produto')
  };
  var titulos = { cliente: 'Novo cliente (cadastro rápido)', produto: 'Novo produto (cadastro rápido)' };
  var tipoModal = 'cliente';
  var selectAlvo = null; // select do item que abriu o modal de produto
  var alvoClienteId = null; // combobox de cliente que abriu o modal

  function mostrarErro(msg) {
    erroBox.textContent = msg;
    erroBox.hidden = false;
  }
  function abrir(qual, botao) {
    tipoModal = qual;
    titulo.textContent = titulos[qual];
    erroBox.hidden = true;
    forms.cliente.hidden = qual !== 'cliente';
    forms.produto.hidden = qual !== 'produto';
    selectAlvo = null;
    alvoClienteId = botao ? botao.getAttribute('data-pm-alvo') : null;
    if (qual === 'produto' && botao) {
      var linha = botao.closest('.pm-ped-item-row');
      selectAlvo = linha ? linha.querySelector('.pm-ped-item-produto') : null;
    }
    // feedback na aba atual (novo ou trocas)
    feedback = document.getElementById('pm-ped-novo-feedback')
      || document.getElementById('pm-ped-troca-feedback');
    modal.hidden = false;
    var primeiro = forms[qual].querySelector('input');
    if (primeiro) primeiro.focus();
  }
  function fechar() { modal.hidden = true; }

  // Delegação: linhas de item clonadas também abrem o modal.
  document.addEventListener('click', function (ev) {
    var abrirBtn = ev.target.closest('[data-pm-abrir-modal]');
    if (abrirBtn) { abrir(abrirBtn.getAttribute('data-pm-abrir-modal'), abrirBtn); return; }
    if (ev.target.closest('[data-pm-fechar-modal]') || ev.target === modal) fechar();
  });
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && !modal.hidden) fechar();
  });

  function csrfAtual() {
    var nome = modal.getAttribute('data-csrf-cookie');
    var partes = document.cookie.split(';');
    for (var i = 0; i < partes.length; i++) {
      var par = partes[i].trim().split('=');
      if (par[0] === nome) return decodeURIComponent(par.slice(1).join('='));
    }
    var campo = document.querySelector('input[name="' + modal.getAttribute('data-csrf-name') + '"]');
    return campo ? campo.value : '';
  }
  // A base regenera o token CSRF a cada POST: atualiza os campos ocultos
  // da tela para o formulário do pedido não ser recusado (403) ao salvar.
  function renovarCsrf(hash) {
    if (!hash) return;
    var campos = document.querySelectorAll('input[name="' + modal.getAttribute('data-csrf-name') + '"]');
    campos.forEach(function (c) { c.value = hash; });
  }
  function adicionarOpcao(select, id, nome) {
    if (!select) return;
    var existe = select.querySelector('option[value="' + id + '"]');
    if (!existe) {
      var opt = document.createElement('option');
      opt.value = id;
      opt.textContent = nome;
      select.appendChild(opt);
    }
  }
  function avisar(msg) {
    if (!feedback) return;
    feedback.textContent = msg;
    feedback.hidden = false;
  }

  function enviar(qual, form) {
    var botao = form.querySelector('button[type="submit"]');
    var rotulo = botao.textContent;
    botao.disabled = true;
    botao.textContent = 'Salvando…';
    erroBox.hidden = true;
    var dados = new FormData(form);
    dados.append('ajax', '1');
    dados.append(modal.getAttribute('data-csrf-name'), csrfAtual());
    postJson(modal.getAttribute('data-url-' + qual), dados).then(function (json) {
      if (qual === 'cliente') {
        var alvo = alvoClienteId ? document.getElementById(alvoClienteId) : document.getElementById('pm-ped-cliente');
        if (alvo && alvo.type === 'hidden') {
          selecionarCombo(alvo, json.id, json.nome,
            [json.documento, json.telefone].filter(Boolean).join(' · '), null);
        } else if (alvo) {
          adicionarOpcao(alvo, json.id, json.nome);
          alvo.value = String(json.id);
        }
        var obsModal = form.querySelector('[name="observacoes"]');
        if (obsModal && obsModal.value.trim()) {
          var formPedido = alvo ? alvo.closest('form') : null;
          var obsPedido = formPedido ? formPedido.querySelector('[name="observacoes"]') : null;
          if (obsPedido) {
            obsPedido.value = (obsPedido.value.trim() ? obsPedido.value.trim() + '\n' : '')
              + 'Cliente ' + json.nome + ': ' + obsModal.value.trim();
          }
        }
        avisar('Cliente "' + json.nome + '" cadastrado e já selecionado.'
          + ((json.avisos && json.avisos.length) ? ' ' + json.avisos.join(' ') : ''));
      } else {
        if (selectAlvo && selectAlvo.type === 'hidden') {
          selecionarCombo(selectAlvo, json.id, json.nome, '', null);
          var linha2 = selectAlvo.closest('.pm-ped-item-row');
          if (linha2) {
            var desc2 = linha2.querySelector('input[name="item_descricao[]"]');
            if (desc2 && !desc2.value.trim()) desc2.value = json.nome;
            var preco2 = linha2.querySelector('input[name="item_preco[]"]');
            if (preco2 && json.preco_venda !== null && !(parseFloat(preco2.value) > 0)) {
              preco2.value = Number(json.preco_venda).toFixed(2);
            }
          }
          atualizarTotal();
        } else if (selectAlvo) {
          adicionarOpcao(selectAlvo, json.id, json.nome);
          selectAlvo.value = String(json.id);
        }
        avisar('Produto "' + json.nome + '" cadastrado e já selecionado no item.');
      }
      form.reset();
      fechar();
    }).catch(function (err) {
      mostrarErro(err.message || 'Falha ao cadastrar. Tente de novo.');
    }).finally(function () {
      botao.disabled = false;
      botao.textContent = rotulo;
    });
  }

  ['cliente', 'produto'].forEach(function (qual) {
    forms[qual].addEventListener('submit', function (ev) {
      ev.preventDefault();
      enviar(qual, forms[qual]);
    });
  });

  // ---- POST serializado + CSRF renovado (guia item 60) ----
  var filaPost = Promise.resolve();
  function postJson(url, dados, tentativa) {
    var executar = function () {
      return fetch(url, {
        method: 'POST', body: dados, credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
      }).then(function (resp) {
        return resp.text().then(function (texto) {
          var json = null;
          try { json = JSON.parse(texto); } catch (e) { /* não-JSON */ }
          if (!json) {
            if (resp.status === 403 && !tentativa) {
              // Token regenerado disputado: renova e repete uma vez.
              return fetch(app.getAttribute('data-url-estado'), { credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r2) { return r2.text(); })
                .then(function (t2) {
                  try { renovarCsrf(JSON.parse(t2).csrf_hash); } catch (e) {}
                  dados.set(modal.getAttribute('data-csrf-name'), csrfAtual());
                  return postJson(url, dados, true);
                });
            }
            throw new Error('A base respondeu HTTP ' + resp.status + ' sem JSON (sessão expirada ou permissão pmPedidos?). Recarregue a tela e tente de novo.');
          }
          renovarCsrf(json.csrf_hash);
          if (!json.ok) throw new Error(json.error || 'Operação recusada.');
          return json;
        });
      });
    };
    var resultado = filaPost.then(executar, executar);
    filaPost = resultado.catch(function () {});
    return resultado;
  }

  // ---- Combobox de busca rápida (cliente/produto) ----
  var app = document.getElementById('pm-pedidos-app');
  var coresPonto = { verde: '#16a34a', amarelo: '#eab308', vermelho: '#dc2626' };
  function selecionarCombo(oculto, id, nome, detalhe, termometro) {
    if (!oculto) return;
    oculto.value = id ? String(id) : '';
    var combo = oculto.closest('[data-pm-combo]');
    if (!combo) return;
    var input = combo.querySelector('.pm-ped-combo-input');
    var limpar = combo.querySelector('[data-pm-combo-limpar]');
    var sel = oculto.id ? document.getElementById(oculto.id + '-selecionado') : null;
    if (!sel) {
      var pai = combo.parentElement;
      sel = pai ? pai.querySelector('.pm-ped-selecionado') : null;
    }
    if (input) input.value = nome || '';
    if (limpar) limpar.hidden = !id;
    if (sel) {
      sel.innerHTML = '';
      sel.hidden = !id;
      if (id) {
        if (termometro && coresPonto[termometro]) {
          var ponto = document.createElement('span');
          ponto.className = 'pm-ped-ponto';
          ponto.style.background = coresPonto[termometro];
          ponto.setAttribute('aria-hidden', 'true');
          sel.appendChild(ponto);
        }
        sel.appendChild(document.createTextNode(
          (combo.getAttribute('data-pm-combo') === 'cliente' ? 'Cliente: '
            : combo.getAttribute('data-pm-combo') === 'servico' ? 'Serviço: ' : 'Produto: ')
          + nome + (detalhe ? ' · ' + detalhe : '')));
      }
    }
    oculto.dispatchEvent(new Event('change', { bubbles: true }));
  }
  window.__pmPedidosSelecionarCombo = selecionarCombo;

  function initCombo(combo) {
    if (combo.dataset.pmComboPronto) return;
    combo.dataset.pmComboPronto = '1';
    var tipoCombo = combo.getAttribute('data-pm-combo');
    var input = combo.querySelector('.pm-ped-combo-input');
    var lista = combo.querySelector('.pm-ped-combo-lista');
    var oculto = combo.querySelector('input[type="hidden"]');
    var limpar = combo.querySelector('[data-pm-combo-limpar]');
    var timer = null, ativa = -1, opcoes = [];
    function fecharLista() { lista.hidden = true; input.setAttribute('aria-expanded', 'false'); ativa = -1; }
    function msgLista(texto) {
      lista.innerHTML = '';
      var li = document.createElement('li');
      li.className = 'pm-ped-combo-msg';
      li.textContent = texto;
      lista.appendChild(li);
      lista.hidden = false;
      input.setAttribute('aria-expanded', 'true');
    }
    function detalheDe(item) {
      if (tipoCombo === 'cliente') {
        return [item.documento, item.telefone, item.endereco_resumo].filter(Boolean).join(' · ');
      }
      var partes = [];
      if (item.preco_venda) partes.push('R$ ' + Number(item.preco_venda).toFixed(2).replace('.', ','));
      if (item.estoque !== null && item.estoque !== undefined) {
        partes.push('estoque ' + item.estoque);
        if (item.reservado) partes.push('reservado ' + item.reservado);
        if (item.disponivel !== null && item.disponivel !== undefined) {
          partes.push(item.disponivel <= 0 ? 'SEM ESTOQUE disponível' : 'disponível ' + item.disponivel);
        }
      }
      return partes.join(' · ');
    }
    function render(itens) {
      opcoes = itens; ativa = itens.length ? 0 : -1;
      lista.innerHTML = '';
      if (!itens.length) { msgLista('Nada encontrado.'); return; }
      itens.forEach(function (item, i) {
        var li = document.createElement('li');
        li.className = 'pm-ped-combo-opcao' + (i === ativa ? ' ativa' : '');
        li.setAttribute('role', 'option');
        var nome = document.createElement('div');
        nome.className = 'pm-ped-combo-nome';
        if (item.termometro && coresPonto[item.termometro]) {
          var ponto = document.createElement('span');
          ponto.className = 'pm-ped-ponto';
          ponto.style.background = coresPonto[item.termometro];
          ponto.setAttribute('aria-hidden', 'true');
          nome.appendChild(ponto);
        }
        nome.appendChild(document.createTextNode(
          tipoCombo === 'cliente' ? item.nome : item.descricao));
        li.appendChild(nome);
        var det = detalheDe(item);
        if (det) {
          var d = document.createElement('div');
          d.className = 'pm-ped-combo-det';
          d.textContent = det;
          li.appendChild(d);
        }
        li.addEventListener('mousedown', function (ev) { ev.preventDefault(); escolher(i); });
        lista.appendChild(li);
      });
      lista.hidden = false;
      input.setAttribute('aria-expanded', 'true');
    }
    function escolher(i) {
      var item = opcoes[i];
      if (!item) return;
      selecionarCombo(oculto, item.id,
        tipoCombo === 'cliente' ? item.nome : item.descricao,
        detalheDe(item), item.termometro || null);
      if (oculto.id === 'pm-ped-novo-produto' || oculto.id === 'pm-ped-novo-servico') {
        var descNovo = document.getElementById('pm-ped-novo-descricao');
        if (descNovo) descNovo.value = item.descricao || '';
        var precoNovo = document.getElementById('pm-ped-novo-preco');
        if (precoNovo && item.preco_venda) precoNovo.value = Number(item.preco_venda).toFixed(2);
      }
      var linha = oculto.closest('.pm-ped-item-row');
      if (linha && tipoCombo === 'produto') {
        var desc = linha.querySelector('input[name="item_descricao[]"]');
        if (desc && !desc.value.trim()) desc.value = item.descricao || '';
        var preco = linha.querySelector('input[name="item_preco[]"]');
        if (preco && item.preco_venda && !(parseFloat(preco.value) > 0)) {
          preco.value = Number(item.preco_venda).toFixed(2);
        }
        atualizarTotal();
      }
      fecharLista();
    }
    function buscar() {
      var termo = input.value.trim();
      if (termo.length < 2) { fecharLista(); return; }
      if (oculto.value && termo) { /* digitou por cima da seleção */ }
      var url = app.getAttribute(tipoCombo === 'cliente' ? 'data-url-clientes'
          : tipoCombo === 'servico' ? 'data-url-servicos' : 'data-url-produtos')
        + '?busca=' + encodeURIComponent(termo);
      msgLista('Buscando…');
      fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.text(); })
        .then(function (texto) {
          var json = null;
          try { json = JSON.parse(texto); } catch (e) {}
          if (!json || !json.ok) throw new Error((json && json.error) || 'Busca indisponível agora.');
          renovarCsrf(json.csrf_hash);
          render((tipoCombo === 'cliente' ? (json.clientes || [])
            : tipoCombo === 'servico' ? (json.servicos || []) : (json.produtos || [])).slice(0, 10));
        })
        .catch(function (err) { msgLista(err.message || 'Busca indisponível agora.'); });
    }
    input.addEventListener('input', function () {
      if (oculto.value) selecionarCombo(oculto, '', '', '', null);
      clearTimeout(timer);
      timer = setTimeout(buscar, 250);
    });
    input.addEventListener('keydown', function (ev) {
      if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') {
        ev.preventDefault();
        if (lista.hidden) { buscar(); return; }
        ativa = Math.max(0, Math.min(opcoes.length - 1, ativa + (ev.key === 'ArrowDown' ? 1 : -1)));
        lista.querySelectorAll('.pm-ped-combo-opcao').forEach(function (li, i) {
          li.classList.toggle('ativa', i === ativa);
          if (i === ativa) li.scrollIntoView({ block: 'nearest' });
        });
      } else if (ev.key === 'Enter' && !lista.hidden && ativa >= 0) {
        ev.preventDefault(); escolher(ativa);
      } else if (ev.key === 'Escape') {
        fecharLista();
      }
    });
    input.addEventListener('blur', function () { setTimeout(fecharLista, 150); });
    if (limpar) limpar.addEventListener('click', function () {
      selecionarCombo(oculto, '', '', '', null);
      input.focus();
    });
  }
  window.__pmPedidosInitCombo = initCombo;
  document.querySelectorAll('[data-pm-combo]').forEach(initCombo);

  // ---- Últimas vendas do produto (venda de origem da troca) ----
  function brl(v) { return 'R$ ' + Number(v || 0).toFixed(2).replace('.', ','); }
  function dataBr(v) {
    if (!v) return 'sem data';
    var p = String(v).slice(0, 10).split('-');
    return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : String(v);
  }
  document.querySelectorAll('[data-pm-origem]').forEach(function (painel) {
    var botao = painel.querySelector('[data-pm-ultimas-vendas]');
    var listaBox = painel.querySelector('[data-pm-origem-lista]');
    var campoVenda = painel.querySelector('[data-pm-origem-venda]');
    var campoValor = painel.querySelector('[data-pm-origem-valor]');
    var form = painel.closest('form');
    function produtoSelecionado() {
      var oculto = form ? form.querySelector('[data-pm-combo="produto"] input[type="hidden"]') : null;
      return oculto ? oculto.value : '';
    }
    function cardRadio(valor, titulo, detalhe, marcado) {
      var label = document.createElement('label');
      label.className = 'pm-ped-venda-card';
      var radio = document.createElement('input');
      radio.type = 'radio';
      radio.name = 'pm-origem-' + painel.getAttribute('data-pm-origem');
      radio.value = valor;
      radio.checked = !!marcado;
      var corpo = document.createElement('span');
      var forte = document.createElement('strong');
      forte.textContent = titulo;
      corpo.appendChild(forte);
      if (detalhe) {
        var d = document.createElement('div');
        d.className = 'pm-ped-combo-det';
        d.textContent = detalhe;
        corpo.appendChild(d);
      }
      label.appendChild(radio);
      label.appendChild(corpo);
      return { label: label, radio: radio };
    }
    botao.addEventListener('click', function () {
      var produtoId = produtoSelecionado();
      listaBox.hidden = false;
      if (!produtoId) {
        listaBox.textContent = 'Selecione primeiro o produto que volta ao estoque, depois veja as últimas vendas dele.';
        return;
      }
      listaBox.textContent = 'Buscando últimas vendas…';
      fetch(app.getAttribute('data-url-ultimas-vendas') + '?produto_id=' + encodeURIComponent(produtoId),
        { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.text(); })
        .then(function (texto) {
          var json = null;
          try { json = JSON.parse(texto); } catch (e) {}
          if (!json || !json.ok) throw new Error((json && json.error) || 'Consulta indisponível agora.');
          renovarCsrf(json.csrf_hash);
          listaBox.innerHTML = '';
          var sem = cardRadio('', 'Sem venda de origem — gerar a troca normalmente',
            'Use quando não houver venda para importar/vincular.', !campoVenda.value);
          sem.radio.addEventListener('change', function () {
            campoVenda.value = ''; campoValor.value = '';
          });
          listaBox.appendChild(sem.label);
          (json.vendas || []).forEach(function (v) {
            var forma = v.forma_pagamento
              ? v.forma_pagamento + (v.pagamento_baixado ? ' (recebido)' : ' (a receber)')
              : (v.faturado ? 'forma não registrada' : 'não faturada');
            var detalhe = dataBr(v.data_venda) + ' · ' + forma + ' · '
              + (v.cliente && v.cliente.nome ? v.cliente.nome : 'sem cliente')
              + (v.cliente && v.cliente.documento ? ' (' + v.cliente.documento + ')' : '')
              + ' · item ' + brl(v.preco_item) + ' × ' + v.quantidade
              + ' · venda ' + brl(v.total_venda) + ' · ' + v.status;
            var card = cardRadio(String(v.venda_id), 'Venda #' + v.venda_id, detalhe,
              campoVenda.value === String(v.venda_id));
            card.radio.addEventListener('change', function () {
              campoVenda.value = String(v.venda_id);
              campoValor.value = Number(v.preco_item || 0).toFixed(2);
              // Completa cliente e crédito quando ainda vazios.
              var ocultoCliente = form.querySelector('[data-pm-combo="cliente"] input[type="hidden"]');
              if (ocultoCliente && !ocultoCliente.value && v.cliente && v.cliente.id) {
                selecionarCombo(ocultoCliente, v.cliente.id, v.cliente.nome,
                  v.cliente.documento || '', null);
              }
              var credito = form.querySelector('[name="valor_credito"], [name="valor_abatido"]');
              if (credito && !(parseFloat(credito.value) > 0) && v.preco_item) {
                credito.value = Number(v.preco_item).toFixed(2);
              }
            });
            listaBox.appendChild(card.label);
          });
          if (!(json.vendas || []).length) {
            var aviso = document.createElement('p');
            aviso.className = 'pm-ped-muted';
            aviso.textContent = json.aviso || 'Nenhuma venda deste produto encontrada.';
            listaBox.appendChild(aviso);
          }
        })
        .catch(function (err) { listaBox.textContent = err.message || 'Consulta indisponível agora.'; });
    });
  });
  // ---- Troca simples (v3.2.27): finalizar + modal venda/OS ----
  var trocaForm = document.getElementById('pm-ped-troca-form');
  if (trocaForm) {
    var novoItem = document.getElementById('pm-ped-novo-item');
    var novoCategoria = document.getElementById('pm-ped-novo-categoria');
    function syncNovoCategoria() {
      var ehServico = novoCategoria && novoCategoria.value === 'servico';
      var wrapProd = document.getElementById('pm-ped-novo-produto-wrap');
      var wrapServ = document.getElementById('pm-ped-novo-servico-wrap');
      if (wrapProd) wrapProd.hidden = !!ehServico;
      if (wrapServ) wrapServ.hidden = !ehServico;
    }
    function syncFinalizar() {
      var marcado = trocaForm.querySelector('input[name="finalizar"]:checked');
      var converter = marcado && marcado.value.indexOf('converter_') === 0;
      if (novoItem) novoItem.hidden = !converter;
      if (novoCategoria) {
        var servicoOpt = novoCategoria.querySelector('option[value="servico"]');
        var soOs = marcado && marcado.value === 'converter_os';
        if (servicoOpt) servicoOpt.disabled = !soOs;
        if (!soOs && novoCategoria.value === 'servico') novoCategoria.value = 'produto';
        syncNovoCategoria();
      }
    }
    trocaForm.querySelectorAll('input[name="finalizar"]').forEach(function (r) {
      r.addEventListener('change', syncFinalizar);
    });
    if (novoCategoria) novoCategoria.addEventListener('change', syncNovoCategoria);
    syncFinalizar();

    var modal = document.getElementById('pm-ped-origem-modal');
    var itensBox = document.getElementById('pm-ped-origem-itens');
    var erroBox = document.getElementById('pm-ped-origem-erro');
    var usarBtn = document.getElementById('pm-ped-origem-usar');
    var totalWrap = document.getElementById('pm-ped-origem-total');
    var totalValor = document.getElementById('pm-ped-origem-total-valor');
    var origemAtual = null;
    function fecharModal() { if (modal) modal.hidden = true; }
    function erroModal(msg) {
      if (!erroBox) return;
      erroBox.hidden = !msg;
      erroBox.textContent = msg || '';
    }
    function selecionados() {
      var lista = [];
      itensBox.querySelectorAll('.pm-ped-origem-item').forEach(function (linha) {
        var check = linha.querySelector('input[type="checkbox"]');
        if (!check || !check.checked) return;
        lista.push({
          tipo: linha.getAttribute('data-tipo'),
          produtos_id: linha.getAttribute('data-produtos-id') || null,
          servicos_id: linha.getAttribute('data-servicos-id') || null,
          descricao: linha.getAttribute('data-descricao'),
          quantidade: parseFloat(linha.querySelector('[data-qtd]').value) || 1,
          preco_unitario: parseFloat(linha.querySelector('[data-valor]').value) || 0
        });
      });
      return lista;
    }
    function syncTotalOrigem() {
      var lista = selecionados();
      var total = lista.reduce(function (acc, i) { return acc + i.quantidade * i.preco_unitario; }, 0);
      if (totalWrap) totalWrap.hidden = !lista.length;
      if (totalValor) totalValor.textContent = moeda(total);
      if (usarBtn) usarBtn.disabled = !lista.length;
      return total;
    }
    function renderItensOrigem(itens) {
      itensBox.innerHTML = '';
      if (!itens.length) {
        var p = document.createElement('p');
        p.className = 'pm-ped-muted';
        p.textContent = 'Sem itens nesta venda/OS.';
        itensBox.appendChild(p);
        syncTotalOrigem();
        return;
      }
      itens.forEach(function (item) {
        var linha = document.createElement('div');
        linha.className = 'pm-ped-origem-item';
        linha.setAttribute('data-tipo', item.tipo || 'produto');
        if (item.produtos_id) linha.setAttribute('data-produtos-id', item.produtos_id);
        if (item.servicos_id) linha.setAttribute('data-servicos-id', item.servicos_id);
        linha.setAttribute('data-descricao', item.descricao || 'Item');
        var check = document.createElement('input');
        check.type = 'checkbox';
        check.setAttribute('aria-label', 'Selecionar ' + (item.descricao || 'item'));
        var desc = document.createElement('span');
        desc.className = 'pm-ped-origem-desc';
        desc.textContent = (item.tipo === 'servico' ? 'Serviço · ' : '') + (item.descricao || 'Item');
        var qtd = document.createElement('input');
        qtd.type = 'number'; qtd.step = '0.01'; qtd.min = '0.01';
        qtd.value = item.quantidade || 1; qtd.setAttribute('data-qtd', '');
        qtd.setAttribute('aria-label', 'Quantidade devolvida');
        var valor = document.createElement('input');
        valor.type = 'number'; valor.step = '0.01'; valor.min = '0';
        valor.value = Number(item.preco_unitario || 0).toFixed(2);
        valor.setAttribute('data-valor', '');
        valor.setAttribute('aria-label', 'Valor base do item (R$)');
        [check, desc, qtd, valor].forEach(function (el) { linha.appendChild(el); });
        linha.addEventListener('input', syncTotalOrigem);
        linha.addEventListener('change', syncTotalOrigem);
        itensBox.appendChild(linha);
      });
      syncTotalOrigem();
    }
    var abrirBtn = document.getElementById('pm-ped-abrir-origem');
    if (abrirBtn && modal) abrirBtn.addEventListener('click', function () {
      modal.hidden = false;
      var numero = document.getElementById('pm-ped-origem-numero');
      if (numero) numero.focus();
    });
    var cancelarBtn = document.getElementById('pm-ped-origem-cancelar');
    if (cancelarBtn) cancelarBtn.addEventListener('click', fecharModal);
    if (modal) modal.addEventListener('click', function (ev) {
      if (ev.target === modal) fecharModal();
    });
    var buscarBtn = document.getElementById('pm-ped-origem-buscar');
    if (buscarBtn) buscarBtn.addEventListener('click', function () {
      var tipo = document.getElementById('pm-ped-origem-tipo-sel').value;
      var numero = document.getElementById('pm-ped-origem-numero').value;
      if (!numero) { erroModal('Informe o número da venda/OS.'); return; }
      erroModal('');
      itensBox.innerHTML = '<p class="pm-ped-muted">Buscando…</p>';
      fetch(app.getAttribute('data-url-origem-itens')
          + '?origem_tipo=' + encodeURIComponent(tipo)
          + '&origem_id=' + encodeURIComponent(numero),
        { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.text(); })
        .then(function (texto) {
          var json = null;
          try { json = JSON.parse(texto); } catch (e) {}
          if (!json || !json.ok) throw new Error((json && json.error) || 'Busca indisponível agora.');
          renovarCsrf(json.csrf_hash);
          origemAtual = json;
          renderItensOrigem(json.itens || []);
        })
        .catch(function (err) {
          itensBox.innerHTML = '';
          erroModal(err.message || 'Busca indisponível agora.');
        });
    });
    if (usarBtn) usarBtn.addEventListener('click', function () {
      var lista = selecionados();
      if (!lista.length || !origemAtual) return;
      var total = syncTotalOrigem();
      document.getElementById('pm-ped-troca-origem-tipo').value = origemAtual.origem_tipo;
      document.getElementById('pm-ped-troca-origem-id').value = origemAtual.origem_id;
      document.getElementById('pm-ped-troca-valor-pago').value = total.toFixed(2);
      document.getElementById('pm-ped-troca-itens-origem').value = JSON.stringify(lista);
      var campoValor = document.getElementById('pm-ped-troca-valor');
      if (campoValor) campoValor.value = total.toFixed(2);
      var campoItem = document.getElementById('pm-ped-troca-item');
      if (campoItem && !campoItem.value.trim()) {
        campoItem.value = lista.map(function (i) {
          return i.quantidade + 'x ' + i.descricao;
        }).join('; ');
      }
      var ocultoCliente = document.getElementById('pm-ped-troca-cliente');
      if (ocultoCliente && !ocultoCliente.value && origemAtual.cliente && origemAtual.cliente.id) {
        selecionarCombo(ocultoCliente, origemAtual.cliente.id,
          origemAtual.cliente.nome || ('Cliente #' + origemAtual.cliente.id), '', null);
      }
      var resumo = document.getElementById('pm-ped-origem-resumo');
      if (resumo) {
        resumo.hidden = false;
        resumo.textContent = (origemAtual.origem_tipo === 'os' ? 'OS' : 'Venda')
          + ' #' + origemAtual.origem_id + ' · ' + moeda(total);
      }
      fecharModal();
    });
  }

});

/* Lista enxuta (transversal): ultimos 10 registros resumidos; o resto
 * so aparece no "Mostrar mais" (+10 por toque). Detalhe continua ao
 * abrir o registro. Agrupa por pai (tbody/secao), respeita item
 * oculto por filtro/busca e reaplica quando a lista e redesenhada.
 * Sem style=/JS inline; impressao mostra tudo (CSS @media print). */
(function () {
  var LISTAS = [["#pm-ped-lista", "[data-pm-pedido]"]];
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
  /* QR da etiqueta/documento do pedido (botão QR da busca):
   * pedidos/aba/pedidos?pedido=<id> abre o registro direto. */
  function abrirPedidoDoQr() {
    var m = /[?&]pedido=(\d+)/.exec(window.location.search || '');
    if (!m) return;
    var item = document.querySelector('[data-pedido-id="' + m[1] + '"]');
    if (!item) return;
    item.hidden = false;
    var det = item.querySelector('details');
    if (det) det.open = true;
    item.scrollIntoView({ block: 'center' });
    var resumo = item.querySelector('summary');
    if (resumo) resumo.focus();
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { ligar(); abrirPedidoDoQr(); });
  } else { ligar(); abrirPedidoDoQr(); }
  if (false) document.addEventListener('DOMContentLoaded', ligar);
  else ligar();
})();

/* Foto do item devolvido: lê a imagem (máx. ~2 MB) p/ o campo oculto. */
(function () {
  document.querySelectorAll('[data-pm-foto-troca]').forEach(function (input) {
    input.addEventListener('change', function () {
      var arquivo = input.files && input.files[0];
      var alvo = input.form ? input.form.querySelector('input[name="' + input.getAttribute('data-pm-foto-troca') + '"]') : null;
      if (!arquivo || !alvo) return;
      if (arquivo.size > 2 * 1024 * 1024) {
        alvo.value = '';
        window.alert('Foto maior que 2 MB: tire outra foto ou reduza a imagem.');
        return;
      }
      var leitor = new FileReader();
      leitor.onload = function () { alvo.value = String(leitor.result || ''); };
      leitor.readAsDataURL(arquivo);
    });
  });

  /* ---- Alertar entregador a partir do pedido ---- */
  var appPed = document.getElementById('pm-pedidos-app');
  function escPed(v) {
    return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function csrfPed() {
    var nome = appPed ? appPed.getAttribute('data-csrf-cookie') : '';
    var partes = document.cookie.split(';');
    for (var i = 0; i < partes.length; i++) {
      var par = partes[i].trim().split('=');
      if (par[0] === nome) return decodeURIComponent(par.slice(1).join('='));
    }
    var campo = appPed ? document.querySelector(
      'input[name="' + appPed.getAttribute('data-csrf-name') + '"]') : null;
    return campo ? campo.value : '';
  }
  function chamarPed(url, metodo, dados) {
    var opcoes = { method: metodo, credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' } };
    if (metodo === 'POST') {
      var fd = new FormData();
      fd.append(appPed.getAttribute('data-csrf-name'), csrfPed());
      Object.keys(dados || {}).forEach(function (k) { fd.append(k, dados[k]); });
      opcoes.body = fd;
    }
    return fetch(url, opcoes).then(function (r) { return r.text(); })
      .then(function (t) {
        var json = null;
        try { json = JSON.parse(t); } catch (e) { json = null; }
        if (!json) throw new Error('Sem resposta do servidor. Recarregue e tente de novo.');
        if (json.csrf_hash && appPed) {
          document.querySelectorAll('input[name="' +
            appPed.getAttribute('data-csrf-name') + '"]').forEach(function (c) {
            c.value = json.csrf_hash;
          });
        }
        if (!json.ok) throw new Error(json.error || 'Não deu certo. Tente de novo.');
        return json;
      });
  }
  var rotuloAlerta = { enviado: 'Enviado', lido: 'Lido',
    confirmado: 'Confirmado', recusado: 'Recusado', respondido: 'Respondido' };
  function abrirAlertaEntregador(pedidoId, codigo) {
    var raiz = document.getElementById('pm-ped-alerta-raiz');
    if (!raiz || !appPed) return;
    raiz.innerHTML = '<div class="pm-ped-modal" role="dialog" aria-label="Alertar entregador">'
      + '<div class="pm-ped-modal-caixa"><h3>Alertar entregador — pedido '
      + escPed(codigo) + '</h3>'
      + '<p class="pm-ped-muted">O alerta aparece na tela do entregador no app; '
      + 'ele confirma, recusa ou responde por lá e a resposta volta aqui.</p>'
      + '<div><label>Entregador</label><select id="pm-ped-alerta-entregador">'
      + '<option value="">Carregando…</option></select></div>'
      + '<div><label>Mensagem do alerta</label>'
      + '<textarea id="pm-ped-alerta-texto" maxlength="500" rows="3" '
      + 'placeholder="Ex.: pedido pronto p/ coleta, cliente esperando"></textarea></div>'
      + '<div class="pm-ped-alert" id="pm-ped-alerta-feedback" hidden></div>'
      + '<div id="pm-ped-alerta-historico"></div>'
      + '<div class="pm-ped-actions">'
      + '<button type="button" class="pm-ped-btn pm-ped-btn-primary" id="pm-ped-alerta-enviar">Enviar alerta</button>'
      + '<button type="button" class="pm-ped-btn" id="pm-ped-alerta-fechar">Fechar</button>'
      + '</div></div></div>';
    var feedbackAlerta = document.getElementById('pm-ped-alerta-feedback');
    function avisarAlerta(msg, erro) {
      feedbackAlerta.hidden = !msg;
      feedbackAlerta.textContent = msg || '';
      feedbackAlerta.className = 'pm-ped-alert ' + (erro ? 'pm-ped-alert-err' : 'pm-ped-alert-ok');
    }
    document.getElementById('pm-ped-alerta-fechar').addEventListener('click',
      function () { raiz.innerHTML = ''; });
    function carregarHistorico() {
      chamarPed(appPed.getAttribute('data-url-alertas-pedido')
        + '?pedido_id=' + encodeURIComponent(pedidoId), 'GET')
        .then(function (json) {
          var lista = json.alertas || [];
          document.getElementById('pm-ped-alerta-historico').innerHTML =
            lista.length ? '<h4>Alertas deste pedido</h4>' + lista.map(function (a) {
              return '<div class="pm-ped-muted"><strong>'
                + escPed(rotuloAlerta[a.status] || a.status) + '</strong> · '
                + escPed(a.entregador_nome || 'Entregador') + ' · '
                + escPed(String(a.criado_em || '').slice(0, 16).replace('T', ' '))
                + '<br>' + escPed(a.texto)
                + (a.resposta_texto ? '<br>Resposta: ' + escPed(a.resposta_texto) : '')
                + '</div>';
            }).join('') : '';
        }).catch(function () { /* histórico é acessório */ });
    }
    chamarPed(appPed.getAttribute('data-url-entregadores-alerta'), 'GET')
      .then(function (json) {
        var sel = document.getElementById('pm-ped-alerta-entregador');
        var lista = (json.entregadores || []).filter(function (e) { return e.ativo; });
        sel.innerHTML = lista.length
          ? lista.map(function (e) {
              return '<option value="' + escPed(e.id) + '">' + escPed(e.nome)
                + (e.disponibilidade ? ' (' + escPed(e.disponibilidade) + ')' : '')
                + '</option>';
            }).join('')
          : '<option value="">Nenhum entregador ativo (cadastre em Entregas)</option>';
      }).catch(function (e) { avisarAlerta(e.message, true); });
    carregarHistorico();
    document.getElementById('pm-ped-alerta-enviar').addEventListener('click',
      function () {
        var entregadorId = document.getElementById('pm-ped-alerta-entregador').value;
        var texto = document.getElementById('pm-ped-alerta-texto').value.trim();
        if (!entregadorId) { avisarAlerta('Escolha o entregador.', true); return; }
        if (!texto) { avisarAlerta('Escreva a mensagem do alerta.', true); return; }
        this.disabled = true;
        chamarPed(appPed.getAttribute('data-url-alerta-entregador'), 'POST', {
          entregador_id: entregadorId, texto: texto,
          pedido_id: pedidoId, origem_ref: codigo
        }).then(function (json) {
          avisarAlerta(json.mensagem || 'Alerta enviado.', false);
          document.getElementById('pm-ped-alerta-texto').value = '';
          carregarHistorico();
        }).catch(function (e) { avisarAlerta(e.message, true); })
          .then(function () {
            var b = document.getElementById('pm-ped-alerta-enviar');
            if (b) b.disabled = false;
          });
      });
  }
  document.querySelectorAll('[data-pm-alerta-entregador]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      abrirAlertaEntregador(btn.getAttribute('data-pedido-id'),
        btn.getAttribute('data-pedido-codigo') || '');
    });
  });
})();
