<?php
/**
 * ============================================================
 *  Que Chilero Radio — Sitemap dinámico (v0.1.12)
 * ============================================================
 *  sitemap.php sirve el mapa del sitio COMPLETO desde SQLite:
 *
 *    - La página principal de la radio (prioridad máxima).
 *    - La ficha del Top 25 (top25.php).
 *    - TODAS las fichas de artista existentes (artista.php?a=slug)
 *      con su lastmod real (última reproducción registrada).
 *    - TODAS las fichas de género (genero.php?g=slug) con su
 *      lastmod real (último pase del género).
 *
 *  v0.1.12 — HORA DE GUATEMALA: el lastmod sale con el desfase
 *  real del sitio (-06:00, America/Guatemala) y NO en UTC
 *  (+00:00, como antes). Los buscadores comparan el lastmod con
 *  la hora del contenido: ahora la hora que ven es la que tienen
 *  las emisiones. Se añaden además las fichas nuevas (género y
 *  Top 25) y priority/changefreq para una indexación correcta.
 *
 *  Las fichas nacen con la primera reproducción registrada, así
 *  que el sitemap crece solo, siempre fresco y sin tareas extra:
 *  el cron ya alimenta la base de datos cada minuto (v0.1.9.1:
 *  escritor único + reconciliación, la web solo lee).
 *
 *  v0.1.9.1 — el XML SIEMPRE es válido, incluso cuando la base de
 *  datos aún no existe (rama 503 con elemento raíz y Retry-After).
 *
 *  Sin dominios hardcodeados: la base se deriva de la petición
 *  (val con dominio raíz o subcarpeta). Para crawlers lleva ETag
 *  + Last-Modified (304 barato en re-visitas).
 *
 *  URL para Search Console: https://TU-DOMINIO/sitemap.php
 *  (ver robots.txt y README).
 * ============================================================
 */

require_once __DIR__ . '/api/stats-lib.php';

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=1800');

// ── Hora de GUATEMALA (v0.1.12): el desfase -06:00 real del sitio.
//    El formato W3C con offset explícito (-06:00) es exactamente lo
//    que los buscadores esperan en <lastmod>. ──
function qcrSitemapFechaW3C(int $ts): string
{
    static $tz = null;
    if ($tz === null) {
        $tz = new DateTimeZone('America/Guatemala');
    }
    $dt = new DateTime('@' . $ts);
    $dt->setTimezone($tz);
    return $dt->format('Y-m-d\TH:i:sP');
}

$filas = qcrStatsFilasSitemap();
$generos = ($filas !== null) ? qcrStatsFilasSitemapGeneros() : null;

if ($filas === null) {
    // Sin base de datos disponible (todavía no nació ninguna ficha):
    // se responde con XML VÁLIDO (elemento raíz urlset) y estado 503
    // "reintenta más tarde". Antes se enviaba solo la declaración +
    // un comentario SIN raíz, y los parsers devolvían el error
    // "Start tag expected, '<' not found" — v0.1.9.1 lo corrige.
    http_response_code(503);
    header('Retry-After: 300');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    echo "  <!-- sitemap temporalmente no disponible: aún no hay fichas en la base de datos -->\n";
    echo "</urlset>\n";
    exit;
}

// ── Base absoluta derivada de la petición (nunca hardcodeada) ──
$scheme = 'http';
if ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['SERVER_PORT'] ?? '') === '443')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')) {
    $scheme = 'https';
}
$host = (string)($_SERVER['HTTP_HOST'] ?? '');
if ($host === '') {
    http_response_code(503);
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    echo "  <!-- sitemap solo disponible por HTTP -->\n";
    echo "</urlset>\n";
    exit;
}
$basePath = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/sitemap.php'))), '/');
if ($basePath === '.') {
    $basePath = '';
}
$base = $scheme . '://' . $host . $basePath;

// ── XML ──
// [loc, lastmod(ts|null), priority, changefreq]
$urls = [
    [$base . '/', null, '1.0', 'daily'],
    // v0.1.12: la ficha del Top 25 (se actualiza con cada pase)
    [$base . '/top25.php', null, '0.9', 'daily'],
];

$maxUltima = 0;
foreach ($filas as $fila) {
    $slug = (string)$fila['slug'];
    if ($slug === '' || !preg_match('/^[a-z0-9-]{1,100}$/', $slug)) {
        continue;   // defensa en profundidad: el slug nace validado
    }
    $ultima = (int)$fila['ultima'];
    if ($ultima > $maxUltima) {
        $maxUltima = $ultima;
    }
    $urls[] = [
        $base . '/artista.php?a=' . rawurlencode($slug),
        $ultima > 0 ? $ultima : null,
        '0.8',
        'daily',
    ];
}

// v0.1.12: fichas de GÉNERO (deduplicadas por slug con el mismo
// criterio que genero.php; el lastmod = último pase del género)
if (is_array($generos)) {
    foreach ($generos as $fila) {
        $slug = (string)$fila['slug'];
        if ($slug === '' || !preg_match('/^[a-z0-9-]{1,100}$/', $slug)) {
            continue;
        }
        $ultima = (int)$fila['ultima'];
        if ($ultima > $maxUltima) {
            $maxUltima = $ultima;
        }
        $urls[] = [
            $base . '/genero.php?g=' . rawurlencode($slug),
            $ultima > 0 ? $ultima : null,
            '0.7',
            'daily',
        ];
    }
}

// El Top 25 cambia con cada pase: su lastmod es la última emisión
// de toda la radio (si hay). La portada queda sin lastmod explícito
// (Google la considera viva con changefreq daily).
$lastmodTop25 = $maxUltima > 0 ? $maxUltima : null;
foreach ($urls as $i => $u) {
    if ($u[0] === $base . '/top25.php') {
        $urls[$i][1] = $lastmodTop25;
    }
}

$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
$xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $u) {
    $xml .= "  <url>\n";
    $xml .= '    <loc>' . htmlspecialchars($u[0], ENT_XML1, 'UTF-8') . "</loc>\n";
    if ($u[1] !== null && $u[1] > 0) {
        // v0.1.12: hora de Guatemala (-06:00), no UTC
        $xml .= '    <lastmod>' . qcrSitemapFechaW3C((int)$u[1]) . "</lastmod>\n";
    }
    $xml .= '    <changefreq>' . $u[3] . "</changefreq>\n";
    $xml .= '    <priority>' . $u[2] . "</priority>\n";
    $xml .= "  </url>\n";
}
$xml .= '</urlset>' . "\n";

// ── ETag + 304 (re-visitas baratas para los buscadores) ──
$etag = '"sm' . substr(md5($xml), 0, 20) . '"';
header('ETag: ' . $etag);
if ($maxUltima > 0) {
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $maxUltima) . ' GMT');
}
if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
    http_response_code(304);
    exit;
}

echo $xml;
