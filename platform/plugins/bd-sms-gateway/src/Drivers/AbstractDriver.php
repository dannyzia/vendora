<?php

namespace Ashikul\BdSmsGateway\Drivers;

use Ashikul\BdSmsGateway\Contracts\SmsDriverInterface;
use Ashikul\BdSmsGateway\Services\SettingsRepository;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

abstract class AbstractDriver implements SmsDriverInterface
{
    public function __construct(protected SettingsRepository $settings)
    {
    }

    protected function setting(string $key, mixed $default = null): mixed
    {
        return $this->settings->get('gateway_' . $this->key() . '_' . $key, $default);
    }

    protected function secret(string $key): ?string
    {
        return $this->settings->secret('gateway_' . $this->key() . '_' . $key);
    }

    protected function http(): PendingRequest
    {
        return Http::connectTimeout((int) $this->settings->get('connect_timeout', 5))
            ->timeout((int) $this->settings->get('request_timeout', 20))
            ->retry((int) $this->settings->get('retry_attempts', 1), 300, throw: false)
            ->acceptJson();
    }

    public function balance(): ?string
    {
        return null;
    }
}
