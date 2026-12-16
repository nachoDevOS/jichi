# Mapa de archivos

Qué hace cada archivo y **qué tiene de no obvio**. Pensado para no tener que
abrirlos: si la fila no dice nada raro, el archivo hace lo que su nombre indica.

Leer junto con [ARQUITECTURA.md](ARQUITECTURA.md), que explica el porqué de las
decisiones que acá solo se nombran, y [REGLAS-NEGOCIO.md](REGLAS-NEGOCIO.md),
que es la especificación.

> Reescrito el 03/10/2026 contra el código: el mapa anterior describía el modelo
> de `rubros` y `tramites`, que ya no existe. La columna «Ln» calibra: un archivo
> de 50 líneas se abre sin pensar; uno de 800 conviene entenderlo desde acá.

---

## El recorrido de un documento, archivo por archivo

```
Panel ─▶ Controller ─▶ Emitir*Service / OtorgarCupoService   (crea PENDIENTE + liquidación)
                          └─ LiquidarSirebService ─▶ SirebService ─▶ SIREB (POST /liquidaciones)
Ficha ─▶ «Cargar pago»    ─▶ CargarPagoService   ─▶ SIREB (POST /pago-manual)   — solo carga
Ficha ─▶ «Verificar pago» ─▶ ConfirmarPagoService ─▶ SIREB (GET /liquidaciones/{id})
pescador:verificar-pagos ─────┘   ├─ pagada    ─▶ Revisar*Service::aprobar() + Recibo  ─▶ APROBADO
                               └─ vencida / anulada ─▶ sigue PENDIENTE: «Generar nueva liquidación»
Eliminar ─▶ Servicio::eliminar() ─▶ LiquidarSirebService::anular() (consulta antes: con pago no borra)
```

---

## `app/Enums/` — los valores fijos del negocio

Las transiciones viven acá (`permite*()`, `estaAbierto()`, `habilita()`): el
servicio pregunta y el controlador manda la respuesta en los `puede_*`.

| Archivo | Ln | Valores | No obvio |
| --- | --- | --- | --- |
| `EstadoAprovechamiento.php` | 98 | `pendiente`, `aprobado`, `revocado` (sin `agotado` desde el 12/10/2026) | `estaAbierto()` = esperando pago. **No hay `vencido`**: la vigencia la dicen las fechas. `no_pagado` = venció el plazo de pago en SIREB sin pago |
| `EstadoCarnet.php` | 116 | `pendiente`, `aprobado`, `revocado` | Solo `aprobado` habilita; si vale HOY lo dice `Carnet::estaVigente()` con la fecha |
| `EstadoFaena.php` | 122 | `pendiente`, `aprobado`, `revocado` | `revocado` es histórico. Ningún estado descuenta kilos (12/10/2026). `pagados()` (aprobado + revocado): las que cuentan para venderle a un comercializador (04/12/2026) |
| `EstadoGuia.php` | 101 | `pendiente`, `aprobado` (`Aprobada`), `revocado` (`Revocada`) | Los casos van en femenino; los valores, iguales a los otros tres |
| `EstadoLiquidacionSireb.php` | 36 | `por_enviar`, `registrada`, `anulada` | Dónde está la liquidación respecto de SIREB, no si se pagó: eso se pregunta |
| `TipoActor.php` | 60 | `pescador`, `comercializador` | **Qué emite cada carnet**: `emiteFaenas()`, `emiteGuias()`, `requiereAprovechamiento()`. Nunca por el nombre del tipo de carnet |
| `ModoVigencia.php`, `TramiteConVigencia.php` | 30 / 45 | `fin_de_anio`, `dias`; `autorizacion`, `faena`, `guia` | Los valores iniciales (31/12, 30 y 5 días) viven en el enum: el seeder no los escribe, así re-sembrar no pisa lo configurado |
| `OrigenTramite.php` | 35 | `ventanilla`, `portal_web`, `app` | *(26/11/2026)* Desde dónde se registró un trámite (columna `origen_tramite` de los cuatro). Lo pasa el **controlador** a `otorgar()` / `emitir()` / `pedir()`, nunca el formulario. `esEnLinea()`: los `Pedir*Service` rechazan `ventanilla`. Ver MER.md § 4.1 |
| `ConceptoArancel.php` | 38 | `autorizacion`, `carnet`, `faena`, `guia` | Una fila de `aranceles_sireb` por caso, con **solo el servicio**: la tarifa se elige al emitir |
| `ConceptoRecibo.php` | 50 | Las seis casillas del recibo | `desdeDocumento()` elige la casilla por el tipo de documento pagado |
| `CondicionProducto.php` | 75 | Las diez columnas del cuadro D | Un solo enum: el talonario no cruza estado × presentación |
| `MedioTransporte.php` / `TipoTransporte.php` | 33 / 37 | Por dónde / en qué viaja la guía | Separados porque el papel los pregunta por separado |
| `EstadoAsociacion.php` | 51 | `activo`, `inactivo` | Una asociación no se borra: se inactiva |
| `RolSistema.php` | 123 | `administrador` y **todos** los permisos | Un solo rol hoy. Tocarlo exige `db:seed --class=RolPermisoSeeder` |

## `app/Services/` — acá viven las reglas

