<?php

namespace Tests\Feature\Territorio;

use App\Enums\CatalogoTerritorial;
use App\Enums\RolSistema;
use App\Models\Auditoria;
use App\Models\Departamento;
use App\Models\Localidad;
use App\Models\Municipio;
use App\Models\Provincia;
use App\Models\User;
use Database\Seeders\RolPermisoSeeder;
use Database\Seeders\TerritorioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Territorio (04/12/2026): el Excel «codigos_beni» sembrado tal cual y sus pantallas.
 */
class TerritorioTest extends TestCase
{
    use RefreshDatabase;

    private User $funcionario;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false]);
        $this->withoutVite();

        $this->seed([RolPermisoSeeder::class, TerritorioSeeder::class]);
        $this->funcionario = User::create(['name' => 'Ventanilla', 'email' => 'v@pescador.test', 'password' => 'x', 'activo' => true]);
        $this->funcionario->assignRole(RolSistema::Administrador->value);
    }

    public function test_el_seeder_carga_el_excel_con_los_codigos_tal_cual_y_relacionado(): void
    {
        // Los nueve departamentos, como el resumen del OEP 2026.
        $this->assertSame([112, 343, 3774], [Provincia::count(), Municipio::count(), Localidad::count()]);

        $loma = Localidad::query()->where('codigo', '08010102')->sole();
        $this->assertSame('8010102', $loma->codigo_oep);
        $this->assertSame('Loma Suárez', $loma->nombre);
        $this->assertSame('080101', $loma->municipio->codigo);
        $this->assertSame('0801', $loma->municipio->provincia->codigo);
        $this->assertSame('08', $loma->municipio->provincia->departamento->codigo_ine);
        $this->assertSame('BN', $loma->municipio->provincia->departamento->codigo);

        // Beni 2026: el TIM es municipio propio (080502) y San Ignacio de Moxos se recodificó.
        $this->assertSame(196, Localidad::query()->where('codigo', 'like', '08%')->count());
        $this->assertSame(21, Municipio::query()->where('codigo', '080501')->sole()->localidades()->count());
        $this->assertSame(6, Municipio::query()->where('codigo', '080502')->sole()->localidades()->count());
        $this->assertSame('San Francisco', Localidad::query()->where('codigo', '08050107')->value('nombre'));

        // Con apóstrofo, tal cual el OEP.
        $this->assertSame("D'Orbigni", Localidad::query()->where('codigo', '06030105')->value('nombre'));
        $this->assertSame('05', Localidad::query()->where('codigo', '05010101')->sole()->municipio->provincia->departamento->codigo_ine);

        // Correrlo de nuevo no duplica.
        $this->seed(TerritorioSeeder::class);
        $this->assertSame([112, 343, 3774], [Provincia::count(), Municipio::count(), Localidad::count()]);
    }

    public function test_correrlo_de_nuevo_no_revive_lo_dado_de_baja(): void
    {
        Localidad::query()->where('codigo', '08010102')->sole()->delete();

        $this->seed(TerritorioSeeder::class);

        $this->assertSame(3773, Localidad::count());
        $this->assertSame(1, Localidad::onlyTrashed()->where('codigo', '08010102')->count());
    }

    public function test_los_nueve_departamentos_tienen_codigo_ine_y_capital(): void
    {
        $this->assertSame(9, Departamento::query()->whereNotNull('codigo_ine')->whereNotNull('capital')->count());
        $beni = Departamento::query()->where('codigo', 'BN')->sole();
        $this->assertSame(['08', 'Trinidad'], [$beni->codigo_ine, $beni->capital]);
    }

    public function test_las_pantallas_abren_con_sus_filtros(): void
    {
        $this->actingAs($this->funcionario)->get(route('departamentos.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('panel/territorio/departamentos')->has('departamentos', 9));

        foreach (CatalogoTerritorial::cases() as $cat) {
            $fila = $cat->modelo()::query()->orderBy('id')->firstOrFail();

            $this->actingAs($this->funcionario)->get(route("{$cat->value}.index"))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $p) => $p->component('panel/territorio/listado')->where('catalogo.clave', $cat->value));
            $this->actingAs($this->funcionario)->get(route("{$cat->value}.create"))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $p) => $p->component('panel/territorio/formulario')->where('fila', null));
            $this->actingAs($this->funcionario)->get(route("{$cat->value}.edit", $fila->id))
                ->assertOk()
                ->assertInertia(fn (AssertableInertia $p) => $p->where('fila.codigo', $fila->codigo));
        }

        $trinidad = Municipio::query()->where('codigo', '080101')->sole();
        $this->actingAs($this->funcionario)->get(route('localidades.index', ['padre' => $trinidad->id, 'por_pagina' => 50]))
            ->assertInertia(fn (AssertableInertia $p) => $p->has('filas.data', 8)->where('filas.data.0.codigo', '08010101')->where('filas.data.0.detalle', 'Cercado'));
        $this->actingAs($this->funcionario)->get(route('localidades.index', ['buscar' => '8010102']))
            ->assertInertia(fn (AssertableInertia $p) => $p->has('filas.data', 1)->where('filas.data.0.nombre', 'Loma Suárez'));
        $this->actingAs($this->funcionario)->get(route('provincias.index', ['estado' => 'inactivo']))
            ->assertInertia(fn (AssertableInertia $p) => $p->has('filas.data', 0));
    }

    public function test_registrar_guarda_el_codigo_tal_cual_y_quien_lo_registro(): void
    {
        $provincia = Provincia::query()->where('codigo', '0801')->sole();

        $this->actingAs($this->funcionario)
            ->post(route('municipios.store'), ['provincia_id' => $provincia->id, 'codigo' => ' 080103 ', 'nombre' => 'Nuevo'])
            ->assertSessionHasNoErrors();

        $nuevo = Municipio::query()->where('codigo', '080103')->sole();
        $this->assertSame($this->funcionario->id, $nuevo->registrado_por_id);
        $this->assertTrue($nuevo->activo);

        // Repetido o sin padre, no.
        $this->actingAs($this->funcionario)
            ->post(route('municipios.store'), ['provincia_id' => $provincia->id, 'codigo' => '080103', 'nombre' => 'Otro'])
            ->assertSessionHasErrors('codigo');
        $this->actingAs($this->funcionario)
            ->post(route('municipios.store'), ['codigo' => '080199', 'nombre' => 'Sin provincia'])
            ->assertSessionHasErrors('provincia_id');
    }

    public function test_no_se_elimina_lo_que_tiene_algo_colgado_y_lo_vacio_guarda_quien_lo_elimino(): void
    {
        $cercado = Provincia::query()->where('codigo', '0801')->sole();

        $this->actingAs($this->funcionario)->delete(route('provincias.destroy', $cercado->id))->assertSessionHas('error');
        $this->assertFalse($cercado->fresh()->trashed());

        $loma = Localidad::query()->where('codigo', '08010102')->sole();
        $this->actingAs($this->funcionario)->delete(route('localidades.destroy', $loma->id))->assertSessionHas('exito');

        $borrada = Localidad::withTrashed()->findOrFail($loma->id);
        $this->assertTrue($borrada->trashed());
        $this->assertSame($this->funcionario->id, $borrada->eliminado_por_id);
        // El seeder no audita; la baja deja UNA fila y ninguna de «actualizado».
        $this->assertSame(['eliminado'], Auditoria::query()->where('auditable_type', Localidad::class)->where('auditable_id', $loma->id)->pluck('evento')->all());

        // Dado de baja, el código se libera.
        $this->actingAs($this->funcionario)
            ->post(route('localidades.store'), ['municipio_id' => $loma->municipio_id, 'codigo' => '08010102', 'codigo_oep' => '8010102', 'nombre' => 'Loma Suárez'])
            ->assertSessionHasNoErrors();
    }

    public function test_sin_permiso_no_entra(): void
    {
        $sinRol = User::create(['name' => 'Otro', 'email' => 'o@pescador.test', 'password' => 'x', 'activo' => true]);

        $this->actingAs($sinRol)->get(route('departamentos.index'))->assertForbidden();
        $this->actingAs($sinRol)->get(route('provincias.index'))->assertForbidden();
        $this->actingAs($sinRol)->post(route('provincias.store'), [])->assertForbidden();
    }
}
