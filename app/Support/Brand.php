<?php

namespace App\Support;

use App\Models\Organization;

class Brand
{
    public static function name(?Organization $organization = null): string
    {
        $organization = static::organization($organization);
        $name = trim((string) ($organization?->application_name ?: $organization?->brand_name));

        return $name !== '' ? $name : 'Property Manager';
    }

    public static function organization(?Organization $organization = null): ?Organization
    {
        if ($organization) {
            return $organization;
        }

        $user = auth()->user();
        if ($user?->relationLoaded('organization') && $user->organization) {
            return $user->organization;
        }
        if ($user?->organization) {
            return $user->organization;
        }
        if ($user?->role === 'super_admin' && session('active_organization_id')) {
            $active = Organization::find(session('active_organization_id'));
            if ($active) {
                return $active;
            }
        }

        return Organization::query()->orderBy('id')->first();
    }
}
