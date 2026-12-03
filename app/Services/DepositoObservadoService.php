<?php

namespace App\Services;

use App\Events\DepositoObservado;
use App\Events\DepositoObservadoPortal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * SIREB rechazó un depósito ANTES de aprobarlo (webhook `pago_rechazado`, 03/12/2026): el trámite
 * SIGUE PENDIENTE y solo se anota el motivo, porque `GET /liquidaciones/{id}` no trae un estado
 * «rechazado». No confundir con el pago observado de lo ya aprobado (PagoObservadoService).
 * Ver docs/modulos/SIREB.md § Los dos «rechazos» de un pago.
 */
class DepositoObservadoService
{
    /**
     * Anota la marca en `sireb_envio.rechazo` y avisa por Reverb. False si no corresponde: el
     * trámite ya no está abierto o el aviso es de otra liquidación.
     *
     * @param  array<string, mixed>  $liquidacion  la del cuerpo del webhook (ya con la firma verificada)
     */
    public function anotar(Model $documento, array $liquidacion, ?string $ocurridoEn): bool
    {
        $liquidacionId = $documento->sireb_liquidacion_id;

        if (! $documento->estado->estaAbierto() || $liquidacionId === null
            || mb_strtolower((string) ($liquidacion['id'] ?? '')) !== $liquidacionId) {
            return false;
        }

        $pago = is_array($liquidacion['pago'] ?? null) ? $liquidacion['pago'] : [];
        $marca = [
            'desde' => $this->momento($ocurridoEn),
            // Con el id del pago se sabe si después cargaron OTRA boleta (ver depositoObservado()).
            'pago_id' => $pago['id'] ?? null,
            'numero_boleta' => $pago['numero_boleta'] ?? null,
            'entidad_bancaria' => $pago['entidad_bancaria'] ?? null,
        ];

        // Relee la fila bloqueada y escribe solo si la liquidación sigue siendo esta.
        if (! $documento->anotarEnvioSireb($liquidacionId, ['rechazo' => $marca])) {
            return false;
        }

        DB::afterCommit(function () use ($documento): void {
            DepositoObservado::anunciar($documento);
            DepositoObservadoPortal::anunciar($documento);
        });

        return true;
    }

    /** Cuándo lo rechazó SIREB (`ocurrido_en`); si viene mal, ahora. */
    private function momento(?string $ocurridoEn): string
    {
        try {
            return $ocurridoEn ? Carbon::parse($ocurridoEn)->toIso8601String() : now()->toIso8601String();
        } catch (Throwable) {
            return now()->toIso8601String();
        }
    }
}
