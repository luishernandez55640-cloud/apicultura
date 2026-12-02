<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AuditService;
use App\Services\DatabaseBackupService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BackupController extends Controller
{
    public function __construct(
        private readonly DatabaseBackupService $backups,
        private readonly AuditService $audit
    ) {}

    /**
     * GET /api/auditoria/respaldos (Admin ONLY)
     * Verifica si corresponde generar el respaldo automático semanal y devuelve el historial.
     */
    public function index(): JsonResponse
    {
        $autoGenerado = $this->backups->ensureWeeklyBackupIfDue();
        $lista = $this->backups->listBackups();
        $ultimo = $lista[0] ?? null;
        $proximo = $ultimo
            ? Carbon::parse($ultimo['fecha_iso'])->addDays(7)->format('Y-m-d H:i')
            : now()->addDays(7)->format('Y-m-d H:i');

        return response()->json([
            'frecuencia' => 'Automático cada semana (cada 7 días / Domingos 02:00)',
            'retencion_maxima' => 12,
            'auto_generado_ahora' => $autoGenerado !== null,
            'ultimo_respaldo' => $ultimo['fecha'] ?? null,
            'proximo_respaldo_automatico' => $proximo,
            'data' => $lista,
        ]);
    }

    /**
     * POST /api/auditoria/respaldos (Admin ONLY)
     */
    public function store(): JsonResponse
    {
        $created = $this->backups->createBackup('manual');

        return response()->json([
            'message' => "Respaldo de base de datos generado correctamente ({$created['archivo']}).",
            'data' => $created,
        ], 201);
    }

    /**
     * GET /api/auditoria/respaldos/{archivo} (Admin ONLY)
     */
    public function download(string $archivo): BinaryFileResponse|JsonResponse
    {
        $path = $this->backups->resolveSafePath($archivo);
        if ($path === null) {
            return response()->json(['message' => 'Respaldo no encontrado o nombre inválido.'], 404);
        }

        $this->audit->log('BACKUP_DOWNLOADED', 'backups', null, ['archivo' => basename($path)]);

        return response()->download($path, basename($path), [
            'Content-Type' => 'application/sql; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
        ]);
    }

    /**
     * DELETE /api/auditoria/respaldos/{archivo} (Admin ONLY)
     */
    public function destroy(string $archivo): JsonResponse
    {
        $path = $this->backups->resolveSafePath($archivo);
        if ($path === null) {
            return response()->json(['message' => 'Respaldo no encontrado o nombre inválido.'], 404);
        }

        $name = basename($path);
        @unlink($path);
        $this->audit->log('BACKUP_DELETED', 'backups', null, ['archivo' => $name]);

        return response()->json(['message' => "Respaldo {$name} eliminado correctamente."]);
    }
}
