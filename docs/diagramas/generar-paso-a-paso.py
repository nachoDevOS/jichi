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
:root {
    /* Paleta del sistema: los ríos del Beni y el dorado institucional (resources/css/app.css). */
    --rio-profundo: oklch(0.26 0.05 222); --rio: oklch(0.44 0.085 200); --rio-claro: oklch(0.74 0.105 188);
    --dorado: oklch(0.75 0.107 86);
    --bg: oklch(0.948 0.012 200); --ink: oklch(0.22 0.025 225); --muted: oklch(0.5 0.022 220);
    --line: oklch(0.9 0.014 205); --edge: oklch(0.36 0.04 215);
    --navy: oklch(0.46 0.075 251); --navy-soft: oklch(0.95 0.018 251);
    --sis: var(--rio); --sis-soft: oklch(0.96 0.022 195);
    --gold: oklch(0.7 0.11 86); --gold-soft: oklch(0.96 0.035 86); --gold-ink: oklch(0.47 0.09 86);
    --ok: oklch(0.48 0.115 152); --ok-soft: oklch(0.95 0.035 152);
    --rec: #6b4fa0; --rec-soft: #efe9f8;
    --qr: oklch(0.55 0.15 245); --qr-soft: oklch(0.95 0.03 245);
    --dep: oklch(0.6 0.15 52); --dep-soft: oklch(0.95 0.035 60);
}
@media (prefers-color-scheme: dark) { :root:not([data-theme="light"]) {
    --bg: oklch(0.15 0.01 220); --surface: oklch(0.2 0.014 220); --ink: oklch(0.93 0.01 200); --muted: oklch(0.7 0.02 210);
    --line: oklch(0.3 0.02 215); --edge: oklch(0.78 0.03 205);
    --navy: oklch(0.74 0.08 251); --navy-soft: oklch(0.26 0.035 251);
    --sis: oklch(0.76 0.1 195); --sis-soft: oklch(0.26 0.04 205);
    --gold: oklch(0.8 0.11 86); --gold-soft: oklch(0.28 0.04 86); --gold-ink: oklch(0.84 0.1 86);
    --ok: oklch(0.76 0.12 152); --ok-soft: oklch(0.26 0.04 152);
    --rec: #b49ae0; --rec-soft: #251d33;
    --qr: oklch(0.76 0.12 245); --qr-soft: oklch(0.27 0.05 245);
    --dep: oklch(0.79 0.13 60); --dep-soft: oklch(0.29 0.05 55);
} }
:root[data-theme="dark"] {
    --bg: oklch(0.15 0.01 220); --surface: oklch(0.2 0.014 220); --ink: oklch(0.93 0.01 200); --muted: oklch(0.7 0.02 210);
    --line: oklch(0.3 0.02 215); --edge: oklch(0.78 0.03 205);
    --navy: oklch(0.74 0.08 251); --navy-soft: oklch(0.26 0.035 251);
    --sis: oklch(0.76 0.1 195); --sis-soft: oklch(0.26 0.04 205);
    --gold: oklch(0.8 0.11 86); --gold-soft: oklch(0.28 0.04 86); --gold-ink: oklch(0.84 0.1 86);
    --ok: oklch(0.76 0.12 152); --ok-soft: oklch(0.26 0.04 152);
    --rec: #b49ae0; --rec-soft: #251d33;
    --qr: oklch(0.76 0.12 245); --qr-soft: oklch(0.27 0.05 245);
    --dep: oklch(0.79 0.13 60); --dep-soft: oklch(0.29 0.05 55);
}
* { box-sizing: border-box; }
body { background: var(--bg); color: var(--ink); font-family: 'Instrument Sans', ui-sans-serif, system-ui, sans-serif;
       font-size: 15px; line-height: 1.55; margin: 0; padding: 0 16px 64px; }
.hoja { max-width: 980px; margin-inline: auto; display: grid; gap: 40px; }
.hoja > * { min-width: 0; }
h1, h2, h3 { margin: 0; line-height: 1.2; text-wrap: balance; }
p { margin: 0; max-width: 72ch; }
code { font-family: 'IBM Plex Mono', ui-monospace, monospace; font-size: 0.86em; }
.portada { position: relative; overflow: hidden; color: #fff; padding: 30px 30px 64px; border-radius: 0 0 18px 18px; display: grid; gap: 10px;
           background: radial-gradient(circle at 88% 0%, color-mix(in srgb, var(--dorado) 38%, transparent), transparent 42%),
                       linear-gradient(135deg, var(--rio), var(--rio-profundo) 72%);
           box-shadow: 0 12px 30px rgba(10, 40, 50, 0.25); }
