# Módulo Carnets — la impresión de la credencial

El plástico que la persona se lleva cuando su carnet queda aprobado. Reemplaza a
la credencial que la unidad venía mandando a imprimir por fuera, una por una.

> Este documento cubre **la impresión**. Cómo NACE un carnet —un carnet vigente
> por actividad, el pescador con su autorización, el pago en SIREB— está en
> [REGLAS-NEGOCIO.md](../REGLAS-NEGOCIO.md) (paso 3), en
> [ARQUITECTURA.md](../ARQUITECTURA.md) y en `EmitirCarnetService`.
> Revisado contra el código el 03/10/2026.

---

## 0. El diseño del 23/10/2026 — manda sobre §1, §4 y §6

Se rehízo la tarjeta guiándose por la credencial de la Gobernación, pero
**horizontal** (243 × 153 pt, CR80). Lo que dicen §1, §4 y §6 sobre el fondo
horneado, las tiras blancas, el texto perfilado y el encabezado en dos pisos
**es del diseño anterior**; queda como historia.

**Frente, blanco:**

| Zona | Qué lleva |
| --- | --- |
| Banda izquierda (22 pt) | Verde `#0c6b32` con «GOBERNACIÓN» girado (PNG de `TextoVertical`, en negrita) y un filete dorado `#c9a84c` |
| Encabezado | Escudo (`carnet-escudo-solo.png`) + logo «BENI» (`carnet-beni.png`) a la izquierda; «SERVICIO DEPARTAMENTAL AGROPECUARIO / SEDAG - BENI / Unidad de Pesca» a la derecha; regla verde |
| Columna de la foto | Foto **redonda** con doble aro, el C.I. debajo y el QR |
| Columna de los datos | «CÉDULA DE <ACTIVIDAD>», el nombre en mayúscula, asociación, localidad · provincia (del domicilio, de Territorio), dirección |
| Franja de abajo | Registro, cupo (solo si `cupoImpreso()`) y válido hasta, sobre verde claro |

**Dorso, verde:** escudo + logo en blanco (`carnet-beni-blanco.png`), «SEDAG -
BENI», regla dorada, el título de la Dirección, las siete reglas y una tarjeta
blanca con el QR, el código escrito y la línea de firma.

**Lo no obvio:**

- **La foto redonda se hace en GD** (`fotoRedonda()`): DomPDF dibuja
  `border-radius` pero no recorta imágenes con él. Recorte cuadrado a un tercio
  de arriba, máscara circular y reducción a 360 px.
- **Los altos de cada renglón van declarados y MEDIDOS:** en el PDF cada línea
  avanza ~1,53 veces su cuerpo. El nombre ocupa 12 pt (18 en dos líneas); un
  valor, 8,5 (13 en dos). Con menos, la última línea se corta.
- **Un texto que no entra en una línea pasa a dos, y si tampoco entra se achica**
  (`texto()`): hasta el 70% de su cuerpo de dos líneas, con un 0,85 de margen
  porque las palabras no se parten. Peor caso medido —nombre, asociación y
  dirección de dos líneas—: el texto más bajo termina en 117,8 pt y la franja
  empieza en 124.
- El PDF bajó de **1,86 MB a ~330 KB**: el escudo viejo pesaba 1,8 MB.
- `partes/texto-perfilado.blade.php` quedó **sin uso** (solo lo usaba el carnet); se borró el 08/12/2026.

---

## 1. El diseño: un calco de la cédula de papel

La tarjeta reproduce la credencial que el SEDAG viene entregando: el mismo verde
con el sello de agua, el mismo encabezado, el mismo título en rojo perfilado de
dorado, la foto a la izquierda con la cédula debajo y los seis renglones sobre
sus tiras blancas.

```
┌───────────────────────────────────────────────────────────────┐
│ [escudo] GOBERNACIÓN        │ SECRETARÍA DPTAL. DE …          │
│          GOB. AUT. DEPT. DEL│ RECURSOS NATURALES Y …          │
│          BENI               │      SEDAG - BENI               │
│               C É D U L A   D E   P E S C A D O R              │
│ ┌────────┐  NOMBRE     : ▓ Jesús Acosta Cervantes ▓            │
│ │        │  ASOCIACIÓN : ▓ Pacusito                ▓            │
│ │  FOTO  │  CIUDAD     : ▓ Riberalta               ▓            │
│ │        │  PROVINCIA  : ▓ Yacuma                  ▓            │
│ └────────┘  DIRECCIÓN  : ▓ Puerto Almacén          ▓            │
│ ▓C.I. 3277571▓ REGISTRO: ▓ 000002 ▓ CUPO : ▓ 800 KG ▓          │
└───────────────────────────────────────────────────────────────┘

   ▓ = tira BLANCA con la letra negra fina; los rótulos, blancos
       perfilados, van directo sobre el verde.
```

> **Se probó una versión «mejorada»** —el nombre grande y sin rótulo, los datos
> sueltos sobre el verde en vez de sobre tiras, dos filetes separando bloques— y
> se descartó. Quien recibe la credencial está acostumbrado a ese formato, y el
> inspector que la revisa en el río la reconoce de lejos por su forma: una
> tarjeta rediseñada se lee como si fuera otro documento.

### En pantalla no hay maqueta

La vista previa dibujada en React («ASÍ VA A SALIR EL CARNET») se retiró con el
modelo viejo. Hoy la ficha del carnet tiene el botón **«Imprimir carnet»**, que
abre **el PDF de verdad** en una pestaña aparte, y la ficha del beneficiario
muestra una credencial en miniatura (`CredencialMini`) con los datos que se dictan
en el mostrador —no es una réplica del plástico—. Lo que se mira antes de
imprimir es el archivo que va a salir, no una promesa de cómo va a salir.

---

## 2. Cuándo se puede imprimir

```
PENDIENTE ──(SIREB: pagada)──▶ APROBADO ──▶ ACÁ se puede imprimir
   │                              └── revocado: ya no se imprime
   └── el carnet YA EXISTE, pero no autoriza a nada
PENDIENTE ──(SIREB: vencida)──▶ sigue PENDIENTE (08/10/2026): nunca se imprime
```

**El carnet existe desde PENDIENTE y no se puede imprimir hasta APROBADO.** No
habilita hasta que se paga en SIREB: impreso antes, el plástico saldría con
todos sus datos y sin autorizar nada.

Lo dice `Carnet::puedeImprimirse()`:

| Condición | Por qué |
| --- | --- |
| `yaFueAprobado()` | Pasó por la aprobación (aprobado o revocado). Pendiente y no pagado no |
| No está `revocado` | Revocar es una baja: reimprimirlo devolvería a la calle un documento que el sistema ya desconoció |
| Su autorización no está revocada | Sin efecto (Regla 5 de REGLAS-NEGOCIO): no se imprime |

