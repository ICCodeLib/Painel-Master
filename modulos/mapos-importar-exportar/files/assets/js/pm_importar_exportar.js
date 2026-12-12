// Importar / Exportar v1.0.1 — apresentação (responsivo PC + celular).
// Telas SEPARADAS: Exportar (seleção múltipla/lote + apagar pós-exportação
// com confirmação forte) e Importar (prévia por objeto; idêntico sem
// de/para). Cada OS/venda/pedido é um objeto completo e coeso.
// Arquivo externo versionado (?v=110): a CSP da base é script-src 'self'
// (script inline, mesmo com nonce, é bloqueado). Dados iniciais vêm em
// JSON embutido (type="application/json", não executável).
// Valores monetários SEMPRE em centavos (inteiros) no contrato com o
// Painel. O pacote .edg é montado/validado pelo Painel: exportar baixa
// o arquivo devolvido; importar envia o arquivo escolhido e só grava
// depois da confirmação do de/para nesta tela. O usuário vai da sessão
// da base (controller) — o navegador nunca envia usuario_id/admin.
document.addEventListener('DOMContentLoaded', function () {
  if (window.__pmImportarExportarCarregado) return; window.__pmImportarExportarCarregado = true;
  var root = document.getElementById('pm-importar-exportar-app');
  if (!root) return;

  var csrfName = root.dataset.csrfName;
  var csrfHash = root.dataset.csrfHash;
  var dados = {};
  try { dados = JSON.parse(document.getElementById('pm-importar-exportar-dados').textContent || '{}'); } catch (e) { dados = {}; }
  var config = dados.config || {};
  var previaAtual = null;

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
  function dataBr(valor) {
    if (!valor) return '—';
    var s = String(valor);
    var m = s.match(/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2}))?/);
    if (!m) return s;
    return m[3] + '/' + m[2] + '/' + m[1] + (m[4] ? ' ' + m[4] + ':' + m[5] : '');
  }
  function feedback(msg, tipo) {
    // Erro não deixa "Carregando…" para sempre (1.0.1).
    if (msg && tipo === 'err') {
      document.querySelectorAll('*').forEach(function (el) {
        if (!el.children.length && /^Carregando/.test(el.textContent.trim())) el.textContent = msg;
      });
    }
    var box = $('pm-ie-feedback');
    if (!box) return;
    box.className = 'pm-ie-alert pm-ie-alert-' + (tipo || 'ok');
    box.textContent = msg;
    box.hidden = !msg;
    if (msg) box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }

  // ---- Comunicação com o controller (que repassa ao Painel) ----
  function tratarResposta(resp) {
    return resp.text().then(function (texto) {
      var json = null;
      try { json = JSON.parse(texto); } catch (e) { /* não-JSON */ }
      if (!json) throw new Error('A base respondeu HTTP ' + resp.status + ' sem JSON (sessão expirada ou permissão?). Recarregue a tela.');
      if (json.csrf_hash) csrfHash = json.csrf_hash; // CSRF regenera a cada POST
      if (!json.ok) {
        var erro = new Error(json.error || 'Operação recusada pelo Painel.');
        erro.code = json.code || '';
        erro.data = json.data || null;
        throw erro;
      }
      return json.data || {};
    });
  }
  function getJson(url) {
    return fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(tratarResposta);
  }
  function postJson(url, payload, signal) {
    var fd = new FormData();
    fd.append(csrfName, csrfHash);
    fd.append('payload', JSON.stringify(payload || {}));
    return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', signal: signal || undefined, headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(tratarResposta);
  }
  function postArquivo(url, arquivo, payload) {
    var fd = new FormData();
    fd.append(csrfName, csrfHash);
    fd.append('pacote', arquivo);
    fd.append('payload', JSON.stringify(payload || {}));
    return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(tratarResposta);
  }
  function comQuery(url, params) {
    var qs = Object.keys(params || {}).filter(function (k) { return params[k] !== '' && params[k] != null; })
      .map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(params[k]); }).join('&');
    return qs ? url + (url.indexOf('?') >= 0 ? '&' : '?') + qs : url;
  }
  function ocupado(botao, sim, rotulo) {
    if (!botao) return;
    botao.disabled = !!sim;
    if (rotulo) {
      if (sim) { botao.dataset.rotulo = botao.textContent; botao.textContent = rotulo; }
      else if (botao.dataset.rotulo) botao.textContent = botao.dataset.rotulo;
    }
  }

  // ===================== Página principal =====================
  function rotuloTipo(tipo) {
    return tipo === 'os' ? 'OS' : (tipo === 'pedido' ? 'Pedido' : 'Venda');
  }
  // ---------- Histórico recente (abas Exportar e Importar) ----------
  function renderHistorico(pacotes) {
    var box = $('pm-ie-historico');
    if (!box) return;
    if (!pacotes.length) {
      box.innerHTML = '<div class="pm-ie-vazio">Nenhum pacote ainda.</div>';
      return;
    }
    box.innerHTML = pacotes.map(function (p) {
      var numero = p.direcao === 'importacao'
        ? rotuloTipo(p.tipo) + ' nº ' + esc(p.destino_id) + ' (origem nº ' + esc(p.origem_id) + ')'
        : rotuloTipo(p.tipo) + ' nº ' + esc(p.origem_id);
      var selo = p.status === 'exportado_e_excluido'
        ? 'Exportado e apagado'
        : (p.status === 'importacao_desfeita' ? 'Importação desfeita'
          : (p.direcao === 'importacao' ? 'Importado' : 'Exportado'));
      var acoes = '';
      if (p.pode_baixar) {
        acoes += '<button type="button" class="pm-ie-btn pm-ie-btn-sm" data-baixar-pacote="'
          + esc(p.pacote_uuid) + '">Rebaixar .edg</button> ';
      }
      if (p.pode_desfazer) {
        acoes += '<button type="button" class="pm-ie-btn pm-ie-btn-sm" data-desfazer-pacote="'
          + esc(p.pacote_uuid) + '">Desfazer importação</button>';
      }
      return '<div class="pm-ie-item"><div>'
        + '<p class="pm-ie-item-titulo"><span class="pm-ie-badge pm-ie-badge-' + esc(p.status) + '">'
        + selo + '</span> ' + numero + '</p>'
        + '<div class="pm-ie-muted">' + esc(p.cliente_nome || '—') + ' · ' + esc(brl(p.valor_centavos))
        + ' · ' + esc(dataBr(p.criado_em))
        + (p.origem_instalacao ? ' · ' + esc(p.origem_instalacao) : '')
        + '</div>' + (acoes ? '<div class="pm-ie-actions">' + acoes + '</div>' : '')
        + '</div></div>';
    }).join('');
  }
  document.addEventListener('click', function (ev) {
    var baixar = ev.target.closest('[data-baixar-pacote]');
    if (baixar) {
      ocupado(baixar, true, 'Baixando…');
      postJson(root.dataset.urlPacoteBaixar, { pacote_uuid: baixar.dataset.baixarPacote })
        .then(function (data) { baixarPacote(data); feedback('Pacote rebaixado do histórico.', 'ok'); })
        .catch(function (e) { feedback(e.message, 'err'); })
        .finally(function () { ocupado(baixar, false); });
      return;
    }
    var desfazer = ev.target.closest('[data-desfazer-pacote]');
    if (desfazer) {
      var digitado = window.prompt(
        'Desfazer apaga o que este pacote importou nesta base (registro já faturado/convertido trava).\nDigite DESFAZER para confirmar:');
      if (digitado !== 'DESFAZER') { feedback('Desfazer cancelado: nada foi apagado.', 'warn'); return; }
      ocupado(desfazer, true, 'Desfazendo…');
      postJson(root.dataset.urlDesfazer, {
        pacote_uuid: desfazer.dataset.desfazerPacote,
        confirmacao: 'DESFAZER', ciente: true
      }).then(function (data) {
        feedback(data.mensagem || 'Importação desfeita.', data.travados ? 'warn' : 'ok');
        carregarHistorico();
      }).catch(function (e) { feedback(e.message, 'err'); })
        .finally(function () { ocupado(desfazer, false); });
    }
  });
  function carregarHistorico() {
    if (!$('pm-ie-historico')) return;
    getJson(comQuery(root.dataset.urlHistorico, { limite: 20 }))
      .then(function (data) { renderHistorico(data.pacotes || []); })
      .catch(function () { /* histórico é apoio */ });
  }
  function renderHistoricoCompartilhado() {
    renderHistorico(dados.historico || []);
  }

  function baixarPacote(data) {
    var binario = atob(data.pacote_base64 || '');
    var bytes = new Uint8Array(binario.length);
    for (var i = 0; i < binario.length; i++) bytes[i] = binario.charCodeAt(i);
    var blob = new Blob([bytes], { type: 'application/octet-stream' });
    var a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = data.nome_arquivo || 'pacote.edg';
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(function () { URL.revokeObjectURL(a.href); }, 4000);
  }

  // ===================== Aba EXPORTAR =====================
  if (root.dataset.pagina === 'exportar' || root.dataset.pagina === 'principal') {
    var selecao = {}; // chave tipo:id -> item (persiste entre tipos/buscas)
    var ultimaExportacao = null; // {pacote_uuid, registros:[resumo]}

    function chaveItem(item) { return item.tipo + ':' + item.id; }
    function selecionados() { return Object.keys(selecao).map(function (k) { return selecao[k]; }); }

    function renderResumoLote() {
      var box = $('pm-ie-lote-resumo');
      var lista = selecionados();
      if (!box) return;
      box.hidden = lista.length === 0;
      if (!lista.length) return;
      var total = lista.reduce(function (soma, item) { return soma + (Number(item.total_centavos) || 0); }, 0);
      $('pm-ie-lote-titulo').textContent = lista.length + ' objeto(s) selecionado(s) · ' + brl(total);
      $('pm-ie-lote-detalhe').textContent = lista.map(function (item) {
        return rotuloTipo(item.tipo) + ' nº ' + item.id
          + (item.cliente_nome ? ' (' + item.cliente_nome + ')' : '');
      }).join(' · ');
    }

    function buscar() {
      var tipo = $('pm-ie-tipo').value;
      var busca = $('pm-ie-busca').value.trim();
      var status = $('pm-ie-status') ? $('pm-ie-status').value.trim() : '';
      var lista = $('pm-ie-resultados');
      lista.innerHTML = '<div class="pm-ie-vazio">Buscando…</div>';
      getJson(comQuery(root.dataset.urlBuscar, { tipo: tipo, busca: busca, status: status })).then(function (data) {
        var itens = data.itens || [];
        if (!itens.length) {
          lista.innerHTML = '<div class="pm-ie-vazio">Nenhum registro encontrado.</div>';
          return;
        }
        lista.innerHTML = itens.map(function (item) {
          var marcado = !!selecao[chaveItem(item)];
          return '<div class="pm-ie-item' + (marcado ? ' pm-ie-item-selecionado' : '') + '"><div>'
            + '<label class="pm-ie-selecionar"><input type="checkbox" data-selecionar="' + esc(item.id)
            + '" data-tipo="' + esc(item.tipo) + '"' + (marcado ? ' checked' : '') + '>'
            + '<span><span class="pm-ie-item-titulo">' + rotuloTipo(item.tipo) + ' nº ' + esc(item.id)
            + (item.codigo ? ' · ' + esc(item.codigo) : '')
            + ' <span class="pm-ie-badge pm-ie-badge-' + esc(item.tipo) + '">' + esc(item.status || '') + '</span>'
            + (item.tipo_pedido ? ' <span class="pm-ie-badge">' + esc(item.tipo_pedido) + '</span>' : '')
            + (item.faturado ? ' <span class="pm-ie-badge">Faturado</span>' : '')
            + (item.convertido ? ' <span class="pm-ie-badge">Convertido</span>' : '') + '</span>'
            + '<span class="pm-ie-muted pm-ie-bloco">' + esc(item.cliente_nome || '—')
            + ' · ' + esc(dataBr(item.data)) + ' · ' + esc(brl(item.total_centavos))
            + (item.descricao ? ' · ' + esc(String(item.descricao).slice(0, 60)) : '') + '</span></span></label></div>'
            + '<button type="button" class="pm-ie-btn pm-ie-btn-verde" data-exportar="' + esc(item.id)
            + '" data-tipo="' + esc(item.tipo) + '">Exportar .edg</button></div>';
        }).join('');
        lista.querySelectorAll('[data-selecionar]').forEach(function (check) {
          check.addEventListener('change', function () {
            var item = itens.filter(function (i) {
              return String(i.id) === check.dataset.selecionar && i.tipo === check.dataset.tipo;
            })[0];
            if (!item) return;
            if (check.checked) selecao[chaveItem(item)] = item;
            else delete selecao[chaveItem(item)];
            check.closest('.pm-ie-item').classList.toggle('pm-ie-item-selecionado', check.checked);
            renderResumoLote();
          });
        });
      }).catch(function (e) {
        lista.innerHTML = '<div class="pm-ie-vazio">' + esc(e.message) + '</div>';
      });
    }

    function renderPosExportacao(data) {
      ultimaExportacao = data;
      var box = $('pm-ie-pos-exportacao');
      if (!box) return;
      var registros = data.registros || [];
      var usuario = dados.usuario || {};
      var html = '<div class="pm-ie-lote-resumo"><strong>Exportação concluída — '
        + registros.length + ' objeto(s) no pacote ' + esc(data.nome_arquivo || '.edg') + '</strong>'
        + '<div class="pm-ie-muted">' + registros.map(function (r) {
            return rotuloTipo(r.tipo) + ' nº ' + esc(r.id_origem)
              + (r.cliente_nome ? ' (' + esc(r.cliente_nome) + ')' : '')
              + ' · ' + esc(brl(r.total_centavos));
          }).join('<br>') + '</div>';
      if ((data.falhas || []).length) {
        html += '<div class="pm-ie-alert pm-ie-alert-warn">Não entraram no pacote: '
          + data.falhas.map(function (f) {
              return rotuloTipo(f.tipo) + ' nº ' + esc(f.id) + ' — ' + esc(f.erro);
            }).join(' ') + '</div>';
      }
      // Apagar após exportar: fluxo SEPARADO, desmarcado por padrão,
      // só admin, confirmação forte (ciência + digitar EXCLUIR + modal).
      if (usuario.usuario_admin) {
        html += '<div class="pm-ie-apagar"><strong>Apagar após exportar (opcional, só administrador)</strong>'
          + '<div class="pm-ie-muted">Apaga os objetos exportados neste pacote (auditado).</div>'
          + '<label class="pm-ie-check"><input type="checkbox" id="pm-ie-apagar-ciente">'
          + '<span>Entendi: os objetos acima serão apagados desta base.</span></label>'
          + '<div><label for="pm-ie-apagar-confirmacao">Digite EXCLUIR para liberar</label>'
          + '<input id="pm-ie-apagar-confirmacao" type="text" autocomplete="off" placeholder="EXCLUIR" /></div>'
          + '<div class="pm-ie-actions"><button type="button" class="pm-ie-btn pm-ie-btn-perigo" '
          + 'id="pm-ie-btn-apagar" disabled>Apagar objetos exportados…</button></div>'
          + '<div id="pm-ie-apagar-resultado"></div></div>';
      } else {
        html += '<div class="pm-ie-muted">Apagar após exportar: só administrador.</div>';
      }
      html += '</div>';
      box.innerHTML = html;
      var ciente = $('pm-ie-apagar-ciente');
      var confirmacao = $('pm-ie-apagar-confirmacao');
      var btnApagar = $('pm-ie-btn-apagar');
      if (ciente && confirmacao && btnApagar) {
        var liberar = function () {
          btnApagar.disabled = !(ciente.checked && confirmacao.value.trim() === 'EXCLUIR');
        };
        ciente.addEventListener('change', liberar);
        confirmacao.addEventListener('input', liberar);
        btnApagar.addEventListener('click', function () { abrirModalApagar(btnApagar); });
      }
      box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function abrirModalApagar(botaoOrigem) {
      var registros = (ultimaExportacao && ultimaExportacao.registros) || [];
      var fundo = document.createElement('div');
      fundo.className = 'pm-ie-modal-fundo';
      fundo.innerHTML = '<div class="pm-ie-modal" role="dialog" aria-modal="true" aria-label="Confirmar exclusão">'
        + '<h3>Apagar ' + registros.length + ' objeto(s) desta base?</h3>'
        + '<div class="pm-ie-muted">Exportados no pacote ' + esc(ultimaExportacao.nome_arquivo || '')
        + ' (UUID ' + esc(ultimaExportacao.pacote_uuid || '') + '):</div>'
        + '<div>' + registros.map(function (r) {
            return '<div class="pm-ie-objeto"><strong>' + rotuloTipo(r.tipo) + ' nº '
              + esc(r.id_origem) + '</strong><span class="pm-ie-muted">'
              + esc(r.cliente_nome || '—') + ' · ' + esc(brl(r.total_centavos)) + '</span></div>';
          }).join('') + '</div>'
        + '<div class="pm-ie-alert pm-ie-alert-warn">Apaga registros e vínculos (a base pode recusar). Fica na auditoria.</div>'
        + '<div class="pm-ie-actions">'
        + '<button type="button" class="pm-ie-btn" data-modal-cancelar>Cancelar</button>'
        + '<button type="button" class="pm-ie-btn pm-ie-btn-perigo" data-modal-confirmar>Sim, apagar</button>'
        + '</div></div>';
      root.appendChild(fundo);
      fundo.querySelector('[data-modal-cancelar]').addEventListener('click', function () { fundo.remove(); });
      fundo.addEventListener('click', function (ev) { if (ev.target === fundo) fundo.remove(); });
      fundo.querySelector('[data-modal-confirmar]').addEventListener('click', function () {
        var btn = this;
        ocupado(btn, true, 'Apagando…');
        postJson(root.dataset.urlExcluir, {
          pacote_uuid: ultimaExportacao.pacote_uuid,
          registros: registros.map(function (r) { return { tipo: r.tipo, id: r.id_origem }; }),
          confirmacao: $('pm-ie-apagar-confirmacao').value.trim(),
          ciente: $('pm-ie-apagar-ciente').checked
        }).then(function (data) {
          fundo.remove();
          var avisos = [];
          (data.resultados || []).forEach(function (r) { avisos = avisos.concat(r.avisos || []); });
          feedback(data.mensagem + '\n' + (data.resultados || []).map(function (r) {
            return rotuloTipo(r.tipo) + ' nº ' + r.id + ': ' + r.mensagem;
          }).join('\n') + (avisos.length ? '\n' + avisos.join(' ') : ''),
            data.erros ? 'warn' : 'ok');
          $('pm-ie-pos-exportacao').innerHTML = '';
          ultimaExportacao = null;
          selecao = {};
          renderResumoLote();
          carregarHistorico();
          buscar();
        }).catch(function (e) {
          fundo.remove();
          feedback(e.message, 'err');
        });
      });
    }

    var exportacaoAbort = null;
    function exportarRegistros(botao, registros) {
      var senha = $('pm-ie-senha') ? $('pm-ie-senha').value : '';
      var confirma = $('pm-ie-senha-confirma') ? $('pm-ie-senha-confirma').value : '';
      if (senha !== '' && senha.length < 6) {
        feedback('Senha do pacote precisa de ao menos 6 caracteres.', 'warn'); return;
      }
      if (senha !== confirma) {
        feedback('A confirmação da senha não bate. Confira e tente de novo.', 'warn'); return;
      }
      var payload = { registros: registros };
      if (senha !== '') payload.senha = senha;
      if ($('pm-ie-validade')) payload.validade_dias = Number($('pm-ie-validade').value || 0);
      ocupado(botao, true, 'Gerando pacote…');
      var progresso = $('pm-ie-exportar-progresso');
      var btnCancelar = $('pm-ie-btn-exportar-cancelar');
      if (progresso) progresso.hidden = false;
      if (btnCancelar) btnCancelar.hidden = false;
      exportacaoAbort = ('AbortController' in window) ? new AbortController() : null;
      postJson(root.dataset.urlExportar, payload,
        exportacaoAbort ? exportacaoAbort.signal : null)
        .then(function (data) {
          baixarPacote(data);
          var avisos = data.avisos || [];
          feedback('Pacote ' + (data.nome_arquivo || '.edg') + ' gerado ('
            + (data.protegido_senha ? 'protegido por senha, ' : '')
            + (data.expira_em ? 'expira em ' + dataBr(data.expira_em) + ', ' : '')
            + Math.round((data.tamanho || 0) / 1024) + ' KB, '
            + (data.registros || []).length + ' objeto(s)).'
            + (avisos.length ? '\nAvisos: ' + avisos.join(' ') : ''),
            avisos.length || (data.falhas || []).length ? 'warn' : 'ok');
          renderPosExportacao(data);
          carregarHistorico();
        })
        .catch(function (e) {
          feedback(e.name === 'AbortError'
            ? 'Exportação cancelada na tela (se o Painel já tinha gerado, a cópia fica no histórico).'
            : e.message, e.name === 'AbortError' ? 'warn' : 'err');
        })
        .finally(function () {
          ocupado(botao, false);
          if (progresso) progresso.hidden = true;
          if (btnCancelar) btnCancelar.hidden = true;
          exportacaoAbort = null;
        });
    }
    if ($('pm-ie-btn-exportar-cancelar')) {
      $('pm-ie-btn-exportar-cancelar').addEventListener('click', function () {
        if (exportacaoAbort) exportacaoAbort.abort();
      });
    }

    $('pm-ie-btn-buscar').addEventListener('click', buscar);
    $('pm-ie-busca').addEventListener('keydown', function (ev) { if (ev.key === 'Enter') buscar(); });
    if ($('pm-ie-status')) {
      $('pm-ie-status').addEventListener('keydown', function (ev) { if (ev.key === 'Enter') buscar(); });
    }
    $('pm-ie-tipo').addEventListener('change', buscar);
    $('pm-ie-resultados').addEventListener('click', function (ev) {
      var botao = ev.target.closest('[data-exportar]');
      if (botao) exportarRegistros(botao, [{ tipo: botao.dataset.tipo, id: Number(botao.dataset.exportar) }]);
    });
    $('pm-ie-btn-exportar-lote').addEventListener('click', function () {
      var lista = selecionados();
      if (!lista.length) { feedback('Selecione ao menos um objeto para exportar.', 'warn'); return; }
      exportarRegistros(this, lista.map(function (item) { return { tipo: item.tipo, id: item.id }; }));
    });
    $('pm-ie-btn-marcar-todos').addEventListener('click', function () {
      root.querySelectorAll('[data-selecionar]').forEach(function (check) {
        if (!check.checked) { check.checked = true; check.dispatchEvent(new Event('change')); }
      });
    });
    $('pm-ie-btn-limpar-selecao').addEventListener('click', function () {
      selecao = {};
      root.querySelectorAll('[data-selecionar]').forEach(function (check) {
        check.checked = false;
        check.closest('.pm-ie-item').classList.remove('pm-ie-item-selecionado');
      });
      renderResumoLote();
    });

    renderHistoricoCompartilhado();
    buscar();
  }

  // ===================== Aba IMPORTAR =====================
  if (root.dataset.pagina === 'importar') {
    function arquivoEscolhido() {
      var input = $('pm-ie-arquivo');
      return input.files && input.files[0] ? input.files[0] : null;
    }
    // Item idêntico já existente: SEM opções de de/para — mostra como
    // já existente e o Painel vincula automaticamente.
    function opcoesDePara(grupo, indice, item, rotuloIncluir, rotuloCandidato) {
      var sugestao = item.sugestao || { acao: 'incluir' };
      if (sugestao.identico && sugestao.acao === 'vincular') {
        var cand = (item.candidatos || []).filter(function (c) {
          return Number(c.id) === Number(sugestao.id);
        })[0];
        return '<div class="pm-ie-depara-opcoes"><div class="pm-ie-radio">'
          + '<span><span class="pm-ie-badge pm-ie-badge-identico">Já existente · idêntico</span> '
          + '<strong>' + esc(cand ? rotuloCandidato(cand) : ('#' + sugestao.id)) + '</strong>'
          + '<br><span class="pm-ie-muted">' + esc(sugestao.motivo || '')
          + '</span></span></div></div>';
      }
      var nome = 'depara-' + grupo + '-' + indice;
      var html = '<div class="pm-ie-depara-opcoes">';
      html += '<label class="pm-ie-radio"><input type="radio" name="' + nome + '" value="incluir"'
        + (sugestao.acao === 'incluir' ? ' checked' : '') + '><span><strong>' + esc(rotuloIncluir) + '</strong>'
        + (sugestao.acao === 'incluir' && sugestao.motivo ? '<br><span class="pm-ie-muted">' + esc(sugestao.motivo) + '</span>' : '')
        + '</span></label>';
      (item.candidatos || []).forEach(function (cand) {
        var marcada = sugestao.acao === 'vincular' && Number(sugestao.id) === Number(cand.id);
        html += '<label class="pm-ie-radio"><input type="radio" name="' + nome + '" value="vincular:' + esc(cand.id) + '"'
          + (marcada ? ' checked' : '') + '><span><strong>Vincular:</strong> ' + esc(rotuloCandidato(cand))
          + (marcada && sugestao.motivo ? '<br><span class="pm-ie-muted">' + esc(sugestao.motivo) + '</span>' : '')
          + '</span></label>';
      });
      return html + '</div>';
    }
    function renderPrevia(previa) {
      previaAtual = previa;
      var box = $('pm-ie-previa');
      var origem = previa.origem || {};
      var registros = previa.registros || [];
      var html = '<section class="pm-ie-card pm-ie-card-violeta"><h3>Prévia da importação</h3>';
      html += '<p class="pm-ie-muted">Pacote de "' + esc(origem.instalacao_nome || 'origem') + '"'
        + (origem.instalacao_url ? ' (' + esc(origem.instalacao_url) + ')' : '')
        + ' · ' + registros.length + ' objeto(s)'
        + (previa.lote ? ' em lote' : '')
        + (previa.protegido_senha ? ' · protegido por senha' : '')
        + (previa.expira_em ? ' · expira em ' + esc(dataBr(previa.expira_em)) : '')
        + '.</p>';
      // Objetos completos, um a um (itens/vínculos/histórico juntos).
      html += '<div class="pm-ie-depara">' + registros.map(function (reg) {
        var objeto = reg.objeto || reg;
        var selo = reg.identico
          ? ' <span class="pm-ie-badge pm-ie-badge-identico">Já existente · idêntico</span>' : '';
        return '<div class="pm-ie-objeto"><strong>' + rotuloTipo(reg.tipo) + ' original nº '
          + esc(reg.id_origem) + (reg.codigo ? ' · ' + esc(reg.codigo) : '') + selo + '</strong>'
          + '<span class="pm-ie-muted">' + esc(reg.cliente_nome || '—')
          + ' · status ' + esc(reg.status || '—') + (reg.faturado ? ' · faturado' : '')
          + ' · ' + esc(brl(reg.total_centavos))
          + ' · ' + esc(objeto.itens_produtos || 0) + ' produto(s), '
          + esc(objeto.itens_servicos || 0) + ' serviço(s), '
          + esc(objeto.equipamentos || 0) + ' equipamento(s), '
          + esc(objeto.anexos || 0) + ' anexo(s)'
          + (objeto.tem_financeiro ? ', com financeiro' : '') + '</span>'
          + (reg.identico && reg.ja_existente
            ? '<span class="pm-ie-muted">' + esc(reg.ja_existente.motivo || '')
              +'</span>' : '')
          + ((reg.anexos_detalhe || []).length
            ? '<div class="pm-ie-anexos">' + reg.anexos_detalhe.map(function (a) {
                return '<figure class="pm-ie-anexo">'
                  + (a.miniatura
                    ? '<img alt="" src="' + a.miniatura + '" />'
                    : '<span class="pm-ie-anexo-icone">📎</span>')
                  + '<figcaption>' + esc(a.nome) + '<br><span class="pm-ie-muted">'
                  + esc(a.mime || 'arquivo') + ' · ' + Math.max(1, Math.round((a.tamanho || 0) / 1024))
                  + ' KB</span></figcaption></figure>';
              }).join('') + '</div>'
            : '')
          + '<details class="pm-ie-detalhes"><summary>Histórico deste objeto</summary>'
          + '<div class="pm-ie-historico">' + esc(reg.historico || '') + '</div></details></div>';
      }).join('') + '</div>';
      if ((previa.modulos_faltantes || []).length) {
        html += '<div class="pm-ie-alert pm-ie-alert-err">Este pacote exige módulo(s) que não estão ativos nesta base: '
          + previa.modulos_faltantes.map(function (f) {
              return esc(f.nome) + ' (' + esc(f.slug) + ')'
                + (f.versao_minima ? ' versão mínima ' + esc(f.versao_minima) : '')
                + ' — ' + esc(f.motivo);
            }).join('; ')
          + '. Nada será importado.</div>';
      }
      var dp = previa.de_para_consolidado || previa.de_para || {};
      var temDePara = !previa.de_para_oculto
        && ((dp.clientes || []).length || (dp.produtos || []).length
          || (dp.servicos || []).length || (dp.equipamentos || []).length);
      if (previa.de_para_oculto) {
        html += '<div class="pm-ie-alert pm-ie-alert-ok">Todos já existem idênticos: nada será duplicado.</div>';
      } else if (temDePara) {
        html += '<h4>De/para</h4>'

          + '<div class="pm-ie-depara">';
        (dp.clientes || []).forEach(function (cli) {
          html += '<div class="pm-ie-depara-item"><h4>Cliente: ' + esc((cli.origem || {}).nome || '—')
            + (cli.ocorrencias > 1 ? ' <span class="pm-ie-badge">' + cli.ocorrencias + ' objetos</span>' : '') + '</h4>'
            + '<div class="pm-ie-muted">'
            + ((cli.origem || {}).documento ? 'Documento ' + esc(cli.origem.documento) + ' · ' : '')
            + ((cli.origem || {}).email ? esc(cli.origem.email) : '') + '</div>'
            + opcoesDePara('clientes', cli.indice, cli, 'Incluir como novo cliente', function (c) {
                return '#' + c.id + ' ' + c.nome + (c.documento ? ' (' + c.documento + ')' : '') + (c.email ? ' · ' + c.email : '');
              }) + '</div>';
        });
        (dp.produtos || []).forEach(function (item) {
          html += '<div class="pm-ie-depara-item"><h4>Produto: ' + esc(item.descricao)
            + (item.ocorrencias > 1 ? ' <span class="pm-ie-badge">' + item.ocorrencias + ' objetos</span>' : '') + '</h4>'
            + '<div class="pm-ie-muted">' + (item.codigo_barras ? 'EAN ' + esc(item.codigo_barras) + ' · ' : '')
            + 'qtd ' + esc(item.quantidade) + ' · ' + esc(brl(item.preco_centavos)) + '</div>'
            + opcoesDePara('produtos', item.indice, item, 'Incluir como novo produto', function (c) {
                return '#' + c.id + ' ' + c.descricao + (c.codigo_barras ? ' (EAN ' + c.codigo_barras + ')' : '')
                  + ' · ' + brl(c.preco_venda_centavos) + ' · estoque ' + c.estoque;
              }) + '</div>';
        });
        (dp.servicos || []).forEach(function (item) {
          html += '<div class="pm-ie-depara-item"><h4>Serviço: ' + esc(item.nome) + '</h4>'
            + '<div class="pm-ie-muted">qtd ' + esc(item.quantidade) + ' · ' + esc(brl(item.preco_centavos)) + '</div>'
            + opcoesDePara('servicos', item.indice, item, 'Incluir como novo serviço', function (c) {
                return '#' + c.id + ' ' + c.nome + ' · ' + brl(c.preco_centavos);
              }) + '</div>';
        });
        (dp.equipamentos || []).forEach(function (item) {
          html += '<div class="pm-ie-depara-item"><h4>Equipamento: ' + esc(item.rotulo) + '</h4>'
            + '<div class="pm-ie-muted">'
            + (item.imei ? 'IMEI ' + esc(item.imei) + ' · ' : '')
            + (item.num_serie ? 'nº de série ' + esc(item.num_serie) : '') + '</div>'
            + opcoesDePara('equipamentos', item.indice, item, 'Incluir como novo equipamento', function (c) {
                return '#' + c.id + ' ' + c.rotulo + (c.cliente_nome ? ' · cliente ' + c.cliente_nome : '');
              }) + '</div>';
        });
        html += '</div>';
      }
      var bloqueado = (previa.modulos_faltantes || []).length > 0 || !!previa.todos_ja_importados;
      html += '<div class="pm-ie-actions pm-ie-margem-topo-lg">'
        + '<button type="button" class="pm-ie-btn pm-ie-btn-verde" id="pm-ie-btn-importar"'
        + (bloqueado ? ' disabled' : '') + '>Confirmar e importar</button>'
        + '</div>';
      html += '</section>';
      box.innerHTML = html;
      var btn = $('pm-ie-btn-importar');
      if (btn) btn.addEventListener('click', function () { importar(btn); });
      box.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    function decisoesPorChave() {
      // Mesmas decisões, indexadas pela chave estável (pedaços).
      var dp = (previaAtual && (previaAtual.de_para_consolidado || previaAtual.de_para)) || {};
      var porIndice = decisoesDaTela();
      var saida = { clientes: {}, produtos: {}, servicos: {}, equipamentos: {} };
      ['clientes', 'produtos', 'servicos', 'equipamentos'].forEach(function (grupo) {
        (dp[grupo] || []).forEach(function (entrada) {
          if (entrada.chave && porIndice[grupo][entrada.indice]) {
            saida[grupo][entrada.chave] = porIndice[grupo][entrada.indice];
          }
        });
      });
      return saida;
    }
    function decisoesDaTela() {
      var decisoes = { clientes: {}, produtos: {}, servicos: {}, equipamentos: {} };
      root.querySelectorAll('input[type="radio"][name^="depara-"]:checked').forEach(function (radio) {
        var partes = radio.name.split('-'); // depara-grupo-indice
        var grupo = partes[1];
        var indice = partes[2];
        decisoes[grupo][indice] = radio.value === 'incluir'
          ? { acao: 'incluir' }
          : { acao: 'vincular', id: Number(radio.value.split(':')[1]) };
      });
      return decisoes;
    }
    function previa(botao) {
      var arquivo = arquivoEscolhido();
      if (!arquivo) { feedback('Escolha o arquivo .edg primeiro.', 'warn'); return; }
      ocupado(botao, true, 'Validando pacote…');
      postArquivo(root.dataset.urlPrevia, arquivo,
        { senha: $('pm-ie-senha-importar') ? $('pm-ie-senha-importar').value : '' })
        .then(function (data) {
          feedback('Prévia pronta. Nada foi gravado.', 'ok');
          renderPrevia(data.previa || {});
        })
        .catch(function (e) {
          feedback(e.message, 'err');
          if (e.data && e.data.previa) renderPrevia(e.data.previa);
        })
        .finally(function () { ocupado(botao, false); });
    }
    var importacaoCancelada = false;
    function importar(botao) {
      var arquivo = arquivoEscolhido();
      if (!arquivo) { feedback('Escolha o arquivo .edg da prévia.', 'warn'); return; }
      var registros = ((previaAtual && previaAtual.registros) || [])
        .filter(function (r) { return !r.identico; });
      var chaves = registros.map(function (r) { return r.chave; }).filter(Boolean);
      if (!chaves.length) chaves = [null]; // unitário sem prévia detalhada
      var decisoes = decisoesDaTela();
      var porChave = decisoesPorChave();
      var senha = $('pm-ie-senha-importar') ? $('pm-ie-senha-importar').value : '';
      importacaoCancelada = false;
      ocupado(botao, true, 'Importando…');
      var boxProgresso = $('pm-ie-importar-progresso');
      var textoProgresso = $('pm-ie-progresso-texto');
      var barra = $('pm-ie-progresso-barra');
      if (boxProgresso) boxProgresso.hidden = false;
      var resultados = [];
      var sucessos = 0, erros = 0, feitos = 0;
      function passo(indice) {
        if (importacaoCancelada || indice >= chaves.length) {
          if (boxProgresso) boxProgresso.hidden = true;
          ocupado(botao, false);
          var resto = chaves.length - feitos;
          feedback((importacaoCancelada
              ? 'Importação cancelada: ' + feitos + ' de ' + chaves.length
                + ' registro(s) processado(s). Reimportar o mesmo pacote retoma só os '
                + resto + ' que faltam (sem duplicar).'
              : 'Importação concluída: ' + sucessos + ' com número novo'
                + (erros ? ', ' + erros + ' com erro (reimportar retoma só os que faltam)' : '')
                + '. Histórico completo nas observações/anotações.')
            + (resultados.length ? '\n' + resultados.join('\n') : ''),
            (importacaoCancelada || erros) ? 'warn' : 'ok');
          if (!importacaoCancelada && !erros) {
            $('pm-ie-previa').innerHTML = '';
            previaAtual = null;
          }
          carregarHistorico();
          return;
        }
        if (textoProgresso) {
          textoProgresso.textContent = 'Importando ' + (indice + 1) + ' de '
            + chaves.length + '…';
        }
        if (barra) barra.value = Math.round(indice / chaves.length * 100);
        var payload = { decisoes: decisoes, decisoes_por_chave: porChave, senha: senha };
        if (chaves[indice]) payload.apenas_chaves = [chaves[indice]];
        postArquivo(root.dataset.urlImportar, arquivo, payload)
          .then(function (data) {
            sucessos += data.sucessos || 0;
            erros += data.erros || 0;
            (data.resultados || []).forEach(function (r) {
              resultados.push(rotuloTipo(r.tipo) + ' original nº ' + r.id_origem + ': '
                + r.mensagem
                + ((r.avisos || []).length ? ' Avisos: ' + r.avisos.join(' ') : ''));
            });
          })
          .catch(function (e) {
            if (e.code === 'PACOTE_JA_IMPORTADO') {
              resultados.push(e.message);
            } else {
              erros++;
              resultados.push('Erro: ' + e.message);
            }
          })
          .finally(function () {
            feitos++;
            if (barra) barra.value = Math.round(feitos / chaves.length * 100);
            passo(indice + 1);
          });
      }
      passo(0);
    }
    if ($('pm-ie-btn-cancelar-importacao')) {
      $('pm-ie-btn-cancelar-importacao').addEventListener('click', function () {
        importacaoCancelada = true;
        feedback('Cancelando: o registro atual termina e os próximos não entram.', 'warn');
      });
    }
    $('pm-ie-btn-previa').addEventListener('click', function () { previa(this); });
    $('pm-ie-arquivo').addEventListener('change', function () {
      $('pm-ie-previa').innerHTML = '';
      previaAtual = null;
      var arquivo = arquivoEscolhido();
      $('pm-ie-arquivo-info').textContent = arquivo
        ? arquivo.name + ' (' + Math.round(arquivo.size / 1024) + ' KB)'
          + (config.tamanho_maximo_mb ? ' · limite configurado: ' + config.tamanho_maximo_mb + ' MB' : '')
        : '';
    });
    renderHistoricoCompartilhado();
  }

  /* Relatórios: renderizador comum do Core (pm_relatorios_comum). */
});

/* Lista enxuta (transversal): ultimos 10 registros resumidos; o resto
 * so aparece no "Mostrar mais" (+10 por toque). Detalhe continua ao
 * abrir o registro. Agrupa por pai (tbody/secao), respeita item
 * oculto por filtro/busca e reaplica quando a lista e redesenhada.
 * Sem style=/JS inline; impressao mostra tudo (CSS @media print). */
(function () {
  var LISTAS = [["#pm-ie-historico", ".pm-ie-item"], ["#pm-ie-resultados", ".pm-ie-item"]];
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
