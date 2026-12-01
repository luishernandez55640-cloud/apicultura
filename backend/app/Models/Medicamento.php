<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Medicamento extends Model
{
    protected $table = 'medicamentos';

    protected $fillable = [
        'nombre',
        'principio_activo',
        'enfermedad_objetivo',
        'dosis_recomendada',
        'dias_retiro',
        'registro_senasica',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'dias_retiro' => 'integer',
            'activo' => 'boolean',
        ];
    }
}
