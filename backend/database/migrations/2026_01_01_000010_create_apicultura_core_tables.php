<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('apiarios', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 120)->unique();
            $table->string('ubicacion', 255);
            $table->decimal('latitud', 10, 7)->nullable();
            $table->decimal('longitud', 10, 7)->nullable();
            $table->unsignedInteger('capacidad_maxima');
            $table->string('flora_predominante', 150);
            $table->enum('estado', ['Activo', 'Inactivo'])->default('Activo');
            $table->timestamps();
        });

        Schema::create('colmenas', function (Blueprint $table) {
            $table->id();
            $table->string('numero_colmena', 50);
            $table->foreignId('id_apiario')->constrained('apiarios')->restrictOnDelete();
            $table->string('genetica_reina', 80);
            $table->unsignedSmallInteger('anio_reina');
            $table->enum('estado', ['Activa', 'Inactiva', 'En cuarentena'])->default('Activa');
            $table->date('ultimo_tratamiento_varroa_at')->nullable();
            $table->enum('estado_sanitario', ['Sana', 'Alerta Varroa', 'En tratamiento'])->default('Sana');
            $table->timestamps();

            $table->unique(['id_apiario', 'numero_colmena']);
        });

        Schema::create('inspecciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_colmena')->constrained('colmenas')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->date('fecha');
            $table->unsignedInteger('cuadros_cria')->default(0);
            $table->unsignedInteger('cuadros_miel')->default(0);
            $table->boolean('presencia_reina')->default(true);
            $table->enum('estado_general', ['Fuerte', 'Regular', 'Débil']);
            $table->text('observaciones')->nullable();
            $table->timestamps();
        });

        Schema::create('tratamientos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_colmena')->constrained('colmenas')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('enfermedad', 100);
            $table->string('medicamento', 150);
            $table->date('fecha_aplicacion');
            $table->date('fecha_retiro');
            $table->text('observaciones')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tratamientos');
        Schema::dropIfExists('inspecciones');
        Schema::dropIfExists('colmenas');
        Schema::dropIfExists('apiarios');
    }
};
