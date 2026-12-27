<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsitePost extends TenantModel
{
    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function localized(string $field): ?string
    {
        $localizedField = $field.'_'.app()->getLocale();

        return $this->{$localizedField} ?: $this->{$field};
    }
}
