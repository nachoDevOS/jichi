<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Una clave de la app (`X-App-Key`): dice QUÉ app llama; el token de la persona, QUIÉN.
 * A propósito SIN HasApiTokens: así el guard de Sanctum no la acepta como cuenta en
 * `Authorization`. Ver docs/api/seguridad.md § 5.
 */
#[Fillable(['user_id', 'nombre'])]
class ClienteApi extends Model
{
    use Auditable, SoftDeletes;

    /** La habilidad del token: una clave de persona (`portal`) no pasa por `X-App-Key`. */
    public const HABILIDAD = 'cliente-app';

    protected $table = 'clientes_api';

    /** Sus tokens en `personal_access_tokens`. Hay uno: rotar es generar otra clave. */
    public function tokens(): MorphMany
    {
        return $this->morphMany(PersonalAccessToken::class, 'tokenable');
    }

    public function generadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }
}
