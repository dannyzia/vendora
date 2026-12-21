<?php

namespace Ashikul\BdSmsGateway\Services;

use InvalidArgumentException;

class UrlGuard
{
    public function assertSafeHttps(string $url): void
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            throw new InvalidArgumentException('The custom gateway endpoint must be a valid HTTPS URL.');
        }

        $host = strtolower((string) $parts['host']);
        if ($host === 'localhost' || str_ends_with($host, '.local')) {
            throw new InvalidArgumentException('Local endpoints are not allowed.');
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $valid = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
            if ($valid === false) {
                throw new InvalidArgumentException('Private and reserved IP addresses are not allowed.');
            }
        }
    }
}
