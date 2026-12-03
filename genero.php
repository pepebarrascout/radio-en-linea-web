<?php
/**
 * ============================================================
 *  Que Chilero Radio — Ficha pública de género musical (v0.1.12)
 * ============================================================
 *  Cada género con reproducciones registradas tiene SU página:
 *
 *      genero.php?g={slug}
 *
 *  Funciona igual que las fichas de artista (api/stats-lib.php,
 *  SQLite en api/data/stats.db), pero DERIVADA de la tabla pases
 *  al vuelo — nada adicional que escribir:
 *
 *    - Nombre del género y estadísticas: reproducciones, tiempo
 *      total en antena, artistas únicos y última emisión.
 *    - Las ÚLTIMAS 10 reproducciones del género (descendentes:
 *      la más reciente primero), con el artista ENLAZADO a su
 *      ficha y votos 👍/👎 propios.
 *    - La LISTA DE LOS ÚLTIMOS 10 GÉNEROS EN ANTENA (cada uno
 *      enlaza su ficha) — pedido del administrador.
 *    - Botones para compartir en redes (neutros, a prueba de
 *      filtros — v0.1.11).
 *    - Umami: evento 'genero-visitado' con el slug.
 *
 *  Se llega aquí tocando una pastilla de género en la ficha de
 *  un artista, desde la lista de géneros recientes de otra ficha
 *  de género o desde el Top 25. SEO: og/twitter, JSON-LD, canonical
 *  y sitemap.php. La vista DENTRO de la app (sin cortar la radio)
 *  la sirve app.js con api/genero-data.php.
 * ============================================================
 */

require_once __DIR__ . '/api/stats-lib.php';

// ── Resolución del género ────────────────────────────────────

$slug  = trim((string)($_GET['g'] ?? ''));
$ficha = ($slug !== '') ? qcrStatsFichaGenero($slug) : null;

if (!$ficha) {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: public, max-age=300');
    ?><!doctype html>
<html lang="es" class="light" data-theme="light">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Género no encontrado — Que Chilero Radio</title>
    <meta name="robots" content="noindex, follow" />
    <link rel="icon" type="image/svg+xml" href="assets/img/favicon.svg" />
    <link rel="stylesheet" href="assets/css/app.css" />
    <style>
      html, body { margin: 0; padding: 0; min-height: 100%; }
      html.light, html.light body { background-color: #ffffff; color: #1a1a1a; }
      html.dark, html.dark body { background-color: #0a0a1a; color: #ffffff; }
    </style>
  </head>
  <body>
    <div class="min-h-screen flex items-center justify-center px-4">
      <div class="player-card rounded-2xl p-8 text-center max-w-md">
        <i class="fas fa-guitar text-3xl text-faint mb-3"></i>
        <h1 class="text-xl font-bold font-['Poppins'] text-brand mb-2">Este género todavía no tiene ficha</h1>
        <p class="text-sm text-muted mb-1">Las fichas de género aparecen en cuanto el género suena en la radio.</p>
        <p class="text-sm text-faint mb-6">Revisa el enlace o vuelve a la radio: tal vez ya esté en camino.</p>
        <a href="./" class="inline-flex items-center gap-2 px-4 py-2 rounded-full font-medium text-sm text-white" style="background-image:linear-gradient(to bottom right,#000080,#0000b3)">
          <i class="fas fa-arrow-left"></i> Volver a la radio
        </a>
      </div>
    </div>
  </body>
</html><?php
    exit;
}

$genero         = (string)$ficha['genero'];
$reproducciones = (int)$ficha['reproducciones'];
$segundos       = (int)$ficha['segundos'];
$artistasUnicos = (int)$ficha['artistas'];
$primera        = (int)$ficha['primera'];
$ultima         = (int)$ficha['ultima'];
$pases          = $ficha['pases'];
$recientes      = $ficha['recientes'];

// ── URLs absolutas (derivadas de la petición, igual que artista.php) ──
$scheme = 'http';
if ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['SERVER_PORT'] ?? '') === '443')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')) {
    $scheme = 'https';
}
$host = (string)($_SERVER['HTTP_HOST'] ?? '');
$basePath = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/genero.php'))), '/');
if ($basePath === '.') {
    $basePath = '';
}
$base = $scheme . '://' . $host . $basePath;
$canonical = $base . '/genero.php?g=' . rawurlencode($slug);
$ogAbsoluta = $base . '/assets/img/icon-512.png';

// ── Caché HTTP: ETag + Last-Modified (304 para crawlers) ──
$etag = '"g' . substr(md5($slug), 0, 8) . '-' . $ultima . '-' . $reproducciones . '"';
header('Cache-Control: public, max-age=60');
header('ETag: ' . $etag);
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $ultima) . ' GMT');
if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
    http_response_code(304);
    exit;
}

