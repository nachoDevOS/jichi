<?php

namespace App\Support;

use App\Models\AprovechamientoPesq;
use App\Models\Carnet;
use App\Models\GuiaMovimiento;
use App\Models\PermisoFaena;
use App\Models\Recibo;

/**
 * El aviso «trámite aprobado» del panel, a partir de su recibo: el texto de la tarjeta y a qué
 * beneficiario, autorización y carnet toca, para que las pantallas abiertas sepan si recargarse.
 * Lo manda el evento de Reverb (TramiteAprobado).
 * Ver docs/modulos/TIEMPO-REAL.md.
 */
class AvisoAprobacion
{
    /** clase => [módulo (permiso y ruta), parámetro de la ruta, título del aviso] */
    private const DOCUMENTOS = [
        AprovechamientoPesq::class => ['aprovechamientos', 'aprovechamiento', 'Autorización de pesca aprobada'],
        Carnet::class => ['carnets', 'carnet', 'Carnet aprobado'],
        PermisoFaena::class => ['faenas', 'faena', 'Permiso de faena aprobado'],
        GuiaMovimiento::class => ['guias', 'guia', 'Guía de transporte aprobada'],
    ];

    /**
     * Sin permisos: `ruta` es la ficha y `modulo` dice qué permiso hace falta para abrirla.
     *
     * @return array{id: int, titulo: string, detalle: string, modulo: string, ruta: string, beneficiario_id: int|null, aprovechamiento_id: int|null, carnet_id: int|null}|null
     */
    public static function de(Recibo $recibo): ?array
    {
        $recibo->loadMissing(['beneficiario', 'recibible']);
        $documento = $recibo->recibible;

        if ($documento === null || ! isset(self::DOCUMENTOS[$documento::class])) {
            return null;
        }

        [$modulo, $parametro, $titulo] = self::DOCUMENTOS[$documento::class];
        $titular = $recibo->beneficiario?->nombreCompleto;

        return [
            'id' => $recibo->id,
            'titulo' => $titulo,
            'detalle' => 'N° '.str_pad((string) $documento->nro, 6, '0', STR_PAD_LEFT)
                .($titular ? " · {$titular}" : '').' — pagó en Recaudaciones',
            'modulo' => $modulo,
            'ruta' => route("{$modulo}.show", [$parametro => $documento->id], false),
            'beneficiario_id' => $recibo->beneficiario_id,
            ...self::deQueCuelga($documento),
        ];
    }

    /**
     * La autorización y el carnet cuyas fichas muestran este trámite. La guía, la del pescador
     * que le vendió (es la que descuenta); la faena no guarda autorización: va por su carnet.
     *
     * @return array{aprovechamiento_id: int|null, carnet_id: int|null}
     */
    private static function deQueCuelga(AprovechamientoPesq|Carnet|PermisoFaena|GuiaMovimiento $documento): array
    {
        return match (true) {
            $documento instanceof AprovechamientoPesq => ['aprovechamiento_id' => $documento->id, 'carnet_id' => null],
            $documento instanceof Carnet => ['aprovechamiento_id' => $documento->aprovechamiento_id, 'carnet_id' => $documento->id],
            $documento instanceof PermisoFaena => ['aprovechamiento_id' => $documento->carnet?->aprovechamiento_id, 'carnet_id' => $documento->carnet_id],
            $documento instanceof GuiaMovimiento => ['aprovechamiento_id' => $documento->aprovechamiento_id, 'carnet_id' => $documento->carnet_id],
        };
    }
}
