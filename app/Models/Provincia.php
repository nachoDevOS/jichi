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
 * Una provincia del departamento, con su código del INE tal cual («0801»).
 * Catálogo de Territorio (04/12/2026): ver App\Enums\CatalogoTerritorial y TerritorioService.
 */
#[Fillable(['departamento_id', 'codigo', 'nombre', 'activo', 'registrado_por_id', 'eliminado_por_id'])]
class Provincia extends Model
{
    use Auditable, SoftDeletes;

    /** Explícito: Eloquent pluraliza en inglés. */
    protected $table = 'provincias';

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

    public function departamento(): BelongsTo
    {
        return $this->belongsTo(Departamento::class);
    }

    public function municipios(): HasMany
    {
        return $this->hasMany(Municipio::class);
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
