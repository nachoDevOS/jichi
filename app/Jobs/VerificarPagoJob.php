<?php

namespace App\Jobs;

use App\Models\Beneficiario;
use App\Services\ConfirmarPagoService;
use App\Services\PagoObservadoService;
use App\Sireb\SirebService;
use App\Support\ExpedienteBeneficiario;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Consulta en SIREB el pago de UN trámite. Abierto: si está pagado, se aprueba. Ya
 * aprobado (lo encola el webhook): si Tesorería observó el pago, se marca. Corre
 * DESPUÉS de responder (`dispatchAfterResponse`): no hace falta un trabajador de cola.
 */
class VerificarPagoJob implements ShouldQueue
{
    use Queueable;

    /** Si SIREB no responde, lo vuelve a intentar el próximo vistazo o el comando. */
    public int $tries = 1;

    public function __construct(public string $clase, public int $id) {}

    public function handle(ConfirmarPagoService $pagos, PagoObservadoService $observados): void
    {
        $documento = $this->clase::query()->find($this->id);

        // SIREB caído: no se insiste; lo retoma el comando.
        if ($documento === null || SirebService::sinRespuestaReciente()) {
            return;
        }

        // Se vuelve a mirar: entre que se encoló y ahora pudo aprobarse o caerse.
        if (self::corresponde($documento)) {
            $pagos->verificar($documento);
        } elseif (! $documento->estado->estaAbierto() && $documento->registradoEnSireb()) {
            $observados->revisar($documento);
        }
    }

    /** Programa la consulta de los trámites abiertos del titular; cada uno, como mucho una vez cada 2 minutos. */
    public static function encolarDe(Beneficiario $beneficiario): void
    {
        $documentos = collect()
            ->merge(ExpedienteBeneficiario::aprovechamientos($beneficiario))
            ->merge(ExpedienteBeneficiario::carnets($beneficiario))
            ->merge(ExpedienteBeneficiario::faenas($beneficiario))
            ->merge(ExpedienteBeneficiario::guias($beneficiario))
            ->filter(self::corresponde(...));

        foreach ($documentos as $documento) {
            // Compartida con el comando: el refresco de cada minuto o varias pestañas no lo consultan de más.
            if (ConfirmarPagoService::reservarConsulta($documento)) {
                self::dispatchAfterResponse($documento::class, $documento->getKey());
            }
        }
    }

    /** Abierto y con liquidación viva en SIREB. La vencida o anulada no se paga: no se consulta. */
    private static function corresponde($documento): bool
    {
        return $documento->estado->estaAbierto() && $documento->registradoEnSireb() && $documento->liquidacionCaida() === null;
    }
}
