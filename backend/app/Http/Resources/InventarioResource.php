<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Capa de Vista / Presentación JSON (MVC) para Inventario.
 */
class InventarioResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'id_articulo' => $this->id_articulo,
            'cantidad_disponible' => $this->cantidad_disponible,
            'stock_minimo' => $this->stock_minimo,
            'alerta_stock' => $this->alerta_stock,
            'articulo' => $this->whenLoaded('articulo'),
            'updated_at' => $this->updated_at,
        ];
    }
}
