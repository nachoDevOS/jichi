<?php

namespace App\Services;

use App\Enums\ConceptoArancel;
use App\Enums\EstadoAprovechamiento;
use App\Enums\OrigenTramite;
use App\Enums\TramiteConVigencia;
use App\Exceptions\CupoInvalidoException;
use App\Models\AprovechamientoPesq;
use App\Models\Beneficiario;
use App\Models\TipoEmbarcacion;
use App\Sireb\SinPrecioException;
use App\Sireb\TarifarioSireb;
use App\Support\Vigencia;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 *  PASO 2 DEL FLUJO DEL PESCADOR — otorgar la BOLSA MADRE
 */
class OtorgarCupoService
{
    public function __construct(
        private readonly TarifarioSireb $tarifario,
        private readonly LiquidarSirebService $liquidaciones,
        private readonly CorrelativoService $correlativos,
    ) {}

    /**
     * Otorga la bolsa madre a una persona. `$tarifaId` es la escala: una tarifa
     * del servicio en SIREB, de la que salen el precio y los kilos (`rango_hasta`).
     */
    public function otorgar(
        Beneficiario $beneficiario,
        string $tarifaId,
        TipoEmbarcacion $tipoEmbarcacion,
        // Obligatorio, sin default: un camino que se olvide de decirlo no queda marcado «ventanilla».
        OrigenTramite $origen,
        ?Carbon $solicitud = null,
    ): AprovechamientoPesq {
        $solicitud ??= now();

        $cupo = DB::transaction(function () use ($beneficiario, $tarifaId, $solicitud, $tipoEmbarcacion, $origen): AprovechamientoPesq {
            // `lockForUpdate()` devuelve OTRA instancia: acá solo toma el candado,
            // todo lo demás se lee del modelo que llegó.
            Beneficiario::query()->whereKey($beneficiario->id)->lockForUpdate()->firstOrFail();

            $vigente = $this->cupoVigenteDe($beneficiario);

            if ($vigente !== null) {
                throw CupoInvalidoException::yaTieneCupoVigente(
                    $beneficiario->nombreCompleto,
                    $vigente->fecha_vencimiento->format('d/m/Y'),
                );
            }

            $escala = $this->verificarEscala($tarifaId);
            $tipo = $this->tipoElegible($tipoEmbarcacion);

            $cupo = AprovechamientoPesq::create([
                'beneficiario_id' => $beneficiario->id,
                // Correlativo propio, no el id: el talonario no puede tener huecos de filas ajenas.
                'nro' => $this->correlativos->siguienteContinuo(AprovechamientoPesq::SERIE),
                'monto' => $escala['monto'],
                'sireb_tarifa_id' => $escala['tarifa_id'],
                // Copias: Recaudaciones puede cambiar o dar de baja la tarifa después.
                'escala' => $escala['etiqueta'],
                // Los kilos son el `rango_hasta` de la escala pagada: ventanilla no los escribe.
                'volumen_total_kg' => $escala['kilos'],
                // Fijo: cada faena sale con este valor y no lo descuenta.
                'kilos_disponibles' => $escala['kilos'],

                // Del catálogo, con el nombre copiado: renombrarlo después no cambia lo impreso.
                'tipo_embarcacion_id' => $tipo->id,
                'tipo_embarcacion' => $tipo->nombre,

                /*
                 * Nace pendiente, y de ahí sale solo al cobrarse.
                 */
                'estado' => EstadoAprovechamiento::Pendiente,

                // La fecha en que se PIDIÓ. La de otorgamiento la escribe la
                // aprobación: en borrador no hay nada otorgado.
                'fecha_solicitud' => $solicitud->toDateString(),
                'fecha_emision' => null,
                'fecha_vencimiento' => $this->vencimientoDe($solicitud),
                'origen_tramite' => $origen,
            ]);

            // Su llave pública, en la misma transacción: sin código, el documento
            // no se puede verificar.
            $cupo->asignarCodigo();

            // La liquidación y su clave se guardan ACÁ, antes de llamar a SIREB: un reintento usa la misma.
            $this->liquidaciones->preparar($cupo);

            return $cupo;
        });

        $this->liquidaciones->enviarSinFrenar($cupo);

        return $cupo;
    }

    /**
     * Corregir el borrador: solo la embarcación. El tramo no cambia nunca —ni los
     * kilos ni el monto—, así que la liquidación de SIREB queda como está.
     */
    public function editar(AprovechamientoPesq $cupo, TipoEmbarcacion $tipoEmbarcacion): AprovechamientoPesq
    {
        if (! $cupo->puedeEditarse()) {
            throw CupoInvalidoException::noSePuedeEditar($cupo->estado->etiqueta());
        }

        return DB::transaction(function () use ($cupo, $tipoEmbarcacion): AprovechamientoPesq {
            $bloqueado = AprovechamientoPesq::query()->whereKey($cupo->id)->lockForUpdate()->firstOrFail();

            // Se comprueba con la copia bloqueada, no con la que llegó.
            if (! $bloqueado->puedeEditarse()) {
                throw CupoInvalidoException::noSePuedeEditar($bloqueado->estado->etiqueta());
            }

            // El que ya tenía se puede conservar aunque se haya desactivado; otro tiene que estar activo.
            $tipo = $tipoEmbarcacion->id === $bloqueado->tipo_embarcacion_id
                ? $tipoEmbarcacion
                : $this->tipoElegible($tipoEmbarcacion);

            $bloqueado->update(['tipo_embarcacion_id' => $tipo->id, 'tipo_embarcacion' => $tipo->nombre]);

            // La original refrescada, no la copia bloqueada. Ver CLAUDE.md.
            return $cupo->refresh();
        });
    }

