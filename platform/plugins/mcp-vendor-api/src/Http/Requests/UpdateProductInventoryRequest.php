<?php

namespace Botble\McpVendorApi\Http\Requests;

use Illuminate\Validation\Validator;

class UpdateProductInventoryRequest extends McpVendorWriteRequest
{
    public function rules(): array
    {
        return [
            'quantity' => ['sometimes', 'integer', 'min:0'],
            'stock_status' => ['sometimes', 'string', 'in:in_stock,out_of_stock,on_backorder'],
            'with_storehouse_management' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->hasAny(['quantity', 'stock_status', 'with_storehouse_management'])) {
                $validator->errors()->add(
                    'fields',
                    'At least one of quantity, stock_status or with_storehouse_management is required.'
                );
            }
        });
    }
}
