<?php

namespace App\Http\Controllers\Panel;

use App\Enums\ConceptoArancel;
use App\Enums\EstadoCarnet;
use App\Enums\OrigenTramite;
use App\Enums\TipoActor;
use App\Exceptions\CarnetInvalidoException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\StorageController;
use App\Http\Requests\Panel\CargarPagoRequest;
use App\Http\Requests\Panel\EditarCarnetRequest;
use App\Http\Requests\Panel\EmitirCarnetRequest;
use App\Http\Requests\Panel\MotivoRequest;
use App\Models\AprovechamientoPesq;
use App\Models\ArancelSireb;
use App\Models\ArancelTarifa;
use App\Models\Asociacion;
use App\Models\Beneficiario;
use App\Models\Carnet;
use App\Models\GuiaMovimiento;
use App\Models\PermisoFaena;
use App\Services\CargarPagoService;
use App\Services\CobroQrService;
use App\Services\ConfirmarPagoService;
use App\Services\DocumentoEmitidoService;
use App\Services\EmitirCarnetService;
use App\Services\RenovarLiquidacionService;
use App\Sireb\SirebException;
use App\Sireb\TarifarioSireb;
use App\Support\Archivos;
use App\Support\Paginacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 *  CARNETS — la credencial anual (paso 3 del flujo)
 */
class CarnetController extends Controller
{
    public function __construct(private readonly EmitirCarnetService $servicio) {}

    /**
     * Listado — GET /panel/carnets
     */
    public function index(Request $request): Response
    {
        $filtros = [
            'buscar' => $request->string('buscar')->trim()->value() ?: null,
            'estado' => $request->string('estado')->trim()->value() ?: null,
            'actor' => $request->string('actor')->trim()->value() ?: null,
            'por_pagina' => Paginacion::filas($request),
        ];

        $carnets = Carnet::query()
            // Ojo con pedir columnas sueltas: van las CINCO partes del nombre. La
            // que falte vuelve null y el método contesta cualquier cosa, sin error.
            ->with([
                // `codigo_legible` va en #[Appends]: sin precargar la relación,
                // serializar el listado dispara una consulta por fila.
                'codigo',
                'beneficiario:id,ci,complemento,departamento_id,primerNombre,segundoNombre,apellidoPaterno,apellidoMaterno,apellidoCasado,foto',
                'asociacion:id,nombre,sigla',
                'aprovechamiento',
            ])
            // Los dos conteos de `puedeEliminarse()`: sin ellos son dos consultas
            // más POR FILA solo para decidir si se dibuja un botón.
            ->withCount(['faenas', 'guias'])
            ->with(['documentoEmitido', 'recibo:id,recibible_type,recibible_id,numero_recibo', 'recibo.documentoEmitido'])
            ->when($filtros['buscar'], fn ($q, $termino) => $q->where(
                fn ($s) => $s
                    ->whereHas('beneficiario', fn ($b) => $b->buscar($termino))
                    // El código se busca NORMALIZADO —la gente lo copia del
                    // papel con los guiones de los grupos de cuatro— y por
                    // la RELACIÓN: desde el 22/09/2026 vive en `codigos`.
                    ->orWhereHas('codigo', fn ($c) => $c->where(
                        'codigo', 'like', '%'.Carnet::normalizarCodigo($termino).'%',
                    )),
            ))
            ->when($filtros['estado'], fn ($q, $estado) => $q->where('carnets.estado', $estado))
            ->when($filtros['actor'], fn ($q, $actor) => $q->where('carnets.tipo_actor', $actor))
            // Por `created_at` y no por la fecha de solicitud, que el operador
            // declara y puede ser pasada. El `id` desempata, o el paginado
            // repite filas entre páginas.
            ->orderByDesc('carnets.created_at')
            ->orderByDesc('carnets.id')
            ->paginate($filtros['por_pagina'])
            ->withQueryString()
            ->through($this->resumir(...));

        return Inertia::render('panel/carnets/index', [
            'carnets' => $carnets,
            'filtros' => $filtros,
            'estados' => EstadoCarnet::opciones(),
            'actores' => TipoActor::opciones(),
            'opcionesPorPagina' => Paginacion::OPCIONES,
        ]);
    }

