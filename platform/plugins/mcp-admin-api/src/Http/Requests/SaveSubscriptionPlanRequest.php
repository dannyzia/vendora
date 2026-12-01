<?php

namespace Botble\McpAdminApi\Http\Requests;

use Botble\Base\Enums\BaseStatusEnum;
use Botble\Marketplace\Enums\SubscriptionDurationUnitEnum;
use Botble\Marketplace\Models\SubscriptionPlan;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Create and update rules for a marketplace subscription plan.
 *
 * Mirrors Botble\Marketplace\Http\Requests\SubscriptionPlanRequest, with the
 * POST/PATCH difference made explicit: a create needs every required column, an
 * update may send any subset.
 */
class SaveSubscriptionPlanRequest extends McpWriteRequest
{
    protected function auditTargetType(): string
    {
        return 'subscription_plan';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? ['required'] : ['sometimes'];

        $optionRules = [];

        foreach (array_keys(SubscriptionPlan::defaultOptions()) as $option) {
            // Commission rates are money, not quotas: -1 means "inherit the global rate",
            // and 0 is a real rate, so both accept decimals down to -1.
            $optionRules['options.'.$option] = match ($option) {
                'commission_percentage' => ['sometimes', 'nullable', 'numeric', 'min:-1', 'max:100'],
                'commission_fixed' => ['sometimes', 'nullable', 'numeric', 'min:-1'],
                default => ['sometimes', 'nullable', 'integer', 'min:-1'],
            };
        }

        return array_merge([
            'name' => array_merge($required, ['string', 'max:191']),
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'price' => array_merge($required, ['numeric', 'min:0']),
            'duration_value' => array_merge($required, ['integer', 'min:1', 'max:1000']),
            'duration_unit' => array_merge($required, [Rule::in(SubscriptionDurationUnitEnum::values())]),
            'is_default' => ['sometimes', 'boolean'],
            'order' => ['sometimes', 'integer', 'min:0'],
            'status' => array_merge($required, [Rule::in(BaseStatusEnum::values())]),
            'options' => ['sometimes', 'array'],
            'dry_run' => ['sometimes', 'boolean'],
        ], $optionRules);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            // Only reject the obvious case here. The merge against the stored price is
            // checked by the controller, which is the only place that can read it.
            $isDefault = $this->boolean('is_default');

            if ($isDefault && $this->filled('price') && (float) $this->input('price') > 0) {
                $validator->errors()->add(
                    'is_default',
                    'A default plan must be free: every vendor without a subscription receives it automatically.'
                );
            }
        });
    }
}
