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
 * Un tipo de embarcación del catálogo (Canoa, Peque-peque…). Lo carga la unidad en
 * Parámetros y ventanilla lo elige al registrar la autorización. Ver TipoEmbarcacionService.
 */
#[Fillable(['nombre', 'activo', 'registrado_por_id', 'eliminado_por_id'])]
class TipoEmbarcacion extends Model
{
    use Auditable, SoftDeletes;

    /** Eloquent pluraliza en inglés: sin esto buscaría «tipo_embarcacions». */
    protected $table = 'tipos_embarcacion';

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

    public function aprovechamientos(): HasMany
    {
        return $this->hasMany(AprovechamientoPesq::class);
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por_id');
    }

    public function eliminadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'eliminado_por_id');
    }

    //  Lectura

    /** Lo usó alguna autorización, aunque esté dada de baja: entonces solo se desactiva. */
    public function estaEnUso(): bool
    {
        return $this->aprovechamientos()->withTrashed()->exists();
    }

    //  Scopes

    /** Los que se ofrecen al registrar una autorización. */
    public function scopeActivos(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('activo'), true);
    }

    public function scopeOrdenAlfabetico(Builder $query): Builder
    {
        return $query->orderBy($this->qualifyColumn('nombre'))->orderBy($this->qualifyColumn('id'));
    }
}
