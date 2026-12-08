<?php

namespace Tests\Feature\Beneficiarios;

use App\Models\Beneficiario;
use App\Models\Departamento;
use App\Models\Localidad;
use App\Models\Municipio;
use App\Models\Provincia;
use App\Models\User;
use App\Services\CuentaPortalService;
use App\Support\ApiApp\PerfilPortal;
use Database\Seeders\TerritorioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * El domicilio del beneficiario sale de Territorio (04/12/2026): departamento → provincia →
 * municipio → localidad, cada uno del de arriba. Fuera del Beni basta el departamento.
 */
class DomicilioTest extends TestCase
{
    use RefreshDatabase;

    private User $ventanilla;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->withoutVite();
        $this->seed(TerritorioSeeder::class);

        foreach (['beneficiarios.crear', 'beneficiarios.ver', 'beneficiarios.editar'] as $permiso) {
            Permission::findOrCreate($permiso, 'web');
        }
        $this->ventanilla = User::create(['name' => 'Ventanilla', 'email' => 'v@pescador.test', 'password' => 'x', 'activo' => true]);
        $this->ventanilla->givePermissionTo(['beneficiarios.crear', 'beneficiarios.ver', 'beneficiarios.editar']);
    }

    public function test_en_el_beni_guarda_los_cuatro_niveles_y_la_ficha_muestra_sus_nombres(): void
    {
        $this->actingAs($this->ventanilla)
            ->post(route('beneficiarios.store'), [...$this->datos(), ...$this->lugar('08010104'), 'direccion' => 'Calle 1'])
            ->assertSessionHasNoErrors();

        $b = Beneficiario::query()->where('ci', '7633685')->sole();
        $this->assertSame('Puerto Almacén', $b->localidad->nombre);
        $this->assertSame('Trinidad', $b->municipio->nombre);
        $this->assertSame('Cercado', $b->provincia->nombre);
        $this->assertSame('Beni', $b->domicilioDepartamento->nombre);
        $this->assertSame('Calle 1 · Puerto Almacén · Trinidad · Cercado · Beni', $b->domicilioEnUnRenglon());

        $this->actingAs($this->ventanilla)->get(route('beneficiarios.show', $b))
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->where('beneficiario.domicilio.lugar', 'Puerto Almacén')
                ->where('beneficiario.domicilio.region', 'Cercado'));
    }

    public function test_en_el_beni_la_localidad_es_obligatoria_y_el_nombre_no_se_repite(): void
    {
        $lugar = $this->lugar('08010101');

        $this->actingAs($this->ventanilla)
            ->post(route('beneficiarios.store'), [...$this->datos(), ...$lugar, 'localidad_id' => null])
            ->assertSessionHasErrors(['localidad_id' => 'Elija la localidad.']);
        $this->assertSame(0, Beneficiario::count());

        $this->actingAs($this->ventanilla)->post(route('beneficiarios.store'), [...$this->datos(), ...$lugar])->assertSessionHasNoErrors();

        // La localidad Trinidad del municipio Trinidad: una sola vez en el renglón.
        $b = Beneficiario::query()->where('ci', '7633685')->sole();
        $this->assertSame('Trinidad', $b->domicilio()['lugar']);
        $this->assertSame('Trinidad · Cercado · Beni', $b->domicilioEnUnRenglon());
    }

    public function test_en_el_beni_provincia_y_municipio_son_obligatorios(): void
    {
        $beni = $this->lugar('08010101')['domicilio_departamento_id'];

        $this->actingAs($this->ventanilla)
            ->post(route('beneficiarios.store'), [...$this->datos(), 'domicilio_departamento_id' => $beni])
            ->assertSessionHasErrors(['provincia_id' => 'Elija la provincia.']);

        $lugar = $this->lugar('08010101');
        $this->actingAs($this->ventanilla)
            ->post(route('beneficiarios.store'), [...$this->datos(), 'domicilio_departamento_id' => $beni, 'provincia_id' => $lugar['provincia_id']])
            ->assertSessionHasErrors(['municipio_id' => 'Elija el municipio.']);

        $this->actingAs($this->ventanilla)
            ->post(route('beneficiarios.store'), $this->datos())
            ->assertSessionHasErrors('domicilio_departamento_id');

        $this->assertSame(0, Beneficiario::count());
    }

    public function test_fuera_del_beni_tambien_pide_los_cuatro_niveles(): void
    {
        // Desde el 08/12/2026 Territorio tiene los nueve departamentos: el departamento solo ya no alcanza.
        $laPaz = Departamento::query()->where('codigo', 'LP')->value('id');

        $this->actingAs($this->ventanilla)
            ->post(route('beneficiarios.store'), [...$this->datos(), 'domicilio_departamento_id' => $laPaz, 'direccion' => 'Zona 16 de Julio'])
            ->assertSessionHasErrors(['provincia_id' => 'Elija la provincia.']);

        $this->actingAs($this->ventanilla)
            ->post(route('beneficiarios.store'), [...$this->datos(), ...$this->lugar('02010101'), 'direccion' => 'Zona 16 de Julio'])
            ->assertSessionHasNoErrors();

        $b = Beneficiario::query()->where('ci', '7633685')->sole();
        $this->assertSame(['La Paz', 'Murillo', 'Nuestra Señora de La Paz'], [$b->domicilio()['departamento'], $b->domicilio()['region'], $b->domicilio()['lugar']]);
    }

    public function test_cada_nivel_tiene_que_ser_del_de_arriba(): void
    {
        $trinidad = $this->lugar('08010101');
        $otraProvincia = Municipio::query()->where('codigo', '080501')->sole(); // San Ignacio de Moxos
        $otroMunicipio = Localidad::query()->where('codigo', '08010201')->sole(); // San Javier
        $laPaz = Departamento::query()->where('codigo', 'LP')->value('id');

        $this->actingAs($this->ventanilla)
            ->post(route('beneficiarios.store'), [...$this->datos(), ...$trinidad, 'municipio_id' => $otraProvincia->id, 'localidad_id' => null])
            ->assertSessionHasErrors(['municipio_id' => 'El municipio no es de la provincia elegida.']);

        $this->actingAs($this->ventanilla)
            ->post(route('beneficiarios.store'), [...$this->datos(), ...$trinidad, 'localidad_id' => $otroMunicipio->id])
            ->assertSessionHasErrors(['localidad_id' => 'La localidad no es del municipio elegido.']);

        $this->actingAs($this->ventanilla)
            ->post(route('beneficiarios.store'), [...$this->datos(), ...$trinidad, 'domicilio_departamento_id' => $laPaz])
            ->assertSessionHasErrors(['provincia_id' => 'La provincia no es del departamento elegido.']);

        $this->assertSame(0, Beneficiario::count());
    }

    public function test_una_localidad_inactiva_no_se_elige_pero_la_que_ya_tenia_se_conserva(): void
    {
        $lugar = $this->lugar('08010102');
        Localidad::query()->whereKey($lugar['localidad_id'])->update(['activo' => false]);

        $this->actingAs($this->ventanilla)
            ->post(route('beneficiarios.store'), [...$this->datos(), ...$lugar])
            ->assertSessionHasErrors(['localidad_id' => 'La localidad está inactiva: elija otra.']);

        $b = Beneficiario::create([...$this->datos(), ...$lugar, 'nacionalidad' => 'Boliviana']);

        // El formulario de edición la sigue ofreciendo, marcada, y guardar sin tocarla pasa.
        $this->actingAs($this->ventanilla)->get(route('beneficiarios.edit', $b))
            ->assertInertia(fn (AssertableInertia $p) => $p->where(
                'territorio.localidades',
                fn ($ops) => collect($ops)->contains(fn ($o) => $o['value'] === $lugar['localidad_id'] && str_ends_with($o['label'], '(inactiva)')),
            ));

        $this->actingAs($this->ventanilla)
            ->put(route('beneficiarios.update', $b), [...$this->datos(), ...$lugar])
            ->assertSessionHasNoErrors();
        $this->assertSame($lugar['localidad_id'], $b->fresh()->localidad_id);
    }

    public function test_el_perfil_de_la_app_conserva_ciudad_y_provincia(): void
    {
        $b = Beneficiario::create([...$this->datos(), ...$this->lugar('08010104'), 'nacionalidad' => 'Boliviana']);
        app(CuentaPortalService::class)->darAcceso($b);

        $datos = PerfilPortal::de($b->cuenta()->firstOrFail())['datos'];

        $this->assertSame(
            ['Puerto Almacén', 'Cercado', 'Beni', 'Trinidad', 'Puerto Almacén'],
            [$datos['ciudad'], $datos['provincia'], $datos['departamento'], $datos['municipio'], $datos['localidad']],
        );
    }

    /** @return array<string, string> */
    private function datos(): array
    {
        return [
            'ci' => '7633685',
            'primerNombre' => 'Ignacio',
            'apellidoPaterno' => 'Molina',
            'fechaNacimiento' => '1997-03-08',
            'telefono' => '71234567',
        ];
    }

    /**
     * Los cuatro ids, subiendo desde el código de la localidad.
     *
     * @return array<string, int>
     */
    private function lugar(string $codigoLocalidad): array
    {
        $l = Localidad::query()->where('codigo', $codigoLocalidad)->sole();
        $provincia = Provincia::query()->findOrFail($l->municipio->provincia_id);

        return [
            'domicilio_departamento_id' => $provincia->departamento_id,
            'provincia_id' => $provincia->id,
            'municipio_id' => $l->municipio_id,
            'localidad_id' => $l->id,
        ];
    }
}
