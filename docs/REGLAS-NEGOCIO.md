# Reglas de negocio y funcionales — Sistema El Pescador

> **Definidas por el responsable del proyecto el 20/09/2026.** Es la
> especificación: cuando el código y este documento no coincidan, **manda este
> documento** y lo que falta es trabajo por hacer —anotado al final—.
>
> El esquema que las sostiene está en [MER.md](MER.md).

---

## Paso 1 — El registro base (Beneficiarios)

- Todo trámite del sistema nace a partir de una persona registrada en la tabla
  **`beneficiarios`**.
- Se identifica de manera única por su número de carnet de identidad (`ci`), que
  incluye de forma opcional su **complemento** y el departamento de expedición
  (**`expedido`**).
- Almacena de forma rigurosa los datos personales —nombres, apellidos, fecha de
  nacimiento, género y nacionalidad— y los datos de contacto o ubicación
  —domicilio (departamento, provincia, municipio y localidad, elegidos de Territorio, más
  barrio y calle), teléfono y correo—.
- Cuenta con **borrado lógico** (`deleted_at`) para preservar la integridad
  histórica de los registros ante auditorías o trámites pasados.

## Paso 2 — La extracción y la «Bolsa Madre» (Aprovechamiento Pesquero)

- Este módulo aplica **exclusivamente para pescadores**.
- Está regulado por la **escala del reglamento**, que vive en Recaudaciones
  (SIREB): *(12/10/2026)* **cada tarifa del servicio «Autorización de Pesca» es
  un tramo**, con su precio. El servicio se elige en Catálogos › Aranceles;
  El Pescador no guarda la escala. Sin respuesta de SIREB no se otorga.
- Cuando un pescador solicita un cupo se genera un registro en
  **`aprovechamientos_pesq`** que **copia** de la escala elegida su etiqueta
  (`escala`), su `rango_hasta` (`volumen_total_kg`) y el precio. **Los kilos
  autorizados son el `rango_hasta`** (13/10/2026): ventanilla no los escribe, y
  se imprimen en la autorización («Volumen Establecido»), el recibo y el carnet.
- Su ciclo de vida pasa por los estados `pendiente`, `aprobado` y `revocado`
  (`no_pagado` se quitó el 08/10/2026; `agotado`, el 12/10/2026). Sin kilos
  disponibles no hay estado nuevo: la guía simplemente se frena.
  Pasa de `pendiente` a `aprobado` cuando SIREB confirma el pago; si la
  liquidación vence sin pago, **sigue `pendiente`** (ver Paso 6). **La vigencia no es un estado**: pasada su fecha sigue
  `aprobado`, y si vale hoy lo dicen las fechas.
- *(03/10/2026)* **El tramo de la escala no se cambia nunca**, en ningún estado:
  ni los kilos, ni el monto, ni las fechas. Corregir el borrador cambia **solo el
  tipo de embarcación**, así que no toca la liquidación de SIREB. Si el tramo se
  eligió mal, se elimina y se otorga de nuevo, con el motivo escrito.
- *(04/12/2026)* **El tipo de embarcación se ELIGE del catálogo** (Parámetros › Tipos
  de embarcación), ya no se escribe. La autorización copia el nombre: renombrar el
  tipo no cambia lo entregado. Uno usado no se elimina, se desactiva.

### Una autorización vigente por persona, y la revocación — 27/09/2026

El documento se llama siempre **Autorización de Pesca para Aprovechamiento
Pesquero** (nunca «autorización de pesca» a secas).

**Regla 1 — Una sola a la vez.** Una persona no puede tener dos autorizaciones
que la ocupen al mismo tiempo. Ocupa el lugar la que está `pendiente` o
`aprobado` **y** todavía en fecha. Mientras exista una así, no
se otorga otra.

**Regla 2 — Qué libera el lugar.** Se puede otorgar una nueva cuando la
anterior está:

| Estado de la anterior | ¿Se otorga otra? | Por qué |
| --- | :-: | --- |
| `pendiente` en fecha | ✘ | Es un trámite en curso: se corrige o se elimina, no se duplica |
| `aprobado` en fecha | ✘ | Está vigente |
| `aprobado` con la fecha pasada | ✔ | Ya no está vigente, aunque siga diciendo «aprobado» |
| `revocado` (aunque siga en fecha) | ✔ | La unidad la dio de baja |

**Regla 3 — Revocar.** La unidad puede **revocar** una autorización `aprobado`
antes de su vencimiento. Pide permiso `aprovechamientos.revocar`
(supervisión), motivo escrito de al menos 10 caracteres y la casilla de
confirmación; el motivo queda en `auditorias`. **No se revierte.** Una
`pendiente` se elimina y una no pagada nunca autorizó nada: ninguna de las dos se
revoca.

**Regla 4 — Qué deja de poder hacerse con una autorización revocada:**

- **No se emiten carnets con ella.** Deja de aparecer para elegir en el
  formulario del carnet, y si la revocan mientras un carnet espera el pago,
  ese carnet ya no se aprueba.
- **No se emiten faenas** con ella. Si una faena esperaba el pago, ya no se
  aprueba.
- **No se imprime** la autorización (mismo criterio que el carnet revocado).
- La verificación pública la muestra como **no vigente: revocada**.

**Regla 5 — Revocar la autorización NO reescribe sus carnets ni sus faenas:
los deja SIN EFECTO** *(decidido el 27/09/2026; reemplaza a la cascada que se
había implementado ese mismo día)*.

