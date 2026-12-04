# Que Chilero Radio — Web en Línea
<div align="center">
    <p>
        <img alt="Logo" src="assets/img/icon-512.png" height="180"/><br />
        <a href="https://github.com/pepebarrascout/radio-en-linea-web/releases"><img alt="GitHub Downloads" src="https://img.shields.io/github/downloads/pepebarrascout/radio-en-linea-web/total?color=000080&label=descargas"/></a>
        <a href="https://github.com/pepebarrascout/radio-en-linea-web/issues"><img alt="GitHub Issues" src="https://img.shields.io/github/issues/pepebarrascout/radio-en-linea-web?color=000080"/></a>
        <a href="https://www.php.net/"><img alt="PHP" src="https://img.shields.io/badge/PHP-%3E%3D%207.4-777BB4?logo=php&logoColor=white"/></a>
        <a href="https://developer.mozilla.org/es/docs/Web/Progressive_web_apps"><img alt="PWA" src="https://img.shields.io/badge/PWA-Instalable-5A0FC8?logo=pwa&logoColor=white"/></a>
        <a href="https://www.jellyfin.org/"><img alt="Jellyfin" src="https://img.shields.io/badge/Jellyfin-12.1.x-blue.svg"/></a>
    </p>
</div>

> **Sitio web oficial de Que Chilero Radio**: radio en vivo 24/7 con historial automático de canciones, portadas de discos, votos de los oyentes (👍/👎) y app instalable (PWA). 100% **PHP + JavaScript vanilla**: sin frameworks, sin Node y sin base de datos. Se instala en cualquier hosting con PHP descomprimiendo un ZIP.

