<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens;
    use HasUuids;

    protected $table = 'users';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'mfa_enabled_at' => 'datetime',
            'mfa_last_used_at' => 'datetime',
            'mfa_recovery_codes' => 'array',
            'password' => 'hashed',
        ];
    }

    public function memberships(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function platformStaff(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(PlatformStaff::class);
    }

    public function staffProfiles(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(StaffProfile::class);
    }

}
