<?php

namespace Botble\McpVendorApi\Http\Requests;

class UpdateShippoRateRequest extends McpVendorWriteRequest
{
    public function rules(): array
    {
        return [
            'shipping_option' => ['required', 'string', 'max:120'],
        ];
    }
}
