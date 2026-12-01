<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ventas', function (Blueprint $table) {
            $table->enum('metodo_pago', [
                'Efectivo',
                'Transferencia bancaria',
                'Tarjeta de crédito/débito',
                'PayPal',
                'OXXO / Depósito',
            ])->default('Efectivo')->after('total');
            $table->string('referencia_pago', 100)->nullable()->after('metodo_pago');
        });

        Schema::create('password_reset_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->enum('canal', ['whatsapp', 'gmail']);
            $table->string('destino', 150);
            $table->string('code_hash');
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('password_reset_codes');

        Schema::table('ventas', function (Blueprint $table) {
            $table->dropColumn(['metodo_pago', 'referencia_pago']);
        });
    }
};
