<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalogo_insumos', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 150)->unique();
            $table->enum('categoria', ['Material', 'Insumo', 'Producto Terminado']);
            $table->string('unidad_medida', 40);
            $table->decimal('precio_referencia', 10, 2)->default(0);
            $table->text('descripcion')->nullable();
            $table->timestamps();
        });

        Schema::create('inventario', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_articulo')->unique()->constrained('catalogo_insumos')->cascadeOnDelete();
            $table->decimal('cantidad_disponible', 12, 2)->default(0);
            $table->decimal('stock_minimo', 12, 2)->default(0);
            $table->boolean('alerta_stock')->default(false);
            $table->timestamps();
        });

        Schema::create('clientes', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 150);
            $table->string('telefono', 30);
            $table->string('direccion', 255);
            $table->enum('tipo_cliente', ['Público general', 'Tiendas naturistas', 'Mayoristas']);
            $table->boolean('consentimiento_privacidad')->default(true);
            $table->timestamps();
        });

        Schema::create('ventas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_cliente')->constrained('clientes')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->date('fecha');
            $table->decimal('total', 12, 2);
            $table->enum('estado_pagos', ['Pendiente', 'Pagado'])->default('Pendiente');
            $table->timestamps();
        });

        Schema::create('venta_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_venta')->constrained('ventas')->cascadeOnDelete();
            $table->foreignId('id_articulo')->constrained('catalogo_insumos')->restrictOnDelete();
            $table->decimal('cantidad', 12, 2);
            $table->decimal('precio_unitario', 10, 2);
            $table->decimal('subtotal', 12, 2);
            $table->timestamps();
        });

        Schema::create('alimentaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_apiario')->constrained('apiarios')->restrictOnDelete();
            $table->foreignId('id_colmena')->nullable()->constrained('colmenas')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->date('fecha');
            $table->enum('tipo', ['Jarabe', 'Torta proteica']);
            $table->decimal('cantidad', 10, 2);
            $table->string('unidad', 30)->default('kg');
            $table->text('observaciones')->nullable();
            $table->timestamps();
        });

        Schema::create('cosechas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_apiario')->constrained('apiarios')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->date('fecha');
            $table->enum('producto', ['Miel', 'Polen', 'Propóleo', 'Jalea Real']);
            $table->decimal('cantidad_kg', 10, 2);
            $table->string('temporada', 60);
            $table->text('observaciones')->nullable();
            $table->timestamps();
        });

        Schema::create('proveedores', function (Blueprint $table) {
            $table->id();
            $table->string('empresa', 150);
            $table->string('telefono', 30);
            $table->string('correo', 150);
            $table->string('direccion', 255);
            $table->enum('tipo_insumo', ['Cajas', 'Medicamentos', 'Envases', 'Azúcar']);
            $table->timestamps();
        });

        Schema::create('gastos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('concepto', 180);
            $table->enum('categoria', ['Combustible', 'Azúcar', 'Mantenimiento vehicular', 'Envases', 'Jornaleros', 'Otros']);
            $table->decimal('monto', 12, 2);
            $table->date('fecha');
            $table->text('observaciones')->nullable();
            $table->timestamps();
        });

        Schema::create('solicitudes_arco', function (Blueprint $table) {
            $table->id();
            $table->string('solicitante_nombre', 150);
            $table->string('correo_contacto', 150);
            $table->enum('tipo_titular', ['Cliente', 'Proveedor', 'Empleado']);
            $table->enum('tipo_derecho', ['Acceso', 'Rectificación', 'Cancelación', 'Oposición']);
            $table->text('descripcion');
            $table->enum('estado', ['Recibida', 'En proceso', 'Atendida', 'Rechazada'])->default('Recibida');
            $table->text('respuesta')->nullable();
            $table->date('fecha_limite_respuesta');
            $table->foreignId('atendido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitudes_arco');
        Schema::dropIfExists('gastos');
        Schema::dropIfExists('proveedores');
        Schema::dropIfExists('cosechas');
        Schema::dropIfExists('alimentaciones');
        Schema::dropIfExists('venta_detalles');
        Schema::dropIfExists('ventas');
        Schema::dropIfExists('clientes');
        Schema::dropIfExists('inventario');
        Schema::dropIfExists('catalogo_insumos');
    }
};
