<?php

use App\Services\DatabaseBackupService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('app:backup-database {--tipo=auto}', function (DatabaseBackupService $backups) {
    $tipo = (string) $this->option('tipo');
    $result = $backups->createBackup($tipo === 'manual' ? 'manual' : 'auto');
    $this->info("Respaldo generado: {$result['archivo']} ({$result['tamano_kb']} KB, {$result['tablas']} tablas, {$result['registros']} registros).");
})->purpose('Genera un respaldo SQL seguro de la base de datos de Apiarios del Valle');

// Respaldo automático semanal todos los domingos a las 02:00 AM
Schedule::command('app:backup-database --tipo=auto')->weeklyOn(0, '02:00');
