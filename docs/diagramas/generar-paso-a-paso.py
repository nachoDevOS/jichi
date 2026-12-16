"""Genera docs/diagramas/paso-a-paso-{pescador,comercializador}.html: diagramas de flujo formales, por fases.

Uso: python docs/diagramas/generar-paso-a-paso.py .   (el punto es la raíz del repo)
Para cambiar un paso se edita la fase correspondiente (abajo) y se vuelve a generar.
"""
import html
import sys

RAIZ = sys.argv[1]
BASE = open(f'{RAIZ}/docs/diagramas/flujo-pescador.html', encoding='utf-8').read()
# Reusa los tokens de color del diagrama técnico (claro y oscuro).
TOKENS = BASE[BASE.index('<link'):BASE.index('* { box-sizing')]

ESTILO = """
:root { --rec: #6b4fa0; --rec-soft: #efe9f8; --sis: #5a6679; --sis-soft: #eef1f5; }
@media (prefers-color-scheme: dark) { :root:not([data-theme="light"]) { --rec: #b49ae0; --rec-soft: #251d33; --sis: #9aa4b3; --sis-soft: #1f2630; } }
:root[data-theme="dark"] { --rec: #b49ae0; --rec-soft: #251d33; --sis: #9aa4b3; --sis-soft: #1f2630; }
* { box-sizing: border-box; }
body { background: var(--bg); color: var(--ink); font-family: 'Instrument Sans', ui-sans-serif, system-ui, sans-serif;
       font-size: 15px; line-height: 1.55; margin: 0; padding: 0 16px 64px; }
.hoja { max-width: 980px; margin-inline: auto; display: grid; gap: 40px; }
.hoja > * { min-width: 0; }
h1, h2, h3 { margin: 0; line-height: 1.2; text-wrap: balance; }
p { margin: 0; max-width: 72ch; }
code { font-family: 'IBM Plex Mono', ui-monospace, monospace; font-size: 0.86em; }
.portada { background: var(--navy); color: var(--on-navy); padding: 28px 28px 24px; border-radius: 0 0 14px 14px; display: grid; gap: 10px; }
.portada .inst { font-size: 0.75rem; font-weight: 600; letter-spacing: 0.12em; text-transform: uppercase; opacity: 0.85; }
.portada h1 { font-size: 2rem; font-weight: 700; }
.portada p { opacity: 0.9; }
.ficha { display: flex; flex-wrap: wrap; gap: 6px 28px; font-size: 0.82rem; border-top: 1px solid color-mix(in srgb, var(--on-navy) 25%, transparent); padding-top: 12px; margin-top: 4px; }
.ficha b { font-weight: 600; opacity: 0.75; margin-right: 6px; }
.titulo { display: grid; gap: 4px; border-left: 4px solid var(--navy); padding-left: 14px; }
.titulo .ojo { font-size: 0.72rem; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: var(--muted); }
.titulo h2 { font-size: 1.35rem; font-weight: 650; }
.titulo p { color: var(--muted); font-size: 0.92rem; }
section { display: grid; gap: 16px; }
figure { margin: 0; background: var(--surface); border: 1px solid var(--line); border-radius: 10px; overflow: hidden; }
.lienzo { overflow-x: auto; padding: 20px 16px; }
.lienzo svg { display: block; width: 100%; height: auto; min-width: 760px; max-width: 900px; margin-inline: auto; }
figcaption { border-top: 1px solid var(--line); padding: 12px 16px; font-size: 0.86rem; color: var(--muted); }
dl.glosario { display: grid; gap: 10px; margin: 0; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); }
dl.glosario div { background: var(--surface); border: 1px solid var(--line); border-radius: 10px; padding: 12px 14px; }
dl.glosario dt { font-weight: 650; }
dl.glosario dd { margin: 2px 0 0; color: var(--muted); font-size: 0.9rem; }
footer { color: var(--muted); font-size: 0.82rem; border-top: 1px solid var(--line); padding-top: 14px; }

/* SVG */
.caja { fill: var(--surface); stroke: var(--line); stroke-width: 1.2; }
.c-bien { fill: var(--ok-soft); stroke: var(--ok); stroke-width: 1.6; }
.c-mal { fill: var(--bad-soft); stroke: var(--bad); stroke-width: 1.4; }
.term { fill: url(#grad-term); stroke: var(--navy); }
.g1 { stop-color: color-mix(in srgb, var(--navy) 78%, white); } .g2 { stop-color: var(--navy); }
.b1 { stop-color: #fff; stop-opacity: 0.55; } .b2 { stop-color: #fff; stop-opacity: 0; }
.sombra { flood-color: #0f1f36; flood-opacity: 0.16; }
@media (prefers-color-scheme: dark) { :root:not([data-theme="light"]) .sombra { flood-color: #000; flood-opacity: 0.55; } }
:root[data-theme="dark"] .sombra { flood-color: #000; flood-opacity: 0.55; }
@media (prefers-color-scheme: dark) { :root:not([data-theme="light"]) .b1 { stop-opacity: 0.06; } }
:root[data-theme="dark"] .b1 { stop-opacity: 0.06; }
.caja, .c-bien, .c-mal, .term, .con, .num, polygon { filter: url(#relieve); }
.brillo { fill: url(#brillo); pointer-events: none; }
.con { fill: var(--surface); stroke: var(--navy); stroke-width: 2; }
.con-t { fill: var(--navy); font-size: 15px; font-weight: 700; font-family: 'Instrument Sans', system-ui, sans-serif; }
.r-persona { fill: var(--gold-soft); stroke: var(--gold); stroke-width: 1.4; }
.r-ventanilla { fill: var(--navy-soft); stroke: var(--navy); stroke-width: 1.4; }
.r-sistema { fill: var(--sis-soft); stroke: var(--sis); stroke-width: 1.4; }
.r-recaudaciones { fill: var(--rec-soft); stroke: var(--rec); stroke-width: 1.4; }
.b-persona { fill: var(--gold); } .b-ventanilla { fill: var(--navy); } .b-sistema { fill: var(--sis); } .b-recaudaciones { fill: var(--rec); }
.g-persona { fill: var(--gold-ink); } .g-ventanilla { fill: var(--navy); } .g-sistema { fill: var(--sis); } .g-recaudaciones { fill: var(--rec); }
.tag { font-size: 9.5px; font-weight: 700; letter-spacing: 0.09em; font-family: 'Instrument Sans', system-ui, sans-serif; }
.tt { fill: var(--ink); font-size: 13.5px; font-weight: 650; font-family: 'Instrument Sans', system-ui, sans-serif; }
.tx { fill: var(--ink); font-size: 12.5px; font-family: 'Instrument Sans', system-ui, sans-serif; }
.tt-on { fill: var(--on-navy); font-size: 13.5px; font-weight: 650; font-family: 'Instrument Sans', system-ui, sans-serif; }
.tx-on { fill: var(--on-navy); font-size: 12.5px; font-family: 'Instrument Sans', system-ui, sans-serif; opacity: 0.9; }
.num { fill: var(--ink); }
.num-t { fill: var(--surface); font-size: 10.5px; font-weight: 700; font-family: 'Instrument Sans', system-ui, sans-serif; }
.e { stroke: var(--edge); stroke-width: 1.4; fill: none; }
.ah { fill: var(--edge); }
.lab { fill: var(--edge); font-size: 11.5px; font-weight: 700; font-family: 'Instrument Sans', system-ui, sans-serif; }
.lab-si { fill: var(--ok); } .lab-no { fill: var(--bad); }

@media print {
    body { background: #fff; padding: 0; }
    .fase { break-before: page; }
    figure { break-inside: avoid; }
    .lienzo { overflow: visible; }
}
"""

