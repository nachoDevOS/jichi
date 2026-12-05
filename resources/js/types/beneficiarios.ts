import type { EnlaceDirecto } from '@/components/panel/comunes/ficha';

import type { CupoVigente } from '@/types/carnets';
import type { EstadoAprovechamiento, EstadoCarnet, EstadoFaena, EstadoGuia, TipoActor } from '@/types';

/**
 * Tipos del módulo Beneficiarios.
 */

/**
 * Una fila de la tabla del padrón.
 */
export interface BeneficiarioFila {
    id: number;

    // --- Columna «Beneficiario»
    foto_url: string | null;
    nombreCompleto: string;
    /** Ya armado por el modelo: «1234567-1A BN». */
    documento_identidad: string;

    // --- Columna «Datos»
    genero: string | null;
    telefono: string | null;
    fechaNacimiento: string | null;
    /**
     * Años CUMPLIDOS, calculados por el servidor.
     */
    edad: number | null;
    /** Cuándo se cargó la fila. Un MOMENTO: se muestra con fechaHora() y hace(). */
    registrado_en: string | null;
}

/**
 * La ficha completa.
 */
/** Su cuenta del portal /mi-cuenta. Null si nunca se la dieron. */
export interface AccesoPortal {
    activo: boolean;
    /** Todavía con la clave temporal de ventanilla. */
    debe_cambiar_password: boolean;
    ultimo_acceso: string | null;
    creada: string | null;
}

export interface BeneficiarioFicha {
    id: number;
    ci: string;
    complemento: string | null;
    /**
     * El departamento donde se expidió la cédula. Es lo ÚNICO que se guarda: el
     * código —«BN»— llega ya armado dentro de `documento_identidad`.
     */
    departamento_id: number | null;
    primerNombre: string;
    segundoNombre: string | null;
    apellidoPaterno: string;
    apellidoMaterno: string | null;
    /** Se guarda SIN el «de»: lo agrega el modelo al armar el nombre. */
    apellidoCasado: string | null;
    nombreCompleto: string;
    documento_identidad: string;
    fechaNacimiento: string | null;
    genero: string | null;
    nacionalidad: string | null;
    direccion: string | null;
    /** Los ids del domicilio: solo en la edición. */
    domicilio_departamento_id?: number | null;
    provincia_id?: number | null;
    municipio_id?: number | null;
    localidad_id?: number | null;
    /** Los nombres del domicilio: solo en la ficha. */
    domicilio?: DomicilioBeneficiario;
    telefono: string | null;
    email: string | null;
    foto_url: string | null;
    registrado: string | null;
}

/** El domicilio, de Territorio. `lugar` = localidad o municipio; `region` = provincia o departamento. */
export interface DomicilioBeneficiario {
    departamento: string | null;
    provincia: string | null;
    municipio: string | null;
    localidad: string | null;
    lugar: string | null;
    region: string | null;
}

/** Una opción del selector en cascada: `padre` es el id del nivel de arriba. */
export interface OpcionDomicilio {
    value: number;
    label: string;
    padre?: number;
}

/** Las cuatro listas del domicilio, para el formulario. */
export interface TerritorioDomicilio {
    departamentos: OpcionDomicilio[];
    provincias: OpcionDomicilio[];
    municipios: OpcionDomicilio[];
    localidades: OpcionDomicilio[];
    /** El Beni: con el que arranca el alta. */
    por_defecto: number | null;
}

/** Lo que el formulario de alta y edición manda de vuelta. */
export interface FormularioBeneficiario {
    ci: string;
    complemento: string;
    /** El id del departamento. Vacío cuando no se declaró. */
    departamento_id: number | '';
    primerNombre: string;
    segundoNombre: string;
    apellidoPaterno: string;
    apellidoMaterno: string;
    apellidoCasado: string;
    fechaNacimiento: string;
    genero: string;
    nacionalidad: string;
    domicilio_departamento_id: number | null;
    provincia_id: number | null;
    municipio_id: number | null;
    localidad_id: number | null;
    direccion: string;
    telefono: string;
    email: string;
    /** El archivo elegido. Null mientras no se toque el campo. */
    foto: File | null;
    /** Marca que la foto guardada hay que borrarla. Solo en edición. */
    quitar_foto: boolean;
    /** Inertia lo usa para simular el PUT desde un formulario con archivos. */
    _method?: 'put';
}

