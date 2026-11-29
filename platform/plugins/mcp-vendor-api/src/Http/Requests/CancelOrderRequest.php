<?php

namespace Botble\McpVendorApi\Http\Requests;

use Botble\Ecommerce\Enums\OrderCancellationReasonEnum;
use Botble\McpVendorApi\Support\EnumValues;
use Illuminate\Validation\Rule;

class CancelOrderRequest extends McpVendorWriteRequest
{
    public function rules(): array
    {
        return [
            'confirm_cancel' => ['sometimes', 'boolean'],
            'reason' => ['sometimes', 'nullable', 'string', Rule::in(EnumValues::of(OrderCancellationReasonEnum::class))],
            'reason_description' => ['sometimes', 'nullable', 'string', 'max:400', 'required_if:reason,'.OrderCancellationReasonEnum::OTHER],
        ];
    }
}
