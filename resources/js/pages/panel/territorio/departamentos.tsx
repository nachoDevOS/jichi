import { Head } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import LayoutPanel from '@/layouts/layout-panel';
import type { DepartamentoFila } from '@/types/territorio';

/**
 *  Territorio › Departamentos — solo consulta: los usa la cédula del beneficiario
 */
export default function Departamentos({ departamentos }: { departamentos: DepartamentoFila[] }) {
    return (
        <LayoutPanel titulo="Departamentos" descripcion="Los nueve de Bolivia, con su código del INE y el de la cédula.">
            <Head title="Departamentos" />

            <Card className="min-w-0">
                <CardHeader>
                    <CardTitle>Registrados</CardTitle>
                </CardHeader>

                <CardContent className="space-y-3 p-0">
                    <div className="overflow-x-auto">
                        <table className="w-full text-[13px]">
                            <thead className="border-y border-border text-left text-xs tracking-wide text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-3 py-2 font-medium">ID</th>
                                    <th className="px-3 py-2 font-medium">Código INE</th>
                                    <th className="px-3 py-2 font-medium">Departamento</th>
                                    <th className="px-3 py-2 font-medium">Capital</th>
                                    <th className="px-3 py-2 font-medium">Cédula</th>
                                    <th className="px-3 py-2 text-right font-medium">Provincias</th>
                                </tr>
                            </thead>

                            <tbody className="divide-y divide-border">
                                {departamentos.map((d) => (
                                    <tr key={d.id} className="hover:bg-secondary/50">
                                        <td className="px-3 py-2 text-muted-foreground tabular-nums">{d.id}</td>
                                        <td className="px-3 py-2 font-mono">{d.codigo_ine ?? '—'}</td>
                                        <td className="px-3 py-2 font-medium">{d.nombre}</td>
                                        <td className="px-3 py-2">{d.capital ?? '—'}</td>
                                        <td className="px-3 py-2 font-mono text-muted-foreground">{d.codigo}</td>
                                        <td className="px-3 py-2 text-right tabular-nums">{d.provincias_count || '—'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    <p className="flex items-start gap-2 px-4 pb-4 text-xs text-muted-foreground">
                        <Lock className="mt-0.5 size-3.5 shrink-0" />
                        No se editan: el código de la cédula (BN, LP…) es el «expedido» del beneficiario.
                    </p>
                </CardContent>
            </Card>
        </LayoutPanel>
    );
}
