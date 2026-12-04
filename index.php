<?php
/**
 * ============================================================
 *  Que Chilero Radio — Página principal (PHP + JS vanilla)
 * ============================================================
 *  Migrada desde React a PHP + JavaScript vanilla:
 *   - Mismo diseño, colores, tipografías e imagen gráfica
 *   - Editable directamente desde cPanel (no requiere Node)
 *   - PWA instalable (manifest + service worker)
 *   - Portadas del historial + votos 👍/👎 (api/vote.php)
 *   - Pestañas internas + mini-reproductor inferior (v0.1.8):
 *     navegar jamás interrumpe la reproducción — el <audio> vive
 *     FUERA de los paneles y las pestañas solo alternan clases.
 *     v0.1.12: «Programación» pasa a «Programas» y los slugs de
 *     todas las pestañas corresponden a su texto (#reproductor,
 *     #musica, #programas — compatibles los hashes antiguos)
 *   - Fichas de artista (v0.1.9), de género y Top 25 (v0.1.12):
 *     cada artista, género y el Top 25 de los últimos 12 meses
 *     tienen página pública (artista.php / genero.php / top25.php);
 *     dentro de la app se abren como vistas internas sin cortar
 *     la radio. Tres pastillas en Reproductor llevan al Top 25
 *
 *  La lógica dinámica vive en assets/js/app.js
 * ============================================================
 */
