# Tiempo real — Reverb y el aviso de aprobación en el panel y el portal web

> Desde el 03/12/2026. Cuando un trámite queda **aprobado**:
>
> - todos los funcionarios con el **panel** abierto ven al instante una tarjeta verde abajo a
>   la derecha («Carnet aprobado · N° 000012 · Juan Gómez [Ver]») y la pantalla que le toca
>   se recarga sola;
> - su **titular**, si tiene el **portal web** abierto, ve en el centro la escena «¡Su trámite
>   fue aprobado!» y su lista se pone al día (sección 6).
>
> Llega **solo por WebSocket (Laravel Reverb)**: no hay consulta periódica de respaldo, ni en
> el panel ni en el portal. La app BeniDigital no usa Reverb.

## 1. Qué es Reverb y por qué

**Reverb** es el servidor de WebSockets oficial de Laravel. Con un WebSocket, el **servidor
avisa al navegador** en el momento; sin él, el navegador tiene que preguntar cada tanto.

| | Consulta periódica (lo que había) | Reverb (hoy) |
|---|---|---|
| Quién empieza | El navegador pregunta | El servidor avisa |
| Demora | Hasta lo que dure la vuelta | Menos de 1 s |
| Peticiones de fondo | Una por pestaña cada vuelta | Ninguna: una conexión abierta por pestaña |
| Qué necesita | Nada | Un proceso más (`reverb:start`) y el paso de nginx |

Se eligió Reverb a pedido del responsable. Al principio la consulta quedó como respaldo (cada
60 s con Reverb caído); **se quitó el mismo día, también a pedido**: no quiere peticiones de
fondo contra el servidor. Ver la sección 4.

## 2. El recorrido

```
 PAITITI                SISTEMA PESCADOR (servidor)                     NAVEGADORES
 ───────                ─────────────────────────────                   ───────────
 webhook / cron / botón / QR
        │
        ▼
 ConfirmarPagoService::verificar()
   · aprueba + emite el RECIBO (transacción)
   · DB::afterCommit ─┬▶ TramiteAprobado::anunciar($recibo, quién)
                      └▶ TramiteAprobadoPortal::anunciar($recibo)
                          │  (cada uno en su try: si Reverb no responde, se registra y sigue;
                          │   ese aviso se pierde, la aprobación no)
                          ▼
                  HTTP a Reverb (127.0.0.1:8080/apps/…)
                          │
                  Reverb ─┬─ canal «panel» ─────────WebSocket──▶ PANEL: useAprobaciones()
                          │                                       · ¿lo aprobé yo? → sin tarjeta
                          │                                       · tarjeta verde + «Ver»
                          │                                       · ¿le toca a la pantalla
                          │                                         abierta? → recarga (2 s)
                          │
                          └─ canal «portal.{cuenta}» ─WebSocket──▶ PORTAL: useAprobacionesPortal()
                             (solo las cuentas del titular)         · escena en el centro
                                                                    · ¿Inicio, En curso, Papeles
                                                                      o Pagos? → recarga (1,5 s)
```

**El aviso sale por el resultado, no por el webhook.** El webhook solo dispara la consulta a
Paititi; el evento sale cuando ya hay aprobación y recibo, venga del webhook, el cron, el
botón o el QR. Ver el diagrama por carriles de [PAGOS.md](PAGOS.md).

## 3. Las piezas

