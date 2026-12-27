<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lease extends TenantModel
{
    protected $table = 'leases';

    protected function casts(): array
    {
        return [
            'starts_on' => 'date', 'ends_on' => 'date', 'renewal_offer' => 'array',
            'renewal_offered_at' => 'datetime', 'signed_at' => 'datetime',
            'autopay' => 'boolean', 'rent' => 'decimal:2', 'deposit' => 'decimal:2',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tenant_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function agreement(): HasMany
    {
        return $this->hasMany(Agreement::class);
    }
}
