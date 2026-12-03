<?php

namespace App\Events;

use App\Support\AvisoAprobacion;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * «SIREB rechazó el depósito antes de aprobarlo» (webhook `pago_rechazado`): por Reverb, a todos
 * los funcionarios con el panel abierto, igual que `TramiteAprobado` pero en naranja. El trámite
 * sigue pendiente. Ver docs/modulos/TIEMPO-REAL.md.
 */
class DepositoObservado implements ShouldBroadcastNow
{
    use Dispatchable;

    /** @param  array<string, mixed>  $aviso */
    public function __construct(public array $aviso) {}

    /** Después de anotar la marca y sin poder romper nada: con Reverb caído se pierde solo el aviso. */
    public static function anunciar(Model $documento): void
    {
        if (config('broadcasting.default') !== 'reverb') {
            return;
        }

        try {
            $aviso = AvisoAprobacion::deDepositoObservado($documento);

            if ($aviso !== null) {
                event(new self($aviso));
            }
        } catch (Throwable $e) {
            Log::warning('Reverb no respondió al anunciar un depósito observado: la marca quedó, sin aviso en el panel.', [
                'tramite' => class_basename($documento).' #'.$documento->getKey(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('panel');
    }

    public function broadcastAs(): string
    {
        return 'deposito.observado';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        // Lo manda el webhook: nunca lo «hizo» un funcionario.
        return [...$this->aviso, 'aprobado_por' => null];
    }
}
