<?php

namespace App\Enums;

use App\Models\Departamento;
use App\Models\Localidad;
use App\Models\Municipio;
use App\Models\Provincia;
use Illuminate\Database\Eloquent\Model;

/**
 * Los tres catálogos de Territorio que se editan en el panel (04/12/2026). Uno solo describe
 * a todos: el controlador, el request y las dos pantallas son los mismos para los tres.
 */
enum CatalogoTerritorial: string
{
    case Provincias = 'provincias';
    case Municipios = 'municipios';
    case Localidades = 'localidades';

    /** @return class-string<Model> */
    public function modelo(): string
    {
        return match ($this) {
            self::Provincias => Provincia::class,
            self::Municipios => Municipio::class,
            self::Localidades => Localidad::class,
        };
    }

    public function titulo(): string
    {
        return match ($this) {
            self::Provincias => 'Provincias',
            self::Municipios => 'Municipios',
            self::Localidades => 'Localidades',
        };
    }

    public function singular(): string
    {
        return match ($this) {
            self::Provincias => 'provincia',
            self::Municipios => 'municipio',
            self::Localidades => 'localidad',
        };
    }

    /** «registrada» / «registrado»: municipio es el único masculino. */
    public function participio(string $raiz): string
    {
        return $raiz.($this === self::Municipios ? 'o' : 'a');
    }

    public function descripcion(): string
    {
        return match ($this) {
            self::Provincias => 'Las provincias de cada departamento, con su código del INE.',
            self::Municipios => 'Los municipios de cada provincia, con su código del INE.',
            self::Localidades => 'Los asientos electorales del OEP de cada municipio.',
        };
    }

    /**
     * De quién cuelga: siempre obligatorio.
     *
     * @return array{campo: string, relacion: string, etiqueta: string, modelo: class-string<Model>}
     */
    public function padre(): array
    {
        return match ($this) {
            self::Provincias => ['campo' => 'departamento_id', 'relacion' => 'departamento', 'etiqueta' => 'Departamento', 'modelo' => Departamento::class],
            self::Municipios => ['campo' => 'provincia_id', 'relacion' => 'provincia', 'etiqueta' => 'Provincia', 'modelo' => Provincia::class],
            self::Localidades => ['campo' => 'municipio_id', 'relacion' => 'municipio', 'etiqueta' => 'Municipio', 'modelo' => Municipio::class],
        };
    }

    /**
     * Lo que cuelga de él. Con alguno vivo no se elimina: se desactiva. Null = nada.
     *
     * @return array{relacion: string, etiqueta: string}|null
     */
    public function hijos(): ?array
    {
        return match ($this) {
            self::Provincias => ['relacion' => 'municipios', 'etiqueta' => 'municipio(s)'],
            self::Municipios => ['relacion' => 'localidades', 'etiqueta' => 'localidad(es)'],
            self::Localidades => null,
        };
    }

    /**
     * Los campos propios, sin el padre ni `activo`. Los códigos son TEXTO tal cual: «0801» no es 801.
     *
     * @return list<array{campo: string, etiqueta: string, max: int, obligatorio: bool, unico: bool, ayuda: string|null}>
     */
    public function campos(): array
    {
        $codigo = fn (int $largo, string $ejemplo): array => [
            'campo' => 'codigo', 'etiqueta' => 'Código', 'max' => $largo, 'obligatorio' => true, 'unico' => true,
            'ayuda' => "Tal cual, con los ceros adelante: {$ejemplo}.",
        ];
        $nombre = fn (int $largo): array => [
            'campo' => 'nombre', 'etiqueta' => 'Nombre', 'max' => $largo, 'obligatorio' => true, 'unico' => false,
            'ayuda' => null,
        ];

        return match ($this) {
            self::Provincias => [$codigo(4, '0801'), $nombre(80)],
            self::Municipios => [$codigo(6, '080101'), $nombre(80)],
            self::Localidades => [
                $codigo(8, '08010101'),
                ['campo' => 'codigo_oep', 'etiqueta' => 'Código OEP', 'max' => 7, 'obligatorio' => false, 'unico' => true, 'ayuda' => 'El del OEP, 7 dígitos: 8010101.'],
                $nombre(100),
            ],
        };
    }

    /** La tabla, para las reglas `unique` y `exists`. */
    public function tabla(): string
    {
        return (new ($this->modelo()))->getTable();
    }
}
