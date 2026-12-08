<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Departamentos — los nueve de Bolivia, para el «expedido» de la cédula.
|
| Catálogo CERRADO: se siembra acá y no en un seeder porque la tabla tiene que
| existir llena aunque nadie corra `db:seed`. Ver docs/MER.md.
*/
return new class extends Migration
{
    /** Código SEGIP => [código INE, capital] (04/12/2026: Territorio cuelga las provincias del INE). */
    private const INE = [
        'CH' => ['01', 'Sucre'], 'LP' => ['02', 'La Paz'], 'CB' => ['03', 'Cochabamba'],
        'OR' => ['04', 'Oruro'], 'PT' => ['05', 'Potosí'], 'TJ' => ['06', 'Tarija'],
        'SC' => ['07', 'Santa Cruz de la Sierra'], 'BN' => ['08', 'Trinidad'], 'PD' => ['09', 'Cobija'],
    ];

    public function up(): void
    {
        Schema::create('departamentos', function (Blueprint $table) {
            $table->id();

            // La llave de negocio: es lo que el SEGIP imprime en la cédula.
            $table->string('codigo', 5)->unique()->comment('BN, LP, SC…');
            $table->string('nombre', 60);
            // El del INE, tal cual con el cero: «08». Lo usan provincias, municipios y localidades.
            $table->string('codigo_ine', 2)->nullable()->unique()->comment('INE: 01…09');
            $table->string('capital', 60)->nullable();

            // Sin timestamps ni softDeletes: no es una fila que alguien cargue.
        });

        // Desde la config, que ya tenía la lista: escrita en dos lugares, se
        // contradicen.
        $filas = collect(config('pescador.expedido', []))
            ->map(fn (string $nombre, string $codigo): array => [
                'codigo' => $codigo,
                'nombre' => $nombre,
                'codigo_ine' => self::INE[$codigo][0] ?? null,
                'capital' => self::INE[$codigo][1] ?? null,
            ])
            ->values()
            ->all();

        if ($filas !== []) {
            DB::table('departamentos')->insert($filas);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('departamentos');
    }
};
