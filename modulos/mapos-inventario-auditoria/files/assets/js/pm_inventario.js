'use strict';
/* Inventário e Auditoria v1.0.1 — tela só apresentação; dados pelo
 * Painel via controller ajax_* da base. POSTs serializados numa fila
 * única com renovação de CSRF em toda resposta e repetição única em
 * 403 sem JSON (guia itens 58/60). Sem style= nem JS inline (CSP). */
(function () {
  if (window.__pmInventarioCarregado) return; window.__pmInventarioCarregado = true;
  var __alerta = document.getElementById('pm-inv-js-alerta'); if (__alerta) __alerta.hidden = true;
  var app = document.getElementById('pm-inventario-app');
  if (!app) return;
  var dados = {};
  try { dados = JSON.parse(document.getElementById('pm-inventario-dados').textContent || '{}'); } catch (e) { dados = {}; }
  var csrfName = app.dataset.csrfName || '';
  var csrfHash = app.dataset.csrfHash || '';
  var fila = Promise.resolve();
  var pagina = app.dataset.pagina || 'lista';
  var ehAdmin = !!(dados.usuarioPainel && dados.usuarioPainel.admin);
  var podeExportar = !!(dados.usuarioPainel && dados.usuarioPainel.pode_exportar);
  var podeImportar = !!(dados.usuarioPainel && dados.usuarioPainel.pode_importar);
  var etiquetasDisponivel = !!dados.etiquetasDisponivel;
  var audioCtx = null;
  function bipe(ok) {
    try {
      audioCtx = audioCtx || new (window.AudioContext || window.webkitAudioContext)();
      var osc = audioCtx.createOscillator(), ganho = audioCtx.createGain();
      osc.frequency.value = ok ? 1568 : 220;
      ganho.gain.value = 0.08;
      osc.connect(ganho); ganho.connect(audioCtx.destination);
      osc.start(); osc.stop(audioCtx.currentTime + (ok ? 0.09 : 0.25));
    } catch (e) { /* sem audio: segue visual */ }
    if (navigator.vibrate) navigator.vibrate(ok ? 40 : [60, 40, 60]);
  }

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
    var hora = String(v).length > 10 ? ' ' + String(v).slice(11, 16) : '';
    return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] + hora : String(v);
  }
  function uuid() {
    if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
    return 'inv-' + Date.now() + '-' + Math.random().toString(16).slice(2);
  }
  function feedback(msg, tipo) {
    // Erro não deixa "Carregando…" para sempre (1.0.1).
    if (msg && tipo === 'err') {
      document.querySelectorAll('*').forEach(function (el) {
        if (!el.children.length && /^Carregando/.test(el.textContent.trim())) el.textContent = msg;
      });
    }
    var el = document.getElementById('pm-inv-feedback');
    if (!el) return;
    el.hidden = !msg;
    el.className = 'pm-inv-alert pm-inv-alert-' + (tipo || 'ok');
    el.textContent = msg || '';
    if (msg) el.scrollIntoView({ block: 'nearest' });
  }
  function avisos(avisosLista) {
    if (avisosLista && avisosLista.length) feedback(avisosLista.join(' '), 'warn');
  }
  var STATUS = {
    contando: ['Contando (em aberto)', 'info'],
    aguardando_aprovacao: ['Aguardando aprovação', 'warn'],
    aguardando_segunda_aprovacao: ['Aguardando 2ª aprovação', 'warn'],
    aprovado: ['Aprovado — aguardando aplicar', 'ok'],
    pendente_ajuste: ['Ajuste pendente', 'warn'],
    aplicado: ['Aplicado', 'ok'], recusado: ['Recusado', 'err'], cancelado: ['Cancelado', 'err']
  };
  function badgeStatus(status) {
    var m = STATUS[status] || [status || '—', ''];
    return '<span class="pm-inv-badge' + (m[1] ? ' pm-inv-badge-' + m[1] : '') + '">' + esc(m[0]) + '</span>';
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

  /* ---------- Lista de balanços ---------- */
  function renderLista(balancos) {
    var el = document.getElementById('pm-inv-lista');
    if (!el) return;
    if (!balancos.length) {
      el.innerHTML = '<div class="pm-inv-vazio">Nenhum balanço ainda.</div>';
      return;
    }
    el.innerHTML = '<div class="pm-inv-tabela-wrap"><table class="pm-inv-tabela"><thead><tr>'
      + '<th>Código</th><th>Título</th><th>Modo</th><th>Status</th><th class="pm-inv-num">Contados</th>'
      + '<th class="pm-inv-num">Faltando</th><th class="pm-inv-num">Sobrando</th><th>Criado</th><th></th>'
      + '</tr></thead><tbody>'
      + balancos.map(function (b) {
        var aberto = ['contando', 'aguardando_aprovacao', 'aguardando_segunda_aprovacao', 'aprovado', 'pendente_ajuste'].indexOf(b.status) >= 0;
        return '<tr><td>' + esc(b.codigo) + '</td><td>' + esc(b.titulo) + '</td>'
          + '<td>' + (b.modo === 'lista' ? 'Lista' : 'Livre')
          + (b.escopo && b.escopo !== 'produtos' ? '<br><small>'
            + (b.escopo === 'equipamentos' ? 'equipamentos' : 'produtos + equipamentos') + '</small>' : '') + '</td>'
          + '<td>' + badgeStatus(b.status) + '</td>'
          + '<td class="pm-inv-num">' + esc(b.total_contados) + '/' + esc(b.total_itens) + '</td>'
          + '<td class="pm-inv-num">' + esc(b.qtd_faltando) + ' un. · ' + moeda(b.valor_faltando_custo) + '</td>'
          + '<td class="pm-inv-num">' + esc(b.qtd_sobrando) + ' un. · ' + moeda(b.valor_sobrando_custo) + '</td>'
          + '<td>' + esc(dataBr(b.created_at)) + (b.criado_por_nome ? '<br><small>' + esc(b.criado_por_nome) + '</small>' : '') + '</td>'
          + '<td><a class="pm-inv-btn pm-inv-btn-sm" href="' + esc(app.dataset.urlDetalhe) + '/' + esc(b.id) + '">'
          + (aberto ? 'Retomar' : 'Abrir') + '</a></td></tr>';
      }).join('')
      + '</tbody></table></div>';
  }
  function carregarLista() {
    var busca = (document.getElementById('pm-inv-busca') || {}).value || '';
    var status = (document.getElementById('pm-inv-filtro-status') || {}).value || '';
    get(app.dataset.urlListar + '?busca=' + encodeURIComponent(busca.trim())
      + '&status=' + encodeURIComponent(status))
      .then(function (data) { renderLista(data.balancos || []); })
      .catch(function (e) { feedback(e.message, 'err'); });
  }
  if (pagina === 'lista') {
    renderLista(dados.balancos || []);
    var btnCriar = document.getElementById('pm-inv-btn-criar');
    if (btnCriar) btnCriar.addEventListener('click', function () {
      btnCriar.disabled = true;
      post(app.dataset.urlCriar, {
        uuid: uuid(),
        titulo: (document.getElementById('pm-inv-titulo') || {}).value || '',
        modo: (document.getElementById('pm-inv-modo') || {}).value || 'livre',
        escopo: (document.getElementById('pm-inv-escopo') || {}).value || 'ambos'
      }).then(function (data) {
        avisos(data.avisos);
        if (data.balanco && data.balanco.id) {
          window.location.href = app.dataset.urlDetalhe + '/' + data.balanco.id;
        }
      }).catch(function (e) { feedback(e.message, 'err'); btnCriar.disabled = false; });
    });
    var btnBuscar = document.getElementById('pm-inv-btn-buscar');
    if (btnBuscar) btnBuscar.addEventListener('click', carregarLista);
  }

  /* ---------- Detalhe / contagem / aprovação ---------- */
  var balanco = dados.balanco || null;
  function divergenciaHtml(div) {
    if (div === null || div === undefined) return '<span class="pm-inv-nao-contado">não contado</span>';
    if (div < 0) return '<span class="pm-inv-div-falta">faltando ' + Math.abs(div) + '</span>';
    if (div > 0) return '<span class="pm-inv-div-sobra">sobrando ' + div + '</span>';
    return '<span class="pm-inv-div-ok">confere</span>';
  }
  function chipsHtml(b) {
    if (b.contagem_cega_ativa) {
      return '<div class="pm-inv-chips">'
        + '<span class="pm-inv-chip">Contados<strong>' + esc(b.total_contados) + '/' + esc(b.total_itens) + '</strong></span>'
        + '<span class="pm-inv-chip">Contagem cega<strong>divergências só p/ admin</strong></span></div>';
    }
    return '<div class="pm-inv-chips">'
      + '<span class="pm-inv-chip">Contados<strong>' + esc(b.total_contados) + '/' + esc(b.total_itens) + '</strong></span>'
      + '<span class="pm-inv-chip">Divergentes<strong>' + esc(b.total_divergentes) + '</strong></span>'
      + '<span class="pm-inv-chip">Faltando<strong>' + esc(b.qtd_faltando) + ' un.</strong>'
      + moeda(b.valor_faltando_custo) + ' custo · ' + moeda(b.valor_faltando_venda) + ' venda</span>'
      + '<span class="pm-inv-chip">Sobrando<strong>' + esc(b.qtd_sobrando) + ' un.</strong>'
      + moeda(b.valor_sobrando_custo) + ' custo · ' + moeda(b.valor_sobrando_venda) + ' venda</span>'
      + '</div>';
  }
  function acoesHtml(b) {
    var html = '<div class="pm-inv-actions">';
    if (b.status === 'contando') {
      html += '<button type="button" class="pm-inv-btn pm-inv-btn-primary" data-acao="fechar">Fechar contagem</button>'
        + '<button type="button" class="pm-inv-btn" data-acao="desfazer">Desfazer última bipagem</button>'
        + '<button type="button" class="pm-inv-btn" data-acao="cancelar">Cancelar balanço</button>';
    }
    if (b.status !== 'contando' && Number(b.total_divergentes || 0) > 0) {
      html += '<button type="button" class="pm-inv-btn" data-acao="recontagem">Recontar divergentes ('
        + esc(b.total_divergentes) + ')</button>';
    }
    if (b.status === 'aguardando_aprovacao' || b.status === 'aguardando_segunda_aprovacao') {
      if (ehAdmin) {
        html += '<button type="button" class="pm-inv-btn pm-inv-btn-primary" data-acao="aprovar">'
          + (b.status === 'aguardando_segunda_aprovacao' ? 'Segunda aprovação (outro admin)' : 'Aprovar balanço') + '</button>'
          + '<button type="button" class="pm-inv-btn" data-acao="recusar">Recusar</button>'
          + '<button type="button" class="pm-inv-btn" data-acao="reabrir">Reabrir contagem</button>';
      } else {
      }
    }
    if (b.status === 'aprovado' || b.status === 'pendente_ajuste') {
      if (ehAdmin) {
        html += '<button type="button" class="pm-inv-btn pm-inv-btn-primary" data-acao="aplicar">'
          + (b.status === 'pendente_ajuste' ? 'Aplicar ajuste pendente de novo' : 'Aplicar ajuste de estoque') + '</button>';
      } else {
      }
    }
    return html + '</div>';
  }
  function renderDetalhe() {
    var el = document.getElementById('pm-inv-detalhe');
    if (!el || !balanco || !balanco.id) {
      if (el) el.innerHTML = '<div class="pm-inv-vazio">Balanço não encontrado.</div>';
      return;
    }
    var b = balanco;
    var contando = b.status === 'contando';
    var html = '<section class="pm-inv-card"><h3>' + esc(b.codigo) + ' · ' + esc(b.titulo) + ' '
      + badgeStatus(b.status) + '</h3>'
      + '<p class="pm-inv-muted">Modo ' + (b.modo === 'lista' ? 'lista' : 'livre')
      + ' · ' + (b.escopo === 'equipamentos' ? 'equipamentos' : (b.escopo === 'ambos' ? 'produtos e equipamentos' : 'produtos'))
      + ' · criado por ' + esc(b.criado_por_nome || '—') + ' em ' + esc(dataBr(b.created_at))
      + (b.fechado_em ? ' · contagem fechada por ' + esc(b.fechado_por_nome || '—') + ' em ' + esc(dataBr(b.fechado_em)) : '')
      + (b.aprovado1_em ? ' · 1ª aprovação: ' + esc(b.aprovado1_por_nome || '—') + ' (' + esc(dataBr(b.aprovado1_em)) + ')' : '')
      + (b.aprovado2_em ? ' · 2ª aprovação: ' + esc(b.aprovado2_por_nome || '—') + ' (' + esc(dataBr(b.aprovado2_em)) + ')' : '')
      + (b.recusado_em ? ' · recusado por ' + esc(b.recusado_por_nome || '—') + ': ' + esc(b.recusa_motivo) : '')
      + (b.aplicado_em ? ' · ajuste aplicado por ' + esc(b.aplicado_por_nome || '—') + ' em ' + esc(dataBr(b.aplicado_em)) : '')
      + '</p>' + chipsHtml(b);
    if (b.exige_segunda_aprovacao && (b.status === 'aguardando_aprovacao' || b.status === 'aguardando_segunda_aprovacao')) {
      html += '<div class="pm-inv-alert pm-inv-alert-warn">Acima do limite ('
        + moeda(b.limite_valor_usado) + ' ou ' + esc(b.limite_qtd_usado)
        + ' un.): exige 2ª aprovação de outro administrador.</div>';
    }
    html += acoesHtml(b) + '</section>';

    if (contando) {
      html += '<section class="pm-inv-card"><h3>Contar</h3>'
        + '<div id="pm-inv-ultimo"></div>'
        + '<div class="pm-inv-contar"><div class="pm-inv-grid">'
        + '<div><label for="pm-inv-codigo">EAN/ID do produto ou IMEI/série do equipamento</label>'
        + '<input id="pm-inv-codigo" class="pm-inv-bip" type="text" autocomplete="off" inputmode="numeric" placeholder="Bipe, leia com a câmera ou digite" /></div>'
        + '<div><label for="pm-inv-qtd">Quantidade (produto)</label>'
        + '<input id="pm-inv-qtd" type="number" min="1" step="1" value="1" /></div>'
        + '</div><div class="pm-inv-actions">'
        + '<button type="button" class="pm-inv-btn pm-inv-btn-primary" data-acao="bipar">Somar à contagem</button>'
        + '<button type="button" class="pm-inv-btn" id="pm-inv-btn-camera">Ler com a câmera</button>'
        + '<button type="button" class="pm-inv-btn" id="pm-inv-btn-sem-cadastro">Produto sem cadastro</button>'
        + '</div>'
        + '<div id="pm-inv-sem-cadastro" hidden><div class="pm-inv-grid">'
        + '<div><label for="pm-inv-novo-descricao">Descrição do produto novo</label>'
        + '<input id="pm-inv-novo-descricao" type="text" maxlength="80" placeholder="Ex.: Tela iPhone 11" /></div>'
        + '<div><label for="pm-inv-novo-venda">Preço de venda (R$)</label>'
        + '<input id="pm-inv-novo-venda" type="number" min="0" step="0.01" value="0" /></div>'
        + '</div><div class="pm-inv-actions"><button type="button" class="pm-inv-btn pm-inv-btn-primary" '
        + 'id="pm-inv-btn-cadastrar-contar">Cadastrar e contar (usa código e quantidade acima)</button></div></div>'
        + '<div class="pm-inv-alert pm-inv-alert-err" id="pm-inv-camera-erro" hidden></div>'
        + '<video id="pm-inv-camera-video" class="pm-inv-camera-video" playsinline muted hidden></video>'
        + '<div id="pm-inv-candidatos"></div></div></section>';
    }
    if (podeExportar || (podeImportar && contando)) {
      html += '<section class="pm-inv-card"><h3>Arquivo</h3><div class="pm-inv-grid">';
      if (podeExportar) {
        html += '<div><label for="pm-inv-exportar-formato">Exportar inventário</label>'
          + '<select id="pm-inv-exportar-formato">'
          + '<option value="csv">CSV</option><option value="xls">XLS (planilha)</option>'
          + '<option value="pdf">PDF</option><option value="txt">TXT (coletor)</option>'
          + '<option value="edi">EDI</option></select></div>'
          + '<div class="pm-inv-actions"><button type="button" class="pm-inv-btn" id="pm-inv-btn-exportar">Exportar</button></div>';
      }
      if (podeImportar && contando) {
        html += '<div><label for="pm-inv-importar-arquivo">Importar contagem (CSV, TXT, EDI, XLS)</label>'
          + '<input id="pm-inv-importar-arquivo" type="file" accept=".csv,.txt,.edi,.xls,.xlsx" /></div>';
      }
      html += '</div><div id="pm-inv-importacao"></div></section>';
    }

    html += '<section class="pm-inv-card"><h3>Itens e divergências</h3>';
    if (!b.itens || !b.itens.length) {
      html += '<div class="pm-inv-vazio">Nenhum item ainda.</div>';
    } else {
      html += '<div class="pm-inv-grid"><div><label for="pm-inv-filtro-itens">Filtrar itens</label>'
        + '<input id="pm-inv-filtro-itens" type="search" autocomplete="off" placeholder="Nome, EAN ou ID…" /></div>'
        + '<div><label for="pm-inv-filtro-div">Mostrar</label><select id="pm-inv-filtro-div">'
        + '<option value="">Todos</option><option value="divergentes">Só divergentes</option>'
        + '<option value="nao_contados">Só não contados</option><option value="confere">Só os que conferem</option>'
        + '</select></div></div><div id="pm-inv-itens"></div>';
    }
    html += '</section>';

    html += '<section class="pm-inv-card"><h3>Auditoria</h3><div class="pm-inv-historico">'
      + (b.historico || []).map(function (hst) {
        return '<div class="pm-inv-hist-item"><strong>' + esc(hst.evento) + '</strong> — ' + esc(hst.detalhe)
          + '<small>' + esc(hst.usuario_nome || '—') + ' · ' + esc(dataBr(hst.created_at)) + '</small></div>';
      }).join('')
      + '</div></section>';
    el.innerHTML = html;
    renderItens();
    ligarAcoes();
    var codigo = document.getElementById('pm-inv-codigo');
    if (codigo) {
      codigo.focus();
      codigo.addEventListener('keydown', function (ev) {
        if (ev.key === 'Enter') { ev.preventDefault(); bipar(); }
      });
    }
    ['pm-inv-filtro-itens', 'pm-inv-filtro-div'].forEach(function (id) {
      var f = document.getElementById(id);
      if (f) f.addEventListener('input', renderItens);
    });
    ligarCameraEArquivo();
    renderImportacao();
    if (camStream) mostrarCamera();
  }
  function renderItens() {
    var el = document.getElementById('pm-inv-itens');
    if (!el || !balanco) return;
    var busca = ((document.getElementById('pm-inv-filtro-itens') || {}).value || '').toLowerCase();
    var filtro = (document.getElementById('pm-inv-filtro-div') || {}).value || '';
    var contando = balanco.status === 'contando';
    var itens = (balanco.itens || []).filter(function (it) {
      if (busca && (it.descricao + ' ' + it.codigo_barras + ' ' + (it.identificador || '')
        + ' ' + it.produtos_id + ' ' + (it.equipamentos_id || '')).toLowerCase().indexOf(busca) < 0) return false;
      if (filtro === 'divergentes') return it.divergencia !== null && it.divergencia !== 0;
      if (filtro === 'nao_contados') return it.quantidade_contada === null;
      if (filtro === 'confere') return it.divergencia === 0;
      return true;
    });
    if (!itens.length) {
      el.innerHTML = '<div class="pm-inv-vazio">Nenhum item neste filtro.</div>';
      return;
    }
    el.innerHTML = '<div class="pm-inv-tabela-wrap"><table class="pm-inv-tabela"><thead><tr>'
      + '<th>Item</th><th class="pm-inv-num">Sistema</th><th class="pm-inv-num">Contado</th>'
      + '<th>Divergência</th><th class="pm-inv-num">Valor custo</th><th class="pm-inv-num">Valor venda</th>'
      + '<th>Contado por</th>' + (contando ? '<th></th>' : '') + '</tr></thead><tbody>'
      + itens.map(function (it) {
        var div = it.divergencia;
        var valorCusto = div === null ? null : Math.abs(div) * Number(it.preco_custo || 0);
        var valorVenda = div === null ? null : Math.abs(div) * Number(it.preco_venda || 0);
        var ajuste = '';
        if (it.ajuste_aplicado && it.ajuste_delta) {
          ajuste = '<br><small>Ajuste ' + (it.ajuste_delta > 0 ? '+' : '') + esc(it.ajuste_delta)
            + ': ' + esc(it.estoque_antes) + ' → ' + esc(it.estoque_depois) + '</small>';
        } else if (it.ajuste_erro) {
          ajuste = '<br><small class="pm-inv-div-falta">Pendente: ' + esc(it.ajuste_erro) + '</small>';
        }
        var ehEquip = it.tipo_item === 'equipamento';
        var contadoHtml;
        if (contando && ehEquip) {
          contadoHtml = '<select class="pm-inv-qtd-input" data-item-qtd="' + esc(it.id)
            + '" data-tipo="equipamento" data-alvo="' + esc(it.equipamentos_id) + '">'
            + '<option value=""' + (it.quantidade_contada === null ? ' selected' : '') + '>—</option>'
            + '<option value="1"' + (it.quantidade_contada === 1 ? ' selected' : '') + '>Conferido</option>'
            + '<option value="0"' + (it.quantidade_contada === 0 ? ' selected' : '') + '>Não encontrado</option></select>';
        } else if (contando) {
          contadoHtml = '<input class="pm-inv-qtd-input" type="number" min="0" step="1" data-item-qtd="' + esc(it.id)
            + '" data-tipo="produto" data-alvo="' + esc(it.produtos_id) + '" value="'
            + (it.quantidade_contada === null ? '' : esc(it.quantidade_contada)) + '" placeholder="—" />';
        } else {
          contadoHtml = it.quantidade_contada === null ? '—'
            : (ehEquip ? (it.quantidade_contada >= 1 ? 'Conferido' : 'Não encontrado') : esc(it.quantidade_contada));
        }
        return '<tr><td>' + esc(it.descricao)
          + ' <span class="pm-inv-badge">' + (ehEquip ? 'Equipamento' : 'Produto') + '</span>'
          + '<br><small>#' + esc(ehEquip ? it.equipamentos_id : it.produtos_id)
          + ((it.identificador || it.codigo_barras) ? ' · ' + esc(it.identificador || it.codigo_barras) : '') + '</small>' + ajuste
          + (!ehEquip && etiquetasDisponivel ? '<br><a class="pm-inv-btn pm-inv-btn-sm" target="_blank" rel="noopener" href="' + esc(app.dataset.urlEtiqueta || '')
            + '?tipo=produto&ids=' + esc(it.produtos_id) + '&origem=inventario">Etiqueta</a>' : '')
          + (ehEquip && it.alerta_equipamento === 'pendente' && ehAdmin
            ? '<br><span class="pm-inv-div-falta">Não achado — ação pendente:</span> '
              + '<button type="button" class="pm-inv-btn pm-inv-btn-sm" data-alerta="marcar_inativo" data-item="' + esc(it.id) + '">Marcar inativo</button> '
              + '<button type="button" class="pm-inv-btn pm-inv-btn-sm" data-alerta="registrar_ocorrencia" data-item="' + esc(it.id) + '">Registrar ocorrência</button>'
            : (ehEquip && it.alerta_equipamento
              ? '<br><small>Alerta tratado: ' + esc(it.alerta_equipamento) + '</small>' : ''))
          + '</td>'
          + '<td class="pm-inv-num">' + (it.estoque_sistema === null ? '—' : esc(it.estoque_sistema)) + '</td>'
          + '<td class="pm-inv-num">' + contadoHtml + '</td>'
          + '<td>' + divergenciaHtml(div) + '</td>'
          + '<td class="pm-inv-num">' + (valorCusto === null ? '—' : moeda(valorCusto)) + '</td>'
          + '<td class="pm-inv-num">' + (valorVenda === null ? '—' : moeda(valorVenda)) + '</td>'
          + '<td>' + esc(it.contado_por_nome || '—')
          + (it.contado_em ? '<br><small>' + esc(dataBr(it.contado_em)) + '</small>' : '') + '</td>'
          + (contando ? '<td><button type="button" class="pm-inv-btn pm-inv-btn-sm" data-remover="' + esc(it.id) + '">Limpar</button></td>' : '')
          + '</tr>';
      }).join('')
      + '</tbody></table></div>';
    el.querySelectorAll('[data-item-qtd]').forEach(function (input) {
      input.addEventListener('change', function () {
        if (input.value === '') return;
        var qtd = parseInt(input.value, 10);
        if (isNaN(qtd) || qtd < 0) { feedback('Quantidade inválida (0 ou mais).', 'err'); return; }
        var payload = { balanco_id: balanco.id, acao: 'definir', quantidade: qtd };
        if (input.dataset.tipo === 'equipamento') payload.equipamento_id = Number(input.dataset.alvo);
        else payload.produto_id = Number(input.dataset.alvo);
        post(app.dataset.urlContar, payload).then(function () { recarregarDetalhe(); })
          .catch(function (e) { feedback(e.message, 'err'); });
      });
    });
    el.querySelectorAll('button[data-alerta]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var motivo = window.prompt('Motivo (fica na auditoria):', 'Não encontrado na conferência do inventário.');
        if (motivo === null) return;
        btn.disabled = true;
        post(app.dataset.urlEquipamentoAlerta, {
          balanco_id: balanco.id, item_id: Number(btn.dataset.item),
          acao: btn.dataset.alerta, motivo: motivo
        }).then(function (data) {
          if (data.balanco) balanco = data.balanco;
          renderDetalhe();
          feedback((data.avisos || ['Alerta tratado.']).join(' '), 'ok');
        }).catch(function (e) { feedback(e.message, 'err'); btn.disabled = false; });
      });
    });
    el.querySelectorAll('button[data-remover]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        post(app.dataset.urlItemRemover, { balanco_id: balanco.id, item_id: Number(btn.dataset.remover) })
          .then(function (data) { balanco = data.balanco; renderDetalhe(); })
          .catch(function (e) { feedback(e.message, 'err'); });
      });
    });
  }
  function recarregarDetalhe() {
    return get(app.dataset.urlListar.replace('ajax_listar', 'ajax_detalhe') + '?id=' + balanco.id)
      .then(function (data) { balanco = data.balanco; renderDetalhe(); });
  }
  function bipar(tipo, alvoId) {
    var codigoEl = document.getElementById('pm-inv-codigo');
    var qtdEl = document.getElementById('pm-inv-qtd');
    var payload = {
      balanco_id: balanco.id, acao: 'somar',
      quantidade: Math.max(1, parseInt(qtdEl && qtdEl.value, 10) || 1)
    };
    if (alvoId && tipo === 'equipamento') payload.equipamento_id = alvoId;
    else if (alvoId) payload.produto_id = alvoId;
    else payload.codigo = codigoEl ? codigoEl.value.trim() : '';
    if (!alvoId && !payload.codigo) { feedback('Informe o código (EAN/IMEI/série) ou o ID.', 'err'); return; }
    post(app.dataset.urlContar, payload).then(function (data) {
      bipe(true);
      var cand = document.getElementById('pm-inv-candidatos');
      if (cand) cand.innerHTML = '';
      if (codigoEl) { codigoEl.value = ''; codigoEl.focus(); }
      if (qtdEl) qtdEl.value = '1';
      var ultimo = document.getElementById('pm-inv-ultimo');
      if (ultimo && data.item) {
        ultimo.innerHTML = '<div class="pm-inv-ultimo"><strong>' + esc(data.item.descricao) + '</strong>'
          + '<br>Contado: <strong>' + esc(data.item.quantidade_contada) + '</strong>'
          + (data.contagem_cega_ativa ? ' · contagem cega'
            : ' · sistema: ' + esc(data.item.estoque_sistema) + ' · ' + divergenciaHtml(data.item.divergencia))
          + '</div>';
      }
      if (data.avisos && data.avisos.length) feedback(data.avisos.join(' '), 'warn');
      return recarregarDetalhe().then(function () {
        var c = document.getElementById('pm-inv-codigo');
        if (c && !camStream) c.focus();
      });
    }).catch(function (e) {
      bipe(false);
      feedback(e.message, 'err');
      var cand = document.getElementById('pm-inv-candidatos');
      if (cand && e.dados && e.dados.candidatos && e.dados.candidatos.length) {
        cand.innerHTML = '<div class="pm-inv-resultados">' + e.dados.candidatos.map(function (p) {
          var ehEquip = p.tipo === 'equipamento';
          return '<button type="button" class="pm-inv-resultado" data-candidato="' + esc(p.id)
            + '" data-tipo="' + esc(p.tipo || 'produto') + '">'
            + esc(p.descricao) + ' <span class="pm-inv-badge">' + (ehEquip ? 'Equipamento' : 'Produto') + '</span>'
            + '<small>#' + esc(p.id) + ' · ' + esc(ehEquip ? (p.identificador || '') : (p.codigo_barras || ''))
            + (ehEquip ? '' : ' · estoque ' + esc(p.estoque)) + '</small></button>';
        }).join('') + '</div>';
        cand.querySelectorAll('button[data-candidato]').forEach(function (btn) {
          btn.addEventListener('click', function () { bipar(btn.dataset.tipo, Number(btn.dataset.candidato)); });
        });
      }
    });
  }
  /* ---------- Leitor de código pela câmera do celular ----------
   * Botão sempre visível na contagem. BarcodeDetector nativo (Chrome
   * Android lê EAN/UPC/Code128/QR); sem detector/câmera ou permissão
   * negada, mensagem curta e o campo continua p/ digitar/bipar com
   * leitor externo. A tela do detalhe libera camera=(self) no
   * controller (Permissions-Policy da base bloqueava). */
  var camStream = null, camTimer = null, camUltimo = '', camUltimoEm = 0;
  function erroCamera(msg) {
    var el = document.getElementById('pm-inv-camera-erro');
    if (!el) { if (msg) feedback(msg, 'err'); return; }
    el.hidden = !msg;
    el.textContent = msg || '';
  }
  function pararCamera() {
    if (camTimer) { clearInterval(camTimer); camTimer = null; }
    if (camStream) { camStream.getTracks().forEach(function (t) { t.stop(); }); camStream = null; }
    var video = document.getElementById('pm-inv-camera-video');
    if (video) { video.hidden = true; video.srcObject = null; }
    var btn = document.getElementById('pm-inv-btn-camera');
    if (btn) btn.textContent = 'Ler com a câmera';
  }
  function mostrarCamera() {
    var video = document.getElementById('pm-inv-camera-video');
    var btn = document.getElementById('pm-inv-btn-camera');
    if (!video || !camStream) return;
    video.srcObject = camStream;
    video.hidden = false;
    if (btn) btn.textContent = 'Fechar câmera';
    var promessa = video.play();
    if (promessa && promessa.catch) promessa.catch(function () {});
    if (!camTimer && window.BarcodeDetector) {
      var formatos = ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'code_39', 'itf', 'qr_code'];
      var detector = null;
      var criar = function (lista) {
        try { detector = new BarcodeDetector({ formats: lista }); }
        catch (e) { detector = new BarcodeDetector(); }
      };
      if (BarcodeDetector.getSupportedFormats) {
        BarcodeDetector.getSupportedFormats().then(function (suportados) {
          criar(formatos.filter(function (f) { return suportados.indexOf(f) >= 0; }));
        }).catch(function () { criar(formatos); });
      } else {
        criar(formatos);
      }
      camTimer = setInterval(function () {
        var v = document.getElementById('pm-inv-camera-video');
        if (!detector || !v || v.hidden || v.readyState < 2) return;
        detector.detect(v).then(function (codigos) {
          if (!codigos || !codigos.length || !codigos[0].rawValue) return;
          var codigo = String(codigos[0].rawValue).trim();
          var agora = Date.now();
          if (codigo === camUltimo && agora - camUltimoEm < 2000) return;
          camUltimo = codigo; camUltimoEm = agora;
          var campo = document.getElementById('pm-inv-codigo');
          if (campo) campo.value = codigo;
          if (navigator.vibrate) navigator.vibrate(80);
          bipar();
        }).catch(function () {});
      }, 350);
    }
  }
  function abrirCamera() {
    if (camStream) { pararCamera(); return; }
    erroCamera('');
    if (!window.isSecureContext || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      erroCamera('Câmera indisponível aqui (precisa de HTTPS): digite ou bipe com leitor externo.');
      return;
    }
    if (!window.BarcodeDetector) {
      erroCamera('Este navegador não lê código de barras pela câmera: digite ou bipe com leitor externo.');
      return;
    }
    navigator.mediaDevices.getUserMedia({
      video: { facingMode: { ideal: 'environment' } }, audio: false
    }).then(function (stream) {
      camStream = stream;
      mostrarCamera();
    }).catch(function (err) {
      var nome = err && err.name ? err.name : '';
      if (nome === 'NotAllowedError' || nome === 'SecurityError') {
        erroCamera('Câmera negada: permita a câmera para este site nas configurações do navegador, ou digite/bipe com leitor externo.');
      } else if (nome === 'NotFoundError' || nome === 'OverconstrainedError') {
        erroCamera('Nenhuma câmera encontrada neste aparelho: digite ou bipe com leitor externo.');
      } else {
        erroCamera('Não foi possível abrir a câmera: digite ou bipe com leitor externo.');
      }
    });
  }
  window.addEventListener('beforeunload', pararCamera);

  /* ---------- Exportar / importar arquivo ---------- */
  var ultimaImportacao = null;
  function baixarExportacao() {
    var formato = (document.getElementById('pm-inv-exportar-formato') || {}).value || 'csv';
    var url = app.dataset.urlExportar + '?id=' + balanco.id + '&formato=' + encodeURIComponent(formato);
    fetch(url, { headers: { 'Accept': '*/*' }, credentials: 'same-origin' })
      .then(function (r) {
        var tipo = r.headers.get('Content-Type') || '';
        if (tipo.indexOf('application/json') >= 0) {
          return r.text().then(function (t) {
            var json = parseSeguro(t);
            throw new Error((json && json.error) || 'Exportação recusada.');
          });
        }
        var nome = 'inventario.' + formato;
        var disp = r.headers.get('Content-Disposition') || '';
        var m = disp.match(/filename="([^"]+)"/);
        if (m) nome = m[1];
        return r.blob().then(function (blob) {
          var a = document.createElement('a');
          a.href = URL.createObjectURL(blob);
          a.download = nome;
          document.body.appendChild(a);
          a.click();
          a.remove();
          setTimeout(function () { URL.revokeObjectURL(a.href); }, 4000);
          feedback('Arquivo exportado: ' + nome, 'ok');
        });
      }).catch(function (e) { feedback(e.message, 'err'); });
  }
  function base64DeBuffer(buffer) {
    var bytes = new Uint8Array(buffer), binario = '', passo = 32768;
    for (var i = 0; i < bytes.length; i += passo) {
      binario += String.fromCharCode.apply(null, bytes.subarray(i, i + passo));
    }
    return btoa(binario);
  }
  function enviarPreviaImportacao(arquivo) {
    if (!arquivo) return;
    if (arquivo.size > 2 * 1024 * 1024) {
      feedback('Arquivo grande demais (máx. 2 MB): divida a contagem.', 'err');
      return;
    }
    arquivo.arrayBuffer().then(function (buffer) {
      return post(app.dataset.urlImportarPrevia, {
        balanco_id: balanco.id, nome_arquivo: arquivo.name,
        conteudo_base64: base64DeBuffer(buffer)
      });
    }).then(function (data) {
      ultimaImportacao = data;
      renderImportacao();
      if (data.avisos && data.avisos.length) feedback(data.avisos.join(' '), 'warn');
    }).catch(function (e) { feedback(e.message, 'err'); });
  }
  function renderImportacao() {
    var el = document.getElementById('pm-inv-importacao');
    if (!el || !ultimaImportacao) return;
    var r = ultimaImportacao.resumo || {};
    var html = '<p class="pm-inv-muted">Prévia: ' + esc(r.ok || 0) + ' ok · '
      + esc(r.erros || 0) + ' erro(s) · ' + esc(r.ambiguos || 0) + ' ambígua(s) · '
      + esc(r.duplicados || 0) + ' repetida(s) somada(s) · ' + esc(r.divergentes || 0)
      + ' divergente(s). Nada aplicado ainda.</p>'
      + '<div class="pm-inv-tabela-wrap"><table class="pm-inv-tabela"><thead><tr>'
      + '<th>Identificador</th><th>Item</th><th class="pm-inv-num">Arquivo</th>'
      + '<th class="pm-inv-num">Sistema</th><th class="pm-inv-num">Divergência</th><th>Situação</th>'
      + '</tr></thead><tbody>'
      + (ultimaImportacao.previa || []).map(function (l) {
        var situacao = l.status === 'ok'
          ? '<span class="pm-inv-div-ok">ok</span>' + (l.mensagem ? '<br><small>' + esc(l.mensagem) + '</small>' : '')
          : '<span class="pm-inv-div-falta">' + esc(l.status) + '</span><br><small>' + esc(l.mensagem) + '</small>';
        return '<tr><td>' + esc(l.identificador) + '</td>'
          + '<td>' + esc(l.descricao || '—')
          + (l.tipo ? ' <span class="pm-inv-badge">' + (l.tipo === 'equipamento' ? 'Equipamento' : 'Produto') + '</span>' : '') + '</td>'
          + '<td class="pm-inv-num">' + esc(l.quantidade_final != null ? l.quantidade_final : l.quantidade_arquivo) + '</td>'
          + '<td class="pm-inv-num">' + (l.sistema == null ? '—' : esc(l.sistema)) + '</td>'
          + '<td class="pm-inv-num">' + (l.divergencia == null ? '—' : divergenciaHtml(l.divergencia)) + '</td>'
          + '<td>' + situacao + '</td></tr>';
      }).join('')
      + '</tbody></table></div>'
      + '<div class="pm-inv-actions"><button type="button" class="pm-inv-btn pm-inv-btn-primary" '
      + 'id="pm-inv-btn-importar-confirmar">Confirmar importação</button>'
      + '<button type="button" class="pm-inv-btn" id="pm-inv-btn-importar-descartar">Descartar prévia</button></div>';
    el.innerHTML = html;
    var btnConfirmar = document.getElementById('pm-inv-btn-importar-confirmar');
    if (btnConfirmar) btnConfirmar.addEventListener('click', function () {
      btnConfirmar.disabled = true;
      post(app.dataset.urlImportarAplicar, {
        importacao_id: ultimaImportacao.importacao.id,
        importacao_uuid: ultimaImportacao.importacao.uuid,
        confirmar: true
      }).then(function (data) {
        ultimaImportacao = null;
        if (data.balanco) balanco = data.balanco;
        renderDetalhe();
        feedback((data.avisos || ['Contagem importada.']).join(' '), 'ok');
      }).catch(function (e) { feedback(e.message, 'err'); btnConfirmar.disabled = false; });
    });
    var btnDescartar = document.getElementById('pm-inv-btn-importar-descartar');
    if (btnDescartar) btnDescartar.addEventListener('click', function () {
      ultimaImportacao = null;
      el.innerHTML = '';
    });
  }
  function ligarCameraEArquivo() {
    var btnSem = document.getElementById('pm-inv-btn-sem-cadastro');
    if (btnSem) btnSem.addEventListener('click', function () {
      var bloco = document.getElementById('pm-inv-sem-cadastro');
      if (bloco) bloco.hidden = !bloco.hidden;
    });
    var btnCad = document.getElementById('pm-inv-btn-cadastrar-contar');
    if (btnCad) btnCad.addEventListener('click', function () {
      btnCad.disabled = true;
      post(app.dataset.urlProdutoCadastrar, {
        balanco_id: balanco.id,
        codigo: ((document.getElementById('pm-inv-codigo') || {}).value || '').trim(),
        descricao: ((document.getElementById('pm-inv-novo-descricao') || {}).value || '').trim(),
        preco_venda: Number((document.getElementById('pm-inv-novo-venda') || {}).value || 0),
        quantidade: Math.max(0, parseInt((document.getElementById('pm-inv-qtd') || {}).value, 10) || 1)
      }).then(function (data) {
        bipe(true);
        if (data.balanco) balanco = data.balanco;
        renderDetalhe();
        feedback((data.avisos || ['Produto cadastrado e contado.']).join(' '), 'ok');
      }).catch(function (e) { bipe(false); feedback(e.message, 'err'); btnCad.disabled = false; });
    });
    var btnCamera = document.getElementById('pm-inv-btn-camera');
    if (btnCamera) btnCamera.addEventListener('click', abrirCamera);
    var btnExportar = document.getElementById('pm-inv-btn-exportar');
    if (btnExportar) btnExportar.addEventListener('click', baixarExportacao);
    var campoArquivo = document.getElementById('pm-inv-importar-arquivo');
    if (campoArquivo) campoArquivo.addEventListener('change', function () {
      enviarPreviaImportacao(campoArquivo.files && campoArquivo.files[0]);
      campoArquivo.value = '';
    });
  }

  function ligarAcoes() {
    document.querySelectorAll('#pm-inv-detalhe button[data-acao]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var acao = btn.dataset.acao;
        if (acao === 'bipar') { bipar(); return; }
        var rotas = {
          fechar: app.dataset.urlFechar, reabrir: app.dataset.urlReabrir,
          aprovar: app.dataset.urlAprovar, recusar: app.dataset.urlRecusar,
          cancelar: app.dataset.urlCancelar, aplicar: app.dataset.urlAplicar,
          desfazer: app.dataset.urlDesfazer, recontagem: app.dataset.urlRecontagem
        };
        var payload = { balanco_id: balanco.id };
        if (acao === 'fechar' && !window.confirm('Fechar a contagem e verificar as divergências? Depois disso só um administrador reabre. O estoque ainda não é ajustado.')) return;
        if (acao === 'cancelar' && !window.confirm('Cancelar este balanço sem ajustar o estoque?')) return;
        if (acao === 'aplicar' && !window.confirm('Aplicar o ajuste de estoque das divergências aprovadas?')) return;
        if (acao === 'recusar') {
          var motivo = window.prompt('Motivo da recusa (fica na auditoria):');
          if (!motivo) return;
          payload.motivo = motivo;
        }
        btn.disabled = true;
        post(rotas[acao], payload).then(function (data) {
          if (acao === 'recontagem' && data.balanco && data.balanco.id) {
            window.location.href = app.dataset.urlDetalhe + '/' + data.balanco.id;
            return;
          }
          if (data.balanco) balanco = data.balanco;
          renderDetalhe();
          if (data.avisos && data.avisos.length) feedback(data.avisos.join(' '), balanco.status === 'pendente_ajuste' ? 'warn' : 'ok');
          else feedback('Feito.', 'ok');
        }).catch(function (e) { feedback(e.message, 'err'); btn.disabled = false; });
      });
    });
  }
  if (pagina === 'detalhe') renderDetalhe();

  /* Relatórios: renderizador comum do Core (pm_relatorios_comum). */
})();

/* Lista enxuta (transversal): ultimos 10 registros resumidos; o resto
 * so aparece no "Mostrar mais" (+10 por toque). Detalhe continua ao
 * abrir o registro. Agrupa por pai (tbody/secao), respeita item
 * oculto por filtro/busca e reaplica quando a lista e redesenhada.
 * Sem style=/JS inline; impressao mostra tudo (CSS @media print). */
(function () {
  var LISTAS = [["#pm-inv-lista", "tbody tr"], ["#pm-inv-detalhe", "tbody tr"]];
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
