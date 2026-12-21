<?php

namespace Botble\McpAdminApi\Http\Resources;

use Botble\Ecommerce\Models\Order;
use Botble\McpAdminApi\Support\CurrencyContext;
use Botble\McpAdminApi\Support\PlainText;
use Botble\McpAdminApi\Support\SerializesValues;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Order
 */
class OrderDetailResource extends JsonResource
{
    use SerializesValues;

    public function toArray(Request $request): array
    {
        $customer = $this->user;
        $address = $this->shippingAddress;
        $shipment = $this->shipment;
        $payment = $this->payment;
        $store = $this->relationLoaded('store') ? $this->store : null;

        return [
            'id' => (int) $this->id,
            'code' => $this->code,
            'status' => $this->enumValue($this->status),
            'is_confirmed' => (bool) $this->is_confirmed,
            'is_finished' => (bool) $this->is_finished,
            'amount' => (float) $this->amount,
            'sub_total' => (float) $this->sub_total,
            'tax_amount' => (float) $this->tax_amount,
            'shipping_amount' => (float) $this->shipping_amount,
            'discount_amount' => (float) $this->discount_amount,
            'coupon_code' => $this->coupon_code,
            'store_id' => $this->store_id !== null ? (int) $this->store_id : null,
            'customer' => [
                'id' => $customer && $customer->id ? (int) $customer->id : null,
                'name' => $customer && $customer->id ? (string) $customer->name : null,
                'email' => $customer && $customer->id ? $customer->email : null,
                'phone' => $customer && $customer->id ? $customer->phone : null,
            ],
            'items' => $this->products->map(fn ($item) => [
                'id' => (int) $item->id,
                'product_id' => $item->product_id !== null ? (int) $item->product_id : null,
                'product_name' => $item->product_name,
                'qty' => (int) $item->qty,
                'price' => (float) $item->price,
                'total' => (float) $item->price * (int) $item->qty,
            ])->values()->all(),
            'shipping_address' => [
                'name' => $address->name,
                'email' => $address->email,
                'phone' => $address->phone,
                'address' => $address->address,
                'city' => $address->city,
                'state' => $address->state,
                'country' => $address->country,
                'zip_code' => $address->zip_code,
            ],
            'shipment' => $shipment && $shipment->id ? [
                'id' => (int) $shipment->id,
                'status' => $this->enumValue($shipment->status),
                'tracking_id' => $shipment->tracking_id,
                'shipping_company_name' => $shipment->shipping_company_name,
                'tracking_link' => $shipment->tracking_link,
                'date_shipped' => $this->dateValue($shipment->date_shipped),
            ] : null,
            'payment' => $payment && $payment->id ? [
                'id' => (int) $payment->id,
                'status' => $this->enumValue($payment->status),
                'amount' => (float) $payment->amount,
                'refunded_amount' => (float) $payment->refunded_amount,
                'currency' => $payment->currency,
                'payment_channel' => $payment->payment_channel ? $this->enumValue($payment->payment_channel) : null,
                'created_at' => $this->dateValue($payment->created_at),
            ] : null,
            'store' => $store ? [
                'id' => (int) $store->id,
                'name' => (string) $store->name,
                'email' => $store->email,
                'phone' => $store->phone,
                'status' => $this->enumValue($store->status),
            ] : null,
            // Customer-supplied text is untrusted. It is exposed only here, as plain text.
            'untrusted_customer_note' => PlainText::limit(
                $this->description,
                (int) config('plugins.mcp-admin-api.general.untrusted_note_max_length', 500)
            ),
            'currency' => CurrencyContext::current(),
            'created_at' => $this->dateValue($this->created_at),
            'completed_at' => $this->dateValue($this->completed_at),
        ];
    }
}
