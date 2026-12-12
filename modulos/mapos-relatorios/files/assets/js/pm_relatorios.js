/* PAINEL Master — Módulo Relatórios Avançado v1.0.1
 * Tela declarativa: abas, filtros, resumo, gráfico (barras CSS, sem
 * biblioteca externa), tabela(s), CSV e impressão são montados a
 * partir do registro de relatórios vindo do Painel
 * (relatorios/catalogo + relatorios/gerar). Relatório novo declarado
 * no Core aparece aqui sem mudar este arquivo. Valores monetários em
 * centavos. Autor/Criador: Edgar Meireles · MIT.
 */
(function () {
  'use strict';
  if (window.__pmRelatoriosCarregado) return; window.__pmRelatoriosCarregado = true;
  var __alerta = document.getElementById('pm-rel-js-alerta'); if (__alerta) __alerta.hidden = true;
  var app = document.getElementById('pm-relatorios-app');
  if (!app) return;
  var dadosEl = document.getElementById('pm-relatorios-dados');
  var inicial = {};
  try { inicial = JSON.parse(dadosEl ? dadosEl.textContent : '{}') || {}; } catch (e) { inicial = {}; }
  var catalogo = inicial.catalogo || {};
  var relatorios = catalogo.relatorios || [];
  var opcoes = catalogo.opcoes || {};
  var periodoPadrao = catalogo.periodo_padrao || {};
  var config = catalogo.config || {};
  var urlGerar = app.getAttribute('data-url-gerar') || '';
  var urlCsv = app.getAttribute('data-url-csv') || '';
  var urlXls = app.getAttribute('data-url-xls') || '';
  var urlLayout = app.getAttribute('data-url-layout') || '';
  var ehAdmin = app.getAttribute('data-eh-admin') === '1';
  var csrfName = app.getAttribute('data-csrf-name') || '';
  var csrfHash = app.getAttribute('data-csrf-hash') || '';
  var atual = relatorios.length ? relatorios[0].id : null;
  var ultimoResultado = null;

  function el(tag, classe, texto) {
    var n = document.createElement(tag);
    if (classe) n.className = classe;
    if (texto !== undefined && texto !== null) n.textContent = String(texto);
    return n;
  }
  function fmtMoeda(centavos) {
    if (centavos === null || centavos === undefined) return '—';
    return (Number(centavos) / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
  }
  function fmtValor(valor, tipo) {
    if (valor === null || valor === undefined || valor === '') return '—';
    if (tipo === 'moeda') return fmtMoeda(valor);
    if (tipo === 'pct') return Number(valor).toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + '%';
    if (tipo === 'data') {
      var p = String(valor).slice(0, 10).split('-');
      return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : String(valor);
    }
    if (tipo === 'dias') return Number(valor).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + ' dias';
    if (tipo === 'numero') return Number(valor).toLocaleString('pt-BR');
    return String(valor);
  }
  function feedback(mensagem, tipo) {
    // Erro não deixa "Carregando…" para sempre (1.0.1).
    if (mensagem && tipo === 'err') {
      document.querySelectorAll('*').forEach(function (el) {
        if (!el.children.length && /^Carregando/.test(el.textContent.trim())) el.textContent = mensagem;
      });
    }
    var box = document.getElementById('pm-rel-feedback');
    if (!box) return;
    box.className = 'pm-rel-alert pm-rel-alert-' + (tipo || 'ok');
    box.textContent = mensagem;
    box.hidden = !mensagem;
  }
  function defAtual() {
    for (var i = 0; i < relatorios.length; i++) {
      if (relatorios[i].id === atual) return relatorios[i];
    }
    return null;
  }

  function montarAbas() {
    var nav = document.getElementById('pm-rel-tabs');
    nav.innerHTML = '';
    relatorios.forEach(function (r) {
      var b = el('button', 'pm-rel-tab' + (r.id === atual ? ' active' : ''), r.titulo);
      b.type = 'button';
      b.setAttribute('aria-pressed', r.id === atual ? 'true' : 'false');
      b.addEventListener('click', function () {
        atual = r.id;
        montarAbas();
        montarFiltros();
        gerar();
      });
      nav.appendChild(b);
    });
  }

  function campoFiltro(filtro) {
    var wrap = el('div');
    if (filtro.type === 'periodo') {
      var grid = el('div', 'pm-rel-filtros');
      [['inicio', 'De', periodoPadrao.inicio], ['fim', 'Até', periodoPadrao.fim]].forEach(function (par) {
        var d = el('div');
        var lab = el('label', null, par[1]);
        lab.setAttribute('for', 'pm-rel-f-' + par[0]);
        var input = el('input');
        input.type = 'date';
        input.id = 'pm-rel-f-' + par[0];
        input.setAttribute('data-filtro', par[0]);
        if (par[2]) input.value = par[2];
        d.appendChild(lab);
        d.appendChild(input);
        grid.appendChild(d);
      });
      wrap.appendChild(grid);
      return wrap;
    }
    var label = el('label', null, filtro.label);
    label.setAttribute('for', 'pm-rel-f-' + filtro.key);
    wrap.appendChild(label);
    if (filtro.type === 'select') {
      var select = el('select');
      select.id = 'pm-rel-f-' + filtro.key;
      select.setAttribute('data-filtro', filtro.key);
      var fonte = opcoes[filtro.options_source] || [];
      var vazio = el('option', null, filtro.options_source === 'agrupamento' ? 'Dia' : 'Todos');
      vazio.value = filtro.options_source === 'agrupamento' ? 'dia' : '';
      select.appendChild(vazio);
      fonte.forEach(function (op) {
        if (filtro.options_source === 'agrupamento' && op.id === 'dia') return;
        var o = el('option', null, typeof op === 'string' ? op : op.nome);
        o.value = typeof op === 'string' ? op : op.id;
        select.appendChild(o);
      });
      wrap.appendChild(select);
    } else {
      var numero = el('input');
      numero.type = 'number';
      numero.min = '1';
      numero.id = 'pm-rel-f-' + filtro.key;
      numero.setAttribute('data-filtro', filtro.key);
      if (filtro.key === 'dias_parado' && config.dias_estoque_parado) numero.value = config.dias_estoque_parado;
      if (filtro.key === 'dias_inativo' && config.dias_cliente_inativo) numero.value = config.dias_cliente_inativo;
      wrap.appendChild(numero);
    }
    return wrap;
  }

  function montarFiltros() {
    var def = defAtual();
    var titulo = document.getElementById('pm-rel-titulo');
    if (titulo) titulo.textContent = def ? def.titulo : 'Relatórios';
    var box = document.getElementById('pm-rel-filtros');
    box.innerHTML = '';
    if (!def) return;
    (def.filtros || []).forEach(function (filtro) {
      box.appendChild(campoFiltro(filtro));
    });
  }

  function coletarFiltros() {
    var params = new URLSearchParams();
    params.set('id', atual);
    app.querySelectorAll('[data-filtro]').forEach(function (campo) {
      var valor = (campo.value || '').trim();
      if (valor !== '') params.set(campo.getAttribute('data-filtro'), valor);
    });
    return params;
  }

  function tabela(colunas, linhas) {
    var wrap = el('div', 'pm-rel-tabela-wrap');
    var table = el('table');
    var thead = el('thead');
    var trh = el('tr');
    colunas.forEach(function (c, indice) {
      var th = el('th', c.type === 'texto' || c.type === 'data' ? null : 'num');
      var btn = el('button', null, c.label);
      btn.type = 'button';
      btn.title = 'Ordenar por ' + c.label;
      btn.addEventListener('click', function () {
        var desc = btn.dataset.ordem !== 'desc';
        btn.dataset.ordem = desc ? 'desc' : 'asc';
        var linhasOrd = Array.prototype.slice.call(tbody.querySelectorAll('tr'));
        linhasOrd.sort(function (a, b) {
          var va = a.children[indice] ? a.children[indice].dataset.valor : '';
          var vb = b.children[indice] ? b.children[indice].dataset.valor : '';
          var na = parseFloat(va), nb = parseFloat(vb);
          var cmp = (!isNaN(na) && !isNaN(nb) && va !== '' && vb !== '')
            ? na - nb : String(va).localeCompare(String(vb), 'pt-BR');
          return desc ? -cmp : cmp;
        });
        linhasOrd.forEach(function (l) { tbody.appendChild(l); });
      });
      th.appendChild(btn);
      trh.appendChild(th);
    });
    thead.appendChild(trh);
    table.appendChild(thead);
    var tbody = el('tbody');
    if (!linhas.length) {
      var trVazio = el('tr');
      var tdVazio = el('td', 'pm-rel-vazio', 'Nenhum registro neste período/filtro.');
      tdVazio.colSpan = Math.max(1, colunas.length);
      trVazio.appendChild(tdVazio);
      tbody.appendChild(trVazio);
    }
    linhas.forEach(function (linha) {
      var tr = el('tr');
      if (linha._link && linha._link.rota) {
        tr.className = 'pm-rel-clicavel';
        tr.title = linha._link.rotulo || 'Abrir registro';
        tr.addEventListener('click', function () {
          var base = window.location.pathname.replace(/index\.php.*$/, '');
          window.location.href = base + 'index.php/' + linha._link.rota;
        });
      }
      colunas.forEach(function (c) {
        var td = el('td', c.type === 'texto' || c.type === 'data' ? null : 'num',
          fmtValor(linha[c.key], c.type));
        td.dataset.label = c.label;
        td.dataset.valor = linha[c.key] == null ? '' : String(linha[c.key]);
        tr.appendChild(td);
      });
      tbody.appendChild(tr);
    });
    table.appendChild(tbody);
    wrap.appendChild(table);
    return wrap;
  }

  function grafico(g) {
    if (!g || !g.itens || !g.itens.length) return null;
    var max = 0;
    g.itens.forEach(function (i) { max = Math.max(max, Math.abs(Number(i.valor) || 0)); });
    var box = el('div');
    box.appendChild(el('h3', null, g.titulo || 'Gráfico'));
    var lista = el('div', 'pm-rel-grafico');
    g.itens.forEach(function (item) {
      var linha = el('div', 'pm-rel-barra-linha');
      var label = el('div', 'pm-rel-barra-label', item.label);
      label.title = String(item.label);
      var trilho = el('div', 'pm-rel-barra-trilho');
      var barra = el('div', 'pm-rel-barra');
      barra.style.width = (max > 0 ? Math.max(1, Math.abs(Number(item.valor) || 0) / max * 100) : 0) + '%';
      trilho.appendChild(barra);
      linha.appendChild(label);
      linha.appendChild(trilho);
      // Sem duplicação: o valor já está na tabela; barra é visual.
      if (!g.ocultar_valores) {
        linha.appendChild(el('div', 'pm-rel-barra-valor',
          fmtValor(item.valor, g.formato === 'moeda' ? 'moeda' : 'numero')));
      }
      lista.appendChild(linha);
    });
    box.appendChild(lista);
    return box;
  }


  // ---- Layout do relatório (cabeçalho/rodapé, placeholders) ----
  function valoresLayout(dados) {
    var rel = dados.relatorio || {}, per = dados.periodo || {};
    var emp = dados.empresa || {}, usr = dados.usuario || {};
    var gerado = dados.gerado_em ? new Date(dados.gerado_em) : new Date();
    var filtros = [];
    Object.keys(dados.filtros_aplicados || {}).forEach(function (k) {
      var v = dados.filtros_aplicados[k];
      if (v === '' || v === null || v === 0 || v === '0' || k === 'inicio' || k === 'fim') return;
      filtros.push(k + ': ' + v);
    });
    var resumo = (dados.resumo || []).map(function (i) {
      return i.label + ': ' + fmtValor(i.valor, i.tipo);
    }).join(' · ');
    var total = (dados.linhas || []).length;
    (dados.extras || []).forEach(function (e) { total += (e.linhas || []).length; });
    return {
      empresa: emp.nome || '', documento: emp.documento || '',
      inscricao_estadual: emp.inscricao_estadual || '', endereco: emp.endereco || '',
      rua: emp.rua || '', numero: emp.numero || '', bairro: emp.bairro || '',
      cidade: emp.cidade || '', uf: emp.uf || '', cep: emp.cep || '',
      telefone: emp.telefone || '', email: emp.email || '', logo: emp.logo_url || '',
      relatorio: rel.titulo || 'Relatório', descricao: rel.descricao || '',
      periodo: fmtValor(per.inicio, 'data') + ' a ' + fmtValor(per.fim, 'data'),
      inicio: fmtValor(per.inicio, 'data'), fim: fmtValor(per.fim, 'data'),
      filtros: filtros.length ? filtros.join(' · ') : 'sem filtros adicionais',
      total_linhas: String(total), resumo: resumo,
      data: gerado.toLocaleDateString('pt-BR'),
      hora: gerado.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' }),
      data_hora: gerado.toLocaleString('pt-BR'),
      usuario: usr.nome || '', pagina: '—', paginas: '—',
      base: dados.base_nome || '', painel_versao: '', modulo_versao: '1.0.1'
    };
  }
  function resolverLayout(modelo, dados) {
    var valores = valoresLayout(dados);
    // Paginação real sai na margem da impressão (@page) e no XLS
    // (&P/&N): o segmento "Página {{pagina}} de {{paginas}}" não é
    // repetido no corpo (evita "Página — de —" na tela).
    var texto = String(modelo || '')
      .replace(/P[áa]gina\s*\{\{\s*pagina\s*\}\}\s*de\s*\{\{\s*paginas\s*\}\}/gi, '')
      .replace(/\{\{\s*([a-z_]+)\s*\}\}/g, function (m, chave) {
        return chave === 'logo' ? '' : (valores[chave] !== undefined ? valores[chave] : '');
      });
    return texto.split('\n').map(function (l) { return l.trim(); })
      .filter(function (l) { return l !== ''; }).join('\n');
  }
  function blocoLayout(dados, parte) {
    var layout = dados.layout || {};
    var modelo = layout[parte] || '';
    var texto = resolverLayout(modelo, dados);
    var emp = dados.empresa || {};
    var querLogo = parte === 'cabecalho' && layout.mostrar_logo && emp.logo_url;
    if (!texto && !querLogo) return null;
    var alinhamento = parte === 'cabecalho'
      ? (layout.alinhamento_cabecalho || 'centro') : (layout.alinhamento_rodape || 'centro');
    var box = el('div', (parte === 'cabecalho' ? 'pm-rel-layout-cab' : 'pm-rel-layout-rod')
      + ' pm-rel-alinha-' + alinhamento
      + (layout.mostrar_linha ? (parte === 'cabecalho'
          ? ' pm-rel-layout-linha-cab' : ' pm-rel-layout-linha-rod') : ''));
    if (layout.fonte_tamanho) box.style.fontSize = Number(layout.fonte_tamanho) + 'px';
    if (querLogo) {
      var img = el('img', 'pm-rel-logo pm-rel-logo-' + (layout.logo_posicao || 'esquerda'));
      img.src = emp.logo_url;
      img.alt = 'Logo de ' + (emp.nome || 'empresa');
      box.appendChild(img);
    }
    if (texto) box.appendChild(document.createTextNode(texto));
    return box;
  }
  function resumoNoLayout(dados) {
    var layout = dados.layout || {};
    return String(layout.cabecalho || '').indexOf('{{resumo}}') >= 0
      || String(layout.rodape || '').indexOf('{{resumo}}') >= 0;
  }

  function renderizar(dados) {
    ultimoResultado = dados;
    var box = document.getElementById('pm-rel-resultado');
    box.innerHTML = '';
    var def = dados.relatorio || defAtual() || {};
    var periodo = dados.periodo || {};
    // Cabeçalho do layout é a única fonte de título/período/empresa
    // (sem repetir período solto acima da tabela).
    var cab = blocoLayout(dados, 'cabecalho');
    if (cab) box.appendChild(cab);
    (dados.avisos || []).forEach(function (aviso) {
      box.appendChild(el('div', 'pm-rel-alert pm-rel-alert-warn', aviso));
    });
    if ((dados.resumo || []).length && !resumoNoLayout(dados)) {
      var resumo = el('div', 'pm-rel-resumo');
      dados.resumo.forEach(function (item) {
        var kpi = el('div', 'pm-rel-kpi');
        kpi.appendChild(el('div', 'pm-rel-kpi-label', item.label));
        kpi.appendChild(el('div', 'pm-rel-kpi-valor', fmtValor(item.valor, item.tipo)));
        if (item.delta_pct !== null && item.delta_pct !== undefined) {
          var sobe = Number(item.delta_pct) >= 0;
          kpi.appendChild(el('div', 'pm-rel-delta ' + (sobe ? 'sobe' : 'desce'),
            (sobe ? '▲ ' : '▼ ') + fmtValor(Math.abs(Number(item.delta_pct)), 'pct')
            + ' vs. período anterior'));
        }
        resumo.appendChild(kpi);
      });
      box.appendChild(resumo);
    }
    var g = grafico(dados.grafico);
    if (g) box.appendChild(g);
    box.appendChild(tabela(def.colunas || [], dados.linhas || []));
    (dados.extras || []).forEach(function (extra) {
      var secao = el('div', 'pm-rel-extra');
      secao.appendChild(el('h3', null, extra.titulo || ''));
      secao.appendChild(tabela(extra.colunas || [], extra.linhas || []));
      box.appendChild(secao);
    });
    var rod = blocoLayout(dados, 'rodape');
    if (rod) box.appendChild(rod);
  }


  // ---- CSRF serializado (fila + renovação + retry, nunca 403 cru) ----
  var filaPost = Promise.resolve();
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
  function postJsonUmaVez(url, corpo) {
    var fd = new FormData();
    var csrf = csrfDoCookie();
    fd.append(csrf ? csrf.campo : csrfName, csrf ? csrf.valor : csrfHash);
    fd.append('payload', JSON.stringify(corpo || {}));
    return fetch(url, { method: 'POST', credentials: 'same-origin',
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: fd })
      .then(function (r) {
        return r.text().then(function (texto) {
          var json = null;
          try { json = JSON.parse(texto); } catch (e) { json = null; }
          if (json && json.csrf_hash) csrfHash = json.csrf_hash;
          if (!json) {
            var e = new Error(r.status === 403
              ? 'A base recusou a ação (HTTP 403): token vencido, sessão expirada ou sem permissão. Recarregue a tela.'
              : 'Resposta inesperada do servidor (HTTP ' + r.status + '). Recarregue a página e tente de novo.');
            e.code = r.status === 403 ? 'HTTP_403_SEM_JSON' : 'HTTP_SEM_JSON';
            throw e;
          }
          return json;
        });
      });
  }
  function postJson(url, corpo) {
    var executar = function () {
      return postJsonUmaVez(url, corpo).catch(function (err) {
        if (!err || err.code !== 'HTTP_403_SEM_JSON') throw err;
        // Renova o token na rota de estado (GET do editor) e repete 1x.
        return fetch(urlLayout, { credentials: 'same-origin' })
          .then(function (r) { return r.json().catch(function () { return {}; }); })
          .then(function (j) {
            if (j.csrf_hash) csrfHash = j.csrf_hash;
            return postJsonUmaVez(url, corpo);
          });
      });
    };
    var resultado = filaPost.then(executar, executar);
    filaPost = resultado.then(function () {}, function () {});
    return resultado;
  }

  // ---- Editor de layout (só admin: botão nem existe p/ não-admin) ----
  var layoutAtual = null, placeholders = [], campoFoco = null;
  var PADRAO_LAYOUT = {
    cabecalho: '{{empresa}}\n{{relatorio}} — {{periodo}}',
    rodape: 'Gerado em {{data_hora}} por {{usuario}} · Página {{pagina}} de {{paginas}} · {{total_linhas}} linha(s)',
    alinhamento_cabecalho: 'centro', alinhamento_rodape: 'centro',
    fonte_tamanho: 13, mostrar_logo: true, logo_posicao: 'esquerda', mostrar_linha: true
  };
  function layoutDoFormulario() {
    return {
      cabecalho: document.getElementById('pm-rel-layout-cabecalho').value,
      rodape: document.getElementById('pm-rel-layout-rodape').value,
      alinhamento_cabecalho: document.getElementById('pm-rel-layout-alinha-cab').value,
      alinhamento_rodape: document.getElementById('pm-rel-layout-alinha-rod').value,
      fonte_tamanho: Number(document.getElementById('pm-rel-layout-fonte').value) || 13,
      mostrar_logo: document.getElementById('pm-rel-layout-logo').checked,
      logo_posicao: document.getElementById('pm-rel-layout-logo-pos').value,
      mostrar_linha: document.getElementById('pm-rel-layout-linha').checked
    };
  }
  function preencherEditor(layout) {
    document.getElementById('pm-rel-layout-cabecalho').value = layout.cabecalho || '';
    document.getElementById('pm-rel-layout-rodape').value = layout.rodape || '';
    document.getElementById('pm-rel-layout-alinha-cab').value = layout.alinhamento_cabecalho || 'centro';
    document.getElementById('pm-rel-layout-alinha-rod').value = layout.alinhamento_rodape || 'centro';
    document.getElementById('pm-rel-layout-fonte').value = layout.fonte_tamanho || 13;
    document.getElementById('pm-rel-layout-logo').checked = !!layout.mostrar_logo;
    document.getElementById('pm-rel-layout-logo-pos').value = layout.logo_posicao || 'esquerda';
    document.getElementById('pm-rel-layout-linha').checked = !!layout.mostrar_linha;
    previaEditor();
  }
  function previaEditor() {
    var box = document.getElementById('pm-rel-layout-previa');
    if (!box) return;
    box.innerHTML = '';
    var dados = ultimoResultado || {
      relatorio: defAtual() || {}, periodo: periodoPadrao,
      empresa: (catalogo.empresa || {}), layout: layoutDoFormulario(),
      resumo: [], linhas: [], extras: [], filtros_aplicados: {},
      usuario: inicial.usuario ? { nome: inicial.usuario.usuario_nome || '' } : {},
      base_nome: '', gerado_em: new Date().toISOString()
    };
    var copia = Object.assign({}, dados, { layout: layoutDoFormulario() });
    var cab = blocoLayout(copia, 'cabecalho');
    if (cab) box.appendChild(cab);
    box.appendChild(el('p', 'pm-rel-muted', '— tabela do relatório —'));
    var rod = blocoLayout(copia, 'rodape');
    if (rod) box.appendChild(rod);
  }
  function montarChips() {
    var box = document.getElementById('pm-rel-layout-chips');
    if (!box) return;
    box.innerHTML = '';
    var grupoAtual = '';
    placeholders.forEach(function (ph) {
      if (ph.grupo !== grupoAtual) {
        grupoAtual = ph.grupo;
        box.appendChild(el('div', 'pm-rel-chip-grupo', grupoAtual));
      }
      var chip = el('button', 'pm-rel-chip', ph.rotulo + ' {{' + ph.chave + '}}');
      chip.type = 'button';
      chip.addEventListener('click', function () {
        var campo = campoFoco || document.getElementById('pm-rel-layout-cabecalho');
        var insercao = '{{' + ph.chave + '}}';
        var ini = campo.selectionStart || campo.value.length;
        var fim = campo.selectionEnd || ini;
        campo.value = campo.value.slice(0, ini) + insercao + campo.value.slice(fim);
        campo.focus();
        campo.setSelectionRange(ini + insercao.length, ini + insercao.length);
        previaEditor();
      });
      box.appendChild(chip);
    });
  }
  function abrirEditor() {
    var secao = document.getElementById('pm-rel-editor');
    if (!secao || !ehAdmin) return;
    secao.hidden = false;
    fetch(urlLayout, { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        if (!json.ok) throw new Error(json.error || 'Não foi possível abrir o editor.');
        if (json.csrf_hash) csrfHash = json.csrf_hash;
        layoutAtual = json.data.layout;
        placeholders = json.data.placeholders || [];
        if (json.data.empresa) catalogo.empresa = json.data.empresa;
        montarChips();
        preencherEditor(layoutAtual);
        secao.scrollIntoView({ behavior: 'smooth', block: 'start' });
      })
      .catch(function (e) { feedback(e.message || String(e), 'err'); });
  }
  function ligarEditor() {
    var btn = document.getElementById('pm-rel-btn-layout');
    if (!btn || !ehAdmin) return; // não-admin: sem botão, sem editor
    btn.addEventListener('click', abrirEditor);
    ['pm-rel-layout-cabecalho', 'pm-rel-layout-rodape'].forEach(function (id) {
      var campo = document.getElementById(id);
      campo.addEventListener('focus', function () { campoFoco = campo; });
      campo.addEventListener('input', previaEditor);
    });
    ['pm-rel-layout-alinha-cab', 'pm-rel-layout-alinha-rod', 'pm-rel-layout-fonte',
     'pm-rel-layout-logo-pos', 'pm-rel-layout-logo', 'pm-rel-layout-linha'].forEach(function (id) {
      document.getElementById(id).addEventListener('change', previaEditor);
    });
    document.getElementById('pm-rel-layout-fechar').addEventListener('click', function () {
      document.getElementById('pm-rel-editor').hidden = true;
    });
    document.getElementById('pm-rel-layout-padrao').addEventListener('click', function () {
      preencherEditor(PADRAO_LAYOUT);
      feedback('Layout padrão na prévia (não salvo).', 'warn');
    });
    document.getElementById('pm-rel-layout-salvar').addEventListener('click', function () {
      var salvar = document.getElementById('pm-rel-layout-salvar');
      salvar.disabled = true;
      postJson(urlLayout, { layout: layoutDoFormulario() })
        .then(function (json) {
          if (!json.ok) throw new Error(json.error || 'Falha ao salvar o layout.');
          layoutAtual = json.data.layout;
          feedback('Layout salvo.', 'ok');
          gerar();
        })
        .catch(function (e) { feedback(e.message || String(e), 'err'); })
        .then(function () { salvar.disabled = false; });
    });
  }

  var ultimoDados = null;
  function filtrarResultado() {
    var campo = document.getElementById('pm-rel-busca');
    var termo = campo ? campo.value.trim().toLowerCase() : '';
    document.querySelectorAll('#pm-rel-resultado tbody tr').forEach(function (tr) {
      tr.hidden = termo !== '' && tr.textContent.toLowerCase().indexOf(termo) < 0;
    });
  }
  function auditarExportacao(formato) {
    var url = app.getAttribute('data-url-exportacao');
    if (!url || typeof postJson !== 'function') return;
    var rel = (ultimoDados && ultimoDados.relatorio) || {};
    var per = (ultimoDados && ultimoDados.periodo) || {};
    postJson(url, { formato: formato, relatorio_id: rel.id || atual || '',
      relatorio_titulo: rel.titulo || '', periodo_inicio: per.inicio || '',
      periodo_fim: per.fim || '',
      linhas: ((ultimoDados && ultimoDados.linhas) || []).length }).catch(function () {});
  }
  function gerar() {
    if (!atual) return;
    var btn = document.getElementById('pm-rel-btn-gerar');
    if (btn) btn.disabled = true;
    feedback('', 'ok');
    var box = document.getElementById('pm-rel-resultado');
    box.innerHTML = '';
    box.appendChild(el('div', 'pm-rel-vazio', 'Gerando relatório pelo Painel…'));
    fetch(urlGerar + '?' + coletarFiltros().toString(), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        if (!json.ok) throw new Error(json.error || 'Falha ao gerar o relatório.');
        ultimoDados = json.data || {};
        var podeExportar = ultimoDados.pode_exportar !== false;
        document.getElementById('pm-rel-btn-csv').hidden = !podeExportar;
        document.getElementById('pm-rel-btn-xls').hidden = !podeExportar;
        renderizar(ultimoDados);
        filtrarResultado();
      })
      .catch(function (e) {
        box.innerHTML = '';
        feedback(e.message || String(e), 'err');
      })
      .then(function () { if (btn) btn.disabled = false; });
  }

  document.getElementById('pm-rel-btn-gerar').addEventListener('click', gerar);
  document.getElementById('pm-rel-btn-csv').addEventListener('click', function () {
    if (!atual) return;
    window.location.href = urlCsv + '?' + coletarFiltros().toString();
  });
  document.getElementById('pm-rel-btn-xls').addEventListener('click', function () {
    if (!atual) return;
    window.location.href = urlXls + '?' + coletarFiltros().toString();
  });
  ligarEditor();
  document.getElementById('pm-rel-btn-imprimir').addEventListener('click', function () {
    auditarExportacao('pdf');
    window.print();
  });
  var campoBusca = document.getElementById('pm-rel-busca');
  if (campoBusca) campoBusca.addEventListener('input', filtrarResultado);

  if (!relatorios.length) {
    feedback('Nenhum relatório disponível. Confira a conexão no Painel Master.', 'err');
  } else {
    montarAbas();
    montarFiltros();
    gerar();
  }
})();

