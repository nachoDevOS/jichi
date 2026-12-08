<?php

namespace App\Services;

use App\Sireb\SirebException;
use App\Sireb\SirebService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/**
 * Tesorería puede observar un pago que SIREB ya había confirmado: la liquidación vuelve
 * a `pendiente`. En El Pescador el trámite SIGUE APROBADO y el panel solo lo avisa, sin
 * botones; cuando SIREB lo da por pagado otra vez, queda «regularizado». No se emite
 * otro recibo ni se toca el estado. Ver docs/modulos/SIREB.md § Pago observado.
 */
class PagoObservadoService
{
    /** Estados de la liquidación de un trámite ya aprobado que solo se explican por un pago observado. */
    public const ESTADOS_OBSERVADOS = ['pendiente', 'vencida', 'anulada'];

    public function __construct(private readonly SirebService $sireb) {}

    /**
     * Pone, actualiza o regulariza la marca de un trámite cerrado (aprobado o revocado).
     * `$liquidacion` se pasa si ya se tiene (el listado de la revisión diaria); si no, se consulta.
     *
     * @param  array<string, mixed>|null  $liquidacion
     * @return array{observado: bool, cambio: bool, mensaje: string}
     */
    public function revisar(Model $documento, ?array $liquidacion = null): array
    {
        // Lo abierto todavía no se cobró: eso es de ConfirmarPagoService.
        if ($documento->estado->estaAbierto() || ! $documento->registradoEnSireb()) {
            return $this->resultado($documento, false, 'no es un trámite ya cobrado en Recaudaciones.');
        }

        $liquidacionId = $documento->sireb_liquidacion_id;

        try {
            $liquidacion ??= $this->sireb->liquidacion($liquidacionId);
        } catch (SirebException) {
            return $this->resultado($documento, false, 'Recaudaciones no responde; se revisa en la próxima pasada.');
        }

        if ($liquidacion === null || ($liquidacion['id'] ?? $liquidacionId) !== $liquidacionId) {
            return $this->resultado($documento, false, 'Recaudaciones no encuentra su liquidación.');
        }

        $marca = $documento->observacionPago();
        $nueva = $this->marcaSegun($documento, $marca, (string) ($liquidacion['estado'] ?? ''));

        if ($nueva === $marca) {
            return $this->resultado($documento, false, $documento->pagoObservado() ? 'sigue con el pago observado.' : 'sin novedad.');
        }

        // Relee la fila bloqueada y escribe solo si la liquidación sigue siendo esta.
        if (! $documento->anotarEnvioSireb($liquidacionId, ['observacion' => $nueva])) {
            return $this->resultado($documento, false, 'cambió su liquidación mientras se consultaba.');
        }

        $regularizado = $nueva['regularizado_el'] !== null;
        Log::channel('sireb')->warning(($regularizado ? 'PAGO REGULARIZADO' : 'PAGO OBSERVADO').' de '.class_basename($documento).' #'.$documento->getKey(), [
            'liquidacion' => $liquidacionId,
            'estado_liquidacion' => $liquidacion['estado'] ?? null,
        ]);

        return $this->resultado($documento, true, $regularizado
            ? 'Recaudaciones volvió a dar el pago por bueno: quedó regularizado.'
            : 'Tesorería observó el pago en Recaudaciones. El trámite sigue aprobado.');
    }

    /**
     * La marca que corresponde a lo que dice SIREB, o la misma si no cambia nada.
     *
     * @param  array<string, mixed>|null  $marca
     * @return array<string, mixed>|null
     */
    private function marcaSegun(Model $documento, ?array $marca, string $estado): ?array
    {
        $vigente = $marca !== null && ($marca['regularizado_el'] ?? null) === null;

        if ($estado === 'pagada') {
            return $vigente ? [...$marca, 'regularizado_el' => now()->toIso8601String()] : $marca;
        }

        if (! in_array($estado, self::ESTADOS_OBSERVADOS, true)) {
            return $marca;
        }

        if ($vigente) {
            return ($marca['estado_liquidacion'] ?? null) === $estado ? $marca : [...$marca, 'estado_liquidacion' => $estado];
        }

        // Nueva, también si ya se había regularizado una vez: el pago que se observa es el que se vio por última vez.
        $pago = $documento->sireb_envio['pago'] ?? null;

        return [
            'desde' => now()->toIso8601String(),
            'estado_liquidacion' => $estado,
            'numero_boleta' => is_array($pago) ? ConfirmarPagoService::comprobante($pago) : null,
            'entidad_bancaria' => is_array($pago) ? ConfirmarPagoService::medio($pago) : null,
            'regularizado_el' => null,
        ];
    }

    /** @return array{observado: bool, cambio: bool, mensaje: string} */
    private function resultado(Model $documento, bool $cambio, string $mensaje): array
    {
        return ['observado' => $documento->pagoObservado(), 'cambio' => $cambio, 'mensaje' => $mensaje];
    }
}