ACTORES = {
    'persona': None,  # lo pone cada diagrama: PESCADOR o COMERCIALIZADOR
    'ventanilla': 'VENTANILLA SEDAG',
    'sistema': 'SISTEMA',
    'recaudaciones': 'RECAUDACIONES (SIREB)',
}

COL = {'l': 170, 'c': 450, 'r': 778}   # centros de columna
AW, DW = 272, 304                     # ancho de acción y de pregunta
CARRIL = 932                          # por donde suben las flechas que vuelven
GAP = 46


class Lienzo:
    def __init__(self, persona, numero):
        self.persona, self.numero = persona, numero
        self.y, self.n, self.flechas = 16, {}, []

    def etiqueta(self, actor):
        return self.persona if actor == 'persona' else ACTORES[actor]

    def fila(self, *nodos):
        for nd in nodos:
            nd['h'] = self.alto(nd)
        alto_fila = max(nd['h'] for nd in nodos)
        for nd in nodos:
            nd['cx'] = COL[nd.get('col', 'c')]
            nd['top'] = self.y + (alto_fila - nd['h']) / 2
            nd['mid'] = nd['top'] + nd['h'] / 2
            nd['w'] = {'pregunta': DW, 'conector': 36}.get(nd['tipo'], AW)
            if nd['tipo'] in ('accion', 'pregunta', 'bien', 'mal'):
                self.numero += 1
                nd['num'] = self.numero
            self.n[nd['id']] = nd
        self.y += alto_fila + GAP

    @staticmethod
    def alto(nd):
        lineas = len(nd['texto'])
        if nd['tipo'] == 'conector':
            return 36
        if nd['tipo'] in ('inicio', 'fin'):
            return 22 + 18 * lineas
        if nd['tipo'] == 'pregunta':
            return max(112, 70 + 19 * lineas)
        return 34 + 17.5 * lineas

    def une(self, a, b, rotulo=None, desde='abajo', tono=None):
        self.flechas.append((a, b, rotulo, desde, tono))

    # --- dibujo ---
    def salida(self, nd, desde):
        if desde == 'abajo':
            return nd['cx'], nd['top'] + nd['h']
        dx = nd['w'] / 2
        return (nd['cx'] + dx if desde == 'der' else nd['cx'] - dx), nd['mid']

    def flecha(self, a, b, rotulo, desde, tono):
        A, B = self.n[a], self.n[b]
        sx, sy = self.salida(A, desde)
        if desde == 'vuelve':
            sx, sy = A['cx'] + A['w'] / 2, A['mid']
            d = f'M{sx} {sy:.1f} H{CARRIL} V{B["top"] - 14:.1f} H{B["cx"]} V{B["top"] - 2:.1f}'
        elif abs(B['mid'] - A['mid']) < 1:                      # misma fila: horizontal
            ex = B['cx'] - B['w'] / 2 if B['cx'] > A['cx'] else B['cx'] + B['w'] / 2
            d = f'M{sx} {sy:.1f} H{ex + (-2 if B["cx"] > A["cx"] else 2)}'
        elif desde in ('der', 'izq'):                           # sale de costado y baja
            d = f'M{sx} {sy:.1f} H{B["cx"]} V{B["top"] - 2:.1f}'
        elif abs(sx - B['cx']) < 1:                             # misma columna
            d = f'M{sx} {sy:.1f} V{B["top"] - 2:.1f}'
        else:                                                   # baja, dobla y entra por arriba
            d = f'M{sx} {sy:.1f} V{B["top"] - 18:.1f} H{B["cx"]} V{B["top"] - 2:.1f}'
        out = [f'<path class="e" d="{d}" marker-end="url(#fl)"/>']
        if rotulo:
            clase = 'lab' + (' lab-si' if tono == 'si' else ' lab-no' if tono == 'no' else '')
            if desde == 'abajo':
                out.append(f'<text class="{clase}" x="{sx + 8}" y="{sy + 16:.1f}">{html.escape(rotulo)}</text>')
            else:
                x = sx + 10 if desde == 'der' else sx - 10
                anc = 'start' if desde == 'der' else 'end'
                out.append(f'<text class="{clase}" x="{x}" y="{sy - 7:.1f}" text-anchor="{anc}">{html.escape(rotulo)}</text>')
        return out

    def nodo(self, nd):
        cx, top, h, w, mid = nd['cx'], nd['top'], nd['h'], nd['w'], nd['mid']
        left = cx - w / 2
        t, out = nd['tipo'], []
        actor = nd.get('actor', 'sistema')
        if t == 'conector':
            out.append(f'<circle class="con" cx="{cx}" cy="{mid:.1f}" r="18"/>')
            out.append(f'<text class="con-t" x="{cx}" y="{mid + 5.5:.1f}" text-anchor="middle">{nd["texto"][0]}</text>')
            return out
        if t in ('inicio', 'fin'):
            out.append(f'<rect class="term" x="{left}" y="{top:.1f}" width="{w}" height="{h:.1f}" rx="{h / 2:.1f}"/>')
            y0 = mid - (len(nd['texto']) - 1) * 9 + 5
            for i, linea in enumerate(nd['texto']):
                out.append(f'<text class="{"tt-on" if i == 0 else "tx-on"}" x="{cx}" y="{y0 + i * 18:.1f}" text-anchor="middle">{html.escape(linea)}</text>')
            return out
        if t == 'pregunta':
            out.append(f'<polygon class="r-{actor}" points="{cx},{top:.1f} {cx + w / 2},{mid:.1f} {cx},{top + h:.1f} {cx - w / 2},{mid:.1f}"/>')
            bloque = 13 + 17 * len(nd['texto'])
            y = mid - bloque / 2 + 8
            out.append(f'<text class="tag g-{actor}" x="{cx}" y="{y:.1f}" text-anchor="middle">{self.etiqueta(actor)}</text>')
            for i, linea in enumerate(nd['texto']):
                out.append(f'<text class="tt" x="{cx}" y="{y + 18 + i * 17:.1f}" text-anchor="middle">{html.escape(linea)}</text>')
            nx, ny = cx - w / 2 + 44, top + 16
        else:
            clase = {'bien': 'c-bien', 'mal': 'c-mal'}.get(t, 'caja')
            out.append(f'<rect class="{clase}" x="{left}" y="{top:.1f}" width="{w}" height="{h:.1f}" rx="4"/>')
            out.append(f'<rect class="brillo" x="{left + 1}" y="{top + 1:.1f}" width="{w - 2}" height="{h / 2:.1f}" rx="3"/>')
            if t == 'accion':
                out.append(f'<rect class="b-{actor}" x="{left + 1}" y="{top + 1:.1f}" width="5" height="{h - 2:.1f}"/>')
            tag = {'bien': 'RESULTADO', 'mal': 'EL SISTEMA NO DEJA SEGUIR'}.get(t, self.etiqueta(actor))
            gclase = {'bien': 'lab-si', 'mal': 'lab-no'}.get(t, f'g-{actor}')
            out.append(f'<text class="tag {gclase}" x="{left + 18}" y="{top + 18:.1f}">{tag}</text>')
            for i, linea in enumerate(nd['texto']):
                out.append(f'<text class="{"tt" if i == 0 else "tx"}" x="{left + 18}" y="{top + 37 + i * 17.5:.1f}">{html.escape(linea)}</text>')
            nx, ny = left, top
        out.append(f'<circle class="num" cx="{nx}" cy="{ny:.1f}" r="11"/>')
        out.append(f'<text class="num-t" x="{nx}" y="{ny + 3.8:.1f}" text-anchor="middle">{nd["num"]}</text>')
        return out

    def svg(self, descripcion):
        alto = self.y - GAP + 16
        s = [f'<svg viewBox="0 0 950 {alto:.0f}" role="img" aria-label="{html.escape(descripcion)}">',
             '<defs><marker id="fl" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse"><path class="ah" d="M0 0 L10 5 L0 10 z"/></marker>'
             # Relieve: sombra suave bajo cada forma y degradado en inicio y fin.
             '<filter id="relieve" x="-10%" y="-15%" width="120%" height="140%"><feDropShadow dx="0" dy="3" stdDeviation="3.5" class="sombra"/></filter>'
             '<linearGradient id="grad-term" x1="0" y1="0" x2="0" y2="1"><stop offset="0" class="g1"/><stop offset="1" class="g2"/></linearGradient>'
             '<linearGradient id="brillo" x1="0" y1="0" x2="0" y2="1"><stop offset="0" class="b1"/><stop offset="1" class="b2"/></linearGradient></defs>']
        for f in self.flechas:
            s += self.flecha(*f)
        for nd in self.n.values():
            s += self.nodo(nd)
        s.append('</svg>')
        return '\n'.join(s)


