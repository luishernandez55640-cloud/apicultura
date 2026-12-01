<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreUsuarioRequest;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UsuarioController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'data' => User::orderBy('id')->get([
                'id',
                'nombre',
                'telefono',
                'usuario',
                'email',
                'rol',
                'estado',
                'aviso_privacidad_aceptado_at',
                'created_at',
            ]),
        ]);
    }

    public function store(StoreUsuarioRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = User::create([
            'nombre' => $validated['nombre'],
            'telefono' => $validated['telefono'] ?? null,
            'usuario' => $validated['usuario'],
            'email' => $validated['email'] ?? null,
            'password' => $validated['password'], // Hashed via model cast
            'rol' => $validated['rol'],
            'estado' => $validated['estado'] ?? 'Activo',
        ]);

        $this->audit->log('CREATE', 'usuarios', $user->id, ['usuario' => $user->usuario, 'rol' => $user->rol]);

        return response()->json([
            'message' => 'Usuario creado correctamente.',
            'data' => $user,
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);

        $validated = $request->validate([
            'nombre' => ['sometimes', 'string', 'min:3', 'max:150', 'regex:/^[\p{L}\s.\-]+$/u'],
            'telefono' => ['sometimes', 'string', 'regex:/^\d{3}-?\d{3}-?\d{4}$/'],
            'email' => ['sometimes', 'required', 'email:rfc', 'max:150', Rule::unique('users', 'email')->ignore($id)],
            'password' => ['nullable', 'string', Password::min(8)->letters()->numbers()],
            'rol' => ['sometimes', Rule::in(User::ROLES)],
            'estado' => ['sometimes', Rule::in(['Activo', 'Inactivo'])],
        ]);

        if ($request->user()->id === $user->id && ($validated['estado'] ?? $user->estado) === 'Inactivo') {
            return response()->json([
                'message' => 'No puede desactivar su propia cuenta de administrador.',
            ], 422);
        }

        if ($request->user()->id === $user->id && isset($validated['rol']) && $validated['rol'] !== 'Administrador') {
            return response()->json([
                'message' => 'No puede degradar su propio rol de Administrador.',
            ], 422);
        }

        if (empty($validated['password'])) {
            unset($validated['password']);
        }

        $user->update($validated);
        $this->audit->log('UPDATE', 'usuarios', $user->id, ['rol' => $user->rol, 'estado' => $user->estado]);

        return response()->json([
            'message' => 'Usuario actualizado correctamente.',
            'data' => $user,
        ]);
    }
}