| Archivo | Ln | Qué hace | No obvio |
| --- | --- | --- | --- |
| `ApiApp/PedirGuiaService.php` (app + web) | 167 | Busca al pescador por trámite o URL. Solo la app admite la liquidación sola al consultar, pedir la foto o registrar una guía. Devuelve nombre completo, kilos disponibles y `liquidacion` con guiones o `null` | Emite con el carnet del comercializador y `EmitirGuiaService`. El controlador pasa el origen a `pedir()` (`portal_web` o `app`). Con `ventanilla` lanza `InvalidArgumentException` |
| `ApiApp/PedirFaenaService.php` (compartido app + web) | El permiso de faena pedido por el titular (portal web y app): elige su carnet de pescador vigente, dice por qué no puede en sus palabras y emite con `EmitirFaenaService`. `EmitirFaenaService::arancelDeReferencia()` salió de `Panel\FaenaController` para usarlo acá. **`pedir()` recibe el origen**, igual que la guía (26/11/2026) |
| `OtorgarCupoService.php` | 231 | Otorgar, corregir y eliminar la autorización | Una autorización en curso por persona (`enCurso()`). Recibe la tarifa de SIREB elegida: `verificarEscala()` saca de ella precio, etiqueta (`escala`) y `rango_hasta` (`volumen_total_kg`). **Corregir cambia solo la embarcación**: la escala no se toca nunca. El N° (`nro`) es correlativo continuo |
| `EmitirCarnetService.php` | 383 | Emitir, corregir, eliminar, revocar y reponer el carnet | Un carnet vigente por actividad. Pescador exige autorización; comercializador la prohíbe. El precio sale de la actividad (`precioDeActividad()`: la tarifa definida en `arancel_tarifas`, `ArancelTarifa::idDe()`), al emitir, corregir y renovar. Adjuntos SUBIDOS antes de la transacción |
| `EmitirFaenaService.php` | 295 | Emitir, corregir y eliminar la faena | Copia `kilos_disponibles` de la autorización en `kilos_extraidos`; no descuenta. Ver `PermisoFaena::cupo` |
| `EmitirGuiaService.php` | 356 | Emitir, corregir, eliminar y revocar la guía | Cabecera y detalle en la misma transacción. Cada renglón es una tarifa de SIREB (fila `guia`): copia etiqueta y precio. `eliminar()` baja el detalle a mano: CASCADE no corre con baja lógica. **Descuenta el cupo del pescador** al registrar (`descontarDe()`), lo mueve al corregir (`moverCupo()`, filas bloqueadas en orden de id) y lo devuelve al eliminar |
| `Revisar*Service.php` (Cupo, Carnet, Faena, Guia) | 41–76 | `aprobar()` de cada documento | **Los llama solo `ConfirmarPagoService`.** Conservan las reglas propias (autorización revocada, kilos libres, fechas, número de registro). `RevisarCupoService` además revoca |
| `LiquidarSirebService.php` | 145 | La liquidación de un documento en SIREB | Dos tiempos: `preparar()` guarda la `Idempotency-Key` DENTRO de la transacción, `enviar()` llama DESPUÉS. `anular()` **consulta antes**: con pago cargado o validado frena (`SirebException::pagoEnRevision()` / `liquidacionPagada()`); vencida sin pago no pide anular |
| `ConfirmarPagoService.php` | 206 | Pregunta a SIREB y actúa | `pagada` + pago `confirmado` → aprueba y emite el recibo (y marca la liquidación `pagada` en el historial); `vencida` → solo avisa, el trámite sigue pendiente. Guarda en `sireb_envio.consulta` lo que dijo SIREB. Guarda el pago informado en `sireb_envio.pago` (solo si cambió: el comando corre cada 10 min y audita). `alNoPoderEliminar()`: al eliminar algo con pago, verifica y arma el aviso |
| `RenovarLiquidacionService.php` | 180 | «Generar nueva liquidación» (08/10/2026) | Solo con la vencida sin pago. Pide el precio de HOY de **la misma tarifa** del trámite (la guía, renglón por renglón). Escribe con la fila bloqueada y envía después del commit. No cambia el estado |
| `DepositoObservadoService.php` | 66 | SIREB rechazó un depósito ANTES de aprobarlo (webhook `pago_rechazado`, 03/12/2026) | `anotar()` escribe `sireb_envio.rechazo` (boleta, `pago_id`, desde) solo si el trámite sigue abierto y la liquidación es la suya, y después del commit avisa por Reverb al panel y al portal. El trámite sigue pendiente. Ver modulos/SIREB.md § Depósito observado |
| `PagoObservadoService.php` | 111 | El pago que Tesorería observa DESPUÉS de confirmado (02/12/2026) | El trámite **sigue aprobado**: `revisar()` solo escribe la marca `sireb_envio.observacion` (observado, vencida/anulada mientras tanto, o regularizado con `regularizado_el`). Ignora lo abierto. No emite recibo ni cambia el estado. Ver modulos/SIREB.md § Pago observado |
| `CargarPagoService.php` | 148 | Carga en SIREB el pago de un trámite | Revisa la liquidación sin pago, pendiente o vencida con depósito a tiempo (`diaDeVencimiento()`). Si no admite el pago, corre `verificar()`. Comprueba el banco elegido antes de guardar el comprobante obligatorio. Con «Otro» omite esa consulta. Envía un archivo en multipart con el tope de `pescador.archivos.comprobante_pago_max_kb`. Guarda la ruta en `sireb_envio.comprobante` y borra la copia si SIREB rechaza el pago, incluso si el banco se inactivó durante el envío |
| `DefinirTarifasService.php` | 100 | Las tarifas definidas de un arancel: etiqueta y tarifa de SIREB | Solo tarifas del servicio que SIREB tiene hoy. Carnet: una fila por clave fija. Los de la unidad: por id, y lo que no viene se da de baja una por una (auditoría) |
| `CorrelativoService.php` | 78 | Números correlativos con la fila bloqueada | `siguienteContinuo()` (año 0, no reinicia) para lo impreso: recibo, autorización, faena, guía. `siguienteNumero()` por gestión: el registro del carnet. `rellenar()` → seis dígitos |
| `CobroQrService.php` | — | El cobro por QR (23/11/2026) | `qr()` pide el QR a SIREB y lo muestra tal cual (real o de prueba; `503` → depósito); `estado()` pregunta si ya se pagó, como mucho cada 15 s por trámite; `simularPago()` solo con un QR `simulado`. Ver modulos/PAGO-QR.md |
| `DocumentoEmitidoService.php` | — | El PDF guardado de cada papel (23/10/2026) | `respuesta()`/`contenido()` entregan el guardado (o lo arman si falta); `emitirAlAprobar()` lo llama `ConfirmarPagoService` con `defer()`; `resumen()` da a la ficha el enlace firmado para abrir S3 directo. Ver modulos/DOCUMENTOS-EMITIDOS.md |
| `CodigoService.php` | 88 | El código de verificación de 16 caracteres | `asignar()` es idempotente: un reenvío no gasta otro código |
| `CuentaPortalService.php` | 97 | Cuentas del portal | Clave temporal, obligatoria de cambiar. Esas cuentas nunca llevan roles |
| `ClaveAppService.php` | 50 | Las claves de la app (`X-App-Key`, 04/12/2026) | `generar()` crea el `ClienteApi` y su token de Sanctum (`cliente-app`, prefijo `pescadorapp_`) y devuelve la clave en claro UNA vez; `revocar()` borra el token y da de baja con el motivo. Copia `createToken()` porque `ClienteApi` no usa `HasApiTokens` a propósito |
| `GestionarRolService.php` | 85 | Crear, editar y eliminar roles | El de `RolSistema` no se toca; con usuarios no se borra. `syncPermissions` no dispara eventos: el cambio se audita a mano (agregó/quitó) |

