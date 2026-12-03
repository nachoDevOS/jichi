<?php

namespace App\Events;

use App\Models\User;
use App\Support\ApiApp\ResumenPortal;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * «Recaudaciones observó su depósito», al portal web del titular: a cada cuenta suya, como
 * `TramiteAprobadoPortal`, con el papel tal como él lo ve (ya marcado `pago_rechazado`).
 * Ver docs/modulos/TIEMPO-REAL.md.
 */
class DepositoObservadoPortal implements ShouldBroadcastNow
{
    use Dispatchable;

    /**
     * @param  list<int>  $cuentas
     * @param  array<string, mixed>  $papel
     */
    public function __construct(public array $cuentas, public array $papel) {}

    public static function anunciar(Model $documento): void
    {
        if (config('broadcasting.default') !== 'reverb') {
            return;
        }

        try {
            // Sin cuenta en el portal no hay a quién avisarle: ni se llama a Reverb.
            $cuentas = User::query()->where('beneficiario_id', $documento->titularSireb()->id)->pluck('id')->all();

            if ($cuentas !== []) {
                event(new self($cuentas, ResumenPortal::de($documento->fresh())));
            }
        } catch (Throwable $e) {
            Log::warning('Reverb no respondió al avisar al portal un depósito observado: la marca quedó, sin aviso al titular.', [
                'tramite' => class_basename($documento).' #'.$documento->getKey(),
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
        return 'deposito.observado';
    }

    /** @return array{papel: array<string, mixed>} */
    public function broadcastWith(): array
    {
        return ['papel' => $this->papel];
    }
}
