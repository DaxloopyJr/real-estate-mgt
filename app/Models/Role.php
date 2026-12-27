<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Role extends TenantModel
{
    protected function casts(): array { return ['permissions' => 'array']; }
    public function users(): HasMany { return $this->hasMany(User::class, 'custom_role_id'); }
}
