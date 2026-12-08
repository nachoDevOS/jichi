<?php

namespace App\Http\Requests\Panel;

use App\Enums\EstadoAsociacion;
use App\Enums\TipoActor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Reglas para CORREGIR una credencial pendiente.
 *
 * Casi las mismas que al emitir, con dos diferencias: el titular no viaja —no
 * se corrige de quién es un carnet, eso es otro carnet— y los adjuntos son
 * opcionales, porque lo normal es no volver a subir lo que ya está.
 */
class EditarCarnetRequest extends FormRequest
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
            // Solo ACTIVAS: una inactiva sigue existiendo —los carnets viejos
            // apuntan a ella— pero no se puede elegir para emitir.
            'asociacion_id' => [
                'required', 'integer',
                Rule::exists('asociaciones', 'id')
                    ->where('estado', EstadoAsociacion::Activo->value)
                    ->whereNull('deleted_at'),
            ],

            // Opcional: sin ella el servicio toma el cupo vigente de la persona.
            // En un comercializador está PROHIBIDA: no extrae, no lleva cupo.
            'aprovechamiento_id' => [
                'nullable', 'integer',
                Rule::prohibitedIf(fn (): bool => $this->route('carnet')?->tipo_actor === TipoActor::Comercializador),
                Rule::exists('aprovechamientos_pesq', 'id')->whereNull('deleted_at'),
            ],

            // La fecha en que se PIDIÓ; la de emisión la escribe la aprobación.
            // Pasada sí, para poner al día lo emitido en papel.
            'fecha_solicitud' => ['required', 'date', 'before_or_equal:today'],

            // El tope (PESCADOR_ARCHIVO_MAX_MB) lo aplica igual StorageController; acá está para que
            // el mensaje diga qué pasó en vez de un error de subida.
            'archivo_ci' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:'.config('pescador.archivos.max_kb')],
            'archivo_asociacion' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:'.config('pescador.archivos.max_kb')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'asociacion_id.required' => 'Elija la asociación que la certifica.',
            'asociacion_id.exists' => 'Esa asociación no existe o está inactiva.',
            'aprovechamiento_id.prohibited' => 'Un carnet de comercializador no lleva cupo de pesca.',
            'aprovechamiento_id.exists' => 'Ese aprovechamiento no existe o fue dado de baja.',
            'fecha_solicitud.required' => 'Indique la fecha de la solicitud.',
            'fecha_solicitud.before_or_equal' => 'La fecha de la solicitud no puede ser futura.',
            'archivo_ci.mimes' => 'La cédula tiene que ser una imagen (JPG, PNG, WEBP) o un PDF.',
            'archivo_ci.max' => 'La cédula no puede pasar de '.$this->topeMb().' MB.',
            'archivo_asociacion.mimes' => 'El documento de la asociación tiene que ser una imagen '.
                '(JPG, PNG, WEBP) o un PDF.',
            'archivo_asociacion.max' => 'El documento de la asociación no puede pasar de '.$this->topeMb().' MB.',
        ];
    }

    protected function prepareForValidation(): void
    {
        // Lo normal es emitir hoy; sin este valor por defecto la validación
        // rechazaría un campo que no hace falta preguntar.
        $this->merge([
            'fecha_solicitud' => $this->input('fecha_solicitud') ?: now()->toDateString(),
        ]);
    }

    /** El tope en MB (PESCADOR_ARCHIVO_MAX_MB), para el mensaje. */
    private function topeMb(): string
    {
        return (string) round(config('pescador.archivos.max_kb') / 1024, 1);
    }
}