| Pieza | Qué hace |
|---|---|
| `app/Events/TramiteAprobado.php` | El evento. **`ShouldBroadcastNow`**: en Coolify no hay trabajador de cola, y encolado no saldría nunca. Canal `private-panel`, nombre `tramite.aprobado`. `anunciar()` lo dispara dentro de un `try`: Reverb caído no rompe la aprobación |
| `app/Support/AvisoAprobacion.php` | Arma el aviso a partir del recibo: el texto (título, N°, titular, módulo y ruta) y **a qué toca** (`beneficiario_id`, `aprovechamiento_id`, `carnet_id`; ver la sección 5) |
| `ConfirmarPagoService::verificar()` | Después del commit (`DB::afterCommit`) llama a `TramiteAprobado::anunciar()` con quién aprobó (`auth()->id()`: null si fue el webhook o el cron) y a `TramiteAprobadoPortal::anunciar()` |
| `routes/channels.php` | El canal `panel`: entra todo funcionario; **una cuenta del portal nunca** (`! esBeneficiario()`). El canal `portal.{cuenta}`: solo esa cuenta, y solo si es de beneficiario |
| `config/broadcasting.php` | Conexión `reverb`, con **timeout de 3 s** (2 para conectar): Reverb colgado no demora la aprobación |
| `config/reverb.php` | El servidor Reverb (publicado de `laravel/reverb`, sin cambios) |
| `resources/js/lib/tiempo-real.ts` | Configura Echo **solo si se compiló con `VITE_REVERB_APP_KEY`**. Trae un autorizador propio: manda la cookie `XSRF-TOKEN` como `X-XSRF-TOKEN`, porque la página no tiene la `<meta csrf-token>` (Inertia usa la cookie) |
| `resources/js/hooks/use-aprobaciones.ts` | `useAprobaciones()` (en el layout): escucha `.tramite.aprobado`, muestra la tarjeta (salvo lo que aprobó el mismo usuario), decide el «Ver» con `usePermisos()` y recarga la pantalla abierta si le toca. `useAlAprobar(criterio)` (en cada pantalla): dice qué avisos le tocan |
| `components/panel/layout/aviso-aprobacion.tsx` | La tarjeta verde (`toast.custom`, Toaster `aprobaciones` abajo a la derecha) |
| `app/Events/TramiteAprobadoPortal.php` | El aviso al **portal web** del titular (sección 6): a cada cuenta suya, canal `private-portal.{cuenta}`, mismo nombre `tramite.aprobado`. Lleva solo `papel` (`ResumenPortal::de()`). Sin cuenta del portal, ni llama a Reverb |
| `resources/js/hooks/use-aprobaciones-portal.ts` | `useAprobacionesPortal()` (en `layout-portal.tsx`): escucha su canal, junta lo aprobado para la escena y recarga Inicio, En curso, Papeles y Pagos. `brillaPorAprobado()` y `EVENTO_APROBADO`, para la fila y la ventana del QR |
| `components/portal/escena-aprobado.tsx` | La escena del centro: sello, línea de avance, destellos y botones (animaciones `.escena-*` en `app.css`) |
| `app/Events/DepositoObservado.php` y `DepositoObservadoPortal.php` | El otro aviso: SIREB observó un depósito antes de aprobarlo (sección 6, al final). Mismos canales, nombre `deposito.observado`. Los dispara `DepositoObservadoService` con `DB::afterCommit` |
| `components/portal/aviso-deposito-observado.tsx` | La ventana sobria del portal para ese aviso |
| `AppServiceProvider` | Suma `reverb:start` a `composer run dev` si el `.env` tiene Reverb |
| `docker/s6-overlay/s6-rc.d/reverb/` | Reverb como servicio s6 dentro del contenedor (lo levanta y lo reinicia) |
| `docker/nginx/reverb.conf` | nginx pasa `/app/` (el WebSocket) a `127.0.0.1:8080` |

## 4. Sin respaldo, a propósito: qué pasa si Reverb se cae

**Decisión del responsable (03/12/2026): no hay consulta periódica**, ni en el panel ni en el
portal (el refresco de 60 s del portal se quitó el mismo día; ver la sección 6). Hubo una (el navegador
preguntaba `GET /panel/aprobaciones-recientes` cada 60 s mientras Reverb estaba caído, y una
vez al entrar a cada pantalla) y se quitó: no quiere peticiones de fondo contra el servidor
cuando el sistema tenga muchos más registros. Revisada, esa consulta iba por índices y no crecía
con los datos, pero la decisión es no tenerla.

| Si... | Pasa |
|---|---|
| Reverb está andando | El aviso llega en menos de 1 s. Ninguna petición de fondo |
| Reverb se cae | Los trámites se **aprueban igual** y el recibo sale igual; lo que se pierde es la **tarjeta** de ese rato. En `laravel.log`: «Reverb no respondió al anunciar una aprobación» |
| Reverb vuelve | s6 (en el contenedor) o `composer run dev` lo levantan; el navegador se **reconecta solo** (pusher-js) y los avisos siguientes llegan. Los del rato caído no se repiten |
| Se compiló sin `VITE_REVERB_APP_KEY` | El panel y el portal andan normal, sin tarjeta ni escena nunca. En el portal, «En curso» deja de decir «se actualiza sola» |

