<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Http\Controllers\StorageController;
use App\Http\Requests\Panel\GuardarBeneficiarioRequest;
use App\Models\AprovechamientoPesq;
use App\Models\Beneficiario;
use App\Models\Carnet;
use App\Models\Departamento;
use App\Models\GuiaMovimiento;
use App\Models\PermisoFaena;
use App\Models\Recibo;
use App\Services\DocumentoEmitidoService;
use App\Support\Archivos;
use App\Support\CadenaTerritorial;
use App\Support\ExpedienteBeneficiario;
use App\Support\Paginacion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 *  Módulo beneficiarios — controlador de ejemplo
 */
class BeneficiarioController extends Controller
{
    /**
     * Listado — GET /panel/beneficiarios
     */
    public function index(Request $request): Response
    {
        $filtros = [
            'buscar' => $request->string('buscar')->trim()->value() ?: null,
            // La lista de tamaños permitidos vive en App\Support\Paginacion: es
            // una regla de seguridad —el número llega por la barra de
            // direcciones— y la comparten todos los listados del panel.
            'por_pagina' => Paginacion::filas($request),
        ];

        $beneficiarios = Beneficiario::query()
            // scopeBuscar() vive en el modelo. Busca por CI, nombre, email o
            // teléfono, y ya resuelve la diferencia entre ILIKE (PostgreSQL) y
            // LIKE (SQLite). Ver app/Support/Sql.php.
            ->buscar($filtros['buscar'])

            // El último registrado arriba: es el que ventanilla acaba de cargar.
            ->orderByDesc('id')
            ->paginate($filtros['por_pagina'])

            // Sin withQueryString(), al hacer clic en «página 2» se perderían
            // los filtros y la búsqueda volvería a empezar de cero.
            ->withQueryString()

            // through() transforma cada fila SIN romper la paginación. Se envía
            // a React solo lo que la tabla realmente pinta: mandar el modelo
            // entero expondría datos de más y haría el JSON más pesado.
            ->through(fn (Beneficiario $b): array => [
                'id' => $b->id,

                // --- Columna «Beneficiario»: foto, nombre y cédula juntos
                'foto_url' => $b->foto_url,
                'nombreCompleto' => $b->nombreCompleto,
                'documento_identidad' => $b->documento_identidad,

                // --- Columna «Datos»: género, celular y nacimiento
                'genero' => $b->genero,
                'telefono' => $b->telefono,
                'fechaNacimiento' => $b->fechaNacimiento?->toDateString(),

                /*
                 * La edad se calcula acá y NO se manda la fecha sola para que
                 * React la calcule.
                 */
                'edad' => $b->edad,

                // Cuándo se cargó: un MOMENTO, va con toIso8601String().
                'registrado_en' => $b->created_at?->toIso8601String(),
            ]);

        return Inertia::render('panel/beneficiarios/index', [
            'beneficiarios' => $beneficiarios,
            'filtros' => $filtros,
            // Las opciones del selector salen del servidor y no escritas en el
            // componente de React: si estuvieran en los dos lados, alcanzaría
            // con agregar una en la pantalla y olvidarse del servidor para que
            // el operador elija un número que después se ignora sin aviso.
            'opcionesPorPagina' => Paginacion::OPCIONES,
        ]);
    }

    /**
     * Formulario de alta — GET /panel/beneficiarios/crear
     */
    public function create(): Response
    {
        return Inertia::render('panel/beneficiarios/crear', $this->catalogos());
    }

    /**
     * Guardar el alta — POST /panel/beneficiarios
     */
    public function store(GuardarBeneficiarioRequest $request): RedirectResponse
    {
        // validated() devuelve SOLO los campos que pasaron por las reglas. Con
        // all() alguien podría mandar campos de más por el formulario.
        $beneficiario = new Beneficiario($request->validated());

        if ($request->hasFile('foto')) {
            $beneficiario->foto = $this->guardarFoto($request);
        }

        // Al guardar, el trait Auditable escribe solo la fila correspondiente en
        // `auditorias`, con el usuario de la sesión. Ahí queda el rastro de
        // quién dio el alta: la tabla `beneficiarios` no lo guarda.
        $beneficiario->save();

        return redirect()
            ->route('beneficiarios.show', $beneficiario)
            ->with('exito', "Beneficiario {$beneficiario->nombreCompleto} registrado correctamente.");
    }

