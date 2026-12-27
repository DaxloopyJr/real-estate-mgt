<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class BankTransaction extends TenantModel
{
    protected function casts(): array { return ['transaction_date' => 'date', 'amount' => 'decimal:2']; }
    public function payment(): BelongsTo { return $this->belongsTo(Payment::class); }
}
