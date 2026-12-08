<?php

namespace App\Services;

use App\Enums\ConceptoArancel;
use App\Enums\CondicionProducto;
use App\Enums\EstadoGuia;
use App\Enums\OrigenTramite;
use App\Exceptions\PermisoOperativoException;
use App\Models\AprovechamientoPesq;
use App\Models\Carnet;
use App\Models\GuiaDetalle;
use App\Models\GuiaMovimiento;
use App\Sireb\SinPrecioException;
use App\Sireb\TarifarioSireb;
use App\Support\CadenaTerritorial;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Paso 4 del flujo, rama comercializador. El circuito de revisión vive en
 * `RevisarGuiaService`.
 */
class EmitirGuiaService
{
    /** Los renglones del papel que el formulario manda tal cual. */
    private const RENGLONES = [
        'origen', 'origen_departamento', 'origen_provincia', 'origen_municipio', 'origen_localidad',
        'destino', 'destino_departamento', 'destino_provincia', 'destino_municipio', 'destino_localidad',
        'medio_transporte', 'tipo_transporte', 'transporte_nombre', 'transporte_placa',
        'observaciones',
    ];

    /** Los niveles de Territorio de origen y destino, en orden. */
    private const NIVELES_LUGAR = ['departamento', 'provincia', 'municipio', 'localidad'];

    /** Lo que dicen las observaciones si nadie escribió nada. */
    public const SIN_OBSERVACIONES = 'Ninguna';

    public function __construct(
        private readonly CorrelativoService $correlativos,
        private readonly LiquidarSirebService $liquidaciones,
        private readonly TarifarioSireb $tarifario,
    ) {}

    /**
     * Nace PENDIENTE: no ampara nada hasta que se cobre y alguien la firme.
     *
     * @param  array<string, mixed>  $datos  Los renglones del talonario.
     * @param  array<int, array<string, mixed>>  $detalles  El cuadro D.
     */
    public function emitir(
        Carnet $carnet,
        array $datos,
        array $detalles,
        // Obligatorio, sin default: un camino que se olvide de decirlo no queda marcado «ventanilla».
        OrigenTramite $origen,
        ?Carbon $solicitud = null,
    ): GuiaMovimiento {
        $solicitud ??= now();

        // El carnet se comprueba ANTES de abrir la transacción: no se revoca
        // en el medio, y abrirla para nada sostiene una conexión.
        if (! $carnet->tipo_actor->emiteGuias()) {
            throw PermisoOperativoException::actorNoEmite('guías de movimiento', $carnet->tipo_actor);
        }

        if (! $carnet->estaVigente()) {
            throw PermisoOperativoException::carnetNoVigente($carnet->estado);
        }

        $renglones = $this->normalizarDetalle($detalles);

        if ($renglones === []) {
            throw PermisoOperativoException::guiaSinDetalle();
        }

        $guia = DB::transaction(function () use ($carnet, $datos, $renglones, $origen, $solicitud): GuiaMovimiento {
            $kilos = $this->kilosDe($renglones);
            // De qué pescador sale el pescado: se descuenta acá, con su autorización bloqueada.
            $autorizacion = $this->descontarDe($datos, $kilos);

            $guia = GuiaMovimiento::create([
                // La guía cuelga del CARNET: la persona se lee de él.
                'carnet_id' => $carnet->id,
                'aprovechamiento_id' => $autorizacion?->id,

                /*
                 * La asociación se copia del carnet, no se pregunta de nuevo.
                 */
                'asociacion_id' => $carnet->asociacion_id,

                // El número lo pone el sistema, no el operador: correlativo
                // global y continuo, como el talonario de papel.
                'nro' => $this->correlativos->siguienteContinuo(GuiaMovimiento::SERIE),

                ...$this->renglonesDelPapel($datos),

                'transporte_capacidad_kg' => $this->numeroONull($datos['transporte_capacidad_kg'] ?? null),
                'es_piscicultura' => (bool) ($datos['es_piscicultura'] ?? false),
                'peso_total_kg' => $kilos,

                // PENDIENTE, como el carnet y el cupo: la emisión y el
                // vencimiento los escribe la aprobación.
                'estado' => EstadoGuia::Pendiente,
                'fecha_solicitud' => $solicitud->toDateString(),
                // No confundir con `origen`, que es el lugar de partida del viaje.
                'origen_tramite' => $origen,
            ]);

            // Lo que se cobra es el total del cuadro D, con el descuento de
            // piscicultura. Después del create(): el factor lee la columna.
            $guia->update(['monto' => $guia->arancelCalculado($this->importeDe($renglones))]);

            $this->guardarDetalle($guia, $renglones);

            // Su llave pública, en la misma transacción: sin código no se
            // puede verificar.
            $guia->asignarCodigo();
            $this->liquidaciones->preparar($guia);

            return $guia->refresh();
        });

        $this->liquidaciones->enviarSinFrenar($guia);

        return $guia;
    }

