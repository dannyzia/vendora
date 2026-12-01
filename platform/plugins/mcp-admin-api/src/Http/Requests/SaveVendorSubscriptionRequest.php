<?php

namespace Botble\McpAdminApi\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * Manual assignment of a plan to a vendor: the admin-side "grant this plan" action.
 */
class SaveVendorSubscriptionRequest extends McpWriteRequest
{
    protected function auditTargetType(): string
    {
        return 'vendor_subscription';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'min:1', 'exists:ec_customers,id'],
            'subscription_plan_id' => ['required', 'integer', 'min:1', Rule::exists('mp_subscription_plans', 'id')],
            'ends_at' => ['sometimes', 'nullable', 'date', 'after:now'],
            'auto_renew' => ['sometimes', 'boolean'],
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }
}
