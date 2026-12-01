<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Inventario extends Model
{
    protected $table = 'inventario';

    protected $fillable = [
        'id_articulo',
        'cantidad_disponible',
        'stock_minimo',
        'alerta_stock',
    ];

    protected function casts(): array
    {
        return [
            'cantidad_disponible' => 'float',
            'stock_minimo' => 'float',
            'alerta_stock' => 'boolean',
        ];
    }

    public function articulo(): BelongsTo
    {
        return $this->belongsTo(CatalogoInsumo::class, 'id_articulo');
    }
}
