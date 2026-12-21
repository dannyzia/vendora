<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Base\Events\UpdatedContentEvent;
use Botble\Base\Facades\EmailHandler;
use Botble\Ecommerce\Enums\OrderAddressTypeEnum;
use Botble\Ecommerce\Enums\OrderHistoryActionEnum;
use Botble\Ecommerce\Enums\OrderStatusEnum;
use Botble\Ecommerce\Facades\OrderHelper;
use Botble\Ecommerce\Models\Order;
use Botble\Ecommerce\Models\OrderAddress;
use Botble\Ecommerce\Models\OrderHistory;
use Botble\Marketplace\Models\Vendor;
use Botble\McpVendorApi\Http\Controllers\Concerns\HandlesVendorWrite;
use Botble\McpVendorApi\Http\Requests\CancelOrderRequest;
use Botble\McpVendorApi\Http\Requests\UpdateOrderAddressRequest;
use Botble\McpVendorApi\Http\Requests\UpdateOrderNotesRequest;
use Botble\McpVendorApi\Http\Resources\OrderDetailResource;
use Botble\McpVendorApi\Support\VendorContext;
use Botble\Payment\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Order actions a vendor performs after the order exists: confirm it, cancel it,
 * correct the shipping address and resend the confirmation email.
 *
 * Cancellation runs through OrderHelper::cancelOrder(), which is the method the
 * vendor dashboard and the admin panel already use: it cancels the payment,
 * restocks the products, releases the coupon and notifies the customer. Nothing
 * about money or stock is reimplemented here.
 */
class OrderLifecycleController extends Controller
{
    use HandlesVendorWrite;

    public function confirm(Request $request, int $id): JsonResponse
    {
        $store = VendorContext::store($request);
        $order = $this->orderFor($store, $id);

        if (! $order) {
            return $this->errorResponse('order_not_found', sprintf('No order with id %d for your store.', $id), 404);
        }

        if ($order->is_confirmed) {
            return $this->errorResponse(
                'order_already_confirmed',
                'This order is already confirmed.',
                422,
                ['order_id' => (int) $order->getKey()]
            );
        }

        $vendor = VendorContext::vendor($request);

        try {
            DB::transaction(function () use ($order, $vendor): void {
                if ($order->status == OrderStatusEnum::PENDING) {
                    $order->status = OrderStatusEnum::PROCESSING;
                }

                $order->is_confirmed = true;
                $order->save();

                OrderHistory::query()->create([
                    'action' => OrderHistoryActionEnum::CONFIRM_ORDER,
                    'description' => sprintf('Order confirmed by the vendor [%s] via the Vendor MCP API.', $vendor->name),
                    'order_id' => $order->getKey(),
                    'user_id' => (int) $vendor->getKey(),
                ]);

                // The vendor dashboard's postConfirm() zeroes the payment attribution
                // once the order is confirmed; follow it so both paths agree. The COD
                // path is where a vendor key is recorded, matching its dashboard twin.
                Payment::query()
                    ->where('order_id', $order->getKey())
                    ->update(['user_id' => 0]);
            });
        } catch (Throwable $exception) {
            return $this->errorResponse('order_confirm_failed', 'The order could not be confirmed: '.$exception->getMessage(), 500);
        }

        return $this->dataResponse(array_merge($this->snapshot($order), [
            'email_sent' => $this->sendConfirmationEmail($order),
        ]));
    }

    public function cancel(CancelOrderRequest $request, int $id): JsonResponse
    {
        $store = VendorContext::store($request);
        $order = $this->orderFor($store, $id);

        if (! $order) {
            return $this->errorResponse('order_not_found', sprintf('No order with id %d for your store.', $id), 404);
        }

        $data = $request->validated();

        if (! ($data['confirm_cancel'] ?? false)) {
            return $this->errorResponse(
                'cancel_confirmation_required',
                'Cancelling an order restocks its products and cancels a pending payment; a payment already completed is not refunded. Resend with confirm_cancel=true after a human approved the cancellation.',
                422,
                ['order_id' => (int) $order->getKey(), 'order_code' => $order->code]
            );
        }

        $order->loadMissing(['shipment', 'payment']);

        if (! $order->canBeCanceledByAdmin()) {
            return $this->errorResponse(
                'order_not_cancelable',
                'This order can no longer be cancelled: it is already cancelled, or it has been shipped or delivered.',
                422,
                ['order_id' => (int) $order->getKey(), 'status' => $order->status?->getValue()]
            );
        }

        $vendor = VendorContext::vendor($request);

        try {
            OrderHelper::cancelOrder($order, $data['reason'] ?? null, $data['reason_description'] ?? null);

            // cancelOrder() moves the stock and the payment but leaves the order history
            // to the caller, as the vendor dashboard does.
            OrderHistory::query()->create([
                'action' => OrderHistoryActionEnum::CANCEL_ORDER,
                'description' => sprintf('Order cancelled by the vendor [%s] via the Vendor MCP API.', $vendor->name),
                'order_id' => $order->getKey(),
                'user_id' => (int) $vendor->getKey(),
            ]);
        } catch (Throwable $exception) {
            return $this->errorResponse('order_cancel_failed', 'The order could not be cancelled: '.$exception->getMessage(), 500);
        }

        return $this->dataResponse($this->snapshot($order->refresh()));
    }

