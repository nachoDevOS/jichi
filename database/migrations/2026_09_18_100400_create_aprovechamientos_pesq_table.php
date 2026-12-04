<?php

use App\Enums\EstadoAprovechamiento;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Aprovechamientos pesqueros — la bolsa madre del pescador. Ver docs/MER.md.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aprovechamientos_pesq', function (Blueprint $table) {
            $table->id();

            // RESTRICT: borrar a una persona no puede llevarse el historial que
            // respalda cuánto se pescó bajo su nombre.
            $table->foreignId('beneficiario_id')->constrained('beneficiarios')->restrictOnDelete();
            // Del catálogo; el nombre que se imprime va copiado en `tipo_embarcacion`.
            $table->foreignId('tipo_embarcacion_id')->index()->constrained('tipos_embarcacion')->restrictOnDelete();

            $table->unsignedInteger('nro')->unique()->comment('Del talonario: 000001');

            // Copias de la tarifa de SIREB elegida: Recaudaciones puede cambiarla después.
            $table->string('escala', 160)->comment('Etiqueta de la tarifa de SIREB al otorgar');
            $table->decimal('volumen_total_kg', 12, 2)->comment('rango_hasta de la tarifa: los kilos que se imprimen');
            // Fijo: las faenas no descuentan. Cada faena sale con este valor.
            $table->decimal('kilos_disponibles', 12, 2)->comment('Kilos con que sale cada faena');

            // Congelado de SIREB al otorgar o corregir: un cambio de arancel no
            // mueve lo que ya se está cobrando.
            $table->decimal('monto', 10, 2)->comment('Precio de SIREB al otorgar');
            $table->uuid('sireb_tarifa_id')->nullable()->comment('Tarifa de SIREB de ese precio');

            // La liquidación en SIREB (ahí se paga). La clave se guarda ANTES de llamar. Ver MER.md.
            $table->uuid('sireb_idempotency_key')->nullable()->unique()->comment('Header Idempotency-Key');
            $table->uuid('sireb_liquidacion_id')->nullable()->comment('Id de la liquidación en SIREB');
            $table->string('sireb_codigo_publico', 40)->nullable()->comment('Con el que se paga en SIREB');
            $table->string('sireb_estado', 20)->nullable()->comment('EstadoLiquidacionSireb; null si nunca se vendió');
            $table->json('sireb_envio')->nullable()->comment('Lo enviado a SIREB y su respuesta o error');
            $table->json('sireb_historial')->nullable()->comment('Cada liquidación pedida a SIREB: tarifa, monto, fechas y cómo terminó');

            // Renglón del talonario: copia del nombre del catálogo, congelada al registrar o corregir.
            $table->string('tipo_embarcacion', 120)->comment('Canoa, peque-peque, bote…');

            $table->string('estado', 20)->default(EstadoAprovechamiento::Pendiente->value);

            // El día que se pidió y el día que se firmó son distintos.
            $table->date('fecha_solicitud');
            $table->date('fecha_emision')->nullable()->comment('Se llena al aprobar');
            $table->date('fecha_vencimiento')->index()->comment('Índice: lo filtra el scope vigentes()');
            // Desde dónde se registró: ventanilla, portal web o app. Sin default: lo dice quien lo crea.
            $table->string('origen_tramite', 20)->comment('OrigenTramite: ventanilla | portal_web | app');

            // «¿Esta persona tiene bolsa?» es la consulta caliente.
            $table->index(['beneficiario_id', 'estado']);

            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aprovechamientos_pesq');
    }
};
