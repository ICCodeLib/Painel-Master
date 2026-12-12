/* PAINEL Master — Módulo Extra Relógio & Previsão do Tempo v1.0.1 (100% CSP-safe) */
(function () {
  'use strict';
  if (window.__pmMaposClockV2Loaded) return;
  window.__pmMaposClockV2Loaded = true;

  var CACHE_KEY = 'pm_mapos_weather_v2';
  var CACHE_TTL_MS = 15 * 60 * 1000;

  function readConfig() {
    var el = document.getElementById('pm-relogio-clima-config');
    var defaults = { showSeconds: false, showDate: false, showWeather: true, defaultCity: '' };
    if (el) {
      try {
        var parsed = JSON.parse(el.getAttribute('data-config') || '{}');
        return Object.assign(defaults, parsed);
      } catch (e) {}
    }
    return defaults;
  }

  function wmoLabel(code) {
    var c = Number(code);
    if (c === 0) return 'Céu limpo';
    if (c >= 1 && c <= 3) return 'Parcialmente nublado';
    if (c === 45 || c === 48) return 'Neblina';
    if (c >= 51 && c <= 67) return 'Chuva leve a moderada';
    if (c >= 80 && c <= 82) return 'Pancadas de chuva';
    if (c >= 95) return 'Tempestade';
    return 'Tempo estável';
  }


  function weatherIcon(code) {
    var c = Number(code);
    var paths = {
      sun: '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
      cloud: '<path d="M17.5 19a4.5 4.5 0 0 0 0-9 6 6 0 0 0-11.5 1.5A4 4 0 0 0 7 19z"/>',
      rain: '<path d="M17.5 15a4.5 4.5 0 0 0 0-9 6 6 0 0 0-11.5 1.5A4 4 0 0 0 7 15z"/><path d="M8 18l-1 3M12 18l-1 3M16 18l-1 3"/>',
      storm: '<path d="M17.5 14a4.5 4.5 0 0 0 0-9 6 6 0 0 0-11.5 1.5A4 4 0 0 0 7 14z"/><path d="M12 14l-2 4h4l-2 4"/>',
      fog: '<path d="M4 10h16M6 14h12M8 18h8"/>'
    };
    var key = c === 0 ? 'sun' : (c === 45 || c === 48) ? 'fog' : c >= 95 ? 'storm' : (c >= 51) ? 'rain' : 'cloud';
    return '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + paths[key] + '</svg>';
  }

  function isDarkPage() {
    var b = document.body;
    var h = document.documentElement;
    if (!b) return false;
    if (
      b.classList.contains('dark') ||
      b.classList.contains('dark-mode') ||
      b.classList.contains('tema-escuro') ||
      h.classList.contains('dark') ||
      h.getAttribute('data-bs-theme') === 'dark' ||
      h.getAttribute('data-theme') === 'dark'
    ) {
      return true;
    }
    try {
      var bg = window.getComputedStyle(b).backgroundColor || '';
      var m = bg.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)/);
      if (m) {
        var lum = (Number(m[1]) * 299 + Number(m[2]) * 587 + Number(m[3]) * 114) / 1000;
        return lum < 110;
      }
    } catch (e) {}
    return false;
  }

  function climaUrl() {
    var el = document.getElementById('pm-relogio-clima-config');
    var u = el ? el.getAttribute('data-clima-url') : '';
    return u || '/index.php/relogio_clima/clima';
  }

  function mountWidget() {
    if (document.getElementById('pm-mapos-clock-widget')) return;
    var cfg = readConfig();


    var crit = document.createElement('style');
    crit.textContent = '.pm-clock-slot{flex:1 1 auto;display:flex;justify-content:center;align-items:center;min-width:150px;padding:0 10px}'
      + '.pm-clock-widget{display:inline-flex;align-items:center;gap:10px;background:rgba(127,127,127,.22);border:1px solid rgba(160,160,160,.55);border-radius:999px;padding:7px 20px;font-family:"Space Grotesk",system-ui,sans-serif;font-size:17px;font-weight:700;color:inherit;white-space:nowrap;cursor:pointer;position:relative}'
      + '.pm-clock-time{font-variant-numeric:tabular-nums;letter-spacing:.02em}'
      + '.pm-weather-btn{display:inline-flex;align-items:center;gap:5px;background:none;border:none;color:inherit;font:inherit;padding:0}'
      + '.pm-weather-icon{display:inline-flex;color:#f59e0b}'
      + '@media(max-width:900px){header:has(.pm-clock-slot){flex-wrap:wrap!important;height:auto!important;padding-bottom:8px}.pm-clock-slot{order:10;flex:1 1 100%;padding-top:4px}}';
    document.head.appendChild(crit);
    var widget = document.createElement('div');
    widget.id = 'pm-mapos-clock-widget';
    widget.setAttribute('data-pm-tour', 'relogio-widget');
    widget.className = 'pm-clock-widget' + (isDarkPage() ? ' pm-clock-dark' : '');

    var timeEl = document.createElement('span');
    timeEl.className = 'pm-clock-time';
    timeEl.textContent = '--:--';

    var sepEl = document.createElement('span');
    sepEl.className = 'pm-clock-sep';
    sepEl.textContent = '·';

    var dateEl = document.createElement('span');
    dateEl.className = 'pm-clock-date';

    widget.appendChild(timeEl);
    if (cfg.showDate !== false) {
      widget.appendChild(sepEl);
      widget.appendChild(dateEl);
    }

    var wTempEl = null;
    var wIconEl = null;
    var wCityEl = null;
    var popover = null;

    if (cfg.showWeather !== false) {
      var weatherBtn = document.createElement('button');
      weatherBtn.type = 'button';
      weatherBtn.className = 'pm-weather-btn';
      weatherBtn.title = 'Previsão do tempo';

      wTempEl = document.createElement('span');
      wTempEl.className = 'pm-weather-temp';
      wTempEl.textContent = '--°C';

      wCityEl = document.createElement('span');
      wCityEl.className = 'pm-weather-city';
      wCityEl.textContent = 'Clima...';

      wIconEl = document.createElement('span');
      wIconEl.className = 'pm-weather-icon';
      weatherBtn.appendChild(wIconEl);
      weatherBtn.appendChild(wTempEl);
      // cidade aparece so na previsao expandida
      widget.appendChild(weatherBtn);

      popover = document.createElement('div');
      popover.className = 'pm-weather-popover';
      popover.innerHTML =
        '<div class="pm-wp-head"><span class="pm-wp-city">—</span><span class="pm-wp-temp">--°C</span></div>' +
        '<div class="pm-wp-cond">Carregando…</div>' +
        '<div class="pm-wp-selo" hidden></div>' +
        '<div class="pm-wp-grid"></div><div class="pm-wp-hours"></div>' +
        '<button type="button" class="pm-wp-refresh">Atualizar</button>';
      widget.appendChild(popover);

      widget.addEventListener('click', function (e) {
        e.stopPropagation();
        popover.classList.toggle('open');
      });
      widget.style.cursor = 'pointer';
      widget.title = 'Previsão do tempo';
      var refreshBtn = popover.querySelector('.pm-wp-refresh');
      if (refreshBtn) {
        refreshBtn.addEventListener('click', function (e) {
          e.stopPropagation();
          loadWeather(true);
        });
      }
      document.addEventListener('click', function (e) {
        if (!widget.contains(e.target)) {
          popover.classList.remove('open');
        }
      });
    }

    // Posicao: centralizado logo apos a barra de pesquisa da topbar do
    // MapOS v6 (visivel em todas as telas); fallback flutuante no
    // canto superior direito. Sem tela propria/menu (v2.3.3).
    var previewSlot = document.getElementById('pm-clock-preview-slot');
    // A topbar tem 3 forms de busca (mobile oculto, desktop, paleta);
    // escolher o visivel do desktop, senao o widget nasce escondido.
    var searchForms = document.querySelectorAll('header form[role="search"]');
    var searchForm = null;
    for (var i = 0; i < searchForms.length; i++) {
      var f = searchForms[i];
      if (f.className.indexOf('max-w-md') !== -1 || (f.offsetParent !== null && f.className.indexOf('hidden') === -1)) {
        searchForm = f;
        break;
      }
    }
    if (!searchForm && searchForms.length) searchForm = searchForms[searchForms.length - 1];
    var topbarNav =
      document.querySelector('#user-nav > ul') ||
      document.querySelector('.navbar .nav');

    if (previewSlot && !searchForm) {
      previewSlot.appendChild(widget);
    } else if (searchForm && searchForm.parentNode) {
      var slot = document.createElement('div');
      slot.className = 'pm-clock-slot';
      slot.appendChild(widget);
      searchForm.parentNode.insertBefore(slot, searchForm.nextSibling);
    } else if (topbarNav && topbarNav.tagName === 'UL') {
      var li = document.createElement('li');
      li.className = 'pm-clock-item';
      li.appendChild(widget);
      topbarNav.appendChild(li);
    } else if (document.body) {
      widget.classList.add('pm-clock-floating');
      document.body.appendChild(widget);
    }

    var ultimoClimaOk = 0;
    function seloDesatualizado(mostrar, quando) {
      var selo = popover ? popover.querySelector('.pm-wp-selo') : null;
      if (selo) {
        selo.hidden = !mostrar;
        selo.textContent = mostrar
          ? 'Previsão desatualizada' + (quando
              ? ' (última às ' + new Date(quando).toLocaleTimeString('pt-BR',
                  { hour: '2-digit', minute: '2-digit' }) + ')'
              : '') + '. Toque em Atualizar.'
          : '';
      }
      if (wTempEl) wTempEl.title = mostrar ? 'Previsão desatualizada' : '';
      widget.classList.toggle('pm-clock-clima-velho', !!mostrar);
    }
    function renderWeather(data) {
      if (!data || !wTempEl || !wCityEl || !popover) return;
      ultimoClimaOk = data.ts || Date.now();
      seloDesatualizado(Date.now() - ultimoClimaOk > CACHE_TTL_MS, ultimoClimaOk);
      var label = wmoLabel(data.code);
      wTempEl.textContent = Math.round(data.temp) + '°C';
      wCityEl.textContent = data.city || 'Local';
      var cityEl = popover.querySelector('.pm-wp-city');
      var tempPop = popover.querySelector('.pm-wp-temp');
      var condEl = popover.querySelector('.pm-wp-cond');
      var gridEl = popover.querySelector('.pm-wp-grid');
      if (cityEl) cityEl.textContent = (data.city || 'Sua região') + (data.source ? ' (' + data.source + ')' : '');
      if (tempPop) tempPop.textContent = Math.round(data.temp) + '°C';
      if (condEl) condEl.textContent = label;
      if (wIconEl) wIconEl.innerHTML = weatherIcon(data.code);
      if (gridEl) {
        var cells = [
          ['Sensação', Math.round(data.feels) + '°C'],
          ['Mín / Máx', Math.round(data.min) + '° / ' + Math.round(data.max) + '°C'],
          ['Umidade', Math.round(data.humidity) + '%'],
          ['Chuva hoje', Math.round(data.rainChance) + '%']
        ];
        if (data.sunrise) cells.push(['Nascer do sol', data.sunrise]);
        if (data.sunset) cells.push(['Pôr do sol', data.sunset]);
        if (data.uvMax != null) cells.push(['Índice UV máx', Math.round(data.uvMax)]);
        if (data.windMax != null) cells.push(['Vento máx', Math.round(data.windMax) + ' km/h']);
        gridEl.innerHTML = cells.map(function (c) {
          return '<div class="pm-wp-cell"><span>' + c[0] + '</span><strong>' + c[1] + '</strong></div>';
        }).join('');
      }
      var hoursEl = popover.querySelector('.pm-wp-hours');
      if (hoursEl && data.hourly && data.hourly.length) {
        hoursEl.innerHTML = '<div class="pm-wp-hours-title">Próximas horas</div>' + data.hourly.map(function (h) {
          var chuva = Math.round(h.chuva || 0);
          return '<div class="pm-wp-hour"><span class="pm-wp-hour-time">' + h.hora + '</span>' +
            '<span class="pm-wp-hour-icon">' + weatherIcon(h.code) + '</span>' +
            '<span class="pm-wp-hour-temp">' + Math.round(h.temp) + '°C</span>' +
            '<span class="pm-wp-rain"><span class="pm-wp-rain-bar" data-chuva="' + chuva + '"></span></span>' +
            '<span class="pm-wp-hour-rain">' + chuva + '%</span></div>';
        }).join('');
        hoursEl.querySelectorAll('.pm-wp-rain-bar[data-chuva]').forEach(function (barra) {
          barra.style.width = Math.max(0, Math.min(100, Number(barra.dataset.chuva) || 0)) + '%';
        });
      }
    }

    function loadWeather(force) {
      if (!wCityEl) return;
      if (!force) {
        try {
          var cached = JSON.parse(window.localStorage.getItem(CACHE_KEY) || 'null');
          if (cached && cached.ts) {
            renderWeather(cached); // velho entra com selo, e busca novo abaixo
            if (Date.now() - cached.ts < CACHE_TTL_MS) return;
          }
        } catch (e) {}
      }
      wCityEl.textContent = 'Buscando...';
      // Mesma origem: o servidor resolve a regiao pelo IP e consulta a
      // previsao. Fetch externo no navegador e bloqueado pela CSP do
      // MapOS v6, e a geolocalizacao pela Permissions-Policy.
      fetch(climaUrl(), { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) {
          if (!r.ok) throw new Error('clima ' + r.status);
          return r.json();
        })
        .then(function (data) {
          if (!data || typeof data.temp === 'undefined') throw new Error('sem dados');
          data.ts = Date.now();
          try { window.localStorage.setItem(CACHE_KEY, JSON.stringify(data)); } catch (e) {}
          renderWeather(data);
        })
        .catch(function () {
          var condEl = popover ? popover.querySelector('.pm-wp-cond') : null;
          if (ultimoClimaOk) {
            // Mantém a última previsão, com selo de desatualizada.
            seloDesatualizado(true, ultimoClimaOk);
            if (condEl && !condEl.textContent) condEl.textContent = 'Sem previsão nova agora.';
          } else {
            wCityEl.textContent = 'Sem clima';
            if (wTempEl) wTempEl.textContent = '—°C';
            if (condEl) condEl.textContent = 'Previsão indisponível agora. Toque em Atualizar.';
            seloDesatualizado(true, 0);
          }
        });
    }

    function tick() {
      var now = new Date();
      timeEl.textContent = now.toLocaleTimeString('pt-BR', {
        hour: '2-digit',
        minute: '2-digit',
        second: cfg.showSeconds === false ? undefined : '2-digit'
      });
      if (dateEl) {
        dateEl.textContent = now.toLocaleDateString('pt-BR', {
          weekday: 'short',
          day: '2-digit',
          month: 'short'
        }).replace(/\.$/, '');
      }
    }

    tick();
    setInterval(tick, 1000);
    if (cfg.showWeather !== false) {
      loadWeather(false);
      setInterval(function () { loadWeather(true); }, CACHE_TTL_MS);
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mountWidget);
  } else {
    mountWidget();
  }
})();
