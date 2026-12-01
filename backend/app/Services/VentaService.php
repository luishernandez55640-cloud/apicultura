<?php

namespace App\Services;

use App\Models\CatalogoInsumo;
use App\Models\Cliente;
use App\Models\Inventario;
use App\Models\Venta;
use App\Models\VentaDetalle;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VentaService
{
    public function __construct(private readonly AuditService $audit) {}

    /**
     * Atomically create a sale, calculate total strictly server-side,
     * lock and deduct inventory (RG-02, RF-05, RN-03).
     */
    public function registrar(array $data, int $userId, bool $allowPriceOverride = false): Venta
    {
        return DB::transaction(function () use ($data, $userId, $allowPriceOverride) {
            // Sort items by article ID to prevent deadlocks under concurrent transactions
            $items = collect($data['productos'])->sortBy('id')->values();

            $lineItems = [];
            $totalCalculado = 0.0;
            $priceOverrides = [];

            foreach ($items as $item) {
                $articuloId = (int) $item['id'];
                $cantidad = round((float) $item['cantidad'], 2);

                /** @var CatalogoInsumo $articulo */
                $articulo = CatalogoInsumo::findOrFail($articuloId);

                /** @var Inventario|null $inventario */
                $inventario = Inventario::where('id_articulo', $articuloId)
                    ->lockForUpdate()
                    ->first();

                if (! $inventario || $inventario->cantidad_disponible < $cantidad) {
                    $disponible = $inventario ? $inventario->cantidad_disponible : 0;
                    throw ValidationException::withMessages([
                        'productos' => ["RN-03: Stock insuficiente para '{$articulo->nombre}'. Disponible: {$disponible}, solicitado: {$cantidad}."],
                    ]);
                }

                // Server-side price authority (CWE-472): solo Administrador puede modificar el precio de catálogo
                $precioCatalogo = round((float) $articulo->precio_referencia, 2);
                $precioSolicitado = isset($item['precio_unitario']) ? round((float) $item['precio_unitario'], 2) : $precioCatalogo;

                if ($precioCatalogo > 0 && ! $allowPriceOverride) {
                    $precioUnitario = $precioCatalogo;
                } else {
                    $precioUnitario = $precioSolicitado > 0 ? $precioSolicitado : $precioCatalogo;
                    if ($precioCatalogo > 0 && abs($precioUnitario - $precioCatalogo) > 0.009) {
                        $priceOverrides[] = [
                            'id_articulo' => $articuloId,
                            'catalogo' => $precioCatalogo,
                            'aplicado' => $precioUnitario,
                        ];
                    }
                }

                $subtotal = round($cantidad * $precioUnitario, 2);
                $totalCalculado = round($totalCalculado + $subtotal, 2);

                // Deduct stock atomically
                $nuevoStock = round($inventario->cantidad_disponible - $cantidad, 2);
                $inventario->update([
                    'cantidad_disponible' => $nuevoStock,
                    'alerta_stock' => $nuevoStock <= $inventario->stock_minimo,
                ]);

                $lineItems[] = [
                    'id_articulo' => $articuloId,
                    'cantidad' => $cantidad,
                    'precio_unitario' => $precioUnitario,
                    'subtotal' => $subtotal,
                ];
            }

            $cliente = Cliente::findOrFail($data['id_cliente']);
            $requiereFactura = (bool) ($data['requiere_factura'] ?? false);

            if ($requiereFactura && (empty($cliente->rfc) || empty($cliente->regimen_fiscal) || empty($cliente->codigo_postal))) {
                throw ValidationException::withMessages([
                    'requiere_factura' => [
                        "SAT CFDI 4.0: El cliente '{$cliente->nombre}' necesita tener registrados RFC, Régimen Fiscal y Código Postal antes de facturar.",
                    ],
                ]);
            }

            $estadoPago = $data['estado_pagos'] ?? 'Pendiente';
            $metodoPago = $data['metodo_pago'] ?? 'Efectivo';
            $montoRecibido = null;
            $cambio = null;

            if ($metodoPago === 'Efectivo' && isset($data['monto_recibido']) && $data['monto_recibido'] !== '') {
                $montoRecibido = round((float) $data['monto_recibido'], 2);
                if ($estadoPago === 'Pagado' && $montoRecibido + 0.001 < $totalCalculado) {
                    throw ValidationException::withMessages([
                        'monto_recibido' => ["Efectivo insuficiente: el cliente entregó \${$montoRecibido} y el total es \${$totalCalculado}."],
                    ]);
                }
                $cambio = max(0.0, round($montoRecibido - $totalCalculado, 2));
            }

            $metodoPagoSat = $estadoPago === 'Pagado' ? 'PUE' : 'PPD';
            $formaPagoSat = $estadoPago === 'Pendiente'
                ? '99'
                : match ($metodoPago) {
                    'Efectivo', 'OXXO / Depósito' => '01',
                    'Transferencia bancaria', 'PayPal' => '03',
                    'Tarjeta de crédito/débito' => '04',
                    default => '99',
                };

            $venta = Venta::create([
                'id_cliente' => $cliente->id,
                'user_id' => $userId,
                'fecha' => $data['fecha'],
                'total' => $totalCalculado,
                'monto_recibido' => $montoRecibido,
                'cambio' => $cambio,
                'metodo_pago' => $metodoPago,
                'referencia_pago' => $data['referencia_pago'] ?? null,
                'id_cuenta_bancaria' => $data['id_cuenta_bancaria'] ?? null,
                'estado_pagos' => $estadoPago,
                'requiere_factura' => $requiereFactura,
                'forma_pago_sat' => $formaPagoSat,
                'metodo_pago_sat' => $metodoPagoSat,
                'uso_cfdi' => $data['uso_cfdi'] ?? $cliente->uso_cfdi ?? ($requiereFactura ? 'G03' : 'S01'),
            ]);

            foreach ($lineItems as $line) {
                VentaDetalle::create([
                    'id_venta' => $venta->id,
                    ...$line,
                ]);
            }

            $auditMeta = [
                'id_cliente' => $venta->id_cliente,
                'total' => $venta->total,
                'items_count' => count($lineItems),
            ];
            if (! empty($priceOverrides)) {
                $auditMeta['price_overrides'] = $priceOverrides;
            }
            $this->audit->log('CREATE', 'ventas', $venta->id, $auditMeta);

            return $venta->load(['cliente', 'cuentaBancaria', 'detalles.articulo', 'usuario:id,nombre,usuario']);
        });
    }

    /**
     * Atomically cancel/delete a sale and restore every line item's stock to inventory.
     */
    public function anular(int $id): void
    {
        DB::transaction(function () use ($id) {
            $venta = Venta::with('detalles')->lockForUpdate()->findOrFail($id);

            // CFF Art. 29-A y Art. 30: un CFDI timbrado no puede borrarse físicamente sin acuse de cancelación SAT
            if (! empty($venta->folio_fiscal_uuid)) {
                throw ValidationException::withMessages([
                    'venta' => ["CFF Art. 29-A: No se puede eliminar una venta con CFDI timbrado (UUID: {$venta->folio_fiscal_uuid}). Debe cancelarse ante el SAT mediante su PAC."],
                ]);
            }

            foreach ($venta->detalles->sortBy('id_articulo') as $detalle) {
                $inventario = Inventario::where('id_articulo', $detalle->id_articulo)
                    ->lockForUpdate()
                    ->first();

                if ($inventario) {
                    $nuevoStock = round($inventario->cantidad_disponible + (float) $detalle->cantidad, 2);
                    $inventario->update([
                        'cantidad_disponible' => $nuevoStock,
                        'alerta_stock' => $nuevoStock <= $inventario->stock_minimo,
                    ]);
                }
            }

            $snapshot = [
                'id_cliente' => $venta->id_cliente,
                'total' => $venta->total,
                'fecha' => $venta->fecha?->format('Y-m-d'),
                'items_restored' => $venta->detalles->count(),
            ];

            $venta->delete();
            $this->audit->log('CANCEL_VENTA', 'ventas', $id, $snapshot);
        });
    }
}
