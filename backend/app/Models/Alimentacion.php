<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Alimentacion extends Model
{
    protected $table = 'alimentaciones';

    protected $fillable = [
        'id_apiario',
        'id_colmena',
        'user_id',
        'fecha',
        'tipo',
        'cantidad',
        'unidad',
        'observaciones',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date:Y-m-d',
            'cantidad' => 'float',
        ];
    }

    public function apiario(): BelongsTo
    {
        return $this->belongsTo(Apiario::class, 'id_apiario');
    }

    public function colmena(): BelongsTo
    {
        return $this->belongsTo(Colmena::class, 'id_colmena');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
