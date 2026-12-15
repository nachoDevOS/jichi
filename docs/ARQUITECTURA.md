# Arquitectura de El Pescador

> **Reescrito el 27/09/2026 sobre el núcleo del 18/09/2026; al día con el código
> el 03/10/2026.** El modelo
> anterior —`rubros`, `tramites`, `faenas`, `guias`, el recibo armado al vuelo—
> ya no existe; si hace falta leerlo, está en el historial de git.
>
> **Este archivo reemplaza a leer el código.** Si venís a entender el sistema,
> leé esto y [MAPA-ARCHIVOS.md](MAPA-ARCHIVOS.md) antes de abrir un solo `.php`.

| Para | Leé |
| --- | --- |
| **Qué** tiene que hacer el sistema (manda sobre el código) | [REGLAS-NEGOCIO.md](REGLAS-NEGOCIO.md) |
| **Cómo** está construido, en general | este archivo |
| Las tablas, columna por columna, y el porqué | [MER.md](MER.md) |
| Un módulo en detalle | [modulos/](modulos/) |

Sistema de credenciales y permisos de pesca del Gobierno Autónomo Departamental
del Beni (SEDAG). **Laravel 13 · PHP 8.3 · Inertia 2 · React 19 · TypeScript ·
Tailwind 4 · PostgreSQL 18** (corre también en SQLite).

| Dato | Valor |
| --- | --- |
| Líneas de código | ~37.000 (`app/` + `resources/js/`) |
| Pruebas | 224 (26/11/2026; 29 de la guía el 13/10/2026), con SIREB simulado: `php artisan test`. Las 92 del 12/10 se perdieron sin commitear (ver §9) |
| Idioma del código | Español, sin excepciones salvo `components/ui/` |
| Pendiente | Configuración (en gris en el menú) |

---

## 1. El dominio: dos ramas que salen de la misma persona

Todo nace en el **beneficiario**, registrado una sola vez por su C.I. De ahí
salen **dos ramas**, según la actividad:

```
                              BENEFICIARIO
                  pescador ┌──────┴──────┐ comercializador
                           ▼             ▼
   AUTORIZACIÓN DE PESCA PARA            CARNET (comercializador)
   APROVECHAMIENTO PESQUERO                    │  sin autorización
   (la bolsa madre: un cupo en kg)             ▼
                 │                       GUÍA ÚNICA DE TRANSPORTE
                 ▼                       (una por traslado, 5 días)
        CARNET (pescador)                      ├──< detalle por especie
                 │                             └──▶ pescado de: autorización
                 ▼                                  del pescador → DESCUENTA
        PERMISO DE FAENA                            sus kilos_disponibles
        (una por salida, 30 días;
         sale con los kilos_disponibles de ese día;
         no descuenta)

   Los cuatro —autorización, carnet, faena y guía— se PAGAN EN SIREB; al
   confirmarse el pago quedan aprobados y se entrega el RECIBO.
```

| Rama | Documento anual | Permiso de cada día | Controla kilos |
| --- | --- | --- | --- |
| **Pescador** | Autorización de Pesca para Aprovechamiento Pesquero + carnet de pescador | Permiso de faena | No: cada faena sale con `kilos_disponibles`, fijo (12/10/2026) |
| **Comercializador** | Carnet de comercializador | Guía única de transporte | No |

**EL CARNET ES LA LLAVE ANUAL; CON ÉL SOLO NO SE SALE A TRABAJAR.** Lo que
autoriza el trabajo de cada día son la faena y la guía, y se emiten muchas por
gestión.

Qué emite cada carnet lo dice **`carnets.tipo_actor`** (`TipoActor::emiteFaenas()`
/ `emiteGuias()`) y el nombre impreso (`nombreCarnet()`). Ya no hay catálogo de
tipos de carnet (12/10/2026): el precio es la tarifa que la unidad definió para su actividad en Aranceles › Carnet › Definir tarifas (`arancel_tarifas`, por id de SIREB: un cambio de nombre allá no la afecta; 13/10/2026): ventanilla elige solo la actividad.

### Las reglas que ordenan todo

- **Una Autorización de Pesca para Aprovechamiento Pesquero a la vez por
  persona**: la que está pendiente o aprobada, en fecha, ocupa el lugar. Lo
  libera pasar su fecha, agotarse o ser revocada.
- **Un carnet vigente por actividad**. Para reponer uno perdido se revoca y se
  emite otro con la misma autorización.
- **El pescador no saca carnet sin autorización APROBADA (pagada y en fecha);
  el comercializador nunca lleva una.** (26/10/2026: antes alcanzaba una pendiente.)

El detalle, con ejemplos, está en [REGLAS-NEGOCIO.md](REGLAS-NEGOCIO.md).

---

## 2. El circuito, igual para los cuatro documentos

```
            ┌─(SIREB: liquidación «pagada»)──▶ APROBADO ──▶ revocado
PENDIENTE ──┤                                     └── al aprobar sale el RECIBO
(borrador)  └─(SIREB: «vencida»)──▶ sigue PENDIENTE (08/10/2026; antes NO PAGADO)
   └──[corregir / eliminar: consulta SIREB y anula la liquidación]
```