    /**
     * FICHA — GET /panel/beneficiarios/{beneficiario}
     */
    public function show(Beneficiario $beneficiario): Response
    {
        $gestion = (int) now()->format('Y');

        return Inertia::render('panel/beneficiarios/ver', [
            'beneficiario' => [
                ...$beneficiario->only([
                    'id', 'ci', 'complemento', 'departamento_id', 'primerNombre',
                    'segundoNombre', 'apellidoPaterno', 'apellidoMaterno',
                    'apellidoCasado', 'genero', 'nacionalidad', 'direccion',
                    'telefono', 'email',
                ]),
                'domicilio' => $beneficiario->domicilio(),
                'nombreCompleto' => $beneficiario->nombreCompleto,
                'documento_identidad' => $beneficiario->documento_identidad,
                'foto_url' => $beneficiario->foto_url,
                'fechaNacimiento' => $beneficiario->fechaNacimiento?->toDateString(),
                'registrado' => $beneficiario->created_at?->toIso8601String(),
            ],

            'gestion' => $gestion,

            // Lo que falta pagar en SIREB, sumando sus documentos pendientes.
            'deuda' => $beneficiario->deudaTotal(),

            // Su cuenta del portal /mi-cuenta. Sin `cuenta_portal` de nombre: esa es la del flash.
            'acceso_portal' => ($cuenta = $beneficiario->cuenta()->first()) ? [
                'activo' => $cuenta->activo,
                'debe_cambiar_password' => $cuenta->debe_cambiar_password,
                'ultimo_acceso' => $cuenta->ultimo_acceso_at?->toIso8601String(),
                'creada' => $cuenta->created_at?->toIso8601String(),
            ] : null,

            /*
             *  Sus credenciales — el paso 3 del flujo
             */
            'carnets' => ExpedienteBeneficiario::carnets($beneficiario)
                ->load('documentoEmitido')
                ->map($this->resumirCarnet(...))
                ->all(),

            // Lo que cuelga de cada carnet: las salidas del pescador y los
            // traslados del comercializador. Ver la pestaña de cada actividad.
            'faenas' => ExpedienteBeneficiario::faenas($beneficiario)
                ->map(fn (PermisoFaena $f): array => [
                    'id' => $f->id,
                    'carnet_id' => $f->carnet_id,
                    'numero_legible' => $f->numero_legible,
                    'kilos_extraidos' => (float) $f->kilos_extraidos,
                    'estado' => $f->estado->value,
                    'estado_etiqueta' => $f->etiquetaEstado(),
                    'estado_color' => $f->colorEstado(),
                    'vigente' => $f->estaVigente(),
                    'caducada' => $f->estaCaducada(),
                    'monto' => $f->montoACobrar(),
                    'debe' => $f->porPagar(),
                    'fecha_solicitud' => $f->fecha_solicitud?->toDateString(),
                    'fecha_salida' => $f->fecha_salida?->toDateString(),
                    'fecha_desembarque' => $f->fecha_desembarque?->toDateString(),
                    // Los renglones del talonario: con ellos la lista dice QUÉ salida fue.
                    'embarcacion' => $f->embarcacion,
                    'propietario' => $f->propietario,
                    'comandante_barco' => $f->comandante_barco,
                    'matricula_naval' => $f->matricula_naval,
                    'region_desde' => $f->region_desde,
                    'region_hasta' => $f->region_hasta,
                    'ya_fue_aprobada' => $f->yaFueAprobada(),
                    'puede_imprimirse' => $f->puedeImprimirse(),
                    'pdf_enlace' => DocumentoEmitidoService::enlace($f),
                ])
                ->all(),

            'guias' => ExpedienteBeneficiario::guias($beneficiario)
                ->load('documentoEmitido')
                ->map(fn (GuiaMovimiento $g): array => [
                    'id' => $g->id,
                    'carnet_id' => $g->carnet_id,
                    'numero_legible' => $g->numero_legible,
                    'ruta' => $g->ruta,
                    'origen' => $g->origen,
                    'destino' => $g->destino,
                    // A qué pescador le compró: es la autorización que descontó.
                    'pescador' => $g->aprovechamiento?->beneficiario?->nombreCompleto,
                    'ya_fue_aprobada' => $g->yaFueAprobada(),
                    'pdf_enlace' => DocumentoEmitidoService::enlace($g),
                    'peso_total_kg' => (float) $g->peso_total_kg,
                    'estado' => $g->estado->value,
                    'estado_etiqueta' => $g->etiquetaEstado(),
                    'estado_color' => $g->colorEstado(),
                    'vigente' => $g->estaVigente(),
                    'caducada' => $g->estaCaducada(),
                    'monto' => $g->montoACobrar(),
                    'debe' => $g->porPagar(),
                    'fecha_solicitud' => $g->fecha_solicitud?->toDateString(),
                    // Un MOMENTO: la guía vale por horas, no por días.
                    'fecha_vencimiento' => $g->fecha_vencimiento?->toIso8601String(),
                ])
                ->all(),

            // Los comprobantes que se llevó, del más nuevo al más viejo.
            'recibos' => ExpedienteBeneficiario::recibos($beneficiario)
                ->map(fn (Recibo $r): array => [
                    'id' => $r->id,
                    'numero' => $r->numero_recibo,
                    'concepto' => $r->concepto,
                    'monto_total' => (float) $r->monto_total,
                    'emitido_en' => $r->created_at?->toIso8601String(),
                    'pdf_enlace' => DocumentoEmitidoService::enlace($r),
                ])
                ->all(),

            /*
             *  Sus bolsas madre — el paso 2, y el que explica las faenas
             */
            'cupos' => ExpedienteBeneficiario::aprovechamientos($beneficiario)
                // Las guías que le compraron: cada una descontó sus kilos (sin N+1).
                ->load(['guias' => fn ($q) => $q->orderBy('created_at')->orderBy('nro'), 'guias.carnet.beneficiario'])
                ->map(fn (AprovechamientoPesq $a): array => [
                    'id' => $a->id,
                    'descripcion' => $a->escala,
                    'volumen_total_kg' => (float) $a->volumen_total_kg,
                    'kilos_disponibles' => (float) $a->kilos_disponibles,
                    'estado' => $a->estado->value,
                    'estado_etiqueta' => $a->estado->etiqueta(),
                    'estado_color' => $a->estado->color(),
                    'vigente' => $a->estaVigente(),
                    // Si pasó por la firma: antes es un volumen pedido.
                    'ya_fue_aprobado' => $a->yaFueAprobado(),
                    'saldo_pendiente' => $a->porPagar(),
                    'fecha_solicitud' => $a->fecha_solicitud?->toDateString(),
                    'fecha_emision' => $a->fecha_emision?->toDateString(),
                    'fecha_vencimiento' => $a->fecha_vencimiento?->toDateString(),
                    'ventas' => $a->guias
                        ->map(fn (GuiaMovimiento $g): array => [
                            'id' => $g->id,
                            'numero_legible' => $g->numero_legible,
                            'comprador' => $g->comercializador()?->nombreCompleto,
                            'kilos' => (float) $g->peso_total_kg,
                            'fecha' => $g->created_at?->toDateString(),
                            // Pendiente: los kilos ya bajaron, pero vuelven si se elimina.
                            'pendiente' => $g->estado->estaAbierto(),
                        ])
                        ->values()
                        ->all(),
                ])
                ->all(),
        ]);
    }