    /**
     * Formulario — GET /panel/carnets/crear
     *
     * Acepta `?beneficiario=7` para llegar desde la ficha de la persona con el
     * buscador ya resuelto.
     */
    public function create(Request $request, TarifarioSireb $tarifario): Response
    {

        // `?reemplaza=` llega de «Reponer»: solo vale sobre un carnet ya revocado.
        $reemplaza = $request->integer('reemplaza')
            ? Carnet::query()->where('estado', EstadoCarnet::Revocado)->find($request->integer('reemplaza'))
            : null;

        // `?aprovechamiento=` llega de la ficha del cupo: trae la persona y la bolsa.
        $cupo = $request->integer('aprovechamiento')
            ? AprovechamientoPesq::query()->find($request->integer('aprovechamiento'))
            : null;

        $beneficiarioId = $reemplaza?->beneficiario_id ?? $cupo?->beneficiario_id ?? $request->integer('beneficiario');

        $beneficiario = $beneficiarioId
            ? Beneficiario::query()->find($beneficiarioId)
            : null;

        return Inertia::render('panel/carnets/crear', [
            'beneficiario' => $beneficiario ? [
                'id' => $beneficiario->id,
                'nombreCompleto' => $beneficiario->nombreCompleto,
                'documento_identidad' => $beneficiario->documento_identidad,
                'foto_url' => $beneficiario->foto_url,

                // Sus bolsas madre, con la MISMA forma que devuelve el buscador:
                // la pantalla tiene que decir lo mismo venga preseleccionada o no.
                'cupos_elegibles' => BeneficiarioController::cuposElegibles($beneficiario),
            ] : null,

            // Los datos del carnet que se repone, para no volver a elegirlos.
            'reposicion' => $reemplaza ? [
                'registro' => $reemplaza->registro_legible,
                'codigo' => $reemplaza->codigo_legible,
                'asociacion_id' => $reemplaza->asociacion_id,
                'tipo_actor' => $reemplaza->tipo_actor->value,
                'aprovechamiento_id' => $reemplaza->aprovechamiento_id,
            ] : null,

            'aprovechamientoId' => $cupo?->id,

            'asociaciones' => Asociacion::query()
                ->activas()
                ->ordenAlfabetico()
                ->get(['id', 'nombre', 'sigla'])
                ->map(fn (Asociacion $a): array => [
                    'id' => $a->id,
                    'nombre' => $a->nombre,
                    'sigla' => $a->sigla,
                ])
                ->all(),

            // Solo las que tienen tarifa definida en Aranceles › Carnet: sin ella no se cobra.
            'actividades' => self::actividadesConTarifa(),
            // El precio de cada actividad, de referencia: null si SIREB no responde.
            'precios' => self::preciosPorActividad($tarifario),
            'servicioConfigurado' => $tarifario->servicioId(ConceptoArancel::Carnet) !== null,
        ]);
    }

    /** Las actividades con tarifa definida en el arancel Carnet, con la etiqueta que les puso la unidad. */
    private static function actividadesConTarifa(): array
    {
        $etiquetas = ArancelSireb::de(ConceptoArancel::Carnet)?->tarifasDefinidas()->pluck('etiqueta', 'clave')->all() ?? [];

        return collect(TipoActor::opciones())
            ->filter(fn (array $o): bool => isset($etiquetas[$o['value']]))
            ->map(fn (array $o): array => [...$o, 'label' => $etiquetas[$o['value']]])
            ->values()
            ->all();
    }

    /**
     * La tarifa definida de cada actividad, para mostrar: null si SIREB no responde;
     * la actividad en null si no tiene tarifa definida o SIREB la dio de baja.
     */
    private static function preciosPorActividad(TarifarioSireb $tarifario): ?array
    {
        $tarifas = $tarifario->tarifas(ConceptoArancel::Carnet);

        if ($tarifas === null) {
            return null;
        }

        $porId = collect($tarifas)->keyBy('id');

        // La definida en Aranceles, si SIREB la tiene activa; si no, null y la pantalla avisa.
        return collect(TipoActor::cases())->mapWithKeys(function (TipoActor $a) use ($porId): array {
            $tarifa = $porId->get(ArancelTarifa::idDe(ConceptoArancel::Carnet, $a->value) ?? '');

            return [$a->value => $tarifa !== null && $tarifa['activa']
                ? ['etiqueta' => $tarifa['etiqueta'], 'monto' => $tarifa['monto']]
                : null];
        })->all();
    }

