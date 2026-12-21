<?php

namespace Botble\McpAdminApi\Http\Resources;

use Botble\Ecommerce\Models\Product;
use Botble\McpAdminApi\Support\CurrencyContext;
use Botble\McpAdminApi\Support\PlainText;
use Botble\McpAdminApi\Support\SerializesValues;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    use SerializesValues;

    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'name' => (string) $this->name,
            'sku' => $this->sku,
            'description' => PlainText::limit($this->description, 200),
            'status' => $this->enumValue($this->status),
            'price' => (float) $this->price,
            'sale_price' => $this->sale_price !== null ? (float) $this->sale_price : null,
            'sale_type' => (int) $this->sale_type,
            'start_date' => $this->dateValue($this->start_date),
            'end_date' => $this->dateValue($this->end_date),
            'quantity' => (int) $this->quantity,
            'stock_status' => $this->enumValue($this->stock_status),
            'with_storehouse_management' => (bool) $this->with_storehouse_management,
            'is_variation' => (bool) $this->is_variation,
            'store_id' => $this->store_id !== null ? (int) $this->store_id : null,
            'image' => $this->image ?: null,
            'currency' => CurrencyContext::current(),
            'created_at' => $this->dateValue($this->created_at),
            'updated_at' => $this->dateValue($this->updated_at),
        ];
    }
}
