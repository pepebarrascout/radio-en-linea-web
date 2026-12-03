<?php
/**
 * ============================================================
 *  Que Chilero Radio — Ficha pública del TOP 25 (v0.1.12)
 * ============================================================
 *      top25.php
 *
 *  Una sola ficha con TRES listas de LO MÁS ESCUCHADO en los
 *  ÚLTIMOS 12 MESES (ventana móvil sobre la tabla pases — nada
 *  se acumula más allá del año, pedido del administrador):
 *
 *    1. Los 25 ARTISTAS más escuchados  → clic: ficha del artista.
 *    2. Las 25 CANCIONES más escuchadas → clic: ficha del artista
 *       que la canta.
 *    3. Los 25 GÉNEROS más escuchados   → clic: ficha del género.
 *
 *  La ventana se recalcula al vuelo con cada visita (desde = ahora
 *  - 365 días): con el paso de los días las emisiones viejas dejan
 *  de contar solas, sin ningún mantenimiento.
 *
 *  Se llega aquí con las TRES PASTILLAS de la pestaña Reproductor
 *  («Top 25 · Artistas / Canciones / Géneros»), que abren la vista
 *  DENTRO de la app (app.js + api/top25-data.php) sin cortar la
 *  radio. SEO: og/twitter, JSON-LD, canonical y sitemap.php.
 * ============================================================
 */

require_once __DIR__ . '/api/stats-lib.php';

$top = qcrStatsTop25();

if (!$top) {
    http_response_code(503);
    header('Retry-After: 300');
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    ?><!doctype html>
<html lang="es" class="light" data-theme="light">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Top 25 — Que Chilero Radio</title>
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
        <i class="fas fa-trophy text-3xl text-faint mb-3"></i>
        <h1 class="text-xl font-bold font-['Poppins'] text-brand mb-2">El Top 25 aún no tiene datos</h1>
        <p class="text-sm text-muted mb-1">Aparece en cuanto el cron registre las primeras reproducciones.</p>
        <p class="text-sm text-faint mb-6">Vuelve a la radio y dale unos minutos.</p>
        <a href="./" class="inline-flex items-center gap-2 px-4 py-2 rounded-full font-medium text-sm text-white" style="background-image:linear-gradient(to bottom right,#000080,#0000b3)">
          <i class="fas fa-arrow-left"></i> Volver a la radio
        </a>
      </div>
    </div>
  </body>
</html><?php
    exit;
}

$desde   = (int)$top['desde'];
$artistas = $top['artistas'];
$canciones = $top['canciones'];
$generos  = $top['generos'];
$resumen  = $top['resumen'];

// ── URLs absolutas (derivadas de la petición, igual que artista.php) ──
$scheme = 'http';
if ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['SERVER_PORT'] ?? '') === '443')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')) {
    $scheme = 'https';
}
$host = (string)($_SERVER['HTTP_HOST'] ?? '');
$basePath = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/top25.php'))), '/');
if ($basePath === '.') {
    $basePath = '';
}
$base = $scheme . '://' . $host . $basePath;
$canonical = $base . '/top25.php';
$ogAbsoluta = $base . '/assets/img/icon-512.png';

// ── Caché HTTP ──
$etag = '"t25-' . $resumen['pases'] . '-' . $resumen['artistas'] . '-' . (int)($resumen['canciones']) . '"';
header('Cache-Control: public, max-age=300');
header('ETag: ' . $etag);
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

$descripcion = 'El Top 25 de Que Chilero Radio: los 25 artistas, las 25 canciones y los 25 géneros '
    . 'más escuchados en los últimos 12 meses. Lo que suena, contado con las reproducciones reales de la radio.';

$shareAttrs = 'data-share-nombre="el Top 25" data-share-url="' . h($canonical) . '"'
    . ' data-share-texto="El Top 25 de Que Chilero Radio — Lo más escuchado en los últimos 12 meses"';

