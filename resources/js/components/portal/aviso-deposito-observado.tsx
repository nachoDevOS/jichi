import { router } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { useEffect, useRef, type CSSProperties } from 'react';
import { createPortal } from 'react-dom';
import { detalleDocumento, ICONO_DOCUMENTO } from '@/components/portal/documento';
import { PASOS } from '@/components/portal/fila-tramite';
import { cn } from '@/lib/utils';
import type { PapelPortal } from '@/types/portal';

/**
 * «Recaudaciones observó su depósito», en el centro del portal (webhook `pago_rechazado`,
 * 03/12/2026). Sobria, no es un festejo: una boleta con la lupa que la recorre y la línea de
 * avance detenida en el pago. Lo dispara Reverb (useAprobacionesPortal); animaciones en app.css.
 */
export function AvisoDepositoObservado({ papeles, onCerrar }: { papeles: PapelPortal[]; onCerrar: () => void }) {
    const boton = useRef<HTMLButtonElement>(null);
    const uno = papeles.length === 1 ? papeles[0] : null;
    const enCurso = route().current('portal.en-curso');

    useEffect(() => {
        boton.current?.focus();
        const alTeclear = (e: KeyboardEvent) => e.key === 'Escape' && onCerrar();
        document.addEventListener('keydown', alTeclear);

        return () => document.removeEventListener('keydown', alTeclear);
    }, [onCerrar]);

    const verEnCurso = () => {
        onCerrar();
        router.visit(route('portal.en-curso'));
    };

    return createPortal(
        <div
            className="escena-fondo fixed inset-0 z-60 flex items-center justify-center bg-slate-900/55 p-4 backdrop-blur-sm"
            onClick={onCerrar}
        >
            <div
                role="alertdialog"
                aria-modal="true"
                aria-labelledby="deposito-observado-titulo"
                aria-describedby="deposito-observado-texto"
                onClick={(e) => e.stopPropagation()}
                className="escena-tarjeta relative max-h-[90dvh] w-full max-w-sm overflow-y-auto rounded-3xl bg-white px-6 pt-6 pb-5 text-center shadow-2xl ring-1 ring-amber-200"
            >
                {/* Una franja ámbar arriba: se distingue de un vistazo de la de «aprobado». */}
                <span className="absolute inset-x-0 top-0 h-1.5 rounded-t-3xl bg-gradient-to-r from-amber-300 via-amber-500 to-amber-300" aria-hidden />

                <BoletaEnRevision />

                <h2
                    id="deposito-observado-titulo"
                    className="escena-entra mt-3 text-xl font-extrabold tracking-tight text-rio-profundo"
                    style={{ '--retraso': '0.35s' } as CSSProperties}
                >
                    {uno ? 'Recaudaciones observó su depósito' : `Recaudaciones observó ${papeles.length} depósitos`}
                </h2>

                <ul className="mt-4 space-y-2 text-left">
                    {papeles.map((p, i) => {
                        const { icono: Icono, tono } = ICONO_DOCUMENTO[p.clase];

                        return (
                            <li
                                key={`${p.clase}-${p.codigo ?? i}`}
                                className="escena-entra flex items-center gap-3 rounded-2xl bg-amber-50 px-3.5 py-3 ring-1 ring-amber-200"
                                style={{ '--retraso': `${0.5 + i * 0.1}s` } as CSSProperties}
                            >
                                <span className={cn('flex size-10 shrink-0 items-center justify-center rounded-xl', tono)}>
                                    <Icono className="size-5" />
                                </span>
                                <div className="min-w-0 leading-tight">
                                    <p className="font-bold text-rio-profundo">{p.tipo}</p>
                                    <p className="truncate text-sm text-slate-600">{detalleDocumento(p)}</p>
                                    {p.codigo && <p className="mt-0.5 font-mono text-xs tracking-wider text-slate-500">{p.codigo}</p>}
                                </div>
                            </li>
                        );
                    })}
                </ul>

                {uno && <LineaDetenida />}

                <p
                    id="deposito-observado-texto"
                    className="escena-entra mt-4 text-sm leading-relaxed text-slate-600"
                    style={{ '--retraso': '0.85s' } as CSSProperties}
                >
                    Lo están <strong className="text-rio-profundo">revisando de nuevo</strong>. Si tiene dudas, acérquese a
                    Recaudaciones con su boleta. Cuando lo validen, su trámite queda aprobado solo.
                </p>

                <div className="escena-entra mt-5 flex flex-col gap-2" style={{ '--retraso': '1s' } as CSSProperties}>
                    <button
                        ref={boton}
                        type="button"
                        onClick={onCerrar}
                        className="rounded-full bg-rio px-5 py-3 text-base font-bold text-white shadow-md transition-colors hover:bg-rio-profundo focus-visible:ring-4 focus-visible:ring-rio-claro/60 focus-visible:outline-none"
                    >
                        Entendido
                    </button>
                    {!enCurso && (
                        <button type="button" onClick={verEnCurso} className="py-1.5 text-sm font-semibold text-slate-500 hover:text-rio">
                            Ver mis trámites en curso
                        </button>
                    )}
                </div>
            </div>
        </div>,
        document.body,
    );
}

