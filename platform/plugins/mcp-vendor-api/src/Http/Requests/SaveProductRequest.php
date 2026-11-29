<?php

namespace Botble\McpVendorApi\Http\Requests;

class SaveProductRequest extends McpVendorWriteRequest
{
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? ['required'] : ['sometimes'];
        $maxImages = (int) config('plugins.mcp-vendor-api.general.products.max_images', 20);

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
            'end_date' => ['sometimes', 'nullable', 'date', 'after_or_equal:start_date'],
            'quantity' => ['sometimes', 'integer', 'min:0'],
            'stock_status' => ['sometimes', 'string', 'in:in_stock,out_of_stock,on_backorder'],
            'with_storehouse_management' => ['sometimes', 'boolean'],
            'allow_checkout_when_out_of_stock' => ['sometimes', 'boolean'],
            'weight' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'length' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'wide' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'height' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'image' => ['sometimes', 'nullable', 'string', 'max:255'],
            'images' => ['sometimes', 'array', 'max:'.$maxImages],
            'images.*' => ['string', 'max:255'],
            'video_media' => ['sometimes', 'nullable', 'array', 'max:10'],
            'video_media.*' => ['string', 'max:2048'],
            'barcode' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tax_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'price_includes_tax' => ['sometimes', 'boolean'],
            'cost_per_item' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'minimum_order_quantity' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'maximum_order_quantity' => ['sometimes', 'nullable', 'integer', 'min:1', 'gte:minimum_order_quantity'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:255'],
            'confirm_delete' => ['sometimes', 'boolean'],
        ];
    }
}