def N(id, tipo, texto, actor='sistema', col='c'):
    return {'id': id, 'tipo': tipo, 'texto': texto, 'actor': actor, 'col': col}


def pago(L, previo, p, pendiente, siguiente_id):
    """El pago, con sus dos caminos: QR (izquierda) y depósito con boleta (derecha)."""
    L.fila(N(p + 'como', 'pregunta', ['¿Cómo paga?'], 'persona'))
    L.une(previo, p + 'como')
    L.fila(N(p + 'qr', 'accion', ['Paga con QR', 'desde la app de su banco'], 'persona', 'l'),
           N(p + 'dep', 'accion', ['Deposita en el banco', 'con el código de pago'], 'persona', 'r'))
    L.une(p + 'como', p + 'qr', 'QR', 'izq')
    L.une(p + 'como', p + 'dep', 'Depósito', 'der')
    L.fila(N(p + 'carga', 'accion', ['Carga la boleta en el sistema', 'banco, N° de transacción,', 'fecha y foto de la boleta'], 'ventanilla', 'r'))
    L.une(p + 'dep', p + 'carga')
    L.fila(N(p + 'rev', 'accion', ['Revisa y valida la boleta', 'contra el banco'], 'recaudaciones', 'r'))
    L.une(p + 'carga', p + 'rev')
    L.fila(N(p + 'conf', 'pregunta', ['¿Pago', 'confirmado?'], 'recaudaciones'),
           N(p + 'pend', 'accion', pendiente, 'sistema', 'r'))
    L.une(p + 'qr', p + 'conf')
    L.une(p + 'rev', p + 'conf')
    L.une(p + 'conf', p + 'pend', 'No', 'der', 'no')
    L.une(p + 'pend', p + 'como', desde='vuelve')
    L.une(p + 'conf', siguiente_id, 'Sí', tono='si')