## `app/Sireb/` — cliente de Recaudaciones

| Archivo | Ln | No obvio |
| --- | --- | --- |
| `SirebService.php` | 467 | Renueva el token de Ibare (client_credentials) un minuto antes de que venza. Guarda en caché `servicios()` durante `SIREB_CACHE_MINUTOS` (2 min). «Actualizar desde SIREB» refresca los servicios. Consulta `tarifa()`, `entidadesBancarias()` y `entidadBancaria()` sin caché. Para liquidaciones usa `registrarLiquidacion()`, `liquidacion()`, `registrarPagoManual()`, `anularLiquidacion()` y `liquidaciones()` (listado paginado para la revisión diaria de pagos observados). El QR usa `qrDePago()` (null con `503`, sin reintentos) y `simularPagoQr()` (solo test). Las escrituras reintentan ante red o 5xx, nunca ante 4xx. `registrar()` anota cada pedido y el token en `storage/logs/sireb-*.log`, secretos tapados |
| `RegistroSireb.php` | 140 | Lee los `sireb-*.log` para la pantalla Registro SIREB. El día se valida con patrón: no sale de `storage/logs` |
| `TarifarioSireb.php` | 210 | **Todo lo de tarifas en un archivo** (12/10/2026; absorbió `PrecioSireb` y `VistaSireb`): `servicioId()`, `tarifas()` del trámite y `tarifasDelServicio()` (aranceles de la unidad), `precio()` sin caché al emitir (solo la tarifa `activo`; de cada tarifa usa etiqueta, precio y si está activa), y `servicios()` / `historial()` para Aranceles |
| `SirebException.php` | 75 | Códigos propios de El Pescador `LIQUIDACION_PAGADA` y `PAGO_EN_REVISION` (`frenaPorPago()`). `paraVentanilla()` es lo que muestra el manejador de `bootstrap/app.php` |
| `SinPrecioException.php` | 15 | SIREB no dio un precio cobrable |

## `app/Models/`

| Archivo | Ln | No obvio |
| --- | --- | --- |
| `ClienteApi.php` | 38 | Una clave de la app (04/12/2026). **Sin `HasApiTokens` a propósito**: así el guard de Sanctum no la acepta como cuenta en `Authorization`. Sus tokens, por un `morphMany` propio. Ver api/seguridad.md § 5 |
| `Rol.php` | 39 | Hereda el `Role` de Spatie para llevar `Auditable`; registrado en `config/permission.php`. `esDelSistema()` = está en `RolSistema` |
| `AprovechamientoPesq.php` | 320 | `porCodigo()` prioriza el trámite. Para la app puede buscar por la liquidación actual de `sireb_codigo_publico` con guiones. La bolsa madre. `escala` es la etiqueta de la tarifa de SIREB; `volumen_total_kg`, su `rango_hasta`; `kilos_disponibles`, el SALDO que bajan las guías (`descontar()` / `devolver()`, `motivoSinGuia()`: además pide que el titular haya pagado una faena, `SIN_FAENA_PAGADA`, 04/12/2026); las faenas no descuentan (12/10/2026). `puedeEmitirFaena()` = `estaVigente()`. `numeroLegible()` lee `nro` |
| `Carnet.php` | 425 | `estaVigente()`, `sinEfecto()` y `etiquetaEstado()` **miran a su autorización**: la consulta tiene que precargarla. `amparaSusPapeles()`: faenas y guías valen si el titular tiene carnet vigente de la actividad. `registro_legible` = `nro` con seis dígitos |
| `PermisoFaena.php` | 305 | Vigencia configurable (`fecha_desembarque`, ver `Support\Vigencia`). Vale si su carnet y su autorización valen. `$attributes` lleva los defaults que lee el código |
| `GuiaMovimiento.php` | 330 | Vigencia configurable (`Support\Vigencia`). `factorArancel()`: piscicultura al 50%. `numero_legible` lee `nro` |
| `GuiaDetalle.php` | 67 | Un renglón del cuadro D; copia el precio por kilo |
| `Beneficiario.php` | 273 | **camelCase** de `primerNombre` en adelante: en SQL a mano va entrecomillado (`SQL_NOMBRE`). `documento_identidad` lee `ci`, `complemento` y `departamento_id`: los tres van en el select. `pagoAlgunaFaena()` (con `withExists(conFaenaPagada())` en listados) |
| `Recibo.php` | 65 | Copia congelada: monto, concepto, N° de transacción, banco y fecha de pago de SIREB. `recibible` es polimórfica: se precarga por tipo. Para relaciones anidadas se usa `morphWith` |
| `Codigo.php` | 31 | El código de verificación de los cinco documentos, en una tabla aparte. Ver trait `Codificable` |
| `ArancelSireb.php` | 60 | El único catálogo de precios: nombre y `servicio_sireb`; los de los trámites llevan `concepto` y se buscan con `de($concepto)`. `tarifasDefinidas()`, `clavesFijas()`, `usaTarifasDefinidas()` |
| `ArancelTarifa.php` | 37 | Una tarifa definida: etiqueta, `clave` oculta (solo carnet) y `sireb_tarifa_id`. `idDe($concepto, $clave)`. La guarda `DefinirTarifasService` |
| `Asociacion.php`, `Departamento.php` | 150 / 83 | Departamento es catálogo cerrado, sembrado en su migración |
| `User.php` | 75 | Con `beneficiario_id` = cuenta del portal, nunca entra al panel |
| `Auditoria.php`, `Acceso.php`, `Configuracion.php`, `Correlativo.php` | 18–63 | Soporte |

## `app/Traits/`

