<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Inspection extends TenantModel
{
    protected $table = 'inspections';

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'signed_at' => 'datetime', 'rooms' => 'array'];
    }

    public function unit(): BelongsTo { return $this->belongsTo(Unit::class); }
    public function lease(): BelongsTo { return $this->belongsTo(Lease::class); }
}
