'use strict';
/* Site v1.0.1 — tela só apresentação; dados pelo Painel via controller
 * ajax_* da base. POSTs serializados numa fila única com renovação de
 * CSRF em toda resposta e repetição única em 403 sem JSON. Sem style=
 * solto nem JS inline (CSP da base); cores da prévia vão por variáveis. */
(function () {
  if (window.__pmSiteCarregado) return; window.__pmSiteCarregado = true;
  var __alerta = document.getElementById('pm-st-js-alerta'); if (__alerta) __alerta.hidden = true;
  var app = document.getElementById('pm-site-app');
  if (!app) return;
  var dados = {};
  try { dados = JSON.parse(document.getElementById('pm-site-dados').textContent || '{}'); } catch (e) { dados = {}; }
  var estado = dados.estado || {};
  var csrfName = app.dataset.csrfName || '';
  var csrfHash = app.dataset.csrfHash || '';
  var fila = Promise.resolve();
  var aba = 'site';
  var passo = 1;

  /* Tipos de empresa: a lista vem do backend (site/estado
   * tipos_empresa); estes são só a reserva, nos mesmos ids. */
  var TIPOS_PADRAO = [
    { id: 'assistencia_celulares', nome: 'Assistência de celulares', texto: 'Troca de tela, bateria, reparos e acessórios.' },
    { id: 'tecnico_refrigeracao', nome: 'Técnico de refrigeração', texto: 'Geladeira, ar-condicionado e câmara fria.' },
    { id: 'mecanico', nome: 'Mecânico', texto: 'Revisão, freios, suspensão e motor.' },
    { id: 'atelie_costura_personalizacao', nome: 'Ateliê de costura e personalização', texto: 'Ajustes, sob medida e peças personalizadas.' }
  ];
  function tiposEmpresa() {
    var doBackend = lista(estado.tipos_empresa).map(function (t) {
      return typeof t === 'string'
        ? { id: t, nome: t, texto: '' }
        : { id: texto(t.id, t.tipo), nome: texto(t.nome, t.titulo, t.id), texto: texto(t.texto, t.descricao) };
    }).filter(function (t) { return t.id; });
    return doBackend.length ? doBackend : TIPOS_PADRAO;
  }
  /* Temas: a lista vem do Painel (estado.temas); reserva nos mesmos ids. */
  var TEMAS_PADRAO = [
    { id: 'moderno_azul_dourado', nome: 'Azul e dourado', primaria: '#0b2a5b', destaque: '#d4a017' },
    { id: 'verde', nome: 'Verde', primaria: '#14532d', destaque: '#22c55e' },
    { id: 'escuro', nome: 'Escuro', primaria: '#111827', destaque: '#f59e0b' },
    { id: 'vermelho', nome: 'Vermelho', primaria: '#7f1d1d', destaque: '#ef4444' },
    { id: 'roxo', nome: 'Roxo', primaria: '#4c1d95', destaque: '#a78bfa' },
    { id: 'grafite', nome: 'Grafite', primaria: '#27272a', destaque: '#f59e0b' },
    { id: 'claro', nome: 'Claro', primaria: '#2563eb', destaque: '#f97316' }
  ];
  function temas() {
    var doBackend = lista(estado.temas).map(function (t) {
      return { id: texto(t.id), nome: texto(t.nome, t.id),
        primaria: texto(t.cor_primaria, t.primaria), destaque: texto(t.cor_destaque, t.destaque) };
    }).filter(function (t) { return t.id; });
    return doBackend.length ? doBackend : TEMAS_PADRAO;
  }
  var TEMAS = temas();
  var SERVICOS_PADRAO = {
    assistencia_celulares: [
      { titulo: 'Troca de tela', texto: 'Tela nova com garantia, no mesmo dia.', icone: '📱' },
      { titulo: 'Bateria', texto: 'Bateria viciada? Trocamos na hora.', icone: '🔋' },
      { titulo: 'Reparos', texto: 'Conector, câmera, som e placa.', icone: '🛠' },
      { titulo: 'Acessórios', texto: 'Capas, películas e carregadores.', icone: '🎧' }
    ],
    tecnico_refrigeracao: [
      { titulo: 'Geladeira', texto: 'Não gela, vaza ou faz barulho? A gente resolve.', icone: '🧊' },
      { titulo: 'Ar-condicionado', texto: 'Instalação, limpeza e manutenção.', icone: '❄️' },
      { titulo: 'Câmara fria', texto: 'Manutenção para comércio e indústria.', icone: '🏭' },
      { titulo: 'Atendimento no local', texto: 'Visita técnica com orçamento sem compromisso.', icone: '🛵' }
    ],
    mecanico: [
      { titulo: 'Revisão', texto: 'Revisão completa com checklist.', icone: '🔍' },
      { titulo: 'Freios e suspensão', texto: 'Segurança em dia, sem enrolação.', icone: '🛞' },
      { titulo: 'Motor', texto: 'Diagnóstico e reparo com garantia.', icone: '⚙️' },
      { titulo: 'Troca de óleo', texto: 'Óleo e filtros das melhores marcas.', icone: '🛢' }
    ],
    atelie_costura_personalizacao: [
      { titulo: 'Ajustes e consertos', texto: 'Barra, zíper, cintura e reparos.', icone: '🧵' },
      { titulo: 'Sob medida', texto: 'Peças feitas do seu jeito.', icone: '👗' },
      { titulo: 'Personalização', texto: 'Bordado e estampa com a sua cara.', icone: '🎨' },
      { titulo: 'Uniformes', texto: 'Uniforme para a sua equipe.', icone: '👕' }
    ]
  };

  function esc(v) {
    return String(v == null ? '' : v).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }
  function dataBr(v) {
    if (!v) return '—';
    var p = String(v).slice(0, 10).split('-');
    var hora = String(v).slice(11, 16);
    return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] + (hora ? ' ' + hora : '') : String(v);
  }
  function feedback(msg, tipo) {
    // Erro não deixa "Carregando…" para sempre (1.0.1).
    if (msg && tipo === 'err') {
      document.querySelectorAll('*').forEach(function (el) {
        if (!el.children.length && /^Carregando/.test(el.textContent.trim())) el.textContent = msg;
      });
    }
    var el = document.getElementById('pm-st-feedback');
    if (!el) return;
    el.hidden = !msg;
    el.className = 'pm-st-alert pm-st-alert-' + (tipo || 'ok');
    el.textContent = msg || '';
    if (msg) el.scrollIntoView({ block: 'nearest' });
  }
  function parseSeguro(t) { try { return JSON.parse(t); } catch (e) { return null; } }
  function renovarCsrf(j) { if (j && j.csrf_hash) csrfHash = j.csrf_hash; }
  function pedirEstado() {
    return fetch(app.dataset.urlEstado, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.text(); })
      .then(function (t) { renovarCsrf(parseSeguro(t)); })
      .catch(function () { /* mantém o token atual */ });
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
          if (metodo === 'POST' && !repetiu) {
            return pedirEstado().then(function () { return requisicao(url, metodo, payload, true); });
          }
          throw new Error('O servidor não respondeu como esperado. Recarregue a página e tente de novo.');
        }
        if (!json.ok) throw new Error(json.error || 'Não deu certo. Tente de novo.');
        return json.data || {};
      });
    });
  }
  function chamar(url, metodo, payload) {
    var p = fila.then(function () { return requisicao(url, metodo, payload, false); });
    fila = p.catch(function () { });
    return p;
  }

  /* -------- Normalização tolerante do contrato do Painel -------- */
  function lista(v) { return Array.isArray(v) ? v : []; }
  function texto() {
    for (var i = 0; i < arguments.length; i++) {
      if (arguments[i] != null && String(arguments[i]).trim() !== '') return String(arguments[i]);
    }
    return '';
  }
  var SECOES_LAYOUT = [
    ['hero', 'Chamada principal'], ['carrossel', 'Carrossel de fotos'],
    ['servicos', 'Serviços'], ['destaques', 'Destaques'],
    ['itens', 'Produtos e serviços'], ['galeria', 'Galeria de fotos'],
    ['campanhas', 'Promoções'], ['depoimentos', 'Depoimentos'],
    ['sobre', 'Sobre'], ['faq', 'Perguntas frequentes'], ['orcamento', 'Orçamento'],
    ['mapa', 'Mapa'], ['contato', 'Contato']
  ];
  function layoutNormalizar(bruto) {
    var nomes = {};
    SECOES_LAYOUT.forEach(function (x) { nomes[x[0]] = x[1]; });
    lista(estado.secoes_layout).forEach(function (x) {
      if (x && x.id) nomes[x.id] = texto(x.nome, x.id);
    });
    var out = [], vistos = {};
    lista(bruto).forEach(function (item) {
      if (!item || !nomes[item.id] || vistos[item.id]) return;
      vistos[item.id] = true;
      out.push({ id: item.id, nome: nomes[item.id],
        ativo: item.ativo != null ? !!item.ativo : true,
        titulo: texto(item.titulo), subtitulo: texto(item.subtitulo),
        fundo: texto(item.fundo, 'padrao'), cor_fundo: texto(item.cor_fundo) });
    });
    SECOES_LAYOUT.forEach(function (x) {
      if (!vistos[x[0]]) out.push({ id: x[0], nome: x[1], ativo: true,
        titulo: '', subtitulo: '', fundo: 'padrao', cor_fundo: '' });
    });
    return out;
  }
  function biblioteca() {
    return lista(estado.midia_biblioteca).map(function (m) {
      return { id: m.id, url: texto(m.url), nome: texto(m.nome, m.arquivo) };
    }).filter(function (m) { return m.url; });
  }
  /* Imagem padrão gerada do tipo de empresa (vem do Painel no
   * estado). Campo de foto vazio = usa a padrão; foto própria
   * sempre vence; trocar o tipo troca a padrão sozinho. */
  function imagemPadrao(tipo) {
    var mapa = estado.imagens_padrao || {};
    var id = tipo || cfg.tipo_empresa;
    if (mapa[id]) return mapa[id];
    var doTipo = lista(estado.tipos).filter(function (t) {
      return t && t.id === id;
    })[0];
    return doTipo ? texto(doTipo.imagem_padrao) : '';
  }
  function seloPadrao() {
    return '<span class="pm-st-padrao-selo">Imagem padrão do tema</span>';
  }
  function configAtual() {
    var c = estado.config || {};
    var base = estado.empresa_base || {};
    var tema = TEMAS.filter(function (t) { return t.id === c.tema; })[0] || TEMAS[0];
    return {
      tipo_empresa: texto(c.tipo_empresa, 'assistencia_celulares'),
      nome: texto(c.nome_empresa, c.nome, base.nome),
      slogan: texto(c.slogan),
      logo_url: texto(c.logo_url, base.logo_url, base.logo),
      telefone: texto(c.telefone, base.telefone),
      whatsapp: texto(c.whatsapp, base.whatsapp, base.telefone),
      email: texto(c.email, base.email),
      endereco: texto(c.endereco, base.endereco),
      cidade: texto(c.cidade, base.cidade),
      horario: texto(c.horario, base.horario),
      tema: tema.id,
      cor_primaria: texto(c.cor_primaria, tema.primaria),
      cor_destaque: texto(c.cor_destaque, tema.destaque),
      hero_titulo: texto(c.hero_titulo),
      hero_texto: texto(c.hero_texto),
      hero_imagem_url: texto(c.hero_imagem_url),
      hero_preco_texto: texto(c.hero_preco_texto),
      servicos: lista(c.servicos).map(function (s) {
        return { titulo: texto(s.titulo), texto: texto(s.texto), icone: texto(s.icone, '•') };
      }),
      destaques: lista(c.destaques).map(function (d) {
        return { titulo: texto(d.titulo), texto: texto(d.texto), preco: texto(d.preco), imagem_url: texto(d.imagem_url, d.imagem) };
      }),
      carrossel: lista(c.carrossel).map(function (d) {
        return { titulo: texto(d.titulo), texto: texto(d.texto), imagem_url: texto(d.imagem_url), link: texto(d.link), imagem_url: texto(d.imagem_url, d.imagem) };
      }),
      campanhas_ids: lista(c.campanhas_ids).map(String),
      dominio_publico: texto(c.dominio_publico, estado.dominio_publico),
      slug: texto(c.slug, estado.slug),
      mapa_query: texto(c.mapa_endereco, c.mapa_query),
      instagram: texto(c.instagram),
      facebook: texto(c.facebook),
      area_cliente_url: texto(c.area_cliente_url),
      itens_site: lista(c.itens_site).map(function (i, idx) {
        return {
          tipo: texto(i.tipo, 'produto'), ref_id: i.ref_id != null ? i.ref_id : (i.id != null ? i.id : null),
          titulo: texto(i.titulo, i.nome), descricao: texto(i.descricao, i.texto),
          imagem: texto(i.imagem, i.imagem_url),
          preco_centavos: i.preco_centavos != null ? Number(i.preco_centavos) || 0
            : Math.round((Number(i.preco) || 0) * 100),
          mostrar_preco: i.mostrar_preco != null ? !!i.mostrar_preco : true,
          ordem: i.ordem != null ? Number(i.ordem) : idx,
          ativo: i.ativo != null ? !!i.ativo : true
        };
      }).sort(function (a, b) { return a.ordem - b.ordem; }),
      galeria: lista(c.galeria).map(function (g, idx) {
        return { imagem: texto(g.imagem, g.imagem_url), legenda: texto(g.legenda, g.titulo),
          ordem: g.ordem != null ? Number(g.ordem) : idx,
          ativo: g.ativo != null ? !!g.ativo : true, destaque: !!g.destaque };
      }).filter(function (g) { return g.imagem; })
        .sort(function (a, b) { return a.ordem - b.ordem; }),
      depoimentos: lista(c.depoimentos).map(function (d) {
        return { nome: texto(d.nome), texto: texto(d.texto),
          nota: String(d.nota || 5), detalhe: texto(d.detalhe) };
      }),
      layout: layoutNormalizar(c.layout),
      sobre: texto(c.sobre),
      seo_titulo: texto(c.seo_titulo), seo_descricao: texto(c.seo_descricao),
      uf: texto(c.uf, base.uf),
      horario_inicio: texto(c.horario_inicio), horario_fim: texto(c.horario_fim),
      dias_funcionamento: lista(c.dias_funcionamento).length
        ? lista(c.dias_funcionamento).map(Number).filter(function (d) { return d >= 1 && d <= 7; })
        : [1, 2, 3, 4, 5, 6],
      formas_pagamento: lista(c.formas_pagamento).map(String),
      area_atendimento: texto(c.area_atendimento),
      garantia_texto: texto(c.garantia_texto),
      faq: lista(c.faq).map(function (f) {
        return { pergunta: texto(f.pergunta), resposta: texto(f.resposta) };
      }),
      privacidade_url: texto(c.privacidade_url),
      publicado: estado.publicado != null ? !!estado.publicado : !!c.publicado
    };
  }
  var cfg = configAtual();
  if (!cfg.servicos.length && !estado.configurado) {
    cfg.servicos = (SERVICOS_PADRAO[cfg.tipo_empresa] || []).slice();
  }
  function campanhas() {
    return lista(estado.campanhas_site).map(function (c) {
      return {
        id: String(c.id != null ? c.id : texto(c.titulo)),
        titulo: texto(c.titulo, c.nome),
        texto: texto(c.texto, c.descricao),
        imagem_url: texto(c.imagem_url, c.imagem)
      };
    });
  }
  /* Catálogo que vem da base p/ selecionar (produtos e serviços). */
  function catalogo() {
    function norm(item, tipoPadrao) {
      return {
        tipo: texto(item.tipo, tipoPadrao),
        ref_id: item.ref_id != null ? item.ref_id : item.id,
        titulo: texto(item.titulo, item.nome),
        descricao: texto(item.descricao, item.texto),
        imagem: texto(item.imagem, item.imagem_url),
        preco_centavos: item.preco_centavos != null ? Number(item.preco_centavos) || 0
          : Math.round((Number(String(item.preco || '0').replace(',', '.')) || 0) * 100),
        estoque: item.estoque != null ? Number(item.estoque) : null
      };
    }
    var baseCat = estado.catalogo_base || {};
    return lista(baseCat.produtos).map(function (i) { return norm(i, 'produto'); })
      .concat(lista(baseCat.servicos).map(function (i) { return norm(i, 'servico'); }))
      .concat(lista(estado.produtos).map(function (i) { return norm(i, 'produto'); }))
      .concat(lista(estado.servicos_base || estado.servicos_catalogo).map(function (i) { return norm(i, 'servico'); }))
      .filter(function (i) { return i.titulo; });
  }
  function orcamentos() {
    return lista(estado.orcamentos).map(function (o) {
      return {
        id: o.id,
        nome: texto(o.nome),
        contato: texto(o.contato, o.whatsapp, o.telefone, o.email),
        assunto: texto(o.assunto, o.servico, o.produto),
        mensagem: texto(o.mensagem),
        status: texto(o.status, 'novo'),
        cliente_id: o.cliente_id || null, os_id: o.os_id || null,
        pedido_id: o.pedido_id || null,
        criado_em: texto(o.criado_em, o.created_at, o.data)
      };
    });
  }

  /* -------- Coleta dos campos da tela para cfg -------- */
  function lerCampos(raiz) {
    raiz.querySelectorAll('[data-campo]').forEach(function (el) {
      var k = el.dataset.campo;
      cfg[k] = el.type === 'checkbox' ? el.checked : el.value.trim();
    });
    ['servicos', 'destaques', 'carrossel', 'depoimentos', 'faq'].forEach(function (grupo) {
      var itens = [];
      raiz.querySelectorAll('[data-grupo="' + grupo + '"]').forEach(function (bloco) {
        var item = {};
        bloco.querySelectorAll('[data-sub]').forEach(function (el) { item[el.dataset.sub] = el.value.trim(); });
        if (Object.keys(item).some(function (k) { return item[k]; })) itens.push(item);
      });
      if (raiz.querySelector('[data-grupo="' + grupo + '"]')) cfg[grupo] = itens;
    });
    var blocosItens = raiz.querySelectorAll('[data-item-site]');
    if (blocosItens.length || raiz.querySelector('[data-itens-site]')) {
      var itens = [];
      blocosItens.forEach(function (bloco, idx) {
        var base = cfg.itens_site[Number(bloco.dataset.itemSite)] || {};
        var item = Object.assign({}, base, { ordem: idx });
        bloco.querySelectorAll('[data-item-campo]').forEach(function (el) {
          var k = el.dataset.itemCampo;
          if (k === 'preco_reais') {
            item.preco_centavos = Math.round((Number(String(el.value).replace(/[^0-9,.-]/g, '').replace(',', '.')) || 0) * 100);
          } else if (el.type === 'checkbox') item[k] = el.checked;
          else item[k] = el.value.trim();
        });
        itens.push(item);
      });
      cfg.itens_site = itens;
    }
    var blocosGaleria = raiz.querySelectorAll('[data-galeria-item]');
    if (blocosGaleria.length || raiz.querySelector('[data-galeria]')) {
      var fotos = [];
      blocosGaleria.forEach(function (bloco, idx) {
        var foto = Object.assign({}, cfg.galeria[Number(bloco.dataset.galeriaItem)] || {},
          { ordem: idx });
        bloco.querySelectorAll('[data-galeria-campo]').forEach(function (el) {
          foto[el.dataset.galeriaCampo] = el.type === 'checkbox' ? el.checked : el.value.trim();
        });
        if (foto.imagem) fotos.push(foto);
      });
      cfg.galeria = fotos;
    }
    var blocosLayout = raiz.querySelectorAll('[data-layout-item]');
    if (blocosLayout.length) {
      var secoes = [];
      blocosLayout.forEach(function (bloco) {
        var sec = Object.assign({}, cfg.layout.filter(function (x) {
          return x.id === bloco.dataset.layoutItem;
        })[0] || { id: bloco.dataset.layoutItem });
        bloco.querySelectorAll('[data-layout-campo]').forEach(function (el) {
          sec[el.dataset.layoutCampo] = el.type === 'checkbox' ? el.checked : el.value.trim();
        });
        secoes.push(sec);
      });
      cfg.layout = layoutNormalizar(secoes);
    }
    var dias = raiz.querySelectorAll('[data-dia]');
    if (dias.length) {
      cfg.dias_funcionamento = [];
      dias.forEach(function (el) {
        if (el.checked) cfg.dias_funcionamento.push(Number(el.dataset.dia));
      });
    }
    var formas = raiz.querySelectorAll('[data-forma]');
    if (formas.length) {
      cfg.formas_pagamento = [];
      formas.forEach(function (el) {
        if (el.checked) cfg.formas_pagamento.push(el.dataset.forma);
      });
    }
    var checks = raiz.querySelectorAll('[data-campanha]');
    if (checks.length) {
      cfg.campanhas_ids = [];
      checks.forEach(function (el) { if (el.checked) cfg.campanhas_ids.push(el.dataset.campanha); });
    }
  }
  function salvar(acao, btn) {
    lerCampos(document.getElementById('pm-st-conteudo'));
    if (acao === true) acao = 'publicar';
    if (!acao) acao = 'rascunho';
    if (acao === 'publicar' && !cfg.nome) {
      feedback('Informe o nome da empresa para publicar.', 'err');
      return Promise.resolve(false);
    }
    if (btn) btn.disabled = true;
    var envio = Object.assign({}, cfg,
      { nome_empresa: cfg.nome, mapa_endereco: cfg.mapa_query });
    return chamar(app.dataset.urlConfigurar, 'POST',
      { config: envio, acao: acao })
      .then(function (data) {
        estado = Object.assign({}, estado, data || {});
        if (data && data.config) {
          estado.config = data.config;
          cfg = configAtual();
        }
        estado.configurado = true;
        feedback(acao === 'publicar' ? 'Site publicado. Já está no ar.'
          : acao === 'despublicar' ? 'Site tirado do ar. Nada foi apagado.'
          : acao === 'descartar_rascunho' ? 'Rascunho descartado. Vale o que está publicado.'
          : 'Rascunho salvo. O site no ar não mudou — publique quando estiver pronto.', 'ok');
        render();
        return true;
      })
      .catch(function (e) { feedback(e.message, 'err'); return false; })
      .then(function (ok) { if (btn) btn.disabled = false; return ok; });
  }

  /* -------- Peças de formulário -------- */
  function campo(label, chave, tipo, extra) {
    return '<div><label>' + esc(label) + '</label><input type="' + (tipo || 'text') +
      '" data-campo="' + chave + '" value="' + esc(cfg[chave]) + '" ' + (extra || '') + ' /></div>';
  }
  function campoTexto(label, chave) {
    return '<div><label>' + esc(label) + '</label><textarea data-campo="' + chave + '">' + esc(cfg[chave]) + '</textarea></div>';
  }
  function botoesFoto(alvo) {
    return '<div class="pm-st-foto-acoes">' +
      '<button type="button" class="pm-st-btn pm-st-btn-sm" data-importar-foto="' + esc(alvo) + '">Importar foto</button>' +
      '<button type="button" class="pm-st-btn pm-st-btn-sm" data-escolher-foto="' + esc(alvo) + '">Escolher da biblioteca</button>' +
      '<button type="button" class="pm-st-btn pm-st-btn-sm" data-foto-padrao="' + esc(alvo) + '">Usar imagem padrão do tema</button></div>';
  }
  function campoImagem(label, chave, previaPadrao) {
    var padrao = !cfg[chave] && previaPadrao ? imagemPadrao() : '';
    return '<div><label>' + esc(label) + '</label>' +
      (cfg[chave] ? '<img class="pm-st-previa-img" src="' + esc(cfg[chave]) + '" alt="" />'
        : padrao ? '<img class="pm-st-previa-img" src="' + esc(padrao) + '" alt="" />' + seloPadrao() : '') +
      botoesFoto('campo:' + chave) +
      '<input type="url" data-campo="' + chave + '" data-previa value="' + esc(cfg[chave]) + '" placeholder="…ou cole o link da imagem" /></div>';
  }
  function listaEditavel(grupo, titulo, ajuda, campos, rotuloNovo) {
    var html = '<section class="pm-st-card"><h3>' + esc(titulo) + '</h3><p class="pm-st-ajuda">' + esc(ajuda) + '</p>';
    cfg[grupo].forEach(function (item, i) {
      html += '<div class="pm-st-item" data-grupo="' + grupo + '"><div class="pm-st-item-topo"><strong>' +
        esc(item.titulo || ('Item ' + (i + 1))) + '</strong>' +
        '<button type="button" class="pm-st-btn pm-st-btn-sm" data-remover="' + grupo + ':' + i + '">Remover</button></div>' +
        '<div class="pm-st-grid">' + campos.map(function (c) {
          var foto = c[1] === 'imagem_url' || c[1] === 'imagem';
          var padraoItem = foto && !item[c[1]] && grupo === 'destaques'
            ? imagemPadrao() : '';
          return '<div><label>' + esc(c[0]) + '</label>' +
            (foto && item[c[1]] ? '<img class="pm-st-previa-img" src="' + esc(item[c[1]]) + '" alt="" />'
              : padraoItem ? '<img class="pm-st-previa-img" src="' + esc(padraoItem) + '" alt="" />' + seloPadrao() : '') +
            '<input type="' + (c[2] || 'text') +
            '" data-sub="' + c[1] + '" value="' + esc(item[c[1]] || '') + '" />' +
            (foto ? botoesFoto('lista:' + grupo + ':' + i + ':' + c[1]) : '') + '</div>';
        }).join('') + '</div></div>';
    });
    html += '<button type="button" class="pm-st-btn" data-adicionar="' + grupo + '">+ ' + esc(rotuloNovo) + '</button></section>';
    return html;
  }
  function previa() {
    var corTexto = cfg.tema === 'claro' ? '#18181b' : '#fff';
    return '<section class="pm-st-card"><h3>Prévia</h3><p class="pm-st-ajuda">Um resumo de como o cliente vê. Salve para valer no site.</p>' +
      '<div class="pm-st-previa">' +
      '<div class="pm-st-previa-topo" data-cor="primaria" data-cor-texto="' + corTexto + '">' +
      (cfg.logo_url ? '<img src="' + esc(cfg.logo_url) + '" alt="" />' : '') +
      '<strong>' + esc(cfg.nome || 'Sua empresa') + '</strong>' +
      '<span>' + esc(cfg.slogan) + '</span>' +
      (cfg.area_cliente_url ? '<span class="pm-st-previa-area" data-cor="destaque">Área do cliente</span>' : '') +
      '</div>' +
      '<div class="pm-st-previa-hero" data-cor="primaria" data-cor-texto="' + corTexto + '">' +
      '<div><h4>' + esc(cfg.hero_titulo || cfg.nome || 'Bem-vindo') + '</h4>' +
      '<p>' + esc(cfg.hero_texto || cfg.slogan) + '</p>' +
      (cfg.hero_preco_texto ? '<span class="pm-st-previa-preco" data-cor="destaque">' + esc(cfg.hero_preco_texto) + '</span>' : '') +
      '</div>' +
      ((cfg.hero_imagem_url || imagemPadrao())
        ? '<img class="pm-st-previa-hero-img" src="' + esc(cfg.hero_imagem_url || imagemPadrao()) + '" alt="" />' : '') +
      '</div>' + faixaCampanhas() + '</div></section>';
  }
  /* Campanha só aparece se houver campanha ativa p/ o site. */
  function faixaCampanhas() {
    var ativas = campanhas().filter(function (c) { return cfg.campanhas_ids.indexOf(c.id) >= 0; });
    if (!ativas.length) return '';
    return '<div class="pm-st-previa-campanhas"><strong>Campanhas</strong> ' +
      ativas.map(function (c) { return esc(c.titulo || 'Campanha'); }).join(' · ') + '</div>';
  }
  function pintarPrevia(raiz) {
    raiz.querySelectorAll('[data-cor]').forEach(function (el) {
      el.style.background = el.dataset.cor === 'destaque' ? cfg.cor_destaque : cfg.cor_primaria;
      el.style.color = el.dataset.corTexto || (el.dataset.cor === 'destaque' ? '#18181b' : '#fff');
    });
  }

  /* -------- Assistente da primeira vez -------- */
  function telaAssistente() {
    var nomes = ['Tipo de empresa', 'Nome e contato', 'Tema e cor', 'Serviços e destaques'];
    var html = '<div class="pm-st-passos">' + nomes.map(function (n, i) {
      return '<button type="button" class="pm-st-passo' + (passo === i + 1 ? ' active' : '') +
        '" data-ir-passo="' + (i + 1) + '">' + (i + 1) + '. ' + esc(n) + '</button>';
    }).join('') + '</div>';

    if (passo === 1) {
      html += '<section class="pm-st-card"><h3>Que tipo de empresa é a sua?</h3>' +
        '<p class="pm-st-ajuda">Isso já deixa serviços, textos e a foto padrão do site no jeito. Dá para mudar depois.</p>' +
        '<div class="pm-st-tipos">' + tiposEmpresa().map(function (t) {
          var foto = imagemPadrao(t.id);
          return '<button type="button" class="pm-st-tipo' + (cfg.tipo_empresa === t.id ? ' active' : '') +
            '" data-tipo="' + t.id + '">' +
            (foto ? '<img class="pm-st-tipo-img" src="' + esc(foto) + '" alt="" />' : '') +
            '<b>' + esc(t.nome) + '</b><span>' + esc(t.texto) + '</span></button>';
        }).join('') + '</div></section>';
    } else if (passo === 2) {
      html += '<section class="pm-st-card"><h3>Nome e contato</h3>' +
        '<p class="pm-st-ajuda">Já veio preenchido com os dados da empresa. Confira e ajuste.</p>' +
        '<div class="pm-st-grid">' +
        campo('Nome da empresa', 'nome') + campo('Frase curta (slogan)', 'slogan') +
        campoImagem('Logo', 'logo_url') +
        campo('WhatsApp', 'whatsapp', 'tel') + campo('Telefone', 'telefone', 'tel') +
        campo('E-mail', 'email', 'email') + campo('Endereço', 'endereco') +
        campo('Cidade', 'cidade') + campo('Horário de funcionamento', 'horario') +
        '</div></section>';
    } else if (passo === 3) {
      html += '<section class="pm-st-card"><h3>Tema e cor</h3>' +
        '<p class="pm-st-ajuda">Escolha um tema ou ajuste as cores do seu jeito.</p>' +
        '<div class="pm-st-temas">' + TEMAS.map(function (t) {
          return '<button type="button" class="pm-st-tema' + (cfg.tema === t.id ? ' active' : '') +
            '" data-tema="' + t.id + '"><span class="pm-st-amostra"><i data-amostra="' + t.primaria +
            '"></i><i data-amostra="' + t.destaque + '"></i></span>' + esc(t.nome) + '</button>';
        }).join('') + '</div><div class="pm-st-grid" style="margin-top:12px">' +
        campo('Cor principal', 'cor_primaria', 'color') + campo('Cor de destaque', 'cor_destaque', 'color') +
        '</div></section>' + previa();
    } else {
      html += '<section class="pm-st-card"><h3>Chamada principal</h3>' +
        '<p class="pm-st-ajuda">É o que aparece primeiro no site.</p><div class="pm-st-grid">' +
        campo('Título', 'hero_titulo') + campo('Preço ou chamada (ex.: a partir de R$ 149)', 'hero_preco_texto') +
        campoImagem('Foto em destaque', 'hero_imagem_url', true) + campoTexto('Texto curto', 'hero_texto') +
        '</div></section>' +
        listaEditavel('servicos', 'Serviços', 'O que você faz, com ícone e texto curto.',
          [['Ícone (emoji)', 'icone'], ['Título', 'titulo'], ['Texto curto', 'texto']], 'Novo serviço') +
        listaEditavel('destaques', 'Destaques', 'Produto ou oferta com preço, se quiser.',
          [['Título', 'titulo'], ['Preço (ex.: R$ 899)', 'preco'], ['Texto curto', 'texto'], ['Foto (link)', 'imagem_url', 'url']], 'Novo destaque') +
        '<section class="pm-st-card"><h3>Fotos do site</h3>' +
        '<p class="pm-st-ajuda">Importe fotos da loja e do seu trabalho: a primeira vira a capa. ' +
        'Depois você organiza na aba Galeria e fotos.</p>' +
        (cfg.galeria.length ? '<div class="pm-st-galeria-grade">' + cfg.galeria.map(function (g) {
          return '<div class="pm-st-foto"><img src="' + esc(g.imagem) + '" alt="" /></div>';
        }).join('') + '</div>' : '') +
        botoesFoto('galeria') + '</section>' +
        previa();
    }

    html += '<div class="pm-st-actions">' +
      (passo > 1 ? '<button type="button" class="pm-st-btn" data-passo="-1">Voltar</button>' : '') +
      '<button type="button" class="pm-st-btn" data-acao-salvar="rascunho">Salvar rascunho</button>' +
      (passo < 4
        ? '<button type="button" class="pm-st-btn pm-st-btn-primary" data-passo="1" data-pm-tour="st-proximo">Próximo</button>'
        : '<button type="button" class="pm-st-btn pm-st-btn-primary" id="pm-st-publicar" data-pm-tour="st-publicar">Salvar e publicar</button>') +
      '</div>';
    return html;
  }

  /* -------- Abas depois de configurado -------- */
  function abaSite() {
    return previa() +
      '<section class="pm-st-card"><h3>Tipo de empresa</h3>' +
      '<p class="pm-st-ajuda">A foto padrão do site acompanha o tipo. Suas fotos próprias e serviços ficam como estão.</p>' +
      '<select data-campo="tipo_empresa">' + tiposEmpresa().map(function (t) {
        return '<option value="' + esc(t.id) + '"' +
          (cfg.tipo_empresa === t.id ? ' selected' : '') + '>' + esc(t.nome) + '</option>';
      }).join('') + '</select></section>' +
      '<section class="pm-st-card"><h3>Empresa e contato</h3><div class="pm-st-grid">' +
      campo('Nome da empresa', 'nome') + campo('Frase curta (slogan)', 'slogan') +
      campoImagem('Logo', 'logo_url') +
      campo('WhatsApp', 'whatsapp', 'tel') + campo('Telefone', 'telefone', 'tel') +
      campo('E-mail', 'email', 'email') + campo('Endereço', 'endereco') +
      campo('Cidade', 'cidade') + campo('UF', 'uf') +
      campo('Horário de funcionamento (texto)', 'horario') +
      campo('Instagram (link ou @)', 'instagram') + campo('Facebook (link)', 'facebook') +
      campo('Área do cliente (link p/ acompanhar os dados dele)', 'area_cliente_url', 'url') +
      campo('Mapa: endereço ou link do mapa', 'mapa_query') +
      '</div></section>' +
      '<section class="pm-st-card"><h3>Chamada principal</h3><div class="pm-st-grid">' +
      campo('Título', 'hero_titulo') + campo('Preço ou chamada', 'hero_preco_texto') +
      campoImagem('Foto em destaque', 'hero_imagem_url', true) + campoTexto('Texto curto', 'hero_texto') +
      '</div></section>' +
      '<section class="pm-st-card"><h3>Tema e cor</h3><div class="pm-st-temas">' + TEMAS.map(function (t) {
        return '<button type="button" class="pm-st-tema' + (cfg.tema === t.id ? ' active' : '') +
          '" data-tema="' + t.id + '"><span class="pm-st-amostra"><i data-amostra="' + t.primaria +
          '"></i><i data-amostra="' + t.destaque + '"></i></span>' + esc(t.nome) + '</button>';
      }).join('') + '</div><div class="pm-st-grid" style="margin-top:12px">' +
      campo('Cor principal', 'cor_primaria', 'color') + campo('Cor de destaque', 'cor_destaque', 'color') +
      '</div></section>' +
      listaEditavel('servicos', 'Serviços', 'O que você faz, com ícone e texto curto.',
        [['Ícone (emoji)', 'icone'], ['Título', 'titulo'], ['Texto curto', 'texto']], 'Novo serviço') +
      listaEditavel('destaques', 'Destaques', 'Produto ou oferta com preço, se quiser.',
        [['Título', 'titulo'], ['Preço (ex.: R$ 899)', 'preco'], ['Texto curto', 'texto'], ['Foto (link)', 'imagem_url', 'url']], 'Novo destaque') +
      '<section class="pm-st-card"><h3>Funcionamento, pagamento e atendimento</h3>' +
      '<p class="pm-st-ajuda">Com abre/fecha preenchidos, o site mostra "Aberto agora" sozinho.</p>' +
      '<div class="pm-st-grid">' +
      campo('Abre às', 'horario_inicio', 'time') + campo('Fecha às', 'horario_fim', 'time') +
      campo('Área de atendimento (bairros/cidades)', 'area_atendimento') +
      '</div><div class="pm-st-checks-linha">' +
      [[1, 'Seg'], [2, 'Ter'], [3, 'Qua'], [4, 'Qui'], [5, 'Sex'], [6, 'Sáb'], [7, 'Dom']]
        .map(function (d) {
          return '<label class="pm-st-check"><input type="checkbox" data-dia="' + d[0] + '"' +
            (cfg.dias_funcionamento.indexOf(d[0]) >= 0 ? ' checked' : '') + ' /> ' + d[1] + '</label>';
        }).join('') + '</div><div class="pm-st-checks-linha">' +
      ['Pix', 'Cartão de crédito', 'Cartão de débito', 'Dinheiro', 'Boleto', 'Crediário', 'Transferência']
        .map(function (f) {
          return '<label class="pm-st-check"><input type="checkbox" data-forma="' + esc(f) + '"' +
            (cfg.formas_pagamento.indexOf(f) >= 0 ? ' checked' : '') + ' /> ' + esc(f) + '</label>';
        }).join('') + '</div>' +
      campoTexto('Garantia / política (texto curto)', 'garantia_texto') + '</section>' +
      listaEditavel('faq', 'Perguntas frequentes', 'As dúvidas que mais chegam. Sem pergunta, a área some do site.',
        [['Pergunta', 'pergunta'], ['Resposta', 'resposta']], 'Nova pergunta') +
      '<section class="pm-st-card"><h3>Sobre e busca no Google</h3><div class="pm-st-grid">' +
      campoTexto('Sobre a empresa', 'sobre') +
      campo('Título no Google/compartilhar', 'seo_titulo') +
      campoTexto('Descrição no Google/compartilhar', 'seo_descricao') +
      campo('Política de privacidade (link, se tiver)', 'privacidade_url', 'url') +
      '</div></section>' +
      '<section class="pm-st-card"><h3>Endereço do site</h3>' +
      '<p class="pm-st-ajuda">Domínio próprio (ex.: www.sualoja.com.br) ou deixe vazio para usar o endereço do Painel. ' +
      'Com domínio próprio, aponte o DNS dele para este servidor — o https (certificado) é do servidor/domínio.</p>' +
      '<div class="pm-st-grid">' + campo('Domínio público', 'dominio_publico') +
      campo('Nome curto no endereço (slug)', 'slug') + '</div>' +
      '<p class="pm-st-ajuda">' + (estado.publicado
        ? 'Site no ar. Salvar rascunho não muda o site publicado; Publicar aplica as alterações.'
        : 'Site fora do ar. Publique para o cliente ver.') +
      (estado.tem_rascunho ? ' Há um rascunho salvo ainda não publicado.' : '') + '</p>' +
      '<div class="pm-st-foto-acoes">' +
      ((estado.usuario && estado.usuario.pode_publicar)
        ? '<button type="button" class="pm-st-btn pm-st-btn-sm" data-dominio-conferir="1">Conferir DNS/SSL</button>' +
          '<button type="button" class="pm-st-btn pm-st-btn-sm" data-chave-gerar="1">Gerar nova chave pública</button>' +
          '<button type="button" class="pm-st-btn pm-st-btn-sm" data-pacote="1">Pacote p/ outro domínio</button>' : '') +
      (estado.publicado
        ? '<button type="button" class="pm-st-btn pm-st-btn-sm" data-acao-salvar="despublicar">Tirar do ar</button>' : '') +
      (estado.tem_rascunho
        ? '<button type="button" class="pm-st-btn pm-st-btn-sm" data-acao-salvar="descartar_rascunho">Descartar rascunho</button>' : '') +
      '</div></section>' +
      '<section class="pm-st-card"><h3>Cópia das configurações</h3>' +
      '<p class="pm-st-ajuda">Baixe uma cópia p/ guardar ou levar p/ outra empresa. Importar só preenche a tela — nada publica sozinho.</p>' +
      '<div class="pm-st-foto-acoes">' +
      '<button type="button" class="pm-st-btn pm-st-btn-sm" data-exportar-config="1">Exportar configurações</button>' +
      '<button type="button" class="pm-st-btn pm-st-btn-sm" data-importar-config="1">Importar configurações</button>' +
      '</div></section>' +
      '<div class="pm-st-actions"><button type="button" class="pm-st-btn " data-acao-salvar="rascunho" data-pm-tour="st-salvar">Salvar rascunho</button><button type="button" class="pm-st-btn pm-st-btn-primary" data-acao-salvar="publicar">Publicar</button></div>';
  }

  function abaItens() {
    var cat = catalogo();
    function jaSelecionado(c) {
      return cfg.itens_site.some(function (i) {
        return String(i.ref_id) === String(c.ref_id) && i.tipo === c.tipo;
      });
    }
    function reais(centavos) {
      return (Number(centavos || 0) / 100).toLocaleString('pt-BR',
        { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    var html = '<section class="pm-st-card" data-itens-site><h3>Produtos e serviços no site</h3>' +
      '<p class="pm-st-ajuda">Só aparece no site o que estiver aqui, ativo e na ordem abaixo.</p>';
    if (!cfg.itens_site.length) {
      html += '<div class="pm-st-vazio">Nada selecionado ainda. Escolha na lista abaixo.</div>';
    }
    html += cfg.itens_site.map(function (item, i) {
      return '<div class="pm-st-item" data-item-site="' + i + '">' +
        '<div class="pm-st-item-topo"><strong>' + esc(item.titulo || 'Item') + '</strong>' +
        '<span class="pm-st-badge">' + (item.tipo === 'servico' ? 'Serviço' : 'Produto') + '</span>' +
        '<button type="button" class="pm-st-btn pm-st-btn-sm" data-item-mover="' + i + ':-1"' + (i === 0 ? ' disabled' : '') + '>↑</button>' +
        '<button type="button" class="pm-st-btn pm-st-btn-sm" data-item-mover="' + i + ':1"' + (i === cfg.itens_site.length - 1 ? ' disabled' : '') + '>↓</button>' +
        '<button type="button" class="pm-st-btn pm-st-btn-sm" data-item-remover="' + i + '">Remover</button></div>' +
        '<div class="pm-st-grid">' +
        '<div><label>Título no site</label><input type="text" data-item-campo="titulo" value="' + esc(item.titulo) + '" /></div>' +
        '<div><label>Preço (R$)</label><input type="text" inputmode="decimal" data-item-campo="preco_reais" value="' + esc(reais(item.preco_centavos)) + '" /></div>' +
        '<div><label>Foto (link da imagem)</label><input type="url" data-item-campo="imagem" data-previa value="' + esc(item.imagem) + '" placeholder="https://…" />' +
        (item.imagem ? '<img class="pm-st-previa-img" src="' + esc(item.imagem) + '" alt="" />' : '') +
        botoesFoto('item:' + i) + '</div>' +
        '<div><label>Descrição</label><textarea data-item-campo="descricao">' + esc(item.descricao) + '</textarea></div>' +
        '</div>' +
        '<label class="pm-st-check"><input type="checkbox" data-item-campo="mostrar_preco"' + (item.mostrar_preco ? ' checked' : '') + ' /> Mostrar o preço no site</label>' +
        '<label class="pm-st-check"><input type="checkbox" data-item-campo="ativo"' + (item.ativo ? ' checked' : '') + ' /> Ativo (aparece no site)</label>' +
        '</div>';
    }).join('');
    html += '<div class="pm-st-actions"><button type="button" class="pm-st-btn " data-acao-salvar="rascunho">Salvar rascunho</button><button type="button" class="pm-st-btn pm-st-btn-primary" data-acao-salvar="publicar">Publicar</button></div></section>';

    html += '<section class="pm-st-card"><h3>Escolher da base</h3>' +
      '<p class="pm-st-ajuda">Busque e marque o que vai para o site. Dá para ajustar foto, descrição e preço depois de selecionar.</p>' +
      '<div><label>Buscar produto ou serviço</label>' +
      '<input type="text" id="pm-st-busca-itens" placeholder="Digite para buscar…" /></div>';
    if (!cat.length) {
      html += '<div class="pm-st-vazio">Nenhum produto/serviço veio da base ainda.</div>';
    } else {
      html += '<div id="pm-st-catalogo" style="margin-top:10px">' + cat.map(function (c, i) {
        var sel = jaSelecionado(c);
        return '<div class="pm-st-item pm-st-catalogo-item" data-busca="' + esc((c.titulo + ' ' + c.descricao).toLowerCase()) + '">' +
          '<div class="pm-st-item-topo"><strong>' + esc(c.titulo) + '</strong>' +
          '<span class="pm-st-badge">' + (c.tipo === 'servico' ? 'Serviço' : 'Produto') + '</span>' +
          (c.preco_centavos ? '<span class="pm-st-badge">R$ ' + esc(reais(c.preco_centavos)) + '</span>' : '') +
          (c.estoque != null && c.estoque <= 0 ? '<span class="pm-st-badge">Sem estoque</span>' : '') +
          '<button type="button" class="pm-st-btn pm-st-btn-sm' + (sel ? '' : ' pm-st-btn-primary') +
          '" data-item-selecionar="' + i + '"' + (sel ? ' disabled' : '') + '>' +
          (sel ? 'Já está no site' : 'Mostrar no site') + '</button></div>' +
          (c.descricao ? '<p class="pm-st-orc-meta">' + esc(c.descricao) + '</p>' : '') + '</div>';
      }).join('') + '</div>';
    }
    return html + '</section>';
  }
  function abaCarrossel() {
    var listaCamp = campanhas();
    var html = listaEditavel('carrossel', 'Carrossel', 'Fotos e chamadas que passam no topo do site.',
      [['Título', 'titulo'], ['Texto curto', 'texto'], ['Foto (link)', 'imagem_url', 'url'], ['Link ao clicar', 'link', 'url']],
      'Nova foto do carrossel');
    html += '<section class="pm-st-card"><h3>Campanhas da TV</h3>' +
      '<p class="pm-st-ajuda">Marque as campanhas que também aparecem no site.</p>';
    if (!listaCamp.length) {
      html += '<div class="pm-st-vazio">Nenhuma campanha da TV por aqui ainda.</div>';
    } else {
      html += listaCamp.map(function (c) {
        var marcado = cfg.campanhas_ids.indexOf(c.id) >= 0;
        return '<label class="pm-st-check"><input type="checkbox" data-campanha="' + esc(c.id) + '"' +
          (marcado ? ' checked' : '') + ' /> ' + esc(c.titulo || 'Campanha') +
          (c.texto ? ' — ' + esc(c.texto) : '') + '</label>';
      }).join('');
    }
    html += '</section><div class="pm-st-actions"><button type="button" class="pm-st-btn " data-acao-salvar="rascunho">Salvar rascunho</button><button type="button" class="pm-st-btn pm-st-btn-primary" data-acao-salvar="publicar">Publicar</button></div>';
    return html;
  }

  /* -------- Galeria, biblioteca e importação de fotos -------- */
  var alvoFoto = '';
  function aplicarFoto(url, nome) {
    if (!url) return;
    var partes = alvoFoto.split(':');
    if (partes[0] === 'campo') {
      cfg[partes[1]] = url;
    } else if (partes[0] === 'lista') {
      var item = cfg[partes[1]][Number(partes[2])];
      if (item) item[partes[3]] = url;
    } else if (partes[0] === 'item') {
      var it = cfg.itens_site[Number(partes[1])];
      if (it) it.imagem = url;
    } else if (partes[0] === 'galeria') {
      cfg.galeria.push({ imagem: url, legenda: '', ordem: cfg.galeria.length,
        ativo: true, destaque: cfg.galeria.length === 0 });
    } else if (partes[0] === 'carrossel') {
      cfg.carrossel.push({ titulo: nome || '', texto: '', imagem_url: url, link: '' });
    }
  }
  function importarArquivos(arquivos, alvo) {
    var listaArquivos = Array.prototype.slice.call(arquivos || [])
      .filter(function (f) { return /^image\//.test(f.type); });
    if (!listaArquivos.length) {
      feedback('Escolha imagem JPG, PNG, GIF ou WEBP.', 'err');
      return;
    }
    alvoFoto = alvo;
    feedback('Importando ' + listaArquivos.length + ' foto(s)…', 'warn');
    var cadeia = Promise.resolve();
    var importadas = 0;
    listaArquivos.forEach(function (arquivo) {
      cadeia = cadeia.then(function () {
        return new Promise(function (resolve, reject) {
          var leitor = new FileReader();
          leitor.onload = function () { resolve(String(leitor.result || '')); };
          leitor.onerror = reject;
          leitor.readAsDataURL(arquivo);
        }).then(function (dataUrl) {
          return chamar(app.dataset.urlMidiaUpload, 'POST',
            { nome: arquivo.name, conteudo_base64: dataUrl });
        }).then(function (data) {
          var midia = (data && data.midia) || {};
          if (midia.url) {
            estado.midia_biblioteca = [midia].concat(lista(estado.midia_biblioteca)
              .filter(function (m) { return m.url !== midia.url; }));
            aplicarFoto(midia.url, arquivo.name.replace(/\.[^.]+$/, ''));
            importadas++;
          }
        });
      });
    });
    cadeia.then(function () {
      feedback(importadas + ' foto(s) importada(s). Salve para valer no site.', 'ok');
      render();
    }).catch(function (e) { feedback(e.message, 'err'); render(); });
  }
  function escolherDaBiblioteca(alvo) {
    alvoFoto = alvo;
    aba = 'galeria';
    render();
    feedback('Toque numa foto da biblioteca e depois em "Usar aqui".', 'warn');
    var el = document.getElementById('pm-st-biblioteca');
    if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
  function abaGaleria() {
    var bib = biblioteca();
    var html = '<section class="pm-st-card" data-galeria><h3>Galeria de fotos</h3>' +
      '<p class="pm-st-ajuda">As fotos que aparecem no site. A capa é a foto principal da chamada.</p>' +
      '<div class="pm-st-drop" id="pm-st-drop" tabindex="0">' +
      '<b>Arraste as fotos para cá</b><span>ou toque para escolher da galeria do aparelho/PC. Pode várias de uma vez.</span>' +
      '<input type="file" id="pm-st-arquivos" accept="image/jpeg,image/png,image/gif,image/webp" multiple hidden /></div>';
    if (!cfg.galeria.length) {
      var padraoGal = imagemPadrao();
      html += '<div class="pm-st-vazio">Nenhuma foto sua na galeria ainda — o site mostra a galeria padrão do tema. Importe a primeira aqui em cima para trocar.</div>' +
        (padraoGal ? '<div class="pm-st-galeria-grade">' +
          ['15% 50%', '50% 50%', '85% 50%'].map(function (foco) {
            return '<div class="pm-st-foto"><img src="' + esc(padraoGal) +
              '" alt="" data-foco="' + foco + '" />' + seloPadrao() + '</div>';
          }).join('') + '</div>' : '');
    } else {
      html += '<div class="pm-st-foto-acoes"><button type="button" class="pm-st-btn pm-st-btn-sm" data-foto-padrao="galeria">Usar imagens padrão do tema</button></div>';
    }
    html += '<div class="pm-st-galeria-grade">' + cfg.galeria.map(function (foto, i) {
      return '<div class="pm-st-foto" data-galeria-item="' + i + '">' +
        '<img src="' + esc(foto.imagem) + '" alt="" />' +
        (foto.destaque ? '<span class="pm-st-capa-selo">CAPA</span>' : '') +
        '<label>Legenda</label><input type="text" data-galeria-campo="legenda" value="' +
        esc(foto.legenda) + '" placeholder="Ex.: Troca de tela feita hoje" />' +
        '<label class="pm-st-check"><input type="checkbox" data-galeria-campo="ativo"' +
        (foto.ativo ? ' checked' : '') + ' /> Aparece no site</label>' +
        '<div class="pm-st-foto-acoes">' +
        '<button type="button" class="pm-st-btn pm-st-btn-sm" data-galeria-mover="' + i + ':-1"' + (i === 0 ? ' disabled' : '') + '>←</button>' +
        '<button type="button" class="pm-st-btn pm-st-btn-sm" data-galeria-mover="' + i + ':1"' + (i === cfg.galeria.length - 1 ? ' disabled' : '') + '>→</button>' +
        '<button type="button" class="pm-st-btn pm-st-btn-sm" data-galeria-capa="' + i + '">Usar como capa</button>' +
        '<button type="button" class="pm-st-btn pm-st-btn-sm" data-galeria-remover="' + i + '">Tirar</button>' +
        '</div></div>';
    }).join('') + '</div>' +
      '<div class="pm-st-actions"><button type="button" class="pm-st-btn " data-acao-salvar="rascunho">Salvar rascunho</button><button type="button" class="pm-st-btn pm-st-btn-primary" data-acao-salvar="publicar">Publicar</button></div></section>';

    html += '<section class="pm-st-card" id="pm-st-biblioteca"><h3>Biblioteca de imagens</h3>' +
      '<p class="pm-st-ajuda">Tudo que você já importou, p/ reaproveitar na chamada, no carrossel, nos produtos e na galeria.</p>';
    if (!bib.length) {
      html += '<div class="pm-st-vazio">Biblioteca vazia. Importe uma foto aqui em cima.</div>';
    } else {
      html += '<div class="pm-st-galeria-grade">' + bib.map(function (m) {
        return '<div class="pm-st-foto"><img src="' + esc(m.url) + '" alt="" />' +
          '<span class="pm-st-foto-nome">' + esc(m.nome) + '</span>' +
          '<div class="pm-st-foto-acoes">' +
          (alvoFoto ? '<button type="button" class="pm-st-btn pm-st-btn-sm pm-st-btn-primary" data-bib-usar="' + esc(m.url) + '">Usar aqui</button>' : '') +
          '<button type="button" class="pm-st-btn pm-st-btn-sm" data-bib-galeria="' + esc(m.url) + '">Na galeria</button>' +
          '<button type="button" class="pm-st-btn pm-st-btn-sm" data-bib-capa="' + esc(m.url) + '">Como capa</button>' +
          '<button type="button" class="pm-st-btn pm-st-btn-sm" data-bib-carrossel="' + esc(m.url) + '">No carrossel</button>' +
          '<button type="button" class="pm-st-btn pm-st-btn-sm" data-bib-apagar="' + esc(m.id) + '">Apagar</button>' +
          '</div></div>';
      }).join('') + '</div>';
    }
    html += '</section>' +
      listaEditavel('depoimentos', 'Depoimentos', 'O que o cliente falou de você. Sem depoimento, a área some do site.',
        [['Nome do cliente', 'nome'], ['Nota (1 a 5)', 'nota'], ['Detalhe (ex.: trocou a tela)', 'detalhe'],
         ['O que ele falou', 'texto']], 'Novo depoimento') +
      '<div class="pm-st-actions"><button type="button" class="pm-st-btn " data-acao-salvar="rascunho">Salvar rascunho</button><button type="button" class="pm-st-btn pm-st-btn-primary" data-acao-salvar="publicar">Publicar</button></div>';
    return html;
  }

  /* -------- Editor de layout (arrastar e soltar, prévia ao vivo) -------- */
  function previaLayout() {
    var capa = cfg.hero_imagem_url ||
      (cfg.galeria.filter(function (g) { return g.destaque; })[0] || cfg.galeria[0] || {}).imagem ||
      imagemPadrao();
    var html = '<div class="pm-st-mini">';
    cfg.layout.forEach(function (sec) {
      if (!sec.ativo) return;
      var fundo = sec.cor_fundo || (sec.fundo === 'escuro' ? cfg.cor_primaria
        : sec.fundo === 'destaque' ? '#f3e5bb' : sec.fundo === 'claro' ? '#ffffff' : '');
      var estilo = fundo ? ' data-mini-fundo="' + esc(fundo) + '"' : '';
      var escuro = sec.id === 'hero' || sec.id === 'orcamento' || sec.fundo === 'escuro';
      if (sec.id === 'hero') {
        html += '<div class="pm-st-mini-hero" data-mini-hero>' +
          '<div><b>' + esc(cfg.hero_titulo || cfg.slogan || cfg.nome || 'Sua empresa') + '</b>' +
          '<span>' + esc(cfg.hero_texto || cfg.slogan) + '</span>' +
          (cfg.hero_preco_texto ? '<em>' + esc(cfg.hero_preco_texto) + '</em>' : '') +
          '<i data-mini-botao>Pedir orçamento</i></div>' +
          (capa ? '<img src="' + esc(capa) + '" alt="" />' : '<div class="pm-st-mini-arte">★</div>') +
          '</div>';
        if (cfg.area_cliente_url) {
          html += '<div class="pm-st-mini-area">Já é cliente? <b>Acompanhar meus dados</b></div>';
        }
        return;
      }
      html += '<div class="pm-st-mini-sec' + (escuro ? ' escuro' : '') + '"' + estilo + '>' +
        '<b>' + esc(sec.titulo || sec.nome) + '</b>' +
        (sec.subtitulo ? '<span>' + esc(sec.subtitulo) + '</span>' : '');
      if (sec.id === 'galeria' && (cfg.galeria.length || imagemPadrao())) {
        var fotosMini = cfg.galeria.length
          ? cfg.galeria.slice(0, 6).map(function (g) { return g.imagem; })
          : [imagemPadrao(), imagemPadrao(), imagemPadrao()];
        html += '<div class="pm-st-mini-fotos">' + fotosMini.map(function (url) {
          return '<img src="' + esc(url) + '" alt="" />';
        }).join('') + '</div>';
      } else if (sec.id === 'servicos' && cfg.servicos.length) {
        html += '<div class="pm-st-mini-cards">' + cfg.servicos.slice(0, 3).map(function (s) {
          return '<i>' + esc(s.titulo) + '</i>';
        }).join('') + '</div>';
      } else if (sec.id === 'depoimentos' && cfg.depoimentos.length) {
        html += '<span>★★★★★ “' + esc(cfg.depoimentos[0].texto) + '”</span>';
      } else if (sec.id === 'orcamento') {
        html += '<i data-mini-botao>Enviar pedido</i>';
      }
      html += '</div>';
    });
    return html + '</div>';
  }
  function abaLayout() {
    var html = '<div class="pm-st-layout-grade"><div>' +
      '<section class="pm-st-card"><h3>Layout do site</h3>' +
      '<p class="pm-st-ajuda">Arraste os blocos para mudar a ordem (ou use as setas no celular), ' +
      'ligue/desligue cada parte e ajuste título e fundo. A prévia muda na hora.</p>';
    html += cfg.layout.map(function (sec, i) {
      return '<div class="pm-st-bloco' + (sec.ativo ? '' : ' desligado') +
        '" draggable="true" data-layout-item="' + sec.id + '">' +
        '<div class="pm-st-bloco-topo"><span class="pm-st-arrastar" title="Arraste para mudar a ordem">⠿</span>' +
        '<strong>' + esc(sec.nome) + '</strong>' +
        '<button type="button" class="pm-st-btn pm-st-btn-sm" data-layout-mover="' + i + ':-1"' + (i === 0 ? ' disabled' : '') + '>↑</button>' +
        '<button type="button" class="pm-st-btn pm-st-btn-sm" data-layout-mover="' + i + ':1"' + (i === cfg.layout.length - 1 ? ' disabled' : '') + '>↓</button>' +
        '<label class="pm-st-check pm-st-bloco-liga"><input type="checkbox" data-layout-campo="ativo"' +
        (sec.ativo ? ' checked' : '') + ' /> Mostrar</label></div>' +
        '<div class="pm-st-grid">' +
        '<div><label>Título da seção</label><input type="text" data-layout-campo="titulo" value="' + esc(sec.titulo) + '" /></div>' +
        '<div><label>Texto curto</label><input type="text" data-layout-campo="subtitulo" value="' + esc(sec.subtitulo) + '" /></div>' +
        '<div><label>Fundo</label><select data-layout-campo="fundo">' +
        [['padrao', 'Padrão do tema'], ['claro', 'Claro'], ['escuro', 'Escuro (cor principal)'],
         ['destaque', 'Destaque suave']].map(function (o) {
          return '<option value="' + o[0] + '"' + (sec.fundo === o[0] ? ' selected' : '') + '>' + o[1] + '</option>';
        }).join('') + '</select></div>' +
        '<div><label>Ou cor do fundo</label><input type="color" data-layout-campo="cor_fundo" value="' +
        esc(sec.cor_fundo || '#ffffff') + '" /></div>' +
        '</div></div>';
    }).join('');
    html += '<div class="pm-st-actions"><button type="button" class="pm-st-btn " data-acao-salvar="rascunho">Salvar rascunho</button><button type="button" class="pm-st-btn pm-st-btn-primary" data-acao-salvar="publicar">Publicar</button></div></section></div>' +
      '<div><section class="pm-st-card pm-st-previa-fixa"><h3>Prévia</h3>' +
      '<p class="pm-st-ajuda">Como o cliente vai ver, na ordem dos blocos.</p>' +
      '<div id="pm-st-previa-layout">' + previaLayout() + '</div></section></div></div>';
    return html;
  }
  function pintarMini(raiz) {
    raiz.querySelectorAll('[data-mini-hero]').forEach(function (el) {
      el.style.background = 'linear-gradient(135deg,' + cfg.cor_primaria + ',#0a1526)';
    });
    raiz.querySelectorAll('[data-mini-botao]').forEach(function (el) {
      el.style.background = cfg.cor_destaque;
    });
    raiz.querySelectorAll('[data-mini-fundo]').forEach(function (el) {
      el.style.background = el.dataset.miniFundo;
    });
  }
  function atualizarPreviaLayout() {
    var el = document.getElementById('pm-st-previa-layout');
    if (!el) return;
    lerCampos(document.getElementById('pm-st-conteudo'));
    el.innerHTML = previaLayout();
    pintarMini(el);
  }

  var filtroOrc = { busca: '', status: '', inicio: '', fim: '' };
  function abaOrcamentos() {
    var listaOrc = orcamentos();
    var rotulo = { novo: 'Novo', atendido: 'Atendido', arquivado: 'Arquivado' };
    var novos = Number(estado.orcamentos_novos) || 0;
    var html = '<section class="pm-st-card"><h3>Orçamentos recebidos' +
      (novos ? ' <span class="pm-st-badge pm-st-badge-novo">' + novos + ' novo(s)</span>' : '') +
      '</h3><p class="pm-st-ajuda">Pedidos que o cliente mandou pelo site.</p>' +
      (novos ? '<div class="pm-st-alert pm-st-alert-warn">Há ' + novos +
        ' orçamento(s) novo(s) esperando retorno.</div>' : '') +
      '<div class="pm-st-grid">' +
      '<div><label>Buscar</label><input id="pm-st-orc-busca" maxlength="120" placeholder="Nome, telefone, e-mail, serviço…" value="' + esc(filtroOrc.busca) + '" /></div>' +
      '<div><label>Status</label><select id="pm-st-orc-status">' +
      [['', 'Todos'], ['novo', 'Novo'], ['atendido', 'Atendido'], ['arquivado', 'Arquivado']]
        .map(function (o) { return '<option value="' + o[0] + '"' + (filtroOrc.status === o[0] ? ' selected' : '') + '>' + o[1] + '</option>'; }).join('') +
      '</select></div>' +
      '<div><label>De</label><input type="date" id="pm-st-orc-inicio" value="' + esc(filtroOrc.inicio) + '" /></div>' +
      '<div><label>Até</label><input type="date" id="pm-st-orc-fim" value="' + esc(filtroOrc.fim) + '" /></div></div>' +
      '<div class="pm-st-actions">' +
      '<button type="button" class="pm-st-btn pm-st-btn-sm" data-orc-filtrar="1">Buscar</button>' +
      '<button type="button" class="pm-st-btn pm-st-btn-sm" data-orc-exportar="csv">Exportar CSV</button>' +
      '<button type="button" class="pm-st-btn pm-st-btn-sm" data-orc-exportar="xls">Exportar XLS</button></div>';
    if (!listaOrc.length) {
      html += '<div class="pm-st-vazio">Nenhum orçamento ainda. Quando o cliente pedir pelo site, aparece aqui.</div>';
    } else {
      html += listaOrc.map(function (o) {
        var zap = String(o.contato).replace(/\D/g, '');
        return '<div class="pm-st-item"><div class="pm-st-item-topo"><strong>' + esc(o.nome || 'Cliente') +
          '</strong><span class="pm-st-badge">nº ' + esc(o.id) + '</span>' +
        '<span class="pm-st-badge pm-st-badge-' + esc(o.status) + '">' + esc(rotulo[o.status] || o.status) + '</span></div>' +
          '<p class="pm-st-orc-meta">' + esc(o.contato) + (o.criado_em ? ' · ' + esc(dataBr(o.criado_em)) : '') + '</p>' +
          (o.assunto ? '<p class="pm-st-orc-meta"><b>' + esc(o.assunto) + '</b></p>' : '') +
          (o.mensagem ? '<p class="pm-st-orc-msg">' + esc(o.mensagem) + '</p>' : '') +
          '<div class="pm-st-actions">' +
          '<button type="button" class="pm-st-btn pm-st-btn-sm" data-orc-copiar="' +
          esc(o.nome + ' · ' + o.contato + (o.assunto ? ' · ' + o.assunto : '') +
            (o.mensagem ? ' · ' + o.mensagem : '')) + '">Copiar p/ cadastrar</button>' +
          (zap.length >= 10 ? '<a class="pm-st-btn pm-st-btn-sm" target="_blank" rel="noopener" href="https://wa.me/' +
            (zap.length <= 11 ? '55' + zap : zap) + '">Chamar no WhatsApp</a>' : '') +
          (o.status !== 'atendido' ? '<button type="button" class="pm-st-btn pm-st-btn-sm" data-orc-status="' + esc(o.id) + ':atendido">Marcar atendido</button>' : '') +
          (o.status !== 'arquivado' ? '<button type="button" class="pm-st-btn pm-st-btn-sm" data-orc-status="' + esc(o.id) + ':arquivado">Arquivar</button>' : '') +
          (o.status !== 'novo' ? '<button type="button" class="pm-st-btn pm-st-btn-sm" data-orc-status="' + esc(o.id) + ':novo">Voltar para novo</button>' : '') +
          (o.cliente_id ? '<span class="pm-st-badge">Cliente #' + esc(o.cliente_id) + '</span>'
            : '<button type="button" class="pm-st-btn pm-st-btn-sm" data-orc-converter="' + esc(o.id) + ':cliente">Virar cliente</button>') +
          (o.os_id ? '<span class="pm-st-badge">OS #' + esc(o.os_id) + '</span>'
            : '<button type="button" class="pm-st-btn pm-st-btn-sm" data-orc-converter="' + esc(o.id) + ':os">Virar OS</button>') +
          (o.pedido_id ? '<span class="pm-st-badge">Pedido #' + esc(o.pedido_id) + '</span>'
            : (estado.pedidos_disponivel
              ? '<button type="button" class="pm-st-btn pm-st-btn-sm" data-orc-converter="' + esc(o.id) + ':pedido">Virar pedido</button>' : '')) +
          '</div></div>';
      }).join('');
    }
    return html + '</section>';
  }
  function abaRelatorios() {
    var hist = lista(estado.historico);
    var rotuloAcao = { publicar: 'Publicou o site', despublicar: 'Tirou do ar',
      rascunho: 'Salvou rascunho', descartar_rascunho: 'Descartou o rascunho',
      salvar: 'Salvou e aplicou' };
    return '<section class="pm-st-card"><h3>Relatórios</h3>' +
      '<p class="pm-st-ajuda">Visitas e orçamentos do site, resumido.</p>' +
      '<div id="pm-st-relatorios"><div class="pm-st-vazio">Carregando…</div></div></section>' +
      '<section class="pm-st-card"><h3>Histórico</h3>' +
      (hist.length ? hist.map(function (h) {
        return '<p class="pm-st-orc-meta">' + esc(dataBr(h.created_at)) + ' — ' +
          esc(rotuloAcao[h.acao] || h.acao) +
          (h.usuario ? ' (' + esc(h.usuario) + ')' : '') + '</p>';
      }).join('') : '<div class="pm-st-vazio">Nada registrado ainda.</div>') +
      '</section>';
  }
  function carregarRelatorios() {
    chamar(app.dataset.urlRelatorios, 'GET').then(function (data) {
      var el = document.getElementById('pm-st-relatorios');
      if (!el) return;
      var r = (data && data.resumo) || data || {};
      function num() {
        for (var i = 0; i < arguments.length; i++) if (r[arguments[i]] != null) return Number(r[arguments[i]]) || 0;
        return 0;
      }
      el.innerHTML = '<div class="pm-st-numeros">' +
        '<div class="pm-st-numero"><b>' + num('visitas', 'visitas_total') + '</b><span>visitas</span></div>' +
        '<div class="pm-st-numero"><b>' + num('visitas_30d', 'visitas_mes') + '</b><span>visitas (30 dias)</span></div>' +
        '<div class="pm-st-numero"><b>' + num('orcamentos', 'orcamentos_total') + '</b><span>orçamentos</span></div>' +
        '<div class="pm-st-numero"><b>' + num('orcamentos_novos', 'novos') + '</b><span>orçamentos novos</span></div>' +
        '<div class="pm-st-numero"><b>' + String(num('conversao_pct')).replace('.', ',') + '%</b><span>visitas que viraram orçamento</span></div>' +
        '</div>' + (lista(r.por_dia).length
          ? '<p class="pm-st-orc-meta" style="margin-top:12px">Últimos dias: ' + lista(r.por_dia).map(function (d) {
              return esc(dataBr(d.dia || d.data)) + ' — ' + (Number(d.visitas) || 0) + ' visitas, ' +
                (Number(d.orcamentos) || 0) + ' orçamentos';
            }).join(' · ') + '</p>' : '');
    }).catch(function (e) {
      var el = document.getElementById('pm-st-relatorios');
      if (el) el.innerHTML = '<div class="pm-st-vazio">' + esc(e.message) + '</div>';
    });
  }

  function render() {
    var conteudo = document.getElementById('pm-st-conteudo');
    var acoes = document.getElementById('pm-st-header-acoes');
    var urlPublica = texto(estado.url_publica, cfg.dominio_publico ? 'https://' + cfg.dominio_publico.replace(/^https?:\/\//, '') : '');
    acoes.innerHTML = (estado.configurado && urlPublica
      ? '<a class="pm-st-btn pm-st-btn-sm" target="_blank" rel="noopener" href="' + esc(urlPublica) + '" data-pm-tour="st-ver-site">Ver site</a>' +
        '<button type="button" class="pm-st-btn pm-st-btn-sm" data-copiar-link="' + esc(urlPublica) + '">Copiar link</button>' +
        '<a class="pm-st-btn pm-st-btn-sm" target="_blank" rel="noopener" href="https://wa.me/?text=' +
        encodeURIComponent((cfg.nome || 'Nosso site') + ': ' + urlPublica) + '">Compartilhar no WhatsApp</a>' : '') +
      (estado.configurado
        ? '<span class="pm-st-badge' + (estado.publicado ? ' pm-st-badge-novo' : '') + '">' +
          (estado.publicado ? 'Publicado' : 'Não publicado') + '</span>' +
          (estado.tem_rascunho ? '<span class="pm-st-badge">Rascunho pendente</span>' : '') : '');

    if (!estado.configurado) {
      conteudo.innerHTML = telaAssistente();
    } else {
      var abas = [['site', 'Site'], ['galeria', 'Galeria e fotos'], ['layout', 'Layout'],
        ['itens', 'Produtos e serviços'], ['carrossel', 'Carrossel e campanhas'],
        ['orcamentos', 'Orçamentos' + (orcamentos().filter(function (o) { return o.status === 'novo'; }).length
          ? ' (' + orcamentos().filter(function (o) { return o.status === 'novo'; }).length + ' novos)' : '')],
        ['relatorios', 'Relatórios']];
      conteudo.innerHTML = '<nav class="pm-st-tabs">' + abas.map(function (a) {
        return '<button type="button" class="pm-st-tab' + (aba === a[0] ? ' active' : '') +
          '" data-aba="' + a[0] + '" data-pm-tour="st-aba-' + a[0] + '">' + esc(a[1]) + '</button>';
      }).join('') + '</nav>' +
        (aba === 'site' ? abaSite() : aba === 'galeria' ? abaGaleria() : aba === 'layout' ? abaLayout()
          : aba === 'itens' ? abaItens() : aba === 'carrossel' ? abaCarrossel()
          : aba === 'orcamentos' ? abaOrcamentos() : abaRelatorios());
      if (aba === 'relatorios') carregarRelatorios();
    }
    conteudo.querySelectorAll('[data-amostra]').forEach(function (el) { el.style.background = el.dataset.amostra; });
    conteudo.querySelectorAll('[data-foco]').forEach(function (el) { el.style.objectPosition = el.dataset.foco; });
    pintarPrevia(conteudo);
    pintarMini(conteudo);
    ligarDrop();
  }
  function ligarDrop() {
    var drop = document.getElementById('pm-st-drop');
    var input = document.getElementById('pm-st-arquivos');
    if (!drop || !input) return;
    drop.addEventListener('click', function () { input.click(); });
    drop.addEventListener('keydown', function (ev) {
      if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); input.click(); }
    });
    input.addEventListener('change', function () {
      lerCampos(document.getElementById('pm-st-conteudo'));
      importarArquivos(input.files, 'galeria');
    });
    ['dragenter', 'dragover'].forEach(function (nome) {
      drop.addEventListener(nome, function (ev) {
        ev.preventDefault(); drop.classList.add('arrastando');
      });
    });
    ['dragleave', 'drop'].forEach(function (nome) {
      drop.addEventListener(nome, function (ev) {
        ev.preventDefault(); drop.classList.remove('arrastando');
      });
    });
    drop.addEventListener('drop', function (ev) {
      lerCampos(document.getElementById('pm-st-conteudo'));
      importarArquivos(ev.dataTransfer && ev.dataTransfer.files, 'galeria');
    });
  }

  document.getElementById('pm-st-conteudo').addEventListener('click', function (ev) {
    var el = ev.target.closest('button');
    if (!el) return;
    var conteudo = document.getElementById('pm-st-conteudo');
    if (el.dataset.tipo) {
      lerCampos(conteudo);
      cfg.tipo_empresa = el.dataset.tipo;
      cfg.servicos = (SERVICOS_PADRAO[cfg.tipo_empresa] || []).map(function (s) { return Object.assign({}, s); });
      render();
    } else if (el.dataset.tema) {
      lerCampos(conteudo);
      var tema = TEMAS.filter(function (t) { return t.id === el.dataset.tema; })[0];
      if (tema) { cfg.tema = tema.id; cfg.cor_primaria = tema.primaria; cfg.cor_destaque = tema.destaque; }
      render();
    } else if (el.dataset.irPasso) {
      lerCampos(conteudo);
      passo = Math.min(4, Math.max(1, Number(el.dataset.irPasso) || 1));
      feedback('');
      render();
    } else if (el.dataset.passo) {
      lerCampos(conteudo);
      passo = Math.min(4, Math.max(1, passo + Number(el.dataset.passo)));
      feedback('');
      render();
    } else if (el.dataset.adicionar) {
      lerCampos(conteudo);
      cfg[el.dataset.adicionar].push({});
      render();
    } else if (el.dataset.remover) {
      lerCampos(conteudo);
      var partes = el.dataset.remover.split(':');
      cfg[partes[0]].splice(Number(partes[1]), 1);
      render();
    } else if (el.dataset.aba) {
      lerCampos(conteudo);
      aba = el.dataset.aba;
      feedback('');
      render();
    } else if (el.id === 'pm-st-publicar') {
      salvar('publicar', el);
    } else if (el.dataset.acaoSalvar) {
      salvar(el.dataset.acaoSalvar, el);
    } else if (el.dataset.copiarLink) {
      var urlCopiar = el.dataset.copiarLink;
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(urlCopiar).then(function () {
          feedback('Link do site copiado.', 'ok');
        }).catch(function () { feedback(urlCopiar, 'warn'); });
      } else {
        feedback(urlCopiar, 'warn');
      }
    } else if (el.dataset.exportarConfig) {
      lerCampos(conteudo);
      var blob = new Blob([JSON.stringify(
        Object.assign({}, cfg, { nome_empresa: cfg.nome }), null, 2)],
        { type: 'application/json' });
      var a = document.createElement('a');
      a.href = URL.createObjectURL(blob);
      a.download = 'site-' + (cfg.slug || 'empresa') + '.json';
      a.click();
      URL.revokeObjectURL(a.href);
      feedback('Cópia das configurações baixada.', 'ok');
    } else if (el.dataset.importarConfig) {
      var inputCfg = document.createElement('input');
      inputCfg.type = 'file';
      inputCfg.accept = 'application/json,.json';
      inputCfg.addEventListener('change', function () {
        var arquivo = inputCfg.files && inputCfg.files[0];
        if (!arquivo) return;
        var leitor = new FileReader();
        leitor.onload = function () {
          try {
            var importado = JSON.parse(String(leitor.result || ''));
            if (!importado || typeof importado !== 'object'
                || !(importado.nome_empresa || importado.nome)) {
              throw new Error('arquivo sem configuração do site');
            }
            estado.config = importado;
            cfg = configAtual();
            feedback('Configuração importada para a tela. Confira e salve o rascunho (nada foi publicado).', 'warn');
            render();
          } catch (e) {
            feedback('Não deu para importar: arquivo inválido.', 'err');
          }
        };
        leitor.readAsText(arquivo);
      });
      inputCfg.click();
    } else if (el.dataset.orcCopiar) {
      var textoOrc = el.dataset.orcCopiar;
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(textoOrc).then(function () {
          feedback('Dados do orçamento copiados p/ cadastrar.', 'ok');
        }).catch(function () { feedback(textoOrc, 'warn'); });
      } else {
        feedback(textoOrc, 'warn');
      }
    } else if (el.dataset.itemSelecionar != null) {
      lerCampos(conteudo);
      var escolhido = catalogo()[Number(el.dataset.itemSelecionar)];
      if (escolhido) {
        cfg.itens_site.push(Object.assign({}, escolhido,
          { mostrar_preco: true, ativo: true, ordem: cfg.itens_site.length }));
      }
      render();
    } else if (el.dataset.itemMover) {
      lerCampos(conteudo);
      var pm = el.dataset.itemMover.split(':');
      var de = Number(pm[0]), para = de + Number(pm[1]);
      if (para >= 0 && para < cfg.itens_site.length) {
        var tmp = cfg.itens_site[de];
        cfg.itens_site[de] = cfg.itens_site[para];
        cfg.itens_site[para] = tmp;
        cfg.itens_site.forEach(function (i, idx) { i.ordem = idx; });
      }
      render();
    } else if (el.dataset.itemRemover != null) {
      lerCampos(conteudo);
      cfg.itens_site.splice(Number(el.dataset.itemRemover), 1);
      cfg.itens_site.forEach(function (i, idx) { i.ordem = idx; });
      render();

    } else if (el.dataset.fotoPadrao) {
      lerCampos(conteudo);
      var alvoPadrao = el.dataset.fotoPadrao.split(':');
      if (alvoPadrao[0] === 'campo') {
        cfg[alvoPadrao[1]] = '';
      } else if (alvoPadrao[0] === 'lista') {
        var itemPadrao = cfg[alvoPadrao[1]][Number(alvoPadrao[2])];
        if (itemPadrao) itemPadrao[alvoPadrao[3]] = '';
      } else if (alvoPadrao[0] === 'item') {
        var itPadrao = cfg.itens_site[Number(alvoPadrao[1])];
        if (itPadrao) itPadrao.imagem = '';
      } else if (alvoPadrao[0] === 'galeria') {
        cfg.galeria = [];
      }
      feedback('Voltou para a imagem padrão do tema. Salve para valer no site.', 'ok');
      render();
    } else if (el.dataset.importarFoto) {
      lerCampos(conteudo);
      var alvoImp = el.dataset.importarFoto;
      var inputFoto = document.createElement('input');
      inputFoto.type = 'file';
      inputFoto.accept = 'image/jpeg,image/png,image/gif,image/webp';
      inputFoto.multiple = alvoImp === 'galeria';
      inputFoto.addEventListener('change', function () {
        importarArquivos(inputFoto.files, alvoImp);
      });
      inputFoto.click();
    } else if (el.dataset.escolherFoto) {
      lerCampos(conteudo);
      escolherDaBiblioteca(el.dataset.escolherFoto);
    } else if (el.dataset.bibUsar) {
      lerCampos(conteudo);
      aplicarFoto(el.dataset.bibUsar, '');
      alvoFoto = '';
      feedback('Foto escolhida. Salve para valer no site.', 'ok');
      render();
    } else if (el.dataset.bibGaleria) {
      lerCampos(conteudo);
      alvoFoto = 'galeria';
      aplicarFoto(el.dataset.bibGaleria, '');
      alvoFoto = '';
      render();
    } else if (el.dataset.bibCapa) {
      lerCampos(conteudo);
      cfg.hero_imagem_url = el.dataset.bibCapa;
      cfg.galeria.forEach(function (g) { g.destaque = g.imagem === el.dataset.bibCapa; });
      feedback('Foto definida como capa. Salve para valer.', 'ok');
      render();
    } else if (el.dataset.bibCarrossel) {
      lerCampos(conteudo);
      alvoFoto = 'carrossel';
      aplicarFoto(el.dataset.bibCarrossel, '');
      alvoFoto = '';
      aba = 'carrossel';
      render();
    } else if (el.dataset.bibApagar) {
      if (!window.confirm('Apagar esta imagem da biblioteca?')) return;
      el.disabled = true;
      chamar(app.dataset.urlMidiaExcluir, 'POST', { id: Number(el.dataset.bibApagar) })
        .then(function () {
          estado.midia_biblioteca = lista(estado.midia_biblioteca).filter(function (m) {
            return String(m.id) !== String(el.dataset.bibApagar);
          });
          feedback('Imagem apagada da biblioteca.', 'ok');
          render();
        })
        .catch(function (e) { el.disabled = false; feedback(e.message, 'err'); });
    } else if (el.dataset.galeriaMover) {
      lerCampos(conteudo);
      var pg = el.dataset.galeriaMover.split(':');
      var deG = Number(pg[0]), paraG = deG + Number(pg[1]);
      if (paraG >= 0 && paraG < cfg.galeria.length) {
        var tmpG = cfg.galeria[deG];
        cfg.galeria[deG] = cfg.galeria[paraG];
        cfg.galeria[paraG] = tmpG;
        cfg.galeria.forEach(function (g, idx) { g.ordem = idx; });
      }
      render();
    } else if (el.dataset.galeriaCapa != null) {
      lerCampos(conteudo);
      var capaIdx = Number(el.dataset.galeriaCapa);
      cfg.galeria.forEach(function (g, idx) { g.destaque = idx === capaIdx; });
      if (cfg.galeria[capaIdx]) cfg.hero_imagem_url = cfg.galeria[capaIdx].imagem;
      render();
    } else if (el.dataset.galeriaRemover != null) {
      lerCampos(conteudo);
      cfg.galeria.splice(Number(el.dataset.galeriaRemover), 1);
      cfg.galeria.forEach(function (g, idx) { g.ordem = idx; });
      render();
    } else if (el.dataset.layoutMover) {
      lerCampos(conteudo);
      var pl = el.dataset.layoutMover.split(':');
      var deL = Number(pl[0]), paraL = deL + Number(pl[1]);
      if (paraL >= 0 && paraL < cfg.layout.length) {
        var tmpL = cfg.layout[deL];
        cfg.layout[deL] = cfg.layout[paraL];
        cfg.layout[paraL] = tmpL;
      }
      render();
    } else if (el.dataset.orcFiltrar || el.dataset.orcExportar) {
      filtroOrc = {
        busca: (document.getElementById('pm-st-orc-busca') || {}).value || '',
        status: (document.getElementById('pm-st-orc-status') || {}).value || '',
        inicio: (document.getElementById('pm-st-orc-inicio') || {}).value || '',
        fim: (document.getElementById('pm-st-orc-fim') || {}).value || ''
      };
      var qs = 'busca=' + encodeURIComponent(filtroOrc.busca) +
        '&status=' + encodeURIComponent(filtroOrc.status) +
        '&inicio=' + encodeURIComponent(filtroOrc.inicio) +
        '&fim=' + encodeURIComponent(filtroOrc.fim);
      if (el.dataset.orcExportar) {
        window.location.href = app.dataset.urlOrcamentosExportar +
          (app.dataset.urlOrcamentosExportar.indexOf('?') >= 0 ? '&' : '?') +
          'formato=' + el.dataset.orcExportar + '&' + qs;
      } else {
        el.disabled = true;
        chamar(app.dataset.urlOrcamentos +
          (app.dataset.urlOrcamentos.indexOf('?') >= 0 ? '&' : '?') + qs, 'GET')
          .then(function (data) {
            estado.orcamentos = (data && data.orcamentos) || [];
            if (data && data.orcamentos_novos != null) estado.orcamentos_novos = data.orcamentos_novos;
            feedback((data && data.total != null ? data.total : estado.orcamentos.length) +
              ' orçamento(s) no filtro.', 'ok');
            render();
          }).catch(function (e) { el.disabled = false; feedback(e.message, 'err'); });
      }
    } else if (el.dataset.orcConverter) {
      var pc = el.dataset.orcConverter.split(':');
      var rotuloDestino = { cliente: 'cliente', os: 'OS', pedido: 'pedido' }[pc[1]] || pc[1];
      if (!window.confirm('Virar ' + rotuloDestino + ' a partir deste orçamento? Repetir não duplica.')) return;
      el.disabled = true;
      chamar(app.dataset.urlOrcamentoConverter, 'POST', { id: Number(pc[0]), destino: pc[1] })
        .then(function (data) {
          feedback(data && data.ja_existia
            ? 'Já existia: ' + rotuloDestino + ' #' + data.destino_id + '.'
            : 'Criado: ' + rotuloDestino + ' #' + (data && data.destino_id) + '.', 'ok');
          return chamar(app.dataset.urlEstado, 'GET');
        }).then(function (data) {
          estado = Object.assign({}, estado, data || {}); render();
        }).catch(function (e) { el.disabled = false; feedback(e.message, 'err'); });
    } else if (el.dataset.dominioConferir) {
      lerCampos(conteudo);
      el.disabled = true;
      chamar(app.dataset.urlDominioConferir, 'POST', { dominio: cfg.dominio_publico || '' })
        .then(function (d) {
          el.disabled = false;
          var regs = (d.registros || []).map(function (r) { return r.tipo + ' ' + r.valor; }).join('; ');
          feedback((d.ok ? 'Domínio ok: ' : 'Domínio com problema: ') + (d.dominio || '') +
            (regs ? ' · ' + regs : ' · sem registro DNS') +
            (d.https ? ' · HTTPS ' + (d.https.respondeu ? d.https.status : 'sem resposta') +
              (d.https.certificado_expira_em ? ', certificado até ' + dataBr(d.https.certificado_expira_em) : '') +
              (d.https.erro ? ' — ' + d.https.erro : '') : '') +
            (d.limite ? ' (' + d.limite + ')' : ''), d.ok ? 'ok' : 'warn');
        }).catch(function (e) { el.disabled = false; feedback(e.message, 'err'); });
    } else if (el.dataset.chaveGerar) {
      if (!window.confirm('Gerar nova chave pública? A anterior para de funcionar na hora.')) return;
      el.disabled = true;
      chamar(app.dataset.urlChaveGerar, 'POST', {})
        .then(function (d) {
          el.disabled = false;
          window.prompt('Nova chave pública (copie agora, só aparece aqui):', d.chave_publica || '');
          feedback(d.aviso || 'Nova chave gerada.', 'warn');
        }).catch(function (e) { el.disabled = false; feedback(e.message, 'err'); });
    } else if (el.dataset.pacote) {
      window.location.href = app.dataset.urlPacote;
    } else if (el.dataset.orcStatus) {
      var p = el.dataset.orcStatus.split(':');
      el.disabled = true;
      chamar(app.dataset.urlOrcamentoStatus, 'POST', { id: isNaN(Number(p[0])) ? p[0] : Number(p[0]), status: p[1] })
        .then(function () {
          return chamar(app.dataset.urlEstado, 'GET');
        })
        .then(function (data) {
          estado = Object.assign({}, estado, data || {});
          feedback('Orçamento atualizado.', 'ok');
          render();
        })
        .catch(function (e) { el.disabled = false; feedback(e.message, 'err'); });
    }
  });
  document.getElementById('pm-st-conteudo').addEventListener('input', function (ev) {
    if (ev.target.closest && ev.target.closest('[data-layout-item]')) {
      atualizarPreviaLayout();
      return;
    }
    if (ev.target.id !== 'pm-st-busca-itens') return;
    var termo = ev.target.value.trim().toLowerCase();
    document.querySelectorAll('.pm-st-catalogo-item').forEach(function (linha) {
      linha.hidden = termo !== '' && linha.dataset.busca.indexOf(termo) < 0;
    });
  });
  document.getElementById('pm-st-conteudo').addEventListener('change', function (ev) {
    if (ev.target.closest && ev.target.closest('[data-layout-item]')) {
      atualizarPreviaLayout();
      return;
    }
    if (ev.target.matches('[data-campo="tipo_empresa"]')) {
      lerCampos(document.getElementById('pm-st-conteudo'));
      render();
      return;
    }
    if (ev.target.matches('[data-previa]')) { lerCampos(document.getElementById('pm-st-conteudo')); render(); }
  });

  /* Arrastar e soltar os blocos do layout (mouse; no celular, setas). */
  var blocoArrastando = null;
  var conteudoEl = document.getElementById('pm-st-conteudo');
  conteudoEl.addEventListener('dragstart', function (ev) {
    var bloco = ev.target.closest ? ev.target.closest('[data-layout-item]') : null;
    if (!bloco) return;
    blocoArrastando = bloco.dataset.layoutItem;
    bloco.classList.add('arrastando');
    if (ev.dataTransfer) {
      ev.dataTransfer.effectAllowed = 'move';
      try { ev.dataTransfer.setData('text/plain', 'pm-site-layout'); } catch (e) { }
    }
  });
  conteudoEl.addEventListener('dragend', function () {
    blocoArrastando = null;
    conteudoEl.querySelectorAll('.pm-st-bloco').forEach(function (b) {
      b.classList.remove('arrastando', 'alvo');
    });
  });
  conteudoEl.addEventListener('dragover', function (ev) {
    if (!blocoArrastando) return;
    var bloco = ev.target.closest ? ev.target.closest('[data-layout-item]') : null;
    if (!bloco || bloco.dataset.layoutItem === blocoArrastando) return;
    ev.preventDefault();
    conteudoEl.querySelectorAll('.pm-st-bloco.alvo').forEach(function (b) {
      b.classList.remove('alvo');
    });
    bloco.classList.add('alvo');
  });
  conteudoEl.addEventListener('drop', function (ev) {
    if (!blocoArrastando) return;
    var bloco = ev.target.closest ? ev.target.closest('[data-layout-item]') : null;
    if (!bloco) return;
    ev.preventDefault();
    lerCampos(conteudoEl);
    var de = cfg.layout.findIndex(function (x) { return x.id === blocoArrastando; });
    var para = cfg.layout.findIndex(function (x) { return x.id === bloco.dataset.layoutItem; });
    blocoArrastando = null;
    if (de < 0 || para < 0 || de === para) { render(); return; }
    var movido = cfg.layout.splice(de, 1)[0];
    cfg.layout.splice(para, 0, movido);
    render();
  });

  render();
})();