Revocar cambia **una sola fila**: la de la autorización. Sus carnets y faenas
conservan el estado que tenían —`aprobado`—, pero **dejan de estar vigentes**
porque su vigencia se calcula mirando al padre:

> Un carnet o una faena vale hoy si **su propio estado y su fecha** lo permiten
> **y** su Autorización de Pesca para Aprovechamiento Pesquero **no está
> revocada**.

Un documento así figura en todo el sistema como **«Sin efecto»** (en rojo): en
la ficha, en los listados y en la verificación pública, que dice «NO está
vigente: su Autorización de Pesca para Aprovechamiento Pesquero fue revocada».
No se imprime, no emite faenas y no ocupa el lugar de «un carnet vigente por
actividad» —si lo ocupara, la persona no podría sacar el carnet nuevo—.

**Revocar SOLO EL CARNET sigue sin tocar sus faenas** (una reposición por
pérdida): la faena aprobada vale hasta su desembarque, porque su autorización
sigue viva. Lo único que deja sin efecto a todo es revocar la bolsa madre.

Las faenas y carnets **pendientes** de una autorización revocada no se
aprueban aunque se paguen en SIREB: ventanilla los elimina. El motivo queda **una sola vez**, en la auditoría de la
autorización.

**Regla 6 — Volver a pescar.** Hace falta una autorización **nueva** y un
carnet **nuevo** colgado de ella. Como el carnet viejo ya quedó revocado, no
traba la regla de «un carnet vigente por actividad».

**Ejemplos (Olga Acevedo):**

1. Tiene la de 300 kg aprobada, vence el 31/12/2026. El 15/10 pide otra →
   **rechazada**: «ya tiene un aprovechamiento vigente… hay que esperar a que
   venza o revocarlo».
2. La de 2026 venció el 31/12. El 10/01/2027 pide la de 2027 → **se otorga**.
3. Pierde el carnet N° 00004 con la faena 000007 en el agua hasta el 20/10 →
   se revoca el 00004: la faena queda **«Sin efecto»** hasta que se **apruebe**
   el 00006, emitido con la misma autorización. Desde ese momento la 000007
   **vuelve a estar vigente** sola, sin tocarla.
4. El 20/10/2026 revocan la de 300 kg. El carnet N° 00006 y la faena 000008 (en
   el agua hasta el 27/10) **siguen diciendo «aprobado» en la base**, pero
   figuran como **«Sin efecto»**: el QR dice que no están vigentes, no se
   imprimen y no emiten nada. Una faena que desembarcó el 30/09 figura como
   vencida, como antes.
5. Con la revocada, ventanilla intenta emitir un carnet o una faena →
   **rechazado**.
6. Ese mismo día pide una autorización **nueva** → se otorga; la paga en SIREB,
   queda aprobada, y emite un carnet nuevo sobre ella → se permite, porque el 00006 sin
   efecto ya no ocupa el lugar.

**Dónde vive:** `EstadoAprovechamiento::Revocado` y `permiteRevocacion()`,
`RevisarCupoService::revocar()`, `MotivoRequest`, la ruta
`PATCH /panel/aprovechamientos/{id}/revocar`, y los controles en
`Carnet::autorizacionRevocada()` / `PermisoFaena::autorizacionRevocada()` y los scopes `vigentes()` (la vigencia que mira al padre),
los controles en `OtorgarCupoService` (scope `enCurso()`),
`EmitirCarnetService::cupoUtilizable()`, `RevisarCarnetService::aprobar()`,
`EmitirFaenaService`, `RevisarFaenaService::aprobar()`,
`AprovechamientoPesq::puedeEmitirFaena()` / `puedeImprimirse()`,
`PermisoFaena::puedeImprimirse()` y `Carnet::motivoSinPermisos()`. Probado el 27/09/2026 contra los servicios reales
dentro de una transacción deshecha con `rollBack()`.

## Paso 3 — La identificación oficial (Carnets)

- El carnet es el **documento habilitante** que define el rol del actor mediante
  el campo **`tipo_actor`**: `pescador` o `comercializador`.
- **Regla para el pescador:** su registro debe estar vinculado
  **obligatoriamente** a un `aprovechamiento_id`. A partir de una misma «Bolsa
  Madre» el sistema permite gestionar y emitir los carnets necesarios.
- *(26/10/2026)* **La autorización tiene que estar APROBADA y en fecha** para
  registrar el carnet de pescador: una pendiente de pago no lo respalda.
  Ventanilla ni la ofrece para elegir, el portal dice «Primero tiene que
  aprobarse su Autorización de Pesca» y un carnet registrado antes sobre una
  pendiente no se aprueba hasta que se apruebe la autorización. Ver
  `EmitirCarnetService::cupoUtilizable()`, `RevisarCarnetService::aprobar()` y
  `TramitesDisponibles`.
- **Regla para el comercializador:** su `aprovechamiento_id` se registra en
  **NULL**, porque no realiza actividades extractivas.
- Todo carnet se clasifica según su **actividad** (`tipo_actor`: pescador o
  comercializador, que decide también su precio) y cuenta con el **aval
  obligatorio** de una asociación (`asociacion_id`), un **número de registro**
  (`nro`, seis dígitos, por gestión, asignado al aprobar) y un **código de
  verificación** único global (tabla `codigos`, ver Paso 7).
- **Circuito:** nace `pendiente` → se paga en SIREB → `aprobado`. Recién
  aprobado se imprime y habilita a trabajar. Un carnet pendiente se **elimina**.
