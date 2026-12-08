import { SelectorConBusqueda } from '@/components/panel/comunes/selector-con-busqueda';
import { Campo } from '@/components/ui/campo';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import type { OpcionDomicilio } from '@/types/beneficiarios';
import type { CampoGuia, CatalogosGuia, ExtremoGuia, FormularioGuia, NivelLugar } from '@/types/guias';

// Oculta el 28/09/2026: el Art. 22 VIII del reglamento limita el 50% a ciertos
// productores, por 3 años y con registro previo, y eso todavía no se controla.
export const MOSTRAR_PISCICULTURA = false;

/** Los renglones del bloque C: obligatorios, igual que en EmitirGuiaRequest::reglasDelPapel(). */
export const CAMPOS_TRANSPORTE: CampoGuia[] = [
    'medio_transporte',
    'tipo_transporte',
    'transporte_nombre',
    'transporte_placa',
    'transporte_capacidad_kg',
];

const NIVELES: NivelLugar[] = ['departamento', 'provincia', 'municipio', 'localidad'];

/** Lo que se puede elegir en cada nivel de un extremo: las hijas del nivel de arriba. */
function opcionesDe(territorio: CatalogosGuia['territorio'], datos: FormularioGuia, e: ExtremoGuia): Record<NivelLugar, OpcionDomicilio[]> {
    return {
        departamento: territorio.departamentos,
        provincia: territorio.provincias.filter((p) => p.padre === datos[`${e}_departamento_id`]),
        municipio: territorio.municipios.filter((m) => m.padre === datos[`${e}_provincia_id`]),
        localidad: territorio.localidades.filter((l) => l.padre === datos[`${e}_municipio_id`]),
    };
}

/**
 * Si la ruta y el transporte están completos; la capacidad, además, mayor que cero. Un nivel
 * debajo del departamento se pide solo si tiene de dónde elegir, como CadenaTerritorial::validar().
 */
export function rutaCompleta(datos: FormularioGuia, territorio: CatalogosGuia['territorio']): boolean {
    const extremos = (['origen', 'destino'] as const).every((e) => {
        const opciones = opcionesDe(territorio, datos, e);

        return (
            datos[e].trim() !== '' &&
            NIVELES.every((n) => datos[`${e}_${n}_id`] !== null || (n !== 'departamento' && opciones[n].length === 0))
        );
    });

    return (
        extremos &&
        CAMPOS_TRANSPORTE.every((c) => String(datos[c] ?? '').trim() !== '') &&
        Number(datos.transporte_capacidad_kg) > 0
    );
}

/**
 * Los bloques B y C DEL PAPEL — la ubicación y el transporte.
 *
 * Vive acá y no en cada pantalla porque lo comparten emitir y corregir: escrito
 * dos veces, el día que el talonario sume un renglón se agrega en uno y el otro
 * sigue emitiendo guías incompletas.
 */
export function CamposGuia({
    datos,
    errores,
    medios,
    tiposTransporte,
    descuentoPiscicultura,
    conPiscicultura = true,
    territorio,
    onCambio,
}: {
    datos: FormularioGuia;
    errores: Partial<Record<string, string>>;
    territorio: CatalogosGuia['territorio'];
    medios: CatalogosGuia['medios'];
    tiposTransporte: CatalogosGuia['tiposTransporte'];
    descuentoPiscicultura: number;
    /** Registrar la pregunta en el paso «Pescado de» (04/12/2026); corregir, acá. */
    conPiscicultura?: boolean;
    onCambio: (campo: CampoGuia, valor: string | boolean | number | null) => void;
}) {
    return (
        <div className="space-y-5">
            {/* B. Ubicación: origen y destino lado a lado. */}
            <section className="space-y-3">
                <Ubicacion
                    titulo="Producción u origen"
                    prefijo="origen"
                    territorio={territorio}
                    datos={datos}
                    errores={errores}
                    onCambio={onCambio}
                    ejemplo="Muelle del puerto"
                />

                <Ubicacion
                    titulo="Destino"
                    prefijo="destino"
                    territorio={territorio}
                    datos={datos}
                    errores={errores}
                    onCambio={onCambio}
                    ejemplo="Mercado Abasto"
                />
            </section>

            {/* C. Transporte */}
            <section className="space-y-3">
                <h3 className="text-xs font-medium tracking-wide text-muted-foreground uppercase">Transporte</h3>

                <div className="grid gap-x-4 gap-y-3 sm:grid-cols-2 lg:grid-cols-3">
                    <Campo etiqueta="Medio" htmlFor="medio_transporte" error={errores.medio_transporte} obligatorio>
                        <Select
                            id="medio_transporte"
                            value={datos.medio_transporte}
                            onChange={(e) => onCambio('medio_transporte', e.target.value)}
                            aria-invalid={Boolean(errores.medio_transporte)}
                        >
                            <option value="">Elija…</option>
                            {medios.map((m) => (
                                <option key={m.value} value={m.value}>
                                    {m.label}
                                </option>
                            ))}
                        </Select>
                    </Campo>

                    <Campo etiqueta="Vehículo" htmlFor="tipo_transporte" error={errores.tipo_transporte} obligatorio>
                        <Select
                            id="tipo_transporte"
                            value={datos.tipo_transporte}
                            onChange={(e) => onCambio('tipo_transporte', e.target.value)}
                            aria-invalid={Boolean(errores.tipo_transporte)}
                        >
                            <option value="">Elija…</option>
                            {tiposTransporte.map((t) => (
                                <option key={t.value} value={t.value}>
                                    {t.label}
                                </option>
                            ))}
                        </Select>
                    </Campo>

                    <Campo
                        etiqueta="Nombre o tipo"
                        htmlFor="transporte_nombre"
                        error={errores.transporte_nombre}
                        obligatorio
                    >
                        <Input
                            id="transporte_nombre"
                            value={datos.transporte_nombre}
                            onChange={(e) => onCambio('transporte_nombre', e.target.value)}
                            aria-invalid={Boolean(errores.transporte_nombre)}
                            placeholder="Camioneta Toyota Hilux"
                        />
                    </Campo>

                    <Campo etiqueta="Placa" htmlFor="transporte_placa" error={errores.transporte_placa} obligatorio>
                        <Input
                            id="transporte_placa"
                            value={datos.transporte_placa}
                            onChange={(e) => onCambio('transporte_placa', e.target.value.toUpperCase())}
                            aria-invalid={Boolean(errores.transporte_placa)}
                            placeholder="1234-ABC"
                            className="font-mono"
                        />
                    </Campo>

                    <Campo
                        etiqueta="Cap. máxima (kg)"
                        htmlFor="transporte_capacidad_kg"
                        error={errores.transporte_capacidad_kg}
                        obligatorio
                    >
                        <Input
                            id="transporte_capacidad_kg"
                            type="number"
                            step="0.01"
                            min={0}
                            value={datos.transporte_capacidad_kg}
                            onChange={(e) => onCambio('transporte_capacidad_kg', e.target.value)}
                            aria-invalid={Boolean(errores.transporte_capacidad_kg)}
                        />
                    </Campo>
                </div>
            </section>

            {/* ─────────────────────────────── Lo que mueve el arancel */}
            {MOSTRAR_PISCICULTURA && conPiscicultura && (
                <Campo
                    etiqueta="Origen del producto"
                    error={errores.es_piscicultura}
                    ayuda="El pescado de criadero no sale del río, así que no consume el recurso que la tasa protege."
                >
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={datos.es_piscicultura}
                            onChange={(e) => onCambio('es_piscicultura', e.target.checked)}
                            className="size-4 rounded border-input"
                        />
                        Es producto de <strong>piscicultura</strong> — paga el{' '}
                        {Math.round((1 - descuentoPiscicultura) * 100)}% del arancel
                    </label>
                </Campo>
            )}

            <Campo
                etiqueta="Observaciones"
                htmlFor="observaciones"
                error={errores.observaciones}
                ayuda="Se imprime en el recuadro del papel."
            >
                <Textarea
                    id="observaciones"
                    rows={2}
                    value={datos.observaciones}
                    onChange={(e) => onCambio('observaciones', e.target.value)}
                    aria-invalid={Boolean(errores.observaciones)}
                />
            </Campo>
        </div>
    );
}

