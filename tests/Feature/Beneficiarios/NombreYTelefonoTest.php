<?php

namespace Tests\Feature\Beneficiarios;

use App\Models\Beneficiario;
use App\Models\Departamento;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * El nombre se guarda en mayúscula venga de donde venga (04/12/2026), y en
 * ventanilla el teléfono es obligatorio.
 */
class NombreYTelefonoTest extends TestCase
{
    use RefreshDatabase;

    public function test_ventanilla_guarda_el_nombre_en_mayuscula_con_tildes_y_enie(): void
    {
        $this->actingAs($this->ventanilla())->post(route('beneficiarios.store'), [
            ...$this->datos(),
            'primerNombre' => ' josé ',
            'segundoNombre' => 'ángel',
            'apellidoPaterno' => 'Muñoz',
            'apellidoMaterno' => 'peña',
            'apellidoCasado' => 'Justiniano',
        ])->assertRedirect();

        $b = Beneficiario::where('ci', '7633685')->firstOrFail();
        $this->assertSame(
            ['JOSÉ', 'ÁNGEL', 'MUÑOZ', 'PEÑA', 'JUSTINIANO'],
            [$b->primerNombre, $b->segundoNombre, $b->apellidoPaterno, $b->apellidoMaterno, $b->apellidoCasado],
        );
    }

    public function test_tambien_en_mayuscula_si_no_pasa_por_el_formulario_y_al_editar(): void
    {
        $b = Beneficiario::factory()->create(['primerNombre' => 'maría', 'segundoNombre' => null]);
        $this->assertSame('MARÍA', $b->refresh()->primerNombre);
        $this->assertNull($b->segundoNombre);

        $b->update(['apellidoPaterno' => 'cuéllar']);
        $this->assertSame('CUÉLLAR', $b->refresh()->apellidoPaterno);
    }

    public function test_sin_telefono_no_se_registra(): void
    {
        $this->actingAs($this->ventanilla())->post(route('beneficiarios.store'), [
            ...$this->datos(),
            'telefono' => '',
        ])->assertSessionHasErrors('telefono');

        $this->assertSame(0, Beneficiario::count());
    }

    public function test_la_cedula_lleva_solo_numeros(): void
    {
        $this->actingAs($this->ventanilla())->post(route('beneficiarios.store'), [
            ...$this->datos(),
            'ci' => '7633685-1A',
        ])->assertSessionHasErrors(['ci' => 'La cédula lleva solo números; la letra va en «Complemento».']);

        $this->assertSame(0, Beneficiario::count());
    }

    private function ventanilla(): User
    {
        Permission::findOrCreate('beneficiarios.crear', 'web');
        Permission::findOrCreate('beneficiarios.ver', 'web');
        $usuario = User::create(['name' => 'Ventanilla', 'email' => 'v@pescador.test', 'password' => 'x', 'activo' => true]);
        $usuario->givePermissionTo(['beneficiarios.crear', 'beneficiarios.ver']);

        return $usuario;
    }

    /** @return array<string, mixed> */
    private function datos(): array
    {
        return [
            'ci' => '7633685',
            'primerNombre' => 'Ignacio',
            'apellidoPaterno' => 'Molina',
            'fechaNacimiento' => '1997-03-08',
            'telefono' => '71234567',
            'domicilio_departamento_id' => Departamento::query()->where('codigo', 'BN')->value('id'),
        ];
    }
}