- **Revocar** es dar de baja un carnet `aprobado` antes de su vencimiento, con
  motivo escrito (queda en la auditoría). No se revierte. Al escanearlo, la
  verificación pública lo informa como **no vigente**. *(25/09/2026)*
- **Revocar el carnet NO reescribe sus permisos de faena ni sus guías, pero
  estos valen solo si el titular tiene un carnet VIGENTE de esa actividad** —el
  suyo o el que lo reemplazó— *(27/09/2026; antes valían siempre)*. Es el caso
  de la reposición: se revoca el carnet perdido o dañado y, mientras el nuevo no
  esté **aprobado**, sus faenas o guías figuran **«Sin efecto»** y el QR dice
  «no vigente: el titular no tiene un carnet vigente que la ampare». Aprobado el
  nuevo, vuelven a valer solas hasta su propia fecha. Vale también en el cambio
  de año: una guía aprobada el 30/12 que vence el 04/01 no vale del 1 al 4 hasta
  que se apruebe el carnet de la gestión nueva. Revocar una guía, al revés, no
  toca el carnet. Ver `Carnet::amparaSusPapeles()`.
- **Una persona no tiene dos carnets vigentes de la misma actividad.** Para
  reponer uno perdido o dañado se revoca el actual y se emite otro con **la
  misma autorización de pesca**: no hace falta tramitar un cupo nuevo, y los
  kilos ya usados siguen descontados. Ver «Reposición», más abajo.

## Paso 4 — La operativa del pescador (Permisos de Faena)

- Depende **estrictamente del carnet** del pescador: cada permiso se vincula de
  forma directa **únicamente a un `carnet_id`**.
- Controla la salida mediante un **número de faena correlativo** (`nro`, seis
  dígitos, continuo) y registra los `kilos_extraidos` de cada salida.
- Esos kilos impactan **indirectamente** en el volumen total del aprovechamiento
  raíz al que está asociado el carnet.
- Vigencia por salida **configurable** (Administración › Vigencias, 12/10/2026):
  N días o hasta el 31 de diciembre; de inicio, 30 días. Al aprobarla,
  `fecha_salida` es ese día y `fecha_desembarque` el fin de esa vigencia. Estados `pendiente`,
  `aprobado` o `revocado` (este último
  es histórico: desde el 27/09/2026 revocar la autorización ya no lo escribe;
  la faena queda «sin efecto», ver Regla 5).
- **Calca el talonario «PERMISO POR FAENA».** El Área de Fiscalización y
  Control de la Actividad Pesquera autoriza a: la embarcación, de propiedad de,
  comandante de barco, matrícula naval N°, N° kardex, la región desde / hasta y
  la cantidad autorizada de pescado extraído en kg. Todos texto libre.
  *(23/10/2026)* **Todos obligatorios** —embarcación, propietario, comandante,
  matrícula naval, N° Kardex y región desde/hasta—, en el formulario y en
  `EmitirFaenaRequest` (también al corregir). Si la embarcación es del propio
  pescador, el propietario es su nombre (el formulario lo propone). Antes eran
  opcionales menos los kilos *(25/09/2026)*.
- **Las fechas NO las escribe ventanilla: las pone la aprobación.** La salida
  es el día en que se aprueba el permiso y el desembarque, al cumplirse la vigencia configurada. Así
  el plazo empieza a correr cuando el permiso realmente vale, no cuando se
  cargó. Aprobar exige además que la autorización de pesca siga en fecha.
  *(25/09/2026)*
- **Los kilos proponen todo lo LIBRE** de la autorización de pesca; ventanilla
  los baja si la salida autoriza menos. *(25/09/2026; «libre» desde el 27/09/2026)*
- **La faena NO descuenta** *(12/10/2026, confirmado el 13/10/2026)*. Sale con
  los `kilos_disponibles` que tenga la autorización ese día, copiados en
  `kilos_extraidos`. Ventanilla no los tipea. Lo que baja el cupo es la guía
  (paso 5).
- **No se registra la vuelta.** La faena termina en `aprobado`. *(25/09/2026)*
- **Circuito:** pendiente → se paga el arancel en SIREB → aprobado. Se imprime
  recién aprobada. Se puede emitir desde la ficha de la
  autorización de pesca, que ya trae el carnet aprobado del pescador.

## Paso 5 — La operativa del comercializador (Guías Únicas de Transporte)

- Aplica **exclusivamente** al traslado de producto por parte de los
  comercializadores.
- La guía (**`guias_movimiento`**) se vincula de forma **directa al carnet** del
  comercializador (`carnet_id`) y a su respectiva asociación (`asociacion_id`).
- Controla las rutas especificando `origen`, `destino`, `peso_total_kg` y un
  indicador booleano de si proviene de **piscicultura**.
- *(23/10/2026)* **La ruta y el transporte son obligatorios**: origen y destino, y
  medio, vehículo, nombre, placa y capacidad (mayor que 0), en el formulario y en
  `EmitirGuiaRequest` (también al corregir). Solo las observaciones son opcionales.
- *(05/12/2026)* **El origen y el destino salen de Territorio**: departamento →
  provincia → municipio → localidad, cada uno del de arriba, y al final el **lugar**
  escrito (puerto, mercado o comunidad). Se piden los cuatro niveles en todo el país
  (08/12/2026: Territorio tiene los nueve departamentos; antes, fuera del Beni bastaba
  el departamento porque no había provincias cargadas). El
  papel imprime las cinco columnas con los nombres copiados al registrar. Vale igual
  en el panel, el portal web y la app; la app anterior, que manda la ruta escrita, se
  sigue aceptando hasta que la nueva esté en los celulares.

  | Caso | Se pide |
  | --- | --- |
  | Sale de Puerto Almacén (Beni) | Beni · Cercado · Trinidad · Puerto Almacén · «Muelle 3» |
  | Va a Santa Cruz | Santa Cruz · «Mercado Abasto» (sin provincia ni municipio) |
  | Provincia de Vaca Díez con municipio de Trinidad | No pasa: «El municipio de origen no es de la provincia elegida.» |
