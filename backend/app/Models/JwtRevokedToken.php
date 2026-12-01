<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JwtRevokedToken extends Model
{
    protected $table = 'jwt_revoked_tokens';

    protected $fillable = [
        'jti',
        'user_id',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
        ];
    }
}
