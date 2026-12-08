import { router, useForm } from '@inertiajs/react';
import { Camera, House, IdCard, Phone, User, UserRound, X } from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { SelectorConBusqueda } from '@/components/panel/comunes/selector-con-busqueda';
import { Button } from '@/components/ui/button';
import { Campo } from '@/components/ui/campo';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Select } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useArchivos } from '@/hooks/use-archivos';
import { cn } from '@/lib/utils';
import { edadEnAnios, fecha, fechaInput } from '@/lib/utils';
import type { BeneficiarioFicha, FormularioBeneficiario, TerritorioDomicilio } from '@/types/beneficiarios';

/**
 *  El formulario de beneficiario
 */
export function FormularioBeneficiarioComponente({
    beneficiario,
    expedidos,
    territorio,
}: {
    /** Null en el alta; la ficha cargada en la edición. */
    beneficiario?: (Partial<BeneficiarioFicha> & { id: number }) | null;
    expedidos: { value: number; label: string }[];
    territorio: TerritorioDomicilio;
}) {
    const editando = Boolean(beneficiario?.id);
    const { aceptaImagen, ayudaPeso, validar } = useArchivos();

    /*
     * useForm de Inertia guarda los valores, los errores que devuelve Laravel y
     * si se está enviando. No hace falta un useState por campo ni escribir
     * fetch(): `post()` manda un POST normal con el token CSRF.
     */
    const form = useForm<FormularioBeneficiario>({
        ci: beneficiario?.ci ?? '',
        complemento: beneficiario?.complemento ?? '',
        // Se guarda el ID del departamento, no el código.
        departamento_id: beneficiario?.departamento_id ?? ('' as number | ''),
        primerNombre: beneficiario?.primerNombre ?? '',
        segundoNombre: beneficiario?.segundoNombre ?? '',
        apellidoPaterno: beneficiario?.apellidoPaterno ?? '',
        apellidoMaterno: beneficiario?.apellidoMaterno ?? '',
        apellidoCasado: beneficiario?.apellidoCasado ?? '',
        fechaNacimiento: beneficiario?.fechaNacimiento ?? '',
        genero: beneficiario?.genero ?? '',
        nacionalidad: beneficiario?.nacionalidad ?? 'Boliviana',
        // El alta arranca en el Beni; la edición, con lo que tenía.
        domicilio_departamento_id: editando ? (beneficiario?.domicilio_departamento_id ?? null) : territorio.por_defecto,
        provincia_id: beneficiario?.provincia_id ?? null,
        municipio_id: beneficiario?.municipio_id ?? null,
        localidad_id: beneficiario?.localidad_id ?? null,
        direccion: beneficiario?.direccion ?? '',
        telefono: beneficiario?.telefono ?? '',
        email: beneficiario?.email ?? '',
        foto: null,
        quitar_foto: false,
        // Los formularios HTML solo saben GET y POST. Para que Laravel lo trate
        // como PUT hay que mandar este campo oculto: es lo que permite subir
        // archivos en una edición, cosa que router.put() no puede hacer.
        ...(editando ? { _method: 'put' as const } : {}),
    });

    const [vistaPrevia, setVistaPrevia] = useState<string | null>(beneficiario?.foto_url ?? null);
    const [errorFoto, setErrorFoto] = useState<string | null>(null);

    function elegirFoto(archivo: File | null) {
        setErrorFoto(null);

        if (!archivo) {
            return;
        }

        // Se comprueba en el navegador para no hacerle esperar al operador la
        // subida entera de un archivo que el servidor va a rechazar igual. Las
        // reglas de verdad están en GuardarBeneficiarioRequest y, como última
        // defensa, en StorageController::verificarPeso().
        const error = validar(archivo, { soloImagen: true });

        if (error) {
            setErrorFoto(error);

            return;
        }

        form.setData((datos) => ({ ...datos, foto: archivo, quitar_foto: false }));
        setVistaPrevia(URL.createObjectURL(archivo));
    }

    function quitarFoto() {
        form.setData((datos) => ({ ...datos, foto: null, quitar_foto: true }));
        setVistaPrevia(null);
    }

    // Cambiar un nivel vacía los de abajo: un municipio de otra provincia no queda elegido.
    const NIVELES = ['domicilio_departamento_id', 'provincia_id', 'municipio_id', 'localidad_id'] as const;

    function elegirLugar(nivel: (typeof NIVELES)[number], id: number | null) {
        if (form.data[nivel] === id) return;

        const debajo = NIVELES.slice(NIVELES.indexOf(nivel) + 1);
        form.setData((datos) => ({ ...datos, [nivel]: id, ...Object.fromEntries(debajo.map((n) => [n, null])) }));
    }

    const provincias = territorio.provincias.filter((p) => p.padre === form.data.domicilio_departamento_id);
    const municipios = territorio.municipios.filter((m) => m.padre === form.data.provincia_id);
    const localidades = territorio.localidades.filter((l) => l.padre === form.data.municipio_id);
    // Un departamento sin provincias cargadas se queda en el departamento.
    const conProvincias = provincias.length > 0;

    function enviar(e: FormEvent) {
        e.preventDefault();

        // POST en los dos casos: el _method de arriba es lo que convierte este
        // POST en un PUT del lado de Laravel.
        form.post(
            editando
                ? route('beneficiarios.update', beneficiario!.id)
                : route('beneficiarios.store'),
            { forceFormData: true },
        );
    }

    return (
        <form onSubmit={enviar}>
            <div className="grid gap-6 lg:grid-cols-3">
                {/* Los campos */}
                <Card className="h-fit lg:col-span-2">
                    <Seccion
                        numero={1}
                        icono={IdCard}
                        titulo="Documento de identidad"
                        descripcion="Tal como figura en la cédula."
                    >
                        <div className="grid gap-4 sm:grid-cols-4">
                            <Campo
                                etiqueta="Cédula de identidad"
                                htmlFor="ci"
                                obligatorio
                                error={form.errors.ci}
                                className="sm:col-span-2"
                            >
                                <Input
                                    id="ci"
                                    inputMode="numeric"
                                    autoFocus={!editando}
                                    pattern="[0-9]*"
                                    maxLength={30}
                                    value={form.data.ci}
                                    // Lo que no es dígito ni se escribe (también al pegar); el servidor lo valida igual.
                                    onChange={(e) => form.setData('ci', e.target.value.replace(/\D/g, ''))}
                                    aria-invalid={Boolean(form.errors.ci)}
                                />
                            </Campo>

                            <Campo
                                etiqueta="Complemento"
                                htmlFor="complemento"
                                error={form.errors.complemento}
                                ayuda="Solo si la cédula lo tiene"
                            >
                                <Input
                                    id="complemento"
                                    maxLength={5}
                                    value={form.data.complemento}
                                    // Se pasa a mayúscula mientras se escribe: así se
                                    // guarda, y así el operador ve desde el principio
                                    // lo que va a quedar.
                                    onChange={(e) =>
                                        form.setData('complemento', e.target.value.toUpperCase())
                                    }
                                />
                            </Campo>

                            <Campo
                                etiqueta="Expedido en"
                                htmlFor="departamento_id"
                                error={form.errors.departamento_id}
                            >
                                <Select
                                    id="departamento_id"
                                    value={form.data.departamento_id}
                                    onChange={(e) =>
                                        form.setData(
                                            'departamento_id',
                                            e.target.value === '' ? '' : Number(e.target.value),
                                        )
                                    }
                                >
                                    <option value="">—</option>
                                    {expedidos.map((opcion) => (
                                        <option key={opcion.value} value={opcion.value}>
                                            {opcion.label}
                                        </option>
                                    ))}
                                </Select>
                            </Campo>
                        </div>
                    </Seccion>

                    <Seccion
                        numero={2}
                        icono={UserRound}
                        titulo="Nombre"
                        // Se explica acá arriba y no campo por campo: es la razón
                        // de que sean cinco cajas y no una, y conviene que se lea
                        // antes de empezar a escribir.
                        descripcion="Va partido en cinco campos porque así viene en la cédula. El sistema lo arma al imprimir."
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Campo
                                etiqueta="Primer nombre"
                                htmlFor="primerNombre"
                                obligatorio
                                error={form.errors.primerNombre}
                            >
                                <Input
                                    id="primerNombre"
                                    value={form.data.primerNombre}
                                    onChange={(e) => form.setData('primerNombre', e.target.value.toUpperCase())}
                                    aria-invalid={Boolean(form.errors.primerNombre)}
                                />
                            </Campo>

                            <Campo
                                etiqueta="Segundo nombre"
                                htmlFor="segundoNombre"
                                error={form.errors.segundoNombre}
                                ayuda="Déjelo vacío si no tiene"
                            >
                                <Input
                                    id="segundoNombre"
                                    value={form.data.segundoNombre}
                                    onChange={(e) => form.setData('segundoNombre', e.target.value.toUpperCase())}
                                />
                            </Campo>

                            <Campo
                                etiqueta="Apellido paterno"
                                htmlFor="apellidoPaterno"
                                obligatorio
                                error={form.errors.apellidoPaterno}
                            >
                                <Input
                                    id="apellidoPaterno"
                                    value={form.data.apellidoPaterno}
                                    onChange={(e) => form.setData('apellidoPaterno', e.target.value.toUpperCase())}
                                    aria-invalid={Boolean(form.errors.apellidoPaterno)}
                                />
                            </Campo>

                            <Campo
                                etiqueta="Apellido materno"
                                htmlFor="apellidoMaterno"
                                error={form.errors.apellidoMaterno}
                            >
                                <Input
                                    id="apellidoMaterno"
                                    value={form.data.apellidoMaterno}
                                    onChange={(e) => form.setData('apellidoMaterno', e.target.value.toUpperCase())}
                                />
                            </Campo>

                            <Campo
                                etiqueta="Apellido de casada"
                                htmlFor="apellidoCasado"
                                error={form.errors.apellidoCasado}
                                // El «de» NO se escribe: lo agrega el sistema al
                                // armar el nombre. Guardado con el «de» adentro,
                                // buscar «Justiniano» no encontraría a la persona.
                                ayuda="Escríbalo sin el «de». El sistema lo agrega solo."
                                className="sm:col-span-2"
                            >
                                <Input
                                    id="apellidoCasado"
                                    value={form.data.apellidoCasado}
                                    onChange={(e) => form.setData('apellidoCasado', e.target.value.toUpperCase())}
                                />
                            </Campo>
                        </div>
                    </Seccion>

                    <Seccion numero={3} icono={User} titulo="Datos personales">
                        <div className="grid gap-4 sm:grid-cols-3">
                            <Campo
                                etiqueta="Fecha de nacimiento"
                                htmlFor="fechaNacimiento"
                                obligatorio
                                error={form.errors.fechaNacimiento}
                            >
                                <Input
                                    id="fechaNacimiento"
                                    type="date"
                                    // El navegador no deja elegir una fecha futura,
                                    // que es el error de tipeo más común —escribir
                                    // el año en curso en vez del de nacimiento—.
                                    // El servidor lo valida igual con `before:today`.
                                    max={fechaInput(new Date())}
                                    value={form.data.fechaNacimiento}
                                    onChange={(e) => form.setData('fechaNacimiento', e.target.value)}
                                    aria-invalid={Boolean(form.errors.fechaNacimiento)}
                                />
                            </Campo>

                            <Campo etiqueta="Género" htmlFor="genero" error={form.errors.genero}>
                                <Select
                                    id="genero"
                                    value={form.data.genero}
                                    onChange={(e) => form.setData('genero', e.target.value)}
                                >
                                    <option value="">—</option>
                                    <option value="masculino">Masculino</option>
                                    <option value="femenino">Femenino</option>
                                </Select>
                            </Campo>

                            <Campo
                                etiqueta="Nacionalidad"
                                htmlFor="nacionalidad"
                                error={form.errors.nacionalidad}
                            >
                                <Input
                                    id="nacionalidad"
                                    value={form.data.nacionalidad}
                                    onChange={(e) => form.setData('nacionalidad', e.target.value)}
                                />
                            </Campo>
                        </div>
                    </Seccion>

                    <Seccion
                        numero={4}
                        icono={Phone}
                        titulo="Contacto"
                        descripcion="Todo opcional, pero el teléfono sirve para avisar cuando el carnet está listo."
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Campo etiqueta="Teléfono" htmlFor="telefono" obligatorio error={form.errors.telefono}>
                                <Input
                                    id="telefono"
                                    inputMode="tel"
                                    value={form.data.telefono}
                                    onChange={(e) => form.setData('telefono', e.target.value)}
                                    aria-invalid={Boolean(form.errors.telefono)}
                                />
                            </Campo>

                            <Campo etiqueta="Correo electrónico" htmlFor="email" error={form.errors.email}>
                                <Input
                                    id="email"
                                    type="email"
                                    value={form.data.email}
                                    onChange={(e) => form.setData('email', e.target.value)}
                                />
                            </Campo>

                        </div>
                    </Seccion>

                    <Seccion
                        numero={5}
                        icono={House}
                        titulo="Domicilio"
                        descripcion="Dónde vive. La localidad y la provincia se imprimen en el carnet."
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Campo
                                etiqueta="Departamento"
                                htmlFor="domicilio_departamento_id"
                                obligatorio
                                error={form.errors.domicilio_departamento_id}
                            >
                                <SelectorConBusqueda
                                    id="domicilio_departamento_id"
                                    opciones={territorio.departamentos}
                                    valor={form.data.domicilio_departamento_id}
                                    onCambiar={(id) => elegirLugar('domicilio_departamento_id', id)}
                                    placeholder="Elija el departamento"
                                    invalido={Boolean(form.errors.domicilio_departamento_id)}
                                />
                            </Campo>

                            <Campo
                                etiqueta="Provincia"
                                htmlFor="provincia_id"
                                obligatorio={conProvincias}
                                error={form.errors.provincia_id}
                                ayuda={conProvincias || !form.data.domicilio_departamento_id ? undefined : 'Sin provincias cargadas: anote el lugar en la dirección.'}
                            >
                                <SelectorConBusqueda
                                    id="provincia_id"
                                    opciones={provincias}
                                    valor={form.data.provincia_id}
                                    onCambiar={(id) => elegirLugar('provincia_id', id)}
                                    placeholder={conProvincias ? 'Elija la provincia' : '—'}
                                    invalido={Boolean(form.errors.provincia_id)}
                                />
                            </Campo>

                            <Campo
                                etiqueta="Municipio"
                                htmlFor="municipio_id"
                                obligatorio={conProvincias}
                                error={form.errors.municipio_id}
                            >
                                <SelectorConBusqueda
                                    id="municipio_id"
                                    opciones={municipios}
                                    valor={form.data.municipio_id}
                                    onCambiar={(id) => elegirLugar('municipio_id', id)}
                                    placeholder={form.data.provincia_id ? 'Elija el municipio' : 'Primero la provincia'}
                                    invalido={Boolean(form.errors.municipio_id)}
                                />
                            </Campo>

                            <Campo
                                etiqueta="Localidad"
                                htmlFor="localidad_id"
                                obligatorio={conProvincias}
                                error={form.errors.localidad_id}
                                ayuda="La ciudad o la comunidad donde vive."
                            >
                                <SelectorConBusqueda
                                    id="localidad_id"
                                    opciones={localidades}
                                    valor={form.data.localidad_id}
                                    onCambiar={(id) => elegirLugar('localidad_id', id)}
                                    placeholder={form.data.municipio_id ? 'Elija la localidad' : 'Primero el municipio'}
                                    invalido={Boolean(form.errors.localidad_id)}
                                />
                            </Campo>

                            <Campo
                                etiqueta="Dirección"
                                htmlFor="direccion"
                                error={form.errors.direccion}
                                ayuda="Barrio, calle y número."
                                className="sm:col-span-2"
                            >
                                <Textarea
                                    id="direccion"
                                    rows={2}
                                    value={form.data.direccion}
                                    onChange={(e) => form.setData('direccion', e.target.value)}
                                />
                            </Campo>
                        </div>
                    </Seccion>
                </Card>

                {/* La vista previa */}
                <div className="lg:col-span-1">
                    {/*
                        sticky + top-20: la tarjeta acompaña el scroll y queda
                        debajo de la barra superior del panel. Así el operador ve
                        cómo va quedando la ficha mientras carga los campos de
                        abajo, que es justamente cuando ya no la tendría a la
                        vista.
                    */}
                    <Card className="lg:sticky lg:top-20">
                        <CardContent className="space-y-5 pt-5">
                            <Retrato
                                url={vistaPrevia}
                                aceptaImagen={aceptaImagen}
                                ayudaPeso={ayudaPeso}
                                error={errorFoto ?? form.errors.foto}
                                onElegir={elegirFoto}
                                onQuitar={quitarFoto}
                            />

                            <div className="space-y-3 border-t border-border pt-4 text-sm">
                                <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                    Así va a quedar
                                </p>

                                <Compuesto
                                    etiqueta="Nombre completo"
                                    valor={componerNombre(form.data)}
                                    vacio="Cargue el nombre y los apellidos"
                                />

                                <Compuesto
                                    etiqueta="Documento"
                                    valor={componerDocumento(form.data, expedidos)}
                                    vacio="Cargue la cédula"
                                    mono
                                />

                                <Compuesto
                                    etiqueta="Edad"
                                    valor={
                                        form.data.fechaNacimiento
                                            ? `${edadEnAnios(form.data.fechaNacimiento)} años · ${fecha(form.data.fechaNacimiento)}`
                                            : ''
                                    }
                                    vacio="Cargue la fecha de nacimiento"
                                />
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>

            {/*
                BARRA DE ACCIONES FIJA AL PIE.
            */}
            <div className="sticky bottom-0 -mx-4 mt-6 border-t border-border bg-background/95 px-4 py-3 backdrop-blur sm:-mx-6 sm:px-6">
                <div className="flex flex-wrap items-center justify-end gap-2">
                    <p className="mr-auto text-xs text-muted-foreground">
                        Los campos marcados con
                        <span className="mx-0.5 text-destructive">*</span>
                        son obligatorios.
                    </p>

                    <Button
                        type="button"
                        variant="ghost"
                        disabled={form.processing}
                        onClick={() =>
                            router.visit(
                                editando
                                    ? route('beneficiarios.show', beneficiario!.id)
                                    : route('beneficiarios.index'),
                            )
                        }
                    >
                        Cancelar
                    </Button>

                    <Button type="submit" disabled={form.processing}>
                        {form.processing
                            ? 'Guardando…'
                            : editando
                              ? 'Guardar cambios'
                              : 'Registrar beneficiario'}
                    </Button>
                </div>
            </div>
        </form>
    );
}

