<?php

namespace Database\Seeders;

use App\Enums\RolSistema;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Crea la cuenta institucional del sistema.
 */
class UsuarioSeeder extends Seeder
{
    /** La cuenta del sistema: a su nombre quedan los catálogos que siembran los seeders. */
    public const EMAIL = 'admin@admin.com';

    /** Su id, o null si todavía no se sembró. */
    public static function idAdministrador(): ?int
    {
        return User::query()->where('email', self::EMAIL)->value('id');
    }

    public function run(): void
    {
        $usuario = User::updateOrCreate(
            ['email' => self::EMAIL],
            [
                'name' => 'Administrador El Pescador',
                'password' => Hash::make(config('pescador.password_semilla')),
                'activo' => true,
                'email_verified_at' => now(),
            ],
        );

        // syncRoles y no assignRole: volver a correr el seeder sobre una base ya
        // sembrada no debe duplicar la asignación.
        $usuario->syncRoles([RolSistema::Administrador->value]);
    }
}
