# Secuencia del comercializador

Cómo se comunican las personas y los sistemas en cada trámite del comercializador, de
arriba hacia abajo y en orden. Es material de capacitación: acompaña a
[paso-a-paso-comercializador.html](paso-a-paso-comercializador.html).

| Participante | Quién es |
| --- | --- |
| **Comercializador** | La persona que compra pescado y lo traslada |
| **Funcionario de ventanilla** | Trabaja en el SEDAG y atiende al público. Entra al sistema con Ibare |
| **Portal web o app** | Donde la persona pide sola su trámite y paga con QR, sin ir a ventanilla |
| **Sistema El Pescador** | Registra los trámites, controla las reglas y emite los documentos |
| **Paititi (Recaudaciones)** | Da el código de pago, recibe el pago y lo confirma |
| **Banco** | Donde se paga: con QR desde la app del banco o con depósito |

> Para verlo dibujado, abrí [secuencia-comercializador.html](secuencia-comercializador.html) en el navegador.
> Este archivo manda: si lo cambiás, regenerá el HTML con `node docs/diagramas/generar-secuencia.js`.

---

## 1. Carnet de comercializador (uno por año)

Se saca en ventanilla. El comercializador no necesita autorización de pesca.

```mermaid
%%{init: {'theme':'base','themeVariables': {'actorBkg':'#08616A','actorTextColor':'#FFFFFF','actorBorder':'#0B2F38','actorLineColor':'#5CC3BC','signalColor':'#0B2F38','signalTextColor':'#0B2F38','noteBkgColor':'#FBF4E2','noteBorderColor':'#C9A54A','noteTextColor':'#0B2F38','labelBoxBkgColor':'#E9F1F2','labelBoxBorderColor':'#08616A','labelTextColor':'#0B2F38','loopTextColor':'#08616A','sequenceNumberColor':'#FFFFFF'}}}%%
sequenceDiagram
    autonumber
    participant B as Comercializador
    participant F as Funcionario de ventanilla
    participant S as Sistema El Pescador
    participant P as Paititi (Recaudaciones)
    participant BA as Banco

    B->>F: Llega con su C.I. y pide el carnet
    F->>S: Busca a la persona por su C.I.
    opt No está registrado
        F->>S: Registra sus datos: C.I., nombres, domicilio y teléfono
    end
    F->>S: Registra el carnet: asociación que lo avala y fotografía
    S->>S: ¿Ya tiene un carnet de comercializador al día?
    alt Ya tiene uno
        S-->>F: No se registra otro
        F-->>B: Ya tiene un carnet que vale
    else No tiene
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

## 2. Guía Única de Transporte en ventanilla (una por cada traslado) {Guía en ventanilla}

El comercializador la pide al funcionario. Dura 5 días. Antes de registrarla, el sistema
controla al pescador que le vendió el pescado. En ventanilla se paga **con QR o con depósito**.

```mermaid
%%{init: {'theme':'base','themeVariables': {'actorBkg':'#08616A','actorTextColor':'#FFFFFF','actorBorder':'#0B2F38','actorLineColor':'#5CC3BC','signalColor':'#0B2F38','signalTextColor':'#0B2F38','noteBkgColor':'#FBF4E2','noteBorderColor':'#C9A54A','noteTextColor':'#0B2F38','labelBoxBkgColor':'#E9F1F2','labelBoxBorderColor':'#08616A','labelTextColor':'#0B2F38','loopTextColor':'#08616A','sequenceNumberColor':'#FFFFFF'}}}%%
sequenceDiagram
    autonumber
    participant B as Comercializador
    participant F as Funcionario de ventanilla
    participant S as Sistema El Pescador
    participant P as Paititi (Recaudaciones)
    participant BA as Banco

    B->>F: Pide la guía: a quién compró, productos, kilos, ruta y vehículo
    F->>S: Registra la guía
    S->>S: Controla al pescador que vendió: ¿autorización al día?<br/>¿pagó al menos un permiso de faena? ¿le alcanzan los kilos?
    alt No cumple alguna
        S-->>F: No se puede hacer la guía, y dice por qué<br/>(si faltan kilos, cuántos le quedan al pescador)
        F-->>B: Le explica por qué no se puede
    else Cumple las tres
        S->>S: Registra la guía y resta los kilos al pescador
        S->>P: Registra el cobro: kilos por el precio de cada producto
        P-->>S: Código de pago y QR
        S-->>F: Guía PENDIENTE de pago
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
            S->>S: Aprueba la guía y emite el recibo
            S-->>F: Guía APROBADA
            F-->>B: Entrega la guía y el recibo impresos
        end
    end
    Note over F,P: Si no la paga, el funcionario la elimina y los kilos vuelven al pescador.
    Note over B,S: Viaja con la guía. En el control escanean su QR<br/>y el sistema muestra si vale hoy.
```

## 3. Guía Única de Transporte desde el portal web o la app {Guía en portal o app}

El comercializador la pide solo, sin ir a ventanilla. Entra con su C.I. y su clave. El sistema
hace el mismo control del pescador. Desde el portal o la app se paga **solo con QR**.

```mermaid
%%{init: {'theme':'base','themeVariables': {'actorBkg':'#08616A','actorTextColor':'#FFFFFF','actorBorder':'#0B2F38','actorLineColor':'#5CC3BC','signalColor':'#0B2F38','signalTextColor':'#0B2F38','noteBkgColor':'#FBF4E2','noteBorderColor':'#C9A54A','noteTextColor':'#0B2F38','labelBoxBkgColor':'#E9F1F2','labelBoxBorderColor':'#08616A','labelTextColor':'#0B2F38','loopTextColor':'#08616A','sequenceNumberColor':'#FFFFFF'}}}%%
sequenceDiagram
    autonumber
    participant B as Comercializador
    participant A as Portal web o app
    participant S as Sistema El Pescador
    participant P as Paititi (Recaudaciones)
    participant BA as Banco

    B->>A: Entra con su C.I. y su clave
    B->>A: Pide la guía: a quién compró, productos, kilos, ruta y vehículo
    A->>S: Envía el pedido
    S->>S: Controla al pescador que vendió: ¿autorización al día?<br/>¿pagó al menos un permiso de faena? ¿le alcanzan los kilos?
    alt No cumple alguna
        S-->>A: No se puede hacer la guía, y dice por qué<br/>(si faltan kilos, cuántos le quedan al pescador)
        A-->>B: Le explica por qué no se puede
    else Cumple las tres
        S->>S: Registra la guía y resta los kilos al pescador
        S->>P: Registra el cobro: kilos por el precio de cada producto
        P-->>S: Código de pago y QR
        S-->>A: Guía PENDIENTE de pago

        A-->>B: Le muestra el QR en la pantalla
        rect rgba(42, 120, 214, 0.13)
            Note over B,BA: Pago con QR (desde el portal o la app solo se paga con QR)
            B->>BA: Escanea el QR con la app de su banco
            BA->>P: Paga el código
        end
        rect rgba(201, 165, 74, 0.16)
            P-->>S: Pago confirmado
            S->>S: Aprueba la guía y emite el recibo
            S-->>A: Guía APROBADA
            A-->>B: Ve la guía aprobada y el recibo en la pantalla
        end
    end
    Note over B,S: Si no la paga, en ventanilla la eliminan y los kilos vuelven al pescador.<br/>Viaja con la guía. En el control escanean su QR y el sistema muestra si vale hoy.
```
