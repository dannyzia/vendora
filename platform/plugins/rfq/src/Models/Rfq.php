<?php

namespace Botble\Rfq\Models;

use Botble\Base\Casts\SafeContent;
use Botble\Base\Models\BaseModel;
use Botble\Ecommerce\Models\Customer;
use Botble\Ecommerce\Models\ProductCategory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Botble\Rfq\Enums\RfqStatusEnum;

class Rfq extends BaseModel
{
    protected $table = 'rfqs';

    protected $fillable = [
        'reference_number',
        'title',
        'description',
        'customer_id',
        'company_name',
        'contact_person',
        'contact_email',
        'contact_phone',
        'category_id',
        'original_file',
        'original_filename',
        'parsed_data',
        'ai_generated_form',
        'quantity',
        'quantity_unit',
        'target_price',
        'currency',
        'specifications',
        'custom_fields',
        'delivery_location',
        'required_by',
        'shipping_terms',
        'notes',
        'published_at',
        'expires_at',
        'closed_at',
        'status',
        'quote_count',
        'view_count',
        'awarded_quote_id',
    ];

    protected $casts = [
        'status' => RfqStatusEnum::class,
        'parsed_data' => 'array',
        'ai_generated_form' => 'array',
        'custom_fields' => 'array',
        'target_price' => 'float',
        'published_at' => 'datetime',
        'expires_at' => 'datetime',
        'closed_at' => 'datetime',
        'required_by' => 'date',
        'title' => SafeContent::class,
        'description' => SafeContent::class,
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($rfq) {
            if (empty($rfq->reference_number)) {
                $rfq->reference_number = 'RFQ-' . strtoupper(uniqid());
            }
        });
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(RfqQuote::class, 'rfq_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(RfqItem::class, 'rfq_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(RfqMessage::class, 'rfq_id');
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(RfqInvitation::class, 'rfq_id');
    }

    public function awardedQuote(): BelongsTo
    {
        return $this->belongsTo(RfqQuote::class, 'awarded_quote_id');
    }

    public function lowestQuote(): HasOne
    {
        return $this->hasOne(RfqQuote::class, 'rfq_id')
            ->where('status', 'submitted')
            ->orderBy('total_price');
    }

    public function scopePublished($query)
    {
        return $query->where('status', RfqStatusEnum::PUBLISHED)
            ->where('published_at', '<=', now())
            ->where(function ($q) {
                $q->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            });
    }

    public function scopeActive($query)
    {
        return $query->whereIn('status', [RfqStatusEnum::PUBLISHED]);
    }

    public function scopeByCategory($query, int $categoryId)
    {
        return $query->where('category_id', $categoryId);
    }

    public function scopeByBuyer($query, int $customerId)
    {
        return $query->where('customer_id', $customerId);
    }

    public function getIsExpiredAttribute(): bool
    {
        return $this->expires_at && $this->expires_at < now();
    }

    public function getIsOpenAttribute(): bool
    {
        return $this->status === RfqStatusEnum::PUBLISHED && !$this->is_expired;
    }

    public function getTimeRemainingAttribute(): ?string
    {
        if (!$this->expires_at || $this->is_expired) {
            return null;
        }

        $diff = $this->expires_at->diff(now());
        
        if ($diff->days > 0) {
            return $diff->days . ' days';
        }
        if ($diff->h > 0) {
            return $diff->h . ' hours';
        }
        return $diff->i . ' minutes';
    }

    public function getQuotePriceRangeAttribute(): ?array
    {
        $quotes = $this->quotes()->where('status', 'submitted')->get();
        
        if ($quotes->isEmpty()) {
            return null;
        }

        return [
            'min' => $quotes->min('total_price'),
            'max' => $quotes->max('total_price'),
            'avg' => $quotes->avg('total_price'),
        ];
    }

    public function publish(): void
    {
        $this->update([
            'status' => RfqStatusEnum::PUBLISHED,
            'published_at' => now(),
            'expires_at' => now()->addDays(config('plugins.rfq.general.default_validity_days', 30)),
        ]);
    }

    public function close(): void
    {
        $this->update([
            'status' => RfqStatusEnum::CLOSED,
            'closed_at' => now(),
        ]);
    }

    public function awardTo(RfqQuote $quote): void
    {
        $this->update([
            'status' => RfqStatusEnum::AWARDED,
            'awarded_quote_id' => $quote->id,
            'closed_at' => now(),
        ]);

        $quote->update(['status' => 'accepted']);

        // Reject other quotes
        $this->quotes()
            ->where('id', '!=', $quote->id)
            ->update(['status' => 'rejected']);
    }
}