Quien necesite saber si algo se aprobó mientras tanto lo ve en el listado o en la ficha, como
siempre: la tarjeta es una comodidad, no el registro.

**Lo que aprobó el mismo funcionario no se le avisa**, porque ya se lo dijo el mensaje del
botón: el evento lleva `aprobado_por` (`auth()->id()`, null si fue el webhook o el cron) y el
navegador lo compara con el usuario conectado. Cada tarjeta usa el id `aprobacion-<recibo>`.

**Si algún día se quiere el respaldo de vuelta**, está en el historial de git del 03/12/2026
(`AprobacionesRecientesController` y el cursor en `sessionStorage` de `use-aprobaciones.ts`).

## 5. La pantalla abierta se actualiza sola

Además de la tarjeta, **la pantalla que el funcionario tiene abierta se recarga sola** si el
trámite aprobado le toca (03/12/2026). Mismos datos que con F5, sin perder el scroll, los
filtros ni la página del listado (`router.reload()` de Inertia).

### Qué pantalla se recarga con cada aprobación

| Pantalla abierta | Autorización | Carnet | Faena | Guía | Cómo lo decide |
|---|:-:|:-:|:-:|:-:|---|
| Ficha de **ese** trámite | ✔ | ✔ | ✔ | ✔ | `ruta` del aviso = la dirección abierta (no hace falta anotarla) |
| Listado del módulo | ✔ | ✔ | ✔ | ✔ | `modulo` |
| Ficha del **beneficiario** titular | ✔ | ✔ | ✔ | ✔ | `beneficiario_id` |
| Ficha de la **autorización** | ✔ | ✔ | ✔ | ✔ | `aprovechamiento_id` |
| Ficha del **carnet** | — | ✔ | ✔ | ✔ | `carnet_id` |
| **Recibos** (listado) | ✔ | ✔ | ✔ | ✔ | siempre: cada aprobación emite uno |
| **Panel** (tablero) | ✔ | ✔ | ✔ | ✔ | siempre: cuenta y suma lo aprobado |
| Formularios (crear y editar) | ✗ | ✗ | ✗ | ✗ | **a propósito**: se borraría lo que el funcionario está cargando |
| Reportes, catálogos, seguridad, manual | ✗ | ✗ | ✗ | ✗ | no les afecta |

**A qué toca cada trámite** (`AvisoAprobacion::deQueCuelga()`):

| Trámite | `aprovechamiento_id` | `carnet_id` | `beneficiario_id` |
|---|---|---|---|
| Autorización | ella misma | — | el pescador |
| Carnet | su autorización (null si es de comercializador) | él mismo | el titular |
| Faena | la de su carnet (la faena no la guarda) | su carnet | el pescador |
| Guía | la del **pescador que le vendió** (su «reservado» pasa a «vendido») | el carnet del comercializador | el comercializador |

La ficha del **pescador** que le vendió a una guía no se recarga (solo la del titular): su
autorización sí.

### Cómo se anota una pantalla

```tsx
import { useAlAprobar } from '@/hooks/use-aprobaciones';

export default function VerCarnet({ carnet, ... }) {
    // Él mismo, o una faena o guía suya.
    useAlAprobar((aviso) => aviso.carnet_id === carnet.id);
    ...
}
```

Hoy la usan: `dashboard`, `recibos/index`, los cuatro `index` del ciclo (`aprovechamientos`,
`carnets`, `faenas`, `guias`), `aprovechamientos/ver`, `carnets/ver` y `beneficiarios/ver`.
**Una pantalla nueva que muestre trámites o recibos se anota igual**; si no, se queda vieja
hasta el F5, sin ningún error.

### Los frenos (para no cargar el servidor)

- **Ninguna petición sin aprobación.** La recarga la dispara el aviso de Reverb; no hay reloj.
- **Se juntan:** después de un aviso espera **2 s** (`ESPERA_RECARGA_MS`); si llegan más en ese
  rato (el cron aprobando varios), hace **una sola** recarga.
