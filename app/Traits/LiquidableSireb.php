<?php

namespace App\Traits;

use App\Enums\EstadoLiquidacionSireb;
use App\Models\Beneficiario;
use App\Models\Recibo;
use App\Services\CargarPagoService;
use App\Services\ConfirmarPagoService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Un documento que se paga en SIREB: autorización, carnet, faena y guía. Lleva
 * las columnas `sireb_*` y su recibo; la liquidación la maneja
 * App\Services\LiquidarSirebService. Ver docs/modulos/SIREB.md.
 *
 * @property EstadoLiquidacionSireb|null $sireb_estado
 */
trait LiquidableSireb
{
    /** Quién paga: a su nombre va la liquidación y el recibo. */
    abstract public function titularSireb(): Beneficiario;

    /**
     * Lo que se le cobra en SIREB.
     *
     * @return list<array{tarifa_id: string, cantidad: float|int}>
     */
    abstract public function itemsSireb(): array;

    /** Las columnas y los casts, para no repetirlos en los cuatro modelos. */
    public function initializeLiquidableSireb(): void
    {
        $this->mergeFillable(['sireb_idempotency_key', 'sireb_liquidacion_id', 'sireb_codigo_publico', 'sireb_estado', 'sireb_envio', 'sireb_historial']);
        $this->mergeCasts(['sireb_estado' => EstadoLiquidacionSireb::class, 'sireb_envio' => 'array', 'sireb_historial' => 'array']);
    }

    /**
     * Los ítems tal como quedan en `sireb_historial`: con el precio de cada uno.
     * Los de un solo ítem cobran su `monto`; la guía lo redefine por renglón.
     *
     * @return list<array<string, mixed>>
     */
    public function itemsHistorialSireb(): array
    {
        return array_map(fn (array $item): array => [...$item, 'precio' => (float) $this->monto], $this->itemsSireb());
    }

    /** El recibo, emitido cuando SIREB confirmó el pago. */
    public function recibo(): MorphOne
    {
        return $this->morphOne(Recibo::class, 'recibible');
    }

    /**
     * Suma claves a `sireb_envio` releyendo la fila BLOQUEADA, y solo si sigue siendo esa
     * liquidación: una consulta vieja (webhook, comando, portal) no pisa la de una corrección
     * que ya registró otra. False si la liquidación cambió. Ver docs/modulos/PAGO-QR.md.
     */
    public function anotarEnvioSireb(string $liquidacionId, array $claves): bool
    {
        $envio = DB::transaction(function () use ($liquidacionId, $claves): ?array {
            $fila = $this->newQuery()->lockForUpdate()->find($this->getKey());

            if ($fila === null || $fila->sireb_liquidacion_id !== $liquidacionId) {
                return null;
            }

            $envio = [...($fila->sireb_envio ?? []), ...$claves];

            // Sin cambios no se escribe: cada escritura audita.
            if ($envio !== $fila->sireb_envio) {
                $fila->update(['sireb_envio' => $envio]);
            }

            return $envio;
        });

        if ($envio === null) {
            return false;
        }

        // La copia bloqueada es otra instancia: la de quien llamó se pone al día.
        $this->sireb_envio = $envio;
        $this->syncOriginalAttribute('sireb_envio');

        return true;
    }

    /** ¿SIREB ya tiene registrada su liquidación? */
    public function registradoEnSireb(): bool
    {
        return $this->sireb_estado === EstadoLiquidacionSireb::Registrada;
    }

    /** ¿La última consulta a SIREB no vio ningún pago cargado? El servicio igual vuelve a preguntar. */
    public function sinPagoInformado(): bool
    {
        return empty($this->sireb_envio['pago']);
    }

    /**
     * ¿Se ofrece «Cargar pago»? Con lo que se sabe de la última consulta; el servicio
     * vuelve a preguntar a SIREB antes de cargar. Ver CargarPagoService.
     */
    public function puedeCargarPago(): bool
    {
        // Sobre una VENCIDA también: SIREB acepta el depósito hecho hasta el día del vencimiento.
        return $this->estado->estaAbierto() && $this->registradoEnSireb() && empty($this->sireb_envio['pago'])
            && $this->liquidacionCaida() !== 'anulada';
    }

    /** ¿Se ofrece «Verificar pago»? Siempre que esté pendiente: también con la liquidación vencida o anulada. */
    public function puedeVerificarPago(): bool
    {
        return $this->estado->estaAbierto();
    }

    /**
     * `vencida` o `anulada` si la última consulta a SIREB la dio por perdida, o null.
     * Lo guarda `ConfirmarPagoService::verificar()`.
     */
    public function liquidacionCaida(): ?string
    {
        $estado = $this->sireb_envio['consulta']['estado'] ?? null;

        // Vencida CON un depósito cargado (hecho a tiempo): no se perdió, está en revisión.
        if ($estado === 'vencida' && ! empty($this->sireb_envio['pago'])) {
            return null;
        }

        return $this->registradoEnSireb() && in_array($estado, ['vencida', 'anulada'], true) ? $estado : null;
    }

