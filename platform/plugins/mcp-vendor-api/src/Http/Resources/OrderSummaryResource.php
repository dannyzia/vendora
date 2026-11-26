<?php

namespace Botble\McpVendorApi\Http\Resources;

use Botble\Ecommerce\Models\Order;
use Botble\McpVendorApi\Support\SerializesValues;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Order
 */
class OrderSummaryResource extends JsonResource
{
    use SerializesValues;

    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'code' => $this->code,
            'status' => $this->enumValue($this->status),
            'amount' => (float) $this->amount,
            'payment_status' => $this->payment?->status ? $this->enumValue($this->payment->status) : null,
            'is_confirmed' => (bool) $this->is_confirmed,
            'is_finished' => (bool) $this->is_finished,
            'items_count' => isset($this->products_count) ? (int) $this->products_count : null,
            'store_id' => $this->store_id !== null ? (int) $this->store_id : null,
            'created_at' => $this->dateValue($this->created_at),
        ];
    }
}
