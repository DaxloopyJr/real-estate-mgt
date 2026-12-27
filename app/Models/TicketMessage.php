<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class TicketMessage extends TenantModel
{
    public function ticket(): BelongsTo { return $this->belongsTo(SupportTicket::class, 'support_ticket_id'); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