| Archivo | No obvio |
| --- | --- |
| `LiquidableSireb.php` | Columnas `sireb_*`, relación `recibo`, `resumenSireb()` (estado, código de pago, `pago`, `pago_consultado`, `observacion`) y `puedeCargarPago()`. `observacionPago()` / `pagoObservado()` / scope `conPagoObservado()` leen la marca de pago observado (02/12/2026; JSON, el mismo en PostgreSQL y SQLite). `depositoObservado()` lee la del depósito rechazado antes de aprobar (03/12/2026): null si se aprobó, se cayó el cobro o la consulta ve otro pago; va en `resumenSireb()` como `deposito_observado`. Lo usan los cuatro documentos |
| `Codificable.php` | `codigo_legible` y `asignarCodigo()`. `codigoDeTermino()` lee los 16 caracteres antes de `/verificar`, luego `code` o el último tramo de los formatos anteriores. Toda consulta que muestre el código necesita `with('codigo')` |
| `Auditable.php` | Audita `created`/`updated`/`deleted`. El motivo viaja por `$modelo->motivoAuditoria`: no escribir la auditoría a mano |
| `HistorialSireb.php` | Al cambiar la tarifa de un catálogo, guarda el par anterior en `sireb_historial` |

## `app/Http/Controllers/`

| Archivo | Ln | No obvio |
| --- | --- | --- |
| `Panel/BeneficiarioController.php` | 533 | **El patrón a copiar**, comentado paso a paso. En la búsqueda por código exige el trámite de la autorización |
| `Panel/AprovechamientoController.php` | 534 | `edit()` manda los datos fijos: solo se corrige la embarcación |
| `Panel/CarnetController.php` | 615 | Revocar y reponer, además del CRUD |
| `Panel/FaenaController.php`, `Panel/GuiaController.php` | 447 / 513 | `excede` y `bloquea` separados: el modo flexible tiene que llegar a la pantalla |
| Los cuatro anteriores (QR) | — | `consultarQr()`, `estadoQr()` y `simularPagoQr()` llaman a `CobroQrService` (23/11/2026) |
| `Sireb/AvisoSirebController.php` | 100 | **El webhook de SIREB** (`POST /api/sireb/eventos`): firma HMAC con el cuerpo crudo, rechaza avisos de más de 5 min y repetidos, y lanza `VerificarPagoJob` después de responder. No cree en el aviso: el job vuelve a consultar. Un trámite ya **aprobado** pasa solo con `pago_observado`, `pago_confirmado`, `liquidacion_vencida` o `liquidacion_anulada` (02/12/2026). Con `pago_rechazado` lanza antes `AnotarDepositoObservadoJob` (03/12/2026): ese dato solo viene en el aviso. Ver modulos/PAGO-QR.md |
| Los cuatro anteriores | — | `verificarPago()`, `cargarPago()` y `destroy()` con la captura de `frenaPorPago()`: si al eliminar hay pago, vuelven a la ficha con el aviso |
| `Panel/EntidadBancariaController.php` | 22 | `GET /panel/sireb/entidades-bancarias` pide los bancos sin caché con cualquiera de los cuatro permisos de carga. Si SIREB falla, devuelve 200 con `disponible: false` para permitir «Otro» |
| `Panel/*ImpresionController.php`, `Panel/AutorizacionPescaController.php` | 160–516 | Devuelven bytes (DomPDF), no pantallas. `documento()` lo reusa el portal con la marca «NO VÁLIDO». `CarnetImpresionController::texto()` achica lo que no entra (una línea → dos → más chico) y `fotoRedonda()` recorta la foto en círculo con GD; carnet horizontal desde el 23/10/2026, ver CARNETS.md §0 |
| `Panel/ReciboController.php` | 203 | Libro de recibos; `recibible` con `morphWith` |
| `Panel/DashboardController.php` | 379 | El tablero: cifras, recaudación y kilos por mes (`serieMensual()`), pesca de las autorizaciones vigentes, cobro por trámite, casi agotadas, pagos observados por Tesorería (`avisos.pagos_observados`, 02/12/2026), ranking de pescadores, destinos y actividad. Componentes en `components/panel/dashboard/` (`portada-tablero`, `tarjetas-tablero`, `graficos-tablero` con recharts en carga diferida, `colores.ts`) |
| `Panel/UsuarioController.php` | 228 | Seguridad › Usuarios lista las cuentas y permite crear y editar funcionarios. `buscarFuncionario()` devuelve el personal de MAMORE o un aviso 503. El acceso de beneficiarios sigue en `CuentaPortalController` |
| `Panel/ReporteController.php` | 150 | Reportes por tipo de servicio (24/11/2026): `index()`, `excel()` (CSV) y `pdf()`. **Sin permiso propio**, a pedido. Ver modulos/REPORTES.md |
| `Panel/ClaveAppController.php` | 89 | Seguridad › Claves de la app (04/12/2026): lista (vivas y revocadas, con motivo), generar (la clave por flash `clave_app`, una vez) y revocar con `MotivoRequest`. Las reglas, en `ClaveAppService` |
| `Panel/RolController.php` | 175 | Seguridad › Roles: lista y CRUD de roles. Lee la base (lo que hace cumplir el middleware); los módulos, nombres y secciones salen de `RolSistema::CATALOGO`. Las reglas, en `GestionarRolService` |
| `Panel/TerritorioController.php` | 260 | Territorio (04/12/2026): departamentos (consulta) y UN controlador para provincias, municipios y localidades; el catálogo llega como `defaults('catalogo')` de la ruta y lo describe `Enums/CatalogoTerritorial`. Reglas en `TerritorioService`; pantallas `pages/panel/territorio/{listado,formulario,departamentos}.tsx` |
| Catálogos: `Asociacion`, `ArancelSireb`, `TipoEmbarcacion` (04/12/2026: lo elige la autorización; guarda quién lo registró y quién lo dio de baja) | 85–198 | Aranceles elige el servicio de SIREB de cada trámite con `TarifarioSireb` |
| `Panel/CuentaPortalController.php` | 68 | La clave temporal vuelve por flash una sola vez |
| `Portal/FaenaController.php`, `Portal/GuiaController.php` | 45 / 55 | «Pedir permiso de faena» y «Pedir guía de transporte» (19/11/2026): lo único que el portal escribe, junto con la clave. Usan `PedirFaenaService` y `PedirGuiaService` |
| `Portal/*` | 25–80 | Solo lectura; nada recibe un id: todo sale de la cuenta con sesión. `VistaPreviaController` dibuja «NO VÁLIDO» sobre lo abierto |
| `ApiApp/SesionController.php`, `CuentaController.php`, `EnCursoController.php`, `EstadoTramiteController.php`, `FaenaController.php`, `GuiaController.php` | 45 / 35 / 25 / 40 / 45 / 50 | La app BeniDigital (25/11/2026: carpeta `ApiApp/`): token de Sanctum en vez de sesión. El ingreso reusa `IngresarRequest::cuentaValida()`; el JSON lo arman `Resources/ApiApp/`. Faena y guía usan los mismos `PedirFaenaService` y `PedirGuiaService` que la web. **El QR lo paga la app directo en SIREB**: `EstadoTramiteController` solo pregunta a SIREB (`CobroQrService::estado()`) y aprueba. Ver docs/api/ |
| `../Middleware/ApiApp/Idempotente.php` | 85 | `Idempotency-Key` obligatoria en `POST /faenas` y `/guias`: la misma clave con los mismos datos devuelve lo ya registrado (cache 24 h, por cuenta y ruta, con candado). Solo guarda los 2xx: con un 422 se reintenta con la misma clave |
| `../Middleware/ApiApp/ClienteApp.php` | 120 | La puerta de `/api/v1/portal` (04/12/2026), el ingreso incluido: tope por IP, `X-App-Key` (token de un `ClienteApi` vivo con `cliente-app`) y `X-App-Version` mínima. **Corre antes de `auth:sanctum`** porque `bootstrap/app.php` lo pone en la lista de prioridad: si no, Laravel ordena `Authenticate` primero y un 401 se salta el tope |
| `../Middleware/ApiApp/SoloBeneficiarioApp.php` | 70 | Exige un `User` beneficiario con token `portal` (04/12/2026: nunca otro modelo con token). Además de las reglas del portal, renueva el `expires_at` del token a 90 días cuando le quedan menos de 83 (vencimiento deslizante, una escritura por semana) |
| `Publico/VerificacionController.php` | 347 | En `/{codigo}/verificar` exige que `code` coincida con la liquidación o responde «no encontrado». `renglones()` incluye «Liquidación SIREB» si existe. La cédula se muestra enmascarada |
| `Panel/ManualController.php` | 55 | Manual de usuario: JSON de los tutoriales filtrados por permiso y el video con sesión (206 por rangos). Ver modulos/MANUAL.md |
| `StorageController.php` | 92 | **El único que escribe archivos**: `pescador.archivos.max_kb` (`PESCADOR_ARCHIVO_MAX_MB`, 3 MB; o el `maxKb:` que se pase: el comprobante de pago, 5), nombre aleatorio, disco |

