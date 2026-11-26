<?php

namespace Botble\McpVendorApi\Http\Resources;

use Botble\Ecommerce\Models\Product;
use Botble\McpVendorApi\Support\SerializesValues;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Product
 */
class VariationResource extends JsonResource
{
    use SerializesValues;

    public function toArray(Request $request): array
    {
        $variation = $this->resource->variationInfo ?? null;

        return [
            'id' => (int) $this->id,
            'variation_id' => $variation && $variation->id ? (int) $variation->id : null,
            'name' => (string) $this->name,
            'sku' => $this->sku,
            'price' => (float) $this->price,
            'sale_price' => $this->sale_price !== null ? (float) $this->sale_price : null,
            'quantity' => (int) $this->quantity,
            'stock_status' => $this->enumValue($this->stock_status),
            'with_storehouse_management' => (bool) $this->with_storehouse_management,
            'is_default' => $variation ? (bool) $variation->is_default : false,
            'image' => $this->image ?: null,
        ];
    }
}
