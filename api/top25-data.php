<?php
/**
 * ============================================================
 *  Que Chilero Radio — API JSON del TOP 25 (v0.1.12)
 * ============================================================
 *  Alimenta la vista del Top 25 DENTRO del SPA (app.js): las tres
 *  pastillas de la pestaña Reproductor («Top 25 · Artistas»,
 *  «Top 25 · Canciones», «Top 25 · Géneros») abren esta ficha
 *  AQUÍ, sin navegar — la radio JAMÁS se interrumpe (mismo
 *  criterio de las pestañas y de las fichas).
 *
 *      GET api/top25-data.php
 *
 *    200 → { ok:true, top:{ desde, hasta, resumen{},
 *            artistas[], canciones[], generos[] } }
 *    503 → { ok:false, error:'top_no_disponible' }
 *
 *  Ventana MÓVIL de los ÚLTIMOS 12 MESES sobre la tabla pases:
 *  solo cuentan las emisiones con ts >= ahora - 365 días y NADA
 *  se acumula más allá del año (pedido del administrador) — la
 *  ventana se desliza sola con el paso de los días.
 *
 *  LECTURA PURA (escritor único, v0.1.9.1): comparte el camino de
 *  lectura de top25.php vía stats-lib.php.
 *
 *  top25.php sigue existiendo como página directa (SEO); este
 *  endpoint solo agrega la variante JSON para el navegador.
 * ============================================================
 */

require_once __DIR__ . '/stats-lib.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$top = qcrStatsTop25();

if (!$top) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'top_no_disponible'], JSON_UNESCAPED_UNICODE);
    exit;
}

// ── URL absoluta para compartir (derivada de la petición) ──
$scheme = 'http';
if ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['SERVER_PORT'] ?? '') === '443')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')) {
    $scheme = 'https';
}
$host     = (string)($_SERVER['HTTP_HOST'] ?? '');
$basePath = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/api/top25-data.php'))), '/');
if ($basePath === '.' || $basePath === '') {
    $basePath = '';
} else {
    $basePath = preg_replace('#/api$#', '', $basePath);
}
$base      = $scheme . '://' . $host . $basePath;
$canonical = $base . '/top25.php';

echo json_encode(
    [
        'ok'  => true,
        'top' => [
            'desde'    => (int)$top['desde'],
            'hasta'    => (int)$top['hasta'],
            'url'      => $canonical,
            'resumen'  => $top['resumen'],
            'artistas' => array_map(
                static function ($a) {
                    return [
                        'nombre'         => (string)$a['nombre'],
                        'slug'           => (string)$a['slug'],
                        'reproducciones' => (int)$a['reproducciones'],
                        'ultima'         => (int)$a['ultima'],
                    ];
                },
                $top['artistas']
            ),
            'canciones' => array_map(
                static function ($c) {
                    return [
                        'titulo'         => (string)$c['titulo'],
                        'artista'        => (string)$c['artista'],
                        'artista_slug'   => (string)$c['artista_slug'],
                        'reproducciones' => (int)$c['reproducciones'],
                    ];
                },
                $top['canciones']
            ),
            'generos' => array_map(
                static function ($g) {
                    return [
                        'nombre'         => (string)$g['nombre'],
                        'slug'           => (string)$g['slug'],
                        'reproducciones' => (int)$g['reproducciones'],
                    ];
                },
                $top['generos']
            ),
        ],
    ],
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
);
