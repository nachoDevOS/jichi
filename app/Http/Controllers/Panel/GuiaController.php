<?php

namespace App\Http\Controllers\Panel;

use App\Enums\ConceptoArancel;
use App\Enums\CondicionProducto;
use App\Enums\EstadoGuia;
use App\Enums\MedioTransporte;
use App\Enums\OrigenTramite;
use App\Enums\TipoTransporte;
use App\Enums\TramiteConVigencia;
use App\Exceptions\PermisoOperativoException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\ActualizarGuiaRequest;
use App\Http\Requests\Panel\CargarPagoRequest;
use App\Http\Requests\Panel\EmitirGuiaRequest;
use App\Http\Requests\Panel\MotivoRequest;
use App\Models\AprovechamientoPesq;
use App\Models\Beneficiario;
use App\Models\Carnet;
use App\Models\GuiaDetalle;
use App\Models\GuiaMovimiento;
use App\Services\CargarPagoService;
use App\Services\CobroQrService;
use App\Services\ConfirmarPagoService;
use App\Services\DocumentoEmitidoService;
use App\Services\EmitirGuiaService;
use App\Services\RenovarLiquidacionService;
use App\Sireb\SirebException;
use App\Sireb\TarifarioSireb;
use App\Support\CadenaTerritorial;
use App\Support\Paginacion;
use App\Support\Sql;
use App\Support\Vigencia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 *  Guías de movimiento — un traslado de producto (paso 4, rama comercializador)
 *
 * Mismo circuito que la faena: nace PENDIENTE con su liquidación en SIREB y,
 * cuando SIREB la da por pagada, queda aprobada —ahí sale el recibo—; recién
 * entonces ampara el traslado y se puede imprimir.
 */
class GuiaController extends Controller
{
    public function __construct(private readonly EmitirGuiaService $servicio) {}

    /**
     * Listado — GET /panel/guias
     */
    public function index(Request $request): Response
    {
        $filtros = [
            'buscar' => $request->string('buscar')->trim()->value() ?: null,
            'estado' => $request->string('estado')->trim()->value() ?: null,
            'piscicultura' => $request->has('piscicultura') && $request->input('piscicultura') !== ''
                ? $request->boolean('piscicultura')
                : null,
            'por_pagina' => Paginacion::filas($request),
        ];

        $guias = GuiaMovimiento::query()
            // Por el CARNET: la guía no guarda un beneficiario suelto. Van las
            // cinco partes del nombre y las tres de la cédula, porque
            // `nombreCompleto` y `documento_identidad` las concatenan.
            ->with([
                'documentoEmitido',
                'recibo:id,recibible_type,recibible_id,numero_recibo',
                'recibo.documentoEmitido',
                'carnet:id,beneficiario_id,tipo_actor,nro,fecha_emision,aprovechamiento_id,estado,fecha_vencimiento',
                'carnet.codigo',
                // Con `foto`: sin ella `foto_url` vuelve null y el listado sale sin retratos.
                'carnet.beneficiario:id,ci,complemento,departamento_id,primerNombre,segundoNombre,apellidoPaterno,apellidoMaterno,apellidoCasado,foto',
                'asociacion:id,nombre,sigla',
                // De qué pescador es el pescado: su autorización es la que descontó.
                'aprovechamiento:id,beneficiario_id',
                'aprovechamiento.beneficiario:id,primerNombre,segundoNombre,apellidoPaterno,apellidoMaterno,apellidoCasado',
            ])
            ->when($filtros['buscar'], function ($q, $termino) {
                $operador = Sql::like($q->getConnection());
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtoupper($termino)).'%';
                // SIN los ceros: la columna es un ENTERO y «000308» tecleado tal
                // cual no encuentra al 308. Sin dígitos se omite la condición:
                // un `like '%%'` traería la tabla entera.
                $digitos = ltrim(preg_replace('/\D/', '', $termino), '0');

                $q->where(fn ($s) => $s
                    ->whereHas('carnet.beneficiario', fn ($b) => $b->buscar($termino))
                    ->when($digitos !== '', fn ($n) => $n->orWhere('guias_movimiento.nro', 'like', '%'.$digitos.'%'))
                    // El origen y el destino son lo que un control pregunta:
                    // «¿qué salió para Santa Cruz esta semana?».
                    ->orWhere('origen', $operador, $like)
                    ->orWhere('destino', $operador, $like));
            })
            ->when($filtros['estado'], fn ($q, $estado) => $q->where('guias_movimiento.estado', $estado))
            ->when($filtros['piscicultura'] !== null, fn ($q) => $q->where(
                'guias_movimiento.es_piscicultura',
                $filtros['piscicultura'],
            ))
            // Por la SOLICITUD y no por la emisión: la emisión está en NULL
            // mientras la guía es un borrador, y esas filas irían al fondo.
            ->latest('fecha_solicitud')
            ->latest('id')
            ->paginate($filtros['por_pagina'])
            ->withQueryString()
            ->through($this->resumir(...));

