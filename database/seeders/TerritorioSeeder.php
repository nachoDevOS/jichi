<?php

namespace Database\Seeders;

use App\Models\Departamento;
use App\Models\Localidad;
use App\Models\Municipio;
use App\Models\Provincia;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

/**
 * Provincias, municipios y localidades de los nueve departamentos, del Excel «Codigos Bolivia»
 * (OEP 2026, 08/12/2026). Los datos están en datos/territorio-bolivia.php, con los códigos tal cual.
 * Se puede correr de nuevo: inserta solo los códigos que faltan y no revive lo dado de baja.
 */
class TerritorioSeeder extends Seeder
{
    // Corrido solo (db:seed --class) no deja 4.229 filas de «creado» en auditorías.
    use WithoutModelEvents;

    public function run(): void
    {
        $datos = require __DIR__.'/datos/territorio-bolivia.php';

        $departamentos = Departamento::query()->whereNotNull('codigo_ine')->pluck('id', 'codigo_ine');

        $this->insertarFaltantes(new Provincia, $datos['provincias'], fn (array $p): array => [
            'departamento_id' => $departamentos[$p['departamento']], 'codigo' => $p['codigo'], 'nombre' => $p['nombre'],
        ]);

        $provincias = Provincia::withTrashed()->pluck('id', 'codigo');

        $this->insertarFaltantes(new Municipio, $datos['municipios'], fn (array $m): array => [
            'provincia_id' => $provincias[$m['provincia']], 'codigo' => $m['codigo'], 'nombre' => $m['nombre'],
        ]);

        $municipios = Municipio::withTrashed()->pluck('id', 'codigo');

        $this->insertarFaltantes(new Localidad, $datos['localidades'], fn (array $l): array => [
            'municipio_id' => $municipios[$l['municipio']], 'codigo' => $l['codigo'], 'codigo_oep' => $l['codigo_oep'], 'nombre' => $l['nombre'],
        ]);
    }

    /**
     * Por lotes y no con firstOrCreate: 3.774 localidades fila por fila son ~7.500 consultas, y las
     * pruebas de domicilio y de ruta siembran esto en cada caso. Un código existente no se toca.
     *
     * @param  list<array<string, string>>  $filas
     */
    private function insertarFaltantes(Model $modelo, array $filas, callable $armar): void
    {
        $existentes = $modelo::withTrashed()->pluck('codigo')->flip();
        $ahora = now();

        // A nombre del administrador: la pantalla muestra quién registró cada fila.
        $extra = ['registrado_por_id' => UsuarioSeeder::idAdministrador(), 'activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora];

        collect($filas)
            ->reject(fn (array $f): bool => $existentes->has($f['codigo']))
            ->map(fn (array $f): array => [...$armar($f), ...$extra])
            ->chunk(500)
            ->each(fn ($lote) => $modelo::query()->insert($lote->values()->all()));
    }
}
