<?php

namespace App\Jobs;

use App\Services\DepositoObservadoService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * El webhook `pago_rechazado`, procesado DESPUÉS de responder a SIREB (`dispatchAfterResponse`):
 * anota el depósito observado y avisa por Reverb. Ver DepositoObservadoService.
 */
class AnotarDepositoObservadoJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** @param  array<string, mixed>  $liquidacion */
    public function __construct(public string $clase, public int $id, public array $liquidacion, public ?string $ocurridoEn) {}

    public function handle(DepositoObservadoService $observados): void
    {
        $documento = $this->clase::query()->find($this->id);

        if ($documento !== null) {
            $observados->anotar($documento, $this->liquidacion, $this->ocurridoEn);
        }
    }
}