- **La guía descuenta el cupo del pescador que vendió** *(decidido en reunión,
  13/10/2026)*. El comercializador declara **a qué pescador le compró** y de qué
  autorización (`aprovechamiento_id`). Reglas:
  1. Se descuenta el total del cuadro D **al registrar** la guía (queda reservado
     aunque no esté pagada).
  2. **Un solo pescador por guía.**
  3. Solo de una autorización **aprobada y en fecha**, y solo si el pescador
     **pagó al menos una faena** *(04/12/2026, regla del responsable; ver abajo)*.
  4. **Si no alcanzan los `kilos_disponibles`, se frena.**
  5. **Eliminar** una guía pendiente devuelve los kilos; **revocarla, no** (el
     pescado ya viajó). Corregirla devuelve los viejos y descuenta los nuevos.
  6. Si **revocan la autorización** mientras la guía espera el pago, la guía no
     se aprueba.
  7. **Piscicultura** no lleva pescador ni descuenta (hoy la casilla está oculta,
     así que toda guía pide pescador).
  8. La guía impresa muestra el pescador y el N° de autorización.

  *Ejemplo:* Juan tiene 1000 kg. Nacho le compra 300 y registra su guía → a Juan
  le quedan 700. Pedro registra otra por 500 → 200. Pedro no paga y su guía se
  elimina → 700. Una guía de 800 → «Juan solo tiene 700 kg disponibles».
  Detalle en [modulos/GUIA-DESCUENTA-CUPO.md](modulos/GUIA-DESCUENTA-CUPO.md).
- **Solo se le compra a un pescador que PAGÓ al menos una faena** *(04/12/2026,
  regla del responsable)*. Cuenta cualquier faena suya —de esta autorización o de
  otra— que haya llegado a **aprobarse** (pagarse en SIREB), esté como esté hoy:
  vigente, vencida o revocada. La **pendiente no cuenta**: nunca se pagó. Y la
  autorización sigue mandando: con diez faenas pagadas, si la autorización venció,
  fue revocada o no se pagó, no se le compra. Vale **igual en el panel, el portal
  web y la app**, y no toca las guías ya registradas. En todos los casos del cuadro
  la autorización está aprobada y en fecha:

  | Faenas del pescador | ¿Se le puede comprar? | Por qué |
  | --- | --- | --- |
  | Ninguna | ❌ No | Nunca sacó faena |
  | 1 pendiente (sin pagar) | ❌ No | No llegó a pagarla |
  | 1 aprobada, vigente | ✅ Sí | La pagó |
  | 1 aprobada, ya vencida | ✅ Sí | La pagó; que venciera no importa |
  | 1 revocada | ✅ Sí | Estuvo aprobada antes de revocarse |
  | 1 pendiente + 1 vencida | ✅ Sí | Alcanza con la vencida |

  Lo decide `AprovechamientoPesq::motivoSinGuia()` («nunca pagó un permiso de
  faena») con `Beneficiario::pagoAlgunaFaena()` y `EstadoFaena::pagados()` (aprobado
  y revocado: solo se revoca una aprobada). Prueba: `CompraConFaenaPagadaTest`.
- **Una guía aprobada vale si está en fecha y el titular tiene un carnet de
  comercializador vigente** (el suyo o el que lo reemplazó). Ejemplo: Juan
  pierde el carnet 00010 con la guía 000308 en ruta → se revoca el 00010 y la
  guía queda «Sin efecto»; se registra y se **aprueba** el 00012 → la 000308
  vuelve a estar vigente. Si Juan no saca otro carnet, la guía no vale. Ver el
  paso 3.
- Vigencia de transporte **configurable** (N días contados con hora, o hasta el
  31 de diciembre; de inicio 5 días), con los estados `pendiente`,
  `aprobado` o `revocado`. **Revocar** es solo para la guía aprobada; un borrador
  se elimina *(hasta el 05/10/2026 se decía «anular»)*. **No se
  registra la llegada de la carga** *(28/09/2026)*: la guía aprobada vale hasta
  que vence.
- **Productos hidrobiológicos parametrizados** *(27/09/2026)*. El cuadro D ya no
  se escribe a mano: cada renglón elige un producto, que *(12/10/2026)* es una
  **tarifa del servicio de la guía en SIREB** —su etiqueta es el nombre, su monto
  el precio por kilo—; el servicio se elige en Catálogos › Aranceles. El precio es la **tasa por kilo**
  —de **0,20 Bs en adelante**— y el importe de cada renglón es kilos × precio.
- **Lo que se cobra por la guía es el TOTAL del importe del cuadro D**
  *(27/09/2026; antes era una tarifa fija de 50 Bs)*. Si es de **piscicultura**,
  la mitad. Ejemplo: 200 kg de surubí a 0,50 + 100 kg de sábalo a 0,20 =
  100 + 20 = **120 Bs** (60 Bs si es de criadero). Nombre, precio y monto se
  copian a la guía al emitirla: cambiar el catálogo no mueve lo que se cobró ni
  el papel entregado; corregir el borrador sí recalcula. Un producto inactivo no
  se elige en una guía nueva.