// ── Textos (helpers idénticos a artista.php) ──
function h(?string $t): string
{
    return htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');
}

$MESES = [1 => 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

function fechaCorta(int $ts, array $MESES): string
{
    $anio = (int)date('Y', $ts);
    $actual = (int)date('Y');
    return date('j', $ts) . ' ' . $MESES[(int)date('n', $ts)] . ($anio !== $actual ? ' ' . substr((string)$anio, -2) : '');
}

function segundosLegibles(int $s): string
{
    if ($s <= 0) {
        return '—';
    }
    $dias = intdiv($s, 86400);
    $horas = intdiv($s % 86400, 3600);
    $min = intdiv($s % 3600, 60);
    $partes = [];
    if ($dias > 0) {
        $partes[] = $dias . ($dias === 1 ? ' día' : ' días');
    }
    if ($horas > 0) {
        $partes[] = $horas . ($horas === 1 ? ' hora' : ' horas');
    }
    if ($min > 0) {
        $partes[] = $min . ($min === 1 ? ' minuto' : ' minutos');
    }
    if ($partes === []) {
        return 'menos de un minuto';
    }
    if (count($partes) === 1) {
        return $partes[0];
    }
    return implode(', ', array_slice($partes, 0, -1)) . ' y ' . end($partes);
}

$tiempoTotal = segundosLegibles($segundos);
$descripcion = "Lo mejor del género {$genero} en Que Chilero Radio: {$reproducciones} "
    . ($reproducciones === 1 ? 'reproducción' : 'reproducciones') . ' en antena de '
    . $artistasUnicos . ($artistasUnicos === 1 ? ' artista' : ' artistas')
    . ', sus últimas canciones y los géneros que suenan ahora.';

$shareAttrs = 'data-share-nombre="el género ' . h($genero) . '" data-share-url="' . h($canonical) . '"'
    . ' data-share-texto="Descubre el género ' . h($genero) . ' en Que Chilero Radio — Tu música, tu onda"';

$jsonld = json_encode([
    '@context'    => 'https://schema.org',
    '@type'       => 'WebPage',
    'name'        => 'Género ' . $genero,
    'url'         => $canonical,
    'image'       => $ogAbsoluta,
    'description' => $descripcion,
    'isPartOf'    => ['@type' => 'WebSite', 'name' => 'Que Chilero Radio', 'url' => $base . '/'],
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

?><!doctype html>
<html lang="es">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title><?php echo h($genero); ?> — Género — Que Chilero Radio</title>
    <meta name="description" content="<?php echo h($descripcion); ?>" />
    <link rel="canonical" href="<?php echo h($canonical); ?>" />

    <!-- Open Graph / Twitter -->
    <meta property="og:type" content="website" />
    <meta property="og:site_name" content="Que Chilero Radio" />
    <meta property="og:title" content="<?php echo h($genero); ?> — Género — Que Chilero Radio" />
    <meta property="og:description" content="<?php echo h($descripcion); ?>" />
    <meta property="og:url" content="<?php echo h($canonical); ?>" />
    <meta property="og:image" content="<?php echo h($ogAbsoluta); ?>" />
    <meta name="twitter:card" content="summary" />
    <meta name="twitter:title" content="<?php echo h($genero); ?> — Género — Que Chilero Radio" />
    <meta name="twitter:description" content="<?php echo h($descripcion); ?>" />
    <meta name="twitter:image" content="<?php echo h($ogAbsoluta); ?>" />

    <script type="application/ld+json"><?php echo $jsonld; ?></script>

    <!-- PWA + tema guardado ANTES de pintar (evita destello) -->
    <link rel="manifest" href="manifest.webmanifest" />
    <meta name="theme-color" content="#000080" />
    <link rel="icon" type="image/svg+xml" href="assets/img/favicon.svg" />
    <link rel="icon" type="image/png" sizes="32x32" href="assets/img/favicon-32.png" />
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
  <body data-page-tipo="genero" data-page-slug="<?php echo h($slug); ?>" <?php echo $shareAttrs; ?>>
    <div id="app" class="min-h-screen theme-transition">
      <!-- ═══════════ Header ═══════════ -->
      <header class="app-header sticky top-0 z-50 backdrop-blur-md border-b theme-transition">
        <div class="max-w-7xl mx-auto px-4 py-3 flex items-center justify-between">
          <a href="./" class="flex items-center gap-3">
            <img src="assets/img/icon-192.png" alt="Que Chilero Radio" class="w-12 h-12 rounded-full shadow-lg" />
            <div>
              <h2 class="text-xl font-bold font-['Poppins'] text-brand">Que Chilero Radio</h2>
              <p class="text-xs text-subtle">Tu música, tu onda 🎶</p>
            </div>
          </a>
          <button id="theme-toggle" class="theme-toggle p-2.5 rounded-full transition-all duration-300 hover:scale-110" aria-label="Cambiar tema">
            <i id="theme-toggle-icon" class="fas fa-moon text-lg"></i>
          </button>
        </div>
      </header>

      <main class="max-w-4xl mx-auto px-4 py-6 space-y-6">

        <!-- ═══════════ Cabecera de la ficha ═══════════ -->
        <section class="player-card rounded-2xl p-5 md:p-7 theme-transition">
          <div class="flex flex-col md:flex-row items-center md:items-start gap-5">
            <div class="ficha-portada flex-shrink-0">
              <div class="w-32 h-32 md:w-40 md:h-40 rounded-2xl flex items-center justify-center shadow-2xl ficha-portada-vacia">
                <i class="fas fa-guitar text-white text-3xl opacity-80"></i>
              </div>
            </div>

            <div class="flex-1 text-center md:text-left min-w-0">
              <h1 class="text-2xl md:text-4xl font-bold font-['Poppins'] text-brand mb-2"><?php echo h($genero); ?></h1>

              <p class="text-sm mb-1">
                <a href="./" class="ficha-volver">
                  <i class="fas fa-arrow-left"></i><span>Volver a la radio</span>
                </a>
              </p>
            </div>
          </div>
        </section>

        <!-- ═══════════ Estadísticas ═══════════ -->
        <section class="grid grid-cols-2 md:grid-cols-4 gap-3">
          <div class="ficha-stat rounded-2xl p-4 text-center theme-transition">
            <i class="fas fa-play"></i>
            <p class="ficha-stat-num"><?php echo $reproducciones; ?></p>
            <p class="ficha-stat-lbl"><?php echo $reproducciones === 1 ? 'reproducción' : 'reproducciones'; ?></p>
          </div>
          <div class="ficha-stat rounded-2xl p-4 text-center theme-transition">
            <i class="fas fa-hourglass-half"></i>
            <p class="ficha-stat-num ficha-stat-num-sm"><?php echo h($tiempoTotal); ?></p>
            <p class="ficha-stat-lbl">tiempo total en antena</p>
          </div>
          <div class="ficha-stat rounded-2xl p-4 text-center theme-transition">
            <i class="fas fa-microphone"></i>
            <p class="ficha-stat-num"><?php echo $artistasUnicos; ?></p>
            <p class="ficha-stat-lbl"><?php echo $artistasUnicos === 1 ? 'artista' : 'artistas distintos'; ?></p>
          </div>
          <div class="ficha-stat rounded-2xl p-4 text-center theme-transition">
            <i class="fas fa-bolt"></i>
            <p class="ficha-stat-num ficha-stat-num-sm"><?php echo h(fechaCorta($ultima, $MESES)); ?></p>
            <p class="ficha-stat-lbl">más reciente</p>
          </div>
        </section>

        <!-- ═══════════ Compartir en redes (botones neutros v0.1.11) ═══════════ -->
        <section class="ficha-compartir flex flex-wrap items-center justify-center md:justify-start gap-2">
          <button type="button" class="btn-compartir" data-red="whatsapp" aria-label="Compartir por WhatsApp"><i class="fab fa-whatsapp"></i></button>
          <button type="button" class="btn-compartir" data-red="facebook" aria-label="Compartir en Facebook"><i class="fab fa-facebook"></i></button>
          <button type="button" class="btn-compartir" data-red="x" aria-label="Compartir en X"><i class="fab fa-x-twitter"></i></button>
          <button type="button" class="btn-compartir" data-red="telegram" aria-label="Compartir por Telegram"><i class="fab fa-telegram"></i></button>
          <button id="compartir-copiar" type="button" class="btn-compartir" aria-label="Copiar enlace"><i class="far fa-copy"></i></button>
          <button id="compartir-nativo" type="button" class="btn-compartir hidden" aria-label="Compartir"><i class="fas fa-share-alt"></i></button>
        </section>

        <!-- ═══════════ Últimas 10 reproducciones del género ═══════════ -->
        <section>
          <h3 class="text-xl font-bold font-['Poppins'] mb-1 flex items-center gap-2 text-brand">
            <i class="fas fa-history"></i>
            Últimas reproducciones del género
          </h3>

          <?php if ($pases) { ?>
          <div class="list-card rounded-2xl overflow-hidden border theme-transition">
            <div id="ficha-pases" class="divide-y divide-gray-200/50">
              <?php foreach ($pases as $pase) { ?>
              <div class="flex items-center gap-3 md:gap-4 p-3 md:p-4">
                <div class="flex-shrink-0 w-14 md:w-20 text-center">
                  <p class="text-sm font-mono text-faint leading-tight"><?php echo h(date('H:i', (int)$pase['ts'])); ?></p>
                  <p class="text-[11px] text-faint leading-tight"><?php echo h(fechaCorta((int)$pase['ts'], $MESES)); ?></p>
                </div>
                <div class="flex-1 min-w-0">
                  <p class="font-medium truncate"><?php echo h($pase['titulo']); ?></p>
                  <?php if ((string)$pase['artista'] !== '') { ?>
                  <p class="text-xs truncate text-subtle">
                    <?php if ((string)$pase['artista_slug'] !== '') { ?>
                    <a href="./artista.php?a=<?php echo h($pase['artista_slug']); ?>" class="ficha-link"><i class="fas fa-microphone mr-1 text-[10px]"></i><?php echo h($pase['artista']); ?></a>
                    <?php } else { ?>
                    <i class="fas fa-microphone mr-1 text-[10px]"></i><?php echo h($pase['artista']); ?>
                    <?php } ?>
                  </p>
                  <?php } ?>
                  <?php if ((string)$pase['album'] !== '') { ?>
                  <p class="text-xs truncate text-subtle"><i class="fas fa-compact-disc mr-1 text-[10px]"></i><?php echo h($pase['album']); ?></p>
                  <?php } ?>
                </div>
                <div class="flex items-center gap-2 flex-shrink-0">
                  <?php if ((int)$pase['duracion'] > 0) { ?>
                  <span class="text-xs px-2 py-0.5 rounded-full hidden md:inline pill-soft"><i class="fas fa-clock mr-1 text-[10px]"></i><?php echo h(date('i:s', (int)$pase['duracion'])); ?></span>
                  <?php } ?>
                  <?php if ((string)$pase['artista'] !== '') { ?>
                  <button type="button" data-vote="like" data-artist="<?php echo h($pase['artista']); ?>" data-title="<?php echo h($pase['titulo']); ?>" data-itemid="<?php echo h($pase['itemid']); ?>"
                          class="vote-btn vote-btn-inactive px-2 py-1 text-xs" aria-label="Me gusta">
                    <i class="far fa-thumbs-up"></i>
                  </button>
                  <button type="button" data-vote="dislike" data-artist="<?php echo h($pase['artista']); ?>" data-title="<?php echo h($pase['titulo']); ?>" data-itemid="<?php echo h($pase['itemid']); ?>"
                          class="vote-btn vote-btn-inactive px-2 py-1 text-xs" aria-label="No me gusta">
                    <i class="far fa-thumbs-down"></i>
                  </button>
                  <?php } ?>
                </div>
              </div>
              <?php } ?>
            </div>
          </div>
          <?php } else { ?>
          <div class="list-card rounded-2xl p-8 text-center text-faint theme-transition">
            <i class="fas fa-history text-3xl mb-2"></i>
            <p>Aún no hay pases detallados para este género.</p>
          </div>
          <?php } ?>
        </section>

        <!-- ═══════════ Últimos géneros en antena (la lista de los
             últimos 10 géneros musicales — pedido del administrador) ═══════════ -->
        <?php if ($recientes) { ?>
        <section>
          <h3 class="text-xl font-bold font-['Poppins'] mb-3 flex items-center gap-2 text-brand">
            <i class="fas fa-guitar"></i>
            Últimos géneros en antena
          </h3>
          <div class="flex flex-wrap items-center gap-2">
            <?php foreach ($recientes as $r) { ?>
            <a href="./genero.php?g=<?php echo h($r['slug']); ?>" class="pill pill-genero" <?php
                if ((string)$r['slug'] === $slug) { echo 'aria-current="page"'; } ?>><?php echo h($r['nombre']); ?></a>
            <?php } ?>
          </div>
        </section>
        <?php } ?>
      </main>

      <!-- ═══════════ Footer ═══════════ -->
      <footer class="app-footer mt-8 border-t theme-transition">
        <div class="max-w-7xl mx-auto px-4 py-6">
          <div class="flex flex-col md:flex-row items-center justify-between gap-4">
            <div class="flex items-center gap-3">
              <img src="assets/img/icon-192.png" alt="Que Chilero Radio" class="w-8 h-8 rounded-full" />
              <span class="font-semibold font-['Poppins'] text-brand">Que Chilero Radio</span>
            </div>
            <p class="text-sm text-faint">
              Tu música, tu onda 🎶
            </p>
            <p class="text-sm text-faint">
              © <span id="footer-year"></span> Que Chilero Radio.
            </p>
          </div>
        </div>
      </footer>
    </div>

    <script src="assets/js/ficha.js" defer></script>
    <script defer src="https://stats.blogsdeguatemala.com/script.js" data-website-id="b844201b-c1e8-4e88-9b67-20a6109583ce"></script>
  </body>
</html>
