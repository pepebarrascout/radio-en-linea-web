# Registro de correcciones — Que Chilero Radio

Fecha: 2026-09-14 (actualizado 2026-12-02) · Proyecto: Que Chilero Radio

## 🎯 Problema principal (reportado)

> "Debe actualizar la lista de canciones recientes de forma automática. Actualmente funciona hasta que algún usuario entra en la web."

**Causa raíz:** el historial lo registraba el NAVEGADOR de cada visitante (App.tsx detectaba el cambio de canción y hacía POST a la API). Si nadie tenía la web abierta, nadie registraba canciones: la lista quedaba congelada y las canciones emitidas mientras nadie visitaba el sitio se perdían para siempre.

**Solución:** el registro del historial se traslada al SERVIDOR con `api/cron-update.php`, un script PHP que se ejecuta cada minuto vía cron. Consulta el endpoint NowPlaying del plugin de Jellyfin y registra las canciones nuevas 24/7, haya o no visitantes. El navegador queda como respaldo idempotente (si el cron ya registró la canción, su envío es ignorado automáticamente).

## 🔧 Correcciones aplicadas

### Backend (`api/`)

| Archivo | Corrección |
|---|---|
| `history-lib.php` (NUEVO) | Lógica compartida: lectura/escritura con `flock` (bloqueo de archivos), zona horaria `America/Guatemala`, deduplicación consciente de la duración (misma canción repetida tras pasar su duración se registra como nuevo pase), escritura atómica, límite de 10 entradas, campo interno `ts`. |
| `history.php` | Reescrito: ahora es idempotente (POST registra solo si el cron no lo hizo), respuestas con `Cache-Control: no-store` (el navegador nunca muestra historial viejo cacheado), el campo interno `ts` no se expone, compatible con el formato anterior. |
| `cron-update.php` (NUEVO) | ⭐ Actualizador automático 24/7: consulta NowPlaying (cURL con timeout de 8 s y fallback a `file_get_contents`), registra canciones nuevas, idempotente, log opcional en `cron-update.log`, modo CLI (`--verbose`, `--url=` para pruebas) y modo HTTP opcional protegido por `CRON_SECRET_KEY`. Salida con código 1 si Jellyfin no responde. |
| `.htaccess` | Corregida sintaxis mixta de Apache 2.2 (podía causar error 500): ahora Apache 2.4 (`Require all denied`) con fallback a 2.2. `history.json` y `cron-update.log` ahora SÍ están protegidos contra acceso directo HTTP (antes el bloque "proteger" en realidad permitía el acceso). Corregido también el `RewriteRule` del preflight OPTIONS. |

### Frontend (`src/`, `index.html`)

| Archivo | Corrección |
|---|---|
| `App.tsx` | (1) Nueva lógica de historial: respaldo idempotente en vez de guardar la canción "anterior" al detectar cambios. (2) Portada: la URL con cache-busting se calcula una vez por canción con `useMemo` — antes se regeneraba en cada render (cada 10 s) y la portada parpadeaba/recargaba sin necesidad. (3) Todas las llamadas `fetch` con `cache: 'no-store'`. (4) El mensaje del panel de programación distingue "Cargando..." de "No hay programación para este día". (5) Año del copyright dinámico. |
| `data.ts` | Marca: artista por defecto "Que Chilero Radio" (antes "Radio Online"). |
| `index.html` | Título de la pestaña: "Que Chilero Radio - En Vivo". |
| Header/Footer | Marca actualizada a "Que Chilero Radio" en encabezado y pie. |

### Otros

| Archivo | Corrección |
|---|---|
| `README.md` | Actualizado: marca nueva, arquitectura del registro 24/7 e instrucciones de configuración del cron (cPanel y crontab). |
| `.gitignore` | Se excluyen los datos del servidor: `api/history.json` y `api/cron-update.log`. |

## ✅ Verificación realizada

- **Compilación**: `tsc --noEmit` y `vite build` sin errores (29 módulos).
- **Pruebas unitarias de la librería PHP**: 16/16 OK (deduplicación, repeticiones, zona horaria, límite de 10, formato de duración, validaciones).
- **Pruebas de integración**: 17/17 OK — endpoint GET/POST, HTTP 400/405, cache headers, 12 POSTs paralelos de la misma canción sin duplicados, 8 POSTs paralelos de canciones distintas sin corrupción del JSON, ciclo completo del cron (sin transmisión → registro → idempotencia → cambio de canción → error de red).
- **Prueba real**: el cron registró correctamente la canción en emisión en ese momento (Bananarama - Twisting) contra el endpoint real de Jellyfin, con hora de Guatemala y sin duplicar en la segunda ejecución.
- **Visual**: capturas en tema claro, tema oscuro y móvil (390px) confirmando que el diseño, colores y estructura se conservan intactos.

## 🚀 Puesta en marcha (importante)

1. Sube `index.html`, `assets/` y `api/` al servidor (`public_html/qc/`).
2. Visita `http://tu-dominio.com/qc/api/install.php` una vez y luego elimina ese archivo.
3. **Configura el cron** (esto es lo que mantiene la lista actualizada 24/7):
   - cPanel → Cron Jobs → cada 1 minuto:
     `php /home/usuario/public_html/qc/api/cron-update.php >/dev/null 2>&1`
   - VPS: `crontab -e` → `* * * * * php /var/www/tu-web/api/cron-update.php >/dev/null 2>&1`
4. Comprueba: `php api/cron-update.php --verbose` debe mostrar `REGISTRADA: ...`.

---

# FASE 2 — Migración a PHP + JS vanilla, portadas, votos, favicon y PWA

Fecha: 2026-09-14

## 🔄 Migración completa (sin rastro de React)

| Antes (React) | Ahora (PHP + vanilla) |
|---|---|
| `index.html` + `src/App.tsx` + `src/data.ts` | `index.php` (HTML completo, editable en cPanel) |
| Lógica en React (bundle JS de ~159 KB) | `assets/js/app.js` (~29 KB, sin framework) |
| Build con Vite/Tailwind en cada cambio | CSS compilado una vez (`assets/css/app.css`, 32 KB) |
| `package.json`, `node_modules`, `tsconfig`, `vite.config.js` | Eliminados — no se necesita Node en producción |

- Mismo diseño, colores, tipografías (Inter/Poppins), iconos (Font Awesome),
  animaciones y comportamiento responsivo — verificado con capturas
  claro/oscuro y móvil 390 px.
- El tema claro/oscuro se aplica ANTES de pintar (script en `<head>` con
  `localStorage`), eliminando el destello de tema al cargar.
- Las diferencias de color claro/oscuro que en React eran condicionales
  `isDark ? … : …` ahora son clases semánticas CSS (`.text-brand`,
  `.player-card`, `.pill`, `.tab-btn`, …) con valores idénticos a los de
  Tailwind v4 (oklch). Resultado visual 1:1, HTML más limpio.
- La programación semanal se carga con ruta relativa (`./programacion.json`),
  eliminando cualquier problema de CORS también en desarrollo local.
- Portada del reproductor: se fuerza `https` y se normaliza `maxWidth=720`
  (antes, si Jellyfin devolvía la URL sin `?`, el cache-busting `&t=` la
  rompía y la portada no cargaba).

## 🖼️ Portadas en el historial (nuevo)

- `api/covers-lib.php`: cuando el cron registra una canción, descarga su
  portada redimensionada (`maxWidth=150`) desde Jellyfin y la guarda como
  `api/covers/{md5(artista|título)}.jpg` (escritura atómica, validación de
  magic-bytes JPEG/PNG/WebP, idempotente).
- `gcCovers()`: en cada pasada del cron se borran las portadas de canciones
  que ya salieron del top 10 y los `.tmp` huérfanos (+1 h).
- `api/history.php` devuelve el campo `cover` (URL local o `null`); la web
  muestra la miniatura o un placeholder con la marca.
- `QCR_COVERS_DIR` / `QCR_DATA_DIR` / `QCR_HISTORY_FILE` (env) permiten
  redirigir las rutas (útil para pruebas y para sacar datos del webroot).

## 👍 Votos "me gusta / no me gusta" (nuevo)

- Botones en la canción actual y en cada fila del historial (iconos
  Font Awesome, estado activo de marca). En móvil los botones del
  historial muestran solo el icono para no comprimir el título.
- Sin registro: cookie anónima `qc_vid` (1 año, HttpOnly, SameSite=Lax,
  Secure en HTTPS) que identifica al visitante.
- **Un voto activo por visitante y canción, CAMBIABLE**: votar el otro botón
  cambia el voto; pulsar el mismo lo anula (`vote: "remove"`).
- Almacenamiento **JSON puro** (elección del propietario): `api/data/votes.json`
  (conteos por canción) y `api/data/voters.json` (votos por visitante,
  acotado a 500 canciones por votante y con purga de votantes sin votos).
  Escrituras atómicas con `flock` en orden fijo (sin interbloqueos).
- `api/vote.php`: GET (conteos + mis votos) / POST (votar, con validaciones).
- `api/votes.php`: **export público para Jellyfin** — canciones ordenadas por
  más "me gusta" (`artist`, `title`, `likes`, `dislikes`, `score`). Sin
  exportación periódica: siempre está al día. Nunca expone votantes.
- `api/data/.htaccess` bloquea el acceso directo a los JSON privados.

## 🌐 Favicon y PWA instalable (nuevo)

