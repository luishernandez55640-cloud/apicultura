<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Servicio seguro de respaldos semanales (automáticos y manuales) de la base de datos.
 * Genera archivos .sql puros vía PDO/Eloquent sin depender de binarios externos (funciona en Railway MySQL, XAMPP y SQLite).
 */
class DatabaseBackupService
{
    public const BACKUP_FILENAME_REGEX = '/^respaldo_(auto|manual)_\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}\.sql$/';

    private const MAX_RETENTION = 12;

    /**
     * Tablas operativas y de auditoría respaldadas (excluye tokens efímeros de recuperación/revocación por seguridad).
     */
    private const TABLES = [
        'users',
        'apiarios',
        'colmenas',
        'historial_reinas',
        'inspecciones',
        'medicamentos',
        'tratamientos',
        'alimentaciones',
        'cosechas',
        'catalogo_insumos',
        'inventario',
        'clientes',
        'cuentas_bancarias',
        'ventas',
        'venta_detalles',
        'proveedores',
        'gastos',
        'solicitudes_arco',
        'audit_logs',
    ];

    public function __construct(private readonly AuditService $audit) {}

    public function directory(): string
    {
        $dir = storage_path('app/private/backups');
        if (! is_dir($dir)) {
            File::makeDirectory($dir, 0770, true);
        }

        return $dir;
    }

    /**
     * Crea un respaldo semanal automático si han pasado >= 7 días desde el último respaldo (o si no existe ninguno).
     *
     * @return array<string, mixed>|null
     */
    public function ensureWeeklyBackupIfDue(): ?array
    {
        return Cache::lock('db_weekly_backup_lock', 30)->get(function () {
            $existing = $this->listBackups();
            if (! empty($existing)) {
                $latestDate = Carbon::parse($existing[0]['fecha_iso']);
                if ($latestDate->greaterThan(now()->subDays(7))) {
                    return null;
                }
            }

            return $this->createBackup('auto');
        });
    }

    /**
     * Genera un respaldo .sql completo en storage/app/private/backups/ y aplica retención máxima.
     *
     * @return array<string, mixed>
     */
    public function createBackup(string $tipo = 'manual'): array
    {
        $safeTipo = $tipo === 'auto' ? 'auto' : 'manual';
        $dir = $this->directory();
        $timestamp = now()->format('Y-m-d_H-i-s');
        $filename = "respaldo_{$safeTipo}_{$timestamp}.sql";
        $fullPath = $dir.DIRECTORY_SEPARATOR.$filename;

        $pdo = DB::connection()->getPdo();
        $driver = DB::getDriverName();
        $exportedTables = 0;
        $totalRows = 0;

        $lines = [
            '-- ==========================================================================',
            '-- APIARIOS DEL VALLE - RESPALDO OFICIAL DE BASE DE DATOS',
            '-- Fecha UTC: '.now()->utc()->toIso8601String(),
            "-- Tipo: {$safeTipo} | Motor: {$driver}",
            '-- ==========================================================================',
            '',
        ];

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $lines[] = 'SET FOREIGN_KEY_CHECKS=0;';
            $lines[] = 'SET SQL_MODE="NO_AUTO_VALUE_ON_ZERO";';
            $lines[] = '';
        }

        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $exportedTables++;
            $rows = DB::table($table)->get();
            $lines[] = "-- Tabla: `{$table}` ({$rows->count()} registros)";

            foreach ($rows as $row) {
                $arr = (array) $row;
                if (empty($arr)) {
                    continue;
                }

                $cols = implode(', ', array_map(fn ($c) => "`{$c}`", array_keys($arr)));
                $vals = implode(', ', array_map(function ($val) use ($pdo) {
                    if ($val === null) {
                        return 'NULL';
                    }
                    if (is_bool($val)) {
                        return $val ? '1' : '0';
                    }
                    if (is_int($val) || is_float($val)) {
                        return (string) $val;
                    }

                    return $pdo->quote((string) $val);
                }, array_values($arr)));

                $lines[] = "INSERT INTO `{$table}` ({$cols}) VALUES ({$vals});";
                $totalRows++;
            }

            $lines[] = '';
        }

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $lines[] = 'SET FOREIGN_KEY_CHECKS=1;';
        }

        $content = implode("\n", $lines)."\n";
        File::put($fullPath, $content);
        @chmod($fullPath, 0640);

        $this->enforceRetention();

        $sizeBytes = filesize($fullPath) ?: 0;
        $sha256 = hash_file('sha256', $fullPath) ?: '';

        $this->audit->log(
            $safeTipo === 'auto' ? 'BACKUP_AUTO_CREATED' : 'BACKUP_CREATED',
            'backups',
            null,
            [
                'archivo' => $filename,
                'tipo' => $safeTipo,
                'tablas' => $exportedTables,
                'registros' => $totalRows,
                'tamano_bytes' => $sizeBytes,
            ]
        );

        return [
            'archivo' => $filename,
            'tipo' => $safeTipo === 'auto' ? 'Automático (Semanal)' : 'Manual',
            'tipo_clave' => $safeTipo,
            'fecha' => now()->format('Y-m-d H:i:s'),
            'fecha_iso' => now()->toIso8601String(),
            'tamano_kb' => round($sizeBytes / 1024, 2),
            'tablas' => $exportedTables,
            'registros' => $totalRows,
            'sha256' => substr($sha256, 0, 16),
        ];
    }

    /**
     * Lista todos los respaldos válidos ordenados del más reciente al más antiguo.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listBackups(): array
    {
        $dir = $this->directory();
        $files = File::files($dir);
        $list = [];

        foreach ($files as $file) {
            $name = $file->getFilename();
            if (preg_match(self::BACKUP_FILENAME_REGEX, $name, $m) !== 1) {
                continue;
            }

            $mtime = Carbon::createFromTimestamp($file->getMTime());
            $sizeBytes = $file->getSize();
            $sha256 = hash_file('sha256', $file->getPathname()) ?: '';

            $list[] = [
                'archivo' => $name,
                'tipo' => $m[1] === 'auto' ? 'Automático (Semanal)' : 'Manual',
                'tipo_clave' => $m[1],
                'fecha' => $mtime->format('Y-m-d H:i:s'),
                'fecha_iso' => $mtime->toIso8601String(),
                'tamano_kb' => round($sizeBytes / 1024, 2),
                'sha256' => substr($sha256, 0, 16),
                '_ts' => $mtime->timestamp,
            ];
        }

        usort($list, fn ($a, $b) => $b['_ts'] <=> $a['_ts']);

        return array_map(function ($item) {
            unset($item['_ts']);

            return $item;
        }, $list);
    }

    /**
     * Resuelve de forma segura la ruta absoluta de un respaldo validando contra Path Traversal.
     */
    public function resolveSafePath(string $filename): ?string
    {
        $base = basename($filename);
        if (preg_match(self::BACKUP_FILENAME_REGEX, $base) !== 1) {
            return null;
        }

        $dir = realpath($this->directory());
        $target = realpath($this->directory().DIRECTORY_SEPARATOR.$base);

        if ($dir === false || $target === false || ! str_starts_with($target, $dir.DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $target;
    }

    private function enforceRetention(): void
    {
        $backups = $this->listBackups();
        if (count($backups) <= self::MAX_RETENTION) {
            return;
        }

        $toDelete = array_slice($backups, self::MAX_RETENTION);
        foreach ($toDelete as $old) {
            $path = $this->resolveSafePath($old['archivo']);
            if ($path !== null && is_file($path)) {
                @unlink($path);
            }
        }
    }
}
