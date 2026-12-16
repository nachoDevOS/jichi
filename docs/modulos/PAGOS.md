# Pagos — se pagan y se validan en SIREB

> **Desde el 02/10/2026 el pago vive en Recaudaciones (SIREB).** Se retiraron la
> tabla `pagos`, la Caja, el control de boletas en El Pescador (validar / observar /
> corregir) y el estado `en_revision`; están en el historial de git. Desde el
> 03/10/2026 El Pescador puede **cargar** un pago en SIREB, pero **nunca validarlo**.

## Cómo se paga hoy

```
El Pescador registra el documento ──▶ registra su LIQUIDACIÓN en SIREB (código de pago, 5 días para pagar)
                                        │
        el titular paga; el pago se CARGA en SIREB —allá, o desde la ficha con «Cargar pago»—
                                        │
                    el encargado de SIREB VALIDA el pago (El Pescador no)
                                        │
El Pescador pregunta (webhook de SIREB / botón «Verificar pago» / pescador:verificar-pagos cada 10 min)
          ├─ pendiente, pago en revisión ─▶ la ficha muestra «Pago informado · Por validar»
          ├─ pagada, pago confirmado     ─▶ APROBADO + RECIBO
          └─ vencida                     ─▶ sigue PENDIENTE (08/10/2026)

Ya aprobado, Tesorería puede OBSERVAR el pago (no cuadra con el banco):
          ├─ la liquidación vuelve a pendiente ─▶ sigue APROBADO; el panel avisa, sin botones
          └─ SIREB lo vuelve a dar por pagado   ─▶ «Pago regularizado» (02/12/2026)
```

### Por carriles: quién hace qué (03/12/2026)

Probado con avisos reales de test.sireb: el `pago_confirmado` de la autorización #8 la
aprobó y emitió el recibo 000015 en el mismo segundo.

```
 TITULAR / VENTANILLA       │  SISTEMA PESCADOR (El Pescador)      │  PAITITI (SIREB)
════════════════════════════╪════════════════════════════════╪═══════════════════════════════
                            │                                │
 ┌───────────────────────┐  │                                │
 │ 1. Pide el trámite    │──┼─▶┌──────────────────────────┐  │
 │ (autorización, carnet,│  │  │ 2. Registra el trámite   │  │
 │  faena o guía)        │  │  │    estado: PENDIENTE     │  │
 └───────────────────────┘  │  └────────────┬─────────────┘  │
                            │               │ POST /liquidaciones
                            │               └────────────────┼─▶┌──────────────────────────┐
                            │                                │  │ 3. Crea la liquidación   │
                            │  ┌──────────────────────────┐  │  │    (la deuda): PENDIENTE │
                            │  │ Guarda el id y el código │◀─┼──┤    código JREM-…         │
                            │  │ de la liquidación        │  │  └──────────────────────────┘
                            │  └──────────────────────────┘  │
 ┌───────────────────────┐  │                                │
 │ 4. PAGA               │  │                                │
 │  · QR ────────────────┼──┼────────────────────────────────┼─▶┌──────────────────────────┐
 │  · Depósito: entrega  │  │  ┌──────────────────────────┐  │  │ 5. Confirma el pago      │
 │    la boleta ─────────┼──┼─▶│ Carga la boleta ─────────┼──┼─▶│  · QR: la pasarela, sola │
 └───────────────────────┘  │  └──────────────────────────┘  │  │  · Depósito: Tesorería   │
                            │                                │  │    valida la boleta      │
                            │                                │  │ → liquidación PAGADA     │
                            │                                │  └────────────┬─────────────┘
                            │                                │               │
                            │  ┌──────────────────────────┐  │  webhook firmado
                            │  │ 6. Recibe el aviso       │◀─┼───────────────┘
                            │  │  · ¿firma válida?        │  │  POST /api/sireb/eventos
                            │  │  · ¿repetido?            │──┼─▶ responde 200 al instante
                            │  └────────────┬─────────────┘  │
                            │               │ (no cree en el aviso)
                            │  ┌────────────▼─────────────┐  │  GET /liquidaciones/{id}
                            │  │ 7. Vuelve a preguntar    │──┼─▶┌──────────────────────────┐
                            │  │                          │◀─┼──┤ «pagada + confirmado»    │
                            │  └────────────┬─────────────┘  │  └──────────────────────────┘
                            │  ┌────────────▼─────────────┐  │
                            │  │ 8. APRUEBA el trámite    │  │
                            │  │    + emite el RECIBO     │  │
                            │  └────────────┬─────────────┘  │
 ┌───────────────────────┐  │               │                │
 │ 9. Recibe su papel    │◀─┼───────────────┘                │
 │    impreso + recibo   │  │                                │
 └───────────────────────┘  │                                │
                            │                                │
 ─ ─ ─ ─ ─ ─ ─ ─ ─ ─ ─ ─ ─ ─│─ DESPUÉS (solo si pasa) ─ ─ ─ ─│─ ─ ─ ─ ─ ─ ─ ─ ─ ─ ─ ─ ─ ─ ─ ─
                            │                                │  ┌──────────────────────────┐
                            │  ┌──────────────────────────┐  │  │ Tesorería OBSERVA el     │
                            │  │ Sigue APROBADO.          │◀─┼──┤ pago (pago_observado)    │
                            │  │ Panel: recuadro ROJO     │  │  └────────────┬─────────────┘
                            │  │ (sin botones)            │  │               │ lo corrige
                            │  │ → VERDE al regularizar   │◀─┼──────────── pago_confirmado
                            │  └──────────────────────────┘  │
 El titular no ve nada      │                                │

 RESPALDOS, si el webhook no llega: botón «Verificar pago» · pescador:verificar-pagos cada 10 min
 · ventana del QR abierta → todos hacen el paso 7.
```

