<?php

namespace Botble\McpVendorApi\Http\Resources;

use Botble\Ecommerce\Models\OrderReturn;
use Botble\McpVendorApi\Support\SerializesValues;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A return request is serialized without the customer email and without any
 * payment or bank data. Only the fulfilment fields a vendor needs are exposed.
 *
 * @mixin OrderReturn
 */
class OrderReturnResource extends JsonResource
{
    use SerializesValues;

    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'code' => $this->code,
            'order_id' => $this->order_id !== null ? (int) $this->order_id : null,
            'order_code' => $this->order?->code,
            'return_status' => $this->enumValue($this->return_status),
            'order_status' => $this->enumValue($this->order_status),
            'reason' => $this->enumValue($this->reason),
            'customer_name' => $this->customer?->name,
            'items' => $this->items->map(fn ($item): array => [
                'product_id' => $item->product_id !== null ? (int) $item->product_id : null,
                'product_name' => $item->product_name,
                'qty' => (int) $item->qty,
                'price' => (float) $item->price,
            ])->values()->all(),
            'created_at' => $this->dateValue($this->created_at),
            'updated_at' => $this->dateValue($this->updated_at),
        ];
    }
}
