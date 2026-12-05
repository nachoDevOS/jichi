<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Un municipio de la provincia, con su código del INE tal cual («080101»).
 * Catálogo de Territorio (04/12/2026): ver App\Enums\CatalogoTerritorial y TerritorioService.
 */
#[Fillable(['provincia_id', 'codigo', 'nombre', 'activo', 'registrado_por_id', 'eliminado_por_id'])]
class Municipio extends Model
{
    use Auditable, SoftDeletes;

    /** Explícito: Eloquent pluraliza en inglés. */
    protected $table = 'municipios';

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

    public function provincia(): BelongsTo
    {
        return $this->belongsTo(Provincia::class)->withTrashed();
    }

    public function localidades(): HasMany
    {
        return $this->hasMany(Localidad::class);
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