/**
 * El resumen de un carnet que muestra la ficha del beneficiario.
 */
export interface CarnetResumen {
    id: number;
    /** En grupos de cuatro, con guion: «EFGT-96R4-CJ42-AHYJ». Se guarda sin separadores. */
    codigo: string;
    /** El nombre del catálogo: «Carnet de Pescador». Es texto, no una regla. */
    tipo: string | null;
    /** La regla: de acá cuelga qué puede emitir y si lleva cupo. */
    tipo_actor: TipoActor;
    tipo_actor_etiqueta: string;
    tipo_actor_color: string;
    /** La que certificó al beneficiario. Se imprime en la tarjeta. */
    asociacion: string | null;
    /**
     * Los kilos impresos en el plástico, o null si es comercializador.
     */
    cupo_kg: number | null;
    /** El número del libro, «00001». Null hasta la firma. */
    registro: string | null;
    aprovechamiento_id: number | null;
    /** Si hoy puede colgar faenas (pescador) o guías (comercializador). */
    puede_emitir: boolean;
    /** Por qué no puede emitir. `null` cuando sí puede. */
    motivo_sin_permisos: string | null;
    /** Negativo si ya venció; null sin fecha. */
    dias_para_vencer: number | null;
    fecha_solicitud: string | null;
    estado: EstadoCarnet;
    estado_etiqueta: string;
    estado_color: string;
    vigente: boolean;
    monto: number;
    /** Lo que falta pagar en SIREB: el monto mientras esté pendiente. */
    saldo_pendiente: number;
    fecha_emision: string | null;
    fecha_vencimiento: string | null;
    /** Firmado, no revocado y con la autorización viva. */
    puede_imprimirse: boolean;
    pdf_enlace: EnlaceDirecto | null;
}

/**
 * Una BOLSA MADRE de la persona: el cupo anual en kilos.
 */
export interface CupoResumen {
    id: number;
    /** La escala: la etiqueta de la tarifa de SIREB, copiada al otorgar. */
    descripcion: string | null;
    volumen_total_kg: number;
    /** Los kilos que sale cada faena, fijos: las faenas no descuentan. */
    kilos_disponibles: number;
    estado: EstadoAprovechamiento;
    estado_etiqueta: string;
    estado_color: string;
    vigente: boolean;
    /** Si pasó por la firma. En `false` es un volumen pedido. */
    ya_fue_aprobado: boolean;
    saldo_pendiente: number;
    fecha_solicitud: string | null;
    /** El día que lo firmaron. `null` mientras no esté aprobado. */
    fecha_emision: string | null;
    fecha_vencimiento: string | null;
    /** Las guías que le compraron, de la más vieja a la más nueva: cada una descontó sus kilos. */
    ventas: VentaDelCupo[];
}

export interface VentaDelCupo {
    id: number;
    numero_legible: string;
    comprador: string | null;
    kilos: number;
    fecha: string | null;
    /** Pendiente: los kilos ya bajaron, pero vuelven si se elimina. */
    pendiente: boolean;
}

/** Una salida del pescador, en su ficha. */
export interface FaenaDelBeneficiario {
    id: number;
    carnet_id: number;
    numero_legible: string;
    kilos_extraidos: number;
    estado: EstadoFaena;
    estado_etiqueta: string;
    estado_color: string;
    vigente: boolean;
    caducada: boolean;
    monto: number;
    /** Lo que falta cobrar, solo si todavía admite depósitos. */
    debe: number;
    fecha_solicitud: string | null;
    fecha_salida: string | null;
    fecha_desembarque: string | null;
    embarcacion: string | null;
    propietario: string | null;
    comandante_barco: string | null;
    matricula_naval: string | null;
    region_desde: string | null;
    region_hasta: string | null;
    /** Firmada: recién ahí se imprime el permiso. */
    ya_fue_aprobada: boolean;
    /** Firmada y no revocada: recién ahí se imprime el permiso. */
    puede_imprimirse: boolean;
    /** El PDF guardado, para abrirlo directo de S3; null si todavía no hay. */
    pdf_enlace: EnlaceDirecto | null;
}

