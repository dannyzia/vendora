<?php

namespace Botble\McpVendorApi\Http\Requests;

use Botble\Support\Http\Requests\Request;

/**
 * Cancelling a subscription takes effect immediately and is never refunded, so it
 * carries the same explicit confirmation flag as the other money-path actions.
 */
class CancelSubscriptionRequest extends Request
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'confirm_cancel' => ['required', 'accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'confirm_cancel.accepted' => 'Set confirm_cancel=true only after a human approved cancelling the subscription.',
        ];
    }
}
