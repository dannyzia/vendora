<?php

namespace Botble\McpAdminApi\Http\Requests;

/**
 * Extension of an existing subscription by a fixed number of days.
 */
class ExtendVendorSubscriptionRequest extends McpWriteRequest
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
            'days' => ['required', 'integer', 'min:1', 'max:3650'],
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }
}
