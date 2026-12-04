import { Head, Link, router } from '@inertiajs/react';
import { Pencil, Plus, Search, Ship, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button, buttonVariants } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { ConfirmarAccion } from '@/components/ui/confirmar-accion';
import { EstadoVacio } from '@/components/ui/estado-vacio';
import { Input } from '@/components/ui/input';
import { Paginacion } from '@/components/ui/paginacion';
import { Select } from '@/components/ui/select';
import { usePermisos } from '@/hooks/use-permisos';
import LayoutPanel from '@/layouts/layout-panel';
import { cn, fechaHora } from '@/lib/utils';
import type { Paginado } from '@/types';
import type { TipoEmbarcacionFila } from '@/types/catalogos';

/**
 *  Catálogo de tipos de embarcación — lo que ventanilla elige en la autorización
 */
export default function CatalogoTiposEmbarcacion({
    tipos,
    filtros,
    opcionesPorPagina,
}: {
    tipos: Paginado<TipoEmbarcacionFila>;
    filtros: { buscar: string | null; estado: string | null; por_pagina: number };
    opcionesPorPagina: number[];
}) {
    const { puede } = usePermisos();
    const [buscar, setBuscar] = useState(filtros.buscar ?? '');
    const [eliminando, setEliminando] = useState<TipoEmbarcacionFila | null>(null);
    const [procesando, setProcesando] = useState(false);

    function filtrar(valores: Record<string, string | number | null> = {}) {
        router.get(route('tipos-embarcacion.index'), { buscar, estado: filtros.estado, ...valores }, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    return (
        <LayoutPanel
            titulo="Tipos de embarcación"
            descripcion="Lo que ventanilla elige en la autorización de pesca. Se imprime en el papel."
            acciones={
                puede('tipos_embarcacion.crear') && (
                    <Link href={route('tipos-embarcacion.create')} className={cn(buttonVariants())}>
                        <Plus className="size-4" />
                        Nuevo tipo
                    </Link>
                )
            }
        >
            <Head title="Tipos de embarcación" />

            {/* min-w-0: sin él la tarjeta se estira al ancho de la tabla en el celular. */}
            <Card className="min-w-0">
                <CardHeader>
                    <CardTitle>Registrados</CardTitle>
                </CardHeader>

                <CardContent className="space-y-4 p-0">
                    <div className="grid grid-cols-1 gap-3 border-y border-border p-4 sm:grid-cols-12 sm:items-end">
                        <label className="flex items-center gap-2 text-sm text-muted-foreground sm:col-span-4">
                            Mostrar
                            <Select
                                className="w-auto"
                                value={filtros.por_pagina}
                                onChange={(e) => filtrar({ por_pagina: Number(e.target.value) })}
                                aria-label="Registros por página"
                            >
                                {opcionesPorPagina.map((n) => (
                                    <option key={n} value={n}>
                                        {n}
                                    </option>
                                ))}
                            </Select>
                            registros
                        </label>

                        <div className="flex flex-wrap items-center justify-end gap-2 sm:col-span-8">
                            <Select
                                className="w-auto min-w-36"
                                value={filtros.estado ?? ''}
                                onChange={(e) => filtrar({ estado: e.target.value || null })}
                                aria-label="Filtrar por estado"
                            >
                                <option value="">Todos los estados</option>
                                <option value="activo">Activos</option>
                                <option value="inactivo">Inactivos</option>
                            </Select>

                            <form
                                className="relative min-w-48 flex-1 sm:max-w-sm"
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    filtrar();
                                }}
                            >
                                <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    className="pl-9"
                                    placeholder="Buscar…"
                                    value={buscar}
                                    onChange={(e) => setBuscar(e.target.value)}
                                    aria-label="Buscar por nombre"
                                />
                            </form>
                        </div>
                    </div>

                    {tipos.data.length === 0 ? (
                        <EstadoVacio
                            icono={Ship}
                            titulo="Sin tipos de embarcación"
                            descripcion={
                                filtros.buscar
                                    ? 'Ninguno coincide con la búsqueda.'
                                    : 'Registre al menos uno: sin tipos no se puede registrar una autorización.'
                            }
                        />
                    ) : (
                        <>
                            <div className="overflow-x-auto">
                                <table className="w-full text-[13px]">
                                    <thead className="border-y border-border text-left text-xs tracking-wide text-muted-foreground uppercase">
                                        <tr>
                                            <th className="px-3 py-2 font-medium">ID</th>
                                            <th className="px-3 py-2 font-medium">Tipo</th>
                                            <th className="px-3 py-2 font-medium">Estado</th>
                                            <th className="px-3 py-2 text-right font-medium">En uso</th>
                                            <th className="px-3 py-2 font-medium">Registrado por</th>
                                            <th className="px-3 py-2" />
                                        </tr>
                                    </thead>

                                    <tbody className="divide-y divide-border">
                                        {tipos.data.map((t) => (
                                            <tr key={t.id} className="hover:bg-secondary/50">
                                                <td className="px-3 py-2 text-muted-foreground tabular-nums">{t.id}</td>
                                                <td className="px-3 py-2 font-medium">{t.nombre}</td>
                                                <td className="px-3 py-2">
                                                    <Badge color={t.activo ? 'emerald' : 'slate'}>
                                                        {t.activo ? 'Activo' : 'Inactivo'}
                                                    </Badge>
                                                </td>
                                                {/* El conteo explica por qué uno no se puede eliminar. */}
                                                <td className="px-3 py-2 text-right text-muted-foreground tabular-nums">
                                                    {t.aprovechamientos_count === 0 ? (
                                                        <span className="opacity-60">—</span>
                                                    ) : (
                                                        `${t.aprovechamientos_count} autorización(es)`
                                                    )}
                                                </td>
                                                <td className="px-3 py-2">
                                                    <p>{t.registrado_por ?? '—'}</p>
                                                    <p className="text-xs text-muted-foreground">{fechaHora(t.creado)}</p>
                                                </td>
                                                <td className="px-3 py-2">
                                                    <div className="flex justify-end gap-2">
                                                        {puede('tipos_embarcacion.editar') && (
                                                            <Link
                                                                href={route('tipos-embarcacion.edit', t.id)}
                                                                title="Editar"
                                                                className={cn(buttonVariants({ variant: 'editar', size: 'sm' }))}
                                                            >
                                                                <Pencil className="size-4" />
                                                            </Link>
                                                        )}
                                                        {puede('tipos_embarcacion.eliminar') && t.aprovechamientos_count === 0 && (
                                                            <Button
                                                                variant="eliminar"
                                                                size="sm"
                                                                title="Eliminar"
                                                                onClick={() => setEliminando(t)}
                                                            >
                                                                <Trash2 className="size-4" />
                                                            </Button>
                                                        )}
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            <Paginacion paginado={tipos} />
                        </>
                    )}
                </CardContent>
            </Card>

            <ConfirmarAccion
                abierto={eliminando !== null}
                titulo={`Eliminar «${eliminando?.nombre ?? ''}»`}
                descripcion="Deja de aparecer en el catálogo. Queda registrado quién lo eliminó."
                textoConfirmar="Eliminar"
                procesando={procesando}
                onCancelar={() => setEliminando(null)}
                onConfirmar={() =>
                    eliminando &&
                    router.delete(route('tipos-embarcacion.destroy', eliminando.id), {
                        preserveScroll: true,
                        onStart: () => setProcesando(true),
                        onFinish: () => {
                            setProcesando(false);
                            setEliminando(null);
                        },
                    })
                }
            />
        </LayoutPanel>
    );
}
