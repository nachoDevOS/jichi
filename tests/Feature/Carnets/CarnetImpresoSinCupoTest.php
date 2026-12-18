<?php

namespace Tests\Feature\Carnets;

use App\Enums\TipoActor;
use App\Http\Controllers\Panel\CarnetImpresionController;
use App\Models\Beneficiario;
use App\Models\Carnet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Tests\Concerns\PescadorDePrueba;
use Tests\Concerns\SirebFalso;
use Tests\TestCase;

class CarnetImpresoSinCupoTest extends TestCase
{
    use PescadorDePrueba, RefreshDatabase, SirebFalso;

    protected function setUp(): void
    {
        parent::setUp();
        $this->simularSireb();
    }

    public function test_el_carnet_de_pescador_omite_el_cupo_de_la_autorizacion_aprobada(): void
    {
        $carnet = $this->pescadorListo(Beneficiario::factory()->create(), kilos: 5000);

        $this->assertSame(5000.0, (float) $carnet->aprovechamiento->volumen_total_kg);
        $this->comprobarFranja($carnet);
    }

    public function test_el_carnet_de_comercializador_conserva_solo_registro_y_vigencia(): void
    {
        $carnet = $this->carnetDe(Beneficiario::factory()->create(), TipoActor::Comercializador->value);

        $this->comprobarFranja($carnet);
    }

    private function comprobarFranja(Carnet $carnet): void
    {
        $impresion = app(CarnetImpresionController::class);
        $datos = (new ReflectionMethod($impresion, 'datos'))->invoke($impresion, $carnet);

        $this->assertSame([
            ['rotulo' => 'REGISTRO', 'valor' => 'N° '.$carnet->registro_legible],
            ['rotulo' => 'VÁLIDO HASTA', 'valor' => $carnet->fecha_vencimiento->format('d/m/Y')],
        ], $datos['franja']);
    }
}
