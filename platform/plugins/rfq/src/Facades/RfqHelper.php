<?php

namespace Botble\Rfq\Facades;

use Botble\Rfq\Supports\RfqHelper as RfqHelperSupport;
use Illuminate\Support\Facades\Facade;

class RfqHelper extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return RfqHelperSupport::class;
    }
}
