<?php

namespace Botble\McpAdminApi\Http\Requests;

use Botble\Ecommerce\Facades\EcommerceHelper;
use Illuminate\Validation\Rule;

/**
 * Mirrors Botble\Ecommerce\Http\Requests\TaxRuleRequest. The tax id comes from the
 * route, so a rule can never be attached to a tax other than the one in the path.
 */
class SaveTaxRuleRequest extends McpWriteRequest
{
    protected function auditTargetType(): string
    {
        return 'tax_rule';
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'country' => [$required, Rule::in(array_keys(EcommerceHelper::getAvailableCountries()))],
            'state' => ['sometimes', 'nullable', 'string', 'max:120'],
            'city' => ['sometimes', 'nullable', 'string', 'max:120'],
            'zip_code' => ['sometimes', 'nullable', 'string', 'max:20'],
            'percentage' => [$required, 'numeric', 'between:0,99.99'],
            'priority' => ['sometimes', 'integer', 'min:0'],
            'is_enabled' => ['sometimes', 'boolean'],
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }
}