- **Pestaña oculta:** no recarga. Lo anota y recarga **una vez** al volver a ella.
- **Al cambiar de pantalla** se descarta la recarga pendiente: era de la anterior.
- **Solo la pantalla a la que le toca.** Un funcionario en Reportes o en un formulario no pide nada.

**Lo que aprobó el mismo funcionario:** sin tarjeta, pero **la recarga sí va**, para que sus
otras pestañas queden al día. En la pestaña donde apretó «Verificar pago» eso es una recarga de
más a los 2 s, inofensiva.

## 6. El portal web: «¡Su trámite fue aprobado!»

**Pedido del responsable (03/12/2026):** que el beneficiario que sigue su trámite en el portal
web se entere solo, por Reverb igual que el panel, y con algo en el centro de la pantalla en
vez de un toast. Cubre **cualquier forma de pago** —QR, depósito en Recaudaciones, el que
valida Tesorería— y **cualquier origen** —ventanilla, portal o app—: el aviso sale de la
APROBACIÓN, no del medio de pago.

**Antes** el portal preguntaba cada 60 s (`usePoll` en Inicio y En curso). **Se quitó** (opción A
del responsable): ninguna petición de fondo. Abrir Inicio o En curso sigue disparando la consulta
a SIREB de sus trámites abiertos (`VerificarPagoJob::encolarDe()`, cada uno como mucho cada
2 min), que es lo que aprueba si el webhook no llegó.

### Qué ve el beneficiario

1. El fondo se desenfoca y sube la tarjeta, con un pequeño rebote.
2. El círculo verde se dibuja y el ✓ se traza encima; una onda sale del sello.
3. Salen destellos con los colores de la bandera.
4. **La línea de avance** —la misma de «En curso»: Solicitado → Pago en Recaudaciones →
   Aprobado— llega al final: el último tramo se llena y «Aprobado» salta en verde.
5. «Vale hasta el …» y los botones **Ver mis papeles**, **Descargar el PDF** (si ya se puede) y
   **Seguir aquí**. Cierra también con Esc o tocando afuera.

Toda la escena dura unos 2 s. **Varios aprobados juntos** (el cron): una sola escena,
«¡3 trámites aprobados!», con la lista. Con **«reducir movimiento»** activado en el equipo,
aparece quieta y completa (cada pieza se declara en su estado final; ver el comentario de
`.escena-*` en `app.css`).

### Qué pasa alrededor

| Situación | Pasa |
|---|---|
| Está en **Inicio, En curso, Papeles o Pagos** | Además de la escena, la página se recarga sola a los 1,5 s (varias aprobaciones seguidas, una recarga) |
| Está en un **formulario** (pedir faena o guía, cambiar clave) | Sale la escena, **no se recarga nada**: no pierde lo que estaba cargando |
| Tiene la **ventana del QR** de ese trámite abierta | La ventana se cierra sola (evento `EVENTO_APROBADO` del navegador) y queda la escena. Sin Reverb, la ventana sigue con su «¡Pago recibido!» de siempre |
| La pestaña está **oculta** | El título pasa a «✓ ¡Aprobado! · …»; al volver, vuelve el título, la escena está esperando y recién ahí se recarga |
| El papel aparece en una lista | Brilla con un halo verde (`.brillo-aprobado`) durante los 20 s siguientes al aviso |
| No tiene cuenta del portal (atendido solo en ventanilla) | No se llama a Reverb |

### Quién lo recibe

El **titular del recibo** (`recibos.beneficiario_id`): el pescador en la autorización, el
carnet y la faena; el **comercializador** en la guía. Al pescador que le vendió a una guía no le
llega nada: no es su trámite. Si el beneficiario tuviera más de una cuenta, llega a todas.

### Por qué el canal va por la CUENTA y no por el beneficiario

El id de la cuenta (`auth.user.id`) ya viaja a la página; el del beneficiario no, y no hace falta
exponerlo. Además, el servidor sabe antes de llamar a Reverb si hay alguna cuenta que avisar.

### El otro aviso: «Recaudaciones observó su depósito» (03/12/2026)

