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
 *  ⭐ v0.1.12 — Fichas de GÉNERO y TOP 25 (derivan de pases al
 *  vuelo, sin escribir nada): genero.php?g=slug con las últimas 10
 *  reproducciones del género y la lista de los últimos 10 géneros
 *  en antena; top25.php con los 25 artistas/canciones/géneros más
 *  escuchados en una ventana MÓVIL de 12 meses. Índice ix_pases_ts
 *  (solo escritor). Las listas de pases salen DESCENDENTES: la
 *  reproducción más reciente primero (pedido del administrador).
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

// Ancho solicitado a Jellyfin para la imagen de las fichas (px).
// v0.1.13: 250 px — el tamaño real al que se muestra (la cabecera
// de la ficha va a 128–160 px CSS): ni 600 ni 720, que eran más
// del doble de lo necesario.
define('ARTIST_IMG_SIZE', 250);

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
        // v0.1.12: índice de TIEMPO para las consultas por ventana
        // (Top 25 de los últimos 12 meses, géneros recientes). Solo el
        // ESCRITOR lo garantiza — en una BD ya existente la web jamás
        // crea nada (escritor único): el cron lo añade en su primera
        // pasada tras el despliegue, sin ningún paso manual.
        if ($forWrite) {
            $db->exec('CREATE INDEX IF NOT EXISTS ix_pases_ts ON pases (ts)');
        }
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

// ── Artista principal (v0.1.11) ───────────────────────────

/**
 * Devuelve SOLO el artista principal de un nombre compuesto.
 *
 * Jellyfin metadata a veces trae dos o más artistas juntos
 * ("Alyona Yarushina, Bryan Adams", "Luis Miguel feat. Armando
 * Manzanero"): sin esto se crearía UNA ficha para el dúo, como
 * si fuera un artista único. Decisión del administrador (v0.1.11):
 * la ficha es del PRIMER nombre, que es el principal.
 *
 * Separadores reconocidos (el primero que aparezca corta):
 *   coma, punto y coma, " feat / feat. / ft / ft. / featuring "
 *   y " duet with ". Insensible a mayúsculas; las palabras
 *   requieren espacios alrededor.
 *
 * ⚠ NO se corta por "y", "&", "con" ni "with": aparecen DENTRO
 * de nombres de grupos reales ("Beto Zabala y Su Conjunto",
 * "Earth, Wind & Fire") y partirlos dejaría fichas amputadas.
 * La coma es el separador con el que Jellyfin une varios
 * artistas; "feat." señala al invitado, nunca al principal.
 *
 * Trade-off documentado: un grupo cuyo nombre lleva coma
 * ("Earth, Wind & Fire") quedaría como "Earth". Es el precio del
 * criterio «solo el primer nombre» — si algún día afecta a una
 * ficha real, el nombre en la BD se corrige a mano y la ficha
 * conserva sus pases (el slug queda estable).
 *
 * Si no hay separador (o el recorte dejaría el nombre vacío)
 * devuelve el nombre tal cual.
 */
function qcrStatsArtistaPrincipal(string $nombre): string
{
    $nombre = trim($nombre);
    if ($nombre === '') {
        return '';
    }

    $trozos = preg_split(
        '/(?:,[[:space:]]*|;[[:space:]]*|[[:space:]]+(?:feat\.?|ft\.?|featuring|duet[[:space:]]+with)[[:space:]]+)/i',
        $nombre,
        2
    );
    if (!is_array($trozos) || count($trozos) < 2) {
        return $nombre;
    }

    $principal = trim((string)$trozos[0]);
    return $principal !== '' ? $principal : $nombre;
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

    // v0.1.11 — SOLO el artista principal (primer nombre): los
    // pases de "Alyona Yarushina, Bryan Adams" alimentan la ficha
    // de "Alyona Yarushina". clave/slug/nombre y el propio pase
    // usan el mismo nombre: jamás nace una ficha del dúo.
    $artist = qcrStatsArtistaPrincipal($artist);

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

    // Imagen de la ficha (FOTO del artista vía ArtistArtwork,
    // v0.1.13): nace con la ficha; si falla, se reintenta con
    // calma en pases futuros. JAMÁS rompe el registro (ya quedó
    // confirmado con commit).
    try {
        qcrStatsOgGarantizar($db, $clave, $res['nueva_ficha'], $itemId);
    } catch (Throwable $e) { /* la ficha funciona igual sin imagen */ }

    return $res;
}

