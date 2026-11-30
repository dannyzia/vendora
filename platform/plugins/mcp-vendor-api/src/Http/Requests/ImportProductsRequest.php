<?php

namespace Botble\McpVendorApi\Http\Requests;

class ImportProductsRequest extends McpVendorWriteRequest
{
    /**
     * A row is validated on its own terms: `name` is only mandatory when the row
     * creates a product, and that depends on whether it matches an existing one, so
     * the controller enforces it after the lookup. Everything here is the shape and
     * the type of a column.
     */
    public function rules(): array
    {
        return [
            'products' => ['required', 'array', 'min:1', 'max:200'],
            'products.*.id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'products.*.sku' => ['sometimes', 'nullable', 'string', 'max:255'],
            'products.*.name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'products.*.description' => ['sometimes', 'nullable', 'string'],
            'products.*.price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'products.*.sale_price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'products.*.sale_type' => ['sometimes', 'nullable', 'integer', 'in:0,1'],
            'products.*.quantity' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'products.*.status' => ['sometimes', 'nullable', 'string', 'in:published,draft,pending'],
            'products.*.stock_status' => ['sometimes', 'nullable', 'string', 'in:in_stock,out_of_stock,on_backorder'],
            'products.*.with_storehouse_management' => ['sometimes', 'boolean'],
            'products.*.barcode' => ['sometimes', 'nullable', 'string', 'max:255'],
            'products.*.weight' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'dry_run' => ['sometimes', 'boolean'],
            'confirm_write' => ['sometimes', 'boolean'],
        ];
    }
}
