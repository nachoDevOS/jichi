/**
 * Tipos de TERRITORIO (04/12/2026): departamentos (consulta) y los tres catálogos editables,
 * que comparten pantalla. Los describe `App\Enums\CatalogoTerritorial`.
 */

export type ClaveTerritorio = 'provincias' | 'municipios' | 'localidades';

export interface CatalogoTerritorioMeta {
    clave: ClaveTerritorio;
    titulo: string;
    singular: string;
    descripcion: string;
    /** El campo del formulario que guarda el padre: `departamento_id`, `provincia_id`… */
    campo_padre: string;
    etiqueta_padre: string;
    /** «Código OEP»; null si no hay columna extra. */
    etiqueta_extra: string | null;
    /** «municipio(s)»…; null si de él no cuelga nada. */
    etiqueta_hijos: string | null;
}

export interface CampoTerritorio {
    campo: string;
    etiqueta: string;
    max: number;
    obligatorio: boolean;
    unico: boolean;
    ayuda: string | null;
}

export interface OpcionTerritorio {
    id: number;
    /** «0801 · Cercado». */
    nombre: string;
}

export interface FilaTerritorio {
    id: number;
    /** Tal cual, como texto: «0801». */
    codigo: string;
    nombre: string;
    extra: string | null;
    padre: string | null;
    /** La provincia de una localidad. */
    detalle: string | null;
    activo: boolean;
    /** null si de él no cuelga nada. Con alguno vivo no se elimina. */
    hijos_count: number | null;
    registrado_por: string | null;
    /** Instante ISO: se muestra con fechaHora(). */
    creado: string | null;
}

export interface FormularioTerritorio {
    id: number;
    padre_id: number | null;
    activo: boolean;
    [campo: string]: string | number | boolean | null;
}

export interface DepartamentoFila {
    id: number;
    /** El del SEGIP, el de la cédula: «BN». */
    codigo: string;
    /** El del INE, tal cual: «08». */
    codigo_ine: string | null;
    nombre: string;
    capital: string | null;
    provincias_count: number;
}
