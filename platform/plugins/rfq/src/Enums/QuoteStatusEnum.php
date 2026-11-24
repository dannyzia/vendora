<?php

namespace Botble\Rfq\Enums;

use Botble\Base\Facades\Html;
use Botble\Base\Supports\Enum;
use Illuminate\Support\HtmlString;

/**
 * @method static QuoteStatusEnum PENDING()
 * @method static QuoteStatusEnum SUBMITTED()
 * @method static QuoteStatusEnum SHORTLISTED()
 * @method static QuoteStatusEnum ACCEPTED()
 * @method static QuoteStatusEnum REJECTED()
 */
class QuoteStatusEnum extends Enum
{
    public const PENDING = 'pending';

    public const SUBMITTED = 'submitted';

    public const SHORTLISTED = 'shortlisted';

    public const ACCEPTED = 'accepted';

    public const REJECTED = 'rejected';

    public static $langPath = 'plugins/rfq::rfq.quote_statuses';

    public function toHtml(): HtmlString|string
    {
        $color = match ($this->value) {
            self::PENDING => 'secondary',
            self::SUBMITTED => 'info',
            self::SHORTLISTED => 'warning',
            self::ACCEPTED => 'success',
            self::REJECTED => 'danger',
            default => 'secondary',
        };

        return Html::tag('span', $this->label(), ['class' => 'badge bg-'.$color]);
    }
}
