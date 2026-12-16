<?php

namespace App\Services;

use App\Enums\EstadoLiquidacionSireb;
use App\Events\TramiteAprobado;
use App\Events\TramiteAprobadoPortal;
use App\Exceptions\CarnetInvalidoException;
use App\Exceptions\CupoInvalidoException;
use App\Exceptions\PermisoOperativoException;
use App\Models\AprovechamientoPesq;
use App\Models\Carnet;
use App\Models\GuiaMovimiento;
use App\Models\PermisoFaena;
use App\Models\Recibo;
use App\Sireb\SirebException;
use App\Sireb\SirebService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

use function Illuminate\Support\defer;

/**
 * El pago se hace y se valida en SIREB; El Pescador pregunta. Si la liquidación está
 * `pagada`, aprueba el documento y emite su recibo con la boleta de SIREB, en
 * una transacción. Lo usan el botón de la ficha y `pescador:verificar-pagos`.
 */
class ConfirmarPagoService
{
    /** La CLAVE del contador del recibo, no lo que se imprime: sale «000001». */
    private const SERIE_RECIBO = 'REC';

    public function __construct(
        private readonly SirebService $sireb,
        private readonly LiquidarSirebService $liquidaciones,
        private readonly CorrelativoService $correlativos,
        private readonly RevisarCupoService $cupos,
        private readonly RevisarCarnetService $carnets,
        private readonly RevisarFaenaService $faenas,
        private readonly RevisarGuiaService $guias,
        private readonly DocumentoEmitidoService $documentos,
    ) {}

    /**
     * Con un candado por trámite: el botón, el comando y el portal no lo consultan a la vez.
     *
     * @return array{aprobado: bool, mensaje: string}
     */
    public function verificar(Model $documento): array
    {
        $candado = Cache::lock('candado-pago:'.$documento::class.':'.$documento->getKey(), 120);

        if (! $candado->get()) {
            return $this->no('ya se está consultando en este momento. Espere unos segundos.');
        }

        try {
            return $this->consultar($documento);
        } finally {
            $candado->release();
        }
    }

    /**
     * Reserva la consulta automática de un trámite por unos minutos: si el portal o el
     * comando ya lo preguntaron hace poco, el otro no lo vuelve a preguntar.
     */
    public static function reservarConsulta(Model $documento, int $minutos = 2): bool
    {
        return Cache::add('consulta-pago:'.$documento::class.':'.$documento->getKey(), true, now()->addMinutes($minutos));
    }

    /**
     * Si el titular puede pagar por QR: pregunta a SIREB en el momento, y solo con la
     * liquidación `pendiente` y sin ningún pago cargado. No aprueba nada.
     *
     * @return array{puede: bool, mensaje: ?string}
     */
    public function puedePagarPorQr(Model $documento, bool $desdeElPanel = false): array
    {
        $vivo = $documento->sireb_liquidacion_id !== null
            && ! in_array($documento->sireb_estado, [null, EstadoLiquidacionSireb::Anulada], true);

        if (! $documento->estado->estaAbierto() || ! $vivo) {
            return ['puede' => false, 'mensaje' => 'Este trámite no tiene un cobro abierto en Recaudaciones.'];
        }

        try {
            $liquidacion = $this->sireb->liquidacion($documento->sireb_liquidacion_id);
        } catch (SirebException) {
            return ['puede' => false, 'mensaje' => 'Recaudaciones no responde en este momento. Intente de nuevo en unos minutos.'];
        }

        $estado = $liquidacion['estado'] ?? null;
        $pago = $liquidacion['pago'] ?? null;

        if (! $this->anotarConsulta($documento, $documento->sireb_liquidacion_id, $estado, $pago)) {
            return ['puede' => false, 'mensaje' => 'El cobro de este trámite acaba de cambiar. Cierre y vuelva a abrir el QR.'];
        }

        return match (true) {
            $estado === 'pendiente' && $pago === null => ['puede' => true, 'mensaje' => null],
            $estado === 'pagada' => ['puede' => false, 'mensaje' => 'Ya está pagado. En unos minutos queda aprobado.'],
            $pago !== null => ['puede' => false, 'mensaje' => 'Ya tiene un pago cargado: lo están revisando en Recaudaciones.'],
            default => ['puede' => false, 'mensaje' => $desdeElPanel
                ? 'La liquidación venció o fue anulada. Genere una nueva liquidación para cobrarlo.'
                : 'Este código de pago ya no sirve. Acérquese a ventanilla del SEDAG por uno nuevo.'],
        };
    }

