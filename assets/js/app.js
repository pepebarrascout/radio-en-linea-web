/* ============================================================
 *  Que Chilero Radio — app.js (JS vanilla, sin frameworks)
 * ============================================================
 *  Migrado desde React manteniendo el comportamiento 1:1:
 *   - Polling de NowPlaying cada 10s + respaldo idempotente
 *     del historial (el cron del servidor es el principal)
 *   - Programación semanal (recarga cada 30 min)
 *   - Tema claro/oscuro persistente
 *   - Portadas del historial (caché local del servidor)
 *   - Votos 👍/👎 (1 voto activo por visitante y canción,
 *     cambiable; cookie anónima de 1 año gestionada por el
 *     servidor en api/vote.php)
 *   - PWA: service worker + MediaSession (portada en pantalla
 *     de bloqueo)
 *   - Pestañas internas (Reproductor/Música/Programación) y
 *     mini-reproductor inferior (v0.1.8): navegar jamás detiene
 *     el audio — el <audio> vive fuera de los paneles
 *   - Fichas de artista (v0.1.9): el nombre de cada artista con
 *     ficha enlaza a su página (artista.php) desde la pestaña
 *     Música; el registro envía también el álbum
 *   - Eventos de analítica Umami: play/stop, votos, cambio de
 *     pestaña/día y avisos push (100% anónimo y defensivo)
 * ============================================================ */
