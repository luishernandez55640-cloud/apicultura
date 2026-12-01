<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 150);
            $table->string('telefono', 30)->nullable();
            $table->string('usuario', 60)->unique();
            $table->string('email', 150)->nullable()->unique();
            $table->string('password');
            $table->enum('rol', ['Administrador', 'Apicultor de campo', 'Vendedor'])->default('Apicultor de campo');
            $table->enum('estado', ['Activo', 'Inactivo'])->default('Activo');
            $table->timestamp('aviso_privacidad_aceptado_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('jwt_revoked_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('jti', 64)->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('rol', 50)->nullable();
            $table->string('accion', 60)->index();
            $table->string('recurso', 80)->index();
            $table->unsignedBigInteger('recurso_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->json('detalles')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('jwt_revoked_tokens');
        Schema::dropIfExists('users');
    }
};
