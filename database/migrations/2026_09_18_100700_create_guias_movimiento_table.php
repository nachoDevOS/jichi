<?php

use App\Enums\EstadoGuia;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Guías de movimiento — el amparo de UN traslado de producto.
| Calca la «Guía Única de Transporte» del SEDAG. Ver docs/MER.md.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guias_movimiento', function (Blueprint $table) {
            $table->id();

            // Su única clave hacia la persona. Con un beneficiario suelto
            // además, la guía podía quedar a nombre de otro. Igual que faenas.
            $table->foreignId('carnet_id')->constrained('carnets')->restrictOnDelete();

            // La asociación SÍ se copia: es el aval impreso, y un cambio de
            // gremio no puede reescribir lo entregado.
            $table->foreignId('asociacion_id')->index()->constrained('asociaciones')->restrictOnDelete();
            // De qué autorización sale el pescado: descuenta su cupo. Null = piscicultura.
            $table->foreignId('aprovechamiento_id')->nullable()->index()->constrained('aprovechamientos_pesq')->restrictOnDelete()
                ->comment('Autorización del pescador que vende; null si es de criadero');

            // Origen y destino, de Territorio (05/12/2026). Fuera del Beni solo hay departamento.
            // Los NOMBRES se copian abajo: lo impreso no cambia si alguien corrige el catálogo.
            foreach (['origen', 'destino'] as $extremo) {
                $table->foreignId("{$extremo}_departamento_id")->nullable()->constrained('departamentos')->restrictOnDelete();
                $table->foreignId("{$extremo}_provincia_id")->nullable()->constrained('provincias')->restrictOnDelete();
                $table->foreignId("{$extremo}_municipio_id")->nullable()->constrained('municipios')->restrictOnDelete();
                $table->foreignId("{$extremo}_localidad_id")->nullable()->constrained('localidades')->restrictOnDelete();
            }

            // Correlativo global y continuo, lo genera el sistema. Único y no
            // parcial: la hoja del talonario se gastó.
            $table->unsignedInteger('nro')->unique()->comment('Del talonario: 000308');

            $table->decimal('monto', 10, 2)->default(0)->comment('Copia congelada del arancel');

            // La liquidación en SIREB (ahí se paga). La clave se guarda ANTES de llamar. Ver MER.md.
            $table->uuid('sireb_idempotency_key')->nullable()->unique()->comment('Header Idempotency-Key');
            $table->uuid('sireb_liquidacion_id')->nullable()->comment('Id de la liquidación en SIREB');
            $table->string('sireb_codigo_publico', 40)->nullable()->comment('Con el que se paga en SIREB');
            $table->string('sireb_estado', 20)->nullable()->comment('EstadoLiquidacionSireb');
            $table->json('sireb_envio')->nullable()->comment('Lo enviado a SIREB y su respuesta o error');
            $table->json('sireb_historial')->nullable()->comment('Cada liquidación pedida a SIREB: tarifa, monto, fechas y cómo terminó');

            // BLOQUE B — la ubicación, ida y vuelta: copia de los nombres y el lugar escrito.
            foreach (['origen', 'destino'] as $extremo) {
                $table->string($extremo, 160)->comment('Lugar: puerto, mercado, comunidad');
                $table->string("{$extremo}_departamento", 100)->nullable();
                $table->string("{$extremo}_provincia", 100)->nullable();
                $table->string("{$extremo}_municipio", 100)->nullable()->comment('La app vieja manda acá su «distrito»');
                $table->string("{$extremo}_localidad", 100)->nullable();
            }

            // BLOQUE C — el medio y el vehículo. Nullable y texto libre: el
            // papel llega incompleto y no hay padrón de embarcaciones.
            $table->string('medio_transporte', 20)->nullable()->comment('MedioTransporte: casillero 10');
            $table->string('tipo_transporte', 25)->nullable()->comment('TipoTransporte: renglones a/b/c');
            $table->string('transporte_nombre', 150)->nullable();
            $table->string('transporte_placa', 50)->nullable();
            $table->decimal('transporte_capacidad_kg', 12, 2)->nullable()->comment('Cap. máxima');

            // La suma del cuadro D, guardada: el listado la muestra por fila y
            // derivarla sería un agregado por fila.
            $table->decimal('peso_total_kg', 12, 2)->default(0);

            $table->boolean('es_piscicultura')->default(false)->comment('true = criadero: arancel al 50%');
            $table->text('observaciones')->nullable();

            $table->string('estado', 20)->default(EstadoGuia::Pendiente->value);

            // Puede ser pasada: sirve para poner al día lo tramitado en papel.
            $table->date('fecha_solicitud');

            /*
             * Las dos las escribe la aprobación, y por eso son nullable: hasta
             * la firma no hay nada que venza.
             *
             * `dateTime` y no `date`: los cinco días corren desde la HORA de
             * emisión, así que a React van con toIso8601String().
             */
            $table->dateTime('fecha_emision')->nullable();
            $table->dateTime('fecha_vencimiento')->nullable()->comment('Máximo 5 días desde la emisión');
            // Desde dónde se registró: ventanilla, portal web o app. Sin default: lo dice quien lo crea.
            $table->string('origen_tramite', 20)->comment('OrigenTramite: ventanilla | portal_web | app');

            $table->index(['carnet_id', 'estado']);

            // Para el comando diario que cierra las que se pasaron de fecha.
            $table->index(['estado', 'fecha_vencimiento']);

            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guias_movimiento');
    }
};