    /**
     * Emitir — POST /panel/carnets
     */
    public function store(EmitirCarnetRequest $request): RedirectResponse
    {
        $datos = $request->validated();

        // ANTES de abrir la transacción, y el `catch` los borra: una transacción
        // deshace filas, no escrituras en disco. Van por StorageController.
        $subidos = [
            'archivo_ci' => app(StorageController::class)->file($request->file('archivo_ci'), 'carnets'),
            'archivo_asociacion' => app(StorageController::class)->file($request->file('archivo_asociacion'), 'carnets'),
        ];

        try {
            $carnet = $this->servicio->emitir(
                Beneficiario::query()->findOrFail($datos['beneficiario_id']),
                Asociacion::query()->findOrFail($datos['asociacion_id']),
                TipoActor::from($datos['tipo_actor']),
                OrigenTramite::Ventanilla,
                // La fecha de solicitud es hoy: la pone el servidor, no el formulario.
                now(),
                // `?? null`: `validated()` devuelve SOLO las claves que vinieron,
                // así que un nullable ausente revienta si se lee directo.
                isset($datos['aprovechamiento_id'])
                    ? AprovechamientoPesq::query()->find($datos['aprovechamiento_id'])
                    : null,
                $subidos['archivo_ci'],
                $subidos['archivo_asociacion'],
            );
        } catch (CarnetInvalidoException $e) {
            foreach ($subidos as $ruta) {
                Archivos::borrar($ruta);
            }

            // Error DEL CAMPO de la persona y no un cartel suelto: las reglas que
            // puede romper son todas sobre la persona elegida.
            return back()
                ->withInput()
                ->withErrors(['beneficiario_id' => $e->getMessage()]);
        }

        return redirect()
            ->route('carnets.show', $carnet)
            ->with('exito', sprintf(
                'Carnet %s registrado, PENDIENTE de cobro. Al pagarse en Recaudaciones queda '.
                'aprobado, y recién ahí se imprime el plástico.',
                $carnet->codigo_legible,
            ));
    }

