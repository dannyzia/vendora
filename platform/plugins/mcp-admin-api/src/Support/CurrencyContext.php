<?php

namespace Botble\McpAdminApi\Support;

use Botble\Ecommerce\Models\Currency;
use Throwable;

/**
 * Reads the active store currency without ever failing the API.
 *
 * `ec_currencies` has no `code` column in this Botble build: `title` holds the
 * ISO code (e.g. USD/BDT) and `symbol` the display symbol, so `code` falls back
 * to `title`.
 */
class CurrencyContext
{
    /**
     * @return array{code: string|null, symbol: string|null}|null
     */
    public static function current(): ?array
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

            return [
                'code' => $code !== null ? (string) $code : null,
                'symbol' => $currency->getAttribute('symbol') !== null
                    ? (string) $currency->getAttribute('symbol')
                    : null,
            ];
        } catch (Throwable) {
            return null;
        }
    }
}
