<?php

namespace Vendora\Auction\Models;

use Botble\Base\Models\BaseModel;
use Botble\Ecommerce\Models\Customer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuctionBid extends BaseModel
{
    protected $table = 'auction_bids';

    protected $fillable = [
        'auction_id',
        'customer_id',
        'amount',
        'max_auto_bid',
        'is_winning',
        'is_auto_bid',
        'ip_address',
    ];

    protected $casts = [
        'amount' => 'float',
        'max_auto_bid' => 'float',
        'is_winning' => 'boolean',
        'is_auto_bid' => 'boolean',
    ];

    public function auction(): BelongsTo
    {
        return $this->belongsTo(Auction::class, 'auction_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function scopeWinning($query)
    {
        return $query->where('is_winning', true);
    }

    public function scopeByCustomer($query, int $customerId)
    {
        return $query->where('customer_id', $customerId);
    }
}