/**
 * Un bloque del formulario: número, icono, título y los campos debajo.
 */
function Seccion({
    numero,
    icono: Icono,
    titulo,
    descripcion,
    children,
}: {
    numero: number;
    icono: typeof User;
    titulo: string;
    descripcion?: string;
    children: ReactNode;
}) {
    return (
        <section className={cn('p-5', numero > 1 && 'border-t border-border')}>
            <div className="mb-4 flex items-start gap-3">
                <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                    <Icono className="size-4" />
                </span>

                <div className="min-w-0">
                    <h2 className="font-semibold">
                        <span className="mr-1.5 text-muted-foreground">{numero}.</span>
                        {titulo}
                    </h2>
                    {descripcion && (
                        <p className="mt-0.5 text-sm text-muted-foreground">{descripcion}</p>
                    )}
                </div>
            </div>

            {children}
        </section>
    );
}

/**
 * La fotografía, recortada en círculo como sale en el carnet.
 */
function Retrato({
    url,
    aceptaImagen,
    ayudaPeso,
    error,
    onElegir,
    onQuitar,
}: {
    url: string | null;
    aceptaImagen: string;
    ayudaPeso: string;
    error?: string;
    onElegir: (archivo: File | null) => void;
    onQuitar: () => void;
}) {
    return (
        <div className="space-y-3 text-center">
            <div className="mx-auto flex size-32 items-center justify-center overflow-hidden rounded-full border-2 border-dashed border-border bg-muted">
                {url ? (
                    <img src={url} alt="Fotografía del beneficiario" className="size-full object-cover" />
                ) : (
                    <Camera className="size-8 text-muted-foreground" aria-hidden />
                )}
            </div>

            {/*
                El <input type="file"> nativo se esconde y se dispara desde el
                <label>. Es el único control que no se puede estilar de verdad:
                cada navegador dibuja su propio botón, con su propio texto y en su
                propio idioma. Con el label queda un botón igual al resto del
                sistema y en español siempre.
            */}
            <label
                htmlFor="foto"
                className="inline-flex cursor-pointer items-center gap-2 rounded-md border border-border bg-card px-3 py-2 text-sm font-medium transition-colors hover:bg-secondary"
            >
                <Camera className="size-4" />
                {url ? 'Cambiar fotografía' : 'Subir fotografía'}
            </label>

            <input
                id="foto"
                type="file"
                accept={aceptaImagen}
                className="sr-only"
                onChange={(e) => onElegir(e.target.files?.[0] ?? null)}
            />

            {url && (
                <Button type="button" variant="ghost" size="sm" onClick={onQuitar}>
                    <X className="size-4" />
                    Quitar
                </Button>
            )}

            {error ? (
                <p className="text-sm text-destructive" role="alert">
                    {error}
                </p>
            ) : (
                <p className="text-xs text-muted-foreground">
                    Se imprime en el carnet. JPG, PNG o WEBP, {ayudaPeso}.
                </p>
            )}
        </div>
    );
}

