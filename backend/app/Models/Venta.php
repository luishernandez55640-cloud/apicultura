<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Venta extends Model
{
    protected $table = 'ventas';

    protected $fillable = [
        'id_cliente',
        'user_id',
        'fecha',
        'total',
        'monto_recibido',
        'cambio',
        'metodo_pago',
        'referencia_pago',
        'id_cuenta_bancaria',
        'estado_pagos',
        'requiere_factura',
        'forma_pago_sat',
        'metodo_pago_sat',
        'uso_cfdi',
        'folio_fiscal_uuid',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date:Y-m-d',
            'total' => 'float',
            'monto_recibido' => 'float',
            'cambio' => 'float',
            'requiere_factura' => 'boolean',
        ];
    }

    public function cuentaBancaria(): BelongsTo
    {
        return $this->belongsTo(CuentaBancaria::class, 'id_cuenta_bancaria');
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'id_cliente');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(VentaDetalle::class, 'id_venta');
    }
}
