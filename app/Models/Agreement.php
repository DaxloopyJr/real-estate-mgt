<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Agreement extends TenantModel
{
    protected $table = 'agreements';

    protected function casts(): array
    {
        return [
            'signed_at' => 'datetime',
            'content_updated_at' => 'datetime',
            'owner_signed_at' => 'datetime',
        ];
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }
}
