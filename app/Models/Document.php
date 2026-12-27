<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Document extends TenantModel
{
    protected $table = 'documents';

    protected function casts(): array
    {
        return ['expires_at' => 'date'];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function property(): BelongsTo { return $this->belongsTo(Property::class); }
    public function lease(): BelongsTo { return $this->belongsTo(Lease::class); }
}
