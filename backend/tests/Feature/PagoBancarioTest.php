<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\User;
use App\Models\Venta;
use App\Services\JwtService;
use App\Services\PagoBancarioService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PagoBancarioTest extends TestCase
{
    use RefreshDatabase;

    private function authHeader(User $user): array
    {
        $jwt = app(JwtService::class)->issue($user);

        return ['Authorization' => 'Bearer '.$jwt['token']];
    }

    public function test_valida_clabe_banxico_oficial(): void
    {
        $service = app(PagoBancarioService::class);

        $this->assertTrue($service->validarClabeBanxico('012290001234567899'));
        $this->assertFalse($service->validarClabeBanxico('012290001234567890'));
        $this->assertFalse($service->validarClabeBanxico('12345'));
    }

    public function test_genera_ficha_spei_json_y_pdf(): void
    {
        $admin = User::create([
            'nombre' => 'Admin Pagos',
            'usuario' => 'admin_pagos',
            'email' => 'admin_pagos@test.com',
            'telefono' => '7711234567',
            'password' => 'Secret123',
            'rol' => 'Administrador',
            'estado' => 'Activo',
        ]);

        $cliente = Cliente::create([
            'nombre' => 'Tienda Huasteca',
            'telefono' => '7717654321',
            'direccion' => 'Huejutla Centro 10',
            'tipo_cliente' => 'Mayoristas',
            'consentimiento_privacidad' => true,
        ]);

        $venta = Venta::create([
            'id_cliente' => $cliente->id,
            'user_id' => $admin->id,
            'fecha' => now()->toDateString(),
            'total' => 1450.50,
            'metodo_pago' => 'Transferencia bancaria',
            'estado_pagos' => 'Pendiente',
        ]);

        $headers = $this->authHeader($admin);

        $this->getJson("/api/pagos/ventas/{$venta->id}/ficha-spei", $headers)
            ->assertOk()
            ->assertJsonPath('data.clabe_valida', true)
            ->assertJsonPath('data.monto', 1450.5);

        $pdfRes = $this->get("/api/pagos/ventas/{$venta->id}/ficha-spei-pdf", $headers);
        $pdfRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('Content-Type'));
    }

    public function test_webhook_mercadopago_rechaza_firma_invalida_y_concilia_firma_valida(): void
    {
        config([
            'pagos.mercadopago.access_token' => 'TEST-token-demo',
            'pagos.mercadopago.webhook_secret' => 'super_secret_hmac_key',
        ]);

        $admin = User::create([
            'nombre' => 'Admin Webhook',
            'usuario' => 'admin_wh',
            'email' => 'admin_wh@test.com',
            'telefono' => '7711112222',
            'password' => 'Secret123',
            'rol' => 'Administrador',
            'estado' => 'Activo',
        ]);

        $cliente = Cliente::create([
            'nombre' => 'Cliente Mercado Pago',
            'telefono' => '7713334444',
            'direccion' => 'Huejutla 20',
            'tipo_cliente' => 'Público general',
            'consentimiento_privacidad' => true,
        ]);

        $venta = Venta::create([
            'id_cliente' => $cliente->id,
            'user_id' => $admin->id,
            'fecha' => now()->toDateString(),
            'total' => 500.00,
            'metodo_pago' => 'Tarjeta de crédito/débito',
            'estado_pagos' => 'Pendiente',
        ]);

        // 1) Firma inválida -> 401
        $this->postJson('/api/webhooks/mercadopago', ['data' => ['id' => '998877']], [
            'x-signature' => 'ts='.time().',v1=firma_falsa',
            'x-request-id' => 'req-1',
        ])->assertStatus(401);

        // 2) Replay Attack (timestamp antiguo > 5 min) -> 401 incluso con firma HMAC válida
        $oldTs = (string) (time() - 600);
        $oldManifest = "id:998877;request-id:req-old;ts:{$oldTs};";
        $oldSig = hash_hmac('sha256', $oldManifest, 'super_secret_hmac_key');
        $this->postJson('/api/webhooks/mercadopago', ['data' => ['id' => '998877']], [
            'x-signature' => "ts={$oldTs},v1={$oldSig}",
            'x-request-id' => 'req-old',
        ])->assertStatus(401);

        // 3) Firma HMAC válida + timestamp reciente + respuesta oficial simulada -> 200 y marca Pagado
        Http::fake([
            'https://api.mercadopago.com/v1/payments/998877' => Http::response([
                'id' => 998877,
                'status' => 'approved',
                'external_reference' => "VTA-{$venta->id}",
                'transaction_amount' => 500.00,
                'payment_method_id' => 'visa',
            ], 200),
        ]);

        $ts = (string) time();
        $reqId = 'req-valid-1';
        $manifest = "id:998877;request-id:{$reqId};ts:{$ts};";
        $sig = hash_hmac('sha256', $manifest, 'super_secret_hmac_key');

        $this->postJson('/api/webhooks/mercadopago', ['data' => ['id' => '998877']], [
            'x-signature' => "ts={$ts},v1={$sig}",
            'x-request-id' => $reqId,
        ])->assertOk();

        $venta->refresh();
        $this->assertSame('Pagado', $venta->estado_pagos);
        $this->assertSame('MP-998877', $venta->referencia_pago);
    }

    public function test_jwt_anterior_se_revoca_al_cambiar_contrasena_y_forgot_no_enumera(): void
    {
        $user = User::create([
            'nombre' => 'Usuario Seguro',
            'usuario' => 'usr_seguro',
            'email' => null,
            'telefono' => '7719998888',
            'password' => 'ClaveInicial1',
            'rol' => 'Apicultor de campo',
            'estado' => 'Activo',
        ]);

        $oldHeaders = $this->authHeader($user);

        // El JWT funciona antes del cambio de contraseña
        $this->getJson('/api/auth/me', $oldHeaders)->assertOk();

        // forgotPassword sin correo registrado devuelve 200 genérico (no enumera)
        $this->postJson('/api/auth/forgot-password', [
            'identificador' => 'usr_seguro',
            'canal' => 'gmail',
        ])->assertOk();

        // Al cambiar la contraseña, el JWT emitido previamente queda revocado al instante (401)
        $user->update(['password' => 'NuevaClave99']);
        $this->getJson('/api/auth/me', $oldHeaders)->assertStatus(401);
    }
}
