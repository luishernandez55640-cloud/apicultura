<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clientes', function (Blueprint $table) {
            if (! Schema::hasColumn('clientes', 'rfc')) {
                $table->string('rfc', 13)->nullable()->after('tipo_cliente');
                $table->string('regimen_fiscal', 3)->nullable()->after('rfc');
                $table->string('codigo_postal', 5)->nullable()->after('regimen_fiscal');
                $table->string('uso_cfdi', 4)->nullable()->after('codigo_postal');
            }
        });

        Schema::table('ventas', function (Blueprint $table) {
            if (! Schema::hasColumn('ventas', 'requiere_factura')) {
                $table->boolean('requiere_factura')->default(false)->after('estado_pagos');
                $table->string('forma_pago_sat', 2)->nullable()->after('requiere_factura');
                $table->string('metodo_pago_sat', 3)->nullable()->after('forma_pago_sat');
                $table->string('uso_cfdi', 4)->nullable()->after('metodo_pago_sat');
                $table->string('folio_fiscal_uuid', 36)->nullable()->after('uso_cfdi');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ventas', function (Blueprint $table) {
            $table->dropColumn(['requiere_factura', 'forma_pago_sat', 'metodo_pago_sat', 'uso_cfdi', 'folio_fiscal_uuid']);
        });

        Schema::table('clientes', function (Blueprint $table) {
            $table->dropColumn(['rfc', 'regimen_fiscal', 'codigo_postal', 'uso_cfdi']);
        });
    }
};
