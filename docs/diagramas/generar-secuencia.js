// Genera docs/diagramas/secuencia-{pescador,comercializador}.html a partir de los .md del mismo nombre.
// Uso (desde la raíz del repo): node docs/diagramas/generar-secuencia.js
// Los .md mandan: para cambiar un diagrama se edita el .md y se regenera. Mermaid se usa solo al
// generar (necesita internet esa vez): el HTML lleva el dibujo ya hecho y se ve e imprime sin red.
// El estilo es el de los paso a paso: se toma de paso-a-paso-pescador.html para no duplicarlo.
import { chromium } from 'playwright';
import { readFileSync, writeFileSync } from 'node:fs';

const DIR = 'docs/diagramas';
const MERMAID = 'https://cdn.jsdelivr.net/npm/mermaid@11.4.1/dist/mermaid.min.js';
const esc = (t) => t.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
const negrita = (t) => esc(t).replace(/\*\*(.+?)\*\*/g, '<b>$1</b>');

function leer(nombre) {
    const md = readFileSync(`${DIR}/${nombre}.md`, 'utf8').replace(/\r\n/g, '\n');
    const titulo = md.match(/^# (.+)$/m)[1];
    const bajada = md.split('\n## ')[0].split('\n\n')[1].replace(/\n/g, ' ').replace(/\[([^\]]+)\]\([^)]+\)/g, '$1');
    const participantes = [...md.matchAll(/^\| \*\*(.+?)\*\* \| (.+?) \|$/gm)].map((m) => [m[1], m[2]]);
    const tramites = md.split('\n## ').slice(1).map((bloque) => {
        const [cabeza, ...resto] = bloque.split('\n');
        const texto = resto.join('\n');
        // «## 3. Título {Rótulo corto}»: el rótulo, si está, es lo que va en el menú.
        const corto = cabeza.match(/\s*\{([^}]+)\}$/);
        const nombre = cabeza.replace(/\s*\{[^}]+\}$/, '').replace(/^\d+\.\s*/, '');
        return {
            nombre,
            menu: corto ? corto[1] : nombre.split(' (')[0],
            nota: texto.split('```mermaid')[0].trim().replace(/\n/g, ' '),
            mermaid: texto.match(/```mermaid\n([\s\S]*?)```/)[1],
        };
    });
    return { titulo, bajada, participantes, tramites };
}

