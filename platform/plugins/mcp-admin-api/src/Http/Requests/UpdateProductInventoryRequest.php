<?php

namespace Botble\McpAdminApi\Http\Requests;

use Botble\Ecommerce\Enums\StockStatusEnum;
use Botble\McpAdminApi\Support\EnumValues;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateProductInventoryRequest extends McpWriteRequest
{
    public function rules(): array
    {
        return [
            'quantity' => ['sometimes', 'integer', 'min:0'],
            'stock_status' => ['sometimes', 'string', Rule::in(EnumValues::of(StockStatusEnum::class))],
            'with_storehouse_management' => ['sometimes', 'boolean'],
            'dry_run' => ['sometimes', 'boolean'],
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