    /**
     * Mirror of the vendor panel's `POST vendor/orders/edit/{order}`: the edit
     * form's two note fields. Items and totals are not editable after the order
     * exists, and the panel's own UpdateOrderRequest accepts the same two fields.
     */
    public function updateNotes(UpdateOrderNotesRequest $request, int $id): JsonResponse
    {
        $store = VendorContext::store($request);
        $order = $this->orderFor($store, $id);

        if (! $order) {
            return $this->errorResponse('order_not_found', sprintf('No order with id %d for your store.', $id), 404);
        }

        $data = $request->validated();

        if ($data === []) {
            return $this->errorResponse(
                'nothing_to_update',
                'Provide description and/or private_notes.',
                422,
                ['order_id' => (int) $order->getKey()]
            );
        }

        $order->fill($data);

        try {
            $order->save();
        } catch (Throwable $exception) {
            return $this->errorResponse('order_note_write_failed', 'The order notes could not be saved: '.$exception->getMessage(), 500);
        }

        event(new UpdatedContentEvent(ORDER_MODULE_SCREEN_NAME, $request, $order));

        return $this->dataResponse([
            'order_id' => (int) $order->getKey(),
            'description' => $order->description,
            'private_notes' => $order->private_notes,
        ]);
    }

    public function resendConfirmation(Request $request, int $id): JsonResponse
    {
        $store = VendorContext::store($request);
        $order = $this->orderFor($store, $id);

        if (! $order) {
            return $this->errorResponse('order_not_found', sprintf('No order with id %d for your store.', $id), 404);
        }

        $sent = OrderHelper::sendOrderConfirmationEmail($order);

        return $this->dataResponse([
            'order_id' => (int) $order->getKey(),
            'email_sent' => $sent,
            'message' => $sent
                ? 'The order confirmation email was sent again.'
                : 'The confirmation email was not sent: the order confirmation template is disabled or the order has no customer email.',
        ]);
    }

    public function updateAddress(UpdateOrderAddressRequest $request, int $id): JsonResponse
    {
        $store = VendorContext::store($request);
        $order = $this->orderFor($store, $id);

        if (! $order) {
            return $this->errorResponse('order_not_found', sprintf('No order with id %d for your store.', $id), 404);
        }

        if ($order->status == OrderStatusEnum::CANCELED) {
            return $this->errorResponse(
                'order_not_editable',
                'The shipping address of a cancelled order cannot be changed.',
                422,
                ['order_id' => (int) $order->getKey()]
            );
        }

        $address = OrderAddress::query()
            ->where('order_id', $order->getKey())
            ->where('type', OrderAddressTypeEnum::SHIPPING)
            ->first();

        if (! $address) {
            $address = new OrderAddress;
            $address->order_id = $order->getKey();
            $address->type = OrderAddressTypeEnum::SHIPPING;
        }

        $address->fill($request->validated());

        try {
            $address->save();
        } catch (Throwable $exception) {
            return $this->errorResponse('order_address_write_failed', 'The shipping address could not be saved: '.$exception->getMessage(), 500);
        }

        return $this->dataResponse([
            'order_id' => (int) $order->getKey(),
            'shipping_address' => [
                'name' => $address->name,
                'phone' => $address->phone,
                'country' => $address->country,
                'state' => $address->state,
                'city' => $address->city,
                'address' => $address->address,
                'zip_code' => $address->zip_code,
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(Order $order): array
    {
        $order->load(['products', 'shippingAddress', 'shipment', 'payment']);

        return (new OrderDetailResource($order))->resolve(request());
    }

    /**
     * The vendor dashboard sends `order_confirm` when a vendor confirms an order.
     * A missing template or recipient must not undo the confirmation, so the
     * outcome is reported instead of raised.
     */
    protected function sendConfirmationEmail(Order $order): bool
    {
        try {
            $mailer = EmailHandler::setModule(ECOMMERCE_MODULE_SCREEN_NAME);

            if (! $mailer->templateEnabled('order_confirm')) {
                return false;
            }

            $recipient = $order->user?->email ?: $order->shippingAddress?->email;

            if (! $recipient) {
                return false;
            }

            OrderHelper::setEmailVariables($order);

            return (bool) $mailer->sendUsingTemplate('order_confirm', $recipient);
        } catch (Throwable) {
            return false;
        }
    }
}