function pagina(doc, estilo, svgs) {
    const menu = doc.tramites.map((t, i) => `<a href="#t-${i + 1}">${esc(t.menu)}</a>`).join('');
    const quien = doc.participantes.map(([n, d]) => `<div><dt>${esc(n)}</dt><dd>${esc(d)}</dd></div>`).join('');
    const cuerpo = doc.tramites.map((t, i) => `
    <section class="fase" id="t-${i + 1}">
        <div class="titulo"><span class="ojo">Trámite ${i + 1} de ${doc.tramites.length}</span><h2>${esc(t.nombre)}</h2><p>${negrita(t.nota)}</p></div>
        <figure><div class="lienzo secuencia">${svgs[i]}</div></figure>
    </section>`).join('');
    return `<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${esc(doc.titulo)}</title>
${estilo}
<style>
/* Secuencia: el dibujo de Mermaid es ancho; se desplaza de costado en pantallas chicas. */
.lienzo.secuencia svg { min-width: 900px; max-width: 100%; }
/* El dibujo es claro: en modo oscuro va sobre un panel blanco para que se lea. */
.lienzo.secuencia { background: #fff; }
.leyenda { display: flex; flex-wrap: wrap; gap: 8px 18px; color: var(--muted); font-size: 0.85rem; }
.leyenda b { color: var(--ink); }
.leyenda .sw { display: inline-flex; align-items: center; gap: 6px; }
.leyenda i { width: 14px; height: 14px; border-radius: 3px; border: 2px solid; }
.leyenda i.qr { background: rgba(42, 120, 214, 0.13); border-color: rgb(42, 120, 214); } .leyenda i.dep { background: rgba(214, 120, 50, 0.15); border-color: rgb(214, 120, 50); } .leyenda i.ok { background: rgba(201, 165, 74, 0.16); border-color: rgb(201, 165, 74); }
.anim figure { opacity: 0; transform: translateY(18px); transition: opacity 0.6s ease, transform 0.6s ease; }
.anim figure.visto { opacity: 1; transform: none; }
@media (prefers-reduced-motion: reduce) { .anim figure { opacity: 1; transform: none; transition: none; } }
/* Copia de los participantes que queda fija arriba mientras se recorre un diagrama. */
.actores-fijos { position: fixed; z-index: 9; height: 30px; overflow: hidden; pointer-events: none; visibility: hidden; opacity: 0; transition: opacity 0.2s; }
.actores-fijos.ver { visibility: visible; opacity: 1; }
.actores-fijos span { position: absolute; top: 0; height: 30px; display: grid; place-items: center; padding: 0 4px; box-sizing: border-box; background: #08616A; color: #fff;
    border: 1px solid #0B2F38; border-radius: 4px; white-space: nowrap; font: 600 11px/1.1 Arial, Helvetica, sans-serif; text-align: center; box-shadow: 0 4px 12px rgba(10, 40, 50, 0.25); }
@media print { .actores-fijos { display: none; } }
@media print { .anim figure { opacity: 1 !important; transform: none !important; } .lienzo.secuencia svg { min-width: 0; } }
</style>
</head>
<body>
<div class="progreso" aria-hidden="true"></div>
<main class="hoja">
    <header class="portada">
        <span class="inst">Gobierno Autónomo Departamental del Beni · SEDAG</span>
        <h1>${esc(doc.titulo)}</h1>
        <p>${esc(doc.bajada)}</p>
        <div class="ficha"><span><b>Sistema</b>El Pescador</span><span><b>Documento</b>Diagrama de secuencia</span><span><b>Dirigido a</b>Mesa de ayuda y personal de ventanilla</span><span><b>Fecha</b>17/12/2026</span></div>
        <svg class="olas" viewBox="0 0 1000 56" preserveAspectRatio="none" aria-hidden="true">${ola(26, 22)}${ola(40, 16)}</svg>
    </header>
    <nav class="menu" aria-label="Trámites"><a href="#quien">Quién participa</a>${menu}</nav>

    <section id="quien" class="fase">
        <div class="titulo"><span class="ojo">Participantes</span><h2>Quién participa</h2><p>Cada uno es una columna del diagrama. Los mensajes se leen de arriba hacia abajo, en el orden en que ocurren.</p></div>
        <dl class="glosario">${quien}</dl>
    </section>
${cuerpo}

    <footer>Sistema El Pescador · SEDAG · GAD Beni. Los mismos trámites, paso a paso, están en <code>paso-a-paso-${doc.archivo}.html</code>.</footer>
</main>
<script>
// Onda al hacer clic, para que en el proyector se vea dónde se apretó. Solo con mouse.
if (matchMedia('(pointer: fine)').matches) {
    addEventListener('pointerdown', (e) => {
        const o = document.createElement('div');
        o.className = 'onda-clic';
        o.setAttribute('aria-hidden', 'true');
        o.style.left = e.clientX + 'px';
        o.style.top = e.clientY + 'px';
        document.body.append(o);
        o.addEventListener('animationend', () => o.remove());
    });
}
(() => {
    if (!matchMedia('(prefers-reduced-motion: reduce)').matches && 'IntersectionObserver' in window) {
        document.documentElement.classList.add('anim');
        const io = new IntersectionObserver(es => es.forEach(e => { if (e.isIntersecting) { e.target.classList.add('visto'); io.unobserve(e.target); } }), { threshold: 0.04 });
        document.querySelectorAll('figure').forEach(f => io.observe(f));
    }
    const barra = document.querySelector('.progreso'), enlaces = [...document.querySelectorAll('.menu a')];
    const secciones = enlaces.map(a => document.querySelector(a.getAttribute('href')));
    const alMover = () => {
        const max = document.documentElement.scrollHeight - innerHeight;
        barra.style.transform = 'scaleX(' + (max > 0 ? scrollY / max : 0) + ')';
        let actual = 0;
        secciones.forEach((s, i) => { if (s.getBoundingClientRect().top < innerHeight * 0.4) actual = i; });
        enlaces.forEach((a, i) => a.classList.toggle('activo', i === actual));
    };
    const menu = document.querySelector('.menu');
    const fijos = [...document.querySelectorAll('.lienzo.secuencia')].map(l => {
        const b = document.createElement('div');
        b.className = 'actores-fijos';
        b.setAttribute('aria-hidden', 'true');
        const cajas = [...l.querySelectorAll('rect.actor-top')].map(r => {
            const s = document.createElement('span');
            s.textContent = r.nextElementSibling.textContent;
            b.append(s);
            return { r, s };
        });
        document.body.append(b);
        l.addEventListener('scroll', () => fijar(), { passive: true });
        return { l, b, cajas };
    });
    // Se muestra cuando las cajas de arriba ya pasaron y el diagrama sigue en pantalla.
    const fijar = () => {
        const tope = menu.getBoundingClientRect().bottom + 6;
        fijos.forEach(({ l, b, cajas }) => {
            const ver = cajas[0].r.getBoundingClientRect().bottom < tope && l.getBoundingClientRect().bottom > tope + 70;
            b.classList.toggle('ver', ver);
            if (!ver) return;
            const lr = l.getBoundingClientRect();
            Object.assign(b.style, { top: tope + 'px', left: lr.left + 'px', width: lr.width + 'px' });
            cajas.forEach(({ r, s }) => { const q = r.getBoundingClientRect(); s.style.left = (q.left - lr.left) + 'px'; s.style.width = q.width + 'px'; s.style.fontSize = Math.min(13, 13 * q.width / r.width.baseVal.value) + 'px'; });
        });
    };
    addEventListener('scroll', fijar, { passive: true });
    addEventListener('resize', fijar);
    addEventListener('scroll', alMover, { passive: true });
    alMover();
})();
</script>
</body>
</html>
`;
}

