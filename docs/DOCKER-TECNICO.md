# El Pescador en Docker

Imagen para correr el sistema en un contenedor —hoy en local con Docker
Desktop, mañana en Coolify—. Para levantarlo paso a paso: [docker.md](../docker.md), en la raíz. Tres archivos en la raíz:

| Archivo | Qué hace |
| --- | --- |
| `Dockerfile` | Arma la imagen: dependencias de PHP, assets de Vite y la imagen final |
| `.dockerignore` | Lo que NO entra en la imagen: `.env`, `vendor`, `node_modules`, `storage`, `public/hot` |
| `docker-compose.yml` | Uso local: la app + PostgreSQL 18, con volúmenes para la base y los adjuntos |

## Uso local

```sh
# Docker Desktop en Linux usa su propio contexto; el socket del sistema da «permission denied»
export DOCKER_CONTEXT=desktop-linux

docker compose up -d --build        # arma y levanta; migra solo al arrancar
docker compose exec app php artisan db:seed --force                           # roles, configuración, admin
docker compose exec app php artisan db:seed --class=CatalogoSeeder --force    # catálogos de plantilla
```

Queda en **http://localhost:8090**, con `admin@admin.com` y la contraseña de
`PESCADOR_SEED_PASSWORD` (por defecto `password`). PostgreSQL sale en el puerto
**5433** del equipo, usuario, clave y base `jichi`.

| Variable (en el `.env` del proyecto) | Para |
| --- | --- |
| `APP_KEY` | Obligatoria: compose la toma del `.env` y la pasa al contenedor |
| `DOCKER_APP_PORT` | Otro puerto si 8090 está ocupado (8080 ya lo estaba) |
| `DOCKER_APP_DEBUG` | `false` para ver las páginas de error como en producción |
| `PESCADOR_SEED_PASSWORD` | La clave del administrador sembrado |

`docker compose down` apaga; `down -v` borra además la base y los adjuntos.

## Decisiones

- **Imagen `serversideup/php:8.3-fpm-nginx`.** Trae nginx, php-fpm, `pdo_pgsql`,
  `zip` y opcache. Con `AUTORUN_ENABLED` corre al arrancar `storage:link`,
  `migrate --force` y `optimize`. Escucha en el **8000** del contenedor, sin root
  (la imagen trae 8080; el Dockerfile fija `NGINX_HTTP_PORT=8000`, 08/10/2026). En
  Coolify, «Exposed ports»: **8000**.
- **Se suman `gd`, `intl` y `bcmath`.** gd sale con freetype, jpeg y webp: sin
  freetype revienta el texto girado de la guía (`TextoVertical`), y sin webp se
  rechazan las fotos webp. Imagick no hace falta (ver CLAUDE.md).
- **El `.env` no entra en la imagen.** Toda la configuración viaja como variable
  de entorno; `config:cache` corre al arrancar, con esas variables.
- **`APP_ENV=production` también en local.** Con otro valor el seeder vacía el
  dominio y siembra el padrón de prueba con Faker, que no está instalado
  (`--no-dev`). Por eso los catálogos se siembran aparte.
- **Adjuntos en disco local, en el volumen `adjuntos`** (`storage/app`). Para
  usar S3/Spaces se pasan `FILESYSTEM_DISK=s3` y las `AWS_*`.
- **Límites de subida:** `upload_max_filesize=6M` (04/12/2026; antes 4M),
  `post_max_size=16M`. El carnet sube cédula, aval y foto de hasta `PESCADOR_ARCHIVO_MAX_MB` (3 MB) en un solo POST — si se sube esa variable, subir también estos dos —, y
  el pago manual un comprobante de hasta 5 MB (`PESCADOR_COMPROBANTE_PAGO_MAX_KB`). Un
  archivo más grande que `upload_max_filesize` llega vacío y el operador ve «no se
  pudo subir»: este límite siempre por encima de las dos variables de peso.
- **`storage/fonts` se crea en la imagen:** ahí DomPDF escribe su caché de fuentes.

## Trampas

- **El build baja las fuentes de Bunny** (plugin `fonts` de `vite.config.ts`).
  Un corte de DNS durante el build da `getaddrinfo` en `npm run build`; se
  vuelve a correr.
- **`public/hot` en la imagen rompería todo:** la página pediría los assets al
  servidor de Vite. Está en `.dockerignore`.

## Para Coolify

### La verificación de pagos (obligatorio)

En Coolify, con el build pack **Dockerfile**, corre **un solo contenedor**
(nginx + php-fpm): no hay cron ni trabajador de cola adentro. Por eso:

- **El cron va como «Scheduled Task» de Coolify** (Aplicación › Scheduled Tasks ›
  Add): comando `php artisan schedule:run`, frecuencia `* * * * *`, contenedor el
  de la app. Coolify lo ejecuta dentro del contenedor cada minuto y Laravel decide
  qué toca —hoy, `pescador:verificar-pagos` cada `SIREB_MINUTOS_VERIFICACION` minutos (10)—. **Sin esta tarea nada
  se aprueba solo.**
- **No hace falta trabajador de cola** (08/10/2026): lo único que usaba la cola era
  `VerificarPagoJob`, y ahora corre con `dispatchAfterResponse()`, en el mismo
  php-fpm, después de mandar la página al beneficiario.
- **La carga está acotada**: el comando hace como mucho 150 consultas u 8 min por
  pasada, no repite lo consultado hace menos de 2 min y no insiste si SIREB no
  responde. Ver [modulos/SIREB.md](modulos/SIREB.md).

### Reverb: el aviso de aprobación en vivo (03/12/2026)