**Diseñada para trabajar junto al plugin [Jellyfin Radio Online](https://github.com/pepebarrascout/jellyfin-plugin-radio-online)** (Jellyfin → Liquidsoap → Icecast).

---

## ✨ Caracteristicas

| Caracteristica | Descripcion |
|---|---|
| 📡 **En vivo 24/7** | Reproductor del stream de Icecast con indicador EN VIVO. El botón **detiene de verdad** la transmisión (cierra la conexión y vacía el búfer) y play reconecta siempre al borde del vivo — nunca se queda escuchando música «del pasado» |
| 🎵 **Historial automático** | El servidor registra las canciones cada minuto vía cron, aunque nadie esté navegando |
| 📶 **Waveform animada** | Barras junto al botón play, tipo ecualizador, que «bailan» al reproducir y quedan planas al detener (decorativa, sin coste de batería) |
| 📊 **Progreso de la canción** | Barra ilustrativa del avance de la canción en emisión, calculada en el servidor con la hora de inicio del historial |
| 📆 **Día siempre visible** | La pestaña del día actual se auto-centra al cargar, al tocarla y al rotar el móvil; el día marcado conserva su azul aunque el toque deje el botón en estado hover (tema oscuro incluido) |
| 🖼️ **Portadas de discos** | Miniaturas en caché local servidas desde el propio hosting (250 px, el tamaño ÚNICO de todas las portadas — v0.1.13) |
| 🚫 **Cero animaciones de carga** (v0.1.13) | Fuera spinners, pulsos y giros: cambiar de pestaña o abrir una ficha es INSTANTÁNEO y sin «líneas girando». La ÚNICA animación de toda la app es la onda decorativa del reproductor (`qcr-wave`) |
| 📅 **Programación semanal** | Programas por día y horario editando un simple `programacion.json` |
| 🗳️ **Votos de oyentes** | Like/dislike anónimo (cookie, 1 voto activo por canción, cambiable) |
| 🗂️ **Pestañas + mini-reproductor** (v0.1.8) | La app se organiza en tres vistas (**Reproductor · Música · Programas**) que viven en la MISMA página: cambiar de pestaña **jamás interrumpe el audio** (no hay recargas). Barra inferior persistente con portada, título, artista y play/pausa (tarjeta compacta abajo a la derecha en escritorio). Enlaces directos a una vista con slugs que corresponden al texto de cada pestaña (v0.1.12: `#reproductor`, `#musica`, `#programas` — los hashes antiguos `#canciones`/`#programacion` siguen funcionando). Historial de **15 canciones** y estado vacío amable |
| 🎤 **Fichas de artista** (v0.1.12) | Cada artista que suena en la radio tiene **SU página**: nace con la primera reproducción registrada (del **artista principal**, nunca del dúo), acumula total, tiempo, géneros y las **últimas 150 canciones DESCENDENTES** (la más reciente primero, v0.1.12) con votos. Las **pastillas de género son MÁS GRANDES y CLICABLES**: abren la ficha del género (v0.1.12). Se ve DENTRO de la app sin cortar la radio (vista interna v0.1.10) y también como página directa `artista.php?a=slug` para SEO/redes. Imagen = **la FOTO del artista** (v0.1.13: endpoint `ArtistArtwork` a 250 px; antes la portada del primer álbum a 600 px). SEO completo (og:*, JSON-LD, canonical, sitemap) |
| 🎸 **Fichas de género** (v0.1.12) | Cada género con reproducciones tiene **su página** (`genero.php?g=slug`, derivada de los pases al vuelo): estadísticas, las **últimas 10 reproducciones del género** con el artista enlazado y votos, y la **lista de los últimos 10 géneros en antena** (cada uno abre su ficha). Se llega tocando una pastilla de género en la ficha de artista |
| 🏆 **Top 25** (v0.1.12) | Una ficha con **lo más escuchado en los ÚLTIMOS 12 MESES** (ventana móvil: al cumplir un año, una emisión deja de contar): los 25 artistas (→ su ficha), las 25 canciones (→ la ficha del artista que las canta) y los 25 géneros (→ su ficha). Tres pastillas en la pestaña Reproductor llevan al Top 25 y caen en SU sección |
| 🔄 **Ciclo semanal de votos** | Jellyfin consume los totales 1 vez/semana con token; el contador vuelve a cero |
| 🪪 **itemId de Jellyfin** | Cada voto viaja con el GUID del ítem para que el plugin consulte su base de datos |
| 🛡️ **Sin dominios expuestos** | El navegador solo habla con tu hosting (proxys de NowPlaying y portadas); el dominio del servidor de la radio nunca aparece en el código ni en la red del cliente |
| 🔒 **Privacidad** | Los conteos nunca son públicos; los votantes nunca se exponen |
| 📲 **PWA instalable** | Manifest + service worker + banner de instalación con detección Android/iOS |
| 🔔 **Avisos de programas** | Notificación push 10 minutos antes de cada programa (Web Push + VAPID, sin Firebase). El oyente elige UNA o VARIAS franjas: **noche** (22:00–05:00), **mañana** (05:00–14:00) y/o **tarde** (14:00–21:00), o los excluyentes **todos** / **ninguno** (v0.1.7); se pueden cambiar sin darse de baja («Cambiar franjas»); silencio automático si ya está escuchando y baja en 1 toque |
| 📻 **Reproducción resiliente** (v0.1.7) | Si otra pestaña/app «roba» el foco de audio o la red congela el stream, la radio se reconecta sola al borde del vivo (reintentos con backoff 1→30 s + vigilante de stream congelado); tras pausas largas basta volver a la pestaña o tocar la pantalla |
| 🌗 **Tema claro/oscuro** | Persistente, aplicado antes de pintar (sin destellos) |
| 📱 **Media Session** | Portada y metadatos en la pantalla de bloqueo del móvil |
| 🧹 **Mantenimiento** | CLI `api/maintenance.php`: auditoría/limpieza de portadas, retro-relleno por itemId y deduplicación del historial |

---

## 📋 Requisitos

1. **Hosting con PHP 7.4+** (Apache con soporte `.htaccess`; probado en cPanel)
2. **Cron cada 1 minuto** para el actualizador del historial
3. **Extensión PDO SQLite** (`pdo_sqlite`, incluida en casi todos los hostings) para las fichas de artista
4. Cadena de radio funcionando con el plugin **[Jellyfin Radio Online](https://github.com/pepebarrascout/jellyfin-plugin-radio-online)**:
   Jellyfin → Liquidsoap → Icecast (`https://tu-dominio.com/radio`)

> El resto del estado vive en archivos JSON en `api/` (protegidos con `.htaccess`).
> Las fichas de artista usan UNA base de datos SQLite propia (`api/data/stats.db`, carpeta protegida) y funcionan igual si no está disponible: la radio jamás depende de ellas.

---

## 🚀 Instalacion

### Metodo 1: Descarga desde Releases (wget + unzip) ⭐ Recomendado

1. Copia la URL del ZIP de la última release desde [Releases](https://github.com/pepebarrascout/radio-en-linea-web/releases)
2. En tu servidor (o por SSH en cPanel), dentro de la carpeta pública. **En producción la web vive en la RAÍZ de `public_html/`** — si la instalas en una subcarpeta, ajusta las rutas de todos los pasos:

   ```bash
   cd ~/public_html
   wget https://github.com/pepebarrascout/radio-en-linea-web/releases/download/v0.1.13/radio-en-linea-web-v0.1.13.zip
   unzip radio-en-linea-web-v0.1.13.zip && rm radio-en-linea-web-v0.1.13.zip
   ```

3. Crea la configuración privada (Pasos 1 y 2 de [Configuración](#️-configuracion))
4. Programa el cron cada 1 minuto (Pasos 3 y 5)
5. (Opcional) Claves VAPID para los avisos push (Paso 6)
6. Abre tu web y pulsa play 🎶

> El ZIP trae ya la estructura completa (incluidas las carpetas `api/data/`, `api/covers/` y `api/artist-img/` con su `.htaccess`). Los archivos de datos se crean solos la primera vez que se usa la web — y si tu hosting no deja a PHP crear archivos, se crean a mano en 1 minuto (ver [Archivos de datos y permisos](#-archivos-de-datos-y-permisos-importante)).

### Metodo 2: Clonar el repositorio

```bash
cd ~/public_html
git clone https://github.com/pepebarrascout/radio-en-linea-web.git .
```

> Si `public_html` no está vacío, clona en una subcarpeta (`git clone ... qc`), mueve el contenido a la raíz… o usa el ZIP del Método 1, que es lo más simple.

Después, los mismos pasos 3-5 del Método 1.

---

## ⚙️ Configuracion

### Paso 1: URL del servidor de la radio (obligatorio)

El dominio de tu servidor (endpoint NowPlaying del plugin RadioOnline) **nunca va escrito en el código**: el navegador consulta los proxys del propio hosting (`api/nowplaying.php` y `api/artwork.php`) y solo el PHP del servidor conoce la URL real.

```bash
cd ~/public_html/api
cp config.example.php config.php
nano config.php   # pega tu URL en QCR_NOWPLAYING_URL_VALUE
```

- Formato: `https://tu-servidor-de-radio/RadioOnline/NowPlaying`
- Alternativa: variable de entorno `QCR_NOWPLAYING_URL`
- Sin esta URL la web muestra "Esperando transmisión…" y el cron no registra canciones

### Paso 2: Token secreto de consumo (obligatorio)

Los votos se consumen desde Jellyfin **una vez a la semana** con un token secreto que **nunca va hardcodeado en el código**:

```bash
cd ~/public_html/api
cp config.example.php config.php   # si ya lo creaste en el Paso 1, solo añade el token
# Genera un token aleatorio y edítalo:
php -r "echo bin2hex(random_bytes(24)) . PHP_EOL;"
nano config.php   # pega el token en QCR_VOTES_TOKEN_VALUE
```

- La URL que configura el plugin de Jellyfin es:
  `https://tu-dominio.com/api/votes.php?token=TU_TOKEN`
- Para mirar los votos **sin consumirlos**: añade `&ver=1`
- Alternativa sin `config.php`: define la variable de entorno `QCR_VOTES_TOKEN`

### Paso 3: Cron del historial (obligatorio)

En cPanel → **Cron Jobs** (o crontab):

```
* * * * * php /home/USUARIO/public_html/api/cron-update.php >/dev/null 2>&1
```

Consulta el historial de Jellyfin cada minuto, registra las canciones nuevas, baja sus portadas y **alimenta las fichas de artista** (cada pase real acumula reproducciones y tiempo en la ficha). Es idempotente: puede ejecutarse las veces que haga falta sin duplicados.

### Paso 4: Programación y personalización

| Archivo | Descripción |
|---|---|
| `programacion.json` | Crea una copia de `programacion.json.example` y edítala: programas por día con `dia`, `hora_inicio`, `hora_fin`, `programa`, `descripción` |
| `index.php` | Textos, estructura del header/footer/hero, fuentes (Google Fonts) y el stream (`<audio src="https://tu-dominio.com/radio">`) |
| `assets/css/app.css` | Todos los estilos: paleta de colores (variables al inicio del archivo), tipografías, botones, tarjetas, tema claro/oscuro. Bloques propios al final: banner de instalación, `.waveform` (colores y animación de las barras), `.song-progress-*` (barra de progreso), avisos push (`.push-*`) y desde v0.1.8 las **pestañas de la app** (`.app-tab*`) y el **mini-reproductor** (`.mini-*`) |
| `assets/js/app.js` | Bloque de configuración al inicio (URLs locales, stream) + render dinámico: filas de programación (`renderSchedule`), íconos de programas (`getProgramIcon`), historial (`renderHistory`), barras de la waveform (`initWaveform`: número y tamaño), progreso (`renderProgress`), centrado de días (`centerDayTab`) y desde v0.1.8 pestañas internas (`setTab`/`TABS`) y mini-reproductor (`updateMiniVisibility`/`renderMiniMeta`) |
| `api/config.php` | URL del servidor de la radio, token de consumo, clave HTTP del cron, plantilla de imágenes Jellyfin y claves VAPID |

### Paso 5: Retro-relleno de portadas por itemId (opcional)

La API de arte del plugin solo expone la portada de la canción que suena AHORA. Si una fila del historial quedó con portada nula (p. ej. por una falla momentánea), con esta plantilla el cron la repara sola por el itemId de Jellyfin, sin esperar a que la canción vuelva a sonar:

```bash
nano api/config.php
define('QCR_JELLYFIN_IMAGES_URL_VALUE', 'https://TU-JELLYFIN/Items/{itemId}/Images/Primary');
```

- El placeholder `{itemId}` es obligatorio; debe ser https (o http si tu Jellyfin está en la red local: 192.168.x.x, 10.x.x.x…)
- Sin plantilla el retro-relleno queda deshabilitado y las portadas se reparan por la vía oportunista (cuando la canción repite)
- Máximo 2 reparaciones por minuto y 6 horas de espera entre intentos de la misma portada: un item sin imagen nunca se martilla
- Diagnóstico manual: `php api/maintenance.php covers:audit` y `php api/maintenance.php covers:backfill`

### Paso 6: Avisos push de programas (opcional)

Notificación «En 10 minutos empieza…» con Web Push estándar (VAPID + cifrado aes128gcm, 100% PHP, sin Firebase ni Composer):

```bash
# 1) Genera las claves VAPID UNA vez y pégalas en api/config.php:
php api/push-trigger.php --generate-keys

# 2) Añade UNA línea más al cron (cada minuto):
#    * * * * * php /home/USUARIO/public_html/api/push-trigger.php >/dev/null 2>&1

# 3) Verifica que todo quedó vivo:
php api/push-trigger.php --verbose
```

- La fuente de datos es `programacion.json`: si editas la parrilla, los avisos la siguen; zona horaria America/Guatemala
- Anti-spam por diseño: el oyente se suscribe VOLUNTARIAMENTE desde el panel de Programación (botón «🔔 Activar avisos»), hay máximo 1 aviso por programa y día, nunca avisos atrasados, no se apilan (mismo tag), el aviso se silencia si el oyente ya está escuchando y la baja es en 1 toque (botón en la web o «Silenciar avisos» dentro de la propia notificación)
- **El oyente elige sus franjas** (v0.1.7, multi-selección): puede marcar **Noche** (inicio 22:00 a 05:00), **Mañana** (05:00 a 14:00) y/o **Tarde** (14:00 a 21:00) a la vez, o los excluyentes **Todos los programas** y **Ninguno** (solo anuncios manuales). La franja se evalúa sobre la hora de INICIO del programa (nota: entre 21:00 y 21:59 solo reciben avisos los de «Todos»). Con «Cambiar franjas» las modifica sin darse de baja. Suscripciones anteriores siguen funcionando: `morning`→mañana, `afternoon`/`evening`→tarde, `day`→mañana+tarde
- Al tocar la notificación se abre la web/PWA y arranca la radio (si el navegador bloquea el autoplay, queda lista con el botón de play)
- Las suscripciones muertas (404/410) se limpian solas; almacenadas en `api/data/subscribers.json` (carpeta protegida, sin acceso web)
- iOS: los avisos requieren la PWA instalada en pantalla de inicio (iOS ≥ 16.4); en Android funcionan en el navegador y en la PWA

#### Enviar avisos push manualmente

Todos los comandos se ejecutan desde la raíz de la web (`~/public_html`). Los avisos manuales llegan a **TODOS** los suscriptores, sin importar su franja (la franja solo filtra los recordatorios automáticos de programas):

| Comando | Qué hace |
|---|---|
| `php api/push-trigger.php --anuncio="Hoy a las 20:00, programa especial"` | Envía TU texto como aviso a todos los suscriptores |
| `php api/push-trigger.php --test-send` | Notificación de prueba a todos («si lees esto, todo funciona») |
| `php api/push-trigger.php --verbose` | Ciclo normal con detalle: **Suscriptores: N**, programas por avisar ahora y resultado de cada envío |
| `php api/push-trigger.php --dry-run --verbose` | Muestra qué aviso enviaría AHORA mismo, sin enviar nada ni marcar estado |

Consejos rápidos:

- Antes de un evento: `--test-send` para confirmar que llega, y luego `--anuncio="..."` con tu mensaje real
- Si `--verbose` dice `Suscriptores: 0` pese a que ya hay gente activada, casi siempre es el archivo `subscribers.json` que falta o no es escribible (ver la sección siguiente)
- Cada envío deja rastro en `api/data/push-trigger.log`

---

## 📦 Archivos de datos y permisos (importante)

Todo el estado vive en archivos JSON (sin base de datos). Normalmente **PHP los crea solo** la primera vez que se usan; pero en algunos hostings el usuario con el que corre la web (p. ej. `php-web`) NO puede crear archivos dentro de carpetas que subiste tú por FTP/ZIP (dueño distinto). Si al activar los avisos, votar o usar la web todo «funciona pero no guarda nada», crealos tú a mano:

```bash
cd ~/public_html

# Historial de canciones (vive en la raíz de api/):
echo '[]' > api/history.json

# Carpeta protegida api/data/ — votos, avisos push y caché:
echo '[]' > api/data/votes.json
echo '{}' > api/data/voters.json
echo '[]' > api/data/subscribers.json
echo '{}' > api/data/np-cache.json

# Permisos de escritura para el usuario de PHP:
chmod 666 api/history.json api/data/*.json
chmod 777 api/covers   # portadas que descarga el cron
```

| Archivo | Qué guarda | Contenido inicial |
|---|---|---|
| `api/history.json` | Historial de canciones | `[]` |
| `api/data/stats.db` | **Base de datos SQLite de las fichas** (tablas `artistas` y `pases`; protegida por `api/data/.htaccess`; se crea sola con el primer pase) | se crea sola |
| `api/artist-img/*.jpg` | Imagen de cada ficha (v0.1.13: **foto del artista** vía endpoint `ArtistArtwork`, 250 px, pública) | se crean solas |
| `api/data/votes.json` | Conteos de votos por canción | `[]` o `{}` |
| `api/data/voters.json` | Voto anónimo por visitante (cookie) | `{}` |
| `api/data/subscribers.json` | Suscriptores de los avisos push (endpoint, claves y franjas en CSV) | `[]` |
| `api/data/np-cache.json` | Caché de 5 s de «Ahora suena» | `{}` |
| `api/data/push-state.json` | Avisos ya enviados hoy (idempotencia) | se crea solo al primer aviso |
| `api/data/push-trigger.log` / `api/cron-update.log` | Logs acumulativos (opcionales) | se crean solos |

Notas:

- Si tienes dudas, `[]` también funciona como contenido inicial de todos (las APIs lo reinterpretan); lo importante es que el archivo EXISTA y PHP pueda escribirlo
- Si el archivo ya existe pero PHP no puede ESCRIBIRLO, los votos/avisos fallan en silencio: `chmod 666` lo resuelve
- Comprueba el dueño con `ls -l api/data/`: si tu usuario de FTP creó la carpeta, PHP (otro usuario) necesita permiso de escritura para el grupo u «otros» en la carpeta y 666 en los archivos

### 🔐 Recomendación segura (grupo en vez de «otros») — caso real de producción

Si tu hosting es un servidor compartido con PHP-FPM (el usuario que ejecuta PHP — `USUARIO_PHP` — es distinto de tu cuenta FTP) y tu carpeta la creó tu usuario de FTP, la vía limpia es **por GRUPO**, sin abrir «otros»:

1. El administrador del servidor agrega el usuario de PHP al grupo de tu cuenta (una vez): `usermod -aG TU_GRUPO USUARIO_PHP` + reinicio de php-fpm — en el caso real ya estaba hecho: PHP escribía los `.json` del grupo sin problemas
2. La **carpeta** de datos debe dejar crear archivos al grupo: `chmod 775 api/data/` (el 755 solo deja escribir al DUEÑO — con 755 el consumo de votos por token falla al crear el respaldo)
3. Los **archivos** `.json` con `chmod 664` (rw para dueño y grupo) o `666`
4. **El propio dueño puede poner ACLs sin root** si prefiere no tocar grupos: `setfacl -m u:USUARIO_PHP:rwx api/data/`

> ⚠️ **Kit de restauración — apósito tras CUALQUIER copia/restauración**: al copiar o subir un `.json` de respaldo, el archivo nuevo sale con 644 (sin permiso de grupo) y todo vuelve a fallar en silencio. Dos líneas y listo:
>
> ```bash
> chmod 775 api/data/
> chmod 664 api/data/*.json
> ```

### 🗄️ Respaldos del consumo (`votes-archivo-*.json`)

- Se genera **uno por cada consumo** (llamada al token sin `ver=1`): contiene las canciones y votos del ciclo que se cierra, con fecha y hora en el nombre
- **Se conservan SOLO los últimos 5** (`VOTES_ARCHIVE_KEEP`): en cada consumo los más viejos se **borran automáticamente** — no crece indefinidamente ni caduca por tiempo
- Que queden con dueño distinto al de tu FTP (p. ej. el usuario de PHP) es **normal**; puedes borrarlos tú por FTP/SFTP porque el borrado depende de la carpeta, no del archivo — y con el permiso de grupo del directorio el propio PHP también puede purgarlos (hace falta para la retención de 5)
- Además queda una línea de auditoría en `api/data/votes-log.txt` (acumulativa, ilimitada pero minúscula; se puede vaciar a mano sin riesgo)

- Tras crear `subscribers.json`, el oyente debe volver a pulsar «🔔 Activar avisos» en la web (desactivar y activar si ya estaba activado)

---

## 🔄 Como Funciona

```
┌───────────────────────────────────────────────────────────┐
│                    Tu hosting (PHP)                       │
│                                                           │
│  ┌──────────────┐  cron 1 min   ┌──────────────────────┐  │
│  │   index.php  │─────────────▶│  api/cron-update.php │  │
│  │  + app.js    │               │  (historial 24/7)    │  │
│  └──────┬───────┘               └──────────┬───────────┘  │
│         │                                  │              │
│         ▼                                  ▼              │
│  ┌──────────────┐               ┌──────────────────────┐  │
│  │ api/history. │               │ api/covers/ (250px)  │  │
│  │ php (JSON)   │               │ portadas en caché    │  │
│  └──────────────┘               └──────────────────────┘  │
│         │                                  ▲              │
│         ▼                                  │              │
│  ┌──────────────┐                          │              │
│  │ api/vote.php │  votos anónimos con      │              │
│  │ api/votes.php│  itemId de Jellyfin ─────┘              │
│  └──────────────┘                                         │
└────────────────────────┬──────────────────────────────────┘
                         │ NowPlaying / artwork / consumo semanal
                         ▼
┌────────────────────────────────────────────────────────────┐
│  Jellyfin (plugin Radio Online) → Liquidsoap → Icecast     │
└────────────────────────────────────────────────────────────┘
```

### Flujo de Operacion

1. **Ahora suena**: el reproductor consulta `api/nowplaying.php` (proxy del propio hosting que oculta el servidor de la radio) cada 10 s y pinta portada, metadatos, votos y barra de progreso al instante.
2. **Historial 24/7**: el cron del servidor registra cada canción (con su `itemId`) y baja la portada a `api/covers/`. Si un visitante detecta el cambio antes, el navegador hace un respaldo idempotente que además dispara la descarga de la portada en ese mismo momento.
3. **Fichas de artista, género y Top 25 (v0.1.12)**: cada pase REAL registrado alimenta `api/data/stats.db` (SQLite): la ficha del artista **nace con su primera reproducción** — SIEMPRE del **artista principal** (primer nombre; "Alyona Yarushina, Bryan Adams" crea la ficha de Alyona Yarushina) — y acumula reproducciones, tiempo, géneros y las últimas 150 canciones (la más reciente primero). Las **fichas de género** y el **Top 25 de los últimos 12 meses** se derivan de los pases al vuelo (nada extra que escribir). Todo se abre DENTRO de la app (sin cortar la radio) y también existe como página directa (`artista.php?a=slug`, `genero.php?g=slug`, `top25.php`).
4. **Votos**: cada oyente vota 👍/👎 una vez por canción (cookie anónima `qc_vid`, cambio y anulación permitidos). El voto se guarda con el `itemId` de Jellyfin. En la ficha funcionan igual y **NO se guardan en la base de datos de fichas**.
5. **Ciclo semanal**: el plugin llama `api/votes.php?token=...` 1 vez/semana → recibe todo lo acumulado ordenado por popularidad, se guarda respaldo y el contador vuelve a cero (todos pueden volver a votar).

---

## 🎛️ API

| Endpoint | Método | Descripción |
|---|---|---|
| `api/history.php` | GET | Historial público (últimas 15 canciones + portadas, sin campos internos) |
| `api/history.php` | POST | Respaldo idempotente desde el navegador (incluye `artworkUrl` para bajar la portada al instante) |
| `api/nowplaying.php` | GET | Proxy local de "Ahora suena" (caché breve de 5 s; nunca expone el dominio del upstream). Incluye `elapsedSec`/`serverTime` para la barra de progreso |
| `api/artwork.php` | GET | Proxy de portadas del reproductor (`maxWidth` 16–2048, **250 por defecto** — v0.1.13; solo imágenes validadas) |
| `api/vote.php` | GET | Mis votos según cookie anónima (sin conteos: no son públicos) |
| `api/vote.php` | POST | Emitir / cambiar / anular voto `{ artist, title, vote, itemId }` |
| `api/votes.php?token=...` | GET | ⚠️ Privado: **consume** los votos (lista ordenada + respaldo + reset del ciclo) |
| `api/votes.php?token=...&ver=1` | GET | Privado: solo lectura (no toca nada) |
| `api/cron-update.php` | CLI | Actualizador 24/7 del historial (`--verbose` para detalle) |
| `api/push-config.php` | GET | Clave pública VAPID para el navegador (503 si no está configurada) |
| `api/push-subscribe.php` | GET/POST/DELETE | Alta, cambio de franjas y baja de suscriptores push (`GET ?endpoint=` lee las franjas guardadas) |
| `api/push-trigger.php` | CLI / HTTP | Cron de avisos + manuales (`--anuncio`, `--test-send`, `--dry-run`) |
| `api/maintenance.php` | CLI | Auditoría/limpieza de portadas, retro-relleno por itemId y deduplicación del historial · `stats:check` / `stats:reconciliar` / `stats:normalizar` / **`stats:og-refrescar` (v0.1.13: fichas viejas → foto del artista 250 px)** / `stats:reiniciar` |
| `artista.php?a=slug` | GET | **Ficha pública del artista** (200/304 con ETag; 404 si aún no nació) |
| `api/artista-data.php?a=slug` | GET | Variante JSON de la ficha para la vista interna del SPA |
| `genero.php?g=slug` | GET | **Ficha pública del género** (v0.1.12: 200/304; 404 si el género no tiene pases) |
| `api/genero-data.php?g=slug` | GET | Variante JSON de la ficha de género (últimas 10 + géneros recientes) |
| `top25.php` | GET | **Ficha pública del Top 25** (v0.1.12: artistas/canciones/géneros, últimos 12 meses) |
| `api/top25-data.php` | GET | Variante JSON del Top 25 para la vista interna del SPA |
| `sitemap.php` | GET | Sitemap XML dinámico: portada + Top 25 + fichas de artista + fichas de género, con `lastmod` en hora de Guatemala (−06:00) y prioridades (304 por ETag) |

Carpetas protegidas con `.htaccess` (Apache 2.2/2.4): `api/data/` (votos, votantes, suscriptores push, respaldos y la base de datos de fichas) y `api/covers/`.

---

## 🎤 Fichas de artista (v0.1.12)

Cada artista con al menos una reproducción registrada tiene **su página pública**:

```
https://tu-dominio.com/artista.php?a=los-chiles-verdes
```

### Cómo funcionan

- **Nacen con la primera reproducción registrada** (histórico desde cero: no se importa nada anterior a la activación). Hasta entonces, el artista no tiene página y no aparece en el sitemap.
- **Solo el artista principal**: si los metadatos traen dos o más artistas juntos ("Alyona Yarushina, Bryan Adams", "Luis Miguel feat. Armando Manzanero"), la ficha se crea con el PRIMER nombre. No se corta por «y», «&», «con» ni «with» (hay grupos con esos nombres dentro: "Beto Zabala y Su Conjunto"). ¿Fichas dobles antiguas? Se fusionan con `php api/maintenance.php stats:normalizar` (idempotente).
- **Escritor único (v0.1.9.1)**: la base la crea y la escribe SOLO el cron del servidor (CLI); la web solo lee. La reconciliación automática recupera los pases que el respaldo del navegador dejó en el historial.
- La pestaña **Música** abre la ficha DENTRO de la app (v0.1.10): misma vista sin recargar — **la radio jamás se interrumpe** y el mini-reproductor sigue visible. El enlace real a `artista.php` se conserva: Ctrl/⌘+clic abre la página directa en pestaña nueva, y el deep-link `#artista=slug` funciona con atrás/adelante del navegador.
- **v0.1.12 — Listas DESCENDENTES**: en las últimas canciones la reproducción MÁS RECIENTE sale primero y la más antigua queda abajo (página directa, vista interna y JSON).
- **v0.1.12 — Pastillas de género MÁS GRANDES y CLICABLES**: abren la ficha del género (`genero.php?g=slug`), dentro de la app sin cortar la radio.
- **v0.1.13 — La imagen de la ficha es la FOTO del artista** (endpoint `ArtistArtwork` del plugin, 250 px): se baja cuando el artista suena. ¿Fichas viejas con la portada de un álbum? `php api/maintenance.php stats:og-refrescar` las marca para que cada ficha recupere SU foto en cuanto su artista vuelva a sonar (mientras tanto, icono de la marca).

### Qué muestra la ficha

| Sección | Contenido |
|---|---|
| Cabecera | **Foto del artista** (v0.1.13: endpoint `ArtistArtwork` a 250 px — antes la portada del primer álbum a 600 px; clicable para volver a la radio), nombre, géneros acumulados (píldoras grandes, clicable al género) y enlace **«← Volver a la radio»** (texto bajo el género, sin píldora) |
| Estadísticas | Total de reproducciones, **tiempo total de emisión** (legible: días/horas/minutos), **primera vez** y **más reciente** (v0.1.12) |
| Compartir | WhatsApp, Facebook, X, Telegram, copiar enlace y compartir nativo del móvil — DEBAJO de las estadísticas y ARRIBA del cronológico. **A prueba de bloqueadores** (v0.1.11): botones neutros sin URL en el DOM (la de cada red se construye al hacer clic), así los filtros que ocultan widgets sociales no tienen nada que reconocer |
| Últimas canciones | Las **150 más recientes en orden DESCENDENTE** (v0.1.12: la más reciente arriba), con fecha/hora, álbum, género (enlace al género), duración y votos 👍/👎 |
| Votos | Los mismos de la radio (cookie anónima): **solo se ve el voto propio, sin conteos públicos** y NO se guardan en la base de datos de fichas (quizá en el futuro) |

### SEO y buscadores

- Cada ficha lleva `title`, `meta description`, `canonical`, `og:*`, `twitter:*` y **JSON-LD `MusicGroup`**; responde **304** con `ETag`/`Last-Modified` (re-visita barata para los crawlers).
- `sitemap.php` genera el sitemap **siempre fresco** (portada + Top 25 + fichas de artista + fichas de género, con `lastmod` real en **hora de Guatemala −06:00** y `priority`/`changefreq`). Sin configurar nada: el dominio se deriva de la petición. Decláralo en Google Search Console como `https://tu-dominio.com/sitemap.php`.
- `robots.txt` permite todo el sitio público y bloquea los endpoints de datos y administración.
- **Umami por artista**: la ficha carga el mismo tracker (pageview por URL) y registra el evento `ficha-visitada` con el slug — cada artista se analiza por separado en el panel.

### Datos y privacidad

- La base de datos vive en `api/data/stats.db` (carpeta protegida, sin acceso web directo). Tablas: `artistas` (una por artista) y `pases` (una fila por emisión real).
- Las imágenes de fichas son públicas en `api/artist-img/{clave}.jpg` (una por artista, sin GC: no crecen con el número de pases).
- Si la base de datos no está disponible, **la radio sigue funcionando igual**: el fallo de fichas es silencioso y el cron lo reporta como `Fichas: ERROR` en `--verbose`.
- La imagen del ARTISTA desde Jellyfin quedará para una implementación futura; la del álbum más reproducido se descartó por coste (miles de imágenes que cambian constantemente).

---

## 🎸 Fichas de género (v0.1.12)

Cada género con al menos una reproducción registrada tiene **su página pública**, derivada de la tabla `pases` AL VUELO (no guarda nada adicional — siempre al día):

```
https://tu-dominio.com/genero.php?g=cumbia
```

- **Se llega tocando una pastilla de género** en la ficha de un artista (también las pastillas de género de cada canción y la lista de géneros recientes de otra ficha de género).
- **Muestra**: estadísticas (reproducciones, tiempo total, artistas distintos, más reciente), las **ÚLTIMAS 10 reproducciones del género** (DESCENDENTES, con el **artista ENLAZADO a su ficha** y votos propios) y la **LISTA DE LOS ÚLTIMOS 10 GÉNEROS EN ANTENA** (cada pastilla abre SU ficha).
- **Dentro de la app**: la vista interna usa el mismo motor que la ficha de artista (deep-link `#genero=slug`, mini-reproductor visible, radio intacta).
- **SEO**: og/twitter, JSON-LD, canonical, 304 con ETag y entrada propia en `sitemap.php`.
- **Slugs**: mismo normalizador que los artistas (sin acentos). Si dos géneros cayeran en el mismo slug, la ficha muestra el MÁS REPRODUCIDO (resolución determinista).

---

## 🏆 Top 25 (v0.1.12)

Una sola ficha con **lo más escuchado en los ÚLTIMOS 12 MESES** — ventana MÓVIL sobre la tabla `pases` (desde = ahora − 365 días): **al cumplir un año, una emisión deja de contar** (pedido del administrador; no se acumula más allá del año y no requiere mantenimiento):

```
https://tu-dominio.com/top25.php
```

| Sección | Clic en una fila va a… |
|---|---|
| **Los 25 artistas más escuchados** | La ficha del artista |
| **Las 25 canciones más escuchadas** | La ficha del ARTISTA que la canta |
| **Los 25 géneros más escuchados** | La ficha del género |

- **Cómo se llega**: las **TRES PASTILLAS** de la pestaña Reproductor (antes del pie de página) — «Top 25 · Artistas», «Top 25 · Canciones» y «Top 25 · Géneros» — abren la vista DENTRO de la app y **caen en SU sección** (scroll automático). Deep-link `#top25` o `#top25=artistas|canciones|generos`.
- **Estadísticas de cabecera**: reproducciones, artistas, canciones y géneros distintos de la ventana.
- **SEO**: og/twitter, JSON-LD, canonical, entrada en `sitemap.php` con lastmod de la última emisión.

---

## 📊 Estadisticas con Umami (eventos personalizados)

Además de las visitas, la web registra **eventos anónimos** en tu panel de Umami (Tracker cargado en `index.php`, antes de `</body>`: `stats.blogsdeguatemala.com/script.js` + `data-website-id`). Umami no usa cookies ni identifica personas; los eventos solo cuentan interacciones con propiedades de texto corto.

**Dónde verlos:** panel de Umami → tu sitio → pestaña/columna **Eventos**. Al hacer clic en un evento se despliegan sus propiedades (por ejemplo, las canciones que recibieron votos).

| Evento | Cuándo se registra | Propiedades |
|---|---|---|
| `radio-play` | Clic en el botón play del reproductor | — |
| `radio-stop` | Clic en el botón detener | — |
| `voto` | Clic en 👍/👎 (reproductor, historial o ficha de artista/género) | `valor` = like / dislike / remove (clic repetido anula) · `origen` = reproductor / historial / ficha · `cancion` = «Artista - Título» |
| `pestana-cambiada` | Cambio de vista en las pestañas de la app (v0.1.8) | `vista` = reproductor / musica / programas (v0.1.12; re-tocar la vista activa no cuenta; restaurar el hash al cargar tampoco) |
| `ficha-visitada` | Visita a una ficha de artista (v0.1.9 página directa; v0.1.10 también desde la vista interna) | `artista` = slug de la ficha (p. ej. `los-chiles-verdes`); además el pageview de la URL ya separa cada artista |
| `genero-visitado` | Visita a una ficha de género (v0.1.12: página directa y vista interna) | `genero` = slug del género (p. ej. `cumbia`) |
| `top25-visitada` | Visita a la ficha del Top 25 (v0.1.12) | — |
| `programacion-dia` | Cambio de día en las pestañas de Programación | `dia` = Lunes … Domingo (re-tocar el día activo no cuenta) |
| `avisos-guardado` | Botón Activar/Guardar del panel de avisos push | `franjas` = noche / manana / tarde / all / none (CSV) |
| `avisos-desactivado` | Desactivación de los avisos con un toque | — |

Detalles a tener en cuenta:

- **Solo cuenta el clic humano**: las reanudaciones automáticas del audio (v0.1.7) y el autoplay desde una notificación push NO se registran como `radio-play`.
- **Bloqueadores de contenido**: si el visitante bloquea el dominio del tracker, ese navegador no genera eventos (ni visitas). Es la limitación habitual de cualquier analítica del lado del cliente.
- **A prueba de fallos**: todos los eventos pasan por un helper defensivo (`trackEvent` en `assets/js/app.js`) — si el tracker no cargó, el evento se descarta en silencio y la radio funciona exactamente igual.
- Para agregar un evento nuevo basta una llamada `trackEvent('nombre', { clave: 'valor' })` en el punto de interacción correspondiente.

---

## 🔧 Solucion de Problemas

### Falta el CSS o algún asset (404)
- El ZIP debe extraerse **dentro** de la carpeta destino (`~/public_html/` en producción): comprueba que exista `assets/css/app.css`
- Tras actualizar archivos, haz **Ctrl+F5** (el service worker renueva la caché con el nuevo `CACHE_NAME`)

### Cambié un texto, el CSS o un PHP y NO se ve reflejado
- **CSS y JS precacheados**: el service worker sirve `assets/css/app.css` y `assets/js/app.js` de su caché hasta que `CACHE_NAME` cambie en `sw.js`. Si editas cualquiera de los dos archivos, **sube también el `sw.js` con la versión bumped** (v17 → v18…). Regla de oro: cualquier cambio en `assets/` = bump del SW en el mismo despliegue.
- **El CSS es COMPILADO**: `assets/css/app.css` se genera desde `cssbuild/input.css` (Tailwind v4). Para retoques pequeños, edita el bloque personalizado AL FINAL de `app.css` (y espeja el cambio en `input.css` para el próximo build). Para un build completo: `npx @tailwindcss/cli -i cssbuild/input.css -o assets/css/app.css --minify`.
- **Un mismo texto puede vivir en varios sitios**: los textos de la ficha están en `artista.php` (página directa), en `assets/js/app.js` (vista interna del SPA, funciones `renderFicha`/`renderGenero`/`renderTop25`) y a veces en `api/*-data.php` (JSON). Si cambias solo uno, la otra vista seguirá mostrando el viejo.
- **PHP sin caché**: los `.php` se ejecutan en cada visita (no se precachean); si un cambio en PHP no se ve, es que editaste OTRO archivo (o falta subirlo).
- Guía completa paso a paso: **TUTORIAL DE EDICIÓN** (PDF en la release, con el mapa archivo→pantalla y la lista de textos por archivo).

### El historial no se actualiza
- Verifica que el cron esté programado y apunte a `api/cron-update.php`
- Prueba a mano por CLI: `php api/cron-update.php --verbose` (sin URL configurada termina en error con la instrucción exacta)
- Comprueba que `api/history.json` y `api/covers/` tienen permiso de escritura (755/644)

### La web queda en "Esperando transmisión…"
- Falta `api/config.php` con la URL del servidor de la radio (Paso 1 de Configuración)
- Comprueba el proxy: `curl https://tu-dominio.com/api/nowplaying.php` → debe devolver el JSON con la canción en emisión

### El consumo de votos responde 503 `token_no_configurado`
- Falta definir `QCR_VOTES_TOKEN_VALUE` en `api/config.php` (Paso 2 de Configuración)

### La programación no se ve
- `programacion.json` debe ser JSON válido; usa `programacion.json.example` como plantilla
- Los cambios manuales se reflejan solos (la web la reconsulta cada 5 minutos y al recargar)

### Los avisos push dicen «Suscriptores: 0» o no se activan
- Casi siempre es el archivo `subscribers.json` que falta o que PHP no puede escribir: créalo a mano y dale permisos (ver [Archivos de datos y permisos](#-archivos-de-datos-y-permisos-importante))
- Tras crearlo, el oyente debe pulsar de nuevo «🔔 Activar avisos» (desactivar y activar si ya estaba)
- Comprueba las claves VAPID: `php api/push-trigger.php --verbose` NO debe decir «faltan las claves»
- Detalle de cada envío: `php api/push-trigger.php --verbose` y el log `api/data/push-trigger.log`

### Los votos o el historial no se guardan
- Suele ser permisos: PHP no puede crear/escribir los JSON de datos (ver [Archivos de datos y permisos](#-archivos-de-datos-y-permisos-importante))
- Diagnóstico rápido: `ls -l api/ api/data/` — los archivos deben ser escribibles por el usuario de PHP

### Las fichas no se crean (el cron dice «Fichas: ERROR»)
- **Empieza por el diagnóstico**: `php api/maintenance.php stats:check` (solo lectura) — extension, rutas, permisos y conteos reales
- Escritor único (v0.1.9.1): la BD la crea/escribe SOLO el cron (CLI); comprueba permisos `api/data/` (775 carpeta / 664 archivo)
- Verifica la extensión en la MISMA versión de PHP que corre cada lado — lección de producción: puede haber **dos versiones de PHP** (la web con fpm 8.2 y el CLI/cron con 8.4): `php -m | grep -i sqlite` para el CLI y un probe web para fpm; instala `php8.2-sqlite3` / `php8.4-sqlite3` según corresponda y reinicia el fpm de la versión web (`sudo systemctl restart php8.2-fpm`)
- ¿El cron aún no corrió nunca? Sube la BD pre-creada a mano (kit `stats.db` 664 + carpeta 775) o espera la primera pasada
- Mientras la BD no esté disponible la web sigue normal: solo se pierden los pases de ese tiempo (no hay cola pendiente)

### Una ficha quedó con el nombre de dos artistas («A, B»)
- Ya no ocurre (v0.1.11: el cron registra siempre con el artista principal), pero las fichas antiguas se fusionan con:
  `php api/maintenance.php stats:normalizar` (idempotente; mueve los pases, recalcula totales y borra la ficha del dúo)
- Las filas del historial conservan el nombre compuesto de Jellyfin (correcto): el enlace apunta a la ficha del principal

### Los botones de compartir no se ven en la ficha
- Desde v0.1.11 los botones son neutros y la URL de cada red se construye al hacer clic: ningún filtro de contenido reconocible debe ocultarlos
- Si aún así desaparecen en un navegador concreto, prueba en una ventana privada SIN extensiones (bloqueadores/agregadores que ocultan widgets sociales) y reporta el caso

### La ficha no tiene imagen (og:image)
- Se baja al nacer la ficha; si falló, reintenta cada 6 h cuando el artista vuelve a sonar
- Con la plantilla `QCR_JELLYFIN_IMAGES_URL` configurada (Paso 5) la reparación funciona por itemId aunque el primer álbum no haya vuelto a sonar
- Mientras tanto la ficha muestra el icono de la marca y comparte igual

### Las fichas no aparecen en Google
- El sitemap es `https://tu-dominio.com/sitemap.php`: decláralo en Search Console (search console → Sitemaps)
- Las fichas solo existen desde la primera reproducción registrada: artistas que no han sonado desde la actualización no tienen página (correcto, no es un fallo)

---

## 🏗️ Estructura

| Archivo / Carpeta | Responsabilidad |
|---|---|
| `index.php` | Página principal (HTML editable en cPanel) + pestañas internas + vista de ficha dentro del SPA |
| `artista.php` | **Ficha pública de artista** (SEO completo, votos, compartir; página directa para enlaces compartidos) |
| `sitemap.php` | Sitemap dinámico (portada + fichas, siempre fresco) |
| `robots.txt` | Reglas de rastreo (bloquea endpoints privados) |
| `assets/js/app.js` | Toda la lógica del navegador: polling, votos, programación, PWA, pestañas y vista interna de ficha |
| `assets/js/ficha.js` | Lógica de la ficha directa: tema, votos propios, compartir (URL al clic) y evento Umami |
| `assets/css/app.css` | Estilos (tema claro/oscuro incluido) |
| `assets/img/` | Iconos de la marca (favicon, PWA, maskable) |
| `manifest.webmanifest` | Manifiesto de la PWA |
| `sw.js` | Service worker (precache del shell, red-primero en APIs) |
| `api/history.php` | API del historial (GET/POST idempotente) |
| `api/history-lib.php` | Registro idempotente, deduplicación por duración, zona horaria |
| `api/nowplaying.php` | Proxy JSON de "Ahora suena" (caché breve con `flock`, sin exponer el upstream) |
| `api/artwork.php` | Proxy de portadas del reproductor (validación de imagen real) |
| `api/np-lib.php` | Resolución de la URL del servidor de la radio (env/config) y descarga HTTP compartida |
| `api/artista-data.php` | **JSON de la ficha para la vista interna del SPA** (lectura pura; v0.1.10) |
| `api/cron-update.php` | Actualizador automático 24/7 (cron, escritor único de fichas) |
| `api/push-lib.php` | Motor Web Push: VAPID ES256 (RFC 8292), cifrado aes128gcm (RFC 8291), franjas horarias multi-selección y almacén de suscriptores |
| `api/push-config.php` | Entrega la clave pública VAPID al navegador |
| `api/push-subscribe.php` | Alta / cambio de franjas / lectura / baja de suscriptores (JSON puro) |
| `api/push-trigger.php` | Cron de avisos cada minuto + avisos manuales y pruebas (CLI/HTTP) |
| `api/covers-lib.php` | Caché de portadas (descarga, validación y recolector de basura) |
| `api/stats-lib.php` | **Estadísticas y fichas**: SQLite (artistas/pases), artista principal, slugs, foto del artista (`ArtistArtwork` 250 px, plan B por itemId), reconciliación y normalización, consultas del sitemap |
| `api/maintenance.php` | CLI: `covers:*`, `history:dedupe`, `stats:check`, `stats:reconciliar`, `stats:normalizar`, `stats:og-refrescar`, `stats:reiniciar` |
| `api/vote.php` | Votos individuales anónimos (cookie `qc_vid`) |
| `api/vote-lib.php` | Lógica de votos, ciclo de consumo atómico con `flock` |
| `api/votes.php` | Export/consumo privado para Jellyfin (token) |
| `api/config.example.php` | Plantilla de configuración privada (copiar a `config.php`) |
| `api/data/` | `votes.json`, `voters.json`, `subscribers.json`, `push-state.json`, `np-cache.json`, **`stats.db` (SQLite de fichas)** y respaldos semanales (protegido) |
| `api/artist-img/` | **og:image de las fichas** (una imagen pública por artista) |
| `programacion.json.example` | Plantilla de la programación semanal |

---

## 💬 Soporte y Contribuciones

- **Reportes de bugs y sugerencias**: Usa la seccion de [Issues](https://github.com/pepebarrascout/radio-en-linea-web/issues)
- **Contribuciones**: Las contribuciones son bienvenidas. No dudes en enviar un Pull Request

---

## ⚠️ Disclaimer

Este proyecto es un proyecto independiente y no esta afiliado, respaldado ni patrocinado por Jellyfin o Liquidsoap.

---

## 📄 Licencia

Este proyecto esta bajo la licencia [MIT](LICENSE).