    /**
     * Corrige el borrador. El CARNET no se toca: cambiar de titular no es
     * corregir un traslado, es emitir otro.
     *
     * @param  array<string, mixed>  $datos
     * @param  array<int, array<string, mixed>>  $detalles
     */
    public function editar(GuiaMovimiento $guia, array $datos, array $detalles): GuiaMovimiento
    {
        $renglones = $this->normalizarDetalle($detalles);

        if ($renglones === []) {
            throw PermisoOperativoException::guiaSinDetalle();
        }

        if (! $guia->puedeEditarse()) {
            throw PermisoOperativoException::guiaNoSePuedeEditar(mb_strtolower($guia->estado->etiqueta()));
        }

        // Otra carga es otro cobro: la liquidación vieja se anula antes de tocar nada.
        $otraLiquidacion = $this->liquidaciones->anularSiCambia(
            $guia,
            array_map(fn (array $r): array => ['tarifa_id' => $r['sireb_tarifa_id'], 'cantidad' => (float) $r['cantidad_kg']], $renglones),
            $guia->arancelCalculado($this->importeDe($renglones)),
        );

        $guia = DB::transaction(function () use ($guia, $datos, $renglones, $otraLiquidacion): GuiaMovimiento {
            $bloqueada = GuiaMovimiento::query()->whereKey($guia->id)->lockForUpdate()->firstOrFail();

            // Con la copia bloqueada: entre que la pantalla se dibujó y llegó el
            // submit, el pago pudo aprobarla.
            if (! $bloqueada->estado->permiteEdicion()) {
                throw PermisoOperativoException::guiaNoSePuedeEditar(
                    mb_strtolower($bloqueada->estado->etiqueta()),
                );
            }

            // Los kilos viejos vuelven a su autorización y los nuevos se descuentan
            // (de la misma o de otra, si cambió el pescador).
            $kilos = $this->kilosDe($renglones);
            $autorizacion = $this->moverCupo($bloqueada, $datos, $kilos);

            $bloqueada->update([
                ...$this->renglonesDelPapel($datos),
                'aprovechamiento_id' => $autorizacion?->id,
                'transporte_capacidad_kg' => $this->numeroONull($datos['transporte_capacidad_kg'] ?? null),
                'es_piscicultura' => (bool) ($datos['es_piscicultura'] ?? false),
                'peso_total_kg' => $kilos,
            ]);

            // El monto se vuelve a calcular: cambiaron la carga o la piscicultura.
            $bloqueada->refresh();
            $bloqueada->update([
                'monto' => $bloqueada->arancelCalculado($this->importeDe($renglones)),
            ]);

            // El detalle se reemplaza ENTERO: casar fila por fila sin un id
            // estable del papel inventa una identidad que el talonario no tiene.
            $bloqueada->detalles()->delete();
            $this->guardarDetalle($bloqueada, $renglones);

            if ($otraLiquidacion) {
                $this->liquidaciones->preparar($bloqueada);
            }

            // La original refrescada, no la copia bloqueada. Ver CLAUDE.md.
            return $guia->refresh();
        });

        $this->liquidaciones->enviarSinFrenar($guia);

        return $guia;
    }

    /**
     *  Eliminar una guía cargada por error
     */
    public function eliminar(GuiaMovimiento $guia, string $motivo): void
    {
        if (trim($motivo) === '') {
            throw PermisoOperativoException::motivoObligatorio();
        }

        if (! $guia->puedeEliminarse()) {
            throw PermisoOperativoException::guiaNoSePuedeEliminar(mb_strtolower($guia->estado->etiqueta()));
        }

        // Primero SIREB: si no anula la liquidación, no se elimina.
        $this->liquidaciones->anular($guia, 'Eliminado en El Pescador: '.$motivo);

        DB::transaction(function () use ($guia, $motivo): void {
            $bloqueada = GuiaMovimiento::query()->whereKey($guia->id)->lockForUpdate()->firstOrFail();

            if (! $bloqueada->estado->permiteEliminacion()) {
                throw PermisoOperativoException::guiaNoSePuedeEliminar(
                    mb_strtolower($bloqueada->estado->etiqueta()),
                );
            }

            // A MANO: la FK es CASCADE, pero eso es del MOTOR y `delete()` con
            // SoftDeletes es un UPDATE. Sin esto quedan renglones huérfanos.
            $bloqueada->detalles()->delete();

            // Nunca se pagó ni viajó: los kilos vuelven al pescador.
            if ($bloqueada->aprovechamiento_id !== null) {
                AprovechamientoPesq::query()->whereKey($bloqueada->aprovechamiento_id)->lockForUpdate()->first()
                    ?->devolver((float) $bloqueada->peso_total_kg);
            }

            // El motivo se deja y se borra: `Auditable` ya engancha el `deleted`,
            // y registrarlo a mano además dejaría el hecho dos veces.
            $bloqueada->motivoAuditoria = $motivo;
            $bloqueada->delete();

            // El número NO se reusa: la serie queda con un hueco, que es lo que
            // el motivo en la auditoría explica.
        });
    }

