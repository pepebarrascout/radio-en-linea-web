<?php
/**
 * ============================================================
 *  Que Chilero Radio — Estadísticas y fichas de artista (SQLite)
 * ============================================================
 *  v0.1.9 — Fase 2: cada pase registrado en el historial alimenta
 *  una base de datos SQLite (api/data/stats.db, carpeta protegida
 *  por .htaccess) que da vida a las fichas de artista:
 *
 *    - La ficha NACE con la PRIMERA reproducción registrada
 *      (histórico desde cero: no se importa nada antiguo).
 *    - artistas: nombre, slug, géneros acumulados, primera/última
 *      reproducción, total de reproducciones y tiempo total.
 *    - pases: una fila por emisión real (el registro del historial
 *      ya es idempotente, así que aquí no hay duplicados).
 *
 *  og:image de la ficha = imagen del PRIMER álbum reproducido
 *  (decisión del administrador). Se descarga redimensionada
 *  (600px) al nacer la ficha y queda en api/artist-img/{clave}.jpg
 *  (pública, sin GC). La imagen del artista de Jellyfin será una
 *  implementación futura; la del álbum más reproducido NO es
 *  viable (miles de imágenes que cambian constantemente).
 *
 *  Votos: NO se guardan aquí (quizá en el futuro). Los votos de la
 *  ficha usan el mismo sistema de siempre (api/vote.php) y solo
 *  muestran el voto del visitante, sin totales.
 *
 *  ⭐ v0.1.9.1 — ESCRITOR ÚNICO: la base de datos solo la ESCRIBE
 *  el cron del servidor (CLI). Las páginas web (artista.php,
 *  sitemap, enlaces del historial) la LEEN y jamás crean ni
 *  escriben nada. Esto elimina de raíz el problema de permisos
 *  del hosting (www-data sin permiso de creación) y los locks
 *  cruzados entre usuarios: el cron corre como el dueño de los
 *  archivos y la web necesita SOLO lectura. Si un pase llegó al
 *  historial por el respaldo del navegador (cron caído), el cron
 *  lo recupera solo con qcrStatsReconciliarHistorial().
 *
 *  ⭐ Este módulo JAMÁS rompe el registro del historial: todos los
 *  fallos son silenciosos y el resto de la web sigue funcionando
 *  igual aunque la base de datos no esté disponible.
 * ============================================================
 */

require_once __DIR__ . '/history-lib.php';   // normalizeForKey, songKey, durationToSeconds, sanitizeItemId
require_once __DIR__ . '/np-lib.php';        // qcrResolveArtworkUrl, qcrHttpGet

// ── Configuración ────────────────────────────────────────────

// Ruta de la base de datos (creada automáticamente).
// QCR_STATS_DB permite redirigirla (p. ej. fuera del webroot o en
// pruebas). Por defecto vive en la carpeta protegida api/data/.
if (!defined('STATS_DB')) {
    $qcrStatsDbPath = getenv('QCR_STATS_DB');
    if ($qcrStatsDbPath === false || trim($qcrStatsDbPath) === '') {
        $qcrStatsDataDir = getenv('QCR_DATA_DIR');
        $qcrStatsDbPath = ($qcrStatsDataDir !== false && trim($qcrStatsDataDir) !== '')
            ? rtrim($qcrStatsDataDir, '/') . '/stats.db'
            : __DIR__ . '/data/stats.db';
    }
    define('STATS_DB', $qcrStatsDbPath);
    unset($qcrStatsDbPath, $qcrStatsDataDir);
}

// Carpeta pública de imágenes og:image de las fichas (auto-creada).
// QCR_ARTIST_IMG_DIR permite redirigirla en pruebas.
define('ARTIST_IMG_DIR', getenv('QCR_ARTIST_IMG_DIR') ?: __DIR__ . '/artist-img');

// Ancho solicitado a Jellyfin para la imagen og:image (px)
define('ARTIST_IMG_SIZE', 600);