- **Paso 6:** una firma que no coincide responde 401 y deja el motivo en Registro SIREB. Ver
  [PAGO-QR.md](PAGO-QR.md#el-webhook).
- **Paso 7:** el aviso no aprueba nada por sí solo. Un aviso falso o equivocado no pasa de acá.
- **Paso 8:** `ConfirmarPagoService` aprueba con las reglas de cada `Revisar*Service` y emite
  el recibo en una sola transacción.

| Pieza | Qué hace |
| --- | --- |
| Trait `LiquidableSireb` + columnas `sireb_*` | La liquidación de cada documento: clave, id, código público, estado, y en `sireb_envio` lo enviado, la respuesta y el último `pago` informado |
| `LiquidarSirebService` | Prepara, envía y anula la liquidación. La `Idempotency-Key` se guarda antes de llamar. **Antes de anular consulta**: con un pago cargado no anula |
| `CargarPagoService` | «Cargar pago»: N° de transacción, banco, fecha del depósito y el comprobante **obligatorio** (un archivo de hasta 5 MB, `PESCADOR_COMPROBANTE_PAGO_MAX_KB`; multipart desde HU-104, 03/12/2026; El Pescador guarda copia). Sobre una liquidación pendiente sin pago, o vencida si el depósito es de hasta el vencimiento |
| `ConfirmarPagoService` | Consulta `GET /liquidaciones/{id}`: aprueba y emite el recibo, y guarda el pago informado |
| `VerificarPagosCommand` | `pescador:verificar-pagos`, cada `SIREB_MINUTOS_VERIFICACION` minutos (por defecto 10, de 1 a 59; 03/12/2026). Es el respaldo del webhook y necesita el cron de Laravel. Menos de 2 no adelanta nada: cada trámite se consulta como mucho una vez cada 2 min (`reservarConsulta()`) |
| `PagoObservadoService` + `RevisarPagosObservadosCommand` | El pago que Tesorería observa después de confirmado: marca y regulariza, sin tocar el estado ni el recibo. Webhook y una pasada diaria a las 06:00. Ver [SIREB.md](SIREB.md#pago-observado-por-tesorería-02122026) |
| `DepositoObservadoService` + `AnotarDepositoObservadoJob` | El depósito que SIREB rechaza ANTES de aprobar (`pago_rechazado`, 03/12/2026): el trámite sigue pendiente; se guarda el aviso y se avisa en vivo al panel (tarjeta ámbar) y al portal (ventana al centro). Ver [SIREB.md](SIREB.md#depósito-observado-el-pago_rechazado-03122026) |
| `TarjetaRecaudaciones` | La tarjeta de las cuatro fichas: estado de la liquidación, código de pago copiable, pago informado o «Pago cargado: No / Sin verificar», «Cargar pago», «Verificar pago» y el recibo |
| `TramiteAprobado` (evento de Reverb) + hook `useAprobaciones()` | El aviso flotante de aprobación en todo el panel (ver abajo) |
| `TramiteAprobadoPortal` + hook `useAprobacionesPortal()` | La escena «¡Su trámite fue aprobado!» en el portal web del titular (ver abajo) |

### Banco del pago manual (16/12/2026)

En autorización, carnet, faena y guía, cada vez que se abre «Cargar pago» se pide
a Recaudaciones la lista de bancos activos, sin caché. Elija el banco de la boleta
o seleccione **«Otro»** y escriba el nombre. Si la lista no está disponible, aparece
un aviso y queda el campo de texto. El envío del pago sigue requiriendo que SIREB responda.

Una vez revisada la liquidación, El Pescador verifica el banco elegido **antes de
subir el comprobante**. Si ya no existe o está inactivo, pide elegir otro. Si SIREB
lo rechaza por ese motivo al recibir la boleta, se borra la copia y se muestra el
mismo aviso. Con «Otro» se envía solo el nombre y se omite la consulta del banco.

Al aprobar, el recibo conserva el nombre y el identificador que devuelve SIREB
en el pago confirmado. `recibos.entidad_bancaria_id` queda en `null` con «Otro» o QR.
El identificador es interno y en la ficha se sigue viendo el nombre.

### Aviso de aprobación en todo el panel (03/12/2026)

Cuando un trámite queda **aprobado**, todos los funcionarios con el panel abierto ven una
tarjeta compacta **abajo a la derecha** (una franja con borde verde, ícono que late, «Carnet
aprobado» y en la línea de abajo N° y titular, botón «Ver» y una línea que marca los 15 s que
le quedan y se frena con el mouse encima). Va en su propio `<Toaster id="aprobaciones">`: los mensajes de las
acciones siguen arriba. Componente: `components/panel/layout/aviso-aprobacion.tsx`.

- **Sale por el resultado, no por el aviso del webhook.** El webhook solo dispara la consulta
  (paso 7); el toast sale cuando ya hay aprobación y recibo, venga del webhook, el cron, el
  botón o el QR. Un `prueba`, un repetido o un aviso rechazado no muestran nada.
- **Llega solo por Reverb** (WebSockets, menos de 1 s). **No hay consulta periódica de
  respaldo**: se quitó a pedido del responsable (03/12/2026), para que el panel no haga
  peticiones de fondo. Si Reverb está caído, ese aviso se pierde; la aprobación y el recibo
  no. Todo el detalle (piezas, configuración en local y en Coolify, cómo comprobarlo) está en
  [TIEMPO-REAL.md](TIEMPO-REAL.md).
- **No se le avisa al funcionario lo que aprobó él mismo** («Verificar pago»): ya se lo dijo
  el mensaje del botón. El evento lleva `aprobado_por` (`auth()->id()`); el webhook y el cron
  no tienen usuario, así que esos avisan a todos.
- **Lo ven todos los funcionarios** del canal `panel`, por decisión del responsable. El botón
  «Ver» sale solo si el rol puede abrir ese módulo; si no, sería un 403.
- **La pantalla abierta se actualiza sola** si el trámite le toca: su ficha, el listado del
  módulo, la ficha del titular, de la autorización y del carnet de los que cuelga, Recibos y
  el tablero. Los formularios no. Una sola recarga cada 2 s aunque lleguen varios avisos, y
  nada con la pestaña oculta. Detalle y tabla en [TIEMPO-REAL.md](TIEMPO-REAL.md#5-la-pantalla-abierta-se-actualiza-sola).
- **Al portal web del titular** le llega su propio aviso (`TramiteAprobadoPortal`, canal de su
  cuenta), sin ids internos: una escena en el centro con el sello, la línea de avance que llega
  a «Aprobado» y destellos, y su lista se pone al día. Vale para cualquier forma de pago (QR,
  depósito, lo que valida Tesorería) y cualquier origen. El refresco de 60 s que tenía el
  portal se quitó. Ver [TIEMPO-REAL.md](TIEMPO-REAL.md#6-el-portal-web-su-trámite-fue-aprobado).
- La app BeniDigital no cambia: no usa Reverb.

Pruebas: `tests/Feature/Pagos/AvisoAprobacionTest.php` (8).

## Lo que se puede hacer según SIREB

| SIREB dice | Cargar pago | Eliminar el trámite | Verificar pago |
| --- | :-: | --- | --- |
| Pendiente, sin pago | ✔ | ✔ se anula la liquidación | Sigue pendiente |
| Pendiente, pago en revisión | ✘ | ✘ | Sigue pendiente, muestra el pago |
| Pagada | ✘ | ✘ se aprueba en su lugar | Aprueba + recibo |
| Vencida, sin pago | ✔ solo con depósito de hasta el vencimiento (03/12/2026) | ✔ sin pedir anular | Se ofrece junto a «Generar nueva liquidación»; el comando no la consulta (08/10/2026) |
| Vencida, con el depósito cargado a tiempo | ✘ | ✘ | Sigue en revisión: el comando la consulta y aprueba cuando la validen |
| Anulada | ✘ | ✔ sin pedir anular | Igual que vencida |

El detalle —contrato con SIREB, reintentos, idempotencia— está en
[SIREB.md](SIREB.md). El recibo, en [RECIBOS.md](RECIBOS.md).

## Lo que NO hace El Pescador

- **No valida pagos**: lo aprobado es lo que SIREB dio por pagado, con las reglas
  propias de cada documento, que siguen valiendo al aprobar.
- No descarga comprobantes desde SIREB. Conserva una copia de los que ventanilla carga desde El Pescador y SIREB acepta.
- No cobra en efectivo ni por QR.