    /**
     * ¿Se ofrece «Generar nueva liquidación»? Con la liquidación vencida o anulada en
     * SIREB y sin un depósito cargado (`liquidacionCaida()` ya lo descarta).
     */
    public function puedeRenovarLiquidacion(): bool
    {
        return $this->estado->estaAbierto() && $this->liquidacionCaida() !== null;
    }

    /**
     * La marca de «pago observado por Tesorería» de un trámite ya aprobado, o null. La
     * escribe solo PagoObservadoService; queda también regularizada, como historial.
     *
     * @return array{desde: string, estado_liquidacion: string, numero_boleta: ?string, entidad_bancaria: ?string, regularizado_el: ?string}|null
     */
    public function observacionPago(): ?array
    {
        return $this->sireb_envio['observacion'] ?? null;
    }

    /** ¿Tesorería observó el pago y todavía no se regularizó? El trámite sigue aprobado igual. */
    public function pagoObservado(): bool
    {
        $observacion = $this->observacionPago();

        return $observacion !== null && ($observacion['regularizado_el'] ?? null) === null;
    }

    /**
     * SIREB rechazó el depósito ANTES de aprobarlo (webhook `pago_rechazado`, 03/12/2026). Vale
     * mientras siga abierto, el cobro no se haya caído y no se haya cargado OTRA boleta.
     *
     * @return array{desde: string, pago_id: string|null, numero_boleta: string|null, entidad_bancaria: string|null}|null
     */
    public function depositoObservado(): ?array
    {
        $rechazo = $this->sireb_envio['rechazo'] ?? null;

        if ($rechazo === null || ! $this->estado->estaAbierto() || $this->liquidacionCaida() !== null) {
            return null;
        }

        $rechazado = $rechazo['pago_id'] ?? null;
        $actual = $this->sireb_envio['pago']['id'] ?? null;

        // Sin el id no se puede comparar: el aviso queda hasta que se apruebe o se caiga el cobro.
        return $rechazado !== null && $actual !== null && $actual !== $rechazado ? null : $rechazo;
    }

    /** Los que tienen hoy el pago observado (sin regularizar). Mismo JSON en PostgreSQL y SQLite. */
    public function scopeConPagoObservado(Builder $consulta): Builder
    {
        $columna = $consulta->qualifyColumn('sireb_envio');

        return $consulta->whereNotNull($columna.'->observacion->desde')
            ->whereNull($columna.'->observacion->regularizado_el');
    }

    /** Lo que falta pagar en SIREB: el monto mientras esté pendiente, cero después. */
    public function porPagar(): float
    {
        return $this->estado->estaAbierto() ? $this->montoACobrar() : 0.0;
    }

    /** La venta en SIREB tal como la muestra la ficha. Null si nunca se preparó. */
    public function resumenSireb(): ?array
    {
        return $this->sireb_estado ? [
            'estado' => $this->sireb_estado->value,
            'estado_etiqueta' => $this->sireb_estado->etiqueta(),
            'estado_color' => $this->sireb_estado->color(),
            'codigo_publico' => $this->sireb_codigo_publico,
            'pago' => $this->pagoSireb(),
            // Distingue «nunca se preguntó» de «se preguntó y no hay pago cargado».
            'pago_consultado' => array_key_exists('pago', $this->sireb_envio ?? []),
            'caida' => $this->liquidacionCaida(),
            // El DÍA en que vence (Bolivia): un depósito de hasta ese día se carga aunque ya venció.
            'vence' => CargarPagoService::diaDeVencimiento($this->sireb_envio['respuesta'] ?? []),
            'puede_renovar' => $this->puedeRenovarLiquidacion(),
            // Solo un aviso del panel: no cambia el estado ni ofrece botones (02/12/2026).
            'observacion' => $this->observacionPago(),
            // SIREB rechazó el depósito antes de aprobarlo: sigue pendiente (03/12/2026).
            'deposito_observado' => $this->depositoObservado(),
            // Las cerradas: la vigente ya está arriba, con su código.
            'historial' => array_values(array_filter(
                $this->sireb_historial ?? [],
                fn (array $l): bool => $l['liquidacion_id'] !== $this->sireb_liquidacion_id,
            )),
        ] : null;
    }

    /** La boleta que SIREB informó en la última consulta. SIREB no expone la imagen del comprobante. */
    private function pagoSireb(): ?array
    {
        $pago = $this->sireb_envio['pago'] ?? null;

        return $pago ? [
            'estado' => $pago['estado'] ?? null,
            'monto_pagado' => (float) ($pago['monto_pagado'] ?? 0),
            // Igual que en el recibo: un pago QR muestra su transacción y «Pago por QR».
            'numero_boleta' => ConfirmarPagoService::comprobante($pago),
            'entidad_bancaria' => ConfirmarPagoService::medio($pago),
            'medio' => $pago['medio'] ?? null,
            // Un DÍA, igual que en el recibo; la validación es un MOMENTO.
            'fecha_pago' => ConfirmarPagoService::diaDelPago($pago),
            'fecha_validacion' => isset($pago['fecha_validacion']) ? Carbon::parse($pago['fecha_validacion'])->toIso8601String() : null,
        ] : null;
    }
}
