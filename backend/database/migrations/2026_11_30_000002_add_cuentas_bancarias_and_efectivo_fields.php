<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cuentas_bancarias')) {
            Schema::create('cuentas_bancarias', function (Blueprint $table) {
                $table->id();
                $table->string('banco', 80);
                $table->string('codigo_banxico', 3)->default('012');
                $table->string('titular', 150);
                $table->string('clabe', 18)->unique();
                $table->string('cuenta', 30)->nullable();
                $table->string('convenio_cie', 30)->nullable();
                $table->boolean('activa')->default(true);
                $table->boolean('principal')->default(false);
                $table->timestamps();
            });

            // Cuentas iniciales con CLABEs matemáticamente válidas (Banxico) listas para sustituir por las reales
            $now = now();
            DB::table('cuentas_bancarias')->insert([
                [
                    'banco' => 'BBVA México',
                    'codigo_banxico' => '012',
                    'titular' => 'Apiarios del Valle S.P.R. de R.L.',
                    'clabe' => '012290001234567899',
                    'cuenta' => '0154896321',
                    'convenio_cie' => null,
                    'activa' => true,
                    'principal' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'banco' => 'Banorte',
                    'codigo_banxico' => '072',
                    'titular' => 'Apiarios del Valle S.P.R. de R.L.',
                    'clabe' => '072290009876543213',
                    'cuenta' => '0987654321',
                    'convenio_cie' => null,
                    'activa' => true,
                    'principal' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'banco' => 'Santander México',
                    'codigo_banxico' => '014',
                    'titular' => 'Apiarios del Valle S.P.R. de R.L.',
                    'clabe' => '014290005551234566',
                    'cuenta' => '6550123456',
                    'convenio_cie' => null,
                    'activa' => true,
                    'principal' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
        }

        Schema::table('ventas', function (Blueprint $table) {
            if (! Schema::hasColumn('ventas', 'id_cuenta_bancaria')) {
                $table->foreignId('id_cuenta_bancaria')
                    ->nullable()
                    ->after('referencia_pago')
                    ->constrained('cuentas_bancarias')
                    ->nullOnDelete();
                $table->decimal('monto_recibido', 12, 2)->nullable()->after('total');
                $table->decimal('cambio', 12, 2)->nullable()->after('monto_recibido');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ventas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_cuenta_bancaria');
            $table->dropColumn(['monto_recibido', 'cambio']);
        });
        Schema::dropIfExists('cuentas_bancarias');
    }
};
