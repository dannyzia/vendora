<?php

namespace Botble\McpAdminApi\Http\Requests;

use Botble\Ecommerce\Enums\ShippingRuleTypeEnum;
use Illuminate\Validation\Rule;

/**
 * Mirrors Botble\Ecommerce\Http\Requests\ShippingRuleRequest. The panel also sends a
 * `shipping_rule_items` map of per-city adjustments on update; those are location
 * rules and are managed through the tax-style location item endpoints instead.
 */
class SaveShippingRuleRequest extends McpWriteRequest
{
    protected function auditTargetType(): string
    {
        return 'shipping_rule';
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:120'],
            'price' => [$required, 'numeric'],
            'from' => [$required, 'numeric'],
            'to' => ['sometimes', 'nullable', 'numeric'],
            'type' => [$required, 'string', Rule::in(array_keys(ShippingRuleTypeEnum::availableLabels()))],
            'shipping_id' => ['sometimes', 'integer', 'exists:ec_shipping,id'],
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }
}