    /**
     * La ficha muestra la boleta y si venció. Solo si cambió: el comando corre cada 10 min y audita.
     * False si mientras se consultaba el trámite pasó a otra liquidación (una corrección).
     */
    private function anotarConsulta(Model $documento, string $liquidacionId, ?string $estado, ?array $pago): bool
    {
        if (($documento->sireb_envio['pago'] ?? null) === $pago && ($documento->sireb_envio['consulta']['estado'] ?? null) === $estado) {
            return $documento->sireb_liquidacion_id === $liquidacionId;
        }

        return $documento->anotarEnvioSireb($liquidacionId, [
            'pago' => $pago,
            'consulta' => ['estado' => $estado, 'en' => now()->toIso8601String()],
        ]);
    }

    /**
     * @return array{aprobado: bool, mensaje: string}
     */
    private function consultar(Model $documento): array
    {
        if (! $documento->estado->estaAbierto()) {
            return $this->no('ya no está pendiente.');
        }

        // Sin liquidación viva (una corrección que anuló y no llegó a guardar): se prepara otra.
        if (in_array($documento->sireb_estado, [null, EstadoLiquidacionSireb::Anulada], true)) {
            $this->liquidaciones->preparar($documento);
        }

        try {
            // Si quedó «por enviar», se manda primero con su clave.
            $this->liquidaciones->enviar($documento);
            $liquidacion = $this->sireb->liquidacion($documento->sireb_liquidacion_id);
        } catch (SirebException $e) {
            return $this->no($e->codigo === null
                ? 'Recaudaciones no responde en este momento. Espere unos minutos y vuelva a intentarlo.'
                : 'Recaudaciones no aceptó el cobro. Corrija el trámite o consulte con el encargado del sistema.');
        }

        $pago = $liquidacion['pago'] ?? null;
        $estado = $liquidacion['estado'] ?? null;

        // Una corrección registró otra liquidación mientras se consultaba esta: lo consultado ya no vale.
        if (! $this->anotarConsulta($documento, $documento->sireb_liquidacion_id, $estado, $pago)) {
            return $this->no('cambió su cobro en Recaudaciones mientras se consultaba. Vuelva a verificar.');
        }

        // Decide SOLO el estado de la liquidación: `pagada` aprueba; vencida, anulada y pendiente
        // no tocan el estado del trámite (08/10/2026).
        if ($estado !== 'pagada') {
            return $this->no(match (true) {
                // Una vencida con un depósito hecho a tiempo no está perdida: se valida igual.
                $pago !== null && $estado !== 'anulada' => 'el pago está cargado en Recaudaciones y falta que lo validen allá.',
                in_array($estado, ['vencida', 'anulada'], true) => $this->motivoCaida($estado),
                default => 'todavía no se registró ningún pago en Recaudaciones (código '.$documento->sireb_codigo_publico.').',
            });
        }

        try {
            $recibo = DB::transaction(function () use ($documento, $liquidacion, $pago): Recibo {
                match (true) {
                    $documento instanceof AprovechamientoPesq => $this->cupos->aprobar($documento),
                    $documento instanceof Carnet => $this->carnets->aprobar($documento),
                    $documento instanceof PermisoFaena => $this->faenas->aprobar($documento),
                    $documento instanceof GuiaMovimiento => $this->guias->aprobar($documento),
                };

                $recibo = $this->emitirRecibo($documento, $liquidacion, $pago);
                $this->liquidaciones->cerrarEnHistorial($documento, 'pagada');

                return $recibo;
            });
        } catch (CupoInvalidoException|CarnetInvalidoException|PermisoOperativoException $e) {
            // Pagado, pero una regla de El Pescador lo frena (p. ej. la autorización fue revocada).
            return $this->no('está pagado en Recaudaciones, pero no se pudo aprobar: '.$e->getMessage());
        }

        // El aviso en vivo al panel y al portal del titular (Reverb), con todo ya escrito: si esto
        // corre dentro de otra transacción, espera su commit. Si Reverb no responde, no rompe nada.
        $aprobadoPor = auth()->id();
        DB::afterCommit(function () use ($recibo, $aprobadoPor): void {
            TramiteAprobado::anunciar($recibo, $aprobadoPor);
            TramiteAprobadoPortal::anunciar($recibo);
        });

        // Ya emitido: el documento y su recibo se guardan en PDF tal como salen. Después de
        // responder (defer), fuera de la transacción; si falla, se arma en la primera impresión.
        defer(fn () => $this->documentos->emitirAlAprobar($documento->refresh()));

        return ['aprobado' => true, 'mensaje' => 'Pago confirmado en Recaudaciones: quedó aprobado y se emitió '.$this->documentoEmitido($documento).'.'];
    }

    /**
     * Se intentó eliminar y SIREB tiene un pago: no se borra. Se verifica igual —la ficha
     * muestra el pago y, si ya está validado, el trámite se aprueba—.
     *
     * @return array{aprobado: bool, mensaje: string}
     */
    public function alNoPoderEliminar(Model $documento): array
    {
        $resultado = $this->verificar($documento);

        return [
            'aprobado' => $resultado['aprobado'],
            'mensaje' => match (true) {
                $resultado['aprobado'] => 'No se eliminó: el pago ya fue validado en Recaudaciones. El trámite quedó aprobado y se emitió '
                    .$this->documentoEmitido($documento).'.',
                ($documento->sireb_envio['pago']['estado'] ?? null) === 'pendiente' => 'No se eliminó: tiene un pago cargado en Recaudaciones '
                    .'que todavía está en revisión. Cuando lo validen, quedará aprobado.',
                default => 'No se eliminó. '.$resultado['mensaje'],
            },
        ];
    }