$jsonld = json_encode([
    '@context'    => 'https://schema.org',
    '@type'       => 'WebPage',
    'name'        => 'Top 25 — Lo más escuchado',
    'url'         => $canonical,
    'image'       => $ogAbsoluta,
    'description' => $descripcion,
    'isPartOf'    => ['@type' => 'WebSite', 'name' => 'Que Chilero Radio', 'url' => $base . '/'],
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

/** Fila de un top (posición, contenido, enlace y conteo). */
function topFila(int $pos, string $textoPrincipal, string $textoSecundario, string $url, string $claseLink, int $c): string
{
    $enlace = $url !== '';
    $principal = $enlace
        ? '<a href="' . h($url) . '" class="' . h($claseLink) . '">' . h($textoPrincipal) . '</a>'
        : h($textoPrincipal);
    $sec = $textoSecundario !== '' ? '<p class="text-xs truncate text-subtle">' . h($textoSecundario) . '</p>' : '';
    return '' .
        '<div class="row flex items-center gap-3 md:gap-4 p-3 md:p-4">' .
        '<span class="top25-pos">' . $pos . '</span>' .
        '<div class="flex-1 min-w-0">' .
        $principal . $sec .
        '</div>' .
        '<span class="top25-conteo">' . $c . ($c === 1 ? ' reproducción' : ' reproducciones') . '</span>' .
        '</div>';
}

?><!doctype html>
<html lang="es">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Top 25 — Lo más escuchado — Que Chilero Radio</title>
    <meta name="description" content="<?php echo h($descripcion); ?>" />
    <link rel="canonical" href="<?php echo h($canonical); ?>" />

    <!-- Open Graph / Twitter -->
    <meta property="og:type" content="website" />
    <meta property="og:site_name" content="Que Chilero Radio" />
    <meta property="og:title" content="Top 25 — Lo más escuchado — Que Chilero Radio" />
    <meta property="og:description" content="<?php echo h($descripcion); ?>" />
    <meta property="og:url" content="<?php echo h($canonical); ?>" />
    <meta property="og:image" content="<?php echo h($ogAbsoluta); ?>" />
    <meta name="twitter:card" content="summary" />
    <meta name="twitter:title" content="Top 25 — Lo más escuchado — Que Chilero Radio" />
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
  <body data-page-tipo="top25" <?php echo $shareAttrs; ?>>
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

        <!-- ═══════════ Cabecera ═══════════ -->
        <section class="player-card rounded-2xl p-5 md:p-7 theme-transition">
          <div class="flex flex-col md:flex-row items-center md:items-start gap-5">
            <div class="ficha-portada flex-shrink-0">
              <div class="w-32 h-32 md:w-40 md:h-40 rounded-2xl flex items-center justify-center shadow-2xl ficha-portada-vacia">
                <i class="fas fa-trophy text-white text-3xl opacity-80"></i>
              </div>
            </div>

            <div class="flex-1 text-center md:text-left min-w-0">
              <h1 class="text-2xl md:text-4xl font-bold font-['Poppins'] text-brand mb-1">Top 25</h1>
              <p class="text-sm md:text-base text-muted mb-2">Lo más escuchado en los últimos 12 meses</p>
              <p class="text-xs text-faint mb-3">
                Ventana móvil: del <?php echo h(fechaCorta($desde, $MESES)); ?> a hoy.
                Al cumplir un año, una emisión deja de contar.
              </p>

              <p class="text-sm mb-1">
                <a href="./" class="ficha-volver">
                  <i class="fas fa-arrow-left"></i><span>Volver a la radio</span>
                </a>
              </p>
            </div>
          </div>
        </section>

        <!-- ═══════════ Estadísticas de la ventana ═══════════ -->
        <section class="grid grid-cols-2 md:grid-cols-4 gap-3">
          <div class="ficha-stat rounded-2xl p-4 text-center theme-transition">
            <i class="fas fa-play"></i>
            <p class="ficha-stat-num"><?php echo (int)$resumen['pases']; ?></p>
            <p class="ficha-stat-lbl">reproducciones (12 meses)</p>
          </div>
          <div class="ficha-stat rounded-2xl p-4 text-center theme-transition">
            <i class="fas fa-microphone"></i>
            <p class="ficha-stat-num"><?php echo (int)$resumen['artistas']; ?></p>
            <p class="ficha-stat-lbl">artistas distintos</p>
          </div>
          <div class="ficha-stat rounded-2xl p-4 text-center theme-transition">
            <i class="fas fa-music"></i>
            <p class="ficha-stat-num"><?php echo (int)$resumen['canciones']; ?></p>
            <p class="ficha-stat-lbl">canciones distintas</p>
          </div>
          <div class="ficha-stat rounded-2xl p-4 text-center theme-transition">
            <i class="fas fa-guitar"></i>
            <p class="ficha-stat-num"><?php echo (int)$resumen['generos']; ?></p>
            <p class="ficha-stat-lbl">géneros distintos</p>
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

        <!-- ═══════════ 1. Los 25 artistas más escuchados ═══════════ -->
        <section id="top-artistas">
          <h3 class="text-xl font-bold font-['Poppins'] mb-3 flex items-center gap-2 text-brand">
            <i class="fas fa-microphone"></i>
            Los 25 artistas más escuchados
          </h3>
          <?php if ($artistas) { ?>
          <div class="list-card rounded-2xl overflow-hidden border theme-transition">
            <?php $pos = 0; foreach ($artistas as $a) { $pos++; echo topFila(
                $pos,
                (string)$a['nombre'],
                '',
                (string)$a['slug'] !== '' ? './artista.php?a=' . rawurlencode((string)$a['slug']) : '',
                'ficha-link top25-link',
                (int)$a['reproducciones']
            ); } ?>
          </div>
          <?php } else { ?>
          <div class="list-card rounded-2xl p-8 text-center text-faint theme-transition"><i class="fas fa-microphone text-3xl mb-2"></i><p>Aún no hay reproducciones en la ventana de 12 meses.</p></div>
          <?php } ?>
        </section>

        <!-- ═══════════ 2. Las 25 canciones más escuchadas ═══════════ -->
        <section id="top-canciones">
          <h3 class="text-xl font-bold font-['Poppins'] mb-3 flex items-center gap-2 text-brand">
            <i class="fas fa-music"></i>
            Las 25 canciones más escuchadas
          </h3>
          <?php if ($canciones) { ?>
          <div class="list-card rounded-2xl overflow-hidden border theme-transition">
            <?php $pos = 0; foreach ($canciones as $c) { $pos++; echo topFila(
                $pos,
                (string)$c['titulo'],
                (string)$c['artista'],
                (string)$c['artista_slug'] !== '' ? './artista.php?a=' . rawurlencode((string)$c['artista_slug']) : '',
                'ficha-link top25-link',
                (int)$c['reproducciones']
            ); } ?>
          </div>
          <?php } else { ?>
          <div class="list-card rounded-2xl p-8 text-center text-faint theme-transition"><i class="fas fa-music text-3xl mb-2"></i><p>Aún no hay reproducciones en la ventana de 12 meses.</p></div>
          <?php } ?>
        </section>

        <!-- ═══════════ 3. Los 25 géneros más escuchados ═══════════ -->
        <section id="top-generos">
          <h3 class="text-xl font-bold font-['Poppins'] mb-3 flex items-center gap-2 text-brand">
            <i class="fas fa-guitar"></i>
            Los 25 géneros más escuchados
          </h3>
          <?php if ($generos) { ?>
          <div class="list-card rounded-2xl overflow-hidden border theme-transition">
            <?php $pos = 0; foreach ($generos as $g) { $pos++; echo topFila(
                $pos,
                (string)$g['nombre'],
                '',
                './genero.php?g=' . rawurlencode((string)$g['slug']),
                'ficha-link top25-link',
                (int)$g['reproducciones']
            ); } ?>
          </div>
          <?php } else { ?>
          <div class="list-card rounded-2xl p-8 text-center text-faint theme-transition"><i class="fas fa-guitar text-3xl mb-2"></i><p>Aún no hay géneros registrados en la ventana de 12 meses.</p></div>
          <?php } ?>
        </section>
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
