import { Head, Link, router } from '@inertiajs/react';
import { MapPin, Pencil, Plus, Search, Trash2 } from 'lucide-react';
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
import type { CatalogoTerritorioMeta, FilaTerritorio, OpcionTerritorio } from '@/types/territorio';

/**
 *  Territorio — el listado de provincias, municipios y localidades (una pantalla para los tres)
 */
export default function ListadoTerritorio({
    catalogo,
    filas,
    filtros,
    opcionesPorPagina,
    padres,
}: {
    catalogo: CatalogoTerritorioMeta;
    filas: Paginado<FilaTerritorio>;
    filtros: { buscar: string | null; estado: string | null; padre: number | null; por_pagina: number };
    opcionesPorPagina: number[];
    /** Para filtrar por departamento, provincia o municipio. */
    padres: OpcionTerritorio[];
}) {
    const { puede } = usePermisos();
    const [buscar, setBuscar] = useState(filtros.buscar ?? '');
    const [eliminando, setEliminando] = useState<FilaTerritorio | null>(null);
    const [procesando, setProcesando] = useState(false);

    function filtrar(valores: Record<string, string | number | null> = {}) {
        router.get(
            route(`${catalogo.clave}.index`),
            { buscar, estado: filtros.estado, padre: filtros.padre, ...valores },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    const esLocalidad = catalogo.clave === 'localidades';

    return (
        <LayoutPanel
            titulo={catalogo.titulo}
            descripcion={catalogo.descripcion}
            acciones={
                puede('territorio.crear') && (
                    <Link href={route(`${catalogo.clave}.create`)} className={cn(buttonVariants())}>
                        <Plus className="size-4" />
                        Registrar {catalogo.singular}
                    </Link>
                )
            }
        >
            <Head title={catalogo.titulo} />

            {/* min-w-0: sin él la tarjeta se estira al ancho de la tabla en el celular. */}
            <Card className="min-w-0">
                <CardHeader>
                    <CardTitle>Registrados</CardTitle>
                </CardHeader>

                <CardContent className="space-y-4 p-0">
                    <div className="grid grid-cols-1 gap-3 border-y border-border p-4 sm:grid-cols-12 sm:items-end">
                        <label className="flex items-center gap-2 text-sm text-muted-foreground sm:col-span-3">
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

                        <div className="flex flex-wrap items-center justify-end gap-2 sm:col-span-9">
                            <Select
                                className="w-auto max-w-64 min-w-40"
                                value={filtros.padre ?? ''}
                                onChange={(e) => filtrar({ padre: e.target.value ? Number(e.target.value) : null })}
                                aria-label={`Filtrar por ${catalogo.etiqueta_padre.toLowerCase()}`}
                            >
                                <option value="">{`Cualquier ${catalogo.etiqueta_padre.toLowerCase()}`}</option>
                                {padres.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.nombre}
                                    </option>
                                ))}
                            </Select>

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
                                className="relative min-w-48 flex-1 sm:max-w-xs"
                                onSubmit={(e: FormEvent) => {
                                    e.preventDefault();
                                    filtrar();
                                }}
                            >
                                <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    className="pl-9"
                                    placeholder="Código o nombre…"
                                    value={buscar}
                                    onChange={(e) => setBuscar(e.target.value)}
                                    aria-label="Buscar por código o nombre"
                                />
                            </form>
                        </div>
                    </div>

                    {filas.data.length === 0 ? (
                        <EstadoVacio
                            icono={MapPin}
                            titulo={`Sin ${catalogo.titulo.toLowerCase()}`}
                            descripcion={
                                filtros.buscar || filtros.padre || filtros.estado
                                    ? 'Ninguno coincide con el filtro.'
                                    : 'Todavía no hay registros: se cargan con el seeder o con «Registrar».'
                            }
                        />
                    ) : (
                        <>
                            <div className="overflow-x-auto">
                                <table className="w-full text-[13px]">
                                    <thead className="border-y border-border text-left text-xs tracking-wide text-muted-foreground uppercase">
                                        <tr>
                                            <th className="px-3 py-2 font-medium">ID</th>
                                            <th className="px-3 py-2 font-medium">Código</th>
                                            {esLocalidad && <th className="px-3 py-2 font-medium">Código OEP</th>}
                                            <th className="px-3 py-2 font-medium">Nombre</th>
                                            <th className="px-3 py-2 font-medium">{catalogo.etiqueta_padre}</th>
                                            <th className="px-3 py-2 font-medium">Estado</th>
                                            {catalogo.etiqueta_hijos && (
                                                <th className="px-3 py-2 text-right font-medium">Contiene</th>
                                            )}
                                            <th className="px-3 py-2 font-medium">Registrado por</th>
                                            <th className="px-3 py-2" />
                                        </tr>
                                    </thead>

                                    <tbody className="divide-y divide-border">
                                        {filas.data.map((f) => (
                                            <tr key={f.id} className="hover:bg-secondary/50">
                                                <td className="px-3 py-2 text-muted-foreground tabular-nums">{f.id}</td>
                                                <td className="px-3 py-2 font-mono">{f.codigo}</td>
                                                {esLocalidad && (
                                                    <td className="px-3 py-2 font-mono text-muted-foreground">{f.extra ?? '—'}</td>
                                                )}
                                                <td className="px-3 py-2">
                                                    <p className="font-medium">{f.nombre}</p>
                                                    {f.detalle && <p className="text-xs text-muted-foreground">{f.detalle}</p>}
                                                </td>
                                                <td className="px-3 py-2">{f.padre ?? '—'}</td>
                                                <td className="px-3 py-2">
                                                    <Badge color={f.activo ? 'emerald' : 'slate'}>{f.activo ? 'Activo' : 'Inactivo'}</Badge>
                                                </td>
                                                {catalogo.etiqueta_hijos && (
                                                    <td className="px-3 py-2 text-right text-muted-foreground tabular-nums">
                                                        {f.hijos_count ? `${f.hijos_count} ${catalogo.etiqueta_hijos}` : '—'}
                                                    </td>
                                                )}
                                                <td className="px-3 py-2">
                                                    <p>{f.registrado_por ?? '—'}</p>
                                                    <p className="text-xs text-muted-foreground">{fechaHora(f.creado)}</p>
                                                </td>
                                                <td className="px-3 py-2">
                                                    <div className="flex justify-end gap-2">
                                                        {puede('territorio.editar') && (
                                                            <Link
                                                                href={route(`${catalogo.clave}.edit`, f.id)}
                                                                title="Editar"
                                                                className={cn(buttonVariants({ variant: 'editar', size: 'sm' }))}
                                                            >
                                                                <Pencil className="size-4" />
                                                            </Link>
                                                        )}
                                                        {/* Con algo vivo colgado no se elimina: se desactiva. El title va en el
                                                            span porque un botón deshabilitado no muestra su globito. */}
                                                        {puede('territorio.eliminar') && (
                                                            <span
                                                                title={
                                                                    f.hijos_count
                                                                        ? `Tiene ${f.hijos_count} ${catalogo.etiqueta_hijos}: desactívelo en vez de eliminarlo.`
                                                                        : 'Eliminar'
                                                                }
                                                            >
                                                                <Button
                                                                    variant="eliminar"
                                                                    size="sm"
                                                                    disabled={Boolean(f.hijos_count)}
                                                                    onClick={() => setEliminando(f)}
                                                                    aria-label="Eliminar"
                                                                >
                                                                    <Trash2 className="size-4" />
                                                                </Button>
                                                            </span>
                                                        )}
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            <Paginacion paginado={filas} />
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
                    router.delete(route(`${catalogo.clave}.destroy`, eliminando.id), {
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
