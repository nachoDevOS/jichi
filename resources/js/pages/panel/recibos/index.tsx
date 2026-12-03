import { Head, Link, router, usePage } from '@inertiajs/react';
import { Printer, ReceiptText, Search } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Card, CardContent } from '@/components/ui/card';
import { EstadoVacio } from '@/components/ui/estado-vacio';
import { Input } from '@/components/ui/input';
import { Paginacion } from '@/components/ui/paginacion';
import { Select } from '@/components/ui/select';
import { useAlAprobar } from '@/hooks/use-aprobaciones';
import { usePermisos } from '@/hooks/use-permisos';
import LayoutPanel from '@/layouts/layout-panel';
import { bs, fechaHora } from '@/lib/utils';
import type { PageProps, Paginado } from '@/types';
import type { ReciboFila } from '@/types/recibos';
import { abrirDirecto } from '@/components/panel/comunes/ficha';

/**
 *  RECIBOS — los comprobantes entregados
 */
export default function IndiceRecibos({
    recibos,
    filtros,
    opcionesPorPagina,
}: {
    recibos: Paginado<ReciboFila>;
    filtros: { buscar: string | null; desde: string | null; hasta: string | null; por_pagina: number };
    opcionesPorPagina: number[];
}) {
    // Cada aprobación emite un recibo.
    useAlAprobar(() => true);

    const { puede } = usePermisos();
    const { institucion } = usePage<PageProps>().props;
    const [buscar, setBuscar] = useState(filtros.buscar ?? '');

    function filtrar(valores: Record<string, string | number | null>) {
        router.get(
            route('recibos.index'),
            { buscar, desde: filtros.desde, hasta: filtros.hasta, ...valores },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    return (
        <LayoutPanel
            titulo="Recibos"
            descripcion="Un comprobante por documento, emitido cuando Recaudaciones confirma el pago."
        >
            <Head title="Recibos" />

            <div className="space-y-6">
                {/* `min-w-0`: sin él la tarjeta se estira al ancho de la tabla. */}
                <Card className="min-w-0">
                    <CardContent className="space-y-4 p-0">
                        {/*
                            LA BARRA DE ARRIBA DE LA TABLA, la misma del padrón de
                            beneficiarios: «Mostrar N» a la izquierda y los filtros
                            pegados al buscador a la derecha, sobre doce columnas.
                        */}
                        <div className="grid grid-cols-1 gap-3 border-b border-border p-4 sm:grid-cols-12 sm:items-end">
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

                            {/* Todos filtran lo mismo —qué filas se ven— así que van
                                juntos: separados se leen como controles sueltos. */}
                            <div className="flex flex-wrap items-center justify-end gap-2 sm:col-span-9">
                                <Input
                                    type="date"
                                    className="w-auto"
                                    value={filtros.desde ?? ''}
                                    onChange={(e) => filtrar({ desde: e.target.value || null })}
                                    aria-label="Desde"
                                />

                                <Input
                                    type="date"
                                    className="w-auto"
                                    value={filtros.hasta ?? ''}
                                    onChange={(e) => filtrar({ hasta: e.target.value || null })}
                                    aria-label="Hasta"
                                />

                                {/*
                                    El buscador es un <form> propio para que el Enter lo
                                    envíe. No busca mientras se teclea: cada tecla sería
                                    una consulta que recorre la tabla entera.
                                */}
                                <form
                                    className="relative min-w-48 flex-1 sm:max-w-sm"
                                    onSubmit={(e: FormEvent) => {
                                        e.preventDefault();
                                        filtrar({});
                                    }}
                                >
                                    <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                                    <Input
                                        className="pl-9"
                                        placeholder="Buscar…"
                                        value={buscar}
                                        onChange={(e) => setBuscar(e.target.value)}
                                        aria-label="Buscar por número, nombre o NIT"
                                    />
                                </form>
                            </div>
                        </div>

                        {recibos.data.length === 0 ? (
                            <EstadoVacio
                                icono={ReceiptText}
                                titulo="Sin recibos emitidos"
                                descripcion={
                                    filtros.buscar || filtros.desde || filtros.hasta
                                        ? 'Ninguno coincide con los filtros.'
                                        : 'Se emiten solos, uno por documento, cuando Recaudaciones confirma el pago.'
                                }
                            />
                        ) : (
                            <>
                                <div className="overflow-x-auto">
                                    <table className="w-full text-[13px]">
                                        <thead className="border-y border-border text-left text-xs uppercase tracking-wide text-muted-foreground">
                                            <tr>
                                                <th className="px-3 py-2 font-medium">N°</th>
                                                <th className="px-3 py-2 font-medium">A nombre de</th>
                                                <th className="px-3 py-2 font-medium">Concepto</th>
                                                <th className="px-3 py-2 text-right font-medium">Total</th>
                                                <th className="px-3 py-2 font-medium">Emitido</th>
                                                <th className="px-3 py-2" />
                                            </tr>
                                        </thead>

                                        <tbody className="divide-y divide-border">
                                            {recibos.data.map((r) => (
                                                <tr key={r.id} className="hover:bg-secondary/50">
                                                    <td className="px-3 py-2">
                                                        <Link
                                                            href={route('recibos.show', r.id)}
                                                            className="font-mono font-medium text-primary hover:underline"
                                                        >
                                                            {r.numero_recibo}
                                                        </Link>
                                                        {r.numero_boleta && (
                                                            <p className="text-xs text-muted-foreground">
                                                                boleta {r.numero_boleta}
                                                            </p>
                                                        )}
                                                    </td>

                                                    <td className="px-3 py-2">
                                                        <p className="font-medium">{r.beneficiario ?? '—'}</p>
                                                        <p className="font-mono text-xs text-muted-foreground">
                                                            {r.documento ?? '—'}
                                                        </p>
                                                    </td>

                                                    <td className="max-w-xs truncate px-3 py-2 text-muted-foreground">
                                                        {r.concepto}
                                                    </td>

                                                    <td className="px-3 py-2 text-right tabular-nums">
                                                        <span className="font-medium">
                                                            {bs(r.monto_total, institucion.moneda)}
                                                        </span>

                                                    </td>

                                                    <td className="px-3 py-2 text-muted-foreground">
                                                        {fechaHora(r.emitido_en)}
                                                    </td>

                                                    {/* Imprimir abre una pestaña:
                                                        lo que vuelve es un PDF y
                                                        el visor del navegador es
                                                        desde donde se imprime. */}
                                                    <td className="px-3 py-2 text-right">
                                                        {puede('recibos.imprimir') && (
                                                            <a
                                                                href={route('recibos.imprimir', r.id)}
                                                                target="_blank"
                                                                rel="noreferrer"
                                                                onClick={abrirDirecto(r.pdf_enlace)}
                                                                title="Imprimir el recibo"
                                                                aria-label={`Imprimir el recibo ${r.numero_recibo}`}
                                                                className="inline-flex text-sky-600 hover:text-sky-700 dark:text-sky-400 dark:hover:text-sky-300"
                                                            >
                                                                <Printer className="size-4" />
                                                            </a>
                                                        )}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>

                                <Paginacion paginado={recibos} />
                            </>
                        )}
                    </CardContent>
                </Card>
            </div>
        </LayoutPanel>
    );
}
