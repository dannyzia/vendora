<?php

namespace Botble\McpAdminApi\Http\Requests;

class SaveProductRequest extends McpWriteRequest
{
    protected function auditTargetType(): string
    {
        return 'product';
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST') ? ['required'] : ['sometimes'];

        return [
            'name' => array_merge($required, ['string', 'max:255']),
            'sku' => ['sometimes', 'nullable', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'content' => ['sometimes', 'nullable', 'string'],
            'status' => ['sometimes', 'string', 'in:published,draft,pending'],
            'price' => ['sometimes', 'numeric', 'min:0'],
            'sale_price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'sale_type' => ['sometimes', 'integer', 'in:0,1'],
            'start_date' => ['sometimes', 'nullable', 'date'],
            'end_date' => ['sometimes', 'nullable', 'date'],
            'quantity' => ['sometimes', 'integer', 'min:0'],
            'stock_status' => ['sometimes', 'string', 'in:in_stock,out_of_stock,on_backorder'],
            'with_storehouse_management' => ['sometimes', 'boolean'],
            'allow_checkout_when_out_of_stock' => ['sometimes', 'boolean'],
            'weight' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'length' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'wide' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'height' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'image' => ['sometimes', 'nullable', 'string', 'max:255'],
            'images' => ['sometimes', 'array'],
            'images.*' => ['string', 'max:255'],
            'is_featured' => ['sometimes', 'boolean'],
            'brand_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'store_id' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'product_type' => ['sometimes', 'string', 'in:physical,digital'],
            'specification_table_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'barcode' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tax_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'categories' => ['sometimes', 'array'],
            'categories.*' => ['integer', 'min:1'],
            'tags' => ['sometimes', 'array'],
            'tags.*' => ['string', 'max:255'],
            'product_collections' => ['sometimes', 'array'],
            'product_collections.*' => ['integer', 'min:1'],
            'product_labels' => ['sometimes', 'array'],
            'product_labels.*' => ['integer', 'min:1'],
            'attribute_sets' => ['sometimes', 'array'],
            'attribute_sets.*' => ['integer', 'min:1'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:255'],
            'confirm_large_change' => ['sometimes', 'boolean'],
            'dry_run' => ['sometimes', 'boolean'],
            'confirm_delete' => ['sometimes', 'boolean'],
        ];
    }
}
