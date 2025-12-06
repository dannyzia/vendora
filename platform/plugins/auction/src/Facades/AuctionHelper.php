<?php

namespace Vendora\Auction\Facades;

use Illuminate\Support\Facades\Facade;
use Vendora\Auction\Supports\AuctionHelper as AuctionHelperSupport;

/**
 * @method static array getConfig(?string $key = null, $default = null)
 * @method static bool allowGuestSellers()
 * @method static int getDefaultDuration()
 * @method static float getMinBidIncrement()
 * @method static float getPlatformCommission()
 *
 * @see \Vendora\Auction\Supports\AuctionHelper
 */
class AuctionHelper extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return AuctionHelperSupport::class;
    }
}
