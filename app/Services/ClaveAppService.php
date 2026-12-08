<?php

namespace App\Services;

use App\Models\ClienteApi;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Las claves de la app (Seguridad › Claves de la app). La clave es un token de Sanctum:
 * en la base queda solo su hash y se muestra una sola vez. Ver docs/api/seguridad.md § 5.
 */
class ClaveAppService
{
    /** Se reconoce a simple vista si se filtra (un log, un repositorio): `7|pescadorapp_…`. */
    public const PREFIJO = 'pescadorapp_';

    /**
     * Como `HasApiTokens::createToken()`, que ClienteApi no usa a propósito (ver el modelo).
     *
     * @return array{0: ClienteApi, 1: string} el cliente y la clave en claro, que no se guarda
     */
    public function generar(string $nombre, User $quien): array
    {
        return DB::transaction(function () use ($nombre, $quien): array {
            $cliente = ClienteApi::create(['user_id' => $quien->id, 'nombre' => $nombre]);

            $secreto = self::PREFIJO.($entropia = Str::random(40)).hash('crc32b', $entropia);
            $token = $cliente->tokens()->create([
                'name' => $nombre,
                'token' => hash('sha256', $secreto),
                'abilities' => [ClienteApi::HABILIDAD],
            ]);

            return [$cliente, $token->getKey().'|'.$secreto];
        });
    }

    /** Deja de servir en el pedido siguiente. El motivo queda en la auditoría. */
    public function revocar(ClienteApi $cliente, string $motivo): void
    {
        DB::transaction(function () use ($cliente, $motivo): void {
            $cliente->tokens()->each(fn (PersonalAccessToken $t) => $t->delete());
            $cliente->motivoAuditoria = $motivo;
            $cliente->delete();
        });
    }
}
