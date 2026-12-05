<?php

namespace App\Services;

use App\Enums\CatalogoTerritorial;
use App\Exceptions\TerritorioInvalidoException;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Alta, corrección y baja de los catálogos de Territorio. Quién registra y quién da de baja
 * queda en la fila. Las bajas y los altas bloquean el padre: no se cuelga nada de uno que se borra.
 */
class TerritorioService
{
    /**
     * @param  array<string, mixed>  $datos
     */
    public function registrar(CatalogoTerritorial $catalogo, array $datos, User $quien): Model
    {
        return DB::transaction(function () use ($catalogo, $datos, $quien): Model {
            $this->bloquearPadre($catalogo, $datos);

            return $catalogo->modelo()::create([...$datos, 'registrado_por_id' => $quien->id]);
        });
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function editar(CatalogoTerritorial $catalogo, Model $fila, array $datos): Model
    {
        return DB::transaction(function () use ($catalogo, $fila, $datos): Model {
            $this->bloquearPadre($catalogo, $datos);

            $fila->update($datos);

            return $fila;
        });
    }

    /** Solo se borra lo que no tiene nada vivo colgado; lo demás se desactiva. */
    public function eliminar(CatalogoTerritorial $catalogo, Model $fila, User $quien): void
    {
        DB::transaction(function () use ($catalogo, $fila, $quien): void {
            $bloqueada = $catalogo->modelo()::query()->whereKey($fila->getKey())->lockForUpdate()->firstOrFail();
            $hijos = $catalogo->hijos();

            if ($hijos !== null && ($cantidad = $bloqueada->{$hijos['relacion']}()->count()) > 0) {
                throw TerritorioInvalidoException::conHijos($bloqueada->nombre, $cantidad, $hijos['etiqueta']);
            }

            // saveQuietly: la baja ya deja su fila en auditorías (con esta columna); sin él serían dos.
            $bloqueada->eliminado_por_id = $quien->id;
            $bloqueada->saveQuietly();
            $bloqueada->delete();
        });
    }

    /**
     * Relee el padre con candado: entre el formulario y acá pudieron darlo de baja.
     *
     * @param  array<string, mixed>  $datos
     */
    private function bloquearPadre(CatalogoTerritorial $catalogo, array $datos): void
    {
        $padre = $catalogo->padre();
        $id = $datos[$padre['campo']] ?? null;

        if ($id === null) {
            return;
        }

        $existe = $padre['modelo']::query()->whereKey($id)->lockForUpdate()->exists();

        if (! $existe) {
            throw TerritorioInvalidoException::padreNoDisponible($padre['etiqueta']);
        }
    }
}
