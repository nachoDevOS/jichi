import type { EnlaceDirecto } from '@/components/panel/comunes/ficha';

import type { EstadoCarnet, OrigenTramite, TipoActor } from '@/types';
import type { VentaSireb } from '@/types/aprovechamientos';

/**
 * Tipos del módulo Carnets — la credencial anual.
 */

/** Un carnet, tal como lo pintan el listado y la ficha. */
export interface CarnetFila {
    id: number;
    beneficiario_id: number;
    beneficiario: string | null;

    /** En grupos de cuatro, con guion: «EFGT-96R4-CJ42-AHYJ». Se guarda sin separadores. */
    codigo: string;

    /**
     * El número del libro, «00001»: correlativo por gestión y compartido entre
     * las dos actividades. Null hasta que el carnet se aprueba.
     */
    registro: string | null;
    gestion: number | null;

    /** El nombre del catálogo: «Carnet de Pescador». Es texto, no una regla. */
    tipo: string | null;
    /** La regla: de acá cuelga qué puede emitir y si lleva cupo. */
    tipo_actor: TipoActor;
    tipo_actor_etiqueta: string;
    tipo_actor_color: string;
    /** El nombre completo del gremio. La sigla va aparte: es para lo angosto. */
    asociacion: string | null;
    asociacion_sigla: string | null;

    /** Van juntos en la celda del nombre, como en el listado de cupos. */
    foto_url: string | null;
    documento: string | null;

    /** Los kilos impresos en el carnet. Null en un comercializador. */
    cupo_kg: number | null;

    /** Cuándo se cargó la fila. Un MOMENTO: se muestra con fechaHora() y hace(). */
    registrado_en: string | null;
    /** Desde dónde se registró: ventanilla, portal web o app. */
    origen_tramite: OrigenTramite | null;
    origen_tramite_etiqueta: string | null;

    /** El recibo. Existe desde que SIREB confirmó el pago; null mientras está pendiente. */
    recibo_id: number | null;
    recibo_numero: string | null;
    /** El PDF guardado, para abrirlo directo de S3; null si todavía no hay. */
    pdf_enlace: EnlaceDirecto | null;
    recibo_enlace: EnlaceDirecto | null;

    estado: EstadoCarnet;
    estado_etiqueta: string;
    estado_color: string;
    vigente: boolean;
    /** Corregir y eliminar: solo sobre el borrador. */
    puede_editarse: boolean;
    puede_eliminarse: boolean;
    /** Si pasó por la firma. */
    ya_fue_aprobado: boolean;
    /** Aprobado, pero su autorización fue revocada: no habilita nada. */
    sin_efecto: boolean;
    /** Firmado, no revocado y con la autorización viva. */
    puede_imprimirse: boolean;
    /** Negativo si ya venció. Null si no tiene fecha. */
    dias_para_vencer: number | null;

    puede_emitir_faenas: boolean;
    puede_emitir_guias: boolean;
    /** Por qué no habilita todavía. `null` cuando sí habilita. */
    motivo_sin_permisos: string | null;

    monto: number;
    /** El cobro está en SIREB: su liquidación, y si se puede preguntar por el pago. */
    sireb: VentaSireb | null;
    puede_verificar_pago: boolean;
    /** Pendiente, con la liquidación registrada y sin pago cargado. SIREB lo confirma al cargar. */
    puede_cargar_pago: boolean;

    /** Un DÍA, no un instante: llega como 'AAAA-MM-DD' y se muestra con fecha(). */
    /** El día que se pidió. La emisión la escribe la aprobación. */
    fecha_solicitud: string | null;
    fecha_emision: string | null;
    fecha_vencimiento: string | null;
}

/** El carnet con el detalle que solo pinta la ficha. */
/** Una faena emitida con el carnet, para la lista de la ficha. */
export interface FaenaDelCarnet {
    id: number;
    numero_legible: string;
    kilos_extraidos: number;
    estado_etiqueta: string;
    estado_color: string;
    vigente: boolean;
    region_desde: string | null;
    region_hasta: string | null;
    fecha_solicitud: string | null;
    fecha_salida: string | null;
    fecha_desembarque: string | null;
}

/** Una guía en la ficha del carnet de comercializador. */
export interface GuiaDelCarnet {
    id: number;
    numero_legible: string;
    estado_etiqueta: string;
    estado_color: string;
    vigente: boolean;
    origen: string;
    destino: string;
    peso_total_kg: number;
    es_piscicultura: boolean;
    /** Momentos, no días: los cinco días se cuentan con hora. */
    fecha_emision: string | null;
    fecha_vencimiento: string | null;
}

export interface CarnetFicha extends CarnetFila {
    /** Solo el APROBADO: ver EstadoCarnet::permiteRevocacion(). */
    puede_revocarse: boolean;

    /** Los dos respaldos de la emisión, listos para abrir. */
    archivo_ci_url: string | null;
    archivo_asociacion_url: string | null;

    documento_identidad: string | null;
    /** La localidad (o el municipio) y la provincia (o el departamento) del domicilio. */
    localidad: string | null;
    provincia: string | null;
    /** El nombre completo de la asociación; en la tira del carnet va la sigla. */
    asociacion_nombre: string | null;

    /**
     * La bolsa madre que respalda el cupo impreso. Null en un comercializador.
     */
    cupo: {
        id: number;
        descripcion: string | null;
        volumen_total_kg: number;
        kilos_disponibles: number;
        vigente: boolean;
        estado_etiqueta: string;
        estado_color: string;
        /** Sin firma es un volumen pedido. */
        ya_fue_aprobado: boolean;
        fecha_solicitud: string | null;
        fecha_emision: string | null;
        fecha_vencimiento: string | null;
    } | null;
}

/** El carnet tal como lo abre el formulario de CORRECCIÓN. */
export interface CarnetEnCorreccion {
    id: number;
    codigo: string;

    /** Solo para mostrar: el titular y la actividad no se corrigen. */
    beneficiario: string | null;
    documento: string | null;
    foto_url: string | null;
    tipo_actor: TipoActor;
    tipo_actor_etiqueta: string;

    asociacion_id: number;
    /** Precio de hoy de su actividad en SIREB, de referencia. null si SIREB no responde o no hay una sola tarifa. */
    precio: number | null;
    aprovechamiento_id: number | null;
    fecha_solicitud: string | null;

    /** Lo ya adjuntado, para poder mirarlo antes de reemplazarlo. */
    archivo_ci_url: string | null;
    archivo_asociacion_url: string | null;

    cupos_elegibles: CupoVigente[];
}

/** Una asociación elegible en el formulario de emisión. */
/** El carnet revocado que se repone, para precargar el formulario. */
export interface ReposicionDeCarnet {
    registro: string | null;
    codigo: string | null;
    asociacion_id: number;
    tipo_actor: TipoActor;
    aprovechamiento_id: number | null;
}

export interface AsociacionElegible {
    id: number;
    nombre: string;
    sigla: string | null;
}

/**
 * El cupo vigente de la persona elegida, si lo tiene.
 */
export interface CupoVigente {
    id: number;
    /** El tramo: «201 Kg Hasta 300 Kg». */
    descripcion: string | null;
    volumen_total_kg: number;
    kilos_disponibles: number;
    fecha_vencimiento: string | null;
    estado_etiqueta: string;
    estado_color: string;
    /** Si además ya autoriza a pescar. Un pendiente respalda el carnet igual. */
    habilita_faenas: boolean;
}


/** El precio del carnet de cada actividad en SIREB; null si no tiene una sola tarifa activa. */
export type PreciosCarnet = Record<TipoActor, { etiqueta: string; monto: number } | null>;
