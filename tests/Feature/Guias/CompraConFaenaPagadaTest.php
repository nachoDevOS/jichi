<?php

namespace Tests\Feature\Guias;

use App\Enums\OrigenTramite;
use App\Exceptions\PermisoOperativoException;
use App\Http\Controllers\Panel\BeneficiarioController;
use App\Jobs\VerificarPagoJob;
use App\Models\AprovechamientoPesq;
use App\Models\Beneficiario;
use App\Models\Carnet;
use App\Models\GuiaMovimiento;
use App\Models\User;
use App\Services\EmitirGuiaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ConClaveDeApp;
use Tests\Concerns\PescadorDePrueba;
use Tests\Concerns\SirebFalso;
use Tests\TestCase;

/**
 * Se le compra pescado a un pescador solo si pagó al menos UNA faena (04/12/2026, regla del
 * responsable): no importa si hoy está vencida o revocada; la pendiente no cuenta. Vale igual en
 * el panel, el portal web y la app. El cuadro es el de docs/REGLAS-NEGOCIO.md.
 */
class CompraConFaenaPagadaTest extends TestCase
{
    use ConClaveDeApp, PescadorDePrueba, RefreshDatabase, SirebFalso;

    private User $comprador;

    private Carnet $carnetComprador;

    private Beneficiario $juan;

    private AprovechamientoPesq $autJuan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->simularSireb();
        Bus::fake([VerificarPagoJob::class]);

        $this->comprador = $this->beneficiarioConCuenta();
        $this->carnetComprador = $this->carnetDe($this->comprador->beneficiario, 'comercializador');

        $this->juan = Beneficiario::factory()->create();
        $this->autJuan = $this->autorizacionDe($this->juan);
        $this->autJuan->asignarCodigo();
    }

    /** @return array<string, array{0: list<string>, 1: bool}> */
    public static function cuadro(): array
    {
        return [
            'ninguna faena' => [[], false],
            'una pendiente, sin pagar' => [['pendiente'], false],
            'una aprobada y vigente' => [['vigente'], true],
            'una aprobada ya vencida' => [['aprobado'], true],
            'una revocada' => [['revocado'], true],
            'una pendiente y una vencida' => [['pendiente', 'aprobado'], true],
        ];
    }

    /** @param  list<string>  $faenas */
    #[DataProvider('cuadro')]
    public function test_el_cuadro_de_la_regla_en_el_panel(array $faenas, bool $sePuede): void
    {
        $this->darFaenas($faenas);

        $this->assertSame($sePuede ? null : AprovechamientoPesq::SIN_FAENA_PAGADA, $this->autJuan->refresh()->motivoSinGuia());

        // El buscador de «Pescado de»: la autorización se ofrece o no, y la pantalla recibe el motivo.
        $r = app(BeneficiarioController::class)->buscar(Request::create('/', 'GET', ['q' => $this->autJuan->codigo_legible, 'solo_codigo' => 1]));
        $this->assertSame($sePuede ? [$this->autJuan->id] : [], array_column($r[0]['autorizaciones_vendibles'], 'id'));
        $this->assertSame($sePuede ? null : AprovechamientoPesq::SIN_FAENA_PAGADA, $r[0]['motivo_sin_venta']);

        // Registrar en ventanilla: el servicio frena aunque la pantalla se saltee.
        if (! $sePuede) {
            $this->expectException(PermisoOperativoException::class);
            $this->expectExceptionMessage('nunca pagó un permiso de faena');
        }

        app(EmitirGuiaService::class)->emitir(
            $this->carnetComprador,
            ['origen' => 'Trinidad', 'destino' => 'La Paz', 'es_piscicultura' => false, 'aprovechamiento_id' => $this->autJuan->id],
            [['tarifa_sireb' => self::TARIFA_SURUBI, 'condicion' => 'fresco_entero', 'cantidad_kg' => 100]],
            OrigenTramite::Ventanilla,
        );

        $this->assertSame(900.0, (float) $this->autJuan->refresh()->kilos_disponibles);
    }

    public function test_en_la_app_no_es_vendible_y_no_se_registra(): void
    {
        $this->darFaenas(['pendiente']);
        $token = $this->comprador->createToken('prueba')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/portal/autorizaciones/'.$this->autJuan->codigo_legible)
            ->assertOk()
            ->assertJsonPath('autorizacion.vendible', false)
            ->assertJsonPath('autorizacion.motivo', AprovechamientoPesq::SIN_FAENA_PAGADA);

        $this->withToken($token)->postJson('/api/v1/portal/guias', $this->guia(), ['Idempotency-Key' => (string) Str::uuid()])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'No se puede descontar de esa autorización: nunca pagó un permiso de faena.');

        $this->assertSame(0, GuiaMovimiento::count());
        $this->assertSame(1000.0, (float) $this->autJuan->refresh()->kilos_disponibles);
    }

    public function test_en_el_portal_web_no_es_vendible_y_no_se_registra(): void
    {
        config(['inertia.ssr.enabled' => false]);
        $this->withoutVite();

        $this->actingAs($this->comprador)
            ->getJson(route('portal.guias.autorizacion', ['codigo' => $this->autJuan->codigo_legible]))
            ->assertOk()
            ->assertJsonPath('autorizacion.vendible', false)
            ->assertJsonPath('autorizacion.motivo', AprovechamientoPesq::SIN_FAENA_PAGADA);

        $this->actingAs($this->comprador)
            ->post(route('portal.guias.store'), $this->guia())
            ->assertSessionHasErrors();

        $this->assertSame(0, GuiaMovimiento::count());

        // Con una faena pagada, aunque vencida, ya se puede.
        $this->darFaenas(['aprobado']);
        $this->actingAs($this->comprador)
            ->post(route('portal.guias.store'), $this->guia())
            ->assertSessionHasNoErrors();
        $this->assertSame(1, GuiaMovimiento::count());
    }

    /** @param  list<string>  $estados  `vigente` es una aprobada que todavía no desembarcó. */
    private function darFaenas(array $estados): void
    {
        foreach ($estados as $estado) {
            $faena = $this->faenaPagadaDe($this->autJuan, $estado === 'vigente' ? 'aprobado' : $estado);

            if ($estado === 'vigente') {
                $faena->update(['fecha_salida' => now()->toDateString(), 'fecha_desembarque' => now()->addDays(30)->toDateString()]);
            }
        }
    }

    /** @return array<string, mixed> */
    private function guia(): array
    {
        return [
            'origen' => 'Puerto Almacén', 'origen_departamento' => 'Beni', 'origen_provincia' => 'Cercado', 'origen_distrito' => 'Trinidad',
            'destino' => 'Santa Cruz de la Sierra', 'destino_departamento' => 'Santa Cruz', 'destino_provincia' => 'Andrés Ibáñez', 'destino_distrito' => 'Santa Cruz',
            'medio_transporte' => 'terrestre', 'tipo_transporte' => 'automotriz',
            'transporte_nombre' => 'Camioneta Toyota Hilux', 'transporte_placa' => '1234-ABC', 'transporte_capacidad_kg' => 1500,
            'autorizacion_codigo' => $this->autJuan->codigo_legible,
            'detalles' => [['tarifa_sireb' => self::TARIFA_SURUBI, 'condicion' => 'fresco_entero', 'cantidad_kg' => 100]],
            'observaciones' => 'Ninguna',
        ];
    }
}
