<?php

namespace Botble\McpAdminApi\Http\Requests;

use Botble\Ecommerce\Supports\CurrencySupport;
use Illuminate\Validation\Rule;

/**
 * Mirrors Botble\Ecommerce\Http\Requests\Settings\CurrencySettingRequest.
 *
 * The panel form posts the whole currency table as one JSON string plus the ids
 * to delete; a JSON client sends the same data as real arrays. Omitted display
 * settings keep their stored value instead of being required on every call.
 */
class SaveCurrenciesRequest extends McpWriteRequest
{
    protected function auditTargetType(): string
    {
        return 'currency';
    }

    protected function prepareForValidation(): void
    {
        $currencies = $this->input('currencies');

        if (! is_array($currencies)) {
            return;
        }

        $normalized = array_map(function (mixed $item): mixed {
            if (! is_array($item) || ! isset($item['title']) || ! is_string($item['title'])) {
                return $item;
            }

            $item['title'] = mb_strtoupper(trim($item['title']));

            return $item;
        }, $currencies);

        $this->merge(['currencies' => $normalized]);
    }

    public function rules(): array
    {
        return [
            'currencies' => ['required', 'array', 'min:1'],
            'currencies.*.id' => ['nullable', 'integer', 'exists:ec_currencies,id'],
            'currencies.*.title' => ['required', 'string', Rule::in(array_keys(app(CurrencySupport::class)->currencyCodes()))],
            'currencies.*.symbol' => ['required', 'string', 'max:10'],
            'currencies.*.is_prefix_symbol' => ['sometimes', 'boolean'],
            'currencies.*.order' => ['sometimes', 'integer', 'min:0'],
            'currencies.*.decimals' => ['sometimes', 'integer', 'min:0', 'max:9'],
            'currencies.*.number_format_style' => ['sometimes', 'nullable', 'string', 'max:60'],
            'currencies.*.space_between_price_and_currency' => ['sometimes', 'boolean'],
            'currencies.*.is_default' => ['sometimes', 'boolean'],
            'currencies.*.exchange_rate' => ['sometimes', 'numeric', 'min:0'],
            'deleted_currency_ids' => ['sometimes', 'array'],
            'deleted_currency_ids.*' => ['integer', 'exists:ec_currencies,id'],
            'enable_auto_detect_visitor_currency' => ['sometimes', 'boolean'],
            'add_space_between_price_and_currency' => ['sometimes', 'boolean'],
            'thousands_separator' => ['sometimes', 'string', Rule::in([',', '.', 'space'])],
            'decimal_separator' => ['sometimes', 'string', Rule::in([',', '.', 'space'])],
            'use_exchange_rate_from_api' => ['sometimes', 'boolean'],
            'exchange_rate_api_provider' => ['sometimes', 'nullable', Rule::in(['api_layer', 'open_exchange_rate', 'none'])],
            'api_layer_api_key' => ['sometimes', 'nullable', 'string', 'max:255'],
            'open_exchange_app_id' => ['sometimes', 'nullable', 'string', 'max:255'],
            'confirm_system_change' => ['sometimes', 'boolean'],
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }
}