/** La boleta, y una lupa que la recorre: «lo están revisando de nuevo». */
function BoletaEnRevision() {
    return (
        <svg viewBox="0 0 96 96" className="mx-auto size-24" aria-hidden>
            <circle cx="48" cy="48" r="44" className="fill-amber-50" />
            <path d="M31 17h27l11 11v51a3 3 0 0 1-3 3H31a3 3 0 0 1-3-3V20a3 3 0 0 1 3-3z" className="fill-white stroke-amber-300" strokeWidth="2" />
            <path d="M58 17v11h11" className="fill-amber-100 stroke-amber-300" strokeWidth="2" strokeLinejoin="round" />
            <rect x="35" y="35" width="24" height="3" rx="1.5" className="fill-slate-200" />
            <rect x="35" y="43" width="18" height="3" rx="1.5" className="fill-slate-200" />
            <rect x="35" y="51" width="22" height="3" rx="1.5" className="fill-slate-200" />
            <rect x="35" y="62" width="15" height="5" rx="2" className="fill-amber-400" />
            <g className="escena-lupa">
                <circle cx="60" cy="56" r="11" className="fill-white/70 stroke-amber-600" strokeWidth="4" />
                <path d="M68 64l9 9" className="stroke-amber-600" strokeWidth="5" strokeLinecap="round" />
            </g>
        </svg>
    );
}

/** La misma línea de «En curso», detenida en el pago: no avanzó, y tampoco retrocedió. */
function LineaDetenida() {
    return (
        <ol className="escena-entra mt-5 grid grid-cols-3" style={{ '--retraso': '0.7s' } as CSSProperties} aria-label="Avance del trámite">
            {PASOS.map((paso, i) => (
                <li key={paso} className="relative flex flex-col items-center">
                    {i > 0 && (
                        <span
                            className={cn('absolute top-3 right-1/2 h-1 w-full -translate-y-1/2 rounded-full', i === 1 ? 'bg-rio' : 'bg-slate-200')}
                            aria-hidden
                        />
                    )}
                    <span
                        className={cn(
                            'relative z-10 flex size-6 items-center justify-center rounded-full text-[11px] font-bold ring-2 ring-white',
                            i === 0 && 'bg-rio text-white',
                            i === 1 && 'bg-amber-500 text-white',
                            i === 2 && 'bg-slate-200 text-slate-500',
                        )}
                    >
                        {i === 0 ? <Check className="size-3.5 stroke-[3]" /> : i === 1 ? '!' : 3}
                        {i === 1 && <span className="absolute inset-0 animate-ping rounded-full bg-amber-400/50 motion-reduce:hidden" />}
                    </span>
                    <span
                        className={cn(
                            'mt-1 text-[11px] leading-tight font-semibold',
                            i === 1 ? 'font-extrabold text-amber-700' : i === 0 ? 'text-rio' : 'text-slate-400',
                        )}
                    >
                        {paso}
                    </span>
                </li>
            ))}
        </ol>
    );
}
