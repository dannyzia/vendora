<?php

namespace Botble\McpAdminApi\Http\Requests;

/**
 * A refund against one order: the amount, the note and which products go back to
 * stock. MONEY PATH.
 */
class RefundOrderRequest extends McpWriteRequest
{
    protected function auditTargetType(): string
    {
        return 'order_refund';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'refund_amount' => ['required', 'numeric', 'min:0'],
            'refund_note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'products' => ['sometimes', 'array'],
            'products.*' => ['integer', 'min:0'],
            'confirm_financial_action' => ['sometimes', 'boolean'],
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }
}
