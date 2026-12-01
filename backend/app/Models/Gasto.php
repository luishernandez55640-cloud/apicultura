<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Gasto extends Model
{
    protected $table = 'gastos';

    protected $fillable = [
        'user_id',
        'id_apiario',
        'concepto',
        'categoria',
        'monto',
        'fecha',
        'observaciones',
    ];

    protected function casts(): array
    {
        return [
            'monto' => 'float',
            'fecha' => 'date:Y-m-d',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function apiario(): BelongsTo
    {
        return $this->belongsTo(Apiario::class, 'id_apiario');
    }
}
