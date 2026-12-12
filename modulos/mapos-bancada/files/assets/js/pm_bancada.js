// Bancada v1.0.9 — câmera do dispositivo, foto com marcação e vídeo em
// pacotes (chunks de ~5s enviados durante a gravação, máx. 2 minutos).
(function () {
  if (window.__pmBancadaCarregado) return; window.__pmBancadaCarregado = true;
  var root = document.getElementById('pm-bancada');
  if (!root) return;
  var osId = root.dataset.osId;
  var csrfName = root.dataset.csrfName, csrfHash = root.dataset.csrfHash;

  // Itens pré-definidos do laudo
  var laudo = document.getElementById('pm-ban-laudo');
  document.querySelectorAll('.pm-ban-preset').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (!laudo) return;
      laudo.value += (laudo.value && !laudo.value.endsWith('\n') ? '\n' : '') + btn.dataset.text;
      laudo.focus();
    });
  });

  var video = document.getElementById('pm-ban-video');
  if (!video) return;
  var canvas = document.getElementById('pm-ban-canvas');
  var stage = document.getElementById('pm-ban-stage');
  var select = document.getElementById('pm-ban-camera-select');
  var status = document.getElementById('pm-ban-cam-status');
  var btnStart = document.getElementById('pm-ban-cam-start');
  var btnFull = document.getElementById('pm-ban-cam-full');
  var btnFreeze = document.getElementById('pm-ban-freeze');
  var btnPhoto = document.getElementById('pm-ban-photo');
  var btnRec = document.getElementById('pm-ban-rec');
  var zoom = document.getElementById('pm-ban-zoom');
  var drawControls = document.getElementById('pm-ban-draw-controls');
  var btnMirror = document.getElementById('pm-ban-mirror');
  var emptyState = document.getElementById('pm-ban-empty'); // estado vazio (tela cheia)
  var mirrored = false;
  var stream = null, recorder = null, recTimer = null, recSeconds = 0;
  var uploadQueue = Promise.resolve();
  var frozenData = null;

  function setStatus(msg) { if (status) status.textContent = msg; }
  function newUploadId() {
    return 'up-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 10);
  }

  function sendChunk(uploadId, blob) {
    var fd = new FormData();
    fd.append(csrfName, csrfHash);
    fd.append('upload_id', uploadId);
    fd.append('chunk', blob, 'chunk');
    return fetch(root.dataset.urlChunk, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) { if (j.csrf_hash) csrfHash = j.csrf_hash; if (!j.ok) throw new Error(j.error || 'Falha no pacote'); });
  }
  function queueChunk(uploadId, blob) {
    uploadQueue = uploadQueue.then(function () { return sendChunk(uploadId, blob); });
    return uploadQueue;
  }
  function finalize(uploadId, nome) {
    return uploadQueue.then(function () {
      var fd = new FormData();
      fd.append(csrfName, csrfHash);
      fd.append('upload_id', uploadId);
      fd.append('os_id', osId);
      fd.append('nome', nome);
      return fetch(root.dataset.urlFinalizar, { method: 'POST', body: fd, credentials: 'same-origin' });
    }).then(function (r) { return r.json(); }).then(function (j) {
      if (j.csrf_hash) csrfHash = j.csrf_hash;
      if (!j.ok) throw new Error(j.error || 'Falha ao anexar');
      setStatus('Anexo enviado para a OS. Recarregando…');
      setTimeout(function () { location.reload(); }, 800);
    }).catch(function (e) { setStatus('Erro: ' + e.message); });
  }
  // Envia um Blob inteiro em pacotes de 512 KB (não estoura a memória).
  function uploadBlob(blob, nome) {
    var uploadId = newUploadId();
    var size = 512 * 1024;
    for (var i = 0; i < blob.size; i += size) {
      queueChunk(uploadId, blob.slice(i, i + size));
    }
    setStatus('Enviando ' + nome + ' em pacotes…');
    return finalize(uploadId, nome);
  }

  function listCameras() {
    if (!navigator.mediaDevices || !navigator.mediaDevices.enumerateDevices) return;
    navigator.mediaDevices.enumerateDevices().then(function (devices) {
      var cams = devices.filter(function (d) { return d.kind === 'videoinput'; });
      select.innerHTML = '';
      cams.forEach(function (cam, i) {
        var opt = document.createElement('option');
        opt.value = cam.deviceId;
        opt.textContent = cam.label || ('Câmera ' + (i + 1));
        select.appendChild(opt);
      });
      if (!cams.length) setStatus('Nenhuma câmera encontrada neste dispositivo.');
    }).catch(function () {});
  }

  function startCamera() {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      setStatus('Câmera não suportada neste navegador (requer HTTPS ou localhost).');
      return;
    }
    if (stream) stream.getTracks().forEach(function (t) { t.stop(); });
    var videoConstraints = select.value ? { deviceId: { exact: select.value } } : { facingMode: 'environment' };
    // Com áudio (vídeo com som); se o microfone falhar/bloquear, tenta só vídeo.
    navigator.mediaDevices.getUserMedia({ video: videoConstraints, audio: true })
    .catch(function () { return navigator.mediaDevices.getUserMedia({ video: videoConstraints, audio: false }); })
    .then(function (s) {
      stream = s;
      video.srcObject = s;
      canvas.hidden = true;
      video.hidden = false;
      if (emptyState) emptyState.hidden = true;
      [btnFull, btnFreeze].forEach(function (b) { b.disabled = false; });
      // Foto/vídeo só com OS aberta (anexo vai para a OS).
      btnPhoto.disabled = !osId || osId === '0';
      btnRec.disabled = !osId || osId === '0';
      btnStart.textContent = 'Trocar câmera';
      setStatus('Câmera ligada.');
      listCameras();
      var track = s.getVideoTracks()[0];
      var caps = track.getCapabilities ? track.getCapabilities() : {};
      if (caps.zoom) { zoom.min = caps.zoom.min; zoom.max = caps.zoom.max; zoom.step = caps.zoom.step || 0.1; }
    }).catch(function (e) {
      var nome = (e && e.name) || 'Erro';
      var dicas = {
        NotAllowedError: 'permissão negada ou bloqueada. Libere a câmera nas permissões do navegador para este site e tente de novo.',
        SecurityError: 'bloqueada por segurança — a câmera exige HTTPS (ou localhost).',
        NotFoundError: 'nenhuma câmera encontrada neste dispositivo.',
        NotReadableError: 'a câmera está em uso por outro aplicativo ou não respondeu.',
        OverconstrainedError: 'a câmera selecionada não atende ao pedido; escolha outra no seletor.',
        AbortError: 'a abertura da câmera foi interrompida; tente de novo.'
      };
      setStatus('Não foi possível abrir a câmera (' + nome + '): ' + (dicas[nome] || (e && e.message) || 'erro desconhecido'));
    });
  }
  btnStart.addEventListener('click', startCamera);
  select.addEventListener('change', function () { if (stream) startCamera(); });
  listCameras();

  function cameraFullscreen() {
    if (document.fullscreenElement) { document.exitFullscreen(); return; }
    var alvo = stage || video;
    if (alvo.requestFullscreen) { alvo.requestFullscreen().catch(function () {}); return; }
    if (video.webkitEnterFullscreen) { video.webkitEnterFullscreen(); return; }
    setStatus('Este navegador não permite tela cheia da câmera.');
  }
  if (btnFull) btnFull.addEventListener('click', cameraFullscreen);
  if (stage) stage.addEventListener('dblclick', cameraFullscreen);

  function applyTransform() {
    var z = parseFloat(zoom.value) || 1;
    video.style.transform = 'scale(' + (mirrored ? -z : z) + ', ' + z + ')';
  }
  if (btnMirror) btnMirror.addEventListener('click', function () {
    mirrored = !mirrored;
    btnMirror.setAttribute('aria-pressed', mirrored ? 'true' : 'false');
    applyTransform();
  });
  zoom.addEventListener('input', function () {
    var z = parseFloat(zoom.value);
    if (stream) {
      var track = stream.getVideoTracks()[0];
      var caps = track.getCapabilities ? track.getCapabilities() : {};
      if (caps.zoom) {
        track.applyConstraints({ advanced: [{ zoom: Math.min(z, caps.zoom.max) }] }).catch(function () {});
        applyTransform(); // mantém espelhamento (zoom é do dispositivo)
        return;
      }
    }
    applyTransform(); // zoom digital
  });

  function captureToCanvas() {
    canvas.width = video.videoWidth || 1280;
    canvas.height = video.videoHeight || 720;
    canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
    frozenData = canvas.toDataURL('image/png');
  }
  btnFreeze.addEventListener('click', function () {
    captureToCanvas();
    video.hidden = true;
    canvas.hidden = false;
    drawControls.hidden = false;
    setStatus('Imagem congelada. Marque se quiser e envie, ou descarte.');
  });
  btnPhoto.addEventListener('click', function () {
    captureToCanvas();
    video.hidden = true;
    canvas.hidden = false;
    drawControls.hidden = false;
    setStatus('Foto capturada. Marque se quiser e envie.');
  });

  // Desenhar/marcar na foto (mouse e toque)
  var drawing = false, last = null;
  function canvasPos(ev) {
    var rect = canvas.getBoundingClientRect();
    var x = (ev.touches ? ev.touches[0].clientX : ev.clientX) - rect.left;
    var y = (ev.touches ? ev.touches[0].clientY : ev.clientY) - rect.top;
    return { x: x * canvas.width / rect.width, y: y * canvas.height / rect.height };
  }
  function drawStart(ev) { drawing = true; last = canvasPos(ev); ev.preventDefault(); }
  function drawMove(ev) {
    if (!drawing) return;
    var pos = canvasPos(ev);
    var ctx = canvas.getContext('2d');
    ctx.strokeStyle = document.getElementById('pm-ban-draw-color').value;
    ctx.lineWidth = Math.max(3, canvas.width / 300);
    ctx.lineCap = 'round';
    ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.lineTo(pos.x, pos.y); ctx.stroke();
    last = pos;
    ev.preventDefault();
  }
  canvas.addEventListener('mousedown', drawStart);
  canvas.addEventListener('mousemove', drawMove);
  window.addEventListener('mouseup', function () { drawing = false; });
  canvas.addEventListener('touchstart', drawStart, { passive: false });
  canvas.addEventListener('touchmove', drawMove, { passive: false });
  canvas.addEventListener('touchend', function () { drawing = false; });

  document.getElementById('pm-ban-draw-clear').addEventListener('click', function () {
    if (!frozenData) return;
    var img = new Image();
    img.onload = function () { canvas.getContext('2d').drawImage(img, 0, 0); };
    img.src = frozenData;
  });
  document.getElementById('pm-ban-photo-cancel').addEventListener('click', function () {
    canvas.hidden = true; video.hidden = false; drawControls.hidden = true;
    setStatus('Foto descartada.');
  });
  document.getElementById('pm-ban-photo-send').addEventListener('click', function () {
    canvas.toBlob(function (blob) {
      if (blob) uploadBlob(blob, 'bancada-os' + osId + '-' + Date.now() + '.jpg');
    }, 'image/jpeg', 0.9);
  });

  // Vídeo em pacotes: MediaRecorder com timeslice de 5s; cada pacote é
  // enviado na hora. Limite de 2 minutos com parada automática.
  btnRec.addEventListener('click', function () {
    if (recorder && recorder.state === 'recording') { recorder.stop(); return; }
    if (!stream || typeof MediaRecorder === 'undefined') {
      setStatus('Gravação de vídeo não suportada neste navegador.');
      return;
    }
    var uploadId = newUploadId();
    var mime = ['video/webm;codecs=vp9', 'video/webm', 'video/mp4'].filter(function (m) {
      return MediaRecorder.isTypeSupported(m);
    })[0] || '';
    recorder = new MediaRecorder(stream, mime ? { mimeType: mime } : undefined);
    var ext = mime.indexOf('mp4') !== -1 ? 'mp4' : 'webm';
    recSeconds = 0;
    recorder.ondataavailable = function (ev) {
      if (ev.data && ev.data.size) queueChunk(uploadId, ev.data);
    };
    recorder.onstop = function () {
      clearInterval(recTimer);
      btnRec.textContent = '● Gravar vídeo';
      document.getElementById('pm-ban-rec-time').textContent = '';
      setStatus('Finalizando vídeo e anexando à OS…');
      finalize(uploadId, 'bancada-os' + osId + '-' + Date.now() + '.' + ext);
    };
    recorder.start(5000);
    btnRec.textContent = '■ Parar';
    recTimer = setInterval(function () {
      recSeconds++;
      var mm = String(Math.floor(recSeconds / 60)).padStart(2, '0');
      var ss = String(recSeconds % 60).padStart(2, '0');
      document.getElementById('pm-ban-rec-time').textContent = mm + ':' + ss + ' / 02:00';
      if (recSeconds >= 120 && recorder.state === 'recording') recorder.stop();
    }, 1000);
    setStatus('Gravando e enviando em pacotes…');
  });

  var btnPageFull = document.getElementById('pm-ban-page-full');
  if (btnPageFull) btnPageFull.addEventListener('click', function () {
    if (document.fullscreenElement) { document.exitFullscreen(); return; }
    if (document.documentElement.requestFullscreen) document.documentElement.requestFullscreen();
  });

  var fileInput = document.getElementById('pm-ban-file');
  if (fileInput) {
    fileInput.addEventListener('change', function () {
      if (fileInput.files[0]) uploadBlob(fileInput.files[0], fileInput.files[0].name);
    });
  }
})();

