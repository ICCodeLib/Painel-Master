'use strict';
/* Gerenciador de Impressões v1.0.1 — impressão local sem confirmação.
 * Fala com o PM-Impressao.exe deste computador (bandeja do Windows,
 * http://127.0.0.1:17890) e sincroniza configurações/log com o
 * módulo pelo navegador logado (relay): o log pendente do app é
 * postado no controller da base (etiquetas/ajax_impressao_local_
 * sincronizar), que registra no Painel (impressoes/log/registrar,
 * idempotente por uuid) com a chave da instalação — chave nenhuma
 * fica no PC do terminal. Protocolo: docs/GERENCIADOR-IMPRESSOES.md.
 *
 * Uso:
 *   PMImpressaoLocal.imprimir({situacao:'produto_preco',
 *     tipo:'etiqueta', itens:[{linhas:['Nome','R$ 1,00'],
 *     codigo:{valor:'789',tipo:'barras',formato:'ean13',
 *     texto:'789'}, quantidade:2}]})
 *   PMImpressaoLocal.sincronizar({urlSincronizar, csrfName,
 *     csrfHash, urlEstado}) // log + snapshot de configuração
 * Sem o app aberto, imprimir() rejeita com a orientação de abrir o
 * Gerenciador de Impressões — quem chama decide o fallback
 * (página de impressão do navegador). */
(function () {
  if (window.PMImpressaoLocal) return;
  var BASE_PADRAO = 'http://127.0.0.1:17890';

  function parseSeguro(t) { try { return JSON.parse(t); } catch (e) { return null; } }

  function chamar(base, rota, corpo, token) {
    var headers = { 'Accept': 'application/json' };
    if (corpo) headers['Content-Type'] = 'application/json';
    if (token) headers['X-PM-Impressao-Token'] = token;
    return fetch(base + rota, {
      method: corpo ? 'POST' : 'GET', headers: headers,
      body: corpo ? JSON.stringify(corpo) : undefined, cache: 'no-store'
    }).then(function (r) { return r.text(); }).then(function (texto) {
      var json = parseSeguro(texto);
      if (!json) throw new Error('Gerenciador de Impressões respondeu algo inesperado.');
      return json;
    }).catch(function (e) {
      if (e && /Gerenciador/.test(e.message)) throw e;
      throw new Error('Gerenciador não respondeu: abra o PM-Impressao.exe e tente de novo.');
    });
  }

  function estado(opcoes) {
    opcoes = opcoes || {};
    return chamar(opcoes.base || BASE_PADRAO, '/api/estado', null, opcoes.token);
  }

  function imprimir(pedido, opcoes) {
    opcoes = opcoes || {};
    return chamar(opcoes.base || BASE_PADRAO, '/api/imprimir', pedido, opcoes.token)
      .then(function (r) {
        if (!r.ok) throw new Error(r.erro || 'Não imprimiu neste terminal.');
        /* Sincroniza o log em seguida, sem travar a impressão. */
        if (opcoes.urlSincronizar) {
          sincronizar(opcoes).catch(function () { /* fica pendente p/ próxima */ });
        }
        return r;
      });
  }

  /* POST serializado na base (CSRF regenera a cada POST): parse
   * seguro, renova o token da resposta e repete uma vez após 403
   * sem JSON renovando pela rota de estado (guia itens 58/60). */
  var filaPost = Promise.resolve();
  function postBase(opcoes, corpo) {
    function tentar() {
      var form = new FormData();
      form.append(opcoes.csrfName, opcoes.csrfHash);
      form.append('payload', JSON.stringify(corpo));
      return fetch(opcoes.urlSincronizar, {
        method: 'POST', body: form, credentials: 'same-origin',
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
      }).then(function (r) { return r.text().then(function (t) { return { status: r.status, json: parseSeguro(t) }; }); });
    }
    var execucao = filaPost.then(function () {
      return tentar().then(function (r) {
        if (r.json && r.json.csrf_hash) opcoes.csrfHash = r.json.csrf_hash;
        if (r.status === 403 && !r.json && opcoes.urlEstado) {
          return fetch(opcoes.urlEstado, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (resp) { return resp.text(); })
            .then(function (t) {
              var j = parseSeguro(t);
              if (j && j.csrf_hash) opcoes.csrfHash = j.csrf_hash;
              return tentar();
            }).then(function (r2) {
              if (r2.json && r2.json.csrf_hash) opcoes.csrfHash = r2.json.csrf_hash;
              return r2;
            });
        }
        return r;
      });
    });
    filaPost = execucao.then(function () {}, function () {});
    return execucao.then(function (r) {
      if (!r.json || !r.json.ok) {
        throw new Error((r.json && r.json.error) || ('Sincronização recusada (HTTP ' + r.status + ').'));
      }
      return r.json.data || {};
    });
  }

  function sincronizar(opcoes) {
    opcoes = opcoes || {};
    if (!opcoes.urlSincronizar || !opcoes.csrfName) {
      return Promise.reject(new Error('sincronizar() precisa de urlSincronizar e csrfName/csrfHash da tela.'));
    }
    var base = opcoes.base || BASE_PADRAO;
    return Promise.all([
      estado(opcoes),
      chamar(base, '/api/logs-pendentes', null, opcoes.token)
    ]).then(function (partes) {
      var est = partes[0], pendentes = partes[1];
      var itens = pendentes.logs || [];
      return postBase(opcoes, {
        terminal_id: est.terminal_id, terminal_nome: est.terminal_nome,
        versao_app: est.versao, config: est.situacoes, itens: itens
      }).then(function (dados) {
        var uuids = dados.uuids || itens.map(function (i) { return i.uuid; });
        return chamar(base, '/api/logs-confirmar', { uuids: uuids }, opcoes.token)
          .then(function () {
            return { aceitos: dados.aceitos || 0, pendentes: itens.length - uuids.length,
              terminal_id: est.terminal_id, config: est.situacoes };
          });
      });
    });
  }

  window.PMImpressaoLocal = {
    basePadrao: BASE_PADRAO, estado: estado, imprimir: imprimir, sincronizar: sincronizar
  };
})();
