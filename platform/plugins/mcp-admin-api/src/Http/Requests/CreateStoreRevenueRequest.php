<?php

namespace Botble\McpAdminApi\Http\Requests;

use Botble\Marketplace\Enums\RevenueTypeEnum;
use Illuminate\Validation\Rule;

/**
 * A manual balance movement on a vendor's revenue ledger. This moves money.
 */
class CreateStoreRevenueRequest extends McpWriteRequest
{
    protected function auditTargetType(): string
    {
        return 'store_revenue';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::in([
                RevenueTypeEnum::ADD_AMOUNT,
                RevenueTypeEnum::SUBTRACT_AMOUNT,
            ])],
            'amount' => ['required', 'numeric', 'gt:0'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'confirm_financial_action' => ['sometimes', 'boolean'],
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }
}
