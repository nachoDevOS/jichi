<?php

namespace App\Http\Requests\Panel;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * El nombre de una clave nueva de la app (Seguridad › Claves de la app).
 */
class GenerarClaveAppRequest extends FormRequest
{
    /** El permiso ya lo revisa el middleware de la ruta. */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['nombre' => trim((string) $this->input('nombre'))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Repetido solo entre las vivas: el índice parcial libera el nombre de una revocada.
            'nombre' => ['required', 'string', 'min:3', 'max:100', Rule::unique('clientes_api', 'nombre')->whereNull('deleted_at')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre.required' => 'Escriba para qué es la clave, por ejemplo «BeniDigital Android».',
            'nombre.min' => 'El nombre tiene que tener al menos 3 caracteres.',
            'nombre.max' => 'El nombre no puede pasar de 100 caracteres.',
            'nombre.unique' => 'Ya hay una clave activa con ese nombre.',
        ];
    }
}
