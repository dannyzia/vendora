<?php

namespace Botble\McpAdminApi\Http\Requests;

use Botble\Ecommerce\Enums\ShippingRuleTypeEnum;
use Botble\Ecommerce\Models\ShippingRule;
use Botble\Ecommerce\Models\ShippingRuleItem;
use Illuminate\Validation\Rule;

/**
 * Mirrors Botble\Ecommerce\Http\Requests\ShippingRuleItemRequest for a JSON client.
 *
 * The panel form posts `shipping_rule_id` and ShippingRuleItemController then
 * overwrites `country` with the country of that rule's shipping region. Here the
 * rule comes from the route instead, and country is derived the same way, so a
 * client can never move an item into a region it does not belong to.
 *
 * The panel also strips every non-digit from the zip bounds before validating;
 * that normalisation is repeated here, and the model repeats it on write.
 */
class SaveShippingRuleItemRequest extends McpWriteRequest
{
    protected ?ShippingRule $resolvedRule = null;

    protected bool $resolvedRuleLoaded = false;

    protected function auditTargetType(): string
    {
        return 'shipping_rule_item';
    }

    /**
     * The rule is the route's `ruleId` on create and the item's own rule on update,
     * exactly like the panel reads it from the item being edited.
     */
    protected function resolvedRule(): ?ShippingRule
    {
        if ($this->resolvedRuleLoaded) {
            return $this->resolvedRule;
        }

        $this->resolvedRuleLoaded = true;

        $routeRuleId = (int) $this->route('ruleId');

        if ($routeRuleId > 0) {
            $this->resolvedRule = ShippingRule::query()->with('shipping')->find($routeRuleId);

            return $this->resolvedRule;
        }

        $itemId = (int) $this->route('id');

        if ($itemId > 0) {
            $item = ShippingRuleItem::query()->find($itemId);

            $this->resolvedRule = $item?->shippingRule?->load('shipping');
        }

        return $this->resolvedRule;
    }

    protected function ruleType(): ?string
    {
        return $this->resolvedRule()?->type?->getValue();
    }

    /**
     * A zip item cannot exist without a lower bound. The panel form always reposts
     * every field, so its request can mark the bound required unconditionally; this
     * API is PATCH-shaped, so on update the requirement only applies when the stored
     * item has no bound yet. Omitting it then keeps the value already saved.
     */
    protected function existingItemHasZipBound(): bool
    {
        $itemId = (int) $this->route('id');

        if ($itemId <= 0) {
            return false;
        }

        $bound = ShippingRuleItem::query()->find($itemId)?->zip_code_from;

        return $bound !== null && $bound !== '';
    }

    protected function prepareForValidation(): void
    {
        $rule = $this->resolvedRule();
        $merged = [];

        if ($rule?->shipping) {
            $merged['country'] = $rule->shipping->country;
        }

        foreach (['zip_code_from', 'zip_code_to'] as $field) {
            if ($this->filled($field)) {
                $merged[$field] = preg_replace('/\D/', '', (string) $this->input($field));
            }
        }

        if ($this->has('is_enabled')) {
            $merged['is_enabled'] = $this->boolean('is_enabled') ? '1' : '0';
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    public function rules(): array
    {
        $isZipRule = in_array(
            $this->ruleType(),
            [ShippingRuleTypeEnum::BASED_ON_ZIPCODE, ShippingRuleTypeEnum::BASED_ON_ZIPCODE_AND_WEIGHT],
            true
        );

        $zipBoundRequired = $isZipRule
            && (! $this->isMethod('PATCH') || ! $this->existingItemHasZipBound());

        return [
            'name' => ['nullable', 'string', 'max:120'],
            'country' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:120'],
            'zip_code' => ['nullable', 'string', 'max:20'],
            'zip_code_from' => array_filter([
                'nullable',
                'string',
                'max:20',
                $zipBoundRequired ? Rule::requiredIf(fn () => $zipBoundRequired) : null,
            ]),
            'zip_code_to' => ['nullable', 'string', 'max:20'],
            'adjustment_price' => ['nullable', 'numeric', 'min:-100000000000', 'max:100000000000'],
            'is_enabled' => ['sometimes', Rule::in(['0', '1'])],
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }
}
