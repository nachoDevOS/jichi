import type { EnlaceDirecto } from '@/components/panel/comunes/ficha';
import type { AutorizacionVendible, BeneficiarioSugerido, TerritorioDomicilio } from '@/types/beneficiarios';
import type { EstadoGuia, OrigenTramite } from '@/types';
import type { VentaSireb } from '@/types/aprovechamientos';

/**
 * Tipos del módulo Guías — el amparo de UN traslado de producto.
 */

/** Una opción de enum tal como la manda el servidor. */
export interface OpcionGuia {
    value: string;
    label: string;
}

/** Las diez columnas de tilde del cuadro D. */
export interface OpcionCondicion extends OpcionGuia {
    /** Lo que va adentro del grupo: «Entero» bajo «Congelado». */
    corta: string;
    /** El encabezado de grupo del papel. Vacío en las columnas sueltas. */
    grupo: string;
}

/** Un renglón del cuadro D, como lo devuelve el servidor. */
export interface DetalleGuia {
    id: number;
    /** El producto: la tarifa de SIREB del servicio de la guía. */
    tarifa_sireb: string;
    /** Copia de la etiqueta de la tarifa al emitir. */
    especie: string;
    condicion: string;
    condicion_etiqueta: string;
    cantidad_kg: number;
    precio_kg: number;
    importe_total: number;
}

/** Un renglón del cuadro D mientras se está escribiendo. */
export interface FilaDetalle {
    /** `key` estable de React: sin ella, quitar la del medio remonta las de abajo. */
    key: string;
    /** La tarifa de SIREB elegida: nombre y precio los pone el servidor. */
    tarifa_sireb: string;
    condicion: string;
    cantidad_kg: string;
}

/** Un producto elegible en el cuadro D: una tarifa del servicio de la guía en SIREB. */
export interface ProductoGuia {
    /** El id de la tarifa. */
    id: string;
    nombre: string;
    /** Precio de SIREB de referencia: el que vale lo congela la emisión. null si SIREB ya no la manda. */
    precio_kg: number | null;
    /** false: SIREB no la deja cobrar hoy, o ya no la manda (la guía la tenía). */
    estado: boolean;
}

/** Los niveles de Territorio de cada extremo del viaje (05/12/2026). */
export type NivelLugar = 'departamento' | 'provincia' | 'municipio' | 'localidad';
export type ExtremoGuia = 'origen' | 'destino';

/** Los nombres que quedaron en el papel: null el nivel que no se eligió (un departamento sin provincias cargadas). */
export type NombresLugar = { [K in `${ExtremoGuia}_${NivelLugar}`]: string | null };
/** Los ids de Territorio; null en una guía de la app vieja, que mandaba todo escrito. */
export type IdsLugar = { [K in `${ExtremoGuia}_${NivelLugar}_id`]: number | null };

/** Los renglones del papel, compartidos por el formulario y la ficha. */
export interface RenglonesGuia extends NombresLugar, IdsLugar {
    /** El lugar escrito: puerto, mercado o comunidad. */
    origen: string;
    destino: string;

    medio_transporte: string | null;
    medio_transporte_etiqueta: string | null;
    tipo_transporte: string | null;
    tipo_transporte_etiqueta: string | null;
    transporte_nombre: string | null;
    transporte_placa: string | null;
    transporte_capacidad_kg: number | null;

    /** Marcado, el arancel se cobra al 50%: el criadero no saca del río. */
    es_piscicultura: boolean;
    observaciones: string | null;
}

/** Una guía, tal como la pintan el listado y la ficha. */
export interface GuiaFila extends RenglonesGuia {
    id: number;
    nro: number;
    /** Con los seis ceros del talonario: «000308». */
    numero_legible: string;
    /** «Guía N° 000308», armado por el servidor. */
    etiqueta: string;

    carnet_id: number | null;
    carnet_codigo: string | null;
    carnet_registro: string | null;
    beneficiario_id: number | null;
    comercializador: string | null;
    documento: string | null;
    foto_url: string | null;
    /** La sigla, copiada del carnet al emitir. */
    asociacion: string | null;

    /** «Trinidad → Santa Cruz», armado por el servidor. */
    ruta: string;
    /** La suma del cuadro D, guardada al emitir. */
    peso_total_kg: number;

    /** Por cuánto se multiplicó el arancel: 1 o 0.5. */
    factor_arancel: number;

    estado: EstadoGuia;
    estado_etiqueta: string;
    estado_color: string;
    vigente: boolean;
    /** Firmada y fuera de sus 5 días: ya no ampara el traslado. */
    caducada: boolean;
    /** Negativo si ya venció. Null mientras nadie la firmó. */
    horas_restantes: number | null;

