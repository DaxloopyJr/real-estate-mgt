<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class RentReview extends TenantModel
{
    protected function casts(): array { return ['effective_on' => 'date', 'current_rent' => 'decimal:2', 'proposed_rent' => 'decimal:2']; }
    public function lease(): BelongsTo { return $this->belongsTo(Lease::class); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
}
