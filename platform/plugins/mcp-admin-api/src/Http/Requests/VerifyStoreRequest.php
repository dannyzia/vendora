<?php

namespace Botble\McpAdminApi\Http\Requests;

/**
 * Verification state change for one store. The note is what the vendor is told.
 */
class VerifyStoreRequest extends McpWriteRequest
{
    protected function auditTargetType(): string
    {
        return 'store';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'verification_note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }
}
