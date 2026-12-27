<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class MasterData extends TenantModel
{
    protected $table = 'master_data';
    protected function casts(): array { return ['is_active' => 'boolean']; }
    public function parent(): BelongsTo { return $this->belongsTo(self::class, 'parent_id'); }
}
