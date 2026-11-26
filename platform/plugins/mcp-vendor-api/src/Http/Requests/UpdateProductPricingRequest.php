<?php

namespace Botble\McpVendorApi\Http\Requests;

use Illuminate\Validation\Validator;

class UpdateProductPricingRequest extends McpVendorWriteRequest
{
    public function rules(): array
    {
        return [
            'price' => ['sometimes', 'numeric', 'min:0'],
            'sale_price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'sale_type' => ['sometimes', 'integer', 'in:0,1'],
            'start_date' => ['sometimes', 'nullable', 'date'],
            'end_date' => ['sometimes', 'nullable', 'date'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->hasAny(['price', 'sale_price', 'sale_type', 'start_date', 'end_date'])) {
                $validator->errors()->add(
                    'fields',
                    'At least one pricing field (price, sale_price, sale_type, start_date, end_date) is required.'
                );
            }

            $salePrice = $this->input('sale_price');

            if ($salePrice !== null && $this->has('price') && (float) $salePrice > (float) $this->input('price')) {
                $validator->errors()->add('sale_price', 'sale_price must be less than or equal to price.');
            }
        });
    }
}
