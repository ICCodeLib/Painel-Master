'use strict';
/* Entregas e Delivery v1.0.2 — tela só apresentação; dados pelo
 * Painel via controller ajax_* da base. POSTs serializados numa fila
 * única com renovação de CSRF em toda resposta e repetição única em
 * 403 sem JSON (guia itens 58/60). Sem style= nem JS inline (CSP).
 * Listas enxutas: 10 resumidos + "Mostrar mais"; detalhe ao abrir. */
(function () {
  if (window.__pmEntregasCarregado) return; window.__pmEntregasCarregado = true;
  var __alerta = document.getElementById('pm-ent-js-alerta'); if (__alerta) __alerta.hidden = true;
  var app = document.getElementById('pm-entregas-app');
  if (!app) return;
  var dados = {};
  try { dados = JSON.parse(document.getElementById('pm-entregas-dados').textContent || '{}'); } catch (e) { dados = {}; }
  var estado = dados.estado || {};
  var config = estado.config || {};
  var usuario = estado.usuario || {};
  /* Permissões vindas do Painel (entregas/config: usuario{admin,
   * pode_operar}; reconferidas lá a cada ação no banco da base).
   * pmEntregas opera o dia; pmEntregasAdmin cadastra entregador,
   * fecha acerto, vê relatórios e regera código. Sem o dado no
   * retorno, a tela mostra tudo e o Painel recusa o que não pode —
   * nunca botão morto por falta de dado. */
  var temUsuario = usuario.admin != null || usuario.pode_operar != null;
  var PODE = {
    operar: !temUsuario || !!usuario.admin || !!usuario.pode_operar,
    admin: !temUsuario || !!usuario.admin
  };
  var entregadores = Array.isArray(estado.entregadores) ? estado.entregadores : [];
  var csrfName = app.dataset.csrfName || '';
  var csrfHash = app.dataset.csrfHash || '';
  var fila = Promise.resolve();
  var LIMITE = 10;

  function esc(v) {
    return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function moeda(v) {
    return 'R$ ' + Number(v || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }
  function num(v) {
    var n = parseFloat(String(v == null ? '' : v).replace(',', '.'));
    return isNaN(n) ? 0 : n;
  }
  function dataBr(v) {
    if (!v) return '—';
    var p = String(v).slice(0, 10).split('-');
    var hora = String(v).length > 10 ? ' ' + String(v).slice(11, 16) : '';
    return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] + hora : String(v);
  }
  function uuid() {
    if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
    return 'ent-' + Date.now() + '-' + Math.random().toString(16).slice(2);
  }
  function feedback(msg, tipo) {
    // Erro não deixa "Carregando…" para sempre (1.8.0m).
    if (msg && tipo === 'err') {
      document.querySelectorAll('*').forEach(function (el) {
        if (!el.children.length && /^Carregando/.test(el.textContent.trim())) el.textContent = msg;
      });
    }
    var el = document.getElementById('pm-ent-feedback');
    if (!el) return;
    el.hidden = !msg;
    el.className = 'pm-ent-alert pm-ent-alert-' + (tipo || 'ok');
    el.textContent = msg || '';
    if (msg) el.scrollIntoView({ block: 'nearest' });
  }
  function avisos(lista) {
    if (lista && lista.length) feedback(lista.join(' '), 'warn');
  }
  var STATUS = {
    aguardando: ['Aguardando', 'warn'],
    atribuida: ['Atribuída', 'info'],
    a_caminho: ['A caminho', 'info'],
    entregue: ['Entregue', 'ok'],
    nao_entregue: ['Não entregue', 'err'],
    cancelada: ['Cancelada', 'err']
  };
  function badgeStatus(status) {
    var m = STATUS[status] || [status || '—', ''];
    return '<span class="pm-ent-badge' + (m[1] ? ' pm-ent-badge-' + m[1] : '') + '">' + esc(m[0]) + '</span>';
  }
  var PLATAFORMA = { uber: 'Uber', '99': '99', ifood: 'iFood', outro: 'Outro' };
  var ORIGEM = { avulsa: 'Avulsa', venda: 'Venda', os: 'OS', pdv: 'PDV', pedido: 'Pedido', troca: 'Troca', compra: 'Compra' };
  function ehRetirada(e) { return e && e.modalidade === 'retirada'; }
  function ehColeta(e) { return e && e.modalidade === 'coleta'; }
  function seloModalidade(e) {
    if (ehColeta(e)) return '<span class="pm-ent-badge pm-ent-badge-warn">COLETA</span>';
    return ehRetirada(e)
      ? '<span class="pm-ent-badge pm-ent-badge-warn">Retirada</span>'
      : '<span class="pm-ent-badge pm-ent-badge-info">Entrega</span>';
  }
  function destinoColeta(e) {
    if (!ehColeta(e)) return '';
    if (e.coleta_destino_tipo === 'fornecedor') {
      return 'Destino: fornecedor' + (e.coleta_destino_nome ? ' ' + e.coleta_destino_nome : '')
        + (e.coleta_destino_endereco ? ' · ' + e.coleta_destino_endereco : '');
    }
    return 'Destino: loja' + (e.coleta_destino_nome ? ' ' + e.coleta_destino_nome : '');
  }
  /* Externo é só App + Valor (sem nome/telefone/placa/corrida). */
  function appExterno(e) {
    if (!e) return '';
    var app = e.externo_app || e.plataforma || e.app_externo || '';
    return PLATAFORMA[app] || app || '';
  }
  function valorExterno(e) {
    if (!e) return null;
    var v = e.externo_valor != null ? e.externo_valor
      : (e.valor_externo != null ? e.valor_externo
      : (e.valor_padrao != null ? e.valor_padrao : e.valor));
    return v == null || v === '' ? null : num(v);
  }
  function rotuloExterno(e) {
    var app = appExterno(e);
    if (!app) return '';
    var v = valorExterno(e);
    return app + (v != null ? ' · ' + moeda(v) : '');
  }
  function seloViagem(e) {
    return e && e.viagem_codigo
      ? ' <span class="pm-ent-badge">Viagem ' + esc(e.viagem_codigo) + '</span>' : '';
  }
  function seloEntregador(e) {
    if (!e || e.tipo !== 'externo') return '';
    return ' <span class="pm-ent-badge pm-ent-badge-info">' + esc(rotuloExterno(e) || 'Externo') + '</span>';
  }
  function seloTroco(e) {
    if (!e || num(e.troco_a_levar) <= 0) return '';
    var confirmado = e.troco_status === 'confirmado' || e.troco_confirmado;
    return ' <span class="pm-ent-badge pm-ent-badge-' + (confirmado ? 'ok' : 'warn') + '">'
      + 'Troco ' + moeda(e.troco_a_levar) + (confirmado ? ' confirmado' : ' pendente') + '</span>';
  }
  function rotuloMaquininha(e) {
    if (!e || (!e.maquininha_codigo && !e.maquininha_empresa)) return '';
    return 'Maquininha ' + [e.maquininha_codigo, e.maquininha_empresa].filter(Boolean).join(' · ');
  }
  function rotuloEntregador(e) {
    if (e.tipo === 'externo') return rotuloExterno(e) || 'Externo';
    var extra = [];
    if (e.veiculo) extra.push(e.veiculo);
    if (e.disponibilidade && e.disponibilidade !== 'disponivel') extra.push(e.disponibilidade.replace('_', ' '));
    if (e.entregas_hoje_abertas) extra.push(e.entregas_hoje_abertas + ' aberta(s) hoje');
    return e.nome + (extra.length ? ' (' + extra.join(' · ') + ')' : '');
  }
  function entregadorPorId(id) {
    return entregadores.filter(function (x) { return String(x.id) === String(id); })[0] || null;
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
        if (!json.ok) {
          var e = new Error(json.error || 'Falha na operação. Tente de novo.');
          e.dados = json.data || null;
          throw e;
        }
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
  function qs(params) {
    var partes = [];
    Object.keys(params).forEach(function (k) {
      if (params[k] !== '' && params[k] != null) partes.push(k + '=' + encodeURIComponent(params[k]));
    });
    return partes.length ? '?' + partes.join('&') : '';
  }
  function val(id) {
    var el = document.getElementById(id);
    return el ? el.value : '';
  }

  /* ---------- Modal genérico ---------- */
  /* Todo modal tem X visível no cabeçalho fixo (não some ao rolar),
   * fecha com Esc e clique fora. Se a pessoa já preencheu algo,
   * fechar pelo X/Esc/fora/Cancelar pede confirmação p/ não perder
   * o que digitou; fechar pelo código (sucesso) não pergunta. */
  var modalSujo = false;
  var modalEsc = null;
  function fecharModal() {
    var raiz = document.getElementById('pm-ent-modal-raiz');
    if (raiz) raiz.innerHTML = '';
    modalSujo = false;
    if (modalEsc) { document.removeEventListener('keydown', modalEsc); modalEsc = null; }
  }
  function fecharModalUsuario() {
    if (modalSujo && !window.confirm('Fechar sem salvar? O que você preencheu aqui será perdido.')) return;
    fecharModal();
  }
  function abrirModal(titulo, corpoHtml) {
    var raiz = document.getElementById('pm-ent-modal-raiz');
    fecharModal();
    raiz.innerHTML = '<div class="pm-ent-modal-overlay" data-fechar="1"><div class="pm-ent-modal" role="dialog" aria-modal="true" aria-label="' + esc(titulo) + '">'
      + '<div class="pm-ent-modal-cabecalho"><h3>' + esc(titulo) + '</h3>'
      + '<button type="button" class="pm-ent-modal-x" data-acao="fechar-modal" aria-label="Fechar" title="Fechar">&times;</button></div>'
      + corpoHtml + '</div></div>';
    var modal = raiz.querySelector('.pm-ent-modal');
    modal.addEventListener('input', function () { modalSujo = true; });
    modal.addEventListener('change', function () { modalSujo = true; });
    raiz.querySelector('[data-fechar]').addEventListener('click', function (ev) {
      if (ev.target === ev.currentTarget) fecharModalUsuario();
    });
    raiz.querySelectorAll('[data-acao="fechar-modal"]').forEach(function (btn) {
      btn.addEventListener('click', fecharModalUsuario);
    });
    modalEsc = function (ev) {
      if (ev.key !== 'Escape') return;
      /* Autocompletar aberto: o primeiro Esc fecha só as sugestões. */
      if (ev.target && ev.target.closest && ev.target.closest('[aria-expanded="true"]')) return;
      fecharModalUsuario();
    };
    document.addEventListener('keydown', modalEsc);
    return modal;
  }

  /* ---------- Permissões na tela (Painel reconfere) ---------- */
  app.querySelectorAll('[data-requer]').forEach(function (el) {
    if (!PODE[el.dataset.requer]) el.hidden = true;
  });

  /* ---------- Abas ---------- */
  var abaAtual = 'entregas';
  var abaCarregada = { entregas: true };
  function mostrarAba(nome) {
    abaAtual = nome;
    if (nome === 'mapa') iniciarMapa(); else pararMapa();
    app.querySelectorAll('.pm-ent-tab').forEach(function (t) {
      t.classList.toggle('active', t.dataset.aba === nome);
    });
    app.querySelectorAll('.pm-ent-secao').forEach(function (s) {
      s.hidden = s.dataset.secao !== nome;
    });
    atualizarAvisoMensagens();
    if (nome === 'mensagens') carregarMensagens();
    if (!abaCarregada[nome]) {
      abaCarregada[nome] = true;
      if (nome === 'entregas') carregarLista(true);
      if (nome === 'viagens') carregarViagens();
      if (nome === 'entregadores') { carregarEntregadores(); carregarAlertas(); }
      if (nome === 'rota') preencherSelectsEntregadores();
    }
  }
  app.querySelectorAll('.pm-ent-tab').forEach(function (t) {
    t.addEventListener('click', function () { mostrarAba(t.dataset.aba); });
  });
  // Copiar link do APK (separado do Baixar APK): copia o mesmo
  // endereço do botão de baixar — o identificado da loja quando
  // existe (baixar_apk?base=), senão o arquivo da base.
  app.querySelectorAll('.pm-ent-btn-copiar-apk').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var url = btn.dataset.apkUrl || '';
      if (!url) { feedback('Link do APK indisponível.', 'err'); return; }
      var copiado = function () { feedback('Link copiado.', 'ok'); };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(url).then(copiado, function () {
          feedback(url, 'warn');
        });
      } else {
        var ta = document.createElement('textarea');
        ta.value = url; ta.setAttribute('readonly', '');
        ta.style.position = 'fixed'; ta.style.opacity = '0';
        document.body.appendChild(ta); ta.select();
        try { document.execCommand('copy'); copiado(); }
        catch (e) { feedback(url, 'warn'); }
        ta.remove();
      }
    });
  });
  var btnMapa = document.getElementById('pm-ent-btn-mapa');
  if (btnMapa) btnMapa.addEventListener('click', function () {
    mostrarAba('mapa');
    var secao = app.querySelector('[data-secao="mapa"]');
    if (secao && secao.scrollIntoView) secao.scrollIntoView({ behavior: 'smooth', block: 'start' });
  });

  /* ---------- Card resumido de entrega ---------- */
  function enderecoCurto(e) {
    return e.endereco_completo || [e.endereco, e.numero, e.bairro].filter(Boolean).join(' — ');
  }
  function acoesEntregaHtml(e) {
    var retirada = ehRetirada(e);
    var coleta = ehColeta(e);
    var html = '<div class="pm-ent-acoes">';
    html += '<button type="button" class="pm-ent-btn pm-ent-btn-sm" data-acao="detalhe" data-id="' + esc(e.id) + '">Abrir</button>';
    if (!retirada && PODE.operar && (e.status === 'aguardando' || e.status === 'atribuida' || e.status === 'nao_entregue')) {
      html += '<button type="button" class="pm-ent-btn pm-ent-btn-sm" data-acao="atribuir" data-id="' + esc(e.id) + '">'
        + (e.entregador_id ? 'Trocar entregador' : 'Atribuir') + '</button>';
    }
    if (!retirada && PODE.operar && e.status === 'atribuida') {
      html += '<button type="button" class="pm-ent-btn pm-ent-btn-sm pm-ent-btn-primary" data-acao="status" data-status="a_caminho" data-id="' + esc(e.id) + '"'
        + (num(e.troco_a_levar) > 0 && e.troco_status !== 'confirmado'
          ? ' data-troco-pendente="' + esc(e.troco_a_levar) + '"' : '')
        + '>' + (coleta ? 'Saiu p/ coleta' : 'Saiu p/ entrega') + '</button>';
    }
    if (!retirada && PODE.operar && num(e.troco_a_levar) > 0
        && e.troco_status !== 'confirmado'
        && (e.status === 'atribuida' || e.status === 'aguardando')) {
      html += '<button type="button" class="pm-ent-btn pm-ent-btn-sm" data-acao="troco-confirmar" data-troco-valor="' + esc(e.troco_a_levar) + '" data-id="' + esc(e.id) + '">Confirmar troco ' + moeda(e.troco_a_levar) + '</button>';
    }
    if (PODE.operar && (retirada
        ? (e.status === 'aguardando' || e.status === 'atribuida' || e.status === 'a_caminho')
        : (e.status === 'a_caminho' || e.status === 'atribuida'))) {
      html += '<button type="button" class="pm-ent-btn pm-ent-btn-sm pm-ent-btn-primary" data-acao="entregar" data-modalidade="' + esc(e.modalidade || 'entrega') + '" data-id="' + esc(e.id) + '" data-valor="' + esc(e.valor_a_receber || 0) + '">'
        + (retirada ? 'Retirado' : (coleta ? 'Coletado' : 'Entregue')) + '</button>'
        + (retirada ? '' : '<button type="button" class="pm-ent-btn pm-ent-btn-sm" data-acao="nao-entregue" data-id="' + esc(e.id) + '">'
          + (coleta ? 'Não coletado' : 'Não entregue') + '</button>');
    }
    if (PODE.operar && e.status === 'nao_entregue') {
      html += '<button type="button" class="pm-ent-btn pm-ent-btn-sm pm-ent-btn-primary" data-acao="nova-tentativa" data-id="' + esc(e.id) + '">Nova tentativa</button>';
    }
    if (PODE.operar && !retirada && e.status !== 'cancelada') {
      html += '<button type="button" class="pm-ent-btn pm-ent-btn-sm" data-acao="rastreio" data-id="' + esc(e.id) + '">Link rastreio</button>'
        + '<button type="button" class="pm-ent-btn pm-ent-btn-sm" data-acao="geocodificar" data-id="' + esc(e.id) + '">Distância/taxa pelo mapa</button>';
    }
    if (e.cliente_telefone) {
      /* Retirada usa tipo "saiu": o Painel troca pelo template de retirada. */
      var tipoWa = e.status === 'entregue' ? 'entregue'
        : (retirada || e.status === 'a_caminho' ? 'saiu' : 'codigo');
      html += '<button type="button" class="pm-ent-btn pm-ent-btn-sm" data-acao="whatsapp" data-tipo="' + tipoWa + '" data-id="' + esc(e.id) + '">WhatsApp</button>';
    }
    return html + '</div>';
  }
  function cardEntregaHtml(e, arrastavel) {
    var retirada = ehRetirada(e);
    var coleta = ehColeta(e);
    var receber = num(e.valor_a_receber) > 0
      ? '<p><strong>Receber ' + moeda(e.valor_a_receber) + '</strong></p>' : '';
    var entregador = e.entregador_id ? entregadorPorId(e.entregador_id) : null;
    var externoTxt = rotuloExterno(e) || (entregador && entregador.tipo === 'externo' ? rotuloExterno(entregador) : '');
    var linha = retirada
      ? (e.prazo ? 'Prazo ' + esc(dataBr(e.prazo)) : '')
      : (coleta ? esc(destinoColeta(e)) + (externoTxt ? ' · ' + esc(externoTxt) : (e.entregador_nome ? ' · ' + esc(e.entregador_nome) : ''))
          : 'Taxa ' + moeda(e.taxa_entrega)
            + (externoTxt ? ' · ' + esc(externoTxt) : (e.entregador_nome ? ' · ' + esc(e.entregador_nome) + seloEntregador(entregador) : '')))
        + (e.prazo ? ' · prazo ' + esc(dataBr(e.prazo)) : '');
    return '<article class="pm-ent-entrega" data-entrega-id="' + esc(e.id) + '" data-modalidade="' + esc(e.modalidade || 'entrega') + '"'
      + (arrastavel ? ' draggable="true"' : '') + '>'
      + '<h5>' + esc(e.codigo || ('#' + e.id)) + ' · ' + esc(e.cliente_nome || 'Cliente')
      + (e.atrasada ? ' <span class="pm-ent-badge pm-ent-badge-err">Atrasada</span>' : '') + '</h5>'
      + '<p>' + seloModalidade(e) + seloViagem(e) + seloTroco(e) + '</p>'
      + (!retirada && enderecoCurto(e) ? '<p>' + esc(enderecoCurto(e)) + '</p>' : '')
      + receber
      + (linha ? '<p>' + linha + '</p>' : '')
      + acoesEntregaHtml(e)
      + '</article>';
  }

  /* ---------- Kanban ---------- */
  /* Backend: colunas[] {status, rotulo, total, valor_a_receber, cards[]}. */
  function renderQuadro(data) {
    var el = document.getElementById('pm-ent-kanban');
    var colunas = Array.isArray(data.colunas) ? data.colunas : [];
    el.innerHTML = colunas.map(function (c) {
      var itens = c.cards || [];
      return '<div class="pm-ent-coluna" data-coluna="' + esc(c.status) + '">'
        + '<h4>' + esc(c.rotulo || c.status) + ' <span class="pm-ent-contador">' + esc(c.total != null ? c.total : itens.length) + '</span></h4>'
        + (num(c.valor_a_receber) > 0 ? '<p class="pm-ent-muted">Receber ' + moeda(c.valor_a_receber) + '</p>' : '')
        + (itens.length
          ? itens.map(function (e) { return cardEntregaHtml(e, true); }).join('')
          : '<div class="pm-ent-vazia">Nada aqui.</div>')
        + '</div>';
    }).join('') || '<div class="pm-ent-vazia">Sem entregas neste dia.</div>';
    ligarArrastar(el);
  }
  function carregarQuadro() {
    get(app.dataset.urlQuadro + qs({ data: val('pm-ent-kanban-data') }))
      .then(renderQuadro)
      .catch(function (e) { feedback(e.message, 'err'); });
  }
  /* Arrastar é opcional: soltar numa coluna chama a MESMA ação dos
   * botões (atribuir/entregar/não entregue abrem o modal da ação).
   * Cancelada não é destino de arrastar: cancelar pede motivo no detalhe. */
  function ligarArrastar(el) {
    el.querySelectorAll('[draggable="true"]').forEach(function (card) {
      card.addEventListener('dragstart', function (ev) {
        ev.dataTransfer.setData('text/plain', card.dataset.entregaId);
        ev.dataTransfer.effectAllowed = 'move';
      });
    });
    el.querySelectorAll('.pm-ent-coluna').forEach(function (col) {
      col.addEventListener('dragover', function (ev) {
        ev.preventDefault();
        col.classList.add('pm-ent-drop');
      });
      col.addEventListener('dragleave', function () { col.classList.remove('pm-ent-drop'); });
      col.addEventListener('drop', function (ev) {
        ev.preventDefault();
        col.classList.remove('pm-ent-drop');
        var id = ev.dataTransfer.getData('text/plain');
        if (!id) return;
        var destino = col.dataset.coluna;
        var card = el.querySelector('[data-entrega-id="' + id + '"]');
        if (card && card.dataset.modalidade === 'retirada'
            && (destino === 'atribuida' || destino === 'a_caminho')) {
          feedback('Retirada não tem entregador nem saída: confirme com "Retirado".', 'warn');
          return;
        }
        if (destino === 'aguardando') mudarStatus(id, 'aguardando', {});
        else if (destino === 'atribuida') modalAtribuir(id);
        else if (destino === 'a_caminho') mudarStatus(id, 'a_caminho', {});
        else if (destino === 'entregue') modalEntregar(id, null, card ? card.dataset.modalidade : 'entrega');
        else if (destino === 'nao_entregue') modalNaoEntregue(id);
      });
    });
  }
  document.getElementById('pm-ent-btn-kanban-atualizar').addEventListener('click', carregarQuadro);
  document.getElementById('pm-ent-kanban-data').addEventListener('change', carregarQuadro);
  /* Quadro no topo, sem aba/botão Kanban: setinha embaixo oculta/expande. */
  (function () {
    var seta = document.getElementById('pm-ent-kanban-seta');
    var corpo = document.getElementById('pm-ent-kanban-corpo');
    if (!seta || !corpo) return;
    function aplicar(oculto) {
      corpo.hidden = oculto;
      seta.setAttribute('aria-expanded', oculto ? 'false' : 'true');
      var rotulo = (oculto ? 'Mostrar' : 'Ocultar') + ' quadro do dia';
      seta.title = rotulo;
      seta.setAttribute('aria-label', rotulo);
      seta.querySelector('span').textContent = oculto ? '⌄' : '⌃';
    }
    var salvo = false;
    try { salvo = window.localStorage.getItem('pm-ent-kanban-oculto') === '1'; } catch (e) { salvo = false; }
    aplicar(salvo);
    seta.addEventListener('click', function () {
      var oculto = !corpo.hidden;
      aplicar(oculto);
      try { window.localStorage.setItem('pm-ent-kanban-oculto', oculto ? '1' : '0'); } catch (e) {}
      if (!oculto) carregarQuadro();
    });
  })();

  /* ---------- Ações de status / comprovante ---------- */
  function recarregarAbaAtual() {
    carregarQuadro();
    if (abaAtual === 'entregas') carregarLista(true);
    if (abaAtual === 'viagens') carregarViagens();
    if (abaAtual === 'rota') carregarRota();
  }
  function mudarStatus(id, status, extra) {
    var payload = Object.assign({ id: Number(id), status: status }, extra || {});
    return post(app.dataset.urlStatus, payload).then(function (data) {
      feedback('Entrega ' + (STATUS[status] ? STATUS[status][0].toLowerCase() : status) + '.'
                + ((data.avisos || []).length ? ' ' + data.avisos.join(' ') : ''),
        (data.avisos || []).length ? 'warn' : 'ok');
      fecharModal();
      recarregarAbaAtual();
      return data;
    }).catch(function (e) { feedback(e.message, 'err'); throw e; });
  }
  function modalAtribuir(id) {
    var opcoes = entregadores.filter(function (e) { return e.ativo !== false && Number(e.ativo) !== 0; })
      .map(function (e) {
        return '<option value="' + esc(e.id) + '">' + esc(rotuloEntregador(e)) + '</option>';
      }).join('');
    var modal = abrirModal('Atribuir entregador',
      '<div class="pm-ent-form">'
      + '<div class="pm-ent-segmentado" role="group" aria-label="Entregador">'
      + '<button type="button" class="pm-ent-seg active" data-atribuir-modo="cadastrado">Cadastrado</button>'
      + '<button type="button" class="pm-ent-seg" data-atribuir-modo="externo">Externo (app)</button></div>'
      + '<div id="pm-ent-atribuir-cadastrado-wrap"><label for="pm-ent-atribuir-entregador">Entregador</label>'
      + '<select id="pm-ent-atribuir-entregador">' + (opcoes || '<option value="">Nenhum entregador ativo</option>') + '</select></div>'
      /* Externo: só App + Valor. */
      + '<div class="pm-ent-grid" id="pm-ent-atribuir-externo-wrap" hidden>'
      + '<div><label for="pm-ent-atribuir-externo-app">App</label>'
      + '<select id="pm-ent-atribuir-externo-app"><option value="uber">Uber</option>'
      + '<option value="99">99</option><option value="ifood">iFood</option>'
      + '<option value="outro">Outro</option></select></div>'
      + campoHtml('pm-ent-atribuir-externo-valor', 'Valor (R$)', 'number', 'min="0" step="0.01" inputmode="decimal"')
      + '</div>'
      + '<div class="pm-ent-actions"><button type="button" class="pm-ent-btn pm-ent-btn-primary" data-acao="confirmar">Atribuir</button>'
      + '<button type="button" class="pm-ent-btn" data-acao="desatribuir">Voltar p/ fila</button>'
      + '<button type="button" class="pm-ent-btn" data-acao="fechar-modal">Cancelar</button></div></div>');
    var atribuirModo = 'cadastrado';
    modal.querySelectorAll('[data-atribuir-modo]').forEach(function (b) {
      b.addEventListener('click', function () {
        atribuirModo = b.dataset.atribuirModo;
        modal.querySelectorAll('[data-atribuir-modo]').forEach(function (x) {
          x.classList.toggle('active', x.dataset.atribuirModo === atribuirModo);
        });
        modal.querySelector('#pm-ent-atribuir-cadastrado-wrap').hidden = atribuirModo === 'externo';
        modal.querySelector('#pm-ent-atribuir-externo-wrap').hidden = atribuirModo !== 'externo';
      });
    });
    function atribuir(entregadorId, extra) {
      post(app.dataset.urlAtribuir, Object.assign(
        { id: Number(id), entregador_id: entregadorId }, extra || {}))
        .then(function (data) {
          feedback(entregadorId ? 'Entrega atribuída.' : 'Entrega voltou para a fila.'
            + ((data.avisos || []).length ? ' ' + data.avisos.join(' ') : ''),
            (data.avisos || []).length ? 'warn' : 'ok');
          fecharModal();
          recarregarAbaAtual();
        }).catch(function (e) { feedback(e.message, 'err'); });
    }
    modal.querySelector('[data-acao="confirmar"]').addEventListener('click', function () {
      if (atribuirModo === 'externo') {
        if (val('pm-ent-atribuir-externo-valor') === '') {
          feedback('Informe o valor do app externo.', 'warn'); return;
        }
        var valorExt = num(val('pm-ent-atribuir-externo-valor'));
        atribuir(null, {
          entregador_tipo: 'externo',
          externo_app: val('pm-ent-atribuir-externo-app'),
          plataforma: val('pm-ent-atribuir-externo-app'),
          externo_valor: valorExt, valor_externo: valorExt, taxa_entrega: valorExt
        });
        return;
      }
      var entregadorId = val('pm-ent-atribuir-entregador');
      if (!entregadorId) { feedback('Selecione um entregador.', 'warn'); return; }
      atribuir(Number(entregadorId));
    });
    modal.querySelector('[data-acao="desatribuir"]').addEventListener('click', function () { atribuir(0); });
  }
  /* Foto do comprovante: reduz no aparelho (máx. 1280px, JPEG) e
   * manda base64 puro + mime; sem foto, segue sem. */
  function lerFoto(input) {
    return new Promise(function (resolve) {
      var arquivo = input && input.files && input.files[0];
      if (!arquivo) { resolve(null); return; }
      var img = new Image();
      var url = URL.createObjectURL(arquivo);
      img.onload = function () {
        URL.revokeObjectURL(url);
        var escala = Math.min(1, 1280 / Math.max(img.width, img.height));
        var canvas = document.createElement('canvas');
        canvas.width = Math.round(img.width * escala);
        canvas.height = Math.round(img.height * escala);
        canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);
        var dataUrl = canvas.toDataURL('image/jpeg', 0.8);
        resolve({ foto_base64: dataUrl.split(',')[1] || '', foto_mime: 'image/jpeg' });
      };
      img.onerror = function () { URL.revokeObjectURL(url); resolve(null); };
      img.src = url;
    });
  }
  function lerFotos(input) {
    var arquivos = input && input.files ? Array.prototype.slice.call(input.files, 0, 6) : [];
    return Promise.all(arquivos.map(function (arquivo) {
      return new Promise(function (resolve) {
        var img = new Image();
        var url = URL.createObjectURL(arquivo);
        img.onload = function () {
          URL.revokeObjectURL(url);
          var escala = Math.min(1, 1280 / Math.max(img.width, img.height));
          var canvas = document.createElement('canvas');
          canvas.width = Math.round(img.width * escala);
          canvas.height = Math.round(img.height * escala);
          canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);
          resolve({ foto_base64: canvas.toDataURL('image/jpeg', 0.8).split(',')[1] || '' });
        };
        img.onerror = function () { URL.revokeObjectURL(url); resolve(null); };
        img.src = url;
      });
    })).then(function (lista) { return lista.filter(Boolean); });
  }
  function ligarAssinatura(canvasId, limparId) {
    var canvas = document.getElementById(canvasId);
    if (!canvas) return;
    var ctx2d = canvas.getContext('2d');
    ctx2d.lineWidth = 2.5; ctx2d.lineCap = 'round'; ctx2d.strokeStyle = '#111';
    var desenhando = false, ultimo = null;
    function posicao(ev) {
      var r = canvas.getBoundingClientRect();
      var toque = ev.touches && ev.touches[0];
      var x = (toque ? toque.clientX : ev.clientX) - r.left;
      var y = (toque ? toque.clientY : ev.clientY) - r.top;
      return { x: x * canvas.width / r.width, y: y * canvas.height / r.height };
    }
    canvas.addEventListener('pointerdown', function (ev) {
      desenhando = true; ultimo = posicao(ev); canvas.dataset.desenhou = '1';
      ev.preventDefault();
    });
    canvas.addEventListener('pointermove', function (ev) {
      if (!desenhando) return;
      var p = posicao(ev);
      ctx2d.beginPath(); ctx2d.moveTo(ultimo.x, ultimo.y);
      ctx2d.lineTo(p.x, p.y); ctx2d.stroke();
      ultimo = p; ev.preventDefault();
    });
    ['pointerup', 'pointerleave', 'pointercancel'].forEach(function (nome) {
      canvas.addEventListener(nome, function () { desenhando = false; });
    });
    var btnLimpar = document.getElementById(limparId);
    if (btnLimpar) btnLimpar.addEventListener('click', function () {
      ctx2d.clearRect(0, 0, canvas.width, canvas.height);
      delete canvas.dataset.desenhou;
    });
  }
  function assinaturaDataUrl(canvasId) {
    var canvas = document.getElementById(canvasId);
    return canvas && canvas.dataset.desenhou ? canvas.toDataURL('image/png') : '';
  }
  function modalEntregar(id, valorAReceber, modalidade) {
    var retirada = modalidade === 'retirada';
    var coleta = modalidade === 'coleta';
    var exigeCodigo = !!config.exigir_codigo_confirmacao;
    var assinaturaAtiva = config.assinatura_ativa !== false
      && config.assinatura_ativa !== 0 && config.assinatura_ativa !== '0';
    var exigeAssinatura = assinaturaAtiva && !!config.exigir_assinatura;
    var exigeFoto = !!config.exigir_foto;
    var comprovantes = [];
    if (exigeCodigo) comprovantes.push('código');
    if (exigeFoto) comprovantes.push('foto');
    if (exigeAssinatura) comprovantes.push('assinatura/nome');
    var notaComprovante = comprovantes.length
      ? '<p class="pm-ent-muted">Basta um comprovante: ' + comprovantes.join(' ou ') + '.</p>' : '';
    var devido = num(valorAReceber);
    var modal = abrirModal(retirada ? 'Confirmar retirada' : (coleta ? 'Confirmar coleta' : 'Confirmar entrega'),
      '<div class="pm-ent-form">' + notaComprovante
      + '<div><label for="pm-ent-recebido-por">' + (retirada ? 'Quem retirou' : (coleta ? 'Quem entregou' : 'Quem recebeu')) + '</label>'
      + '<input id="pm-ent-recebido-por" type="text" autocomplete="off" placeholder="' + (retirada ? 'Nome de quem retirou' : (coleta ? 'Nome de quem entregou' : 'Nome de quem recebeu')) + '" /></div>'
      + '<div><label for="pm-ent-codigo-confirmacao">Código de confirmação</label>'
      + '<input id="pm-ent-codigo-confirmacao" type="text" inputmode="numeric" autocomplete="off" placeholder="Código informado ao cliente" /></div>'
      + '<div class="pm-ent-grid">'
      + '<div><label for="pm-ent-forma-recebimento">Recebimento</label>'
      + '<select id="pm-ent-forma-recebimento">'
      + (devido > 0
        ? '<option value="dinheiro">Dinheiro</option><option value="pix">Pix</option><option value="cartao">Cartão</option><option value="crediario">Crediário</option><option value="sem_cobranca">Sem cobrança</option>'
        : '<option value="sem_cobranca">Sem cobrança (já pago)</option><option value="dinheiro">Dinheiro</option><option value="pix">Pix</option><option value="cartao">Cartão</option><option value="crediario">Crediário</option>')
      + '</select></div>'
      + '<div><label for="pm-ent-valor-recebido">Valor recebido (R$)</label>'
      + '<input id="pm-ent-valor-recebido" type="number" min="0" step="0.01" value="' + esc(devido ? devido.toFixed(2) : '') + '" placeholder="0,00" /></div>'
      + '<div><label for="pm-ent-troco-para">Troco para (R$)</label>'
      + '<input id="pm-ent-troco-para" type="number" min="0" step="0.01" placeholder="Ex.: 100,00" /></div>'
      + '</div>'
      + '<div><label for="pm-ent-foto">Fotos do comprovante</label>'
      + '<input id="pm-ent-foto" type="file" accept="image/*" capture="environment" multiple /></div>'
      + (assinaturaAtiva
        ? '<div><label>Assinatura (desenhe)</label>'
          + '<canvas id="pm-ent-assinatura" width="520" height="160" class="pm-ent-assinatura"></canvas>'
          + '<button type="button" class="pm-ent-btn pm-ent-btn-sm" id="pm-ent-assinatura-limpar">Limpar assinatura</button></div>'
        : '')
      + '<div class="pm-ent-actions"><button type="button" class="pm-ent-btn pm-ent-btn-primary" data-acao="confirmar">' + (retirada ? 'Retirado' : (coleta ? 'Coletado' : 'Confirmar entrega')) + '</button>'
      + '<button type="button" class="pm-ent-btn" data-acao="fechar-modal">Cancelar</button></div></div>');
    if (assinaturaAtiva) ligarAssinatura('pm-ent-assinatura', 'pm-ent-assinatura-limpar');
    modal.querySelector('[data-acao="confirmar"]').addEventListener('click', function () {
      var codigo = val('pm-ent-codigo-confirmacao').trim();
      var recebidoPor = val('pm-ent-recebido-por').trim();
      lerFotos(document.getElementById('pm-ent-foto')).then(function (fotosLidas) {
        var foto = fotosLidas[0] || null;
        var desenhoPrevio = assinaturaDataUrl('pm-ent-assinatura');
        var temComprovante = (exigeCodigo && codigo) || (exigeFoto && foto)
          || (exigeAssinatura && (recebidoPor || desenhoPrevio));
        if (comprovantes.length && !temComprovante) {
          feedback('Para concluir, informe pelo menos um: ' + comprovantes.join(' ou ') + '.', 'warn');
          return;
        }
        var payload = Object.assign({
          id: Number(id),
          codigo: codigo,
          recebido_por: recebidoPor,
          assinatura_nome: recebidoPor,
          forma_recebimento: val('pm-ent-forma-recebimento')
        }, foto || {});
        if (fotosLidas.length > 1) payload.fotos = fotosLidas.slice(1);
        var desenho = assinaturaDataUrl('pm-ent-assinatura');
        if (desenho) payload.assinatura_desenho = desenho;
        if (val('pm-ent-valor-recebido') !== '') payload.valor_recebido = num(val('pm-ent-valor-recebido'));
        if (val('pm-ent-troco-para') !== '') payload.troco_para = num(val('pm-ent-troco-para'));
        post(app.dataset.urlConfirmar, payload).then(function (data) {
          var e = data.entrega || {};
          feedback(retirada ? 'Retirada confirmada' : (coleta ? 'Coleta confirmada' : 'Entrega confirmada')
            + (num(e.troco) > 0 ? ' · troco ' + moeda(e.troco) : '')
                        + ((data.avisos || []).length ? ' ' + data.avisos.join(' ') : ''),
            (data.avisos || []).length ? 'warn' : 'ok');
          fecharModal();
          recarregarAbaAtual();
        }).catch(function (e) { feedback(e.message, 'err'); });
      });
    });
  }
  function modalNaoEntregue(id) {
    var modal = abrirModal('Não entregue',
      '<div class="pm-ent-form"><div><label for="pm-ent-motivo">Motivo (obrigatório)</label>'
      + '<select id="pm-ent-motivo"><option value="Cliente ausente">Cliente ausente</option>'
      + '<option value="Endereço não localizado">Endereço não localizado</option>'
      + '<option value="Cliente recusou">Cliente recusou</option>'
      + '<option value="Outro">Outro</option></select></div>'
      + '<div><label for="pm-ent-motivo-detalhe">Detalhe (opcional)</label>'
      + '<input id="pm-ent-motivo-detalhe" type="text" autocomplete="off" /></div>'
      + '<div class="pm-ent-actions"><button type="button" class="pm-ent-btn pm-ent-btn-primary" data-acao="confirmar">Registrar</button>'
      + '<button type="button" class="pm-ent-btn" data-acao="fechar-modal">Cancelar</button></div></div>');
    modal.querySelector('[data-acao="confirmar"]').addEventListener('click', function () {
      var detalhe = val('pm-ent-motivo-detalhe').trim();
      mudarStatus(id, 'nao_entregue', {
        motivo: val('pm-ent-motivo') + (detalhe ? ' — ' + detalhe : '')
      }).catch(function () { /* feedback já mostrado */ });
    });
  }
  function abrirWhatsapp(id, tipo) {
    get(app.dataset.urlWhatsapp + qs({ id: id, tipo: tipo || 'saiu' })).then(function (data) {
      var wa = data.whatsapp || {};
      var url = wa.link || data.url || '';
      if (!url) { feedback('Sem link de WhatsApp.', 'warn'); return; }
      window.open(url, '_blank', 'noopener');
    }).catch(function (e) { feedback(e.message, 'err'); });
  }

  /* Cliques nas ações dos cards/linhas (delegação). */
  app.addEventListener('click', function (ev) {
    var btn = ev.target.closest('[data-acao]');
    if (!btn || btn.dataset.acao === 'fechar-modal') return;
    var id = btn.dataset.id;
    if (btn.dataset.acao === 'detalhe') abrirDetalhe(id);
    else if (btn.dataset.acao === 'atribuir') modalAtribuir(id);
    else if (btn.dataset.acao === 'troco-confirmar') {
      if (!window.confirm('O entregador saiu com o troco de ' + moeda(btn.dataset.trocoValor) + '?')) return;
      post(app.dataset.urlTrocoConfirmar, { id: Number(id), valor: num(btn.dataset.trocoValor) })
        .then(function (data) {
          feedback((data.avisos || ['Troco confirmado.']).join(' '), 'ok');
          recarregarAbaAtual();
        }).catch(function (e) { feedback(e.message, 'err'); });
    } else if (btn.dataset.acao === 'status') {
      if (btn.dataset.status === 'a_caminho' && btn.dataset.trocoPendente) {
        if (!window.confirm('Confirme o troco de ' + moeda(btn.dataset.trocoPendente)
            + ': o entregador saiu com ele?')) {
          feedback('Confirme o troco antes de marcar que saiu.', 'warn');
          return;
        }
        post(app.dataset.urlTrocoConfirmar, { id: Number(id), valor: num(btn.dataset.trocoPendente) })
          .then(function () { return mudarStatus(id, 'a_caminho', {}); })
          .catch(function (e) { feedback(e.message, 'err'); });
      } else {
        mudarStatus(id, btn.dataset.status, {}).catch(function () {});
      }
    }
    else if (btn.dataset.acao === 'entregar') modalEntregar(id, btn.dataset.valor, btn.dataset.modalidade);
    else if (btn.dataset.acao === 'nao-entregue') modalNaoEntregue(id);
    else if (btn.dataset.acao === 'whatsapp') abrirWhatsapp(id, btn.dataset.tipo);
    else if (btn.dataset.acao === 'nova-tentativa') {
      var prazoNt = window.prompt('Novo prazo (AAAA-MM-DD HH:MM) ou vazio p/ manter:', '');
      if (prazoNt === null) return;
      post(app.dataset.urlNovaTentativa, { id: Number(id), prazo: prazoNt.trim() })
        .then(function (data) {
          feedback((data.avisos || ['Nova tentativa reagendada.']).join(' '), 'ok');
          recarregarAbaAtual();
        }).catch(function (e) { feedback(e.message, 'err'); });
    } else if (btn.dataset.acao === 'rastreio') {
      post(app.dataset.urlRastreioGerar, { id: Number(id) }).then(function (data) {
        var link = data.rastreio_link || '';
        if (navigator.clipboard && link) navigator.clipboard.writeText(link);
        window.prompt('Link de rastreio do cliente (copiado):', link);
      }).catch(function (e) { feedback(e.message, 'err'); });
    } else if (btn.dataset.acao === 'geocodificar') {
      feedback('Localizando endereço no mapa gratuito…', 'warn');
      post(app.dataset.urlGeocodificar, { id: Number(id) }).then(function (data) {
        feedback('Distância da loja ~' + (data.distancia_km != null ? data.distancia_km : '?')
          + ' km' + (data.taxa ? ' · taxa ' + moeda(data.taxa.taxa) : '')
          + '. ' + (data.limite || ''), 'ok');
        recarregarAbaAtual();
      }).catch(function (e) { feedback(e.message, 'err'); });
    }
  });

  /* ---------- Lista de entregas (enxuta: 10 + mostrar mais) ----------
   * Backend não pagina por offset: "Mostrar mais" pede limite maior
   * e redesenha; some quando volta menos que o limite pedido. */
  var listaLimite = LIMITE;
  function linhaEntregaHtml(e) {
    return '<tr><td>' + esc(e.codigo || ('#' + e.id)) + '<br>' + seloModalidade(e) + seloViagem(e) + '</td>'
      + '<td>' + esc(e.cliente_nome || '—') + (!ehRetirada(e) && e.bairro ? '<br><small>' + esc(e.bairro) + '</small>' : '')
      + (ehColeta(e) ? '<br><small>' + esc(destinoColeta(e)) + '</small>' : '') + seloTroco(e) + '</td>'
      + '<td>' + badgeStatus(e.status) + (e.atrasada ? ' <span class="pm-ent-badge pm-ent-badge-err">Atrasada</span>' : '') + '</td>'
      + '<td>' + (ehRetirada(e) ? '—' : esc(rotuloExterno(e) || e.entregador_nome || '—') + seloEntregador(entregadorPorId(e.entregador_id))) + '</td>'
      + '<td class="pm-ent-num">' + (ehRetirada(e) ? '—' : moeda(valorExterno(e) != null ? valorExterno(e) : e.taxa_entrega)) + '</td>'
      + '<td class="pm-ent-num">' + (num(e.valor_a_receber) > 0 ? moeda(e.valor_a_receber) : '—') + '</td>'
      + '<td>' + esc(dataBr(e.prazo || e.created_at)) + '</td>'
      + '<td><button type="button" class="pm-ent-btn pm-ent-btn-sm" data-acao="detalhe" data-id="' + esc(e.id) + '">Abrir</button></td></tr>';
  }
  function carregarLista(reset) {
    if (reset) listaLimite = LIMITE;
    get(app.dataset.urlListar + qs({
      busca: val('pm-ent-busca').trim(),
      status: val('pm-ent-filtro-status'),
      modalidade: val('pm-ent-filtro-modalidade'),
      data: val('pm-ent-filtro-data'),
      limite: listaLimite
    })).then(function (data) {
      var itens = data.entregas || [];
      var el = document.getElementById('pm-ent-lista');
      el.innerHTML = itens.length
        ? '<div class="pm-ent-tabela-wrap"><table class="pm-ent-tabela"><thead><tr>'
          + '<th>Código</th><th>Cliente</th><th>Status</th><th>Entregador</th>'
          + '<th class="pm-ent-num">Taxa</th><th class="pm-ent-num">Receber</th><th>Prazo</th><th></th>'
          + '</tr></thead><tbody>' + itens.map(linhaEntregaHtml).join('') + '</tbody></table></div>'
        : '<div class="pm-ent-vazia">Nenhuma entrega encontrada.</div>';
      document.getElementById('pm-ent-btn-mais').hidden = !(itens.length >= listaLimite);
    }).catch(function (e) { feedback(e.message, 'err'); });
  }
  document.getElementById('pm-ent-btn-buscar').addEventListener('click', function () { carregarLista(true); });
  document.getElementById('pm-ent-btn-mais').addEventListener('click', function () {
    listaLimite += LIMITE;
    carregarLista(false);
  });

  function copiarTexto(texto) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      return navigator.clipboard.writeText(texto);
    }
    return new Promise(function (resolve, reject) {
      var ta = document.createElement('textarea');
      ta.value = texto;
      ta.setAttribute('readonly', '');
      document.body.appendChild(ta);
      ta.select();
      try { document.execCommand('copy'); resolve(); } catch (err) { reject(err); }
      ta.remove();
    });
  }
  function obterResumoExterno(e) {
    if (e.resumo_externo) return Promise.resolve(String(e.resumo_externo));
    var url = app.dataset.urlResumoExterno
      || (app.dataset.urlDetalhe || '').replace(/ajax_detalhe$/, 'ajax_resumo_externo');
    return get(url + qs({ id: e.id })).then(function (d) {
      return String(d.resumo_externo || (d.entrega || {}).resumo_externo || '');
    });
  }

  /* ---------- Detalhe da entrega ---------- */
  function dadoHtml(rotulo, valor) {
    return '<div class="pm-ent-dado"><small>' + esc(rotulo) + '</small>' + esc(valor == null || valor === '' ? '—' : valor) + '</div>';
  }
  function abrirDetalhe(id) {
    get(app.dataset.urlDetalhe + qs({ id: id })).then(function (data) {
      var e = data.entrega || {};
      var historico = (e.historico || []).map(function (hst) {
        return '<div class="pm-ent-dado">' + esc(hst.detalhe || hst.evento || '')
          + '<small>' + esc(dataBr(hst.created_at)) + (hst.usuario_nome ? ' · ' + esc(hst.usuario_nome) : '') + '</small></div>';
      }).join('');
      var origem = (ORIGEM[e.origem_tipo] || e.origem_tipo || 'Avulsa')
        + (e.origem_id ? ' #' + e.origem_id : (e.origem_ref ? ' ' + e.origem_ref : ''));
      var corpo = '<div class="pm-ent-form">'
        + '<div class="pm-ent-actions">' + badgeStatus(e.status) + seloModalidade(e) + seloViagem(e)
        + (e.atrasada ? '<span class="pm-ent-badge pm-ent-badge-err">Atrasada</span>' : '')
        + (e.codigo_confirmacao ? '<span class="pm-ent-muted">Código do cliente: <strong>' + esc(e.codigo_confirmacao) + '</strong>'
          + (e.codigo_confirmado ? ' (confirmado)' : '') + '</span>' : '')
        + '</div>'
        + '<div class="pm-ent-detalhe-grid">'
        + dadoHtml(ehColeta(e) ? 'Local da coleta' : 'Cliente', e.cliente_nome)
        + dadoHtml('Telefone', e.cliente_telefone)
        + (ehColeta(e) ? dadoHtml('Destino da coleta', destinoColeta(e).replace(/^Destino: /, '')) : '')
        + (ehRetirada(e) ? '' : dadoHtml(ehColeta(e) ? 'Endereço da coleta' : 'Endereço', e.endereco_completo) + dadoHtml('Referência', e.referencia))
        + dadoHtml('Origem', origem)
        + (e.viagem_codigo ? dadoHtml('Viagem', e.viagem_codigo) : '')
        + (ehRetirada(e) ? '' : (rotuloExterno(e)
            ? dadoHtml('Entregador externo (app)', rotuloExterno(e))
            : dadoHtml('Entregador', e.entregador_nome)
              + dadoHtml(ehColeta(e) ? 'Taxa' : 'Taxa de entrega', moeda(e.taxa_entrega) + (e.taxa_origem ? ' (' + e.taxa_origem + ')' : ''))))
        + dadoHtml('Valor a receber', num(e.valor_a_receber) > 0 ? moeda(e.valor_a_receber) : 'Já pago')
        + (num(e.troco_a_levar) > 0 ? dadoHtml('Troco a levar', moeda(e.troco_a_levar)
            + (num(e.troco_para) > 0 ? ' (troco para ' + moeda(e.troco_para) + ')' : '')
            + ' · ' + (e.troco_status === 'confirmado'
              ? 'confirmado' + (e.troco_confirmado_em ? ' em ' + dataBr(e.troco_confirmado_em) : '')
                + (e.troco_confirmado_por ? ' por ' + e.troco_confirmado_por : '')
              : 'pendente — entregador confirma antes de sair')) : '')
        + ((e.entregador_maquininha_codigo || e.entregador_maquininha_empresa)
          ? dadoHtml('Maquininha do entregador',
              [e.entregador_maquininha_codigo, e.entregador_maquininha_empresa].filter(Boolean).join(' · ')) : '')
        + dadoHtml('Prioridade', e.prioridade)
        + dadoHtml('Prazo', dataBr(e.prazo))
        + dadoHtml('Observações', e.observacoes)
        + (e.motivo ? dadoHtml('Motivo', e.motivo) : '')
        + '</div>';
      if (e.status === 'entregue' || e.recebido_por || e.tem_foto) {
        corpo += '<h3>Comprovante</h3><div class="pm-ent-detalhe-grid">'
          + dadoHtml(ehRetirada(e) ? 'Quem retirou' : (ehColeta(e) ? 'Quem entregou' : 'Quem recebeu'), e.recebido_por || e.assinatura_nome)
          + dadoHtml(ehRetirada(e) ? 'Retirado em' : (ehColeta(e) ? 'Coletado em' : 'Entregue em'), dataBr(e.entregue_em))
          + dadoHtml('Recebimento', (e.forma_recebimento || '—')
            + (e.valor_recebido != null ? ' · ' + moeda(e.valor_recebido) : '')
            + (num(e.troco) > 0 ? ' · troco ' + moeda(e.troco) : ''))
          + '</div><div id="pm-ent-comprovante-foto"></div>';
      }
      if (historico) corpo += '<h3>Histórico</h3><div class="pm-ent-form">' + historico + '</div>';
      corpo += '<div class="pm-ent-actions">' + acoesEntregaHtml(e).replace(/<button[^>]*data-acao="detalhe"[^>]*>Abrir<\/button>/, '')
        + (!ehRetirada(e) && e.navegacao && e.navegacao.preferido
          ? '<a class="pm-ent-btn" target="_blank" rel="noopener" href="' + esc(e.navegacao.preferido) + '">Navegar</a>' : '')
        + (PODE.admin && e.status !== 'entregue' && e.status !== 'cancelada'
          ? '<button type="button" class="pm-ent-btn" data-acao="regerar-codigo" data-id="' + esc(e.id) + '">Regerar código</button>' : '')
        + (PODE.operar && e.status !== 'entregue' && e.status !== 'cancelada'
          ? '<button type="button" class="pm-ent-btn" data-acao="cancelar-entrega" data-id="' + esc(e.id) + '">' + (ehRetirada(e) ? 'Cancelar retirada' : (ehColeta(e) ? 'Cancelar coleta' : 'Cancelar entrega')) + '</button>' : '')
        + ((ehColeta(e) || e.resumo_externo)
          ? '<button type="button" class="pm-ent-btn pm-ent-btn-sm" data-acao="copiar-resumo">Copiar resumo</button>'
            + (navigator.share ? '<button type="button" class="pm-ent-btn pm-ent-btn-sm" data-acao="compartilhar-resumo">Compartilhar</button>' : '')
          : '')
        + '<button type="button" class="pm-ent-btn" data-acao="fechar-modal">Fechar</button></div></div>';
      var modal = abrirModal((ehRetirada(e) ? 'Retirada ' : (ehColeta(e) ? 'Coleta ' : 'Entrega ')) + (e.codigo || ('#' + e.id)), corpo);
      var btnCopiarResumo = modal.querySelector('[data-acao="copiar-resumo"]');
      if (btnCopiarResumo) btnCopiarResumo.addEventListener('click', function () {
        obterResumoExterno(e).then(function (texto) {
          if (!texto) { feedback('Resumo indisponível.', 'warn'); return; }
          return copiarTexto(texto).then(function () { feedback('Resumo copiado.', 'ok'); });
        }).catch(function (err) { feedback(err.message || 'Não deu p/ copiar.', 'err'); });
      });
      var btnCompartilhar = modal.querySelector('[data-acao="compartilhar-resumo"]');
      if (btnCompartilhar) btnCompartilhar.addEventListener('click', function () {
        obterResumoExterno(e).then(function (texto) {
          if (texto && navigator.share) return navigator.share({ text: texto });
        }).catch(function () { /* usuário cancelou o compartilhar */ });
      });
      if (e.tem_foto) {
        get(app.dataset.urlComprovante + qs({ id: e.id })).then(function (d) {
          var comp = d.comprovante || {};
          var caixa = modal.querySelector('#pm-ent-comprovante-foto');
          if (caixa && comp.foto_data_uri) {
            caixa.innerHTML = '<img class="pm-ent-foto" alt="Foto do comprovante de entrega" src="' + esc(comp.foto_data_uri) + '" />';
          }
        }).catch(function () { /* foto é complemento do detalhe */ });
      }
      var btnRegerar = modal.querySelector('[data-acao="regerar-codigo"]');
      if (btnRegerar) btnRegerar.addEventListener('click', function () {
        if (!window.confirm('Gerar um novo código? O código atual deixa de valer.')) return;
        post(app.dataset.urlRegerarCodigo, { id: Number(e.id) }).then(function (d) {
          feedback('Novo código: ' + ((d.entrega || {}).codigo_confirmacao || '') + '.', 'warn');
          fecharModal();
          recarregarAbaAtual();
        }).catch(function (err) { feedback(err.message, 'err'); });
      });
      var btnCancelar = modal.querySelector('[data-acao="cancelar-entrega"]');
      if (btnCancelar) btnCancelar.addEventListener('click', function () {
        var motivo = window.prompt('Motivo do cancelamento (obrigatório):', '');
        if (motivo == null) return;
        if (!motivo.trim()) { feedback('Informe o motivo do cancelamento.', 'warn'); return; }
        post(app.dataset.urlCancelar, { id: Number(e.id), motivo: motivo.trim() }).then(function (d) {
          feedback(ehRetirada(e) ? 'Retirada cancelada.' : (ehColeta(e) ? 'Coleta cancelada.' : 'Entrega cancelada.')
            + ((d.avisos || []).length ? ' ' + d.avisos.join(' ') : ''),
            (d.avisos || []).length ? 'warn' : 'ok');
          fecharModal();
          recarregarAbaAtual();
        }).catch(function (err) { feedback(err.message, 'err'); });
      });
    }).catch(function (e) { feedback(e.message, 'err'); });
  }

  /* ---------- Nova entrega ---------- */
  function campoHtml(id, rotulo, tipo, extra) {
    return '<div><label for="' + id + '">' + esc(rotulo) + '</label>'
      + '<input id="' + id + '" type="' + (tipo || 'text') + '" autocomplete="off" ' + (extra || '') + ' /></div>';
  }
  function modalNovaEntrega() {
    var opcoesEntregador = '<option value="">Atribuir depois</option>' + entregadores
      .filter(function (e) { return e.ativo !== false && Number(e.ativo) !== 0; })
      .map(function (e) { return '<option value="' + esc(e.id) + '">' + esc(rotuloEntregador(e)) + '</option>'; }).join('');
    var modal = abrirModal('Nova entrega',
      '<div class="pm-ent-form">'
      + '<div class="pm-ent-segmentado" role="group" aria-label="Modalidade">'
      + '<button type="button" class="pm-ent-seg active" data-modalidade="entrega">Entregar</button>'
      + '<button type="button" class="pm-ent-seg" data-modalidade="retirada">Retirar</button>'
      + '<button type="button" class="pm-ent-seg" data-modalidade="coleta">Coleta</button></div>'
      + '<div id="pm-ent-nova-coleta-wrap" hidden>'
      + '<div class="pm-ent-segmentado" role="group" aria-label="Destino da coleta">'
      + '<button type="button" class="pm-ent-seg active" data-coleta-destino="loja">Destino: Loja</button>'
      + '<button type="button" class="pm-ent-seg" data-coleta-destino="fornecedor">Destino: Fornecedor</button></div>'
      + '<div class="pm-ent-grid" id="pm-ent-nova-fornecedor-wrap" hidden>'
      + campoHtml('pm-ent-nova-coleta-destino-nome', 'Fornecedor (nome)')
      + campoHtml('pm-ent-nova-coleta-destino-endereco', 'Fornecedor (endereço)')
      + '</div></div>'
      + '<div class="pm-ent-grid"><div><label for="pm-ent-nova-origem">Origem</label>'
      + '<select id="pm-ent-nova-origem"><option value="avulsa">Avulsa (manual)</option>'
      + '<option value="venda">Venda</option><option value="os">Ordem de serviço</option>'
      + '<option value="pedido">Pedido</option><option value="troca">Troca</option><option value="compra">Compra</option>'
      + '<option value="pdv">PDV</option></select></div>'
      + '<div id="pm-ent-nova-origem-numero-wrap" hidden><label for="pm-ent-nova-origem-numero" id="pm-ent-nova-origem-numero-label">Número</label>'
      + '<input id="pm-ent-nova-origem-numero" type="number" min="1" step="1" autocomplete="off" placeholder="Ex.: 123" /></div>'
      + '<div id="pm-ent-nova-origem-ref-wrap" hidden><label for="pm-ent-nova-origem-ref">Referência do PDV</label>'
      + '<input id="pm-ent-nova-origem-ref" type="text" autocomplete="off" placeholder="Ex.: cupom 45" /></div></div>'
      + '<div><label for="pm-ent-nova-cliente-busca">Cliente</label>'
      + '<input id="pm-ent-nova-cliente-busca" type="search" autocomplete="off" placeholder="Digite nome, documento ou telefone…" aria-expanded="false" /></div>'
      + '<div id="pm-ent-nova-cliente-resultados"></div>'
      + '<div class="pm-ent-grid">'
      + campoHtml('pm-ent-nova-cliente', 'Cliente (obrigatório)')
      + campoHtml('pm-ent-nova-telefone', 'Telefone / WhatsApp', 'tel')
      + '</div><div class="pm-ent-grid" id="pm-ent-nova-endereco-wrap">'
      + campoHtml('pm-ent-nova-endereco', 'Endereço (obrigatório)')
      + campoHtml('pm-ent-nova-numero', 'Número')
      + campoHtml('pm-ent-nova-complemento', 'Complemento')
      + campoHtml('pm-ent-nova-bairro', 'Bairro')
      + campoHtml('pm-ent-nova-cidade', 'Cidade')
      + campoHtml('pm-ent-nova-cep', 'CEP')
      + campoHtml('pm-ent-nova-referencia', 'Ponto de referência')
      + '</div><div class="pm-ent-grid">'
      + '<div id="pm-ent-nova-valor-wrap">' + campoHtml('pm-ent-nova-valor-receber', 'Valor a receber (R$)', 'number', 'min="0" step="0.01" placeholder="0,00 = já pago"') + '</div>'
      + '<div id="pm-ent-nova-troco-wrap">' + campoHtml('pm-ent-nova-troco-para', 'Troco para (R$)', 'number', 'min="0" step="0.01" placeholder="Ex.: 100,00 (nota do cliente)"') + '</div>'
      + '<div id="pm-ent-nova-distancia-wrap">' + campoHtml('pm-ent-nova-distancia', 'Distância (km)', 'number', 'min="0" step="0.1"') + '</div>'
      + '<div id="pm-ent-nova-taxa-wrap">' + campoHtml('pm-ent-nova-taxa', 'Taxa de entrega (R$)', 'number', 'min="0" step="0.01" placeholder="Automática pelo bairro/distância"') + '</div>'
      + campoHtml('pm-ent-nova-prazo', 'Prazo', 'datetime-local')
      + '<div><label for="pm-ent-nova-prioridade">Prioridade</label>'
      + '<select id="pm-ent-nova-prioridade"><option value="normal">Normal</option>'
      + '<option value="baixa">Baixa</option><option value="alta">Alta</option>'
      + '<option value="urgente">Urgente</option></select></div>'
      + '<div id="pm-ent-nova-entregador-wrap"><label for="pm-ent-nova-entregador">Entregador</label>'
      + '<select id="pm-ent-nova-entregador">' + opcoesEntregador + '</select></div>'
      + '<div id="pm-ent-nova-viagem-wrap" hidden><label for="pm-ent-nova-viagem">Viagem (opcional)</label>'
      + '<select id="pm-ent-nova-viagem"><option value="">Sem viagem</option></select></div>'
      + '</div>'
      + '<div id="pm-ent-nova-externo-wrap">'
      + '<div class="pm-ent-segmentado" role="group" aria-label="Entregador">'
      + '<button type="button" class="pm-ent-seg active" data-entregador-modo="cadastrado">Entregador cadastrado</button>'
      + '<button type="button" class="pm-ent-seg" data-entregador-modo="externo">Externo (app)</button></div>'
      + '<div class="pm-ent-grid" id="pm-ent-nova-externo-campos" hidden>'
      + '<div><label for="pm-ent-nova-externo-app">App</label>'
      + '<select id="pm-ent-nova-externo-app"><option value="uber">Uber</option>'
      + '<option value="99">99</option><option value="ifood">iFood</option>'
      + '<option value="outro">Outro</option></select></div>'
      + campoHtml('pm-ent-nova-externo-valor', 'Valor (R$)', 'number', 'min="0" step="0.01" inputmode="decimal" placeholder="Ex.: 12,00"')
      + '</div></div>'
      + '<div><label for="pm-ent-nova-observacoes">Observações</label>'
      + '<textarea id="pm-ent-nova-observacoes" placeholder="Ex.: levar maquininha, portaria…"></textarea></div>'
      + '<div class="pm-ent-actions"><button type="button" class="pm-ent-btn pm-ent-btn-primary" data-acao="criar">Criar entrega</button>'
      + '<button type="button" class="pm-ent-btn" data-acao="fechar-modal">Cancelar</button></div></div>');
    var clienteSelecionado = null;
    var selOrigem = modal.querySelector('#pm-ent-nova-origem');
    var modalidade = 'entrega';
    var coletaDestino = 'loja';
    var entregadorModo = 'cadastrado';
    function rotuloCampo(idCampo, texto) {
      var lab = modal.querySelector('label[for="' + idCampo + '"]');
      if (lab) lab.textContent = texto;
    }
    function aplicarModalidade() {
      var retirada = modalidade === 'retirada';
      var coleta = modalidade === 'coleta';
      var externo = entregadorModo === 'externo' && !retirada;
      modal.querySelectorAll('[data-modalidade]').forEach(function (b) {
        b.classList.toggle('active', b.dataset.modalidade === modalidade);
      });
      modal.querySelectorAll('[data-coleta-destino]').forEach(function (b) {
        b.classList.toggle('active', b.dataset.coletaDestino === coletaDestino);
      });
      modal.querySelectorAll('[data-entregador-modo]').forEach(function (b) {
        b.classList.toggle('active', b.dataset.entregadorModo === entregadorModo);
      });
      modal.querySelector('#pm-ent-nova-coleta-wrap').hidden = !coleta;
      modal.querySelector('#pm-ent-nova-fornecedor-wrap').hidden =
        !(coleta && coletaDestino === 'fornecedor');
      modal.querySelector('#pm-ent-nova-externo-wrap').hidden = retirada;
      modal.querySelector('#pm-ent-nova-externo-campos').hidden = !externo;
      modal.querySelector('#pm-ent-nova-endereco-wrap').hidden = retirada;
      modal.querySelector('#pm-ent-nova-entregador-wrap').hidden = retirada || externo;
      ['pm-ent-nova-distancia-wrap', 'pm-ent-nova-troco-wrap'].forEach(function (idWrap) {
        modal.querySelector('#' + idWrap).hidden = retirada || coleta;
      });
      modal.querySelector('#pm-ent-nova-taxa-wrap').hidden = retirada || coleta || externo;
      modal.querySelector('#pm-ent-nova-valor-wrap').hidden = coleta;
      var wrapViagem = modal.querySelector('#pm-ent-nova-viagem-wrap');
      if (retirada || coleta || externo) wrapViagem.hidden = true;
      else if (wrapViagem.dataset.temViagens) wrapViagem.hidden = false;
      rotuloCampo('pm-ent-nova-cliente', coleta ? 'Local da coleta (nome, obrigatório)' : 'Cliente (obrigatório)');
      rotuloCampo('pm-ent-nova-telefone', coleta ? 'Telefone do local' : 'Telefone / WhatsApp');
      rotuloCampo('pm-ent-nova-endereco', coleta ? 'Endereço da coleta (obrigatório)' : 'Endereço (obrigatório)');
      modal.querySelector('[data-acao="criar"]').textContent =
        retirada ? 'Criar retirada' : (coleta ? 'Criar coleta' : 'Criar entrega');
    }
    modal.querySelectorAll('[data-modalidade]').forEach(function (b) {
      b.addEventListener('click', function () { modalidade = b.dataset.modalidade; aplicarModalidade(); });
    });
    modal.querySelectorAll('[data-coleta-destino]').forEach(function (b) {
      b.addEventListener('click', function () { coletaDestino = b.dataset.coletaDestino; aplicarModalidade(); });
    });
    modal.querySelectorAll('[data-entregador-modo]').forEach(function (b) {
      b.addEventListener('click', function () { entregadorModo = b.dataset.entregadorModo; aplicarModalidade(); });
    });
    /* Viagens abertas p/ vincular já na criação (até 10; sem viagens
     * ou rota indisponível, o campo nem aparece). */
    get(app.dataset.urlViagens).then(function (data) {
      var abertas = (data.viagens || []).filter(function (v) {
        return !v.status || v.status === 'aberta';
      }).slice(0, 10);
      if (!abertas.length) return;
      var sel = modal.querySelector('#pm-ent-nova-viagem');
      sel.innerHTML = '<option value="">Sem viagem</option>' + abertas.map(function (v) {
        return '<option value="' + esc(v.id) + '">' + esc(v.codigo || ('#' + v.id))
          + (v.nome ? ' · ' + esc(v.nome) : '') + (v.data ? ' · ' + esc(dataBr(v.data)) : '') + '</option>';
      }).join('');
      modal.querySelector('#pm-ent-nova-viagem-wrap').dataset.temViagens = '1';
      aplicarModalidade();
    }).catch(function () { /* vincular depois, na aba Viagens */ });
    selOrigem.addEventListener('change', function () {
      var avulsa = selOrigem.value === 'avulsa';
      modal.querySelector('#pm-ent-nova-origem-numero-wrap').hidden = avulsa;
      modal.querySelector('#pm-ent-nova-origem-ref-wrap').hidden = selOrigem.value !== 'pdv';
      modal.querySelector('#pm-ent-nova-origem-numero-label').textContent =
        'Número' + (ORIGEM[selOrigem.value] ? ' — ' + ORIGEM[selOrigem.value] : '');
    });
    /* Autocompletar: busca ao digitar (2+ letras), no máximo 10
     * sugestões — nada de lista sem fim para escolher. */
    var buscaCliente = modal.querySelector('#pm-ent-nova-cliente-busca');
    var caixaCliente = modal.querySelector('#pm-ent-nova-cliente-resultados');
    var timerCliente = null, sugestoesCliente = [], ativaCliente = -1, seqCliente = 0;
    function fecharSugestoes() { caixaCliente.innerHTML = ''; ativaCliente = -1; buscaCliente.setAttribute('aria-expanded', 'false'); }
    function escolherCliente(c) {
      var end = c.endereco || {};
      clienteSelecionado = c;
      buscaCliente.value = c.nome || '';
      fecharSugestoes();
      var preencher = {
        'pm-ent-nova-cliente': c.nome, 'pm-ent-nova-telefone': c.telefone,
        'pm-ent-nova-endereco': end.rua, 'pm-ent-nova-numero': end.numero,
        'pm-ent-nova-complemento': end.complemento, 'pm-ent-nova-bairro': end.bairro,
        'pm-ent-nova-cidade': end.cidade, 'pm-ent-nova-cep': end.cep
      };
      Object.keys(preencher).forEach(function (idCampo) {
        if (preencher[idCampo]) document.getElementById(idCampo).value = preencher[idCampo];
      });
      if (modalidade === 'entrega' && entregadorModo !== 'externo') preverTaxa(modal);
    }
    function buscarCliente() {
      var termo = buscaCliente.value.trim();
      if (termo.length < 2) { fecharSugestoes(); return; }
      var seq = ++seqCliente;
      get(app.dataset.urlClientes + qs({ busca: termo }))
        .then(function (data) {
          if (seq !== seqCliente) return;
          sugestoesCliente = (data.clientes || []).slice(0, 10);
          ativaCliente = sugestoesCliente.length ? 0 : -1;
          caixaCliente.innerHTML = sugestoesCliente.length
            ? '<div class="pm-ent-resultados" role="listbox">' + sugestoesCliente.map(function (c, i) {
                var end = c.endereco || {};
                return '<button type="button" role="option" class="pm-ent-resultado' + (i === ativaCliente ? ' pm-ent-selecionado' : '') + '" data-indice="' + i + '">'
                  + esc(c.nome || ('#' + c.id))
                  + '<small>' + esc([c.documento, c.telefone, end.rua, end.bairro].filter(Boolean).join(' · ')) + '</small></button>';
              }).join('') + '</div>'
            : '<div class="pm-ent-vazia">Nenhum cliente encontrado.</div>';
          buscaCliente.setAttribute('aria-expanded', 'true');
          caixaCliente.querySelectorAll('.pm-ent-resultado').forEach(function (btn) {
            btn.addEventListener('mousedown', function (ev) {
              ev.preventDefault();
              escolherCliente(sugestoesCliente[Number(btn.dataset.indice)]);
            });
          });
        }).catch(function (e) { if (seq === seqCliente) feedback(e.message, 'err'); });
    }
    buscaCliente.addEventListener('input', function () {
      clienteSelecionado = null;
      clearTimeout(timerCliente);
      timerCliente = setTimeout(buscarCliente, 300);
    });
    buscaCliente.addEventListener('keydown', function (ev) {
      if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') {
        if (!sugestoesCliente.length) return;
        ev.preventDefault();
        ativaCliente = Math.max(0, Math.min(sugestoesCliente.length - 1,
          ativaCliente + (ev.key === 'ArrowDown' ? 1 : -1)));
        caixaCliente.querySelectorAll('.pm-ent-resultado').forEach(function (btn, i) {
          btn.classList.toggle('pm-ent-selecionado', i === ativaCliente);
          if (i === ativaCliente) btn.scrollIntoView({ block: 'nearest' });
        });
      } else if (ev.key === 'Enter' && ativaCliente >= 0 && sugestoesCliente[ativaCliente]) {
        ev.preventDefault(); escolherCliente(sugestoesCliente[ativaCliente]);
      } else if (ev.key === 'Escape') { fecharSugestoes(); }
    });
    buscaCliente.addEventListener('blur', function () { setTimeout(fecharSugestoes, 150); });
    function preverTaxa(m) {
      var campoTaxa = m.querySelector('#pm-ent-nova-taxa');
      if (campoTaxa.value) return; /* taxa digitada manda */
      get(app.dataset.urlTaxa + qs({
        bairro: val('pm-ent-nova-bairro').trim(),
        distancia_km: val('pm-ent-nova-distancia'),
        valor_pedido: val('pm-ent-nova-valor-receber')
      })).then(function (data) {
        if (data.taxa != null && !campoTaxa.value) {
          campoTaxa.placeholder = 'Automática: ' + moeda(data.taxa)
            + (data.detalhe ? ' (' + data.detalhe + ')' : '');
        }
      }).catch(function () { /* prévia é opcional; o Painel calcula ao criar */ });
    }
    /* Origem numerada: pré-preenche cliente/endereço/valor (Painel). */
    modal.querySelector('#pm-ent-nova-origem-numero').addEventListener('change', function () {
      var origem = selOrigem.value;
      var numero = val('pm-ent-nova-origem-numero').trim();
      if (!numero || ['venda', 'os', 'pedido', 'troca', 'compra'].indexOf(origem) < 0) return;
      get(app.dataset.urlOrigem + qs({ tipo: origem, id: numero })).then(function (data) {
        var o = data.origem || {};
        var preencher = {
          'pm-ent-nova-cliente': o.cliente_nome, 'pm-ent-nova-telefone': o.cliente_telefone,
          'pm-ent-nova-endereco': o.endereco, 'pm-ent-nova-numero': o.numero,
          'pm-ent-nova-complemento': o.complemento, 'pm-ent-nova-bairro': o.bairro,
          'pm-ent-nova-cidade': o.cidade, 'pm-ent-nova-cep': o.cep
        };
        Object.keys(preencher).forEach(function (idCampo) {
          if (preencher[idCampo]) document.getElementById(idCampo).value = preencher[idCampo];
        });
        if (o.cliente_id) clienteSelecionado = { id: o.cliente_id, nome: o.cliente_nome };
        if (o.valor_a_receber != null) {
          document.getElementById('pm-ent-nova-valor-receber').value = num(o.valor_a_receber).toFixed(2);
        }
        if (modalidade === 'entrega' && entregadorModo !== 'externo') preverTaxa(modal);
      }).catch(function (e) { feedback(e.message, 'warn'); });
    });
    ['pm-ent-nova-bairro', 'pm-ent-nova-distancia', 'pm-ent-nova-valor-receber'].forEach(function (idCampo) {
      modal.querySelector('#' + idCampo).addEventListener('change', function () { preverTaxa(modal); });
    });
    modal.querySelector('[data-acao="criar"]').addEventListener('click', function () {
      var origem = selOrigem.value;
      var origemNumero = val('pm-ent-nova-origem-numero').trim();
      var origemRef = val('pm-ent-nova-origem-ref').trim();
      if (origem !== 'avulsa' && !origemNumero && !origemRef) {
        feedback('Informe o número da origem.', 'warn'); return;
      }
      if (origem === 'avulsa' && !val('pm-ent-nova-cliente').trim() && !clienteSelecionado) {
        feedback('Informe o cliente (obrigatório).', 'warn'); return;
      }
      if (modalidade === 'entrega' && origem === 'avulsa' && !val('pm-ent-nova-endereco').trim()) {
        feedback('Informe o endereço de entrega (obrigatório).', 'warn'); return;
      }
      if (modalidade === 'coleta') {
        if (!val('pm-ent-nova-cliente').trim() && !clienteSelecionado) {
          feedback('Informe o local da coleta (nome).', 'warn'); return;
        }
        if (!val('pm-ent-nova-endereco').trim()) {
          feedback('Informe o endereço da coleta.', 'warn'); return;
        }
        if (coletaDestino === 'fornecedor'
            && (!val('pm-ent-nova-coleta-destino-nome').trim()
              || !val('pm-ent-nova-coleta-destino-endereco').trim())) {
          feedback('Informe nome e endereço do fornecedor.', 'warn'); return;
        }
      }
      var externo = entregadorModo === 'externo' && modalidade !== 'retirada';
      if (externo && val('pm-ent-nova-externo-valor') === '') {
        feedback('Informe o valor do app externo.', 'warn'); return;
      }
      var payload = {
        uuid: uuid(),
        modalidade: modalidade,
        origem_tipo: origem,
        cliente_nome: val('pm-ent-nova-cliente').trim(),
        cliente_telefone: val('pm-ent-nova-telefone').trim(),
        endereco: val('pm-ent-nova-endereco').trim(),
        numero: val('pm-ent-nova-numero').trim(),
        complemento: val('pm-ent-nova-complemento').trim(),
        bairro: val('pm-ent-nova-bairro').trim(),
        cidade: val('pm-ent-nova-cidade').trim(),
        cep: val('pm-ent-nova-cep').trim(),
        referencia: val('pm-ent-nova-referencia').trim(),
        prioridade: val('pm-ent-nova-prioridade'),
        observacoes: val('pm-ent-nova-observacoes').trim()
      };
      if (origemNumero) payload.origem_id = Number(origemNumero);
      if (origemRef) payload.origem_ref = origemRef;
      if (clienteSelecionado) payload.cliente_id = Number(clienteSelecionado.id);
      /* Valor vazio com origem numerada: o Painel completa pelo total
       * da venda/OS; digitado (inclusive 0) manda. */
      if (val('pm-ent-nova-valor-receber') !== '') {
        payload.valor_a_receber = num(val('pm-ent-nova-valor-receber'));
      } else if (origem === 'avulsa' || !origemNumero) {
        payload.valor_a_receber = 0;
      }
      if (modalidade === 'coleta') {
        payload.coleta_destino_tipo = coletaDestino;
        payload.coleta_destino_nome = coletaDestino === 'fornecedor'
          ? val('pm-ent-nova-coleta-destino-nome').trim() : '';
        payload.coleta_destino_endereco = coletaDestino === 'fornecedor'
          ? val('pm-ent-nova-coleta-destino-endereco').trim() : '';
        payload.valor_a_receber = 0;
      }
      if (externo) {
        /* Externo: só App + Valor. */
        var valorExt = num(val('pm-ent-nova-externo-valor'));
        payload.entregador_tipo = 'externo';
        payload.externo_app = val('pm-ent-nova-externo-app');
        payload.plataforma = payload.externo_app;
        payload.externo_valor = valorExt;
        payload.valor_externo = valorExt;
        payload.taxa_entrega = valorExt;
      }
      if (modalidade === 'entrega') {
        if (val('pm-ent-nova-distancia') !== '') payload.distancia_km = num(val('pm-ent-nova-distancia'));
        /* Taxa vazia = automática no Painel; digitada (inclusive 0) manda. */
        if (!externo && val('pm-ent-nova-taxa') !== '') payload.taxa_entrega = num(val('pm-ent-nova-taxa'));
        if (val('pm-ent-nova-troco-para') !== '') payload.troco_para = num(val('pm-ent-nova-troco-para'));
        if (!externo && val('pm-ent-nova-entregador')) payload.entregador_id = Number(val('pm-ent-nova-entregador'));
        if (!externo && val('pm-ent-nova-viagem')) payload.viagem_id = Number(val('pm-ent-nova-viagem'));
      } else if (modalidade === 'coleta') {
        if (!externo && val('pm-ent-nova-entregador')) payload.entregador_id = Number(val('pm-ent-nova-entregador'));
      } else {
        /* Retirada: sem endereço/taxa/distância/entregador/viagem. */
        ['endereco', 'numero', 'complemento', 'bairro', 'cidade', 'cep', 'referencia']
          .forEach(function (k) { delete payload[k]; });
      }
      if (val('pm-ent-nova-prazo')) payload.prazo = val('pm-ent-nova-prazo').replace('T', ' ');
      post(app.dataset.urlCriar, payload).then(function (data) {
        var e = data.entrega || {};
        feedback((modalidade === 'retirada' ? 'Retirada criada' : (modalidade === 'coleta' ? 'Coleta criada' : 'Entrega criada')) + (e.codigo ? ' (' + e.codigo + ')' : '')
          + (e.codigo_confirmacao ? ' · código do cliente: ' + e.codigo_confirmacao : '') + '.'
          + ((data.avisos || []).length ? ' ' + data.avisos.join(' ') : ''),
          (data.avisos || []).length ? 'warn' : 'ok');
        fecharModal();
        recarregarAbaAtual();
      }).catch(function (e) { feedback(e.message, 'err'); });
    });
  }
  document.getElementById('pm-ent-btn-nova').addEventListener('click', modalNovaEntrega);

  /* ---------- Viagens ---------- */
  var viagens = [];
  var viagensLimite = LIMITE;
  var VIAGEM_STATUS = {
    aberta: ['Aberta', 'info'], concluida: ['Concluída', 'ok'], cancelada: ['Cancelada', 'err']
  };
  function badgeViagem(status) {
    var m = VIAGEM_STATUS[status] || [status || 'Aberta', 'info'];
    return '<span class="pm-ent-badge' + (m[1] ? ' pm-ent-badge-' + m[1] : '') + '">' + esc(m[0]) + '</span>';
  }
  function renderViagens() {
    var el = document.getElementById('pm-ent-viagens');
    if (!el) return;
    if (!viagens.length) {
      el.innerHTML = '<div class="pm-ent-vazia">Nenhuma viagem.</div>';
      document.getElementById('pm-ent-btn-viagens-mais').hidden = true;
      return;
    }
    el.innerHTML = viagens.slice(0, viagensLimite).map(function (v) {
      var vinculadas = v.entregas || [];
      var qtd = v.entregas_qtd != null ? v.entregas_qtd : vinculadas.length;
      var aberta = !v.status || v.status === 'aberta';
      var linhas = vinculadas.slice(0, LIMITE).map(function (e) {
        return '<div class="pm-ent-viagem-entrega"><span>'
          + esc(e.codigo || ('#' + e.id)) + ' · ' + esc(e.cliente_nome || 'Cliente')
          + ' <small>' + esc(ORIGEM[e.origem_tipo] || e.origem_tipo || '')
          + (e.origem_id ? ' #' + esc(e.origem_id) : '') + '</small> '
          + seloModalidade(e) + ' ' + badgeStatus(e.status)
          + (num(e.valor_a_receber) > 0 ? ' <strong>Receber ' + moeda(e.valor_a_receber) + '</strong>' : '')
          + '</span>'
          + (aberta && PODE.operar
            ? '<button type="button" class="pm-ent-btn pm-ent-btn-sm" data-viagem-remover="' + esc(v.id) + '" data-entrega-id="' + esc(e.id) + '">Remover</button>' : '')
          + '</div>';
      }).join('')
        + (vinculadas.length > LIMITE
          ? '<p class="pm-ent-muted">+ ' + (vinculadas.length - LIMITE) + ' entrega(s) nesta viagem.</p>' : '');
      return '<div class="pm-ent-item pm-ent-viagem">'
        + '<h4>' + esc(v.codigo || ('#' + v.id)) + (v.nome ? ' · ' + esc(v.nome) : '') + ' ' + badgeViagem(v.status) + '</h4>'
        + '<p class="pm-ent-muted">' + esc(dataBr(v.data))
        + (v.entregador_nome ? ' · ' + esc(v.entregador_nome) + seloEntregador(entregadorPorId(v.entregador_id)) : ' · Sem entregador')
        + ' · ' + esc(qtd) + ' entrega(s)'
        + (num(v.valor_total_receber) > 0 ? ' · Receber ' + moeda(v.valor_total_receber) : '')
        + '</p>'
        + '<div class="pm-ent-acoes">'
        + '<button type="button" class="pm-ent-btn pm-ent-btn-sm" data-viagem-expandir="' + esc(v.id) + '" aria-expanded="false">Ver entregas</button>'
        + (aberta && PODE.operar
          ? '<button type="button" class="pm-ent-btn pm-ent-btn-sm" data-viagem-vincular="' + esc(v.id) + '">Vincular entregas</button>'
            + '<button type="button" class="pm-ent-btn pm-ent-btn-sm" data-viagem-atribuir="' + esc(v.id) + '">'
            + (v.entregador_id ? 'Trocar entregador' : 'Atribuir entregador') + '</button>'
            + '<button type="button" class="pm-ent-btn pm-ent-btn-sm pm-ent-btn-primary" data-viagem-status="concluida" data-viagem-id="' + esc(v.id) + '">Concluir</button>'
            + '<button type="button" class="pm-ent-btn pm-ent-btn-sm" data-viagem-status="cancelada" data-viagem-id="' + esc(v.id) + '">Cancelar</button>'
          : (PODE.operar
            ? '<button type="button" class="pm-ent-btn pm-ent-btn-sm" data-viagem-status="aberta" data-viagem-id="' + esc(v.id) + '">Reabrir</button>' : ''))
        + '</div>'
        + '<div class="pm-ent-viagem-detalhe" data-viagem-detalhe="' + esc(v.id) + '" hidden>'
        + (v.observacoes ? '<p class="pm-ent-muted">' + esc(v.observacoes) + '</p>' : '')
        + (vinculadas.length ? linhas : '<div class="pm-ent-vazia">Nenhuma entrega vinculada.</div>')
        + '</div></div>';
    }).join('');
    document.getElementById('pm-ent-btn-viagens-mais').hidden = !(viagens.length > viagensLimite);
    el.querySelectorAll('[data-viagem-expandir]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var detalhe = el.querySelector('[data-viagem-detalhe="' + btn.dataset.viagemExpandir + '"]');
        detalhe.hidden = !detalhe.hidden;
        btn.setAttribute('aria-expanded', detalhe.hidden ? 'false' : 'true');
        btn.textContent = detalhe.hidden ? 'Ver entregas' : 'Ocultar entregas';
      });
    });
    el.querySelectorAll('[data-viagem-remover]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        vincularViagem(Number(btn.dataset.viagemRemover), [Number(btn.dataset.entregaId)], 'remover');
      });
    });
    el.querySelectorAll('[data-viagem-vincular]').forEach(function (btn) {
      btn.addEventListener('click', function () { modalVincularViagem(Number(btn.dataset.viagemVincular)); });
    });
    el.querySelectorAll('[data-viagem-atribuir]').forEach(function (btn) {
      btn.addEventListener('click', function () { modalAtribuirViagem(Number(btn.dataset.viagemAtribuir)); });
    });
    el.querySelectorAll('[data-viagem-status]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var status = btn.dataset.viagemStatus;
        if (status === 'cancelada' && !window.confirm('Cancelar esta viagem?')) return;
        post(app.dataset.urlViagemStatus, { viagem_id: Number(btn.dataset.viagemId), status: status })
          .then(function (data) {
            feedback('Viagem ' + (VIAGEM_STATUS[status] ? VIAGEM_STATUS[status][0].toLowerCase() : status) + '.'
              + ((data.avisos || []).length ? ' ' + data.avisos.join(' ') : ''),
              (data.avisos || []).length ? 'warn' : 'ok');
            recarregarAbaAtual();
          }).catch(function (e) { feedback(e.message, 'err'); });
      });
    });
  }
  function carregarViagens() {
    get(app.dataset.urlViagens).then(function (data) {
      viagens = data.viagens || [];
      renderViagens();
    }).catch(function (e) {
      var el = document.getElementById('pm-ent-viagens');
      if (el) el.innerHTML = '<div class="pm-ent-vazia">Viagens indisponíveis.</div>';
      feedback(e.message, 'err');
    });
  }
  function vincularViagem(viagemId, entregaIds, acao) {
    return post(app.dataset.urlViagemVincular, {
      viagem_id: viagemId, entrega_ids: entregaIds, acao: acao
    }).then(function (data) {
      feedback(acao === 'remover' ? 'Entrega removida da viagem.' : 'Entrega(s) vinculada(s) à viagem.'
        + ((data.avisos || []).length ? ' ' + data.avisos.join(' ') : ''),
        (data.avisos || []).length ? 'warn' : 'ok');
      fecharModal();
      recarregarAbaAtual();
      return data;
    }).catch(function (e) { feedback(e.message, 'err'); throw e; });
  }
  /* Seletor de entregas abertas p/ viagem: só modalidade entrega,
   * busca curta, 10 visíveis + mostrar mais; seleção guardada. */
  function seletorEntregasAbertas(caixa, excluirIds) {
    var selecionadas = {};
    var candidatas = [];
    var visiveis = LIMITE;
    caixa.innerHTML = '<div><label for="pm-ent-viagem-busca">Entregas abertas (entregar)</label>'
      + '<input id="pm-ent-viagem-busca" type="search" autocomplete="off" placeholder="Buscar código ou cliente…" /></div>'
      + '<div id="pm-ent-viagem-opcoes"><div class="pm-ent-vazia">Carregando…</div></div>'
      + '<button type="button" class="pm-enxuta-mais" id="pm-ent-viagem-opcoes-mais" hidden>Mostrar mais</button>'
      + '<p class="pm-ent-muted" id="pm-ent-viagem-selecionadas">Nenhuma selecionada.</p>';
    function desenhar() {
      var termo = caixa.querySelector('#pm-ent-viagem-busca').value.trim().toLowerCase();
      var filtradas = candidatas.filter(function (e) {
        return !termo || String((e.codigo || '') + ' ' + (e.cliente_nome || '')).toLowerCase().indexOf(termo) >= 0;
      });
      var opcoes = caixa.querySelector('#pm-ent-viagem-opcoes');
      opcoes.innerHTML = filtradas.length
        ? filtradas.slice(0, visiveis).map(function (e) {
            return '<label class="pm-ent-check pm-ent-viagem-opcao">'
              + '<input type="checkbox" data-entrega-opcao="' + esc(e.id) + '"'
              + (selecionadas[e.id] ? ' checked' : '') + ' /> '
              + '<span>' + esc(e.codigo || ('#' + e.id)) + ' · ' + esc(e.cliente_nome || 'Cliente')
              + ' <small>' + esc(ORIGEM[e.origem_tipo] || e.origem_tipo || '')
              + (e.origem_id ? ' #' + esc(e.origem_id) : '') + '</small> ' + badgeStatus(e.status)
              + (e.viagem_codigo ? ' ' + seloViagem(e) : '')
              + (num(e.valor_a_receber) > 0 ? ' · Receber ' + moeda(e.valor_a_receber) : '')
              + '</span></label>';
          }).join('')
        : '<div class="pm-ent-vazia">Nenhuma entrega aberta encontrada.</div>';
      caixa.querySelector('#pm-ent-viagem-opcoes-mais').hidden = !(filtradas.length > visiveis);
      var qtd = Object.keys(selecionadas).length;
      caixa.querySelector('#pm-ent-viagem-selecionadas').textContent =
        qtd ? qtd + ' selecionada(s).' : 'Nenhuma selecionada.';
      opcoes.querySelectorAll('[data-entrega-opcao]').forEach(function (chk) {
        chk.addEventListener('change', function () {
          if (chk.checked) selecionadas[chk.dataset.entregaOpcao] = true;
          else delete selecionadas[chk.dataset.entregaOpcao];
          desenhar();
        });
      });
    }
    caixa.querySelector('#pm-ent-viagem-busca').addEventListener('input', function () {
      visiveis = LIMITE; desenhar();
    });
    caixa.querySelector('#pm-ent-viagem-opcoes-mais').addEventListener('click', function () {
      visiveis += LIMITE; desenhar();
    });
    get(app.dataset.urlListar + qs({ modalidade: 'entrega', limite: 50 })).then(function (data) {
      candidatas = (data.entregas || []).filter(function (e) {
        return (e.status === 'aguardando' || e.status === 'atribuida' || e.status === 'nao_entregue')
          && !(excluirIds || []).map(String).includes(String(e.id));
      });
      desenhar();
    }).catch(function (e) { feedback(e.message, 'err'); });
    return function () {
      return Object.keys(selecionadas).map(Number);
    };
  }
  function opcoesEntregadoresHtml(primeira) {
    return '<option value="">' + esc(primeira) + '</option>' + entregadores
      .filter(function (e) { return e.ativo !== false && Number(e.ativo) !== 0; })
      .map(function (e) {
        return '<option value="' + esc(e.id) + '">' + esc(rotuloEntregador(e)) + '</option>';
      }).join('');
  }
  function modalNovaViagem() {
    var hoje = val('pm-ent-kanban-data');
    var modal = abrirModal('Nova viagem',
      '<div class="pm-ent-form"><div class="pm-ent-grid">'
      + campoHtml('pm-ent-viagem-nome', 'Nome')
      + '<div><label for="pm-ent-viagem-data">Data</label>'
      + '<input id="pm-ent-viagem-data" type="date" value="' + esc(hoje) + '" /></div>'
      + '<div><label for="pm-ent-viagem-entregador">Entregador (opcional)</label>'
      + '<select id="pm-ent-viagem-entregador">' + opcoesEntregadoresHtml('Atribuir depois') + '</select></div>'
      + '</div>'
      + '<div id="pm-ent-viagem-seletor"></div>'
      + '<div><label for="pm-ent-viagem-observacoes">Observações</label>'
      + '<textarea id="pm-ent-viagem-observacoes"></textarea></div>'
      + '<div class="pm-ent-actions"><button type="button" class="pm-ent-btn pm-ent-btn-primary" data-acao="criar-viagem">Criar viagem</button>'
      + '<button type="button" class="pm-ent-btn" data-acao="fechar-modal">Cancelar</button></div></div>');
    var pegarIds = seletorEntregasAbertas(modal.querySelector('#pm-ent-viagem-seletor'), []);
    modal.querySelector('[data-acao="criar-viagem"]').addEventListener('click', function () {
      var payload = {
        nome: val('pm-ent-viagem-nome').trim(),
        data: val('pm-ent-viagem-data'),
        entrega_ids: pegarIds(),
        observacoes: val('pm-ent-viagem-observacoes').trim()
      };
      if (val('pm-ent-viagem-entregador')) payload.entregador_id = Number(val('pm-ent-viagem-entregador'));
      post(app.dataset.urlViagemCriar, payload).then(function (data) {
        var v = data.viagem || {};
        feedback('Viagem criada' + (v.codigo ? ' (' + v.codigo + ')' : '') + '.'
          + ((data.avisos || []).length ? ' ' + data.avisos.join(' ') : ''),
          (data.avisos || []).length ? 'warn' : 'ok');
        fecharModal();
        recarregarAbaAtual();
      }).catch(function (e) { feedback(e.message, 'err'); });
    });
  }
  function modalVincularViagem(viagemId) {
    var v = viagens.filter(function (x) { return String(x.id) === String(viagemId); })[0] || {};
    var modal = abrirModal('Vincular entregas — ' + (v.codigo || ('#' + viagemId)),
      '<div class="pm-ent-form"><div id="pm-ent-viagem-seletor"></div>'
      + '<div class="pm-ent-actions"><button type="button" class="pm-ent-btn pm-ent-btn-primary" data-acao="vincular">Vincular</button>'
      + '<button type="button" class="pm-ent-btn" data-acao="fechar-modal">Cancelar</button></div></div>');
    var jaNaViagem = (v.entregas || []).map(function (e) { return e.id; });
    var pegarIds = seletorEntregasAbertas(modal.querySelector('#pm-ent-viagem-seletor'), jaNaViagem);
    modal.querySelector('[data-acao="vincular"]').addEventListener('click', function () {
      var ids = pegarIds();
      if (!ids.length) { feedback('Selecione ao menos uma entrega.', 'warn'); return; }
      vincularViagem(viagemId, ids, 'adicionar').catch(function () {});
    });
  }
  function modalAtribuirViagem(viagemId) {
    var v = viagens.filter(function (x) { return String(x.id) === String(viagemId); })[0] || {};
    var modal = abrirModal('Entregador da viagem ' + (v.codigo || ('#' + viagemId)),
      '<div class="pm-ent-form"><div><label for="pm-ent-viagem-atribuir-entregador">Entregador</label>'
      + '<select id="pm-ent-viagem-atribuir-entregador">' + opcoesEntregadoresHtml('Selecione…') + '</select></div>'
      + '<div class="pm-ent-actions"><button type="button" class="pm-ent-btn pm-ent-btn-primary" data-acao="confirmar">Atribuir</button>'
      + '<button type="button" class="pm-ent-btn" data-acao="fechar-modal">Cancelar</button></div></div>');
    if (v.entregador_id) modal.querySelector('#pm-ent-viagem-atribuir-entregador').value = String(v.entregador_id);
    modal.querySelector('[data-acao="confirmar"]').addEventListener('click', function () {
      var entregadorId = val('pm-ent-viagem-atribuir-entregador');
      if (!entregadorId) { feedback('Selecione um entregador.', 'warn'); return; }
      post(app.dataset.urlViagemAtribuir, { viagem_id: viagemId, entregador_id: Number(entregadorId) })
        .then(function (data) {
          feedback('Entregador atribuído à viagem.'
            + ((data.avisos || []).length ? ' ' + data.avisos.join(' ') : ''),
            (data.avisos || []).length ? 'warn' : 'ok');
          fecharModal();
          recarregarAbaAtual();
        }).catch(function (e) { feedback(e.message, 'err'); });
    });
  }
  var btnNovaViagem = document.getElementById('pm-ent-btn-nova-viagem');
  if (btnNovaViagem) btnNovaViagem.addEventListener('click', modalNovaViagem);
  var btnViagensAtualizar = document.getElementById('pm-ent-btn-viagens-atualizar');
  if (btnViagensAtualizar) btnViagensAtualizar.addEventListener('click', carregarViagens);
  var btnViagensMais = document.getElementById('pm-ent-btn-viagens-mais');
  if (btnViagensMais) btnViagensMais.addEventListener('click', function () {
    viagensLimite += LIMITE;
    renderViagens();
  });

  /* ---------- Entregadores ---------- */
  function preencherSelectsEntregadores() {
    ['pm-ent-rota-entregador'].forEach(function (idSel) {
      var sel = document.getElementById(idSel);
      if (!sel) return;
      var atual = sel.value;
      sel.innerHTML = '<option value="">' + 'Selecione…' + '</option>' + entregadores.map(function (e) {
        return '<option value="' + esc(e.id) + '">' + esc(rotuloEntregador(e)) + '</option>';
      }).join('');
      if (atual) sel.value = atual;
    });
  }
  var DISPONIBILIDADE = {
    disponivel: ['Disponível', 'ok'], em_rota: ['Em rota', 'info'],
    indisponivel: ['Indisponível', 'err'], folga: ['Folga', 'warn']
  };
  var APP_NAV = { google: 'Google Maps', waze: 'Waze', apple: 'Apple Maps', outro: 'Outro' };
  function renderEntregadores() {
    var el = document.getElementById('pm-ent-entregadores');
    if (!entregadores.length) {
      el.innerHTML = '<div class="pm-ent-vazia">Nenhum entregador cadastrado.</div>';
      return;
    }
    el.innerHTML = entregadores.map(function (e) {
      var disp = DISPONIBILIDADE[e.disponibilidade] || [e.disponibilidade || '—', ''];
      var ativo = e.ativo !== false && Number(e.ativo) !== 0;
      return '<div class="pm-ent-item"><h4>' + esc(e.tipo === 'externo' ? (rotuloExterno(e) || 'Externo') : e.nome) + ' '
        + (e.tipo === 'externo' ? '' : '<span class="pm-ent-badge' + (disp[1] ? ' pm-ent-badge-' + disp[1] : '') + '">' + esc(disp[0]) + '</span>')
        + (ativo ? '' : ' <span class="pm-ent-badge pm-ent-badge-err">Desativado</span>') + '</h4>'
        + '<p class="pm-ent-muted">' + esc(e.tipo === 'externo'
            ? 'Entregador externo (app)'
            : [e.telefone, e.veiculo, e.placa].filter(Boolean).join(' · ') || '—')
        + (e.tipo === 'externo' ? '' : ' · Navegação: ' + esc(APP_NAV[e.app_navegacao] || e.app_navegacao || 'Google Maps'))
        + (e.entregas_hoje_abertas ? ' · ' + esc(e.entregas_hoje_abertas) + ' entrega(s) aberta(s) hoje' : '')
        + (rotuloMaquininha(e) ? ' · ' + esc(rotuloMaquininha(e)) : '')
        + '</p><div class="pm-ent-acoes">'
        + (PODE.admin ? '<button type="button" class="pm-ent-btn pm-ent-btn-sm" data-acao="editar-entregador" data-id="' + esc(e.id) + '">Editar</button>' : '')
        + '<button type="button" class="pm-ent-btn pm-ent-btn-sm" data-acao="disponibilidade" data-id="' + esc(e.id) + '">'
        + (e.disponibilidade === 'disponivel' ? 'Marcar indisponível' : 'Marcar disponível') + '</button>'
        + (PODE.admin && e.tipo !== 'externo' ? '<button type="button" class="pm-ent-btn pm-ent-btn-sm" data-acao="acesso-entregador" data-id="' + esc(e.id) + '">Acesso ao app' + (e.tem_acesso ? ' (' + esc(e.login) + ')' : '') + '</button>' : '')
        + (PODE.admin ? '<button type="button" class="pm-ent-btn pm-ent-btn-sm" data-acao="excluir-entregador" data-id="' + esc(e.id) + '">Excluir</button>' : '')
        + '</div></div>';
    }).join('');
    el.querySelectorAll('[data-acao="editar-entregador"]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        modalEntregador(entregadores.filter(function (x) { return String(x.id) === btn.dataset.id; })[0]);
      });
    });
    el.querySelectorAll('[data-acao="disponibilidade"]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var e = entregadores.filter(function (x) { return String(x.id) === btn.dataset.id; })[0];
        if (!e) return;
        post(app.dataset.urlEntregadorDisponibilidade, {
          id: Number(e.id),
          disponibilidade: e.disponibilidade === 'disponivel' ? 'indisponivel' : 'disponivel'
        }).then(function () {
          feedback('Disponibilidade atualizada.', 'ok');
          carregarEntregadores();
        }).catch(function (err) { feedback(err.message, 'err'); });
      });
    });
    el.querySelectorAll('[data-acao="acesso-entregador"]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        modalAcessoEntregador(entregadores.filter(function (x) { return String(x.id) === btn.dataset.id; })[0]);
      });
    });
    el.querySelectorAll('[data-acao="excluir-entregador"]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        if (!window.confirm('Excluir este entregador? Só é possível sem entregas/acertos; com histórico, desative no cadastro.')) return;
        post(app.dataset.urlEntregadorExcluir, { id: Number(btn.dataset.id) }).then(function (data) {
          feedback(data.mensagem || 'Entregador excluído.', 'ok');
          carregarEntregadores();
        }).catch(function (e) { feedback(e.message, 'err'); });
      });
    });
  }
  function carregarEntregadores() {
    get(app.dataset.urlEntregadores).then(function (data) {
      entregadores = data.entregadores || [];
      renderEntregadores();
      preencherSelectsEntregadores();
      carregarAlertas();
    }).catch(function (e) { feedback(e.message, 'err'); });
  }
  function salvarEntregador(payload) {
    return post(app.dataset.urlEntregadorSalvar, payload).then(function (data) {
      feedback('Entregador salvo.'
        + ((data.avisos || []).length ? ' ' + data.avisos.join(' ') : ''),
        (data.avisos || []).length ? 'warn' : 'ok');
      fecharModal();
      carregarEntregadores();
    }).catch(function (e) { feedback(e.message, 'err'); });
  }
  function modalEntregador(e) {
    e = e || {};
    var modal = abrirModal(e.id ? 'Editar entregador' : 'Novo entregador',
      '<div class="pm-ent-form">'
      + '<div class="pm-ent-segmentado" role="group" aria-label="Tipo de entregador">'
      + '<button type="button" class="pm-ent-seg' + (e.tipo === 'externo' ? '' : ' active') + '" data-tipo="proprio">Próprio</button>'
      + '<button type="button" class="pm-ent-seg' + (e.tipo === 'externo' ? ' active' : '') + '" data-tipo="externo">Externo (Uber/99…)</button></div>'
      + '<div class="pm-ent-grid" id="pm-ent-ent-externo-wrap" hidden>'
      + '<div><label for="pm-ent-ent-plataforma">App</label>'
      + '<select id="pm-ent-ent-plataforma"><option value="uber">Uber</option>'
      + '<option value="99">99</option><option value="ifood">iFood</option>'
      + '<option value="outro">Outro</option></select></div>'
      + campoHtml('pm-ent-ent-valor', 'Valor (R$)', 'number', 'min="0" step="0.01" inputmode="decimal" placeholder="Ex.: 12,00"')
      + '</div><div class="pm-ent-grid">'
      + '<div id="pm-ent-ent-nome-wrap">' + campoHtml('pm-ent-ent-nome', 'Nome (obrigatório)') + '</div>'
      + '<div id="pm-ent-ent-telefone-wrap">' + campoHtml('pm-ent-ent-telefone', 'Telefone', 'tel') + '</div>'
      + '<div id="pm-ent-ent-whatsapp-wrap">' + campoHtml('pm-ent-ent-whatsapp', 'WhatsApp (se diferente)', 'tel') + '</div>'
      + '<div id="pm-ent-ent-veiculo-wrap"><label for="pm-ent-ent-veiculo">Veículo</label>'
      + '<select id="pm-ent-ent-veiculo"><option value="Moto">Moto</option>'
      + '<option value="Bicicleta">Bicicleta</option><option value="Carro">Carro</option>'
      + '<option value="A pé">A pé</option><option value="Outro">Outro</option></select></div>'
      + '<div id="pm-ent-ent-placa-wrap">' + campoHtml('pm-ent-ent-placa', 'Placa (opcional)') + '</div>'
      + '<div id="pm-ent-ent-app-wrap"><label for="pm-ent-ent-app">Aplicativo de navegação preferido</label>'
      + '<select id="pm-ent-ent-app"><option value="google">Google Maps</option>'
      + '<option value="waze">Waze</option><option value="apple">Apple Maps</option>'
      + '<option value="outro">Outro</option></select></div>'
      + '<div id="pm-ent-ent-disponibilidade-wrap"><label for="pm-ent-ent-disponibilidade">Disponibilidade</label>'
      + '<select id="pm-ent-ent-disponibilidade"><option value="disponivel">Disponível</option>'
      + '<option value="em_rota">Em rota</option><option value="indisponivel">Indisponível</option>'
      + '<option value="folga">Folga</option></select></div>'
      + '</div>'
      + '<div class="pm-ent-grid" id="pm-ent-ent-maquininha-wrap">'
      + campoHtml('pm-ent-ent-maquininha-codigo', 'Código da maquininha')
      + campoHtml('pm-ent-ent-maquininha-empresa', 'Empresa da maquininha')
      + '</div>'
      + '<div id="pm-ent-ent-observacoes-wrap"><label for="pm-ent-ent-observacoes">Observações</label>'
      + '<textarea id="pm-ent-ent-observacoes"></textarea></div>'
      + '<label class="pm-ent-check" id="pm-ent-ent-ativo-wrap"><input id="pm-ent-ent-ativo" type="checkbox" checked /> Cadastro ativo</label>'
      + '<div class="pm-ent-actions"><button type="button" class="pm-ent-btn pm-ent-btn-primary" data-acao="salvar">Salvar</button>'
      + '<button type="button" class="pm-ent-btn" data-acao="fechar-modal">Cancelar</button></div></div>');
    var preencher = {
      'pm-ent-ent-nome': e.nome, 'pm-ent-ent-telefone': e.telefone,
      'pm-ent-ent-whatsapp': e.whatsapp, 'pm-ent-ent-veiculo': e.veiculo,
      'pm-ent-ent-placa': e.placa,
      'pm-ent-ent-app': e.app_navegacao || config.app_navegacao_padrao || 'google',
      'pm-ent-ent-disponibilidade': e.disponibilidade || 'disponivel',
      'pm-ent-ent-observacoes': e.observacoes,
      'pm-ent-ent-plataforma': e.plataforma || e.externo_app || 'uber',
      'pm-ent-ent-valor': valorExterno(e) != null ? valorExterno(e).toFixed(2) : '',
        'pm-ent-ent-maquininha-codigo': e.maquininha_codigo,
      'pm-ent-ent-maquininha-empresa': e.maquininha_empresa
    };
    Object.keys(preencher).forEach(function (idCampo) {
      if (preencher[idCampo] != null && preencher[idCampo] !== '') {
        document.getElementById(idCampo).value = preencher[idCampo];
      }
    });
    var tipoEntregador = e.tipo === 'externo' ? 'externo' : 'proprio';
    function aplicarTipo() {
      var externo = tipoEntregador === 'externo';
      modal.querySelectorAll('.pm-ent-seg').forEach(function (b) {
        b.classList.toggle('active', b.dataset.tipo === tipoEntregador);
      });
      modal.querySelector('#pm-ent-ent-externo-wrap').hidden = !externo;
      /* Externo: só App + Valor (nome/telefone/placa/corrida etc.
       * não aparecem nem são obrigatórios; valores antigos ficam
       * guardados nos campos ocultos e não são apagados). */
      ['pm-ent-ent-nome-wrap', 'pm-ent-ent-telefone-wrap', 'pm-ent-ent-whatsapp-wrap',
       'pm-ent-ent-veiculo-wrap', 'pm-ent-ent-placa-wrap', 'pm-ent-ent-app-wrap',
       'pm-ent-ent-disponibilidade-wrap', 'pm-ent-ent-maquininha-wrap',
       'pm-ent-ent-observacoes-wrap', 'pm-ent-ent-ativo-wrap'].forEach(function (idWrap) {
        modal.querySelector('#' + idWrap).hidden = externo;
      });
    }
    modal.querySelectorAll('.pm-ent-seg').forEach(function (b) {
      b.addEventListener('click', function () { tipoEntregador = b.dataset.tipo; aplicarTipo(); });
    });
    aplicarTipo();
    document.getElementById('pm-ent-ent-ativo').checked =
      e.ativo == null || (e.ativo !== false && Number(e.ativo) !== 0);
    modal.querySelector('[data-acao="salvar"]').addEventListener('click', function () {
      var externo = tipoEntregador === 'externo';
      if (!externo && !val('pm-ent-ent-nome').trim()) { feedback('Informe o nome do entregador.', 'warn'); return; }
      if (externo && val('pm-ent-ent-valor') === '') { feedback('Informe o valor do app externo.', 'warn'); return; }
      var valorExt = externo ? num(val('pm-ent-ent-valor')) : null;
      var payload = {
        tipo: tipoEntregador,
        plataforma: externo ? val('pm-ent-ent-plataforma') : '',
        externo_app: externo ? val('pm-ent-ent-plataforma') : '',
        valor_padrao: valorExt,
        valor: valorExt,
        externo_valor: valorExt,
        solicitado_por: e.solicitado_por || 'loja',
        codigo_corrida: e.codigo_corrida || '',
        nome: val('pm-ent-ent-nome').trim()
          || (externo ? (PLATAFORMA[val('pm-ent-ent-plataforma')] || 'Externo') : ''),
        telefone: val('pm-ent-ent-telefone').trim(),
        whatsapp: val('pm-ent-ent-whatsapp').trim(),
        veiculo: externo ? '' : val('pm-ent-ent-veiculo'),
        placa: externo ? '' : val('pm-ent-ent-placa').trim(),
        app_navegacao: val('pm-ent-ent-app'),
        disponibilidade: val('pm-ent-ent-disponibilidade'),
        maquininha_codigo: externo ? '' : val('pm-ent-ent-maquininha-codigo').trim(),
        maquininha_empresa: externo ? '' : val('pm-ent-ent-maquininha-empresa').trim(),
        observacoes: val('pm-ent-ent-observacoes').trim(),
        ativo: document.getElementById('pm-ent-ent-ativo').checked ? 1 : 0
      };
      if (e.id) payload.id = Number(e.id);
      salvarEntregador(payload);
    });
  }
  document.getElementById('pm-ent-btn-novo-entregador').addEventListener('click', function () { modalEntregador(null); });

  /* ---------- Rota do dia ---------- */
  var paradasAtuais = [];
  var sugestaoAtual = null;
  function renderRota(data) {
    sugestaoAtual = data.sugestao || null;
    paradasAtuais = data.paradas || [];
    var entregador = data.entregador || {};
    var appPref = entregador.app_navegacao || config.app_navegacao_padrao || 'google';
    var rota = data.rota_completa || {};
    var linksHtml = '';
    if (rota.preferido) {
      linksHtml += '<a class="pm-ent-btn pm-ent-btn-primary" target="_blank" rel="noopener" href="'
        + esc(rota.preferido) + '">Rota completa (' + esc(APP_NAV[appPref] || 'Maps') + ')</a> ';
    }
    [['google', 'Google'], ['waze', 'Waze'], ['apple', 'Apple']].forEach(function (par) {
      if (rota[par[0]] && rota[par[0]] !== rota.preferido) {
        linksHtml += '<a class="pm-ent-btn" target="_blank" rel="noopener" href="'
          + esc(rota[par[0]]) + '">' + par[1] + '</a> ';
      }
    });
    if ((rota.avisos || []).length) {
      linksHtml += '<span class="pm-ent-muted">' + esc(rota.avisos.join(' ')) + '</span>';
    }
    document.getElementById('pm-ent-rota-links').innerHTML = linksHtml;
    var el = document.getElementById('pm-ent-paradas');
    if (!paradasAtuais.length) {
      el.innerHTML = '<div class="pm-ent-vazia">Nenhuma parada neste dia.</div>';
      return;
    }
    var pendentes = paradasAtuais.filter(function (p) {
      return p.status === 'atribuida' || p.status === 'a_caminho';
    });
    var ordemExibicao = paradasAtuais.slice();
    if (sugestaoAtual) {
      ordemExibicao.sort(function (a, b) {
        var pa = (a.status === 'atribuida' || a.status === 'a_caminho') ? 0 : 1;
        var pb = (b.status === 'atribuida' || b.status === 'a_caminho') ? 0 : 1;
        if (pa !== pb) return pa - pb;
        return (num(a.rota_sugerida_ordem) || 999) - (num(b.rota_sugerida_ordem) || 999);
      });
    }
    var bannerSugestao = '';
    if (sugestaoAtual) {
      var origemTxt = sugestaoAtual.origem_tipo === 'loja' ? 'a partir da loja'
        : (sugestaoAtual.origem_tipo === 'posicao' ? 'a partir da posição do entregador' : 'a partir da primeira parada');
      bannerSugestao = '<div class="pm-ent-item"><h4>Ordem sugerida ' + esc(origemTxt)
        + (sugestaoAtual.distancia_total_km != null
          ? ' · ~' + esc(num(sugestaoAtual.distancia_total_km).toLocaleString('pt-BR', { maximumFractionDigits: 1 })) + ' km' : '')
        + '</h4><p>' + (sugestaoAtual.paradas || []).map(function (sp) {
            return esc(sp.ordem_sugerida) + '. ' + esc(sp.codigo || ('#' + sp.id))
              + ' ' + esc(sp.cliente_nome || '');
          }).join(' · ') + '</p>'
        + ((sugestaoAtual.avisos || []).length
          ? '<p class="pm-ent-muted">' + esc(sugestaoAtual.avisos.join(' ')) + '</p>' : '')
        + '<div class="pm-ent-acoes">'
        + '<button type="button" class="pm-ent-btn pm-ent-btn-sm pm-ent-btn-primary" data-sugestao-decidir="aceitar">Aceitar sugestão</button>'
        + '<button type="button" class="pm-ent-btn pm-ent-btn-sm" data-sugestao-decidir="recusar">Manter ordem atual</button>'
        + '</div></div>';
    }
    var barraSelecao = pendentes.length >= 2
      ? '<div class="pm-ent-acoes"><button type="button" class="pm-ent-btn pm-ent-btn-sm" id="pm-ent-btn-sugerir-rota">Sugerir ordem das selecionadas</button>'
        + '<span class="pm-ent-muted">Marque as paradas e gere a ordem pelo mapa.</span></div>'
      : '';
    el.innerHTML = bannerSugestao + barraSelecao + ordemExibicao.map(function (p, i) {
      var nav = p.navegacao || {};
      var pendente = p.status === 'atribuida' || p.status === 'a_caminho';
      var indicePendente = pendentes.indexOf(p);
      var numeroParada = pendente
        ? (num(p.rota_sugerida_ordem) || num(p.parada_numero) || (indicePendente + 1)) : (i + 1);
      return '<div class="pm-ent-parada"><span class="pm-ent-ordem">' + esc(numeroParada) + '</span>'
        + '<div class="pm-ent-parada-corpo">'
        + (pendente ? '<label class="pm-ent-rota-selecionar"><input type="checkbox" data-rota-selecionar="' + esc(p.id) + '" /> Parada ' + esc(numeroParada) + ' — incluir na sugestão</label>' : '')
        + '<h5>' + esc(p.codigo || ('#' + p.id)) + ' · '
        + esc(p.cliente_nome || 'Cliente') + ' ' + badgeStatus(p.status) + ' ' + seloModalidade(p) + seloViagem(p) + seloTroco(p) + '</h5>'
        + '<p>' + esc(p.endereco_completo || '') + '</p>'
        + (num(p.valor_a_receber) > 0 ? '<p><strong>Receber ' + moeda(p.valor_a_receber) + '</strong></p>' : '')
        + '<div class="pm-ent-acoes">'
        + (nav.preferido ? '<a class="pm-ent-btn pm-ent-btn-sm pm-ent-btn-primary" target="_blank" rel="noopener" href="' + esc(nav.preferido) + '">'
          + 'Abrir no ' + esc(APP_NAV[appPref] || 'Maps') + '</a>' : '')
        + (nav.waze && nav.waze !== nav.preferido
          ? '<a class="pm-ent-btn pm-ent-btn-sm" target="_blank" rel="noopener" href="' + esc(nav.waze) + '">Waze</a>' : '')
        + (nav.google && nav.google !== nav.preferido
          ? '<a class="pm-ent-btn pm-ent-btn-sm" target="_blank" rel="noopener" href="' + esc(nav.google) + '">Google</a>' : '')
        + '<button type="button" class="pm-ent-btn pm-ent-btn-sm" data-acao="detalhe" data-id="' + esc(p.id) + '">Abrir</button>'
        + (p.status === 'atribuida'
          ? '<button type="button" class="pm-ent-btn pm-ent-btn-sm" data-acao="status" data-status="a_caminho" data-id="' + esc(p.id) + '"'
            + (num(p.troco_a_levar) > 0 && p.troco_status !== 'confirmado'
              ? ' data-troco-pendente="' + esc(p.troco_a_levar) + '"' : '')
            + '>Saiu p/ entrega</button>' : '')
        + (pendente
          ? '<button type="button" class="pm-ent-btn pm-ent-btn-sm" data-acao="entregar" data-id="' + esc(p.id) + '" data-valor="' + esc(p.valor_a_receber || 0) + '">Entregue</button>' : '')
        + (pendente && !sugestaoAtual && indicePendente > 0 ? '<button type="button" class="pm-ent-btn pm-ent-btn-sm" data-mover="-1" data-indice="' + indicePendente + '" aria-label="Subir parada">↑</button>' : '')
        + (pendente && !sugestaoAtual && indicePendente < pendentes.length - 1 ? '<button type="button" class="pm-ent-btn pm-ent-btn-sm" data-mover="1" data-indice="' + indicePendente + '" aria-label="Descer parada">↓</button>' : '')
        + '</div></div></div>';
    }).join('');
    var btnSugerir = el.querySelector('#pm-ent-btn-sugerir-rota');
    if (btnSugerir) btnSugerir.addEventListener('click', function () {
      var ids = [];
      el.querySelectorAll('[data-rota-selecionar]:checked').forEach(function (chk) {
        ids.push(Number(chk.dataset.rotaSelecionar));
      });
      if (ids.length < 2) { feedback('Selecione pelo menos 2 paradas p/ sugerir a ordem.', 'warn'); return; }
      post(app.dataset.urlRotaSugerir, {
        entregador_id: Number(val('pm-ent-rota-entregador')),
        data: val('pm-ent-rota-data'), ids: ids
      }).then(function (d) {
        feedback('Ordem sugerida gerada: aceite ou mantenha a atual.'
          + ((d.avisos || []).length ? ' ' + d.avisos.join(' ') : ''),
          (d.avisos || []).length ? 'warn' : 'ok');
        carregarRota();
      }).catch(function (e) { feedback(e.message, 'err'); });
    });
    el.querySelectorAll('[data-sugestao-decidir]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        if (!sugestaoAtual) return;
        post(app.dataset.urlRotaSugestaoDecidir, {
          sugestao_id: Number(sugestaoAtual.id),
          entregador_id: Number(val('pm-ent-rota-entregador')),
          aceitar: btn.dataset.sugestaoDecidir === 'aceitar' ? 1 : 0
        }).then(function (d) {
          feedback((d.avisos || ['Pronto.']).join(' '), 'ok');
          carregarRota();
        }).catch(function (e) { feedback(e.message, 'err'); });
      });
    });
    el.querySelectorAll('[data-mover]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var i = Number(btn.dataset.indice);
        var j = i + Number(btn.dataset.mover);
        var ordem = pendentes.slice();
        var tmp = ordem[i]; ordem[i] = ordem[j]; ordem[j] = tmp;
        post(app.dataset.urlRotaOrdenar, {
          entregador_id: Number(val('pm-ent-rota-entregador')),
          data: val('pm-ent-rota-data'),
          ids: ordem.map(function (p) { return p.id; })
        }).then(function (d) {
          if ((d.avisos || []).length) feedback(d.avisos.join(' '), 'warn');
          carregarRota();
        }).catch(function (e) { feedback(e.message, 'err'); });
      });
    });
  }
  function carregarRota() {
    var entregadorId = val('pm-ent-rota-entregador');
    if (!entregadorId) { feedback('Selecione o entregador.', 'warn'); return; }
    get(app.dataset.urlRota + qs({ entregador_id: entregadorId, data: val('pm-ent-rota-data') }))
      .then(renderRota)
      .catch(function (e) { feedback(e.message, 'err'); });
  }
  document.getElementById('pm-ent-btn-rota').addEventListener('click', carregarRota);

  /* ---------- Acesso do entregador ao app (admin) ---------- */
  /* Código de acesso próprio (aparece só ao gerar) + vínculo
     opcional com usuário do sistema; login/senha ficam de reserva. */
  function modalAcessoEntregador(e) {
    Promise.all([
      get(app.dataset.urlAcessoStatus + qs({ entregador_id: e.id })),
      get(app.dataset.urlUsuarios).catch(function () { return { usuarios: [] }; })
    ]).then(function (res) {
      var a = res[0].acesso || {};
      var usuarios = res[1].usuarios || [];
      var linkApp = app.dataset.urlAppEntregador || '';
      var opcoesUsuarios = '<option value="">Sem vínculo</option>' + usuarios.map(function (u) {
        return '<option value="' + esc(u.id) + '"' + (Number(a.usuario_id) === Number(u.id) ? ' selected' : '') + '>' + esc(u.nome) + '</option>';
      }).join('');
      var modal = abrirModal('Acesso ao app · ' + e.nome,
        '<div class="pm-ent-form">'
        + '<p class="pm-ent-muted">App do entregador: <strong>' + esc(linkApp) + '</strong>'
        + '<br />Código de acesso: <strong>' + (a.tem_codigo_acesso ? 'gerado' + (a.codigo_acesso_gerado_em ? ' em ' + esc(dataBr(a.codigo_acesso_gerado_em)) : '') : 'não gerado') + '</strong>'
        + (a.usuario_id ? '<br />Usuário do sistema: <strong>' + esc(a.usuario_nome || ('#' + a.usuario_id)) + '</strong>' + (a.usuario_ativo === false ? ' (desativado — acesso bloqueado)' : '') : '')
        + (a.tem_acesso ? '<br />Login reserva: <strong>' + esc(a.login) + '</strong>' : '<br />Sem login reserva.')
        + (a.token_ativo ? ' · sessão ativa' : ' · sem sessão ativa')
        + '</p>'
        + '<div id="pm-ent-codigo-novo"></div>'
        + '<div class="pm-ent-grid">'
        + '<div><label for="pm-ent-acesso-usuario">Usuário do sistema vinculado</label>'
        + '<select id="pm-ent-acesso-usuario">' + opcoesUsuarios + '</select></div>'
        + '<div><label for="pm-ent-acesso-login">Login reserva</label>'
        + '<input id="pm-ent-acesso-login" type="text" autocapitalize="none" value="' + esc(a.login || '') + '" /></div>'
        + '<div><label for="pm-ent-acesso-senha">Senha reserva (mín. 6)</label>'
        + '<input id="pm-ent-acesso-senha" type="password" autocomplete="new-password" /></div>'
        + '</div>'
        + '<div class="pm-ent-actions">'
        + '<button type="button" class="pm-ent-btn pm-ent-btn-primary" data-acao="gerar-codigo">' + (a.tem_codigo_acesso ? 'Regenerar código' : 'Gerar código de acesso') + '</button>'
        + '<button type="button" class="pm-ent-btn" data-acao="vincular">Salvar vínculo</button>'
        + '<button type="button" class="pm-ent-btn" data-acao="definir">Definir login reserva</button>'
        + (a.token_ativo ? '<button type="button" class="pm-ent-btn" data-acao="revogar">Revogar sessão</button>' : '')
        + '<button type="button" class="pm-ent-btn" data-acao="fechar-modal">Fechar</button></div>'
        + '<p class="pm-ent-muted">O código aparece uma única vez, ao gerar. Regenerar ou trocar o vínculo derruba a sessão atual; desativar o usuário vinculado bloqueia o acesso.</p></div>');
      function usuarioSelecionado() {
        var v = val('pm-ent-acesso-usuario');
        return v === '' ? null : Number(v);
      }
      modal.querySelector('[data-acao="gerar-codigo"]').addEventListener('click', function () {
        if (a.tem_codigo_acesso && !window.confirm('Regenerar o código? O código atual e a sessão do entregador deixam de valer.')) return;
        post(app.dataset.urlAcessoCodigo, {
          entregador_id: Number(e.id), usuario_vinculo_id: usuarioSelecionado()
        }).then(function (d) {
          document.getElementById('pm-ent-codigo-novo').innerHTML =
            '<p class="pm-ent-muted">Código de acesso (anote agora, não aparece de novo):</p>'
            + '<p style="font-size:1.6em;font-weight:700;letter-spacing:.08em">' + esc(d.codigo_acesso || '') + '</p>';
          feedback('Código gerado. Passe ao entregador junto com o app da loja.', 'ok');
          carregarEntregadores();
        }).catch(function (err) { feedback(err.message, 'err'); });
      });
      modal.querySelector('[data-acao="vincular"]').addEventListener('click', function () {
        post(app.dataset.urlAcessoVincular, {
          entregador_id: Number(e.id), usuario_vinculo_id: usuarioSelecionado()
        }).then(function () {
          feedback('Vínculo salvo. A sessão anterior foi revogada.', 'ok');
          fecharModal(); carregarEntregadores();
        }).catch(function (err) { feedback(err.message, 'err'); });
      });
      modal.querySelector('[data-acao="definir"]').addEventListener('click', function () {
        post(app.dataset.urlAcessoDefinir, {
          entregador_id: Number(e.id),
          login: val('pm-ent-acesso-login').trim(),
          senha: val('pm-ent-acesso-senha'),
          usuario_vinculo_id: usuarioSelecionado()
        }).then(function () {
          feedback('Login reserva definido.', 'ok');
          fecharModal(); carregarEntregadores();
        }).catch(function (err) { feedback(err.message, 'err'); });
      });
      var btnRevogar = modal.querySelector('[data-acao="revogar"]');
      if (btnRevogar) btnRevogar.addEventListener('click', function () {
        post(app.dataset.urlAcessoRevogar, { entregador_id: Number(e.id) })
          .then(function () {
            feedback('Sessão do entregador revogada.', 'ok');
            fecharModal(); carregarEntregadores();
          }).catch(function (err) { feedback(err.message, 'err'); });
      });
    }).catch(function (err) { feedback(err.message, 'err'); });
  }

  /* ---------- Mapa ao vivo (rastreamento em tempo real) ----------
   * Sem biblioteca/iframe externo: a CSP da base (default-src
   * 'self', sem frame-src) bloqueia mapa de fora. Desenho próprio
   * esquemático (SVG, pontos relativos) + link p/ abrir no Maps.
   * Atualiza sozinho a cada 15s só com a aba aberta e a página
   * visível. Sinal/alerta vêm prontos do Painel. */
  var mapaTimer = null;
  var mapaTick = null;
  var mapaDados = null;
  var mapaBuscadoEm = 0;
  var mapaSelecionado = null;
  var mapaHistorico = null; // {chave, em, dados}
  var mapaCarregando = false;

  function iniciarMapa() {
    carregarMapa();
    if (!mapaTimer) {
      mapaTimer = setInterval(function () {
        if (abaAtual === 'mapa' && !document.hidden) carregarMapa(true);
      }, 15000);
    }
    if (!mapaTick) mapaTick = setInterval(atualizarIdadesMapa, 1000);
  }
  function pararMapa() {
    if (mapaTimer) { clearInterval(mapaTimer); mapaTimer = null; }
    if (mapaTick) { clearInterval(mapaTick); mapaTick = null; }
  }
  document.addEventListener('visibilitychange', function () {
    if (!document.hidden && abaAtual === 'mapa') carregarMapa(true);
  });
  var btnMapaAtualizar = document.getElementById('pm-ent-btn-mapa-atualizar');
  if (btnMapaAtualizar) btnMapaAtualizar.addEventListener('click', function () { carregarMapa(); });

  function carregarMapa(silencioso) {
    if (mapaCarregando || !app.dataset.urlMapa) return;
    mapaCarregando = true;
    get(app.dataset.urlMapa).then(function (data) {
      mapaDados = data || {};
      mapaBuscadoEm = Date.now();
      renderMapa();
    }).catch(function (e) {
      var lista = document.getElementById('pm-ent-mapa-lista');
      if (!mapaDados && lista) {
        lista.innerHTML = '<div class="pm-ent-vazio">' + esc(e.message) + '</div>';
      } else if (silencioso) {
        var el = document.getElementById('pm-ent-mapa-atualizado');
        if (el) el.textContent = 'Falha ao atualizar — tentando de novo…';
      } else {
        feedback(e.message, 'err');
      }
    }).then(function () { mapaCarregando = false; });
  }
  function idadeSegMapa(e) {
    var base = e.idade_seg != null ? Number(e.idade_seg) : null;
    if (base == null && e.ultima_posicao_em) {
      var t = Date.parse(String(e.ultima_posicao_em).replace(' ', 'T'));
      if (!isNaN(t)) base = Math.max(0, (Date.now() - t) / 1000);
      else return null;
    }
    if (base == null || isNaN(base)) return null;
    return base + Math.max(0, (Date.now() - mapaBuscadoEm) / 1000);
  }
  function idadeTexto(seg) {
    if (seg == null) return 'sem posição ainda';
    seg = Math.floor(seg);
    if (seg < 5) return 'agora';
    if (seg < 60) return 'há ' + seg + 's';
    if (seg < 3600) return 'há ' + Math.floor(seg / 60) + 'min';
    var h = Math.floor(seg / 3600);
    var m = Math.floor((seg % 3600) / 60);
    return 'há ' + h + 'h' + (m < 10 ? '0' : '') + m;
  }
  function atualizarIdadesMapa() {
    if (abaAtual !== 'mapa' || !mapaDados) return;
    var lista = mapaDados.entregadores || [];
    app.querySelectorAll('[data-mapa-idade]').forEach(function (el) {
      var e = lista.filter(function (x) {
        return String(x.id) === el.dataset.mapaIdade;
      })[0];
      if (e) el.textContent = idadeTexto(idadeSegMapa(e));
    });
    var el = document.getElementById('pm-ent-mapa-atualizado');
    if (el && mapaBuscadoEm) {
      el.textContent = 'Atualizado ' + idadeTexto((Date.now() - mapaBuscadoEm) / 1000)
        + ' · atualiza sozinho';
    }
  }
  function coordMapa(lat, lng) {
    lat = Number(lat); lng = Number(lng);
    if (!isFinite(lat) || !isFinite(lng) || (lat === 0 && lng === 0)) return null;
    if (lat < -90 || lat > 90 || lng < -180 || lng > 180) return null;
    return { latitude: lat, longitude: lng };
  }
  function linkMapsMapa(c) {
    return 'https://www.google.com/maps/search/?api=1&query='
      + encodeURIComponent(c.latitude + ',' + c.longitude);
  }
  /* Projeção simples p/ o desenho esquemático (relativo, sem ruas). */
  function projecaoMapa(pontos, largura, altura, margem) {
    var lats = pontos.map(function (p) { return p.latitude; });
    var lngs = pontos.map(function (p) { return p.longitude; });
    var latMin = Math.min.apply(null, lats), latMax = Math.max.apply(null, lats);
    var lngMin = Math.min.apply(null, lngs), lngMax = Math.max.apply(null, lngs);
    var latC = (latMin + latMax) / 2, lngC = (lngMin + lngMax) / 2;
    var escalaLng = Math.max(0.2, Math.cos(latC * Math.PI / 180));
    var spanLat = Math.max(0.002, latMax - latMin);
    var spanLng = Math.max(0.002, (lngMax - lngMin) * escalaLng);
    var escala = Math.min((largura - margem * 2) / spanLng,
      (altura - margem * 2) / spanLat);
    return function (lat, lng) {
      return [largura / 2 + (lng - lngC) * escalaLng * escala,
        altura / 2 - (lat - latC) * escala];
    };
  }
  function desenhoMapaHtml(entregadores) {
    var pontos = [];
    entregadores.forEach(function (e) {
      var c = coordMapa(e.latitude, e.longitude);
      if (c) pontos.push(c);
      (e.entregas_ativas || []).forEach(function (d) {
        var cd = coordMapa(d.latitude, d.longitude);
        if (cd) pontos.push(cd);
      });
    });
    if (!pontos.length) return '';
    // Mapa com ruas: tiles OSM servidos pela própria base.
    var W = 640, H = 360;
    var lats = pontos.map(function (p) { return p.latitude; });
    var lngs = pontos.map(function (p) { return p.longitude; });
    var latC = (Math.min.apply(null, lats) + Math.max.apply(null, lats)) / 2;
    var lngC = (Math.min.apply(null, lngs) + Math.max.apply(null, lngs)) / 2;
    var span = Math.max(Math.max.apply(null, lats) - Math.min.apply(null, lats),
      Math.max.apply(null, lngs) - Math.min.apply(null, lngs), 0.004);
    var z = Math.max(12, Math.min(17, Math.floor(Math.log2(360 / span)) - 1));
    function mundo(lat, lng) {
      var n = Math.pow(2, z) * 256;
      var x = (lng + 180) / 360 * n;
      var rad = lat * Math.PI / 180;
      var y = (1 - Math.log(Math.tan(rad) + 1 / Math.cos(rad)) / Math.PI) / 2 * n;
      return [x, y];
    }
    var centro = mundo(latC, lngC);
    var ox = centro[0] - W / 2, oy = centro[1] - H / 2;
    function projetar(lat, lng) {
      var m = mundo(lat, lng);
      return [m[0] - ox, m[1] - oy];
    }
    var html = '<svg class="pm-ent-mapa-svg" viewBox="0 0 ' + W + ' ' + H + '" role="img" '
      + 'aria-label="Mapa com ruas: entregadores e destinos">';
    var tileUrl = app.dataset.urlMapaTile || '';
    if (tileUrl) {
      var tx0 = Math.floor(ox / 256), tx1 = Math.floor((ox + W) / 256);
      var ty0 = Math.floor(oy / 256), ty1 = Math.floor((oy + H) / 256);
      for (var tx = tx0; tx <= tx1; tx++) {
        for (var ty = ty0; ty <= ty1; ty++) {
          html += '<image href="' + esc(tileUrl + '?z=' + z + '&x=' + tx + '&y=' + ty)
            + '" x="' + (tx * 256 - ox).toFixed(1) + '" y="' + (ty * 256 - oy).toFixed(1)
            + '" width="256" height="256" />';
        }
      }
    }
    entregadores.forEach(function (e) {
      (e.entregas_ativas || []).forEach(function (d) {
        var cd = coordMapa(d.latitude, d.longitude);
        if (!cd) return;
        var p = projetar(cd.latitude, cd.longitude);
        html += '<circle class="pm-ent-mapa-destino" cx="' + p[0].toFixed(1)
          + '" cy="' + p[1].toFixed(1) + '" r="11" />'
          + '<text class="pm-ent-mapa-parada-numero" x="' + p[0].toFixed(1)
          + '" y="' + (p[1] + 4.5).toFixed(1) + '">' + esc(d.parada_numero || '') + '</text>'
          + '<text class="pm-ent-mapa-rotulo" x="' + p[0].toFixed(1)
          + '" y="' + (p[1] + 26).toFixed(1) + '">' + esc(d.codigo || '') + '</text>';
      });
    });
    entregadores.forEach(function (e) {
      var c = coordMapa(e.latitude, e.longitude);
      if (!c) return;
      var p = projetar(c.latitude, c.longitude);
      var sinal = e.sinal || 'ok';
      html += '<g class="pm-ent-mapa-ponto pm-ent-mapa-sinal-' + esc(sinal)
        + (String(mapaSelecionado) === String(e.id) ? ' pm-ent-mapa-selecionado' : '')
        + '" data-mapa-entregador="' + esc(e.id) + '" tabindex="0" role="button" '
        + 'aria-label="' + esc(e.nome || 'Entregador') + '">'
        + '<circle cx="' + p[0].toFixed(1) + '" cy="' + p[1].toFixed(1) + '" r="13" />'
        + '<text class="pm-ent-mapa-inicial" x="' + p[0].toFixed(1)
        + '" y="' + (p[1] + 5).toFixed(1) + '">'
        + esc(String(e.nome || '?').trim().charAt(0).toUpperCase()) + '</text>'
        + '<text class="pm-ent-mapa-rotulo" x="' + p[0].toFixed(1)
        + '" y="' + (p[1] + 30).toFixed(1) + '">' + esc(e.nome || '') + '</text></g>';
    });
    return html + '</svg>'
      + '<p class="pm-ent-muted">● entregador (última localização, mesmo sem sinal), '
      + 'círculo numerado = parada na ordem da rota. Ruas © OpenStreetMap. Toque num entregador p/ ver entregas e rota.</p>';
  }
  var SINAL_MAPA = {
    ok: ['Ao vivo', 'ok'], atrasado: ['Atrasado', 'warn'],
    sem_sinal: ['Sem sinal', 'err']
  };
  function renderMapa() {
    var desenho = document.getElementById('pm-ent-mapa-desenho');
    var lista = document.getElementById('pm-ent-mapa-lista');
    if (!desenho || !lista) return;
    var entregadores = (mapaDados && mapaDados.entregadores) || [];
    desenho.innerHTML = desenhoMapaHtml(entregadores);
    if (!entregadores.length) {
      lista.innerHTML = '<div class="pm-ent-vazio">Nenhum entregador em rota agora.</div>';
      mapaSelecionado = null;
      var detVazio = document.getElementById('pm-ent-mapa-detalhe');
      if (detVazio) detVazio.innerHTML = '';
      atualizarIdadesMapa();
      return;
    }
    lista.innerHTML = entregadores.map(function (e) {
      var sinal = SINAL_MAPA[e.sinal] || SINAL_MAPA.ok;
      var c = coordMapa(e.latitude, e.longitude);
      var detalhes = [];
      if (e.velocidade_kmh != null) detalhes.push(Math.round(num(e.velocidade_kmh)) + ' km/h');
      if (e.bateria_pct != null) detalhes.push('bateria ' + Math.round(num(e.bateria_pct)) + '%');
      if (e.precisao_m != null) detalhes.push('precisão ±' + Math.round(num(e.precisao_m)) + 'm');
      var ativas = (e.entregas_ativas || []).length;
      return '<article class="pm-ent-item'
        + ((e.alerta || e.sinal === 'atrasado' || e.sinal === 'sem_sinal')
          ? ' pm-ent-mapa-alerta' : '') + '">'
        + '<h4>' + esc(e.nome || 'Entregador') + ' '
        + '<span class="pm-ent-badge pm-ent-badge-' + sinal[1] + '">' + sinal[0] + '</span></h4>'
        + '<p class="pm-ent-muted">'
        + esc([e.veiculo, e.placa, rotuloMaquininha(e)].filter(Boolean).join(' · ') || 'Sem veículo informado')
        + ' · posição <span data-mapa-idade="' + esc(e.id) + '">'
        + esc(idadeTexto(idadeSegMapa(e))) + '</span>'
        + (detalhes.length ? ' · ' + esc(detalhes.join(' · ')) : '')
        + ' · ' + ativas + ' entrega(s) ativa(s)</p>'
        + '<div class="pm-ent-actions">'
        + '<button type="button" class="pm-ent-btn pm-ent-btn-sm" data-mapa-ver="'
        + esc(e.id) + '">Ver entregas e rota</button>'
        + (c ? '<a class="pm-ent-btn pm-ent-btn-sm" target="_blank" rel="noopener" href="'
          + esc(linkMapsMapa(c)) + '">Abrir no Maps</a>' : '')
        + '</div></article>';
    }).join('');
    atualizarIdadesMapa();
    if (mapaSelecionado != null) renderDetalheMapa(false);
  }
  function hojeMapa() {
    var d = new Date();
    var mm = String(d.getMonth() + 1), dd = String(d.getDate());
    return d.getFullYear() + '-' + (mm.length < 2 ? '0' : '') + mm
      + '-' + (dd.length < 2 ? '0' : '') + dd;
  }
  function historicoMapaHtml(dados) {
    var pontos = (dados && dados.pontos) || [];
    if (!pontos.length) {
      return '<p class="pm-ent-muted">Sem pontos de rota hoje ainda.</p>';
    }
    var coords = pontos.map(function (p) { return coordMapa(p.latitude, p.longitude); })
      .filter(Boolean);
    var html = '<p class="pm-ent-muted">Rota de hoje: '
      + esc(num(dados.distancia_km).toLocaleString('pt-BR',
        { minimumFractionDigits: 1, maximumFractionDigits: 1 })) + ' km · '
      + esc(String(dados.inicio || '').slice(11, 16) || '—') + ' às '
      + esc(String(dados.fim || '').slice(11, 16) || '—') + ' · '
      + pontos.length + ' ponto(s)</p>';
    if (coords.length > 1) {
      var projetar = projecaoMapa(coords, 640, 240, 30);
      var linha = coords.map(function (c) {
        var p = projetar(c.latitude, c.longitude);
        return p[0].toFixed(1) + ',' + p[1].toFixed(1);
      }).join(' ');
      var ini = projetar(coords[0].latitude, coords[0].longitude);
      var fim = projetar(coords[coords.length - 1].latitude,
        coords[coords.length - 1].longitude);
      html += '<svg class="pm-ent-mapa-svg pm-ent-mapa-svg-rota" viewBox="0 0 640 240" '
        + 'role="img" aria-label="Trajeto de hoje (esquemático)">'
        + '<polyline class="pm-ent-mapa-trajeto" points="' + linha + '" />'
        + '<circle class="pm-ent-mapa-inicio" cx="' + ini[0].toFixed(1)
        + '" cy="' + ini[1].toFixed(1) + '" r="7" />'
        + '<circle class="pm-ent-mapa-fim" cx="' + fim[0].toFixed(1)
        + '" cy="' + fim[1].toFixed(1) + '" r="7" /></svg>';
    }
    var ultima = coords[coords.length - 1];
    if (ultima) {
      html += '<div class="pm-ent-actions"><a class="pm-ent-btn pm-ent-btn-sm" '
        + 'target="_blank" rel="noopener" href="' + esc(linkMapsMapa(ultima))
        + '">Abrir última posição no Maps</a></div>';
    }
    return html;
  }
  function renderDetalheMapa(forcarHistorico) {
    var det = document.getElementById('pm-ent-mapa-detalhe');
    if (!det) return;
    var e = ((mapaDados && mapaDados.entregadores) || []).filter(function (x) {
      return String(x.id) === String(mapaSelecionado);
    })[0];
    if (!e) { det.innerHTML = ''; return; }
    var ativas = e.entregas_ativas || [];
    var html = '<article class="pm-ent-item"><h4>' + esc(e.nome || 'Entregador')
      + ' — entregas ativas</h4>';
    html += ativas.length ? ativas.map(function (d) {
      var cd = coordMapa(d.latitude, d.longitude);
      return '<p><strong>' + esc(d.parada_numero || '') + '.</strong> '
        + esc(d.codigo || ('#' + d.id)) + ' · ' + esc(d.cliente_nome || 'Cliente')
        + (d.bairro ? ' · ' + esc(d.bairro) : '') + ' ' + badgeStatus(d.status) + seloTroco(d)
        + (cd ? ' <a target="_blank" rel="noopener" href="' + esc(linkMapsMapa(cd))
          + '">Maps</a>' : '') + '</p>';
    }).join('') : '<p class="pm-ent-muted">Nenhuma entrega ativa.</p>';
    html += '<div id="pm-ent-mapa-historico"></div>'
      + '<div class="pm-ent-actions"><button type="button" class="pm-ent-btn pm-ent-btn-sm" '
      + 'data-mapa-fechar="1">Fechar</button></div></article>';
    det.innerHTML = html;
    var histEl = document.getElementById('pm-ent-mapa-historico');
    var chave = e.id + '|' + hojeMapa();
    var fresco = mapaHistorico && mapaHistorico.chave === chave
      && Date.now() - mapaHistorico.em < 60000;
    if (fresco && !forcarHistorico) {
      histEl.innerHTML = historicoMapaHtml(mapaHistorico.dados);
      return;
    }
    histEl.innerHTML = '<p class="pm-ent-muted">Carregando rota do dia…</p>';
    if (!app.dataset.urlRotaHistorico) return;
    get(app.dataset.urlRotaHistorico + qs({ entregador_id: e.id, data: hojeMapa() }))
      .then(function (dados) {
        mapaHistorico = { chave: chave, em: Date.now(), dados: dados || {} };
        var el = document.getElementById('pm-ent-mapa-historico');
        if (el && String(mapaSelecionado) === String(e.id)) {
          el.innerHTML = historicoMapaHtml(mapaHistorico.dados);
        }
      }).catch(function (err) {
        var el = document.getElementById('pm-ent-mapa-historico');
        if (el) el.innerHTML = '<p class="pm-ent-muted">' + esc(err.message) + '</p>';
      });
  }
  function selecionarEntregadorMapa(id) {
    mapaSelecionado = id;
    renderMapa();
    renderDetalheMapa(true);
    var det = document.getElementById('pm-ent-mapa-detalhe');
    if (det) det.scrollIntoView({ block: 'nearest' });
  }
  ['pm-ent-mapa-lista', 'pm-ent-mapa-desenho', 'pm-ent-mapa-detalhe'].forEach(function (idEl) {
    var el = document.getElementById(idEl);
    if (!el) return;
    el.addEventListener('click', function (ev) {
      var fechar = ev.target.closest ? ev.target.closest('[data-mapa-fechar]') : null;
      if (fechar) {
        mapaSelecionado = null;
        document.getElementById('pm-ent-mapa-detalhe').innerHTML = '';
        renderMapa();
        return;
      }
      var alvo = ev.target.closest
        ? ev.target.closest('[data-mapa-ver], [data-mapa-entregador]') : null;
      if (alvo) {
        selecionarEntregadorMapa(alvo.dataset.mapaVer || alvo.dataset.mapaEntregador);
      }
    });
    el.addEventListener('keydown', function (ev) {
      if (ev.key !== 'Enter' && ev.key !== ' ') return;
      var alvo = ev.target.closest ? ev.target.closest('[data-mapa-entregador]') : null;
      if (alvo) { ev.preventDefault(); selecionarEntregadorMapa(alvo.dataset.mapaEntregador); }
    });
  });


  /* ---------- Mensagens dos entregadores (lado da loja) ----------
   * Contador de atenção (mensagem nova + vale pedido) na aba e em
   * aviso visível em qualquer aba, atualizado de 30 em 30s e ao
   * voltar p/ a página. Lista por entregador, conversa, responder
   * (vai p/ o app dele) e marcar lida. Vale solicitado continua
   * chamando atenção até o Financeiro gerar/cancelar. */
  var conversasCache = [];
  var conversaAbertaId = null;
  var contadorMensagens = { nao_lidas: 0, vales_solicitados: 0, total: 0 };
  var tituloOriginal = document.title;
  function aplicarContadorMensagens(c) {
    if (!c) return;
    contadorMensagens = {
      nao_lidas: Number(c.nao_lidas || 0),
      vales_solicitados: Number(c.vales_solicitados || 0),
      total: Number(c.total || 0)
    };
    ['pm-ent-msg-badge', 'pm-ent-msg-badge-secao'].forEach(function (id) {
      var el = document.getElementById(id);
      if (!el) return;
      el.hidden = contadorMensagens.total <= 0;
      el.textContent = contadorMensagens.total > 99 ? '99+' : String(contadorMensagens.total);
      el.title = contadorMensagens.nao_lidas + ' mensagem(ns) nova(s), '
        + contadorMensagens.vales_solicitados + ' vale(s) pedido(s)';
    });
    document.title = contadorMensagens.total > 0
      ? '(' + contadorMensagens.total + ') ' + tituloOriginal : tituloOriginal;
    atualizarAvisoMensagens();
  }
  function atualizarAvisoMensagens() {
    var aviso = document.getElementById('pm-ent-msg-aviso');
    if (!aviso) return;
    var mostrar = PODE.operar && contadorMensagens.total > 0 && abaAtual !== 'mensagens';
    aviso.hidden = !mostrar;
    if (!mostrar) return;
    var partes = [];
    if (contadorMensagens.nao_lidas > 0) {
      partes.push(contadorMensagens.nao_lidas + ' mensagem(ns) nova(s) de entregador');
    }
    if (contadorMensagens.vales_solicitados > 0) {
      partes.push(contadorMensagens.vales_solicitados
        + ' vale(s) pedido(s) aguardando o Financeiro');
    }
    document.getElementById('pm-ent-msg-aviso-texto').textContent =
      'Atenção: ' + partes.join(' e ') + '.';
  }
  function buscarContadorMensagens() {
    if (!PODE.operar || !app.dataset.urlMensagensContador) return;
    get(app.dataset.urlMensagensContador).then(function (data) {
      var antes = contadorMensagens.total;
      aplicarContadorMensagens(data.contador);
      if (abaAtual === 'mensagens' && contadorMensagens.total !== antes) {
        carregarMensagens();
      }
    }).catch(function () { /* contador é acessório: mantém o último */ });
  }
  function renderListaMensagens() {
    var el = document.getElementById('pm-ent-msg-lista');
    if (!el) return;
    var busca = val('pm-ent-msg-busca').trim().toLowerCase();
    var lista = conversasCache.filter(function (c) {
      return !busca || String(c.entregador_nome || '').toLowerCase().indexOf(busca) >= 0;
    });
    if (!lista.length) {
      el.innerHTML = '<div class="pm-ent-vazia">'
        + (busca ? 'Nenhum entregador com esse nome.' : 'Nenhum entregador cadastrado.') + '</div>';
      return;
    }
    el.innerHTML = lista.map(function (c) {
      var ultima = c.ultima
        ? (c.ultima.autor === 'central' ? 'Você: ' : '') + c.ultima.texto : 'Sem mensagens ainda.';
      return '<button type="button" class="pm-ent-msg-item'
        + (Number(c.atencao) > 0 ? ' pm-ent-msg-item-atencao' : '')
        + (String(conversaAbertaId) === String(c.entregador_id) ? ' pm-ent-msg-item-aberta' : '')
        + '" data-msg-entregador="' + esc(c.entregador_id) + '">'
        + '<span class="pm-ent-msg-item-topo"><strong>' + esc(c.entregador_nome) + '</strong>'
        + (c.ativo ? '' : ' <span class="pm-ent-badge pm-ent-badge-err">Desativado</span>')
        + (Number(c.nao_lidas) > 0
          ? ' <span class="pm-ent-badge pm-ent-badge-warn">' + esc(c.nao_lidas) + ' nova(s)</span>' : '')
        + (Number(c.vales_solicitados) > 0
          ? ' <span class="pm-ent-badge pm-ent-badge-warn">Vale pedido</span>' : '')
        + '</span>'
        + '<span class="pm-ent-msg-item-texto">' + esc(ultima) + '</span>'
        + (c.ultima ? '<span class="pm-ent-msg-item-data">' + esc(dataBr(c.ultima.criado_em)) + '</span>' : '')
        + '</button>';
    }).join('');
    el.querySelectorAll('[data-msg-entregador]').forEach(function (btn) {
      btn.addEventListener('click', function () { abrirConversa(btn.dataset.msgEntregador); });
    });
  }
  function carregarMensagens() {
    if (!app.dataset.urlMensagens) return;
    get(app.dataset.urlMensagens).then(function (data) {
      conversasCache = data.conversas || [];
      aplicarContadorMensagens(data.contador);
      renderListaMensagens();
      if (conversaAbertaId) abrirConversa(conversaAbertaId, true);
    }).catch(function (e) { feedback(e.message, 'err'); });
  }
  function valeMensagemHtml(v) {
    var solicitado = v.status === 'solicitado';
    var valor = v.solicitado_valor != null ? v.solicitado_valor : v.valor;
    return '<div class="pm-ent-msg-vale">'
      + '<strong>' + (solicitado ? 'Vale pedido' : 'Vale gerado') + '</strong> '
      + esc(v.codigo || '') + (Number(valor) > 0 ? ' · ' + moeda(valor) : ' · valor não informado')
      + ' · ' + esc(dataBr(v.created_at))
      + '<p class="pm-ent-muted">' + (solicitado
        ? 'Aguardando o Financeiro gerar (Faturamento → Entregadores). Responder aqui não gera o vale.'
        : 'Gerado pelo Financeiro, aguardando o entregador aceitar no app.') + '</p></div>';
  }
  function abrirConversa(entregadorId, silencioso) {
    conversaAbertaId = entregadorId;
    renderListaMensagens();
    get(app.dataset.urlMensagens + qs({ entregador_id: entregadorId })).then(function (data) {
      aplicarContadorMensagens(data.contador);
      var ent = data.entregador || {};
      var caixa = document.getElementById('pm-ent-msg-conversa');
      var msgs = data.mensagens || [];
      caixa.innerHTML = '<h4 class="pm-ent-msg-conversa-titulo">' + esc(ent.nome || 'Entregador')
        + (ent.ativo ? '' : ' <span class="pm-ent-badge pm-ent-badge-err">Desativado</span>') + '</h4>'
        + (data.vales || []).map(valeMensagemHtml).join('')
        + '<div class="pm-ent-msg-bolhas" id="pm-ent-msg-bolhas">'
        + (msgs.length ? msgs.map(function (m) {
            var daLoja = m.autor === 'central';
            return '<div class="pm-ent-msg-bolha' + (daLoja ? ' pm-ent-msg-bolha-loja' : '')
              + (m.nao_lida ? ' pm-ent-msg-bolha-nova' : '') + '">'
              + (m.tipo === 'vale' ? '<span class="pm-ent-badge pm-ent-badge-warn">Vale</span> ' : '')
              + (m.nao_lida ? '<span class="pm-ent-badge pm-ent-badge-warn">Nova</span> ' : '')
              + '<p>' + esc(m.texto) + '</p>'
              + '<span class="pm-ent-msg-bolha-meta">'
              + esc(daLoja ? (m.enviado_por_nome || 'Loja') : (ent.nome || 'Entregador'))
              + ' · ' + esc(dataBr(m.criado_em))
              + (daLoja && m.lida_em ? ' · lida ' + esc(dataBr(m.lida_em)) : '')
              + (m.nao_lida
                ? ' <button type="button" class="pm-ent-btn pm-ent-btn-sm" data-msg-lida="'
                  + esc(m.id) + '">Marcar lida</button>' : '')
              + '</span></div>';
          }).join('')
          : '<div class="pm-ent-vazia">Nenhuma mensagem ainda. Responda abaixo p/ falar com ele no app.</div>')
        + '</div>';
      document.getElementById('pm-ent-msg-responder').hidden = false;
      var bolhas = document.getElementById('pm-ent-msg-bolhas');
      if (bolhas) bolhas.scrollTop = bolhas.scrollHeight;
      if (!silencioso && window.innerWidth <= 720) {
        var col = document.getElementById('pm-ent-msg-conversa-col');
        if (col && col.scrollIntoView) col.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    }).catch(function (e) { feedback(e.message, 'err'); });
  }
  function recarregarMensagens() {
    carregarMensagens();
  }
  var btnMsgAvisoAbrir = document.getElementById('pm-ent-msg-aviso-abrir');
  if (btnMsgAvisoAbrir) btnMsgAvisoAbrir.addEventListener('click', function () {
    mostrarAba('mensagens');
    var secao = app.querySelector('[data-secao="mensagens"]');
    if (secao && secao.scrollIntoView) secao.scrollIntoView({ behavior: 'smooth', block: 'start' });
  });
  var buscaMsg = document.getElementById('pm-ent-msg-busca');
  if (buscaMsg) buscaMsg.addEventListener('input', renderListaMensagens);
  var btnMsgAtualizar = document.getElementById('pm-ent-msg-atualizar');
  if (btnMsgAtualizar) btnMsgAtualizar.addEventListener('click', recarregarMensagens);
  var btnMsgLidaTodas = document.getElementById('pm-ent-msg-lida-todas');
  if (btnMsgLidaTodas) btnMsgLidaTodas.addEventListener('click', function () {
    btnMsgLidaTodas.disabled = true;
    post(app.dataset.urlMensagensLida, {}).then(function (data) {
      aplicarContadorMensagens(data.contador);
      feedback(data.marcadas > 0
        ? data.marcadas + ' mensagem(ns) marcada(s) como lida(s).'
          + (contadorMensagens.vales_solicitados > 0
            ? ' Vale pedido continua no contador até o Financeiro gerar/cancelar.' : '')
        : 'Nenhuma mensagem nova p/ marcar.', 'ok');
      recarregarMensagens();
    }).catch(function (e) { feedback(e.message, 'err'); })
      .then(function () { btnMsgLidaTodas.disabled = false; });
  });
  var btnMsgLida = document.getElementById('pm-ent-msg-lida');
  if (btnMsgLida) btnMsgLida.addEventListener('click', function () {
    if (!conversaAbertaId) return;
    btnMsgLida.disabled = true;
    post(app.dataset.urlMensagensLida, { entregador_id: Number(conversaAbertaId) })
      .then(function (data) {
        aplicarContadorMensagens(data.contador);
        feedback(data.marcadas > 0
          ? 'Mensagens dele marcadas como lidas.' : 'Nenhuma mensagem nova dele.', 'ok');
        recarregarMensagens();
      }).catch(function (e) { feedback(e.message, 'err'); })
      .then(function () { btnMsgLida.disabled = false; });
  });
  var caixaConversa = document.getElementById('pm-ent-msg-conversa');
  if (caixaConversa) caixaConversa.addEventListener('click', function (ev) {
    var btn = ev.target.closest ? ev.target.closest('[data-msg-lida]') : null;
    if (!btn) return;
    btn.disabled = true;
    post(app.dataset.urlMensagensLida, { id: Number(btn.dataset.msgLida) })
      .then(function (data) {
        aplicarContadorMensagens(data.contador);
        recarregarMensagens();
      }).catch(function (e) { feedback(e.message, 'err'); btn.disabled = false; });
  });
  function enviarRespostaMensagem() {
    var texto = val('pm-ent-msg-texto').trim();
    if (!conversaAbertaId) { feedback('Escolha um entregador.', 'warn'); return; }
    if (!texto) { feedback('Escreva a resposta.', 'warn'); return; }
    var btn = document.getElementById('pm-ent-msg-enviar');
    btn.disabled = true;
    post(app.dataset.urlMensagensResponder,
      { entregador_id: Number(conversaAbertaId), texto: texto })
      .then(function (data) {
        document.getElementById('pm-ent-msg-texto').value = '';
        aplicarContadorMensagens(data.contador);
        feedback((data.avisos || []).join(' ') || 'Resposta enviada.', 'ok');
        recarregarMensagens();
      }).catch(function (e) { feedback(e.message, 'err'); })
      .then(function () { btn.disabled = false; });
  }
  var btnMsgEnviar = document.getElementById('pm-ent-msg-enviar');
  if (btnMsgEnviar) btnMsgEnviar.addEventListener('click', enviarRespostaMensagem);
  var textoMsg = document.getElementById('pm-ent-msg-texto');
  if (textoMsg) textoMsg.addEventListener('keydown', function (ev) {
    if (ev.key === 'Enter' && (ev.ctrlKey || ev.metaKey)) enviarRespostaMensagem();
  });
  function iniciarMensagens() {
    buscarContadorMensagens();
    window.setInterval(function () {
      if (!document.hidden) buscarContadorMensagens();
    }, 30000);
    document.addEventListener('visibilitychange', function () {
      if (!document.hidden) buscarContadorMensagens();
    });
  }

  /* ---------- Início ---------- */
  preencherSelectsEntregadores();
  carregarQuadro();
  carregarLista(true);
  iniciarMensagens();

  /* ---- Alertas p/ entregador (app confirma/recusa/responde) ---- */
  var ROTULO_ALERTA = { enviado: 'Enviado', lido: 'Lido',
    confirmado: 'Confirmado', recusado: 'Recusado', respondido: 'Respondido' };
  function carregarAlertas() {
    var sel = document.getElementById('pm-ent-alerta-entregador');
    if (sel && entregadores.length) {
      sel.innerHTML = entregadores.filter(function (e) { return e.ativo; })
        .map(function (e) {
          return '<option value="' + esc(e.id) + '">' + esc(e.nome) + '</option>';
        }).join('') || '<option value="">Nenhum entregador ativo</option>';
    }
    var caixa = document.getElementById('pm-ent-alertas');
    if (!caixa || !app.dataset.urlAlertas) return;
    get(app.dataset.urlAlertas).then(function (data) {
      var lista = data.alertas || [];
      caixa.innerHTML = lista.length ? lista.map(function (a) {
        return '<div class="pm-ent-item"><strong>'
          + esc(ROTULO_ALERTA[a.status] || a.status) + '</strong> · '
          + esc(a.entregador_nome || 'Entregador')
          + (a.origem_ref ? ' · ' + esc(a.origem_ref) : '')
          + ' · ' + esc(dataBr(a.criado_em))
          + '<p>' + esc(a.texto) + '</p>'
          + (a.resposta_texto ? '<p>Resposta: ' + esc(a.resposta_texto) + '</p>' : '')
          + '</div>';
      }).join('') : '<div class="pm-ent-vazia">Nenhum alerta enviado ainda.</div>';
    }).catch(function () { /* status é acessório */ });
  }
  var btnAlerta = document.getElementById('pm-ent-btn-alerta');
  if (btnAlerta) btnAlerta.addEventListener('click', function () {
    var entregadorId = val('pm-ent-alerta-entregador');
    var texto = val('pm-ent-alerta-texto').trim();
    if (!entregadorId) { feedback('Escolha o entregador.', 'warn'); return; }
    if (!texto) { feedback('Escreva a mensagem do alerta.', 'warn'); return; }
    btnAlerta.disabled = true;
    post(app.dataset.urlAlertaEnviar,
      { entregador_id: Number(entregadorId), texto: texto, origem_tipo: 'entregas' })
      .then(function (data) {
        feedback(data.mensagem || 'Alerta enviado.', 'ok');
        document.getElementById('pm-ent-alerta-texto').value = '';
        carregarAlertas();
      }).catch(function (e) { feedback(e.message, 'err'); })
      .then(function () { btnAlerta.disabled = false; });
  });
  var btnAlertasAtualizar = document.getElementById('pm-ent-btn-alertas-atualizar');
  if (btnAlertasAtualizar) btnAlertasAtualizar.addEventListener('click', carregarAlertas);
})();