// Ola de dos períodos, igual que en los paso a paso.
function ola(y, a) {
    let d = `M0 ${y}`;
    for (let x = 0; x < 2000; x += 500) d += ` C ${x + 160} ${y - a}, ${x + 340} ${y + a}, ${x + 500} ${y}`;
    return `<path d="${d} V56 H0 Z"/>`;
}

const estilo = readFileSync(`${DIR}/paso-a-paso-pescador.html`, 'utf8').match(/<style>[\s\S]*?<\/style>/)[0];
const navegador = await chromium.launch();
const p = await navegador.newPage();
await p.setContent('<html><body></body></html>');
await p.addScriptTag({ url: MERMAID });
await p.evaluate(() => mermaid.initialize({ startOnLoad: false, fontFamily: 'Arial, Helvetica, sans-serif', sequence: { mirrorActors: false, width: 130, height: 34, actorFontSize: 13 } }));

for (const archivo of ['pescador', 'comercializador']) {
    const doc = { ...leer(`secuencia-${archivo}`), archivo };
    const svgs = [];
    for (const [i, t] of doc.tramites.entries()) {
        svgs.push(await p.evaluate(async ([txt, id]) => (await mermaid.render(id, txt)).svg, [t.mermaid, `sec-${archivo}-${i + 1}`]));
    }
    writeFileSync(`${DIR}/secuencia-${archivo}.html`, pagina(doc, estilo, svgs), 'utf8');
    console.log('ok', `secuencia-${archivo}.html`, svgs.length, 'diagramas');
}
await navegador.close();
