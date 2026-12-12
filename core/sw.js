// PAINEL Master — service worker estático (reserva; o <head> registra o SW
// servido pelo PHP em index.php?pwa=sw, mesmo comportamento). Escopo = pasta
// do Painel, distinto do SW da base na raiz. Cache só de ícones/offline;
// páginas/dados sempre da rede. Precache tolerante: asset que falhar não
// impede o SW de instalar e controlar a página.
// Sem versão do produto hardcoded aqui (fonte única: version.txt): o SW
// servido pelo PHP (index.php?pwa=sw) carimba o cache com a versão; esta
// reserva usa nome fixo e revalida os ícones em segundo plano abaixo.
const CACHE = 'pm-pwa-cache';
const OFFLINE = './offline.html';
const PRECACHE = ['./assets/pwa/icon-192.png', './assets/pwa/icon-512.png', './assets/pwa/icon-maskable-512.png', OFFLINE];
self.addEventListener('install', (e) => {
  e.waitUntil(
    caches.open(CACHE)
      .then((c) => Promise.allSettled(PRECACHE.map((u) => c.add(u))))
      .then(() => self.skipWaiting())
  );
});
self.addEventListener('activate', (e) => {
  e.waitUntil(
    caches.keys()
      .then((ks) => Promise.all(ks.filter((k) => k.startsWith('pm-pwa-') && k !== CACHE).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});
self.addEventListener('fetch', (e) => {
  const req = e.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;
  if (url.pathname.includes('/assets/pwa/')) {
    // Cache-first com revalidação: ícone novo entra sem trocar o nome
    // do cache (não há versão carimbada neste arquivo estático).
    e.respondWith(caches.open(CACHE).then(async (c) => {
      const hit = await c.match(req);
      const net = fetch(req).then((res) => { if (res.ok) c.put(req, res.clone()); return res; }).catch(() => hit);
      return hit || net;
    }));
    return;
  }
  if (req.mode === 'navigate') {
    e.respondWith(fetch(req).catch(() => caches.match(OFFLINE)));
  }
});
