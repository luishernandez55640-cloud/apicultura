<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PasswordResetCode;
use App\Models\User;
use App\Services\AuditService;
use App\Services\JwtService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function __construct(
        private readonly JwtService $jwt,
        private readonly AuditService $audit
    ) {}

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'usuario' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string', 'max:128'],
        ]);

        $loginId = trim($credentials['usuario']);
        $user = User::where('usuario', $loginId)
            ->orWhere('email', $loginId)
            ->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            $this->audit->log('LOGIN_FAILED', 'auth', $user?->id, [
                'usuario' => $credentials['usuario'],
            ], null, $request);

            return response()->json([
                'message' => 'Credenciales incorrectas.',
            ], 401);
        }

        if (! $user->isActive()) {
            $this->audit->log('LOGIN_BLOCKED_INACTIVE', 'auth', $user->id, null, $user, $request);

            return response()->json([
                'message' => 'La cuenta se encuentra inactiva. Contacte al administrador.',
            ], 403);
        }

        $tokenData = $this->jwt->issue($user);

        $this->audit->log('LOGIN_SUCCESS', 'auth', $user->id, ['rol' => $user->rol], $user, $request);

        return response()->json([
            'token' => $tokenData['token'],
            'token_type' => $tokenData['token_type'],
            'expires_in' => $tokenData['expires_in'],
            'user' => [
                'id' => $user->id,
                'nombre' => $user->nombre,
                'usuario' => $user->usuario,
                'email' => $user->email,
                'rol' => $user->rol,
                'estado' => $user->estado,
                'aviso_privacidad_aceptado_at' => $user->aviso_privacidad_aceptado_at,
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'user' => [
                'id' => $user->id,
                'nombre' => $user->nombre,
                'telefono' => $user->telefono,
                'usuario' => $user->usuario,
                'email' => $user->email,
                'rol' => $user->rol,
                'estado' => $user->estado,
                'aviso_privacidad_aceptado_at' => $user->aviso_privacidad_aceptado_at,
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $payload = $request->attributes->get('jwt_payload');
        if (is_array($payload)) {
            $this->jwt->revoke($payload);
        }

        $this->audit->log('LOGOUT', 'auth', $request->user()?->id);

        return response()->json(['message' => 'Sesión cerrada correctamente.']);
    }

    public function aceptarPrivacidad(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->update(['aviso_privacidad_aceptado_at' => now()]);
        $this->audit->log('PRIVACY_ACCEPTED', 'users', $user->id);

        return response()->json([
            'message' => 'Aceptación del Aviso de Privacidad registrada.',
            'aviso_privacidad_aceptado_at' => $user->aviso_privacidad_aceptado_at,
        ]);
    }

    /**
     * POST /api/auth/lookup-account
     * Paso 1 estilo Facebook: encuentra la cuenta y devuelve datos enmascarados + canales disponibles.
     */
    public function lookupAccount(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'identificador' => ['required', 'string', 'min:3', 'max:150'],
        ]);

        $id = trim($validated['identificador']);
        $user = User::where('estado', 'Activo')
            ->where(function ($q) use ($id) {
                $q->where('usuario', $id)
                    ->orWhere('email', $id)
                    ->orWhere('telefono', $id);
            })
            ->first();

        if (! $user) {
            $this->audit->log('ACCOUNT_LOOKUP_NOT_FOUND', 'auth', null, null, null, $request);

            return response()->json([
                'message' => 'No encontramos ninguna cuenta activa con esos datos. Verifica tu correo, teléfono o usuario.',
            ], 404);
        }

        $canales = [];
        if (! empty($user->telefono)) {
            $canales[] = [
                'tipo' => 'whatsapp',
                'etiqueta' => 'Enviar código por WhatsApp',
                'destino' => $this->maskDestination((string) $user->telefono, 'whatsapp'),
            ];
        }
        if (! empty($user->email)) {
            $canales[] = [
                'tipo' => 'gmail',
                'etiqueta' => 'Enviar código por correo electrónico',
                'destino' => $this->maskDestination((string) $user->email, 'gmail'),
            ];
        }

        if (empty($canales)) {
            return response()->json([
                'message' => 'Esta cuenta no tiene correo ni teléfono configurados. Contacta al administrador.',
            ], 422);
        }

        $partes = preg_split('/\s+/', trim($user->nombre)) ?: ['U'];
        $iniciales = mb_strtoupper(mb_substr($partes[0], 0, 1).(isset($partes[1]) ? mb_substr($partes[1], 0, 1) : ''));
        $nombreVisible = $partes[0].(isset($partes[1]) ? ' '.mb_substr($partes[1], 0, 1).'***' : '');

        return response()->json([
            'cuenta' => [
                'iniciales' => $iniciales,
                'nombre' => $nombreVisible,
                'canales' => $canales,
            ],
        ]);
    }

    /**
     * POST /api/auth/verify-reset-code
     * Paso 3 estilo Facebook: valida el código OTP de 6 dígitos antes de pedir la nueva contraseña.
     */
    public function verifyResetCode(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'identificador' => ['required', 'string', 'min:3', 'max:150'],
            'codigo' => ['required', 'digits:6'],
        ]);

        $id = trim($validated['identificador']);
        $user = User::where('estado', 'Activo')
            ->where(function ($q) use ($id) {
                $q->where('usuario', $id)
                    ->orWhere('email', $id)
                    ->orWhere('telefono', $id);
            })
            ->first();

        if (! $user) {
            return response()->json(['message' => 'El código ingresado es incorrecto o ha expirado.'], 422);
        }

        $record = PasswordResetCode::where('user_id', $user->id)
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();

        if (! $record || ! Hash::check($validated['codigo'], $record->code_hash)) {
            if ($record) {
                $attemptsKey = "otp_attempts:{$record->id}";
                $attempts = (int) Cache::get($attemptsKey, 0) + 1;
                Cache::put($attemptsKey, $attempts, now()->addMinutes(15));
                if ($attempts >= 5) {
                    $record->update(['used_at' => now()]);
                    $this->audit->log('PASSWORD_RESET_LOCKED', 'auth', $user->id, ['reason' => 'max_otp_attempts'], $user, $request);
                }
            }

            return response()->json(['message' => 'El código ingresado es incorrecto o ha expirado.'], 422);
        }

        return response()->json(['message' => 'Código verificado correctamente. Ahora elige tu nueva contraseña.']);
    }

    /**
     * POST /api/auth/forgot-password
     * Generates a hashed 6-digit OTP (15 min TTL) for WhatsApp or Gmail delivery.
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'identificador' => ['required', 'string', 'min:3', 'max:150'],
            'canal' => ['required', Rule::in(['whatsapp', 'gmail'])],
        ]);

        $id = trim($validated['identificador']);
        $canal = $validated['canal'];

        $user = User::where('estado', 'Activo')
            ->where(function ($q) use ($id) {
                $q->where('usuario', $id)
                    ->orWhere('email', $id)
                    ->orWhere('telefono', $id);
            })
            ->first();

        // Generic response to mitigate user enumeration (missing user or missing channel)
        $genericResponse = response()->json([
            'message' => 'Si los datos coinciden con una cuenta activa, se enviará un código de recuperación en breve.',
        ]);

        if (! $user) {
            $this->audit->log('PASSWORD_RESET_UNKNOWN', 'auth', null, ['canal' => $canal], null, $request);

            return $genericResponse;
        }

        if (($canal === 'gmail' && empty($user->email)) || ($canal === 'whatsapp' && empty($user->telefono))) {
            $this->audit->log('PASSWORD_RESET_NO_CHANNEL', 'auth', $user->id, ['canal' => $canal], $user, $request);

            return $genericResponse;
        }

        // Invalidate previous unused codes
        PasswordResetCode::where('user_id', $user->id)
            ->whereNull('used_at')
            ->update(['used_at' => now()]);

        $code = (string) random_int(100000, 999999);
        $destino = $canal === 'gmail' ? (string) $user->email : (string) $user->telefono;

        PasswordResetCode::create([
            'user_id' => $user->id,
            'canal' => $canal,
            'destino' => $destino,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(15),
        ]);

        $whatsappUrl = null;
        if ($canal === 'gmail') {
            try {
                Mail::raw(
                    "Hola {$user->nombre},\n\nTu código de recuperación para Apiarios del Valle es: {$code}\nVence en 15 minutos.\n\nSi no solicitaste este cambio, ignora este mensaje.",
                    function ($message) use ($destino) {
                        $message->to($destino)->subject('Código de recuperación - Apiarios del Valle');
                    }
                );
            } catch (\Throwable $e) {
                Log::warning('SMTP Gmail no configurado en local; código registrado en log.', ['error' => $e->getMessage()]);
            }
        } else {
            $digits = preg_replace('/\D+/', '', $destino);
            if (strlen($digits) === 10) {
                $digits = '52'.$digits; // Prefijo México
            }
            $texto = rawurlencode("Apiarios del Valle - Tu código de recuperación es: {$code} (válido 15 min).");
            $whatsappUrl = "https://wa.me/{$digits}?text={$texto}";
        }

        $this->audit->log('PASSWORD_RESET_REQUESTED', 'auth', $user->id, ['canal' => $canal], $user, $request);

        $response = [
            'message' => $canal === 'gmail'
                ? 'Se envió un código de 6 dígitos a tu correo Gmail registrado (válido por 15 minutos).'
                : 'Se generó tu código de 6 dígitos para WhatsApp (válido por 15 minutos).',
            'canal' => $canal,
            'destino_enmascarado' => $this->maskDestination($destino, $canal),
        ];

        // Only expose local test helper when APP_ENV=local (never in production)
        if (app()->environment('local')) {
            $response['whatsapp_url'] = $whatsappUrl;
            $response['codigo_entorno_local'] = $code;
        }

        return response()->json($response);
    }

    /**
     * POST /api/auth/reset-password
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'identificador' => ['required', 'string', 'min:3', 'max:150'],
            'codigo' => ['required', 'digits:6'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);

        $id = trim($validated['identificador']);
        $user = User::where('estado', 'Activo')
            ->where(function ($q) use ($id) {
                $q->where('usuario', $id)
                    ->orWhere('email', $id)
                    ->orWhere('telefono', $id);
            })
            ->first();

        if (! $user) {
            return response()->json(['message' => 'Código inválido o expirado.'], 422);
        }

        $record = PasswordResetCode::where('user_id', $user->id)
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();

        if (! $record || ! Hash::check($validated['codigo'], $record->code_hash)) {
            if ($record) {
                $attemptsKey = "otp_attempts:{$record->id}";
                $attempts = (int) Cache::get($attemptsKey, 0) + 1;
                Cache::put($attemptsKey, $attempts, now()->addMinutes(15));
                if ($attempts >= 5) {
                    $record->update(['used_at' => now()]);
                    $this->audit->log('PASSWORD_RESET_LOCKED', 'auth', $user->id, ['reason' => 'max_otp_attempts'], $user, $request);
                }
            }

            $this->audit->log('PASSWORD_RESET_FAILED', 'auth', $user->id, null, $user, $request);

            return response()->json(['message' => 'El código ingresado es incorrecto o ha expirado.'], 422);
        }

        Cache::forget("otp_attempts:{$record->id}");
        $user->update(['password' => $validated['password']]);
        $record->update(['used_at' => now()]);

        $this->audit->log('PASSWORD_RESET_SUCCESS', 'auth', $user->id, ['canal' => $record->canal], $user, $request);

        return response()->json([
            'message' => 'Contraseña restablecida correctamente. Ya puedes iniciar sesión con tu nueva contraseña.',
        ]);
    }

    private function maskDestination(string $dest, string $canal): string
    {
        if ($canal === 'gmail' && str_contains($dest, '@')) {
            [$local, $domain] = explode('@', $dest, 2);
            return substr($local, 0, 2).'***@'.$domain;
        }

        return '***-***-'.substr(preg_replace('/\D+/', '', $dest), -4);
    }
}