## `app/Http/Requests/` y `app/Exceptions/`

Un Request por formulario (`Emitir*`, `Editar*`/`Actualizar*`, `CargarPagoRequest`,
`EditarCupoRequest`…), salvo **`MotivoRequest`**, que sirve a eliminar, revocar y reponer
los cuatro trámites: las nueve clases que había validaban lo mismo. `validated()` devuelve
**solo lo que vino**: un `nullable` ausente va con `?? null`.

Las excepciones de negocio (`CupoInvalidoException`, `CarnetInvalidoException`,
`PermisoOperativoException`, `CuentaPortalException`, `RolInvalidoException`) traen el mensaje que ve el
funcionario; el controlador lo pone en el campo o en el aviso.

`Panel/GuardarUsuarioRequest.php` exige el id de Ibare cuando está activo y
comprueba que sea único, tanto al elegir una persona como al ingresar el id a mano.

## `app/Support/`

| Archivo | No obvio |
| --- | --- |
| `Mamore/MamoreClient.php` | En paralelo pide personas y funcionarios, los cruza por id y conserva las personas si falla el listado de contratos (`vigente: null`). Ver [MAMORE](modulos/MAMORE.md) |
| `Mamore/MamoreException.php` | Traduce el código de error a un aviso local. Si falla la consulta de personas, el controlador responde 503 |
| `config/pescador.php`, `.env.example` (raíz del proyecto) | `MAMORE_URL`, `MAMORE_TOKEN` y `MAMORE_ORIGIN` para el buscador. Sin modo de prueba |
| `ExpedienteBeneficiario.php` | Las consultas del expediente compartidas por la ficha y el portal: los `with()` se escriben una vez |
| `AvisoAprobacion.php` | El aviso «trámite aprobado» a partir del recibo: el texto (título, N°, titular, módulo y ruta) y a qué toca (`beneficiario_id`, `aprovechamiento_id`, `carnet_id`, en `deQueCuelga()`; la faena va por su carnet, la guía es la autorización del pescador que le vendió). Lo manda el evento de Reverb `TramiteAprobado` (03/12/2026). `deDepositoObservado()` arma el mismo aviso desde el trámite, para «Depósito observado por Recaudaciones» |
| `../Events/TramiteAprobado.php` | El evento de Reverb: `ShouldBroadcastNow` (no hay trabajador de cola), canal `private-panel`. `anunciar()` va en un `try`: Reverb caído no rompe la aprobación. Lo llama `ConfirmarPagoService` con `DB::afterCommit`. Ver modulos/TIEMPO-REAL.md |
| `../Events/DepositoObservado.php` / `DepositoObservadoPortal.php` | El aviso `deposito.observado` (03/12/2026), al panel y al portal del titular, con los mismos canales, `try` y `afterCommit` que la aprobación. Lo dispara `DepositoObservadoService` |
| `../Jobs/AnotarDepositoObservadoJob.php` | Lo lanza el webhook con `pago_rechazado` después de responder: pasa el cuerpo del aviso a `DepositoObservadoService::anotar()` |
| `../Events/TramiteAprobadoPortal.php` | El aviso al **portal web** del titular (03/12/2026): canal `private-portal.{cuenta}` por cada cuenta del titular del recibo, con solo `papel` (`ResumenPortal::de()`, sin ids internos). Sin cuenta del portal no llama a Reverb. Mismo `try` y mismo `afterCommit` que el del panel |
| `../../routes/channels.php`, `../../docker/` | El canal `panel` (funcionarios sí, portal no) y Reverb en el contenedor: servicio s6 `reverb` + `nginx/reverb.conf` (`/app/` → 127.0.0.1:8080) |
| `ApiApp/ResumenPortal.php` (compartido app + web) | Lo que el portal muestra de cada documento. `situacion`: vigente / vencido (por fecha) / revocado (incluye sin efecto y no pagado). Lleva `origen_tramite` y `origen_tramite_etiqueta` (26/11/2026): por acá llegan a la web y al JSON de la app |
| `../Jobs/VerificarPagoJob.php` | Consulta en SIREB el pago de un trámite, después de mandar la página | Lo dispara el portal (inicio y «En curso») con `dispatchAfterResponse()`: sin trabajador de cola. `encolarDe()` usa la reserva de 2 min por trámite. Saltea lo vencido o anulado, como el comando. Con un trámite ya aprobado (lo encola el webhook) llama a `PagoObservadoService::revisar()` en vez de `verificar()` (02/12/2026) |
| `ApiApp/PantallaPortal.php`, `ApiApp/PerfilPortal.php` (compartidos app + web) | Los datos de Inicio, En curso, Mis papeles, Pagos y Mis datos del portal. Los usa la web (`Portal\*Controller`); la app pide «En curso» (`ApiApp\EnCursoController`) y «Mi perfil» (`ApiApp\PerfilController`, 25/11/2026). En `pagos()` se precargan `codigo` y `recibible` para armar la URL del recibo digital sin consultas por fila. La API les quita las URLs web en `Resources/ApiApp/DocumentoResource` y `PerfilResource` |
| `TramitesDisponibles.php` | Qué puede pedir la persona (el sello «Usted puede pedirlo» de la vitrina del portal): pregunta a los mismos métodos del modelo |
| `ApiApp/DocumentoDelPortal.php` (compartido app + web) | Busca por código público, solo lo propio: lo ajeno da 404 igual que lo inexistente. La usan la descarga, la vista previa y el QR de la web, y el estado del trámite de la app |
| `CadenaTerritorial.php` | Departamento → provincia → municipio → localidad, compartida por el domicilio del beneficiario y la ruta de la guía (05/12/2026): `opciones()` (las cuatro listas con `padre`, más las inactivas que el registro ya tenía), `validar()` (cada nivel del de arriba; un nivel se pide solo si su padre tiene hijos activos; con los nueve departamentos cargados, 08/12/2026, se piden los cuatro en todo el país) y `nombres()` (lo que se copia en el papel). Ver MER.md, `guias_movimiento` |
| `Vigencia.php` | 60 | Hasta cuándo vale autorización, carnets (uno por actividad, `carnetDe()`), faena y guía | Lee `configuraciones` (`vigencia.{tramite}.modo/dias`); `hasta()` conserva la hora (la guía se cuenta con hora). Pantalla: `VigenciaController` |
| `QrVerificacion.php`, `CodigoQr.php` | `APP_URL` + `/{trámite}/verificar?code=<liquidación>` o `/verificar?code=<trámite>`. `liquidacion()` lee el trámite o el `recibible` y conserva los guiones. `url()` y `coincideLiquidacion()` normalizan igual. BaconQrCode (Q) y `gd` dibujan el PNG |
| `ReciboImpreso.php`, `TextoVertical.php`, `MarcaAgua.php` | Piezas de los PDF: lo que DomPDF no sabe hacer va horneado en PNG |
| `ManualUsuario.php` | Catálogo de los videos tutoriales: permiso del trámite que muestran y segundo de cada paso. Archivos en `resources/manual/` |
| `Archivos.php`, `Paginacion.php`, `Sql.php` | `Sql` tiene lo que cambia entre PostgreSQL y SQLite |

