<?php

namespace Botble\McpAdminApi\Http\Requests;

/**
 * Rejection of a pending subscription, which requires a reason the vendor is told.
 */
class RejectVendorSubscriptionRequest extends McpWriteRequest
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
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }
}
