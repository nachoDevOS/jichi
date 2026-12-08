<?php

namespace Database\Seeders;

use App\Models\Beneficiario;
use App\Models\Departamento;
use App\Models\Localidad;
use Illuminate\Database\Seeder;

/**
 * Los cinco beneficiarios de prueba, uno por caso: nombre largo, mínimo, casada, de otro
 * municipio. Corre fuera de producción o con PESCADOR_DATOS_DE_PRUEBA (DatabaseSeeder).
 */
class BeneficiarioSeeder extends Seeder
{
    public function run(): void
    {
        /*
         * updateOrCreate y no create: volver a correr el seeder sobre una base
         * ya sembrada no debe reventar contra el índice único de `ci`.
         */
        self::guardar('1234567', [
            'complemento' => null,
            'departamento_id' => Departamento::where('codigo', 'BN')->value('id'),
            'primerNombre' => 'Juan',
            'segundoNombre' => 'Carlos',
            'apellidoPaterno' => 'Antezana',
            'apellidoMaterno' => 'Chávez',
            'apellidoCasado' => null,
            'fechaNacimiento' => '1985-04-12',
            'genero' => 'masculino',
            'nacionalidad' => 'Boliviana',
            'direccion' => 'Barrio Pompeya, calle Muiba s/n',
            ...self::domicilio('08010101'),
            'telefono' => '71234567',
            'email' => 'juan.antezana@example.test',
        ]);

        // El nombre más largo posible: cinco partes, con el «de» del apellido de
        // casada. Es el que hace trabajar al encogido de texto del carnet.
        self::guardar('2345678', [
            'complemento' => '1A',
            'departamento_id' => Departamento::where('codigo', 'BN')->value('id'),
            'primerNombre' => 'María',
            'segundoNombre' => 'Esther',
            'apellidoPaterno' => 'Justiniano',
            'apellidoMaterno' => 'Melgar',
            'apellidoCasado' => 'Áñez',
            'fechaNacimiento' => '1990-11-03',
            'genero' => 'femenino',
            'nacionalidad' => 'Boliviana',
            'direccion' => 'Av. Cipriano Barace #430',
            ...self::domicilio('08010101'),
            'telefono' => '69871234',
            'email' => 'maria.justiniano@example.test',
        ]);

        // El caso mínimo: sin segundo nombre ni apellido materno.
        self::guardar('3456789', [
            'complemento' => null,
            'departamento_id' => Departamento::where('codigo', 'LP')->value('id'),
            'primerNombre' => 'Pedro',
            'segundoNombre' => null,
            'apellidoPaterno' => 'Noza',
            'apellidoMaterno' => null,
            'apellidoCasado' => null,
            'fechaNacimiento' => '1978-01-27',
            'genero' => 'masculino',
            'nacionalidad' => 'Boliviana',
            'direccion' => 'Puerto Almacén',
            ...self::domicilio('08010104'),
            'telefono' => '70011223',
            'email' => null,
        ]);

        // Del norte: casada, en Riberalta, con correo.
        self::guardar('4567890', [
            'complemento' => null,
            'departamento_id' => Departamento::where('codigo', 'BN')->value('id'),
            'primerNombre' => 'Rosa',
            'segundoNombre' => 'Elena',
            'apellidoPaterno' => 'Cuéllar',
            'apellidoMaterno' => 'Roca',
            'apellidoCasado' => 'Vaca',
            'fechaNacimiento' => '1983-06-21',
            'genero' => 'femenino',
            'nacionalidad' => 'Boliviana',
            'direccion' => 'Barrio Primero de Mayo, calle Beni #45',
            ...self::domicilio('08020101'),
            'telefono' => '72845190',
            'email' => 'rosa.cuellar@example.test',
        ]);

        // De San Borja, sin correo.
        self::guardar('5678901', [
            'complemento' => null,
            'departamento_id' => Departamento::where('codigo', 'BN')->value('id'),
            'primerNombre' => 'Luis',
            'segundoNombre' => 'Fernando',
            'apellidoPaterno' => 'Mamani',
            'apellidoMaterno' => 'Tito',
            'apellidoCasado' => null,
            'fechaNacimiento' => '1995-09-14',
            'genero' => 'masculino',
            'nacionalidad' => 'Boliviana',
            'direccion' => 'Zona Central, calle Bolívar s/n',
            ...self::domicilio('08030201'),
            'telefono' => '67390214',
            'email' => null,
        ]);
    }

    /**
     * DatabaseSeeder corre sin eventos: el `saving` que pasa el nombre a mayúscula no se
     * dispara, así que se hace acá.
     *
     * @param  array<string, mixed>  $datos
     */
    private static function guardar(string $ci, array $datos): void
    {
        foreach (Beneficiario::PARTES_NOMBRE as $parte) {
            if (filled($datos[$parte] ?? null)) {
                $datos[$parte] = mb_strtoupper($datos[$parte], 'UTF-8');
            }
        }

        Beneficiario::updateOrCreate(['ci' => $ci], $datos);
    }

    /**
     * Departamento, provincia, municipio y localidad, subiendo desde el código de la localidad.
     *
     * @return array<string, int|null>
     */
    private static function domicilio(string $codigoLocalidad): array
    {
        $localidad = Localidad::query()->with('municipio.provincia')->where('codigo', $codigoLocalidad)->first();

        return [
            'domicilio_departamento_id' => $localidad?->municipio->provincia->departamento_id ?? Departamento::where('codigo', 'BN')->value('id'),
            'provincia_id' => $localidad?->municipio->provincia_id,
            'municipio_id' => $localidad?->municipio_id,
            'localidad_id' => $localidad?->id,
        ];
    }
}