/* Bancada rápida: Ctrl+Enter (ou Cmd+Enter) envia laudo/anotação sem
   tirar a mão do teclado. */
document.addEventListener('keydown', function (ev) {
  if ((ev.ctrlKey || ev.metaKey) && ev.key === 'Enter') {
    var el = ev.target;
    var form = el && el.closest ? el.closest('form') : null;
    if (form && el.tagName === 'TEXTAREA') {
      ev.preventDefault();
      if (form.requestSubmit) form.requestSubmit(); else form.submit();
    }
  }
});

/* Anexos da OS (v1.0.14): clicar na miniatura abre ampliado sem sair
   do fluxo — imagem grande, vídeo reproduz, documento abre/baixa.
   O arquivo vem da rota bancada/anexo (sessão+permissão, via Painel). */
(function () {
  var dialog = document.getElementById('pm-ban-lightbox');
  if (!dialog) return;
  var media = document.getElementById('pm-ban-lightbox-media');
  var nome = document.getElementById('pm-ban-lightbox-nome');
  var abrir = document.getElementById('pm-ban-lightbox-abrir');
  var baixar = document.getElementById('pm-ban-lightbox-baixar');
  var fechar = document.getElementById('pm-ban-lightbox-fechar');
  function limpar() { media.innerHTML = ''; }
  function fecharDialog() { limpar(); if (dialog.open) dialog.close(); }
  document.querySelectorAll('[data-pm-anexo-url]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var url = btn.getAttribute('data-pm-anexo-url');
      var tipo = btn.getAttribute('data-pm-anexo-tipo');
      limpar();
      if (tipo === 'imagem') {
        var img = document.createElement('img');
        img.src = url;
        img.alt = btn.getAttribute('data-pm-anexo-nome') || 'Imagem anexada';
        media.appendChild(img);
      } else if (tipo === 'video') {
        var video = document.createElement('video');
        video.src = url;
        video.controls = true;
        video.autoplay = true;
        video.playsInline = true;
        media.appendChild(video);
      } else {
        var p = document.createElement('p');
        p.className = 'pm-ban-muted';
        p.textContent = 'Documento: use Abrir para ver no navegador ou Baixar para salvar.';
        media.appendChild(p);
      }
      nome.textContent = btn.getAttribute('data-pm-anexo-nome') || '';
      abrir.href = url;
      baixar.href = url + '?download=1';
      if (typeof dialog.showModal === 'function') dialog.showModal();
      else window.open(url, '_blank', 'noopener');
    });
  });
  fechar.addEventListener('click', fecharDialog);
  dialog.addEventListener('click', function (ev) { if (ev.target === dialog) fecharDialog(); });
  dialog.addEventListener('close', limpar);
})();

