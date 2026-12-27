<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Facility extends TenantModel
{
    protected $table = 'facilities';

    public function property(): BelongsTo { return $this->belongsTo(Property::class); }
}
