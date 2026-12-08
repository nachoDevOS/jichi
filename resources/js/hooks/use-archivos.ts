import { usePage } from '@inertiajs/react';
import type { PageProps } from '@/types';

/** Otros formatos que los del sistema: el comprobante de SIREB no acepta WEBP. */
export interface TiposArchivo {
    /** Separados por coma, como el atributo `accept`. */
    mimes: string;
    mensaje: string;
}

/**
 *  El límite de los archivos, uno solo para todo el sistema
 */
export function useArchivos() {
    const { archivos } = usePage<PageProps>().props;

    /*
     * Los KB de Laravel son de 1024 bytes, igual que los que cuenta el
     * navegador en `archivo.size`. Por eso la conversión es exacta y un archivo
     * que pasa acá pasa también en el servidor, sin casos de borde en el límite.
     */
    const maxBytes = archivos.max_kb * 1024;
    const maxMb = enMb(archivos.max_kb);

    /** El texto de ayuda que va debajo del campo, ya armado. */
    const ayudaPeso = `hasta ${maxMb} MB`;

    /**
     * Devuelve el mensaje de error, o NULL si el archivo sirve.
     */
    function validar(archivo: File, opciones?: { soloImagen?: boolean; tipos?: TiposArchivo; maxKb?: number }): string | null {
        const permitidos = (
            opciones?.tipos?.mimes ?? (opciones?.soloImagen ? archivos.mimes_imagen : archivos.mimes)
        ).split(',');

        if (!permitidos.includes(archivo.type)) {
            if (opciones?.tipos) return opciones.tipos.mensaje;

            return opciones?.soloImagen
                ? 'La fotografía tiene que ser JPG, PNG o WEBP.'
                : 'El archivo tiene que ser PDF, JPG, PNG o WEBP.';
        }

        const tope = opciones?.maxKb ?? archivos.max_kb;

        if (archivo.size > tope * 1024) {
            // Se dice cuánto pesa el que eligió, no solo cuál es el tope: así
            // el operador sabe si le falta poco —y conviene volver a escanear
            // en menor calidad— o si se equivocó de archivo.
            const pesa = Math.round((archivo.size / 1024 / 1024) * 10) / 10;

            return `El archivo pesa ${pesa} MB y el máximo es ${enMb(tope)} MB.`;
        }

        return null;
    }

    return {
        maxKb: archivos.max_kb,
        maxBytes,
        maxMb,
        ayudaPeso,
        /** Para el atributo `accept` del <input type="file">. */
        acepta: archivos.mimes,
        aceptaImagen: archivos.mimes_imagen,
        /** El comprobante del pago manual a SIREB: su peso, de config/pescador.php. */
        comprobantePago: { maxKb: archivos.comprobante_pago_max_kb, maxMb: enMb(archivos.comprobante_pago_max_kb) },
        validar,
    };
}

function enMb(kb: number): number {
    return Math.round((kb / 1024) * 10) / 10;
}
