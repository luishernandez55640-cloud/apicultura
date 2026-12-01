<?php

namespace App\Services;

use App\Models\Colmena;
use App\Models\HistorialReina;
use Illuminate\Support\Facades\DB;

class ReinaService
{
    public function __construct(private readonly AuditService $audit) {}

    /**
     * Atomically record a new queen (replacement or introduction),
     * mark previous active queen as Reemplazada, and sync colmenas (RN-04).
     */
    public function registrar(array $data, int $userId): HistorialReina
    {
        return DB::transaction(function () use ($data, $userId) {
            /** @var Colmena $colmena */
            $colmena = Colmena::whereKey($data['id_colmena'])->lockForUpdate()->firstOrFail();

            // Marcar reina activa anterior como Reemplazada
            HistorialReina::where('id_colmena', $colmena->id)
                ->where('estado', 'Activa')
                ->update([
                    'estado' => 'Reemplazada',
                    'motivo_cambio' => $data['motivo_cambio'] ?? 'Recambio programado de reina',
                ]);

            $anio = (int) $data['anio_nacimiento'];
            $color = $data['color_marca'] ?? HistorialReina::colorPorAnio($anio);

            $reina = HistorialReina::create([
                'id_colmena' => $colmena->id,
                'user_id' => $userId,
                'genetica' => $data['genetica'],
                'anio_nacimiento' => $anio,
                'color_marca' => $color,
                'origen' => $data['origen'],
                'criadero_proveedor' => $data['criadero_proveedor'] ?? null,
                'fecha_introduccion' => $data['fecha_introduccion'],
                'estado' => 'Activa',
                'motivo_cambio' => $data['motivo_cambio'] ?? null,
                'observaciones' => $data['observaciones'] ?? null,
            ]);

            // Sincronizar automáticamente genética y año en la tabla colmenas (RN-04 + Dashboard)
            $colmena->update([
                'genetica_reina' => $reina->genetica,
                'anio_reina' => $reina->anio_nacimiento,
            ]);

            $this->audit->log('CREATE', 'historial_reinas', $reina->id, [
                'id_colmena' => $colmena->id,
                'genetica' => $reina->genetica,
                'anio_nacimiento' => $reina->anio_nacimiento,
                'color_marca' => $reina->color_marca,
            ]);

            return $reina->load(['colmena.apiario', 'usuario:id,nombre,usuario']);
        });
    }
}
