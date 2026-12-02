<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable([
    'name',
    'username',
    'email',
    'phone',
    'password',
    'role',
    'is_active',
    'must_change_password',
    'failed_login_count',
    'locked_until',
    'last_login_at',
])]
#[Hidden(['password'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory;

    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'failed_login_count' => 'integer',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function wali(): HasOne
    {
        return $this->hasOne(Wali::class);
    }

    public function ustadz(): HasOne
    {
        return $this->hasOne(Ustadz::class);
    }

    public function notifikasis(): HasMany
    {
        return $this->hasMany(Notifikasi::class);
    }

    public function deviceTokens(): HasMany
    {
        return $this->hasMany(DeviceToken::class);
    }

    public function perizinanDiajukan(): HasMany
    {
        return $this->hasMany(Perizinan::class, 'diajukan_oleh');
    }

    public function perizinanDisetujui(): HasMany
    {
        return $this->hasMany(Perizinan::class, 'disetujui_oleh');
    }

    public function kehadiranDicatat(): HasMany
    {
        return $this->hasMany(Kehadiran::class, 'dicatat_oleh');
    }
}
