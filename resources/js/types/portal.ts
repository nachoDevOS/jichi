import type { OrigenTramite } from '@/types';
import type { TerritorioDomicilio } from '@/types/beneficiarios';

/**
 * Tipos del portal del beneficiario (/mi-cuenta). Los arma App\Support\ResumenPortal.
 */

/** Lo común a los cuatro documentos, tal como lo ve su titular. */
interface PapelBase {
    tipo: string;
    /** «EFGT-96R4-CJ42-AHYJ», o null si todavía no se emitió. */
    codigo: string | null;
    /** Ruta de /verificar para ese código: la misma página que abre el QR. */
    verificar: string | null;
    /** Con este código se paga en SIREB. Null si todavía no se registró allá. */
    codigo_pago: string | null;
    /** Ofrece «Pagar por QR»: cobro sin pago en la última consulta. Al abrirlo se vuelve a preguntar a SIREB. */
    puede_pagar_qr: boolean;
    /**
     * «Anular pedido» (27/11/2026): su faena o guía pendiente, pedida en línea (app o web) y sin un
     * pago cargado. Lo calcula el servidor (AnularPedidoService::sePuede); al anular, vuelve a mirar SIREB.
     */
    puede_anular?: boolean;
    /** El PDF, solo si vale hoy; null si no se imprime. */
    descargar: string | null;
    /** El PDF con «NO VÁLIDO», solo de lo abierto: se ve, no se descarga. */
    vista_previa: string | null;
    estado_etiqueta: string;
    estado_color: string;
    /** Desde dónde se registró (OrigenTramite): ventanilla, portal web o app. */
    origen_tramite: OrigenTramite | null;
    origen_tramite_etiqueta: string | null;
    vigente: boolean;
    /** Pendiente de pago: todavía no vale. */
    en_tramite: boolean;
    /** Qué le falta a un trámite abierto, ya redactado por el servidor. Null si no está abierto. */
    siguiente_paso: string | null;
    /** Dónde está en el circuito, para la línea de avance. Null si no está abierto. */
    etapa: 'pago' | null;
    /** En qué está el pago en SIREB. Null si no está abierto. */
    pago: 'sin_pago' | 'revision' | 'validado' | 'caida' | null;
    /**
     * SIREB rechazó su depósito ANTES de aprobarlo (webhook `pago_rechazado`, 03/12/2026): sigue
     * pendiente y lo corrige Recaudaciones. Campo aparte para no sumarle un valor a `pago` (la app).
     */
    pago_rechazado: boolean;
    /** Dónde va en «Mis papeles». Null si está abierto: eso va en «En curso». */
    situacion: 'vigente' | 'vencido' | 'revocado' | null;
    /** Hasta cuándo vale (o valió). La guía trae hora: vale por horas. */
    vence_el: string | null;
    /** Solo de lo vigente: para «faltan N días» y «vence pronto». */
    dias_restantes: number | null;
    /** Por qué ya no vale: revocado o sin efecto. */
    motivo_baja: string | null;
    /** Lo que falta pagar en SIREB. */
    debe: number;
}

export interface AprovechamientoPortal extends PapelBase {
    clase: 'aprovechamiento';
    escala: string | null;
    volumen_total_kg: number;
    ya_fue_aprobado: boolean;
    kilos_disponibles: number;
    fecha_solicitud: string | null;
    fecha_vencimiento: string | null;
}

export interface CarnetPortal extends PapelBase {
    clase: 'carnet';
    tipo_actor: 'pescador' | 'comercializador';
    asociacion: string | null;
    cupo_kg: number | null;
    fecha_emision: string | null;
    fecha_vencimiento: string | null;
}

export interface FaenaPortal extends PapelBase {
    clase: 'faena';
    numero: string;
    kilos: number;
    embarcacion: string | null;
    region: string | null;
    fecha_salida: string | null;
    fecha_desembarque: string | null;
}

