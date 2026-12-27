<?php

namespace App\Models;

use App\Jobs\SendPushNotification;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppNotification extends TenantModel
{
    protected $table = 'app_notifications';

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::created(fn (AppNotification $notification) => SendPushNotification::dispatch($notification));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