PENDIENTE = ['Queda PENDIENTE', 'Si pasan 5 días sin pagar,', 'se genera un nuevo código']


def registro(L, persona_txt):
    L.fila(N('ini', 'inicio', [f'Inicio', f'El {persona_txt} llega a ventanilla']))
    L.fila(N('reg', 'pregunta', ['¿Ya está registrado', 'en el sistema?'], 'ventanilla'),
           N('datos', 'accion', ['Registra sus datos', 'C.I., nombres, domicilio', 'y teléfono'], 'ventanilla', 'r'))
    L.une('ini', 'reg')
    L.une('reg', 'datos', 'No', 'der', 'no')


def fases_pescador():
    fases, numero = [], 0

    L = Lienzo('PESCADOR', numero)
    registro(L, 'pescador')
    L.fila(N('aut', 'accion', ['Registra la Autorización de Pesca', 'kilos del año según la escala', 'y tipo de embarcación'], 'ventanilla'))
    L.une('reg', 'aut', 'Sí', tono='si')
    L.une('datos', 'aut')
    L.fila(N('dos', 'pregunta', ['¿Ya tiene otra', 'en trámite o vigente?'], 'sistema'),
           N('dos-no', 'mal', ['No se registra otra', 'Solo puede tener una a la vez'], 'sistema', 'r'))
    L.une('aut', 'dos')
    L.une('dos', 'dos-no', 'Sí', 'der', 'no')
    L.fila(N('cob', 'accion', ['Genera el cobro', 'y entrega el código de pago'], 'sistema'))
    L.une('dos', 'cob', 'No', tono='si')
    pago(L, 'cob', 'a-', PENDIENTE, 'ok')
    L.fila(N('ok', 'bien', ['Autorización APROBADA', 'Se imprime junto con su recibo']))
    L.fila(N('A', 'conector', ['A']))
    L.une('ok', 'A')
    fases.append(('Fase 1', 'Registro y Autorización de Pesca', 'El pescador queda registrado y obtiene su autorización del año, que fija cuántos kilos puede vender.', L.svg('Fase 1 del pescador: registro y autorización de pesca, con pago por QR o por depósito.')))

    L = Lienzo('PESCADOR', L.numero)
    L.fila(N('A', 'conector', ['A']))
    L.fila(N('car', 'accion', ['Registra el Carnet de pescador', 'con la asociación que lo avala', 'y su fotografía'], 'ventanilla'))
    L.une('A', 'car')
    L.fila(N('dos', 'pregunta', ['¿Ya tiene un carnet', 'de pescador vigente?'], 'sistema'),
           N('dos-no', 'mal', ['No se registra otro', 'Ya tiene uno que vale'], 'sistema', 'r'))
    L.une('car', 'dos')
    L.une('dos', 'dos-no', 'Sí', 'der', 'no')
    L.fila(N('cob', 'accion', ['Genera el cobro', 'y entrega el código de pago'], 'sistema'))
    L.une('dos', 'cob', 'No', tono='si')
    pago(L, 'cob', 'c-', PENDIENTE, 'ok')
    L.fila(N('ok', 'bien', ['Carnet APROBADO', 'Se imprime: credencial del año']))
    L.fila(N('B', 'conector', ['B']))
    L.une('ok', 'B')
    fases.append(('Fase 2', 'Carnet de pescador', 'Solo se registra cuando la autorización ya está aprobada. Es su credencial del año.', L.svg('Fase 2 del pescador: carnet, con pago por QR o por depósito.')))

    L = Lienzo('PESCADOR', L.numero)
    L.fila(N('B', 'conector', ['B']))
    L.fila(N('pide', 'accion', ['Pide un Permiso de faena', 'antes de cada salida: en ventanilla,', 'por internet o en la app'], 'persona'))
    L.une('B', 'pide')
    L.fila(N('otro', 'pregunta', ['Por internet: ¿tiene', 'otro sin pagar', 'o vigente?'], 'sistema'),
           N('otro-no', 'mal', ['No puede pedir otro', 'Primero paga el anterior', 'o espera a que venza'], 'sistema', 'r'))
    L.une('pide', 'otro')
    L.une('otro', 'otro-no', 'Sí', 'der', 'no')
    L.fila(N('cob', 'accion', ['Genera el cobro', 'y entrega el código de pago'], 'sistema'))
    L.une('otro', 'cob', 'No', tono='si')
    pago(L, 'cob', 'f-', PENDIENTE, 'ok')
    L.fila(N('ok', 'bien', ['Permiso APROBADO: vale 30 días', 'Sale a pescar con el permiso impreso']))
    L.fila(N('vende', 'accion', ['Vende su pescado', 'La guía del comercializador que le', 'compra descuenta esos kilos'], 'persona'))
    L.une('ok', 'vende')
    L.fila(N('fin', 'fin', ['Fin', 'Para otra salida, un nuevo permiso']))
    L.une('vende', 'fin')
    fases.append(('Fase 3', 'Permiso de faena (cada salida a pescar)', 'Un permiso por salida. No descuenta kilos: los descuenta la guía del comercializador que le compra.', L.svg('Fase 3 del pescador: permiso de faena, con pago por QR o por depósito, y venta del pescado.')))
    return fases


