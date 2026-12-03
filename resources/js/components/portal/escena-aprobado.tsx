import { router } from '@inertiajs/react';
import { Check, Download } from 'lucide-react';
import { useEffect, useRef, type CSSProperties } from 'react';
import { createPortal } from 'react-dom';
import { detalleDocumento, ICONO_DOCUMENTO } from '@/components/portal/documento';
import { PASOS } from '@/components/portal/fila-tramite';
import { cn, fecha, fechaHora } from '@/lib/utils';
import type { PapelPortal } from '@/types/portal';

/** Los destellos que salen del sello: ángulo fijo por pieza (nada al azar: se ve igual siempre). */
const COLORES = ['#10b981', '#f4c500', '#0c6b32', '#d52b1e', '#38bdf8', '#f4c500'];
const DESTELLOS = Array.from({ length: 18 }, (_, i) => {
    const angulo = (i / 18) * Math.PI * 2 - Math.PI / 2;
    const distancia = i % 2 === 0 ? 120 : 82;

    return {
        dx: `${Math.round(Math.cos(angulo) * distancia)}px`,
        dy: `${Math.round(Math.sin(angulo) * distancia)}px`,
        giro: `${(i % 3) * 140 - 140}deg`,
        retraso: `${0.85 + (i % 4) * 0.05}s`,
        color: COLORES[i % COLORES.length],
        redondo: i % 3 !== 0,
    };
});

/**
 * «Su trámite fue aprobado», en el centro del portal: el sello se dibuja, la línea de avance llega
 * a «Aprobado» y salen destellos. Lo dispara Reverb (useAprobacionesPortal). Con «reducir
 * movimiento» aparece quieta y completa (las animaciones, en app.css).
 */
export function EscenaAprobado({ papeles, onCerrar }: { papeles: PapelPortal[]; onCerrar: () => void }) {
    const boton = useRef<HTMLButtonElement>(null);
    const uno = papeles.length === 1 ? papeles[0] : null;
    const enPapeles = route().current('portal.papeles');

    useEffect(() => {
        boton.current?.focus();
        const alTeclear = (e: KeyboardEvent) => e.key === 'Escape' && onCerrar();
        document.addEventListener('keydown', alTeclear);

        return () => document.removeEventListener('keydown', alTeclear);
    }, [onCerrar]);

    const verPapeles = () => {
        onCerrar();
        if (!enPapeles) router.visit(route('portal.papeles'));
    };

    return createPortal(
        <div
            className="escena-fondo fixed inset-0 z-60 flex items-center justify-center bg-rio-profundo/60 p-4 backdrop-blur-sm"
            onClick={onCerrar}
        >
            <div className="relative w-full max-w-sm" onClick={(e) => e.stopPropagation()}>
                {/* Afuera de la tarjeta: si la tarjeta se desplaza, los destellos no se recortan. */}
                <div className="pointer-events-none absolute inset-x-0 top-[4.5rem] z-10 flex justify-center" aria-hidden>
                    {DESTELLOS.map((d, i) => (
                        <span
                            key={i}
                            className={cn('escena-destello absolute size-2.5', d.redondo ? 'rounded-full' : 'rounded-[2px]')}
                            style={
                                {
                                    background: d.color,
                                    '--dx': d.dx,
                                    '--dy': d.dy,
                                    '--giro': d.giro,
                                    '--retraso': d.retraso,
                                } as CSSProperties
                            }
                        />
                    ))}
                </div>

                <div
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="escena-aprobado-titulo"
                    className="escena-tarjeta relative max-h-[90dvh] overflow-y-auto rounded-3xl bg-white px-6 pt-7 pb-6 text-center shadow-2xl ring-1 ring-emerald-100"
                >
                    <Sello />

                    <h2
                        id="escena-aprobado-titulo"
                        className="escena-entra relative mt-4 text-2xl font-extrabold tracking-tight text-rio-profundo"
                        style={{ '--retraso': '0.5s' } as CSSProperties}
                    >
                        {uno ? '¡Su trámite fue aprobado!' : `¡${papeles.length} trámites aprobados!`}
                    </h2>

                    {uno ? <UnPapel papel={uno} /> : <VariosPapeles papeles={papeles} />}

                    <div
                        className="escena-entra mt-6 flex flex-col gap-2"
                        style={{ '--retraso': uno ? '1.9s' : '1.2s' } as CSSProperties}
                    >
                        <button
                            ref={boton}
                            type="button"
                            onClick={verPapeles}
                            className="rounded-full bg-rio px-5 py-3 text-base font-bold text-white shadow-md transition-colors hover:bg-rio-profundo focus-visible:ring-4 focus-visible:ring-rio-claro/60 focus-visible:outline-none"
                        >
                            {enPapeles ? 'Listo' : 'Ver mis papeles'}
                        </button>
                        {uno?.descargar && (
                            <a
                                href={uno.descargar}
                                download
                                className="flex items-center justify-center gap-2 rounded-full border border-rio/30 px-5 py-2.5 text-sm font-bold text-rio transition-colors hover:bg-rio-espuma"
                            >
                                <Download className="size-4" />
                                Descargar el PDF
                            </a>
                        )}
                        {!enPapeles && (
                            <button
                                type="button"
                                onClick={onCerrar}
                                className="py-1.5 text-sm font-semibold text-slate-500 hover:text-rio"
                            >
                                Seguir aquí
                            </button>
                        )}
                    </div>
                </div>
            </div>
        </div>,
        document.body,
    );
}