**Un carnet fuera de fecha sí se imprime.** Sigue `aprobado` —la vigencia la dicen
las fechas, no el estado— y es la reimpresión de un documento que existió.

**Reimprimir no consume nada ni cambia nada.** El registro es el mismo y el PDF
sale idéntico. Por eso el botón no se esconde después de la primera impresión:
el carnet se pierde, se moja y se rompe, y esa es justamente la vez que hace falta.

---

## 3. Imprimir no escribe nada

`GET /panel/carnets/{carnet}/imprimir`, permiso `carnets.imprimir`, dibuja el
documento y **no escribe nada**: por eso puede ser GET, igual que el recibo y a
diferencia del resto del circuito. Ya no existe «marcar impreso» ni la columna
`fecha_generacion`: se retiraron con el modelo viejo.

El portal del beneficiario **no** descarga el carnet: perdido, se revoca y se
repone en ventanilla (ver «Reposición» en REGLAS-NEGOCIO). Sí muestra la vista
previa «NO VÁLIDO» mientras está pendiente.

---

## 4. Qué dice la tarjeta, y qué no

| Elemento | De dónde sale |
| --- | --- |
| Encabezado | Escudo + «GOBERNACIÓN / GOBIERNO AUTÓNOMO DEPARTAMENTAL DEL / BENI», filete, y el bloque de la Secretaría con «SEDAG - BENI» |
| Título | «CÉDULA DE PESCADOR» / «CÉDULA DE COMERCIALIZADOR»: `carnets.tipo_actor` |
| C.I. (debajo de la foto, en su propia tira) | `Beneficiario::documento_identidad` |
| Foto | `beneficiarios.foto`, recortada y reducida, embebida en base64 |
| NOMBRE | `Beneficiario::nombreCompleto` |
| ASOCIACIÓN | `carnets.asociacion_id` → nombre de la asociación |
| CIUDAD | La ficha del beneficiario, en su propio renglón |
| PROVINCIA | Ídem. Entera, ya no abreviada |
| DIRECCIÓN | La ficha del beneficiario |
| REGISTRO | `Carnet::registro_legible` — la columna `nro` con seis dígitos: `000013`. Por gestión, asignado al aprobar |
| CUPO | `Carnet::cupoImpreso()` = `volumen_total_kg` de su autorización. **Segundo par del último renglón**, y solo si la actividad lo lleva (`TipoActor::requiereAprovechamiento()`) |

**Son SEIS renglones, siempre, para cualquier actividad.** El último es
`REGISTRO`, solo para el comercializador y partido en `REGISTRO + CUPO` para el
pescador —38 pt útiles cada valor—. El salto entre renglones es fijo: 14 pt
desde los 66.

> **La gestión ya no se imprime.** Compartía el último renglón con el registro;
> hoy ese lugar es del cupo. La gestión la dice la verificación pública del QR,
> junto con la vigencia de hoy.

> **LLEGAR A SEIS COSTÓ SACAR DATOS DE LA COLUMNA:** la actividad se fue al
> **título** —con «CÉDULA DE COMERCIALIZADOR» arriba, un renglón imprimía dos
> veces la misma palabra— y eso liberó el lugar para darle a CIUDAD y a
> PROVINCIA una tira entera cada una. **«PROVINCIA» volvió entera**: se abreviaba
> a «PROV.» porque el rótulo de un segundo par tiene una caja de 32 pt y la
> palabra mide 33,2 a 6,1 pt bold. El rótulo de un renglón entero tiene 44.

> **OJO CON LOS RÓTULOS DE UN SEGUNDO PAR.** El cálculo de encogido de `texto()`
> protege a los VALORES: si un nombre no entra, se achica. Los rótulos son
> constantes y nadie los mide, así que uno largo se desborda en silencio sobre
> lo que tenga al lado. Pasó con «PROVINCIA» cuando compartía renglón: a 6,1 pt
> bold mide 33,2 en una caja de 32, y en el PDF salía «PROVINCIACercado» pegado.
>
> Volvió a pasar con «GESTIÓN», cuando todavía se imprimía: con una caja de
> 27 pt salía «GESTIÓN2026» pegado. Hoy el segundo rótulo es «CUPO», que entra.
>
> Antes de poner un rótulo en un renglón partido, medirlo:
> **caracteres × 0,605 × cuerpo**, y dejarle un par de puntos de margen.

### El registro es un número para dictar, no la llave

«REGISTRO» lleva el número del libro —`000013`—, no el código de 16: en el
plástico entra un número que se dicta por teléfono y se busca en el libro. Como
cuenta **por gestión**, el `000002` de 2026 y el de 2027 son dos credenciales
distintas: quien necesita saber cuál es, escanea el QR. El código sigue
existiendo, en el dorso, y es el que abre la verificación pública.

### Los rótulos van en blanco grueso Y perfilado

El blanco es lo que separa el andamio del dato. «NOMBRE» no es información: es el
cartelito que dice qué se está leyendo. En el verde oscuro del valor pesaba lo
mismo que el nombre de la persona y el ojo tenía que descartarlo en cada renglón.

**El contorno se sacó una vez y hubo que devolverlo, el 22/09/2026.** El
argumento para sacarlo era que lo que resolvía el problema de verdad era
agrandarlos, y que sin borde se leían francamente blancos en vez de
blancos-con-suciedad. Medido sobre el PDF, era falso: en blanco puro los rótulos
daban **3,3 : 1** contra los tramos claros del sello —debajo del mínimo
legible—, y así desaparecen en un carnet impreso con poco tóner.

**Las dos cosas hacían falta, no una.** El cuerpo es la única palanca contra un
blanco que se lee gris; el contorno es la única contra un fondo que cambia de
tono debajo de la letra. Con el contorno puesto, el anillo verde oscuro que
rodea cada glifo da **13,6 : 1** contra el blanco, y ese número no depende de
por dónde pase el sello. El cuerpo se dejó en 5,8: lo que faltaba no era tamaño.

Corrido **0,35 sobre 5,8 pt** —el ~6% de siempre—. El `:` va igual, que también
es andamio. El lockup del encabezado se corrigió en la misma vuelta: estaba
corrido 0,2 sobre 7 pt, un 3%, y su contorno era tan fino que daba **3,7 : 1**;
quedó en 0,4, y en 0,27 las dos líneas de 4,5 pt, que con 0,4 se llenarían.