    /** Las dos puertas del borrador: PENDIENTE y sin un depósito cargado. */
    puede_editarse: boolean;
    puede_eliminarse: boolean;
    /** Solo una guía APROBADA se anula: el borrador se elimina. */
    puede_revocarse: boolean;
    /** Ya pasó por la firma: es lo que habilita a imprimir el papel. */
    ya_fue_aprobada: boolean;
    /** Por qué todavía no ampara. Null cuando sí ampara. */
    motivo_sin_amparar: string | null;

    monto: number;
    /** El cobro está en SIREB: su liquidación, y si se puede preguntar por el pago. */
    sireb: VentaSireb | null;
    puede_verificar_pago: boolean;
    /** Pendiente, con la liquidación registrada y sin pago cargado. SIREB lo confirma al cargar. */
    puede_cargar_pago: boolean;

    /** Existe desde que SIREB confirmó el pago; null mientras está pendiente. */
    recibo_id: number | null;
    recibo_numero: string | null;
    /** El PDF guardado, para abrirlo directo de S3; null si todavía no hay. */
    pdf_enlace: EnlaceDirecto | null;
    recibo_enlace: EnlaceDirecto | null;
    /** De qué pescador es el pescado; null si es de criadero. */
    pescador: string | null;

    /** Un DÍA: se muestra con fecha(). */
    fecha_solicitud: string | null;
    /** ISO 8601 con hora. Se muestra con fechaHora(). */
    fecha_emision: string | null;
    fecha_vencimiento: string | null;
    registrado_en: string | null;
    /** Desde dónde se registró: ventanilla, portal web o app. */
    origen_tramite: OrigenTramite | null;
    origen_tramite_etiqueta: string | null;
}

/** La guía con el detalle que solo pinta la ficha. */
export interface GuiaFicha extends GuiaFila {
    /** El de verificación, 16 caracteres. */
    codigo: string | null;
    asociacion_nombre: string | null;
    /** De quién es el pescado; null si es de criadero. */
    procedencia: ProcedenciaGuia | null;
    detalles: DetalleGuia[];
}

/** La guía como la abre el formulario de corrección. */
export interface GuiaEditable extends RenglonesGuia {
    id: number;
    numero_legible: string;
    beneficiario: string | null;
    documento: string | null;
    foto_url: string | null;
    carnet_codigo: string | null;
    carnet_registro: string | null;
    fecha_solicitud: string | null;
    detalles: DetalleGuia[];
    aprovechamiento_id: number | null;
    /** El pescador ya elegido, con sus autorizaciones (la de esta guía suma sus propios kilos). */
    pescador: (BeneficiarioSugerido & { autorizaciones_vendibles: AutorizacionVendible[] }) | null;
}

/** El pescador y la autorización de la que salió el pescado. */
export interface ProcedenciaGuia {
    aprovechamiento_id: number;
    numero: string;
    escala: string | null;
    beneficiario_id: number;
    pescador: string | null;
    documento: string | null;
}

/**
 * Los campos sueltos del formulario: todo menos el cuadro D.
 *
 * `CamposGuia` nunca toca `detalles` —eso lo hace `TablaDetalle`— y dejarlo
 * fuera del tipo del setter evita tener que castear en cada `onChange`.
 */
export type CampoGuia = Exclude<keyof FormularioGuia, 'detalles'>;

/** Los catálogos que los dos formularios reciben del servidor. */
export interface CatalogosGuia {
    productos: ProductoGuia[];
    /** false = SIREB no respondió: la lista de productos llega vacía. */
    sirebDisponible: boolean;
    /** false = falta elegir el servicio de los productos en Catálogos › Aranceles. */
    servicioConfigurado: boolean;
    medios: OpcionGuia[];
    tiposTransporte: OpcionGuia[];
    condiciones: OpcionCondicion[];
    /** «5 días desde la aprobación» o «hasta el 31 de diciembre»: lo configura la unidad. */
    vigencia: string;
    descuentoPiscicultura: number;
    /** Departamento → provincia → municipio → localidad, para origen y destino. */
    territorio: TerritorioDomicilio;
}

/** Lo que el formulario manda de vuelta. */
export interface FormularioGuia extends IdsLugar {
    origen: string;
    destino: string;

    medio_transporte: string;
    tipo_transporte: string;
    transporte_nombre: string;
    transporte_placa: string;
    transporte_capacidad_kg: string;

    es_piscicultura: boolean;
    observaciones: string;
    /** De qué autorización sale el pescado (descuenta su cupo). Null en piscicultura. */
    aprovechamiento_id: number | null;

    detalles: FilaDetalle[];
}