/** Un renglón de la vista previa: lo compuesto, o el aviso de qué falta. */
function Compuesto({
    etiqueta,
    valor,
    vacio,
    mono = false,
}: {
    etiqueta: string;
    valor: string;
    vacio: string;
    mono?: boolean;
}) {
    return (
        <div>
            <p className="text-xs text-muted-foreground">{etiqueta}</p>

            {valor ? (
                <p className={mono ? 'font-mono text-sm font-medium' : 'font-medium'}>{valor}</p>
            ) : (
                // El hueco dice QUÉ FALTA en vez de quedar en blanco: un espacio
                // vacío parece un error del sistema, y esto es una instrucción.
                <p className="text-sm italic text-muted-foreground/70">{vacio}</p>
            )}
        </div>
    );
}

// Las tres composiciones de la vista previa.

function componerNombre(datos: FormularioBeneficiario): string {
    const partes = [
        datos.primerNombre,
        datos.segundoNombre,
        datos.apellidoPaterno,
        datos.apellidoMaterno,
    ];

    // El «de» se agrega acá, igual que en el modelo: se guarda sin él para que
    // buscar «Justiniano» encuentre a quien figura como «de Justiniano».
    if (datos.apellidoCasado.trim()) {
        partes.push(`de ${datos.apellidoCasado.trim()}`);
    }

    return partes
        .map((parte) => parte.trim())
        .filter(Boolean)
        .join(' ');
}

function componerDocumento(
    datos: FormularioBeneficiario,
    expedidos: { value: number; label: string }[],
): string {
    if (!datos.ci.trim()) {
        return '';
    }

    const cedula = datos.complemento.trim()
        ? `${datos.ci.trim()}-${datos.complemento.trim()}`
        : datos.ci.trim();

    /*
     * El código sale de la etiqueta del elegido —«BN — Beni»— porque el
     * formulario guarda el ID: es el mismo dato que el servidor va a imprimir,
     * y traerlo aparte sería una tercera copia de la misma lista.
     */
    const codigo = expedidos
        .find((o) => o.value === datos.departamento_id)
        ?.label.split('—')[0]
        .trim();

    return [cedula, codigo].filter(Boolean).join(' ');
}

/*
 * La edad NO se calcula acá: vive en `lib/utils.ts`, junto a `fecha()`.
 */