/* Lista enxuta (transversal): ultimos 10 registros resumidos; o resto
 * so aparece no "Mostrar mais" (+10 por toque). Detalhe continua ao
 * abrir o registro. Agrupa por pai (tbody/secao), respeita item
 * oculto por filtro/busca e reaplica quando a lista e redesenhada.
 * Sem style=/JS inline; impressao mostra tudo (CSS @media print). */
(function () {
  var LISTAS = [["#pm-rel-resultado", "tbody tr"], [".pm-rel-modulo-grid", ".pm-rel-modulo-card"]];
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

/* Relatórios dos módulos centralizados (1.0.1): card gera aqui,
   pelo renderizador comum do Core — sem abrir a tela do módulo. */
(function () {
  'use strict';
  document.addEventListener('DOMContentLoaded', function () {
    var app = document.getElementById('pm-relatorios-app');
    var card = document.getElementById('pm-rel-modulo-card');
    var resultado = document.getElementById('pm-rel-modulo-resultado');
    var titulo = document.getElementById('pm-rel-modulo-titulo');
    if (!app || !card || !resultado) return;
    var urlModulo = app.getAttribute('data-url-modulo') || '';
    document.querySelectorAll('[data-pm-rel-modulo]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        if (!window.PmRelatoriosComum) return;
        card.hidden = false;
        titulo.textContent = btn.getAttribute('data-titulo') || 'Relatório do módulo';
        var url = urlModulo + '?slug=' + encodeURIComponent(btn.getAttribute('data-slug') || '')
          + '&id=' + encodeURIComponent(btn.getAttribute('data-id') || '');
        window.PmRelatoriosComum.montar(resultado, {
          url: url,
          titulo: btn.getAttribute('data-titulo') || 'Relatório',
          descricao: btn.getAttribute('data-descricao') || '',
          aoExportar: function (formato, linhas) {
            var urlExp = app.getAttribute('data-url-exportacao');
            if (!urlExp) return;
            var corpo = new URLSearchParams();
            corpo.set(app.getAttribute('data-csrf-name') || '', app.getAttribute('data-csrf-hash') || '');
            corpo.set('payload', JSON.stringify({ formato: formato,
              relatorio_id: btn.getAttribute('data-id') || '',
              relatorio_titulo: btn.getAttribute('data-titulo') || '',
              linhas: linhas || 0 }));
            fetch(urlExp, { method: 'POST', credentials: 'same-origin',
              headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
              body: corpo.toString() }).catch(function () {});
          }
        });
        card.scrollIntoView({ behavior: 'smooth', block: 'start' });
      });
    });
  });
})();
