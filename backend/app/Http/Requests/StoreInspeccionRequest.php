<?php

namespace App\Http\Requests;

use App\Models\Colmena;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInspeccionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_colmena' => [
                'required',
                'integer',
                'exists:colmenas,id',
                function (string $attribute, mixed $value, \Closure $fail) {
                    $colmena = Colmena::with('apiario')->find($value);
                    if ($colmena && (! $colmena->apiario || $colmena->apiario->estado !== 'Activo')) {
                        $fail('RF-02: Solo se pueden registrar inspecciones sobre colmenas pertenecientes a apiarios activos.');
                    }
                },
            ],
            'fecha' => ['required', 'date', 'before_or_equal:today'],
            'cuadros_cria' => ['required', 'integer', 'min:0', 'max:30'],
            'cuadros_miel' => ['required', 'integer', 'min:0', 'max:30'],
            'presencia_reina' => ['required', 'boolean'],
            'estado_general' => ['required', Rule::in(['Fuerte', 'Regular', 'Débil'])],
            'temperamento' => ['sometimes', Rule::in(['Mansa', 'Moderada', 'Defensiva'])],
            'presencia_pec' => ['sometimes', 'boolean'],
            'presencia_polilla' => ['sometimes', 'boolean'],
            'celdas_reales' => ['sometimes', 'boolean'],
            'observaciones' => ['nullable', 'string', 'max:2000'],
            'audio_nota_path' => ['nullable', 'string', 'max:255'],
        ];
    }
}
