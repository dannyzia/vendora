<?php

namespace Vendora\Auction\Enums;

use Botble\Base\Supports\Enum;

/**
 * @method static SellerTypeEnum VENDOR()
 * @method static SellerTypeEnum GUEST()
 */
class SellerTypeEnum extends Enum
{
    public const VENDOR = 'vendor';
    public const GUEST = 'guest';

    public static $langPath = 'plugins/auction::auction.seller_types';
}
