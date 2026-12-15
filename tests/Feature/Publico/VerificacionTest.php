<?php

namespace Tests\Feature\Publico;

use App\Enums\OrigenTramite;
use App\Models\AprovechamientoPesq;
use App\Models\Beneficiario;
use App\Models\TipoEmbarcacion;
use App\Support\QrVerificacion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Verificación de los QR con liquidación y de las dos formas ya impresas. */
class VerificacionTest extends TestCase
{
    use RefreshDatabase;

    private AprovechamientoPesq $autorizacion;

    protected function setUp(): void
    {
        parent::setUp();
        config(['inertia.ssr.enabled' => false, 'app.url' => 'https://jichi.beni.gob.bo']);
        $this->withoutVite();

        $persona = Beneficiario::factory()->create();
        $this->autorizacion = AprovechamientoPesq::query()->create([
            'origen_tramite' => OrigenTramite::Ventanilla,
            'beneficiario_id' => $persona->id, 'nro' => 1, 'escala' => '801 kg hasta 1000 kg',
            'volumen_total_kg' => 1000, 'kilos_disponibles' => 1000, 'monto' => 660, 'tipo_embarcacion_id' => TipoEmbarcacion::query()->firstOrCreate(['nombre' => 'Canoa'])->id, 'tipo_embarcacion' => 'Canoa',
            'estado' => 'aprobado', 'fecha_solicitud' => now()->toDateString(), 'fecha_emision' => now()->toDateString(),
            'fecha_vencimiento' => now()->endOfYear()->toDateString(),
        ]);
        $this->autorizacion->asignarCodigo();
    }

    public function test_la_url_normaliza_la_liquidacion_y_conserva_el_dominio_configurado(): void
    {
        config(['app.url' => 'https://pescador.beni.gob.bo/']);
        $codigo = 'K7MPXR2TQ9WCNH4D';

        $this->assertSame("https://pescador.beni.gob.bo/verificar?code={$codigo}", QrVerificacion::url($codigo));
        $this->assertSame("https://pescador.beni.gob.bo/{$codigo}/verificar?code=7ZQKP4M29AX", QrVerificacion::url('K7MP-XR2T-Q9WC-NH4D', '7zqk-p4m2-9ax'));
    }

    public function test_el_lector_extrae_el_tramite_de_las_tres_formas_del_qr(): void
    {
        $dominio = 'https://pescador.beni.gob.bo';
        $codigo = 'K7MPXR2TQ9WCNH4D';

        foreach (["{$dominio}/{$codigo}/verificar?code=7ZQKP4M29AX", "{$dominio}/verificar?code={$codigo}", "{$dominio}/verificar/{$codigo}"] as $url) {
            $this->assertSame($codigo, AprovechamientoPesq::codigoDeTermino($url));
        }
    }

    public function test_el_qr_sin_liquidacion_conserva_el_formato_anterior(): void
    {
        $codigo = $this->autorizacion->refresh()->codigo->codigo;
        $datos = QrVerificacion::de($this->autorizacion);

        $this->assertSame("https://jichi.beni.gob.bo/verificar?code={$codigo}", $datos['url']);
        $this->assertNull($datos['liquidacion']);
        $this->get("/verificar?code={$codigo}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->where('encontrado', true)->has('documento.renglones', 1));
    }

    public function test_verifica_la_liquidacion_y_la_muestra_como_llego_de_sireb(): void
    {
        $this->autorizacion->update(['sireb_codigo_publico' => '7ZQK-P4M2-9AX']);
        $codigo = $this->autorizacion->codigo->codigo;
        $datos = QrVerificacion::de($this->autorizacion);

        $this->assertSame("https://jichi.beni.gob.bo/{$codigo}/verificar?code=7ZQKP4M29AX", $datos['url']);
        $this->assertSame('7ZQK-P4M2-9AX', $datos['liquidacion']);
        $this->get($datos['url'])->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('publico/verificar')->where('encontrado', true)->where('codigo', $codigo)
            ->where('documento.renglones.1.etiqueta', 'Liquidación SIREB')
            ->where('documento.renglones.1.valor', '7ZQK-P4M2-9AX'));
    }

