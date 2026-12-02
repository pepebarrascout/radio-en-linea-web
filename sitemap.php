<?php
/**
 * ============================================================
 *  Que Chilero Radio — Sitemap dinámico (v0.1.9)
 * ============================================================
 *  sitemap.php sirve el mapa del sitio COMPLETO desde SQLite:
 *
 *    - La página principal de la radio.
 *    - TODAS las fichas de artista existentes (artista.php?a=slug)
 *      con su lastmod real (última reproducción registrada).
 *
 *  Las fichas nacen con la primera reproducción registrada, así
 *  que el sitemap crece solo, siempre fresco y sin tareas extra:
 *  el cron ya alimenta la base de datos cada minuto (v0.1.9.1:
 *  escritor único + reconciliación, la web solo lee).
 *
 *  v0.1.9.1 — el XML SIEMPRE es válido, incluso cuando la base de
 *  datos aún no existe (rama 503 con elemento raíz y Retry-After:
 *  antes emitía un documento sin raíz y los navegadores mostraban
 *  "Start tag expected, '<' not found" en la línea 3).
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

$filas = qcrStatsFilasSitemap();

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
$urls = [
    [
        'loc'     => $base . '/',
        'lastmod' => null,
    ],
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
        'loc'     => $base . '/artista.php?a=' . rawurlencode($slug),
        'lastmod' => $ultima > 0 ? gmdate('Y-m-d\TH:i:s', $ultima) . '+00:00' : null,
    ];
}

$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
$xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as $u) {
    $xml .= "  <url>\n";
    $xml .= '    <loc>' . htmlspecialchars($u['loc'], ENT_XML1, 'UTF-8') . "</loc>\n";
    if ($u['lastmod'] !== null) {
        $xml .= '    <lastmod>' . $u['lastmod'] . "</lastmod>\n";
    }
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
