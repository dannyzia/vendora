<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\ACL\Models\User;
use Botble\Ecommerce\Enums\OrderHistoryActionEnum;
use Botble\Ecommerce\Enums\ShippingCodStatusEnum;
use Botble\Ecommerce\Enums\ShippingStatusEnum;
use Botble\Ecommerce\Facades\OrderHelper;
use Botble\Ecommerce\Models\Order;
use Botble\Ecommerce\Models\Shipment;
use Botble\Ecommerce\Models\ShipmentHistory;
use Botble\Marketplace\Models\Vendor;
use Botble\McpVendorApi\Http\Controllers\Concerns\HandlesVendorWrite;
use Botble\McpVendorApi\Http\Requests\UpdateCodStatusRequest;
use Botble\McpVendorApi\Http\Requests\UpdateShipmentRequest;
use Botble\McpVendorApi\Support\VendorContext;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Throwable;

class OrderShipmentController extends Controller
{
    use HandlesVendorWrite;

    public function update(UpdateShipmentRequest $request, int $id)
    {
        $store = VendorContext::store($request);
        $order = $this->orderFor($store, $id);

        if (! $order) {
            return $this->errorResponse('order_not_found', sprintf('No order with id %d for your store.', $id), 404);
        }

        $data = $request->validated();
        $shipment = $this->findShipment($order);

        try {
            DB::transaction(function () use ($order, $shipment, $data, $request): void {
                $creating = $shipment === null;

                /** @var Shipment $model */
                $model = $shipment ?? new Shipment;

                $model->order_id = $order->getKey();
                $model->user_id = (int) VendorContext::vendor($request)->getKey();
                $model->fill($data);

                if (($data['status'] ?? null) === ShippingStatusEnum::DELIVERED && ! $model->date_shipped) {
                    $model->date_shipped = now();
                }

                $model->save();

                ShipmentHistory::query()->create([
                    'action' => $creating
                        ? OrderHistoryActionEnum::CREATE_SHIPMENT
                        : OrderHistoryActionEnum::UPDATE_SHIPPING_STATUS,
                    'description' => sprintf(
                        'Shipment %s by the vendor via the Vendor MCP API.',
                        $creating ? 'created' : 'updated'
                    ),
                    'shipment_id' => $model->getKey(),
                    'order_id' => $order->getKey(),
                    'user_id' => (int) VendorContext::vendor($request)->getKey(),
                    'user_type' => Vendor::class,
                ]);
            });
        } catch (Throwable $exception) {
            return $this->errorResponse('shipment_write_failed', 'The shipment could not be saved: '.$exception->getMessage(), 500);
        }

        return $this->dataResponse($this->snapshot($this->findShipment($order), $order));
    }

    /**
     * Record the cash-on-delivery outcome of a shipment. Marking it completed runs
     * OrderHelper::confirmPayment(), exactly like the vendor dashboard, so the order
     * payment and its balance entries are moved by Botble and not by this plugin.
     */
    public function updateCodStatus(UpdateCodStatusRequest $request, int $id)
    {
        $store = VendorContext::store($request);
        $order = $this->orderFor($store, $id);

        if (! $order) {
            return $this->errorResponse('order_not_found', sprintf('No order with id %d for your store.', $id), 404);
        }

        $shipment = $this->findShipment($order);

        if (! $shipment) {
            return $this->errorResponse(
                'shipment_not_found',
                'This order has no shipment yet. Create the shipment before recording cash on delivery.',
                404,
                ['order_id' => (int) $order->getKey()]
            );
        }

        $status = (string) $request->validated()['status'];

        try {
            DB::transaction(function () use ($shipment, $order, $status, $request): void {
                $shipment->cod_status = $status;
                $shipment->save();

                ShipmentHistory::query()->create([
                    'action' => 'update_cod_status',
                    'description' => sprintf('Cash on delivery marked %s by the vendor via the Vendor MCP API.', $status),
                    'shipment_id' => $shipment->getKey(),
                    'order_id' => $order->getKey(),
                    'user_id' => (int) VendorContext::vendor($request)->getKey(),
                    'user_type' => Vendor::class,
                ]);
            });
        } catch (Throwable $exception) {
            return $this->errorResponse('cod_status_write_failed', 'The cash-on-delivery status could not be saved: '.$exception->getMessage(), 500);
        }

        $paymentConfirmed = false;

        if ($status === ShippingCodStatusEnum::COMPLETED) {
            // OrderHelper::confirmPayment() types its second argument as an ACL User and
            // otherwise falls back to auth()->user(). Pass an id of 0 so neither the
            // payment nor its order history claims a person: a vendor key is a customer
            // id, and payments.user_id belongs to the paying customer, which the vendor
            // recording a settlement is not (ec_order_histories.user_id is NOT NULL, so
            // null is not an option). The vendor is already on the shipment history row
            // above, with its own user_type.
            $actor = new User;
            $actor->id = 0;

            $paymentConfirmed = OrderHelper::confirmPayment($order->refresh(), $actor);
        }

        return $this->dataResponse(array_merge($this->snapshot($shipment->refresh(), $order), [
            'cod_status' => $status,
            'payment_confirmed' => (bool) $paymentConfirmed,
        ]));
    }

    protected function findShipment(Order $order): ?Shipment
    {
        return Shipment::query()
            ->where('order_id', $order->getKey())
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(?Shipment $shipment, Order $order): array
    {
        if (! $shipment) {
            return [
                'order_id' => (int) $order->getKey(),
                'id' => null,
                'status' => null,
                'tracking_id' => null,
                'shipping_company_name' => null,
                'tracking_link' => null,
                'note' => null,
                'date_shipped' => null,
                'estimate_date_shipped' => null,
            ];
        }

        return [
            'order_id' => (int) $shipment->order_id,
            'id' => (int) $shipment->getKey(),
            'status' => $shipment->status?->getValue(),
            'tracking_id' => $shipment->tracking_id,
            'shipping_company_name' => $shipment->shipping_company_name,
            'tracking_link' => $shipment->tracking_link,
            'note' => $shipment->note,
            'date_shipped' => $shipment->date_shipped?->toIso8601String(),
            'estimate_date_shipped' => $shipment->estimate_date_shipped?->toIso8601String(),
        ];
    }
}