// Espera antes de reintentar una og:image fallida (6 h, como las
// portadas: un item sin imagen no se martilla 1440 veces al día)
define('OG_RETRY_SECONDS', 6 * 3600);

// Canciones mostradas en la ficha (las ÚLTIMAS, en orden cronológico)
define('FICHA_MAX_PASES', 150);

// Tope de géneros acumulados por ficha
define('MAX_GENEROS_FICHA', 12);

// ── Base de datos ────────────────────────────────────────────

/**
 * ¿Puede ESTE proceso escribir en la base de datos de fichas?
 *
 * v0.1.9.1 — Escritor único: SOLO el cron del servidor (CLI).
 * La web jamás escribe fichas: el respaldo del navegador deja el
 * pase en el historial y el cron lo recupera con la reconciliación.
 * En pruebas se permite la escritura web con
 * QCR_STATS_ALLOW_WEB_WRITE=1.
 */
function qcrStatsEscrituraPermitida(): bool
{
    if (getenv('QCR_STATS_ALLOW_WEB_WRITE') === '1') {
        return true;
    }
    return PHP_SAPI === 'cli';
}

/**
 * Conexión PDO a SQLite, con esquema creado al vuelo SOLO cuando se
 * va a escribir. Devuelve null si no hay forma de trabajar (la web
 * sigue funcionando sin estadísticas).
 *
 * v0.1.9.1 — dos conexiones por proceso (lectora y escritora):
 *
 *   - El LECTOR (web) jamás crea nada: si stats.db no existe aún
 *     devuelve null en silencio — el cron del servidor la creará
 *     en su siguiente pasada. Así el nacimiento de la base jamás
 *     depende de los permisos del usuario del servidor web, que
 *     era el problema de siempre en este hosting.
 *
 *   - El ESCRITOR (cron/CLI) crea carpeta y archivo, fija el
 *     journal CLÁSICO (DELETE: compatibilidad total en hosting
 *     compartido — el modo WAL exige ficheros -wal/-shm accesibles
 *     para TODOS los lectores, frágil entre usuarios distintos) y
 *     aplica el kit de permisos del hosting (0775 carpeta, 0664
 *     archivo: grupo del dueño con escritura).
 *
 * PRAGMA busy_timeout evita errores "database is locked" entre el
 * cron y las lecturas de la web; synchronous NORMAL es rápido y
 * seguro con journal clásico en pases tan pequeños.
 */
function qcrStatsDb(bool $forWrite = false): ?PDO
{
    static $dbRead = null;
    static $dbWrite = null;
    if ($forWrite) {
        if ($dbWrite instanceof PDO) {
            return $dbWrite;
        }
    } elseif ($dbRead instanceof PDO) {
        return $dbRead;
    }

    $dir = dirname(STATS_DB);

    if (!is_file(STATS_DB)) {
        if (!$forWrite) {
            return null;   // el lector no crea la base: la crea el cron
        }
        if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
            return null;
        }
        @chmod($dir, 0775);   // kit del hosting: grupo con escritura
    }

    try {
        $db = new PDO('sqlite:' . STATS_DB, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    } catch (Throwable $e) {
        return null;
    }

    $schemaOk = false;
    try {
        $db->exec('PRAGMA busy_timeout = 5000');
        $db->exec('PRAGMA synchronous = NORMAL');
        if ($forWrite) {
            try {
                $db->exec('PRAGMA journal_mode = DELETE');
            } catch (Throwable $e) { /* si ya estaba, no-op */ }
            @chmod(STATS_DB, 0664);   // legible por la web, grupo con escritura
        }
        $db->exec(
            'CREATE TABLE IF NOT EXISTS artistas (
                clave         TEXT PRIMARY KEY,
                nombre        TEXT NOT NULL,
                slug          TEXT NOT NULL UNIQUE,
                og_itemid     TEXT NOT NULL DEFAULT \'\',
                og_estado     INTEGER NOT NULL DEFAULT 0,
                og_intento    INTEGER NOT NULL DEFAULT 0,
                generos       TEXT NOT NULL DEFAULT \'[]\',
                primera       INTEGER NOT NULL,
                ultima        INTEGER NOT NULL,
                reproducciones INTEGER NOT NULL DEFAULT 0,
                segundos      INTEGER NOT NULL DEFAULT 0
            )'
        );
        $db->exec(
            'CREATE TABLE IF NOT EXISTS pases (
                id       INTEGER PRIMARY KEY AUTOINCREMENT,
                artista  TEXT NOT NULL,
                cancion  TEXT NOT NULL,
                titulo   TEXT NOT NULL,
                album    TEXT NOT NULL DEFAULT \'\',
                genero   TEXT NOT NULL DEFAULT \'\',
                itemid   TEXT NOT NULL DEFAULT \'\',
                duracion INTEGER NOT NULL DEFAULT 0,
                ts       INTEGER NOT NULL
            )'
        );
        $db->exec('CREATE INDEX IF NOT EXISTS ix_pases_artista_ts ON pases (artista, ts)');
        $schemaOk = true;
    } catch (Throwable $e) {
        if ($forWrite) {
            return null;   // el escritor necesita el esquema sí o sí
        }
        // Lector: si el esquema no se pudo tocar (BD nueva sin
        // tablas, o archivo sin permiso de escritura) las consultas
        // de abajo fallarán por sí solas y cada una devuelve vacío.
    }

    if ($forWrite) {
        $dbWrite = $db;
    } else {
        $dbRead = $db;
    }
    return $db;
}