> ⚠️ **EL BLANCO ES `#ffffff` PURO, Y AUN ASÍ PUEDE VERSE GRIS.** No es un
> problema de color: medido sobre el PDF, el núcleo del glifo da 255. Es de
> **grosor** — a un cuerpo chico el trazo es tan fino que el ojo lo promedia con
> el verde de atrás, y el remedio intuitivo (subirle el blanco, ponerle borde) no
> toca la causa. La única palanca real es el cuerpo, y por eso este renglón se
> fue agrandando: **4,6 → 5,2 → 6,1**. A 6,1 la superficie blanca del rótulo casi
> se duplicó respecto de 4,6.

> **El límite lo marca «ASOCIACIÓN»**, el rótulo más largo: a 6,1 pt mide 42,8 de
> los 44 de su caja, y su tope es 6,27. Los 3 pt que la caja creció salieron de
> plantar la columna en 58 en vez de 60 — la foto y la tira de la cédula cierran
> en 56,1, así que 58 es lo más a la izquierda posible. **Para pasar de ahí habría
> que sacarle ancho a la tira del valor**, que es lo que no conviene.

El perfilado de cinco copias sigue existiendo —lo usa el lockup del encabezado— y
su regla es genérica: la aplica cualquier bloque con clase `perfil`. (La plantilla
`documentos/partes/texto-perfilado.blade.php` se borró el 08/12/2026; está en el historial de git.)

### El relleno de la tira suma al ancho, y estaba mal declarado

Las seis tiras tienen que ir de 46 a 176 —los 130 pt que quedan de la columna—
pero se les escribían **130 de ancho más 4 de relleno**, así que la caja terminaba
en 180. Con el campo plantado en 60, eso son 240 de una carilla de 243: **la tira
quedaba a 2,4 pt del borde mientras la foto respeta 8,5 del otro lado**, y la
tarjeta salía descentrada.

Se veía poco porque las seis desbordaban lo mismo. Saltó al agrandar los rótulos:
«GESTIÓN» se subía encima de la tira del registro, que terminaba cuatro puntos
más allá de donde la cuenta decía.

| | Declarado | Útil (`ANCHO_VALOR*`) |
| --- | ---: | ---: |
| Tira entera | 126 | 122 |
| Mitad del renglón partido | 42 | 38 |

### El encabezado va en DOS PISOS, no en dos columnas

Arriba el lockup de la Gobernación —escudo, filete y texto, centrados **como
grupo**— y debajo el bloque de la Secretaría a todo el ancho, también centrado.
Es la credencial que se tomó de modelo.

> **El filete va DENTRO del lockup**, entre el escudo y el texto, y es blanco
> porque acompaña al texto. No es el de la versión anterior, que separaba dos
> columnas: ese desapareció al apilar.
>
> Sus 0,7 pt y sus dos calles de 2,8 **forman parte del ancho del grupo que se
> centra**, así que no se lo puede correr solo:
>
> ```
> escudo   77    -> 97,7      (24 pt de alto, 20,7 de ancho)
> filete   100,5 -> 101,2
> texto    104   -> 166
> grupo    89 pt, centrado en 243 -> arranca en 77
> ```

**Y apilados entran más grandes**, que es la ventaja de fondo. Al costado, el
bloque del SEDAG tenía 112 pt de ancho y sus dos líneas largas estaban topadas
—«SECRETARÍA DPTAL. DE DESARROLLO PRODUCTIVO,» ocupaba 102,2 de esos 112, tope
3,83 pt—. A todo el ancho tiene 226, el tope se va a 7,74 y vuelven a entrar de a
**una** línea, sin los cortes forzados que la versión al costado necesitaba.

**Los dos pisos se pintan al revés uno del otro, y eso cierra la regla de toda la
tarjeta.** El lockup va en blanco perfilado directo sobre el verde; el bloque del
SEDAG va en negro dentro de su cuadro claro.

Es la misma regla que ordena el resto de la carilla: **lo que es dato va negro
sobre blanco, lo que es andamio va claro sobre el verde.** Y resuelve el
contraste, que era el problema pendiente: el bloque del SEDAG era lo último que
seguía en `#14350f` sobre un fondo que ya había bajado dos escalones.

El lockup usa el mismo `texto-perfilado` de los rótulos porque el problema es el
mismo —sobre este verde, un texto claro sin borde se desdibuja donde pasa el
sello— y el contorno de 0,2 pt rinde todavía más fino sobre 7 pt que sobre los
4,6 para los que se calibró, que es justo lo que se busca: que se lean blancas.

**Es un cuadro con borde y esquinas redondeadas**, dentro del margen: relleno
`rgba(232, 238, 210, 0.65)`, borde `#3d6b17` de 0,7 pt y radio de 9 sobre una
caja de 22, que lo deja casi como una pastilla — la forma que tiene en la
credencial de referencia.

**El relleno es semitransparente**, así que el sello de agua se ve pasar por
debajo y el cuadro pertenece al fondo en vez de recortarse contra él. En blanco
opaco competía con las tiras de los datos, que sí lo son.

> ⚠️ **ES EL ÚNICO `rgba()` DE LA TARJETA**, y va contra lo que el proyecto tiene
> anotado: «el soporte de rgba en DomPDF depende de la versión». Se comprobó
> midiendo el PDF en vez de suponer — con la **3.1.6** que corre acá el relleno
> sale en `173,194,129`, que es la mezcla real contra el verde; si saliera opaco
> daría `232,238,210`.
>
> Por eso mismo **queda atado a la versión**. En un DomPDF viejo se dibuja opaco
> —no revienta, solo pierde la transparencia— y el reemplazo es un sólido ya
> mezclado, como el que usa el resto del carnet.
>
> El 0,65 tampoco es al gusto: es lo más transparente que aguanta el texto negro
> encima. A 0,55 el engranaje del sello se le mete por detrás a «SEDAG - BENI».

> `border-radius` lo dibuja DomPDF desde la 2.x y el proyecto corre la 3.1.6, así
> que se puede usar. Es de las poquísimas propiedades modernas que entiende:
> sigue sin haber flex, ni grid, ni degradados.
>
> **El borde SUMA a la medida.** El ancho declarado es 224,6 y no 226 porque con
> sus dos líneas de 0,7 da los 226 que van de margen a margen; y el relleno bajó
> a 0,5 por lo mismo, que también suma al alto. A propósito: una franja que cruza entera lee como una **faja**
que separa los dos pisos del encabezado, mientras que la misma franja con
márgenes lee como una caja de dato más — son dos cosas distintas y conviene que
se vean distintas.

**Y su texto va con serifas**, como la credencial de referencia: es lo único de
la carilla que no usa DejaVu Sans. Se eligió DejaVu Serif y no Times porque es la
única serif que DomPDF trae con los acentos completos — con Times, el «Í» de
«SECRETARÍA» depende de la codificación. Ojo: **la serif es un 5% más ancha** que
la sans al mismo cuerpo; a 5,5 pt la línea larga mide 169,5 de los 235 útiles, y
su tope real es 7,63.

