<?php
/**
 * ============================================================
 *  Que Chilero Radio — Mantenimiento CLI (v0.1.4)
 * ============================================================
 *  Herramienta de una línea para la salud del historial y las
 *  portadas. SOLO por CLI (nunca por HTTP: puede borrar archivos).
 *
 *  Comandos:
 *    covers:audit      Informe SIN borrar nada: archivos válidos,
 *                      inválidos, vacíos, duplicados por contenido
 *                      y filas del historial sin portada.
 *    covers:clean      Borra lo detectado: nombres inválidos,
 *                      .jpg de 0 bytes y duplicados por contenido
 *                      (conserva la copia más reciente).
 *    covers:backfill   Fuerza el retro-relleno de portadas nulas
 *                      por itemId (máx. 50 por pasada; añade
 *                      --force para ignorar la espera de 6 h).
 *    history:dedupe    Colapsa en el propio history.json las
 *                      emisiones duplicadas (rebote de metadatos).
 *
 *  v0.1.9.1 — Fichas de artista (SQLite, escritor único = cron):
 *    stats:check        Diagnóstico 100% lectura de la base de
 *                       fichas: extensión SQLite, rutas, permisos,
 *                       conteos y última actividad. El PRIMER
 *                       comando ante cualquier duda con fichas.
 *    stats:reconciliar  Registra en la base los pases del historial
 *                       visible que falten (idempotente por clave +
 *                       ts). El cron ya lo hace cada pasada; esto
 *                       lo fuerza a mano.
 *    stats:normalizar   Fusiona en el ARTISTA PRINCIPAL las fichas
 *                       nacidas con nombre compuesto (v0.1.11:
 *                       "A, B" → "A"). Idempotente.
 *    stats:og-refrescar  (v0.1.13) Marca TODAS las fichas para volver
 *                       a bajar su imagen: foto del artista vía
 *                       ArtistArtwork a 250px (se recuperan cuando
 *                       cada artista vuelva a sonar)
 *    stats:reiniciar    Borra la base de fichas y sus og:images
 *                       (empezar de cero). Exige --force.
 *
 *  Ejemplos:
 *      php api/maintenance.php covers:audit
 *      php api/maintenance.php covers:clean
 *      php api/maintenance.php covers:backfill --force
 *      php api/maintenance.php history:dedupe
 *      php api/maintenance.php stats:check
 *      php api/maintenance.php stats:reconciliar
 *      php api/maintenance.php stats:normalizar
 *      php api/maintenance.php stats:og-refrescar
 *      php api/maintenance.php stats:reiniciar --force
 * ============================================================
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Solo por CLI (puede borrar archivos).']);
    exit;
}

require_once __DIR__ . '/history-lib.php';
require_once __DIR__ . '/covers-lib.php';

const MAINT_MAX_BACKFILL = 50;

/** Salida con salto de línea. */
function say(string $text = ''): void
{
    echo $text . "\n";
}

/** Formato de bytes. */
function fmtBytes(int $bytes): string
{
    if ($bytes >= 1048576) {
        return sprintf('%.1f MB', $bytes / 1048576);
    }
    if ($bytes >= 1024) {
        return sprintf('%.1f KB', $bytes / 1024);
    }
    return $bytes . ' B';
}

/**
 * Escanea la carpeta de portadas y clasifica cada archivo.
 * Devuelve un informe completo (sin tocar nada).
 */
