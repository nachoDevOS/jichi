<?php

namespace App\Support;

use App\Models\Departamento;
use App\Models\Localidad;
use App\Models\Municipio;
use App\Models\Provincia;
use Illuminate\Validation\Validator;

/**
 * Departamento → provincia → municipio → localidad, de Territorio. La usan el domicilio del
 * beneficiario (04/12/2026) y el origen y destino de la guía (05/12/2026): las listas del formulario, la
 * validación de que cada nivel sea del de arriba y los nombres que se congelan. Ver docs/MER.md.
 */
final class CadenaTerritorial
{
    /** Los niveles debajo del departamento: modelo, su FK al padre, cómo se nombra y su padre. */
    private const NIVELES = [
        'provincia' => [Provincia::class, 'departamento_id', 'la provincia', 'del departamento elegido'],
        'municipio' => [Municipio::class, 'provincia_id', 'el municipio', 'de la provincia elegida'],
        'localidad' => [Localidad::class, 'municipio_id', 'la localidad', 'del municipio elegido'],
    ];

    /**
     * Las cuatro listas para un formulario: las activas, más las que el registro ya tenía aunque
     * estén inactivas (si no, el selector las pierde).
     *
     * @param  array{provincia?: list<int|null>, municipio?: list<int|null>, localidad?: list<int|null>}  $actuales
     * @return array<string, mixed>
     */
    public static function opciones(array $actuales = []): array
    {
        $lista = function (string $nivel) use ($actuales): array {
            [$modelo, $fk] = self::NIVELES[$nivel];
            $suyos = array_filter($actuales[$nivel] ?? []);
            $inactiva = str_starts_with(self::NIVELES[$nivel][2], 'la ') ? 'inactiva' : 'inactivo';

            return $modelo::query()
                ->where(fn ($q) => $q->where('activo', true)->orWhereIn('id', $suyos))
                ->orderBy('nombre')
                ->get(['id', $fk, 'nombre', 'activo'])
                ->map(fn ($f): array => ['value' => $f->id, 'label' => $f->nombre.($f->activo ? '' : " ({$inactiva})"), 'padre' => $f->{$fk}])
                ->all();
        };

        return [
            'departamentos' => Departamento::query()->orderBy('nombre')->get(['id', 'nombre'])
                ->map(fn (Departamento $d): array => ['value' => $d->id, 'label' => $d->nombre])->all(),
            'provincias' => $lista('provincia'),
            'municipios' => $lista('municipio'),
            'localidades' => $lista('localidad'),
            // Se atiende en el Beni: los formularios arrancan con él elegido.
            'por_defecto' => Departamento::query()->where('codigo', 'BN')->value('id'),
        ];
    }

    /**
     * Que cada nivel sea del de arriba, activo, y obligatorio si su padre tiene de dónde elegir
     * (un departamento sin provincias cargadas se queda en el departamento).
     *
     * @param  array<string, mixed>  $datos  Lo que llegó, con los ids ya en entero.
     * @param  array{departamento: string, provincia: string, municipio: string, localidad: string}  $campos  El campo de cada nivel.
     * @param  string  $de  Lo que va después del nivel en el mensaje: « de origen».
     * @param  array<string, int|null>  $actuales  Los ids que el registro ya tenía: un inactivo propio se conserva.
     */
    public static function validar(Validator $v, array $datos, array $campos, string $de = '', array $actuales = []): void
    {
        $padreCampo = $campos['departamento'];

        foreach (self::NIVELES as $nivel => [$modelo, $fkPadre, $nombre, $delPadre]) {
            $campo = $campos[$nivel];
            $padreId = $datos[$padreCampo] ?? null;
            $id = $datos[$campo] ?? null;
            $padreCampo = $campo;
            $otra = str_starts_with($nombre, 'la ') ? ['inactiva', 'otra'] : ['inactivo', 'otro'];

            if ($id === null) {
                if ($padreId !== null && $modelo::query()->where($fkPadre, $padreId)->activos()->exists()) {
                    $v->errors()->add($campo, "Elija {$nombre}{$de}.");
                }

                continue;
            }

            $fila = $modelo::query()->find($id);

            if ($fila === null || (int) $fila->{$fkPadre} !== $padreId) {
                $v->errors()->add($campo, ucfirst("{$nombre}{$de} no es {$delPadre}."));
            } elseif (! $fila->activo && ($actuales[$nivel] ?? null) !== $id) {
                $v->errors()->add($campo, ucfirst("{$nombre}{$de} está {$otra[0]}: elija {$otra[1]}."));
            }
        }
    }

    /**
     * Los nombres de los cuatro ids, para copiarlos en un papel: null el nivel que no vino.
     *
     * @return array{departamento: ?string, provincia: ?string, municipio: ?string, localidad: ?string}
     */
    public static function nombres(?int $departamento, ?int $provincia, ?int $municipio, ?int $localidad): array
    {
        $nombre = fn (string $modelo, ?int $id): ?string => $id === null ? null : $modelo::query()->withoutGlobalScopes()->whereKey($id)->value('nombre');

        return [
            'departamento' => $nombre(Departamento::class, $departamento),
            'provincia' => $nombre(Provincia::class, $provincia),
            'municipio' => $nombre(Municipio::class, $municipio),
            'localidad' => $nombre(Localidad::class, $localidad),
        ];
    }
}
