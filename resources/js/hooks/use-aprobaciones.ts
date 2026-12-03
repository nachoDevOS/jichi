import { echo } from '@laravel/echo-react';
import { router, usePage } from '@inertiajs/react';
import { createElement, useEffect, useRef } from 'react';
import { toast } from 'sonner';
import { AvisoAprobacion as TarjetaAviso, DURACION_AVISO_MS, TOASTER_APROBACIONES, type TonoAviso } from '@/components/panel/layout/aviso-aprobacion';
import { usePermisos } from '@/hooks/use-permisos';
import { hayReverb } from '@/lib/tiempo-real';
import type { PageProps } from '@/types';

/**
 * Lo que manda Reverb (armado por Support/AvisoAprobacion): `TramiteAprobado` y, con la misma
 * forma, `DepositoObservado` (SIREB rechazó el depósito antes de aprobarlo, 03/12/2026).
 */
export interface TramiteAprobado {
    /** El id del RECIBO al aprobar; el del TRÁMITE en el depósito observado (no hay recibo). */
    id: number;
    titulo: string;
    detalle: string;
    /** aprovechamientos | carnets | faenas | guias: el módulo del trámite (y su permiso `.ver`). */
    modulo: string;
    /** La ficha del trámite, relativa: /panel/carnets/12. */
    ruta: string;
    aprobado_por: number | null;
    /** El titular, y la autorización y el carnet cuyas fichas muestran este trámite. */
    beneficiario_id: number | null;
    aprovechamiento_id: number | null;
    carnet_id: number | null;
}

type Criterio = (aviso: TramiteAprobado) => boolean;

/** Las pantallas abiertas que pidieron recargarse (useAlAprobar). En el panel hay una a la vez. */
const criterios = new Set<{ current: Criterio }>();

/** Varias aprobaciones seguidas (el cron) se juntan en UNA recarga. */
const ESPERA_RECARGA_MS = 2_000;

/**
 * Aviso flotante en todo el panel cuando un trámite queda aprobado (webhook, cron, botón o QR) o
 * SIREB rechaza su depósito (naranja), y recarga de la pantalla abierta si ese trámite le toca.
 * Solo por Reverb: sin consulta periódica, a pedido del responsable. Ver docs/modulos/TIEMPO-REAL.md.
 */
export function useAprobaciones() {
    const { puede } = usePermisos();
    const yo = usePage<PageProps>().props.auth.user?.id ?? null;
    // El efecto se arma una vez: lee lo último por referencia, sin volver a suscribirse.
    const puedeRef = useRef(puede);
    const yoRef = useRef(yo);
    puedeRef.current = puede;
    yoRef.current = yo;

    useEffect(() => {
        if (!hayReverb) return;

        let reloj: number | undefined;
        let debeRecargar = false;

        // Con la pestaña oculta no se pide nada: queda anotado para cuando vuelva.
        const recargar = () => {
            if (document.hidden) {
                debeRecargar = true;

                return;
            }

            debeRecargar = false;
            router.reload();
        };
        const alVolver = () => {
            if (!document.hidden && debeRecargar) recargar();
        };
        document.addEventListener('visibilitychange', alVolver);

        let dejarDeEscuchar: (() => void) | undefined;

        try {
            const instancia = echo();
            const alAvisar = (tono: TonoAviso) => (aviso: TramiteAprobado) => {
                // Lo que aprobó este mismo funcionario ya se lo dijo el mensaje del botón; la
                // recarga sí va, por sus otras pestañas.
                if (aviso.aprobado_por === null || aviso.aprobado_por !== yoRef.current) {
                    mostrar(aviso, puedeRef.current(`${aviso.modulo}.ver`) ? aviso.ruta : null, tono);
                }

                const leToca = aviso.ruta === window.location.pathname || [...criterios].some((c) => c.current(aviso));

                if (leToca) {
                    window.clearTimeout(reloj);
                    reloj = window.setTimeout(recargar, ESPERA_RECARGA_MS);
                }
            };

            instancia
                .private('panel')
                .listen('.tramite.aprobado', alAvisar('aprobado'))
                .listen('.deposito.observado', alAvisar('observado'));

            dejarDeEscuchar = () => instancia.leave('panel');
        } catch {
            // Reverb mal configurado: el panel sigue andando, solo sin el aviso.
        }

        // Al cambiar de pantalla: una recarga pendiente era de la anterior, no de la nueva.
        return () => {
            window.clearTimeout(reloj);
            document.removeEventListener('visibilitychange', alVolver);
            dejarDeEscuchar?.();
        };
    }, []);
}

/**
 * La pantalla se recarga sola (datos nuevos, mismo scroll y filtros) cuando se aprueba un trámite
 * que le toca. La ficha del propio trámite ya se recarga sin esto. Los formularios NO lo usan:
 * se borraría lo que el funcionario está cargando.
 */
export function useAlAprobar(criterio: Criterio) {
    const ref = useRef(criterio);
    ref.current = criterio;

    useEffect(() => {
        criterios.add(ref);

        return () => {
            criterios.delete(ref);
        };
    }, []);
}

function mostrar(aviso: TramiteAprobado, url: string | null, tono: TonoAviso) {
    toast.custom((idToast) => createElement(TarjetaAviso, { idToast, titulo: aviso.titulo, detalle: aviso.detalle, url, tono }), {
        // El id del depósito observado es el del trámite: va con su módulo para no chocar con un recibo.
        id: tono === 'aprobado' ? `aprobacion-${aviso.id}` : `observado-${aviso.modulo}-${aviso.id}`,
        toasterId: TOASTER_APROBACIONES,
        duration: DURACION_AVISO_MS,
    });
}
