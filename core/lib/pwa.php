<?php
declare(strict_types=1);

/**
 * PAINEL Master — domínio: pwa
 * PWA do Painel (manifest, service worker, offline, ícones, head HTML).
 *
 * Extraído do lib.php monolítico na geração 1.6.25m, sem mudança de
 * comportamento (blocos movidos inteiros; ver
 * docs/INVENTARIO-LIB-1.6.25M.md). Carregado pelo lib.php via
 * require_once — não acessar diretamente nem incluir por fora.
 * Licença: MIT
 */


// ============================================================================
// PWA do Painel Master (app instalável distinto do app da base na raiz)
// ----------------------------------------------------------------------------
// Mesmo padrão que funciona na base (MapOS): manifest e service worker são
// servidos pelo PHP (index.php?pwa=manifest|sw|offline), com content-type e
// headers explícitos, sem depender de mime/.htaccess da hospedagem nem de
// arquivo estático ter chegado no ZIP. Identidade = pasta do Painel
// (ex.: /app/): id/start_url/scope absolutos, SEM query, distintos da base
// (raiz /). Ver docs/PWA-PAINEL.md.
// ============================================================================

/** Pasta pública do Painel com barra no fim: "/" ou "/app/". */
function painelPwaBasePath(): string {
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $dir = dirname($script);
    if ($dir === '.' || $dir === '') {
        $dir = '/';
    }
    if (!str_starts_with($dir, '/')) {
        $dir = '/' . $dir;
    }
    return rtrim($dir, '/') . '/';
}

/** Web App Manifest do Painel para a pasta informada ("/" ou "/app/"). */
function painelPwaManifest(string $basePath): array {
    return [
        'id' => $basePath,
        'name' => 'PAINEL Master',
        'short_name' => 'Painel Master',
        'description' => 'Painel Master',
        'lang' => 'pt-BR',
        'dir' => 'ltr',
        'start_url' => $basePath,
        'scope' => $basePath,
        'display' => 'standalone',
        'background_color' => '#151921',
        'theme_color' => '#1b5e3f',
        'categories' => ['business', 'productivity'],
        'icons' => [
            ['src' => $basePath . 'index.php?pwa=icon-192', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => $basePath . 'index.php?pwa=icon-512', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => $basePath . 'index.php?pwa=icon-maskable-512', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
        ],
    ];
}

/**
 * Código do service worker do Painel. A versão do Core entra no nome do
 * cache (e no texto), então atualizar o Core troca o SW no aparelho.
 * Precache tolerante: nenhum asset é obrigatório — se um ícone/offline
 * falhar, o SW ainda instala e controla a página (sem isso o Chrome não
 * libera o beforeinstallprompt). Cache só de ícones/offline; páginas e
 * dados sempre da rede.
 */
function painelPwaServiceWorkerJs(string $basePath): string {
    $cache = 'pm-pwa-v3-' . PAINEL_MASTER_VERSION;
    $offline = $basePath . 'index.php?pwa=offline';
    $precache = [
        $offline,
        $basePath . 'index.php?pwa=icon-192',
        $basePath . 'index.php?pwa=icon-512',
        $basePath . 'index.php?pwa=icon-maskable-512',
    ];
    $js = <<<'JS'
// PAINEL Master — service worker (escopo = pasta do Painel, distinto do SW da base na raiz).
const CACHE = __CACHE__;
const OFFLINE = __OFFLINE__;
const PRECACHE = __PRECACHE__;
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
  if (url.pathname.includes('/assets/pwa/') || url.search.includes('pwa=icon')) {
    e.respondWith(caches.match(req).then((hit) => hit || fetch(req)));
    return;
  }
  if (req.mode === 'navigate') {
    e.respondWith(fetch(req).catch(() => caches.match(OFFLINE)));
  }
});
JS;
    return strtr($js, [
        '__CACHE__' => json_encode($cache),
        '__OFFLINE__' => json_encode($offline, JSON_UNESCAPED_SLASHES),
        '__PRECACHE__' => json_encode($precache, JSON_UNESCAPED_SLASHES),
    ]) . "\n";
}

/** Página offline do Painel (arquivo offline.html, com reserva embutida). */
function painelPwaOfflineHtml(): string {
    $file = dirname(__DIR__) . '/offline.html';
    if (is_file($file)) {
        $html = (string)file_get_contents($file);
        if (trim($html) !== '') {
            return $html;
        }
    }
    return '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>Sem conexão — PAINEL Master</title></head><body>'
        . '<h1>Sem conexão</h1><p>O Painel Master precisa de internet para funcionar.</p>'
        . '</body></html>';
}


