// El código de un documento: 16 caracteres en grupos de cuatro, igual que va impreso: «EFGT-96R4-CJ42-AHYJ».
export const LARGO_CODIGO = 16;

/**
 * Deja solo letras y números, en mayúsculas, y pone el guion cada cuatro. Sirve también al pegar.
 * Si llega la dirección del QR (el lector la escribe como texto), se queda con el código del final.
 */
export function formatearCodigo(valor: string): string {
    const delQr = /[/=]/.test(valor) ? (valor.split(/[/=]/).pop() ?? '') : valor;
    const limpio = delQr
        .toUpperCase()
        .replace(/[^A-Z0-9]/g, '')
        .slice(0, LARGO_CODIGO);

    return limpio.match(/.{1,4}/g)?.join('-') ?? '';
}

/** Cuántos caracteres del código hay escritos, sin contar los guiones. */
export function caracteresDeCodigo(valor: string): number {
    return valor.replace(/-/g, '').length;
}
