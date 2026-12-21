<?php

namespace Botble\McpAdminApi\Http\Resources;

use Botble\Ecommerce\Models\Order;
use Botble\McpAdminApi\Support\CurrencyContext;
use Botble\McpAdminApi\Support\SerializesValues;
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
        $customer = $this->user;

        return [
            'id' => (int) $this->id,
            'code' => $this->code,
            'status' => $this->enumValue($this->status),
            'amount' => (float) $this->amount,
            'payment_status' => $this->payment?->status ? $this->enumValue($this->payment->status) : null,
            'store_id' => $this->store_id !== null ? (int) $this->store_id : null,
            'items_count' => isset($this->products_count) ? (int) $this->products_count : null,
            'customer' => [
                'id' => $customer && $customer->id ? (int) $customer->id : null,
                'name' => $customer && $customer->id ? (string) $customer->name : null,
                'email' => $customer && $customer->id ? $customer->email : null,
            ],
            'currency' => CurrencyContext::current(),
            'created_at' => $this->dateValue($this->created_at),
        ];
    }
}