    /**
     * Formulario de edición — GET /panel/beneficiarios/{beneficiario}/editar
     */
    public function edit(Beneficiario $beneficiario): Response
    {
        return Inertia::render('panel/beneficiarios/editar', [
            'beneficiario' => [
                ...$beneficiario->only([
                    'id', 'ci', 'complemento', 'departamento_id', 'primerNombre',
                    'segundoNombre', 'apellidoPaterno', 'apellidoMaterno',
                    'apellidoCasado', 'genero', 'nacionalidad', 'direccion',
                    'domicilio_departamento_id', 'provincia_id', 'municipio_id', 'localidad_id',
                    'telefono', 'email',
                ]),
                'fechaNacimiento' => $beneficiario->fechaNacimiento?->toDateString(),
                'foto_url' => $beneficiario->foto_url,
            ],
            ...$this->catalogos($beneficiario),
        ]);
    }

    /**
     * Guardar la edición — PUT /panel/beneficiarios/{beneficiario}
     */
    public function update(GuardarBeneficiarioRequest $request, Beneficiario $beneficiario): RedirectResponse
    {
        $beneficiario->fill($request->validated());

        if ($request->hasFile('foto')) {
            // Se borra la foto anterior para no dejar archivos huérfanos
            // ocupando disco cada vez que alguien actualiza la imagen.
            Archivos::borrar($beneficiario->foto);
            $beneficiario->foto = $this->guardarFoto($request);
        } elseif ($request->boolean('quitar_foto')) {
            Archivos::borrar($beneficiario->foto);
            $beneficiario->foto = null;
        }

        $beneficiario->save();

        return redirect()
            ->route('beneficiarios.show', $beneficiario)
            ->with('exito', 'Los datos del beneficiario fueron actualizados.');
    }

