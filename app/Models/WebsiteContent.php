<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsiteContent extends TenantModel
{
    protected function casts(): array
    {
        return ['settings' => 'array', 'is_active' => 'boolean'];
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
