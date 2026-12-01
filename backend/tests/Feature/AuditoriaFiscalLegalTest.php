<?php

namespace Tests\Feature;

use App\Models\CatalogoInsumo;
use App\Models\Cliente;
use App\Models\Inventario;
use App\Models\User;
use App\Models\Venta;
use App\Services\JwtService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditoriaFiscalLegalTest extends TestCase
{
    use RefreshDatabase;

    private function headerFor(User $user): array
    {
        return ['Authorization' => 'Bearer '.app(JwtService::class)->issue($user)['token']];
    }

    public function test_cff_sincroniza_ppd_a_pue_y_protege_cfdi_timbrado_contra_borrado(): void
    {
        $admin = User::create([
            'nombre' => 'Auditor Admin',
            'usuario' => 'auditor_admin',
            'email' => 'auditor@apiarios.mx',
            'telefono' => '7714445566',
            'password' => 'Auditor123!',
            'rol' => 'Administrador',
            'estado' => 'Activo',
        ]);

        $cliente = Cliente::create([
            'nombre' => 'Comercializadora Fiscal',
            'telefono' => '7715556677',
            'direccion' => 'Huejutla Centro 50',
            'tipo_cliente' => 'Mayoristas',
            'rfc' => 'CFI200101XY9',
            'regimen_fiscal' => '601',
            'codigo_postal' => '43000',
            'uso_cfdi' => 'G01',
            'consentimiento_privacidad' => true,
        ]);

        $articulo = CatalogoInsumo::create([
            'nombre' => 'Miel Multiflora',
            'categoria' => 'Producto Terminado',
            'unidad_medida' => 'Kg',
            'precio_referencia' => 180.00,
        ]);

        Inventario::create([
            'id_articulo' => $articulo->id,
            'cantidad_disponible' => 30,
            'stock_minimo' => 5,
            'alerta_stock' => false,
        ]);

        $headers = $this->headerFor($admin);

        // 1) Venta Pendiente por Transferencia -> PPD / 99
        $res = $this->postJson('/api/ventas', [
            'id_cliente' => $cliente->id,
            'fecha' => now()->toDateString(),
            'metodo_pago' => 'Transferencia bancaria',
            'estado_pagos' => 'Pendiente',
            'requiere_factura' => true,
            'productos' => [['id' => $articulo->id, 'cantidad' => 2, 'precio_unitario' => 180]],
        ], $headers)
            ->assertStatus(201)
            ->assertJsonPath('data.metodo_pago_sat', 'PPD')
            ->assertJsonPath('data.forma_pago_sat', '99');

        $ventaId = $res->json('id_venta');

        // 2) Al marcarla Pagado (aún sin UUID), se actualiza automáticamente a PUE / 03
        $this->patchJson("/api/ventas/{$ventaId}/estado", ['estado_pagos' => 'Pagado'], $headers)
            ->assertOk()
            ->assertJsonPath('data.metodo_pago_sat', 'PUE')
            ->assertJsonPath('data.forma_pago_sat', '03');

        // 3) Una vez timbrada con UUID SAT, NO se puede eliminar físicamente (422 CFF Art. 29-A)
        Venta::whereKey($ventaId)->update(['folio_fiscal_uuid' => '550e8400-e29b-41d4-a716-446655440000']);
        $this->deleteJson("/api/ventas/{$ventaId}", [], $headers)->assertStatus(422);
    }

    public function test_lfpdppp_arco_y_rbac_estricto_en_bancos_y_reportes(): void
    {
        $vendedor = User::create([
            'nombre' => 'Vendedor Campo',
            'usuario' => 'vend_rbac',
            'email' => 'vend_rbac@apiarios.mx',
            'telefono' => '7718889900',
            'password' => 'Vend1234!',
            'rol' => 'Vendedor',
            'estado' => 'Activo',
        ]);

        // Vendedor NO puede agregar cuentas bancarias ni descargar estado financiero (403)
        $vendHeaders = $this->headerFor($vendedor);
        $this->postJson('/api/pagos/cuentas', [
            'banco' => 'HSBC México',
            'titular' => 'No Autorizado',
            'clabe' => '012290001234567899',
        ], $vendHeaders)->assertStatus(403);

        $this->getJson('/api/reportes/pdf/financiero', $vendHeaders)->assertStatus(403);

        // Solicitud ARCO pública (LFPDPPP Art. 32: plazo legal de 20 días hábiles)
        $this->postJson('/api/privacidad/arco', [
            'solicitante_nombre' => 'Elena Morales Cruz',
            'correo_contacto' => 'elena@ejemplo.com',
            'tipo_titular' => 'Cliente',
            'tipo_derecho' => 'Acceso',
            'descripcion' => 'Solicito conocer los datos personales registrados en mi expediente comercial.',
        ])->assertStatus(201)->assertJsonStructure(['folio', 'fecha_limite_respuesta']);
    }

    public function test_catalogo_medicamentos_crud_y_dias_retiro_senasica(): void
    {
        $admin = User::create([
            'nombre' => 'Admin Sanidad',
            'usuario' => 'admin_med',
            'email' => 'med@apiarios.mx',
            'telefono' => '7716667788',
            'password' => 'Med12345!',
            'rol' => 'Administrador',
            'estado' => 'Activo',
        ]);
        $headers = $this->headerFor($admin);

        // 5 medicamentos precargados por migración
        $this->getJson('/api/medicamentos', $headers)->assertOk()->assertJsonCount(5, 'data');

        // Crear nuevo medicamento veterinario
        $created = $this->postJson('/api/medicamentos', [
            'nombre' => 'Ácido Fórmico 65%',
            'principio_activo' => 'Ácido fórmico',
            'enfermedad_objetivo' => 'Varroa',
            'dosis_recomendada' => '1 almohadilla por colmena',
            'dias_retiro' => 14,
            'registro_senasica' => 'Q-SENASICA-FOR',
        ], $headers)->assertStatus(201);

        $medId = $created->json('data.id');
        $this->putJson("/api/medicamentos/{$medId}", ['dias_retiro' => 21], $headers)
            ->assertOk()
            ->assertJsonPath('data.dias_retiro', 21);

        $this->deleteJson("/api/medicamentos/{$medId}", [], $headers)->assertOk();
    }
}
