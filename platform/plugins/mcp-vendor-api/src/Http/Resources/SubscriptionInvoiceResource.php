<?php

namespace Botble\McpVendorApi\Http\Resources;

use Botble\Marketplace\Models\VendorSubscriptionInvoice;
use Botble\McpVendorApi\Support\SerializesValues;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin VendorSubscriptionInvoice
 */
class SubscriptionInvoiceResource extends JsonResource
{
    use SerializesValues;

    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'code' => $this->code,
            'title' => $this->title,
            'description' => $this->description,
            'subscription_id' => $this->vendor_subscription_id !== null ? (int) $this->vendor_subscription_id : null,
            'sub_total' => (float) $this->sub_total,
            'tax_rate' => (float) $this->tax_rate,
            'tax_amount' => (float) $this->tax_amount,
            'amount' => (float) $this->amount,
            'currency' => $this->currency,
            'status' => $this->enumValue($this->status),
            'paid_at' => $this->dateValue($this->paid_at),
            'billing' => $this->billingAddress(),
            'created_at' => $this->dateValue($this->created_at),
        ];
    }
}
