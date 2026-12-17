# Secuencia del pescador

Cómo se comunican las personas y los sistemas en cada trámite del pescador, de arriba
hacia abajo y en orden. Es material de capacitación: acompaña a
[paso-a-paso-pescador.html](paso-a-paso-pescador.html).

| Participante | Quién es |
| --- | --- |
| **Pescador** | La persona que hace el trámite |
| **Funcionario de ventanilla** | Trabaja en el SEDAG y atiende al público. Entra al sistema con Ibare |
| **Portal web o app** | Donde la persona pide sola su trámite y paga con QR, sin ir a ventanilla |
| **Sistema El Pescador** | Registra los trámites, controla las reglas y emite los documentos |
| **Paititi (Recaudaciones)** | Da el código de pago, recibe el pago y lo confirma |
| **Banco** | Donde se paga: con QR desde la app del banco o con depósito |

> Para verlo dibujado, abrí [secuencia-pescador.html](secuencia-pescador.html) en el navegador.
> Este archivo manda: si lo cambiás, regenerá el HTML con `node docs/diagramas/generar-secuencia.js`.

---

## 1. Autorización de Pesca (una por año)

Se saca en ventanilla. Dice cuántos kilos tiene disponibles para pescar.

```mermaid
%%{init: {'theme':'base','themeVariables': {'actorBkg':'#08616A','actorTextColor':'#FFFFFF','actorBorder':'#0B2F38','actorLineColor':'#5CC3BC','signalColor':'#0B2F38','signalTextColor':'#0B2F38','noteBkgColor':'#FBF4E2','noteBorderColor':'#C9A54A','noteTextColor':'#0B2F38','labelBoxBkgColor':'#E9F1F2','labelBoxBorderColor':'#08616A','labelTextColor':'#0B2F38','loopTextColor':'#08616A','sequenceNumberColor':'#FFFFFF'}}}%%
sequenceDiagram
    autonumber
    participant B as Pescador
    participant F as Funcionario de ventanilla
    participant S as Sistema El Pescador
    participant P as Paititi (Recaudaciones)
    participant BA as Banco

    B->>F: Llega con su C.I. y pide la autorización
    F->>S: Busca a la persona por su C.I.
    opt No está registrado
        F->>S: Registra sus datos: C.I., nombres, domicilio y teléfono
    end
    F->>S: Registra la autorización: kilos disponibles y tipo de embarcación
    S->>P: Registra el cobro
    P-->>S: Código de pago y QR
    S-->>F: Autorización PENDIENTE de pago
    F-->>B: Le da el código para pagar

    Note over B,BA: El pago: con QR o con depósito
    alt Paga con QR
        rect rgba(42, 120, 214, 0.13)
            Note over B,BA: Pago con QR
            F->>B: Le muestra el QR
            B->>BA: Escanea el QR con la app de su banco
            BA->>P: Paga el código
        end
    else Paga con depósito
        rect rgba(214, 120, 50, 0.15)
            Note over B,BA: Pago con depósito
            B->>BA: Deposita con el código de pago
            BA-->>B: Boleta de depósito
            B->>F: Entrega la boleta
            F->>S: Carga la boleta: banco, N° de transacción, fecha y foto
            S->>P: Envía la boleta
            P->>BA: Revisa el depósito
            BA-->>P: Depósito correcto
        end
    end
    rect rgba(201, 165, 74, 0.16)
        P-->>S: Pago confirmado
        S->>S: Aprueba la autorización y emite el recibo
        S-->>F: Autorización APROBADA
        F-->>B: Entrega la autorización y el recibo impresos
    end
    Note over F,P: Si no paga en 5 días, sigue pendiente y el funcionario le da otro código.<br/>También puede pagarla con QR desde el portal web o la app.
```

---

## 2. Carnet de pescador (uno por año)

Se saca en ventanilla, solo con la autorización ya pagada.

```mermaid
%%{init: {'theme':'base','themeVariables': {'actorBkg':'#08616A','actorTextColor':'#FFFFFF','actorBorder':'#0B2F38','actorLineColor':'#5CC3BC','signalColor':'#0B2F38','signalTextColor':'#0B2F38','noteBkgColor':'#FBF4E2','noteBorderColor':'#C9A54A','noteTextColor':'#0B2F38','labelBoxBkgColor':'#E9F1F2','labelBoxBorderColor':'#08616A','labelTextColor':'#0B2F38','loopTextColor':'#08616A','sequenceNumberColor':'#FFFFFF'}}}%%
sequenceDiagram
    autonumber
    participant B as Pescador
    participant F as Funcionario de ventanilla
    participant S as Sistema El Pescador
    participant P as Paititi (Recaudaciones)
    participant BA as Banco

    B->>F: Pide el carnet de pescador
    F->>S: Registra el carnet: asociación que lo avala y fotografía
    S->>S: ¿Tiene la autorización pagada? ¿Ya tiene un carnet al día?
    alt No tiene la autorización pagada
        S-->>F: No se registra: primero debe pagar la autorización
    else Ya tiene un carnet al día
        S-->>F: No se registra otro
    else Todo en orden
        S->>P: Registra el cobro
        P-->>S: Código de pago y QR
        S-->>F: Carnet PENDIENTE de pago
        F-->>B: Le da el código para pagar

        Note over B,BA: El pago: con QR o con depósito
        alt Paga con QR
            rect rgba(42, 120, 214, 0.13)
                Note over B,BA: Pago con QR
                F->>B: Le muestra el QR
                B->>BA: Escanea el QR con la app de su banco
                BA->>P: Paga el código
            end
        else Paga con depósito
            rect rgba(214, 120, 50, 0.15)
                Note over B,BA: Pago con depósito
                B->>BA: Deposita con el código de pago
                BA-->>B: Boleta de depósito
                B->>F: Entrega la boleta
                F->>S: Carga la boleta: banco, N° de transacción, fecha y foto
                S->>P: Envía la boleta
                P->>BA: Revisa el depósito
                BA-->>P: Depósito correcto
            end
        end
        rect rgba(201, 165, 74, 0.16)
            P-->>S: Pago confirmado
            S->>S: Aprueba el carnet y emite el recibo
            S-->>F: Carnet APROBADO
            F-->>B: Entrega el carnet y el recibo impresos
        end
    end
    Note over F,P: Si no paga en 5 días, sigue pendiente y el funcionario le da otro código.<br/>También puede pagarlo con QR desde el portal web o la app.
```

