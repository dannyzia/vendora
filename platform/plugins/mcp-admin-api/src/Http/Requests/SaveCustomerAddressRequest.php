<?php

namespace Botble\McpAdminApi\Http\Requests;

use Botble\Ecommerce\Facades\EcommerceHelper;

/**
 * Mirrors the panel's CreateAddressFromAdminRequest: the field rules come from the
 * ecommerce plugin so a country/state/city configuration change moves both paths
 * together. `customer_id` is taken from the route instead of the body.
 */
class SaveCustomerAddressRequest extends McpWriteRequest
{
    protected function auditTargetType(): string
    {
        return 'customer';
    }

    protected function prepareForValidation(): void
    {
        if (! EcommerceHelper::isUsingInMultipleCountries()) {
            $this->merge(['country' => EcommerceHelper::getFirstCountryId()]);
        }
    }

    public function rules(): array
    {
        return array_merge([
            'is_default' => ['sometimes', 'boolean'],
            'dry_run' => ['sometimes', 'boolean'],
        ], EcommerceHelper::getCustomerAddressValidationRules());
    }
}
