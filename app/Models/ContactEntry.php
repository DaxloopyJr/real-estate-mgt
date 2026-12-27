<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class ContactEntry extends TenantModel
{
    protected function casts(): array { return ['follow_up_at' => 'datetime']; }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
