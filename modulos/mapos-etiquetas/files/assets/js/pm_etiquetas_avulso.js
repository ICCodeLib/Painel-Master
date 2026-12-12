'use strict';
/* Gerenciador de Impressões — imprimir avulso em lote (remarcação).
 * Busca produto/OS pelo Painel, monta lista com quantidades, confere
 * o app/impressora deste terminal (PM-Impressao.exe) antes de
 * imprimir e abre a folha pela rota etiquetas/imprimir. */
(function () {
  if (window.__pmEtiquetasAvulso) return;
  window.__pmEtiquetasAvulso = true;
  var app = document.getElementById('pm-etiquetas-app');
  if (!app || app.dataset.pagina !== 'avulso') return;
  var alerta = document.getElementById('pm-etq-js-alerta');
  if (alerta) alerta.hidden = true;

  var dados = {};
  try { dados = JSON.parse(document.getElementById('pm-etiquetas-dados').textContent || '{}'); } catch (e) {}
  var estado = dados.estado || {};
  var catalogo = estado.catalogo || { situacoes: {} };
  var csrfName = app.dataset.csrfName || '';
  var csrfHash = app.dataset.csrfHash || '';
  var lista = {}; // chave tipo:id -> {tipo,id,titulo,quantidade}
  var terminalConferido = null; // {ok, texto, impressoras:[]}

  function esc(v) {
    return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function feedback(msg, tipo) {
    // Erro não deixa "Carregando…" para sempre (1.0.1).
    if (msg && tipo === 'err') {
      document.querySelectorAll('*').forEach(function (el) {
        if (!el.children.length && /^Carregando/.test(el.textContent.trim())) el.textContent = msg;
      });
    }
    var el = document.getElementById('pm-av-feedback');
    el.hidden = !msg;
    el.className = 'pm-etq-alert pm-etq-alert-' + (tipo || 'ok');
    el.textContent = msg || '';
  }
  function get(url) {
    return fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j.csrf_hash) csrfHash = j.csrf_hash;
        if (!j.ok) throw new Error(j.error || 'Falha na busca.');
        return j.data || {};
      });
  }
  var selSituacao = document.getElementById('pm-av-situacao');
  var selModelo = document.getElementById('pm-av-modelo');
  function situacao() { return selSituacao.value; }
  function origem() { return (catalogo.situacoes[situacao()] || {}).origem || 'produto'; }
  function preencherModelos() {
    var modelos = (estado.modelos || []).filter(function (m) { return m.situacao === situacao(); });
    selModelo.innerHTML = modelos.map(function (m) {
      return '<option value="' + m.id + '"' + (m.padrao ? ' selected' : '') + '>'
        + esc(m.nome) + (m.padrao ? ' ★' : '') + '</option>';
    }).join('') || '<option value="">Sem modelo nesta situação</option>';
  }
  selSituacao.innerHTML = Object.keys(catalogo.situacoes || {}).map(function (k) {
    return '<option value="' + esc(k) + '">' + esc(catalogo.situacoes[k].rotulo || k) + '</option>';
  }).join('');
  if (catalogo.situacoes.prateleira) selSituacao.value = 'prateleira';
  selSituacao.addEventListener('change', preencherModelos);
  preencherModelos();
  var formatoPadrao = (estado.config || {}).formato_padrao;
  if (formatoPadrao) document.getElementById('pm-av-formato').value = formatoPadrao;

  function desenharLista() {
    var itens = Object.keys(lista).map(function (k) { return lista[k]; });
    var total = itens.reduce(function (s, i) { return s + i.quantidade; }, 0);
    document.getElementById('pm-av-total').textContent = itens.length
      ? itens.length + ' item(ns) · ' + total + ' etiqueta(s)' : '';
    document.getElementById('pm-av-lista').innerHTML = itens.length
      ? '<div class="pm-etq-tabela-wrap"><table class="pm-etq-tabela"><thead><tr>'
        + '<th>Item</th><th>Qtd.</th><th></th></tr></thead><tbody>'
        + itens.map(function (i) {
          var chave = i.tipo + ':' + i.id;
          return '<tr><td>' + esc(i.titulo) + '</td>'
            + '<td><input type="number" min="1" max="200" value="' + i.quantidade
            + '" data-qtd="' + esc(chave) + '" aria-label="Quantidade" /></td>'
            + '<td><button type="button" class="pm-etq-btn pm-etq-btn-sm" data-remover="'
            + esc(chave) + '">Remover</button></td></tr>';
        }).join('') + '</tbody></table></div>'
      : '<div class="pm-etq-vazio">Nada na lista. Busque acima e adicione.</div>';
    document.querySelectorAll('[data-qtd]').forEach(function (input) {
      input.addEventListener('change', function () {
        var item = lista[input.dataset.qtd];
        if (item) item.quantidade = Math.max(1, Math.min(200, parseInt(input.value, 10) || 1));
        desenharLista();
      });
    });
    document.querySelectorAll('[data-remover]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        delete lista[btn.dataset.remover];
        desenharLista();
      });
    });
  }
  function adicionar(tipo, id, titulo) {
    var chave = tipo + ':' + id;
    if (lista[chave]) lista[chave].quantidade = Math.min(200, lista[chave].quantidade + 1);
    else lista[chave] = { tipo: tipo, id: id, titulo: titulo, quantidade: 1 };
    desenharLista();
    feedback(titulo + ' na lista.', 'ok');
  }

  function buscar() {
    var termo = document.getElementById('pm-av-busca').value.trim();
    var tipo = origem();
    var box = document.getElementById('pm-av-resultados');
    if (tipo !== 'produto' && tipo !== 'os') {
      // Pedido/troca/lote/equipamento: ids digitados/bipados.
      var ids = termo.split(/[\s,;]+/).map(function (v) { return parseInt(v, 10); })
        .filter(function (v) { return v > 0; });
      if (!ids.length) { feedback('Digite o número (ou vários, separados por vírgula).', 'warn'); return; }
      ids.forEach(function (id) { adicionar(tipo, id, tipo + ' #' + id); });
      document.getElementById('pm-av-busca').value = '';
      return;
    }
    box.innerHTML = '<div class="pm-etq-vazio">Buscando…</div>';
    var url = (tipo === 'os' ? app.dataset.urlOs : app.dataset.urlProdutos)
      + '?busca=' + encodeURIComponent(termo);
    get(url).then(function (d) {
      var itens = tipo === 'os' ? (d.os || []) : (d.produtos || []);
      if (!itens.length) {
        box.innerHTML = '<div class="pm-etq-vazio">Nada encontrado para “' + esc(termo) + '”.</div>';
        return;
      }
      box.innerHTML = '<div class="pm-etq-tabela-wrap"><table class="pm-etq-tabela"><tbody>'
        + itens.map(function (i) {
          var titulo = tipo === 'os'
            ? 'OS #' + i.id + ' · ' + (i.cliente || '') + (i.equipamento ? ' · ' + i.equipamento : '')
            : (i.descricao || ('Produto #' + i.id))
              + (i.codigo_barras ? ' · ' + i.codigo_barras : '')
              + ' · R$ ' + Number(i.preco_venda || 0).toFixed(2).replace('.', ',')
              + (i.estoque != null ? ' · estoque ' + i.estoque : '');
          return '<tr><td>' + esc(titulo) + '</td><td>'
            + '<button type="button" class="pm-etq-btn pm-etq-btn-sm" data-adicionar="'
            + i.id + '" data-titulo="' + esc(titulo) + '">Adicionar</button></td></tr>';
        }).join('') + '</tbody></table></div>';
      box.querySelectorAll('[data-adicionar]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          adicionar(tipo, parseInt(btn.dataset.adicionar, 10), btn.dataset.titulo);
        });
      });
      // Bipe exato (1 resultado): entra direto na lista.
      if (itens.length === 1 && termo !== '') {
        var unico = box.querySelector('[data-adicionar]');
        if (unico) unico.click();
        document.getElementById('pm-av-busca').value = '';
      }
    }).catch(function (e) {
      box.innerHTML = '';
      feedback(e.message, 'err');
    });
  }
  document.getElementById('pm-av-btn-buscar').addEventListener('click', buscar);
  document.getElementById('pm-av-busca').addEventListener('keydown', function (ev) {
    if (ev.key === 'Enter') { ev.preventDefault(); buscar(); }
  });
  document.getElementById('pm-av-limpar').addEventListener('click', function () {
    lista = {};
    desenharLista();
  });

  /* Conferir app/impressora do terminal antes de imprimir. */
  function impressoraPadrao() {
    var padrao = (estado.padroes || []).filter(function (p) {
      return p.tipo_impressao === situacao();
    })[0];
    return padrao ? padrao.impressora : null;
  }
  function conferir() {
    var el = document.getElementById('pm-av-terminal');
    el.textContent = 'Conferindo o app deste terminal…';
    if (!window.PMImpressaoLocal) {
      terminalConferido = { ok: false, impressoras: [],
        texto: 'App de impressão local não carregou; imprimir vai pelo navegador.' };
      el.textContent = terminalConferido.texto;
      return Promise.resolve(terminalConferido);
    }
    return window.PMImpressaoLocal.estado().then(function (est) {
      var impressoras = est.impressoras || [];
      var nomes = impressoras.map(function (i) { return i.nome || i.name || ''; }).filter(Boolean);
      var padrao = impressoraPadrao();
      var aviso = '';
      if (padrao && padrao.nome_windows && nomes.length
          && nomes.indexOf(padrao.nome_windows) < 0) {
        aviso = ' Atenção: a impressora padrão “' + padrao.nome_windows
          + '” não aparece neste terminal.';
      }
      terminalConferido = { ok: true, impressoras: nomes,
        texto: 'App aberto' + (est.versao ? ' (v' + est.versao + ')' : '')
          + ' · ' + nomes.length + ' impressora(s) no terminal'
          + (est.logs_pendentes ? ' · ' + est.logs_pendentes + ' impressão(ões) na fila p/ sincronizar' : '')
          + '.' + aviso };
      el.textContent = terminalConferido.texto;
      return terminalConferido;
    }).catch(function () {
      terminalConferido = { ok: false, impressoras: [],
        texto: 'App de impressão não respondeu neste terminal (abra o PM-Impressao.exe). '
          + 'Imprimir segue pela janela do navegador.' };
      el.textContent = terminalConferido.texto;
      return terminalConferido;
    });
  }
  document.getElementById('pm-av-btn-conferir').addEventListener('click', conferir);

  document.getElementById('pm-av-imprimir').addEventListener('click', function () {
    var itens = Object.keys(lista).map(function (k) { return lista[k]; });
    if (!itens.length) { feedback('Adicione ao menos um item na lista.', 'warn'); return; }
    if (!selModelo.value) { feedback('Sem modelo nesta situação. Crie um no Gerenciador.', 'warn'); return; }
    conferir().then(function (conf) {
      if (!conf.ok && !window.confirm(conf.texto + '\n\nImprimir mesmo assim pelo navegador?')) return;
      var form = document.createElement('form');
      form.method = 'post';
      form.action = app.dataset.urlImprimir;
      form.target = '_blank';
      var campoCsrf = document.createElement('input');
      campoCsrf.type = 'hidden'; campoCsrf.name = csrfName; campoCsrf.value = csrfHash;
      form.appendChild(campoCsrf);
      var campo = document.createElement('input');
      campo.type = 'hidden'; campo.name = 'payload';
      campo.value = JSON.stringify({
        situacao: situacao(),
        modelo_id: parseInt(selModelo.value, 10) || null,
        formato: document.getElementById('pm-av-formato').value,
        origem: 'avulso',
        itens: itens.map(function (i) {
          return { tipo: i.tipo, id: i.id, quantidade: i.quantidade };
        })
      });
      form.appendChild(campo);
      document.body.appendChild(form);
      form.submit();
      form.remove();
      feedback('Folha de etiquetas aberta em outra aba.', 'ok');
    });
  });
  desenharLista();
})();
