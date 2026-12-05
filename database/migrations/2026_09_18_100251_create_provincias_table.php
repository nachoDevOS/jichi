<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Provincias — del departamento, con el código del INE tal cual: «0801».
| Catálogo de Territorio: lo carga TerritorioSeeder del Excel y lo corrige la unidad en el panel.
| Ver docs/MER.md.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provincias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('departamento_id')->index()->constrained('departamentos')->restrictOnDelete();
            $table->foreignId('registrado_por_id')->nullable()->constrained('users')->nullOnDelete()
                ->comment('Quién lo registró en el panel; null si lo sembró el seeder');
            $table->foreignId('eliminado_por_id')->nullable()->constrained('users')->nullOnDelete()
                ->comment('Quién lo dio de baja; null mientras está vivo');

            $table->string('codigo', 4)->comment('INE, tal cual: 0801');
            $table->string('nombre', 80);

            $table->boolean('activo')->default(true);

            $table->timestamps();
            $table->softDeletes();
        });

        // El código no se repite entre los vivos; dado de baja, se libera.
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX provincias_codigo_unico
                ON provincias (codigo)
                WHERE deleted_at IS NULL
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('provincias');
    }
};
