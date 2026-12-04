<?php

namespace App\Http\Controllers\Panel;

use App\Exceptions\TipoEmbarcacionInvalidoException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\GuardarTipoEmbarcacionRequest;
use App\Models\TipoEmbarcacion;
use App\Services\TipoEmbarcacionService;
use App\Support\Paginacion;
use App\Support\Sql;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 *  Catálogo de tipos de embarcación — lo que ventanilla elige en la autorización
 */
class TipoEmbarcacionController extends Controller
{
    public function __construct(private readonly TipoEmbarcacionService $servicio) {}

    /**
     * Listado — GET /panel/catalogos/tipos-embarcacion
     */
    public function index(Request $request): Response
    {
        $buscar = $request->string('buscar')->trim()->value() ?: null;
        $estado = $request->string('estado')->trim()->value() ?: null;
        $porPagina = Paginacion::filas($request);

        $tipos = TipoEmbarcacion::query()
            ->with('registradoPor:id,name')
            ->when($buscar, function ($q) use ($buscar) {
                // % y _ escapados: en LIKE son comodines.
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $buscar).'%';
                $q->where('tipos_embarcacion.nombre', Sql::like($q->getConnection()), $like);
            })
            ->when($estado === 'activo', fn ($q) => $q->activos())
            ->when($estado === 'inactivo', fn ($q) => $q->where('tipos_embarcacion.activo', false))
            // Con las dadas de baja: es el mismo criterio que decide si se puede eliminar.
            ->withCount(['aprovechamientos' => fn ($q) => $q->withTrashed()])
            ->ordenAlfabetico()
            ->paginate($porPagina)
            ->withQueryString()
            ->through(fn (TipoEmbarcacion $t): array => [
                'id' => $t->id,
                'nombre' => $t->nombre,
                'activo' => $t->activo,
                'aprovechamientos_count' => $t->aprovechamientos_count,
                'registrado_por' => $t->registradoPor?->name,
                'creado' => $t->created_at?->toIso8601String(),
            ]);

        return Inertia::render('panel/catalogos/tipos-embarcacion', [
            'tipos' => $tipos,
            'filtros' => ['buscar' => $buscar, 'estado' => $estado, 'por_pagina' => $porPagina],
            'opcionesPorPagina' => Paginacion::OPCIONES,
        ]);
    }

    /**
     * Formulario de alta — GET /panel/catalogos/tipos-embarcacion/crear
     */
    public function create(): Response
    {
        return $this->formulario(null);
    }

    /**
     * Formulario de edición — GET /panel/catalogos/tipos-embarcacion/{tipo}/editar
     */
    public function edit(TipoEmbarcacion $tipo): Response
    {
        return $this->formulario($tipo);
    }

    /**
     * ALTA — POST /panel/catalogos/tipos-embarcacion
     */
    public function store(GuardarTipoEmbarcacionRequest $request): RedirectResponse
    {
        $tipo = $this->servicio->registrar($request->validated(), $request->user());

        return redirect()
            ->route('tipos-embarcacion.index')
            ->with('exito', "Tipo de embarcación «{$tipo->nombre}» registrado.");
    }

    /**
     * Edición — PUT /panel/catalogos/tipos-embarcacion/{tipo}
     */
    public function update(GuardarTipoEmbarcacionRequest $request, TipoEmbarcacion $tipo): RedirectResponse
    {
        $this->servicio->editar($tipo, $request->validated());

        return redirect()
            ->route('tipos-embarcacion.index')
            ->with('exito', "Tipo de embarcación «{$tipo->nombre}» actualizado.");
    }

    /**
     * Baja — DELETE /panel/catalogos/tipos-embarcacion/{tipo}
     */
    public function destroy(Request $request, TipoEmbarcacion $tipo): RedirectResponse
    {
        try {
            $this->servicio->eliminar($tipo, $request->user());
        } catch (TipoEmbarcacionInvalidoException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('tipos-embarcacion.index')
            ->with('exito', "Tipo de embarcación «{$tipo->nombre}» eliminado.");
    }

    /** La misma pantalla para alta (sin tipo) y edición. */
    private function formulario(?TipoEmbarcacion $tipo): Response
    {
        return Inertia::render('panel/catalogos/tipos-embarcacion-formulario', [
            'tipo' => $tipo === null ? null : [
                'id' => $tipo->id,
                'nombre' => $tipo->nombre,
                'activo' => $tipo->activo,
            ],
        ]);
    }
}
