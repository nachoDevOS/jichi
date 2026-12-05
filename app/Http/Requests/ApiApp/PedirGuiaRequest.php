<?php

namespace App\Http\Requests\ApiApp;

use App\Http\Requests\Panel\ActualizarGuiaRequest;
use Illuminate\Support\Arr;

/**
 * ApiApp · COMPARTIDO con el portal web: cambiarlo cambia la app y la web (docs/api/README.md § 4).
 *
 * La guía pedida por el propio comercializador (portal web y app): ruta, transporte
 * y cuadro D con las MISMAS reglas y mensajes que ventanilla (ActualizarGuiaRequest).
 * El carnet es el suyo, de la sesión; el pescador llega por el CÓDIGO de su
 * autorización, no por un id; y la piscicultura sigue oculta, como en el panel.
 */
class PedirGuiaRequest extends ActualizarGuiaRequest
{
    /**
     * Los extremos que llegaron como la app de antes del 05/12/2026: departamento, provincia y
     * «distrito» escritos, sin ids de Territorio. Se aceptan hasta que la app nueva esté en los
     * celulares; el «distrito» se guarda como municipio. Ver docs/api/portal.md.
     *
     * @var list<string>
     */
    private array $comoTexto = [];

    protected function prepareForValidation(): void
    {
        foreach (['origen', 'destino'] as $e) {
            if (! $this->filled("{$e}_departamento_id") && $this->filled("{$e}_departamento")) {
                $this->comoTexto[] = $e;
                $this->merge(["{$e}_municipio" => $this->input("{$e}_distrito")]);
            }
        }

        parent::prepareForValidation();
    }

    /** @return array<string, mixed> */
    protected function reglasDeUbicacion(string $extremo): array
    {
        if (! in_array($extremo, $this->comoTexto, true)) {
            return parent::reglasDeUbicacion($extremo);
        }

        return [
            $extremo => ['required', 'string', 'max:160'],
            "{$extremo}_departamento" => ['required', 'string', 'max:100'],
            "{$extremo}_provincia" => ['required', 'string', 'max:100'],
            "{$extremo}_municipio" => ['required', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...Arr::except(parent::rules(), ['es_piscicultura', 'aprovechamiento_id']),
            'autorizacion_codigo' => ['required', 'string', 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'autorizacion_codigo.required' => 'Indique el código de la Autorización de Pesca del pescador que le vendió.',
            // Los de la app vieja, que manda la ruta escrita.
            'origen_departamento.required' => 'Indique el departamento de origen.',
            'origen_provincia.required' => 'Indique la provincia de origen.',
            'origen_municipio.required' => 'Indique el distrito o cuenca de origen.',
            'destino_departamento.required' => 'Indique el departamento de destino.',
            'destino_provincia.required' => 'Indique la provincia de destino.',
            'destino_municipio.required' => 'Indique el distrito o cuenca de destino.',
        ];
    }
}
