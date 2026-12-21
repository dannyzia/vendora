<?php

declare(strict_types=1);

namespace Botble\SupportTickets\Models;

use Botble\ACL\Models\User;
use Botble\Base\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class StTicketMessage extends BaseModel
{
    protected $table = 'st_ticket_messages';

    public const UPDATED_AT = null;

    protected $fillable = [
        'ticket_id',
        'body',
        'author_type',
        'author_id',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(StTicket::class, 'ticket_id');
    }

    public function author(): MorphTo
    {
        return $this->morphTo();
    }

    public function isFromStaff(): bool
    {
        return $this->author_type === User::class;
    }
}