## `app/AuthIbare/` — login con Ibare

Módulo cerrado: provider, controlador, servicio, rutas y el comando
`pescador:vincular-ibare`. Sacar el provider de `bootstrap/providers.php` lo
desconecta entero. Ver [modulos/IBARE.md](modulos/IBARE.md).

## `app/Console/Commands/`

| Archivo | No obvio |
| --- | --- |
| `VerificarPagosCommand.php` | `pescador:verificar-pagos`, cada `SIREB_MINUTOS_VERIFICACION` min (10 por defecto; `routes/console.php`). Revisa lo `pendiente` con liquidación `registrada`. **En producción necesita el cron de Laravel** |
| `RevisarPagosObservadosCommand.php` | `pescador:revisar-pagos-observados`, todos los días a las 06:00 (02/12/2026). El respaldo del webhook: cruza el listado de SIREB (`pendiente`/`vencida`/`anulada`, últimos `SIREB_DIAS_OBSERVACION` días) con lo ya aprobado, y vuelve a mirar los marcados. Mismos topes que el de pagos: `--maximo=150`, 8 min, se corta con SIREB caído |
| `ProbarSirebCommand.php` | `pescador:sireb`: prueba token y catálogo. Diagnóstico |

## `routes/`

| Archivo | No obvio |
| --- | --- |
| `panel.php` | Prefijo `/panel`, middleware `funcionario` en el grupo y `permiso:` en cada ruta. Cada documento tiene `verificar-pago` y `cargar-pago`, cada una con su permiso del mismo nombre. `usuarios.buscar-funcionario` acepta `usuarios.crear` o `usuarios.editar`. Las rutas literales (`crear`, `buscar`) van antes de `{id}` |
| `portal.php` | `/mi-cuenta`, middleware `beneficiario` |
| `api-app.php` | `/api/v1/portal`, la app BeniDigital: todo pasa por `cliente.app` (clave de la app, 04/12/2026); después `auth:sanctum` + `beneficiario.app` (`Middleware/ApiApp/SoloBeneficiarioApp`) + `throttle:60,1,app`. **Cada throttle lleva prefijo**: sin él, todos los de una cuenta comparten contador. Los POST que cobran llevan `idempotente`. La incluye `api.php`. `autorizaciones/{codigo}` y su `/foto` admiten la URL codificada y `verificar?code=<liquidación>`. Ver [contrato](api/portal.md) |
| `publico.php` | Portada, enlace firmado del PDF y verificación. `/{codigo}/verificar?code=<liquidación>` al final, con `[A-Z0-9]{16}` y el mismo límite que `/verificar?code=X` y `/verificar/X` |
| `api.php` | Lo que llaman OTROS SISTEMAS, sin sesión ni CSRF (prefijo `/api`): hoy solo el webhook de SIREB, autenticado con su firma (23/11/2026). Al final incluye `api-app.php` |
| `console.php` | El scheduler: `pescador:verificar-pagos` |

## `resources/js/` — frontend