*(02/10/2026: ya no hay `en_revision`, ni firma, ni tabla `pagos`. 03/10/2026: ya
no hay `vencido`. 08/10/2026: tampoco `no_pagado`, ni `completado` en la faena.)*

| Estado | Editar | Eliminar | Cargar pago | Verificar pago |
| --- | :-: | :-: | :-: | :-: |
| **Pendiente**, sin pago en SIREB | ✔ | ✔ | ✔ | ✔ |
| **Pendiente**, con pago en revisión | ✘ (*) | ✘ | ✘ | ✔ |
| **Aprobado** | ✘ | ✘ | ✘ | ✘ |

(*) La autorización se corrige igual —solo la embarcación, sin tocar el cobro—;
carnet, faena y guía no, si la corrección cambia lo que se cobra.

- **Pendiente es un borrador**: se corrige y, si sobra, se elimina con motivo.
  **Antes de eliminar se consulta la liquidación en SIREB**: solo se elimina si
  no tiene ningún pago cargado. Con un pago en revisión no se borra; con el pago
  validado, en vez de borrar **se aprueba** en ese momento.
- **Pagado en SIREB = aprobado.** `ConfirmarPagoService` lo aprueba y emite el
  recibo cuando SIREB da la liquidación por `pagada`. Recién aprobado el
  documento vale, se imprime y escribe sus fechas de vigencia.
- **Dos plazos que no se mezclan.** El de **pago** lo pone SIREB
  (`plazo_pago_dias`, 5 días): si la liquidación vence, el trámite **sigue
  pendiente** (08/10/2026) y se elimina a mano si ya no corresponde. La **vigencia** del trámite
  (autorización, carnets —pescador y comercializador por separado, 13/10/2026—, faena y guía configurable en Administración › Vigencias (`App\Support\Vigencia`, 12/10/2026); de inicio
  31/12, 30 y 5 días) **no es un estado**: un
  aprobado sigue `aprobado` y si vale hoy lo dicen sus fechas (`estaVigente()`).
- **Revocar** (los cuatro trámites) es de supervisión, con motivo, y no se
  revierte. Revocar la autorización deja **sin efecto** a sus carnets y faenas
  sin reescribirlos: su vigencia mira al padre.
- La **guía** además se **anula**; no se registra su llegada: vence a los 5 días. La
  **autorización** además se **agota** cuando lo consumido llega al total.

El circuito lo dicen los enums (`EstadoAprovechamiento`, `EstadoCarnet`,
`EstadoFaena`, `EstadoGuia`) con `permiteEdicion()`, `permiteEliminacion()`,
`estaAbierto()`… Lo aplican `Emitir*Service` / `OtorgarCupoService` (crear,
corregir, eliminar, revocar), `Revisar*Service::aprobar()` (las reglas propias
de cada documento al aprobarse) y `ConfirmarPagoService` (pregunta a SIREB).

### El cobro: en SIREB

Cada documento registra su **liquidación** en SIREB al crearse (trait
`LiquidableSireb`, columnas `sireb_*`, `LiquidarSirebService`; la
`Idempotency-Key` se guarda antes de llamar). El titular paga y el pago se carga
en SIREB —allá, o desde la ficha de El Pescador con **«Cargar pago»** (N° de
transacción, banco, fecha y el comprobante obligatorio desde el 03/12/2026), si la
liquidación está pendiente y sin pago, o vencida con un depósito de hasta su vencimiento—. El
encargado de SIREB lo valida. El Pescador pregunta con `GET /liquidaciones/{id}` —botón
«Verificar pago» y `pescador:verificar-pagos` cada 10 minutos—: `pagada` → aprueba;
`vencida` → sigue pendiente, con aviso. La ficha muestra el pago informado («Por
validar» / «Validado»). Ver [modulos/SIREB.md](modulos/SIREB.md).

**Pago por QR** (23/11/2026): el QR lo **genera SIREB** (`POST /liquidaciones/{id}/qr`)
y El Pescador lo muestra tal cual, real o de prueba; sin pasarela (hoy Paititi responde
`503`), se paga por depósito. Un QR pagado queda `pagada` sin validación manual, y
El Pescador se entera por la ventana abierta, por el **webhook firmado de SIREB**
(`/api/sireb/eventos`) o por el comando. Cambiar de pasarela es cosa de SIREB: en El Pescador
no se toca nada. Ver [modulos/PAGO-QR.md](modulos/PAGO-QR.md).

