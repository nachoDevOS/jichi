<?php

namespace Database\Seeders;

use App\Enums\ConceptoArancel;
use App\Models\ArancelSireb;
use App\Models\ArancelTarifa;
use App\Models\Asociacion;
use Illuminate\Database\Seeder;

/**
 * Los CATÁLOGOS sin los que no se puede emitir nada.
 */
class CatalogoSeeder extends Seeder
{
    /**
     * Los gremios. REVISAR: nombres y siglas reales del registro del SEDAG.
     *
     * @var list<array{nombre: string, sigla: string}>
     */
    private const ASOCIACIONES = [
        ['nombre' => 'Asociación de Pescadores de Trinidad', 'sigla' => 'ASOPESTRI'],
        ['nombre' => 'Asociación de Pescadores del Río Mamoré', 'sigla' => 'APREMA'],
        ['nombre' => 'Asociación de Comercializadores de Pescado del Beni', 'sigla' => 'ACOPEBENI'],
        ['nombre' => 'Asociación de Pescadores de Puerto Almacén', 'sigla' => 'APPA'],
    ];

    /**
     * El servicio de SIREB de cada trámite: ids de test.sireb copiados de Aranceles el
     * 04/12/2026 (los del 13/10 ya no existen). Las tarifas de la escala y de la guía las
     * elige ventanilla; las fijas por código van abajo.
     *
     * @var array<string, string>
     */
    private const ARANCELES = [
        'autorizacion' => 'ad35b8f2-2c43-4186-beca-98c87dc85cf8', // Autorización de pesca
        'carnet' => '01a212bd-56db-7305-8e04-e17c3eca1ca3',       // Carnet
        'faena' => '01a212c0-3c6f-72fd-962d-189078316f2e',        // Certificado de Faena
        'guia' => '01a212c1-4b64-7247-b3a0-63a071f1a833',         // Guía Única de Transporte
    ];

    /**
     * Las tarifas que fija el código (`ConceptoArancel::claves()`): concepto → clave → [id, etiqueta].
     *
     * @var array<string, array<string, array{0: string, 1: string}>>
     */
    private const TARIFAS = [
        'carnet' => [
            'pescador' => ['01a212c1-f4ed-71c4-9618-45f3e2cadbf9', 'Carnet de pescador'],
            'comercializador' => ['01a212c2-93e7-7163-ba44-0cf85e1ae9c4', 'Carnet de comercializador'],
        ],
        'faena' => [
            ConceptoArancel::CLAVE_FAENA => ['01a212c3-b411-72b5-a77b-abbe73691c5c', 'Permiso de faena'],
        ],
    ];

    public function run(): void
    {
        foreach (self::ASOCIACIONES as $fila) {
            // La clave de búsqueda es el nombre porque es lo que tiene índice
            // único: dos asociaciones no pueden llamarse igual.
            Asociacion::firstOrCreate(['nombre' => $fila['nombre']], ['sigla' => $fila['sigla']]);
        }

        // Una fila por trámite; las demás las registra la unidad desde el panel.
        foreach (ConceptoArancel::cases() as $concepto) {
            ArancelSireb::firstOrCreate(['concepto' => $concepto->value], [
                'nombre' => $concepto->etiqueta(),
                'servicio_sireb' => self::ARANCELES[$concepto->value] ?? null,
            ]);
        }

        foreach (self::TARIFAS as $concepto => $tarifas) {
            $arancel = ArancelSireb::de(ConceptoArancel::from($concepto));

            foreach ($tarifas as $clave => [$id, $etiqueta]) {
                ArancelTarifa::firstOrCreate(['arancel_id' => $arancel->id, 'clave' => $clave], ['sireb_tarifa_id' => $id, 'etiqueta' => $etiqueta]);
            }
        }

        $this->command?->warn(
            '  Catálogos sembrados con valores de PLANTILLA. Reemplazar por los de la resolución '
            .'antes de emitir carnets: database/seeders/CatalogoSeeder.php',
        );
    }
}