## Paso 6 — El cobro: se paga en SIREB — 02/10/2026

*(Decidido el 02/10/2026; reemplaza a la tabla `pagos`, la Caja, el control de
boletas en El Pescador y la firma de supervisión.)*

- **Los cuatro documentos se pagan en Recaudaciones (SIREB).** Al registrarse,
  cada uno registra su **liquidación** en SIREB (la deuda, con su código público)
  y queda `pendiente`. El titular paga y el encargado de SIREB **valida** el
  pago. **El Pescador no valida pagos**: como mucho los carga (ver abajo).
- **Pagado en SIREB = aprobado en El Pescador.** Cuando SIREB da la liquidación por
  `pagada`, el documento pasa solo a `aprobado` —decide el estado de la
  liquidación, no el detalle del pago (08/10/2026)—: no hay
  `en_revision` ni firma. El Pescador pregunta con el botón **«Verificar pago»** de la
  ficha y cada 10 minutos de forma automática (SIREB no avisa).
- **Las reglas propias siguen valiendo al aprobar:** un carnet o una faena de una
  autorización revocada no se aprueban aunque estén pagados; la faena se vuelve a
  medir contra los kilos libres. Si una regla lo frena, queda `pendiente` con el
  motivo.
- **El recibo se emite al aprobar, uno por documento**, con número correlativo
  (`numero_recibo`) y **congelando** el monto, el concepto y el pago tal como lo
  validó SIREB (N° de transacción, banco y fecha de pago).
- **Corregir o eliminar un pendiente anula su liquidación en SIREB.** Corregir
  registra otra si cambia lo que se cobra; la autorización no la cambia nunca,
  porque solo se corrige la embarcación, y entonces no toca SIREB.
- *(03/10/2026)* **El pago se puede CARGAR desde El Pescador** («Cargar pago», N° de
  transacción y banco), solo si la liquidación está pendiente —ni vencida, ni
  pagada, ni anulada— y sin ningún pago cargado. El Pescador lo consulta en SIREB
  antes de cargar. Validarlo sigue siendo de Recaudaciones.
- *(03/10/2026)* **Dos plazos distintos.** El plazo **de pago** lo da SIREB
  (`plazo_pago_dias` del servicio: 5 días desde que se registra la liquidación).
  *(08/10/2026)* Si al verificar SIREB dice `vencida`, **el trámite NO cambia de
  estado: sigue `pendiente`**. (Una vencida nunca tiene pago: en SIREB vence
  justamente porque no se pagó.) Ocupa el lugar de la
  persona hasta que se lo elimine (se puede: SIREB no
  cobra una vencida). Lo decidió el responsable; antes pasaba a `no_pagado`.
  **Para seguir cobrándolo, «Generar nueva liquidación»**: la vencida queda en el
  historial del trámite y se pide otra con la tarifa que el catálogo tiene HOY
  —si SIREB dio de baja la tarifa y creó otra, sale con la nueva y su precio—.
  Si la tarifa del catálogo está de baja, no se genera. Vale igual para una
  liquidación **anulada** en SIREB: decide solo el estado de la liquidación
  (08/10/2026). La **vigencia** del
  trámite es otra cosa y empieza al aprobarse: carnets (pescador y
  comercializador), autorización, faena y guía según Administración › Vigencias (de inicio 31/12,
  30 días y 5 días).
- *(03/10/2026)* **Antes de anular la liquidación —al eliminar, o al corregir
  cambiando lo que se cobra— El Pescador la consulta en SIREB** (`GET /liquidaciones/{id}`).
  **Solo se elimina un trámite pendiente cuya liquidación no tiene ningún pago
  cargado.**

  | SIREB dice | Al eliminar |
  | --- | --- |
  | Sin pago | Se anula la liquidación y se elimina |
  | Vencida, sin pago | Se elimina sin pedir la anulación (una vencida no se anula) |
  | Pago en revisión | **No se elimina**: «tiene un pago cargado que todavía está en revisión» |
  | Pago **rechazado** por Recaudaciones (`observado`) *(27/11/2026)* | **Se elimina**: SIREB ya no lo devuelve en la liquidación (solo trae pagos `pendiente`/`confirmado`), así que vuelve a ser **pendiente sin pago**; también se le puede cargar otro pago |
  | Pago validado / pagada | **No se elimina: se aprueba** en ese momento, como con «Verificar pago», y la ficha lo avisa |
  | No responde | **No se elimina**: sin saber si está pagado, no se borra |

  **La misma regla en el panel («Eliminar»), el portal web y la app («Anular pedido»)**: los tres pasan
  por `EmitirFaenaService` / `EmitirGuiaService::eliminar()` → `LiquidarSirebService::anular()`, que
  pregunta a SIREB en el momento. La app y el portal web, además, solo para lo pedido en línea por el
  titular (ver Paso 8). Pruebas: `tests/Feature/Pagos/EliminarConPagoTest.php`.

- *(02/12/2026, decidido por el responsable)* **Si Tesorería observa en SIREB un pago que
  ya estaba confirmado** (no cuadra con el banco), **el trámite sigue aprobado** —autorización,
  carnet, faena y guía—. **Solo el panel muestra un aviso**, sin ningún botón: ni cargar otro
  pago ni pagar por QR. El portal web y la app no muestran nada. Cuando SIREB lo vuelve a dar
  por pagado, el aviso pasa a «Pago regularizado». No cambia la vigencia ni el papel, y no
  sale otro recibo: la corrección es de Recaudaciones.