/* Lista enxuta (transversal): ultimos 10 registros resumidos; o resto
 * so aparece no "Mostrar mais" (+10 por toque). Detalhe continua ao
 * abrir o registro. Agrupa por pai (tbody/secao), respeita item
 * oculto por filtro/busca e reaplica quando a lista e redesenhada.
 * Sem style=/JS inline; impressao mostra tudo (CSS @media print). */
(function () {
  var LISTAS = [["#pm-bancada", ".pm-ban-os"], ["#pm-bancada-relatorios", "tbody tr"]];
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

/* Bancada: cronômetro gravado no Painel (sessão por OS/técnico),
   autosave do laudo, histórico de versões e pedido com vários itens. */
(function () {
  var wrap = document.getElementById('pm-bancada');
  if (!wrap) return;
  var osId = parseInt(wrap.getAttribute('data-os-id') || '0', 10);
  var csrfName = wrap.getAttribute('data-csrf-name') || '';
  var csrfHash = wrap.getAttribute('data-csrf-hash') || '';
  function post(url, dados) {
    var corpo = new URLSearchParams();
    corpo.set(csrfName, csrfHash);
    Object.keys(dados || {}).forEach(function (k) { corpo.set(k, dados[k]); });
    return fetch(url, { method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: corpo.toString() })
      .then(function (r) { return r.json(); });
  }
  function fmt(seg) {
    seg = Math.max(0, Math.floor(seg));
    return String(Math.floor(seg / 3600)).padStart(2, '0') + ':'
      + String(Math.floor((seg % 3600) / 60)).padStart(2, '0') + ':'
      + String(seg % 60).padStart(2, '0');
  }

  var cronoEl = document.getElementById('pm-ban-crono');
  var btnStart = document.getElementById('pm-ban-crono-start');
  var btnPause = document.getElementById('pm-ban-crono-pause');
  var cronoStatus = document.getElementById('pm-ban-crono-status');
  var urlCrono = wrap.getAttribute('data-url-cronometro');
  if (cronoEl && btnStart && urlCrono && osId) {
    var baseSeg = parseInt(wrap.getAttribute('data-crono-segundos') || '0', 10);
    var rodando = wrap.getAttribute('data-crono-aberta') === '1';
    var pausado = wrap.getAttribute('data-crono-pausada') === '1';
    var inicioLocal = Date.now();
    function desenha() {
      var seg = baseSeg + (rodando ? (Date.now() - inicioLocal) / 1000 : 0);
      cronoEl.textContent = fmt(seg);
      btnStart.disabled = rodando;
      btnStart.textContent = pausado ? 'Retomar serviço' : (baseSeg > 0 ? 'Retomar serviço' : 'Iniciar serviço');
      if (btnPause) btnPause.disabled = !rodando;
    }
    desenha();
    setInterval(desenha, 500);
    function acaoCrono(acao) {
      post(urlCrono, { os_id: osId, acao: acao }).then(function (r) {
        if (!r.ok) { if (cronoStatus) cronoStatus.textContent = r.error || 'Falha no cronômetro.'; return; }
        var d = r.data || {};
        baseSeg = parseInt(d.tempo_total_segundos || baseSeg, 10);
        rodando = !!d.rodando;
        pausado = !!d.pausado;
        inicioLocal = Date.now();
        if (cronoStatus) cronoStatus.textContent = rodando ? 'Contando (gravado).'
          : (pausado ? 'Pausado (gravado).' : 'Parado.');
        desenha();
      }).catch(function () { if (cronoStatus) cronoStatus.textContent = 'Sem conexão com o Painel.'; });
    }
    btnStart.addEventListener('click', function () { acaoCrono(pausado ? 'retomar' : 'iniciar'); });
    if (btnPause) btnPause.addEventListener('click', function () { acaoCrono('pausar'); });
  }

  // Autosave do laudo (debounce) + histórico de versões.
  var laudo = document.getElementById('pm-ban-laudo');
  var laudoStatus = document.getElementById('pm-ban-laudo-status');
  var urlLaudo = wrap.getAttribute('data-url-laudo');
  if (laudo && urlLaudo && osId) {
    var timer = null, ultimo = laudo.value;
    laudo.addEventListener('input', function () {
      clearTimeout(timer);
      if (laudoStatus) laudoStatus.textContent = 'Digitando…';
      timer = setTimeout(function () {
        if (laudo.value === ultimo) return;
        post(urlLaudo, { os_id: osId, laudo: laudo.value, autosave: 1 }).then(function (r) {
          if (r.ok) { ultimo = laudo.value; if (laudoStatus) laudoStatus.textContent = 'Laudo salvo automaticamente.'; }
          else if (laudoStatus) laudoStatus.textContent = r.error || 'Autosave falhou — salve pelo botão.';
        }).catch(function () { if (laudoStatus) laudoStatus.textContent = 'Autosave sem conexão — salve pelo botão.'; });
      }, 2500);
    });
  }
  var btnHist = document.getElementById('pm-ban-laudo-historico-btn');
  var histBox = document.getElementById('pm-ban-laudo-historico');
  if (btnHist && histBox) {
    btnHist.addEventListener('click', function () {
      fetch(wrap.getAttribute('data-url-laudo-historico'), { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (r) {
          var versoes = (r.data && r.data.versoes) || [];
          if (!versoes.length) { histBox.textContent = 'Sem versões anteriores do laudo.'; return; }
          histBox.innerHTML = '';
          versoes.forEach(function (v) {
            var div = document.createElement('div');
            div.textContent = (v.criado_em || '') + ' · ' + (v.usuario_nome || '') + ' — '
              + String(v.laudo || '').slice(0, 200);
            histBox.appendChild(div);
          });
        })
        .catch(function () { histBox.textContent = 'Falha ao buscar versões.'; });
    });
  }

  // Pedido da OS: vários itens + busca de produto com estoque.
  var btnAdd = document.getElementById('pm-ban-pedido-add');
  var itensBox = document.getElementById('pm-ban-pedido-itens');
  if (btnAdd && itensBox) {
    btnAdd.addEventListener('click', function () {
      var modelo = itensBox.querySelector('.pm-ban-pedido-item');
      if (!modelo) return;
      var novo = modelo.cloneNode(true);
      novo.querySelectorAll('input').forEach(function (i) {
        i.value = i.type === 'number' ? (i.name.indexOf('quantidade') >= 0 ? '1' : '0') : '';
      });
      itensBox.appendChild(novo);
    });
  }
  var busca = document.getElementById('pm-ban-pedido-busca');
  var resultados = document.getElementById('pm-ban-pedido-resultados');
  var urlProdutos = wrap.getAttribute('data-url-produtos');
  if (busca && resultados && urlProdutos) {
    var timerBusca = null;
    busca.addEventListener('input', function () {
      clearTimeout(timerBusca);
      timerBusca = setTimeout(function () {
        var termo = busca.value.trim();
        if (termo.length < 2) { resultados.innerHTML = ''; return; }
        fetch(urlProdutos + '?busca=' + encodeURIComponent(termo), { credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (r) {
            resultados.innerHTML = '';
            (r.produtos || []).forEach(function (pr) {
              var b = document.createElement('button');
              b.type = 'button';
              b.className = 'pm-ban-btn pm-ban-btn-outline';
              b.textContent = pr.descricao + (pr.estoque !== null && pr.estoque !== undefined
                ? ' (estoque ' + pr.estoque + (pr.estoque <= 0 ? ' — SEM ESTOQUE' : '') + ')' : '');
              b.addEventListener('click', function () {
                var item = itensBox.querySelector('.pm-ban-pedido-item:last-child');
                if (!item) return;
                var desc = item.querySelector('input[name="item_descricao[]"]');
                if (desc && desc.value.trim() !== '' && btnAdd) { btnAdd.click(); item = itensBox.querySelector('.pm-ban-pedido-item:last-child'); }
                item.querySelector('input[name="item_produto_id[]"]').value = pr.id;
                item.querySelector('input[name="item_descricao[]"]').value = pr.descricao;
                item.querySelector('input[name="item_preco[]"]').value = pr.preco_venda || 0;
                item.querySelector('input[name="item_custo[]"]').value = pr.preco_custo || 0;
                resultados.innerHTML = '';
                busca.value = '';
              });
              resultados.appendChild(b);
            });
          })
          .catch(function () { resultados.textContent = 'Busca indisponível.'; });
      }, 350);
    });
  }
})();
