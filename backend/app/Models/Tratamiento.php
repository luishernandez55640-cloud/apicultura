<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Tratamiento extends Model
{
    protected $table = 'tratamientos';

    protected $fillable = [
        'id_colmena',
        'user_id',
        'enfermedad',
        'medicamento',
        'fecha_aplicacion',
        'fecha_retiro',
        'observaciones',
    ];

    protected function casts(): array
    {
        return [
            'fecha_aplicacion' => 'date:Y-m-d',
            'fecha_retiro' => 'date:Y-m-d',
        ];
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
