<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Notice extends TenantModel
{
    protected $table = 'notices';

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
