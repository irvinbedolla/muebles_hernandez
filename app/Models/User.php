<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use App\Models\Roles;

class User extends Authenticatable
{
    use HasFactory, Notifiable, HasUuids, SoftDeletes;

    protected $fillable = [
        'id',
        'user_id_legacy',
        'email',
        'username',
        'password',
        'role',
        'is_active',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = ['is_active' => 'boolean'];

    public function roles()
    {
        return $this->belongsToMany(
            Roles::class,
            'user_has_roles',
            'user_id',
            'role_id'
        );
    }

    public function hasPermission(string $permissionName): bool
    {
        return $this->roles()->whereHas('permissions', function ($q) use ($permissionName) {
            $q->where('name', $permissionName);
        })->exists();
    }

    public function hasRole(string $roleName): bool
    {
        return $this->roles()
            ->whereRaw('LOWER(name) = ?', [strtolower($roleName)])
            ->exists();
    }

    public function isAdmin(): bool
    {
        $roleCol = strtolower(trim((string) ($this->role ?? '')));

        return $this->hasRole('administrador')
            || $this->hasRole('admin')
            || $roleCol === '1'
            || $roleCol === 'admin'
            || $roleCol === 'administrador'
            || strtolower(trim((string) $this->username)) === 'admin';
    }

    public function isVendedor(): bool
    {
        return $this->hasRole('vendedor');
    }

    public function isCobrador(): bool
    {
        return $this->hasRole('cobrador');
    }

    public function tienePermiso(string $permiso): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        return $this->roles()
            ->whereHas('permissions', fn($q) => $q->where('name', $permiso))
            ->exists();
    }
}