    /** El recibo con la boleta tal como la validó SIREB, congelada. */
    private function emitirRecibo(Model $documento, array $liquidacion, ?array $pago): Recibo
    {
        // Aprueba `pagada` aunque SIREB no mande el detalle del pago: el recibo sale con el monto de la liquidación.
        $pago ??= [];

        $recibo = Recibo::create([
            'beneficiario_id' => $documento->titularSireb()->id,
            'recibible_type' => $documento->getMorphClass(),
            'recibible_id' => $documento->getKey(),
            'numero_recibo' => CorrelativoService::rellenar($this->correlativos->siguienteContinuo(self::SERIE_RECIBO)),
            'monto_total' => (float) ($pago['monto_pagado'] ?? $liquidacion['monto']),
            'concepto' => $this->concepto($documento),
            // Un pago QR no tiene boleta ni banco: va su transacción y «Pago por QR» (ver PAGO-QR.md).
            'numero_boleta' => self::comprobante($pago),
            'entidad_bancaria' => self::medio($pago),
            'entidad_bancaria_id' => $pago['entidad_bancaria_id'] ?? null,
            'fecha_pago' => self::diaDelPago($pago),
        ]);

        $recibo->asignarCodigo();

        return $recibo;
    }

    /** La boleta del depósito o, en un pago QR, su transacción. */
    public static function comprobante(array $pago): ?string
    {
        $numero = $pago['numero_boleta'] ?? $pago['transaccion_id'] ?? null;

        return $numero === null ? null : mb_substr((string) $numero, 0, 60);
    }

    /** El banco del depósito o, en un pago QR, «Pago por QR» («de prueba» si fue simulado: no es dinero real). */
    public static function medio(array $pago): ?string
    {
        if (($pago['medio'] ?? null) === 'QR') {
            return 'Pago por QR'.(($pago['simulado'] ?? false) ? ' de prueba' : '');
        }

        return $pago['entidad_bancaria'] ?? null;
    }

    /** El DÍA del pago: el de la boleta (`fecha_deposito`) si viene; si no, cuándo se registró en SIREB. */
    public static function diaDelPago(array $pago): ?string
    {
        if (! empty($pago['fecha_deposito'])) {
            return Carbon::parse($pago['fecha_deposito'])->toDateString();
        }

        return isset($pago['fecha_pago']) ? Carbon::parse($pago['fecha_pago'])->timezone(config('app.timezone'))->toDateString() : null;
    }

    /** Cómo se nombra el documento en el recibo: «Cédula de Pescador - 300 Kg», «Permiso de Faena N° 0003 - 120 kg». */
    private function concepto(Model $documento): string
    {
        $kilos = fn ($valor): string => rtrim(rtrim(number_format((float) $valor, 2, '.', ''), '0'), '.');

        return match (true) {
            $documento instanceof Carnet => 'Cédula de '.$documento->tipo_actor->etiqueta()
                .($documento->aprovechamiento ? ' - '.$kilos($documento->aprovechamiento->volumen_total_kg).' Kg' : ''),
            $documento instanceof AprovechamientoPesq => 'Autorización de Pesca para Aprovechamiento Pesquero'
                .' - '.$kilos($documento->volumen_total_kg).' kg',
            $documento instanceof PermisoFaena => $documento->etiqueta.' - '.$kilos($documento->kilos_extraidos).' kg',
            $documento instanceof GuiaMovimiento => $documento->etiqueta,
        };
    }

    /** El aviso de una liquidación que ya no se puede pagar. */
    private function motivoCaida(?string $estado): string
    {
        return ($estado === 'anulada' ? 'Recaudaciones anuló el cobro.' : 'venció el plazo de pago.')
            .' El trámite sigue pendiente: genere una nueva liquidación para cobrarlo.';
    }

    /** Lo que recibe la persona al aprobarse, para el aviso: «la autorización», «el carnet»… */
    private function documentoEmitido(Model $documento): string
    {
        return match (true) {
            $documento instanceof AprovechamientoPesq => 'la autorización',
            $documento instanceof Carnet => 'el carnet',
            $documento instanceof PermisoFaena => 'el permiso de faena',
            $documento instanceof GuiaMovimiento => 'la guía',
        };
    }

    /** @return array{aprobado: false, mensaje: string} */
    private function no(string $motivo): array
    {
        return ['aprobado' => false, 'mensaje' => 'No se aprobó: '.$motivo];
    }
}
