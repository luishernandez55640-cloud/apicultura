<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HistorialReina extends Model
{
    protected $table = 'historial_reinas';

    protected $fillable = [
        'id_colmena',
        'user_id',
        'genetica',
        'anio_nacimiento',
        'color_marca',
        'origen',
        'criadero_proveedor',
        'fecha_introduccion',
        'estado',
        'motivo_cambio',
        'observaciones',
    ];

    protected function casts(): array
    {
        return [
            'anio_nacimiento' => 'integer',
            'fecha_introduccion' => 'date:Y-m-d',
        ];
    }

    /**
     * Código internacional de marcado de reinas según el último dígito del año.
     */
    public static function colorPorAnio(int $anio): string
    {
        return match ($anio % 5) {
            1 => 'Blanco',   // terminados en 1 o 6
            2 => 'Amarillo', // terminados en 2 o 7
            3 => 'Rojo',     // terminados en 3 o 8
            4 => 'Verde',    // terminados en 4 o 9
            default => 'Azul', // terminados en 5 o 0
        };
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