// ── Slugs ────────────────────────────────────────────────────

/**
 * Convierte un nombre de artista en slug de URL: minúsculas, sin
 * acentos, solo a-z 0-9 y guiones. Compatible con hosts sin
 * iconv/mbstring. Un nombre vacío/inutilizable → 'artista'.
 */
function qcrStatsSlug(string $text): string
{
    $t = trim($text);
    if ($t === '') {
        return 'artista';
    }

    if (function_exists('iconv')) {
        $conv = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $t);
        if (is_string($conv) && trim($conv) !== '') {
            $t = $conv;
        }
    }

    if (function_exists('mb_strtolower')) {
        $t = mb_strtolower($t, 'UTF-8');
    } else {
        $t = strtolower($t);
    }

    $t = preg_replace('/[^a-z0-9]+/', '-', $t);
    $t = preg_replace('/-+/', '-', (string)$t);
    $t = rtrim(substr(trim((string)$t, '-'), 0, 60), '-');

    return $t === '' ? 'artista' : $t;
}

/**
 * Slug ÚNICO para un artista nuevo: si el slug base ya está
 * ocupado por OTRO artista, se añade un sufijo corto de la clave
 * (md5 del nombre normalizado) — estable para siempre.
 */
function qcrStatsSlugUnico(PDO $db, string $artist, string $clave): string
{
    $slug = qcrStatsSlug($artist);

    $st = $db->prepare('SELECT COUNT(*) FROM artistas WHERE slug = ?');
    $st->execute([$slug]);
    if ((int)$st->fetchColumn() === 0) {
        return $slug;
    }

    $slug .= '-' . substr($clave, 0, 6);
    $st->execute([$slug]);
    if ((int)$st->fetchColumn() === 0) {
        return $slug;
    }

    // Colisión extrema (mismo nombre + misma clave no puede pasar,
    // pero por si acaso): sufijo completo
    return $slug . substr($clave, 6, 8);
}

// ── Registro de pases (el corazón de las fichas) ─────────────

/**
 * Registra un pase en la base de datos de estadísticas.
 * Se llama SOLO cuando registerSong() acaba de registrar una
 * emisión REAL y nueva (nunca en rebotes ni duplicados).
 *
 * $song       = ['title', 'artist', 'itemId', 'genre', 'duration',
 *                'album' (opcional)]
 * $ts         = timestamp del pase (el mismo del historial)
 * $artworkRaw = URL de portada que traía el pase (la del navegador
 *               via api/artwork.php o la real del cron); sirve para
 *               bajar la og:image del primer álbum al nacer la ficha
 *
 * Devuelve: ['ok'=>bool, 'nueva_ficha'=>bool, 'slug'=>string,
 *            'error'=>string|null]
 */
