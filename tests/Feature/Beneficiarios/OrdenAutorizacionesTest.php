<?php

namespace Tests\Feature\Beneficiarios;

use App\Support\ExpedienteBeneficiario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PescadorDePrueba;
use Tests\TestCase;

/**
 * Varias autorizaciones pedidas el MISMO día (`fecha_solicitud` es un día) salían en el orden
 * que eligiera el motor, y la ficha marcaba «Actual» una revocada (03/12/2026).
 */
class OrdenAutorizacionesTest extends TestCase
{
    use PescadorDePrueba, RefreshDatabase;

    public function test_las_del_mismo_dia_van_de_la_mas_nueva_a_la_mas_vieja(): void
    {
        $persona = $this->beneficiarioConCuenta()->beneficiario;
        $primera = $this->autorizacionDe($persona, 'revocado');
        $segunda = $this->autorizacionDe($persona, 'revocado');
        $tercera = $this->autorizacionDe($persona);

        $this->assertSame(
            [$tercera->id, $segunda->id, $primera->id],
            ExpedienteBeneficiario::aprovechamientos($persona)->modelKeys(),
        );
    }
}
