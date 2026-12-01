<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CuentaBancaria extends Model
{
    protected $table = 'cuentas_bancarias';

    protected $fillable = [
        'banco',
        'codigo_banxico',
        'titular',
        'clabe',
        'cuenta',
        'convenio_cie',
        'activa',
        'principal',
    ];

    protected function casts(): array
    {
        return [
            'activa' => 'boolean',
            'principal' => 'boolean',
        ];
    }
}
