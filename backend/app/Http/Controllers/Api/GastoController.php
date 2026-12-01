<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Gasto;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GastoController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(Request $request): JsonResponse
    {
        $query = Gasto::with(['usuario:id,nombre,usuario', 'apiario:id,nombre']);

        if ($categoria = $request->query('categoria')) {
            $query->where('categoria', $categoria);
        }

        return response()->json([
            'data' => $query->orderByDesc('fecha')->orderByDesc('id')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id_apiario' => ['nullable', 'integer', 'exists:apiarios,id'],
            'concepto' => ['required', 'string', 'min:3', 'max:180'],
            'categoria' => ['required', Rule::in(['Combustible', 'Azúcar', 'Mantenimiento vehicular', 'Envases', 'Jornaleros', 'Otros'])],
            'monto' => ['required', 'numeric', 'gt:0'],
            'fecha' => ['required', 'date', 'before_or_equal:today'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
        ]);

        $gasto = Gasto::create([
            ...$validated,
            'user_id' => $request->user()->id,
        ]);

        $this->audit->log('CREATE', 'gastos', $gasto->id, ['monto' => $gasto->monto, 'categoria' => $gasto->categoria]);

        return response()->json([
            'message' => 'Gasto operativo registrado correctamente.',
            'data' => $gasto->load(['usuario:id,nombre,usuario', 'apiario:id,nombre']),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $gasto = Gasto::findOrFail($id);

        $validated = $request->validate([
            'id_apiario' => ['nullable', 'integer', 'exists:apiarios,id'],
            'concepto' => ['required', 'string', 'min:3', 'max:180'],
            'categoria' => ['required', Rule::in(['Combustible', 'Azúcar', 'Mantenimiento vehicular', 'Envases', 'Jornaleros', 'Otros'])],
            'monto' => ['required', 'numeric', 'gt:0'],
            'fecha' => ['required', 'date', 'before_or_equal:today'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
        ]);

        $gasto->update($validated);
        $this->audit->log('UPDATE', 'gastos', $gasto->id, ['monto' => $gasto->monto, 'categoria' => $gasto->categoria]);

        return response()->json([
            'message' => 'Gasto operativo actualizado correctamente.',
            'data' => $gasto->load(['usuario:id,nombre,usuario', 'apiario:id,nombre']),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $gasto = Gasto::findOrFail($id);
        $gasto->delete();
        $this->audit->log('DELETE', 'gastos', $id);

        return response()->json(['message' => 'Gasto eliminado correctamente.']);
    }
}