> ⚠️ **El relleno de la banda suma al alto del encabezado**, que es la medida más
> ajustada de la tarjeta. Sus 2 pt se compensaron sacándole la separación que
> tenía «SEDAG - BENI» y subiendo el lockup medio punto; sin eso, la banda se
> comía el título.

«GOBERNACIÓN», «BENI» y «SEDAG - BENI» van los tres al mismo cuerpo (7 pt), a
pedido. Las dos líneas de la Secretaría van a 5,5 justamente para que ese tercero
entre a 7 sin empujar el título.

> ⚠️ **EL COSTO ES VERTICAL, y ata todas las coordenadas de la carilla.** Dos
> pisos ocupan lo que antes ocupaba uno al lado del otro, así que el encabezado
> cierra en 52 y no en 31, y empuja todo lo de abajo:
>
> | | de | a |
> | --- | ---: | ---: |
> | lockup | 2 | 28,5 |
> | banda del SEDAG | 29 | 51,7 |
> | título | 53 | 64 |
> | renglones | 66 | 149 (seis, cada 14) |
> | margen | | 4 hasta los 153 de la carilla |
>
> Quedan 4 pt de aire abajo. **Si el encabezado vuelve a cambiar de alto, estas
> cinco medidas se mueven juntas** — no hay lugar para que una crezca sola.

> **Cada renglón del encabezado lleva su alto escrito**, y no se lo deja al
> `line-height`. La caja de línea que DomPDF le da a DejaVu Sans es bastante más
> alta que el cuerpo —del orden de 1,17 em—, así que con `line-height: 1.05` el
> bloque medía más de lo que la cuenta decía y «BENI» terminaba dibujado encima
> de la primera línea del SEDAG. Con el alto escrito, apilar dos bloques vuelve a
> ser sumar.

### El título bajó de 15 pt a 9,5, en dos pasos

En el plástico de papel ocupaba casi un tercio de la tarjeta. Acá los seis
renglones empiezan más arriba, así que a ese cuerpo se comía el aire que separa
el encabezado de los datos.

**Y acá se frena.** La palabra tiene que seguir siendo lo más grande de la
carilla: es lo que hace que la credencial se reconozca de lejos —el inspector la
identifica por su forma antes de leer nada—, y por debajo de este cuerpo deja de
pesar más que el encabezado.

> El corrimiento del contorno (0,45 pt) y el interletrado bajaron en la misma
> proporción que el cuerpo. El contorno es un ~4,5% del cuerpo y **el título
> entero tiene que escalar junto**, o al achicarse se deforma: el mismo borde
> sobre una letra más chica la engorda, que es la trampa que ya había aparecido
> con los rótulos.

### El título dice «CÉDULA DE <ACTIVIDAD>»

Hoy dice «CÉDULA DE PESCADOR» o «CÉDULA DE COMERCIALIZADOR», igual que el
plástico de papel. Sale de `carnets.tipo_actor` (`TipoActor::etiqueta()`). Desde
el 12/10/2026 no hay catálogo de tipos de carnet: el precio es la tarifa de SIREB
definida para la actividad en Aranceles › Carnet › Definir tarifas (13/10/2026).

Decía «CÉDULA» a secas mientras el carnet era UNO para todas las actividades de
una persona. Con un carnet por actividad, el título es lo que se lee de lejos
—antes que cualquier renglón— y puede decirlo.

**El largo está acotado por el enum**, y aun así el título se achica si no entra, igual
que los renglones. A 9,5 pt con 0,8 de interletrado cada carácter ocupa ~6,55 pt
y en los 230 pt útiles entran unos 35:

| Título | Caracteres | Ancho | Resultado |
| --- | --- | --- | --- |
| `CÉDULA DE PESCADOR` | 18 | ~118 pt | entra holgado |
| `CÉDULA DE COMERCIALIZADOR` | 25 | ~164 pt | entra |
| más de 30 | — | — | clase `.titulo.largo`: 7,6 pt |

> **La variante baja las TRES medidas juntas** —cuerpo, interletrado y
> corrimiento del contorno—. Achicar solo la letra dejaría un borde de 0,45 pt
> sobre un cuerpo de 7,6: pasa de ser un 6% a un 9% y engorda la letra hasta
> cerrarle los huecos, que es justo lo que el perfilado viene a evitar.

Lo arma `CarnetImpresionController::titulo()` (`CARACTERES_TITULO`).

### La actividad y el cupo SÍ van; el estado y el vencimiento no

**Lo que se imprime tiene que ser lo que NO cambia** después de que el plástico
sale de la impresora.

Con el modelo anterior —un carnet por persona, con las actividades colgadas— el
plástico no llevaba ni las actividades ni el cupo: una adición posterior dejaba
vieja la lista impresa, y el documento pasaba a decir MENOS de lo que la persona
podía hacer.

Hoy el carnet es de **una** actividad, que no cambia nunca, y su cupo es el de
**una** autorización. Las dos van impresas, y hacen falta: dos carnets de la
misma persona son plásticos con el mismo nombre, la misma foto y el mismo
domicilio, y sin la actividad nada los distingue a simple vista.

Lo que sigue sin imprimirse:

- **El ESTADO.** Un carnet se revoca o queda sin efecto DESPUÉS de impreso y la
  tarjeta no se entera.
- **El vencimiento.** Todos los carnets vencen el 31/12 de su gestión, y si la
  pregunta es si HOY vale, la fecha impresa nunca fue la respuesta: un carnet
  puede estar revocado con su fecha intacta.

El estado, la gestión y la vigencia se consultan escaneando el QR del dorso, o en
la ficha del carnet en el panel.

### Las tiras van blancas y la letra negra fina, como una cédula de identidad

El primer diseño las pintaba de crema (`#f6faee`) con la letra en verde oscuro
negrita. Con el verde del fondo ya bajado al del plástico, el crema se leía como
un papel viejo; y la negrita tenía sentido cuando todo competía sobre un verde
claro, pero sobre blanco puro no hace falta gritar — a 4,6 pt sólo empasta las
letras entre sí.

Queda entonces el reparto que tiene cualquier documento de identidad: **el dato
en negro fino sobre blanco, y el andamio —rótulos y `:`— en blanco perfilado
sobre el verde**. Lo que se lee primero es el dato.

