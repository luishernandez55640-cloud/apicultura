<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

class AuditService
{
    private const SENSITIVE_KEYS = [
        'password',
        'password_confirmation',
        'token',
        'access_token',
        'secret',
        'jwt_secret',
        'api_key',
        'authorization',
        'code',
        'code_hash',
        'clabe_secret',
    ];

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
        $rawUa = $req ? (string) $req->userAgent() : '';
        $safeUa = $rawUa !== ''
            ? mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $rawUa) ?? ''), 0, 255)
            : null;

        AuditLog::create([
            'user_id' => $actor?->id,
            'rol' => $actor?->rol,
            'accion' => $accion,
            'recurso' => $recurso,
            'recurso_id' => $recursoId,
            'ip_address' => $req?->ip(),
            'user_agent' => $safeUa,
            'detalles' => $detalles !== null ? $this->redactSensitive($detalles) : null,
            'created_at' => now(),
        ]);
    }

    /**
     * Redacta recursivamente cualquier clave sensible antes de persistir en bitácora de auditoría.
     *
     * @param  array<string|int, mixed>  $data
     * @return array<string|int, mixed>
     */
    private function redactSensitive(array $data): array
    {
        $sanitized = [];
        foreach ($data as $key => $value) {
            $lowerKey = strtolower((string) $key);
            if (in_array($lowerKey, self::SENSITIVE_KEYS, true)) {
                $sanitized[$key] = '[REDACTED]';
                continue;
            }
            if (is_array($value)) {
                $sanitized[$key] = $this->redactSensitive($value);
                continue;
            }
            $sanitized[$key] = $value;
        }

        return $sanitized;
    }
}
