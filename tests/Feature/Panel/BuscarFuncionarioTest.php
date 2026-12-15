<?php

namespace Tests\Feature\Panel;

use App\Models\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class BuscarFuncionarioTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://mamore.prueba/api/externo/personal';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'pescador.ibare.activo' => true,
            'pescador.mamore.url' => 'https://mamore.prueba',
            'pescador.mamore.token' => 'credencial-de-prueba',
            'pescador.mamore.origin' => 'https://pescador.prueba',
        ]);
    }

    public function test_cruza_por_id_aunque_se_repita_la_cedula_y_solo_expone_los_datos_del_buscador(): void
    {
        Http::fake([
            self::BASE.'/personas*' => Http::response(['data' => [
                ['id' => 7, 'full_name' => 'ANA RÍOS', 'full_ci' => '1122 BE', 'email' => 'privado@prueba.bo'],
                ['id' => 8, 'full_name' => 'MARÍA RÍOS', 'full_ci' => '1122 BE'],
                ['id' => 9, 'full_name' => 'LUIS RÍOS', 'full_ci' => '2233 LP'],
            ]]),
            self::BASE.'/funcionarios*' => Http::response(['data' => [
                ['id' => 9, 'contrato' => ['vigente_hoy' => false, 'cargo_completo' => 'Anterior']],
                ['id' => 7, 'contrato' => [
                    'vigente_hoy' => true, 'cargo_completo' => 'Técnica', 'direccion' => ['sigla' => 'SEDAG'], 'salary' => '5000',
                ]],
                ['id' => 10, 'contrato' => ['vigente_hoy' => true]],
            ]]),
        ]);

        $this->buscar(' Ríos ')->assertOk()->assertExactJson([
            ['id' => 7, 'nombre' => 'ANA RÍOS', 'ci' => '1122 BE', 'cargo' => 'Técnica', 'direccion' => 'SEDAG', 'vigente' => true],
            ['id' => 8, 'nombre' => 'MARÍA RÍOS', 'ci' => '1122 BE', 'cargo' => null, 'direccion' => null, 'vigente' => false],
            ['id' => 9, 'nombre' => 'LUIS RÍOS', 'ci' => '2233 LP', 'cargo' => null, 'direccion' => null, 'vigente' => false],
        ]);

        Http::assertSentCount(2);
        foreach (['personas' => 20, 'funcionarios' => 100] as $recurso => $limite) {
            Http::assertSent(fn (Request $r): bool => $r->method() === 'GET'
                && str_starts_with($r->url(), self::BASE.'/'.$recurso.'?')
                && $r['search'] === 'Ríos' && (int) $r['limit'] === $limite
                && $r->hasHeader('Authorization', 'Bearer credencial-de-prueba')
                && $r->hasHeader('Origin', 'https://pescador.prueba')
                && $r->hasHeader('Accept', 'application/json'));
        }
    }

    public function test_con_permiso_de_editar_y_sin_respuesta_de_funcionarios_la_vigencia_es_desconocida(): void
    {
        Http::fake([
            self::BASE.'/personas*' => Http::response(['data' => [
                ['id' => 7, 'full_name' => 'ANA RÍOS', 'full_ci' => '1122 BE'],
            ]]),
            self::BASE.'/funcionarios*' => Http::failedConnection(),
        ]);

        $this->buscar('ana', 'usuarios.editar')->assertOk()->assertExactJson([
            ['id' => 7, 'nombre' => 'ANA RÍOS', 'ci' => '1122 BE', 'cargo' => null, 'direccion' => null, 'vigente' => null],
        ]);
    }

    public function test_un_error_http_de_contratos_no_descarta_personas(): void
    {
        Http::fake([
            self::BASE.'/personas*' => Http::response(['data' => [
                ['id' => 7, 'full_name' => 'ANA RÍOS', 'full_ci' => '1122 BE'],
            ]]),
            self::BASE.'/funcionarios*' => Http::response(['code' => 'error_interno'], 500),
        ]);

        $this->buscar('ana')->assertOk()->assertJsonCount(1)->assertJsonPath('0.vigente', null);
    }

    public static function erroresDeMamore(): array
    {
        return [
            [401, 'credencial_invalida', 'credencial'],
            [403, 'origen_no_autorizado', 'origen'],
            [403, 'alcance_insuficiente', 'consulta de personal'],
            [429, 'limite_excedido', 'límite'],
            [500, 'error_interno', 'No se pudo consultar'],
        ];
    }

    #[DataProvider('erroresDeMamore')]
    public function test_traduce_el_codigo_de_error_sin_reenviar_el_mensaje_externo(int $estado, string $codigo, string $aviso): void
    {
        Http::fake(['*' => Http::response(['message' => 'dato privado', 'code' => $codigo, 'status' => $estado], $estado)]);
        $mensaje = $this->buscar('ana')->assertStatus(503)->assertJsonStructure(['message'])->json('message');
        $this->assertStringContainsString($aviso, $mensaje);
        $this->assertStringNotContainsString('dato privado', $mensaje);
    }

    public function test_sin_conexion_con_personas_responde_503(): void
    {
        Http::fake(['*' => Http::failedConnection()]);
        $this->buscar('ana')->assertStatus(503)->assertJsonStructure(['message']);
    }

    public function test_una_persona_sin_identificador_no_se_ofrece_como_opcion(): void
    {
        Http::fake([
            self::BASE.'/personas*' => Http::response(['data' => [['full_name' => 'ANA', 'full_ci' => '123 BE']]]),
            self::BASE.'/funcionarios*' => Http::response(['data' => []]),
        ]);

        $this->buscar('ana')->assertStatus(503)->assertJsonStructure(['message']);
    }

    public function test_una_busqueda_sin_coincidencias_es_una_lista_vacia(): void
    {
        Http::fake(['*' => Http::response(['data' => []])]);
        $this->buscar('xx')->assertOk()->assertExactJson([]);
        Http::assertSentCount(2);
    }

    public function test_sin_credencial_responde_503_sin_consultar(): void
    {
        Http::fake();
        config(['pescador.mamore.token' => '']);
        $this->buscar('ana')->assertStatus(503)->assertJsonStructure(['message']);
        Http::assertNothingSent();
    }

    public function test_ver_usuarios_no_alcanza_para_buscar_personal(): void
    {
        Http::fake();
        $this->buscar('ana', 'usuarios.ver')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_menos_de_dos_caracteres_no_consulta_mamore(): void
    {
        Http::fake();
        $this->buscar(' á ')->assertUnprocessable()->assertJsonValidationErrors('q');
        Http::assertNothingSent();
    }

    public function test_se_puede_guardar_a_quien_no_tiene_contrato_y_corregir_el_nombre_sin_volver_a_consultar(): void
    {
        Http::fake([
            self::BASE.'/personas*' => Http::response(['data' => [
                ['id' => 1002, 'full_name' => 'CARLOS LUNA PAZ', 'full_ci' => '9000002 BE'],
            ]]),
            self::BASE.'/funcionarios*' => Http::response(['data' => [
                ['id' => 1002, 'contrato' => ['vigente_hoy' => false]],
            ]]),
        ]);
        Rol::findOrCreate('Operador', 'web');
        $persona = $this->buscar('Carlos')->assertOk()
            ->assertJsonPath('0.nombre', 'CARLOS LUNA PAZ')->assertJsonPath('0.vigente', false)->json('0');
        Http::assertSentCount(2);

        config(['pescador.mamore.token' => null]);
        $this->post(route('usuarios.store'), [
            'nombre' => 'Carlos Luna', 'mamore_id' => (string) $persona['id'], 'rol' => 'Operador',
        ])->assertRedirect(route('usuarios.index'));
        $this->assertDatabaseHas('users', ['mamore_id' => '1002', 'name' => 'Carlos Luna']);
        Http::assertSentCount(2);
    }

    private function buscar(string $termino, string $permiso = 'usuarios.crear'): TestResponse
    {
        Permission::findOrCreate($permiso, 'web');
        $usuario = User::create(['name' => 'Operador', 'email' => 'operador@pescador.test', 'password' => 'x']);
        $usuario->givePermissionTo($permiso);

        return $this->actingAs($usuario)->getJson(route('usuarios.buscar-funcionario', ['q' => $termino]));
    }
}
