'use strict';
/* App do Entregador v1.0.1 — só apresentação; login/token e dados
 * pelo Painel via controller público Entregador_app. Token fica no
 * aparelho (localStorage) e é revogável pelo admin. Sem style= nem
 * JS inline (CSP). Celular primeiro. */
(function () {
  if (window.__pmEntregadorAppCarregado) return; window.__pmEntregadorAppCarregado = true;
  var app = document.getElementById('pm-entregador-app');
  if (!app) return;
  var csrfName = app.dataset.csrfName || '';
  var csrfHash = app.dataset.csrfHash || '';
  var fila = Promise.resolve();
  var token = '';
  try { token = localStorage.getItem('pm_entregador_token') || ''; } catch (e) { token = ''; }
  var perfil = null;

  function esc(v) {
    return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function moeda(v) {
    return 'R$ ' + Number(v || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }
  function num(v) { var n = parseFloat(String(v == null ? '' : v).replace(',', '.')); return isNaN(n) ? 0 : n; }
  function dataBr(v) {
    if (!v) return '—';
    var p = String(v).slice(0, 10).split('-');
    var hora = String(v).length > 10 ? ' ' + String(v).slice(11, 16) : '';
    return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] + hora : String(v);
  }
  function val(id) { var el = document.getElementById(id); return el ? el.value : ''; }
  function feedback(msg, tipo) {
    // Erro não deixa "Carregando…" para sempre (1.0.1).
    if (msg && tipo === 'err') {
      document.querySelectorAll('*').forEach(function (el) {
        if (!el.children.length && /^Carregando/.test(el.textContent.trim())) el.textContent = msg;
      });
    }
    var el = document.getElementById('pm-app-feedback');
    if (!el) return;
    el.hidden = !msg;
    el.className = 'pm-app-alerta pm-app-alerta-' + (tipo || 'ok');
    el.textContent = msg || '';
  }
  function parseSeguro(t) { try { return JSON.parse(t); } catch (e) { return null; } }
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
        if (json && json.csrf_hash) csrfHash = json.csrf_hash;
        if (!json) {
          if (r.status === 403 && metodo === 'POST' && !repetiu) {
            return fetch(app.dataset.urlEstado, { credentials: 'same-origin' })
              .then(function (r2) { return r2.text(); })
              .then(function (t2) {
                var j2 = parseSeguro(t2);
                if (j2 && j2.csrf_hash) csrfHash = j2.csrf_hash;
                return requisicao(url, metodo, payload, true);
              });
          }
          if (r.status === 404) {
            throw new Error('App não encontrado neste endereço (404). Feche e abra de novo pelo link /entregador/ da loja; se repetir, avise o administrador para reimplantar o módulo Entregas.');
          }
          throw new Error('Sem resposta do servidor (HTTP ' + r.status + '). Confira a internet e tente de novo.');
        }
        if (!json.ok) {
          var erro = new Error(json.error || 'Falha na operação. Tente de novo.');
          erro.status = r.status;
          erro.codigo = json.code || '';
          throw erro;
        }
        return json.data || {};
      });
    });
  }
  function post(url, payload) {
    var resultado = fila.then(function () { return requisicao(url, 'POST', payload, false); });
    fila = resultado.then(function () {}, function () {});
    return resultado;
  }
  /* Fila offline: aceitar/iniciar/concluir sem internet ficam no
   * aparelho e sincronizam quando a conexão volta (idempotente no
   * servidor: concluir já entregue não duplica). */
  var CHAVE_OFFLINE = 'pm-entregador-offline';
  function filaOffline() {
    try { return JSON.parse(localStorage.getItem(CHAVE_OFFLINE) || '[]'); }
    catch (e) { return []; }
  }
  function guardarOffline(url, payload) {
    var itens = filaOffline();
    itens.push({ url: url, payload: payload, em: Date.now() });
    try { localStorage.setItem(CHAVE_OFFLINE, JSON.stringify(itens)); } catch (e) {}
    return itens.length;
  }
  function sincronizarOffline() {
    var itens = filaOffline();
    if (!itens.length || !navigator.onLine) return Promise.resolve(0);
    var restantes = [];
    var cadeia = Promise.resolve();
    itens.forEach(function (item) {
      cadeia = cadeia.then(function () {
        return post(item.url, item.payload).catch(function (e) {
          if (/Sessão expirada/.test(e.message)) restantes.push(item);
          /* erro de regra (ex.: já concluída) descarta p/ não travar */
        });
      });
    });
    return cadeia.then(function () {
      try { localStorage.setItem(CHAVE_OFFLINE, JSON.stringify(restantes)); } catch (e) {}
      if (itens.length > restantes.length) {
        feedback((itens.length - restantes.length) + ' ação(ões) offline sincronizada(s).', 'ok');
        carregarFila();
      }
      return itens.length - restantes.length;
    });
  }
  window.addEventListener('online', sincronizarOffline);
  function postComOffline(url, payload, rotulo) {
    return post(url, payload).catch(function (e) {
      if (!navigator.onLine || /Failed to fetch|NetworkError|Load failed/i.test(e.message)) {
        var n = guardarOffline(url, payload);
        feedback('Sem internet: ' + rotulo + ' guardado no aparelho (' + n
          + ' pendente(s)). Sincroniza sozinho quando voltar a conexão.', 'warn');
        return { offline: true };
      }
      throw e;
    });
  }
  function get(url) {
    var sep = url.indexOf('?') >= 0 ? '&' : '?';
    return requisicao(url + sep + 'token=' + encodeURIComponent(token), 'GET', null, false);
  }

  /* PWA: service worker (casca) + botão instalar quando o navegador oferece. */
  if ('serviceWorker' in navigator && app.dataset.urlSw) {
    navigator.serviceWorker.register(app.dataset.urlSw, { scope: app.dataset.urlEscopo })
      .catch(function () { /* sem SW o app continua funcionando */ });
  }
  var promptInstalar = null;
  window.addEventListener('beforeinstallprompt', function (ev) {
    ev.preventDefault();
    promptInstalar = ev;
    var btn = document.getElementById('pm-app-btn-instalar');
    if (btn) btn.hidden = false;
  });
  var btnInstalar = document.getElementById('pm-app-btn-instalar');
  if (btnInstalar) btnInstalar.addEventListener('click', function () {
    if (!promptInstalar) return;
    promptInstalar.prompt();
    promptInstalar = null;
    btnInstalar.hidden = true;
  });

  function mostrarLogado() {
    document.getElementById('pm-app-login').hidden = !!token;
    document.getElementById('pm-app-main').hidden = !token;
    document.getElementById('pm-app-sair').hidden = !token;
    document.getElementById('pm-app-quem').textContent = perfil ? perfil.nome : '';
  }
  function sair(mensagem) {
    pararRastreio();
    token = ''; perfil = null;
    try { localStorage.removeItem('pm_entregador_token'); } catch (e) {}
    mostrarLogado();
    if (mensagem) feedback(mensagem, 'warn');
  }
  document.getElementById('pm-app-btn-entrar').addEventListener('click', function () {
    var login = val('pm-app-login-usuario').trim();
    var senha = val('pm-app-login-senha');
    if (!login || !senha) { feedback('Informe login e senha.', 'warn'); return; }
    post(app.dataset.urlLogin, { login: login, senha: senha }).then(function (data) {
      token = data.token || '';
      perfil = data.perfil || null;
      try { localStorage.setItem('pm_entregador_token', token); } catch (e) {}
      feedback('', 'ok');
      mostrarLogado();
      carregarFila();
    }).catch(function (e) { feedback(e.message, 'err'); });
  });
  document.getElementById('pm-app-sair').addEventListener('click', function () {
    post(app.dataset.urlLogout, { token: token }).catch(function () {}).then(function () {
      sair('Você saiu do aplicativo.');
    });
  });

  /* Abas */
  var abaCarregada = {};
  app.querySelectorAll('.pm-app-aba').forEach(function (t) {
    t.addEventListener('click', function () {
      app.querySelectorAll('.pm-app-aba').forEach(function (x) {
        x.classList.toggle('active', x === t);
      });
      app.querySelectorAll('[data-secao]').forEach(function (s) {
        s.hidden = s.dataset.secao !== t.dataset.aba;
      });
      if (!abaCarregada[t.dataset.aba]) {
        abaCarregada[t.dataset.aba] = true;
        if (t.dataset.aba === 'valores') carregarValores();
        if (t.dataset.aba === 'historico') carregarHistorico();
        if (t.dataset.aba === 'perfil') carregarPerfil();
      }
    });
  });

  var STATUS = { atribuida: 'Atribuída', a_caminho: 'A caminho', nao_entregue: 'Não entregue',
    entregue: 'Entregue', cancelada: 'Cancelada', aguardando: 'Aguardando' };
  function cardHtml(e) {
    var nav = e.navegacao || {};
    var html = '<article class="pm-app-card pm-app-entrega">'
      + '<h3>' + esc(e.codigo || ('#' + e.id)) + ' · ' + esc(e.cliente_nome || 'Cliente') + '</h3>'
      + '<p><span class="pm-app-badge">' + esc(STATUS[e.status] || e.status) + '</span>'
      + (e.prioridade === 'urgente' || e.prioridade === 'alta'
        ? ' <span class="pm-app-badge pm-app-badge-warn">' + esc(e.prioridade) + '</span>' : '')
      + (e.viagem_codigo ? ' <span class="pm-app-badge">Viagem ' + esc(e.viagem_codigo) + '</span>' : '')
      + '</p>'
      + (e.endereco_completo ? '<p>' + esc(e.endereco_completo) + '</p>' : '')
      + (e.itens_resumo ? '<p class="pm-app-muted">' + esc(e.itens_resumo) + '</p>' : '')
      + (num(e.valor_a_receber) > 0 ? '<p><strong>Receber ' + moeda(e.valor_a_receber) + '</strong></p>' : '<p class="pm-app-muted">Sem cobrança</p>')
      + (e.prazo ? '<p class="pm-app-muted">Prazo ' + esc(dataBr(e.prazo)) + '</p>' : '')
      + (e.observacoes ? '<p class="pm-app-muted">' + esc(e.observacoes) + '</p>' : '')
      + '<div class="pm-app-acoes">';
    if (nav.google) html += '<a class="pm-app-btn" target="_blank" rel="noopener" href="' + esc(nav.google) + '">Maps</a>';
    if (nav.waze) html += '<a class="pm-app-btn" target="_blank" rel="noopener" href="' + esc(nav.waze) + '">Waze</a>';
    if (nav.apple) html += '<a class="pm-app-btn" target="_blank" rel="noopener" href="' + esc(nav.apple) + '">Apple</a>';
    if (e.cliente_telefone) {
      html += '<a class="pm-app-btn" href="tel:' + esc(String(e.cliente_telefone).replace(/\D/g, '')) + '">Ligar</a>';
    }
    html += '</div><div class="pm-app-acoes">';
    if ((e.status === 'atribuida' || e.status === 'nao_entregue') && !e.aceita_em) {
      html += '<button type="button" class="pm-app-btn" data-acao="aceitar" data-id="' + esc(e.id) + '">Aceitar</button>';
    }
    if (e.status === 'atribuida' || e.status === 'nao_entregue') {
      html += '<button type="button" class="pm-app-btn pm-app-btn-primary" data-acao="iniciar" data-id="' + esc(e.id) + '">Iniciar entrega</button>';
    }
    if (e.status === 'a_caminho' || e.status === 'atribuida') {
      html += '<button type="button" class="pm-app-btn pm-app-btn-primary" data-acao="concluir" data-id="' + esc(e.id)
        + '" data-valor="' + esc(e.valor_a_receber || 0) + '">Concluir</button>';
    }
    return html + '</div></article>';
  }
  function carregarFila() {
    if (!token) return;
    sincronizarOffline();
    get(app.dataset.urlFila).then(function (data) {
      perfil = data.perfil || perfil;
      if (Number(data.novas_atribuicoes || 0) > 0) {
        feedback('Nova atribuição: ' + data.novas_atribuicoes
          + ' entrega(s) aguardando seu aceite.', 'warn');
        if (navigator.vibrate) navigator.vibrate([80, 40, 80]);
      }
      mostrarLogado();
      var filaItens = data.fila || [];
      avaliarRastreio(data, filaItens);
      var rota = data.rota_completa || {};
      var links = '';
      if (rota.preferido) {
        links = '<a class="pm-app-btn" target="_blank" rel="noopener" href="' + esc(rota.preferido)
          + '">Rota completa (' + esc(rota.paradas || 0) + ' paradas)</a>';
      }
      document.getElementById('pm-app-rota-links').innerHTML = links;
      var el = document.getElementById('pm-app-fila');
      el.innerHTML = filaItens.length ? filaItens.map(cardHtml).join('')
        : '<div class="pm-app-vazia">Nenhuma entrega na sua fila agora.</div>';
      el.querySelectorAll('[data-acao]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var id = Number(btn.dataset.id);
          if (btn.dataset.acao === 'aceitar') {
            postComOffline(app.dataset.urlAceitar, { token: token, id: id }, 'aceite').then(function () {
              feedback('Entrega aceita.', 'ok'); carregarFila();
            }).catch(function (e) { feedback(e.message, 'err'); });
          } else if (btn.dataset.acao === 'iniciar') {
            postComOffline(app.dataset.urlIniciar, { token: token, id: id }, 'início').then(function () {
              rastreioBloqueado409 = false;
              feedback('Entrega iniciada. Boa rota!', 'ok'); carregarFila();
            }).catch(function (e) { feedback(e.message, 'err'); });
          } else if (btn.dataset.acao === 'concluir') {
            modalConcluir(id, num(btn.dataset.valor));
          }
        });
      });
    }).catch(function (e) {
      if (/Sessão expirada/.test(e.message)) sair('Sessão expirada. Entre de novo.');
      else feedback(e.message, 'err');
    });
  }
  document.getElementById('pm-app-btn-atualizar').addEventListener('click', carregarFila);

  function fecharModal() { document.getElementById('pm-app-modal-raiz').innerHTML = ''; }
  function modalConcluir(id, valor) {
    var raiz = document.getElementById('pm-app-modal-raiz');
    raiz.innerHTML = '<div class="pm-app-modal-overlay"><div class="pm-app-modal" role="dialog" aria-label="Concluir entrega">'
      + '<h3>Concluir entrega</h3>'
      + '<div><label for="pm-app-c-codigo">Código do cliente</label>'
      + '<input id="pm-app-c-codigo" type="text" inputmode="numeric" autocomplete="off" /></div>'
      + '<div><label for="pm-app-c-recebido">Quem recebeu</label>'
      + '<input id="pm-app-c-recebido" type="text" autocomplete="off" /></div>'
      + '<div><label for="pm-app-c-foto">Fotos do comprovante</label>'
      + '<input id="pm-app-c-foto" type="file" accept="image/*" capture="environment" multiple /></div>'
      + '<div><label>Assinatura de quem recebeu (desenhe)</label>'
      + '<canvas id="pm-app-c-assinatura" width="520" height="160" class="pm-app-assinatura"></canvas>'
      + '<button type="button" class="pm-app-btn" id="pm-app-c-assinatura-limpar">Limpar assinatura</button></div>'
      + '<div><label for="pm-app-c-forma">Recebimento</label><select id="pm-app-c-forma">'
      + '<option value="dinheiro">Dinheiro</option><option value="pix">Pix</option>'
      + '<option value="cartao">Cartão</option><option value="crediario">Crediário</option>'
      + '<option value="sem_cobranca">Sem cobrança</option></select></div>'
      + '<div><label for="pm-app-c-valor">Valor recebido (R$)</label>'
      + '<input id="pm-app-c-valor" type="number" min="0" step="0.01" inputmode="decimal" value="' + esc(valor.toFixed(2)) + '" /></div>'
      + '<div class="pm-app-acoes">'
      + '<button type="button" class="pm-app-btn pm-app-btn-primary pm-app-btn-grande" data-acao="confirmar">Confirmar entrega</button>'
      + '<button type="button" class="pm-app-btn" data-acao="fechar">Cancelar</button></div>'
      + '</div></div>';
    (function ligarAssinaturaApp() {
      var canvas = document.getElementById('pm-app-c-assinatura');
      if (!canvas) return;
      var ctx2d = canvas.getContext('2d');
      ctx2d.lineWidth = 2.5; ctx2d.lineCap = 'round'; ctx2d.strokeStyle = '#111';
      var desenhando = false, ultimo = null;
      function posicao(ev) {
        var r = canvas.getBoundingClientRect();
        return { x: (ev.clientX - r.left) * canvas.width / r.width,
                 y: (ev.clientY - r.top) * canvas.height / r.height };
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
      document.getElementById('pm-app-c-assinatura-limpar')
        .addEventListener('click', function () {
          ctx2d.clearRect(0, 0, canvas.width, canvas.height);
          delete canvas.dataset.desenhou;
        });
    })();
    raiz.querySelector('[data-acao="fechar"]').addEventListener('click', fecharModal);
    raiz.querySelector('[data-acao="confirmar"]').addEventListener('click', function () {
      var payload = { token: token, id: id,
        codigo: val('pm-app-c-codigo').trim(),
        recebido_por: val('pm-app-c-recebido').trim(),
        forma_recebimento: val('pm-app-c-forma'),
        valor_recebido: num(val('pm-app-c-valor')) };
      var canvasAss = document.getElementById('pm-app-c-assinatura');
      if (canvasAss && canvasAss.dataset.desenhou) {
        payload.assinatura_desenho = canvasAss.toDataURL('image/png');
      }
      var arquivo = document.getElementById('pm-app-c-foto').files[0];
      var arquivosExtras = Array.prototype.slice.call(
        document.getElementById('pm-app-c-foto').files, 1, 6);
      var enviar = function () {
        postComOffline(app.dataset.urlConcluir, payload, 'conclusão').then(function (data) {
          if (data && data.offline) { fecharModal(); return; }
          feedback('Entrega concluída.'
            + ((data.avisos || []).length ? ' ' + data.avisos.join(' ') : ''),
            (data.avisos || []).length ? 'warn' : 'ok');
          fecharModal();
          abaCarregada = {};
          carregarFila();
        }).catch(function (e) { feedback(e.message, 'err'); });
      };
      if (!arquivo) { enviar(); return; }
      /* Reduz a foto no aparelho (máx. 1280px, JPEG) antes de enviar. */
      var img = new Image();
      var url = URL.createObjectURL(arquivo);
      img.onload = function () {
        var escala = Math.min(1, 1280 / Math.max(img.width, img.height));
        var canvas = document.createElement('canvas');
        canvas.width = Math.round(img.width * escala);
        canvas.height = Math.round(img.height * escala);
        canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);
        payload.foto_base64 = canvas.toDataURL('image/jpeg', 0.82).split(',')[1] || '';
        URL.revokeObjectURL(url);
        Promise.all(arquivosExtras.map(function (arq) {
          return new Promise(function (resolve) {
            var img2 = new Image();
            var url2 = URL.createObjectURL(arq);
            img2.onload = function () {
              var esc2 = Math.min(1, 1280 / Math.max(img2.width, img2.height));
              var cv2 = document.createElement('canvas');
              cv2.width = Math.round(img2.width * esc2);
              cv2.height = Math.round(img2.height * esc2);
              cv2.getContext('2d').drawImage(img2, 0, 0, cv2.width, cv2.height);
              URL.revokeObjectURL(url2);
              resolve({ foto_base64: cv2.toDataURL('image/jpeg', 0.82).split(',')[1] || '' });
            };
            img2.onerror = function () { URL.revokeObjectURL(url2); resolve(null); };
            img2.src = url2;
          });
        })).then(function (extras) {
          payload.fotos = extras.filter(Boolean);
          enviar();
        });
      };
      img.onerror = function () { URL.revokeObjectURL(url); enviar(); };
      img.src = url;
    });
  }

  function carregarValores() {
    get(app.dataset.urlValores).then(function (data) {
      var hoje = data.hoje || {};
      var html = '<div class="pm-app-card"><h3>Valores</h3>'
        + '<p>A receber: <strong>' + moeda(data.a_receber) + '</strong> ('
        + esc(data.a_receber_qtd || 0) + ' entrega(s))</p>'
        + '<p>Já pago: <strong>' + moeda(data.pagos_total) + '</strong></p>'
        + '<p class="pm-app-muted">Hoje: ' + esc(hoje.entregues || 0)
        + ' entregue(s) · recebido ' + moeda(hoje.recebido) + '</p></div>';
      (data.pagamentos || []).forEach(function (p) {
        html += '<div class="pm-app-card"><h4>' + esc(p.codigo) + ' · ' + moeda(p.total) + '</h4>'
          + '<p class="pm-app-muted">' + esc(dataBr(p.inicio)) + ' a ' + esc(dataBr(p.fim))
          + ' · ' + esc(p.entregas_qtd) + ' entrega(s) · ' + esc(p.forma_pagamento)
          + ' · ' + esc(p.financeiro_status) + '</p></div>';
      });
      document.getElementById('pm-app-valores').innerHTML = html;
    }).catch(function (e) { feedback(e.message, 'err'); });
  }
  function carregarHistorico() {
    get(app.dataset.urlHistorico).then(function (data) {
      var itens = data.historico || [];
      document.getElementById('pm-app-historico').innerHTML = itens.length
        ? itens.map(function (e) {
            return '<div class="pm-app-card"><h4>' + esc(e.codigo) + ' · ' + esc(e.cliente_nome) + '</h4>'
              + '<p class="pm-app-muted">' + esc(STATUS[e.status] || e.status) + ' · '
              + esc(dataBr(e.entregue_em || e.updated_at))
              + (num(e.valor_recebido) > 0 ? ' · recebido ' + moeda(e.valor_recebido) : '')
              + '</p></div>';
          }).join('')
        : '<div class="pm-app-vazia">Nenhuma entrega concluída ainda.</div>';
    }).catch(function (e) { feedback(e.message, 'err'); });
  }
  function carregarPerfil() {
    get(app.dataset.urlPerfil).then(function (data) {
      perfil = data.perfil || perfil;
      mostrarLogado();
      var p = perfil || {};
      document.getElementById('pm-app-perfil').innerHTML =
        '<div class="pm-app-card"><h3>' + esc(p.nome || 'Perfil') + '</h3>'
        + '<p class="pm-app-muted">Login: ' + esc(p.login || '—') + '</p>'
        + '<div><label for="pm-app-p-telefone">Telefone</label>'
        + '<input id="pm-app-p-telefone" type="tel" value="' + esc(p.telefone || '') + '" /></div>'
        + '<div><label for="pm-app-p-veiculo">Veículo</label>'
        + '<input id="pm-app-p-veiculo" type="text" value="' + esc(p.veiculo || '') + '" /></div>'
        + '<div><label for="pm-app-p-placa">Placa</label>'
        + '<input id="pm-app-p-placa" type="text" value="' + esc(p.placa || '') + '" /></div>'
        + '<div><label for="pm-app-p-nav">Navegação preferida</label>'
        + '<select id="pm-app-p-nav"><option value="google">Google Maps</option>'
        + '<option value="waze">Waze</option><option value="apple">Apple Maps</option>'
        + '<option value="outro">Outro</option></select></div>'
        + '<div><label for="pm-app-p-chave">Chave de pagamento (Pix)</label>'
        + '<input id="pm-app-p-chave" type="text" value="' + esc(p.chave_pagamento || '') + '" /></div>'
        + '<div><label for="pm-app-p-senha-atual">Senha atual (p/ trocar)</label>'
        + '<input id="pm-app-p-senha-atual" type="password" autocomplete="current-password" /></div>'
        + '<div><label for="pm-app-p-senha-nova">Nova senha</label>'
        + '<input id="pm-app-p-senha-nova" type="password" autocomplete="new-password" /></div>'
        + '<button type="button" class="pm-app-btn pm-app-btn-primary pm-app-btn-grande" id="pm-app-p-salvar">Salvar perfil</button></div>';
      document.getElementById('pm-app-p-nav').value = p.app_navegacao || 'google';
      document.getElementById('pm-app-p-salvar').addEventListener('click', function () {
        post(app.dataset.urlPerfil, { token: token,
          telefone: val('pm-app-p-telefone'), whatsapp: val('pm-app-p-telefone'),
          veiculo: val('pm-app-p-veiculo'), placa: val('pm-app-p-placa'),
          app_navegacao: val('pm-app-p-nav'), chave_pagamento: val('pm-app-p-chave'),
          senha_atual: val('pm-app-p-senha-atual'), senha_nova: val('pm-app-p-senha-nova')
        }).then(function (d) {
          perfil = d.perfil || perfil;
          feedback('Perfil salvo.', 'ok');
          carregarPerfil();
        }).catch(function (e) { feedback(e.message, 'err'); });
      });
    }).catch(function (e) { feedback(e.message, 'err'); });
  }

  /* ---------- Rastreamento em tempo real (GPS) ----------
   * Só com entrega a_caminho: pede a localização (explicação curta
   * antes do pedido do navegador), acompanha com watchPosition e
   * envia no máximo a cada intervalo configurado (padrão 20s) ou ao
   * andar 25m (piso de 5s entre envios, p/ poupar bateria/dados).
   * Parado no cliente, um pulso reenvia a última posição no
   * intervalo p/ a loja não ver "sem sinal" à toa. Para ao concluir/
   * pausar/sem entrega ativa, ao sair e quando o Painel responde 409
   * (sem entrega ativa); retoma ao iniciar outra. Sem permissão o
   * app continua normal, só com o selo desligado. Posição nunca entra
   * na fila offline: velha, não serve. */
  var rastreioWatch = null;
  var rastreioPulso = null;
  var rastreioAtivo = false;        // há entrega a_caminho agora
  var rastreioLigado = false;       // loja não desligou (config)
  var rastreioIntervaloSeg = 20;
  var rastreioBloqueado409 = false;
  var rastreioNegado = false;
  var rastreioExplicou = false;
  var rastreioUltima = null;        // última posição conhecida
  var rastreioUltimoEnvio = null;   // {latitude, longitude, em}
  var rastreioEnviando = false;
  var rastreioBateriaPct = null;

  if (navigator.getBattery) {
    navigator.getBattery().then(function (bat) {
      var ler = function () { rastreioBateriaPct = Math.round(bat.level * 100); };
      ler();
      bat.addEventListener('levelchange', ler);
    }).catch(function () { /* sem bateria no payload */ });
  }

  function seloLocalizacao(estado) {
    var el = document.getElementById('pm-app-localizacao');
    if (!el) return;
    if (!estado) { el.hidden = true; el.textContent = ''; return; }
    el.hidden = false;
    el.className = 'pm-app-localizacao pm-app-localizacao-' + estado;
    el.textContent = estado === 'ativa' ? '● Localização ativa'
      : estado === 'buscando' ? '● Buscando localização…'
      : 'Localização desligada — toque p/ ativar';
  }
  function distanciaM(a, b) {
    var rad = Math.PI / 180;
    var dLat = (b.latitude - a.latitude) * rad;
    var dLng = (b.longitude - a.longitude) * rad;
    var s = Math.sin(dLat / 2) * Math.sin(dLat / 2)
      + Math.cos(a.latitude * rad) * Math.cos(b.latitude * rad)
      * Math.sin(dLng / 2) * Math.sin(dLng / 2);
    return 6371000 * 2 * Math.atan2(Math.sqrt(s), Math.sqrt(1 - s));
  }
  function enviarPosicao(pos) {
    if (!token || !rastreioAtivo || rastreioBloqueado409 || rastreioEnviando) return;
    if (!app.dataset.urlPosicao) return;
    rastreioEnviando = true;
    post(app.dataset.urlPosicao, {
      token: token,
      latitude: pos.latitude,
      longitude: pos.longitude,
      precisao_m: pos.precisao_m,
      velocidade_kmh: pos.velocidade_kmh,
      direcao: pos.direcao,
      bateria_pct: rastreioBateriaPct
    }).then(function () {
      rastreioUltimoEnvio = { latitude: pos.latitude, longitude: pos.longitude, em: Date.now() };
      seloLocalizacao('ativa');
    }).catch(function (e) {
      if (e.status === 409) {
        // Sem entrega ativa no Painel: para e só retoma ao iniciar.
        rastreioBloqueado409 = true;
        pararRastreio();
        seloLocalizacao('');
        return;
      }
      /* Sem internet/erro passageiro: tenta no próximo ciclo, sem
       * travar o app nem enfileirar posição velha. */
    }).then(function () { rastreioEnviando = false; });
  }
  function aoReceberPosicao(geo) {
    var c = geo.coords || {};
    var pos = {
      latitude: c.latitude,
      longitude: c.longitude,
      precisao_m: c.accuracy != null ? Math.round(c.accuracy) : null,
      velocidade_kmh: c.speed != null && c.speed >= 0
        ? Math.round(c.speed * 3.6 * 10) / 10 : null,
      direcao: c.heading != null && !isNaN(c.heading) ? Math.round(c.heading) : null
    };
    rastreioUltima = pos;
    rastreioNegado = false;
    seloLocalizacao('ativa');
    var u = rastreioUltimoEnvio;
    var agora = Date.now();
    if (!u || agora - u.em >= rastreioIntervaloSeg * 1000
        || (agora - u.em >= 5000 && distanciaM(u, pos) >= 25)) {
      enviarPosicao(pos);
    }
  }
  function aoFalharPosicao(erro) {
    if (erro && erro.code === 1) { // permissão negada
      rastreioNegado = true;
      pararRastreio();
      if (rastreioAtivo) {
        seloLocalizacao('desligada');
        feedback('Localização desligada: a loja não acompanha a rota. '
          + 'O app continua funcionando; toque no selo p/ ativar.', 'warn');
      }
      return;
    }
    /* Sinal fraco/indisponível agora: watchPosition segue tentando. */
    if (rastreioAtivo && !rastreioUltima) seloLocalizacao('buscando');
  }
  function iniciarRastreio() {
    if (!rastreioAtivo || !rastreioLigado || rastreioBloqueado409) return;
    if (!navigator.geolocation) {
      seloLocalizacao('desligada');
      feedback('Este aparelho não tem localização. O app continua funcionando.', 'warn');
      return;
    }
    if (rastreioWatch !== null) return;
    if (!rastreioExplicou) {
      rastreioExplicou = true;
      feedback('A loja acompanha sua posição só durante a entrega. '
        + 'Toque em Permitir p/ ativar a localização.', 'warn');
    }
    seloLocalizacao(rastreioUltima ? 'ativa' : 'buscando');
    rastreioWatch = navigator.geolocation.watchPosition(
      aoReceberPosicao, aoFalharPosicao,
      { enableHighAccuracy: true, maximumAge: 10000, timeout: 20000 });
    if (!rastreioPulso) {
      rastreioPulso = setInterval(function () {
        if (!rastreioAtivo || !rastreioUltima || rastreioWatch === null) return;
        var u = rastreioUltimoEnvio;
        if (!u || Date.now() - u.em >= rastreioIntervaloSeg * 1000) {
          enviarPosicao(rastreioUltima);
        }
      }, 5000);
    }
  }
  function pararRastreio() {
    if (rastreioWatch !== null && navigator.geolocation) {
      navigator.geolocation.clearWatch(rastreioWatch);
    }
    rastreioWatch = null;
    if (rastreioPulso) { clearInterval(rastreioPulso); rastreioPulso = null; }
    rastreioUltimoEnvio = null;
    if (!rastreioAtivo || !rastreioLigado) seloLocalizacao('');
  }
  /* Chamado a cada carga da fila: liga/desliga conforme a_caminho e
   * a config que vier na fila (config/rastreio, se o Painel mandar). */
  function avaliarRastreio(data, filaItens) {
    var cfg = (data && (data.config || data.rastreio)) || {};
    rastreioLigado = cfg.rastreio_tempo_real == null
      ? true : !!cfg.rastreio_tempo_real;
    var intervalo = Number(cfg.rastreio_intervalo_seg);
    if (intervalo >= 5 && intervalo <= 300) rastreioIntervaloSeg = intervalo;
    var temAtiva = (filaItens || []).some(function (e) {
      return e.status === 'a_caminho';
    });
    rastreioAtivo = temAtiva;
    if (!temAtiva) {
      rastreioBloqueado409 = false;
      rastreioUltima = null;
      pararRastreio();
      seloLocalizacao('');
      return;
    }
    if (!rastreioLigado) { pararRastreio(); seloLocalizacao(''); return; }
    if (rastreioBloqueado409) { seloLocalizacao(''); return; }
    if (rastreioNegado) { seloLocalizacao('desligada'); return; }
    iniciarRastreio();
  }
  var seloLocEl = document.getElementById('pm-app-localizacao');
  if (seloLocEl) seloLocEl.addEventListener('click', function () {
    if (!rastreioAtivo || !rastreioLigado) return;
    if (rastreioWatch !== null) {
      var u = rastreioUltimoEnvio;
      feedback(u ? 'Localização ativa. Último envio há '
        + Math.max(0, Math.round((Date.now() - u.em) / 1000)) + 's.'
        : 'Localização ativa, buscando sinal…', 'ok');
      return;
    }
    rastreioNegado = false;
    rastreioExplicou = false;
    iniciarRastreio();
    /* Se a permissão foi negada de vez, o navegador não pergunta de
     * novo: o erro volta na hora e o aviso orienta a liberar. */
    setTimeout(function () {
      if (rastreioAtivo && rastreioWatch === null && rastreioNegado) {
        feedback('Permissão bloqueada no navegador: libere a localização '
          + 'nas configurações do site/aplicativo e toque de novo.', 'warn');
      }
    }, 1200);
  });

  mostrarLogado();
  if (token) carregarFila();
})();
