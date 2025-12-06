<?php

namespace Vendora\Auction\Enums;

use Botble\Base\Facades\Html;
use Botble\Base\Supports\Enum;
use Illuminate\Support\HtmlString;

/**
 * @method static AuctionStatusEnum DRAFT()
 * @method static AuctionStatusEnum PENDING()
 * @method static AuctionStatusEnum ACTIVE()
 * @method static AuctionStatusEnum ENDED()
 * @method static AuctionStatusEnum SOLD()
 * @method static AuctionStatusEnum CANCELLED()
 */
class AuctionStatusEnum extends Enum
{
    public const DRAFT = 'draft';
    public const PENDING = 'pending';
    public const ACTIVE = 'active';
    public const ENDED = 'ended';
    public const SOLD = 'sold';
    public const CANCELLED = 'cancelled';

    public static $langPath = 'plugins/auction::auction.statuses';

    public function toHtml(): HtmlString|string
    {
        $color = match ($this->value) {
            self::DRAFT => 'secondary',
            self::PENDING => 'warning',
            self::ACTIVE => 'success',
            self::ENDED => 'info',
            self::SOLD => 'primary',
            self::CANCELLED => 'danger',
            default => 'secondary',
        };

        return Html::tag('span', $this->label(), ['class' => 'badge bg-' . $color]);
    }
}
