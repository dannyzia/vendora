<?php

namespace Botble\McpVendorApi\Http\Requests;

use Botble\Support\Http\Requests\Request;

/**
 * A keyed map of variation id to the fields to write, which is the shape the
 * dashboard's own bulk save uses.
 */
class UpdateProductVersionsRequest extends Request
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'versions' => ['required', 'array', 'min:1'],
            'versions.*' => ['required', 'array'],
            'versions.*.price' => ['nullable', 'numeric', 'min:0'],
            'versions.*.sale_price' => ['nullable', 'numeric', 'min:0'],
            'versions.*.sale_type' => ['nullable', 'integer', 'in:0,1'],
            'versions.*.start_date' => ['nullable', 'date'],
            'versions.*.end_date' => ['nullable', 'date'],
            'versions.*.sku' => ['nullable', 'string', 'max:150'],
            'versions.*.barcode' => ['nullable', 'string', 'max:150'],
            'versions.*.quantity' => ['nullable', 'integer', 'min:0'],
            'versions.*.stock_status' => ['nullable', 'string', 'in:in_stock,out_of_stock,on_backorder'],
            'versions.*.with_storehouse_management' => ['nullable', 'boolean'],
            'versions.*.weight' => ['nullable', 'numeric', 'min:0'],
            'versions.*.length' => ['nullable', 'numeric', 'min:0'],
            'versions.*.wide' => ['nullable', 'numeric', 'min:0'],
            'versions.*.height' => ['nullable', 'numeric', 'min:0'],
            'versions.*.images' => ['nullable', 'array'],
            'versions.*.images.*' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Only the fields a variation version owns. Anything else a caller sends is
     * dropped rather than written onto the variation's product row.
     *
     * @return array<int, int, array<string, mixed>>
     */
    public function versions(): array
    {
        $allowed = [
            'price', 'sale_price', 'sale_type', 'start_date', 'end_date', 'sku', 'barcode',
            'quantity', 'stock_status', 'with_storehouse_management', 'weight', 'length',
            'wide', 'height', 'images',
        ];

        $versions = [];

        foreach ((array) $this->input('versions', []) as $id => $fields) {
            if (! is_numeric($id) || ! is_array($fields)) {
                continue;
            }

            $versions[(int) $id] = array_intersect_key($fields, array_flip($allowed));
        }

        return $versions;
    }
}
