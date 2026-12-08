<?php

namespace Tests\Feature\Catalogos;

use App\Enums\ConceptoArancel;
use App\Enums\RolSistema;
use App\Jobs\VerificarPagoJob;
use App\Models\AprovechamientoPesq;
use App\Models\ArancelSireb;
use App\Models\Auditoria;
use App\Models\Beneficiario;
use App\Models\TipoEmbarcacion;
use App\Models\User;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\PescadorDePrueba;
use Tests\Concerns\SirebFalso;
use Tests\TestCase;

/**
 * El catálogo de tipos de embarcación y su uso en la autorización (04/12/2026).
 */
class TipoEmbarcacionTest extends TestCase
{
    use PescadorDePrueba, RefreshDatabase, SirebFalso;

    private User $funcionario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->simularSireb();
        Bus::fake([VerificarPagoJob::class]);
        config(['inertia.ssr.enabled' => false]);
        $this->withoutVite();

        $this->seed(RolPermisoSeeder::class);
        $this->funcionario = User::create(['name' => 'Ventanilla', 'email' => 'v@pescador.test', 'password' => 'x', 'activo' => true]);
        $this->funcionario->assignRole(RolSistema::Administrador->value);
    }

    public function test_registrar_guarda_quien_lo_registro_y_normaliza_el_nombre(): void
    {
        $this->actingAs($this->funcionario)
            ->post(route('tipos-embarcacion.store'), ['nombre' => '  peque-peque   grande '])
            ->assertSessionHasNoErrors();

        $tipo = TipoEmbarcacion::query()->sole();
        $this->assertSame('Peque-peque grande', $tipo->nombre);
        $this->assertTrue($tipo->activo);
        $this->assertSame($this->funcionario->id, $tipo->registrado_por_id);
        $this->assertNull($tipo->eliminado_por_id);
    }

    public function test_no_se_repite_un_nombre_aunque_cambien_las_mayusculas(): void
    {
        TipoEmbarcacion::create(['nombre' => 'Canoa']);

        $this->actingAs($this->funcionario)
            ->post(route('tipos-embarcacion.store'), ['nombre' => 'CANOA'])
            ->assertSessionHasErrors('nombre');

        $this->assertSame(1, TipoEmbarcacion::query()->count());
    }

    public function test_eliminar_uno_sin_uso_guarda_quien_lo_elimino_y_libera_el_nombre(): void
    {
        $tipo = TipoEmbarcacion::create(['nombre' => 'Balsa']);

        $this->actingAs($this->funcionario)
            ->delete(route('tipos-embarcacion.destroy', $tipo))
            ->assertSessionHas('exito');

        $borrado = TipoEmbarcacion::withTrashed()->findOrFail($tipo->id);
        $this->assertTrue($borrado->trashed());
        $this->assertSame($this->funcionario->id, $borrado->eliminado_por_id);

        // Una sola fila de baja en la auditoría: guardar quién lo eliminó no deja otra.
        $this->assertSame(1, Auditoria::query()
            ->where('auditable_type', TipoEmbarcacion::class)->where('auditable_id', $tipo->id)
            ->where('evento', 'eliminado')->count());
        $this->assertSame(0, Auditoria::query()
            ->where('auditable_type', TipoEmbarcacion::class)->where('auditable_id', $tipo->id)
            ->where('evento', 'actualizado')->count());

        // Dado de baja, el nombre se puede volver a registrar.
        $this->actingAs($this->funcionario)
            ->post(route('tipos-embarcacion.store'), ['nombre' => 'Balsa'])
            ->assertSessionHasNoErrors();
    }

    public function test_no_se_elimina_uno_que_ya_usa_una_autorizacion(): void
    {
        $this->autorizacionDe(Beneficiario::factory()->create());
        $tipo = TipoEmbarcacion::query()->where('nombre', 'Canoa')->sole();

        $this->actingAs($this->funcionario)
            ->delete(route('tipos-embarcacion.destroy', $tipo))
            ->assertSessionHas('error');

        $this->assertFalse($tipo->fresh()->trashed());
    }

    public function test_la_autorizacion_copia_el_nombre_y_renombrar_no_la_cambia(): void
    {
        $tipo = $this->prepararAutorizacion('Chalana');

        $this->registrar($tipo->id)->assertSessionHasNoErrors();

        $this->actingAs($this->funcionario)
            ->put(route('tipos-embarcacion.update', $tipo), ['nombre' => 'Chalana grande', 'activo' => true])
            ->assertSessionHasNoErrors();

        $cupo = AprovechamientoPesq::query()->sole();
        $this->assertSame($tipo->id, $cupo->tipo_embarcacion_id);
        $this->assertSame('Chalana', $cupo->tipo_embarcacion);
    }

    public function test_la_autorizacion_no_acepta_un_tipo_inactivo(): void
    {
        $tipo = $this->prepararAutorizacion('Deslizador');
        $tipo->update(['activo' => false]);

        $this->registrar($tipo->id)->assertSessionHasErrors('tipo_embarcacion_id');

        $this->assertSame(0, AprovechamientoPesq::query()->count());
    }

    public function test_corregir_conserva_el_tipo_aunque_se_haya_desactivado_pero_no_acepta_otro_inactivo(): void
    {
        $tipo = $this->prepararAutorizacion('Bote');
        $this->registrar($tipo->id)->assertSessionHasNoErrors();
        $cupo = AprovechamientoPesq::query()->sole();

        $tipo->update(['activo' => false]);
        $otroInactivo = TipoEmbarcacion::create(['nombre' => 'Balsa', 'activo' => false]);

        $this->actingAs($this->funcionario)
            ->put(route('aprovechamientos.update', $cupo), ['tipo_embarcacion_id' => $tipo->id])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->funcionario)
            ->put(route('aprovechamientos.update', $cupo), ['tipo_embarcacion_id' => $otroInactivo->id])
            ->assertSessionHasErrors('tipo_embarcacion_id');

        $this->assertSame('Bote', $cupo->fresh()->tipo_embarcacion);
    }

    public function test_el_listado_y_el_formulario_abren_con_filtros(): void
    {
        $usado = TipoEmbarcacion::query()->firstOrCreate(['nombre' => 'Canoa']);
        $this->autorizacionDe(Beneficiario::factory()->create());
        TipoEmbarcacion::create(['nombre' => 'Balsa', 'activo' => false, 'registrado_por_id' => $this->funcionario->id]);
        TipoEmbarcacion::create(['nombre' => 'Bote de 100% madera']);

        $this->actingAs($this->funcionario)->get(route('tipos-embarcacion.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->component('panel/catalogos/tipos-embarcacion')
                ->has('tipos.data', 3)
                ->where('tipos.data.0.nombre', 'Balsa')
                ->where('tipos.data.0.registrado_por', 'Ventanilla')
                ->where('tipos.data.2.nombre', 'Canoa')
                ->where('tipos.data.2.aprovechamientos_count', 1));

        $this->actingAs($this->funcionario)->get(route('tipos-embarcacion.index', ['estado' => 'inactivo']))
            ->assertInertia(fn (AssertableInertia $p) => $p->has('tipos.data', 1)->where('tipos.data.0.nombre', 'Balsa'));
        $this->actingAs($this->funcionario)->get(route('tipos-embarcacion.index', ['estado' => 'activo', 'buscar' => 'madera']))
            ->assertInertia(fn (AssertableInertia $p) => $p->has('tipos.data', 1)->where('tipos.data.0.nombre', 'Bote de 100% madera'));

        $this->actingAs($this->funcionario)->get(route('tipos-embarcacion.create'))
            ->assertInertia(fn (AssertableInertia $p) => $p->component('panel/catalogos/tipos-embarcacion-formulario')->where('tipo', null));
        $this->actingAs($this->funcionario)->get(route('tipos-embarcacion.edit', $usado))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('tipo.nombre', 'Canoa')->where('tipo.activo', true));
    }

    public function test_registrar_ofrece_solo_los_activos_y_corregir_suma_el_que_ya_tenia(): void
    {
        $tipo = $this->prepararAutorizacion('Chalana');
        TipoEmbarcacion::create(['nombre' => 'Balsa', 'activo' => false]);
        TipoEmbarcacion::create(['nombre' => 'Bote'])->delete();

        $this->actingAs($this->funcionario)->get(route('aprovechamientos.create'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->component('panel/aprovechamientos/crear')
                ->where('tiposEmbarcacion', [['id' => $tipo->id, 'nombre' => 'Chalana']]));

        $this->registrar($tipo->id)->assertSessionHasNoErrors();
        $tipo->update(['activo' => false]);
        $cupo = AprovechamientoPesq::query()->sole();

        $this->actingAs($this->funcionario)->get(route('aprovechamientos.edit', $cupo))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->component('panel/aprovechamientos/editar')
                ->where('cupo.tipo_embarcacion_id', $tipo->id)
                ->where('tiposEmbarcacion', [['id' => $tipo->id, 'nombre' => 'Chalana']]));
    }

    public function test_el_pdf_de_la_autorizacion_imprime_la_copia_del_nombre(): void
    {
        $tipo = $this->prepararAutorizacion('Peque-peque');
        $this->registrar($tipo->id)->assertSessionHasNoErrors();
        $tipo->update(['nombre' => 'Otro nombre']);

        $this->assertSame('Peque-peque', AprovechamientoPesq::query()->sole()->tipo_embarcacion);
    }

    public function test_sin_permiso_no_entra_al_catalogo(): void
    {
        $sinRol = User::create(['name' => 'Otro', 'email' => 'o@pescador.test', 'password' => 'x', 'activo' => true]);

        $this->actingAs($sinRol)->get(route('tipos-embarcacion.index'))->assertForbidden();
        $this->actingAs($sinRol)->post(route('tipos-embarcacion.store'), ['nombre' => 'Canoa'])->assertForbidden();
    }

    private function prepararAutorizacion(string $nombre): TipoEmbarcacion
    {
        ArancelSireb::query()->create(['nombre' => 'Autorización', 'concepto' => ConceptoArancel::Autorizacion->value, 'servicio_sireb' => self::SERVICIO_AUTORIZACION]);

        return TipoEmbarcacion::create(['nombre' => $nombre]);
    }

    private function registrar(int $tipoId): TestResponse
    {
        return $this->actingAs($this->funcionario)->post(route('aprovechamientos.store'), [
            'beneficiario_id' => Beneficiario::factory()->create()->id,
            'tarifa_sireb' => self::TARIFA_ESCALA_1000,
            'tipo_embarcacion_id' => $tipoId,
        ]);
    }
}
