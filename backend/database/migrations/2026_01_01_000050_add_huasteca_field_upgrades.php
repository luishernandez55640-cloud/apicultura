<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('apiarios', function (Blueprint $table) {
            $table->enum('tipo_acceso', ['Camioneta 4x2', 'Solo 4x4 en lluvias', 'A pie / bestia'])
                ->default('Camioneta 4x2')
                ->after('flora_predominante');
            $table->unsignedInteger('distancia_viviendas_m')->nullable()->after('tipo_acceso');
            $table->string('codigo_upp', 40)->nullable()->after('distancia_viviendas_m');
        });

        Schema::table('inspecciones', function (Blueprint $table) {
            $table->enum('temperamento', ['Mansa', 'Moderada', 'Defensiva'])
                ->default('Moderada')
                ->after('estado_general');
            $table->boolean('presencia_pec')->default(false)->after('temperamento');
            $table->boolean('presencia_polilla')->default(false)->after('presencia_pec');
            $table->boolean('celdas_reales')->default(false)->after('presencia_polilla');
        });

        Schema::table('cosechas', function (Blueprint $table) {
            $table->decimal('porcentaje_humedad', 4, 2)->nullable()->after('cantidad_kg');
            $table->string('origen_floral', 100)->nullable()->after('temporada');
            $table->string('lote', 60)->nullable()->after('origen_floral');
        });

        Schema::table('gastos', function (Blueprint $table) {
            $table->foreignId('id_apiario')->nullable()->after('user_id')->constrained('apiarios')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('gastos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_apiario');
        });

        Schema::table('cosechas', function (Blueprint $table) {
            $table->dropColumn(['porcentaje_humedad', 'origen_floral', 'lote']);
        });

        Schema::table('inspecciones', function (Blueprint $table) {
            $table->dropColumn(['temperamento', 'presencia_pec', 'presencia_polilla', 'celdas_reales']);
        });

        Schema::table('apiarios', function (Blueprint $table) {
            $table->dropColumn(['tipo_acceso', 'distancia_viviendas_m', 'codigo_upp']);
        });
    }
};
