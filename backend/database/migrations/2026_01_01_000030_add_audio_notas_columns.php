<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('apiarios', function (Blueprint $table) {
            $table->text('notas')->nullable()->after('flora_predominante');
            $table->string('audio_nota_path', 255)->nullable()->after('notas');
        });

        Schema::table('inspecciones', function (Blueprint $table) {
            $table->string('audio_nota_path', 255)->nullable()->after('observaciones');
        });
    }

    public function down(): void
    {
        Schema::table('apiarios', function (Blueprint $table) {
            $table->dropColumn(['notas', 'audio_nota_path']);
        });

        Schema::table('inspecciones', function (Blueprint $table) {
            $table->dropColumn('audio_nota_path');
        });
    }
};
