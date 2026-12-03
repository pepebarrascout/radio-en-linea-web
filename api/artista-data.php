<?php
/**
 * ============================================================
 *  Que Chilero Radio — API JSON de la ficha de artista (v0.1.10)
 * ============================================================
 *  Alimenta la vista de ficha DENTRO del SPA (app.js): al tocar
 *  un artista de la pestaña Música, la ficha se muestra en la
 *  misma página y la radio JAMÁS se interrumpe — el mismo
 *  criterio de las pestañas internas (v0.1.8).
 *
 *      GET api/artista-data.php?a={slug}
 *
 *    200 → { ok:true, ficha:{ nombre, slug, generos[],
 *            reproducciones, segundos, primera, ultima,
 *            imagen, url }, pases:[...] }
 *    404 → { ok:false, error:'ficha_no_encontrada' }
 *
 *  LECTURA PURA (escritor único, v0.1.9.1): comparte el mismo
 *  camino de lectura que artista.php vía stats-lib.php. Los
 *  votos van por api/vote.php y NO tocan esta base de datos.
 *
 *  artista.php sigue existiendo como página directa (SEO:
 *  og/twitter/JSON-LD/canonical/ETag-304/sitemap); este endpoint
 *  solo le agrega la variante JSON para el navegador.
 * ============================================================
 */

require_once __DIR__ . '/stats-lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$slug = trim((string)($_GET['a'] ?? ''));
$ficha = ($slug !== '') ? qcrStatsFichaPorSlug($slug) : null;

if (!$ficha) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'ficha_no_encontrada'], JSON_UNESCAPED_UNICODE);
    exit;
}

$artista = $ficha['artista'];
$clave   = (string)$artista['clave'];

// ── URL absoluta para compartir (sin dominios en el código:
//    se deriva de la petición, igual que en artista.php) ──
$scheme = 'http';
if ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['SERVER_PORT'] ?? '') === '443')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')) {
    $scheme = 'https';
}
$host     = (string)($_SERVER['HTTP_HOST'] ?? '');
$basePath = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/api/artista-data.php'))), '/');
// El endpoint vive en api/: subir un nivel para quedar en la raíz de la web
if ($basePath === '.' || $basePath === '') {
    $basePath = '';
} else {
    $basePath = preg_replace('#/api$#', '', $basePath);
}
$base      = $scheme . '://' . $host . $basePath;
$canonical = $base . '/artista.php?a=' . rawurlencode((string)$artista['slug']);

// ── Imagen del primer álbum (og:image); null → la vista usa el icono ──
$imagen = qcrStatsOgUrlRelativa($clave, (int)$artista['og_estado']);

// ── Géneros acumulados CON SLUG (v0.1.12): la pastilla de género
//    de la ficha es un ENLACE a la ficha del género ──
$generos = json_decode((string)$artista['generos'], true);
if (!is_array($generos)) {
    $generos = [];
}
$generos = array_values(array_filter(array_map(
    static function ($g) {
        $g = trim((string)$g);
        return $g === '' ? null : ['nombre' => $g, 'slug' => qcrStatsSlugDeGenero($g)];
    },
    array_slice($generos, 0, 6)
)));

// ── Pases DESCENDENTES (v0.1.12: el más reciente primero), tal
//    cual artista.php. Cada pase lleva el slug de su género para
//    que su pastilla también abra la ficha del género. ──
$pases = array_map(
    static function ($p) {
        return [
            'titulo'     => (string)$p['titulo'],
            'album'      => (string)$p['album'],
            'genero'     => (string)$p['genero'],
            'generoSlug' => (string)$p['genero'] !== '' ? qcrStatsSlugDeGenero((string)$p['genero']) : '',
            'duracion'   => (int)$p['duracion'],
            'ts'         => (int)$p['ts'],
            'itemid'     => (string)$p['itemid'],
        ];
    },
    $ficha['pases']
);

echo json_encode(
    [
        'ok'    => true,
        'ficha' => [
            'nombre'         => (string)$artista['nombre'],
            'slug'           => (string)$artista['slug'],
            'generos'        => $generos,
            'reproducciones' => (int)$artista['reproducciones'],
            'segundos'       => (int)$artista['segundos'],
            'primera'        => (int)$artista['primera'],
            'ultima'         => (int)$artista['ultima'],
            'imagen'         => $imagen,          // './api/artist-img/{clave}.jpg' | null
            'url'            => $canonical,       // URL absoluta de la ficha (compartir)
        ],
        'pases' => $pases,
    ],
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
);