**Pago observado** (02/12/2026): si Tesorería observa en SIREB un pago ya confirmado, el
trámite **sigue aprobado** y solo el panel lo avisa —ficha y tablero, sin botones—; cuando
SIREB lo vuelve a dar por pagado queda «regularizado». No hay recibo nuevo, y el portal y la
app no lo muestran. Lo detectan el webhook y `pescador:revisar-pagos-observados` (06:00). Ver
[modulos/SIREB.md](modulos/SIREB.md#pago-observado-por-tesorería-02122026).

**Depósito observado** (03/12/2026): si SIREB rechaza un depósito ANTES de aprobarlo
(`pago_rechazado`), el trámite **sigue pendiente**. Como la consulta ya no ve ese pago, El Pescador
guarda el aviso del webhook (`sireb_envio.rechazo`), lo avisa en vivo al panel y al portal, y el
portal y la app explican que Recaudaciones lo revisa de nuevo en vez de ofrecer pagar otra vez.
Ver [modulos/SIREB.md](modulos/SIREB.md#depósito-observado-el-pago_rechazado-03122026).

**Aviso de aprobación en vivo** (03/12/2026): cuando `ConfirmarPagoService` aprueba y emite el
recibo, el evento `TramiteAprobado` sale por **Reverb** (WebSockets) al canal privado `panel`, y
todos los funcionarios con el panel abierto ven una tarjeta verde con «Ver», y **la pantalla
abierta se recarga sola si el trámite le toca** (ficha, listado, titular, autorización, carnet,
recibos, tablero; los formularios no). **Al portal web del titular** sale además
`TramiteAprobadoPortal`, al canal de su cuenta (`portal.{cuenta}`): la escena «¡Su trámite fue
aprobado!» en el centro y la recarga de Inicio, En curso, Papeles y Pagos. **Solo por Reverb**:
sin consulta periódica de respaldo en ningún lado (el refresco de 60 s del portal también se
quitó), a pedido del responsable; con Reverb caído se pierde el aviso, nunca la aprobación. Ver
[modulos/TIEMPO-REAL.md](modulos/TIEMPO-REAL.md).

**El recibo** es una tabla (`recibos`), uno por documento (`recibible`), con
correlativo continuo `000001` que Contabilidad audita por huecos. Se emite al
aprobar y congela monto, concepto y el pago de SIREB (N° de transacción, banco,
fecha del depósito). Un pago QR guarda su transacción y «Pago por QR».
Ver [modulos/RECIBOS.md](modulos/RECIBOS.md).

### La verificación pública

Los cinco documentos que se entregan —autorización, carnet, faena, guía y
recibo— tienen un **código de 16 caracteres** al azar en la tabla polimórfica
`codigos`, único global. Al emitir el PDF, `QrVerificacion` usa `APP_URL` y
`/{trámite}/verificar?code=<liquidación>` (15/12/2026). Los dos códigos van en
mayúsculas y sin guiones. El recibo lleva su propio código y la liquidación de
`recibible`, el documento pagado. El recibo digital usa la misma dirección.

`VerificacionController` busca el trámite de 16 caracteres del camino. En esta
ruta exige que `code` tenga 11 caracteres alfanuméricos y coincida con
`sireb_codigo_publico` al quitar guiones y pasar a mayúsculas. Si falta en el
enlace o en el documento, o si difiere, la respuesta es la de un código
inexistente. El acta muestra tipo, titular, cédula enmascarada, estado,
vigencia y «Liquidación SIREB» con guiones cuando existe.

Sin liquidación se imprime `/verificar?code=<trámite>`. Esa dirección y
`/verificar/<trámite>` siguen funcionando para los papeles ya entregados.
El panel, el portal y el formulario público extraen el trámite de las tres
formas. Solo la [API de autorizaciones](api/portal.md#get-autorizacionescodigo--el-pescador-que-le-vendió)
admite la liquidación vigente sola para la app instalada, que todavía lee `code`.
Ver [QR y medidas de impresión](modulos/CARNETS.md#5-el-qr-de-verificación-del-frente-y-del-dorso).

El código **no reemplaza** a los correlativos —la columna `nro` de autorización,
carnet, faena y guía, y `numero_recibo`; todos de seis dígitos—: el correlativo es consecutivo para auditar
huecos; el código es imposible de adivinar para que nadie recorra el padrón.

---

## 3. El modelo de datos

El esquema completo, con el porqué de cada columna e índice, está en
[MER.md](MER.md). En una tabla:

| Tabla | Qué guarda | Lo que no es obvio |
| --- | --- | --- |
| `beneficiarios` | La persona | C.I. único con índice **parcial** (`WHERE deleted_at IS NULL`). Columnas en camelCase desde `primerNombre` |
| `aprovechamientos_pesq` | La bolsa madre, en kg | `nro` correlativo propio (no el id). Copia de la tarifa de SIREB la etiqueta (`escala`) y el `rango_hasta` (`volumen_total_kg`: los kilos que imprimen la autorización, el recibo y el carnet). `kilos_disponibles` fijo: con eso sale cada faena, que no descuenta (12/10/2026). Columnas `sireb_*` de su liquidación, igual que carnet, faena y guía |
| `carnets` | La credencial anual | `tipo_actor` decide qué emite. El de pescador lleva `aprovechamiento_id`; el de comercializador, NULL |
| `permisos_faena` | Una salida de pesca | Cuelga **solo** del carnet; llega a la autorización por `hasManyThrough` |
| `guias_movimiento` | Un traslado | Cuelga solo del carnet; copia la asociación porque va impresa |
| `guia_detalles` | El cuadro D, una fila por especie | La única FK CASCADE del dominio. El producto es una tarifa de SIREB (`sireb_tarifa_id`) y su etiqueta se copia en `especie` |
| `recibos` | El comprobante, uno por documento pagado | Polimórfico (`recibible`); correlativo continuo; monto, concepto y boleta de SIREB congelados |
| `codigos` | La llave pública de los cinco documentos | Polimórfica; único completo, un código impreso queda quemado |
| `asociaciones`, `aranceles_sireb`, `arancel_tarifas`, `departamentos` | Catálogos | Los edita la unidad desde el panel. **`aranceles_sireb` es el único catálogo de precios** (12/10/2026): una fila por trámite con **solo el servicio de SIREB**; ventanilla elige la tarifa al emitir en la autorización y la guía; el carnet (una por actividad) y la faena la tienen definida en `arancel_tarifas`. La unidad registra aranceles propios, con nombre y sus tarifas definidas (etiqueta + tarifa de SIREB). La escala y los productos de la guía no son tablas: son las tarifas de esos servicios |

Infraestructura: `auditorias` (trait `Auditable`), `accesos`, `configuraciones`,
`correlativos` y las tablas de `spatie/laravel-permission`.

### Decisiones de esquema que sorprenden

- **Nada del dominio se borra de verdad**: todas las tablas tienen
  `softDeletes()`. Un índice único que la baja deba liberar es parcial; uno de
  papel entregado queda quemado. Tabulado en [MER.md](MER.md).
- **Lo que descuenta el cupo es la GUÍA, no la faena** (13/10/2026). La guía
  declara de qué autorización sale el pescado (`guias_movimiento.aprovechamiento_id`,
  aprobada y en fecha, y el pescador con al menos una faena PAGADA —aunque vencida o
  revocada—, 04/12/2026) y su total baja `kilos_disponibles` **al registrarse**, con
  la autorización bloqueada; si no alcanza, se frena. Eliminar una pendiente lo
  devuelve; revocar, no. La faena copia los disponibles de ese día y no descuenta.
  Ver [modulos/GUIA-DESCUENTA-CUPO.md](modulos/GUIA-DESCUENTA-CUPO.md).
- **La faena y la guía cuelgan solo del carnet** (el de quien la saca). La guía
  tiene además `aprovechamiento_id`, pero es OTRA persona: el pescador que vendió.
- **El código de un documento no es una columna suya**: vive en `codigos`. Se
  lee con `codigo_legible` y necesita `with('codigo')` para no hacer N+1.
- **Cada trámite guarda desde dónde se registró** (26/11/2026): `origen_tramite`
  (`ventanilla`, `portal_web` o `app`) en las cuatro tablas, justo antes de
  `created_at`, sin default. Ver §4.8 y [MER.md](MER.md#41-origen-del-trámite-26112026).

---

## 4. Las decisiones que explican el resto

### 4.1 Las reglas viven en `app/Services/`, nunca en el controlador

El mismo caso de uso lo necesitan el formulario y un comando de consola.
Escrito en el controlador, el otro lo copia y la copia se queda vieja. El controlador traduce HTTP, llama al servicio y convierte el
resultado —o la excepción del dominio: `CarnetInvalidoException`,
`CupoInvalidoException`, `PermisoOperativoException`, `CuentaPortalException`, y
`SirebException` cuando SIREB frena— en un redirect.

| Servicio | Qué hace |
| --- | --- |
| `OtorgarCupoService` | Otorgar, corregir (solo la embarcación) y eliminar la autorización |
| `CargarPagoService` | Cargar en SIREB el pago de un trámite (N° de transacción, banco, fecha y comprobante en multipart), si la liquidación está pendiente y sin pago, o vencida con un depósito hecho a tiempo |
| `RevisarCupoService` | Aprobar y **revocar** la autorización (sin cascada: ver REGLAS-NEGOCIO, Regla 5) |
| `EmitirCarnetService` | Emitir, corregir, eliminar, revocar y reponer el carnet |
| `RevisarCarnetService` | Aprobar el carnet (número de registro, vigencia) |
| `EmitirFaenaService` / `RevisarFaenaService` | Lo mismo para la faena; controla los kilos libres |
| `EmitirGuiaService` / `RevisarGuiaService` | Lo mismo para la guía; las dos con revocar |
| `LiquidarSirebService` | La liquidación en SIREB: preparar, enviar y anular |
| `ConfirmarPagoService` | Pregunta a SIREB: pagado → aprueba y emite el recibo; vencido → solo avisa, sigue pendiente. Guarda el pago informado |
| `RenovarLiquidacionService` | «Generar nueva liquidación»: la vencida sin pago pasa a `sireb_historial` y se pide otra con la tarifa vigente del catálogo (08/10/2026) |
| `CorrelativoService` | Los números correlativos, con la fila del contador bloqueada |
| `CodigoService` | El código de 16 caracteres |

### 4.2 Los enums son la única fuente de verdad

Estados, tipos, roles, permisos y **transiciones** viven en `app/Enums/`. El
flujo es siempre el mismo:

```
enum  ──▶  servicio pregunta  ──▶  controlador manda  ──▶  React recibe `puede_*`
```

React **nunca** recalcula una regla: la ficha recibe `puede_editarse`,
`puede_eliminarse`, `puede_verificar_pago`, `puede_cargar_pago`… ya resueltos. Un `if ($x->estado === …)`
suelto en un controlador es la señal de que la regla se está duplicando.

Los enums van en columnas `string`, nunca tipos ENUM de PostgreSQL: agregar un
estado no exige `ALTER TYPE`. **Pero agregar un estado rompe cosas que no se
ven**: los scopes y los helpers que enumeran estados lo dejan afuera en
silencio. La lista de lugares a revisar está en «Trampas conocidas» de
[CLAUDE.md](../CLAUDE.md).

### 4.3 La concurrencia se resuelve en tres capas

| Capa | Qué hace | Ejemplo |
| --- | --- | --- |
| 1. Bloqueo | `lockForUpdate()` sobre la fila que contiene el recurso escaso | El beneficiario al emitir un carnet; la autorización al emitir o aprobar una faena; el contador del correlativo |
| 2. Recomprobación | La regla corre **otra vez** dentro de la transacción | El estado del documento, los kilos libres |
| 3. Índice único | La base rechaza el duplicado pase lo que pase | `codigos.codigo`, `sireb_idempotency_key`, los números correlativos |

> **Trampa:** releer con `lockForUpdate()` devuelve **otra instancia**. Se
> escribe sobre la copia bloqueada y se devuelve `$modelo->refresh()` —la
> original—, o quien llamó se queda con el estado viejo en memoria.

### 4.4 El disco no participa de la transacción

Un rollback borra filas pero no archivos. Por eso los adjuntos —la cédula y el
aval del carnet— se **suben antes** de abrir la
transacción, y el `catch` los borra si algo falla. Al borrar, al revés: primero
la transacción, después los archivos.

### 4.5 Todo archivo pasa por `StorageController::file()`

Es el **único** lugar que escribe en disco: tope de **`PESCADOR_ARCHIVO_MAX_MB`** (3 MB por defecto), nombre aleatorio
(el del usuario no se conserva nunca) y el disco que corresponde, local o s3. El
comprobante del pago manual pasa otro tope (`maxKb:`, 5 MB por `.env`, el de SIREB).
Nunca `->store()`, `->storeAs()` ni `Storage::put()` en otra clase. Para armar un
enlace se pasa siempre por `Archivos::url()`.

### 4.6 Lo que se entregó, se congela

Algo que ya salió del mostrador no puede cambiar retroactivamente, así que se
copia en vez de leerse por relación:

| Dónde | Qué congela |
| --- | --- |
| `permisos_faena.monto` | El arancel del día en que se emitió |
| `guias_movimiento.monto`, `guia_detalles.precio_kg` | El total del cuadro D y la tasa de cada producto al emitir (con el descuento de piscicultura) |
| `recibos.monto_total`, `concepto`, `numero_boleta` (N° de transacción), `entidad_bancaria`, `fecha_pago` | Lo que dice el papel entregado, con el pago tal como lo validó SIREB |
| `documentos_emitidos` (23/10/2026) | **El PDF entero** de cada documento y recibo, guardado al aprobarse: reimprimir entrega ese archivo. Ver [modulos/DOCUMENTOS-EMITIDOS.md](modulos/DOCUMENTOS-EMITIDOS.md) |
| `guias_movimiento.asociacion_id` | El aval impreso en la guía |
| `guias_movimiento.{origen,destino}_{departamento,provincia,municipio,localidad}` | *(05/12/2026)* Los nombres de Territorio de la ruta, copiados al registrar junto a sus ids: renombrar una localidad no cambia una guía entregada (`CadenaTerritorial::nombres()`) |
| `aprovechamientos_pesq.escala`, `volumen_total_kg` | Lo que se otorgó, aunque la tarifa cambie en SIREB |
| `aprovechamientos_pesq.monto`, `sireb_tarifa_id` | El precio que dio SIREB al otorgar, solo si la tarifa está activa (ver [modulos/SIREB.md](modulos/SIREB.md#validación-de-la-tarifa-al-emitir)) |
| `carnets.monto`, `permisos_faena.monto`, `guia_detalles.precio_kg` (+ `sireb_tarifa_id`) | El precio de SIREB al emitir (30/09/2026), solo si la tarifa y el servicio están activos (02/10/2026) |

> **Lo que NO está congelado:** el titular del recibo se lee del padrón al
> imprimir: corregir un apellido cambia la reimpresión. Ver [MER.md](MER.md),
> tabla `recibos`. (Hasta el 30/09/2026 el arancel del carnet se leía en vivo
> del catálogo; hoy se congela al emitir.)

### 4.7 Panel, público y portal no se mezclan

| | Panel (funcionarios) | Público (sin sesión) | Portal (beneficiario) |
| --- | --- | --- | --- |
| Rutas | `routes/panel.php`, prefijo `/panel` | `routes/publico.php` | `routes/portal.php`, prefijo `/mi-cuenta` |
| Controladores | `Http/Controllers/Panel/` | `Http/Controllers/Publico/` | `Http/Controllers/Portal/` |
| Pantallas | `pages/panel/` | `pages/publico/` (`inicio`, `verificar`) | `pages/portal/` |
| Componentes | `components/panel/` | `components/publico/` | `components/portal/` |

El **portal** (28/09/2026) es de solo lectura: el beneficiario entra con su C.I.
y consulta sus papeles y pagos. Su cuenta es una fila de `users` con
`beneficiario_id`, y eso la deja fuera del panel. Ver
[modulos/PORTAL.md](modulos/PORTAL.md).

La mitad pública tiene dos pantallas: la **portada** (`/`), cuyo texto sale de
`configuraciones`, y la [verificación](#la-verificación-pública) por código o QR. No puede
exponer datos personales completos ni ids internos: ver
`VerificacionController::datosPublicos()`.

---

### 4.8 Desde dónde se registró cada trámite *(26/11/2026)*

Los cuatro trámites guardan **`origen_tramite`** (enum `OrigenTramite`). Lo pone el
**controlador de la entrada**, que es el único que lo sabe; el servicio lo recibe como
parámetro obligatorio y lo escribe en el `create()`:

```
Panel\*Controller          ── OrigenTramite::Ventanilla ──▶ OtorgarCupoService / Emitir*Service
Portal\{Faena,Guia}Controller ── OrigenTramite::PortalWeb ──▶ PedirFaenaService / PedirGuiaService ──▶ Emitir*Service
ApiApp\{Faena,Guia}Controller ── OrigenTramite::App ───────▶ (los mismos Pedir*Service)
```

| Trámite | Ventanilla SEDAG | Portal web | App BeniDigital |
| --- | :-: | :-: | :-: |
| Autorización de pesca | ✔ | — | — |
| Carnet (pescador y comercializador) | ✔ | — | — |
| Permiso de faena | ✔ | ✔ | ✔ |
| Guía de transporte | ✔ | ✔ | ✔ |

**Dónde se ve:** en la ficha y el listado de los cuatro módulos del panel («Registrado
desde», componente `OrigenRegistro` de `components/panel/comunes/ficha.tsx`), en
Reportes (columna y filtro «Origen», también en Excel y PDF), en el portal web («En
curso» y «Mis papeles») y en el JSON de la app (`origen_tramite` y
`origen_tramite_etiqueta` en cada trámite, vía `ResumenPortal`). La app BeniDigital no
necesitó cambios. Detalle en [MER.md](MER.md#41-origen-del-trámite-26112026).

## 5. Cómo viaja una petición

No hay API REST para las pantallas: no se escribe `fetch()` ni `axios`. La única
API es la de la **app BeniDigital** (`routes/api-app.php`, `/api/v1/portal`, token de
Sanctum): la cuenta del portal desde el celular, para pedir faena y guía y pagarlas por QR.
Todo lo suyo vive en carpetas `ApiApp/`. Contrato y carpetas: [api/README.md](api/README.md).

```
1. Navegador      GET /panel/faenas
2. routes/panel.php    elige el controlador y exige el permiso
3. Controlador         consulta con Eloquent
4. Inertia::render('panel/faenas/index', [...datos...])
5. React recibe los datos como PROPS de pages/panel/faenas/index.tsx
```

De vuelta, React usa `useForm().post()` / `router.patch()`; el controlador
responde con un `redirect()`, nunca con JSON. Las props compartidas
(`HandleInertiaRequests::share()`) son `auth`, `institucion`, `archivos`,
`flash`, `ziggy`, `apariencia` y `entorno`: una prop de página con uno de esos nombres la
tapa sin avisar.

---

## 6. Seguridad

**Los permisos se declaran en las rutas** con el middleware `permiso:`. Esconder
un botón con `usePermisos()` es solo comodidad; siempre van los dos.

**El catálogo es `RolSistema::CATALOGO`** (05/10/2026): módulo → nombre, sección del
menú y acciones, en el orden del menú y del trámite. Es la única fuente: de ahí salen la lista
completa, los nombres y las secciones del formulario de roles. 62 permisos:

| Sección | Módulo | Acciones |
| --- | --- | --- |
| General | Panel | ver |
| Ventanilla | Beneficiarios | ver, crear, editar, portal, eliminar |
| Ventanilla | Autorizaciones, faenas, guías | ver, crear, editar, verificar-pago, cargar-pago, renovar-liquidacion, imprimir, eliminar, revocar |
| Ventanilla | Carnets | lo mismo (reponer va con `crear`) |
| Pagos | Recibos | ver, imprimir |
| Parámetros | Asociaciones | ver, crear, editar |
| Catálogos | Catálogos › Aranceles | ver, crear, editar |
| Administración | Reportes · Auditoría · Configuración | ver, exportar · ver · ver, editar |
| Seguridad | Usuarios · Roles | ver, crear, editar · ver, crear, editar, eliminar |

**Un permiso por acción real**: si la pantalla tiene listar, crear y editar, son `ver`,
`crear` y `editar`. Las rutas que comparten ambos formularios aceptan cualquiera
de esos dos permisos.

**Seguridad › Usuarios** (`/panel/seguridad/usuarios`, `usuarios.ver`, 05/10/2026): todas
las cuentas —funcionarios primero, con su rol; después los beneficiarios, con rol
«Beneficiario»—, con estado, último ingreso y desde cuándo, filtros por tipo y estado, y
búsqueda por nombre, C.I. o correo. Al beneficiario se le da, resetea y
desactiva el acceso en su ficha (`beneficiarios.portal`). El estado (activa, clave temporal,
desactivada) no es columna: sale de `activo` y `debe_cambiar_password` en
`UsuarioController`.

El alta (`usuarios.crear`) y la edición (`usuarios.editar`) permiten asignar un rol.
Con Ibare activo, ambos formularios buscan por nombre o cédula en
[MAMORE](modulos/MAMORE.md), sin modo de prueba. El servidor cruza personas y
contratos por id porque la cédula puede repetirse. La selección completa el
nombre editable y `users.mamore_id`, obligatorio y único. Si faltan datos de
contrato se puede elegir igual. Si falla la búsqueda de personas se ingresa
el id a mano. [Ibare](modulos/IBARE.md) controla el ingreso.

`RolPermisoSeeder` borra de la base el permiso que sale del enum, y con él su asignación en
los roles armados desde el panel.

**Seguridad › Roles** (`/panel/seguridad/roles`, `roles.*`): la unidad crea, edita
y elimina roles; la lista dice cuántos permisos y usuarios tiene cada uno, y los permisos
se marcan módulo por módulo al crear o editar.
**Los permisos son código** (`RolSistema`, atados a las rutas); **los roles, datos**.
`administrador` es la excepción: lo siembra `RolPermisoSeeder` con todos y el panel no lo
toca. Las reglas están en `GestionarRolService`: el rol del sistema no se modifica, un rol
con usuarios no se borra, el nombre no repite a otro ni a uno del sistema (sin distinguir
mayúsculas). `roles` es tabla de Spatie, sin `SoftDeletes`: la baja es real y lo que tenía
queda en el motivo de la auditoría; los cambios de permisos se anotan a mano
(`syncPermissions` no dispara eventos). Una acción nueva necesita además su nombre en
`RolSistema::ACCIONES`, o la pantalla muestra la clave cruda.

> Aprobar no es de nadie: lo decide el pago validado en SIREB. Los demás perfiles
> (ventanilla, supervisión) se arman en Seguridad › Roles y se asignan en Usuarios.

**Lo que un rol a medida necesita para no chocar con un 403** (auditoría del 05/10/2026):

- **Toda acción arrastra el `ver` de su módulo** (`RolSistema::requiere()`): al terminar se
  vuelve a la ficha. Lo completa `GestionarRolService` al guardar y el formulario lo
  marca en cadena.
- **Reponer un carnet no tiene permiso propio**: va con `carnets.crear` (decidido el
  05/10/2026). Ojo: reponer **revoca** el carnet actual, así que quien registra carnets
  puede, por esta vía, dejar sin efecto uno sin tener `carnets.revocar`.
- **Al entrar se va a la primera pantalla que el rol puede ver** (`User::rutaInicio()`), no
  al tablero. Una cuenta sin ningún permiso no entra: el login le dice que pida un rol.
- **El buscador de beneficiarios** lo abre `beneficiarios.ver` o cualquier `*.crear` de los
  cuatro trámites: emitir exige elegir a la persona.
- **Los enlaces entre módulos** de las fichas (titular, carnet, autorización, faenas, guías) y
  el «Inicio» de las migas preguntan el permiso: sin él queda el texto
  (`EnlacePermitido`) o el botón no aparece. En el tablero, los pendientes y los avisos
  muestran el número igual, pero el enlace al listado llega `null` si el rol no ve ese
  módulo (`DashboardController::siPuedeVer()`).
- **Eliminar** se ofrece solo con el trámite `pendiente` y sin pago informado en la última
  consulta (`sinPagoInformado()`); el servicio igual vuelve a preguntar a SIREB antes de borrar.

**Login:** con `IBARE_ACTIVO=true` se entra con la cuenta del GAD por OAuth2
(Ibare) y el login por correo queda solo para administradores. Ver
[modulos/IBARE.md](modulos/IBARE.md).

**Los pasos del circuito son PATCH o POST, nunca GET**: un verbo de lectura que
escribe se dispara con solo precargar el enlace. Cada paso tiene su ruta y su
permiso.

**La verificación pública** tiene `throttle:60,1` en la consulta y
`throttle:20,1` en el formulario, contra la fuerza bruta de códigos.

---

## 7. PostgreSQL y SQLite

- **SQL específico de motor** va en `app/Support/Sql.php`.
- **Scopes con `qualifyColumn()`**: `aprovechamientos_pesq`, `carnets`,
  `permisos_faena` y `guias_movimiento` tienen todas una columna `estado`, y las
  consultas las cruzan con `join`.
- **camelCase obliga a entrecomillar** en SQL escrito a mano:
  `SELECT "primerNombre"`. Ver `Beneficiario::SQL_NOMBRE`.

---

## 8. Módulos

| Módulo | Estado | Entrada principal | Detalle |
| --- | --- | --- | --- |
| Acceso y bitácora | ✅ | `Auth/`, Ibare | [modulos/IBARE.md](modulos/IBARE.md) |
| Seguridad › Usuarios | ✅ | `UsuarioController`, `MamoreClient` | [modulos/MAMORE.md](modulos/MAMORE.md) |
| Panel principal | ✅ | `DashboardController` | — |
| **Beneficiarios** | ✅ — **la plantilla a copiar** | `BeneficiarioController` | — |
| Autorización de Pesca para Aprovechamiento Pesquero | ✅ | `AprovechamientoController`, `OtorgarCupoService`, `RevisarCupoService` | [REGLAS-NEGOCIO.md](REGLAS-NEGOCIO.md), paso 2 |
| Carnets | ✅ | `CarnetController`, `EmitirCarnetService` | [modulos/CARNETS.md](modulos/CARNETS.md) |
| Faenas y guías | ✅ | `FaenaController`, `GuiaController` | [modulos/PERMISOS-OPERATIVOS.md](modulos/PERMISOS-OPERATIVOS.md) |
| Cobro en SIREB y recibos | ✅ | `ConfirmarPagoService`, `LiquidarSirebService`, `ReciboController` | [modulos/SIREB.md](modulos/SIREB.md), [modulos/RECIBOS.md](modulos/RECIBOS.md) |
| Catálogos | ✅ | `AsociacionController`, `ArancelSirebController`, `TarifarioSireb` | [modulos/SIREB.md](modulos/SIREB.md) |
| Verificación pública | ✅ | `VerificacionController` | [REGLAS-NEGOCIO.md](REGLAS-NEGOCIO.md), paso 7 |
| Portal del beneficiario (`/mi-cuenta`) | ✅ | `Controllers/Portal/`, `CuentaPortalService` | [modulos/PORTAL.md](modulos/PORTAL.md) |
| Reportes por tipo de servicio | ✅ (24/11/2026, sin permiso propio) | `ReporteController`, `ReportePorServicioService` | [modulos/REPORTES.md](modulos/REPORTES.md) |
| Configuración | ❌ No existe (la tabla sí) | — | [PENDIENTES.md](PENDIENTES.md) |

El menú lateral agrupa: **Ventanilla** (Beneficiarios, Aprov. Pesquero, Carnets,
Faenas, Guías), **Pagos** (Recibos), **Parámetros** (Asociaciones y Tipos de embarcación),
**Territorio**, **Catálogos** (Aranceles), **Administración** (Reportes y Vigencias)
y **Seguridad** (Usuarios, Roles, Registro SIREB y Claves de la app).
Vive en `components/panel/layout/navegacion.ts`.

### El patrón a copiar

**Beneficiarios** es la plantilla del sistema. Para un módulo nuevo, copiar su
controlador, su Request, su bloque de `routes/panel.php`, sus pantallas y
componentes y su archivo de `types/`. Si el módulo tiene reglas de negocio de
verdad —no solo un CRUD—, copiar además el par `EmitirFaenaService` +
`PermisoOperativoException`. El paso a paso está en
[GUIA-INERTIA.md](GUIA-INERTIA.md).

---

## 9. Verificar antes de dar algo por terminado

```sh
php artisan test        # las pruebas con servicios simulados
npx tsc --noEmit        # tipos de TypeScript
./vendor/bin/pint       # formato del PHP
npm run build           # que el frontend compile
```

Las pruebas incluyen el buscador de MAMORE (`tests/Feature/Panel/`), la
verificación pública (`Publico/`) y la lectura desde BeniDigital (`ApiApp/`).
`Http::preventStrayRequests()` bloquea las llamadas reales. La pantalla se revisa
en el navegador y el QR se lee sobre la página del PDF rasterizada.

Al agregar una migración, un permiso a `RolSistema` o una clave a
`ConfiguracionSeeder`, hay que correr a mano `php artisan migrate` y
`php artisan db:seed --class=RolPermisoSeeder`: nada avisa si la base de
trabajo quedó vieja.

---

## 10. Trampas conocidas y dónde seguir

Las trampas que ya costaron un error real están en «Trampas conocidas» de
[CLAUDE.md](../CLAUDE.md), que es la lista completa y al día. No se duplican
acá para que no se separen.

| Documento | Para qué |
| --- | --- |
| [REGLAS-NEGOCIO.md](REGLAS-NEGOCIO.md) | La especificación |
| [MER.md](MER.md) | Las tablas y el porqué de cada decisión |
| [MAPA-ARCHIVOS.md](MAPA-ARCHIVOS.md) | Qué hace cada archivo |
| [ESTRUCTURA.md](ESTRUCTURA.md) | Dónde va un archivo **nuevo** |
| [GUIA-INERTIA.md](GUIA-INERTIA.md) | Cómo se conectan Laravel y React |
| [PENDIENTES.md](PENDIENTES.md) | Qué falta y qué está roto |
| [NOTAS-CODIGO.md](NOTAS-CODIGO.md) | El porqué largo de una decisión puntual |
| `docs/diagramas/` | Los diagramas del flujo del negocio |
| `docs/sesiones/MM-AAAA/` | Bitácora de trabajo, un archivo por día |
