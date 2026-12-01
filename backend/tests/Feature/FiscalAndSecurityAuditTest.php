<?php

namespace Tests\Feature;

use App\Models\CatalogoInsumo;
use App\Models\Cliente;
use App\Models\Inventario;
use App\Models\User;
use App\Models\Venta;
use App\Services\JwtService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FiscalAndSecurityAuditTest extends TestCase
{
    use RefreshDatabase;

    private function authHeader(User $user): array
    {
        $jwt = app(JwtService::class)->issue($user);

        return ['Authorization' => 'Bearer '.$jwt['token']];
    }

    private function makeUser(string $rol, string $usuario): User
    {
        return User::create([
            'nombre' => "Usuario {$usuario}",
            'usuario' => $usuario,
            'email' => "{$usuario}@apiarios.test",
            'telefono' => '7711234567',
            'password' => 'Secret123',
            'rol' => $rol,
            'estado' => 'Activo',
        ]);
    }

    public function test_vendedor_no_puede_manipular_precio_unitario_en_pos(): void
    {
        $vendedor = $this->makeUser('Vendedor', 'vend_sec');
        $admin = $this->makeUser('Administrador', 'adm_sec');

        $cliente = Cliente::create([
            'nombre' => 'Cliente POS',
            'telefono' => '7719998888',
            'direccion' => 'Huejutla Centro 12',
            'tipo_cliente' => 'Público general',
            'consentimiento_privacidad' => true,
        ]);

        $articulo = CatalogoInsumo::create([
            'nombre' => 'Miel Multiflora 1Kg',
            'categoria' => 'Producto Terminado',
            'unidad_medida' => 'Kg',
            'precio_referencia' => 180.00,
        ]);

        Inventario::create([
            'id_articulo' => $articulo->id,
            'cantidad_disponible' => 50,
            'stock_minimo' => 5,
            'alerta_stock' => false,
        ]);

        // Vendedor intenta alterar precio_unitario a $0.01 (CWE-472) -> servidor impone $180.00
        $resVendedor = $this->postJson('/api/ventas', [
            'id_cliente' => $cliente->id,
            'fecha' => now()->toDateString(),
            'metodo_pago' => 'Efectivo',
            'estado_pagos' => 'Pagado',
            'monto_recibido' => 500,
            'productos' => [
                ['id' => $articulo->id, 'cantidad' => 2, 'precio_unitario' => 0.01],
            ],
        ], $this->authHeader($vendedor));

        $resVendedor->assertCreated();
        $this->assertEquals(360.0, (float) $resVendedor->json('total'));

        // Administrador sí puede aplicar descuento especial auditado
        $resAdmin = $this->postJson('/api/ventas', [
            'id_cliente' => $cliente->id,
            'fecha' => now()->toDateString(),
            'metodo_pago' => 'Efectivo',
            'estado_pagos' => 'Pagado',
            'monto_recibido' => 300,
            'productos' => [
                ['id' => $articulo->id, 'cantidad' => 2, 'precio_unitario' => 150.00],
            ],
        ], $this->authHeader($admin));

        $resAdmin->assertCreated();
        $this->assertEquals(300.0, (float) $resAdmin->json('total'));
    }

    public function test_webhook_mercadopago_bloquea_path_traversal_y_sincroniza_cfdi_pue(): void
    {
        config([
            'pagos.mercadopago.access_token' => 'TEST-token-sec',
            'pagos.mercadopago.webhook_secret' => 'sec_hmac_key_2026',
        ]);

        Http::fake([
            'https://api.mercadopago.com/v1/payments/99887766' => Http::response([
                'id' => 99887766,
                'status' => 'approved',
                'transaction_amount' => 500.00,
                'external_reference' => 'VTA-1',
                'payment_method_id' => 'visa',
                'payment_type_id' => 'credit_card',
            ], 200),
        ]);

        // 1) Intento de path traversal en data.id -> rechazado 400 antes de hacer petición saliente
        $this->postJson('/api/webhooks/mercadopago', [
            'data' => ['id' => '../../v1/users/me'],
        ])->assertStatus(400);

        Http::assertNothingSent();

        // 2) Webhook válido -> actualiza a Pagado + PUE + forma_pago_sat 04
        $admin = $this->makeUser('Administrador', 'adm_wh_cfdi');
        $cliente = Cliente::create([
            'nombre' => 'Cliente Webhook CFDI',
            'telefono' => '7712223333',
            'direccion' => 'Huejutla 44',
            'tipo_cliente' => 'Mayoristas',
            'consentimiento_privacidad' => true,
        ]);

        $venta = Venta::create([
            'id_cliente' => $cliente->id,
            'user_id' => $admin->id,
            'fecha' => now()->toDateString(),
            'total' => 500.00,
            'metodo_pago' => 'Tarjeta de crédito/débito',
            'estado_pagos' => 'Pendiente',
            'forma_pago_sat' => '99',
            'metodo_pago_sat' => 'PPD',
        ]);

        $ts = (string) time();
        $reqId = 'req-audit-001';
        $dataId = '99887766';
        $manifest = "id:{$dataId};request-id:{$reqId};ts:{$ts};";
        $sig = hash_hmac('sha256', $manifest, 'sec_hmac_key_2026');

        $this->postJson('/api/webhooks/mercadopago', [
            'data' => ['id' => $dataId],
        ], [
            'x-signature' => "ts={$ts},v1={$sig}",
            'x-request-id' => $reqId,
        ])->assertOk();

        $venta->refresh();
        $this->assertSame('Pagado', $venta->estado_pagos);
        $this->assertSame('PUE', $venta->metodo_pago_sat);
        $this->assertSame('04', $venta->forma_pago_sat);
        $this->assertSame('MP-99887766', $venta->referencia_pago);
    }

    public function test_estado_pago_tiempo_real_respeta_rbac(): void
    {
        $vendedor = $this->makeUser('Vendedor', 'vend_rt');
        $apicultor = $this->makeUser('Apicultor de campo', 'api_rt');

        $cliente = Cliente::create([
            'nombre' => 'Cliente Tiempo Real',
            'telefono' => '7714445555',
            'direccion' => 'Huejutla 99',
            'tipo_cliente' => 'Público general',
            'consentimiento_privacidad' => true,
        ]);

        $venta = Venta::create([
            'id_cliente' => $cliente->id,
            'user_id' => $vendedor->id,
            'fecha' => now()->toDateString(),
            'total' => 250.00,
            'metodo_pago' => 'Transferencia bancaria',
            'estado_pagos' => 'Pendiente',
        ]);

        $this->getJson("/api/pagos/ventas/{$venta->id}/estado", $this->authHeader($vendedor))
            ->assertOk()
            ->assertJsonPath('pagado', false)
            ->assertJsonPath('estado_pagos', 'Pendiente');

        $this->getJson("/api/pagos/ventas/{$venta->id}/estado", $this->authHeader($apicultor))
            ->assertForbidden();
    }

    public function test_sat_cfdi_40_valida_catalogos_y_bloquea_reversion_venta_timbrada(): void
    {
        $admin = $this->makeUser('Administrador', 'adm_cfdi');
        $headers = $this->authHeader($admin);

        // Rechaza claves SAT inventadas (regimen_fiscal=999, uso_cfdi=XXXX)
        $this->postJson('/api/clientes', [
            'nombre' => 'Empresa Fiscal Test',
            'telefono' => '7715556666',
            'direccion' => 'Av. Principal 100',
            'tipo_cliente' => 'Mayoristas',
            'rfc' => 'EFT260101AB1',
            'regimen_fiscal' => '999',
            'codigo_postal' => '43000',
            'uso_cfdi' => 'XXXX',
            'consentimiento_privacidad' => true,
        ], $headers)->assertUnprocessable()->assertJsonValidationErrors(['regimen_fiscal', 'uso_cfdi']);

        // Venta timbrada con UUID no puede revertirse a Pendiente ni eliminarse (CFF Art. 29-A)
        $cliente = Cliente::create([
            'nombre' => 'Cliente Timbrado',
            'telefono' => '7715557777',
            'direccion' => 'Av. Principal 101',
            'tipo_cliente' => 'Mayoristas',
            'rfc' => 'CTI260101AB1',
            'regimen_fiscal' => '601',
            'codigo_postal' => '43000',
            'uso_cfdi' => 'G03',
            'consentimiento_privacidad' => true,
        ]);

        $venta = Venta::create([
            'id_cliente' => $cliente->id,
            'user_id' => $admin->id,
            'fecha' => now()->toDateString(),
            'total' => 1200.00,
            'metodo_pago' => 'Transferencia bancaria',
            'estado_pagos' => 'Pagado',
            'requiere_factura' => true,
            'forma_pago_sat' => '03',
            'metodo_pago_sat' => 'PUE',
            'uso_cfdi' => 'G03',
            'folio_fiscal_uuid' => '550E8400-E29B-41D4-A716-446655440000',
        ]);

        $this->patchJson("/api/ventas/{$venta->id}/estado", [
            'estado_pagos' => 'Pendiente',
        ], $headers)->assertUnprocessable();

        $this->deleteJson("/api/ventas/{$venta->id}", [], $headers)
            ->assertUnprocessable();
    }

    public function test_lookup_account_no_expone_rol_y_admin_no_puede_degradarse(): void
    {
        $admin = $this->makeUser('Administrador', 'adm_priv');

        $lookup = $this->postJson('/api/auth/lookup-account', [
            'identificador' => 'adm_priv',
        ])->assertOk();

        $this->assertArrayNotHasKey('rol', $lookup->json('cuenta'));

        $this->putJson("/api/usuarios/{$admin->id}", [
            'rol' => 'Vendedor',
        ], $this->authHeader($admin))->assertUnprocessable();
    }

    public function test_aviso_privacidad_v1_1_y_filtros_fecha_seguros(): void
    {
        $admin = $this->makeUser('Administrador', 'adm_legal');

        $aviso = $this->getJson('/api/privacidad/aviso')->assertOk();
        $this->assertSame('1.1', $aviso->json('version'));
        $this->assertStringContainsString('PCI-DSS', (string) $aviso->json('datos_sensibles'));

        // Fechas malformadas no deben lanzar 500 (resiliencia PostgreSQL / Supabase)
        $this->getJson('/api/ventas?desde=no-es-fecha&hasta=99-99', $this->authHeader($admin))->assertOk();
        $this->getJson('/api/auditoria/logs?desde=invalid&hasta=invalid', $this->authHeader($admin))->assertOk();
    }
}
