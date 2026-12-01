<?php

namespace App\Http\Middleware;

use App\Services\AuditService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    public function __construct(private readonly AuditService $audit) {}

    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'No autenticado.'], 401);
        }

        if (! $user->hasRole($roles)) {
            $this->audit->log(
                'ACCESS_DENIED',
                $request->path(),
                null,
                ['required_roles' => $roles, 'user_role' => $user->rol],
                $user,
                $request
            );

            return response()->json([
                'message' => 'Acceso denegado. No cuenta con el rol requerido para esta operación.',
            ], 403);
        }

        return $next($request);
    }
}