## Paso 7 — La verificación pública (código de 16 caracteres)

- Cada documento que se entrega —carnet, autorización de pesca, permiso de
  faena, guía y recibo— lleva un **código de verificación de 16 caracteres** y
  su QR. Cualquier persona lo consulta en `/verificar` sin iniciar sesión.
- **Es información pública a propósito:** el código solo sirve para consultar,
  no da acceso a nada más. La página muestra el tipo de documento, el titular,
  la cédula **enmascarada**, el estado de HOY y la vigencia. Nunca dirección,
  teléfono ni la cédula completa.
- **Por qué un código al azar y no el número de registro:** con el id o el
  correlativo (`/verificar/1`, `/verificar/2`…) cualquiera recorrería la base
  entera. El código no se puede adivinar ni deducir de otro: 29 símbolos sin
  confundibles (`0 O 1 I L S 5` fuera) en 16 posiciones = 2,5 × 10²³
  combinaciones, generado con `random_int()`, único global y con 60 consultas
  por minuto por IP. No se repite nunca: se verifica al generarlo y la base lo
  impide con un índice único.
- **16 alcanza; 32 no suma seguridad práctica** y achica el QR del carnet hasta
  el límite de lo que lee una cámara. Decidido el 25/09/2026.
- **Lo que el código NO cubre es la fotocopia:** un QR válido pegado en un papel
  falso da «vigente». Quien controla compara el nombre de la pantalla con el
  C.I. de la persona.
- El **correlativo** —la columna `nro` de autorización, carnet, faena y guía, y
  el N° de recibo; todos de seis dígitos— sigue existiendo aparte: es el que
  Contabilidad audita por huecos. Conviven, no compiten.

## Paso 8 — El portal del beneficiario (`/mi-cuenta`) — 28/09/2026

- En ventanilla se le puede **dar acceso** a un beneficiario: entra con su
  **C.I.** y una contraseña **temporal** que el sistema genera, y al primer
  ingreso está obligado a cambiarla.
- **Solo consulta:** papeles vigentes y en trámite (con el código para pagar en
  SIREB), recibos y lo que falta pagar, y sus datos.
  No hace trámites ni corrige datos (se hace en ventanilla con la cédula).
  *(19/11/2026 — **cambia**, ver abajo: faena y guía pasan a pedirse en línea.)*
- **Qué se tramita en línea y qué en ventanilla** *(decidido por el responsable,
  19/11/2026)*. El portal web y la app BeniDigital (que entra con la misma
  cuenta, por `/api/v1/portal`) dejan pedir:

  | Trámite | Dónde |
  | --- | --- |
  | Autorización de Pesca para Aprovechamiento Pesquero | **Solo en ventanilla** |
  | Carnet de pescador | **Solo en ventanilla** |
  | Carnet de comercializador | **Solo en ventanilla** |
  | Permiso de faena | En línea (portal web y app) y en ventanilla |
  | Guía Única de Transporte | En línea (portal web y app) y en ventanilla |

  Lo pedido en línea sigue el mismo circuito que en ventanilla y las mismas reglas
  (`EmitirFaenaService`, `EmitirGuiaService`): queda `pendiente` con su liquidación
  en SIREB y se aprueba solo al validarse el pago. Los datos personales se siguen
  corrigiendo solo en ventanilla. **Pendiente de implementar** (ver «Estado de la
  implementación»).

  **En línea valen las mismas reglas que en el panel** *(decidido por el
  responsable, 19/11/2026)*:
  0. **Faena en línea: una a la vez** *(26/11/2026 y 27/11/2026, pedido del responsable)*.
     Con un permiso de faena **pendiente de pago** o **aprobado y vigente**, el pescador no
     pide otro en línea (app ni portal web) hasta que venza o ventanilla lo revoque:
     «Tiene el permiso de faena N° … sin pagar. Páguelo primero; después puede pedir otro.»
     o «Tiene el permiso de faena N° … vigente hasta el dd/mm/aaaa. Puede pedir otro cuando
     venza.» (`PedirFaenaService::datos()` / `pedir()`). Ventanilla, sin tope. **Las guías en
     línea, sin tope** (27/11/2026).
  1. **Sin tope de pendientes** (salvo la faena en línea, arriba). La guía descuenta los kilos del pescador al
     registrarse, como en ventanilla (Paso 5); si nunca se paga, ventanilla la
     elimina y los kilos vuelven.
  2. **El titular no corrige** lo que pidió (eso es de ventanilla). **Anular**, sí
     *(27/11/2026, decisión del responsable)*: su faena o guía **pendiente**, pedida **en
     línea** y **sin un pago cargado**, se anula desde la app (`DELETE /tramites/{codigo}`):
     el mismo «Eliminar» del panel (anula el cobro en SIREB; la guía devuelve sus kilos al
     pescador), con el motivo fijo «Anulado por el titular desde la app» en la auditoría.
     Lo registrado en ventanilla, lo aprobado o lo ya pagado no se anula desde la app.
     **Lo que importa es que lo pidió el beneficiario, no dónde** (27/11/2026): se anula desde
     la app **o** desde el portal web («En curso»), con la misma regla (`AnularPedidoService`):

     | Lo pidió desde | Anular desde la app | Anular desde el portal web |
     | --- | --- | --- |
     | App | ✅ | ✅ |
     | Portal web | ✅ | ✅ |
     | Ventanilla (panel) | ❌ lo anula el panel | ❌ lo anula el panel |

  3. **Sin revisión previa:** queda `pendiente` con su liquidación en SIREB y se
     aprueba sola al validarse el pago (Paso 6).
