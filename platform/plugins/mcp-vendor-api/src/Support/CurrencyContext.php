<?php

namespace Botble\McpVendorApi\Support;

use Botble\Ecommerce\Models\Currency;
use Throwable;

/**
 * Reads the active store currency without ever failing the API.
 */
class CurrencyContext
{
    public static function current(): ?string
    {
        try {
            if (! function_exists('get_application_currency')) {
                return null;
            }

            /** @var Currency|null $currency */
            $currency = get_application_currency();

            if (! $currency instanceof Currency) {
                return null;
            }

            $code = $currency->getAttribute('code') ?: $currency->getAttribute('title');

            return $code !== null ? (string) $code : null;
        } catch (Throwable) {
            return null;
        }
    }
}
