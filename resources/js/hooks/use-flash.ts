import { usePage } from '@inertiajs/react';
import { createElement, Fragment, useEffect, type CSSProperties } from 'react';
import { toast } from 'sonner';
import type { PageProps } from '@/types';

/** Cuánto dura cada mensaje. El error y el aviso traen el motivo, que es largo: 4 s no alcanzan. */
const DURACION_MS = { exito: 4_000, info: 4_000, error: 10_000, aviso: 10_000 } as const;

/**
 * El texto con la barra delgada que marca el tiempo que le queda (`.barra-tiempo-toast` en
 * app.css). Va DENTRO del mensaje porque sonner ya usa el ::after y la animación del toast.
 */
function conBarra(texto: string, ms: number) {
    return createElement(
        Fragment,
        null,
        texto,
        createElement('span', {
            'aria-hidden': true,
            className: 'barra-tiempo-toast',
            style: { '--duracion-toast': `${ms}ms` } as CSSProperties,
        }),
    );
}

/**
 * Convierte los mensajes flash de Laravel en toasts. Se monta una sola vez
 * en el layout; cada visita de Inertia trae un objeto flash nuevo.
 */
export function useFlash() {
    const { flash } = usePage<PageProps>().props;

    useEffect(() => {
        if (flash?.exito) toast.success(conBarra(flash.exito, DURACION_MS.exito), { duration: DURACION_MS.exito });
        if (flash?.error) toast.error(conBarra(flash.error, DURACION_MS.error), { duration: DURACION_MS.error });
        if (flash?.info) toast.info(conBarra(flash.info, DURACION_MS.info), { duration: DURACION_MS.info });
        if (flash?.aviso) toast.warning(conBarra(flash.aviso, DURACION_MS.aviso), { duration: DURACION_MS.aviso });
    }, [flash]);
}
