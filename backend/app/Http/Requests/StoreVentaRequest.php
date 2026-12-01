<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreVentaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id_cliente' => ['required', 'integer', 'exists:clientes,id'],
            'fecha' => ['required', 'date', 'before_or_equal:today'],
            'metodo_pago' => ['required', Rule::in([
                'Efectivo',
                'Transferencia bancaria',
                'Tarjeta de crédito/débito',
                'PayPal',
                'OXXO / Depósito',
            ])],
            'referencia_pago' => [
                'nullable',
                'string',
                'max:100',
                Rule::requiredIf(
                    fn () => $this->input('estado_pagos') === 'Pagado'
                        && in_array($this->input('metodo_pago'), ['Transferencia bancaria', 'Tarjeta de crédito/débito', 'PayPal', 'OXXO / Depósito'], true)
                ),
            ],
            'estado_pagos' => ['required', Rule::in(['Pendiente', 'Pagado'])],
            'id_cuenta_bancaria' => ['nullable', 'integer', Rule::exists('cuentas_bancarias', 'id')->where('activa', true)],
            'monto_recibido' => ['nullable', 'numeric', 'min:0'],
            'requiere_factura' => ['sometimes', 'boolean'],
            'uso_cfdi' => ['nullable', 'string', Rule::in([
                'G01', 'G02', 'G03', 'I01', 'I02', 'I03', 'I04', 'I05', 'I06', 'I07', 'I08',
                'D01', 'D02', 'D03', 'D04', 'D05', 'D06', 'D07', 'D08', 'D09', 'D10',
                'S01', 'CP01', 'CN01',
            ])],
            'productos' => ['required', 'array', 'min:1'],
            'productos.*.id' => ['required', 'integer', 'exists:catalogo_insumos,id'],
            'productos.*.cantidad' => ['required', 'numeric', 'gt:0'],
            'productos.*.precio_unitario' => ['required', 'numeric', 'gt:0'],
            // Explicitly ignore any client-supplied total; total is always computed server-side
        ];
    }
}
