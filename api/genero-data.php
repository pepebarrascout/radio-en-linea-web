<?php
/**
 * ============================================================
 *  Que Chilero Radio — API JSON de la ficha de género (v0.1.12)
 * ============================================================
 *  Alimenta la vista de género DENTRO del SPA (app.js): al tocar
 *  una pastilla de género en la ficha de un artista, la ficha del
 *  género se muestra en la misma página y la radio JAMÁS se
 *  interrumpe — el mismo criterio de las pestañas (v0.1.8) y de
 *  la ficha de artista (v0.1.10).
 *
 *      GET api/genero-data.php?g={slug}
 *
 *    200 → { ok:true, ficha:{ genero, slug, reproducciones,
 *            segundos, artistas, primera, ultima, recientes[],
 *            url }, pases:[... con artista y artista_slug] }
 *    404 → { ok:false, error:'genero_no_encontrado' }
 *
 *  LECTURA PURA (escritor único, v0.1.9.1): comparte el mismo
 *  camino de lectura que genero.php vía stats-lib.php — los
 *  agregados del género derivan de la tabla pases al vuelo.
 *
 *  genero.php sigue existiendo como página directa (SEO); este
 *  endpoint solo agrega la variante JSON para el navegador.
 * ============================================================
 */

require_once __DIR__ . '/stats-lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$slug  = trim((string)($_GET['g'] ?? ''));
$ficha = ($slug !== '') ? qcrStatsFichaGenero($slug) : null;

if (!$ficha) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'genero_no_encontrado'], JSON_UNESCAPED_UNICODE);
    exit;
}

// ── URL absoluta para compartir (derivada de la petición, igual
//    que en artista-data.php) ──
$scheme = 'http';
if ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['SERVER_PORT'] ?? '') === '443')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')) {
    $scheme = 'https';
}
$host     = (string)($_SERVER['HTTP_HOST'] ?? '');
$basePath = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/api/genero-data.php'))), '/');
if ($basePath === '.' || $basePath === '') {
    $basePath = '';
} else {
    $basePath = preg_replace('#/api$#', '', $basePath);
}
$base      = $scheme . '://' . $host . $basePath;
$canonical = $base . '/genero.php?g=' . rawurlencode((string)$ficha['slug']);

echo json_encode(
    [
        'ok'    => true,
        'ficha' => [
            'genero'         => (string)$ficha['genero'],
            'slug'           => (string)$ficha['slug'],
            'reproducciones' => (int)$ficha['reproducciones'],
            'segundos'       => (int)$ficha['segundos'],
            'artistas'       => (int)$ficha['artistas'],
            'primera'        => (int)$ficha['primera'],
            'ultima'         => (int)$ficha['ultima'],
            // Los últimos géneros en antena (la lista de los últimos
            // 10 géneros musicales que pide la ficha de género)
            'recientes'      => array_map(
                static function ($r) {
                    return [
                        'nombre'         => (string)$r['nombre'],
                        'slug'           => (string)$r['slug'],
                        'reproducciones' => (int)$r['reproducciones'],
                        'ultima'         => (int)$r['ultima'],
                    ];
                },
                $ficha['recientes']
            ),
            'url'            => $canonical,
        ],
        'pases' => array_map(
            static function ($p) {
                return [
                    'titulo'       => (string)$p['titulo'],
                    'album'        => (string)$p['album'],
                    'duracion'     => (int)$p['duracion'],
                    'ts'           => (int)$p['ts'],
                    'itemid'       => (string)$p['itemid'],
                    'artista'      => (string)$p['artista'],
                    'artista_slug' => (string)$p['artista_slug'],
                ];
            },
            $ficha['pases']
        ),
    ],
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
);