/**
 * Ícone do PWA servido pelo PHP (index.php?pwa=icon-192|icon-512|
 * icon-maskable-512): hospedagem que não serve assets/ (mesmo caso da
 * pasta api/) não quebra mais a instalabilidade. Lê o arquivo se
 * existir; senão usa a cópia embutida (base64) — nunca 404.
 */
function painelPwaIconPng(string $name): ?string {
    $embedded = [
        'icon-192' => 'iVBORw0KGgoAAAANSUhEUgAAAMAAAADACAIAAADdvvtQAAADbklEQVR4nO3dsY0TWxSAYe8TEslLXwQF0AVUAg3RBJ2Q0QIFkFEBGYGl1Qp7La9/MffM8/eFm3h09M/x9QYzD28+vj/Arf5ZfQHsm4BIBEQiIBIBkQiIREAkAiIREImASAREIiASAZEIiERAJAIiERCJgEgERCIgEgGRCIhEQCQCIhEQiYBIBEQiIBIBkQiIREAkAiIREImASAREIiASAZG8Wn0BL/Pjy9fVl7CFt58+rL6Eaz3Mf8zvnUTznOExjQ7oztN5amxGQwOSzlkDM5p4iFbPcwZOZtYGGjigmeasokEBXVPPnMH9VTsaxZSALo9syLC2N38sIwK6MKYJM1pu8nzWH6InT2eIC3NYfmoc+p9o6fzhOJDluZxavIHOTkQ9zzk7mbVVrQxIPTeY1tD6MxC7tiwg6+dmo5bQoA2knuvNmdWagAb+mvgfWDLVKRtozi21F0MmNiUgdkpAJAsCOv2qHrKNd+d0btsfg2wgEgGRCIhEQCQCIhEQiYBIBEQiIBIBkQiIREAkAiIREImASAREIiASAZEIiERAJAIiERCJgEgERCIgEgGRCIhEQCQCIhEQiYBIFrwr4/t/vzb+xLvy7ufrLT/OBiIREImASAREIiASAZEIiERAJAIiERCJgEgERLLgtd//fv72x1+8bOVmZ96usu0wbSASAZEIiERAJAIiERCJgEgERCIgEgGRCIhEQCQCIhEQiYBIBEQiIBIBkQiIREAkAiIREImASAREIiASAZEIiERAJAIiERCJgEgWBHT6NKAzD7nhCqdz2/5JSzYQiYBIpgTkW+ylhkxsTUAeivg3LJnqlA10GHNL7cKcWS0L6OztMmcuk52d0qqlPmgDsUcrA7KEbjBq/RyWbyANvci0eg5LnlR/jeOk/Fh7NPamWn8GulDJ2Klt7MIclt9jD28+vl97BUeXW1k+plXmj2VKQIfr9s2EkW1gR6MYFNDBd9bVhtRzmBbQkYwumJPO0fpD9KlpM5pj4GQmbqBHVtGjgekcjQ7o6M4zGpvO0Q4CeupOYhoezVM7C4hpJh6i2REBkQiIREAkAiIREImASAREIiASAZEIiERAJAIiERCJgEgERCIgEgGRCIhEQCQCIhEQiYBIBEQiIBIBkQiIREAkAiIREImASAREIiASAZEIiERAJL8BxWuurqydB9wAAAAASUVORK5CYII=',
        'icon-512' => 'iVBORw0KGgoAAAANSUhEUgAAAgAAAAIACAIAAAB7GkOtAAAKVklEQVR4nO3dvbEWxxZAUVBRJUeurEsAygIigYSUBJngKQUFgKcI5Mm4DgVXFN/8dffstWy9qjHO6T09fLfe66cP714B0PPL6AcAYAwBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIgSAIAoAQCIEgCAqDejH4ATffn0efQjcAdvP74f/Qic4vXTh3ejn4FjOO65jCTcgwCszaHPcGKwLgFYknOfCSnBcgRgJc59lqAEqxCANTj6WY4MzE8Apubc5waUYFoCMClHPzcjAxPyh2AzcvpzP6Z6Qm4Ac7Ek3J6rwDwEYBaOflJkYAY+AU3B6U+NmZ+BAIxnE2gy+cP5BDSSBYBXPgeN4wYwjNMfntmFUQRgDBMPX7MRQ/gENMCVs+5yzU7G9cYE4GqnrpP94QJm+DYE4DrnrY2dYQgjvToBuMgZq2JJmITxXpT/T+Al2Q2m8jyQ/iF3OW4AVzhwMRz9TM60L0QATnfUPlgGFmLslyAA5zpkDewAizL/k/OHYCcy/cQdMr3+aeE8AnAWpz+80oC5+RXQpBz93IbfCE3LDeAUO2fd6c/97Jxq/TiDABzP6Q8v0oDZCMDBnP7wAxowFQGYiNOfAnM+DwE40p7XE1tBx55pdwk4kABMwelPjZmfgQAcZvOLiU2gafPkuwQcRQCO4fSHDTRgLAEAiBKAA3j9h81cAgYSgGGc/vDMLowiAGOYePiajRhCAPZyD4VRbN9OAjCAlx34nr24ngDs4gUExrKDewjA1bzmwP+xHRcTAIAoAdhuw93TCw782IYd8RVoMwEAiBKA63j9h59hUy4jABu5dcI87OM2AgAQJQAXcauFn2dfriEAAFECsIUPjjAbW7mBAFzBfRYeZWsuIAAAUQIAECUAAFECABAlAA/zYwOYk918lACczo8ZYBu7czYBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIgSAIAoAQCIEgCAKAEAiBIAgCgBAIh6/fTh3ehnWMzfv/87+hGAl/3xz6+jH2ElbgAAUQIAECUAAFECABAlAABRAgAQJQAAUQIAECUAAFECABAlAABRAgAQJQAAUQIAECUAAFECABAlAABRAgAQJQAAUQIAECUAAFECABAlAABRAgAQJQAAUQIAECUAAFECABAlAABRAgAQJQAAUQIAEPVm9AOs57c//3rov3/78f05DwL39+XT58f+B9btEW4AAFECABAlAABRAgAQJQAAUQIAECUAAFECABAlAABRAgAQJQAAUQIAECUAAFECABAlAABRAgAQJQAAUQIAECUAAFECABAlAABRAgAQJQAAUQIAECUAAFECABAlAABRAgAQJQAAUQIAECUAAFECABAlAABRAgAQJQAAUQIAECUAAFECABAlAABRAgAQJQAAUQIAECUAAFECABAlAABRAgAQJQAAUQIAECUAAFECABAlAABRAgAQJQAAUQIAECUAAFECABAlAABRAgAQJQAAUQIAECUAAFECABAlAABRAgAQJQAAUQIAECUAAFECABAlAABRAgAQJQAAUQIAECUAAFECABAlAABRAgAQJQAAUQIAECUAAFECcLovnz6PfgRYkt05mwA87O3H96MfAXiB3XyUAABECQBAlAAARAkAQJQAXMGPGeBRtuYCArCFHxvAbGzlBgIAECUAF3GfhZ9nX64hAABRArCRD44wD/u4jQBcx60WfoZNuYwAAEQJwHYbbp1ebeDHNuyI7z+bCQBAlABczSUA/o/tuJgA7OLuCWPZwT0EYACvOfA9e3E9AdjLCwiMYvt2EoAxvOzA12zEEAIwjImHZ3ZhFAE4wOZ7qLmHzVvg+89+AgAQJQDHcAmADbz+jyUAh9EAeIjTfzgBmIIGUGPmZyAAR9rzYmIf6Ngz7V7/DyQAE9EACsz5PATgYDtfT+wG97Zzwr3+H0sAjqcB8CKn/2wE4BQaAN9w+k/ozegH4GXP22LouQEvNNNyAzjLIWe3zWF1h8ywN6GTCMCJNIA4p//kXj99eDf6GW7uqBPcGrAQY78EAbjCgW/x9oHJmfaFCMBFjv2SYzGYkCFfjl8BLclvhJiKf6lalBvAdc5bEiVgCCO9OgG42qnvStaGC5jh2xCAAa68L1sndjKuNyYAY/hmCt9w+l/PH4KNYdbhazZiCAEYxsTDM7swik9A4/kcRJajfyw3gPHsAE0mfzgBmIJNoMbMz8AnoLn4HMTtOfrnIQAzkgFuydE/G5+AZmRPuB9TPSE3gKm5CnADjv5pCcAalIDlOPfnJwArkQGW4OhfhQAsSQmYkHN/OQKwNiVgOOf+ugTgPsSAyzj070EA7kwSOITj/q4EACDKH4IBRAkAQJQAAEQJAECUAABECQBAlAAARAkAQJQAAEQJAECUAABECQBAlAAARAkAQJQAAEQJAECUAABECQBAlAAARAkAQJQAAEQJAECUAABECQBAlAAARAkAQJQAAEQJAECUAABECQBAlAAARAkAQJQAAEQJAECUAABECQBAlAAARAkAQJQAAEQJAECUAABECQBAlAAARAkAQJQAAEQJAECUAABECQBAlAAARAkAQJQAAEQJAECUAABECQBAlAAARAkAQJQAAEQJAECUAABECQBAlAAARAkAQJQAAEQJAECUAABECQBAlAAARAkAQJQAAEQJAECUAABECQBAlAAARAkAQJQAAEQJAECUAABECQBAlAAARAkAQJQAAEQJAECUAABECQBAlAAARAkAQJQAAEQJAECUAABECQBAlAAARAkAQJQAAEQJAECUAABECQBAlAAARAkAQJQAAEQJAEDUfwziuI3h2cHDAAAAAElFTkSuQmCC',
        'icon-maskable-512' => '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AAAQAAAAAQAAEAAAAAEAABAAAAABAAAQAAAAAQAAEAAAAAEAABAAAAABAAAQAAAAAQAAEAAAAAEAABAAAAABAAAQAAAAAQAAAgAAIAAAAAIAACAAAAACAAAgAAAAAgAAIAAAAAIAACAAAAACAAAgAAAAAgAAIAAAAAIAACAAAAACAAAgAAAAAgAAIAAAAAIAACAAAAACAAAEgE0AAAQAAEAAAAAEAABAAAAABAAAQAAAAAQAAEAAAAAEAABAAAAABAAAQAAAAAQAAEAAAAAEAABAAAAABAAAQAAAAAQAAEAAAAAEAABAAAAABAAACAAAgAAAAAgAAIAAAAAIAACAAAAACAAAgAAAAAgAAIAAAAAIAACAAAAACAAAgAAAAAgAAIAAAAAIAACAAAAACAAAgAAAAAgAAIAAAAAIAAAQAAAAAQAAEAAAAAEAABAAAAABAAAQAAAAAQAAEAAAAAEAABAAAAABAAAQAAAAAQAAEAAAAAEAABAAAAABAAAQAAAAAQAAEAAAAAEAABAAAAABAAACAAAgAAAAAgAAIAAAAAIAACAAAAACAAAgAAAAAgAAIAAAgEryv4eEYKGdP2tJAAAAAElFTkSuQmCC',
    ];
    if (!isset($embedded[$name])) return null;
    $file = dirname(__DIR__) . '/assets/pwa/' . $name . '.png';
    if (is_file($file)) {
        $bytes = (string)file_get_contents($file);
        if (str_starts_with($bytes, "\x89PNG")) return $bytes;
    }
    $bytes = base64_decode($embedded[$name], true);
    return $bytes === false ? null : $bytes;
}

