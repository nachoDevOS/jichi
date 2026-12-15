# Qué falta y qué sigue abierto

> Reescrito el 27/09/2026 y puesto al día con el código el 03/10/2026. Lo del
> modelo anterior (trámites, rubros, el recibo armado al vuelo) y lo ya resuelto
> están en el historial de git.

---

## 🟠 Coolify: renombrar las variables `JICHI_*` a `PESCADOR_*` y `APP_NAME` — 08/12/2026

El sistema se llama «El Pescador» también por dentro: `config/pescador.php`, variables `PESCADOR_*`,
comandos `pescador:*`. **Mientras tanto no se rompe nada**: si falta la `PESCADOR_X`, se lee la
`JICHI_X` (`config/pescador.php`, con prueba en `TopeArchivoTest`). En Coolify, cambiar el NOMBRE
(el valor queda igual) de las que estén cargadas y **redesplegar**:

| Antes | Ahora |
| --- | --- |
| `APP_NAME=Jichi` | `APP_NAME="El Pescador"` (valor nuevo) |
| `JICHI_SEED_PASSWORD` | `PESCADOR_SEED_PASSWORD` |
| `JICHI_DATOS_DE_PRUEBA` | `PESCADOR_DATOS_DE_PRUEBA` (en Coolify no debería estar) |
| `JICHI_POR_PAGINA` | `PESCADOR_POR_PAGINA` |
| `JICHI_ARCHIVO_MAX_MB` | `PESCADOR_ARCHIVO_MAX_MB` |
| `JICHI_COMPROBANTE_PAGO_MAX_KB` | `PESCADOR_COMPROBANTE_PAGO_MAX_KB` |
| `JICHI_APP_CLAVE_OBLIGATORIA` | `PESCADOR_APP_CLAVE_OBLIGATORIA` |
| `JICHI_APP_VERSION_MINIMA` | `PESCADOR_APP_VERSION_MINIMA` |
| `JICHI_APP_PEDIDOS_POR_IP` | `PESCADOR_APP_PEDIDOS_POR_IP` |

**No se cambian**: `IBARE_CLIENT_ID=jichi` (es el cliente registrado en Ibare), `DB_DATABASE`,
`AWS_BUCKET` (el bucket es real) y las `SIREB_*`. La cookie y la caché siguen `jichi-*` a propósito
(`config/session.php`, `cache.php`): cambiar `APP_NAME` no cierra sesiones. Cuando ya no quede
ninguna `JICHI_*` en Coolify, se puede sacar la lectura de la vieja.

## 🔴 Territorio de toda Bolivia: rearmar la base — 08/12/2026

`TerritorioSeeder` carga ahora los nueve departamentos del Excel «Codigos Bolivia» (OEP 2026:
112 provincias, 343 municipios, 3.774 localidades). El esquema no cambió, pero **sobre una base
que ya tenga el Beni viejo no alcanza con volver a sembrar**: el seeder no toca un código existente,
y el OEP 2026 recodificó San Ignacio de Moxos y San Andrés (el TIM pasó a municipio `080502`), así que
27 localidades quedarían con el nombre de otro lugar. Va `php artisan migrate:fresh --seed`, también
en Coolify si ya se sembró allá. **Y fuera del Beni ahora se piden los cuatro niveles** en el
domicilio y en la ruta de la guía (panel, portal y app): la regla mira si hay datos cargados.

## 🔴 Ruta de la guía por Territorio: rearmar la base y publicar la app después — 05/12/2026

`guias_movimiento` cambió (ocho FK a Territorio, `_municipio` y `_localidad` en vez de
`_distrito`). En la base de trabajo las dos tablas de guías estaban vacías y ya se rearmaron
idénticas a su migración; cualquier otra base va con `php artisan migrate:fresh --seed`.
**La app BeniDigital nueva se publica DESPUÉS de desplegar el sistema**: sin `territorio` en
`GET /guias/nueva` su paso «Ruta» no tiene departamentos. El sistema sigue aceptando la ruta
escrita de la app anterior (`PedirGuiaRequest::$comoTexto`); retirarlo cuando la nueva esté en
todos los celulares.

## 🟡 Guía: pescadores con autorización pero sin faena pagada — 04/12/2026

Desde hoy solo se le compra a un pescador que pagó al menos una faena (REGLAS-NEGOCIO.md). Quien
tenga autorización vigente pero nunca sacó una faena queda sin poder vender hasta que pague una:
ventanilla va a ver «nunca pagó un permiso de faena». Las guías ya registradas no se tocan. En la
base de trabajo pasa con los beneficiarios de prueba (ninguno tiene faenas).

## 🟠 Coolify: renombrar `JICHI_ARCHIVO_MAX_KB` a `PESCADOR_ARCHIVO_MAX_MB` — 04/12/2026

El tope de archivos pasó a megas (`PESCADOR_ARCHIVO_MAX_MB=3`, acepta `2.5`). La variable vieja ya no
se lee: si sigue en Coolify, se ignora y el tope queda en 3 MB. El responsable la renombra allá.

## 🔴 Territorio: hay que rearmar la base — 04/12/2026

