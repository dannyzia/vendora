<?php

namespace Vendora\Auction\Models;

use Botble\Base\Casts\SafeContent;
use Botble\Base\Models\BaseModel;
use Botble\Ecommerce\Models\Customer;
use Botble\Ecommerce\Models\Product;
use Botble\Ecommerce\Models\ProductCategory;
use Botble\Marketplace\Models\Store;
use Botble\Media\Facades\RvMedia;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Vendora\Auction\Enums\AuctionConditionEnum;
use Vendora\Auction\Enums\AuctionStatusEnum;
use Vendora\Auction\Enums\SellerTypeEnum;

class Auction extends BaseModel
{
    protected $table = 'auctions';

    protected $fillable = [
        'name',
        'slug',
        'description',
        'content',
        'image',
        'images',
        'starting_price',
        'reserve_price',
        'buy_now_price',
        'current_bid',
        'min_bid_increment',
        'start_time',
        'end_time',
        'auto_extend',
        'extend_minutes',
        'store_id',
        'customer_id',
        'seller_type',
        'product_id',
        'category_id',
        'winner_id',
        'winning_bid',
        'status',
        'bid_count',
        'view_count',
        'watch_count',
        'condition',
        'location',
        'shipping_available',
        'shipping_cost',
    ];

    protected $casts = [
        'status' => AuctionStatusEnum::class,
        'condition' => AuctionConditionEnum::class,
        'seller_type' => SellerTypeEnum::class,
        'images' => 'array',
        'starting_price' => 'float',
        'reserve_price' => 'float',
        'buy_now_price' => 'float',
        'current_bid' => 'float',
        'min_bid_increment' => 'float',
        'winning_bid' => 'float',
        'shipping_cost' => 'float',
        'start_time' => 'datetime',
        'end_time' => 'datetime',
        'auto_extend' => 'boolean',
        'shipping_available' => 'boolean',
        'name' => SafeContent::class,
        'description' => SafeContent::class,
    ];

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    public function winner(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'winner_id');
    }

    public function bids(): HasMany
    {
        return $this->hasMany(AuctionBid::class, 'auction_id')->orderByDesc('amount');
    }

    public function watchers(): HasMany
    {
        return $this->hasMany(AuctionWatcher::class, 'auction_id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(AuctionQuestion::class, 'auction_id');
    }

    public function highestBid(): BelongsTo
    {
        return $this->belongsTo(AuctionBid::class, 'id', 'auction_id')
            ->orderByDesc('amount')
            ->limit(1);
    }

    protected function imageUrl(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->image ? RvMedia::getImageUrl($this->image) : null,
        );
    }

    protected function isActive(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->status === AuctionStatusEnum::ACTIVE
                && $this->start_time <= now()
                && $this->end_time > now(),
        );
    }

    protected function isEnded(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->end_time <= now()
                || $this->status === AuctionStatusEnum::ENDED
                || $this->status === AuctionStatusEnum::SOLD
                || $this->status === AuctionStatusEnum::CANCELLED,
        );
    }

    protected function timeRemaining(): Attribute
    {
        return Attribute::make(
            get: function () {
                if ($this->is_ended) {
                    return null;
                }

                return $this->end_time->diff(now());
            },
        );
    }

    protected function timeRemainingFormatted(): Attribute
    {
        return Attribute::make(
            get: function () {
                $diff = $this->time_remaining;
                if (! $diff) {
                    return 'Ended';
                }

                if ($diff->days > 0) {
                    return $diff->days.'d '.$diff->h.'h';
                }
                if ($diff->h > 0) {
                    return $diff->h.'h '.$diff->i.'m';
                }

                return $diff->i.'m '.$diff->s.'s';
            },
        );
    }

    protected function currentPrice(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->current_bid ?? $this->starting_price,
        );
    }

    protected function nextMinBid(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->current_price + $this->min_bid_increment,
        );
    }

    protected function sellerName(): Attribute
    {
        return Attribute::make(
            get: function () {
                if ($this->seller_type === SellerTypeEnum::VENDOR && $this->store) {
                    return $this->store->name;
                }

                return $this->customer?->name ?? 'Unknown Seller';
            },
        );
    }

    protected function reserveMet(): Attribute
    {
        return Attribute::make(
            get: fn () => ! $this->reserve_price || ($this->current_bid && $this->current_bid >= $this->reserve_price),
        );
    }

    public function scopeActive($query)
    {
        return $query->where('status', AuctionStatusEnum::ACTIVE)
            ->where('start_time', '<=', now())
            ->where('end_time', '>', now());
    }

    public function scopeEnding($query, int $hours = 24)
    {
        return $query->active()
            ->where('end_time', '<=', now()->addHours($hours));
    }

    public function scopeByCategory($query, int $categoryId)
    {
        return $query->where('category_id', $categoryId);
    }

    public function scopeByStore($query, int $storeId)
    {
        return $query->where('store_id', $storeId);
    }

    public function scopeByGuestSeller($query, int $customerId)
    {
        return $query->where('seller_type', SellerTypeEnum::GUEST)
            ->where('customer_id', $customerId);
    }

    public function placeBid(Customer $customer, float $amount, ?float $maxAutoBid = null): AuctionBid
    {
        $bid = $this->bids()->create([
            'customer_id' => $customer->id,
            'amount' => $amount,
            'max_auto_bid' => $maxAutoBid,
            'is_auto_bid' => false,
            'ip_address' => request()->ip(),
        ]);

        // Update auction current bid
        $this->update([
            'current_bid' => $amount,
            'bid_count' => $this->bid_count + 1,
        ]);

        // Mark previous winning bids as not winning
        $this->bids()->where('id', '!=', $bid->id)->update(['is_winning' => false]);
        $bid->update(['is_winning' => true]);

        // Auto-extend if bid placed near end
        if ($this->auto_extend && $this->end_time->diffInMinutes(now()) <= 5) {
            $this->update([
                'end_time' => $this->end_time->addMinutes($this->extend_minutes),
            ]);
        }

        // Process auto-bids from other users
        $this->processAutoBids($bid);

        return $bid;
    }

    protected function processAutoBids(AuctionBid $newBid): void
    {
        $autoBids = $this->bids()
            ->where('id', '!=', $newBid->id)
            ->whereNotNull('max_auto_bid')
            ->where('max_auto_bid', '>', $this->current_bid)
            ->orderByDesc('max_auto_bid')
            ->get();

        foreach ($autoBids as $autoBid) {
            if ($autoBid->max_auto_bid > $this->current_bid + $this->min_bid_increment) {
                $newAutoBidAmount = min(
                    $autoBid->max_auto_bid,
                    $this->current_bid + $this->min_bid_increment
                );

                $this->bids()->create([
                    'customer_id' => $autoBid->customer_id,
                    'amount' => $newAutoBidAmount,
                    'max_auto_bid' => $autoBid->max_auto_bid,
                    'is_auto_bid' => true,
                    'ip_address' => $autoBid->ip_address,
                ]);

                $this->update([
                    'current_bid' => $newAutoBidAmount,
                    'bid_count' => $this->bid_count + 1,
                ]);

                $this->bids()->update(['is_winning' => false]);
                $this->bids()->orderByDesc('amount')->first()?->update(['is_winning' => true]);
            }
        }
    }

    public function endAuction(): void
    {
        $winningBid = $this->bids()->where('is_winning', true)->first();

        if ($winningBid && $this->reserve_met) {
            $this->update([
                'status' => AuctionStatusEnum::SOLD,
                'winner_id' => $winningBid->customer_id,
                'winning_bid' => $winningBid->amount,
            ]);
        } else {
            $this->update([
                'status' => AuctionStatusEnum::ENDED,
            ]);
        }
    }
}
