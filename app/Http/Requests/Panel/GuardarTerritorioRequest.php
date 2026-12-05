<?php

namespace App\Http\Requests\Panel;

use App\Enums\CatalogoTerritorial;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Reglas para crear y editar una fila de Territorio. Salen de `CatalogoTerritorial`.
 */
class GuardarTerritorioRequest extends FormRequest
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
        $catalogo = $this->catalogo();
        $idActual = $this->route('id') !== null ? (int) $this->route('id') : null;
        $padre = $catalogo->padre();

        $existePadre = Rule::exists((new $padre['modelo'])->getTable(), 'id');
        if (in_array(SoftDeletes::class, class_uses_recursive($padre['modelo']), true)) {
            $existePadre->whereNull('deleted_at');
        }

        $reglas = [
            $padre['campo'] => ['required', 'integer', $existePadre],
            'activo' => ['required', 'boolean'],
        ];

        foreach ($catalogo->campos() as $c) {
            $reglas[$c['campo']] = array_values(array_filter([
                $c['obligatorio'] ? 'required' : 'nullable',
                'string',
                'max:'.$c['max'],
                $c['unico']
                    ? Rule::unique($catalogo->tabla(), $c['campo'])->whereNull('deleted_at')->ignore($idActual)
                    : null,
            ]));
        }

        return $reglas;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            '*.unique' => 'Ya hay otro registro vivo con ese :attribute.',
            '*.exists' => 'Lo elegido no existe o fue dado de baja.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $catalogo = $this->catalogo();

        return [
            $catalogo->padre()['campo'] => mb_strtolower($catalogo->padre()['etiqueta']),
            ...collect($catalogo->campos())->mapWithKeys(fn (array $c): array => [$c['campo'] => mb_strtolower($c['etiqueta'])])->all(),
        ];
    }

    public function catalogo(): CatalogoTerritorial
    {
        return CatalogoTerritorial::from((string) $this->route('catalogo'));
    }

    protected function prepareForValidation(): void
    {
        $limpio = [];

        foreach ($this->catalogo()->campos() as $c) {
            // Los códigos van tal cual: solo se quitan los espacios de los bordes.
            $valor = preg_replace('/\s+/u', ' ', trim((string) $this->input($c['campo']))) ?? '';
            $limpio[$c['campo']] = $valor === '' ? null : $valor;
        }

        $this->merge([
            ...$limpio,
            // Uno nuevo nace activo: es lo que se quiere casi siempre.
            'activo' => $this->has('activo') ? $this->boolean('activo') : true,
        ]);
    }
}
