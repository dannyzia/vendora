<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\Ecommerce\Enums\OrderHistoryActionEnum;
use Botble\Ecommerce\Enums\OrderStatusEnum;
use Botble\Ecommerce\Facades\OrderHelper;
use Botble\Ecommerce\Models\Order;
use Botble\Ecommerce\Models\OrderHistory;
use Botble\Ecommerce\Models\OrderProduct;
use Botble\Ecommerce\Models\Product;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Requests\RefundOrderRequest;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Botble\Payment\Enums\PaymentStatusEnum;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The two order actions that move money: confirming a payment and refunding one.
 *
 * Confirm mirrors OrderController::postConfirmPayment; refund mirrors the local
 * half of OrderController::postRefund. The online half is deliberately not
 * reproduced: when the gateway supports an online refund the panel hands the
 * operator a redirect flow against the live payment provider, so this API refuses
 * with 422 online_refund_required instead of charging or crediting a gateway from
 * an agent call. Neither action fires the ecommerce refund filters
 * (ACTION_BEFORE_POST_ORDER_REFUND_ECOMMERCE / ACTION_AFTER_POST_ORDER_REFUNDED_ECOMMERCE),
 * so hooks another plugin registered on those filters do not run.
 */
class OrderPaymentController extends Controller
{
    use HandlesAdminWrite;

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    public function confirm(Request $request, string|int $id): JsonResponse
    {
        $id = (int) $id;

        if ($denied = $this->denyMissingPermission($request, 'orders.edit', 'order', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'order', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $order = Order::query()->with('payment')->find($id);

        if (! $order instanceof Order) {
            return $this->reject($request, 'order', $id, 'order_not_found', sprintf('No order with id %d.', $id), 404, [], $key);
        }

        $before = $this->snapshot($order);
        $after = $before;
        // The model casts status to an enum object, so it is compared by value here.
        $after['status'] = $before['status'] === OrderStatusEnum::PENDING ? OrderStatusEnum::PROCESSING : $before['status'];
        $after['payment_status'] = PaymentStatusEnum::COMPLETED;

        $dryRun = $request->boolean('dry_run', true);

        if ($dryRun) {
            $this->auditSuccess($request, 'order', $id, $key, true, $before, $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        if (! $request->boolean('confirm_financial_action', false)) {
            return $this->reject(
                $request,
                'order',
                $id,
                'financial_confirmation_required',
                'Confirming a payment marks it completed and notifies the buyer. Re-run with dry_run=false and confirm_financial_action=true after a human approved it.',
                422,
                ['payment_amount' => $before['payment_amount']],
                $key
            );
        }

        try {
            [$applied] = DB::transaction(function () use ($order): array {
                if ($order->status?->getValue() === OrderStatusEnum::PENDING) {
                    $order->status = OrderStatusEnum::PROCESSING;
                }

                $order->save();
                $order->load('payment');

                // The same helper the panel calls: completes the payment, writes the
                // CONFIRM_PAYMENT history row, fires OrderPaymentConfirmedEvent and
                // sends the confirmation email. It returns false when the payment
                // plugin is not active or the order has no payment row.
                $applied = OrderHelper::confirmPayment($order, Auth::user());

                return [$applied];
            });
        } catch (Throwable $exception) {
            return $this->reject($request, 'order', $id, 'order_payment_confirmation_failed', $exception->getMessage(), 500, [], $key);
        }

        $state = $this->snapshot($order->refresh());
        $this->auditSuccess($request, 'order', $id, $key, false, $before, $state);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $state,
            'data' => $state,
            'payment_confirmed_by_helper' => (bool) $applied,
            'note' => $applied
                ? 'The payment plugin completed the payment.'
                : 'The order status was advanced but the payment plugin did not run (it is inactive, or the order has no payment row).',
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function refund(RefundOrderRequest $request, string|int $id): JsonResponse
    {
        $id = (int) $id;

        if ($denied = $this->denyMissingPermission($request, 'orders.edit', 'order', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'order_refund', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $order = Order::query()->with(['payment', 'products'])->find($id);

        if (! $order instanceof Order) {
            return $this->reject($request, 'order_refund', $id, 'order_not_found', sprintf('No order with id %d.', $id), 404, [], $key);
        }

        // Order::payment() returns an empty model when the payment plugin is off,
        // so both the plugin and a real payment row are required before any of the
        // numbers below mean anything.
        $payment = is_plugin_active('payment') ? $order->payment : null;

        if (! $payment || ! $payment->getKey()) {
            return $this->reject(
                $request,
                'order_refund',
                $id,
                'cannot_found_payment_for_this_order',
                'This order has no payment row (or the payment plugin is inactive), so there is nothing to refund against.',
                422,
                ['payment_plugin_active' => is_plugin_active('payment')],
                $key
            );
        }

        $validated = $request->validated();
        $amount = (float) $validated['refund_amount'];
        $refundable = (float) $payment->amount - (float) $payment->refunded_amount;

        if ($amount > $refundable + 0.0001) {
            return $this->reject(
                $request,
                'order_refund',
                $id,
                'refund_amount_invalid',
                sprintf('The refund is above the refundable amount of %s.', number_format($refundable, 2, '.', '')),
                422,
                ['refundable_amount' => $refundable],
                $key
            );
        }

        /** @var array<int, int> $quantities */
        $quantities = [];

        foreach ((array) ($validated['products'] ?? []) as $productId => $quantity) {
            $productId = (int) $productId;
            $quantity = (int) $quantity;

            if ($quantity <= 0) {
                continue;
            }

            $orderProduct = OrderProduct::query()
                ->where('product_id', $productId)
                ->where('order_id', $order->getKey())
                ->first();

            if (! $orderProduct) {
                return $this->reject(
                    $request,
                    'order_refund',
                    $id,
                    'product_not_in_order',
                    sprintf('Product %d is not on this order.', $productId),
                    422,
                    [],
                    $key
                );
            }

            $remaining = (int) $orderProduct->qty - (int) $orderProduct->restock_quantity;

            if ($quantity > $remaining) {
                return $this->reject(
                    $request,
                    'order_refund',
                    $id,
                    'number_of_products_invalid',
                    sprintf('Product %d has only %d unit(s) left to restock.', $productId, $remaining),
                    422,
                    ['product_id' => $productId, 'remaining' => $remaining],
                    $key
                );
            }

            $quantities[$productId] = $quantity;
        }

        // The panel charges or credits the live gateway through the gateway's own
        // redirect flow. That is a provider call with an interactive step, so the
        // API refuses and sends the operator to the panel instead. When the answer
        // cannot be worked out the API refuses too, rather than taking the local
        // path against a gateway that may have already moved the money.
        try {
            $onlineRefund = function_exists('get_payment_is_support_refund_online')
                && get_payment_is_support_refund_online($payment);
        } catch (Throwable) {
            return $this->reject(
                $request,
                'order_refund',
                $id,
                'online_refund_check_failed',
                'The gateway refund support could not be determined, so nothing was refunded. Use the admin panel.',
                422,
                [],
                $key
            );
        }

        if ($onlineRefund) {
            return $this->reject(
                $request,
                'order_refund',
                $id,
                'online_refund_required',
                'This payment gateway supports online refunds and the panel must run its redirect flow. Refund this order from the admin panel.',
                422,
                ['payment_channel' => $this->channelOf($payment)],
                $key
            );
        }

        $before = $this->snapshot($order);
        $before['payment_refunded_amount'] = (float) $payment->refunded_amount;
        $before['products'] = $quantities;

        $after = $before;
        $after['payment_refunded_amount'] = round($before['payment_refunded_amount'] + $amount, 2);
        $after['payment_status'] = $this->refundedStatus($payment, $amount);

        $dryRun = $request->boolean('dry_run', true);

        if ($dryRun) {
            $this->auditSuccess($request, 'order_refund', $id, $key, true, $before, $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        if (! $request->boolean('confirm_financial_action', false)) {
            return $this->reject(
                $request,
                'order_refund',
                $id,
                'financial_confirmation_required',
                'A refund moves money and returns stock. Re-run with dry_run=false and confirm_financial_action=true after a human approved it.',
                422,
                ['refund_amount' => $amount, 'refundable_amount' => $refundable],
                $key
            );
        }

        try {
            DB::transaction(function () use ($order, $payment, $amount, $quantities, $validated): void {
                $payment->refunded_amount = (float) $payment->refunded_amount + $amount;
                $payment->status = $this->refundedStatus($payment, 0);
                $payment->refund_note = $validated['refund_note'] ?? null;
                $payment->save();

                foreach ($quantities as $productId => $quantity) {
                    $product = Product::query()->find($productId);

                    if ($product && $product->with_storehouse_management) {
                        $product->quantity = (int) $product->quantity + $quantity;
                        $product->save();
                    }

                    $orderProduct = OrderProduct::query()
                        ->where('product_id', $productId)
                        ->where('order_id', $order->getKey())
                        ->first();

                    if ($orderProduct) {
                        $orderProduct->restock_quantity = (int) $orderProduct->restock_quantity + $quantity;
                        $orderProduct->save();
                    }
                }

                if ($amount > 0) {
                    OrderHistory::query()->create([
                        'action' => OrderHistoryActionEnum::REFUND,
                        'description' => sprintf('Refunded %s through the MCP admin API.', number_format($amount, 2, '.', '')),
                        'order_id' => $order->getKey(),
                        'user_id' => Auth::id() ?? 0,
                        'extras' => json_encode([
                            'amount' => $amount,
                            'method' => $this->channelOf($payment),
                            'refund_note' => $validated['refund_note'] ?? null,
                        ]),
                    ]);
                }
            });
        } catch (Throwable $exception) {
            return $this->reject($request, 'order_refund', $id, 'order_refund_failed', $exception->getMessage(), 500, [], $key);
        }

        $state = $this->snapshot($order->refresh());
        $state['payment_refunded_amount'] = (float) $payment->refresh()->refunded_amount;
        $state['payment_status'] = $payment->status?->getValue();
        $state['products'] = $quantities;

        $this->auditSuccess($request, 'order_refund', $id, $key, false, $before, $state);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $state,
            'data' => $state,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * The payment status the refund leaves behind: REFUNDED once the refunded total
     * reaches the paid amount within the panel's 1% tolerance, otherwise unchanged.
     */
    protected function refundedStatus(object $payment, float $additional): mixed
    {
        $refunded = (float) $payment->refunded_amount + $additional;
        $paid = (float) $payment->amount;
        $tolerance = max(0.01, $paid * 0.01);

        if ($paid > 0 && abs($refunded - $paid) <= $tolerance) {
            return PaymentStatusEnum::REFUNDED;
        }

        return $payment->status ?? PaymentStatusEnum::PENDING;
    }

    protected function channelOf(object $payment): ?string
    {
        $channel = $payment->payment_channel ?? null;

        if (is_object($channel) && method_exists($channel, 'getValue')) {
            return $channel->getValue();
        }

        return is_string($channel) ? $channel : null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(Order $order): array
    {
        $order->loadMissing('payment');

        return [
            'id' => (int) $order->getKey(),
            'code' => $order->code,
            'status' => $order->status?->getValue(),
            'amount' => (float) $order->amount,
            'payment_status' => $order->payment?->status?->getValue(),
            'payment_amount' => (float) ($order->payment?->amount ?? 0),
            'payment_refunded_amount' => (float) ($order->payment?->refunded_amount ?? 0),
        ];
    }
}
