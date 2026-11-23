<?php

namespace Botble\McpAdminApi\Http\Requests;

class UpdateOrderRequest extends McpWriteRequest
{
    protected function auditTargetType(): string
    {
        return 'order';
    }

    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'string', 'in:pending,processing,completed,canceled,partial_returned,returned'],
            'is_confirmed' => ['sometimes', 'boolean'],
            'private_notes' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'cancellation_reason' => ['sometimes', 'nullable', 'string', 'max:120'],
            'cancellation_reason_description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'confirm_cancel' => ['sometimes', 'boolean'],
            'confirm_large_change' => ['sometimes', 'boolean'],
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }
}
