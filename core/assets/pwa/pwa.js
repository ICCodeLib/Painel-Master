// PAINEL Master — PWA com identidade própria na subpasta do Painel,
// distinta do app da base instalado na raiz do mesmo domínio.
// A captura do beforeinstallprompt, o registro do SW e o diagnóstico
// acontecem cedo, inline no <head> (painelPwaHeadHtml() em lib.php);
// este arquivo é só reforço/documentação e não é incluído nas telas.
(function () {
  if (!('serviceWorker' in navigator)) return;
  var base = window.location.pathname.replace(/[^/]*$/, '');
  navigator.serviceWorker
    .register(base + 'index.php?pwa=sw', { scope: base, updateViaCache: 'none' })
    .catch(function (err) {
      console.warn('[Painel Master PWA] Falha ao registrar o service worker:', err);
    });
})();
