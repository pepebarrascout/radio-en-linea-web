/* ============================================================
 *  Que Chilero Radio — ficha.js (páginas directas, v0.1.12)
 * ============================================================
 *  JS vanilla compartido por artista.php, genero.php y top25.php.
 *  Comparte el diseño, el tema claro/oscuro (misma clave
 *  qcr-theme) y el sistema de votos con la radio (api/vote.php,
 *  cookie anónima qc_vid):
 *
 *   - Tema claro/oscuro persistente (mismo guardado que la radio)
 *   - Votos 👍/👎 de las listas: solo el voto PROPIO, sin conteos
 *     públicos (no se guardan en la base de datos de fichas:
 *     quizá en el futuro, según el administrador)
 *   - Compartir en redes: copiar enlace + compartir nativo
 *   - Umami: cada ficha se analiza por separado — el tipo de
 *     página (data-page-tipo: artista/genero/top25) elige el
 *     evento: 'ficha-visitada' {artista} / 'genero-visitado'
 *     {genero} / 'top25-visitada'
 *   - 100% defensivo: nada de esto puede romper la página
 * ============================================================ */
(function () {
  'use strict';

  var $ = function (id) { return document.getElementById(id); };

  var body = document.body;
  var ARTISTA = (body && body.getAttribute('data-artist-name')) || '';
  var SLUG = (body && body.getAttribute('data-artist-slug')) || '';
  var VOTES_API_URL = './api/vote.php';

  // ── Umami (mismo helper defensivo que app.js) ─────────────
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

  // ── Tema claro/oscuro (mismo almacenamiento que la radio) ─
  function applyTheme(theme) {
    var root = document.documentElement;
    root.classList.remove('light', 'dark');
    root.classList.add(theme);
    root.setAttribute('data-theme', theme);
    var icon = $('theme-toggle-icon');
    if (icon) {
      icon.className = 'fas ' + (theme === 'dark' ? 'fa-sun' : 'fa-moon') + ' text-lg';
    }
    try { localStorage.setItem('qcr-theme', theme); } catch (e) { /* privado */ }
  }

  function initTheme() {
    var btn = $('theme-toggle');
    if (!btn) return;
    btn.addEventListener('click', function () {
      var current = document.documentElement.classList.contains('dark') ? 'dark' : 'light';
      applyTheme(current === 'dark' ? 'light' : 'dark');
    });
    // El icono correcto según el tema restaurado antes de pintar
    applyTheme(document.documentElement.classList.contains('dark') ? 'dark' : 'light');
  }

  // ── Votos de la ficha (solo el propio, sin conteos) ────────
  var myVoteByPair = {};

  function voteButtonsIn(pair) {
    var rows = document.querySelectorAll('#ficha-pases [data-vote]');
    return Array.prototype.filter.call(rows, function (btn) {
      var artist = btn.getAttribute('data-artist') || ARTISTA;
      return pairOf(artist, btn.getAttribute('data-title') || '') === pair;
    });
  }

  function paintPair(pair) {
    var mv = myVoteByPair[pair] || null;
    voteButtonsIn(pair).forEach(function (btn) {
      var kind = btn.getAttribute('data-vote');
      var active = mv === kind;
      btn.className = 'vote-btn ' + (active
        ? (kind === 'like' ? 'vote-btn-like' : 'vote-btn-dislike')
        : 'vote-btn-inactive') + ' px-2 py-1 text-xs';
      btn.innerHTML = '<i class="' + (active ? 'fas' : 'far') +
        ' fa-thumbs-' + (kind === 'like' ? 'up' : 'down') + '"></i>';
    });
  }

  function paintAll() {
    // Botones "like" primero, luego "dislike": cada par se pinta dos
    // veces, barato y sin orden en el DOM.
    Object.keys(myVoteByPair).forEach(paintPair);
    document.querySelectorAll('#ficha-pases [data-vote]').forEach(function (btn) {
      var artist = btn.getAttribute('data-artist') || ARTISTA;
      paintPair(pairOf(artist, btn.getAttribute('data-title') || ''));
    });
  }

  function castVote(artist, title, action, itemId) {
    var pair = pairOf(artist, title);
    var prev = myVoteByPair[pair] || null;

    // Optimista (mismo contrato que la radio)
    if (action === 'remove') delete myVoteByPair[pair];
    else myVoteByPair[pair] = action;
    paintPair(pair);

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
        if (mv === 'like' || mv === 'dislike') myVoteByPair[pair] = mv;
        else delete myVoteByPair[pair];
        paintPair(pair);
        // Umami: voto desde la ficha (mismo evento que la radio,
        // con origen «ficha» para distinguirlo en el panel)
        trackEvent('voto', {
          valor: mv || 'remove',
          origen: 'ficha',
          cancion: (artist + ' - ' + title).slice(0, 100),
        });
      })
      .catch(function (err) {
        // Revertir al estado anterior; la página sigue usable
        if (prev) myVoteByPair[pair] = prev;
        else delete myVoteByPair[pair];
        paintPair(pair);
      });
  }

  function initVotes() {
    var box = $('ficha-pases');
    if (!box) return;

    box.addEventListener('click', function (e) {
      var btn = e.target && e.target.closest ? e.target.closest('[data-vote]') : null;
      if (!btn) return;
      var action = btn.getAttribute('data-vote');
      var artist = btn.getAttribute('data-artist') || ARTISTA;
      var title = btn.getAttribute('data-title') || '';
      if (!artist || !title) return;
      var pair = pairOf(artist, title);
      // Tocar el voto activo lo anula (mismo comportamiento que la radio)
      castVote(artist, title, myVoteByPair[pair] === action ? 'remove' : action,
        btn.getAttribute('data-itemid') || '');
    });

    // Mis votos (cookie anónima del servidor): se pinta al llegar
    fetch(VOTES_API_URL, { cache: 'no-store' })
      .then(function (r) { if (!r.ok) throw new Error('votes HTTP ' + r.status); return r.json(); })
      .then(function (data) {
        if (data && data.myVotes && typeof data.myVotes === 'object') {
          myVoteByPair = data.myVotes;
          paintAll();
        }
      })
      .catch(function () { /* sin votos previos: todo en estado neutro */ });
  }

  // ── Compartir (v0.1.11, a prueba de filtros) ───────────────
  // Los botones (artista.php) son NEUTROS: sin href y sin URL de
  // red en el DOM — los bloqueadores de contenido que ocultaban
  // widgets sociales por clase/href no tienen nada que reconocer.
  // La URL de cada red se construye AQUÍ, dentro del clic.
  // (Espejo de compartirUrl() en app.js: mantener sincronizados.)
  function shareDatos() {
    var b = document.body;
    var nombre = (b && b.getAttribute('data-share-nombre')) || ARTISTA || 'Que Chilero Radio';
    var url = (b && b.getAttribute('data-share-url')) || '';
    if (!url) { try { url = location.href.split('#')[0]; } catch (e) { url = ''; } }
    // v0.1.12: cada tipo de página redacta su texto (data-share-texto);
    // si no viene, el clásico de la ficha de artista.
    var texto = (b && b.getAttribute('data-share-texto')) || '';
    if (!texto) texto = 'Escucha a ' + nombre + ' en Que Chilero Radio \u2014 Tu música, tu onda';
    return { nombre: nombre, url: url, texto: texto };
  }

  function compartirUrl(red, texto, url) {
    var u = encodeURIComponent(url);
    var t = encodeURIComponent(texto);
    switch (red) {
      case 'whatsapp':  return 'https://wa.me/?text=' + t + '%20' + u;
      case 'facebook':  return 'https://www.facebook.com/sharer/sharer.php?u=' + u;
      case 'x':         return 'https://twitter.com/intent/tweet?text=' + t + '&url=' + u;
      case 'telegram':  return 'https://t.me/share/url?url=' + u + '&text=' + t;
      default:          return '';
    }
  }

  function initShare() {
    var copy = $('compartir-copiar');
    if (copy) {
      copy.addEventListener('click', function () {
        var url = shareDatos().url;
        var done = function () {
          copy.innerHTML = '<i class="fas fa-check"></i>';
          setTimeout(function () { copy.innerHTML = '<i class="far fa-copy"></i>'; }, 1500);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(url).then(done).catch(function () { /* sin severidad */ });
        } else {
          var ta = document.createElement('textarea');
          ta.value = url;
          ta.setAttribute('readonly', '');
          ta.style.position = 'fixed';
          ta.style.opacity = '0';
          document.body.appendChild(ta);
          ta.select();
          try { document.execCommand('copy'); done(); } catch (e) { /* sin severidad */ }
          document.body.removeChild(ta);
        }
      });
    }

    var native = $('compartir-nativo');
    if (native && navigator.share) {
      native.classList.remove('hidden');
      native.addEventListener('click', function () {
        var d = shareDatos();
        navigator.share({
          title: d.nombre ? d.nombre + ' — Que Chilero Radio' : 'Que Chilero Radio',
          text: d.texto,
          url: d.url,
        }).catch(function () { /* el usuario canceló: normal */ });
      });
    }

    // Redes: URL construida dentro del clic (nunca en el DOM)
    document.querySelectorAll('.btn-compartir[data-red]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var d = shareDatos();
        var url = compartirUrl(btn.getAttribute('data-red'), d.texto, d.url);
        if (url !== '') {
          window.open(url, '_blank', 'noopener');
        }
      });
    });
  }

  // ── Umami: esta ficha, este tipo de página (v0.1.12) ───────
  // artista.php → 'ficha-visitada' {artista}
  // genero.php  → 'genero-visitado' {genero}
  // top25.php   → 'top25-visitada'
  function initUmami() {
    var tipo = (body && body.getAttribute('data-page-tipo')) || 'artista';
    var slug = (body && body.getAttribute('data-page-slug')) || SLUG || '';
    if (tipo === 'genero') {
      if (slug) trackEvent('genero-visitado', { genero: slug });
    } else if (tipo === 'top25') {
      trackEvent('top25-visitada');
    } else if (SLUG) {
      trackEvent('ficha-visitada', { artista: SLUG });
    }
  }

  // ── Arranque ───────────────────────────────────────────────
  function init() {
    initTheme();
    initVotes();
    initShare();
    initUmami();
    var y = $('footer-year');
    if (y) y.textContent = String(new Date().getFullYear());
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