// ── Imagen de la ficha: foto del artista (ArtistArtwork) ─────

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
 * (v0.1.13: SOLO como plan B de la foto del artista — vía directa
 * del endpoint ArtistArtwork —, no como imagen principal.)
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
 * Garantiza la imagen de una ficha (v0.1.13: la FOTO del ARTISTA,
 * pedida al endpoint ArtistArtwork a 250 px — ya no la portada del
 * primer álbum):
 *   - Vía 1 (directa): baja AHORA la foto que el plugin expone en
 *     …/NowPlaying/ArtistArtwork. Como esta función SOLO se invoca
 *     tras registrar un pase de ESTE artista, el endpoint devuelve
 *     exactamente SU foto — vale para la ficha nueva y también
 *     para reintentos de fichas viejas en cualquier pase suyo.
 *   - Vía 2 (itemId): si el plugin no expuso la foto, plan B con
 *     la plantilla de imágenes de Jellyfin (Images/Primary del
 *     item del primer pase) a 250 px.
 *   - Ficha pendiente: reintenta con calma (≥ OG_RETRY_SECONDS
 *     desde el último intento).
 */
function qcrStatsOgGarantizar(PDO $db, string $clave, bool $nuevaFicha, string $itemId): void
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

    // 1) Vía directa: la FOTO del artista que el plugin expone
    //    AHORA en ArtistArtwork (v0.1.13). Todo pase de este
    //    artista es un momento válido para bajarla.
    $bytes = null;
    $urlArtista = qcrArtistArtworkUrl();
    if ($urlArtista !== '') {
        $urlFoto = buildCoverDownloadUrl($urlArtista, ARTIST_IMG_SIZE);
        if ($urlFoto !== '') {
            $bytes = fetchCoverBytes($urlFoto);
        }
    }

    // 2) Vía itemId (plantilla de imágenes de Jellyfin configurada):
    //    plan B si el endpoint de fotos no respondió.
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
    // v0.1.11: buscar por el artista PRINCIPAL del nombre
    $artist = qcrStatsArtistaPrincipal($artist);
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
        // v0.1.11: la ficha existe del ARTISTA PRINCIPAL (primer
        // nombre), así que la búsqueda se hace con él, pero el map
        // conserva el nombre original de la fila para que
        // covers-lib.php lo encuentre tal cual llega del historial.
        $claves = [];
        foreach ($artistas as $a) {
            $claves[md5(normalizeForKey(qcrStatsArtistaPrincipal($a)))] = $a;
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
 *  DESCENDENTE (v0.1.12: el más RECIENTE primero, el más antiguo
 *  abajo — pedido del administrador)]. Null si no existe.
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
        // v0.1.12: DESCENDENTE — la reproducción más reciente sale
        // primero y la más antigua queda abajo.
        $pases = $st->fetchAll();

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

        // v0.1.11: mismo criterio que el registro — la dedupe y el
        // alta usan el ARTISTA PRINCIPAL (si no, la reconciliación
        // recrearía la ficha del dúo que la normalización quitó).
        $artist = qcrStatsArtistaPrincipal($artist);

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

// ── Normalización de fichas existentes (v0.1.11) ─────────────

