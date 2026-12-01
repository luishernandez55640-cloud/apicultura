<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Capa de Vista / Presentación JSON (MVC) para Apiarios.
 */
class ApiarioResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'ubicacion' => $this->ubicacion,
            'latitud' => $this->latitud,
            'longitud' => $this->longitud,
            'capacidad_maxima' => $this->capacidad_maxima,
            'flora_predominante' => $this->flora_predominante,
            'tipo_acceso' => $this->tipo_acceso,
            'distancia_viviendas_m' => $this->distancia_viviendas_m,
            'codigo_upp' => $this->codigo_upp,
            'notas' => $this->notas,
            'estado' => $this->estado,
            'colmenas_activas_count' => $this->when(isset($this->colmenas_activas_count), $this->colmenas_activas_count),
            'colmenas_count' => $this->when(isset($this->colmenas_count), $this->colmenas_count),
            'colmenas' => ColmenaResource::collection($this->whenLoaded('colmenas')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
