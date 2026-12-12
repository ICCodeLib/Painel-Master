'use strict';
/* Site público v1.0.1 — carrossel e envio do orçamento.
 * O formulário posta para esta mesma página (?acao=orcamento), que
 * repassa ao Painel (api=site&route=orcamento) no servidor — assim
 * funciona em qualquer domínio, sem depender de CORS. */
(function () {
  var carrossel = document.querySelector('.site-carrossel');
  if (carrossel && carrossel.children.length > 1 &&
      !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    var atual = 0;
    setInterval(function () {
      atual = (atual + 1) % carrossel.children.length;
      carrossel.scrollTo({ left: carrossel.children[atual].offsetLeft - 18,
        behavior: 'smooth' });
    }, 4500);
  }

  /* Galeria: tocar amplia, setas/teclado navega. */
  var fotos = Array.prototype.slice.call(
    document.querySelectorAll('#site-galeria figure'));
  var lb = document.getElementById('site-lightbox');
  if (fotos.length && lb) {
    var fotoAtual = 0;
    var lbImg = lb.querySelector('img');
    var lbCap = lb.querySelector('figcaption');
    function mostrarFoto(n) {
      fotoAtual = (n + fotos.length) % fotos.length;
      var im = fotos[fotoAtual].querySelector('img');
      var fc = fotos[fotoAtual].querySelector('figcaption');
      lbImg.src = im.src; lbImg.alt = im.alt;
      lbCap.textContent = fc ? fc.textContent : '';
    }
    function fecharFoto() {
      lb.classList.remove('aberto');
      document.body.style.overflow = '';
    }
    fotos.forEach(function (f, i) {
      f.addEventListener('click', function () {
        mostrarFoto(i);
        lb.classList.add('aberto');
        document.body.style.overflow = 'hidden';
      });
    });
    lb.querySelector('.fechar').addEventListener('click', fecharFoto);
    lb.querySelector('.ant').addEventListener('click', function () { mostrarFoto(fotoAtual - 1); });
    lb.querySelector('.prox').addEventListener('click', function () { mostrarFoto(fotoAtual + 1); });
    lb.addEventListener('click', function (e) { if (e.target === lb) fecharFoto(); });
    document.addEventListener('keydown', function (e) {
      if (!lb.classList.contains('aberto')) return;
      if (e.key === 'Escape') fecharFoto();
      if (e.key === 'ArrowLeft') mostrarFoto(fotoAtual - 1);
      if (e.key === 'ArrowRight') mostrarFoto(fotoAtual + 1);
    });
  }

  /* Entrada suave das seções ao rolar (leve; sem JS, tudo visível). */
  var revelar = document.querySelectorAll('.site-revelar');
  if ('IntersectionObserver' in window &&
      !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    document.documentElement.classList.add('site-anim');
    var obs = new IntersectionObserver(function (entradas) {
      entradas.forEach(function (e) {
        if (e.isIntersecting) { e.target.classList.add('visivel'); obs.unobserve(e.target); }
      });
    }, { threshold: 0.12 });
    revelar.forEach(function (el) { obs.observe(el); });
  }

  var form = document.getElementById('site-form-orcamento');
  if (!form) return;
  form.addEventListener('submit', function (ev) {
    ev.preventDefault();
    var msg = document.getElementById('site-form-msg');
    var btn = form.querySelector('button[type=submit]');
    btn.disabled = true;
    msg.className = 'site-form-msg';
    msg.textContent = 'Enviando…';
    fetch(form.action, { method: 'POST', body: new FormData(form), headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j.ok) throw new Error(j.error || 'Não deu para enviar. Chame no WhatsApp.');
        msg.className = 'site-form-msg ok';
        msg.textContent = 'Recebido! A gente te responde em breve.' +
          (j.protocolo ? ' Protocolo nº ' + j.protocolo + '.' : '');
        form.reset();
      })
      .catch(function (e) {
        msg.className = 'site-form-msg erro';
        msg.textContent = e.message;
      })
      .then(function () { btn.disabled = false; });
  });
})();