---

## 3. Permiso de faena en ventanilla (uno por cada salida a pescar) {Faena en ventanilla}

El pescador lo pide al funcionario. Dura 30 días. En ventanilla se paga **con QR o con depósito**.

```mermaid
%%{init: {'theme':'base','themeVariables': {'actorBkg':'#08616A','actorTextColor':'#FFFFFF','actorBorder':'#0B2F38','actorLineColor':'#5CC3BC','signalColor':'#0B2F38','signalTextColor':'#0B2F38','noteBkgColor':'#FBF4E2','noteBorderColor':'#C9A54A','noteTextColor':'#0B2F38','labelBoxBkgColor':'#E9F1F2','labelBoxBorderColor':'#08616A','labelTextColor':'#0B2F38','loopTextColor':'#08616A','sequenceNumberColor':'#FFFFFF'}}}%%
sequenceDiagram
    autonumber
    participant B as Pescador
    participant F as Funcionario de ventanilla
    participant S as Sistema El Pescador
    participant P as Paititi (Recaudaciones)
    participant BA as Banco

    B->>F: Pide el permiso de faena
    F->>S: Registra el permiso
    S->>P: Registra el cobro
    P-->>S: Código de pago y QR
    S-->>F: Permiso PENDIENTE de pago
    F-->>B: Le da el código para pagar

    Note over B,BA: El pago en ventanilla: con QR o con depósito
    alt Paga con QR
        rect rgba(42, 120, 214, 0.13)
            Note over B,BA: Pago con QR
            F->>B: Le muestra el QR
            B->>BA: Escanea el QR con la app de su banco
            BA->>P: Paga el código
        end
    else Paga con depósito
        rect rgba(214, 120, 50, 0.15)
            Note over B,BA: Pago con depósito
            B->>BA: Deposita con el código de pago
            BA-->>B: Boleta de depósito
            B->>F: Entrega la boleta
            F->>S: Carga la boleta: banco, N° de transacción, fecha y foto
            S->>P: Envía la boleta
            P->>BA: Revisa el depósito
            BA-->>P: Depósito correcto
        end
    end
    rect rgba(201, 165, 74, 0.16)
        P-->>S: Pago confirmado
        S->>S: Aprueba el permiso y emite el recibo
        S-->>F: Permiso APROBADO
        F-->>B: Entrega el permiso y el recibo impresos
    end
    Note over B,S: Sale a pescar con el permiso. El permiso no descuenta kilos:<br/>los descuenta la guía del comercializador que le compra.
```

## 4. Permiso de faena desde el portal web o la app {Faena en portal o app}

El pescador lo pide solo, sin ir a ventanilla. Entra con su C.I. y su clave. Desde el portal o la
app se paga **solo con QR**.

```mermaid
%%{init: {'theme':'base','themeVariables': {'actorBkg':'#08616A','actorTextColor':'#FFFFFF','actorBorder':'#0B2F38','actorLineColor':'#5CC3BC','signalColor':'#0B2F38','signalTextColor':'#0B2F38','noteBkgColor':'#FBF4E2','noteBorderColor':'#C9A54A','noteTextColor':'#0B2F38','labelBoxBkgColor':'#E9F1F2','labelBoxBorderColor':'#08616A','labelTextColor':'#0B2F38','loopTextColor':'#08616A','sequenceNumberColor':'#FFFFFF'}}}%%
sequenceDiagram
    autonumber
    participant B as Pescador
    participant A as Portal web o app
    participant S as Sistema El Pescador
    participant P as Paititi (Recaudaciones)
    participant BA as Banco

    B->>A: Entra con su C.I. y su clave
    B->>A: Pide el permiso de faena
    A->>S: Envía el pedido
    S->>S: ¿Tiene otro permiso sin pagar o todavía al día?
    alt Tiene otro
        S-->>A: No se puede pedir otro
        A-->>B: Le avisa: primero pague el anterior o espere a que venza
    else No tiene
        S->>P: Registra el cobro
        P-->>S: Código de pago y QR
        S-->>A: Permiso PENDIENTE de pago

        A-->>B: Le muestra el QR en la pantalla
        rect rgba(42, 120, 214, 0.13)
            Note over B,BA: Pago con QR (desde el portal o la app solo se paga con QR)
            B->>BA: Escanea el QR con la app de su banco
            BA->>P: Paga el código
        end
        rect rgba(201, 165, 74, 0.16)
            P-->>S: Pago confirmado
            S->>S: Aprueba el permiso y emite el recibo
            S-->>A: Permiso APROBADO
            A-->>B: Ve el permiso aprobado y el recibo en la pantalla
        end
    end
    Note over B,S: Si no paga en ese momento, el permiso queda pendiente:<br/>puede volver a entrar y pagarlo con QR.
```
