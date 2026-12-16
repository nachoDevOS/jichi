import { useForm } from '@inertiajs/react';
import { AlertTriangle, Banknote, Info, LoaderCircle } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { PasosNumerados, ResumenCobro, VentanaPago, type DetallePago } from '@/components/panel/pagos/ventana-pago';
import { Button } from '@/components/ui/button';
import { Campo } from '@/components/ui/campo';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import { SelectorArchivo } from '@/components/ui/selector-archivo';
import { useArchivos } from '@/hooks/use-archivos';
import { bs, fecha, fechaInput } from '@/lib/utils';

type ListaBancos = { bancos: { id: string; nombre: string }[]; disponible: boolean };

/** Lo que acepta SIREB en `archivos[]` (HU-104): sin WEBP. El peso: `comprobantePago`. */
const TIPOS_COMPROBANTE = { mimes: 'image/jpeg,image/png,application/pdf', mensaje: 'El comprobante tiene que ser una foto JPG o PNG, o un PDF.' };

/** Cargar en SIREB la boleta de un depósito ya hecho. Validarlo sigue siendo de Recaudaciones. */
export function ModalCargarPago({
    abierto,
    monto,
    codigoPago,
    pago,
    rutaCargar,
    vencida = false,
    vence = null,
    onCerrar,
}: {
    abierto: boolean;
    monto: number;
    codigoPago: string | null;
    pago?: DetallePago;
    /** `route('carnets.cargar-pago', id)`. */
    rutaCargar: string;
    /** La liquidación venció: solo sirve un depósito de hasta el día `vence`. */
    vencida?: boolean;
    vence?: string | null;
    onCerrar: () => void;
}) {
    const { comprobantePago } = useArchivos();
    const [lista, setLista] = useState<ListaBancos | null>(null);
    const [otro, setOtro] = useState(false);
    const carga = useForm<{
        numero_transaccion: string;
        entidad_bancaria_id: string;
        banco: string;
        fecha_deposito: string;
        comprobante: File | null;
    }>({
        numero_transaccion: '',
        entidad_bancaria_id: '',
        banco: '',
        fecha_deposito: fechaInput(new Date()),
        comprobante: null,
    });

    useEffect(() => {
        if (!abierto) return;

        // Una respuesta tardía de la apertura anterior no debe reemplazar la lista nueva.
        const consulta = new AbortController();
        async function pedirBancos() {
            try {
                const respuesta = await fetch(route('sireb.entidades-bancarias'), {
                    headers: { Accept: 'application/json' },
                    cache: 'no-store',
                    signal: consulta.signal,
                });
                if (!respuesta.ok) throw new Error();
                const datos: ListaBancos = await respuesta.json();
                if (!consulta.signal.aborted) setLista(datos);
            } catch {
                if (!consulta.signal.aborted) setLista({ bancos: [], disponible: false });
            }
        }

        void pedirBancos();
        return () => consulta.abort();
    }, [abierto]);

    const escribirBanco = otro || lista?.disponible === false;
    const errorLista = carga.errors.entidad_bancaria_id ?? (!escribirBanco ? carga.errors.banco : undefined);

    function elegirBanco(valor: string) {
        setOtro(valor === 'otro');
        carga.setData({ ...carga.data, entidad_bancaria_id: valor === 'otro' ? '' : valor, banco: '' });
        carga.clearErrors('entidad_bancaria_id', 'banco');
    }

    function cerrar() {
        setLista(null);
        setOtro(false);
        carga.reset();
        carga.clearErrors();
        onCerrar();
    }

    function cargar(e: FormEvent) {
        e.preventDefault();
        if (!lista || carga.processing) return;
        carga.post(rutaCargar, {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: cerrar,
        });
    }

    return (
        <VentanaPago
            abierto={abierto}
            titulo="Cargar boleta del banco"
            subtitulo="El titular ya depositó: copie los datos del comprobante"
            icono={<Banknote className="size-5" />}
            tono="emerald"
            bloqueada={carga.processing}
            onCerrar={cerrar}
            pie={
                <>
                    <Button
                        key="cancelar-carga"
                        type="button"
                        variant="outline"
                        disabled={carga.processing}
                        onClick={cerrar}
                    >
                        Cancelar
                    </Button>
                    <Button key="enviar-carga" type="submit" form="form-cargar-pago" disabled={!lista || carga.processing}>
                        {carga.processing && <LoaderCircle className="size-4 animate-spin" />}
                        {carga.processing ? 'Cargando…' : 'Cargar boleta'}
                    </Button>
                </>
            }
        >
            <div className="grid gap-6 p-5 text-sm md:grid-cols-[1fr_18rem]">
                <form id="form-cargar-pago" onSubmit={cargar} className="space-y-4" noValidate>
                    {vencida && (
                        <p className="flex items-start gap-2 rounded-lg bg-amber-50 p-3 text-amber-900 dark:bg-amber-500/10 dark:text-amber-100">
                            <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                            <span>
                                El cobro venció{vence && <> el <strong>{fecha(vence)}</strong></>}. Solo se carga si el
                                depósito se hizo hasta ese día; si no, genere una nueva liquidación.
                            </span>
                        </p>
                    )}

                    <p className="flex items-start gap-2 rounded-lg bg-sky-50 p-3 text-sky-900 dark:bg-sky-500/10 dark:text-sky-100">
                        <Info className="mt-0.5 size-4 shrink-0" />
                        <span>
                            Revise que la boleta sea por <strong className="tabular-nums">{bs(monto)}</strong>
                            {codigoPago && (
                                <>
                                    {' '}
                                    y que lleve el código <strong className="font-mono">{codigoPago}</strong>
                                </>
                            )}
                            .
                        </span>
                    </p>

                    <Campo
                        etiqueta="N° de transacción"
                        htmlFor="numero_transaccion"
                        error={carga.errors.numero_transaccion}
                        ayuda="En el comprobante figura como «N° de operación», «Transacción» o «Referencia»."
                        obligatorio
                    >
                        <Input
                            id="numero_transaccion"
                            value={carga.data.numero_transaccion}
                            onChange={(e) => carga.setData('numero_transaccion', e.target.value)}
                            aria-invalid={Boolean(carga.errors.numero_transaccion)}
                            placeholder="Ej.: 884512"
                            inputMode="numeric"
                            maxLength={50}
                            autoFocus
                        />
                    </Campo>

                    {lista?.disponible === false ? (
                        <p role="status" className="flex items-start gap-2 rounded-lg bg-amber-50 p-2 text-[13px] text-amber-900 dark:bg-amber-500/10 dark:text-amber-100">
                            <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                            No se pudo consultar la lista de bancos de Recaudaciones. Escriba el nombre que figura en la boleta.
                        </p>
                    ) : (
                        <Campo etiqueta="Banco" htmlFor="entidad_bancaria_id" error={errorLista} obligatorio>
                            <Select
                                id="entidad_bancaria_id"
                                value={otro ? 'otro' : carga.data.entidad_bancaria_id}
                                onChange={(e) => elegirBanco(e.target.value)}
                                disabled={!lista}
                                aria-invalid={Boolean(errorLista)}
                            >
                                <option value="" disabled>{lista ? 'Elija el banco' : 'Consultando bancos…'}</option>
                                {lista?.bancos.map((banco) => (
                                    <option key={banco.id} value={banco.id}>{banco.nombre}</option>
                                ))}
                                {lista && <option value="otro">Otro</option>}
                            </Select>
                        </Campo>
                    )}

                    {escribirBanco && (
                        <Campo etiqueta="Nombre del banco" htmlFor="banco" error={carga.errors.banco} obligatorio>
                            <Input
                                id="banco"
                                value={carga.data.banco}
                                onChange={(e) => carga.setData('banco', e.target.value)}
                                aria-invalid={Boolean(carga.errors.banco)}
                                maxLength={100}
                            />
                        </Campo>
                    )}

                    <Campo
                        etiqueta="Fecha del depósito"
                        htmlFor="fecha_deposito"
                        error={carga.errors.fecha_deposito}
                        ayuda="La que figura en la boleta."
                        obligatorio
                    >
                        <Input
                            id="fecha_deposito"
                            type="date"
                            value={carga.data.fecha_deposito}
                            max={fechaInput(new Date())}
                            onChange={(e) => carga.setData('fecha_deposito', e.target.value)}
                            aria-invalid={Boolean(carga.errors.fecha_deposito)}
                            className="w-44"
                        />
                    </Campo>

                    {/* Obligatorio desde HU-104: Recaudaciones no registra el pago sin comprobante. */}
                    <Campo
                        etiqueta={`Foto o PDF de la boleta (hasta ${comprobantePago.maxMb} MB)`}
                        htmlFor="comprobante"
                        error={carga.errors.comprobante}
                        obligatorio
                    >
                        <SelectorArchivo
                            id="comprobante"
                            archivo={carga.data.comprobante}
                            onElegir={(elegido) => carga.setData('comprobante', elegido)}
                            tipos={TIPOS_COMPROBANTE}
                            maxKb={comprobantePago.maxKb}
                        />
                    </Campo>
                </form>

                <div className="space-y-4">
                    <ResumenCobro monto={monto} codigoPago={codigoPago} pago={pago} />
                    <div className="rounded-lg border p-4">
                        <p className="mb-3 font-medium">Qué pasa después</p>
                        <PasosNumerados
                            pasos={[
                                'La boleta queda cargada en Recaudaciones, por validar.',
                                'Recaudaciones la revisa contra el banco.',
                                'Al validarla, el trámite se aprueba solo y sale el recibo.',
                            ]}
                        />
                    </div>
                </div>
            </div>
        </VentanaPago>
    );
}
