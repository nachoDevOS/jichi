<?php

namespace Database\Seeders;

use App\Models\TipoEmbarcacion;
use Illuminate\Database\Seeder;

/**
 * Los tipos de embarcación que ventanilla ofrecía fijos hasta el 04/12/2026. Los demás
 * los carga la unidad en Parámetros › Tipos de embarcación. Se puede correr de nuevo.
 */
class TipoEmbarcacionSeeder extends Seeder
{
    private const TIPOS = ['Canoa', 'Peque-peque', 'Bote', 'Chalana', 'Deslizador', 'Balsa'];

    public function run(): void
    {
        $admin = UsuarioSeeder::idAdministrador();

        foreach (self::TIPOS as $nombre) {
            // withTrashed: uno dado de baja a propósito no se revive.
            TipoEmbarcacion::withTrashed()->firstOrCreate(['nombre' => $nombre], ['registrado_por_id' => $admin]);
        }
    }
}
