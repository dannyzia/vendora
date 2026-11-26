<?php

namespace Botble\McpVendorApi\Http\Requests;

use Illuminate\Validation\Validator;

class SaveProductVariationRequest extends McpVendorWriteRequest
{
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? ['required'] : ['sometimes'];

        return [
            'attribute_ids' => array_merge($required, ['array', 'min:1']),
            'attribute_ids.*' => ['integer', 'min:1'],
            'sku' => ['sometimes', 'nullable', 'string', 'max:255'],
            'price' => ['sometimes', 'numeric', 'min:0'],
            'sale_price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'sale_type' => ['sometimes', 'integer', 'in:0,1'],
            'quantity' => ['sometimes', 'integer', 'min:0'],
            'stock_status' => ['sometimes', 'string', 'in:in_stock,out_of_stock,on_backorder'],
            'with_storehouse_management' => ['sometimes', 'boolean'],
            'allow_checkout_when_out_of_stock' => ['sometimes', 'boolean'],
            'is_default' => ['sometimes', 'boolean'],
            'image' => ['sometimes', 'nullable', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'confirm_delete' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $salePrice = $this->input('sale_price');

            if ($salePrice !== null && $this->has('price') && (float) $salePrice > (float) $this->input('price')) {
                $validator->errors()->add('sale_price', 'sale_price must be less than or equal to price.');
            }
        });
    }
}
