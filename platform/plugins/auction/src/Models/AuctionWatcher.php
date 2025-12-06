<?php

namespace Vendora\Auction\Models;

use Botble\Base\Models\BaseModel;
use Botble\Ecommerce\Models\Customer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuctionWatcher extends BaseModel
{
    protected $table = 'auction_watchers';

    protected $fillable = [
        'auction_id',
        'customer_id',
        'notify_outbid',
        'notify_ending',
    ];

    protected $casts = [
        'notify_outbid' => 'boolean',
        'notify_ending' => 'boolean',
    ];

    public function auction(): BelongsTo
    {
        return $this->belongsTo(Auction::class, 'auction_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }
}
