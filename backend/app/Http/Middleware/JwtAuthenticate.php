<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\JwtService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class JwtAuthenticate
{
    public function __construct(private readonly JwtService $jwt) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        if (! $token) {
            return response()->json([
                'message' => 'No autenticado. Token JWT requerido.',
            ], 401);
        }

        $payload = $this->jwt->decode($token);
        if (! $payload) {
            return response()->json([
                'message' => 'Token JWT inválido, expirado o revocado.',
            ], 401);
        }

        $user = User::find($payload['sub']);
        if (! $user || ! $user->isActive()) {
            return response()->json([
                'message' => 'Usuario inactivo o inexistente.',
            ], 401);
        }

        // Reject stale JWT if user's role was changed by an administrator
        if (($payload['rol'] ?? null) !== $user->rol) {
            return response()->json([
                'message' => 'Sus permisos fueron actualizados. Inicie sesión nuevamente.',
            ], 401);
        }

        // Reject stale JWT immediately if user's password was changed or reset
        $expectedPwdSig = substr(hash('sha256', (string) $user->password), 0, 12);
        if (! isset($payload['pwd']) || ! hash_equals($expectedPwdSig, (string) $payload['pwd'])) {
            return response()->json([
                'message' => 'Su contraseña fue actualizada. Inicie sesión nuevamente.',
            ], 401);
        }

        Auth::setUser($user);
        $request->setUserResolver(fn () => $user);
        $request->attributes->set('jwt_payload', $payload);

        return $next($request);
    }
}
