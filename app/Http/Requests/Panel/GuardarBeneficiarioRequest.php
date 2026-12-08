<?php

namespace App\Http\Requests\Panel;

use App\Models\Beneficiario;
use App\Support\CadenaTerritorial;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Reglas de validación para crear y editar un beneficiario.
 */
class GuardarBeneficiarioRequest extends FormRequest
{
    /**
     * El permiso ya lo revisa el middleware de la ruta (ver routes/panel.php),
     * así que acá no hace falta volver a preguntar.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // En el formulario de edición Laravel inyecta el modelo por la ruta. Se
        // necesita para excluir al propio registro de la regla de unicidad: sin
        // eso, guardar sin cambiar la cédula diría «ya existe».
        $beneficiario = $this->route('beneficiario');
        $idActual = $beneficiario instanceof Beneficiario ? $beneficiario->id : null;

        return [
            /*
             * Unicidad de la cédula.
             */
            'ci' => [
                // Solo dígitos: la letra del duplicado va en `complemento`.
                'required', 'string', 'max:30', 'regex:/^[0-9]+$/',
                Rule::unique('beneficiarios', 'ci')
                    ->where(fn ($q) => $q->whereNull('deleted_at'))
                    ->ignore($idActual),
            ],
            'complemento' => ['nullable', 'string', 'max:5'],

            // Se valida contra la lista del SEGIP: son nueve códigos fijos y
            // aceptar cualquier cosa dejaría carnets que dicen «XX».
            // Contra la TABLA y no contra el config: `departamentos` es la
            // fuente, y la base tiene la FK que lo exige igual.
            'departamento_id' => ['nullable', 'integer', Rule::exists('departamentos', 'id')],

            /*
             * El nombre, partido como viene en la cédula.
             */
            'primerNombre' => ['required', 'string', 'max:60'],
            'segundoNombre' => ['nullable', 'string', 'max:60'],
            'apellidoPaterno' => ['required', 'string', 'max:60'],
            'apellidoMaterno' => ['nullable', 'string', 'max:60'],
            'apellidoCasado' => ['nullable', 'string', 'max:60'],

            // Obligatoria: la columna es NOT NULL y además se imprime en el
            // carnet. `before:today` descarta el error de tipeo más común, que
            // es escribir el año en curso en vez del de nacimiento.
            'fechaNacimiento' => ['required', 'date', 'before:today', 'after:1900-01-01'],

            'genero' => ['nullable', Rule::in(['masculino', 'femenino'])],
            'nacionalidad' => ['required', 'string', 'max:60'],

