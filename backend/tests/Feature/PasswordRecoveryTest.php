<?php

namespace Tests\Feature;

use App\Models\PasswordResetCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_recuperacion_por_whatsapp_y_gmail_completa_con_bloqueo_por_fuerza_bruta(): void
    {
        $user = User::create([
            'nombre' => 'Carlos Apicultor',
            'usuario' => 'carlos_rec',
            'email' => 'carlos@gmail.com',
            'telefono' => '7711234567',
            'password' => 'ClaveVieja1!',
            'rol' => 'Apicultor de campo',
            'estado' => 'Activo',
        ]);

        // 1) Solicitar código vía WhatsApp usando teléfono
        $resWa = $this->postJson('/api/auth/forgot-password', [
            'identificador' => '7711234567',
            'canal' => 'whatsapp',
        ])->assertOk()
            ->assertJsonPath('canal', 'whatsapp')
            ->assertJsonPath('destino_enmascarado', '***-***-4567');

        $this->assertDatabaseHas('password_reset_codes', [
            'user_id' => $user->id,
            'canal' => 'whatsapp',
        ]);

        // 2) Solicitar código vía Gmail usando correo (invalida el código anterior)
        $this->postJson('/api/auth/forgot-password', [
            'identificador' => 'carlos@gmail.com',
            'canal' => 'gmail',
        ])->assertOk()
            ->assertJsonPath('canal', 'gmail')
            ->assertJsonPath('destino_enmascarado', 'ca***@gmail.com');

        $activeCodes = PasswordResetCode::where('user_id', $user->id)->whereNull('used_at')->count();
        $this->assertSame(1, $activeCodes);

        // 3) Probar intentos fallidos: primeros 4 -> 422, al 5to intento la protección Rate Limit bloquea con 429
        $latest = PasswordResetCode::where('user_id', $user->id)->whereNull('used_at')->latest('id')->firstOrFail();
        $latest->update(['code_hash' => Hash::make('654321')]);

        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/auth/reset-password', [
                'identificador' => 'carlos@gmail.com',
                'codigo' => '000000',
                'password' => 'NuevaClave99!',
                'password_confirmation' => 'NuevaClave99!',
            ])->assertStatus(422);
        }

        // 5to intento en el mismo minuto -> 429 Too Many Requests (anti fuerza bruta activo)
        $this->postJson('/api/auth/reset-password', [
            'identificador' => 'carlos@gmail.com',
            'codigo' => '000000',
            'password' => 'NuevaClave99!',
            'password_confirmation' => 'NuevaClave99!',
        ])->assertStatus(429);

        // 4) Restablecer contraseña correctamente con OTP válido usando el nombre de usuario
        $freshOtp = PasswordResetCode::create([
            'user_id' => $user->id,
            'canal' => 'whatsapp',
            'destino' => '7711234567',
            'code_hash' => Hash::make('482915'),
            'expires_at' => now()->addMinutes(15),
        ]);

        $this->postJson('/api/auth/reset-password', [
            'identificador' => 'carlos_rec',
            'codigo' => '482915',
            'password' => 'NuevaClave99!',
            'password_confirmation' => 'NuevaClave99!',
        ])->assertOk();

        $this->assertNotNull($freshOtp->fresh()->used_at);

        // 5) Contraseña anterior rechazada (401), contraseña nueva aceptada (200)
        $this->postJson('/api/auth/login', [
            'usuario' => 'carlos_rec',
            'password' => 'ClaveVieja1!',
        ])->assertStatus(401);

        $this->postJson('/api/auth/login', [
            'usuario' => 'carlos_rec',
            'password' => 'NuevaClave99!',
        ])->assertOk()->assertJsonStructure(['token', 'user']);
    }

    public function test_flujo_recuperacion_cuatro_pasos_estilo_facebook(): void
    {
        $user = User::create([
            'nombre' => 'Sofía Ramírez Vega',
            'usuario' => 'sofia_fb',
            'email' => 'sofia@empresa.mx',
            'telefono' => '7719876543',
            'password' => 'Inicial123!',
            'rol' => 'Vendedor',
            'estado' => 'Activo',
        ]);

        // Paso 1: Buscar cuenta -> devuelve iniciales, nombre enmascarado y 2 canales enmascarados
        $this->postJson('/api/auth/lookup-account', ['identificador' => 'sofia_fb'])
            ->assertOk()
            ->assertJsonPath('cuenta.iniciales', 'SR')
            ->assertJsonPath('cuenta.nombre', 'Sofía R***')
            ->assertJsonCount(2, 'cuenta.canales');

        // Cuenta inexistente -> 404
        $this->postJson('/api/auth/lookup-account', ['identificador' => 'no_existe_xyz'])->assertStatus(404);

        // Paso 2 y 3: Verificar código OTP antes de cambiar contraseña
        PasswordResetCode::create([
            'user_id' => $user->id,
            'canal' => 'gmail',
            'destino' => 'sofia@empresa.mx',
            'code_hash' => Hash::make('774411'),
            'expires_at' => now()->addMinutes(15),
        ]);

        $this->postJson('/api/auth/verify-reset-code', [
            'identificador' => 'sofia_fb',
            'codigo' => '999999',
        ])->assertStatus(422);

        $this->postJson('/api/auth/verify-reset-code', [
            'identificador' => 'sofia_fb',
            'codigo' => '774411',
        ])->assertOk();

        // Paso 4: Establecer nueva contraseña
        $this->postJson('/api/auth/reset-password', [
            'identificador' => 'sofia_fb',
            'codigo' => '774411',
            'password' => 'Fuerte2026!',
            'password_confirmation' => 'Fuerte2026!',
        ])->assertOk();
    }
}