/**
 * v0.1.11 — Fusiona en el ARTISTA PRINCIPAL las fichas que nacieron
 * con nombre compuesto ("Alyona Yarushina, Bryan Adams" →
 * "Alyona Yarushina").
 *
 * Solo CLI (escritor único). Idempotente: correrlo de nuevo no
 * cambia nada. Dos caminos:
 *
 *   - CONVERSIÓN: si la ficha del artista principal NO existe, la
 *     ficha del dúo se convierte en ella (conserva sus pases, su
 *     slug se recalcula con el nombre nuevo y su og:image — la del
 *     primer álbum reproducido, que sigue siendo el mismo pase —
 *     se renombra a la clave nueva).
 *
 *   - FUSIÓN: si la ficha del principal YA existe, se mueven los
 *     pases (sin pisar pases del destino con el mismo ts), se
 *     recalculan totales y géneros del destino, y la ficha del dúo
 *     se elimina con su imagen (si al destino le falta imagen, el
 *     cron la reintenta solo con su og_itemid).
 *
 * Devuelve un informe plano para maintenance.php.
 */
function qcrStatsNormalizarArtistas(): array
{
    $res = [
        'revisadas' => 0, 'normalizadas' => 0, 'fusionadas' => 0,
        'convertidas' => 0, 'pases_movidos' => 0, 'imagenes_renombradas' => 0,
        'detalle' => [], 'error' => null,
    ];

    if (!qcrStatsEscrituraPermitida()) {
        $res['error'] = 'escritura_solo_cron';
        return $res;
    }
    $db = qcrStatsDb(true);
    if (!$db) {
        $res['error'] = 'sin_base_de_datos';
        return $res;
    }

    try {
        $filas = $db->query('SELECT clave, nombre FROM artistas ORDER BY nombre')->fetchAll();
    } catch (Throwable $e) {
        $res['error'] = 'lectura_fallida';
        return $res;
    }

    foreach ($filas as $fila) {
        $res['revisadas']++;

        $origenNombre  = (string)$fila['nombre'];
        $origenClave   = (string)$fila['clave'];
        $destinoNombre = qcrStatsArtistaPrincipal($origenNombre);
        if ($destinoNombre === $origenNombre || $destinoNombre === '') {
            continue;   // ya es un nombre simple: nada que hacer
        }
        $destinoClave = md5(normalizeForKey($destinoNombre));

        $movidos = 0;
        try {
            $db->beginTransaction();

            $st = $db->prepare('SELECT clave FROM artistas WHERE clave = ?');
            $st->execute([$destinoClave]);
            $destinoExiste = $st->fetchColumn() !== false;

            if ($destinoExiste) {
                // ── FUSIÓN: mover pases sin duplicar ts, recalcular, borrar ──
                $mover = $db->prepare(
                    'INSERT INTO pases (artista, cancion, titulo, album, genero, itemid, duracion, ts)
                     SELECT ?, cancion, titulo, album, genero, itemid, duracion, ts
                     FROM pases p
                     WHERE p.artista = ?
                       AND NOT EXISTS (SELECT 1 FROM pases q WHERE q.artista = ? AND q.ts = p.ts)'
                );
                $mover->execute([$destinoClave, $origenClave, $destinoClave]);
                $movidos = (int)$mover->rowCount();
                $db->prepare('DELETE FROM pases WHERE artista = ?')->execute([$origenClave]);

                // Géneros acumulados: unir ambos y respetar el tope
                $stg = $db->prepare('SELECT generos FROM artistas WHERE clave = ?');
                $generos = [];
                foreach ([$destinoClave, $origenClave] as $c) {
                    $stg->execute([$c]);
                    $g = json_decode((string)$stg->fetchColumn(), true);
                    if (is_array($g)) {
                        foreach ($g as $gen) {
                            if ($gen !== '' && !in_array($gen, $generos, true)) {
                                $generos[] = $gen;
                            }
                        }
                    }
                }
                $generos = array_slice($generos, 0, MAX_GENEROS_FICHA);

                // Totales del destino recalculados DESDE SUS PASES
                // (con los movidos ya dentro): nada de sumas a ciegas.
                $db->prepare(
                    'UPDATE artistas SET
                        reproducciones = (SELECT COUNT(*) FROM pases WHERE artista = ?),
                        segundos       = (SELECT COALESCE(SUM(duracion), 0) FROM pases WHERE artista = ?),
                        primera        = (SELECT COALESCE(MIN(ts), primera) FROM pases WHERE artista = ?),
                        ultima         = (SELECT COALESCE(MAX(ts), ultima) FROM pases WHERE artista = ?),
                        generos        = ?
                     WHERE clave = ?'
                )->execute([
                    $destinoClave, $destinoClave, $destinoClave, $destinoClave,
                    json_encode($generos, JSON_UNESCAPED_UNICODE), $destinoClave,
                ]);

                $db->prepare('DELETE FROM artistas WHERE clave = ?')->execute([$origenClave]);

                // La imagen de la ficha del dúo ya no se usa: fuera
                // (el cron baja la correcta si al destino le falta).
                $imgOrigen = qcrStatsOgFilePath($origenClave);
                if (is_file($imgOrigen)) {
                    @unlink($imgOrigen);
                }

                $res['fusionadas']++;
            } else {
                // ── CONVERSIÓN: la ficha pasa a ser la del principal ──
                $slug = qcrStatsSlugUnico($db, $destinoNombre, $destinoClave);

                // Recalcular la clave de canción de cada pase con el
                // nombre nuevo (songKey usa el nombre del artista).
                $stp = $db->prepare('SELECT id, titulo FROM pases WHERE artista = ?');
                $stp->execute([$origenClave]);
                $upPase = $db->prepare('UPDATE pases SET artista = ?, cancion = ? WHERE id = ?');
                foreach ($stp->fetchAll() as $pase) {
                    $upPase->execute([
                        $destinoClave,
                        songKey($destinoNombre, (string)$pase['titulo']),
                        (int)$pase['id'],
                    ]);
                }

                $db->prepare('UPDATE artistas SET clave = ?, nombre = ?, slug = ? WHERE clave = ?')
                   ->execute([$destinoClave, $destinoNombre, $slug, $origenClave]);

                // og:image = imagen del primer álbum reproducido: el
                // primer pase NO cambia, así que la imagen sigue
                // siendo válida — solo se renombra a la clave nueva.
                $imgOld = qcrStatsOgFilePath($origenClave);
                $imgNew = qcrStatsOgFilePath($destinoClave);
                if (is_file($imgOld)) {
                    if (@rename($imgOld, $imgNew)) {
                        $res['imagenes_renombradas']++;
                    } else {
                        // Si el renombre falla, el cron reintenta solo
                        $db->prepare('UPDATE artistas SET og_estado = 0, og_intento = 0 WHERE clave = ?')
                           ->execute([$destinoClave]);
                    }
                }

                $res['convertidas']++;
            }

            $db->commit();
            $res['normalizadas']++;
            $res['pases_movidos'] += $movidos;
            $res['detalle'][] = $origenNombre . ' → ' . $destinoNombre
                . ($movidos > 0 ? ' (' . $movidos . ' pases movidos)' : '');
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                try { $db->rollBack(); } catch (Throwable $e2) { /* nada que revertir */ }
            }
            if ($res['error'] === null) {
                $res['error'] = 'stats_excepcion';
            }
            continue;
        }
    }

    return $res;
}

