<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    public const ROL_ADMIN = 'Administrador';
    public const ROL_APICULTOR = 'Apicultor de campo';
    public const ROL_VENDEDOR = 'Vendedor';

    public const ROLES = [
        self::ROL_ADMIN,
        self::ROL_APICULTOR,
        self::ROL_VENDEDOR,
    ];

    protected $fillable = [
        'nombre',
        'telefono',
        'usuario',
        'email',
        'password',
        'rol',
        'estado',
        'failed_login_attempts',
        'locked_until',
        'aviso_privacidad_aceptado_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'failed_login_attempts' => 'integer',
            'locked_until' => 'datetime',
            'aviso_privacidad_aceptado_at' => 'datetime',
        ];
    }

    public function hasRole(string|array $roles): bool
    {
        $roles = is_array($roles) ? $roles : [$roles];

        return in_array($this->rol, $roles, true);
    }

    public function isActive(): bool
    {
        return $this->estado === 'Activo';
    }
}