/** El círculo verde se dibuja, el ✓ se traza encima y una onda sale hacia afuera. */
function Sello() {
    return (
        <div className="relative mx-auto size-20">
            <span className="escena-onda absolute inset-0 rounded-full bg-emerald-400" aria-hidden />
            <svg viewBox="0 0 80 80" className="relative size-20" aria-hidden>
                <circle cx="40" cy="40" r="36" className="fill-emerald-50" />
                <circle
                    cx="40"
                    cy="40"
                    r="36"
                    fill="none"
                    strokeWidth="5"
                    strokeLinecap="round"
                    className="escena-trazo stroke-emerald-500"
                    style={{ '--largo': 227, '--retraso': '0.2s', '--dura': '0.6s' } as CSSProperties}
                    transform="rotate(-90 40 40)"
                />
                <path
                    d="M25 41 l10 10 l21 -22"
                    fill="none"
                    strokeWidth="6"
                    strokeLinecap="round"
                    strokeLinejoin="round"
                    className="escena-trazo stroke-emerald-600"
                    style={{ '--largo': 46, '--retraso': '0.75s', '--dura': '0.35s' } as CSSProperties}
                />
            </svg>
        </div>
    );
}

function UnPapel({ papel }: { papel: PapelPortal }) {
    const { icono: Icono, tono } = ICONO_DOCUMENTO[papel.clase];
    // La guía vale por horas: su vencimiento va con la hora.
    const vence = papel.clase === 'guia' ? fechaHora(papel.vence_el) : fecha(papel.vence_el);

    return (
        <>
            <div className="escena-entra mt-4 flex items-center gap-3 rounded-2xl bg-rio-espuma px-3.5 py-3 text-left" style={{ '--retraso': '0.65s' } as CSSProperties}>
                <span className={cn('flex size-10 shrink-0 items-center justify-center rounded-xl', tono)}>
                    <Icono className="size-5" />
                </span>
                <div className="min-w-0 leading-tight">
                    <p className="font-bold text-rio-profundo">{papel.tipo}</p>
                    <p className="truncate text-sm text-slate-600">{detalleDocumento(papel)}</p>
                    {papel.codigo && <p className="mt-0.5 font-mono text-xs tracking-wider text-slate-500">{papel.codigo}</p>}
                </div>
            </div>

            <LineaAvance />

            {papel.vence_el && (
                <p className="escena-entra mt-4 text-sm text-slate-600" style={{ '--retraso': '1.75s' } as CSSProperties}>
                    Vale hasta el <strong className="text-rio-profundo">{vence}</strong>
                </p>
            )}
        </>
    );
}

/** La misma línea de «En curso», que esta vez llega al final: el trámite cambia de curso. */
function LineaAvance() {
    return (
        <ol className="escena-entra mt-5 grid grid-cols-3" style={{ '--retraso': '0.8s' } as CSSProperties} aria-label="Avance del trámite">
            {PASOS.map((paso, i) => {
                const ultimo = i === PASOS.length - 1;

                return (
                    <li key={paso} className="relative flex flex-col items-center">
                        {i > 0 && (
                            <span className="absolute top-3 right-1/2 h-1 w-full -translate-y-1/2 overflow-hidden rounded-full bg-slate-200" aria-hidden>
                                <span
                                    className={cn('block h-full w-full', ultimo ? 'escena-llenar bg-emerald-500' : 'bg-rio')}
                                    style={{ '--retraso': '1.1s' } as CSSProperties}
                                />
                            </span>
                        )}
                        <span
                            className={cn(
                                'relative z-10 flex size-6 items-center justify-center rounded-full text-white ring-2 ring-white',
                                ultimo ? 'escena-salta bg-emerald-500' : 'bg-rio',
                            )}
                            style={ultimo ? ({ '--retraso': '1.5s' } as CSSProperties) : undefined}
                        >
                            <Check className="size-3.5 stroke-[3]" />
                        </span>
                        <span
                            className={cn(
                                'mt-1 text-[11px] leading-tight font-semibold',
                                ultimo ? 'escena-salta font-extrabold text-emerald-700' : 'text-rio',
                            )}
                            style={ultimo ? ({ '--retraso': '1.55s' } as CSSProperties) : undefined}
                        >
                            {paso}
                        </span>
                    </li>
                );
            })}
        </ol>
    );
}

/** Varias juntas (las aprueba el cron de una vez): una sola escena, con la lista. */
function VariosPapeles({ papeles }: { papeles: PapelPortal[] }) {
    return (
        <ul className="mt-4 space-y-2 text-left">
            {papeles.map((p, i) => {
                const { icono: Icono, tono } = ICONO_DOCUMENTO[p.clase];

                return (
                    <li
                        key={`${p.clase}-${p.codigo ?? i}`}
                        className="escena-entra flex items-center gap-3 rounded-2xl bg-rio-espuma px-3 py-2.5"
                        style={{ '--retraso': `${0.65 + i * 0.12}s` } as CSSProperties}
                    >
                        <span className={cn('flex size-9 shrink-0 items-center justify-center rounded-lg', tono)}>
                            <Icono className="size-4.5" />
                        </span>
                        <div className="min-w-0 flex-1 leading-tight">
                            <p className="text-sm font-bold text-rio-profundo">{p.tipo}</p>
                            <p className="truncate text-xs text-slate-600">{detalleDocumento(p)}</p>
                        </div>
                        <span className="flex size-6 shrink-0 items-center justify-center rounded-full bg-emerald-500 text-white">
                            <Check className="size-3.5 stroke-[3]" />
                        </span>
                    </li>
                );
            })}
        </ul>
    );
}
