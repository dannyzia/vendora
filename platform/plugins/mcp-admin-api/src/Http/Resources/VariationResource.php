<?php

namespace Botble\McpAdminApi\Http\Resources;

use Botble\Ecommerce\Models\ProductVariation;
use Botble\McpAdminApi\Support\SerializesValues;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ProductVariation
 */
class VariationResource extends JsonResource
{
    use SerializesValues;

    public function toArray(Request $request): array
    {
        $product = $this->product;

        return [
            'id' => (int) $this->product_id,
            'variation_id' => (int) $this->id,
            'sku' => $product?->sku,
            'price' => $product ? (float) $product->price : null,
            'sale_price' => $product && $product->sale_price !== null ? (float) $product->sale_price : null,
            'quantity' => $product ? (int) $product->quantity : null,
            'stock_status' => $product ? $this->enumValue($product->stock_status) : null,
            'with_storehouse_management' => $product ? (bool) $product->with_storehouse_management : null,
            'is_default' => (bool) $this->is_default,
            'store_id' => $product && $product->store_id !== null ? (int) $product->store_id : null,
            'attributes' => $this->productAttributes->map(fn ($attribute) => [
                'id' => (int) $attribute->id,
                'title' => (string) $attribute->title,
                'slug' => $attribute->slug,
                'attribute_set_id' => (int) $attribute->attribute_set_id,
            ])->values()->all(),
        ];
    }
}
