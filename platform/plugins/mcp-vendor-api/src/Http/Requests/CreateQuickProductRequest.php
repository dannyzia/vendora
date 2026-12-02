<?php

namespace Botble\McpVendorApi\Http\Requests;

use Botble\Base\Enums\BaseStatusEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The four fields the order screen's "create a product" modal posts, copied from
 * Botble\Ecommerce\Http\Requests\CreateProductWhenCreatingOrderRequest.
 */
class CreateQuickProductRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:250'],
            'price' => ['numeric', 'nullable', 'min:0'],
            'quantity' => ['numeric', 'nullable', 'min:0', 'max:100000000'],
            'status' => ['nullable', 'string', Rule::in(BaseStatusEnum::values())],
        ];
    }
}