    /**
     * FICHA — GET /panel/carnets/{carnet}
     */
    public function show(Carnet $carnet): Response
    {
        $carnet->load([
            // `foto` va en el select: la ficha muestra el retrato del titular,
            // y `foto_url` es un accesor que lee esa columna. Sin ella vuelve
            // null y la foto no aparece, sin ningún error.
            'beneficiario:id,ci,complemento,departamento_id,primerNombre,segundoNombre,apellidoPaterno,apellidoMaterno,apellidoCasado,foto',
            'asociacion:id,nombre,sigla',
            'aprovechamiento',
        ]);

        // El recibo del trámite —uno solo— y cuántas boletas faltan controlar.
        $recibo = $carnet->recibo;

        return Inertia::render('panel/carnets/ver', [
            // Solo al abrir «Generar nueva liquidación» (partial reload): consulta a SIREB.
            'cotizacion_renovacion' => Inertia::optional(fn () => app(RenovarLiquidacionService::class)->cotizar($carnet)),
            'carnet' => [
                ...$this->resumir($carnet),

                // Para la vista previa del plástico y para la ficha.
                'foto_url' => $carnet->beneficiario?->foto_url,
                'documento_identidad' => $carnet->beneficiario?->documento_identidad,
                'localidad' => $carnet->beneficiario?->domicilio()['lugar'],
                'provincia' => $carnet->beneficiario?->domicilio()['region'],
                'asociacion_nombre' => $carnet->asociacion?->nombre,

                // La autorización que respalda el carnet: sus kilos salen fijos en cada faena.
                'cupo' => $carnet->aprovechamiento ? [
                    'id' => $carnet->aprovechamiento->id,
                    'descripcion' => $carnet->aprovechamiento->escala,
                    'volumen_total_kg' => (float) $carnet->aprovechamiento->volumen_total_kg,
                    'kilos_disponibles' => (float) $carnet->aprovechamiento->kilos_disponibles,
                    'vigente' => $carnet->aprovechamiento->estaVigente(),

                    // Las tres FECHAS y el estado: sin ellas, la tarjeta decía
                    // los kilos y nada más, y la pregunta de un control es
                    // hasta cuándo vale esa autorización.
                    'estado_etiqueta' => $carnet->aprovechamiento->estado->etiqueta(),
                    'estado_color' => $carnet->aprovechamiento->estado->color(),
                    'ya_fue_aprobado' => $carnet->aprovechamiento->yaFueAprobado(),
                    'fecha_solicitud' => $carnet->aprovechamiento->fecha_solicitud?->toDateString(),
                    'fecha_emision' => $carnet->aprovechamiento->fecha_emision?->toDateString(),
                    'fecha_vencimiento' => $carnet->aprovechamiento->fecha_vencimiento?->toDateString(),
                ] : null,

            ],

            // Las salidas emitidas con ESTE carnet. Al revocarlo siguen valiendo.
            'faenas' => $carnet->faenas()
                ->latest('permisos_faena.nro')
                ->get()
                ->each(fn (PermisoFaena $f) => $f->setRelation('carnet', $carnet))
                ->map(fn (PermisoFaena $f): array => [
                    'id' => $f->id,
                    'numero_legible' => $f->numero_legible,
                    'kilos_extraidos' => (float) $f->kilos_extraidos,
                    'estado_etiqueta' => $f->etiquetaEstado(),
                    'estado_color' => $f->colorEstado(),
                    'vigente' => $f->estaVigente(),
                    'region_desde' => $f->region_desde,
                    'region_hasta' => $f->region_hasta,
                    'fecha_solicitud' => $f->fecha_solicitud?->toDateString(),
                    'fecha_salida' => $f->fecha_salida?->toDateString(),
                    'fecha_desembarque' => $f->fecha_desembarque?->toDateString(),
                ])
                ->all(),

            // Los traslados emitidos con ESTE carnet. Al revocarlo siguen valiendo.
            'guias' => $carnet->guias()
                ->latest('guias_movimiento.nro')
                ->get()
                ->map(fn (GuiaMovimiento $g): array => [
                    'id' => $g->id,
                    'numero_legible' => $g->numero_legible,
                    'estado_etiqueta' => $g->etiquetaEstado(),
                    'estado_color' => $g->colorEstado(),
                    'vigente' => $g->estaVigente(),
                    'origen' => $g->origen,
                    'destino' => $g->destino,
                    'peso_total_kg' => (float) $g->peso_total_kg,
                    'es_piscicultura' => (bool) $g->es_piscicultura,
                    // MOMENTOS: los cinco días se cuentan con hora.
                    'fecha_emision' => $g->fecha_emision?->toIso8601String(),
                    'fecha_vencimiento' => $g->fecha_vencimiento?->toIso8601String(),
                ])
                ->all(),

            // El PDF guardado al emitirse (null si todavía no hay): ver DocumentoEmitidoService.
            'pdf' => DocumentoEmitidoService::resumen($carnet),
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
     * Revocar — PATCH /panel/carnets/{carnet}/revocar
     */
    public function revocar(MotivoRequest $request, Carnet $carnet): RedirectResponse
    {
        try {
            $this->servicio->revocar($carnet, $request->validated()['motivo']);
        } catch (CarnetInvalidoException $e) {
            return back()->withErrors(['motivo' => $e->getMessage()]);
        }

        return redirect()
            ->route('carnets.show', $carnet)
            ->with('exito', 'Carnet revocado. La verificación pública ya lo informa como revocado.');
    }

    /**
     * Reponer — PATCH /panel/carnets/{carnet}/reponer
     *
     * Revoca el actual y abre el formulario con los datos del anterior.
     */
    public function reponer(MotivoRequest $request, Carnet $carnet): RedirectResponse
    {
        try {
            $this->servicio->reponer($carnet, $request->validated()['motivo']);
        } catch (CarnetInvalidoException $e) {
            return back()->withErrors(['motivo' => $e->getMessage()]);
        }

        return redirect()
            ->route('carnets.create', ['reemplaza' => $carnet->id])
            ->with('exito', "Carnet N° {$carnet->registro_legible} revocado. Registre el nuevo: ya tiene los datos del anterior.");
    }

    /**
     * Formulario de corrección — GET /panel/carnets/{carnet}/editar
     */
    public function edit(Carnet $carnet, TarifarioSireb $tarifario): Response
    {
        $carnet->load(['codigo', 'beneficiario', 'asociacion', 'aprovechamiento']);

        return Inertia::render('panel/carnets/editar', [
            'carnet' => [
                'id' => $carnet->id,
                'codigo' => $carnet->codigo_legible,
                // El titular y la actividad NO se corrigen: van solo para
                // mostrarse. Cambiarlos sería otro carnet, no una corrección.
                'beneficiario' => $carnet->beneficiario?->nombreCompleto,
                'documento' => $carnet->beneficiario?->documento_identidad,
                'foto_url' => $carnet->beneficiario?->foto_url,
                'tipo_actor' => $carnet->tipo_actor->value,
                'tipo_actor_etiqueta' => $carnet->tipo_actor->etiqueta(),

                'asociacion_id' => $carnet->asociacion_id,
                // El de hoy de su actividad, de referencia. null sin SIREB o sin una única tarifa.
                'precio' => self::preciosPorActividad($tarifario)[$carnet->tipo_actor->value]['monto'] ?? null,
                'aprovechamiento_id' => $carnet->aprovechamiento_id,
                'fecha_solicitud' => $carnet->fecha_solicitud?->toDateString(),

                // Para decir «ya hay uno cargado» sin obligar a resubirlo.
                'archivo_ci_url' => Archivos::url($carnet->archivo_ci),
                'archivo_asociacion_url' => Archivos::url($carnet->archivo_asociacion),

                'cupos_elegibles' => $carnet->beneficiario
                    ? BeneficiarioController::cuposElegibles($carnet->beneficiario)
                    : [],
            ],

            'asociaciones' => Asociacion::query()
                ->activas()
                ->ordenAlfabetico()
                ->get(['id', 'nombre', 'sigla'])
                ->map(fn (Asociacion $a): array => [
                    'id' => $a->id,
                    'nombre' => $a->nombre,
                    'sigla' => $a->sigla,
                ])
                ->all(),

        ]);
    }

    /**
     * Guardar la corrección — PUT /panel/carnets/{carnet}
     */
    public function update(EditarCarnetRequest $request, Carnet $carnet): RedirectResponse
    {
        $datos = $request->validated();

        // Los NUEVOS, antes de la transacción; el `catch` los borra. Los viejos
        // quedan: es el precio de no dejar un carnet sin respaldo a medias.
        $subidos = [];

        foreach (['archivo_ci', 'archivo_asociacion'] as $campo) {
            $subidos[$campo] = $request->hasFile($campo)
                ? app(StorageController::class)->file($request->file($campo), 'carnets')
                : null;
        }

        try {
            $this->servicio->editar(
                $carnet,
                Asociacion::query()->findOrFail($datos['asociacion_id']),
                now()->parse($datos['fecha_solicitud']),
                isset($datos['aprovechamiento_id'])
                    ? AprovechamientoPesq::query()->find($datos['aprovechamiento_id'])
                    : null,
                $subidos['archivo_ci'],
                $subidos['archivo_asociacion'],
            );
        } catch (CarnetInvalidoException $e) {
            foreach (array_filter($subidos) as $ruta) {
                Archivos::borrar($ruta);
            }

            return back()->withInput()->withErrors(['asociacion_id' => $e->getMessage()]);
        }

        return redirect()
            ->route('carnets.show', $carnet)
            ->with('exito', 'Carnet corregido.');
    }

    /**
     * Eliminar — DELETE /panel/carnets/{carnet}
     */
    public function destroy(MotivoRequest $request, Carnet $carnet, ConfirmarPagoService $pagos): RedirectResponse
    {
        $codigo = $carnet->codigo_legible;

        try {
            $this->servicio->eliminar($carnet, $request->validated()['motivo']);
        } catch (CarnetInvalidoException $e) {
            return back()->withErrors(['motivo' => $e->getMessage()]);
        } catch (SirebException $e) {
            if (! $e->frenaPorPago()) {
                throw $e;
            }

            $resultado = $pagos->alNoPoderEliminar($carnet);

            return redirect()->route('carnets.show', $carnet)->with($resultado['aprobado'] ? 'exito' : 'aviso', $resultado['mensaje']);
        }

        return redirect()
            ->route('carnets.index')
            ->with('exito', "Carnet {$codigo} eliminado. El motivo quedó en la auditoría.");
    }

    /**
     * Verificar pago — POST /panel/carnets/{carnet}/verificar-pago
     *
     * Pregunta a SIREB; si está pagado, lo aprueba y emite el recibo.
     */
    public function verificarPago(Carnet $carnet, ConfirmarPagoService $pagos): RedirectResponse
    {
        $resultado = $pagos->verificar($carnet);

        return back()->with($resultado['aprobado'] ? 'exito' : 'aviso', $resultado['mensaje']);
    }

    /**
     * Generar nueva liquidación — POST /panel/carnets/{carnet}/renovar-liquidacion
     *
     * La vencida sin pago pasa al historial y se pide otra con la tarifa vigente.
     */
    public function renovarLiquidacion(Carnet $carnet, RenovarLiquidacionService $renovacion): RedirectResponse
    {
        $resultado = $renovacion->renovar($carnet);

        return back()->with($resultado['renovada'] ? 'exito' : 'aviso', $resultado['mensaje']);
    }

    /**
     * Cargar pago — POST /panel/carnets/{carnet}/cargar-pago
     *
     * Lo carga en SIREB, que lo valida allá.
     */
    public function cargarPago(CargarPagoRequest $request, Carnet $carnet, CargarPagoService $carga): RedirectResponse
    {
        $datos = $request->validated();
        $resultado = $carga->cargar(
            $carnet,
            $datos['numero_transaccion'],
            $datos['entidad_bancaria_id'] ?? null,
            $datos['banco'] ?? null,
            $datos['fecha_deposito'],
            $request->file('comprobante'),
        );

        return back()->with($resultado['cargado'] ? 'exito' : 'aviso', $resultado['mensaje']);
    }

    /** El QR de pago que genera SIREB, si el cobro sigue pendiente y sin pago. */
    public function consultarQr(Carnet $carnet, CobroQrService $cobro): JsonResponse
    {
        return response()->json($cobro->qr($carnet, desdeElPanel: true));
    }

    /** Con el QR abierto, la ventana pregunta si ya se pagó; si sí, queda aprobado. */
    public function estadoQr(Carnet $carnet, CobroQrService $cobro): JsonResponse
    {
        return response()->json($cobro->estado($carnet));
    }

    /** Solo en test: paga el QR de prueba en SIREB y aprueba el trámite. */
    public function simularPagoQr(Carnet $carnet, CobroQrService $cobro): RedirectResponse
    {
        $resultado = $cobro->simularPago($carnet);

        return back()->with($resultado['aprobado'] ? 'exito' : 'aviso', $resultado['mensaje']);
    }

    //  Auxiliares

    /**
     * Los datos de un carnet que pintan el listado y la ficha.
     *
     * @return array<string, mixed>
     */
    private function resumir(Carnet $carnet): array
    {
        $recibo = $carnet->recibo;

        return [
            'id' => $carnet->id,
            'beneficiario_id' => $carnet->beneficiario_id,
            'beneficiario' => $carnet->beneficiario?->nombreCompleto,

            // En grupos de cuatro, igual que va impreso: es lo que se compara
            // contra el plástico y lo que se dicta por teléfono.
            'codigo' => $carnet->codigo_legible,

            // El número del libro, «000001». Vacío hasta que lo firman: se
            // asigna al aprobar, para no gastar uno en un carnet que se rechaza.
            'registro' => $carnet->registro_legible,
            'gestion' => $carnet->gestion,

            'tipo' => $carnet->tipo_actor->nombreCarnet(),
            'tipo_actor' => $carnet->tipo_actor->value,
            'tipo_actor_etiqueta' => $carnet->tipo_actor->etiqueta(),
            'tipo_actor_color' => $carnet->tipo_actor->color(),
            // El nombre COMPLETO: «ASOPESTRI» obliga a saberse el gremio de
            // memoria. La sigla va donde el espacio es angosto: el carnet impreso.
            'asociacion' => $carnet->asociacion?->nombre,
            'asociacion_sigla' => $carnet->asociacion?->sigla,

            // La foto y la cédula van en la misma celda que el nombre, igual
            // que en el listado de aprovechamientos.
            'foto_url' => $carnet->beneficiario?->foto_url,
            'documento' => $carnet->beneficiario?->documento_identidad,

            // Null en un comercializador, y es la regla: lo decide el enum.
            'cupo_kg' => $carnet->cupoImpreso(),

            // Cuándo se cargó, que no es la fecha de solicitud. Es un MOMENTO:
            // va con toIso8601String().
            'registrado_en' => $carnet->created_at?->toIso8601String(),
            // Desde dónde se registró: ventanilla, portal web o app.
            'origen_tramite' => $carnet->origen_tramite?->value,
            'origen_tramite_etiqueta' => $carnet->origen_tramite?->etiqueta(),

            /*
             * EL RECIBO, para poder imprimirlo sin entrar a la ficha. Existe
             * desde el ENVÍO, así que aparece en revisión y sigue después.
             */
            'recibo_id' => $recibo?->id,
            'recibo_numero' => $recibo?->numero_recibo,
            // Los botones abren el PDF guardado directo de S3, como en la ficha.
            'pdf_enlace' => DocumentoEmitidoService::enlace($carnet),
            'recibo_enlace' => DocumentoEmitidoService::enlace($recibo),

            'estado' => $carnet->estado->value,
            'estado_etiqueta' => $carnet->etiquetaEstado(),
            'estado_color' => $carnet->colorEstado(),
            'vigente' => $carnet->estaVigente(),
            'sin_efecto' => $carnet->sinEfecto(),
            'puede_imprimirse' => $carnet->puedeImprimirse(),
            'dias_para_vencer' => $carnet->diasParaVencer(),

            'puede_emitir_faenas' => $carnet->puedeEmitirFaenas(),
            'puede_emitir_guias' => $carnet->puedeEmitirGuias(),
            // Y si no puede, POR QUÉ: un carnet pendiente no es uno vencido.
            'motivo_sin_permisos' => $carnet->motivoSinPermisos(),

            // Corregir y eliminar llegan RESUELTAS, y no se deducen del estado en React.
            'puede_editarse' => $carnet->puedeEditarse(),
            'puede_eliminarse' => $carnet->puedeEliminarse() && $carnet->sinPagoInformado(),
            'puede_revocarse' => $carnet->estado->permiteRevocacion(),

            'monto' => $carnet->montoACobrar(),

            // El cobro está en SIREB: la ficha muestra su estado y ofrece verificar el pago.
            'sireb' => $carnet->resumenSireb(),
            'puede_verificar_pago' => $carnet->puedeVerificarPago(),
            'puede_cargar_pago' => $carnet->puedeCargarPago(),
            'ya_fue_aprobado' => $carnet->yaFueAprobado(),

            // Los dos respaldos de la emisión, listos para abrir.
            'archivo_ci_url' => Archivos::url($carnet->archivo_ci),
            'archivo_asociacion_url' => Archivos::url($carnet->archivo_asociacion),

            // Son DÍAS, no instantes: con toDateString(). Mandados como instante,
            // en UTC-4 la pantalla mostraría el día anterior.
            'fecha_solicitud' => $carnet->fecha_solicitud?->toDateString(),
            // NULL hasta la firma: recién ahí hay un carnet emitido.
            'fecha_emision' => $carnet->fecha_emision?->toDateString(),
            'fecha_vencimiento' => $carnet->fecha_vencimiento?->toDateString(),
        ];
    }
}
