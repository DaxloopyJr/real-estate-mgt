<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class Review extends TenantModel
{
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function property(): BelongsTo { return $this->belongsTo(Property::class); }
}
