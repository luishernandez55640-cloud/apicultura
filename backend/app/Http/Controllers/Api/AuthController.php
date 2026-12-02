<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PasswordResetCode;
use App\Models\User;
use App\Services\AuditService;
use App\Services\JwtService;
use App\Services\OtpDeliveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    /**
     * Valid bcrypt hash used for constant-time verification when a user does not exist
     * (mitigates timing-based username/email enumeration on login).
     */
    private const DUMMY_BCRYPT_HASH = '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

    public function __construct(
        private readonly JwtService $jwt,
        private readonly AuditService $audit,
        private readonly OtpDeliveryService $otpDelivery
    ) {}

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'usuario' => ['required', 'string', 'min:3', 'max:150', 'regex:/^[^\x00-\x1F\x7F]+$/'],
            'password' => ['required', 'string', 'min:6', 'max:128'],
        ], [
            'usuario.required' => 'Ingresa tu usuario o correo electrónico.',
            'usuario.min' => 'El usuario o correo debe tener al menos 3 caracteres.',
            'usuario.regex' => 'El usuario contiene caracteres no permitidos.',
            'password.required' => 'Ingresa tu contraseña.',
            'password.min' => 'La contraseña debe tener al menos 6 caracteres.',
        ]);

        $loginId = trim($credentials['usuario']);
        if ($loginId === '' || mb_strlen($loginId) < 3) {
            return response()->json([
                'message' => 'Ingresa un usuario o correo electrónico válido.',
            ], 422);
        }

        $safeAuditUser = $this->sanitizeForLog($loginId);
        $loginLower = mb_strtolower($loginId);

        $user = User::whereRaw('LOWER(usuario) = ?', [$loginLower])
            ->orWhereRaw('LOWER(email) = ?', [$loginLower])
            ->first();

        // Verificar bloqueo progresivo persistente en BD a nivel de cuenta (mitiga password spraying distribuido y sobrevive reinicios/réplicas)
        if ($user && $user->locked_until !== null && $user->locked_until->isFuture()) {
            $remainingSeconds = max(1, (int) now()->diffInSeconds($user->locked_until, false));
            $remainingMinutes = (int) ceil($remainingSeconds / 60);
            $this->audit->log('LOGIN_BLOCKED_LOCKOUT', 'auth', $user->id, [
                'remaining_seconds' => $remainingSeconds,
            ], $user, $request);

            return response()->json([
                'message' => "Cuenta bloqueada temporalmente por múltiples intentos fallidos. Intenta nuevamente en {$remainingMinutes} minuto(s) o restablece tu contraseña.",
                'retry_after_seconds' => $remainingSeconds,
            ], 423);
        }

        // Comparación en tiempo constante incluso si el usuario no existe (anti timing attack)
        $passwordValid = $user
            ? Hash::check($credentials['password'], $user->password)
            : Hash::check($credentials['password'], self::DUMMY_BCRYPT_HASH) && false;

        if (! $user || ! $passwordValid) {
            $remainingAttempts = null;
            if ($user) {
                $maxAttempts = (int) config('otp.login_max_attempts', 5);
                $lockMinutes = (int) config('otp.login_lockout_minutes', 15);
                $attempts = ((int) $user->failed_login_attempts) + 1;

                if ($attempts >= $maxAttempts) {
                    $user->forceFill([
                        'failed_login_attempts' => 0,
                        'locked_until' => now()->addMinutes($lockMinutes),
                    ])->save();

                    $this->audit->log('LOGIN_ACCOUNT_LOCKED', 'auth', $user->id, [
                        'failed_attempts' => $attempts,
                        'lock_minutes' => $lockMinutes,
                    ], $user, $request);

                    return response()->json([
                        'message' => "Credenciales incorrectas. Por seguridad, tu cuenta ha sido bloqueada durante {$lockMinutes} minutos.",
                        'retry_after_seconds' => $lockMinutes * 60,
                        'account_locked' => true,
                    ], 401);
                }

                $user->forceFill([
                    'failed_login_attempts' => $attempts,
                    'locked_until' => null,
                ])->save();

                $remainingAttempts = $maxAttempts - $attempts;
            }

            $this->audit->log('LOGIN_FAILED', 'auth', $user?->id, [
                'usuario' => $safeAuditUser,
            ], null, $request);

            return response()->json([
                'message' => 'Credenciales incorrectas.',
                ...($remainingAttempts !== null && $remainingAttempts <= 2
                    ? ['warning' => "Te quedan {$remainingAttempts} intento(s) antes del bloqueo temporal de la cuenta."]
                    : []),
            ], 401);
        }

        if (! $user->isActive()) {
            $this->audit->log('LOGIN_BLOCKED_INACTIVE', 'auth', $user->id, null, $user, $request);

            return response()->json([
                'message' => 'La cuenta se encuentra inactiva. Contacte al administrador.',
            ], 403);
        }

        // Limpiar contadores de intentos fallidos tras inicio de sesión exitoso
        if ($user->failed_login_attempts > 0 || $user->locked_until !== null) {
            $user->forceFill([
                'failed_login_attempts' => 0,
                'locked_until' => null,
            ])->save();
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
     * Paso 1: encuentra la cuenta y devuelve datos enmascarados + canales disponibles.
     */
    public function lookupAccount(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'identificador' => ['required', 'string', 'min:3', 'max:150', 'regex:/^[^\x00-\x1F\x7F]+$/'],
        ]);

        $user = $this->findActiveUserByIdentifier($validated['identificador']);

        if (! $user) {
            $this->audit->log('ACCOUNT_LOOKUP_NOT_FOUND', 'auth', null, null, null, $request);

            return response()->json([
                'message' => 'No encontramos ninguna cuenta activa con esos datos. Verifica tu correo, teléfono o usuario.',
            ], 404);
        }

        $isLocalOrTesting = app()->environment(['local', 'testing']);
        $canales = [];
        // Priorizar correo electrónico como canal principal (entrega universal sin ventana de 24h de Meta)
        if (! empty($user->email)) {
            $canales[] = [
                'tipo' => 'gmail',
                'etiqueta' => 'Enviar código por correo electrónico',
                'destino' => $this->maskDestination((string) $user->email, 'gmail'),
                'disponible' => $isLocalOrTesting || $this->otpDelivery->isChannelConfigured('gmail'),
            ];
        }
        if (! empty($user->telefono)) {
            $canales[] = [
                'tipo' => 'whatsapp',
                'etiqueta' => 'Enviar código por WhatsApp',
                'destino' => $this->maskDestination((string) $user->telefono, 'whatsapp'),
                'disponible' => $isLocalOrTesting || $this->otpDelivery->isChannelConfigured('whatsapp'),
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
     * Paso 3: valida el código OTP de 6 dígitos antes de pedir la nueva contraseña.
     */
    public function verifyResetCode(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'identificador' => ['required', 'string', 'min:3', 'max:150', 'regex:/^[^\x00-\x1F\x7F]+$/'],
            'codigo' => ['required', 'digits:6'],
        ]);

        $user = $this->findActiveUserByIdentifier($validated['identificador']);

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
                $this->registerFailedOtpAttempt($record, $user, $request);
            }

            return response()->json(['message' => 'El código ingresado es incorrecto o ha expirado.'], 422);
        }

        return response()->json(['message' => 'Código verificado correctamente. Ahora elige tu nueva contraseña.']);
    }

    /**
     * POST /api/auth/forgot-password
     * Generates a cryptographically secure hashed 6-digit OTP (15 min TTL) and delivers it
     * via Resend/SMTP (Email) or Meta Cloud API/Twilio (WhatsApp).
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'identificador' => ['required', 'string', 'min:3', 'max:150', 'regex:/^[^\x00-\x1F\x7F]+$/'],
            'canal' => ['required', Rule::in(['whatsapp', 'gmail'])],
        ]);

        $canal = $validated['canal'];
        $user = $this->findActiveUserByIdentifier($validated['identificador']);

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

        // Anti OTP-flooding / SMS pumping cooldown (omitido solo en PHPUnit testing)
        $cooldownSeconds = (int) config('otp.resend_cooldown_seconds', 60);
        if (! app()->environment('testing') && $cooldownSeconds > 0) {
            $cooldownKey = "otp_cooldown:{$user->id}";
            $cooldownUntil = Cache::get($cooldownKey);
            if (is_int($cooldownUntil) && $cooldownUntil > time()) {
                $wait = $cooldownUntil - time();

                return response()->json([
                    'message' => "Ya enviamos un código recientemente. Espera {$wait} segundos antes de solicitar uno nuevo.",
                    'retry_after_seconds' => $wait,
                ], 429);
            }
        }

        // Invalidate previous unused codes
        PasswordResetCode::where('user_id', $user->id)
            ->whereNull('used_at')
            ->update(['used_at' => now()]);

        $ttlMinutes = (int) config('otp.ttl_minutes', 15);
        $code = (string) random_int(100000, 999999);
        $destino = $canal === 'gmail' ? (string) $user->email : (string) $user->telefono;

        $resetRecord = PasswordResetCode::create([
            'user_id' => $user->id,
            'canal' => $canal,
            'destino' => $destino,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes($ttlMinutes),
        ]);

        $delivery = $this->otpDelivery->send($user, $canal, $destino, $code);

        if (! $delivery['delivered']) {
            // Revocar código no entregado para no dejar códigos huérfanos en la BD
            $resetRecord->update(['used_at' => now()]);
            $this->audit->log('PASSWORD_RESET_DELIVERY_FAILED', 'auth', $user->id, [
                'canal' => $canal,
                'provider' => $delivery['provider'],
            ], $user, $request);

            return response()->json([
                'message' => $delivery['error'] ?? 'No se pudo enviar el código de verificación en este momento.',
                'canal' => $canal,
            ], 503);
        }

        if (! app()->environment('testing') && $cooldownSeconds > 0) {
            Cache::put("otp_cooldown:{$user->id}", time() + $cooldownSeconds, now()->addSeconds($cooldownSeconds));
        }

        $this->audit->log('PASSWORD_RESET_REQUESTED', 'auth', $user->id, [
            'canal' => $canal,
            'provider' => $delivery['provider'],
        ], $user, $request);

        $response = [
            'message' => $canal === 'gmail'
                ? "Se envió un código de 6 dígitos a tu correo electrónico registrado (válido por {$ttlMinutes} minutos)."
                : "Se envió un código de 6 dígitos a tu WhatsApp registrado (válido por {$ttlMinutes} minutos).",
            'canal' => $canal,
            'destino_enmascarado' => $this->maskDestination($destino, $canal),
            'cooldown_seconds' => $cooldownSeconds,
        ];

        // Only expose local dev helper when APP_ENV=local (NEVER in production)
        if (app()->environment('local')) {
            if ($canal === 'whatsapp') {
                $digits = $this->otpDelivery->normalizePhoneDigits($destino);
                $texto = rawurlencode("Apiarios del Valle - Tu código de recuperación es: {$code} (válido {$ttlMinutes} min).");
                $response['whatsapp_url'] = "https://wa.me/{$digits}?text={$texto}";
            }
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
            'identificador' => ['required', 'string', 'min:3', 'max:150', 'regex:/^[^\x00-\x1F\x7F]+$/'],
            'codigo' => ['required', 'digits:6'],
            'password' => [
                'required',
                'string',
                'max:128',
                'confirmed',
                Password::min(8)->mixedCase()->numbers()->symbols(),
            ],
        ], [
            'password.confirmed' => 'La confirmación de contraseña no coincide.',
        ]);

        $user = $this->findActiveUserByIdentifier($validated['identificador']);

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
                $this->registerFailedOtpAttempt($record, $user, $request);
            }

            $this->audit->log('PASSWORD_RESET_FAILED', 'auth', $user->id, null, $user, $request);

            return response()->json(['message' => 'El código ingresado es incorrecto o ha expirado.'], 422);
        }

        // Política empresarial: impedir reutilizar la contraseña actual
        if (Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'message' => 'La nueva contraseña debe ser diferente a tu contraseña actual.',
            ], 422);
        }

        // Política empresarial: la contraseña no puede contener el nombre de usuario
        if (mb_strlen((string) $user->usuario) >= 4 && str_contains(mb_strtolower($validated['password']), mb_strtolower((string) $user->usuario))) {
            return response()->json([
                'message' => 'Por seguridad, la contraseña no puede contener tu nombre de usuario.',
            ], 422);
        }

        Cache::forget("otp_attempts:{$record->id}");

        $user->update([
            'password' => $validated['password'],
            'failed_login_attempts' => 0,
            'locked_until' => null,
        ]);
        $record->update(['used_at' => now()]);

        $this->audit->log('PASSWORD_RESET_SUCCESS', 'auth', $user->id, ['canal' => $record->canal], $user, $request);

        return response()->json([
            'message' => 'Contraseña restablecida correctamente. Ya puedes iniciar sesión con tu nueva contraseña.',
        ]);
    }

    private function findActiveUserByIdentifier(string $rawIdentifier): ?User
    {
        $id = trim($rawIdentifier);
        if ($id === '') {
            return null;
        }

        $lower = mb_strtolower($id);
        $user = User::where('estado', 'Activo')
            ->where(function ($q) use ($id, $lower) {
                $q->whereRaw('LOWER(usuario) = ?', [$lower])
                    ->orWhereRaw('LOWER(email) = ?', [$lower])
                    ->orWhere('telefono', $id);
            })
            ->first();

        if ($user) {
            return $user;
        }

        // Búsqueda normalizada por dígitos de teléfono (permite ingresar 4421002001 o 442-100-2001)
        $digits = preg_replace('/\D+/', '', $id) ?? '';
        if (strlen($digits) >= 10) {
            $last10 = substr($digits, -10);

            return User::where('estado', 'Activo')
                ->whereNotNull('telefono')
                ->get()
                ->first(function (User $candidate) use ($last10) {
                    $candDigits = preg_replace('/\D+/', '', (string) $candidate->telefono) ?? '';

                    return strlen($candDigits) >= 10 && substr($candDigits, -10) === $last10;
                });
        }

        return null;
    }

    private function registerFailedOtpAttempt(PasswordResetCode $record, User $user, Request $request): void
    {
        $maxAttempts = (int) config('otp.max_verify_attempts', 5);
        $attemptsKey = "otp_attempts:{$record->id}";
        $attempts = (int) Cache::get($attemptsKey, 0) + 1;
        Cache::put($attemptsKey, $attempts, now()->addMinutes(15));

        if ($attempts >= $maxAttempts) {
            $record->update(['used_at' => now()]);
            $this->audit->log('PASSWORD_RESET_LOCKED', 'auth', $user->id, ['reason' => 'max_otp_attempts'], $user, $request);
        }
    }

    private function sanitizeForLog(string $value): string
    {
        $clean = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value) ?? '';

        return mb_substr(trim($clean), 0, 150);
    }

    private function maskDestination(string $dest, string $canal): string
    {
        if ($canal === 'gmail' && str_contains($dest, '@')) {
            [$local, $domain] = explode('@', $dest, 2);

            return substr($local, 0, 2).'***@'.$domain;
        }

        return '***-***-'.substr(preg_replace('/\D+/', '', $dest) ?? '', -4);
    }
}
