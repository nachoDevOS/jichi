<?php

namespace App\Services;

use App\Http\Controllers\StorageController;
use App\Sireb\SirebException;
use App\Sireb\SirebService;
use App\Support\Archivos;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

/**
 * Carga desde El Pescador el pago de un trámite en su liquidación de SIREB. Solo CARGA:
 * la validación la hace un encargado de Recaudaciones y la aprobación sigue siendo
 * de ConfirmarPagoService. Ver docs/modulos/SIREB.md § Cargar pago.
 */
class CargarPagoService
{
    private const BANCO_NO_HABILITADO = 'ese banco ya no está habilitado en Recaudaciones. Elija otro de la lista.';

    public function __construct(
        private readonly SirebService $sireb,
        private readonly ConfirmarPagoService $pagos,
    ) {}

    /**
     * @param  string  $fechaDeposito  El DÍA de la boleta (AAAA-MM-DD).
     * @param  UploadedFile  $comprobante  Obligatorio desde HU-104: va a SIREB y se guarda copia.
     * @return array{cargado: bool, mensaje: string}
     */
    public function cargar(
        Model $documento,
        string $numeroTransaccion,
        ?string $entidadBancariaId,
        ?string $banco,
        string $fechaDeposito,
        UploadedFile $comprobante,
    ): array {
        if (! $documento->estado->estaAbierto() || ! $documento->registradoEnSireb()) {
            return $this->no('el trámite ya no está pendiente de pago, o su cobro todavía no llegó a Recaudaciones.');
        }

        try {
            $liquidacion = $this->sireb->liquidacion($documento->sireb_liquidacion_id);
            $motivo = $this->motivoParaNoCargar($liquidacion ?? [], $fechaDeposito);

            if ($motivo === null && $entidadBancariaId !== null) {
                $entidad = $this->sireb->entidadBancaria($entidadBancariaId);
                if (($entidad['estado'] ?? null) !== 'activo') {
                    return $this->no(self::BANCO_NO_HABILITADO);
                }
            }
        } catch (SirebException) {
            return $this->no('Recaudaciones no responde en este momento. Espere unos minutos y vuelva a intentarlo.');
        }

        if ($motivo !== null) {
            // Se pone al día la ficha: muestra el pago, aprueba si está pagada, ofrece generar otra si venció.
            $this->pagos->verificar($documento);

            return $this->no($motivo);
        }

        // Copia en El Pescador, por si hay un reclamo; se sube recién acá y se borra si SIREB no lo toma.
        $ruta = app(StorageController::class)->file($comprobante, 'pagos', maxKb: (int) config('pescador.archivos.comprobante_pago_max_kb'));

        try {
            $registrado = $this->sireb->registrarPagoManual(
                $documento->sireb_liquidacion_id, $numeroTransaccion, $entidadBancariaId, $banco, $fechaDeposito, [$comprobante],
            );
        } catch (SirebException $e) {
            Archivos::borrar($ruta);
            // Pudo quedar cargado igual (timeout) o lo cargaron en el medio: se consulta y la ficha muestra lo que haya.
            $this->pagos->verificar($documento);

            return $this->no(self::motivoDeSireb($e));
        }

        $documento->update(['sireb_envio' => [...($documento->sireb_envio ?? []), 'pago' => $registrado, 'comprobante' => $ruta]]);

        return [
            'cargado' => true,
            'mensaje' => 'Pago cargado en Recaudaciones. Queda por validar allá; cuando lo validen, el trámite se aprueba solo.',
        ];
    }

    /**
     * Se carga sobre una liquidación pendiente y sin pago, o VENCIDA si el depósito se hizo hasta
     * el día de su vencimiento (lo admite SIREB). Null si se puede.
     */
    private function motivoParaNoCargar(array $liquidacion, string $fechaDeposito): ?string
    {
        $estado = $liquidacion['estado'] ?? null;
        $pago = $liquidacion['pago'] ?? null;

        if ($pago !== null) {
            return 'ya tiene un pago cargado en Recaudaciones (N° de transacción '.($pago['numero_boleta'] ?? '—').').';
        }

        if ($estado === 'vencida') {
            $vence = self::diaDeVencimiento($liquidacion);

            return $vence === null || $fechaDeposito <= $vence ? null
                : 'el cobro venció el '.Carbon::parse($vence)->format('d/m/Y').' y el depósito es del '
                    .Carbon::parse($fechaDeposito)->format('d/m/Y').'. Genere una nueva liquidación para cobrarlo.';
        }

        return match ($estado) {
            'pendiente' => null,
            'anulada' => 'Recaudaciones anuló el cobro. Genere una nueva liquidación para cobrarlo.',
            'pagada' => 'ya está pagado en Recaudaciones.',
            default => 'Recaudaciones no encuentra el cobro de este trámite.',
        };
    }

    /** El día de Bolivia en que vence: SIREB lo manda como instante en UTC. */
    public static function diaDeVencimiento(array $liquidacion): ?string
    {
        $vence = $liquidacion['fecha_vencimiento'] ?? null;

        return is_string($vence) ? Carbon::parse($vence)->timezone(config('app.timezone'))->toDateString() : null;
    }

    /** Qué contestó SIREB, dicho para ventanilla. Null: no respondió. */
    private static function motivoDeSireb(SirebException $error): string
    {
        // El banco pudo quedar inactivo entre la consulta y el envío de la boleta.
        if (array_key_exists('entidad_bancaria_id', $error->detalles)) {
            return self::BANCO_NO_HABILITADO;
        }

        return match ($error->codigo) {
            null => 'Recaudaciones no respondió. Revise el pago en la ficha antes de volver a cargarlo.',
            'BOLETA_REPETIDA' => 'ese N° de transacción ya está cargado en otro pago de Recaudaciones. Revise la boleta.',
            'PAGO_YA_EXISTE' => 'ya tiene un pago cargado en Recaudaciones.',
            'LIQUIDACION_NO_PAGABLE' => 'el cobro ya no admite pagos. Si venció, el depósito tiene que ser de hasta el día del vencimiento.',
            'SOLICITUD_INVALIDA' => 'Recaudaciones no aceptó los datos. Revise la fecha del depósito y que el comprobante sea una foto JPG o PNG, o un PDF.',
            default => "Recaudaciones no lo aceptó ({$error->codigo}).",
        };
    }

    /** @return array{cargado: false, mensaje: string} */
    private function no(string $motivo): array
    {
        return ['cargado' => false, 'mensaje' => 'No se cargó el pago: '.$motivo];
    }
}
