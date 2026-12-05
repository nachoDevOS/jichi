import { Check, ChevronDown, Search } from 'lucide-react';
import { useEffect, useLayoutEffect, useMemo, useRef, useState, type CSSProperties, type KeyboardEvent } from 'react';
import { createPortal } from 'react-dom';
import { cn } from '@/lib/utils';

export interface OpcionSelector {
    value: number;
    label: string;
}

/** Sin tildes y en minúscula: «balsa» encuentra «Balsá» y al revés. */
function normalizar(texto: string): string {
    return texto.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
}

/** Alto del buscador más los bordes: lo que ocupa el panel además de la lista. */
const ALTO_BUSCADOR = 42;
const ALTO_LISTA = 240;

/**
 * Lista desplegable con buscador, como un select2: se escribe para filtrar y se
 * elige con el mouse o con las flechas y Enter. Solo deja elegir lo que viene en `opciones`.
 */
export function SelectorConBusqueda({
    id,
    opciones,
    valor,
    onCambiar,
    placeholder = 'Elegir…',
    sinResultados = 'Ninguna opción coincide.',
    invalido = false,
    className,
}: {
    id?: string;
    opciones: OpcionSelector[];
    valor: number | null;
    onCambiar: (valor: number) => void;
    placeholder?: string;
    sinResultados?: string;
    invalido?: boolean;
    className?: string;
}) {
    const [abierto, setAbierto] = useState(false);
    const [filtro, setFiltro] = useState('');
    const [resaltado, setResaltado] = useState(0);
    const contenedor = useRef<HTMLDivElement>(null);
    const boton = useRef<HTMLButtonElement>(null);
    const lista = useRef<HTMLUListElement>(null);
    const panel = useRef<HTMLDivElement>(null);
    const buscador = useRef<HTMLInputElement>(null);
    const [posicion, setPosicion] = useState<{ estilo: CSSProperties; altoLista: number } | null>(null);

    const elegida = opciones.find((o) => o.value === valor) ?? null;
    const visibles = useMemo(
        () => opciones.filter((o) => normalizar(o.label).includes(normalizar(filtro.trim()))),
        [opciones, filtro],
    );

    // Un clic afuera lo cierra, como un <select>.
    useEffect(() => {
        if (!abierto) return;

        const alClic = (e: MouseEvent) => {
            const t = e.target as Node;
            if (!contenedor.current?.contains(t) && !panel.current?.contains(t)) setAbierto(false);
        };

        document.addEventListener('mousedown', alClic);
        return () => document.removeEventListener('mousedown', alClic);
    }, [abierto]);

    // El panel flota sobre la página (portal, `fixed`): una tarjeta no lo recorta y abrirlo
    // cerca del borde no arrastra la página. Si abajo no entra, se abre hacia arriba.
    useLayoutEffect(() => {
        if (!abierto) return;

        const ubicar = () => {
            const r = boton.current?.getBoundingClientRect();
            if (!r) return;

            const abajo = window.innerHeight - r.bottom - 8;
            const arriba = r.top - 8;
            const haciaArriba = abajo < ALTO_BUSCADOR + 160 && arriba > abajo;
            const lugar = haciaArriba ? arriba : abajo;

            setPosicion({
                estilo: haciaArriba
                    ? { position: 'fixed', left: r.left, width: r.width, bottom: window.innerHeight - r.top + 4 }
                    : { position: 'fixed', left: r.left, width: r.width, top: r.bottom + 4 },
                altoLista: Math.max(96, Math.min(ALTO_LISTA, lugar - ALTO_BUSCADOR)),
            });
        };

        ubicar();
        window.addEventListener('scroll', ubicar, true);
        window.addEventListener('resize', ubicar);

        return () => {
            window.removeEventListener('scroll', ubicar, true);
            window.removeEventListener('resize', ubicar);
        };
    }, [abierto]);

    // Al buscador recién cuando el panel ya está ubicado: sin preventScroll, el foco arrastraba la página.
    const ubicado = posicion !== null;
    useEffect(() => {
        if (abierto && ubicado) buscador.current?.focus({ preventScroll: true });
    }, [abierto, ubicado]);

    useEffect(() => {
        lista.current?.children[resaltado]?.scrollIntoView({ block: 'nearest' });
    }, [resaltado]);

    function abrir() {
        setFiltro('');
        // Abre parado en lo que ya estaba elegido.
        setResaltado(Math.max(0, opciones.findIndex((o) => o.value === valor)));
        setAbierto(true);
    }

    function elegir(opcion: OpcionSelector) {
        onCambiar(opcion.value);
        setAbierto(false);
        boton.current?.focus();
    }

    function alTeclear(e: KeyboardEvent<HTMLInputElement>) {
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            setResaltado((i) => Math.min(i + 1, visibles.length - 1));
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            setResaltado((i) => Math.max(i - 1, 0));
        } else if (e.key === 'Enter') {
            // Sin esto, Enter enviaría el formulario que lo contiene.
            e.preventDefault();
            const opcion = visibles[resaltado];
            if (opcion) elegir(opcion);
        } else if (e.key === 'Escape') {
            e.preventDefault();
            setAbierto(false);
            boton.current?.focus();
        }
    }

    return (
        <div ref={contenedor} className={cn('relative', className)}>
            <button
                ref={boton}
                id={id}
                type="button"
                aria-haspopup="listbox"
                aria-expanded={abierto}
                aria-invalid={invalido || undefined}
                onClick={() => (abierto ? setAbierto(false) : abrir())}
                onKeyDown={(e) => {
                    if (e.key === 'ArrowDown' && !abierto) {
                        e.preventDefault();
                        abrir();
                    }
                }}
                className={cn(
                    'flex h-8 w-full items-center justify-between gap-2 rounded-md border border-input bg-card px-2.5 py-1 text-left text-[13px] shadow-xs transition-colors',
                    'focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring',
                    'aria-invalid:border-destructive aria-invalid:outline-destructive',
                )}
            >
                <span className={cn('truncate', !elegida && 'text-muted-foreground')}>
                    {elegida?.label ?? placeholder}
                </span>
                <ChevronDown className={cn('size-3.5 shrink-0 text-muted-foreground transition-transform', abierto && 'rotate-180')} />
            </button>

            {abierto &&
                posicion &&
                createPortal(
                    <div
                        ref={panel}
                        style={posicion.estilo}
                        className="z-50 overflow-hidden rounded-md border border-border bg-card shadow-lg"
                    >
                        <div className="relative border-b border-border">
                            <Search className="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" />
                            <input
                                ref={buscador}
                                value={filtro}
                                onChange={(e) => {
                                    setFiltro(e.target.value);
                                    setResaltado(0);
                                }}
                                onKeyDown={alTeclear}
                                placeholder="Buscar…"
                                aria-label="Buscar"
                                className="h-8 w-full bg-transparent pr-2.5 pl-8 text-[13px] outline-none"
                            />
                        </div>

                        {visibles.length === 0 ? (
                            <p className="px-3 py-2 text-[13px] text-muted-foreground">{sinResultados}</p>
                        ) : (
                            <ul ref={lista} role="listbox" style={{ maxHeight: posicion.altoLista }} className="overflow-y-auto py-1">
                                {visibles.map((o, i) => (
                                    <li
                                        key={o.value}
                                        role="option"
                                        aria-selected={o.value === valor}
                                        // mousedown y no click: el clic afuera ya escucha mousedown.
                                        onMouseDown={(e) => {
                                            e.preventDefault();
                                            elegir(o);
                                        }}
                                        onMouseEnter={() => setResaltado(i)}
                                        className={cn(
                                            'flex cursor-pointer items-center justify-between gap-2 px-3 py-1.5 text-[13px]',
                                            i === resaltado && 'bg-secondary',
                                            o.value === valor && 'font-medium text-primary',
                                        )}
                                    >
                                        <span className="truncate">{o.label}</span>
                                        {o.value === valor && <Check className="size-3.5 shrink-0" />}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>,
                document.body,
            )}
        </div>
    );
}
