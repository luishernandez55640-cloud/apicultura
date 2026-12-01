<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cliente extends Model
{
    protected $table = 'clientes';

    protected $fillable = [
        'nombre',
        'telefono',
        'direccion',
        'tipo_cliente',
        'rfc',
        'regimen_fiscal',
        'codigo_postal',
        'uso_cfdi',
        'consentimiento_privacidad',
    ];

    protected function casts(): array
    {
        return [
            'consentimiento_privacidad' => 'boolean',
        ];
    }

    public function ventas(): HasMany
    {
        return $this->hasMany(Venta::class, 'id_cliente');
    }
}