function qcrStatsRegisterPlay(array $song, int $ts, string $artworkRaw = ''): array
{
    $res = ['ok' => false, 'nueva_ficha' => false, 'slug' => '', 'error' => null];

    // v0.1.9.1 — Escritor único: solo el cron (CLI) registra pases.
    // La web ya dejó el pase en el historial; el cron lo recupera
    // con la reconciliación. Así la BD jamás depende de los
    // permisos de www-data.
    if (!qcrStatsEscrituraPermitida()) {
        $res['error'] = 'escritura_solo_cron';
        return $res;
    }

    $artist = trim((string)($song['artist'] ?? ''));
    $title  = trim((string)($song['title'] ?? ''));
    if ($artist === '' || $title === '' || $ts <= 0) {
        $res['error'] = 'datos_invalidos';
        return $res;
    }

    $db = qcrStatsDb(true);
    if (!$db) {
        $res['error'] = 'sin_base_de_datos';
        return $res;
    }

    try {
        $clave   = md5(normalizeForKey($artist));
        $album   = trim((string)($song['album'] ?? ''));
        $genero  = trim((string)($song['genre'] ?? ''));
        $itemId  = sanitizeItemId((string)($song['itemId'] ?? ''));
        $dur     = durationToSeconds((string)($song['duration'] ?? ''));
        $artwork = qcrResolveArtworkUrl($artworkRaw);

        $db->beginTransaction();

        $st = $db->prepare('SELECT slug, nombre, generos FROM artistas WHERE clave = ?');
        $st->execute([$clave]);
        $row = $st->fetch();

        if (is_array($row)) {
            // Ficha existente: acumular, refrescar nombre (Jellyfin
            // a veces corrige mayúsculas/tildes) y sumar tiempo.
            $generos = json_decode((string)$row['generos'], true);
            if (!is_array($generos)) {
                $generos = [];
            }
            if ($genero !== '' && !in_array($genero, $generos, true)) {
                $generos[] = $genero;
                if (count($generos) > MAX_GENEROS_FICHA) {
                    $generos = array_slice($generos, 0, MAX_GENEROS_FICHA);
                }
            }
            $db->prepare(
                'UPDATE artistas SET nombre = ?, generos = ?, ultima = MAX(ultima, ?),
                 reproducciones = reproducciones + 1, segundos = segundos + ? WHERE clave = ?'
            )->execute([
                $artist,
                json_encode($generos, JSON_UNESCAPED_UNICODE),
                $ts,
                $dur,
                $clave,
            ]);
            $res['slug'] = (string)$row['slug'];
        } else {
            // ⭐ NACIMIENTO de la ficha: primera reproducción registrada.
            $slug = qcrStatsSlugUnico($db, $artist, $clave);
            $generos = $genero !== '' ? [$genero] : [];
            $db->prepare(
                'INSERT INTO artistas
                 (clave, nombre, slug, og_itemid, og_estado, og_intento, generos,
                  primera, ultima, reproducciones, segundos)
                 VALUES (?, ?, ?, ?, 0, 0, ?, ?, ?, 1, ?)'
            )->execute([
                $clave,
                $artist,
                $slug,
                $itemId,
                json_encode($generos, JSON_UNESCAPED_UNICODE),
                $ts,
                $ts,
                $dur,
            ]);
            $res['nueva_ficha'] = true;
            $res['slug'] = $slug;
        }

        // El pase en sí (una fila por emisión real)
        $db->prepare(
            'INSERT INTO pases (artista, cancion, titulo, album, genero, itemid, duracion, ts)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $clave,
            songKey($artist, $title),
            $title,
            $album,
            $genero,
            $itemId,
            $dur,
            $ts,
        ]);

        $db->commit();
        $res['ok'] = true;
    } catch (Throwable $e) {
        if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
            try { $db->rollBack(); } catch (Throwable $e2) { /* nada que revertir */ }
        }
        $res['error'] = 'stats_excepcion';
        return $res;
    }

    // og:image del primer álbum: nace con la ficha; si falla, se
    // reintenta con calma en pases futuros. JAMÁS rompe el registro
    // (ya quedó confirmado con commit).
    try {
        qcrStatsOgGarantizar($db, $clave, $res['nueva_ficha'], $itemId, $artwork);
    } catch (Throwable $e) { /* la ficha funciona igual sin imagen */ }

    return $res;
}

