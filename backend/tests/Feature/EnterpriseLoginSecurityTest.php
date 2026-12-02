<?php

namespace Tests\Feature;

use App\Models\PasswordResetCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class EnterpriseLoginSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_bloqueo_persistente_de_cuenta_frena_fuerza_bruta_distribuida_rotando_ips_y_desbloquea_al_restablecer(): void
    {
        $user = User::create([
            'nombre' => 'Elena Seguridad',
            'usuario' => 'elena_sec',
            'email' => 'elena@apiarios.mx',
            'telefono' => '442-555-8899',
            'password' => 'ClaveSegura2026!',
            'rol' => 'Administrador',
            'estado' => 'Activo',
        ]);

        // 5 intentos fallidos desde 5 IPs distintas (simulando botnet / password spraying distribuido)
        for ($i = 1; $i <= 5; $i++) {
            $res = $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
                ->postJson('/api/auth/login', [
                    'usuario' => 'elena_sec',
                    'password' => "MalaClave{$i}!",
                ]);

            $res->assertStatus(401);
            if ($i === 5) {
                $res->assertJsonPath('account_locked', true);
            }
        }

        // La cuenta debe quedar bloqueada en BD aunque llegue desde una 6ta IP con la contraseña CORRECTA
        $this->assertNotNull($user->fresh()->locked_until);

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])
            ->postJson('/api/auth/login', [
                'usuario' => 'elena_sec',
                'password' => 'ClaveSegura2026!',
            ])->assertStatus(423)
            ->assertJsonStructure(['message', 'retry_after_seconds']);

        // Al restablecer la contraseña mediante OTP válido, la cuenta se desbloquea automáticamente
        PasswordResetCode::create([
            'user_id' => $user->id,
            'canal' => 'gmail',
            'destino' => 'elena@apiarios.mx',
            'code_hash' => Hash::make('918273'),
            'expires_at' => now()->addMinutes(15),
        ]);

        $this->postJson('/api/auth/reset-password', [
            'identificador' => '4425558899', // teléfono normalizado sin guiones
            'codigo' => '918273',
            'password' => 'NuevaCorporativa2027#',
            'password_confirmation' => 'NuevaCorporativa2027#',
        ])->assertOk();

        $this->assertNull($user->fresh()->locked_until);
        $this->assertSame(0, $user->fresh()->failed_login_attempts);

        // Ya puede iniciar sesión inmediatamente con la nueva contraseña
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.100'])
            ->postJson('/api/auth/login', [
                'usuario' => 'ELENA_SEC', // case-insensitive
                'password' => 'NuevaCorporativa2027#',
            ])->assertOk()->assertJsonStructure(['token', 'user']);
    }

    public function test_politica_empresarial_rechaza_reutilizar_contrasena_o_incluir_usuario_o_sin_simbolo(): void
    {
        $user = User::create([
            'nombre' => 'Roberto Campo',
            'usuario' => 'roberto_mx',
            'email' => 'roberto@apiarios.mx',
            'telefono' => '442-333-4455',
            'password' => 'Actual2026!',
            'rol' => 'Apicultor de campo',
            'estado' => 'Activo',
        ]);

        PasswordResetCode::create([
            'user_id' => $user->id,
            'canal' => 'gmail',
            'destino' => 'roberto@apiarios.mx',
            'code_hash' => Hash::make('554433'),
            'expires_at' => now()->addMinutes(15),
        ]);

        // 1) Sin símbolo -> 422
        $this->postJson('/api/auth/reset-password', [
            'identificador' => 'roberto_mx',
            'codigo' => '554433',
            'password' => 'SinSimbolo2026',
            'password_confirmation' => 'SinSimbolo2026',
        ])->assertStatus(422);

        // 2) Reutilizar la contraseña actual -> 422
        $this->postJson('/api/auth/reset-password', [
            'identificador' => 'roberto_mx',
            'codigo' => '554433',
            'password' => 'Actual2026!',
            'password_confirmation' => 'Actual2026!',
        ])->assertStatus(422);

        // 3) Contener el nombre de usuario -> 422
        $this->postJson('/api/auth/reset-password', [
            'identificador' => 'roberto_mx',
            'codigo' => '554433',
            'password' => 'Roberto_mx2026!',
            'password_confirmation' => 'Roberto_mx2026!',
        ])->assertStatus(422);
    }

    public function test_respaldos_bd_son_solo_admin_y_bloquean_path_traversal(): void
    {
        $admin = User::create([
            'nombre' => 'Admin Backup',
            'usuario' => 'admin_bkp',
            'email' => 'admin.bkp@apiarios.mx',
            'telefono' => '442-111-2233',
            'password' => 'AdminBkp2026!',
            'rol' => 'Administrador',
            'estado' => 'Activo',
        ]);
        $vendedor = User::create([
            'nombre' => 'Vendedor Backup',
            'usuario' => 'vend_bkp',
            'email' => 'vend.bkp@apiarios.mx',
            'telefono' => '442-111-2244',
            'password' => 'VendBkp2026!',
            'rol' => 'Vendedor',
            'estado' => 'Activo',
        ]);

        $jwt = app(\App\Services\JwtService::class);
        $adminHeaders = ['Authorization' => 'Bearer '.$jwt->issue($admin)['token']];
        $vendHeaders = ['Authorization' => 'Bearer '.$jwt->issue($vendedor)['token']];

        // Vendedor NO puede listar ni generar respaldos -> 403
        $this->getJson('/api/auditoria/respaldos', $vendHeaders)->assertStatus(403);
        $this->postJson('/api/auditoria/respaldos', [], $vendHeaders)->assertStatus(403);

        // Path Traversal rechazado -> 404
        $this->getJson('/api/auditoria/respaldos/..%2F..%2F.env', $adminHeaders)->assertStatus(404);
        $this->getJson('/api/auditoria/respaldos/malicioso.sql', $adminHeaders)->assertStatus(404);

        // Admin puede generar, descargar y eliminar respaldo válido
        $created = $this->postJson('/api/auditoria/respaldos', [], $adminHeaders)
            ->assertStatus(201)
            ->assertJsonStructure(['message', 'data' => ['archivo', 'tamano_kb', 'sha256']]);

        $archivo = (string) $created->json('data.archivo');
        $this->get("/api/auditoria/respaldos/{$archivo}", $adminHeaders)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/sql; charset=UTF-8');

        $this->deleteJson("/api/auditoria/respaldos/{$archivo}", [], $adminHeaders)->assertOk();
    }
}
