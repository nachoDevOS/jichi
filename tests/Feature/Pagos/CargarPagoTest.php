<?php

namespace Tests\Feature\Pagos;

use App\Enums\RolSistema;
use App\Models\Carnet;
use App\Models\PermisoFaena;
use App\Models\User;
use App\Services\ConfirmarPagoService;
use App\Sireb\SirebService;
use App\Support\ApiApp\ResumenPortal;
use Database\Seeders\RolPermisoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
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

    private const AVISO_BANCO = 'No se cargó el pago: ese banco ya no está habilitado en Recaudaciones. Elija otro de la lista.';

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
        $this->assertSame(self::BANCO_UNION, $this->pagosCargados[0]['entidad_bancaria_id']);
        $this->assertArrayNotHasKey('entidad_bancaria', $this->pagosCargados[0]);
        Http::assertSent(fn (Request $pedido) => $pedido->method() === 'GET'
            && str_ends_with($pedido->url(), '/api/v1/entidades-bancarias/'.self::BANCO_UNION));

        $faena->refresh();
        $this->assertSame('pendiente', $faena->sireb_envio['pago']['estado']);
        $this->assertSame('Banco Unión', $faena->sireb_envio['pago']['entidad_bancaria']);
        $this->assertSame(self::BANCO_UNION, $faena->sireb_envio['pago']['entidad_bancaria_id']);
        Storage::disk('public')->assertExists($faena->sireb_envio['comprobante']);
    }

    public function test_otro_manda_solo_el_nombre_sin_consultar_el_banco(): void
    {
        $faena = $this->faena();
        $this->bancosSireb = null;

        $this->cargar($faena, ['entidad_bancaria_id' => null, 'banco' => '  Cooperativa del Beni  '])
            ->assertSessionHas('exito');

        Http::assertNotSent(fn (Request $pedido) => str_contains($pedido->url(), '/entidades-bancarias'));
        $this->assertSame('Cooperativa del Beni', $this->pagosCargados[0]['entidad_bancaria']);
        $this->assertArrayNotHasKey('entidad_bancaria_id', $this->pagosCargados[0]);
        $this->confirmarPagoEnSireb($faena->sireb_liquidacion_id);
        app(ConfirmarPagoService::class)->verificar($faena);
        $recibo = $faena->refresh()->recibo;
        $this->assertSame('Cooperativa del Beni', $recibo->entidad_bancaria);
        $this->assertNull($recibo->entidad_bancaria_id);
    }

    public function test_con_id_se_ignora_el_texto_aunque_supere_el_tope(): void
    {
        $this->cargar($this->faena(), ['entidad_bancaria_id' => self::BANCO_GANADERO, 'banco' => str_repeat('x', 101)])
            ->assertSessionHas('exito');

        $this->assertSame(self::BANCO_GANADERO, $this->pagosCargados[0]['entidad_bancaria_id']);
        $this->assertArrayNotHasKey('entidad_bancaria', $this->pagosCargados[0]);
    }

    public function test_sin_banco_o_con_datos_invalidos_no_se_consulta_sireb(): void
    {
        $faena = $this->faena();
        $antes = Http::recorded()->count();
        $mensaje = 'Elija el banco de la lista o escriba el nombre en "Otro".';

        $this->cargar($faena, ['entidad_bancaria_id' => null])->assertSessionHasErrors(['banco' => $mensaje]);
        $this->cargar($faena, ['entidad_bancaria_id' => '', 'banco' => '   '])->assertSessionHasErrors(['banco' => $mensaje]);
        $this->cargar($faena, ['entidad_bancaria_id' => null, 'banco' => str_repeat('x', 101)])->assertSessionHasErrors('banco');
        $this->cargar($faena, ['entidad_bancaria_id' => 'invalido'])->assertSessionHasErrors('entidad_bancaria_id');

        Http::assertSentCount($antes);
    }

    public function test_banco_inactivo_frena_antes_de_subir_el_comprobante(): void
    {
        $this->cargar($this->faena(), ['entidad_bancaria_id' => self::BANCO_INACTIVO])
            ->assertSessionHas('aviso', self::AVISO_BANCO);

        $this->assertSame([], $this->pagosCargados);
        $this->assertSame([], Storage::disk('public')->allFiles('pagos'));
    }

    public function test_banco_no_encontrado_frena_antes_de_subir_el_comprobante(): void
    {
        $this->cargar($this->faena(), ['entidad_bancaria_id' => '01a0f40b-0000-7000-8000-00000000b099'])
            ->assertSessionHas('aviso', self::AVISO_BANCO);

        $this->assertSame([], $this->pagosCargados);
        $this->assertSame([], Storage::disk('public')->allFiles('pagos'));
    }

    public function test_si_no_responde_la_consulta_del_banco_no_se_carga_el_pago(): void
    {
        $this->bancosSireb = null;
        $this->cargar($this->faena())->assertSessionHas('aviso',
            'No se cargó el pago: Recaudaciones no responde en este momento. Espere unos minutos y vuelva a intentarlo.');

        $this->assertSame([], $this->pagosCargados);
        $this->assertSame([], Storage::disk('public')->allFiles('pagos'));
    }

    public function test_si_el_banco_se_inactiva_al_enviar_el_422_avisa_y_se_borra_la_copia(): void
    {
        $faena = $this->faena();
        $this->inactivarBancoTrasConsulta = true;

        $this->cargar($faena)->assertSessionHas('aviso', self::AVISO_BANCO);

        $this->assertCount(1, $this->pagosCargados);
        $this->assertSame([], Storage::disk('public')->allFiles('pagos'));
        $this->assertNull($faena->refresh()->sireb_envio['pago'] ?? null);
    }

    public function test_el_recibo_copia_el_nombre_y_el_id_del_pago_confirmado_en_sireb(): void
    {
        $faena = $this->faena();
        $this->cargar($faena)->assertSessionHas('exito');

        // Tesorería corrigió el banco antes de confirmar el pago.
        $id = $faena->sireb_liquidacion_id;
        $this->confirmarPagoEnSireb($id, banco: 'Banco Ganadero');
        $this->liquidaciones[$id]['pago']['entidad_bancaria_id'] = self::BANCO_GANADERO;
        app(ConfirmarPagoService::class)->verificar($faena);

        $recibo = $faena->refresh()->recibo;
        $this->assertSame('Banco Ganadero', $recibo->entidad_bancaria);
        $this->assertSame(self::BANCO_GANADERO, $recibo->entidad_bancaria_id);
    }

    public function test_el_recibo_de_un_pago_qr_queda_sin_id_de_banco(): void
    {
        $faena = $this->faena();
        $id = $faena->sireb_liquidacion_id;
        $sireb = app(SirebService::class);
        $qr = $sireb->qrDePago($id);
        $sireb->simularPagoQr($id, $qr['transaccion_id']);
        app(ConfirmarPagoService::class)->verificar($faena);

        $recibo = $faena->refresh()->recibo;
        $this->assertSame('Pago por QR de prueba', $recibo->entidad_bancaria);
        $this->assertNull($recibo->entidad_bancaria_id);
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

        Http::assertNotSent(fn (Request $pedido) => str_contains($pedido->url(), '/entidades-bancarias'));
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
        $datos = [
            'numero_transaccion' => '884512',
            'entidad_bancaria_id' => self::BANCO_UNION,
            'fecha_deposito' => now()->toDateString(),
            'comprobante' => $this->boleta('boleta.jpg'),
            ...$cambios,
        ];

        return $this->actingAs($this->ventanilla)->post(route('faenas.cargar-pago', $faena),
            array_filter($datos, fn ($valor) => $valor !== null));
    }

    private function boleta(string $nombre, string $tipo = 'image/jpeg'): UploadedFile
    {
        return UploadedFile::fake()->create($nombre, 200, $tipo);
    }
}
