<?php

namespace App\Services;

use App\Models\Apiario;
use App\Models\CatalogoInsumo;
use App\Models\Cosecha;
use App\Models\Inventario;
use App\Models\Tratamiento;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CosechaService
{
    public function __construct(private readonly AuditService $audit) {}

    /**
     * Atomically record harvest (RN-05), enforce SENASICA withdrawal lock,
     * and optionally increment matching finished-product stock (RG-02).
     */
    public function registrar(array $data, int $userId): Cosecha
    {
        return DB::transaction(function () use ($data, $userId) {
            $apiario = Apiario::findOrFail($data['id_apiario']);

            // Inocuidad SENASICA: bloquear cosecha si hay colmenas activas en periodo de retiro de medicamento
            $enRetiro = Tratamiento::query()
                ->join('colmenas', 'colmenas.id', '=', 'tratamientos.id_colmena')
                ->where('colmenas.id_apiario', $apiario->id)
                ->where('colmenas.estado', 'Activa')
                ->whereDate('tratamientos.fecha_aplicacion', '<=', $data['fecha'])
                ->whereDate('tratamientos.fecha_retiro', '>=', $data['fecha'])
                ->select('colmenas.numero_colmena', 'tratamientos.medicamento', 'tratamientos.fecha_retiro')
                ->get();

            if ($enRetiro->isNotEmpty()) {
                $detalle = $enRetiro
                    ->map(fn ($r) => "{$r->numero_colmena} ({$r->medicamento}, retiro hasta {$r->fecha_retiro})")
                    ->implode(', ');

                throw ValidationException::withMessages([
                    'id_apiario' => ["Inocuidad SENASICA: No se puede cosechar en '{$apiario->nombre}' porque tiene colmenas en periodo de retiro: {$detalle}."],
                ]);
            }

            $cosecha = Cosecha::create([
                'id_apiario' => $apiario->id,
                'user_id' => $userId,
                'fecha' => $data['fecha'],
                'producto' => $data['producto'],
                'cantidad_kg' => round((float) $data['cantidad_kg'], 2),
                'porcentaje_humedad' => isset($data['porcentaje_humedad']) && $data['porcentaje_humedad'] !== ''
                    ? round((float) $data['porcentaje_humedad'], 2)
                    : null,
                'temporada' => $data['temporada'],
                'origen_floral' => $data['origen_floral'] ?? null,
                'lote' => $data['lote'] ?? ('LOTE-'.now()->format('Ymd').'-A'.$apiario->id),
                'observaciones' => $data['observaciones'] ?? null,
            ]);

            // Sync with finished goods inventory if a matching catalog item exists
            $articulo = CatalogoInsumo::where('categoria', 'Producto Terminado')
                ->where('nombre', 'like', $data['producto'].'%')
                ->first();

            if ($articulo) {
                $inventario = Inventario::where('id_articulo', $articulo->id)->lockForUpdate()->first();
                if ($inventario) {
                    $nuevoStock = round($inventario->cantidad_disponible + (float) $data['cantidad_kg'], 2);
                    $inventario->update([
                        'cantidad_disponible' => $nuevoStock,
                        'alerta_stock' => $nuevoStock <= $inventario->stock_minimo,
                    ]);
                }
            }

            $this->audit->log('CREATE', 'cosechas', $cosecha->id, [
                'id_apiario' => $cosecha->id_apiario,
                'producto' => $cosecha->producto,
                'cantidad_kg' => $cosecha->cantidad_kg,
                'porcentaje_humedad' => $cosecha->porcentaje_humedad,
                'lote' => $cosecha->lote,
            ]);

            return $cosecha->load(['apiario', 'usuario:id,nombre,usuario']);
        });
    }

    /**
     * Atomically delete a harvest and reverse its stock addition in inventory.
     */
    public function eliminar(int $id): void
    {
        DB::transaction(function () use ($id) {
            $cosecha = Cosecha::findOrFail($id);

            $articulo = CatalogoInsumo::where('categoria', 'Producto Terminado')
                ->where('nombre', 'like', $cosecha->producto.'%')
                ->first();

            if ($articulo) {
                $inventario = Inventario::where('id_articulo', $articulo->id)->lockForUpdate()->first();
                if ($inventario) {
                    if ($inventario->cantidad_disponible < $cosecha->cantidad_kg) {
                        throw ValidationException::withMessages([
                            'cosecha' => ["No se puede anular esta cosecha de {$cosecha->cantidad_kg} kg porque parte de ese stock ya fue vendido o descontado (stock actual: {$inventario->cantidad_disponible})."],
                        ]);
                    }

                    $nuevoStock = round($inventario->cantidad_disponible - (float) $cosecha->cantidad_kg, 2);
                    $inventario->update([
                        'cantidad_disponible' => $nuevoStock,
                        'alerta_stock' => $nuevoStock <= $inventario->stock_minimo,
                    ]);
                }
            }

            $snapshot = [
                'id_apiario' => $cosecha->id_apiario,
                'producto' => $cosecha->producto,
                'cantidad_kg' => $cosecha->cantidad_kg,
                'lote' => $cosecha->lote,
            ];

            $cosecha->delete();
            $this->audit->log('DELETE', 'cosechas', $id, $snapshot);
        });
    }
}
