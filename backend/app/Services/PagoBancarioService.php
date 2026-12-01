<?php

namespace App\Services;

use App\Models\CuentaBancaria;
use App\Models\Venta;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class PagoBancarioService
{
    public function __construct(private readonly AuditService $audit) {}

    /**
     * Catálogo oficial de bancos participantes en SPEI (Banxico).
     */
    public function catalogoBancosOficiales(): array
    {
        return [
            ['codigo' => '012', 'nombre' => 'BBVA México'],
            ['codigo' => '072', 'nombre' => 'Banorte'],
            ['codigo' => '014', 'nombre' => 'Santander'],
            ['codigo' => '002', 'nombre' => 'Citibanamex'],
            ['codigo' => '021', 'nombre' => 'HSBC México'],
            ['codigo' => '044', 'nombre' => 'Scotiabank'],
            ['codigo' => '036', 'nombre' => 'Inbursa'],
            ['codigo' => '127', 'nombre' => 'Banco Azteca'],
            ['codigo' => '137', 'nombre' => 'BanCoppel'],
            ['codigo' => '646', 'nombre' => 'STP (Sistema de Transferencias y Pagos)'],
            ['codigo' => '638', 'nombre' => 'Nu México'],
        ];
    }

    /**
     * Valida una CLABE interbancaria de 18 dígitos usando el algoritmo oficial de Banxico.
     */
    public function validarClabeBanxico(string $clabe): bool
    {
        $clean = preg_replace('/\D+/', '', $clabe) ?? '';
        if (strlen($clean) !== 18) {
            return false;
        }

        $weights = [3, 7, 1, 3, 7, 1, 3, 7, 1, 3, 7, 1, 3, 7, 1, 3, 7];
        $sum = 0;
        for ($i = 0; $i < 17; $i++) {
            $sum += ((int) $clean[$i] * $weights[$i]) % 10;
        }

        $expectedCheckDigit = (10 - ($sum % 10)) % 10;

        return $expectedCheckDigit === (int) $clean[17];
    }

    /**
     * Datos estructurados de Ficha de Pago SPEI para una venta.
     */
    public function fichaSpei(Venta $venta): array
    {
        $venta->loadMissing(['cliente', 'cuentaBancaria']);
        $cuenta = $venta->cuentaBancaria
            ?? CuentaBancaria::where('activa', true)->orderByDesc('principal')->orderBy('id')->first();

        $banco = $cuenta?->banco ?? (string) config('pagos.spei.banco');
        $titular = $cuenta?->titular ?? (string) config('pagos.spei.titular');
        $clabe = $cuenta?->clabe ?? (string) config('pagos.spei.clabe');
        $numCuenta = $cuenta?->cuenta ?? (string) config('pagos.spei.cuenta');
        $convenio = $cuenta?->convenio_cie ?? (string) config('pagos.spei.convenio_cie');
        $referencia = 'VTA-'.str_pad((string) $venta->id, 6, '0', STR_PAD_LEFT);

        return [
            'id_venta' => $venta->id,
            'estado_pagos' => $venta->estado_pagos,
            'cliente' => $venta->cliente?->nombre ?? 'Cliente',
            'monto' => round((float) $venta->total, 2),
            'moneda' => 'MXN',
            'banco' => $banco,
            'titular' => $titular,
            'clabe' => $clabe,
            'clabe_valida' => $this->validarClabeBanxico($clabe),
            'cuenta' => $numCuenta,
            'convenio_cie' => $convenio,
            'referencia' => $referencia,
            'concepto' => "PAGO {$referencia} APIARIOS DEL VALLE",
            'cep_url' => (string) config('pagos.spei.cep_url'),
        ];
    }

    /**
     * Crea una preferencia oficial de cobro en Mercado Pago Checkout Pro
     * (Tarjetas de todos los bancos, OXXO y SPEI).
     */
    public function crearLinkMercadoPago(Venta $venta): array
    {
        if ($venta->estado_pagos === 'Pagado') {
            throw ValidationException::withMessages([
                'venta' => ['Esta venta ya se encuentra marcada como Pagada.'],
            ]);
        }

        $token = (string) config('pagos.mercadopago.access_token');
        if ($token === '') {
            throw ValidationException::withMessages([
                'mercadopago' => [
                    'Pasarela Mercado Pago no configurada aún. Agrega MERCADOPAGO_ACCESS_TOKEN en backend/.env (usa TEST-... para pruebas o APP_USR-... para cobros reales).',
                ],
            ]);
        }

        $venta->loadMissing(['cliente', 'detalles.articulo']);
        $frontendUrl = rtrim((string) config('pagos.frontend_url', 'http://localhost:4200'), '/');
        $notificationUrl = (string) config('pagos.mercadopago.notification_url');

        $items = $venta->detalles->map(fn ($d) => [
            'id' => (string) $d->id_articulo,
            'title' => $d->articulo?->nombre ?? "Artículo #{$d->id_articulo}",
            'quantity' => (int) max(1, round((float) $d->cantidad)),
            'currency_id' => 'MXN',
            'unit_price' => round((float) $d->subtotal / max(1, round((float) $d->cantidad)), 2),
        ])->values()->all();

        if (empty($items)) {
            $items[] = [
                'id' => "VTA-{$venta->id}",
                'title' => "Pedido Apiarios del Valle #{$venta->id}",
                'quantity' => 1,
                'currency_id' => 'MXN',
                'unit_price' => round((float) $venta->total, 2),
            ];
        }

        $payload = [
            'items' => $items,
            'external_reference' => "VTA-{$venta->id}",
            'statement_descriptor' => 'APIARIOS VALLE',
            'back_urls' => [
                'success' => "{$frontendUrl}/ventas?pago=aprobado&venta={$venta->id}",
                'pending' => "{$frontendUrl}/ventas?pago=pendiente&venta={$venta->id}",
                'failure' => "{$frontendUrl}/ventas?pago=rechazado&venta={$venta->id}",
            ],
            'auto_return' => 'approved',
        ];

        if ($notificationUrl !== '') {
            $payload['notification_url'] = $notificationUrl;
        }

        $response = Http::withToken($token)
            ->timeout(15)
            ->post('https://api.mercadopago.com/checkout/preferences', $payload);

        if (! $response->successful()) {
            throw ValidationException::withMessages([
                'mercadopago' => ['Mercado Pago rechazó la creación de la orden: '.($response->json('message') ?? $response->status())],
            ]);
        }

        $json = $response->json();
        $sandbox = (bool) config('pagos.mercadopago.sandbox', true);
        $checkoutUrl = $sandbox
            ? ($json['sandbox_init_point'] ?? $json['init_point'] ?? '')
            : ($json['init_point'] ?? '');

        $this->audit->log('PAYMENT_LINK_CREATED', 'ventas', $venta->id, [
            'gateway' => 'mercadopago',
            'preference_id' => $json['id'] ?? null,
            'sandbox' => $sandbox,
        ]);

        return [
            'gateway' => 'Mercado Pago Checkout Pro',
            'sandbox' => $sandbox,
            'preference_id' => $json['id'] ?? null,
            'checkout_url' => $checkoutUrl,
            'monto' => round((float) $venta->total, 2),
        ];
    }

    /**
     * Verifica la firma criptográfica HMAC-SHA256 oficial de Mercado Pago (header x-signature).
     */
    public function verificarFirmaWebhookMercadoPago(?string $xSignature, ?string $xRequestId, string $dataId): bool
    {
        $secret = (string) config('pagos.mercadopago.webhook_secret');
        if ($secret === '' || ! $xSignature || $dataId === '') {
            return false;
        }

        $parts = [];
        foreach (explode(',', $xSignature) as $segment) {
            [$k, $v] = array_pad(explode('=', trim($segment), 2), 2, '');
            if ($k !== '' && $v !== '') {
                $parts[$k] = $v;
            }
        }

        if (empty($parts['ts']) || empty($parts['v1']) || ! ctype_digit($parts['ts'])) {
            return false;
        }

        // Protección contra Replay Attack: rechazar notificaciones con antigüedad > 5 minutos
        if (abs(time() - (int) $parts['ts']) > 300) {
            return false;
        }

        $manifest = "id:{$dataId};request-id:".($xRequestId ?? '').";ts:{$parts['ts']};";
        $expected = hash_hmac('sha256', $manifest, $secret);

        return hash_equals($expected, $parts['v1']);
    }

    /**
     * Procesa notificación Webhook de Mercado Pago, consulta el pago real en la API
     * y marca la venta como Pagado de forma atómica e idempotente.
     */
    public function procesarWebhookMercadoPago(array $payload, ?string $xSignature, ?string $xRequestId): array
    {
        $dataId = (string) ($payload['data']['id'] ?? $payload['id'] ?? '');
        if (! preg_match('/^\d{1,30}$/', $dataId)) {
            $this->audit->log('WEBHOOK_INVALID_DATA_ID', 'ventas', null, ['data_id' => mb_substr($dataId, 0, 60)]);

            return ['ok' => false, 'status' => 400, 'message' => 'Identificador de pago inválido.'];
        }
        if (! $this->verificarFirmaWebhookMercadoPago($xSignature, $xRequestId, $dataId)) {
            $this->audit->log('WEBHOOK_SIGNATURE_INVALID', 'ventas', null, ['data_id' => $dataId]);

            return ['ok' => false, 'status' => 401, 'message' => 'Firma criptográfica HMAC inválida.'];
        }

        $token = (string) config('pagos.mercadopago.access_token');
        if ($token === '') {
            return ['ok' => false, 'status' => 503, 'message' => 'MERCADOPAGO_ACCESS_TOKEN no configurado.'];
        }

        $paymentRes = Http::withToken($token)
            ->timeout(15)
            ->get("https://api.mercadopago.com/v1/payments/{$dataId}");

        if (! $paymentRes->successful()) {
            return ['ok' => false, 'status' => 502, 'message' => 'No se pudo consultar el pago en Mercado Pago.'];
        }

        $payment = $paymentRes->json();
        $extRef = (string) ($payment['external_reference'] ?? '');
        if (! preg_match('/^VTA-(\d+)$/', $extRef, $m)) {
            return ['ok' => true, 'status' => 200, 'message' => 'Evento ignorado (sin referencia VTA).'];
        }

        $ventaId = (int) $m[1];
        $status = (string) ($payment['status'] ?? '');
        $paidAmount = round((float) ($payment['transaction_amount'] ?? 0), 2);

        if ($status !== 'approved') {
            return ['ok' => true, 'status' => 200, 'message' => "Pago en estado '{$status}', sin cambios."];
        }

        return DB::transaction(function () use ($ventaId, $dataId, $paidAmount, $payment) {
            $venta = Venta::whereKey($ventaId)->lockForUpdate()->first();
            if (! $venta) {
                return ['ok' => false, 'status' => 404, 'message' => 'Venta no encontrada.'];
            }

            // Idempotencia: si ya está pagada, no duplicar
            if ($venta->estado_pagos === 'Pagado') {
                return ['ok' => true, 'status' => 200, 'message' => 'Venta ya conciliada previamente.'];
            }

            if ($paidAmount + 0.01 < round((float) $venta->total, 2)) {
                $this->audit->log('WEBHOOK_AMOUNT_MISMATCH', 'ventas', $venta->id, [
                    'expected' => $venta->total,
                    'paid' => $paidAmount,
                    'payment_id' => $dataId,
                ]);

                return ['ok' => false, 'status' => 422, 'message' => 'Monto pagado menor al total de la venta.'];
            }

            $updateData = [
                'estado_pagos' => 'Pagado',
                'referencia_pago' => "MP-{$dataId}",
            ];

            // SAT CFDI 4.0: sincronizar PUE y forma de pago real si aún no existe UUID timbrado
            if (empty($venta->folio_fiscal_uuid)) {
                $paymentType = (string) ($payment['payment_type_id'] ?? '');
                $updateData['metodo_pago_sat'] = 'PUE';
                $updateData['forma_pago_sat'] = match ($paymentType) {
                    'credit_card' => '04',
                    'debit_card' => '28',
                    'bank_transfer' => '03',
                    'ticket', 'atm' => '01',
                    default => match ($venta->metodo_pago) {
                        'Efectivo', 'OXXO / Depósito' => '01',
                        'Transferencia bancaria', 'PayPal' => '03',
                        'Tarjeta de crédito/débito' => '04',
                        default => '03',
                    },
                };
            }

            $venta->update($updateData);

            $this->audit->log('WEBHOOK_PAGO_APROBADO', 'ventas', $venta->id, [
                'payment_id' => $dataId,
                'amount' => $paidAmount,
                'payment_method' => $payment['payment_method_id'] ?? null,
            ]);

            return ['ok' => true, 'status' => 200, 'message' => 'Pago conciliado y venta marcada como Pagado.'];
        });
    }
}
