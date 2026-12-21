<?php
namespace Ashikul\MultiCourier\Services;
use Ashikul\MultiCourier\Models\Shipment;
use Ashikul\MultiCourier\Support\Phone;
use Botble\Ecommerce\Models\Order;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use RuntimeException;
class CourierManager {
    public function __construct(private SteadfastService $steadfast, private PathaoService $pathao, private CarrybeeService $carrybee, private GenericCourierService $generic) {}
    public function send(Order $order, string $courier, array $overrides=[]): Shipment {
        $existing = Shipment::where('order_id',$order->getKey())->where('courier',$courier)->first();
        if ($existing?->consignment_id) throw new RuntimeException('This order has already been sent to '.ucfirst($courier).'.');
        $shipping = $order->shippingAddress;
        $phone = Phone::normalize($overrides['phone'] ?? $shipping?->phone ?? $order->user?->phone);
        if (!Phone::validBd($phone)) throw new RuntimeException('Customer phone number is invalid.');

        $address = trim((string)($overrides['address'] ?? collect([
            $shipping?->address,
            $shipping?->city,
            $shipping?->state,
            data_get($shipping, 'zip_code'),
            data_get($shipping, 'country_name') ?: $shipping?->country,
        ])->filter()->unique()->implode(', ')));
        if (!$address) throw new RuntimeException('Shipping address is missing.');

        $rawInvoice = (string) ($order->code ?: $order->getKey());
        $invoice = preg_replace('/[^A-Za-z0-9_-]+/', '-', $rawInvoice) ?: (string) $order->getKey();
        $invoice = trim($invoice, '-_');
        if ($invoice === '') $invoice = 'ORDER-' . $order->getKey();
        $invoice = mb_substr($invoice, 0, 100);

        $items = $order->products;
        $quantity = max(1, (int) ($overrides['quantity'] ?? $items->sum(fn ($item) => (int) (data_get($item, 'qty') ?: data_get($item, 'quantity') ?: 1))));
        $description = trim((string) ($overrides['description'] ?? $items->map(function ($item): string {
            $name = (string) (data_get($item, 'product_name') ?: data_get($item, 'name') ?: data_get($item, 'product.name') ?: 'Product');
            $qty = max(1, (int) (data_get($item, 'qty') ?: data_get($item, 'quantity') ?: 1));
            return $name . ' x' . $qty;
        })->filter()->implode(', ')));
        if ($description === '') $description = 'Ecommerce order';
        $description = mb_substr($description, 0, 500);

        // Botble Ecommerce stores product weights in the configured catalog unit.
        // Most Bangladesh stores use grams (the order page also displays Weight (g)).
        // Convert the calculated product weight to kilograms before sending it to courier APIs.
        $calculatedProductWeight = (float) $items->sum(function ($item): float {
            $qty = max(1, (int) (data_get($item, 'qty') ?: data_get($item, 'quantity') ?: 1));
            $itemWeight = (float) (data_get($item, 'weight') ?: data_get($item, 'product.weight') ?: 0);

            return max(0, $itemWeight) * $qty;
        });

        if (array_key_exists('weight', $overrides) && $overrides['weight'] !== null && $overrides['weight'] !== '') {
            // Manual override is always entered in kilograms.
            $weight = (float) $overrides['weight'];
        } elseif ($calculatedProductWeight > 0) {
            $catalogUnit = (string) setting('multi_courier_product_weight_unit', 'g');
            $weight = $catalogUnit === 'kg' ? $calculatedProductWeight : $calculatedProductWeight / 1000;
        } else {
            // The default parcel weight field is already expressed in kilograms.
            $weight = (float) setting('multi_courier_default_weight', 0.5);
        }

        $weight = round($weight, 3);
        if ($weight < 0.001) {
            $weight = max(0.001, (float) setting('multi_courier_default_weight', 0.5));
        }
        if ($weight > 200) {
            throw new RuntimeException('Calculated parcel weight is ' . $weight . ' kg. Courier APIs accept a maximum of 200 kg. Check the product weight unit or use a manual weight.');
        }

        $note = trim((string) ($overrides['note'] ?? data_get($order, 'description') ?? data_get($order, 'note') ?? ''));
        if ($note === '') $note = 'Order #' . ($order->code ?: $order->getKey());

        $data = [
            'invoice' => $invoice,
            'name' => trim((string) ($overrides['name'] ?? $shipping?->name ?? $order->user?->name ?? 'Customer')),
            'phone' => $phone,
            'address' => $address,
            'cod_amount' => (float) ($overrides['cod_amount'] ?? $order->amount),
            'note' => mb_substr($note, 0, 1000),
            'quantity' => $quantity,
            'weight' => $weight,
            'description' => $description,
        ];
        $shipment = Shipment::updateOrCreate(['order_id'=>$order->getKey(),'courier'=>$courier],['merchant_order_id'=>$data['invoice'],'cod_amount'=>$data['cod_amount'],'request_payload'=>$data,'status'=>'sending','last_error'=>null]);
        try {
            $result = match ($courier) {
                'steadfast' => $this->steadfast->create($data),
                'pathao' => $this->pathao->create($data),
                'carrybee' => $this->carrybee->create($data),
                'paperfly', 'redx' => $this->generic->create($courier, $data),
                default => throw new RuntimeException('Unsupported courier.'),
            };
            $r=$result['response'];
            $consignment=(string)($this->first($r,['consignment.consignment_id','data.order.consignment_id','data.consignment_id','data.consignment_id','consignment_id','data.consignmentId','consignment_id']) ?: '');
            if ($consignment === '') throw new RuntimeException(ucfirst($courier).' API did not return a consignment ID. The order was not marked as sent.');
            $tracking=(string)($this->first($r,['consignment.tracking_code','data.tracking_code','tracking_code','data.tracking_id','data.tracking_number','tracking_number']) ?: $consignment);
            $trackingUrl=(string)($this->first($r,['consignment.tracking_url','data.tracking_url','tracking_url','data.tracking_link','tracking_link','data.url']) ?: '');
            if ($trackingUrl === '') {
                if ($courier === 'carrybee') {
                    // Carrybee's official public tracking entry point.
                    $trackingUrl = 'https://carrybee.com/track';
                } else {
                    $pattern = trim((string) setting('multi_courier_' . $courier . '_tracking_url_pattern', ''));
                    if ($pattern !== '') {
                        $trackingUrl = str_replace(['{tracking_code}', '{consignment_id}', '{id}'], [rawurlencode($tracking), rawurlencode($consignment), rawurlencode($consignment)], $pattern);
                    }
                }
            }
            if ($trackingUrl !== '' && ! preg_match('~^https?://~i', $trackingUrl)) {
                $trackingUrl = '';
            }
            $status=(string)($this->first($r,['consignment.status','data.order_status','data.status','status']) ?: 'submitted');
            $shipment->update(['request_payload'=>$result['payload'],'response_payload'=>$r,'consignment_id'=>$consignment ?: null,'tracking_code'=>$tracking ?: null,'tracking_url'=>$trackingUrl ?: null,'status'=>$status,'sent_at'=>now(),'last_synced_at'=>now()]);
            return $shipment->fresh();
        } catch (\Throwable $e) { $shipment->update(['status'=>'failed','last_error'=>$e->getMessage()]); throw $e; }
    }
    public function sync(Shipment $shipment): Shipment {
        if (!$shipment->consignment_id) throw new RuntimeException('Consignment ID is missing.');
        $r = match ($shipment->courier) {
            'steadfast' => $this->steadfast->status($shipment->consignment_id),
            'pathao' => $this->pathao->status($shipment->consignment_id),
            'carrybee' => $this->carrybee->status($shipment->consignment_id),
            'paperfly', 'redx' => $this->generic->status($shipment->courier, $shipment->consignment_id),
            default => throw new RuntimeException('Unsupported courier.'),
        };
        $status=(string)($this->first($r,[
            'delivery_status',
            'data.transfer_status',
            'data.order_status',
            'data.delivery_status',
            'data.status',
            'order_status',
            'consignment.status',
            'status',
        ]) ?: $shipment->status);

        $shipment->update([
            'status' => $status,
            'response_payload' => $r,
            'last_synced_at' => now(),
            'last_error' => null,
        ]);

        $this->syncOrderStatus($shipment->fresh(), $status);

        return $shipment->fresh();
    }

