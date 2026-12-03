import { echo } from '@laravel/echo-react';
import { router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { hayReverb } from '@/lib/tiempo-real';
import type { PageProps } from '@/types';
import type { PapelPortal } from '@/types/portal';

/** Las pantallas que muestran trámites o recibos se recargan solas. Los formularios, nunca. */
const SE_RECARGAN = ['portal.inicio', 'portal.en-curso', 'portal.papeles', 'portal.pagos'];

/** Varias aprobaciones seguidas (el cron) se juntan en UNA recarga. */
const ESPERA_RECARGA_MS = 1_500;

/** Cuánto tiempo un papel recién aprobado brilla al aparecer en una lista (FilaPapel). */
const BRILLO_MS = 20_000;

/** La ventana del QR de ese trámite escucha este evento del navegador y se cierra sola. */
export const EVENTO_APROBADO = 'jichi:tramite-aprobado';

const recienAprobados = new Map<string, number>();

export function brillaPorAprobado(codigo: string | null): boolean {
    const cuando = codigo ? recienAprobados.get(codigo) : undefined;

    return cuando !== undefined && Date.now() - cuando < BRILLO_MS;
}

/**
 * «Su trámite fue aprobado», en el portal web: escucha por Reverb el canal de su cuenta, junta lo
 * aprobado para la escena del centro y recarga la pantalla si muestra trámites. Solo por Reverb,
 * sin consulta periódica (03/12/2026). Ver docs/modulos/TIEMPO-REAL.md.
 */
export function useAprobacionesPortal() {
    const cuenta = usePage<PageProps>().props.auth.user?.id ?? null;
    const [aprobados, setAprobados] = useState<PapelPortal[]>([]);

    useEffect(() => {
        if (!hayReverb || cuenta === null) return;

        let reloj: number | undefined;
        let debeRecargar = false;
        let tituloGuardado: string | null = null;

        // Con la pestaña oculta no se pide nada: queda anotado para cuando vuelva.
        const recargar = () => {
            if (document.hidden) {
                debeRecargar = true;

                return;
            }

            debeRecargar = false;
            router.reload();
        };
        const devolverTitulo = () => {
            if (tituloGuardado !== null) document.title = tituloGuardado;
            tituloGuardado = null;
        };
        const alVolver = () => {
            if (document.hidden) return;
            devolverTitulo();
            if (debeRecargar) recargar();
        };
        document.addEventListener('visibilitychange', alVolver);

        let dejarDeEscuchar: (() => void) | undefined;

        try {
            const instancia = echo();
            const canal = `portal.${cuenta}`;

            instancia.private(canal).listen('.tramite.aprobado', ({ papel }: { papel: PapelPortal }) => {
                if (papel.codigo) {
                    recienAprobados.set(papel.codigo, Date.now());
                    window.dispatchEvent(new CustomEvent(EVENTO_APROBADO, { detail: papel.codigo }));
                }

                setAprobados((lista) => [...lista.filter((p) => !papel.codigo || p.codigo !== papel.codigo), papel]);

                // En otra pestaña: se lo dice el título, y la escena lo espera a la vuelta.
                if (document.hidden && tituloGuardado === null) {
                    tituloGuardado = document.title;
                    document.title = `✓ ¡Aprobado! · ${tituloGuardado}`;
                }

                if (SE_RECARGAN.some((ruta) => route().current(ruta))) {
                    window.clearTimeout(reloj);
                    reloj = window.setTimeout(recargar, ESPERA_RECARGA_MS);
                }
            });

            dejarDeEscuchar = () => instancia.leave(canal);
        } catch {
            // Reverb mal configurado: el portal sigue andando, solo sin el aviso.
        }

        // Al cambiar de pantalla: una recarga pendiente era de la anterior, no de la nueva.
        return () => {
            window.clearTimeout(reloj);
            document.removeEventListener('visibilitychange', alVolver);
            devolverTitulo();
            dejarDeEscuchar?.();
        };
    }, [cuenta]);

    const cerrar = useCallback(() => setAprobados([]), []);

    return { aprobados, cerrar };
}
