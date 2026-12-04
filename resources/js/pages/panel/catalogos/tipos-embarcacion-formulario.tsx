import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { FormEvent } from 'react';
import { Button, buttonVariants } from '@/components/ui/button';
import { Campo } from '@/components/ui/campo';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import LayoutPanel from '@/layouts/layout-panel';
import { cn } from '@/lib/utils';
import type { TipoEmbarcacionFormulario } from '@/types/catalogos';

/**
 *  Alta y edición de un tipo de embarcación: la misma pantalla para los dos casos
 */
export default function TiposEmbarcacionFormulario({ tipo }: { tipo: TipoEmbarcacionFormulario | null }) {
    const esAlta = tipo === null;

    const form = useForm({
        nombre: tipo?.nombre ?? '',
        activo: tipo?.activo ?? true,
    });

    function enviar(e: FormEvent) {
        e.preventDefault();

        if (esAlta) {
            form.post(route('tipos-embarcacion.store'));
        } else {
            form.put(route('tipos-embarcacion.update', tipo.id));
        }
    }

    const titulo = esAlta ? 'Nuevo tipo de embarcación' : 'Editar tipo de embarcación';

    return (
        <LayoutPanel
            titulo={titulo}
            descripcion={esAlta ? 'Aparece en el selector de la autorización de pesca.' : tipo.nombre}
            acciones={
                <Link href={route('tipos-embarcacion.index')} className={cn(buttonVariants({ variant: 'outline' }))}>
                    <ArrowLeft className="size-4" />
                    Volver a tipos de embarcación
                </Link>
            }
        >
            <Head title={titulo} />

            <Card>
                <CardContent className="pt-6">
                    <form onSubmit={enviar} className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Campo
                                etiqueta="Nombre"
                                htmlFor="nombre"
                                error={form.errors.nombre}
                                ayuda="Como va impreso en la autorización. Cambiarlo no toca las autorizaciones ya registradas."
                                obligatorio
                            >
                                <Input
                                    id="nombre"
                                    value={form.data.nombre}
                                    onChange={(e) => form.setData('nombre', e.target.value)}
                                    aria-invalid={Boolean(form.errors.nombre)}
                                    placeholder="Canoa"
                                    maxLength={60}
                                    autoFocus
                                />
                            </Campo>

                            <Campo
                                etiqueta="Estado"
                                htmlFor="activo"
                                error={form.errors.activo}
                                ayuda="Uno inactivo no se ofrece al registrar; las autorizaciones que ya lo llevan no cambian."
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

                            <Link href={route('tipos-embarcacion.index')} className={cn(buttonVariants({ variant: 'outline' }))}>
                                Cancelar
                            </Link>
                        </div>
                    </form>
                </CardContent>
            </Card>
        </LayoutPanel>
    );
}
