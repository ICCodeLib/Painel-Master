// Equipamentos v1.0.1 — apresentação (responsivo PC + celular).
// Arquivo externo versionado (?v=103): a CSP da base é script-src 'self'
// (script inline, mesmo com nonce, é bloqueado). Dados iniciais vêm em
// JSON embutido (type="application/json", não executável).
// Valores monetários SEMPRE em centavos (inteiros) no contrato com o
// Painel; a tela converte de/para "R$ 1.234,56". O usuário vai da sessão
// da base (controller) — o navegador nunca envia usuario_id/admin.
document.addEventListener('DOMContentLoaded', function () {
  if (window.__pmEquipamentosCarregado) return; window.__pmEquipamentosCarregado = true;
  var root = document.getElementById('pm-equipamentos-app');
  if (!root) return;

  var csrfName = root.dataset.csrfName;
  var csrfHash = root.dataset.csrfHash;
  var dados = {};
  try { dados = JSON.parse(document.getElementById('pm-equipamentos-dados').textContent || '{}'); } catch (e) { dados = {}; }
  var config = dados.config || {};

  var STATUS = [
    ['em_estoque', 'Em estoque'], ['reservado', 'Reservado'],
    ['em_manutencao', 'Em manutenção'], ['aguardando_retirada', 'Aguardando retirada'],
    ['vendido', 'Vendido'], ['entregue', 'Entregue'], ['inativo', 'Inativo']
  ];
  var ROTULO_STATUS = {};
  STATUS.forEach(function (s) { ROTULO_STATUS[s[0]] = s[1]; });
  var TIPOS_PADRAO = ['celular', 'tablet', 'notebook', 'computador', 'console', 'smartwatch', 'outro'];
  var ESTADOS = [
    ['novo', 'Novo'], ['seminovo', 'Seminovo'], ['usado', 'Usado'],
    ['com_defeito', 'Com defeito'], ['sucata', 'Sucata / para peças']
  ];

  function $(id) { return document.getElementById(id); }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>\"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function brl(centavos) {
    var v = (Number(centavos) || 0) / 100;
    return 'R$ ' + v.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }
  // "1.234,56" / "1234.56" / "50" -> centavos (inteiro)
  function parseCentavos(texto) {
    if (texto == null) return 0;
    var s = String(texto).trim().replace(/[R$\s]/g, '');
    if (!s) return 0;
    if (s.indexOf(',') >= 0) s = s.replace(/\./g, '').replace(',', '.');
    var n = parseFloat(s);
    return isNaN(n) ? 0 : Math.round(n * 100);
  }
  function centavosParaCampo(centavos) {
    var v = (Number(centavos) || 0) / 100;
    return v ? v.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '';
  }
  function dataBr(valor) {
    if (!valor) return '—';
    var s = String(valor);
    var m = s.match(/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2}))?/);
    if (!m) return s;
    return m[3] + '/' + m[2] + '/' + m[1] + (m[4] ? ' ' + m[4] + ':' + m[5] : '');
  }
  function rotuloStatus(status) { return ROTULO_STATUS[status] || status || '—'; }
  function badgeStatus(status) {
    return '<span class="pm-eq-badge pm-eq-badge-' + esc(status || '') + '">' + esc(rotuloStatus(status)) + '</span>';
  }
  function tituloEquipamento(eq) {
    var partes = [eq.equipamento || 'Equipamento #' + (eq.id || '')];
    var sub = [eq.marca, eq.modelo].filter(Boolean).join(' ');
    if (sub && String(partes[0]).indexOf(sub) < 0) partes.push(sub);
    return partes.join(' — ');
  }
  function proprietarioTexto(eq) {
    if (eq.proprietario_tipo === 'cliente') return 'Cliente: ' + (eq.cliente_nome || ('#' + (eq.cliente_id || '?')));
    return 'Empresa (estoque próprio)';
  }
  function feedback(msg, tipo) {
    // Erro não deixa "Carregando…" para sempre (1.0.1).
    if (msg && tipo === 'err') {
      document.querySelectorAll('*').forEach(function (el) {
        if (!el.children.length && /^Carregando/.test(el.textContent.trim())) el.textContent = msg;
      });
    }
    var box = $('pm-eq-feedback');
    if (!box) return;
    box.className = 'pm-eq-alert pm-eq-alert-' + (tipo || 'ok');
    box.textContent = msg;
    box.hidden = !msg;
    if (msg) box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }

  // Tipos: config do Painel (strings ou objetos) ou padrão da tela.
  function tipos() {
    var bruto = config.tipos;
    var lista = [];
    if (Array.isArray(bruto)) {
      bruto.forEach(function (t) {
        var v = typeof t === 'string' ? t : (t && (t.valor || t.tipo || t.nome || t.rotulo));
        if (v) lista.push(String(v));
      });
    }
    return lista.length ? lista : TIPOS_PADRAO.slice();
  }
  function opcoes(valores, selecionado, rotulos) {
    return valores.map(function (v) {
      var valor = Array.isArray(v) ? v[0] : v;
      var rotulo = Array.isArray(v) ? v[1] : ((rotulos && rotulos[v]) || v);
      return '<option value="' + esc(valor) + '"' + (String(valor) === String(selecionado == null ? '' : selecionado) ? ' selected' : '') + '>' + esc(rotulo) + '</option>';
    }).join('');
  }

  // ---- Comunicação com o controller (que repassa ao Painel) ----
  function tratarResposta(resp) {
    return resp.text().then(function (texto) {
      var json = null;
      try { json = JSON.parse(texto); } catch (e) { /* não-JSON */ }
      if (!json) throw new Error('A base respondeu HTTP ' + resp.status + ' sem JSON (sessão expirada ou permissão?). Recarregue a tela.');
      if (json.csrf_hash) csrfHash = json.csrf_hash; // CSRF regenera a cada POST
      if (!json.ok) throw new Error(json.error || 'Operação recusada pelo Painel.');
      return json.data || {};
    });
  }
  function getJson(url) {
    return fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(tratarResposta);
  }
  function postJson(url, payload) {
    var fd = new FormData();
    fd.append(csrfName, csrfHash);
    fd.append('payload', JSON.stringify(payload || {}));
    return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(tratarResposta);
  }
  function comQuery(url, params) {
    var qs = Object.keys(params || {}).filter(function (k) { return params[k] !== '' && params[k] != null; })
      .map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(params[k]); }).join('&');
    return qs ? url + (url.indexOf('?') >= 0 ? '&' : '?') + qs : url;
  }
  // Listas de seletores/relatórios: aceita array direto ou sob uma chave.
  function listaDe(data, chaves) {
    if (Array.isArray(data)) return data;
    if (!data || typeof data !== 'object') return [];
    for (var i = 0; i < chaves.length; i++) {
      if (Array.isArray(data[chaves[i]])) return data[chaves[i]];
    }
    return [];
  }

  // ---- Modal genérico (formulários de ação) ----
  var modal = $('pm-eq-modal');
  function abrirModal(titulo, html) {
    if (!modal) return;
    $('pm-eq-modal-titulo').textContent = titulo;
    var erro = $('pm-eq-modal-erro');
    erro.hidden = true; erro.textContent = '';
    $('pm-eq-modal-corpo').innerHTML = html;
    modal.hidden = false;
    var primeiro = modal.querySelector('input, select, textarea');
    if (primeiro) primeiro.focus();
  }
  function fecharModal() { if (modal) modal.hidden = true; }
  function erroModal(msg) {
    var erro = $('pm-eq-modal-erro');
    if (!erro) { feedback(msg, 'err'); return; }
    erro.textContent = msg;
    erro.hidden = false;
    erro.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }
  if (modal) {
    modal.addEventListener('click', function (ev) {
      if (ev.target === modal || ev.target.closest('[data-pm-fechar]')) fecharModal();
    });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && !modal.hidden) fecharModal();
    });
  }

  // ---- Seletor com busca ajax (cliente/OS/venda) ----
  // Monta input+resultados dentro de `container`; chama onSelect(item|null).
  function seletorBusca(container, url, chaves, rotuloItem, onSelect, placeholder) {
    container.innerHTML =
      '<input type="search" autocomplete="off" placeholder="' + esc(placeholder || 'Buscar…') + '" />' +
      '<div class="pm-eq-resultados" hidden></div>' +
      '<p class="pm-eq-muted" data-selecionado-info>Nenhum selecionado.</p>';
    var input = container.querySelector('input');
    var resultados = container.querySelector('.pm-eq-resultados');
    var info = container.querySelector('[data-selecionado-info]');
    var timer = null;
    function buscar() {
      if (input.value.trim().length < 2) { resultados.hidden = true; return; }
      getJson(comQuery(url, { busca: input.value.trim() })).then(function (data) {
        var itens = listaDe(data, chaves).slice(0, 10);
        if (!itens.length) {
          resultados.innerHTML = '<div class="pm-eq-resultado">Nenhum resultado para a busca.</div>';
          resultados.hidden = false;
          return;
        }
        resultados.innerHTML = itens.map(function (item, i) {
          var r = rotuloItem(item);
          // Pagar Depois: ponto discreto (sem texto/legenda) no cliente.
          var ponto = '';
          if (item.crediario) {
            var cores = { verde: 'verde', amarelo: 'amarelo', vermelho: 'vermelho' };
            ponto = '<span aria-hidden="true" class="pm-eq-ponto" data-cor="' +
              (cores[item.crediario.termometro] || cores.verde) + '"></span>';
          }
          return '<button type="button" class="pm-eq-resultado" data-idx="' + i + '">' + ponto + esc(r.titulo) +
            (r.detalhe ? '<small>' + esc(r.detalhe) + '</small>' : '') + '</button>';
        }).join('');
        resultados.hidden = false;
        resultados.querySelectorAll('[data-idx]').forEach(function (btn) {
          btn.addEventListener('click', function () {
            var item = itens[Number(btn.dataset.idx)];
            resultados.hidden = true;
            input.value = rotuloItem(item).titulo;
            info.innerHTML = (item.crediario
              ? '<span aria-hidden="true" class="pm-eq-ponto" data-cor="' +
                ({ verde: 'verde', amarelo: 'amarelo', vermelho: 'vermelho' }[item.crediario.termometro] || 'verde') +
                '"></span>' : '') +
              esc('Selecionado: ' + rotuloItem(item).titulo);
            onSelect(item);
          });
        });
      }).catch(function (e) {
        resultados.innerHTML = '<div class="pm-eq-resultado">' + esc(e.message) + '</div>';
        resultados.hidden = false;
      });
    }
    input.addEventListener('input', function () {
      onSelect(null);
      info.textContent = 'Nenhum selecionado.';
      clearTimeout(timer);
      if (input.value.trim().length < 2) { resultados.hidden = true; return; }
      timer = setTimeout(buscar, 300);
    });
    return { buscar: buscar };
  }
  function rotuloCliente(c) {
    return {
      titulo: (c.nome || c.cliente_nome || ('Cliente #' + c.id)),
      detalhe: [c.documento || c.cpf_cnpj, c.telefone || c.celular, c.email].filter(Boolean).join(' · ')
    };
  }
  function rotuloOs(o) {
    return {
      titulo: 'OS #' + (o.id || o.os_id || '') + (o.cliente_nome || o.nome_cliente ? ' — ' + (o.cliente_nome || o.nome_cliente) : ''),
      detalhe: [o.status || o.status_nome, o.descricao || o.defeito, o.data_inicial ? dataBr(o.data_inicial) : ''].filter(Boolean).join(' · ')
    };
  }
  function rotuloVenda(v) {
    var total = v.total_centavos != null ? brl(v.total_centavos)
      : (v.valor_total != null ? brl(Math.round(Number(v.valor_total) * 100)) : '');
    return {
      titulo: 'Venda #' + (v.id || v.venda_id || '') + (v.cliente_nome || v.nome_cliente ? ' — ' + (v.cliente_nome || v.nome_cliente) : ''),
      detalhe: [total, v.status || v.status_nome, v.data_venda ? dataBr(v.data_venda) : ''].filter(Boolean).join(' · ')
    };
  }

  // ---- Formulário completo do equipamento (novo/editar) ----
  function formularioEquipamento(eq) {
    eq = eq || {};
    var garantiaPadrao = Number(config.garantia_meses) || 0;
    return '<form class="pm-eq-form" id="pm-eq-form-equipamento">' +
      '<fieldset><legend>Identificação</legend><div class="pm-eq-grid">' +
        '<label>Tipo<select name="tipo">' + opcoes(tipos(), eq.tipo || 'celular') + '</select></label>' +
        '<label>Nome do equipamento *<input name="equipamento" required value="' + esc(eq.equipamento || '') + '" placeholder="Ex.: iPhone 13 128GB" /></label>' +
        '<label>Marca<input name="marca" value="' + esc(eq.marca || '') + '" /></label>' +
        '<label>Modelo<input name="modelo" value="' + esc(eq.modelo || '') + '" /></label>' +
        '<label>Cor<input name="cor" value="' + esc(eq.cor || '') + '" /></label>' +
        '<label>Capacidade<input name="capacidade" value="' + esc(eq.capacidade || '') + '" placeholder="Ex.: 128GB / 8GB RAM" /></label>' +
        '<label>IMEI<input name="imei" inputmode="numeric" value="' + esc(eq.imei || '') + '" placeholder="15 dígitos"' +
          (config.exigir_imei_celular ? ' required' : '') + ' />' +
          '<button type="button" class="pm-eq-btn pm-eq-btn-sm" id="pm-eq-btn-imei-camera">Ler IMEI com a câmera</button>' +
          (config.exigir_imei_celular ? '<small class="pm-eq-muted">Obrigatório para celular.</small>' : '') + '</label>' +
        '<label>Nº de série<input name="num_serie" value="' + esc(eq.num_serie || '') + '" /></label>' +
      '</div></fieldset>' +
      '<fieldset><legend>Estado e proprietário</legend><div class="pm-eq-grid">' +
        '<label>Estado de conservação<select name="estado_conservacao"><option value="">—</option>' +
          opcoes(ESTADOS, eq.estado_conservacao || '') + '</select></label>' +
        '<label>Status<select name="status">' + opcoes(STATUS, eq.status || 'em_estoque') + '</select></label>' +
        '<label>Proprietário<select name="proprietario_tipo">' +
          opcoes([['empresa', 'Empresa (estoque próprio)'], ['cliente', 'Cliente']], eq.proprietario_tipo || 'empresa') + '</select></label>' +
        '<div id="pm-eq-cliente-wrap"' + (eq.proprietario_tipo === 'cliente' ? '' : ' hidden') + '>' +
          '<label>Cliente proprietário</label><div id="pm-eq-cliente-seletor"></div>' +
          (eq.cliente_id ? '<p class="pm-eq-muted">Atual: ' + esc(eq.cliente_nome || ('#' + eq.cliente_id)) + '</p>' : '') +
        '</div>' +
        '<label>Acessórios<input name="acessorios" value="' + esc(eq.acessorios || '') + '" placeholder="Ex.: caixa, carregador, capa" /></label>' +
      '</div></fieldset>' +
      '<fieldset><legend>Venda e garantia</legend><div class="pm-eq-grid">' +
        '<label>Custo (R$)<input name="custo" inputmode="decimal" placeholder="0,00" value="' +
          esc(centavosParaCampo(eq.custo_centavos)) + '" /></label>' +
        '<label>Preço de venda (R$)<input name="preco_venda" inputmode="decimal" placeholder="0,00" value="' +
          esc(centavosParaCampo(eq.preco_venda_centavos)) + '" /></label>' +
        '<label>Produto vinculado (ID, p/ vender)<input name="produto_id" inputmode="numeric" value="' +
          esc(eq.produto_id || '') + '" placeholder="ID do produto no cadastro" /></label>' +
        '<label>Garantia até<input name="garantia_ate" type="date" value="' + esc(String(eq.garantia_ate || '').slice(0, 10)) + '" />' +
          (garantiaPadrao ? '<small class="pm-eq-muted">Padrão: ' + garantiaPadrao + ' meses.</small>' : '') + '</label>' +
      '</div>' +
      '<label>Observações<textarea name="observacoes" rows="3">' + esc(eq.observacoes || '') + '</textarea></label></fieldset>' +
      '<div class="pm-eq-actions"><button type="button" class="pm-eq-btn" data-pm-fechar>Cancelar</button>' +
      '<button type="submit" class="pm-eq-btn pm-eq-btn-verde">Salvar equipamento</button></div></form>';
  }
  // Liga o formulário aberto no modal; onSalvar(dados) devolve Promise.
  function ligarFormularioEquipamento(eq, onSalvar) {
    var form = $('pm-eq-form-equipamento');
    if (!form) return;
    var clienteId = eq && eq.cliente_id ? Number(eq.cliente_id) : null;
    var wrap = $('pm-eq-cliente-wrap');
    var seletor = $('pm-eq-cliente-seletor');
    if (seletor) {
      seletorBusca(seletor, root.dataset.urlClientes, ['clientes', 'items'], rotuloCliente, function (item) {
        clienteId = item ? Number(item.id) : (eq && eq.cliente_id ? Number(eq.cliente_id) : null);
      }, 'Buscar cliente por nome, documento ou telefone…');
    }
    var btnImei = $('pm-eq-btn-imei-camera');
    if (btnImei) btnImei.addEventListener('click', function () {
      if (!window.isSecureContext || !navigator.mediaDevices || !window.BarcodeDetector) {
        erroModal('Leitura pela câmera indisponível aqui (precisa de HTTPS e navegador compatível): digite o IMEI.');
        return;
      }
      navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false })
        .then(function (stream) {
          var video = document.createElement('video');
          video.playsInline = true; video.muted = true; video.srcObject = stream;
          video.className = 'pm-eq-camera-video';
          btnImei.insertAdjacentElement('afterend', video);
          video.play();
          var detector = new BarcodeDetector();
          var tentativas = 0;
          var timer = setInterval(function () {
            tentativas++;
            detector.detect(video).then(function (codigos) {
              var bruto = codigos && codigos[0] ? String(codigos[0].rawValue || '') : '';
              var digitos = bruto.replace(/\D/g, '');
              if (digitos.length >= 14) {
                clearInterval(timer);
                stream.getTracks().forEach(function (t) { t.stop(); });
                video.remove();
                form.imei.value = digitos.slice(0, 17);
                if (navigator.vibrate) navigator.vibrate(60);
              } else if (tentativas > 60) {
                clearInterval(timer);
                stream.getTracks().forEach(function (t) { t.stop(); });
                video.remove();
                erroModal('Não li o IMEI em 20s: aproxime da etiqueta/caixa ou digite.');
              }
            }).catch(function () {});
          }, 330);
        }).catch(function () {
          erroModal('Câmera negada/indisponível: digite o IMEI.');
        });
    });
    form.proprietario_tipo.addEventListener('change', function () {
      if (wrap) wrap.hidden = form.proprietario_tipo.value !== 'cliente';
    });
    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var fd = new FormData(form);
      var proprietario = String(fd.get('proprietario_tipo') || 'empresa');
      if (proprietario === 'cliente' && !clienteId) {
        erroModal('Selecione o cliente proprietário.');
        return;
      }
      if (config.exigir_imei_celular && String(fd.get('tipo')) === 'celular' &&
          !String(fd.get('imei') || '').replace(/\D/g, '')) {
        erroModal('Informe o IMEI (obrigatório para celular).');
        return;
      }
      var payload = {
        equipamento: String(fd.get('equipamento') || '').trim(),
        tipo: String(fd.get('tipo') || ''),
        marca: String(fd.get('marca') || '').trim(),
        modelo: String(fd.get('modelo') || '').trim(),
        cor: String(fd.get('cor') || '').trim(),
        capacidade: String(fd.get('capacidade') || '').trim(),
        imei: String(fd.get('imei') || '').replace(/\D/g, ''),
        num_serie: String(fd.get('num_serie') || '').trim(),
        estado_conservacao: String(fd.get('estado_conservacao') || ''),
        status: String(fd.get('status') || 'em_estoque'),
        proprietario_tipo: proprietario,
        cliente_id: proprietario === 'cliente' ? clienteId : null,
        acessorios: String(fd.get('acessorios') || '').trim(),
        preco_venda_centavos: parseCentavos(fd.get('preco_venda')),
        custo_centavos: parseCentavos(fd.get('custo')),
        produto_id: parseInt(fd.get('produto_id'), 10) || null,
        garantia_ate: String(fd.get('garantia_ate') || '') || null,
        observacoes: String(fd.get('observacoes') || '').trim()
      };
      var btn = form.querySelector('[type=submit]');
      btn.disabled = true;
      onSalvar(payload).then(function () {
        fecharModal();
      }).catch(function (e) {
        btn.disabled = false;
        erroModal(e.message);
      });
    });
  }

  // ==================================================================
  // LISTA
  // ==================================================================
  if (root.dataset.pagina === 'lista') {
    var listaEl = $('pm-eq-lista');
    var infoEl = $('pm-eq-lista-info');

    function cardEquipamento(eq) {
      /* Lista enxuta: so proprietario + identificador; tipo/cor/
       * capacidade/estado/garantia ficam no detalhe ao abrir. */
      var meta = ['<strong>Proprietário:</strong> ' + esc(proprietarioTexto(eq))];
      if (eq.imei) meta.push('IMEI ' + esc(eq.imei));
      else if (eq.num_serie) meta.push('Série ' + esc(eq.num_serie));
      var preco = Number(eq.preco_venda_centavos) > 0
        ? '<div class="pm-eq-preco">' + esc(brl(eq.preco_venda_centavos))
          + (Number(eq.custo_centavos) > 0 ? ' <small>custo ' + esc(brl(eq.custo_centavos)) + '</small>' : '')
          + '</div>' : '';
      return '<article class="pm-eq-item">' +
        '<div>' + badgeStatus(eq.status) + ' <span class="pm-eq-badge">#' + esc(eq.id) + '</span></div>' +
        '<h4><a href="' + esc(root.dataset.urlDetalhe) + '/' + encodeURIComponent(eq.id) + '">' + esc(tituloEquipamento(eq)) + '</a></h4>' +
        '<div class="pm-eq-meta">' + meta.join(' · ') + '</div>' + preco +
        '<div class="pm-eq-actions"><a class="pm-eq-btn pm-eq-btn-azul pm-eq-btn-sm" href="' +
          esc(root.dataset.urlDetalhe) + '/' + encodeURIComponent(eq.id) + '">Abrir / ações</a></div></article>';
    }
    function renderLista(equipamentos) {
      if (!equipamentos.length) {
        listaEl.innerHTML = '<div class="pm-eq-vazio">Nenhum equipamento encontrado. Ajuste a busca/filtros ou cadastre com “Novo equipamento”.</div>';
      } else {
        listaEl.innerHTML = equipamentos.map(cardEquipamento).join('');
      }
      if (infoEl) infoEl.textContent = equipamentos.length + ' equipamento(s) na lista.';
    }
    function buscarLista() {
      var params = {
        busca: $('pm-eq-busca').value.trim(),
        status: $('pm-eq-filtro-status').value,
        proprietario: $('pm-eq-filtro-proprietario').value,
        tipo: $('pm-eq-filtro-tipo').value
      };
      if (infoEl) infoEl.textContent = 'Buscando…';
      return getJson(comQuery(root.dataset.urlListar, params)).then(function (data) {
        renderLista(listaDe(data, ['equipamentos', 'items']));
      }).catch(function (e) { feedback(e.message, 'err'); });
    }
    // Filtros: tipos vêm da config; status/proprietário fixos do contrato.
    $('pm-eq-filtro-status').innerHTML = '<option value="">Todos os status</option>' + opcoes(STATUS, '');
    $('pm-eq-filtro-tipo').innerHTML = '<option value="">Todos os tipos</option>' + opcoes(tipos(), '');
    var timerBusca = null;
    $('pm-eq-busca').addEventListener('input', function () {
      clearTimeout(timerBusca);
      timerBusca = setTimeout(buscarLista, 400);
    });
    ['pm-eq-filtro-status', 'pm-eq-filtro-proprietario', 'pm-eq-filtro-tipo'].forEach(function (id) {
      $(id).addEventListener('change', buscarLista);
    });
    $('pm-eq-btn-buscar').addEventListener('click', buscarLista);
    $('pm-eq-btn-novo').addEventListener('click', function () {
      abrirModal('Novo equipamento', formularioEquipamento({}));
      ligarFormularioEquipamento({}, function (payload) {
        return postJson(root.dataset.urlCriar, payload).then(function (data) {
          var novo = data.equipamento || data;
          feedback('Equipamento cadastrado' + (novo && novo.id ? ' (#' + novo.id + ')' : '') + '.', 'ok');
          return buscarLista();
        });
      });
    });
    ['csv', 'xls'].forEach(function (formato) {
      var btn = $('pm-eq-btn-exportar-' + formato);
      if (btn) btn.addEventListener('click', function () {
        window.location.href = root.dataset.urlExportar + '?formato=' + formato;
      });
    });
    renderLista(listaDe(dados, ['equipamentos']));
  }

  // ==================================================================
  // DETALHE
  // ==================================================================
  if (root.dataset.pagina === 'detalhe') {
    var equipamentoId = Number(root.dataset.equipamentoId) || 0;
    var detalhe = dados.detalhe || {};
    var eqAtual = detalhe.equipamento || {};

    function dado(rotulo, valor) {
      return '<div class="pm-eq-dado"><small>' + esc(rotulo) + '</small><span>' + esc(valor == null || valor === '' ? '—' : valor) + '</span></div>';
    }
    function renderDetalhe() {
      var eq = eqAtual;
      $('pm-eq-detalhe-titulo').textContent = tituloEquipamento(eq);
      $('pm-eq-detalhe-status').innerHTML = badgeStatus(eq.status) +
        ' <span class="pm-eq-badge">#' + esc(eq.id || equipamentoId) + '</span>';
      $('pm-eq-dados').innerHTML =
        dado('Tipo', eq.tipo) + dado('Marca', eq.marca) + dado('Modelo', eq.modelo) +
        dado('Cor', eq.cor) + dado('Capacidade', eq.capacidade) +
        dado('IMEI', eq.imei) + dado('Nº de série', eq.num_serie) +
        dado('Estado de conservação', eq.estado_conservacao) +
        dado('Acessórios', eq.acessorios) +
        dado('Proprietário', proprietarioTexto(eq)) +
        dado('Custo', Number(eq.custo_centavos) > 0 ? brl(eq.custo_centavos) : '') +
        dado('Preço de venda', Number(eq.preco_venda_centavos) > 0 ? brl(eq.preco_venda_centavos) : '') +
        dado('Produto vinculado', eq.produto_id ? '#' + eq.produto_id : '') +
        dado('Garantia até', eq.garantia_ate ? dataBr(eq.garantia_ate) : '') +
        dado('Cadastrado em', eq.criado_em ? dataBr(eq.criado_em) : '') +
        dado('Observações', eq.observacoes);
      var vinculos = listaDe(detalhe, ['vinculos']);
      $('pm-eq-vinculos').innerHTML = vinculos.length
        ? '<div class="pm-eq-table-wrap"><table class="pm-eq-table"><thead><tr><th>Tipo</th><th>Vínculo</th><th>Quando</th></tr></thead><tbody>' +
          vinculos.map(function (v) {
            return '<tr><td>' + esc(v.tipo || '—') + '</td><td>' + esc(v.rotulo || ('#' + (v.id || ''))) +
              '</td><td>' + esc(v.criado_em ? dataBr(v.criado_em) : '—') + '</td></tr>';
          }).join('') + '</tbody></table></div>'
        : '<p class="pm-eq-muted">Nenhum vínculo.</p>';
      var slotEtiqueta = $('pm-eq-etiqueta-slot');
      if (slotEtiqueta) {
        slotEtiqueta.innerHTML = detalhe.etiquetas_disponivel
          ? '<a class="pm-eq-btn" target="_blank" rel="noopener" href="' + esc(root.dataset.urlEtiqueta)
            + '?tipo=equipamento&ids=' + esc(equipamentoId) + '&situacao=equipamento&origem=equipamentos">Etiqueta QR</a>'
          : '';
      }
      var fotos = listaDe(detalhe, ['fotos']);
      var fotosEl = $('pm-eq-fotos');
      if (fotosEl) {
        fotosEl.innerHTML = fotos.length
          ? '<div class="pm-eq-galeria">' + fotos.map(function (f) {
              return '<figure><img src="' + esc(f.data_uri) + '" alt="' + esc(f.legenda || f.tipo) + '">'
                + '<figcaption>' + esc(f.tipo) + (f.legenda ? ' · ' + esc(f.legenda) : '')
                + '<br><small>' + esc(f.criado_em ? dataBr(f.criado_em) : '') + '</small> '
                + '<button type="button" class="pm-eq-btn pm-eq-btn-sm" data-foto-excluir="' + esc(f.id) + '">Excluir</button>'
                + '</figcaption></figure>';
            }).join('') + '</div>'
          : '<p class="pm-eq-muted">Nenhuma foto ainda.</p>';
        fotosEl.querySelectorAll('button[data-foto-excluir]').forEach(function (btn) {
          btn.addEventListener('click', function () {
            if (!window.confirm('Excluir esta foto da galeria?')) return;
            postJson(root.dataset.urlFotoExcluir, { foto_id: Number(btn.dataset.fotoExcluir) })
              .then(recarregarDetalhe).catch(function (e) { feedback(e.message, 'err'); });
          });
        });
      }
      var checklists = listaDe(detalhe, ['checklists']);
      var ckEl = $('pm-eq-checklist');
      if (ckEl) {
        ckEl.innerHTML = checklists.length
          ? checklists.map(function (ck) {
              var itens = Object.keys(ck.itens || {}).map(function (k) {
                var v = ck.itens[k];
                return '<span class="pm-eq-badge">' + esc(k.replace(/_/g, ' ')) + ': '
                  + (v === 'ok' ? 'ok' : (v === 'falha' ? 'FALHA' : 'n/a')) + '</span>';
              }).join(' ');
              return '<div><strong>' + esc(ck.criado_em ? dataBr(ck.criado_em) : '') + '</strong>'
                + (ck.os_id ? ' · OS #' + esc(ck.os_id) : '')
                + (ck.usuario_nome ? ' · ' + esc(ck.usuario_nome) : '')
                + '<div>' + itens + '</div>'
                + (ck.observacoes ? '<p class="pm-eq-muted">' + esc(ck.observacoes) + '</p>' : '')
                + '</div>';
            }).join('')
          : '<p class="pm-eq-muted">Nenhum checklist registrado.</p>';
      }
      var historico = listaDe(detalhe, ['historico']);
      $('pm-eq-historico').innerHTML = historico.length
        ? '<ol class="pm-eq-timeline">' + historico.map(function (h) {
            return '<li><time>' + esc(h.criado_em ? dataBr(h.criado_em) : '') + '</time><strong>' +
              esc(h.evento || 'Evento') + '</strong>' +
              (h.detalhe ? '<div class="pm-eq-muted">' + esc(h.detalhe) + '</div>' : '') + '</li>';
          }).join('') + '</ol>'
        : '<p class="pm-eq-muted">Sem histórico.</p>';
    }
    function recarregarDetalhe() {
      return getJson(comQuery(root.dataset.urlDetalheAjax, { id: equipamentoId })).then(function (data) {
        detalhe = data || {};
        eqAtual = detalhe.equipamento || eqAtual;
        renderDetalhe();
      });
    }
    function acaoSeletor(titulo, urlSeletor, chaves, rotuloItem, placeholder, camposHtml, enviar) {
      abrirModal(titulo,
        '<form class="pm-eq-form" id="pm-eq-form-acao"><div><label>Buscar e selecionar</label>' +
        '<div id="pm-eq-acao-seletor"></div></div>' + (camposHtml || '') +
        '<div class="pm-eq-actions"><button type="button" class="pm-eq-btn" data-pm-fechar>Cancelar</button>' +
        '<button type="submit" class="pm-eq-btn pm-eq-btn-verde">Confirmar</button></div></form>');
      var selecionado = null;
      seletorBusca($('pm-eq-acao-seletor'), urlSeletor, chaves, rotuloItem, function (item) {
        selecionado = item;
      }, placeholder);
      $('pm-eq-form-acao').addEventListener('submit', function (ev) {
        ev.preventDefault();
        if (!selecionado) { erroModal('Selecione um item da lista.'); return; }
        var btn = ev.target.querySelector('[type=submit]');
        btn.disabled = true;
        enviar(selecionado, new FormData(ev.target)).then(function (msg) {
          fecharModal();
          feedback(msg, 'ok');
          return recarregarDetalhe();
        }).catch(function (e) { btn.disabled = false; erroModal(e.message); });
      });
    }

    var fotoInput = $('pm-eq-foto-input');
    if (fotoInput) fotoInput.addEventListener('change', function () {
      var arquivo = fotoInput.files && fotoInput.files[0];
      fotoInput.value = '';
      if (!arquivo) return;
      var img = new Image();
      var urlObj = URL.createObjectURL(arquivo);
      img.onload = function () {
        var escala = Math.min(1, 1280 / Math.max(img.width, img.height));
        var canvas = document.createElement('canvas');
        canvas.width = Math.round(img.width * escala);
        canvas.height = Math.round(img.height * escala);
        canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);
        URL.revokeObjectURL(urlObj);
        var dataUri = canvas.toDataURL('image/jpeg', 0.82);
        postJson(root.dataset.urlFotoAdicionar, {
          equipamento_id: equipamentoId,
          tipo: ($('pm-eq-foto-tipo') || {}).value || 'geral',
          mime: 'image/jpeg',
          foto_base64: dataUri.split(',')[1] || ''
        }).then(function () {
          feedback('Foto adicionada à galeria.', 'ok');
          return recarregarDetalhe();
        }).catch(function (e) { feedback(e.message, 'err'); });
      };
      img.onerror = function () { feedback('Não consegui ler esta imagem.', 'err'); };
      img.src = urlObj;
    });
    var btnChecklist = $('pm-eq-btn-checklist');
    if (btnChecklist) btnChecklist.addEventListener('click', function () {
      var itensCk = [
        ['acessorios_conferidos', 'Acessórios conferidos'],
        ['sem_bloqueio_senha', 'Sem bloqueio/senha'],
        ['contas_removidas', 'Contas removidas'],
        ['tela_ok', 'Tela'], ['bateria_ok', 'Bateria'], ['cameras_ok', 'Câmeras'],
        ['botoes_ok', 'Botões'], ['som_ok', 'Som'], ['carrega_ok', 'Carrega'],
        ['wifi_ok', 'Wi-Fi']
      ];
      abrirModal('Checklist de entrada',
        '<form class="pm-eq-form" id="pm-eq-form-checklist"><div class="pm-eq-grid">'
        + itensCk.map(function (par) {
            return '<label>' + esc(par[1]) + '<select name="' + par[0] + '">'
              + '<option value="ok">Ok</option><option value="falha">Falha</option>'
              + '<option value="na">Não se aplica</option></select></label>';
          }).join('')
        + '</div><label>OS vinculada (ID, opcional)<input name="os_id" inputmode="numeric"></label>'
        + '<label>Observações<textarea name="observacoes" rows="2"></textarea></label>'
        + '<div class="pm-eq-actions"><button type="button" class="pm-eq-btn" data-pm-fechar>Cancelar</button>'
        + '<button type="submit" class="pm-eq-btn pm-eq-btn-verde">Salvar checklist</button></div></form>');
      $('pm-eq-form-checklist').addEventListener('submit', function (ev) {
        ev.preventDefault();
        var fd = new FormData(ev.target);
        var itens = {};
        itensCk.forEach(function (par) { itens[par[0]] = String(fd.get(par[0]) || 'na'); });
        postJson(root.dataset.urlChecklist, {
          equipamento_id: equipamentoId,
          os_id: parseInt(fd.get('os_id'), 10) || null,
          itens: itens,
          observacoes: String(fd.get('observacoes') || '').trim()
        }).then(function () {
          fecharModal();
          feedback('Checklist registrado.', 'ok');
          return recarregarDetalhe();
        }).catch(function (e) { erroModal(e.message); });
      });
    });
    var btnDuplicar = $('pm-eq-btn-duplicar');
    if (btnDuplicar) btnDuplicar.addEventListener('click', function () {
      if (!window.confirm('Duplicar este equipamento (sem IMEI/série e sem vínculos)?')) return;
      postJson(root.dataset.urlDuplicar, { equipamento_id: equipamentoId })
        .then(function (data) {
          feedback((data.avisos || ['Equipamento duplicado.']).join(' '), 'ok');
          if (data.id) window.location.href = root.dataset.urlDetalhe + '/' + data.id;
        }).catch(function (e) { feedback(e.message, 'err'); });
    });
    var btnInativar = $('pm-eq-btn-inativar');
    if (btnInativar) btnInativar.addEventListener('click', function () {
      var motivo = window.prompt('Motivo da inativação (fica no histórico):');
      if (!motivo) return;
      postJson(root.dataset.urlInativar, { equipamento_id: equipamentoId, motivo: motivo })
        .then(function () { feedback('Equipamento inativado.', 'ok'); return recarregarDetalhe(); })
        .catch(function (e) { feedback(e.message, 'err'); });
    });
    var btnExcluir = $('pm-eq-btn-excluir');
    if (btnExcluir) btnExcluir.addEventListener('click', function () {
      var motivo = window.prompt('Excluir de vez (só admin, sem vínculo OS/venda). Motivo:');
      if (!motivo) return;
      postJson(root.dataset.urlExcluir, { equipamento_id: equipamentoId, motivo: motivo })
        .then(function () { window.location.href = root.dataset.urlDetalhe.replace(/\/detalhe$/, ''); })
        .catch(function (e) { feedback(e.message, 'err'); });
    });
    $('pm-eq-btn-editar').addEventListener('click', function () {
      abrirModal('Editar equipamento', formularioEquipamento(eqAtual));
      ligarFormularioEquipamento(eqAtual, function (payload) {
        payload.id = equipamentoId;
        return postJson(root.dataset.urlAtualizar, payload).then(function () {
          feedback('Equipamento atualizado.', 'ok');
          return recarregarDetalhe();
        });
      });
    });
    $('pm-eq-btn-criar-os').addEventListener('click', function () {
      abrirModal('Criar OS para este equipamento',
        '<form class="pm-eq-form" id="pm-eq-form-criar-os">' +
        '<div><label>Cliente</label><div id="pm-eq-os-cliente"></div></div>' +
        '<label>Defeito declarado *<textarea name="defeito" rows="3" required placeholder="O que o cliente relatou"></textarea></label>' +
        '<label>Data final prevista<input name="data_final" type="date" /></label>' +
        '<div class="pm-eq-actions"><button type="button" class="pm-eq-btn" data-pm-fechar>Cancelar</button>' +
        '<button type="submit" class="pm-eq-btn pm-eq-btn-azul">Criar OS</button></div></form>');
      var clienteId = eqAtual.proprietario_tipo === 'cliente' && eqAtual.cliente_id ? Number(eqAtual.cliente_id) : null;
      seletorBusca($('pm-eq-os-cliente'), root.dataset.urlClientes, ['clientes', 'items'], rotuloCliente, function (item) {
        clienteId = item ? Number(item.id)
          : (eqAtual.proprietario_tipo === 'cliente' && eqAtual.cliente_id ? Number(eqAtual.cliente_id) : null);
      }, 'Buscar cliente por nome, documento ou telefone…');
      $('pm-eq-form-criar-os').addEventListener('submit', function (ev) {
        ev.preventDefault();
        var fd = new FormData(ev.target);
        if (!clienteId) { erroModal('Selecione o cliente da OS.'); return; }
        var btn = ev.target.querySelector('[type=submit]');
        btn.disabled = true;
        postJson(root.dataset.urlCriarOs, {
          equipamento_id: equipamentoId,
          cliente_id: clienteId,
          defeito: String(fd.get('defeito') || '').trim(),
          data_final: String(fd.get('data_final') || '') || null
        }).then(function (data) {
          fecharModal();
          feedback('OS criada' + (data.os_id ? ' (#' + data.os_id + ')' : '') + '.', 'ok');
          return recarregarDetalhe();
        }).catch(function (e) { btn.disabled = false; erroModal(e.message); });
      });
    });
    $('pm-eq-btn-associar-os').addEventListener('click', function () {
      acaoSeletor('Associar OS existente', root.dataset.urlOs, ['os', 'items'], rotuloOs,
        'Buscar OS por número ou cliente…',
        '<label>Defeito declarado<textarea name="defeito_declarado" rows="2"></textarea></label>',
        function (os, fd) {
          return postJson(root.dataset.urlAssociarOs, {
            equipamento_id: equipamentoId,
            os_id: Number(os.id || os.os_id),
            defeito_declarado: String(fd.get('defeito_declarado') || '').trim()
          }).then(function () { return 'OS #' + (os.id || os.os_id) + ' associada ao equipamento.'; });
        });
    });
    $('pm-eq-btn-criar-venda').addEventListener('click', function () {
      abrirModal('Criar venda deste equipamento',
        '<form class="pm-eq-form" id="pm-eq-form-criar-venda">' +
        '<div><label>Cliente comprador</label><div id="pm-eq-venda-cliente"></div></div>' +
        '<label>Preço da venda (R$) *<input name="preco" inputmode="decimal" required value="' +
          esc(centavosParaCampo(eqAtual.preco_venda_centavos)) + '" placeholder="0,00" /></label>' +
        '<div class="pm-eq-actions"><button type="button" class="pm-eq-btn" data-pm-fechar>Cancelar</button>' +
        '<button type="submit" class="pm-eq-btn pm-eq-btn-verde">Criar venda</button></div></form>');
      var clienteId = null;
      seletorBusca($('pm-eq-venda-cliente'), root.dataset.urlClientes, ['clientes', 'items'], rotuloCliente, function (item) {
        clienteId = item ? Number(item.id) : null;
      }, 'Buscar cliente por nome, documento ou telefone…');
      $('pm-eq-form-criar-venda').addEventListener('submit', function (ev) {
        ev.preventDefault();
        var fd = new FormData(ev.target);
        var preco = parseCentavos(fd.get('preco'));
        if (!clienteId) { erroModal('Selecione o cliente comprador.'); return; }
        if (preco <= 0) { erroModal('Informe o preço da venda maior que zero.'); return; }
        var btn = ev.target.querySelector('[type=submit]');
        btn.disabled = true;
        postJson(root.dataset.urlCriarVenda, {
          equipamento_id: equipamentoId,
          cliente_id: clienteId,
          preco_centavos: preco
        }).then(function (data) {
          fecharModal();
          feedback('Venda criada' + (data.venda_id ? ' (#' + data.venda_id + ')' : '') +
            (data.total_centavos != null ? ' — total ' + brl(data.total_centavos) : '') + '.', 'ok');
          return recarregarDetalhe();
        }).catch(function (e) { btn.disabled = false; erroModal(e.message); });
      });
    });
    $('pm-eq-btn-associar-venda').addEventListener('click', function () {
      acaoSeletor('Associar venda existente', root.dataset.urlVendas, ['vendas', 'items'], rotuloVenda,
        'Buscar venda por número ou cliente…', '',
        function (venda) {
          return postJson(root.dataset.urlAssociarVenda, {
            equipamento_id: equipamentoId,
            venda_id: Number(venda.id || venda.venda_id)
          }).then(function () { return 'Venda #' + (venda.id || venda.venda_id) + ' associada ao equipamento.'; });
        });
    });
    renderDetalhe();
  }


  // ==================================================================
  // ABA EQUIPAMENTOS DA OS (equipamentos/os/{id})
  // Associados a esta OS (destaque) + equipamentos do cliente; modal de
  // pesquisa (IMEI/serial/modelo/cliente) e de novo equipamento (já
  // vinculado ao cliente da OS e associado a ela); equipamento de
  // outro cliente transfere com confirmação de um clique; equipamento
  // da empresa associado passa a ser do cliente (backend registra).
  // ==================================================================
  if (root.dataset.pagina === 'os') {
    var osId = Number(root.dataset.osId) || 0;
    var osDetalhe = dados.os_detalhe || {};
    var osInfo = osDetalhe.os || {};
    var clienteOsId = osInfo.cliente_id ? Number(osInfo.cliente_id) : null;
    var clienteOsNome = osInfo.cliente_nome || '';

    function metaEquipamento(eq) {
      var meta = [];
      if (eq.tipo) meta.push('<strong>Tipo:</strong> ' + esc(eq.tipo));
      if (eq.cor) meta.push('<strong>Cor:</strong> ' + esc(eq.cor));
      if (eq.capacidade) meta.push('<strong>Capacidade:</strong> ' + esc(eq.capacidade));
      if (eq.imei) meta.push('<strong>IMEI:</strong> ' + esc(eq.imei));
      if (eq.num_serie) meta.push('<strong>Série:</strong> ' + esc(eq.num_serie));
      meta.push('<strong>Proprietário:</strong> ' + esc(proprietarioTexto(eq)));
      return meta.join('<br />');
    }
    function seloRelacao(eq) {
      if (eq.associado_os || eq.relacao_os === 'associado') {
        return ' <span class="pm-eq-badge pm-eq-badge-os">Nesta OS</span>';
      }
      if (eq.relacao_os === 'outro_cliente') {
        return ' <span class="pm-eq-badge pm-eq-badge-outro">Outro cliente</span>';
      }
      if (eq.relacao_os === 'empresa') {
        return ' <span class="pm-eq-badge pm-eq-badge-empresa">Empresa</span>';
      }
      return '';
    }
    function defeitosHtml(eq) {
      var partes = [];
      if (eq.defeito_declarado) partes.push('<strong>Defeito declarado:</strong> ' + esc(eq.defeito_declarado));
      if (eq.defeito_encontrado) partes.push('<strong>Defeito encontrado:</strong> ' + esc(eq.defeito_encontrado));
      return partes.length ? '<div class="pm-eq-defeito">' + partes.join('<br />') + '</div>' : '';
    }
    // Botão de ação conforme a relação do equipamento com esta OS.
    function acaoHtml(eq) {
      if (eq.associado_os || eq.relacao_os === 'associado') {
        return '<button type="button" class="pm-eq-btn pm-eq-btn-vermelho pm-eq-btn-sm" data-acao="desassociar" data-id="' +
          esc(eq.id) + '">Desassociar da OS</button>';
      }
      if (eq.relacao_os === 'outro_cliente') {
        return '<button type="button" class="pm-eq-btn pm-eq-btn-laranja pm-eq-btn-sm" data-acao="transferir" data-id="' +
          esc(eq.id) + '">Transferir e associar</button>';
      }
      if (eq.relacao_os === 'empresa') {
        return '<button type="button" class="pm-eq-btn pm-eq-btn-azul pm-eq-btn-sm" data-acao="associar" data-id="' +
          esc(eq.id) + '">Associar (passa a ser do cliente)</button>';
      }
      return '<button type="button" class="pm-eq-btn pm-eq-btn-verde pm-eq-btn-sm" data-acao="associar" data-id="' +
        esc(eq.id) + '">Associar a esta OS</button>';
    }
    function cardOs(eq, destaque) {
      return '<article class="pm-eq-item' + (destaque ? ' pm-eq-item-destaque' : '') + '">' +
        '<div>' + badgeStatus(eq.status) + ' <span class="pm-eq-badge">#' + esc(eq.id) + '</span>' + seloRelacao(eq) + '</div>' +
        '<h4><a href="' + esc(root.dataset.urlDetalhe) + '/' + encodeURIComponent(eq.id) + '">' +
          esc(tituloEquipamento(eq)) + '</a></h4>' +
        '<div class="pm-eq-meta">' + metaEquipamento(eq) + '</div>' + defeitosHtml(eq) +
        '<div class="pm-eq-actions">' + acaoHtml(eq) +
        '<a class="pm-eq-btn pm-eq-btn-sm" href="' + esc(root.dataset.urlDetalhe) + '/' +
          encodeURIComponent(eq.id) + '">Detalhe</a></div></article>';
    }
    function ligarAcoes(container, equipamentos) {
      if (!container) return;
      container.querySelectorAll('[data-acao]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var eq = equipamentos.filter(function (e) { return Number(e.id) === Number(btn.dataset.id); })[0] || {};
          if (btn.dataset.acao === 'desassociar') confirmarDesassociar(eq);
          else if (btn.dataset.acao === 'transferir') confirmarTransferir(eq);
          else modalAssociar(eq, false);
        });
      });
    }
    function renderOs() {
      var associados = listaDe(osDetalhe, ['associados']);
      var doCliente = listaDe(osDetalhe, ['do_cliente']);
      var elAssoc = $('pm-eq-os-associados');
      var elCliente = $('pm-eq-os-do-cliente');
      elAssoc.innerHTML = associados.length
        ? associados.map(function (eq) { return cardOs(eq, true); }).join('')
        : '<div class="pm-eq-vazio">Nenhum equipamento nesta OS.</div>';
      elCliente.innerHTML = doCliente.length
        ? doCliente.map(function (eq) { return cardOs(eq, !!eq.associado_os); }).join('')
        : '<div class="pm-eq-vazio">Cliente sem equipamentos.</div>';
      ligarAcoes(elAssoc, associados);
      ligarAcoes(elCliente, doCliente);
      var cab = $('pm-eq-os-cliente');
      if (cab && clienteOsNome) {
        cab.textContent = clienteOsNome + (osInfo.status ? ' · ' + osInfo.status : '');
      }
    }
    function recarregarOs() {
      return getJson(comQuery(root.dataset.urlOsDetalhe, { os_id: osId })).then(function (data) {
        osDetalhe = data || {};
        osInfo = osDetalhe.os || osInfo;
        clienteOsId = osInfo.cliente_id ? Number(osInfo.cliente_id) : clienteOsId;
        clienteOsNome = osInfo.cliente_nome || clienteOsNome;
        renderOs();
      });
    }
    function associar(eq, defeitos, transferir) {
      return postJson(root.dataset.urlAssociarOs, {
        equipamento_id: Number(eq.id),
        os_id: osId,
        defeito_declarado: (defeitos && defeitos.declarado) || '',
        defeito_encontrado: (defeitos && defeitos.encontrado) || '',
        transferir: !!transferir
      }).then(function (data) {
        fecharModal();
        var msg = 'Equipamento associado à OS #' + osId + '.';
        if (data.transferido && data.transferencia_origem === 'empresa') {
          msg += ' Era da empresa e passou a ser do cliente' +
            (clienteOsNome ? ' ' + clienteOsNome : '') + ' (registrado no histórico).';
        } else if (data.transferido) {
          msg += ' Transferido para ' + (clienteOsNome || 'o cliente da OS') +
            ' (registrado no histórico).';
        }
        feedback(msg, 'ok');
        return recarregarOs();
      });
    }
    // Associar com defeito declarado/encontrado (opcionais).
    function modalAssociar(eq, transferir) {
      var aviso = '';
      if (transferir) {
        aviso = '<div class="pm-eq-alert pm-eq-alert-warn">Pertence a ' +
          esc(eq.cliente_nome || ('cliente #' + (eq.cliente_id || '?'))) +
          ': será transferido para ' + esc(clienteOsNome || 'o cliente desta OS') + '.</div>';
      } else if (eq.relacao_os === 'empresa') {
        aviso = '<div class="pm-eq-alert pm-eq-alert-warn">Equipamento da empresa: passará a ser do cliente' +
          (clienteOsNome ? ' ' + esc(clienteOsNome) : ' desta OS') + '.</div>';
      }
      abrirModal((transferir ? 'Transferir e associar — ' : 'Associar à OS — ') + tituloEquipamento(eq),
        aviso +
        '<form class="pm-eq-form" id="pm-eq-form-associar-os">' +
        '<label>Defeito declarado<textarea name="defeito_declarado" rows="2" placeholder="O que o cliente relatou"></textarea></label>' +
        '<label>Defeito encontrado<textarea name="defeito_encontrado" rows="2" placeholder="Diagnóstico do técnico"></textarea></label>' +
        '<div class="pm-eq-actions"><button type="button" class="pm-eq-btn" data-pm-fechar>Cancelar</button>' +
        '<button type="submit" class="pm-eq-btn ' + (transferir ? 'pm-eq-btn-laranja' : 'pm-eq-btn-verde') + '">' +
        (transferir ? 'Transferir e associar' : 'Associar a esta OS') + '</button></div></form>');
      $('pm-eq-form-associar-os').addEventListener('submit', function (ev) {
        ev.preventDefault();
        var fd = new FormData(ev.target);
        var btn = ev.target.querySelector('[type=submit]');
        btn.disabled = true;
        associar(eq, {
          declarado: String(fd.get('defeito_declarado') || '').trim(),
          encontrado: String(fd.get('defeito_encontrado') || '').trim()
        }, transferir).catch(function (e) { btn.disabled = false; erroModal(e.message); });
      });
    }
    function confirmarTransferir(eq) { modalAssociar(eq, true); }
    function confirmarDesassociar(eq) {
      abrirModal('Desassociar da OS — ' + tituloEquipamento(eq),
        '<p class="pm-eq-muted">Sai da OS #' + osId + '. Cadastro e proprietário não mudam.</p>' +
        '<div class="pm-eq-actions"><button type="button" class="pm-eq-btn" data-pm-fechar>Cancelar</button>' +
        '<button type="button" class="pm-eq-btn pm-eq-btn-vermelho" id="pm-eq-btn-confirmar-desassociar">Desassociar</button></div>');
      $('pm-eq-btn-confirmar-desassociar').addEventListener('click', function () {
        var btn = this;
        btn.disabled = true;
        postJson(root.dataset.urlDesassociarOs, { equipamento_id: Number(eq.id), os_id: osId })
          .then(function () {
            fecharModal();
            feedback('Equipamento desassociado da OS #' + osId + '.', 'ok');
            return recarregarOs();
          }).catch(function (e) { btn.disabled = false; erroModal(e.message); });
      });
    }
    // Modal de pesquisa: IMEI/serial/modelo/cliente, com ação por resultado.
    $('pm-eq-btn-pesquisar').addEventListener('click', function () {
      abrirModal('Pesquisar equipamento',
        '<div class="pm-eq-form"><div><label for="pm-eq-pesquisa">IMEI, nº de série, modelo, marca ou cliente</label>' +
        '<input id="pm-eq-pesquisa" type="search" autocomplete="off" placeholder="Digite para pesquisar…" /></div>' +
        '<div class="pm-eq-lista" id="pm-eq-pesquisa-resultados">' +
        '<div class="pm-eq-vazio">Digite para pesquisar em todos os equipamentos.</div></div></div>');
      var input = $('pm-eq-pesquisa');
      var resultados = $('pm-eq-pesquisa-resultados');
      var timer = null;
      function buscar() {
        var termo = input.value.trim();
        if (termo.length < 2) {
          resultados.innerHTML = '<div class="pm-eq-vazio">Digite ao menos 2 caracteres.</div>';
          return;
        }
        resultados.innerHTML = '<div class="pm-eq-vazio">Pesquisando…</div>';
        getJson(comQuery(root.dataset.urlBuscar, { busca: termo, os_id: osId })).then(function (data) {
          var itens = listaDe(data, ['equipamentos', 'items']);
          resultados.innerHTML = itens.length
            ? itens.map(function (eq) { return cardOs(eq, !!eq.associado_os); }).join('')
            : '<div class="pm-eq-vazio">Nenhum equipamento encontrado.</div>';
          ligarAcoes(resultados, itens);
        }).catch(function (e) {
          resultados.innerHTML = '<div class="pm-eq-vazio">' + esc(e.message) + '</div>';
        });
      }
      input.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(buscar, 350);
      });
      input.focus();
    });
    // Novo equipamento: já vinculado ao cliente da OS e associado a ela.
    $('pm-eq-btn-novo-os').addEventListener('click', function () {
      var preset = {
        proprietario_tipo: 'cliente',
        cliente_id: clienteOsId,
        cliente_nome: clienteOsNome,
        status: 'em_manutencao'
      };
      abrirModal('Novo equipamento — OS #' + osId, formularioEquipamento(preset));
      var form = $('pm-eq-form-equipamento');
      if (form) {
        var defeitos = document.createElement('div');
        defeitos.className = 'pm-eq-grid';
        defeitos.innerHTML =
          '<label>Defeito declarado<textarea name="defeito_declarado" rows="2" placeholder="O que o cliente relatou"></textarea></label>' +
          '<label>Defeito encontrado<textarea name="defeito_encontrado" rows="2" placeholder="Diagnóstico (opcional)"></textarea></label>';
        var acoes = form.querySelector('.pm-eq-actions');
        form.insertBefore(defeitos, acoes);
        var aviso = document.createElement('p');
        aviso.className = 'pm-eq-muted';
        aviso.textContent = 'Cliente: ' + (clienteOsNome || 'cliente desta OS') + ' · OS #' + osId;
        form.insertBefore(aviso, form.firstChild);
      }
      ligarFormularioEquipamento(preset, function (payload) {
        payload.os_id = osId;
        payload.proprietario_tipo = 'cliente';
        payload.cliente_id = clienteOsId;
        var fd = form ? new FormData(form) : null;
        payload.defeito_declarado = fd ? String(fd.get('defeito_declarado') || '').trim() : '';
        payload.defeito_encontrado = fd ? String(fd.get('defeito_encontrado') || '').trim() : '';
        return postJson(root.dataset.urlCriarEAssociarOs, payload).then(function (data) {
          var novo = data.equipamento || data;
          feedback('Equipamento cadastrado' + (novo && novo.id ? ' (#' + novo.id + ')' : '') +
            ' e associado à OS #' + osId + '.', 'ok');
          return recarregarOs();
        });
      });
    });
    renderOs();
  }

  /* Relatórios: renderizador comum do Core (pm_relatorios_comum). */
  // ==================================================================
  // ADMINISTRAÇÃO (configuração)
  // ==================================================================
  if (root.dataset.pagina === 'admin') {
    var form = $('pm-eq-form-config');
    $('pm-eq-config-tipos').value = tipos().join('\n');
    $('pm-eq-config-garantia').value = config.garantia_meses != null ? config.garantia_meses : '';
    $('pm-eq-config-imei').checked = !!config.exigir_imei_celular;
    var statusAtuais = Array.isArray(config.status_lista) && config.status_lista.length
      ? config.status_lista.map(function (s) { return typeof s === 'string' ? s : (s && (s.valor || s.status)); })
      : STATUS.map(function (s) { return s[0]; });
    $('pm-eq-config-status').innerHTML = STATUS.map(function (s) {
      return '<label class="pm-eq-check"><input type="checkbox" name="status_lista" value="' + esc(s[0]) + '"' +
        (statusAtuais.indexOf(s[0]) >= 0 ? ' checked' : '') + ' /> ' + esc(s[1]) + ' <span class="pm-eq-muted">(' + esc(s[0]) + ')</span></label>';
    }).join('');
    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var tiposLista = $('pm-eq-config-tipos').value.split(/[\n,;]+/)
        .map(function (t) { return t.trim(); }).filter(Boolean);
      if (!tiposLista.length) { feedback('Informe ao menos um tipo de equipamento.', 'err'); return; }
      var statusLista = Array.prototype.map.call(
        form.querySelectorAll('[name=status_lista]:checked'), function (c) { return c.value; });
      var btn = form.querySelector('[type=submit]');
      btn.disabled = true;
      postJson(root.dataset.urlConfig, {
        tipos: tiposLista,
        status_lista: statusLista,
        garantia_meses: Number($('pm-eq-config-garantia').value) || 0,
        exigir_imei_celular: $('pm-eq-config-imei').checked
      }).then(function (data) {
        config = data.config || data || config;
        feedback('Configuração salva.', 'ok');
      }).catch(function (e) { feedback(e.message, 'err'); })
        .then(function () { btn.disabled = false; });
    });
  }
});

/* Lista enxuta (transversal): ultimos 10 registros resumidos; o resto
 * so aparece no "Mostrar mais" (+10 por toque). Detalhe continua ao
 * abrir o registro. Agrupa por pai (tbody/secao), respeita item
 * oculto por filtro/busca e reaplica quando a lista e redesenhada.
 * Sem style=/JS inline; impressao mostra tudo (CSS @media print). */
(function () {
  var LISTAS = [["#pm-eq-lista", ".pm-eq-item"]];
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
