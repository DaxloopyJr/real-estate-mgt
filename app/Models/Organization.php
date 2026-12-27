<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Organization extends TenantModel
{
    protected $table = 'organizations';

    protected function casts(): array
    {
        return ['settings' => 'array', 'website_live' => 'boolean'];
    }

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
