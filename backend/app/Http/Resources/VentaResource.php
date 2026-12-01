<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Capa de Vista / Presentación JSON (MVC) para Ventas.
 */
class VentaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'id_cliente' => $this->id_cliente,
            'fecha' => $this->fecha?->format('Y-m-d'),
            'total' => $this->total,
            'monto_recibido' => $this->monto_recibido,
            'cambio' => $this->cambio,
            'metodo_pago' => $this->metodo_pago,
            'referencia_pago' => $this->referencia_pago,
            'id_cuenta_bancaria' => $this->id_cuenta_bancaria,
            'cuenta_bancaria' => $this->whenLoaded('cuentaBancaria'),
            'estado_pagos' => $this->estado_pagos,
            'requiere_factura' => (bool) $this->requiere_factura,
            'forma_pago_sat' => $this->forma_pago_sat,
            'metodo_pago_sat' => $this->metodo_pago_sat,
            'uso_cfdi' => $this->uso_cfdi,
            'folio_fiscal_uuid' => $this->folio_fiscal_uuid,
            'cliente' => $this->whenLoaded('cliente'),
            'detalles' => $this->whenLoaded('detalles'),
            'usuario' => $this->whenLoaded('usuario'),
            'created_at' => $this->created_at,
        ];
    }
}
