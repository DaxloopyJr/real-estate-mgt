<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Property extends TenantModel
{
    protected $table = 'properties';

    protected function casts(): array
    {
        return [
            'photos' => 'array', 'amenities' => 'array', 'advantages' => 'array',
            'is_listed' => 'boolean', 'show_in_slider' => 'boolean',
            'latitude' => 'decimal:7', 'longitude' => 'decimal:7',
            'rent_price' => 'decimal:2', 'sale_price' => 'decimal:2',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }

    public function landlord(): BelongsTo
    {
        return $this->belongsTo(User::class, 'landlord_id');
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function ward(): BelongsTo
    {
        return $this->belongsTo(Ward::class);
    }

    public function village(): BelongsTo
    {
        return $this->belongsTo(Village::class);
    }
}