    /**
     * Da de baja una guía, con motivo.
     */
    public function revocar(GuiaMovimiento $guia, string $motivo): GuiaMovimiento
    {
        if (trim($motivo) === '') {
            throw PermisoOperativoException::motivoObligatorio();
        }

        if ($guia->estado === EstadoGuia::Revocada) {
            throw PermisoOperativoException::guiaYaRevocada();
        }

        if (! $guia->estado->permiteRevocacion()) {
            throw PermisoOperativoException::guiaNoSeRevoca(mb_strtolower($guia->estado->etiqueta()));
        }

        return DB::transaction(function () use ($guia, $motivo): GuiaMovimiento {
            $bloqueada = GuiaMovimiento::query()->whereKey($guia->id)->lockForUpdate()->firstOrFail();

            // Otra ventanilla pudo revocarla mientras tanto.
            if (! $bloqueada->estado->permiteRevocacion()) {
                throw PermisoOperativoException::guiaNoSeRevoca(mb_strtolower($bloqueada->estado->etiqueta()));
            }

            // El motivo se deja ANTES de guardar: el trait Auditable lo lee en el
            // evento `updated`. Sin él la auditoría diría QUÉ cambió pero no POR
            // QUÉ, que en un papel revocado es lo único que sirve después.
            $bloqueada->motivoAuditoria = $motivo;
            $bloqueada->update(['estado' => EstadoGuia::Revocada]);

            return $guia->refresh();
        });
    }

    //  El cupo del pescador

    /**
     * Bloquea la autorización elegida, comprueba que esté aprobada y en fecha y
     * descuenta los kilos. Null si es de piscicultura (no lleva pescador).
     */
    private function descontarDe(array $datos, float $kilos): ?AprovechamientoPesq
    {
        if ((bool) ($datos['es_piscicultura'] ?? false)) {
            return null;
        }

        $id = $datos['aprovechamiento_id'] ?? null;

        if ($id === null) {
            throw PermisoOperativoException::guiaSinPescador();
        }

        $autorizacion = AprovechamientoPesq::query()->whereKey($id)->lockForUpdate()->firstOrFail();

        if ($motivo = $autorizacion->motivoSinGuia()) {
            throw PermisoOperativoException::autorizacionNoVendible($motivo);
        }

        $autorizacion->descontar($kilos);

        return $autorizacion;
    }

    /**
     * Al corregir: devuelve los kilos viejos y descuenta los nuevos. Las dos filas
     * se bloquean en orden de id, para que dos correcciones cruzadas no se traben.
     */
    private function moverCupo(GuiaMovimiento $guia, array $datos, float $kilos): ?AprovechamientoPesq
    {
        $ids = array_filter([$guia->aprovechamiento_id, $datos['aprovechamiento_id'] ?? null]);
        sort($ids);
        AprovechamientoPesq::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();

        if ($guia->aprovechamiento_id !== null) {
            AprovechamientoPesq::query()->find($guia->aprovechamiento_id)?->devolver((float) $guia->peso_total_kg);
        }

        return $this->descontarDe($datos, $kilos);
    }

    //  Auxiliares

    /**
     * Los renglones del talonario, normalizados: '' entra como null.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, string|int|null>
     */
    private function renglonesDelPapel(array $datos): array
    {
        $renglones = collect(self::RENGLONES)
            ->mapWithKeys(fn (string $c): array => [$c => trim((string) ($datos[$c] ?? '')) ?: null])
            ->all();

        // Vacías dicen «Ninguna», como en el talonario; acá y no en el formulario
        // para que valga igual para el panel, el portal y la app.
        $renglones['observaciones'] ??= self::SIN_OBSERVACIONES;

        // Con los ids de Territorio (05/12/2026) los nombres salen del catálogo y se congelan;
        // sin ellos (la app vieja) queda el texto que mandó.
        foreach (['origen', 'destino'] as $e) {
            $ids = [];
            foreach (self::NIVELES_LUGAR as $nivel) {
                $ids[$nivel] = filled($datos["{$e}_{$nivel}_id"] ?? null) ? (int) $datos["{$e}_{$nivel}_id"] : null;
                $renglones["{$e}_{$nivel}_id"] = $ids[$nivel];
            }

            if ($ids['departamento'] !== null) {
                foreach (CadenaTerritorial::nombres(...array_values($ids)) as $nivel => $nombre) {
                    $renglones["{$e}_{$nivel}"] = $nombre;
                }
            }
        }

        return $renglones;
    }