| Carpeta / archivo | No obvio |
| --- | --- |
| `pages/panel/<modulo>/{index,crear,ver,editar}.tsx` | Una carpeta por módulo. Las fichas (`ver.tsx`) reciben los `puede_*` resueltos |
| `pages/panel/catalogos/*` | Cada catálogo con su formulario e historial de tarifas de SIREB |
| `pages/panel/seguridad/roles.tsx` | La lista: rol, descripción, cuántos permisos, usuarios, editar/eliminar |
| `pages/panel/seguridad/usuarios.tsx` | La lista de usuarios, con filtro por estado y buscador |
| `pages/panel/seguridad/usuarios-formulario.tsx`, `components/panel/seguridad/buscador-funcionario.tsx` | Alta y edición. Con Ibare activo, `usuarios.buscar-funcionario` permite elegir a cualquier persona de MAMORE. Completa id y nombre editable, muestra la vigencia y ofrece ingreso manual ante un error |
| `pages/panel/seguridad/roles-formulario.tsx` | Alta y edición: casillas por módulo (la del módulo queda a medias con `indeterminate`) y «Copiar permisos de» |
| `components/panel/pagos/tarjeta-recaudaciones.tsx` | **La tarjeta de pago de las cuatro fichas** (26/10/2026): barra de tres pasos (Por pagar → Por validar → Aprobado; ámbar si venció) y en cada paso solo lo que hace falta: monto y código grandes, las dos formas de pago, la boleta cargada o el recibo. «Revisar ahora» chico en el paso 1 y botón en el 2. El paso lo deduce de `recibo` / `sireb.pago`, solo para pintar. `AvisoPagoObservado` (02/12/2026): recuadro rojo si Tesorería observó el pago, verde si se regularizó; **sin botones** |
| `components/panel/pagos/ventana-pago.tsx` | Armazón común de las ventanas de pago (`VentanaPago`: Escape, clic afuera, bloquea el fondo y no cierra mientras envía), `ResumenCobro` (monto, código y qué se paga) y `PasosNumerados`. Acá vive `DetallePago` |
| `components/panel/pagos/modal-pago-qr.tsx` | «Pagar por QR»: muestra el QR que genera SIREB (23/11/2026), con cuenta regresiva y «Generar otro» al vencer; pregunta sola si ya se pagó; «Simular pago (prueba)» solo con un QR de prueba |
| `components/comunes/qr-sireb.tsx` | Lo común del QR de SIREB para panel y portal: `ImagenQrSireb`, `useCuentaRegresiva` y `useEsperaDePago` (pregunta cada 10 s, no con la pestaña oculta) |
| `components/panel/pagos/modal-cargar-pago.tsx` | «Cargar boleta del banco» consulta los bancos de SIREB al abrirse. Permite escribir el nombre con «Otro» o si falla la lista |
| `components/panel/comunes/ficha.tsx` | **Las piezas de las cuatro fichas** (autorización, carnet, faena, guía; 23/10/2026): `BandaTitular`, `Chip` + `avisoVencimiento`, `Cifra` + `Conteo`, `BarraDisponible` + `nivelDisponible` (amarillo ≤ 50 %, rojo ≤ 20 %), `TarjetaCodigo`, `OrigenRegistro` (desde dónde se registró, con ícono; `compacto` para la columna «Registrado» de los listados, 26/11/2026), `LineaTiempo`, `Aviso`, `Tabla`/`Td`, `EnlacePdf`, `EnlaceVer`. Una ficha nueva se arma con estas |
| `components/panel/layout/aviso-aprobacion.tsx` | La tarjeta del aviso de aprobación (`toast.custom`, Toaster `aprobaciones` abajo a la derecha): una franja compacta con borde verde, «Ver» y línea de tiempo (`.barra-tiempo-aviso` en `app.css`). Prop `tono`: `observado` la pinta ámbar con ícono de documento (depósito observado, 03/12/2026) |
| `hooks/use-aprobaciones.ts` | El aviso de aprobación: escucha `.tramite.aprobado` en `private-panel` (Reverb), descarta lo que aprobó el mismo usuario (`aprobado_por`) y decide «Ver» con `usePermisos()`. Recarga la pantalla abierta si le toca: su ficha (por `ruta`) o la que se anotó con **`useAlAprobar(criterio)`** (dashboard, recibos, los cuatro listados, fichas de autorización, carnet y beneficiario); junta los avisos en una recarga a los 2 s y espera si la pestaña está oculta. Sin consulta periódica de respaldo, a propósito (03/12/2026). Escucha también `.deposito.observado` (tarjeta ámbar, misma recarga). Ver modulos/TIEMPO-REAL.md |
| `hooks/use-flash.ts` | Los mensajes flash de Laravel (`exito`, `error`, `info`, `aviso`) como toasts, en el panel y el portal. Cada uno lleva una **barra delgada** que se vacía en lo que dura (4 s; 10 s el error y el aviso) y se frena con el mouse encima: va DENTRO del texto (`.barra-tiempo-toast` en app.css) porque sonner ya usa el `::after` y la animación del toast (03/12/2026) |
| `lib/tiempo-real.ts` | Configura Echo/Reverb **solo si se compiló con `VITE_REVERB_APP_KEY`**, con un autorizador que manda la cookie `XSRF-TOKEN` (la página no tiene `<meta csrf-token>`) |
| `hooks/use-movimiento.ts` | `useConteo` (cifras que cuentan), `useMontado` (barras que se llenan), `useReducirMovimiento`: todo se apaga con «reducir movimiento» |
| `components/panel/aprovechamientos/grafico-disponible.tsx` | «Cómo bajó el disponible», en escalón; la serie la arma `AprovechamientoController::show()` (`evolucion`) |
| `lib/codigo.ts` | `formatearCodigo()`: el código de un documento como va impreso (`XXXX-XXXX-XXXX-XXXX`), también desde la URL del QR. Extrae el trámite del camino en el QR nuevo. La usan la verificación pública y la guía del panel y del portal |
| `components/panel/comunes/selector-con-busqueda.tsx` | Lista con filtro local (embarcación, asociación, domicilio) o búsqueda `remota` (MAMORE). Cada opción admite una segunda línea (`detalle`). Comparte teclado y panel en un portal `fixed` que se abre hacia arriba si abajo no entra |
| `components/panel/comunes/enlace-permitido.tsx` | Enlace a otro módulo que solo es enlace si el rol tiene su `ver`; si no, queda el texto |
| `components/comunes/texto-copiable.tsx` | Copiar con un clic; respaldo con `execCommand` fuera de HTTPS |
| `components/panel/beneficiarios/*` | La ficha del beneficiario por pestañas: pescador, comercializador, pagos |
| `components/portal/*`, `pages/portal/*` | El portal: colores claros fijos, sin `dark:` |
| `pages/portal/inicio.tsx` | Inicio del portal (26/10/2026): «Qué hacer ahora», tres cifras que llevan a su pestaña, lo vigente y el camino de trámites. Se pone al día al aprobarse un trámite suyo, por Reverb (`useAprobacionesPortal`; el `usePoll` de 60 s se quitó el 03/12/2026) |
| `hooks/use-aprobaciones-portal.ts` | El aviso en vivo del portal (03/12/2026): escucha `.tramite.aprobado` en `private-portal.{cuenta}`, junta lo aprobado para la escena, recarga Inicio / En curso / Papeles / Pagos (no los formularios) a los 1,5 s, espera si la pestaña está oculta y cambia el título. Exporta `brillaPorAprobado()` (halo de la fila) y `EVENTO_APROBADO` (cierra la ventana del QR). Escucha también `.deposito.observado` y junta esos papeles aparte (`observados`); una aprobación del mismo trámite lo descarta |
| `components/portal/aviso-deposito-observado.tsx` | La ventana sobria «Recaudaciones observó su depósito» en el centro (03/12/2026): boleta con lupa (`.escena-lupa`), el trámite, la línea de avance detenida en el pago y «Entendido» / «Ver mis trámites en curso». La muestra `layout-portal.tsx` si no hay una escena de aprobado |
| `components/portal/escena-aprobado.tsx` | La escena «¡Su trámite fue aprobado!» en el centro (portal al `body`): sello que se dibuja, línea de avance que llega a «Aprobado» (`PASOS` de `fila-tramite.tsx`), destellos con los colores de la bandera y «Ver mis papeles» / «Descargar el PDF» / «Seguir aquí». Animaciones `.escena-*` en `app.css`, quietas con «reducir movimiento» |
| `components/portal/que-hacer-ahora.tsx` | La tarjeta de lo más urgente, por orden: código vencido → depósito observado por Recaudaciones (`pago_rechazado`, 03/12/2026) → pagar (con código y «Pagar con QR») → pago en revisión → algo vence en ≤ 30 días → todo en orden → sin documentos. Lee `pago`, `debe` y `dias_restantes` de `ResumenPortal` |
| `components/portal/catalogo-tramites.tsx` | «Lo que puede tramitar» como camino: pestañas pescador/comercializador (recuerda la elegida en `localStorage`), un nodo por papel con su situación (lo tiene / en trámite / puede pedirlo / todavía no) y el detalle del elegido con «Qué llevar» para marcar |
| `components/panel/manual/*` | Botón «Manual» de la barra superior → ventana (portal a `<body>`) → reproductor con pasos que saltan al segundo |
| `components/publico/*`, `pages/publico/*` | Portada institucional y verificación |
| `components/ui/*` | Los únicos con vocabulario en inglés (`Button`, `Card`…). Un color nuevo va también a `badge.tsx` |
| `lib/utils.ts` | `bs()`, `fecha()`, `fechaInput()`, `fechaHora()`, `hace()`. **Nunca `new Date(cadena)` directo**: una fecha suelta se corre un día en UTC-4 |
| `types/*.ts` | Espejo de lo que manda cada controlador. `index.d.ts` tiene los estados de los enums |

