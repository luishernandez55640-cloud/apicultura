<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Capa de Vista / Presentación JSON (MVC) para Historial de Reinas.
 */
class HistorialReinaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'id_colmena' => $this->id_colmena,
            'genetica' => $this->genetica,
            'anio_nacimiento' => $this->anio_nacimiento,
            'color_marca' => $this->color_marca,
            'origen' => $this->origen,
            'criadero_proveedor' => $this->criadero_proveedor,
            'fecha_introduccion' => $this->fecha_introduccion?->format('Y-m-d'),
            'estado' => $this->estado,
            'motivo_cambio' => $this->motivo_cambio,
            'observaciones' => $this->observaciones,
            'colmena' => $this->whenLoaded('colmena'),
            'usuario' => $this->whenLoaded('usuario'),
            'created_at' => $this->created_at,
        ];
    }
}
