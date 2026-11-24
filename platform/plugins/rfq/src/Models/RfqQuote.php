<?php

namespace Botble\Rfq\Models;

use Botble\Base\Models\BaseModel;
use Botble\Marketplace\Models\Store;
use Botble\Rfq\Enums\QuoteStatusEnum;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RfqQuote extends BaseModel
{
    protected $table = 'rfq_quotes';

    protected $fillable = [
        'rfq_id',
        'store_id',
        'unit_price',
        'total_price',
        'currency',
        'quantity_available',
        'lead_time_days',
        'notes',
        'specifications',
        'custom_responses',
        'shipping_cost',
        'shipping_method',
        'valid_until',
        'attachments',
        'status',
        'rating',
        'feedback',
    ];

    protected $casts = [
        'status' => QuoteStatusEnum::class,
        'specifications' => 'array',
        'custom_responses' => 'array',
        'attachments' => 'array',
        'unit_price' => 'float',
        'total_price' => 'float',
        'shipping_cost' => 'float',
        'rating' => 'float',
        'valid_until' => 'date',
    ];

    public function rfq(): BelongsTo
    {
        return $this->belongsTo(Rfq::class, 'rfq_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(RfqMessage::class, 'quote_id');
    }

    public function scopeSubmitted($query)
    {
        return $query->where('status', QuoteStatusEnum::SUBMITTED);
    }

    public function scopeByStore($query, int $storeId)
    {
        return $query->where('store_id', $storeId);
    }

    public function getIsValidAttribute(): bool
    {
        return ! $this->valid_until || $this->valid_until >= now();
    }

    public function getTotalWithShippingAttribute(): float
    {
        return $this->total_price + ($this->shipping_cost ?? 0);
    }

    public function submit(): void
    {
        $this->update(['status' => QuoteStatusEnum::SUBMITTED]);
        $this->rfq->increment('quote_count');
    }

    public function shortlist(): void
    {
        $this->update(['status' => QuoteStatusEnum::SHORTLISTED]);
    }
}
