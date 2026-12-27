<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Poll extends TenantModel
{
    protected $table = 'polls';

    protected function casts(): array
    {
        return ['options' => 'array', 'closes_at' => 'datetime'];
    }

    public function votes(): HasMany
    {
        return $this->hasMany(PollVote::class);
    }
}
