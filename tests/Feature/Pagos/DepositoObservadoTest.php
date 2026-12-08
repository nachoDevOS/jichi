<?php

namespace Tests\Feature\Pagos;

use App\Enums\EstadoFaena;
use App\Enums\RolSistema;
use App\Events\DepositoObservado;
use App\Events\DepositoObservadoPortal;
use App\Models\Carnet;
use App\Models\PermisoFaena;
use App\Models\User;
use App\Services\ConfirmarPagoService;
use App\Support\ApiApp\ResumenPortal;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\PescadorDePrueba;
use Tests\Concerns\SirebFalso;
use Tests\TestCase;

/**
 * SIREB rechaza un depósito ANTES de aprobarlo (webhook `pago_rechazado`, 03/12/2026): el trámite
 * SIGUE PENDIENTE, queda la marca con el motivo y se avisa por Reverb al panel y al portal. No es
 * el pago observado de lo ya aprobado (PagoObservadoTest). Ver docs/modulos/SIREB.md.
 */
class DepositoObservadoTest extends TestCase
{
    use PescadorDePrueba, RefreshDatabase, SirebFalso;

    private const SECRETO = 'secreto-del-webhook';

    private User $pescador;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('s3');
        $this->simularSireb();
        config(['pescador.sireb.webhook_secreto' => self::SECRETO]);

