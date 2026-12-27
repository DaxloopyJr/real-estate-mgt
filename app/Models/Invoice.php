<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends TenantModel
{
    protected $table = 'invoices';

    protected function casts(): array
    {
        return [
            'issue_date' => 'date', 'due_date' => 'date', 'paid_at' => 'datetime',
            'last_reminded_at' => 'datetime', 'subtotal' => 'decimal:2', 'tax' => 'decimal:2',
            'late_fee' => 'decimal:2', 'total' => 'decimal:2', 'amount_paid' => 'decimal:2',
        ];
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tenant_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function balance(): float
    {
        return max(0, (float) $this->total - (float) $this->amount_paid);
    }
}