.portada > * { position: relative; }
.portada .olas { position: absolute; left: 0; right: 0; bottom: 0; width: 100%; height: 56px; }
.portada .olas path:first-child { fill: rgba(255, 255, 255, 0.07); } .portada .olas path:last-child { fill: color-mix(in srgb, var(--rio-claro) 30%, transparent); }
.portada .inst { color: var(--dorado); }
.portada .inst { font-size: 0.75rem; font-weight: 600; letter-spacing: 0.12em; text-transform: uppercase; opacity: 0.85; }
.portada h1 { font-size: 2.2rem; font-weight: 700; }
.portada p { opacity: 0.9; }
.ficha { display: flex; flex-wrap: wrap; gap: 8px 10px; font-size: 0.8rem; margin-top: 6px; }
.ficha span { background: rgba(255, 255, 255, 0.1); border: 1px solid rgba(255, 255, 255, 0.2); border-radius: 999px; padding: 4px 12px; }
.ficha b { font-weight: 600; opacity: 0.75; margin-right: 6px; }
.titulo { display: grid; gap: 4px; border-left: 5px solid var(--sis); padding-left: 14px; }
.titulo .ojo { font-size: 0.72rem; font-weight: 700; letter-spacing: 0.1em; text-transform: uppercase; color: var(--gold-ink); }
.titulo h2 { font-size: 1.35rem; font-weight: 650; }
.titulo p { color: var(--muted); font-size: 0.92rem; }
section { display: grid; gap: 16px; }
figure { margin: 0; background: var(--surface); border: 1px solid var(--line); border-top: 4px solid var(--sis); border-radius: 14px; overflow: hidden; box-shadow: 0 8px 24px rgba(10, 40, 50, 0.08); }
.lienzo { overflow-x: auto; padding: 20px 16px; }
.lienzo svg { display: block; width: 100%; height: auto; min-width: 760px; max-width: 900px; margin-inline: auto; }
figcaption { border-top: 1px solid var(--line); padding: 12px 16px; font-size: 0.86rem; color: var(--muted); }
dl.glosario { display: grid; gap: 10px; margin: 0; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); }
dl.glosario div { background: var(--surface); border: 1px solid var(--line); border-left: 4px solid var(--gold); border-radius: 10px; padding: 12px 14px; }
dl.glosario dt { font-weight: 650; }
dl.glosario dd { margin: 2px 0 0; color: var(--muted); font-size: 0.9rem; }
footer { color: var(--muted); font-size: 0.82rem; border-top: 1px solid var(--line); padding-top: 14px; }