?>
<!doctype html>
<html lang="es">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Que Chilero Radio - En Vivo</title>
    <meta name="description" content="Que Chilero Radio — Tu música, tu onda. Radio en vivo 24/7." />

    <!-- PWA -->
    <link rel="manifest" href="manifest.webmanifest" />
    <meta name="theme-color" content="#000080" />
    <meta name="mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-status-bar-style" content="default" />
    <meta name="apple-mobile-web-app-title" content="Que Chilero" />
    <link rel="icon" type="image/svg+xml" href="assets/img/favicon.svg" />
    <link rel="icon" type="image/png" sizes="32x32" href="assets/img/favicon-32.png" />
    <link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png" />

    <!-- Tema guardado ANTES de pintar (evita destello) -->
    <script>
      (function () {
        try {
          var t = localStorage.getItem('qcr-theme');
          if (t !== 'light' && t !== 'dark') t = 'light';
          document.documentElement.classList.add(t);
          document.documentElement.setAttribute('data-theme', t);
        } catch (e) {
          document.documentElement.classList.add('light');
        }
      })();
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
    <style>
      html, body { margin: 0; padding: 0; width: 100%; min-height: 100%; }
      html.light, html.light body { background-color: #ffffff; color: #1a1a1a; }
      html.dark, html.dark body { background-color: #0a0a1a; color: #ffffff; }
    </style>
    <link rel="stylesheet" href="assets/css/app.css" />
  </head>
  <body>
    <div id="app" class="min-h-screen theme-transition app-root">
      <!-- Elemento de audio (stream en vivo) -->
      <audio id="audio" src="https://quechilero.com/radio" preload="none"></audio>

      <!-- ═══════════ Header ═══════════ -->
      <header class="app-header sticky top-0 z-50 backdrop-blur-md border-b theme-transition">
        <div class="max-w-7xl mx-auto px-4 py-3 flex items-center justify-between">
          <div class="flex items-center gap-3">
            <img src="assets/img/icon-192.png" alt="Que Chilero Radio" class="w-12 h-12 rounded-full shadow-lg" />
            <div>
              <h1 class="text-xl font-bold font-['Poppins'] text-brand">Que Chilero Radio</h1>
              <p class="text-xs text-subtle">Tu música, tu onda 🎶</p>
            </div>
          </div>

          <button id="theme-toggle" class="theme-toggle p-2.5 rounded-full transition-all duration-300 hover:scale-110" aria-label="Cambiar tema">
            <i id="theme-toggle-icon" class="fas fa-moon text-lg"></i>
          </button>
        </div>
      </header>

      <!-- ═══════════ Pestañas de la app (v0.1.8) ═══════════
           Navegación interna SIN recargar la página: solo alterna
           la clase .hidden de los paneles (el audio nunca se toca).
           El hash de la URL refleja la vista y CORRESPONDE al texto
           de cada pestaña (v0.1.12: #reproductor, #musica,
           #programas); los hashes antiguos (#canciones,
           #programacion) siguen funcionando. -->
      <nav id="app-tabs" class="app-tabs-wrap" aria-label="Secciones de la app">
        <div class="max-w-7xl mx-auto px-4">
          <div class="app-tabs-row" role="tablist">
            <button id="tab-btn-reproductor" class="app-tab app-tab-selected" type="button" role="tab" aria-selected="true" aria-controls="panel-reproductor" data-tab="reproductor"><i class="fas fa-play"></i><span>Reproductor</span></button>
            <button id="tab-btn-musica" class="app-tab" type="button" role="tab" aria-selected="false" aria-controls="panel-musica" data-tab="musica"><i class="fas fa-music"></i><span>Música</span></button>
            <button id="tab-btn-programas" class="app-tab" type="button" role="tab" aria-selected="false" aria-controls="panel-programas" data-tab="programas"><i class="fas fa-calendar-alt"></i><span>Programas</span></button>
          </div>
        </div>
      </nav>

      <main class="max-w-7xl mx-auto px-4 py-6 space-y-8">
        <!-- ═══════════ Panel: Reproductor ═══════════ -->
        <div id="panel-reproductor" role="tabpanel" aria-labelledby="tab-btn-reproductor">

        <!-- ═══════════ Hero / Reproductor ═══════════ -->
        <section class="player-card rounded-2xl p-6 md:p-8 theme-transition">
          <div class="flex flex-col md:flex-row items-center gap-6 md:gap-8">
            <div class="relative">
              <div class="w-48 h-48 md:w-56 md:h-56 rounded-2xl overflow-hidden shadow-2xl">
                <img
                  id="player-cover"
                  alt="Cargando..."
                  class="w-full h-full object-cover"
                />
              </div>
              <div id="live-badge" class="hidden absolute -top-2 -right-2 flex items-center gap-1 bg-red-500 text-white text-xs font-bold px-2 py-1 rounded-full">
                <!-- v0.1.13: punto estático (sin animación) -->
                <span class="w-2 h-2 bg-white rounded-full"></span>
                EN VIVO
              </div>
            </div>

            <div class="flex-1 text-center md:text-left">
              <p class="text-sm font-medium mb-1 text-brand-accent">
                <i class="fas fa-broadcast-tower mr-1"></i>
                Sonando ahora
              </p>

              <!-- v0.1.13: sin spinner — solo el texto de carga -->
              <div id="player-loading" class="flex items-center gap-2">
                <p class="text-subtle">Cargando...</p>
              </div>

              <div id="player-loaded" class="hidden">
                <h2 id="player-title" class="text-2xl md:text-3xl font-bold font-['Poppins'] mb-1"></h2>
                <p id="player-artist" class="text-lg text-muted"></p>
                <p id="player-album" class="hidden text-sm mt-1 text-subtle">
                  <i class="fas fa-compact-disc mr-1"></i>
                  <span id="player-album-text"></span>
                </p>
                <!-- Píldoras en fila flex (no inline): el espaciado bajo
                     ellas queda determinista y la barra de progreso
                     puede centrarse de verdad entre esta fila y los
                     botones de voto -->
                <div class="mt-2 flex flex-wrap items-center justify-center md:justify-start gap-2">
                  <p id="player-genre" class="hidden text-sm inline-flex items-center gap-1 px-2 py-0.5 rounded-full pill">
                    <i class="fas fa-music text-xs"></i>
                    <span id="player-genre-text"></span>
                  </p>
                  <p id="player-duration" class="hidden text-sm inline-flex items-center gap-1 px-2 py-0.5 rounded-full pill">
                    <i class="fas fa-clock text-xs"></i>
                    <span id="player-duration-text"></span>
                  </p>
                </div>

                <!-- Progreso ilustrativo de la canción (solo la barra:
                     el total ya se muestra en la píldora de duración).
                     mt-4 = mismo margen que aplican los botones de voto
                     (mt-4): la barra queda centrada entre las píldoras
                     de género/duración y los botones me gusta / no me
                     gusta. -->
                <div id="song-progress" class="hidden mt-4">
                  <div class="song-progress-track">
                    <div id="song-progress-fill" class="song-progress-fill"></div>
                  </div>
                </div>

                <!-- Votos de la canción actual (sin conteos: no son públicos) -->
                <div id="player-votes" class="mt-4 flex items-center justify-center md:justify-start gap-2">
                  <button id="player-vote-like" data-vote="like" class="vote-btn vote-btn-inactive px-3 py-2 text-sm" aria-label="Me gusta">
                    <i class="far fa-thumbs-up"></i>
                  </button>
                  <button id="player-vote-dislike" data-vote="dislike" class="vote-btn vote-btn-inactive px-3 py-2 text-sm" aria-label="No me gusta">
                    <i class="far fa-thumbs-down"></i>
                  </button>
                </div>
              </div>

              <!-- Play Button + Waveform decorativa -->
              <div class="mt-6 flex items-center justify-center md:justify-start gap-4">
                <button id="play-btn" class="play-btn w-16 h-16 rounded-full flex items-center justify-center text-white text-2xl transition-all duration-300 hover:scale-105 shadow-lg" aria-label="Reproducir radio en vivo">
                  <i id="play-icon" class="fas fa-play"></i>
                </button>
                <!-- Waveform decorativa: se anima al reproducir y queda
                     plana al pausar (JS genera las barras; CSS las anima) -->
                <div id="waveform" class="waveform" aria-hidden="true"></div>
              </div>
            </div>
          </div>
        </section>

        <!-- ═══════════ Pastillas hacia el Top 25 (v0.1.12) ═══════════
             Antes del pie de página (pedido del administrador): tres
             pastillas que abren la ficha del Top 25 DENTRO de la app
             (sin recargar: la radio sigue) y caen en la sección que
             la pastilla nombra. app.js escucha data-top25. -->
        <section class="top25-pills flex flex-wrap items-center justify-center md:justify-start gap-2" aria-label="Ir al Top 25">
          <button type="button" class="top25-pill" data-top25="artistas"><i class="fas fa-trophy mr-1 text-xs"></i>Top 25 · Artistas</button>
          <button type="button" class="top25-pill" data-top25="canciones"><i class="fas fa-trophy mr-1 text-xs"></i>Top 25 · Canciones</button>
          <button type="button" class="top25-pill" data-top25="generos"><i class="fas fa-trophy mr-1 text-xs"></i>Top 25 · Géneros</button>
        </section>

        </div><!-- /panel-reproductor -->

        <!-- ═══════════ Panel: Últimas canciones (Música) ═══════════ -->
        <div id="panel-musica" class="hidden" role="tabpanel" aria-labelledby="tab-btn-musica">
        <section id="history-section">
          <h3 class="text-xl font-bold font-['Poppins'] mb-4 flex items-center gap-2 text-brand">
            <i class="fas fa-history"></i>
            Últimas canciones
          </h3>
          <div class="list-card rounded-2xl overflow-hidden border theme-transition">
            <div id="history-rows" class="divide-y divide-gray-200/50"></div>
          </div>
          <!-- Estado vacío: la pestaña nunca queda en blanco;
               renderHistory alterna entre la lista y este mensaje -->
          <div id="history-empty" class="hidden list-card rounded-2xl p-8 text-center text-faint theme-transition">
            <i class="fas fa-history text-3xl mb-2"></i>
            <p>Aún no hay canciones registradas. En cuanto suene la primera aparecerá aquí.</p>
          </div>
        </section>
        </div><!-- /panel-musica -->

        <!-- ═══════════ Panel: Programas ═══════════ -->
        <div id="panel-programas" class="hidden" role="tabpanel" aria-labelledby="tab-btn-programas">
        <section>
          <h3 class="text-xl font-bold font-['Poppins'] mb-4 flex items-center gap-2 text-brand">
            <i class="fas fa-calendar-alt"></i>
            Programación semanal
          </h3>

          <div id="day-tabs" class="flex overflow-x-auto gap-1 mb-4 pb-2 scrollbar-hide"></div>

          <!-- ═══════════ Avisos de programas (push, opt-in voluntario) ═══════════ -->
          <div id="push-block" class="push-block theme-transition">
            <button id="push-toggle" class="push-btn" type="button" aria-pressed="false">
              <i class="fas fa-bell mr-1 text-xs"></i><span id="push-toggle-text">Activar avisos de programas</span>
            </button>
            <button id="push-edit" class="push-btn-ghost hidden" type="button">
              <i class="fas fa-sliders-h mr-1 text-xs"></i>Cambiar franjas
            </button>
            <div id="push-chooser" class="hidden push-chooser">
              <p class="text-xs text-subtle mb-2">
                Te avisamos <strong>10 minutos antes</strong> de cada programa.
                Elige una o varias franjas (según la hora de inicio del programa):
              </p>
              <label class="push-option">
                <input type="checkbox" name="qcr-push-slot" value="noche">
                <span>Noche (22:00 a 05:00)</span>
              </label>
              <label class="push-option">
                <input type="checkbox" name="qcr-push-slot" value="manana">
                <span>Mañana (05:00 a 14:00)</span>
              </label>
              <label class="push-option">
                <input type="checkbox" name="qcr-push-slot" value="tarde">
                <span>Tarde (14:00 a 21:00)</span>
              </label>
              <label class="push-option">
                <input type="checkbox" name="qcr-push-slot" value="all">
                <span>Todos los programas</span>
              </label>
              <label class="push-option">
                <input type="checkbox" name="qcr-push-slot" value="none">
                <span>Ninguno (solo anuncios de la radio)</span>
              </label>
              <p class="text-xs text-faint mt-2">
                «Todos» y «Ninguno» no se combinan con las franjas. Con «Ninguno»
                sigues recibiendo los anuncios que la radio envíe a mano.
              </p>
              <div class="flex items-center gap-2 mt-3">
                <button id="push-accept" class="push-btn push-btn-accept" type="button">
                  <i class="fas fa-check mr-1 text-xs"></i><span id="push-accept-text">Activar</span>
                </button>
                <button id="push-cancel" class="push-btn-ghost" type="button">Cancelar</button>
              </div>
            </div>
            <p id="push-hint" class="hidden text-xs text-faint mt-2"></p>
          </div>

          <div class="list-card rounded-2xl overflow-hidden border theme-transition">
            <div id="schedule-empty" class="hidden p-8 text-center text-faint">
              <i class="fas fa-calendar-times text-3xl mb-2"></i>
              <p id="schedule-empty-text">Cargando programación...</p>
            </div>
            <div id="schedule-rows" class="divide-y divide-gray-200/30 hidden"></div>
          </div>
        </section>
        </div><!-- /panel-programas -->

        <!-- ═══════════ Panel: Vistas internas (v0.1.10 → v0.1.12) ═══════════
             La ficha de artista, la ficha de género y el Top 25 viven
             DENTRO del SPA (mismo criterio de las pestañas): tocar un
             artista / una pastilla de género / una pastilla del Top 25
             muestra la vista aquí, sin navegar — el <audio> está fuera
             de los paneles y la radio jamás se interrumpe. El
             mini-reproductor sigue visible. Las páginas directas
             (artista.php / genero.php / top25.php) siguen existiendo
             para SEO y enlaces compartidos; app.js llena #ficha-root
             con los datos de api/artista-data.php, api/genero-data.php
             y api/top25-data.php. -->
        <div id="panel-ficha" class="hidden" role="tabpanel" aria-label="Ficha interna">
          <div id="ficha-root" class="max-w-4xl mx-auto space-y-6"></div>
        </div><!-- /panel-ficha -->
      </main>

      <!-- ═══════════ Footer ═══════════ -->
      <footer class="app-footer mt-8 border-t theme-transition">
        <div class="max-w-7xl mx-auto px-4 py-6">
          <div class="flex flex-col md:flex-row items-center justify-between gap-4">
            <div class="flex items-center gap-3">
              <img src="assets/img/icon-192.png" alt="Que Chilero Radio" class="w-8 h-8 rounded-full" />
              <span class="font-semibold font-['Poppins'] text-brand">Que Chilero Radio</span>
            </div>
            <div class="flex items-center gap-4">
              <a href="#" class="social-link transition-colors" aria-label="Facebook"><i class="fab fa-facebook text-xl"></i></a>
              <a href="#" class="social-link transition-colors" aria-label="Instagram"><i class="fab fa-instagram text-xl"></i></a>
              <a href="#" class="social-link transition-colors" aria-label="Twitter"><i class="fab fa-twitter text-xl"></i></a>
              <a href="#" class="social-link transition-colors" aria-label="YouTube"><i class="fab fa-youtube text-xl"></i></a>
            </div>
            <p class="text-sm text-faint">
              © <span id="footer-year"></span> Que Chilero Radio.
            </p>
          </div>
        </div>
      </footer>

      <!-- ═══════════ Mini-reproductor persistente (v0.1.8) ═══════════
           Barra inferior visible en Música, Programas y durante las
           vistas internas (fichas y Top 25): portada, título,
           artista y play/pause. Usa los MISMOS handlers que el
           reproductor grande — el <audio> es uno solo y nadie lo
           interrumpe. -->
      <div id="mini-player" class="mini-player hidden" role="region" aria-label="Mini-reproductor">
        <img id="mini-cover" src="assets/img/icon-192.png" alt="" class="mini-cover" />
        <div class="mini-meta">
          <p id="mini-title" class="mini-title">Que Chilero Radio</p>
          <p id="mini-artist" class="mini-artist">Tu música, tu onda</p>
        </div>
        <button id="mini-play" class="mini-play" type="button" aria-label="Reproducir radio en vivo">
          <i id="mini-play-icon" class="fas fa-play"></i>
        </button>
      </div>
    </div><!-- /#app -->

    <!-- ═══════════ Banner de instalación de la app (PWA) ═══════════ -->
    <div id="install-banner" class="hidden install-banner" role="dialog" aria-label="Instalar aplicación">
      <div class="flex items-start gap-3">
        <img src="assets/img/icon-192.png" alt="" class="w-10 h-10 rounded-xl flex-shrink-0 shadow-lg" />
        <div class="flex-1 min-w-0">
          <p class="font-semibold text-sm text-brand">Instalar Que Chilero Radio</p>
          <p id="install-banner-text" class="text-xs text-subtle mt-1">
            Lleva la radio a tu pantalla de inicio, como una app.
          </p>
          <div class="flex items-center gap-2 mt-2">
            <button id="install-accept" class="install-btn" type="button">
              <i class="fas fa-download mr-1 text-xs"></i>Instalar app
            </button>
            <button id="install-dismiss" class="install-btn-ghost" type="button">Ahora no</button>
          </div>
        </div>
        <button id="install-close" class="install-close" type="button" aria-label="Cerrar">✕</button>
      </div>
    </div>

    <script src="assets/js/app.js" defer></script>
    <script defer src="https://stats.blogsdeguatemala.com/script.js" data-website-id="b844201b-c1e8-4e88-9b67-20a6109583ce"></script>
  </body>
</html>