/**
 * Un renglón del bloque B (05/12/2026): departamento → provincia → municipio → localidad de
 * Territorio, y el lugar escrito. Un departamento sin provincias cargadas se queda en el departamento.
 */
function Ubicacion({
    titulo,
    prefijo,
    territorio,
    datos,
    errores,
    onCambio,
    ejemplo,
}: {
    titulo: string;
    prefijo: ExtremoGuia;
    territorio: CatalogosGuia['territorio'];
    datos: FormularioGuia;
    errores: Partial<Record<string, string>>;
    onCambio: (campo: CampoGuia, valor: string | boolean | number | null) => void;
    ejemplo: string;
}) {
    const id = (n: NivelLugar) => `${prefijo}_${n}_id` as const;
    const opciones = opcionesDe(territorio, datos, prefijo);
    const conProvincias = opciones.provincia.length > 0;

    // Cambiar un nivel vacía los de abajo: un municipio de otra provincia no queda elegido.
    function elegir(nivel: NivelLugar, valor: number) {
        if (datos[id(nivel)] === valor) return;

        onCambio(id(nivel), valor);
        NIVELES.slice(NIVELES.indexOf(nivel) + 1).forEach((n) => onCambio(id(n), null));
    }

    const nivel = (n: NivelLugar, etiqueta: string, placeholder: string, ayuda?: string) => (
        <Campo
            etiqueta={etiqueta}
            htmlFor={id(n)}
            error={errores[id(n)]}
            obligatorio={n === 'departamento' || opciones[n].length > 0}
            ayuda={ayuda}
        >
            <SelectorConBusqueda
                id={id(n)}
                opciones={opciones[n]}
                valor={datos[id(n)]}
                onCambiar={(v) => elegir(n, v)}
                placeholder={placeholder}
                invalido={Boolean(errores[id(n)])}
            />
        </Campo>
    );

    return (
        <div className="space-y-2 rounded-lg border border-border bg-secondary/30 p-3">
            <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">{titulo}</p>

            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                {nivel(
                    'departamento',
                    'Departamento',
                    'Elija el departamento',
                    conProvincias || datos[id('departamento')] === null ? undefined : 'Sin provincias cargadas: basta el lugar.',
                )}
                {nivel('provincia', 'Provincia', conProvincias ? 'Elija la provincia' : '—')}
                {nivel('municipio', 'Municipio', datos[id('provincia')] ? 'Elija el municipio' : conProvincias ? 'Primero la provincia' : '—')}
                {nivel('localidad', 'Localidad', datos[id('municipio')] ? 'Elija la localidad' : conProvincias ? 'Primero el municipio' : '—')}

                <Campo etiqueta="Lugar" htmlFor={prefijo} error={errores[prefijo]} obligatorio className="sm:col-span-2 lg:col-span-4">
                    <Input
                        id={prefijo}
                        value={datos[prefijo]}
                        onChange={(e) => onCambio(prefijo, e.target.value)}
                        aria-invalid={Boolean(errores[prefijo])}
                        placeholder={ejemplo}
                    />
                </Campo>
            </div>
        </div>
    );
}
