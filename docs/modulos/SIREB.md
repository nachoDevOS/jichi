# SIREB — los precios vienen de Recaudaciones

> 30/09/2026: los cuatro documentos —autorización, carnet, faena y guía— toman
> el precio de SIREB al emitirse y lo congelan. Ninguna tarifa se escribe a mano.

## La regla

SIREB (el Sistema de Recaudaciones del GAD) es la fuente de verdad del arancel.
Su regla para los sistemas que se conectan es que **ninguno guarda sus propios
precios**. El Pescador guarda **qué servicio de SIREB corresponde a cada cosa** y le
pide el monto al momento de emitir.

## Cómo se conecta

```
El Pescador ──client_credentials (sedag)──▶ Ibare ──token──▶ El Pescador
El Pescador ──GET /api/v1/catalogo/servicios + token──▶ SIREB
      ◀── solo servicios del SEDAG (la dependencia sale del token) ──
```

- Credencial de máquina **aparte** de la del [ingreso con Ibare](IBARE.md)
  y la del [buscador de MAMORE](MAMORE.md): `SIREB_CLIENT_ID` (`sedag`)
  y `SIREB_CLIENT_SECRET`. El token lo emite `SIREB_IBARE_URL`, propio: ya no
  cae en el `IBARE_URL` del login si falta. **Tiene que ser el Ibare en el que confía ese SIREB**:
  contra `test.sireb` va `test.ibare`, o SIREB responde `TOKEN_INVALIDO`.
- El token dura 10 minutos y lo renueva `SirebService` solo. El `Idempotency-Key`
  es otra cosa: va solo al registrar liquidaciones (ver «La liquidación y el pago»).
- En SIREB, `sedag` tiene que estar dado de alta como sistema consumidor y
  `activo`, o responde `403 SISTEMA_NO_HABILITADO`.
- El catálogo va en **caché 2 minutos** (`SIREB_CACHE_MINUTOS`; 10 hasta el
  12/10/2026), solo para lo que se muestra: lo que se cobra se pide sin caché.
  El botón **«Actualizar desde SIREB»** de Catálogos › Aranceles
  (`ArancelSirebController::refrescar()`, `throttle:6,1`) la borra y la vuelve a
  pedir, y limpia la franja de especies de la portada. El token va
  hasta un minuto antes de vencer. Si un código no aparece, se descarga de nuevo
  una vez antes de fallar: puede ser un alta reciente.

### Probar la conexión

```sh
php artisan pescador:sireb
```

Pide un token nuevo a Ibare y baja el catálogo sin caché (es el `curl` de
`/oauth/token` más `GET /api/v1/catalogo/servicios`). Muestra el token, su
vencimiento y el JSON del catálogo **tal como lo manda SIREB**. (No tiene opciones:
el `--resumen` que se describía acá ya no existe.) **Que el token salga bien no
alcanza**: si SIREB no tiene a `sedag` activo, el catálogo responde
`403 SISTEMA_NO_HABILITADO` (pasó en test el 23/11/2026).
Si falla, muestra el mismo mensaje que vería ventanilla al otorgar. Vive en
`app/Console/Commands/ProbarSirebCommand.php`.

## Qué ofrece `SirebService`

*(30/09/2026)* Todo va con el token de Ibare. SIREB filtra por ese token: **solo
llegan servicios del SEDAG**, nunca los de otras dependencias.

| Método | Endpoint | Devuelve | Caché | Si SIREB no responde |
| --- | --- | --- | --- | --- |
| `catalogoCrudo($pagina)` | `GET /api/v1/catalogo/servicios?pagina=N&por_pagina=100&tarifas=todas` | **Una página**, tal cual: `data` + `meta` | No | `SirebException` |
| `servicios($refrescar)` | El mismo, **una llamada por página** | **Todos** los servicios con sus tarifas, en una lista | 2 min | `SirebException` |
| `serviciosSiResponde()` | Igual que `servicios()` | La lista, o `null` | 2 min | `null` |
| `entidadesBancarias()` | `GET /api/v1/entidades-bancarias` | Bancos activos, ordenados por nombre y sin paginar. Solo `id` y `nombre` | No | `SirebException` |
| `entidadBancaria($id)` | `GET /api/v1/entidades-bancarias/{id}` | Banco con su estado actual o `null` en un 404 | No | `SirebException` |
| `tarifa($servicio, $tarifa)` | `GET /api/v1/catalogo/servicios/{servicio}/tarifas/{tarifa}` | **Una** tarifa con su `estado`, `monto` y el `servicio` adentro, o `null` si SIREB responde 404 | No: estado y precio de ahora | `SirebException` |
| `qrDePago($liquidacion)` | `POST /api/v1/liquidaciones/{id}/qr` | El QR (`imagen`, `transaccion_id`, `vence_en`, `simulado`), o `null` con `503 PAGO_QR_NO_DISPONIBLE` | No (SIREB devuelve el mismo mientras vale) | `SirebException` |
| `simularPagoQr($liquidacion, $transaccion)` | `POST …/qr/simular-pago` | La liquidación `pagada`. Solo en test | No | `SirebException` |
| `liquidaciones($filtros, $pagina)` | `GET /api/v1/liquidaciones?estado=&desde=&pagina=N&por_pagina=100` | **Una página**: `data` + `total_paginas`. Lo usa la revisión diaria de pagos observados (02/12/2026) | No | `SirebException` |

El cobro por QR está en [PAGO-QR.md](PAGO-QR.md) (23/11/2026).
- **Mostrar** precios (escala, formularios) → `serviciosSiResponde()`: la
  pantalla abre igual con SIREB caído.
- **Cobrar u otorgar** → `TarifarioSireb::precio()`, que pide `tarifa($servicio_sireb,
  $tarifa_sireb)` y exige **tarifa Y servicio en `activo`** (02/10/2026; antes
  solo miraba el servicio y cobraba una tarifa dada de baja). Si SIREB no
  responde tiene que fallar, o se otorgaría un cupo sin precio. Pedirla **bajo**
  ese servicio evita cobrar con la tarifa de otro.
- **SIREB NO filtra por estado** (coordinado con Recaudaciones, 30/09/2026):
  manda los servicios activos y los dados de baja, cada uno con su `estado`.
  Decidir si se cobra es de El Pescador: **solo `estado === 'activo'` es cobrable**, y
  cualquier otro valor —también uno que SIREB agregue después— no.
- **El catálogo trae TODAS las tarifas** (`tarifas=todas`, 01/10/2026). Sin el
  parámetro SIREB manda solo las liquidables; con él llegan también las
  inactivas, cada una con `estado` (`activo` / `inactivo`). **De cada tarifa
  El Pescador usa solo tres cosas: la etiqueta, el precio y si está activa**
  (12/10/2026: se dejaron de mirar `liquidable`, el estado del servicio y
  `rango_hasta`). La inactiva se sigue viendo, pero no se elige ni se cobra.
