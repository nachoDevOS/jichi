import { Head } from '@inertiajs/react';
import { RefreshCw } from 'lucide-react';
import { FilaTramite } from '@/components/portal/fila-tramite';
import { Vacio } from '@/components/portal/piezas';
import LayoutPortal from '@/layouts/layout-portal';
import { hayReverb } from '@/lib/tiempo-real';
import type { PapelPortal } from '@/types/portal';

/**
 * Sus trámites abiertos —todos esperan el pago en SIREB—, cada uno con su línea
 * de avance, qué le falta y el código con el que se paga. Al aprobarse uno, Reverb
 * lo avisa y la lista se recarga sola (useAprobacionesPortal, en el layout).
 */
export default function EnCurso({ tramites }: { tramites: PapelPortal[] }) {
    return (
        <LayoutPortal
            titulo="En curso"
            bajada={
                tramites.length === 0
                    ? 'Sin trámites abiertos'
                    : `${tramites.length} ${tramites.length === 1 ? 'trámite abierto' : 'trámites abiertos'}`
            }
        >
            <Head title="Trámites en curso" />

            {/* Solo si es verdad: sin Reverb compilado, la lista no se entera sola. */}
            {hayReverb && (
                <p className="mb-4 flex items-center gap-2 text-sm text-slate-500">
                    <RefreshCw className="size-4 text-rio" />
                    Esta página se actualiza sola: no hace falta recargarla.
                </p>
            )}

            {tramites.length === 0 ? (
                <Vacio>No tiene trámites en curso. Todo lo que tramitó ya está resuelto.</Vacio>
            ) : (
                <ul className="space-y-2.5">
                    {tramites.map((t, i) => (
                        <FilaTramite key={`${t.clase}-${t.codigo ?? i}`} tramite={t} />
                    ))}
                </ul>
            )}
        </LayoutPortal>
    );
}
