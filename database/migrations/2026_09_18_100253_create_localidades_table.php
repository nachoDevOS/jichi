<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Localidades — los asientos electorales del OEP, del municipio: «08010101».
| Catálogo de Territorio: lo carga TerritorioSeeder del Excel y lo corrige la unidad en el panel.
| Ver docs/MER.md.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('localidades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('municipio_id')->index()->constrained('municipios')->restrictOnDelete();
            $table->foreignId('registrado_por_id')->nullable()->constrained('users')->nullOnDelete()
                ->comment('Quién lo registró en el panel; null si lo sembró el seeder');
            $table->foreignId('eliminado_por_id')->nullable()->constrained('users')->nullOnDelete()
                ->comment('Quién lo dio de baja; null mientras está vivo');

            $table->string('codigo', 8)->comment('8 dígitos, tal cual: 08010101');
            $table->string('codigo_oep', 7)->nullable()->comment('OEP, 7 dígitos tal cual: 8010101');
            $table->string('nombre', 100);

            $table->boolean('activo')->default(true);

            $table->timestamps();
            $table->softDeletes();
        });

        // El código no se repite entre los vivos; dado de baja, se libera.
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX localidades_codigo_unico
                ON localidades (codigo)
                WHERE deleted_at IS NULL
        SQL);
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX localidades_codigo_oep_unico
                ON localidades (codigo_oep)
                WHERE deleted_at IS NULL
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('localidades');
    }
};
