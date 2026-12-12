/* PAINEL Master — Módulo TV Corporativa v1.0.1
 * Admin (playlists/campanhas/dispositivos/upload via ajax ao Painel)
 * + tela de exibição logada e página pública só-TV (vínculo PIN/
 * código/QR, token salvo no navegador, fingerprint leve, geolocalização
 * opcional, heartbeat 5s; rotação, relógio, registro de exibição).
 * v1.5.1: chamada do caixa SEM botão de confirmação (só a tela da
 * chamada, 100% de foco no PDV chamando, som mantido; expira e volta
 * à programação). Mensagem do administrador mantém confirmar/recusar/
 * fechar. Payload do Painel: exige_confirmacao/acoes.
 * v1.5.0: aba Mensagens e Chamadas (enviar/histórico via Painel),
 * grupos/dispositivos com tipo TV/PDV e comunicação em tela cheia
 * com som WebAudio + voz sintetizada pt-BR (fala "Caixa X chamando"
 * com o motivo e o texto da mensagem; confirmar/recusar/fechar).
 * Dados sempre pelo Painel Master; a chave de módulo
 * nunca vem ao navegador (na página pública nem é usada).
 * Autor: Edgar Meireles · Licença MIT.
 */
(function () {
  'use strict';
  /* v2.1.5: a tela carrega este JS pela rota do controller
   * (tv_corporativa/asset_js ou tv_exibir/asset_js, mesma origem,
   * CSP script-src 'self') E pelo arquivo em assets/js/ como
   * reserva — hospedagem que nao serve assets/ nao deixa mais os
   * botoes mortos. Se os dois carregarem, a segunda execucao para
   * aqui (sem handlers duplicados). */
  if (window.__pmTvCorporativaCarregado) return;
  window.__pmTvCorporativaCarregado = true;
  function esc(v) {
    return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function resolveMidia(base, url) {
    url = String(url || '');
    if (!url) return '';
    if (/^(https?:)?\/\//i.test(url) || url.charAt(0) === '/' || /^data:/i.test(url)) return url;
    return String(base || '').replace(/\/?$/, '/') + url.replace(/^\//, '');
  }

  /* ===== v1.4.0: blocos de layout (editor, prévia e exibição) ===== */
  var blocoNomes = { principal: 'Área principal', barra: 'Barra', texto: 'Texto',
    logo: 'Logo/imagem', relogio: 'Relógio', clima: 'Clima', preco: 'Preço/destaque',
    empresa: 'Empresa', saudacao: 'Saudação', chamadas: 'Últimas chamadas',
    mensagens: 'Mensagens', campanhas: 'Campanhas', midia: 'Imagem/vídeo' };
  function saudacaoTexto() {
    var h = new Date().getHours();
    return h < 12 ? 'Bom dia' : (h < 18 ? 'Boa tarde' : 'Boa noite');
  }
  function horaCurta(v) {
    if (!v) return '';
    var d = new Date(String(v).replace(' ', 'T'));
    return isNaN(d) ? '' : d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
  }
  function climaRotulo(codigo) {
    var c = parseInt(codigo, 10);
    if (c === 0) return 'Ensolarado';
    if (c === 1 || c === 2) return 'Parcialmente nublado';
    if (c === 3) return 'Nublado';
    if (c === 45 || c === 48) return 'Neblina';
    if (c >= 51 && c <= 57) return 'Garoa';
    if (c >= 61 && c <= 67) return 'Chuva';
    if (c >= 71 && c <= 77) return 'Neve';
    if (c >= 80 && c <= 82) return 'Pancadas de chuva';
    if (c >= 95) return 'Tempestade';
    return 'Tempo';
  }
  function climaTexto(clima) {
    if (!clima || clima.temp == null) return '--°C';
    var partes = [climaRotulo(clima.codigo) + ' ' + Math.round(clima.temp) + '°C'];
    if (clima.min != null && clima.max != null) {
      partes.push(Math.round(clima.min) + '°/' + Math.round(clima.max) + '°');
    }
    if (clima.chuva_chance != null) partes.push('chuva ' + clima.chuva_chance + '%');
    if (clima.cidade) partes.push(clima.cidade);
    return partes.join(' · ');
  }
  function horaTexto() {
    var d = new Date();
    function p(n) { return (n < 10 ? '0' : '') + n; }
    return p(d.getHours()) + ':' + p(d.getMinutes());
  }
  function dataTexto() {
    try {
      return new Date().toLocaleDateString('pt-BR',
        { weekday: 'long', day: 'numeric', month: 'long' });
    } catch (e) { return ''; }
  }
  /* HTML de um bloco. ctx: {base, clima, empresa, principalHtml, editavel, selecionado} */
  function blocoHtml(b, ctx) {
    ctx = ctx || {};
    /* Posição/cor vão em data-* e são aplicadas via CSSOM em
     * tickBlocos(): atributo style= é bloqueado pela CSP da base
     * (style-src 'self' + nonce, sem 'unsafe-inline') e os blocos
     * ficavam empilhados sem posição (layout bagunçado, v1.6.1). */
    var estilo = ' data-x="' + esc(b.x) + '" data-y="' + esc(b.y) +
      '" data-w="' + esc(b.w) + '" data-h="' + esc(b.h) +
      '" data-z="' + esc(b.z || 0) +
      '" data-fonte="' + esc((b.tamanho_fonte || 100) / 100) + '"' +
      (b.cor_fundo ? ' data-cor-fundo="' + esc(b.cor_fundo) + '"' : '') +
      (b.cor_texto ? ' data-cor-texto="' + esc(b.cor_texto) + '"' : '');
    var dentro = '';
    if (b.tipo === 'principal') {
      dentro = ctx.principalHtml != null ? ctx.principalHtml
        : '<div class="pm-tv-bloco-texto">Área principal<br><span class="pm-tv-bloco-rotulo">a campanha/playlist aparece aqui</span></div>';
    } else if (b.tipo === 'barra') {
      var esquerda = '', direita = '';
      if (b.mostrar_data !== false) {
        esquerda += '<span class="pm-tv-bloco-data">' + esc(dataTexto()) + '</span>';
      }
      if (b.titulo) esquerda += '<span class="pm-tv-bloco-titulo pm-tv-bloco-titulo-barra">' + esc(b.titulo) + '</span>';
      if (b.mostrar_clima !== false) {
        direita += '<span class="pm-tv-bloco-clima">' + esc(climaTexto(ctx.clima)) + '</span>';
      }
      if (b.mostrar_hora !== false) {
        direita += '<span class="pm-tv-bloco-relogio">' + esc(horaTexto()) + '</span>';
      }
      dentro = '<span class="pm-tv-barra-parte">' + esquerda + '</span>' +
        '<span class="pm-tv-barra-parte">' + direita + '</span>';
    } else if (b.tipo === 'relogio') {
      dentro = (b.titulo ? '<div class="pm-tv-bloco-titulo">' + esc(b.titulo) + '</div>' : '') +
        '<div class="pm-tv-bloco-relogio">' + esc(horaTexto()) + '</div>' +
        '<div class="pm-tv-bloco-data">' + esc(dataTexto()) + '</div>';
    } else if (b.tipo === 'clima') {
      dentro = (b.titulo ? '<div class="pm-tv-bloco-titulo">' + esc(b.titulo) + '</div>' : '') +
        '<div class="pm-tv-bloco-clima">' + esc(climaTexto(ctx.clima)) + '</div>';
    } else if (b.tipo === 'logo') {
      var logoUrl = b.midia_url || ctx.imagemPadrao || '';
      dentro = logoUrl
        ? '<img class="pm-tv-bloco-img" src="' + esc(resolveMidia(ctx.base || '', logoUrl)) + '" alt="' + esc(b.titulo || 'Logo') + '"' +
          (ctx.imagemPadrao && b.midia_url ? ' data-midia-fallback="' + esc(resolveMidia(ctx.base || '', ctx.imagemPadrao)) + '"' : '') + '>'
        : '<div class="pm-tv-bloco-titulo">' + esc(b.titulo || ctx.empresa || 'Logo') + '</div>';
      if (b.midia_url && b.titulo) dentro += '<div class="pm-tv-bloco-texto">' + esc(b.titulo) + '</div>';
    } else if (b.tipo === 'preco') {
      dentro = (b.titulo ? '<div class="pm-tv-bloco-titulo">' + esc(b.titulo) + '</div>' : '') +
        '<div class="pm-tv-bloco-preco">' + esc(b.preco || 'R$ 0,00') + '</div>' +
        (b.texto ? '<div class="pm-tv-bloco-texto">' + esc(b.texto) + '</div>' : '');
    } else if (b.tipo === 'empresa') {
      var wEmpresa = (ctx.widgets || {}).empresa || ctx.empresa || '';
      dentro = '<div class="pm-tv-bloco-empresa">' + esc(b.titulo || wEmpresa || 'Sua empresa') + '</div>' +
        (b.texto ? '<div class="pm-tv-bloco-texto">' + esc(b.texto) + '</div>' : '');
    } else if (b.tipo === 'saudacao') {
      var saud = ((ctx.widgets || {}).saudacao || {}).texto || saudacaoTexto();
      var empresaS = (ctx.widgets || {}).empresa || ctx.empresa || '';
      var textoSaud = b.texto
        ? b.texto.replace(/\{saudacao\}/g, saud).replace(/\{empresa\}/g, empresaS)
        : saud + (empresaS ? '! Bem-vindo à ' + empresaS + '.' : '!');
      dentro = (b.titulo ? '<div class="pm-tv-bloco-titulo">' + esc(b.titulo) + '</div>' : '') +
        '<div class="pm-tv-bloco-saudacao" data-saudacao-auto="' + (b.texto ? '' : '1') + '">' +
        esc(textoSaud) + '</div>';
    } else if (b.tipo === 'chamadas' || b.tipo === 'mensagens' || b.tipo === 'campanhas') {
      var listaW = ((ctx.widgets || {})[b.tipo] || []).slice(0, b.quantidade || 5);
      var tituloW = b.titulo || blocoNomes[b.tipo];
      var vazioW = b.tipo === 'chamadas' ? 'Nenhuma chamada ainda.'
        : (b.tipo === 'mensagens' ? 'Nenhuma mensagem ainda.' : 'Nenhuma campanha vigente.');
      dentro = '<div class="pm-tv-bloco-titulo">' + esc(tituloW) + '</div>' +
        (listaW.length
          ? '<ul class="pm-tv-bloco-lista">' + listaW.map(function (m) {
              if (b.tipo === 'campanhas') return '<li>' + esc(m.nome || '') + '</li>';
              var hora = horaCurta(m.criado_em);
              return '<li>' + (hora ? '<span class="pm-tv-bloco-hora">' + esc(hora) + '</span> ' : '') +
                '<strong>' + esc(m.titulo || '') + '</strong>' +
                (m.texto ? ' — ' + esc(m.texto) : '') + '</li>';
            }).join('') + '</ul>'
          : '<div class="pm-tv-bloco-texto">' + esc(vazioW) + '</div>');
    } else if (b.tipo === 'midia') {
      if (!b.midia_url && ctx.imagemPadrao) {
        dentro = '<img class="pm-tv-bloco-midia" src="' +
          esc(resolveMidia(ctx.base || '', ctx.imagemPadrao)) + '" alt="' + esc(b.titulo || 'Imagem padrão') + '">';
      } else if (!b.midia_url) {
        dentro = '<div class="pm-tv-bloco-texto">Imagem/vídeo<br>' +
          '<span class="pm-tv-bloco-rotulo">informe a URL ou envie o arquivo</span></div>';
      } else if (/\.(mp4|webm|mov)(\?|$)/i.test(b.midia_url)) {
        dentro = '<video class="pm-tv-bloco-midia" src="' +
          esc(resolveMidia(ctx.base || '', b.midia_url)) +
          '" muted autoplay loop playsinline></video>';
      } else {
        dentro = '<img class="pm-tv-bloco-midia" src="' +
          esc(resolveMidia(ctx.base || '', b.midia_url)) + '" alt="' + esc(b.titulo || '') + '"' +
          (ctx.imagemPadrao ? ' data-midia-fallback="' + esc(resolveMidia(ctx.base || '', ctx.imagemPadrao)) + '"' : '') + '>';
      }
      if (b.titulo && b.midia_url) dentro += '<div class="pm-tv-bloco-texto">' + esc(b.titulo) + '</div>';
    } else { /* texto */
      dentro = (b.titulo ? '<div class="pm-tv-bloco-titulo">' + esc(b.titulo) + '</div>' : '') +
        (b.texto ? '<div class="pm-tv-bloco-texto">' + esc(b.texto) + '</div>' : '') +
        (!b.titulo && !b.texto ? '<div class="pm-tv-bloco-texto">Texto</div>' : '');
    }
    var tag = ctx.editavel
      ? '<span class="pm-tv-bloco-tag">' + esc(blocoNomes[b.tipo] || b.tipo) + '</span>' +
        '<span class="pm-tv-bloco-alca" data-alca="' + esc(b.id) + '" aria-hidden="true"></span>'
      : '';
    return '<div class="pm-tv-bloco' + (ctx.selecionado === b.id ? ' sel' : '') +
      '" data-tipo="' + esc(b.tipo) + '" data-bloco="' + esc(b.id) +
      '" data-alinhamento="' + esc(b.alinhamento || 'centro') + '"' +
      estilo + '>' + dentro + tag + '</div>';
  }
  function layoutHtml(layout, ctx) {
    if (!layout || !(layout.blocos || []).length) return '';
    return layout.blocos.slice().sort(function (a, b) { return (a.z || 0) - (b.z || 0); })
      .map(function (b) { return blocoHtml(b, ctx); }).join('');
  }
  /* v2.0.1 CONTENÇÃO DEFINITIVA: o palco é a caixa 16/9 dos widgets
   * (editor da campanha/layouts, prévia e exibição). A contenção é
   * reaplicada via CSSOM com prioridade "important" a cada desenho:
   * nem reset/utilities da base, nem CSS velho em cache/deploy
   * parcial, nem coordenada salva fora de 0-100% fazem widget vazar
   * sobre o admin (defeito real: "Bom dia!" gigante sobre o
   * cabeçalho). CSSOM é permitido pela CSP; atributo style= no HTML
   * continua proibido (zero style=). */
  function conterPalco(escopo) {
    if (!escopo || !escopo.classList || !escopo.style) return;
    var imp = function (prop, valor) {
      escopo.style.setProperty(prop, valor, 'important');
    };
    if (escopo.classList.contains('pm-tv-layout-palco') ||
        escopo.classList.contains('pm-tv-previa-palco')) {
      imp('position', 'relative'); imp('display', 'block');
      imp('aspect-ratio', '16 / 9'); imp('max-width', '100%');
      imp('min-height', '0'); imp('overflow', 'hidden');
      imp('isolation', 'isolate'); imp('contain', 'layout paint');
      imp('container-type', 'inline-size'); imp('box-sizing', 'border-box');
    } else if (escopo.classList.contains('pm-tv-layout-camada')) {
      imp('position', 'absolute'); imp('inset', '0');
      imp('overflow', 'hidden'); imp('isolation', 'isolate');
      imp('contain', 'layout paint'); imp('container-type', 'inline-size');
    } else if (escopo.id === 'pm-tv-tela') {
      imp('overflow', 'hidden'); imp('isolation', 'isolate');
      imp('container-type', 'inline-size');
    }
  }
  function limitarPct(valor, minimo, maximo, padrao) {
    var n = parseFloat(valor);
    if (isNaN(n)) n = padrao;
    return Math.max(minimo, Math.min(maximo, n));
  }
  /* v2.0.4 AUTOCHECAGEM DE LAYOUT (fail-safe): layout "do mesmo
   * jeito" após importar correção = arquivo velho em cache, deploy
   * só no catálogo ou deploy parcial — e ninguém sabia, porque não
   * havia selo nem verificação na tela. Agora o JS confere, a cada
   * desenho, o computed style do palco e a versão do HTML
   * (data-pm-layout) contra a do JS: se a contenção não estiver
   * aplicada, os widgets são OCULTADOS (nunca vazam sobre o admin)
   * e o alerta #pm-tv-layout-alerta + selo de versão dizem o passo
   * exato. Assets com ?v=filemtime impedem cache de arquivo velho
   * após reimplantar pelo Painel. */
  var versaoLayoutTv = 'tv-1.0.1'; // == versão do manifesto (mapos-module.json)
  var versaoTv = versaoLayoutTv.replace('tv-', '');
  var layoutAlertaMostrado = '';
  function mostrarAlertaLayout(texto) {
    /* v2.1.5: sem selo/aviso de layout na tela (pedido do Edgar);
     * a autochecagem segue silenciosa, só no console. */
    if (texto && layoutAlertaMostrado !== texto) {
      layoutAlertaMostrado = texto;
      try { console.warn('[TV] ' + texto); } catch (e) {}
    }
    if (!texto) layoutAlertaMostrado = '';
  }
  function verificarLayoutPalco(escopo) {
    if (!escopo || !escopo.classList) return true;
    if (!escopo.classList.contains('pm-tv-layout-palco') &&
        !escopo.classList.contains('pm-tv-previa-palco')) return true;
    var problemas = [];
    var raiz = document.querySelector('[data-pm-layout]');
    var versaoHtml = raiz ? (raiz.getAttribute('data-pm-layout') || '') : '';
    if (versaoHtml && versaoHtml !== versaoLayoutTv) {
      problemas.push('HTML ' + versaoHtml + ' × JS ' + versaoLayoutTv +
        ' (arquivos de versões diferentes na base)');
    }
    try {
      var cs = window.getComputedStyle(escopo);
      if (cs.position !== 'relative' && cs.position !== 'absolute') {
        problemas.push('palco sem posição (computed: ' + cs.position + ')');
      }
      if (cs.overflow !== 'hidden' && cs.overflow !== 'clip' &&
          cs.overflowX !== 'hidden' && cs.overflowX !== 'clip') {
        problemas.push('palco sem recorte (overflow: ' + cs.overflow + ')');
      }
    } catch (e) { /* sem computed: CSSOM já reaplicou a contenção */ }
    if (problemas.length) {
      escopo.classList.add('pm-tv-layout-quebrado');
      mostrarAlertaLayout('⚠ Layout da TV não aplicado nesta base (' +
        problemas.join('; ') + '). Os widgets foram ocultados para não ' +
        'vazar sobre a tela. No Painel Master, importe a TV v' + versaoTv + ' e, ' +
        'no modal, clique em "Aplicar nas bases marcadas" (não "Só no ' +
        'catálogo"); depois recarregue esta página com Ctrl+F5. O selo ' +
        'no topo deve mostrar "TV v' + versaoTv + ' · layout ' + versaoLayoutTv + ' · layout conferido ✓".');
      return false;
    }
    escopo.classList.remove('pm-tv-layout-quebrado');
    mostrarAlertaLayout('');
    return true;
  }
  /* Atualiza relógio/data de todos os blocos visíveis num escopo. */
  function tickBlocos(escopo) {
    if (!escopo) return;
    conterPalco(escopo);
    /* Posição/tamanho/cor via CSSOM, sempre dentro do palco:
     * largura/altura 4-100%, x/y limitados para o bloco inteiro
     * caber (x+w<=100, y+h<=100), z até 30 (abaixo do overlay de
     * chamada/mensagem da exibição, z 40) e fonte 50-220%. */
    escopo.querySelectorAll('.pm-tv-bloco[data-x]').forEach(function (el) {
      var d = el.dataset;
      var w = limitarPct(d.w, 4, 100, 40);
      var h = limitarPct(d.h, 4, 100, 22);
      var x = limitarPct(d.x, 0, 100 - w, 0);
      var y = limitarPct(d.y, 0, 100 - h, 0);
      var imp = function (prop, valor) {
        el.style.setProperty(prop, valor, 'important');
      };
      imp('position', 'absolute'); imp('overflow', 'hidden');
      imp('box-sizing', 'border-box'); imp('margin', '0');
      imp('max-width', '100%'); imp('max-height', '100%');
      imp('left', x + '%'); imp('top', y + '%');
      imp('width', w + '%'); imp('height', h + '%');
      imp('z-index', String(Math.round(limitarPct(d.z, 0, 30, 0))));
      el.style.setProperty('--pm-fonte',
        String(limitarPct(d.fonte, 0.5, 2.2, 1)));
      if (d.corFundo) el.style.background = d.corFundo;
      if (d.corTexto) el.style.color = d.corTexto;
    });
    escopo.querySelectorAll('.pm-tv-bloco-relogio').forEach(function (el) {
      el.textContent = horaTexto();
    });
    escopo.querySelectorAll('.pm-tv-bloco-data').forEach(function (el) {
      el.textContent = dataTexto();
    });
    escopo.querySelectorAll('[data-saudacao-auto="1"]').forEach(function (el) {
      /* Mantém o sufixo (empresa) e troca só a saudação do horário. */
      el.textContent = el.textContent.replace(/^(Bom dia|Boa tarde|Boa noite)/, saudacaoTexto());
    });
    verificarLayoutPalco(escopo);
  }

  /* ===== Gerador de sons da comunicação (WebAudio, sem arquivo) =====
   * Fonte ÚNICA dos padrões sino/campainha/alerta/suave: a exibição
   * real (chamada/mensagem na TV) e as prévias "ouvir o som" das
   * configurações/admin tocam exatamente o mesmo som — prévia com
   * gerador paralelo divergiria do que a TV toca. Volume em % (0-100)
   * vira ganho com a mesma escala da exibição (pct/100 * 0.5). */
  var somOpcoes = [
    { value: 'sino', label: 'Sino' },
    { value: 'campainha', label: 'Campainha' },
    { value: 'alerta', label: 'Alerta' },
    { value: 'suave', label: 'Suave' }
  ];
  var somAudioCtx = null;
  function somGarantirAudio() {
    try {
      if (!somAudioCtx) {
        var AC = window.AudioContext || window.webkitAudioContext;
        if (!AC) return null;
        somAudioCtx = new AC();
      }
      if (somAudioCtx.state === 'suspended') {
        var promessa = somAudioCtx.resume();
        if (promessa && promessa.catch) promessa.catch(function () {});
      }
      return somAudioCtx;
    } catch (e) { return null; }
  }
  function somNota(freq, inicio, duracao, tipoOnda, volume) {
    if (!somAudioCtx) return;
    var osc = somAudioCtx.createOscillator();
    var ganho = somAudioCtx.createGain();
    osc.type = tipoOnda;
    osc.frequency.value = freq;
    var t = somAudioCtx.currentTime + inicio;
    ganho.gain.setValueAtTime(0.0001, t);
    ganho.gain.exponentialRampToValueAtTime(Math.max(0.0002, volume), t + 0.02);
    ganho.gain.exponentialRampToValueAtTime(0.0001, t + duracao);
    osc.connect(ganho);
    ganho.connect(somAudioCtx.destination);
    osc.start(t);
    osc.stop(t + duracao + 0.05);
  }
  /* Toca um ciclo do padrão; devolve a duração do ciclo em ms. */
  function somPadrao(nome, volume) {
    if (nome === 'campainha') {
      for (var i = 0; i < 8; i++) {
        somNota(i % 2 ? 1318 : 1046, i * 0.16, 0.15, 'triangle', volume);
      }
      return 1500;
    }
    if (nome === 'alerta') {
      for (var j = 0; j < 3; j++) somNota(880, j * 0.32, 0.24, 'sawtooth', volume * 0.7);
      return 1100;
    }
    if (nome === 'suave') {
      somNota(660, 0, 0.5, 'sine', volume * 0.8);
      somNota(880, 0.28, 0.7, 'sine', volume * 0.8);
      return 1100;
    }
    /* sino (padrão): duas batidas com harmônico */
    [0, 0.55].forEach(function (inicio) {
      somNota(1568, inicio, 0.9, 'sine', volume);
      somNota(2093, inicio, 0.6, 'sine', volume * 0.45);
    });
    return 1600;
  }
  /* Prévia de um som no volume informado (%): um ciclo, sem repetir.
   * Devolve {ok, motivo?, volume} — motivo 'sem-som' (opção nenhum),
   * 'volume-zero' ou 'sem-webaudio' para a tela explicar sem fingir
   * que tocou. O clique é o gesto que libera o áudio no navegador. */
  function tocarPreviaSom(nome, volumePct) {
    var pct = parseFloat(String(volumePct == null ? '80' : volumePct).replace(',', '.'));
    pct = isNaN(pct) ? 80 : Math.max(0, Math.min(100, pct));
    if (nome === 'nenhum') return { ok: false, motivo: 'sem-som', volume: pct };
    if (pct <= 0) return { ok: false, motivo: 'volume-zero', volume: pct };
    var ctx = somGarantirAudio();
    if (!ctx) return { ok: false, motivo: 'sem-webaudio', volume: pct };
    var tocar = function () { somPadrao(nome, pct / 100 * 0.5); };
    if (ctx.state === 'suspended' && ctx.resume) {
      var promessa = ctx.resume();
      if (promessa && promessa.then) {
        promessa.then(tocar, function () { /* segurado: status avisa */ });
        return { ok: true, aguardando: true, volume: pct };
      }
    }
    tocar();
    return { ok: true, volume: pct };
  }
  function somRotulo(nome) {
    for (var i = 0; i < somOpcoes.length; i++) {
      if (somOpcoes[i].value === nome) return somOpcoes[i].label;
    }
    return nome === 'nenhum' ? 'Sem som' : String(nome || '');
  }
  /* Status honesto da prévia (central e admin compartilham). */
  function somPreviaStatus(resultado, nome) {
    if (resultado.ok) {
      return 'Tocando ' + somRotulo(nome) + ' no volume ' +
        Math.round(resultado.volume) + '%' +
        (resultado.aguardando
          ? ' (liberando o áudio deste navegador… se não ouvir, toque de novo).'
          : '.') +
        ' A prévia não altera a escolha — selecione o som no campo para valer.';
    }
    if (resultado.motivo === 'volume-zero') {
      return 'Volume em 0%: nada para ouvir. Aumente o volume e toque de novo.';
    }
    if (resultado.motivo === 'sem-som') {
      return '“Sem som” não tem o que ouvir.';
    }
    return 'Este navegador não gerou o som (WebAudio indisponível ou bloqueado). ' +
      'Toque na tela e tente de novo; na TV o som depende do aparelho.';
  }

  /* ===== v2.0.1: demonstração da voz nas configurações =====
   * Extras -> Configurações do Painel -> TV Corporativa: as seções
   * "Chamadas do caixa" e "Chamada de supervisor" declaram
   * centralPreview no manifesto e a central carrega este asset; aqui
   * nasce o botão "Ouvir demonstração" com frase editável, lendo
   * voz/velocidade/volume dos campos cfg[...] da própria seção
   * (vale o valor na tela, mesmo antes de salvar). A voz é a do
   * navegador/aparelho atual (speechSynthesis pt-BR) — a TV pode
   * ter outra instalada; a frase de exemplo não é salva. Botões
   * type=button: a prévia mora dentro do formulário da seção e
   * nunca o envia. Zero style=/script inline. */
  var vozDemoContextos = {
    chamada: {
      volume: 'chamada_volume', velocidade: 'chamada_voz_velocidade',
      nome: 'chamada_voz_nome', repetir: 'chamada_voz_repetir',
      ativa: { cliente: 'chamada_voz_ativa', mensagem: 'mensagem_voz_ativa' },
      frases: {
        cliente: 'Maria, por favor, dirija-se ao Caixa 2. Obrigado!',
        mensagem: 'Atenção, equipe: reunião hoje às dezoito horas no estoque. Obrigado!'
      }
    },
    supervisor: {
      volume: 'solicitacao_volume', velocidade: 'solicitacao_voz_velocidade',
      nome: 'solicitacao_voz_nome', repetir: 'solicitacao_voz_repetir',
      ativa: { supervisor: 'solicitacao_voz_ativa' },
      frases: {
        supervisor: 'Caixa 2 chamando o supervisor. Troco, por favor.'
      }
    }
  };
  function vozDemoCampoCfg(chave) {
    var els = document.querySelectorAll('[name="cfg[' + chave + ']"]');
    for (var i = 0; i < els.length; i++) {
      if (els[i].type !== 'hidden') return els[i];
    }
    return els[0] || null;
  }
  function vozDemoValorCfg(chave, padrao) {
    var el = vozDemoCampoCfg(chave);
    if (!el) return padrao;
    if (el.type === 'checkbox') return !!el.checked;
    return el.value;
  }
  function vozDemoMelhorVoz(nome) {
    if (!window.speechSynthesis) return null;
    var vozes = speechSynthesis.getVoices() || [];
    if (nome) {
      var exata = vozes.filter(function (v) { return v.name === nome; })[0];
      if (exata) return exata;
    }
    return vozes.filter(function (v) {
      return /^pt[-_]BR/i.test(v.lang || '');
    })[0] || vozes.filter(function (v) {
      return /^pt/i.test(v.lang || '');
    })[0] || null;
  }
  function montarVozDemo(caixa) {
    if (!caixa || caixa.dataset.pmVozDemoPronta) return;
    var raiz = caixa.closest ? caixa.closest('[data-pagina="central-voz"]') : null;
    var contextoNome = (raiz && raiz.dataset.contexto) || caixa.dataset.contexto || 'chamada';
    var ctx = vozDemoContextos[contextoNome] || vozDemoContextos.chamada;
    var tipos = Object.keys(ctx.frases);
    caixa.dataset.pmVozDemoPronta = '1';
    caixa.innerHTML =
      '<div class="pm-tv-voz-demo">' +
      '<div class="pm-tv-grid">' +
      (tipos.length > 1
        ? '<div><label for="pm-tv-voz-demo-tipo-' + esc(contextoNome) + '">Demonstrar</label>' +
          '<select id="pm-tv-voz-demo-tipo-' + esc(contextoNome) + '">' +
          '<option value="cliente">Chamada de cliente (frase educada)</option>' +
          '<option value="mensagem">Mensagem do administrador</option></select></div>'
        : '') +
      '<div><label for="pm-tv-voz-demo-voz-' + esc(contextoNome) + '">Voz deste navegador (pt-BR)</label>' +
      '<select id="pm-tv-voz-demo-voz-' + esc(contextoNome) + '">' +
      '<option value="">Carregando vozes…</option></select></div>' +
      '</div>' +
      '<div><label for="pm-tv-voz-demo-frase-' + esc(contextoNome) + '">Frase de exemplo (editável, não é salva)</label>' +
      '<textarea id="pm-tv-voz-demo-frase-' + esc(contextoNome) + '" rows="2" maxlength="300"></textarea></div>' +
      '<div class="pm-tv-actions">' +
      '<button type="button" class="pm-tv-btn pm-tv-btn-primary" id="pm-tv-voz-demo-ouvir-' +
        esc(contextoNome) + '">▶ Ouvir demonstração da voz</button>' +
      '<button type="button" class="pm-tv-btn" id="pm-tv-voz-demo-parar-' +
        esc(contextoNome) + '">Parar</button>' +
      '<span class="pm-tv-muted" id="pm-tv-voz-demo-status-' + esc(contextoNome) +
        '" aria-live="polite"></span>' +
      '</div>' +
      '<p class="pm-tv-muted pm-tv-muted-margem-cima" id="pm-tv-voz-demo-resumo-' +
        esc(contextoNome) + '"></p>' +
      '</div>';
    var selTipo = document.getElementById('pm-tv-voz-demo-tipo-' + contextoNome);
    var selVoz = document.getElementById('pm-tv-voz-demo-voz-' + contextoNome);
    var campoFrase = document.getElementById('pm-tv-voz-demo-frase-' + contextoNome);
    var btnOuvir = document.getElementById('pm-tv-voz-demo-ouvir-' + contextoNome);
    var btnParar = document.getElementById('pm-tv-voz-demo-parar-' + contextoNome);
    var status = document.getElementById('pm-tv-voz-demo-status-' + contextoNome);
    var resumo = document.getElementById('pm-tv-voz-demo-resumo-' + contextoNome);
    var tipoAtual = tipos[0];
    campoFrase.value = ctx.frases[tipoAtual];
    function configAtual() {
      var vel = parseFloat(String(vozDemoValorCfg(ctx.velocidade, '1')).replace(',', '.'));
      var vol = parseFloat(String(vozDemoValorCfg(ctx.volume, '80')).replace(',', '.'));
      var ativaBruta = vozDemoValorCfg(ctx.ativa[tipoAtual], true);
      return {
        velocidade: isNaN(vel) ? 1 : Math.max(0.5, Math.min(2, vel)),
        volume: isNaN(vol) ? 80 : Math.max(0, Math.min(100, vol)),
        nome: String(vozDemoValorCfg(ctx.nome, '') || '').trim(),
        ativa: ativaBruta === true || ativaBruta === '1' || ativaBruta === 1 ||
          ativaBruta === 'true',
        repetir: vozDemoValorCfg(ctx.repetir, '1')
      };
    }
    function atualizarResumo() {
      var c = configAtual();
      resumo.textContent = 'Como será dito: voz ' +
        (selVoz.value ? '"' + selVoz.value + '"' :
          (c.nome ? '"' + c.nome + '" (configurada)' : 'melhor pt-BR do aparelho')) +
        ' · velocidade ' + String(c.velocidade).replace('.', ',') + '×' +
        ' · volume ' + Math.round(c.volume) + '%' +
        ' · fala ' + (c.ativa ? 'ligada' : 'DESLIGADA nesta configuração ' +
          '(a demonstração toca mesmo assim, para testar)') +
        ' · repete ' + c.repetir + '× na chamada/mensagem real.';
    }
    function listarVozesDemo() {
      var escolhida = selVoz.value;
      if (!window.speechSynthesis) {
        selVoz.innerHTML = '<option value="">Este navegador não tem voz sintetizada</option>';
        btnOuvir.disabled = true;
        status.textContent = 'Sem speechSynthesis neste navegador: teste numa TV/navegador com voz pt-BR.';
        atualizarResumo();
        return;
      }
      var vozes = (speechSynthesis.getVoices() || []).filter(function (v) {
        return /^pt/i.test(v.lang || '');
      });
      var configurada = configAtual().nome;
      var opcoes = vozes.map(function (v) {
        return '<option value="' + esc(v.name) + '">' + esc(v.name) +
          ' (' + esc(v.lang) + ')</option>';
      });
      if (configurada && !vozes.some(function (v) { return v.name === configurada; })) {
        opcoes.unshift('<option value="' + esc(configurada) + '">' + esc(configurada) +
          ' (configurada; não instalada neste navegador — usa a melhor pt-BR)</option>');
      }
      selVoz.innerHTML = opcoes.length ? opcoes.join('')
        : '<option value="">Nenhuma voz em português neste navegador</option>';
      selVoz.value = escolhida || configurada ||
        (vozDemoMelhorVoz('') || {}).name || '';
      atualizarResumo();
    }
    if (selTipo) selTipo.addEventListener('change', function () {
      if (campoFrase.value === ctx.frases[tipoAtual]) {
        campoFrase.value = ctx.frases[selTipo.value];
      }
      tipoAtual = selTipo.value;
      atualizarResumo();
    });
    selVoz.addEventListener('change', atualizarResumo);
    [ctx.volume, ctx.velocidade, ctx.nome, ctx.repetir].concat(
      Object.keys(ctx.ativa).map(function (k) { return ctx.ativa[k]; })
    ).forEach(function (chave) {
      var el = vozDemoCampoCfg(chave);
      if (el) {
        el.addEventListener('input', atualizarResumo);
        el.addEventListener('change', function () {
          if (chave === ctx.nome) listarVozesDemo(); else atualizarResumo();
        });
      }
    });
    btnOuvir.addEventListener('click', function () {
      if (!window.speechSynthesis) {
        status.textContent = 'Este navegador não tem voz sintetizada (speechSynthesis).';
        return;
      }
      var c = configAtual();
      var frase = campoFrase.value.trim() || ctx.frases[tipoAtual];
      var fala = new SpeechSynthesisUtterance(frase);
      fala.lang = 'pt-BR';
      var voz = vozDemoMelhorVoz(selVoz.value || c.nome);
      if (voz) fala.voice = voz;
      fala.rate = c.velocidade;
      fala.volume = c.volume / 100;
      fala.onstart = function () {
        status.textContent = 'Falando' + (voz ? ' com "' + voz.name + '"' : '') + '…';
      };
      fala.onend = function () { status.textContent = 'Demonstração terminou.'; };
      fala.onerror = function (ev) {
        status.textContent = 'A voz não tocou (' + ((ev && ev.error) || 'erro') +
          '). Toque na tela e tente de novo; confira se há voz pt-BR instalada.';
      };
      speechSynthesis.cancel();
      speechSynthesis.speak(fala);
      status.textContent = 'Preparando a voz…';
    });
    btnParar.addEventListener('click', function () {
      if (window.speechSynthesis) speechSynthesis.cancel();
      status.textContent = 'Demonstração parada.';
    });
    listarVozesDemo();
    if (window.speechSynthesis && speechSynthesis.addEventListener) {
      speechSynthesis.addEventListener('voiceschanged', listarVozesDemo);
    }
  }
  document.querySelectorAll(
    '#pm-tv-voz-demo-chamada, #pm-tv-voz-demo-supervisor, [data-pm-voz-demo]'
  ).forEach(montarVozDemo);

  /* ===== v2.0.2: ouvir os sons nas configurações =====
   * Mesmo padrão da demonstração da voz: centralPreview nas seções
   * "Chamadas do caixa" (chamada/mensagem) e "Chamada de supervisor"
   * monta um botão de prévia por opção de som (sino, campainha,
   * alerta, suave), tocando um ciclo com o MESMO gerador da exibição
   * e o volume do campo cfg[...] da seção (vale antes de salvar).
   * O botão do som atualmente selecionado fica destacado. Botões
   * type=button: a prévia mora dentro do formulário da seção e
   * nunca o envia; ouvir não muda a seleção. Zero style=/inline. */
  var somDemoContextos = {
    chamada: { som: 'chamada_som', volume: 'chamada_volume' },
    supervisor: { som: 'solicitacao_som', volume: 'solicitacao_volume' }
  };
  function montarSomDemo(caixa) {
    if (!caixa || caixa.dataset.pmSomDemoPronta) return;
    var raiz = caixa.closest ? caixa.closest('[data-pagina="central-som"]') : null;
    var contextoNome = (raiz && raiz.dataset.contexto) || caixa.dataset.contexto || 'chamada';
    var ctx = somDemoContextos[contextoNome] || somDemoContextos.chamada;
    caixa.dataset.pmSomDemoPronta = '1';
    caixa.innerHTML =
      '<div class="pm-tv-som-demo">' +
      '<div class="pm-tv-actions">' +
      somOpcoes.map(function (op) {
        return '<button type="button" class="pm-tv-btn" data-pm-som-previa="' +
          esc(op.value) + '" aria-pressed="false" aria-label="Ouvir o som ' +
          esc(op.label) + '">▶ ' + esc(op.label) + '</button>';
      }).join('') +
      '<span class="pm-tv-muted" id="pm-tv-som-demo-status-' + esc(contextoNome) +
        '" aria-live="polite"></span>' +
      '</div>' +
      '<p class="pm-tv-muted pm-tv-muted-sem-margem" id="pm-tv-som-demo-resumo-' +
        esc(contextoNome) + '"></p>' +
      '</div>';
    var status = document.getElementById('pm-tv-som-demo-status-' + contextoNome);
    var resumo = document.getElementById('pm-tv-som-demo-resumo-' + contextoNome);
    var botoes = caixa.querySelectorAll('[data-pm-som-previa]');
    function volumeAtual() {
      var vol = parseFloat(String(vozDemoValorCfg(ctx.volume, '80')).replace(',', '.'));
      return isNaN(vol) ? 80 : Math.max(0, Math.min(100, vol));
    }
    function atualizarResumo() {
      var selecionado = String(vozDemoValorCfg(ctx.som, '') || '');
      botoes.forEach(function (btn) {
        var ativo = btn.dataset.pmSomPrevia === selecionado;
        btn.classList.toggle('pm-tv-som-selecionado', ativo);
        btn.setAttribute('aria-pressed', ativo ? 'true' : 'false');
      });
      resumo.textContent = 'Selecionado no campo acima: ' +
        (selecionado ? somRotulo(selecionado) : 'padrão') +
        ' · volume ' + Math.round(volumeAtual()) + '%' +
        (volumeAtual() <= 0 ? ' (mudo: a prévia e a TV não tocam)' : '') + '.';
    }
    botoes.forEach(function (btn) {
      btn.addEventListener('click', function () {
        var nome = btn.dataset.pmSomPrevia;
        status.textContent = somPreviaStatus(tocarPreviaSom(nome, volumeAtual()), nome);
      });
    });
    [ctx.som, ctx.volume].forEach(function (chave) {
      var el = vozDemoCampoCfg(chave);
      if (el) {
        el.addEventListener('input', atualizarResumo);
        el.addEventListener('change', atualizarResumo);
      }
    });
    atualizarResumo();
  }
  document.querySelectorAll(
    '#pm-tv-som-demo-chamada, #pm-tv-som-demo-supervisor, [data-pm-som-demo]'
  ).forEach(montarSomDemo);

  /* ================= Admin ================= */
  var app = document.getElementById('pm-tv-app');
  if (app && app.dataset.modo === 'admin') {
    /* v2.1.5: JS rodou — some o alerta "JS nao carregou" e confere a
     * ESTRUTURA (causa raiz do defeito: </div> excedente fechava o
     * #pm-tv-app e as secoes seguintes ficavam fora do CSS/JS).
     * Secao fora do wrapper ou layout divergente = alerta visivel
     * com o passo, nunca tela muda/sem formatacao. */
    var jsAlerta = document.getElementById('pm-tv-js-alerta');
    if (jsAlerta) jsAlerta.hidden = true;
    (function conferirEstruturaAdmin() {
      var problemas = [];
      var versaoHtml = app.getAttribute('data-pm-layout') || '';
      if (versaoHtml && versaoHtml !== versaoLayoutTv) {
        problemas.push('HTML ' + versaoHtml + ' × JS ' + versaoLayoutTv +
          ' (arquivos de versões diferentes na base)');
      }
      document.querySelectorAll('.pm-tv-secao').forEach(function (secao) {
        if (!app.contains(secao)) {
          problemas.push('seção "' + (secao.dataset.secao || '?') +
            '" fora do contêiner do módulo (HTML quebrado)');
        }
      });
      try {
        var abas = app.querySelector('.pm-tv-abas');
        if (abas && window.getComputedStyle(abas).display !== 'grid') {
          problemas.push('abas sem a grade do layout (CSS não aplicado)');
        }
      } catch (e) { /* sem computed: estrutura ja conferida */ }
      if (problemas.length) {
        mostrarAlertaLayout('⚠ Layout da TV não aplicado nesta base (' +
          problemas.join('; ') + '). No Painel Master, importe a TV ' +
          'v' + versaoTv + ' e, no modal, clique em "Aplicar nas bases marcadas" ' +
          '(não "Só no catálogo"); depois recarregue esta página com ' +
          'Ctrl+F5. O selo no topo deve mostrar "TV v' + versaoTv + ' · layout ' +
          versaoLayoutTv + ' · layout conferido ✓".');
      } else {
        mostrarAlertaLayout('');
      }
    })();
    var csrfName = app.dataset.csrfName || '';
    var csrfHash = app.dataset.csrfHash || '';
    var baseUrl = app.dataset.baseUrl || '';
    var estado = { playlists: [], campanhas: [], grupos: [], dispositivos: [], layouts: [], config: {}, midia: {} };
    try {
      estado = JSON.parse(document.getElementById('pm-tv-dados').textContent) || estado;
    } catch (e) { /* estado vazio: ajax_estado recarrega */ }
    var feedback = document.getElementById('pm-tv-feedback');
    var cardsAbertos = {};
    function btnExpandir(chave) {
      var aberto = !!cardsAbertos[chave];
      return '<button type="button" class="pm-tv-card-chevron" data-expandir-card="' +
        chave + '" aria-expanded="' + (aberto ? 'true' : 'false') +
        '" aria-label="Expandir ou ocultar detalhes" title="Expandir / ocultar">' +
        '<span aria-hidden="true">⌄</span></button>';
    }
    function detalhesCard(chave, html) {
      return '<div class="pm-tv-card-detalhes" data-card-detalhes="' + chave + '"' +
        (cardsAbertos[chave] ? '' : ' hidden') + '>' + html + '</div>';
    }

    function msg(texto, tipo) {
      if (!feedback) return;
      feedback.hidden = !texto;
      feedback.className = 'pm-tv-alert pm-tv-alert-' + (tipo || 'ok');
      feedback.textContent = texto || '';
      if (texto) feedback.scrollIntoView({ block: 'nearest' });
    }
    /* CSRF serializado (guia itens 58/60): a base regenera o token a
     * cada POST; fila única, parse seguro e, num 403 sem JSON, renova
     * o token pela rota de estado e repete uma vez. */
    var filaPost = Promise.resolve();
    function lerJson(r) {
      return r.text().then(function (txt) {
        var j = null;
        try { j = JSON.parse(txt); } catch (e) { /* 403 HTML etc. */ }
        if (j && j.csrf_hash) csrfHash = j.csrf_hash;
        return { status: r.status, json: j };
      });
    }
    function postUmaVez(url, payload) {
      var fd = new FormData();
      fd.append(csrfName, csrfHash);
      fd.append('payload', JSON.stringify(payload || {}));
      return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin' }).then(lerJson);
    }
    function post(url, payload) {
      var executar = function () {
        return postUmaVez(url, payload).then(function (res) {
          if (res.json) {
            if (!res.json.ok) throw new Error(res.json.error || 'Falha na comunicação com o Painel.');
            return res.json.data || {};
          }
          /* Sem JSON (token velho/sessão): renova e repete uma vez. */
          return fetch(app.dataset.urlEstado, { credentials: 'same-origin' })
            .then(lerJson)
            .then(function () { return postUmaVez(url, payload); })
            .then(function (res2) {
              if (!res2.json) {
                throw new Error('A base recusou o envio (HTTP ' + res2.status +
                  ', sem JSON — token/sessão/permissão). Recarregue a página e tente de novo.');
              }
              if (!res2.json.ok) throw new Error(res2.json.error || 'Falha na comunicação com o Painel.');
              return res2.json.data || {};
            });
        });
      };
      var resultado = filaPost.then(executar, executar);
      filaPost = resultado.then(function () {}, function () {});
      return resultado;
    }
    /* QR (blob) na MESMA fila serializada dos POSTs: fora da fila o
     * token CSRF regenerado derrubava o proximo envio (403). */
    function postQr(texto) {
      var executar = function () {
        var fd = new FormData();
        fd.append(csrfName, csrfHash);
        fd.append('payload', JSON.stringify({ texto: texto || '' }));
        return fetch(app.dataset.urlQr, { method: 'POST', body: fd, credentials: 'same-origin' })
          .then(function (resp) {
            var h = resp.headers.get('X-CSRF-Hash'); if (h) csrfHash = h;
            if ((resp.headers.get('Content-Type') || '').indexOf('image/') === 0) return resp.blob();
            return resp.json().then(function (jj) {
              if (jj && jj.csrf_hash) csrfHash = jj.csrf_hash;
              throw new Error((jj && jj.error) || 'QR indisponível nesta base; use o código/URL.');
            });
          });
      };
      var resultado = filaPost.then(executar, executar);
      filaPost = resultado.then(function () {}, function () {});
      return resultado;
    }
    function get(url) {
      return fetch(url, { credentials: 'same-origin' }).then(lerJson)
        .then(function (res) {
          if (!res.json) throw new Error('Resposta inválida da base (HTTP ' + res.status + '). Recarregue a página.');
          if (!res.json.ok) throw new Error(res.json.error || 'Falha na comunicação com o Painel.');
          return res.json.data || {};
        });
    }
    function recarregar() {
      return get(app.dataset.urlEstado).then(function (d) {
        estado = d; render(); preencherSelectPlaylists(); renderExtra();
        if (typeof layRenderLista === 'function') layRenderLista();
        renderResumo(); wizPreencherExistentes();
      });
    }
    var diasNomes = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
    var tipoNomes = { imagem: 'Imagem', video: 'Vídeo', texto: 'Texto', relogio: 'Relógio', promocao: 'Promoção' };
    function destinoTexto(p) {
      if (p.destino === 'caixa') return 'Caixa #' + (p.caixa_id || '?');
      if (p.destino === 'terminal') return 'Terminal #' + (p.terminal_id || '?');
      return 'Todos';
    }
    function agendaTexto(p) {
      var partes = [];
      if (p.dias && p.dias.length) partes.push(p.dias.map(function (d) { return diasNomes[d]; }).join(', '));
      if (p.hora_inicio || p.hora_fim) partes.push((p.hora_inicio || '00:00') + '–' + (p.hora_fim || '23:59'));
      return partes.length ? partes.join(' · ') : 'Sempre';
    }
    function render() {
      var lista = document.getElementById('pm-tv-lista');
      if (!lista) return;
      if (!estado.playlists || !estado.playlists.length) {
        lista.innerHTML = '<p class="pm-tv-muted">Nenhuma playlist ainda. Crie a primeira no formulário acima e adicione itens.</p>';
        return;
      }
      lista.innerHTML = estado.playlists.map(function (p) {
        var itens = (p.itens || []).map(function (it) {
          var thumb = '';
          if (it.midia_url && it.tipo === 'imagem') thumb = '<img src="' + esc(resolveMidia(baseUrl, it.midia_url)) + '" alt="" loading="lazy">';
          if (it.midia_url && it.tipo === 'video') thumb = '<video src="' + esc(resolveMidia(baseUrl, it.midia_url)) + '" muted preload="metadata"></video>';
          return '<div class="pm-tv-item">' + thumb +
            '<div class="pm-tv-item-info"><strong>' + esc(it.titulo || tipoNomes[it.tipo] || it.tipo) + '</strong>' +
            ' <span class="pm-tv-selo">' + esc(tipoNomes[it.tipo] || it.tipo) + '</span>' +
            (it.ativo ? '' : ' <span class="pm-tv-selo pm-tv-selo-off">Inativo</span>') +
            '<br><span class="pm-tv-muted">Ordem ' + esc(it.ordem) + ' · ' + esc(it.duracao_segundos) + 's' +
            (it.texto ? ' · ' + esc(it.texto) : '') + (it.midia_url ? ' · ' + esc(it.midia_url) : '') + '</span></div>' +
            '<div class="pm-tv-item-acoes">' +
            '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-editar-item="' + it.id + '" data-playlist="' + p.id + '">Editar</button>' +
            '<button type="button" class="pm-tv-btn pm-tv-btn-sm pm-tv-btn-danger" data-excluir-item="' + it.id + '">Excluir</button>' +
            '</div></div>';
        }).join('');
        return '<div class="pm-tv-playlist"><div class="pm-tv-playlist-topo">' +
          '<div><span class="pm-tv-playlist-nome">' + esc(p.nome) + '</span>' +
          (p.ativa ? '<span class="pm-tv-selo">Ativa</span>' : '<span class="pm-tv-selo pm-tv-selo-off">Inativa</span>') +
          '<br><span class="pm-tv-muted">' + esc(destinoTexto(p)) + ' · ' + esc(agendaTexto(p)) +
          ' · fundo ' + esc((p.fundo || {}).tipo || 'gradiente') + ' · ' + (p.itens || []).length + ' item(ns)</span></div>' +
          '<div class="pm-tv-item-acoes">' +
          '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-editar-playlist="' + p.id + '">Editar</button>' +
          '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-novo-item="' + p.id + '">+ Item</button>' +
          '<button type="button" class="pm-tv-btn pm-tv-btn-sm pm-tv-btn-danger" data-excluir-playlist="' + p.id + '">Excluir</button>' +
          '</div></div>' +
          (itens ? '<details class="pm-tv-itens-det"><summary>Itens (' + (p.itens || []).length + ') — toque para abrir</summary><div class="pm-tv-itens">' + itens + '</div></details>' : '<p class="pm-tv-muted">Sem itens — adicione imagem, vídeo, texto, relógio ou promoção.</p>') +
          '</div>';
      }).join('');
    }
    function preencherSelectPlaylists(selecionada) {
      var sel = document.getElementById('pm-tv-item-playlist');
      if (!sel) return;
      var atual = selecionada || sel.value;
      sel.innerHTML = (estado.playlists || []).map(function (p) {
        return '<option value="' + p.id + '">' + esc(p.nome) + '</option>';
      }).join('');
      if (atual) sel.value = atual;
    }
    function campo(id) { return document.getElementById(id); }
    function limparPlaylist() {
      campo('pm-tv-pl-id').value = ''; campo('pm-tv-pl-nome').value = '';
      campo('pm-tv-pl-ativa').checked = true; campo('pm-tv-pl-destino').value = 'todos';
      campo('pm-tv-pl-caixa').value = ''; campo('pm-tv-pl-terminal').value = '';
      campo('pm-tv-pl-fundo-tipo').value = 'gradiente';
      campo('pm-tv-pl-cor').value = '#1e1b4b'; campo('pm-tv-pl-cor2').value = '#db2777';
      campo('pm-tv-pl-imagem').value = '';
      campo('pm-tv-pl-hora-inicio').value = ''; campo('pm-tv-pl-hora-fim').value = '';
      campo('pm-tv-pl-dias').querySelectorAll('input').forEach(function (c) { c.checked = false; });
    }
    function editarPlaylist(id) {
      var p = (estado.playlists || []).filter(function (x) { return x.id === id; })[0];
      if (!p) return;
      limparPlaylist();
      campo('pm-tv-pl-id').value = p.id; campo('pm-tv-pl-nome').value = p.nome || '';
      campo('pm-tv-pl-ativa').checked = !!p.ativa;
      campo('pm-tv-pl-destino').value = p.destino || 'todos';
      campo('pm-tv-pl-caixa').value = p.caixa_id || '';
      campo('pm-tv-pl-terminal').value = p.terminal_id || '';
      var f = p.fundo || {};
      campo('pm-tv-pl-fundo-tipo').value = f.tipo || 'gradiente';
      if (f.cor) campo('pm-tv-pl-cor').value = f.cor;
      if (f.cor2) campo('pm-tv-pl-cor2').value = f.cor2;
      campo('pm-tv-pl-imagem').value = f.imagem_url || '';
      campo('pm-tv-pl-hora-inicio').value = p.hora_inicio || '';
      campo('pm-tv-pl-hora-fim').value = p.hora_fim || '';
      (p.dias || []).forEach(function (d) {
        var c = campo('pm-tv-pl-dias').querySelector('input[value="' + d + '"]');
        if (c) c.checked = true;
      });
      campo('pm-tv-pl-nome').scrollIntoView({ block: 'center' });
      campo('pm-tv-pl-nome').focus();
    }
    function limparItem(playlistId) {
      campo('pm-tv-item-id').value = '';
      if (playlistId) preencherSelectPlaylists(playlistId);
      campo('pm-tv-item-tipo').value = 'texto';
      campo('pm-tv-item-titulo').value = ''; campo('pm-tv-item-texto').value = '';
      campo('pm-tv-item-midia').value = '';
      campo('pm-tv-item-duracao').value = (estado.config || {}).duracao_padrao_segundos || 10;
      campo('pm-tv-item-ordem').value = 0; campo('pm-tv-item-ativo').checked = true;
    }
    function editarItem(playlistId, itemId) {
      var p = (estado.playlists || []).filter(function (x) { return x.id === playlistId; })[0];
      var it = p && (p.itens || []).filter(function (x) { return x.id === itemId; })[0];
      if (!it) return;
      limparItem(playlistId);
      campo('pm-tv-item-id').value = it.id;
      campo('pm-tv-item-tipo').value = it.tipo || 'texto';
      campo('pm-tv-item-titulo').value = it.titulo || '';
      campo('pm-tv-item-texto').value = it.texto || '';
      campo('pm-tv-item-midia').value = it.midia_url || '';
      campo('pm-tv-item-duracao').value = it.duracao_segundos || 10;
      campo('pm-tv-item-ordem').value = it.ordem || 0;
      campo('pm-tv-item-ativo').checked = !!it.ativo;
      campo('pm-tv-item-titulo').scrollIntoView({ block: 'center' });
      campo('pm-tv-item-titulo').focus();
    }

    campo('pm-tv-btn-salvar-playlist').addEventListener('click', function () {
      var dias = [];
      campo('pm-tv-pl-dias').querySelectorAll('input:checked').forEach(function (c) { dias.push(parseInt(c.value, 10)); });
      var payload = {
        id: parseInt(campo('pm-tv-pl-id').value, 10) || 0,
        nome: campo('pm-tv-pl-nome').value.trim(),
        ativa: campo('pm-tv-pl-ativa').checked,
        destino: campo('pm-tv-pl-destino').value,
        caixa_id: parseInt(campo('pm-tv-pl-caixa').value, 10) || null,
        terminal_id: parseInt(campo('pm-tv-pl-terminal').value, 10) || null,
        fundo: {
          tipo: campo('pm-tv-pl-fundo-tipo').value,
          cor: campo('pm-tv-pl-cor').value,
          cor2: campo('pm-tv-pl-cor2').value,
          imagem_url: campo('pm-tv-pl-imagem').value.trim()
        },
        dias: dias.length ? dias : null,
        hora_inicio: campo('pm-tv-pl-hora-inicio').value || null,
        hora_fim: campo('pm-tv-pl-hora-fim').value || null
      };
      post(app.dataset.urlPlaylistSalvar, payload).then(function () {
        msg('Playlist salva.', 'ok'); limparPlaylist(); return recarregar();
      }).catch(function (e) { msg(e.message, 'err'); });
    });
    campo('pm-tv-btn-nova-playlist').addEventListener('click', limparPlaylist);
    campo('pm-tv-btn-salvar-item').addEventListener('click', function () {
      var payload = {
        id: parseInt(campo('pm-tv-item-id').value, 10) || 0,
        playlist_id: parseInt(campo('pm-tv-item-playlist').value, 10) || 0,
        tipo: campo('pm-tv-item-tipo').value,
        titulo: campo('pm-tv-item-titulo').value.trim(),
        texto: campo('pm-tv-item-texto').value.trim(),
        midia_url: campo('pm-tv-item-midia').value.trim(),
        duracao_segundos: parseInt(campo('pm-tv-item-duracao').value, 10) || 0,
        ordem: parseInt(campo('pm-tv-item-ordem').value, 10) || 0,
        ativo: campo('pm-tv-item-ativo').checked
      };
      if (!payload.playlist_id) { msg('Crie/selecione uma playlist antes de salvar o item.', 'warn'); return; }
      post(app.dataset.urlItemSalvar, payload).then(function () {
        msg('Item salvo.', 'ok'); limparItem(payload.playlist_id); return recarregar();
      }).catch(function (e) { msg(e.message, 'err'); });
    });
    campo('pm-tv-btn-novo-item').addEventListener('click', function () { limparItem(); });

    app.addEventListener('click', function (ev) {
      var b = ev.target.closest('button'); if (!b) return;
      if (b.dataset.editarPlaylist) editarPlaylist(parseInt(b.dataset.editarPlaylist, 10));
      else if (b.dataset.novoItem) { limparItem(parseInt(b.dataset.novoItem, 10)); campo('pm-tv-item-titulo').scrollIntoView({ block: 'center' }); }
      else if (b.dataset.editarItem) editarItem(parseInt(b.dataset.playlist, 10), parseInt(b.dataset.editarItem, 10));
      else if (b.dataset.excluirPlaylist) {
        if (!confirm('Excluir esta playlist e seus itens? O histórico de exibições é mantido.')) return;
        post(app.dataset.urlPlaylistExcluir, { id: parseInt(b.dataset.excluirPlaylist, 10) })
          .then(function () { msg('Playlist excluída.', 'ok'); return recarregar(); })
          .catch(function (e) { msg(e.message, 'err'); });
      } else if (b.dataset.excluirItem) {
        if (!confirm('Excluir este item da playlist?')) return;
        post(app.dataset.urlItemExcluir, { id: parseInt(b.dataset.excluirItem, 10) })
          .then(function () { msg('Item excluído.', 'ok'); return recarregar(); })
          .catch(function (e) { msg(e.message, 'err'); });
      }
    });

    /* ===== v1.6.4: biblioteca reutilizável + imagem padrão =====
     * Preencher campo de mídia SEMPRE disparando input/change:
     * só .value não atualizava o widget do editor visual e a
     * imagem enviada sumia ao salvar a campanha/layout. */
    function preencherMidia(campoId, url) {
      var el = campo(campoId); if (!el) return;
      el.value = url || '';
      var ehVideo = /\.(mp4|webm|mov)(\?|$)/i.test(url || '');
      var tipos = { 'pm-tv-item-midia': 'pm-tv-item-tipo',
        'pm-tv-citem-midia': 'pm-tv-citem-tipo' };
      if (tipos[campoId] && campo(tipos[campoId]) && url) {
        campo(tipos[campoId]).value = ehVideo ? 'video' : 'imagem';
      }
      var fundos = { 'pm-tv-pl-imagem': 'pm-tv-pl-fundo-tipo',
        'pm-tv-cp-imagem': 'pm-tv-cp-fundo-tipo' };
      if (fundos[campoId] && campo(fundos[campoId]) && url) {
        campo(fundos[campoId]).value = 'imagem';
        campo(fundos[campoId]).dispatchEvent(new Event('change', { bubbles: true }));
      }
      el.dispatchEvent(new Event('input', { bubbles: true }));
      el.dispatchEvent(new Event('change', { bubbles: true }));
      atualizarPreviewMidia(campoId);
      if (/^http:\/\//i.test(url || '')) {
        msg('URL http: em base https o navegador pode bloquear a imagem. Prefira https ou importe o arquivo.', 'warn');
      }
    }
    function atualizarPreviewMidia(campoId) {
      var el = campo(campoId); if (!el) return;
      var box = app.querySelector('[data-preview-de="' + campoId + '"]');
      if (!box) return;
      var url = el.value.trim();
      box.innerHTML = !url ? ''
        : (/\.(mp4|webm|mov)(\?|$)/i.test(url)
          ? '<video src="' + esc(resolveMidia(baseUrl, url)) + '" muted preload="metadata"></video>'
          : '<img src="' + esc(resolveMidia(baseUrl, url)) + '" alt="">') +
          '<span>' + esc(url) + '</span>';
      var img = box.querySelector('img,video');
      if (img) img.addEventListener('error', function () {
        box.innerHTML = '<span class="pm-tv-preview-erro">Não carregou: confira a URL/arquivo (' + esc(url) + ')</span>';
      }, { once: true });
    }
    var camposMidia = ['pm-tv-item-midia', 'pm-tv-citem-midia',
      'pm-tv-pl-imagem',
      'pm-tv-cp-imagem', 'pm-tv-imagem-padrao'];
    camposMidia.forEach(function (id) {
      var el = campo(id); if (!el || el.dataset.bibliotecaLigada) return;
      el.dataset.bibliotecaLigada = '1';
      var linha = document.createElement('div');
      linha.className = 'pm-tv-midia-acoes';
      linha.innerHTML = '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-abrir-biblioteca="' +
        id + '">Biblioteca</button>' +
        '<span class="pm-tv-midia-preview" data-preview-de="' + id + '"></span>';
      el.insertAdjacentElement('afterend', linha);
      el.addEventListener('input', function () { atualizarPreviewMidia(id); });
      atualizarPreviewMidia(id);
    });
    var bibliotecaAlvo = null;
    function abrirBiblioteca(campoId) {
      bibliotecaAlvo = campoId;
      var modal = campo('pm-tv-biblioteca-modal');
      if (!modal) {
        modal = document.createElement('div');
        modal.id = 'pm-tv-biblioteca-modal';
        modal.className = 'pm-tv-modal';
        modal.innerHTML = '<div class="pm-tv-modal-caixa" role="dialog" aria-modal="true" aria-label="Biblioteca de mídia">' +
          '<div class="pm-tv-modal-topo"><strong>Biblioteca de mídia</strong>' +
          '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-fechar-biblioteca>Fechar</button></div>' +
          '<input id="pm-tv-bib-modal-busca" maxlength="120" placeholder="Buscar por nome, URL, tipo ou origem">' +
          '<div class="pm-tv-biblioteca pm-tv-biblioteca-modal" id="pm-tv-bib-modal-grade"></div></div>';
        app.appendChild(modal);
        modal.addEventListener('click', function (ev) {
          if (ev.target === modal || ev.target.closest('[data-fechar-biblioteca]')) {
            modal.hidden = true; return;
          }
          var usar = ev.target.closest('[data-usar-biblioteca]');
          if (usar && bibliotecaAlvo) {
            preencherMidia(bibliotecaAlvo, usar.dataset.usarBiblioteca);
            modal.hidden = true;
            msg('Mídia da biblioteca preenchida — salve para valer na TV.', 'ok');
          }
        });
        campo('pm-tv-bib-modal-busca').addEventListener('input', function () {
          carregarBibliotecaModal(this.value);
        });
      }
      modal.hidden = false;
      carregarBibliotecaModal('');
      var busca = campo('pm-tv-bib-modal-busca'); if (busca) busca.focus();
    }
    function carregarBibliotecaModal(busca) {
      var grade = campo('pm-tv-bib-modal-grade'); if (!grade) return;
      var url = app.dataset.urlBiblioteca +
        (busca ? (app.dataset.urlBiblioteca.indexOf('?') >= 0 ? '&' : '?') +
          'busca=' + encodeURIComponent(busca) : '');
      get(url).then(function (d) {
        var midias = d.midias || [];
        grade.innerHTML = midias.length ? midias.map(function (m) {
          var thumb = m.tipo === 'video'
            ? '<video src="' + esc(resolveMidia(baseUrl, m.url)) + '" muted preload="metadata"></video>'
            : '<img src="' + esc(resolveMidia(baseUrl, m.url)) + '" alt="" loading="lazy">';
          return '<figure>' + thumb + '<figcaption><strong>' + esc(m.nome) + '</strong>' +
            (m.padrao ? ' <span class="pm-tv-selo">imagem padrão</span>' : '') +
            (m.orfa ? ' <span class="pm-tv-selo pm-tv-selo-off">órfã</span>' : '') + '<br>' +
            ((m.usos && m.usos.length) ? '<span class="pm-tv-muted">Usada em: ' + esc(m.usos.join('; ')) + '</span><br>' : '') +
            esc(m.tipo) + ' · ' + esc(m.origem) + '</figcaption>' +
            '<button type="button" class="pm-tv-btn pm-tv-btn-sm pm-tv-btn-primary" data-usar-biblioteca="' +
            esc(m.url) + '">Usar esta</button></figure>';
        }).join('') : '<p class="pm-tv-muted">Biblioteca vazia.</p>';
      }).catch(function (e) { grade.innerHTML = '<p class="pm-tv-muted">' + esc(e.message) + '</p>'; });
    }
    app.addEventListener('click', function (ev) {
      var abrir = ev.target.closest('[data-abrir-biblioteca]');
      if (abrir) abrirBiblioteca(abrir.dataset.abrirBiblioteca);
    });

    /* Upload: arquivo -> base64 -> Painel (tv/midia/upload) -> URL no campo. */
    app.querySelectorAll('input[type="file"][data-alvo]').forEach(function (input) {
      input.addEventListener('change', function () {
        var arquivo = input.files && input.files[0];
        if (!arquivo) return;
        var limite = ((estado.midia || {}).max_bytes) || (15 * 1024 * 1024);
        if (arquivo.size > limite) {
          msg('Arquivo acima do limite de ' + Math.round(limite / 1048576) + ' MB. Hospede fora e cole a URL.', 'err');
          input.value = ''; return;
        }
        msg('Enviando ' + arquivo.name + '…', 'warn');
        var leitor = new FileReader();
        leitor.onload = function () {
          var b64 = String(leitor.result || '').split(',')[1] || '';
          post(app.dataset.urlUpload, { nome: arquivo.name, conteudo_base64: b64 })
            .then(function (d) {
              preencherMidia(input.dataset.alvo, d.url || '');
              msg('Mídia ' + (d.reutilizada ? 'reaproveitada da biblioteca' : 'enviada') +
                ': ' + (d.url || '') + ' (preenchida no campo; salve para valer na TV).', 'ok');
              if (typeof edBiblioteca === 'function') edBiblioteca();
            })
            .catch(function (e) { msg(e.message, 'err'); })
            .then(function () { input.value = ''; });
        };
        leitor.onerror = function () { msg('Não consegui ler o arquivo no navegador.', 'err'); input.value = ''; };
        leitor.readAsDataURL(arquivo);
      });
    });


    /* ================= v1.1.0: abas, campanhas, dispositivos ================= */
    app.querySelectorAll('.pm-tv-aba').forEach(function (aba) {
      aba.addEventListener('click', function () {
        app.querySelectorAll('.pm-tv-aba').forEach(function (a) {
          a.setAttribute('aria-selected', a === aba ? 'true' : 'false');
        });
        app.querySelectorAll('.pm-tv-secao').forEach(function (secao) {
          secao.hidden = secao.dataset.secao !== aba.dataset.aba;
        });
        if (aba.dataset.aba === 'mensagem-rapida' || aba.dataset.aba === 'avisos-pdv') abrirMensagens();
        if (aba.dataset.aba === 'midia' && typeof edBiblioteca === 'function') edBiblioteca();
        if (aba.dataset.aba === 'layout' && typeof layAoAbrir === 'function') layAoAbrir();
      });
    });
    function fmtDataHora(v) {
      if (!v) return '—';
      var d = new Date(String(v).replace(' ', 'T'));
      return isNaN(d) ? String(v) : d.toLocaleString('pt-BR');
    }
    function vigenciaTexto(c) {
      var partes = [];
      if (c.inicio || c.fim) partes.push((c.inicio || '…') + ' a ' + (c.fim || '…'));
      partes.push(agendaTexto(c));
      return partes.join(' · ');
    }
    function preencherSelect(id, opcoes, vazio) {
      var sel = campo(id);
      if (!sel) return;
      var atual = sel.value;
      sel.innerHTML = (vazio ? '<option value="">' + esc(vazio) + '</option>' : '') +
        opcoes.map(function (o) {
          return '<option value="' + o.id + '">' + esc(o.nome) + '</option>';
        }).join('');
      if (atual) sel.value = atual;
    }
    function preencherChecks(id, opcoes, selecionados) {
      var box = campo(id);
      if (!box) return;
      if (!opcoes.length) {
        box.innerHTML = '<span class="pm-tv-muted">Nenhum cadastrado ainda.</span>';
        return;
      }
      box.innerHTML = opcoes.map(function (o) {
        return '<label class="pm-tv-check"><input type="checkbox" value="' + o.id + '"' +
          ((selecionados || []).indexOf(o.id) >= 0 ? ' checked' : '') + '> ' + esc(o.nome) + '</label>';
      }).join('');
    }
    function checksMarcados(id) {
      var ids = [];
      var box = campo(id);
      if (box) box.querySelectorAll('input:checked').forEach(function (c) {
        ids.push(parseInt(c.value, 10));
      });
      return ids;
    }
    function renderExtra() {
      var campanhas = estado.campanhas || [];
      var grupos = estado.grupos || [];
      var dispositivos = estado.dispositivos || [];
      preencherSelect('pm-tv-citem-campanha', campanhas, null);
      preencherSelect('pm-tv-disp-grupo', grupos, 'Sem grupo');
      preencherSelect('pm-tv-assoc-grupo', grupos, 'Sem grupo (grupo padrão)');
      preencherSelect('pm-tv-disp-playlist', estado.playlists || [], 'Playlist de destino (todos)');
      preencherSelect('pm-tv-disp-campanha', campanhas, 'Sem campanha direta');
      preencherSelect('pm-tv-cp-layout', estado.layouts || [], 'Layout padrão');
      preencherSelect('pm-tv-grupo-layout', estado.layouts || [], 'Layout padrão');
      preencherSelect('pm-tv-disp-layout', estado.layouts || [], 'Layout padrão');
      preencherSelect('pm-tv-cp-destino-grupo', grupos, grupos.length ? null : 'Nenhum grupo — crie na aba Dispositivos');
      preencherSelect('pm-tv-cp-destino-dispositivo', dispositivos, dispositivos.length ? null : 'Nenhum dispositivo cadastrado');
      preencherSelect('pm-tv-ver-dispositivo', dispositivos, dispositivos.length ? null : 'Nenhum dispositivo cadastrado');
      preencherSelect('pm-tv-ver-grupo', grupos, grupos.length ? null : 'Nenhum grupo cadastrado');
      sincronizarDestinoCampanha();
      renderResumo(); wizPreencherExistentes();

      var listaCp = campo('pm-tv-lista-campanhas');
      if (listaCp) {
        listaCp.innerHTML = campanhas.length ? campanhas.map(function (c) {
          var itens = (c.itens || []).map(function (it) {
            var thumb = '';
            if (it.midia_url && it.tipo === 'imagem') thumb = '<img src="' + esc(resolveMidia(baseUrl, it.midia_url)) + '" alt="" loading="lazy">';
            if (it.midia_url && it.tipo === 'video') thumb = '<video src="' + esc(resolveMidia(baseUrl, it.midia_url)) + '" muted preload="metadata"></video>';
            return '<div class="pm-tv-item">' + thumb +
              '<div class="pm-tv-item-info"><strong>' + esc(it.titulo || tipoNomes[it.tipo] || it.tipo) + '</strong>' +
              ' <span class="pm-tv-selo">' + esc(tipoNomes[it.tipo] || it.tipo) + '</span>' +
              (it.ativo ? '' : ' <span class="pm-tv-selo pm-tv-selo-off">Inativo</span>') +
              '<br><span class="pm-tv-muted">Ordem ' + esc(it.ordem) + ' · ' + esc(it.duracao_segundos) + 's' +
              (it.texto ? ' · ' + esc(it.texto) : '') + (it.midia_url ? ' · ' + esc(it.midia_url) : '') + '</span></div>' +
              '<div class="pm-tv-item-acoes">' +
              '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-editar-citem="' + it.id + '" data-campanha="' + c.id + '">Editar</button>' +
              '<button type="button" class="pm-tv-btn pm-tv-btn-sm pm-tv-btn-danger" data-excluir-citem="' + it.id + '">Excluir</button>' +
              '</div></div>';
          }).join('');
          var destinoTexto = 'todos os dispositivos (geral)';
          if (c.destino_tipo === 'grupo') {
            var gg = grupos.filter(function (x) { return x.id === c.destino_id; })[0];
            destinoTexto = 'grupo ' + (gg ? gg.nome : ('#' + c.destino_id));
          } else if (c.destino_tipo === 'dispositivo') {
            var dd = dispositivos.filter(function (x) { return x.id === c.destino_id; })[0];
            destinoTexto = 'dispositivo ' + (dd ? dd.nome : ('#' + c.destino_id));
          }
          return '<div class="pm-tv-playlist"><div class="pm-tv-playlist-topo">' +
            '<div><span class="pm-tv-playlist-nome">' + esc(c.nome) + '</span>' +
            (c.padrao ? '<span class="pm-tv-selo">Campanha padrão de todos os dispositivos</span>' : '') +
            (c.ativa ? '<span class="pm-tv-selo">' + (c.vigente ? 'Vigente' : 'Ativa (fora da vigência)') + '</span>'
                     : '<span class="pm-tv-selo pm-tv-selo-off">Inativa</span>') +
            '<br><span class="pm-tv-muted">Prioridade ' + esc(c.prioridade) + ' · ' + esc(vigenciaTexto(c)) +
            ' · fundo ' + esc((c.fundo || {}).tipo || 'gradiente') +
            ' · ' + (c.itens || []).length + ' item(ns)' +
            ' · destino: ' + esc(destinoTexto) +
            (c.descricao ? '<br>' + esc(c.descricao) : '') + '</span></div>' +
            '<div class="pm-tv-item-acoes">' +
            '<button type="button" class="pm-tv-btn pm-tv-btn-sm pm-tv-btn-primary" data-visualizar-tipo="campanha" data-visualizar-id="' + c.id + '">▶ Visualizar</button>' +
            '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-editar-campanha="' + c.id + '">Editar</button>' +
            '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-novo-citem="' + c.id + '">+ Item</button>' +
            '<button type="button" class="pm-tv-btn pm-tv-btn-sm pm-tv-btn-danger" data-excluir-campanha="' + c.id + '">Excluir</button>' +
            '</div></div>' +
            (itens ? '<div class="pm-tv-itens">' + itens + '</div>' : '<p class="pm-tv-muted">Sem itens — campanha sem item ativo não segura a tela (cai para a playlist).</p>') +
            '</div>';
        }).join('') : '<p class="pm-tv-muted">Nenhuma campanha ainda. Ao abrir esta tela, a Campanha padrão é criada automaticamente; crie a sua no formulário e adicione itens.</p>';
      }

      var listaGrupos = campo('pm-tv-lista-grupos');
      if (listaGrupos) {
        listaGrupos.innerHTML = grupos.length ? grupos.map(function (g) {
          var membros = dispositivos.filter(function (d) { return d.grupo_id === g.id; });
          return '<div class="pm-tv-playlist pm-tv-card-equip"><div class="pm-tv-playlist-topo">' +
            '<div class="pm-tv-item-info"><span class="pm-tv-playlist-nome">' + esc(g.nome) + '</span>' +
            seloTipo(g.tipo) +
            (g.ativo ? '' : ' <span class="pm-tv-selo pm-tv-selo-off">Inativo</span>') +
            '<br><span class="pm-tv-muted">' + esc(g.dispositivos != null ? g.dispositivos : membros.length) +
            ' dispositivo(s)</span></div>' + btnExpandir('grupo-' + g.id) + '</div>' +
            detalhesCard('grupo-' + g.id,
              '<span class="pm-tv-muted">ID: <strong>' + esc(g.id) + '</strong>' +
              (g.descricao ? '<br>' + esc(g.descricao) : '') +
              (membros.length ? '<br>' + membros.map(function (d) {
                return esc(d.nome) + ' (ID ' + esc(d.id) + ')';
              }).join('<br>') : '<br>Sem dispositivos.') + '</span>' +
              '<div class="pm-tv-item-acoes pm-tv-card-acoes">' +
              '<button type="button" class="pm-tv-btn pm-tv-btn-sm pm-tv-btn-primary" data-visualizar-tipo="grupo" data-visualizar-id="' + g.id + '">▶ Visualizar</button>' +
              '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-editar-grupo="' + g.id + '">Editar</button>' +
              '<button type="button" class="pm-tv-btn pm-tv-btn-sm pm-tv-btn-danger" data-excluir-grupo="' + g.id + '">Excluir</button>' +
              '</div>') + '</div>';
        }).join('') : '<p class="pm-tv-muted">Nenhum grupo ainda. Ao abrir esta tela, o Grupo padrão é criado automaticamente.</p>';
      }

      var listaDisp = campo('pm-tv-lista-dispositivos');
      if (listaDisp) {
        listaDisp.innerHTML = dispositivos.length ? dispositivos.map(function (d) {
          var loc = d.localizacao || {};
          var locTexto = [loc.cidade, loc.regiao, loc.pais].filter(Boolean).join('/');
          if (loc.lat != null && loc.lon != null) {
            locTexto += (locTexto ? ' · ' : '') + 'GPS ' + Number(loc.lat).toFixed(5) + ', ' + Number(loc.lon).toFixed(5);
          } else if (loc.geo_status) {
            locTexto += (locTexto ? ' · ' : '') + 'GPS: ' + loc.geo_status;
          }
          var identificador = d.identificador || d.fingerprint || '';
          return '<div class="pm-tv-playlist pm-tv-card-equip"><div class="pm-tv-playlist-topo">' +
            '<div class="pm-tv-item-info"><span class="pm-tv-playlist-nome">' + esc(d.nome) + '</span>' + seloTipo(d.tipo) +
            ' <span class="' + (d.online ? 'pm-tv-online' : 'pm-tv-offline') + '">' + (d.online ? '● Online' : '○ Offline') + '</span>' +
            (d.ativo ? '' : '<span class="pm-tv-selo pm-tv-selo-off">Inativo</span>') +
            (d.vinculado ? '<span class="pm-tv-selo">Vinculado</span>' : '<span class="pm-tv-selo pm-tv-selo-off">Sem vínculo</span>') +
            '<br><span class="pm-tv-muted">ID: <strong>' + esc(d.id) + '</strong>' +
            (d.grupo_nome ? ' · Grupo ' + esc(d.grupo_nome) : '') +
            (d.local ? ' · ' + esc(d.local) : '') + '</span></div>' +
            btnExpandir('dispositivo-' + d.id) + '</div>' +
            detalhesCard('dispositivo-' + d.id,
              '<span class="pm-tv-muted">' +
              'ID: <strong>' + esc(d.id) + '</strong><br>' +
              'Identificador do aparelho: <span class="pm-tv-codigo">' +
                esc(identificador || '—') + '</span>' +
              (d.identificador_alt ? '<br>Identificador alternativo: <span class="pm-tv-codigo">' +
                esc(d.identificador_alt) + '</span>' : '') +
              '<br>Código <span class="pm-tv-codigo">' + esc(d.codigo) + '</span>' +
              (d.tem_pin ? ' · PIN definido' : '') +
              (d.campanha_atual && d.campanha_atual.campanha_nome
                ? '<br><strong>Exibindo agora:</strong> ' + esc(d.campanha_atual.campanha_nome) +
                  ' — ' + esc(d.campanha_atual.motivo || '')
                : (d.campanha_atual && d.campanha_atual.playlist_nome
                  ? '<br><strong>Exibindo agora:</strong> playlist ' + esc(d.campanha_atual.playlist_nome) +
                    ' — ' + esc(d.campanha_atual.motivo || '') : '')) +
              (d.playlist_nome ? '<br>Playlist ' + esc(d.playlist_nome) : '') +
              '<br>Último acesso: ' + esc(fmtDataHora(d.ultimo_heartbeat_em || d.ultimo_acesso_em)) +
              ' · IP ' + esc(d.ultimo_ip || '—') +
              (locTexto ? ' · ' + esc(locTexto) : '') +
              (d.pin_bloqueado_ate && new Date(String(d.pin_bloqueado_ate).replace(' ', 'T')) > new Date()
                ? '<br>PIN bloqueado até ' + esc(fmtDataHora(d.pin_bloqueado_ate)) : '') +
              '</span>' +
              '<div class="pm-tv-item-acoes pm-tv-card-acoes">' +
              '<button type="button" class="pm-tv-btn pm-tv-btn-sm pm-tv-btn-primary" data-visualizar-tipo="dispositivo" data-visualizar-id="' + d.id + '">▶ Visualizar</button>' +
              '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-copiar="' + esc(app.dataset.urlTvAmigavel + '/' + d.codigo) + '">Copiar URL /tv/' + esc(d.codigo) + '</button>' +
              '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-editar-dispositivo="' + d.id + '">Editar</button>' +
              '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-pin-dispositivo="' + d.id + '">Gerar PIN</button>' +
              '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-vinculo-dispositivo="' + d.id + '">Código/QR</button>' +
              (d.vinculado ? '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-revogar-dispositivo="' + d.id + '">Revogar</button>' : '') +
              '<button type="button" class="pm-tv-btn pm-tv-btn-sm pm-tv-btn-danger" data-excluir-dispositivo="' + d.id + '">Excluir</button>' +
              '</div>') + '</div>';
        }).join('') : '<p class="pm-tv-muted">Nenhuma TV associada ainda. Use o passo a passo Associar uma TV acima.</p>';
      }
    }
    function sincronizarDestinoCampanha() {
      var tipo = campo('pm-tv-cp-destino-tipo') ? campo('pm-tv-cp-destino-tipo').value : 'todos';
      var boxG = campo('pm-tv-cp-destino-grupo-box');
      var boxD = campo('pm-tv-cp-destino-dispositivo-box');
      if (boxG) boxG.hidden = tipo !== 'grupo';
      if (boxD) boxD.hidden = tipo !== 'dispositivo';
    }
    function limparCampanha() {
      campo('pm-tv-cp-id').value = ''; campo('pm-tv-cp-nome').value = '';
      campo('pm-tv-cp-descricao').value = ''; campo('pm-tv-cp-prioridade').value = 0;
      campo('pm-tv-cp-inicio').value = ''; campo('pm-tv-cp-fim').value = '';
      campo('pm-tv-cp-ativa').checked = true;
      if (campo('pm-tv-cp-destino-site')) campo('pm-tv-cp-destino-site').checked = false;
      if (campo('pm-tv-cp-layout')) campo('pm-tv-cp-layout').value = '';
      campo('pm-tv-cp-fundo-tipo').value = 'gradiente';
      campo('pm-tv-cp-cor').value = '#1e1b4b'; campo('pm-tv-cp-cor2').value = '#db2777';
      campo('pm-tv-cp-imagem').value = '';
      campo('pm-tv-cp-hora-inicio').value = ''; campo('pm-tv-cp-hora-fim').value = '';
      campo('pm-tv-cp-dias').querySelectorAll('input').forEach(function (c) { c.checked = false; });
      campo('pm-tv-cp-destino-tipo').value = 'todos';
      sincronizarDestinoCampanha();
    }
    function editarCampanha(id) {
      var c = (estado.campanhas || []).filter(function (x) { return x.id === id; })[0];
      if (!c) return;
      limparCampanha();
      campo('pm-tv-cp-id').value = c.id; campo('pm-tv-cp-nome').value = c.nome || '';
      campo('pm-tv-cp-descricao').value = c.descricao || '';
      campo('pm-tv-cp-prioridade').value = c.prioridade || 0;
      campo('pm-tv-cp-inicio').value = c.inicio || '';
      campo('pm-tv-cp-fim').value = c.fim || '';
      campo('pm-tv-cp-ativa').checked = !!c.ativa;
      if (campo('pm-tv-cp-destino-site')) campo('pm-tv-cp-destino-site').checked = !!c.destino_site;
      if (campo('pm-tv-cp-layout')) campo('pm-tv-cp-layout').value = c.layout_id || '';
      var f = c.fundo || {};
      campo('pm-tv-cp-fundo-tipo').value = f.tipo || 'gradiente';
      if (f.cor) campo('pm-tv-cp-cor').value = f.cor;
      if (f.cor2) campo('pm-tv-cp-cor2').value = f.cor2;
      campo('pm-tv-cp-imagem').value = f.imagem_url || '';
      campo('pm-tv-cp-hora-inicio').value = c.hora_inicio || '';
      campo('pm-tv-cp-hora-fim').value = c.hora_fim || '';
      (c.dias || []).forEach(function (d) {
        var el = campo('pm-tv-cp-dias').querySelector('input[value="' + d + '"]');
        if (el) el.checked = true;
      });
      campo('pm-tv-cp-destino-tipo').value = c.destino_tipo || 'todos';
      sincronizarDestinoCampanha();
      if (c.destino_tipo === 'grupo' && c.destino_id) campo('pm-tv-cp-destino-grupo').value = c.destino_id;
      if (c.destino_tipo === 'dispositivo' && c.destino_id) campo('pm-tv-cp-destino-dispositivo').value = c.destino_id;
      campo('pm-tv-cp-nome').scrollIntoView({ block: 'center' });
      campo('pm-tv-cp-nome').focus();
    }
    function limparCitem(campanhaId) {
      campo('pm-tv-citem-id').value = '';
      if (campanhaId) preencherSelect('pm-tv-citem-campanha', estado.campanhas || [], null),
        campo('pm-tv-citem-campanha').value = campanhaId;
      campo('pm-tv-citem-tipo').value = 'texto';
      campo('pm-tv-citem-titulo').value = ''; campo('pm-tv-citem-texto').value = '';
      campo('pm-tv-citem-midia').value = '';
      campo('pm-tv-citem-duracao').value = (estado.config || {}).duracao_padrao_segundos || 10;
      campo('pm-tv-citem-ordem').value = 0; campo('pm-tv-citem-ativo').checked = true;
    }
    function editarCitem(campanhaId, itemId) {
      var c = (estado.campanhas || []).filter(function (x) { return x.id === campanhaId; })[0];
      var it = c && (c.itens || []).filter(function (x) { return x.id === itemId; })[0];
      if (!it) return;
      limparCitem(campanhaId);
      campo('pm-tv-citem-id').value = it.id;
      campo('pm-tv-citem-tipo').value = it.tipo || 'texto';
      campo('pm-tv-citem-titulo').value = it.titulo || '';
      campo('pm-tv-citem-texto').value = it.texto || '';
      campo('pm-tv-citem-midia').value = it.midia_url || '';
      campo('pm-tv-citem-duracao').value = it.duracao_segundos || 10;
      campo('pm-tv-citem-ordem').value = it.ordem || 0;
      campo('pm-tv-citem-ativo').checked = !!it.ativo;
      campo('pm-tv-citem-titulo').scrollIntoView({ block: 'center' });
      campo('pm-tv-citem-titulo').focus();
    }
    function seloTipo(tipo) {
      return tipo === 'pdv'
        ? ' <span class="pm-tv-selo pm-tv-selo-pdv">PDV</span>'
        : ' <span class="pm-tv-selo">TV</span>';
    }
    function limparGrupo() {
      campo('pm-tv-grupo-id').value = ''; campo('pm-tv-grupo-nome').value = '';
      campo('pm-tv-grupo-descricao').value = ''; campo('pm-tv-grupo-ativo').checked = true;
      if (campo('pm-tv-grupo-layout')) campo('pm-tv-grupo-layout').value = '';
      if (campo('pm-tv-grupo-tipo')) campo('pm-tv-grupo-tipo').value = 'tv';
    }
    function editarGrupo(id) {
      var g = (estado.grupos || []).filter(function (x) { return x.id === id; })[0];
      if (!g) return;
      limparGrupo();
      campo('pm-tv-grupo-id').value = g.id; campo('pm-tv-grupo-nome').value = g.nome || '';
      campo('pm-tv-grupo-descricao').value = g.descricao || '';
      campo('pm-tv-grupo-ativo').checked = !!g.ativo;
      if (campo('pm-tv-grupo-layout')) campo('pm-tv-grupo-layout').value = g.layout_id || '';
      if (campo('pm-tv-grupo-tipo')) campo('pm-tv-grupo-tipo').value = g.tipo === 'pdv' ? 'pdv' : 'tv';
      campo('pm-tv-grupo-nome').scrollIntoView({ block: 'center' });
    }
    function limparDispositivo() {
      campo('pm-tv-disp-id').value = ''; campo('pm-tv-disp-nome').value = '';
      var identBox = campo('pm-tv-disp-identidade');
      if (identBox) { identBox.hidden = true; identBox.textContent = ''; }
      campo('pm-tv-disp-local').value = ''; campo('pm-tv-disp-grupo').value = '';
      campo('pm-tv-disp-playlist').value = ''; campo('pm-tv-disp-campanha').value = '';
      campo('pm-tv-disp-ativo').checked = true;
      if (campo('pm-tv-disp-layout')) campo('pm-tv-disp-layout').value = '';
      if (campo('pm-tv-disp-tipo')) campo('pm-tv-disp-tipo').value = 'tv';
    }
    function editarDispositivo(id) {
      var d = (estado.dispositivos || []).filter(function (x) { return x.id === id; })[0];
      if (!d) return;
      limparDispositivo();
      campo('pm-tv-disp-id').value = d.id; campo('pm-tv-disp-nome').value = d.nome || '';
      campo('pm-tv-disp-local').value = d.local || '';
      campo('pm-tv-disp-grupo').value = d.grupo_id || '';
      campo('pm-tv-disp-playlist').value = d.playlist_id || '';
      campo('pm-tv-disp-campanha').value = d.campanha_id || '';
      campo('pm-tv-disp-ativo').checked = !!d.ativo;
      if (campo('pm-tv-disp-layout')) campo('pm-tv-disp-layout').value = d.layout_id || '';
      if (campo('pm-tv-disp-tipo')) campo('pm-tv-disp-tipo').value = d.tipo === 'pdv' ? 'pdv' : 'tv';
      var identBox2 = campo('pm-tv-disp-identidade');
      if (identBox2) {
        identBox2.hidden = false;
        identBox2.textContent = 'ID: ' + d.id + ' · Identificador do aparelho: ' +
          (d.identificador || d.fingerprint || '—');
      }
      campo('pm-tv-disp-nome').scrollIntoView({ block: 'center' });
      campo('pm-tv-disp-nome').focus();
    }
    function mostrarSegredo(html, alvoId) {
      var box = campo(alvoId || 'pm-tv-disp-segredo');
      if (!box) return;
      box.innerHTML = html;
      box.scrollIntoView({ block: 'nearest' });
    }
    function gerarPin(id, alvoId) {
      var d = (estado.dispositivos || []).filter(function (x) { return x.id === id; })[0];
      post(app.dataset.urlDispositivoPin, { id: id }).then(function (r) {
        mostrarSegredo('<div class="pm-tv-qr"><div class="pm-tv-qr-info">' +
          '<strong>PIN de ' + esc(d ? d.nome : 'dispositivo') + '</strong> (anote: só aparece agora)<br>' +
          'Código do dispositivo: <span class="pm-tv-codigo">' + esc(d ? d.codigo : '') + '</span><br>' +
          '<span class="pm-tv-pin-grande">' + esc(r.pin || '') + '</span><br>' +
          '<span class="pm-tv-muted">Na página só-TV do aparelho, digite o código + este PIN. ' +
          'Gerar outro PIN invalida o anterior.</span></div></div>', alvoId);
        msg('PIN gerado para ' + (d ? d.nome : 'o dispositivo') + '.', 'ok');
        return recarregar();
      }).catch(function (e) { msg(e.message, 'err'); });
    }
    function gerarVinculo(id, alvoId) {
      var d = (estado.dispositivos || []).filter(function (x) { return x.id === id; })[0];
      post(app.dataset.urlDispositivoVinculo, { id: id }).then(function (r) {
        var sufixo = alvoId ? '-wiz' : '';
        mostrarSegredo('<div class="pm-tv-qr">' +
          '<img id="pm-tv-qr-img' + sufixo + '" alt="QR Code de vínculo da TV" hidden>' +
          '<div class="pm-tv-qr-info"><strong>Vínculo de ' + esc(d ? d.nome : 'dispositivo') +
          '</strong> — uso único, expira em ' + esc(r.expira_minutos || 30) + ' min<br>' +
          'Aponte a câmera do aparelho para o QR (abre a página só-TV já vinculada) ou digite o código:<br>' +
          '<span class="pm-tv-pin-grande pm-tv-pin-medio">' + esc(r.codigo_vinculo || '') + '</span><br>' +
          '<span class="pm-tv-muted">URL: <span class="pm-tv-codigo">' + esc(r.url_vinculo || '') + '</span></span>' +
          '<div class="pm-tv-actions"><button type="button" class="pm-tv-btn pm-tv-btn-sm" id="pm-tv-btn-copiar-url' + sufixo + '">Copiar URL</button></div>' +
          '</div></div>', alvoId);
        var btnCopiar = campo('pm-tv-btn-copiar-url' + sufixo);
        if (btnCopiar && navigator.clipboard) {
          btnCopiar.addEventListener('click', function () {
            navigator.clipboard.writeText(r.url_vinculo || '').then(function () {
              msg('URL de vínculo copiada.', 'ok');
            });
          });
        }
        /* QR PNG gerado na base (mpdf/qrcode), POST serializado. */
        return postQr(r.url_vinculo || '')
          .then(function (blob) {
            var img = campo('pm-tv-qr-img' + sufixo);
            if (img) { img.src = URL.createObjectURL(blob); img.hidden = false; }
          })
          .catch(function (e) { msg(e.message, 'warn'); });
      }).then(function () { return recarregar(); })
        .catch(function (e) { msg(e.message, 'err'); });
    }

    if (campo('pm-tv-cp-destino-tipo')) {
      campo('pm-tv-cp-destino-tipo').addEventListener('change', sincronizarDestinoCampanha);
    }
    campo('pm-tv-btn-salvar-campanha').addEventListener('click', function () {
      var dias = [];
      campo('pm-tv-cp-dias').querySelectorAll('input:checked').forEach(function (c) {
        dias.push(parseInt(c.value, 10));
      });
      post(app.dataset.urlCampanhaSalvar, {
        id: parseInt(campo('pm-tv-cp-id').value, 10) || 0,
        nome: campo('pm-tv-cp-nome').value.trim(),
        descricao: campo('pm-tv-cp-descricao').value.trim(),
        ativa: campo('pm-tv-cp-ativa').checked,
        prioridade: parseInt(campo('pm-tv-cp-prioridade').value, 10) || 0,
        inicio: campo('pm-tv-cp-inicio').value || null,
        fim: campo('pm-tv-cp-fim').value || null,
        dias: dias.length ? dias : null,
        hora_inicio: campo('pm-tv-cp-hora-inicio').value || null,
        hora_fim: campo('pm-tv-cp-hora-fim').value || null,
        fundo: {
          tipo: campo('pm-tv-cp-fundo-tipo').value,
          cor: campo('pm-tv-cp-cor').value,
          cor2: campo('pm-tv-cp-cor2').value,
          imagem_url: campo('pm-tv-cp-imagem').value.trim()
        },
        destino_tipo: campo('pm-tv-cp-destino-tipo').value,
        destino_site: !!(campo('pm-tv-cp-destino-site') && campo('pm-tv-cp-destino-site').checked),
        /* Caminho único do layout: editor na aba Layout, escolha aqui. */
        layout_id: campo('pm-tv-cp-layout')
          ? (parseInt(campo('pm-tv-cp-layout').value, 10) || null) : null,
        destino_id: campo('pm-tv-cp-destino-tipo').value === 'grupo'
          ? (parseInt(campo('pm-tv-cp-destino-grupo').value, 10) || null)
          : (campo('pm-tv-cp-destino-tipo').value === 'dispositivo'
            ? (parseInt(campo('pm-tv-cp-destino-dispositivo').value, 10) || null) : null)
      }).then(function (r) {
        msg('Campanha salva.', 'ok');
        limparCampanha(); return recarregar();
      }).catch(function (e) { msg(e.message, 'err'); });
    });
    campo('pm-tv-btn-nova-campanha').addEventListener('click', limparCampanha);
    campo('pm-tv-btn-salvar-citem').addEventListener('click', function () {
      var payload = {
        id: parseInt(campo('pm-tv-citem-id').value, 10) || 0,
        campanha_id: parseInt(campo('pm-tv-citem-campanha').value, 10) || 0,
        tipo: campo('pm-tv-citem-tipo').value,
        titulo: campo('pm-tv-citem-titulo').value.trim(),
        texto: campo('pm-tv-citem-texto').value.trim(),
        midia_url: campo('pm-tv-citem-midia').value.trim(),
        duracao_segundos: parseInt(campo('pm-tv-citem-duracao').value, 10) || 0,
        ordem: parseInt(campo('pm-tv-citem-ordem').value, 10) || 0,
        ativo: campo('pm-tv-citem-ativo').checked
      };
      if (!payload.campanha_id) { msg('Crie/selecione uma campanha antes de salvar o item.', 'warn'); return; }
      post(app.dataset.urlCampanhaItemSalvar, payload).then(function () {
        msg('Item da campanha salvo.', 'ok'); limparCitem(payload.campanha_id); return recarregar();
      }).catch(function (e) { msg(e.message, 'err'); });
    });
    campo('pm-tv-btn-novo-citem').addEventListener('click', function () { limparCitem(); });
    campo('pm-tv-btn-salvar-grupo').addEventListener('click', function () {
      post(app.dataset.urlGrupoSalvar, {
        id: parseInt(campo('pm-tv-grupo-id').value, 10) || 0,
        nome: campo('pm-tv-grupo-nome').value.trim(),
        descricao: campo('pm-tv-grupo-descricao').value.trim(),
        tipo: campo('pm-tv-grupo-tipo') ? campo('pm-tv-grupo-tipo').value : 'tv',
        ativo: campo('pm-tv-grupo-ativo').checked,
        layout_id: campo('pm-tv-grupo-layout')
          ? (parseInt(campo('pm-tv-grupo-layout').value, 10) || null) : null
      }).then(function () {
        msg('Grupo salvo.', 'ok'); limparGrupo(); return recarregar();
      }).catch(function (e) { msg(e.message, 'err'); });
    });
    campo('pm-tv-btn-novo-grupo').addEventListener('click', limparGrupo);
    campo('pm-tv-btn-salvar-dispositivo').addEventListener('click', function () {
      post(app.dataset.urlDispositivoSalvar, {
        id: parseInt(campo('pm-tv-disp-id').value, 10) || 0,
        nome: campo('pm-tv-disp-nome').value.trim(),
        local: campo('pm-tv-disp-local').value.trim(),
        tipo: campo('pm-tv-disp-tipo') ? campo('pm-tv-disp-tipo').value : 'tv',
        grupo_id: parseInt(campo('pm-tv-disp-grupo').value, 10) || null,
        playlist_id: parseInt(campo('pm-tv-disp-playlist').value, 10) || null,
        campanha_id: parseInt(campo('pm-tv-disp-campanha').value, 10) || null,
        layout_id: campo('pm-tv-disp-layout')
          ? (parseInt(campo('pm-tv-disp-layout').value, 10) || null) : null,
        ativo: campo('pm-tv-disp-ativo').checked
      }).then(function (r) {
        var d = r.dispositivo || {};
        msg('Dispositivo salvo. Código: ' + (d.codigo || '') +
          ' — gere PIN ou código/QR na lista para vincular o aparelho.', 'ok');
        limparDispositivo(); return recarregar();
      }).catch(function (e) { msg(e.message, 'err'); });
    });
    campo('pm-tv-btn-novo-dispositivo').addEventListener('click', limparDispositivo);

    app.addEventListener('click', function (ev) {
      var b = ev.target.closest('button'); if (!b) return;
      var id = function (v) { return parseInt(v, 10); };
      if (b.dataset.expandirCard) {
        var chaveCard = b.dataset.expandirCard;
        cardsAbertos[chaveCard] = !cardsAbertos[chaveCard];
        b.setAttribute('aria-expanded', cardsAbertos[chaveCard] ? 'true' : 'false');
        var detCard = app.querySelector('[data-card-detalhes="' + chaveCard + '"]');
        if (detCard) detCard.hidden = !cardsAbertos[chaveCard];
      }
      else if (b.dataset.editarCampanha) editarCampanha(id(b.dataset.editarCampanha));
      else if (b.dataset.novoCitem) { limparCitem(id(b.dataset.novoCitem));
        var detC = campo('pm-tv-details-citem'); if (detC) detC.open = true;
        campo('pm-tv-citem-titulo').scrollIntoView({ block: 'center' }); }
      else if (b.dataset.editarCitem) editarCitem(id(b.dataset.campanha), id(b.dataset.editarCitem));
      else if (b.dataset.excluirCampanha) {
        if (!confirm('Excluir esta campanha e seus itens? O histórico de exibições é mantido.')) return;
        post(app.dataset.urlCampanhaExcluir, { id: id(b.dataset.excluirCampanha) })
          .then(function () { msg('Campanha excluída.', 'ok'); return recarregar(); })
          .catch(function (e) { msg(e.message, 'err'); });
      } else if (b.dataset.excluirCitem) {
        if (!confirm('Excluir este item da campanha?')) return;
        post(app.dataset.urlCampanhaItemExcluir, { id: id(b.dataset.excluirCitem) })
          .then(function () { msg('Item da campanha excluído.', 'ok'); return recarregar(); })
          .catch(function (e) { msg(e.message, 'err'); });
      } else if (b.dataset.editarGrupo) editarGrupo(id(b.dataset.editarGrupo));
      else if (b.dataset.excluirGrupo) {
        if (!confirm('Excluir este grupo? Os dispositivos ficam sem grupo.')) return;
        post(app.dataset.urlGrupoExcluir, { id: id(b.dataset.excluirGrupo) })
          .then(function () { msg('Grupo excluído.', 'ok'); return recarregar(); })
          .catch(function (e) { msg(e.message, 'err'); });
      } else if (b.dataset.editarDispositivo) editarDispositivo(id(b.dataset.editarDispositivo));
      else if (b.dataset.pinDispositivo) gerarPin(id(b.dataset.pinDispositivo));
      else if (b.dataset.vinculoDispositivo) gerarVinculo(id(b.dataset.vinculoDispositivo));
      else if (b.dataset.revogarDispositivo) {
        if (!confirm('Revogar a sessão deste dispositivo? A TV volta a pedir vínculo (PIN/código/QR).')) return;
        post(app.dataset.urlDispositivoRevogar, { id: id(b.dataset.revogarDispositivo) })
          .then(function () { msg('Sessão revogada; o aparelho precisa vincular de novo.', 'ok'); return recarregar(); })
          .catch(function (e) { msg(e.message, 'err'); });
      } else if (b.dataset.excluirDispositivo) {
        if (!confirm('Excluir este dispositivo? A sessão dele é invalidada; exibições/acessos ficam como histórico.')) return;
        post(app.dataset.urlDispositivoExcluir, { id: id(b.dataset.excluirDispositivo) })
          .then(function () { msg('Dispositivo excluído.', 'ok'); return recarregar(); })
          .catch(function (e) { msg(e.message, 'err'); });
      }
    });



    /* ===== Resumo e contadores discretos ===== */
    function renderResumo() {
      var r = estado.resumo || {};
      var cont = { dispositivos: (estado.dispositivos || []).length,
        grupos: (estado.grupos || []).length, campanhas: (estado.campanhas || []).length,
        playlists: (estado.playlists || []).length,
        layouts: (estado.layouts || []).length };
      app.querySelectorAll('[data-cont]').forEach(function (el) {
        var n = cont[el.dataset.cont];
        el.textContent = n ? '(' + n + ')' : '';
      });
      var linha = campo('pm-tv-resumo-linha');
      if (linha) {
        linha.innerHTML = '<span><strong>' + (r.dispositivos_online || 0) + '</strong> TV(s) online de ' +
          cont.dispositivos + '</span><span><strong>' + cont.campanhas + '</strong> campanha(s)</span>' +
          '<span><strong>' + cont.grupos + '</strong> grupo(s)</span>' +
          '<span><strong>' + (r.exibicoes || 0) + '</strong> exibição(ões) registradas</span>' +
          ((estado.padroes_criados || []).length
            ? '' : '');
      }
      var kpis = campo('pm-tv-rel-kpis');
      if (kpis) {
        var item = function (rotulo, valor) {
          return '<div class="pm-tv-kpi"><div class="pm-tv-kpi-label">' + esc(rotulo) +
            '</div><div class="pm-tv-kpi-valor">' + esc(valor) + '</div></div>';
        };
        kpis.innerHTML = item('Exibições registradas', r.exibicoes || 0) +
          item('Dispositivos online', (r.dispositivos_online || 0) + ' de ' + cont.dispositivos) +
          item('Campanhas', cont.campanhas) + item('Playlists', cont.playlists);
      }
    }
    /* ---- Assistente "Associar uma TV" ---- */
    /* Fluxo simples: Inserir -> nome/grupo/tipo/codigo da TV. */
    (function inserirSimples() {
      var btn = campo('pm-tv-btn-inserir-dispositivo');
      var form = campo('pm-tv-inserir-form');
      if (!btn || !form) return;
      /* QR de auto-associacao da TV: ?associar=TOKEN abre o admin
       * ja neste formulario (codigo dispensado; nome/grupo/tipo
       * confirmam). Token fora da URL apos ler (historico). */
      var assocQrToken = '';
      try {
        var paramAssoc = new URLSearchParams(location.search).get('associar') || '';
        if (/^tvaq1\.\d+\.[a-f0-9]{64}$/.test(paramAssoc)) assocQrToken = paramAssoc;
        if (paramAssoc) history.replaceState(null, '', location.pathname);
      } catch (e) {}
      if (assocQrToken) {
        var abaDisp = app.querySelector('[data-aba="dispositivos"]');
        if (abaDisp) abaDisp.click();
        form.hidden = false; btn.setAttribute('aria-expanded', 'true');
        var campoCodigoQr = campo('pm-tv-assoc-codigo');
        campoCodigoQr.value = ''; campoCodigoQr.disabled = true;
        campoCodigoQr.placeholder = 'QR lido — sem código';
        msg('QR da TV lido: confira nome, grupo e tipo e clique em Associar dispositivo.', 'ok');
        campo('pm-tv-assoc-nome').focus();
      }
      btn.addEventListener('click', function () {
        form.hidden = !form.hidden;
        btn.setAttribute('aria-expanded', form.hidden ? 'false' : 'true');
        if (!form.hidden) campo('pm-tv-assoc-nome').focus();
      });
      campo('pm-tv-btn-cancelar-inserir').addEventListener('click', function () {
        form.hidden = true; btn.setAttribute('aria-expanded', 'false');
      });
      campo('pm-tv-assoc-codigo').addEventListener('input', function () {
        this.value = this.value.replace(/\D/g, '').slice(0, 6);
      });
      campo('pm-tv-btn-associar-codigo').addEventListener('click', function () {
        var nome = campo('pm-tv-assoc-nome').value.trim();
        var codigo = campo('pm-tv-assoc-codigo').value.trim();
        if (!nome && !assocQrToken) { msg('Informe o nome do dispositivo.', 'err'); campo('pm-tv-assoc-nome').focus(); return; }
        if (!assocQrToken && !/^\d{6}$/.test(codigo)) { msg('Digite o código de 6 dígitos mostrado na TV.', 'err'); campo('pm-tv-assoc-codigo').focus(); return; }
        var botao = this; botao.disabled = true;
        post(assocQrToken ? app.dataset.urlAssociacaoQr
          : app.dataset.urlDispositivoAssociarCodigo, {
          qr_token: assocQrToken, codigo: codigo, nome: nome,
          grupo_id: parseInt(campo('pm-tv-assoc-grupo').value, 10) || null,
          tipo: campo('pm-tv-assoc-tipo').value
        }).then(function () {
          assocQrToken = '';
          campo('pm-tv-assoc-codigo').disabled = false;
          campo('pm-tv-assoc-codigo').placeholder = '000000';
          campo('pm-tv-assoc-codigo').value = '';
          form.hidden = true; btn.setAttribute('aria-expanded', 'false');
          msg('Dispositivo "' + nome + '" associado. A TV já deve exibir a campanha.', 'ok');
          return recarregar();
        }).catch(function (e) { msg(e.message, 'err'); })
          .then(function () { botao.disabled = false; });
      });
    })();
    var wiz = { passo: 1, dispId: 0, tokenAntes: null, timer: null, conectado: false };
    function wizIr(passo) {
      wiz.passo = passo;
      app.querySelectorAll('[data-passo]').forEach(function (el) {
        el.hidden = parseInt(el.dataset.passo, 10) !== passo;
      });
      app.querySelectorAll('[data-passo-chip]').forEach(function (el) {
        var n = parseInt(el.dataset.passoChip, 10);
        el.classList.toggle('atual', n === passo);
        el.classList.toggle('feito', n < passo || (n === 3 && wiz.conectado));
      });
      if (passo !== 3 && wiz.timer) { clearInterval(wiz.timer); wiz.timer = null; }
    }
    function wizDispositivo() {
      return (estado.dispositivos || []).filter(function (d) { return d.id === wiz.dispId; })[0] || null;
    }
    function wizPreencherExistentes() {
      var sel = campo('pm-tv-wiz-existente');
      if (!sel) return;
      var atual = sel.value;
      var pendentes = (estado.dispositivos || []).filter(function (d) { return !d.vinculado; });
      sel.innerHTML = '<option value="">— nova TV —</option>' + pendentes.map(function (d) {
        return '<option value="' + d.id + '">' + esc(d.nome) + ' (' + esc(d.codigo) + ')</option>';
      }).join('');
      if (atual) sel.value = atual;
      preencherSelect('pm-tv-wiz-grupo', estado.grupos || [], 'Sem grupo');
      preencherSelect('pm-tv-wiz-campanha', estado.campanhas || [],
        'Campanha geral/padrão (recomendado)');
    }
    function wizPadroes() {
      var grupoPadrao = (estado.grupos || []).filter(function (g) {
        return g.nome === 'Grupo padrão';
      })[0] || (estado.grupos || [])[0];
      if (grupoPadrao && campo('pm-tv-wiz-grupo')) {
        campo('pm-tv-wiz-grupo').value = grupoPadrao.id;
      }
      return grupoPadrao;
    }
    function wizConferirConexao() {
      return recarregar().then(function () {
        var d = wizDispositivo();
        if (!d) return;
        var conectou = d.vinculado &&
          (wiz.tokenAntes === null || d.token_criado_em !== wiz.tokenAntes || d.online);
        if (conectou && !wiz.conectado) {
          wiz.conectado = true;
          if (wiz.timer) { clearInterval(wiz.timer); wiz.timer = null; }
          campo('pm-tv-wiz-aguardando').hidden = true;
          campo('pm-tv-wiz-conectado').hidden = false;
          campo('pm-tv-wiz-conectado-info').textContent =
            d.nome + ' (' + d.codigo + ')' + (d.ultimo_ip ? ' · IP ' + d.ultimo_ip : '') +
            ' — já está exibindo ' +
            ((d.campanha_atual || {}).campanha_nome || 'a campanha padrão') + '.';
          msg('TV "' + d.nome + '" conectada e exibindo.', 'ok');
          wizPadroes();
          setTimeout(function () { if (wiz.passo === 3) wizIr(4); }, 1400);
        }
      }).catch(function () { /* conferência é silenciosa */ });
    }
    (function ligarAssistente() {
      if (!campo('pm-tv-wiz-btn-1')) return;
      app.querySelectorAll('[data-wiz-voltar]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          wizIr(parseInt(btn.dataset.wizVoltar, 10));
        });
      });
      campo('pm-tv-wiz-btn-1').addEventListener('click', function () {
        var existente = parseInt(campo('pm-tv-wiz-existente').value, 10) || 0;
        var seguir = function (d) {
          wiz.dispId = d.id;
          wiz.tokenAntes = d.token_criado_em || null;
          wiz.conectado = false;
          campo('pm-tv-wiz-url-disp').textContent =
            app.dataset.urlTvAmigavel + '/' + d.codigo;
          campo('pm-tv-wiz-conectado').hidden = true;
          campo('pm-tv-wiz-aguardando').hidden = true;
          campo('pm-tv-wiz-segredo').innerHTML = '';
          wizIr(2);
        };
        if (existente) {
          var d = (estado.dispositivos || []).filter(function (x) { return x.id === existente; })[0];
          if (d) { seguir(d); return; }
        }
        var nome = campo('pm-tv-wiz-nome').value.trim();
        if (!nome) {
          msg('Dê um nome para a TV (ex.: TV da vitrine).', 'warn');
          campo('pm-tv-wiz-nome').focus();
          return;
        }
        var grupoPadrao = wizPadroes();
        post(app.dataset.urlDispositivoSalvar, {
          id: 0, nome: nome, local: campo('pm-tv-wiz-local').value.trim(),
          tipo: campo('pm-tv-wiz-tipo') ? campo('pm-tv-wiz-tipo').value : 'tv',
          grupo_id: grupoPadrao ? grupoPadrao.id : null,
          playlist_id: null, campanha_id: null, layout_id: null, ativo: true
        }).then(function (r) {
          return recarregar().then(function () { seguir(r.dispositivo || {}); });
        }).catch(function (e) { msg(e.message, 'err'); });
      });
      campo('pm-tv-wiz-btn-2').addEventListener('click', function () { wizIr(3); });
      var aguardar = function () {
        campo('pm-tv-wiz-aguardando').hidden = false;
        if (wiz.timer) clearInterval(wiz.timer);
        wiz.timer = setInterval(wizConferirConexao, 3000);
      };
      campo('pm-tv-wiz-btn-pin').addEventListener('click', function () {
        if (!wiz.dispId) return;
        gerarPin(wiz.dispId, 'pm-tv-wiz-segredo');
        aguardar();
      });
      campo('pm-tv-wiz-btn-qr').addEventListener('click', function () {
        if (!wiz.dispId) return;
        gerarVinculo(wiz.dispId, 'pm-tv-wiz-segredo');
        aguardar();
      });
      campo('pm-tv-wiz-btn-pular').addEventListener('click', function () {
        wizPadroes();
        wizIr(4);
      });
      campo('pm-tv-wiz-btn-4').addEventListener('click', function () {
        var d = wizDispositivo();
        if (!d) { msg('Dispositivo não encontrado; volte ao passo 1.', 'warn'); return; }
        post(app.dataset.urlDispositivoSalvar, {
          id: d.id, nome: d.nome, local: d.local || '',
          tipo: d.tipo === 'pdv' ? 'pdv' : 'tv',
          grupo_id: parseInt(campo('pm-tv-wiz-grupo').value, 10) || null,
          playlist_id: d.playlist_id || null,
          campanha_id: parseInt(campo('pm-tv-wiz-campanha').value, 10) || null,
          layout_id: d.layout_id || null,
          ativo: true
        }).then(function () {
          return recarregar();
        }).then(function () {
          var atual = wizDispositivo() || d;
          campo('pm-tv-wiz-fim').innerHTML =
            '<div class="pm-tv-conectado"><span>Pronto!</span><span>' +
            esc(atual.nome) + ' (' + esc(atual.codigo) + ')' +
            (atual.grupo_nome ? ' · grupo ' + esc(atual.grupo_nome) : '') +
            ' · exibindo ' + esc((atual.campanha_atual || {}).campanha_nome ||
              (atual.campanha_atual || {}).playlist_nome || 'a campanha padrão') +
            (wiz.conectado ? '' : ' — associe quando quiser pelo passo 3 ou na lista abaixo (Gerar PIN / Código/QR)') +
            '.</span></div>' +
            '<div class="pm-tv-actions"><button type="button" class="pm-tv-btn" id="pm-tv-wiz-reiniciar">Associar outra TV</button></div>';
          campo('pm-tv-wiz-btn-previa').hidden = false;
          var btn = campo('pm-tv-wiz-reiniciar');
          if (btn) btn.addEventListener('click', function () {
            wiz = { passo: 1, dispId: 0, tokenAntes: null, timer: null, conectado: false };
            campo('pm-tv-wiz-nome').value = '';
            campo('pm-tv-wiz-local').value = '';
            campo('pm-tv-wiz-fim').innerHTML = '';
            campo('pm-tv-wiz-btn-previa').hidden = true;
            wizIr(1);
          });
          msg('TV "' + atual.nome + '" configurada.', 'ok');
        }).catch(function (e) { msg(e.message, 'err'); });
      });
      campo('pm-tv-wiz-btn-previa').addEventListener('click', function () {
        if (wiz.dispId) abrirPrevia('dispositivo', wiz.dispId);
      });
    })();

    /* ===== v1.3.0: URL amigável, prévia ao vivo, editor e biblioteca ===== */
    function copiarTexto(texto, rotulo) {
      var feito = function () { msg((rotulo || 'URL') + ' copiada: ' + texto, 'ok'); };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(texto).then(feito).catch(function () {
          window.prompt('Copie a URL:', texto);
        });
      } else { window.prompt('Copie a URL:', texto); }
    }
    (function qrUrlAmigavel() {
      var img = campo('pm-tv-url-qr');
      if (!img || !app.dataset.urlQr || !app.dataset.urlTvAmigavel) return;
      postQr(app.dataset.urlTvAmigavel)
        .then(function (blob) { img.src = URL.createObjectURL(blob); img.hidden = false; })
        .catch(function () { img.hidden = true; });
    })();


    /* Visualizar terminal/grupo: prévia fiel sem registrar exibição. */
    (function ligarVisualizar() {
      var btnVerDisp = campo('pm-tv-btn-ver-dispositivo');
      if (btnVerDisp) btnVerDisp.addEventListener('click', function () {
        var idVer = parseInt((campo('pm-tv-ver-dispositivo') || {}).value, 10) || 0;
        if (!idVer) { msg('Selecione um terminal/dispositivo para visualizar.', 'warn'); return; }
        abrirPrevia('dispositivo', idVer);
      });
      var btnVerGrupo = campo('pm-tv-btn-ver-grupo');
      if (btnVerGrupo) btnVerGrupo.addEventListener('click', function () {
        var idVerG = parseInt((campo('pm-tv-ver-grupo') || {}).value, 10) || 0;
        if (!idVerG) { msg('Selecione um grupo de terminais para visualizar.', 'warn'); return; }
        abrirPrevia('grupo', idVerG);
      });
    })();

    /* ---- Prévia ao vivo ---- */
    var previaTimer = null, previaTick = null, previaDados = null, previaIndice = 0, previaFim = 0;
    function previaFundo(fundo) {
      var palco = campo('pm-tv-previa-palco'); if (!palco) return;
      fundo = fundo || {};
      if (fundo.tipo === 'cor' && fundo.cor) palco.style.background = fundo.cor;
      else if (fundo.tipo === 'imagem' && fundo.imagem_url) {
        palco.style.background = 'url("' + resolveMidia(baseUrl, fundo.imagem_url) + '") center/cover no-repeat';
      } else if (fundo.tipo === 'gradiente' && fundo.cor) {
        palco.style.background = 'linear-gradient(135deg,' + fundo.cor + ',' + (fundo.cor2 || fundo.cor) + ')';
      } else palco.style.background = '';
    }
    function previaSlide() {
      var palco = campo('pm-tv-previa-palco');
      var info = campo('pm-tv-previa-info');
      if (!palco || !previaDados) return;
      var itens = previaDados.itens || [];
      clearTimeout(previaTimer); clearInterval(previaTick);
      var layoutPrevia = previaDados.layout || null;
      var envolverLayout = function (principalHtml) {
        if (!layoutPrevia) return principalHtml;
        var temPrincipal = (layoutPrevia.blocos || []).some(function (b) {
          return b.tipo === 'principal';
        });
        return (temPrincipal ? '' : '<div class="pm-tv-previa-principal">' + principalHtml + '</div>') +
          layoutHtml(layoutPrevia, { base: baseUrl, clima: previaDados.clima,
            empresa: (previaDados.config || {}).nome_empresa,
            widgets: previaDados.widgets || {},
            principalHtml: '<div class="pm-tv-previa-principal">' + principalHtml + '</div>' });
      };
      if (!itens.length) {
        palco.innerHTML = envolverLayout('<div class="pm-tv-previa-texto">Nada passando agora.</div>');
        info.textContent = (previaDados.previa_info || {}).motivo || '' +
          (layoutPrevia ? ' · layout: ' + layoutPrevia.nome + ' (' + (layoutPrevia.origem || '') + ')' : '');
        campo('pm-tv-previa-progresso').style.width = '0';
        tickBlocos(palco);
        return;
      }
      if (previaIndice >= itens.length) previaIndice = 0;
      var it = itens[previaIndice];
      var prox = itens[(previaIndice + 1) % itens.length];
      var dur = Math.max(3, parseInt(it.duracao_segundos, 10) || 10);
      var html = '';
      if (it.tipo === 'imagem' && it.midia_url) {
        html = '<img src="' + esc(resolveMidia(baseUrl, it.midia_url)) + '" alt="">' +
          (it.titulo ? '<div class="pm-tv-previa-titulo">' + esc(it.titulo) + '</div>' : '');
      } else if (it.tipo === 'video' && it.midia_url) {
        html = '<video src="' + esc(resolveMidia(baseUrl, it.midia_url)) + '" muted autoplay loop playsinline></video>';
      } else if (it.tipo === 'relogio') {
        html = '<div><div class="pm-tv-previa-relogio" data-previa-relogio>--:--</div>' +
          '<div class="pm-tv-previa-texto">' + esc((previaDados.config || {}).nome_empresa || it.titulo || '') + '</div></div>';
      } else {
        html = '<div>' + (it.titulo ? '<div class="pm-tv-previa-titulo">' + esc(it.titulo) + '</div>' : '') +
          '<div class="pm-tv-previa-texto">' + esc(it.texto || '') + '</div></div>';
      }
      palco.innerHTML = envolverLayout(html);
      tickBlocos(palco);
      var rel = palco.querySelector('[data-previa-relogio]');
      var tickRelogio = function () {
        if (rel) rel.textContent = new Date().toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
      };
      tickRelogio();
      previaFim = Date.now() + dur * 1000;
      var origemNome = previaDados.campanha ? ('Campanha: ' + previaDados.campanha.nome)
        : (previaDados.playlist ? ('Playlist: ' + previaDados.playlist.nome) : 'Sem conteúdo');
      var tick = function () {
        var resta = Math.max(0, Math.ceil((previaFim - Date.now()) / 1000));
        campo('pm-tv-previa-progresso').style.width =
          Math.min(100, (1 - resta / dur) * 100) + '%';
        info.textContent = origemNome + ' · item ' + (previaIndice + 1) + '/' + itens.length +
          ' (' + (tipoNomes[it.tipo] || it.tipo) + ') · restam ' + resta + 's · próximo: ' +
          (prox.titulo || tipoNomes[prox.tipo] || prox.tipo) +
          ' · ' + ((previaDados.resolucao || {}).motivo || '') +
          (layoutPrevia ? ' · layout: ' + layoutPrevia.nome + ' (' + (layoutPrevia.origem || '') + ')' : '');
        tickRelogio(); tickBlocos(palco);
      };
      tick(); previaTick = setInterval(tick, 500);
      previaTimer = setTimeout(function () { previaIndice++; previaSlide(); }, dur * 1000);
    }
    function abrirPrevia(tipo, id) {
      var fundo = campo('pm-tv-previa-fundo');
      fundo.hidden = false;
      campo('pm-tv-previa-nome').textContent = 'Prévia ao vivo — carregando…';
      campo('pm-tv-previa-origem').textContent = '';
      campo('pm-tv-previa-membros').innerHTML = '';
      campo('pm-tv-previa-palco').innerHTML = '<div class="pm-tv-previa-texto">Carregando…</div>';
      var sep = app.dataset.urlPrevia.indexOf('?') === -1 ? '?' : '&';
      get(app.dataset.urlPrevia + sep + 'tipo=' + encodeURIComponent(tipo) + '&id=' + id)
        .then(function (d) {
          previaDados = d; previaIndice = 0;
          var pi = d.previa_info || {};
          campo('pm-tv-previa-nome').textContent = 'Prévia: ' + (pi.nome || tipo) +
            (pi.passando_agora ? ' · passando agora' : ' · nada passando agora');
          var urlDisp = app.dataset.urlTvAmigavel + (pi.codigo ? '/' + pi.codigo : '');
          campo('pm-tv-previa-origem').innerHTML = esc(pi.motivo || '') +
            '<br>URL do aparelho: <strong>' + esc(urlDisp) + '</strong> ' +
            '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-copiar="' + esc(urlDisp) + '">Copiar</button>';
          previaFundo(d.fundo);
          if (pi.dispositivos && pi.dispositivos.length) {
            campo('pm-tv-previa-membros').innerHTML =
              '<h4>Dispositivos do grupo' + (pi.divergentes ? ' (' + pi.divergentes + ' divergente(s))' : '') + '</h4>' +
              pi.dispositivos.map(function (m) {
                var ex = m.exibindo || {};
                return '<div class="pm-tv-item"><div class="pm-tv-item-info"><strong>' + esc(m.nome) + '</strong> ' +
                  (m.online ? '<span class="pm-tv-online">● Online</span>' : '<span class="pm-tv-offline">○ Offline</span>') +
                  (m.divergente ? ' <span class="pm-tv-selo pm-tv-selo-off">Divergente do grupo</span>' : '') +
                  '<br><span class="pm-tv-muted">Exibindo: ' +
                  esc(ex.campanha_nome || (ex.playlist_nome ? 'playlist ' + ex.playlist_nome : 'nada')) +
                  ' — ' + esc(ex.motivo || '') + '</span></div></div>';
              }).join('');
          }
          previaSlide();
        })
        .catch(function (e) {
          campo('pm-tv-previa-palco').innerHTML =
            '<div class="pm-tv-previa-texto">' + esc(e.message) + '</div>';
        });
    }
    function fecharPrevia() {
      campo('pm-tv-previa-fundo').hidden = true;
      clearTimeout(previaTimer); clearInterval(previaTick); previaDados = null;
    }
    if (campo('pm-tv-previa-fechar')) campo('pm-tv-previa-fechar').addEventListener('click', fecharPrevia);
    if (campo('pm-tv-previa-fundo')) campo('pm-tv-previa-fundo').addEventListener('click', function (ev) {
      if (ev.target === this) fecharPrevia();
    });

    /* Editor de imagem: pm_tv_editor.js (Paint, pm-paint-canvas).
     * O editor antigo (pm-ed-canvas) foi removido na v2.0.0;
     * a biblioteca abaixo (edBiblioteca) e preservada. */
    function edBiblioteca() {
      var box = campo('pm-ed-biblioteca'); if (!box) return;
      var buscaEl = campo('pm-tv-bib-busca');
      var busca = buscaEl ? buscaEl.value.trim() : '';
      var urlBib = app.dataset.urlBiblioteca + (busca
        ? (app.dataset.urlBiblioteca.indexOf('?') >= 0 ? '&' : '?') +
          'busca=' + encodeURIComponent(busca) : '');
      get(urlBib).then(function (d) {
        if (campo('pm-tv-imagem-padrao') && document.activeElement !== campo('pm-tv-imagem-padrao')) {
          campo('pm-tv-imagem-padrao').value = d.imagem_padrao_url || '';
          atualizarPreviewMidia('pm-tv-imagem-padrao');
        }
        var midias = d.midias || [];
        box.innerHTML = midias.length ? midias.map(function (m) {
          var thumb = m.tipo === 'video'
            ? '<video src="' + esc(resolveMidia(baseUrl, m.url)) + '" muted preload="metadata"></video>'
            : '<img src="' + esc(resolveMidia(baseUrl, m.url)) + '" alt="" loading="lazy">';
          return '<figure>' + thumb + '<figcaption><strong>' + esc(m.nome) + '</strong>' +
            (m.padrao ? ' <span class="pm-tv-selo">imagem padrão</span>' : '') + '<br>' +
            esc(m.tipo) + ' · ' + esc(m.origem) + ' · ' +
            Math.max(1, Math.round(m.tamanho_bytes / 1024)) + ' KB<br>' +
            '<span class="pm-tv-codigo">' + esc(m.url) + '</span></figcaption>' +
            '<div class="pm-tv-editor-botoes">' +
            (m.tipo === 'imagem'
              ? '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-ed-abrir="' + esc(m.url) + '">Abrir no editor</button>' : '') +
            '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-ed-usar-item="' + esc(m.url) + '">Item playlist</button>' +
            '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-ed-usar-citem="' + esc(m.url) + '">Item campanha</button>' +
            (m.tipo === 'imagem'
              ? '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-definir-padrao="' + esc(m.url) + '">Imagem padrão</button>' : '') +
            (m.id ? '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-midia-renomear="' + m.id + '" data-midia-nome="' + esc(m.nome) + '">Renomear</button>' : '') +
            '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-midia-conferir="' + esc(m.url) + '">Conferir</button>' +
            '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-midia-excluir="' + (m.id || 0) + '" data-midia-url="' + esc(m.url) + '">Excluir</button>' +
            '</div></figure>';
        }).join('') : '<p class="pm-tv-muted">Biblioteca vazia. Envie mídia num item ou crie no editor.</p>';
      }).catch(function (e) { box.innerHTML = '<p class="pm-tv-muted">' + esc(e.message) + '</p>'; });
    }
    if (campo('pm-ed-biblioteca-atualizar')) {
      campo('pm-ed-biblioteca-atualizar').addEventListener('click', edBiblioteca);
    }
    if (campo('pm-tv-bib-conferir')) {
      campo('pm-tv-bib-conferir').addEventListener('click', function () {
        msg('Conferindo a biblioteca… URL externa pode demorar alguns segundos.', 'ok');
        post(app.dataset.urlMidiaConferir, {}).then(function (d) {
          var quebradas = (d.resultados || []).filter(function (r) { return !r.ok; });
          msg(d.quebradas
            ? 'Mídia quebrada (' + d.quebradas + ' de ' + d.conferidas + '): ' +
              quebradas.map(function (r) { return r.nome + ' — ' + r.detalhe; }).join('; ')
            : 'Biblioteca conferida: ' + d.conferidas + ' mídia(s), nenhuma quebrada.',
            d.quebradas ? 'warn' : 'ok');
        }).catch(function (e) { msg(e.message, 'err'); });
      });
    }
    if (campo('pm-tv-bib-limpar-orfas')) {
      campo('pm-tv-bib-limpar-orfas').addEventListener('click', function () {
        if (!window.confirm('Excluir as mídias órfãs (sem uso em item, fundo, layout ou imagem padrão)?')) return;
        post(app.dataset.urlMidiaLimparOrfas, {}).then(function (d) {
          msg(d.total ? d.total + ' mídia(s) órfã(s) excluída(s).' : 'Nenhuma mídia órfã.', 'ok');
          edBiblioteca();
        }).catch(function (e) { msg(e.message, 'err'); });
      });
    }
    ['csv', 'xls'].forEach(function (formato) {
      var btnExp = campo('pm-tv-rel-exportar-' + formato);
      if (btnExp) btnExp.addEventListener('click', function () {
        window.location.href = app.dataset.urlRelatoriosExportar +
          (app.dataset.urlRelatoriosExportar.indexOf('?') >= 0 ? '&' : '?') + 'formato=' + formato;
      });
    });
    if (campo('pm-tv-bib-busca')) {
      campo('pm-tv-bib-busca').addEventListener('input', edBiblioteca);
    }
    if (campo('pm-tv-bib-url-adicionar')) {
      campo('pm-tv-bib-url-adicionar').addEventListener('click', function () {
        var url = campo('pm-tv-bib-url').value.trim();
        if (!url) { msg('Cole a URL da imagem/vídeo.', 'warn'); return; }
        post(app.dataset.urlMidiaUrl, { url: url,
          titulo: campo('pm-tv-bib-url-titulo').value.trim() })
          .then(function (d) {
            msg('URL adicionada à biblioteca: ' + d.url + (d.aviso ? ' — ' + d.aviso : ''),
              d.aviso ? 'warn' : 'ok');
            campo('pm-tv-bib-url').value = ''; campo('pm-tv-bib-url-titulo').value = '';
            edBiblioteca();
          }).catch(function (e) { msg(e.message, 'err'); });
      });
    }
    function salvarImagemPadrao(url) {
      return post(app.dataset.urlMidiaPadrao, { url: url || '' }).then(function (d) {
        estado.config = estado.config || {};
        estado.config.imagem_padrao_url = d.imagem_padrao_url || '';
        if (campo('pm-tv-imagem-padrao')) {
          campo('pm-tv-imagem-padrao').value = d.imagem_padrao_url || '';
          atualizarPreviewMidia('pm-tv-imagem-padrao');
        }
        msg(d.imagem_padrao_url
          ? 'Imagem padrão definida: sem mídia, a TV/protetor/fundo mostram ela.'
          : 'Imagem padrão removida.', 'ok');
        edBiblioteca();
      }).catch(function (e) { msg(e.message, 'err'); });
    }
    if (campo('pm-tv-imagem-padrao-salvar')) {
      campo('pm-tv-imagem-padrao-salvar').addEventListener('click', function () {
        salvarImagemPadrao(campo('pm-tv-imagem-padrao').value.trim());
      });
    }
    if (campo('pm-tv-imagem-padrao-limpar')) {
      campo('pm-tv-imagem-padrao-limpar').addEventListener('click', function () {
        salvarImagemPadrao('');
      });
    }
    app.addEventListener('click', function (ev) {
      var b = ev.target.closest('button'); if (!b) return;
      if (b.dataset.midiaExcluir !== undefined && b.dataset.midiaUrl) {
        if (!window.confirm('Excluir esta mídia da biblioteca?')) return;
        post(app.dataset.urlMidiaExcluir, { id: parseInt(b.dataset.midiaExcluir, 10) || 0,
          url: b.dataset.midiaUrl }).then(function () {
          msg('Mídia excluída.', 'ok'); edBiblioteca();
        }).catch(function (e) {
          if (window.confirm(e.message + '\n\nExcluir mesmo assim?')) {
            post(app.dataset.urlMidiaExcluir, { id: parseInt(b.dataset.midiaExcluir, 10) || 0,
              url: b.dataset.midiaUrl, confirmar: true }).then(function () {
              msg('Mídia excluída (estava em uso).', 'warn'); edBiblioteca();
            }).catch(function (e2) { msg(e2.message, 'err'); });
          }
        });
      } else if (b.dataset.midiaRenomear) {
        var novoNome = window.prompt('Novo nome da mídia:', b.dataset.midiaNome || '');
        if (novoNome && novoNome.trim()) {
          post(app.dataset.urlMidiaRenomear, { id: parseInt(b.dataset.midiaRenomear, 10),
            nome: novoNome.trim() }).then(function () {
            msg('Mídia renomeada.', 'ok'); edBiblioteca();
          }).catch(function (e) { msg(e.message, 'err'); });
        }
      } else if (b.dataset.midiaConferir) {
        post(app.dataset.urlMidiaConferir, { url: b.dataset.midiaConferir }).then(function (d) {
          msg((d.ok ? 'Mídia ok: ' : 'Mídia quebrada: ') + d.detalhe, d.ok ? 'ok' : 'warn');
        }).catch(function (e) { msg(e.message, 'err'); });
      } else if (b.dataset.copiar) copiarTexto(b.dataset.copiar);
      else if (b.dataset.visualizarTipo) abrirPrevia(b.dataset.visualizarTipo, parseInt(b.dataset.visualizarId, 10));
      else if (b.dataset.definirPadrao) {
        salvarImagemPadrao(b.dataset.definirPadrao);
      } else if (b.dataset.edUsarItem || b.dataset.edUsarCitem) {
        var campoMidia = b.dataset.edUsarItem ? 'pm-tv-item-midia' : 'pm-tv-citem-midia';
        preencherMidia(campoMidia, b.dataset.edUsarItem || b.dataset.edUsarCitem);
        app.querySelector('[data-aba="' + (b.dataset.edUsarItem ? 'playlists' : 'campanhas') + '"]').click();
        campo(campoMidia).scrollIntoView({ block: 'center' });
        msg('Mídia preenchida no item — confira playlist/campanha, duração e salve o item.', 'ok');
      }
    });


    /* ===== v1.5.0: Mensagens e Chamadas (admin) ===== */
    var destinosMsg = null;
    var historicoMsg = [];
    var mensagensCarregadas = false;
    var msgTipoNomes = { chamada_caixa: 'Chamada de cliente',
      solicitacao_caixa: 'Chamada de supervisor',
      emergencia_caixa: 'Emergência',
      notificacao_sistema: 'Notificação do sistema',
      mensagem_admin: 'Mensagem do administrador' };
    var msgSituacaoNomes = { cliente: 'Cliente', supervisor: 'Supervisor',
      sistema: 'Sistema', admin: 'Administrador' };
    var msgDestinoNomes = { todos: 'Todos', grupo_tv: 'Grupos de TV',
      grupo_pdv: 'Grupos de PDV', grupo: 'Grupo', dispositivo: 'Dispositivo',
      caixa: 'Caixa', terminal: 'Terminal' };
    var msgAcaoNomes = { confirmada: 'Confirmada', recusada: 'Recusada',
      fechada: 'Fechada', exibida: 'Exibida na tela' };
    var msgSomNomes = { sino: 'Sino', campainha: 'Campainha', alerta: 'Alerta',
      suave: 'Suave', nenhum: 'Sem som' };

    function chamadaConfigTexto() {
      var cfg = estado.config || {};
      var el = campo('pm-tv-chamada-config-atual');
      if (!el) return;
      if (!cfg.chamada_destino_tipo && !cfg.chamada_som) {
        el.textContent = 'Destino atual: ainda não informado pelo Painel ' +
          '(vale o padrão da central de configurações).';
        return;
      }
      var destino = { todos_tv: 'todas as TVs', grupo: 'um grupo',
        dispositivo: 'um dispositivo' }[cfg.chamada_destino_tipo] ||
        cfg.chamada_destino_tipo || 'todas as TVs';
      if ((cfg.chamada_destino_tipo === 'grupo' ||
           cfg.chamada_destino_tipo === 'dispositivo') && cfg.chamada_destino_id) {
        destino += ' (#' + cfg.chamada_destino_id + ')';
      }
      var partes = ['Destino atual: ' + destino];
      if (cfg.chamada_som) partes.push('som ' + (msgSomNomes[cfg.chamada_som] || cfg.chamada_som));
      if (cfg.chamada_volume != null && cfg.chamada_volume !== '') {
        partes.push('volume ' + cfg.chamada_volume + '%');
      }
      if (cfg.chamada_repetir != null) {
        partes.push(cfg.chamada_repetir ? 'repete até confirmar' : 'não repete');
      }
      if (cfg.chamada_duracao_segundos) partes.push(cfg.chamada_duracao_segundos + 's na tela');
      if (cfg.chamada_voz_ativa != null) {
        partes.push(cfg.chamada_voz_ativa ? 'fala o caixa (voz pt-BR)' : 'voz desligada');
      }
      if (cfg.chamada_voz_nome) partes.push('voz "' + cfg.chamada_voz_nome + '"');
      el.textContent = partes.join(' · ') + '.';
    }

    function sincronizarDestinoMensagem() {
      var tipo = campo('pm-tv-msg-destino-tipo').value;
      var box = campo('pm-tv-msg-destino-box');
      var sel = campo('pm-tv-msg-destino-id');
      var rotulo = campo('pm-tv-msg-destino-rotulo');
      var d = destinosMsg || {};
      var opcoes = [];
      if (tipo === 'grupo') {
        rotulo.textContent = 'Grupo';
        opcoes = (d.grupos || []).map(function (g) {
          return { id: g.id, nome: g.nome + ' (' + (g.tipo === 'pdv' ? 'PDV' : 'TV') + ')' +
            (g.ativo === false || g.ativo === 0 ? ' — inativo' : '') };
        });
      } else if (tipo === 'dispositivo') {
        rotulo.textContent = 'Dispositivo';
        opcoes = (d.dispositivos || []).map(function (x) {
          return { id: x.id, nome: x.nome + ' (' + (x.tipo === 'pdv' ? 'PDV' : 'TV') + ')' +
            (x.local ? ' — ' + x.local : '') + (x.online ? ' · online' : ' · offline') };
        });
      } else if (tipo === 'caixa') {
        rotulo.textContent = 'Caixa';
        opcoes = (d.caixas || []).map(function (c) {
          return { id: c.id, nome: c.nome || ('Caixa ' + (c.numero != null ? c.numero : c.id)) };
        });
      } else if (tipo === 'terminal') {
        rotulo.textContent = 'Terminal';
        var caixaNome = {};
        (d.caixas || []).forEach(function (c) { caixaNome[c.id] = c.nome; });
        opcoes = (d.terminais || []).map(function (t) {
          return { id: t.id, nome: t.nome +
            (caixaNome[t.caixa_id] ? ' — ' + caixaNome[t.caixa_id] : '') };
        });
      }
      box.hidden = !opcoes.length && ['todos', 'grupo_tv', 'grupo_pdv'].indexOf(tipo) >= 0;
      if (['grupo', 'dispositivo', 'caixa', 'terminal'].indexOf(tipo) >= 0) {
        box.hidden = false;
        sel.innerHTML = opcoes.length
          ? opcoes.map(function (o) {
              return '<option value="' + esc(o.id) + '">' + esc(o.nome) + '</option>';
            }).join('')
          : '<option value="">Nenhum cadastrado/ativo</option>';
      }
    }

    function carregarDestinosMensagem() {
      if (!app.dataset.urlDestinos) return Promise.resolve();
      return get(app.dataset.urlDestinos).then(function (d) {
        destinosMsg = d || {};
        var info = campo('pm-tv-msg-destinos-info');
        if (info) {
          info.textContent = (destinosMsg.grupos || []).length + ' grupo(s) · ' +
            (destinosMsg.dispositivos || []).length + ' dispositivo(s) · ' +
            (destinosMsg.caixas || []).length + ' caixa(s) · ' +
            (destinosMsg.terminais || []).length + ' terminal(is)';
        }
        sincronizarDestinoMensagem();
        var chamadas = destinosMsg.chamadas || {};
        var elDest = campo('pm-tv-chamadas-destinos-atual');
        if (elDest && chamadas.cliente) {
          elDest.textContent = 'Destinos atuais — TV de chamada de cliente: ' +
            (chamadas.cliente.destino_nome || '—') + ' · Supervisor: ' +
            ((chamadas.supervisor || {}).destino_nome || '—') +
            (chamadas.aviso ? ' ⚠️ ' + chamadas.aviso : '');
        }
        renderDiagnosticoComunicacao(destinosMsg.diagnostico);
        var notif = destinosMsg.notificacoes_sistema || {};
        var elNotif = campo('pm-tv-notificacoes-sistema-atual');
        if (elNotif) {
          var avisos = (notif.atuais || notif.avisos_atuais || []).map(function (a) { return a.titulo; });
          elNotif.textContent = 'Notificações do sistema: ' +
            (notif.ativas ? 'ligadas' : 'desligadas (central de configurações)') +
            (avisos.length ? ' · avisos atuais: ' + avisos.join('; ')
              : ' · nenhum aviso do sistema agora') +
            ' (fonte: avisos derivados da base pelo Painel — manutenção, estoque baixo, OS atrasadas, lançamentos vencidos; só contagens, sem dados de cliente).';
        }
      }).catch(function (e) {
        var info = campo('pm-tv-msg-destinos-info');
        if (info) info.textContent = 'Destinos indisponíveis: ' + e.message;
        sincronizarDestinoMensagem();
      });
    }

    function renderDiagnosticoComunicacao(diag) {
      var box = campo('pm-tv-comunicacao-diagnostico');
      if (!box) return;
      if (!diag) {
        box.innerHTML = '<strong>Diagnóstico de entrega das chamadas</strong>' +
          '<p class="pm-tv-muted pm-tv-muted-margem">Diagnóstico indisponível ' +
          '(Painel sem a rota nova?). Atualize o Painel/módulo e clique em Atualizar.</p>';
        return;
      }
      function linhaDestino(rotulo, d) {
        if (!d) return '';
        var alvo = d.alvo || {};
        return '<p class="pm-tv-muted pm-tv-muted-margem"><strong>' + esc(rotulo) +
          ':</strong> ' + esc(d.destino_nome || '—') + ' · ' +
          (alvo.total_dispositivos || 0) + ' dispositivo(s), ' +
          (alvo.online || 0) + ' online, ' + (alvo.vinculados || 0) + ' vinculado(s)' +
          (d.aviso ? ' ⚠️ ' + esc(d.aviso) : '') +
          (alvo.motivo_sem_entrega ? ' ⚠️ ' + esc(alvo.motivo_sem_entrega) : '') + '</p>';
      }
      function linhaUltima(rotulo, u) {
        if (!u || !u.mensagem) {
          return '<p class="pm-tv-muted pm-tv-muted-margem"><strong>' + esc(rotulo) +
            ':</strong> nenhuma registrada ainda.</p>';
        }
        var m = u.mensagem;
        return '<p class="pm-tv-muted pm-tv-muted-margem"><strong>' + esc(rotulo) +
          ':</strong> ' + esc(fmtDataHora(m.criado_em)) + ' · destino ' +
          esc(m.destino_nome || m.destino_tipo || '—') + ' · <strong>' +
          esc(u.estado_rotulo || u.estado || '—') + '</strong>' +
          (u.motivo ? ' ⚠️ ' + esc(u.motivo) : '') + '</p>';
      }
      var sv = diag.som_voz || {};
      var disps = (diag.dispositivos || []).map(function (d) {
        return esc(d.nome) + ' (' + (d.tipo === 'pdv' ? 'PDV' : 'TV') + ', ' +
          (d.ativo ? (d.online ? 'online' : 'offline') : 'inativo') +
          (d.vinculado ? ', vinculado' : ', sem vínculo') + ')';
      }).join(' · ');
      box.innerHTML = '<strong>Diagnóstico de entrega das chamadas</strong>' +
        linhaDestino('TV de chamada de cliente', diag.destino_cliente) +
        linhaDestino('Destino do supervisor', diag.destino_supervisor) +
        '<p class="pm-tv-muted pm-tv-muted-margem"><strong>Som/voz:</strong> chamada ' +
          esc(msgSomNomes[sv.chamada_som] || sv.chamada_som || '—') + ', voz ' +
          (sv.chamada_voz_ativa ? 'ligada' : 'DESLIGADA') + ' · supervisor voz ' +
          (sv.solicitacao_voz_ativa ? 'ligada' : 'desligada') + ' · mensagem voz ' +
          (sv.mensagem_voz_ativa ? 'ligada' : 'desligada') + '. ' +
          esc(sv.orientacao || '') + '</p>' +
        linhaUltima('Última chamada de cliente', (diag.ultimas || {}).cliente) +
        linhaUltima('Última solicitação de supervisor', (diag.ultimas || {}).supervisor) +
        linhaUltima('Última mensagem do administrador', (diag.ultimas || {}).admin) +
        '<p class="pm-tv-muted pm-tv-muted-margem"><strong>Dispositivos:</strong> ' +
          (disps || 'nenhum cadastrado') + '</p>' +
        '';
    }

    function renderHistoricoMensagem() {
      var box = campo('pm-tv-msg-historico');
      if (!box) return;
      var busca = (campo('pm-tv-msg-busca').value || '').trim().toLowerCase();
      var lista = historicoMsg.filter(function (m) {
        if (!busca) return true;
        return JSON.stringify(m).toLowerCase().indexOf(busca) >= 0;
      });
      if (!lista.length) {
        box.innerHTML = '<p class="pm-tv-muted">' +
          (historicoMsg.length ? 'Nada no histórico para essa busca.'
            : 'Nenhuma mensagem ou chamada registrada ainda.') + '</p>';
        return;
      }
      box.innerHTML = lista.map(function (m) {
        var origem = m.origem || {};
        var destino = m.destino_nome ||
          ((msgDestinoNomes[m.destino_tipo] || m.destino_tipo || '—') +
            (m.destino_id ? ' #' + m.destino_id : ''));
        var entregas = (m.entregas || []).map(function (e) {
          return '<div class="pm-tv-msg-entrega">' +
            '<span><strong>' + esc(e.dispositivo_nome || e.caixa_nome ||
              e.destino_chave || 'Destino') + '</strong></span>' +
            '<span>Exibida: ' + esc(fmtDataHora(e.exibida_em)) + '</span>' +
            (e.acao
              ? '<span class="' + (e.acao === 'confirmada'
                  ? 'pm-tv-msg-acao-ok' : 'pm-tv-msg-acao-nao') + '">' +
                esc(msgAcaoNomes[e.acao] || e.acao) + '</span>' +
                '<span>por ' + esc(e.usuario_nome || '—') + ' em ' +
                esc(fmtDataHora(e.acao_em)) + '</span>'
              : '<span>Sem ação registrada</span>') +
            '</div>';
        }).join('');
        return '<div class="pm-tv-msg-item">' +
          '<div class="pm-tv-msg-topo"><span><strong>' +
            esc(m.categoria === 'emergencia' ? 'Emergência'
              : (msgTipoNomes[m.tipo] || m.tipo || 'Mensagem')) + '</strong>' +
            (m.situacao ? ' <span class="pm-tv-selo">' +
              esc(msgSituacaoNomes[m.situacao] || m.situacao) + '</span>' : '') +
            (m.status ? ' <span class="pm-tv-selo">' + esc(m.status) + '</span>' : '') +
            '</span><span class="pm-tv-muted">' + esc(fmtDataHora(m.criado_em)) + '</span></div>' +
          (m.titulo ? '<div class="pm-tv-msg-texto">' + esc(m.titulo) + '</div>' : '') +
          '<div class="pm-tv-msg-texto">' + esc(m.texto || '') + '</div>' +
          '<div class="pm-tv-muted">Destino: ' + esc(destino) +
            (origem.caixa_nome ? ' · Origem: ' + esc(origem.caixa_nome) +
              (origem.terminal_nome ? ' / ' + esc(origem.terminal_nome) : '') +
              (origem.usuario_nome ? ' · ' + esc(origem.usuario_nome) : '') : '') +
            (m.remetente_nome ? ' · Remetente: ' + esc(m.remetente_nome) : '') +
            (m.motivo ? ' · Motivo: ' + esc(m.motivo) : '') +
            (m.som ? ' · Som: ' + esc(msgSomNomes[m.som] || m.som) : '') +
          '</div>' +
          (entregas ? '<div class="pm-tv-msg-entregas">' + entregas + '</div>'
            : '<p class="pm-tv-muted">Sem entrega registrada ainda (TV offline ou aguardando).</p>') +
          '</div>';
      }).join('');
    }

    function carregarHistoricoMensagem() {
      var box = campo('pm-tv-msg-historico');
      if (!app.dataset.urlMensagensHistorico) return Promise.resolve();
      var limite = parseInt(campo('pm-tv-msg-limite').value, 10) || 100;
      var url = app.dataset.urlMensagensHistorico +
        (app.dataset.urlMensagensHistorico.indexOf('?') >= 0 ? '&' : '?') +
        'limite=' + limite;
      return get(url).then(function (d) {
        historicoMsg = (d && d.mensagens) || [];
        renderHistoricoMensagem();
      }).catch(function (e) {
        if (box) box.innerHTML = '<p class="pm-tv-muted">Histórico indisponível: ' +
          esc(e.message) + '</p>';
      });
    }

    function listarVozesAdmin() {
      var sel = campo('pm-tv-voz-lista');
      if (!sel) return;
      if (!window.speechSynthesis) {
        sel.innerHTML = '<option value="">Este navegador não tem voz sintetizada</option>';
        return;
      }
      var vozes = (speechSynthesis.getVoices() || []).filter(function (v) {
        return /^pt/i.test(v.lang || '');
      });
      sel.innerHTML = vozes.length
        ? vozes.map(function (v) {
            return '<option value="' + esc(v.name) + '">' + esc(v.name) +
              ' (' + esc(v.lang) + ')</option>';
          }).join('')
        : '<option value="">Nenhuma voz em português neste navegador</option>';
      var configurada = (estado.config || {}).chamada_voz_nome;
      if (configurada) sel.value = configurada;
    }
    if (window.speechSynthesis && speechSynthesis.addEventListener) {
      speechSynthesis.addEventListener('voiceschanged', listarVozesAdmin);
    }
    if (campo('pm-tv-voz-testar')) {
      campo('pm-tv-voz-testar').addEventListener('click', function () {
        if (!window.speechSynthesis) {
          msg('Este navegador não tem voz sintetizada (speechSynthesis).', 'warn');
          return;
        }
        var nome = campo('pm-tv-voz-lista').value;
        var fraseEl = campo('pm-tv-voz-frase');
        var frase = (fraseEl && fraseEl.value.trim()) ||
          'Maria, por favor, dirija-se ao Caixa 2. Obrigado!';
        var statusVoz = campo('pm-tv-voz-status');
        var fala = new SpeechSynthesisUtterance(frase);
        fala.lang = 'pt-BR';
        var voz = vozDemoMelhorVoz(nome ||
          (estado.config || {}).chamada_voz_nome);
        if (voz) fala.voice = voz;
        var vel = parseFloat((estado.config || {}).chamada_voz_velocidade);
        fala.rate = isNaN(vel) ? 1 : Math.max(0.5, Math.min(2, vel));
        var vol = parseFloat((estado.config || {}).chamada_volume);
        fala.volume = (isNaN(vol) ? 80 : Math.max(0, Math.min(100, vol))) / 100;
        fala.onstart = function () {
          if (statusVoz) statusVoz.textContent =
            'Falando' + (voz ? ' com "' + voz.name + '"' : '') + '…';
        };
        fala.onend = function () {
          if (statusVoz) statusVoz.textContent = 'Demonstração terminou.';
        };
        fala.onerror = function (ev) {
          if (statusVoz) statusVoz.textContent = 'A voz não tocou (' +
            ((ev && ev.error) || 'erro') + '). Toque na tela e tente de novo.';
        };
        speechSynthesis.cancel();
        speechSynthesis.speak(fala);
        if (statusVoz) statusVoz.textContent = 'Preparando a voz…';
      });
      if (campo('pm-tv-voz-parar')) {
        campo('pm-tv-voz-parar').addEventListener('click', function () {
          if (window.speechSynthesis) speechSynthesis.cancel();
          var statusVoz = campo('pm-tv-voz-status');
          if (statusVoz) statusVoz.textContent = 'Demonstração parada.';
        });
      }
      campo('pm-tv-voz-copiar').addEventListener('click', function () {
        var nome = campo('pm-tv-voz-lista').value;
        if (!nome) { msg('Nenhuma voz selecionada para copiar.', 'warn'); return; }
        copiarTexto(nome, 'Nome da voz');
      });
    }

    /* v2.0.2: ouvir os sons no admin — prévia por opção ao lado do
     * seletor "Som na tela" da mensagem, mesmo gerador da exibição,
     * no volume configurado da chamada (estado.config; o admin não
     * tem campo de volume próprio). Ouvir não muda a seleção. */
    function atualizarPreviaSomAdmin() {
      var sel = campo('pm-tv-msg-som');
      var selecionado = sel ? sel.value : '';
      document.querySelectorAll('[data-pm-msg-som-previa]').forEach(function (btn) {
        var ativo = btn.dataset.pmMsgSomPrevia === selecionado;
        btn.classList.toggle('pm-tv-som-selecionado', ativo);
        btn.setAttribute('aria-pressed', ativo ? 'true' : 'false');
      });
    }
    document.querySelectorAll('[data-pm-msg-som-previa]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var nome = btn.dataset.pmMsgSomPrevia;
        var vol = parseFloat((estado.config || {}).chamada_volume);
        var statusSom = campo('pm-tv-msg-som-status');
        if (statusSom) {
          statusSom.textContent = somPreviaStatus(
            tocarPreviaSom(nome, isNaN(vol) ? 80 : vol), nome);
        }
      });
    });
    if (campo('pm-tv-msg-som')) {
      campo('pm-tv-msg-som').addEventListener('change', atualizarPreviaSomAdmin);
      atualizarPreviaSomAdmin();
    }

    function abrirMensagens() {
      chamadaConfigTexto();
      listarVozesAdmin();
      if (mensagensCarregadas) return;
      mensagensCarregadas = true;
      carregarDestinosMensagem();
      carregarHistoricoMensagem();
    }

    if (campo('pm-tv-msg-destino-tipo')) {
      campo('pm-tv-msg-destino-tipo').addEventListener('change', sincronizarDestinoMensagem);
      campo('pm-tv-msg-busca').addEventListener('input', renderHistoricoMensagem);
      campo('pm-tv-msg-limite').addEventListener('change', carregarHistoricoMensagem);
      campo('pm-tv-btn-msg-atualizar').addEventListener('click', function () {
        carregarDestinosMensagem();
        carregarHistoricoMensagem();
        chamadaConfigTexto();
      });
      campo('pm-tv-btn-enviar-mensagem').addEventListener('click', function () {
        var texto = campo('pm-tv-msg-texto').value.trim();
        if (!texto) {
          msg('Escreva o texto da mensagem antes de enviar.', 'warn');
          campo('pm-tv-msg-texto').focus();
          return;
        }
        var tipo = campo('pm-tv-msg-destino-tipo').value;
        var destinoId = parseInt(campo('pm-tv-msg-destino-id').value, 10) || null;
        if (['grupo', 'dispositivo', 'caixa', 'terminal'].indexOf(tipo) >= 0 && !destinoId) {
          msg('Escolha o destino específico (ou cadastre/ative um primeiro).', 'warn');
          return;
        }
        var btn = campo('pm-tv-btn-enviar-mensagem');
        btn.disabled = true;
        post(app.dataset.urlMensagemEnviar, {
          texto: texto,
          titulo: campo('pm-tv-msg-titulo').value.trim() || null,
          destino_tipo: tipo,
          destino_id: destinoId,
          som: campo('pm-tv-msg-som').value || null,
          duracao_segundos: parseInt(campo('pm-tv-msg-duracao').value, 10) || null,
          expira_segundos: parseInt(campo('pm-tv-msg-expira').value, 10) || null
        }).then(function (d) {
          var avisoEntrega = d && d.aviso;
          msg('Mensagem enviada para ' +
            (msgDestinoNomes[tipo] || tipo).toLowerCase() +
            '. Acompanhe a exibição/confirmação no histórico.' +
            (avisoEntrega ? ' ⚠️ ' + avisoEntrega : ''),
            avisoEntrega ? 'warn' : 'ok');
          campo('pm-tv-msg-texto').value = '';
          campo('pm-tv-msg-titulo').value = '';
          carregarDestinosMensagem();
          return carregarHistoricoMensagem();
        }).catch(function (e) { msg(e.message, 'err'); })
          .then(function () { btn.disabled = false; });
      });
    }

    /* ================= Editor de layout (aba Layout) =================
     * Modelo 16:9: área principal (0,0,74x88) + coluna lateral
     * (74,0,26x88) + rodapé fino (0,88,100x12). O formato salvo
     * (tvBlocosValidar no Painel) não tem região: região+ordem+peso
     * viram x/y/w/h em % sem sobreposição (mínimo 4,5% por widget,
     * acima do mínimo de 4% do backend). Arrastar: HTML5 drag
     * (mouse, paleta e widgets) + Pointer Events (toque/caneta,
     * com reordenação ao vivo) + botões subir/descer/região
     * (teclado/celular). Prévia com dados reais: empresa/imagem
     * padrão do estado, hora do aparelho e clima via ajax_clima.
     * Salvar/aplicar/excluir reusam post() (fila serial + CSRF). */
    var layRegioes = {
      principal: { x: 0, y: 0, w: 74, h: 88, rotulo: 'Área principal', horizontal: false },
      lateral: { x: 74, y: 0, w: 26, h: 88, rotulo: 'Coluna lateral', horizontal: false },
      rodape: { x: 0, y: 88, w: 100, h: 12, rotulo: 'Rodapé', horizontal: true }
    };
    var layTipos = ['principal', 'relogio', 'clima', 'empresa', 'saudacao',
      'texto', 'logo', 'preco', 'midia', 'chamadas', 'mensagens',
      'campanhas', 'barra'];
    var lay = { id: null, blocos: [], sel: null, sujo: false,
      clima: null, climaBuscado: false, iniciado: false };
    var laySeq = 0;
    function layEmpresa() { return (estado.config || {}).nome_empresa || ''; }
    function layNovoBloco(tipo, regiao) {
      laySeq++;
      var b = { id: tipo + '-' + Date.now().toString(36) + '-' + laySeq,
        tipo: tipo, regiao: regiao || (tipo === 'principal' ? 'principal'
          : (tipo === 'barra' ? 'rodape' : 'lateral')),
        peso: tipo === 'principal' ? 6 : 2, titulo: '', texto: '',
        preco: '', midia_url: null, cor_fundo: null, cor_texto: null,
        tamanho_fonte: 100, alinhamento: 'centro', mostrar_data: true,
        mostrar_hora: true, mostrar_clima: true, quantidade: 5 };
      if (tipo === 'barra') { b.cor_fundo = '#150f23'; b.cor_texto = '#ffffff'; b.peso = 6; }
      if (tipo === 'clima') b.titulo = 'Previsão do tempo';
      if (tipo === 'logo') b.titulo = layEmpresa();
      if (tipo === 'texto') { b.titulo = 'Aviso'; b.texto = 'Texto do aviso'; }
      if (tipo === 'preco') { b.titulo = 'Oferta'; b.preco = 'R$ 0,00'; }
      return b;
    }
    function layModeloNovo() {
      lay.id = null; lay.sujo = false;
      lay.blocos = [layNovoBloco('principal', 'principal'),
        layNovoBloco('relogio', 'lateral'), layNovoBloco('clima', 'lateral'),
        layNovoBloco('barra', 'rodape')];
      lay.sel = lay.blocos[0].id;
      campo('pm-tv-lay-id').value = '';
      campo('pm-tv-lay-nome').value = '';
      campo('pm-tv-lay-descricao').value = '';
      campo('pm-tv-lay-ativo').checked = true;
      campo('pm-tv-lay-padrao').checked = false;
    }
    /* Região+ordem+peso -> coordenadas % sem sobreposição. */
    function layCoordenadas() {
      var saida = [];
      Object.keys(layRegioes).forEach(function (nome) {
        var reg = layRegioes[nome];
        var lista = lay.blocos.filter(function (b) { return b.regiao === nome; });
        if (!lista.length) return;
        var total = reg.horizontal ? reg.w : reg.h;
        var minimo = 4.5;
        var resto = Math.max(0, total - minimo * lista.length);
        var somaPeso = lista.reduce(function (s, b) {
          return s + Math.max(0.5, Math.min(10, b.peso || 2));
        }, 0) || 1;
        var cursor = reg.horizontal ? reg.x : reg.y;
        lista.forEach(function (b) {
          var peso = Math.max(0.5, Math.min(10, b.peso || 2));
          var tamanho = minimo + resto * peso / somaPeso;
          var copia = {};
          Object.keys(b).forEach(function (k) {
            if (k !== 'regiao' && k !== 'peso') copia[k] = b[k];
          });
          var folga = 0.35;
          if (reg.horizontal) {
            copia.x = +(cursor + folga).toFixed(2);
            copia.w = +(tamanho - folga * 2).toFixed(2);
            copia.y = reg.y + folga; copia.h = reg.h - folga * 2;
          } else {
            copia.x = reg.x + folga; copia.w = reg.w - folga * 2;
            copia.y = +(cursor + folga).toFixed(2);
            copia.h = +(tamanho - folga * 2).toFixed(2);
          }
          copia.z = saida.length;
          cursor += tamanho;
          saida.push(copia);
        });
      });
      return saida;
    }
    function layWidgetsPrevia() {
      var ultimas = ((estado.comunicacao || {}).ultimas || []);
      var porTipo = function (tipos) {
        return ultimas.filter(function (m) {
          return tipos.indexOf(m.tipo) >= 0;
        }).map(function (m) {
          return { titulo: m.titulo, texto: m.texto, criado_em: m.criado_em };
        });
      };
      return { empresa: layEmpresa(),
        chamadas: porTipo(['chamada_caixa']),
        mensagens: porTipo(['mensagem_admin', 'notificacao_sistema']),
        campanhas: (estado.campanhas || []).filter(function (c) {
          return c.ativa;
        }).map(function (c) { return { nome: c.nome, padrao: c.padrao }; }) };
    }
    function layRenderPalco() {
      var palco = campo('pm-tv-lay-palco');
      if (!palco) return;
      var regioes = Object.keys(layRegioes).map(function (nome) {
        return '<div class="pm-tv-lay-regiao" data-regiao="' + nome + '">' +
          '<span class="pm-tv-lay-regiao-rotulo">' +
          esc(layRegioes[nome].rotulo) + '</span></div>';
      }).join('');
      var blocos = layCoordenadas().map(function (b) {
        return blocoHtml(b, { base: baseUrl, clima: lay.clima,
          empresa: layEmpresa(), widgets: layWidgetsPrevia(),
          imagemPadrao: (estado.config || {}).imagem_padrao_url || '',
          editavel: true, selecionado: lay.sel });
      }).join('');
      palco.innerHTML = regioes + blocos;
      palco.querySelectorAll('.pm-tv-bloco').forEach(function (el) {
        el.setAttribute('draggable', 'true');
        el.setAttribute('tabindex', '0');
        el.setAttribute('role', 'button');
        el.setAttribute('aria-label', 'Widget ' +
          (blocoNomes[el.dataset.tipo] || el.dataset.tipo) +
          ' — arraste ou selecione para editar');
      });
      tickBlocos(palco);
    }
    function layBlocoSel() {
      return lay.blocos.filter(function (b) { return b.id === lay.sel; })[0] || null;
    }
    function layRenderPaleta() {
      var paleta = campo('pm-tv-lay-paleta');
      if (!paleta) return;
      var temPrincipal = lay.blocos.some(function (b) {
        return b.tipo === 'principal';
      });
      paleta.innerHTML = layTipos.map(function (tipo) {
        var off = (tipo === 'principal' && temPrincipal) ||
          lay.blocos.length >= 30;
        return '<button type="button" class="pm-tv-lay-chip" draggable="' +
          (off ? 'false' : 'true') + '" data-lay-novo="' + tipo + '"' +
          (off ? ' disabled' : '') + ' title="Arraste ao modelo ou toque para adicionar">+ ' +
          esc(blocoNomes[tipo] || tipo) + '</button>';
      }).join('');
    }
    function layCampoProp(rotulo, controle) {
      return '<div><label>' + esc(rotulo) + '</label>' + controle + '</div>';
    }
    function layRenderProps() {
      var caixa = campo('pm-tv-lay-props');
      if (!caixa) return;
      var b = layBlocoSel();
      if (!b) {
        caixa.innerHTML = '<h4>Widget</h4><p class="pm-tv-muted">' +
          'Toque num widget do modelo para editar.</p>';
        return;
      }
      var html = '<h4>' + esc(blocoNomes[b.tipo] || b.tipo) + ' · ' +
        esc(layRegioes[b.regiao].rotulo) + '</h4>';
      var campos = '';
      if (b.tipo !== 'principal') {
        campos += layCampoProp('Título', '<input data-prop="titulo" maxlength="180" value="' + esc(b.titulo) + '">');
      }
      if (['texto', 'preco', 'empresa', 'saudacao'].indexOf(b.tipo) >= 0) {
        campos += layCampoProp('Texto', '<textarea data-prop="texto" rows="2" maxlength="1000">' + esc(b.texto) + '</textarea>');
      }
      if (b.tipo === 'preco') {
        campos += layCampoProp('Preço', '<input data-prop="preco" maxlength="60" value="' + esc(b.preco) + '">');
      }
      if (b.tipo === 'logo' || b.tipo === 'midia') {
        campos += layCampoProp('Imagem/vídeo (URL)', '<input data-prop="midia_url" maxlength="500" placeholder="https://…" value="' + esc(b.midia_url || '') + '">');
      }
      if (['chamadas', 'mensagens', 'campanhas'].indexOf(b.tipo) >= 0) {
        campos += layCampoProp('Itens exibidos', '<input data-prop="quantidade" type="number" min="1" max="10" inputmode="numeric" value="' + esc(b.quantidade || 5) + '">');
      }
      campos += layCampoProp('Tamanho da fonte (' + (b.tamanho_fonte || 100) + '%)',
        '<input data-prop="tamanho_fonte" class="pm-tv-lay-faixa" type="range" min="50" max="220" step="5" value="' + esc(b.tamanho_fonte || 100) + '">');
      campos += layCampoProp('Espaço na região',
        '<input data-prop="peso" class="pm-tv-lay-faixa" type="range" min="0.5" max="10" step="0.5" value="' + esc(b.peso || 2) + '">');
      campos += layCampoProp('Alinhamento',
        '<select data-prop="alinhamento">' +
        ['esquerda', 'centro', 'direita'].map(function (a) {
          return '<option value="' + a + '"' +
            (b.alinhamento === a ? ' selected' : '') + '>' +
            a.charAt(0).toUpperCase() + a.slice(1) + '</option>';
        }).join('') + '</select>');
      campos += layCampoProp('Cor de fundo',
        '<input data-prop="cor_fundo" type="color" value="' + esc(b.cor_fundo || '#1e1b4b') + '">' +
        '<label class="pm-tv-check"><input type="checkbox" data-prop="usar_cor_fundo"' +
        (b.cor_fundo ? ' checked' : '') + '> Usar</label>');
      campos += layCampoProp('Cor do texto',
        '<input data-prop="cor_texto" type="color" value="' + esc(b.cor_texto || '#ffffff') + '">' +
        '<label class="pm-tv-check"><input type="checkbox" data-prop="usar_cor_texto"' +
        (b.cor_texto ? ' checked' : '') + '> Usar</label>');
      if (b.tipo === 'barra') {
        campos += '<div>' +
          [['mostrar_data', 'Data'], ['mostrar_clima', 'Clima'],
           ['mostrar_hora', 'Hora']].map(function (par) {
            return '<label class="pm-tv-check"><input type="checkbox" data-prop="' +
              par[0] + '"' + (b[par[0]] !== false ? ' checked' : '') +
              '> ' + par[1] + '</label>';
          }).join('') + '</div>';
      }
      html += '<div class="pm-tv-grid">' + campos + '</div>';
      html += '<div class="pm-tv-lay-acoes">' +
        '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-lay-acao="subir">↑ Subir</button>' +
        '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-lay-acao="descer">↓ Descer</button>' +
        Object.keys(layRegioes).map(function (nome) {
          return '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-lay-regiao="' +
            nome + '" aria-pressed="' + (b.regiao === nome ? 'true' : 'false') +
            '">' + esc(layRegioes[nome].rotulo) + '</button>';
        }).join('') +
        (b.tipo !== 'principal'
          ? '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-lay-acao="duplicar">Duplicar</button>' : '') +
        '<button type="button" class="pm-tv-btn pm-tv-btn-sm pm-tv-btn-danger" data-lay-acao="excluir">Excluir widget</button>' +
        '</div>';
      caixa.innerHTML = html;
    }
    function layRender() {
      layRenderPaleta(); layRenderPalco(); layRenderProps();
    }
    function layMarcarSujo() { lay.sujo = true; }
    /* Insere/move bloco para região na posição indicada (índice
     * dentro da região, sem contar o próprio bloco arrastado). */
    function layMoverPara(bloco, regiao, indice) {
      var atual = lay.blocos.indexOf(bloco);
      if (atual >= 0) lay.blocos.splice(atual, 1);
      bloco.regiao = regiao;
      var daRegiao = lay.blocos.filter(function (b) {
        return b.regiao === regiao;
      });
      if (indice == null || indice >= daRegiao.length) {
        if (daRegiao.length) {
          lay.blocos.splice(lay.blocos.indexOf(daRegiao[daRegiao.length - 1]) + 1, 0, bloco);
        } else lay.blocos.push(bloco);
      } else {
        lay.blocos.splice(lay.blocos.indexOf(daRegiao[Math.max(0, indice)]), 0, bloco);
      }
      layMarcarSujo();
    }
    function layAlvoNoPalco(clienteX, clienteY, ignorarId) {
      var palco = campo('pm-tv-lay-palco');
      var r = palco.getBoundingClientRect();
      if (!r.width || clienteX < r.left || clienteX > r.right ||
          clienteY < r.top || clienteY > r.bottom) return null;
      var px = (clienteX - r.left) / r.width * 100;
      var py = (clienteY - r.top) / r.height * 100;
      var regiao = py >= 88 ? 'rodape' : (px >= 74 ? 'lateral' : 'principal');
      var coords = {};
      layCoordenadas().forEach(function (c) { coords[c.id] = c; });
      var lista = lay.blocos.filter(function (b) {
        return b.regiao === regiao && b.id !== ignorarId;
      });
      var indice = lista.length;
      for (var i = 0; i < lista.length; i++) {
        var c = coords[lista[i].id];
        if (!c) continue;
        var centro = layRegioes[regiao].horizontal ? c.x + c.w / 2 : c.y + c.h / 2;
        var ponto = layRegioes[regiao].horizontal ? px : py;
        if (ponto < centro) { indice = i; break; }
      }
      return { regiao: regiao, indice: indice, lista: lista };
    }
    function layLimparIndicadores() {
      var palco = campo('pm-tv-lay-palco');
      if (!palco) return;
      palco.querySelectorAll('.alvo').forEach(function (el) {
        el.classList.remove('alvo');
      });
      palco.querySelectorAll('.antes,.depois,.antes-lado,.depois-lado')
        .forEach(function (el) {
          el.classList.remove('antes', 'depois', 'antes-lado', 'depois-lado');
        });
    }
    function layMostrarAlvo(alvo) {
      layLimparIndicadores();
      if (!alvo) return;
      var palco = campo('pm-tv-lay-palco');
      var reg = palco.querySelector('[data-regiao="' + alvo.regiao + '"]');
      if (reg) reg.classList.add('alvo');
      var horizontal = layRegioes[alvo.regiao].horizontal;
      var ref = alvo.lista[alvo.indice] ||
        alvo.lista[alvo.lista.length - 1];
      if (ref) {
        var el = palco.querySelector('[data-bloco="' + ref.id + '"]');
        if (el) el.classList.add(alvo.indice < alvo.lista.length
          ? (horizontal ? 'antes-lado' : 'antes')
          : (horizontal ? 'depois-lado' : 'depois'));
      }
    }
    function layAdicionar(tipo, regiao, indice) {
      if (lay.blocos.length >= 30) {
        msg('Layout com blocos demais (máximo 30).', 'warn'); return null;
      }
      if (tipo === 'principal' && lay.blocos.some(function (b) {
        return b.tipo === 'principal';
      })) {
        msg('O layout só pode ter uma área principal.', 'warn'); return null;
      }
      var b = layNovoBloco(tipo, regiao);
      layMoverPara(b, b.regiao, indice);
      lay.sel = b.id;
      layRender();
      return b;
    }
    /* --- HTML5 drag (mouse): paleta -> modelo, widget -> região/ordem --- */
    var layArrastando = null;
    app.addEventListener('dragstart', function (ev) {
      var chip = ev.target.closest ? ev.target.closest('[data-lay-novo]') : null;
      var blocoEl = ev.target.closest
        ? ev.target.closest('#pm-tv-lay-palco .pm-tv-bloco') : null;
      if (chip && !chip.disabled) {
        layArrastando = { novo: chip.dataset.layNovo };
      } else if (blocoEl) {
        layArrastando = { id: blocoEl.dataset.bloco };
        lay.sel = blocoEl.dataset.bloco;
        blocoEl.classList.add('arrastando');
      } else return;
      if (ev.dataTransfer) {
        ev.dataTransfer.effectAllowed = 'move';
        try { ev.dataTransfer.setData('text/plain', 'pm-tv-layout'); } catch (e) {}
      }
    });
    app.addEventListener('dragend', function () {
      layArrastando = null; layLimparIndicadores();
      var palco = campo('pm-tv-lay-palco');
      if (palco) palco.querySelectorAll('.arrastando').forEach(function (el) {
        el.classList.remove('arrastando');
      });
    });
    (function layLigarPalco() {
      var palco = campo('pm-tv-lay-palco');
      if (!palco) return;
      palco.addEventListener('dragover', function (ev) {
        if (!layArrastando) return;
        ev.preventDefault();
        if (ev.dataTransfer) ev.dataTransfer.dropEffect = 'move';
        layMostrarAlvo(layAlvoNoPalco(ev.clientX, ev.clientY,
          layArrastando.id || null));
      });
      palco.addEventListener('dragleave', function (ev) {
        if (!palco.contains(ev.relatedTarget)) layLimparIndicadores();
      });
      palco.addEventListener('drop', function (ev) {
        if (!layArrastando) return;
        ev.preventDefault();
        var alvo = layAlvoNoPalco(ev.clientX, ev.clientY,
          layArrastando.id || null);
        var arrastando = layArrastando;
        layArrastando = null; layLimparIndicadores();
        if (!alvo) return;
        if (arrastando.novo) {
          layAdicionar(arrastando.novo, alvo.regiao, alvo.indice);
        } else {
          var b = lay.blocos.filter(function (x) {
            return x.id === arrastando.id;
          })[0];
          if (b) { layMoverPara(b, alvo.regiao, alvo.indice); lay.sel = b.id; layRender(); }
        }
      });
      palco.addEventListener('click', function (ev) {
        var el = ev.target.closest ? ev.target.closest('.pm-tv-bloco') : null;
        if (el) { lay.sel = el.dataset.bloco; layRenderPalco(); layRenderProps(); }
      });
      palco.addEventListener('keydown', function (ev) {
        var el = ev.target.closest ? ev.target.closest('.pm-tv-bloco') : null;
        if (el && (ev.key === 'Enter' || ev.key === ' ')) {
          ev.preventDefault();
          lay.sel = el.dataset.bloco; layRenderPalco(); layRenderProps();
        }
      });
      /* Toque/caneta: Pointer Events com fantasma e, para widget
       * existente, reordenação ao vivo no palco (soltar fora volta
       * à ordem anterior). Mouse fica com o HTML5 drag acima. */
      palco.addEventListener('pointerdown', function (ev) {
        if (ev.pointerType === 'mouse') return;
        var el = ev.target.closest ? ev.target.closest('.pm-tv-bloco') : null;
        if (el) layIniciarToque(ev, { id: el.dataset.bloco },
          blocoNomes[el.dataset.tipo] || el.dataset.tipo);
      });
    })();
    function layIniciarToque(ev, origem, rotulo) {
      var inicioX = ev.clientX, inicioY = ev.clientY, ativo = false;
      var ordemAntes = lay.blocos.map(function (b) {
        return { bloco: b, regiao: b.regiao };
      });
      var ghost = null;
      function mover(e2) {
        if (!ativo && Math.hypot(e2.clientX - inicioX, e2.clientY - inicioY) < 8) return;
        if (!ativo) {
          ativo = true;
          ghost = document.createElement('div');
          ghost.className = 'pm-tv-lay-ghost';
          ghost.textContent = rotulo;
          document.body.appendChild(ghost);
        }
        ghost.style.left = e2.clientX + 'px';
        ghost.style.top = e2.clientY + 'px';
        var alvo = layAlvoNoPalco(e2.clientX, e2.clientY, origem.id || null);
        if (origem.id && alvo) {
          var b = lay.blocos.filter(function (x) { return x.id === origem.id; })[0];
          if (b) { layMoverPara(b, alvo.regiao, alvo.indice); lay.sel = b.id; layRenderPalco(); }
        }
        layMostrarAlvo(alvo);
      }
      function soltar(e2) {
        document.removeEventListener('pointermove', mover);
        document.removeEventListener('pointerup', soltar);
        document.removeEventListener('pointercancel', soltar);
        if (ghost) ghost.remove();
        layLimparIndicadores();
        if (!ativo) return;
        var alvo = layAlvoNoPalco(e2.clientX, e2.clientY, origem.id || null);
        if (origem.novo) {
          if (alvo) layAdicionar(origem.novo, alvo.regiao, alvo.indice);
        } else if (!alvo) {
          lay.blocos = ordemAntes.map(function (o) {
            o.bloco.regiao = o.regiao; return o.bloco;
          });
          layRender();
        } else {
          layRender();
        }
      }
      document.addEventListener('pointermove', mover);
      document.addEventListener('pointerup', soltar);
      document.addEventListener('pointercancel', soltar);
    }
    (function layLigarPaletaEProps() {
      var paleta = campo('pm-tv-lay-paleta');
      if (paleta) {
        paleta.addEventListener('click', function (ev) {
          var chip = ev.target.closest ? ev.target.closest('[data-lay-novo]') : null;
          if (chip && !chip.disabled) layAdicionar(chip.dataset.layNovo);
        });
        paleta.addEventListener('pointerdown', function (ev) {
          if (ev.pointerType === 'mouse') return;
          var chip = ev.target.closest ? ev.target.closest('[data-lay-novo]') : null;
          if (chip && !chip.disabled) {
            layIniciarToque(ev, { novo: chip.dataset.layNovo },
              blocoNomes[chip.dataset.layNovo] || chip.dataset.layNovo);
          }
        });
      }
      var props = campo('pm-tv-lay-props');
      if (!props) return;
      var aplicarProp = function (ev) {
        var b = layBlocoSel();
        var campoProp = ev.target.closest ? ev.target.closest('[data-prop]') : null;
        if (!b || !campoProp) return;
        var prop = campoProp.dataset.prop;
        if (prop === 'usar_cor_fundo' || prop === 'usar_cor_texto') {
          var corProp = prop === 'usar_cor_fundo' ? 'cor_fundo' : 'cor_texto';
          var corEl = props.querySelector('[data-prop="' + corProp + '"]');
          b[corProp] = campoProp.checked && corEl ? corEl.value : null;
        } else if (prop === 'cor_fundo' || prop === 'cor_texto') {
          b[prop] = campoProp.value;
          var usarEl = props.querySelector('[data-prop="usar_' + prop + '"]');
          if (usarEl) usarEl.checked = true;
        } else if (campoProp.type === 'checkbox') {
          b[prop] = campoProp.checked;
        } else if (prop === 'tamanho_fonte' || prop === 'quantidade') {
          b[prop] = parseInt(campoProp.value, 10) || b[prop];
        } else if (prop === 'peso') {
          b.peso = parseFloat(campoProp.value) || 2;
        } else if (prop === 'midia_url') {
          b.midia_url = campoProp.value.trim() || null;
        } else {
          b[prop] = campoProp.value;
        }
        layMarcarSujo();
        layRenderPalco();
        if (prop === 'tamanho_fonte' && ev.type === 'change') layRenderProps();
      };
      props.addEventListener('input', aplicarProp);
      props.addEventListener('change', aplicarProp);
      props.addEventListener('click', function (ev) {
        var b = layBlocoSel();
        if (!b) return;
        var btnRegiao = ev.target.closest ? ev.target.closest('[data-lay-regiao]') : null;
        var btnAcao = ev.target.closest ? ev.target.closest('[data-lay-acao]') : null;
        if (btnRegiao) {
          layMoverPara(b, btnRegiao.dataset.layRegiao, null); layRender(); return;
        }
        if (!btnAcao) return;
        var acao = btnAcao.dataset.layAcao;
        var daRegiao = lay.blocos.filter(function (x) {
          return x.regiao === b.regiao;
        });
        var pos = daRegiao.indexOf(b);
        if (acao === 'subir' && pos > 0) {
          layMoverPara(b, b.regiao, pos - 1); layRender();
        } else if (acao === 'descer' && pos < daRegiao.length - 1) {
          layMoverPara(b, b.regiao, pos + 1); layRender();
        } else if (acao === 'duplicar') {
          var copia = JSON.parse(JSON.stringify(b));
          laySeq++;
          copia.id = b.tipo + '-' + Date.now().toString(36) + '-' + laySeq;
          layMoverPara(copia, b.regiao, pos + 1);
          lay.sel = copia.id; layRender();
        } else if (acao === 'excluir') {
          lay.blocos = lay.blocos.filter(function (x) { return x.id !== b.id; });
          lay.sel = lay.blocos.length ? lay.blocos[0].id : null;
          layMarcarSujo(); layRender();
        }
      });
    })();
    /* --- Lista, salvar, aplicar, excluir --- */
    function layRenderLista() {
      var lista = campo('pm-tv-lista-layouts');
      if (!lista) return;
      var layouts = estado.layouts || [];
      lista.innerHTML = layouts.length ? layouts.map(function (l) {
        var aplicado = l.aplicado_em || {};
        var onde = [];
        if (aplicado.campanhas) onde.push(aplicado.campanhas + ' campanha(s)');
        if (aplicado.grupos) onde.push(aplicado.grupos + ' grupo(s)');
        if (aplicado.dispositivos) onde.push(aplicado.dispositivos + ' dispositivo(s)');
        return '<div class="pm-tv-playlist pm-tv-lay-item' +
          (lay.id === l.id ? ' sel' : '') + '"><div class="pm-tv-playlist-topo">' +
          '<div><span class="pm-tv-playlist-nome">' + esc(l.nome) + '</span> ' +
          (l.padrao ? '<span class="pm-tv-selo">Padrão geral</span>' : '') +
          (l.ativo ? '' : '<span class="pm-tv-selo pm-tv-selo-off">Inativo</span>') +
          '<br><span class="pm-tv-muted">' + (l.blocos || []).length +
          ' widget(s)' + (onde.length ? ' · aplicado em ' + esc(onde.join(', ')) : ' · não aplicado') +
          (l.descricao ? '<br>' + esc(l.descricao) : '') + '</span></div>' +
          '<div class="pm-tv-item-acoes">' +
          '<button type="button" class="pm-tv-btn pm-tv-btn-sm" data-lay-editar="' + l.id + '">Editar</button>' +
          '<button type="button" class="pm-tv-btn pm-tv-btn-sm pm-tv-btn-danger" data-lay-excluir="' + l.id + '">Excluir</button>' +
          '</div></div></div>';
      }).join('') : '<p class="pm-tv-muted">Nenhum layout salvo ainda.</p>';
      layPreencherAlvos();
    }
    function layPreencherAlvos() {
      var tipo = campo('pm-tv-lay-alvo-tipo');
      var destino = campo('pm-tv-lay-alvo-id');
      if (!tipo || !destino) return;
      var fonte = tipo.value === 'campanha' ? (estado.campanhas || [])
        : tipo.value === 'grupo' ? (estado.grupos || [])
        : (estado.dispositivos || []);
      var atual = destino.value;
      destino.innerHTML = fonte.length ? fonte.map(function (o) {
        return '<option value="' + o.id + '">' + esc(o.nome) +
          (lay.id && o.layout_id === lay.id ? ' · com este layout' : '') +
          '</option>';
      }).join('') : '<option value="">Nenhum cadastrado</option>';
      if (atual) destino.value = atual;
    }
    function layCarregar(l) {
      lay.id = l.id; lay.sujo = false;
      var blocos = (l.blocos || []).slice().sort(function (a, b2) {
        return (a.y || 0) - (b2.y || 0) || (a.x || 0) - (b2.x || 0);
      }).map(function (orig) {
        var b = JSON.parse(JSON.stringify(orig));
        var cx = (b.x || 0) + (b.w || 0) / 2;
        var cy = (b.y || 0) + (b.h || 0) / 2;
        b.regiao = cy >= 88 ? 'rodape' : (cx >= 74 ? 'lateral' : 'principal');
        b.peso = Math.max(0.5, Math.min(10,
          (b.regiao === 'rodape' ? (b.w || 20) / 10 : (b.h || 20) / 8)));
        return b;
      });
      lay.blocos = blocos.length ? blocos : [layNovoBloco('principal', 'principal')];
      lay.sel = lay.blocos[0].id;
      campo('pm-tv-lay-id').value = l.id;
      campo('pm-tv-lay-nome').value = l.nome || '';
      campo('pm-tv-lay-descricao').value = l.descricao || '';
      campo('pm-tv-lay-ativo').checked = !!l.ativo;
      campo('pm-tv-lay-padrao').checked = !!l.padrao;
      layRender(); layRenderLista();
    }
    function layValidar() {
      if (!campo('pm-tv-lay-nome').value.trim()) {
        return 'Informe o nome do layout.';
      }
      if (!lay.blocos.length) return 'Adicione pelo menos um widget ao modelo.';
      for (var i = 0; i < lay.blocos.length; i++) {
        var b = lay.blocos[i];
        if (b.tipo === 'midia' && !b.midia_url) {
          return 'Widget de imagem/vídeo exige mídia (URL).';
        }
        if (b.tipo === 'logo' && !b.midia_url && !String(b.titulo || '').trim()) {
          return 'Bloco de logo exige imagem (URL) ou título.';
        }
      }
      return '';
    }
    (function layLigarAcoes() {
      var lista = campo('pm-tv-lista-layouts');
      if (lista) lista.addEventListener('click', function (ev) {
        var btn = ev.target.closest
          ? ev.target.closest('[data-lay-editar],[data-lay-excluir]') : null;
        if (!btn) return;
        var idLayout = parseInt(btn.dataset.layEditar ||
          btn.dataset.layExcluir, 10);
        var alvo = (estado.layouts || []).filter(function (l) {
          return l.id === idLayout;
        })[0];
        if (btn.dataset.layEditar && alvo) { layCarregar(alvo); return; }
        if (btn.dataset.layExcluir && alvo) {
          if (!confirm('Excluir o layout "' + alvo.nome +
              '"? Ele sai de campanhas, grupos e dispositivos.')) return;
          post(app.dataset.urlLayoutExcluir, { id: idLayout })
            .then(function () {
              msg('Layout excluído.', 'ok');
              if (lay.id === idLayout) layModeloNovo();
              return recarregar();
            })
            .catch(function (e) { msg(e.message, 'err'); });
        }
      });
      ['pm-tv-lay-nome', 'pm-tv-lay-descricao', 'pm-tv-lay-ativo',
       'pm-tv-lay-padrao'].forEach(function (idCampo) {
        var el = campo(idCampo);
        if (el) el.addEventListener('input', layMarcarSujo);
      });
      var tipoAlvo = campo('pm-tv-lay-alvo-tipo');
      if (tipoAlvo) tipoAlvo.addEventListener('change', layPreencherAlvos);
      var btnNovo = campo('pm-tv-btn-novo-layout');
      if (btnNovo) btnNovo.addEventListener('click', function () {
        layModeloNovo(); layRender(); layRenderLista();
        campo('pm-tv-lay-nome').focus();
      });
      var btnSalvar = campo('pm-tv-btn-salvar-layout');
      if (btnSalvar) btnSalvar.addEventListener('click', function () {
        var erro = layValidar();
        if (erro) { msg(erro, 'err'); return; }
        var temPrincipal = lay.blocos.some(function (b) {
          return b.tipo === 'principal';
        });
        btnSalvar.disabled = true;
        post(app.dataset.urlLayoutSalvar, {
          id: lay.id || 0,
          nome: campo('pm-tv-lay-nome').value.trim(),
          descricao: campo('pm-tv-lay-descricao').value.trim(),
          ativo: campo('pm-tv-lay-ativo').checked,
          padrao: campo('pm-tv-lay-padrao').checked,
          blocos: layCoordenadas()
        }).then(function (d) {
          lay.sujo = false;
          if (d.layout) lay.id = d.layout.id;
          msg(temPrincipal ? 'Layout salvo.'
            : 'Layout salvo, sem área principal: a campanha não aparece nele.',
            temPrincipal ? 'ok' : 'warn');
          return recarregar();
        }).catch(function (e) { msg(e.message, 'err'); })
          .then(function () { btnSalvar.disabled = false; });
      });
      var aplicar = function (remover) {
        var destino = campo('pm-tv-lay-alvo-id');
        var alvoId = destino ? parseInt(destino.value, 10) : 0;
        if (!alvoId) { msg('Escolha o destino.', 'warn'); return; }
        if (!remover && !lay.id) {
          msg('Salve o layout antes de aplicar.', 'warn'); return;
        }
        if (!remover && lay.sujo) {
          msg('Há alterações não salvas: salve antes de aplicar.', 'warn');
          return;
        }
        post(app.dataset.urlLayoutAplicar, {
          alvo_tipo: campo('pm-tv-lay-alvo-tipo').value,
          alvo_id: alvoId,
          layout_id: remover ? null : lay.id
        }).then(function () {
          msg(remover ? 'Layout removido do destino.' : 'Layout aplicado.', 'ok');
          return recarregar();
        }).catch(function (e) { msg(e.message, 'err'); });
      };
      var btnAplicar = campo('pm-tv-btn-aplicar-layout');
      if (btnAplicar) btnAplicar.addEventListener('click', function () {
        aplicar(false);
      });
      var btnRemover = campo('pm-tv-btn-remover-layout-alvo');
      if (btnRemover) btnRemover.addEventListener('click', function () {
        aplicar(true);
      });
    })();
    function layAoAbrir() {
      if (!lay.iniciado) {
        lay.iniciado = true;
        layModeloNovo();
      }
      layRender(); layRenderLista();
      if (!lay.climaBuscado && app.dataset.urlClima) {
        lay.climaBuscado = true;
        get(app.dataset.urlClima).then(function (d) {
          lay.clima = d.clima || null;
          layRenderPalco();
        }).catch(function () { /* prévia segue sem clima real */ });
      }
    }
    setInterval(function () {
      var secao = app.querySelector('[data-secao="layout"]');
      if (secao && !secao.hidden) tickBlocos(campo('pm-tv-lay-palco'));
    }, 15000);

    render(); preencherSelectPlaylists(); limparItem(); renderExtra(); limparCitem();
    wizIr(1);
    edBiblioteca();
  }

  /* ================= Tela de exibição ================= */
  var tela = document.getElementById('pm-tv-tela');
  if (tela) {
    var csrfNameT = tela.dataset.csrfName || '';
    var csrfHashT = tela.dataset.csrfHash || '';
    var baseUrlT = tela.dataset.baseUrl || '';
    var palco = document.getElementById('pm-tv-palco');
    var progresso = document.getElementById('pm-tv-progresso');
    var topoEmpresa = document.getElementById('pm-tv-topo-empresa');
    var topoRelogio = document.getElementById('pm-tv-topo-relogio');
    var rodape = document.getElementById('pm-tv-rodape');
    var dados = { playlist: null, campanha: null, fundo: null, itens: [], config: {}, layout: null, clima: null };
    /* Página pública só-TV (tv_exibir): vínculo PIN/código/QR, token
     * de sessão salvo no navegador e fingerprint leve persistente.
     * Na tela logada (tv_corporativa/tela) nada disso é usado. */
    var publico = tela.dataset.modo === 'publico';
    var tokenTv = '';
    var fingerprintTv = '';
    var geoTv = { geo_status: 'sem_resposta' };
    var vinculoBox = document.getElementById('pm-tv-vinculo');
    if (publico) {
      try {
        tokenTv = localStorage.getItem('pm_tv_token') || '';
        fingerprintTv = localStorage.getItem('pm_tv_fingerprint') || '';
        if (!fingerprintTv) {
          fingerprintTv = 'tv-' + Date.now().toString(36) + '-' +
            Math.random().toString(36).slice(2, 12) +
            '-' + Math.random().toString(36).slice(2, 8);
          localStorage.setItem('pm_tv_fingerprint', fingerprintTv);
        }
      } catch (e) { /* sem localStorage: vincula a cada abertura */ }
      /* Geolocalização opcional: nunca trava a exibição. */
      if (navigator.geolocation) {
        navigator.geolocation.getCurrentPosition(function (pos) {
          geoTv = { geo_status: 'ok', geo_lat: pos.coords.latitude, geo_lon: pos.coords.longitude };
        }, function (err) {
          geoTv = { geo_status: err && err.code === 1 ? 'recusada' : 'indisponivel' };
        }, { timeout: 8000, maximumAge: 600000 });
      } else {
        geoTv = { geo_status: 'indisponivel' };
      }
    }
    /* Fila ÚNICA de POSTs da tela (pública e logada): a base regenera
     * o CSRF a cada POST e heartbeat/exibir/registrar/ação em paralelo
     * derrubavam uns aos outros com 403 HTML silencioso — a chamada
     * "nunca chegava". Serializa, renova o token do cookie/resposta,
     * parse seguro e repete 1x num 403 sem JSON (guia itens 58/60). */
    var filaPostTela = Promise.resolve();
    function csrfDoCookieTela() {
      try {
        var m = document.cookie.match(/(?:^|; )csrf_cookie_name=([^;]*)/);
        if (m) return decodeURIComponent(m[1]);
        var todos = document.cookie.split('; ');
        for (var i = 0; i < todos.length; i++) {
          var par = todos[i].split('=');
          if (/csrf/i.test(par[0]) && par[1]) return decodeURIComponent(par.slice(1).join('='));
        }
      } catch (e) {}
      return '';
    }
    function postTelaUmaVez(url, payload) {
      var doCookie = csrfDoCookieTela();
      if (doCookie) csrfHashT = doCookie;
      var fd = new FormData();
      fd.append(csrfNameT, csrfHashT);
      fd.append('payload', JSON.stringify(payload || {}));
      return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) {
          return r.text().then(function (txt) {
            var j = null;
            try { j = JSON.parse(txt); } catch (e) {}
            if (j && j.csrf_hash) csrfHashT = j.csrf_hash;
            if (!j) {
              var erroCsrf = new Error('A base respondeu HTTP ' + r.status +
                ' sem JSON (token CSRF/sessão).');
              erroCsrf.status = r.status;
              erroCsrf.semJson = true;
              throw erroCsrf;
            }
            if (j.painel_versao) {
              var el = document.getElementById('pm-tv-painel-versao');
              if (el) el.textContent = j.painel_versao;
            }
            if (!j.ok) {
              var erro = new Error(j.error || 'Falha na comunicação com o Painel.');
              erro.status = j.status;
              throw erro;
            }
            return j.data || {};
          });
        });
    }
    function postTela(url, payload) {
      var executar = function () {
        return postTelaUmaVez(url, payload).catch(function (e) {
          if (e && e.semJson && (e.status === 403 || e.status === 400)) {
            var doCookie = csrfDoCookieTela();
            if (doCookie) csrfHashT = doCookie;
            return postTelaUmaVez(url, payload);
          }
          throw e;
        });
      };
      var resultado = filaPostTela.then(executar, executar);
      filaPostTela = resultado.then(function () {}, function () {});
      return resultado;
    }
    function postPublico(url, payload) {
      return postTela(url, Object.assign(
        { fingerprint: fingerprintTv }, geoTv, payload || {}));
    }
    /* Blob (QR) na mesma fila serializada + renovacao CSRF da tela. */
    function postPublicoBlob(url, payload) {
      var executar = function () {
        var fd = new FormData();
        fd.append(csrfNameT, csrfHashT);
        fd.append('payload', JSON.stringify(Object.assign(
          { fingerprint: fingerprintTv }, payload || {})));
        return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin' })
          .then(function (r) {
            var h = r.headers.get('X-CSRF-Hash'); if (h) csrfHashT = h;
            if ((r.headers.get('Content-Type') || '').indexOf('image/') === 0) return r.blob();
            throw new Error('sem qr');
          });
      };
      var resultado = filaPostTela.then(executar, executar);
      filaPostTela = resultado.then(function () {}, function () {});
      return resultado;
    }
    function mostrarVinculo(mensagem) {
      if (!vinculoBox) return;
      vinculoBox.hidden = false;
      var erro = document.getElementById('pm-tv-vinculo-erro');
      if (erro) { erro.hidden = !mensagem; erro.textContent = mensagem || ''; }
    }
    function esconderVinculo() { if (vinculoBox) vinculoBox.hidden = true; }
    function vincular(payload, btn) {
      if (btn) btn.disabled = true;
      postPublico(tela.dataset.urlVincular, payload).then(function (d) {
        tokenTv = d.token || '';
        try { localStorage.setItem('pm_tv_token', tokenTv); } catch (e) {}
        /* Tira o token de vínculo da URL (histórico/compartilhamento). */
        try { history.replaceState(null, '', location.pathname); } catch (e) {}
        esconderVinculo();
        assinatura = '';
        carregar();
      }).catch(function (e) {
        mostrarVinculo(e.message);
      }).then(function () { if (btn) btn.disabled = false; });
    }
    if (publico && vinculoBox) {
      var btnPin = document.getElementById('pm-tv-btn-vincular-pin');
      var btnCodigo = document.getElementById('pm-tv-btn-vincular-codigo');
      document.getElementById('pm-tv-btn-mostrar-codigo').addEventListener('click', function () {
        document.getElementById('pm-tv-vinculo-pin').hidden = true;
        document.getElementById('pm-tv-vinculo-codigo').hidden = false;
      });
      document.getElementById('pm-tv-btn-mostrar-pin').addEventListener('click', function () {
        document.getElementById('pm-tv-vinculo-codigo').hidden = true;
        document.getElementById('pm-tv-vinculo-pin').hidden = false;
      });
      btnPin.addEventListener('click', function () {
        vincular({
          codigo_dispositivo: document.getElementById('pm-tv-codigo-dispositivo').value.trim().toUpperCase(),
          pin: document.getElementById('pm-tv-pin').value.trim()
        }, btnPin);
      });
      btnCodigo.addEventListener('click', function () {
        vincular({
          codigo_vinculo: document.getElementById('pm-tv-codigo-vinculo').value.trim().toUpperCase()
        }, btnCodigo);
      });
      document.getElementById('pm-tv-pin').addEventListener('keydown', function (ev) {
        if (ev.key === 'Enter') btnPin.click();
      });
      document.getElementById('pm-tv-codigo-vinculo').addEventListener('keydown', function (ev) {
        if (ev.key === 'Enter') btnCodigo.click();
      });
      if (tela.dataset.vinculo) {
        /* QR do admin: a câmera abriu a página já com o token. */
        vincular({ token_vinculo: tela.dataset.vinculo }, null);
      } else if (!tokenTv) {
        mostrarVinculo('');
      }
      /* Auto-associacao (v2.0.0): a tela pede o codigo ao Painel
       * (ajax_associacao_iniciar), exibe o QR de AUTO-ASSOCIACAO
       * (ajax_qr_associacao com o qr_token devolvido — abre o admin
       * ja com ?associar=TOKEN) e o codigo de 6 digitos grande
       * embaixo; a URL basica continua visivel na tela. O polling
       * de status usa o token_associacao guardado (variavel +
       * localStorage, p/ recarregar sem trocar o codigo que o
       * admin esta digitando); ao associar, recebe o token do
       * dispositivo e entra na programacao. Codigo expirado gera
       * um novo sozinho. */
      var assocCodigo = '';
      var assocToken = '';
      var assocQrToken = '';
      var assocExpiraEm = 0;
      var assocTimer = null;
      var assocExpiraTimer = null;
      var assocQrUrlAtual = '';
      function assocStatus(txt) {
        var el = document.getElementById('pm-tv-assoc-status');
        if (el) el.textContent = txt;
      }
      function assocGuardar() {
        try {
          if (assocToken) localStorage.setItem('pm_tv_assoc', JSON.stringify({
            codigo: assocCodigo, token_associacao: assocToken,
            qr_token: assocQrToken, expira_em: assocExpiraEm }));
          else localStorage.removeItem('pm_tv_assoc');
        } catch (e) {}
      }
      function assocLimpar() {
        assocCodigo = ''; assocToken = ''; assocQrToken = ''; assocExpiraEm = 0;
        if (assocTimer) { clearInterval(assocTimer); assocTimer = null; }
        if (assocExpiraTimer) { clearTimeout(assocExpiraTimer); assocExpiraTimer = null; }
        assocGuardar();
      }
      function assocQr() {
        var img = document.getElementById('pm-tv-assoc-qr');
        if (!img || !tela.dataset.urlQrAssociacao || !assocQrToken) return;
        /* Mesmo POST serializado/CSRF da tela (filaPostTela via
         * postPublicoBlob, com o qr_token do iniciar). */
        postPublicoBlob(tela.dataset.urlQrAssociacao, { qr_token: assocQrToken })
          .then(function (blob) {
            if (assocQrUrlAtual) URL.revokeObjectURL(assocQrUrlAtual);
            assocQrUrlAtual = URL.createObjectURL(blob);
            img.src = assocQrUrlAtual; img.hidden = false;
          }).catch(function () { img.hidden = true; });
      }
      function assocExpiraMs(d) {
        var seg = parseInt((d && (d.expira_segundos != null
          ? d.expira_segundos : d.expira)) || 0, 10);
        if (seg > 0 && seg < 86400) return Date.now() + seg * 1000;
        var quando = Date.parse((d && (d.expira_em || d.expira)) || '');
        return isNaN(quando) ? 0 : quando;
      }
      function assocMostrar() {
        document.getElementById('pm-tv-assoc-codigo').textContent =
          assocCodigo || '------';
        assocStatus(assocCodigo
          ? 'Aponte a câmera do celular para o QR ou, no admin, clique em Inserir e digite o código. Aguardando associação\u2026'
          : 'O Painel não devolveu o código. Tente gerar um novo código.');
      }
      function assocAgendar(d) {
        if (assocTimer) clearInterval(assocTimer);
        if (assocExpiraTimer) clearTimeout(assocExpiraTimer);
        var poll = parseInt((d && d.poll_segundos) || 3, 10);
        poll = Math.min(10, Math.max(2, isNaN(poll) ? 3 : poll));
        if (assocToken) assocTimer = setInterval(assocConferir, poll * 1000);
        var resta = assocExpiraEm - Date.now();
        if (assocToken && resta > 5000) {
          assocExpiraTimer = setTimeout(function () {
            if (!tokenTv) assocIniciar();
          }, resta);
        }
      }
      function assocConferir() {
        if (!assocToken || tokenTv) return;
        postPublico(tela.dataset.urlAssociacaoStatus, {
          token_associacao: assocToken, codigo: assocCodigo
        }).then(function (d) {
          if (d && (d.token || d.associado)) {
            assocLimpar();
            if (d.token) {
              tokenTv = d.token;
              try { localStorage.setItem('pm_tv_token', tokenTv); } catch (e) {}
              esconderVinculo(); assinatura = ''; carregar();
            } else {
              assocStatus('Associado! Carregando a programação\u2026');
            }
          }
        }).catch(function () { /* status e polling: nao trava a tela */ });
      }
      function assocIniciar() {
        assocStatus('Gerando código de associação\u2026');
        postPublico(tela.dataset.urlAssociacaoIniciar, {})
          .then(function (d) {
            assocCodigo = String((d && d.codigo) || '').replace(/\D/g, '').slice(0, 6);
            assocToken = String((d && d.token_associacao) || '');
            assocQrToken = String((d && d.qr_token) || '');
            assocExpiraEm = assocExpiraMs(d);
            assocGuardar();
            assocMostrar();
            assocQr();
            assocAgendar(d);
          }).catch(function (e) {
            assocLimpar();
            document.getElementById('pm-tv-assoc-codigo').textContent = '------';
            var img = document.getElementById('pm-tv-assoc-qr');
            if (img) img.hidden = true;
            assocStatus(e.message + ' Enquanto isso, use \u201cJá tenho PIN ou código do admin\u201d abaixo.');
          });
      }
      function assocRetomarOuIniciar() {
        var salvo = null;
        try { salvo = JSON.parse(localStorage.getItem('pm_tv_assoc') || 'null'); } catch (e) {}
        if (salvo && salvo.token_associacao && salvo.qr_token
            && /^\d{6}$/.test(String(salvo.codigo || ''))
            && (!salvo.expira_em || salvo.expira_em > Date.now() + 5000)) {
          assocCodigo = String(salvo.codigo);
          assocToken = String(salvo.token_associacao);
          assocQrToken = String(salvo.qr_token);
          assocExpiraEm = parseInt(salvo.expira_em, 10) || 0;
          assocMostrar(); assocQr(); assocAgendar({});
          assocConferir();
          return;
        }
        assocIniciar();
      }
      var btnNovoCodigo = document.getElementById('pm-tv-btn-novo-codigo-assoc');
      if (btnNovoCodigo) btnNovoCodigo.addEventListener('click', function () {
        assocLimpar(); assocIniciar();
      });
      if (!tokenTv && !tela.dataset.vinculo) assocRetomarOuIniciar();
      setInterval(function () {
        if (tokenTv) postPublico(tela.dataset.urlHeartbeat, { token: tokenTv })
          .then(function (d) { processarRespostaComunicacao(d); })
          .catch(function () { /* heartbeat é presença: nunca trava */ });
      }, 5000);
    }
    if (tela.dataset.urlClima) {
      postTela(tela.dataset.urlClima, {}).then(function (d) {
        var el = document.getElementById('pm-tv-rodape-clima');
        if (el && d && d.clima) el.textContent = climaTexto(d.clima);
      }).catch(function () {});
    }
    var assinatura = '';
    var indice = 0;
    var timer = null;
    var inicioSlide = 0;
    var duracaoSlide = 10000;

    function horaAgora() {
      var d = new Date();
      function p(n) { return (n < 10 ? '0' : '') + n; }
      return p(d.getHours()) + ':' + p(d.getMinutes());
    }
    function dataAgora() {
      try {
        return new Date().toLocaleDateString('pt-BR', { weekday: 'long', day: 'numeric', month: 'long' });
      } catch (e) { return ''; }
    }
    setInterval(function () {
      if (topoRelogio) topoRelogio.textContent = horaAgora();
      var rodDH = document.getElementById('pm-tv-rodape-datahora');
      if (rodDH) rodDH.textContent = dataAgora() + ' · ' + horaAgora();
      var rel = palco.querySelector('.pm-tv-relogio');
      if (rel) rel.textContent = horaAgora();
      var dat = palco.querySelector('.pm-tv-data');
      if (dat) dat.textContent = dataAgora();
      tickBlocos(tela);
      if (progresso && duracaoSlide > 0) {
        var pct = Math.min(100, ((Date.now() - inicioSlide) / duracaoSlide) * 100);
        progresso.style.width = pct + '%';
      }
    }, 250);

    function imagemPadraoTela() {
      return dados.imagem_padrao_url ||
        (dados.config || {}).imagem_padrao_url || '';
    }
    function aplicarFundo(fundo) {
      fundo = fundo || {};
      var tipo = fundo.tipo || 'gradiente';
      tela.style.backgroundImage = '';
      tela.style.backgroundColor = '';
      var fundoImagem = (tipo === 'imagem' && fundo.imagem_url)
        ? fundo.imagem_url : (tipo === 'imagem' ? imagemPadraoTela() : '');
      if (fundoImagem) {
        var urlFundo = resolveMidia(baseUrlT, fundoImagem);
        tela.style.backgroundImage = 'url("' + urlFundo.replace(/"/g, '%22') + '")';
        tela.style.backgroundSize = 'cover';
        tela.style.backgroundPosition = 'center';
        /* Fundo que não carrega cai p/ imagem padrão (uma vez). */
        var testeFundo = new Image();
        testeFundo.onerror = function () {
          var padrao = imagemPadraoTela();
          if (padrao && fundoImagem !== padrao) {
            tela.style.backgroundImage = 'url("' +
              resolveMidia(baseUrlT, padrao).replace(/"/g, '%22') + '")';
          }
        };
        testeFundo.src = urlFundo;
      } else if (tipo === 'cor' && fundo.cor) {
        tela.style.backgroundColor = fundo.cor;
      } else if (tipo === 'padrao') {
        tela.style.backgroundImage = 'linear-gradient(135deg,#1e1b4b 0%,#6d28d9 60%,#db2777 130%)';
      } else {
        tela.style.backgroundImage = 'linear-gradient(135deg,' + (fundo.cor || '#1e1b4b') +
          ' 0%,' + (fundo.cor2 || '#db2777') + ' 130%)';
      }
    }
    function registrar(item) {
      if (!item || (!dados.playlist && !dados.campanha)) return;
      if (publico) {
        if (!tokenTv) return;
        postPublico(tela.dataset.urlRegistrar, {
          token: tokenTv,
          playlist_id: dados.playlist ? dados.playlist.id : null,
          item_id: dados.campanha ? null : item.id,
          campanha_id: dados.campanha ? dados.campanha.id : null,
          campanha_item_id: dados.campanha ? item.id : null
        }).catch(function () { /* exibição é registro: nunca trava a tela */ });
        return;
      }
      postTela(tela.dataset.urlExibicao, {
        playlist_id: dados.playlist ? dados.playlist.id : null,
        item_id: dados.campanha ? null : item.id,
        campanha_id: dados.campanha ? dados.campanha.id : null,
        campanha_item_id: dados.campanha ? item.id : null,
        caixa_id: parseInt(tela.dataset.caixaId, 10) || null,
        terminal_id: parseInt(tela.dataset.terminalId, 10) || null,
        origem: 'tv'
      }).catch(function () { /* exibição é registro: nunca trava a tela */ });
    }
    function slideHtml(item) {
      var cfg = dados.config || {};
      var empresa = cfg.nome_empresa || '';
      if (!item) {
        var padraoSlide = imagemPadraoTela();
        if (padraoSlide) {
          return '<div class="pm-tv-slide"><img src="' +
            esc(resolveMidia(baseUrlT, padraoSlide)) + '" alt=""></div>';
        }
        return '<div class="pm-tv-slide">' +
          (empresa ? '<div class="pm-tv-empresa">' + esc(empresa) + '</div>' : '') +
          '<div class="pm-tv-relogio">' + esc(horaAgora()) + '</div>' +
          '<div class="pm-tv-data">' + esc(dataAgora()) + '</div>' +
          '<p class="pm-tv-vazio">Nenhuma campanha ou playlist ativa para esta TV no momento.</p></div>';
      }
      var titulo = item.titulo ? '<h1 class="pm-tv-slide-titulo">' + esc(item.titulo) + '</h1>' : '';
      var texto = item.texto ? '<p class="pm-tv-slide-texto">' + esc(item.texto) + '</p>' : '';
      if (item.tipo === 'relogio') {
        return '<div class="pm-tv-slide">' +
          (empresa ? '<div class="pm-tv-empresa">' + esc(empresa) + '</div>' : '') + titulo +
          '<div class="pm-tv-relogio">' + esc(horaAgora()) + '</div>' +
          '<div class="pm-tv-data">' + esc(dataAgora()) + '</div>' + texto + '</div>';
      }
      if (item.tipo === 'imagem' && item.midia_url) {
        var fbImg = imagemPadraoTela();
        return '<div class="pm-tv-slide">' + titulo +
          '<img src="' + esc(resolveMidia(baseUrlT, item.midia_url)) + '" alt="' + esc(item.titulo || '') + '"' +
          (fbImg && !item.imagem_padrao ? ' data-midia-fallback="' + esc(resolveMidia(baseUrlT, fbImg)) + '"' : '') + '>' +
          texto + '</div>';
      }
      if (item.tipo === 'video' && item.midia_url) {
        return '<div class="pm-tv-slide">' + titulo +
          '<video src="' + esc(resolveMidia(baseUrlT, item.midia_url)) +
          '" autoplay muted loop playsinline preload="auto"></video>' + texto + '</div>';
      }
      /* texto / promocao (com mídia opcional) */
      var midia = '';
      if (item.midia_url && /\.(mp4|webm|mov)(\?|$)/i.test(item.midia_url)) {
        midia = '<video src="' + esc(resolveMidia(baseUrlT, item.midia_url)) +
          '" autoplay muted loop playsinline preload="auto"></video>';
      } else if (item.midia_url) {
        var fbPromo = imagemPadraoTela();
        midia = '<img src="' + esc(resolveMidia(baseUrlT, item.midia_url)) + '" alt="' + esc(item.titulo || '') + '"' +
          (fbPromo ? ' data-midia-fallback="' + esc(resolveMidia(baseUrlT, fbPromo)) + '"' : '') + '>';
      } else if (imagemPadraoTela()) {
        midia = '<img src="' + esc(resolveMidia(baseUrlT, imagemPadraoTela())) + '" alt="">';
      }
      return '<div class="pm-tv-slide">' +
        (item.tipo === 'promocao' && empresa ? '<div class="pm-tv-empresa">' + esc(empresa) + '</div>' : '') +
        titulo + midia + texto + '</div>';
    }
    function mostrar() {
      clearTimeout(timer);
      var itens = dados.itens || [];
      var item = itens.length ? itens[indice % itens.length] : null;
      var camada = document.getElementById('pm-tv-layout-camada');
      var layout = dados.layout || null;
      if (layout && camada) {
        /* Layout aplicado: blocos posicionados; o slide entra na
         * área principal (sem área principal, slide em tela cheia
         * atrás dos blocos). Topo some: o layout é o desenho. */
        var temPrincipal = (layout.blocos || []).some(function (b) {
          return b.tipo === 'principal';
        });
        camada.innerHTML = layoutHtml(layout, { base: baseUrlT, clima: dados.clima,
          imagemPadrao: imagemPadraoTela(),
          widgets: dados.widgets || {},
          empresa: (dados.config || {}).nome_empresa,
          principalHtml: '<main class="pm-tv-palco" id="pm-tv-palco-layout">' +
            slideHtml(item) + '</main>' });
        camada.hidden = false;
        palco.hidden = temPrincipal;
        if (!temPrincipal) palco.innerHTML = slideHtml(item);
        tickBlocos(camada);
      } else {
        if (camada) { camada.hidden = true; camada.innerHTML = ''; }
        palco.hidden = false;
        palco.innerHTML = slideHtml(item);
      }
      var cfg = dados.config || {};
      if (topoEmpresa) topoEmpresa.textContent = cfg.nome_empresa || (dados.campanha ? dados.campanha.nome : (dados.playlist ? dados.playlist.nome : ''));
      if (topoRelogio) topoRelogio.style.display =
        (cfg.mostrar_relogio === false || dados.layout) ? 'none' : '';
      if (topoEmpresa && dados.layout) topoEmpresa.textContent = '';
      if (rodape) rodape.style.display = cfg.mostrar_rodape === false ? 'none' : '';
      var rodSis = document.getElementById('pm-tv-rodape-sistema');
      if (rodSis) rodSis.textContent = cfg.nome_empresa || 'TV Corporativa';
      var rodCli = document.getElementById('pm-tv-rodape-clima');
      if (rodCli && dados.clima) rodCli.textContent = climaTexto(dados.clima);
      duracaoSlide = Math.max(3, (item && item.duracao_segundos) || cfg.duracao_padrao_segundos || 10) * 1000;
      inicioSlide = Date.now();
      if (progresso) progresso.style.width = '0%';
      if (item) registrar(item);
      /* Erro de mídia (item na área principal, widget ou palco):
       * primeiro a imagem padrão; sem ela, pula o item — mas nunca
       * em loop rápido quando é o único item (fica o texto/fundo). */
      tela.querySelectorAll('img[data-midia-fallback], video').forEach(function (midia) {
        midia.addEventListener('error', function () {
          var fb = midia.dataset ? midia.dataset.midiaFallback : '';
          if (fb && midia.tagName === 'IMG' && midia.src !== fb) {
            midia.removeAttribute('data-midia-fallback');
            midia.src = fb;
            return;
          }
          if ((dados.itens || []).length > 1) proximo();
        }, { once: true });
        if (midia.tagName === 'VIDEO') {
          var tocar = midia.play();
          if (tocar && tocar.catch) tocar.catch(function () { /* autoplay mudo: se travar, o timer avança */ });
        }
      });
      timer = setTimeout(proximo, duracaoSlide);
    }
    function proximo() {
      var itens = dados.itens || [];
      indice = itens.length ? (indice + 1) % itens.length : 0;
      mostrar();
    }
    function carregar() {
      if (publico) {
        if (!tokenTv) { mostrarVinculo(''); return; }
        postPublico(tela.dataset.urlExibir, { token: tokenTv }).then(function (novo) {
          esconderVinculo();
          processarRespostaComunicacao(novo);
          var novaAssinatura = JSON.stringify([novo.playlist, novo.campanha, novo.fundo, novo.itens, novo.config, novo.layout, novo.clima, novo.widgets]);
          if (novaAssinatura !== assinatura) {
            assinatura = novaAssinatura;
            dados = novo;
            indice = 0;
            aplicarFundo(dados.fundo);
            mostrar();
          }
        }).catch(function (e) {
          if (e.status === 401 || e.status === 403) {
            /* Sessão revogada/expirada: volta para o vínculo. */
            tokenTv = '';
            try { localStorage.removeItem('pm_tv_token'); } catch (err) {}
            mostrarVinculo(e.message);
          } else if (!assinatura) {
            mostrarVinculo('');
            if (typeof assocRetomarOuIniciar === 'function' && !assocToken) assocRetomarOuIniciar();
          }
        });
        return;
      }
      var url = tela.dataset.urlTerminal;
      var params = [];
      if (tela.dataset.caixaId) params.push('caixa_id=' + encodeURIComponent(tela.dataset.caixaId));
      if (tela.dataset.terminalId) params.push('terminal_id=' + encodeURIComponent(tela.dataset.terminalId));
      if (tela.dataset.dispositivoId && tela.dataset.dispositivoId !== '0') {
        params.push('dispositivo_id=' + encodeURIComponent(tela.dataset.dispositivoId));
        comDispositivoId = parseInt(tela.dataset.dispositivoId, 10) || comDispositivoId;
      }
      if (params.length) url += (url.indexOf('?') >= 0 ? '&' : '?') + params.join('&');
      fetch(url, { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (j && j.csrf_hash) csrfHashT = j.csrf_hash;
          if (!j || !j.ok) throw new Error((j && j.error) || 'sem playlist');
          var novo = j.data || {};
          processarRespostaComunicacao(novo);
          var novaAssinatura = JSON.stringify([novo.playlist, novo.campanha, novo.fundo, novo.itens, novo.config, novo.layout, novo.clima, novo.widgets]);
          if (novaAssinatura !== assinatura) {
            assinatura = novaAssinatura;
            dados = novo;
            indice = 0;
            aplicarFundo(dados.fundo);
            mostrar();
          }
        })
        .catch(function () {
          if (!assinatura) { assinatura = 'erro'; aplicarFundo(null); mostrar(); }
        });
    }

    /* ===== v1.5.0: comunicação em tela cheia (chamada/mensagem) =====
     * tv/exibir, tv/heartbeat (pública) e tv/terminal (logada) trazem
     * 'comunicacao': fila com chamada do caixa na frente. Overlay
     * chamativo + som WebAudio gerado no navegador (sem arquivo);
     * Confirmar/Recusar/Fechar volta ao Painel (comunicacao/acao) e
     * a programação retoma sozinha após ação, duração ou expiração.
     * Falha de rota/som nunca trava a programação. */
    var comFila = [];
    var comSolicitacoes = []; // fila dedicada de solicitações do caixa
    var comModo = null;       // 'chamada' | 'solicitacoes' | 'mensagem'
    var comAtual = null;
    var comVistas = {};
    var comTimerFim = null;
    var comDispositivoId = null;
    var comRestanteSlide = 0;
    var audioCtx = null;
    var somTimer = null;
    var somLiberado = false;
    var comBox = document.getElementById('pm-tv-comunicacao');
    var btnSom = document.getElementById('pm-tv-btn-som');

    function comData(v) {
      if (!v) return null;
      var d = new Date(String(v).replace(' ', 'T'));
      return isNaN(d.getTime()) ? null : d;
    }
    function processarRespostaComunicacao(dadosResposta) {
      if (!dadosResposta) return;
      if (dadosResposta.config) {
        dados.config = Object.assign({}, dados.config || {}, dadosResposta.config);
      }
      if (dadosResposta.dispositivo_id) {
        comDispositivoId = parseInt(dadosResposta.dispositivo_id, 10) || comDispositivoId;
      } else if (dadosResposta.dispositivo && dadosResposta.dispositivo.id) {
        comDispositivoId = parseInt(dadosResposta.dispositivo.id, 10) || comDispositivoId;
      }
      var lista = dadosResposta.comunicacao;
      if (!Array.isArray(lista)) return;
      var novaSolicitacao = null;
      lista.forEach(function (m) {
        if (!m || m.id == null || comVistas[m.id]) return;
        if (comAtual && comAtual.id === m.id) return;
        if (comFila.some(function (x) { return x.id === m.id; })) return;
        if (comSolicitacoes.some(function (x) { return x.id === m.id; })) return;
        var expira = comData(m.expira_em);
        if (expira && expira.getTime() <= Date.now()) { comVistas[m.id] = true; return; }
        if (m.tipo === 'solicitacao_caixa') {
          comSolicitacoes.push(m); novaSolicitacao = m;
        } else comFila.push(m);
      });
      comSolicitacoes.sort(function (a, b) {
        return String(a.criado_em || '').localeCompare(String(b.criado_em || ''));
      });
      comFila.sort(function (a, b) {
        var pa = a.tipo === 'chamada_caixa' ? 0 : 1;
        var pb = b.tipo === 'chamada_caixa' ? 0 : 1;
        if (pa !== pb) return pa - pb;
        return String(a.criado_em || '').localeCompare(String(b.criado_em || ''));
      });
      /* Prioridade: chamada > fila de solicitações > mensagem. */
      if (comModo === 'solicitacoes' &&
          comFila.length && comFila[0].tipo === 'chamada_caixa') {
        pararSomComunicacao(); clearTimeout(comTimerFim);
        comModo = null; if (comBox) comBox.hidden = true;
      } else if (comAtual && comAtual.tipo !== 'chamada_caixa' &&
          ((comFila.length && comFila[0].tipo === 'chamada_caixa') ||
           comSolicitacoes.length)) {
        pararSomComunicacao();
        clearTimeout(comTimerFim);
        comFila.unshift(comAtual);
        comAtual = null; comModo = null;
        if (comBox) comBox.hidden = true;
      }
      if (comModo === 'solicitacoes') {
        if (novaSolicitacao) mostrarFilaSolicitacoes(novaSolicitacao);
        return;
      }
      if (!comAtual) proximaComunicacao();
    }
    function proximaComunicacao() {
      // Chamada primeiro; depois a fila de solicitações; mensagem por último.
      if (!(comFila.length && comFila[0].tipo === 'chamada_caixa') &&
          comSolicitacoes.length) {
        mostrarFilaSolicitacoes(null);
        return;
      }
      while (comFila.length) {
        var m = comFila.shift();
        var expira = comData(m.expira_em);
        if (expira && expira.getTime() <= Date.now()) { comVistas[m.id] = true; continue; }
        mostrarComunicacao(m);
        return;
      }
    }
    /* Tela dedicada da fila de solicitações (caixas/supervisão):
       lista TODAS as ativas (caixa/operador/motivo/hora), sem botão
       de confirmação; som configurável a cada nova; expira/retorna
       à programação sozinha. Histórico fica no Painel. */
    function mostrarFilaSolicitacoes(nova) {
      if (!comBox) {
        comSolicitacoes.forEach(function (m) { comVistas[m.id] = true; });
        comSolicitacoes = []; return;
      }
      var agora = Date.now();
      comSolicitacoes = comSolicitacoes.filter(function (m) {
        var expira = comData(m.expira_em);
        if (expira && expira.getTime() <= agora) { comVistas[m.id] = true; return false; }
        return true;
      });
      if (!comSolicitacoes.length) { comModo = null; comBox.hidden = true; return; }
      var primeiraVez = comModo !== 'solicitacoes';
      comModo = 'solicitacoes'; comAtual = null;
      comBox.dataset.tipo = 'solicitacao_caixa';
      comBox.dataset.semConfirmacao = '1';
      document.getElementById('pm-tv-comunicacao-rotulo').textContent =
        comSolicitacoes.some(function (m) { return m.categoria === 'emergencia'; })
          ? '🚨 Emergência / supervisões' : 'Chamadas de supervisor';
      document.getElementById('pm-tv-comunicacao-titulo').textContent =
        comSolicitacoes.length + (comSolicitacoes.length === 1
          ? ' solicitação aguardando' : ' solicitações aguardando');
      var textoEl = document.getElementById('pm-tv-comunicacao-texto');
      textoEl.hidden = false;
      textoEl.innerHTML = comSolicitacoes.map(function (m) {
        var origem = m.origem || {};
        var hora = comData(m.criado_em);
        var horaTxt = hora ? hora.toLocaleTimeString('pt-BR',
          { hour: '2-digit', minute: '2-digit' }) : '';
        var emergencia = m.categoria === 'emergencia';
        return '<div class="pm-tv-solicitacao-linha' +
          (emergencia ? ' pm-tv-solicitacao-emergencia' : '') + '">' +
          (emergencia ? '🚨 <strong>EMERGÊNCIA</strong> · ' : '') +
          '<strong>' + esc(origem.caixa_nome || 'Caixa') + '</strong>' +
          (origem.usuario_nome && !m.exibicao_neutra ? ' · ' + esc(origem.usuario_nome) : '') +
          ' — ' + esc(m.exibicao_neutra ? (m.texto || 'Comparecer ao caixa.')
            : (m.motivo || m.texto || 'Solicitação')) +
          (horaTxt ? ' <span class="pm-tv-solicitacao-hora">' + esc(horaTxt) + '</span>' : '') +
          '</div>';
      }).join('');
      document.getElementById('pm-tv-comunicacao-detalhe').textContent =
        'Sem confirmação: a fila some ao expirar e a programação volta.';
      ['confirmar', 'recusar', 'fechar'].forEach(function (a) {
        document.getElementById('pm-tv-comunicacao-' + a).hidden = true;
      });
      var acoesBox = comBox.querySelector('.pm-tv-comunicacao-acoes');
      if (acoesBox) acoesBox.hidden = true;
      var caixa = document.getElementById('pm-tv-comunicacao-caixa');
      if (caixa) {
        caixa.classList.add('pm-tv-comunicacao-pulso');
        if (caixa.focus) caixa.focus();
      }
      if (primeiraVez) {
        comRestanteSlide = Math.max(1000, inicioSlide + duracaoSlide - Date.now());
        clearTimeout(timer);
      }
      comBox.hidden = false;
      comSolicitacoes.forEach(confirmarExibidaComunicacao);
      var referencia = nova || comSolicitacoes[comSolicitacoes.length - 1];
      if (nova || primeiraVez) tocarSomComunicacao(referencia);
      var duracao = Math.max(5, Math.min(3600,
        parseInt(referencia.duracao_segundos, 10) || 60)) * 1000;
      var expiraRef = comData(referencia.expira_em);
      if (expiraRef) duracao = Math.min(duracao,
        Math.max(1000, expiraRef.getTime() - Date.now()));
      clearTimeout(comTimerFim);
      comTimerFim = setTimeout(function () { encerrarComunicacao(); }, duracao);
    }
    function mostrarComunicacao(m) {
      if (!comBox) { comVistas[m.id] = true; return; }
      comAtual = m;
      comModo = m.tipo === 'chamada_caixa' ? 'chamada' : 'mensagem';
      var chamada = m.tipo === 'chamada_caixa';
      var sistema = m.tipo === 'notificacao_sistema';
      var origem = m.origem || {};
      comBox.dataset.tipo = chamada ? 'chamada_caixa'
        : (sistema ? 'notificacao_sistema' : 'mensagem_admin');
      document.getElementById('pm-tv-comunicacao-rotulo').textContent =
        chamada ? 'Chamada para o cliente'
          : (sistema ? 'Aviso do sistema' : 'Mensagem do administrador');
      // Cliente: título educado do Painel (nome/OS/caixa), nunca motivo.
      document.getElementById('pm-tv-comunicacao-titulo').textContent =
        m.titulo || (chamada
          ? (origem.caixa_nome ? origem.caixa_nome + ' chamando' : 'Caixa chamando')
          : 'Aviso');
      var textoEl = document.getElementById('pm-tv-comunicacao-texto');
      textoEl.textContent = m.texto || '';
      textoEl.hidden = !m.texto;
      var detalhes = [];
      if (chamada && origem.caixa_nome) detalhes.push(origem.caixa_nome);
      if (chamada && origem.usuario_nome) detalhes.push('Operador: ' + origem.usuario_nome);
      // Motivo interno NUNCA na tela de cliente nem na de sistema.
      if (!chamada && !sistema && m.motivo) detalhes.push('Motivo: ' + m.motivo);
      if (!chamada && !sistema && m.remetente_nome) detalhes.push('De: ' + m.remetente_nome);
      document.getElementById('pm-tv-comunicacao-detalhe').textContent =
        detalhes.join(' · ');
      /* Chamada do caixa: NENHUM botão (sem confirmação) — só a
         tela da chamada com foco total; expira e volta sozinha.
         Mensagem do administrador mantém as ações. */
      var semConfirmacao = chamada || sistema || m.exige_confirmacao === false ||
        (Array.isArray(m.acoes) && m.acoes.length === 0);
      comBox.dataset.semConfirmacao = semConfirmacao ? '1' : '0';
      document.getElementById('pm-tv-comunicacao-confirmar').hidden = semConfirmacao;
      document.getElementById('pm-tv-comunicacao-recusar').hidden = semConfirmacao || !chamada;
      document.getElementById('pm-tv-comunicacao-fechar').hidden = semConfirmacao || chamada;
      var acoesBox = comBox.querySelector('.pm-tv-comunicacao-acoes');
      if (acoesBox) acoesBox.hidden = semConfirmacao;
      ['confirmar', 'recusar', 'fechar'].forEach(function (a) {
        document.getElementById('pm-tv-comunicacao-' + a).disabled = false;
      });
      var caixa = document.getElementById('pm-tv-comunicacao-caixa');
      if (caixa) caixa.classList.toggle('pm-tv-comunicacao-pulso', chamada);
      /* Pausa a rotação; retoma de onde parou ao fechar. */
      comRestanteSlide = Math.max(1000, inicioSlide + duracaoSlide - Date.now());
      clearTimeout(timer);
      comBox.hidden = false;
      confirmarExibidaComunicacao(m);
      if (semConfirmacao) {
        var caixaFoco = document.getElementById('pm-tv-comunicacao-caixa');
        if (caixaFoco && caixaFoco.focus) caixaFoco.focus();
      } else {
        var btnConfirmar = document.getElementById('pm-tv-comunicacao-confirmar');
        if (btnConfirmar) btnConfirmar.focus();
      }
      tocarSomComunicacao(m);
      var duracao = Math.max(5, Math.min(3600,
        parseInt(m.duracao_segundos, 10) || 30)) * 1000;
      var expira = comData(m.expira_em);
      if (expira) duracao = Math.min(duracao, Math.max(1000, expira.getTime() - Date.now()));
      clearTimeout(comTimerFim);
      comTimerFim = setTimeout(function () { encerrarComunicacao(); }, duracao);
    }
    function encerrarComunicacao() {
      if (comModo === 'solicitacoes') {
        comSolicitacoes.forEach(function (m) { comVistas[m.id] = true; });
        comSolicitacoes = [];
      }
      if (comAtual) comVistas[comAtual.id] = true;
      comAtual = null; comModo = null;
      clearTimeout(comTimerFim);
      pararSomComunicacao();
      if (comBox) comBox.hidden = true;
      if (comFila.length || comSolicitacoes.length) { proximaComunicacao(); return; }
      /* Volta à programação retomando o slide pausado. */
      inicioSlide = Date.now() - Math.max(0, duracaoSlide - comRestanteSlide);
      clearTimeout(timer);
      timer = setTimeout(proximo, comRestanteSlide || duracaoSlide);
    }
    function confirmarExibidaComunicacao(m) {
      /* Confirma ao Painel que a tela MOSTROU (diagnóstico distingue
       * entregue no payload de exibida de verdade). Silencioso. */
      if (!m || !tela.dataset.urlComunicacaoAcao) return;
      if (publico) {
        postPublico(tela.dataset.urlComunicacaoAcao, {
          mensagem_id: m.id, acao: 'exibida', token: tokenTv,
          dispositivo_id: comDispositivoId
        }).catch(function () {});
        return;
      }
      postTela(tela.dataset.urlComunicacaoAcao, {
        mensagem_id: m.id, acao: 'exibida', dispositivo_id: comDispositivoId
      }).catch(function () {});
    }
    function registrarAcaoComunicacao(acao) {
      if (!comAtual) return;
      if (comAtual.tipo === 'chamada_caixa' || comAtual.tipo === 'solicitacao_caixa' || comAtual.exige_confirmacao === false) return;
      var m = comAtual;
      ['confirmar', 'recusar', 'fechar'].forEach(function (a) {
        document.getElementById('pm-tv-comunicacao-' + a).disabled = true;
      });
      var concluir = function () { encerrarComunicacao(); };
      if (!tela.dataset.urlComunicacaoAcao) { concluir(); return; }
      if (publico) {
        postPublico(tela.dataset.urlComunicacaoAcao, {
          token: tokenTv, mensagem_id: m.id, acao: acao,
          dispositivo_id: comDispositivoId
        }).then(concluir).catch(concluir);
        return;
      }
      postTela(tela.dataset.urlComunicacaoAcao, {
        mensagem_id: m.id, acao: acao, dispositivo_id: comDispositivoId,
        caixa_id: parseInt(tela.dataset.caixaId, 10) || null,
        terminal_id: parseInt(tela.dataset.terminalId, 10) || null
      }).then(concluir).catch(concluir);
    }
    if (comBox) {
      document.getElementById('pm-tv-comunicacao-confirmar')
        .addEventListener('click', function () { registrarAcaoComunicacao('confirmada'); });
      document.getElementById('pm-tv-comunicacao-recusar')
        .addEventListener('click', function () { registrarAcaoComunicacao('recusada'); });
      document.getElementById('pm-tv-comunicacao-fechar')
        .addEventListener('click', function () { registrarAcaoComunicacao('fechada'); });
    }

    /* Som gerado no navegador (WebAudio): sino, campainha, alerta e
     * suave, no volume configurado, repetindo até expirar (chamada) ou confirmar/expirar (mensagem)
     * quando repetir estiver ligado. Autoplay pode ser bloqueado
     * pelo navegador até alguém tocar na tela: nesse caso aparece o
     * botão discreto "Ativar som das chamadas" (limite documentado). */
    /* O gerador em si é o compartilhado (somGarantirAudio/somPadrao,
     * topo do arquivo) — o mesmo das prévias das configurações/admin;
     * aqui só o estado da tela (liberado? botão "Ativar som e voz"). */
    function garantirAudio() {
      audioCtx = somGarantirAudio();
      somLiberado = !!audioCtx && audioCtx.state === 'running';
      if (btnSom) btnSom.hidden = somLiberado;
      return audioCtx;
    }
    function padraoSom(nome, volume) {
      return somPadrao(nome, volume);
    }
    /* Voz sintetizada do navegador (speechSynthesis, pt-BR): fala o
     * número do caixa na chamada ("Caixa 2 chamando", com o motivo) e
     * o texto da mensagem do administrador. Config vem da central
     * (dados.config: chamada_voz_ativa/velocidade/repetir/nome e
     * mensagem_voz_ativa) e pode vir sobrescrita na própria
     * comunicação (voz_*). Sequência sem sobrepor: som curto -> voz
     * -> pausa, repetindo conforme a configuração até expirar (chamada, sem confirmação) ou
     * confirmar/recusar/fechar/expirar (mensagem). Depende da voz instalada no aparelho
     * e da política de autoplay: sem interação prévia o navegador
     * pode segurar som e voz — aí aparece "Ativar som e voz" e
     * qualquer toque/tecla libera. */
    var vozTimer = null;
    var vozFalando = false;
    var vozComecou = false;
    function vozConfig(m) {
      var cfg = dados.config || {};
      var voz = m.voz || {};
      var chamada = m.tipo === 'chamada_caixa';
      var ativa = voz.ativa != null ? voz.ativa
        : (m.voz_ativa != null ? m.voz_ativa
          : (chamada ? cfg.chamada_voz_ativa : cfg.mensagem_voz_ativa));
      var velocidade = parseFloat(voz.velocidade != null ? voz.velocidade
        : (m.voz_velocidade != null ? m.voz_velocidade
          : cfg.chamada_voz_velocidade));
      /* repetir = numero de vezes que fala (0/1 = uma vez) */
      var repetir = parseInt(voz.repetir != null ? voz.repetir
        : (m.voz_repetir != null ? m.voz_repetir
          : cfg.chamada_voz_repetir), 10);
      return {
        ativa: ativa == null ? false : !!ativa && ativa !== '0',
        velocidade: isNaN(velocidade) ? 1
          : Math.max(0.5, Math.min(2, velocidade)),
        vezes: isNaN(repetir) || repetir < 1 ? 1 : Math.min(5, repetir),
        nome: String(voz.nome || m.voz_nome || cfg.chamada_voz_nome || '').trim()
      };
    }
    function textoFalado(m) {
      // Fonte única: texto_voz montado pelo Painel (cliente = educado,
      // sem motivo interno; neutro = genérico). Fallback seguro.
      if (m.texto_voz) return m.texto_voz;
      var origem = m.origem || {};
      if (m.tipo === 'chamada_caixa') {
        var quem = origem.caixa_nome ||
          (origem.caixa_id ? 'Caixa ' + origem.caixa_id : 'Caixa');
        return 'Cliente, por favor, dirija-se ao ' + quem + '. Obrigado!';
      }
      if (m.tipo === 'solicitacao_caixa') {
        return m.exibicao_neutra ? 'Equipe, por favor, comparecer ao caixa.'
          : ((m.titulo ? m.titulo + '. ' : '') + (m.motivo || m.texto || '')).trim();
      }
      return ((m.titulo ? m.titulo + '. ' : '') + (m.texto || '')).trim();
    }
    function escolherVoz(nome) {
      if (!window.speechSynthesis) return null;
      var vozes = speechSynthesis.getVoices() || [];
      if (nome) {
        var exata = vozes.filter(function (v) { return v.name === nome; })[0];
        if (exata) return exata;
      }
      var ptBr = vozes.filter(function (v) {
        return /^pt[-_]BR/i.test(v.lang || '');
      });
      var pt = vozes.filter(function (v) { return /^pt/i.test(v.lang || ''); });
      return ptBr[0] || pt[0] || null;
    }
    if (window.speechSynthesis && speechSynthesis.addEventListener) {
      speechSynthesis.addEventListener('voiceschanged', function () {
        /* vozes carregam async: a próxima fala já escolhe certo */
      });
    }
    function falarComunicacao(m, aoTerminar) {
      var vc = vozConfig(m);
      var texto = textoFalado(m);
      if (!vc.ativa || !texto || !window.speechSynthesis) {
        if (aoTerminar) aoTerminar(false);
        return;
      }
      try {
        speechSynthesis.cancel();
        var fala = new SpeechSynthesisUtterance(texto);
        fala.lang = 'pt-BR';
        var voz = escolherVoz(vc.nome);
        if (voz) fala.voice = voz;
        fala.rate = vc.velocidade;
        fala.volume = Math.max(0, Math.min(100,
          m.volume == null ? 100 : parseInt(m.volume, 10) || 0)) / 100;
        vozFalando = true;
        vozComecou = false;
        var terminou = false;
        var concluir = function (falou) {
          if (terminou) return;
          terminou = true;
          vozFalando = false;
          if (aoTerminar) aoTerminar(falou);
        };
        fala.onstart = function () {
          vozComecou = true;
          if (btnSom && somLiberado) btnSom.hidden = true;
        };
        fala.onend = function () { concluir(true); };
        fala.onerror = function () { concluir(vozComecou); };
        speechSynthesis.speak(fala);
        /* Sem onstart em 1,5s = voz segurada (autoplay): mostra o
         * botão discreto; o ciclo continua sem travar a tela. */
        setTimeout(function () {
          if (!vozComecou && comAtual === m && btnSom) btnSom.hidden = false;
        }, 1500);
        /* Rede de segurança: onend nem sempre dispara em TV. */
        var estimativa = Math.min(60000,
          4000 + texto.length * 110 / vc.velocidade);
        setTimeout(function () { concluir(vozComecou); }, estimativa);
      } catch (e) {
        vozFalando = false;
        if (aoTerminar) aoTerminar(false);
      }
    }
    function tocarSomComunicacao(m) {
      pararSomComunicacao();
      var nome = m.som || 'sino';
      var volume = Math.max(0, Math.min(100,
        m.volume == null ? 80 : parseInt(m.volume, 10) || 0)) / 100 * 0.5;
      var vc = vozConfig(m);
      var temSom = nome !== 'nenhum' && volume > 0 && !!garantirAudio();
      var cicloSom = temSom ? padraoSom(nome, volume) : 250;
      if (!vc.ativa) {
        if (temSom && m.repetir) {
          somTimer = setInterval(function () {
            if (!comAtual) { pararSomComunicacao(); return; }
            if (garantirAudio() && somLiberado) padraoSom(nome, volume);
          }, cicloSom + 900);
        }
        return;
      }
      /* Som curto -> voz -> pausa, pelo numero de vezes da config
       * (chamada_voz_repetir); depois, se o som repete, ele continua
       * sozinho ate expirar (chamada) ou confirmar/recusar/fechar/expirar (mensagem). */
      var falas = 0;
      var agendarVoz = function () {
        vozTimer = setTimeout(function () {
          if (comAtual !== m) return;
          falas++;
          falarComunicacao(m, function () {
            if (comAtual !== m) return;
            if (falas < vc.vezes) {
              vozTimer = setTimeout(function () {
                if (comAtual !== m) return;
                if (temSom && garantirAudio() && somLiberado) {
                  padraoSom(nome, volume);
                }
                agendarVoz();
              }, 1200);
            } else if (temSom && m.repetir) {
              somTimer = setInterval(function () {
                if (!comAtual) { pararSomComunicacao(); return; }
                if (garantirAudio() && somLiberado) padraoSom(nome, volume);
              }, cicloSom + 900);
            }
          });
        }, cicloSom + 250);
      };
      agendarVoz();
    }
    function pararSomComunicacao() {
      if (somTimer) { clearInterval(somTimer); somTimer = null; }
      if (vozTimer) { clearTimeout(vozTimer); vozTimer = null; }
      vozFalando = false;
      try {
        if (window.speechSynthesis) speechSynthesis.cancel();
      } catch (e) { /* sem voz: só o visual continua */ }
    }
    /* Qualquer toque/tecla libera áudio e voz (autoplay). */
    ['pointerdown', 'keydown'].forEach(function (evento) {
      document.addEventListener(evento, function () {
        var estavaBloqueado = !somLiberado || (comAtual && !vozComecou);
        garantirAudio();
        if (estavaBloqueado && comAtual) tocarSomComunicacao(comAtual);
        else if (btnSom && somLiberado && !comAtual) btnSom.hidden = true;
      });
    });
    if (btnSom) {
      btnSom.addEventListener('click', function () {
        garantirAudio();
        if (comAtual) { tocarSomComunicacao(comAtual); return; }
        if (somLiberado) padraoSom('sino', 0.35);
        falarComunicacao({ tipo: 'mensagem_admin', voz_ativa: true,
          texto: 'Som e voz das chamadas ativados.', volume: 100 }, function () {});
        if (btnSom) btnSom.hidden = true;
      });
    }

    var btnFs = document.getElementById('pm-tv-btn-fullscreen');
    if (btnFs) {
      btnFs.addEventListener('click', function () {
        var el = document.documentElement;
        if (document.fullscreenElement) { document.exitFullscreen(); }
        else if (el.requestFullscreen) { el.requestFullscreen(); }
      });
      document.addEventListener('fullscreenchange', function () {
        btnFs.style.display = document.fullscreenElement ? 'none' : '';
      });
    }
    /* Som/voz ligados por padrão, mas o navegador pode exigir um
     * gesto: o botão "Ativar som e voz" fica visível desde a abertura
     * até o áudio estar liberado (nunca descobrir só na chamada). */
    if (btnSom) btnSom.hidden = false;
    garantirAudio();
    aplicarFundo(null);
    mostrar();
    carregar();
    /* Chamada precisa chegar rápido: pública ouve o heartbeat (5s) e
     * recarrega a programação a cada 30s; logada consulta o terminal
     * a cada 5s (só redesenha se a assinatura mudar). */
    setInterval(carregar, publico ? 30000 : 5000);
  }
})();

/* Lista enxuta (transversal): ultimos 10 registros resumidos; o resto
 * so aparece no "Mostrar mais" (+10 por toque). Detalhe continua ao
 * abrir o registro. Agrupa por pai (tbody/secao), respeita item
 * oculto por filtro/busca e reaplica quando a lista e redesenhada.
 * Sem style=/JS inline; impressao mostra tudo (CSS @media print). */
(function () {
  var LISTAS = [["#pm-tv-lista", ".pm-tv-playlist"], ["#pm-tv-lista-campanhas", ":scope > *"], ["#pm-tv-lista-grupos", ":scope > *"], ["#pm-tv-lista-dispositivos", ":scope > *"], ["#pm-tv-msg-historico", ":scope > *"]];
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
