<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreColmenaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $anioActual = (int) date('Y');

        return [
            'numero_colmena' => [
                'required',
                'string',
                'max:50',
                Rule::unique('colmenas', 'numero_colmena')->where(
                    fn ($q) => $q->where('id_apiario', $this->input('id_apiario'))
                ),
            ],
            'id_apiario' => ['required', 'integer', 'exists:apiarios,id'],
            // RN-04: Trazabilidad de reinas obligatoria
            'genetica_reina' => ['required', 'string', 'min:2', 'max:80'],
            'anio_reina' => ['required', 'integer', 'min:'.($anioActual - 10), 'max:'.$anioActual],
            'estado' => ['sometimes', Rule::in(['Activa', 'Inactiva', 'En cuarentena'])],
            'ultimo_tratamiento_varroa_at' => ['nullable', 'date', 'before_or_equal:today'],
        ];
    }
}
