<?php

namespace App\Http\Requests\Panel;

use Illuminate\Foundation\Http\FormRequest;

/**
 * El pago que se carga en SIREB: el N°, el banco, el día del depósito y el comprobante,
 * OBLIGATORIO desde HU-104 (03/12/2026): uno solo. Largos y formatos, los de su API (sin
 * WEBP); el peso, `pescador.archivos.comprobante_pago_max_kb` (.env, con el tope de SIREB).
 */
class CargarPagoRequest extends FormRequest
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
            'numero_transaccion' => ['required', 'string', 'max:50'],
            'entidad_bancaria_id' => ['nullable', 'uuid'],
            'banco' => ['required_without:entidad_bancaria_id', 'nullable', 'string', 'max:100'],
            // Un DÍA de Bolivia: SIREB rechaza uno futuro. El de antes de la emisión lo decide SIREB.
            'fecha_deposito' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'comprobante' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:'.config('pescador.archivos.comprobante_pago_max_kb')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'numero_transaccion.required' => 'Indique el N° de transacción del depósito.',
            'numero_transaccion.max' => 'El N° de transacción no puede pasar de 50 caracteres.',
            'entidad_bancaria_id.uuid' => 'Elija un banco válido de la lista.',
            'banco.required_without' => 'Elija el banco de la lista o escriba el nombre en "Otro".',
            'banco.max' => 'El banco no puede pasar de 100 caracteres.',
            'fecha_deposito.required' => 'Indique la fecha del depósito que figura en la boleta.',
            'fecha_deposito.date_format' => 'La fecha del depósito no es válida.',
            'fecha_deposito.before_or_equal' => 'La fecha del depósito no puede ser posterior a hoy.',
            'comprobante.required' => 'Adjunte la foto o el PDF de la boleta: Recaudaciones ya no acepta el pago sin comprobante.',
            'comprobante.file' => 'El comprobante no se pudo subir. Vuelva a elegirlo.',
            'comprobante.mimes' => 'El comprobante tiene que ser una foto JPG o PNG, o un PDF.',
            'comprobante.max' => 'El comprobante puede pesar hasta '.round(config('pescador.archivos.comprobante_pago_max_kb') / 1024, 1).' MB.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $banco = $this->filled('entidad_bancaria_id') ? null : $this->input('banco');
        if (is_string($banco)) {
            $banco = trim($banco);
        }

        $this->merge([
            'numero_transaccion' => trim((string) $this->input('numero_transaccion')),
            'banco' => $banco === '' ? null : $banco,
        ]);
    }
}
