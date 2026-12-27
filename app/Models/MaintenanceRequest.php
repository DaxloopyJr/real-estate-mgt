<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaintenanceRequest extends TenantModel
{
    protected $table = 'maintenance_requests';

    protected function casts(): array
    {
        return [
            'photos' => 'array', 'proof_photos' => 'array', 'preferred_visit_at' => 'datetime',
            'on_my_way_at' => 'datetime', 'completed_at' => 'datetime',
            'cost' => 'decimal:2', 'labor_hours' => 'decimal:2',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tenant_id');
    }

    public function maintainer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'maintainer_id');
    }
}