- **Cada trámite queda marcado con desde dónde se registró** *(pedido del
  responsable, 26/11/2026)*: **Ventanilla SEDAG** (lo cargó un funcionario en el
  panel), **Portal web** (lo pidió el titular en `/mi-cuenta`) o **App BeniDigital**
  (lo pidió desde el celular). Vale para los cuatro trámites; la autorización y los
  carnets hoy son siempre de ventanilla. Lo decide el sistema por la puerta por la
  que entró el pedido, no lo elige nadie en un formulario, y no cambia al corregir.
  Se ve en la ficha, el listado y los reportes del panel, en el portal y en la app.
- **Descarga en PDF lo que está vigente hoy** —autorización, faena y guía—, el
  mismo documento que sale en ventanilla. **El carnet no:** si se pierde, se hace la
  reposición en ventanilla. Lo fuera de fecha, revocado, no pagado o sin efecto no se
  imprime.
- **Recuperar la contraseña es en ventanilla** («Resetear contraseña»): muchos
  pescadores no tienen correo. También se puede **desactivar** el acceso.
- Una cuenta del portal **nunca** entra al panel, y un funcionario que además
  pesca necesita dos cuentas.
- Cumple el derecho del **Art. 13** del reglamento a «recibir un informe
  económico anual de los aportes realizados».

## Nombres de los estados

Un documento **aprobado** (pagado en SIREB) se guarda como `aprobado` en los cuatro: autorización
de pesca, carnet, permiso de faena y guía de transporte (antes `activo` /
`activa`, cambiado el 25/09/2026). En pantalla la guía dice «Aprobada».

## Reposición de un carnet perdido — IMPLEMENTADA el 25/09/2026

Propuesta aceptada el 25/09/2026:

1. En la ficha de la autorización de pesca, la fila del carnet `aprobado` tiene
   un botón **«Reponer»**.
2. Se pide el motivo por escrito —mínimo 10 caracteres, la misma ventana que
   «Revocar»— y la casilla de confirmación.
3. En una sola operación el carnet actual queda **revocado** con ese motivo, y
   se abre «Registrar carnet» con la persona, el tipo, la asociación y la
   **misma autorización de pesca** ya elegidos.
4. El nuevo sigue el circuito normal y sale con código, QR y número de registro
   nuevos. Las faenas del anterior siguen vigentes.

**Se revoca primero y no al aprobar el nuevo** porque el carnet perdido puede
estar en manos de otro: vigente hasta que se apruebe el reemplazo, serviría en un
control.

**Dónde vive:** `EmitirCarnetService::reponer()` (revoca con el motivo
«Reposición: …»), `MotivoRequest`, la ruta
`PATCH /panel/carnets/{carnet}/reponer` —pide `carnets.crear`— y `CarnetController::create()` con `?reemplaza=`, que precarga
el formulario solo si ese carnet ya está revocado.

**Tres decisiones tomadas por defecto, a confirmar con el responsable:**

- [ ] **Precio:** hoy se cobra lo mismo que una emisión (la tarifa de SIREB del
      carnet de su actividad, en Catálogos › Aranceles). Si la reposición lleva
      tarifa propia —el sistema anterior tenía «reposición por pérdida, Bs 50»—,
      hace falta un concepto de reposición en `ConceptoArancel`.
- [ ] **Adjuntos:** hoy se vuelven a subir la cédula y el documento de la
      asociación, como en cualquier emisión.
- [ ] **Vínculo entre los dos carnets:** hoy queda solo en el motivo de la
      auditoría del revocado. Guardarlo en `carnets.reemplaza_a_id` dejaría decir
      «Reposición del 00002» / «Reemplazado por 00003» en las fichas; exige
      rearmar `carnets`, que tiene faenas y guías colgando.

---

## El flujo, en un vistazo

```
                    ┌──────────────────────────────────────────────┐
                    │              BENEFICIARIO                    │
                    └───────────────┬──────────────┬───────────────┘
                     pescador       │              │   comercializador
                                    ▼              ▼
              APROVECHAMIENTO PESQUERO        CARNET (aprovechamiento_id = NULL)
              (la bolsa madre, en kilos)               │
                          │                            ▼
                          ▼                     GUÍA DE MOVIMIENTO
                  CARNET (con cupo)             (máx. 5 días, por traslado)
                          │
                          ▼
                  PERMISO DE FAENA              la GUÍA dice de qué pescador
              (máx. 30 días, por salida;        es el pescado y DESCUENTA sus
               sale con los kilos_disponibles   kilos_disponibles al registrarse
               de ese día; no descuenta)

   Los cuatro documentos —autorización, carnet, faena y guía— se pagan en SIREB;
   al confirmarse el pago quedan aprobados y se entrega el RECIBO.
```

---

## Estado de la implementación

**Los ocho pasos están implementados tal como se describen arriba** (al
03/10/2026). **Faena y guía en línea** (Paso 8, decidido el 19/11/2026) están implementadas
desde el 19/11/2026:
- `PedirFaenaService` (portal web `/mi-cuenta/faena/pedir`, API `POST /api/v1/portal/faenas`):
  emite con `EmitirFaenaService` y el carnet de pescador vigente de la cuenta.