    /**
     * Baja — DELETE /panel/beneficiarios/{beneficiario}
     */
    public function destroy(Beneficiario $beneficiario): RedirectResponse
    {
        $beneficiario->delete();

        return redirect()
            ->route('beneficiarios.index')
            ->with('exito', 'Beneficiario dado de baja.');
    }

    /**
     * Buscador para el formulario de solicitud — GET /panel/beneficiarios/buscar
     *
     * @return array<int, array<string, mixed>>
     */
    public function buscar(Request $request): array
    {
        $termino = $request->string('q')->trim()->value();

        // Sin término no se devuelve el padrón entero: serían miles de filas
        // viajando al navegador en cada tecla.
        if (mb_strlen($termino) < 3) {
            return [];
        }

        // En «Procedencia del pescado» también vale el código de la autorización (o la URL de su QR);
        // con `solo_codigo` (la pestaña «Por código», 04/12/2026) no cae a buscar por nombre.
        $soloCodigo = $request->boolean('solo_codigo');
        $porCodigo = $request->boolean('autorizacion') || $soloCodigo
            ? AprovechamientoPesq::porCodigo($termino, admitirLiquidacion: false)
            : null;

        if ($soloCodigo && $porCodigo === null) {
            return [];
        }

        return Beneficiario::query()
            ->when(
                $porCodigo !== null,
                fn ($q) => $q->whereKey($porCodigo->beneficiario_id),
                fn ($q) => $q->buscar($termino),
            )
            /*
             * Se traen los carnets VIGENTES con su tipo, todo en la misma tanda
             * de consultas.
             */
            /*
             * El cupo viaja con el carnet, y los dos agregados con él.
             */
            /*
             * Su autorización, para el formulario de carnet: es de dónde va a
             * salir el cupo impreso, y la pantalla tiene que poder decir cuál.
             */
            ->with('aprovechamientos')
            ->withExists(Beneficiario::conFaenaPagada())
            ->with(Beneficiario::RELACIONES_DOMICILIO)
            ->with(['carnets' => fn ($q) => $q
                ->vigentes()
                ->with([
                    'codigo',
                    'aprovechamiento',
                    'asociacion',
                ]),
            ])
            ->ordenAlfabetico()
            ->limit(10)
            ->get()
            ->map(fn (Beneficiario $b): array => [
                'id' => $b->id,
                'nombreCompleto' => $b->nombreCompleto,
                'documento_identidad' => $b->documento_identidad,
                'foto_url' => $b->foto_url,

                // Van al carnet: se imprimen debajo de la asociación. Salen de la
                // FICHA de la persona, no del formulario de trámite —son datos
                // del padrón, y se corrigen editando al beneficiario—.
                'localidad' => $b->domicilio()['lugar'],
                'provincia' => $b->domicilio()['region'],
                'direccion' => $b->direccion,

                /*
                 * Qué puede emitir esta persona hoy, ya resuelto.
                 */
                'carnets_vigentes' => $b->carnets->map(fn (Carnet $c): array => $c->resumenParaEmitir())->values()->all(),

                'cupos_elegibles' => self::cuposElegibles($b),

                // Para la guía: de cuáles se le puede comprar (motivoSinGuia: en fecha y con una faena pagada).
                'autorizaciones_vendibles' => $b->aprovechamientos
                    ->each(fn (AprovechamientoPesq $a) => $a->setRelation('beneficiario', $b))
                    ->filter(fn (AprovechamientoPesq $a): bool => $a->motivoSinGuia() === null)
                    ->map(fn (AprovechamientoPesq $a): array => [
                        'id' => $a->id,
                        'numero' => $a->numeroLegible(),
                        'escala' => $a->escala,
                        'volumen_total_kg' => (float) $a->volumen_total_kg,
                        'kilos_disponibles' => (float) $a->kilos_disponibles,
                        'fecha_vencimiento' => $a->fecha_vencimiento?->toDateString(),
                    ])
                    ->values()
                    ->all(),

                // Por qué no hay ninguna, si es por él y no por la autorización: la pantalla lo dice tal cual.
                'motivo_sin_venta' => $b->pagoAlgunaFaena() ? null : AprovechamientoPesq::SIN_FAENA_PAGADA,

                // La que se buscó por código: la pantalla la elige sola, si se puede vender.
                'autorizacion_buscada_id' => $porCodigo?->id,
            ])
            ->all();
    }

