<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RentalApplication extends TenantModel
{
    protected $table = 'rental_applications';

    protected function casts(): array
    {
        return [
            'answers' => 'array', 'documents' => 'array', 'income' => 'decimal:2',
            'desired_starts_on' => 'date', 'desired_ends_on' => 'date',
        ];
    }

    public function property(): BelongsTo { return $this->belongsTo(Property::class); }
    public function unit(): BelongsTo { return $this->belongsTo(Unit::class); }
    public function lead(): BelongsTo { return $this->belongsTo(Lead::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
