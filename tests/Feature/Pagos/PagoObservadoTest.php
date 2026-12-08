<?php

namespace Tests\Feature\Pagos;

use App\Enums\EstadoAprovechamiento;
use App\Enums\EstadoCarnet;
use App\Enums\EstadoFaena;
use App\Enums\EstadoGuia;
use App\Enums\EstadoLiquidacionSireb;
use App\Enums\RolSistema;
use App\Models\AprovechamientoPesq;
use App\Models\Carnet;
use App\Models\GuiaMovimiento;
use App\Models\PermisoFaena;
use App\Models\Recibo;
use App\Models\User;
use App\Services\ConfirmarPagoService;
use App\Services\PagoObservadoService;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ConClaveDeApp;
use Tests\Concerns\PescadorDePrueba;
use Tests\Concerns\SirebFalso;
use Tests\TestCase;

/**
 * Tesorería observa en SIREB un pago ya confirmado (02/12/2026): el trámite SIGUE
 * APROBADO y solo el panel lo avisa, sin botones; cuando SIREB lo vuelve a dar por
 * pagado, queda regularizado. Ver docs/modulos/SIREB.md § Pago observado.
 */
class PagoObservadoTest extends TestCase
{
    use ConClaveDeApp, PescadorDePrueba, RefreshDatabase, SirebFalso;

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

    public function test_el_aviso_de_pago_observado_deja_la_faena_aprobada_y_con_la_marca(): void
    {
        $faena = $this->faenaAprobada();
        $recibo = $faena->recibo;

        $this->observarPagoEnSireb($faena->sireb_liquidacion_id);
        $this->avisar($faena, 'pago_observado', 'entrega-1')->assertOk();

        $faena->refresh();
        $this->assertSame(EstadoFaena::Aprobado, $faena->estado);
        $this->assertTrue($faena->pagoObservado());
        $this->assertSame('88123', $faena->observacionPago()['numero_boleta']);
        $this->assertSame('Banco Unión', $faena->observacionPago()['entidad_bancaria']);
        $this->assertSame('pendiente', $faena->observacionPago()['estado_liquidacion']);
        // Ni recibo nuevo ni otro número: el entregado no se toca.
        $this->assertSame(1, Recibo::query()->count());
        $this->assertSame($recibo->numero_recibo, $faena->recibo->numero_recibo);
    }

    public function test_un_aviso_con_firma_mala_no_marca_nada(): void
    {
        $faena = $this->faenaAprobada();
        $this->observarPagoEnSireb($faena->sireb_liquidacion_id);

        $this->avisar($faena, 'pago_observado', 'entrega-2', secreto: 'otro')->assertUnauthorized();

        $this->assertNull($faena->refresh()->observacionPago());
    }

    public function test_un_aviso_de_pago_confirmado_sin_observacion_no_marca_nada(): void
    {
        $faena = $this->faenaAprobada();

        $this->avisar($faena, 'pago_confirmado', 'entrega-3')->assertOk();

        $this->assertNull($faena->refresh()->observacionPago());
    }

    public function test_al_volver_a_pagarse_queda_regularizado_y_el_recibo_no_cambia(): void
    {
        $faena = $this->faenaAprobada();
        $this->observarPagoEnSireb($faena->sireb_liquidacion_id);
        $this->avisar($faena, 'pago_observado', 'entrega-4')->assertOk();

        $this->confirmarPagoEnSireb($faena->sireb_liquidacion_id, '99999', 'Banco BNB');
        $this->avisar($faena, 'pago_confirmado', 'entrega-5')->assertOk();

        $faena->refresh();
        $this->assertSame(EstadoFaena::Aprobado, $faena->estado);
        $this->assertFalse($faena->pagoObservado());
        $this->assertNotNull($faena->observacionPago()['regularizado_el']);
        $this->assertNotNull($faena->observacionPago()['desde']);
        $this->assertSame(1, Recibo::query()->count());
        $this->assertSame('88123', $faena->recibo->numero_boleta);
    }

    public function test_vencida_mientras_estaba_observada_sigue_aprobada_y_lo_dice(): void
    {
        $faena = $this->faenaAprobada();
        $this->observarPagoEnSireb($faena->sireb_liquidacion_id);
        $this->avisar($faena, 'pago_observado', 'entrega-6')->assertOk();

        $this->liquidaciones[$faena->sireb_liquidacion_id]['estado'] = 'vencida';
        $this->avisar($faena, 'liquidacion_vencida', 'entrega-7')->assertOk();

        $faena->refresh();
        $this->assertSame(EstadoFaena::Aprobado, $faena->estado);
        $this->assertTrue($faena->pagoObservado());
        $this->assertSame('vencida', $faena->observacionPago()['estado_liquidacion']);
    }

