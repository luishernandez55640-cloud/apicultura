<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CatalogoInsumo extends Model
{
    protected $table = 'catalogo_insumos';

    protected $fillable = [
        'nombre',
        'categoria',
        'unidad_medida',
        'precio_referencia',
        'descripcion',
    ];

    protected function casts(): array
    {
        return [
            'precio_referencia' => 'float',
        ];
    }

    public function inventario(): HasOne
    {
        return $this->hasOne(Inventario::class, 'id_articulo');
    }
}
