<?php

namespace Tests\Feature\Seeders;

use App\Enums\ConceptoArancel;
use App\Enums\TipoActor;
use App\Models\ArancelSireb;
use App\Models\ArancelTarifa;
use App\Models\Asociacion;
use App\Models\Beneficiario;
use App\Models\Localidad;
use App\Models\Municipio;
use App\Models\Provincia;
use App\Models\TipoEmbarcacion;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\UsuarioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `db:seed` (04/12/2026): los catálogos quedan a nombre del administrador y hay cinco
 * beneficiarios de prueba, todos con el domicilio de Territorio.
 */
class SiembraTest extends TestCase
{
    use RefreshDatabase;

    public function test_los_catalogos_quedan_registrados_por_el_administrador(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = UsuarioSeeder::idAdministrador();

        $this->assertNotNull($admin);
        foreach ([Provincia::class, Municipio::class, Localidad::class, TipoEmbarcacion::class] as $modelo) {
            $this->assertSame(0, $modelo::query()->where(fn ($q) => $q->whereNull('registrado_por_id')->orWhere('registrado_por_id', '!=', $admin))->count(), $modelo);
        }
    }

    public function test_hay_cinco_beneficiarios_de_prueba_con_domicilio_cedula_numerica_y_nombre_en_mayuscula(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(5, Beneficiario::count());
        foreach (Beneficiario::all() as $b) {
            $this->assertMatchesRegularExpression('/^\d+$/', $b->ci);
            $this->assertNotNull($b->localidad_id, $b->ci);
            $this->assertSame($b->municipio_id, $b->localidad->municipio_id);
            $this->assertSame($b->provincia_id, $b->municipio->provincia_id);
            $this->assertSame($b->domicilio_departamento_id, $b->provincia->departamento_id);
            $this->assertNotNull($b->telefono);
            $this->assertSame(mb_strtoupper($b->apellidoPaterno, 'UTF-8'), $b->apellidoPaterno);
        }

        // Correrlo de nuevo no duplica.
        $this->seed(DatabaseSeeder::class);
        $this->assertSame(5, Beneficiario::count());
    }

    public function test_carga_los_aranceles_con_su_servicio_de_sireb_y_las_asociaciones(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(4, ArancelSireb::query()->whereNotNull('servicio_sireb')->count());
        $this->assertSame(4, Asociacion::count());

        // Las tarifas que fija el código: las dos del carnet y la de la faena.
        $this->assertNotNull(ArancelTarifa::idDe(ConceptoArancel::Carnet, TipoActor::Pescador->value));
        $this->assertNotNull(ArancelTarifa::idDe(ConceptoArancel::Carnet, TipoActor::Comercializador->value));
        $this->assertNotNull(ArancelTarifa::idDe(ConceptoArancel::Faena, ConceptoArancel::CLAVE_FAENA));
    }

    public function test_sin_el_interruptor_no_siembra_datos_de_prueba(): void
    {
        config(['pescador.datos_de_prueba' => false]);

        $this->seed(DatabaseSeeder::class);

        $this->assertSame([0, 0, 0], [Beneficiario::count(), ArancelSireb::count(), Asociacion::count()]);
    }
}