    private function syncOrderStatus(Shipment $shipment, string $courierStatus): void
    {
        if (! filter_var(setting('multi_courier_sync_order_status', true), FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        $normalized = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '_', $courierStatus), '_'));
        $target = null;

        if (str_contains($normalized, 'deliver') && ! str_contains($normalized, 'failed')) {
            $target = (string) setting('multi_courier_status_map_delivered', 'completed');
        } elseif (str_contains($normalized, 'return')) {
            $target = (string) setting('multi_courier_status_map_returned', 'returned');
        } elseif (str_contains($normalized, 'cancel') || str_contains($normalized, 'failed') || str_contains($normalized, 'lost')) {
            $target = (string) setting('multi_courier_status_map_cancelled', 'canceled');
        } elseif (
            str_contains($normalized, 'pickup') ||
            str_contains($normalized, 'picked') ||
            str_contains($normalized, 'hub') ||
            str_contains($normalized, 'transit') ||
            str_contains($normalized, 'dispatch') ||
            str_contains($normalized, 'out_for_delivery') ||
            str_contains($normalized, 'processing')
        ) {
            $target = (string) setting('multi_courier_status_map_in_transit', 'processing');
        } elseif (str_contains($normalized, 'pending') || str_contains($normalized, 'submitted') || str_contains($normalized, 'created')) {
            $target = (string) setting('multi_courier_status_map_pending', 'pending');
        }

        $target = trim((string) $target);
        if ($target === '') {
            return;
        }

        $order = Order::query()->find($shipment->order_id);
        if (! $order || (string) $order->status === $target) {
            return;
        }

        try {
            $order->status = $target;
            if (method_exists($order, 'saveQuietly')) {
                $order->saveQuietly();
            } else {
                $order->save();
            }
        } catch (\Throwable $e) {
            Log::warning('Multi Courier could not map courier status to Botble order status.', [
                'order_id' => $shipment->order_id,
                'courier_status' => $courierStatus,
                'target_status' => $target,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function first(array $data,array $keys):mixed{foreach($keys as $k){$v=Arr::get($data,$k);if($v!==null&&$v!=='')return $v;}return null;}
}