## `resources/views/documentos/` — los PDF

El carnet (`carnet-pescador.blade.php`) ubica el QR en ambas caras, 40 y 41 pt.
Las otras vistas pasan `lado` en puntos a `partes/qr-verificacion.blade.php`:
`autorizacion-pesca.blade.php` y `permiso-faena.blade.php` 69, `guia-transporte.blade.php` 73
y `recibo-oficial.blade.php` 67. Ver [medidas en DomPDF](modulos/CARNETS.md#cuánto-mide-y-cómo-se-comprobó-15122026).
`partes/marca-no-valido.blade.php` marca las vistas previas.

## `database/`

| Archivo | No obvio |
| --- | --- |
| `migrations/2026_09_18_*` | **El núcleo**, una migración por tabla. Columna nueva va DENTRO de su migración (regla 12): al cambiar una, se rearma la base. Explicadas en [MER.md](MER.md) |
| `migrations/2026_09_01_*` | Soporte: campos del usuario, correlativos, configuración, auditoría, accesos, permisos |
| `seeders/CatalogoSeeder.php` | Los catálogos con sus tarifas de SIREB |
| `seeders/BeneficiarioSeeder.php` + `factories/BeneficiarioFactory.php` | Datos de prueba: los únicos del sistema |
| `seeders/RolPermisoSeeder.php`, `UsuarioSeeder.php`, `ConfiguracionSeeder.php` | Correrlos a mano al tocar `RolSistema` o la configuración |

## `tests/Feature/` — personal y verificación

| Archivo | Qué comprueba |
| --- | --- |
| `Panel/BuscarFuncionarioTest.php` | Búsqueda en MAMORE, permisos, contratos, errores y guardado sin otra consulta |
| `Publico/VerificacionTest.php` | Los tres formatos, límites de la ruta, lectura del trámite, recibos y liquidaciones ajenas, ausentes o mal formadas |
| `ApiApp/GuiaTest.php` | URL completa, app instalada, foto y descuento en la autorización correcta. `Guias/BuscarPorCodigoTest.php` y `Portal/GuiaEnLineaTest.php` comprueban que la liquidación sola queda fuera de la web |
| `ApiApp/PagosTest.php` | El recibo digital usa la misma URL del PDF y precarga las liquidaciones por tipo |

## Lo que NO hay que buscar porque no existe

`rubros`, `tramites`, `faenas` (la tabla vieja), `guias`, tabla `pagos`, Caja,
`en_revision`, firma de supervisión, depósitos cargados en El Pescador, el estado
`vencido`, `maatwebsite/excel`, `simple-qrcode`, `tipos_carnet`, `productos_hidrobiologicos`
y `categorias_aprovechamiento`. Todo
está en el historial de git.
