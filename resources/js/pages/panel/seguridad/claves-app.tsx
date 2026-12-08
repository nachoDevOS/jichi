import { Head, router, useForm, usePage } from '@inertiajs/react';
import { KeyRound, ShieldAlert, ShieldCheck, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { TextoCopiable } from '@/components/comunes/texto-copiable';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Campo } from '@/components/ui/campo';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { ConfirmarConMotivo } from '@/components/ui/confirmar-con-motivo';
import { EstadoVacio } from '@/components/ui/estado-vacio';
import { Input } from '@/components/ui/input';
import { usePermisos } from '@/hooks/use-permisos';
import LayoutPanel from '@/layouts/layout-panel';
import { fechaHora } from '@/lib/utils';
import type { PageProps } from '@/types';
import type { ClaveAppFila, ModoClaveApp } from '@/types/seguridad';

/**
 *  Claves de la app — la `X-App-Key` que BeniDigital manda en cada pedido a la API
 */
export default function ClavesApp({ claves, modo }: { claves: ClaveAppFila[]; modo: ModoClaveApp }) {
    const { puede } = usePermisos();
    const { flash } = usePage<PageProps>().props;
    const [revocando, setRevocando] = useState<ClaveAppFila | null>(null);
    const [motivo, setMotivo] = useState('');
    const [errorMotivo, setErrorMotivo] = useState<string>();
    const [procesando, setProcesando] = useState(false);

    const nueva = useForm({ nombre: '' });

    function generar(e: FormEvent) {
        e.preventDefault();
        nueva.post(route('claves-app.store'), { preserveScroll: true, onSuccess: () => nueva.reset() });
    }

    function cerrarRevocar() {
        setRevocando(null);
        setMotivo('');
        setErrorMotivo(undefined);
    }

    return (
        <LayoutPanel titulo="Claves de la app" descripcion="Las claves con las que la app BeniDigital entra a la API del sistema.">
            <Head title="Claves de la app" />

            <div className="space-y-4">
                {modo.obligatoria ? (
                    <p className="flex items-start gap-2 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-900 dark:bg-emerald-500/10 dark:text-emerald-100">
                        <ShieldCheck className="mt-0.5 size-4 shrink-0" />
                        <span>
                            La API rechaza todo pedido sin una clave activa.
                            {modo.version_minima && <> Versión mínima de la app: <strong>{modo.version_minima}</strong>.</>}
                        </span>
                    </p>
                ) : (
                    <p className="flex items-start gap-2 rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-100">
                        <ShieldAlert className="mt-0.5 size-4 shrink-0" />
                        <span>
                            <strong>Modo aviso:</strong> la API todavía acepta pedidos sin clave y solo los anota en el log
                            (<code>PESCADOR_APP_CLAVE_OBLIGATORIA=false</code>). Cuando la app con clave esté publicada, hay que
                            pasarlo a <code>true</code>.
                        </span>
                    </p>
                )}

                {flash.clave_app && <ClaveNueva nombre={flash.clave_app.nombre} clave={flash.clave_app.clave} />}

                {puede('claves_app.crear') && (
                    <Card className="min-w-0">
                        <CardHeader>
                            <CardTitle>Generar una clave</CardTitle>
                            <CardDescription>
                                Una por plataforma (Android, iOS): así se revoca una sin cortar la otra. Para cambiar una clave,
                                se genera otra, se publica la app con ella y recién después se revoca la vieja.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={generar} className="flex flex-wrap items-start gap-2">
                                <Campo etiqueta="Nombre" htmlFor="nombre" error={nueva.errors.nombre} obligatorio className="min-w-64 flex-1">
                                    <Input
                                        id="nombre"
                                        value={nueva.data.nombre}
                                        onChange={(e) => nueva.setData('nombre', e.target.value)}
                                        placeholder="Ej.: BeniDigital Android"
                                        maxLength={100}
                                        aria-invalid={Boolean(nueva.errors.nombre)}
                                    />
                                </Campo>
                                <Button type="submit" className="sm:mt-6" disabled={nueva.processing}>
                                    <KeyRound className="size-4" />
                                    {nueva.processing ? 'Generando…' : 'Generar clave'}
                                </Button>
                            </form>
                        </CardContent>
                    </Card>
                )}

                <Card className="min-w-0">
                    <CardHeader>
                        <CardTitle>Claves</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        {claves.length === 0 ? (
                            <EstadoVacio
                                icono={KeyRound}
                                titulo="Sin claves"
                                descripcion="Genere una y compile la app con ella (SEDAG_APP_KEY)."
                            />
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-[13px]">
                                    <thead className="border-y border-border text-left text-xs uppercase tracking-wide text-muted-foreground">
                                        <tr>
                                            <th className="px-3 py-2 font-medium">ID</th>
                                            <th className="px-3 py-2 font-medium">Nombre</th>
                                            <th className="px-3 py-2 font-medium">Generada</th>
                                            <th className="px-3 py-2 font-medium">Último uso</th>
                                            <th className="px-3 py-2 font-medium">Estado</th>
                                            <th className="px-3 py-2" />
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border">
                                        {claves.map((c) => (
                                            <tr key={c.id} className="hover:bg-secondary/50">
                                                <td className="px-3 py-2 tabular-nums text-muted-foreground">{c.id}</td>
                                                <td className="px-3 py-2">
                                                    <span className="font-medium">{c.nombre}</span>
                                                    {c.inicio && <span className="ml-2 font-mono text-xs text-muted-foreground">{c.inicio}</span>}
                                                </td>
                                                <td className="px-3 py-2">
                                                    {fechaHora(c.creada)}
                                                    {c.generada_por && <span className="block text-xs text-muted-foreground">{c.generada_por}</span>}
                                                </td>
                                                <td className="px-3 py-2">{c.ultimo_uso ? fechaHora(c.ultimo_uso) : 'Sin uso'}</td>
                                                <td className="px-3 py-2">
                                                    {c.revocada ? (
                                                        <>
                                                            <Badge color="slate">Revocada</Badge>
                                                            <span className="mt-0.5 block text-xs text-muted-foreground">
                                                                {fechaHora(c.revocada)}
                                                                {c.revocada_por && ` · ${c.revocada_por}`}
                                                            </span>
                                                            {c.motivo && <span className="block text-xs text-muted-foreground">{c.motivo}</span>}
                                                        </>
                                                    ) : (
                                                        <Badge color="emerald">Activa</Badge>
                                                    )}
                                                </td>
                                                <td className="px-3 py-2">
                                                    <div className="flex justify-end">
                                                        {c.puede_revocarse && (
                                                            <Button variant="eliminar" size="sm" title="Revocar" onClick={() => setRevocando(c)}>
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
                        )}
                    </CardContent>
                </Card>
            </div>

            <ConfirmarConMotivo
                abierto={revocando !== null}
                titulo={`Revocar la clave «${revocando?.nombre ?? ''}»`}
                descripcion="La app compilada con esta clave deja de funcionar en el pedido siguiente, para todos los que la tengan instalada."
                textoConfirmar="Revocar clave"
                confirmacion="Entiendo que la app con esta clave queda sin servicio hasta que se publique una versión con otra clave."
                valor={motivo}
                onCambiar={setMotivo}
                error={errorMotivo}
                procesando={procesando}
                onCancelar={cerrarRevocar}
                onConfirmar={() =>
                    revocando &&
                    router.delete(route('claves-app.destroy', revocando.id), {
                        data: { motivo },
                        preserveScroll: true,
                        onStart: () => setProcesando(true),
                        onSuccess: cerrarRevocar,
                        onError: (e) => setErrorMotivo(e.motivo),
                        onFinish: () => setProcesando(false),
                    })
                }
            />
        </LayoutPanel>
    );
}

/** La clave en claro, una sola vez. Al cerrar se recarga: así no queda en el historial del navegador. */
function ClaveNueva({ nombre, clave }: { nombre: string; clave: string }) {
    return (
        <div className="rounded-lg border-2 border-dashed border-emerald-400 bg-emerald-50 p-4 dark:bg-emerald-500/10">
            <p className="text-sm font-semibold text-emerald-900 dark:text-emerald-200">
                Clave «{nombre}»: cópiela ahora, no se vuelve a mostrar.
            </p>
            <p className="mt-1 text-xs text-emerald-800 dark:text-emerald-300">
                Va al compilar la app (<code>--dart-define=SEDAG_APP_KEY=…</code>). No la mande por chat ni la suba a un
                repositorio. Si se pierde, se genera otra.
            </p>
            <div className="mt-3 rounded-md bg-background p-2 text-sm">
                <TextoCopiable texto={clave} />
            </div>
            <Button variant="outline" className="mt-3" onClick={() => router.reload()}>
                Ya la copié
            </Button>
        </div>
    );
}