- Iconos provisionales generados con la marca (monograma "QC" sobre degradado
  navy #000080→#0000b3 con ondas de radio): `favicon.svg`, `favicon.ico`,
  `favicon-32.png`, `icon-192/512.png`, `icon-maskable-192/512.png`,
  `apple-touch-icon.png`. Para usar el logo oficial solo hay que
  sobrescribir esos archivos (misma ruta/tamaño) y subir la versión de
  `CACHE_NAME` en `sw.js`.
- `manifest.webmanifest`: nombre, `start_url`/`scope` relativos (funciona en
  `/qc/`), standalone, theme color de marca, iconos normal + maskable.
- `sw.js`: precache del shell, *stale-while-revalidate* para estáticos,
  red-primero para navegación y **sin cachear** `api/*`, artwork de Jellyfin
  ni el stream de audio (los datos en vivo nunca quedan obsoletos).
- `meta` iOS (apple-touch-icon, apple-mobile-web-app-*) y `theme-color`.
- Media Session API: título, artista y portada en la pantalla de bloqueo;
  botones play/pause del sistema conectados.

## 🧪 Verificación

- 41 pruebas unitarias (votos, claves de canción, portadas, GC) — OK.
- 46 pruebas de integración HTTP (página, estáticos, manifest, API de
  historial y votos con cookies, ciclo completo del cron con mock de
  Jellyfin: descarga de portada 150 px, idempotencia, GC del top 10,
  persistencia de votos) — OK.
- Capturas con navegador real: tema claro, oscuro, móvil 390 px, voto con
  cambio de estado, badge AHORA en programación, persistencia del tema
  tras recargar — diseño idéntico al original.

---

# Fase 3 — Ciclo semanal de votos (Opción C) y paquete limpio

Fecha: 2026-09-15

## 🔄 Consumo semanal de votos con token (opción elegida: lectura consumidora)

| Archivo | Cambio |
|---|---|
| `votes.php` | Dos modos: **sin token** = solo lectura (no toca nada, útil para mirar); **con `?token=`** = consumo semanal. Token constante `VOTES_CONSUME_TOKEN` (o env `QCR_VOTES_TOKEN`), comparado con `hash_equals`. Error 403 con token inválido. La respuesta del consumo incluye `consumido: true` y el nombre del respaldo. |
| `vote-lib.php` | Nueva `consumeAllVotes()`: bajo lock en orden fijo (voters→votes, mismo que `applyVote` → sin deadlocks), lee todo, **guarda respaldo** `api/data/votes-archivo-AAAA MMDD-HHMMSS.json` y SOLO si el respaldo triunfa **vacía `votes.json` Y `voters.json`** (contador a cero y todos pueden volver a votar: ciclo nuevo). Si el respaldo falla → error y NO se resetea (cero pérdida). Nueva `pruneVoteArchives()` conserva los últimos 12 respaldos (≈ 3 meses semanales). Nueva `buildJellyfinSongs()` (refactor compartido). Registro de auditoría en `api/data/votes-log.txt`. |
| `install.php` | Verifica también `data/.htaccess` y `covers/.htaccess`; añade el paso del consumo semanal de Jellyfin. |
| `sw.js` | `CACHE_NAME` sube a `qcr-static-v2` (refresco garantizado de caché en la próxima visita). |

**Consumo de Jellyfin (1 vez/semana):** `GET /qc/api/votes.php?token=TOKEN`. Con la semana sin votos responde `count: 0` sin crear respaldos inútiles. Los respaldos viven en `api/data/` (protegido por .htaccess, no accesible por web).

## 🧹 Paquete de producción limpio

- El ZIP entregado contiene **solo lo estrictamente necesario**: `index.php`,
  `manifest.webmanifest`, `sw.js`, `programacion.json.example`, `assets/`
  (css/js/img) y `api/` (php + .htaccess). Sin `README.md`, `CAMBIOS.md`,
  `LICENSE`, `.gitignore` ni `cssbuild/` (quedan fuera del paquete).
- Retirados del proyecto los archivos orientados a repositorio
  (`LICENSE`, `.gitignore`) y la referencia al repositorio en la
  documentación, hasta que se decida subir a GitHub.

## 🧪 Verificación (fase 3)

- 21 pruebas unitarias del ciclo de consumo (`scripts/test-consume.php`) — OK.
- 16 pruebas HTTP del ciclo completo: solo lectura no toca datos, token
  inválido → 403 sin tocar nada, consumo con token entrega/respalda/reinicia,
  segundo consumo → 0, re-voto posible en el ciclo nuevo — OK.
- Regresión: 28 unitarias + 46 de integración — OK (111 aserciones verdes).

---

# Fase 4 — UX móvil, privacidad de votos, itemId de Jellyfin y refrescos

Fecha: 2026-09-15

## 📱 Frontend (`index.php`, `assets/js/app.js`, `assets/css/app.css`)

| Cambio | Detalle |
|---|---|
| Hora oculta en móvil | En «Últimas canciones» la columna de hora se oculta en pantallas pequeñas (`hidden md:inline-block`): más espacio para el nombre de la canción. En escritorio se mantiene. |
| Votos sin números | Los conteos ya NO se muestran (ni reproductor ni historial): solo el estado propio (👍/👎 activo). `vote.php` GET devuelve solo `myVotes` mapeado por `artista||título`; el POST ya no responde conteos. |
| itemId al votar | Los botones llevan `data-itemid` (GUID de Jellyfin) y el POST lo envía; el servidor lo usa como clave del voto. |
| Banner de instalación | Al entrar aparece un banner fijo inferior «Instalar Que Chilero Radio» (Android: diálogo nativo vía `beforeinstallprompt`; iOS: instrucciones Compartir → Añadir a inicio; cierrable con «Ahora no», se recuerda en localStorage; oculto si ya está instalada). CSS propio añadido a `app.css` (no requiere regenerar Tailwind). |
| Portada del player | ⭐ El artwork de Jellyfin tiene SIEMPRE la misma URL (devuelve la portada de la canción actual) y el navegador la servía cacheada: ahora lleva parámetro `v=` con la clave de la canción → se descarga la portada nueva al cambiar la canción. |
| Miniaturas del historial | `loadHistory()` corre cada 60 s (antes solo al cambiar de canción): las portadas que el cron descargó unos segundos tarde aparecen solas. Si el JSON no cambió, no re-pinta (no interfiere con toques). |
| Badge AHORA / programación | `renderSchedule()` se evalúa cada 60 s: el badge AHORA salta al programa nuevo solo. `programacion.json` se re-lee cada 5 min con cache-busting y el service worker dejó de cachearlo → los cambios manuales se ven al recargar (y a los 5 min sin recargar). |
| Analítica | Script de Umami (`stats.blogsdeguatemala.com`) añadido antes de `</body>`. |

## ⚙️ Backend (`api/`)

| Archivo | Cambio |
|---|---|
| `history-lib.php` | `registerSong()` guarda `itemId` (sanitizado `sanitizeItemId()`); se expone en el GET/POST del historial. |
| `cron-update.php` | Pasa el `itemId` de NowPlaying al historial. |
| `vote-lib.php` | `applyVote()` acepta `$itemId`: si es válido es la CLAVE del voto (antes md5(artista|título); sin itemId sigue funcionando con md5). `votes.json` guarda el itemId. Nueva `getMyVotesPublic()` (une voters+votes y devuelve pares `artista||título`, nunca conteos). Export incluye `itemId`. |
| `vote.php` | GET → solo `{myVotes}`; POST → acepta itemId, responde `{success,key,myVote}` SIN conteos. |
| `votes.php` | Ahora SIEMPRE requiere token (403 sin él). Modo `&ver=1` para mirar sin consumir. Export incluye `itemId` de cada canción. |
| ~~`install.php`~~ | **ELIMINADO** (petición del usuario): todo se auto-crea (`history.json`/`votes.json`/`voters.json` en la primera escritura; `data/` y `covers/` vienen en el ZIP con su `.htaccess`). Verificación documentada en README. |
| `sw.js` | `CACHE_NAME` → `qcr-static-v3`; excluye `programacion.json` de la caché (siempre red). |

## 🧪 Verificación (fase 4)

- Unitarias ciclo: 26 OK · HTTP ciclo: 23 OK · Integración: 50 OK · Unitarias votos/portadas: 28 OK.
- Nuevas coberturas: itemId como clave, export con itemId, 403 sin token, ver=1 no consume, POST/GET sin conteos, myVotes mapeado por artista||título, historial expone itemId.
- `node --check app.js` OK; sintaxis PHP de todos los endpoints OK.
- TLS verificado contra el servidor real de la radio (entonces el cliente accedía directo; desde v0.1.1 el navegador ya no contacta con ese servidor: lo hacen los proxys del propio hosting).

---

# FASE 5 — Miniatura instantánea, voto persistente, identidad visual y release v0.1.0

Fecha: 2026-09-15

## 🐞 Bugs corregidos

| Bug | Causa raíz | Solución |
|---|---|---|
| La marca "ya voté" desaparecía al recargar o reabrir el navegador | `loadVotes()` llamaba a `ingestVoteCounts()` (eliminada en fase 4 con los conteos públicos): `ReferenceError` → los `myVotes` del servidor nunca se aplicaban | `loadVotes()` usa `ingestMyVotes()` (reemplazo completo desde la cookie anónima) **+ persistencia en `localStorage`** (`qcr-myvotes`, máx. 500): la marca se pinta al instante al cargar, sobrevive recargas/cierres, se confirma con el servidor y se limpia sola cuando el ciclo semanal se consume (todos pueden revotar) |
| La miniatura de la última canción no aparecía hasta cambiar de canción o recargar | El historial solo mostraba la portada del archivo local que baja el cron (hasta ~1 min); la imagen del artwork que el player YA había descargado no se reutilizaba | ⭐ `coverHtmlFor()` reutiliza **la misma URL del artwork ya descargada por el reproductor** para la fila de la canción actual (caché del navegador: instantáneo, cero red extra). Además el respaldo del navegador envía `artworkUrl` y `api/history.php` baja la portada local **al instante** (no espera al cron); el cron sigue siendo el respaldo 24/7 |

## 🎨 Identidad visual (quechilero.png)

| Elemento | Cambio |
|---|---|
| Iconos PWA | Regenerados desde el logo oficial (chile sobre círculo navy): `icon-192/512`, `icon-maskable-192/512` (fondo navy + contenido al 90% en zona segura), halo translúcido del original eliminado con máscara circular exacta |
| Favicons | `favicon-16/32.png`, `favicon.ico` (16+32+48) y `favicon.svg` regenerados |
| Logo en la web | Header, footer y banner de instalación usan ahora el logo real (antes emoji 📻) |
| Marcadores | Los placeholders de portada usan el icono de la marca (antes SVG genérico con 🎵) |
| `sw.js` | `CACHE_NAME` → `qcr-static-v4` + precache de los iconos nuevos |

## 🔒 Seguridad / repositorio

| Cambio | Detalle |
|---|---|
| Token fuera del código | `VOTES_CONSUME_TOKEN` ya NO está hardcodeado: se lee de la variable de entorno `QCR_VOTES_TOKEN` o de `api/config.php` (NO versionado; plantilla `api/config.example.php`). Sin token configurado el consumo responde **503 `token_no_configurado`** con instrucciones. `cron-update.php` admite también overrides por config/env (`QCR_NOWPLAYING_URL`, `QCR_CRON_SECRET`) |
| Repositorio GitHub | Publicado en `pepebarrascout/radio-en-linea-web` con `README.md` al estilo del plugin Radio Online (badges, características, instalación wget+unzip, API, solución de problemas), `LICENSE` MIT y `.gitignore` (config.php, datos runtime, programacion.json) |
| Release v0.1.0 | ZIP de producción adjunto a la release: solo archivos de la web, listo para `wget` + `unzip` en el servidor |

## 🧪 Verificación (fase 5)

- Unitarias ciclo: OK · HTTP ciclo: OK · Integración v2: OK · Unitarias votos/portadas: OK (suites adaptadas al token por entorno).
- `node --check app.js` OK; sintaxis PHP de todos los endpoints OK.
- Smoke: banner de instalación, Umami, iconos nuevos, miniatura instantánea y persistencia de voto validados en navegador.

---

# v0.1.1 — Programación legible, pie limpio y cero dominios en el código

## 📐 Interfaz

| Cambio | Detalle |
|---|---|
| Programación semanal a 2 columnas | Cada fila ahora es **ícono → (título / horario / descripción)** en tres líneas apiladas: mucho más legible en pantallas grandes y pequeñas. Se conservan tipografías, colores, borde de acento, resaltado del programa al aire y el badge AHORA |
| Pie de página | Eliminada la frase "Todos los derechos reservados." (queda `© AÑO Que Chilero Radio.`) |

## 🛡️ Privacidad: el dominio del servidor de la radio desaparece del código

| Cambio | Detalle |
|---|---|
| `api/nowplaying.php` (NUEVO) | Proxy JSON de "Ahora suena": el navegador consulta el propio hosting (mismo origen, sin CORS). Caché de 5 s con `flock` (miles de oyentes no multiplican consultas), sirve la última respuesta válida si el upstream falla y **reescribe `artworkUrl` al proxy local** |
| `api/artwork.php` (NUEVO) | Proxy de portadas del reproductor (`maxWidth` saneado 16–2048). Valida magic bytes JPEG/PNG/WebP antes de servir: una página de error del upstream nunca llega al `<img>` |
| `api/np-lib.php` (NUEVO) | Punto único de resolución de la URL del servidor (env `QCR_NOWPLAYING_URL` → `api/config.php`). Descarga HTTP compartida (cURL + fallback) y "limpiador" que borra el host real de cualquier campo de texto de la respuesta |
| `app.js` | `NOW_PLAYING_URL` y `ARTWORK_FALLBACK_URL` apuntan a los proxys locales; el dominio real ya no existe en el código del cliente. Cache-busting de portada compatible con rutas relativas. Duplicado de `songMatchesNowPlaying()` eliminado |
| `covers-lib.php` | `ARTWORK_FALLBACK_URL` hardcodeado eliminado: usa el endpoint configurado. `buildCoverDownloadUrl()` admite `maxWidth` como parámetro (lo usa `artwork.php`); sin configuración devuelve `''` |
| `cron-update.php` | Sin valor por defecto del dominio: si falta configuración termina en error con la instrucción exacta (CLI) o 503 JSON (HTTP). `--url=` sigue disponible para pruebas |
| `history.php` | El `artworkUrl` relativa que envía el navegador (`api/artwork.php?...`) se traduce en el servidor a la URL real para bajar la portada al instante |
| `config.example.php` | `QCR_NOWPLAYING_URL_VALUE` pasa a ser el Paso 1 (obligatorio) con placeholder genérico; sin dominios reales en el repositorio |
| `sw.js` | Regla "hostname incluye jellyfin" eliminada (ya no hay tráfico directo); regla `/api/` cubre los proxys. `CACHE_NAME` → `qcr-static-v5` |
| Degradación elegante | Sin URL configurada, `nowplaying.php` responde un placeholder "Esperando transmisión…" → la web funciona nada más descomprimir el ZIP, sin errores en consola |

## 🧪 Verificación (v0.1.1)

- Nueva suite `scripts/test-fase6.sh`: **20/20** (proxy JSON sin host real, artwork validado, caché, traducción del artwork del navegador, placeholder sin configurar, cron exit 1, escaneo anti-hardcodeo del repo completo).
- Regresión completa: integración v2 **50/50**, ciclo **26/26**, HTTP ciclo **23/23**, votos/portadas **29/29**. `php -l` y `node --check` limpios.
- Escaneo: cero apariciones del dominio real, del token antiguo o de tokens de GitHub en el repositorio.

---

# v0.1.2 — Waveform, progreso de la canción y día siempre visible

## 🎛️ Interfaz

| Cambio | Detalle |
|---|---|
| **Waveform animada** junto al play | 24 barras verticales redondeadas (navy / azul en oscuro) donde antes estaba el texto "Escucha en vivo". Al reproducir, cada barra «baila» con su propio pico, ciclo y retardo aleatorios (efecto ecualizador); al pausar vuelven a quedar **planas** con transición suave. Es decorativa: no analiza el audio real (eso exigiría Web Audio API + CORS y gasta batería). Respeta `prefers-reduced-motion` y se desincroniza el arranque con retardos negativos |
| **Barra de progreso de la canción** | Barra fina ilustrativa bajo la píldora de duración: muestra cuánto avanzó la canción en emisión. **Sin etiquetas de tiempo** (el total ya se ve en la píldora, que queda intacta). Se oculta sola si no hay duración conocida o si la canción aún no está en el historial — nunca muestra un avance inventado. Se clampa al 100 % si la detección tardó más que la duración |
| **Pestaña del día siempre visible** | En móvil el contenedor de días se desliza horizontalmente: el día activo ahora se **auto-centra** al cargar la web, **al tocar** cualquier día (desplazamiento suave, sin re-pintar el HTML para no perder la posición) y **al cambiar el ancho** de la ventana (rotación, barra de URL del navegador) |

## ⚙️ Técnico

| Cambio | Detalle |
|---|---|
| `api/nowplaying.php` | Nuevos campos `elapsedSec` (segundos transcurridos de la canción) y `serverTime`. El cálculo se hace **en el servidor** restando `time()` − `ts` de `history[0]` cuando coincide con la canción en emisión: el navegador no depende del reloj del teléfono del oyente. `elapsedSec: null` → sin dato (el cliente oculta la barra). Retrocompatible: ningún campo cambió |
| `assets/js/app.js` | `initWaveform()` genera las barras con variables CSS aleatorias; `updatePlayButton()` alterna la clase `playing`; `durationStringToSeconds()` + `updateProgressFromNp()` + `renderProgress()` mantienen la barra (avance local de 1 s entre sondeos de 10 s, resincronizado en cada respuesta); `centerDayTab()` centra el día (`auto` al cargar/redimensionar, `smooth` al tocar); el clic de día ya no re-pinta el innerHTML (evita el salto brusco) |
| `assets/css/app.css` | Bloque propio al final (mismo patrón que el banner de instalación): `.waveform`, `@keyframes qcr-wave`, `.song-progress-track` / `.song-progress-fill`, variantes `.dark` y `prefers-reduced-motion` |
| `sw.js` | `CACHE_NAME` → `qcr-static-v6` (los visitantes reciben la nueva versión al recargar) |
| PWA | Instalación intacta: manifest, iconos, banner Android/iOS y registro del service worker sin cambios |

## 🧪 Verificación (v0.1.2)

- Nueva suite `scripts/test-fase7.sh`: **37/37** (elapsedSec ≈ esperado desde el historial, null sin coincidencia, placeholder con campos nuevos, HTML con waveform/progreso, CSS y JS nuevos, SW v6, PWA intacta, escaneo anti-secretos).
- Verificación en navegador real (viewport 390 px y escritorio): 24 barras generadas, reposo plano (5 px) → animación con picos al reproducir → planas al pausar; pestaña del día centrada al cargar (`scrollLeft` 303), al tocar Domingo (403) y tras redimensionar (321); barra de progreso visible con color de marca en claro y oscuro.
- Regresión completa: integración v2 **50/50**, ciclo **26/26**, HTTP ciclo **23/23**, votos/portadas **29/29**, fase 6 **20/20**. Total **185 aserciones** verdes. `php -l` + `node --check` limpios.
- Escaneo: cero tokens de GitHub, cero dominios reales del servidor de la radio y cero token de consumo en el repositorio.

---

# v0.1.3 — Ajustes tras la prueba en vivo (pausa real, progreso centrado, waveform viva, día siempre azul)

## 🎛️ Interfaz

| Cambio | Detalle |
|---|---|
| **Barra de progreso centrada** | Las píldoras de género/duración pasan a una **fila flex** (antes eran `inline-flex` alineadas a la línea base de texto, lo que dejaba un colchón invisible que «pegaba» la barra a las píldoras). La barra ahora usa el mismo margen arriba que hacia los botones de voto: queda **en medio exacto** entre la información de género y los botones me gusta / no me gusta |
| **El botón detiene de verdad** | En un stream en vivo «pausar» solo congela la reproducción: el navegador mantiene la conexión y **sigue descargando en segundo plano**; al reanudar continuaba donde se quedó (música del pasado) aunque el vivo ya cambiara de canción. Ahora el botón **corta la conexión y vacía el búfer** (`stopStream()`), y play **reconecta al borde del vivo** con un cache-buster (`startStream()`). Los botones de la pantalla de bloqueo / notificación (Media Session) usan la misma lógica |
| **Waveform más viva** | Movimiento tipo ecualizador más notorio: ciclos de **0.35–0.75 s** (antes 0.55–1.15 s) y picos de **14–40 px** (antes 10–28 px) en un contenedor más alto (**44 px** vs 32 px). Sigue siendo decorativa, plana al detener y respeta `prefers-reduced-motion` |
| **Día marcado siempre azul** | En móvil el estado `:hover` queda «pegado» al último botón tocado y, en tema oscuro, su fondo tenía mayor especificidad que el azul del día seleccionado: al tocar otro día «nadie» parecía marcado. Nueva regla `.tab-btn.tab-selected:hover` (claro y oscuro): el día elegido conserva **el mismo azul navy** del marcado inicial |

## ⚙️ Técnico

| Archivo | Cambio |
|---|---|
| `index.php` | Píldoras de género/duración envueltas en `flex flex-wrap gap-2` (el espaciado bajo ellas queda determinista); `#song-progress` con `mt-4` (igual al `mt-4` de los votos). Sin cambios de IDs: el JS no se entera |
| `assets/js/app.js` | `togglePlay()` dividido en `stopStream()` (pause + removeAttribute('src') + load) y `startStream()` (src con `?t=Date.now()` + load + play); handlers de `navigator.mediaSession` play/pause conectados a la misma lógica; `initWaveform()` con los rangos nuevos de pico/ciclo |
| `assets/css/app.css` | `.waveform` altura 44 px y reposo 6 px; `@keyframes qcr-wave` hasta `var(--h,40px)`; reduced-motion a 20 px; regla nueva `.tab-btn.tab-selected:hover` + variante `.dark` |
| `sw.js` | `CACHE_NAME` → `qcr-static-v7` (imprescindible para que los móviles reciban el CSS/JS nuevos) |

## 🧪 Verificación (v0.1.3)

- Nueva suite `scripts/test-fase8.sh`: **28/28** (markup con fila flex y `mt-4`, detención real con corte de stream, cache-buster de reconexión, Media Session sincronizada, rangos nuevos de la waveform, regla hover del día marcado, SW v7, PWA intacta, lint y escaneo anti-secretos).
- Verificación en navegador real (viewport móvil 390 px, claro y oscuro): márgenes de la barra medidos **16 px arriba / 16 px abajo** (centrada exacta); waveform a 44 px animando con ciclos ≈0.39 s; tras detener, el elemento de audio queda **sin src** (conexión cortada) y las barras planas; al tocar «Viernes» con el hover pegado el botón mantiene `rgb(0,0,128)` con texto blanco.
- Regresión completa: fase 7 **37/37**, fase 6 **20/20**, integración v2 **50/50**, ciclo **26/26**, HTTP ciclo **23/23**, votos/portadas **29/29**. Total **213 aserciones** verdes. `php -l` + `node --check` limpios.
- Escaneo: cero tokens de GitHub, cero dominios reales del servidor de la radio y cero token de consumo en el repositorio.

---

# v0.1.4 — Salud del historial/portadas y avisos push de programas

## 🩺 Historial y portadas (temas 2, 3 y 4 pospuestos)

| Cambio | Detalle |
|---|---|
| **Deduplicación robusta del historial** | Antes solo se comparaba contra `history[0]`: el rebote de metadatos A→B→A entre dos registradores (cron 1 min + navegador 10 s) registraba la misma canción DOS veces (caso real: *Sexercize* ×2 con *Three Imaginary Boys* en medio). Ahora `isSamePlayRecent()` escanea TODAS las entradas recientes: si la canción coincide con cualquiera cuya emisión aún no cumple `duración + margen`, es la misma emisión y no se registra. Comparación por clave normalizada (`songKey`, inmune a mayúsculas/espacios) + `itemId` de Jellyfin (manda cuando el título cambia por corrección de metadatos). La repetición GENUINA (tras su duración completa) sigue registrándose como pase nuevo |
| **Retro-relleno de portadas nulas** | Las filas del historial con `cover:null` ya no quedan huérfanas: si configuras `QCR_JELLYFIN_IMAGES_URL` (plantilla `https://TU-JELLYFIN/Items/{itemId}/Images/Primary`), el cron repara cada fila por su itemId (máx. 2 por minuto; la misma portada espera 6 h entre intentos para no martillar un item sin imagen). Sin plantilla, la vía oportunista de siempre sigue operando: cuando la canción vuelve a sonar, su portada se descarga al instante |
| **GC de portadas endurecido** | `gcCovers()` también elimina archivos con nombre inválido (una portada válida SIEMPRE es 32 hex + `.jpg`), `.jpg` de 0 bytes (se re-descargan solas) y cualquier resto con otra extensión |
| **CLI de mantenimiento** | Nuevo `api/maintenance.php`: `covers:audit` (informe sin borrar nada: válidos, inválidos, vacíos, duplicados por contenido y filas sin portada), `covers:clean` (borra inválidas/vacías/.tmp viejos y duplicadas por hash de contenido), `covers:backfill` (fuerza el retro-relleno, `--force` ignora la espera) e `history:dedupe` (colapsa en el propio history.json las emisiones duplicadas del rebote) |

## 🔔 Avisos push de programas (Web Push puro, sin Firebase)

| Cambio | Detalle |
|---|---|
| **Mensaje** | «Te invitamos a escuchar «[programa]», que empieza a las [hora]. ¡Te esperamos!» — 10 minutos antes de cada inicio, con enlace que abre la web/PWA y arranca la radio (autoplay mejor esfuerzo; si el navegador lo bloquea, la radio queda lista con el botón de play) |
| **Fuente de datos** | `programacion.json` — la MISMA parrilla que muestra la web; zona horaria America/Guatemala. Editar la parrilla cambia los avisos sin tocar código |
| **Arquitectura** | `api/push-lib.php` implementa RFC 8291 (cifrado aes128gcm) + RFC 8292 (VAPID con JWT ES256) en PHP puro con openssl — sin Composer, sin Firebase, sin dependencias. `api/push-subscribe.php` (alta/baja con preferencias), `api/push-config.php` (clave pública), `api/push-trigger.php` (disparador del cron cada minuto + CLI: `--anuncio`, `--test-send`, `--dry-run`, `--generate-keys`) |
| **El oyente elige** | Botón «🔔 Activar avisos» en el panel de Programación (opt-in voluntario, nunca popups): dos modos — *todos los programas* o *solo tarde y noche (inicio ≥ 14:00)* — guardados por suscriptor en `api/data/subscribers.json`. Cambiar de modo = volver a activar; desactivar = un toque |
| **Anti-spam por diseño** | Máximo 1 aviso por programa y día (estado idempotente en `api/data/push-state.json`); nunca avisos atrasados (ventana `[inicio−10, inicio)`; si el servidor estuvo caído, se salta); el service worker SILENCIA el aviso si el oyente ya está escuchando (consulta por MessageChannel con tope de 700 ms); las notificaciones no se apilan (mismo `tag`); TTL 300 s (nunca llega un «en 10 minutos» tarde); suscripciones muertas (404/410) se limpian solas; onda completa se reintenta solo si NO llegó nada a nadie (máx. 3) → jamás se duplica un aviso |
| **Baja en 1 toque** | Botón «Silenciar avisos» dentro de la propia notificación (donde el sistema soporte acciones) + el botón de la web como interruptor activo/inactivo |
| **Re-suscripción automática** | El service worker gestiona `pushsubscriptionchange` (rotación de suscripción del servicio push) re-suscribiéndose con la clave pública de `push-config.php` |
| **Compatibilidad** | Android: navegador y PWA. iOS ≥ 16.4: solo con la PWA instalada en pantalla de inicio. Sin soporte, el bloque de avisos ni siquiera se muestra |

## ⚙️ Técnico

| Archivo | Cambio |
|---|---|
| `api/history-lib.php` | `isSamePlayAsLast()` → `isSamePlayRecent()` (escaneo completo + `songKey` + `itemId`); `registerSong()` usa la nueva regla |
| `api/covers-lib.php` | `jellyfinItemImagesUrl()` (plantilla validada; http solo para hosts privados), `storeCoverBytes()` + `ensureCoverFromUrl()` (refactor del guardado atómico), `backfillMissingCovers()` con memoria de intentos en `api/data/backfill-state.json`, `gcCovers()` endurecido |
| `api/cron-update.php` | Llama al retro-relleno (2 por pasada) y lo reporta en el log/verbose |
| `api/push-lib.php` (NUEVO) | Web Push completo: claves VAPID (generación y carga), JWT ES256 (DER→raw), HKDF, cifrado aes128gcm, POST con cURL/fallback, almacén de suscriptores compartido; distingue fallo PERMANENTE (`false` → limpiar suscripción) de fallo TRANSITORIO (`null` → reintentar, nunca borrar) |
| `api/push-config.php` (NUEVO) | Clave pública VAPID para el navegador; 503 si no está configurado (la web oculta el botón) |
| `api/push-subscribe.php` (NUEVO) | POST (alta/actualización de modo) y DELETE (baja) con validación estricta (endpoint https — http solo loopback/privado para pruebas—, `p256dh` de 65 bytes, `auth` 8–48) y escritura atómica con `flock` |
| `api/push-trigger.php` (NUEVO) | Disparador cada minuto: ventana de 10 minutos, estado del día, filtro por preferencia, ondas de envío con limpieza, CLI completa y log en `api/data/push-trigger.log` |
| `api/maintenance.php` (NUEVO) | CLI de mantenimiento (audit/clean/backfill/dedupe), solo por CLI |
| `api/config.example.php` | Nuevas claves documentadas: `QCR_JELLYFIN_IMAGES_URL_VALUE`, `QCR_VAPID_PUBLIC_KEY_VALUE`, `QCR_VAPID_PRIVATE_PEM_VALUE`, `QCR_VAPID_SUBJECT_VALUE` |
| `sw.js` | `CACHE_NAME` → `qcr-static-v8`; handlers `push` (con silencio si ya escucha), `notificationclick` (abrir/re-enfocar + autoplay, y acción de silenciar) y `pushsubscriptionchange` |
| `assets/js/app.js` | Flujo de suscripción completo (`bindPush`, `subscribePush`, `unsubscribePush`, `refreshPushUi`), reporte del estado del reproductor al SW (`notifySwPlayState`), respuestas a consultas del SW y autoplay (`tryAutoplay`, `?autoplay=1`, mensaje `qcr-autoplay`) |
| `index.php` / `assets/css/app.css` | Bloque de avisos en el panel de Programación (botón + selector de alcance + pista) con estilos propios (claro/oscuro) |

## 🧪 Verificación (v0.1.4)

- Nueva suite `scripts/test-pkg-historial.php`: **39/39** (rebote A→B→A, repetición genuina, itemId, normalización, retro-relleno con servidor de imágenes real + memoria de intentos, GC endurecido, CLI completa).
- Nueva suite `scripts/test-push.php`: **35/35** end-to-end con servicio push simulado (claves VAPID reales, JWT ES256 verificado contra la pública, cifrado aes128gcm descifrado byte a byte de forma independiente, endpoints de suscripción, ventana de 10 min, idempotencia, limpieza de suscripciones muertas, cabeceras `Authorization: vapid t=…,k=…` + `TTL: 300` + `Content-Encoding: aes128gcm` recibidas por el servicio, aviso manual y prueba).
- Nueva suite `scripts/test-fase9.sh`: **27 grupos** (lint, estructura SW/HTML/JS/CSS/PHP, ambas suites y escaneo anti-secretos).
- Regresión completa: historial **16/16**, votos/portadas **29/29**, consumo **26/26**, HTTP consumo **23/23**, smoke fase 5 **5/5**, fase 6 **20/20**, fase 7 **37/37**, fase 8 **28/28** (SW v8+), integración v1 **17/17**, integración v2 **50/50**. Total **~325 aserciones** verdes. `php -l` y `node --check` limpios.
- Escaneo: cero tokens de GitHub, cero dominios reales del servidor de la radio, cero claves privadas en el repositorio.

---

# v0.1.5 — El bloque de avisos se reubica y las versiones llegan al instante

## 🎯 Qué se corrige (feedback tras desplegar v0.1.4 en producción)

| Cambio | Detalle |
|---|---|
| **El bloque «🔔 Activar avisos» cambia de sitio** | Estaba DEBAJO de la lista de programas y se leía como un pie suelto. Ahora vive **debajo de los días de la semana y ANTES de la lista de programas**, integrado en el flujo natural del panel (días → avisos → parrilla). Su margen pasa de arriba a abajo para respetar el espaciado del panel |
| **Por qué se veía como «texto plano sin función» en algunos dispositivos** | No era el código: era la CACHÉ. El navegador de cada visitante seguía sirviendo `app.css`/`app.js` viejos (sin los estilos ni el binding del botón) desde el service worker anterior, mientras `index.php` (nunca cacheado) ya era el nuevo. Con un navegador limpio, producción servía el botón correcto y funcional (verificado en vivo). El fix de fondo: ver la fila siguiente |
| **Actualización del service worker acelerada** | `register('./sw.js', { updateViaCache: 'none' })`: la comprobación de `sw.js` ya NUNCA pasa por la caché HTTP, y al re-enfocar la pestaña o re-abrir la app se fuerza `reg.update()`. Resultado: tras cualquier despliegue, los visitantes reciben CSS/JS nuevos en su siguiente visita (antes podían necesitar dos recargas) |
| **Caché del SW** | `qcr-static-v8` → `qcr-static-v9` para forzar el re-descargo de los estáticos con esta versión |

## 🧪 Verificación (v0.1.5)

- `php -l` limpio en los PHP tocados y `node --check` en `app.js`/`sw.js`.
- Suite fase 9 (27 grupos) actualizada a `qcr-static-v9` y en verde.
- Verificación EN VIVO contra producción (navegador limpio): el botón se muestra con su estilo (fondo navy, píldora, fuente Inter) y al pulsarlo se despliega el selector «todos / tarde y noche».

---

# v0.1.6 — Franjas de avisos a medida y documentación de producción

## 🎯 Qué se agrega/corrige (tras verificar el push en producción)

| Cambio | Detalle |
|---|---|
| **4 franjas de avisos** | El selector «🔔 Activar avisos» ahora ofrece: **Todos los programas** · **Solo mañana** (06:00 a 14:00) · **Solo tarde** (14:00 a 21:00) · **Todo el día** (06:00 a 21:00). La franja se evalúa sobre la hora de INICIO del programa y vive en `push-lib.php` (compartida por el endpoint de suscripción y el disparador) |
| **Compatibilidad con suscriptores antiguos** | El modo legado `evening` (v0.1.4/v0.1.5, «tarde y noche ≥14:00») se sigue aceptando y se guarda ya normalizado como `afternoon`: nadie pierde sus avisos al actualizar |
| **Suscripción con respuesta verificada** | `app.js` ya no da por bueno el POST de suscripción sin mirar la respuesta: si el servidor responde 500 (p. ej. `subscribers.json` sin crear), se muestra un error accionable en lugar del engañoso «Avisos activados». Al activar bien, se confirma la franja elegida |
| **Documentación de producción** | README alineado con la ruta real (raíz `~/public_html/`), sección nueva «Archivos de datos y permisos» (creación manual de `subscribers.json`, `history.json`, `votes.json`… cuando el usuario de PHP no puede crear archivos) y guía completa de avisos manuales (`--anuncio`, `--test-send`, `--dry-run`, `--verbose`) |
| **Caché del SW** | `qcr-static-v9` → `qcr-static-v10` |

## 🧪 Verificación (v0.1.6)

- Suite push end-to-end ampliada a **47 aserciones** (franjas: límites 06:00/14:00/21:00, alias `evening`→`afternoon`, modo inválido → 400, modo guardado normalizado, onda determinista a cualquier hora).
- Fase 9: **29/29 grupos** (2 checks nuevos de franjas); fase 7 y 8 actualizadas al patrón de caché v10+.
- Regresión completa en verde: historial 16+39, votos/portadas 29, consumo 26+23, smoke 5, fase 6 20, fase 7 37, fase 8 28, integración v1 17 y v2 50 (~330 aserciones). `php -l` y `node --check` limpios.

# v0.1.7 — Franjas multi-selección y radio que no se rinde

## 🎯 Qué se agrega/corrige

| Cambio | Detalle |
|---|---|
| **Multi-selección de franjas de avisos** | El selector «🔔 Activar avisos» pasa de 4 radios a 5 casillas: **Noche** (inicio 22:00 a 05:00, cruza la medianoche), **Mañana** (05:00 a 14:00), **Tarde** (14:00 a 21:00) — combinables entre sí — más los excluyentes **Todos los programas** y **Ninguno** (solo anuncios manuales de la radio). Marcar «Todos» o «Ninguno» desmarca las otras casillas; marcar una franja desmarca a los excluyentes. Nota: entre 21:00 y 21:59 no hay franja (solo reciben esos avisos los de «Todos») |
| **«Cambiar franjas» sin darse de baja** | Botón nuevo junto al toggle: abre el selector prellenado con las franjas guardadas en el servidor (nuevo `GET api/push-subscribe.php?endpoint=…`) y las actualiza con el mismo POST de alta — sin romper la suscripción push |
| **Compatibilidad de suscriptores antiguos** | Los modos legados se interpretan al leer cada registro, sin reescribir `subscribers.json`: `morning`→`manana`, `afternoon`/`evening`→`tarde`, `day`→`manana,tarde`; vacío/desconocido→`all`. El campo `mode` ahora guarda CSV canónico (`noche,tarde`) |
| **Reanudación automática del audio** | Chrome (Android) pausa la pestaña cuando otra toma el foco de audio; también hay interrupciones del sistema y cortes de red. Ahora la web distingue la pausa pedida por el oyente (botón/pantalla de bloqueo) de la pausa EXTERNA: la externa reconecta sola al borde del vivo con reintentos y backoff 1→2→4→8→16→30 s (6 intentos ≈ 61 s de cortesía, para no pelear el foco con lo que el oyente esté viendo); después, basta volver a la pestaña, reabrir la PWA o tocar la pantalla para reanudar al instante. La pausa del botón y de la pantalla de bloqueo (`stopByUser`) JAMÁS dispara reintentos |
| **Vigilante de stream congelado** | Cuando la red se corta (WiFi↔datos, ahorro de energía) el `<audio>` puede quedarse «sonando» sin llegar datos, sin evento fiable. Un vigilante cada 3 s detecta `currentTime` congelado ~6 s y recarga el vivo |
| **Detalles** | El `load()` interno de una reconexión ya no se confunde con pausa externa (bandera `reconnecting`); el aviso de confirmación lista las franjas elegidas («noche y tarde»); CSS de casillas con `accent-color` del tema |
| **Caché del SW** | `qcr-static-v10` → `qcr-static-v11` |

## 🧪 Verificación (v0.1.7)

- Suite push ampliada a **69 aserciones**: ventanas nuevas (noche cruza medianoche; hueco 21:00–21:59 solo con «Todos»), normalización CSV/acentos/duplicados, exclusividad `all`/`none` (tolerante y estricta), legados morning/afternoon/day/evening, `none` jamás recibe recordatorios, POST multi-franja y `GET ?endpoint=` (200 y 404).
- Regresión completa en verde (~350 aserciones): fase 6 20/20, fase 7 37, fase 8 28/28, fase 9 29/29 grupos (incluye test-pkg-historial 39 y test-push 69), smoke 5, historial-lib 16, votos/portadas 29, consumo, integración v1 17 y v2 50/50. `php -l` y `node --check` limpios.

---

# v0.1.7.1 — Retención de respaldos, permisos por grupo y error accionable

*Versión de parche (documentación + ajuste menor). La v0.1.8 queda reservada para el plan acordado: suscripción por programas + TTL dinámico.*

## 🎯 Qué se corrige

| Cambio | Detalle |
|---|---|
| **Retención de respaldos: 12 → 5** | `VOTES_ARCHIVE_KEEP` baja de 12 a 5: solo se conservan los **5 consumos más recientes** (`votes-archivo-YYYYMMDD-HHMMSS.json`); en cada consumo los más viejos se borran solos (sin límite de tiempo, purga por cantidad). Motivo: petición del administrador tras ver los respaldos acumularse |
| **Error del consumo accionable** | El `storage_error` de `votes.php` decía «Revisa permisos de api/data/ (755)» — ambiguo: en producción el 755 era justo lo que FALLABA (sin escritura de grupo para PHP) y el problema real puede ser el directorio O los archivos. Nuevo mensaje: carpeta con permiso de escritura de GRUPO (`chmod 775`) y `.json` con `664/666`, con aviso explícito de reaplicarlos tras restaurar copias (es lo que suele perderse al copiar) |
| **README: caso real de permisos por GRUPO** | Nueva subsección en «Archivos de datos y permisos»: servidor compartido con PHP-FPM (usuario de PHP ≠ dueño FTP) → mecanismo por grupo (PHP miembro del grupo del dueño; carpeta 775; archivos 664) como alternativa segura a 777; ACL sin root (`setfacl`) como opción; **«kit de restauración»** (2 líneas chmod) tras cualquier copia/restauración — documentado tras el incidente real: una restauración recreó `votes.json` con 644 y el consumo (y la votación) volvieron a fallar en silencio |
| **README: respaldos documentados** | Nueva subsección «Respaldos del consumo»: cuándo se generan, retención de 5, por qué quedan con dueño del usuario PHP (normal; se pueden borrar por FTP porque el borrado depende de la carpeta), y el log `votes-log.txt` |

## 🔧 Archivos tocados

| Archivo | Cambio |
|---|---|
| `api/vote-lib.php` | `VOTES_ARCHIVE_KEEP` 12 → **5** (comentario actualizado) |
| `api/votes.php` | Mensaje `storage_error` reescrito (accionable, sin el «(755)» engañoso) |
| `README.md` | Subsecciones nuevas: permisos por grupo + kit de restauración + respaldos del consumo; URL de descarga a v0.1.7.1 |
| `CAMBIOS.md` | Esta entrada |

## 🧪 Verificación (v0.1.7.1)

- `php -l` limpio en `vote-lib.php` y `votes.php`
- Suite de consumo (`test-consume.php`): usa `VOTES_ARCHIVE_KEEP` dinámicamente → valida la retención con el valor nuevo
- Auditoría de privacidad: sin nombres de usuario ni rutas reales del servidor en el árbol ni en el historial de git (solo marcadores genéricos `USUARIO`/`TU_GRUPO`)

---

# v0.1.7.2 — Eventos de analítica en Umami (play/stop, votos, programación, avisos)

*Versión de parche (solo medición, sin cambios de comportamiento). La v0.1.8 sigue reservada para el plan acordado: suscripción por programas + TTL dinámico + Pack SEO con instrucciones externas (Google Business Profile, Tarjetas X/Twitter, etc.).*

## 🎯 Qué se agrega

| Cambio | Detalle |
|---|---|
| **Eventos personalizados en Umami** | La web ya contaba visitas; ahora también registra interacciones del oyente en el panel de Umami → «Eventos»: `radio-play`, `radio-stop`, `voto` (con `valor` like/dislike/remove, `origen` reproductor/historial y `cancion` «Artista - Título»), `programacion-dia` (con `dia`), `avisos-guardado` (con `franjas` CSV) y `avisos-desactivado` |
| **Helper defensivo `trackEvent()`** | Toda la medición pasa por un helper en `app.js`: si el tracker no cargó (bloqueador de anuncios, sin red, página aún cargando), el evento se descarta en silencio — medir JAMÁS entorpece a la radio. Umami no usa cookies ni identifica personas |
| **Solo clics humanos** | El play se cuenta SOLO al pulsar el botón del reproductor: las reanudaciones automáticas (pausa externa v0.1.7) y el autoplay desde notificación no cuentan. En programación, re-tocar la pestaña del día activo no cuenta como navegación |
| **Caché del SW** | `qcr-static-v11` → `qcr-static-v12` (app.js está precacheado: sin bump los oyentes seguirían con la versión sin eventos) |

## 🔧 Archivos tocados

| Archivo | Cambio |
|---|---|
| `assets/js/app.js` | Helper `trackEvent()` + 6 puntos de registro (togglePlay, pestañas de días, delegación de votos, toggle y botón Aceptar de avisos); encabezado del archivo actualizado |
| `sw.js` | `CACHE_NAME` v11 → v12 |
| `README.md` | Nueva sección «📊 Estadisticas con Umami (eventos personalizados)»: tabla de eventos, dónde verlos y limitaciones (bloqueadores); URL de descarga a v0.1.7.2 |
| `CAMBIOS.md` | Esta entrada |

## 🧪 Verificación (v0.1.7.2)

- `node --check` limpio en `app.js` y `sw.js`; carga del módulo con DOM mínimo sin errores.
- Revisión estática: `trackEvent` definida 1 vez y llamada en 6 puntos; nombres de eventos y claves de propiedades sin acentos ni caracteres especiales (compatibles con los límites de Umami v2: nombre ≤ 50, valores ≤ 500).
- El tracker ya vive en `index.php` (v0.1.6) y coincide con producción — sin cambios en el HTML: los eventos aparecen en el panel al publicar esta versión.

---

# v0.1.8 — Pestañas internas + mini-reproductor + historial de 15 (Fase 1)

*Primera fase del plan acordado con el administrador: primero pestañas y mini-reproductor (esta versión), después SQLite con fichas de artista (Fase 2). Las funciones antes reservadas para v0.1.8 (suscripción por programas + TTL dinámico + Pack SEO) quedan reprogramadas para después de la Fase 2.*

## 🎯 Qué se agrega

| Cambio | Detalle |
|---|---|
| **Tres pestañas internas** | La app se organiza en **Reproductor · Canciones · Programación** con una barra de pestañas bajo el header (`role=tablist`, `aria-selected`, `aria-controls`). Son vistas de la MISMA página: cambiar de pestaña solo alterna clases — el `<audio>` vive FUERA de los paneles, así que **la radio jamás se interrumpe** al navegar (requisito #1 del plan). El hash de la URL refleja la vista (`#canciones`, `#programacion`) para enlaces directos; hash desconocido cae a Reproductor |
| **Mini-reproductor (opción A: barra inferior)** | Barra fija abajo con portada, título (línea 1), artista (línea 2) y play/pausa. Visible en Canciones y Programación; en Reproductor se oculta (el reproductor grande ya está a la vista). Usa el MISMO `togglePlay` que el grande: mismo conteo Umami (`radio-play`/`radio-stop`), misma detención real del stream y botón siempre sincronizado (icono, clase `playing` y `aria-label`). Portada reutiliza la imagen ya descargada por el reproductor (cero peticiones extra). En escritorio se compacta en una tarjeta abajo a la derecha; respeta el `safe-area-inset-bottom` de iOS |
| **Historial: 10 → 15 canciones** | `MAX_HISTORY` sube a 15 (`api/history-lib.php`): la pestaña Canciones muestra las últimas 15 con portadas y votos. El GC de portadas (`gcCovers`) ya trabajaba sobre el historial completo — sin cambios de lógica; comentarios «top 10» actualizados |
| **Estado vacío de Canciones** | Si aún no hay canciones registradas, la pestaña muestra un mensaje amable en vez de quedarse en blanco (`#history-empty`) |
| **Umami: `pestana-cambiada`** | Séptimo evento: se registra SOLO al CAMBIAR de vista (re-tocar la activa y la restauración del hash al cargar no cuentan — mismos criterios que `programacion-dia`) |
| **Detalles de convivencia** | El banner de instalación se ELEVA cuando el mini está visible (ambos son fijos abajo — no se pisan); en pantallas ≤419px las pestañas ocultan sus iconos para que «Reproductor» y «Programación» quepan completos; colchón inferior (`has-mini`) para que la barra no tape el footer |
| **Hamburguesa: descartada** | Decisión documentada: con 3 destinos fijos la barra directa es mejor (todo a un toque, navegación siempre visible); el menú hamburguesa esconde la navegación y añade un toque — aporta con 5+ secciones, no con 3 |
| **Caché del SW** | `qcr-static-v12` → `qcr-static-v13` (index.php, app.css y app.js están precacheados) |

## 🔧 Archivos tocados

| Archivo | Cambio |
|---|---|
| `index.php` | Barra de pestañas (`#app-tabs`, `role=tablist`) + paneles (`#panel-reproductor/-canciones/-programacion`, el estudio pasa al panel del Reproductor) + mini-reproductor (`#mini-player`) + estado vacío del historial; encabezado actualizado |
| `assets/js/app.js` | `TABS`/`setTab`/`updateMiniVisibility` (clases + aria + hash con `replaceState`, evento solo si cambia), `renderMiniMeta` + portada del mini, sincronización del botón mini en `updatePlayButton`, `renderHistory` con estado vacío, restauración del hash en `init`, botón mini en `bindEvents`; encabezado actualizado |
| `assets/css/app.css` | Bloque propio nuevo: `.app-tabs-row/.app-tab*` y `.mini-*` (tema claro/oscuro, móvil/escritorio, safe-area, `has-mini`, elevación del banner). **Hallazgo v4:** el CSS propio sin capa SIEMPRE gana a las utilidades de Tailwind — sin `.mini-player.hidden{display:none}` la barra no se oculta |
| `cssbuild/input.css` | Espejo del bloque nuevo (para que sobreviva a una regeneración de Tailwind) |
| `api/history-lib.php` | `MAX_HISTORY` 10 → 15 (comentario v0.1.8) |
| `api/covers-lib.php`, `api/cron-update.php` | Comentarios «top 10» actualizados (sin cambios de lógica) |
| `sw.js` | `CACHE_NAME` v12 → v13 |
| `README.md` | Fila de características, API (15), eventos Umami, personalización (CSS/JS) y URL de descarga a v0.1.8 |
| `CAMBIOS.md` | Esta entrada |

## 🧪 Verificación (v0.1.8)

- `node --check` limpio en `app.js` y `sw.js`; `php -l` limpio en los 4 PHP tocados.
- **Nueva suite `test-tabs-mini.js`: 69/69** — carga del módulo real con DOM auto-vivificado: estado inicial (mini oculto), cambio de vista (paneles, aria, mini, colchón, `#canciones` con `replaceState`), re-toque de la vista activa sin efectos, regreso al Reproductor (mini se oculta, hash limpio), restauración del hash sin evento y hash desconocido → Reproductor, play del mini (mismo `togglePlay`: `radio-play`/`radio-stop`, iconos sincronizados), y estática (MAX_HISTORY 15, SW v13, CSS app.css + espejo input.css, IDs, `<audio>` fuera de los paneles).
- Suite Umami ampliada: **29/29** (7 puntos de registro; `pestana-cambiada` solo si cambia).
- Suite del historial: **16/16** — el test del límite ahora lee `MAX_HISTORY` dinámicamente (deja de estar acoplado al 10).
- **Visual (navegador real)**: móvil 390px y escritorio 1280px en claro y oscuro — etiquetas completas, mini abajo con portada/título/artista, banner elevado sin pisar, Reproductor sin mini; hash `#canciones`/`#programacion` verificado en la barra de URL; el `<audio>` conserva su `src` tras cambiar de vista 4 veces (nada lo toca).


# v0.1.9 — Fichas de artista con base de datos SQLite (Fase 2)

*Segunda fase del plan acordado: primero pestañas y mini-reproductor (v0.1.8, ya en producción y verificada por el administrador: «funciona perfectamente»), después SQLite + fichas (esta versión). Incluye tres ajustes pedidos al aprobar la Fase 1: quitar la imagen del estudio y su texto, renombrar la pestaña «Canciones» a «Música», y dejar preparado el camino para el panel de estadísticas de Umami (la siguiente implementación).*

## 🎯 Qué se agrega

| Cambio | Detalle |
|---|---|
| **Base de datos SQLite de fichas** | `api/data/stats.db` (carpeta protegida por `.htaccess`): tablas `artistas` (clave, nombre, slug, géneros acumulados, primera/última reproducción, total de reproducciones, tiempo total en segundos, estado de la og:image) y `pases` (una fila por emisión real). WAL + `busy_timeout` para convivir con el cron y el respaldo del navegador. **Histórico desde cero**: las fichas nacen con la primera reproducción registrada tras la actualización, sin importar nada anterior |
| **Hook en el registro del historial** | `registerSong()` alimenta las fichas SOLO cuando registra un pase real y nuevo (los rebotes/duplicados ya salían por `already_recorded`): cada fila de `pases` es una emisión de verdad. Carga diferida de `stats-lib.php` y fallos 100% silenciosos: si la BD no está disponible, el historial ya quedó escrito y la radio sigue normal (el cron reporta `Fichas: ERROR` en `--verbose` y el test de rotura lo verifica) |
| **Ficha pública de artista** | `artista.php?a=slug`: cabecera con imagen + nombre + géneros + compartir (WhatsApp, Facebook, X, Telegram, copiar enlace y compartir nativo del móvil), 4 tarjetas de estadísticas (reproducciones, tiempo total legible, primera y última vez en antena) y las **últimas 150 canciones en orden cronológico** (la más antigua arriba) con fecha/hora, álbum, género, duración y votos 👍/👎. 404 amable para artistas sin ficha |
| **og:image = primer álbum reproducido** | Al nacer la ficha se baja la portada que Jellyfin expone en ese momento (es justamente la del primer pase) a 600px y queda en `api/artist-img/{clave}.jpg` (pública, una por artista, sin GC). Validación doble: magic bytes + `getimagesizefromstring`. Si falló, reintenta cada 6 h cuando el artista vuelve a sonar o por itemId con la plantilla `QCR_JELLYFIN_IMAGES_URL`. La imagen del artista desde Jellyfin queda para una versión futura; la del álbum más reproducido se descartó por coste (decisión del administrador) |
| **Enlaces desde la pestaña Música** | `api/history.php` añade `artistUrl` a cada fila cuyo artista ya tiene ficha (UNA consulta para las 15 filas) y `app.js` convierte el bloque título/artista en enlace con flecha →. El registro del navegador envía también el `album` (el cron ya lo enviaba) |
| **SEO completo por ficha** | `title`/`description` por artista, `canonical` derivado de la petición (funciona en raíz o subcarpeta, sin dominios hardcodeados), `og:*`/`twitter:*`, **JSON-LD MusicGroup**, `ETag` + `Last-Modified` con respuesta **304** real, `sitemap.php` dinámico (portada + TODAS las fichas con `lastmod` real, 304 por ETag) y `robots.txt` (bloquea los endpoints privados, deja las imágenes públicas) |
| **Umami por artista** | La ficha carga el mismo tracker: el pageview de la URL ya separa cada artista, y `assets/js/ficha.js` añade el evento **`ficha-visitada`** con el slug. Los votos desde la ficha disparan el evento `voto` con `origen: 'ficha'` |
| **Votos en la ficha** | Mismo contrato que la radio (`api/vote.php`, cookie anónima, voto cambiable/anulable, optimista con reversión): **solo se ve el voto propio, sin conteos públicos** y NO se guardan en la base de datos de fichas (decisión del administrador: quizá en el futuro) |
| **Ajustes pedidos tras la Fase 1** | (1) El reproductor ya NO muestra la imagen del estudio ni el texto «🎙️ Transmitiendo desde nuestro estudio / Las 24 horas…» (reglas `.studio-*` fuera de app.css y del espejo input.css). (2) La pestaña se llama **«Música»** (los ids internos y el hash `#canciones` se conservan para no romper enlaces ni continuidad de estadísticas) |
| **Caché del SW** | `qcr-static-v13` → `qcr-static-v14` (index.php, app.css y app.js están precacheados) |

## 🔧 Archivos tocados

| Archivo | Cambio |
|---|---|
| `api/stats-lib.php` (NUEVO) | El corazón de la Fase 2: PDO SQLite con esquema creado al vuelo, `qcrStatsRegisterPlay()` (acumular o nacer ficha + pase), slugs únicos con transliteración, og:image persistente con reintento por itemId, `qcrStatsLinksDeArtistas()` (1 query para el historial), `qcrStatsFichaPorSlug()` (artista + 150 pases cronológicos) y `qcrStatsFilasSitemap()` |
| `api/history-lib.php` | Hook diferido a stats-lib tras la escritura del historial + campo `album` en la entrada |
| `api/covers-lib.php` | `historyToPublicWithCovers()` añade `artistUrl` por fila cuando la ficha existe |
| `api/cron-update.php` | Envía `album` y `artworkUrl` al registro; log de fichas en `--verbose` (`Ficha de artista NUEVA: slug` / pase acumulado / error) y en la respuesta HTTP de health-check |
| `artista.php` (NUEVO) | La ficha completa (caché HTTP, SEO, votos, compartir, Umami, 404 amable) |
| `sitemap.php` (NUEVO) | Sitemap XML dinámico sin configuración (base derivada de la petición) |
| `robots.txt` (NUEVO) | Rastreo abierto para el sitio público, bloqueo de endpoints de datos/administración |
| `assets/js/ficha.js` (NUEVO) | Tema claro/oscuro compartido (`qcr-theme`), votos propios optimistas, copiar/compartir, `ficha-visitada` |
| `assets/js/app.js` | Enlace a ficha en `renderHistory` (`ficha-link` + flecha) y `album` en el respaldo del navegador |
| `assets/css/app.css` | Bloque v0.1.9 (`.ficha-link`, `.share-btn`, `.ficha-stat*`, `.ficha-portada-vacia`) + mini-utilidades que la ficha usa y el CSS compilado no tenía (`grid-cols-2/4`, `w-32`, `md:text-4xl`…); reglas `.studio-*` eliminadas |
| `cssbuild/input.css` | Espejo completo del bloque v0.1.9; bloque del estudio eliminado |
| `index.php` | Pestaña «Música», sección del estudio eliminada, encabezado actualizado |
| `sw.js` | `CACHE_NAME` v13 → v14 |
| `api/artist-img/.htaccess` (NUEVO) | Carpeta pública de og:images (bloquea `.tmp`, sin listados, caché 1 día) |
| `.gitignore` | `api/artist-img/*` excepto su `.htaccess` |
| `README.md` | Fichas de artista (sección nueva), requisitos PDO SQLite, archivos de datos (`stats.db`, `artist-img`), API, eventos Umami (`ficha-visitada`, `voto origen ficha`), estructura, solución de problemas (BD/og:image/Search Console) y URL de descarga a v0.1.9 |
| `CAMBIOS.md` | Esta entrada |
| `scripts/make-release-zip.sh` | Incluye los 6 archivos nuevos + `api/artist-img/.htaccess`; el escaneo anti-runtime bloquea también `stats.db` |

## 🧪 Verificación (v0.1.9)

- `php -l` limpio en los 8 PHP tocados; `node --check` limpio en `app.js`, `ficha.js` y `sw.js`.
- **Nueva suite de integración `test-fase10.sh`: 75/75** con servidor PHP real y mock de Jellyfin: pestaña «Música» y estudio eliminado; ficha nace con el primer pase (`Ficha de artista NUEVA: los-chiles-verdes`); idempotencia (re-run no duplica ni en SQLite); acumulación (2 pases → `reproducciones:2`, `segundos:475`); og:image descargada al nacer y JPEG válido; `artistUrl` en el historial; ficha 200/304/404 + slug inválido → 404; H1, og/canonical/JSON-LD, orden cronológico, tiempo legible, compartir y nota de votos personales; votos con cookie (sin conteos en la respuesta y sin tocar la BD de fichas); slugs con acentos y colisión resuelta con sufijo estable; sitemap XML + 304; robots.txt; ficha por la vía navegador; **rotura de BD → el historial sigue registrando**; anti-secretos.
- Suites previas en verde: `test-tabs-mini.js` **69/69**, `test-umami-events.js` **29/29** (actualizadas a v14), `test-history-lib.php` **16/16** (ahora corre en /tmp: no toca `api/history.json` real ni la BD de fichas).
- **Interacción real en navegador**: clic en 👍 de la ficha → botón activo + voto persistido del lado servidor; toggle de tema → oscuro + icono sol + `localStorage` guardado.
- **Visual (navegador real)**: ficha en escritorio 1280px y móvil 390px, claro y oscuro — imagen contenida, tarjetas de estadísticas en 2×2 (móvil) y 4 columnas (escritorio), filas cronológicas con píldoras y votos, compartir centrado en móvil; index sin la imagen del estudio y con la pestaña «Música»; todas las filas de Música con flecha a su ficha; mini-reproductor y banner de instalación conviviendo.

---

# v0.1.9.1 — Corrección de producción: fichas clicable, BD que nace sola y sitemap válido

## 🐞 Problemas reportados en producción (4)

> 1. «No se puede hacer clic en ningún lado, para ver la ficha del artista»
> 2. «No se creó la base de datos… por cuestiones de permisos y usuarios, ya lo habíamos tenido»
> 3. Sitemap con error XML: `error on line 3 at column 1: Start tag expected, '<' not found`
> 4. «En el zip no está el archivo artista.php» (el ZIP v0.1.9 sí lo contenía — verificado por extracción; probablemente copia vieja o extracción parcial, aun así el build ahora lo verifica en duro)

**Causa raíz común:** la BD de fichas nunca nació en el hosting. Los enlaces a fichas (`artistUrl`) solo se generan cuando el artista ya tiene ficha → sin BD, **cero clics**; y la rama «sin BD» del sitemap emitía un XML **sin elemento raíz** (declaración + comentario) → exactamente el error libxml de la línea 3. El intento de crear `stats.db` lo podía hacer el propio servidor web (www-data), que en este hosting no puede crear archivos en carpetas 755 — el mismo problema de siempre, ahora sobre SQLite (y agravado por el modo WAL, que exige ficheros `-wal`/`-shm` accesibles para todos los lectores).

## ✅ Solución estructural: ESCRITOR ÚNICO (la web solo lee)

| Archivo | Cambio |
|---|---|
| `api/stats-lib.php` | **Escritor único**: `qcrStatsEscrituraPermitida()` — solo el cron (CLI) escribe fichas; la web devuelve `escritura_solo_cron` en silencio. `qcrStatsDb()` ahora distingue lector/escritor: el lector **jamás crea** la BD (si no existe, devuelve null — la creará el cron), el escritor crea carpeta (0775) + archivo (0664, kit del hosting) y fija **journal clásico DELETE** (compatibilidad total en hosting compartido; normaliza una BD que hubiera quedado en WAL). Nueva `qcrStatsReconciliarHistorial()` (registra los pases del historial visible que falten, idempotente por clave+ts, fichas nuevas incluidas) y `qcrStatsDiagnostico()` (informe de solo lectura) |
| `api/cron-update.php` | Cada pasada corre la **reconciliación** (historial → fichas): si el cron estuvo caído y un navegador registró el pase, se recupera solo. Log `fichas_reconciliadas` y línea en `--verbose` |
| `sitemap.php` | **XML SIEMPRE válido**: las ramas 503 (sin BD / sin host) emiten `urlset` raíz completo + `Retry-After: 300` — adiós al «Start tag expected» |
| `api/maintenance.php` | 3 comandos nuevos: `stats:check` (diagnóstico de solo lectura: pdo_sqlite, rutas, permisos, conteos, último pase), `stats:reconciliar` (fuerza la reconciliación) y `stats:reiniciar [--force]` (empezar de cero: borra BD + og:images) |
| `scripts/make-release-zip.sh` | Carpetas runtime (`api/data`, `api/covers`, `api/artist-img`) salen **775** en el ZIP (kit del hosting intacto tras una extracción limpia) + verificación dura: si falta CUALQUIER archivo clave (artista.php incluido) el build FALLA + SHA-256 en la salida |
| `README.md` | Fichas: escritor único + reconciliación + stats:check; troubleshooting reescrito («Las fichas no se crean», «Las fichas no aparecen en Google» con el caso del sitemap); tabla de archivos de datos actualizada |
| `CAMBIOS.md` | Esta entrada |

## 🔬 Detalles de la reconciliación (por qué no pierde ni duplica pases)

- El historial JSON es la fuente de la verdad: cada entrada lleva su `ts`. La reconciliación busca `(clave_de_artista, ts)` en `pases`: si existe, se salta; si no, registra el pase (y la ficha nace si es su primera reproducción).
- El pase del navegador queda registrado en el historial aunque el cron esté caído → cuando el cron vuelve, la reconciliación lo incorpora con su ts ORIGINAL (la ficha conserva la hora real de la emisión).
- Corre en cada pasada del cron (barata: 15 filas) y a mano con `stats:reconciliar`.

## 🧪 Verificación (v0.1.9.1)

- **`test-fase10.sh` ampliada: 88/88** — nuevas pruebas: la web NO crea ficha ni toca la BD (escritor único), la reconciliación registra el pase del navegador y crea su ficha, la reconciliación repetida no duplica, `stats:check` corre y reporta, sitemap sin BD es XML parseable (el caso exacto del error reportado), y la reconciliación con BD rota falla en silencio sin romper el historial. Todo lo previo (nacimiento, idempotencia, acumulación, og:image, ficha 200/304/404, votos, slugs, sitemap 304, robots) sigue en verde.
- Suites previas en verde: `test-tabs-mini.js` **69/69**, `test-umami-events.js` **29/29**, `test-history-lib.php` **16/16**.
- `php -l` limpio en los 7 PHP tocados; `node --check` limpio en los 3 JS.

---

# v0.1.9.1 (añadido) — Kit de BD pre-creada para subida manual

## 🐞 Problema persistente en producción

> «La base de datos no se creó. Recuerdo que en otras ocasiones subimos los archivos manualmente. ¿Se puede hacer lo mismo ahora?»

El escritor único dejó el nacimiento de `stats.db` en manos del **cron**: si aún no está programado en cPanel (o no ha corrido su primer pase), la BD no nace, y sin BD no hay fichas → los nombres de la pestaña Música siguen sin enlace y el sitemap sigue en su rama 503.

## ✅ Solución: subir la BD ya creada (la vía que el administrador recordaba)

| Pieza | Detalle |
|---|---|
| `stats.db` pre-creada (NUEVO kit) | Vacía, con el esquema EXACTO del proyecto (tablas `artistas` y `pases`, índice `ix_pases_artista_ts`, journal DELETE, 0 filas). Generada por CLI **con el propio `api/stats-lib.php`** (`scripts/init-stats-db.php`), así que es idéntica a la que crearía el cron |
| Instalación | Subir a `public_html/api/data/stats.db` vía cPanel → permisos **664** (carpeta `api/data` en **775**): el kit de permisos del hosting de siempre, ahora aplicado a mano una sola vez |
| Por qué resuelve de raíz | Con el archivo YA existente y con dueño correcto, NADIE tiene que crear nada en runtime: la web (www-data) solo lo lee (bit «otros: lectura» del 664) y el cron solo lo escribe (es el dueño). La creación dinámica — la única parte que dependía de permisos — desaparece del circuito |
| Compatibilidad con el escritor único | Total: el cron no «adopta» ni repara nada, simplemente escribe en un archivo suyo; la reconciliación de cada pasada recupera los pases del historial visible (15 filas) y de ahí en adelante la BD acumula todo |
| Nunca viaja en el ZIP | `make-release-zip.sh` sigue EXCLUYENDO `stats.db` (la verificación dura falla si aparece): una re-extracción del ZIP jamás pisará una BD con datos reales. El kit se entrega aparte (`stats.db` + `LEEME-stats-db.txt`) |
| Documentación | README: nuevo bullet en «Datos y privacidad» y en el troubleshooting «Las fichas no se crean» (cuándo usar el kit y el aviso de NO sobrescribir una BD con datos). Recordatorio del cron (imprescindible en v0.1.9.1 para que la BD acumule pases) |

## 🧪 Verificación

- Generación validada: tablas presentes, 0 filas en `artistas` y `pases`, índice creado, `journal_mode = delete`, archivo de 28 672 bytes en permisos 664.
- **Simulación de la web lectora**: con el archivo en permisos 444 (sin escritura para nadie), `qcrStatsDb(false)` lo abre y lee tablas/conteos sin error — exactamente el escenario de producción (www-data solo lee). Luego se restauran los 664.
- Tras subir el kit: `php api/maintenance.php stats:check` debe listar la ruta con conteos en 0; el siguiente pase del cron ya acumula pases y nacen fichas (con enlace clicable en Música y entrada al sitemap).

---

# v0.1.10 — Ficha de artista DENTRO de la app + ajustes de la ficha

## 🎯 Pedido del administrador

> «Cuando se entra a una ficha, se deja de escuchar la radio y desaparece el mini reproductor» · «El enlace "Volver a la radio" debería tener el mismo estilo que los botones de las pestañas» · «En la versión de escritorio no aparecen los botones para compartir» · «Los botones para compartir deberían estar abajo de las estadísticas y arriba de "sus últimas canciones"» · «¿Podría usarse el mismo criterio que se usó para las pestañas, que no se pierda el reproductor y no se corte cada vez que veo una ficha?»

**Causa raíz:** la ficha era una PÁGINA APARTE (navegar a `artista.php` destruía el `<audio>` — exactamente lo que las pestañas internas de v0.1.8 resolvieron para el resto del sitio).

## ✅ La ficha ahora es una vista interna del SPA (mismo criterio que las pestañas)

| Archivo | Cambio |
|---|---|
| `api/artista-data.php` (NUEVO) | **JSON de la ficha** (`?a=slug`): nombre, slug, géneros, reproducciones, segundos, primera/última, imagen (`api/artist-img`), URL canónica absoluta (derivada de la petición, sin dominios en el código) y los pases cronológicos. Lectura pura (escritor único intacto), 404 JSON para slugs desconocidos, `Cache-Control: no-store` |
| `index.php` | **Panel interno `#panel-ficha`** (hermano de los 3 paneles de pestañas) con el botón **«Volver a la radio»** en el mismo estilo de la fila de pestañas (`.app-tab.app-tab-ficha`) y el contenedor `#ficha-root` que llena app.js |
| `assets/js/app.js` | Al tocar un artista de Música, el clic en `a.ficha-link` se **intercepta** (solo clic normal: Ctrl/⌘/shift y botón central siguen abriendo `artista.php`); la ficha se pinta en `#panel-ficha` con las MISMAS clases del diseño. Datos desde `api/artista-data.php` con caché de sesión (5 min) y estado de carga/error. **Hash `#artista=slug`** con pushState: los botones atrás/adelante del navegador sincronizan la vista (`popstate`) y `index.php#artista=slug` abre la ficha directamente. «Volver a la radio» regresa a la pestaña de origen. `setTab` cierra la ficha si algo pide una pestaña (una pestaña SIEMPRE gana). El **mini-reproductor permanece visible** durante la ficha (el reproductor grande está oculto). Los votos de la ficha usan el MISMO sistema de la radio (botones, optimismo, anulación) con repintado unificado (`repaintVotos`) y origen Umami `ficha` en la vista interna; `ficha-visitada` se emite desde un único punto (`abrirFichaRenderizada`). Compartir: mismos botones con la URL CANÓNICA de `artista.php` (compartir sigue entregando la página SEO) + copiar + compartir nativo |
| `artista.php` | **«Volver a la radio»** ahora es una píldora con el estilo de las pestañas (`.app-tab.app-tab-ficha`). Los botones de compartir salen de la cabecera y pasan a **sección propia: debajo de las estadísticas y encima del cronológico** (móvil centrado, escritorio a la izquierda). La página directa conserva todo su SEO (og/twitter/JSON-LD/canonical/ETag-304/sitemap) |
| `assets/css/app.css` + `cssbuild/input.css` | `.app-tab-ficha`: píldora compacta del mismo look que `.app-tab` (fondo/borde de la fila de pestañas, hover heredado). En pantallas angostas (<420px) el icono se oculta igual que los iconos de las pestañas (regla de la Fase 1: «Reproductor» y «Programación» sin truncar) |
| `sw.js` | `qcr-static-v14` → **`qcr-static-v15`** (app.js/app.css precacheados cambiaron) |
| `make-release-zip.sh` | `api/artista-data.php` en el paquete + verificación dura (el build FALLA si falta) |
| README | Fichas: vista interna, deep-link `#artista=slug`, endpoint JSON, compartir reubicado; tabla de archivos y eventos Umami actualizadas |

## 🧪 Verificación (v0.1.10)

- **`test-fase10.sh` ampliada: 108/108** — nuevas: panel + botón estilo pestaña en index, app.js consume `artista-data.php` e intercepta `.ficha-link`, deep-link `#artista=`, popstate, `ficha-visitada` y voto origen `ficha` desde el SPA, API JSON 200 con datos/canonical sin dominios hardcodeados/Content-Type/404 JSON, compartir ENTRE estadísticas y cronológico (por posición de bytes), cabecera sin compartir, «Volver» estilo pestaña en la directa, SW v15.
- Suites en verde: `test-tabs-mini.js` **69/69** (actualizada a v15), `test-umami-events.js` **30/30** (8 call sites: suma `ficha-visitada` del SPA), `test-history-lib.php` **16/16**. `php -l` y `node --check` limpios.
- **Navegador real (Playwright/headless)**: clic en artista de Música → ficha interna con hash `#artista=celine-dion`, panel visible, barra de pestañas oculta, **mini-reproductor visible**, `<audio>` intacto; compartir entre estadísticas y cronológico (offsetTop verificado); «Volver a la radio» regresa a Música y limpia el hash; voto en la ficha pinta optimista y persiste; `history.back()` cierra la ficha. Capturas escritorio/móvil claro/oscuro correctas. La página directa en producción (CSS idéntico al repo, HTML con el bloque) se verificó a ancho escritorio: los botones de compartir SÍ se renderizan — el «no aparecen» era caché del navegador o una extensión bloqueando Font Awesome; el reacomodo + SW v15 fuerzan refresco.
