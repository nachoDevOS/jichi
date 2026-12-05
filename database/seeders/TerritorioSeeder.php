<?php

namespace Database\Seeders;

use App\Models\Departamento;
use App\Models\Localidad;
use App\Models\Municipio;
use App\Models\Provincia;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Provincias, municipios y localidades del Beni, del Excel «codigos_beni» (04/12/2026).
 * Los datos están en datos/territorio-beni.php, con los códigos tal cual. Se puede correr de
 * nuevo: busca por código y no revive lo que la unidad dio de baja.
 */
class TerritorioSeeder extends Seeder
{
    // Corrido solo (db:seed --class) no deja 223 filas de «creado» en auditorías.
    use WithoutModelEvents;

    public function run(): void
    {
        $datos = require __DIR__.'/datos/territorio-beni.php';

        // A nombre del administrador: la pantalla muestra quién registró cada fila.
        $admin = ['registrado_por_id' => UsuarioSeeder::idAdministrador()];

        $departamentos = Departamento::query()->whereNotNull('codigo_ine')->pluck('id', 'codigo_ine');

        foreach ($datos['provincias'] as $p) {
            Provincia::withTrashed()->firstOrCreate(['codigo' => $p['codigo']], [
                'departamento_id' => $departamentos[$p['departamento']], 'nombre' => $p['nombre'], ...$admin,
            ]);
        }

        $provincias = Provincia::withTrashed()->pluck('id', 'codigo');

        foreach ($datos['municipios'] as $m) {
            Municipio::withTrashed()->firstOrCreate(['codigo' => $m['codigo']], [
                'provincia_id' => $provincias[$m['provincia']], 'nombre' => $m['nombre'], ...$admin,
            ]);
        }

        $municipios = Municipio::withTrashed()->pluck('id', 'codigo');

        foreach ($datos['localidades'] as $l) {
            Localidad::withTrashed()->firstOrCreate(['codigo' => $l['codigo']], [
                'municipio_id' => $municipios[$l['municipio']], 'codigo_oep' => $l['codigo_oep'], 'nombre' => $l['nombre'], ...$admin,
            ]);
        }
    }
}
