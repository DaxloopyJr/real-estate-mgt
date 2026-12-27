<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Unit extends TenantModel
{
    protected $table = 'units';

    protected function casts(): array
    {
        return ['meter_numbers' => 'array', 'rent' => 'decimal:2', 'deposit' => 'decimal:2',
            'late_fee_amount' => 'decimal:2', 'incident_receipt_amount' => 'decimal:2'];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function leases(): HasMany
    {
        return $this->hasMany(Lease::class);
    }

    public function activeLease(): HasOne
    {
        return $this->hasOne(Lease::class)->where('status', 'active')->latestOfMany();
    }

    public function maintenanceRequests(): HasMany
    {
        return $this->hasMany(MaintenanceRequest::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(RentalApplication::class);
    }

    public function scopeAvailableFor(Builder $query, CarbonInterface $start, CarbonInterface $end): void
    {
        $query->whereNotIn('status', ['maintenance', 'inactive', 'unavailable'])
            ->whereDoesntHave('leases', fn (Builder $lease) => $lease
                ->where('status', 'active')
                ->whereDate('starts_on', '<=', $end->toDateString())
                ->whereDate('ends_on', '>=', $start->toDateString()))
            ->where(fn (Builder $status) => $status
                ->where('status', 'vacant')
                ->orWhereHas('leases', fn (Builder $lease) => $lease
                    ->where('status', 'active')
                    ->whereDate('ends_on', '<', $start->toDateString())));
    }

    public function isAvailableFor(CarbonInterface $start, CarbonInterface $end): bool
    {
        if (in_array($this->status, ['maintenance', 'inactive', 'unavailable'], true)) {
            return false;
        }

        $leases = $this->relationLoaded('leases')
            ? $this->leases->where('status', 'active')
            : $this->leases()->where('status', 'active')->get();

        $overlaps = $leases->contains(fn (Lease $lease) => $lease->starts_on->lte($end) && $lease->ends_on->gte($start));

        return ! $overlaps && ($this->status === 'vacant' || ($leases->isNotEmpty() && $leases->every(
            fn (Lease $lease) => $lease->ends_on->lt($start)
        )));
    }
}
