'use strict';
/* Etiquetas v1.0.1 — editor de modelos na central de configurações
 * (centralPreview) e tela de relatórios. Sem menu/tela solta: modelo e
 * "quando usar" vivem em Extras → Configurações do Painel → Etiquetas;
 * imprimir é nos contextos (produtos/OS/inventário). Dados só pelo
 * Painel via controller ajax_*; POSTs serializados com renovação de
 * CSRF e repetição única em 403 sem JSON (guia itens 58/60). Sem
 * style= nem JS inline (CSP): tamanhos da prévia via CSSOM. */
(function () {
  if (window.__pmEtiquetasCarregado) return; window.__pmEtiquetasCarregado = true;
  var __alerta = document.getElementById('pm-etq-js-alerta'); if (__alerta) __alerta.hidden = true;
  var app = document.getElementById('pm-etiquetas-app');
  if (!app) return;
  var dados = {};
  var dadosEl = document.getElementById('pm-etiquetas-dados');
  try { dados = JSON.parse((dadosEl && dadosEl.textContent) || '{}'); } catch (e) { dados = {}; }
  var csrfName = app.dataset.csrfName || '';
  var csrfHash = app.dataset.csrfHash || '';
  var fila = Promise.resolve();
  var codigoCache = {};

  function esc(v) {
    return String(v == null ? '' : v).replace(/[&<>\"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function dataBr(v) {
    if (!v) return '—';
    var p = String(v).slice(0, 10).split('-');
    return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : String(v);
  }
  function num(v) {
    if (typeof v === 'number') return v;
    var s = String(v || '').trim().replace(/\s/g, '');
    if (s.indexOf(',') >= 0) s = s.replace(/\./g, '').replace(',', '.');
    var n = parseFloat(s);
    return isNaN(n) ? 0 : n;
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
  }
  function parseSeguro(texto) {
    try { return JSON.parse(texto); } catch (e) { return null; }
  }
  function renovarCsrf(json) {
    if (json && json.csrf_hash) csrfHash = json.csrf_hash;
  }
  function pedirEstado() {
    if (!app.dataset.urlEstado) return Promise.resolve();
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
  function post(url, payload) {
    var resultado = fila.then(function () { return requisicao(url, 'POST', payload, false); });
    fila = resultado.then(function () {}, function () {});
    return resultado;
  }
  function get(url) { return requisicao(url, 'GET', null, false); }

  /* Desenho do código p/ prévia (barras SVG / QR PNG via base, sem CDN). */
  function desenharCodigo(el, tipo, valor, formato) {
    if (!el || !valor) return;
    var chave = tipo + '|' + (formato || '') + '|' + valor;
    if (codigoCache[chave]) { el.innerHTML = codigoCache[chave]; return; }
    post(app.dataset.urlCodigo, { tipo: tipo, valor: valor, formato: formato || 'code128' })
      .then(function (d) {
        var html = '';
        if (d.svg) html = d.svg;
        else if (d.png_base64) html = '<img alt="QR Code" src="data:image/png;base64,' + d.png_base64 + '">';
        codigoCache[chave] = html;
        el.innerHTML = html;
      })
      .catch(function () { el.innerHTML = ''; });
  }

  var FONTES = {
    sistema: "Rubik,-apple-system,system-ui,'Segoe UI',Helvetica,Arial,sans-serif",
    arial: 'Arial,Helvetica,sans-serif', verdana: 'Verdana,Geneva,sans-serif',
    georgia: 'Georgia,serif', mono: "'Courier New',monospace"
  };
  var EXEMPLO = {
    empresa: 'Sua Empresa', produto_nome: 'Tela LCD 6.1"', preco: 'R$ 159,90',
    estoque: '12', unidade: 'UN', codigo: '7891234567895', os_numero: 'OS #123',
    cliente_nome: 'Maria Silva', cliente_telefone: '(11) 99999-8888',
    cliente_endereco: 'Rua Exemplo, 100 · Centro · São Paulo/SP · CEP 01000-000',
    equipamento: 'Celular Galaxy A54', defeito: 'Não carrega', status: 'Em andamento',
    tecnico: 'Carlos', data_entrada: '10/12/2026', previsao: '15/12/2026',
    data: dataBr(new Date().toISOString().slice(0, 10)), texto_livre: ''
  };

  /* ---------------- Editor de modelos (central) ---------------- */
  function iniciarEditor() {
    var container = document.getElementById('pm-etiquetas-editor');
    if (!container) return;
    var estado = { modelos: [], catalogo: null, situacao: 'produto_preco', atual: null };
    container.innerHTML = '<div class="pm-etq-vazio">Carregando modelos de etiqueta…</div>';

    function modelosDaSituacao() {
      return estado.modelos.filter(function (m) { return m.situacao === estado.situacao; });
    }
    function novoModelo() {
      var base = modelosDaSituacao().filter(function (m) { return m.padrao; })[0]
        || modelosDaSituacao()[0] || {};
      return {
        id: 0, nome: 'Novo modelo', situacao: estado.situacao,
        largura_mm: base.largura_mm || 60, altura_mm: base.altura_mm || 40,
        fonte: base.fonte || 'sistema', fonte_tamanho_pt: base.fonte_tamanho_pt || 11,
        codigo_tipo: base.codigo_tipo || 'barras', codigo_fonte: base.codigo_fonte || 'auto',
        mostrar_codigo_texto: true, campos: (base.campos || []).slice(),
        texto_livre: '', padrao: false
      };
    }
    function opcoes(mapa, selecionado) {
      return Object.keys(mapa).map(function (k) {
        return '<option value="' + esc(k) + '"' + (k === selecionado ? ' selected' : '')
          + '>' + esc(mapa[k]) + '</option>';
      }).join('');
    }
    function desenhar() {
      var cat = estado.catalogo;
      var m = estado.atual;
      var situacoes = {};
      Object.keys(cat.situacoes).forEach(function (k) { situacoes[k] = cat.situacoes[k].rotulo; });
      var camposPermitidos = cat.situacoes[estado.situacao].campos;
      var chips = modelosDaSituacao().map(function (mod) {
        return '<button type="button" class="pm-etq-modelo-chip'
          + (m && mod.id === m.id ? ' active' : '') + '" data-modelo="' + mod.id + '">'
          + esc(mod.nome) + (mod.padrao ? ' ★ padrão' : '') + '</button>';
      }).join('');
      container.innerHTML =
        '<div class="pm-etq-editor">'
        + '<div class="pm-etq-alert" id="pm-etq-feedback" hidden></div>'
        + '<div class="pm-etq-grid">'
        + '<div><label for="pm-etq-situacao">Situação</label>'
        + '<select id="pm-etq-situacao">' + opcoes(situacoes, estado.situacao) + '</select></div>'
        + '<div><label>Modelos</label><div class="pm-etq-modelos">' + chips
        + '<button type="button" class="pm-etq-modelo-chip" id="pm-etq-novo">+ Novo modelo</button></div></div>'
        + '</div>'
        + '<div class="pm-etq-grid">'
        + '<div><label for="pm-etq-nome">Nome do modelo</label><input id="pm-etq-nome" type="text" maxlength="120" value="' + esc(m.nome) + '"></div>'
        + '<div><label for="pm-etq-largura">Largura (mm)</label><input id="pm-etq-largura" type="number" min="20" max="210" step="0.5" value="' + esc(m.largura_mm) + '"></div>'
        + '<div><label for="pm-etq-altura">Altura (mm)</label><input id="pm-etq-altura" type="number" min="10" max="297" step="0.5" value="' + esc(m.altura_mm) + '"></div>'
        + '<div><label for="pm-etq-fonte">Fonte</label><select id="pm-etq-fonte">' + opcoes(cat.fontes, m.fonte) + '</select></div>'
        + '<div><label for="pm-etq-tamanho">Tamanho da fonte (pt)</label><input id="pm-etq-tamanho" type="number" min="6" max="72" step="0.5" value="' + esc(m.fonte_tamanho_pt) + '"></div>'
        + '<div><label for="pm-etq-codigo-tipo">Código na etiqueta</label><select id="pm-etq-codigo-tipo">' + opcoes(cat.codigo_tipos, m.codigo_tipo) + '</select></div>'
        + '<div><label for="pm-etq-codigo-fonte">Código do produto</label><select id="pm-etq-codigo-fonte">' + opcoes(cat.codigo_fontes, m.codigo_fonte) + '</select></div>'
        + '<div><label for="pm-etq-texto-livre">Texto livre (opcional)</label><input id="pm-etq-texto-livre" type="text" maxlength="255" value="' + esc(m.texto_livre || '') + '" placeholder="Ex.: Garantia de 90 dias"></div>'
        + '</div>'
        + '<div><label>Campos na etiqueta</label><div class="pm-etq-campos">'
        + camposPermitidos.map(function (c) {
            return '<label class="pm-etq-check"><input type="checkbox" data-campo="' + esc(c) + '"'
              + (m.campos.indexOf(c) >= 0 ? ' checked' : '') + '> ' + esc(cat.campos[c] || c) + '</label>';
          }).join('')
        + '</div></div>'
        + '<div class="pm-etq-grid">'
        + '<label class="pm-etq-check"><input type="checkbox" id="pm-etq-mostrar-texto"'
        + (m.mostrar_codigo_texto ? ' checked' : '') + '> Código em texto</label>'
        + '<label class="pm-etq-check"><input type="checkbox" id="pm-etq-padrao"'
        + (m.padrao ? ' checked' : '') + '> Modelo padrão</label>'
        + '</div>'
        + '<div><label>Prévia</label>'
        + '<div class="pm-etq-previa-wrap"><div class="pm-etq-previa-etiqueta" id="pm-etq-previa"></div>'
        + '</div></div>'
        + '<div class="pm-etq-actions">'
        + '<button type="button" class="pm-etq-btn pm-etq-btn-primary" id="pm-etq-salvar">Salvar modelo</button>'
        + (m.id ? '<button type="button" class="pm-etq-btn" id="pm-etq-duplicar">Duplicar</button>' : '')
        + (m.id && !m.padrao ? '<button type="button" class="pm-etq-btn" id="pm-etq-tornar-padrao">Tornar padrão</button>' : '')
        + (m.id ? '<button type="button" class="pm-etq-btn" id="pm-etq-excluir">Excluir</button>' : '')
        + '</div></div>';
      ligarEventos();
      desenharPrevia();
    }
    function lerFormulario() {
      var m = estado.atual;
      m.nome = document.getElementById('pm-etq-nome').value;
      m.largura_mm = num(document.getElementById('pm-etq-largura').value);
      m.altura_mm = num(document.getElementById('pm-etq-altura').value);
      m.fonte = document.getElementById('pm-etq-fonte').value;
      m.fonte_tamanho_pt = num(document.getElementById('pm-etq-tamanho').value);
      m.codigo_tipo = document.getElementById('pm-etq-codigo-tipo').value;
      m.codigo_fonte = document.getElementById('pm-etq-codigo-fonte').value;
      m.texto_livre = document.getElementById('pm-etq-texto-livre').value;
      m.mostrar_codigo_texto = document.getElementById('pm-etq-mostrar-texto').checked;
      m.padrao = document.getElementById('pm-etq-padrao').checked;
      var marcados = [];
      container.querySelectorAll('[data-campo]').forEach(function (cb) {
        if (cb.checked) marcados.push(cb.dataset.campo);
      });
      /* Ordem: mantém a ordem já salva e acrescenta os novos no fim. */
      m.campos = m.campos.filter(function (c) { return marcados.indexOf(c) >= 0; })
        .concat(marcados.filter(function (c) { return m.campos.indexOf(c) < 0; }));
      return m;
    }
    function desenharPrevia() {
      var m = lerFormulario();
      var previa = document.getElementById('pm-etq-previa');
      if (!previa) return;
      previa.style.width = Math.max(20, Math.min(210, m.largura_mm || 60)) + 'mm';
      previa.style.height = Math.max(10, Math.min(297, m.altura_mm || 40)) + 'mm';
      previa.style.fontFamily = FONTES[m.fonte] || FONTES.sistema;
      previa.style.fontSize = Math.max(6, Math.min(72, m.fonte_tamanho_pt || 11)) + 'pt';
      var html = m.campos.map(function (c) {
        var valor = c === 'texto_livre' ? (m.texto_livre || 'Texto livre') : (EXEMPLO[c] || '');
        return valor ? '<div class="pm-etq-campo pm-etq-campo-' + esc(c) + '">' + esc(valor) + '</div>' : '';
      }).join('');
      var ehOs = estado.catalogo.situacoes[estado.situacao].origem === 'os';
      var valorBarras = ehOs ? '123' : EXEMPLO.codigo;
      var formato = ehOs ? 'code128' : 'ean13';
      var valorQr = ehOs ? 'PMOS1:os=123' : EXEMPLO.codigo;
      var textoCodigo = ehOs ? 'OS #123' : EXEMPLO.codigo;
      if (m.codigo_tipo !== 'nenhum') {
        /* Sem código duplicado: campo "codigo" já mostra o número e,
         * em "ambos", o texto vai uma vez só (embaixo das barras). */
        var mostrarTextoCodigo = m.mostrar_codigo_texto
          && m.campos.indexOf('codigo') < 0;
        html += '<div class="pm-etq-codigos">';
        if (m.codigo_tipo === 'barras' || m.codigo_tipo === 'ambos') {
          html += '<div class="pm-etq-barras"><span data-codigo-barras></span>'
            + (mostrarTextoCodigo
              ? '<div class="pm-etq-codigo-texto">' + esc(textoCodigo) + '</div>' : '')
            + '</div>';
        }
        if (m.codigo_tipo === 'qr' || m.codigo_tipo === 'ambos') {
          html += '<div class="pm-etq-qr"><span data-codigo-qr></span>'
            + (m.codigo_tipo === 'qr' && mostrarTextoCodigo
              ? '<div class="pm-etq-codigo-texto">' + esc(textoCodigo) + '</div>' : '')
            + '</div>';
        }
        html += '</div>';
      }
      previa.innerHTML = html;
      var barras = previa.querySelector('[data-codigo-barras]');
      if (barras) {
        desenharCodigo(barras, 'barras', valorBarras, formato);
        var svgAltura = Math.max(6, (m.altura_mm || 40) * 0.28) + 'mm';
        var obs = new MutationObserver(function () {
          var svg = barras.querySelector('svg');
          if (svg) { svg.style.height = svgAltura; obs.disconnect(); }
        });
        obs.observe(barras, { childList: true });
      }
      var qr = previa.querySelector('[data-codigo-qr]');
      if (qr) {
        desenharCodigo(qr, 'qr', valorQr, null);
        var lado = Math.max(10, Math.min((m.altura_mm || 40) * 0.45, (m.largura_mm || 60) * 0.4)) + 'mm';
        var obsQr = new MutationObserver(function () {
          var img = qr.querySelector('img');
          if (img) { img.style.width = lado; img.style.height = lado; obsQr.disconnect(); }
        });
        obsQr.observe(qr, { childList: true });
      }
    }
    /* Salvar pela central não apaga o layout do editor visual:
     * mantém posições/imagens/textos e só reconcilia campos/código. */
    function sincronizarLayout(m) {
      if (!m.layout || !Array.isArray(m.layout.elementos)) return m;
      var els = m.layout.elementos.filter(function (e) {
        if (e.tipo === 'campo') return m.campos.indexOf(e.campo) >= 0;
        if (e.tipo === 'codigo') return m.codigo_tipo !== 'nenhum';
        return true;
      });
      var presentes = els.filter(function (e) { return e.tipo === 'campo'; })
        .map(function (e) { return e.campo; });
      var ordem = els.reduce(function (mx, e) { return Math.max(mx, e.ordem || 0); }, 0);
      m.campos.forEach(function (campo) {
        if (campo === 'texto_livre' || presentes.indexOf(campo) >= 0) return;
        ordem += 1;
        els.push({ id: 'el-central-' + ordem, tipo: 'campo', campo: campo,
          x: 4, y: 40, largura: 92, altura: 14, alinhamento: 'left',
          fonte_pt: m.fonte_tamanho_pt || 11, negrito: false, ordem: ordem });
      });
      var temCodigo = els.some(function (e) { return e.tipo === 'codigo'; });
      if (m.codigo_tipo !== 'nenhum' && !temCodigo) {
        ordem += 1;
        els.push({ id: 'el-central-codigo', tipo: 'codigo', x: 4, y: 68,
          largura: 92, altura: 29, alinhamento: 'center',
          fonte_pt: Math.max(6, Math.round((m.fonte_tamanho_pt || 11) * 0.8)),
          negrito: false, ordem: ordem });
      }
      var texto = els.filter(function (e) { return e.tipo === 'texto'; })[0];
      if (texto && m.texto_livre) texto.texto = m.texto_livre;
      m.layout = { versao: 1, elementos: els };
      return m;
    }
    function selecionar(id) {
      var achado = estado.modelos.filter(function (mod) { return mod.id === id; })[0];
      estado.atual = achado ? JSON.parse(JSON.stringify(achado)) : novoModelo();
      desenhar();
    }
    function recarregar(mensagem, manterId) {
      return get(app.dataset.urlModelos).then(function (d) {
        estado.modelos = d.modelos || [];
        estado.catalogo = d.catalogo || estado.catalogo;
        var alvo = manterId
          ? estado.modelos.filter(function (mod) { return mod.id === manterId; })[0]
          : modelosDaSituacao().filter(function (mod) { return mod.padrao; })[0]
            || modelosDaSituacao()[0];
        estado.atual = alvo ? JSON.parse(JSON.stringify(alvo)) : novoModelo();
        desenhar();
        if (mensagem) feedback(mensagem, 'ok');
      });
    }
    function ligarEventos() {
      document.getElementById('pm-etq-situacao').addEventListener('change', function (ev) {
        estado.situacao = ev.target.value;
        var padrao = modelosDaSituacao().filter(function (mod) { return mod.padrao; })[0]
          || modelosDaSituacao()[0];
        estado.atual = padrao ? JSON.parse(JSON.stringify(padrao)) : novoModelo();
        desenhar();
      });
      container.querySelectorAll('[data-modelo]').forEach(function (btn) {
        btn.addEventListener('click', function () { selecionar(Number(btn.dataset.modelo)); });
      });
      document.getElementById('pm-etq-novo').addEventListener('click', function () {
        estado.atual = novoModelo();
        desenhar();
      });
      container.querySelectorAll('input, select').forEach(function (el) {
        el.addEventListener('input', desenharPrevia);
        el.addEventListener('change', desenharPrevia);
      });
      document.getElementById('pm-etq-salvar').addEventListener('click', function () {
        var m = sincronizarLayout(lerFormulario());
        post(app.dataset.urlModeloSalvar, m)
          .then(function (d) {
            estado.modelos = d.modelos || estado.modelos;
            return recarregar(d.mensagem || 'Modelo salvo.', d.modelo && d.modelo.id);
          })
          .catch(function (e) { feedback(e.message, 'err'); });
      });
      var duplicar = document.getElementById('pm-etq-duplicar');
      if (duplicar) duplicar.addEventListener('click', function () {
        var m = lerFormulario();
        m.id = 0; m.padrao = false; m.nome = (m.nome || 'Modelo') + ' (cópia)';
        estado.atual = m;
        desenhar();
        feedback('Cópia pronta. Clique em "Salvar modelo".', 'warn');
      });
      var tornarPadrao = document.getElementById('pm-etq-tornar-padrao');
      if (tornarPadrao) tornarPadrao.addEventListener('click', function () {
        post(app.dataset.urlModeloPadrao, { id: estado.atual.id })
          .then(function (d) { return recarregar(d.mensagem, estado.atual.id); })
          .catch(function (e) { feedback(e.message, 'err'); });
      });
      var excluir = document.getElementById('pm-etq-excluir');
      if (excluir) excluir.addEventListener('click', function () {
        if (!window.confirm('Excluir o modelo "' + estado.atual.nome + '"?')) return;
        post(app.dataset.urlModeloExcluir, { id: estado.atual.id })
          .then(function (d) { return recarregar(d.mensagem); })
          .catch(function (e) { feedback(e.message, 'err'); });
      });
    }
    get(app.dataset.urlModelos)
      .then(function (d) {
        estado.modelos = d.modelos || [];
        estado.catalogo = d.catalogo;
        var padrao = modelosDaSituacao().filter(function (mod) { return mod.padrao; })[0]
          || modelosDaSituacao()[0];
        estado.atual = padrao ? JSON.parse(JSON.stringify(padrao)) : novoModelo();
        desenhar();
      })
      .catch(function (e) {
        container.innerHTML = '<div class="pm-etq-alert pm-etq-alert-err">' + esc(e.message) + '</div>';
      });
  }

  /* Relatórios: renderizador comum do Core (pm_relatorios_comum). */
  if (app.dataset.pagina === 'central-editor') iniciarEditor();
})();
