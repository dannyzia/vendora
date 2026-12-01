<?php

namespace Botble\McpVendorApi\Http\Requests;

use Botble\Support\Http\Requests\Request;

/**
 * The billing block a vendor sends with a subscription checkout.
 *
 * The address fields are optional here: the marketplace service only needs them
 * when subscription tax is on, and it re-validates nothing, so an empty block is
 * accepted for a tax-free plan exactly as the dashboard accepts it.
 */
class SubscribePlanRequest extends Request
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'plan_id' => ['required', 'integer', 'min:1'],
            'payment_method' => ['nullable', 'string', 'max:60'],
            'auto_renew' => ['nullable', 'boolean'],
            'billing_save_address' => ['nullable', 'boolean'],
            'confirm_purchase' => ['required', 'accepted'],
            'billing_name' => ['nullable', 'string', 'max:255'],
            'billing_email' => ['nullable', 'email', 'max:255'],
            'billing_phone' => ['nullable', 'string', 'max:20'],
            'billing_address' => ['nullable', 'string', 'max:255'],
            'billing_country' => ['nullable', 'string', 'max:120'],
            'billing_state' => ['nullable', 'string', 'max:120'],
            'billing_city' => ['nullable', 'string', 'max:120'],
            'billing_zip_code' => ['nullable', 'string', 'max:20'],
            'billing_tax_id' => ['nullable', 'string', 'max:60'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'confirm_purchase.accepted' => 'Set confirm_purchase=true only after a human approved this purchase.',
        ];
    }
}
