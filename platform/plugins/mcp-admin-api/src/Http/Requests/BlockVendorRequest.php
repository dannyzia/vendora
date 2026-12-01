<?php

namespace Botble\McpAdminApi\Http\Requests;

/**
 * Mirrors the inline validation of Botble\Marketplace\Http\Controllers\VendorBlockedController::store.
 */
class BlockVendorRequest extends McpWriteRequest
{
    protected function auditTargetType(): string
    {
        return 'vendor';
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:400'],
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }
}