    /**
     * El cuadro D con el nombre y el precio de SIREB, no del formulario: el
     * operador elige la tarifa y el sistema copia lo de hoy. Corre fuera de la
     * transacción: la llamada a SIREB no debe tener filas bloqueadas. Se
     * descartan los renglones sin producto.
     *
     * @param  array<int, array<string, mixed>>  $detalles
     * @return array<int, array<string, mixed>>
     */
    private function normalizarDetalle(array $detalles): array
    {
        return collect($detalles)
            ->filter(fn (array $d): bool => ! empty($d['tarifa_sireb']))
            ->map(function (array $d): array {
                $sireb = $this->precioDelProducto(mb_strtolower((string) $d['tarifa_sireb']));
                $cantidad = round((float) ($d['cantidad_kg'] ?? 0), 2);
                $precio = round($sireb['monto'], 2);

                return [
                    'especie' => $sireb['tarifa']['etiqueta'] ?? '',
                    'condicion' => $d['condicion'] instanceof CondicionProducto
                        ? $d['condicion']
                        : CondicionProducto::from((string) $d['condicion']),
                    'cantidad_kg' => $cantidad,
                    'precio_kg' => $precio,
                    'sireb_tarifa_id' => $sireb['tarifa_id'],
                    'importe_total' => GuiaDetalle::importeDe($cantidad, $precio),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Los productos del cuadro D: las tarifas del servicio de la guía en SIREB, por
     * nombre. El precio es de referencia: el que vale lo congela la emisión. Null si
     * SIREB no responde. Lo usan el panel y la guía pedida en línea.
     *
     * @return list<array{id: string, nombre: string, precio_kg: float, estado: bool}>|null
     */
    public function productos(): ?array
    {
        $tarifas = $this->tarifario->tarifas(ConceptoArancel::Guia);

        return $tarifas === null ? null : collect($tarifas)
            ->map(fn (array $t): array => [
                'id' => $t['id'],
                'nombre' => $t['etiqueta'],
                'precio_kg' => $t['monto'],
                'estado' => $t['activa'],
            ])
            ->sortBy('nombre')
            ->values()
            ->all();
    }

    /**
     * El precio por kilo de un producto —una tarifa del servicio de la guía—
     * según SIREB, el de ahora. `$especie` solo nombra el renglón en el error.
     *
     * @return array{monto: float, tarifa_id: string, tarifa: array}
     */
    public function precioDelProducto(string $tarifaId, ?string $especie = null): array
    {
        // Sin servicio, el aviso propio de la guía: el genérico no diría «del detalle».
        if ($this->tarifario->servicioId(ConceptoArancel::Guia) === null) {
            throw PermisoOperativoException::guiaSinServicio();
        }

        try {
            return $this->tarifario->precio(ConceptoArancel::Guia, $tarifaId);
        } catch (SinPrecioException $e) {
            throw PermisoOperativoException::productoSinPrecio($especie ?? 'elegido', $e->getMessage());
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $renglones
     */
    private function guardarDetalle(GuiaMovimiento $guia, array $renglones): void
    {
        foreach ($renglones as $renglon) {
            // `create()` y no `insert()`: el trait Auditable engancha eventos
            // de Eloquent, y una inserción masiva no dispara ninguno.
            $guia->detalles()->create($renglon);
        }
    }

    /**
     * El total del cuadro D: es lo que se cobra por la guía.
     *
     * @param  array<int, array<string, mixed>>  $renglones
     */
    private function importeDe(array $renglones): float
    {
        return round(array_sum(array_column($renglones, 'importe_total')), 2);
    }

    /**
     * @param  array<int, array<string, mixed>>  $renglones
     */
    private function kilosDe(array $renglones): float
    {
        return round(array_sum(array_column($renglones, 'cantidad_kg')), 2);
    }

    private function numeroONull(mixed $valor): ?float
    {
        return $valor === null || $valor === '' ? null : round((float) $valor, 2);
    }
}
