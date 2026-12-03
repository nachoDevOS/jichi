<?php

namespace App\Events;

use App\Models\Recibo;
use App\Support\AvisoAprobacion;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * «Un trámite quedó aprobado»: por Reverb, a todos los funcionarios con el panel abierto.
 * `Now` porque en Coolify no hay trabajador de cola: encolado no saldría nunca.
 * Ver docs/modulos/TIEMPO-REAL.md.
 */
class TramiteAprobado implements ShouldBroadcastNow
{
    use Dispatchable;

    /**
     * @param  array{id: int, titulo: string, detalle: string, modulo: string, ruta: string}  $aviso
     * @param  int|null  $aprobadoPor  quien apretó «Verificar pago»; null si fue el webhook o el cron
     */
    public function __construct(public array $aviso, public ?int $aprobadoPor) {}

    /**
     * Lo anuncia sin poder romper la aprobación: con Reverb caído se pierde solo el aviso (no
     * hay consulta de respaldo, a propósito). Se llama DESPUÉS del commit.
     */
    public static function anunciar(Recibo $recibo, ?int $aprobadoPor): void
    {
        $aviso = AvisoAprobacion::de($recibo);

        if ($aviso === null || config('broadcasting.default') !== 'reverb') {
            return;
        }

        try {
            event(new self($aviso, $aprobadoPor));
        } catch (Throwable $e) {
            Log::warning('Reverb no respondió al anunciar una aprobación: el trámite quedó aprobado, sin aviso en el panel.', [
                'recibo' => $recibo->id,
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
        return 'tramite.aprobado';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [...$this->aviso, 'aprobado_por' => $this->aprobadoPor];
    }
}
