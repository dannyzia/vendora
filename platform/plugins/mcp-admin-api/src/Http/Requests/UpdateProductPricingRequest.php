<?php

namespace Botble\McpAdminApi\Http\Requests;

use Illuminate\Validation\Validator;

class UpdateProductPricingRequest extends McpWriteRequest
{
    public function rules(): array
    {
        return [
            'price' => ['sometimes', 'numeric', 'min:0'],
            'sale_price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'sale_type' => ['sometimes', 'integer', 'in:0,1'],
            'start_date' => ['sometimes', 'nullable', 'date'],
            'end_date' => ['sometimes', 'nullable', 'date', 'after_or_equal:start_date'],
            'confirm_large_change' => ['sometimes', 'boolean'],
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->hasAny(['price', 'sale_price', 'sale_type', 'start_date', 'end_date'])) {
                $validator->errors()->add(
                    'fields',
                    'At least one of price, sale_price, sale_type, start_date or end_date is required.'
                );
            }
        });
    }
}
