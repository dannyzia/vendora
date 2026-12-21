<?php

namespace Ashikul\BdSmsGateway\Services;

use Ashikul\BdSmsGateway\Contracts\SmsDriverInterface;
use Ashikul\BdSmsGateway\Drivers\AlphaSmsDriver;
use Ashikul\BdSmsGateway\Drivers\BulkSmsBdDriver;
use Ashikul\BdSmsGateway\Drivers\GenericHttpDriver;
use Ashikul\BdSmsGateway\Drivers\GreenWebDriver;
use Ashikul\BdSmsGateway\Drivers\MimSmsDriver;
use InvalidArgumentException;

class GatewayRegistry
{
    public function __construct(private SettingsRepository $settings)
    {
    }

    public function all(): array
    {
        return [
            'bulksmsbd' => ['name' => 'BulkSMSBD', 'description' => 'Masking and non-masking SMS through BulkSMSBD.', 'icon' => 'ti ti-send'],
            'alpha' => ['name' => 'Alpha SMS (sms.bd)', 'description' => 'SMS, delivery report and balance API from sms.bd.', 'icon' => 'ti ti-letter-a'],
            'greenweb' => ['name' => 'GreenWeb / BD Bulk SMS', 'description' => 'Token-based Bangladesh SMS API.', 'icon' => 'ti ti-leaf'],
            'mimsms' => ['name' => 'MiMSMS', 'description' => 'Transactional and promotional SMS through the official MiMSMS API.', 'icon' => 'ti ti-message-bolt'],
            'generic' => ['name' => 'Custom HTTP Gateway', 'description' => 'Connect another Bangladesh provider using configurable HTTPS fields.', 'icon' => 'ti ti-code'],
        ];
    }

    public function driver(string $key): SmsDriverInterface
    {
        return match ($key) {
            'bulksmsbd' => new BulkSmsBdDriver($this->settings),
            'alpha' => new AlphaSmsDriver($this->settings),
            'greenweb' => new GreenWebDriver($this->settings),
            'mimsms' => new MimSmsDriver($this->settings),
            'generic' => new GenericHttpDriver($this->settings),
            default => throw new InvalidArgumentException("Unknown SMS gateway: {$key}"),
        };
    }

    public function enabled(string $key): bool
    {
        return $this->settings->bool('gateway_' . $key . '_enabled');
    }

    public function configured(string $key): bool
    {
        return match ($key) {
            'greenweb' => (bool) $this->settings->secret('gateway_greenweb_token'),
            'mimsms' => (bool) $this->settings->secret('gateway_mimsms_api_key') && (bool) $this->settings->get('gateway_mimsms_username'),
            'generic' => (bool) $this->settings->get('gateway_generic_endpoint') && ((bool) $this->settings->secret('gateway_generic_api_key') || (bool) $this->settings->secret('gateway_generic_auth_header_value') || $this->settings->get('gateway_generic_api_key_field') === ''),
            default => (bool) $this->settings->secret('gateway_' . $key . '_api_key'),
        };
    }
}
