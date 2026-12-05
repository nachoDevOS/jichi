import { Search, UserRoundX, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Retrato } from '@/components/comunes/retrato';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { caracteresDeCodigo, formatearCodigo, LARGO_CODIGO } from '@/lib/codigo';
import { cn } from '@/lib/utils';
import type { BeneficiarioSugerido } from '@/types/beneficiarios';

/**
 *  Autocompletado de beneficiarios
 */
export function BuscadorBeneficiario({
    seleccionado,
    onSeleccionar,
    error,
    /** Texto de ayuda bajo la caja, para explicar qué se ofrece en cada módulo. */
    ayuda,
    /** Acepta además el código de verificación de una autorización (o la URL de su QR). */
    porCodigoDeAutorizacion = false,
    /** SOLO el código de una autorización: no busca por nombre y, si lo encuentra, lo elige solo. */
    soloCodigoDeAutorizacion = false,
    placeholder = 'Buscar por cédula o nombre…',
}: {
    seleccionado: BeneficiarioSugerido | null;
    onSeleccionar: (beneficiario: BeneficiarioSugerido | null) => void;
    error?: string;
    ayuda?: string;
    porCodigoDeAutorizacion?: boolean;
    soloCodigoDeAutorizacion?: boolean;
    placeholder?: string;
}) {
    const [termino, setTermino] = useState('');
    const [resultados, setResultados] = useState<BeneficiarioSugerido[]>([]);
    const [buscando, setBuscando] = useState(false);
    const [buscado, setBuscado] = useState(false);

    // Guarda la petición en vuelo para poder cortarla en el próximo tecleo.
    const peticion = useRef<AbortController | null>(null);

    useEffect(() => {
        // Con menos de tres caracteres el servidor devuelve vacío igual (ver
        // BeneficiarioController::buscar), así que ni siquiera se sale a pedir:
        // sería un viaje garantizado a la nada.
        // Por código se pide recién con los 16 caracteres: uno incompleto no encuentra nada.
        const corto = soloCodigoDeAutorizacion ? caracteresDeCodigo(termino) < LARGO_CODIGO : termino.trim().length < 3;

        if (corto) {
            setResultados([]);
            setBuscado(false);

            return;
        }

        const reloj = setTimeout(() => {
            peticion.current?.abort();
            peticion.current = new AbortController();
            setBuscando(true);

            const filtro = soloCodigoDeAutorizacion
                ? { solo_codigo: 1 }
                : porCodigoDeAutorizacion
                  ? { autorizacion: 1 }
                  : {};

            fetch(route('beneficiarios.buscar', { q: termino, ...filtro }), {
                headers: { Accept: 'application/json' },
                signal: peticion.current.signal,
            })
                .then((r) => r.json())
                .then((datos: BeneficiarioSugerido[]) => {
                    // Un código es de una sola autorización: no hay nada que elegir.
                    if (soloCodigoDeAutorizacion && datos.length === 1) {
                        setTermino('');
                        onSeleccionar(datos[0]);

                        return;
                    }

                    setResultados(datos);
                    setBuscado(true);
                })
                // Una petición cortada a propósito no es un error que mostrar:
                // significa que el operador siguió escribiendo.
                .catch(() => undefined)
                .finally(() => setBuscando(false));
        }, 300);

        // Se limpia el reloj en cada tecleo: es lo que hace que solo la última
        // pausa dispare la búsqueda.
        return () => clearTimeout(reloj);
    }, [termino, porCodigoDeAutorizacion, soloCodigoDeAutorizacion]); // eslint-disable-line react-hooks/exhaustive-deps

    // --- Con la persona ya elegida, la caja se reemplaza por su ficha.
    if (seleccionado) {
        return (
            <div className="flex items-center gap-3 rounded-md border border-border bg-secondary/40 p-3">
                <Retrato url={seleccionado.foto_url} nombre={seleccionado.nombreCompleto} />

                <div className="min-w-0 flex-1">
                    <p className="truncate font-medium">{seleccionado.nombreCompleto}</p>
                    <p className="font-mono text-xs text-muted-foreground">
                        {seleccionado.documento_identidad}
                    </p>
                </div>

                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={() => {
                        onSeleccionar(null);
                        setTermino('');
                        setResultados([]);
                        setBuscado(false);
                    }}
                    aria-label="Elegir otra persona"
                >
                    <X className="size-4" />
                </Button>
            </div>
        );
    }

    return (
        <div className="space-y-2">
            <div className="relative">
                <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />

                <Input
                    value={termino}
                    onChange={(e) =>
                        setTermino(soloCodigoDeAutorizacion ? formatearCodigo(e.target.value) : e.target.value)
                    }
                    placeholder={placeholder}
                    aria-invalid={Boolean(error)}
                    // font-mono: no se confunden 0 con O; los guiones van solos cada cuatro, como en el papel.
                    className={cn('pl-9', soloCodigoDeAutorizacion && 'font-mono tracking-wider uppercase')}
                    // No es `type="search"`: el aspa que agregan algunos
                    // navegadores borra el texto sin avisarle a React, y la lista
                    // se queda con los resultados del término anterior.
                    autoComplete="off"
                />
            </div>

            {ayuda && <p className="text-xs text-muted-foreground">{ayuda}</p>}
            {error && <p className="text-sm text-destructive">{error}</p>}

            {soloCodigoDeAutorizacion
                ? termino !== '' &&
                  caracteresDeCodigo(termino) < LARGO_CODIGO && (
                      <p className="text-xs text-muted-foreground">
                          El código tiene {LARGO_CODIGO} caracteres: faltan {LARGO_CODIGO - caracteresDeCodigo(termino)}.
                      </p>
                  )
                : termino.trim().length > 0 &&
                  termino.trim().length < 3 && (
                      <p className="text-xs text-muted-foreground">Escriba al menos tres caracteres.</p>
                  )}

            {buscando && <p className="text-xs text-muted-foreground">Buscando…</p>}

            {/*
                «No encontré nada» solo después de haber buscado de verdad: sin
                `buscado`, el cartel aparecería mientras la primera petición
                todavía está en vuelo y diría que no existe alguien que sí está.
            */}
            {buscado && !buscando && resultados.length === 0 && (
                <div className="flex items-center gap-2 rounded-md border border-dashed border-border p-3 text-sm text-muted-foreground">
                    <UserRoundX className="size-4 shrink-0" />
                    {soloCodigoDeAutorizacion
                        ? `Ninguna autorización tiene el código «${termino}». Revise que esté completo.`
                        : `Nadie coincide con «${termino}». Si es la primera vez que viene, hay que registrarlo en el padrón antes.`}
                </div>
            )}

            {resultados.length > 0 && (
                <ul className="divide-y divide-border overflow-hidden rounded-md border border-border">
                    {resultados.map((b) => (
                        <li key={b.id}>
                            <button
                                type="button"
                                onClick={() => onSeleccionar(b)}
                                className="flex w-full items-center gap-3 p-2.5 text-left transition-colors hover:bg-secondary"
                            >
                                <Retrato url={b.foto_url} nombre={b.nombreCompleto} className="size-8" />

                                <span className="min-w-0 flex-1">
                                    <span className="block truncate text-sm font-medium">
                                        {b.nombreCompleto}
                                    </span>
                                    <span className="block font-mono text-xs text-muted-foreground">
                                        {b.documento_identidad}
                                    </span>
                                </span>

                                {/*
                                    Cuántas credenciales vigentes tiene. Es el dato
                                    que evita el viaje en falso: quien no tiene
                                    ninguna no puede sacar faenas ni guías, y se ve
                                    antes de elegirlo.
                                */}
                                {b.carnets_vigentes.length > 0 && (
                                    <span className="shrink-0 text-xs text-muted-foreground">
                                        {b.carnets_vigentes.length} carnet(s)
                                    </span>
                                )}
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
