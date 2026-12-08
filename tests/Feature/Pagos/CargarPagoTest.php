<?php

namespace Tests\Feature\Pagos;

use App\Enums\RolSistema;
use App\Models\Carnet;
use App\Models\PermisoFaena;
use App\Models\User;
use App\Services\ConfirmarPagoService;
use App\Support\ApiApp\ResumenPortal;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\PescadorDePrueba;
use Tests\Concerns\SirebFalso;
use Tests\TestCase;

/**
 * «Cargar pago» del panel con el contrato de HU-104 (03/12/2026): va a SIREB en multipart con el
 * comprobante OBLIGATORIO (uno) en `archivos[]` y la fecha del depósito; El Pescador guarda una copia. Una
 * liquidación vencida acepta el depósito hecho hasta el día de su vencimiento. Ver docs/modulos/SIREB.md.
 */
class CargarPagoTest extends TestCase
{
    use PescadorDePrueba, RefreshDatabase, SirebFalso;

    private User $pescador;

    private User $ventanilla;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('s3');
        $this->simularSireb();

        $this->pescador = $this->beneficiarioConCuenta();
        $this->pescadorListo($this->pescador->beneficiario);

        $this->seed(RolPermisoSeeder::class);
        $this->ventanilla = User::query()->create(['name' => 'Ventanilla', 'email' => 'v@pescador.test', 'password' => 'x', 'activo' => true]);
        $this->ventanilla->syncRoles([RolSistema::Administrador->value]);
    }

    public function test_va_en_multipart_con_el_comprobante_y_la_fecha_y_guarda_copia(): void
    {
        $faena = $this->faena();

        $this->cargar($faena, ['comprobante' => $this->boleta('boleta.pdf', 'application/pdf')])
            ->assertSessionHas('exito');

        $this->assertCount(1, $this->pagosCargados);
        $this->assertTrue($this->pagosCargados[0]['multipart']);
        $this->assertSame(['boleta.pdf'], $this->pagosCargados[0]['archivos']);
        $this->assertSame(now()->toDateString(), $this->pagosCargados[0]['fecha_deposito']);
        $this->assertSame('884512', $this->pagosCargados[0]['numero_boleta']);

        $faena->refresh();
        $this->assertSame('pendiente', $faena->sireb_envio['pago']['estado']);
        Storage::disk('public')->assertExists($faena->sireb_envio['comprobante']);
    }

    public function test_sin_comprobante_no_se_carga_ni_se_llama_a_sireb(): void
    {
        $faena = $this->faena();

        $this->cargar($faena, ['comprobante' => null])->assertSessionHasErrors('comprobante');

        $this->assertSame([], $this->pagosCargados);
        $this->assertNull($faena->refresh()->sireb_envio['pago'] ?? null);
    }

    public function test_rechaza_webp_varios_archivos_y_fecha_futura(): void
    {
        $faena = $this->faena();

        $this->cargar($faena, ['comprobante' => $this->boleta('boleta.webp', 'image/webp')])
            ->assertSessionHasErrors('comprobante');
        $this->cargar($faena, ['comprobante' => [$this->boleta('a.jpg'), $this->boleta('b.jpg')]])
            ->assertSessionHasErrors('comprobante');
        $this->cargar($faena, ['fecha_deposito' => now()->addDay()->toDateString()])
            ->assertSessionHasErrors('fecha_deposito');

        $this->assertSame([], $this->pagosCargados);
    }

    public function test_el_comprobante_pesa_hasta_lo_que_dice_la_configuracion_no_el_tope_general(): void
    {
        $faena = $this->faena();

        // 4 MB: pasaría de los 3 del sistema, pero el comprobante tiene su tope (5 MB).
        $this->cargar($faena, ['comprobante' => UploadedFile::fake()->create('boleta.pdf', 4096, 'application/pdf')])
            ->assertSessionHasNoErrors()->assertSessionHas('exito');
        $this->assertNotNull($faena->refresh()->sireb_envio['comprobante']);

        // Bajado por .env a 2 MB: manda eso.
        config(['pescador.archivos.comprobante_pago_max_kb' => 2048]);
        $this->cargar($this->faena(), ['comprobante' => UploadedFile::fake()->create('boleta.pdf', 2100, 'application/pdf')])
            ->assertSessionHasErrors('comprobante');
        $this->assertCount(1, $this->pagosCargados);
    }

    public function test_la_variable_no_puede_pasar_lo_que_acepta_sireb(): void
    {
        $antes = [$_ENV, $_SERVER];
        $_ENV['PESCADOR_COMPROBANTE_PAGO_MAX_KB'] = $_SERVER['PESCADOR_COMPROBANTE_PAGO_MAX_KB'] = '10240';

        try {
            $config = require config_path('pescador.php');
        } finally {
            [$_ENV, $_SERVER] = $antes;
        }

        $this->assertSame(5120, $config['archivos']['comprobante_pago_max_kb']);
    }

    public function test_boleta_repetida_lo_dice_claro_y_borra_la_copia(): void
    {
        $otra = $this->faena();
        $this->cargar($otra)->assertSessionHas('exito');
        $faena = $this->faena();

        $this->cargar($faena)
            ->assertSessionHas('aviso', fn (string $m): bool => str_contains($m, 'ya está cargado en otro pago'));

        $this->assertNull($faena->refresh()->sireb_envio['pago'] ?? null);
        // Solo queda la copia del pago que sí se cargó.
        $this->assertCount(1, Storage::disk('public')->allFiles('pagos'));
    }

    public function test_vencida_acepta_el_deposito_hecho_hasta_el_vencimiento(): void
    {
        $faena = $this->faenaVencida(venceHaceDias: 2);
        $this->assertSame('vencida', $faena->liquidacionCaida());
        $this->assertTrue($faena->puedeCargarPago());

        $this->cargar($faena, ['fecha_deposito' => now()->subDays(3)->toDateString()])->assertSessionHas('exito');

        // Con el depósito cargado ya no está «caída»: se revisa sola y no se ofrece otra liquidación.
        $faena->refresh();
        app(ConfirmarPagoService::class)->verificar($faena);
        $faena->refresh();
        $this->assertNull($faena->liquidacionCaida());
        $this->assertFalse($faena->puedeRenovarLiquidacion());
        $this->assertSame('revision', ResumenPortal::de($faena)['pago']);
    }

    public function test_vencida_no_acepta_un_deposito_posterior_al_vencimiento(): void
    {
        $faena = $this->faenaVencida(venceHaceDias: 2);

        $this->cargar($faena, ['fecha_deposito' => now()->subDay()->toDateString()])
            ->assertSessionHas('aviso', fn (string $m): bool => str_contains($m, 'Genere una nueva liquidación'));

        $this->assertSame([], $this->pagosCargados);
    }

    public function test_anulada_no_ofrece_cargar(): void
    {
        $faena = $this->faena();
        $this->liquidaciones[$faena->sireb_liquidacion_id]['estado'] = 'anulada';
        app(ConfirmarPagoService::class)->verificar($faena);

        $this->assertFalse($faena->refresh()->puedeCargarPago());
    }

    //  Ayudas

    private function faena(): PermisoFaena
    {
        $carnet = Carnet::query()->where('beneficiario_id', $this->pescador->beneficiario_id)->sole();
        $this->actingAs($this->ventanilla)
            ->post(route('faenas.store'), ['carnet_id' => $carnet->id, ...self::TALONARIO])
            ->assertSessionHasNoErrors();

        return PermisoFaena::query()->latest('id')->firstOrFail();
    }

    /** Una faena cuya liquidación venció hace N días, ya consultada (la ficha lo sabe). */
    private function faenaVencida(int $venceHaceDias): PermisoFaena
    {
        $faena = $this->faena();
        $vence = now()->subDays($venceHaceDias)->setTime(15, 0)->utc()->toIso8601String();
        $this->liquidaciones[$faena->sireb_liquidacion_id]['estado'] = 'vencida';
        $this->liquidaciones[$faena->sireb_liquidacion_id]['fecha_vencimiento'] = $vence;
        $faena->update(['sireb_envio' => [...$faena->sireb_envio, 'respuesta' => [...($faena->sireb_envio['respuesta'] ?? []), 'fecha_vencimiento' => $vence]]]);
        app(ConfirmarPagoService::class)->verificar($faena);

        return $faena->refresh();
    }

    private function cargar(PermisoFaena $faena, array $cambios = []): TestResponse
    {
        return $this->actingAs($this->ventanilla)->post(route('faenas.cargar-pago', $faena), [
            'numero_transaccion' => '884512',
            'banco' => 'Banco Unión',
            'fecha_deposito' => now()->toDateString(),
            'comprobante' => $this->boleta('boleta.jpg'),
            ...$cambios,
        ]);
    }

    private function boleta(string $nombre, string $tipo = 'image/jpeg'): UploadedFile
    {
        return UploadedFile::fake()->create($nombre, 200, $tipo);
    }
}
