<?php

namespace App\Http\Requests\Panel;

use App\Enums\CondicionProducto;
use App\Enums\MedioTransporte;
use App\Enums\TipoTransporte;
use App\Models\GuiaMovimiento;
use App\Support\CadenaTerritorial;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Reglas para emitir una guía de movimiento — los bloques A a D del papel.
 */
class EmitirGuiaRequest extends FormRequest
{
    /** El permiso ya lo revisa el middleware de la ruta. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'carnet_id' => ['required', 'integer', Rule::exists('carnets', 'id')],
            ...$this->reglasDelPapel(),
        ];
    }

    /**
     * Todo menos el carnet: lo comparte con la corrección del borrador, que no
     * deja cambiar de titular.
     *
     * @return array<string, mixed>
     */
    protected function reglasDelPapel(): array
    {
        return [
            // Bloque B: departamento → provincia → municipio → localidad de Territorio y el lugar
            // (05/12/2026). Que cada nivel sea del de arriba lo revisa after().
            ...$this->reglasDeUbicacion('origen'),
            ...$this->reglasDeUbicacion('destino'),

            // Bloque C: obligatorio desde el 23/10/2026 (decisión del responsable).

            'medio_transporte' => ['required', Rule::enum(MedioTransporte::class)],
            'tipo_transporte' => ['required', Rule::enum(TipoTransporte::class)],
            'transporte_nombre' => ['required', 'string', 'max:150'],
            'transporte_placa' => ['required', 'string', 'max:50'],
            'transporte_capacidad_kg' => ['required', 'numeric', 'gt:0', 'max:9999999999', 'decimal:0,2'],

            /*
             * La marca que vale plata: con ella el arancel se cobra al 50%.
             */
            'es_piscicultura' => ['required', 'boolean'],

            // De qué autorización sale el pescado. Si está aprobada, en fecha y le
            // alcanzan los kilos lo decide el servicio, con la fila bloqueada.
            'aprovechamiento_id' => [
                Rule::requiredIf(fn (): bool => ! $this->boolean('es_piscicultura')),
                Rule::prohibitedIf(fn (): bool => $this->boolean('es_piscicultura')),
                'nullable', 'integer',
                Rule::exists('aprovechamientos_pesq', 'id')->whereNull('deleted_at'),
            ],

            'observaciones' => ['nullable', 'string', 'max:1000'],

            /*
             *  El cuadro D. Al menos un renglón: una guía sin especies no
             *  ampara nada y solo gastaría una hoja del talonario.
             */
            'detalles' => ['required', 'array', 'min:1', 'max:20'],
            // Nombre y precio NO vienen del formulario: los copia el servicio del
            // catálogo. Que esté activo lo decide EmitirGuiaService.
            // El producto es una tarifa de SIREB: si se puede cobrar lo decide el servicio.
            'detalles.*.tarifa_sireb' => ['required', 'uuid'],
            'detalles.*.condicion' => ['required', Rule::enum(CondicionProducto::class)],
            'detalles.*.cantidad_kg' => ['required', 'numeric', 'gt:0', 'max:9999999999', 'decimal:0,2'],
        ];
    }

    /**
     * Un extremo del viaje. Provincia, municipio y localidad son obligatorios donde Territorio
     * los tiene (el Beni): lo decide after(), porque depende del departamento elegido.
     *
     * @return array<string, mixed>
     */
    protected function reglasDeUbicacion(string $extremo): array
    {
        return [
            "{$extremo}_departamento_id" => ['required', 'integer', Rule::exists('departamentos', 'id')],
            "{$extremo}_provincia_id" => ['nullable', 'integer', Rule::exists('provincias', 'id')->whereNull('deleted_at')],
            "{$extremo}_municipio_id" => ['nullable', 'integer', Rule::exists('municipios', 'id')->whereNull('deleted_at')],
            "{$extremo}_localidad_id" => ['nullable', 'integer', Rule::exists('localidades', 'id')->whereNull('deleted_at')],
            $extremo => ['required', 'string', 'max:160'],
        ];
    }