// ── Géneros musicales (v0.1.12) ──────────────────────────────
//
// Las fichas de género se DERIVAN de la tabla pases en el momento
// de la lectura (nada adicional que escribir): cada pase ya trae su
// género tal como llega de Jellyfin, así que los agregados por
// género están siempre al día sin tocar el cron.

// Reproducciones mostradas en la ficha de género (las ÚLTIMAS)
define('FICHA_GENERO_MAX_PASES', 10);

// Géneros en la lista «últimos géneros en antena» de la ficha
define('GENEROS_RECIENTES_LIMITE', 10);

// ── Top 25 (v0.1.12) ─────────────────────────────────────────
//
// Los 25 artistas / canciones / géneros MÁS ESCUCHADOS en una
// ventana MÓVIL de los últimos 12 meses: solo cuentan los pases
// con ts >= ahora - 365 días. Nada se acumula más allá del año
// (pedido del administrador) — se recalcula al vuelo desde pases,
// así que la ventana «se desliza» sola con el paso de los días.

define('TOP25_LIMITE', 25);
define('TOP25_VENTANA_SEGUNDOS', 365 * 86400);   // 12 meses

/**
 * Slug de URL para un género (mismo normalizador que los artistas,
 * con palabra de reserva 'genero' si el nombre es inutilizable).
 */