    public function test_la_revision_diaria_marca_sin_webhook_y_no_toca_lo_pendiente(): void
    {
        $faena = $this->faenaAprobada();
        $this->observarPagoEnSireb($faena->sireb_liquidacion_id);
        // Una pendiente de verdad: su liquidación también está «pendiente» en SIREB.
        $pendiente = $this->faenaPedida();

        $this->artisan('pescador:revisar-pagos-observados')->assertSuccessful();
        // Ni llamado directo: lo abierto todavía no se cobró, no hay pago que observar.
        $this->assertFalse(app(PagoObservadoService::class)->revisar($pendiente)['cambio']);

        $this->assertTrue($faena->refresh()->pagoObservado());
        $this->assertSame(EstadoFaena::Pendiente, $pendiente->refresh()->estado);
        $this->assertNull($pendiente->observacionPago());
    }

    public function test_la_revision_diaria_regulariza_lo_ya_marcado(): void
    {
        $faena = $this->faenaAprobada();
        $this->observarPagoEnSireb($faena->sireb_liquidacion_id);
        app(PagoObservadoService::class)->revisar($faena);
        $this->assertTrue($faena->refresh()->pagoObservado());

        $this->confirmarPagoEnSireb($faena->sireb_liquidacion_id);
        $this->artisan('pescador:revisar-pagos-observados')->assertSuccessful();

        $this->assertFalse($faena->refresh()->pagoObservado());
        $this->assertNotNull($faena->observacionPago()['regularizado_el']);
    }

    public function test_la_revision_diaria_respeta_el_tope_y_no_insiste_con_sireb_caido(): void
    {
        $faena = $this->faenaAprobada();
        $this->observarPagoEnSireb($faena->sireb_liquidacion_id);

        // Con tope 1 se pide una sola página del listado y la pasada se corta.
        $this->artisan('pescador:revisar-pagos-observados', ['--maximo' => 1])->assertSuccessful();
        $this->assertSame(1, $this->listadosPedidos);

        Cache::put('sireb:sin-respuesta', true, 60);
        $this->artisan('pescador:revisar-pagos-observados')->assertSuccessful();
        $this->assertSame(1, $this->listadosPedidos);
    }

    public function test_vale_para_los_cuatro_tramites(): void
    {
        $persona = $this->pescador->beneficiario;
        $autorizacion = $this->cobradoEnSireb(AprovechamientoPesq::query()->where('beneficiario_id', $persona->id)->sole());
        $carnet = $this->cobradoEnSireb(Carnet::query()->where('beneficiario_id', $persona->id)->sole());
        $faena = $this->faenaAprobada();
        $guia = $this->guiaAprobada();

        foreach ([$autorizacion, $carnet, $faena, $guia] as $documento) {
            $this->observarPagoEnSireb($documento->sireb_liquidacion_id);
        }

        $this->artisan('pescador:revisar-pagos-observados')->assertSuccessful();

        $this->assertSame(EstadoAprovechamiento::Aprobado, $autorizacion->refresh()->estado);
        $this->assertSame(EstadoCarnet::Aprobado, $carnet->refresh()->estado);
        $this->assertSame(EstadoFaena::Aprobado, $faena->refresh()->estado);
        $this->assertSame(EstadoGuia::Aprobada, $guia->refresh()->estado);

        foreach ([$autorizacion, $carnet, $faena, $guia] as $documento) {
            $this->assertTrue($documento->pagoObservado(), class_basename($documento).' no quedó marcado');
        }
    }

    public function test_la_vigencia_y_la_verificacion_publica_no_cambian(): void
    {
        $faena = $this->faenaAprobada();
        $vigente = $faena->load('carnet.aprovechamiento')->estaVigente();

        $this->observarPagoEnSireb($faena->sireb_liquidacion_id);
        app(PagoObservadoService::class)->revisar($faena);

        $faena = PermisoFaena::query()->with('carnet.aprovechamiento')->findOrFail($faena->id);
        $this->assertTrue($vigente);
        $this->assertSame($vigente, $faena->estaVigente());
        $this->get(route('verificar.show', $faena->load('codigo')->codigo_legible))
            ->assertOk()
            ->assertDontSee('observ', false);
    }

    public function test_la_ficha_del_panel_avisa_sin_ofrecer_cargar_ni_pagar(): void
    {
        $faena = $this->faenaAprobada();
        $this->observarPagoEnSireb($faena->sireb_liquidacion_id);
        app(PagoObservadoService::class)->revisar($faena);

        $this->assertFalse($faena->refresh()->puedeCargarPago());
        $this->assertFalse(app(ConfirmarPagoService::class)->puedePagarPorQr($faena, desdeElPanel: true)['puede']);

        $this->actingAs($this->funcionario())->get(route('faenas.show', $faena))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->where('faena.sireb.observacion.numero_boleta', '88123')
                ->where('faena.sireb.observacion.regularizado_el', null)
                ->where('faena.puede_cargar_pago', false)
                ->etc());

