<?php

namespace Botble\McpAdminApi\Http\Requests;

class SaveProductVariationRequest extends McpWriteRequest
{
    protected function auditTargetType(): string
    {
        return 'product_variation';
    }

    protected function auditTargetId(): ?int
    {
        $id = (int) $this->route('variationId');

        return $id > 0 ? $id : (int) $this->route('id');
    }

    public function rules(): array
    {
        $creating = $this->isMethod('POST');

        return [
            'attribute_ids' => $creating
                ? ['required', 'array', 'min:1']
                : ['sometimes', 'array', 'min:1'],
            'attribute_ids.*' => ['integer', 'min:1', 'exists:ec_product_attributes,id'],
            'sku' => ['sometimes', 'nullable', 'string', 'max:255'],
            'price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'sale_price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'sale_type' => ['sometimes', 'integer', 'in:0,1'],
            'quantity' => ['sometimes', 'integer', 'min:0'],
            'stock_status' => ['sometimes', 'string', 'in:in_stock,out_of_stock,on_backorder'],
            'with_storehouse_management' => ['sometimes', 'boolean'],
            'allow_checkout_when_out_of_stock' => ['sometimes', 'boolean'],
            'image' => ['sometimes', 'nullable', 'string', 'max:255'],
            'images' => ['sometimes', 'array'],
            'images.*' => ['string', 'max:255'],
            'is_default' => ['sometimes', 'boolean'],
            'description' => ['sometimes', 'nullable', 'string'],
            'dry_run' => ['sometimes', 'boolean'],
            'confirm_delete' => ['sometimes', 'boolean'],
        ];
    }
}
