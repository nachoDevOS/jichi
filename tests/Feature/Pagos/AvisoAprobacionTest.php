<?php

namespace Tests\Feature\Pagos;

use App\Enums\RolSistema;
use App\Events\TramiteAprobado;
use App\Events\TramiteAprobadoPortal;
use App\Models\Carnet;
use App\Models\GuiaMovimiento;
use App\Models\PermisoFaena;
use App\Models\User;
use App\Services\ConfirmarPagoService;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\ConClaveDeApp;
use Tests\Concerns\PescadorDePrueba;
use Tests\Concerns\SirebFalso;
use Tests\TestCase;

/**
 * El aviso en vivo cuando un trámite queda aprobado (03/12/2026): por Reverb al canal del panel,
 * con quién aprobó, y al canal del portal de cada cuenta del titular, sin ids internos. Reverb
 * caído no frena la aprobación. Ver docs/modulos/TIEMPO-REAL.md.
 */
class AvisoAprobacionTest extends TestCase
{
    use ConClaveDeApp, PescadorDePrueba, RefreshDatabase, SirebFalso;

    private User $pescador;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('s3');
        $this->simularSireb();
        $this->seed(RolPermisoSeeder::class);

        $this->pescador = $this->beneficiarioConCuenta();
        $this->pescadorListo($this->pescador->beneficiario);
    }

    public function test_al_aprobar_se_anuncia_por_reverb_al_canal_del_panel(): void
    {
        $this->conReverb('127.0.0.1', 8080);
        Event::fake([TramiteAprobado::class]);
        $faena = $this->faenaPedida($this->funcionario('v@pescador.test'));

        $this->aprobarSinSesion($faena);

        // La faena no guarda autorización: va por su carnet (la ficha del cupo la muestra).
        $carnet = $faena->refresh()->carnet;
        Event::assertDispatched(TramiteAprobado::class, function (TramiteAprobado $e) use ($faena, $carnet): bool {
            $datos = $e->broadcastWith();

            return $e->broadcastOn()->name === 'private-panel'
                && $e->broadcastAs() === 'tramite.aprobado'
                && $datos['titulo'] === 'Permiso de faena aprobado'
                && $datos['modulo'] === 'faenas'
                && $datos['ruta'] === "/panel/faenas/{$faena->id}"
                && $datos['aprobado_por'] === null
                && $datos['beneficiario_id'] === $this->pescador->beneficiario_id
                && $datos['carnet_id'] === $carnet->id
                && $datos['aprovechamiento_id'] === $carnet->aprovechamiento_id;
        });
    }

    public function test_la_guia_avisa_a_la_autorizacion_del_pescador_que_le_vendio(): void
    {
        $this->conReverb('127.0.0.1', 8080);
        Event::fake([TramiteAprobado::class, TramiteAprobadoPortal::class]);
        $cupo = Carnet::query()->where('beneficiario_id', $this->pescador->beneficiario_id)->sole()->aprovechamiento;
        $cupo->asignarCodigo();
        $this->faenaPagadaDe($cupo);
        $comprador = $this->beneficiarioConCuenta('5544332', 'Juan');
        $carnetComprador = $this->carnetDe($comprador->beneficiario, 'comercializador');

        $this->withToken($comprador->createToken('prueba')->plainTextToken)
            ->postJson('/api/v1/portal/guias', [
                'origen' => 'Puerto Almacén', 'origen_departamento' => 'Beni', 'origen_provincia' => 'Cercado', 'origen_distrito' => 'Trinidad',
                'destino' => 'Santa Cruz de la Sierra', 'destino_departamento' => 'Santa Cruz', 'destino_provincia' => 'Andrés Ibáñez', 'destino_distrito' => 'Santa Cruz',
                'medio_transporte' => 'terrestre', 'tipo_transporte' => 'automotriz',
                'transporte_nombre' => 'Camioneta Toyota Hilux', 'transporte_placa' => '1234-ABC', 'transporte_capacidad_kg' => 1500,
                'autorizacion_codigo' => $cupo->refresh()->codigo_legible,
                'detalles' => [['tarifa_sireb' => self::TARIFA_SURUBI, 'condicion' => 'fresco_entero', 'cantidad_kg' => 100]],
            ], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertCreated();
        $guia = GuiaMovimiento::query()->latest('id')->firstOrFail();

        $this->app['auth']->forgetGuards();
        $this->confirmarPagoEnSireb($guia->sireb_liquidacion_id);
        $this->assertTrue(app(ConfirmarPagoService::class)->verificar($guia)['aprobado']);

        Event::assertDispatched(TramiteAprobado::class, function (TramiteAprobado $e) use ($comprador, $carnetComprador, $cupo): bool {
            $datos = $e->broadcastWith();

            return $datos['modulo'] === 'guias'
                && $datos['beneficiario_id'] === $comprador->beneficiario_id
                && $datos['carnet_id'] === $carnetComprador->id
                && $datos['aprovechamiento_id'] === $cupo->id;
        });
        // Al portal, el comprador: la guía es suya. El pescador que le vendió no recibe nada.
        Event::assertDispatched(TramiteAprobadoPortal::class, fn (TramiteAprobadoPortal $e): bool => $e->cuentas === [$comprador->id]
            && $e->broadcastWith()['papel']['codigo'] === $guia->refresh()->codigo_legible);
    }

    public function test_al_aprobar_se_avisa_al_portal_de_su_titular_con_el_papel_y_sin_ids(): void
    {
        $this->conReverb('127.0.0.1', 8080);
        Event::fake([TramiteAprobadoPortal::class]);
        $faena = $this->faenaPedida($this->funcionario('v@pescador.test'));

        $this->aprobarSinSesion($faena);

        Event::assertDispatched(TramiteAprobadoPortal::class, function (TramiteAprobadoPortal $e) use ($faena): bool {
            $datos = $e->broadcastWith();
            $papel = $datos['papel'];
            $canales = array_map(fn ($canal): string => $canal->name, $e->broadcastOn());

            // El papel sale ya aprobado (releído), no con el estado que tenía en memoria.
            return $canales === ["private-portal.{$this->pescador->id}"]
                && $e->broadcastAs() === 'tramite.aprobado'
                && array_keys($datos) === ['papel']
                && $papel['clase'] === 'faena'
                && $papel['codigo'] === $faena->refresh()->codigo_legible
                && $papel['situacion'] === 'vigente'
                && $papel['en_tramite'] === false
                && ! array_key_exists('id', $papel)
                && ! array_key_exists('beneficiario_id', $papel)
                && ! array_key_exists('aprobado_por', $papel);
        });
    }

    public function test_sin_cuenta_en_el_portal_no_se_le_anuncia_nada(): void
    {
        $this->conReverb('127.0.0.1', 8080);
        Event::fake([TramiteAprobadoPortal::class]);
        $faena = $this->faenaPedida($this->funcionario('v@pescador.test'));
        // Un titular atendido solo en ventanilla: no tiene cuenta del portal.
        $this->pescador->forceFill(['beneficiario_id' => null])->save();

        $this->aprobarSinSesion($faena);

        Event::assertNotDispatched(TramiteAprobadoPortal::class);
    }

    public function test_con_reverb_caido_la_aprobacion_sale_igual(): void
    {
        // Nadie escucha en el puerto 1: la conexión se rechaza al instante.
        $this->conReverb('127.0.0.1', 1);
        $faena = $this->faenaPedida($this->funcionario('v@pescador.test'));

        $this->aprobarSinSesion($faena);

        $this->assertNotNull($faena->refresh()->recibo);
    }

    public function test_si_aprueba_un_funcionario_el_evento_lleva_quien_para_no_avisarle_a_el(): void
    {
        $this->conReverb('127.0.0.1', 8080);
        Event::fake([TramiteAprobado::class]);
        $ventanilla = $this->funcionario('v@pescador.test');
        $faena = $this->faenaPedida($ventanilla);

        // «Verificar pago» desde la ficha: el navegador de quien apretó descarta el aviso.
        $this->actingAs($ventanilla);
        $this->confirmarPagoEnSireb($faena->sireb_liquidacion_id);
        $this->assertTrue(app(ConfirmarPagoService::class)->verificar($faena)['aprobado']);

        Event::assertDispatched(TramiteAprobado::class, fn (TramiteAprobado $e): bool => $e->broadcastWith()['aprobado_por'] === $ventanilla->id);
    }

    public function test_al_canal_del_panel_entra_un_funcionario_y_no_una_cuenta_del_portal(): void
    {
        $this->conReverb('127.0.0.1', 8080);
        $pedido = ['socket_id' => '1234.5678', 'channel_name' => 'private-panel'];

        $this->actingAs($this->funcionario('v@pescador.test'))->postJson('/broadcasting/auth', $pedido)
            ->assertOk()->assertJsonStructure(['auth']);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->pescador)->postJson('/broadcasting/auth', $pedido)->assertForbidden();
    }

    public function test_al_canal_del_portal_entra_solo_su_cuenta(): void
    {
        $this->conReverb('127.0.0.1', 8080);
        $suyo = ['socket_id' => '1234.5678', 'channel_name' => "private-portal.{$this->pescador->id}"];

        $this->actingAs($this->pescador)->postJson('/broadcasting/auth', $suyo)
            ->assertOk()->assertJsonStructure(['auth']);
        // Un nombre de canal armado a mano no revienta: se niega.
        $this->postJson('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'private-portal.abc'])
            ->assertForbidden();

        $this->app['auth']->forgetGuards();
        $otro = $this->beneficiarioConCuenta('5544332', 'Juan');
        $this->actingAs($otro)->postJson('/broadcasting/auth', $suyo)->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->funcionario('v@pescador.test'))->postJson('/broadcasting/auth', $suyo)->assertForbidden();
    }

    //  Ayudas

    private function funcionario(string $correo): User
    {
        $usuario = User::query()->firstOrCreate(['email' => $correo], ['name' => $correo, 'password' => 'x', 'activo' => true]);
        $usuario->syncRoles([RolSistema::Administrador->value]);

        return $usuario;
    }

    private function faenaPedida(User $funcionario): PermisoFaena
    {
        $carnet = Carnet::query()->where('beneficiario_id', $this->pescador->beneficiario_id)->sole();
        $this->actingAs($funcionario)
            ->post(route('faenas.store'), ['carnet_id' => $carnet->id, ...self::TALONARIO])
            ->assertSessionHasNoErrors();

        return PermisoFaena::query()->latest('id')->firstOrFail();
    }

    /** Como el webhook o el cron: sin nadie con sesión. */
    private function aprobarSinSesion(PermisoFaena $faena): void
    {
        $this->app['auth']->forgetGuards();
        $this->confirmarPagoEnSireb($faena->sireb_liquidacion_id);
        $this->assertTrue(app(ConfirmarPagoService::class)->verificar($faena)['aprobado']);
    }

    private function conReverb(string $host, int $puerto): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'llave-de-prueba',
            'broadcasting.connections.reverb.secret' => 'secreto-de-prueba',
            'broadcasting.connections.reverb.app_id' => '1',
            'broadcasting.connections.reverb.options' => ['host' => $host, 'port' => $puerto, 'scheme' => 'http', 'useTLS' => false],
        ]);
        // Las pruebas arrancan con BROADCAST_CONNECTION=null: los canales se registran en el driver nuevo.
        Broadcast::forgetDrivers();
        require base_path('routes/channels.php');
    }
}