        $this->actingAs($this->funcionario())->get(route('dashboard'))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->where('avisos.pagos_observados.total', 1)
                ->where('avisos.pagos_observados.tramites.0.url', route('faenas.show', $faena)));
    }

    public function test_el_portal_y_la_app_no_lo_muestran(): void
    {
        $faena = $this->faenaAprobada();
        $this->observarPagoEnSireb($faena->sireb_liquidacion_id);
        app(PagoObservadoService::class)->revisar($faena);
        $this->assertTrue($faena->refresh()->pagoObservado());

        $this->llamar($this->pescador, '/inicio')->assertOk()->assertDontSee('observ', false);
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->pescador)->get(route('portal.inicio'))->assertOk()->assertDontSee('observ', false);
    }

    //  Ayudas

    /** Faena registrada en ventanilla (sin el tope de una a la vez de la app), con su liquidación pendiente. */
    private function faenaPedida(): PermisoFaena
    {
        $carnet = Carnet::query()->where('beneficiario_id', $this->pescador->beneficiario_id)->sole();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->funcionario())
            ->post(route('faenas.store'), ['carnet_id' => $carnet->id, ...self::TALONARIO])
            ->assertSessionHasNoErrors();

        return PermisoFaena::query()->latest('id')->firstOrFail();
    }

    /** Faena pedida, pagada con la boleta 88123 del Banco Unión y aprobada por la consulta normal. */
    private function faenaAprobada(): PermisoFaena
    {
        $faena = $this->faenaPedida();

        return $this->aprobar($faena);
    }

    private function guiaAprobada(): GuiaMovimiento
    {
        $comprador = $this->beneficiarioConCuenta('5544332', 'Juan');
        $this->carnetDe($comprador->beneficiario, 'comercializador');
        $cupo = AprovechamientoPesq::query()->where('beneficiario_id', $this->pescador->beneficiario_id)->sole();
        $cupo->asignarCodigo();

        $this->llamar($comprador, '/guias', 'post', [
            'origen' => 'Puerto Almacén', 'origen_departamento' => 'Beni', 'origen_provincia' => 'Cercado', 'origen_distrito' => 'Trinidad',
            'destino' => 'Santa Cruz de la Sierra', 'destino_departamento' => 'Santa Cruz', 'destino_provincia' => 'Andrés Ibáñez', 'destino_distrito' => 'Santa Cruz',
            'medio_transporte' => 'terrestre', 'tipo_transporte' => 'automotriz',
            'transporte_nombre' => 'Camioneta Toyota Hilux', 'transporte_placa' => '1234-ABC', 'transporte_capacidad_kg' => 1500,
            'autorizacion_codigo' => $cupo->codigo_legible,
            'detalles' => [['tarifa_sireb' => self::TARIFA_SURUBI, 'condicion' => 'fresco_entero', 'cantidad_kg' => 100]],
        ])->assertCreated();

        return $this->aprobar(GuiaMovimiento::query()->latest('id')->firstOrFail());
    }

    /** @template T of Model @param T $documento @return T */
    private function aprobar(Model $documento): Model
    {
        $this->confirmarPagoEnSireb($documento->sireb_liquidacion_id);
        $resultado = app(ConfirmarPagoService::class)->verificar($documento);
        $this->assertTrue($resultado['aprobado'], $resultado['mensaje']);

        return $documento->refresh();
    }

    /**
     * Un trámite ya aprobado por los ayudantes (sin pasar por SIREB): se le cuelga una
     * liquidación pagada, como si la hubiera aprobado la consulta normal.
     *
     * @template T of Model @param T $documento @return T
     */
    private function cobradoEnSireb(Model $documento): Model
    {
        $id = (string) Str::uuid();
        $this->liquidaciones[$id] = ['id' => $id, 'codigo_publico' => 'PAGO-'.$id, 'monto' => '15.00', 'estado' => 'pendiente', 'pago' => null];
        $this->confirmarPagoEnSireb($id);
        $documento->forceFill([
            'sireb_liquidacion_id' => $id,
            'sireb_estado' => EstadoLiquidacionSireb::Registrada,
            'sireb_envio' => ['pago' => $this->liquidaciones[$id]['pago']],
        ])->save();

        return $documento->refresh();
    }

    private function funcionario(): User
    {
        $this->seed(RolPermisoSeeder::class);
        $usuario = User::query()->firstOrCreate(['email' => 'v@pescador.test'], ['name' => 'Ventanilla', 'password' => 'x', 'activo' => true]);
        $usuario->syncRoles([RolSistema::Administrador->value]);

        return $usuario;
    }

    private function avisar(Model $documento, string $evento, string $entrega, ?string $secreto = null): TestResponse
    {
        $cuerpo = json_encode(['id' => $entrega, 'evento' => $evento, 'ocurrido_en' => now()->toIso8601String(),
            'liquidacion' => $this->liquidaciones[$documento->sireb_liquidacion_id]]);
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

    /** @param  array<string, mixed>  $datos */
    private function llamar(User $quien, string $ruta, string $metodo = 'get', array $datos = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $encabezados = $metodo === 'post' ? ['Idempotency-Key' => (string) Str::uuid()] : [];

        return $this->withToken($quien->createToken('prueba')->plainTextToken)
            ->json(strtoupper($metodo), '/api/v1/portal'.$ruta, $datos, $encabezados);
    }
}
