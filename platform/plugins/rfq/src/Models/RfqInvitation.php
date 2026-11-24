<?php

namespace Botble\Rfq\Models;

use Botble\Base\Models\BaseModel;
use Botble\Marketplace\Models\Store;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RfqInvitation extends BaseModel
{
    protected $table = 'rfq_invitations';

    protected $fillable = [
        'rfq_id',
        'store_id',
        'invited_at',
        'viewed_at',
        'responded_at',
        'status',
    ];

    protected $casts = [
        'invited_at' => 'datetime',
        'viewed_at' => 'datetime',
        'responded_at' => 'datetime',
    ];

    public function rfq(): BelongsTo
    {
        return $this->belongsTo(Rfq::class, 'rfq_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id');
    }

    public function markAsViewed(): void
    {
        if (! $this->viewed_at) {
            $this->update([
                'viewed_at' => now(),
                'status' => 'viewed',
            ]);
        }
    }

    public function markAsResponded(): void
    {
        $this->update([
            'responded_at' => now(),
            'status' => 'quoted',
        ]);
    }

    public function decline(): void
    {
        $this->update([
            'responded_at' => now(),
            'status' => 'declined',
        ]);
    }
}
