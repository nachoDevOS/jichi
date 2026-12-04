<?php

namespace App\Http\Requests\Panel;

use App\Models\AprovechamientoPesq;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Corregir una autorización: solo la embarcación. El tramo, los kilos y el monto
 * quedan como se otorgaron; para otro tramo se elimina y se otorga de nuevo.
 */
class EditarCupoRequest extends FormRequest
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
        $cupo = $this->route('aprovechamiento');
        $actual = $cupo instanceof AprovechamientoPesq ? $cupo->tipo_embarcacion_id : null;

        return [
            // Activo, o el que ya tenía: desactivarlo en el catálogo no traba la corrección.
            'tipo_embarcacion_id' => [
                'required', 'integer',
                Rule::exists('tipos_embarcacion', 'id')->where(fn ($q) => $q
                    ->where(fn ($w) => $w->whereNull('deleted_at')->where('activo', true))
                    ->when($actual, fn ($w) => $w->orWhere('id', $actual))),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tipo_embarcacion_id.required' => 'Elija el tipo de embarcación: va impreso en la autorización.',
            'tipo_embarcacion_id.exists' => 'Ese tipo de embarcación no existe o está desactivado.',
        ];
    }
}