Tablas nuevas `provincias`, `municipios`, `localidades` y dos columnas en `departamentos` (`cuencas` se quitó).
Va `php artisan migrate:fresh --seed` (siembra el Excel con `TerritorioSeeder` y el permiso
`territorio.*`). **Además `beneficiarios` cambió** (04/12/2026): el domicilio son cuatro FK a
Territorio y ya no hay `ciudad` ni `provincia` de texto. `config('pescador.provincias')` queda solo
para la página pública y la factoría.

## ✅ Tipos de embarcación: base rearmada — 04/12/2026

`aprovechamientos_pesq` lleva `tipo_embarcacion_id` (FK a la tabla nueva `tipos_embarcacion`).
Va `php artisan migrate:fresh --seed`: siembra los seis tipos (`TipoEmbarcacionSeeder`, también en
producción) y los permisos `tipos_embarcacion.*`. Sin tipos activos no se registra ninguna
autorización. Probado con la suite completa sobre PostgreSQL y SQLite.

## 🟡 El buscador con «%» o «_» no encuentra nada en SQLite — 04/12/2026

Los buscadores escapan los comodines con `\%` y `\_` (`AsociacionController`, `GuiaController`,
`ReciboController`, `UsuarioController`, `TipoEmbarcacionController`, `Beneficiario::scopeBuscar`).
PostgreSQL toma `\` como escape del `LIKE` por defecto; SQLite no, sin un `ESCAPE ''`, así que
buscar «100%» da cero filas en desarrollo con SQLite y en las pruebas. En producción no pasa.
Arreglo de fondo: un `Sql::comoLike()` que agregue el `ESCAPE` en los dos motores.

## 🟠 Clave de la app (`X-App-Key`): generarla en cada servidor — 04/12/2026

Desde hoy la API de la app rechaza todo pedido sin una clave activa (`401 app_no_autorizada`),
el ingreso incluido. **La app que ya está instalada deja de entrar** hasta compilarla con la clave.
Ver [api/seguridad.md](api/seguridad.md) § 5.

- [ ] Local: Seguridad › Claves de la app › generar, ponerla en `config/pescador.local.json` de la
      app (`SEDAG_APP_KEY`) y probar en el celular.
- [ ] `paiche-dev` y producción: lo mismo, después del deploy (cada servidor, su clave).
- [ ] Más adelante: **Play Integrity / App Attest** cuando la app esté en la tienda (la clave sola
      se puede sacar del APK).
- [ ] Más adelante: Redis para el caché (`CACHE_STORE=database` hace que cada contador del tope
      escriba en PostgreSQL) y un límite en Traefik o Cloudflare contra ataques desde muchas IP.
- [ ] CORS de `api/*` abierto y Reverb con `allowed_origins => ['*']`: cerrarlos (seguridad.md § 3, C).

---

## 🟠 Reverb (aviso de aprobación en vivo): falta probarlo en el contenedor — 03/12/2026

Hecho y probado en local de punta a punta del lado del servidor: un cliente se conectó a
Reverb, se autorizó en `private-panel` y recibió `tramite.aprobado`. En el navegador, la
tarjeta sale en todas las pantallas del panel y la ficha del trámite se actualiza sola
(probado por el responsable). Ver
[modulos/TIEMPO-REAL.md](modulos/TIEMPO-REAL.md).

**Falta:**
- **Probar a mano la recarga en vivo** de cada pantalla (TIEMPO-REAL.md, sección 5): con el
  listado de faenas abierto, la ficha del titular o el tablero, pagar un trámite en Paititi y
  ver que se actualiza a los ~2 s sin F5. Las pruebas no ven el navegador.
- **Probar a mano la escena del portal web** (TIEMPO-REAL.md, sección 6): entrar al portal con
  la cuenta del titular, dejar «En curso» abierto y pagar su trámite (QR o desde el panel).
  Tiene que salir «¡Su trámite fue aprobado!» en el centro y la lista ponerse al día; con la
  ventana del QR abierta, la ventana se cierra sola. La escena se miró en Chromium con datos
  armados, no todavía de punta a punta con Reverb.
- **Construir la imagen** y comprobar que s6 levanta Reverb y que nginx pasa `/app/`
  (`docker/`). Docker estaba apagado.
- **Coolify**: las variables `REVERB_*` y las `VITE_REVERB_*` como Build Variable, y redesplegar.

**Decidido (03/12/2026):** sin consulta periódica de respaldo, ni en el panel ni en el portal
(el `usePoll` de 60 s del portal se quitó ese día, opción A del responsable). Si Reverb se cae,
los avisos de ese rato se pierden (los trámites quedan aprobados igual). s6 lo vuelve a
levantar solo.

## 🟠 Pago observado por Tesorería: hecho en El Pescador, falta confirmar con SIREB — 02/12/2026

Si Tesorería observa un pago ya confirmado, el trámite **sigue aprobado** y el panel lo
avisa en la ficha y en el tablero, sin botones; cuando SIREB lo vuelve a dar por pagado,
queda «regularizado». El portal y la app no lo muestran. Ver
[modulos/SIREB.md](modulos/SIREB.md#pago-observado-por-tesorería-02122026).

**Sin migración:** la marca va en `sireb_envio.observacion`. **El comando nuevo**
`pescador:revisar-pagos-observados` corre a las 06:00 con el mismo cron de Laravel.

**Falta, con Recaudaciones:**
- Probarlo en test: que un encargado observe un pago y ver llegar el aviso.
- ¿Un pago por QR también se puede observar?
- ¿Hasta cuántos días después de confirmado? La revisión diaria mira 90
  (`SIREB_DIAS_OBSERVACION`).
- ¿Qué pasa con la liquidación si vence mientras el pago está observado? Hoy el aviso
  dice «acérquese a Recaudaciones».
- ¿Pueden mandar el motivo? El contrato no lo trae; el aviso dice «no cuadra con el banco».

## 🔴 Origen del trámite: hay que rearmar la base de trabajo — 26/11/2026

Columna nueva **`origen_tramite`** (ventanilla / portal web / app) en las migraciones de
`aprovechamientos_pesq`, `carnets`, `permisos_faena` y `guias_movimiento` (regla 12). Ver
[MER.md](MER.md#41-origen-del-trámite-26112026). **Hasta rearmar la base, registrar
cualquier trámite revienta** con `column "origen_tramite" … does not exist`:

```sh
php artisan migrate:fresh --seed
```

Verificado sobre SQLite descartable: mismos 66 índices, columna justo antes de
`created_at`. **Las filas que ya existen se pierden**; si hay que conservarlas, el origen
de cada una se deduce de su auditoría de creación (`auditorias.url`: `/panel/…`,
`/mi-cuenta/…` o `/api/v1/portal/…`). En la base de trabajo del 26/11/2026 eran 23: 8
autorizaciones y 2 carnets de ventanilla, 13 faenas de la app.

Queda abierto: **filtrar por origen en los listados** del panel (hoy solo en Reportes; en
los listados se ve, debajo de «Registrado»), y que la app BeniDigital lo **muestre** (ya
le llega en el JSON).

---

## 🔴 Pago por QR: hecho del lado de El Pescador, falta SIREB — 23/11/2026

El Pescador pide el QR a SIREB, lo muestra (real o de prueba), se entera del pago y
aprueba; el webhook está listo en `/api/sireb/eventos`. Ver
[modulos/PAGO-QR.md](modulos/PAGO-QR.md). **Falta, todo del lado de SIREB:**

1. ~~Reactivar la credencial `sedag` en test.sireb~~ ✅ 24/11/2026: reactivada, y el
   pago simulado se probó de punta a punta (QR → «Simular pago» → aprobado con recibo).
2. Dar de alta `{APP_URL}/api/sireb/eventos` y entregar el secreto
   (`SIREB_WEBHOOK_SECRETO`): ✅ **en test, 03/12/2026** (un pago confirmado aprobó y emitió
   el recibo en el mismo segundo). **Falta en producción.** Sin eso funciona igual, más
   lento: espera al comando de cada 10 min.
3. Credenciales de `sedag` en Paititi (`https://paititi.beni.gob.bo`).
4. La pasarela real en Paititi: hasta entonces producción responde `503` y El Pescador
   ofrece el depósito. **En El Pescador no hay que cambiar nada ese día.**

Probado en test el 24/11/2026 por el responsable: QR, «Simular pago (prueba)» y
aprobación. El webhook, probado en test el 03/12/2026.

✅ **El `pago_rechazado` (03/12/2026): «Depósito observado por Recaudaciones».** Opción a:
se guarda el aviso, sale en vivo en el panel (tarjeta ámbar) y en el portal web (ventana al
centro), y el portal y la app explican que lo revisan de nuevo. Ver
[modulos/SIREB.md](modulos/SIREB.md#depósito-observado-el-pago_rechazado-03122026).
Probado en test.sireb el 03/12/2026: el aviso llega (con `pago.id`, **sin número de boleta**)
y el pago sigue en la consulta como `observado`. **Falta en Paititi:** que el titular pueda
cargar otra boleta después de un rechazo —hoy SIREB responde `PAGO_YA_EXISTE`—, que el esquema
del pago incluya `observado`, y que el aviso traiga la boleta.

✅ **El comprobante obligatorio del pago manual (HU-104 de SIREB, 03/12/2026).** «Cargar pago»
va en multipart con un archivo y la fecha del depósito; El Pescador guarda copia. Se aprovechó
para cargar sobre una liquidación vencida si el depósito es de hasta el vencimiento. Ver
[modulos/SIREB.md](modulos/SIREB.md#cargar-el-pago-desde-jichi). **Falta probarlo contra
test.sireb** (las 9 pruebas usan SIREB simulado).

El peso del comprobante va por `.env` desde el 04/12/2026 (`PESCADOR_COMPROBANTE_PAGO_MAX_KB=5120`;
tope: los 5 MB de SIREB). En Coolify no hace falta tocar nada: el arranque del 04/12/2026 dice
`Upload Limit: 100M` (el de fábrica de la imagen; el 4M/6M de `docker-compose.yml` es solo local).

---

## 🟠 App BeniDigital: lista del lado del sistema, falta probar y configurar — 25/11/2026

La API de la app (`/api/v1/portal`, ver [api/README.md](api/README.md)) vive en carpetas
`ApiApp/`: ingreso, inicio, en curso, faena y guía en línea, `GET /tramites/{codigo}/estado` y
«Mi perfil». **Alcance:** pedir faena y guía, pagarlas por QR y ver su perfil. **El QR la app lo paga directo en SIREB**
(API pública); este sistema solo aprueba cuando SIREB dice «pagada». Con `Idempotency-Key`,
tokens que vencen a los 90 días sin uso y 60 pedidos por minuto por cuenta. Falta:

- **Probar en test** que la API pública de SIREB cobra las liquidaciones que registra el SEDAG
  (un `codigo_pago` de una faena pedida en línea, en la pantalla de pago de la app).
- **Que SIREB dé de alta el webhook** (`/api/sireb/eventos`): sin él, si el titular cierra la app
  después de pagar, el trámite espera la consulta de cada 10 minutos.
- **Antes de producción** ([api/seguridad.md](api/seguridad.md) § 2): HTTPS, `APP_DEBUG=false`,
  no usar `SERVER_HOST=0.0.0.0` fuera de desarrollo, actualizar `symfony/filesystem` (aviso de
  `composer audit`).
- **Migrar** la tabla `personal_access_tokens` en cada base
  (`2026_11_19_084048_create_personal_access_tokens_table`).
- **Decidir con el responsable:** un comercializador puede reservar kilos de un pescador con
  guías que nunca paga (sin tope de pendientes, solo ventanilla las elimina).

---

## 🔴 PDF guardados: hay que migrar — 23/10/2026

Tabla nueva `documentos_emitidos`. En la base de trabajo (el `RolPermisoSeeder` borra el permiso
`documentos.regenerar`, que se probó y se quitó, si llegó a sembrarse):

```sh
php artisan migrate
php artisan db:seed --class=RolPermisoSeeder
```

Sin migrar, imprimir responde `relation "documentos_emitidos" does not exist`. Revisar en el
bucket que los PDF queden privados. Ver [modulos/DOCUMENTOS-EMITIDOS.md](modulos/DOCUMENTOS-EMITIDOS.md).

## 🟠 Vigencias configurables: la faena y el carnet no se cortan a la autorización — 12/10/2026

Desde Administración › Vigencias la autorización puede durar N días. Hoy nada
corta a sus hijos: una faena aprobada cerca del final puede desembarcar después
de que venza la autorización, y el carnet de pescador tiene su propia vigencia
(su `estaVigente()` mira si la autorización fue revocada, no su fecha). Falta
decidir si se cortan al vencimiento de la autorización.

## 🔴 Hay que volver a migrar: escala, tipos de carnet y productos ya no son tablas — 12/10/2026

Se quitaron `categorias_aprovechamiento`, `tipos_carnet` y
`productos_hidrobiologicos`. `aprovechamientos_pesq` perdió `categoria_aprov_id`
y `modalidad` y ganó `escala` (columna que se llamó `tramo` hasta el 13/10/2026); `carnets` perdió `tipo_carnet_id`; `guia_detalles`
perdió `producto_id` (el producto es `sireb_tarifa_id`). Hasta rearmar la base,
las pantallas responden `column "tramo" does not exist`. Hay que correr también
`php artisan db:seed --class=RolPermisoSeeder`: salió el permiso `catalogos.crear`.
Las filas de Aranceles (escala, carnet, faena, guía), **solo con su servicio**,
las trae el seeder; `aranceles_sireb` perdió `tarifa_sireb`.
Verificado sobre SQLite descartable (mismos 60 índices).

**Un carnet pendiente no frena a otro de la misma actividad.** «Un carnet vigente
por actividad» cuenta solo los `vigentes()`: se pueden registrar dos pendientes
para la misma persona. Ya pasaba antes del 12/10/2026; decidir si el pendiente
ocupa el lugar, como en la autorización (`enCurso()`).

**✅ Los kilos de la autorización salen de la escala** (13/10/2026): `rango_hasta`
de la tarifa de SIREB. **A revisar con Recaudaciones:** la escala de 1001 a 2000 kg
cobra 500 Bs, menos que la de 801 a 1000 (660 Bs), y la de 2001 a 3000 ya no está.

## ✅ Ibare ya entrega el token a El Pescador — 12/10/2026

El 09/10/2026 `POST /oauth/token` contestaba **401 `invalid_client`**. El
12/10/2026 el secreto del `.env` es el mismo que funciona en Postman, y El Pescador
saca el token y lee el catálogo (4 servicios: Aranceles, Autorización, Carnet,
Productos Guia). Si el 401 vuelve a salir desde el panel con el `.env` correcto,
mirar la trampa de `php artisan serve`, que congela el `.env` (CLAUDE.md).

## ✅ Precios de SIREB conectados — 30/09/2026

La autorización, el carnet, la faena y la guía piden el precio a SIREB al
emitirse (`TarifarioSireb::precio()`) y lo congelan. La escala es un servicio con una tarifa
por tramo, y `CatalogoSeeder` siembra las tarifas de los cuatro catálogos. Lo
que sigue abierto está en [modulos/SIREB.md](modulos/SIREB.md#lo-que-falta).

## 🔴 Hay que rearmar la base de trabajo — 03/10/2026 (y de nuevo el 08/10/2026)

**08/10/2026:** columna `sireb_historial` en `aprovechamientos_pesq`, `carnets`,
`permisos_faena` y `guias_movimiento`, y `aprovechamientos_pesq.sireb_tarifa_id`
pasó a `uuid`. Además, permiso nuevo `*.renovar-liquidacion` en los cuatro módulos:
`php artisan db:seed --class=RolPermisoSeeder`. Sin migrar, las fichas responden
`column "sireb_historial" does not exist`. Verificado sobre SQLite descartables
(mismos 60 índices que antes).

Cambiaron migraciones ya corridas (regla 12): la columna `nro` en
`aprovechamientos_pesq`, `carnets`, `permisos_faena` y `guias_movimiento`
(reemplaza a `numero_faena`, `numero_guia`, `nro_registro` y al id impreso), y
comentarios de columnas. Los estados `vencido` pasaron a `no_pagado`. **Hasta
correr `php artisan migrate:fresh --seed` la base de trabajo no coincide con el
código** y las pantallas responden `column "nro" does not exist`. Verificado
sobre SQLite descartables. Antes ya hacía falta por las columnas del portal
(`users.beneficiario_id`, `debe_cambiar_password`) y de Ibare (`users.mamore_id`).

## 🔴 El pago en SIREB: falta probarlo de punta a punta — 02/10/2026

Los cuatro documentos registran su liquidación en SIREB, el pago se puede cargar
desde El Pescador («Cargar pago»), y se aprueban solos cuando SIREB los da por pagados
(si la liquidación vence, siguen pendientes: 08/10/2026). Probado con SIREB
simulado y con la consulta real de una liquidación de test.sireb (solo lectura).
**Falta, contra test.sireb:** cargar un pago desde El Pescador, validarlo allá y ver la
aprobación y el recibo; dejar vencer una liquidación sin pago; eliminar un
pendiente y ver la anulación. Ver [modulos/PAGOS.md](modulos/PAGOS.md).

## 🟠 Lo que falta definir con Recaudaciones — 03/10/2026

- ~~Vencida con un pago en revisión~~ — **resuelto el 08/10/2026**: no existe. En
  SIREB una liquidación vence PORQUE no se pagó. **Cambió el 03/12/2026:** SIREB acepta
  sobre una vencida el depósito hecho hasta su vencimiento, y El Pescador lo carga.
- **La imagen del comprobante:** la API no la expone (el `Pago` trae N°, banco,
  fechas, monto y estado). Hace falta un `comprobante_url` o un endpoint.
- **Una liquidación anulada desde SIREB** deja el documento pendiente sin salida
  automática; se corrige o se elimina a mano.
- **El plazo de pago no se muestra en la ficha** («Pagar hasta…»): la fecha está
  en `sireb_envio.respuesta.fecha_vencimiento`.

## 🔴 En producción hace falta el cron de Laravel — 02/10/2026

*(08/10/2026)* **En Coolify:** «Scheduled Task» con `php artisan schedule:run` cada
minuto (ver DOCKER-TECNICO.md). No hace falta trabajador de cola: el portal corre
sus consultas después de la respuesta (`dispatchAfterResponse`).

`pescador:verificar-pagos` está programado cada 10 minutos en `routes/console.php`,
pero corre solo si el servidor tiene el cron de `php artisan schedule:run` (cada
minuto). Sin él nada se aprueba solo: queda el botón «Verificar pago» de cada
ficha.

## 🟠 La guía de piscicultura no viaja a SIREB con su descuento — 02/10/2026

La liquidación de la guía manda un ítem por renglón (tarifa por kilo × kilos):
SIREB cobra la tarifa entera. El 50% de piscicultura (`factorArancel()`) no
tiene cómo expresarse ahí. Hoy no pasa porque la casilla está oculta; antes de
reactivarla hay que acordar con Recaudaciones una tarifa propia de
piscicultura.

## ✅ «Registrar» la autorización vuelve a guardar — 02/10/2026

Se quitó el modo de solo verificación. `otorgar()` verifica la tarifa en SIREB
(`verificarPrecio()`) y, si está activa, guarda; si no, no guarda y el motivo
sale en el aviso rojo de arriba.

## ✅ El precio al emitir: endpoint definitivo de SIREB — 02/10/2026

`TarifarioSireb::precio()` pide la tarifa con `SirebService::tarifa($servicio, $tarifa)`
(`GET /api/v1/catalogo/servicios/{s}/tarifas/{t}`, sin caché) y exige solo la
tarifa `activo` (12/10/2026). Flujo completo en
[modulos/SIREB.md](modulos/SIREB.md#validación-de-la-tarifa-al-emitir).
Probado contra `test.sireb` y el tramo real; **falta probar desde las pantallas
los cuatro documentos**, incluido el caso de una tarifa dada de baja.

## 🟡 La guía hace una llamada a SIREB por tarifa distinta — 02/10/2026

Antes era una por servicio. Con SIREB de prueba cada llamada tardó ~3 s, así que
una guía con cinco productos de tarifas distintas puede tardar ~15 s en
registrarse. Medirlo en la pantalla; si molesta, se puede volver a agregar a
`SirebService` el pedido del servicio entero (`GET /catalogo/servicios/{id}`, se
quitó el 12/10/2026 por no usarse), que trae todas sus tarifas de una vez.

## 🟠 Portal del beneficiario: lo que quedó afuera a propósito — 28/09/2026

- **Imprime desde casa lo vigente** (autorización, faena y guía; el carnet no, se repone en ventanilla). La copia
  impresa no se distingue del papel de ventanilla: si la unidad quiere, se le
  agrega una marca «COPIA DEL TITULAR».
- **Sin trámites:** el portal solo consulta.
- **Sin «olvidé mi contraseña»:** se resetea en ventanilla.
- Las tarjetas se probaron con datos reales solo del lado del servidor
  (`ResumenPortal`). Después de migrar, conviene recorrer el portal de un
  beneficiario con carnet, faena y guía.

## 🟠 Separación de funciones: un solo rol

- **Hay un solo rol, `administrador`, con todos los permisos.** Aprobar ya no es
  de nadie —lo decide el pago validado en SIREB, 02/10/2026—, pero eliminar,
  revocar sigue siendo de cualquiera. Los permisos ya están repartidos por bloque
  —y desde el 05/10/2026 pago, reposición y asociaciones tienen el suyo—
  (`$lectura`, `$operacion`, `$supervision`, `$administracion`) y cada ruta
  declara su `permiso:`, así que el rol de ventanilla es una línea:

  ```php
  self::Operador => [...$lectura, ...$operacion],
  ```

- La clave `pagos.revisor_distinto` salió de `ConfiguracionSeeder` (ya no hay
  control de boletas en El Pescador). Si quedó en la tabla `configuraciones` de una base
  vieja, no la lee nadie.
- ✅ **Seguridad › Usuarios (15/12/2026).** El alta y la edición permiten elegir a
  la persona en [MAMORE](modulos/MAMORE.md), corregir el nombre y asignar el rol.
  Se retiró el modo de prueba. Si falla la consulta se puede ingresar el id a mano.

## ✅ Nada vence solo, y no hace falta — 03/10/2026

Ya no hay estado `vencido` ni comando diario: la **vigencia** se lee de las fechas
(`estaVigente()`, scopes `vigentes()` y `enCurso()`) y un aprobado queda
`aprobado` —en el filtro «Aprobado» de los listados aparecen también los que
pasaron su fecha, y es a propósito—. Desde el 08/10/2026 el plazo de **pago**
tampoco cambia el estado: con la liquidación vencida el trámite sigue pendiente
y se genera otra, o se elimina para liberar los kilos y el lugar.

## 🟠 Datos de desarrollo con 4 horas de corrimiento

El 27/09/2026 la zona horaria pasó de UTC a `America/La_Paz` (ver «Trampas» en
CLAUDE.md). Lo cargado antes quedó con `created_at` en hora UTC y ahora se lee 4
horas más tarde: un cobro de las 21:00 aparece a la 01:00 del día siguiente. Se
resuelve rearmando la base de desarrollo (`migrate:fresh --seed`).

## 🟡 NOTAS-CODIGO.md: puede quedar alguna mención suelta — 03/10/2026

Se sacaron las secciones de archivos borrados y las notas del circuito viejo, y
se reescribieron las de los estados. Puede quedar alguna palabra del modelo
anterior (trámite, rubro) dentro de una nota que vale en lo demás. Ante una
contradicción, mandan REGLAS-NEGOCIO.md y MER.md.

## 🟠 Pruebas y concurrencia

Las 92 pruebas del 12/10/2026 se perdieron al quedar fuera del repositorio.
**`tests/` va en el commit.** El 13/10 se retomaron con 29 de la guía. Al
15/12/2026 pasan 410, incluidas las de pagos, documentos, portal, API, MAMORE
y verificación pública. La suite usa SQLite en memoria y servicios simulados.
Queda probar la concurrencia de dos ventanillas en PostgreSQL.

## 🟠 El recibo no se puede anular

En el talonario de papel se anulaba escribiendo «ANULADO» sobre las tres copias.
Una vez emitido, el recibo digital queda. Está sin definir con la unidad —y con
Recaudaciones, que es donde está el pago— qué pasa con la plata en ese caso.

---

## ✅ Módulo del pescador — cerrado el 27/09/2026

Autorización de Pesca para Aprovechamiento Pesquero, carnet de pescador y
permiso de faena: circuito completo, cobro en SIREB, impresión de
los tres papeles, reserva de kilos y revocación (sin cascada: deja «sin efecto»
a carnets y faenas, ver REGLAS-NEGOCIO, Regla 5). La especificación está en
[REGLAS-NEGOCIO.md](REGLAS-NEGOCIO.md) y el diagrama en
`docs/diagramas/flujo-pescador.html`.

Quedan dos observaciones que **no bloquean** el trabajo de ventanilla:

- **Paiche:** es un tramo más de la escala de SIREB. La modalidad
  (`especie_especial`) se quitó el 12/10/2026 porque no cambiaba nada; si la
  unidad quiere otra dinámica, hay que volver a modelarla.
- **Reposición de carnet:** precio, adjuntos y vínculo entre carnets quedaron
  con decisiones por defecto; ver [REGLAS-NEGOCIO.md](REGLAS-NEGOCIO.md).

---

## Módulo del comercializador

Revisado de punta a punta el 27/09/2026.

### ✅ La escala es la de SIREB — 12/10/2026

Los 7 tramos del Art. 20 del Reglamento son las tarifas del servicio
«Autorización de Pesca» en SIREB. `CatalogoSeeder` solo siembra el id del
servicio en la fila `autorizacion` de `aranceles_sireb`.

### 🟠 Piscicultura: la casilla está OCULTA — 28/09/2026

El reglamento (Art. 22 VIII) da el 50% de la guía solo a comunidades indígenas y
campesinas, organizaciones e iniciativas familiares, durante **3 años** desde el
inicio de la producción y **con registro previo** en el SEDAG. El sistema lo
aplicaba a cualquiera que marcara la casilla, así que se ocultó
(`MOSTRAR_PISCICULTURA` en `campos-guia.tsx`). La lógica del descuento sigue
en el servidor. Para reactivarla hace falta un registro de piscicultores, y
conviene imprimir el descuento en la guía: hoy el papel no dice por qué el
importe es la mitad.

### 🟠 Falta el reporte por especie y por período

Es para lo que `guia_detalles` es una tabla aparte. La especie es una tarifa de
SIREB (`sireb_tarifa_id`, con índice), así que el reporte puede agrupar por ella
sin pelear con «Surubí» / «surubi» / «SURUBI».

### 🟠 Los precios por kilo de los productos son de PLANTILLA

Desde el 27/09/2026 la guía cobra el total de su cuadro D, así que el precio de
cada producto es plata. Desde el 12/10/2026 los productos y sus precios son las
tarifas del servicio de la guía en SIREB: se confirman allá, con Recaudaciones.

### 🟠 Los catálogos están sembrados con valores de PLANTILLA (afecta a los dos módulos)

`CatalogoSeeder` llena `asociaciones` (4) con valores de ejemplo, para que el
circuito se pueda recorrer en desarrollo. Los precios (escala, carnets, faena y
productos) viven en SIREB; el seeder solo pone los ids en `aranceles_sireb`.

Qué se supuso, para que se sepa qué hay que confirmar:

- Las asociaciones son nombres verosímiles, no el registro real del SEDAG.
- Los ids de servicio de `aranceles_sireb` son los de test.sireb.

Dos cosas al reemplazarlos:

1. El seeder usa `firstOrCreate` a propósito —para no pisar lo que la unidad
   ajuste desde el panel—, así que volver a correrlo **no** actualiza los
   valores. Hay que editarlos en la base o vaciar las tablas primero.

Mientras sigan siendo plantilla, `CatalogoSeeder` corre **solo fuera de
producción**. En cuanto sean los de la resolución, sube al bloque de siempre de
`DatabaseSeeder`.

Ver [docs/sesiones/09-2026/2026-09-18.md](sesiones/09-2026/2026-09-18.md).


---

## ✅ En el celular, los botones del encabezado ya no se salen — 23/10/2026

La fila de acciones de `BarraSuperior` tenía `shrink-0` y no se partía en
renglones. Ahora se envuelve: en el celular los botones bajan debajo del título.
Medido en la ficha de la autorización: a 390 px, `scrollWidth` = 390.

## 🟠 Cabecera del panel en pantallas de 375 px — 15/12/2026

En Chromium, la cabecera llega a 384 px de ancho en Nuevo usuario y Nuevo
beneficiario. Revisar el menú de la cuenta en ese tamaño. El formulario de
Usuarios y la lista de MAMORE caben dentro de los 375 px.

## 🟠 Ingreso con Ibare y búsqueda en MAMORE en producción

- Comprobar en el entorno de destino el cliente `jichi`, la dirección de retorno y
  los funcionarios habilitados en [Ibare](modulos/IBARE.md). El vínculo local es
  `users.mamore_id`. La credencial `sedag` para SIREB es independiente.
- **Problemas de Ibare que El Pescador no puede arreglar:** su login de funcionarios no
  tiene `throttle`, y el refresh token no vuelve a consultar el contrato
  (El Pescador no usa refresh, así que no lo afecta).
- **MAMORE en producción:** la credencial de desarrollo anda (15/12/2026). En Coolify
  falta cargar `MAMORE_TOKEN` y `MAMORE_ORIGIN` con el dominio de producción registrado.
  Ver [MAMORE](modulos/MAMORE.md#credencial-y-origen).

## 🟠 QR de verificación — antes de imprimir un lote

- ✅ **15/12/2026.** Los cinco documentos usan
  `{APP_URL}/{trámite}/verificar?code=<liquidación>`. Siguen funcionando
  `/verificar?code=<trámite>` y `/verificar/<trámite>`. Se leyeron los QR de
  ambas caras del carnet y de la autorización a 300 dpi. Ver [medidas](modulos/CARNETS.md#cuánto-mide-y-cómo-se-comprobó-15122026).
- ✅ **Largo resuelto.** `sireb_codigo_publico` tiene 11 caracteres Crockford
  Base32, diez más un verificador. [SIREB](modulos/SIREB.md#el-código-público-en-los-documentos)
  lo entrega como `XXXX-XXXX-XXX` y el QR lo lleva sin guiones.
- **Publicar la versión nueva de la app BeniDigital que toma el trámite del camino.**
  Para la versión instalada, la [API de guías](api/portal.md#get-autorizacionescodigo--el-pescador-que-le-vendió)
  reconoce la liquidación vigente de la autorización.
- **Probar el plástico impreso** con el dominio definitivo y un teléfono.
- **Antes de imprimir**, comprobar que `APP_URL` tenga el dominio público. Una
  dirección local queda grabada en el PDF aunque cambie la configuración después.

---

## 🟠 Falta cargar quién firma el dorso del carnet — 22/09/2026

El carnet ya se imprime de los dos lados; el dorso lleva el reglamento del SEDAG
y el recuadro de la firma. Ver
[docs/modulos/CARNETS.md](modulos/CARNETS.md) §6 bis.

**`carnet.firmante_nombre` se siembra VACÍO a propósito** —estampar el nombre de
quien ya no está en el cargo es peor que no poner ninguno—, así que hoy el dorso
sale con el cargo y sin nombre. Hay que cargar el del Gobernador en curso.

Las dos claves son nuevas en `ConfiguracionSeeder`, así que hasta correrlo no
existen en la base. El cargo tiene valor por defecto en el controlador y el
dorso sale completo igual; lo único que falta es poder editarlos:

```sh
php artisan db:seed --class=ConfiguracionSeeder
```

> ⚠️ **Ese seeder usa `updateOrCreate`:** vuelve a escribir TODAS las claves con
> el valor de la lista. Si alguna se ajustó a mano en la base, se pierde. Para
> sumar solo las dos nuevas, `firstOrCreate` sobre esas claves.

**Y dos cosas del dorso quedaron sin resolver:**

- En el plástico de papel hay además una **franja blanca al pie**, a la
  izquierda del recuadro de la firma. No se reprodujo porque en la foto está
  cortada por el borde y no se ve qué lleva impreso —puede ser el borde blanco
  de la tarjeta—. Hay que mirar un plástico de cerca.
- La regla 5 dice **«dictadas por el DDAG - BENI»**. En la foto la sigla está
  borrosa y podría ser UDAG. Confirmar con la unidad antes de imprimir un lote.

---

## 🟢 La portada institucional ya existe — 22/09/2026

`/` dejó de redirigir al login y abre el sitio público: servicios, pasos,
verificación, preguntas y contacto. Ver
[docs/sesiones/09-2026/2026-09-22.md](sesiones/09-2026/2026-09-22.md).

Tres cosas quedaron abiertas a propósito:

### 🟠 Los textos de la portada están escritos en el código, no en la base

Servicios, pasos y preguntas viven como constantes dentro de sus componentes.
Es lo correcto hoy —son la especificación de `REGLAS-NEGOCIO.md`, no un dato que
la unidad edite—, pero el día que quieran cambiar una respuesta sin tocar código
hay que moverlos a `configuraciones` o a una tabla propia.

### 🟠 El texto «Sobre el SEDAG» es una BASE — 28/09/2026

La portada se rediseñó con la paleta «Ríos del Beni» y ganó la sección
`#sedag` (`components/publico/institucional/sedag.tsx`). Su texto —qué es el
SEDAG y las cuatro tareas de la Unidad de Pesca— se escribió sin cifras ni
fechas, pero **no es el oficial**: hay que confirmarlo con la unidad o
reemplazarlo por su misión y visión. Las cifras del hero y la franja de
especies sí son reales: salen de `pescador.provincias` y del catálogo de productos.

### 🟠 `municipio.horario` no está en el seeder

La portada lo lee con un valor por defecto («Lunes a viernes, de 08:00 a
16:00»), así que se dibuja igual, pero no se puede cambiar desde el panel hasta
que la clave exista. Va a `ConfiguracionSeeder` con `publico = true`, y después
hay que correr `php artisan db:seed --class=ConfiguracionSeeder`.

### 🟠 Los contadores públicos se dejaron fuera

Se evaluó mostrar carnets vigentes, permisos emitidos y kilos autorizados.
Publicar volumen operativo es una decisión del responsable, no técnica, y además
son consultas agregadas que habría que cachear. El hueco está listo en la
portada, entre servicios y pasos.

### 🟠 El sitio público no se indexa bien

Inertia pinta la portada en el navegador, así que un buscador que no ejecute
JavaScript ve una página vacía. Hoy no importa —se llega por el dominio o por el
QR—, pero si se quiere que aparezca en Google hay que activar SSR o servir la
portada desde Blade.


---

## Módulos que faltan

### Reportes

✅ **Por tipo de servicio y rango de fechas (24/11/2026)**, con Excel y PDF. Ver
[modulos/REPORTES.md](modulos/REPORTES.md). 🟠 **Sin permiso propio**, a pedido del responsable.

De lo que se había listado, queda:

- Recaudación por tipo de documento y por período, exportable a Excel.
- Padrón de carnets vigentes de una gestión, para imprimir.
- Kilos autorizados y consumidos por autorización; carga por producto de las
  guías (ver «Falta el reporte por especie y por período», arriba).

Por dónde empezar: copiar el patrón de `BeneficiarioController::index()`
—filtros + `Paginacion` + `through()`— y exportar a Excel con un paquete a elegir
(`maatwebsite/excel` se retiró el 03/10/2026: nadie lo usaba). El libro de recibos ya existe (`/panel/recibos`).

### Configuración

Aparece en gris en el menú. La tabla `configuraciones` existe y está sembrada;
falta la pantalla para editarla agrupada por `grupo`, subir el logo y el escudo
(tipo `archivo`).

> Al construir usuarios, se pensó exigir que el correo del funcionario termine en
> el dominio de la Gobernación (`beniautonomo.gob.bo`). La clave de configuración
> que lo iba a encender (`pescador.dominio_institucional`) se quitó el 08/10/2026
> porque nadie la leía: va de nuevo con el módulo.

---

## Orden sugerido

1. Rearmar la base, probar el pago en SIREB de punta a punta y dejar el cron de
   Laravel en el servidor.
2. Asignar el rol de ventanilla en Seguridad › Usuarios antes de poner el sistema
   en manos de varias personas.
3. Definir con Recaudaciones lo de la vencida con pago, la imagen del comprobante
   y mostrar el plazo de pago en la ficha.
4. Confirmar los catálogos contra la resolución (los precios ya son plata).
5. Reportes.
6. Configuración.
