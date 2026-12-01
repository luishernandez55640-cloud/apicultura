<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('historial_reinas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_colmena')->constrained('colmenas')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('genetica', 80);
            $table->unsignedSmallInteger('anio_nacimiento');
            $table->enum('color_marca', ['Blanco', 'Amarillo', 'Rojo', 'Verde', 'Azul']);
            $table->enum('origen', ['Criadero certificado', 'Cría propia', 'Enjambre / Captura', 'Reemplazo natural'])
                ->default('Criadero certificado');
            $table->string('criadero_proveedor', 150)->nullable();
            $table->date('fecha_introduccion');
            $table->enum('estado', ['Activa', 'Reemplazada', 'Perdida / Muerta'])->default('Activa');
            $table->string('motivo_cambio', 180)->nullable();
            $table->text('observaciones')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historial_reinas');
    }
};
