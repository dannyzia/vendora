<?php

namespace Botble\McpAdminApi\Http\Resources;

use Botble\Ecommerce\Models\Invoice;
use Botble\McpAdminApi\Support\SerializesValues;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Invoice
 */
class InvoiceResource extends JsonResource
{
    use SerializesValues;

    public function toArray(Request $request): array
    {
        $payload = [
            'id' => (int) $this->id,
            'code' => $this->code,
            'status' => $this->status?->getValue(),
            'amount' => $this->amount !== null ? (float) $this->amount : null,
            'sub_total' => $this->sub_total !== null ? (float) $this->sub_total : null,
            'tax_amount' => (float) ($this->tax_amount ?? 0),
            'shipping_amount' => (float) ($this->shipping_amount ?? 0),
            'discount_amount' => (float) ($this->discount_amount ?? 0),
            'customer_name' => $this->customer_name,
            'customer_email' => $this->customer_email,
            'reference_type' => $this->reference_type,
            'reference_id' => $this->reference_id !== null ? (int) $this->reference_id : null,
            'payment_id' => $this->payment_id !== null ? (int) $this->payment_id : null,
            'paid_at' => $this->dateValue($this->paid_at),
            'created_at' => $this->dateValue($this->created_at),
        ];

        if (array_key_exists('items_count', $this->resource->getAttributes())) {
            $payload['items_count'] = (int) $this->resource->getAttributes()['items_count'];
        }

        if ($this->relationLoaded('items')) {
            $payload['items'] = $this->items->map(fn ($item): array => [
                'id' => (int) $item->id,
                'name' => $item->name,
                'qty' => (int) $item->qty,
                'price' => (float) ($item->price ?? 0),
                'sub_total' => (float) ($item->sub_total ?? 0),
                'tax_amount' => (float) ($item->tax_amount ?? 0),
                'discount_amount' => (float) ($item->discount_amount ?? 0),
                'amount' => (float) ($item->amount ?? 0),
                'reference_id' => $item->reference_id !== null ? (int) $item->reference_id : null,
            ])->all();
        }

        return $payload;
    }
}