/* SVG */
.caja { fill: var(--surface); stroke: var(--line); stroke-width: 1.2; }
.c-bien { fill: var(--ok-soft); stroke: var(--ok); stroke-width: 1.6; }
.c-mal { fill: var(--bad-soft); stroke: var(--bad); stroke-width: 1.4; }
.term { fill: url(#grad-term); stroke: var(--rio-profundo); }
.g1 { stop-color: var(--rio); } .g2 { stop-color: var(--rio-profundo); }
.b1 { stop-color: #fff; stop-opacity: 0.55; } .b2 { stop-color: #fff; stop-opacity: 0; }
.sombra { flood-color: #0a2832; flood-opacity: 0.16; }
@media (prefers-color-scheme: dark) { :root:not([data-theme="light"]) .sombra { flood-color: #000; flood-opacity: 0.55; } }
:root[data-theme="dark"] .sombra { flood-color: #000; flood-opacity: 0.55; }
@media (prefers-color-scheme: dark) { :root:not([data-theme="light"]) .b1 { stop-opacity: 0.06; } }
:root[data-theme="dark"] .b1 { stop-opacity: 0.06; }
.caja, .c-bien, .c-mal, .term, .con, .num, polygon { filter: url(#relieve); }
.brillo { fill: url(#brillo); pointer-events: none; }
.con { fill: var(--surface); stroke: var(--sis); stroke-width: 2.2; }
.con-t { fill: var(--sis); font-size: 15px; font-weight: 700; font-family: 'Instrument Sans', system-ui, sans-serif; }
.r-persona { fill: var(--gold-soft); stroke: var(--gold); stroke-width: 1.4; }
.r-ventanilla { fill: var(--navy-soft); stroke: var(--navy); stroke-width: 1.4; }
.r-sistema { fill: var(--sis-soft); stroke: var(--sis); stroke-width: 1.4; }
.r-recaudaciones { fill: var(--rec-soft); stroke: var(--rec); stroke-width: 1.4; }
.b-persona { fill: var(--gold); } .b-ventanilla { fill: var(--navy); } .b-sistema { fill: var(--sis); } .b-recaudaciones { fill: var(--rec); }
.g-persona { fill: var(--gold-ink); } .g-ventanilla { fill: var(--navy); } .g-sistema { fill: var(--sis); } .g-recaudaciones { fill: var(--rec); }
.tag { font-size: 9.5px; font-weight: 700; letter-spacing: 0.09em; font-family: 'Instrument Sans', system-ui, sans-serif; }
.tt { fill: var(--ink); font-size: 13.5px; font-weight: 650; font-family: 'Instrument Sans', system-ui, sans-serif; }
.tx { fill: var(--ink); font-size: 12.5px; font-family: 'Instrument Sans', system-ui, sans-serif; }
.tt-on { fill: #fff; font-size: 13.5px; font-weight: 650; font-family: 'Instrument Sans', system-ui, sans-serif; }
.tx-on { fill: #fff; font-size: 12.5px; font-family: 'Instrument Sans', system-ui, sans-serif; opacity: 0.9; }
.num { fill: var(--ink); }
.num-t { fill: var(--surface); font-size: 10.5px; font-weight: 700; font-family: 'Instrument Sans', system-ui, sans-serif; }
.e { stroke: var(--edge); stroke-width: 1.4; fill: none; }
.ah { fill: var(--edge); }
.lab { fill: var(--edge); font-size: 11.5px; font-weight: 700; font-family: 'Instrument Sans', system-ui, sans-serif; }
.lab-si { fill: var(--ok); } .lab-no { fill: var(--bad); }
/* Los dos caminos del pago, cada uno con su color: QR azul, depósito terracota. */
.via-qr { fill: var(--qr-soft); stroke: var(--qr); stroke-width: 1.8; } .via-dep { fill: var(--dep-soft); stroke: var(--dep); stroke-width: 1.8; }
.e-qr { stroke: var(--qr); stroke-width: 2.2; } .e-dep { stroke: var(--dep); stroke-width: 2.2; }
.lab-qr { fill: var(--qr); font-weight: 700; } .lab-dep { fill: var(--dep); font-weight: 700; }
.leyenda-pago { display: flex; flex-wrap: wrap; gap: 6px 20px; justify-content: center; padding: 0 16px 16px; margin: 0; color: var(--muted); font-size: 0.85rem; }
.leyenda-pago span { display: inline-flex; align-items: center; gap: 8px; }
.leyenda-pago i { width: 16px; height: 16px; border-radius: 4px; border: 2px solid; }
.leyenda-pago .qr { background: var(--qr-soft); border-color: var(--qr); } .leyenda-pago .dep { background: var(--dep-soft); border-color: var(--dep); }

/* Efectos: el agua corre por las flechas, las cajas aparecen al llegar y se levantan al pasar el mouse. */
.flujo { fill: none; stroke: var(--rio-claro); stroke-width: 2.2; stroke-linecap: round; stroke-dasharray: 3 15; opacity: 0.85; animation: fluir 1.1s linear infinite; }
@keyframes fluir { to { stroke-dashoffset: -18; } }
.nodo { cursor: pointer; transform-box: fill-box; transform-origin: center; transition: transform 0.3s cubic-bezier(.2, .9, .3, 1.3), filter 0.3s ease, opacity 0.3s ease; }
.arista { transition: opacity 0.3s ease; }
.anim .nodo { opacity: 0; transform: translateY(14px); }
.anim .visto .nodo { opacity: 1; transform: none; transition: opacity 0.55s ease calc(var(--i) * 45ms), transform 0.55s ease calc(var(--i) * 45ms), filter 0.3s ease; }
.anim .listo .nodo { transition: transform 0.3s cubic-bezier(.2, .9, .3, 1.3), filter 0.3s ease, opacity 0.3s ease; }
/* Al pasar el mouse por un paso: se agranda y brilla; sus flechas y los pasos vecinos quedan; el resto se apaga. */
svg .nodo.foco, .anim .visto .nodo.foco { transform: translateY(-4px) scale(1.12); filter: drop-shadow(0 0 12px color-mix(in srgb, var(--rio-claro) 85%, transparent)) drop-shadow(0 14px 18px rgba(10, 40, 50, 0.3)); }
svg.enfoque .nodo:not(.foco):not(.vecino) { opacity: 0.5; filter: saturate(0.6); }
svg.enfoque .nodo.vecino { filter: drop-shadow(0 0 6px color-mix(in srgb, var(--dorado) 70%, transparent)); }
svg.enfoque .arista:not(.on) { opacity: 0.35; }
svg.enfoque .arista.on .e { stroke: var(--gold); stroke-width: 2.6; }
svg.enfoque .arista.on .flujo { stroke: #fff; stroke-width: 2.4; animation-duration: 0.6s; }
svg.enfoque .arista.on .lab { font-size: 14px; }
.portada .olas path { animation: ola 14s linear infinite; }
.portada .olas path:last-child { animation-duration: 9s; animation-direction: reverse; }
@keyframes ola { to { transform: translateX(-1000px); } }
.portada h1 { background: linear-gradient(90deg, #fff 0%, #fff 40%, var(--dorado) 50%, #fff 60%, #fff 100%); background-size: 250% 100%;
              -webkit-background-clip: text; background-clip: text; color: transparent; animation: brillo 6s ease-in-out infinite; }
@keyframes brillo { 0%, 100% { background-position: 100% 0; } 50% { background-position: 0 0; } }
.progreso { position: fixed; top: 0; left: 0; height: 4px; width: 100%; transform-origin: 0 50%; transform: scaleX(0); z-index: 20;
            background: linear-gradient(90deg, var(--dorado), var(--rio-claro)); }
.menu { position: sticky; top: 10px; z-index: 10; justify-self: center; display: flex; gap: 2px; flex-wrap: wrap; justify-content: center; padding: 3px;
        border-radius: 999px; background: color-mix(in srgb, var(--surface) 82%, transparent); border: 1px solid var(--line);
        backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px); box-shadow: 0 4px 14px rgba(10, 40, 50, 0.1); }
.menu a { text-decoration: none; color: var(--ink); font-size: 0.72rem; font-weight: 600; padding: 4px 10px; border-radius: 999px; transition: background 0.2s, color 0.2s; }
.menu a:hover { background: var(--sis-soft); }
.menu a.activo { background: linear-gradient(135deg, var(--rio), var(--rio-profundo)); color: #fff; }
.fase { scroll-margin-top: 70px; }
figure { transition: box-shadow 0.3s ease; } figure:hover { box-shadow: 0 14px 34px rgba(10, 40, 50, 0.14); }
dl.glosario div { transition: transform 0.2s ease, box-shadow 0.2s ease; }
dl.glosario div:hover { transform: translateY(-3px); box-shadow: 0 10px 22px rgba(10, 40, 50, 0.12); }
@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after { animation: none !important; transition: none !important; }
    .anim .nodo { opacity: 1; transform: none; }
}

/* Puntero para presentar en el proyector: una manito dorada y una onda al hacer clic. */
@media (pointer: fine) {
    html, html * { cursor: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='48' height='48' viewBox='0 0 32 32'%3E%3Cpath d='M12.5 2.5c1.4 0 2.5 1.1 2.5 2.5V13c.4-.9 1.3-1.5 2.3-1.5 1.2 0 2.2.9 2.4 2 .4-.6 1.1-1 1.9-1 1.3 0 2.3 1 2.3 2.3v.6c.4-.4 1-.6 1.6-.6 1.3 0 2.3 1 2.3 2.3V22c0 4.4-3.6 8-8 8h-2.5c-2.6 0-4.9-1.3-6.4-3.5L5.2 19.8c-.8-1.1-.5-2.6.6-3.3 1-.7 2.4-.5 3.2.5l1 1.5V5c0-1.4 1.1-2.5 2.5-2.5Z' fill='%23F5C542' stroke='%230B2F38' stroke-width='1.6' stroke-linejoin='round'/%3E%3Cpath d='M15 13v5M19.7 13.5v4.5M23.9 14.8v3.7' stroke='%230B2F38' stroke-width='1.3' stroke-linecap='round' fill='none'/%3E%3C/svg%3E") 19 4, pointer; }
}
.onda-clic { position: fixed; width: 44px; height: 44px; margin: -22px 0 0 -22px; border-radius: 50%; pointer-events: none; z-index: 50;
    border: 3px solid #F5C542; box-shadow: 0 0 0 2px rgba(11, 47, 56, 0.35); animation: onda-clic 0.55s ease-out forwards; }
@keyframes onda-clic { from { transform: scale(0.3); opacity: 1; } to { transform: scale(1.4); opacity: 0; } }
@media print { .onda-clic { display: none; } }

@media print {
    body { background: #fff; padding: 0; }
    .menu, .progreso, .flujo { display: none; }
    .anim .nodo { opacity: 1 !important; transform: none !important; transition: none !important; }
    .portada h1 { color: #fff; background: none; }
    .portada { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .fase { break-before: page; }
    figure { break-inside: avoid; }
    .lienzo { overflow: visible; }
}
"""

ACTORES = {
    'persona': None,  # lo pone cada diagrama: PESCADOR o COMERCIALIZADOR
    'ventanilla': 'FUNCIONARIO DE VENTANILLA',
    'sistema': 'SISTEMA',
    'recaudaciones': 'PAITITI (RECAUDACIONES)',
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
        via = f' e-{tono}' if tono in ('qr', 'dep') else ''
        out = [f'<path class="e{via}" d="{d}" marker-end="url(#fl)"/>', f'<path class="flujo" d="{d}"/>']
        if rotulo:
            clase = 'lab' + {'si': ' lab-si', 'no': ' lab-no', 'qr': ' lab-qr', 'dep': ' lab-dep'}.get(tono, '')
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
            clase = {'bien': 'c-bien', 'mal': 'c-mal'}.get(t, 'caja') + (f' via-{nd["via"]}' if nd.get('via') else '')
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
            s.append(f'<g class="arista" data-de="{f[0]}" data-a="{f[1]}">')
            s += self.flecha(*f)
            s.append('</g>')
        for nd in self.n.values():
            s.append(f'<g class="nodo" data-id="{nd["id"]}" style="--i:{len(s) % 40}">')
            s += self.nodo(nd)
            s.append('</g>')
        s.append('</svg>')
        return '\n'.join(s)


def N(id, tipo, texto, actor='sistema', col='c', via=None):
    return {'id': id, 'tipo': tipo, 'texto': texto, 'actor': actor, 'col': col, 'via': via}


def pago(L, previo, p, pendiente, siguiente_id, donde=False):
    """El pago: QR (izquierda) o depósito con boleta (derecha). Con `donde`, lo pedido por el portal o la app va solo a QR."""
    if donde:
        L.fila(N(p + 'dnd', 'pregunta', ['¿Dónde lo pidió?'], 'persona'))
        L.une(previo, p + 'dnd')
    L.fila(N(p + 'como', 'pregunta', ['En ventanilla:', '¿cómo paga?'] if donde else ['¿Cómo paga?'], 'persona'))
    L.une(p + 'dnd', p + 'como', 'Ventanilla') if donde else L.une(previo, p + 'como')
    L.fila(N(p + 'qr', 'accion', ['Paga con QR', 'desde la app de su banco'], 'persona', 'l', 'qr'),
           N(p + 'dep', 'accion', ['Paga con depósito', 'en el banco, con el código de pago'], 'persona', 'r', 'dep'))
    L.une(p + 'como', p + 'qr', 'QR', 'izq', 'qr')
    L.une(p + 'como', p + 'dep', 'Depósito', 'der', 'dep')
    if donde:
        L.une(p + 'dnd', p + 'qr', 'Portal o app: solo QR', 'izq', 'qr')
    L.fila(N(p + 'carga', 'accion', ['Carga la boleta en el sistema', 'banco, N° de transacción,', 'fecha y foto de la boleta'], 'ventanilla', 'r', 'dep'))
    L.une(p + 'dep', p + 'carga', tono='dep')
    L.fila(N(p + 'rev', 'accion', ['Revisa y valida la boleta', 'contra el banco'], 'recaudaciones', 'r', 'dep'))
    L.une(p + 'carga', p + 'rev', tono='dep')
    L.fila(N(p + 'conf', 'pregunta', ['¿Pago', 'confirmado?'], 'recaudaciones'),
           N(p + 'pend', 'accion', pendiente, 'sistema', 'r'))
    L.une(p + 'qr', p + 'conf', tono='qr')
    L.une(p + 'rev', p + 'conf', tono='dep')
    L.une(p + 'conf', p + 'pend', 'No', 'der', 'no')
    L.une(p + 'pend', p + ('dnd' if donde else 'como'), desde='vuelve')
    L.une(p + 'conf', siguiente_id, 'Sí', tono='si')


PENDIENTE = ['Queda PENDIENTE', 'Puede pagar con QR desde', 'el portal o la app', 'A los 5 días sin pagar, el', 'funcionario le da otro código']


def registro(L, persona_txt):
    L.fila(N('ini', 'inicio', ['Inicio', 'El funcionario entra al sistema con Ibare']))
    L.fila(N('lle', 'accion', [f'El {persona_txt} llega a ventanilla', 'con su C.I.'], 'persona'))
    L.fila(N('reg', 'pregunta', ['¿Ya está registrado', 'en el sistema?'], 'ventanilla'),
           N('datos', 'accion', ['Registra sus datos', 'C.I., nombres, domicilio', 'y teléfono'], 'ventanilla', 'r'))
    L.une('ini', 'lle')
    L.une('lle', 'reg')
    L.une('reg', 'datos', 'No', 'der', 'no')


def fases_pescador():
    fases, numero = [], 0

    L = Lienzo('PESCADOR', numero)
    registro(L, 'pescador')
    L.fila(N('aut', 'accion', ['Registra la Autorización de Pesca', 'kilos disponibles para pescar', 'y tipo de embarcación'], 'ventanilla'))
    L.une('reg', 'aut', 'Sí', tono='si')
    L.une('datos', 'aut')
    L.fila(N('cob', 'accion', ['Registra el trámite', 'y le da el código para pagar'], 'sistema'))
    L.une('aut', 'cob')
    pago(L, 'cob', 'a-', PENDIENTE, 'ok')
    L.fila(N('ok', 'bien', ['Autorización APROBADA', 'Se imprime junto con su recibo']))
    L.fila(N('A', 'fin', ['Sigue en la Fase 2', 'Carnet de pescador']))
    L.une('ok', 'A')
    fases.append(('Fase 1', 'Registro y Autorización de Pesca', 'El pescador queda registrado y obtiene su autorización del año, que dice cuántos kilos tiene disponibles para pescar.', L.svg('Fase 1 del pescador: registro y autorización de pesca, con pago por QR o por depósito.')))

    L = Lienzo('PESCADOR', L.numero)
    L.fila(N('A', 'inicio', ['Viene de la Fase 1', 'Autorización aprobada']))
    L.fila(N('car', 'accion', ['Registra el Carnet de pescador', 'con la asociación que lo avala', 'y su fotografía'], 'ventanilla'))
    L.une('A', 'car')
    L.fila(N('dos', 'pregunta', ['¿Ya tiene un carnet', 'de pescador al día?'], 'sistema'),
           N('dos-no', 'mal', ['No se registra otro', 'Ya tiene uno que vale'], 'sistema', 'r'))
    L.une('car', 'dos')
    L.une('dos', 'dos-no', 'Sí', 'der', 'no')
    L.fila(N('cob', 'accion', ['Registra el trámite', 'y le da el código para pagar'], 'sistema'))
    L.une('dos', 'cob', 'No', tono='si')
    pago(L, 'cob', 'c-', PENDIENTE, 'ok')
    L.fila(N('ok', 'bien', ['Carnet APROBADO', 'Se imprime: credencial del año']))
    L.fila(N('B', 'fin', ['Sigue en la Fase 3', 'Permiso de faena']))
    L.une('ok', 'B')
    fases.append(('Fase 2', 'Carnet de pescador', 'Solo se registra cuando la autorización ya está aprobada. Es su credencial del año.', L.svg('Fase 2 del pescador: carnet, con pago por QR o por depósito.')))

    L = Lienzo('PESCADOR', L.numero)
    L.fila(N('B', 'inicio', ['Viene de la Fase 2', 'Carnet aprobado']))
    L.fila(N('pide', 'accion', ['Pide un Permiso de faena', 'antes de cada salida: en ventanilla,', 'el portal web o la app'], 'persona'))
    L.une('B', 'pide')
    L.fila(N('otro', 'pregunta', ['Portal o app: ¿tiene', 'otro sin pagar', 'o al día?'], 'sistema'),
           N('otro-no', 'mal', ['No puede pedir otro', 'Primero paga el anterior', 'o espera a que venza'], 'sistema', 'r'))
    L.une('pide', 'otro')
    L.une('otro', 'otro-no', 'Sí', 'der', 'no')
    L.fila(N('cob', 'accion', ['Registra el trámite', 'y le da el código para pagar'], 'sistema'))
    L.une('otro', 'cob', 'No', tono='si')
    pago(L, 'cob', 'f-', PENDIENTE, 'ok', donde=True)
    L.fila(N('ok', 'bien', ['Permiso APROBADO: vale 30 días', 'Sale a pescar con el permiso impreso']))
    L.fila(N('vende', 'accion', ['Vende su pescado', 'La guía del comercializador que le', 'compra descuenta esos kilos'], 'persona'))
    L.une('ok', 'vende')
    L.fila(N('fin', 'fin', ['Fin', 'Para otra salida, un nuevo permiso']))
    L.une('vende', 'fin')
    fases.append(('Fase 3', 'Permiso de faena (cada salida a pescar)', 'Un permiso por salida. Se pide en ventanilla, el portal web o la app; lo pedido por el portal o la app se paga solo con QR. No descuenta kilos: los descuenta la guía del comercializador que le compra.', L.svg('Fase 3 del pescador: permiso de faena, con pago por QR o por depósito, y venta del pescado.')))
    return fases


def fases_comercializador():
    fases = []
    L = Lienzo('COMERCIALIZADOR', 0)
    registro(L, 'comercializador')
    L.fila(N('car', 'accion', ['Registra el Carnet de comercializador', 'con la asociación que lo avala', 'y su fotografía'], 'ventanilla'))
    L.une('reg', 'car', 'Sí', tono='si')
    L.une('datos', 'car')
    L.fila(N('dos', 'pregunta', ['¿Ya tiene un carnet', 'de comercializador', 'al día?'], 'sistema'),
           N('dos-no', 'mal', ['No se registra otro', 'Ya tiene uno que vale'], 'sistema', 'r'))
    L.une('car', 'dos')
    L.une('dos', 'dos-no', 'Sí', 'der', 'no')
    L.fila(N('cob', 'accion', ['Registra el trámite', 'y le da el código para pagar'], 'sistema'))
    L.une('dos', 'cob', 'No', tono='si')
    pago(L, 'cob', 'c-', PENDIENTE, 'ok')
    L.fila(N('ok', 'bien', ['Carnet APROBADO', 'Se imprime: credencial del año']))
    L.fila(N('A', 'fin', ['Sigue en la Fase 2', 'Guía de transporte']))
    L.une('ok', 'A')
    fases.append(('Fase 1', 'Registro y Carnet de comercializador', 'El comercializador no necesita autorización de pesca: le alcanza su carnet del año.', L.svg('Fase 1 del comercializador: registro y carnet, con pago por QR o por depósito.')))

    L = Lienzo('COMERCIALIZADOR', L.numero)
    L.fila(N('A', 'inicio', ['Viene de la Fase 1', 'Carnet aprobado']))
    L.fila(N('pide', 'accion', ['Compra pescado y pide la Guía', 'en ventanilla, el portal web o la app:', 'pescador, productos, kilos, ruta, vehículo'], 'persona'))
    L.une('A', 'pide')
    L.fila(N('aut', 'pregunta', ['¿El pescador tiene', 'su autorización', 'pagada y al día?'], 'sistema'),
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
    L.fila(N('cob', 'accion', ['Registra la guía y descuenta los kilos', 'Calcula cuánto pagar por los kilos', 'y le da el código para pagar'], 'sistema'))
    L.une('kg', 'cob', 'Sí', tono='si')
    pago(L, 'cob', 'g-', ['Queda PENDIENTE', 'Si no se paga, el funcionario', 'la elimina y los kilos', 'vuelven al pescador'], 'ok', donde=True)
    L.fila(N('ok', 'bien', ['Guía APROBADA: vale 5 días', 'Viaja con la guía impresa']))
    L.fila(N('ctl', 'accion', ['En el control escanean el QR', 'y el sistema muestra si la guía', 'vale hoy'], 'sistema'))
    L.une('ok', 'ctl')
    L.fila(N('fin', 'fin', ['Fin del traslado', 'Para otro traslado, una nueva guía']))
    L.une('ctl', 'fin')
    fases.append(('Fase 2', 'Guía Única de Transporte (cada traslado)', 'Una guía por traslado. Se pide en ventanilla, el portal web o la app; lo pedido por el portal o la app se paga solo con QR. Descuenta los kilos al pescador que vendió, apenas se registra.', L.svg('Fase 2 del comercializador: guía de transporte con los controles sobre el pescador, pago por QR o por depósito, y control en ruta.')))
    return fases


GLOSARIO = {
    'Ibare': 'La cuenta del Gobierno Departamental con la que el funcionario entra al sistema.',
    'Autorización de Pesca': 'Permiso anual que dice cuántos kilos tiene disponibles el pescador.',
    'Carnet': 'Credencial anual. Hay de pescador y de comercializador.',
    'Permiso de faena': 'Permiso de cada salida a pescar. Vale 30 días.',
    'Guía Única de Transporte': 'Permiso de cada traslado de pescado. Vale 5 días y descuenta los kilos al pescador que vendió.',
    'Paititi (Recaudaciones)': 'Donde se cobra. Cuando confirma el pago, el trámite queda aprobado solo.',
    'Portal web y app': 'Donde el pescador o comercializador entra con su C.I.: pide permisos de faena y guías, y paga con QR lo que tenga pendiente.',
    'Pago por QR': 'Se escanea el código con la app del banco y se confirma al momento. Sirve en ventanilla, el portal web y la app.',
    'Pago por depósito': 'Solo en ventanilla: se deposita en el banco con el código de pago, el funcionario carga la boleta y Paititi (Recaudaciones) la valida.',
    'Pendiente / Aprobado': 'Pendiente: registrado y sin pagar. Aprobado: pagado; recién ahí vale y se imprime.',
}


def ola(y, a):
    """Ola de dos períodos (0 a 2000): al correrla 1000 queda igual y el movimiento no salta."""
    d = f'M0 {y}'
    for x in range(0, 2000, 500):
        d += f' C {x + 160} {y - a}, {x + 340} {y + a}, {x + 500} {y}'
    return f'<path d="{d} V56 H0 Z"/>'


def pagina(titulo, bajada, fases, nota):
    gl = ''.join(f'<div><dt>{html.escape(k)}</dt><dd>{html.escape(v)}</dd></div>' for k, v in GLOSARIO.items())
    cuerpo = ''
    menu = ''.join(f'<a href="#fase-{i}">{html.escape(f[0])} · {html.escape(f[1].split(" (")[0])}</a>' for i, f in enumerate(fases, 1))
    for i, (fase, nombre, texto, svg) in enumerate(fases, 1):
        cuerpo += f"""
    <section class="fase" id="fase-{i}">
        <div class="titulo"><span class="ojo">{fase} de {len(fases)}</span><h2>{nombre}</h2><p>{texto}</p></div>
        <figure><div class="lienzo">
{svg}
        </div><p class="leyenda-pago"><span><i class="qr"></i>Camino del pago con QR</span><span><i class="dep"></i>Camino del pago con depósito</span></p></figure>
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
<div class="progreso" aria-hidden="true"></div>
<main class="hoja">
    <header class="portada">
        <span class="inst">Gobierno Autónomo Departamental del Beni · SEDAG</span>
        <h1>{titulo}</h1>
        <p>{bajada}</p>
        <div class="ficha"><span><b>Sistema</b>El Pescador</span><span><b>Documento</b>Diagrama de flujo del proceso</span><span><b>Dirigido a</b>Mesa de ayuda y personal de ventanilla</span><span><b>Fecha</b>17/12/2026</span></div>
        <svg class="olas" viewBox="0 0 1000 56" preserveAspectRatio="none" aria-hidden="true">{ola(26, 22)}{ola(40, 16)}</svg>
    </header>
    <nav class="menu" aria-label="Fases">{menu}<a href="#glosario">Glosario</a></nav>
{cuerpo}

    <section id="glosario" class="fase">
        <div class="titulo"><span class="ojo">Términos</span><h2>Glosario</h2></div>
        <dl class="glosario">{gl}</dl>
        <p>{nota}</p>
    </section>

    <footer>Sistema El Pescador · SEDAG · GAD Beni. El detalle de las reglas y los casos de prueba están en <code>flujo-pescador.html</code> y <code>flujo-comercializador.html</code>.</footer>
</main>
<script>
// Onda al hacer clic, para que en el proyector se vea dónde se apretó. Solo con mouse.
if (matchMedia('(pointer: fine)').matches) {{
    addEventListener('pointerdown', (e) => {{
        const o = document.createElement('div');
        o.className = 'onda-clic';
        o.setAttribute('aria-hidden', 'true');
        o.style.left = e.clientX + 'px';
        o.style.top = e.clientY + 'px';
        document.body.append(o);
        o.addEventListener('animationend', () => o.remove());
    }});
}}
// Efectos: sin JavaScript la página se ve igual, solo sin animar.
(() => {{
    const quieto = matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (!quieto && 'IntersectionObserver' in window) {{
        document.documentElement.classList.add('anim');
        const io = new IntersectionObserver(es => es.forEach(e => {{ if (e.isIntersecting) {{ e.target.classList.add('visto'); io.unobserve(e.target); }} }}), {{ threshold: 0.08 }});
        document.querySelectorAll('figure').forEach(f => io.observe(f));
    }}
    // Tras la entrada, los pasos dejan de tener demora: el resaltado al pasar el mouse tiene que ser inmediato.
    new MutationObserver(ms => ms.forEach(m => {{ if (m.target.classList.contains('visto') && !m.target.classList.contains('listo')) setTimeout(() => m.target.classList.add('listo'), 2600); }}))
        .observe(document.body, {{ subtree: true, attributes: true, attributeFilter: ['class'] }});
    document.querySelectorAll('.lienzo svg').forEach(svg => {{
        const limpiar = () => {{ svg.classList.remove('enfoque'); svg.querySelectorAll('.foco, .vecino, .on').forEach(e => e.classList.remove('foco', 'vecino', 'on')); }};
        svg.querySelectorAll('.nodo').forEach(n => {{
            n.addEventListener('mouseenter', () => {{
                limpiar();
                const id = n.dataset.id;
                svg.classList.add('enfoque');
                n.classList.add('foco');
                n.parentNode.appendChild(n);  // al frente, para que el agrandado no quede tapado
                svg.querySelectorAll('.arista').forEach(a => {{
                    if (a.dataset.de !== id && a.dataset.a !== id) return;
                    a.classList.add('on');
                    const otro = a.dataset.de === id ? a.dataset.a : a.dataset.de;
                    svg.querySelector(`.nodo[data-id="${{otro}}"]`)?.classList.add('vecino');
                }});
            }});
        }});
        // Mover el paso al frente puede tragarse su mouseleave: se apaga mirando sobre qué está el mouse.
        svg.addEventListener('mouseover', e => {{ if (!e.target.closest('.nodo')) limpiar(); }});
        svg.addEventListener('mouseleave', limpiar);
    }});
    const barra = document.querySelector('.progreso'), enlaces = [...document.querySelectorAll('.menu a')];
    const secciones = enlaces.map(a => document.querySelector(a.getAttribute('href')));
    const alMover = () => {{
        const max = document.documentElement.scrollHeight - innerHeight;
        barra.style.transform = `scaleX(${{max > 0 ? scrollY / max : 0}})`;
        let actual = 0;
        secciones.forEach((s, i) => {{ if (s.getBoundingClientRect().top < innerHeight * 0.4) actual = i; }});
        enlaces.forEach((a, i) => a.classList.toggle('activo', i === actual));
    }};
    addEventListener('scroll', alMover, {{ passive: true }});
    alMover();
}})();
</script>
</body>
</html>
"""


open(f'{RAIZ}/docs/diagramas/paso-a-paso-pescador.html', 'w', encoding='utf-8', newline='\n').write(pagina(
    'Proceso del pescador',
    'Pasos que sigue un pescador para trabajar: la Autorización de Pesca del año, el carnet y un permiso de faena por cada salida. Cada documento se paga en Paititi (Recaudaciones), por QR o por depósito, y vale recién cuando el pago está confirmado.',
    fases_pescador(),
    'El carnet de pescador se registra solo con la autorización ya aprobada. Los kilos del pescador los descuenta la guía del comercializador que le compra, no el permiso de faena.'))

open(f'{RAIZ}/docs/diagramas/paso-a-paso-comercializador.html', 'w', encoding='utf-8', newline='\n').write(pagina(
    'Proceso del comercializador',
    'Pasos que sigue un comercializador para trasladar pescado: el carnet del año y una Guía Única de Transporte por cada traslado. Cada documento se paga en Paititi (Recaudaciones), por QR o por depósito, y vale recién cuando el pago está confirmado.',
    fases_comercializador(),
    'Antes de registrar la guía, el sistema controla al pescador que vendió: autorización aprobada y vigente, al menos un permiso de faena pagado y kilos suficientes.'))
print('ok')
