<?php

namespace Tests\Feature\Guias;

use App\Enums\RolSistema;
use App\Http\Controllers\Panel\GuiaImpresionController;
use App\Jobs\VerificarPagoJob;
use App\Models\AprovechamientoPesq;
use App\Models\Beneficiario;
use App\Models\Carnet;
use App\Models\Departamento;
use App\Models\GuiaMovimiento;
use App\Models\Localidad;
use App\Models\Provincia;
use App\Models\User;
use Database\Seeders\RolPermisoSeeder;
use Database\Seeders\TerritorioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ConClaveDeApp;
use Tests\Concerns\PescadorDePrueba;
use Tests\Concerns\SirebFalso;
use Tests\TestCase;

/**
 * Origen y destino de la guía salen de Territorio (05/12/2026): departamento → provincia →
 * municipio → localidad, cada uno del de arriba, y el lugar escrito. Fuera del Beni basta el
 * departamento. El papel congela los nombres. La app vieja sigue mandando todo escrito.
 */
class RutaTerritorialTest extends TestCase
{
    use ConClaveDeApp, PescadorDePrueba, RefreshDatabase, SirebFalso;

    private User $funcionario;

    private Carnet $carnet;

    private AprovechamientoPesq $pescador;

    protected function setUp(): void
    {
        parent::setUp();
        $this->simularSireb();
        Bus::fake([VerificarPagoJob::class]);
        $this->seed([RolPermisoSeeder::class, TerritorioSeeder::class]);

        $this->funcionario = User::create(['name' => 'Ventanilla', 'email' => 'v@pescador.test', 'password' => 'x', 'activo' => true]);
        $this->funcionario->assignRole(RolSistema::Administrador->value);

        $this->carnet = $this->carnetDe(Beneficiario::factory()->create(), 'comercializador');
        $this->pescador = $this->autorizacionDe(Beneficiario::factory()->create());
        $this->faenaPagadaDe($this->pescador);
    }

    public function test_guarda_los_cuatro_niveles_dentro_y_fuera_del_beni(): void
    {
        // Fuera del Beni también se piden los cuatro (08/12/2026: Territorio tiene los nueve departamentos).
        $this->registrar([...$this->completo('origen', '08010104'), ...$this->fuera('destino', 'SC')])
            ->assertSessionHasErrors(['destino_provincia_id' => 'Elija la provincia de destino.']);

        $this->registrar([...$this->completo('origen', '08010104'), ...$this->completo('destino', '07010101')])
            ->assertSessionHasNoErrors();

        $g = GuiaMovimiento::query()->sole();
        $this->assertSame(['Beni', 'Cercado', 'Trinidad', 'Puerto Almacén', 'Muelle 3'],
            [$g->origen_departamento, $g->origen_provincia, $g->origen_municipio, $g->origen_localidad, $g->origen]);
        $this->assertSame(Localidad::query()->where('codigo', '08010104')->value('id'), $g->origen_localidad_id);
        $this->assertSame(['Santa Cruz', 'Andrés Ibáñez', 'Santa Cruz de la Sierra', 'Santa Cruz de la Sierra'],
            [$g->destino_departamento, $g->destino_provincia, $g->destino_municipio, $g->destino_localidad]);
    }

    public function test_en_el_beni_pide_provincia_municipio_y_localidad(): void
    {
        $this->registrar([...$this->fuera('origen', 'BN'), ...$this->fuera('destino', 'SC')])
            ->assertSessionHasErrors(['origen_provincia_id' => 'Elija la provincia de origen.']);

        $sinLocalidad = $this->completo('destino', '08020101');
        $sinLocalidad['destino_localidad_id'] = null;
        $this->registrar([...$this->completo('origen', '08010104'), ...$sinLocalidad])
            ->assertSessionHasErrors(['destino_localidad_id' => 'Elija la localidad de destino.']);

        $this->assertSame(0, GuiaMovimiento::query()->count());
    }

    public function test_un_nivel_de_otra_rama_no_pasa(): void
    {
        // La provincia de Vaca Díez con el municipio de Trinidad.
        $mezcla = $this->completo('origen', '08010104');
        $mezcla['origen_provincia_id'] = Provincia::query()->where('codigo', '0802')->value('id');

        $this->registrar([...$mezcla, ...$this->fuera('destino', 'SC')])
            ->assertSessionHasErrors(['origen_municipio_id' => 'El municipio de origen no es de la provincia elegida.']);
    }

