<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreColmenaRequest;
use App\Http\Resources\ColmenaResource;
use App\Models\Colmena;
use App\Services\AuditService;
use App\Services\ColmenaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ColmenaController extends Controller
{
    public function __construct(
        private readonly ColmenaService $colmenaService,
        private readonly AuditService $audit
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = Colmena::with('apiario:id,nombre,estado,capacidad_maxima');

        if ($apiarioId = $request->query('id_apiario')) {
            $query->where('id_apiario', (int) $apiarioId);
        }

        if ($estado = $request->query('estado')) {
            if (in_array($estado, ['Activa', 'Inactiva', 'En cuarentena'], true)) {
                $query->where('estado', $estado);
            }
        }

        return response()->json([
            'data' => ColmenaResource::collection($query->orderByDesc('id')->get()),
        ]);
    }

    public function store(StoreColmenaRequest $request): JsonResponse
    {
        $colmena = $this->colmenaService->crear($request->validated());

        return response()->json([
            'message' => 'Colmena registrada correctamente.',
            'data' => new ColmenaResource($colmena),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $colmena = Colmena::findOrFail($id);
        $anioActual = (int) date('Y');

        $validated = $request->validate([
            'numero_colmena' => [
                'sometimes',
                'string',
                'max:50',
                Rule::unique('colmenas', 'numero_colmena')
                    ->where(fn ($q) => $q->where('id_apiario', $request->input('id_apiario', $colmena->id_apiario)))
                    ->ignore($colmena->id),
            ],
            'id_apiario' => ['sometimes', 'integer', 'exists:apiarios,id'],
            'genetica_reina' => ['sometimes', 'string', 'min:2', 'max:80'],
            'anio_reina' => ['sometimes', 'integer', 'min:'.($anioActual - 10), 'max:'.$anioActual],
            'estado' => ['sometimes', Rule::in(['Activa', 'Inactiva', 'En cuarentena'])],
        ]);

        $updated = $this->colmenaService->actualizar($colmena, $validated);

        return response()->json([
            'message' => 'Colmena actualizada correctamente.',
            'data' => $updated,
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $colmena = Colmena::findOrFail($id);
        $colmena->delete();
        $this->audit->log('DELETE', 'colmenas', $id);

        return response()->json(['message' => 'Colmena eliminada correctamente.']);
    }
}
