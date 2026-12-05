import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { FormEvent } from 'react';
import { SelectorConBusqueda } from '@/components/panel/comunes/selector-con-busqueda';
import { Button, buttonVariants } from '@/components/ui/button';
import { Campo } from '@/components/ui/campo';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import LayoutPanel from '@/layouts/layout-panel';
import { cn } from '@/lib/utils';
import type { CampoTerritorio, CatalogoTerritorioMeta, FormularioTerritorio, OpcionTerritorio } from '@/types/territorio';

/**
 *  Territorio — alta y edición de provincia, municipio o localidad (una pantalla para los tres)
 */
export default function FormularioTerritorioPagina({
    catalogo,
    campos,
    fila,
    padres,
}: {
    catalogo: CatalogoTerritorioMeta;
    campos: CampoTerritorio[];
    /** null = alta. */
    fila: FormularioTerritorio | null;
    padres: OpcionTerritorio[];
}) {
    const esAlta = fila === null;

    // Los campos arrancan en '' y no en undefined: un input no controlado pierde el primer carácter.
    const form = useForm<Record<string, string | number | boolean | null>>({
        [catalogo.campo_padre]: fila?.padre_id ?? null,
        activo: fila?.activo ?? true,
        ...Object.fromEntries(campos.map((c) => [c.campo, fila?.[c.campo] ?? ''])),
    });

    function enviar(e: FormEvent) {
        e.preventDefault();

        if (esAlta) {
            form.post(route(`${catalogo.clave}.store`));
        } else {
            form.put(route(`${catalogo.clave}.update`, fila.id));
        }
    }

    const titulo = `${esAlta ? 'Registrar' : 'Editar'} ${catalogo.singular}`;
    const errores = form.errors as Record<string, string | undefined>;
    const padreId = form.data[catalogo.campo_padre];

    return (
        <LayoutPanel
            titulo={titulo}
            descripcion={catalogo.descripcion}
            acciones={
                <Link href={route(`${catalogo.clave}.index`)} className={cn(buttonVariants({ variant: 'outline' }))}>
                    <ArrowLeft className="size-4" />
                    Volver a {catalogo.titulo.toLowerCase()}
                </Link>
            }
        >
            <Head title={titulo} />

            <Card>
                <CardContent className="pt-6">
                    <form onSubmit={enviar} className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Campo
                                etiqueta={catalogo.etiqueta_padre}
                                htmlFor="padre"
                                error={errores[catalogo.campo_padre]}
                                obligatorio
                            >
                                <SelectorConBusqueda
                                    id="padre"
                                    opciones={padres.map((p) => ({ value: p.id, label: p.nombre }))}
                                    valor={typeof padreId === 'number' ? padreId : null}
                                    onCambiar={(id) => form.setData(catalogo.campo_padre, id)}
                                    placeholder={`Elija ${catalogo.etiqueta_padre.toLowerCase()}`}
                                    invalido={Boolean(errores[catalogo.campo_padre])}
                                />
                            </Campo>

                            {campos.map((c) => (
                                <Campo
                                    key={c.campo}
                                    etiqueta={c.etiqueta}
                                    htmlFor={c.campo}
                                    error={errores[c.campo]}
                                    ayuda={c.ayuda ?? undefined}
                                    obligatorio={c.obligatorio}
                                >
                                    <Input
                                        id={c.campo}
                                        maxLength={c.max}
                                        value={String(form.data[c.campo] ?? '')}
                                        onChange={(e) => form.setData(c.campo, e.target.value)}
                                        aria-invalid={Boolean(errores[c.campo])}
                                        className={c.campo.startsWith('codigo') ? 'font-mono' : undefined}
                                    />
                                </Campo>
                            ))}

                            <Campo
                                etiqueta="Estado"
                                htmlFor="activo"
                                error={errores.activo}
                                ayuda="Uno inactivo se sigue viendo en el listado, marcado como tal."
                                obligatorio
                            >
                                <Select
                                    id="activo"
                                    value={form.data.activo ? '1' : '0'}
                                    onChange={(e) => form.setData('activo', e.target.value === '1')}
                                >
                                    <option value="1">Activo</option>
                                    <option value="0">Inactivo</option>
                                </Select>
                            </Campo>
                        </div>

                        <div className="flex gap-2 pt-1">
                            <Button type="submit" disabled={form.processing}>
                                {esAlta ? 'Registrar' : 'Guardar cambios'}
                            </Button>

                            <Link href={route(`${catalogo.clave}.index`)} className={cn(buttonVariants({ variant: 'outline' }))}>
                                Cancelar
                            </Link>
                        </div>
                    </form>
                </CardContent>
            </Card>
        </LayoutPanel>
    );
}