function auditCovers(array $history): array
{
    $report = [
        'total' => 0, 'bytes' => 0,
        'valid' => [], 'invalid_names' => [], 'zero_bytes' => [],
        'duplicates' => [], 'tmp' => [],
        'history_missing' => [], 'history_missing_no_itemid' => 0,
    ];

    $validKeys = [];
    foreach ($history as $entry) {
        $artist = (string)($entry['artist'] ?? '');
        $title  = (string)($entry['title'] ?? '');
        if ($artist === '' || $title === '') {
            continue;
        }
        $key = songKey($artist, $title);
        $validKeys[$key] = true;
        if (!is_file(coverFilePath($artist, $title)) || @filesize(coverFilePath($artist, $title)) === 0) {
            $report['history_missing'][] = [
                'artist'  => $artist,
                'title'   => $title,
                'itemId'  => (string)($entry['itemId'] ?? ''),
                'key'     => $key,
            ];
            if (sanitizeItemId((string)($entry['itemId'] ?? '')) === '') {
                $report['history_missing_no_itemid']++;
            }
        }
    }

    if (!is_dir(COVERS_DIR)) {
        $report['valid_keys_count'] = count($validKeys);
        return $report;
    }

    $byContent = [];
    $files = glob(COVERS_DIR . '/*') ?: [];

    foreach ($files as $file) {
        if (!is_file($file)) {
            continue;
        }
        $base = basename($file);
        $report['total']++;

        if (str_ends_with($base, '.tmp')) {
            $report['tmp'][] = $base;
            continue;
        }
        if (!str_ends_with($base, '.jpg') || !preg_match('/^[0-9a-f]{32}$/', substr($base, 0, -4))) {
            $report['invalid_names'][] = $base;
            continue;
        }

        $size = (int)@filesize($file);
        $report['bytes'] += $size;
        if ($size === 0) {
            $report['zero_bytes'][] = $base;
            continue;
        }

        if (isset($validKeys[substr($base, 0, -4)])) {
            $report['valid'][] = $base;
        }

        // Agrupación por contenido real (detecta duplicados de cualquier origen)
        $hash = md5_file($file);
        if ($hash !== false) {
            $byContent[$hash][] = ['file' => $base, 'mtime' => (int)@filemtime($file), 'size' => $size];
        }
    }

    foreach ($byContent as $group) {
        if (count($group) > 1) {
            // La más reciente manda; las demás son duplicados
            usort($group, static fn ($a, $b) => $b['mtime'] <=> $a['mtime']);
            $report['duplicates'][] = [
                'keep'   => $group[0]['file'],
                'remove' => array_slice(array_column($group, 'file'), 1),
            ];
        }
    }

    $report['valid_keys_count'] = count($validKeys);
    return $report;
}

// ── Comandos ─────────────────────────────────────────────────

$command = trim((string)($argv[1] ?? ''));
$force   = in_array('--force', array_slice($argv, 2), true);

$history = readHistoryLocked();

