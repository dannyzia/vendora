<?php

namespace Botble\Rfq\Facades;

use Illuminate\Support\Facades\Facade;
use Botble\Rfq\Supports\RfqHelper as RfqHelperSupport;

class RfqHelper extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return RfqHelperSupport::class;
    }
}
