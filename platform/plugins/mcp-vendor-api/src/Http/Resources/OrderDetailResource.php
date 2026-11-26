<?php

namespace Botble\McpVendorApi\Http\Resources;

use Botble\Ecommerce\Models\Order;
use Botble\McpVendorApi\Support\SerializesValues;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Customer contact data is limited to what a vendor needs to fulfil the order:
 * a shipping name, phone and address. Email and payment details are excluded.
 *
 * @mixin Order
 */
class OrderDetailResource extends JsonResource
{
    use SerializesValues;

    public function toArray(Request $request): array
    {
        $address = $this->shippingAddress;
        $shipment = $this->shipment;

        return array_merge((new OrderSummaryResource($this->resource))->toArray($request), [
            'sub_total' => (float) $this->sub_total,
            'tax_amount' => (float) $this->tax_amount,
            'shipping_amount' => (float) $this->shipping_amount,
            'discount_amount' => (float) $this->discount_amount,
            'items' => $this->products->map(fn ($item): array => [
                'product_id' => $item->product_id !== null ? (int) $item->product_id : null,
                'product_name' => $item->product_name,
                'qty' => (int) $item->qty,
                'price' => (float) $item->price,
            ])->values()->all(),
            'shipping_address' => $address && $address->id ? [
                'name' => $address->name,
                'phone' => $address->phone,
                'country' => $address->country,
                'state' => $address->state,
                'city' => $address->city,
                'address' => $address->address,
                'zip_code' => $address->zip_code,
            ] : null,
            'shipment' => $shipment && $shipment->id ? [
                'id' => (int) $shipment->id,
                'status' => $this->enumValue($shipment->status),
                'tracking_id' => $shipment->tracking_id,
                'shipping_company_name' => $shipment->shipping_company_name,
                'tracking_link' => $shipment->tracking_link,
                'note' => $shipment->note,
                'date_shipped' => $this->dateValue($shipment->date_shipped),
                'estimate_date_shipped' => $this->dateValue($shipment->estimate_date_shipped),
            ] : null,
            'created_at' => $this->dateValue($this->created_at),
        ]);
    }
}