/** Un traslado del comercializador, en su ficha. */
export interface GuiaDelBeneficiario {
    id: number;
    carnet_id: number;
    numero_legible: string;
    /** «Trinidad → Santa Cruz». */
    ruta: string;
    origen: string | null;
    destino: string | null;
    /** A qué pescador le compró. */
    pescador: string | null;
    ya_fue_aprobada: boolean;
    pdf_enlace: EnlaceDirecto | null;
    peso_total_kg: number;
    estado: EstadoGuia;
    estado_etiqueta: string;
    estado_color: string;
    vigente: boolean;
    caducada: boolean;
    monto: number;
    debe: number;
    fecha_solicitud: string | null;
    /** Un MOMENTO: la guía vale por horas. Se muestra con fechaHora(). */
    fecha_vencimiento: string | null;
}

/** Un recibo que se llevó la persona. */
export interface ReciboDelBeneficiario {
    id: number;
    numero: string;
    concepto: string | null;
    monto_total: number;
    /** Un MOMENTO. */
    emitido_en: string | null;
    /** El PDF guardado, para abrirlo directo de S3; null si todavía no hay. */
    pdf_enlace: EnlaceDirecto | null;
}

/**
 * Un carnet vigente, tal como lo devuelve el autocompletado.
 */
export interface CarnetVigenteSugerido {
    id: number;
    codigo: string;
    /** El número del libro, «00003». */
    registro: string | null;
    tipo: string | null;
    fecha_vencimiento: string | null;
    /** El tramo del cupo, «301 Kg Hasta 500 Kg». Null si no lleva cupo. */
    capacidad: string | null;
    /** Lo otorgado en el cupo. Null si no lleva cupo. */
    volumen_total_kg: number | null;
    tipo_actor: TipoActor;
    tipo_actor_etiqueta: string;
    /** La sigla del gremio que lo avala (o el nombre si no tiene sigla). */
    asociacion: string | null;
    asociacion_nombre: string | null;
    /** Exige además una autorización aprobada y en fecha, no solo que sea de pescador. */
    puede_emitir_faenas: boolean;
    puede_emitir_guias: boolean;

    /** Los kilos que sale cada faena, fijos. Null si el carnet no lleva autorización. */
    kilos_disponibles: number | null;
}

/** Una coincidencia del autocompletado de los formularios de emisión. */
export interface BeneficiarioSugerido {
    id: number;
    nombreCompleto: string;
    documento_identidad: string;
    foto_url: string | null;

    /*
     * El domicilio, que se imprime en el carnet debajo de la asociación.
     *
     * Sale de la FICHA del beneficiario y no del formulario de emisión: son
     * datos del padrón. Si están mal, se corrigen editando a la persona.
     */
    localidad: string | null;
    provincia: string | null;
    direccion: string | null;

    /**
     * Sus credenciales vigentes. Vacío si no tiene ninguna, y en ese caso lo
     * que corresponde es emitirle una antes de cualquier otra cosa.
     */
    carnets_vigentes: CarnetVigenteSugerido[];

    /**
     * Sus bolsas madre EN CURSO, las que pueden respaldar un carnet nuevo.
     * Solo las mandan las pantallas que las necesitan —emitir un carnet—; en
     * las demás llega `undefined`. Normalmente es una: la regla deja una sola
     * en curso por persona.
     */
    cupos_elegibles?: CupoVigente[];
    /** Para la guía: sus autorizaciones aprobadas y en fecha, de las que se le puede comprar. */
    autorizaciones_vendibles?: AutorizacionVendible[];
    /** Si se la buscó por el código de su autorización: cuál. */
    autorizacion_buscada_id?: number | null;
    /** Si no se le puede comprar por él (nunca pagó una faena) y no por la autorización. */
    motivo_sin_venta?: string | null;
}

/** Una autorización de la que un comercializador le puede comprar pescado al pescador. */
export interface AutorizacionVendible {
    id: number;
    /** El N° del talonario: «000012». */
    numero: string;
    /** La etiqueta de la escala: «801 kg hasta 1000 kg». */
    escala: string | null;
    volumen_total_kg: number;
    /** Lo que le queda: las guías lo bajan al registrarse. */
    kilos_disponibles: number;
    fecha_vencimiento: string | null;
}
