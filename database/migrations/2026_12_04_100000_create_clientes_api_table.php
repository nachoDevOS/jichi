<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Clientes de la API — una fila por clave de la app (`X-App-Key`). La clave es un token de
| Sanctum de este modelo (personal_access_tokens); acá queda quién la generó y para qué.
| Revocar = borrar su token y la baja lógica de la fila. Ver docs/MER.md y docs/api/seguridad.md.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clientes_api', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->index()->constrained('users')->nullOnDelete()
                ->comment('Quién la generó en el panel');

            $table->string('nombre', 100)->comment('Para qué es: «BeniDigital Android»');

            $table->timestamps();
            $table->softDeletes();
        });

        // Dos claves vivas con el mismo nombre no se distinguen al revocar. Revocada, el nombre se libera.
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX clientes_api_nombre_unico
                ON clientes_api (nombre)
                WHERE deleted_at IS NULL
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('clientes_api');
    }
};