    public function test_el_papel_imprime_las_cinco_columnas(): void
    {
        $this->registrar([...$this->completo('origen', '08010104'), ...$this->completo('destino', '08020101')])->assertSessionHasNoErrors();

        $guia = GuiaMovimiento::query()->sole();
        $impresion = app(GuiaImpresionController::class);

        $datos = (new \ReflectionMethod($impresion, 'datos'))->invoke($impresion, $guia);
        $this->assertSame(['departamento' => 'Beni', 'provincia' => 'Vaca Díez', 'municipio' => 'Riberalta', 'localidad' => 'Riberalta', 'lugar' => 'Mercado Campesino'], $datos['destino']);
        $this->assertStringStartsWith('%PDF', $impresion->documento($guia)->output());
    }

    public function test_la_app_nueva_manda_ids_y_la_vieja_texto(): void
    {
        $cuenta = $this->beneficiarioConCuenta();
        $this->carnetDe($cuenta->beneficiario, 'comercializador');
        $this->pescador->asignarCodigo();
        $token = $cuenta->createToken('prueba')->plainTextToken;
        $pedir = fn (array $ruta) => $this->withToken($token)->postJson('/api/v1/portal/guias', [
            ...$ruta, ...$this->resto(),
            'autorizacion_codigo' => $this->pescador->refresh()->codigo_legible,
        ], ['Idempotency-Key' => (string) Str::uuid()]);

        $pedir([...$this->completo('origen', '08010104'), ...$this->completo('destino', '07010101')])->assertCreated();
        $this->assertSame('Puerto Almacén', GuiaMovimiento::query()->latest('id')->first()->origen_localidad);

        // La app de antes: el «distrito» se guarda como municipio y no hay ids.
        $pedir([
            'origen' => 'Puerto', 'origen_departamento' => 'Beni', 'origen_provincia' => 'Cercado', 'origen_distrito' => 'Trinidad',
            'destino' => 'Mercado', 'destino_departamento' => 'La Paz', 'destino_provincia' => 'Murillo', 'destino_distrito' => 'La Paz',
        ])->assertCreated();
        $vieja = GuiaMovimiento::query()->latest('id')->first();
        $this->assertSame(['Beni', 'Cercado', 'Trinidad', null], [$vieja->origen_departamento, $vieja->origen_provincia, $vieja->origen_municipio, $vieja->origen_localidad]);
        $this->assertNull($vieja->origen_departamento_id);
    }

    /** @param  array<string, mixed>  $ruta */
    private function registrar(array $ruta): TestResponse
    {
        return $this->actingAs($this->funcionario)->post(route('guias.store'), [
            ...$ruta, ...$this->resto(),
            'carnet_id' => $this->carnet->id, 'es_piscicultura' => false, 'aprovechamiento_id' => $this->pescador->id,
        ]);
    }

    /** @return array<string, mixed> */
    private function completo(string $extremo, string $codigoLocalidad): array
    {
        $l = Localidad::query()->where('codigo', $codigoLocalidad)->sole();
        $provincia = Provincia::query()->findOrFail($l->municipio->provincia_id);

        return [
            "{$extremo}_departamento_id" => $provincia->departamento_id, "{$extremo}_provincia_id" => $provincia->id,
            "{$extremo}_municipio_id" => $l->municipio_id, "{$extremo}_localidad_id" => $l->id,
            $extremo => $extremo === 'origen' ? 'Muelle 3' : 'Mercado Campesino',
        ];
    }

    /** @return array<string, mixed> */
    private function fuera(string $extremo, string $codigoDepartamento): array
    {
        return [
            "{$extremo}_departamento_id" => Departamento::query()->where('codigo', $codigoDepartamento)->value('id'),
            $extremo => $extremo === 'origen' ? 'Muelle 3' : 'Mercado Abasto',
        ];
    }

    /** @return array<string, mixed> */
    private function resto(): array
    {
        return [
            'medio_transporte' => 'terrestre', 'tipo_transporte' => 'automotriz',
            'transporte_nombre' => 'Camión', 'transporte_placa' => '999-XYZ', 'transporte_capacidad_kg' => 3000,
            'detalles' => [['tarifa_sireb' => self::TARIFA_SURUBI, 'condicion' => 'congelado_entero', 'cantidad_kg' => 10]],
        ];
    }
}
