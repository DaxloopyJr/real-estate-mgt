<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lead extends TenantModel
{
    protected $table = 'leads';

    protected function casts(): array
    {
        return ['follow_up_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function property(): BelongsTo { return $this->belongsTo(Property::class); }
}