    /** Cada nivel del de arriba, como en el domicilio del beneficiario. Al corregir, el inactivo propio se conserva. */
    public function after(): array
    {
        return [function (Validator $v): void {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            $guia = $this->route('guia');

            foreach (['origen', 'destino'] as $e) {
                CadenaTerritorial::validar($v, $this->all(), [
                    'departamento' => "{$e}_departamento_id", 'provincia' => "{$e}_provincia_id",
                    'municipio' => "{$e}_municipio_id", 'localidad' => "{$e}_localidad_id",
                ], " de {$e}", $guia instanceof GuiaMovimiento ? [
                    'provincia' => $guia->{"{$e}_provincia_id"}, 'municipio' => $guia->{"{$e}_municipio_id"}, 'localidad' => $guia->{"{$e}_localidad_id"},
                ] : []);
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'carnet_id.required' => 'Elija el carnet del comercializador.',
            'carnet_id.exists' => 'Ese carnet no existe.',
            'origen.required' => 'Indique el lugar de origen: puerto, mercado o comunidad.',
            'destino.required' => 'Indique el lugar de destino: puerto, mercado o comunidad.',
            'origen_departamento_id.required' => 'Elija el departamento de origen.',
            'destino_departamento_id.required' => 'Elija el departamento de destino.',
            'medio_transporte.required' => 'Elija por dónde viaja la carga.',
            'tipo_transporte.required' => 'Elija en qué vehículo viaja.',
            'transporte_nombre.required' => 'Indique el nombre o tipo del transporte.',
            'transporte_placa.required' => 'Indique la placa.',
            'transporte_capacidad_kg.required' => 'Indique la capacidad máxima en kg.',
            'transporte_capacidad_kg.gt' => 'La capacidad tiene que ser mayor que cero.',
            'es_piscicultura.required' => 'Indique si el producto es de piscicultura.',
            'aprovechamiento_id.required' => 'Indique a qué pescador le compró el pescado.',
            'aprovechamiento_id.prohibited' => 'El producto de criadero no lleva pescador.',
            'aprovechamiento_id.exists' => 'Esa autorización no existe o fue eliminada.',
            'detalles.required' => 'Cargue al menos una especie en el detalle.',
            'detalles.min' => 'Cargue al menos una especie en el detalle.',
            'detalles.*.tarifa_sireb.required' => 'Elija el producto de este renglón.',
            'detalles.*.tarifa_sireb.uuid' => 'Ese producto no es una tarifa de SIREB.',
            'detalles.*.condicion.required' => 'Indique cómo viaja esta especie.',
            'detalles.*.cantidad_kg.required' => 'Indique los kilos de este renglón.',
            'detalles.*.cantidad_kg.gt' => 'Los kilos tienen que ser mayores que cero.',
            'detalles.*.cantidad_kg.decimal' => 'Los kilos llevan como máximo dos decimales.',
        ];
    }

    protected function prepareForValidation(): void
    {
        /*
         * Las filas vacías se descartan acá. El formulario manda los cinco
         * renglones del papel y el operador llena los que usa; sin esto, las
         * vacías se validarían y el submit fallaría pidiendo un producto que
         * nadie quiso elegir.
         */
        $detalles = collect((array) $this->input('detalles', []))
            ->filter(fn ($fila): bool => is_array($fila) && ! empty($fila['tarifa_sireb']))
            ->values()
            ->all();

        // Los ids llegan como texto del formulario: '' es null, lo demás entero.
        $ids = [];
        foreach (['origen', 'destino'] as $e) {
            foreach (['departamento', 'provincia', 'municipio', 'localidad'] as $n) {
                $valor = $this->input("{$e}_{$n}_id");
                $ids["{$e}_{$n}_id"] = is_numeric($valor) ? (int) $valor : null;
            }
        }

        $this->merge([
            ...$ids,
            'origen' => trim((string) $this->input('origen')),
            'destino' => trim((string) $this->input('destino')),
            'es_piscicultura' => $this->boolean('es_piscicultura'),
            'detalles' => $detalles,
        ]);
    }
}
