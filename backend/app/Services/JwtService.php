<?php

namespace App\Services;

use App\Models\JwtRevokedToken;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * RFC 7519 HS256 JWT Service with strict algorithm pinning and JTI revocation.
 */
class JwtService
{
    private const ALLOWED_ALG = 'HS256';

    private function secret(): string
    {
        $secret = (string) config('jwt.secret', config('app.key'));
        if ($secret === '') {
            throw new RuntimeException('JWT secret is not configured.');
        }

        return $secret;
    }

    public function ttlMinutes(): int
    {
        return (int) config('jwt.ttl', 480);
    }

    public function issue(User $user): array
    {
        $now = time();
        $exp = $now + ($this->ttlMinutes() * 60);
        $jti = (string) Str::uuid();

        $header = ['typ' => 'JWT', 'alg' => self::ALLOWED_ALG];
        $payload = [
            'iss' => config('app.url', 'http://localhost:8000'),
            'sub' => $user->id,
            'usr' => $user->usuario,
            'rol' => $user->rol,
            'pwd' => substr(hash('sha256', (string) $user->password), 0, 12),
            'iat' => $now,
            'nbf' => $now,
            'exp' => $exp,
            'jti' => $jti,
        ];

        $segments = [
            $this->base64UrlEncode(json_encode($header, JSON_THROW_ON_ERROR)),
            $this->base64UrlEncode(json_encode($payload, JSON_THROW_ON_ERROR)),
        ];

        $signingInput = implode('.', $segments);
        $signature = hash_hmac('sha256', $signingInput, $this->secret(), true);
        $segments[] = $this->base64UrlEncode($signature);

        return [
            'token' => implode('.', $segments),
            'token_type' => 'Bearer',
            'expires_in' => $this->ttlMinutes() * 60,
            'jti' => $jti,
        ];
    }

    /**
     * Validate signature, algorithm, timestamps, and revocation list.
     *
     * @return array<string, mixed>|null
     */
    public function decode(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }

        [$encodedHeader, $encodedPayload, $encodedSignature] = $parts;

        $headerJson = $this->base64UrlDecode($encodedHeader);
        $payloadJson = $this->base64UrlDecode($encodedPayload);
        $signature = $this->base64UrlDecode($encodedSignature);

        if ($headerJson === false || $payloadJson === false || $signature === false) {
            return null;
        }

        $header = json_decode($headerJson, true);
        $payload = json_decode($payloadJson, true);

        if (! is_array($header) || ! is_array($payload)) {
            return null;
        }

        // Strict algorithm pinning: rejects alg=none or RS256 confusion
        if (($header['alg'] ?? null) !== self::ALLOWED_ALG || ($header['typ'] ?? null) !== 'JWT') {
            return null;
        }

        $expectedSignature = hash_hmac('sha256', "{$encodedHeader}.{$encodedPayload}", $this->secret(), true);
        if (! hash_equals($expectedSignature, $signature)) {
            return null;
        }

        $now = time();
        if (! isset($payload['exp'], $payload['nbf'], $payload['sub'], $payload['jti'])) {
            return null;
        }

        if ($now < (int) $payload['nbf'] || $now >= (int) $payload['exp']) {
            return null;
        }

        if (JwtRevokedToken::where('jti', (string) $payload['jti'])->exists()) {
            return null;
        }

        return $payload;
    }

    public function revoke(array $payload): void
    {
        if (! isset($payload['jti'], $payload['exp'])) {
            return;
        }

        JwtRevokedToken::firstOrCreate(
            ['jti' => (string) $payload['jti']],
            [
                'user_id' => $payload['sub'] ?? null,
                'expires_at' => Carbon::createFromTimestamp((int) $payload['exp']),
            ]
        );
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): string|false
    {
        $remainder = strlen($data) % 4;
        if ($remainder > 0) {
            $data .= str_repeat('=', 4 - $remainder);
        }

        return base64_decode(strtr($data, '-_', '+/'), true);
    }
}
