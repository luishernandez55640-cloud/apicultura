<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateInventarioRequest;
use App\Http\Resources\InventarioResource;
use App\Models\Inventario;
use App\Services\InventarioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InventarioController extends Controller
{
    public function __construct(private readonly InventarioService $inventarioService) {}

    public function index(Request $request): JsonResponse
    {
        $query = Inventario::with('articulo');

        if ($request->boolean('solo_alertas')) {
            $query->whereColumn('cantidad_disponible', '<=', 'stock_minimo');
        }

        return response()->json([
            'data' => InventarioResource::collection($query->orderByDesc('alerta_stock')->orderBy('id')->get()),
        ]);
    }

    /**
     * PUT /api/inventario/{id} (RF-04 + RN-03)
     */
    public function update(UpdateInventarioRequest $request, int $id): JsonResponse
    {
        $inventario = $this->inventarioService->actualizar($id, $request->validated());

        return response()->json([
            'message' => 'Inventario actualizado correctamente.',
            'estado' => $inventario->alerta_stock ? 'STOCK_CRITICO' : 'NORMAL',
            'alerta_stock' => $inventario->alerta_stock,
            'data' => new InventarioResource($inventario),
        ]);
    }
}
