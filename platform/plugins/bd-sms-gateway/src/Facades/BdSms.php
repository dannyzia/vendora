<?php

namespace Ashikul\BdSmsGateway\Facades;

use Illuminate\Support\Facades\Facade;

class BdSms extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'bd-sms';
    }
}
