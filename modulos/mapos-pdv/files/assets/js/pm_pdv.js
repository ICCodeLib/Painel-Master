// PDV / Frente de Caixa v3.2.13 — rodapé colado embaixo (fluxo flex,
// sem fixed/reserva) e importar Pedido/OS sem botões na tela: bipar/
// digitar QR/código de OS/pedido na pesquisa + Enter, ou modal (F3).
// v1.6.32 — banco local baixa de verdade:
// timeout proprio, erro preciso na barra, botao Baixar agora,
// sem downloads sobrepostos e gravacao confirmada no IndexedDB.
// v1.6.18 — apresentação (responsivo PC + celular).
// v1.6.16: Redução Z ao fechar (modal Imprimir/Não) + conferência
// de fechamentos na Retaguarda (pendentes, aprovar/divergência,
// reimprimir Z) — docs/REDUCAO-Z.md.
// v1.6.15: caixa fechado mostra SÓ opções de caixa fechado (abrir,
// configurações locais no app local, sair) — operação/venda/itens/
// pagamento invisíveis e inacessíveis (CSS + atalhos barrados) até
// abrir o turno; login sem autofill de senha salva (ver pdv_entrada).
// v1.5.0: cobrança em MODAL amplo sem mouse (F4 abre; Enter avança
// forma→recebido→Finalizar; Alt+1..5 preenche o restante; F7 cliente
// no modal; Esc volta sem perder venda/valores; foco preso), caixa
// sempre isolado (index redireciona p/ standalone), chamada em F12
// (tecla escolhível central/admin sincronizada; TV sem confirmação)
// e avisos de cache/atualização/sincronização/offline SÓ na barra de
// status e na área de mensagens — nunca sobre pagamento/itens, sem
// cobrir a operação nem roubar foco (feedback sem scrollIntoView).
// v1.4.1: campo de valor/quantidade NÃO aceita texto — máscara
// monetária em centavos pt-BR ao digitar (12345 -> 123,45), colar
// sanitizado (só dígitos entram), quantidade inteira só dígitos,
// inputmode/pattern p/ teclado numérico e validação no envio com
// mensagem + foco no campo (caixa e admin).
// v1.4.0: comunicação caixa ↔ TV/administrador — botão Chamar (tecla configurável, F12 padrão,
// motivo rápido/opcional, sem travar a venda) e banner de mensagem do
// administrador (polling ~10s silencioso, fila uma por vez, Alt+C
// confirma / Alt+R recusa / Alt+X fecha, some ao expirar; offline
// não chama nem mostra banner) — docs/COMUNICACAO.md.
// v1.3.0: caixa sem cortes (1366x768/1280x720/celular, sem rolar a
// página), cliente OCULTO por padrão (F7/botão discreto ou quando
// necessário: fiado, exigir_cliente, cliente padrão, identificado),
// pagamentos compactos em linhas e itens com mais espaço. Registro
// de formas aceita provedor/tipo do Painel (gateway futuro aparece
// desabilitado até o módulo provedor existir — docs/GATEWAYS-PAGAMENTO.md).
// v1.2.0: cliente só no pagamento (F7), cliente padrão configurável
// (consumidor_final_cliente_id), botão Inserir visível nos resultados
// com navegação por setas/Enter e fluxo sem mouse revisado (foco não
// é roubado pelo ping de 30s).
// v1.1.0: PDV OFFLINE (cache IndexedDB + fila persistente + sync via
// Painel, fiado bloqueado offline) — docs/OFFLINE.md.
// v1.0.9: fundo amigável do caixa + protetor de tela (imagem/vídeo ou
// playlist da TV corporativa via Painel) — docs/FUNDO-PROTETOR-TV.md.
// Arquivo externo versionado (?v=150): a CSP da base é script-src 'self'
// (script inline, mesmo com nonce, é bloqueado). Dados iniciais vêm em
// JSON embutido (type="application/json", não executável).
// Valores monetários SEMPRE em centavos (inteiros) no contrato com o
// Painel; a tela converte de/para "R$ 1.234,56".
// Cada venda/movimentação leva um UUID gerado no cliente
// (crypto.randomUUID com fallback) — chave de idempotência online e
// na fila offline (docs/OFFLINE.md).
document.addEventListener('DOMContentLoaded', function () {
  var root = document.getElementById('pm-pdv-app');
  if (!root) return;

  var csrfName = root.dataset.csrfName;
  var csrfHash = root.dataset.csrfHash;
  var dados = {};
  try { dados = JSON.parse(document.getElementById('pm-pdv-dados').textContent || '{}'); } catch (e) { dados = {}; }
  var usuario = dados.usuario || {};

  var FORMAS_PADRAO = [
    { forma: 'dinheiro', rotulo: 'Dinheiro' },
    { forma: 'pix', rotulo: 'PIX' },
    { forma: 'cartao_credito', rotulo: 'Cartão de crédito' },
    { forma: 'cartao_debito', rotulo: 'Cartão de débito' },
    { forma: 'fiado', rotulo: 'Fiado' },
    { forma: 'vale_troca', rotulo: 'Vale-troca' }
  ];
  var ROTULOS = {};
  FORMAS_PADRAO.forEach(function (f) { ROTULOS[f.forma] = f.rotulo; });

  function $(id) { return document.getElementById(id); }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function brl(centavos) {
    var v = (Number(centavos) || 0) / 100;
    return 'R$ ' + v.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }
  // "1.234,56" / "1234.56" / "50" -> centavos (inteiro).
  // Texto com letras NÃO vira valor (0): a máscara abaixo impede a
  // digitação e a validação de envio recusa o campo com mensagem.
  function parseCentavos(texto) {
    if (texto == null) return 0;
    var s = String(texto).trim().replace(/[R$\s]/g, '');
    if (!s || /[A-Za-z]/.test(s)) return 0;
    if (s.indexOf(',') >= 0) s = s.replace(/\./g, '').replace(',', '.');
    var n = parseFloat(s);
    return isNaN(n) ? 0 : Math.max(0, Math.round(n * 100));
  }
  // ---- Campos numéricos (v1.4.1): texto NÃO entra em campo de valor ----
  // Moeda: máscara em CENTAVOS pt-BR ao digitar (12345 -> "123,45";
  // 1234567 -> "12.345,67"). Só dígitos entram: letras/símbolos são
  // bloqueados no keydown/beforeinput e removidos no input (autofill/
  // IME); vírgula/ponto são aceitos mas não mudam nada — a máscara já
  // posiciona a vírgula. Colar/arrastar é SANITIZADO do mesmo jeito:
  // só os dígitos do texto colado entram, no lugar da seleção
  // ("abc123,45xyz" em campo vazio/selecionado -> "123,45"; sinal de
  // menos e "R$" são descartados, nunca vira negativo). Quantidade/
  // id/dias: só dígitos (inteiro). Percentual: dígitos + uma vírgula
  // (ponto vira vírgula), até 2 casas. A busca de produto/cliente NÃO
  // usa estas máscaras (leitor de código de barras intacto).
  function formatarCentavos(centavos) {
    var c = Math.max(0, Math.round(Number(centavos) || 0));
    var s = String(c);
    while (s.length < 3) s = '0' + s;
    var inteiro = s.slice(0, -2).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    return inteiro + ',' + s.slice(-2);
  }
  function digitosDe(texto) { return String(texto == null ? '' : texto).replace(/\D/g, ''); }
  function mascaraMoedaTexto(texto) {
    var d = digitosDe(texto).replace(/^0+(?=\d)/, '').slice(0, 15);
    return d ? formatarCentavos(Number(d)) : '';
  }
  function mascaraInteiroTexto(texto, maxDigitos) {
    return digitosDe(texto).slice(0, maxDigitos || 10);
  }
  function mascaraDecimalTexto(texto) {
    var s = String(texto == null ? '' : texto).replace(/[^\d.,]/g, '');
    if (!s) return '';
    var partes = s.split(/[.,]/);
    var inteiro = digitosDe(partes[0]).slice(0, 3).replace(/^0+(?=\d)/, '');
    if (partes.length === 1) return inteiro;
    if (!inteiro) inteiro = '0';
    return inteiro + ',' + digitosDe(partes.slice(1).join('')).slice(0, 2);
  }
  function parseDecimalBR(texto) {
    var s = String(texto == null ? '' : texto).trim();
    if (!s || /[A-Za-z]/.test(s)) return 0;
    return parseFloat(s.replace(/\./g, '').replace(',', '.')) || 0;
  }
  function moedaValida(texto) {
    var s = String(texto == null ? '' : texto).trim();
    return !s || /^\d{1,3}(\.\d{3})*,\d{2}$/.test(s) || /^\d+,\d{2}$/.test(s);
  }
  function inteiroValido(texto, min, max) {
    var s = String(texto == null ? '' : texto).trim();
    if (!/^\d+$/.test(s)) return false;
    var n = parseInt(s, 10);
    return n >= min && (max == null || n <= max);
  }
  function decimalValido(texto, min, max) {
    var s = String(texto == null ? '' : texto).trim();
    if (!/^\d+(,\d{1,2})?$/.test(s)) return false;
    var n = parseDecimalBR(s);
    return n >= min && (max == null || n <= max);
  }
  function tipoCampoNumerico(el) {
    if (!el || !el.dataset) return null;
    if ('pmMoeda' in el.dataset) return 'moeda';
    if ('pmInteiro' in el.dataset) return 'inteiro';
    if ('pmDecimal' in el.dataset) return 'decimal';
    return null;
  }
  function mascararValor(tipo, texto, el) {
    if (tipo === 'moeda') return mascaraMoedaTexto(texto);
    if (tipo === 'decimal') return mascaraDecimalTexto(texto);
    return mascaraInteiroTexto(texto, el && el.dataset ? Number(el.dataset.pmMaxDigitos) || 10 : 10);
  }
  // Teclado numérico no celular + sem autocomplete: vale p/ campo
  // estático e dinâmico (chamar após renderizar HTML novo).
  function ligarMascarasNumericas(escopo) {
    var raiz = escopo || document;
    var campos = [];
    if (raiz.querySelectorAll) {
      campos = Array.prototype.slice.call(
        raiz.querySelectorAll('[data-pm-moeda],[data-pm-inteiro],[data-pm-decimal]'));
    }
    if (raiz !== document && tipoCampoNumerico(raiz)) campos.push(raiz);
    campos.forEach(function (el) {
      var tipo = tipoCampoNumerico(el);
      if (el.type === 'number') el.type = 'text';
      el.setAttribute('inputmode', tipo === 'inteiro' ? 'numeric' : 'decimal');
      el.setAttribute('autocomplete', 'off');
      el.setAttribute('pattern', tipo === 'inteiro' ? '[0-9]*' : '[0-9]*[,.]?[0-9]*');
    });
  }
  function limparInvalido(el) {
    if (!el || !el.classList) return;
    el.classList.remove('pm-pdv-campo-invalido');
    el.removeAttribute('aria-invalid');
  }
  // Marca, foca e seleciona o campo recusado; devolve a mensagem.
  function marcarInvalido(el, msg) {
    if (el) {
      el.classList.add('pm-pdv-campo-invalido');
      el.setAttribute('aria-invalid', 'true');
      el.focus();
      if (el.select) el.select();
    }
    return msg;
  }
  // Validação de envio (null = ok; senão mensagem + foco no campo).
  function validarMoedaCampo(el, rotulo, maiorQueZero) {
    if (!el) return null;
    if (!moedaValida(el.value)) {
      return marcarInvalido(el, rotulo + ': informe só números (ex.: 123,45). Texto não é aceito em campo de valor.');
    }
    if (maiorQueZero && parseCentavos(el.value) <= 0) {
      return marcarInvalido(el, rotulo + ': informe um valor maior que zero.');
    }
    limparInvalido(el);
    return null;
  }
  function validarInteiroCampo(el, rotulo, min, max, vazioOk) {
    if (!el) return null;
    if (!String(el.value || '').trim() && vazioOk) { limparInvalido(el); return null; }
    if (!inteiroValido(el.value, min, max)) {
      return marcarInvalido(el, rotulo + ': informe só números inteiros' +
        (max != null ? ' entre ' + min + ' e ' + max : ' a partir de ' + min) + '.');
    }
    limparInvalido(el);
    return null;
  }
  function validarDecimalCampo(el, rotulo, min, max, vazioOk) {
    if (!el) return null;
    if (!String(el.value || '').trim() && vazioOk) { limparInvalido(el); return null; }
    if (!decimalValido(el.value, min, max)) {
      return marcarInvalido(el, rotulo + ': informe só números' +
        (max != null ? ' entre ' + min + ' e ' + max : '') + ' (ex.: 10,5).');
    }
    limparInvalido(el);
    return null;
  }
  // Delegação em captura: a máscara roda ANTES dos handlers de
  // recalcular/change do campo, sem quebrar Enter/atalhos (F2/F4/
  // F6/F7/F8/F9/F12/Esc têm key.length > 1 ou Alt e passam).
  // Minimizar o caixa (atalho configurável no Painel, padrão Alt+M;
  // sem tecla F). Navegador não minimiza por script: sai da tela
  // cheia e tira o foco; no app do caixa, o mesmo atalho minimiza.
  document.addEventListener('keydown', function (ev) {
    var atalho = (window.__pmPdvConfig && window.__pmPdvConfig.minimizar_atalho) || 'Alt+M';
    if (atalho === 'nenhuma') return;
    var tecla = String(ev.key || '').toUpperCase();
    var bate = (atalho === 'Alt+M' && ev.altKey && !ev.ctrlKey && tecla === 'M')
      || (atalho === 'Alt+J' && ev.altKey && !ev.ctrlKey && tecla === 'J')
      || (atalho === 'Ctrl+Alt+M' && ev.altKey && ev.ctrlKey && tecla === 'M');
    if (!bate) return;
    ev.preventDefault();
    if (document.fullscreenElement && document.exitFullscreen) document.exitFullscreen();
    try { window.blur(); } catch (e) { /* navegador segura o foco */ }
    if (window.parent && window.parent !== window) {
      window.parent.postMessage({ pmPdvMinimizar: true }, '*');
    }
  }, true);
  document.addEventListener('keydown', function (ev) {
    var tipo = tipoCampoNumerico(ev.target);
    if (!tipo || ev.ctrlKey || ev.metaKey || ev.altKey) return;
    if (ev.key && ev.key.length === 1) {
      var ok = /\d/.test(ev.key) || (tipo !== 'inteiro' && (ev.key === ',' || ev.key === '.'));
      if (!ok) ev.preventDefault();
    }
  }, true);
  document.addEventListener('beforeinput', function (ev) {
    var tipo = tipoCampoNumerico(ev.target);
    if (!tipo) return;
    if (ev.inputType === 'insertText' && ev.data) {
      var limpo = tipo === 'inteiro' ? digitosDe(ev.data) : ev.data.replace(/[^\d.,]/g, '');
      if (limpo !== ev.data) ev.preventDefault();
    }
  }, true);
  function colarNumerico(ev) {
    var tipo = tipoCampoNumerico(ev.target);
    if (!tipo) return;
    var fonte = ev.clipboardData || ev.dataTransfer;
    var texto = fonte ? (fonte.getData('text') || '') : '';
    ev.preventDefault();
    var el = ev.target;
    var inserido = tipo === 'decimal' ? texto.replace(/[^\d.,]/g, '') : digitosDe(texto);
    var ini = el.selectionStart, fim = el.selectionEnd, atual = el.value || '';
    var bruto = (ini == null || fim == null) ? inserido
      : atual.slice(0, ini) + inserido + atual.slice(fim);
    el.value = mascararValor(tipo, bruto, el);
    limparInvalido(el);
    el.dispatchEvent(new Event('input', { bubbles: true }));
    try { el.setSelectionRange(el.value.length, el.value.length); } catch (e) { /* sem seleção */ }
  }
  document.addEventListener('paste', colarNumerico, true);
  document.addEventListener('drop', colarNumerico, true);
  document.addEventListener('input', function (ev) {
    var tipo = tipoCampoNumerico(ev.target);
    if (!tipo) return;
    var el = ev.target;
    var novo = mascararValor(tipo, el.value, el);
    if (novo !== el.value) {
      el.value = novo;
      try { el.setSelectionRange(el.value.length, el.value.length); } catch (e) { /* sem seleção */ }
    }
    limparInvalido(el);
  }, true);
  ligarMascarasNumericas(document);
  // Superfície mínima p/ teste automatizado da máscara/validação.
  window.__pmPdvNumerico = {
    formatarCentavos: formatarCentavos, mascaraMoedaTexto: mascaraMoedaTexto,
    mascaraInteiroTexto: mascaraInteiroTexto, mascaraDecimalTexto: mascaraDecimalTexto,
    moedaValida: moedaValida, inteiroValido: inteiroValido, decimalValido: decimalValido,
    parseCentavos: parseCentavos, parseDecimalBR: parseDecimalBR
  };
  function uuid() {
    if (window.crypto && typeof crypto.randomUUID === 'function') return crypto.randomUUID();
    // Fallback (navegador antigo / contexto sem crypto.randomUUID).
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
      var r = Math.random() * 16 | 0, v = c === 'x' ? r : (r & 0x3 | 0x8);
      return v.toString(16);
    });
  }
  function feedback(msg, tipo) {
    // Erro não deixa "Carregando…" para sempre (1.8.0m).
    if (msg && tipo === 'err') {
      document.querySelectorAll('*').forEach(function (el) {
        if (!el.children.length && /^Carregando/.test(el.textContent.trim())) el.textContent = msg;
      });
    }
    var box = $('pm-pdv-feedback');
    if (!box) return;
    box.className = 'pm-pdv-alert pm-pdv-alert-' + (tipo || 'ok');
    box.textContent = msg;
    box.hidden = !msg;
    // Sem scrollIntoView/foco: aviso nunca cobre nem rouba a operação.
  }

  // ---- Comunicação com o controller (que repassa ao Painel) ----
  // CSRF da base regenera a cada POST: POSTs em paralelo (chamada,
  // sync, ação de mensagem) disputavam o mesmo token e o segundo
  // caía em 403 HTML sem JSON. Por isso todo POST entra numa fila
  // serial e, se ainda assim vier 403 sem JSON, renova o token via
  // ajax_estado e repete UMA vez antes de mostrar erro.
  function tratarResposta(resp, url) {
    return resp.text().then(function (texto) {
      var json = null;
      try { json = JSON.parse(texto); } catch (e) { /* não-JSON */ }
      if (!json) {
        var rota = String(url || '').split('/').pop() || 'ajax';
        // Sessao perdida (caixa standalone/app): a base redireciona o
        // ajax p/ a tela de login e o fetch recebe HTTP 200 HTML —
        // era o "erro 200" sem causa. Nomear a causa exata.
        var urlFinal = String(resp.url || '');
        if (resp.status === 200 && (/\/login(\/|\?|$)/.test(urlFinal) ||
            /formLogin|name="email"/.test(texto))) {
          var eSessao = new Error('Sessão do caixa expirada/perdida: a base devolveu a tela de login (HTTP 200 sem JSON) em ' + rota + '. Saia e entre de novo no caixa; o banco local baixa logo após o login.');
          eSessao.code = 'SESSAO_EXPIRADA'; eSessao.status = resp.status;
          throw eSessao;
        }
        var e = new Error(resp.status === 403
          ? 'A base recusou a ação (HTTP 403 em ' + rota + '): token de segurança vencido, sessão expirada ou sem permissão (' + (root.dataset.pagina === 'admin' ? 'pmPdvAdmin' : 'pmPdvCaixa') + '). Recarregue a tela; se persistir, reimplante o PDV pelo Painel e confira a permissão do seu grupo.'
          : 'A base respondeu HTTP ' + resp.status + ' sem JSON em ' + rota + '. Recarregue a tela do caixa.');
        e.code = resp.status === 403 ? 'HTTP_403_SEM_JSON' : 'HTTP_SEM_JSON';
        e.status = resp.status;
        throw e;
      }
      if (json.csrf_hash) { csrfHash = json.csrf_hash; sincronizarCsrfFormularios(); } // CSRF regenera a cada POST
      if (!json.ok) { var e2 = new Error(json.error || json.message || 'Operação recusada pelo Painel.'); e2.code = json.code || ''; e2.status = json.status || resp.status; throw e2; }
      return json.data || {};
    });
  }
  // v1.6.4: formulário comum da tela (criar caixa/terminal, gerar
  // token e baixar instalador) carrega o token de quando a página
  // abriu; qualquer POST ajax no meio regenera o token e o envio
  // seguinte caía em 403. Mantém os campos ocultos sempre atuais.
  function sincronizarCsrfFormularios() {
    if (!csrfName || !csrfHash) return;
    root.querySelectorAll('form input[name="' + csrfName + '"]').forEach(function (i) { i.value = csrfHash; });
  }
  function urlRenovarToken() { return root.dataset.urlToken || root.dataset.urlEstado || ''; }
  function marcarErroRede(err) {
    if (err && !err.code) err.rede = true;
    throw err;
  }
  function getJson(url, timeoutMs) {
    var opcoes = { credentials: 'same-origin', cache: 'no-store',
      headers: { 'X-Requested-With': 'XMLHttpRequest' } };
    var timer = null;
    if (timeoutMs && window.AbortController) {
      var ctrl = new AbortController();
      opcoes.signal = ctrl.signal;
      timer = setTimeout(function () { ctrl.abort(); }, timeoutMs);
    }
    return fetch(url, opcoes)
      .then(function (resp) { return tratarResposta(resp, url); })
      .catch(function (err) {
        if (err && err.name === 'AbortError') {
          var e = new Error('Tempo esgotado (' + Math.round(timeoutMs / 1000) + 's) esperando ' +
            String(url || '').split('/').pop() + ': base/Painel demorou demais (base grande pagina produtos/clientes). Tente Baixar banco local de novo; se repetir, confira a hospedagem.');
          e.code = 'TIMEOUT_LOCAL'; throw e;
        }
        return marcarErroRede(err);
      })
      .finally(function () { if (timer) clearTimeout(timer); });
  }
  var filaPost = Promise.resolve();
  function postJsonUmaVez(url, payload) {
    var fd = new FormData();
    fd.append(csrfName, csrfHash);
    fd.append('payload', JSON.stringify(payload || {}));
    return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (resp) { return tratarResposta(resp, url); });
  }
  function postJson(url, payload) {
    var executar = function () {
      return postJsonUmaVez(url, payload).catch(function (err) {
        if (!err || err.code !== 'HTTP_403_SEM_JSON' || !urlRenovarToken()) throw err;
        // Token vencido/disputado: renova e repete uma única vez.
        return getJson(urlRenovarToken()).then(function () {
          return postJsonUmaVez(url, payload);
        });
      }).catch(marcarErroRede);
    };
    var resultado = filaPost.then(executar, executar);
    filaPost = resultado.then(function () {}, function () {});
    return resultado;
  }

  // ---- Normalização defensiva das formas/config do backend ----
  function normalizarFormas(bruto, config) {
    var lista = [];
    var ativas = (config && (config.formas_pagamento_ativas || config.formas_ativas)) || null;
    if (Array.isArray(bruto) && bruto.length) {
      bruto.forEach(function (f) {
        if (typeof f === 'string') lista.push({ forma: f, rotulo: ROTULOS[f] || f });
        else if (f && (f.forma || f.chave || f.id)) {
          var chave = String(f.forma || f.chave || f.id);
          if (f.ativa === false || f.ativo === false) return;
          lista.push({ forma: chave, rotulo: f.rotulo || f.nome || ROTULOS[chave] || chave,
            provedor: f.provedor || 'manual', tipo: f.tipo || 'manual',
            requer_cliente: !!f.requer_cliente });
        }
      });
    }
    if (!lista.length) lista = FORMAS_PADRAO.slice();
    if (Array.isArray(ativas) && ativas.length) {
      lista = lista.filter(function (f) { return ativas.indexOf(f.forma) >= 0; });
      if (!lista.length) lista = FORMAS_PADRAO.slice();
    }
    // Essenciais: vale-troca sempre; TEF só com tef_ativo (manual,
    // NSU/autorização — sem acionar pinpad).
    if (!lista.some(function (f) { return f.forma === 'vale_troca'; })) {
      lista.push({ forma: 'vale_troca', rotulo: 'Vale-troca', tipo: 'manual' });
    }
    var tefAtivo = config && (config.tef_ativo === true || config.tef_ativo === 1 || config.tef_ativo === '1');
    if (tefAtivo) {
      ['tef_credito', 'tef_debito'].forEach(function (chave) {
        if (!lista.some(function (f) { return f.forma === chave; })) {
          lista.push({ forma: chave, rotulo: chave === 'tef_credito' ? 'TEF crédito' : 'TEF débito', tipo: 'manual' });
        }
      });
    }
    lista.forEach(function (f) { ROTULOS[f.forma] = f.rotulo; });
    return lista;
  }
  function configDe(estado) { var c = (estado && estado.config) || {}; window.__pmPdvConfig = c; var el = document.getElementById('pm-pdv-atalho-minimizar'); if (el && c.minimizar_atalho) { el.innerHTML = c.minimizar_atalho === 'nenhuma' ? '' : '<kbd>' + c.minimizar_atalho.replace(/\+/g, '</kbd>+<kbd>') + '</kbd> minimizar o caixa'; } return c; }
  function permissao(config, chave) {
    // Aceita permissoes:{desconto:'admin'} ou permissao_desconto:'admin'.
    var p = (config.permissoes && config.permissoes[chave]) || config['permissao_' + chave] || 'todos';
    return p !== 'admin' || !!usuario.usuario_admin;
  }


  // ---- Fundo amigável / protetor / TV corporativa (v1.0.9) ----
  // Config vem mesclada pelo controller: pdv/estado + valores da
  // central (rota config/ping). Padrões aqui espelham o configSchema
  // do manifesto, para funcionar mesmo sem backend conhecer as chaves.
  var PADRAO_APARENCIA = {
    fundo_tipo: 'padrao', fundo_cor: '#1b5e3f', fundo_cor2: '', fundo_imagem_url: '',
    tv_corporativa_ativa: false,
    protetor_ativo: true, protetor_minutos: 5, protetor_tipo: 'tv',
    protetor_midia_url: '', protetor_relogio: true, protetor_nome_empresa: '',
    protetor_nao_com_venda: true
  };
  var CHAVES_APARENCIA = Object.keys(PADRAO_APARENCIA);
  function boolDe(v, padrao) {
    if (v == null || v === '') return padrao;
    if (typeof v === 'string') return ['1', 'true', 'sim', 'on'].indexOf(v.toLowerCase()) >= 0;
    return !!v;
  }
  function configAparencia(cfg) {
    cfg = cfg || {};
    var out = {};
    CHAVES_APARENCIA.forEach(function (k) {
      var v = cfg[k];
      if (typeof PADRAO_APARENCIA[k] === 'boolean') out[k] = boolDe(v, PADRAO_APARENCIA[k]);
      else if (k === 'protetor_minutos') {
        var n = parseInt(v, 10);
        out[k] = isNaN(n) ? PADRAO_APARENCIA[k] : Math.min(240, Math.max(1, n));
      } else out[k] = (v == null || v === '') && k !== 'fundo_cor2' && k !== 'fundo_imagem_url' &&
        k !== 'protetor_midia_url' && k !== 'protetor_nome_empresa'
        ? PADRAO_APARENCIA[k] : String(v == null ? '' : v);
    });
    if (['padrao', 'cor', 'gradiente', 'imagem'].indexOf(out.fundo_tipo) < 0) out.fundo_tipo = 'padrao';
    if (['tv', 'imagem', 'video'].indexOf(out.protetor_tipo) < 0) out.protetor_tipo = 'tv';
    // Backend pode devolver protetor_nome_empresa booleano (padrão
    // antigo): true/false não é nome — vazio usa o nome da base.
    if (typeof cfg.protetor_nome_empresa === 'boolean') out.protetor_nome_empresa = '';
    return out;
  }
  function corValida(v) {
    v = String(v || '').trim();
    return /^#[0-9a-fA-F]{3}([0-9a-fA-F]{3})?$/.test(v) ? v : '';
  }
  function escurecer(hex, fator) {
    hex = corValida(hex) || '#1b5e3f';
    if (hex.length === 4) hex = '#' + hex[1] + hex[1] + hex[2] + hex[2] + hex[3] + hex[3];
    var n = parseInt(hex.slice(1), 16);
    var r = Math.round(((n >> 16) & 255) * fator), g = Math.round(((n >> 8) & 255) * fator),
        b = Math.round((n & 255) * fator);
    return 'rgb(' + r + ',' + g + ',' + b + ')';
  }
  // Só https ou caminho da própria base (relativo/absoluto): nada de
  // javascript:/data: em fundo/mídia. CSP da base: img-src aceita
  // https; media-src (vídeo) é só 'self' — vídeo externo é bloqueado
  // pelo navegador e cai no fallback relógio/nome.
  function urlMidiaSegura(v) {
    v = String(v || '').trim();
    if (!v || /[\s"'<>\\]/.test(v)) return '';
    if (/^https:\/\//i.test(v)) return v;
    if (/^\/\//.test(v)) return 'https:' + v;
    if (/^\/(?!\/)/.test(v)) return v;
    if (/^[\w.\-~%]+(\/[\w.\-~%]*)*(\?[^\s]*)?$/.test(v)) {
      /* Relativa à raiz da base (uploads/pm-tv/... da biblioteca da
       * TV): resolver contra a raiz, não contra /pdv/caixa — era o
       * fundo/protetor quebrado com imagem importada. */
      var caminho = window.location.pathname || '/';
      var raiz = caminho.replace(/\/index\.php\/.*$/, '/')
        .replace(/\/(pdv|pdv_caixa)(\/.*)?$/, '/');
      if (raiz === caminho) raiz = caminho.replace(/\/[^/]*$/, '/');
      return raiz + v;
    }
    return '';
  }
  /**
   * Aplica o fundo num elemento (camada do caixa ou prévia do admin).
   * fundoTv (contrato tv/terminal: {tipo,cor,cor2,imagem_url}), quando
   * presente, tem precedência sobre a configuração local do PDV.
   * Estilo via CSSOM (a CSP sem 'unsafe-inline' não bloqueia CSSOM).
   */
  function aplicarFundo(el, cfg, fundoTv, ehCaixa) {
    if (!el) return;
    var c = configAparencia(cfg);
    if (fundoTv && typeof fundoTv === 'object' && fundoTv.tipo) {
      c = configAparencia(Object.assign({}, c, {
        fundo_tipo: fundoTv.tipo, fundo_cor: fundoTv.cor || c.fundo_cor,
        fundo_cor2: fundoTv.cor2 || '', fundo_imagem_url: fundoTv.imagem_url || ''
      }));
    }
    var cor = corValida(c.fundo_cor) || '#1b5e3f';
    var cor2 = corValida(c.fundo_cor2);
    var imagem = c.fundo_tipo === 'imagem' ? urlMidiaSegura(c.fundo_imagem_url) : '';
    el.style.backgroundColor = '';
    el.style.backgroundImage = '';
    el.style.backgroundSize = '';
    el.style.backgroundPosition = '';
    el.style.backgroundRepeat = '';
    if (imagem) {
      el.style.backgroundImage = 'url(' + JSON.stringify(imagem) + ')';
      el.style.backgroundSize = 'cover';
      el.style.backgroundPosition = 'center';
      el.style.backgroundRepeat = 'no-repeat';
      el.style.backgroundColor = escurecer(cor, 0.55);
    } else if (c.fundo_tipo === 'cor') {
      el.style.backgroundColor = cor;
    } else if (c.fundo_tipo === 'gradiente') {
      el.style.backgroundImage = 'linear-gradient(140deg,' + cor + ' 0%,' +
        (cor2 || escurecer(cor, 0.45)) + ' 100%)';
    }
    // 'padrao' (ou imagem inválida): sem estilo inline, vale o
    // gradiente suave no tema definido no CSS.
    if (ehCaixa) root.classList.toggle('pm-pdv-fundo-imagem', !!imagem);
  }


  // ---- Layout do comprovante (v1.6.6): UM renderizador p/ prévia
  // ao vivo da Retaguarda e impressão real do caixa/reimpressão.
  // Chaves comprovante_* vêm da central (configSchema) sincronizadas
  // p/ app_pdv_config; padrões = cupom anterior. Texto livre sempre
  // escapado (esc) — HTML digitado nunca entra no cupom.
  var CHAVES_LAYOUT_TEXTO = ['comprovante_empresa_nome', 'comprovante_empresa_documento',
    'comprovante_empresa_endereco', 'comprovante_empresa_telefone',
    'comprovante_empresa_logo_url', 'comprovante_titulo', 'comprovante_chave_pix',
    'comprovante_cabecalho', 'comprovante_rodape'];
  var CHAVES_LAYOUT_BOOL = ['comprovante_mostrar_cliente', 'comprovante_mostrar_operador',
    'comprovante_mostrar_caixa', 'comprovante_mostrar_data', 'comprovante_mostrar_numero',
    'comprovante_mostrar_codigo_item', 'comprovante_mostrar_descontos',
    'comprovante_mostrar_pagamentos', 'comprovante_mostrar_troco',
    'comprovante_mostrar_qr', 'comprovante_mostrar_chave_pix'];
  var CHAVES_LAYOUT = CHAVES_LAYOUT_TEXTO.concat(CHAVES_LAYOUT_BOOL,
    ['comprovante_largura_mm', 'comprovante_fonte', 'comprovante_vias']);
  function layoutComprovante(cfg) {
    cfg = cfg || {};
    var out = {};
    CHAVES_LAYOUT_TEXTO.forEach(function (k) { out[k] = String(cfg[k] == null ? '' : cfg[k]); });
    CHAVES_LAYOUT_BOOL.forEach(function (k) {
      var padrao = k !== 'comprovante_mostrar_qr' && k !== 'comprovante_mostrar_chave_pix';
      out[k] = boolDe(cfg[k], padrao);
    });
    out.comprovante_largura_mm = Number(cfg.comprovante_largura_mm) === 58 ? 58 : 80;
    out.comprovante_fonte = ['compacto', 'normal', 'grande'].indexOf(cfg.comprovante_fonte) >= 0
      ? cfg.comprovante_fonte : 'normal';
    out.comprovante_vias = Number(cfg.comprovante_vias) === 2 ? 2 : 1;
    if (out.comprovante_empresa_logo_url &&
        !/^(https?:\/\/|\/[^/])/i.test(out.comprovante_empresa_logo_url.trim())) {
      out.comprovante_empresa_logo_url = '';
    }
    return out;
  }
  // Conteúdo do QR (docs/COMPROVANTE.md): OS no formato oficial
  // PMOS1 (docs/QR-OS.md); venda PMVENDA1. Sem dado, sem QR.
  function qrTextoComprovante(venda) {
    var host = (window.location && window.location.host) || '';
    if (venda.origem_tipo === 'os' && venda.origem_id) {
      return 'PMOS1:os=' + venda.origem_id + (host ? ';base=' + host : '');
    }
    if (venda.venda_base_id) {
      return 'PMVENDA1:venda=' + venda.venda_base_id + (host ? ';base=' + host : '');
    }
    return '';
  }
  function htmlComprovante(venda, layout, qrUrl) {
    var L = layoutComprovante(layout);
    function centro(txt, forte) {
      return '<div class="pm-pdv-cupom-centro">' + (forte ? '<strong>' : '') + esc(txt) +
        (forte ? '</strong>' : '') + '</div>';
    }
    function linhasLivres(txt, forte) {
      return String(txt || '').split('\n').map(function (l) { return l.trim(); })
        .filter(Boolean).map(function (l) { return centro(l, forte); }).join('');
    }
    var cab = '';
    if (L.comprovante_empresa_logo_url.trim()) {
      cab += '<div class="pm-pdv-cupom-centro"><img class="pm-pdv-cupom-logo" src="' +
        esc(L.comprovante_empresa_logo_url.trim()) + '" alt="" /></div>';
    }
    if (L.comprovante_empresa_nome.trim()) cab += centro(L.comprovante_empresa_nome.trim(), true);
    if (L.comprovante_empresa_documento.trim()) cab += centro(L.comprovante_empresa_documento.trim());
    if (L.comprovante_empresa_endereco.trim()) cab += linhasLivres(L.comprovante_empresa_endereco);
    if (L.comprovante_empresa_telefone.trim()) cab += centro(L.comprovante_empresa_telefone.trim());
    cab += linhasLivres(L.comprovante_cabecalho, !L.comprovante_empresa_nome.trim());
    if (!cab) cab = centro('PDV / Frente de Caixa', true);
    var itensHtml = (venda.itens || []).map(function (i) {
      var qtd = i.quantidade != null ? i.quantidade : 1;
      var preco = i.preco_unitario_centavos != null ? i.preco_unitario_centavos : i.preco_centavos || 0;
      var desc = L.comprovante_mostrar_descontos ? (i.desconto_centavos || 0) : 0;
      var sub = Math.max(0, Math.round(qtd * preco) - (i.desconto_centavos || 0));
      var cod = L.comprovante_mostrar_codigo_item && i.codigo ? '[' + i.codigo + '] ' : '';
      return '<div>' + esc(cod + (i.descricao || '')) + '</div>' +
        '<div class="pm-pdv-cupom-linha"><span>' + esc(qtd) + ' × ' + brl(preco) +
        (desc ? ' − desc. ' + brl(desc) : '') + '</span><span>' + brl(sub) + '</span></div>';
    }).join('');
    var pagHtml = '';
    if (L.comprovante_mostrar_pagamentos) {
      pagHtml = (venda.pagamentos || []).map(function (pg) {
        var extra = pg.forma === 'dinheiro' && pg.recebido_centavos
          ? '<div class="pm-pdv-cupom-linha"><span>Recebido</span><span>' + brl(pg.recebido_centavos) + '</span></div>' : '';
        return '<div class="pm-pdv-cupom-linha"><span>' + esc(ROTULOS[pg.forma] || pg.forma) +
          '</span><span>' + brl(pg.valor_centavos) + '</span></div>' + extra;
      }).join('');
    }
    var qrTxt = L.comprovante_mostrar_qr ? qrTextoComprovante(venda) : '';
    var umaVia = cab + '<hr />' +
      centro(L.comprovante_titulo.trim() || 'COMPROVANTE DE VENDA') +
      (venda.offline ? '<div class="pm-pdv-cupom-centro"><strong>OFFLINE — aguardando sincronização</strong></div>' +
        (venda.uuid ? centro('cód. ' + venda.uuid) : '') : '') +
      (L.comprovante_mostrar_data
        ? '<div>Data: ' + esc(venda.data || new Date().toLocaleString('pt-BR')) + '</div>' : '') +
      (L.comprovante_mostrar_numero && venda.venda_base_id
        ? '<div>Venda nº ' + esc(venda.venda_base_id) + '</div>' : '') +
      (L.comprovante_mostrar_numero && venda.origem_tipo === 'os' && venda.origem_id
        ? '<div>OS nº ' + esc(venda.origem_id) + '</div>' : '') +
      (L.comprovante_mostrar_numero && venda.origem_tipo === 'pedido' && venda.origem_id
        ? '<div>Pedido nº ' + esc(venda.origem_id) + '</div>' : '') +
      (L.comprovante_mostrar_cliente && venda.cliente_nome
        ? '<div>Cliente: ' + esc(venda.cliente_nome) +
          (venda.cliente_documento ? ' (' + esc(venda.cliente_documento) + ')' : '') + '</div>' : '') +
      (L.comprovante_mostrar_operador && venda.operador
        ? '<div>Operador: ' + esc(venda.operador) + '</div>' : '') +
      (L.comprovante_mostrar_caixa && (venda.caixa_nome || venda.terminal_nome)
        ? '<div>Caixa: ' + esc(venda.caixa_nome || '—') +
          (venda.terminal_nome ? ' · Terminal: ' + esc(venda.terminal_nome) : '') + '</div>' : '') +
      '<hr />' + itensHtml + '<hr />' +
      (L.comprovante_mostrar_descontos && venda.desconto_total_centavos
        ? '<div class="pm-pdv-cupom-linha"><span>Desconto</span><span>− ' +
          brl(venda.desconto_total_centavos) + '</span></div>' : '') +
      '<div class="pm-pdv-cupom-linha"><strong>TOTAL</strong><strong>' +
        brl(venda.total_centavos || 0) + '</strong></div>' +
      pagHtml +
      (L.comprovante_mostrar_troco && venda.troco_centavos
        ? '<div class="pm-pdv-cupom-linha"><span>Troco</span><span>' + brl(venda.troco_centavos) + '</span></div>' : '') +
      (qrTxt
        ? '<hr />' + (function () {
            // Informações ao lado do QR (v1.6.10, pedido do Edgar):
            // o que o QR contém/abre — venda/OS, número, data, valor,
            // empresa e instrução curta. 80 mm lado a lado; 58 mm
            // empilha (CSS .pm-pdv-cupom-58) sem cortar. Respeita os
            // campos exibidos (número/data) do layout.
            var info = '<strong>Consulte esta ' +
              (venda.origem_tipo === 'os' && venda.origem_id ? 'OS' : 'venda') + '</strong>';
            var numeros = [];
            if (L.comprovante_mostrar_numero && venda.venda_base_id) numeros.push('Venda nº ' + venda.venda_base_id);
            if (L.comprovante_mostrar_numero && venda.origem_tipo === 'os' && venda.origem_id) numeros.push('OS nº ' + venda.origem_id);
            if (L.comprovante_mostrar_numero && venda.origem_tipo === 'pedido' && venda.origem_id) numeros.push('Pedido nº ' + venda.origem_id);
            if (numeros.length) info += '<div>' + esc(numeros.join(' · ')) + '</div>';
            if (L.comprovante_mostrar_data) info += '<div>Data: ' + esc(venda.data || new Date().toLocaleString('pt-BR')) + '</div>';
            info += '<div>Valor: ' + esc(brl(venda.total_centavos || 0)) + '</div>';
            if (L.comprovante_empresa_nome.trim()) info += '<div>' + esc(L.comprovante_empresa_nome.trim()) + '</div>';
            info += '<div>Aponte a câmera para consultar esta ' +
              (venda.origem_tipo === 'os' && venda.origem_id ? 'OS' : 'venda') + '.</div>';
            info += '<div class="pm-pdv-cupom-qr-codigo">' + esc(qrTxt) + '</div>';
            return '<div class="pm-pdv-cupom-qr-bloco">' +
              '<div class="pm-pdv-cupom-qr-img">' + (qrUrl
                ? '<img class="pm-pdv-cupom-qr" src="' + esc(qrUrl) + '" alt="QR da venda/OS" />'
                : '<span class="pm-pdv-cupom-qr-sem">QR</span>') + '</div>' +
              '<div class="pm-pdv-cupom-qr-info">' + info + '</div></div>';
          })()
        : '') +
      (L.comprovante_mostrar_chave_pix && L.comprovante_chave_pix.trim()
        ? '<hr />' + centro('Chave Pix: ' + L.comprovante_chave_pix.trim()) : '') +
      '<hr />' + (linhasLivres(L.comprovante_rodape) || centro('Obrigado pela preferência!'));
    if (L.comprovante_vias === 2) {
      return umaVia + '<div class="pm-pdv-cupom-corte">- - - corte aqui - - -</div>' +
        centro('2ª via — cópia', true) + umaVia;
    }
    return umaVia;
  }
  function classeComprovante(layout) {
    var L = layoutComprovante(layout);
    return (L.comprovante_largura_mm === 58 ? 'pm-pdv-cupom-58 ' : '') +
      'pm-pdv-cupom-fonte-' + L.comprovante_fonte;
  }
// ---- Redução Z (v1.6.16): mesmo layout da bobina do comprovante
  // (empresa/largura 58-80/fonte da configuração), snapshot do Painel.
  // Usada no modal pós-fechamento do caixa e na reimpressão da
  // Retaguarda — UM renderizador, nunca diverge do papel.
  function dataHoraBr(v) {
    var m = String(v || '').match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?/);
    return m ? m[3] + '/' + m[2] + '/' + m[1] + ' ' + m[4] + ':' + m[5] + (m[6] ? ':' + m[6] : '')
      : String(v || '—');
  }
  function htmlReducaoZ(z, layout) {
    z = z || {};
    var L = layoutComprovante(layout);
    function centro(txt, forte) {
      return '<div class="pm-pdv-cupom-centro">' + (forte ? '<strong>' : '') + esc(txt) +
        (forte ? '</strong>' : '') + '</div>';
    }
    function linha(rotulo, valor, forte) {
      return '<div class="pm-pdv-cupom-linha"><span>' + (forte ? '<strong>' : '') + esc(rotulo) +
        (forte ? '</strong>' : '') + '</span><span>' + (forte ? '<strong>' : '') + esc(valor) +
        (forte ? '</strong>' : '') + '</span></div>';
    }
    var cab = '';
    if (L.comprovante_empresa_logo_url.trim()) {
      cab += '<div class="pm-pdv-cupom-centro"><img class="pm-pdv-cupom-logo" src="' +
        esc(L.comprovante_empresa_logo_url.trim()) + '" alt="" /></div>';
    }
    if (L.comprovante_empresa_nome.trim()) cab += centro(L.comprovante_empresa_nome.trim(), true);
    if (L.comprovante_empresa_documento.trim()) cab += centro(L.comprovante_empresa_documento.trim());
    if (!cab) cab = centro('PDV / Frente de Caixa', true);
    var tipoFech = z.fechamento_tipo === 'retaguarda_offline'
      ? 'Fechamento pela Retaguarda (offline)' : 'Fechamento pelo operador';
    var formasHtml = (z.formas || []).map(function (f) {
      var html = linha((f.label || ROTULOS[f.forma] || f.forma) +
        ' (' + (f.quantidade || 0) + ')', brl(f.vendas_centavos || 0));
      html += linha('  esperado', brl(f.esperado_centavos || 0));
      html += linha('  contado', f.contado_centavos == null ? 'sem contagem' : brl(f.contado_centavos));
      if (f.diferenca_centavos != null) {
        html += linha('  diferença', brl(f.diferenca_centavos) +
          (f.diferenca_centavos === 0 ? ' (confere)' : f.diferenca_centavos > 0 ? ' (sobra)' : ' (falta)'));
      }
      return html;
    }).join('');
    var umaVia = cab + '<hr />' +
      centro('REDUÇÃO Z Nº ' + (z.numero != null ? z.numero : '—'), true) +
      centro(tipoFech) +
      '<div>Caixa: ' + esc(z.caixa_nome || '—') +
        (z.terminal_nome ? ' · Terminal: ' + esc(z.terminal_nome) : '') + '</div>' +
      '<div>Operador: ' + esc(z.operador_nome || ('#' + (z.operador_id || '—'))) + '</div>' +
      (z.fechado_por_nome && z.fechado_por !== z.operador_id
        ? '<div>Fechado por: ' + esc(z.fechado_por_nome) + '</div>' : '') +
      '<div>Turno #' + esc(z.turno_id || '—') + '</div>' +
      '<div>Abertura: ' + esc(dataHoraBr(z.aberto_em)) + '</div>' +
      '<div>Fechamento: ' + esc(dataHoraBr(z.fechado_em)) + '</div>' +
      (z.fechamento_motivo ? '<div>Motivo: ' + esc(z.fechamento_motivo) + '</div>' : '') +
      '<hr />' + centro('VENDAS POR FORMA DE PAGAMENTO', true) + formasHtml +
      '<hr />' +
      linha('Vendas (' + ((z.vendas || {}).quantidade || 0) + ')',
        brl((z.vendas || {}).total_centavos || 0), true) +
      ((z.vendas || {}).desconto_centavos
        ? linha('Descontos', brl(z.vendas.desconto_centavos)) : '') +
      linha('Cancelamentos (' + ((z.cancelamentos || {}).quantidade || 0) + ')',
        brl((z.cancelamentos || {}).total_centavos || 0)) +
      linha('Fundo de troco', brl(z.fundo_troco_centavos || 0)) +
      linha('Suprimentos (' + ((z.suprimentos || {}).quantidade || 0) + ')',
        brl((z.suprimentos || {}).total_centavos || 0)) +
      linha('Sangrias (' + ((z.sangrias || {}).quantidade || 0) + ')',
        brl((z.sangrias || {}).total_centavos || 0)) +
      '<hr />' +
      linha('ESPERADO', brl(z.esperado_total_centavos || 0), true) +
      linha('CONTADO', z.contado_total_centavos == null ? 'sem contagem'
        : brl(z.contado_total_centavos), true) +
      linha('DIFERENÇA', z.diferenca_total_centavos == null ? '—'
        : brl(z.diferenca_total_centavos) +
          (z.diferenca_total_centavos === 0 ? ' (confere)'
            : z.diferenca_total_centavos > 0 ? ' (sobra)' : ' (falta)'), true) +
      ((z.ajustes_pos_fechamento || {}).quantidade
        ? linha('Ajustes pós-fechamento (' + z.ajustes_pos_fechamento.quantidade + ')',
            brl(z.ajustes_pos_fechamento.total_centavos || 0)) : '') +
      '<hr />' + centro('Conferência: ' +
        ({ pendente: 'pendente', conferido: 'conferido', divergente: 'divergente' }[z.conferencia_estado] || 'pendente')) +
      centro('Documento interno do caixa — não é documento fiscal.');
    if (L.comprovante_vias === 2) {
      return umaVia + '<div class="pm-pdv-cupom-corte">- - - corte aqui - - -</div>' +
        centro('2ª via — cópia', true) + umaVia;
    }
    return umaVia;
  }
  // Imprime HTML na bobina (#pm-pdv-comprovante, CSS @media print).
  function imprimirBobina(html, layout) {
    var el = $('pm-pdv-comprovante');
    if (!el) return false;
    el.className = classeComprovante(layout);
    el.innerHTML = html;
    var fs = document.fullscreenElement || document.webkitFullscreenElement;
    if (fs && !fs.contains(el) && document.exitFullscreen) {
      var p = document.exitFullscreen();
      if (p && p.then) { p.then(function () { window.print(); }).catch(function () { window.print(); }); return true; }
    }
    window.print();
    return true;
  }
  // QR PNG da base (mpdf/qrcode, mesmo padrão da TV): POST serializado
  // na fila (CSRF regenera). Falha/sem lib -> null (imprime sem QR,
  // com o código em texto). Nunca trava a impressão.
  function buscarQrComprovante(texto) {
    var url = root.dataset.urlQrComprovante;
    if (!url || !texto) return Promise.resolve(null);
    var executar = function () {
      var fd = new FormData();
      fd.append(csrfName, csrfHash);
      fd.append('payload', JSON.stringify({ texto: texto }));
      return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(function (resp) {
        var novo = resp.headers.get('X-CSRF-Hash');
        if (novo) { csrfHash = novo; sincronizarCsrfFormularios(); }
        if (!resp.ok || (resp.headers.get('Content-Type') || '').indexOf('image') === -1) return null;
        return resp.blob().then(function (b) { return URL.createObjectURL(b); });
      }).catch(function () { return null; });
    };
    var resultado = filaPost.then(executar, executar);
    filaPost = resultado.then(function () {}, function () {});
    return resultado;
  }

  // Venda de exemplo da prévia do comprovante (editor na central).
  function vendaExemploComprovante() {
    return {
      itens: [
        { codigo: '7891001', descricao: 'Película de vidro temperado', quantidade: 1, preco_unitario_centavos: 4990, desconto_centavos: 0 },
        { codigo: 'CAP-220', descricao: 'Capa anti-impacto transparente', quantidade: 2, preco_unitario_centavos: 3990, desconto_centavos: 500 },
        { codigo: 'SERV-01', descricao: 'Troca de tela (serviço)', quantidade: 1, preco_unitario_centavos: 34900, desconto_centavos: 0 }
      ],
      pagamentos: [
        { forma: 'pix', valor_centavos: 20000 },
        { forma: 'dinheiro', valor_centavos: 26370, recebido_centavos: 30000 }
      ],
      total_centavos: 46370, troco_centavos: 3630, desconto_total_centavos: 1000,
      venda_base_id: 1234, origem_tipo: 'os', origem_id: 567,
      cliente_nome: 'Maria Silva', cliente_documento: '123.456.789-00',
      operador: 'Edgar', caixa_nome: 'Caixa 1', terminal_nome: 'Terminal balcão',
      data: new Date().toLocaleString('pt-BR')
    };
  }

  // ==================================================================
  // PRÉVIA NA CENTRAL DE CONFIGURAÇÕES (v1.6.10)
  // Editor de layout do comprovante e prévia do fundo moram em
  // Extras → Configurações do Painel → PDV (centralPreview do
  // manifesto). Este asset é carregado lá e lê os campos cfg[...]
  // da seção, desenhando com o MESMO renderizador da impressão
  // real (htmlComprovante/aplicarFundo) — prévia nunca diverge.
  // ==================================================================
  if (root.dataset.pagina === 'central-previa') {
    function campoCentral(chave) {
      return document.querySelector('[name="cfg[' + chave + ']"]');
    }
    function valorCentral(chave) {
      var els = document.querySelectorAll('[name="cfg[' + chave + ']"]');
      var el = null;
      els.forEach(function (e) { if (e.type === 'checkbox') el = e; else if (!el) el = e; });
      if (!el) return undefined;
      return el.type === 'checkbox' ? el.checked : el.value;
    }
    var qrPreviaCache = {};
    function atualizarPreviaCentral() {
      var alvo = $('pm-pdv-comprovante-previa');
      if (alvo) {
        var cfg = {};
        CHAVES_LAYOUT.forEach(function (k) {
          var v = valorCentral(k);
          if (v !== undefined) cfg[k] = v;
        });
        var layout = layoutComprovante(cfg);
        var venda = vendaExemploComprovante();
        var qrTxt = layout.comprovante_mostrar_qr ? qrTextoComprovante(venda) : '';
        alvo.className = 'pm-pdv-bobina ' + classeComprovante(layout);
        alvo.setAttribute('aria-label', 'Prévia do comprovante');
        alvo.innerHTML = htmlComprovante(venda, layout, qrTxt ? qrPreviaCache[qrTxt] : null);
        if (qrTxt && !qrPreviaCache[qrTxt]) {
          buscarQrComprovante(qrTxt).then(function (url) {
            if (url) { qrPreviaCache[qrTxt] = url; atualizarPreviaCentral(); }
          });
        }
      }
      var fundo = $('pm-pdv-fundo-previa');
      if (fundo) {
        var cfgFundo = {};
        CHAVES_APARENCIA.forEach(function (k) {
          var v = valorCentral(k);
          if (v !== undefined) cfgFundo[k] = v;
        });
        fundo.className = 'pm-pdv-fundo-previa';
        if (!fundo.firstChild) {
          fundo.innerHTML = '<div class="pm-pdv-fundo-previa-card">Prévia do fundo · card do caixa legível</div>';
        }
        aplicarFundo(fundo, configAparencia(cfgFundo), null, false);
      }
    }
    document.addEventListener('input', atualizarPreviaCentral);
    document.addEventListener('change', atualizarPreviaCentral);
    atualizarPreviaCentral();
    return;
  }

  // ==================================================================
  // ADMINISTRAÇÃO (Retaguarda: só uso diário — v1.6.10)
  // ==================================================================
  if (root.dataset.pagina === 'admin') {
    // v1.6.4: antes de enviar formulário comum (caixa/terminal/
    // instalador), renova o token CSRF (outra aba ou POST ajax pode
    // ter regenerado) — era o 403 ao criar/baixar o instalador.
    root.querySelectorAll('form[method="post"], form[method="POST"]').forEach(function (f) {
      f.addEventListener('submit', function (ev) {
        if (f.dataset.pmTokenRenovado === '1' || !urlRenovarToken()) { sincronizarCsrfFormularios(); return; }
        ev.preventDefault();
        var btn = f.querySelector('button[type="submit"], input[type="submit"]');
        if (btn) btn.disabled = true;
        getJson(urlRenovarToken()).catch(function () { return null; }).then(function () {
          sincronizarCsrfFormularios();
          f.dataset.pmTokenRenovado = '1';
          if (btn) btn.disabled = false;
          f.submit();
        });
      });
    });
    // v1.6.4: abas da Retaguarda — uma seção por vez (anti-rolagem).
    (function abasAdmin() {
      var nav = root.querySelector('.pm-pdv-admin-nav');
      if (!nav) return;
      var links = Array.prototype.slice.call(nav.querySelectorAll('a[href^="#"]'));
      var secoes = links.map(function (a) { return document.getElementById(a.getAttribute('href').slice(1)); })
        .filter(Boolean);
      if (secoes.length < 2) return;
      function mostrar(id) {
        secoes.forEach(function (s) {
          var ativa = s.id === id;
          s.classList.toggle('pm-pdv-aba-oculta', !ativa);
          if (ativa && s.tagName === 'DETAILS') s.open = true;
        });
        links.forEach(function (a) {
          var ativa = a.getAttribute('href') === '#' + id;
          a.classList.toggle('pm-pdv-aba-ativa', ativa);
          if (ativa) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current');
        });
      }
      links.forEach(function (a) {
        a.addEventListener('click', function (ev) {
          ev.preventDefault();
          var id = a.getAttribute('href').slice(1);
          mostrar(id);
          try { history.replaceState(null, '', '#' + id); } catch (e) {}
        });
      });
      var inicial = (location.hash || '').slice(1);
      mostrar(secoes.some(function (s) { return s.id === inicial; }) ? inicial : secoes[0].id);
      // Links internos p/ seção (ex.: "topo da Retaguarda") trocam a aba.
      root.querySelectorAll('a[href^="#pm-pdv-admin-"]').forEach(function (a) {
        if (links.indexOf(a) >= 0) return;
        a.addEventListener('click', function (ev) {
          var id = a.getAttribute('href').slice(1);
          if (secoes.some(function (s) { return s.id === id; })) { ev.preventDefault(); mostrar(id); }
        });
      });
    })();
    // ---- Resumo do período (formas/operadores/turnos genéricos) ----
    var resumo = dados.resumo || {};
    function centavosDe(obj, chaves) {
      for (var i = 0; i < chaves.length; i++) {
        if (obj && obj[chaves[i]] != null) {
          return /centavos/.test(chaves[i]) ? Number(obj[chaves[i]]) || 0 : Math.round((Number(obj[chaves[i]]) || 0) * 100);
        }
      }
      return 0;
    }
    function tabelaSimples(el, linhas, colunas) {
      if (!el) return;
      if (!Array.isArray(linhas) || !linhas.length) return; // mantém "Sem dados"
      var html = '<div class="pm-pdv-table-wrap"><table class="pm-pdv-table"><thead><tr>';
      colunas.forEach(function (c) { html += '<th' + (c.num ? ' class="pm-pdv-num"' : '') + '>' + esc(c.rotulo) + '</th>'; });
      html += '</tr></thead><tbody>';
      linhas.forEach(function (linha) {
        html += '<tr>';
        colunas.forEach(function (c) { html += '<td' + (c.num ? ' class="pm-pdv-num"' : '') + '>' + c.valor(linha) + '</td>'; });
        html += '</tr>';
      });
      el.innerHTML = html + '</tbody></table></div>';
    }
    var totalCentavos = centavosDe(resumo, ['total_centavos', 'total_vendas_centavos', 'total']);
    var qtdVendas = resumo.quantidade_vendas != null ? resumo.quantidade_vendas : (resumo.vendas_quantidade != null ? resumo.vendas_quantidade : null);
    var ticket = centavosDe(resumo, ['ticket_medio_centavos', 'ticket_medio']);
    if (!ticket && totalCentavos && qtdVendas) ticket = Math.round(totalCentavos / qtdVendas);
    var kpis = [
      ['Total vendido', brl(totalCentavos)],
      ['Vendas', qtdVendas == null ? '—' : String(qtdVendas)],
      ['Ticket médio', brl(ticket)],
      ['Cancelamentos', String((resumo.cancelamentos && (resumo.cancelamentos.quantidade != null ? resumo.cancelamentos.quantidade : (Array.isArray(resumo.cancelamentos) ? resumo.cancelamentos.length : 0))) || 0)]
    ];
    var kpisEl = $('pm-pdv-kpis');
    if (kpisEl) {
      kpisEl.innerHTML = kpis.map(function (k) {
        return '<div class="pm-pdv-kpi"><div class="pm-pdv-kpi-rotulo">' + esc(k[0]) + '</div><div class="pm-pdv-kpi-valor">' + esc(k[1]) + '</div></div>';
      }).join('');
    }
    var porForma = resumo.por_forma || resumo.por_forma_pagamento || resumo.formas_pagamento || [];
    if (porForma && !Array.isArray(porForma)) {
      porForma = Object.keys(porForma).map(function (k) {
        var v = porForma[k];
        return typeof v === 'object' ? Object.assign({ forma: k }, v) : { forma: k, total_centavos: v };
      });
    }
    tabelaSimples($('pm-pdv-resumo-formas'), porForma, [
      { rotulo: 'Forma', valor: function (l) { return esc(ROTULOS[l.forma] || l.rotulo || l.nome || l.forma || '—'); } },
      { rotulo: 'Vendas', num: true, valor: function (l) { return esc(l.quantidade != null ? l.quantidade : '—'); } },
      { rotulo: 'Total', num: true, valor: function (l) { return brl(centavosDe(l, ['total_centavos', 'valor_centavos', 'total'])); } }
    ]);
    tabelaSimples($('pm-pdv-resumo-operadores'), resumo.por_operador || resumo.operadores || [], [
      { rotulo: 'Operador', valor: function (l) { return esc(l.usuario_nome || l.nome || l.operador || ('#' + (l.usuario_id || ''))); } },
      { rotulo: 'Vendas', num: true, valor: function (l) { return esc(l.quantidade != null ? l.quantidade : '—'); } },
      { rotulo: 'Total', num: true, valor: function (l) { return brl(centavosDe(l, ['total_centavos', 'valor_centavos', 'total'])); } }
    ]);
    var cancelamentos = Array.isArray(resumo.cancelamentos) ? resumo.cancelamentos : (resumo.cancelamentos && resumo.cancelamentos.itens) || [];
    if (!cancelamentos.length && resumo.cancelamentos && resumo.cancelamentos.quantidade) {
      cancelamentos = [{ motivo: resumo.cancelamentos.quantidade + ' cancelamento(s) no período', total_centavos: resumo.cancelamentos.total_centavos }];
    }
    tabelaSimples($('pm-pdv-resumo-cancelamentos'), cancelamentos, [
      { rotulo: 'Venda', valor: function (l) { return esc('#' + (l.venda_pdv_id || l.id || l.venda_base_id || '—')); } },
      { rotulo: 'Motivo', valor: function (l) { return esc(l.motivo || '—'); } },
      { rotulo: 'Valor', num: true, valor: function (l) { return brl(centavosDe(l, ['total_centavos', 'valor_centavos', 'total'])); } }
    ]);
    function listaMov(bruto, tipo) {
      if (Array.isArray(bruto)) return bruto.map(function (m) { return Object.assign({ tipo: tipo }, m); });
      if (bruto && bruto.quantidade) return [{ tipo: tipo, motivo: bruto.quantidade + ' lançamento(s) no período', valor_centavos: bruto.total_centavos }];
      return (bruto && bruto.itens) || [];
    }
    var movimentacoes = (Array.isArray(resumo.movimentacoes_detalhe) && resumo.movimentacoes_detalhe.length
        ? resumo.movimentacoes_detalhe
        : (Array.isArray(resumo.movimentacoes) ? resumo.movimentacoes : [])
          .concat(listaMov(resumo.sangrias, 'sangria'))
          .concat(listaMov(resumo.suprimentos, 'suprimento')));
    tabelaSimples($('pm-pdv-resumo-movimentacoes'), movimentacoes, [
      { rotulo: 'Tipo', valor: function (l) { return esc(l.tipo === 'sangria' ? 'Sangria' : 'Suprimento'); } },
      { rotulo: 'Motivo', valor: function (l) { return esc(l.motivo || '—'); } },
      { rotulo: 'Operador', valor: function (l) { return esc(l.operador_nome || (l.operador_id ? '#' + l.operador_id : '—')); } },
      { rotulo: 'Autorizado por', valor: function (l) { return esc(l.autorizador_nome || (l.autorizador_id ? '#' + l.autorizador_id : '—')); } },
      { rotulo: 'Valor', num: true, valor: function (l) { return brl(centavosDe(l, ['valor_centavos', 'total_centavos', 'valor'])); } }
    ]);
    var turnos = resumo.turnos || resumo.fechamentos || resumo.operadores_turnos || [];
    var turnosEl = $('pm-pdv-resumo-turnos');
    if (turnosEl && Array.isArray(turnos) && turnos.length) {
      turnosEl.innerHTML = turnos.map(function (t) {
        var divergencias = t.divergencias || t.conferencia || t.fechamento || null;
        var detalhe = '';
        if (divergencias && typeof divergencias === 'object') {
          detalhe = Object.keys(divergencias).map(function (forma) {
            var d = divergencias[forma] || {};
            var esperado = centavosDe(d, ['esperado_centavos', 'esperado']);
            var contado = centavosDe(d, ['contado_centavos', 'contado']);
            var dif = d.diferenca_centavos != null ? Number(d.diferenca_centavos) : contado - esperado;
            var selo = dif === 0
              ? '<span class="pm-pdv-badge pm-pdv-badge-ok">confere</span>'
              : '<span class="pm-pdv-badge pm-pdv-badge-err">diferença ' + brl(dif) + '</span>';
            return '<div class="pm-pdv-total-linha"><span>' + esc(ROTULOS[forma] || forma) + ': esperado ' + brl(esperado) + ' × contado ' + brl(contado) + '</span>' + selo + '</div>';
          }).join('');
        }
        var seloRetaguarda = (t.fechado_pela_retaguarda || t.fechamento_tipo === 'retaguarda_offline')
          ? ' <span class="pm-pdv-badge pm-pdv-badge-err">fechado pela Retaguarda (offline)</span>' +
            (t.fechamento_motivo ? ' <span class="pm-pdv-muted">Motivo: ' + esc(t.fechamento_motivo) + '</span>' : '')
          : '';
        var ajustesTurno = (t.ajustes_pos_fechamento && t.ajustes_pos_fechamento.quantidade_vendas)
          ? '<div class="pm-pdv-muted">Ajuste pós-fechamento: ' + esc(t.ajustes_pos_fechamento.quantidade_vendas) +
            ' venda(s) sincronizada(s) depois · ' + brl(t.ajustes_pos_fechamento.total_centavos) + '</div>'
          : '';
        return '<div class="pm-pdv-venda-linha"><div><strong>Turno #' + esc(t.id || t.turno_id || '—') + '</strong> — ' +
          esc(t.operador_nome || t.usuario_nome || t.operador || (t.operador_id ? 'Operador #' + t.operador_id : '')) + ' · ' + esc(t.caixa_nome || '') +
          (t.terminal_nome ? ' · Terminal ' + esc(t.terminal_nome) : '') +
          ' <span class="pm-pdv-badge">' + esc(t.status || (t.fechado_em ? 'fechado' : 'aberto')) + '</span>' + seloRetaguarda + ajustesTurno +
          '<div class="pm-pdv-muted">Aberto: ' + esc(t.aberto_em || t.created_at || '—') + ' · Fechado: ' + esc(t.fechado_em || '—') +
          ' · Fundo: ' + brl(centavosDe(t, ['fundo_troco_centavos', 'fundo_troco'])) +
          (t.diferenca_centavos != null ? ' · Diferença do fechamento: ' + brl(t.diferenca_centavos) : '') +
          '</div>' + detalhe + '</div></div>';
      }).join('');
    }
    // ---- Retaguarda: fechar caixa offline + ajustes (v1.6.5) ----
    var abertosEl = $('pm-pdv-turnos-abertos');
    var turnosAbertos = resumo.turnos_abertos || [];
    if (abertosEl && Array.isArray(turnosAbertos) && turnosAbertos.length) {
      abertosEl.innerHTML = turnosAbertos.map(function (t) {
        var esperado = t.esperado_por_forma || {};
        var linhas = FORMAS_PADRAO.map(function (f) {
          var esp = esperado[f.forma] != null ? Number(esperado[f.forma]) : 0;
          return '<label>' + esc(f.rotulo) + ' — esperado ' + brl(esp) +
            ' · contado (opcional)<input data-contado="' + esc(f.forma) +
            '" data-pm-moeda inputmode="decimal" pattern="[0-9]*[,.]?[0-9]*" placeholder="sem contagem" autocomplete="off" /></label>';
        }).join('');
        return '<div class="pm-pdv-venda-linha" data-turno-aberto="' + esc(t.id) + '"><div>' +
          '<strong>' + esc(t.caixa_nome || 'Caixa') + '</strong> — Turno #' + esc(t.id) + ' · ' +
          esc(t.operador_nome || ('Operador #' + (t.operador_id || '—'))) +
          (t.terminal_nome ? ' · Terminal ' + esc(t.terminal_nome) : '') +
          ' <span class="pm-pdv-badge">aberto</span>' +
          '<div class="pm-pdv-muted">Aberto: ' + esc(t.aberto_em || '—') +
          ' · Fundo: ' + brl(t.fundo_troco_centavos || 0) +
          (t.terminal_ultimo_acesso_em ? ' · Último acesso do terminal: ' + esc(t.terminal_ultimo_acesso_em) : '') +
          '</div><div class="pm-pdv-grid">' + linhas +
          '<label>Motivo do fechamento pela Retaguarda (obrigatório)' +
          '<input data-motivo-fechamento autocomplete="off" placeholder="Ex.: terminal offline, sem contato" /></label>' +
          '</div></div><div class="pm-pdv-actions">' +
          '<button type="button" class="pm-pdv-btn pm-pdv-btn-danger" data-fechar-retaguarda>Fechar caixa pela Retaguarda</button>' +
          '</div></div>';
      }).join('');
      ligarMascarasNumericas(abertosEl);
      abertosEl.addEventListener('click', function (ev) {
        var btn = ev.target.closest('[data-fechar-retaguarda]');
        if (!btn) return;
        var linha = btn.closest('[data-turno-aberto]');
        var motivo = ((linha.querySelector('[data-motivo-fechamento]') || {}).value || '').trim();
        if (!motivo) { feedback('Informe o motivo do fechamento pela Retaguarda.', 'err'); return; }
        var contado = {}; var erroContado = null;
        linha.querySelectorAll('[data-contado]').forEach(function (input) {
          if (erroContado) return;
          erroContado = validarMoedaCampo(input, 'Valor contado', false);
          if (!erroContado && input.value.trim()) contado[input.dataset.contado] = parseCentavos(input.value);
        });
        if (erroContado) { feedback(erroContado, 'err'); return; }
        if (!window.confirm('Fechar este caixa pela Retaguarda? O turno não reabre; ' +
          'se o terminal sincronizar depois, a fila entra como ajuste pós-fechamento.')) return;
        btn.disabled = true;
        postJson(root.dataset.urlFecharRetaguarda, {
          turno_id: Number(linha.dataset.turnoAberto), motivo: motivo,
          contado: Object.keys(contado).length ? contado : null
        }).then(function (data) {
          feedback(data.aviso || 'Caixa fechado pela Retaguarda.', 'ok');
          // Redução Z do fechamento remoto (v1.6.16): pergunta se
          // quer imprimir, sem travar; depois recarrega a Retaguarda
          // (o fechamento entra pendente de conferência).
          var z = data.reducao_z || null;
          if (z && data.perguntar_imprimir) {
            var caixaPrompt = document.createElement('div');
            caixaPrompt.className = 'pm-pdv-alert pm-pdv-alert-warn';
            caixaPrompt.innerHTML = '<strong>Redução Z nº ' + esc(z.numero) +
              ' gerada.</strong> Imprimir a Redução Z? ' +
              '<button type="button" class="pm-pdv-btn pm-pdv-btn-primary" data-z-remoto-imprimir>Imprimir</button> ' +
              '<button type="button" class="pm-pdv-btn" data-z-remoto-nao>Não imprimir</button>';
            linha.appendChild(caixaPrompt);
            caixaPrompt.querySelector('[data-z-remoto-imprimir]').addEventListener('click', function () {
              imprimirBobina(htmlReducaoZ(z, fechLayout), fechLayout);
              window.setTimeout(function () { window.location.reload(); }, 600);
            });
            caixaPrompt.querySelector('[data-z-remoto-nao]').addEventListener('click', function () {
              window.location.reload();
            });
            return;
          }
          window.setTimeout(function () { window.location.reload(); }, 900);
        }).catch(function (err) { btn.disabled = false; feedback(err.message, 'err'); });
      });
    }
    var ajustesEl = $('pm-pdv-ajustes-pos');
    var ajustesPos = resumo.ajustes_pos_fechamento || [];
    if (ajustesEl && Array.isArray(ajustesPos) && ajustesPos.length) {
      ajustesEl.innerHTML = ajustesPos.map(function (a) {
        var rotulo = a.tipo === 'venda'
          ? 'Venda' + (a.venda_base_id ? ' Nº ' + a.venda_base_id : ' do PDV') + ' · ' + brl(a.total_centavos)
          : (a.movimentacao_tipo === 'sangria' ? 'Sangria' : 'Suprimento') + ' · ' + brl(a.total_centavos) +
            (a.motivo ? ' · ' + a.motivo : '');
        return '<div class="pm-pdv-venda-linha"><div><strong>' + esc(rotulo) + '</strong> ' +
          '<span class="pm-pdv-badge pm-pdv-badge-err">ajuste pós-fechamento</span>' +
          '<div class="pm-pdv-muted">' + esc(a.caixa_nome || '') + ' · Turno #' + esc(a.turno_id) +
          (a.criado_em_local ? ' · feita no aparelho em ' + esc(a.criado_em_local) : '') +
          ' · sincronizada em ' + esc(a.sincronizado_em || '—') +
          (a.fechamento_motivo ? '<br />Fechamento administrativo: ' + esc(a.fechamento_motivo) : '') +
          '</div></div></div>';
      }).join('');
    }
// ---- Conferência de fechamentos + Redução Z (v1.6.16) ----
    // Filtros no TOPO da seção (período/caixa/operador/estado +
    // mostrar aprovados; aprovados ocultos por padrão), pendentes
    // em destaque,
    // operador/estado, detalhe com snapshot+trilha, aprovar ou
    // divergência com motivo, reimprimir Z na bobina. Só pmPdvAdmin
    // (rota + Painel conferem); autoaprovação barrada no Painel
    // quando há outro admin.
    var fechLayout = {};
    var fechPorTurno = {};
    function seloEstadoFech(estado) {
      if (estado === 'conferido') return '<span class="pm-pdv-badge pm-pdv-badge-ok">conferido</span>';
      if (estado === 'divergente') return '<span class="pm-pdv-badge pm-pdv-badge-err">divergente</span>';
      return '<span class="pm-pdv-badge pm-pdv-badge-warn">pendente de conferência</span>';
    }
    function linhaFechamento(z) {
      fechPorTurno[z.turno_id] = z;
      var dif = z.diferenca_total_centavos;
      return '<div class="pm-pdv-venda-linha" data-fechamento="' + esc(z.turno_id) + '"><div>' +
        '<strong>Redução Z nº ' + esc(z.numero) + '</strong> — ' + esc(z.caixa_nome || 'Caixa') +
        (z.terminal_nome ? ' · Terminal ' + esc(z.terminal_nome) : '') +
        ' · ' + esc(z.operador_nome || ('Operador #' + (z.operador_id || '—'))) +
        ' ' + seloEstadoFech(z.conferencia_estado) +
        (z.fechamento_tipo === 'retaguarda_offline'
          ? ' <span class="pm-pdv-badge pm-pdv-badge-err">fechado pela Retaguarda (offline)</span>' : '') +
        (z.autoaprovacao ? ' <span class="pm-pdv-badge pm-pdv-badge-warn">autoaprovação (admin único)</span>' : '') +
        '<div class="pm-pdv-muted">Turno #' + esc(z.turno_id) +
        ' · Aberto: ' + esc(dataHoraBr(z.aberto_em)) +
        ' · Fechado: ' + esc(dataHoraBr(z.fechado_em)) +
        (z.fechado_por_nome ? ' por ' + esc(z.fechado_por_nome) : '') +
        '<br />Vendas: ' + esc((z.vendas || {}).quantidade || 0) + ' · ' + brl((z.vendas || {}).total_centavos || 0) +
        ' · Esperado: ' + brl(z.esperado_total_centavos || 0) +
        ' · Contado: ' + (z.contado_total_centavos == null ? 'sem contagem' : brl(z.contado_total_centavos)) +
        ' · Diferença: ' + (dif == null ? '—' : brl(dif) + (dif === 0 ? ' (confere)' : dif > 0 ? ' (sobra)' : ' (falta)')) +
        (z.conferencia_estado === 'divergente' && z.divergencia_motivo
          ? '<br />Divergência: ' + esc(z.divergencia_motivo) : '') +
        (z.pode_aprovar === false && z.conferencia_estado !== 'conferido' && z.motivo_nao_aprovar
          ? '<br />' + esc(z.motivo_nao_aprovar) : '') +
        (z.aviso_autoaprovacao && z.conferencia_estado === 'pendente'
          ? '<br />' + esc(z.aviso_autoaprovacao) : '') +
        (z.conferido_em ? '<br />' + (z.conferencia_estado === 'divergente'
          ? 'Divergência marcada' : 'Aprovado/conferido') +
          (z.conferido_por_nome ? ' por ' + esc(z.conferido_por_nome) : '') +
          ' em ' + esc(dataHoraBr(z.conferido_em)) : '') +
        '</div><div data-fech-detalhe hidden></div></div>' +
        '<div class="pm-pdv-actions">' +
        '<button type="button" class="pm-pdv-btn pm-pdv-btn-outline" data-fech-acao="detalhe">Detalhe</button>' +
        '<button type="button" class="pm-pdv-btn pm-pdv-btn-outline" data-fech-acao="reimprimir">Reimprimir Z</button>' +
        (z.conferencia_estado !== 'conferido'
          ? '<button type="button" class="pm-pdv-btn pm-pdv-btn-success" data-fech-acao="aprovar"' +
            (z.pode_aprovar === false ? ' disabled title="' + esc(z.motivo_nao_aprovar || '') + '"' : '') +
            '>Aprovar</button>' : '') +
        (z.conferencia_estado !== 'divergente'
          ? '<button type="button" class="pm-pdv-btn pm-pdv-btn-danger" data-fech-acao="divergencia">Marcar divergência</button>' : '') +
        '</div></div>';
    }
    function carregarFechamentos(destacarTurnoId) {
      var pendEl = $('pm-pdv-fech-pendentes');
      var listaEl = $('pm-pdv-fech-lista');
      if (!pendEl || !root.dataset.urlFechamentos) return;
      var qs = '?inicio=' + encodeURIComponent(($('pm-pdv-fech-inicio') || {}).value || dados.inicio || '') +
        '&fim=' + encodeURIComponent(($('pm-pdv-fech-fim') || {}).value || dados.fim || '') +
        '&caixa_id=' + encodeURIComponent(($('pm-pdv-fech-caixa') || {}).value || '') +
        '&operador_id=' + encodeURIComponent(($('pm-pdv-fech-operador') || {}).value || '') +
        '&estado=' + encodeURIComponent(($('pm-pdv-fech-estado') || {}).value || '');
      getJson(root.dataset.urlFechamentos + qs).then(function (data) {
        fechLayout = data.config || {};
        var pendentes = data.pendentes || [];
        var navLink = root.querySelector('a[href="#pm-pdv-admin-conferencia"]');
        if (navLink) {
          navLink.textContent = 'Conferência de fechamentos' +
            (data.pendentes_total ? ' (' + data.pendentes_total + ' pendente' +
              (data.pendentes_total > 1 ? 's' : '') + ')' : '');
        }
        var destaque = $('pm-pdv-fech-destaque');
        if (destaque) {
          destaque.innerHTML = data.pendentes_total
            ? '<strong>' + esc(data.pendentes_total) + ' fechamento(s) pendente(s) de conferência.</strong>' +
              ''
            : 'Nenhum fechamento pendente de conferência. ';
          destaque.className = 'pm-pdv-alert ' +
            (data.pendentes_total ? 'pm-pdv-alert-warn' : 'pm-pdv-alert-ok');
          destaque.hidden = false;
        }
        // Efeito visível da conferência: linha atualizada em
        // destaque na lista do período, detalhe/histórico aberto.
        function destacarLinha() {
          if (!destacarTurnoId || !listaEl) return;
          var linha = listaEl.querySelector('[data-fechamento="' + destacarTurnoId + '"]');
          if (!linha) return;
          linha.classList.add('pm-pdv-fech-destaque-linha');
          try { linha.scrollIntoView({ block: 'nearest' }); } catch (e) { /* sem rolagem */ }
          var alvo = linha.querySelector('[data-fech-detalhe]');
          if (alvo && root.dataset.urlFechamentoDetalhe) {
            getJson(root.dataset.urlFechamentoDetalhe + '?turno_id=' + destacarTurnoId)
              .then(function (det) {
                alvo.innerHTML = detalheFechamentoHtml(det); alvo.hidden = false;
              }).catch(function () { /* detalhe manual continua valendo */ });
          }
        }
        pendEl.innerHTML = pendentes.length
          ? pendentes.map(linhaFechamento).join('')
          : '<p class="pm-pdv-muted">Nenhum fechamento aguardando conferência.</p>';
        var lista = data.fechamentos || [];
        if (listaEl) {
          // Aprovados ocultos por padrão (pedido do Edgar): só
          // aparecem com "Mostrar aprovados" marcado ou filtrando
          // Estado = Conferido. O recém-aprovado fica visível uma
          // vez, destacado, p/ o efeito da aprovação ser conferido;
          // na próxima carga/filtro ele some como os demais.
          var estadoSel = ($('pm-pdv-fech-estado') || {}).value || '';
          var mostrarAprovados = estadoSel === 'conferido' ||
            !!(($('pm-pdv-fech-mostrar-aprovados') || {}).checked);
          var ocultos = 0;
          var visiveis = lista.filter(function (z) {
            if (mostrarAprovados || z.conferencia_estado !== 'conferido' ||
                (destacarTurnoId && Number(z.turno_id) === Number(destacarTurnoId))) return true;
            ocultos++;
            return false;
          });
          var notaOcultos = ocultos
            ? '<p class="pm-pdv-muted">' + ocultos + ' fechamento(s) aprovado(s) oculto(s) — ' +
              '“Mostrar aprovados” p/ ver.</p>'
            : '';
          listaEl.innerHTML = (visiveis.length
            ? visiveis.map(linhaFechamento).join('')
            : '<p class="pm-pdv-muted">' + (ocultos
                ? 'Nenhum fechamento pendente/divergente no filtro escolhido.'
                : 'Sem fechamentos no filtro escolhido.') + '</p>') + notaOcultos;
        }
        destacarLinha();
        // Filtros nomeados (caixa/operador) vindos do Painel.
        var selCaixa = $('pm-pdv-fech-caixa');
        if (selCaixa && selCaixa.options.length <= 1 && (data.caixas || []).length) {
          data.caixas.forEach(function (c) {
            var o = document.createElement('option');
            o.value = c.id; o.textContent = c.nome; selCaixa.appendChild(o);
          });
        }
        var selOp = $('pm-pdv-fech-operador');
        if (selOp && selOp.options.length <= 1 && (data.operadores || []).length) {
          data.operadores.forEach(function (op) {
            var o = document.createElement('option');
            o.value = op.id; o.textContent = op.nome; selOp.appendChild(o);
          });
        }
      }).catch(function (err) {
        pendEl.innerHTML = '<p class="pm-pdv-muted">Conferência de fechamentos indisponível: ' +
          esc(err.message) + '</p>';
      });
    }
    function detalheFechamentoHtml(det) {
      var z = det.reducao_z || {};
      var formas = (z.formas || []).map(function (f) {
        return '<div class="pm-pdv-total-linha"><span>' +
          esc(f.label || ROTULOS[f.forma] || f.forma) + ': vendas ' + brl(f.vendas_centavos || 0) +
          ' · esperado ' + brl(f.esperado_centavos || 0) +
          ' · contado ' + (f.contado_centavos == null ? 'sem contagem' : brl(f.contado_centavos)) +
          '</span>' + (f.diferenca_centavos == null ? ''
            : f.diferenca_centavos === 0
              ? '<span class="pm-pdv-badge pm-pdv-badge-ok">confere</span>'
              : '<span class="pm-pdv-badge pm-pdv-badge-err">diferença ' + brl(f.diferenca_centavos) + '</span>') +
          '</div>';
      }).join('');
      var rotulosAcao = {
        caixa_fechar: 'Caixa fechado pelo operador',
        caixa_fechar_retaguarda_offline: 'Caixa fechado pela Retaguarda (offline)',
        reducao_z_gerada: 'Redução Z gerada',
        fechamento_conferido: 'Conferido/aprovado',
        fechamento_divergente: 'Marcado como divergente'
      };
      var historico = (det.historico || []).map(function (h) {
        return '<div class="pm-pdv-muted">· ' + esc(dataHoraBr(h.em)) + ' — ' +
          esc(rotulosAcao[h.acao] || h.acao) +
          (h.usuario_nome ? ' por ' + esc(h.usuario_nome) : '') +
          (h.motivo ? ' · Motivo: ' + esc(h.motivo) : '') +
          (h.detalhes && h.detalhes.autoaprovacao ? ' · autoaprovação (admin único, exceção auditada)' : '') +
          '</div>';
      }).join('');
      return '<div class="pm-pdv-fech-detalhe-box">' + formas +
        '<div class="pm-pdv-muted">Fundo: ' + brl(z.fundo_troco_centavos || 0) +
        ' · Sangrias: ' + esc((z.sangrias || {}).quantidade || 0) + ' · ' + brl((z.sangrias || {}).total_centavos || 0) +
        ' · Suprimentos: ' + esc((z.suprimentos || {}).quantidade || 0) + ' · ' + brl((z.suprimentos || {}).total_centavos || 0) +
        ' · Cancelamentos: ' + esc((z.cancelamentos || {}).quantidade || 0) + ' · ' + brl((z.cancelamentos || {}).total_centavos || 0) +
        '</div>' +
        (det.ajustes_apos_reducao_z
          ? '<div class="pm-pdv-alert pm-pdv-alert-warn">Ajuste pós-fechamento sincronizou DEPOIS da Redução Z: ' +
            esc((det.ajustes_pos_fechamento_atuais || {}).quantidade || 0) + ' venda(s) · ' +
            brl((det.ajustes_pos_fechamento_atuais || {}).total_centavos || 0) +
            '.</div>' : '') +
        '<h4>Trilha de auditoria</h4>' + (historico || '<p class="pm-pdv-muted">Sem registros.</p>') +
        '</div>';
    }
    var confBox = $('pm-pdv-admin-conferencia');
    if (confBox) {
      confBox.addEventListener('click', function (ev) {
        var btn = ev.target.closest('[data-fech-acao]');
        if (!btn) return;
        var linha = btn.closest('[data-fechamento]');
        var turnoId = Number(linha.dataset.fechamento);
        var acao = btn.dataset.fechAcao;
        if (acao === 'reimprimir') {
          var zLocal = fechPorTurno[turnoId];
          if (zLocal) { imprimirBobina(htmlReducaoZ(zLocal, fechLayout), fechLayout); return; }
          acao = 'detalhe';
        }
        if (acao === 'detalhe') {
          var alvo = linha.querySelector('[data-fech-detalhe]');
          if (alvo && !alvo.hidden) { alvo.hidden = true; return; }
          btn.disabled = true;
          getJson(root.dataset.urlFechamentoDetalhe + '?turno_id=' + turnoId).then(function (det) {
            fechLayout = det.config || fechLayout;
            if (det.reducao_z) fechPorTurno[turnoId] = det.reducao_z;
            if (alvo) { alvo.innerHTML = detalheFechamentoHtml(det); alvo.hidden = false; }
          }).catch(function (err) { feedback(err.message, 'err'); })
            .then(function () { btn.disabled = false; });
          return;
        }
        if (acao === 'divergencia' && !linha.querySelector('[data-fech-motivo]')) {
          var caixaMotivo = document.createElement('div');
          caixaMotivo.className = 'pm-pdv-alert pm-pdv-alert-warn';
          caixaMotivo.innerHTML = '<label>Motivo da divergência (obrigatório)' +
            '<input data-fech-motivo autocomplete="off" placeholder="Ex.: faltou R$ 10,00 no dinheiro" /></label> ' +
            '<button type="button" class="pm-pdv-btn pm-pdv-btn-danger" data-fech-acao="divergencia-confirmar">Confirmar divergência</button>';
          linha.appendChild(caixaMotivo);
          var campoMotivo = caixaMotivo.querySelector('[data-fech-motivo]');
          if (campoMotivo) campoMotivo.focus();
          return;
        }
        if (acao === 'aprovar' || acao === 'divergencia-confirmar') {
          var motivo = '';
          if (acao === 'divergencia-confirmar') {
            acao = 'divergencia';
            motivo = ((linha.querySelector('[data-fech-motivo]') || {}).value || '').trim();
            if (!motivo) { feedback('Informe o motivo da divergência.', 'err'); return; }
          } else if (!window.confirm('Aprovar este fechamento (conferido)?')) {
            return;
          }
          btn.disabled = true;
          postJson(root.dataset.urlConferirFechamento, {
            turno_id: turnoId, acao: acao, motivo: motivo
          }).then(function (data) {
            // Confirmação VISÍVEL na própria seção: estado novo,
            // quem conferiu e quando; sai dos pendentes na recarga
            // e a linha do período abre o detalhe/histórico.
            var z = data.reducao_z || {};
            var msg = data.aviso || 'Fechamento atualizado.';
            feedback(msg, 'ok');
            var destaque = $('pm-pdv-fech-destaque');
            if (destaque) {
              destaque.innerHTML = '<strong>' + esc(msg) + '</strong>' +
                (z.conferido_por_nome ? ' Conferido por ' + esc(z.conferido_por_nome) : '') +
                (z.conferido_em ? ' em ' + esc(dataHoraBr(z.conferido_em)) : '') +
                '.';
              destaque.className = 'pm-pdv-alert ' +
                (z.conferencia_estado === 'divergente' ? 'pm-pdv-alert-err' : 'pm-pdv-alert-ok');
              destaque.hidden = false;
            }
            carregarFechamentos(turnoId);
          }).catch(function (err) {
            btn.disabled = false;
            feedback(err.message, 'err');
            var destaqueErro = $('pm-pdv-fech-destaque');
            if (destaqueErro) {
              destaqueErro.innerHTML = '<strong>Não foi possível ' +
                (acao === 'aprovar' ? 'aprovar' : 'marcar divergência') +
                ':</strong> ' + esc(err.message) +
                ' O fechamento continua pendente; tente de novo ou recarregue a tela.';
              destaqueErro.className = 'pm-pdv-alert pm-pdv-alert-err';
              destaqueErro.hidden = false;
              try { destaqueErro.scrollIntoView({ block: 'nearest' }); } catch (e) { /* sem rolagem */ }
            }
          });
        }
      });
      var btnFiltrar = $('pm-pdv-fech-filtrar');
      if (btnFiltrar) btnFiltrar.addEventListener('click', function () { carregarFechamentos(); });
      var chkAprovados = $('pm-pdv-fech-mostrar-aprovados');
      if (chkAprovados) chkAprovados.addEventListener('change', function () {
        // Desmarcar com Estado=Conferido volta ao padrão (ocultos).
        var selEstado = $('pm-pdv-fech-estado');
        if (!chkAprovados.checked && selEstado && selEstado.value === 'conferido') selEstado.value = '';
        carregarFechamentos();
      });
      var selEstadoFech = $('pm-pdv-fech-estado');
      if (selEstadoFech) selEstadoFech.addEventListener('change', function () {
        if (chkAprovados) chkAprovados.checked = selEstadoFech.value === 'conferido' || chkAprovados.checked;
        carregarFechamentos();
      });
      carregarFechamentos();
    }
    // ---- Operadores + senha de acesso do PDV (v1.6.27) ----
    // Lista quem pode operar (pmPdvCaixa/pmPdvAdmin) com o estado
    // da senha do PDV; admin define/troca (mínimo + confirmação,
    // conferidos também no Painel) ou remove com confirmação.
    // A senha digitada vai só no POST e os campos são limpos ao
    // concluir — nunca fica guardada nem volta do servidor.
    (function operadoresSenhaPdv() {
      var box = $('pm-pdv-operadores-lista');
      if (!box || !root.dataset.urlOperadores) return;
      function dataCurta(v) {
        if (!v) return '';
        var d = new Date(String(v).replace(' ', 'T'));
        return isNaN(d.getTime()) ? String(v) : d.toLocaleString('pt-BR');
      }
      function render(operadores, minimo) {
        if (!operadores.length) {
          box.innerHTML = '<p class="pm-pdv-muted">Nenhum operador com permissão de PDV nesta base.</p>';
          return;
        }
        box.innerHTML = operadores.map(function (o) {
          var selos = '';
          if (o.pdv_caixa) selos += '<span class="pm-pdv-badge">caixa</span>';
          if (o.pdv_admin) selos += '<span class="pm-pdv-badge pm-pdv-badge-warn">Retaguarda</span>';
          selos += o.tem_senha_pdv
            ? '<span class="pm-pdv-badge pm-pdv-badge-ok">senha do PDV definida</span>'
            : '<span class="pm-pdv-badge">sem senha do PDV</span>';
          var detalhe = o.tem_senha_pdv
            ? 'Definida' + (o.senha_definida_em ? ' em ' + esc(dataCurta(o.senha_definida_em)) : '')
              + (o.senha_definida_por_nome ? ' por ' + esc(o.senha_definida_por_nome) : '')
              + (o.senha_ultimo_uso_em ? ' · último uso ' + esc(dataCurta(o.senha_ultimo_uso_em)) : ' · ainda não usada')
            : 'Sem senha do PDV: o caixa aceita só a senha da base.';
          return '<div class="pm-pdv-operador" data-operador-id="' + Number(o.id) + '">'
            + '<div class="pm-pdv-operador-cab"><span class="pm-pdv-operador-nome">'
            + esc(o.nome || ('Usuário #' + o.id)) + ' <span class="pm-pdv-muted">#' + Number(o.id)
            + (o.email ? ' · ' + esc(o.email) : '') + '</span></span>'
            + '<span class="pm-pdv-operador-selos">' + selos + '</span></div>'
            + '<p class="pm-pdv-muted">' + detalhe + '</p>'
            + '<div class="pm-pdv-operador-form">'
            + '<label>Nova senha do PDV (mín. ' + minimo + ')<input type="password" data-senha-nova autocomplete="new-password" minlength="' + minimo + '" /></label>'
            + '<label>Confirmar<input type="password" data-senha-confirmacao autocomplete="new-password" minlength="' + minimo + '" /></label>'
            + '<button type="button" class="pm-pdv-btn pm-pdv-btn-primary" data-senha-definir>'
            + (o.tem_senha_pdv ? 'Trocar senha' : 'Definir senha') + '</button>'
            + (o.tem_senha_pdv
              ? '<button type="button" class="pm-pdv-btn pm-pdv-btn-danger" data-senha-remover>Remover</button>'
              : '<span></span>')
            + '</div></div>';
        }).join('');
      }
      function carregar() {
        getJson(root.dataset.urlOperadores).then(function (data) {
          render(Array.isArray(data.operadores) ? data.operadores : [],
            Number(data.senha_minimo) || 6);
        }).catch(function (err) {
          box.innerHTML = '<p class="pm-pdv-muted">Operadores indisponíveis agora: ' + esc(err.message) + '</p>';
        });
      }
      box.addEventListener('click', function (ev) {
        var btnDefinir = ev.target.closest ? ev.target.closest('[data-senha-definir]') : null;
        var btnRemover = ev.target.closest ? ev.target.closest('[data-senha-remover]') : null;
        var btn = btnDefinir || btnRemover;
        if (!btn || !root.dataset.urlSenhaOperador) return;
        var linha = btn.closest('.pm-pdv-operador');
        var operadorId = linha ? Number(linha.dataset.operadorId) : 0;
        if (!operadorId) return;
        var nome = linha.querySelector('.pm-pdv-operador-nome').textContent.trim();
        var payload;
        if (btnRemover) {
          if (!window.confirm('Remover a senha de acesso do PDV de ' + nome + '? O login do caixa volta a aceitar só a senha da base.')) return;
          payload = { acao: 'remover', operador_id: operadorId };
        } else {
          var nova = linha.querySelector('[data-senha-nova]').value;
          var conf = linha.querySelector('[data-senha-confirmacao]').value;
          if (nova.trim().length < 6) { feedback('A senha de acesso do PDV precisa de pelo menos 6 caracteres.', 'err'); return; }
          if (nova.trim() !== conf.trim()) { feedback('A confirmação não confere com a nova senha do PDV. Digite as duas iguais.', 'err'); return; }
          if (!window.confirm('Definir/trocar a senha de acesso do PDV de ' + nome + '? Ela é a ÚNICA senha do caixa (a senha do sistema não entra no PDV).')) return;
          payload = { acao: 'definir', operador_id: operadorId,
            senha_pdv: nova, senha_pdv_confirmacao: conf };
        }
        btn.disabled = true;
        postJson(root.dataset.urlSenhaOperador, payload).then(function (data) {
          feedback(data.aviso || 'Senha de acesso do PDV atualizada.', 'ok');
          carregar();
        }).catch(function (err) {
          btn.disabled = false;
          feedback(err.message, 'err');
        });
      });
      carregar();
    })();
    // ---- Sincronização offline (v1.1.0): conflitos + relatório ----
    // Conflito não some: admin aceita mesmo assim (se a base
    // permitir), ajusta (cliente/turno/desconto) e reaplica, ou
    // descarta com motivo — tudo registrado no Painel.
    function rotuloOpAdmin(op) {
      var p = op.payload || {};
      if (op.tipo === 'venda') return 'Venda offline ' + brl(p.total_centavos || 0) +
        (p.cliente_nome ? ' · ' + p.cliente_nome : '') +
        ' · ' + ((p.itens || []).length) + ' item(ns)';
      if (op.tipo === 'abertura') return 'Abertura de caixa (' + (p.caixa_nome || 'Caixa') + ')';
      if (op.tipo === 'fechamento') return 'Fechamento de caixa';
      if (op.tipo === 'movimentacao') return (p.tipo === 'sangria' ? 'Sangria ' : 'Suprimento ') + brl(p.valor_centavos || 0);
      if (op.tipo === 'cancelamento') return 'Cancelamento de venda';
      return op.tipo;
    }
    function carregarSyncAdmin() {
      var box = $('pm-pdv-sync-conflitos');
      var relBox = $('pm-pdv-sync-relatorio');
      if (!box && !relBox) return;
      if (relBox && root.dataset.urlSyncRelatorio) {
        var qs = '?inicio=' + encodeURIComponent(dados.inicio || '') +
          '&fim=' + encodeURIComponent(dados.fim || '');
        getJson(root.dataset.urlSyncRelatorio + qs).then(function (rel) {
          var pe = rel.por_estado || {};
          var porTerminal = (rel.por_terminal || []).map(function (t) {
            return esc(t.terminal_nome) + ': ' + (t.total || 0) +
              ' (aplicadas ' + (t.aplicado || 0) + ', conflitos ' + (t.conflito || 0) + ')';
          }).join(' · ');
          relBox.innerHTML =
            '<div class="pm-pdv-kpis">' +
            '<div class="pm-pdv-kpi"><div class="pm-pdv-kpi-valor">' + (rel.enviadas || 0) + '</div><div class="pm-pdv-kpi-rotulo">Enviadas/aplicadas</div></div>' +
            '<div class="pm-pdv-kpi"><div class="pm-pdv-kpi-valor">' + (rel.pendentes || 0) + '</div><div class="pm-pdv-kpi-rotulo">Pendentes (conflito+erro)</div></div>' +
            '<div class="pm-pdv-kpi"><div class="pm-pdv-kpi-valor">' + (pe.conflito || 0) + '</div><div class="pm-pdv-kpi-rotulo">Conflitos</div></div>' +
            '<div class="pm-pdv-kpi"><div class="pm-pdv-kpi-valor">' + (pe.descartado || 0) + '</div><div class="pm-pdv-kpi-rotulo">Descartadas</div></div>' +
            '</div>' +
            (porTerminal ? '<p class="pm-pdv-muted">Por terminal: ' + porTerminal + '</p>' : '');
        }).catch(function (err) {
          relBox.innerHTML = '<p class="pm-pdv-muted">Relatório de sincronização indisponível: ' + esc(err.message) + '</p>';
        });
      }
      if (!box || !root.dataset.urlSyncConflitos) return;
      box.innerHTML = '<p class="pm-pdv-muted">Carregando conflitos…</p>';
      getJson(root.dataset.urlSyncConflitos + '?estado=conflito').then(function (data) {
        var lista = data.conflitos || [];
        if (!lista.length) {
          box.innerHTML = '<p class="pm-pdv-muted">Nenhum conflito. ' +
            'Resumo: ' + esc(JSON.stringify(data.resumo || {})) + '</p>';
          return;
        }
        box.innerHTML = lista.map(function (op) {
          var p = op.payload || {};
          return '<div class="pm-pdv-venda-linha" data-sync-op="' + esc(op.id) + '"><div>' +
            '<strong>' + esc(rotuloOpAdmin(op)) + '</strong> ' +
            '<span class="pm-pdv-badge pm-pdv-badge-err">conflito</span>' +
            '<div class="pm-pdv-muted">' + esc(op.criado_em_local || op.criado_em || '') +
            ' · operador #' + esc(op.operador_id || '—') +
            (op.terminal_id ? ' · terminal #' + esc(op.terminal_id) : '') +
            '<br />' + esc(op.motivo || '') + '<br />UUID ' + esc(op.uuid) + '</div>' +
            '<div class="pm-pdv-grid">' +
            '<label>Cliente (id, ajuste)<input data-ajuste="cliente_id" data-pm-inteiro inputmode="numeric" pattern="[0-9]*" autocomplete="off" value="' + esc(p.cliente_id || '') + '" /></label>' +
            '<label>Turno (id, ajuste)<input data-ajuste="turno_id" data-pm-inteiro inputmode="numeric" pattern="[0-9]*" autocomplete="off" value="' + esc(p.turno_id || '') + '" /></label>' +
            '<label>Desconto geral (R$, ajuste)<input data-ajuste="desconto_total" data-pm-moeda inputmode="decimal" pattern="[0-9]*[,.]?[0-9]*" placeholder="0,00" autocomplete="off" /></label>' +
            '<label>Motivo da resolução<input data-ajuste="motivo" autocomplete="off" /></label>' +
            '</div></div>' +
            '<div class="pm-pdv-actions">' +
            '<button type="button" class="pm-pdv-btn pm-pdv-btn-success" data-resolver="aceitar">Aceitar mesmo assim</button>' +
            '<button type="button" class="pm-pdv-btn pm-pdv-btn-azul" data-resolver="ajustar">Aplicar ajuste</button>' +
            '<button type="button" class="pm-pdv-btn pm-pdv-btn-danger" data-resolver="cancelar">Descartar</button>' +
            '</div></div>';
        }).join('');
        ligarMascarasNumericas(box);
      }).catch(function (err) {
        box.innerHTML = '<p class="pm-pdv-muted">Conflitos indisponíveis: ' + esc(err.message) + '</p>';
      });
    }
    var syncBox = $('pm-pdv-sync-conflitos');
    if (syncBox) {
      syncBox.addEventListener('click', function (ev) {
        var btn = ev.target.closest('[data-resolver]');
        if (!btn) return;
        var linha = btn.closest('[data-sync-op]');
        var acao = btn.dataset.resolver;
        var erroAjuste = validarInteiroCampo(linha.querySelector('[data-ajuste="cliente_id"]'), 'Cliente (id, ajuste)', 1, null, true) ||
          validarInteiroCampo(linha.querySelector('[data-ajuste="turno_id"]'), 'Turno (id, ajuste)', 1, null, true) ||
          validarMoedaCampo(linha.querySelector('[data-ajuste="desconto_total"]'), 'Desconto geral (ajuste)', false);
        if (erroAjuste) { feedback(erroAjuste, 'err'); return; }
        var ajustes = {};
        linha.querySelectorAll('[data-ajuste]').forEach(function (input) {
          var chave = input.dataset.ajuste;
          if (chave === 'motivo') return;
          if (chave === 'desconto_total') {
            if (input.value.trim()) ajustes.desconto_total_centavos = parseCentavos(input.value);
          } else if (input.value.trim()) {
            ajustes[chave] = parseInt(input.value, 10) || null;
          }
        });
        var motivo = (linha.querySelector('[data-ajuste="motivo"]') || {}).value || '';
        if (acao === 'cancelar' && !window.confirm('Descartar esta operação? Ela não será aplicada (o registro fica no relatório).')) return;
        btn.disabled = true;
        postJson(root.dataset.urlSyncResolver, {
          id: Number(linha.dataset.syncOp), acao: acao,
          ajustes: ajustes, motivo: motivo.trim()
        }).then(function (data) {
          feedback(data.aviso || 'Conflito resolvido.', data.estado === 'conflito' ? 'warn' : 'ok');
          carregarSyncAdmin();
        }).catch(function (err) {
          btn.disabled = false;
          feedback(err.message, 'err');
        });
      });
    }
    carregarSyncAdmin();
    // Mensagens e chamadas na Retaguarda: ativas agora + histórico
    // completo (chamada do caixa cliente/supervisor/emergência e
    // mensagem do administrador, com entregas/confirmações), envio
    // aos caixas e confirmação de ciência. Antes só lia pendentes
    // sem caixa: chamada de supervisor (destino TV) nunca aparecia,
    // erro era silencioso e confirmar emergência era recusado.
    (function mensagensAdmin() {
      var banner = $('pm-pdv-admin-emergencia');
      var atual = null;
      var servidorEm = null;
      function rotuloSituacao(m) {
        if (m.categoria === 'emergencia' || m.tipo === 'emergencia_caixa') return 'emergência';
        if (m.situacao === 'cliente') return 'chamada de cliente';
        if (m.situacao === 'supervisor') return 'supervisor';
        if (m.tipo === 'mensagem_admin') return 'mensagem do administrador';
        return m.tipo || 'mensagem';
      }
      function entregaConfirmada(m) {
        return (m.entregas || []).filter(function (e) { return e.acao; });
      }
      function linhaMensagem(m, ativa) {
        var origem = m.origem || {};
        var destino = { nome: m.destino_nome || '' };
        var entregas = entregaConfirmada(m).map(function (e) {
          return esc(e.acao) + (e.usuario_nome ? ' por ' + esc(e.usuario_nome) : '') +
            (e.caixa_nome ? ' · ' + esc(e.caixa_nome) : '') +
            (e.acao_em ? ' em ' + esc(dataHoraBr(e.acao_em)) : '');
        }).join(' · ');
        var ehChamada = m.tipo === 'chamada_caixa' || m.tipo === 'solicitacao_caixa' ||
          m.tipo === 'emergencia_caixa';
        var jaConfirmada = entregaConfirmada(m).some(function (e) {
          return e.acao === 'confirmada';
        });
        return '<div class="pm-pdv-venda-linha"><div><strong>' +
          esc(m.titulo || rotuloSituacao(m)) + '</strong> ' +
          '<span class="pm-pdv-badge' + (rotuloSituacao(m) === 'emergência'
            ? ' pm-pdv-badge-err' : '') + '">' + esc(rotuloSituacao(m)) + '</span>' +
          (ativa ? ' <span class="pm-pdv-badge pm-pdv-badge-warn">ativa</span>' : '') +
          '<div>' + esc(m.texto || '') + '</div>' +
          '<div class="pm-pdv-muted">' +
          (origem.caixa_nome ? 'Origem: ' + esc(origem.caixa_nome) + ' · ' : '') +
          (origem.usuario_nome ? esc(origem.usuario_nome) + ' · ' : '') +
          (destino.nome ? 'Destino: ' + esc(destino.nome) + ' · ' : '') +
          'Enviada: ' + esc(dataHoraBr(m.criado_em)) +
          (m.expira_em ? ' · Expira: ' + esc(dataHoraBr(m.expira_em)) : '') +
          (entregas ? '<br />Entregas: ' + entregas : '<br />Sem confirmação registrada.') +
          '</div></div>' +
          (ativa && ehChamada && !jaConfirmada && root.dataset.urlMensagemConfirmar
            ? '<div class="pm-pdv-actions"><button type="button" class="pm-pdv-btn" data-msg-confirmar="' +
              esc(m.id) + '">Confirmar ciência</button></div>' : '') +
          '</div>';
      }
      function ligarConfirmar(box) {
        if (!box) return;
        box.querySelectorAll('[data-msg-confirmar]').forEach(function (btn) {
          btn.addEventListener('click', function () {
            btn.disabled = true;
            postJson(root.dataset.urlMensagemConfirmar, {
              mensagem_id: Number(btn.dataset.msgConfirmar)
            }).then(function () {
              feedback('Ciência confirmada; registro no histórico.', 'ok');
              buscarHistorico(); buscarPendentes(); buscarDiagnostico();
            }).catch(function (err) {
              btn.disabled = false;
              feedback('Não foi possível confirmar: ' + err.message, 'err');
            });
          });
        });
      }
      function renderDiagnostico(diag) {
        var box = $('pm-pdv-admin-diagnostico');
        if (!box) return;
        if (!diag) {
          box.innerHTML = '<p class="pm-pdv-muted">Diagnóstico indisponível ' +
            '(Painel sem a rota nova?). Atualize o Painel/módulo.</p>';
          return;
        }
        function destino(rotulo, d) {
          if (!d) return '';
          var alvo = d.alvo || {};
          return '<p class="pm-pdv-muted"><strong>' + esc(rotulo) + ':</strong> ' +
            esc(d.destino_nome || '—') + ' · ' + (alvo.total_dispositivos || 0) +
            ' dispositivo(s), ' + (alvo.online || 0) + ' online' +
            (alvo.motivo_sem_entrega ? ' ⚠️ ' + esc(alvo.motivo_sem_entrega) : '') + '</p>';
        }
        function ultima(rotulo, u) {
          if (!u || !u.mensagem) {
            return '<p class="pm-pdv-muted"><strong>' + esc(rotulo) +
              ':</strong> nenhuma registrada ainda.</p>';
          }
          return '<p class="pm-pdv-muted"><strong>' + esc(rotulo) + ':</strong> ' +
            esc(u.mensagem.criado_em || '') + ' · destino ' +
            esc(u.mensagem.destino_nome || u.mensagem.destino_tipo || '—') +
            ' · <strong>' + esc(u.estado_rotulo || u.estado || '—') + '</strong>' +
            (u.motivo ? ' ⚠️ ' + esc(u.motivo) : '') + '</p>';
        }
        var sv = diag.som_voz || {};
        box.innerHTML =
          destino('TV de chamada de cliente', diag.destino_cliente) +
          destino('Destino do supervisor', diag.destino_supervisor) +
          '<p class="pm-pdv-muted"><strong>Som/voz:</strong> chamada voz ' +
            (sv.chamada_voz_ativa ? 'ligada' : 'DESLIGADA') + ' · supervisor voz ' +
            (sv.solicitacao_voz_ativa ? 'ligada' : 'desligada') + '. ' +
            esc(sv.orientacao || '') + '</p>' +
          ultima('Última chamada de cliente', (diag.ultimas || {}).cliente) +
          ultima('Última solicitação de supervisor', (diag.ultimas || {}).supervisor) +
          ultima('Última mensagem do administrador', (diag.ultimas || {}).admin);
      }
      function buscarDiagnostico() {
        if (!root.dataset.urlDiagnosticoComunicacao) return;
        getJson(root.dataset.urlDiagnosticoComunicacao)
          .then(function (data) { renderDiagnostico(data); })
          .catch(function () { renderDiagnostico(null); });
      }
      function buscarHistorico() {
        var boxAtivas = $('pm-pdv-admin-mensagens');
        var boxHist = $('pm-pdv-admin-mensagens-historico');
        if (!root.dataset.urlMensagensHistorico) return;
        getJson(root.dataset.urlMensagensHistorico).then(function (data) {
          servidorEm = data.servidor_em || null;
          var lista = (data && data.mensagens) || [];
          var agora = servidorEm ? new Date(String(servidorEm).replace(' ', 'T')) : new Date();
          function ativa(m) {
            return m.expira_em && new Date(String(m.expira_em).replace(' ', 'T')) > agora;
          }
          var ativas = lista.filter(ativa);
          if (boxAtivas) {
            boxAtivas.innerHTML = ativas.length
              ? ativas.map(function (m) { return linhaMensagem(m, true); }).join('')
              : '<p class="pm-pdv-muted">Nenhuma chamada ou mensagem ativa.</p>';
            ligarConfirmar(boxAtivas);
          }
          if (boxHist) {
            boxHist.innerHTML = lista.length
              ? lista.map(function (m) { return linhaMensagem(m, ativa(m)); }).join('')
              : '<p class="pm-pdv-muted">Nenhuma mensagem ou chamada registrada ainda.</p>';
            ligarConfirmar(boxHist);
          }
          var navLink = root.querySelector('a[href="#pm-pdv-admin-comunicacao"]');
          if (navLink) {
            navLink.textContent = 'Mensagens e chamadas' +
              (ativas.length ? ' (' + ativas.length + ' ativa' + (ativas.length > 1 ? 's' : '') + ')' : '');
          }
        }).catch(function (err) {
          var msg = '<p class="pm-pdv-muted">Mensagens indisponíveis: ' + esc(err.message) + '</p>';
          if (boxAtivas) boxAtivas.innerHTML = msg;
          if (boxHist) boxHist.innerHTML = msg;
        });
      }
      function buscarPendentes() {
        if (!banner || !root.dataset.urlMensagens) return;
        getJson(root.dataset.urlMensagens).then(function (data) {
          var lista = (data && data.mensagens) || [];
          atual = lista.filter(function (m) {
            return m.tipo === 'emergencia_caixa' || m.categoria === 'emergencia';
          })[0] || null;
          if (!atual) { banner.hidden = true; return; }
          $('pm-pdv-admin-emergencia-titulo').textContent = (atual.titulo || 'EMERGÊNCIA') + ' — ';
          $('pm-pdv-admin-emergencia-texto').textContent = atual.texto || '';
          $('pm-pdv-admin-emergencia-meta').textContent =
            'Confirme a ciência; o registro fica no histórico.';
          banner.hidden = false;
        }).catch(function () { /* histórico mostra o erro; banner é reforço */ });
      }
      var btnEmerg = $('pm-pdv-admin-emergencia-confirmar');
      if (btnEmerg) btnEmerg.addEventListener('click', function () {
        if (!atual) return;
        var url = root.dataset.urlMensagemConfirmar || root.dataset.urlMensagemAcao;
        if (!url) return;
        postJson(url, root.dataset.urlMensagemConfirmar
          ? { mensagem_id: atual.id }
          : { mensagem_id: atual.id, acao: 'confirmada', contexto: 'pdv' })
          .then(function () {
            banner.hidden = true; atual = null;
            feedback('Emergência confirmada; registro no histórico.', 'ok');
            buscarHistorico(); buscarPendentes();
          })
          .catch(function (err) { feedback('Não foi possível confirmar: ' + err.message, 'err'); });
      });
      // Destinos nomeados p/ enviar (caixas/terminais da base).
      if (root.dataset.urlMensagensDestinos) {
        getJson(root.dataset.urlMensagensDestinos).then(function (data) {
          var sel = $('pm-pdv-msg-destino');
          if (!sel) return;
          (data.caixas || []).forEach(function (cx) {
            var o = document.createElement('option');
            o.value = 'caixa:' + cx.id; o.textContent = 'Caixa: ' + cx.nome;
            sel.appendChild(o);
          });
          (data.terminais || []).forEach(function (t) {
            var o = document.createElement('option');
            o.value = 'terminal:' + t.id; o.textContent = 'Terminal: ' + t.nome;
            sel.appendChild(o);
          });
        }).catch(function () { /* destinos gerais continuam valendo */ });
      }
      var btnEnviar = $('pm-pdv-msg-enviar');
      if (btnEnviar) btnEnviar.addEventListener('click', function () {
        var texto = (($('pm-pdv-msg-texto') || {}).value || '').trim();
        if (!texto) { feedback('Informe o texto da mensagem.', 'err'); return; }
        btnEnviar.disabled = true;
        postJson(root.dataset.urlMensagemEnviar, {
          destino: ($('pm-pdv-msg-destino') || {}).value || 'grupo_pdv',
          titulo: (($('pm-pdv-msg-titulo') || {}).value || '').trim(),
          texto: texto
        }).then(function () {
          $('pm-pdv-msg-texto').value = '';
          feedback('Mensagem enviada; ela aparece nas ativas e no histórico abaixo.', 'ok');
          buscarHistorico();
        }).catch(function (err) {
          feedback('Não foi possível enviar: ' + err.message, 'err');
        }).then(function () { btnEnviar.disabled = false; });
      });
      buscarHistorico();
      buscarPendentes();
      buscarDiagnostico();
      setInterval(function () {
        if (document.hidden) return;
        buscarHistorico(); buscarPendentes();
      }, 15000);
    })();
    return;
  }

  // ==================================================================
  // CAIXA
  // ==================================================================
  var estado = dados.estado || {};
  var config = configDe(estado);
  var turno = estado.turno_aberto || null;
  var formas = normalizarFormas(estado.formas_pagamento, config);
  var itens = [];            // {produto_id, descricao, quantidade, preco_centavos, desconto_centavos}
  var itensCancelados = [];  // registro local (motivo) da venda em curso
  var cliente = null;        // {id, nome}
  var ultimasVendas = Array.isArray(dados.vendas_turno) ? dados.vendas_turno : [];
  var vendaUuid = uuid();    // um UUID por venda (preparação offline)
  var origem = null;         // {tipo:'pedido'|'os', id, codigo, desconto_centavos} quando importado

  // ==================================================================
  // PDV OFFLINE (v1.1.0) — cache local + fila persistente + sync
  // Cache (produtos/clientes/config/formas/caixa/terminal/operador)
  // e fila de operações vivem em IndexedDB (sobrevive a fechar/
  // recarregar); localStorage só como reserva se IndexedDB faltar.
  // Operações: abertura, venda, movimentação, cancelamento e
  // fechamento, sempre com UUID — o Painel aplica pela rota online
  // equivalente (pdv/sync), idempotente, resultado por operação.
  // REGRA DO FIADO OFFLINE: BLOQUEADO. Limite/termômetro do cache
  // podem estar desatualizados; fiado só online, com saldo real.
  // ==================================================================
  var conexaoOk = !dados.erro_painel;
  var cacheOffline = null;   // pdv/cache guardado (kv 'cache')
  var sessaoLocal = null;    // última sessão conhecida (kv 'sessao')
  var filaOps = [];          // operações da fila (store 'fila')
  var ultimaSync = null;     // ISO da última sincronização ok
  var erroSync = '';
  var sincronizando = false;
  var seqOffline = 0;
  var pingsDesdeCache = 0;
  var ultimaVerificacaoCache = 0;
  var baixandoCache = null;  // Promise em andamento (nunca sobrepor)
  var erroCache = '';        // causa exata da ultima falha (barra/log)
  var ultimaTentativaCache = 0;
  // Configuracoes locais do terminal (v1.6.0): vem do instalador
  // (parametros na URL) e ficam gravadas neste aparelho.
  var configLocal = lsLer('config_local', {}) || {};
  (function () {
    var q = new URLSearchParams(window.location.search);
    var mudou = false;
    if (q.get('pm_impressora')) { configLocal.impressora_padrao = q.get('pm_impressora'); mudou = true; }
    if (q.get('pm_impressao_silenciosa')) { configLocal.impressao_silenciosa = q.get('pm_impressao_silenciosa') === '1'; mudou = true; }
    if (q.get('pm_cache_minutos')) { configLocal.cache_atualizacao_minutos = parseInt(q.get('pm_cache_minutos'), 10) || 15; mudou = true; }
    if (mudou) lsGravar('config_local', configLocal);
  })();
  function cacheMinutos() {
    var m = parseInt(configLocal.cache_atualizacao_minutos || config.cache_atualizacao_minutos || 15, 10);
    return isNaN(m) ? 15 : Math.max(1, Math.min(1440, m));
  }
  // Logs locais do caixa (v1.6.0): anel de ate 500 eventos neste
  // aparelho (localStorage), sem senha/dado sensivel; exportavel.
  function logLocal(tipo, mensagem) {
    try {
      var logs = lsLer('logs_locais', []) || [];
      logs.push({ em: new Date().toISOString(), tipo: tipo, mensagem: String(mensagem || '').slice(0, 300),
        usuario: usuario.usuario_nome || null });
      if (logs.length > 500) logs = logs.slice(logs.length - 500);
      lsGravar('logs_locais', logs);
    } catch (e) {}
  }
  function abrirLogsLocais() {
    var logs = lsLer('logs_locais', []) || [];
    var linhas = logs.slice().reverse().slice(0, 100).map(function (l) {
      return '<div class="pm-pdv-venda-linha"><span>' + esc(new Date(l.em).toLocaleString('pt-BR')) +
        ' · <strong>' + esc(l.tipo) + '</strong> ' + esc(l.mensagem) + '</span></div>';
    }).join('');
    abrirModal('Logs locais deste aparelho',
      '<p class="pm-pdv-muted">' + logs.length + ' evento(s) guardado(s) neste aparelho (máx. 500, sem senha). ' +
      'Impressora: ' + esc(configLocal.impressora_padrao || config.impressora_padrao || 'padrão do sistema') +
      ' · impressão silenciosa: ' + ((configLocal.impressao_silenciosa || config.impressao_silenciosa) ? 'ligada (lançador)' : 'desligada') + '.</p>' +
      (linhas || '<p class="pm-pdv-muted">Nenhum log ainda.</p>') +
      '<div class="pm-pdv-actions"><button type="button" class="pm-pdv-btn" data-pm-fechar-modal>Voltar</button>' +
      '<button type="button" class="pm-pdv-btn pm-pdv-btn-primary" data-exportar-logs>Exportar logs (.txt)</button></div>');
    var btn = document.querySelector('[data-exportar-logs]');
    if (btn) btn.addEventListener('click', function () {
      var texto = logs.map(function (l) { return l.em + ' [' + l.tipo + '] ' + l.mensagem; }).join('\n');
      var a = document.createElement('a');
      a.href = URL.createObjectURL(new Blob([texto], { type: 'text/plain' }));
      a.download = 'pdv-logs-locais.txt'; a.click();
      setTimeout(function () { URL.revokeObjectURL(a.href); }, 2000);
    });
  }

  function offlineAtivo() { return boolDe(config.offline_ativo, true); }
  function estaOffline() { return !navigator.onLine || conexaoOk === false; }
  function turnoAbertoLocal() { return !!(turno && (turno.id || turno.uuid)); }
  // Caixa automático das configurações (3.2.4): número/nome do
  // terminal vinculado ou da configuração — nunca campo editável.
  function caixaAutomatico() {
    var t = estado.terminal || {};
    var cx = estado.caixa || null;
    if (!cx && t.caixa_id && Array.isArray(estado.caixas)) {
      cx = estado.caixas.filter(function (c) { return Number(c.id) === Number(t.caixa_id); })[0] || null;
    }
    if (!cx && Array.isArray(estado.caixas) && estado.caixas.length === 1) cx = estado.caixas[0];
    var el = $('pm-pdv-caixa-auto');
    return {
      id: (cx && cx.id) || t.caixa_id || (el && Number(el.dataset.caixaId)) || null,
      numero: String((turno && turno.caixa_numero) || (cx && cx.numero) || t.caixa_numero ||
        config.caixa_numero || estado.caixa_numero || (el && el.dataset.caixaNumero) || ''),
      nome: (turno && turno.caixa_nome) || (cx && cx.nome) || t.caixa_nome ||
        (el && el.dataset.caixaNome) || ''
    };
  }
  function rotuloCaixaAuto() {
    var c = caixaAutomatico();
    if (!c.numero && !c.nome) return 'Definido nas configurações ao abrir';
    return (c.numero ? 'Nº ' + c.numero : '') + (c.nome ? (c.numero ? ' — ' : '') + c.nome : '');
  }
  function atualizarCaixaAuto() {
    var el = $('pm-pdv-caixa-auto-texto');
    if (el) el.textContent = rotuloCaixaAuto();
  }
  function normalizarTexto(s) {
    return String(s == null ? '' : s).toLowerCase()
      .normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  }
  function horaDe(iso) {
    if (!iso) return '';
    var d = new Date(iso);
    return isNaN(d.getTime()) ? '' : d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
  }

  // ---- IndexedDB (kv + fila), reserva em localStorage ----
  var idbPromise = null;
  function idb() {
    if (!window.indexedDB) return Promise.reject(new Error('sem IndexedDB'));
    if (!idbPromise) {
      idbPromise = new Promise(function (resolve, reject) {
        var req = indexedDB.open('pm-pdv-offline', 1);
        req.onupgradeneeded = function () {
          var db = req.result;
          if (!db.objectStoreNames.contains('kv')) db.createObjectStore('kv', { keyPath: 'chave' });
          if (!db.objectStoreNames.contains('fila')) db.createObjectStore('fila', { keyPath: 'uuid' });
        };
        req.onsuccess = function () { resolve(req.result); };
        req.onerror = function () { reject(req.error || new Error('IndexedDB indisponível')); };
      });
    }
    return idbPromise;
  }
  function idbOp(store, modo, fn) {
    return idb().then(function (db) {
      return new Promise(function (resolve, reject) {
        var tx = db.transaction(store, modo);
        var req = fn(tx.objectStore(store));
        var resultado;
        if (req) req.onsuccess = function () { resultado = req.result; };
        tx.oncomplete = function () { resolve(resultado); };
        tx.onerror = function () { reject(tx.error || new Error('falha no IndexedDB')); };
      });
    });
  }
  function lsLer(chave, padrao) {
    try {
      var v = window.localStorage.getItem('pm_pdv_offline_' + chave);
      return v ? JSON.parse(v) : padrao;
    } catch (e) { return padrao; }
  }
  function lsGravar(chave, valor) {
    try { window.localStorage.setItem('pm_pdv_offline_' + chave, JSON.stringify(valor)); } catch (e) {}
  }
  function kvGet(chave) {
    return idbOp('kv', 'readonly', function (st) { return st.get(chave); })
      .then(function (row) { return row ? row.valor : lsLer('kv_' + chave, null); })
      .catch(function () { return lsLer('kv_' + chave, null); });
  }
  // Devolve onde gravou: 'indexeddb' | 'localstorage' | null.
  // Antes a falha de gravacao era engolida e a barra dizia
  // "atualizado" sem nada guardado neste aparelho.
  function kvSet(chave, valor) {
    return idbOp('kv', 'readwrite', function (st) { return st.put({ chave: chave, valor: valor }); })
      .then(function () {
        // Espelho leve so p/ valores pequenos; o cache inteiro no
        // localStorage estoura a cota e nao serve de reserva util.
        if (chave !== 'cache') lsGravar('kv_' + chave, valor);
        return 'indexeddb';
      })
      .catch(function () {
        try {
          window.localStorage.setItem('pm_pdv_offline_kv_' + chave, JSON.stringify(valor));
          return 'localstorage';
        } catch (e) { return null; }
      });
  }
  function filaCarregar() {
    return idbOp('fila', 'readonly', function (st) { return st.getAll(); })
      .then(function (ops) { return Array.isArray(ops) && ops.length ? ops : lsLer('fila', []); })
      .catch(function () { return lsLer('fila', []); });
  }
  function filaGravar(op) {
    lsGravar('fila', filaOps);
    return idbOp('fila', 'readwrite', function (st) { return st.put(op); }).catch(function () {});
  }
  function filaApagar(uuidOp) {
    lsGravar('fila', filaOps);
    return idbOp('fila', 'readwrite', function (st) { return st.delete(uuidOp); }).catch(function () {});
  }
  function filaPendentes() {
    return filaOps.filter(function (op) { return op.estado === 'pendente' || op.estado === 'erro'; });
  }
  function filaConflitos() {
    return filaOps.filter(function (op) { return op.estado === 'conflito'; });
  }
  function salvarSessaoLocal() {
    sessaoLocal = {
      usuario: usuario,
      config: config,
      caixas: estado.caixas || [],
      terminal: estado.terminal || null,
      turno: turno || null,
      vendas_locais: ultimasVendas.filter(function (v) { return v.offline; }),
      salvo_em: new Date().toISOString()
    };
    kvSet('sessao', sessaoLocal);
  }
  // Venda em curso neste aparelho (3.2.4): atualizar a página mantém
  // itens/cliente/origem/desconto/pagamentos do MESMO turno e com o
  // MESMO UUID (finalizar depois não duplica). Limpa ao finalizar/
  // cancelar/fechar; turno diferente descarta.
  var vendaLocalPronta = false;
  function chaveTurnoLocal() {
    return turno ? String(turno.id || turno.uuid || '') : '';
  }
  function salvarVendaLocal() {
    if (!vendaLocalPronta) return;
    if (!turnoAbertoLocal() || (!itens.length && !cliente && !origem)) {
      lsGravar('venda_em_curso', null); return;
    }
    lsGravar('venda_em_curso', {
      turno: chaveTurnoLocal(), usuario_id: usuario.usuario_id || null,
      venda_uuid: vendaUuid, itens: itens, itens_cancelados: itensCancelados,
      cliente: cliente, origem: origem,
      desconto_total: ($('pm-pdv-desconto-total') || {}).value || '',
      pagamentos: pagamentosAtuais()
    });
  }
  function restaurarVendaLocal() {
    var v = lsLer('venda_em_curso', null);
    vendaLocalPronta = true;
    if (!v || !turnoAbertoLocal() || String(v.turno || '') !== chaveTurnoLocal() ||
        (v.usuario_id && usuario.usuario_id && Number(v.usuario_id) !== Number(usuario.usuario_id)) ||
        !Array.isArray(v.itens) || !v.itens.length) {
      if (v && turnoAbertoLocal() && String(v.turno || '') !== chaveTurnoLocal()) {
        lsGravar('venda_em_curso', null);
      }
      return;
    }
    itens = v.itens; itensCancelados = Array.isArray(v.itens_cancelados) ? v.itens_cancelados : [];
    origem = v.origem || null;
    if (v.venda_uuid) vendaUuid = v.venda_uuid;
    if (v.desconto_total) $('pm-pdv-desconto-total').value = v.desconto_total;
    if (v.cliente && v.cliente.id) selecionarCliente(v.cliente);
    (v.pagamentos || []).forEach(function (pg) {
      var input = document.querySelector('#pm-pdv-pagamentos [data-forma="' + pg.forma + '"]');
      if (input && pg.valor_centavos) input.value = formatarCentavos(pg.valor_centavos);
      if (pg.forma === 'dinheiro' && pg.recebido_centavos) {
        var rec = $('pm-pdv-recebido-dinheiro');
        if (rec) rec.value = formatarCentavos(pg.recebido_centavos);
      }
    });
    renderItens(); recalcular();
    feedback('Venda em curso restaurada neste aparelho (' + itens.length + ' item(ns)).', 'ok');
  }
  function enfileirar(tipo, payload, uuidOp) {
    var seq = Date.now();
    if (seq <= seqOffline) seq = seqOffline + 1;
    seqOffline = seq;
    var op = {
      uuid: uuidOp || payload.uuid || uuid(),
      tipo: tipo,
      payload: payload,
      criado_em_local: payload.criado_em_local || new Date().toISOString(),
      seq: seq,
      estado: 'pendente',
      motivo: null,
      terminal_id: (estado.terminal && estado.terminal.id) || (turno && turno.terminal_id) || null,
      caixa_id: (turno && turno.caixa_id) || (estado.terminal && estado.terminal.caixa_id) || null
    };
    filaOps.push(op);
    filaOps.sort(function (a, b) { return a.seq - b.seq; });
    salvarSessaoLocal();
    if (typeof sbAtualizar === 'function') sbAtualizar();
    return filaGravar(op).then(function () { return op; });
  }

  // ---- Cache offline: baixar quando online, buscar local offline ----
  // Baixa o banco local (produtos/clientes) p/ IndexedDB.
  // v1.6.31 — por que nao baixava: (1) timeout de 30s no controller
  // p/ rota que pagina ate 40 chamadas na APIv2; (2) falha engolida
  // em silencio (barra so dizia "sem cache"); (3) gate por
  // conexaoOk: se o estado inicial falhava, nem tentava; (4) ping
  // de 30s disparava downloads sobrepostos sem trava. Agora: tenta
  // sempre que ha rede do aparelho, uma vez por vez, com erro
  // preciso na barra/log e botao Baixar banco local (manual).
  function baixarCache(manual) {
    if (baixandoCache) return baixandoCache;
    function recusar(motivo) {
      erroCache = motivo;
      ultimaTentativaCache = Date.now();
      logLocal('cache', 'Banco local NÃO atualizado: ' + motivo);
      if (manual) feedback('Banco local não baixou: ' + motivo, 'err');
      if (typeof sbAtualizar === 'function') sbAtualizar();
      return Promise.resolve(null);
    }
    if (!root.dataset.urlCache) return recusar('tela sem rota do banco local (data-url-cache ausente); reimplante o PDV pelo Painel.');
    if (!offlineAtivo()) return recusar('modo offline desativado na configuração do PDV (Extras → Configurações do Painel → PDV → Offline).');
    if (!navigator.onLine) return recusar('sem rede neste aparelho agora; baixa sozinho ao reconectar.');
    ultimaTentativaCache = Date.now();
    if (typeof sbAtualizar === 'function') sbAtualizar();
    baixandoCache = getJson(root.dataset.urlCache, 150000).then(function (data) {
      if (!data || !Array.isArray(data.produtos) || !Array.isArray(data.clientes)) {
        throw new Error('a base respondeu sem as listas de produtos/clientes do banco local (Core/PDV desatualizados?). Atualize e reimplante o PDV.');
      }
      return kvSet('cache', data).then(function (onde) {
        if (!onde) {
          throw new Error('baixou ' + data.produtos.length + ' produtos e ' + data.clientes.length +
            ' clientes, mas NÃO gravou neste aparelho: IndexedDB bloqueado/sem espaço no perfil do aplicativo e localStorage cheio. Feche outras abas do caixa, libere espaço e tente Baixar banco local de novo.');
        }
        cacheOffline = data;
        ultimaVerificacaoCache = Date.now();
        erroCache = '';
        conexaoOk = true;
        logLocal('cache', 'Banco local atualizado: ' + data.produtos.length + ' produtos, ' +
          data.clientes.length + ' clientes (gravado em ' + (onde === 'indexeddb' ? 'IndexedDB' : 'localStorage (reserva)') + ').');
        if (manual) feedback('Banco local atualizado: ' + data.produtos.length + ' produtos e ' +
          data.clientes.length + ' clientes, às ' + horaDe(data.gerado_em || new Date().toISOString()) + '.', 'ok');
        return data;
      });
    }).catch(function (err) {
      var motivo = (err && err.message) || 'falha desconhecida ao baixar o banco local.';
      if (err && err.code && motivo.indexOf(err.code) < 0) motivo += ' (código ' + err.code + (err.status ? ', HTTP ' + err.status : '') + ')';
      erroCache = motivo;
      if (err && err.rede) conexaoOk = false;
      logLocal('cache', 'Banco local NÃO atualizado: ' + motivo);
      if (manual) feedback('Banco local não baixou: ' + motivo, 'err');
      return null;
    }).finally(function () {
      baixandoCache = null;
      if (typeof sbAtualizar === 'function') sbAtualizar();
    });
    return baixandoCache;
  }
  function buscarProdutosCache(termo) {
    var lista = (cacheOffline && cacheOffline.produtos) || [];
    var t = normalizarTexto(termo);
    var achados = lista.filter(function (p) {
      return normalizarTexto(p.descricao).indexOf(t) >= 0 ||
        String(p.codigo || '') === termo || String(p.ean || '') === termo ||
        String(p.id) === termo || normalizarTexto(p.codigo).indexOf(t) >= 0;
    }).slice(0, 30).map(produtoNormalizado);
    resultadosBusca = achados;
    $('pm-pdv-busca-info').textContent = achados.length
      ? achados.length + ' produto(s) encontrado(s).'
      : 'Nenhum produto no cache offline para "' + termo + '".';
    renderResultadosProdutos(true);
    return Promise.resolve(achados);
  }
  function buscarClientesCache(termo) {
    var lista = (cacheOffline && cacheOffline.clientes) || [];
    var t = normalizarTexto(termo);
    return lista.filter(function (c) {
      return normalizarTexto(c.nome).indexOf(t) >= 0 ||
        String(c.documento || '').indexOf(termo) >= 0 ||
        String(c.telefone || '').indexOf(termo) >= 0;
    }).slice(0, 30);
  }

  // ---- Sincronização da fila (online/polling/botão) ----
  function sincronizar(manual) {
    if (sincronizando) return Promise.resolve();
    var pendentes = filaPendentes();
    if (!pendentes.length) {
      if (manual) feedback(filaConflitos().length
        ? 'Nada pendente para enviar; há ' + filaConflitos().length + ' conflito(s) aguardando o administrador (Retaguarda → Sincronização offline).'
        : 'Fila vazia: tudo sincronizado.', filaConflitos().length ? 'warn' : 'ok');
      if (typeof sbAtualizar === 'function') sbAtualizar();
      return Promise.resolve();
    }
    if (!navigator.onLine) {
      erroSync = 'sem rede';
      if (manual) feedback('Sem rede: ' + pendentes.length + ' operação(ões) continuam na fila deste aparelho.', 'warn');
      if (typeof sbAtualizar === 'function') sbAtualizar();
      return Promise.resolve();
    }
    sincronizando = true;
    erroSync = '';
    if (typeof sbAtualizar === 'function') sbAtualizar();
    // GET estado primeiro: confirma conexão e renova o CSRF (a tela
    // pode ter vindo do cache do service worker, com CSRF antigo).
    return getJson(root.dataset.urlEstado).then(function () {
      conexaoOk = true;
      return postJson(root.dataset.urlSync, {
        operacoes: pendentes.map(function (op) {
          return {
            uuid: op.uuid, tipo: op.tipo, payload: op.payload,
            criado_em_local: op.criado_em_local,
            dispositivo: navigator.userAgent || '',
            terminal_id: op.terminal_id, caixa_id: op.caixa_id
          };
        }),
        dispositivo: navigator.userAgent || '',
        terminal_id: (estado.terminal && estado.terminal.id) || null,
        caixa_id: (turno && turno.caixa_id) || null
      });
    }).then(function (data) {
      var aplicados = 0, conflitos = 0, erros = 0;
      (data.resultados || []).forEach(function (r) {
        var op = filaOps.filter(function (o) { return o.uuid === r.uuid; })[0];
        if (!op) return;
        if (r.estado === 'aplicado' || r.estado === 'descartado') {
          aplicados++;
          filaOps = filaOps.filter(function (o) { return o.uuid !== r.uuid; });
          filaApagar(r.uuid);
          if (op.tipo === 'abertura' && turno && turno.uuid === r.uuid &&
              r.resultado && (r.resultado.turno || r.resultado.id)) {
            turno = r.resultado.turno || r.resultado;
          }
          if (op.tipo === 'venda') {
            ultimasVendas.forEach(function (v) {
              if (v.uuid === r.uuid) {
                v.offline = false; v.status = 'finalizada';
                if (r.resultado) v.venda_base_id = r.resultado.venda_base_id || v.venda_base_id;
              }
            });
          }
        } else if (r.estado === 'conflito') {
          conflitos++;
          op.estado = 'conflito'; op.motivo = r.motivo || 'Conflito na sincronização.';
          filaGravar(op);
          ultimasVendas.forEach(function (v) {
            if (v.uuid === r.uuid) { v.status = 'conflito'; v.motivo_conflito = op.motivo; }
          });
        } else {
          erros++;
          op.estado = 'erro'; op.motivo = r.motivo || 'Erro ao sincronizar; tenta de novo.';
          filaGravar(op);
        }
      });
      ultimaSync = data.sincronizado_em || new Date().toISOString();
      kvSet('ultima_sync', ultimaSync);
      salvarSessaoLocal();
      renderVendas();
      if (aplicados || conflitos || erros || manual) {
        feedback('Sincronização: ' + aplicados + ' aplicada(s)' +
          (conflitos ? ', ' + conflitos + ' em conflito (administrador resolve na Retaguarda)' : '') +
          (erros ? ', ' + erros + ' com erro (nova tentativa automática)' : '') + '.',
          conflitos || erros ? 'warn' : 'ok');
      }
      return getJson(root.dataset.urlEstado).then(aplicarEstado)
        .then(carregarVendas).then(baixarCache).catch(function () {});
    }).catch(function (err) {
      conexaoOk = false;
      erroSync = err.message || 'falha de conexão';
      if (manual) feedback('Não sincronizou (' + erroSync + '). A fila continua guardada neste aparelho.', 'err');
    }).finally(function () {
      sincronizando = false;
      if (typeof sbAtualizar === 'function') sbAtualizar();
    });
  }

  // Cancelar venda offline ainda não sincronizada: sai da fila e
  // nunca é enviada (motivo fica no histórico local). Em conflito,
  // só o administrador descarta (Retaguarda).
  function cancelarVendaOffline(uuidVenda, motivo) {
    var op = filaOps.filter(function (o) { return o.uuid === uuidVenda && o.tipo === 'venda'; })[0];
    if (!op) { feedback('Venda offline não está mais na fila.', 'warn'); return Promise.resolve(false); }
    if (op.estado === 'conflito') {
      feedback('Esta venda está em conflito de sincronização: o administrador resolve/descarta na Retaguarda.', 'warn');
      return Promise.resolve(false);
    }
    filaOps = filaOps.filter(function (o) { return o.uuid !== uuidVenda; });
    ultimasVendas = ultimasVendas.filter(function (v) { return v.uuid !== uuidVenda; });
    return filaApagar(uuidVenda).then(function () {
      return kvGet('canceladas_locais');
    }).then(function (hist) {
      hist = Array.isArray(hist) ? hist : [];
      hist.push({ uuid: uuidVenda, motivo: motivo || '', em: new Date().toISOString(),
                  total_centavos: (op.payload && op.payload.total_centavos) || 0 });
      kvSet('canceladas_locais', hist.slice(-100));
      salvarSessaoLocal();
      renderVendas();
      if (typeof sbAtualizar === 'function') sbAtualizar();
      feedback('Venda offline cancelada antes de sincronizar (' + (motivo || 'sem motivo') + '); nada será enviado.', 'warn');
      return true;
    });
  }

  function rotuloOp(op) {
    var p = op.payload || {};
    if (op.tipo === 'venda') return 'Venda ' + brl(p.total_centavos || 0) + (p.cliente_nome ? ' · ' + p.cliente_nome : '');
    if (op.tipo === 'abertura') return 'Abertura de caixa (' + (p.caixa_nome || 'Caixa') + ')';
    if (op.tipo === 'fechamento') return 'Fechamento de caixa';
    if (op.tipo === 'movimentacao') return (p.tipo === 'sangria' ? 'Sangria ' : 'Suprimento ') + brl(p.valor_centavos || 0);
    if (op.tipo === 'cancelamento') return 'Cancelamento de venda';
    return op.tipo;
  }
  function abrirFila() {
    var linhas = filaOps.length ? filaOps.map(function (op) {
      var selo = op.estado === 'conflito' ? '<span class="pm-pdv-badge pm-pdv-badge-err">conflito</span>'
        : op.estado === 'erro' ? '<span class="pm-pdv-badge pm-pdv-badge-warn">erro — tenta de novo</span>'
        : '<span class="pm-pdv-badge pm-pdv-badge-warn">aguardando envio</span>';
      return '<div class="pm-pdv-venda-linha"><div><strong>' + esc(rotuloOp(op)) + '</strong> ' + selo +
        '<br /><span class="pm-pdv-muted">' + esc(horaDe(op.criado_em_local)) + ' · ' + esc(op.uuid) +
        (op.motivo ? '<br />' + esc(op.motivo) : '') + '</span></div>' +
        (op.tipo === 'venda' && op.estado !== 'conflito'
          ? '<button type="button" class="pm-pdv-btn pm-pdv-btn-outline pm-pdv-btn-danger" data-cancelar-offline="' + esc(op.uuid) + '">Cancelar venda</button>'
          : '') + '</div>';
    }).join('') : '<p class="pm-pdv-muted">Fila vazia: nenhuma operação aguardando sincronização.</p>';
    abrirModal('Fila offline / sincronização',
      '<p class="pm-pdv-muted">' + (estaOffline() ? 'Você está OFFLINE. ' : 'Online. ') +
      (cacheOffline
        ? 'Banco local de ' + esc(horaDe(cacheOffline.gerado_em) || '—') + ': ' +
          (cacheOffline.produtos || []).length + ' produtos, ' + (cacheOffline.clientes || []).length + ' clientes. '
        : 'Sem banco local neste aparelho. ') +
      (erroCache ? '<strong>Última tentativa falhou:</strong> ' + esc(erroCache) + ' ' : '') +
      (ultimaSync ? ' · última sincronização às ' + esc(horaDe(ultimaSync)) : '') +
      '.</p>' +
      linhas +
      '<div class="pm-pdv-actions"><button type="button" class="pm-pdv-btn" data-pm-fechar-modal>Voltar</button>' +
      '<button type="button" class="pm-pdv-btn" data-baixar-cache>Baixar banco local agora</button>' +
      '<button type="button" class="pm-pdv-btn pm-pdv-btn-primary" data-sync-agora>Sincronizar agora</button></div>');
  }

  function atualizarInfoOffline() {
    // v1.5.0: este aviso mora na BARRA DE STATUS (rodapé), nunca na
    // área de pagamento/itens. Texto curto + detalhe no title.
    var el = $('pm-pdv-offline-info');
    var fiadoInput = document.querySelector('#pm-pdv-pagamentos [data-forma="fiado"]');
    if (fiadoInput) {
      fiadoInput.disabled = estaOffline();
      fiadoInput.title = estaOffline() ? 'Fiado/Pagar Depois bloqueado offline (limite pode estar desatualizado)' : '';
    }
    if (!el) return;
    if (!offlineAtivo()) {
      el.textContent = 'Offline desativado';
      el.title = 'Modo offline desativado na configuração do PDV.';
      return;
    }
    if (estaOffline()) {
      el.textContent = 'OFFLINE · cache ' + (horaDe(cacheOffline && cacheOffline.gerado_em) || '—') + ' · fiado bloqueado';
      el.title = 'Vendendo pelo cache local (preços/estoque podem ter mudado). Fiado/Pagar Depois bloqueado offline. As vendas ficam na fila deste aparelho e sincronizam ao reconectar.';
    } else if (filaOps.length) {
      el.textContent = filaPendentes().length + ' aguardando sincronização' +
        (filaConflitos().length ? ' · ' + filaConflitos().length + ' em conflito' : '');
      el.title = 'Operações offline aguardando sincronização' +
        (filaConflitos().length ? '; conflitos são resolvidos pelo administrador.' : '.');
    } else if (baixandoCache) {
      el.textContent = 'Baixando banco local…';
      el.title = 'Baixando produtos/clientes para o IndexedDB deste aparelho.';
    } else if (erroCache) {
      el.textContent = 'Banco local: erro ao baixar';
      el.title = erroCache;
    } else {
      el.textContent = cacheOffline
        ? 'Cache atualizado ' + (horaDe(cacheOffline.gerado_em) || '—') : 'Sem banco local';
      el.title = cacheOffline
        ? 'Cache offline atualizado: se a conexão cair, o caixa continua vendendo (fiado bloqueado offline).'
        : 'Nenhum banco local guardado: use Baixar banco local na barra de status.';
    }
  }

  function registrarServiceWorker() {
    // Só no caixa direto (pdv/caixa): escopo pdv/ controla a tela
    // standalone p/ abrir offline. Na tela normal o offline vale
    // com a aba já aberta (cache+fila em IndexedDB).
    if (!standalone || !('serviceWorker' in navigator) || !root.dataset.urlSw) return;
    navigator.serviceWorker.register(root.dataset.urlSw, { scope: root.dataset.urlSwScope })
      .catch(function (err) {
        if (window.console) console.warn('Service worker do PDV não registrado:', err && err.message);
        erroSync = 'service worker não registrado (abrir offline pode falhar)';
        if (typeof sbAtualizar === 'function') sbAtualizar();
      });
  }

  function iniciarOffline() {
    return Promise.all([kvGet('cache'), kvGet('sessao'), kvGet('ultima_sync'), filaCarregar()])
      .then(function (vals) {
        cacheOffline = vals[0] || null;
        sessaoLocal = vals[1] || null;
        ultimaSync = vals[2] || null;
        filaOps = (Array.isArray(vals[3]) ? vals[3] : [])
          .sort(function (a, b) { return (a.seq || 0) - (b.seq || 0); });
        filaOps.forEach(function (op) { if ((op.seq || 0) > seqOffline) seqOffline = op.seq; });
        var servidorFalhou = !!dados.erro_painel || estaOffline();
        if (servidorFalhou && (cacheOffline || sessaoLocal)) {
          // Abertura offline: estado vem do cache/sessão guardados.
          if (sessaoLocal && sessaoLocal.usuario && sessaoLocal.usuario.usuario_id) {
            usuario = sessaoLocal.usuario;
          }
          estado = {
            config: (cacheOffline && cacheOffline.config) || (sessaoLocal && sessaoLocal.config) || {},
            formas_pagamento: (cacheOffline && cacheOffline.formas_pagamento) || [],
            caixas: (cacheOffline && cacheOffline.caixas) || (sessaoLocal && sessaoLocal.caixas) || [],
            terminal: (cacheOffline && cacheOffline.terminal) || (sessaoLocal && sessaoLocal.terminal) || null,
            turno_aberto: (sessaoLocal && sessaoLocal.turno) ||
              (cacheOffline && cacheOffline.turno_aberto) || null
          };
          conexaoOk = false;
        }
        // Vendas locais (aguardando/conflito) voltam p/ a lista.
        var locais = (sessaoLocal && sessaoLocal.vendas_locais) || [];
        locais.forEach(function (v) {
          if (!ultimasVendas.some(function (u) { return u.uuid === v.uuid; })) {
            ultimasVendas.unshift(v);
          }
        });
        if (!estado.turno_aberto && sessaoLocal && sessaoLocal.turno &&
            sessaoLocal.turno.uuid && !sessaoLocal.turno.id) {
          turno = sessaoLocal.turno;
        }
        aplicarEstado(estado);
        renderItens();
        restaurarVendaLocal();
        renderVendas();
        registrarServiceWorker();
        if (servidorFalhou && !cacheOffline && !sessaoLocal) {
          feedback('Sem conexão e sem cache neste aparelho: o primeiro acesso ao caixa precisa ser ONLINE (login + download do cache). Conecte-se e abra o caixa uma vez.', 'err');
        } else if (estaOffline()) {
          feedback('Você está offline: vendendo pelo cache local. Fiado bloqueado; a fila sincroniza ao reconectar.', 'warn');
        }
        // Ao abrir o caixa baixa o banco local (mesmo sem turno e
        // mesmo se o estado inicial falhou: baixarCache decide pela
        // rede do aparelho e mostra a causa exata se nao baixar).
        if (navigator.onLine) {
          baixarCache().then(function () {
            if (filaPendentes().length) sincronizar(false);
          });
        } else if (!cacheOffline) {
          erroCache = 'sem rede neste aparelho e sem banco local guardado; conecte-se uma vez para baixar.';
        }
        if (typeof sbAtualizar === 'function') sbAtualizar();
      });
  }


  var buscaEl = $('pm-pdv-busca');
  var resultadosEl = $('pm-pdv-resultados');

  function aplicarEstado(novoEstado) {
    var turnoLocalAntes = turno && turno.uuid && !turno.id ? turno : null;
    estado = novoEstado || {};
    config = configDe(estado);
    turno = estado.turno_aberto || null;
    // Turno aberto offline ainda na fila: o servidor não o conhece,
    // mas ele continua valendo neste aparelho até sincronizar.
    if (!turno && turnoLocalAntes && filaOps.some(function (op) {
      return op.tipo === 'abertura' && op.uuid === turnoLocalAntes.uuid && op.estado !== 'conflito';
    }) && !filaOps.some(function (op) {
      return op.tipo === 'fechamento' && (op.payload || {}).turno_uuid === turnoLocalAntes.uuid;
    })) turno = turnoLocalAntes;
    salvarSessaoLocal();
    atualizarCaixaAuto();
    formas = normalizarFormas(estado.formas_pagamento, config);
    renderTurno();
    renderPagamentos();
    if (typeof atualizarInfoCliente === 'function') atualizarInfoCliente();
    recalcular();
    aplicarAparencia();
  }
  var vendaEstavaVisivel = false;
  function renderTurno() {
    var info = $('pm-pdv-turno-info');
    var abertura = $('pm-pdv-abertura');
    var venda = $('pm-pdv-venda');
    if (turnoAbertoLocal()) {
      info.textContent = (turno.id ? 'Turno #' + turno.id + ' aberto'
          : 'Turno local (offline, aguardando sincronização)') +
        ' · Caixa ' + rotuloCaixaAuto() +
        (turno.malote_numero ? ' · malote ' + turno.malote_numero : '') +
        ' · fundo de troco ' + brl(turno.fundo_troco_centavos || 0) + '.';
      abertura.hidden = true;
      venda.hidden = false;
      carregarFavoritos();
      // Sem mouse: foco inicial na busca só na transição p/ a tela de
      // venda. O ping de 30s (aplicarEstado) NÃO pode roubar o foco
      // de quem está digitando pagamento/cliente/desconto.
      if (buscaEl && !vendaEstavaVisivel) buscaEl.focus();
      vendaEstavaVisivel = true;
    } else {
      vendaEstavaVisivel = false;
      info.textContent = 'Caixa fechado.';
      abertura.hidden = false;
      venda.hidden = true;
      // Caixa fechado (v1.6.15): fecha qualquer superfície de
      // operação que estivesse aberta (cobrança, importação,
      // chamada) — só restam abrir caixa, configurações locais
      // (app local) e sair. O modal genérico só fecha se não for
      // o de configurações locais/logs deste aparelho.
      var cob = $('pm-pdv-cobranca-modal'); if (cob) cob.hidden = true;
      if (typeof fecharLeitor === 'function') fecharLeitor(false);
      var imp = $('pm-pdv-import-modal'); if (imp) imp.hidden = true;
      var cha = $('pm-pdv-chamar-painel'); if (cha) cha.hidden = true;
      if (modal && !modal.hidden && !modal.dataset.pmLocal && !modal.dataset.pmReducaoZ) fecharModal();
    }
    // Classe que esconde operação inteira (faixa, barra de status
    // sem botões, modais/banner) enquanto o caixa está fechado.
    root.classList.toggle('pm-pdv-caixa-fechado', !turnoAbertoLocal());
    if (typeof mostrarAtalhos === 'function' && typeof atalhosVisiveis === 'function' && atalhosVisiveis()) {
      mostrarAtalhos(true); // reavalia chips habilitados (fechado: só F9/F12)
    }
    var btnCfgLocais = $('pm-pdv-btn-config-locais');
    if (btnCfgLocais) {
      var appInstalado = false;
      try {
        appInstalado = window.matchMedia('(display-mode: standalone)').matches
          || navigator.standalone === true;
      } catch (e) {}
      // Configurações locais só no app local (instalador/terminal
      // ou aplicativo instalado); no navegador comum não aparece.
      btnCfgLocais.hidden = !(root.dataset.appLocal === '1' || appInstalado);
    }
    if (typeof sbAtualizar === 'function') sbAtualizar();
    if (typeof atualizarRotuloChamar === 'function') atualizarRotuloChamar();
    var podeFechar = permissao(config, 'fechar');
    $('pm-pdv-btn-fechar-caixa').disabled = !turnoAbertoLocal() || !podeFechar;
    $('pm-pdv-btn-sangria').disabled = !turnoAbertoLocal();
    $('pm-pdv-btn-suprimento').disabled = !turnoAbertoLocal();
  }

  // ---- Modal genérico ----
  var modal = $('pm-pdv-modal');
  var modalCorpo = $('pm-pdv-modal-corpo');
  var modalErro = $('pm-pdv-modal-erro');
  function abrirModal(titulo, html) {
    $('pm-pdv-modal-titulo').textContent = titulo;
    modalErro.hidden = true;
    modalCorpo.innerHTML = html;
    ligarMascarasNumericas(modalCorpo);
    modal.hidden = false;
    var primeiro = modalCorpo.querySelector('input, textarea, select');
    if (primeiro) primeiro.focus();
  }
  var posFechamentoCallback = null; // modal da Redução Z (v1.6.16)
  function fecharModal() {
    modal.hidden = true; modalCorpo.innerHTML = '';
    delete modal.dataset.pmLocal; delete modal.dataset.pmReducaoZ;
    if (posFechamentoCallback) {
      var cb = posFechamentoCallback; posFechamentoCallback = null; cb();
    }
  }
  modal.addEventListener('keydown', function (ev) {
    if (ev.key !== 'Tab' || modal.hidden) return;
    var focaveis = Array.prototype.slice.call(modal.querySelectorAll(
      'input:not([disabled]), textarea:not([disabled]), select:not([disabled]), button:not([disabled])'))
      .filter(function (el) { return el.offsetParent !== null; });
    if (!focaveis.length) return;
    var primeiro = focaveis[0], ultimo = focaveis[focaveis.length - 1];
    if (ev.shiftKey && document.activeElement === primeiro) { ev.preventDefault(); ultimo.focus(); }
    else if (!ev.shiftKey && document.activeElement === ultimo) { ev.preventDefault(); primeiro.focus(); }
  });
  function erroModal(msg) { modalErro.textContent = msg; modalErro.hidden = false; }
  modal.addEventListener('click', function (ev) {
    if (ev.target.closest('[data-sync-agora]')) { fecharModal(); sincronizar(true); return; }
    if (ev.target.closest('[data-baixar-cache]')) { fecharModal(); baixarCache(true); return; }
    var cancOff = ev.target.closest('[data-cancelar-offline]');
    if (cancOff) {
      var uuidCanc = cancOff.dataset.cancelarOffline;
      abrirModal('Cancelar venda offline',
        '<form class="pm-pdv-form" id="pm-pdv-form-cancelar-offline">' +
        '<p class="pm-pdv-muted">A venda ainda não sincronizou: cancelar remove da fila e nada é enviado ao Painel.</p>' +
        '<label>Motivo <input name="motivo" required autocomplete="off" /></label>' +
        '<div class="pm-pdv-actions"><button type="button" class="pm-pdv-btn" data-pm-fechar-modal>Voltar</button>' +
        '<button type="submit" class="pm-pdv-btn pm-pdv-btn-danger">Cancelar venda offline</button></div></form>');
      $('pm-pdv-form-cancelar-offline').addEventListener('submit', function (e2) {
        e2.preventDefault();
        fecharModal();
        cancelarVendaOffline(uuidCanc, e2.target.motivo.value.trim());
      });
      return;
    }
    if (ev.target === modal || ev.target.closest('[data-pm-fechar-modal]')) fecharModal();
  });

  // ---- Abertura de caixa ----
  function abrirCaixaOffline(payload) {
    if (!offlineAtivo()) { feedback('Modo offline desativado na configuração do PDV.', 'err'); return; }
    if (!cacheOffline && !sessaoLocal) {
      feedback('Sem cache neste aparelho: o primeiro acesso ao caixa precisa ser ONLINE (login + download do cache).', 'err');
      return;
    }
    turno = {
      id: null, uuid: payload.uuid, local: true,
      caixa_nome: payload.caixa_nome, caixa_id: payload.caixa_id,
      caixa_numero: payload.caixa_numero || '', malote_numero: payload.malote_numero || '',
      terminal_id: (estado.terminal && estado.terminal.id) || null,
      fundo_troco_centavos: payload.fundo_troco_centavos,
      operador_id: usuario.usuario_id || null,
      aberto_em: new Date().toISOString(), status: 'aberto'
    };
    payload.terminal_id = turno.terminal_id;
    payload.usuario_id = usuario.usuario_id || null;
    payload.criado_em_local = turno.aberto_em;
    enfileirar('abertura', payload, payload.uuid).then(function () {
      aplicarEstado(Object.assign({}, estado, { turno_aberto: turno }));
      feedback('Caixa aberto OFFLINE (' + payload.caixa_nome + '). A abertura sincroniza ao reconectar; fiado bloqueado offline.', 'warn');
      buscaEl.focus();
    });
  }
  // Configurações LOCAIS deste aparelho (v1.6.15, caixa fechado no
  // app local): impressora, impressão silenciosa e cache — gravadas
  // neste navegador/terminal (config_local), sem dados da base nem
  // operação. Opções do Windows (iniciar com o SO, atalho, URL)
  // continuam em dados/Configuracoes-Locais.bat do instalador.
  function abrirConfigLocais() {
    abrirModal('Configurações locais deste aparelho',
      '<form class="pm-pdv-form" id="pm-pdv-form-config-locais">' +
      '' +
      '<label>Impressora do caixa <select name="impressora_padrao">' +
        '<option value="">Padrão do sistema (Windows)</option>' +
        (configLocal.impressora_padrao
          ? '<option value="' + esc(configLocal.impressora_padrao) + '" selected>' + esc(configLocal.impressora_padrao) + '</option>' : '') +
        '<option value="__manual">Outra impressora (digitar o nome exato)…</option></select></label>' +
      '<label data-impressora-manual hidden>Nome exato no Windows <input name="impressora_manual" autocomplete="off" placeholder="Ex.: EPSON TM-T20" /></label>' +
      '<label><input type="checkbox" name="impressao_silenciosa"' +
        (configLocal.impressao_silenciosa ? ' checked' : '') +
        ' /> Impressão silenciosa/automática (aplicada pelo lançador do aplicativo)</label>' +
      // Autopreenchido: valor local ou padrao da central (config).
      '<label>Sincronizar banco local a cada (minutos) <input name="cache_atualizacao_minutos" data-pm-inteiro inputmode="numeric" pattern="[0-9]*" autocomplete="off" value="' +
        esc(configLocal.cache_atualizacao_minutos || config.cache_atualizacao_minutos || 15) + '" /></label>' +
      '<p class="pm-pdv-muted">Padrão das configurações: ' + esc(config.cache_atualizacao_minutos || 15) + ' min · impressão sem confirmação: ' +
        (configLocal.impressao_silenciosa ? '<strong>ativa</strong> (vale na abertura pelo lançador)' : 'desligada') + '.</p>' +
      '<div class="pm-pdv-actions">' +
      '<button type="submit" class="pm-pdv-btn pm-pdv-btn-primary">Salvar neste aparelho</button>' +
      '<button type="button" class="pm-pdv-btn" data-config-locais-logs>Logs locais</button>' +
      (root.dataset.urlDiagnostico
        ? '<a class="pm-pdv-btn" target="_blank" rel="noopener" href="' + esc(root.dataset.urlDiagnostico) + '">Diagnóstico: rede, impressora e logs</a>' : '') +
      '<button type="button" class="pm-pdv-btn" data-pm-fechar-modal>Voltar</button></div></form>');
    modal.dataset.pmLocal = '1';
    $('pm-pdv-form-config-locais').addEventListener('submit', function (ev) {
      ev.preventDefault();
      var f = ev.target;
      configLocal.impressora_padrao = f.impressora_padrao.value === '__manual'
        ? f.impressora_manual.value.trim() : f.impressora_padrao.value.trim();
      configLocal.impressao_silenciosa = !!f.impressao_silenciosa.checked;
      var min = parseInt(f.cache_atualizacao_minutos.value, 10);
      configLocal.cache_atualizacao_minutos = isNaN(min) ? 15 : Math.max(1, Math.min(1440, min));
      lsGravar('config_local', configLocal);
      logLocal('config_locais', 'Configurações locais salvas neste aparelho');
      fecharModal();
      feedback('Configurações locais salvas neste aparelho.', 'ok');
    });
    var selImpCfg = modalCorpo.querySelector('select[name="impressora_padrao"]');
    if (selImpCfg) selImpCfg.addEventListener('change', function () {
      var manual = modalCorpo.querySelector('[data-impressora-manual]');
      if (manual) manual.hidden = selImpCfg.value !== '__manual';
    });
    var btnLogsCfg = modalCorpo.querySelector('[data-config-locais-logs]');
    if (btnLogsCfg) btnLogsCfg.addEventListener('click', function () {
      abrirLogsLocais(); modal.dataset.pmLocal = '1';
    });
  }
  var btnConfigLocais = $('pm-pdv-btn-config-locais');
  if (btnConfigLocais) btnConfigLocais.addEventListener('click', abrirConfigLocais);

  // Rascunho da abertura neste aparelho: atualizar a página antes
  // de abrir mantém malote/fundo digitados (mesmo operador); depois
  // de aberto, vale o turno do servidor/local — sem reabrir/duplicar.
  var formAbrir = $('pm-pdv-form-abrir');
  var aberturaUuid = null, abrindoCaixa = false;
  function salvarRascunhoAbertura() {
    if (!formAbrir || turnoAbertoLocal()) return;
    lsGravar('abertura_rascunho', {
      usuario_id: usuario.usuario_id || null,
      malote_numero: formAbrir.malote_numero ? formAbrir.malote_numero.value : '',
      fundo_troco: formAbrir.fundo_troco ? formAbrir.fundo_troco.value : ''
    });
  }
  function restaurarRascunhoAbertura() {
    if (!formAbrir || turnoAbertoLocal()) return;
    var r = lsLer('abertura_rascunho', null);
    if (!r || (r.usuario_id && usuario.usuario_id && Number(r.usuario_id) !== Number(usuario.usuario_id))) return;
    if (formAbrir.malote_numero && r.malote_numero) formAbrir.malote_numero.value = r.malote_numero;
    if (formAbrir.fundo_troco && r.fundo_troco) formAbrir.fundo_troco.value = r.fundo_troco;
  }
  if (formAbrir) {
    formAbrir.addEventListener('input', salvarRascunhoAbertura);
    restaurarRascunhoAbertura();
  }
  formAbrir.addEventListener('submit', function (ev) {
    ev.preventDefault();
    if (abrindoCaixa || turnoAbertoLocal()) return; // clique duplo não duplica
    var f = ev.target;
    var erroFundo = validarMoedaCampo(f.fundo_troco, 'Fundo de troco', false);
    if (erroFundo) { feedback(erroFundo, 'err'); return; }
    var cxAuto = caixaAutomatico();
    if (!aberturaUuid) aberturaUuid = uuid(); // retry reaproveita: idempotente
    var payloadAbrir = {
      caixa_id: cxAuto.id ? Number(cxAuto.id) : null,
      caixa_numero: cxAuto.numero || null,
      caixa_nome: cxAuto.nome || 'Caixa 1',
      malote_numero: f.malote_numero ? f.malote_numero.value.trim() || null : null,
      fundo_troco_centavos: parseCentavos(f.fundo_troco.value),
      uuid: aberturaUuid
    };
    var btnAbrir = $('pm-pdv-btn-abrir-caixa');
    var concluirAbertura = function () {
      abrindoCaixa = false; aberturaUuid = null;
      lsGravar('abertura_rascunho', null);
      if (btnAbrir) { btnAbrir.disabled = false; btnAbrir.textContent = 'Abrir caixa'; }
    };
    abrindoCaixa = true;
    if (btnAbrir) { btnAbrir.disabled = true; btnAbrir.textContent = 'Abrindo…'; }
    if (estaOffline()) { concluirAbertura(); abrirCaixaOffline(payloadAbrir); return; }
    postJson(root.dataset.urlAbrir, payloadAbrir).then(function (data) {
      concluirAbertura();
      feedback('Caixa aberto. Boas vendas!', 'ok');
      baixarCache(); // turno aberto: banco local fresco p/ offline
      if (data.turno_aberto || data.turno) {
        aplicarEstado(Object.assign({}, estado, { turno_aberto: data.turno_aberto || data.turno }));
        carregarVendas();
      } else {
        return getJson(root.dataset.urlEstado).then(aplicarEstado).then(carregarVendas);
      }
    }).catch(function (err) {
      if (err.rede) { concluirAbertura(); conexaoOk = false; abrirCaixaOffline(payloadAbrir); return; }
      abrindoCaixa = false;
      if (btnAbrir) { btnAbrir.disabled = false; btnAbrir.textContent = 'Abrir caixa'; }
      feedback(err.message, 'err');
    });
  });
  // ---- Busca de produto (código/nome/EAN; Enter = leitor) ----
  function produtoNormalizado(p) {
    var preco = p.preco_venda_centavos != null ? Number(p.preco_venda_centavos)
      : p.preco_centavos != null ? Number(p.preco_centavos)
      : Math.round((Number(p.preco_venda != null ? p.preco_venda : p.preco) || 0) * 100);
    return {
      id: p.id || p.produto_id || null,
      descricao: p.descricao || p.nome || ('Produto #' + (p.id || '')),
      codigo: p.codigo || p.cod || '',
      ean: p.ean || p.codigo_barras || p.gtin || '',
      preco_centavos: preco || 0,
      estoque: p.estoque != null ? p.estoque : null,
      sem_estoque: !!p.sem_estoque || (p.estoque != null && Number(p.estoque) <= 0),
      unidade: p.unidade || '',
      fracionado: !!p.fracionado, pesavel: !!p.pesavel
    };
  }
  var buscaTimer = null;
  var resultadosBusca = [];
  var indiceDestacado = -1; // linha destacada pelas setas (sem mouse)
  // Linha de resultado com botão "Inserir" EXPLÍCITO (v1.2.0): antes
  // a linha inteira era um botão sem rótulo de ação — pesquisava,
  // mas não se via como inserir. Linha clicável continua valendo.
  function renderResultadosProdutos(offlineFlag) {
    indiceDestacado = -1;
    resultadosEl.innerHTML = resultadosBusca.map(function (prod, i) {
      return '<div class="pm-pdv-resultado" data-indice="' + i + '" role="option" aria-selected="false">' +
        '<span class="pm-pdv-resultado-info"><strong>' + esc(prod.descricao) + '</strong>' +
        (prod.codigo ? ' <span class="pm-pdv-badge">cód. ' + esc(prod.codigo) + '</span>' : '') +
        (prod.ean ? ' <span class="pm-pdv-badge">EAN ' + esc(prod.ean) + '</span>' : '') +
        (prod.estoque != null ? ' <span class="pm-pdv-muted">estoque ' + esc(prod.estoque) + (prod.unidade ? ' ' + esc(prod.unidade) : '') + '</span>' : '') +
        (prod.sem_estoque ? ' <span class="pm-pdv-badge pm-pdv-badge-warn">SEM ESTOQUE</span>' : '') +
        (offlineFlag ? ' <span class="pm-pdv-badge pm-pdv-badge-warn">offline</span>' : '') +
        '</span><span class="pm-pdv-resultado-preco">' + brl(prod.preco_centavos) + '</span>' +
        '<button type="button" class="pm-pdv-btn-inserir" data-inserir="' + i + '" ' +
        'aria-label="Inserir ' + esc(prod.descricao) + ' na venda">Inserir</button></div>';
    }).join('');
    resultadosEl.hidden = !resultadosBusca.length;
  }
  function destacarResultado(i) {
    indiceDestacado = i;
    resultadosEl.querySelectorAll('.pm-pdv-resultado[data-indice]').forEach(function (linha) {
      var ativa = Number(linha.dataset.indice) === i;
      linha.classList.toggle('pm-pdv-selecionado', ativa);
      linha.setAttribute('aria-selected', ativa ? 'true' : 'false');
      if (ativa) linha.scrollIntoView({ block: 'nearest' });
    });
  }
  function inserirResultado(i) {
    var prod = resultadosBusca[i];
    if (!prod) return;
    adicionarItem(prod);
    buscaEl.value = '';
    resultadosEl.hidden = true;
    indiceDestacado = -1;
    $('pm-pdv-busca-info').textContent = '';
    buscaEl.focus(); // foco volta à busca: próximo item sem mouse
  }
  function buscarProdutos(termo) {
    if (!termo) { resultadosEl.hidden = true; resultadosBusca = []; return Promise.resolve([]); }
    if (estaOffline()) return buscarProdutosCache(termo);
    return getJson(root.dataset.urlProdutos + '?busca=' + encodeURIComponent(termo)).then(function (data) {
      var lista = data.produtos || data.data || data || [];
      resultadosBusca = (Array.isArray(lista) ? lista : []).map(produtoNormalizado);
      $('pm-pdv-busca-info').textContent = resultadosBusca.length
        ? resultadosBusca.length + ' produto(s) — botão Inserir, clique na linha, setas + Enter, ou Enter p/ o primeiro/exato.'
        : 'Nenhum produto encontrado para "' + termo + '".';
      renderResultadosProdutos(false);
      return resultadosBusca;
    }).catch(function (err) {
      if (err.rede) { conexaoOk = false; return buscarProdutosCache(termo); }
      $('pm-pdv-busca-info').textContent = err.message;
      resultadosEl.hidden = true;
      return [];
    });
  }
  // Fluxo único do código bipado/digitado (busca + modal do leitor):
  // QR/código de OS/pedido importa; balança resolve; produto/EAN
  // exato (ou primeiro resultado) entra na venda.
  function processarTermoBusca(termo, usarDestacado) {
    termo = String(termo || '').trim();
    if (!termo) return;
    if (!termo) return;
    if (detectarCodigoImportacao(termo)) {
      clearTimeout(buscaTimer);
      buscaEl.value = ''; resultadosEl.hidden = true; indiceDestacado = -1;
      $('pm-pdv-busca-info').textContent = '';
      importarDaBusca(termo);
      return;
    }
    // Etiqueta de balança (EAN-13 prefixo 2): resolve pelo Painel.
    if (/^2\d{12}$/.test(termo) && config.balanca_ativa && root.dataset.urlBalanca) {
      buscaEl.value = ''; resultadosEl.hidden = true; indiceDestacado = -1;
      postJson(root.dataset.urlBalanca, { codigo: termo }).then(function (data) {
        var d = data.data || data;
        if (!d || !d.produto) { feedback('Etiqueta de balança sem produto correspondente.', 'warn'); return; }
        var prod = produtoNormalizado(d.produto);
        adicionarItem(prod);
        var item = itens.filter(function (i) { return i.produto_id === prod.id; })[0];
        if (item) {
          if (d.modo === 'peso' && d.peso_kg) item.quantidade = d.peso_kg;
          if (d.modo === 'preco' && d.preco_centavos) {
            item.quantidade = 1;
            item.preco_centavos = d.preco_centavos;
          }
          item.fracionado = true; item.pesavel = true;
        }
        renderItens();
        feedback('Etiqueta de balança lida: ' + prod.descricao + '.', 'ok');
      }).catch(function (err) { feedback(err.message, 'err'); });
      buscaEl.focus();
      return;
    }
    // Linha destacada pelas setas: Enter insere ela, sem rebuscar.
    if (usarDestacado && indiceDestacado >= 0 && !resultadosEl.hidden) { inserirResultado(indiceDestacado); return; }
    clearTimeout(buscaTimer);
    buscarProdutos(termo).then(function (lista) {
      if (!lista.length) return;
      // Leitor: código/EAN exato vence; senão o primeiro resultado.
      var exatoIdx = lista.findIndex(function (prod) {
        return String(prod.codigo) === termo || String(prod.ean) === termo || String(prod.id) === termo;
      });
      inserirResultado(exatoIdx >= 0 ? exatoIdx : 0);
    });

  }
  buscaEl.addEventListener('input', function () {
    clearTimeout(buscaTimer);
    var termo = buscaEl.value.trim();
    // v1.6.39: QR/código de OS/pedido bipado/digitado na pesquisa
    // não é produto — Enter importa (sem botões de importar).
    if (detectarCodigoImportacao(termo)) {
      resultadosEl.hidden = true; resultadosBusca = []; indiceDestacado = -1;
      $('pm-pdv-busca-info').textContent = 'Código de OS/pedido — Enter importa para a venda.';
      return;
    }
    buscaTimer = setTimeout(function () { buscarProdutos(termo); }, 250);
  });
  buscaEl.addEventListener('keydown', function (ev) {
    if ((ev.key === 'ArrowDown' || ev.key === 'ArrowUp') && !resultadosEl.hidden && resultadosBusca.length) {
      ev.preventDefault();
      var passo = ev.key === 'ArrowDown' ? 1 : -1;
      var novo = indiceDestacado + passo;
      if (novo < 0) novo = resultadosBusca.length - 1;
      if (novo >= resultadosBusca.length) novo = 0;
      destacarResultado(novo);
      return;
    }
    if (ev.key !== 'Enter') return;
    ev.preventDefault();
    processarTermoBusca(buscaEl.value.trim(), true);
  });
  resultadosEl.addEventListener('click', function (ev) {
    var linha = ev.target.closest('[data-indice]');
    if (!linha) return;
    inserirResultado(Number(linha.dataset.indice));
  });
  // Setas também com o foco no botão Inserir (Tab até ele): ↓/↑
  // movem entre os botões; ↑ no primeiro volta à busca.
  resultadosEl.addEventListener('keydown', function (ev) {
    if (ev.key !== 'ArrowDown' && ev.key !== 'ArrowUp') return;
    var botoes = Array.prototype.slice.call(resultadosEl.querySelectorAll('[data-inserir]'));
    var atual = botoes.indexOf(document.activeElement);
    if (atual < 0) return;
    ev.preventDefault();
    var alvo = atual + (ev.key === 'ArrowDown' ? 1 : -1);
    if (alvo < 0) { buscaEl.focus(); return; }
    if (alvo >= botoes.length) alvo = 0;
    destacarResultado(alvo);
    botoes[alvo].focus();
  });
  var btnBuscar = $('pm-pdv-btn-buscar');
  if (btnBuscar) btnBuscar.addEventListener('click', function () {
    var termo = buscaEl.value.trim();
    if (termo) buscarProdutos(termo);
    buscaEl.focus();
  });

  // ---- Leitor de código de barras/QR (3.2.4, F5) ----
  // Webcam: getUserMedia + BarcodeDetector (QR e barras) quando o
  // aparelho/navegador tem; sem detector, a imagem aparece mas quem
  // lê é o leitor tradicional no campo focado (bipagem + Enter, ou
  // bipagem rápida sem Enter). Resultado = mesmo fluxo da busca.
  var leitorModal = $('pm-pdv-leitor-modal');
  var leitorStream = null, leitorTimer = null, leitorUltimo = '', leitorUltimoEm = 0;
  function leitorAberto() { return !!(leitorModal && !leitorModal.hidden); }
  function erroLeitor(msg) {
    var el = $('pm-pdv-leitor-erro');
    if (el) { el.textContent = msg || ''; el.hidden = !msg; }
  }
  function pararWebcamLeitor() {
    if (leitorTimer) { clearInterval(leitorTimer); leitorTimer = null; }
    if (leitorStream) { leitorStream.getTracks().forEach(function (tr) { tr.stop(); }); leitorStream = null; }
    var video = $('pm-pdv-leitor-video');
    if (video) { video.hidden = true; video.srcObject = null; }
    var btn = $('pm-pdv-leitor-camera');
    if (btn) btn.textContent = '📷 Usar webcam';
  }
  function fecharLeitor(devolverFoco) {
    pararWebcamLeitor();
    if (leitorModal) leitorModal.hidden = true;
    if (devolverFoco !== false && buscaEl && turnoAbertoLocal()) buscaEl.focus();
  }
  function usarCodigoLido(codigo) {
    codigo = String(codigo || '').trim();
    if (!codigo) { erroLeitor('Bipe, digite ou cole um código antes de usar.'); return; }
    var agora = Date.now();
    if (codigo === leitorUltimo && agora - leitorUltimoEm < 1500) return; // leitura repetida da webcam
    leitorUltimo = codigo; leitorUltimoEm = agora;
    fecharLeitor(false);
    processarTermoBusca(codigo, false);
    if (buscaEl && turnoAbertoLocal()) buscaEl.focus();
  }
  function abrirLeitor() {
    if (!leitorModal) return false;
    if (!turnoAbertoLocal()) { feedback('Abra o caixa antes de ler código.', 'warn'); return false; }
    erroLeitor('');
    var campo = $('pm-pdv-leitor-codigo');
    if (campo) campo.value = '';
    var info = $('pm-pdv-leitor-info');
    if (info) info.textContent = (navigator.mediaDevices && navigator.mediaDevices.getUserMedia)
      ? 'Use a webcam ou bipe com o leitor tradicional (campo focado).'
      : 'Sem webcam neste aparelho: bipe com o leitor tradicional (campo focado) ou digite o código.';
    leitorModal.hidden = false;
    if (campo) campo.focus();
    return true;
  }
  function alternarWebcamLeitor() {
    if (leitorStream) { pararWebcamLeitor(); var c = $('pm-pdv-leitor-codigo'); if (c) c.focus(); return; }
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      erroLeitor('Webcam não disponível neste aparelho/navegador (precisa de HTTPS e permissão). Use o leitor tradicional no campo focado.');
      return;
    }
    erroLeitor('');
    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false })
      .then(function (stream) {
        leitorStream = stream;
        var video = $('pm-pdv-leitor-video');
        video.srcObject = stream; video.hidden = false;
        var btn = $('pm-pdv-leitor-camera');
        if (btn) btn.textContent = 'Parar webcam';
        var detector = null;
        if (window.BarcodeDetector) {
          try {
            detector = new BarcodeDetector({ formats: ['qr_code', 'ean_13', 'ean_8',
              'code_128', 'code_39', 'upc_a', 'upc_e', 'itf', 'codabar'] });
          } catch (e) {
            try { detector = new BarcodeDetector({ formats: ['qr_code'] }); } catch (e2) { detector = null; }
          }
        }
        if (!detector) {
          erroLeitor('Este navegador mostra a webcam, mas não lê código por ela: bipe com o leitor tradicional ou digite o código.');
          var campo = $('pm-pdv-leitor-codigo'); if (campo) campo.focus();
          return;
        }
        leitorTimer = setInterval(function () {
          detector.detect(video).then(function (codigos) {
            if (codigos && codigos.length && codigos[0].rawValue) usarCodigoLido(codigos[0].rawValue);
          }).catch(function () {});
        }, 350);
      }).catch(function (err) {
        erroLeitor('Não foi possível abrir a webcam (' + (err && err.name ? err.name : 'erro') +
          '): permita a câmera ou use o leitor tradicional/digite o código.');
      });
  }
  if (leitorModal) {
    var btnLeitor = $('pm-pdv-btn-leitor');
    if (btnLeitor) btnLeitor.addEventListener('click', abrirLeitor);
    $('pm-pdv-leitor-camera').addEventListener('click', alternarWebcamLeitor);
    $('pm-pdv-leitor-usar').addEventListener('click', function () {
      usarCodigoLido($('pm-pdv-leitor-codigo').value);
    });
    leitorModal.addEventListener('click', function (ev) {
      if (ev.target === leitorModal || ev.target.closest('[data-pm-fechar-leitor]')) fecharLeitor(true);
    });
    var campoLeitor = $('pm-pdv-leitor-codigo');
    var leitorDebounce = null, leitorInicioBip = 0, leitorTeclasBip = 0;
    campoLeitor.addEventListener('keydown', function (ev) {
      if (ev.key === 'Enter') { ev.preventDefault(); usarCodigoLido(campoLeitor.value); return; }
      // Bipagem tradicional sem Enter: teclas muito rápidas seguidas.
      var agora = Date.now();
      if (!leitorInicioBip || agora - leitorInicioBip > 600) { leitorInicioBip = agora; leitorTeclasBip = 0; }
      leitorTeclasBip++;
    });
    campoLeitor.addEventListener('input', function () {
      clearTimeout(leitorDebounce);
      var rapido = leitorTeclasBip >= 4 && (Date.now() - leitorInicioBip) < 600;
      if (!rapido) return;
      leitorDebounce = setTimeout(function () {
        if (leitorAberto() && campoLeitor.value.trim().length >= 4) usarCodigoLido(campoLeitor.value);
      }, 250);
    });
  }

  // Produtos rápidos: primeiros produtos da rota existente (busca vazia).
  // Se a rota não devolver lista, a seção some — nada de dado inventado.
  var favoritosCarregados = false;
  function carregarFavoritos() {
    if (favoritosCarregados) return;
    favoritosCarregados = true;
    var fonte = (cacheOffline && cacheOffline.produtos && cacheOffline.produtos.length)
      ? Promise.resolve({ produtos: cacheOffline.produtos })
      : getJson(root.dataset.urlProdutos + '?busca=');
    fonte.then(function (data) {
      var lista = data.produtos || data.data || data || [];
      var produtos = (Array.isArray(lista) ? lista : []).map(produtoNormalizado).slice(0, 12);
      var card = $('pm-pdv-favoritos-card');
      var grade = $('pm-pdv-favoritos');
      if (!card || !grade || !produtos.length) return;
      grade.innerHTML = produtos.map(function (prod, i) {
        return '<button type="button" class="pm-pdv-fav" data-fav-indice="' + i + '">' +
          '<span class="pm-pdv-fav-nome">' + esc(prod.descricao) + '</span>' +
          (prod.codigo ? '<span class="pm-pdv-fav-cod">cód. ' + esc(prod.codigo) + '</span>' : '') +
          '<span class="pm-pdv-fav-preco">' + brl(prod.preco_centavos) + '</span></button>';
      }).join('');
      card.hidden = false;
      grade.addEventListener('click', function (ev) {
        var btn = ev.target.closest('[data-fav-indice]');
        if (!btn) return;
        adicionarItem(produtos[Number(btn.dataset.favIndice)]);
        buscaEl.focus();
      });
    }).catch(function () { /* sem favoritos: seção continua oculta */ });
  }

  // ---- Itens ----
  function adicionarItem(produto) {
    if (!produto) return;
    if (produto.sem_estoque) {
      feedback('Atenção: ' + produto.descricao + ' está SEM ESTOQUE.', 'warn');
    }
    var existente = itens.filter(function (i) { return i.produto_id && i.produto_id === produto.id && !i.serial; })[0];
    if (existente) existente.quantidade += 1;
    else itens.push({
      produto_id: produto.id, codigo: produto.codigo || produto.ean || '', descricao: produto.descricao,
      quantidade: 1, preco_centavos: produto.preco_centavos, desconto_centavos: 0,
      fracionado: !!produto.fracionado, pesavel: !!produto.pesavel,
      serial: '', garantia_meses: Number(config.garantia_meses_padrao) || 0
    });
    renderItens();
  }
  function subtotalItem(item) {
    return Math.max(0, Math.round(item.quantidade * item.preco_centavos) - item.desconto_centavos);
  }
  function totais() {
    var subtotal = itens.reduce(function (s, i) { return s + subtotalItem(i); }, 0);
    var descontoTotal = parseCentavos($('pm-pdv-desconto-total').value);
    return { subtotal: subtotal, descontoTotal: descontoTotal, total: Math.max(0, subtotal - descontoTotal) };
  }
  function renderItens() {
    var tbody = $('pm-pdv-itens');
    $('pm-pdv-itens-vazio').hidden = itens.length > 0;
    tbody.innerHTML = itens.map(function (item, i) {
      return '<tr data-indice="' + i + '">' +
        '<td><strong>' + esc(item.descricao) + '</strong>' +
        (item.origem ? ' <span class="pm-pdv-import-badge">' + esc(item.origem) + '</span>' : '') +
        (item.descricao_servico ? '<div class="pm-pdv-muted">' + esc(item.descricao_servico) + '</div>' : '') +
        '<div class="pm-pdv-item-extra"><input class="pm-pdv-item-serial" placeholder="Serial/IMEI' +
        (config.serial_obrigatorio ? ' (obrigatório)' : '') + '" autocomplete="off" value="' + esc(item.serial || '') +
        '" aria-label="Serial ou IMEI" /> ' +
        (item.garantia_fixa
          ? '<span class="pm-pdv-item-garantia-fixa">Garantia: ' +
            esc(item.garantia_texto || ((item.garantia_meses || 0) + ' meses')) + '</span>'
          : '<input class="pm-pdv-item-garantia" type="number" min="0" max="120" value="' +
            esc(item.garantia_meses || 0) + '" aria-label="Garantia (meses)" title="Garantia (meses)" /> meses garantia') +
        '</div></td>' +
        '<td><input class="pm-pdv-item-qtd"' +
        ((config.venda_fracionada_ativa && (item.fracionado || item.pesavel))
          ? ' inputmode="decimal" pattern="[0-9]*[,.]?[0-9]*" title="Quantidade fracionada (peso/medida)"'
          : ' data-pm-inteiro data-pm-max-digitos="6" inputmode="numeric" pattern="[0-9]*"') +
        ' autocomplete="off" value="' + esc(String(item.quantidade).replace('.', ',')) + '" aria-label="Quantidade" /></td>' +
        '<td><input class="pm-pdv-item-preco" data-pm-moeda inputmode="decimal" pattern="[0-9]*[,.]?[0-9]*" autocomplete="off" value="' + formatarCentavos(item.preco_centavos) + '" aria-label="Preço" /></td>' +
        '<td><input class="pm-pdv-item-desconto" data-pm-moeda inputmode="decimal" pattern="[0-9]*[,.]?[0-9]*" autocomplete="off" value="' + formatarCentavos(item.desconto_centavos) + '" aria-label="Desconto do item" ' + (permissao(config, 'desconto') ? '' : 'disabled title="Desconto só para administrador (configuração)"') + ' /></td>' +
        '<td class="pm-pdv-num"><strong>' + brl(subtotalItem(item)) + '</strong></td>' +
        '<td><button type="button" class="pm-pdv-btn pm-pdv-btn-outline pm-pdv-btn-danger pm-pdv-item-remover">Cancelar item</button></td>' +
        '</tr>';
    }).join('');
    var canceladosEl = $('pm-pdv-itens-cancelados');
    ligarMascarasNumericas(tbody);
    canceladosEl.innerHTML = itensCancelados.length
      ? '<p class="pm-pdv-muted">Itens cancelados nesta venda: ' +
        itensCancelados.map(function (c) { return esc(c.descricao) + ' (' + esc(c.motivo) + ')'; }).join('; ') + '</p>'
      : '';
    recalcular();
  }
  // Edição ao vivo (sem re-renderizar p/ não perder o foco): a
  // máscara já barrou texto; aqui o item acompanha o digitado.
  // Quantidade importada fracionária (ex.: peso) intocada é mantida;
  // ao editar, quantidade é inteira (só dígitos, v1.4.1).
  $('pm-pdv-itens').addEventListener('input', function (ev) {
    var tr = ev.target.closest('tr[data-indice]');
    if (!tr) return;
    var item = itens[Number(tr.dataset.indice)];
    if (!item) return;
    if (ev.target.classList.contains('pm-pdv-item-qtd')) {
      var qtdTexto = String(ev.target.value).replace(',', '.');
      item.quantidade = (config.venda_fracionada_ativa && (item.fracionado || item.pesavel))
        ? (Number(qtdTexto) > 0 ? Number(qtdTexto) : 0)
        : (inteiroValido(ev.target.value, 1, 999999) ? parseInt(ev.target.value, 10) : 0);
    }
    if (ev.target.classList.contains('pm-pdv-item-serial')) item.serial = ev.target.value.trim();
    if (ev.target.classList.contains('pm-pdv-item-garantia')) {
      item.garantia_meses = Math.max(0, Math.min(120, parseInt(ev.target.value, 10) || 0));
    }
    if (ev.target.classList.contains('pm-pdv-item-preco')) item.preco_centavos = parseCentavos(ev.target.value);
    if (ev.target.classList.contains('pm-pdv-item-desconto')) item.desconto_centavos = parseCentavos(ev.target.value);
    var celula = tr.querySelector('td.pm-pdv-num strong');
    if (celula) celula.textContent = brl(subtotalItem(item));
    recalcular();
  });
  $('pm-pdv-itens').addEventListener('change', function (ev) {
    var tr = ev.target.closest('tr[data-indice]');
    if (!tr) return;
    var item = itens[Number(tr.dataset.indice)];
    if (!item) return;
    if (ev.target.classList.contains('pm-pdv-item-qtd') &&
        !(config.venda_fracionada_ativa && (item.fracionado || item.pesavel) &&
          Number(String(ev.target.value).replace(',', '.')) > 0) &&
        !inteiroValido(ev.target.value, 1, 999999) &&
        !(Number(String(ev.target.value).replace(',', '.')) > 0 &&
          Number(String(ev.target.value).replace(',', '.')) === item.quantidade)) {
      feedback(marcarInvalido(ev.target,
        'Quantidade: informe só números inteiros a partir de 1.'), 'err');
      return;
    }
    if ((ev.target.classList.contains('pm-pdv-item-preco') ||
         ev.target.classList.contains('pm-pdv-item-desconto')) &&
        !moedaValida(ev.target.value)) {
      feedback(marcarInvalido(ev.target,
        'Valor do item: informe só números (ex.: 123,45).'), 'err');
      return;
    }
    renderItens();
  });
  $('pm-pdv-itens').addEventListener('click', function (ev) {
    if (!ev.target.closest('.pm-pdv-item-remover')) return;
    var tr = ev.target.closest('tr[data-indice]');
    var indice = Number(tr.dataset.indice);
    var item = itens[indice];
    if (!item) return;
    if (!permissao(config, 'cancelar')) { feedback('Cancelar item exige administrador (configuração do PDV).', 'warn'); return; }
    abrirModal('Cancelar item', '<form class="pm-pdv-form" id="pm-pdv-form-cancelar-item">' +
      '<p class="pm-pdv-muted">Remover <strong>' + esc(item.descricao) + '</strong> da venda. O motivo fica registrado na tela da venda.</p>' +
      '<label>Motivo <input name="motivo" required autocomplete="off" placeholder="Ex.: cliente desistiu, erro de leitura…" /></label>' +
      '<div class="pm-pdv-actions"><button type="button" class="pm-pdv-btn" data-pm-fechar-modal>Voltar</button>' +
      '<button type="submit" class="pm-pdv-btn pm-pdv-btn-danger">Cancelar item</button></div></form>');
    $('pm-pdv-form-cancelar-item').addEventListener('submit', function (e2) {
      e2.preventDefault();
      itensCancelados.push({ descricao: item.descricao, motivo: e2.target.motivo.value.trim() });
      itens.splice(indice, 1);
      fecharModal();
      renderItens();
      buscaEl.focus();
    });
  });
  $('pm-pdv-desconto-total').addEventListener('input', recalcular);
  $('pm-pdv-desconto-total').addEventListener('keydown', function (ev) {
    if (ev.key !== 'Enter') return;
    ev.preventDefault();
    abrirCobranca();
  });

  // ---- Pagamentos múltiplos (cartões coloridos com ícone) ----
  var ICONES_PAGAMENTO = {
    dinheiro: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.6"/><path d="M6 12h.01M18 12h.01"/></svg>',
    pix: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l6.5 6.5L12 21l-6.5-6.5z"/><path d="M12 8.2 15.8 12 12 15.8 8.2 12z"/></svg>',
    cartao_credito: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/></svg>',
    cartao_debito: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/></svg>',
    fiado: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2h12v20l-3-2-3 2-3-2-3 2z"/><path d="M9 7h6M9 11h6"/></svg>'
  };
  function renderPagamentos() {
    var el = $('pm-pdv-pagamentos');
    var focoForma = document.activeElement && el.contains(document.activeElement)
      ? (document.activeElement.dataset.forma || (document.activeElement.id === 'pm-pdv-recebido-dinheiro' ? '__recebido' : null))
      : null;
    var valores = {};
    el.querySelectorAll('[data-forma]').forEach(function (input) { valores[input.dataset.forma] = input.value; });
    var valeEl = $('pm-pdv-vale-codigo');
    if (valeEl) valores.__vale = valeEl.value;
    el.querySelectorAll('[data-tef-nsu]').forEach(function (input) {
      valores['__nsu_' + input.dataset.tefNsu] = input.value;
    });
    var recebidoAtual = ($('pm-pdv-recebido-dinheiro') || {}).value || '';
    el.innerHTML = formas.map(function (f) {
      var html = '<div class="pm-pdv-pag-linha pm-pdv-pag-card pm-pdv-pag-' + esc(f.forma) + '">' +
        '<button type="button" class="pm-pdv-pag-cab" data-pag-preencher="' + esc(f.forma) + '" title="Preencher com o valor restante">' +
        (ICONES_PAGAMENTO[f.forma] || ICONES_PAGAMENTO.cartao_credito) +
        '<span>' + esc(f.rotulo) + '</span>' +
        (f.tipo === 'gateway' ? '<span class="pm-pdv-badge">gateway</span>'
          : (f.forma === 'pix' || f.forma.indexOf('cartao') === 0 ? '<span class="pm-pdv-badge">manual</span>' : '')) +
        '</button>' +
        '<input data-forma="' + esc(f.forma) + '" data-pm-moeda inputmode="decimal" pattern="[0-9]*[,.]?[0-9]*" placeholder="0,00" autocomplete="off" value="' + esc(valores[f.forma] || '') + '" aria-label="Valor em ' + esc(f.rotulo) + '"' +
        (f.tipo === 'gateway' ? ' disabled title="Forma de gateway aguardando o módulo provedor (' + esc(f.provedor || '') + '); use uma forma manual."' : '') + ' />';
      if (f.forma === 'dinheiro') {
        html += '<label class="pm-pdv-recebido">Recebido em dinheiro (p/ troco) ' +
          '<input id="pm-pdv-recebido-dinheiro" data-pm-moeda inputmode="decimal" pattern="[0-9]*[,.]?[0-9]*" placeholder="0,00" autocomplete="off" value="' + esc(recebidoAtual) + '" /></label>';
      }
      if (f.forma === 'vale_troca') {
        html += '<label class="pm-pdv-recebido">Código do vale ' +
          '<input id="pm-pdv-vale-codigo" autocomplete="off" placeholder="VALE-…" value="' + esc(valores.__vale || '') + '" /></label>' +
          '<button type="button" class="pm-pdv-btn pm-pdv-btn-outline" id="pm-pdv-vale-consultar">Consultar saldo</button>' +
          '<span class="pm-pdv-muted" id="pm-pdv-vale-info"></span>';
      }
      if (f.forma === 'tef_credito' || f.forma === 'tef_debito') {
        html += '<label class="pm-pdv-recebido">NSU/autorização (pinpad) ' +
          '<input data-tef-nsu="' + esc(f.forma) + '" autocomplete="off" placeholder="NSU" value="' + esc(valores['__nsu_' + f.forma] || '') + '" /></label>';
      }
      if (f.forma === 'pix') {
        html += '<button type="button" class="pm-pdv-btn pm-pdv-btn-outline" id="pm-pdv-pix-qr">Gerar QR Pix</button>' +
          '<span class="pm-pdv-muted" id="pm-pdv-pix-info"></span>';
      }
      return html + '</div>';
    }).join('');
    ligarMascarasNumericas(el);
    el.querySelectorAll('input').forEach(function (input) { input.addEventListener('input', recalcular); });
    if (focoForma) {
      var alvoFoco = focoForma === '__recebido' ? $('pm-pdv-recebido-dinheiro')
        : el.querySelector('[data-forma="' + focoForma + '"]');
      if (alvoFoco) alvoFoco.focus();
    }
    atualizarInfoOffline();
  }
  // Enter no pagamento avança p/ a próxima forma; na última, vai ao
  // botão Finalizar (fluxo completo sem mouse, sem finalizar sozinho).
  $('pm-pdv-pagamentos').addEventListener('keydown', function (ev) {
    if (ev.key !== 'Enter' || !ev.target.matches('input')) return;
    ev.preventDefault();
    var campos = Array.prototype.slice.call(
      document.querySelectorAll('#pm-pdv-pagamentos input[data-forma]:not(:disabled), #pm-pdv-recebido-dinheiro'));
    var idx = campos.indexOf(ev.target);
    if (idx >= 0 && idx < campos.length - 1) { campos[idx + 1].focus(); campos[idx + 1].select(); }
    else $('pm-pdv-btn-finalizar').focus();
  });
  // Toque no cartão da forma: preenche com o restante (total − outras formas).
  $('pm-pdv-pagamentos').addEventListener('click', function (ev) {
    var cab = ev.target.closest('[data-pag-preencher]');
    if (!cab) return;
    preencherFormaRestante(cab.dataset.pagPreencher);
  });
  function pagamentosAtuais() {
    var lista = [];
    document.querySelectorAll('#pm-pdv-pagamentos [data-forma]').forEach(function (input) {
      var valor = parseCentavos(input.value);
      if (valor <= 0) return;
      var pag = { forma: input.dataset.forma, valor_centavos: valor };
      if (input.dataset.forma === 'vale_troca') {
        pag.vale_codigo = (($('pm-pdv-vale-codigo') || {}).value || '').trim();
        pag.referencia_externa = pag.vale_codigo;
      }
      if (input.dataset.forma === 'tef_credito' || input.dataset.forma === 'tef_debito') {
        var nsu = document.querySelector('[data-tef-nsu="' + input.dataset.forma + '"]');
        pag.referencia_externa = nsu ? nsu.value.trim() : '';
      }
      if (input.dataset.forma === 'pix' && window.__pmPdvPixTxid) {
        pag.pix_txid = window.__pmPdvPixTxid;
        pag.referencia_externa = window.__pmPdvPixTxid;
      }
      if (input.dataset.forma === 'dinheiro') {
        var recebido = parseCentavos(($('pm-pdv-recebido-dinheiro') || {}).value);
        pag.recebido_centavos = recebido > 0 ? recebido : valor;
      }
      lista.push(pag);
    });
    return lista;
  }
  function recalcular() {
    var t = totais();
    $('pm-pdv-subtotal').textContent = brl(t.subtotal);
    $('pm-pdv-total').textContent = brl(t.total);
    var pagamentos = pagamentosAtuais();
    var pago = pagamentos.reduce(function (s, p) { return s + p.valor_centavos; }, 0);
    var dinheiro = pagamentos.filter(function (p) { return p.forma === 'dinheiro'; })[0];
    var troco = dinheiro ? Math.max(0, (dinheiro.recebido_centavos || 0) - dinheiro.valor_centavos) : 0;
    $('pm-pdv-pago').textContent = brl(pago);
    if ($('pm-pdv-resumo-total')) $('pm-pdv-resumo-total').textContent = brl(t.total);
    if ($('pm-pdv-resumo-restante')) $('pm-pdv-resumo-restante').textContent = brl(Math.max(0, t.total - pago));
    if ($('pm-pdv-cobranca-total')) $('pm-pdv-cobranca-total').textContent = brl(t.total);
    $('pm-pdv-restante').textContent = brl(Math.max(0, t.total - pago));
    $('pm-pdv-troco').textContent = brl(troco);
    var info = [];
    var maxPct = Number(config.desconto_max_pct != null ? config.desconto_max_pct : config.desconto_maximo_percentual) || 0;
    if (maxPct > 0 && t.subtotal > 0) {
      var pct = (t.descontoTotal / t.subtotal) * 100;
      info.push('Desconto no total: ' + pct.toFixed(1).replace('.', ',') + '% (máximo configurado: ' + maxPct + '%).');
    }
    if (!permissao(config, 'desconto')) info.push('Desconto só para administrador (configuração); o campo é conferido ao finalizar.');
    $('pm-pdv-desconto-info').textContent = info.join(' ');
    if (typeof atualizarVisibilidadeCliente === 'function') atualizarVisibilidadeCliente();
    salvarVendaLocal();
    return { totais: t, pagamentos: pagamentos, pago: pago, troco: troco };
  }

  // ---- Modal de cobrança (v1.5.0): pagamento amplo sem mouse ----
  var cobrancaModal = $('pm-pdv-cobranca-modal');
  function cobrancaAberta() { return !!(cobrancaModal && !cobrancaModal.hidden); }
  function erroCobranca(msg, tipo) {
    // Erro da cobrança: área de mensagens + alerta DENTRO do modal
    // (é validação da operação, não aviso de cache/sync — esses
    // nunca entram aqui, só barra de status/mensagens).
    feedback(msg, tipo || 'err');
    var box = $('pm-pdv-cobranca-erro');
    if (box && cobrancaAberta()) {
      box.className = 'pm-pdv-alert pm-pdv-alert-' + (tipo === 'warn' ? 'warn' : 'err');
      box.textContent = msg; box.hidden = !msg;
    }
  }
  function abrirCobranca(permitirSemItens) {
    if (!cobrancaModal) return false;
    if (!turnoAbertoLocal()) { feedback('Abra o caixa antes de vender.', 'warn'); return false; }
    if (!itens.length && !permitirSemItens) {
      feedback('Adicione pelo menos um item (F2) antes de cobrar.', 'warn');
      buscaEl.focus(); return false;
    }
    cobrancaModal.hidden = false;
    var box = $('pm-pdv-cobranca-erro'); if (box) box.hidden = true;
    recalcular();
    atualizarVisibilidadeCliente(false);
    if (clienteChamado || (clienteNecessario() && !cliente)) {
      clienteChamado = true; atualizarVisibilidadeCliente(true);
    } else {
      var primeiro = document.querySelector('#pm-pdv-pagamentos [data-forma]:not(:disabled)');
      if (primeiro) { primeiro.focus(); primeiro.select(); }
    }
    return true;
  }
  function fecharCobranca(focarBusca) {
    if (!cobrancaModal) return;
    cobrancaModal.hidden = true;
    var box = $('pm-pdv-cobranca-erro'); if (box) box.hidden = true;
    if (focarBusca !== false && buscaEl) buscaEl.focus();
  }
  function preencherFormaRestante(forma) {
    var input = document.querySelector('#pm-pdv-pagamentos [data-forma="' + forma + '"]');
    if (!input || input.disabled) return;
    var outros = pagamentosAtuais().filter(function (pg) { return pg.forma !== forma; })
      .reduce(function (soma, pg) { return soma + pg.valor_centavos; }, 0);
    var restante = Math.max(0, totais().total - outros);
    if (restante > 0) input.value = formatarCentavos(restante);
    recalcular(); input.focus(); input.select();
  }
  if (cobrancaModal) {
    // Foco preso no modal (Tab/Shift+Tab circulam dentro dele).
    cobrancaModal.addEventListener('keydown', function (ev) {
      if (ev.altKey && /^[1-9]$/.test(ev.key)) {
        var formasEls = document.querySelectorAll('#pm-pdv-pagamentos [data-forma]:not(:disabled)');
        var alvo = formasEls[Number(ev.key) - 1];
        if (alvo) { ev.preventDefault(); preencherFormaRestante(alvo.dataset.forma); }
        return;
      }
      if (ev.key !== 'Tab' || cobrancaModal.hidden) return;
      var focaveis = Array.prototype.slice.call(cobrancaModal.querySelectorAll(
        'input:not([disabled]), textarea:not([disabled]), select:not([disabled]), button:not([disabled]), a[href]'))
        .filter(function (el) { return el.offsetParent !== null; });
      if (!focaveis.length) return;
      var primeiro = focaveis[0], ultimo = focaveis[focaveis.length - 1];
      if (ev.shiftKey && document.activeElement === primeiro) { ev.preventDefault(); ultimo.focus(); }
      else if (!ev.shiftKey && document.activeElement === ultimo) { ev.preventDefault(); primeiro.focus(); }
      else if (!cobrancaModal.contains(document.activeElement)) { ev.preventDefault(); primeiro.focus(); }
    });
    cobrancaModal.addEventListener('click', function (ev) {
      if (ev.target === cobrancaModal) fecharCobranca(true);
    });
    var btnVoltar = $('pm-pdv-btn-cobranca-voltar');
    if (btnVoltar) btnVoltar.addEventListener('click', function () { fecharCobranca(true); });
    var btnAbrir = $('pm-pdv-btn-abrir-cobranca');
    if (btnAbrir) btnAbrir.addEventListener('click', function () { abrirCobranca(); });
    window.__pmPdvCobranca = { abrir: abrirCobranca, fechar: fecharCobranca, aberta: cobrancaAberta };
  }

  // ---- Cliente no PAGAMENTO (v1.2.0) + cadastro rápido ----
  // Identificar é opcional (venda rápida sem cliente); obrigatório
  // só p/ fiado/crediário ou config exigir_cliente. Sem identificação,
  // o Painel lança no cliente padrão configurado
  // (consumidor_final_cliente_id explícito) ou no genérico
  // "Consumidor Final" automático — online e no sync offline.
  function clientePadrao() {
    var id = Number(config.consumidor_final_cliente_id) || 0;
    if (!id || !config.consumidor_final_explicito) return null;
    return { id: id, nome: config.consumidor_final_cliente_nome || ('cliente #' + id) };
  }
  // Cliente oculto por padrão (v1.3.0): aparece ao chamar (F7/botão)
  // ou quando necessário — identificado, fiado com valor,
  // exigir_cliente ou cliente padrão configurado.
  var clienteChamado = false;
  function clienteNecessario() {
    if (cliente || config.exigir_cliente || clientePadrao()) return true;
    var fiado = document.querySelector('#pm-pdv-pagamentos [data-forma="fiado"]');
    return !!(fiado && parseCentavos(fiado.value) > 0);
  }
  function atualizarVisibilidadeCliente(focar) {
    var bloco = $('pm-pdv-cliente-bloco');
    var btn = $('pm-pdv-btn-cliente');
    if (!bloco) return;
    var mostrar = clienteChamado || clienteNecessario();
    bloco.hidden = !mostrar;
    if (btn) {
      btn.setAttribute('aria-expanded', mostrar ? 'true' : 'false');
      btn.textContent = cliente ? ('Cliente: ' + cliente.nome + ' (F7)') : 'Cliente (F7)';
      btn.title = cliente ? 'Cliente identificado; F7 troca/limpa'
        : 'Identificar o cliente (F7) — opcional na venda comum';
    }
    if (mostrar && focar) { clienteBusca.focus(); clienteBusca.select(); }
  }
  function chamarCliente() {
    clienteChamado = true;
    if (!cobrancaAberta()) { abrirCobranca(true); return; }
    atualizarVisibilidadeCliente(true);
  }
  var btnCliente = $('pm-pdv-btn-cliente');
  if (btnCliente) btnCliente.addEventListener('click', function () {
    if (clienteChamado && !clienteNecessario()) {
      clienteChamado = false; atualizarVisibilidadeCliente();
      var primeiro = document.querySelector('#pm-pdv-pagamentos [data-forma]:not(:disabled)');
      if (primeiro) primeiro.focus();
    } else chamarCliente();
  });
  var clienteBusca = $('pm-pdv-cliente-busca');
  var clienteResultados = $('pm-pdv-cliente-resultados');
  var clienteTimer = null;
  // Pagar Depois: ponto discreto (sem texto/legenda) + disponível no
  // caixa. Nunca entra no comprovante.
  function pontoCrediario(crediario) {
    if (!crediario) return '';
    var tom = ['verde', 'amarelo', 'vermelho'].indexOf(crediario.termometro) >= 0
      ? crediario.termometro : 'verde';
    return '<span aria-hidden="true" class="pm-pdv-crediario-ponto pm-pdv-crediario-ponto-' + tom + '"></span>';
  }
  var clientesBusca = {};
  function selecionarCliente(c) {
    cliente = c;
    salvarVendaLocal();
    if (!c) clienteChamado = false;
    atualizarInfoCliente();
    clienteResultados.hidden = true;
    if (c) clienteBusca.value = '';
  }
  function atualizarInfoCliente() {
    var info = $('pm-pdv-cliente-info');
    if (!info) return;
    if (cliente) {
      var extra = cliente.crediario ? ' · Crediário disponível: ' + brl(cliente.crediario.disponivel_centavos) : '';
      info.innerHTML = pontoCrediario(cliente.crediario) + esc('Cliente: ' + cliente.nome + ' (#' + cliente.id + ')' + extra);
    } else {
      var padrao = clientePadrao();
      info.textContent = padrao
        ? 'Sem cliente identificado: será lançada no cliente padrão ' + padrao.nome + ' (#' + padrao.id + ').'
        : 'Sem cliente identificado (venda rápida; lançamento no “Consumidor Final” automático).';
    }
    var resumoCliente = $('pm-pdv-resumo-cliente');
    if (resumoCliente) resumoCliente.textContent = cliente
      ? 'Cliente: ' + cliente.nome + ' (#' + cliente.id + ')'
      : (clientePadrao() ? 'Sem cliente identificado: lança no padrão ' + clientePadrao().nome + '.'
        : 'Sem cliente identificado (venda rápida).');
    var limpar = $('pm-pdv-btn-cliente-limpar');
    if (limpar) limpar.hidden = !cliente;
    atualizarVisibilidadeCliente();
  }
  clienteBusca.addEventListener('input', function () {
    clearTimeout(clienteTimer);
    var termo = clienteBusca.value.trim();
    if (termo.length < 1) { clienteResultados.hidden = true; return; }
    clienteTimer = setTimeout(function () {
      var fonteClientes = estaOffline()
        ? Promise.resolve({ clientes: buscarClientesCache(termo) })
        : getJson(root.dataset.urlClientes + '?busca=' + encodeURIComponent(termo))
            .catch(function (err) {
              if (err.rede) { conexaoOk = false; return { clientes: buscarClientesCache(termo) }; }
              throw err;
            });
      fonteClientes.then(function (data) {
        var lista = data.clientes || data.data || data || [];
        lista = Array.isArray(lista) ? lista : [];
        clientesBusca = {};
        clienteResultados.innerHTML = lista.map(function (c) {
          var nome = c.nome || c.nomeCliente || ('Cliente #' + c.id);
          clientesBusca[c.id] = { id: Number(c.id), nome: nome, crediario: c.crediario || null };
          return '<div class="pm-pdv-resultado" data-cliente-linha="' + esc(c.id) + '">' +
            '<span class="pm-pdv-resultado-info">' + pontoCrediario(c.crediario) + '<strong>' + esc(nome) + '</strong>' +
            (c.documento || c.cpf_cnpj ? ' <span class="pm-pdv-muted">' + esc(c.documento || c.cpf_cnpj) + '</span>' : '') +
            '</span><button type="button" class="pm-pdv-btn-inserir pm-pdv-btn-selecionar" data-cliente-id="' + esc(c.id) +
            '" data-cliente-nome="' + esc(nome) + '">Selecionar</button></div>';
        }).join('') || '<div class="pm-pdv-resultado">Nenhum cliente encontrado — use "+ Novo cliente".</div>';
        clienteResultados.hidden = false;
      }).catch(function (err) { clienteResultados.innerHTML = '<div class="pm-pdv-resultado">Erro ao buscar clientes: ' + esc(err.message) + '</div>'; clienteResultados.hidden = false; });
    }, 300);
  });
  function escolherClienteResultado(btn) {
    if (!btn) return;
    selecionarCliente(clientesBusca[btn.dataset.clienteId] ||
      { id: Number(btn.dataset.clienteId), nome: btn.dataset.clienteNome });
    // Identificado no pagamento: foco segue p/ as formas (sem mouse).
    var primeiro = document.querySelector('#pm-pdv-pagamentos [data-forma]:not(:disabled)');
    if (primeiro) { primeiro.focus(); primeiro.select(); }
  }
  clienteResultados.addEventListener('click', function (ev) {
    var btn = ev.target.closest('[data-cliente-id]') ||
      (ev.target.closest('[data-cliente-linha]')
        ? ev.target.closest('[data-cliente-linha]').querySelector('[data-cliente-id]') : null);
    escolherClienteResultado(btn);
  });
  clienteBusca.addEventListener('keydown', function (ev) {
    var botoes = Array.prototype.slice.call(clienteResultados.querySelectorAll('[data-cliente-id]'));
    if (ev.key === 'Enter') {
      ev.preventDefault();
      if (!clienteResultados.hidden && botoes.length) escolherClienteResultado(botoes[0]);
    } else if (ev.key === 'ArrowDown' && !clienteResultados.hidden && botoes.length) {
      ev.preventDefault();
      botoes[0].focus();
    }
  });
  clienteResultados.addEventListener('keydown', function (ev) {
    if (ev.key !== 'ArrowDown' && ev.key !== 'ArrowUp') return;
    var botoes = Array.prototype.slice.call(clienteResultados.querySelectorAll('[data-cliente-id]'));
    var atual = botoes.indexOf(document.activeElement);
    if (atual < 0) return;
    ev.preventDefault();
    var alvo = atual + (ev.key === 'ArrowDown' ? 1 : -1);
    if (alvo < 0) { clienteBusca.focus(); return; }
    if (alvo >= botoes.length) alvo = 0;
    botoes[alvo].focus();
  });
  $('pm-pdv-btn-cliente-limpar').addEventListener('click', function () { selecionarCliente(null); });
  $('pm-pdv-btn-cliente-rapido').addEventListener('click', function () {
    if (estaOffline()) {
      feedback('Cadastro de cliente novo exige conexão. Offline, selecione um cliente do cache ou venda avulso (fiado bloqueado offline).', 'warn');
      return;
    }
    abrirModal('Novo cliente (cadastro rápido)', '<form class="pm-pdv-form" id="pm-pdv-form-cliente-rapido">' +
      '<label>Nome <input name="nome" required autocomplete="name" /></label>' +
      '<label>Documento <input name="documento" autocomplete="off" /></label>' +
      '<label>Telefone <input name="telefone" autocomplete="tel" /></label>' +
      '<label>E-mail <input name="email" type="email" autocomplete="email" /></label>' +
      '<div class="pm-pdv-actions"><button type="button" class="pm-pdv-btn" data-pm-fechar-modal>Cancelar</button>' +
      '<button type="submit" class="pm-pdv-btn pm-pdv-btn-primary">Cadastrar e selecionar</button></div></form>');
    $('pm-pdv-form-cliente-rapido').addEventListener('submit', function (ev) {
      ev.preventDefault();
      var f = ev.target;
      postJson(root.dataset.urlClienteRapido, {
        nome: f.nome.value.trim(), documento: f.documento.value.trim(),
        telefone: f.telefone.value.trim(), email: f.email.value.trim()
      }).then(function (data) {
        selecionarCliente({ id: data.id, nome: data.nome });
        fecharModal();
        feedback('Cliente "' + data.nome + '" cadastrado e selecionado.', 'ok');
        var primeiroPag = document.querySelector('#pm-pdv-pagamentos [data-forma]:not(:disabled)');
        if (primeiroPag) { primeiroPag.focus(); primeiroPag.select(); }
      }).catch(function (err) { erroModal(err.message); });
    });
  });

  // ---- Comprovante (layout da Retaguarda/central, v1.6.6) ----
  function montarComprovante(venda, qrUrl) {
    var el = $('pm-pdv-comprovante');
    if (!el) return;
    el.className = classeComprovante(config);
    el.innerHTML = htmlComprovante(venda, config, qrUrl || null);
  }
  function imprimirComprovante(venda, automatica) {
    if (automatica && config && config.impressao_automatica === false) return; // v1.6.9: auto-imprimir desligado (reimpressão continua)
    logLocal('impressao', 'Comprovante ' + (venda.venda_base_id ? '#' + venda.venda_base_id : venda.uuid || '') + ' impressora ' + (configLocal.impressora_padrao || config.impressora_padrao || 'padrao') + ((configLocal.impressao_silenciosa || config.impressao_silenciosa) ? ' (silenciosa via lancador)' : ''));
    var layout = layoutComprovante(config);
    var qrTxt = layout.comprovante_mostrar_qr ? qrTextoComprovante(venda) : '';
    var imprimir = function (qrUrl) {
      montarComprovante(venda, qrUrl);
      // Em tela cheia do #pm-pdv-app o comprovante (irmão dele, fora do
      // elemento em tela cheia) não sairia no papel: sai da tela cheia
      // antes de imprimir. No caixa direto (documento todo) imprime direto.
      var el = $('pm-pdv-comprovante');
      var fs = document.fullscreenElement || document.webkitFullscreenElement;
      if (fs && el && !fs.contains(el) && document.exitFullscreen) {
        var p = document.exitFullscreen();
        if (p && p.then) { p.then(function () { window.print(); }).catch(function () { window.print(); }); return; }
      }
      window.print();
    };
    // QR ligado: busca o PNG na base e imprime em seguida; qualquer
    // falha imprime sem QR (código em texto), nunca trava a venda.
    if (qrTxt) buscarQrComprovante(qrTxt).then(imprimir, function () { imprimir(null); });
    else imprimir(null);
  }

  // ---- Últimas vendas do turno ----
  function renderVendas() {
    var el = $('pm-pdv-ultimas-vendas');
    if (!ultimasVendas.length) { el.innerHTML = '<p class="pm-pdv-muted">Nenhuma venda neste turno ainda.</p>'; return; }
    el.innerHTML = ultimasVendas.map(function (v, i) {
      var cancelada = v.status === 'cancelada' || v.cancelada_em;
      return '<div class="pm-pdv-venda-linha"><div><strong>Venda ' +
        esc(v.venda_base_id ? '#' + v.venda_base_id
          : v.offline ? 'offline ' + String(v.uuid || '').slice(0, 8)
          : '#' + (v.id || v.venda_pdv_id || '')) + '</strong> — ' +
        brl(v.total_centavos || 0) +
        (v.cliente_nome ? ' · ' + esc(v.cliente_nome) : '') +
        ' <span class="pm-pdv-muted">' + esc(v.criado_em || v.created_at || '') + '</span>' +
        (cancelada ? ' <span class="pm-pdv-badge pm-pdv-badge-err">cancelada</span>' : '') +
        (v.status === 'conflito' ? ' <span class="pm-pdv-badge pm-pdv-badge-err" title="' + esc(v.motivo_conflito || '') + '">conflito sync</span>'
          : v.offline ? ' <span class="pm-pdv-badge pm-pdv-badge-warn">aguardando sync</span>' : '') +
        '</div><div class="pm-pdv-actions">' +
        '<button type="button" class="pm-pdv-btn pm-pdv-btn-outline" data-reimprimir="' + i + '">Reimprimir</button>' +
        (cancelada ? '' : '<button type="button" class="pm-pdv-btn pm-pdv-btn-outline pm-pdv-btn-danger" data-cancelar-venda="' + i + '">Cancelar</button>') +
        '</div></div>';
    }).join('');
  }
  function carregarVendas() {
    var locais = ultimasVendas.filter(function (v) { return v.offline; });
    if (!turno || !turno.id) { ultimasVendas = locais; renderVendas(); return Promise.resolve(); }
    return getJson(root.dataset.urlVendas + '?turno_id=' + encodeURIComponent(turno.id)).then(function (data) {
      var lista = data.vendas || data.data || data || [];
      ultimasVendas = locais.concat(Array.isArray(lista) ? lista : []);
      salvarSessaoLocal();
      renderVendas();
    }).catch(function () { renderVendas(); });
  }
  $('pm-pdv-ultimas-vendas').addEventListener('click', function (ev) {
    var reimp = ev.target.closest('[data-reimprimir]');
    if (reimp) {
      var v = ultimasVendas[Number(reimp.dataset.reimprimir)] || {};
      imprimirComprovante({
        itens: v.itens || [], pagamentos: v.pagamentos || [],
        total_centavos: v.total_centavos || 0, troco_centavos: v.troco_centavos || 0,
        desconto_total_centavos: v.desconto_total_centavos || 0,
        venda_base_id: v.venda_base_id, cliente_nome: v.cliente_nome,
        origem_tipo: v.origem_tipo || (v.origem && v.origem.tipo) || null,
        origem_id: v.origem_id || (v.origem && v.origem.id) || null,
        caixa_nome: v.caixa_nome || (turno && turno.caixa_nome) || '',
        terminal_nome: v.terminal_nome || (estado.terminal && estado.terminal.nome) || '',
        offline: !!v.offline, uuid: v.uuid,
        data: v.criado_em || v.created_at, operador: v.usuario_nome || v.operador
      });
      return;
    }
    var canc = ev.target.closest('[data-cancelar-venda]');
    if (!canc) return;
    var venda = ultimasVendas[Number(canc.dataset.cancelarVenda)] || {};
    if (venda.offline) {
      // Ainda não sincronizada: cancela local (sai da fila).
      abrirModal('Cancelar venda offline',
        '<form class="pm-pdv-form" id="pm-pdv-form-cancelar-offline2">' +
        '<p class="pm-pdv-muted">A venda ainda não sincronizou: cancelar remove da fila e nada é enviado ao Painel.</p>' +
        '<label>Motivo <input name="motivo" required autocomplete="off" /></label>' +
        '<div class="pm-pdv-actions"><button type="button" class="pm-pdv-btn" data-pm-fechar-modal>Voltar</button>' +
        '<button type="submit" class="pm-pdv-btn pm-pdv-btn-danger">Cancelar venda offline</button></div></form>');
      $('pm-pdv-form-cancelar-offline2').addEventListener('submit', function (e2) {
        e2.preventDefault();
        fecharModal();
        cancelarVendaOffline(venda.uuid, e2.target.motivo.value.trim());
      });
      return;
    }
    if (!permissao(config, 'cancelar')) { feedback('Cancelar venda exige administrador (configuração do PDV).', 'warn'); return; }
    abrirModal('Cancelar venda', '<form class="pm-pdv-form" id="pm-pdv-form-cancelar-venda">' +
      '<p class="pm-pdv-muted">Cancelar a venda <strong>' + esc(venda.venda_base_id ? '#' + venda.venda_base_id : '#' + (venda.id || '')) +
      '</strong> de ' + brl(venda.total_centavos || 0) + '. O Painel registra o cancelamento e estorna conforme a regra da base.</p>' +
      '<label>Motivo <input name="motivo" required autocomplete="off" /></label>' +
      '<div class="pm-pdv-actions"><button type="button" class="pm-pdv-btn" data-pm-fechar-modal>Voltar</button>' +
      '<button type="submit" class="pm-pdv-btn pm-pdv-btn-danger">Cancelar venda</button></div></form>');
    $('pm-pdv-form-cancelar-venda').addEventListener('submit', function (e2) {
      e2.preventDefault();
      var motivoCanc = e2.target.motivo.value.trim();
      var payloadCanc = {
        venda_pdv_id: venda.id || venda.venda_pdv_id,
        venda_uuid: venda.uuid || null,
        motivo: motivoCanc, uuid: uuid(),
        usuario_id: usuario.usuario_id || null,
        criado_em_local: new Date().toISOString()
      };
      var enfileirarCanc = function () {
        enfileirar('cancelamento', payloadCanc, payloadCanc.uuid).then(function () {
          fecharModal();
          feedback('Cancelamento guardado na fila offline; sincroniza ao reconectar.', 'warn');
        });
      };
      if (estaOffline()) { enfileirarCanc(); return; }
      postJson(root.dataset.urlCancelar, payloadCanc).then(function () {
        fecharModal();
        feedback('Venda cancelada via Painel.', 'ok');
        carregarVendas();
      }).catch(function (err) {
        if (err.rede) { conexaoOk = false; enfileirarCanc(); return; }
        erroModal(err.message);
      });
    });
  });

  // ---- Finalizar / cancelar a venda em curso ----
  function limparVenda() {
    fecharCobranca(false);
    itens = [];
    origem = null;
    itensCancelados = [];
    vendaUuid = uuid();
    $('pm-pdv-desconto-total').value = '';
    selecionarCliente(null);
    renderPagamentos();
    renderItens();
    buscaEl.value = '';
    buscaEl.focus();
  }
  function finalizarOffline(payload, calc) {
    if (!offlineAtivo()) {
      erroCobranca('Sem conexão e modo offline desativado na configuração: a venda continua na tela.', 'err');
      return;
    }
    payload.offline = true;
    payload.total_centavos = calc.totais.total;
    payload.usuario_id = usuario.usuario_id || null;
    enfileirar('venda', payload, payload.uuid).then(function () {
      ultimasVendas.unshift({
        uuid: payload.uuid, offline: true, status: 'aguardando',
        total_centavos: calc.totais.total, troco_centavos: calc.troco,
        desconto_total_centavos: payload.desconto_total_centavos,
        itens: payload.itens, pagamentos: payload.pagamentos,
        cliente_nome: payload.cliente_nome || '',
        criado_em: new Date().toLocaleString('pt-BR')
      });
      salvarSessaoLocal();
      renderVendas();
      feedback('Venda OFFLINE guardada na fila (' + brl(calc.totais.total) +
        (calc.troco ? ', troco ' + brl(calc.troco) : '') +
        '). Sincroniza sozinha ao reconectar — comprovante marcado OFFLINE.', 'warn');
      fecharCobranca(false);
      imprimirComprovante({
        itens: payload.itens, pagamentos: payload.pagamentos,
        total_centavos: calc.totais.total, troco_centavos: calc.troco,
        desconto_total_centavos: payload.desconto_total_centavos,
        cliente_nome: payload.cliente_nome || '',
        origem_tipo: payload.origem_tipo, origem_id: payload.origem_id,
        caixa_nome: (turno && turno.caixa_nome) || '', terminal_nome: (estado.terminal && estado.terminal.nome) || '',
        operador: usuario.usuario_nome, offline: true, uuid: payload.uuid
      }, true);
      limparVenda();
    });
  }
  // Validação de envio da venda (v1.4.1): nenhum campo de valor/
  // quantidade inválido, negativo ou acima do permitido finaliza —
  // mensagem clara e foco no campo. Devolve a mensagem ou null.
  function validarCamposVenda() {
    var erro = validarMoedaCampo($('pm-pdv-desconto-total'), 'Desconto no total', false);
    if (erro) return erro;
    var linhas = document.querySelectorAll('#pm-pdv-itens tr[data-indice]');
    for (var i = 0; i < itens.length; i++) {
      var item = itens[i], tr = linhas[i];
      var qtdEl = tr ? tr.querySelector('.pm-pdv-item-qtd') : null;
      var precoEl = tr ? tr.querySelector('.pm-pdv-item-preco') : null;
      var descEl = tr ? tr.querySelector('.pm-pdv-item-desconto') : null;
      if (!(Number(item.quantidade) > 0) || !isFinite(Number(item.quantidade))) {
        return marcarInvalido(qtdEl, 'Quantidade de "' + item.descricao +
          '": informe só números inteiros a partir de 1.');
      }
      if (qtdEl && !inteiroValido(qtdEl.value, 1, 999999) &&
          Number(qtdEl.value) !== Number(item.quantidade)) {
        return marcarInvalido(qtdEl, 'Quantidade de "' + item.descricao +
          '": informe só números inteiros a partir de 1.');
      }
      erro = validarMoedaCampo(precoEl, 'Preço de "' + item.descricao + '"', false) ||
        validarMoedaCampo(descEl, 'Desconto de "' + item.descricao + '"', false);
      if (erro) return erro;
      if (!(item.preco_centavos >= 0) || !(item.desconto_centavos >= 0)) {
        return marcarInvalido(precoEl, 'Preço/desconto de "' + item.descricao +
          '" não pode ser negativo.');
      }
      if (item.desconto_centavos > Math.round(item.quantidade * item.preco_centavos)) {
        return marcarInvalido(descEl, 'Desconto de "' + item.descricao +
          '" maior que o valor do item (' +
          brl(Math.round(item.quantidade * item.preco_centavos)) + ').');
      }
    }
    var subtotal = itens.reduce(function (s, it) { return s + subtotalItem(it); }, 0);
    if (!origem && parseCentavos($('pm-pdv-desconto-total').value) > subtotal) {
      return marcarInvalido($('pm-pdv-desconto-total'),
        'Desconto no total maior que o subtotal (' + brl(subtotal) + ').');
    }
    var formasEls = document.querySelectorAll('#pm-pdv-pagamentos [data-forma]:not(:disabled)');
    for (var j = 0; j < formasEls.length; j++) {
      erro = validarMoedaCampo(formasEls[j],
        'Valor em ' + (ROTULOS[formasEls[j].dataset.forma] || formasEls[j].dataset.forma), false);
      if (erro) return erro;
    }
    var recebidoEl = $('pm-pdv-recebido-dinheiro');
    erro = validarMoedaCampo(recebidoEl, 'Recebido em dinheiro', false);
    if (erro) return erro;
    var dinheiroEl = document.querySelector('#pm-pdv-pagamentos [data-forma="dinheiro"]');
    if (recebidoEl && dinheiroEl && recebidoEl.value.trim() &&
        parseCentavos(recebidoEl.value) < parseCentavos(dinheiroEl.value)) {
      return marcarInvalido(recebidoEl, 'Recebido em dinheiro (' +
        brl(parseCentavos(recebidoEl.value)) + ') menor que o valor em dinheiro (' +
        brl(parseCentavos(dinheiroEl.value)) + '): confira o troco.');
    }
    return null;
  }
  function finalizar() {
    if (!turnoAbertoLocal()) { erroCobranca('Abra o caixa antes de vender.', 'warn'); return; }
    if (!itens.length) { erroCobranca('Adicione pelo menos um item (F2).', 'warn'); buscaEl.focus(); return; }
    var erroCampos = validarCamposVenda();
    if (erroCampos) {
      erroCobranca(erroCampos, 'err');
      // Campo inválido fora do modal (item/desconto): fecha o modal
      // e foca o campo — foco nunca fica preso atrás do overlay.
      if (cobrancaAberta() && document.activeElement &&
          !cobrancaModal.contains(document.activeElement)) {
        var campoInvalido = document.activeElement;
        fecharCobranca(false); campoInvalido.focus();
        if (campoInvalido.select) campoInvalido.select();
      }
      return;
    }
    var calc = recalcular();
    if (config.exigir_cliente && !cliente) {
      erroCobranca('A configuração exige cliente identificado para finalizar (F7).', 'warn');
      chamarCliente(); return;
    }
    if (!cliente && calc.pagamentos.some(function (pg) { return pg.forma === 'fiado' && pg.valor_centavos > 0; })) {
      erroCobranca('Fiado/crediário exige cliente identificado (F7): busque, cadastre ou selecione o cliente.', 'warn');
      chamarCliente(); return;
    }
    var descontoOrigem = origem ? (origem.desconto_centavos || 0) : 0;
    if (calc.totais.descontoTotal > descontoOrigem && !permissao(config, 'desconto')) {
      erroCobranca('Desconto exige administrador (configuração do PDV).', 'warn'); return;
    }
    var maxPct = Number(config.desconto_max_pct != null ? config.desconto_max_pct : config.desconto_maximo_percentual) || 0;
    if (maxPct > 0 && calc.totais.subtotal > 0 && ((calc.totais.descontoTotal - descontoOrigem) / calc.totais.subtotal) * 100 > maxPct) {
      erroCobranca('Desconto acima do máximo configurado (' + maxPct + '%).', 'warn'); return;
    }
    if (calc.pago < calc.totais.total) {
      erroCobranca('Pagamento incompleto: faltam ' + brl(calc.totais.total - calc.pago) + '.', 'warn');
      var primeiro = document.querySelector('#pm-pdv-pagamentos [data-forma]:not(:disabled)');
      if (primeiro) primeiro.focus();
      return;
    }
    if (estaOffline() && calc.pagamentos.some(function (pg) { return pg.forma === 'fiado' && pg.valor_centavos > 0; })) {
      erroCobranca('Fiado/Pagar Depois BLOQUEADO offline: o limite do cliente no cache pode estar desatualizado. Receba em dinheiro/PIX/cartão ou aguarde a conexão.', 'warn');
      return;
    }
    if (estaOffline() && origem) {
      erroCobranca('Venda importada de Pedido/OS exige conexão para finalizar (validação na base). A venda continua na tela.', 'warn');
      return;
    }
    var btn = $('pm-pdv-btn-finalizar');
    btn.disabled = true;
    btn.textContent = 'Finalizando…';
    var payload = {
      uuid: vendaUuid,
      turno_id: turno.id || null,
      turno_uuid: turno.uuid || null,
      cliente_id: cliente ? cliente.id : null,
      cliente_nome: cliente ? cliente.nome : (clientePadrao() ? clientePadrao().nome : ''),
      vendedor_id: (window.__pmPdvVendedorId || usuario.usuario_id || null),
      suspensa_uuid: window.__pmPdvSuspensaUuid || null,
      itens: itens.map(function (i) {
        return {
          produto_id: i.produto_id, codigo: i.codigo || '', descricao: i.descricao, quantidade: i.quantidade,
          preco_unitario_centavos: i.preco_centavos, desconto_centavos: i.desconto_centavos,
          serial: i.serial || '', garantia_meses: i.garantia_meses || 0,
          fracionado: !!i.fracionado, pesavel: !!i.pesavel,
          ja_na_base: !!i.ja_na_base, servico_id: i.servico_id || null
        };
      }),
      desconto_total_centavos: calc.totais.descontoTotal,
      origem_tipo: origem ? origem.tipo : null,
      origem_id: origem ? origem.id : null,
      pagamentos: calc.pagamentos,
      dispositivo: navigator.userAgent || '',
      criado_em_local: new Date().toISOString()
    };
    if (estaOffline()) {
      btn.disabled = false;
      btn.textContent = 'Finalizar venda (F4)';
      finalizarOffline(payload, calc);
      return;
    }
    var enviarFinalizar = function () { return postJson(root.dataset.urlFinalizar, payload); };
    enviarFinalizar().catch(function (err) {
      // Pagar Depois acima do limite com confirmação permitida: o
      // operador confirma e reenvia o MESMO uuid (nada foi gravado).
      if (err.code === 'CREDIARIO_CONFIRMAR' && window.confirm(err.message + '\n\nConfirmar mesmo assim?')) {
        payload.crediario_confirmado = true;
        return enviarFinalizar();
      }
      throw err;
    }).then(function (data) {
      var total = data.total_centavos != null ? data.total_centavos : calc.totais.total;
      var troco = data.troco_centavos != null ? data.troco_centavos : calc.troco;
      feedback('Venda finalizada' + (data.os_faturada ? ' (OS faturada na base)' : (data.venda_base_id ? ' (nº ' + data.venda_base_id + ' na base)' : '')) +
        (origem && origem.tipo === 'pedido' ? ' — pedido ' + (origem.codigo || ('#' + origem.id)) + ' marcado como faturado' : '') +
        ' — total ' + brl(total) + (troco ? ', troco ' + brl(troco) : '') + '.', 'ok');
      imprimirComprovante({
        itens: payload.itens, pagamentos: payload.pagamentos,
        total_centavos: total, troco_centavos: troco,
        desconto_total_centavos: payload.desconto_total_centavos,
        venda_base_id: data.venda_base_id,
        cliente_nome: cliente ? cliente.nome : (payload.cliente_nome || ''),
        cliente_documento: cliente ? (cliente.documento || cliente.cpf_cnpj || '') : '',
        origem_tipo: payload.origem_tipo, origem_id: payload.origem_id,
        caixa_nome: (turno && turno.caixa_nome) || '', terminal_nome: (estado.terminal && estado.terminal.nome) || '',
        operador: usuario.usuario_nome
      }, true);
      window.__pmPdvSuspensaUuid = null;
      window.__pmPdvPixTxid = null;
      if (config.gaveta_ativa) abrirGaveta();
      limparVenda();
      carregarVendas();
    }).catch(function (err) {
      if (err.rede && !origem) {
        // Caiu a rede no envio: mesma venda (mesmo UUID) vai p/ a
        // fila — se o servidor tiver gravado, o sync não duplica.
        conexaoOk = false;
        finalizarOffline(payload, calc);
        return;
      }
      // Recusa do servidor: mantém o MESMO uuid e a venda na tela.
      erroCobranca(err.message + ' A venda continua na tela; tente finalizar de novo.', 'err');
    }).finally(function () {
      btn.disabled = false;
      btn.textContent = 'Finalizar venda (F4)';
    });
  }
  $('pm-pdv-btn-finalizar').addEventListener('click', finalizar);
  function cancelarVendaEmCurso() {
    if (!itens.length) { feedback('Não há venda em curso para cancelar.', 'warn'); return; }
    if (!permissao(config, 'cancelar')) { feedback('Cancelar venda exige administrador (configuração do PDV).', 'warn'); return; }
    abrirModal('Cancelar venda em curso', '<form class="pm-pdv-form" id="pm-pdv-form-cancelar-curso">' +
      '<p class="pm-pdv-muted">Descartar os ' + itens.length + ' item(ns) da tela (nada foi gravado ainda).</p>' +
      '<label>Motivo <input name="motivo" required autocomplete="off" /></label>' +
      '<div class="pm-pdv-actions"><button type="button" class="pm-pdv-btn" data-pm-fechar-modal>Voltar</button>' +
      '<button type="submit" class="pm-pdv-btn pm-pdv-btn-danger">Cancelar venda</button></div></form>');
    $('pm-pdv-form-cancelar-curso').addEventListener('submit', function (ev) {
      ev.preventDefault();
      fecharModal();
      limparVenda();
      feedback('Venda em curso cancelada (' + ev.target.motivo.value.trim() + ').', 'warn');
    });
  }
  $('pm-pdv-btn-cancelar-venda').addEventListener('click', cancelarVendaEmCurso);

  // ---- Sangria / suprimento ----
  function movimentacao(tipo) {
    if (!turnoAbertoLocal()) { feedback('Abra o caixa antes.', 'warn'); return; }
    // Autenticação de admin no ato (padrão ligado): autorização
    // PONTUAL — não faz logoff, não troca o usuário logado, não
    // mexe em turno/venda em andamento; senha nunca é guardada
    // (nem localStorage/cache/fila/log) e o campo é limpo ao enviar.
    var exigeAutenticacao = config.movimentacao_exige_autenticacao_admin !== false;
    if (exigeAutenticacao && estaOffline()) {
      feedback('Sem conexão: sangria/suprimento exige autenticação de administrador online e fica bloqueado offline. A venda continua.', 'warn');
      return;
    }
    var titulo = tipo === 'sangria' ? 'Sangria (retirada)' : 'Suprimento (reforço)';
    abrirModal(titulo, '<form class="pm-pdv-form" id="pm-pdv-form-movimentacao" autocomplete="off">' +
      '<label>Valor (R$) <input name="valor" data-pm-moeda inputmode="decimal" pattern="[0-9]*[,.]?[0-9]*" required placeholder="0,00" autocomplete="off" /></label>' +
      '<label>Motivo <input name="motivo" required autocomplete="off" placeholder="Ex.: depósito no banco, troco…" /></label>' +
      (exigeAutenticacao
        ? '<fieldset><legend>Autorização do administrador de Frente de Caixa</legend>' +
          '<p class="pm-pdv-muted">ID/leitor + senha do administrador (pmPdvAdmin), só para autorizar esta movimentação. ' +
          'O operador logado, o turno e a venda em andamento não mudam.</p>' +
          '<label>ID do administrador (ou leia o crachá) <input name="autorizador_identificador" required autocomplete="off" inputmode="numeric" placeholder="ID do administrador" /></label>' +
          '<label>Senha do administrador <input name="autorizador_senha" type="password" required autocomplete="new-password" placeholder="Senha do administrador" /></label></fieldset>'
        : '') +
      '<div class="pm-pdv-actions"><button type="button" class="pm-pdv-btn" data-pm-fechar-modal>Voltar (Esc)</button>' +
      '<button type="submit" class="pm-pdv-btn pm-pdv-btn-primary">Registrar (Enter)</button></div></form>');
    $('pm-pdv-form-movimentacao').addEventListener('submit', function (ev) {
      ev.preventDefault();
      var f = ev.target;
      var erroValor = validarMoedaCampo(f.valor, 'Valor', true);
      if (erroValor) { erroModal(erroValor); return; }
      var valor = parseCentavos(f.valor.value);
      var payloadMov = {
        turno_id: turno.id || null, turno_uuid: turno.uuid || null,
        tipo: tipo, valor_centavos: valor,
        motivo: f.motivo.value.trim(), uuid: uuid(),
        usuario_id: usuario.usuario_id || null,
        criado_em_local: new Date().toISOString()
      };
      if (exigeAutenticacao) {
        payloadMov.autorizador_identificador = f.autorizador_identificador.value.trim();
        payloadMov.autorizador_senha = f.autorizador_senha.value;
        f.autorizador_senha.value = ''; // senha não fica no campo nem é guardada
      }
      var enfileirarMov = function () {
        // Senha/autorizador nunca entram na fila offline.
        delete payloadMov.autorizador_senha;
        delete payloadMov.autorizador_identificador;
        enfileirar('movimentacao', payloadMov, payloadMov.uuid).then(function () {
          fecharModal();
          feedback((tipo === 'sangria' ? 'Sangria' : 'Suprimento') + ' de ' + brl(valor) +
            ' guardado na fila offline; sincroniza ao reconectar.', 'warn');
          buscaEl.focus();
        });
      };
      if (estaOffline()) {
        if (exigeAutenticacao) {
          erroModal('Sem conexão: sangria/suprimento exige autenticação de administrador online e fica bloqueado offline.');
          return;
        }
        enfileirarMov(); return;
      }
      postJson(root.dataset.urlMovimentacao, payloadMov).then(function (data) {
        delete payloadMov.autorizador_senha;
        fecharModal();
        var aut = data && data.autorizador && data.autorizador.nome
          ? ' Autorizado por ' + data.autorizador.nome + '.' : '';
        feedback((tipo === 'sangria' ? 'Sangria' : 'Suprimento') + ' de ' + brl(valor) + ' registrado via Painel.' + aut, 'ok');
        buscaEl.focus();
      }).catch(function (err) {
        delete payloadMov.autorizador_senha;
        if (err.rede && !exigeAutenticacao) { conexaoOk = false; enfileirarMov(); return; }
        // Recusa (sem admin/senha errada/sem permissão): modal fica,
        // sessão/turno/venda intactos, senha limpa p/ nova tentativa.
        erroModal(err.message);
        var campoSenha = f.querySelector('[name="autorizador_senha"]');
        if (campoSenha) { campoSenha.value = ''; campoSenha.focus(); }
      });
    });
  }
  $('pm-pdv-btn-sangria').addEventListener('click', function () { movimentacao('sangria'); });
  $('pm-pdv-btn-suprimento').addEventListener('click', function () { movimentacao('suprimento'); });

  // ---- Fechamento com conferência por forma + senha (3.2.4) ----
  var fechamentoUuid = null;
  $('pm-pdv-btn-fechar-caixa').addEventListener('click', function () {
    if (!turnoAbertoLocal()) return;
    if (itens.length) { feedback('Finalize ou cancele a venda em curso antes de fechar o caixa.', 'warn'); return; }
    // Esperado por forma: do turno (se o backend mandar) ou somado das
    // vendas carregadas; o contado é digitado e a diferença aparece.
    var esperado = {};
    var fonte = turno.esperado_por_forma || turno.totais_por_forma || null;
    if (fonte && typeof fonte === 'object') {
      Object.keys(fonte).forEach(function (forma) {
        var v = fonte[forma];
        esperado[forma] = typeof v === 'object'
          ? (v.esperado_centavos != null ? Number(v.esperado_centavos) : Number(v.total_centavos) || 0)
          : Number(v) || 0;
      });
    } else {
      ultimasVendas.forEach(function (v) {
        if (v.status === 'cancelada' || v.cancelada_em) return;
        (v.pagamentos || []).forEach(function (p) {
          esperado[p.forma] = (esperado[p.forma] || 0) + (Number(p.valor_centavos) || 0);
        });
      });
      if (turno.fundo_troco_centavos) esperado.dinheiro = (esperado.dinheiro || 0) + Number(turno.fundo_troco_centavos);
      // Movimentações ainda na fila offline entram na conferência.
      filaOps.forEach(function (op) {
        if (op.tipo !== 'movimentacao') return;
        var v = Number((op.payload || {}).valor_centavos) || 0;
        esperado.dinheiro = (esperado.dinheiro || 0) +
          ((op.payload || {}).tipo === 'suprimento' ? v : -v);
      });
    }
    var linhas = formas.map(function (f) {
      var esp = esperado[f.forma] || 0;
      return '<div class="pm-pdv-pag-linha"><label>' + esc(f.rotulo) +
        ' <span class="pm-pdv-muted">(esperado ' + brl(esp) + ')</span></label>' +
        '<input data-contado="' + esc(f.forma) + '" data-esperado="' + esp + '" data-pm-moeda inputmode="decimal" pattern="[0-9]*[,.]?[0-9]*" placeholder="0,00" autocomplete="off" />' +
        '<span class="pm-pdv-muted" data-diferenca="' + esc(f.forma) + '"></span></div>';
    }).join('');
    abrirModal('Fechar caixa — conferência', '<form class="pm-pdv-form" id="pm-pdv-form-fechar" autocomplete="off">' +
      '<p class="pm-pdv-muted">Conte o dinheiro e confira cada forma. A diferença (contado − esperado) aparece ao digitar e fica registrada no fechamento.</p>' +
      linhas +
      // Senha p/ fechar (3.2.4): próprio operador (só senha) ou
      // administrador (ID + senha). Só fecha com o backend
      // confirmando — sem confirmação, o caixa continua aberto.
      '<fieldset><legend>Senha para fechar</legend>' +
      '<p class="pm-pdv-muted">Sua senha de operador, ou ID + senha de um administrador. O fechamento só vale com a confirmação do servidor.</p>' +
      '<label>ID do administrador (vazio = você, operador logado) <input name="identificador_confirmacao" autocomplete="off" inputmode="numeric" placeholder="ID do administrador" /></label>' +
      '<label>Senha <input name="senha_confirmacao" type="password" required autocomplete="new-password" placeholder="Senha do operador ou do administrador" /></label></fieldset>' +
      '<div class="pm-pdv-actions"><button type="button" class="pm-pdv-btn" data-pm-fechar-modal>Voltar</button>' +
      '<button type="submit" class="pm-pdv-btn pm-pdv-btn-danger" id="pm-pdv-btn-confirmar-fechar">Fechar caixa</button></div></form>');
    modalCorpo.querySelectorAll('[data-contado]').forEach(function (input) {
      input.addEventListener('input', function () {
        var dif = parseCentavos(input.value) - Number(input.dataset.esperado || 0);
        var alvo = modalCorpo.querySelector('[data-diferenca="' + input.dataset.contado + '"]');
        alvo.textContent = input.value ? 'Diferença: ' + brl(dif) + (dif === 0 ? ' (confere)' : dif > 0 ? ' (sobra)' : ' (falta)') : '';
      });
    });
    $('pm-pdv-form-fechar').addEventListener('submit', function (ev) {
      ev.preventDefault();
      var erroContado = null;
      modalCorpo.querySelectorAll('[data-contado]').forEach(function (input) {
        if (!erroContado) {
          erroContado = validarMoedaCampo(input,
            'Contado em ' + (ROTULOS[input.dataset.contado] || input.dataset.contado), false);
        }
      });
      if (erroContado) { erroModal(erroContado); return; }
      var contado = {};
      modalCorpo.querySelectorAll('[data-contado]').forEach(function (input) {
        contado[input.dataset.contado] = parseCentavos(input.value);
      });
      var campoSenhaFechar = ev.target.senha_confirmacao;
      if (!campoSenhaFechar.value) {
        erroModal('Informe a senha (operador logado ou administrador) para fechar o caixa.');
        campoSenhaFechar.focus(); return;
      }
      if (estaOffline()) {
        campoSenhaFechar.value = '';
        erroModal('Sem conexão: o caixa só fecha com a confirmação do servidor. Reconecte e tente de novo — nada foi fechado.');
        return;
      }
      if (!fechamentoUuid) fechamentoUuid = uuid(); // retry não duplica o fechamento
      var payloadFechar = {
        turno_id: turno.id || null, turno_uuid: turno.uuid || null,
        contado: contado, uuid: fechamentoUuid,
        identificador_confirmacao: ev.target.identificador_confirmacao.value.trim() || null,
        senha_confirmacao: campoSenhaFechar.value,
        usuario_id: usuario.usuario_id || null,
        criado_em_local: new Date().toISOString()
      };
      campoSenhaFechar.value = ''; // senha não fica no campo nem é guardada
      var btnConfirmarFechar = $('pm-pdv-btn-confirmar-fechar');
      if (btnConfirmarFechar) { btnConfirmarFechar.disabled = true; btnConfirmarFechar.textContent = 'Confirmando…'; }
      postJson(root.dataset.urlFechar, payloadFechar).then(function (data) {
        fechamentoUuid = null;
        lsGravar('venda_em_curso', null);
        fecharModal();
        var divergencias = data.divergencias || data.conferencia || null;
        var msg = 'Caixa fechado via Painel.';
        if (divergencias && typeof divergencias === 'object') {
          var partes = Object.keys(divergencias).map(function (forma) {
            var d = divergencias[forma] || {};
            var dif = d.diferenca_centavos != null ? Number(d.diferenca_centavos)
              : (Number(d.contado_centavos) || 0) - (Number(d.esperado_centavos) || 0);
            return (ROTULOS[forma] || forma) + ': ' + (dif === 0 ? 'confere' : 'diferença ' + brl(dif));
          });
          if (partes.length) msg += ' ' + partes.join(' · ') + '.';
        }
        feedback(msg, 'ok');
        limparVenda();
        // Redução Z (v1.6.16): pergunta se quer imprimir, sem
        // travar — Imprimir sai na bobina configurada; Não/Esc/
        // fechar segue p/ a tela de caixa fechado. Reimprimir depois
        // é na Retaguarda (conferência de fechamentos).
        var z = data.reducao_z || null;
        if (z && data.perguntar_imprimir) {
          posFechamentoCallback = function () {
            getJson(root.dataset.urlEstado).then(aplicarEstado).catch(function () {});
          };
          abrirModal('Caixa fechado — Redução Z nº ' + (z.numero != null ? z.numero : '—'),
            '<p class="pm-pdv-muted">Fechamento registrado e aguardando conferência na Retaguarda.' +
            ' Esperado ' + brl(z.esperado_total_centavos || 0) +
            ' · Contado ' + (z.contado_total_centavos == null ? 'sem contagem' : brl(z.contado_total_centavos)) +
            ' · Diferença ' + (z.diferenca_total_centavos == null ? '—' : brl(z.diferenca_total_centavos)) +
            '.</p><p><strong>Imprimir a Redução Z?</strong></p>' +
            '<div class="pm-pdv-actions">' +
            '<button type="button" class="pm-pdv-btn" data-z-nao>Não imprimir</button>' +
            '<button type="button" class="pm-pdv-btn pm-pdv-btn-primary" data-z-imprimir>Imprimir</button>' +
            '</div>');
          modal.dataset.pmReducaoZ = '1';
          var btnImp = modalCorpo.querySelector('[data-z-imprimir]');
          var btnNao = modalCorpo.querySelector('[data-z-nao]');
          if (btnImp) {
            btnImp.focus();
            btnImp.addEventListener('click', function () {
              imprimirBobina(htmlReducaoZ(z, config), config);
              fecharModal();
            });
          }
          if (btnNao) btnNao.addEventListener('click', function () { fecharModal(); });
          return;
        }
        return getJson(root.dataset.urlEstado).then(aplicarEstado);
      }).catch(function (err) {
        // Sem confirmação do backend o caixa NÃO fecha (nem offline
        // na fila): modal fica com a conferência p/ tentar de novo.
        if (btnConfirmarFechar) { btnConfirmarFechar.disabled = false; btnConfirmarFechar.textContent = 'Fechar caixa'; }
        erroModal(err.rede
          ? 'Sem confirmação do servidor (' + err.message + '): o caixa continua aberto. Confira a conexão e tente de novo.'
          : err.message);
        var cs = document.querySelector('#pm-pdv-form-fechar [name="senha_confirmacao"]');
        if (cs) cs.focus();
      });
    });
  });

  // ---- Importar Pedido/OS (rotas pdv/importar_* via Painel) ----
  var importModal = $('pm-pdv-import-modal');
  var importPrevia = null; // prévia confirmável {origem, cliente, itens, desconto_geral_centavos, total_centavos}
  function erroImport(msg) {
    var el = $('pm-pdv-import-erro');
    if (!el) return;
    el.textContent = msg || '';
    el.hidden = !msg;
  }
  function urlImport(tipo) {
    return tipo === 'os' ? root.dataset.urlImportarOs : root.dataset.urlImportarPedido;
  }
  function abrirImport(tipo) {
    if (!importModal) return false;
    if (estaOffline()) {
      feedback('Importar Pedido/OS exige conexão (consulta e validação na base). Offline, venda direta pelo cache.', 'warn');
      return false;
    }
    tipo = tipo === 'os' ? 'os' : 'pedido';
    importModal.dataset.tipo = tipo;
    var caixa = $('pm-pdv-import-caixa');
    if (caixa) caixa.dataset.tipo = tipo;
    $('pm-pdv-import-titulo').textContent = tipo === 'os' ? 'Importar OS' : 'Importar Pedido';
    var qrBox = $('pm-pdv-qr-os');
    if (qrBox) qrBox.hidden = false; // QR de OS e de pedido nas duas abas
    pararCameraQr();
    importModal.querySelectorAll('[data-import-tipo]').forEach(function (aba) {
      aba.classList.toggle('pm-pdv-ativa', aba.dataset.importTipo === tipo);
    });
    erroImport('');
    importPrevia = null;
    $('pm-pdv-import-previa').hidden = true;
    $('pm-pdv-import-confirmar').disabled = true;
    importModal.hidden = false;
    buscarImport();
    var busca = $('pm-pdv-import-busca');
    if (busca) busca.focus();
    return true;
  }
  // v1.6.39 (Edgar): sem botões de importar na tela do caixa.
  // Importação é (a) bipando/digitando na pesquisa de produtos o
  // QR/código de OS/pedido + Enter, ou (b) pelo modal (F3), onde
  // busca/escolhe por teclado. Código de produto/EAN continua
  // adicionando produto; só padrões inequívocos de OS/pedido
  // importam (número puro continua sendo produto/id na busca).
  function detectarCodigoImportacao(termo) {
    var t = String(termo || '').trim();
    if (!t) return null;
    if (/^PMOS1\s*:/i.test(t)) return { tipo: 'os', conteudo: t };
    if (/^PMPEDIDO1\s*:/i.test(t)) return { tipo: 'pedido', conteudo: t };
    if (/^PMLOTE1\s*:/i.test(t)) return { tipo: 'os', conteudo: t };
    if (/^\{\s*"pm"\s*:\s*"os"/i.test(t)) return { tipo: 'os', conteudo: t };
    if (/^\{\s*"pm"\s*:\s*"pedido"/i.test(t)) return { tipo: 'pedido', conteudo: t };
    var mOs = t.match(/^OS[\s:#-]*(\d+)$/i);
    if (mOs) return { tipo: 'os', id: Number(mOs[1]) };
    var mPed = t.match(/^PED(?:IDO)?[\s:#-]*(\d+)$/i);
    if (mPed) return { tipo: 'pedido', id: Number(mPed[1]) };
    return null;
  }
  function importarDaBusca(termo) {
    var cod = detectarCodigoImportacao(termo);
    if (!cod) return false;
    if (!abrirImport(cod.tipo)) { buscaEl.focus(); return true; }
    if (cod.id) previaImport(cod.id);
    else {
      var campoQr = $('pm-pdv-qr-conteudo');
      if (campoQr) campoQr.value = cod.conteudo;
      importarQrOs(cod.conteudo);
    }
    return true;
  }
  function fecharImport() { pararCameraQr(); if (importModal) importModal.hidden = true; }
  // Importar OS pelo QR code (v1.6.3): conteúdo lido pelo leitor de
  // código, digitado/colado ou pela câmera (BarcodeDetector quando o
  // aparelho tem). Formato documentado em docs/QR-OS.md:
  // PMOS1:os=<id>;base=<base> — sem dados sensíveis; quem valida
  // formato/base e devolve a prévia é o Painel (pdv/importar_os).
  var qrStream = null, qrTimer = null;
  function pararCameraQr() {
    if (qrTimer) { clearInterval(qrTimer); qrTimer = null; }
    if (qrStream) { qrStream.getTracks().forEach(function (tr) { tr.stop(); }); qrStream = null; }
    var video = $('pm-pdv-qr-video');
    if (video) { video.hidden = true; video.srcObject = null; }
    var btn = $('pm-pdv-qr-camera');
    if (btn) btn.textContent = '📷 Câmera';
  }
  function descricaoServicoDe(p) {
    if (!p) return '';
    return String(p.descricao_servico || p.servico_descricao || p.descricao ||
      (p.os && (p.os.descricao_servico || p.os.descricao)) ||
      (p.origem && p.origem.descricao_servico) || '').trim();
  }
  function garantiaTextoDe(p, item) {
    var fonte = item || p || {};
    if (fonte.garantia_texto) return String(fonte.garantia_texto);
    if (fonte.garantia_meses != null && Number(fonte.garantia_meses) > 0) {
      return Number(fonte.garantia_meses) + (Number(fonte.garantia_meses) === 1 ? ' mês' : ' meses');
    }
    if (fonte.garantia_dias != null && Number(fonte.garantia_dias) > 0) {
      return Number(fonte.garantia_dias) + ' dias';
    }
    if (fonte.garantia) return String(fonte.garantia);
    return '';
  }
  // Prévia única (lista ou QR): OS mostra descrição do serviço e
  // garantia só exibida (sem campo editável em nenhum dos dois).
  function renderPreviaImport(p) {
    importPrevia = p;
    var tipo = (p.origem && p.origem.tipo) || importModal.dataset.tipo || 'pedido';
    importModal.dataset.tipo = tipo;
    var caixaImport = $('pm-pdv-import-caixa');
    if (caixaImport) caixaImport.dataset.tipo = tipo;
    $('pm-pdv-import-titulo').textContent = tipo === 'os' ? 'Importar OS' : 'Importar Pedido';
    importModal.querySelectorAll('[data-import-tipo]').forEach(function (aba) {
      aba.classList.toggle('pm-pdv-ativa', aba.dataset.importTipo === tipo);
    });
    $('pm-pdv-import-origem').textContent = p.origem
      ? (tipo === 'os' ? 'OS #' + p.origem.id : 'Pedido ' + (p.origem.codigo || ('#' + p.origem.id)))
      : '—';
    $('pm-pdv-import-cliente').textContent = p.cliente && p.cliente.nome ? p.cliente.nome : '—';
    var descricao = descricaoServicoDe(p);
    $('pm-pdv-import-descricao').hidden = !descricao;
    $('pm-pdv-import-descricao-texto').textContent = descricao;
    var garantia = garantiaTextoDe(p);
    $('pm-pdv-import-garantia-linha').hidden = !garantia;
    $('pm-pdv-import-garantia').textContent = garantia || '—';
    $('pm-pdv-import-itens').innerHTML = (p.itens || []).map(function (i) {
      var g = garantiaTextoDe(null, i);
      var descItem = String(i.descricao_servico || '').trim();
      return '<li><span>' + esc(i.quantidade) + ' × ' + esc(i.descricao) +
        (descItem && descItem !== descricao ? '<br /><span class="pm-pdv-muted">' + esc(descItem) + '</span>' : '') +
        (g ? '<br /><span class="pm-pdv-muted">Garantia: ' + esc(g) + '</span>' : '') +
        '</span><strong>' + brl(Math.round(i.quantidade * i.preco_unitario_centavos) - (i.desconto_centavos || 0)) + '</strong></li>';
    }).join('');
    $('pm-pdv-import-total').textContent = brl(p.total_centavos || 0);
    var credito = p.credito_troca_centavos != null ? p.credito_troca_centavos : (p.desconto_geral_centavos || 0);
    $('pm-pdv-import-credito').textContent = brl(credito || 0);
    $('pm-pdv-import-previa').hidden = false;
    $('pm-pdv-import-confirmar').disabled = false;
    $('pm-pdv-import-confirmar').focus();
    if (p.avisos && p.avisos.length) erroImport(p.avisos.join(' '));
  }
  function importarQrOs(conteudo) {
    conteudo = String(conteudo || '').trim();
    if (!conteudo) { erroImport('Leia, digite ou cole o conteúdo do QR da etiqueta (OS ou pedido).'); return; }
    erroImport('');
    // QR de OS e de pedido resolvem na rota importar_os (cross-import
    // do Painel); postar PMPEDIDO1 na rota de pedidos recusa pedindo
    // pedido_id (provado no ambiente em 2026-12-11). A aba/título
    // acompanham a origem que a prévia devolver.
    postJson(urlImport('os'), { qr: conteudo }).then(function (data) {
      renderPreviaImport(data.previa || data);
      pararCameraQr();
    }).catch(function (err) { erroImport(err.message); });
  }
  function alternarCameraQr() {
    var video = $('pm-pdv-qr-video'), btn = $('pm-pdv-qr-camera');
    if (qrStream) { pararCameraQr(); return; }
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || !window.BarcodeDetector) {
      erroImport('Câmera/leitor de QR não disponível neste aparelho/navegador: use o leitor de código ou digite/cole o conteúdo do QR.');
      return;
    }
    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false })
      .then(function (stream) {
        qrStream = stream;
        video.srcObject = stream; video.hidden = false;
        if (btn) btn.textContent = 'Parar câmera';
        var detector = new BarcodeDetector({ formats: ['qr_code'] });
        qrTimer = setInterval(function () {
          detector.detect(video).then(function (codigos) {
            if (codigos && codigos.length && codigos[0].rawValue) {
              var campo = $('pm-pdv-qr-conteudo');
              if (campo) campo.value = codigos[0].rawValue;
              importarQrOs(codigos[0].rawValue);
            }
          }).catch(function () {});
        }, 400);
      }).catch(function (err) {
        erroImport('Não foi possível abrir a câmera (' + (err && err.name ? err.name : 'erro') +
          '): permita a câmera ou use o leitor/digite o conteúdo do QR.');
      });
  }
  function buscarImport(focarPrimeiro) {
    if (!importModal) return;
    var tipo = importModal.dataset.tipo || 'pedido';
    var busca = ($('pm-pdv-import-busca').value || '').trim();
    var box = $('pm-pdv-import-resultados');
    box.innerHTML = '<p class="pm-pdv-muted">Buscando…</p>';
    erroImport('');
    getJson(urlImport(tipo) + '?busca=' + encodeURIComponent(busca)).then(function (data) {
      var lista = tipo === 'os' ? (data.ordens || data.os || []) : (data.pedidos || []);
      var avisos = (data.avisos || []).join(' ');
      if (!lista.length) {
        box.innerHTML = '<p class="pm-pdv-muted" id="pm-pdv-import-vazio">Nenhum ' +
          (tipo === 'os' ? 'OS importável' : 'pedido importável') + ' encontrado.' +
          (avisos ? ' ' + esc(avisos) : '') + '</p>';
        return;
      }
      box.innerHTML = lista.map(function (r) {
        var titulo = tipo === 'os'
          ? 'OS #' + r.id + (r.status ? ' · ' + esc(r.status) : '')
          : esc(r.numero || ('Pedido #' + r.id)) + (r.status ? ' · ' + esc(r.status) : '');
        var clienteNome = r.cliente && r.cliente.nome ? r.cliente.nome : '';
        var descServico = tipo === 'os' ? descricaoServicoDe(r) : '';
        var garantiaLista = tipo === 'os' ? garantiaTextoDe(r) : '';
        return '<button type="button" class="pm-pdv-import-resultado" data-import-id="' + r.id + '">' +
          '<span><strong>' + titulo + '</strong>' +
          (clienteNome ? '<br /><span class="pm-pdv-muted">' + esc(clienteNome) + '</span>' : '') +
          (descServico ? '<br /><span class="pm-pdv-muted">' + esc(descServico) + '</span>' : '') +
          (garantiaLista ? '<br /><span class="pm-pdv-muted">Garantia: ' + esc(garantiaLista) + '</span>' : '') + '</span>' +
          '<span class="pm-pdv-import-valor">' + brl(r.total_centavos || 0) + '</span></button>';
      }).join('') + (avisos ? '<p class="pm-pdv-muted">' + esc(avisos) + '</p>' : '');
      if (focarPrimeiro) {
        var primeiro = box.querySelector('[data-import-id]');
        if (primeiro) primeiro.focus();
      }
    }).catch(function (err) {
      box.innerHTML = '';
      erroImport(err.message);
    });
  }
  function previaImport(id) {
    var tipo = importModal.dataset.tipo || 'pedido';
    var payload = tipo === 'os' ? { os_id: id } : { pedido_id: id };
    erroImport('');
    postJson(urlImport(tipo), payload).then(function (data) {
      renderPreviaImport(data.previa || data);
    }).catch(function (err) { erroImport(err.message); });
  }
  function confirmarImport() {
    if (!importPrevia) return;
    var p = importPrevia;
    var rotulo = p.origem.tipo === 'os' ? 'OS #' + p.origem.id : 'Pedido ' + (p.origem.codigo || ('#' + p.origem.id));
    origem = {
      tipo: p.origem.tipo, id: p.origem.id, codigo: p.origem.codigo || null,
      desconto_centavos: p.desconto_geral_centavos || 0
    };
    var descricaoOs = descricaoServicoDe(p);
    itens = (p.itens || []).map(function (i) {
      var garantiaItem = garantiaTextoDe(null, i) || garantiaTextoDe(p);
      return {
        produto_id: i.produto_id || null, servico_id: i.servico_id || null,
        codigo: i.codigo || '', descricao: i.descricao, quantidade: i.quantidade,
        preco_centavos: i.preco_unitario_centavos, desconto_centavos: i.desconto_centavos || 0,
        ja_na_base: !!i.ja_na_base, origem: rotulo,
        descricao_servico: String(i.descricao_servico || (p.origem.tipo === 'os' ? descricaoOs : '') || ''),
        garantia_meses: Number(i.garantia_meses != null ? i.garantia_meses : p.garantia_meses) || 0,
        garantia_texto: garantiaItem,
        garantia_fixa: p.origem.tipo === 'os' // OS: garantia só exibida, sem editar
      };
    });
    if (p.cliente && p.cliente.id) selecionarCliente({ id: p.cliente.id, nome: p.cliente.nome || '' });
    var desc = $('pm-pdv-desconto-total');
    desc.value = origem.desconto_centavos > 0
      ? formatarCentavos(origem.desconto_centavos) : '';
    fecharImport();
    renderItens();
    feedback(rotulo + ' importado para a venda. Confira os itens e finalize (F4).', 'ok');
    buscaEl.focus();
  }
  // v1.6.39: sem botões de importar na tela — modal abre por F3
  // (atalho global) ou bipando/digitando o código na pesquisa.
  if (importModal) {
    importModal.addEventListener('click', function (ev) {
      if (ev.target === importModal || ev.target.closest('[data-pm-fechar-import]')) { fecharImport(); buscaEl.focus(); return; }
      var aba = ev.target.closest('.pm-pdv-import-aba');
      if (aba) { abrirImport(aba.dataset.importTipo); return; }
      var res = ev.target.closest('[data-import-id]');
      if (res) previaImport(Number(res.dataset.importId));
    });
    $('pm-pdv-import-btn-buscar').addEventListener('click', buscarImport);
    $('pm-pdv-import-busca').addEventListener('keydown', function (ev) {
      if (ev.key === 'Enter') {
        ev.preventDefault();
        var termo = $('pm-pdv-import-busca').value.trim();
        if (detectarCodigoImportacao(termo)) importarDaBusca(termo);
        else buscarImport(true);
      } else if (ev.key === 'ArrowDown') {
        var primeiro = importModal.querySelector('[data-import-id]');
        if (primeiro) { ev.preventDefault(); primeiro.focus(); }
      }
    });
    // Setas entre resultados do modal; Enter no resultado abre a
    // prévia e o foco vai ao confirmar (fluxo inteiro sem mouse).
    $('pm-pdv-import-resultados').addEventListener('keydown', function (ev) {
      if (ev.key !== 'ArrowDown' && ev.key !== 'ArrowUp') return;
      var itensRes = Array.prototype.slice.call(importModal.querySelectorAll('[data-import-id]'));
      var atual = itensRes.indexOf(document.activeElement);
      if (atual < 0) return;
      ev.preventDefault();
      var alvo = atual + (ev.key === 'ArrowDown' ? 1 : -1);
      if (alvo < 0) { $('pm-pdv-import-busca').focus(); return; }
      if (alvo >= itensRes.length) alvo = 0;
      itensRes[alvo].focus();
    });
    $('pm-pdv-import-confirmar').addEventListener('click', confirmarImport);
    var btnQr = $('pm-pdv-qr-importar'), campoQr = $('pm-pdv-qr-conteudo'), btnCam = $('pm-pdv-qr-camera');
    if (btnCam && navigator.mediaDevices && navigator.mediaDevices.getUserMedia && window.BarcodeDetector) btnCam.hidden = false;
    if (btnQr) btnQr.addEventListener('click', function () { importarQrOs(campoQr ? campoQr.value : ''); });
    if (campoQr) campoQr.addEventListener('keydown', function (ev) {
      if (ev.key === 'Enter') { ev.preventDefault(); importarQrOs(campoQr.value); }
    });
    if (btnCam) btnCam.addEventListener('click', alternarCameraQr);
  }

  // ---- Tela cheia do caixa (Fullscreen API; v1.0.4) ----
  // Põe SÓ o #pm-pdv-app em tela cheia: na tela normal isso esconde
  // sidebar/topbar/menus da base; no caixa direto (pdv/caixa) idem.
  // Alterna entrar/sair no mesmo botão (e com F9); Esc também sai
  // (comportamento do navegador). iPhone/Safari não tem tela cheia de
  // elemento: o botão é desabilitado com explicação e o caminho é o
  // caixa direto adicionado à tela inicial (docs/ACESSO-DIRETO.md).
  var btnTelaCheia = $('pm-pdv-btn-tela-cheia');
  function emTelaCheia() {
    return !!(document.fullscreenElement || document.webkitFullscreenElement);
  }
  function atualizarBotaoTelaCheia() {
    if (!btnTelaCheia) return;
    var ativa = emTelaCheia();
    btnTelaCheia.textContent = ativa ? '⛶ Sair da tela cheia' : '⛶ Tela cheia';
    btnTelaCheia.setAttribute('aria-pressed', ativa ? 'true' : 'false');
  }
  function alternarTelaCheia() {
    if (emTelaCheia()) {
      var sair = document.exitFullscreen || document.webkitExitFullscreen;
      if (sair) { var ps = sair.call(document); if (ps && ps.catch) ps.catch(function () {}); }
      return;
    }
    var pedir = root.requestFullscreen || root.webkitRequestFullscreen;
    if (!pedir) {
      feedback('Tela cheia não é suportada neste navegador/aparelho. Use o "Caixa direto" (pdv/caixa) e adicione à tela inicial/área de trabalho.', 'warn');
      return;
    }
    try {
      var p = pedir.call(root);
      if (p && p.catch) p.catch(function (err) {
        feedback('Não foi possível entrar em tela cheia (' + (err && err.name ? err.name : 'erro') + '). Clique no botão "Tela cheia" para tentar de novo.', 'warn');
      });
    } catch (err) {
      feedback('Não foi possível entrar em tela cheia neste aparelho. Use o "Caixa direto" (pdv/caixa).', 'warn');
    }
  }
  if (btnTelaCheia) {
    if (!root.requestFullscreen && !root.webkitRequestFullscreen) {
      btnTelaCheia.disabled = true;
      btnTelaCheia.title = 'Tela cheia não suportada neste navegador/aparelho (ex.: iPhone). Use o Caixa direto adicionado à tela inicial.';
    } else {
      btnTelaCheia.addEventListener('click', alternarTelaCheia);
    }
    // PDV pensado p/ horizontal no móvel: em tela cheia/app instalado
  // tenta travar landscape (navegador pode recusar; em retrato a tela
  // mostra o aviso de girar e a operação continua).
  function tentarHorizontal() {
    try {
      var so = window.screen && screen.orientation;
      if (so && so.lock && (emTelaCheia() ||
          (window.matchMedia && matchMedia('(display-mode: standalone)').matches))) {
        var p = so.lock('landscape');
        if (p && p.catch) p.catch(function () {});
      }
    } catch (e) { /* sem suporte: segue no aviso de girar */ }
  }
  document.addEventListener('fullscreenchange', function () { atualizarBotaoTelaCheia(); tentarHorizontal(); });
    document.addEventListener('webkitfullscreenchange', atualizarBotaoTelaCheia);
    atualizarBotaoTelaCheia();
  }


  // ---- Comunicação caixa ↔ TV/administrador (v1.4.0) ----
  // Chamar (tecla configurável F12 padrão/botão): modal leve com motivos rápidos + motivo livre
  // opcional (Enter envia, Esc cancela pelo handler geral), via
  // ajax_chamar -> comunicacao/chamar no Painel, identificando
  // caixa/terminal/operador do estado atual. Não trava a venda:
  // fecha o modal e devolve o foco à busca; anti-spam do backend
  // (<10s) volta como aviso e o botão fica em espera 10s.
  // Banner do administrador: polling ~10s em ajax_mensagens ->
  // comunicacao/pendentes?contexto=pdv, silencioso (falha/offline =
  // nada muda na tela, foco nunca é roubado). Fila: uma mensagem por
  // vez com contador; Confirmar/Recusar/Fechar (botões ou
  // Alt+C/Alt+R/Alt+X) registra via ajax_mensagem_acao com o usuário
  // logado (sessão, no controller); expirou, some sem registrar ação.
  // Solicitações do caixa (v1.5.0): motivos rápidos categorizados —
  // vão como tipo solicitacao_caixa p/ a tela específica configurada
  // na TV (dispositivo/grupo dos caixas/supervisão), sem confirmação.
  // Menu de chamada (v1.6.7): F12 abre; F12 de novo = CLIENTE;
  // 1 troco, 2 sangria, 3 ajuda, 4 gerente/supervisor,
  // 5 situação com cliente, 6 outro motivo (supervisor discreto);
  // E = emergência (confirmação). Números não conflitam com
  // F2/F4/F6/F7/F8/F9 do caixa.
  var MOTIVOS_RAPIDOS = [
    { tecla: '1', categoria: 'troco', rotulo: 'Troco' },
    { tecla: '2', categoria: 'sangria', rotulo: 'Sangria' },
    { tecla: '3', categoria: 'ajuda', rotulo: 'Preciso de ajuda' },
    { tecla: '4', categoria: 'gerente', rotulo: 'Falar com o gerente/supervisor' },
    { tecla: '5', categoria: 'cliente_situacao', rotulo: 'Situação com cliente' }
  ];
  var btnChamar = $('pm-pdv-btn-chamar');
  var chamando = false;
  // Tecla de chamada escolhível (central/admin sincronizados via
  // Painel; padrão F12). 'nenhuma' = só o botão.
  // 3.2.4: F12 é fixo (atalhos; de novo = emergência). Cliente é
  // F10 e supervisor F11 — a antiga tecla configurável de chamada
  // não vale mais nesta tela.
  function teclaChamada() { return 'F12'; }
  function rotuloTeclaChamada() { return ' (F12)'; }
  function atualizarRotuloChamar() {
    if (btnChamar && !btnChamar.disabled) {
      btnChamar.textContent = '🔔 Solicitar (F11)';
      btnChamar.title = 'Supervisor/cliente (F11/F10); F12 mostra os atalhos e F12 de novo é emergência';
    }
    var atalho = $('pm-pdv-atalho-chamar');
    if (atalho) atalho.innerHTML = '<kbd>F12</kbd> atalhos acima do rodapé · <kbd>F12</kbd> de novo = emergência · <kbd>F10</kbd> chamar cliente · <kbd>F11</kbd> supervisor';
  }
  atualizarRotuloChamar();
  if (window.__pmPdvCobranca) window.__pmPdvCobranca.teclaChamada = teclaChamada;
  function identificacaoComunicacao() {
    var terminal = estado.terminal || {};
    var cxAuto = caixaAutomatico();
    return {
      caixa_id: (turno && turno.caixa_id) || terminal.caixa_id || cxAuto.id || null,
      caixa_numero: cxAuto.numero || null,
      terminal_id: terminal.id || (turno && turno.terminal_id) || null,
      caixa_nome: (turno && turno.caixa_nome) || terminal.caixa_nome || cxAuto.nome || '',
      terminal_nome: terminal.nome || (turno && turno.terminal_nome) || '',
      turno_id: (turno && turno.id) || null,
      malote_numero: (turno && turno.malote_numero) || null
    };
  }
  function rotuloDestino(tipo) {
    var mapa = { tv: 'TV', apenas_tv: 'TV', somente_tv: 'TV',
      pdv: 'caixas (PDV)', caixa: 'caixas (PDV)',
      apenas_pdv: 'caixas (PDV)', somente_pdv: 'caixas (PDV)',
      todos: 'TV e caixas', todos_tv: 'TV e caixas', pdv_tv: 'TV e caixas',
      admin: 'administrador', administrador: 'administrador' };
    return mapa[String(tipo || '').toLowerCase()] || (tipo ? String(tipo) : '');
  }
  // v1.6.3 (Edgar): solicitação discreta na barra de status — painel
  // compacto acima dela (sem modal chamativo), retorno na própria
  // barra; a venda nunca é interrompida nem o foco é preso.
  var chamarPainel = $('pm-pdv-chamar-painel');
  var sbSolicitacao = $('pm-pdv-sb-solicitacao');
  var sbSolicitacaoTimer = null;
  function solicitacaoStatus(texto, tipo) {
    if (!sbSolicitacao) { feedback(texto, tipo || 'ok'); return; }
    sbSolicitacao.textContent = texto;
    sbSolicitacao.className = 'pm-pdv-sb-item pm-pdv-sb-solicitacao ' +
      (tipo === 'err' ? 'pm-pdv-sb-err' : tipo === 'warn' ? 'pm-pdv-sb-warn' : 'pm-pdv-sb-ok');
    sbSolicitacao.title = texto;
    clearTimeout(sbSolicitacaoTimer);
    sbSolicitacaoTimer = setTimeout(function () { sbSolicitacao.textContent = ''; }, 15000);
  }
  var emergenciaConfirmando = false;
  function mostrarConfirmarEmergencia(mostrar) {
    emergenciaConfirmando = !!mostrar;
    var box = $('pm-pdv-emergencia-confirmar');
    if (box) box.hidden = !mostrar;
    if (mostrar) {
      var sim = $('pm-pdv-emergencia-sim');
      if (sim) sim.focus();
    } else if (chamarPainel && !chamarPainel.hidden) {
      chamarPainel.focus();
    }
  }
  function fecharChamarPainel(devolverFoco) {
    if (!chamarPainel || chamarPainel.hidden) return;
    mostrarConfirmarEmergencia(false);
    chamarPainel.hidden = true;
    if (btnChamar) btnChamar.setAttribute('aria-expanded', 'false');
    if (devolverFoco && buscaEl && turnoAbertoLocal()) buscaEl.focus();
  }
  function abrirChamar(viaTecla) {
    if (!root.dataset.urlChamar || chamando || !chamarPainel) return;
    if (cobrancaAberta()) return; // cobrança em curso: não cobre o pagamento
    if (!chamarPainel.hidden) { fecharChamarPainel(true); return; }
    if (estaOffline()) {
      solicitacaoStatus('🔔 Sem conexão: a chamada precisa do Painel online; a venda continua.', 'warn');
      return;
    }
    var erroEl = $('pm-pdv-chamar-erro'); if (erroEl) erroEl.textContent = '';
    mostrarConfirmarEmergencia(false);
    chamarPainel.hidden = false;
    if (btnChamar) btnChamar.setAttribute('aria-expanded', 'true');
    // Foco no painel (não no campo): números/E/F12 funcionam sem mouse.
    chamarPainel.focus();
  }
  function enviarChamada(situacao, categoria, motivo) {
    if (chamando || !root.dataset.urlChamar) return;
    chamando = true;
    var enviar = $('pm-pdv-btn-enviar-chamada');
    if (enviar) { enviar.disabled = true; enviar.textContent = 'Enviando…'; }
    var idc = identificacaoComunicacao();
    var payload = {
      caixa_id: idc.caixa_id, caixa_numero: idc.caixa_numero,
      terminal_id: idc.terminal_id, turno_id: idc.turno_id,
      malote_numero: idc.malote_numero,
      caixa_nome: idc.caixa_nome, terminal_nome: idc.terminal_nome,
      emergencia: categoria === 'emergencia',
      situacao: situacao,
      motivo: situacao === 'cliente' ? '' : (motivo || ''),
      categoria_solicitacao: situacao === 'cliente' ? null : (categoria || 'ajuda')
    };
    if (situacao === 'cliente') {
      // Cliente selecionado no caixa e/ou OS importada (se houver).
      if (cliente && cliente.id) {
        payload.cliente_id = cliente.id;
        payload.cliente_nome = cliente.nome || '';
      }
      if (origem && origem.tipo === 'os' && origem.id) payload.os_id = origem.id;
    }
    postJson(root.dataset.urlChamar, payload).then(function (data) {
      chamando = false;
      if (enviar) { enviar.disabled = false; enviar.textContent = 'Enviar'; }
      fecharChamarPainel(false);
      var msg = (data && data.mensagem) || {};
      var destinoNome = msg.destino_nome || rotuloDestino(msg.destino_tipo);
      var texto;
      if (situacao === 'cliente') {
        texto = '🔔 Cliente chamado' + (destinoNome ? ' na ' + destinoNome : '') +
          (payload.cliente_nome ? ' — ' + payload.cliente_nome : '') +
          (payload.os_id ? ' (OS nº ' + payload.os_id + ')' : '');
      } else if (categoria === 'emergencia') {
        texto = '🚨 Emergência enviada à supervisão e aos caixas/Retaguarda';
      } else {
        texto = '🔔 Supervisor chamado' + (destinoNome ? ' (' + destinoNome + ')' : '') +
          (motivo ? ' — ' + motivo : '');
      }
      solicitacaoStatus(texto + (data && data.aviso ? ' · ' + data.aviso : ''),
        data && data.aviso ? 'warn' : 'ok');
      // Espelha o anti-spam do backend: botão em espera por 10s.
      if (btnChamar) {
        btnChamar.disabled = true;
        btnChamar.textContent = '🔔 Enviada';
        setTimeout(function () {
          btnChamar.disabled = false;
          btnChamar.textContent = '🔔 Solicitar (F11)';
        }, 10000);
      }
      if (buscaEl && turnoAbertoLocal()) buscaEl.focus();
    }).catch(function (err) {
      chamando = false;
      if (enviar) { enviar.disabled = false; enviar.textContent = 'Enviar'; }
      var erroEl = $('pm-pdv-chamar-erro');
      if (erroEl) erroEl.textContent = 'Não foi possível chamar: ' + err.message + ' A venda não foi afetada.';
      solicitacaoStatus('🔔 Chamada não enviada (veja o painel acima da barra).', 'err');
    });
  }
  if (chamarPainel) {
    chamarPainel.addEventListener('click', function (ev) {
      if (ev.target.closest('#pm-pdv-chamar-fechar')) { fecharChamarPainel(true); return; }
      if (ev.target.closest('#pm-pdv-btn-chamar-cliente')) { enviarChamada('cliente', null, ''); return; }
      if (ev.target.closest('#pm-pdv-btn-emergencia')) { mostrarConfirmarEmergencia(true); return; }
      if (ev.target.closest('#pm-pdv-emergencia-sim')) { enviarChamada('supervisor', 'emergencia', 'Emergência'); return; }
      if (ev.target.closest('#pm-pdv-emergencia-nao')) { mostrarConfirmarEmergencia(false); return; }
      var rapido = ev.target.closest('[data-motivo-rapido]');
      if (rapido) enviarChamada('supervisor', rapido.dataset.motivoRapido, rapido.dataset.motivoRotulo);
    });
    chamarPainel.addEventListener('submit', function (ev) {
      ev.preventDefault();
      if (emergenciaConfirmando) { enviarChamada('supervisor', 'emergencia', 'Emergência'); return; }
      var livre = ev.target.motivo.value.trim();
      enviarChamada('supervisor', livre ? 'outro' : 'ajuda', livre || 'Preciso de ajuda');
    });
  }
  if (btnChamar) btnChamar.addEventListener('click', abrirChamar);

  // Banner de mensagem do administrador (fila, uma por vez).
  var msgBanner = $('pm-pdv-msg-banner');
  var msgFila = [];          // mensagens pendentes (ordem de chegada)
  var msgResolvidas = {};    // id -> true (ação feita/expirada aqui)
  var msgAcaoEmCurso = false;
  function msgExpiraEm(m) {
    if (m._expiraLocal) return m._expiraLocal;
    var t = m.expira_em ? Date.parse(m.expira_em) : NaN;
    if (!isNaN(t)) { m._expiraLocal = t; return t; }
    var dur = parseInt(m.duracao_segundos, 10);
    if (dur > 0) { m._expiraLocal = Date.now() + dur * 1000; return m._expiraLocal; }
    return 0; // sem expiração conhecida: fica até ação/novo polling
  }
  function msgLimparExpiradas() {
    var agora = Date.now(), antes = msgFila.length;
    msgFila = msgFila.filter(function (m) {
      var exp = msgExpiraEm(m);
      if (exp && exp <= agora) { msgResolvidas[m.id] = true; return false; }
      return true;
    });
    return msgFila.length !== antes;
  }
  function renderMsgBanner() {
    if (!msgBanner) return;
    msgLimparExpiradas();
    var m = msgFila[0];
    if (!m) { msgBanner.hidden = true; return; }
    msgBanner.classList.toggle('pm-pdv-msg-emergencia', m.tipo === 'emergencia_caixa');
    $('pm-pdv-msg-titulo').textContent =
      (m.titulo ? String(m.titulo) : 'Mensagem do administrador') + ' — ';
    $('pm-pdv-msg-corpo').textContent = String(m.texto || '');
    var meta = [];
    if (m.remetente_nome) meta.push('De: ' + m.remetente_nome);
    if (msgFila.length > 1) meta.push('Mensagem 1 de ' + msgFila.length);
    var exp = msgExpiraEm(m);
    if (exp) meta.push('some em ' + Math.max(0, Math.ceil((exp - Date.now()) / 1000)) + 's');
    meta.push('Alt+C confirma · Alt+R recusa · Alt+X fecha');
    $('pm-pdv-msg-meta').textContent = meta.join(' · ');
    // Só mostra/esconde: nunca move o foco de quem está digitando.
    msgBanner.hidden = false;
  }
  function buscarMensagens() {
    if (!root.dataset.urlMensagens || estaOffline() || document.hidden) return;
    var idc = identificacaoComunicacao();
    var qs = [];
    if (idc.caixa_id) qs.push('caixa_id=' + encodeURIComponent(idc.caixa_id));
    if (idc.terminal_id) qs.push('terminal_id=' + encodeURIComponent(idc.terminal_id));
    getJson(root.dataset.urlMensagens + (qs.length ? '?' + qs.join('&') : ''))
      .then(function (data) {
        var lista = (data && Array.isArray(data.mensagens)) ? data.mensagens : [];
        var novas = 0;
        lista.forEach(function (m) {
          if (!m || m.id == null || msgResolvidas[m.id]) return;
          if (msgFila.some(function (x) { return String(x.id) === String(m.id); })) return;
          msgFila.push(m); novas++;
        });
        msgFila.sort(function (a, b) {
          return String(a.criado_em || '').localeCompare(String(b.criado_em || ''));
        });
        // Mensagem nova acorda o protetor p/ o operador ver o banner.
        if (novas && typeof protetorAtivo !== 'undefined' && protetorAtivo &&
            typeof desativarProtetor === 'function') desativarProtetor();
        renderMsgBanner();
      })
      .catch(function () { /* polling silencioso: nada muda na tela */ });
  }
  function acaoMensagem(acao) {
    var m = msgFila[0];
    if (!m || msgAcaoEmCurso || !root.dataset.urlMensagemAcao) return;
    msgAcaoEmCurso = true;
    var idc = identificacaoComunicacao();
    postJson(root.dataset.urlMensagemAcao, {
      mensagem_id: m.id, acao: acao, contexto: 'pdv',
      caixa_id: idc.caixa_id, terminal_id: idc.terminal_id
    }).then(function () {
      msgAcaoEmCurso = false;
      msgResolvidas[m.id] = true;
      msgFila = msgFila.filter(function (x) { return String(x.id) !== String(m.id); });
      var rotulos = { confirmada: 'Mensagem confirmada.',
        recusada: 'Mensagem recusada.', fechada: 'Mensagem fechada.' };
      feedback(rotulos[acao] || 'Mensagem registrada.', 'ok');
      var focoNoBanner = msgBanner && msgBanner.contains(document.activeElement);
      renderMsgBanner();
      if (focoNoBanner && buscaEl && turnoAbertoLocal()) buscaEl.focus();
    }).catch(function (err) {
      msgAcaoEmCurso = false;
      feedback('Não foi possível registrar a ação na mensagem: ' + err.message, 'warn');
    });
  }
  if (msgBanner) {
    msgBanner.addEventListener('click', function (ev) {
      var btn = ev.target.closest('[data-msg-acao]');
      if (btn) acaoMensagem(btn.dataset.msgAcao);
    });
    setTimeout(buscarMensagens, 1500);
    setInterval(buscarMensagens, 10000);
    // Expiração/contagem sem depender do próximo polling.
    setInterval(function () { if (!msgBanner.hidden) renderMsgBanner(); }, 1000);
  }

  // ---- Linha de atalhos F12 (3.2.4) ----
  var atalhosLinha = $('pm-pdv-atalhos-linha');
  function atalhosVisiveis() { return !!(atalhosLinha && !atalhosLinha.hidden); }
  function mostrarAtalhos(mostrar) {
    if (!atalhosLinha) return;
    atalhosLinha.hidden = !mostrar;
    if (mostrar) {
      atalhosLinha.querySelectorAll('[data-atalho]').forEach(function (chip) {
        var tecla = chip.dataset.atalho;
        chip.disabled = !turnoAbertoLocal() && tecla !== 'F9' && tecla !== 'F12';
      });
    }
  }
  function emergenciaPdv() {
    mostrarAtalhos(false);
    if (estaOffline()) {
      solicitacaoStatus('🚨 Sem conexão: emergência não enviada. Use outro meio agora.', 'err');
      feedback('Emergência NÃO enviada: sem conexão com o Painel.', 'err');
      return;
    }
    enviarChamada('supervisor', 'emergencia', 'Emergência');
  }
  function executarAtalhoF(tecla) {
    if (tecla === 'F12') { // linha visível + F12 = emergência
      if (atalhosVisiveis()) emergenciaPdv(); else mostrarAtalhos(true);
      return true;
    }
    if (tecla === 'F9') { mostrarAtalhos(false); alternarTelaCheia(); return true; }
    if (!turnoAbertoLocal()) return false;
    if (leitorAberto() || !modal.hidden || (importModal && !importModal.hidden)) return false;
    mostrarAtalhos(false);
    if (cobrancaAberta()) {
      if (tecla === 'F4') finalizar();
      else if (tecla === 'F7') chamarCliente();
      else if (tecla === 'F8') cancelarVendaEmCurso();
      else if (tecla === 'F2') { fecharCobranca(true); buscaEl.select(); }
      else if (tecla === 'F6') {
        fecharCobranca(false);
        var descCob = $('pm-pdv-desconto-total'); descCob.focus(); descCob.select();
      } else return false;
      return true;
    }
    if (tecla === 'F2') { buscaEl.focus(); buscaEl.select(); }
    else if (tecla === 'F3') abrirImport('pedido');
    else if (tecla === 'F4') abrirCobranca();
    else if (tecla === 'F5') abrirLeitor();
    else if (tecla === 'F6') { var d = $('pm-pdv-desconto-total'); d.focus(); d.select(); }
    else if (tecla === 'F7') chamarCliente();
    else if (tecla === 'F8') cancelarVendaEmCurso();
    else if (tecla === 'F10') {
      if (estaOffline()) solicitacaoStatus('🔔 Sem conexão: chamada do cliente precisa do Painel online.', 'warn');
      else enviarChamada('cliente', null, '');
    }
    else if (tecla === 'F11') abrirChamar(true);
    else return false;
    return true;
  }
  if (atalhosLinha) {
    atalhosLinha.addEventListener('click', function (ev) {
      var chip = ev.target.closest('[data-atalho]');
      if (chip && !chip.disabled) executarAtalhoF(chip.dataset.atalho);
    });
  }

  // ---- Atalhos de teclado ----
  // F12 mostra a linha de atalhos acima do rodapé; Fxx executa;
  // F12 de novo (linha visível) = emergência identificando o PDV.
  // F2–F11 também funcionam direto, sem abrir a linha. Alt+M
  // (minimizar) e Alt+C/R/X (mensagem) seguem como estavam.
  document.addEventListener('keydown', function (ev) {
    if (/^F([2-9]|1[0-2])$/.test(ev.key) && !ev.altKey && !ev.ctrlKey && !ev.metaKey) {
      if (ev.key === 'F12' || ev.key === 'F9') {
        ev.preventDefault(); executarAtalhoF(ev.key); return;
      }
      if (!turnoAbertoLocal()) { ev.preventDefault(); return; }
      // Painel do supervisor aberto: F10 cliente / F11 fecha; demais
      // F não disparam por baixo do painel.
      if (chamarPainel && !chamarPainel.hidden && ev.key !== 'F10' && ev.key !== 'F11') {
        ev.preventDefault(); return;
      }
      if (executarAtalhoF(ev.key)) { ev.preventDefault(); return; }
      if (atalhosVisiveis()) ev.preventDefault();
      return;
    }
    if (!turnoAbertoLocal()) {
      if (ev.key === 'Escape') {
        if (atalhosVisiveis()) mostrarAtalhos(false);
        else if (modal && !modal.hidden) fecharModal();
      }
      return;
    }
    if (ev.key === 'Escape') {
      if (leitorAberto()) { fecharLeitor(true); }
      else if (atalhosVisiveis() && modal.hidden && !(importModal && !importModal.hidden) && !cobrancaAberta()) {
        mostrarAtalhos(false); buscaEl.focus();
      }
      else if (chamarPainel && !chamarPainel.hidden && modal.hidden && !cobrancaAberta()) {
        if (emergenciaConfirmando) mostrarConfirmarEmergencia(false);
        else fecharChamarPainel(true);
      }
      else if (importModal && !importModal.hidden) { fecharImport(); buscaEl.focus(); }
      else if (!modal.hidden) {
        fecharModal();
        if (cobrancaAberta()) {
          var primeiroForma = document.querySelector('#pm-pdv-pagamentos [data-forma]:not(:disabled)');
          if (primeiroForma) primeiroForma.focus(); else buscaEl.focus();
        } else buscaEl.focus();
      }
      else if (cobrancaAberta()) {
        if (clienteResultados && !clienteResultados.hidden) {
          clienteResultados.hidden = true; clienteBusca.focus();
        } else fecharCobranca(true);
      }
      else if (!resultadosEl.hidden) { resultadosEl.hidden = true; indiceDestacado = -1; buscaEl.focus(); }
      else if (clienteResultados && !clienteResultados.hidden) { clienteResultados.hidden = true; clienteBusca.focus(); }
      else if (buscaEl) buscaEl.focus();
      return;
    }
    if (!modal.hidden || (importModal && !importModal.hidden) || leitorAberto()) return;
    if (chamarPainel && !chamarPainel.hidden) {
      var alvo = ev.target;
      var digitando = alvo && (alvo.tagName === 'INPUT' || alvo.tagName === 'TEXTAREA');
      if (emergenciaConfirmando) {
        if (ev.key === 'Enter') {
          ev.preventDefault(); enviarChamada('supervisor', 'emergencia', 'Emergência');
        }
        return;
      }
      if (!digitando && !ev.altKey && !ev.ctrlKey && !ev.metaKey) {
        var rapidoTecla = MOTIVOS_RAPIDOS.filter(function (m) { return m.tecla === ev.key; })[0];
        if (rapidoTecla) {
          ev.preventDefault();
          enviarChamada('supervisor', rapidoTecla.categoria, rapidoTecla.rotulo);
          return;
        }
        if (ev.key === '6') {
          ev.preventDefault();
          var campoMotivo = chamarPainel.querySelector('input[name="motivo"]');
          if (campoMotivo) campoMotivo.focus();
          return;
        }
        if (ev.key === 'e' || ev.key === 'E' || ev.key === '9') {
          ev.preventDefault(); mostrarConfirmarEmergencia(true); return;
        }
      }
      return;
    }
    if (ev.altKey && !ev.ctrlKey && !ev.metaKey && msgFila.length) {
      var tecla = String(ev.key || '').toLowerCase();
      var acaoAlt = { c: 'confirmada', r: 'recusada', x: 'fechada' }[tecla];
      if (acaoAlt) { ev.preventDefault(); acaoMensagem(acaoAlt); return; }
    }
  });

  // ---- Fundo do caixa + protetor de tela / TV corporativa (v1.0.9) ----
  // Protetor só em tela cheia (Fullscreen API) OU caixa direto
  // (standalone). Inatividade: mouse/tecla/toque/leitor (teclas
  // rápidas do leitor) reiniciam. Qualquer tecla/clique/toque sai do
  // protetor SEM tocar no estado da venda (itens/pagamentos intactos)
  // e devolve o foco à busca. Com venda em andamento e
  // protetor_nao_com_venda, a ativação é adiada.
  // Teste: ?pm_protetor_segundos=3 encurta a inatividade (só o tempo;
  // a elegibilidade tela cheia/standalone continua valendo).
  var fundoEl = $('pm-pdv-fundo');
  var protetorEl = $('pm-pdv-protetor');
  var protetorMidiaEl = $('pm-pdv-protetor-midia');
  var protetorAtivo = false;
  var protetorModo = ''; // 'tv' | 'imagem' | 'video' | 'fallback'
  var ultimaAtividade = Date.now();
  var protetorTimer = null;
  var protetorRelogioTimer = null;
  var protetorItemTimer = null;
  var tvDados = null;      // {playlist, fundo, itens} do tv/terminal
  var tvPollTimer = null;
  var tvItemIdx = 0;
  var standalone = root.dataset.standalone === '1';

  function cfgAparencia() { return configAparencia(config); }
  function caixaTerminalIds() {
    return {
      caixa_id: (turno && turno.caixa_id) || (estado.terminal && estado.terminal.caixa_id) || null,
      terminal_id: (estado.terminal && estado.terminal.id) || (turno && turno.terminal_id) || null
    };
  }
  function aplicarAparencia() {
    var c = cfgAparencia();
    aplicarFundo(fundoEl, c, c.tv_corporativa_ativa && tvDados ? tvDados.fundo : null, true);
    iniciarTvSeAtivo();
    agendarProtetor();
  }
  // Polling leve (60s) da TV, só com tv_corporativa_ativa: atualiza
  // fundo/playlist sem recarregar. Rota tv/* ausente (404) volta do
  // controller como indisponível e aqui é silêncio (caixa normal).
  function buscarTv() {
    if (!root.dataset.urlTvTerminal) return;
    var ids = caixaTerminalIds();
    var qs = [];
    if (ids.caixa_id) qs.push('caixa_id=' + encodeURIComponent(ids.caixa_id));
    if (ids.terminal_id) qs.push('terminal_id=' + encodeURIComponent(ids.terminal_id));
    getJson(root.dataset.urlTvTerminal + (qs.length ? '?' + qs.join('&') : '')).then(function (d) {
      tvDados = d || null;
      var c = cfgAparencia();
      aplicarFundo(fundoEl, c, c.tv_corporativa_ativa && tvDados ? tvDados.fundo : null, true);
      if (protetorAtivo && c.protetor_tipo === 'tv' && protetorModo !== 'tv' &&
          tvDados && Array.isArray(tvDados.itens) && tvDados.itens.length) {
        iniciarRotacaoTv();
      }
    }).catch(function (err) {
      if (window.console) console.warn('TV corporativa indisponível no PDV:', err.message);
    });
  }
  function iniciarTvSeAtivo() {
    if (cfgAparencia().tv_corporativa_ativa) {
      if (!tvPollTimer) { buscarTv(); tvPollTimer = setInterval(buscarTv, 60000); }
    } else if (tvPollTimer) {
      clearInterval(tvPollTimer); tvPollTimer = null; tvDados = null;
    }
  }
  function protetorElegivel() {
    // Caixa fechado: sem protetor cobrindo abrir/configurações/sair.
    return !!protetorEl && turnoAbertoLocal() && cfgAparencia().protetor_ativo && (standalone || emTelaCheia());
  }
  function protetorTempoMs() {
    var m = /[?&]pm_protetor_segundos=(\d+)/.exec(window.location.search || '');
    if (m) return Math.max(2, parseInt(m[1], 10)) * 1000;
    return cfgAparencia().protetor_minutos * 60000;
  }
  function vendaEmCurso() {
    if (itens.length) return true;
    var desconto = $('pm-pdv-desconto-total');
    if (desconto && parseCentavos(desconto.value) > 0) return true;
    var emCurso = false;
    document.querySelectorAll('#pm-pdv-pagamentos [data-forma]').forEach(function (input) {
      if (parseCentavos(input.value) > 0) emCurso = true;
    });
    return emCurso;
  }
  function agendarProtetor(daquiMs) {
    if (protetorTimer) { clearTimeout(protetorTimer); protetorTimer = null; }
    if (protetorAtivo || !protetorElegivel()) return;
    var espera = daquiMs != null ? daquiMs
      : Math.max(1000, protetorTempoMs() - (Date.now() - ultimaAtividade));
    protetorTimer = setTimeout(verificarProtetor, espera);
  }
  function verificarProtetor() {
    protetorTimer = null;
    if (protetorAtivo || !protetorElegivel()) return;
    if (Date.now() - ultimaAtividade < protetorTempoMs()) { agendarProtetor(); return; }
    var modalAberto = (modal && !modal.hidden) || (importModal && !importModal.hidden) || cobrancaAberta();
    if (modalAberto || (cfgAparencia().protetor_nao_com_venda && vendaEmCurso())) {
      agendarProtetor(30000); // adia: não cobre venda/modal em curso
      return;
    }
    ativarProtetor();
  }
  function registrarAtividade() {
    ultimaAtividade = Date.now();
    agendarProtetor();
  }
  function tickRelogioProtetor() {
    var agora = new Date();
    var rel = $('pm-pdv-protetor-relogio');
    var dat = $('pm-pdv-protetor-data');
    if (rel) rel.textContent = agora.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
    if (dat) dat.textContent = agora.toLocaleDateString('pt-BR',
      { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
  }
  function protetorFallback() {
    // Sem mídia/playlist: imagem padrão da TV (se configurada);
    // sem ela, relógio + nome.
    protetorModo = 'fallback';
    if (protetorMidiaEl) protetorMidiaEl.innerHTML = '';
    if (protetorEl) protetorEl.classList.remove('pm-pdv-protetor-promo');
    var padrao = urlMidiaSegura(tvDados &&
      (tvDados.imagem_padrao_url || (tvDados.config || {}).imagem_padrao_url));
    if (padrao) protetorMidia(padrao, 'imagem', null);
  }
  function protetorMidia(url, tipo, aoFalhar) {
    if (!protetorMidiaEl) return;
    protetorMidiaEl.innerHTML = '';
    var el;
    if (tipo === 'video') {
      el = document.createElement('video');
      el.autoplay = true; el.muted = true; el.loop = true;
      el.setAttribute('playsinline', '');
      el.setAttribute('muted', '');
    } else {
      el = document.createElement('img');
      el.alt = '';
    }
    el.addEventListener('error', function () { if (aoFalhar) aoFalhar(); });
    el.src = url;
    protetorMidiaEl.appendChild(el);
    if (tipo === 'video' && el.play) {
      var p = el.play();
      if (p && p.catch) p.catch(function () { /* autoplay mudo recusado: fica o pôster/fallback */ });
    }
  }
  function protetorTexto(item) {
    if (!protetorMidiaEl) return;
    protetorMidiaEl.innerHTML = '<div class="pm-pdv-protetor-texto">' +
      (item.titulo ? '<h2>' + esc(item.titulo) + '</h2>' : '') +
      (item.texto ? '<p>' + esc(item.texto) + '</p>' : '') + '</div>';
  }
  function registrarExibicaoTv(item) {
    if (!root.dataset.urlTvExibicao || !item) return;
    var ids = caixaTerminalIds();
    postJson(root.dataset.urlTvExibicao, {
      playlist_id: tvDados && tvDados.playlist ? tvDados.playlist.id : null,
      item_id: item.id != null ? item.id : null,
      caixa_id: ids.caixa_id, terminal_id: ids.terminal_id, origem: 'pdv'
    }).catch(function (err) {
      if (window.console) console.warn('Exibição da TV não registrada:', err.message);
    });
  }
  function mostrarItemTv() {
    var itensTv = (tvDados && Array.isArray(tvDados.itens) ? tvDados.itens.slice() : [])
      .sort(function (a, b) { return (Number(a.ordem) || 0) - (Number(b.ordem) || 0); });
    if (!itensTv.length) { protetorFallback(); return; }
    protetorModo = 'tv';
    if (tvItemIdx >= itensTv.length) tvItemIdx = 0;
    var item = itensTv[tvItemIdx];
    var tipo = String(item.tipo || 'texto');
    if (protetorEl) protetorEl.classList.toggle('pm-pdv-protetor-promo', tipo === 'promocao');
    var url = urlMidiaSegura(item.midia_url);
    if ((tipo === 'imagem' || tipo === 'video') && url) {
      protetorMidia(url, tipo, function () { protetorTexto(item); });
      if (item.titulo || item.texto) {
        // Título/texto sobre a mídia, sem esconder a imagem/vídeo.
        var legenda = document.createElement('div');
        legenda.className = 'pm-pdv-protetor-texto';
        legenda.innerHTML = (item.titulo ? '<h2>' + esc(item.titulo) + '</h2>' : '') +
          (item.texto ? '<p>' + esc(item.texto) + '</p>' : '');
        legenda.style.position = 'absolute';
        legenda.style.left = '0'; legenda.style.right = '0'; legenda.style.top = '6vh';
        legenda.style.margin = '0 auto';
        if (protetorMidiaEl) protetorMidiaEl.appendChild(legenda);
      }
    } else if (tipo === 'relogio') {
      protetorMidiaEl.innerHTML = '';
      if (item.titulo || item.texto) protetorTexto(item);
    } else {
      protetorTexto(item);
    }
    registrarExibicaoTv(item);
    if (protetorItemTimer) { clearTimeout(protetorItemTimer); protetorItemTimer = null; }
    if (itensTv.length > 1) {
      var dur = Math.min(3600, Math.max(3, Number(item.duracao_segundos) || 10));
      protetorItemTimer = setTimeout(function () { tvItemIdx++; mostrarItemTv(); }, dur * 1000);
    }
  }
  function iniciarRotacaoTv() { tvItemIdx = 0; mostrarItemTv(); }
  function ativarProtetor() {
    if (!protetorEl || protetorAtivo) return;
    var c = cfgAparencia();
    var empresa = $('pm-pdv-protetor-empresa');
    if (empresa) {
      empresa.textContent = c.protetor_nome_empresa || estado.base_nome ||
        estado.instalacao_nome || '';
      empresa.style.display = empresa.textContent ? '' : 'none';
    }
    var rel = $('pm-pdv-protetor-relogio');
    var dat = $('pm-pdv-protetor-data');
    if (rel) rel.style.display = c.protetor_relogio ? '' : 'none';
    if (dat) dat.style.display = c.protetor_relogio ? '' : 'none';
    tickRelogioProtetor();
    if (protetorRelogioTimer) clearInterval(protetorRelogioTimer);
    protetorRelogioTimer = setInterval(tickRelogioProtetor, 1000);
    var url = urlMidiaSegura(c.protetor_midia_url);
    if (c.protetor_tipo === 'tv' && c.tv_corporativa_ativa &&
        tvDados && Array.isArray(tvDados.itens) && tvDados.itens.length) {
      iniciarRotacaoTv();
    } else if (c.protetor_tipo === 'imagem' && url) {
      protetorModo = 'imagem';
      protetorMidia(url, 'imagem', protetorFallback);
    } else if (c.protetor_tipo === 'video' && url) {
      protetorModo = 'video';
      protetorMidia(url, 'video', protetorFallback);
    } else if (url && c.protetor_tipo === 'tv') {
      // TV sem playlist/backend: usa a mídia configurada como imagem.
      protetorModo = 'imagem';
      protetorMidia(url, 'imagem', protetorFallback);
    } else {
      protetorFallback();
    }
    protetorEl.hidden = false;
    protetorAtivo = true;
    protetorEl.tabIndex = -1;
    if (protetorEl.focus) protetorEl.focus({ preventScroll: true });
  }
  function desativarProtetor() {
    if (!protetorAtivo) return;
    protetorAtivo = false;
    protetorModo = '';
    if (protetorEl) protetorEl.hidden = true;
    if (protetorMidiaEl) protetorMidiaEl.innerHTML = ''; // para vídeo
    if (protetorRelogioTimer) { clearInterval(protetorRelogioTimer); protetorRelogioTimer = null; }
    if (protetorItemTimer) { clearTimeout(protetorItemTimer); protetorItemTimer = null; }
    registrarAtividade();
    if (buscaEl) buscaEl.focus(); // venda intacta; foco volta à busca
  }
  // Captura: com o protetor ativo, a tecla/clique/toque que acorda NÃO
  // vaza para o caixa (não digita na busca, não dispara atalho/botão).
  ['keydown', 'mousedown', 'touchstart'].forEach(function (tipoEvento) {
    document.addEventListener(tipoEvento, function (ev) {
      if (protetorAtivo) {
        ev.preventDefault();
        ev.stopPropagation();
        desativarProtetor();
        return;
      }
      registrarAtividade();
    }, true);
  });
  document.addEventListener('mousemove', function () {
    if (!protetorAtivo && Date.now() - ultimaAtividade > 1000) registrarAtividade();
  }, true);
  document.addEventListener('wheel', function () {
    if (!protetorAtivo) registrarAtividade();
  }, { capture: true, passive: true });
  document.addEventListener('fullscreenchange', function () {
    if (protetorAtivo && !protetorElegivel()) desativarProtetor();
    registrarAtividade();
  });
  document.addEventListener('webkitfullscreenchange', function () {
    if (protetorAtivo && !protetorElegivel()) desativarProtetor();
    registrarAtividade();
  });

  // ---- Início ----

  // ---- Barra de status de conexão (rodapé do caixa) ----
  var sbConexao = $('pm-pdv-sb-conexao');
  function sbRelogio() {
    var el = $('pm-pdv-sb-relogio');
    if (el) el.textContent = new Date().toLocaleString('pt-BR');
  }
  function sbRede() {
    var el = $('pm-pdv-sb-rede');
    if (!el) return;
    el.textContent = navigator.onLine ? 'Rede: on' : 'Rede: OFFLINE';
    el.className = 'pm-pdv-sb-item ' + (navigator.onLine ? 'pm-pdv-sb-ok' : 'pm-pdv-sb-err');
  }
  // Barra de status em 2 partes (v1.6.5): a 2ª parte desliza em
  // looping SÓ se não couber; pausa em hover/foco (CSS) e no toque
  // (classe, retoma após 2,5s p/ dar tempo de tocar no botão), sem
  // roubar foco. prefers-reduced-motion: nunca desliza (rola manual).
  var sbDeslizante = $('pm-pdv-sb-deslizante');
  var sbAssinatura = '';
  var sbTimerAjuste = null;
  function sbMovimentoReduzido() {
    return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  }
  function sbAjustarDeslize() {
    if (!sbDeslizante) return;
    var trilha = $('pm-pdv-sb-trilha');
    var conteudo = $('pm-pdv-sb-conteudo');
    if (!trilha || !conteudo) return;
    var assinatura = conteudo.textContent.replace(/\s+/g, ' ').trim();
    var larguraConteudo = conteudo.scrollWidth;
    var larguraJanela = sbDeslizante.clientWidth;
    var precisa = !sbMovimentoReduzido() && larguraJanela > 0 && larguraConteudo > larguraJanela + 4;
    if (!precisa) {
      sbDeslizante.classList.remove('pm-pdv-sb-deslizando');
      var cloneVelho = trilha.querySelector('.pm-pdv-sb-clone');
      if (cloneVelho) cloneVelho.remove();
      sbAssinatura = '';
      return;
    }
    if (assinatura !== sbAssinatura || !trilha.querySelector('.pm-pdv-sb-clone')) {
      var cloneAntigo = trilha.querySelector('.pm-pdv-sb-clone');
      if (cloneAntigo) cloneAntigo.remove();
      var clone = conteudo.cloneNode(true);
      clone.classList.add('pm-pdv-sb-clone');
      clone.setAttribute('aria-hidden', 'true');
      clone.removeAttribute('id');
      clone.querySelectorAll('[id]').forEach(function (el) { el.removeAttribute('id'); });
      clone.querySelectorAll('button, a, input, [tabindex]').forEach(function (el) {
        el.setAttribute('tabindex', '-1');
        el.style.pointerEvents = 'none';
      });
      trilha.appendChild(clone);
      sbAssinatura = assinatura;
    }
    // Velocidade discreta e constante (~45px/s), mínimo de 18s/volta.
    var duracao = Math.max(18, Math.round(larguraConteudo / 45));
    sbDeslizante.style.setProperty('--pm-sb-duracao', duracao + 's');
    sbDeslizante.classList.add('pm-pdv-sb-deslizando');
  }
  function sbAgendarAjuste() {
    if (sbTimerAjuste) window.clearTimeout(sbTimerAjuste);
    sbTimerAjuste = window.setTimeout(sbAjustarDeslize, 120);
  }
  if (sbDeslizante) {
    var sbTimerToque = null;
    sbDeslizante.addEventListener('pointerdown', function () {
      sbDeslizante.classList.add('pm-pdv-sb-pausado');
      if (sbTimerToque) window.clearTimeout(sbTimerToque);
    }, { passive: true });
    ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (ev) {
      sbDeslizante.addEventListener(ev, function () {
        if (sbTimerToque) window.clearTimeout(sbTimerToque);
        sbTimerToque = window.setTimeout(function () {
          sbDeslizante.classList.remove('pm-pdv-sb-pausado');
        }, 2500);
      }, { passive: true });
    });
    window.addEventListener('resize', sbAgendarAjuste);
    if (window.ResizeObserver) new ResizeObserver(sbAgendarAjuste).observe(sbDeslizante);
  }
  function sbAtualizar(erro) {
    if (!sbConexao) return;
    var base = estado.base_nome || estado.instalacao_nome || 'MapOS';
    $('pm-pdv-sb-base').textContent = 'Base: ' + base;
    $('pm-pdv-sb-usuario').textContent = 'Usuário: ' + (usuario.usuario_nome || '');
    var cx = 'Caixa: ' + rotuloCaixaAuto() +
      (turno && turno.malote_numero ? ' · malote ' + turno.malote_numero : '');
    if (estado.terminal && estado.terminal.nome) cx += ' · ' + estado.terminal.nome;
    $('pm-pdv-sb-caixa').textContent = cx;
    var sbTurno = $('pm-pdv-sb-turno');
    if (sbTurno) {
      sbTurno.textContent = (turno && turno.id) ? 'Turno #' + turno.id
        : (turno && turno.uuid) ? 'Turno local (offline)' : 'Sem turno';
    }
    $('pm-pdv-sb-painel').textContent = 'Painel Master' + (estado.painel_versao ? ' v' + estado.painel_versao : '') + ' · PDV v3.2.13';
    if (erro) { sbConexao.textContent = '● Sem conexão: ' + erro; sbConexao.className = 'pm-pdv-sb-item pm-pdv-sb-err'; }
    else if (estaOffline()) { sbConexao.textContent = '● OFFLINE (cache)'; sbConexao.className = 'pm-pdv-sb-item pm-pdv-sb-err'; }
    else { sbConexao.textContent = '● Online'; sbConexao.className = 'pm-pdv-sb-item pm-pdv-sb-ok'; }
    var sbFila = $('pm-pdv-sb-fila');
    if (sbFila) {
      var pend = filaPendentes().length, conf = filaConflitos().length;
      sbFila.textContent = filaOps.length
        ? 'Fila: ' + pend + ' pendente(s)' + (conf ? ' · ' + conf + ' conflito(s)' : '')
        : 'Fila: vazia';
      sbFila.className = 'pm-pdv-sb-item ' + (conf ? 'pm-pdv-sb-err' : pend ? 'pm-pdv-sb-warn' : 'pm-pdv-sb-ok');
    }
    var sbSync = $('pm-pdv-sb-sync');
    if (sbSync) {
      sbSync.textContent = sincronizando ? 'Sincronizando…'
        : erroSync ? 'Sync: erro (' + erroSync + ')'
        : ultimaSync ? 'Última sync: ' + horaDe(ultimaSync)
        : (cacheOffline ? 'Cache: ' + horaDe(cacheOffline.gerado_em) : '');
      sbSync.className = 'pm-pdv-sb-item ' + (erroSync ? 'pm-pdv-sb-err' : '');
    }
    var sbBanco = $('pm-pdv-sb-banco-local');
    if (sbBanco) {
      var contagens = cacheOffline
        ? (cacheOffline.produtos || []).length + ' prod. · ' + (cacheOffline.clientes || []).length + ' clientes'
        : '';
      if (baixandoCache) {
        sbBanco.textContent = 'Banco local: baixando…' + (contagens ? ' (atual: ' + contagens + ')' : '');
        sbBanco.className = 'pm-pdv-sb-item pm-pdv-sb-warn';
        sbBanco.title = 'Baixando produtos/clientes do Painel para o IndexedDB deste aparelho (base grande pode levar minutos).';
      } else if (erroCache) {
        sbBanco.textContent = 'Banco local: ERRO ao baixar' + (cacheOffline ? ' (vale o de ' + horaDe(cacheOffline.gerado_em) + ' · ' + contagens + ')' : ' · sem cache');
        sbBanco.className = 'pm-pdv-sb-item pm-pdv-sb-err';
        sbBanco.title = erroCache + ' Use o botão Baixar banco local para tentar de novo.';
      } else if (!cacheOffline) {
        sbBanco.textContent = 'Banco local: sem cache';
        sbBanco.className = 'pm-pdv-sb-item pm-pdv-sb-err';
        sbBanco.title = 'Nenhum banco local guardado neste aparelho. Use o botão Baixar banco local (precisa estar online e logado no caixa).';
      } else {
        var idadeMin = Math.max(0, Math.round((Date.now() - new Date(cacheOffline.gerado_em).getTime()) / 60000));
        var vencido = idadeMin > cacheMinutos();
        sbBanco.textContent = 'Banco local: ' + (vencido ? 'desatualizado há ' + idadeMin + ' min (' + horaDe(cacheOffline.gerado_em) + ')' : 'atualizado ' + horaDe(cacheOffline.gerado_em)) +
          ' · ' + contagens + ' · a cada ' + cacheMinutos() + ' min';
        sbBanco.className = 'pm-pdv-sb-item ' + (vencido ? 'pm-pdv-sb-warn' : 'pm-pdv-sb-ok');
        sbBanco.title = 'Produtos/preços/clientes em cache de ' + (cacheOffline.gerado_em || '') +
          (cacheOffline.truncado && (cacheOffline.truncado.produtos || cacheOffline.truncado.clientes) ? ' (cache truncado no teto)' : '') +
          '. Pendências na fila: ' + filaPendentes().length + '.';
      }
    }
    var btnBanco = $('pm-pdv-btn-banco');
    if (btnBanco) {
      btnBanco.disabled = !!baixandoCache;
      btnBanco.textContent = baixandoCache ? 'Baixando…' : 'Baixar banco local';
    }
    var btnFila = $('pm-pdv-btn-fila');
    if (btnFila) btnFila.textContent = 'Fila offline' + (filaOps.length ? ' (' + filaOps.length + ')' : '');
    atualizarInfoOffline();
    sbRede(); sbRelogio();
    sbAgendarAjuste();
  }
  var btnSyncAgora = $('pm-pdv-btn-sync');
  if (btnSyncAgora) btnSyncAgora.addEventListener('click', function () { sincronizar(true); });
  var btnBancoEl = $('pm-pdv-btn-banco');
  if (btnBancoEl) btnBancoEl.addEventListener('click', function () { baixarCache(true); });
  var btnLogsEl = $('pm-pdv-btn-logs');
  if (btnLogsEl) btnLogsEl.addEventListener('click', abrirLogsLocais);
  var btnFilaEl = $('pm-pdv-btn-fila');
  if (btnFilaEl) btnFilaEl.addEventListener('click', abrirFila);
  window.addEventListener('online', function () {
    conexaoOk = true;
    sbAtualizar();
    baixarCache().then(function () { sincronizar(false); });
  });
  window.addEventListener('offline', function () { conexaoOk = false; sbAtualizar(); });
  setInterval(sbRelogio, 1000);
  // Ping leve de conexão a cada 30s (estado), sem recarregar a tela;
  // reconectou com fila pendente -> sincroniza; cache renova a cada
  // ~5 min. Offline, o ping falhando mantém o modo cache/fila.
  setInterval(function () {
    getJson(root.dataset.urlEstado).then(function (novo) {
      var estavaOffline = estaOffline();
      conexaoOk = true;
      var turnoAntes = turno && turno.id;
      aplicarEstado(novo);
      if ((turno && turno.id) !== turnoAntes) carregarVendas();
      pingsDesdeCache++;
      // Periodico: vencido baixa; em erro espera 2 min entre
      // tentativas (antes martelava a cada ping de 30s, sobrepondo
      // downloads longos); sem cache e sem erro baixa ja.
      var cacheVencido = !cacheOffline ||
        Date.now() - ultimaVerificacaoCache >= cacheMinutos() * 60000;
      var podeRetentar = !erroCache || Date.now() - ultimaTentativaCache >= 120000;
      if ((estavaOffline || cacheVencido) && podeRetentar) {
        pingsDesdeCache = 0;
        baixarCache();
      }
      if (filaPendentes().length) sincronizar(false);
      sbAtualizar();
    }).catch(function (err) {
      conexaoOk = false;
      sbAtualizar(err.rede ? '' : err.message);
    });
  }, 30000);
  // Gaveta de dinheiro: pulso ESC/POS via impressão (depende da
  // impressora térmica ligada à gaveta; sem ela, nada acontece).
  function abrirGaveta() {
    try {
      var quadro = document.createElement('iframe');
      quadro.style.display = 'none';
      document.body.appendChild(quadro);
      var doc = quadro.contentWindow.document;
      doc.open();
      doc.write('<pre style="font-family:monospace">\x1Bp\x00\x19\xfa</pre>');
      doc.close();
      quadro.contentWindow.focus();
      quadro.contentWindow.print();
      setTimeout(function () { quadro.remove(); }, 1500);
    } catch (e) { /* gaveta depende da impressora */ }
  }
  window.__pmPdvEssenciais = {
    root: root, config: function () { return config; },
    postJson: postJson, getJson: getJson, feedback: feedback,
    brl: brl, esc: esc, abrirModal: abrirModal, fecharModal: fecharModal,
    imprimirComprovante: imprimirComprovante, abrirGaveta: abrirGaveta,
    itens: function () { return itens; },
    definirItens: function (novos) { itens = novos || []; renderItens(); },
    cliente: function () { return cliente; },
    selecionarCliente: selecionarCliente,
    limparVenda: limparVenda, recalcular: recalcular,
    descontoTotal: function () { return parseCentavos($('pm-pdv-desconto-total').value); },
    definirDescontoTotal: function (centavos) {
      $('pm-pdv-desconto-total').value = centavos ? formatarCentavos(centavos) : '';
      recalcular();
    },
    usuario: usuario, turno: function () { return turno; }
  };
  tentarHorizontal();
  iniciarOffline();
});

/* PDV essenciais: suspender/orçamento, consultar venda antiga (2ª via
   + WhatsApp), devolução parcial, vale-troca, Pix QR com confirmação
   manual, leitura X, gaveta, troca rápida de operador e vendedor.
   Limites: Pix sem credencial de PSP não confirma sozinho (operador
   confere no banco e confirma); TEF não aciona pinpad (NSU manual). */
(function () {
  function iniciar() {
    var E = window.__pmPdvEssenciais;
    if (!E) { setTimeout(iniciar, 300); return; }
    var root = E.root;
    if (!root || root.dataset.pagina !== 'caixa') return;
    var config = E.config() || {};
    function $(id) { return document.getElementById(id); }
    function dados(r) { return (r && r.data) || r || {}; }

    // Vendedor/comissão: operadores da base (rota existente).
    var selVendedor = $('pm-pdv-vendedor');
    if (selVendedor && root.dataset.urlOperadores) {
      E.getJson(root.dataset.urlOperadores).then(function (r) {
        var lista = dados(r).operadores || dados(r) || [];
        (Array.isArray(lista) ? lista : []).forEach(function (op) {
          var o = document.createElement('option');
          o.value = op.id || op.usuario_id || '';
          o.textContent = op.nome || op.usuario_nome || ('#' + o.value);
          selVendedor.appendChild(o);
        });
      }).catch(function () { /* vendedor = operador */ });
      selVendedor.addEventListener('change', function () {
        window.__pmPdvVendedorId = selVendedor.value ? Number(selVendedor.value) : null;
      });
    }

    var btnGaveta = $('pm-pdv-btn-gaveta');
    if (btnGaveta) {
      btnGaveta.hidden = !config.gaveta_ativa;
      btnGaveta.addEventListener('click', function () { E.abrirGaveta(); });
    }

    function payloadVendaAtual(tipo) {
      var calc = E.recalcular();
      var cliente = E.cliente();
      return {
        tipo: tipo,
        cliente_id: cliente ? cliente.id : null,
        cliente_nome: cliente ? cliente.nome : '',
        itens: E.itens().map(function (i) {
          return { produto_id: i.produto_id, codigo: i.codigo || '', descricao: i.descricao,
            quantidade: i.quantidade, preco_unitario_centavos: i.preco_centavos,
            desconto_centavos: i.desconto_centavos, serial: i.serial || '',
            garantia_meses: i.garantia_meses || 0,
            fracionado: !!i.fracionado, pesavel: !!i.pesavel };
        }),
        desconto_total_centavos: E.descontoTotal(),
        total_centavos: calc.totais.total
      };
    }
    function suspender(tipo) {
      if (!E.itens().length) { E.feedback('Nada para suspender: adicione itens.', 'warn'); return; }
      E.postJson(root.dataset.urlSuspender, payloadVendaAtual(tipo)).then(function (r) {
        var d = dados(r);
        E.feedback((tipo === 'orcamento' ? 'Orçamento salvo' : 'Venda suspensa')
          + (d.codigo ? ' (' + d.codigo + ')' : '')
          + (d.validade_ate ? ', válido até ' + d.validade_ate : '') + '.', 'ok');
        window.__pmPdvSuspensaUuid = null;
        E.limparVenda();
      }).catch(function (err) { E.feedback(err.message, 'err'); });
    }
    var bSusp = $('pm-pdv-btn-suspender');
    if (bSusp) bSusp.addEventListener('click', function () { suspender('suspensa'); });
    var bOrc = $('pm-pdv-btn-orcamento');
    if (bOrc) bOrc.addEventListener('click', function () { suspender('orcamento'); });

    var bLista = $('pm-pdv-btn-suspensas');
    if (bLista) bLista.addEventListener('click', function () {
      E.getJson(root.dataset.urlSuspensas).then(function (r) {
        var lista = dados(r).suspensas || [];
        if (!lista.length) { E.feedback('Nenhuma venda suspensa/orçamento aberto.', 'warn'); return; }
        var html = lista.map(function (sv) {
          return '<div class="pm-pdv-total-linha"><span><strong>' + E.esc(sv.codigo || '') + '</strong> '
            + E.esc(sv.tipo === 'orcamento' ? 'Orçamento' : 'Suspensa') + ' · '
            + E.esc(sv.cliente_nome || 'sem cliente') + ' · ' + E.brl(sv.total_centavos || 0)
            + (sv.validade_ate ? ' · válido até ' + E.esc(sv.validade_ate) : '') + '</span>'
            + '<span><button type="button" class="pm-pdv-btn pm-pdv-btn-outline" data-recuperar="' + E.esc(sv.uuid) + '">Recuperar</button> '
            + '<button type="button" class="pm-pdv-btn pm-pdv-btn-outline pm-pdv-btn-danger" data-excluir-suspensa="' + E.esc(sv.uuid) + '">Excluir</button></span></div>';
        }).join('');
        E.abrirModal('Suspensas / orçamentos', html
          + '<div class="pm-pdv-actions"><button type="button" class="pm-pdv-btn" data-pm-fechar-modal>Fechar</button></div>');
        document.querySelectorAll('[data-recuperar]').forEach(function (btn) {
          btn.addEventListener('click', function () {
            E.postJson(root.dataset.urlRecuperarSuspensa, { uuid: btn.dataset.recuperar })
              .then(function (r2) {
                var d = dados(r2);
                var venda = d.venda || d;
                E.definirItens((venda.itens || []).map(function (i) {
                  return { produto_id: i.produto_id, codigo: i.codigo || '', descricao: i.descricao,
                    quantidade: Number(i.quantidade) || 1,
                    preco_centavos: i.preco_unitario_centavos || i.preco_centavos || 0,
                    desconto_centavos: i.desconto_centavos || 0, serial: i.serial || '',
                    garantia_meses: i.garantia_meses || 0,
                    fracionado: !!i.fracionado, pesavel: !!i.pesavel };
                }));
                if (venda.cliente_id) E.selecionarCliente({ id: venda.cliente_id, nome: venda.cliente_nome || '' });
                E.definirDescontoTotal(venda.desconto_total_centavos || 0);
                window.__pmPdvSuspensaUuid = venda.uuid || btn.dataset.recuperar;
                E.fecharModal();
                E.feedback('Venda recuperada p/ a tela.', 'ok');
              }).catch(function (err) { E.feedback(err.message, 'err'); });
          });
        });
        document.querySelectorAll('[data-excluir-suspensa]').forEach(function (btn) {
          btn.addEventListener('click', function () {
            if (!window.confirm('Excluir esta venda suspensa/orçamento?')) return;
            E.postJson(root.dataset.urlExcluirSuspensa, { uuid: btn.dataset.excluirSuspensa })
              .then(function () { E.fecharModal(); E.feedback('Excluída.', 'ok'); })
              .catch(function (err) { E.feedback(err.message, 'err'); });
          });
        });
      }).catch(function (err) { E.feedback(err.message, 'err'); });
    });

    // Consultar venda antiga: 2ª via, WhatsApp e devolução parcial.
    var bConsultar = $('pm-pdv-btn-consultar');
    if (bConsultar) bConsultar.addEventListener('click', function () {
      E.abrirModal('Consultar venda', '<form class="pm-pdv-form" id="pm-pdv-form-consultar">'
        + '<label>Nº da venda (PDV/base), código, cliente ou serial/IMEI '
        + '<input name="busca" required autocomplete="off" placeholder="Ex.: 123" /></label>'
        + '<div class="pm-pdv-actions"><button type="button" class="pm-pdv-btn" data-pm-fechar-modal>Voltar</button>'
        + '<button type="submit" class="pm-pdv-btn pm-pdv-btn-primary">Buscar</button></div></form>'
        + '<div id="pm-pdv-consulta-resultado"></div>');
      $('pm-pdv-form-consultar').addEventListener('submit', function (ev) {
        ev.preventDefault();
        var busca = ev.target.busca.value.trim();
        E.postJson(root.dataset.urlConsultarVenda, { busca: busca }).then(function (r) {
          var d = dados(r);
          var vendas = d.vendas || (d.venda ? [d.venda] : []);
          var box = $('pm-pdv-consulta-resultado');
          if (!vendas.length) { box.innerHTML = '<p class="pm-pdv-muted">Nenhuma venda encontrada.</p>'; return; }
          box.innerHTML = vendas.map(function (v, idx) {
            var tel = String(v.cliente_telefone || '').replace(/\D/g, '');
            var wa = tel ? 'https://wa.me/' + (tel.length <= 11 ? '55' + tel : tel)
              + '?text=' + encodeURIComponent('Olá! Segue o resumo da sua compra '
                + (v.codigo || ('#' + v.id)) + ' no valor de ' + E.brl(v.total_centavos || 0) + '.') : '';
            return '<div><p><strong>' + E.esc(v.codigo || ('Venda #' + v.id)) + '</strong> · '
              + E.esc(v.cliente_nome || 'sem cliente') + ' · ' + E.brl(v.total_centavos || 0)
              + ' · ' + E.esc(v.criado_em || '') + '</p>'
              + '<div class="pm-pdv-actions">'
              + '<button type="button" class="pm-pdv-btn pm-pdv-btn-outline" data-segunda-via="' + idx + '">2ª via</button>'
              + (wa ? '<a class="pm-pdv-btn pm-pdv-btn-outline" target="_blank" rel="noopener" href="' + wa + '">WhatsApp</a>' : '')
              + '<button type="button" class="pm-pdv-btn pm-pdv-btn-outline" data-devolver="' + idx + '">Devolver itens</button>'
              + '</div><div id="pm-pdv-devolucao-' + idx + '"></div></div>';
          }).join('');
          box.querySelectorAll('[data-segunda-via]').forEach(function (btn) {
            btn.addEventListener('click', function () {
              var v = vendas[Number(btn.dataset.segundaVia)];
              E.imprimirComprovante({ itens: v.itens || [], pagamentos: v.pagamentos || [],
                total_centavos: v.total_centavos, troco_centavos: v.troco_centavos || 0,
                desconto_total_centavos: v.desconto_total_centavos || 0,
                venda_base_id: v.venda_base_id, cliente_nome: v.cliente_nome || '',
                operador: v.operador_nome || '' }, false);
            });
          });
          box.querySelectorAll('[data-devolver]').forEach(function (btn) {
            btn.addEventListener('click', function () {
              var idx = Number(btn.dataset.devolver);
              var v = vendas[idx];
              var alvo = $('pm-pdv-devolucao-' + idx);
              alvo.innerHTML = '<form class="pm-pdv-form" data-form-devolucao>'
                + (v.itens || []).map(function (i) {
                  var restante = Math.max(0, Number(i.quantidade || 0) - Number(i.quantidade_devolvida || 0));
                  return '<label>' + E.esc(i.descricao) + ' (restante ' + restante + ') '
                    + '<input type="number" step="0.001" min="0" max="' + restante + '" value="0" '
                    + 'data-dev-item="' + (i.id || '') + '" /></label>';
                }).join('')
                + '<label>Forma do estorno <select name="forma_estorno">'
                + '<option value="dinheiro">Dinheiro (sai do caixa)</option>'
                + '<option value="vale_troca">Vale-troca</option>'
                + '<option value="pix">Pix (devolver pelo banco)</option>'
                + '<option value="cartao_credito">Cartão (estornar na maquininha)</option>'
                + '<option value="tef_credito">TEF (estornar no pinpad)</option></select></label>'
                + '<label>Motivo <input name="motivo" autocomplete="off" /></label>'
                + '<button type="submit" class="pm-pdv-btn pm-pdv-btn-danger">Registrar devolução</button></form>';
              alvo.querySelector('[data-form-devolucao]').addEventListener('submit', function (ev2) {
                ev2.preventDefault();
                var itens = [];
                alvo.querySelectorAll('[data-dev-item]').forEach(function (input) {
                  var qtd = Number(String(input.value).replace(',', '.')) || 0;
                  if (qtd > 0) itens.push({ item_id: Number(input.dataset.devItem), quantidade: qtd });
                });
                if (!itens.length) { E.feedback('Informe a quantidade de ao menos um item.', 'warn'); return; }
                E.postJson(root.dataset.urlDevolver, {
                  venda_id: v.id, itens: itens,
                  forma_estorno: ev2.target.forma_estorno.value,
                  motivo: ev2.target.motivo.value.trim()
                }).then(function (r2) {
                  var d2 = dados(r2);
                  E.feedback('Devolução registrada: ' + E.brl(d2.total_centavos || 0)
                    + (d2.vale_codigo ? ' · vale ' + d2.vale_codigo : '')
                    + (d2.aviso ? ' · ' + d2.aviso : ''), 'ok');
                  E.fecharModal();
                }).catch(function (err) { E.feedback(err.message, 'err'); });
              });
            });
          });
        }).catch(function (err) { E.feedback(err.message, 'err'); });
      });
    });

    // Leitura X: retrato do turno sem fechar.
    var bX = $('pm-pdv-btn-leitura-x');
    if (bX) bX.addEventListener('click', function () {
      E.getJson(root.dataset.urlLeituraX).then(function (r) {
        var d = dados(r);
        var linhas = Object.keys(d).filter(function (k) {
          return typeof d[k] !== 'object';
        }).map(function (k) {
          var v = d[k];
          var texto = /centavos/.test(k) ? E.brl(Number(v) || 0) : String(v == null ? '—' : v);
          return '<div class="pm-pdv-total-linha"><span>' + E.esc(k.replace(/_/g, ' '))
            + '</span><span>' + E.esc(texto) + '</span></div>';
        }).join('');
        E.abrirModal('Leitura X (sem fechar o caixa)', linhas
          + '<div class="pm-pdv-actions"><button type="button" class="pm-pdv-btn" onclick="window.print()">Imprimir</button>'
          + '<button type="button" class="pm-pdv-btn" data-pm-fechar-modal>Fechar</button></div>');
      }).catch(function (err) { E.feedback(err.message, 'err'); });
    });

    // Troca rápida de operador: suspende a venda atual e volta ao
    // login do caixa (o turno passa a ser o do novo operador).
    var bTrocar = $('pm-pdv-btn-trocar-operador');
    if (bTrocar) bTrocar.addEventListener('click', function () {
      if (!window.confirm('Trocar de operador? A venda atual é suspensa e o caixa volta ao login.')) return;
      var sair = function () { window.location.href = root.dataset.urlSair || '/'; };
      if (E.itens().length) {
        E.postJson(root.dataset.urlSuspender, payloadVendaAtual('suspensa'))
          .then(sair).catch(function (err) { E.feedback(err.message, 'err'); });
      } else sair();
    });

    // Vale-troca: consultar saldo (delegação, campo nasce no modal).
    document.addEventListener('click', function (ev) {
      if (ev.target.id === 'pm-pdv-vale-consultar') {
        var codigo = (($('pm-pdv-vale-codigo') || {}).value || '').trim();
        var info = $('pm-pdv-vale-info');
        if (!codigo) { if (info) info.textContent = 'Informe o código do vale.'; return; }
        E.postJson(root.dataset.urlVale, { codigo: codigo }).then(function (r) {
          var d = dados(r);
          if (info) info.textContent = 'Saldo ' + E.brl(d.saldo_centavos || 0)
            + (d.validade_ate ? ' · válido até ' + d.validade_ate : '');
        }).catch(function (err) { if (info) info.textContent = err.message; });
      }
      if (ev.target.id === 'pm-pdv-pix-qr') {
        var inputPix = document.querySelector('#pm-pdv-pagamentos [data-forma="pix"]');
        var valorTexto = inputPix ? inputPix.value.replace(/\./g, '').replace(',', '.') : '';
        var valorCentavos = Math.round((Number(valorTexto) || 0) * 100);
        if (!valorCentavos) {
          var calc = E.recalcular();
          valorCentavos = Math.max(0, calc.totais.total - calc.pago);
        }
        if (!valorCentavos) { E.feedback('Informe o valor do Pix.', 'warn'); return; }
        E.postJson(root.dataset.urlPix, { acao: 'qr', valor_centavos: valorCentavos })
          .then(function (r) {
            var d = dados(r);
            window.__pmPdvPixTxid = d.txid || null;
            var info = $('pm-pdv-pix-info');
            E.abrirModal('Pix — ' + E.brl(valorCentavos),
              '<div style="text-align:center"><img id="pm-pdv-pix-img" alt="QR Code Pix" style="max-width:280px;width:100%" />'
              + '<p class="pm-pdv-muted">Cliente escaneia e paga. Confira o recebimento no banco '
              + 'e confirme aqui (sem integração com o banco, a confirmação é manual).</p>'
              + '<label>Copia-e-cola <input id="pm-pdv-pix-copia" readonly value="' + E.esc(d.copia_e_cola || '') + '" /></label></div>'
              + '<div class="pm-pdv-actions"><button type="button" class="pm-pdv-btn" id="pm-pdv-pix-copiar">Copiar</button>'
              + '<button type="button" class="pm-pdv-btn pm-pdv-btn-success" id="pm-pdv-pix-confirmar">Recebi — confirmar</button>'
              + '<button type="button" class="pm-pdv-btn" data-pm-fechar-modal>Voltar</button></div>');
            // Imagem do QR pela rota da base (POST com CSRF via postJson binário não serve; usa fetch).
            var corpo = new URLSearchParams();
            corpo.set(root.dataset.csrfName, root.dataset.csrfHash);
            corpo.set('payload', JSON.stringify({ texto: d.copia_e_cola || '' }));
            fetch(root.dataset.urlQrPix, { method: 'POST', credentials: 'same-origin',
              headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: corpo.toString() })
              .then(function (resp) { return resp.blob(); })
              .then(function (blob) {
                var img = $('pm-pdv-pix-img');
                if (img && blob.type.indexOf('image') === 0) img.src = URL.createObjectURL(blob);
              }).catch(function () { /* copia-e-cola continua valendo */ });
            var bCopiar = $('pm-pdv-pix-copiar');
            if (bCopiar) bCopiar.addEventListener('click', function () {
              var campo = $('pm-pdv-pix-copia');
              campo.select();
              if (navigator.clipboard) navigator.clipboard.writeText(campo.value);
            });
            var bConfirmar = $('pm-pdv-pix-confirmar');
            if (bConfirmar) bConfirmar.addEventListener('click', function () {
              E.postJson(root.dataset.urlPix, { acao: 'confirmar', txid: d.txid })
                .then(function () {
                  if (info) info.textContent = 'Pix confirmado.';
                  E.fecharModal();
                  E.feedback('Pix confirmado manualmente.', 'ok');
                }).catch(function (err) { E.feedback(err.message, 'err'); });
            });
          }).catch(function (err) { E.feedback(err.message, 'err'); });
      }
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar);
  else iniciar();
})();
