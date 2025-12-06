<?php

namespace Botble\Rfq\Models;

use Botble\Base\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RfqItem extends BaseModel
{
    protected $table = 'rfq_items';

    protected $fillable = [
        'rfq_id',
        'item_code',
        'item_name',
        'description',
        'quantity',
        'unit',
        'estimated_price',
        'specifications',
        'status',
        'rejection_reason',
        'row_number',
        'ai_corrected',
        'original_error',
        'ai_changes_made',
        'ai_confidence',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
        'estimated_price' => 'decimal:2',
        'ai_corrected' => 'boolean',
    ];

    /**
     * Item status constants
     */
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    /**
     * AI confidence levels
     */
    public const CONFIDENCE_HIGH = 'high';
    public const CONFIDENCE_MEDIUM = 'medium';
    public const CONFIDENCE_LOW = 'low';

    /**
     * Get the RFQ that owns this item
     */
    public function rfq(): BelongsTo
    {
        return $this->belongsTo(Rfq::class);
    }

    /**
     * Scope for pending items
     */
    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    /**
     * Scope for approved items
     */
    public function scopeApproved($query)
    {
        return $query->where('status', self::STATUS_APPROVED);
    }

    /**
     * Scope for rejected items
     */
    public function scopeRejected($query)
    {
        return $query->where('status', self::STATUS_REJECTED);
    }

    /**
     * Scope for AI corrected items
     */
    public function scopeAiCorrected($query)
    {
        return $query->where('ai_corrected', true);
    }

    /**
     * Check if item was corrected by AI
     */
    public function wasAiCorrected(): bool
    {
        return $this->ai_corrected === true;
    }

    /**
     * Get formatted price
     */
    public function getFormattedPriceAttribute(): string
    {
        if (!$this->estimated_price) {
            return '-';
        }
        return '৳' . number_format($this->estimated_price, 2);
    }

    /**
     * Get formatted quantity
     */
    public function getFormattedQuantityAttribute(): string
    {
        return number_format($this->quantity, 2) . ' ' . $this->unit;
    }

    /**
     * Get status badge class
     */
    public function getStatusBadgeClassAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_APPROVED => 'success',
            self::STATUS_REJECTED => 'danger',
            default => 'warning',
        };
    }

    /**
     * Get confidence badge class
     */
    public function getConfidenceBadgeClassAttribute(): string
    {
        return match ($this->ai_confidence) {
            self::CONFIDENCE_HIGH => 'success',
            self::CONFIDENCE_MEDIUM => 'warning',
            self::CONFIDENCE_LOW => 'danger',
            default => 'secondary',
        };
    }
}
