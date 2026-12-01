<?php

namespace App\Services;

use App\Models\Apiario;
use App\Models\Colmena;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ColmenaService
{
    public function __construct(private readonly AuditService $audit) {}

    /**
     * Create a hive atomically while enforcing RN-01 (capacidad_maxima) and RN-04 (reina).
     */
    public function crear(array $data): Colmena
    {
        return DB::transaction(function () use ($data) {
            /** @var Apiario $apiario */
            $apiario = Apiario::whereKey($data['id_apiario'])->lockForUpdate()->firstOrFail();

            if ($apiario->estado !== 'Activo' && ($data['estado'] ?? 'Activa') === 'Activa') {
                throw ValidationException::withMessages([
                    'id_apiario' => ['No se pueden asignar colmenas activas a un apiario inactivo.'],
                ]);
            }

            if (($data['estado'] ?? 'Activa') === 'Activa') {
                $activas = Colmena::where('id_apiario', $apiario->id)
                    ->where('estado', 'Activa')
                    ->lockForUpdate()
                    ->count();

                if ($activas >= $apiario->capacidad_maxima) {
                    throw ValidationException::withMessages([
                        'id_apiario' => ["RN-01: El apiario '{$apiario->nombre}' ya alcanzó su capacidad máxima de {$apiario->capacidad_maxima} colmenas activas."],
                    ]);
                }
            }

            $colmena = Colmena::create([
                'numero_colmena' => $data['numero_colmena'],
                'id_apiario' => $apiario->id,
                'genetica_reina' => $data['genetica_reina'],
                'anio_reina' => $data['anio_reina'],
                'estado' => $data['estado'] ?? 'Activa',
                'ultimo_tratamiento_varroa_at' => $data['ultimo_tratamiento_varroa_at'] ?? null,
                'estado_sanitario' => empty($data['ultimo_tratamiento_varroa_at']) ? 'Alerta Varroa' : 'Sana',
            ]);

            $this->audit->log('CREATE', 'colmenas', $colmena->id, [
                'id_apiario' => $apiario->id,
                'numero_colmena' => $colmena->numero_colmena,
            ]);

            return $colmena->load('apiario');
        });
    }

    public function actualizar(Colmena $colmena, array $data): Colmena
    {
        return DB::transaction(function () use ($colmena, $data) {
            $targetApiarioId = $data['id_apiario'] ?? $colmena->id_apiario;
            $targetEstado = $data['estado'] ?? $colmena->estado;

            /** @var Apiario $apiario */
            $apiario = Apiario::whereKey($targetApiarioId)->lockForUpdate()->firstOrFail();

            if ($targetEstado === 'Activa') {
                $activas = Colmena::where('id_apiario', $apiario->id)
                    ->where('estado', 'Activa')
                    ->where('id', '!=', $colmena->id)
                    ->lockForUpdate()
                    ->count();

                if ($activas >= $apiario->capacidad_maxima) {
                    throw ValidationException::withMessages([
                        'id_apiario' => ["RN-01: El apiario '{$apiario->nombre}' excedería su capacidad máxima de {$apiario->capacidad_maxima} colmenas activas."],
                    ]);
                }
            }

            $colmena->update($data);
            $this->audit->log('UPDATE', 'colmenas', $colmena->id, $data);

            return $colmena->fresh()->load('apiario');
        });
    }
}
