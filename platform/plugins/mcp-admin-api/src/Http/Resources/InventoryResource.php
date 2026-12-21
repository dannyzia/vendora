<?php

namespace Botble\McpAdminApi\Http\Resources;

use Botble\Ecommerce\Models\Product;
use Botble\McpAdminApi\Support\SerializesValues;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Product
 */
class InventoryResource extends JsonResource
{
    use SerializesValues;

    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'name' => (string) $this->name,
            'sku' => $this->sku,
            'quantity' => (int) $this->quantity,
            'stock_status' => $this->enumValue($this->stock_status),
            'with_storehouse_management' => (bool) $this->with_storehouse_management,
            'is_variation' => (bool) $this->is_variation,
            'store_id' => $this->store_id !== null ? (int) $this->store_id : null,
            'updated_at' => $this->dateValue($this->updated_at),
        ];
    }
}
