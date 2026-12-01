<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Cosecha extends Model
{
    protected $table = 'cosechas';

    protected $fillable = [
        'id_apiario',
        'user_id',
        'fecha',
        'producto',
        'cantidad_kg',
        'porcentaje_humedad',
        'temporada',
        'origen_floral',
        'lote',
        'observaciones',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date:Y-m-d',
            'cantidad_kg' => 'float',
            'porcentaje_humedad' => 'float',
        ];
    }

    public function apiario(): BelongsTo
    {
        return $this->belongsTo(Apiario::class, 'id_apiario');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
