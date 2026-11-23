<?php

namespace Botble\McpAdminApi\Http\Requests;

class UpdateWithdrawalRequest extends McpWriteRequest
{
    protected function auditTargetType(): string
    {
        return 'withdrawal';
    }

    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'string', 'in:pending,processing,completed,canceled,refused'],
            'transaction_id' => ['sometimes', 'nullable', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'confirm_financial_action' => ['sometimes', 'boolean'],
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }
}
