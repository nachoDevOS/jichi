<?php

namespace Tests\Feature\Pagos;

use App\Models\User;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\SirebFalso;
use Tests\TestCase;

class EntidadesBancariasTest extends TestCase
{
    use RefreshDatabase, SirebFalso;

    private User $ventanilla;

    protected function setUp(): void
    {
        parent::setUp();
        $this->simularSireb();
        $this->seed(RolPermisoSeeder::class);
        $this->ventanilla = User::query()->create(['name' => 'Ventanilla', 'email' => 'v@pescador.test', 'password' => 'x', 'activo' => true]);
        $this->actingAs($this->ventanilla);
    }

    public static function permisosDeCarga(): array
    {
        return [
            ['aprovechamientos.cargar-pago'],
            ['carnets.cargar-pago'],
            ['faenas.cargar-pago'],
            ['guias.cargar-pago'],
        ];
    }

    #[DataProvider('permisosDeCarga')]
    public function test_basta_un_permiso_de_carga_para_ver_los_bancos_activos(string $permiso): void
    {
        $this->ventanilla->givePermissionTo($permiso);

        $this->getJson(route('sireb.entidades-bancarias'))->assertOk()->assertExactJson([
            'bancos' => [
                ['id' => self::BANCO_GANADERO, 'nombre' => 'Banco Ganadero'],
                ['id' => self::BANCO_UNION, 'nombre' => 'Banco Unión'],
            ],
            'disponible' => true,
        ]);
    }

    public function test_sin_permiso_de_carga_no_consulta_sireb(): void
    {
        $this->ventanilla->givePermissionTo('faenas.ver');

        $this->getJson(route('sireb.entidades-bancarias'))->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_con_sireb_caido_el_modal_puede_ofrecer_otro(): void
    {
        $this->ventanilla->givePermissionTo('carnets.cargar-pago');
        $this->bancosSireb = null;

        $this->getJson(route('sireb.entidades-bancarias'))->assertOk()
            ->assertExactJson(['bancos' => [], 'disponible' => false]);
    }

    public function test_se_consulta_sin_cache_en_cada_apertura(): void
    {
        $this->ventanilla->givePermissionTo('guias.cargar-pago');
        $ruta = route('sireb.entidades-bancarias');

        $primera = $this->getJson($ruta)->assertOk()->assertJsonCount(2, 'bancos');
        $this->assertTrue($primera->headers->hasCacheControlDirective('no-store'));
        $this->bancosSireb[self::BANCO_UNION]['estado'] = 'inactivo';
        $this->getJson($ruta)->assertOk()->assertJsonCount(1, 'bancos')->assertJsonPath('bancos.0.id', self::BANCO_GANADERO);

        $this->assertCount(2, Http::recorded(fn (Request $pedido) => $pedido->method() === 'GET'
            && str_ends_with($pedido->url(), '/api/v1/entidades-bancarias')));
    }
}
