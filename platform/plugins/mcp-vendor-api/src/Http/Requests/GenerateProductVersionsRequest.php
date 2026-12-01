<?php

namespace Botble\McpVendorApi\Http\Requests;

use Botble\Support\Http\Requests\Request;

/**
 * Attribute values the platform offers, which the generator turns into every
 * combination the product does not have yet.
 */
class GenerateProductVersionsRequest extends Request
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'attributes' => ['required', 'array', 'min:1'],
            'attributes.*' => ['required', 'integer', 'exists:ec_product_attributes,id'],
        ];
    }

    /**
     * @return array<int, int>
     */
    public function attributeIds(): array
    {
        return array_values(array_map('intval', (array) $this->input('attributes', [])));
    }
}
