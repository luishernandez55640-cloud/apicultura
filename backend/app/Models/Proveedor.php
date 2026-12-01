<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Proveedor extends Model
{
    protected $table = 'proveedores';

    protected $fillable = [
        'empresa',
        'telefono',
        'correo',
        'direccion',
        'tipo_insumo',
    ];
}