    public function test_la_liquidacion_ajena_responde_como_un_codigo_inexistente(): void
    {
        $this->autorizacion->update(['sireb_codigo_publico' => '7ZQK-P4M2-9AX']);

        foreach ([$this->autorizacion->codigo->codigo, 'AAAABBBBCCCCDDDD'] as $codigo) {
            $this->get("/{$codigo}/verificar?code=0123456789A")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
                ->component('publico/verificar')->where('encontrado', false)
                ->where('codigo', $codigo)->where('documento', null));
        }
    }

    public function test_no_acepta_una_liquidacion_para_un_documento_sin_ella(): void
    {
        $codigo = $this->autorizacion->codigo->codigo;

        $this->get("/{$codigo}/verificar?code=7ZQKP4M29AX")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->where('encontrado', false)->where('documento', null));
    }

    public function test_la_ruta_nueva_admite_minusculas_y_guiones_en_la_liquidacion(): void
    {
        $codigo = $this->autorizacion->codigo->codigo;
        $this->autorizacion->update(['sireb_codigo_publico' => '7ZQK-P4M2-9AX']);

        foreach (['7zqkp4m29ax', '7zqk-p4m2-9ax'] as $liquidacion) {
            $this->get("/{$codigo}/verificar?code={$liquidacion}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
                ->where('encontrado', true)->where('documento.renglones.1.valor', '7ZQK-P4M2-9AX'));
        }
    }

    public function test_la_ruta_nueva_exige_la_liquidacion_aunque_el_tramite_exista(): void
    {
        $codigo = $this->autorizacion->codigo->codigo;
        $this->autorizacion->update(['sireb_codigo_publico' => '7ZQK-P4M2-9AX']);

        foreach (['', '?code=', '?code[]=7ZQKP4M29AX', '?code=7ZQK.P4M29AX'] as $consulta) {
            $this->get("/{$codigo}/verificar{$consulta}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
                ->where('codigo', $codigo)->where('encontrado', false)->where('documento', null));
        }
    }

    public function test_rechaza_liquidaciones_mal_formadas_aunque_coincidan_con_lo_guardado(): void
    {
        $codigo = $this->autorizacion->codigo->codigo;

        foreach (['7ZQKP4M29A', '7ZQKP4M29AXX', '7ZQKP4M29A!'] as $liquidacion) {
            $this->autorizacion->update(['sireb_codigo_publico' => $liquidacion]);
            $this->get("/{$codigo}/verificar?code={$liquidacion}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
                ->where('encontrado', false)->where('documento', null));
        }
    }

    public function test_la_liquidacion_sola_no_da_acceso_al_acta_publica(): void
    {
        $this->autorizacion->update(['sireb_codigo_publico' => '7ZQK-P4M2-9AX']);

        foreach (['/verificar?code=7ZQKP4M29AX', '/verificar/7ZQK-P4M2-9AX'] as $url) {
            $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
                ->where('encontrado', false)->where('documento', null));
        }
    }

    public function test_la_ruta_nueva_solo_admite_el_tramite_de_16_y_respeta_el_portal(): void
    {
        foreach (['mi-cuenta', 'panel', 'ABCDEF', '7ZQKP4M29AX', 'K7MPXR2TQ9WCNH4', 'K7MPXR2TQ9WCNH4DD', 'k7mpxr2tq9wcnh4d', 'K7MP-XR2T-Q9WC-NH4D'] as $prefijo) {
            $this->get("/{$prefijo}/verificar")->assertNotFound();
        }
    }

    public function test_el_recibo_verifica_su_propio_codigo_con_la_liquidacion_del_documento_pagado(): void
    {
        $this->autorizacion->update(['sireb_codigo_publico' => '7ZQK-P4M2-9AX']);
        $recibo = $this->autorizacion->recibo()->create([
            'beneficiario_id' => $this->autorizacion->beneficiario_id, 'numero_recibo' => '000001',
            'concepto' => 'Autorización de pesca', 'monto_total' => 660, 'numero_boleta' => 'SIM-1',
            'entidad_bancaria' => 'Banco', 'fecha_pago' => today(),
        ]);
        $codigo = $recibo->asignarCodigo()->codigo;
        $datos = QrVerificacion::de($recibo);

        $this->assertSame("https://jichi.beni.gob.bo/{$codigo}/verificar?code=7ZQKP4M29AX", $datos['url']);
        $this->assertSame('7ZQK-P4M2-9AX', $datos['liquidacion']);
        $this->get($datos['url'])->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->where('documento.tipo', 'recibo')
            ->where('documento.renglones.3.etiqueta', 'Liquidación SIREB')
            ->where('documento.renglones.3.valor', '7ZQK-P4M2-9AX'));
    }

    public function test_las_dos_formas_ya_impresas_siguen_funcionando_aunque_haya_liquidacion(): void
    {
        $this->autorizacion->update(['sireb_codigo_publico' => '7ZQK-P4M2-9AX']);
        $plano = $this->autorizacion->refresh()->codigo->codigo;
        $legible = $this->autorizacion->codigo_legible;

        foreach (["/verificar?code={$plano}", "/verificar?code={$legible}", "/verificar/{$plano}", "/verificar/{$legible}"] as $url) {
            $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
                ->where('encontrado', true)
                ->where('documento.renglones.1.valor', '7ZQK-P4M2-9AX')
                ->where('codigo', $plano));
        }
    }

    public function test_sin_codigo_es_el_formulario_y_uno_inventado_no_se_encuentra(): void
    {
        $this->get('/verificar')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('encontrado', null));
        $this->get('/verificar?code=AAAABBBBCCCCDDDD')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('encontrado', false));
    }

    public function test_el_formulario_acepta_la_url_pegada_y_busca_por_tramite(): void
    {
        $plano = $this->autorizacion->refresh()->codigo->codigo;

        foreach (["/verificar?code={$plano}", "/{$plano}/verificar?code=7ZQKP4M29AX"] as $ruta) {
            $this->post('/verificar', ['codigo' => 'https://jichi.beni.gob.bo'.$ruta])
                ->assertRedirect("/verificar?code={$plano}");
        }
    }
}
