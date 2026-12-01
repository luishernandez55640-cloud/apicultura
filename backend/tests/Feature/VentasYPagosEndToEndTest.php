<?php

namespace Tests\Feature;

use App\Models\CatalogoInsumo;
use App\Models\Cliente;
use App\Models\Inventario;
use App\Models\User;
use App\Services\JwtService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VentasYPagosEndToEndTest extends TestCase
{
    use RefreshDatabase;

    private function setupFixture(): array
    {
        $admin = User::create([
            'nombre' => 'Admin Comercial',
            'usuario' => 'admin_ventas',
            'email' => 'ventas_qa@apiarios.mx',
            'telefono' => '7711002003',
            'password' => 'Ventas123!',
            'rol' => 'Administrador',
            'estado' => 'Activo',
        ]);

        $cliente = Cliente::create([
            'nombre' => 'Supermercado Huasteca',
            'telefono' => '7712223344',
            'direccion' => 'Av. Hidalgo 100, Huejutla',
            'tipo_cliente' => 'Mayoristas',
            'consentimiento_privacidad' => true,
        ]);

        $articulo = CatalogoInsumo::create([
            'nombre' => 'Miel Azahar',
            'categoria' => 'Producto Terminado',
            'unidad_medida' => 'Kg',
            'precio_referencia' => 150.00,
        ]);

        $inventario = Inventario::create([
            'id_articulo' => $articulo->id,
            'cantidad_disponible' => 20.00,
            'stock_minimo' => 5.00,
            'alerta_stock' => false,
        ]);

        $jwt = app(JwtService::class)->issue($admin)['token'];

        return [$admin, $cliente, $articulo, $inventario, ['Authorization' => "Bearer {$jwt}"]];
    }

    public function test_flujo_completo_todos_los_metodos_de_pago_stock_y_anulacion(): void
    {
        [, $cliente, $articulo, $inventario, $headers] = $this->setupFixture();
        $hoy = now()->toDateString();

        // 1) Tarjeta marcada como Pagado SIN folio/autorización -> 422 rechazado
        $this->postJson('/api/ventas', [
            'id_cliente' => $cliente->id,
            'fecha' => $hoy,
            'metodo_pago' => 'Tarjeta de crédito/débito',
            'estado_pagos' => 'Pagado',
            'productos' => [['id' => $articulo->id, 'cantidad' => 2, 'precio_unitario' => 150]],
        ], $headers)->assertStatus(422);

        // 2) Transferencia SPEI en estado Pendiente SIN referencia -> 201 permitido (para enviar ficha SPEI)
        $resSpei = $this->postJson('/api/ventas', [
            'id_cliente' => $cliente->id,
            'fecha' => $hoy,
            'metodo_pago' => 'Transferencia bancaria',
            'estado_pagos' => 'Pendiente',
            'total' => 1.00, // Intento de manipular total desde cliente -> debe ignorarse
            'productos' => [['id' => $articulo->id, 'cantidad' => 4, 'precio_unitario' => 150]],
        ], $headers)->assertStatus(201);

        $ventaSpeiId = $resSpei->json('id_venta');
        $this->assertEquals(600.00, $resSpei->json('total')); // Servidor impuso 4 * 150 = 600
        $this->assertEquals(16.00, $inventario->fresh()->cantidad_disponible);

        // 3) Generar Ficha SPEI JSON + PDF oficial
        $this->getJson("/api/pagos/ventas/{$ventaSpeiId}/ficha-spei", $headers)
            ->assertOk()
            ->assertJsonPath('data.clabe_valida', true)
            ->assertJsonPath('data.monto', 600);

        $this->get("/api/pagos/ventas/{$ventaSpeiId}/ficha-spei-pdf", $headers)
            ->assertOk();

        // 4) Generar Link de Pago Mercado Pago Checkout Pro (con API simulada oficial)
        config([
            'pagos.mercadopago.access_token' => 'TEST-mp-token-live-check',
            'pagos.mercadopago.sandbox' => true,
        ]);
        Http::fake([
            'https://api.mercadopago.com/checkout/preferences' => Http::response([
                'id' => 'pref-123456',
                'sandbox_init_point' => 'https://sandbox.mercadopago.com.mx/checkout/v1/redirect?pref_id=pref-123456',
                'init_point' => 'https://www.mercadopago.com.mx/checkout/v1/redirect?pref_id=pref-123456',
            ], 201),
        ]);

        $this->postJson("/api/pagos/ventas/{$ventaSpeiId}/checkout-online", [], $headers)
            ->assertOk()
            ->assertJsonPath('data.preference_id', 'pref-123456')
            ->assertJsonPath('data.monto', 600);

        // 5) Anular venta devuelve automáticamente los 4 kg al inventario (16 -> 20)
        $this->deleteJson("/api/ventas/{$ventaSpeiId}", [], $headers)->assertOk();
        $this->assertEquals(20.00, $inventario->fresh()->cantidad_disponible);

        // 6) Venta en Efectivo (no requiere referencia) + OXXO Pagado con ticket -> ambos 201
        $this->postJson('/api/ventas', [
            'id_cliente' => $cliente->id,
            'fecha' => $hoy,
            'metodo_pago' => 'Efectivo',
            'estado_pagos' => 'Pagado',
            'productos' => [['id' => $articulo->id, 'cantidad' => 2, 'precio_unitario' => 150]],
        ], $headers)->assertStatus(201);

        $this->postJson('/api/ventas', [
            'id_cliente' => $cliente->id,
            'fecha' => $hoy,
            'metodo_pago' => 'OXXO / Depósito',
            'referencia_pago' => 'OXXO-99887766',
            'estado_pagos' => 'Pagado',
            'productos' => [['id' => $articulo->id, 'cantidad' => 3, 'precio_unitario' => 150]],
        ], $headers)->assertStatus(201);

        $this->assertEquals(15.00, $inventario->fresh()->cantidad_disponible);

        // 7) Stock insuficiente (RN-03: pedir 50 kg habiendo 15 kg) -> 422 rechazado
        $this->postJson('/api/ventas', [
            'id_cliente' => $cliente->id,
            'fecha' => $hoy,
            'metodo_pago' => 'Efectivo',
            'estado_pagos' => 'Pagado',
            'productos' => [['id' => $articulo->id, 'cantidad' => 50, 'precio_unitario' => 150]],
        ], $headers)->assertStatus(422);

        // 8) SAT CFDI 4.0: exigir datos fiscales si requiere_factura = true
        $this->postJson('/api/ventas', [
            'id_cliente' => $cliente->id,
            'fecha' => $hoy,
            'metodo_pago' => 'Transferencia bancaria',
            'referencia_pago' => 'SPEI-CFDI-1',
            'estado_pagos' => 'Pagado',
            'requiere_factura' => true,
            'productos' => [['id' => $articulo->id, 'cantidad' => 1, 'precio_unitario' => 150]],
        ], $headers)->assertStatus(422);

        // Actualizar cliente con RFC, Régimen y CP y emitir venta facturable + Pre-Factura PDF
        $cliente->update(['rfc' => 'SHU200101AB1', 'regimen_fiscal' => '601', 'codigo_postal' => '43000', 'uso_cfdi' => 'G01']);
        $resCfdi = $this->postJson('/api/ventas', [
            'id_cliente' => $cliente->id,
            'fecha' => $hoy,
            'metodo_pago' => 'Transferencia bancaria',
            'referencia_pago' => 'SPEI-CFDI-2',
            'estado_pagos' => 'Pagado',
            'requiere_factura' => true,
            'productos' => [['id' => $articulo->id, 'cantidad' => 1, 'precio_unitario' => 150]],
        ], $headers)
            ->assertStatus(201)
            ->assertJsonPath('data.forma_pago_sat', '03')
            ->assertJsonPath('data.metodo_pago_sat', 'PUE')
            ->assertJsonPath('data.uso_cfdi', 'G01');

        $pdfCfdi = $this->get('/api/pagos/ventas/'.$resCfdi->json('id_venta').'/comprobante-fiscal-pdf', $headers);
        $pdfCfdi->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfCfdi->headers->get('Content-Type'));
    }

    public function test_multibanco_spei_y_control_de_efectivo_con_cambio(): void
    {
        [, $cliente, $articulo, , $headers] = $this->setupFixture();
        $hoy = now()->toDateString();

        // 1) Config devuelve los 3 bancos oficiales iniciales (BBVA, Banorte, Santander)
        $cfg = $this->getJson('/api/pagos/config', $headers)->assertOk();
        $cuentas = $cfg->json('cuentas_bancarias');
        $this->assertCount(3, $cuentas);
        $banorte = collect($cuentas)->firstWhere('banco', 'Banorte');
        $this->assertNotNull($banorte);

        // 2) Venta SPEI eligiendo Banorte -> la ficha SPEI debe salir con Banorte y su CLABE
        $resBanorte = $this->postJson('/api/ventas', [
            'id_cliente' => $cliente->id,
            'fecha' => $hoy,
            'metodo_pago' => 'Transferencia bancaria',
            'id_cuenta_bancaria' => $banorte['id'],
            'estado_pagos' => 'Pendiente',
            'productos' => [['id' => $articulo->id, 'cantidad' => 2, 'precio_unitario' => 150]],
        ], $headers)->assertStatus(201);

        $this->getJson('/api/pagos/ventas/'.$resBanorte->json('id_venta').'/ficha-spei', $headers)
            ->assertOk()
            ->assertJsonPath('data.banco', 'Banorte')
            ->assertJsonPath('data.clabe', $banorte['clabe']);

        // 3) Efectivo insuficiente ($200 para total $300) -> 422 rechazado
        $this->postJson('/api/ventas', [
            'id_cliente' => $cliente->id,
            'fecha' => $hoy,
            'metodo_pago' => 'Efectivo',
            'monto_recibido' => 200,
            'estado_pagos' => 'Pagado',
            'productos' => [['id' => $articulo->id, 'cantidad' => 2, 'precio_unitario' => 150]],
        ], $headers)->assertStatus(422);

        // 4) Efectivo suficiente ($500 para total $300) -> 201 con cambio exacto = $200
        $this->postJson('/api/ventas', [
            'id_cliente' => $cliente->id,
            'fecha' => $hoy,
            'metodo_pago' => 'Efectivo',
            'monto_recibido' => 500,
            'estado_pagos' => 'Pagado',
            'productos' => [['id' => $articulo->id, 'cantidad' => 2, 'precio_unitario' => 150]],
        ], $headers)
            ->assertStatus(201)
            ->assertJsonPath('data.monto_recibido', 500)
            ->assertJsonPath('data.cambio', 200);
    }
}