def fases_comercializador():
    fases = []
    L = Lienzo('COMERCIALIZADOR', 0)
    registro(L, 'comercializador')
    L.fila(N('car', 'accion', ['Registra el Carnet de comercializador', 'con la asociación que lo avala', 'y su fotografía'], 'ventanilla'))
    L.une('reg', 'car', 'Sí', tono='si')
    L.une('datos', 'car')
    L.fila(N('dos', 'pregunta', ['¿Ya tiene un carnet', 'de comercializador', 'vigente?'], 'sistema'),
           N('dos-no', 'mal', ['No se registra otro', 'Ya tiene uno que vale'], 'sistema', 'r'))
    L.une('car', 'dos')
    L.une('dos', 'dos-no', 'Sí', 'der', 'no')
    L.fila(N('cob', 'accion', ['Genera el cobro', 'y entrega el código de pago'], 'sistema'))
    L.une('dos', 'cob', 'No', tono='si')
    pago(L, 'cob', 'c-', PENDIENTE, 'ok')
    L.fila(N('ok', 'bien', ['Carnet APROBADO', 'Se imprime: credencial del año']))
    L.fila(N('A', 'conector', ['A']))
    L.une('ok', 'A')
    fases.append(('Fase 1', 'Registro y Carnet de comercializador', 'El comercializador no necesita autorización de pesca: le alcanza su carnet del año.', L.svg('Fase 1 del comercializador: registro y carnet, con pago por QR o por depósito.')))

    L = Lienzo('COMERCIALIZADOR', L.numero)
    L.fila(N('A', 'conector', ['A']))
    L.fila(N('pide', 'accion', ['Compra pescado y pide la Guía', 'en ventanilla, por internet o en la app:', 'pescador, productos, kilos, ruta, vehículo'], 'persona'))
    L.une('A', 'pide')
    L.fila(N('aut', 'pregunta', ['¿El pescador tiene', 'su autorización', 'aprobada y vigente?'], 'sistema'),
           N('aut-no', 'mal', ['No se puede hacer la guía', 'El pescador no está', 'habilitado para vender'], 'sistema', 'r'))
    L.une('pide', 'aut')
    L.une('aut', 'aut-no', 'No', 'der', 'no')
    L.fila(N('fae', 'pregunta', ['¿El pescador pagó', 'al menos un permiso', 'de faena?'], 'sistema'),
           N('fae-no', 'mal', ['No se puede hacer la guía', 'El pescador nunca pagó', 'un permiso de faena'], 'sistema', 'r'))
    L.une('aut', 'fae', 'Sí', tono='si')
    L.une('fae', 'fae-no', 'No', 'der', 'no')
    L.fila(N('kg', 'pregunta', ['¿Le alcanzan', 'los kilos al pescador?'], 'sistema'),
           N('kg-no', 'mal', ['No se puede hacer la guía', 'Se informa cuántos kilos', 'le quedan al pescador'], 'sistema', 'r'))
    L.une('fae', 'kg', 'Sí', tono='si')
    L.une('kg', 'kg-no', 'No', 'der', 'no')
    L.fila(N('cob', 'accion', ['Registra la guía y descuenta los kilos', 'Genera el cobro: kilos × precio', 'de cada producto'], 'sistema'))
    L.une('kg', 'cob', 'Sí', tono='si')
    pago(L, 'cob', 'g-', ['Queda PENDIENTE', 'Si no se paga, ventanilla la', 'elimina y los kilos vuelven', 'al pescador'], 'ok')
    L.fila(N('ok', 'bien', ['Guía APROBADA: vale 5 días', 'Viaja con la guía impresa']))
    L.fila(N('ctl', 'accion', ['En el control escanean el QR', 'y el sistema muestra si la guía', 'vale hoy'], 'sistema'))
    L.une('ok', 'ctl')
    L.fila(N('fin', 'fin', ['Fin del traslado', 'Para otro traslado, una nueva guía']))
    L.une('ctl', 'fin')
    fases.append(('Fase 2', 'Guía Única de Transporte (cada traslado)', 'Una guía por traslado. Descuenta los kilos al pescador que vendió, apenas se registra.', L.svg('Fase 2 del comercializador: guía de transporte con los controles sobre el pescador, pago por QR o por depósito, y control en ruta.')))
    return fases


