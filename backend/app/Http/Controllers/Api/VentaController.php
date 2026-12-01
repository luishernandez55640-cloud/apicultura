<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreVentaRequest;
use App\Http\Resources\VentaResource;
use App\Models\Venta;
use App\Services\AuditService;
use App\Services\VentaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VentaController extends Controller
{
    public function __construct(
        private readonly VentaService $ventaService,
        private readonly AuditService $audit
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = Venta::with([
            'cliente:id,nombre,tipo_cliente',
            'cuentaBancaria:id,banco,clabe,titular',
            'detalles.articulo:id,nombre,unidad_medida',
            'usuario:id,nombre,usuario',
        ]);

        if ($estado = $request->query('estado_pagos')) {
            if (in_array($estado, ['Pendiente', 'Pagado'], true)) {
                $query->where('estado_pagos', $estado);
            }
        }

        if ($metodo = $request->query('metodo_pago')) {
            $allowed = ['Efectivo', 'Transferencia bancaria', 'Tarjeta de crédito/débito', 'PayPal', 'OXXO / Depósito'];
            if (in_array($metodo, $allowed, true)) {
                $query->where('metodo_pago', $metodo);
            }
        }

        if ($clienteId = $request->query('id_cliente')) {
            $query->where('id_cliente', (int) $clienteId);
        }

        if ($desde = $request->query('desde')) {
            if (is_string($desde) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) {
                $query->whereDate('fecha', '>=', $desde);
            }
        }

        if ($hasta = $request->query('hasta')) {
            if (is_string($hasta) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) {
                $query->whereDate('fecha', '<=', $hasta);
            }
        }

        return response()->json([
            'data' => VentaResource::collection($query->orderByDesc('fecha')->orderByDesc('id')->get()),
        ]);
    }

    /**
     * POST /api/ventas (RF-05 + RG-02 + RN-03)
     */
    public function store(StoreVentaRequest $request): JsonResponse
    {
        $venta = $this->ventaService->registrar(
            $request->validated(),
            $request->user()->id,
            $request->user()->hasRole('Administrador')
        );

        return response()->json([
            'message' => 'Venta registrada correctamente.',
            'id_venta' => $venta->id,
            'total' => $venta->total,
            'data' => new VentaResource($venta),
        ], 201);
    }

    public function updateEstado(Request $request, int $id): JsonResponse
    {
        $venta = Venta::findOrFail($id);
        $validated = $request->validate([
            'estado_pagos' => ['required', Rule::in(['Pendiente', 'Pagado'])],
            'referencia_pago' => ['nullable', 'string', 'max:100'],
        ]);

        // CFF Art. 29-A: una venta con CFDI timbrado y pagado no puede revertirse a Pendiente sin cancelación SAT
        if (! empty($venta->folio_fiscal_uuid) && $venta->estado_pagos === 'Pagado' && $validated['estado_pagos'] === 'Pendiente') {
            return response()->json([
                'message' => "CFF Art. 29-A: No se puede revertir a Pendiente una venta con CFDI timbrado (UUID: {$venta->folio_fiscal_uuid}).",
            ], 422);
        }

        $updateData = ['estado_pagos' => $validated['estado_pagos']];
        if (! empty($validated['referencia_pago'])) {
            $updateData['referencia_pago'] = trim($validated['referencia_pago']);
        }

        // CFF Art. 29-A: si aún no está timbrado (sin UUID), sincronizar claves SAT PUE/PPD y forma de pago
        if (empty($venta->folio_fiscal_uuid)) {
            if ($validated['estado_pagos'] === 'Pagado') {
                $updateData['metodo_pago_sat'] = 'PUE';
                $updateData['forma_pago_sat'] = match ($venta->metodo_pago) {
                    'Efectivo', 'OXXO / Depósito' => '01',
                    'Transferencia bancaria', 'PayPal' => '03',
                    'Tarjeta de crédito/débito' => '04',
                    default => '99',
                };
            } else {
                $updateData['metodo_pago_sat'] = 'PPD';
                $updateData['forma_pago_sat'] = '99';
            }
        }

        $venta->update($updateData);
        $this->audit->log('UPDATE', 'ventas', $venta->id, $updateData);

        return response()->json([
            'message' => 'Estado de pago actualizado.',
            'data' => $venta->load(['cliente', 'cuentaBancaria', 'detalles.articulo']),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $this->ventaService->anular($id);

        return response()->json([
            'message' => 'Venta anulada y stock devuelto al inventario correctamente.',
        ]);
    }
}
