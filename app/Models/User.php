<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'organization_id', 'custom_role_id', 'name', 'email', 'phone', 'password',
        'role', 'notification_preferences', 'app_lock_enabled', 'is_active', 'profile_photo_path',
        'locale', 'date_of_birth', 'national_id', 'address', 'city', 'country',
        'emergency_contact_name', 'emergency_contact_phone', 'employer', 'occupation',
        'region', 'district', 'ward', 'village', 'specialization', 'years_experience', 'kyc_documents',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'date_of_birth' => 'date',
            'national_id' => 'encrypted',
            'password' => 'hashed',
            'notification_preferences' => 'array',
            'kyc_documents' => 'array',
            'app_lock_enabled' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function leases(): HasMany
    {
        return $this->hasMany(Lease::class, 'tenant_id');
    }

    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    public function customRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'custom_role_id');
    }

    public function hasPermission(string $permission): bool
    {
        if (in_array($this->role, ['owner', 'super_admin'], true)) {
            return true;
        }

        return $this->role === 'staff' && ($this->customRole?->permissions === null || in_array($permission, $this->customRole->permissions, true));
    }

    public function isManager(): bool
    {
        return in_array($this->role, ['owner', 'staff', 'super_admin'], true);
    }
}