            // El domicilio, de Territorio. Que cada nivel cuelgue del de arriba lo mira after().
            'domicilio_departamento_id' => ['required', 'integer', Rule::exists('departamentos', 'id')],
            'provincia_id' => ['nullable', 'integer', Rule::exists('provincias', 'id')->whereNull('deleted_at')],
            'municipio_id' => ['nullable', 'integer', Rule::exists('municipios', 'id')->whereNull('deleted_at')],
            'localidad_id' => ['nullable', 'integer', Rule::exists('localidades', 'id')->whereNull('deleted_at')],
            'direccion' => ['nullable', 'string', 'max:1000'],
            // Obligatorio solo en ventanilla (04/12/2026); la columna sigue nullable.
            'telefono' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],

            // La foto se imprime en el carnet. El peso y los formatos salen de
            // config/pescador.php, que es donde vive el límite único del sistema.
            'foto' => [
                'nullable',
                'image',
                'mimes:'.implode(',', config('pescador.archivos.extensiones_imagen')),
                'max:'.config('pescador.archivos.max_kb'),
            ],
            'quitar_foto' => ['boolean'],
        ];
    }

    /**
     * Provincia, municipio y localidad son obligatorios donde Territorio los tiene cargados (desde el
     * 08/12/2026, los nueve departamentos). Uno inactivo solo vale si ya era el suyo.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $v): void {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            $actual = $this->route('beneficiario');

            // Cada nivel del de arriba; obligatorio si hay de dónde elegir. Ver CadenaTerritorial.
            CadenaTerritorial::validar($v, $this->all(), [
                'departamento' => 'domicilio_departamento_id', 'provincia' => 'provincia_id',
                'municipio' => 'municipio_id', 'localidad' => 'localidad_id',
            ], actuales: $actual instanceof Beneficiario ? [
                'provincia' => $actual->provincia_id, 'municipio' => $actual->municipio_id, 'localidad' => $actual->localidad_id,
            ] : []);
        }];
    }

    /**
     * Mensajes en español y con lenguaje de ventanilla, no de programador.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ci.required' => 'El número de cédula es obligatorio.',
            'ci.unique' => 'Ya existe un beneficiario registrado con esa cédula.',
            'ci.regex' => 'La cédula lleva solo números; la letra va en «Complemento».',
            'departamento_id.exists' => 'El lugar de expedición no es un departamento válido.',
            'domicilio_departamento_id.required' => 'Elija el departamento donde vive.',
            'primerNombre.required' => 'El primer nombre es obligatorio.',
            'apellidoPaterno.required' => 'El apellido paterno es obligatorio.',
            'fechaNacimiento.required' => 'La fecha de nacimiento es obligatoria.',
            'fechaNacimiento.before' => 'La fecha de nacimiento debe ser anterior a hoy.',
            'fechaNacimiento.after' => 'La fecha de nacimiento no es válida.',
            'nacionalidad.required' => 'La nacionalidad es obligatoria.',
            '*.max' => 'El campo :attribute no puede tener más de :max caracteres.',
            'email.email' => 'El correo electrónico no tiene un formato válido.',
            'foto.image' => 'La foto debe ser una imagen.',
            'foto.max' => 'La foto no puede pesar más de '.round(config('pescador.archivos.max_kb') / 1024, 1).' MB.',
        ];
    }

    /**
     * Normaliza los datos ANTES de validar.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'ci' => trim((string) $this->input('ci')),
            'complemento' => filled($this->input('complemento'))
                ? strtoupper(trim((string) $this->input('complemento')))
                : null,
            // Llega como texto del `<select>`; vacío es «no se declaró».
            'departamento_id' => filled($this->input('departamento_id'))
                ? (int) $this->input('departamento_id')
                : null,
            ...collect(['domicilio_departamento_id', 'provincia_id', 'municipio_id', 'localidad_id'])
                ->mapWithKeys(fn (string $c): array => [$c => filled($this->input($c)) ? (int) $this->input($c) : null])
                ->all(),
            'email' => filled($this->input('email'))
                ? strtolower(trim((string) $this->input('email')))
                : null,
            // La columna es NOT NULL: un null explícito pisa el default de la base.
            'nacionalidad' => filled($this->input('nacionalidad'))
                ? trim((string) $this->input('nacionalidad'))
                : 'Boliviana',
            'quitar_foto' => $this->boolean('quitar_foto'),
        ]);

        foreach (Beneficiario::PARTES_NOMBRE as $parte) {
            $this->merge([
                $parte => filled($this->input($parte)) ? trim((string) $this->input($parte)) : null,
            ]);
        }
    }

    /**
     * Nombres legibles de los campos, para los mensajes automáticos.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'ci' => 'cédula de identidad',
            'departamento_id' => 'lugar de expedición',
            'primerNombre' => 'primer nombre',
            'segundoNombre' => 'segundo nombre',
            'apellidoPaterno' => 'apellido paterno',
            'apellidoMaterno' => 'apellido materno',
            'apellidoCasado' => 'apellido de casada',
            'fechaNacimiento' => 'fecha de nacimiento',
            'domicilio_departamento_id' => 'departamento',
            'provincia_id' => 'provincia',
            'municipio_id' => 'municipio',
            'localidad_id' => 'localidad',
            'direccion' => 'dirección',
            'telefono' => 'teléfono',
        ];
    }
}
