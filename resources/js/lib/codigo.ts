// El código de un documento: 16 caracteres en grupos de cuatro, igual que va impreso: «EFGT-96R4-CJ42-AHYJ».
export const LARGO_CODIGO = 16;

/** En el QR con liquidación el último valor pertenece a SIREB. El trámite va en el camino. */
export function formatearCodigo(valor: string): string {
    const tramite = valor.match(/(?:^|\/)([a-z0-9]{16})\/verificar\/?(?:\?|$)/i)?.[1];
    const delQr = tramite ?? valor.split(/[/=]/).pop() ?? '';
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
