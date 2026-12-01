<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreHistorialReinaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $anioActual = (int) date('Y');

        return [
            'id_colmena' => ['required', 'integer', 'exists:colmenas,id'],
            'genetica' => ['required', 'string', 'min:2', 'max:80'],
            'anio_nacimiento' => ['required', 'integer', 'min:'.($anioActual - 10), 'max:'.$anioActual],
            'color_marca' => ['sometimes', Rule::in(['Blanco', 'Amarillo', 'Rojo', 'Verde', 'Azul'])],
            'origen' => ['required', Rule::in(['Criadero certificado', 'Cría propia', 'Enjambre / Captura', 'Reemplazo natural'])],
            'criadero_proveedor' => ['nullable', 'string', 'max:150'],
            'fecha_introduccion' => ['required', 'date', 'before_or_equal:today'],
            'motivo_cambio' => ['nullable', 'string', 'max:180'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