// ── og:image del primer álbum reproducido ────────────────────

/**
 * Ruta absoluta del archivo og:image de un artista.
 */
function qcrStatsOgFilePath(string $clave): string
{
    return ARTIST_IMG_DIR . '/' . $clave . '.jpg';
}

/**
 * URL pública (relativa a la web) de la og:image si ya está lista.
 * Null si aún no hay imagen (la ficha usa el icono de la marca).
 */
function qcrStatsOgUrlRelativa(string $clave, int $ogEstado): ?string
{
    if ($ogEstado !== 1) {
        return null;
    }
    $path = qcrStatsOgFilePath($clave);
    return is_file($path) && filesize($path) > 0
        ? './api/artist-img/' . $clave . '.jpg'
        : null;
}

/**
 * Guarda bytes de imagen validados como og:image de una ficha
 * (escritura atómica: temporal + rename). Valida MAGIC BYTES y
 * también decodificación real (getimagesize es core PHP: atrapa
 * JPEG/PNG corruptos que empiezan bien). Devuelve true si quedó.
 */
function qcrStatsOgGuardar(string $clave, ?string $bytes): bool
{
    if (!isValidImageBytes($bytes)) {
        return false;
    }
    if (@getimagesizefromstring($bytes) === false) {
        return false;   // imagen corrupta: no ensuciar la ficha
    }

    if (!is_dir(ARTIST_IMG_DIR) && !@mkdir(ARTIST_IMG_DIR, 0755, true) && !is_dir(ARTIST_IMG_DIR)) {
        return false;
    }

    $path = qcrStatsOgFilePath($clave);
    $tmp  = $path . '.' . getmypid() . '.tmp';
    if (@file_put_contents($tmp, $bytes, LOCK_EX) === false) {
        return false;
    }
    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

/**
 * Descarga la imagen de un item de Jellyfin a ARTIST_IMG_SIZE px.
 * La plantilla (QCR_JELLYFIN_IMAGES_URL) apunta a /Images/Primary,
 * que acepta el parámetro maxWidth como el endpoint de portadas.
 * Devuelve los bytes o null.
 */
function qcrStatsOgDescargarPorItemId(string $itemId): ?string
{
    require_once __DIR__ . '/covers-lib.php';   // jellyfinItemImagesUrl + fetchCoverBytes

    $itemId = sanitizeItemId($itemId);
    if ($itemId === '') {
        return null;
    }

    $url = jellyfinItemImagesUrl($itemId);
    if ($url === '') {
        return null;
    }

    // maxWidth de la og:image (la plantilla puede ya traer query)
    $url .= (strpos($url, '?') === false ? '?' : '&') . 'maxWidth=' . ARTIST_IMG_SIZE;

    return fetchCoverBytes($url);
}

/**
 * Garantiza la og:image de una ficha (imagen del PRIMER álbum
 * reproducido):
 *   - Ficha nueva: baja AHORA la portada que Jellyfin está
 *     exponiendo (es justamente la del primer pase) a 600 px.
 *   - Ficha vieja pendiente: reintenta con calma (≥ OG_RETRY_SECONDS
 *     desde el último intento) por itemId usando la plantilla de
 *     imágenes de Jellyfin, o por la vía oportunista si la canción
 *     del PRIMER pase vuelve a sonar (el endpoint de arte solo
 *     expone la canción actual).
 *
 * $artwork = URL REAL de la portada actual (ya resuelta por
 * qcrResolveArtworkUrl) o '' si no la hay.
 */
function qcrStatsOgGarantizar(PDO $db, string $clave, bool $nuevaFicha, string $itemId, string $artwork): void
{
    require_once __DIR__ . '/covers-lib.php';   // buildCoverDownloadUrl + fetchCoverBytes

    $st = $db->prepare('SELECT og_itemid, og_estado, og_intento FROM artistas WHERE clave = ?');
    $st->execute([$clave]);
    $row = $st->fetch();
    if (!is_array($row)) {
        return;
    }

    $ogItemId = (string)$row['og_itemid'];
    $estado   = (int)$row['og_estado'];
    $intento  = (int)$row['og_intento'];

    // ¿Hay archivo ya? (por si alguien lo restauró a mano)
    if ($estado === 1 && is_file(qcrStatsOgFilePath($clave)) && filesize(qcrStatsOgFilePath($clave)) > 0) {
        return;
    }

    if (!$nuevaFicha) {
        if ($estado === 1) {
            // Estado dice OK pero falta el archivo: intentar de nuevo
            // abajo sin esperar (un borrado accidental se autorrepara).
        } elseif ((time() - $intento) < OG_RETRY_SECONDS) {
            return;   // aún no toca reintentar
        }
    }

    // 1) Vía directa: la portada que el plugin expone AHORA (solo
    //    sirve si es la canción del primer álbum — ficha nueva o
    //    su primer pase sonando de casualidad).
    $bytes = null;
    $urlDirecta = '';
    if ($nuevaFicha || $itemId === $ogItemId) {
        $urlDirecta = buildCoverDownloadUrl($artwork !== '' ? $artwork : null, ARTIST_IMG_SIZE);
        if ($urlDirecta !== '') {
            $bytes = fetchCoverBytes($urlDirecta);
        }
    }

    // 2) Vía itemId (plantilla de imágenes de Jellyfin configurada)
    if ($bytes === null) {
        $bytes = qcrStatsOgDescargarPorItemId($ogItemId !== '' ? $ogItemId : $itemId);
    }

    $ok = $bytes !== null && qcrStatsOgGuardar($clave, $bytes);

    $db->prepare('UPDATE artistas SET og_estado = ?, og_intento = ? WHERE clave = ?')
       ->execute([$ok ? 1 : 0, time(), $clave]);
}

// ── Consultas para la web ────────────────────────────────────

/**
 * Slug de una ficha a partir del nombre del artista ('' si no
 * existe). Útil para enlaces sueltos.
 */
function qcrStatsSlugDeArtista(string $artist): string
{
    $artist = trim($artist);
    if ($artist === '') {
        return '';
    }
    $db = qcrStatsDb();
    if (!$db) {
        return '';
    }
    try {
        $st = $db->prepare('SELECT slug FROM artistas WHERE clave = ?');
        $st->execute([md5(normalizeForKey($artist))]);
        $slug = $st->fetchColumn();
        return is_string($slug) && $slug !== '' ? $slug : '';
    } catch (Throwable $e) {
        return '';
    }
}

/**
 * Slugs de VARIOS artistas en UNA consulta (para el historial de
 * 15 filas: 1 query en vez de 15). Devuelve
 * [nombre_original => slug] solo para los que tienen ficha.
 */
function qcrStatsLinksDeArtistas(array $artistas): array
{
    $map = [];
    $artistas = array_values(array_unique(array_filter(
        array_map('trim', $artistas),
        static function ($a) { return $a !== ''; }
    )));
    if ($artistas === []) {
        return $map;
    }

    $db = qcrStatsDb();
    if (!$db) {
        return $map;
    }

    try {
        $claves = [];
        foreach ($artistas as $a) {
            $claves[md5(normalizeForKey($a))] = $a;
        }
        $clavesArr = array_keys($claves);

        // IN() por trozos (por si algún día la lista crece)
        foreach (array_chunk($clavesArr, 400) as $trozo) {
            $placeholders = implode(',', array_fill(0, count($trozo), '?'));
            $st = $db->prepare("SELECT clave, slug FROM artistas WHERE clave IN ($placeholders)");
            $st->execute($trozo);
            foreach ($st->fetchAll() as $r) {
                $nombre = (string)$claves[(string)$r['clave']];
                $map[$nombre] = (string)$r['slug'];
            }
        }
    } catch (Throwable $e) {
        return [];
    }

    return $map;
}

/**
 * Datos completos de una ficha para artista.php:
 * ['artista' => fila completa, 'pases' => últimas 150 en orden
 *  CRONOLÓGICO (más antigua arriba)]. Null si no existe.
 */
function qcrStatsFichaPorSlug(string $slug): ?array
{
    $slug = trim($slug);
    if ($slug === '' || !preg_match('/^[a-z0-9-]{1,100}$/', $slug)) {
        return null;
    }

    $db = qcrStatsDb();
    if (!$db) {
        return null;
    }

    try {
        $st = $db->prepare('SELECT * FROM artistas WHERE slug = ?');
        $st->execute([$slug]);
        $artista = $st->fetch();
        if (!is_array($artista)) {
            return null;
        }

        $st = $db->prepare(
            'SELECT titulo, album, genero, duracion, ts, itemid, cancion
             FROM pases WHERE artista = ? ORDER BY ts DESC, id DESC LIMIT ' . FICHA_MAX_PASES
        );
        $st->execute([(string)$artista['clave']]);
        $pases = array_reverse($st->fetchAll());   // cronológico: antiguo → nuevo

        return ['artista' => $artista, 'pases' => $pases];
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * Filas para el sitemap (todas las fichas): ['slug', 'ultima'].
 * Null si no hay base de datos disponible.
 */
function qcrStatsFilasSitemap(): ?array
{
    $db = qcrStatsDb();
    if (!$db) {
        return null;
    }
    try {
        $st = $db->query('SELECT slug, ultima FROM artistas ORDER BY ultima DESC');
        return $st->fetchAll();
    } catch (Throwable $e) {
        return null;
    }
}

// ── Reconciliación (el cron recupera lo que dejó el navegador) ──

/**
 * v0.1.9.1 — Reconciliación historial → fichas.
 *
 * El historial JSON es la fuente de la verdad de lo registrado.
 * La base de fichas la escribe SOLO el cron (escritor único), así
 * que si estuvo caído y algún navegador registró la emisión en el
 * historial, ese pase no llegó a la base de datos. Esta pasada
 * revisa el historial visible y registra los pases que falten,
 * identificados por clave de artista + ts (único por emisión: no
 * hay duplicados posibles). Las fichas que deban nacer, nacen aquí
 * con su primera reproducción registrada.
 *
 * Se ejecuta en CADA pasada del cron (api/cron-update.php) y a
 * mano con `php api/maintenance.php stats:reconciliar`. Solo CLI.
 *
 * $history = historial en bruto (con ts), como devuelve
 *            readHistoryLocked().
 *
 * Devuelve: ['revisados'=>int, 'nuevos'=>int, 'fichas_nuevas'=>int,
 *            'error'=>?string]
 */
function qcrStatsReconciliarHistorial(array $history): array
{
    $res = ['revisados' => 0, 'nuevos' => 0, 'fichas_nuevas' => 0, 'error' => null];

    if (!qcrStatsEscrituraPermitida()) {
        $res['error'] = 'escritura_solo_cron';
        return $res;
    }

    $db = qcrStatsDb(true);
    if (!$db) {
        $res['error'] = 'sin_base_de_datos';
        return $res;
    }

    foreach ($history as $entry) {
        $ts     = (int)($entry['ts'] ?? 0);
        $artist = trim((string)($entry['artist'] ?? ''));
        $title  = trim((string)($entry['title'] ?? ''));
        if ($ts <= 0 || $artist === '' || $title === '') {
            continue;
        }
        $res['revisados']++;

        // ¿Ya está este pase en la base? (clave de artista + ts)
        try {
            $clave = md5(normalizeForKey($artist));
            $st = $db->prepare('SELECT 1 FROM pases WHERE artista = ? AND ts = ? LIMIT 1');
            $st->execute([$clave, $ts]);
            if ($st->fetchColumn() !== false) {
                continue;   // ya registrado: nada que hacer
            }
        } catch (Throwable $e) {
            $res['error'] = 'stats_excepcion';
            continue;
        }

        $song = [
            'title'    => $title,
            'artist'   => $artist,
            'itemId'   => (string)($entry['itemId'] ?? ''),
            'genre'    => (string)($entry['genre'] ?? ''),
            'duration' => (string)($entry['duration'] ?? ''),
            'album'    => (string)($entry['album'] ?? ''),
        ];
        $r = qcrStatsRegisterPlay($song, $ts, '');
        if (!empty($r['ok'])) {
            $res['nuevos']++;
            if (!empty($r['nueva_ficha'])) {
                $res['fichas_nuevas']++;
            }
        } elseif ($res['error'] === null) {
            $res['error'] = (string)($r['error'] ?? 'stats_excepcion');
        }
    }

    return $res;
}

// ── Diagnóstico (para maintenance.php) ───────────────────────

/**
 * v0.1.9.1 — Diagnóstico 100% LECTURA de la base de fichas (el
 * comando `stats:check` de api/maintenance.php). No crea ni
 * escribe nada: se puede correr en cualquier momento.
 *
 * Devuelve un arreglo plano con el estado real: extensión SQLite
 * disponible, rutas, permisos, tamaños y conteos. El objetivo es
 * que JAMÁS haya que adivinar por qué las fichas no crecen.
 */
function qcrStatsDiagnostico(): array
{
    $dir = dirname(STATS_DB);

    $d = [
        'db'             => STATS_DB,
        'pdo_sqlite'     => in_array('sqlite', PDO::getAvailableDrivers(), true),
        'clase_sqlite3'  => class_exists('SQLite3'),
        'carpeta'        => $dir,
        'carpeta_existe' => is_dir($dir),
        'permisos_carpeta' => null,
        'escritura_cli'  => null,
        'bd_existe'      => is_file(STATS_DB),
        'bd_bytes'       => is_file(STATS_DB) ? (int)@filesize(STATS_DB) : 0,
        'artistas'       => null,
        'pases'          => null,
        'ultimo_pase'    => null,
        'og_imagenes'    => null,
        'og_carpeta'     => ARTIST_IMG_DIR,
        'error'          => null,
    ];

    if (is_dir($dir)) {
        $perms = @fileperms($dir);
        $d['permisos_carpeta'] = $perms !== false ? substr(sprintf('%o', $perms), -4) : null;
        $probe = @tempnam($dir, 'probe');
        if ($probe !== false) {
            @unlink($probe);
            $d['escritura_cli'] = true;
        } else {
            $d['escritura_cli'] = false;
        }
    }

    if ($d['bd_existe']) {
        try {
            $db = qcrStatsDb();
            if ($db instanceof PDO) {
                $d['artistas']    = (int)$db->query('SELECT COUNT(*) FROM artistas')->fetchColumn();
                $d['pases']       = (int)$db->query('SELECT COUNT(*) FROM pases')->fetchColumn();
                $d['ultimo_pase'] = (int)$db->query('SELECT COALESCE(MAX(ts), 0) FROM pases')->fetchColumn();
            }
        } catch (Throwable $e) {
            $d['error'] = 'lectura_fallida';
        }
    }

    if (is_dir(ARTIST_IMG_DIR)) {
        $d['og_imagenes'] = count(glob(ARTIST_IMG_DIR . '/*.jpg') ?: []);
    }

    return $d;
}
