<?php

namespace Botble\McpVendorApi\Http\Requests;

use Botble\Ecommerce\Enums\OrderReturnStatusEnum;
use Botble\McpVendorApi\Support\EnumValues;
use Illuminate\Validation\Rule;

class UpdateOrderReturnRequest extends McpVendorWriteRequest
{
    public function rules(): array
    {
        return [
            'return_status' => ['required', 'string', Rule::in(EnumValues::of(OrderReturnStatusEnum::class))],
            'description' => ['sometimes', 'nullable', 'string', 'max:400'],
        ];
    }
}
