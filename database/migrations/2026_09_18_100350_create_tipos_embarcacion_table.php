<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Tipos de embarcación — el catálogo del renglón «Tipo de Embarcación» de la autorización.
| Lo carga la unidad en Parámetros; la autorización guarda el id y una copia del nombre.
| Ver docs/MER.md.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tipos_embarcacion', function (Blueprint $table) {
            $table->id();
            // Pedido del responsable (04/12/2026): quién lo cargó y quién lo dio de baja, en la fila.
            $table->foreignId('registrado_por_id')->nullable()->constrained('users')->nullOnDelete()
                ->comment('Quién lo registró en el panel');
            $table->foreignId('eliminado_por_id')->nullable()->constrained('users')->nullOnDelete()
                ->comment('Quién lo dio de baja; null mientras está vivo');

            $table->string('nombre', 60);

            // Inactivo: no se ofrece al registrar; las autorizaciones que ya lo llevan no cambian.
            $table->boolean('activo')->default(true);

            $table->timestamps();
            $table->softDeletes();
        });

        // Dos tipos vivos con el mismo nombre no se distinguen en el selector. Dado de baja, se libera.
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX tipos_embarcacion_nombre_unico
                ON tipos_embarcacion (nombre)
                WHERE deleted_at IS NULL
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('tipos_embarcacion');
    }
};
