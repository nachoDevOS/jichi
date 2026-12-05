<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Una localidad (asiento electoral del OEP) del municipio: «08010101» y su código OEP.
 * Catálogo de Territorio (04/12/2026): ver App\Enums\CatalogoTerritorial y TerritorioService.
 */
#[Fillable(['municipio_id', 'codigo', 'codigo_oep', 'nombre', 'activo', 'registrado_por_id', 'eliminado_por_id'])]
class Localidad extends Model
{
    use Auditable, SoftDeletes;

    /** Explícito: Eloquent pluraliza en inglés. */
    protected $table = 'localidades';

    /** Un default de la base NO llega al objeto que devuelve create(). Ver CLAUDE.md. */
    protected $attributes = [
        'activo' => true,
    ];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    //  Relaciones

    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class)->withTrashed();
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por_id');
    }

    //  Scopes

    public function scopeActivos(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('activo'), true);
    }
}
