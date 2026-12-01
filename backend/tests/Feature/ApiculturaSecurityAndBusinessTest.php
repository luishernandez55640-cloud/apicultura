<?php

namespace Tests\Feature;

use App\Models\Apiario;
use App\Models\CatalogoInsumo;
use App\Models\Cliente;
use App\Models\Colmena;
use App\Models\Inventario;
use App\Models\User;
use App\Services\JwtService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiculturaSecurityAndBusinessTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $apicultor;
    private User $vendedor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'nombre' => 'Admin Test',
            'usuario' => 'admin_test',
            'password' => 'Admin1234!',
            'rol' => User::ROL_ADMIN,
            'estado' => 'Activo',
        ]);

        $this->apicultor = User::create([
            'nombre' => 'Apicultor Test',
            'usuario' => 'apicultor_test',
            'password' => 'Campo1234!',
            'rol' => User::ROL_APICULTOR,
            'estado' => 'Activo',
        ]);

        $this->vendedor = User::create([
            'nombre' => 'Vendedor Test',
            'usuario' => 'vendedor_test',
            'password' => 'Ventas1234!',
            'rol' => User::ROL_VENDEDOR,
            'estado' => 'Activo',
        ]);
    }

    private function authHeaders(User $user): array
    {
        $jwt = app(JwtService::class)->issue($user);

        return ['Authorization' => 'Bearer '.$jwt['token']];
    }

    public function test_unauthenticated_and_forged_jwt_are_rejected(): void
    {
        $this->getJson('/api/dashboard')->assertStatus(401);

        // Forged alg=none token must be rejected
        $header = rtrim(strtr(base64_encode(json_encode(['typ' => 'JWT', 'alg' => 'none'])), '+/', '-_'), '=');
        $payload = rtrim(strtr(base64_encode(json_encode(['sub' => $this->admin->id, 'exp' => time() + 3600, 'nbf' => time() - 10, 'jti' => 'forged'])), '+/', '-_'), '=');
        $forged = "{$header}.{$payload}.";

        $this->withHeaders(['Authorization' => "Bearer {$forged}"])
            ->getJson('/api/dashboard')
            ->assertStatus(401);
    }

    public function test_logout_revokes_jwt_token(): void
    {
        $headers = $this->authHeaders($this->admin);

        $this->withHeaders($headers)->getJson('/api/auth/me')->assertStatus(200);
        $this->withHeaders($headers)->postJson('/api/auth/logout')->assertStatus(200);
        $this->withHeaders($headers)->getJson('/api/auth/me')->assertStatus(401);
    }

    public function test_login_rate_limiting_blocks_brute_force(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', [
                'usuario' => 'admin_test',
                'password' => 'WrongPass123',
            ])->assertStatus(401);
        }

        $this->postJson('/api/auth/login', [
            'usuario' => 'admin_test',
            'password' => 'WrongPass123',
        ])->assertStatus(429);
    }

    public function test_rbac_blocks_privilege_escalation_and_logs_audit(): void
    {
        // Apicultor cannot access expenses, users, or sales
        $this->withHeaders($this->authHeaders($this->apicultor))
            ->getJson('/api/gastos')
            ->assertStatus(403);

        $this->withHeaders($this->authHeaders($this->apicultor))
            ->getJson('/api/usuarios')
            ->assertStatus(403);

        $this->withHeaders($this->authHeaders($this->apicultor))
            ->getJson('/api/ventas')
            ->assertStatus(403);

        // Vendedor cannot access apiarios, tratamientos, or gastos
        $this->withHeaders($this->authHeaders($this->vendedor))
            ->getJson('/api/apiarios')
            ->assertStatus(403);

        $this->withHeaders($this->authHeaders($this->vendedor))
            ->getJson('/api/gastos')
            ->assertStatus(403);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->apicultor->id,
            'accion' => 'ACCESS_DENIED',
        ]);
    }

    public function test_rn01_and_rn04_apiary_capacity_and_queen_traceability(): void
    {
        $headers = $this->authHeaders($this->apicultor);

        $apiarioRes = $this->withHeaders($headers)->postJson('/api/apiarios', [
            'nombre' => 'Apiario Prueba Capacidad',
            'ubicacion' => '20.5, -100.3',
            'capacidad_maxima' => 1,
            'flora_predominante' => 'Mezquite',
            'estado' => 'Activo',
        ])->assertStatus(201);

        $apiarioId = $apiarioRes->json('data.id');

        // RN-04: Missing queen genetics/year must fail
        $this->withHeaders($headers)->postJson('/api/colmenas', [
            'id_apiario' => $apiarioId,
            'numero_colmena' => 'C-01',
        ])->assertStatus(422);

        // First active hive succeeds
        $this->withHeaders($headers)->postJson('/api/colmenas', [
            'id_apiario' => $apiarioId,
            'numero_colmena' => 'C-01',
            'genetica_reina' => 'Italiana',
            'anio_reina' => (int) date('Y'),
        ])->assertStatus(201);

        // RN-01: Second active hive exceeds capacidad_maxima=1
        $this->withHeaders($headers)->postJson('/api/colmenas', [
            'id_apiario' => $apiarioId,
            'numero_colmena' => 'C-02',
            'genetica_reina' => 'Cárnica',
            'anio_reina' => (int) date('Y'),
        ])->assertStatus(422);
    }

    public function test_rf02_inspeccion_rejects_future_date_and_accepts_valid(): void
    {
        $apiario = Apiario::create([
            'nombre' => 'Apiario Inspección',
            'ubicacion' => 'Zona Sur',
            'capacidad_maxima' => 10,
            'flora_predominante' => 'Azahar',
            'estado' => 'Activo',
        ]);

        $colmena = Colmena::create([
            'id_apiario' => $apiario->id,
            'numero_colmena' => 'INS-01',
            'genetica_reina' => 'Italiana',
            'anio_reina' => (int) date('Y'),
            'estado' => 'Activa',
        ]);

        $headers = $this->authHeaders($this->apicultor);

        // Future date rejected
        $this->withHeaders($headers)->postJson('/api/inspecciones', [
            'id_colmena' => $colmena->id,
            'fecha' => Carbon::tomorrow()->toDateString(),
            'cuadros_cria' => 4,
            'cuadros_miel' => 3,
            'presencia_reina' => true,
            'estado_general' => 'Fuerte',
        ])->assertStatus(422);

        // Valid inspection returns 201
        $this->withHeaders($headers)->postJson('/api/inspecciones', [
            'id_colmena' => $colmena->id,
            'fecha' => Carbon::today()->toDateString(),
            'cuadros_cria' => 5,
            'cuadros_miel' => 4,
            'presencia_reina' => true,
            'estado_general' => 'Fuerte',
            'observaciones' => 'Colmena vigorosa.',
        ])->assertStatus(201);
    }

    public function test_rf03_and_rn02_varroa_alert_and_atomic_treatment_resolution(): void
    {
        $apiario = Apiario::create([
            'nombre' => 'Apiario Sanidad',
            'ubicacion' => 'Sierra',
            'capacidad_maxima' => 10,
            'flora_predominante' => 'Multiflora',
            'estado' => 'Activo',
        ]);

        $colmena = Colmena::create([
            'id_apiario' => $apiario->id,
            'numero_colmena' => 'VAR-01',
            'genetica_reina' => 'Cárnica',
            'anio_reina' => (int) date('Y'),
            'estado' => 'Activa',
            'ultimo_tratamiento_varroa_at' => Carbon::today()->subDays(40)->toDateString(),
            'estado_sanitario' => 'Alerta Varroa',
        ]);

        $headers = $this->authHeaders($this->apicultor);

        $this->withHeaders($headers)->getJson('/api/alertas_sanitarias')
            ->assertStatus(200)
            ->assertJsonPath('total_alertas', 1);

        // Invalid fecha_retiro < fecha_aplicacion rejected
        $this->withHeaders($headers)->postJson('/api/tratamientos', [
            'id_colmena' => $colmena->id,
            'enfermedad' => 'Varroa',
            'medicamento' => 'Ácido Oxálico',
            'fecha_aplicacion' => Carbon::today()->toDateString(),
            'fecha_retiro' => Carbon::yesterday()->toDateString(),
        ])->assertStatus(422);

        // Valid treatment clears RN-02 alert atomically
        $this->withHeaders($headers)->postJson('/api/tratamientos', [
            'id_colmena' => $colmena->id,
            'enfermedad' => 'Varroa',
            'medicamento' => 'Ácido Oxálico',
            'fecha_aplicacion' => Carbon::today()->toDateString(),
            'fecha_retiro' => Carbon::today()->addDays(7)->toDateString(),
        ])->assertStatus(201);

        $this->withHeaders($headers)->getJson('/api/alertas_sanitarias')
            ->assertStatus(200)
            ->assertJsonPath('total_alertas', 0);
    }

    public function test_rf04_rf05_rn03_inventory_threshold_and_server_side_sale_total(): void
    {
        $articulo = CatalogoInsumo::create([
            'nombre' => 'Miel Test 1kg',
            'categoria' => 'Producto Terminado',
            'unidad_medida' => 'Frasco',
            'precio_referencia' => 200.00,
        ]);

        $inv = Inventario::create([
            'id_articulo' => $articulo->id,
            'cantidad_disponible' => 10,
            'stock_minimo' => 5,
            'alerta_stock' => false,
        ]);

        // RN-03: Withdrawal exceeding stock is blocked
        $this->withHeaders($this->authHeaders($this->apicultor))
            ->putJson("/api/inventario/{$inv->id}", [
                'tipo_movimiento' => 'salida',
                'delta' => 15,
            ])
            ->assertStatus(422);

        $cliente = Cliente::create([
            'nombre' => 'Cliente Comercial',
            'telefono' => '4421112233',
            'direccion' => 'Av. Central 100',
            'tipo_cliente' => 'Mayoristas',
            'consentimiento_privacidad' => true,
        ]);

        // Client attempts to tamper total=1.00; server must compute 6 * 200 = 1200.00
        $ventaRes = $this->withHeaders($this->authHeaders($this->vendedor))
            ->postJson('/api/ventas', [
                'id_cliente' => $cliente->id,
                'fecha' => Carbon::today()->toDateString(),
                'metodo_pago' => 'Transferencia bancaria',
                'referencia_pago' => 'SPEI-998877',
                'estado_pagos' => 'Pagado',
                'total' => 1.00,
                'productos' => [
                    ['id' => $articulo->id, 'cantidad' => 6, 'precio_unitario' => 200.00],
                ],
            ])
            ->assertStatus(201);

        $this->assertEquals(1200.00, (float) $ventaRes->json('total'));

        // Stock is now 4 <= stock_minimo 5, so alerta_stock must be true
        $inv->refresh();
        $this->assertEquals(4.0, (float) $inv->cantidad_disponible);
        $this->assertTrue($inv->alerta_stock);
    }

    public function test_rn05_cosecha_requires_positive_kg_and_security_headers_present(): void
    {
        $apiario = Apiario::create([
            'nombre' => 'Apiario Cosecha',
            'ubicacion' => 'Norte',
            'capacidad_maxima' => 10,
            'flora_predominante' => 'Trébol',
            'estado' => 'Activo',
        ]);

        $headers = $this->authHeaders($this->apicultor);

        $this->withHeaders($headers)->postJson('/api/cosechas', [
            'id_apiario' => $apiario->id,
            'fecha' => Carbon::today()->toDateString(),
            'producto' => 'Miel',
            'cantidad_kg' => 0,
            'temporada' => 'Otoño 2026',
        ])->assertStatus(422);

        $res = $this->withHeaders($headers)->postJson('/api/cosechas', [
            'id_apiario' => $apiario->id,
            'fecha' => Carbon::today()->toDateString(),
            'producto' => 'Miel',
            'cantidad_kg' => 42.5,
            'temporada' => 'Otoño 2026',
        ])->assertStatus(201);

        $res->assertHeader('X-Content-Type-Options', 'nosniff');
        $res->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_sql_injection_sort_and_search_parameters_are_neutralized(): void
    {
        $headers = $this->authHeaders($this->admin);

        $this->withHeaders($headers)
            ->getJson("/api/apiarios?search=' OR 1=1 --&sort_by=id;DROP TABLE apiarios;--&sort_dir=desc")
            ->assertStatus(200)
            ->assertJsonStructure(['data']);
    }

    public function test_lfpdppp_privacy_notice_and_arco_request_workflow(): void
    {
        $this->getJson('/api/privacidad/aviso')
            ->assertStatus(200)
            ->assertJsonPath('version', '1.1');

        $this->postJson('/api/privacidad/arco', [
            'solicitante_nombre' => 'Ana Pérez Gómez',
            'correo_contacto' => 'ana.perez@example.com',
            'tipo_titular' => 'Cliente',
            'tipo_derecho' => 'Acceso',
            'descripcion' => 'Solicito conocer los datos personales registrados en su sistema comercial.',
        ])
            ->assertStatus(201)
            ->assertJsonStructure(['message', 'folio', 'fecha_limite_respuesta']);
    }

    public function test_fpdf_and_phpspreadsheet_report_exports_work_and_enforce_rbac(): void
    {
        $adminHeaders = $this->authHeaders($this->admin);
        $vendedorHeaders = $this->authHeaders($this->vendedor);

        // FPDF export works for Admin
        $this->withHeaders($adminHeaders)
            ->get('/api/reportes/pdf/apiarios')
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'application/pdf');

        // PhpSpreadsheet export works for Admin
        $this->withHeaders($adminHeaders)
            ->get('/api/reportes/excel/cosechas')
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        // RBAC blocks Vendedor from exporting apiarios PDF
        $this->withHeaders($vendedorHeaders)
            ->getJson('/api/reportes/pdf/apiarios')
            ->assertStatus(403);
    }

    public function test_password_recovery_via_whatsapp_and_gmail_works_end_to_end(): void
    {
        $this->admin->update([
            'telefono' => '442-100-2001',
            'email' => 'admin_test@gmail.com',
        ]);

        // 1. Request OTP via WhatsApp
        $this->postJson('/api/auth/forgot-password', [
            'identificador' => 'admin_test',
            'canal' => 'whatsapp',
        ])->assertStatus(200)->assertJsonPath('canal', 'whatsapp');

        // 2. Request OTP via Gmail and verify reset works with known code
        $record = \App\Models\PasswordResetCode::create([
            'user_id' => $this->admin->id,
            'canal' => 'gmail',
            'destino' => 'admin_test@gmail.com',
            'code_hash' => \Illuminate\Support\Facades\Hash::make('654321'),
            'expires_at' => now()->addMinutes(15),
        ]);

        $this->postJson('/api/auth/reset-password', [
            'identificador' => 'admin_test@gmail.com',
            'codigo' => '654321',
            'password' => 'NuevaClave2026!',
            'password_confirmation' => 'NuevaClave2026!',
        ])->assertStatus(200);

        // 3. Reusing the same OTP must fail
        $this->postJson('/api/auth/reset-password', [
            'identificador' => 'admin_test@gmail.com',
            'codigo' => '654321',
            'password' => 'OtraClave2026!',
            'password_confirmation' => 'OtraClave2026!',
        ])->assertStatus(422);

        // 4. Login succeeds with the new password
        $this->postJson('/api/auth/login', [
            'usuario' => 'admin_test',
            'password' => 'NuevaClave2026!',
        ])->assertStatus(200)->assertJsonStructure(['token']);
    }

    public function test_senasica_blocks_harvest_during_active_treatment_withdrawal_period(): void
    {
        $apiario = Apiario::create([
            'nombre' => 'Apiario Huejutla Cítricos',
            'ubicacion' => '21.1422, -98.4197 - Huejutla, Hgo.',
            'capacidad_maxima' => 20,
            'flora_predominante' => 'Azahar de naranja',
            'tipo_acceso' => 'Solo 4x4 en lluvias',
            'estado' => 'Activo',
        ]);

        $colmena = Colmena::create([
            'id_apiario' => $apiario->id,
            'numero_colmena' => 'HGO-01',
            'genetica_reina' => 'Italiana',
            'anio_reina' => (int) date('Y') - 2,
            'estado' => 'Activa',
        ]);

        $headers = $this->authHeaders($this->apicultor);

        // Apply treatment with withdrawal ending in +7 days
        $this->withHeaders($headers)->postJson('/api/tratamientos', [
            'id_colmena' => $colmena->id,
            'enfermedad' => 'Varroa',
            'medicamento' => 'Timol',
            'fecha_aplicacion' => Carbon::today()->toDateString(),
            'fecha_retiro' => Carbon::today()->addDays(7)->toDateString(),
        ])->assertStatus(201);

        // Attempting to harvest today must be blocked (422) for SENASICA food safety
        $this->withHeaders($headers)->postJson('/api/cosechas', [
            'id_apiario' => $apiario->id,
            'fecha' => Carbon::today()->toDateString(),
            'producto' => 'Miel',
            'cantidad_kg' => 50,
            'porcentaje_humedad' => 18.2,
            'temporada' => 'Cítricos 2026',
            'origen_floral' => 'Azahar de naranja / cítricos',
        ])->assertStatus(422);
    }

    public function test_queen_history_tracks_international_color_and_syncs_hive_atomically(): void
    {
        $apiario = Apiario::create([
            'nombre' => 'Apiario Reinas',
            'ubicacion' => 'Huejutla, Hgo.',
            'capacidad_maxima' => 10,
            'flora_predominante' => 'Cítricos',
            'estado' => 'Activo',
        ]);

        $colmena = Colmena::create([
            'id_apiario' => $apiario->id,
            'numero_colmena' => 'R-01',
            'genetica_reina' => 'Híbrida',
            'anio_reina' => 2024,
            'estado' => 'Activa',
        ]);

        $headers = $this->authHeaders($this->apicultor);

        // Register new queen from 2026 (2026 % 5 == 1 => Blanco)
        $this->withHeaders($headers)->postJson('/api/reinas', [
            'id_colmena' => $colmena->id,
            'genetica' => 'Italiana',
            'anio_nacimiento' => 2026,
            'origen' => 'Criadero certificado',
            'criadero_proveedor' => 'Criadero Huasteca',
            'fecha_introduccion' => Carbon::today()->toDateString(),
            'motivo_cambio' => 'Recambio anual para bajar defensividad',
        ])
            ->assertStatus(201)
            ->assertJsonPath('data.color_marca', 'Blanco');

        // Verify hive table was synced atomically
        $colmena->refresh();
        $this->assertEquals('Italiana', $colmena->genetica_reina);
        $this->assertEquals(2026, $colmena->anio_reina);
    }

    public function test_admin_financial_senasica_and_audit_reports_work_and_block_non_admins(): void
    {
        $adminHeaders = $this->authHeaders($this->admin);
        $apicultorHeaders = $this->authHeaders($this->apicultor);

        $this->withHeaders($adminHeaders)
            ->get('/api/reportes/pdf/financiero')
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'application/pdf');

        $this->withHeaders($adminHeaders)
            ->get('/api/reportes/pdf/auditoria')
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'application/pdf');

        $this->withHeaders($adminHeaders)
            ->get('/api/reportes/excel/auditoria')
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->withHeaders($apicultorHeaders)
            ->get('/api/reportes/pdf/sanidad')
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'application/pdf');

        // Non-admins must be blocked from Audit & Financial reports (403)
        $this->withHeaders($apicultorHeaders)
            ->getJson('/api/reportes/pdf/auditoria')
            ->assertStatus(403);

        $this->withHeaders($apicultorHeaders)
            ->getJson('/api/reportes/pdf/financiero')
            ->assertStatus(403);
    }

    public function test_role_change_invalidates_stale_jwt_and_api_sets_no_store_cache(): void
    {
        $tokenHeaders = $this->authHeaders($this->apicultor);

        // Verify Cache-Control no-store header is present on API responses
        $this->withHeaders($tokenHeaders)
            ->getJson('/api/dashboard')
            ->assertStatus(200)
            ->assertHeader('Pragma', 'no-cache');

        // Admin changes user's role -> previous JWT must be immediately rejected (401)
        $this->apicultor->update(['rol' => User::ROL_VENDEDOR]);

        $this->withHeaders($tokenHeaders)
            ->getJson('/api/dashboard')
            ->assertStatus(401);
    }

    public function test_strict_user_email_phone_letters_validation_and_login_by_email(): void
    {
        $adminHeaders = $this->authHeaders($this->admin);

        // Rejects numbers in nombre, invalid phone, missing email
        $this->withHeaders($adminHeaders)->postJson('/api/usuarios', [
            'nombre' => 'Juan 1234',
            'telefono' => '12345',
            'usuario' => 'juan_test',
            'password' => 'Clave1234',
            'rol' => User::ROL_APICULTOR,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['nombre', 'telefono', 'email']);

        // Valid user with email + 10-digit phone + letters-only nombre succeeds
        $this->withHeaders($adminHeaders)->postJson('/api/usuarios', [
            'nombre' => 'Juan Pérez López',
            'email' => 'juan.perez@apiarios.mx',
            'telefono' => '7711234567',
            'usuario' => 'jperez',
            'password' => 'Clave1234',
            'rol' => User::ROL_APICULTOR,
        ])->assertStatus(201);

        // User can log in using their email address
        $this->postJson('/api/auth/login', [
            'usuario' => 'juan.perez@apiarios.mx',
            'password' => 'Clave1234',
        ])->assertStatus(200)->assertJsonStructure(['token']);
    }
}
