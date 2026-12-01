<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreApiarioRequest;
use App\Http\Requests\UpdateApiarioRequest;
use App\Http\Resources\ApiarioResource;
use App\Models\Apiario;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApiarioController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(Request $request): JsonResponse
    {
        $query = Apiario::withCount(['colmenasActivas as colmenas_activas_count', 'colmenas']);

        if ($search = $request->query('search')) {
            $clean = addcslashes(mb_substr(trim((string) $search), 0, 100), '%_\\');
            $query->where(function ($q) use ($clean) {
                $q->where('nombre', 'like', "%{$clean}%")
                    ->orWhere('ubicacion', 'like', "%{$clean}%")
                    ->orWhere('flora_predominante', 'like', "%{$clean}%");
            });
        }

        if ($estado = $request->query('estado')) {
            if (in_array($estado, ['Activo', 'Inactivo'], true)) {
                $query->where('estado', $estado);
            }
        }

        // Whitelisted sort columns to prevent SQL injection via ORDER BY
        $allowedSorts = ['id', 'nombre', 'capacidad_maxima', 'estado', 'created_at'];
        $sortBy = in_array($request->query('sort_by'), $allowedSorts, true) ? $request->query('sort_by') : 'id';
        $sortDir = strtolower((string) $request->query('sort_dir')) === 'asc' ? 'asc' : 'desc';

        return response()->json([
            'data' => ApiarioResource::collection($query->orderBy($sortBy, $sortDir)->get()),
        ]);
    }

    public function store(StoreApiarioRequest $request): JsonResponse
    {
        $apiario = Apiario::create($request->validated());
        $apiario->loadCount(['colmenasActivas as colmenas_activas_count', 'colmenas']);

        $this->audit->log('CREATE', 'apiarios', $apiario->id, ['nombre' => $apiario->nombre]);

        return response()->json([
            'message' => 'Apiario creado correctamente.',
            'data' => new ApiarioResource($apiario),
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $apiario = Apiario::with('colmenas')->withCount(['colmenasActivas as colmenas_activas_count'])->findOrFail($id);

        return response()->json(['data' => new ApiarioResource($apiario)]);
    }

    public function update(UpdateApiarioRequest $request, int $apiario): JsonResponse
    {
        $model = Apiario::withCount(['colmenasActivas as colmenas_activas_count'])->findOrFail($apiario);
        $validated = $request->validated();

        // RN-01: Prevent reducing capacidad_maxima below active hives count
        if (isset($validated['capacidad_maxima']) && (int) $validated['capacidad_maxima'] < $model->colmenas_activas_count) {
            return response()->json([
                'message' => "RN-01: La capacidad máxima no puede ser menor al número de colmenas activas actuales ({$model->colmenas_activas_count}).",
                'errors' => [
                    'capacidad_maxima' => ["Debe ser al menos {$model->colmenas_activas_count}."],
                ],
            ], 422);
        }

        $model->update($validated);
        $model->loadCount(['colmenasActivas as colmenas_activas_count', 'colmenas']);

        $this->audit->log('UPDATE', 'apiarios', $model->id, $validated);

        return response()->json([
            'message' => 'Apiario actualizado correctamente.',
            'data' => $model,
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $apiario = Apiario::withCount('colmenas')->findOrFail($id);

        if ($apiario->colmenas_count > 0) {
            return response()->json([
                'message' => 'No se puede eliminar un apiario que tiene colmenas registradas. Desactívelo en su lugar.',
            ], 422);
        }

        $apiario->delete();
        $this->audit->log('DELETE', 'apiarios', $id);

        return response()->json(['message' => 'Apiario eliminado correctamente.']);
    }
}
