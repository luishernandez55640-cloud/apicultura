<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreApiarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'min:3', 'max:120', 'unique:apiarios,nombre'],
            'ubicacion' => ['required', 'string', 'min:3', 'max:255'],
            'latitud' => ['nullable', 'numeric', 'between:-90,90'],
            'longitud' => ['nullable', 'numeric', 'between:-180,180'],
            'capacidad_maxima' => ['required', 'integer', 'min:1', 'max:10000'],
            'flora_predominante' => ['required', 'string', 'max:150', 'regex:/^[\p{L}\s,\/\-]+$/u'],
            'tipo_acceso' => ['sometimes', Rule::in(['Camioneta 4x2', 'Solo 4x4 en lluvias', 'A pie / bestia'])],
            'distancia_viviendas_m' => ['nullable', 'integer', 'min:0', 'max:50000'],
            'codigo_upp' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9\-]+$/'],
            'notas' => ['nullable', 'string', 'max:2000'],
            'audio_nota_path' => ['nullable', 'string', 'max:255'],
            'estado' => ['sometimes', Rule::in(['Activo', 'Inactivo'])],
        ];
    }
}
