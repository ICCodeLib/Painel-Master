// PDV / Frente de Caixa — service worker do caixa direto (v1.1.0).
// Servido pela rota pdv/sw do controller (escopo pdv/, controla
// pdv/caixa); as URLs abaixo são injetadas pelo controller na
// instalação (__PM_PDV_*__). Objetivo: abrir o caixa direto OFFLINE
// após o primeiro acesso online (login + cache). Só shell e assets
// estáticos entram em cache — NUNCA respostas ajax (dados/vendas):
// ajax é rede ou falha, e a fila offline (IndexedDB) cuida do resto.
'use strict';

var VERSAO = '__PM_PDV_VERSAO__';
var CACHE = 'pm-pdv-caixa-' + VERSAO;
var CAIXA_URL = '__PM_PDV_CAIXA_URL__';
var ASSETS = ['__PM_PDV_JS_URL__', '__PM_PDV_CSS_URL__'];

self.addEventListener('install', function (ev) {
  ev.waitUntil(
    caches.open(CACHE).then(function (cache) {
      // Tolerante a falha: um asset faltando não mata o SW.
      var tarefas = ASSETS.map(function (url) {
        return cache.add(new Request(url, { credentials: 'include' })).catch(function () {});
      });
      tarefas.push(
        fetch(CAIXA_URL, { credentials: 'include' }).then(function (resp) {
          // Sessão expirada redireciona p/ o login: não cacheia login
          // como se fosse o shell do caixa.
          if (resp && resp.ok && resp.url.indexOf('/pdv/caixa') >= 0) {
            return cache.put(CAIXA_URL, resp.clone());
          }
        }).catch(function () {})
      );
      return Promise.all(tarefas);
    }).then(function () { return self.skipWaiting(); })
  );
});

self.addEventListener('activate', function (ev) {
  ev.waitUntil(
    caches.keys().then(function (nomes) {
      return Promise.all(nomes.map(function (nome) {
        if (nome.indexOf('pm-pdv-caixa-') === 0 && nome !== CACHE) return caches.delete(nome);
        return null;
      }));
    }).then(function () { return self.clients.claim(); })
  );
});

function ehAjax(url) {
  return url.pathname.indexOf('/ajax_') >= 0 || url.search.indexOf('api=modulos') >= 0;
}
function ehAsset(url) {
  return /\.(js|css|png|jpg|jpeg|svg|ico|woff2?)$/.test(url.pathname);
}

self.addEventListener('fetch', function (ev) {
  var req = ev.request;
  if (req.method !== 'GET') return; // POST (venda/sync): rede ou fila
  var url;
  try { url = new URL(req.url); } catch (e) { return; }
  if (url.origin !== self.location.origin || ehAjax(url)) return;

  // Navegação p/ o caixa direto: rede primeiro (estado/CSRF frescos),
  // cache como reserva offline; toda abertura online renova o shell.
  if (req.mode === 'navigate') {
    ev.respondWith(
      fetch(req).then(function (resp) {
        if (resp && resp.ok && url.pathname.indexOf('/pdv/caixa') >= 0 &&
            resp.url.indexOf('/pdv/caixa') >= 0) {
          var copia = resp.clone();
          caches.open(CACHE).then(function (cache) { cache.put(CAIXA_URL, copia); });
        }
        return resp;
      }).catch(function () {
        if (url.pathname.indexOf('/pdv/caixa') < 0) {
          return new Response('Offline: esta tela exige conexão.', { status: 503 });
        }
        return caches.match(CAIXA_URL).then(function (cached) {
          if (cached) return cached;
          return new Response(
            '<!DOCTYPE html><html lang="pt-br"><meta charset="utf-8">' +
            '<title>PDV offline</title><style>body{font-family:system-ui,sans-serif;padding:24px}</style><body>' +
            '<h1>Caixa ainda não preparado para offline</h1>' +
            '<p>O primeiro acesso ao caixa direto precisa ser <strong>online</strong> ' +
            '(login + download do cache). Conecte-se, abra o caixa uma vez e tente de novo.</p>',
            { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } });
        });
      })
    );
    return;
  }

  // Assets estáticos: cache primeiro, rede atualiza em segundo plano.
  if (ehAsset(url)) {
    ev.respondWith(
      caches.match(req).then(function (cached) {
        var rede = fetch(req).then(function (resp) {
          if (resp && resp.ok) {
            var copia = resp.clone();
            caches.open(CACHE).then(function (cache) { cache.put(req, copia); });
          }
          return resp;
        }).catch(function () { return cached; });
        return cached || rede;
      })
    );
  }
});
