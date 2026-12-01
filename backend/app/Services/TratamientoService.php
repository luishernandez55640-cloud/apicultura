<?php

namespace App\Services;

use App\Models\Colmena;
use App\Models\Tratamiento;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class TratamientoService
{
    public function __construct(private readonly AuditService $audit) {}

    /**
     * Atomically record a treatment and update hive sanitary status (RG-02, RF-03, RN-02).
     */
    public function registrar(array $data, int $userId): Tratamiento
    {
        return DB::transaction(function () use ($data, $userId) {
            /** @var Colmena $colmena */
            $colmena = Colmena::whereKey($data['id_colmena'])->lockForUpdate()->firstOrFail();

            $tratamiento = Tratamiento::create([
                'id_colmena' => $colmena->id,
                'user_id' => $userId,
                'enfermedad' => $data['enfermedad'],
                'medicamento' => $data['medicamento'],
                'fecha_aplicacion' => $data['fecha_aplicacion'],
                'fecha_retiro' => $data['fecha_retiro'],
                'observaciones' => $data['observaciones'] ?? null,
            ]);

            $isVarroa = str_contains(mb_strtolower($data['enfermedad']), 'varroa');
            $fechaApp = Carbon::parse($data['fecha_aplicacion']);
            $fechaRetiro = Carbon::parse($data['fecha_retiro']);

            if ($isVarroa) {
                if (! $colmena->ultimo_tratamiento_varroa_at || $fechaApp->greaterThanOrEqualTo($colmena->ultimo_tratamiento_varroa_at)) {
                    $colmena->ultimo_tratamiento_varroa_at = $fechaApp->toDateString();
                }
            }

            $colmena->estado_sanitario = $fechaRetiro->isFuture() ? 'En tratamiento' : 'Sana';
            $colmena->save();

            $this->audit->log('CREATE', 'tratamientos', $tratamiento->id, [
                'id_colmena' => $colmena->id,
                'enfermedad' => $tratamiento->enfermedad,
            ]);

            return $tratamiento->load(['colmena.apiario', 'usuario:id,nombre,usuario']);
        });
    }

    public function actualizar(int $id, array $data): Tratamiento
    {
        return DB::transaction(function () use ($id, $data) {
            $tratamiento = Tratamiento::findOrFail($id);
            $oldColmenaId = $tratamiento->id_colmena;

            $tratamiento->update([
                'id_colmena' => $data['id_colmena'],
                'enfermedad' => $data['enfermedad'],
                'medicamento' => $data['medicamento'],
                'fecha_aplicacion' => $data['fecha_aplicacion'],
                'fecha_retiro' => $data['fecha_retiro'],
                'observaciones' => $data['observaciones'] ?? null,
            ]);

            $this->recalcularEstadoColmena($tratamiento->id_colmena);
            if ($oldColmenaId !== $tratamiento->id_colmena) {
                $this->recalcularEstadoColmena($oldColmenaId);
            }

            $this->audit->log('UPDATE', 'tratamientos', $tratamiento->id, [
                'id_colmena' => $tratamiento->id_colmena,
                'enfermedad' => $tratamiento->enfermedad,
                'fecha_retiro' => $tratamiento->fecha_retiro,
            ]);

            return $tratamiento->load(['colmena.apiario', 'usuario:id,nombre,usuario']);
        });
    }

    public function eliminar(int $id): void
    {
        DB::transaction(function () use ($id) {
            $tratamiento = Tratamiento::findOrFail($id);
            $colmenaId = $tratamiento->id_colmena;
            $enfermedad = $tratamiento->enfermedad;

            $tratamiento->delete();
            $this->recalcularEstadoColmena($colmenaId);

            $this->audit->log('DELETE', 'tratamientos', $id, [
                'id_colmena' => $colmenaId,
                'enfermedad' => $enfermedad,
            ]);
        });
    }

    private function recalcularEstadoColmena(int $colmenaId): void
    {
        $colmena = Colmena::whereKey($colmenaId)->lockForUpdate()->first();
        if (! $colmena) {
            return;
        }

        $ultimoVarroa = Tratamiento::where('id_colmena', $colmenaId)
            ->whereRaw('LOWER(enfermedad) LIKE ?', ['%varroa%'])
            ->max('fecha_aplicacion');

        $enTratamiento = Tratamiento::where('id_colmena', $colmenaId)
            ->whereDate('fecha_retiro', '>', Carbon::today()->toDateString())
            ->exists();

        $colmena->ultimo_tratamiento_varroa_at = $ultimoVarroa;
        $colmena->estado_sanitario = $enTratamiento ? 'En tratamiento' : 'Sana';
        $colmena->save();
    }
}
