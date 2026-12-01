<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTratamientoRequest;
use App\Models\Colmena;
use App\Models\Tratamiento;
use App\Services\TratamientoService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TratamientoController extends Controller
{
    public function __construct(private readonly TratamientoService $tratamientoService) {}

    public function index(Request $request): JsonResponse
    {
        $query = Tratamiento::with([
            'colmena:id,numero_colmena,id_apiario',
            'colmena.apiario:id,nombre',
            'usuario:id,nombre,usuario',
        ]);

        if ($colmenaId = $request->query('id_colmena')) {
            $query->where('id_colmena', (int) $colmenaId);
        }

        return response()->json([
            'data' => $query->orderByDesc('fecha_aplicacion')->orderByDesc('id')->get(),
        ]);
    }

    public function store(StoreTratamientoRequest $request): JsonResponse
    {
        $tratamiento = $this->tratamientoService->registrar($request->validated(), $request->user()->id);

        return response()->json([
            'message' => 'Tratamiento sanitario registrado correctamente.',
            'data' => $tratamiento,
        ], 201);
    }

    public function update(StoreTratamientoRequest $request, int $id): JsonResponse
    {
        $tratamiento = $this->tratamientoService->actualizar($id, $request->validated());

        return response()->json([
            'message' => 'Tratamiento sanitario actualizado correctamente.',
            'data' => $tratamiento,
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $this->tratamientoService->eliminar($id);

        return response()->json(['message' => 'Tratamiento sanitario eliminado correctamente.']);
    }

    /**
     * GET /api/alertas_sanitarias (RF-03 + RN-02)
     */
    public function alertasSanitarias(): JsonResponse
    {
        $fechaLimite = Carbon::today()->subDays(30)->toDateString();

        $alertas = Colmena::with('apiario:id,nombre')
            ->where('estado', 'Activa')
            ->where(function ($q) use ($fechaLimite) {
                $q->whereNull('ultimo_tratamiento_varroa_at')
                    ->orWhere('ultimo_tratamiento_varroa_at', '<', $fechaLimite);
            })
            ->get()
            ->map(fn (Colmena $colmena) => [
                'id_colmena' => $colmena->id,
                'numero_colmena' => $colmena->numero_colmena,
                'id_apiario' => $colmena->id_apiario,
                'apiario' => $colmena->apiario?->nombre,
                'ultimo_tratamiento_varroa_at' => $colmena->ultimo_tratamiento_varroa_at?->format('Y-m-d'),
                'dias_sin_varroa' => $colmena->dias_sin_varroa,
                'alerta_roja' => true,
                'mensaje' => $colmena->ultimo_tratamiento_varroa_at
                    ? "Alerta crítica: {$colmena->dias_sin_varroa} días desde el último tratamiento contra Varroa (> 30 días)."
                    : 'Alerta crítica: Colmena activa sin historial de tratamiento contra Varroa.',
            ]);

        return response()->json([
            'total_alertas' => $alertas->count(),
            'data' => $alertas->values(),
        ]);
    }
}
