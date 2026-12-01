<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CuentaBancaria;
use App\Models\Venta;
use App\Services\AuditService;
use App\Services\PagoBancarioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class PagoController extends Controller
{
    public function __construct(
        private readonly PagoBancarioService $pagos,
        private readonly AuditService $audit
    ) {}

    /**
     * GET /api/pagos/config
     * Devuelve datos bancarios SPEI configurados, catálogo oficial de bancos y estado de pasarela.
     */
    public function config(Request $request): JsonResponse
    {
        $cuentas = CuentaBancaria::where('activa', true)->orderByDesc('principal')->orderBy('banco')->get();
        $principal = $cuentas->first();
        $clabe = $principal?->clabe ?? (string) config('pagos.spei.clabe');
        $isAdmin = $request->user()?->hasRole('Administrador') ?? false;

        return response()->json([
            'spei' => [
                'banco' => $principal?->banco ?? (string) config('pagos.spei.banco'),
                'titular' => $principal?->titular ?? (string) config('pagos.spei.titular'),
                'clabe' => $clabe,
                'clabe_valida' => $this->pagos->validarClabeBanxico($clabe),
                'cuenta' => $principal?->cuenta ?? (string) config('pagos.spei.cuenta'),
                'convenio_cie' => $principal?->convenio_cie ?? (string) config('pagos.spei.convenio_cie'),
                'cep_url' => (string) config('pagos.spei.cep_url'),
            ],
            'cuentas_bancarias' => $cuentas,
            'mercadopago' => [
                'activo' => (string) config('pagos.mercadopago.access_token') !== '',
                'sandbox' => (bool) config('pagos.mercadopago.sandbox', true),
                'webhook_configurado' => $isAdmin ? ((string) config('pagos.mercadopago.webhook_secret') !== '') : false,
            ],
            'bancos_oficiales' => $this->pagos->catalogoBancosOficiales(),
        ]);
    }

    /**
     * POST /api/pagos/cuentas (Admin ONLY)
     */
    public function storeCuenta(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'banco' => ['required', 'string', 'min:2', 'max:80'],
            'codigo_banxico' => ['sometimes', 'string', 'digits:3'],
            'titular' => ['required', 'string', 'min:3', 'max:150'],
            'clabe' => ['required', 'string', 'digits:18', Rule::unique('cuentas_bancarias', 'clabe')],
            'cuenta' => ['nullable', 'string', 'max:30'],
            'convenio_cie' => ['nullable', 'string', 'max:30'],
            'principal' => ['sometimes', 'boolean'],
        ]);

        if (! $this->pagos->validarClabeBanxico($validated['clabe'])) {
            return response()->json([
                'message' => 'La CLABE de 18 dígitos no supera la validación oficial del dígito verificador de Banxico.',
            ], 422);
        }

        $codigo = $validated['codigo_banxico'] ?? substr($validated['clabe'], 0, 3);
        if (! empty($validated['principal'])) {
            CuentaBancaria::query()->update(['principal' => false]);
        }

        $cuenta = CuentaBancaria::create([
            ...$validated,
            'codigo_banxico' => $codigo,
            'activa' => true,
        ]);

        $this->audit->log('CREATE', 'cuentas_bancarias', $cuenta->id, ['banco' => $cuenta->banco]);

        return response()->json([
            'message' => "Cuenta bancaria {$cuenta->banco} agregada correctamente.",
            'data' => $cuenta,
        ], 201);
    }

    /**
     * DELETE /api/pagos/cuentas/{id} (Admin ONLY)
     */
    public function destroyCuenta(int $id): JsonResponse
    {
        $cuenta = CuentaBancaria::findOrFail($id);
        $banco = $cuenta->banco;
        $cuenta->delete();
        $this->audit->log('DELETE', 'cuentas_bancarias', $id, ['banco' => $banco]);

        return response()->json(['message' => "Cuenta bancaria {$banco} eliminada correctamente."]);
    }

    /**
     * GET /api/pagos/ventas/{id}/ficha-spei
     */
    public function fichaSpei(int $id): JsonResponse
    {
        $venta = Venta::with('cliente:id,nombre,telefono')->findOrFail($id);

        return response()->json([
            'data' => $this->pagos->fichaSpei($venta),
        ]);
    }

    /**
     * GET /api/pagos/ventas/{id}/ficha-spei-pdf (FPDF)
     * Genera la Ficha Oficial de Pago Bancario SPEI lista para enviar al cliente.
     */
    public function fichaSpeiPdf(int $id): Response
    {
        $venta = Venta::with(['cliente:id,nombre,telefono', 'detalles.articulo:id,nombre'])->findOrFail($id);
        $ficha = $this->pagos->fichaSpei($venta);

        $latin = fn (string $t): string => mb_convert_encoding($t, 'ISO-8859-1', 'UTF-8');

        $pdf = new \FPDF('P', 'mm', 'A4');
        $pdf->AddPage();

        // Encabezado
        $pdf->SetFillColor(30, 41, 59);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Arial', 'B', 14);
        $pdf->Cell(190, 13, $latin('APIARIOS DEL VALLE - FICHA OFICIAL DE PAGO SPEI'), 0, 1, 'L', true);

        $pdf->SetTextColor(71, 85, 105);
        $pdf->SetFont('Arial', '', 9);
        $pdf->Cell(190, 7, $latin('Emitida: '.now()->format('Y-m-d H:i').' | Sistema Bancario Mexicano (Banxico SPEI)'), 0, 1, 'R');
        $pdf->Ln(3);

        // Bloque Monto y Referencia
        $pdf->SetFillColor(254, 243, 199);
        $pdf->SetTextColor(120, 53, 15);
        $pdf->SetFont('Arial', 'B', 12);
        $pdf->Cell(95, 11, $latin("REFERENCIA: {$ficha['referencia']}"), 1, 0, 'C', true);
        $pdf->Cell(95, 11, $latin('TOTAL A PAGAR: $'.number_format($ficha['monto'], 2).' MXN'), 1, 1, 'C', true);
        $pdf->Ln(4);

        // Datos Bancarios Oficiales
        $pdf->SetFillColor(217, 119, 6);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Arial', 'B', 10);
        $pdf->Cell(190, 8, $latin('DATOS PARA TRANSFERENCIA BANCARIA (SPEI)'), 1, 1, 'L', true);

        $pdf->SetTextColor(15, 23, 42);
        $rows = [
            ['Banco Receptor:', $ficha['banco']],
            ['Beneficiario / Titular:', $ficha['titular']],
            ['CLABE Interbancaria (18 dígitos):', $ficha['clabe']],
            ['Cuenta Bancaria:', $ficha['cuenta'] ?: 'Usar CLABE Interbancaria'],
            ['Concepto / Motivo de Pago:', $ficha['concepto']],
            ['Cliente:', $ficha['cliente']],
            ['Estado Actual:', $ficha['estado_pagos']],
        ];
        if ($ficha['convenio_cie'] !== '') {
            $rows[] = ['Convenio CIE:', $ficha['convenio_cie']];
        }

        foreach ($rows as [$label, $val]) {
            $pdf->SetFont('Arial', 'B', 9);
            $pdf->Cell(65, 8, $latin($label), 1, 0, 'L');
            $pdf->SetFont('Arial', '', 10);
            $pdf->Cell(125, 8, $latin($val), 1, 1, 'L');
        }

        $pdf->Ln(5);

        // Detalle de productos
        $pdf->SetFillColor(30, 41, 59);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->Cell(95, 8, $latin('Artículo'), 1, 0, 'L', true);
        $pdf->Cell(25, 8, 'Cantidad', 1, 0, 'C', true);
        $pdf->Cell(35, 8, 'P. Unitario', 1, 0, 'R', true);
        $pdf->Cell(35, 8, 'Subtotal', 1, 1, 'R', true);

        $pdf->SetTextColor(15, 23, 42);
        $pdf->SetFont('Arial', '', 9);
        foreach ($venta->detalles as $d) {
            $pdf->Cell(95, 7, $latin(mb_strimwidth($d->articulo?->nombre ?? 'Producto', 0, 46, '...')), 1);
            $pdf->Cell(25, 7, number_format((float) $d->cantidad, 2), 1, 0, 'C');
            $pdf->Cell(35, 7, '$'.number_format((float) $d->precio_unitario, 2), 1, 0, 'R');
            $pdf->Cell(35, 7, '$'.number_format((float) $d->subtotal, 2), 1, 1, 'R');
        }

        $pdf->Ln(6);
        $pdf->SetFont('Arial', 'I', 8.5);
        $pdf->SetTextColor(71, 85, 105);
        $pdf->MultiCell(
            190,
            5,
            $latin("Instrucciones: Realiza tu transferencia SPEI desde la app de tu banco oficial (BBVA, Banorte, Santander, Citibanamex, HSBC, Banco Azteca, etc.) indicando el concepto '{$ficha['concepto']}'. Envía tu comprobante o Clave de Rastreo. Todos los pagos SPEI se verifican en el portal oficial CEP de Banxico: {$ficha['cep_url']}")
        );

        $this->audit->log('EXPORT_PDF', 'ficha_spei', $venta->id);

        return response($pdf->Output('S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"ficha_spei_{$ficha['referencia']}.pdf\"",
        ]);
    }

    /**
     * POST /api/pagos/ventas/{id}/checkout-online
     * Genera Link de Pago Oficial en Mercado Pago (Tarjetas todos los bancos, OXXO, SPEI).
     */
    public function checkoutOnline(int $id): JsonResponse
    {
        $venta = Venta::findOrFail($id);
        $result = $this->pagos->crearLinkMercadoPago($venta);

        return response()->json([
            'message' => 'Link de pago oficial generado correctamente.',
            'data' => $result,
        ]);
    }

    /**
     * GET /api/pagos/ventas/{id}/comprobante-fiscal-pdf (FPDF)
     * Genera Nota de Venta / Pre-Factura SAT CFDI 4.0 lista para timbrado con PAC autorizado.
     */
    public function comprobanteFiscalPdf(int $id): Response
    {
        $venta = Venta::with(['cliente', 'detalles.articulo'])->findOrFail($id);
        $latin = fn (string $t): string => mb_convert_encoding($t, 'ISO-8859-1', 'UTF-8');

        $pdf = new \FPDF('P', 'mm', 'A4');
        $pdf->AddPage();

        $titulo = $venta->requiere_factura ? 'PRE-FACTURA / DATOS CFDI 4.0 (SAT)' : 'NOTA DE VENTA COMERCIAL';
        $pdf->SetFillColor(15, 23, 42);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Arial', 'B', 13);
        $pdf->Cell(190, 12, $latin("APIARIOS DEL VALLE - {$titulo}"), 0, 1, 'L', true);

        $pdf->SetTextColor(71, 85, 105);
        $pdf->SetFont('Arial', '', 9);
        $folio = 'VTA-'.str_pad((string) $venta->id, 6, '0', STR_PAD_LEFT);
        $pdf->Cell(190, 7, $latin("Folio: {$folio} | Fecha: ".($venta->fecha?->format('Y-m-d') ?? '')." | Estado: {$venta->estado_pagos}"), 0, 1, 'R');
        $pdf->Ln(2);

        // Datos Emisor / Receptor
        $pdf->SetFillColor(217, 119, 6);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->Cell(95, 7, $latin('EMISOR'), 1, 0, 'L', true);
        $pdf->Cell(95, 7, $latin('RECEPTOR (CLIENTE)'), 1, 1, 'L', true);

        $pdf->SetTextColor(15, 23, 42);
        $pdf->SetFont('Arial', '', 8.5);
        $emisorNombre = (string) config('pagos.spei.titular', 'Apiarios del Valle S.P.R. de R.L.');
        $clienteNombre = $venta->cliente?->nombre ?? 'Público en General';
        $rfcReceptor = $venta->cliente?->rfc ?: 'XAXX010101000 (Público en General)';
        $regimen = $venta->cliente?->regimen_fiscal ?: '616';
        $cp = $venta->cliente?->codigo_postal ?: '43000';

        $pdf->Cell(95, 6, $latin("Razón Social: {$emisorNombre}"), 1, 0);
        $pdf->Cell(95, 6, $latin("Nombre: ".mb_strimwidth($clienteNombre, 0, 38, '...')), 1, 1);
        $pdf->Cell(95, 6, $latin('Régimen: 622 / Actividades Agrícolas y Apícolas'), 1, 0);
        $pdf->Cell(95, 6, $latin("RFC: {$rfcReceptor}"), 1, 1);
        $pdf->Cell(95, 6, $latin('Lugar Expedición: Huejutla de Reyes, Hgo.'), 1, 0);
        $pdf->Cell(95, 6, $latin("Régimen Fiscal: {$regimen} | C.P.: {$cp}"), 1, 1);
        $pdf->Ln(3);

        // Datos SAT CFDI 4.0
        $pdf->SetFillColor(241, 245, 249);
        $pdf->SetFont('Arial', 'B', 8.5);
        $formaSat = $venta->forma_pago_sat ?: '99';
        $metodoSat = $venta->metodo_pago_sat ?: 'PPD';
        $usoCfdi = $venta->uso_cfdi ?: 'S01';
        $pdf->Cell(63, 7, $latin("Forma Pago SAT: {$formaSat} ({$venta->metodo_pago})"), 1, 0, 'L', true);
        $pdf->Cell(63, 7, $latin("Método Pago SAT: {$metodoSat}"), 1, 0, 'C', true);
        $pdf->Cell(64, 7, $latin("Uso CFDI: {$usoCfdi}"), 1, 1, 'C', true);
        $pdf->Ln(3);

        // Conceptos
        $pdf->SetFillColor(30, 41, 59);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('Arial', 'B', 8.5);
        $pdf->Cell(26, 7, 'Clave SAT', 1, 0, 'C', true);
        $pdf->Cell(74, 7, $latin('Descripción'), 1, 0, 'L', true);
        $pdf->Cell(22, 7, 'Cant.', 1, 0, 'C', true);
        $pdf->Cell(34, 7, 'P. Unitario', 1, 0, 'R', true);
        $pdf->Cell(34, 7, 'Importe', 1, 1, 'R', true);

        $pdf->SetTextColor(15, 23, 42);
        $pdf->SetFont('Arial', '', 8.5);
        $subtotalBaseTotal = 0.0;
        $iva16Total = 0.0;
        foreach ($venta->detalles as $d) {
            $esProductoNatural = ($d->articulo?->categoria ?? 'Producto Terminado') === 'Producto Terminado';
            $claveSat = $esProductoNatural ? '50202203' : '21101500';
            $importeCobrado = round((float) $d->subtotal, 2);
            if ($esProductoNatural) {
                $baseLinea = $importeCobrado;
                $ivaLinea = 0.0;
            } else {
                // Precio de mostrador incluye IVA 16%: desglose exacto para coincidir con POS/SPEI/Mercado Pago (CFF Art. 29-A)
                $baseLinea = round($importeCobrado / 1.16, 2);
                $ivaLinea = round($importeCobrado - $baseLinea, 2);
            }
            $subtotalBaseTotal = round($subtotalBaseTotal + $baseLinea, 2);
            $iva16Total = round($iva16Total + $ivaLinea, 2);

            $pdf->Cell(26, 7, $claveSat, 1, 0, 'C');
            $pdf->Cell(74, 7, $latin(mb_strimwidth($d->articulo?->nombre ?? 'Producto Apícola', 0, 38, '...')), 1);
            $pdf->Cell(22, 7, number_format((float) $d->cantidad, 2), 1, 0, 'C');
            $pdf->Cell(34, 7, '$'.number_format((float) $d->precio_unitario, 2), 1, 0, 'R');
            $pdf->Cell(34, 7, '$'.number_format($importeCobrado, 2), 1, 1, 'R');
        }

        $totalFinal = round((float) $venta->total, 2);

        $pdf->SetFont('Arial', 'B', 9);
        $pdf->Cell(156, 7, 'Subtotal Base (Tasa 0% Miel/Alimentos + Base Gravada):', 1, 0, 'R');
        $pdf->Cell(34, 7, '$'.number_format($subtotalBaseTotal, 2), 1, 1, 'R');
        $pdf->Cell(156, 7, $latin('IVA 0% (Art. 2-A LIVA Miel Natural) / IVA 16% Desglosado (Insumos):'), 1, 0, 'R');
        $pdf->Cell(34, 7, '$'.number_format($iva16Total, 2), 1, 1, 'R');
        $pdf->Cell(156, 8, 'TOTAL MXN (COINCIDE CON COBRO):', 1, 0, 'R');
        $pdf->Cell(34, 8, '$'.number_format($totalFinal, 2), 1, 1, 'R');

        if ($venta->metodo_pago === 'Efectivo' && $venta->monto_recibido !== null) {
            $pdf->SetFont('Arial', '', 8.5);
            $pdf->Cell(156, 7, 'Efectivo Recibido:', 1, 0, 'R');
            $pdf->Cell(34, 7, '$'.number_format((float) $venta->monto_recibido, 2), 1, 1, 'R');
            $pdf->Cell(156, 7, 'Cambio Entregado:', 1, 0, 'R');
            $pdf->Cell(34, 7, '$'.number_format((float) ($venta->cambio ?? 0), 2), 1, 1, 'R');
        }

        $pdf->Ln(5);
        $pdf->SetFont('Arial', 'I', 8);
        $pdf->SetTextColor(100, 116, 139);
        $uuidTexto = $venta->folio_fiscal_uuid
            ? "Folio Fiscal SAT (UUID): {$venta->folio_fiscal_uuid}"
            : 'AVISO LEGAL (CFF Art. 29): Este documento es una Nota de Venta / Pre-Factura SIN EFECTOS FISCALES hasta su timbrado oficial ante el SAT (UUID) mediante un PAC autorizado.';
        $pdf->MultiCell(190, 5, $latin($uuidTexto));

        $this->audit->log('EXPORT_PDF', 'comprobante_fiscal', $venta->id);

        return response($pdf->Output('S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"comprobante_{$folio}.pdf\"",
        ]);
    }

    /**
     * GET /api/pagos/ventas/{id}/estado
     * Consulta ligera en tiempo real para detectar confirmación automática vía Webhook.
     */
    public function estadoPago(int $id): JsonResponse
    {
        $venta = Venta::select(['id', 'estado_pagos', 'metodo_pago', 'referencia_pago', 'total', 'updated_at'])
            ->findOrFail($id);

        return response()->json([
            'id' => $venta->id,
            'estado_pagos' => $venta->estado_pagos,
            'metodo_pago' => $venta->metodo_pago,
            'referencia_pago' => $venta->referencia_pago,
            'total' => $venta->total,
            'pagado' => $venta->estado_pagos === 'Pagado',
        ]);
    }

    /**
     * POST /api/webhooks/mercadopago (Público, protegido con firma HMAC-SHA256)
     */
    public function webhookMercadoPago(Request $request): JsonResponse
    {
        $result = $this->pagos->procesarWebhookMercadoPago(
            $request->all(),
            $request->header('x-signature'),
            $request->header('x-request-id')
        );

        return response()->json(['message' => $result['message']], $result['status']);
    }
}
