<?php

namespace App\Http\Controllers\Panel;

use App\Enums\CatalogoTerritorial;
use App\Exceptions\TerritorioInvalidoException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\GuardarTerritorioRequest;
use App\Models\Departamento;
use App\Models\Localidad;
use App\Services\TerritorioService;
use App\Support\Paginacion;
use App\Support\Sql;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 *  Territorio — departamentos (consulta) y los cuatro catálogos editables
 *
 * El catálogo llega como `defaults('catalogo', …)` de la ruta: ver routes/panel.php.
 */
class TerritorioController extends Controller
{
    public function __construct(private readonly TerritorioService $servicio) {}

    /**
     * Departamentos — GET /panel/territorio/departamentos. Solo consulta: los usa la cédula.
     */
    public function departamentos(): Response
    {
        $departamentos = Departamento::query()
            ->withCount('provincias')
            ->orderByRaw('codigo_ine is null')
            ->orderBy('codigo_ine')
            ->orderBy('id')
            ->get()
            ->map(fn (Departamento $d): array => [
                'id' => $d->id,
                'codigo' => $d->codigo,
                'codigo_ine' => $d->codigo_ine,
                'nombre' => $d->nombre,
                'capital' => $d->capital,
                'provincias_count' => $d->provincias_count,
            ]);

        return Inertia::render('panel/territorio/departamentos', ['departamentos' => $departamentos]);
    }

    /**
     * Listado — GET /panel/territorio/{catalogo}
     */
    public function index(Request $request, string $catalogo): Response
    {
        $cat = CatalogoTerritorial::from($catalogo);
        $padre = $cat->padre();
        $hijos = $cat->hijos();
        $tabla = $cat->tabla();

        $filtros = [
            'buscar' => $request->string('buscar')->trim()->value() ?: null,
            'estado' => $request->string('estado')->trim()->value() ?: null,
            'padre' => $request->integer('padre') ?: null,
            'por_pagina' => Paginacion::filas($request),
        ];

        $filas = $cat->modelo()::query()
            ->with(['registradoPor:id,name', $padre['relacion']])
            ->when($cat === CatalogoTerritorial::Localidades, fn ($q) => $q->with('municipio.provincia'))
            ->when($hijos, fn ($q) => $q->withCount($hijos['relacion']))
            ->when($filtros['buscar'], function ($q, string $buscar) use ($tabla, $cat) {
                // % y _ escapados: en LIKE son comodines.
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $buscar).'%';
                $operador = Sql::like($q->getConnection());

                $q->where(fn ($s) => $s
                    ->where("{$tabla}.codigo", $operador, $like)
                    ->orWhere("{$tabla}.nombre", $operador, $like)
                    ->when($cat === CatalogoTerritorial::Localidades, fn ($o) => $o->orWhere("{$tabla}.codigo_oep", $operador, $like)));
            })
            ->when($filtros['estado'] === 'activo', fn ($q) => $q->where("{$tabla}.activo", true))
            ->when($filtros['estado'] === 'inactivo', fn ($q) => $q->where("{$tabla}.activo", false))
            ->when($filtros['padre'], fn ($q, int $id) => $q->where("{$tabla}.{$padre['campo']}", $id))
            ->orderBy("{$tabla}.codigo")
            ->orderBy("{$tabla}.id")
            ->paginate($filtros['por_pagina'])
            ->withQueryString()
            ->through(fn (Model $f): array => $this->fila($cat, $f));

