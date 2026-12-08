<?php

namespace Tests\Feature\ApiApp;

use App\Http\Middleware\ApiApp\ClienteApp;
use App\Models\Auditoria;
use App\Models\ClienteApi;
use App\Models\User;
use App\Services\ClaveAppService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\PescadorDePrueba;
use Tests\TestCase;

/**
 * La puerta de la API de la app (ApiApp\ClienteApp, docs/api/seguridad.md § 5): sin una
 * `X-App-Key` activa no se entra a nada, ni al ingreso. A propósito SIN ConClaveDeApp:
 * cada prueba arma la clave que necesita.
 */
class ClaveAppTest extends TestCase
{
    use PescadorDePrueba, RefreshDatabase;

    private User $admin;

    private User $cuenta;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@prueba.bo', 'password' => 'x']);
        $this->cuenta = $this->beneficiarioConCuenta();
        $this->token = $this->cuenta->createToken('celular', ['portal'])->plainTextToken;
    }

    //  La puerta

    public function test_sin_clave_no_entra_ni_al_ingreso_ni_a_lo_demas(): void
    {
        $this->ingresar()->assertUnauthorized()->assertJsonPath('codigo', 'app_no_autorizada');
        $this->yo([])->assertUnauthorized()->assertJsonPath('codigo', 'app_no_autorizada');
    }

    public function test_con_la_clave_activa_entra(): void
    {
        $clave = $this->clave();

        $this->ingresar($clave)->assertCreated()->assertJsonStructure(['token']);
        $this->yo([ClienteApp::ENCABEZADO_CLAVE => $clave])->assertOk();
    }

    public function test_la_clave_sola_no_alcanza_sin_el_token_de_la_persona(): void
    {
        $this->getJson('/api/v1/portal/yo', [ClienteApp::ENCABEZADO_CLAVE => $this->clave()])->assertUnauthorized();
    }

    public function test_clave_mal_escrita_inventada_o_con_otro_id_no_entra(): void
    {
        $clave = $this->clave();
        [$id, $secreto] = explode('|', $clave, 2);

        foreach (['basura', 'abc|'.$secreto, $id.'|'.str_repeat('a', 49), ($id + 1).'|'.$secreto, $secreto, $clave.' '] as $mala) {
            $this->yo([ClienteApp::ENCABEZADO_CLAVE => $mala])
                ->assertUnauthorized()
                ->assertJsonPath('codigo', 'app_no_autorizada');
        }
    }

    public function test_el_token_de_una_persona_no_sirve_como_clave_de_la_app(): void
    {
        $this->yo([ClienteApp::ENCABEZADO_CLAVE => $this->token])
            ->assertUnauthorized()
            ->assertJsonPath('codigo', 'app_no_autorizada');
    }

    public function test_la_clave_de_la_app_no_sirve_como_token_de_persona(): void
    {
        $clave = $this->clave();

        // Sanctum no la acepta: ClienteApi no usa HasApiTokens.
        $this->withToken($clave)
            ->getJson('/api/v1/portal/yo', [ClienteApp::ENCABEZADO_CLAVE => $clave])
            ->assertUnauthorized()
            ->assertJsonMissingPath('codigo');
    }

    public function test_revocada_deja_de_servir_en_el_pedido_siguiente(): void
    {
        $clave = $this->clave();
        $this->yo([ClienteApp::ENCABEZADO_CLAVE => $clave])->assertOk();

        app(ClaveAppService::class)->revocar(ClienteApi::query()->firstOrFail(), 'Se filtró en un grupo de chat');

        $this->yo([ClienteApp::ENCABEZADO_CLAVE => $clave])->assertUnauthorized();
        $this->assertSame(0, PersonalAccessToken::query()->where('tokenable_type', ClienteApi::class)->count());
    }

    public function test_con_baja_logica_pero_token_vivo_tampoco_entra(): void
    {
        $clave = $this->clave();
        ClienteApi::query()->firstOrFail()->delete();

        $this->yo([ClienteApp::ENCABEZADO_CLAVE => $clave])->assertUnauthorized();
    }

    public function test_vencida_no_entra(): void
    {
        $clave = $this->clave();
        PersonalAccessToken::query()->where('tokenable_type', ClienteApi::class)->update(['expires_at' => now()->subMinute()]);

        $this->yo([ClienteApp::ENCABEZADO_CLAVE => $clave])->assertUnauthorized();
    }

    public function test_dos_claves_vivas_a_la_vez_para_rotar(): void
    {
        $vieja = $this->clave('BeniDigital Android 1');
        $nueva = $this->clave('BeniDigital Android 2');

        $this->yo([ClienteApp::ENCABEZADO_CLAVE => $vieja])->assertOk();
        $this->yo([ClienteApp::ENCABEZADO_CLAVE => $nueva])->assertOk();
    }

    public function test_en_modo_aviso_pasa_sin_clave_y_queda_en_el_log(): void
    {
        config(['pescador.app.clave_obligatoria' => false]);
        Log::spy();

        $this->yo([])->assertOk();

        Log::shouldHaveReceived('warning')->once()->withArgs(fn ($mensaje, $contexto) => $contexto['motivo'] === 'sin_clave');
    }

    public function test_la_clave_no_se_escribe_en_el_log(): void
    {
        config(['pescador.app.clave_obligatoria' => false]);
        Log::spy();
        $mala = '1|'.str_repeat('Z', 50);

        $this->yo([ClienteApp::ENCABEZADO_CLAVE => $mala])->assertOk();

        Log::shouldHaveReceived('warning')->withArgs(fn ($mensaje, $contexto) => ! str_contains(json_encode($contexto), 'ZZZZ'));
    }

    public function test_anota_el_ultimo_uso_sin_escribir_en_cada_pedido(): void
    {
        $clave = $this->clave();
        $this->yo([ClienteApp::ENCABEZADO_CLAVE => $clave])->assertOk();

        $token = PersonalAccessToken::query()->where('tokenable_type', ClienteApi::class)->firstOrFail();
        $this->assertNotNull($token->last_used_at);

        $this->travel(10)->minutes();
        $this->yo([ClienteApp::ENCABEZADO_CLAVE => $clave])->assertOk();
        $this->assertTrue($token->last_used_at->equalTo($token->fresh()->last_used_at), 'dentro de la hora no se reescribe');
    }

    //  Versión mínima y tope por IP

    public function test_version_vieja_o_sin_version_recibe_426(): void
    {
        config(['pescador.app.version_minima' => '1.4.0']);
        $clave = [ClienteApp::ENCABEZADO_CLAVE => $this->clave()];

        $this->yo($clave)->assertStatus(426)->assertJsonPath('codigo', 'actualizar_app');
        $this->yo($clave + [ClienteApp::ENCABEZADO_VERSION => '1.3.9'])->assertStatus(426);
        $this->yo($clave + [ClienteApp::ENCABEZADO_VERSION => '1.4; drop'])->assertStatus(426);
        $this->yo($clave + [ClienteApp::ENCABEZADO_VERSION => '1.4.0'])->assertOk();
        $this->yo($clave + [ClienteApp::ENCABEZADO_VERSION => '1.10.0'])->assertOk();
    }

    public function test_tope_por_ip_antes_de_mirar_el_token(): void
    {
        config(['pescador.app.pedidos_por_ip' => 3]);

        // Sin token ni clave: igual cuentan, para que un ataque de 401 no pase gratis.
        foreach (range(1, 3) as $_) {
            $this->getJson('/api/v1/portal/yo')->assertUnauthorized();
        }

        $this->getJson('/api/v1/portal/yo')
            ->assertTooManyRequests()
            ->assertJsonPath('codigo', 'demasiados_pedidos')
            ->assertHeader('Retry-After');
    }

    //  La pantalla del panel

    public function test_el_panel_genera_la_clave_y_la_muestra_una_sola_vez(): void
    {
        $this->actingAs($this->conPermisos(['claves_app.ver', 'claves_app.crear']))
            ->post(route('claves-app.store'), ['nombre' => '  BeniDigital Android  '])
            ->assertRedirect(route('claves-app.index'))
            ->assertSessionHas('clave_app', fn (array $c) => $c['nombre'] === 'BeniDigital Android'
                && preg_match('/\A\d+\|pescadorapp_[A-Za-z0-9]{48}\z/', $c['clave']) === 1);

        $plana = session('clave_app')['clave'];
        $token = PersonalAccessToken::query()->where('tokenable_type', ClienteApi::class)->firstOrFail();
        $this->assertSame(hash('sha256', explode('|', $plana, 2)[1]), $token->token, 'en la base, solo el hash');
        $this->assertSame([ClienteApi::HABILIDAD], $token->abilities);

        $this->yo([ClienteApp::ENCABEZADO_CLAVE => $plana])->assertOk();
    }

    public function test_el_nombre_no_se_repite_entre_las_vivas_y_la_revocada_lo_libera(): void
    {
        $quien = $this->conPermisos(['claves_app.ver', 'claves_app.crear', 'claves_app.revocar']);
        $this->clave('BeniDigital Android');

        $this->actingAs($quien)->post(route('claves-app.store'), ['nombre' => 'BeniDigital Android'])
            ->assertSessionHasErrors('nombre');

        $this->actingAs($quien)
            ->delete(route('claves-app.destroy', ClienteApi::query()->firstOrFail()), ['motivo' => 'Rotación de la clave anual'])
            ->assertRedirect(route('claves-app.index'));

        $this->actingAs($quien)->post(route('claves-app.store'), ['nombre' => 'BeniDigital Android'])
            ->assertSessionHasNoErrors();
    }

    public function test_revocar_pide_motivo_y_lo_deja_en_una_sola_auditoria(): void
    {
        $quien = $this->conPermisos(['claves_app.ver', 'claves_app.revocar']);
        $this->clave();
        $cliente = ClienteApi::query()->firstOrFail();

        $this->actingAs($quien)->delete(route('claves-app.destroy', $cliente), ['motivo' => 'corto'])
            ->assertSessionHasErrors('motivo');
        $this->assertNotSoftDeleted($cliente);

        $this->actingAs($quien)->delete(route('claves-app.destroy', $cliente), ['motivo' => 'Se filtró en un grupo de chat']);

        $this->assertSoftDeleted($cliente);
        $bajas = Auditoria::query()->where('auditable_type', ClienteApi::class)->where('evento', 'eliminado')->get();
        $this->assertCount(1, $bajas);
        $this->assertSame('Se filtró en un grupo de chat', $bajas->first()->descripcion);

        // Ya revocada: no hay nada que revocar.
        $this->actingAs($quien)->delete(route('claves-app.destroy', $cliente), ['motivo' => 'Se filtró en un grupo de chat'])
            ->assertNotFound();
    }

    public function test_la_pantalla_lista_sin_mostrar_la_clave(): void
    {
        config(['inertia.ssr.enabled' => false]);
        $this->withoutVite();
        $plana = $this->clave();

        $this->actingAs($this->conPermisos(['claves_app.ver']))
            ->get(route('claves-app.index'))
            ->assertOk()
            ->assertDontSee(explode('|', $plana, 2)[1])
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->component('panel/seguridad/claves-app')
                ->where('claves.0.nombre', 'BeniDigital Android')
                ->where('claves.0.puede_revocarse', false)
                ->where('modo.obligatoria', true));
    }

    public function test_sin_permiso_no_se_ve_ni_se_genera_ni_se_revoca(): void
    {
        $this->clave();
        $funcionario = $this->conPermisos([]);

        $this->actingAs($funcionario)->get(route('claves-app.index'))->assertForbidden();
        $this->actingAs($funcionario)->post(route('claves-app.store'), ['nombre' => 'Otra'])->assertForbidden();
        $this->actingAs($funcionario)
            ->delete(route('claves-app.destroy', ClienteApi::query()->firstOrFail()), ['motivo' => 'Se filtró en un grupo de chat'])
            ->assertForbidden();
        $this->assertSame(1, ClienteApi::query()->count());
    }

    public function test_un_beneficiario_no_entra_a_la_pantalla(): void
    {
        $this->actingAs($this->cuenta)->get(route('claves-app.index'))->assertRedirect();
    }

    //  Ayudas

    private function clave(string $nombre = 'BeniDigital Android'): string
    {
        return app(ClaveAppService::class)->generar($nombre, $this->admin)[1];
    }

    /** @param  array<string, string>  $encabezados */
    private function yo(array $encabezados): TestResponse
    {
        return $this->withToken($this->token)->getJson('/api/v1/portal/yo', $encabezados);
    }

    private function ingresar(?string $clave = null): TestResponse
    {
        return $this->postJson('/api/v1/portal/sesion', [
            'ci' => '7633685', 'password' => 'pesca2026', 'dispositivo' => 'prueba',
        ], $clave ? [ClienteApp::ENCABEZADO_CLAVE => $clave] : []);
    }

    /** @param  list<string>  $permisos */
    private function conPermisos(array $permisos): User
    {
        $usuario = User::create(['name' => 'Funcionario', 'email' => uniqid().'@prueba.bo', 'password' => 'x']);
        foreach ($permisos as $p) {
            Permission::findOrCreate($p, 'web');
        }
        $usuario->givePermissionTo($permisos);

        return $usuario;
    }
}
