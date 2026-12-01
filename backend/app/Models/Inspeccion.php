<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Inspeccion extends Model
{
    protected $table = 'inspecciones';

    protected $fillable = [
        'id_colmena',
        'user_id',
        'fecha',
        'cuadros_cria',
        'cuadros_miel',
        'presencia_reina',
        'estado_general',
        'temperamento',
        'presencia_pec',
        'presencia_polilla',
        'celdas_reales',
        'observaciones',
        'audio_nota_path',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date:Y-m-d',
            'cuadros_cria' => 'integer',
            'cuadros_miel' => 'integer',
            'presencia_reina' => 'boolean',
            'presencia_pec' => 'boolean',
            'presencia_polilla' => 'boolean',
            'celdas_reales' => 'boolean',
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