Cuando SIREB **rechaza un depósito antes de aprobarlo** (webhook `pago_rechazado`; ver
[SIREB.md](SIREB.md#depósito-observado-el-pago_rechazado-03122026)), el trámite sigue
pendiente y viaja un segundo aviso por los mismos canales, con el nombre `deposito.observado`:

| | Panel (`DepositoObservado`) | Portal web (`DepositoObservadoPortal`) |
|---|---|---|
| Qué se ve | La misma tarjeta, en **ámbar** con un ícono de documento: «Depósito observado por Recaudaciones», N°, titular y «Ver» | Una **ventana sobria** al centro, sin festejo: una boleta que recorre una lupa, «Recaudaciones observó su depósito», el trámite, la línea de avance **detenida en el pago** («!» ámbar) y «Entendido» / «Ver mis trámites en curso» |
| Qué lleva | El mismo armado de `AvisoAprobacion` (`deDepositoObservado()`), con `aprobado_por` null: lo ven todos | Solo `papel` (`ResumenPortal`), ya con `pago_rechazado: true` |
| Recarga | Igual que la aprobación (ficha por `ruta`, `useAlAprobar`) | Igual: Inicio, En curso, Papeles y Pagos |
| Pestaña oculta | — | Título «⚠ Depósito observado · …» |

- Si en la misma tanda llega una aprobación, **gana la escena de aprobado** y el aviso
  observado de ese trámite se descarta (`useAprobacionesPortal`).
- La lupa recorre la boleta tres veces y se queda; con «reducir movimiento», quieta
  (`.escena-lupa` en `app.css`).

## 7. Seguridad

- **Canal privado.** Para escuchar hay que autorizarse en `POST /broadcasting/auth` con la
  sesión. Lo registra `withRouting(channels:)` en `bootstrap/app.php`, con el middleware
  `web`. Al canal `panel`, una cuenta del portal recibe 403. Al canal `portal.{cuenta}`, solo
  entra esa cuenta: otra cuenta del portal y cualquier funcionario reciben 403, y un nombre
  armado a mano (`portal.abc`) también.
- **Lo que viaja** es lo mismo que ve cualquier funcionario en el listado: tipo, N°, titular
  y ruta, más tres ids internos (beneficiario, autorización, carnet) para decidir la recarga. El enlace «Ver» lo decide cada navegador con sus permisos, y la ficha igual exige
  `permiso:` en la ruta.
- **Lo que viaja al portal** es el papel tal como el titular ya lo ve en su lista
  (`ResumenPortal`): tipo, detalle, código, vencimiento, enlaces. Sin ids internos ni quién
  aprobó: `TramiteAprobadoPortal` es un evento aparte justamente para no mandarle el aviso del
  panel, que lleva ids y datos pensados para el funcionario.
- **`REVERB_APP_SECRET` no sale del servidor.** La llave (`REVERB_APP_KEY`) sí va al
  navegador: es pública por diseño.

## 8. Configurarlo

### En local (`composer run dev`)

1. En el `.env`: `BROADCAST_CONNECTION=reverb` y el bloque `REVERB_*` / `VITE_REVERB_*` de
   `.env.example`. Las tres llaves se inventan (texto al azar).
   `REVERB_HOST=127.0.0.1`, `REVERB_PORT=8080`, `REVERB_SCHEME=http`.
2. **Cortar `composer run dev` entero y volver a levantarlo.** Lee el `.env` una vez, y el
   proceso `reverb` aparece solo si Reverb está configurado (`php artisan dev:list`).
3. Vite toma las `VITE_REVERB_*` al arrancar: si se cambian, reiniciar.
4. En local las `VITE_REVERB_*` **pueden** copiar a las de arriba (`"${REVERB_HOST}"`, …):
   el navegador y Reverb están en la misma PC, así que `127.0.0.1:8080` sirve para los dos.
   `REVERB_SERVER_HOST=0.0.0.0` / `REVERB_SERVER_PORT=8080` (o sin ponerlas) no chocan con
   `artisan serve` (8000).

### En Coolify (un solo contenedor)

| Variable | Valor | Tipo en Coolify |
|---|---|---|
| `BROADCAST_CONNECTION` | `reverb` | Normal |
| `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` | Inventadas, las mismas siempre | Normal |
| `REVERB_HOST` / `REVERB_PORT` / `REVERB_SCHEME` | `127.0.0.1` / `8080` / `http` (Laravel le publica adentro del contenedor) | Normal |
| `VITE_REVERB_APP_KEY` | **La misma** que `REVERB_APP_KEY` | **Build Variable** |
| `VITE_REVERB_HOST` | El dominio público, p. ej. `paiche-dev.beni.gob.bo` | **Build Variable** |
| `VITE_REVERB_PORT` / `VITE_REVERB_SCHEME` | `443` / `https` | **Build Variable** |

- **Las `VITE_` se graban en el JavaScript al compilar** (etapa `assets` del Dockerfile).
  Cambiarlas exige **redesplegar**: reiniciar no alcanza.
- **En Coolify las `VITE_` van con el valor escrito, NUNCA `${REVERB_HOST}`** (04/12/2026).
  `REVERB_*` es lo que usa Laravel ADENTRO del contenedor (127.0.0.1:8080); `VITE_REVERB_*` es lo
  que usa el NAVEGADOR del operador, que está afuera: para él `127.0.0.1` es su propia PC.
  Copiadas, el panel intenta conectarse a la PC de cada operador y el aviso no llega nunca.
- **`REVERB_SCHEME` es `http`**, no `https`: adentro del contenedor Reverb escucha sin
  certificado. El `https` va solo en `VITE_REVERB_SCHEME`.

  | | Laravel → Reverb (`REVERB_*`) | Navegador → Reverb (`VITE_REVERB_*`) |
  |---|---|---|
  | Local | `127.0.0.1` / `8080` / `http` | `127.0.0.1` / `8080` / `http` |
  | Coolify | `127.0.0.1` / `8080` / `http` | `paiche-dev.beni.gob.bo` / `443` / `https` |
- No hace falta subdominio ni puerto nuevo: el navegador se conecta a
  `wss://<dominio>/app/<llave>`, Traefik lo pasa al 8000 y nginx a Reverb.
- `REVERB_SERVER_HOST=127.0.0.1` y `REVERB_SERVER_PORT=8080` los fija el Dockerfile: Reverb
  no se ve desde afuera del contenedor. **NO van en las variables de Coolify**: lo que se pone
  ahí pisa al Dockerfile. Con `REVERB_SERVER_PORT=8000` (04/12/2026) Reverb tomó el puerto de
  nginx, el contenedor quedó «Degraded» y el dominio respondía «no available server» (503).
- Sin `REVERB_APP_KEY`, el servicio s6 no arranca Reverb (se queda en espera) y el panel
  funciona igual, sin el aviso.

## 9. Comprobar que anda

1. **El servidor:** en la terminal del contenedor, `ps aux | grep reverb` muestra
   `artisan reverb:start`.
2. **El navegador:** en el panel, F12 → Red → filtro «WS». Tiene que haber una conexión a
   `wss://<dominio>/app/…` con estado 101, y en Mensajes, `pusher:connection_established`
   y la suscripción a `private-panel`.
3. **De punta a punta:** aprobar un trámite desde otra sesión (o pagar en Paititi). La
   tarjeta aparece en menos de un segundo.
4. **El portal:** entrar con la cuenta del titular; en F12 → WS tiene que verse la suscripción
   a `private-portal.<id de la cuenta>`. Al aprobarse su trámite, sale la escena.

| Síntoma | Causa probable |
|---|---|
| «Degraded» y el log se corta en «defining user bundles … deprecated» | Reverb anotado en `s6-rc.d/user/contents.d` (ruta vieja): el contenedor no arranca. Va en `user-bundles.d/user/contents.d` (ver DOCKER-TECNICO) |
| «no available server» (503) y el contenedor «Degraded» | `REVERB_SERVER_PORT`/`REVERB_SERVER_HOST` en Coolify: Reverb se sienta en el 8000 de nginx. Borrarlas y redesplegar |
| No hay conexión WS en F12 | Se compiló sin `VITE_REVERB_APP_KEY`: cargarla como Build Variable y redesplegar |
| WS con error 404 o 502 | Reverb no corre en el contenedor, o nginx no tiene `reverb.conf` |
| Conecta pero `subscription_error` | `/broadcasting/auth` responde 403 (cuenta del portal) o 419 (cookie XSRF): mirar la respuesta en F12 |
| Aprueba pero no llega la tarjeta | `laravel.log`: «Reverb no respondió al anunciar una aprobación». Revisar `REVERB_HOST/PORT/SCHEME` y que `REVERB_APP_KEY/SECRET/ID` sean los mismos que usa el servidor Reverb |

## 10. Pruebas

`tests/Feature/Pagos/AvisoAprobacionTest.php` (8):

- el evento sale al canal `private-panel` con el texto, `aprobado_por` null (webhook o cron) y
  a qué toca: titular, carnet y la autorización de ese carnet (faena);
- la guía avisa a la autorización del **pescador que le vendió** y al carnet del comercializador;
  y al portal, **al comercializador** (la guía es suya);
- al portal del titular: canal `private-portal.{cuenta}`, solo la clave `papel`, el papel ya
  aprobado (`situacion` vigente) y **sin** `id`, `beneficiario_id` ni `aprobado_por`;
- sin cuenta del portal no se anuncia nada;
- con Reverb caído (puerto 1) la aprobación sale igual (fallan los dos anuncios, en su `try`);
- aprobado con «Verificar pago», el evento lleva `aprobado_por` = quien apretó;
- `/broadcasting/auth` al panel: un funcionario entra y una cuenta del portal recibe 403;
- `/broadcasting/auth` al portal: entra su cuenta; otra cuenta, un funcionario y `portal.abc`
  reciben 403.

Se comprobó que fallan rompiendo el `try` de `anunciar()`, el filtro del canal, el
`aprobado_por` de `ConfirmarPagoService` y la autorización de la faena y de la guía; y, del
portal, el filtro de su canal, el corte «sin cuenta» y la llamada a
`TramiteAprobadoPortal::anunciar()`. El `fresh()` del papel es por las dudas: sacarlo no hace
fallar nada hoy.
`tests/Feature/Pagos/DepositoObservadoTest.php` (7) cubre el aviso `deposito.observado`: sale
al panel y al portal del titular, la marca, cuándo deja de valer y la ficha. Se comprobó que
fallan sacando el lanzamiento del job, la comparación de la liquidación, el control de «sigue
abierto» y el freno del QR.

**Las recargas y la escena en el navegador no las ven las pruebas**: se prueban a mano. La escena
se miró en Chromium (celular, computadora, varios trámites y «reducir movimiento») con un
armado temporal sobre Vite, sin errores en la consola; igual la ventana del depósito observado
y la tarjeta ámbar del panel.

**Trampa de las pruebas:** corren con `BROADCAST_CONNECTION=null` (`phpunit.xml`), así que
los canales quedan registrados en ese driver. Para probar Reverb hay que cambiar la
configuración, `Broadcast::forgetDrivers()` y volver a cargar `routes/channels.php` (ver
`conReverb()`). Si no, el canal da 403 aunque esté bien.

**Probado en vivo el 03/12/2026** en la máquina local: un cliente pusher-js se conectó a
Reverb, se autorizó en `private-panel` y recibió el `tramite.aprobado` del recibo 18.
**En el navegador**, el mismo día, el responsable vio la tarjeta en las distintas pantallas
del panel y la ficha del trámite aprobado se actualizó sola. **No probado todavía:** la imagen
Docker (s6 y nginx), porque Docker no estaba encendido. Ver [PENDIENTES.md](../PENDIENTES.md).

## 11. Para sumar otro aviso en vivo

Para que una pantalla nueva se actualice con las aprobaciones, alcanza con `useAlAprobar`
(sección 5). Para un aviso de otro tipo:

1. Un evento nuevo en `app/Events/` con `ShouldBroadcastNow`, en `private-panel`,
   `private-portal.{cuenta}` (u otro canal en `routes/channels.php`), disparado **después del
   commit** y dentro de un `try`.
2. Escucharlo en un hook con `echo().private('panel').listen('.<nombre>', …)`. Al portal **no**
   se le manda un evento del panel: lleva ids y datos para el funcionario.
3. Si el aviso no se puede perder, Reverb solo no alcanza: hace falta un respaldo (ver la
   sección 4 y el historial de git).
