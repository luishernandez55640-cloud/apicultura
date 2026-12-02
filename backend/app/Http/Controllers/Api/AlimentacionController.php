<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Alimentacion;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AlimentacionController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(Request $request): JsonResponse
    {
        $query = Alimentacion::with([
            'apiario:id,nombre',
            'colmena:id,numero_colmena',
            'usuario:id,nombre,usuario',
        ]);

        if ($apiarioId = $request->query('id_apiario')) {
            $query->where('id_apiario', (int) $apiarioId);
        }

        return response()->json([
            'data' => $query->orderByDesc('fecha')->orderByDesc('id')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id_apiario' => ['required', 'integer', 'exists:apiarios,id'],
            'id_colmena' => [
                'nullable',
                'integer',
                Rule::exists('colmenas', 'id')->where('id_apiario', $request->input('id_apiario')),
            ],
            'fecha' => ['required', 'date', 'before_or_equal:today'],
            'tipo' => ['required', 'string', 'min:2', 'max:100', 'regex:/^[\p{L}\p{N}\s.\-\/()]+$/u'],
            'cantidad' => ['required', 'numeric', 'gt:0'],
            'unidad' => ['sometimes', 'string', 'max:30'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
        ]);

        $tipoLimpio = trim($validated['tipo']);
        $unidadDefault = str_contains(mb_strtolower($tipoLimpio), 'jarabe') ? 'Litros' : 'Kg';

        $registro = Alimentacion::create([
            ...$validated,
            'tipo' => $tipoLimpio,
            'unidad' => $validated['unidad'] ?? $unidadDefault,
            'user_id' => $request->user()->id,
        ]);

        $this->audit->log('CREATE', 'alimentaciones', $registro->id, ['tipo' => $registro->tipo]);

        return response()->json([
            'message' => 'Alimentación registrada correctamente.',
            'data' => $registro->load(['apiario:id,nombre', 'colmena:id,numero_colmena', 'usuario:id,nombre,usuario']),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $registro = Alimentacion::findOrFail($id);

        $validated = $request->validate([
            'id_apiario' => ['required', 'integer', 'exists:apiarios,id'],
            'id_colmena' => [
                'nullable',
                'integer',
                Rule::exists('colmenas', 'id')->where('id_apiario', $request->input('id_apiario')),
            ],
            'fecha' => ['required', 'date', 'before_or_equal:today'],
            'tipo' => ['required', 'string', 'min:2', 'max:100', 'regex:/^[\p{L}\p{N}\s.\-\/()]+$/u'],
            'cantidad' => ['required', 'numeric', 'gt:0'],
            'unidad' => ['sometimes', 'string', 'max:30'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
        ]);

        $tipoLimpio = trim($validated['tipo']);
        $unidadDefault = str_contains(mb_strtolower($tipoLimpio), 'jarabe') ? 'Litros' : 'Kg';

        $registro->update([
            ...$validated,
            'tipo' => $tipoLimpio,
            'unidad' => $validated['unidad'] ?? $unidadDefault,
        ]);

        $this->audit->log('UPDATE', 'alimentaciones', $registro->id, ['tipo' => $registro->tipo, 'cantidad' => $registro->cantidad]);

        return response()->json([
            'message' => 'Alimentación actualizada correctamente.',
            'data' => $registro->load(['apiario:id,nombre', 'colmena:id,numero_colmena', 'usuario:id,nombre,usuario']),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $registro = Alimentacion::findOrFail($id);
        $registro->delete();
        $this->audit->log('DELETE', 'alimentaciones', $id);

        return response()->json(['message' => 'Registro de alimentación eliminado correctamente.']);
    }
}
