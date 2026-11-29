<?php

namespace Botble\McpVendorApi\Http\Requests;

use Botble\Ecommerce\Enums\ShippingCodStatusEnum;
use Botble\McpVendorApi\Support\EnumValues;
use Illuminate\Validation\Rule;

class UpdateCodStatusRequest extends McpVendorWriteRequest
{
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(EnumValues::of(ShippingCodStatusEnum::class))],
        ];
    }
}
