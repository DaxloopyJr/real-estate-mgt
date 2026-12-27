<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class PreventiveMaintenance extends TenantModel
{
    protected $table = 'preventive_maintenance';
    protected function casts(): array { return ['next_run_on' => 'date']; }
    public function unit(): BelongsTo { return $this->belongsTo(Unit::class); }
    public function maintainer(): BelongsTo { return $this->belongsTo(User::class, 'maintainer_id'); }
}
