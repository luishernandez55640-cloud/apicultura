<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SolicitudArco extends Model
{
    protected $table = 'solicitudes_arco';

    protected $fillable = [
        'solicitante_nombre',
        'correo_contacto',
        'tipo_titular',
        'tipo_derecho',
        'descripcion',
        'estado',
        'respuesta',
        'fecha_limite_respuesta',
        'atendido_por',
    ];

    protected function casts(): array
    {
        return [
            'fecha_limite_respuesta' => 'date:Y-m-d',
        ];
    }

    public function gestor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'atendido_por');
    }
}