    /**
     *  Eliminar un cupo cargado por error
     */
    public function eliminar(AprovechamientoPesq $cupo, string $motivo): void
    {
        if (! $cupo->puedeEliminarse()) {
            throw CupoInvalidoException::noSePuedeEliminar($cupo->estado->etiqueta());
        }

        // Primero SIREB: si no anula la liquidación, no se elimina, o quedaría una deuda sin trámite.
        $this->liquidaciones->anular($cupo, 'Eliminado en El Pescador: '.$motivo);

        DB::transaction(function () use ($cupo, $motivo): void {
            $bloqueado = AprovechamientoPesq::query()->whereKey($cupo->id)->lockForUpdate()->firstOrFail();

            if (! $bloqueado->estado->permiteEliminacion()) {
                throw CupoInvalidoException::noSePuedeEliminar($bloqueado->estado->etiqueta());
            }

            // Las faenas ya emitidas no se resuelven de ninguna manera: el papel está afuera.
            if (($faenas = $bloqueado->faenas()->count()) > 0) {
                throw CupoInvalidoException::tieneFaenas($faenas);
            }

            /*
             * El motivo se deja en el modelo y se borra: no se llama a
             * `registrarAuditoria()` a mano.
             */
            $bloqueado->motivoAuditoria = $motivo;

            $bloqueado->delete();
        });
    }

    /**
     * Su bolsa madre utilizable hoy, o null.
     */
    private function cupoVigenteDe(Beneficiario $beneficiario): ?AprovechamientoPesq
    {
        return AprovechamientoPesq::query()
            ->deBeneficiario($beneficiario->id)
            /*
             * `enCurso()` y no `vigentes()`: un cupo PENDIENTE DE PAGO ocupa el
             * lugar igual. Con `vigentes()` —que solo mira los activos— alguien
             * podría otorgar cinco cupos seguidos sin pagar ninguno y quedarse
             * con el que más le convenga, que es exactamente lo que la regla de
             * una bolsa por persona viene a impedir.
             */
            ->enCurso()
            ->latest('fecha_solicitud')
            ->latest('id')
            ->first();
    }

    /**
     * El tipo de embarcación, releído con la fila bloqueada: entre el formulario y acá
     * pudieron desactivarlo o darlo de baja. La baja bloquea la misma fila.
     */
    private function tipoElegible(TipoEmbarcacion $tipo): TipoEmbarcacion
    {
        return TipoEmbarcacion::query()->activos()->whereKey($tipo->id)->lockForUpdate()->first()
            ?? throw CupoInvalidoException::tipoEmbarcacionNoDisponible($tipo->nombre);
    }

    /** Hasta cuándo vale un cupo de esta fecha: lo configura la unidad. */
    private function vencimientoDe(Carbon $fecha): string
    {
        return Vigencia::hasta(TramiteConVigencia::Autorizacion, $fecha)->toDateString();
    }

    /**
     * Lo que otorgar() revisa de la escala antes de escribir: la tarifa activa en
     * SIREB y su `rango_hasta`. No escribe nada, así que sirve también para probar.
     *
     * @return array{monto: float, tarifa_id: string, etiqueta: string, kilos: float}
     *
     * @throws CupoInvalidoException
     */
    public function verificarEscala(string $tarifaId): array
    {
        $precio = $this->precioDe($tarifaId);
        $kilos = (float) ($precio['tarifa']['rango_hasta'] ?? 0);

        if ($kilos <= 0) {
            throw CupoInvalidoException::sinRango($precio['tarifa']['etiqueta'] ?? null);
        }

        return ['monto' => $precio['monto'], 'tarifa_id' => $precio['tarifa_id'], 'etiqueta' => $precio['tarifa']['etiqueta'] ?? '', 'kilos' => $kilos];
    }

    /**
     * El precio de una escala según SIREB, el de ahora, con la tarifa activa. Sin
     * eso no se otorga; ninguna tarifa se escribe a mano.
     *
     * @return array{monto: float, tarifa_id: string, tarifa: array}
     */
    public function precioDe(string $tarifaId, ?string $escala = null): array
    {
        if ($this->tarifario->servicioId(ConceptoArancel::Autorizacion) === null) {
            throw CupoInvalidoException::sinServicio();
        }

        try {
            return $this->tarifario->precio(ConceptoArancel::Autorizacion, $tarifaId);
        } catch (SinPrecioException $e) {
            // El motivo exacto (tarifa de baja, servicio de baja…) es para quien administra SIREB.
            Log::channel('sireb')->warning('SIN PRECIO para la tarifa de la escala '.$tarifaId, [
                'tarifa' => $tarifaId, 'motivo' => $e->getMessage(),
            ]);

            throw CupoInvalidoException::sireb($escala, $e->sinRespuesta);
        }
    }
}
