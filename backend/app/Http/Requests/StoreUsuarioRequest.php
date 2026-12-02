<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUsuarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'min:3', 'max:150', 'regex:/^[\p{L}\s.\-]+$/u'],
            'telefono' => ['required', 'string', 'regex:/^\d{3}-?\d{3}-?\d{4}$/'],
            'usuario' => ['required', 'string', 'alpha_dash', 'min:3', 'max:60', 'unique:users,usuario'],
            'email' => ['required', 'email:rfc', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'max:128', Password::min(8)->mixedCase()->numbers()],
            'rol' => ['required', Rule::in(User::ROLES)],
            'estado' => ['sometimes', Rule::in(['Activo', 'Inactivo'])],
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.regex' => 'El nombre solo debe contener letras y espacios.',
            'telefono.regex' => 'El teléfono debe tener exactamente 10 dígitos (ej. 7711234567 o 771-123-4567).',
            'email.required' => 'El correo electrónico es obligatorio.',
            'email.email' => 'Ingresa un correo electrónico válido.',
        ];
    }
}
