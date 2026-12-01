<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Capa de Vista / Presentación JSON (MVC) para Colmenas.
 */
class ColmenaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'numero_colmena' => $this->numero_colmena,
            'id_apiario' => $this->id_apiario,
            'genetica_reina' => $this->genetica_reina,
            'anio_reina' => $this->anio_reina,
            'estado' => $this->estado,
            'ultimo_tratamiento_varroa_at' => $this->ultimo_tratamiento_varroa_at?->format('Y-m-d'),
            'estado_sanitario' => $this->estado_sanitario,
            'dias_sin_varroa' => $this->dias_sin_varroa,
            'alerta_varroa' => $this->alerta_varroa,
            'apiario' => $this->whenLoaded('apiario'),
            'created_at' => $this->created_at,
        ];
    }
}
