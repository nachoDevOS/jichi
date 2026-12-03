import { router } from '@inertiajs/react';
import { BadgeCheck, X } from 'lucide-react';
import { toast } from 'sonner';

/** El Toaster propio de estos avisos, abajo a la derecha: los flash siguen arriba. */
export const TOASTER_APROBACIONES = 'aprobaciones';

export const DURACION_AVISO_MS = 15_000;

/**
 * La tarjeta del aviso de aprobación, compacta (escala del panel). Va con `toast.custom`;
 * la línea de abajo marca el tiempo que le queda (ver `.barra-tiempo-aviso` en app.css).
 */
export function AvisoAprobacion({
    idToast,
    titulo,
    detalle,
    url,
}: {
    idToast: string | number;
    titulo: string;
    detalle: string;
    url: string | null;
}) {
    const cerrar = () => toast.dismiss(idToast);

    return (
        <div
            role="status"
            className="relative w-[340px] max-w-[calc(100vw-2rem)] overflow-hidden rounded-lg border border-l-4 border-emerald-200 border-l-emerald-500 bg-white shadow-lg dark:border-emerald-800 dark:border-l-emerald-500 dark:bg-slate-900"
        >
            <div className="flex items-center gap-2.5 py-2 pr-2 pl-3">
                <span className="relative flex size-7 shrink-0 items-center justify-center">
                    <span className="absolute inset-0 rounded-full bg-emerald-400/40 motion-safe:animate-ping" />
                    <span className="relative flex size-7 items-center justify-center rounded-full bg-emerald-500 text-white">
                        <BadgeCheck className="size-4" />
                    </span>
                </span>

                <div className="min-w-0 flex-1">
                    <p className="truncate text-[13px] leading-tight font-semibold text-slate-900 dark:text-slate-50">{titulo}</p>
                    <p className="truncate text-xs text-slate-500 dark:text-slate-400" title={detalle}>
                        {detalle}
                    </p>
                </div>

                {url && (
                    <button
                        type="button"
                        onClick={() => {
                            cerrar();
                            router.visit(url);
                        }}
                        className="h-7 shrink-0 rounded-md bg-emerald-600 px-2.5 text-xs font-semibold text-white hover:bg-emerald-700"
                    >
                        Ver
                    </button>
                )}
                <button
                    type="button"
                    onClick={cerrar}
                    aria-label="Cerrar aviso"
                    className="shrink-0 rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200"
                >
                    <X className="size-3.5" />
                </button>
            </div>

            <div className="h-0.5 bg-emerald-100 dark:bg-emerald-950">
                <div
                    className="barra-tiempo-aviso h-full bg-emerald-500"
                    style={{ ['--duracion-aviso' as string]: `${DURACION_AVISO_MS}ms` }}
                />
            </div>
        </div>
    );
}
