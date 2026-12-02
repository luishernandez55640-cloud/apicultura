<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE alimentaciones MODIFY COLUMN tipo VARCHAR(100) NOT NULL DEFAULT 'Jarabe'");
        } elseif ($driver === 'pgsql') {
            DB::statement("ALTER TABLE alimentaciones ALTER COLUMN tipo TYPE VARCHAR(100)");
        }
        // SQLite ya almacena columnas enum como TEXT sin restricción rígida en ALTER
    }

    public function down(): void
    {
        // No revertimos a ENUM para evitar pérdida de datos en tipos personalizados
    }
};
