<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Colmena extends Model
{
    protected $table = 'colmenas';

    protected $fillable = [
        'numero_colmena',
        'id_apiario',
        'genetica_reina',
        'anio_reina',
        'estado',
        'ultimo_tratamiento_varroa_at',
        'estado_sanitario',
    ];

    protected $appends = ['dias_sin_varroa', 'alerta_varroa'];

    protected function casts(): array
    {
        return [
            'anio_reina' => 'integer',
            'ultimo_tratamiento_varroa_at' => 'date:Y-m-d',
        ];
    }

    public function apiario(): BelongsTo
    {
        return $this->belongsTo(Apiario::class, 'id_apiario');
    }

    public function inspecciones(): HasMany
    {
        return $this->hasMany(Inspeccion::class, 'id_colmena');
    }

    public function tratamientos(): HasMany
    {
        return $this->hasMany(Tratamiento::class, 'id_colmena');
    }

    public function getDiasSinVarroaAttribute(): ?int
    {
        if (! $this->ultimo_tratamiento_varroa_at) {
            return null;
        }

        return (int) Carbon::parse($this->ultimo_tratamiento_varroa_at)->diffInDays(Carbon::today());
    }

    public function getAlertaVarroaAttribute(): bool
    {
        if ($this->estado !== 'Activa') {
            return false;
        }

        if (! $this->ultimo_tratamiento_varroa_at) {
            return true;
        }

        return $this->dias_sin_varroa > 30;
    }
}