        $this->pescador = $this->beneficiarioConCuenta();
        $this->pescadorListo($this->pescador->beneficiario);
    }

    public function test_el_aviso_marca_la_faena_que_sigue_pendiente_y_el_portal_lo_explica(): void
    {
        $faena = $this->faenaConDeposito('pago-1', '7788');

        $this->rechazar($faena)->assertOk();
        // La consulta siguiente (cron o portal) ya no ve el pago: sin la marca diría «Falta pagar».
        app(ConfirmarPagoService::class)->verificar($faena);

        $faena->refresh();
        $this->assertNull($faena->sireb_envio['pago']);
        $this->assertSame(EstadoFaena::Pendiente, $faena->estado);
        $this->assertSame('7788', $faena->depositoObservado()['numero_boleta']);
        $this->assertSame('pago-1', $faena->depositoObservado()['pago_id']);

        $papel = ResumenPortal::de($faena);
        $this->assertTrue($papel['pago_rechazado']);
        $this->assertStringContainsString('observó su depósito', $papel['siguiente_paso']);
        // `pago` conserva sus cuatro valores (la app) y no se ofrece el QR: SIREB tiene el depósito.
        $this->assertSame('sin_pago', $papel['pago']);
        $this->assertFalse($papel['puede_pagar_qr']);
    }

    public function test_avisa_por_reverb_al_panel_y_al_portal_del_titular(): void
    {
        config(['broadcasting.default' => 'reverb']);
        Event::fake([DepositoObservado::class, DepositoObservadoPortal::class]);
        $faena = $this->faenaConDeposito('pago-1', '7788');

        $this->rechazar($faena)->assertOk();

        Event::assertDispatched(DepositoObservado::class, function (DepositoObservado $e) use ($faena): bool {
            $datos = $e->broadcastWith();

            return $e->broadcastOn()->name === 'private-panel'
                && $e->broadcastAs() === 'deposito.observado'
                && $datos['titulo'] === 'Depósito observado por Recaudaciones'
                && $datos['modulo'] === 'faenas'
                && $datos['id'] === $faena->id
                && $datos['ruta'] === "/panel/faenas/{$faena->id}"
                && $datos['beneficiario_id'] === $this->pescador->beneficiario_id
                && $datos['carnet_id'] === $faena->carnet_id
                && $datos['aprobado_por'] === null;
        });
        Event::assertDispatched(DepositoObservadoPortal::class, fn (DepositoObservadoPortal $e): bool => $e->cuentas === [$this->pescador->id]
            && $e->broadcastAs() === 'deposito.observado'
            && array_keys($e->broadcastWith()) === ['papel']
            && $e->broadcastWith()['papel']['pago_rechazado'] === true);
    }

    public function test_si_cargan_otra_boleta_el_aviso_deja_de_valer(): void
    {
        $faena = $this->faenaConDeposito('pago-1', '7788');
        $this->rechazar($faena)->assertOk();
        $this->assertNotNull($faena->refresh()->depositoObservado());

        // Otro depósito, otro id: el rechazo era del anterior.
        $this->depositoEnSireb($faena, 'pago-2', '9911');
        app(ConfirmarPagoService::class)->verificar($faena);

        $this->assertNull($faena->refresh()->depositoObservado());
        $this->assertFalse(ResumenPortal::de($faena)['pago_rechazado']);
    }

    public function test_al_validarlo_se_aprueba_como_siempre_y_el_aviso_se_va(): void
    {
        $faena = $this->faenaConDeposito('pago-1', '7788');
        $this->rechazar($faena)->assertOk();

        $this->confirmarPagoEnSireb($faena->sireb_liquidacion_id);
        $this->avisar($faena, 'pago_confirmado', 'entrega-2')->assertOk();

        $faena->refresh();
        $this->assertSame(EstadoFaena::Aprobado, $faena->estado);
        $this->assertNotNull($faena->recibo);
        $this->assertNull($faena->depositoObservado());
        $this->assertFalse(ResumenPortal::de($faena)['pago_rechazado']);
    }

    public function test_un_aviso_con_firma_mala_no_marca_nada(): void
    {
        $faena = $this->faenaConDeposito('pago-1', '7788');

        $this->rechazar($faena, 'otro-secreto')->assertUnauthorized();

        $this->assertNull($faena->refresh()->depositoObservado());
    }

    public function test_lo_ya_aprobado_no_se_marca(): void
    {
        $faena = $this->faenaConDeposito('pago-1', '7788');
        $this->confirmarPagoEnSireb($faena->sireb_liquidacion_id);
        $this->assertTrue(app(ConfirmarPagoService::class)->verificar($faena)['aprobado']);

        $this->rechazar($faena)->assertOk();

        $this->assertNull($faena->refresh()->sireb_envio['rechazo'] ?? null);
    }

    public function test_la_ficha_del_panel_lo_muestra(): void
    {
        $faena = $this->faenaConDeposito('pago-1', '7788');
        $this->rechazar($faena)->assertOk();

        $this->actingAs($this->funcionario())->get(route('faenas.show', $faena))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->where('faena.sireb.deposito_observado.numero_boleta', '7788')
                ->where('faena.sireb.deposito_observado.entidad_bancaria', 'Banco Unión')
                ->etc());
    }

    //  Ayudas

    /** Faena de ventanilla con un depósito cargado en SIREB, todavía sin validar. */
    private function faenaConDeposito(string $pagoId, string $boleta): PermisoFaena
    {
        $carnet = Carnet::query()->where('beneficiario_id', $this->pescador->beneficiario_id)->sole();
        $this->actingAs($this->funcionario())
            ->post(route('faenas.store'), ['carnet_id' => $carnet->id, ...self::TALONARIO])
            ->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();

        $faena = PermisoFaena::query()->latest('id')->firstOrFail();
        $this->depositoEnSireb($faena, $pagoId, $boleta);

        return $faena;
    }

    /** Un depósito cargado en SIREB y pendiente de validar, con su id. */
    private function depositoEnSireb(PermisoFaena $faena, string $pagoId, string $boleta): void
    {
        $this->liquidaciones[$faena->sireb_liquidacion_id]['pago'] = [
            'id' => $pagoId, 'tipo_pago' => 'manual', 'monto_pagado' => $this->liquidaciones[$faena->sireb_liquidacion_id]['monto'],
            'estado' => 'pendiente', 'fecha_pago' => now()->toIso8601String(), 'numero_boleta' => $boleta,
            'entidad_bancaria' => 'Banco Unión', 'fecha_deposito' => now()->toDateString(), 'fecha_validacion' => null,
            'medio' => null, 'transaccion_id' => null, 'simulado' => false,
        ];
    }

    /**
     * SIREB rechaza el depósito: el aviso trae el pago rechazado y, desde ahí, `GET /liquidaciones/{id}`
     * ya no lo muestra (solo muestra pendientes y confirmados).
     */
    private function rechazar(PermisoFaena $faena, ?string $secreto = null): TestResponse
    {
        $respuesta = $this->avisar($faena, 'pago_rechazado', 'entrega-1', $secreto);
        $this->liquidaciones[$faena->sireb_liquidacion_id]['pago'] = null;

        return $respuesta;
    }

    private function funcionario(): User
    {
        $this->seed(RolPermisoSeeder::class);
        $usuario = User::query()->firstOrCreate(['email' => 'v@pescador.test'], ['name' => 'Ventanilla', 'password' => 'x', 'activo' => true]);
        $usuario->syncRoles([RolSistema::Administrador->value]);

        return $usuario;
    }

    private function avisar(PermisoFaena $faena, string $evento, string $entrega, ?string $secreto = null): TestResponse
    {
        $cuerpo = json_encode(['id' => $entrega, 'evento' => $evento, 'ocurrido_en' => now()->toIso8601String(),
            'liquidacion' => $this->liquidaciones[$faena->sireb_liquidacion_id]]);
        $momento = time();
        $firma = 'sha256='.hash_hmac('sha256', $momento.'.'.$cuerpo, $secreto ?? self::SECRETO);

        return $this->call('POST', '/api/sireb/eventos', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_PAITITI_EVENTO' => $evento,
            'HTTP_X_PAITITI_ENTREGA' => $entrega,
            'HTTP_X_PAITITI_TIMESTAMP' => (string) $momento,
            'HTTP_X_PAITITI_FIRMA' => $firma,
        ], $cuerpo);
    }
}
