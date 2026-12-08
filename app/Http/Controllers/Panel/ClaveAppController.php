<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\GenerarClaveAppRequest;
use App\Http\Requests\Panel\MotivoRequest;
use App\Models\Auditoria;
use App\Models\ClienteApi;
use App\Services\ClaveAppService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 *  Seguridad › Claves de la app — las `X-App-Key` de BeniDigital. La regla vive en
 *  ClaveAppService; el control, en ApiApp\ClienteApp. Ver docs/api/seguridad.md § 5.
 */
class ClaveAppController extends Controller
{
    public function __construct(private readonly ClaveAppService $servicio) {}

    /**
     * Lista — GET /panel/seguridad/claves-app
     */
    public function index(Request $request): Response
    {
        $claves = ClienteApi::withTrashed()
            ->with([
                'tokens:id,tokenable_type,tokenable_id,last_used_at',
                'generadaPor:id,name',
                'auditorias' => fn ($q) => $q->where('evento', 'eliminado')->with('usuario:id,name'),
            ])
            // Las vivas arriba; las revocadas quedan de historial.
            ->orderByRaw('deleted_at is not null')
            ->orderByDesc('id')
            ->get()
            ->map(function (ClienteApi $c) use ($request): array {
                /** @var Auditoria|null $baja */
                $baja = $c->auditorias->first();
                $token = $c->tokens->first();

                return [
                    'id' => $c->id,
                    'nombre' => $c->nombre,
                    // El id del token es la parte pública de la clave (`7|…`): sirve para reconocerla en la app.
                    'inicio' => $token ? $token->id.'|'.ClaveAppService::PREFIJO.'…' : null,
                    'generada_por' => $c->generadaPor?->name,
                    'creada' => $c->created_at?->toIso8601String(),
                    'ultimo_uso' => $token?->last_used_at?->toIso8601String(),
                    'revocada' => $c->deleted_at?->toIso8601String(),
                    'revocada_por' => $baja?->usuario?->name,
                    'motivo' => $baja?->descripcion,
                    'puede_revocarse' => $c->deleted_at === null && $request->user()->can('claves_app.revocar'),
                ];
            });

        return Inertia::render('panel/seguridad/claves-app', [
            'claves' => $claves,
            'modo' => [
                'obligatoria' => (bool) config('pescador.app.clave_obligatoria'),
                'version_minima' => config('pescador.app.version_minima'),
            ],
        ]);
    }

    /**
     * Generar — POST /panel/seguridad/claves-app. La clave va por flash y se ve UNA vez.
     */
    public function store(GenerarClaveAppRequest $request): RedirectResponse
    {
        [$cliente, $clave] = $this->servicio->generar($request->validated('nombre'), $request->user());

        return to_route('claves-app.index')
            ->with('exito', 'Clave generada. Cópiela ahora: no se vuelve a mostrar.')
            ->with('clave_app', ['nombre' => $cliente->nombre, 'clave' => $clave]);
    }

    /**
     * Revocar — DELETE /panel/seguridad/claves-app/{cliente}. La app con esta clave queda afuera.
     */
    public function destroy(MotivoRequest $request, ClienteApi $cliente): RedirectResponse
    {
        $this->servicio->revocar($cliente, $request->validated('motivo'));

        return to_route('claves-app.index')->with('exito', "Clave «{$cliente->nombre}» revocada.");
    }
}
