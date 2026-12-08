<?php

namespace Tests\Feature\Archivos;

use App\Http\Controllers\StorageController;
use App\Http\Requests\Panel\EditarCarnetRequest;
use App\Http\Requests\Panel\EmitirCarnetRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * Todo adjunto sale del tope de PESCADOR_ARCHIVO_MAX_MB (04/12/2026): el carnet tenía 3 MB escritos a mano.
 */
class TopeArchivoTest extends TestCase
{
    public function test_los_adjuntos_del_carnet_obedecen_la_variable(): void
    {
        config(['pescador.archivos.max_kb' => 1024]);

        foreach ([EmitirCarnetRequest::class, EditarCarnetRequest::class] as $clase) {
            $grande = $this->erroresDeArchivo($clase, 1100);
            $this->assertSame('La cédula no puede pasar de 1 MB.', $grande['archivo_ci'][0] ?? null, $clase);
            $this->assertSame('El documento de la asociación no puede pasar de 1 MB.', $grande['archivo_asociacion'][0] ?? null, $clase);

            $this->assertSame([], $this->erroresDeArchivo($clase, 900), $clase);
        }

        // Subir la variable deja pasar el mismo archivo.
        config(['pescador.archivos.max_kb' => 2048]);
        $this->assertSame([], $this->erroresDeArchivo(EmitirCarnetRequest::class, 1100));
    }

    public function test_la_variable_va_en_mb_y_acepta_decimales(): void
    {
        foreach (['3' => 3072, '2.5' => 2560, '10' => 10240] as $mb => $kb) {
            $antes = [$_ENV, $_SERVER];
            $_ENV['PESCADOR_ARCHIVO_MAX_MB'] = $_SERVER['PESCADOR_ARCHIVO_MAX_MB'] = $mb;

            try {
                $config = require config_path('pescador.php');
            } finally {
                [$_ENV, $_SERVER] = $antes;
            }

            $this->assertSame($kb, $config['archivos']['max_kb'], "{$mb} MB");
        }
    }

    public function test_sin_la_variable_nueva_se_lee_la_vieja_jichi(): void
    {
        // Hasta el 08/12/2026 eran JICHI_*: un servidor que todavía las tiene no puede caer al valor por defecto.
        $antes = [$_ENV, $_SERVER, getenv('PESCADOR_ARCHIVO_MAX_MB')];
        unset($_ENV['PESCADOR_ARCHIVO_MAX_MB'], $_SERVER['PESCADOR_ARCHIVO_MAX_MB']);
        putenv('PESCADOR_ARCHIVO_MAX_MB');
        $_ENV['JICHI_ARCHIVO_MAX_MB'] = $_SERVER['JICHI_ARCHIVO_MAX_MB'] = '7';

        try {
            $config = require config_path('pescador.php');
        } finally {
            [$_ENV, $_SERVER] = $antes;
            if ($antes[2] !== false) {
                putenv("PESCADOR_ARCHIVO_MAX_MB={$antes[2]}");
            }
        }

        $this->assertSame(7168, $config['archivos']['max_kb']);
    }

    public function test_storage_controller_usa_la_variable(): void
    {
        config(['pescador.archivos.max_kb' => 1024]);

        $this->expectExceptionMessage('el máximo permitido es 1 MB');
        app(StorageController::class)->file(UploadedFile::fake()->create('ci.pdf', 1100, 'application/pdf'), 'carnets');
    }

    /**
     * Los errores de los dos adjuntos, con un archivo de ese peso.
     *
     * @param  class-string<FormRequest>  $clase
     * @return array<string, list<string>>
     */
    private function erroresDeArchivo(string $clase, int $kb): array
    {
        $pedido = new $clase;
        $reglas = array_intersect_key($pedido->rules(), array_flip(['archivo_ci', 'archivo_asociacion']));
        $datos = [
            'archivo_ci' => UploadedFile::fake()->create('ci.pdf', $kb, 'application/pdf'),
            'archivo_asociacion' => UploadedFile::fake()->create('aval.pdf', $kb, 'application/pdf'),
        ];

        return Validator::make($datos, $reglas, $pedido->messages())->errors()->toArray();
    }
}