/**
 * Rotas públicas do PWA (index.php?pwa=manifest|sw|offline), atendidas
 * antes de sessão/banco: o navegador busca manifest e SW sem login.
 * Nada aqui lê ou devolve dados do usuário.
 */
function painelPwaHandleRequest(string $what): void {
    $basePath = painelPwaBasePath();
    if (!headers_sent()) {
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-cache');
    }
    if ($what === 'manifest') {
        if (!headers_sent()) {
            header('Content-Type: application/manifest+json; charset=utf-8');
        }
        echo json_encode(painelPwaManifest($basePath), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return;
    }
    if ($what === 'sw') {
        if (!headers_sent()) {
            header('Content-Type: text/javascript; charset=utf-8');
            // O script mora em index.php; o header autoriza controlar a pasta toda.
            header('Service-Worker-Allowed: ' . $basePath);
        }
        echo painelPwaServiceWorkerJs($basePath);
        return;
    }
    if (str_starts_with($what, 'icon-')) {
        $png = painelPwaIconPng($what);
        if ($png !== null) {
            if (!headers_sent()) {
                header('Content-Type: image/png');
                header('Content-Length: ' . strlen($png));
                header('Cache-Control: public, max-age=86400');
            }
            echo $png;
            return;
        }
    }
    if ($what === 'offline') {
        if (!headers_sent()) {
            header('Content-Type: text/html; charset=utf-8');
        }
        echo painelPwaOfflineHtml();
        return;
    }
    if (!headers_sent()) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo 'PWA: recurso não encontrado.';
}

/**
 * Tags + script do PWA para o <head> (login e página logada): manifest,
 * captura cedo do beforeinstallprompt, registro do SW com escopo absoluto
 * da pasta e diagnóstico visível (window.__pmPwaDiag + linha discreta
 * #pm-install-status sob o botão). Erro de registro/manifest nunca é
 * engolido em silêncio: vai para o diagnóstico e para o console.
 */
function painelPwaHeadHtml(): string {
    $basePath = painelPwaBasePath();
    $cfg = json_encode([
        'manifest' => $basePath . 'index.php?pwa=manifest',
        'sw' => $basePath . 'index.php?pwa=sw',
        'scope' => $basePath,
    ], JSON_UNESCAPED_SLASHES);
    $icon192 = h($basePath . 'index.php?pwa=icon-192');
    $manifestUrl = h($basePath . 'index.php?pwa=manifest');
    return <<<HTML
  <link rel="manifest" href="{$manifestUrl}" />
  <meta name="theme-color" content="#1b5e3f" />
  <link rel="icon" type="image/png" sizes="192x192" href="{$icon192}" />
  <link rel="apple-touch-icon" href="{$icon192}" />
  <meta name="mobile-web-app-capable" content="yes" />
  <meta name="apple-mobile-web-app-capable" content="yes" />
  <meta name="apple-mobile-web-app-title" content="Painel Master" />
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent" />
  <script>
  // PWA do Painel: identidade própria na subpasta, distinta do app da base (raiz).
  (function () {
    var cfg = {$cfg};
    var diag = window.__pmPwaDiag = {
      scope: cfg.scope, manifestUrl: cfg.manifest, swUrl: cfg.sw,
      secureContext: !!window.isSecureContext,
      swSupported: 'serviceWorker' in navigator,
      standalone: !!(window.matchMedia && window.matchMedia('(display-mode: standalone)').matches),
      promptCaptured: false, installed: false, userChoice: null,
      registrationScope: null, controller: null, controllerIsPainel: false,
      swError: null, manifestOk: null, manifestError: null, manifestStatus: null,
      manifest: null, iconsOk: null, iconFailures: []
    };
    window.__pmInstallPrompt = null;
    function status(txt) {
      var el = document.getElementById('pm-install-status');
      if (el) el.textContent = txt;
    }
    function refresh() {
      var c = diag.swSupported ? navigator.serviceWorker.controller : null;
      diag.controller = c ? c.scriptURL : null;
      diag.controllerIsPainel = !!(c && (c.scriptURL.indexOf('pwa=sw') !== -1 || /\\/sw\\.js(\\?|$)/.test(c.scriptURL)));
      if (diag.standalone || diag.installed) status('App já instalado neste aparelho.');
      else if (window.__pmInstallPrompt) status('Pronto: toque em Instalar app.');
      else if (!diag.secureContext) status('Instalação exige HTTPS.');
      else if (!diag.swSupported) status('Navegador sem instalação por botão.');
      else if (diag.swError) status('Instalação indisponível: erro no service worker (toque em Instalar app para detalhes).');
      else if (diag.manifestOk === false) status('Instalação indisponível: manifest não validou (toque em Instalar app para detalhes).');
      else if (diag.registrationScope && !diag.controllerIsPainel) status('App em preparação: recarregue a página para ativar a instalação.');
      else status('Aguardando o navegador liberar a instalação…');
    }
    window.addEventListener('beforeinstallprompt', function (e) {
      e.preventDefault();
      window.__pmInstallPrompt = e;
      diag.promptCaptured = true;
      refresh();
    });
    window.addEventListener('appinstalled', function () {
      window.__pmInstallPrompt = null;
      diag.installed = true;
      refresh();
    });
    if (diag.swSupported) {
      navigator.serviceWorker.addEventListener('controllerchange', refresh);
      navigator.serviceWorker.register(cfg.sw, { scope: cfg.scope, updateViaCache: 'none' })
        .then(function (reg) {
          diag.registrationScope = reg.scope;
          if (reg.update) reg.update().catch(function () {});
          return navigator.serviceWorker.ready;
        })
        .then(function (reg) { diag.registrationScope = reg.scope; refresh(); })
        .catch(function (err) {
          diag.swError = (err && err.name ? err.name + ': ' : '') + (err && err.message ? err.message : String(err));
          console.warn('[Painel Master PWA] Falha ao registrar o service worker:', err);
          refresh();
        });
    }
    function checkManifest() {
      return fetch(cfg.manifest, { credentials: 'same-origin' }).then(function (r) {
        diag.manifestStatus = r.status;
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
      }).then(function (m) {
        var sizes = (m.icons || []).map(function (i) { return i.sizes || ''; }).join(' ');
        diag.manifest = {
          name: m.name || m.short_name || null, id: m.id || null,
          start_url: m.start_url || null, scope: m.scope || null,
          icons: (m.icons || []).length
        };
        diag.manifestOk = !!(diag.manifest.name && m.start_url && /192x192/.test(sizes) && /512x512/.test(sizes));
        if (!diag.manifestOk) diag.manifestError = 'Manifest sem nome/start_url/ícones 192+512.';
        return Promise.all((m.icons || []).map(function (i) {
          var u = new URL(i.src, window.location.href).href;
          return fetch(u).then(function (r) { if (!r.ok) diag.iconFailures.push(u + ' → HTTP ' + r.status); return r.ok; })
            .catch(function (e) { diag.iconFailures.push(u + ' → ' + e.message); return false; });
        })).then(function (oks) {
          diag.iconsOk = oks.length > 0 && oks.every(Boolean);
          if (!diag.iconsOk) { diag.manifestOk = false; diag.manifestError = 'Ícone do manifest inacessível: ' + diag.iconFailures.join('; '); }
          refresh();
          return diag;
        });
      }).catch(function (err) {
        diag.manifestOk = false;
        diag.manifestError = String((err && err.message) || err);
        console.warn('[Painel Master PWA] Manifest não validou:', err);
        refresh();
        return diag;
      });
    }
    window.__pmPwaCheckManifest = checkManifest;
    document.addEventListener('DOMContentLoaded', function () { refresh(); checkManifest(); });
    window.pmInstallApp = function () {
      if (window.__pmInstallPrompt) {
        var p = window.__pmInstallPrompt;
        window.__pmInstallPrompt = null;
        p.prompt();
        p.userChoice.then(function (c) { diag.userChoice = c && c.outcome; refresh(); });
        return;
      }
      checkManifest().then(function () {
        refresh();
        var limpar = 'limpe os dados do site no Chrome (menu ⋮ > Configurações > Configurações do site > este endereço > Limpar dados; isso desloga da base e do Painel), desinstale qualquer atalho/app antigo do Painel, abra o Painel de novo, aguarde alguns segundos e toque em Instalar app.';
        var msg;
        if (diag.standalone || diag.installed) {
          msg = 'O Painel Master já está instalado como app neste aparelho. Abra pelo ícone na tela inicial.';
        } else if (!diag.secureContext) {
          msg = 'A página não está em contexto seguro (HTTPS), então o navegador não libera a instalação. Abra o Painel pelo endereço https://.';
        } else if (!diag.swSupported) {
          msg = 'Este navegador não suporta instalação por botão (ex.: Safari no iPhone). Use Compartilhar > Adicionar à Tela de Início.';
        } else if (diag.swError) {
          msg = 'O service worker do Painel não registrou (' + diag.swError + '). Recarregue a página; se continuar, ' + limpar;
        } else if (diag.manifestOk === false) {
          msg = 'O manifest do app não carregou/validou (' + (diag.manifestError || 'erro desconhecido') + '). Recarregue a página; se continuar, ' + limpar;
        } else if (!diag.controllerIsPainel) {
          msg = 'O service worker do Painel ainda não controla esta página (pode ser um service worker antigo, inclusive o da base). Recarregue a página uma vez e toque de novo; se continuar, ' + limpar;
        } else {
          msg = 'Service worker controlando e manifest válido, mas o Chrome ainda não liberou o prompt. Causas prováveis: app/atalho do Painel já instalado ou prompt dispensado recentemente. Nesse caso, ' + limpar + ' Alternativa: menu ⋮ > Instalar app — deve aparecer "Painel Master", separado do app da base.';
        }
        console.warn('[Painel Master PWA] Diagnóstico de instalação:', JSON.parse(JSON.stringify(diag)));
        alert(msg);
      });
    };
  })();
  </script>
HTML;
}