Reverb (WebSockets) corre **dentro del mismo contenedor**, sin servicio ni puerto nuevo:

- **s6 lo levanta y lo reinicia**: `docker/s6-overlay/s6-rc.d/reverb/` (`type` longrun, `run`,
  `dependencies.d/base`) y se anota en `docker/s6-overlay/user-bundles.d/user/contents.d/reverb`
  (**no** en `s6-rc.d/user/contents.d`: desde s6-overlay 3.2.3.2 esa ruta vieja hace que el
  arranque intente escribir en `/etc/s6-overlay`, falla como `www-data` y **el contenedor no
  arranca**: el log se corta en «defining user bundles in /etc/s6-overlay/s6-rc.d is
  deprecated» y Coolify queda «Degraded», 04/12/2026). Escucha en `127.0.0.1:8080`
  (`REVERB_SERVER_HOST/PORT` en el Dockerfile); la imagen trae nginx en el 8080, pero acá se
  pasó al 8000, así que no chocan. Sin `REVERB_APP_KEY`, el `run` se queda en espera y no
  arranca.
- **nginx pasa `/app/`** (el WebSocket) a Reverb: `docker/nginx/reverb.conf` →
  `/etc/nginx/server-opts.d/`, que la imagen incluye dentro del `server`. El navegador se
  conecta a `wss://<dominio>/app/<llave>` por el mismo 443.
- **Las `VITE_REVERB_*` son `ARG` de la etapa `assets`**: Vite las graba en el JS. En Coolify
  van como **Build Variable**, y cambiarlas exige redesplegar.
- El `run` necesita saltos de línea LF (`.gitattributes` lo fuerza) y permiso de ejecución
  (`COPY --chmod=755`, porque Git en Windows no lo guarda).
- **Probado en Coolify el 04/12/2026** con un contenedor de prueba: `/up` 200 y el WebSocket
  `/app/<llave>` responde 101 (Reverb adentro, nginx pasándole `/app/`).

Variables y cómo comprobarlo: [modulos/TIEMPO-REAL.md](modulos/TIEMPO-REAL.md#8-configurarlo).

### Las variables de Coolify: las que van y las que no (04/12/2026)

Las de Reverb, con su porqué, en [modulos/TIEMPO-REAL.md](modulos/TIEMPO-REAL.md#en-coolify-un-solo-contenedor).
Lo que costó una caída de producción:

- **NO poner `REVERB_SERVER_HOST` ni `REVERB_SERVER_PORT`.** Las fija el Dockerfile; con
  `REVERB_SERVER_PORT=8000` Reverb toma el puerto de nginx y el dominio da «no available server».
- **Las `VITE_REVERB_*` con el valor escrito** (dominio, 443, https) y como **Build Variable**;
  `REVERB_SCHEME=http`.
- **Sobran** (nadie las lee): `APROVECHAMIENTO_ESTRICTO` (retirada el 12/10/2026) e
  `IBARE_JWKS_URL`, `IBARE_AUTHORIZE_URL`, `IBARE_TOKEN_URL`, `IBARE_REDIRECT_URI` (Ibare sale
  de `IBARE_URL`, `IBARE_CLIENT_ID` e `IBARE_CLIENT_SECRET`).
- **Conviene agregar** `PHP_OPCACHE_ENABLE=1`: el arranque avisa «OPcache: Disabled».
- **La clave de la app** (04/12/2026): `PESCADOR_APP_CLAVE_OBLIGATORIA` **no se pone** (vale `true`);
  `PESCADOR_APP_VERSION_MINIMA` solo cuando haya que obligar a actualizar. Después del deploy, generar
  la clave en el panel de ese servidor y compilar la app con ella: sin clave la app no entra
  ([api/seguridad.md](api/seguridad.md) § 5).
- `AUTORUN_ENABLED` no está puesta: al arrancar NO corren `migrate`, `storage:link` ni los
  caches (el arranque dice «Automations:» vacío). Las migraciones se corren a mano.
- El límite de subida de la imagen es 100M (`Upload Limit` en el arranque): no hace falta
  `PHP_UPLOAD_MAX_FILE_SIZE`. El 6M/16M de `docker-compose.yml` es solo para Docker local.

### Si un deploy deja el sitio caído

1. **Volver atrás:** Aplicación › **Rollback** › «Roll Back To This Image» en la imagen anterior.
   No compila: tarda segundos. «Images to keep» en **5** (de fábrica son 2: la imagen buena se
   borra a los dos deploys). Después del rollback NO apretar Redeploy hasta arreglar la causa:
   compila `HEAD` de nuevo.
2. **Mirar Runtime Logs completos** («All», no 100 líneas). Si se cortan en «defining user
   bundles … deprecated», es la ruta de s6 (arriba).
3. «no available server» (503) o «404 page not found» de Traefik: el contenedor no está
   *healthy* y Traefik le quitó la ruta. No es un error de El Pescador.
4. Para probar sin tocar producción: una segunda aplicación en Coolify con el mismo repositorio,
   dominio `sslip.io` y Exposed ports **8000**. Ojo: si usa la misma base, los datos son los
   mismos; borrarla al terminar.

### Lo demás

- ✅ `trustProxies(at: '*')` en `bootstrap/app.php` (08/10/2026): detrás de Traefik,
  sin eso Laravel arma URLs `http://` y el navegador bloquea los assets.
- `APP_URL` con el dominio real en `https`: el QR impreso sale de ahí.
- PostgreSQL como recurso de Coolify, con respaldos programados.
- Persistir `storage/app` o usar S3/MinIO.
- Congelar las migraciones antes de cargar datos reales (regla 12).
