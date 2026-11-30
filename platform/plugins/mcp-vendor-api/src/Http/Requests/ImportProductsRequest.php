<?php

namespace Botble\McpVendorApi\Http\Requests;

class ImportProductsRequest extends McpVendorWriteRequest
{
    /**
     * The batch envelope only. Each row is validated on its own terms with
     * `rowRules()` inside the controller: an envelope rule over `products.*` would
     * reject the whole batch with a 422 on one bad cell, so the caller would never
     * see which row failed and the dry run could not report the rest.
     */
    public function rules(): array
    {
        return [
            'products' => ['required', 'array', 'min:1', 'max:200'],
            'products.*' => ['array'],
            'dry_run' => ['sometimes', 'boolean'],
            'confirm_write' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * One row's rules, mirroring SaveProductRequest for the columns this endpoint
     * accepts. `sometimes` lets a row omit a column on an update, but an explicit
     * null is rejected wherever the product endpoint rejects it, so an import can
     * never blank a stored price, quantity, sale mode, status or stock status.
     *
     * @return array<string, array<int, string>>
     */
    public static function rowRules(): array
    {
        return [
            'id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'sku' => ['sometimes', 'nullable', 'string', 'max:255'],
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'price' => ['sometimes', 'numeric', 'min:0'],
            'sale_price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'sale_type' => ['sometimes', 'integer', 'in:0,1'],
            'quantity' => ['sometimes', 'integer', 'min:0'],
            'status' => ['sometimes', 'string', 'in:published,draft,pending'],
            'stock_status' => ['sometimes', 'string', 'in:in_stock,out_of_stock,on_backorder'],
            'with_storehouse_management' => ['sometimes', 'boolean'],
            'barcode' => ['sometimes', 'nullable', 'string', 'max:255'],
            'weight' => ['sometimes', 'nullable', 'numeric', 'min:0'],
        ];
    }
}
