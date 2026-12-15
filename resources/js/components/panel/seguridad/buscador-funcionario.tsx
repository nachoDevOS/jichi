import { X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { SelectorConBusqueda } from '@/components/panel/comunes/selector-con-busqueda';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Campo } from '@/components/ui/campo';
import { Input } from '@/components/ui/input';

interface Funcionario {
    id: number;
    nombre: string;
    ci: string;
    cargo: string | null;
    direccion: string | null;
    vigente: boolean | null;
}

function Contrato({ persona }: { persona: Funcionario }) {
    if (persona.vigente === null) return <Badge color="slate">Contrato: sin dato</Badge>;
    if (!persona.vigente) return <Badge color="slate">Sin contrato vigente</Badge>;

    return (
        <Badge color="emerald" className="max-w-full rounded-md wrap-anywhere">
            Contrato vigente
            {persona.cargo && ` · ${persona.cargo}`}
            {persona.direccion && ` (${persona.direccion})`}
        </Badge>
    );
}

function identificacion(persona: Funcionario) {
    return `${persona.nombre} · CI ${persona.ci}`;
}

export function BuscadorFuncionario({
    idIbare,
    alCambiar,
    error,
}: {
    idIbare: string;
    alCambiar: (id: string, nombre?: string) => void;
    error?: string;
}) {
    const [texto, setTexto] = useState('');
    const [personas, setPersonas] = useState<Funcionario[] | null>(null);
    const [elegida, setElegida] = useState<Funcionario | null>(null);
    const [aviso, setAviso] = useState('');
    const termino = texto.trim();

    function alEscribir(valor: string) {
        if (valor.trim() !== termino) {
            setPersonas(null);
            setAviso('');
        }
        setTexto(valor);
    }

    useEffect(() => {
        if (termino.length < 2) return;

        const peticion = new AbortController();
        const reloj = setTimeout(async () => {
            const fallo = 'No se pudo consultar MAMORE.';
            try {
                const respuesta = await fetch(route('usuarios.buscar-funcionario', { q: termino }), {
                    headers: { Accept: 'application/json' },
                    signal: peticion.signal,
                });
                const datos = await respuesta.json();
                if (peticion.signal.aborted) return;

                if (respuesta.ok && Array.isArray(datos)) {
                    setPersonas(datos);
                } else {
                    setAviso(respuesta.status === 503 && datos?.message ? datos.message : fallo);
                }
            } catch {
                if (!peticion.signal.aborted) setAviso(fallo);
            }
        }, 300);

        // Una respuesta lenta no debe reemplazar la lista de una búsqueda más reciente.
        return () => {
            clearTimeout(reloj);
            peticion.abort();
        };
    }, [termino]);

    function elegir(id: number) {
        const persona = personas?.find((p) => p.id === id);
        if (!persona) return;
        setElegida(persona);
        alCambiar(String(id), persona.nombre);
        alEscribir('');
    }

    function cambiarId(id: string) {
        setElegida(null);
        alCambiar(id);
    }

    let estado = '';
    if (termino.length === 1) estado = 'Escriba al menos dos caracteres.';
    if (termino.length >= 2 && !aviso) {
        estado = personas ? 'No se encontraron personas.' : 'Buscando en MAMORE…';
    }

    return (
        <Campo etiqueta="Funcionario de MAMORE" htmlFor="buscar-funcionario" obligatorio error={error} className="min-w-0 sm:col-span-2">
            <SelectorConBusqueda
                id="buscar-funcionario"
                remota={{ texto, alEscribir }}
                opciones={(personas ?? []).map((p) => ({
                    value: p.id,
                    label: identificacion(p),
                    detalle: <Contrato persona={p} />,
                }))}
                valor={idIbare ? Number(idIbare) : null}
                onCambiar={elegir}
                placeholder="Buscar por nombre o cédula…"
                sinResultados={estado}
                invalido={Boolean(error) && !aviso}
            />

            {idIbare && (elegida || !aviso) && (
                <div className="flex items-center gap-2 rounded-md border border-border bg-secondary/40 px-3 py-2 text-[13px]">
                    <div className="min-w-0 flex-1 space-y-1 wrap-anywhere">
                        {elegida && <p className="font-medium">{identificacion(elegida)}</p>}
                        {elegida && <Contrato persona={elegida} />}
                        <p className="text-xs text-muted-foreground">Id de Ibare: {idIbare}</p>
                    </div>
                    <Button type="button" variant="ghost" onClick={() => cambiarId('')}>
                        <X /> Quitar
                    </Button>
                </div>
            )}

            {aviso && (
                <>
                    <p role="alert" className="text-[13px] text-amber-800 dark:text-amber-300">
                        {aviso} Puede ingresar el id de Ibare a mano.
                    </p>
                    <Campo etiqueta="Id de Ibare" htmlFor="mamore_id" obligatorio>
                        <Input
                            id="mamore_id"
                            inputMode="numeric"
                            autoComplete="off"
                            value={idIbare}
                            onChange={(e) => cambiarId(e.target.value)}
                            aria-invalid={Boolean(error)}
                            maxLength={50}
                            placeholder="1002"
                        />
                    </Campo>
                </>
            )}
        </Campo>
    );
}