- El id se pasa a minúscula antes de pedirlo: SIREB los manda así.
- `get()` devuelve `null` en un **404** (`SERVICIO_NO_ENCONTRADO`) en vez de
  tratarlo como «no responde»: son dos cosas distintas para quien llama.

## La escala *(rehecha el 12/10/2026)*

**La escala ES el tarifario de un servicio de SIREB**: cada tarifa es un tramo.
En SIREB es **un solo servicio** («Autorización de Pesca para Aprovechamiento
Pesquero», código `p`, `modo_tarifa: categoria`) con una tarifa por tramo. El Pescador
ya no tiene tabla de escala (`categorias_aprovechamiento` se quitó): guarda
**solo el id del servicio**, en la fila `autorizacion` de `aranceles_sireb`, que
se elige en Catálogos › Aranceles.

`App\Sireb\TarifarioSireb` (lo usan los cuatro trámites):

| Método | Qué hace |
| --- | --- |
| `servicioId($concepto)` | El servicio configurado en la fila de ese `ConceptoArancel`, o null |
| `tarifas($concepto)` | Las tarifas de ese servicio, de la caché del catálogo (2 min): `id`, `etiqueta`, `monto`, `activa`. `null` si SIREB no responde, `[]` si no hay servicio o no tiene tarifas |
| `precio($concepto, $tarifaId)` | El precio de ahora, sin caché, para congelarlo al emitir; exige la tarifa activa |

De cada tarifa El Pescador usa etiqueta, precio y si está activa; en la escala, además,
`rango_hasta`: son los kilos de la autorización (13/10/2026).

La modalidad (escala general / especie especial) se quitó con la tabla: desde
el 19/09/2026 no cambiaba ningún comportamiento.

### Catálogos › Aranceles: el servicio de cada trámite *(12/10/2026)*

Una fila de `aranceles_sireb` por `ConceptoArancel` con **solo el servicio** de
SIREB; la tarifa nunca se guarda ahí, la elige ventanilla al emitir. Las filas
las pone el seeder. «Registrar» (`catalogos.crear`, 13/10/2026) da de alta otros aranceles con nombre y servicio, sin `concepto`: ningún trámite los cobra todavía. No hay baja. Es **el único catálogo de
precios**: se quitaron la escala, los tipos de carnet y los productos.

| Fila | Sus tarifas son | Quién elige la tarifa |
| --- | --- | --- |
| `autorizacion` | Los tramos de la escala | `aprovechamientos/crear` → `OtorgarCupoService` |
| `carnet` | Los carnets (pescador, comercializador) | La unidad, una vez, en «Definir tarifas»; ventanilla elige solo la actividad → `EmitirCarnetService::precioDeActividad()` |
| `faena` | Las del servicio «Aranceles», entre ellas la del permiso | Nadie: la única activa del servicio, o la definida en «Definir tarifas» si hay varias → `EmitirFaenaService::precioDeLaFaena()` |
| `guia` | Los productos del cuadro D, por kilo | `guias/crear` → `EmitirGuiaService::precioDelProducto($tarifaId)`, y la portada |

**La faena tampoco elige tarifa** (13/10/2026): su servicio es el general
«Aranceles» de SIREB, con tarifas de otras cosas, así que «la única activa» era
casualidad. Regla (`EmitirFaenaService::tarifaDeLaFaena()`): manda la definida en
«Definir tarifas» (clave `faena`); **si no hay, la única activa del servicio**, sin
configurar nada; con varias activas (o ninguna) no se emite y avisa que hay que
definirla. El formulario muestra el arancel, o el motivo si no se puede cobrar. Se quitó
`selector-tarifa.tsx`, que ya no usaba nadie.

**En Aranceles solo se ven las tarifas ACTIVAS** (13/10/2026): «Ver tarifas» y el
desplegable de «Definir tarifas» omiten las dadas de baja en SIREB. Una definida
que se dio de baja se sigue mostrando en su fila, marcada, para elegir otra.

**Tarifas definidas** (13/10/2026): en Aranceles, el carnet y los aranceles que
registra la unidad tienen «Definir tarifas»: filas con una **etiqueta** editable y
la tarifa del servicio que la cobra (`arancel_tarifas`, `DefinirTarifasService`).
En el carnet las filas son fijas —pescador y comercializador— y llevan una `clave`
oculta (`ConceptoArancel::claves()`) por la que el código las encuentra; el
desplegable «Actividad» lista solo las definidas, con su etiqueta. En los demás la
unidad agrega y quita filas. Se guarda el **id** de SIREB: si Recaudaciones renombra la
tarifa no pasa nada; si la da de baja o la reemplaza por otra, el carnet no se
emite y avisa que hay que volver a elegirla. Ventanilla elige solo la actividad;
vale al emitir, corregir y «Generar nueva liquidación». Solo se vinculan tarifas
que el servicio tiene en SIREB en ese momento.

**La tarifa elegida se congela** en `sireb_tarifa_id` del documento. Corregir un
carnet vuelve a pedir el precio de SU tarifa; corregir una faena no toca el
cobro. «Generar nueva liquidación» pide el precio de hoy de la misma tarifa.

La pantalla de Aranceles muestra el nombre del servicio y cuántas tarifas cobra
(`TarifarioSireb::servicios()`); con SIREB caído, el id. El botón **«Ver tarifas»**
de cada fila despliega las tarifas del servicio (etiqueta, precio, si se cobra
hoy y, en la escala, los kilos de cada tramo), de la caché del catálogo. Al cambiar el servicio, el
anterior queda en `sireb_historial` (trait `HistorialSireb`) y el botón
**Historial** lo muestra con su nombre de hoy.

**Portada.** La franja de especies son las etiquetas de los productos de la guía,
en caché propia de 10 minutos (también vacía): con SIREB o Ibare caídos, la
portada no pregunta en cada visita y la franja no aparece.

**`TarifarioSireb::precio($concepto, $tarifaId)`** es la consulta de precio al emitir, compartida por
autorización, carnet, faena y guía: pide `tarifa()` una vez por tarifa en la petición, exige el
servicio `activo` y la tarifa dentro de él, y si algo falla lanza
`SinPrecioException` con el motivo, que cada servicio envuelve en su excepción.

**Lo que usa Aranceles:** el trait `App\Traits\HistorialSireb` (anota el
cambio de servicio), `TarifarioSireb::servicios()` / `historial()` y
`components/panel/catalogos/historial-sireb.tsx`. Un cobro nuevo es un caso más
de `ConceptoArancel` y una fila del seeder.

## Al otorgar