switch ($command) {
    case 'covers:audit':
        say('═══ Informe de portadas (sin borrar nada) ═══');
        $report = auditCovers($history);

        say("Carpeta: " . COVERS_DIR);
        say("Archivos: {$report['total']} (" . fmtBytes($report['bytes']) . " en .jpg)");
        say("Vigentes (claves del historial actual): " . count($report['valid'])
            . " de {$report['valid_keys_count']} claves");
        say('');
        say("Nombres inválidos: " . count($report['invalid_names']));
        foreach (array_slice($report['invalid_names'], 0, 10) as $f) {
            say("  - {$f}");
        }
        say("Archivos vacíos: " . count($report['zero_bytes']));
        foreach (array_slice($report['zero_bytes'], 0, 10) as $f) {
            say("  - {$f}");
        }
        say("Temporales .tmp: " . count($report['tmp']));
        $dupGroups = count($report['duplicates']);
        $dupFiles = array_sum(array_map(static fn ($g) => count($g['remove']), $report['duplicates']));
        say("Grupos duplicados por contenido: {$dupGroups} ({$dupFiles} archivos de sobra)");
        foreach (array_slice($report['duplicates'], 0, 5) as $g) {
            say("  - conservar {$g['keep']}; borrar: " . implode(', ', $g['remove']));
        }
        $missing = count($report['history_missing']);
        say('');
        say("Filas del historial sin portada: {$missing}");
        foreach (array_slice($report['history_missing'], 0, 10) as $m) {
            $via = $m['itemId'] !== '' ? 'itemId ' . $m['itemId'] : 'SIN itemId (vía oportunista)';
            say("  - {$m['artist']} — {$m['title']} [{$via}]");
        }
        if ($missing > 0 && $report['history_missing_no_itemid'] === $missing
            && !jellyfinItemImagesUrl('x')) {
            say('');
            say('Nota: ninguna fila tiene itemId utilizable y no hay plantilla');
            say('QCR_JELLYFIN_IMAGES_URL configurada: el retro-relleno usará la');
            say('vía oportunista (cuando cada canción vuelva a sonar).');
        }
        break;

    case 'covers:clean':
        say('═══ Limpieza de portadas ═══');
        $report = auditCovers($history);
        $deleted = 0;
        $bytesFreed = 0;

        $toDelete = array_merge(
            $report['invalid_names'],
            $report['zero_bytes']
        );
        // .tmp: solo los viejos (> 1 h) — uno fresco puede pertenecer a
        // una descarga concurrente en curso (misma regla que el GC)
        foreach ($report['tmp'] as $f) {
            $path = COVERS_DIR . '/' . $f;
            if (@filemtime($path) < time() - 3600) {
                $toDelete[] = $f;
            }
        }
        foreach ($report['duplicates'] as $g) {
            foreach ($g['remove'] as $f) {
                $toDelete[] = $f;
            }
        }
        foreach (array_unique($toDelete) as $base) {
            $path = COVERS_DIR . '/' . $base;
            $size = (int)@filesize($path);
            if (@unlink($path)) {
                $deleted++;
                $bytesFreed += $size;
                say("  borrado: {$base}");
            }
        }
        say('');
        say("Archivos borrados: {$deleted} (" . fmtBytes($bytesFreed) . " liberados)");
        say('Portadas vigentes intactas; las de 0 bytes se re-descargarán solas.');
        break;

    case 'covers:backfill':
        if (!jellyfinItemImagesUrl('x')) {
            say('Retro-relleno DESHABILITADO: falta la plantilla de imágenes de Jellyfin.');
            say('');
            say('Añade en api/config.php (https y con el placeholder {itemId}):');
            say("  define('QCR_JELLYFIN_IMAGES_URL_VALUE', 'https://TU-JELLYFIN/Items/{itemId}/Images/Primary');");
            exit(1);
        }
        $missing = count(array_filter(
            $history,
            static function ($entry) {
                $p = coverFilePath((string)($entry['artist'] ?? ''), (string)($entry['title'] ?? ''));
                return !is_file($p) || @filesize($p) === 0;
            }
        ));
        say("═══ Retro-relleno por itemId ({$missing} filas sin portada) ═══");
        $result = backfillMissingCovers($history, MAINT_MAX_BACKFILL, $force);
        say("Intentos: {$result['attempted']} | reparadas: {$result['downloaded']} | fallidas: {$result['failed']}");
        if ($result['failed'] > 0 && !$force) {
            say('Las fallidas esperan 6 h antes de reintentar (usa --force para ignorar la espera).');
        }
        break;

    case 'history:dedupe':
        say('═══ Deduplicación del historial ═══');
        $before = count($history);
        $kept = [];
        // De más nuevo a más viejo: cada entrada se conserva solo si NO
        // es la misma emisión que una ya conservada (misma regla v0.1.4).
        foreach ($history as $entry) {
            $same = false;
            foreach ($kept as $k) {
                $artist = (string)($entry['artist'] ?? '');
                $title  = (string)($entry['title'] ?? '');
                $eKey = songKey($artist, $title);
                $kKey = songKey((string)($k['artist'] ?? ''), (string)($k['title'] ?? ''));
                $eItem = sanitizeItemId((string)($entry['itemId'] ?? ''));
                $kItem = sanitizeItemId((string)($k['itemId'] ?? ''));
                if ($eKey !== $kKey && ($eItem === '' || $eItem !== $kItem)) {
                    continue;
                }
                $ts = (int)($k['ts'] ?? 0);
                if ($ts <= 0) {
                    $same = true;
                    break;
                }
                // Distancia entre la entrada conservada (más nueva) y la
                // candidata (más vieja): dentro de duración+margen es la
                // MISMA emisión rebotada, no dos pases.
                $elapsed = $ts - (int)($entry['ts'] ?? 0);
                $dur = durationToSeconds((string)($k['duration'] ?? ''));
                if ($dur <= 0) {
                    $dur = DEFAULT_MAX_DURATION_SECONDS;
                }
                if ($elapsed >= 0 && $elapsed < $dur + DURATION_MARGIN_SECONDS) {
                    $same = true;
                    break;
                }
            }
            if (!$same) {
                $kept[] = $entry;
            }
        }
        $removed = $before - count($kept);
        if ($removed > 0) {
            $fp = fopen(HISTORY_FILE, 'c+');
            if ($fp && flock($fp, LOCK_EX)) {
                rewind($fp);
                ftruncate($fp, 0);
                fwrite($fp, json_encode(array_values($kept), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                fflush($fp);
                flock($fp, LOCK_UN);
                fclose($fp);
            }
        }
        say("Entradas antes: {$before} | después: " . count($kept) . " | duplicados eliminados: {$removed}");
        break;

    case 'stats:check':
        say('═══ Diagnóstico de fichas de artista (solo lectura) ═══');
        if (!function_exists('qcrStatsDiagnostico')) {
            require_once __DIR__ . '/stats-lib.php';
        }
        $d = qcrStatsDiagnostico();

        say('Motor:');
        say('  - PDO SQLite disponible: ' . ($d['pdo_sqlite'] ? 'SÍ' : 'NO ⚠️'));
        say('  - Extensión SQLite3 (alternativa): ' . ($d['clase_sqlite3'] ? 'SÍ' : 'NO'));
        if (!$d['pdo_sqlite'] && !$d['clase_sqlite3']) {
            say('    ⚠️ Sin SQLite en PHP las fichas no pueden existir.');
            say('      Pide al hosting activar pdo_sqlite para la versión CLI de PHP.');
        }
        say('Base de datos:');
        say('  - Ruta: ' . $d['db']);
        say('  - Carpeta existe: ' . ($d['carpeta_existe'] ? 'SÍ' : 'NO (el cron la crea)'));
        if ($d['carpeta_existe']) {
            $grupoEscritura = $d['permisos_carpeta'] !== null
                && (int)$d['permisos_carpeta'] >= 775;   // 0775 o superior: grupo con escritura
            say("  - Permisos de la carpeta: {$d['permisos_carpeta']}"
                . ($grupoEscritura ? ' (grupo con escritura ✓)' : ' (sin escritura de grupo: kit 775/664 del hosting)'));
            say('  - El CLI puede escribir en ella: ' . ($d['escritura_cli'] ? 'SÍ ✓' : 'NO ⚠️ (revisa propietario/permisos)'));
        }
        say('  - BD existe: ' . ($d['bd_existe'] ? 'SÍ (' . fmtBytes($d['bd_bytes']) . ')' : 'NO todavía (nace con el primer pase del cron)'));
        if ($d['bd_existe']) {
            say("  - Artistas con ficha: {$d['artistas']}");
            say("  - Pases registrados: {$d['pases']}");
            if ($d['ultimo_pase'] > 0) {
                say('  - Último pase: ' . date('Y-m-d H:i:s', $d['ultimo_pase']));
            }
        }
        if ($d['og_imagenes'] !== null) {
            say("og:images descargadas: {$d['og_imagenes']} (carpeta {$d['og_carpeta']})");
        }
        say('');
        say('Recuerda: la base la crea y la escribe SOLO el cron (CLI,');
        say('escritor único). La web solo lee. Si el cron corre cada minuto');
        say('y este informe está bien, las fichas crecen solas.');
        break;

    case 'stats:reconciliar':
        say('═══ Reconciliación historial → fichas ═══');
        if (!function_exists('qcrStatsReconciliarHistorial')) {
            require_once __DIR__ . '/stats-lib.php';
        }
        $r = qcrStatsReconciliarHistorial($history);
        say("Pases revisados del historial visible: {$r['revisados']}");
        say("Pases nuevos registrados en la base: {$r['nuevos']}");
        say("Fichas nuevas creadas: {$r['fichas_nuevas']}");
        if ($r['error'] !== null) {
            say('Aviso: ' . $r['error']);
        }
        say('Idempotente por diseño: correrlo otra vez no duplica nada.');
        break;

    case 'stats:normalizar':
        say('═══ Normalización de fichas: solo el artista principal ═══');
        if (!function_exists('qcrStatsNormalizarArtistas')) {
            require_once __DIR__ . '/stats-lib.php';
        }
        $n = qcrStatsNormalizarArtistas();
        say("Fichas revisadas: {$n['revisadas']}");
        say("Fichas normalizadas: {$n['normalizadas']} "
            . "({$n['convertidas']} convertidas + {$n['fusionadas']} fusionadas)");
        say("Pases movidos: {$n['pases_movidos']}");
        say("og:images renombradas: {$n['imagenes_renombradas']}");
        foreach (array_slice($n['detalle'], 0, 20) as $linea) {
            say('  - ' . $linea);
        }
        if ($n['error'] !== null) {
            say('Aviso: ' . $n['error']);
        }
        say('Idempotente por diseño: correrlo otra vez no cambia nada.');
        say('A partir de ahora el cron registra cada pase con el');
        say('artista principal (primer nombre) automáticamente.');
        break;

    case 'stats:og-refrescar':
        // v0.1.13: las fichas creadas antes de esta versión guardaron
        // la portada del primer álbum (600px) como imagen y el cron no
        // las vuelve a tocar (idempotencia). Este comando las marca para
        // recuperar la FOTO DEL ARTISTA (endpoint ArtistArtwork, 250px):
        // borra el archivo y pone og_estado=0/og_intento=0, así cada
        // ficha baja su foto en cuanto su artista vuelva a sonar.
        say('═══ Refresco de imágenes de fichas (foto del artista, 250px) ═══');
        if (!function_exists('qcrStatsDb')) {
            require_once __DIR__ . '/stats-lib.php';
        }
        $dbOg = qcrStatsDb(true);   // CLI de mantenimiento: escritor legítimo
        if (!$dbOg) {
            say('ERROR: base de fichas no disponible (' . STATS_DB . ').');
            exit(1);
        }
        $filasOg = $dbOg->query('SELECT clave, nombre FROM artistas ORDER BY nombre')
                        ->fetchAll(PDO::FETCH_ASSOC);
        $borradasOg = 0;
        foreach ($filasOg as $f) {
            $pathOg = qcrStatsOgFilePath((string)$f['clave']);
            if (is_file($pathOg) && @unlink($pathOg)) {
                $borradasOg++;
                say('  - ' . $f['nombre'] . ' (imagen anterior borrada)');
            } else {
                say('  - ' . $f['nombre'] . ' (sin imagen previa)');
            }
            $dbOg->prepare('UPDATE artistas SET og_estado = 0, og_intento = 0 WHERE clave = ?')
                 ->execute([$f['clave']]);
        }
        say('Fichas marcadas: ' . count($filasOg) . " · imágenes borradas: {$borradasOg}");
        say('Cada ficha baja su foto (ArtistArtwork, 250px) en cuanto su');
        say('artista vuelva a sonar; mientras tanto muestra el icono de la marca.');
        break;

    case 'stats:reiniciar':
        if (!function_exists('qcrStatsReconciliarHistorial')) {
            require_once __DIR__ . '/stats-lib.php';
        }
        if (!$force) {
            say('═══ Reinicio de la base de fichas (DEMO, sin borrar) ═══');
            say('Se borraría: ' . STATS_DB);
            foreach ([STATS_DB . '-wal', STATS_DB . '-shm', STATS_DB . '-journal'] as $side) {
                if (is_file($side)) {
                    say('Se borraría: ' . $side);
                }
            }
            say('Se borrarían las og:images de ' . ARTIST_IMG_DIR . '/*.jpg');
            say('');
            say('Esto vuelve a «empezar de cero»: las fichas renacen con la');
            say('siguiente reproducción registrada por el cron.');
            say('Confirma con:  php api/maintenance.php stats:reiniciar --force');
            break;
        }
        say('═══ Reinicio de la base de fichas (--force) ═══');
        $borrados = 0;
        foreach (array_merge([STATS_DB], [
            STATS_DB . '-wal', STATS_DB . '-shm', STATS_DB . '-journal',
        ]) as $side) {
            if (is_file($side) && @unlink($side)) {
                $borrados++;
                say("  borrado: {$side}");
            }
        }
        foreach (glob(ARTIST_IMG_DIR . '/*.jpg') ?: [] as $img) {
            if (@unlink($img)) {
                $borrados++;
                say("  borrado: {$img}");
            }
        }
        say("Archivos borrados: {$borrados}");
        say('Base reiniciada: las fichas renacen con la próxima reproducción.');
        break;

    default:
        say('Uso: php api/maintenance.php <comando> [--force]');
        say('');
        say('Comandos:');
        say('  covers:audit      Informe de portadas (sin borrar nada)');
        say('  covers:clean      Borra inválidas, vacías, .tmp y duplicadas');
        say('  covers:backfill   Retro-relleno por itemId (opcional --force)');
        say('  history:dedupe    Colapsa emisiones duplicadas del historial');
        say('  stats:check       Diagnóstico de fichas (solo lectura)');
        say('  stats:reconciliar Registra los pases del historial que falten');
        say('  stats:normalizar  Fusiona fichas en el artista principal');
        say('  stats:og-refrescar Marca fichas para bajar la foto del artista (250px)');
        say('  stats:reiniciar   Borra fichas y og:images (exige --force)');
        exit(1);
}
