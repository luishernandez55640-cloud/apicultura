<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Medicamento;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MedicamentoController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Medicamento::orderBy('nombre')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nombre' => ['required', 'string', 'min:2', 'max:150', 'unique:medicamentos,nombre'],
            'principio_activo' => ['required', 'string', 'min:2', 'max:150'],
            'enfermedad_objetivo' => ['required', 'string', 'max:100'],
            'dosis_recomendada' => ['required', 'string', 'min:3', 'max:180'],
            'dias_retiro' => ['required', 'integer', 'min:0', 'max:365'],
            'registro_senasica' => ['nullable', 'string', 'max:60'],
            'activo' => ['sometimes', 'boolean'],
        ]);

        $med = Medicamento::create($validated);
        $this->audit->log('CREATE', 'medicamentos', $med->id, ['nombre' => $med->nombre, 'dias_retiro' => $med->dias_retiro]);

        return response()->json([
            'message' => 'Medicamento registrado correctamente en el catálogo veterinario.',
            'data' => $med,
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $med = Medicamento::findOrFail($id);

        $validated = $request->validate([
            'nombre' => ['sometimes', 'string', 'min:2', 'max:150', Rule::unique('medicamentos', 'nombre')->ignore($id)],
            'principio_activo' => ['sometimes', 'string', 'min:2', 'max:150'],
            'enfermedad_objetivo' => ['sometimes', 'string', 'max:100'],
            'dosis_recomendada' => ['sometimes', 'string', 'min:3', 'max:180'],
            'dias_retiro' => ['sometimes', 'integer', 'min:0', 'max:365'],
            'registro_senasica' => ['nullable', 'string', 'max:60'],
            'activo' => ['sometimes', 'boolean'],
        ]);

        $med->update($validated);
        $this->audit->log('UPDATE', 'medicamentos', $med->id, ['nombre' => $med->nombre, 'dias_retiro' => $med->dias_retiro]);

        return response()->json([
            'message' => 'Medicamento actualizado correctamente.',
            'data' => $med,
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $med = Medicamento::findOrFail($id);
        $nombre = $med->nombre;
        $med->delete();
        $this->audit->log('DELETE', 'medicamentos', $id, ['nombre' => $nombre]);

        return response()->json(['message' => 'Medicamento eliminado del catálogo.']);
    }
}
