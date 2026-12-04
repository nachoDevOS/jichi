<?php

namespace App\Http\Requests\Panel;

use App\Models\TipoEmbarcacion;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Reglas para crear y editar un tipo de embarcación.
 */
class GuardarTipoEmbarcacionRequest extends FormRequest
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
        $tipo = $this->route('tipo');
        $idActual = $tipo instanceof TipoEmbarcacion ? $tipo->id : null;

        return [
            'nombre' => [
                'required', 'string', 'max:60',
                // Sin distinguir mayúsculas: «canoa» y «Canoa» en el selector serían el mismo tipo dos veces.
                function (string $atributo, mixed $valor, Closure $fallar) use ($idActual): void {
                    $repetido = TipoEmbarcacion::query()
                        ->whereRaw('lower(nombre) = ?', [mb_strtolower((string) $valor)])
                        ->when($idActual, fn ($q) => $q->whereKeyNot($idActual))
                        ->exists();

                    if ($repetido) {
                        $fallar('Ya existe un tipo de embarcación con ese nombre.');
                    }
                },
            ],
            'activo' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre.required' => 'Escriba el nombre del tipo de embarcación.',
            'nombre.max' => 'El nombre no puede pasar de 60 caracteres.',
        ];
    }

    protected function prepareForValidation(): void
    {
        // Espacios de más fuera y la primera en mayúscula: así se imprime en la autorización.
        $nombre = preg_replace('/\s+/u', ' ', trim((string) $this->input('nombre'))) ?? '';

        $this->merge([
            'nombre' => mb_strtoupper(mb_substr($nombre, 0, 1)).mb_substr($nombre, 1),
            // Uno nuevo nace activo: es lo que se quiere casi siempre.
            'activo' => $this->has('activo') ? $this->boolean('activo') : true,
        ]);
    }
}