    /**
     * Las bolsas madre que pueden respaldar un carnet de pescador nuevo.
     *
     * Solo las aprobadas y en fecha —lo mismo que acepta `EmitirCarnetService`
     * desde el 26/10/2026—. Estática porque la usan el buscador y `CarnetController`.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function cuposElegibles(Beneficiario $beneficiario): array
    {
        $cupos = $beneficiario->relationLoaded('aprovechamientos')
            ? $beneficiario->aprovechamientos->filter(fn (AprovechamientoPesq $a): bool => $a->estaVigente())
            : $beneficiario->aprovechamientos()->vigentes()->get();

        return $cupos
            ->sortBy([['fecha_solicitud', 'desc'], ['id', 'desc']])
            ->map(fn (AprovechamientoPesq $a): array => [
                'id' => $a->id,
                'descripcion' => $a->escala,
                'volumen_total_kg' => (float) $a->volumen_total_kg,
                'kilos_disponibles' => (float) $a->kilos_disponibles,
                'fecha_vencimiento' => $a->fecha_vencimiento?->toDateString(),
                'estado_etiqueta' => $a->estado->etiqueta(),
                'estado_color' => $a->estado->color(),
                'habilita_faenas' => $a->estado->habilita(),
            ])
            ->values()
            ->all();
    }

    //  Auxiliares

    /**
     * Los datos de un carnet que pinta la ficha.
     *
     * @return array<string, mixed>
     */
    private function resumirCarnet(Carnet $carnet): array
    {
        return [
            'id' => $carnet->id,
            // En grupos de cuatro, con guion: «EFGT-96R4-CJ42-AHYJ». Se guarda sin separadores.
            'codigo' => $carnet->codigo_legible,
            'tipo' => $carnet->tipo_actor->nombreCarnet(),
            'tipo_actor' => $carnet->tipo_actor->value,
            'tipo_actor_etiqueta' => $carnet->tipo_actor->etiqueta(),
            'tipo_actor_color' => $carnet->tipo_actor->color(),
            'asociacion' => $carnet->asociacion?->sigla ?? $carnet->asociacion?->nombre,
            // Los kilos impresos en el plástico, o null si es comercializador.
            // Lo decide TipoActor::requiereAprovechamiento(), nunca el nombre
            // del tipo de carnet. Ver Carnet::cupoImpreso().
            'cupo_kg' => $carnet->cupoImpreso(),
            'registro' => $carnet->registro_legible,
            'aprovechamiento_id' => $carnet->aprovechamiento_id,
            // Qué permisos cuelga hoy y, si no puede, por qué: lo resuelve el modelo.
            'puede_emitir' => $carnet->tipo_actor->emiteFaenas()
                ? $carnet->puedeEmitirFaenas()
                : $carnet->puedeEmitirGuias(),
            'motivo_sin_permisos' => $carnet->motivoSinPermisos(),
            'dias_para_vencer' => $carnet->diasParaVencer(),
            'fecha_solicitud' => $carnet->fecha_solicitud?->toDateString(),
            'estado' => $carnet->estado->value,
            'estado_etiqueta' => $carnet->etiquetaEstado(),
            'estado_color' => $carnet->colorEstado(),
            'vigente' => $carnet->estaVigente(),
            'monto' => $carnet->montoACobrar(),
            'saldo_pendiente' => $carnet->porPagar(),
            'fecha_emision' => $carnet->fecha_emision?->toDateString(),
            'fecha_vencimiento' => $carnet->fecha_vencimiento?->toDateString(),
            'puede_imprimirse' => $carnet->puedeImprimirse(),
            'pdf_enlace' => DocumentoEmitidoService::enlace($carnet),
        ];
    }

    /**
     * Las listas fijas que necesitan los dos formularios de beneficiario.
     *
     * @return array<string, mixed>
     */
    private function catalogos(?Beneficiario $actual = null): array
    {
        return [
            // De la TABLA, que es la fuente desde que existe `departamentos`.
            // El config quedó solo como la semilla de esa migración.
            'expedidos' => Departamento::opciones(),
            'territorio' => CadenaTerritorial::opciones([
                'provincia' => [$actual?->provincia_id], 'municipio' => [$actual?->municipio_id], 'localidad' => [$actual?->localidad_id],
            ]),
        ];
    }

    /**
     * Guarda la foto y devuelve su ruta.
     */
    private function guardarFoto(GuardarBeneficiarioRequest $request): string
    {
        return app(StorageController::class)->file($request->file('foto'), 'beneficiarios');
    }
}
