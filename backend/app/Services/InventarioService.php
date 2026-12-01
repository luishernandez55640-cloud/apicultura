<?php

namespace App\Services;

use App\Models\Inventario;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventarioService
{
    public function __construct(private readonly AuditService $audit) {}

    /**
     * Atomically update inventory with pessimistic lock, enforcing RN-03.
     */
    public function actualizar(int $inventarioId, array $data): Inventario
    {
        return DB::transaction(function () use ($inventarioId, $data) {
            /** @var Inventario $inv */
            $inv = Inventario::whereKey($inventarioId)->lockForUpdate()->firstOrFail();

            $nuevaCantidad = $inv->cantidad_disponible;

            if (isset($data['tipo_movimiento']) && isset($data['delta'])) {
                $delta = (float) $data['delta'];
                if ($data['tipo_movimiento'] === 'salida') {
                    if ($delta > $inv->cantidad_disponible) {
                        throw ValidationException::withMessages([
                            'delta' => ["RN-03: Salida rechazada. Stock disponible ({$inv->cantidad_disponible}) es menor que la cantidad solicitada ({$delta})."],
                        ]);
                    }
                    $nuevaCantidad = round($inv->cantidad_disponible - $delta, 2);
                } elseif ($data['tipo_movimiento'] === 'entrada') {
                    $nuevaCantidad = round($inv->cantidad_disponible + $delta, 2);
                }
            } elseif (array_key_exists('cantidad_disponible', $data)) {
                $nuevaCantidad = round((float) $data['cantidad_disponible'], 2);
            }

            if ($nuevaCantidad < 0) {
                throw ValidationException::withMessages([
                    'cantidad_disponible' => ['RN-03: La cantidad disponible no puede ser negativa.'],
                ]);
            }

            $stockMinimo = array_key_exists('stock_minimo', $data)
                ? round((float) $data['stock_minimo'], 2)
                : $inv->stock_minimo;

            $alertaStock = $nuevaCantidad <= $stockMinimo;

            $inv->update([
                'cantidad_disponible' => $nuevaCantidad,
                'stock_minimo' => $stockMinimo,
                'alerta_stock' => $alertaStock,
            ]);

            $this->audit->log('UPDATE', 'inventario', $inv->id, [
                'cantidad_disponible' => $nuevaCantidad,
                'stock_minimo' => $stockMinimo,
                'alerta_stock' => $alertaStock,
            ]);

            return $inv->fresh()->load('articulo');
        });
    }
}
