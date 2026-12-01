<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Proveedor;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProveedorController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(Request $request): JsonResponse
    {
        $query = Proveedor::query();

        if ($tipo = $request->query('tipo_insumo')) {
            if (in_array($tipo, ['Cajas', 'Medicamentos', 'Envases', 'Azúcar'], true)) {
                $query->where('tipo_insumo', $tipo);
            }
        }

        return response()->json([
            'data' => $query->orderBy('empresa')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'empresa' => ['required', 'string', 'min:2', 'max:150', 'regex:/^[\p{L}\s.&\-]+$/u'],
            'telefono' => ['required', 'string', 'regex:/^\d{3}-?\d{3}-?\d{4}$/'],
            'correo' => ['required', 'email:rfc', 'max:150'],
            'direccion' => ['required', 'string', 'min:5', 'max:255'],
            'tipo_insumo' => ['required', Rule::in(['Cajas', 'Medicamentos', 'Envases', 'Azúcar'])],
        ]);

        $proveedor = Proveedor::create($validated);
        $this->audit->log('CREATE', 'proveedores', $proveedor->id, ['empresa' => $proveedor->empresa]);

        return response()->json([
            'message' => 'Proveedor registrado correctamente.',
            'data' => $proveedor,
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $proveedor = Proveedor::findOrFail($id);

        $validated = $request->validate([
            'empresa' => ['sometimes', 'string', 'min:2', 'max:150', 'regex:/^[\p{L}\s.&\-]+$/u'],
            'telefono' => ['sometimes', 'string', 'regex:/^\d{3}-?\d{3}-?\d{4}$/'],
            'correo' => ['sometimes', 'email:rfc', 'max:150'],
            'direccion' => ['sometimes', 'string', 'min:5', 'max:255'],
            'tipo_insumo' => ['sometimes', Rule::in(['Cajas', 'Medicamentos', 'Envases', 'Azúcar'])],
        ]);

        $proveedor->update($validated);
        $this->audit->log('UPDATE', 'proveedores', $proveedor->id);

        return response()->json([
            'message' => 'Proveedor actualizado correctamente.',
            'data' => $proveedor,
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $proveedor = Proveedor::findOrFail($id);
        $proveedor->delete();
        $this->audit->log('DELETE', 'proveedores', $id);

        return response()->json(['message' => 'Proveedor eliminado correctamente.']);
    }
}