(function () {
  'use strict';

  // ── Configuración ──────────────────────────────────────────
  // ⭐ Todo va por proxys del PROPIO servidor (mismo origen): el
  // dominio del servidor de la radio nunca se escribe en el
  // código del cliente. La URL real se define en el servidor
  // (api/config.php → QCR_NOWPLAYING_URL_VALUE, ver README).
  var NOW_PLAYING_URL = './api/nowplaying.php';
  var SCHEDULE_URL = './programacion.json';
  var RADIO_STREAM_URL = 'https://quechilero.com/radio';
  var HISTORY_API_URL = './api/history.php';
  var VOTES_API_URL = './api/vote.php';
  var ARTWORK_FALLBACK_URL = './api/artwork.php';
  var PUSH_CONFIG_URL = './api/push-config.php';
  var PUSH_SUBSCRIBE_URL = './api/push-subscribe.php';
  var PLACEHOLDER_TITLE = 'Esperando transmisión...';

  var DEFAULT_NOW_PLAYING = {
    isPlaying: false,
    artist: 'Que Chilero Radio',
    title: PLACEHOLDER_TITLE,
    album: '',
    genre: '',
    year: '',
    duration: '',
    artworkUrl: '',
  };

  // ── Programación: días, iconos y utilidades ────────────────
  var dayOrder = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
  var dayIcons = ['🌙', '🎵', '🎶', '🎧', '🎉', '🌟', '☀️'];

  function getCurrentDayIndex() {
    var day = new Date().getDay(); // 0=Dom … 6=Sáb
    return day === 0 ? 6 : day - 1; // 0=Lun … 6=Dom
  }

  function isTimeSlotActive(horaInicio, horaFin) {
    var now = new Date();
    var currentMinutes = now.getHours() * 60 + now.getMinutes();

    var partsS = horaInicio.split(':');
    var partsE = horaFin.split(':');
    var startMinutes = parseInt(partsS[0], 10) * 60 + parseInt(partsS[1], 10);
    var endMinutes = parseInt(partsE[0], 10) * 60 + parseInt(partsE[1], 10);

    if (endMinutes === 0) endMinutes = 24 * 60;

    if (endMinutes <= startMinutes) {
      endMinutes += 24 * 60;
      if (currentMinutes < startMinutes) {
        return (currentMinutes + 24 * 60) >= startMinutes && (currentMinutes + 24 * 60) < endMinutes;
      }
    }
    return currentMinutes >= startMinutes && currentMinutes < endMinutes;
  }

  function getProgramIcon(programa) {
    var lower = (programa || '').toLowerCase();
    if (lower.includes('noche') || lower.includes('nocturn')) return '🌙';
    if (lower.includes('madrugada') || lower.includes('amanecer') || lower.includes('despertar')) return '🌅';
    if (lower.includes('mañana') || lower.includes('buenos días')) return '☀️';
    if (lower.includes('tarde')) return '🌇';
    if (lower.includes('rock')) return '🎸';
    if (lower.includes('deporte')) return '⚽';
    if (lower.includes('cultura') || lower.includes('cine') || lower.includes('películ')) return '🎬';
    if (lower.includes('familia')) return '👨‍👩‍👧‍👦';
    if (lower.includes('fiesta') || lower.includes('celebración')) return '🎊';
    if (lower.includes('relaj') || lower.includes('tranquil') || lower.includes('somnífero')) return '😴';
    if (lower.includes('energ') || lower.includes('motivación')) return '⚡';
    if (lower.includes('espiritual') || lower.includes('reflexión') || lower.includes('religios')) return '🙏';
    if (lower.includes('histo') || lower.includes('cuento') || lower.includes('leyenda')) return '📖';
    if (lower.includes('receta') || lower.includes('hogar') || lower.includes('casa')) return '🏠';
    if (lower.includes('romántic') || lower.includes('balada')) return '💕';
    if (lower.includes('reggaeton') || lower.includes('urbana') || lower.includes('latina')) return '💃';
    if (lower.includes('jazz')) return '🎷';
    if (lower.includes('clásic')) return '🎻';
    if (lower.includes('conversación') || lower.includes('entrevista')) return '🎙️';
    if (lower.includes('noticia')) return '📰';
    if (lower.includes('juego') || lower.includes('concurso') || lower.includes('sorpres')) return '🎲';
    if (lower.includes('internacional') || lower.includes('pop')) return '🌍';
    return '🎵';
  }

  // ── Utilidades ─────────────────────────────────────────────
  // Marcadores de posición: imagen de marca (el chile) en vez de
  // un genérico. Son archivos locales ya precacheados por el SW.
  var PLACEHOLDER_IMG = 'assets/img/icon-512.png';

  var PLACEHOLDER_IMG_SMALL = 'assets/img/icon-192.png';

  function esc(text) {
    return String(text == null ? '' : text)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function $(id) { return document.getElementById(id); }

  // ── Eventos de analítica (Umami) ──────────────────────────
  // Registra interacciones del oyente en el panel de Umami →
  // «Eventos»: play/stop del reproductor, votos, cambio de
  // pestaña (Reproductor/Canciones/Programación), cambio de día
  // en la programación y activación/desactivación de avisos.
  // Umami no usa cookies ni identifica personas: cuenta eventos
  // anónimos con propiedades simples (texto corto).
  // 100% DEFENSIVO: si el tracker no cargó (bloqueador de
  // anuncios, sin red, aún descargando), NO hace nada — medir
  // jamás entorpece a la radio. Límites Umami v2: nombre ≤ 50
  // caracteres y valores ≤ 500 (aquí se quedan lejos).
  function trackEvent(name, props) {
    try {
      if (window.umami && typeof window.umami.track === 'function') {
        window.umami.track(name, props || undefined);
      }
    } catch (e) { /* silencio: el análisis nunca rompe nada */ }
  }

  function pairOf(artist, title) {
    return String(artist || '').trim().toLowerCase() + '||' + String(title || '').trim().toLowerCase();
  }

  // ── Pestañas internas de la app (v0.1.8) ──────────────────
  // Tres vistas que viven en la MISMA página (SPA sin framework):
  // el <audio> está FUERA de los paneles, así que cambiar de
  // pestaña jamás interrumpe la reproducción — requisito #1.
  // Solo se alternan clases; no hay recargas ni re-creaciones de
  // nodos que el reproductor esté usando. El hash de la URL
  // refleja la vista activa (#canciones, #programacion) para
  // poder enlazar/compartir una sección concreta.
  var TABS = ['reproductor', 'canciones', 'programacion'];

  /** Activa una pestaña (panel visible + botón marcado + mini). */
  function setTab(name, opts) {
    opts = opts || {};
    if (TABS.indexOf(name) < 0) name = 'reproductor';
    var changed = state.activeTab !== name;
    state.activeTab = name;

    TABS.forEach(function (tab) {
      var panel = $('panel-' + tab);
      if (panel) panel.classList.toggle('hidden', tab !== name);
      var btn = $('tab-btn-' + tab);
      if (btn) {
        var selected = tab === name;
        btn.classList.toggle('app-tab-selected', selected);
        btn.setAttribute('aria-selected', selected ? 'true' : 'false');
      }
    });

    updateMiniVisibility();

    // Umami: navegación interna. Solo cuenta si CAMBIA la vista:
    // re-tocar la pestaña activa (o la restauración del hash al
    // cargar) es ruido, igual que re-tocar el día activo.
    if (changed && !opts.silent) {
      trackEvent('pestana-cambiada', { vista: name });
    }

    // Deep-link sin recargar (replaceState no añade entradas al
    // historial ni salta el scroll como lo haría location.hash=).
    // Solo si la vista CAMBIÓ: re-tocar la pestaña activa no hace
    // NADA (ni eventos ni URL).
    if (changed && !opts.fromHash) {
      try {
        var url = name === 'reproductor'
          ? location.pathname + location.search
          : '#' + name;
        window.history.replaceState(null, '', url);
      } catch (e) { /* navegador sin replaceState */ }
    }
  }

  /** El mini-reproductor se muestra en TODAS las pestañas menos
   *  en Reproductor (allí el reproductor grande ya está a la
   *  vista — dos controles para lo mismo serían confusos). */
  function updateMiniVisibility() {
    var mini = $('mini-player');
    if (!mini) return;
    var show = state.activeTab !== 'reproductor';
    mini.classList.toggle('hidden', !show);
    // Colchón inferior para que la barra no tape el footer
    var app = $('app');
    if (app) app.classList.toggle('has-mini', show);
  }

  // ── Estado ─────────────────────────────────────────────────
  var state = {
    theme: (document.documentElement.classList.contains('dark') ? 'dark' : 'light'),
    nowPlaying: DEFAULT_NOW_PLAYING,
    schedule: [],
    scheduleLoaded: false,
    activeDay: getCurrentDayIndex(),
    isPlaying: false,
    isLoading: true,
    history: [],
    artworkKey: '',
    artworkSrc: '',
    activeTab: 'reproductor',   // v0.1.8: pestaña interna activa
  };

  // Votos: SOLO el estado del visitante (los conteos NO son públicos)
  var votes = {
    myVoteByPair: {}, // "artista||título" → 'like' | 'dislike'
  };

  // ── Persistencia local del estado de voto ────────────────
  // Al recargar o reabrir el navegador la indicación "ya voté"
  // debe seguir ahí SIN esperar al servidor. La copia en
  // localStorage se muestra al instante y se sincroniza en
  // segundo plano con la verdad del servidor (cookie anónima).
  var MY_VOTES_LS_KEY = 'qcr-myvotes';
  var MY_VOTES_LS_LIMIT = 500;   // misma cota que MAX_VOTES_PER_VOTER

  /** Guarda/elimina UN voto local (v = 'like'|'dislike'|null). */
  function markVoteLocal(pair, v) {
    try {
      var obj = null;
      var raw = localStorage.getItem(MY_VOTES_LS_KEY);
      if (raw) { var parsed = JSON.parse(raw); if (parsed && typeof parsed === 'object') obj = parsed; }
      if (!obj) obj = {};
      if (v === 'like' || v === 'dislike') {
        obj[pair] = { v: v, t: Date.now() };
      } else {
        delete obj[pair];
      }
      // Acotar: si hay demasiadas canciones, conservar las más recientes
      var keys = Object.keys(obj);
      if (keys.length > MY_VOTES_LS_LIMIT) {
        keys.sort(function (a, b) { return (obj[b].t || 0) - (obj[a].t || 0); });
        keys.slice(MY_VOTES_LS_LIMIT).forEach(function (k) { delete obj[k]; });
      }
      localStorage.setItem(MY_VOTES_LS_KEY, JSON.stringify(obj));
    } catch (e) { /* almacenamiento privado o lleno */ }
  }

  /** Carga los votos recordados (pinta la marca sin esperar red). */
  function loadMyVotesLocal() {
    try {
      var raw = localStorage.getItem(MY_VOTES_LS_KEY);
      if (!raw) return;
      var obj = JSON.parse(raw);
      if (!obj || typeof obj !== 'object') return;
      Object.keys(obj).forEach(function (pair) {
        var v = obj[pair] && obj[pair].v;
        if (v === 'like' || v === 'dislike') votes.myVoteByPair[pair] = v;
      });
    } catch (e) { /* corrupto o privado: se ignora */ }
  }

  var lastSongTitleRef = '';

  // ── Tema ───────────────────────────────────────────────────
  function applyTheme() {
    var root = document.documentElement;
    root.classList.remove('light', 'dark');
    root.classList.add(state.theme);
    root.setAttribute('data-theme', state.theme);

    var icon = $('theme-toggle-icon');
    if (icon) {
      // oscuro → sol (volver a claro), claro → luna
      icon.className = 'fas ' + (state.theme === 'dark' ? 'fa-sun' : 'fa-moon') + ' text-lg';
    }
    try { localStorage.setItem('qcr-theme', state.theme); } catch (e) { /* privado */ }
  }

  // ── Portada del reproductor ────────────────────────────────
  function buildPlayerArtworkUrl(np, cacheKey) {
    var url = (np && np.artworkUrl ? String(np.artworkUrl) : '').trim();
    if (!url) url = ARTWORK_FALLBACK_URL;
    // ⭐ La URL del artwork es SIEMPRE la misma (el proxy devuelve la
    // portada de la canción actual): sin este cache-busting el navegador
    // mostraría la portada de la canción anterior desde su caché.
    // Se añade por parámetros para funcionar igual con la ruta local
    // (api/artwork.php) que con cualquier URL absoluta.
    var joiner = url.indexOf('?') >= 0 ? '&' : '?';
    return url + joiner + 'maxWidth=720&v=' + encodeURIComponent(cacheKey || String(Date.now()));
  }

  // ── Votos ──────────────────────────────────────────────────
  /**
   * Sincroniza el estado propio con la respuesta del servidor
   * (GET api/vote.php → { myVotes } según la cookie anónima).
   * REEMPLAZO COMPLETO: si Jellyfin consumió el ciclo semanal,
   * aquí se limpia también la marca local (todos pueden revotar).
   */
  function ingestMyVotes(data) {
    var myVotes = (data && data.myVotes) || {};
    votes.myVoteByPair = {};
    Object.keys(myVotes).forEach(function (pair) {
      if (myVotes[pair] === 'like' || myVotes[pair] === 'dislike') {
        votes.myVoteByPair[pair] = myVotes[pair];
      }
    });
    // Copiar el estado sincronizado a la persistencia local
    try {
      var obj = {};
      Object.keys(votes.myVoteByPair).forEach(function (pair) {
        obj[pair] = { v: votes.myVoteByPair[pair], t: Date.now() };
      });
      localStorage.setItem(MY_VOTES_LS_KEY, JSON.stringify(obj));
    } catch (e) { /* privado */ }
  }

  function loadVotes() {
    return fetch(VOTES_API_URL, { cache: 'no-store' })
      .then(function (r) { if (!r.ok) throw new Error('votes HTTP ' + r.status); return r.json(); })
      .then(function (data) {
        ingestMyVotes(data);   // ← fuente de verdad: mi cookie en el servidor
        renderPlayerVotes();
        renderHistory();
      })
      .catch(function (err) { console.error('Error cargando votos:', err); });
  }

  function castVote(artist, title, action, itemId) {
    var pair = pairOf(artist, title);
    var prev = votes.myVoteByPair[pair] || null;

    // Actualización optimista del estado propio (persistida al instante:
    // si el usuario recarga antes de la respuesta del servidor, la marca
    // del voto sigue visible)
    if (action === 'remove') delete votes.myVoteByPair[pair];
    else votes.myVoteByPair[pair] = action;
    markVoteLocal(pair, action === 'remove' ? null : action);
    renderPlayerVotes();
    renderHistory();

    fetch(VOTES_API_URL, {
      method: 'POST',
      cache: 'no-store',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        artist: artist,
        title: title,
        vote: action,
        itemId: itemId || '',
      }),
    })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, json: j }; }); })
      .then(function (res) {
        if (!res.ok || !res.json.success) throw new Error(res.json.error || 'vote error');
        var mv = res.json.myVote;
        if (mv === 'like' || mv === 'dislike') votes.myVoteByPair[pair] = mv;
        else delete votes.myVoteByPair[pair];
        markVoteLocal(pair, mv);   // confirmado por el servidor
        renderPlayerVotes();
        renderHistory();
      })
      .catch(function (err) {
        console.error('Error votando:', err);
        // Revertir al estado anterior
        if (prev) votes.myVoteByPair[pair] = prev;
        else delete votes.myVoteByPair[pair];
        markVoteLocal(pair, prev);
        renderPlayerVotes();
        renderHistory();
      });
  }

  function voteButtonsHtml(artist, title, itemId, size) {
    var mv = votes.myVoteByPair[pairOf(artist, title)] || null;
    var cls = size === 'xs' ? 'px-2 py-1 text-xs' : 'px-3 py-2 text-sm';
    // SIN números de votos: no son públicos. Solo el estado propio.
    var itemAttr = itemId ? ' data-itemid="' + esc(itemId) + '"' : '';

    var likeClass = 'vote-btn ' + (mv === 'like' ? 'vote-btn-like' : 'vote-btn-inactive') + ' ' + cls;
    var dislikeClass = 'vote-btn ' + (mv === 'dislike' ? 'vote-btn-dislike' : 'vote-btn-inactive') + ' ' + cls;
    var likeIcon = (mv === 'like' ? 'fas' : 'far') + ' fa-thumbs-up';
    var dislikeIcon = (mv === 'dislike' ? 'fas' : 'far') + ' fa-thumbs-down';

    return '' +
      '<button type="button" class="' + likeClass + '" data-vote="like"' +
      ' data-artist="' + esc(artist) + '" data-title="' + esc(title) + '"' + itemAttr + ' aria-label="Me gusta">' +
      '<i class="' + likeIcon + '"></i></button>' +
      '<button type="button" class="' + dislikeClass + '" data-vote="dislike"' +
      ' data-artist="' + esc(artist) + '" data-title="' + esc(title) + '"' + itemAttr + ' aria-label="No me gusta">' +
      '<i class="' + dislikeIcon + '"></i></button>';
  }

  function renderPlayerVotes() {
    var np = state.nowPlaying;
    var realSong = np && np.title && np.title !== PLACEHOLDER_TITLE && np.artist;
    var box = $('player-votes');
    if (!box) return;
    if (!realSong) {
      box.classList.add('hidden');
      return;
    }
    box.classList.remove('hidden');

    ['like', 'dislike'].forEach(function (kind) {
      var btn = $('player-vote-' + kind);
      if (!btn) return;
      btn.setAttribute('data-artist', np.artist);
      btn.setAttribute('data-title', np.title);
      if (np.itemId) btn.setAttribute('data-itemid', np.itemId);
      else btn.removeAttribute('data-itemid');

      var mv = votes.myVoteByPair[pairOf(np.artist, np.title)] || null;

      btn.className = 'vote-btn ' + (mv === kind ? (kind === 'like' ? 'vote-btn-like' : 'vote-btn-dislike') : 'vote-btn-inactive') + ' px-3 py-2 text-sm';
      // SIN números: solo el icono con el estado propio
      btn.innerHTML = '<i class="' + (mv === kind ? 'fas' : 'far') + ' fa-thumbs-' + (kind === 'like' ? 'up' : 'down') + '"></i>';
    });
  }

  // ── Historial ──────────────────────────────────────────────
  /** ¿Es esta fila la canción que suena AHORA? */
  function songMatchesNowPlaying(song) {
    var np = state.nowPlaying;
    if (!np || !np.title || np.title === PLACEHOLDER_TITLE || !np.artist) return false;
    if (song.itemId && np.itemId) return song.itemId === np.itemId;
    return song.title === np.title && song.artist === np.artist;
  }

  function coverHtmlFor(song) {
    var src = '';
    if (song.cover) {
      // Portada en caché del servidor (descargada por el cron)
      src = song.cover;
    } else if (songMatchesNowPlaying(song) && state.artworkSrc) {
      // ⭐ Portada INMEDIATA para la canción actual: es la MISMA imagen
      // que el reproductor ya descargó de Jellyfin (está en la caché
      // del navegador) — no hay que esperar al cron del servidor.
      src = state.artworkSrc;
    }
    if (src) {
      return '<img src="' + esc(src) + '" alt="" loading="lazy"' +
        ' class="w-10 h-10 md:w-12 md:h-12 rounded-lg object-cover flex-shrink-0 shadow-sm cover-thumb"' +
        ' onerror="this.onerror=null;this.src=\'' + PLACEHOLDER_IMG_SMALL + '\'">';
    }
    return '<div class="cover-thumb w-10 h-10 md:w-12 md:h-12 rounded-lg flex items-center justify-center flex-shrink-0 shadow-sm">' +
      '<i class="fas fa-music text-white text-xs opacity-80"></i></div>';
  }

  function renderHistory() {
    var rows = $('history-rows');
    var empty = $('history-empty');
    if (!rows) return;

    if (!state.history.length) {
      // Estado vacío: la pestaña «Canciones» nunca queda en blanco
      rows.innerHTML = '';
      if (empty) empty.classList.remove('hidden');
      return;
    }
    if (empty) empty.classList.add('hidden');

    rows.innerHTML = state.history.map(function (song) {
      var pills = '';
      if (song.genre) {
        pills += '<span class="text-xs px-2 py-0.5 rounded-full hidden md:inline-block pill-soft">' + esc(song.genre) + '</span>';
      }
      if (song.duration) {
        pills += '<span class="text-xs px-2 py-0.5 rounded-full hidden md:inline pill-soft"><i class="fas fa-clock mr-1 text-[10px]"></i>' + esc(song.duration) + '</span>';
      }
      // v0.1.9: si el artista ya tiene ficha (nace con su primera
      // reproducción registrada), el bloque título/artista es un
      // enlace a artista.php. Sin ficha, la fila queda como siempre.
      var media = '<div class="flex-1 min-w-0">' +
        '<p class="font-medium truncate">' + esc(song.title) + '</p>' +
        '<p class="text-sm truncate text-subtle">' + esc(song.artist) + '</p>' +
        '</div>';
      if (song.artistUrl) {
        media = '<a href="' + esc(song.artistUrl) + '" class="ficha-link" ' +
          'title="Ver ficha de ' + esc(song.artist) + '">' +
          '<p class="font-medium truncate">' + esc(song.title) + '</p>' +
          '<p class="text-sm truncate text-subtle">' + esc(song.artist) +
          '<i class="fas fa-arrow-right flecha-ficha"></i></p>' +
          '</a>';
      }
      return '' +
        '<div class="row flex items-center gap-4 p-3 md:p-4 transition-colors">' +
        // La hora se oculta en móvil: da más espacio al nombre de la canción
        '<span class="hidden md:inline-block text-sm font-mono w-14 text-center flex-shrink-0 text-faint">' + esc(song.time) + '</span>' +
        coverHtmlFor(song) +
        media +
        '<div class="flex items-center gap-2 flex-shrink-0">' +
        pills +
        voteButtonsHtml(song.artist, song.title, song.itemId, 'xs') +
        '</div>' +
        '</div>';
    }).join('');
  }

  var lastHistoryJson = '';

  function loadHistory() {
    return fetch(HISTORY_API_URL, { cache: 'no-store' })
      .then(function (r) { if (!r.ok) throw new Error('historial HTTP ' + r.status); return r.json(); })
      .then(function (data) {
        if (data.history && Array.isArray(data.history)) {
          // Evitar re-pintar (y perder toques en botones) si no cambió nada
          var json = JSON.stringify(data.history);
          if (json === lastHistoryJson) return;
          lastHistoryJson = json;

          state.history = data.history;
          if (data.history.length > 0) {
            lastSongTitleRef = data.history[0].title;
          }
          renderHistory();
          loadVotes(); // refresca mi estado de votos de las canciones visibles
        }
      })
      .catch(function (err) { console.error('Error cargando historial:', err); });
  }

  // Respaldo idempotente del navegador (el cron es el principal)
  function saveSongToServer(song) {
    return fetch(HISTORY_API_URL, {
      method: 'POST',
      cache: 'no-store',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(song),
    }).catch(function (err) { console.error('Error respaldando canción:', err); });
  }

  // ── Reproductor / Now Playing ──────────────────────────────
  function showPlayerLoading(loading) {
    var loadingBox = $('player-loading');
    var loadedBox = $('player-loaded');
    if (!loadingBox || !loadedBox) return;
    if (loading) {
      loadingBox.classList.remove('hidden');
      loadedBox.classList.add('hidden');
    } else {
      loadingBox.classList.add('hidden');
      loadedBox.classList.remove('hidden');
    }
  }

  function updateMediaSession(np, coverUrl) {
    if (!('mediaSession' in navigator)) return;
    try {
      navigator.mediaSession.metadata = new window.MediaMetadata({
        title: np.title || 'Que Chilero Radio',
        artist: np.artist || '',
        album: np.album || 'Que Chilero Radio',
        artwork: [{ src: coverUrl || PLACEHOLDER_IMG, sizes: '720x720', type: 'image/jpeg' }],
      });
    } catch (e) { /* sin soporte */ }
  }

  // ── Progreso ilustrativo de la canción ───────────────────
  // El servidor calcula elapsedSec (segundos desde que empezó la
  // emisión actual, según la hora de inicio del historial) y lo
  // manda en cada sondeo de NowPlaying. Entre sondeos, un
  // temporizador de 1 s completa el avance local. Es una barra
  // ILUSTRATIVA: sin duración o sin hora de inicio conocida se
  // oculta en vez de mostrar un avance inventado. La píldora de
  // duración del reproductor se queda exactamente igual.
  var progress = {
    elapsedAtFetch: null,   // segundos transcurridos según el servidor
    fetchedAt: 0,           // Date.now() del sondeo (para el avance local)
    durationSec: 0,         // duración "m:ss" → segundos
  };

  function durationStringToSeconds(d) {
    var m = /^(\d+):(\d{1,2})$/.exec(String(d || '').trim());
    if (!m) return 0;
    return (parseInt(m[1], 10) * 60) + parseInt(m[2], 10);
  }

  /** Refresca los datos de progreso con cada respuesta de NowPlaying. */
  function updateProgressFromNp(np) {
    progress.durationSec = durationStringToSeconds(np && np.duration);
    progress.elapsedAtFetch = (np && typeof np.elapsedSec === 'number') ? np.elapsedSec : null;
    progress.fetchedAt = Date.now();
    renderProgress();
  }

  /** Pinta/oculta la barra y calcula el porcentaje actual. */
  function renderProgress() {
    var box = $('song-progress');
    var fill = $('song-progress-fill');
    if (!box || !fill) return;

    var np = state.nowPlaying;
    var realSong = np && np.title && np.title !== PLACEHOLDER_TITLE && np.artist;
    if (!realSong || progress.durationSec <= 0 || progress.elapsedAtFetch === null) {
      box.classList.add('hidden');
      fill.style.width = '0%';
      return;
    }
    box.classList.remove('hidden');

    // Avance: dato del servidor + lo corrido localmente desde el sondeo
    var elapsed = progress.elapsedAtFetch + (Date.now() - progress.fetchedAt) / 1000;
    var pct = Math.max(0, Math.min(100, (elapsed / progress.durationSec) * 100));
    fill.style.width = pct.toFixed(1) + '%';
  }

  /** Mini-reproductor (v0.1.8): mismo estado que el grande.
   *  Título (línea 1) y artista (línea 2) en un solo toque. */
  function renderMiniMeta(np) {
    var t = $('mini-title');
    var a = $('mini-artist');
    if (!t || !a) return;
    t.textContent = np.title || DEFAULT_NOW_PLAYING.title;
    a.textContent = np.artist || DEFAULT_NOW_PLAYING.artist;
  }

  function renderPlayer(np) {
    state.nowPlaying = np;
    updateProgressFromNp(np);

    // Portada: reconstruida SOLO cuando cambia la canción (sin parpadeos).
    // La clave incluye título/artista: al cambiar, el parámetro v= del URL
    // cambia y el navegador descarga la portada nueva (no la cacheada).
    var key = (np.title || '') + '|' + (np.artist || '') + '|' + (np.itemId || '');
    if (key !== state.artworkKey) {
      state.artworkKey = key;
      state.artworkSrc = buildPlayerArtworkUrl(np, key);
      var img = $('player-cover');
      if (img) {
        img.onerror = function () {
          img.onerror = null;
          img.src = PLACEHOLDER_IMG;
        };
        img.src = state.artworkSrc;
        img.alt = (np.title || '') + ' - ' + (np.artist || '');
      }
      // v0.1.8: la portada del mini-reproductor es la MISMA imagen
      // (ya está en la caché del navegador — cero descargas extra)
      var miniImg = $('mini-cover');
      if (miniImg) {
        miniImg.onerror = function () {
          miniImg.onerror = null;
          miniImg.src = PLACEHOLDER_IMG_SMALL;
        };
        miniImg.src = state.artworkSrc;
      }
      updateMediaSession(np, state.artworkSrc);
    }

    // Indicador EN VIVO
    var live = $('live-badge');
    if (live) live.classList.toggle('hidden', !np.isPlaying);

    var realSong = np.title && np.title !== PLACEHOLDER_TITLE && np.artist;

    if (realSong) {
      $('player-title').textContent = np.title;
      $('player-artist').textContent = np.artist;

      var albumRow = $('player-album');
      if (np.album) {
        $('player-album-text').textContent = np.album + (np.year ? ' (' + np.year + ')' : '');
        albumRow.classList.remove('hidden');
      } else {
        albumRow.classList.add('hidden');
      }

      var genreRow = $('player-genre');
      if (np.genre) {
        $('player-genre-text').textContent = np.genre;
        genreRow.classList.remove('hidden');
      } else {
        genreRow.classList.add('hidden');
      }

      var durationRow = $('player-duration');
      if (np.duration) {
        $('player-duration-text').textContent = np.duration;
        durationRow.classList.remove('hidden');
      } else {
        durationRow.classList.add('hidden');
      }
    } else {
      $('player-title').textContent = np.title || DEFAULT_NOW_PLAYING.title;
      $('player-artist').textContent = np.artist || DEFAULT_NOW_PLAYING.artist;
      $('player-album').classList.add('hidden');
      $('player-genre').classList.add('hidden');
      $('player-duration').classList.add('hidden');
    }

    // v0.1.8: el mini-reproductor refleja SIEMPRE la misma canción
    renderMiniMeta(np);
    renderPlayerVotes();
  }

  function fetchNowPlaying() {
    return fetch(NOW_PLAYING_URL, { cache: 'no-store' })
      .then(function (r) { if (!r.ok) throw new Error('nowplaying HTTP ' + r.status); return r.json(); })
      .then(function (data) {
        // RESPALDO idempotente: registrar en el servidor solo si el
        // cron aún no lo hizo (history.php deduplica; nunca duplica)
        if (
          data.isPlaying && data.title && data.title !== PLACEHOLDER_TITLE &&
          data.artist && lastSongTitleRef !== data.title
        ) {
          saveSongToServer({
            title: data.title,
            artist: data.artist,
            itemId: data.itemId || '',
            duration: data.duration,
            genre: data.genre,
            album: data.album || '',             // v0.1.9: fichas de artista
            artworkUrl: data.artworkUrl || '',   // ⭐ el servidor baja la portada AL INSTANTE (sin esperar al cron)
          }).then(loadHistory);
        }

        lastSongTitleRef = data.title;
        renderPlayer(data);
      })
      .catch(function (err) {
        console.error('Error consultando NowPlaying:', err);
      })
      .then(function () {
        state.isLoading = false;
        showPlayerLoading(false);
      });
  }

  // ── Programación ───────────────────────────────────────────
  function renderDayTabs() {
    var box = $('day-tabs');
    if (!box) return;
    box.innerHTML = dayOrder.map(function (day, index) {
      var cls = 'tab-btn flex-shrink-0 px-4 py-2.5 rounded-xl text-sm font-medium transition-all duration-200' +
        (state.activeDay === index ? ' tab-selected' : '');
      return '<button type="button" class="' + cls + '" data-day="' + index + '">' +
        '<span class="mr-1">' + dayIcons[index] + '</span>' + esc(day) + '</button>';
    }).join('');
    // Al cargar, el día actual debe quedar a la vista (en móvil el
    // contenedor se desliza horizontalmente y de jueves a domingo
    // el botón activo queda fuera de la pantalla sin este ajuste).
    centerDayTab('auto');
  }

  // ── Auto-centrado de la pestaña del día ───────────────
  // Centra el botón del día activo en el contenedor deslizable sin
  // mover la página verticalmente (solo se ajusta scrollLeft).
  function centerDayTab(behavior) {
    var tabs = $('day-tabs');
    if (!tabs) return;
    var btn = tabs.querySelector('.tab-selected');
    if (!btn) return;
    var target = btn.offsetLeft - (tabs.clientWidth - btn.offsetWidth) / 2;
    if (target < 0) target = 0;
    try {
      tabs.scrollTo({ left: target, behavior: behavior || 'smooth' });
    } catch (e) {
      tabs.scrollLeft = target;   // navegadores sin opciones en scrollTo
    }
  }

  var lastScheduleKey = '';

  function renderSchedule(force) {
    var empty = $('schedule-empty');
    var emptyText = $('schedule-empty-text');
    var rowsBox = $('schedule-rows');
    if (!empty || !rowsBox) return;

    var daySchedule = state.schedule.filter(function (item) {
      return item.dia === dayOrder[state.activeDay];
    });

    // ¿Cambió el bloque activo (o el día/cantidad)? Si no, no re-pintar.
    // Esto hace que el badge AHORA salte solo al programa nuevo cada minuto.
    var activeSlots = '';
    if (state.activeDay === getCurrentDayIndex()) {
      daySchedule.forEach(function (item) {
        if (isTimeSlotActive(item.hora_inicio, item.hora_fin)) {
          activeSlots += item.hora_inicio + ',';
        }
      });
    }
    var sk = state.activeDay + '|' + (state.scheduleLoaded ? state.schedule.length : -1) + '|' + activeSlots;
    if (!force && sk === lastScheduleKey) return;
    lastScheduleKey = sk;

    if (daySchedule.length === 0) {
      empty.classList.remove('hidden');
      rowsBox.classList.add('hidden');
      rowsBox.innerHTML = '';
      if (emptyText) {
        emptyText.textContent = state.scheduleLoaded && state.schedule.length === 0
          ? 'No hay programación para este día'
          : (state.scheduleLoaded
            ? 'No hay programación para este día'
            : 'Cargando programación...');
      }
      return;
    }

    empty.classList.add('hidden');
    rowsBox.classList.remove('hidden');

    rowsBox.innerHTML = daySchedule.map(function (item) {
      var timeRange = item.hora_inicio + ' - ' + item.hora_fin;
      var isActive = state.activeDay === getCurrentDayIndex() && isTimeSlotActive(item.hora_inicio, item.hora_fin);
      var icon = getProgramIcon(item.programa);
      var descripcion = item['descripción'] || item.descripcion || '';

      var rowClass = isActive ? 'program-active' : 'row';
      var titleClass = isActive ? 'font-semibold text-brand-accent' : 'font-semibold';
      // Dos columnas: ícono | (título / horario / descripción en 3 líneas
      // apiladas). Más legible en pantallas grandes y pequeñas.
      var timeClass = isActive
        ? 'text-sm font-mono mt-1 text-brand-accent font-semibold'
        : 'text-sm font-mono mt-1 text-faint';

      return '' +
        '<div class="' + rowClass + ' flex items-start gap-4 p-4 md:p-5 transition-all duration-300 border-l-4 border-l-transparent">' +
        // Columna 1: ícono del programa
        '<div class="text-2xl flex-shrink-0 mt-0.5">' + icon + '</div>' +
        // Columna 2, línea 1: título (+ badge AHORA si está al aire)
        '<div class="flex-1 min-w-0">' +
        '<div class="flex items-center gap-2 flex-wrap">' +
        '<h4 class="' + titleClass + '">' + esc(item.programa) + '</h4>' +
        (isActive
          ? '<span class="flex items-center gap-1 text-xs font-bold text-red-500 bg-red-500/10 px-2 py-0.5 rounded-full">' +
            '<span class="w-1.5 h-1.5 bg-red-500 rounded-full animate-pulse-live"></span>AHORA</span>'
          : '') +
        '</div>' +
        // Columna 2, línea 2: horario
        '<p class="' + timeClass + '"><i class="fas fa-clock mr-1 text-xs"></i>' + esc(timeRange) + '</p>' +
        // Columna 2, línea 3: descripción
        '<p class="text-sm mt-1 text-subtle">' + esc(descripcion) + '</p>' +
        '</div>' +
        '</div>';
    }).join('');
  }

  function loadSchedule() {
    // Cache-busting: si el usuario edita programacion.json a mano, el
    // cambio se ve al recargar o a los pocos minutos (también el service
    // worker deja de cachear este archivo).
    return fetch(SCHEDULE_URL + (SCHEDULE_URL.indexOf('?') >= 0 ? '&' : '?') + 't=' + Date.now(), { cache: 'no-store' })
      .then(function (r) { if (!r.ok) throw new Error('programación HTTP ' + r.status); return r.json(); })
      .then(function (data) {
        var next = data.programacion_radio || [];
        var changed = JSON.stringify(next) !== JSON.stringify(state.schedule);
        state.schedule = next;
        state.scheduleLoaded = true;
        renderSchedule(changed);
      })
      .catch(function (err) {
        console.error('Error cargando programación:', err);
        state.scheduleLoaded = true;
        renderSchedule();
      });
  }

  // ── Reproducción ───────────────────────────────────────────
  // En una transmisión EN VIVO "pausar" no basta: el navegador
  // mantiene la conexión abierta y sigue descargando el stream en
  // segundo plano; al reanudar continúa donde se quedó (música "del
  // pasado") mientras el vivo ya cambió de canción. Por eso el botón
  // DETIENE de verdad: cierra la conexión y vacía el búfer, y el
  // play siguiente reconecta al borde del vivo.
  var audio = null;

  // ── Resiliencia de reproducción (v0.1.7) ─────────────────────
  // Chrome (Android) asigna el "foco de audio": cuando otra pestaña
  // u otra app empieza a sonar, PAUSA la nuestra por su cuenta. Hay
  // además interrupciones del sistema (llamadas, alarmas) y cortes
  // de red que dejan el stream congelado. Estrategia:
  //   1) Distinguir la pausa pedida por el oyente (botón de la web o
  //      de la pantalla de bloqueo) de la pausa EXTERNA: userStopped.
  //   2) Pausa externa → reconectar al vivo con reintentos y backoff
  //      1s → 2s → 4s → 8s → 16s → 30s (6 intentos, ~61 s de
  //      "cortesía": pasado ese margen dejamos de pelear el foco de
  //      audio con lo que el oyente esté viendo en otro lado).
  //   3) Tras agotar la cortesía, la reanudación espera señales del
  //      oyente: volver a la pestaña, reabrir la PWA o tocar la
  //      pantalla → reintento inmediato (sin límite de intentos).
  //   4) Stream congelado por red (currentTime no avanza aunque el
  //      elemento "suena") → vigilante cada 3 s; ~6 s congelados →
  //      recarga del vivo (borde actual).
  var userStopped = false;     // el oyente pidió DETENER explícitamente
  var reconnecting = false;     // load() interno de una reconexión nuestra
  var resumeTimer = null;
  var resumeDelay = 1000;       // backoff: 1s → 2s → … → máx 30s
  var resumeAttempts = 0;
  var RESUME_MAX_ATTEMPTS = 6;  // 1+2+4+8+16+30 ≈ 61 s de cortesía
  var stableTimer = null;
  var stallTimer = null;
  var stallLastTime = -1;
  var stallFrozen = 0;

  /** Programa un reintento de reconexión (backoff; force = sin tope). */
  function scheduleResume(force) {
    if (userStopped) return;
    if (!force && resumeAttempts >= RESUME_MAX_ATTEMPTS) return;
    clearTimeout(resumeTimer);
    if (force) resumeAttempts = 0;   // el oyente está presente: ciclo nuevo
    resumeTimer = setTimeout(function () {
      if (userStopped) return;
      resumeAttempts += 1;
      startStream(true);
    }, resumeDelay);
  }

  /** Detención REAL del stream por decisión del oyente
   *  (botón de la web o "pausa" en la pantalla de bloqueo). */
  function stopByUser() {
    userStopped = true;
    clearTimeout(resumeTimer);
    if (audio) stopStream();
    state.isPlaying = false;
    updatePlayButton();
  }

  /** Detención real: corta la descarga y libera el búfer. */
  function stopStream() {
    try {
      audio.pause();
      audio.removeAttribute('src');
      audio.load(); // aborta la conexión y libera el búfer del navegador
    } catch (e) { /* el elemento ya estaba vacío */ }
  }

  /** Conecta (o reconecta) al borde del vivo y reproduce.
   *  isAutoResume: true en reintentos automáticos (foco de audio
   *  perdido, interrupciones, stream congelado). */
  function startStream(isAutoResume) {
    if (!audio) return;
    // El load() de abajo dispara un evento 'pause' interno: marcarlo
    // para que el handler de pausa no lo confunda con una pausa
    // externa ni programe reintentos duplicados.
    reconnecting = true;
    // Cache-buster: garantiza una conexión nueva al punto en vivo
    var sep = RADIO_STREAM_URL.indexOf('?') >= 0 ? '&' : '?';
    audio.src = RADIO_STREAM_URL + sep + 't=' + Date.now();
    audio.load();
    audio.play().then(function () {
      reconnecting = false;
      state.isPlaying = true;
      updatePlayButton();
    }).catch(function (err) {
      reconnecting = false;
      console.error('Error reproduciendo:', err);
      state.isPlaying = false;
      updatePlayButton();
      // Reintento automático: continuar el backoff. Si el navegador
      // exige un gesto (NotAllowedError, típico de iOS), los
      // reintentos por timer no servirán → esperar señales del
      // oyente (volver a la pestaña / tocar la pantalla).
      if (isAutoResume && !userStopped
          && (!err || err.name !== 'NotAllowedError')) {
        scheduleResume(false);
      }
    });
  }

  function togglePlay() {
    if (!audio) return;
    if (state.isPlaying) {
      stopByUser();
      trackEvent('radio-stop');   // clic en DETENER: decisión del oyente
    } else {
      userStopped = false;
      resumeAttempts = 0;
      resumeDelay = 1000;
      startStream(false);
      // Solo el botón de la web cuenta como play: las reanudaciones
      // automáticas (v0.1.7) y el autoplay desde notificación no
      // son un clic del oyente.
      trackEvent('radio-play');
    }
    updatePlayButton();
  }

  /**
   * Vigilante de stream congelado (v0.1.7). Cuando la red se corta
   * (cambio WiFi↔datos, ahorro de energía del móvil), el elemento
   * puede QUEDARSE "sonando" sin que llegue ni un byte: no hay evento
   * 'pause' ni 'stalled' fiable en todos los navegadores. Cada 3 s
   * compara currentTime; si lleva ~6 s congelado mientras debería
   * sonar, recarga el vivo (reconexión al borde actual).
   */
  function installStallWatchdog() {
    if (stallTimer) return;
    stallTimer = setInterval(function () {
      if (!audio || audio.paused || userStopped) {
        stallFrozen = 0;
        stallLastTime = -1;
        return;
      }
      var t = audio.currentTime;
      if (stallLastTime >= 0 && t === stallLastTime) {
        stallFrozen += 1;
        if (stallFrozen >= 2) {   // 2 chequeos × 3 s ≈ 6 s congelado
          stallFrozen = 0;
          stallLastTime = -1;
          startStream(true);      // recarga el vivo
          return;
        }
      } else {
        stallFrozen = 0;
      }
      stallLastTime = t;
    }, 3000);
  }

  function updatePlayButton() {
    var btn = $('play-btn');
    var icon = $('play-icon');
    if (!btn || !icon) return;
    btn.classList.toggle('playing', state.isPlaying);
    icon.className = 'fas ' + (state.isPlaying ? 'fa-pause' : 'fa-play');
    // v0.1.8: el botón del mini-reproductor, siempre sincronizado
    // (mismo estado que el grande: si suena, pausa; si no, play)
    var miniBtn = $('mini-play');
    var miniIcon = $('mini-play-icon');
    if (miniBtn && miniIcon) {
      miniBtn.classList.toggle('playing', state.isPlaying);
      miniIcon.className = 'fas ' + (state.isPlaying ? 'fa-pause' : 'fa-play');
      miniBtn.setAttribute('aria-label', state.isPlaying ? 'Detener radio en vivo' : 'Reproducir radio en vivo');
    }
    // Waveform decorativa: animada mientras suena, plana en pausa
    var wf = $('waveform');
    if (wf) wf.classList.toggle('playing', state.isPlaying);
    // v0.1.4: el service worker necesita saber si suena (para silenciar
    // los avisos push de programas mientras el oyente ya escucha)
    notifySwPlayState();
  }

  // ── Waveform decorativa ──────────────────────────────────────
  // Barras junto al botón play. Es DECORATIVA (efecto ecualizador):
  // no analiza el audio real — eso exigiría Web Audio API, CORS en
  // el stream y un coste de batería que ninguna radio web asume.
  // Cada barra recibe su pico (--h), ciclo (--d) y retardo (--delay)
  // aleatorios; el retardo negativo evita que todas arranquen
  // sincronizadas. En pausa el CSS las devuelve a su altura plana.
  function initWaveform() {
    var wf = $('waveform');
    if (!wf || wf.children.length) return;
    var BARS = 24;
    for (var i = 0; i < BARS; i++) {
      var bar = document.createElement('span');
      bar.style.setProperty('--h', (14 + Math.floor(Math.random() * 27)) + 'px');      // pico 14–40px
      bar.style.setProperty('--d', (0.35 + Math.random() * 0.4).toFixed(2) + 's');      // ciclo 0.35–0.75s
      bar.style.setProperty('--delay', (-Math.random() * 0.7).toFixed(2) + 's');        // desincronizada
      wf.appendChild(bar);
    }
  }

  // ── Eventos globales ───────────────────────────────────────
  function bindEvents() {
    // Tema
    var themeBtn = $('theme-toggle');
    if (themeBtn) {
      themeBtn.addEventListener('click', function () {
        state.theme = state.theme === 'light' ? 'dark' : 'light';
        applyTheme();
      });
    }

    // Play / pausa
    var playBtn = $('play-btn');
    if (playBtn) playBtn.addEventListener('click', togglePlay);

    // v0.1.8: play/pausa del mini-reproductor — MISMA función
    // togglePlay (mismo conteo Umami radio-play/radio-stop y
    // mismo comportamiento de detención real del stream)
    var miniPlay = $('mini-play');
    if (miniPlay) miniPlay.addEventListener('click', togglePlay);

    // v0.1.8: pestañas internas de la app. Delegación en el
    // <nav>: cambiar de pestaña SOLO alterna clases (el <audio>
    // está fuera de los paneles — la radio sigue sin interrupción)
    var appTabs = $('app-tabs');
    if (appTabs) {
      appTabs.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-tab]');
        if (!btn) return;
        setTab(btn.getAttribute('data-tab'));
      });
    }

    // Pestañas de días
    var tabs = $('day-tabs');
    if (tabs) {
      tabs.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-day]');
        if (!btn) return;
        var dayIndex = parseInt(btn.getAttribute('data-day'), 10);
        // Umami: navegación por la programación. Solo cuenta si
        // CAMBIA de día: re-tocar la pestaña activa es ruido.
        if (dayIndex !== state.activeDay) {
          trackEvent('programacion-dia', { dia: dayOrder[dayIndex] || String(dayIndex) });
        }
        state.activeDay = dayIndex;
        // Solo alternar clases: re-pintar el innerHTML resetearía el
        // desplazamiento horizontal del contenedor (y el salto sería
        // brusco). El día tocado queda centrado con desplazamiento suave.
        Array.prototype.forEach.call(tabs.querySelectorAll('[data-day]'), function (b) {
          b.classList.toggle('tab-selected', b === btn);
        });
        centerDayTab('smooth');
        renderSchedule(true);
      });
    }

    // Votos (delegación: reproductor + filas del historial)
    document.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-vote]');
      if (!btn) return;
      var artist = btn.getAttribute('data-artist') || '';
      var title = btn.getAttribute('data-title') || '';
      if (!artist || !title) return;
      var kind = btn.getAttribute('data-vote'); // like | dislike
      var current = votes.myVoteByPair[pairOf(artist, title)] || null;
      var action = current === kind ? 'remove' : kind; // clic repetido = anular
      castVote(artist, title, action, btn.getAttribute('data-itemid') || '');
      // Umami: interacción con los votos (la intención del oyente).
      // origen separa el botón del reproductor de las filas del
      // historial; cancion muestra qué temas mueven votos.
      trackEvent('voto', {
        valor: action,
        origen: (btn.id && btn.id.indexOf('player-vote') === 0) ? 'reproductor' : 'historial',
        cancion: String(artist + ' - ' + title).slice(0, 100),
      });
    });

    // Audio (resiliencia v0.1.7: pausa externa ≠ pausa del oyente)
    if (audio) {
      audio.addEventListener('playing', function () {
        reconnecting = false;
        state.isPlaying = true;
        updatePlayButton();
        // Suena de nuevo: el backoff vuelve a empezar. Si la
        // reproducción se mantiene estable ~90 s, el contador de
        // intentos se reinicia (la siguiente interrupción tendrá
        // otra vez los 6 reintentos de cortesía).
        resumeDelay = 1000;
        clearTimeout(stableTimer);
        stableTimer = setTimeout(function () {
          if (audio && !audio.paused) resumeAttempts = 0;
        }, 90000);
      });
      audio.addEventListener('pause', function () {
        clearTimeout(stableTimer);
        // El oyente pulsó DETENER (web o pantalla de bloqueo)
        if (userStopped) {
          state.isPlaying = false;
          updatePlayButton();
          return;
        }
        // load() interno de una reconexión nuestra: no es una pausa
        // externa ni hay que programar reintentos.
        if (reconnecting) return;
        // PAUSA EXTERNA: Chrome nos quitó el foco de audio (otra
        // pestaña/app empezó a sonar), interrupción del sistema, etc.
        // El botón sigue en estado "sonando" porque la intención del
        // oyente no cambió: la reanudación es automática.
        scheduleResume(false);
      });

      // Señales del oyente para reanudar tras pausas largas (o tras
      // agotarse la cortesía de reintentos por timer): volver a la
      // pestaña, reabrir la PWA o tocar la pantalla.
      var tryResumeOnSignal = function () {
        if (userStopped || !audio || !audio.paused) return;
        // Solo si hay intención de escuchar: venía sonando (isPlaying
        // sigue true durante una pausa externa) o quedó a la espera de
        // un reintento. Nunca arrancar la radio por nuestra cuenta.
        if (!state.isPlaying && resumeAttempts === 0) return;
        scheduleResume(true);
      };
      document.addEventListener('visibilitychange', function () {
        if (!document.hidden) tryResumeOnSignal();
      });
      window.addEventListener('pageshow', tryResumeOnSignal);
      document.addEventListener('pointerdown', tryResumeOnSignal);
    }

    // Rotación o cambio de ancho (p. ej. la barra de URL del móvil):
    // algunos navegadores resetean el desplazamiento horizontal del
    // contenedor de pestañas → volver a centrar el día activo para
    // que SIEMPRE quede a la vista. Solo reacciona si cambió el ancho.
    var lastTabsWidth = 0;
    window.addEventListener('resize', function () {
      var tabs = $('day-tabs');
      if (!tabs) return;
      if (tabs.clientWidth !== lastTabsWidth) {
        lastTabsWidth = tabs.clientWidth;
        centerDayTab('auto');
      }
    });
  }

  // ── Service Worker (PWA) ───────────────────────────────────
  function registerServiceWorker() {
    if (!('serviceWorker' in navigator)) return;
    if (location.protocol !== 'https:' && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1') return;
    window.addEventListener('load', function () {
      // updateViaCache:'none' → la comprobación de sw.js NUNCA pasa por la
      // caché HTTP: una versión nueva del SW se detecta al instante en el
      // siguiente abrir de la web (evita CSS/JS viejos tras un despliegue)
      navigator.serviceWorker.register('./sw.js', { updateViaCache: 'none' }).then(function (reg) {
        // Acelera la adopción de versiones nuevas: al volver a la web
        // (pestaña re-enfocada o app re-abierta) se re-chequea el SW
        var check = function () {
          if (document.visibilityState !== 'visible') return;
          try { reg.update(); } catch (e) { /* el navegador lo re-chequea solo */ }
        };
        document.addEventListener('visibilitychange', check);
        window.addEventListener('pageshow', check);
      }).catch(function (err) {
        console.error('Error registrando el service worker:', err);
      });
    });
  }

  // ── Avisos push de programas (v0.1.7, opt-in voluntario) ──
  // Anti-spam por diseño: nada de popups ni permisos en la primera
  // visita — el botón vive en el panel de Programación, el oyente
  // elige UNA o VARIAS franjas (noche 22–05 · mañana 05–14 · tarde
  // 14–21 · todos · ninguno), puede cambiarlas sin darse de baja
  // («Cambiar franjas»), desactivarlas con un toque (aquí o en la
  // propia notificación) y si ya está escuchando, el aviso se
  // silencia solo.
  var pushVapidKey = '';

  // Texto humano de cada preferencia (para la confirmación)
  var PUSH_PREF_LABELS = {
    noche: 'noche (22:00 a 05:00)',
    manana: 'mañana (05:00 a 14:00)',
    tarde: 'tarde (14:00 a 21:00)',
    all: 'todos los programas',
    none: 'ninguno (solo anuncios de la radio)',
  };

  /** Casillas marcadas en el selector → ['noche','tarde', …]. */
  function pushCheckedPrefs() {
    var boxes = document.querySelectorAll('input[name="qcr-push-slot"]:checked');
    var prefs = [];
    for (var i = 0; i < boxes.length; i += 1) prefs.push(boxes[i].value);
    return prefs;
  }

  /** Marca el selector con la lista dada (CSV de la suscripción). */
  function setChooserPrefs(prefs) {
    var boxes = document.querySelectorAll('input[name="qcr-push-slot"]');
    Array.prototype.forEach.call(boxes, function (box) {
      box.checked = prefs.indexOf(box.value) >= 0;
    });
    var accept = $('push-accept');
    if (accept) {
      if (prefs.length) accept.removeAttribute('disabled');
      else accept.setAttribute('disabled', 'disabled');
    }
  }

  /** Lista ['noche','tarde'] → "noche y tarde" (para el mensaje). */
  function pushPrefsLabel(prefs) {
    if (!prefs || !prefs.length) return '';
    var names = [];
    for (var i = 0; i < prefs.length; i += 1) {
      names.push(PUSH_PREF_LABELS[prefs[i]] || prefs[i]);
    }
    if (prefs.length === 1) return names[0];
    if (prefs.length === 2) return names[0] + ' y ' + names[1];
    return names.slice(0, -1).join(', ') + ' y ' + names[names.length - 1];
  }

  /**
   * Exclusividad del selector (v0.1.7):
   *  - marcar «Todos» o «Ninguno» desmarca y anula las otras casillas;
   *  - marcar cualquier franja desmarca «Todos» y «Ninguno»;
   *  - «Activar» queda deshabilitado si no hay nada marcado.
   */
  function bindPushChooserLogic() {
    var chooser = $('push-chooser');
    if (!chooser) return;
    chooser.addEventListener('change', function (e) {
      var input = e.target;
      if (!input || input.name !== 'qcr-push-slot') return;
      var boxes = document.querySelectorAll('input[name="qcr-push-slot"]');
      if (input.checked && (input.value === 'all' || input.value === 'none')) {
        Array.prototype.forEach.call(boxes, function (box) {
          if (box !== input) box.checked = false;
        });
      } else if (input.checked) {
        Array.prototype.forEach.call(boxes, function (box) {
          if (box !== input && (box.value === 'all' || box.value === 'none')) {
            box.checked = false;
          }
        });
      }
      var accept = $('push-accept');
      if (accept) {
        if (pushCheckedPrefs().length) accept.removeAttribute('disabled');
        else accept.setAttribute('disabled', 'disabled');
      }
    });
  }

  function pushSupported() {
    return 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
  }

  function urlB64ToUint8Array(base64String) {
    var padding = '='.repeat((4 - (base64String.length % 4)) % 4);
    var base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    var raw = window.atob(base64);
    var output = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i += 1) {
      output[i] = raw.charCodeAt(i);
    }
    return output;
  }

  function pushHint(text) {
    var hint = $('push-hint');
    if (!hint) return;
    hint.textContent = text || '';
    hint.classList.toggle('hidden', !text);
  }

  function updatePushToggle(text, active, disabled) {
    var btn = $('push-toggle');
    var label = $('push-toggle-text');
    if (!btn || !label) return;
    label.textContent = text;
    btn.setAttribute('aria-pressed', active ? 'true' : 'false');
    btn.classList.toggle('push-btn-active', active);
    if (disabled) {
      btn.setAttribute('disabled', 'disabled');
    } else {
      btn.removeAttribute('disabled');
    }
  }

  /** Sincroniza el botón con el estado REAL (suscripción + permiso).
   *  keepHint: true para no borrar un mensaje recién puesto. */
  function refreshPushUi(keepHint) {
    if (!pushSupported()) return;
    var chooser = $('push-chooser');

    navigator.serviceWorker.ready.then(function (registration) {
      return registration.pushManager.getSubscription();
    }).then(function (subscription) {
      if (chooser) chooser.classList.add('hidden');
      var editBtn = $('push-edit');

      if (subscription) {
        updatePushToggle('Avisos activados — tocar para desactivar', true, false);
        if (editBtn) editBtn.classList.remove('hidden');
        if (!keepHint) pushHint('');
        return;
      }
      if (editBtn) editBtn.classList.add('hidden');
      if (Notification.permission === 'denied') {
        updatePushToggle('Avisos bloqueados en el navegador', false, false);
        return;
      }
      updatePushToggle('Activar avisos de programas', false, false);
    }).catch(function () {
      updatePushToggle('Activar avisos de programas', false, false);
    });
  }

  /** Baja limpia: borra la suscripción aquí y en el servidor. */
  function unsubscribePush() {
    navigator.serviceWorker.ready.then(function (registration) {
      return registration.pushManager.getSubscription();
    }).then(function (subscription) {
      if (!subscription) return;
      return fetch(PUSH_SUBSCRIBE_URL, {
        method: 'DELETE',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ endpoint: subscription.endpoint }),
      }).catch(function () { /* la suscripción local manda */ })
        .then(function () { return subscription.unsubscribe(); });
    }).then(function () {
      refreshPushUi();
    }).catch(function (err) {
      console.error('Error desactivando avisos:', err);
    });
  }

  /** ¿El selector está abierto en modo edición (suscripción activa)? */
  var pushEditMode = false;

  /** Suscribe (o actualiza) con las franjas elegidas.
   *  prefs: array de valores ['noche','tarde',…] o ['all'] / ['none']. */
  function subscribePush(prefs) {
    var accept = $('push-accept');
    if (accept) accept.setAttribute('disabled', 'disabled');

    var haveKey = pushVapidKey
      ? Promise.resolve()
      : fetch(PUSH_CONFIG_URL, { cache: 'no-store' })
          .then(function (r) { if (!r.ok) throw new Error('push HTTP ' + r.status); return r.json(); })
          .then(function (cfg) {
            if (!cfg.publicKey) throw new Error('push sin claves');
            pushVapidKey = cfg.publicKey;
          });

    haveKey.then(function () {
      return Notification.requestPermission().then(function (permission) {
        if (permission !== 'granted') {
          pushHint('Permiso denegado: los avisos quedaron desactivados.');
          refreshPushUi();
          return;
        }
        return navigator.serviceWorker.ready.then(function (registration) {
          return registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: urlB64ToUint8Array(pushVapidKey),
          });
        }).then(function (subscription) {
          var json = subscription.toJSON();
          return fetch(PUSH_SUBSCRIBE_URL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
              endpoint: subscription.endpoint,
              keys: json.keys || {},
              prefs: { mode: prefs.join(',') },   // v0.1.7: CSV multi-franja
            }),
          }).then(function (resp) {
            // v0.1.6: el POST ya no se da por bueno sin mirar la
            // respuesta — un 500 (p. ej. subscribers.json sin crear)
            // antes se mostraba como «Avisos activados» en silencio
            if (!resp.ok) {
              throw new Error('push-subscribe HTTP ' + resp.status);
            }
            return resp.json().catch(function () { return {}; });
          });
        }).then(function (data) {
          refreshPushUi(true);
          if (data && data.ok) {
            var label = pushPrefsLabel(prefs) || 'todos los programas';
            pushHint(
              (pushEditMode ? 'Franjas guardadas: ' : 'Avisos activados: ')
              + label + '.'
            );
          } else {
            pushHint('');
          }
          pushEditMode = false;
          setAcceptText('Activar');
        });
      });
    }).catch(function (err) {
      console.error('Error activando avisos:', err);
      var msg = err && err.message ? String(err.message) : '';
      var m = msg.match(/push-subscribe HTTP (\d{3})/);
      if (m) {
        if (m[1].charAt(0) === '5') {
          pushHint('No se pudieron guardar los avisos (error interno del servidor). Revisa «Solución de problemas» en el README.');
        } else {
          pushHint('El servidor rechazó la suscripción (HTTP ' + m[1] + ').');
        }
      } else {
        pushHint('No se pudo activar en este momento. Inténtalo más tarde.');
      }
      refreshPushUi();
    }).then(function () {
      if (accept) accept.removeAttribute('disabled');
    });
  }

  /** Texto del botón Activar/Guardar (conserva el icono). */
  function setAcceptText(text) {
    var el = $('push-accept-text');
    if (el) el.textContent = text;
  }

  function bindPush() {
    var block = $('push-block');
    if (!block) return;

    // Sin soporte (o iOS sin PWA instalada): ni mostrar el bloque
    if (!pushSupported()) {
      block.classList.add('hidden');
      return;
    }
    // Solo https/localhost (requisito de push)
    if (location.protocol !== 'https:' && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1') {
      block.classList.add('hidden');
      return;
    }

    var toggle = $('push-toggle');
    var chooser = $('push-chooser');
    var accept = $('push-accept');
    var cancel = $('push-cancel');

    if (toggle) {
      toggle.addEventListener('click', function () {
        if (toggle.hasAttribute('disabled')) return;
        navigator.serviceWorker.ready.then(function (registration) {
          return registration.pushManager.getSubscription();
        }).then(function (subscription) {
          if (subscription) {
            // Activado → baja en 1 toque (sin confirmaciones molestas)
            unsubscribePush();
            trackEvent('avisos-desactivado');   // medir la baja
            return;
          }
          if (Notification.permission === 'denied') {
            pushHint('Los avisos están bloqueados: desbloquéalos en el candado/icono del sitio.');
            return;
          }
          // Selector en modo alta: por defecto «Todos los programas»
          pushEditMode = false;
          setAcceptText('Activar');
          setChooserPrefs(['all']);
          if (chooser) chooser.classList.toggle('hidden');
        }).catch(function (err) {
          console.error('Error consultando suscripción:', err);
        });
      });
    }

    // «Cambiar franjas»: prellenar con lo guardado en el servidor
    // y abrir el selector SIN darse de baja (el POST actualiza).
    var editBtn = $('push-edit');
    if (editBtn) {
      editBtn.addEventListener('click', function () {
        if (!chooser || !chooser.classList.contains('hidden')) {
          if (chooser) chooser.classList.add('hidden');
          return;
        }
        pushEditMode = true;
        setAcceptText('Guardar');
        setChooserPrefs(['all']);   // fallback mientras se consulta
        if (chooser) chooser.classList.remove('hidden');
        navigator.serviceWorker.ready.then(function (registration) {
          return registration.pushManager.getSubscription();
        }).then(function (subscription) {
          if (!subscription) return null;
          return fetch(
            PUSH_SUBSCRIBE_URL + '?endpoint=' + encodeURIComponent(subscription.endpoint),
            { cache: 'no-store' }
          ).then(function (r) {
            if (!r.ok) throw new Error('push GET HTTP ' + r.status);
            return r.json();
          });
        }).then(function (data) {
          if (!chooser || chooser.classList.contains('hidden')) return;   // ya cerrado
          if (data && data.ok && data.mode) {
            setChooserPrefs(String(data.mode).split(','));
          }
        }).catch(function () {
          /* el fallback ['all'] ya está pintado */
        });
      });
    }

    // Exclusividad «Todos»/«Ninguno» y estado del botón
    bindPushChooserLogic();

    if (accept) {
      accept.addEventListener('click', function () {
        var prefs = pushCheckedPrefs();
        if (!prefs.length) return;   // nada marcado (botón deshabilitado)
        subscribePush(prefs);
        // Umami: adopción de los avisos y qué franjas se eligen
        // (códigos cortos: noche/manana/tarde/all/none)
        trackEvent('avisos-guardado', { franjas: prefs.join(',') });
      });
    }
    if (cancel && chooser) {
      cancel.addEventListener('click', function () {
        chooser.classList.add('hidden');
        pushEditMode = false;
        setAcceptText('Activar');
        pushHint('');
      });
    }

    refreshPushUi();
  }

  /** Avisa al SW del estado del reproductor (regla «si ya escucha, silencio»). */
  function notifySwPlayState() {
    if (!('serviceWorker' in navigator) || !navigator.serviceWorker.controller) return;
    try {
      navigator.serviceWorker.controller.postMessage({
        type: 'qcr-status',
        playing: state.isPlaying === true,
      });
    } catch (e) { /* SW aún no controla la página */ }
  }

  /** Autoplay best-effort (clic en notificación). Si el navegador lo
   *  bloquea, la radio queda lista con el botón de play. */
  function tryAutoplay() {
    if (state.isPlaying) return;
    startStream();   // startStream ya captura el rechazo de play()
  }

  /** Mensajes del service worker: consulta de estado y autoplay. */
  function bindSwMessages() {
    if (!('serviceWorker' in navigator)) return;

    navigator.serviceWorker.addEventListener('message', function (event) {
      var data = event.data || {};
      if (data.type === 'qcr-status-query' && event.ports && event.ports[0]) {
        try {
          event.ports[0].postMessage({ type: 'qcr-status', playing: state.isPlaying === true });
        } catch (e) { /* puerto cerrado */ }
      } else if (data.type === 'qcr-autoplay') {
        tryAutoplay();
      }
    });

    // Cuando el SW toma el control tras una actualización, reportar de nuevo
    navigator.serviceWorker.addEventListener('controllerchange', notifySwPlayState);
  }

  // ── Instalación de la app (PWA) ──────────────────────────
  var installPromptEvent = null;

  function isIosDevice() {
    return /iphone|ipad|ipod/i.test(navigator.userAgent) ||
      (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  }

  function isStandalone() {
    return (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) ||
      window.navigator.standalone === true;
  }

  function showInstallBanner(mode) {
    if (isStandalone()) return;   // ya está instalada
    try {
      if (localStorage.getItem('qcr-install-dismissed') === '1') return;
    } catch (e) { /* privado */ }

    var banner = $('install-banner');
    if (!banner) return;
    var text = $('install-banner-text');
    var accept = $('install-accept');

    if (mode === 'ios') {
      // iOS no dispara beforeinstallprompt: instrucciones manuales
      if (text) {
        text.innerHTML = 'En iPhone/iPad: toca <i class="fas fa-share"></i> Compartir y luego «Añadir a pantalla de inicio».';
      }
      if (accept) accept.classList.add('hidden');
    } else {
      if (text) text.textContent = 'Lleva la radio a tu pantalla de inicio, como una app.';
      if (accept) accept.classList.remove('hidden');
    }
    banner.classList.remove('hidden');
  }

  function hideInstallBanner(persist) {
    var banner = $('install-banner');
    if (banner) banner.classList.add('hidden');
    if (persist) {
      try { localStorage.setItem('qcr-install-dismissed', '1'); } catch (e) { /* privado */ }
    }
  }

  function bindInstall() {
    // Android/Chrome: el navegador avisa que la app es instalable
    window.addEventListener('beforeinstallprompt', function (e) {
      e.preventDefault();
      installPromptEvent = e;
      showInstallBanner('native');
    });

    window.addEventListener('appinstalled', function () {
      hideInstallBanner(false);
    });

    var accept = $('install-accept');
    if (accept) {
      accept.addEventListener('click', function () {
        if (!installPromptEvent) return;
        installPromptEvent.prompt();
        installPromptEvent.userChoice.then(function () {
          installPromptEvent = null;
          hideInstallBanner(false);
        }).catch(function () { /* cancelado */ });
      });
    }

    var dismiss = $('install-dismiss');
    if (dismiss) dismiss.addEventListener('click', function () { hideInstallBanner(true); });
    var close = $('install-close');
    if (close) close.addEventListener('click', function () { hideInstallBanner(true); });

    // iOS: mostrar instrucciones a los pocos segundos de entrar
    if (isIosDevice()) {
      setTimeout(function () { showInstallBanner('ios'); }, 2500);
    }
  }

  function init() {
    audio = $('audio');
    $('footer-year').textContent = String(new Date().getFullYear());

    // Pantalla de bloqueo / notificación del sistema: mismos
    // comportamientos que el botón de la web (play reconecta al
    // vivo; "pausa" detiene de verdad la descarga del stream).
    if ('mediaSession' in navigator) {
      try {
        navigator.mediaSession.setActionHandler('play', function () {
          if (state.isPlaying) return;   // el SO repite la acción: no reconectar
          userStopped = false;
          resumeAttempts = 0;
          resumeDelay = 1000;
          startStream(false);
        });
        navigator.mediaSession.setActionHandler('pause', function () {
          stopByUser();   // pausa desde la pantalla de bloqueo = decisión del oyente
        });
      } catch (e) { /* navegador sin acciones multimedia */ }
    }

    // v0.1.7: vigilante de stream congelado (una sola instancia)
    installStallWatchdog();

    applyTheme();
    loadMyVotesLocal();   // marca "ya voté" visible desde el primer render
    initWaveform();       // barras decorativas junto al botón play

    // v0.1.8: restaurar la pestaña pedida en el hash (#canciones,
    // #programacion) — enlaces compartidos a una sección concreta.
    // Silencioso: la restauración al cargar no es un clic del oyente.
    try {
      setTab((location.hash || '').replace(/^#/, ''), { silent: true, fromHash: true });
    } catch (e) { /* el hash manda solo si el DOM ya está listo */ }

    renderDayTabs();
    renderSchedule();
    renderPlayer(state.nowPlaying);
    showPlayerLoading(true);
    bindEvents();
    bindInstall();
    bindSwMessages();
    bindPush();
    registerServiceWorker();

    // v0.1.4: llegada desde una notificación (clic = abrir y reproducir).
    // Mejor esfuerzo: si el navegador bloquea el arranque automático,
    // la radio queda lista con el botón de play bien visible.
    try {
      if (new URLSearchParams(location.search).has('autoplay')) {
        setTimeout(tryAutoplay, 600);
      }
    } catch (e) { /* navegador sin URLSearchParams */ }

    loadHistory();
    loadSchedule();
    fetchNowPlaying();

    setInterval(fetchNowPlaying, 10000);        // canción actual cada 10s
    setInterval(renderProgress, 1000);          // avance suave de la barra (1s)
    setInterval(renderSchedule, 60000);         // badge AHORA al minuto exacto
    setInterval(loadHistory, 60000);            // portadas/hora sin recargar
    setInterval(loadSchedule, 5 * 60 * 1000);   // programación cada 5 min
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
