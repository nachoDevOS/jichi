<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El orden importa: RolPermisoSeeder tiene que correr antes que UsuarioSeeder
 * —no se le puede asignar a nadie un rol que todavía no existe—.
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /** Datos del dominio que se vacían en cada siembra; usuarios, roles y catálogos quedan. */
    private const TABLAS_DEL_DOMINIO = [
        'codigos',
        'recibos',
        'guia_detalles',
        'guias_movimiento',
        'permisos_faena',
        'carnets',
        'aprovechamientos_pesq',
        'beneficiarios',
        'auditorias',
        'correlativos',
    ];

    public function run(): void
    {
        $this->call([
            RolPermisoSeeder::class,
            ConfiguracionSeeder::class,
            UsuarioSeeder::class,
            // También en producción: son los tipos reales, sin ellos no se registra una autorización.
            TipoEmbarcacionSeeder::class,
            // Provincias, municipios y localidades de Bolivia (Excel «Codigos Bolivia», OEP 2026).
            TerritorioSeeder::class,
        ]);

        // Solo fuera de producción: se vacía el dominio y queda únicamente el padrón de prueba.
        if (! app()->isProduction()) {
            $this->vaciarDominio();
        }

        // Aranceles, asociaciones y los cinco beneficiarios: fuera de producción siempre; en
        // producción, solo con PESCADOR_DATOS_DE_PRUEBA=true (este equipo corre con APP_ENV=production).
        if (config('pescador.datos_de_prueba')) {
            $this->call([CatalogoSeeder::class, BeneficiarioSeeder::class]);
        }
    }

    // truncate() reinicia además los ids; en PostgreSQL va con RESTART IDENTITY CASCADE.
    private function vaciarDominio(): void
    {
        Schema::withoutForeignKeyConstraints(function () {
            foreach (self::TABLAS_DEL_DOMINIO as $tabla) {
                DB::table($tabla)->truncate();
            }
        });
    }
}
