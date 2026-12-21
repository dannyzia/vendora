<?php

declare(strict_types=1);

namespace Botble\SupportTickets\Models;

use Botble\ACL\Models\User;
use Botble\Base\Casts\SafeContent;
use Botble\Base\Models\BaseModel;
use Botble\Media\Models\MediaFile;
use Botble\Member\Models\Member;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StTicket extends BaseModel
{
    protected $table = 'st_tickets';

    public const STATUS_OPEN = 'open';

    public const STATUS_PENDING = 'pending';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_RESOLVED = 'resolved';

    public const STATUS_CLOSED = 'closed';

    public const PRIORITY_LOW = 'low';

    public const PRIORITY_NORMAL = 'normal';

    public const PRIORITY_HIGH = 'high';

    public const PRIORITY_URGENT = 'urgent';

    /** @var array<string, string> */
    public static array $statuses = [
        self::STATUS_OPEN        => 'Open',
        self::STATUS_PENDING     => 'Pending',
        self::STATUS_IN_PROGRESS => 'In progress',
        self::STATUS_RESOLVED    => 'Resolved',
        self::STATUS_CLOSED      => 'Closed',
    ];

    /** @var array<string, string> */
    public static array $priorities = [
        self::PRIORITY_LOW    => 'Low',
        self::PRIORITY_NORMAL => 'Normal',
        self::PRIORITY_HIGH   => 'High',
        self::PRIORITY_URGENT => 'Urgent',
    ];

    protected $fillable = [
        'ticket_number',
        'member_id',
        'related_license_id',
        'related_license_snapshot',
        'subject',
        'status',
        'priority',
        'assigned_to_id',
        'last_activity_at',
        'closed_at',
    ];

    protected $casts = [
        'subject'          => SafeContent::class,
        'last_activity_at' => 'datetime',
        'closed_at'        => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $ticket): void {
            if (empty($ticket->ticket_number)) {
                $ticket->ticket_number = self::generateTicketNumber();
            }
            if ($ticket->last_activity_at === null) {
                $ticket->last_activity_at = now();
            }
        });

        static::deleting(function (self $ticket): void {
            $ids = $ticket->attachments()->pluck('media_file_id');
            foreach ($ids as $mediaId) {
                MediaFile::query()->withoutGlobalScopes()->whereKey($mediaId)->first()?->forceDelete();
            }
        });
    }

    public static function generateTicketNumber(): string
    {
        $prefix = 'ST-' . now()->format('Ymd') . '-';

        do {
            $num = $prefix . str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        } while (self::query()->where('ticket_number', $num)->exists());

        return $num;
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_id')->withDefault();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(StTicketMessage::class, 'ticket_id')->orderBy('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(StTicketAttachment::class, 'ticket_id');
    }

    public function isOpen(): bool
    {
        return ! in_array($this->status, [self::STATUS_CLOSED, self::STATUS_RESOLVED], true);
    }

    public function touchActivity(): void
    {
        $this->update(['last_activity_at' => now()]);
    }
}
