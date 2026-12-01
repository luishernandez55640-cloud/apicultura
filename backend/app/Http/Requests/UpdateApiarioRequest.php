<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateApiarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $apiarioId = $this->route('apiario');

        return [
            'nombre' => ['sometimes', 'required', 'string', 'min:3', 'max:120', Rule::unique('apiarios', 'nombre')->ignore($apiarioId)],
            'ubicacion' => ['sometimes', 'required', 'string', 'min:3', 'max:255'],
            'latitud' => ['nullable', 'numeric', 'between:-90,90'],
            'longitud' => ['nullable', 'numeric', 'between:-180,180'],
            'capacidad_maxima' => ['sometimes', 'required', 'integer', 'min:1', 'max:10000'],
            'flora_predominante' => ['sometimes', 'required', 'string', 'max:150'],
            'tipo_acceso' => ['sometimes', Rule::in(['Camioneta 4x2', 'Solo 4x4 en lluvias', 'A pie / bestia'])],
            'distancia_viviendas_m' => ['nullable', 'integer', 'min:0', 'max:50000'],
            'codigo_upp' => ['nullable', 'string', 'max:40'],
            'notas' => ['nullable', 'string', 'max:2000'],
            'audio_nota_path' => ['nullable', 'string', 'max:255'],
            'estado' => ['sometimes', Rule::in(['Activo', 'Inactivo'])],
        ];
    }
}