> ✅ **(25/10/2026) Ya no se mide con un promedio**: `anchoEnUnPunto()` usa las
> métricas reales de DomPDF. El 0,62 cortaba nombres en mayúsculas (miden 0,665).
> Lo de abajo queda como historia; `ANCHO_POR_CARACTER` (0,67) es solo respaldo, y
> el nombre en dos líneas va a 5,8 pt para que la segunda entre en los 18 pt de la caja.
> Lo mismo con los datos (asociación, dirección, localidad, provincia): en dos líneas van
> a 4,2 pt, porque con 4,6 el segundo renglón no entraba en sus 13 pt y perdía la parte
> de abajo. La cuenta es siempre **líneas × 1,53 × cuerpo ≤ alto de la caja**.
>
> ⚠️ **`ANCHO_POR_CARACTER` está atado a ese grueso de letra**, y hay que moverlo
> si el grueso cambia. Medido sobre las DejaVu Sans que embebe DomPDF con los
> textos que salen de verdad en un carnet: la **regular** promedia 0,539 em por
> carácter y la **negrita** 0,605. Al pasar la tira a regular, la constante bajó
> de 0,62 a 0,55 — dejada en 0,62 no rompía nada, pero creía que el texto ocupaba
> un 13% más de lo que ocupa y achicaba nombres que entraban enteros.
>
> El margen que queda sobre el promedio (~2%) **es a propósito**: el peor caso
> medido es 0,67 —un texto de puras mayúsculas ocupa bastante más que el
> promedio— y quedarse corto sería peor que pasarse, porque lo que no entra lo
> recorta el `overflow: hidden` de la tira y ahí se pierden apellidos.

### La cédula tiene su propia tira, atada al ancho de la foto

Es un DATO de la persona, no un rótulo, así que va sobre blanco como los demás;
era el único que quedaba suelto sobre el verde.

**El ancho no se eligió: está atado al de la foto.** 43,6 pt de caja más 4 de
relleno son los 47,6 que mide el recuadro de la foto con su borde, así que los
dos cierran contra la misma vertical. Y tiene que estar atado: la columna de
datos arranca en 60 pt, y la caja anterior —80 pt desde el margen— llegaba hasta
88,5. Mientras fue texto suelto sobre verde eso no se notaba, porque la cédula es
corta; **con fondo blanco, la caja se habría metido por debajo del renglón de
PROVINCIA**.

Pasa además por el mismo `texto()` que los renglones: una cédula larga —con
expedición y complemento— se dibuja más chica antes que salir recortada. Un
número de documento al que le falta el final no identifica a nadie.

### Los renglones sin dato no salen en blanco

Salen con su texto atenuado diciendo qué falta: «Sin cargar en la ficha», «Sin
asociación declarada». Una tira vacía en una credencial se lee como un error del
sistema; el molde le dice al operador exactamente dónde ir a completarlo.

### Un valor largo se achica, no se corta

En una pantalla se corta con `truncate`, y está bien: el dato completo está en
la ficha. **En el plástico no.** «María Esperanza del
Carmen Justiniano Vaca Guzmán de Suárez Vilinga» cortado en «María Esperanza del
Carmen» pierde los apellidos, que son justamente lo que identifica a la persona
en un control.

Lo resuelve `CarnetImpresionController::texto()`:

| Intento | Cuerpo | Líneas | Alto de la tira |
| --- | --- | --- | --- |
| 1 | 6 pt | 1 | 9,5 pt |
| 2 | el que haga falta, hasta 4,2 pt | 1 | 9,5 pt |
| 3 | 4,5 pt | 2 | 12,6 pt |

Dos líneas y no tres: el renglón siguiente está plantado 14 pt más abajo.

> **Dos cosas que costaron una vuelta cada una.**
>
> El ancho contra el que se mide es el de la TIRA menos su relleno (126 pt), no
> el de la columna (176 − 41). Calculado sobre la columna, el sistema creía que
> entraban treinta caracteres más de los que entran y los nombres largos salían
> cortados — justo lo que este cálculo viene a evitar.
>
> Y el alto de la tira lo manda el controlador. Con un alto fijo de un renglón,
> el valor que pasaba a dos líneas se dibujaba igual y la segunda quedaba cortada
> por la mitad, que se ve peor que si nunca hubiera entrado.

---

## 5. El QR de verificación del frente y del dorso

**Se sacó a pedido y se volvió a pedir.** Mientras no estuvo, la verificación
pública seguía existiendo —la pantalla, `VerificacionController::datosPublicos()`,
todo— pero **desde el plástico no había forma de llegar a ella**: quien tenía el
carnet en la mano tenía que creerle, que era exactamente el problema de la
credencial de papel.

Desde el 15/12/2026 las dos caras llevan la misma dirección. En el dorso se
imprime también el código del carnet. Por ejemplo, con la liquidación
`7ZQK-P4M2-9AX` de [SIREB](SIREB.md) se graba esta URL en el QR:

```
https://pescador.beni.gob.bo/K7MPXR2TQ9WCNH4D/verificar?code=7ZQKP4M29AX
```

- `QrVerificacion` coloca el trámite de 16 caracteres antes de `/verificar`.
  `code` lleva los 11 caracteres Crockford Base32 de la liquidación. Ambos
  van sin guiones y en mayúsculas. El recibo usa su código y la liquidación de
  `recibible`, el documento pagado.
