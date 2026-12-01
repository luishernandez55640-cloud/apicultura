<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Apiario extends Model
{
    protected $table = 'apiarios';

    protected $fillable = [
        'nombre',
        'ubicacion',
        'latitud',
        'longitud',
        'capacidad_maxima',
        'flora_predominante',
        'tipo_acceso',
        'distancia_viviendas_m',
        'codigo_upp',
        'notas',
        'audio_nota_path',
        'estado',
    ];

    protected function casts(): array
    {
        return [
            'latitud' => 'float',
            'longitud' => 'float',
            'capacidad_maxima' => 'integer',
        ];
    }

    public function colmenas(): HasMany
    {
        return $this->hasMany(Colmena::class, 'id_apiario');
    }

    public function colmenasActivas(): HasMany
    {
        return $this->hasMany(Colmena::class, 'id_apiario')->where('estado', 'Activa');
    }

    public function cosechas(): HasMany
    {
        return $this->hasMany(Cosecha::class, 'id_apiario');
    }

    public function alimentaciones(): HasMany
    {
        return $this->hasMany(Alimentacion::class, 'id_apiario');
    }
}
