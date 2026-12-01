<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

class AuditService
{
    public function log(
        string $accion,
        string $recurso,
        ?int $recursoId = null,
        ?array $detalles = null,
        ?User $user = null,
        ?Request $request = null
    ): void {
        $req = $request ?? request();
        $actor = $user ?? ($req ? $req->user() : null);

        AuditLog::create([
            'user_id' => $actor?->id,
            'rol' => $actor?->rol,
            'accion' => $accion,
            'recurso' => $recurso,
            'recurso_id' => $recursoId,
            'ip_address' => $req?->ip(),
            'user_agent' => $req ? mb_substr((string) $req->userAgent(), 0, 255) : null,
            'detalles' => $detalles,
            'created_at' => now(),
        ]);
    }
}