`OtorgarCupoService::otorgar($beneficiario, $tarifaId, …)` recibe la tarifa
elegida y, con `verificarEscala()`, pide su precio con
`TarifarioSireb::precio(ConceptoArancel::Autorizacion, $tarifaId)`
—directo a SIREB, sin caché—. **Congela** en `aprovechamientos_pesq` el
`monto`, la `sireb_tarifa_id`, la etiqueta (`escala`) y el `rango_hasta`
(`volumen_total_kg` y `kilos_disponibles`; 13/10/2026). La verificación completa está en
[Validación de la tarifa al emitir](#validación-de-la-tarifa-al-emitir).
`montoACobrar()` lee esa columna, así que los listados y el tablero no
llaman a SIREB. `editar()` no lo pide: desde el 03/10/2026 solo corrige la
embarcación, y el tramo y el monto quedan como se otorgaron.

| Situación | Qué pasa |
| --- | --- |
| La tarifa está activa | Se otorga con ese monto |
| La tarifa o el servicio no existen (404) | No se otorga: «su tarifa ya no está en SIREB» |
| La tarifa está de baja | No se otorga: «su tarifa está dada de baja en SIREB» |
| SIREB o Ibare no responden | No se otorga: «Recaudaciones no responde» |
| No hay servicio elegido en Aranceles | No se otorga: «No está configurado el servicio de SIREB de la escala» |

*(02/10/2026)* **Ventanilla no ve esos motivos**: ve uno de dos avisos rojos,
arriba de la pantalla. Si SIREB no contestó: «no responde en este momento,
espere unos minutos». Si contestó que no se cobra (cualquiera de las otras
filas): «La escala elegida no está habilitada para cobrar en este momento.
Elija otra escala o consulte con el encargado del sistema» (al renovar, con el
nombre del tramo). El motivo
exacto va a `storage/logs` («SIREB rechazó el precio del tramo»). Lo distingue
`SinPrecioException::$sinRespuesta`.

El select de crear muestra **solo la etiqueta** del tramo; el precio de
referencia (`TarifarioSireb::tarifas()`, caché 2 min) aparece en «Lo que
se va a registrar». El que vale es el que pide el servicio al guardar. Una tarifa
**inactiva** se lista, deshabilitada, con «(tarifa no disponible)». Si SIREB no responde, falta el servicio o no tiene tarifas, la
pantalla dice cuál de las tres en vez del formulario. Editar no muestra el
select: el tramo es fijo.

## Validación de la tarifa al emitir

*(02/10/2026)* Antes de guardar cualquiera de los cuatro documentos, El Pescador
pregunta a SIREB por **esa** tarifa y decide si se puede cobrar. Todo pasa en
`TarifarioSireb::precio()`; los servicios de emisión solo lo llaman y traducen el error
a su excepción.

### El endpoint

```
GET /api/v1/catalogo/servicios/{servicio_sireb}/tarifas/{tarifa_sireb}
Authorization: Bearer <token de Ibare>     (lo pone SirebService::get())
```

Primero el id del servicio, después el de la tarifa: si la tarifa no pertenece a
ese servicio, SIREB responde 404, así que no se puede cobrar con la tarifa de
otro servicio. Respuesta (recortada):

```json
{"data": {
  "id": "01a0f096-…", "monto": "55.00", "etiqueta": "1 kg Hasta 100 kg",
  "estado": "activo", "tarifario_estado": "vigente", "liquidable": true,
  "servicio": {"id": "01a0f088-…", "codigo": "p", "estado": "activo",
               "estado_tarifario": "liquidable", …}
}}
```

El Pescador mira solo `estado`, `etiqueta` y `monto`. Va sin caché: lo que se congela
en el documento es el precio de ese momento.

### El flujo

```
Funcionario aprieta «Registrar»
  └─ Controller ─▶ OtorgarCupoService::otorgar()
                     (o EmitirCarnetService, EmitirFaenaService, EmitirGuiaService)
       └─ DB::transaction
            ├─ bloquea al beneficiario, revisa reglas propias (una bolsa por persona…)
            └─ TarifarioSireb::precio(concepto, tarifa)
                 ├─ sin servicio en Aranceles .............. ✗ «no tiene servicio de SIREB elegido»
                 ├─ sin tarifa ............................. ✗ «no se eligió la tarifa de SIREB»
                 ├─ SirebService::tarifa() ── GET … ──▶ SIREB
                 │    ├─ 401 → pide token nuevo y reintenta una vez
                 │    ├─ 401/403 otra vez, 5xx, sin red ... ✗ «Recaudaciones (SIREB) no responde»
                 │    └─ 404 → null ....................... ✗ «su tarifa ya no está en SIREB»
                 ├─ tarifa.estado ≠ 'activo' .............. ✗ «su tarifa está dada de baja en SIREB»
                 └─ ✓ {monto, tarifa_id}
            └─ create(): monto y sireb_tarifa_id CONGELADOS → estado PENDIENTE
```

Cada ✗ es una `SinPrecioException`. El servicio de emisión la envuelve en su
propia excepción (en la autorización: `CupoInvalidoException::sireb()`), la transacción se deshace y
**no queda nada escrito**. Ni en El Pescador ni en SIREB: hoy El Pescador solo **lee** de
SIREB.

### Qué exige cada documento

Los cuatro, lo mismo: **la tarifa `activo`** dentro del servicio de su fila de
Aranceles. Si SIREB rechaza después la liquidación (por ejemplo, con el servicio
de baja), el trámite queda pendiente y la ficha lo avisa.

### Detalles que importan

- **Solo `'activo'` vale**, por igualdad estricta (`TarifarioSireb::TARIFA_ACTIVA`): un estado nuevo que SIREB agregue mañana cuenta como no
  cobrable, que es el lado seguro.
- **Sin SIREB no se emite**, a propósito: la alternativa sería cobrar un precio
  viejo o inventado.
- **Caché por petición**: `TarifarioSireb::precio()` recuerda cada par servicio|tarifa
  durante la petición, así que una guía que repite un producto pide una vez. Pero
  **cada tarifa distinta es una llamada** (~3 s contra `test.sireb`). Ver
  [PENDIENTES.md](../PENDIENTES.md).
- La llamada corre **dentro** de la transacción, con la fila del beneficiario
  bloqueada: si SIREB tarda, el bloqueo dura lo mismo. No molesta con una
  ventanilla, pero es lo primero que hay que mirar si aparecen esperas.
- El select del formulario ya deshabilita las tarifas inactivas (caché de
  2 min); esta verificación es la que manda, porque en esos minutos la tarifa
  pudo cambiar.

## La liquidación y el pago — los cuatro documentos

*(02/10/2026)* **El pago se hace en SIREB.** Autorización, carnet, faena y guía
registran su liquidación al crearse y se aprueban solos cuando SIREB la da por
pagada. El Pescador no valida pagos —puede cargarlos, ver abajo—; no hay tabla
`pagos`, Caja ni `en_revision`. Si la liquidación vence, el documento sigue
pendiente y se genera otra (08/10/2026).

### Registrar la liquidación

Sigue la regla de la guía de integración de SIREB: **una clave por liquidación,
guardada ANTES de llamar, la misma en todos los reintentos**. Por eso va en dos
tiempos, y la llamada queda **fuera** de la transacción:

```
① verificar la tarifa (GET …/tarifas/{t})   ── no activa o SIREB caído → no se guarda nada
② TRANSACCIÓN: el documento + código + sireb_idempotency_key = Str::uuid()
               y sireb_estado = por_enviar → COMMIT
③ POST /liquidaciones con esa clave        ── red/timeout/5xx → 2 reintentos, 1 s, MISMA clave
④ 201/200 → sireb_liquidacion_id y sireb_codigo_publico, estado registrada
   sigue fallando → queda por_enviar: aviso amarillo; «Verificar pago» la reintenta
```

```
POST /api/v1/liquidaciones
Idempotency-Key: 9f3c2a1e-7b4d-4e8a-b1c2-5d6e7f8a9b0c
{"cliente": {"ci_nit": "6326340", "nombre_completo": "Óscar Lucas Aguilera Laureano"},
 "referencia_externa": "EFGT-96R4-CJ42-AHYJ",
 "items": [{"tarifa_id": "<sireb_tarifa_id congelada>", "cantidad": 1}]}
```

| Documento | `items` |
| --- | --- |
| Autorización, carnet, faena | Un ítem: su tarifa, cantidad 1 |
| Guía | Un ítem por renglón del cuadro D: la tarifa del producto (fila `guia`), cantidad = kilos. El 50% de piscicultura no viaja (ver PENDIENTES) |

- **`cliente` va en línea**: SIREB lo busca por C.I. y lo crea si no existe.
  `ci_nit` es C.I. + complemento, sin expedido.
- **La referencia es el código de verificación** del documento, único global.
- **La clave NO es el código**: el código es uno por documento y la clave una por
  liquidación (corregir anula y registra otra, con clave nueva).
- **Por qué fuera de la transacción**: adentro, un timeout deshacía todo —clave
  incluida— aunque SIREB sí hubiera creado la liquidación, y el reintento salía
  con clave nueva: **una segunda deuda en SIREB**.
- **Vive en columnas `sireb_*` de cada documento** (trait `LiquidableSireb`).
  `sireb_envio` es un JSON de constancia: la clave, lo enviado, cuándo, la
  respuesta o el error, el pago confirmado y, al anular, el motivo. Corregir pisa
  esas columnas; la versión anterior queda en `auditorias`.
- **Corregir el borrador** con otra tarifa, otros kilos (guía) u otro monto:
  primero anula en SIREB (`PATCH …/anular`, con motivo) y después corrige y
  registra otra. **Eliminar**: primero anula. Si SIREB no anula —ya tiene un
  pago—, no se toca nada (aviso rojo, `SirebException::paraVentanilla()`).
- **Anular una liquidación `por_enviar`** la manda antes con su clave: pudo haber
  llegado aunque no volvió respuesta. Si SIREB contesta 422, con esa clave nunca
  la creó: se marca anulada sin llamar a anular.

### El código público en los documentos

`LiquidarSirebService` guarda `codigo_publico` en `sireb_codigo_publico` de
`aprovechamientos_pesq`, `carnets`, `permisos_faena` o `guias_movimiento`.
SIREB lo entrega como `XXXX-XXXX-XXX`. Son 11 caracteres Crockford Base32
(`0123456789ABCDEFGHJKMNPQRSTVWXYZ`). El último verifica los diez primeros
mediante la suma de sus valores multiplicados por su posición de 1 a 10, módulo 32.
El cálculo está en `beni-digital/lib/core/utils/codigo_publico.dart`.

Al aprobar, el [QR de verificación](CARNETS.md#5-el-qr-de-verificación-del-frente-y-del-dorso)
lleva `/{trámite}/verificar?code=<liquidación>` sin guiones. El recibo usa su
propio código y la liquidación de `recibible`. Sin liquidación queda
`/verificar?code=<trámite>`. El Pescador compara el valor completo emitido por
SIREB sin recalcular el dígito. El acta pública y la
[consulta de autorizaciones](../api/portal.md#get-autorizacionescodigo--el-pescador-que-le-vendió)
conservan los guiones. Para la app instalada, la consulta también acepta la
liquidación vigente sola. Nunca busca en `sireb_historial`.
El [QR para pagar](PAGO-QR.md) sigue a cargo de SIREB.

### Cargar el pago desde El Pescador

*(03/10/2026)* La ficha de los cuatro documentos ofrece **«Cargar pago»**
(`POST /panel/{documento}/{id}/cargar-pago`, permiso `{documento}.cargar-pago`).
`CargarPagoService::cargar()` **solo carga**: valida un encargado de SIREB y
aprueba `ConfirmarPagoService`, como siempre.

**Banco del pago manual (16/12/2026).** Cada apertura consulta
`GET /panel/sireb/entidades-bancarias` con cualquiera de los cuatro permisos de carga.
El panel pide a SIREB la lista de bancos activos en ese instante, sin caché.
«Otro» permite escribir el nombre de la boleta. Si la lista falla, el panel responde
200 con `{"bancos":[],"disponible":false}` y la ventana muestra un aviso y el campo de texto.

Al guardar, el servicio sigue este orden.

1. Consulta `GET /liquidaciones/{id}`. Se carga **solo** sin ningún pago y con la
   liquidación `pendiente`, o **`vencida` si el depósito se hizo hasta el día de su
   vencimiento** (03/12/2026; el día de Bolivia, de `fecha_vencimiento`). Ni pagada ni
   anulada. Si no, no carga y corre `verificar()` para poner la ficha al día.
2. Con un banco de la lista consulta `GET /api/v1/entidades-bancarias/{id}` **antes de subir el
   comprobante**. Un 404 o cualquier estado distinto de `activo` detiene la carga y pide elegir
   otro banco. Si falla la consulta, avisa que Recaudaciones no responde. «Otro» omite esta consulta.
3. `POST /liquidaciones/{id}/pago-manual` en **`multipart/form-data`** (HU-104 de SIREB,
   03/12/2026; antes JSON) con `numero_boleta` (el «N° de transacción», 50),
   **solo uno** de `entidad_bancaria_id` (UUID, tiene prioridad) o `entidad_bancaria`
   (nombre escrito en «Otro», hasta 100 caracteres), `fecha_deposito` (el día de la boleta, no futuro) y el
   **comprobante obligatorio** en `archivos[]`: **uno solo** (SIREB acepta hasta 5; acá se
   pidió uno, 04/12/2026), JPG, PNG o PDF —**sin WEBP**—. Su peso lo dice
   `PESCADOR_COMPROBANTE_PAGO_MAX_KB` (5120 = 5 MB; `archivos.comprobante_pago_max_kb`): **se
   puede bajar, no pasar** los 5 MB de SIREB, o el rechazo saldría recién allá. Es la única
   subida con otro tope que los 3 MB del sistema, y el `upload_max_filesize` de PHP tiene
   que ser mayor. Sin comprobante SIREB responde
   `422 SOLICITUD_INVALIDA`. Los archivos van como texto, no como stream, para que un
   reintento los vuelva a mandar; al log de SIREB va solo nombre y tamaño.
   **Copia en El Pescador:** antes de llamar, cada archivo se sube con `StorageController::file()`
   a `pagos/`; la ruta queda en `sireb_envio.comprobante` y se borra si SIREB no lo
   toma. (El viejo `comprobante_url` nunca estuvo en el contrato: SIREB lo ignoraba.) Sin
   `Idempotency-Key`: reintentar es seguro porque un segundo pago da `422 PAGO_YA_EXISTE`.
4. 201 → guarda el pago en `sireb_envio.pago` y la ficha lo muestra «Por validar».
   422 → un mensaje por código (`BOLETA_REPETIDA`: «ese N° ya está en otro pago»;
   `PAGO_YA_EXISTE`, `LIQUIDACION_NO_PAGABLE`, `SOLICITUD_INVALIDA`). Sin respuesta → no
   carga y vuelve a consultar. Si llega un 422 con `detalles.entidad_bancaria_id`,
   el servicio borra la copia y muestra el mismo aviso que en el paso 2.

> No se cargó el pago: ese banco ya no está habilitado en Recaudaciones. Elija otro de la lista.

Al aprobar, `ConfirmarPagoService` copia del pago confirmado de `GET /liquidaciones/{id}`
el nombre en `recibos.entidad_bancaria` y el UUID en `recibos.entidad_bancaria_id`.
Así queda el banco informado por SIREB aunque cambie el catálogo. El UUID queda en
`null` para «Otro» y QR.

**Vencida con un depósito cargado no está «caída»** (`liquidacionCaida()` devuelve null):
el comando y el portal la siguen consultando, no se ofrece «Generar nueva liquidación» y,
cuando SIREB la valida, se aprueba como siempre. La ficha muestra hasta qué día vale el
depósito (`sireb.vence`) y el botón «Ya depositó a tiempo: cargar la boleta».

Las pruebas están en `tests/Feature/Pagos/CargarPagoTest.php` y `EntidadesBancariasTest.php`.

`puede_cargar_pago` (`LiquidableSireb::puedeCargarPago()`) mira la última consulta
guardada; la que manda es la del paso 1.

### Antes de anular: ¿ya está pagada?

*(03/10/2026)* `LiquidarSirebService::anular()` —el paso por el que pasan eliminar y
corregir de los cuatro documentos— consulta `GET /liquidaciones/{id}` antes de
pedir la anulación. Con `estado = pagada` o `pago.estado = confirmado` lanza
`SirebException::liquidacionPagada()` (código `LIQUIDACION_PAGADA`, propio de
El Pescador); con cualquier otro pago cargado —en revisión—, `pagoEnRevision()`
(`PAGO_EN_REVISION`). No toca nada; el manejador de `bootstrap/app.php` lo muestra en rojo con
`paraVentanilla()`. Una `vencida` sin pago no frena: no se le pide la anulación a
SIREB —responde 422: ya no cobra nada— y se elimina. Al **eliminar**, los cuatro `destroy()` capturan esos códigos (`frenaPorPago()`) y
llaman a `ConfirmarPagoService::alNoPoderEliminar()`: corre la verificación
—aprueba y emite el recibo— y vuelven a la ficha con «No se eliminó: el pago ya
fue validado… quedó aprobado y se emitió la autorización» (o el carnet, el permiso de faena, la guía). Con el pago en revisión, la ficha queda mostrándolo
como «Por validar» y el aviso dice que todavía está en revisión. Si SIREB no
responde, también frena.

### Confirmar el pago

`ConfirmarPagoService::verificar()` pide `GET /liquidaciones/{id}`:

| SIREB dice | El Pescador |
| --- | --- |
| `pendiente`, sin pago | Sigue pendiente: «todavía no se registró ningún pago» (con el código) |
| `pendiente`, pago `pendiente` | Sigue pendiente: «falta que lo validen en Recaudaciones» |
| `vencida` | **Sigue pendiente** (08/10/2026; antes pasaba a `no_pagado`) y la ficha ofrece **«Generar nueva liquidación»** (ver abajo). Nunca trae pago: vence porque no se pagó. Sigue ocupando el lugar y los kilos |
| `anulada` | Igual que `vencida`: sigue pendiente y ofrece «Generar nueva liquidación» |
| `pagada` | **Aprueba** (`Revisar*Service::aprobar()`, con sus reglas) **y emite el recibo** con el pago (N° de transacción, banco, fecha), en una transacción |

Cada consulta guarda el `pago` que manda SIREB en `sireb_envio.pago` —solo si
cambió: el comando corre cada 10 min y cada escritura audita— y la tarjeta lo
muestra como «Pago informado» (n° de transacción, banco, fecha, monto, «Por validar» /
«Validado») hasta que sale el recibo (03/10/2026). Sin pago, la tarjeta dice «Pago cargado: No» si ya se
preguntó (`pago_consultado`: la clave `pago` existe en `sireb_envio`) o «Sin
verificar» si nunca; con recibo suma «Validado el». **La imagen del comprobante
NO se puede mostrar:** el contrato de SIREB (`/docs/api/openapi.yaml`) no la
expone; el `Pago` trae solo `tipo_pago`, `monto_pagado`, `estado`, `fecha_pago`,
`numero_boleta`, `entidad_bancaria`, `entidad_bancaria_id`, `fecha_validacion`,
`fecha_deposito` (el día de la boleta que va al recibo) y, en un pago
QR, `medio`, `transaccion_id` y `simulado` (ver [PAGO-QR.md](PAGO-QR.md)).

Si una regla de El Pescador lo frena al aprobar (autorización revocada, kilos), queda
pendiente con ese motivo. Lo disparan el botón **«Verificar pago»** de la ficha
(`POST /panel/{documento}/{id}/verificar-pago`, permiso `{documento}.verificar-pago`) y
`pescador:verificar-pagos` cada 10 minutos (`routes/console.php`; necesita el cron
de Laravel). *(08/10/2026)* Y el **portal**: al abrir el inicio o «En curso», el
titular dispara `VerificarPagoJob` por cada trámite abierto con liquidación viva —como
mucho una vez cada 2 min por trámite (candado en caché)—, con `dispatchAfterResponse()`:
corre en el mismo php-fpm después de mandar la página, sin trabajador de cola (en
Coolify hay un solo contenedor). Si aprueba, el portal se entera por Reverb (03/12/2026; antes, por el refresco de «En curso» cada minuto, que se quitó). En desarrollo, `composer run dev` levanta
el programador (`schedule:work`, registrado en `AppServiceProvider`).

*(23/11/2026)* **Dos caminos más, por el QR:** la ventana del QR abierta pregunta sola
(`CobroQrService::estado()`, como mucho cada 15 s por trámite) y **SIREB avisa por
webhook** (`POST /api/sireb/eventos`, firmado), que lanza el mismo `VerificarPagoJob`.
Ninguno aprueba con lo que dice el aviso: los dos vuelven a consultar. Ver
[PAGO-QR.md](PAGO-QR.md#el-webhook).

**Para no cargar el servidor** (08/10/2026):

| Protección | Dónde |
|---|---|
| Un **candado por trámite**: el botón, el comando y el portal no lo consultan a la vez | `ConfirmarPagoService::verificar()` (`candado-pago:*`, 120 s) |
| **Una consulta automática cada 2 min por trámite**, compartida entre el portal y el comando | `ConfirmarPagoService::reservarConsulta()` (`consulta-pago:*`) |
| **Interruptor**: si SIREB no conecta, lo automático no insiste por 2 min (el botón manual sí) | `SirebService::sinRespuestaReciente()`; además `connectTimeout(5)` |
| **Topes del comando**: 150 consultas (`--maximo`) o 8 min por pasada, de a 100 filas (`lazyById`); `withoutOverlapping(15)` | `VerificarPagosCommand`, `routes/console.php` |
| **El job del portal**: después de la respuesta, sin cola; acotado por el timeout de SIREB (5 s para conectar, 10 en total) | `VerificarPagoJob` |

Probado con SIREB simulado: el tope consulta 1 con `--maximo=1`; con SIREB caído,
0; lo recién consultado por el portal se saltea; con el candado tomado, la segunda
consulta no llega a SIREB.

| Pieza | Qué hace |
| --- | --- |
| `SirebService::registrarLiquidacion()` / `liquidacion()` / `anularLiquidacion()` | El HTTP. Las escrituras reintentan ante red, timeout o 5xx con `Http::retry()` (`REINTENTOS = 2`, 1 s; un 4xx no). Todo pasa por `enviar()` (token + reintento ante 401) |
| `LiquidarSirebService` | `preparar()` (dentro de la transacción), `enviar()`, `enviarSinFrenar()`, `anularSiCambia()` y `anular()` (fuera) |
| Trait `LiquidableSireb` | Columnas y casts, `titularSireb()`, `itemsSireb()`, `registradoEnSireb()`, `porPagar()`, `resumenSireb()`, la relación `recibo` y, desde el 02/12/2026, `observacionPago()`, `pagoObservado()` y el scope `conPagoObservado()` |
| `ConfirmarPagoService` | Consulta, aprueba y emite el recibo; guarda en `sireb_envio.consulta` el estado de SIREB |
| `PagoObservadoService` | Lo ya aprobado cuyo pago observó Tesorería: pone, actualiza o regulariza la marca. Ver abajo |
| `RenovarLiquidacionService` | «Generar nueva liquidación»: la vencida al historial y otra con la tarifa vigente del catálogo |
| `EstadoLiquidacionSireb` | `por_enviar` / `registrada` / `anulada` |
| `TarjetaRecaudaciones` (React) | La tarjeta de las cuatro fichas: estado, código de pago, recibo y «Verificar pago» |
| Flash `aviso` | El toast amarillo: se hizo, pero falta algo |

### Los dos «rechazos» de un pago: no confundirlos (03/12/2026)

SIREB tiene **dos eventos** para un pago que no cuadra, y en El Pescador son casos distintos:

| | `pago_rechazado` | `pago_observado` |
|---|---|---|
| **Cuándo** | Cargaron el pago (depósito) y SIREB lo revisa **ANTES de aprobarlo**: no cuadra | SIREB **ya** lo dio por pagado y El Pescador **ya** aprobó; **después** Tesorería lo observa porque no cuadra con el banco |
| **La liquidación en SIREB** | Sigue `pendiente` | Vuelve a `pendiente` |
| **El trámite en El Pescador** | Sigue **pendiente**: nunca se aprobó | Sigue **aprobado**: no le afecta (decisión del responsable) |
| **Cómo se arregla** | SIREB lo corrige y lo vuelve a revisar; al aprobarlo llega `pago_confirmado` y El Pescador aprueba como siempre | Tesorería lo corrige; llega otro `pago_confirmado` y El Pescador lo marca «regularizado» |
| **Qué hace El Pescador hoy** | ✅ **«Depósito observado por Recaudaciones»** (03/12/2026): guarda la marca, avisa en vivo al panel (tarjeta ámbar) y al portal web (ventana al centro), y el portal y la app explican que lo revisan de nuevo (sección «Depósito observado», abajo) | ✅ El panel lo marca en la ficha y en el tablero, sin botones (sección siguiente) |

### Pago observado por Tesorería (02/12/2026)

Tesorería puede **observar un pago que SIREB ya había confirmado** porque no cuadra con el
banco: la liquidación vuelve a `pendiente` y SIREB manda el aviso `pago_observado`. Pasa
sobre todo con depósitos (boleta manual). Cuando Tesorería lo corrige y lo aprueba otra
vez, llega otro `pago_confirmado`.

**La decisión del responsable:** en El Pescador el trámite **sigue aprobado** —autorización,
carnet, faena y guía— y **solo el panel lo avisa, sin ningún botón**. Ni el portal web ni
la app lo muestran. No cambia el estado, ni la vigencia, ni el papel impreso, ni la
verificación pública, y **no se emite otro recibo**: lo corrige Recaudaciones, en SIREB.

| SIREB dice, de un trámite ya aprobado | El Pescador (`PagoObservadoService::revisar()`) |
| --- | --- |
| Liquidación `pendiente` | Marca **«Pago observado por Tesorería»**, con la boleta que se había visto y la fecha |
| `vencida` o `anulada` mientras estaba observada | La misma marca, y el aviso agrega «acérquese a Recaudaciones» |
| `pagada` otra vez | **Regularizado**: la marca queda con `regularizado_el`, como historial (aviso verde) |

- **La marca va en `sireb_envio.observacion`** (JSON, sin columna ni migración):
  `desde`, `estado_liquidacion`, `numero_boleta`, `entidad_bancaria`, `regularizado_el`.
  Se escribe con `anotarEnvioSireb()`, que relee la fila bloqueada y no pisa una
  liquidación nueva. No toca `sireb_envio.pago` ni `.consulta`: la tarjeta sigue
  mostrando el pago con que se aprobó.
- **No se consulta el pago manual** (`GET …/pago-manual`): solo serviría para ofrecer
  botones, y no hay. Alcanza con el estado de la liquidación: un trámite aprobado con su
  liquidación no pagada solo se explica por un pago observado.
- **El contrato no trae el motivo** de la observación. El texto «no cuadra con el banco»
  es el de la descripción del evento.
- **Cómo se entera El Pescador:**
  - El **webhook**: para un trámite aprobado, `AvisoSirebController` lanza
    `VerificarPagoJob` con `pago_observado`, `pago_confirmado`, `liquidacion_vencida` y
    `liquidacion_anulada`; el job llama a `revisar()` en vez de `verificar()`.
  - El **respaldo diario**, `pescador:revisar-pagos-observados` a las 06:00
    (`withoutOverlapping(30)`). Recorre el listado de SIREB de las liquidaciones
    `pendiente`, `vencida` y `anulada` de los últimos `SIREB_DIAS_OBSERVACION` días (90),
    lo cruza con lo cerrado en El Pescador, y vuelve a mirar uno por uno los ya marcados para
    ver si se regularizaron. Tiene los mismos topes que `pescador:verificar-pagos`: 150
    consultas (`--maximo`), 8 minutos, y se corta si SIREB no responde.
- **Dónde se ve:** en la tarjeta «Pago en Recaudaciones» de las cuatro fichas (recuadro
  rojo, o verde si se regularizó), y en las alertas del tablero, con el total y enlaces a
  las fichas (`avisos.pagos_observados`).
- **`pago_rechazado` es otra cosa:** SIREB observa un depósito *antes* de aprobarlo, con
  el trámite todavía pendiente. Ver la sección siguiente.

Pruebas: `tests/Feature/Pagos/PagoObservadoTest.php` (12).

### Depósito observado: el `pago_rechazado` (03/12/2026)

SIREB revisa un depósito cargado y **no lo aprueba**. El trámite **sigue pendiente** —nunca
se aprobó— y lo corrige Recaudaciones; cuando lo valida, llega `pago_confirmado` y El Pescador
aprueba como siempre.

**Lo que se vio en test el 03/12/2026:** después del rechazo, `GET /liquidaciones/{id}`
sigue mostrando el pago, con **`estado: "observado"`** —un valor que el esquema del pago del
contrato no lista: dice solo `pendiente` y `confirmado`—. Por eso «Cargar pago» no se
ofrece: hay un pago. **Y SIREB tampoco deja cargar otro**: con un pago observado responde
`422 PAGO_YA_EXISTE` («un observado lo corrige SIREB»). Que el titular cargue otra boleta
después de un rechazo **lo tiene que habilitar Paititi** (anular el pago al rechazarlo, o
aceptar uno nuevo sobre el observado); en El Pescador, el día que pase, «Cargar pago» vuelve solo.
El aviso del webhook llegó **sin el número de boleta**.

- **La marca va en `sireb_envio.rechazo`** (JSON, sin migración): `desde`, `pago_id`,
  `numero_boleta`, `entidad_bancaria`, sacados del cuerpo del aviso. La escribe
  `DepositoObservadoService::anotar()` con `anotarEnvioSireb()`: solo si el trámite sigue
  abierto y la liquidación del aviso es la suya.
- **Cuándo deja de valer** (`LiquidableSireb::depositoObservado()`, sin borrar nada): se
  aprobó, el cobro venció o se anuló (`caida`), o la consulta ya ve **otro** pago (otro
  `pago_id`: cargaron otra boleta). Una liquidación nueva (`preparar()`) reinicia
  `sireb_envio` y la marca se va con ella.
- **Cómo llega:** `AvisoSirebController`, con `pago_rechazado`, lanza
  `AnotarDepositoObservadoJob` **antes** del `VerificarPagoJob` (los dos después de
  responder), así la consulta ya encuentra la marca.
- **Dónde se ve:**
  - **Panel:** tarjeta **ámbar** en vivo (Reverb, evento `DepositoObservado`, nombre
    `deposito.observado`), con «Ver» y la misma recarga de la pantalla abierta que la
    aprobación; y un recuadro ámbar en la tarjeta «Pago en Recaudaciones» de la ficha
    (`sireb.deposito_observado`).
  - **Portal web:** una **ventana sobria en el centro** —«Recaudaciones observó su
    depósito», una boleta con una lupa y la línea de avance detenida en el pago— y la
    recarga de Inicio, En curso, Papeles y Pagos (`DepositoObservadoPortal`). En la fila de
    «En curso» el pago dice «Depósito observado» y en Inicio sale la tarjeta «Recaudaciones
    observó su depósito».
  - **Portal y app:** `ResumenPortal` suma `pago_rechazado: true`, cambia `siguiente_paso`
    y apaga `puede_pagar_qr`. **`pago` conserva sus cuatro valores** (la app ya publicada no
    conoce otro).
- **No se ofrece volver a cargar la boleta** desde El Pescador: lo corrige Recaudaciones, en SIREB.
- **Probado en test.sireb el 03/12/2026:** el aviso llega con `liquidacion.pago.id` y sin el
  número de boleta, y el pago sigue en la consulta como `observado` (ver arriba).

Pruebas: `tests/Feature/Pagos/DepositoObservadoTest.php` (7).

### Generar nueva liquidación (08/10/2026)

Una vencida sin pago no se cobra más. El botón **«Generar nueva liquidación»** de la
tarjeta (`POST /panel/{documento}/{id}/renovar-liquidacion`, permiso
`{documento}.renovar-liquidacion`) la cierra y pide otra. Lo hace
`RenovarLiquidacionService::renovar()`, **solo a mano**: el comando no renueva, o un
trámite abandonado generaría una deuda nueva cada 5 días.

1. Vuelve a consultar SIREB. Pagada → aprueba en vez de renovar. Sin vencer ni
   anular → no renueva.
2. **La tarifa se relee del CATÁLOGO, no del trámite**: si SIREB dio de baja la
   tarifa y creó otra, la unidad la elige en el catálogo y el trámite toma la nueva.
   Cada servicio la busca como al emitir (`OtorgarCupoService::precioDe()`,
   `EmitirCarnetService::precioDe()`, `EmitirFaenaService::precioDeLaFaena()`,
   `EmitirGuiaService::precioDelProducto()` por renglón). De baja → no toca nada y
   el aviso dice qué catálogo corregir.
3. En una transacción, con la fila bloqueada: la vigente pasa a `vencida` en
   `sireb_historial`, se escriben el `monto` y el `sireb_tarifa_id` nuevos (en la
   guía, `precio_kg`, `sireb_tarifa_id` e `importe_total` de cada renglón y el
   monto vuelto a sumar) y `preparar()` deja la clave nueva.
4. Después del commit, `enviar()`. Si SIREB no responde, queda «por enviar» y
   «Verificar pago» la reintenta con la misma clave.

**Antes de confirmar, la ventana muestra el monto**: al abrirse pide la prop
`cotizacion_renovacion` (`Inertia::optional`, partial reload: la ficha no consulta
a SIREB al cargar) y `RenovarLiquidacionService::cotizar()` la calcula con el MISMO
`precioVigente()` que cobra —lo que se ve es lo que se cobra—. **Solo lee**: no
escribe nada. Si la tarifa ya no está vigente, muestra el motivo y «Sí, generar»
queda deshabilitado.

El estado del trámite no cambia nunca. La vencida no se pide anular en SIREB.

**Decide SOLO el estado de la liquidación** (08/10/2026): `pagada` aprueba —sin
exigir que el pago venga `confirmado`; sin detalle del pago, el recibo sale con el
monto de la liquidación—; `vencida` y `anulada` no tocan el estado y ofrecen generar
otra. Una vencida **sin** pago no se cobra más; una vencida **con** un depósito cargado
(hecho a tiempo, 03/12/2026) no está caída y no ofrece generar otra, así que no se puede
cobrar dos veces.

**Con la liquidación vencida o anulada la ficha ofrece este botón y «Verificar
pago»**, no el QR. Con la **vencida** ofrece además «Ya depositó a tiempo: cargar la
boleta» (`puedeCargarPago()`), que el servidor acepta solo si la fecha del depósito es de
hasta el vencimiento. «Verificar pago» sí vuelve a consultar a SIREB; el comando de cada
10 minutos las saltea.

**El historial** (`sireb_historial`) lo escribe `LiquidarSirebService`: `enviar()`
agrega la entrada al registrarse —lo que SIREB no creó no se anota— y la cierran
`anular()` (`anulada`, o `vencida` si ya había vencido), la renovación (`vencida`) y
`ConfirmarPagoService` al aprobar (`pagada`). La tarjeta muestra las cerradas en
«Liquidaciones anteriores».

Probado el 08/10/2026 en una SQLite descartable con SIREB simulado en memoria:
173 comprobaciones sobre los cuatro trámites (pedido, vencida con y sin pago,
tarifa de baja, tarifa nueva, doble clic, segunda renovación, pago y recibo,
SIREB caído al consultar y al registrar, eliminar).

Probado el 02/10/2026 con SIREB simulado (`Http::fake`) dentro de transacciones
deshechas: los cuatro documentos registran su liquidación, se aprueban al darlos
por pagados, emiten su recibo con la boleta y no duplican al reintentar; corregir
y eliminar anulan. La consulta real (`GET /liquidaciones/{id}`) se probó contra
test.sireb. **Falta pagar una de punta a punta en test.sireb.**

## El registro de cada llamada — `storage/logs/sireb-AAAA-MM-DD.log`

Desde el 09/10/2026 cada pedido a SIREB **y el del token a Ibare** queda en un
archivo propio, uno por día, que se guarda 90 días (`LOG_SIREB_DIAS`). Lo escribe
`SirebService::registrar()`, llamado desde `pedir()` y `token()`: no hay forma de
hablar con SIREB sin pasar por ahí.

| Nivel | Cuándo | Ejemplo |
| --- | --- | --- |
| `INFO` | contestó bien (2xx) | `OK GET …/liquidaciones/7f3a… → 200 en 840 ms` |
| `WARNING` | contestó que no (4xx/5xx) | `ERROR POST …/oauth/token → 401 en 202 ms` |
| `ERROR` | no contestó (timeout, sin conexión) | `SIN RESPUESTA POST …/oauth/token en 2203 ms` |

Cada línea lleva `quien` (el funcionario, o «automático» si fue un comando), lo
`enviado` y la `respuesta` de SIREB tal cual —o el `error` de cURL si no hubo—.
`client_secret`, `access_token`, `refresh_token` y `password` salen como `***`;
una respuesta de más de 20.000 caracteres (una página del catálogo) se recorta.
Además van ahí los dos avisos con contexto del trámite: `LiquidarSirebService`
(«NO SE REGISTRÓ la liquidación de …») y `OtorgarCupoService` («SIN PRECIO para
el tramo …»).

Un reintento de `Http::retry()` no deja una línea por intento: queda la respuesta
final, con el tiempo total.

**Se lee desde el panel**: Seguridad › Registro SIREB (`RegistroSirebController`,
permiso `sireb.ver`; descargar el archivo, `sireb.exportar`). `App\Sireb\RegistroSireb`
parte cada línea; si cambia el formato del mensaje en `registrar()`, cambia
también su expresión regular, o las filas pasan a salir como «Aviso».

## Lo que falta

- Probar de punta a punta contra test.sireb: cargar el pago desde El Pescador, validarlo
  allá, ver la aprobación; y dejar vencer una liquidación sin pago.
- Confirmar con Recaudaciones qué pasa si la liquidación vence con un pago en
  revisión: ¿sigue `pendiente` o pasa a `vencida`? Hoy El Pescador la deja pendiente.
- Comprobar el cron de Laravel para la revisión periódica de pagos.
- La guía de piscicultura: su 50% no viaja a SIREB.
- Ver la imagen del comprobante: SIREB tiene que exponerla (un `comprobante_url`
  en el `Pago` o un endpoint de descarga). Pedirlo al equipo de Recaudaciones.
- ~~*(23/11/2026)* Test rechazaba a `sedag` con `403 SISTEMA_NO_HABILITADO`~~ ✅ reactivada
  el 24/11/2026.
- En producción quedan el webhook (probado en test el 03/12/2026), las credenciales de
  Paititi y la pasarela QR real. Ver [PAGO-QR.md](PAGO-QR.md#lo-que-hay-que-pedirle-al-equipo-de-sireb).
- *(02/12/2026)* Pago observado: confirmar con Recaudaciones si un pago por QR también
  se puede observar; cuántos días después de confirmado puede pasar (la revisión diaria
  mira 90); qué pasa con la liquidación si vence mientras el pago está observado; y si
  pueden mandar el motivo de la observación (hoy el contrato no lo trae).
- *(23/11/2026)* Cosas nuevas del contrato que El Pescador todavía no usa: mandar
  `precio_unitario` al registrar (SIREB responde `422 PRECIO_DESACTUALIZADO` en vez
  de cobrar otro monto) y cargar el depósito de una liquidación **vencida** si se
  pagó hasta el día del vencimiento (hoy El Pescador solo carga sobre una `pendiente`).
