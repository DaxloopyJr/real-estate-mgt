<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class UtilityBill extends TenantModel
{
    protected function casts(): array { return ['period_start' => 'date', 'period_end' => 'date', 'units_used' => 'decimal:3', 'rate' => 'decimal:4', 'amount' => 'decimal:2']; }
    public function unit(): BelongsTo { return $this->belongsTo(Unit::class); }
    public function lease(): BelongsTo { return $this->belongsTo(Lease::class); }
    public function invoice(): BelongsTo { return $this->belongsTo(Invoice::class); }
}
