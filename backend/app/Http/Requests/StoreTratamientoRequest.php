<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreTratamientoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_colmena' => ['required', 'integer', 'exists:colmenas,id'],
            'enfermedad' => ['required', 'string', 'min:2', 'max:100', 'regex:/^[\p{L}\p{N}\s.\-\/()]+$/u'],
            'medicamento' => ['required', 'string', 'min:2', 'max:150'],
            'fecha_aplicacion' => ['required', 'date', 'before_or_equal:today'],
            'fecha_retiro' => ['required', 'date', 'after_or_equal:fecha_aplicacion'],
            'observaciones' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
