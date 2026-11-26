<?php

namespace Botble\McpVendorApi\Http\Resources;

use Botble\Marketplace\Models\Revenue;
use Botble\McpVendorApi\Support\SerializesValues;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Revenue
 */
class RevenueResource extends JsonResource
{
    use SerializesValues;

    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'order_id' => $this->order_id !== null ? (int) $this->order_id : null,
            'order_code' => $this->order?->code,
            'sub_amount' => (float) $this->sub_amount,
            'fee' => (float) $this->fee,
            'amount' => (float) $this->amount,
            'current_balance' => (float) $this->current_balance,
            'currency' => $this->currency,
            'type' => $this->enumValue($this->type),
            'description' => $this->description,
            'created_at' => $this->dateValue($this->created_at),
        ];
    }
}
