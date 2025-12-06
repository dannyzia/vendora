<?php

namespace Vendora\Auction\Enums;

use Botble\Base\Supports\Enum;

/**
 * @method static AuctionConditionEnum NEW()
 * @method static AuctionConditionEnum USED()
 * @method static AuctionConditionEnum REFURBISHED()
 */
class AuctionConditionEnum extends Enum
{
    public const NEW = 'new';
    public const USED = 'used';
    public const REFURBISHED = 'refurbished';

    public static $langPath = 'plugins/auction::auction.conditions';
}