- `PedirGuiaService` (portal web `/mi-cuenta/guia/pedir`, API `POST /api/v1/portal/guias`):
  emite con `EmitirGuiaService` y el carnet de comercializador vigente; el pescador se busca
  por el código de su autorización (`AprovechamientoPesq::porCodigo()`) y su nombre se
  muestra abreviado. Dónde se hace cumplir cada regla que no se ve en el esquema:

| Regla | Dónde se hace cumplir |
| --- | --- |
| El precio del carnet sale de su actividad | `EmitirCarnetService::precioDeActividad()`: la tarifa definida para la actividad en `arancel_tarifas` (Aranceles › Definir tarifas) |
| Pescador SIN cupo no saca carnet | `EmitirCarnetService::emitir()` → `pescadorSinCupo()` |
| Nada vale antes de pagarse en SIREB | `ConfirmarPagoService` (aprueba solo con la liquidación `pagada`) + los `Revisar*Service::aprobar()`; imprimir exige `yaFueAprobado()` |
| Cada documento registra su cobro en SIREB y no lo duplica | `LiquidarSirebService` (clave guardada antes de llamar) + el trait `LiquidableSireb` |
| Liquidación vencida → el trámite sigue pendiente (08/10/2026) | `ConfirmarPagoService::verificar()` solo avisa; ya no hay `marcarNoPagado()` |
| Pago observado por Tesorería → sigue aprobado, solo el panel avisa (02/12/2026) | `PagoObservadoService::revisar()` (marca en `sireb_envio.observacion`) + webhook + `pescador:revisar-pagos-observados`; `AvisoPagoObservado` en la tarjeta |
| Cargar el pago solo si la liquidación está pendiente y sin pago | `CargarPagoService::cargar()` (consulta antes) + SIREB (`422 PAGO_YA_EXISTE` / `LIQUIDACION_NO_PAGABLE`) |
| No se elimina con un pago cargado; con el pago validado, se aprueba | `LiquidarSirebService::anular()` (`pagoEnRevision()` / `liquidacionPagada()`) + `ConfirmarPagoService::alNoPoderEliminar()` en los cuatro `destroy()` |
| La autorización solo corrige la embarcación | `OtorgarCupoService::editar()` + `EditarCupoRequest` |
| Los números impresos no son el id | Columna `nro` + `CorrelativoService::siguienteContinuo()` (el registro del carnet, por gestión) |
| Los dos adjuntos del carnet, hasta `PESCADOR_ARCHIVO_MAX_MB` (3 MB) | `EmitirCarnetRequest` + `StorageController` |
| Comercializador NUNCA lleva cupo | `EmitirCarnetService` + `EmitirCarnetRequest` (`prohibitedIf`) |
| La faena solo cuelga del carnet | `permisos_faena.carnet_id` es la única FK; el cupo llega por `hasManyThrough` |
| La faena sale con los `kilos_disponibles` de ese día y no descuenta | `EmitirFaenaService::emitir()` |
| La guía descuenta el cupo del pescador al registrar; eliminar devuelve, revocar no | `EmitirGuiaService` (`descontarDe()`, `moverCupo()`, `eliminar()`) + `AprovechamientoPesq::descontar()` / `devolver()` |
| Guía con la autorización revocada no se aprueba | `RevisarGuiaService::aprobar()` |
| Vigencia de autorización, carnets, faena y guía, configurable | `App\Support\Vigencia` + `TramiteConVigencia` / `ModoVigencia`, pantalla `VigenciaController` |
| La guía solo cuelga del carnet | `guias_movimiento.carnet_id` es la única FK hacia la persona |
| Cada actor emite solo lo suyo | `TipoActor::emiteFaenas()` / `emiteGuias()`, en los dos servicios |
| Fechas de la faena al aprobar | `RevisarFaenaService::aprobar()` + `PermisoFaena::desembarqueDesde()` |
| Solo se revoca un carnet aprobado | `EstadoCarnet::permiteRevocacion()` + `EmitirCarnetService::revocar()` |
| Una autorización vigente por persona | `OtorgarCupoService` con el scope `enCurso()` (pendiente o aprobada, en fecha) |
| Solo se revoca una autorización aprobada | `EstadoAprovechamiento::permiteRevocacion()` + `RevisarCupoService::revocar()` |
| Autorización revocada: ni carnets ni faenas | `enCurso()` / `habilita()`, `EmitirFaenaService`, `RevisarFaenaService::aprobar()`, `RevisarCarnetService::aprobar()`, `puedeEmitirFaena()` |
| Revocar la autorización deja sin efecto sus carnets y faenas, sin reescribirlos | `Carnet::estaVigente()`, `PermisoFaena::estaVigente()` y sus `scopeVigentes()`, que miran la autorización |
| Revocar el carnet no reescribe faenas ni guías; valen si el titular tiene un carnet vigente de la actividad | `Carnet::amparaSusPapeles()`, usado por `estaVigente()` y `scopeVigentes()` de `PermisoFaena` y `GuiaMovimiento` |
| Código de verificación | `CodigoService` (generación) + `VerificacionController` (lo que se muestra) |
| Qué carnet emite la próxima faena desde el cupo | `AprovechamientoController::show()` → `carnetParaFaena` |

> **Una lectura que conviene dejar por escrito.** «A partir de una misma bolsa
> madre se emiten los carnets necesarios» se implementa así: el mismo cupo
> respalda todos los carnets que hagan falta a lo largo de la gestión
> —renovación, reposición por pérdida— pero **no dos VIGENTES a la vez de la
> misma actividad**. Para reponer un plástico hay que revocar el actual. Si la
> intención era otra, es una línea en `EmitirCarnetService`.