function qcrStatsSlugDeGenero(string $genero): string
{
    $g = trim($genero);
    if ($g === '') {
        return 'genero';
    }
    $slug = qcrStatsSlug($g);
    return $slug === 'artista' ? 'genero' : $slug;
}

/**
 * Agregados de TODOS los géneros con al menos un pase:
 * [nombre_genero => ['c'=>pases, 's'=>segundos, 'a'=>artistas
 *  distintos, 'p1'=>primera, 'p2'=>última]] — UNA consulta.
 */
function qcrStatsAgregadosGeneros(): array
{
    $db = qcrStatsDb();
    if (!$db) {
        return [];
    }
    try {
        $st = $db->query(
            "SELECT genero, COUNT(*) AS c, COALESCE(SUM(duracion), 0) AS s,
                    COUNT(DISTINCT artista) AS a, MIN(ts) AS p1, MAX(ts) AS p2
             FROM pases WHERE genero <> '' GROUP BY genero"
        );
        $out = [];
        foreach ($st->fetchAll() as $r) {
            $out[(string)$r['genero']] = [
                'c'  => (int)$r['c'],
                's'  => (int)$r['s'],
                'a'  => (int)$r['a'],
                'p1' => (int)$r['p1'],
                'p2' => (int)$r['p2'],
            ];
        }
        return $out;
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Mapa slug → nombre de género. Dos géneros distintos pueden caer
 * en el mismo slug («R&B» y «R n B»): la resolución es DETERMINISTA
 * — gana el de MÁS reproducciones y, en empate, el alfabéticamente
 * primero. Así genero.php?g=slug siempre muestra el mismo género
 * mientras no cambien los conteos.
 */
function qcrStatsMapaSlugsGeneros(?array $agregados = null): array
{
    if ($agregados === null) {
        $agregados = qcrStatsAgregadosGeneros();
    }
    $porSlug = [];
    foreach ($agregados as $nombre => $ag) {
        $porSlug[qcrStatsSlugDeGenero($nombre)][] = ['nombre' => $nombre, 'c' => $ag['c']];
    }
    $mapa = [];
    foreach ($porSlug as $slug => $candidatos) {
        usort($candidatos, static function ($x, $y) {
            if ($y['c'] !== $x['c']) {
                return $y['c'] - $x['c'];
            }
            return strcmp($x['nombre'], $y['nombre']);
        });
        $mapa[$slug] = $candidatos[0]['nombre'];
    }
    return $mapa;
}

/**
 * Ficha de un género para genero.php / genero-data.php:
 *   genero, slug, reproducciones, segundos, artistas (únicos),
 *   primera, ultima, pases (ÚLTIMAS 10, DESCENDENTE, con el artista
 *   resuelto — nombre y slug — para enlazar su ficha) y recientes
 *   (los últimos 10 géneros en antena, para la lista de la ficha).
 * Null si el slug no corresponde a ningún género (404).
 */
function qcrStatsFichaGenero(string $slug): ?array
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
        $agregados = qcrStatsAgregadosGeneros();
        if ($agregados === []) {
            return null;
        }
        $mapa = qcrStatsMapaSlugsGeneros($agregados);
        if (!isset($mapa[$slug])) {
            return null;
        }
        $genero = $mapa[$slug];
        $ag = $agregados[$genero];

        // Últimas 10 reproducciones del género (reciente → antiguo).
        // LEFT JOIN con artistas: cada fila lleva el nombre y el slug
        // de la ficha del artista que la cantó (clic → ficha).
        $st = $db->prepare(
            'SELECT p.titulo, p.album, p.duracion, p.ts, p.itemid,
                    a.nombre AS artista, a.slug AS artista_slug
             FROM pases p LEFT JOIN artistas a ON a.clave = p.artista
             WHERE p.genero = ?
             ORDER BY p.ts DESC, p.id DESC
             LIMIT ' . FICHA_GENERO_MAX_PASES
        );
        $st->execute([$genero]);
        $pases = [];
        foreach ($st->fetchAll() as $r) {
            $pases[] = [
                'titulo'       => (string)$r['titulo'],
                'album'        => (string)$r['album'],
                'duracion'     => (int)$r['duracion'],
                'ts'           => (int)$r['ts'],
                'itemid'       => (string)$r['itemid'],
                'artista'      => (string)($r['artista'] ?? ''),
                'artista_slug' => (string)($r['artista_slug'] ?? ''),
            ];
        }

        return [
            'genero'         => $genero,
            'slug'           => $slug,
            'reproducciones' => $ag['c'],
            'segundos'       => $ag['s'],
            'artistas'       => $ag['a'],
            'primera'        => $ag['p1'],
            'ultima'         => $ag['p2'],
            'pases'          => $pases,
            'recientes'      => qcrStatsGenerosRecientes(GENEROS_RECIENTES_LIMITE),
        ];
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * Los ÚLTIMOS géneros en antena (ordenados por su pase más reciente):
 * [ ['nombre','slug','reproducciones','ultima'], … ] — la «lista de
 * los últimos 10 géneros musicales» de la ficha de género.
 */
function qcrStatsGenerosRecientes(int $limite = GENEROS_RECIENTES_LIMITE): array
{
    $db = qcrStatsDb();
    if (!$db) {
        return [];
    }
    try {
        $st = $db->query(
            "SELECT genero, COUNT(*) AS c, MAX(ts) AS u FROM pases
             WHERE genero <> '' GROUP BY genero
             ORDER BY u DESC, c DESC LIMIT " . max(1, $limite)
        );
        $out = [];
        foreach ($st->fetchAll() as $r) {
            $nombre = (string)$r['genero'];
            $out[] = [
                'nombre'         => $nombre,
                'slug'           => qcrStatsSlugDeGenero($nombre),
                'reproducciones' => (int)$r['c'],
                'ultima'         => (int)$r['u'],
            ];
        }
        return $out;
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Filas de GÉNERO para el sitemap: ['slug', 'ultima'] — deduplicadas
 * por slug con el mismo criterio de la ficha (gana el más reproducido).
 * Null si no hay base de datos disponible.
 */
function qcrStatsFilasSitemapGeneros(): ?array
{
    $db = qcrStatsDb();
    if (!$db) {
        return null;
    }
    try {
        $agregados = qcrStatsAgregadosGeneros();
        $mapa = qcrStatsMapaSlugsGeneros($agregados);
        $out = [];
        foreach ($mapa as $slug => $nombre) {
            $out[] = ['slug' => $slug, 'ultima' => (int)$agregados[$nombre]['p2']];
        }
        usort($out, static function ($x, $y) {
            return $y['ultima'] <=> $x['ultima'];
        });
        return $out;
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * Datos del TOP 25 para top25.php / top25-data.php: los 25 artistas,
 * las 25 canciones y los 25 géneros más escuchados en los últimos
 * 12 meses (ventana móvil sobre pases; nada se acumula más allá del
 * año). Null si no hay base de datos disponible.
 *
 *   artistas  → [ ['nombre','slug','reproducciones','ultima'], … ]
 *     clic → ficha del artista.
 *   canciones → [ ['titulo','artista','artista_slug','reproducciones'], … ]
 *     clic → ficha del artista que la canta (pedido del administrador).
 *     El título mostrado es el del pase más reciente del grupo
 *     (SQLite: la columna suelta acompaña al MAX(ts)).
 *   generos   → [ ['nombre','slug','reproducciones'], … ]
 *     clic → ficha del género.
 *   resumen   → pases / artistas / canciones / géneros distintos de
 *     la ventana (estadísticas de cabecera).
 */
function qcrStatsTop25(): ?array
{
    $db = qcrStatsDb();
    if (!$db) {
        return null;
    }

    try {
        $desde = time() - TOP25_VENTANA_SEGUNDOS;

        // ── Top 25 artistas ──
        $st = $db->prepare(
            'SELECT p.artista, a.nombre, a.slug, COUNT(*) AS c, MAX(p.ts) AS u
             FROM pases p LEFT JOIN artistas a ON a.clave = p.artista
             WHERE p.ts >= ?
             GROUP BY p.artista
             ORDER BY c DESC, a.nombre ASC
             LIMIT ' . TOP25_LIMITE
        );
        $st->execute([$desde]);
        $artistas = [];
        foreach ($st->fetchAll() as $r) {
            $nombre = (string)($r['nombre'] ?? '');
            if ($nombre === '') {
                continue;   // sin ficha (no debería pasar): sin enlace, fuera
            }
            $artistas[] = [
                'nombre'         => $nombre,
                'slug'           => (string)($r['slug'] ?? ''),
                'reproducciones' => (int)$r['c'],
                'ultima'         => (int)$r['u'],
            ];
        }

        // ── Top 25 canciones (grupo = artista + clave de canción) ──
        $st = $db->prepare(
            'SELECT p.titulo, MAX(p.ts) AS u, a.nombre, a.slug, COUNT(*) AS c
             FROM pases p LEFT JOIN artistas a ON a.clave = p.artista
             WHERE p.ts >= ?
             GROUP BY p.artista, p.cancion
             ORDER BY c DESC, u DESC
             LIMIT ' . TOP25_LIMITE
        );
        $st->execute([$desde]);
        $canciones = [];
        foreach ($st->fetchAll() as $r) {
            $nombre = (string)($r['nombre'] ?? '');
            if ($nombre === '') {
                continue;
            }
            $canciones[] = [
                'titulo'         => (string)$r['titulo'],
                'artista'        => $nombre,
                'artista_slug'   => (string)($r['slug'] ?? ''),
                'reproducciones' => (int)$r['c'],
            ];
        }

        // ── Top 25 géneros ──
        $st = $db->prepare(
            "SELECT genero, COUNT(*) AS c FROM pases
             WHERE ts >= ? AND genero <> ''
             GROUP BY genero ORDER BY c DESC, genero ASC
             LIMIT " . TOP25_LIMITE
        );
        $st->execute([$desde]);
        $generos = [];
        foreach ($st->fetchAll() as $r) {
            $nombre = (string)$r['genero'];
            $generos[] = [
                'nombre'         => $nombre,
                'slug'           => qcrStatsSlugDeGenero($nombre),
                'reproducciones' => (int)$r['c'],
            ];
        }

        // ── Resumen de la ventana (cabecera de la ficha) ──
        $st = $db->prepare(
            'SELECT COUNT(*) AS p, COUNT(DISTINCT artista) AS a,
                    COUNT(DISTINCT cancion) AS c
             FROM pases WHERE ts >= ?'
        );
        $st->execute([$desde]);
        $resumen = $st->fetch();
        $st = $db->prepare("SELECT COUNT(DISTINCT genero) FROM pases WHERE ts >= ? AND genero <> ''");
        $st->execute([$desde]);
        $generosDistintos = (int)$st->fetchColumn();

        return [
            'desde'    => $desde,
            'hasta'    => time(),
            'artistas' => $artistas,
            'canciones' => $canciones,
            'generos'  => $generos,
            'resumen'  => [
                'pases'     => (int)($resumen['p'] ?? 0),
                'artistas'  => (int)($resumen['a'] ?? 0),
                'canciones' => (int)($resumen['c'] ?? 0),
                'generos'   => $generosDistintos,
            ],
        ];
    } catch (Throwable $e) {
        return null;
    }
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
