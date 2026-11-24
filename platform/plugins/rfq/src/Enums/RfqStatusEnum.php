<?php

namespace Botble\Rfq\Enums;

use Botble\Base\Facades\Html;
use Botble\Base\Supports\Enum;
use Illuminate\Support\HtmlString;

/**
 * @method static RfqStatusEnum DRAFT()
 * @method static RfqStatusEnum PUBLISHED()
 * @method static RfqStatusEnum CLOSED()
 * @method static RfqStatusEnum AWARDED()
 * @method static RfqStatusEnum CANCELLED()
 */
class RfqStatusEnum extends Enum
{
    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    public const CLOSED = 'closed';

    public const AWARDED = 'awarded';

    public const CANCELLED = 'cancelled';

    public static $langPath = 'plugins/rfq::rfq.statuses';

    public function toHtml(): HtmlString|string
    {
        $color = match ($this->value) {
            self::DRAFT => 'secondary',
            self::PUBLISHED => 'success',
            self::CLOSED => 'info',
            self::AWARDED => 'primary',
            self::CANCELLED => 'danger',
            default => 'secondary',
        };

        return Html::tag('span', $this->label(), ['class' => 'badge bg-'.$color]);
    }
}
