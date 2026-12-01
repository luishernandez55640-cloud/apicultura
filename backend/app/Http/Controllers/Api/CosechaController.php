<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCosechaRequest;
use App\Models\Cosecha;
use App\Services\CosechaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CosechaController extends Controller
{
    public function __construct(private readonly CosechaService $cosechaService) {}

    public function index(Request $request): JsonResponse
    {
        $query = Cosecha::with(['apiario:id,nombre', 'usuario:id,nombre,usuario']);

        if ($apiarioId = $request->query('id_apiario')) {
            $query->where('id_apiario', (int) $apiarioId);
        }

        if ($producto = $request->query('producto')) {
            if (in_array($producto, ['Miel', 'Polen', 'Propóleo', 'Jalea Real'], true)) {
                $query->where('producto', $producto);
            }
        }

        return response()->json([
            'data' => $query->orderByDesc('fecha')->orderByDesc('id')->get(),
        ]);
    }

    public function store(StoreCosechaRequest $request): JsonResponse
    {
        $cosecha = $this->cosechaService->registrar($request->validated(), $request->user()->id);
        $alertaHumedad = $cosecha->porcentaje_humedad !== null && $cosecha->porcentaje_humedad > 19.5;

        return response()->json([
            'message' => $alertaHumedad
                ? "Cosecha registrada con ALERTA DE HUMEDAD ({$cosecha->porcentaje_humedad}% > 19.5%): riesgo de fermentación."
                : 'Cosecha registrada correctamente.',
            'alerta_humedad' => $alertaHumedad,
            'data' => $cosecha,
        ], 201);
    }

    public function destroy(int $id): JsonResponse
    {
        $this->cosechaService->eliminar($id);

        return response()->json([
            'message' => 'Cosecha anulada y stock revertido correctamente en inventario.',
        ]);
    }

    /**
     * Comparative yield by apiary and season for Chart.js visualization.
     */
    public function rendimiento(): JsonResponse
    {
        $rows = Cosecha::query()
            ->join('apiarios', 'apiarios.id', '=', 'cosechas.id_apiario')
            ->select(
                'apiarios.nombre as apiario',
                'cosechas.temporada',
                'cosechas.producto',
                DB::raw('SUM(cosechas.cantidad_kg) as total_kg')
            )
            ->groupBy('apiarios.nombre', 'cosechas.temporada', 'cosechas.producto')
            ->orderBy('cosechas.temporada')
            ->orderBy('apiarios.nombre')
            ->get();

        return response()->json(['data' => $rows]);
    }
}