GLOSARIO = {
    'Autorización de Pesca': 'Permiso anual que fija cuántos kilos de pescado puede vender el pescador.',
    'Carnet': 'Credencial anual. Hay de pescador y de comercializador.',
    'Permiso de faena': 'Permiso de cada salida a pescar. Vale 30 días.',
    'Guía Única de Transporte': 'Permiso de cada traslado de pescado. Vale 5 días y descuenta los kilos al pescador que vendió.',
    'Recaudaciones (SIREB)': 'La oficina que cobra. Cuando confirma el pago, el trámite queda aprobado solo.',
    'Pago por QR': 'Se escanea el código con la app del banco y se confirma al momento.',
    'Pago por depósito': 'Se deposita en el banco con el código de pago; ventanilla carga la boleta y Recaudaciones la valida.',
    'Pendiente / Aprobado': 'Pendiente: registrado y sin pagar. Aprobado: pagado; recién ahí vale y se imprime.',
}


def pagina(titulo, bajada, fases, nota):
    gl = ''.join(f'<div><dt>{html.escape(k)}</dt><dd>{html.escape(v)}</dd></div>' for k, v in GLOSARIO.items())
    cuerpo = ''
    for i, (fase, nombre, texto, svg) in enumerate(fases):
        cuerpo += f"""
    <section class="fase">
        <div class="titulo"><span class="ojo">{fase} de {len(fases)}</span><h2>{nombre}</h2><p>{texto}</p></div>
        <figure><div class="lienzo">
{svg}
        </div></figure>
    </section>"""
    return f"""<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{titulo}</title>
{TOKENS}{ESTILO}</style>
</head>
<body>
<main class="hoja">
    <header class="portada">
        <span class="inst">Gobierno Autónomo Departamental del Beni · SEDAG</span>
        <h1>{titulo}</h1>
        <p>{bajada}</p>
        <div class="ficha"><span><b>Sistema</b>El Pescador</span><span><b>Documento</b>Diagrama de flujo del proceso</span><span><b>Dirigido a</b>Mesa de ayuda y personal de ventanilla</span><span><b>Fecha</b>16/12/2026</span></div>
    </header>

{cuerpo}

    <section>
        <div class="titulo"><span class="ojo">Términos</span><h2>Glosario</h2></div>
        <dl class="glosario">{gl}</dl>
        <p>{nota}</p>
    </section>

    <footer>Sistema El Pescador · SEDAG · GAD Beni. El detalle de las reglas y los casos de prueba están en <code>flujo-pescador.html</code> y <code>flujo-comercializador.html</code>.</footer>
</main>
</body>
</html>
"""


open(f'{RAIZ}/docs/diagramas/paso-a-paso-pescador.html', 'w', encoding='utf-8', newline='\n').write(pagina(
    'Proceso del pescador',
    'Pasos que sigue un pescador para trabajar: la Autorización de Pesca del año, el carnet y un permiso de faena por cada salida. Cada documento se paga en Recaudaciones, por QR o por depósito, y vale recién cuando el pago está confirmado.',
    fases_pescador(),
    'El carnet de pescador se registra solo con la autorización ya aprobada. Los kilos del pescador los descuenta la guía del comercializador que le compra, no el permiso de faena.'))

open(f'{RAIZ}/docs/diagramas/paso-a-paso-comercializador.html', 'w', encoding='utf-8', newline='\n').write(pagina(
    'Proceso del comercializador',
    'Pasos que sigue un comercializador para trasladar pescado: el carnet del año y una Guía Única de Transporte por cada traslado. Cada documento se paga en Recaudaciones, por QR o por depósito, y vale recién cuando el pago está confirmado.',
    fases_comercializador(),
    'Antes de registrar la guía, el sistema controla al pescador que vendió: autorización aprobada y vigente, al menos un permiso de faena pagado y kilos suficientes.'))
print('ok')