        return Inertia::render('panel/guias/index', [
            'guias' => $guias,
            'filtros' => $filtros,
            'estados' => EstadoGuia::opciones(),
            'opcionesPorPagina' => Paginacion::OPCIONES,
        ]);
    }

    /**
     * Formulario — GET /panel/guias/crear
     */
    public function create(Request $request): Response
    {
        // `?carnet=` llega desde la ficha del carnet: resuelve también a la persona.
        $carnetElegido = $request->integer('carnet')
            ? Carnet::query()->find($request->integer('carnet'))
            : null;

        $beneficiarioId = $carnetElegido?->beneficiario_id ?? $request->integer('beneficiario');

        $beneficiario = $beneficiarioId
            ? Beneficiario::query()->find($beneficiarioId)
            : null;

        return Inertia::render('panel/guias/crear', [
            'beneficiario' => $beneficiario ? [
                'id' => $beneficiario->id,
                'nombreCompleto' => $beneficiario->nombreCompleto,
                'documento_identidad' => $beneficiario->documento_identidad,
                'foto_url' => $beneficiario->foto_url,

                // Misma forma que devuelve el autocompletado, para que la
                // pantalla trate igual a la persona preseleccionada y a la que
                // se busca a mano.
                'carnets_vigentes' => $beneficiario->carnets()
                    ->vigentes()
                    ->with(['codigo', 'asociacion'])
                    ->get()
                    ->map(fn (Carnet $c): array => $c->resumenParaEmitir())
                    ->values()
                    ->all(),
            ] : null,

            // Se preelige solo si figura entre los vigentes: el formulario no lo valida.
            'carnetElegido' => $carnetElegido?->id,

            ...$this->catalogosDelFormulario(),
        ]);
    }

    /**
     * Emitir — POST /panel/guias
     */
    public function store(EmitirGuiaRequest $request): RedirectResponse
    {
        $datos = $request->validated();

        try {
            $guia = $this->servicio->emitir(
                Carnet::query()->findOrFail($datos['carnet_id']),
                $datos,
                $datos['detalles'],
                OrigenTramite::Ventanilla,
                // La fecha de solicitud es hoy: la pone el servidor, no el formulario.
                now(),
            );
        } catch (PermisoOperativoException $e) {
            // Nada de esto tiene arreglo desde otro campo del formulario: lo
            // que falla es el carnet elegido o el cuadro de productos.
            $campo = str_contains($e->getMessage(), 'detalle') ? 'detalles' : 'carnet_id';

            return back()->withInput()->withErrors([$campo => $e->getMessage()]);
        }

        return redirect()
            ->route('guias.show', $guia)
            ->with('exito', "Guía N° {$guia->numero_legible} registrada, PENDIENTE de cobro. ".
                'Al pagarse en Recaudaciones queda aprobada y recién ahí ampara el traslado.');
    }

    /**
     * Corregir el borrador — GET /panel/guias/{guia}/editar
     */
    public function edit(GuiaMovimiento $guia): Response|RedirectResponse
    {
        if (! $guia->puedeEditarse()) {
            return redirect()
                ->route('guias.show', $guia)
                ->withErrors(['general' => PermisoOperativoException::guiaNoSePuedeEditar(
                    mb_strtolower($guia->estado->etiqueta()),
                )->getMessage()]);
        }

        $guia->load([
            'carnet:id,beneficiario_id,tipo_actor,nro,fecha_emision,aprovechamiento_id,estado,fecha_vencimiento',
            'carnet.codigo',
            'carnet.beneficiario:id,ci,complemento,departamento_id,primerNombre,segundoNombre,apellidoPaterno,apellidoMaterno,apellidoCasado,foto',
            'detalles',
            // Entera: `documento_identidad` y `estaVigente()` leen varias columnas.
            'aprovechamiento.beneficiario.aprovechamientos',
        ]);

        return Inertia::render('panel/guias/editar', [
            // La persona y el carnet llegan FIJOS: cambiar de titular no es
            // corregir, es emitir otro.
            'guia' => [
                'id' => $guia->id,
                'numero_legible' => $guia->numero_legible,
                'beneficiario' => $guia->carnet?->beneficiario?->nombreCompleto,
                'documento' => $guia->carnet?->beneficiario?->documento_identidad,
                'foto_url' => $guia->carnet?->beneficiario?->foto_url,
                'carnet_codigo' => $guia->carnet?->codigo_legible,
                'carnet_registro' => $guia->carnet?->registro_legible,

                ...$this->renglonesDelPapel($guia),
                'fecha_solicitud' => $guia->fecha_solicitud?->toDateString(),
                'detalles' => $this->resumirDetalle($guia),

                // El pescador y su autorización ya elegidos, con lo que la propia guía tiene descontado.
                'aprovechamiento_id' => $guia->aprovechamiento_id,
                'pescador' => $this->pescadorParaEditar($guia),
            ],

            // Los que la guía ya usa siguen en la lista aunque SIREB ya no los mande.
            ...$this->catalogosDelFormulario($guia->detalles->pluck('especie', 'sireb_tarifa_id')->all(), $guia),
        ]);
    }

    /**
     * Guardar la corrección — PATCH /panel/guias/{guia}
     */
    public function update(ActualizarGuiaRequest $request, GuiaMovimiento $guia): RedirectResponse
    {
        $datos = $request->validated();

        try {
            // `validated()` devuelve SOLO las claves que vinieron, así que el
            // servicio normaliza cada renglón con `?? null`. Ver CLAUDE.md.
            $this->servicio->editar($guia, $datos, $datos['detalles']);
        } catch (PermisoOperativoException $e) {
            $campo = str_contains($e->getMessage(), 'detalle') ? 'detalles' : 'general';

            return back()->withInput()->withErrors([$campo => $e->getMessage()]);
        }

        return redirect()
            ->route('guias.show', $guia)
            ->with('exito', "Guía N° {$guia->numero_legible} corregida.");
    }

    /**
     * Eliminar — DELETE /panel/guias/{guia}
     */
    public function destroy(MotivoRequest $request, GuiaMovimiento $guia, ConfirmarPagoService $pagos): RedirectResponse
    {
        $numero = $guia->numero_legible;

        try {
            $this->servicio->eliminar($guia, $request->validated()['motivo']);
        } catch (PermisoOperativoException $e) {
            return back()->withErrors(['motivo' => $e->getMessage()]);
        } catch (SirebException $e) {
            if (! $e->frenaPorPago()) {
                throw $e;
            }

            $resultado = $pagos->alNoPoderEliminar($guia);

            return redirect()->route('guias.show', $guia)->with($resultado['aprobado'] ? 'exito' : 'aviso', $resultado['mensaje']);
        }

        return redirect()
            ->route('guias.index')
            ->with('exito', "Guía N° {$numero} eliminada. El motivo quedó en la auditoría, y el ".
                'número del talonario queda con un hueco.');
    }

    /**
     * FICHA — GET /panel/guias/{guia}
     */
    public function show(GuiaMovimiento $guia): Response
    {
        $guia->load([
            'carnet:id,beneficiario_id,tipo_actor,asociacion_id,nro,fecha_emision,aprovechamiento_id,estado,fecha_vencimiento',
            'carnet.codigo',
            'carnet.beneficiario:id,ci,complemento,departamento_id,primerNombre,segundoNombre,apellidoPaterno,apellidoMaterno,apellidoCasado,foto',
            'asociacion:id,nombre,sigla',
            'detalles',
            'codigo',
            'aprovechamiento.beneficiario',
        ]);

        // El recibo del trámite —uno solo— y cuántas boletas faltan controlar.
        $recibo = $guia->recibo;

        return Inertia::render('panel/guias/ver', [
            // Solo al abrir «Generar nueva liquidación» (partial reload): consulta a SIREB.
            'cotizacion_renovacion' => Inertia::optional(fn () => app(RenovarLiquidacionService::class)->cotizar($guia)),
            'guia' => [
                ...$this->resumir($guia),
                // Solo en la ficha: en el listado haría una consulta por fila.
                'codigo' => $guia->codigo_legible,
                'asociacion_nombre' => $guia->asociacion?->nombre,
                'procedencia' => self::procedencia($guia),

                'detalles' => $this->resumirDetalle($guia),
            ],

            // El PDF guardado al emitirse (null si todavía no hay): ver DocumentoEmitidoService.
            'pdf' => DocumentoEmitidoService::resumen($guia),
            'pdf_recibo' => $recibo ? DocumentoEmitidoService::resumen($recibo) : null,

            // El recibo del trámite: uno solo, emitido cuando SIREB confirma el pago.
            'recibo' => $recibo ? [
                'id' => $recibo->id,
                'numero_recibo' => $recibo->numero_recibo,
                'monto_total' => (float) $recibo->monto_total,
                'emitido_en' => $recibo->created_at?->toIso8601String(),
                'numero_boleta' => $recibo->numero_boleta,
                'entidad_bancaria' => $recibo->entidad_bancaria,
                'fecha_pago' => $recibo->fecha_pago?->toDateString(),
            ] : null,
        ]);
    }

    /**
     * Revocar — PATCH /panel/guias/{guia}/revocar
     */
    public function revocar(MotivoRequest $request, GuiaMovimiento $guia): RedirectResponse
    {
        try {
            $this->servicio->revocar($guia, $request->validated()['motivo']);
        } catch (PermisoOperativoException $e) {
            return back()->withErrors(['motivo' => $e->getMessage()]);
        }

        return redirect()
            ->route('guias.show', $guia)
            ->with('exito', 'Guía revocada. El número queda ocupado: la hoja del talonario se gastó.');
    }

    /**
     * Verificar pago — POST /panel/guias/{guia}/verificar-pago
     *
     * Pregunta a SIREB; si está pagado, lo aprueba y emite el recibo.
     */
    public function verificarPago(GuiaMovimiento $guia, ConfirmarPagoService $pagos): RedirectResponse
    {
        $resultado = $pagos->verificar($guia);

        return back()->with($resultado['aprobado'] ? 'exito' : 'aviso', $resultado['mensaje']);
    }

    /**
     * Generar nueva liquidación — POST /panel/guias/{guia}/renovar-liquidacion
     *
     * La vencida sin pago pasa al historial y se pide otra con la tarifa vigente.
     */
    public function renovarLiquidacion(GuiaMovimiento $guia, RenovarLiquidacionService $renovacion): RedirectResponse
    {
        $resultado = $renovacion->renovar($guia);

        return back()->with($resultado['renovada'] ? 'exito' : 'aviso', $resultado['mensaje']);
    }

    /**
     * Cargar pago — POST /panel/guias/{guia}/cargar-pago
     *
     * Lo carga en SIREB, que lo valida allá.
     */
    public function cargarPago(CargarPagoRequest $request, GuiaMovimiento $guia, CargarPagoService $carga): RedirectResponse
    {
        $datos = $request->validated();
        $resultado = $carga->cargar(
            $guia,
            $datos['numero_transaccion'],
            $datos['entidad_bancaria_id'] ?? null,
            $datos['banco'] ?? null,
            $datos['fecha_deposito'],
            $request->file('comprobante'),
        );

        return back()->with($resultado['cargado'] ? 'exito' : 'aviso', $resultado['mensaje']);
    }

    /** El QR de pago que genera SIREB, si el cobro sigue pendiente y sin pago. */
    public function consultarQr(GuiaMovimiento $guia, CobroQrService $cobro): JsonResponse
    {
        return response()->json($cobro->qr($guia, desdeElPanel: true));
    }

    /** Con el QR abierto, la ventana pregunta si ya se pagó; si sí, queda aprobado. */
    public function estadoQr(GuiaMovimiento $guia, CobroQrService $cobro): JsonResponse
    {
        return response()->json($cobro->estado($guia));
    }

    /** Solo en test: paga el QR de prueba en SIREB y aprueba el trámite. */
    public function simularPagoQr(GuiaMovimiento $guia, CobroQrService $cobro): RedirectResponse
    {
        $resultado = $cobro->simularPago($guia);

        return back()->with($resultado['aprobado'] ? 'exito' : 'aviso', $resultado['mensaje']);
    }

    //  Auxiliares

    /**
     * Lo que los dos formularios necesitan del servidor.
     *
     * Los catálogos y la tarifa salen de acá y NO escritos en React: el
     * descuento de piscicultura es plata, y duplicarlo deja dos verdades.
     *
     * @return array<string, mixed>
     */
    private function catalogosDelFormulario(array $ademas = [], ?GuiaMovimiento $guia = null): array
    {
        // Los productos son las tarifas del servicio de la guía en SIREB. null = SIREB no responde.
        $tarifas = $this->servicio->productos();
        $productos = collect($tarifas ?? []);

        foreach ($ademas as $tarifaId => $especie) {
            if (! $productos->contains('id', $tarifaId)) {
                $productos->push(['id' => $tarifaId, 'nombre' => $especie, 'precio_kg' => null, 'estado' => false]);
            }
        }

        return [
            'productos' => $productos->values()->all(),
            'sirebDisponible' => $tarifas !== null,
            'servicioConfigurado' => app(TarifarioSireb::class)->servicioId(ConceptoArancel::Guia) !== null,
            'medios' => MedioTransporte::opciones(),
            'tiposTransporte' => TipoTransporte::opciones(),
            'condiciones' => CondicionProducto::opciones(),
            'vigencia' => Vigencia::texto(TramiteConVigencia::Guia),
            'descuentoPiscicultura' => GuiaMovimiento::DESCUENTO_PISCICULTURA,
            // Origen y destino, de Territorio; al corregir, con lo que ya tenía aunque esté inactivo.
            'territorio' => CadenaTerritorial::opciones(collect(['provincia', 'municipio', 'localidad'])
                ->mapWithKeys(fn (string $n): array => [$n => [$guia?->{"origen_{$n}_id"}, $guia?->{"destino_{$n}_id"}]])
                ->all()),
        ];
    }

    /**
     * Los renglones del papel, como los leen el formulario y la ficha.
     *
     * @return array<string, mixed>
     */
    private function renglonesDelPapel(GuiaMovimiento $guia): array
    {
        return [
            // Los ids para el formulario de corrección; los nombres, como quedaron en el papel.
            ...collect(['origen', 'destino'])->flatMap(fn (string $e): array => [
                $e => $guia->{$e},
                ...collect(['departamento', 'provincia', 'municipio', 'localidad'])->flatMap(fn (string $n): array => [
                    "{$e}_{$n}" => $guia->{"{$e}_{$n}"},
                    "{$e}_{$n}_id" => $guia->{"{$e}_{$n}_id"},
                ])->all(),
            ])->all(),

            'medio_transporte' => $guia->medio_transporte?->value,
            'medio_transporte_etiqueta' => $guia->medio_transporte?->etiqueta(),
            'tipo_transporte' => $guia->tipo_transporte?->value,
            'tipo_transporte_etiqueta' => $guia->tipo_transporte?->etiqueta(),
            'transporte_nombre' => $guia->transporte_nombre,
            'transporte_placa' => $guia->transporte_placa,
            'transporte_capacidad_kg' => $guia->transporte_capacidad_kg !== null
                ? (float) $guia->transporte_capacidad_kg
                : null,

            'es_piscicultura' => (bool) $guia->es_piscicultura,
            'observaciones' => $guia->observaciones,
        ];
    }

    /**
     * El cuadro D, fila por fila.
     *
     * @return array<int, array<string, mixed>>
     */
    private function resumirDetalle(GuiaMovimiento $guia): array
    {
        return $guia->detalles
            ->map(fn (GuiaDetalle $d): array => [
                'id' => $d->id,
                'tarifa_sireb' => $d->sireb_tarifa_id,
                'especie' => $d->especie,
                'condicion' => $d->condicion->value,
                'condicion_etiqueta' => $d->condicion->etiqueta(),
                'cantidad_kg' => (float) $d->cantidad_kg,
                'precio_kg' => (float) $d->precio_kg,
                'importe_total' => (float) $d->importe_total,
            ])
            ->values()
            ->all();
    }

    /**
     * De quién es el pescado: el pescador y su autorización. Null si es de criadero.
     * Necesita `aprovechamiento.beneficiario` cargado entero.
     */
    public static function procedencia(GuiaMovimiento $guia): ?array
    {
        $a = $guia->aprovechamiento;

        return $a === null ? null : [
            'aprovechamiento_id' => $a->id,
            'numero' => $a->numeroLegible(),
            'escala' => $a->escala,
            'beneficiario_id' => $a->beneficiario_id,
            'pescador' => $a->beneficiario?->nombreCompleto,
            'documento' => $a->beneficiario?->documento_identidad,
        ];
    }

    /**
     * El pescador ya elegido, con la misma forma que el buscador. A su autorización
     * se le suman los kilos de esta guía: al corregir, vuelven antes de descontar.
     */
    private function pescadorParaEditar(GuiaMovimiento $guia): ?array
    {
        $b = $guia->aprovechamiento?->beneficiario;

        if ($b === null) {
            return null;
        }

        return [
            'id' => $b->id,
            'nombreCompleto' => $b->nombreCompleto,
            'documento_identidad' => $b->documento_identidad,
            'foto_url' => $b->foto_url,
            'autorizaciones_vendibles' => $b->aprovechamientos
                ->each(fn (AprovechamientoPesq $a) => $a->setRelation('beneficiario', $b))
                ->filter(fn (AprovechamientoPesq $a): bool => $a->motivoSinGuia() === null)
                ->map(fn (AprovechamientoPesq $a): array => [
                    'id' => $a->id,
                    'numero' => $a->numeroLegible(),
                    'escala' => $a->escala,
                    'volumen_total_kg' => (float) $a->volumen_total_kg,
                    'kilos_disponibles' => (float) $a->kilos_disponibles
                        + ($a->id === $guia->aprovechamiento_id ? (float) $guia->peso_total_kg : 0),
                    'fecha_vencimiento' => $a->fecha_vencimiento?->toDateString(),
                ])
                ->values()
                ->all(),
            'motivo_sin_venta' => $b->pagoAlgunaFaena() ? null : AprovechamientoPesq::SIN_FAENA_PAGADA,
        ];
    }

    /**
     * Los datos de una guía que pintan el listado y la ficha.
     *
     * @return array<string, mixed>
     */
    private function resumir(GuiaMovimiento $guia): array
    {
        $recibo = $guia->recibo;

        return [
            'id' => $guia->id,
            'nro' => $guia->nro,
            // Con los seis ceros del talonario: «000308».
            'numero_legible' => $guia->numero_legible,
            'etiqueta' => $guia->etiqueta,

            // Los dos salen del carnet: la guía no guarda a la persona.
            'carnet_id' => $guia->carnet_id,
            'carnet_codigo' => $guia->carnet?->codigo_legible,
            'carnet_registro' => $guia->carnet?->registro_legible,
            'beneficiario_id' => $guia->carnet?->beneficiario_id,
            'comercializador' => $guia->comercializador()?->nombreCompleto,
            'documento' => $guia->comercializador()?->documento_identidad,
            'foto_url' => $guia->comercializador()?->foto_url,
            'asociacion' => $guia->asociacion?->sigla ?? $guia->asociacion?->nombre,

            ...$this->renglonesDelPapel($guia),

            'ruta' => $guia->ruta,
            'peso_total_kg' => (float) $guia->peso_total_kg,

            // El factor va explícito para que la ficha pueda decir «se cobró al
            // 50%» sin recalcularlo: la regla vive en el modelo, en un solo lado.
            'factor_arancel' => $guia->factorArancel(),

            'estado' => $guia->estado->value,
            'estado_etiqueta' => $guia->etiquetaEstado(),
            'estado_color' => $guia->colorEstado(),
            'vigente' => $guia->estaVigente(),
            'caducada' => $guia->estaCaducada(),
            'horas_restantes' => $guia->horasRestantes(),

            // Las puertas del borrador: estado PENDIENTE y sin un peso cargado.
            // Se resuelven acá para que la pantalla no las recalcule.
            'puede_editarse' => $guia->puedeEditarse(),
            'puede_eliminarse' => $guia->puedeEliminarse() && $guia->sinPagoInformado(),
            'puede_revocarse' => $guia->estado->permiteRevocacion(),
            'ya_fue_aprobada' => $guia->yaFueAprobada(),
            // El cobro está en SIREB: la ficha muestra su estado y ofrece verificar el pago.
            'sireb' => $guia->resumenSireb(),
            'puede_verificar_pago' => $guia->puedeVerificarPago(),
            'puede_cargar_pago' => $guia->puedeCargarPago(),
            // Por qué todavía no ampara. Se resuelve en el servidor: React no
            // vuelve a evaluar el estado.
            'motivo_sin_amparar' => $guia->motivoSinAmparar(),

            'monto' => $guia->montoACobrar(),

            // El recibo existe desde el ENVÍO; null mientras es borrador.
            'recibo_id' => $recibo?->id,
            'recibo_numero' => $recibo?->numero_recibo,
            // Los botones abren el PDF guardado directo de S3, como en la ficha.
            'pdf_enlace' => DocumentoEmitidoService::enlace($guia),
            'recibo_enlace' => DocumentoEmitidoService::enlace($recibo),
            'pescador' => $guia->aprovechamiento?->beneficiario?->nombreCompleto,

            // Un DÍA: con toDateString().
            'fecha_solicitud' => $guia->fecha_solicitud?->toDateString(),

            /*
             * Estas dos son MOMENTOS —los cinco días se cuentan desde la hora
             * de la firma— así que van con toIso8601String().
             */
            'fecha_emision' => $guia->fecha_emision?->toIso8601String(),
            'fecha_vencimiento' => $guia->fecha_vencimiento?->toIso8601String(),

            'registrado_en' => $guia->created_at?->toIso8601String(),
            // Desde dónde se registró: ventanilla, portal web o app.
            'origen_tramite' => $guia->origen_tramite?->value,
            'origen_tramite_etiqueta' => $guia->origen_tramite?->etiqueta(),
        ];
    }
}