export interface GuiaPortal extends PapelBase {
    clase: 'guia';
    numero: string;
    ruta: string;
    kilos: number;
    /** El pescador que vendió: de su autorización se descontaron los kilos. */
    pescado_de: string | null;
    autorizacion_numero: string | null;
    /** Un MOMENTO, con hora: la guía vale por horas. */
    fecha_vencimiento: string | null;
}

export type PapelPortal = AprovechamientoPortal | CarnetPortal | FaenaPortal | GuiaPortal;

/** «Puede tramitar» del inicio (`App\Support\TramitesDisponibles`). */
export interface TramiteDisponible {
    clase: PapelPortal['clase'];
    titulo: string;
    disponible: boolean;
    detalle: string;
    /** Dónde se pide: `en_linea` (portal y app) o `ventanilla`. Ver TramitesDisponibles::EN_LINEA. */
    canal: 'en_linea' | 'ventanilla';
}

/** Una opción de los enums de la guía (medio, tipo de transporte, condición). */
export interface OpcionPortal {
    value: string;
    label: string;
}

/** Lo que muestra «Pedir guía de transporte» (PedirGuiaService::datos). */
export interface PedidoGuia {
    puede: boolean;
    motivo: string | null;
    carnet: { numero: string | null; asociacion: string | null; vence: string | null } | null;
    /** Solo los activos en SIREB; el precio es de referencia. */
    productos: { id: string; nombre: string; precio_kg: number }[];
    condiciones: OpcionPortal[];
    medios: OpcionPortal[];
    tipos_transporte: OpcionPortal[];
    vigencia: string;
    /** Departamento → provincia → municipio → localidad del origen y el destino (05/12/2026). */
    territorio: TerritorioDomicilio;
}

/** El pescador que le vendió, buscado por el código de su autorización. */
export interface AutorizacionVendedor {
    numero: string;
    /** Nombre completo (01/12/2026; antes abreviado, «Juan Carlos P. R.»). */
    pescador: string;
    kilos_disponibles: number;
    vence: string | null;
    vendible: boolean;
    motivo: string | null;
}

/** Lo que muestra «Pedir permiso de faena» (PedirFaenaService::datos). */
export interface PedidoFaena {
    puede: boolean;
    /** Por qué hoy no puede, dicho para el titular. */
    motivo: string | null;
    carnet: { numero: string | null; asociacion: string | null; vence: string | null } | null;
    /** Los kilos libres de su autorización: con esos sale la faena. */
    kilos: number | null;
    arancel: { etiqueta: string; monto: number } | null;
    vigencia: string;
    propietario_sugerido: string;
}

export interface ReciboPortal {
    numero: string;
    concepto: string;
    monto_total: number;
    numero_boleta: string | null;
    entidad_bancaria: string | null;
    /** Un DÍA, el de la boleta. */
    fecha_pago: string | null;
    emitido_en: string | null;
    /** El PDF del recibo, para bajarlo. */
    descargar: string | null;
}

export interface DatosPortal {
    nombre: string;
    nombres: string;
    apellido_paterno: string;
    apellido_materno: string | null;
    apellido_casado: string | null;
    documento_identidad: string;
    /** El departamento donde se expidió la cédula, con nombre: «Beni». */
    expedido: string | null;
    foto_url: string | null;
    fecha_nacimiento: string | null;
    edad: number | null;
    genero: string | null;
    nacionalidad: string | null;
    telefono: string | null;
    email: string | null;
    direccion: string | null;
    /** `ciudad` y `provincia` quedan por la app: localidad (o municipio) y provincia (o departamento). */
    ciudad: string | null;
    provincia: string | null;
    departamento: string | null;
    municipio: string | null;
    localidad: string | null;
    /** Un MOMENTO: cuándo entró al padrón. */
    registrado: string | null;
}

export interface ActividadPortal {
    actividad: string;
    asociacion: string | null;
    vence: string | null;
}

export interface CuentaPortal {
    creada: string | null;
    ultimo_acceso: string | null;
}
