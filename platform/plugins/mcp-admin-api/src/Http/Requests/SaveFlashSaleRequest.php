<?php

namespace Botble\McpAdminApi\Http\Requests;

use Botble\Base\Enums\BaseStatusEnum;
use Illuminate\Validation\Rule;

/**
 * Mirrors Botble\Ecommerce\Http\Requests\FlashSaleRequest. The panel takes the products
 * as a comma-separated string plus a parallel `products_extra[]` array; a JSON client
 * sends one object per product instead, and the controller maps it onto the pivot.
 */
class SaveFlashSaleRequest extends McpWriteRequest
{
    protected function auditTargetType(): string
    {
        return 'flash_sale';
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:250'],
            'end_date' => [$required, 'date'],
            'status' => ['sometimes', 'string', Rule::in(BaseStatusEnum::values())],
            'products' => ['sometimes', 'array'],
            'products.*.id' => ['required', 'integer', 'exists:ec_products,id'],
            'products.*.price' => ['required', 'numeric', 'min:0'],
            'products.*.quantity' => ['required', 'integer', 'min:1'],
            'dry_run' => ['sometimes', 'boolean'],
        ];
    }
}
