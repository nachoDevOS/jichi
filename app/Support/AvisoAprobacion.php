<?php

namespace App\Support;

use App\Models\AprovechamientoPesq;
use App\Models\Carnet;
use App\Models\GuiaMovimiento;
use App\Models\PermisoFaena;
use App\Models\Recibo;
use Illuminate\Database\Eloquent\Model;

/**
 * Los avisos en vivo del panel sobre un trámite: «aprobado» (a partir de su recibo) y «depósito
 * observado» (SIREB rechazó el pago antes de aprobarlo). El texto de la tarjeta y a qué
 * beneficiario, autorización y carnet toca, para que las pantallas abiertas sepan si recargarse.
 * Los mandan los eventos de Reverb `TramiteAprobado` y `DepositoObservado`.
 * Ver docs/modulos/TIEMPO-REAL.md.
 */
class AvisoAprobacion
{
    /** clase => [módulo (permiso y ruta), parámetro de la ruta, título del aviso, nombre del trámite] */
    private const DOCUMENTOS = [
        AprovechamientoPesq::class => ['aprovechamientos', 'aprovechamiento', 'Autorización de pesca aprobada', 'Autorización de pesca'],
        Carnet::class => ['carnets', 'carnet', 'Carnet aprobado', 'Carnet'],
        PermisoFaena::class => ['faenas', 'faena', 'Permiso de faena aprobado', 'Permiso de faena'],
        GuiaMovimiento::class => ['guias', 'guia', 'Guía de transporte aprobada', 'Guía de transporte'],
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

        $titular = $recibo->beneficiario?->nombreCompleto;

        return self::armar($documento, $recibo->id, self::DOCUMENTOS[$documento::class][2],
            self::numero($documento).($titular ? " · {$titular}" : '').' — pagó en Recaudaciones', $recibo->beneficiario_id);
    }

    /**
     * SIREB rechazó el depósito antes de aprobarlo (03/12/2026). `id` es el del trámite: no hay recibo.
     *
     * @return array{id: int, titulo: string, detalle: string, modulo: string, ruta: string, beneficiario_id: int|null, aprovechamiento_id: int|null, carnet_id: int|null}|null
     */
    public static function deDepositoObservado(Model $documento): ?array
    {
        if (! isset(self::DOCUMENTOS[$documento::class])) {
            return null;
        }

        $titular = $documento->titularSireb();

        return self::armar($documento, $documento->getKey(), 'Depósito observado por Recaudaciones',
            self::DOCUMENTOS[$documento::class][3].' '.self::numero($documento).' · '.$titular->nombreCompleto.' — lo revisan de nuevo', $titular->id);
    }

    /** @return array{id: int, titulo: string, detalle: string, modulo: string, ruta: string, beneficiario_id: int|null, aprovechamiento_id: int|null, carnet_id: int|null} */
    private static function armar(Model $documento, int $id, string $titulo, string $detalle, ?int $beneficiarioId): array
    {
        [$modulo, $parametro] = self::DOCUMENTOS[$documento::class];

        return [
            'id' => $id,
            'titulo' => $titulo,
            'detalle' => $detalle,
            'modulo' => $modulo,
            'ruta' => route("{$modulo}.show", [$parametro => $documento->getKey()], false),
            'beneficiario_id' => $beneficiarioId,
            ...self::deQueCuelga($documento),
        ];
    }

    private static function numero(Model $documento): string
    {
        return 'N° '.str_pad((string) $documento->nro, 6, '0', STR_PAD_LEFT);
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
