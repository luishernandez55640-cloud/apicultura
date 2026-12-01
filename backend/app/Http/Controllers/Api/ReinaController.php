<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreHistorialReinaRequest;
use App\Http\Resources\HistorialReinaResource;
use App\Models\HistorialReina;
use App\Services\AuditService;
use App\Services\ReinaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReinaController extends Controller
{
    public function __construct(
        private readonly ReinaService $reinaService,
        private readonly AuditService $audit
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = HistorialReina::with([
            'colmena:id,numero_colmena,id_apiario',
            'colmena.apiario:id,nombre',
            'usuario:id,nombre,usuario',
        ]);

        if ($colmenaId = $request->query('id_colmena')) {
            $query->where('id_colmena', (int) $colmenaId);
        }

        if ($estado = $request->query('estado')) {
            if (in_array($estado, ['Activa', 'Reemplazada', 'Perdida / Muerta'], true)) {
                $query->where('estado', $estado);
            }
        }

        return response()->json([
            'data' => HistorialReinaResource::collection($query->orderByDesc('fecha_introduccion')->orderByDesc('id')->get()),
        ]);
    }

    public function store(StoreHistorialReinaRequest $request): JsonResponse
    {
        $reina = $this->reinaService->registrar($request->validated(), $request->user()->id);

        return response()->json([
            'message' => 'Reina registrada y sincronizada con la colmena correctamente.',
            'data' => new HistorialReinaResource($reina),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $reina = HistorialReina::findOrFail($id);

        $validated = $request->validate([
            'id_colmena' => ['required', 'integer', 'exists:colmenas,id'],
            'genetica' => ['required', 'string', 'min:2', 'max:80'],
            'anio_nacimiento' => ['sometimes', 'integer', 'min:2015', 'max:'.date('Y')],
            'color_marca' => ['sometimes', Rule::in(['Blanco', 'Amarillo', 'Rojo', 'Verde', 'Azul'])],
            'origen' => ['required', Rule::in(['Criadero certificado', 'Cría propia', 'Enjambre / Captura', 'Reemplazo natural'])],
            'criadero_proveedor' => ['nullable', 'string', 'max:150'],
            'fecha_introduccion' => ['required', 'date', 'before_or_equal:today'],
            'estado' => ['sometimes', Rule::in(['Activa', 'Reemplazada', 'Perdida / Muerta'])],
            'motivo_cambio' => ['nullable', 'string', 'max:180'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
        ]);

        $reina->update($validated);
        $this->audit->log('UPDATE', 'historial_reinas', $reina->id, [
            'genetica' => $reina->genetica,
            'origen' => $reina->origen,
            'estado' => $reina->estado,
        ]);

        return response()->json([
            'message' => 'Registro de reina actualizado correctamente.',
            'data' => new HistorialReinaResource($reina->load(['colmena.apiario', 'usuario:id,nombre,usuario'])),
        ]);
    }

    public function updateEstado(Request $request, int $id): JsonResponse
    {
        $reina = HistorialReina::findOrFail($id);

        $validated = $request->validate([
            'estado' => ['required', Rule::in(['Activa', 'Reemplazada', 'Perdida / Muerta'])],
            'motivo_cambio' => ['nullable', 'string', 'max:180'],
        ]);

        $reina->update($validated);
        $this->audit->log('UPDATE', 'historial_reinas', $reina->id, $validated);

        return response()->json([
            'message' => 'Estado de la reina actualizado.',
            'data' => new HistorialReinaResource($reina->load(['colmena.apiario', 'usuario:id,nombre,usuario'])),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $reina = HistorialReina::findOrFail($id);
        $reina->delete();
        $this->audit->log('DELETE', 'historial_reinas', $id);

        return response()->json(['message' => 'Registro de reina eliminado correctamente.']);
    }
}
