<?php

namespace App\Services;

use App\Exceptions\TipoEmbarcacionInvalidoException;
use App\Models\TipoEmbarcacion;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * El catálogo de tipos de embarcación: alta, corrección y baja. Quién registra y quién
 * da de baja queda en la fila (`registrado_por_id`, `eliminado_por_id`).
 */
class TipoEmbarcacionService
{
    /**
     * @param  array{nombre: string, activo: bool}  $datos
     */
    public function registrar(array $datos, User $quien): TipoEmbarcacion
    {
        return TipoEmbarcacion::create([...$datos, 'registrado_por_id' => $quien->id]);
    }

    /**
     * Renombrar no toca lo ya registrado: cada autorización guarda su copia del nombre.
     *
     * @param  array{nombre: string, activo: bool}  $datos
     */
    public function editar(TipoEmbarcacion $tipo, array $datos): TipoEmbarcacion
    {
        $tipo->update($datos);

        return $tipo;
    }

    /**
     * Solo se borra el que nadie usó; el usado se desactiva. Con la fila bloqueada, como
     * `OtorgarCupoService`: una autorización no puede colarse entre la pregunta y la baja.
     */
    public function eliminar(TipoEmbarcacion $tipo, User $quien): void
    {
        DB::transaction(function () use ($tipo, $quien): void {
            $bloqueado = TipoEmbarcacion::query()->whereKey($tipo->id)->lockForUpdate()->firstOrFail();

            if ($bloqueado->estaEnUso()) {
                throw TipoEmbarcacionInvalidoException::enUso($bloqueado->nombre);
            }

            // saveQuietly: la baja ya deja su fila en auditorías (con esta columna); sin él serían dos.
            $bloqueado->eliminado_por_id = $quien->id;
            $bloqueado->saveQuietly();
            $bloqueado->delete();
        });
    }
}