- `Codificable::codigoDeTermino()` y `formatearCodigo()` leen el trámite del
  camino al pegar la dirección. La [API de BeniDigital](../api/portal.md#get-autorizacionescodigo--el-pescador-que-le-vendió)
  también reconoce la liquidación vigente que envía la versión ya instalada.
- La ruta nueva exige que la liquidación de `code` coincida con la registrada
  al quitar guiones y pasar a mayúsculas. Si falta alguna o difieren, responde
  como si el trámite no existiera. El acta conserva «Liquidación SIREB» con guiones.
- Sin liquidación se genera `/verificar?code=<trámite>`. Esa dirección y
  `/verificar/<trámite>` siguen funcionando en los [PDF guardados](DOCUMENTOS-EMITIDOS.md).
  El [QR de pago](PAGO-QR.md) lo genera SIREB por separado.

**El dominio sale de `APP_URL`**. Los cinco PDF usan `App\Support\QrVerificacion`.

> ⚠️ **`route()` absoluta usa el host de LA PETICIÓN, no `APP_URL`.** Un
> operador que entre al panel por la IP de la red imprimiría carnets con el
> QR apuntando a esa IP, muerto fuera de ella. Por eso el helper arma la
> ruta RELATIVA y le pega `config('app.url')`. Está medido.

> ⚠️ **Lo que diga `APP_URL` queda impreso en el plástico.** Con un valor local
> —`http://127.0.0.1:8000`— el QR no resuelve desde el teléfono de nadie, y eso
> recién se descubre cuando alguien intenta verificar un carnet en la calle.
> Antes de imprimir un lote, `APP_URL` tiene que ser el dominio público real.

**Va el QR Y el código escrito al lado**, no uno de los dos. El QR es lo rápido;
el código es lo que funciona con un plástico rayado, poca luz o un teléfono
viejo. La pantalla de verificación acepta las dos entradas por el mismo motivo.
El código va en **monoespaciada** —lo único del carnet que la usa— porque quien
lo tipea está copiando de un plástico gastado y ahí se confunden el 0 con la O.

> El **número de registro** se sigue imprimiendo en el anverso: corto, dictable
> por teléfono y, sobre todo, inofensivo, porque no abre nada.

---

## 6. El PDF

### No se guarda en disco

Se arma al vuelo. Se deduce entero de la fila del carnet, así que el de mañana
sale idéntico al de hoy; guardarlo sería un archivo más que limpiar —y con el
disco en s3, uno que no se puede borrar—. Por eso `CarnetImpresionController`
**no pasa por `StorageController`**: no escribe nada.

Mismo criterio que el recibo.

### La maqueta

`resources/views/documentos/carnet-pescador.blade.php`.

**CR80: 243 × 153 puntos** (85,6 × 54 mm), apaisado, fijado en
`CarnetImpresionController` y no en la plantilla — es una decisión de impresión.
Es lo que mide una cédula de identidad o una tarjeta de crédito, así que entra en
las impresoras de credenciales y en las fundas que ya se compran.

```
margen               =   8,5
columna izquierda    =    46   ->  cédula y foto
calle                =   5,5
columna de datos     =   176   ->  hasta el margen derecho
rótulos              =    41   ->  los valores arrancan todos parejos
```

> Si se cambia el tamaño en el controlador hay que revisar las coordenadas del
> Blade: están calculadas para estos 243 × 153.

**Todo va en `position: absolute`**, por las dos razones de siempre: es una
tarjeta de medida fija que tiene que salir SIEMPRE igual —el troquel no perdona
medio milímetro— y lo dibuja DomPDF, que no es un navegador.

### El fondo viene horneado en un PNG

`carnet-fondo.png` trae el degradado verde **y** el sello del SEDAG ya atenuado,
en un solo archivo de 674 × 425 px. Son las dos cosas que DomPDF no hace bien:

- no entiende `linear-gradient` — dibujaría un rectángulo de color liso;
- su `opacity` es de lo menos confiable que tiene, y según la versión la ignora:
  el sello saldría a pleno color tapando los datos.

Horneadas en el archivo no pueden fallar. Es la misma decisión que
`recibo-sello.png`, llevada al fondo entero.

#### El verde es el del plástico, y se oscureció contra una foto del carnet real

El primero salió de la muestra en pantalla y quedó **demasiado claro**: al ponerlo
al lado de una cédula plastificada de verdad, la impresa se veía lavada. El verde
se bajó hasta el del plástico.

| | Antes | Ahora |
| --- | --- | --- |
| Arriba | `#a9d152` | `#719327` |
| Medio (55%) | `#8ec63f` | `#5c8b18` |
| Abajo | `#7fbb34` | `#518411` |

> **El PNG no se volvió a generar: se recoloreó.** Reconstruirlo obligaba a
> rehacer la mezcla del sello contra el degradado, y esa mezcla ya estaba bien.
> Se le aplicó un ajuste **en HSV** sobre el archivo entero, en dos pasos
> —`V × 0,82 · S × 1,14`, y después `V × 0,86 · S × 1,06`— que baja el brillo sin mover el tono y deja el sello con el mismo
> contraste relativo contra el fondo. Multiplicar el RGB a secas, que es lo
> primero que uno prueba, apaga el verde hacia el oliva: el plástico es un verde
> **vivo**, no un verde sucio. Para volver a moverlo se aplica el mismo ajuste
> al PNG entero.

> El fondo vive en un solo lugar desde que se retiró la vista previa en React,
> que dibujaba su propio verde con un `linear-gradient`.

### El contorno dorado del título son cinco copias

En el plástico las letras van rojas con un contorno dorado. DomPDF no tiene
`-webkit-text-stroke` ni `text-shadow`, así que el contorno se hace a mano: el
mismo texto se dibuja **cinco veces** —cuatro en dorado, corridas 0,7 pt hacia
cada esquina, y la quinta en rojo encima—.

Parece un truco y lo es, pero es el único que sale igual en todas las versiones
de DomPDF. En un navegador alcanzaría con `text-shadow` en cuatro direcciones.

### El peso

Unos **156 KB por carnet**. El fondo es casi todo: 99 KB del PNG.

### Trampas de DomPDF que ya estaban resueltas en el recibo

| Trampa | Solución |
| --- | --- |
| No entiende flexbox, grid ni variables CSS | `position: absolute` y tablas |
| Una ruta `/image/...` se resuelve con las restricciones de `chroot` y en producción sale un recuadro vacío | Todo embebido en base64 |
| Solo DejaVu Sans trae acentos y «ñ» completos | `font-family: 'DejaVu Sans'` |
| Embebe las fuentes COMPLETAS en cada PDF (~760 KB) | `enable_font_subsetting` |
| `rgba()` depende de la versión | Todo va en sólido, salvo el relleno del cuadro del SEDAG — ahí se midió que la 3.1.6 sí lo respeta |

---

## 6 bis. El dorso — el reglamento del SEDAG

> **Volvió el 22/09/2026, a pedido, calcado del plástico de papel.** La versión
> vieja —titular, vigencia y leyenda legal— no era esta: el dorso real lleva el
> reglamento de pesca y el recuadro de la firma del Gobernador.

Sale como **segunda página del mismo PDF**, no como un archivo aparte: el
plástico se imprime de los dos lados y las dos carillas tienen que salir juntas,
o ventanilla acaba imprimiendo dos veces. `->setPaper()` vale para todo el
documento, así que las dos miden 243 × 153.

Acá es donde el `position: relative` de `.carilla` deja de ser previsión y pasa
a hacer falta: sin él, los `absolute` del dorso se medirían contra la página y
aterrizarían encima del anverso.

### Qué llevaba el diseño anterior (ver §0 y §5 para el actual)

| Bloque | Coordenadas | Notas |
| --- | --- | --- |
| Velo | toda la carilla | `rgba(18,48,14,0.40)` sobre el fondo. Ver «Que el blanco se lea» |
| Lockup | 5,2 → 24,4 | El MISMO del anverso pero **sin el renglón «GOBERNACIÓN»**: en el plástico son tres líneas. Mismas `x` para que los dos lados calcen al trasluz |
| Título, 2 líneas | 25,8 → 46,9 | `DIRECCIÓN DE SERVICIO DEPARTAMENTAL` / `AGROPECUARIO GANADERO SEDAG-BENI`. Serif, blanco perfilado, 8,2 pt |
| Las 7 reglas | 49,7 → 101,9 | Serif, blanco perfilado, 5,55 pt, renglón de 7,5 |
| QR de verificación | 103 → 147 | Blanco, 44 × 44 desde 8,5. La imagen va de 40 pt: ver §5 y §8 |
| Código escrito | 112,5 → 134 | A la derecha del QR, de 56 a 118. Monoespaciada, perfilado |
| Recuadro de firma | 103 → 145 | Blanco, redondeado. Cierra en 234,5 —el mismo margen derecho que los renglones del anverso— |

Los dos bloques de texto arrancan en **8,5**, el margen del anverso. Estaban en
11 sin motivo, y esos 2,5 pt de cada lado son justo lo que le faltaba al cuerpo
para dejar de verse gris.

### Que el blanco se lea

> El dorso es **texto blanco chico sobre verde con un sello de agua debajo**, o
> sea las dos trampas de este módulo a la vez: el trazo fino que el ojo promedia
> con el fondo, y el sello que le cambia el tono al texto según por dónde pasa.
> Se atacó con tres palancas, y **las tres hicieron falta**.

**1. El cuerpo**, que es la única palanca contra un blanco que se lee gris —el
núcleo del glifo ya mide 255, así que subirle el blanco no toca la causa—.
Reglas 5,15 → **5,55**, título 7,6 → **8,2**. El techo lo pone la regla 6, que
son 68 caracteres: medida en el PDF ocupa 224 pt de los 226 útiles, y un cuarto
de punto más se desborda.

**2. El velo**, un verde oscuro semitransparente sobre el fondo, que empareja la
carilla entera y le saca los tramos claros al sello. Va con `rgba` y no con un
PNG nuevo: la 3.1.6 de DomPDF lo respeta —medido— y regenerar el fondo obligaría
a rehacer la mezcla del sello. **El anverso NO lo lleva**: ahí el texto va sobre
tiras blancas y el sello se tiene que ver pasar.

**3. El perfilado**, el mismo de cinco copias del lockup, corrido el ~6% del
cuerpo: 0,33 en las reglas y 0,5 en el título. Es lo que despega la letra del
fondo pase lo que pase debajo. **Medio punto en las reglas NO perfila**: a 5,55
pt engorda la letra hasta cerrarle los huecos y la «o» se llena. Al mover el
cuerpo hay que mover también el corrimiento.

Medido sobre el PDF a 400 dpi:

| | Luminancia | Contra el núcleo |
| --- | --- | --- |
| Núcleo del glifo | 1,000 | — |
| Fondo medio | 0,108 | **6,6 : 1** |
| El tramo más claro del sello | 0,130 | **5,8 : 1** |
| El anillo del contorno | 0,027 | **13,6 : 1** |

El número que manda es el último: el anillo rodea a cada letra **siempre**, así
que el contraste deja de depender de por dónde pase el sello.

Las siete reglas viven en `CarnetImpresionController::REGLAS_REVERSO` y el
título en `TITULO_REVERSO`: son **texto del reglamento**, no un dato que la
unidad edite, mismo criterio que la tabla de tamaños mínimos de
`AutorizacionPescaController`.

### Por qué el recuadro sale vacío arriba

Los primeros 24 pt del recuadro no imprimen nada **a propósito**: son el lugar
donde el Gobernador firma y donde cae el sello redondo, las dos cosas a mano
sobre el plástico ya impreso, igual que en la credencial de papel. Abajo va el
nombre de quien firma, y en la mitad izquierda —no centrado—, porque la derecha
es donde se estampa el sello.

### Quién firma sale de `configuraciones`

`carnet.firmante_nombre` y `carnet.firmante_cargo`, no de una constante: es el
Gobernador y cambia con cada gestión. **No son las claves del recibo** —ahí
firma Recaudaciones—.

El nombre se siembra **vacío** a propósito: estampar el de quien ya no está en
el cargo es peor que no poner ninguno, así que mientras no se cargue, el dorso
sale con el cargo y sin nombre. El cargo sí tiene valor por defecto en el
controlador, para que el dorso salga completo aunque nadie haya corrido el
seeder todavía.

### La trampa que costó dos vueltas

**`line-height` no manda sobre el alto de una línea en DomPDF.** Las dos líneas
del título se declararon a 7,6 pt con `line-height: 1.15` —8,7 pt cada una— y
**medidas en el PDF ocupaban 12,6**, así que el título terminaba justo encima de
la regla 1. El alto va **declarado** con `height`, como ya lo hacían las reglas.
Medir el PDF es lo único que lo delata: en pantalla no se puede.

---

## 7. La foto del titular

> **ARRANCA EN 76 pt, NO EN 66.** Estaba a la misma altura que el renglón
> NOMBRE, y la columna izquierda terminaba 23 pt antes que la derecha —foto y
> cédula cerraban en 122,5 y el último renglón en 145,5—. Bajada 10 pt, las dos
> columnas quedan parejas a la vista. La tira del C.I. la acompaña: 115 → 125.
>
> **EL RECUADRO ES CUADRADO Y TIENE QUE SEGUIRLO SIENDO:** 46 × 46 pt más 0,8 de
> borde por lado. En DomPDF el borde SUMA al ancho declarado —igual que el
> padding— así que ocupa 47,6 × 47,6: sigue cuadrado porque los dos lados crecen
> igual. Tocar uno solo lo deforma.
>
> Y OJO: el ancho está atado a dos cosas más. La tira de la cédula mide 43,6
> —los 47,6 del recuadro menos su relleno— y la columna de datos arranca en 60.
> Cambiar el ancho de la foto obliga a mover las dos.

**Es un cuadrado de 46 × 46 pt (16 mm)**, un retrato tipo carnet como el de la
credencial de papel.

### Se recorta, no se aplasta

**DomPDF no tiene `object-fit`.** Poniéndole `width` y `height` a la imagen, un
retrato vertical metido en el cuadrado sale APLASTADO: la cara más ancha de lo
que es. En un documento de identidad eso es justamente lo que no puede pasar,
porque la foto es lo que se compara contra la persona.

Así que `CarnetImpresionController::fotoEmbebida()` hace a mano lo que haría
`object-fit: cover`: la imagen se dibuja a su proporción REAL, desbordando el
recuadro por el lado que sobra, corrida con un margen negativo; el
`overflow: hidden` del recuadro recorta lo que asoma.

> **En un retrato el corte va a un TERCIO, no a la mitad.** La cara está en el
> tercio superior de la foto: partiendo al medio se come la frente y sobra torso.

### Se reduce antes de embeberla

A **300 px de lado**. La foto se guarda tal como la subió ventanilla, que es lo
que salió de un teléfono; embebida entera hacía un carnet de **442 KB** para
dibujar un cuadradito de 16 mm, y la unidad imprime decenas por día.

### De dónde se leen los bytes

Va por `Archivos::contenido()` y no por su URL: el servidor tendría que salir a
buscarse a sí mismo por HTTP para dibujarla —con su timeout y su proxy— y eso
falla en cualquier despliegue donde el bucket no sea público.

El tipo de imagen sale de los **bytes** y no de la extensión del nombre: el
archivo se guardó con un nombre al azar (ver `StorageController`) y la extensión
que mandó el navegador no es prueba de nada.

**Sin foto el carnet sale igual, con el recuadro vacío.** Es lo mismo que hacía
la unidad con la cédula de papel cuando la persona traía la foto después,  y la
ficha lo avisa antes de imprimir. Un error 500 acá dejaría a ventanilla sin poder imprimir nada.

La foto **no se carga en el formulario del carnet**: es un dato del padrón, se
carga en la ficha del beneficiario.

---

## 8. `App\Support\CodigoQr` — el que dibuja el QR

Estuvo escrita y sin llamar desde que el QR se sacó hasta que volvió, el
22/09/2026. Lo que resuelve:

**`simplesoftwareio/simple-qrcode` no servía en este servidor** —se desinstaló el
03/10/2026 y hoy se requiere `bacon/bacon-qr-code` directo—. Su salida PNG
necesita la extensión `imagick`, que no está instalada (`php -m` lista `gd`), y
revienta con «Extension 'Imagick' is required». La otra salida que ofrece es
SVG, y DomPDF trae `php-svg-lib` para dibujarlo — pero un QR es justamente el
elemento donde no conviene depender de un renderizador aproximado: si los módulos
salen medio punto corridos la cámara deja de leerlo, y eso no se descubre hasta
que alguien intenta verificar un carnet en la calle.

`CodigoQr` usa **BaconQrCode** directamente —la librería que ese paquete trae
adentro— para obtener la matriz, y la pinta con `gd` cuadrito por cuadrito: cada
módulo mide un número entero de píxeles, así que no hay interpolación posible.
Corrección de errores en nivel **Q** (25%), 8 px por módulo y 4 módulos de zona
tranquila.

> Se verificó módulo por módulo contra la matriz de la librería: 0 desajustes y
> la zona tranquila limpia.

### Cuánto mide y cómo se comprobó (15/12/2026)

Con `https://pescador.beni.gob.bo` y 11 caracteres de liquidación, la matriz
pasa de 37 a 41 módulos por lado. Con los márgenes son 49. Para conservar
el tamaño de cada módulo se amplió el QR alrededor del 11%.

| Papel | Lado anterior → actual (pt) | Caja medida en el PDF (x, y en pt) |
| --- | --- | --- |
| Carnet, frente | 36 → 40 | 40–80, 111–151. Quedan 0,8 pt hasta el C.I. y 2 hasta el borde inferior |
| Carnet, dorso | 37 → 41 | 13–54, 104–145. Quedan 2 pt hasta el texto y 2 arriba y abajo en la tarjeta blanca |
| Autorización | 62 → 69 | 487,5–556,5, 640–709 |
| Faena | 62 → 69 | 478,4–547,4, 503,66–572,66 |
| Guía | 66 → 73 | 501,5–574,5, 598,84–671,84 |
| Recibo | 60 → 67 | 505,5–572,5, 16,5–83,5 |

PyMuPDF (`get_image_info()` y `get_text('blocks')`) confirmó que las cajas
entran sin pisar texto. Con el orden definitivo se rasterizaron a 300 dpi el
frente y el dorso del carnet de pescador y la autorización, con y sin liquidación.
ZXing leyó las seis direcciones exactas. También las leyó al reducir cada recorte
al 75 % y, por separado, al aplicarle un desenfoque gaussiano de 1 px.

> ⚠️ **NO se comprueba sacando la imagen del PDF con el xref.** Extraída así
> —`fitz.Pixmap(doc, xref)`— vuelve reescalada y suavizada, y **no decodifica
> aunque el documento esté perfecto**. Costó un diagnóstico equivocado. Se
> rasteriza la PÁGINA y se lee el recorte.

---

## 9. En la pantalla

El botón **«Imprimir carnet»** está en la ficha del carnet
(`pages/panel/carnets/ver.tsx`). Lo gobiernan el permiso `carnets.imprimir`
(`usePermisos()`) y la prop `puede_imprimirse`, **que calcula el servidor**. Es un
`<a target="_blank">` al PDF: una navegación de Inertia no sabe qué hacer con un
archivo.

> **No hay un botón que llame a `print()`.** Con un PDF el visor del navegador lo
> ignora o lo bloquea según la versión. Se imprime desde la barra del visor, en
> la pestaña que se abrió. Y un «generando…» no puede depender de `iframe.onLoad`:
> con un PDF ese evento no llega nunca en algunos navegadores.

---

## 10. Archivos del módulo

| Archivo | Qué es |
| --- | --- |
| `app/Http/Controllers/Panel/CarnetImpresionController.php` | Arma el PDF y resuelve los renglones: `texto()` achica lo que no entra; `documento()` lo reusa el portal con la marca «NO VÁLIDO» |
| `resources/views/documentos/carnet-pescador.blade.php` | La maqueta impresa, anverso y dorso |
| `resources/views/documentos/partes/qr-verificacion.blade.php` | El QR y el código escrito |
| `app/Support/CodigoQr.php`, `app/Support/QrVerificacion.php` | El QR de ambas caras: BaconQrCode + `gd` (ver §8), con la URL relativa + `APP_URL` |
| `public/image/carnet-escudo-solo.png`, `carnet-beni.png`, `carnet-beni-blanco.png` | Escudo y logo «BENI» (verde para el frente, blanco para el dorso). `carnet-fondo.png` y `carnet-escudo.png` se borraron el 23/10/2026 |
| `app/Support/TextoVertical.php` | «GOBERNACIÓN» girado de la banda (`negrita: true`) |
| `app/Models/Carnet.php` | `puedeImprimirse()`, `registro_legible`, `cupoImpreso()` |

---

## 11. Lo que quedó afuera

- **Impresión por lotes.** Sacar de una todos los carnets aprobados y sin
  imprimir de una gestión. `PENDIENTES.md` ya pedía el padrón para eso.
- **Marcar impreso.** Se retiró con el modelo viejo: imprimir no escribe nada (§3).
- **Una silueta en el recuadro de la foto vacío.** En pantalla explica que falta cargarla; impresa en un plástico que se
  entrega, sería un dibujo raro en el lugar de la cara.
