<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreInspeccionRequest;
use App\Models\Inspeccion;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InspeccionController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(Request $request): JsonResponse
    {
        $query = Inspeccion::with([
            'colmena:id,numero_colmena,id_apiario',
            'colmena.apiario:id,nombre',
            'usuario:id,nombre,usuario',
        ]);

        if ($colmenaId = $request->query('id_colmena')) {
            $query->where('id_colmena', (int) $colmenaId);
        }

        if ($estado = $request->query('estado_general')) {
            if (in_array($estado, ['Fuerte', 'Regular', 'Débil'], true)) {
                $query->where('estado_general', $estado);
            }
        }

        return response()->json([
            'data' => $query->orderByDesc('fecha')->orderByDesc('id')->get(),
        ]);
    }

    public function store(StoreInspeccionRequest $request): JsonResponse
    {
        $inspeccion = Inspeccion::create([
            ...$request->validated(),
            'user_id' => $request->user()->id,
        ]);

        $inspeccion->load([
            'colmena:id,numero_colmena,id_apiario',
            'colmena.apiario:id,nombre',
            'usuario:id,nombre,usuario',
        ]);

        $this->audit->log('CREATE', 'inspecciones', $inspeccion->id, [
            'id_colmena' => $inspeccion->id_colmena,
            'estado_general' => $inspeccion->estado_general,
        ]);

        return response()->json([
            'message' => 'Inspección registrada correctamente.',
            'data' => $inspeccion,
        ], 201);
    }

    public function update(StoreInspeccionRequest $request, int $id): JsonResponse
    {
        $inspeccion = Inspeccion::findOrFail($id);
        $inspeccion->update($request->validated());

        $inspeccion->load([
            'colmena:id,numero_colmena,id_apiario',
            'colmena.apiario:id,nombre',
            'usuario:id,nombre,usuario',
        ]);

        $this->audit->log('UPDATE', 'inspecciones', $inspeccion->id, [
            'id_colmena' => $inspeccion->id_colmena,
            'estado_general' => $inspeccion->estado_general,
        ]);

        return response()->json([
            'message' => 'Inspección actualizada correctamente.',
            'data' => $inspeccion,
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $inspeccion = Inspeccion::findOrFail($id);
        $inspeccion->delete();
        $this->audit->log('DELETE', 'inspecciones', $id);

        return response()->json(['message' => 'Inspección eliminada correctamente.']);
    }
}
