<?php

namespace App\Http\Requests\Panel;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Reglas para otorgar una bolsa madre.
 */
class OtorgarCupoRequest extends FormRequest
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
            /*
             * `exists` con el whereNull: un beneficiario dado de baja no puede
             * recibir un cupo nuevo. La tabla usa borrado lógico, así que sin
             * esa condición el id de una ficha dada de baja pasaría el control.
             */
            'beneficiario_id' => [
                'required', 'integer',
                Rule::exists('beneficiarios', 'id')->whereNull('deleted_at'),
            ],

            // La escala es una tarifa de SIREB: si es cobrable y sus kilos los decide otorgar().
            'tarifa_sireb' => ['required', 'uuid'],

            // Renglón «Tipo de Embarcación» del papel: del catálogo, vivo y activo.
            'tipo_embarcacion_id' => [
                'required', 'integer',
                Rule::exists('tipos_embarcacion', 'id')->whereNull('deleted_at')->where('activo', true),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'beneficiario_id.required' => 'Elija a la persona que recibe el cupo.',
            'beneficiario_id.exists' => 'Esa persona no está en el padrón o fue dada de baja.',
            'tarifa_sireb.required' => 'Elija la escala que corresponde.',
            'tarifa_sireb.uuid' => 'Esa escala no es una tarifa de SIREB.',
            'tipo_embarcacion_id.required' => 'Elija el tipo de embarcación: va impreso en la autorización.',
            'tipo_embarcacion_id.exists' => 'Ese tipo de embarcación no existe o está desactivado.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            // SIREB manda los ids en minúscula: así se comparan tal cual.
            'tarifa_sireb' => mb_strtolower(trim((string) $this->input('tarifa_sireb'))),
        ]);
    }
}
