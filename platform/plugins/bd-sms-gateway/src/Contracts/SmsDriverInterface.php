<?php

namespace Ashikul\BdSmsGateway\Contracts;

use Ashikul\BdSmsGateway\DTOs\SmsMessage;
use Ashikul\BdSmsGateway\DTOs\SmsResult;

interface SmsDriverInterface
{
    public function key(): string;

    public function send(SmsMessage $message): SmsResult;

    public function balance(): ?string;
}