        return Inertia::render('panel/territorio/listado', [
            'catalogo' => $this->meta($cat),
            'filas' => $filas,
            'filtros' => $filtros,
            'opcionesPorPagina' => Paginacion::OPCIONES,
            'padres' => $this->opcionesPadre($cat, null, soloActivos: false),
        ]);
    }

    /**
     * Formulario de alta — GET /panel/territorio/{catalogo}/crear
     */
    public function create(string $catalogo): Response
    {
        return $this->formulario(CatalogoTerritorial::from($catalogo), null);
    }

    /**
     * Formulario de edición — GET /panel/territorio/{catalogo}/{id}/editar
     */
    public function edit(Request $request, int $id): Response
    {
        $cat = $this->catalogo($request);

        return $this->formulario($cat, $cat->modelo()::query()->findOrFail($id));
    }

    /**
     * Alta — POST /panel/territorio/{catalogo}
     */
    public function store(GuardarTerritorioRequest $request, string $catalogo): RedirectResponse
    {
        $cat = CatalogoTerritorial::from($catalogo);

        try {
            $fila = $this->servicio->registrar($cat, $request->validated(), $request->user());
        } catch (TerritorioInvalidoException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route("{$cat->value}.index")
            ->with('exito', ucfirst($cat->singular())." «{$fila->nombre}» ".$cat->participio('registrad').'.');
    }

    /**
     * Edición — PUT /panel/territorio/{catalogo}/{id}
     */
    public function update(GuardarTerritorioRequest $request, int $id): RedirectResponse
    {
        $cat = $request->catalogo();
        $fila = $cat->modelo()::query()->findOrFail($id);

        try {
            $this->servicio->editar($cat, $fila, $request->validated());
        } catch (TerritorioInvalidoException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route("{$cat->value}.index")
            ->with('exito', ucfirst($cat->singular())." «{$fila->nombre}» ".$cat->participio('actualizad').'.');
    }

    /**
     * Baja — DELETE /panel/territorio/{catalogo}/{id}
     */
    public function destroy(Request $request, int $id): RedirectResponse
    {
        $cat = $this->catalogo($request);
        $fila = $cat->modelo()::query()->findOrFail($id);

        try {
            $this->servicio->eliminar($cat, $fila, $request->user());
        } catch (TerritorioInvalidoException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route("{$cat->value}.index")
            ->with('exito', ucfirst($cat->singular())." «{$fila->nombre}» ".$cat->participio('eliminad').'.');
    }

    /** Laravel pasa los parámetros de la ruta POR POSICIÓN: con `{id}` delante, el default se lee así. */
    private function catalogo(Request $request): CatalogoTerritorial
    {
        return CatalogoTerritorial::from((string) $request->route('catalogo'));
    }

    /** La misma pantalla para alta (sin fila) y edición. */
    private function formulario(CatalogoTerritorial $cat, ?Model $fila): Response
    {
        $padre = $cat->padre();

        return Inertia::render('panel/territorio/formulario', [
            'catalogo' => $this->meta($cat),
            'campos' => $cat->campos(),
            'fila' => $fila === null ? null : [
                'id' => $fila->getKey(),
                'padre_id' => $fila->{$padre['campo']},
                'activo' => $fila->activo,
                ...collect($cat->campos())->mapWithKeys(fn (array $c): array => [$c['campo'] => $fila->{$c['campo']}])->all(),
            ],
            'padres' => $this->opcionesPadre($cat, $fila, soloActivos: true),
        ]);
    }

    /**
     * Lo que la pantalla necesita saber del catálogo.
     *
     * @return array<string, mixed>
     */
    private function meta(CatalogoTerritorial $cat): array
    {
        return [
            'clave' => $cat->value,
            'titulo' => $cat->titulo(),
            'singular' => $cat->singular(),
            'descripcion' => $cat->descripcion(),
            'campo_padre' => $cat->padre()['campo'],
            'etiqueta_padre' => $cat->padre()['etiqueta'],
            'etiqueta_extra' => $cat === CatalogoTerritorial::Localidades ? 'Código OEP' : null,
            'etiqueta_hijos' => $cat->hijos()['etiqueta'] ?? null,
        ];
    }

    /** @return array<string, mixed> */
    private function fila(CatalogoTerritorial $cat, Model $f): array
    {
        $padre = $f->{$cat->padre()['relacion']};
        $hijos = $cat->hijos();

        return [
            'id' => $f->getKey(),
            'codigo' => $f->codigo,
            'nombre' => $f->nombre,
            'extra' => $f instanceof Localidad ? $f->codigo_oep : null,
            'padre' => $padre === null ? null : $this->etiquetaPadre($padre),
            // La localidad muestra también su provincia: hay municipios con el mismo nombre.
            'detalle' => $f instanceof Localidad ? $f->municipio?->provincia?->nombre : null,
            'activo' => $f->activo,
            'hijos_count' => $hijos === null ? null : $f->{$hijos['relacion'].'_count'},
            'registrado_por' => $f->registradoPor?->name,
            'creado' => $f->created_at?->toIso8601String(),
        ];
    }

    /**
     * Las opciones del padre. Al editar suma el que ya tenía aunque esté inactivo.
     *
     * @return list<array{id: int, nombre: string}>
     */
    private function opcionesPadre(CatalogoTerritorial $cat, ?Model $fila, bool $soloActivos): array
    {
        $padre = $cat->padre();

        if ($padre['modelo'] === Departamento::class) {
            return Departamento::query()->orderByRaw('codigo_ine is null')->orderBy('codigo_ine')->orderBy('id')->get()
                ->map(fn (Departamento $d): array => ['id' => $d->id, 'nombre' => $this->etiquetaPadre($d)])
                ->all();
        }

        $actual = $fila?->{$padre['campo']};

        return $padre['modelo']::query()
            ->when($soloActivos, fn ($q) => $q->where(fn ($w) => $w->where('activo', true)
                ->when($actual, fn ($o) => $o->orWhere('id', $actual))))
            ->orderBy('codigo')
            ->orderBy('id')
            ->get()
            ->map(fn (Model $p): array => ['id' => $p->getKey(), 'nombre' => $this->etiquetaPadre($p)])
            ->all();
    }

    /** «0801 · Cercado»; el departamento, por su código del INE. */
    private function etiquetaPadre(Model $p): string
    {
        $codigo = $p instanceof Departamento ? $p->codigo_ine : $p->codigo;

        return $codigo ? "{$codigo} · {$p->nombre}" : $p->nombre;
    }
}
