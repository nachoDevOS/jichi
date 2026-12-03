<?php

namespace App\Events;

use App\Models\Recibo;
use App\Models\User;
use App\Support\ApiApp\ResumenPortal;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * «Su trámite quedó aprobado», al portal web de su titular: por Reverb, al canal de cada cuenta
 * suya (`portal.{cuenta}`). Lleva el papel tal como él lo ve (ResumenPortal): sin ids internos
 * ni quién aprobó. Ver docs/modulos/TIEMPO-REAL.md.
 */
class TramiteAprobadoPortal implements ShouldBroadcastNow
{
    use Dispatchable;

    /**
     * @param  list<int>  $cuentas  las cuentas del portal del titular
     * @param  array<string, mixed>  $papel
     */
    public function __construct(public array $cuentas, public array $papel) {}

    /** Como el del panel: después del commit y sin poder romper la aprobación. */
    public static function anunciar(Recibo $recibo): void
    {
        if (config('broadcasting.default') !== 'reverb' || $recibo->beneficiario_id === null) {
            return;
        }

        try {
            // Sin cuenta en el portal no hay a quién avisarle: ni se llama a Reverb.
            $cuentas = User::query()->where('beneficiario_id', $recibo->beneficiario_id)->pluck('id')->all();
            // Releído por las dudas: un documento ya cargado en el recibo podría traer el estado de antes.
            $documento = $recibo->loadMissing('recibible')->recibible?->fresh();

            if ($cuentas === [] || $documento === null) {
                return;
            }

            event(new self($cuentas, ResumenPortal::de($documento)));
        } catch (Throwable $e) {
            Log::warning('Reverb no respondió al avisar una aprobación al portal: el trámite quedó aprobado, sin aviso al titular.', [
                'recibo' => $recibo->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return array_map(fn (int $cuenta): PrivateChannel => new PrivateChannel("portal.{$cuenta}"), $this->cuentas);
    }

    public function broadcastAs(): string
    {
        return 'tramite.aprobado';
    }

    /** @return array{papel: array<string, mixed>} */
    public function broadcastWith(): array
    {
        return ['papel' => $this->papel];
    }
}
